<?php
/**
 * The fill's plan: finding each person's account, and pairing the two student tables (design 3.1,
 * 3.2 and 6.3; plan task A13).
 *
 * An account is found by the stamp first (the Students Reports ID, then the Students ID), then by
 * the address, and never by the login, the display name or the WordPress.org username. An account
 * found by its address goes through the students sync's own fence, `adoption_block()`, and one it
 * refuses places nothing. Each Students row pairs with its Students Reports row by the link, else by
 * the address and then the status, the track and the nearest start date; a tie places nothing and is
 * listed by record ID.
 *
 * `context()` reads the site through the stand-ins below; `plan()` reads its arguments alone, so the
 * suite records every stand-in call and asserts none is made while it runs. Every row is invented:
 * Student A and the like, addresses at example.org, the fixtures' own column names.
 *
 * The writing (plan task A15a) runs the real stores on the stand-ins: posts and their meta as core
 * keeps them (scalars back as strings, one row per value, a status nobody registered dropped from a
 * query's list, titles and meta values compared without regard to case), the lock stood in whole so
 * each take is seen, and the sealer stood in whole as `WPCPM_Secret`.
 *
 * Run from the plugin root:  php bin/test-people-fill.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opts']  = array();
$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();
$GLOBALS['calls'] = array();

/**
 * Record one stand-in call: the purity check reads the list.
 *
 * @param string $name The WordPress function stood in.
 */
function wp_called( $name ) {
	$GLOBALS['calls'][]            = $name;
	$GLOBALS['all_calls'][ $name ] = true; // Never cleared by a check: what the writing's section asked, read at its end.
}

/**
 * One entry of a recording, kept only while `$GLOBALS['recording']` is a list: every meta write, post write and lock
 * take or release, with its values, in order. A stamp's write time is read as 0, so two runs compare.
 *
 * @param array $entry The entry.
 */
function wpcpm_record( array $entry ) {
	if ( ! isset( $GLOBALS['recording'] ) || ! is_array( $GLOBALS['recording'] ) ) {
		return;
	}

	if ( isset( $entry[3] ) && is_array( $entry[3] ) && isset( $entry[3]['at'] ) && is_string( $entry[2] ) && '_source' === substr( $entry[2], -7 ) ) {
		$entry[3]['at'] = 0;
	}

	$GLOBALS['recording'][] = $entry;
}

class WP_Error {
	private $code, $message, $data;
	public function __construct( $c = '', $m = '', $d = '' ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_message() { return $this->message; }
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}

class WP_User {
	public $ID = 0, $user_login = '', $user_email = '', $display_name = '', $roles = array();
	public function __construct( $id = 0 ) {
		$this->ID = (int) $id;
		$data     = $GLOBALS['users'][ $this->ID ] ?? array();

		$this->user_login   = $data['login'] ?? '';
		$this->user_email   = $data['email'] ?? '';
		$this->display_name = $data['name'] ?? '';
		$this->roles        = $data['roles'] ?? array();
	}
	public function exists() { return $this->ID > 0; }
	public function set_role( $role ) { wp_called( 'set_role' ); }
}

function is_wp_error( $t ) { wp_called( 'is_wp_error' ); return $t instanceof WP_Error; }
function __( $s, $d = null ) { wp_called( '__' ); return $s; }
function _n( $a, $b, $n, $d = null ) { wp_called( '_n' ); return 1 === (int) $n ? $a : $b; }
function apply_filters( $t, $v, ...$args ) { wp_called( 'apply_filters' ); return isset( $GLOBALS['filters'][ $t ] ) ? call_user_func( $GLOBALS['filters'][ $t ], $v, ...$args ) : $v; }
function add_action() { wp_called( 'add_action' ); }
function add_filter() { wp_called( 'add_filter' ); }
function do_action( $hook = '' ) { wp_called( 'do_action' ); $GLOBALS['fired'][] = $hook; }
function wp_json_encode( $v ) { wp_called( 'wp_json_encode' ); return json_encode( $v ); }
function get_option( $k, $d = false ) { wp_called( 'get_option' ); return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
// Each write is logged in order (plan task A15b: the run row is stored before anything else). With
// `core_update_option` set, an unchanged value answers false, as core's does.
function update_option( $k, $v, $a = null ) {
	wp_called( 'update_option' );
	// A request that dies at one write, and a write the database refuses (plan task A15b, fix round 2).
	if ( isset( $GLOBALS['throw_on_option'] ) && $GLOBALS['throw_on_option'] === $k ) {
		throw new RuntimeException( 'The request died at ' . $k );
	}
	if ( isset( $GLOBALS['refuse_option'] ) && $GLOBALS['refuse_option'] === $k ) {
		return false;
	}
	if ( ! empty( $GLOBALS['core_update_option'] ) && array_key_exists( $k, $GLOBALS['opts'] ) && $GLOBALS['opts'][ $k ] === $v ) {
		return false;
	}
	$GLOBALS['opt_log'][] = array( 'update', $k );
	$GLOBALS['opts'][ $k ] = $v; $GLOBALS['autoload'][ $k ] = $a; return true;
}
function delete_option( $k ) { wp_called( 'delete_option' ); $GLOBALS['opt_log'][] = array( 'delete', $k ); unset( $GLOBALS['opts'][ $k ] ); return true; }
function get_user_meta( $id, $key, $single = false ) { wp_called( 'get_user_meta' ); return $GLOBALS['umeta'][ (int) $id ][ $key ] ?? ''; }
function update_user_meta( $id, $key, $value ) { wp_called( 'update_user_meta' ); $GLOBALS['umeta'][ (int) $id ][ $key ] = $value; return true; }
function wp_mail() { wp_called( 'wp_mail' ); return true; }
function wp_remote_get() { wp_called( 'wp_remote_get' ); return new WP_Error( 'no_network', 'No network in a suite.' ); }
function wp_remote_post() { wp_called( 'wp_remote_post' ); return new WP_Error( 'no_network', 'No network in a suite.' ); }
function wp_remote_request() { wp_called( 'wp_remote_request' ); return new WP_Error( 'no_network', 'No network in a suite.' ); }
function wp_insert_user() { wp_called( 'wp_insert_user' ); return new WP_Error( 'refused', 'The fill makes no account.' ); }
function wp_update_user() { wp_called( 'wp_update_user' ); return new WP_Error( 'refused', 'The fill changes no account.' ); }
function wp_hash( $v ) { wp_called( 'wp_hash' ); return 'salted:' . md5( (string) $v ); }

$GLOBALS['posts']    = array();
$GLOBALS['pmeta']    = array(); // A row of the plan's checks: post ID => meta key => one value, as get_post_meta( $id, $key, true ) gives it.
$GLOBALS['rows']     = array(); // The writers' rows (plan task A15a): post ID => meta key => list of values, as the meta table keeps them.
$GLOBALS['writes']   = array(); // Every write to a post or its meta: array( function, post ID, meta key ).
$GLOBALS['statuses'] = array(); // The post statuses registered so far in this request.
$GLOBALS['autoload'] = array(); // Option name => the autoload it was last written with.
$GLOBALS['fired']    = array(); // Every action fired, by name.

class WP_Post {
	public $ID = 0, $post_type = '', $post_status = '', $post_title = '', $post_author = '0', $post_content = '', $post_date_gmt = '';
	public function __construct( $id = 0 ) {
		$this->ID            = (int) $id;
		$post                = $GLOBALS['posts'][ $this->ID ] ?? array();
		$this->post_type     = $post['type'] ?? '';
		$this->post_status   = $post['status'] ?? '';
		$this->post_title    = $post['title'] ?? '';
		$this->post_author   = (string) (int) ( $post['author'] ?? 0 );
		$this->post_content  = $post['content'] ?? '';
		$this->post_date_gmt = $post['date'] ?? '';
	}
}

/** The statuses a query knows: WordPress's own and those registered so far, as WP_Query keeps them (item 32). */
function known_statuses() {
	return array_merge( array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit' ), array_keys( $GLOBALS['statuses'] ) );
}

function register_post_status( $status, $args = array() ) { wp_called( 'register_post_status' ); $GLOBALS['statuses'][ $status ] = $args; }
function register_post_type() { wp_called( 'register_post_type' ); }

/**
 * Posts of one type at the statuses asked, by ID ascending (or newest first when the date is asked for
 * descending): a status not registered is dropped from the list, as WP_Query drops it (item 32), and a
 * title, an author and a meta value are compared as the database compares them, without regard to case
 * (item 26). Objects, or IDs with `fields` ids.
 */
function get_posts( $args = array() ) {
	wp_called( 'get_posts' );

	// Another request, played once at the moment a query runs.
	if ( isset( $GLOBALS['on_get_posts'] ) && is_callable( $GLOBALS['on_get_posts'] ) ) {
		$hook                    = $GLOBALS['on_get_posts'];
		$GLOBALS['on_get_posts'] = null;
		$hook();
	}
	count_query( 'get_posts ' . ( $args['post_type'] ?? '' ) );

	$statuses = array_intersect( (array) ( $args['post_status'] ?? array( 'publish' ) ), known_statuses() );
	$out      = array();

	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( ( $args['post_type'] ?? '' ) !== $post['type'] || ! in_array( $post['status'], $statuses, true ) ) {
			continue;
		}

		if ( isset( $args['title'] ) && 0 !== strcasecmp( (string) ( $post['title'] ?? '' ), (string) $args['title'] ) ) {
			continue;
		}

		if ( isset( $args['author'] ) && (int) ( $post['author'] ?? 0 ) !== (int) $args['author'] ) {
			continue;
		}

		if ( isset( $args['author__in'] ) && ! in_array( (int) ( $post['author'] ?? 0 ), array_map( 'intval', (array) $args['author__in'] ), true ) ) {
			continue;
		}

		$pairs = isset( $args['meta_key'] ) ? array( array( $args['meta_key'], $args['meta_value'] ?? '' ) ) : array();

		foreach ( (array) ( $args['meta_query'] ?? array() ) as $clause ) {
			if ( is_array( $clause ) && isset( $clause['key'] ) ) {
				$pairs[] = array( $clause['key'], $clause['value'] ?? '' );
			}
		}

		foreach ( $pairs as $pair ) {
			$match = false;

			foreach ( get_post_meta( $id, $pair[0], false ) as $have ) {
				if ( is_scalar( $have ) && 0 === strcasecmp( (string) $have, (string) $pair[1] ) ) {
					$match = true;
				}
			}

			if ( ! $match ) {
				continue 2;
			}
		}

		$out[ $id ] = 'ids' === ( $args['fields'] ?? '' ) ? $id : new WP_Post( $id );
	}

	ksort( $out );

	if ( is_array( $args['orderby'] ?? null ) && 'DESC' === ( $args['orderby']['date'] ?? '' ) ) {
		krsort( $out );
	}

	$out = array_values( $out );

	return isset( $args['numberposts'] ) && (int) $args['numberposts'] > 0 ? array_slice( $out, 0, (int) $args['numberposts'] ) : $out;
}

function get_post( $id ) { wp_called( 'get_post' ); if ( ! is_object( $id ) && isset( $GLOBALS['stale_posts'][ (int) $id ] ) ) { return clone $GLOBALS['stale_posts'][ (int) $id ]; } return is_object( $id ) ? $id : ( isset( $GLOBALS['posts'][ (int) $id ] ) ? new WP_Post( (int) $id ) : null ); }
function get_post_status( $id ) { wp_called( 'get_post_status' ); return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ]['status'] : false; }
function get_post_time( $format, $gmt = false, $post = null ) { return 1764000000 + (int) ( is_object( $post ) ? $post->ID : $post ); }
function update_meta_cache( $type, $ids ) { count_query( 'update_meta_cache ' . $type ); }

/**
 * One database query, as the suite counts them (fix round 1, item 120): a query of posts, and a priming of a meta
 * cache; a post or a meta value read after them comes from the cache, as it does in WordPress. Each is recorded
 * with whether a person's lock was held, so the walk's own lookups are told apart from a write's reads.
 */
function count_query( $what ) {
	$GLOBALS['queries'][] = array( $what, class_exists( 'WPCPM_Lock', false ) && array() !== array_filter( array_keys( WPCPM_Lock::$held ), static function ( $n ) { return 0 === strpos( $n, 'wpcpm_person_' ); } ) );
}
function _prime_post_caches( $ids, $terms = true, $meta = true ) {}

// Core's slashing pair, as real: core unslashes post meta on its way in.
function wp_slash( $v ) { return is_array( $v ) ? array_map( 'wp_slash', $v ) : ( is_string( $v ) ? addslashes( $v ) : $v ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }

// A scalar comes back from post meta as a string, as core gives it (section 11, item 18); an array or object keeps its types.
function as_meta( $v ) { return ( is_array( $v ) || is_object( $v ) ) ? $v : ( is_bool( $v ) ? ( $v ? '1' : '' ) : ( null === $v ? '' : (string) $v ) ); }

/**
 * Post meta: the writers' rows when the key has any, else the plan checks' one value.
 */
function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	wp_called( 'get_post_meta' );
	if ( isset( $GLOBALS['stale_meta'][ (int) $id ] ) ) {
		$cached = $GLOBALS['stale_meta'][ (int) $id ][ $key ] ?? array();
		return $single ? ( $cached[0] ?? '' ) : $cached;
	}

	if ( isset( $GLOBALS['rows'][ (int) $id ][ $key ] ) ) {
		// Core unserializes each row on read, giving objects fresh identities.
		$rows = unserialize( serialize( $GLOBALS['rows'][ (int) $id ][ $key ] ) );
		return $single ? ( $rows[0] ?? '' ) : $rows;
	}

	if ( isset( $GLOBALS['pmeta'][ (int) $id ] ) && array_key_exists( $key, $GLOBALS['pmeta'][ (int) $id ] ) ) {
		return $single ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	}

	return $single ? '' : array();
}

// As core's: false for a value already held as well as for a refused write.
function update_post_meta( $id, $key, $value ) {
	wp_called( 'update_post_meta' );

	// A write the database refuses, played on one key.
	if ( ( $GLOBALS['meta_fails_key'] ?? '' ) === $key ) {
		return false;
	}

	$value = as_meta( wp_unslash( $value ) );
	$rows  = get_post_meta( $id, $key, false );

	if ( 1 === count( $rows ) && serialize( $rows[0] ) === serialize( $value ) ) {
		return false;
	}

	$GLOBALS['writes'][]                     = array( 'update_post_meta', (int) $id, $key );
	wpcpm_record( array( 'update_post_meta', (int) $id, $key, $value ) );
	$GLOBALS['rows'][ (int) $id ][ $key ]    = array( $value );
	unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	if ( isset( $GLOBALS['after_meta_update'] ) && is_callable( $GLOBALS['after_meta_update'] ) ) {
		call_user_func( $GLOBALS['after_meta_update'], $id, $key, $value );
	}

	return true;
}

function add_post_meta( $id, $key, $value, $unique = false ) {
	wp_called( 'add_post_meta' );

	if ( $unique && array() !== get_post_meta( $id, $key, false ) ) {
		return false;
	}

	$GLOBALS['writes'][]                    = array( 'add_post_meta', (int) $id, $key );
	wpcpm_record( array( 'add_post_meta', (int) $id, $key, as_meta( wp_unslash( $value ) ) ) );
	$GLOBALS['rows'][ (int) $id ][ $key ]   = array_merge( get_post_meta( $id, $key, false ), array( as_meta( wp_unslash( $value ) ) ) );
	unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );

	return true;
}

// As core's: with a value, only the rows holding it go; false when nothing was there.
function delete_post_meta( $id, $key, $value = '' ) {
	wp_called( 'delete_post_meta' );
	$rows = get_post_meta( $id, $key, false );
	$kept = '' === $value ? array() : array_values( array_filter( $rows, static function ( $row ) use ( $value ) { return serialize( $row ) !== serialize( as_meta( wp_unslash( $value ) ) ); } ) );

	if ( count( $kept ) === count( $rows ) ) {
		return false;
	}

	$GLOBALS['writes'][] = array( 'delete_post_meta', (int) $id, $key );
	wpcpm_record( array( 'delete_post_meta', (int) $id, $key, $value ) );
	unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );

	if ( array() === $kept ) {
		unset( $GLOBALS['rows'][ (int) $id ][ $key ] );
	} else {
		$GLOBALS['rows'][ (int) $id ][ $key ] = $kept;
	}

	return true;
}

function wp_insert_post( $postarr, $wp_error = false ) {
	wp_called( 'wp_insert_post' );
	$postarr = wp_unslash( $postarr );

	if ( isset( $GLOBALS['insert_fails_type'] ) && $GLOBALS['insert_fails_type'] === ( $postarr['post_type'] ?? '' ) ) {
		return $wp_error ? new WP_Error( 'db_insert_error', 'refused' ) : 0;
	}

	// Another request, played once at the moment a history row is written.
	if ( 'wpcpm_audit_entry' === ( $postarr['post_type'] ?? '' ) && isset( $GLOBALS['on_audit_insert'] ) && is_callable( $GLOBALS['on_audit_insert'] ) ) {
		$hook                       = $GLOBALS['on_audit_insert'];
		$GLOBALS['on_audit_insert'] = null;
		$hook();
	}

	$id                        = empty( $GLOBALS['posts'] ) ? 5000 : max( 5000, max( array_keys( $GLOBALS['posts'] ) ) + 1 );
	$GLOBALS['writes'][]       = array( 'wp_insert_post', $id, $postarr['post_type'] ?? '' );
	wpcpm_record( array( 'wp_insert_post', $id, $postarr['post_type'] ?? '', $postarr ) );
	$GLOBALS['posts'][ $id ]   = array(
		'type'    => $postarr['post_type'] ?? 'post',
		'status'  => $postarr['post_status'] ?? 'draft',
		'title'   => $postarr['post_title'] ?? '',
		'author'  => (int) ( $postarr['post_author'] ?? 0 ),
		'content' => $postarr['post_content'] ?? '',
		'date'    => $postarr['post_date_gmt'] ?? '2026-11-27 10:00:00',
	);

	return $id;
}

function wp_update_post( $postarr, $wp_error = false ) {
	wp_called( 'wp_update_post' );
	$id = (int) ( $postarr['ID'] ?? 0 );

	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) {
		return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0;
	}

	$GLOBALS['writes'][] = array( 'wp_update_post', $id, implode( ',', array_keys( $postarr ) ), class_exists( 'WPCPM_Lock', false ) ? array_keys( WPCPM_Lock::$held ) : array() );
	wpcpm_record( array( 'wp_update_post', $id, '', $postarr ) );

	// Another request, played once at the moment a post is updated.
	if ( isset( $GLOBALS['on_update_post'] ) && is_callable( $GLOBALS['on_update_post'] ) ) {
		$hook                      = $GLOBALS['on_update_post'];
		$GLOBALS['on_update_post'] = null;
		$hook();
	}

	if ( isset( $postarr['post_status'] ) ) {
		$GLOBALS['posts'][ $id ]['status'] = $postarr['post_status'];
	}

	if ( isset( $postarr['post_author'] ) ) {
		$GLOBALS['posts'][ $id ]['author'] = (int) $postarr['post_author'];
	}

	// The words, unslashed as the insert unslashes them: since eraser fix 7 a history row's are written by an update,
	// after the key that lists the row and the rest of its meta.
	if ( isset( $postarr['post_content'] ) ) {
		$GLOBALS['posts'][ $id ]['content'] = wp_unslash( $postarr['post_content'] );
	}

	// Another request, asked right after each post update while it is set.
	if ( isset( $GLOBALS['after_post_update'] ) && is_callable( $GLOBALS['after_post_update'] ) ) {
		call_user_func( $GLOBALS['after_post_update'], $id, $postarr );
	}

	return $id;
}

function wp_delete_post( $id, $force = false ) { wp_called( 'wp_delete_post' ); $GLOBALS['writes'][] = array( 'wp_delete_post', (int) $id, '' ); return false; }
function wp_trash_post( $id ) { wp_called( 'wp_trash_post' ); $GLOBALS['writes'][] = array( 'wp_trash_post', (int) $id, '' ); return false; }
function get_attached_file( $id ) { wp_called( 'get_attached_file' ); return '/uploads/private/image-' . (int) $id . '.png'; }
function wp_cache_delete( $key, $group = '' ) {
	if ( 'posts' === $group ) { unset( $GLOBALS['stale_posts'][ (int) $key ] ); }
	if ( 'post_meta' === $group ) { unset( $GLOBALS['stale_meta'][ (int) $key ] ); }
	if ( 'users' === $group ) { unset( $GLOBALS['stale_users'][ (int) $key ] ); }
	return true;
}
function get_userdata( $id ) { wp_called( 'get_userdata' ); if ( isset( $GLOBALS['stale_users'][ (int) $id ] ) ) { return $GLOBALS['stale_users'][ (int) $id ]; } return isset( $GLOBALS['users'][ (int) $id ] ) ? new WP_User( $id ) : false; }
function get_date_from_gmt( $date ) { return $date; }
function current_time( $type, $gmt = 0 ) { return '2026-11-27 10:00:00'; }
function number_format_i18n( $n ) { return number_format( $n ); }

// What the audit log's writer and readers call, as core's do for the values the suite gives them.
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function sanitize_text_field( $text ) { return trim( strip_tags( (string) $text ) ); }
function sanitize_textarea_field( $text ) { return trim( strip_tags( (string) $text ) ); }
function absint( $n ) { return abs( (int) $n ); }
function wp_date( $format, $timestamp = null ) { return '2026-11-27 10:00'; }

/**
 * The lock, stood in whole (plan task A15a: "a stand-in WPCPM_Lock records every take"), behaving as `WPCPM_Lock` does
 * (fix round 2 of plan task A16b): a row holds one token, the time it runs out; a take is refused while the row's
 * token is still ahead of the clock and takes the row over once it is not; `extend()` answers a new token each time,
 * later than the old, and the old one stops being the row's; `release()` deletes only the row that holds the token.
 * Every take is recorded with its name, whether it was had, and the names held when it was asked, so a check can say
 * which lock a write was made under. `$until_lies` makes that many calls of `until()` answer 0, for a check that
 * needs `apply()` to find its lock gone.
 */
class WPCPM_Lock {
	public static $held       = array();
	public static $takes      = array();
	public static $extends    = array();
	public static $ttls       = array();
	public static $take_ttls  = array(); // Each take's name and the time it asked for.
	public static $take_over_at = array(); // array( n, token ): before the n-th extend of the fill's lock, another holds it.
	public static $until_lies = 0;
	private static $next      = 1900000000;

	public static function take( $name, $ttl ) {
		// Another request, played once at the moment one lock is taken: `$GLOBALS['on_take']` = array( name, callable ).
		if ( isset( $GLOBALS['on_take'] ) && is_array( $GLOBALS['on_take'] ) && (string) $name === $GLOBALS['on_take'][0] ) {
			$hook               = $GLOBALS['on_take'][1];
			$GLOBALS['on_take'] = null;
			$hook();
		}

		$row             = isset( self::$held[ (string) $name ] ) ? self::$held[ (string) $name ] : null;
		$had             = null === $row || (int) $row <= time();
		self::$takes[]   = array( 'name' => (string) $name, 'had' => $had, 'holding' => array_keys( self::$held ) );
		self::$take_ttls[] = array( (string) $name, (int) $ttl );
		wpcpm_record( array( 'take', (string) $name, $had ) );

		if ( ! $had ) {
			return '';
		}

		self::$next += 1000;
		self::$held[ (string) $name ] = (string) self::$next;

		return self::$held[ (string) $name ];
	}

	public static function extend( $name, $token, $ttl ) {
		self::$ttls[]    = array( (string) $name, (int) $ttl ); // And the time each asked for (fix round 1 of plan task A17b: the closing extend).
		self::$extends[] = (string) $name; // Every extend asked, by name (plan task A17b: the command extends after each page and between apply slices).

		// Another process taking the lock over just before the n-th extend of the fill's lock (plan task A17b).
		if ( array() !== self::$take_over_at && 'wpcpm_people_fill' === (string) $name && count( array_keys( self::$extends, 'wpcpm_people_fill', true ) ) === self::$take_over_at[0] ) {
			self::$held['wpcpm_people_fill'] = self::$take_over_at[1];
		}

		if ( '' === (string) $token || ! isset( self::$held[ (string) $name ] ) || self::$held[ (string) $name ] !== (string) $token ) {
			return '';
		}

		self::$held[ (string) $name ] = (string) max( time() + (int) $ttl, (int) $token + 1 );

		return self::$held[ (string) $name ];
	}

	public static function release( $name, $token ) {
		wpcpm_record( array( 'release', (string) $name ) );

		if ( isset( self::$held[ (string) $name ] ) && self::$held[ (string) $name ] === (string) $token ) {
			unset( self::$held[ (string) $name ] );
			return true;
		}

		return false;
	}

	public static function until( $name ) {
		if ( self::$until_lies > 0 ) {
			--self::$until_lies;
			return 0;
		}

		return isset( self::$held[ (string) $name ] ) ? (int) self::$held[ (string) $name ] : 0;
	}
}

/**
 * WordPress's sanitize_email(), step for step: the local part loses what an address may not hold, the
 * domain its dots at the ends and every character a label may not hold.
 */
function sanitize_email( $email ) {
	wp_called( 'sanitize_email' );

	$email = (string) $email;
	if ( strlen( $email ) < 6 || false === strpos( $email, '@', 1 ) ) {
		return '';
	}

	list( $local, $domain ) = explode( '@', $email, 2 );
	$local = preg_replace( '/[^a-zA-Z0-9!#$%&\'*+\/=?^_`{|}~\.-]/', '', $local );
	if ( '' === $local ) {
		return '';
	}

	$domain = trim( preg_replace( '/\.{2,}/', '', $domain ), " \t\n\r\0\x0B." );
	$subs   = array();
	foreach ( explode( '.', $domain ) as $sub ) {
		$sub = preg_replace( '/[^a-z0-9-]+/i', '', trim( $sub, " \t\n\r\0\x0B-" ) );
		if ( '' !== $sub ) {
			$subs[] = $sub;
		}
	}

	return count( $subs ) < 2 ? '' : $local . '@' . implode( '.', $subs );
}

function is_email( $email ) { wp_called( 'is_email' ); return 1 === preg_match( '/^[^@\s]+@[^@\s.]+(\.[^@\s.]+)+$/', (string) $email ) ? $email : false; }

/**
 * An address as the users table's collation compares it: without regard to case or to accents.
 */
function collated( $value ) {
	return strtolower( strtr( (string) $value, array( "\xC3\xA9" => 'e', "\xC3\x89" => 'e', "\xC3\xA1" => 'a', "\xC3\xB3" => 'o', "\xC3\xBC" => 'u', "\xC3\xB1" => 'n' ) ) );
}

/**
 * An account by address, compared as the users table's collation compares it, so an accented
 * address may answer the plain one's account: the first such account, by user ID.
 */
function get_user_by( $field, $value ) {
	wp_called( 'get_user_by' );

	foreach ( $GLOBALS['users'] as $id => $data ) {
		if ( 'email' === $field && collated( $data['email'] ) === collated( $value ) ) {
			return new WP_User( $id );
		}

		if ( 'login' === $field && $data['login'] === (string) $value ) {
			return new WP_User( $id );
		}
	}

	return false;
}

/**
 * Users by one meta key whose value is among a list, or by an address searched in the email
 * column through the collation.
 */
function get_users( $args = array() ) {
	wp_called( 'get_users' );

	$query = isset( $args['meta_query'][0] ) ? $args['meta_query'][0] : array();
	$out   = array();

	if ( isset( $args['search'] ) ) {
		foreach ( $GLOBALS['users'] as $id => $data ) {
			if ( collated( $data['email'] ) === collated( $args['search'] ) ) {
				$out[] = new WP_User( $id );
			}
		}

		return $out;
	}

	// By one meta key and value, as `WPCPM_Mentor_Provision::find_by_record_id()` asks: WP_User_Query's
	// default order, the login ascending, and its `number`.
	if ( isset( $args['meta_key'], $args['meta_value'] ) ) {
		foreach ( $GLOBALS['umeta'] as $id => $meta ) {
			if ( isset( $meta[ $args['meta_key'] ] ) && collated( $meta[ $args['meta_key'] ] ) === collated( $args['meta_value'] ) ) {
				$out[] = new WP_User( $id );
			}
		}

		usort( $out, static function ( $a, $b ) { return strcmp( $a->user_login, $b->user_login ); } );

		return isset( $args['number'] ) ? array_slice( $out, 0, (int) $args['number'] ) : $out;
	}

	foreach ( $GLOBALS['umeta'] as $id => $meta ) {
		if ( ! isset( $query['key'], $meta[ $query['key'] ] ) ) {
			continue;
		}

		if ( 'IN' === ( $query['compare'] ?? '' ) && ! in_array( $meta[ $query['key'] ], (array) $query['value'], true ) ) {
			continue;
		}

		$out[] = new WP_User( $id );
	}

	return $out;
}

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-tracks.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
// Loaded for its two stamp constants: the fence names them through the class that writes them.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-members.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-report-form.php';
// Loaded for the site's copy of the Institutions table, the school list's other half (item 97).
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-index.php';
// Loaded for the forms whose keys the Feedback entries take (design 3.4), the applications the mentor
// records are matched to (design 3.6), and the mentor's activation stamp (design 3.5).
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-feedback.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-provision.php';
// Loaded for the writing (plan task A15a): the stores the fill writes, the files it reads, the one view it
// writes and the history it keeps, each the real class on the stand-ins above.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-person-notes.php';
// The object cache stood in, empty: the file list reads its option past it (the delete is declared above).
if ( ! function_exists( 'wp_cache_get' ) ) {
	function wp_cache_get( $key, $group = '', $force = false, &$found = null ) { $found = false; return false; }
}
if ( ! function_exists( 'wp_cache_set' ) ) {
	function wp_cache_set( $key, $data, $group = '', $expire = 0 ) { return true; }
}
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-files.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-views.php';

$fails = 0;
$total = 0;

function ck( $label, $got, $want ) {
	global $fails, $total;

	++$total;

	if ( $got === $want ) {
		printf( "ok   %s\n", $label );
		return;
	}

	++$fails;
	printf( "FAIL %s\n     got:  %s\n     want: %s\n", $label, var_export( $got, true ), var_export( $want, true ) );
}

$file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-fill.php';
ck( 'the class file exists', is_file( $file ), true );

if ( ! is_file( $file ) ) {
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}

require_once $file;

$f = 'WPCPM_People_Fill';

/* ---- the site ---------------------------------------------------------- */

// The live tracks, as a compile writes them: status => row with its key. "Institution track" is the
// fixtures' neutral label for the one school's track.
$GLOBALS['opts'][ WPCPM_Tracks::OPT_TRACKS ] = array(
	'In Sensei'         => array( 'key' => 'contributor', 'label' => 'Contributor track' ),
	'Developer Track'   => array( 'key' => 'developer', 'label' => 'Developer track' ),
	'Designer Track'    => array( 'key' => 'designer', 'label' => 'Designer track' ),
	'Institution track' => array( 'key' => 'institution', 'label' => 'Institution track' ),
);

/**
 * An invented account.
 *
 * @param int    $id    User ID.
 * @param string $email Address.
 * @param array  $roles Roles.
 * @param array  $meta  User meta.
 * @param string $login Login.
 */
function account( $id, $email, array $roles = array( 'wpcpm_student' ), array $meta = array(), $login = '' ) {
	$GLOBALS['users'][ $id ] = array(
		'login' => '' !== $login ? $login : 'account-' . $id,
		'email' => $email,
		'name'  => 'Account ' . $id,
		'roles' => $roles,
	);
	$GLOBALS['umeta'][ $id ] = $meta;
}

/**
 * A record ID: 'rec' and 14 characters, one letter for the table and a number.
 */
function rid( $table, $n ) {
	return sprintf( 'rec%s%013d', $table, $n );
}

/**
 * A Students row, by the fixture's column names.
 */
function srow( $n, array $cells ) {
	return array( 'id' => rid( 'S', $n ), 'createdTime' => '2026-01-05T10:00:00.000Z', 'fields' => $cells );
}

/**
 * A Students Reports row, by the fixture's column names.
 */
function rrow( $n, array $cells ) {
	return array( 'id' => rid( 'R', $n ), 'createdTime' => '2026-01-05T10:00:00.000Z', 'fields' => $cells );
}

/**
 * The rows `plan()` takes, keyed by record ID.
 */
function rows( array $students, array $reports, $with_feedback = true ) {
	$out = array(
		'students' => array(),
		'reports'  => array(),
	);

	foreach ( $students as $row ) {
		$out['students'][ $row['id'] ] = $row;
	}

	foreach ( $reports as $row ) {
		$out['reports'][ $row['id'] ] = $row;
	}

	if ( $with_feedback ) {
		$out['feedback'] = array();
	}

	return $out;
}

/**
 * A stand-in sealer, as the suites pass one.
 */
function seal_stand_in( $code ) {
	return 'sealed:' . strrev( (string) $code );
}

/**
 * The plan of these rows, with the context `context()` builds from the stand-in site, and the
 * stand-in calls the plan itself made.
 *
 * @return array array( plan, calls during plan(), context )
 */
function planned( array $rows, $seal = 'seal_stand_in', array $extra = array() ) {
	$context            = array_merge( WPCPM_People_Fill::context( $rows ), $extra );
	$context['encode']  = 'json_encode';
	$GLOBALS['calls']   = array();
	$plan               = WPCPM_People_Fill::plan( $rows, $context, $seal );
	$calls              = $GLOBALS['calls'];
	$GLOBALS['calls']   = array();

	$GLOBALS['units'] = units_of( $rows, $context );

	return array( $plan, $calls, $context );
}

/**
 * The units the pairing made of these rows, before any placement rule (section 11, item 78):
 * unit key => the Airtable IDs it was made from, in the pairing's order, read from the private
 * `pair()` through reflection.
 *
 * @return array array( 'airtable' => key => array( students, reports, feedback ), 'persons' => int )
 */
function units_of( array $rows, array $context ) {
	$read = new ReflectionMethod( 'WPCPM_People_Fill', 'read_rows' );
	$pair = new ReflectionMethod( 'WPCPM_People_Fill', 'pair' );
	// Needed on PHP 7.4, which this plugin still supports; a no-op since 8.1.
	if ( PHP_VERSION_ID < 80100 ) {
		$read->setAccessible( true );
		$pair->setAccessible( true );
	}
	$stub = array(
		'problems' => array(),
		'counts'   => ( new ReflectionClassConstant( 'WPCPM_People_Fill', 'COUNTS' ) )->getValue(),
	);

	$students = isset( $rows['students'] ) ? $read->invoke( null, (array) $rows['students'], 'students', $context ) : array();
	$reports  = isset( $rows['reports'] ) ? $read->invoke( null, (array) $rows['reports'], 'reports', $context ) : array();
	$units    = $pair->invokeArgs( null, array( $students, $reports, $context, &$stub ) );
	$out      = array( 'airtable' => array(), 'persons' => array() );

	foreach ( $units as $unit ) {
		$s = null !== $unit['students'] ? $unit['students']['id'] : '';
		$r = null !== $unit['reports'] ? $unit['reports']['id'] : '';

		$out['airtable'][ '' !== $r ? $r : $s ] = array( 'students' => $s, 'reports' => $r, 'feedback' => '' );
		$out['persons'][ $unit['person'] ]      = true;
	}

	$out['persons'] = count( $out['persons'] );

	return $out;
}

/**
 * The problems of a plan but the pairing's own, `cannot_pair` and `link_disagrees`.
 */
function pairing_problems( array $plan ) {
	return array_values(
		array_filter(
			$plan['problems'],
			static function ( $p ) {
				return in_array( $p['case'], array( 'cannot_pair', 'link_disagrees' ), true );
			}
		)
	);
}

/**
 * The problems of one case.
 */
function problems_of( array $plan, $case ) {
	return array_values(
		array_filter(
			$plan['problems'],
			static function ( $p ) use ( $case ) {
				return $p['case'] === $case;
			}
		)
	);
}

/* ---- the constants ------------------------------------------------------ */

echo "=== The constants ===\n";

ck( 'CODE_PREFIX is "certificate code (", compared without regard to case', $f::CODE_PREFIX, 'certificate code (' );
ck( 'PAIR_DAYS is 14', $f::PAIR_DAYS, 14 );
ck( 'TABLES names the four tables by the settings that hold their IDs', $f::TABLES, array( 'students' => 'students_table', 'reports' => 'reports_table', 'feedback' => 'feedback_table', 'mentors' => 'mentors_table' ) );
ck( 'GROUPS: the students group reads three tables, the mentors group one', $f::GROUPS, array( 'students' => array( 'students', 'reports', 'feedback' ), 'mentors' => array( 'mentors' ) ) );
ck( 'COLUMNS holds Students, Students Reports, Feedback and Mentors', array_keys( $f::COLUMNS ), array( 'students', 'reports', 'feedback', 'mentors' ) );
ck( 'every table of COLUMNS but Feedback names its address column "Email"; Feedback too', array_column( $f::COLUMNS, 'email' ), array( 'Email', 'Email', 'Email', 'Email' ) );
ck( 'HELD holds Students, Students Reports, Feedback, Mentors and Lessons', array_keys( $f::HELD ), array( 'students', 'reports', 'feedback', 'mentors', 'lessons' ) );

$code_named = array();
foreach ( $f::COLUMNS as $table => $columns ) {
	foreach ( $columns as $column ) {
		if ( 0 === stripos( $column, $f::CODE_PREFIX ) ) {
			$code_named[] = $column;
		}
	}
}
ck( 'no column of COLUMNS is a certificate code column', $code_named, array() );

$held_read = array();
foreach ( $f::COLUMNS as $table => $columns ) {
	$held = isset( $f::HELD[ $table ] ) ? $f::HELD[ $table ] : array();
	$held_read = array_merge( $held_read, array_intersect( $columns, $held ) );
}
ck( 'no column of COLUMNS is a HELD column', $held_read, array() );
ck( 'Students\' Accessibility needs and Notes are held', $f::HELD['students'], array( 'Accessibility needs', 'Notes' ) );

$reflection = new ReflectionClass( $f );
$public     = array();
foreach ( $reflection->getReflectionConstants() as $constant ) {
	if ( $constant->isPublic() ) {
		$public[] = $constant->getName();
	}
}
sort( $public );
$want_public = array(
	'TABLES', 'GROUPS', 'COLUMNS', 'HELD', 'CODE_PREFIX', 'STAGE_PREFIX', 'OPT_RUNS', 'LOCK', 'PAIR_DAYS', 'PLAN_CHUNK',
	'CASE_SEVERAL_ROWS', 'CASE_UNPAIRED', 'CASE_PAST_TAKE', 'CASE_TWO_CURRENT', 'CASE_ADOPTION', 'CASE_SAME_PERSON',
	'CASE_TWO_USERNAMES', 'CASE_NO_ACCOUNT', 'CASE_FEEDBACK_NO_COURSE', 'CASE_FEEDBACK_NO_STUDENT', 'CASE_BROKEN_LINK',
	'CASE_STATUS_DISAGREE', 'CASE_UNKNOWN_STATUS', 'CASE_DUPLICATED', 'CASE_NO_TRACK', 'CASE_APPLICATION_EXISTS',
	'CASE_GONE', 'CASE_CODE_DIFFERS', 'CASE_LINK_DISAGREES', 'CASE_ANSWERS_DIFFER', 'CASE_NO_ADDRESS', 'CASE_TWO_CODES',
	'CASE_SEVERAL_MENTORS', 'CASE_SEVERAL_FEEDBACK',
	// The refusals' rows of `close()` (plan task A15b).
	'CASE_TWO_POSTS', 'CASE_NOT_WRITTEN',
	// The whole-branch review (section 11, items 162 and 163).
	'CASE_LINK_OTHER_ADDRESS', 'CASE_DUPLICATED_RECORDED',
	// Two rows, two schools (section 11, item 179).
	'CASE_INSTITUTION_DISAGREE',
	// The whole-branch review (section 11, item 161): each sync holds its tick lock through a record slice for it.
	'CLOSE_TTL',
);
sort( $want_public );
ck( 'the public constants are exactly the ones 4.9 lists, with no_address, two_codes, several_mentors and several_feedback (section 11, items 86, 94 and 95, and the review of A14b), and A15b\'s two_posts and not_written', $public, $want_public );
ck( 'the four stores and sizes of 4.9', array( $f::STAGE_PREFIX, $f::OPT_RUNS, $f::LOCK, $f::PLAN_CHUNK ), array( 'wpcpm_people_stage_', 'wpcpm_people_fill_runs', 'wpcpm_people_fill', 100 ) );
ck( 'the cases are 4.9\'s words, and no_address, two_codes, several_mentors and several_feedback', array(
	$f::CASE_SEVERAL_ROWS, $f::CASE_UNPAIRED, $f::CASE_PAST_TAKE, $f::CASE_TWO_CURRENT, $f::CASE_ADOPTION, $f::CASE_SAME_PERSON,
	$f::CASE_TWO_USERNAMES, $f::CASE_NO_ACCOUNT, $f::CASE_FEEDBACK_NO_COURSE, $f::CASE_FEEDBACK_NO_STUDENT, $f::CASE_BROKEN_LINK,
	$f::CASE_STATUS_DISAGREE, $f::CASE_UNKNOWN_STATUS, $f::CASE_DUPLICATED, $f::CASE_NO_TRACK, $f::CASE_APPLICATION_EXISTS,
	$f::CASE_GONE, $f::CASE_CODE_DIFFERS, $f::CASE_LINK_DISAGREES, $f::CASE_ANSWERS_DIFFER, $f::CASE_NO_ADDRESS, $f::CASE_TWO_CODES,
	$f::CASE_SEVERAL_MENTORS, $f::CASE_SEVERAL_FEEDBACK, $f::CASE_LINK_OTHER_ADDRESS, $f::CASE_DUPLICATED_RECORDED,
	$f::CASE_INSTITUTION_DISAGREE,
), array(
	'several_rows', 'cannot_pair', 'past_take', 'two_current', 'adoption_blocked', 'same_person',
	'two_usernames', 'no_account', 'feedback_no_course', 'feedback_no_student', 'broken_link',
	'status_disagree', 'unknown_status', 'duplicated', 'no_track', 'application_exists',
	'gone', 'code_differs', 'link_disagrees', 'answers_differ', 'no_address', 'two_codes',
	'several_mentors', 'several_feedback', 'link_other_address', 'duplicated_recorded',
	'institution_disagree',
) );

/* ---- finding the account (rules 1 to 5) --------------------------------- */

echo "\n=== Finding the account ===\n";

$stamp = WPCPM_Students_Sync::META_RECORD_ID;

account( 1, 'other.a@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'R', 1 ) ) );
account( 2, 'other.b@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'S', 2 ) ) );
account( 3, 'Student.C@Example.org', array( 'wpcpm_student' ) );
account( 4, 'someone.d@example.org', array( 'subscriber' ), array(), 'student-four' );

list( $plan, $calls ) = planned(
	rows(
		array(
			srow( 1, array( 'Full Name' => 'Student A', 'Email' => 'student.a@example.org', 'Status' => 'Developer Track' ) ),
			srow( 2, array( 'Full Name' => 'Student B', 'Email' => 'student.b@example.org', 'Status' => 'Interested' ) ),
			srow( 3, array( 'Full Name' => 'Student C', 'Email' => 'student.c@example.org', 'Status' => 'Interested' ) ),
			srow( 4, array( 'Full Name' => 'Student D', 'Email' => 'student.d@example.org', 'Status' => 'Interested', 'WP Profile' => 'student-four' ) ),
		),
		array(
			rrow( 1, array( 'Name' => 'Student A', 'Email' => 'student.a@example.org', 'Status' => 'Developer Track' ) ),
		)
	)
);

ck( 'an account stamped with the report row\'s ID is found though its address differs', $plan['enrollments'][ rid( 'R', 1 ) ]['user_id'] ?? null, 1 );
ck( 'and the account is in the fields the fill hands on', $plan['enrollments'][ rid( 'R', 1 ) ]['fields']['user_id'] ?? null, 1 );
ck( 'an account stamped with the Students ID is found likewise', $plan['enrollments'][ rid( 'S', 2 ) ]['user_id'] ?? null, 2 );
ck( 'with no stamp, the account whose address equals the row\'s in another case is found', $plan['enrollments'][ rid( 'S', 3 ) ]['user_id'] ?? null, 3 );
ck( 'an account whose login is the row\'s WordPress.org username is not found: the row is held by address', $plan['enrollments'][ rid( 'S', 4 ) ]['user_id'] ?? null, 0 );
ck( 'and a row with no account is counted no_account, and not listed', array( $plan['counts']['no_account'], $plan['problems'] ), array( 1, array() ) );
ck( 'plan() calls no WordPress function, makes no request and sends no mail', $calls, array() );

$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();

// The fence: a mentor's stamp, an institution member's stamp, its _was stamp, another role.
account( 5, 'mentor.e@example.org', array( 'subscriber' ), array( WPCPM_Mentors_Sync::META_RECORD_ID => rid( 'M', 5 ) ) );
account( 6, 'member.f@example.org', array( 'subscriber' ), array( WPCPM_Institution_Members::META_RECORD_ID => rid( 'I', 6 ) ) );
account( 7, 'member.g@example.org', array( 'subscriber' ), array( WPCPM_Institution_Members::META_RECORD_ID_WAS => rid( 'I', 7 ) ) );
account( 8, 'admin.h@example.org', array( 'administrator' ) );
account( 9, 'student.i@example.org', array( 'subscriber' ) );

list( $plan, $calls, $context ) = planned(
	rows(
		array(
			srow( 5, array( 'Full Name' => 'Student E', 'Email' => 'mentor.e@example.org', 'Status' => 'Developer Track' ) ),
			srow( 6, array( 'Full Name' => 'Student F', 'Email' => 'member.f@example.org', 'Status' => 'Developer Track' ) ),
			srow( 7, array( 'Full Name' => 'Student G', 'Email' => 'member.g@example.org', 'Status' => 'Developer Track' ) ),
			srow( 8, array( 'Full Name' => 'Student H', 'Email' => 'admin.h@example.org', 'Status' => 'Developer Track' ) ),
			srow( 9, array( 'Full Name' => 'Student I', 'Email' => 'student.i@example.org', 'Status' => 'Developer Track' ) ),
		),
		array(
			rrow( 5, array( 'Name' => 'Student E', 'Email' => 'mentor.e@example.org', 'Status' => 'Developer Track' ) ),
		)
	)
);

$blocked = problems_of( $plan, 'adoption_blocked' );
$note    = 'The account of this address is a mentor\'s, a school member\'s, or holds another role. Give the student\'s rows an address of their own.';

ck( 'context() holds each address-found account with its roles and its foreign stamps',
	array( $context['by_email']['mentor.e@example.org'] ?? null, $context['accounts'][5]['roles'] ?? null, array_keys( $context['accounts'][5]['foreign'] ?? array() ) ),
	array( 5, array( 'subscriber' ), array( WPCPM_Mentors_Sync::META_RECORD_ID ) ) );
ck( 'and the fence\'s answer for each, in the sync\'s own words', array( $context['accounts'][5]['block'] ?? null, $context['accounts'][9]['block'] ?? null ), array( "is a mentor's account", '' ) );
ck( 'a mentor\'s, a member\'s, a former member\'s and an Administrator\'s account each give adoption_blocked', array_column( $blocked, 'who' ), array( 'admin.h@example.org', 'member.f@example.org', 'member.g@example.org', 'mentor.e@example.org' ) );
ck( 'each blocking, with the design\'s note', array_values( array_unique( array_merge( array_column( $blocked, 'blocks' ), array_column( $blocked, 'note' ) ) ) ), array( true, $note ) );
ck( 'listing the address\'s rows by record ID', $blocked[3]['records'] ?? null, array( rid( 'S', 5 ), rid( 'R', 5 ) ) );
ck( 'and placing nothing for those addresses', array_keys( $plan['enrollments'] ), array( rid( 'S', 9 ) ) );
ck( 'a Subscriber is adopted', $plan['enrollments'][ rid( 'S', 9 ) ]['user_id'] ?? null, 9 );
ck( 'and the pairing still counts the pair it made', $plan['counts']['paired_status'], 1 );
ck( 'plan() is pure here too', $calls, array() );

$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();

// An account found by its own stamp is never put through the fence.
account( 10, 'mentor.j@example.org', array( 'administrator' ), array( $stamp => rid( 'R', 10 ) ) );

list( $plan ) = planned(
	rows(
		array(),
		array( rrow( 10, array( 'Name' => 'Student J', 'Email' => 'mentor.j@example.org', 'Status' => 'Developer Track' ) ) )
	)
);

ck( 'an account found by its own stamp is placed whatever roles it holds', array( $plan['enrollments'][ rid( 'R', 10 ) ]['user_id'] ?? null, problems_of( $plan, 'adoption_blocked' ) ), array( 10, array() ) );

$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();

// Two accounts that look like one person, and one address with two usernames.
account( 11, 'student.k@example.org' );
account( 12, 'student.k2@example.org' );

list( $plan ) = planned(
	rows(
		array(
			srow( 11, array( 'Full Name' => 'Student K', 'Email' => 'student.k@example.org', 'Status' => 'Interested', 'WP Profile' => 'student-five' ) ),
			srow( 12, array( 'Full Name' => 'Student K2', 'Email' => 'student.k2@example.org', 'Status' => 'Interested', 'WP Profile' => '@Student-Five' ) ),
			srow( 13, array( 'Full Name' => 'Student M', 'Email' => 'student.m@example.org', 'Status' => 'Interested', 'Educational Institutions' => array( rid( 'I', 1 ) ) ) ),
			srow( 14, array( 'Full Name' => 'student m ', 'Email' => 'student.m2@example.org', 'Status' => 'Interested', 'Educational Institutions' => array( rid( 'I', 1 ) ) ) ),
			srow( 15, array( 'Full Name' => 'Student M', 'Email' => 'student.m3@example.org', 'Status' => 'Interested', 'Educational Institutions' => array( rid( 'I', 2 ) ) ) ),
			srow( 16, array( 'Full Name' => 'Student N', 'Email' => 'student.n@example.org', 'Status' => 'Developer Track', 'WP Profile' => 'student-six' ) ),
		),
		array(
			rrow( 16, array( 'Name' => 'Student N', 'Email' => 'student.n@example.org', 'Status' => 'Developer Track', 'WordPress Profile' => 'https://profiles.wordpress.org/student-seven/' ) ),
		)
	)
);

$same = problems_of( $plan, 'same_person' );
ck( 'two accounts with one WordPress.org username, and two addresses with one name at one school, give same_person (the addresses in byte order)', array_column( $same, 'who' ), array( 'student.k2@example.org, student.k@example.org', 'student.m2@example.org, student.m@example.org' ) );
ck( 'not blocking, with the look-alike sentence', array_values( array_unique( array_merge( array_column( $same, 'blocks' ), array_column( $same, 'note' ) ) ) ), array( false, 'Two accounts look like one person: the same WordPress.org username, or the same name at one school. Each stays held by its own address; check whether they are one student.' ) );
ck( 'listing both addresses\' rows', $same[0]['records'] ?? null, array( rid( 'S', 11 ), rid( 'S', 12 ) ) );
ck( 'and each stays held by its own address', array( $plan['enrollments'][ rid( 'S', 11 ) ]['user_id'] ?? null, $plan['enrollments'][ rid( 'S', 12 ) ]['user_id'] ?? null ), array( 11, 12 ) );
ck( 'one name at two schools is no case', count( array_filter( $same, static function ( $p ) { return false !== strpos( $p['who'], 'student.m3' ); } ) ), 0 );

$two = problems_of( $plan, 'two_usernames' );
ck( 'one address whose rows carry two WordPress.org usernames gives two_usernames, not blocking', array( array_column( $two, 'who' ), array_column( $two, 'blocks' ), $two[0]['records'] ?? null ), array( array( 'student.n@example.org' ), array( false ), array( rid( 'S', 16 ), rid( 'R', 16 ) ) ) );
ck( 'and is placed by the address', isset( $plan['enrollments'][ rid( 'R', 16 ) ] ), true );
ck( 'no case here blocks', array_values( array_unique( array_column( $plan['problems'], 'blocks' ) ) ), array( false ) );

$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();

// The address is compared exactly, letter case aside: the collation also ignores accents.
account( 30, "stud\xC3\xA9nt.p@example.org" );
account( 31, 'student.p@example.org' );
account( 32, 'student.q@example.org' );

list( $plan, , $context ) = planned(
	rows(
		array(
			srow( 30, array( 'Email' => 'student.p@example.org', 'Status' => 'Interested' ) ),
			srow( 31, array( 'Email' => "stud\xC3\xA9nt.q@example.org", 'Status' => 'Interested' ) ),
			srow( 32, array( 'Email' => "Student.Q@Example.ORG", 'Status' => 'Developer Track' ) ),
			srow( 33, array( 'Email' => "STUD\xC3\x89NT.P@EXAMPLE.ORG", 'Status' => 'Developer Track' ) ),
		),
		array()
	)
);
ck( 'the plain address takes the plain account, though the collation answers the accented one first', $plan['enrollments'][ rid( 'S', 30 ) ]['user_id'] ?? null, 31 );
ck( 'an accented address does not take the plain address\'s account', $plan['enrollments'][ rid( 'S', 31 ) ]['user_id'] ?? null, 0 );
ck( 'the same address in another letter case still does', $plan['enrollments'][ rid( 'S', 32 ) ]['user_id'] ?? null, 32 );
ck( 'an accented address in capitals takes its own accented account', $plan['enrollments'][ rid( 'S', 33 ) ]['user_id'] ?? null, 30 );
ck( 'and by_email holds only exact matches', $context['by_email'], array( 'student.p@example.org' => 31, 'student.q@example.org' => 32, "stud\xC3\xA9nt.p@example.org" => 30 ) );

$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();

// no_account counts a person only when none of their enrollments has an account.
account( 40, 'other.r@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'S', 60 ) ) );

list( $plan ) = planned(
	rows(
		array(
			srow( 60, array( 'Email' => 'student.r@example.org', 'Status' => 'Dropped out' ) ),
			srow( 61, array( 'Email' => 'student.r@example.org', 'Status' => 'Not moving forward' ) ),
		),
		array( rrow( 60, array( 'Email' => 'student.r@example.org', 'Status' => 'Developer Track' ) ) )
	)
);
ck( 'a person with one enrollment on an account and two held by address is not counted no_account', array( $plan['enrollments'][ rid( 'S', 60 ) ]['user_id'] ?? null, $plan['enrollments'][ rid( 'S', 61 ) ]['user_id'] ?? null, $plan['counts']['no_account'] ), array( 40, 0, 0 ) );

$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();

// The silent picks, listed: two accounts with one stamp, and a pair whose rows are stamped to two accounts.
account( 43, 'other.s@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'R', 62 ) ) );
account( 42, 'other.s2@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'R', 62 ) ) );
account( 44, 'other.t@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'S', 63 ) ) );
account( 45, 'other.t2@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'R', 63 ) ) );

list( $plan ) = planned(
	rows(
		array( srow( 63, array( 'Email' => 'student.t@example.org', 'Status' => 'Developer Track' ) ) ),
		array(
			rrow( 62, array( 'Email' => 'student.s@example.org', 'Status' => 'Developer Track' ) ),
			rrow( 63, array( 'Email' => 'student.t@example.org', 'Status' => 'Developer Track' ) ),
		)
	)
);
$same = problems_of( $plan, 'same_person' );
ck( 'two accounts stamped with one record ID: placed on the lowest ID', $plan['enrollments'][ rid( 'R', 62 ) ]['user_id'] ?? null, 42 );
ck( 'a pair whose rows are stamped to two accounts: placed on the report row\'s', $plan['enrollments'][ rid( 'R', 63 ) ]['user_id'] ?? null, 45 );
ck( 'each listed as same_person, not blocking, with the rows', array( array_column( $same, 'who' ), array_column( $same, 'blocks' ), array_column( $same, 'records' ) ), array( array( 'student.s@example.org', 'student.t@example.org' ), array( false, false ), array( array( rid( 'R', 62 ) ), array( rid( 'S', 63 ), rid( 'R', 63 ) ) ) ) );
ck( 'each with a sentence of its own that says what it is', array_column( $same, 'note' ), array(
	'Two accounts carry this row\'s record ID. The enrollment was placed on the older one; check which account is the student\'s.',
	'The two rows of this pair are stamped to different accounts. The enrollment was placed on the report row\'s account; check which account is the student\'s.',
) );

$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();

// One pair whose two rows are stamped apart and whose Students row's ID two accounts carry: both cases, each its own line.
account( 46, 'other.v@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'R', 66 ) ) );
account( 47, 'other.v2@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'S', 66 ) ) );
account( 48, 'other.v3@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'S', 66 ) ) );

list( $plan, , $context ) = planned(
	rows(
		array( srow( 66, array( 'Email' => 'student.v@example.org', 'Status' => 'Developer Track' ) ) ),
		array( rrow( 66, array( 'Email' => 'student.v@example.org', 'Status' => 'Developer Track' ) ) )
	)
);
$same = problems_of( $plan, 'same_person' );
ck( 'a shared stamp and a split pair on one unit: two same_person lines, the shared one first', array( array_column( $same, 'who' ), array_column( $same, 'note' ), $plan['enrollments'][ rid( 'R', 66 ) ]['user_id'] ?? null ), array(
	array( 'student.v@example.org', 'student.v@example.org' ),
	array( $context['notes']['same_person_shared'] ?? 'missing', $context['notes']['same_person_split'] ?? 'missing' ),
	46,
) );
ck( 'and the look-alike note is a sentence that says what to do (the move card shows it under "What to do")', $context['notes']['same_person'] ?? null, 'Two accounts look like one person: the same WordPress.org username, or the same name at one school. Each stays held by its own address; check whether they are one student.' );

$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();

// A username with a letter outside ASCII is no username to group by: no false same_person.
list( $plan ) = planned(
	rows(
		array(
			srow( 64, array( 'Email' => 'student.u@example.org', 'Status' => 'Interested', 'WP Profile' => "stud\xC3\xA9nt-one" ) ),
			srow( 65, array( 'Email' => 'student.u2@example.org', 'Status' => 'Interested', 'WP Profile' => 'studnt-one' ) ),
		),
		array()
	)
);
ck( 'two usernames that differ by a letter outside ASCII are not one person', problems_of( $plan, 'same_person' ), array() );

// The notes of this part.
ck( 'the notes the plan lists', array_intersect_key( $context['notes'], array_flip( array( 'cannot_pair', 'two_usernames', 'link_disagrees' ) ) ), array(
	'cannot_pair'    => 'These rows of one address cannot be told apart. Fill in each Students row\'s "Students Reports" link to its own report row, or correct the status or the start date of the wrong row.',
	'two_usernames'  => 'The rows of this address give two different WordPress.org usernames. The enrollment was placed by the address; correct the wrong username in Airtable.',
	'link_disagrees' => 'The Students row\'s "Students Reports" link names one report row, but the status, track and start date of this address\'s rows point to another. Check which report row is this student\'s, then correct the link or that row.',
) );

// One name for Airtable in every sentence an Administrator reads (section 11, item 102).
ck( 'no sentence of the fill says "the base": each says "Airtable"', array_keys( array_filter( $context['notes'], static function ( $note ) { return 1 === preg_match( '/\bthe base\b/i', $note ); } ) ), array() );

/* ---- pairing (rules 6 and 7) ------------------------------------------- */

echo "\n=== Pairing the two tables ===\n";

$pair_rows = rows(
	array(
		// By the link, though the statuses differ.
		srow( 21, array( 'Email' => 'pair.link@example.org', 'Status' => 'Interested', 'Students Reports' => array( rid( 'R', 21 ) ) ) ),
		// By address and status.
		srow( 22, array( 'Email' => 'pair.status@example.org', 'Status' => 'Developer Track' ) ),
		// By track: two report rows share the state, one the track.
		srow( 23, array( 'Email' => 'pair.track@example.org', 'Status' => 'Developer Track' ) ),
		// By the nearest start: no state and no track in common, 10 days apart.
		srow( 24, array( 'Email' => 'pair.near@example.org', 'Status' => 'Interested', 'Start Date' => '2026-03-01' ) ),
		// 20 days apart: not paired.
		srow( 25, array( 'Email' => 'pair.far@example.org', 'Status' => 'Interested', 'Start Date' => '2026-03-01' ) ),
		// A Students row alone.
		srow( 26, array( 'Email' => 'alone.students@example.org', 'Status' => 'Interested' ) ),
		// Pending graduation on the Students row counts as the report's track.
		srow( 27, array( 'Email' => 'pair.pending@example.org', 'Status' => 'Pending graduation' ) ),
	),
	array(
		rrow( 21, array( 'Email' => 'pair.link@example.org', 'Status' => 'Developer Track' ) ),
		rrow( 22, array( 'Email' => 'pair.status@example.org', 'Status' => 'Developer Track' ) ),
		rrow( 23, array( 'Email' => 'pair.track@example.org', 'Status' => 'Developer Track' ) ),
		rrow( 123, array( 'Email' => 'pair.track@example.org', 'Status' => 'In Sensei' ) ),
		rrow( 24, array( 'Email' => 'pair.near@example.org', 'Status' => 'Paused', 'Internship Start Date' => '2026-03-11' ) ),
		rrow( 25, array( 'Email' => 'pair.far@example.org', 'Status' => 'Paused', 'Internship Start Date' => '2026-03-21' ) ),
		rrow( 27, array( 'Email' => 'pair.pending@example.org', 'Status' => 'Designer Track' ) ),
		// A report row alone.
		rrow( 28, array( 'Email' => 'alone.reports@example.org', 'Status' => 'Designer Track' ) ),
	)
);

list( $plan, $calls ) = planned( $pair_rows );

/**
 * The Airtable IDs a unit of the pairing was made from (section 11, item 78: the pairing checks
 * read the units, so the placement rules of plan task A14a do not hide what was paired).
 */
function from_rows( array $plan, $key ) {
	return isset( $GLOBALS['units']['airtable'][ $key ] ) ? $GLOBALS['units']['airtable'][ $key ] : null;
}

ck( 'a pair by the link', from_rows( $plan, rid( 'R', 21 ) ), array( 'students' => rid( 'S', 21 ), 'reports' => rid( 'R', 21 ), 'feedback' => '' ) );
ck( 'a pair by address and status', from_rows( $plan, rid( 'R', 22 ) ), array( 'students' => rid( 'S', 22 ), 'reports' => rid( 'R', 22 ), 'feedback' => '' ) );
ck( 'a pair by track, the other report row its own enrollment', array( from_rows( $plan, rid( 'R', 23 ) ), from_rows( $plan, rid( 'R', 123 ) ) ), array( array( 'students' => rid( 'S', 23 ), 'reports' => rid( 'R', 23 ), 'feedback' => '' ), array( 'students' => '', 'reports' => rid( 'R', 123 ), 'feedback' => '' ) ) );
ck( 'a pair by the nearest start, 10 days apart', from_rows( $plan, rid( 'R', 24 ) ), array( 'students' => rid( 'S', 24 ), 'reports' => rid( 'R', 24 ), 'feedback' => '' ) );
ck( '20 days apart, the one Students row and the one report row of the address pair by the address', array( from_rows( $plan, rid( 'R', 25 ) ), isset( $plan['enrollments'][ rid( 'S', 25 ) ] ) ), array( array( 'students' => rid( 'S', 25 ), 'reports' => rid( 'R', 25 ), 'feedback' => '' ), false ) );
ck( 'a Students row alone is an enrollment of its own, keyed by its ID', from_rows( $plan, rid( 'S', 26 ) ), array( 'students' => rid( 'S', 26 ), 'reports' => '', 'feedback' => '' ) );
ck( 'a report row alone is one of its own', from_rows( $plan, rid( 'R', 28 ) ), array( 'students' => '', 'reports' => rid( 'R', 28 ), 'feedback' => '' ) );
ck( 'the Students row\'s Pending graduation pairs with the report row on its track', from_rows( $plan, rid( 'R', 27 ) ), array( 'students' => rid( 'S', 27 ), 'reports' => rid( 'R', 27 ), 'feedback' => '' ) );
ck( 'each enrollment\'s key is the report row\'s ID, else the Students row\'s', array_keys( $GLOBALS['units']['airtable'] ), array( rid( 'R', 21 ), rid( 'R', 22 ), rid( 'R', 23 ), rid( 'R', 24 ), rid( 'R', 25 ), rid( 'S', 26 ), rid( 'R', 27 ), rid( 'R', 123 ), rid( 'R', 28 ) ) );
ck( 'and fields[key] says the same', $plan['enrollments'][ rid( 'S', 26 ) ]['fields']['key'] ?? null, rid( 'S', 26 ) );

$counts = $plan['counts'];
ck( 'counts: paired_link, paired_status, paired_track, paired_date, paired_address as built',
	array( $counts['paired_link'], $counts['paired_status'], $counts['paired_track'], $counts['paired_date'], $counts['paired_address'] ),
	array( 1, 2, 1, 1, 1 ) );
ck( 'counts: students_alone, reports_alone, unpaired, link_disagrees as built',
	array( $counts['students_alone'], $counts['reports_alone'], $counts['unpaired'], $counts['link_disagrees'] ),
	array( 1, 2, 0, 0 ) );
ck( 'counts: the rows read, and the persons paired', array( $counts['students_rows'], $counts['reports_rows'], $counts['feedback_rows'], $counts['mentors_rows'], $GLOBALS['units']['persons'] ), array( 7, 8, 0, 0, 8 ) );
ck( 'counts[persons] is the persons with a placed enrollment: the address with two current ones has none (item 98)', $counts['persons'], 7 );
ck( 'no problem when every row pairs or stands alone', pairing_problems( $plan ), array() );
ck( 'plan() is pure while it pairs', $calls, array() );

// One Students row and one report row of one address that share nothing else pair by the address,
// so a disagreement of the two tables is a pair A14a can list, never two silent enrollments.
list( $plan ) = planned(
	rows(
		array(
			srow( 51, array( 'Email' => 'disagree.one@example.org', 'Status' => 'Dropped out' ) ),
			srow( 52, array( 'Email' => 'disagree.two@example.org', 'Status' => 'Pending graduation', 'Start Date' => '2026-01-01' ) ),
			srow( 53, array( 'Email' => 'two.left@example.org', 'Status' => 'Dropped out' ) ),
			srow( 54, array( 'Email' => 'two.left@example.org', 'Status' => 'Interested' ) ),
		),
		array(
			rrow( 51, array( 'Email' => 'disagree.one@example.org', 'Status' => 'Developer Track' ) ),
			rrow( 52, array( 'Email' => 'disagree.two@example.org', 'Status' => 'Graduate', 'Internship Start Date' => '2026-02-15' ) ),
			rrow( 53, array( 'Email' => 'two.left@example.org', 'Status' => 'Developer Track' ) ),
		)
	)
);
ck( 'Students Dropped out with Reports Developer Track, no dates: paired by the address', from_rows( $plan, rid( 'R', 51 ) ), array( 'students' => rid( 'S', 51 ), 'reports' => rid( 'R', 51 ), 'feedback' => '' ) );
ck( 'Students Pending graduation with Reports Graduate, 45 days apart: paired by the address', from_rows( $plan, rid( 'R', 52 ) ), array( 'students' => rid( 'S', 52 ), 'reports' => rid( 'R', 52 ), 'feedback' => '' ) );
ck( 'two Students rows and one report row left are not paired by the address: three enrollments', array( from_rows( $plan, rid( 'S', 53 ) ), from_rows( $plan, rid( 'S', 54 ) ), from_rows( $plan, rid( 'R', 53 ) ) ), array( array( 'students' => rid( 'S', 53 ), 'reports' => '', 'feedback' => '' ), array( 'students' => rid( 'S', 54 ), 'reports' => '', 'feedback' => '' ), array( 'students' => '', 'reports' => rid( 'R', 53 ), 'feedback' => '' ) ) );
ck( 'counted paired_address twice, the rest alone', array( $plan['counts']['paired_address'], $plan['counts']['students_alone'], $plan['counts']['reports_alone'], pairing_problems( $plan ) ), array( 2, 2, 1, array() ) );

// Two Students rows of two addresses whose links name one report row: the tie names both addresses. The report row
// has no address, so both links are followed (section 11, item 162: a link across two addresses is followed only
// within one account, and a row with no address is not across two).
foreach ( array( array( 'b.first@example.org', 'a.second@example.org' ), array( 'a.second@example.org', 'b.first@example.org' ) ) as $order ) {
	list( $plan ) = planned(
		rows(
			array(
				srow( 55, array( 'Email' => $order[0], 'Status' => 'Developer Track', 'Students Reports' => array( rid( 'R', 55 ) ) ) ),
				srow( 56, array( 'Email' => $order[1], 'Status' => 'Developer Track', 'Students Reports' => array( rid( 'R', 55 ) ) ) ),
			),
			array( rrow( 55, array( 'Status' => 'Developer Track' ) ) )
		)
	);
	$tie = problems_of( $plan, 'cannot_pair' );
	ck( 'two addresses linking one report row: one tie naming both addresses in byte order, whatever the read\'s order', array( count( $tie ), $tie[0]['who'] ?? null ), array( 1, 'a.second@example.org, b.first@example.org' ) );
}

// Two takes of one track by one address, no links, the same status: a tie.
$tie_students = array(
	srow( 31, array( 'Email' => 'two.takes@example.org', 'Status' => 'Developer Track' ) ),
	srow( 32, array( 'Email' => 'two.takes@example.org', 'Status' => 'Developer Track' ) ),
);
$tie_reports  = array(
	rrow( 31, array( 'Email' => 'two.takes@example.org', 'Status' => 'Developer Track' ) ),
	rrow( 32, array( 'Email' => 'two.takes@example.org', 'Status' => 'Developer Track' ) ),
);

list( $plan ) = planned( rows( $tie_students, $tie_reports ) );
$tie = problems_of( $plan, 'cannot_pair' );

ck( 'two takes of one track tie: one cannot_pair, blocking', array( count( $tie ), $tie[0]['blocks'] ?? null, $tie[0]['who'] ?? null ), array( 1, true, 'two.takes@example.org' ) );
ck( 'every record ID listed', $tie[0]['records'] ?? null, array( rid( 'S', 31 ), rid( 'S', 32 ), rid( 'R', 31 ), rid( 'R', 32 ) ) );
ck( 'none of them placed, and counted unpaired', array( $plan['enrollments'], $plan['counts']['unpaired'] ), array( array(), 4 ) );

// The same two with the link filled in pair by the link.
$tie_students[0]['fields']['Students Reports'] = array( rid( 'R', 31 ) );
$tie_students[1]['fields']['Students Reports'] = array( rid( 'R', 32 ) );

list( $plan ) = planned( rows( $tie_students, $tie_reports ) );

ck( 'the same two with their links filled in pair by the link', array( from_rows( $plan, rid( 'R', 31 ) ), from_rows( $plan, rid( 'R', 32 ) ), $plan['counts']['paired_link'] ), array( array( 'students' => rid( 'S', 31 ), 'reports' => rid( 'R', 31 ), 'feedback' => '' ), array( 'students' => rid( 'S', 32 ), 'reports' => rid( 'R', 32 ), 'feedback' => '' ), 2 ) );
ck( 'and a link the address join cannot check is no disagreement', array( pairing_problems( $plan ), $plan['counts']['link_disagrees'] ), array( array(), 0 ) );

// Two Students rows whose links name one report row match it equally.
list( $plan ) = planned(
	rows(
		array(
			srow( 33, array( 'Email' => 'one.link@example.org', 'Status' => 'Developer Track', 'Students Reports' => array( rid( 'R', 33 ) ) ) ),
			srow( 34, array( 'Email' => 'one.link@example.org', 'Status' => 'Dropped out', 'Students Reports' => array( rid( 'R', 33 ) ) ) ),
		),
		array( rrow( 33, array( 'Email' => 'one.link@example.org', 'Status' => 'Developer Track' ) ) )
	)
);
$tie = problems_of( $plan, 'cannot_pair' );
ck( 'two links to one report row cannot pair: all three listed, none placed', array( $tie[0]['records'] ?? null, $plan['enrollments'] ), array( array( rid( 'S', 33 ), rid( 'S', 34 ), rid( 'R', 33 ) ), array() ) );

// An address that holds a tie pairs nothing by the address (section 11, item 25): the one
// Students row and the one report row left beside a tie stay two enrollments.
list( $plan ) = planned(
	rows(
		array(
			// Two Students rows choose one report row by the status: a tie of the address join.
			srow( 71, array( 'Email' => 'tie.join@example.org', 'Status' => 'Developer Track' ) ),
			srow( 72, array( 'Email' => 'tie.join@example.org', 'Status' => 'Developer Track' ) ),
			srow( 73, array( 'Email' => 'tie.join@example.org', 'Status' => 'Dropped out' ) ),
			// Two Students rows whose links name one report row: a tie of the link step.
			srow( 74, array( 'Email' => 'tie.link@example.org', 'Status' => 'Developer Track', 'Students Reports' => array( rid( 'R', 74 ) ) ) ),
			srow( 75, array( 'Email' => 'tie.link@example.org', 'Status' => 'Developer Track', 'Students Reports' => array( rid( 'R', 74 ) ) ) ),
			srow( 76, array( 'Email' => 'tie.link@example.org', 'Status' => 'Dropped out' ) ),
		),
		array(
			rrow( 71, array( 'Email' => 'tie.join@example.org', 'Status' => 'Developer Track' ) ),
			rrow( 72, array( 'Email' => 'tie.join@example.org', 'Status' => 'Paused' ) ),
			rrow( 74, array( 'Email' => 'tie.link@example.org', 'Status' => 'Developer Track' ) ),
			rrow( 75, array( 'Email' => 'tie.link@example.org', 'Status' => 'Paused' ) ),
		)
	)
);
ck( 'beside a tie of the address join, the rows left are not paired by the address', array( from_rows( $plan, rid( 'S', 73 ) ), from_rows( $plan, rid( 'R', 72 ) ) ), array( array( 'students' => rid( 'S', 73 ), 'reports' => '', 'feedback' => '' ), array( 'students' => '', 'reports' => rid( 'R', 72 ), 'feedback' => '' ) ) );
ck( 'beside a tie of the link step, likewise', array( from_rows( $plan, rid( 'S', 76 ) ), from_rows( $plan, rid( 'R', 75 ) ) ), array( array( 'students' => rid( 'S', 76 ), 'reports' => '', 'feedback' => '' ), array( 'students' => '', 'reports' => rid( 'R', 75 ), 'feedback' => '' ) ) );
ck( 'and nothing is counted paired_address', array( $plan['counts']['paired_address'], $plan['counts']['students_alone'], $plan['counts']['reports_alone'] ), array( 0, 2, 2 ) );

// A link that names another row than the address join chose.
list( $plan ) = planned(
	rows(
		array(
			srow( 41, array( 'Email' => 'wrong.link@example.org', 'Status' => 'Developer Track', 'Students Reports' => array( rid( 'R', 42 ) ) ) ),
		),
		array(
			rrow( 41, array( 'Email' => 'wrong.link@example.org', 'Status' => 'Developer Track' ) ),
			rrow( 42, array( 'Email' => 'wrong.link@example.org', 'Status' => 'Dropped out' ) ),
		)
	)
);
$wrong = problems_of( $plan, 'link_disagrees' );
ck( 'a link to another row than the address join chose: link_disagrees, blocking, counted once', array( count( $wrong ), $wrong[0]['blocks'] ?? null, $plan['counts']['link_disagrees'] ), array( 1, true, 1 ) );
ck( 'listing the Students row, the link\'s row and the address join\'s', $wrong[0]['records'] ?? null, array( rid( 'S', 41 ), rid( 'R', 42 ), rid( 'R', 41 ) ) );
ck( 'the link wins the pairing', array( from_rows( $plan, rid( 'R', 42 ) ), from_rows( $plan, rid( 'R', 41 ) ) ), array( array( 'students' => rid( 'S', 41 ), 'reports' => rid( 'R', 42 ), 'feedback' => '' ), array( 'students' => '', 'reports' => rid( 'R', 41 ), 'feedback' => '' ) ) );

// A link to a row the read does not hold: the Students row goes to the address join, the ID kept for A14a.
list( $plan ) = planned(
	rows(
		array( srow( 43, array( 'Email' => 'old.link@example.org', 'Status' => 'Developer Track', 'Students Reports' => array( rid( 'R', 99 ) ) ) ) ),
		array( rrow( 43, array( 'Email' => 'old.link@example.org', 'Status' => 'Developer Track' ) ) )
	)
);
ck( 'a link to a row the read does not hold pairs by the address instead', array( from_rows( $plan, rid( 'R', 43 ) ), $plan['counts']['paired_status'], $plan['counts']['paired_link'] ), array( array( 'students' => rid( 'S', 43 ), 'reports' => rid( 'R', 43 ), 'feedback' => '' ), 1, 0 ) );

/* ---- the answer's shape, the groups, the held columns -------------------- */

echo "\n=== The answer ===\n";

list( $plan, , $context ) = planned( $pair_rows );

ck( 'the answer holds 4.9\'s keys', array_keys( $plan ), array( 'read', 'groups', 'enrollments', 'mentors', 'problems', 'gone', 'counts' ) );
ck( 'read is the context\'s read time', array( is_int( $plan['read'] ), $plan['read'], $plan['read'] > 0 ), array( true, $context['read'], true ) );
ck( 'the groups planned', $plan['groups'], array( 'students' ) );
ck( 'an enrollment is fields, hash and user_id', array_keys( $plan['enrollments'][ rid( 'R', 22 ) ] ), array( 'fields', 'hash', 'user_id' ) );
ck( 'counts holds every count 4.9 names, and A15b\'s empty_rows after duplicated', array_keys( $plan['counts'] ), array( 'students_rows', 'reports_rows', 'feedback_rows', 'mentors_rows', 'persons', 'by_state', 'mentors_by_state', 'paired_link', 'paired_status', 'paired_track', 'paired_date', 'paired_address', 'students_alone', 'reports_alone', 'unpaired', 'link_disagrees', 'feedback_no_course', 'feedback_dropped', 'feedback_waiting', 'duplicated', 'empty_rows', 'no_track', 'no_account', 'codes_held' ) );
ck( 'gone and mentors are empty', array( $plan['gone'], $plan['mentors'] ), array( array(), array() ) );

$partial = $pair_rows;
unset( $partial['feedback'] );
list( $plan ) = planned( $partial );
ck( 'a group whose tables are not all present is not planned', array( $plan['groups'], $plan['enrollments'] ), array( array(), array() ) );

$with_mentors            = $pair_rows;
$with_mentors['mentors'] = array( rid( 'M', 1 ) => array( 'id' => rid( 'M', 1 ), 'createdTime' => '2026-01-05T10:00:00.000Z', 'fields' => array() ) );
list( $plan ) = planned( $with_mentors );
ck( 'with the Mentors table present the mentors group is planned too, its rows counted', array( $plan['groups'], $plan['counts']['mentors_rows'] ), array( array( 'students', 'mentors' ), 1 ) );

// No held cell reaches the plan.
$marked = $pair_rows;
foreach ( $marked['students'] as $id => $row ) {
	$marked['students'][ $id ]['fields']['Accessibility needs'] = 'HELD-MARKER-ACCESS';
	$marked['students'][ $id ]['fields']['Notes']               = 'HELD-MARKER-NOTES';
}
list( $plan ) = planned( $marked );
ck( 'no HELD cell\'s value appears anywhere in the plan', false === strpos( json_encode( $plan ), 'HELD-MARKER' ), true );

/* ---- the seams the next tasks build on ----------------------------------- */

echo "\n=== The sealer and the code columns ===\n";

$sealed = new ReflectionMethod( $f, 'sealed' );
$prefix = new ReflectionMethod( $f, 'is_code_column' );
if ( PHP_VERSION_ID < 80100 ) {
	$sealed->setAccessible( true );
	$prefix->setAccessible( true );
}

$GLOBALS['calls'] = array();
ck( 'a code is handed to the sealer and its answer kept', $sealed->invoke( null, 'CODE-MARKER', 'seal_stand_in' ), 'sealed:' . strrev( 'CODE-MARKER' ) );
ck( 'with no sealer the code is held', $sealed->invoke( null, 'CODE-MARKER', null ), null );
ck( 'with a sealer that answers a WP_Error the code is held', $sealed->invoke( null, 'CODE-MARKER', static function () { return new WP_Error( 'wpcpm_secret', 'No key.' ); } ), null );
ck( 'the sealer step calls no WordPress function', $GLOBALS['calls'], array() );
ck( 'the code columns are found by the prefix, in both spellings, and nothing else is',
	array_map( array( $prefix, 'invoke' ), array_fill( 0, 4, null ), array( 'Certificate Code (Intro to Contribution)', 'Certificate code (Foundations Track)', 'Certificate code (Institution track)', 'Certificate code date' ) ),
	array( true, true, true, false ) );

/* ---- the enrollments: state, track, fields and cases (plan task A14a) ---- */

echo "\n=== The status map ===\n";

$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();

/**
 * One planned enrollment's fields, or null when nothing was placed under the key.
 */
function enr( array $plan, $key ) {
	return isset( $plan['enrollments'][ $key ]['fields'] ) ? $plan['enrollments'][ $key ]['fields'] : null;
}

/**
 * The problems of a plan, each as case, who, blocks and records.
 */
function cases_of( array $plan, array $cases ) {
	$out = array();
	foreach ( $plan['problems'] as $p ) {
		if ( in_array( $p['case'], $cases, true ) ) {
			$out[] = array( $p['case'], $p['who'], $p['blocks'], $p['records'] );
		}
	}
	return $out;
}

$students_fixture = json_decode( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'bin/fixtures/students-table-fields.json' ), true );
$reports_fixture  = json_decode( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'bin/fixtures/reports-table-fields.json' ), true );

// The states of design 3.3, with this suite's four live tracks. A track status that is no live
// track here, and the cohort's name, are held by no state.
$want_state = array(
	'Interested'                => 'registered',
	'In Sensei'                 => 'enrolled',
	'In Sensei Self-onboarding' => 'enrolled',
	'Developer Track'           => 'enrolled',
	'Designer Track'            => 'enrolled',
	'Institution track'         => 'enrolled',
	'Paused'                    => 'paused',
	'Pending graduation'        => 'pending',
	'Graduate'                  => 'graduated',
	'Dropped out'               => 'dropped_out',
	'Not moving forward'        => 'not_moving_forward',
	'Fail'                      => 'failed',
	'SPAM'                      => 'spam',
	'Duplicated'                => 'duplicated',
);

$closed_from = array( 'graduated' => 'enrolled', 'dropped_out' => 'enrolled', 'not_moving_forward' => 'enrolled', 'failed' => 'enrolled', 'spam' => 'registered' );

foreach ( array( 'students' => $students_fixture['choices']['Status'], 'reports' => $reports_fixture['status_choices_confirmed'] ) as $table => $choices ) {
	$made = array();
	foreach ( array_values( $choices ) as $i => $status ) {
		$email  = 'status.' . $i . '@example.org';
		$made[] = 'students' === $table ? srow( 200 + $i, array( 'Email' => $email, 'Status' => $status ) ) : rrow( 200 + $i, array( 'Email' => $email, 'Status' => $status ) );
	}

	list( $plan, $calls ) = planned( 'students' === $table ? rows( $made, array() ) : rows( array(), $made ) );

	$got = array();
	$ok  = true;
	foreach ( array_values( $choices ) as $i => $status ) {
		$key    = rid( 'students' === $table ? 'S' : 'R', 200 + $i );
		$fields = enr( $plan, $key );

		if ( null !== $fields ) {
			$got[ $status ] = $fields['state'];
			$want_current   = in_array( $fields['state'], array( 'registered', 'enrolled', 'paused', 'pending' ), true );
			$ok             = $ok && $fields['status'] === $status && $fields['current'] === ( $want_current ? '1' : '' ) && $fields['closed_from'] === ( $want_current ? '' : $closed_from[ $fields['state'] ] );
			continue;
		}

		$unknown        = array_filter( $plan['problems'], static function ( $p ) use ( $key ) { return 'unknown_status' === $p['case'] && in_array( $key, $p['records'], true ); } );
		$got[ $status ] = ! empty( $unknown ) ? 'unknown_status' : ( 'Duplicated' === $status ? 'duplicated' : 'nothing' );
	}

	$want = array();
	foreach ( $choices as $status ) {
		$want[ $status ] = isset( $want_state[ $status ] ) ? $want_state[ $status ] : 'unknown_status';
	}

	ck( 'every ' . $table . ' Status of the fixture maps to its state, or to unknown_status, or makes no enrollment as Duplicated', $got, $want );
	ck( 'each placed with its raw Status, its current flag and its closed-from (Enrolled, Spam: Waiting for a decision)', $ok, true );
	ck( 'Duplicated is counted where the table offers it, and every unknown_status blocks with its note', array( $plan['counts']['duplicated'] === ( in_array( 'Duplicated', $choices, true ) ? 1 : 0 ), array_values( array_unique( array_column( problems_of( $plan, 'unknown_status' ), 'blocks' ) ) ), array_values( array_unique( array_column( problems_of( $plan, 'unknown_status' ), 'note' ) ) ) ), array( true, array( true ), array( 'No state holds this row\'s status, so the row was not placed. Give it one of the program\'s statuses in Airtable.' ) ) );
	ck( 'and by_state counts the placed, in the states\' order', array_keys( $plan['counts']['by_state'] ), array( 'registered', 'enrolled', 'paused', 'pending', 'graduated', 'dropped_out', 'not_moving_forward', 'failed', 'spam' ) );
	ck( 'plan() is pure while it maps the ' . $table . ' statuses', $calls, array() );
}

echo "\n=== The two tables disagree ===\n";

$pair = static function ( $n, $student_status, $report_status ) {
	return array(
		srow( $n, array( 'Email' => 'disagree.' . $n . '@example.org', 'Status' => $student_status, 'Students Reports' => array( rid( 'R', $n ) ) ) ),
		rrow( $n, array( 'Email' => 'disagree.' . $n . '@example.org', 'Status' => $report_status ) ),
	);
};

$d = array(
	$pair( 301, 'Pending graduation', 'Graduate' ),
	$pair( 302, 'Pending graduation', 'Designer Track' ),
	$pair( 303, 'Dropped out', 'Developer Track' ),
	$pair( 304, 'Developer Track', 'Paused' ),
	$pair( 305, 'Institution 84', 'Developer Track' ),
	$pair( 306, 'Developer Track', 'Institution 84' ),
	$pair( 307, 'Developer Track', 'Designer Track' ),
);

list( $plan, $calls ) = planned( rows( array_column( $d, 0 ), array_column( $d, 1 ) ) );

$state_of = static function ( $n ) use ( &$plan ) {
	$fields = enr( $plan, rid( 'R', $n ) );
	return null === $fields ? null : array( $fields['state'], $fields['status'], $fields['track'] );
};

ck( 'Reports Graduate with Students Pending graduation: the report row has moved on and governs (item 91)', $state_of( 301 ), array( 'graduated', 'Graduate', '' ) );
ck( 'Students Pending graduation with Reports on a track: Pending graduation, on the report row\'s track', $state_of( 302 ), array( 'pending', 'Pending graduation', 'designer' ) );
ck( 'Reports on a track with Students Dropped out: placed, with the Reports Status', $state_of( 303 ), array( 'enrolled', 'Developer Track', 'developer' ) );
ck( 'Reports Paused with Students Enrolled: Paused, on the Students row\'s track (item 91)', $state_of( 304 ), array( 'paused', 'Paused', 'developer' ) );
ck( 'an unknown Status on the Students row: the Reports Status governs', $state_of( 305 ), array( 'enrolled', 'Developer Track', 'developer' ) );
ck( 'an unknown Status on the governing row: not placed', $state_of( 306 ), null );
ck( 'two tracks: the Reports track', $state_of( 307 ), array( 'enrolled', 'Designer Track', 'designer' ) );

$sd = static function ( $n, $blocks ) {
	return array( 'status_disagree', 'disagree.' . $n . '@example.org', $blocks, array( rid( 'S', $n ), rid( 'R', $n ) ) );
};
ck( 'status_disagree blocks only when one says current and the other closed', cases_of( $plan, array( 'status_disagree', 'unknown_status' ) ), array(
	$sd( 301, false ),
	$sd( 303, true ),
	$sd( 304, false ),
	$sd( 305, false ),
	array( 'unknown_status', 'disagree.306@example.org', true, array( rid( 'S', 306 ), rid( 'R', 306 ) ) ),
	$sd( 307, false ),
) );
ck( 'each status_disagree with its sentence', array_values( array_unique( array_column( problems_of( $plan, 'status_disagree' ), 'note' ) ) ), array(
	'The Students row still says Pending graduation, but the report row says the student graduated. The report row\'s status was used.',
	'One row of this pair says the student is current and the other says closed. The enrollment was placed with the status that governs; correct the wrong row in Airtable.',
	'The Students row and the Students Reports row give different statuses. The Students Reports status was used, or the Students row\'s Pending graduation.',
) );
ck( 'plan() is pure while it compares the two tables', $calls, array() );

// The other row's track before the weaker steps (item 91), and the other row's words when both
// give one state and the governing words are empty (item 97).
$d = array(
	$pair( 308, 'Developer Track', 'Pending graduation' ),
	$pair( 309, 'Developer Track', '' ),
	$pair( 310, 'Developer Track', 'Dropped out' ),
	$pair( 311, 'Interested', '' ),
	$pair( 312, 'Pending graduation', 'Developer Track' ),
);
foreach ( array( 308, 309, 310 ) as $n ) {
	$d[ $n - 308 ][0]['fields']['Requested track'] = 'Designer Track';
}
list( $plan, $calls ) = planned( rows( array_column( $d, 0 ), array_column( $d, 1 ) ) );
ck( 'Students on a track with Reports Pending graduation: on the Students row\'s track, not the Requested one', $state_of( 308 ), array( 'pending', 'Pending graduation', 'developer' ) );
ck( 'Students on a track with Reports empty: likewise', $state_of( 309 ), array( 'registered', '', 'developer' ) );
ck( 'Students on a track with Reports Dropped out: likewise', $state_of( 310 ), array( 'dropped_out', 'Dropped out', 'developer' ) );
ck( 'Students Interested with Reports empty: one state, the Students row\'s words kept', array( $state_of( 311 ), cases_of( $plan, array( 'status_disagree' ) )[3] ?? 'none' ), array( array( 'registered', 'Interested', '' ), 'none' ) );
ck( 'Students Pending graduation with a report track: pending on that track, no case', array( $state_of( 312 ), count( array_filter( $plan['problems'], static function ( $p ) { return in_array( rid( 'R', 312 ), $p['records'], true ); } ) ) ), array( array( 'pending', 'Pending graduation', 'developer' ), 0 ) );
ck( 'plan() is pure here too', $calls, array() );

// A stale Pending graduation gives way to a graduate only (item 99); beside a Status no state
// holds it still governs (item 82).
list( $plan, $calls ) = planned( rows( array_column( array( $pair( 313, 'Pending graduation', 'Dropped out' ), $pair( 314, 'Pending graduation', 'Institution 84' ) ), 0 ), array_column( array( $pair( 313, 'Pending graduation', 'Dropped out' ), $pair( 314, 'Pending graduation', 'Institution 84' ) ), 1 ) ) );
ck( 'Students Pending graduation with Reports Dropped out: pending, placed, status_disagree blocking', array( $state_of( 313 ), cases_of( $plan, array( 'status_disagree', 'unknown_status' ) )[0] ?? null ), array( array( 'pending', 'Pending graduation', '' ), $sd( 313, true ) ) );
ck( 'Students Pending graduation with a report Status no state holds: pending, placed, status_disagree not blocking', array( $state_of( 314 ), cases_of( $plan, array( 'status_disagree', 'unknown_status' ) )[1] ?? null ), array( array( 'pending', 'Pending graduation', '' ), $sd( 314, false ) ) );
ck( 'plan() is pure with a Pending graduation beside a closed or unknown report row', $calls, array() );

// The rows A13 pinned as having no problem carry these (section 11, item 78).
list( $plan ) = planned( $pair_rows );
ck( 'the pairing rows: three status_disagree, then one address on one track twice current', cases_of( $plan, array( 'status_disagree', 'two_current', 'several_rows', 'past_take', 'unknown_status', 'broken_link' ) ), array(
	array( 'status_disagree', 'pair.link@example.org', false, array( rid( 'S', 21 ), rid( 'R', 21 ) ) ),
	array( 'status_disagree', 'pair.near@example.org', false, array( rid( 'S', 24 ), rid( 'R', 24 ) ) ),
	array( 'status_disagree', 'pair.far@example.org', false, array( rid( 'S', 25 ), rid( 'R', 25 ) ) ),
	array( 'two_current', 'pair.track@example.org', true, array( rid( 'S', 23 ), rid( 'R', 23 ), rid( 'R', 123 ) ) ),
) );
ck( 'and the two current ones are not placed', array( enr( $plan, rid( 'R', 23 ) ), enr( $plan, rid( 'R', 123 ) ) ), array( null, null ) );

list( $plan ) = planned(
	rows(
		array(
			srow( 51, array( 'Email' => 'disagree.one@example.org', 'Status' => 'Dropped out' ) ),
			srow( 52, array( 'Email' => 'disagree.two@example.org', 'Status' => 'Pending graduation', 'Start Date' => '2026-01-01' ) ),
			srow( 53, array( 'Email' => 'two.left@example.org', 'Status' => 'Dropped out' ) ),
			srow( 54, array( 'Email' => 'two.left@example.org', 'Status' => 'Interested' ) ),
		),
		array(
			rrow( 51, array( 'Email' => 'disagree.one@example.org', 'Status' => 'Developer Track' ) ),
			rrow( 52, array( 'Email' => 'disagree.two@example.org', 'Status' => 'Graduate', 'Internship Start Date' => '2026-02-15' ) ),
			rrow( 53, array( 'Email' => 'two.left@example.org', 'Status' => 'Developer Track' ) ),
		)
	)
);
ck( 'the address pairs: one blocking status_disagree, one stale Pending graduation, then two current at one address', cases_of( $plan, array( 'status_disagree', 'two_current', 'several_rows', 'past_take' ) ), array(
	array( 'status_disagree', 'disagree.one@example.org', true, array( rid( 'S', 51 ), rid( 'R', 51 ) ) ),
	array( 'status_disagree', 'disagree.two@example.org', false, array( rid( 'S', 52 ), rid( 'R', 52 ) ) ),
	array( 'two_current', 'two.left@example.org', true, array( rid( 'S', 54 ), rid( 'R', 53 ) ) ),
) );
ck( 'the closed one of that address is placed', array( enr( $plan, rid( 'S', 53 ) )['state'] ?? null, enr( $plan, rid( 'S', 54 ) ), enr( $plan, rid( 'R', 53 ) ) ), array( 'dropped_out', null, null ) );

list( $plan ) = planned( rows( $tie_students, $tie_reports ) );
ck( 'two takes of one track paired by their links, both current: two_current, neither placed', array( cases_of( $plan, array( 'two_current', 'status_disagree' ) ), $plan['enrollments'] ), array(
	array( array( 'two_current', 'two.takes@example.org', true, array( rid( 'S', 31 ), rid( 'S', 32 ), rid( 'R', 31 ), rid( 'R', 32 ) ) ) ),
	array(),
) );


// One holder is every unit that shares an account or an address (item 92): an account stamped with
// row A at an old address, and rows A and B both at one other address.
$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();
account( 70, 'old.address@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'R', 130 ) ) );
list( $plan, $calls ) = planned( rows( array(), array( rrow( 130, array( 'Email' => 'one.holder@example.org', 'Status' => 'Developer Track' ) ), rrow( 131, array( 'Email' => 'one.holder@example.org', 'Status' => 'Paused' ) ) ) ) );
ck( 'an account and an address joined into one holder: two_current, blocking, neither placed', array( cases_of( $plan, array( 'two_current' ) ), $plan['enrollments'] ), array(
	array( array( 'two_current', 'one.holder@example.org', true, array( rid( 'R', 130 ), rid( 'R', 131 ) ) ) ),
	array(),
) );
ck( 'plan() is pure while it joins holders', $calls, array() );

echo "\n=== Duplicated rows set aside, and rows with no address ===\n";

$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();
list( $plan, $calls ) = planned(
	rows(
		array(
			srow( 140, array( 'Email' => 'dup.alone@example.org', 'Status' => 'Developer Track', 'Students Reports' => array( rid( 'R', 140 ) ) ) ),
			srow( 141, array( 'Email' => 'dup.other@example.org', 'Status' => 'Developer Track', 'Students Reports' => array( rid( 'R', 141 ) ) ) ),
			srow( 143, array( 'Email' => 'dup.students@example.org', 'Status' => 'Duplicated' ) ),
			srow( 144, array( 'Email' => 'dup.students@example.org', 'Status' => 'Developer Track' ) ),
		),
		array(
			rrow( 140, array( 'Email' => 'dup.alone@example.org', 'Status' => 'Duplicated' ) ),
			rrow( 141, array( 'Email' => 'dup.other@example.org', 'Status' => 'Duplicated' ) ),
			rrow( 142, array( 'Email' => 'dup.other@example.org', 'Status' => 'Developer Track' ) ),
			rrow( 144, array( 'Email' => 'dup.students@example.org', 'Status' => 'Developer Track' ) ),
		)
	)
);
ck( 'a Students row linked to a Duplicated report row is an enrollment of its own, Enrolled', array( enr( $plan, rid( 'S', 140 ) )['state'] ?? null, enr( $plan, rid( 'S', 140 ) )['airtable'] ?? null ), array( 'enrolled', array( 'students' => rid( 'S', 140 ), 'reports' => '', 'feedback' => '' ) ) );
ck( 'with a real report row at the address, it pairs with that one', from_rows( $plan, rid( 'R', 142 ) ), array( 'students' => rid( 'S', 141 ), 'reports' => rid( 'R', 142 ), 'feedback' => '' ) );
ck( 'a Duplicated Students row beside a real pair: the real two pair', from_rows( $plan, rid( 'R', 144 ) ), array( 'students' => rid( 'S', 144 ), 'reports' => rid( 'R', 144 ), 'feedback' => '' ) );
ck( 'the Duplicated rows make no unit and no enrollment, and are counted', array( isset( $GLOBALS['units']['airtable'][ rid( 'R', 140 ) ] ), isset( $GLOBALS['units']['airtable'][ rid( 'R', 141 ) ] ), isset( $GLOBALS['units']['airtable'][ rid( 'S', 143 ) ] ), array_keys( $plan['enrollments'] ), $plan['counts']['duplicated'] ), array( false, false, false, array( rid( 'S', 140 ), rid( 'R', 142 ), rid( 'R', 144 ) ), 3 ) );
ck( 'a link to a set-aside row is not followed and is no broken_link', array( cases_of( $plan, array( 'broken_link', 'link_disagrees', 'cannot_pair' ) ), $plan['counts']['paired_link'], $plan['counts']['paired_status'] ), array( array(), 0, 2 ) );
ck( 'plan() is pure while it sets rows aside', $calls, array() );

account( 71, 'other.noaddress@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'S', 152 ) ) );
list( $plan, $calls, $context ) = planned(
	rows(
		array(
			srow( 150, array( 'Full Name' => 'Student P', 'Status' => 'Developer Track' ) ),
			srow( 151, array( 'Full Name' => 'Student Q', 'Status' => 'Graduate' ) ),
			srow( 152, array( 'Full Name' => 'Student R', 'Status' => 'Developer Track' ) ),
		),
		array()
	)
);
ck( 'a current row with no address and no account: not placed, no_address, blocking', array( enr( $plan, rid( 'S', 150 ) ), cases_of( $plan, array( 'no_address' ) )[0] ?? null ), array( null, array( 'no_address', '', true, array( rid( 'S', 150 ) ) ) ) );
ck( 'a closed one: placed, listed, not blocking', array( enr( $plan, rid( 'S', 151 ) )['state'] ?? null, cases_of( $plan, array( 'no_address' ) )[1] ?? null ), array( 'graduated', array( 'no_address', '', false, array( rid( 'S', 151 ) ) ) ) );
ck( 'a row with no address found by its stamp is placed on the account, no case', array( enr( $plan, rid( 'S', 152 ) )['user_id'] ?? null, count( problems_of( $plan, 'no_address' ) ) ), array( 71, 2 ) );
ck( 'the two sentences', array_column( problems_of( $plan, 'no_address' ), 'note' ), array(
	'This row has no address and no account, so the enrollment cannot be held for anyone. Add the student\'s address in Airtable.',
	'This closed row has no address and no account. It is kept, held for no one.',
) );
ck( 'plan() is pure with rows that have no address', $calls, array() );

echo "\n=== The track ===\n";

$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();
account( 80, 'other.track@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'R', 81 ), WPCPM_Students_Sync::META_COURSE => 'Designer Track' ) );
account( 87, 'other.track2@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'S', 87 ), WPCPM_Students_Sync::META_COURSE => 'Designer Track' ) );

$frow = static function ( $n, $email, $course, $created = '2026-01-05T10:00:00.000Z', array $more = array() ) {
	return array( 'id' => rid( 'F', $n ), 'createdTime' => $created, 'fields' => array_merge( array( 'Email' => $email, 'Course' => $course ), $more ) );
};

$track_rows = rows(
	array(
		srow( 83, array( 'Email' => 'track.requested@example.org', 'Status' => 'Graduate', 'Requested track' => 'Institution track' ) ),
		srow( 85, array( 'Email' => 'track.waiting@example.org', 'Status' => 'Interested' ) ),
		srow( 86, array( 'Email' => 'track.self@example.org', 'Status' => 'In Sensei Self-onboarding' ) ),
		srow( 87, array( 'Email' => 'track.order@example.org', 'Status' => 'Graduate', 'Requested track' => 'Institution track' ) ),
		srow( 88, array( 'Email' => 'track.order2@example.org', 'Status' => 'Graduate', 'Requested track' => 'Institution track' ) ),
		srow( 89, array( 'Email' => 'track.order3@example.org', 'Status' => 'Dropped out', 'Requested track' => 'Designer Track' ) ),
	),
	array(
		rrow( 81, array( 'Email' => 'track.course@example.org', 'Status' => 'Graduate' ) ),
		rrow( 82, array( 'Email' => 'track.feedback@example.org', 'Status' => 'Graduate' ) ),
		rrow( 84, array( 'Email' => 'track.none@example.org', 'Status' => 'Graduate' ) ),
	)
);
$track_rows['feedback'] = array(
	rid( 'F', 82 ) => $frow( 82, 'Track.Feedback@example.org', 'Developer Track' ),
	rid( 'F', 87 ) => $frow( 87, 'track.order@example.org', 'Developer Track' ),
	rid( 'F', 88 ) => $frow( 88, 'track.order2@example.org', 'Developer Track' ),
	rid( 'F', 89 ) => $frow( 89, 'track.order3@example.org', 'Social Impact' ),
);

list( $plan, $calls ) = planned( $track_rows );

$track_of = static function ( $key ) use ( &$plan ) {
	$fields = enr( $plan, $key );
	return null === $fields ? null : array( $fields['track'], $fields['status'] );
};

ck( 'a Status that names no track: the account\'s course', $track_of( rid( 'R', 81 ) ), array( 'designer', 'Graduate' ) );
ck( 'else the Feedback row\'s Course, by the address in any case', $track_of( rid( 'R', 82 ) ), array( 'developer', 'Graduate' ) );
ck( 'else the Students Requested track', $track_of( rid( 'S', 83 ) ), array( 'institution', 'Graduate' ) );
ck( 'else Not recorded: the track empty, the raw Status kept', $track_of( rid( 'R', 84 ) ), array( '', 'Graduate' ) );
ck( 'In Sensei Self-onboarding is on the In Sensei track, its own words kept', $track_of( rid( 'S', 86 ) ), array( 'contributor', 'In Sensei Self-onboarding' ) );
ck( 'the account\'s course before the Feedback Course and the Requested track', $track_of( rid( 'S', 87 ) ), array( 'designer', 'Graduate' ) );
ck( 'the Feedback Course before the Requested track', $track_of( rid( 'S', 88 ) ), array( 'developer', 'Graduate' ) );
ck( 'a Course that is no live track is passed over', $track_of( rid( 'S', 89 ) ), array( 'designer', 'Dropped out' ) );
ck( 'no_track counts the one with no track found; Waiting for a decision with none is no case', array( $track_of( rid( 'S', 85 ) ), $plan['counts']['no_track'] ), array( array( '', 'Interested' ), 1 ) );
ck( 'plan() is pure while it finds the tracks', $calls, array() );

// Two Feedback rows of one address on two Courses: the older row's Course is taken.
$order = rows( array(), array( rrow( 160, array( 'Email' => 'track.two.feedback@example.org', 'Status' => 'Graduate' ) ) ) );
$order['feedback'] = array(
	rid( 'F', 161 ) => $frow( 161, 'track.two.feedback@example.org', 'Designer Track', '2026-03-01T10:00:00.000Z' ),
	rid( 'F', 160 ) => $frow( 160, 'track.two.feedback@example.org', 'Developer Track', '2026-02-01T10:00:00.000Z' ),
);
list( $plan ) = planned( $order );
$first_track = enr( $plan, rid( 'R', 160 ) )['track'] ?? null;
$order['feedback'][ rid( 'F', 161 ) ]['createdTime'] = '2026-01-01T10:00:00.000Z';
list( $plan ) = planned( $order );
ck( 'two Feedback Courses of one address: the older row\'s, whatever the read\'s order', array( $first_track, enr( $plan, rid( 'R', 160 ) )['track'] ?? null ), array( 'developer', 'designer' ) );

echo "\n=== Several rows of one address ===\n";

$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();
// Two addresses on two accounts: two holders.
account( 99, 'other.holder@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'R', 100 ) ) );
account( 97, 'other.holder3@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'R', 101 ) ) );

$several_rows = rows(
	array(),
	array(
		rrow( 91, array( 'Email' => 'several@example.org', 'Status' => 'Graduate', 'Internship Start Date' => '2025-09-01' ) ),
		rrow( 92, array( 'Email' => 'several@example.org', 'Status' => 'Dropped out', 'Internship Start Date' => '2024-02-01' ) ),
		rrow( 93, array( 'Email' => 'several@example.org', 'Status' => 'Fail', 'Internship Start Date' => '2025-02-01' ) ),
		rrow( 94, array( 'Email' => 'several@example.org', 'Status' => 'Developer Track', 'Internship Start Date' => '2026-02-01' ) ),
		rrow( 95, array( 'Email' => 'two.current@example.org', 'Status' => 'Developer Track' ) ),
		rrow( 96, array( 'Email' => 'two.current@example.org', 'Status' => 'Paused' ) ),
		rrow( 97, array( 'Email' => 'past.take@example.org', 'Status' => 'Developer Track', 'Internship Start Date' => '2026-02-01' ) ),
		rrow( 98, array( 'Email' => 'past.take@example.org', 'Status' => 'Graduate', 'Internship Start Date' => '2025-02-01' ) ),
		rrow( 100, array( 'Email' => 'holder.a@example.org', 'Status' => 'Developer Track' ) ),
		rrow( 101, array( 'Email' => 'holder.b@example.org', 'Status' => 'Designer Track' ) ),
	)
);
$several_rows['feedback'] = array( rid( 'F', 98 ) => $frow( 98, 'past.take@example.org', 'Developer Track' ) );
list( $plan, $calls ) = planned( $several_rows );
ck( 'three closed takes and one current at one address: all placed', array( enr( $plan, rid( 'R', 91 ) )['state'] ?? null, enr( $plan, rid( 'R', 92 ) )['state'] ?? null, enr( $plan, rid( 'R', 93 ) )['state'] ?? null, enr( $plan, rid( 'R', 94 ) )['state'] ?? null ), array( 'graduated', 'dropped_out', 'failed', 'enrolled' ) );
ck( 'several_rows, past_take and two_current as the rules say', cases_of( $plan, array( 'several_rows', 'past_take', 'two_current' ) ), array(
	array( 'two_current', 'two.current@example.org', true, array( rid( 'R', 95 ), rid( 'R', 96 ) ) ),
	array( 'several_rows', 'past.take@example.org', false, array( rid( 'R', 98 ), rid( 'R', 97 ) ) ),
	array( 'several_rows', 'several@example.org', false, array( rid( 'R', 92 ), rid( 'R', 93 ), rid( 'R', 91 ), rid( 'R', 94 ) ) ),
	array( 'past_take', 'past.take@example.org', false, array( rid( 'R', 98 ), rid( 'R', 97 ) ) ),
) );
ck( 'two current neither placed; a past take both placed', array( enr( $plan, rid( 'R', 95 ) ), enr( $plan, rid( 'R', 96 ) ), enr( $plan, rid( 'R', 97 ) )['track'] ?? null, enr( $plan, rid( 'R', 98 ) )['track'] ?? null ), array( null, null, 'developer', 'developer' ) );
ck( 'by_state counts the placed in the states\' order', $plan['counts']['by_state'], array( 'enrolled' => 4, 'graduated' => 2, 'dropped_out' => 1, 'failed' => 1 ) );
ck( 'the notes of the three', array( $context['notes']['several_rows'] ?? null, $context['notes']['two_current'] ?? null, $context['notes']['past_take'] ?? null ), array(
	'This address is on several student rows. Each row is its own enrollment, in start order.',
	'This person holds two current enrollments, so neither was placed. Give the one that ended a closed status in Airtable.',
	'This address took one track twice. The closed enrollment is kept as a past take beside the current one.',
) );

ck( 'two addresses on two accounts are two holders: both placed', array( enr( $plan, rid( 'R', 100 ) )['user_id'] ?? null, enr( $plan, rid( 'R', 101 ) )['user_id'] ?? null ), array( 99, 97 ) );

// One account holds one address's row by its stamp and the other's by its address: one holder.
$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();
account( 93, 'holder.b@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'R', 100 ) ) );
list( $plan ) = planned( rows( array(), array( rrow( 100, array( 'Email' => 'holder.a@example.org', 'Status' => 'Developer Track' ) ), rrow( 101, array( 'Email' => 'holder.b@example.org', 'Status' => 'Designer Track' ) ) ) ) );
ck( 'two addresses held by one account, both current: two_current per holder, neither placed', array( cases_of( $plan, array( 'two_current' ) ), enr( $plan, rid( 'R', 100 ) ), enr( $plan, rid( 'R', 101 ) ) ), array(
	array( array( 'two_current', 'holder.a@example.org, holder.b@example.org', true, array( rid( 'R', 100 ), rid( 'R', 101 ) ) ) ),
	null,
	null,
) );
ck( 'plan() is pure while it places several rows', $calls, array() );

echo "\n=== Every field ===\n";

$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ] = array(
	'v'            => WPCPM_Mentors_Sync::LOOKUPS_VERSION,
	'institutions' => array( rid( 'I', 1 ) => 'School A', rid( 'I', 2 ) => 'School B' ),
	'teams'        => array( rid( 'T', 1 ) => 'Core', rid( 'T', 2 ) => 'Docs' ),
);
// The live tracks' questions: one answer column, one file column (the screenshots' own, A18).
$GLOBALS['filters']['wpcpm_report_form_fields'] = static function ( $fields, $track ) {
	if ( 'developer' === $track ) {
		$fields['Project summary']        = array( 'type' => 'textarea' );
		$fields['Pull request link']      = array( 'type' => 'url' );
		$fields['Screenshot of the work'] = array( 'type' => 'image' );
	}
	return $fields;
};

$field_rows = rows(
	array(
		srow( 110, array(
			'Full Name' => 'Student F1 S', 'Email' => 'fields.one@example.org', 'WP Profile' => 'https://profiles.wordpress.org/student-eight/',
			'Status' => 'Developer Track', 'Students Reports' => array( rid( 'R', 110 ) ), 'Requested track' => 'Developer Track',
			'Dropped out reason' => 'Withdrew', 'Educational Institutions' => array( rid( 'I', 1 ) ), 'Tutor ' => 'Tutor A',
			'Tutor email' => 'tutor.a@example.org', 'Tutors official' => array( rid( 'U', 1 ), rid( 'U', 2 ) ),
			'Start Date' => '2026-02-01', 'End Date' => '2026-06-30', 'Your field of study' => 'Computer science',
			'Languages' => array( rid( 'L', 1 ) ), 'Prefered language' => array( rid( 'L', 2 ) ), 'Total hours' => 120,
			'English and proactivity acceptance' => true, 'Privacy Policy Compliance' => true, 'Site import key' => 'import-1',
			'HelpScout' => 'https://help.example.org/1', 'Accessibility needs' => 'HELD-MARKER-ACCESS', 'Notes' => 'HELD-MARKER-NOTES',
		) ),
		srow( 111, array(
			'Full Name' => 'Student F2 S', 'Email' => 'fields.two@example.org', 'WP Profile' => 'student-ten', 'Status' => 'Graduate',
			'Students Reports' => array( rid( 'R', 111 ) ), 'Tutors official' => array( rid( 'U', 3 ) ),
		) ),
		srow( 113, array( 'Email' => 'fields.spam@example.org', 'Status' => 'SPAM' ) ),
		srow( 114, array( 'Email' => 'fields.school@example.org', 'Status' => 'Interested', 'Educational Institutions' => array( rid( 'I', 7 ) ) ) ),
		srow( 115, array( 'Email' => 'fields.gone@example.org', 'Status' => 'Interested', 'Students Reports' => array( rid( 'R', 999 ) ) ) ),
	),
	array(
		rrow( 110, array(
			'Name' => ' Student F1 R ', 'Email' => 'Fields.One@Example.org', 'WordPress Profile' => 'https://profiles.wordpress.org/student-nine/',
			'Status' => 'Developer Track', 'Educational institution' => array( rid( 'I', 2 ) ), 'Mentor' => array( rid( 'M', 1 ) ),
			'Internship Start Date' => '2026-01-15', 'Internship End Date' => '2026-07-15', 'Hours' => 42.5, 'Slack Name' => 'student-r',
			'Personal Website URL' => 'https://student.example.org', 'Main Contribution Team' => array( rid( 'T', 1 ), rid( 'T', 9 ), rid( 'T', 2 ) ),
			'Student report last edited' => '2026-03-01T10:00:00.000Z', 'Permanent contact email' => 'perm.one@example.org',
			'Alumni program: personal email' => 'alum.one@example.org', 'Alumni program: mentoring opt-in' => true,
			'Project summary' => 'A plugin', 'Pull request link' => '', 'Screenshot of the work' => array( array( 'id' => 'att1', 'filename' => 'a.png' ) ),
			'A column no track asks' => 'NOT-READ-MARKER',
		) ),
		rrow( 111, array(
			'Status' => 'Graduate', 'Educational institution' => array( rid( 'I', 2 ) ), 'Internship Start Date' => '2025-01-10',
			'Internship End Date' => '2025-05-10',
		) ),
		rrow( 112, array( 'Name' => 'Student F3', 'Email' => 'fields.three@example.org', 'Status' => 'Designer Track' ) ),
	)
);
$field_rows['feedback'] = array( rid( 'F', 110 ) => $frow( 110, 'fields.one@example.org', 'Developer Track', '2026-01-05T10:00:00.000Z', array( 'Review' => 'HELD-MARKER-REVIEW', 'F1 - What was hardest or most confusing?' => 'HELD-MARKER-FREE' ) ) );

list( $plan, $calls, $context ) = planned( $field_rows );

ck( 'a full pair: every field of design 3.2 from its column', enr( $plan, rid( 'R', 110 ) ), array(
	'key'          => rid( 'R', 110 ),
	'user_id'      => 0,
	'name'         => 'Student F1 R',
	'email'        => 'fields.one@example.org',
	'username'     => 'student-nine',
	'track'        => 'developer',
	'status'       => 'Developer Track',
	'state'        => 'enrolled',
	'current'      => '1',
	'closed_from'  => '',
	'reason'       => 'Withdrew',
	'institution'  => rid( 'I', 1 ),
	'mentor'       => rid( 'M', 1 ),
	'tutor'        => array( 'name' => 'Tutor A', 'email' => 'tutor.a@example.org', 'official' => array( rid( 'U', 1 ), rid( 'U', 2 ) ) ),
	'start'        => '2026-02-01',
	'end'          => '2026-06-30',
	'hours'        => '42.5',
	'answers'      => array( 'WordPress Profile' => 'https://profiles.wordpress.org/student-nine/', 'Slack Name' => 'student-r', 'Personal Website URL' => 'https://student.example.org', 'Main Contribution Team' => 'Core, Docs', 'Project summary' => 'A plugin' ),
	'edited'       => '2026-03-01T10:00:00.000Z',
	'registration' => array(
		'Your field of study'                => 'Computer science',
		'Languages'                          => rid( 'L', 1 ),
		'Prefered language'                  => rid( 'L', 2 ),
		'Total hours'                        => '120',
		'English and proactivity acceptance' => '1',
		'Privacy Policy Compliance'          => '1',
		'Requested track'                    => 'Developer Track',
		'Site import key'                    => 'import-1',
	),
	'graduation'   => array( 'date' => '', 'code_date' => '' ),
	'alumni'       => array( 'Permanent contact email' => 'perm.one@example.org', 'Alumni program: personal email' => 'alum.one@example.org', 'Alumni program: mentoring opt-in' => '1' ),
	// Plan task A14b places the Feedback row: its ID, and no entry, since it holds free text alone.
	'feedback'     => array(),
	'help_desk'    => 'https://help.example.org/1',
	'airtable'     => array( 'students' => rid( 'S', 110 ), 'reports' => rid( 'R', 110 ), 'feedback' => rid( 'F', 110 ) ),
) );

$f2 = enr( $plan, rid( 'R', 111 ) );
ck( 'the fallbacks: the name, address and username from the Students row; the school and dates from the report row', array( $f2['name'] ?? null, $f2['email'] ?? null, $f2['username'] ?? null, $f2['institution'] ?? null, $f2['start'] ?? null, $f2['end'] ?? null ), array( 'Student F2 S', 'fields.two@example.org', 'student-ten', rid( 'I', 2 ), '2025-01-10', '2025-05-10' ) );
ck( 'the tutor from the Tutors official link alone, and nothing else to hand on', array( $f2['tutor'] ?? null, $f2['mentor'] ?? null, $f2['hours'] ?? null, $f2['answers'] ?? null, $f2['state'] ?? null, $f2['closed_from'] ?? null, $f2['current'] ?? null ), array( array( 'name' => '', 'email' => '', 'official' => array( rid( 'U', 3 ) ) ), '', '', array(), 'graduated', 'enrolled', '' ) );
ck( 'a username from the Students row alone is the enrollment\'s username and no answer: the report form was never given one', array( $f2['username'] ?? null, isset( $f2['answers']['WordPress Profile'] ) ), array( 'student-ten', false ) );
$f3 = enr( $plan, rid( 'R', 112 ) );
ck( 'a report row alone: the Students fields in their empty shapes', array( $f3['tutor'] ?? null, $f3['registration'] ?? null, $f3['reason'] ?? null, $f3['help_desk'] ?? null, $f3['airtable'] ?? null ), array( array( 'name' => '', 'email' => '', 'official' => array() ), array(), '', '', array( 'students' => '', 'reports' => rid( 'R', 112 ), 'feedback' => '' ) ) );
ck( 'Spam is closed from Waiting for a decision', array( enr( $plan, rid( 'S', 113 ) )['state'] ?? null, enr( $plan, rid( 'S', 113 ) )['closed_from'] ?? null ), array( 'spam', 'registered' ) );

$never = array();
foreach ( $plan['enrollments'] as $one ) {
	$never = array_merge( $never, array_intersect( array_keys( $one['fields'] ), array( 'access', 'files', 'graduates_on', 'mailed', 'source' ) ) );
}
ck( 'no enrollment plans access, files, graduates_on, mailed or source', array_values( array_unique( $never ) ), array() );
$encoded = json_encode( $plan );
ck( 'no HELD column\'s value appears anywhere in the plan, nor a column no track asks', array( strpos( $encoded, 'HELD-MARKER' ), strpos( $encoded, 'NOT-READ-MARKER' ) ), array( false, false ) );
ck( 'the context carries the answer columns: the questions\' text columns, never a file column', $context['answer_columns'] ?? null, array( 'Project summary', 'Pull request link' ) );

ck( 'a school that no longer exists: the field left empty, broken_link with the old ID', array( enr( $plan, rid( 'S', 114 ) )['institution'] ?? null, cases_of( $plan, array( 'broken_link' ) ) ), array( '', array(
	array( 'broken_link', 'fields.school@example.org', false, array( rid( 'S', 114 ), rid( 'I', 7 ) ) ),
	array( 'broken_link', 'fields.gone@example.org', false, array( rid( 'S', 115 ), rid( 'R', 999 ) ) ),
) ) );
ck( 'a Students Reports link to a row the read does not hold: the Students ID the key, no report ID kept', array( enr( $plan, rid( 'S', 115 ) )['key'] ?? null, enr( $plan, rid( 'S', 115 ) )['airtable'] ?? null ), array( rid( 'S', 115 ), array( 'students' => rid( 'S', 115 ), 'reports' => '', 'feedback' => '' ) ) );
ck( 'the two broken links\' sentences', array_column( problems_of( $plan, 'broken_link' ), 'note' ), array(
	'The row\'s school link names an institution that no longer exists. The school was left empty; correct the link in Airtable.',
	'The Students row\'s "Students Reports" link names a row that no longer exists. The link was left out; correct it in Airtable.',
) );
ck( 'plan() is pure while it reads every field', $calls, array() );

ck( 'context() leaves the linked cells\' names empty for now (A16b fills them)', $context['links'] ?? null, array() );
ck( 'context() sets the keyed fingerprint of the sealing', $context['fingerprint'] ?? null, array( 'WPCPM_Secret', 'fingerprint' ) );
list( $plan ) = planned( $field_rows, 'seal_stand_in', array( 'links' => array( rid( 'L', 1 ) => 'Language A' ) ) );
ck( 'registration\'s linked cells are their names, an ID the map does not hold kept as it is (item 96)', array( enr( $plan, rid( 'R', 110 ) )['registration']['Languages'] ?? null, enr( $plan, rid( 'R', 110 ) )['registration']['Prefered language'] ?? null ), array( 'Language A', rid( 'L', 2 ) ) );

// The school list is the site's copy of the Institutions table joined with the sync's lookups (item 97).
$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ] = array( 'v' => WPCPM_Institutions_Index::VERSION, 'read' => 1, 'rows' => array( rid( 'I', 7 ) => array( 'name' => 'School C' ) ) );
list( $plan, , $context ) = planned( $field_rows );
ck( 'a school the site\'s copy holds and the lookups do not is no gone school', array( $context['institutions'], enr( $plan, rid( 'S', 114 ) )['institution'] ?? null, count( problems_of( $plan, 'broken_link' ) ) ), array( array( rid( 'I', 1 ), rid( 'I', 2 ), rid( 'I', 7 ) ), rid( 'I', 7 ), 1 ) );
$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows'] = array( rid( 'I', 8 ) => array( 'name' => 'School D' ) );
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ]['institutions'] = array();
list( $plan ) = planned( $field_rows );
ck( 'with the lookups empty and the site\'s copy not, every school it lacks is gone', array( enr( $plan, rid( 'S', 114 ) )['institution'] ?? null, enr( $plan, rid( 'R', 110 ) )['institution'] ?? null, count( problems_of( $plan, 'broken_link' ) ) ), array( '', '', 4 ) );
unset( $GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ] );

$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ]['institutions'] = array();
list( $plan ) = planned( $field_rows );
ck( 'with no list of institutions on the site, a school is kept as read and no case is raised', array( enr( $plan, rid( 'S', 114 ) )['institution'] ?? null, count( problems_of( $plan, 'broken_link' ) ) ), array( rid( 'I', 7 ), 1 ) );

echo "\n=== The certificate code ===\n";

$code_rows = rows(
	array(),
	array(
		rrow( 120, array( 'Email' => 'code.one@example.org', 'Status' => 'Graduate', 'Graduation date' => '2026-05-02', 'Certificate code date' => '2026-05-01', 'Certificate Code (Intro to Contribution)' => 'CODE-MARKER-ONE' ) ),
		rrow( 121, array( 'Email' => 'code.two@example.org', 'Status' => 'Graduate', 'Certificate code (Foundations Track)' => 'CODE-MARKER-TWO', 'Certificate code (Institution track)' => '' ) ),
		rrow( 122, array( 'Email' => 'code.none@example.org', 'Status' => 'Graduate', 'Graduation date' => '2026-05-03' ) ),
	)
);

$GLOBALS['sealed_in'] = array();
function seal_recording( $code ) {
	$GLOBALS['sealed_in'][] = $code;
	return 'sealed:' . strrev( (string) $code );
}
function seal_random( $code ) {
	return 'sealed:' . bin2hex( random_bytes( 8 ) );
}

/**
 * The keys of the enrollments whose hash differs between two plans.
 */
$changed = static function ( array $a, array $b ) {
	$out = array();
	foreach ( $a['enrollments'] as $key => $one ) {
		if ( $one['hash'] !== $b['enrollments'][ $key ]['hash'] ) {
			$out[] = $key;
		}
	}
	return $out;
};

list( $plan, $calls ) = planned( $code_rows, 'seal_recording' );
ck( 'a code in either spelling of the prefix is found and handed to the sealer', $GLOBALS['sealed_in'], array( 'CODE-MARKER-ONE', 'CODE-MARKER-TWO' ) );
ck( 'and kept sealed in graduation beside its dates', array( enr( $plan, rid( 'R', 120 ) )['graduation'] ?? null, enr( $plan, rid( 'R', 122 ) )['graduation'] ?? null ), array( array( 'date' => '2026-05-02', 'code_date' => '2026-05-01', 'code' => 'sealed:' . strrev( 'CODE-MARKER-ONE' ) ), array( 'date' => '2026-05-03', 'code_date' => '' ) ) );
ck( 'the code is nowhere in the plan in the clear, and none is held', array( strpos( json_encode( $plan ), 'CODE-MARKER' ), $plan['counts']['codes_held'] ), array( false, 0 ) );
ck( 'plan() is pure while it seals', $calls, array() );
$sealed_hash = $plan['enrollments'][ rid( 'R', 120 ) ]['hash'];

list( $plan ) = planned( $code_rows, null );
ck( 'with no sealer the code is left out and counted codes_held', array( enr( $plan, rid( 'R', 120 ) )['graduation'] ?? null, $plan['counts']['codes_held'] ), array( array( 'date' => '2026-05-02', 'code_date' => '2026-05-01' ), 2 ) );
ck( 'and the first plan with a sealer changes the hash', $plan['enrollments'][ rid( 'R', 120 ) ]['hash'] !== $sealed_hash, true );

list( $plan ) = planned( $code_rows, static function () { return new WP_Error( 'wpcpm_secret', 'No key.' ); } );
ck( 'with a sealer that answers a WP_Error, likewise', array( isset( enr( $plan, rid( 'R', 120 ) )['graduation']['code'] ), $plan['counts']['codes_held'] ), array( false, 2 ) );
ck( 'an entry whose code was held says so beside its hash; one with no code does not (item 95)', array( $plan['enrollments'][ rid( 'R', 120 ) ]['held'] ?? null, $plan['enrollments'][ rid( 'R', 121 ) ]['held'] ?? null, array_key_exists( 'held', $plan['enrollments'][ rid( 'R', 122 ) ] ) ), array( true, true, false ) );
list( $plan ) = planned( $code_rows, 'seal_stand_in' );
ck( 'and a sealed one carries no held key', array_key_exists( 'held', $plan['enrollments'][ rid( 'R', 120 ) ] ), false );

// A code of another track than the enrollment's own: its graduation names the track the code column is of.
$code_tracks = array( 'tracks' => array( 'In Sensei' => 'contributor', 'Developer Track' => 'developer', 'Foundations Track' => 'found', 'Foundations Track (Example School)' => 'found-example', 'WordPress Credits Intro to Contribution' => 'intro-contribution' ) );
$code_of     = static function ( $status, $column, $seal = 'seal_stand_in', $tracks = null ) use ( $code_tracks ) {
	list( $plan ) = planned( rows( array(), array( rrow( 124, array( 'Email' => 'code.track@example.org', 'Status' => $status, 'Certificate code date' => '2026-10-13', $column => 'CODE-MARKER-TRACK' ) ) ) ), $seal, null === $tracks ? $code_tracks : array( 'tracks' => $tracks ) );
	$held         = enr( $plan, rid( 'R', 124 ) );
	return array( $held['track'] ?? null, $held['graduation']['track'] ?? null, isset( $held['graduation']['code'] ) );
};
ck( 'a Foundations code on an enrollment now on the 150-hour track is kept, and named the Foundations Track\'s', $code_of( 'In Sensei', 'Certificate code (Foundations Track)' ), array( 'contributor', 'found', true ) );
ck( 'a column named by part of one track\'s words is that track\'s', array( $code_of( 'In Sensei', 'Certificate code (Example School)' ), $code_of( 'In Sensei', 'Certificate Code (Intro to Contribution)' ) ), array( array( 'contributor', 'found-example', true ), array( 'contributor', 'intro-contribution', true ) ) );
ck( 'a code of the enrollment\'s own track names none, as before', $code_of( 'Developer Track', 'Certificate code (Developer Track)' ), array( 'developer', null, true ) );
ck( 'a column no live track\'s words hold, or two tracks\' do, names none', array( $code_of( 'In Sensei', 'Certificate code (Retired track)' ), $code_of( 'In Sensei', 'Certificate code (Foundations)' ), $code_of( 'In Sensei', 'Certificate code ()' ) ), array( array( 'contributor', null, true ), array( 'contributor', null, true ), array( 'contributor', null, true ) ) );
ck( 'a code held back names its track too, so a stored one keeps its own', $code_of( 'In Sensei', 'Certificate code (Foundations Track)', null ), array( 'contributor', 'found', false ) );

// The keyed fingerprint (item 95): the hash covers it in place of the marker.
function fingerprint_stand_in( $code ) {
	return 'FINGERPRINT-' . md5( (string) $code );
}
$fp = array( 'fingerprint' => 'fingerprint_stand_in' );
list( $fone ) = planned( $code_rows, 'seal_random', $fp );
list( $ftwo ) = planned( $code_rows, 'seal_random', $fp );
$recoded = $code_rows;
$recoded['reports'][ rid( 'R', 120 ) ]['fields']['Certificate Code (Intro to Contribution)'] = 'CODE-MARKER-ONE-CORRECTED';
list( $fthree ) = planned( $recoded, 'seal_random', $fp );
list( $mone ) = planned( $code_rows, 'seal_random' );
list( $mtwo ) = planned( $recoded, 'seal_random' );
ck( 'with a fingerprint and a random sealer, two plans give equal hashes', array_column( $fone['enrollments'], 'hash' ), array_column( $ftwo['enrollments'], 'hash' ) );
ck( 'a corrected code in the same column on the same date changes that hash alone', $changed( $fone, $fthree ), array( rid( 'R', 120 ) ) );
ck( 'without a fingerprint the marker cannot tell the two codes apart', $changed( $mone, $mtwo ), array() );
ck( 'neither the plain code nor its fingerprint is anywhere in the plan', array( strpos( json_encode( array( $fone, $fthree ) ), 'CODE-MARKER' ), strpos( json_encode( array( $fone, $fthree ) ), 'FINGERPRINT-' ) ), array( false, false ) );
list( $ferr ) = planned( $code_rows, 'seal_random', array( 'fingerprint' => static function () { return new WP_Error( 'wpcpm_private_key', 'No key.' ); } ) );
ck( 'a fingerprint that answers a WP_Error leaves the marker', array_column( $ferr['enrollments'], 'hash' ), array_column( $mone['enrollments'], 'hash' ) );

// Two code columns with a value: the first by name, case ignored, is sealed, and the row listed.
$GLOBALS['sealed_in'] = array();
list( $plan, $calls ) = planned( rows( array(), array( rrow( 123, array( 'Email' => 'code.two.columns@example.org', 'Status' => 'Graduate', 'Certificate Code (Intro to Contribution)' => 'CODE-MARKER-THREE', 'Certificate code (Foundations Track)' => 'CODE-MARKER-FOUR' ) ) ) ), 'seal_recording' );
ck( 'two code columns: "Certificate code (Foundations Track)" wins over "Certificate Code (Intro to Contribution)", case ignored', array( $GLOBALS['sealed_in'], enr( $plan, rid( 'R', 123 ) )['graduation']['code'] ?? null ), array( array( 'CODE-MARKER-FOUR' ), 'sealed:' . strrev( 'CODE-MARKER-FOUR' ) ) );
ck( 'and the row is listed two_codes, not blocking, with its sentence', array( cases_of( $plan, array( 'two_codes' ) ), array_column( problems_of( $plan, 'two_codes' ), 'note' ) ), array(
	array( array( 'two_codes', 'code.two.columns@example.org', false, array( rid( 'R', 123 ) ) ) ),
	array( 'This row holds a certificate code in more than one column. The record keeps one; clear the other in Airtable.' ),
) );
ck( 'plan() is pure with two code columns', $calls, array() );

list( $one ) = planned( $code_rows, 'seal_random' );
list( $two ) = planned( $code_rows, 'seal_random' );
ck( 'a sealer that answers another string each call: the sealed values differ, the hashes do not', array( enr( $one, rid( 'R', 120 ) )['graduation']['code'] !== enr( $two, rid( 'R', 120 ) )['graduation']['code'], array_column( $one['enrollments'], 'hash' ) === array_column( $two['enrollments'], 'hash' ) ), array( true, true ) );

$moved = $code_rows;
unset( $moved['reports'][ rid( 'R', 120 ) ]['fields']['Certificate Code (Intro to Contribution)'] );
$moved['reports'][ rid( 'R', 120 ) ]['fields']['Certificate code (Foundations Track)'] = 'CODE-MARKER-ONE';
list( $three ) = planned( $moved, 'seal_random' );
$dated = $code_rows;
$dated['reports'][ rid( 'R', 120 ) ]['fields']['Certificate code date'] = '2026-05-09';
list( $four ) = planned( $dated, 'seal_random' );
ck( 'a code moved to another code column changes that enrollment\'s hash alone', $changed( $one, $three ), array( rid( 'R', 120 ) ) );
ck( 'a changed code date changes that enrollment\'s hash alone', $changed( $one, $four ), array( rid( 'R', 120 ) ) );

echo "\n=== The hash ===\n";

$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ]['institutions'] = array( rid( 'I', 1 ) => 'School A', rid( 'I', 2 ) => 'School B' );
list( $one ) = planned( $field_rows );
list( $two ) = planned( $field_rows );
ck( 'every hash is 64 hex characters', count( array_filter( array_column( $one['enrollments'], 'hash' ), static function ( $h ) { return 1 === preg_match( '/^[0-9a-f]{64}$/', $h ); } ) ), count( $one['enrollments'] ) );
ck( 'the same rows planned twice give the same hashes', array_column( $one['enrollments'], 'hash' ), array_column( $two['enrollments'], 'hash' ) );

$edited = $field_rows;
$edited['reports'][ rid( 'R', 110 ) ]['fields']['Hours'] = 43;
list( $three ) = planned( $edited );
ck( 'one changed cell changes that enrollment\'s hash alone', $changed( $one, $three ), array( rid( 'R', 110 ) ) );

$held = $field_rows;
$held['students'][ rid( 'S', 110 ) ]['fields']['Notes'] = 'HELD-MARKER-OTHER';
list( $four ) = planned( $held );
ck( 'a HELD cell changes no hash', $changed( $one, $four ), array() );

account( 120, 'fields.three@example.org' );
list( $five ) = planned( $field_rows );
ck( 'an account found for a person held by address changes that hash alone (item 16)', array( $changed( $one, $five ), $five['enrollments'][ rid( 'R', 112 ) ]['user_id'] ), array( array( rid( 'R', 112 ) ), 120 ) );

$encoded = static function ( $v ) { return 'ENCODED'; };
$context            = WPCPM_People_Fill::context( $field_rows );
$context['encode']  = $encoded;
$plan               = WPCPM_People_Fill::plan( $field_rows, $context, 'seal_stand_in' );
ck( 'the hash goes through the context\'s encoder', $plan['enrollments'][ rid( 'R', 110 ) ]['hash'], hash( 'sha256', 'ENCODED' ) );

$context['encode'] = static function ( $v ) { return false; };
$plan              = WPCPM_People_Fill::plan( $field_rows, $context, 'seal_stand_in' );
$hashes            = array_column( $plan['enrollments'], 'hash' );
ck( 'an encoder that fails: the hash is taken over serialize(), never over \'\'', array( in_array( hash( 'sha256', '' ), $hashes, true ), count( array_unique( $hashes ) ) === count( $hashes ) ), array( false, true ) );

$GLOBALS['users']   = array();
$GLOBALS['umeta']   = array();
$GLOBALS['filters'] = array();
unset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ] );

/* ---- a report row with two mentors (section 11, item 86) ------------------ */

echo "\n=== A report row that names more than one mentor ===\n";

list( $plan, $calls, $context ) = planned(
	rows(
		array(),
		array(
			rrow( 380, array( 'Email' => 'two.mentors@example.org', 'Status' => 'Developer Track', 'Mentor' => array( rid( 'M', 381 ), rid( 'M', 382 ) ) ) ),
			rrow( 383, array( 'Email' => 'one.mentor@example.org', 'Status' => 'Developer Track', 'Mentor' => array( rid( 'M', 381 ) ) ) ),
		)
	)
);
ck( 'a report row with two mentors keeps the first', array( enr( $plan, rid( 'R', 380 ) )['mentor'] ?? null, enr( $plan, rid( 'R', 383 ) )['mentor'] ?? null ), array( rid( 'M', 381 ), rid( 'M', 381 ) ) );
ck( 'and is listed several_mentors, not blocking; a row with one is not', cases_of( $plan, array( 'several_mentors' ) ), array( array( 'several_mentors', 'two.mentors@example.org', false, array( rid( 'R', 380 ) ) ) ) );
ck( 'with its sentence', array_column( problems_of( $plan, 'several_mentors' ), 'note' ), array( 'This report row names more than one mentor. The record keeps the first; leave one mentor on the row in Airtable.' ) );
ck( 'plan() is pure with two mentors on a row', $calls, array() );

/* ---- the Feedback rows (plan task A14b, rule 1) --------------------------- */

echo "\n=== The Feedback rows ===\n";

$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();
// The account's course puts the closed take on the Developer track, so the Course can choose the later one.
account( 401, 'fb.track@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'R', 402 ), WPCPM_Students_Sync::META_COURSE => 'Developer Track' ) );

$fb = static function ( $n, $email, array $cells, $created = '2026-01-05T10:00:00.000Z' ) {
	return array( 'id' => rid( 'F', $n ), 'createdTime' => $created, 'fields' => array_merge( '' === $email ? array() : array( 'Email' => $email ), $cells ) );
};

// Every answer kind of one row: a choice, a rating, a form's mentor, F3's consents, F4, F50H and the older
// forms; beside them every free text answer of the forms, and two HELD columns, each with a marker.
$fb_answers = array(
	'Course'                                                     => 'Designer Track',
	'F1- Overall experience so far'                              => 4,
	'F1 - How clear was choosing your contribution and project?' => 'Very clear',
	'F1 - Mentor'                                                => array( rid( 'M', 1 ), rid( 'M', 2 ) ),
	'F1 - What was hardest or most confusing?'                   => 'FREE-MARKER-F1',
	'F1* - What specifically slowed you down or was unclear?'    => 'FREE-MARKER-F1-STAR',
	'F2 - Mentor'                                                => array( rid( 'M', 3 ) ),
	"F2 - What could your mentor's support do better?"           => 'FREE-MARKER-F2',
	'F3 - Report: my institution may list me in its semester report' => 'Yes, with my name',
	'F3 - Yes, you can contact me about WordPress events, learning and skill building opportunities, and career opportunities.' => true,
	'F3 - May we share a quote about your experience publicly? If so, please share your thoughts below' => 'FREE-MARKER-QUOTE',
	'F4 - What stopped you?'                                     => 'No time',
	'F4 - What could we have done differently?'                  => 'FREE-MARKER-F4',
	'F50H - How relevant was what you did to what you study?'    => 3,
	'F50H- If yes or maybe: Which would interest you most? '     => 'FREE-MARKER-F50H',
	"Rate your mentor\xE2\x80\x99s support"                      => 'Good',
	'How to make onboarding smoother'                            => 'FREE-MARKER-OLDER',
	'Review'                                                     => 'HELD-MARKER-REVIEW',
	'Additional resources, guidance, or support that would make you feel more effective' => 'HELD-MARKER-RESOURCES',
);

$fb_rows = rows(
	array(),
	array(
		// A Course on the later of two tracks: the later enrollment.
		rrow( 401, array( 'Email' => 'fb.track@example.org', 'Status' => 'Designer Track', 'Internship Start Date' => '2026-02-01' ) ),
		rrow( 402, array( 'Email' => 'fb.track@example.org', 'Status' => 'Graduate', 'Internship Start Date' => '2025-02-01' ) ),
		// A Course two enrollments hold (the closed one takes the track from the Course): the earliest.
		rrow( 411, array( 'Email' => 'fb.twice@example.org', 'Status' => 'Developer Track', 'Internship Start Date' => '2026-02-01' ) ),
		rrow( 412, array( 'Email' => 'fb.twice@example.org', 'Status' => 'Graduate', 'Internship Start Date' => '2025-02-01' ) ),
		// No Course: the earliest by start date.
		rrow( 421, array( 'Email' => 'fb.nocourse@example.org', 'Status' => 'Designer Track', 'Internship Start Date' => '2026-02-01' ) ),
		rrow( 422, array( 'Email' => 'fb.nocourse@example.org', 'Status' => 'Dropped out', 'Internship Start Date' => '2025-03-01' ) ),
		// A Course that is no live track: the earliest, a row with no start date last.
		rrow( 431, array( 'Email' => 'fb.othercourse@example.org', 'Status' => 'Developer Track', 'Internship Start Date' => '2026-01-01' ) ),
		rrow( 432, array( 'Email' => 'fb.othercourse@example.org', 'Status' => 'Fail' ) ),
		// One start date for both: the older created time.
		array( 'id' => rid( 'R', 441 ), 'createdTime' => '2026-03-01T10:00:00.000Z', 'fields' => array( 'Email' => 'fb.created@example.org', 'Status' => 'Graduate', 'Internship Start Date' => '2025-01-01' ) ),
		array( 'id' => rid( 'R', 442 ), 'createdTime' => '2026-02-01T10:00:00.000Z', 'fields' => array( 'Email' => 'fb.created@example.org', 'Status' => 'Fail', 'Internship Start Date' => '2025-01-01' ) ),
		// Only a Duplicated row at the address.
		rrow( 453, array( 'Email' => 'fb.dup@example.org', 'Status' => 'Duplicated' ) ),
		// Two Feedback rows on one enrollment.
		rrow( 461, array( 'Email' => 'fb.two@example.org', 'Status' => 'Developer Track' ) ),
		// Two current rows at one address: neither placed, so their Feedback row waits.
		rrow( 481, array( 'Email' => 'fb.wait@example.org', 'Status' => 'Developer Track' ) ),
		rrow( 482, array( 'Email' => 'fb.wait@example.org', 'Status' => 'Designer Track' ) ),
	)
);
$fb_rows['feedback'] = array(
	rid( 'F', 401 ) => $fb( 401, 'FB.Track@example.org', $fb_answers ),
	rid( 'F', 411 ) => $fb( 411, 'fb.twice@example.org', array( 'Course' => 'Developer Track', 'F1- Overall experience so far' => 5 ) ),
	rid( 'F', 421 ) => $fb( 421, 'fb.nocourse@example.org', array( 'F1- Overall experience so far' => 2 ) ),
	rid( 'F', 431 ) => $fb( 431, 'fb.othercourse@example.org', array( 'Course' => 'Social Impact', 'F4 - What stopped you?' => 'Other' ) ),
	rid( 'F', 441 ) => $fb( 441, 'fb.created@example.org', array( 'F4 - How far did you get?' => 'Started the course' ) ),
	rid( 'F', 451 ) => $fb( 451, 'fb.nobody@example.org', array( 'Course' => 'Developer Track', 'F1- Overall experience so far' => 3 ) ),
	rid( 'F', 452 ) => $fb( 452, '', array( 'F1- Overall experience so far' => 3 ) ),
	rid( 'F', 453 ) => $fb( 453, 'fb.dup@example.org', array( 'F1- Overall experience so far' => 3 ) ),
	rid( 'F', 461 ) => $fb( 461, 'fb.two@example.org', array( 'Course' => 'Developer Track', 'F1- Overall experience so far' => 1 ), '2026-03-01T10:00:00.000Z' ),
	rid( 'F', 462 ) => $fb( 462, 'fb.two@example.org', array( 'F1- Overall experience so far' => 2 ), '2026-02-01T10:00:00.000Z' ),
	rid( 'F', 481 ) => $fb( 481, 'fb.wait@example.org', array( 'F1- Overall experience so far' => 2 ) ),
);

list( $plan, $calls, $context ) = planned( $fb_rows );

/**
 * Where each Feedback row was placed: Feedback row ID => the enrollment key that holds it.
 */
$placed_on = static function ( array $plan ) {
	$out = array();
	foreach ( $plan['enrollments'] as $key => $one ) {
		if ( '' !== $one['fields']['airtable']['feedback'] ) {
			$out[ $one['fields']['airtable']['feedback'] ] = $key;
		}
	}
	ksort( $out );
	return $out;
};

ck( 'each Feedback row on its enrollment: by the Course\'s track, the earliest of two on it, else the earliest by start date, then by created time', $placed_on( $plan ), array(
	rid( 'F', 401 ) => rid( 'R', 401 ),
	rid( 'F', 411 ) => rid( 'R', 412 ),
	rid( 'F', 421 ) => rid( 'R', 422 ),
	rid( 'F', 431 ) => rid( 'R', 431 ),
	rid( 'F', 441 ) => rid( 'R', 442 ),
	rid( 'F', 461 ) => rid( 'R', 461 ),
) );
ck( 'feedback_no_course counts the rows with no Course or a Course no enrollment holds, the one left out among them', $plan['counts']['feedback_no_course'], 4 );
ck( 'a Feedback row whose address has no student row (none, none at all, or a Duplicated one only): feedback_no_student, listed, not placed', cases_of( $plan, array( 'feedback_no_student' ) ), array(
	array( 'feedback_no_student', 'fb.nobody@example.org', false, array( rid( 'F', 451 ) ) ),
	array( 'feedback_no_student', '', false, array( rid( 'F', 452 ) ) ),
	array( 'feedback_no_student', 'fb.dup@example.org', false, array( rid( 'F', 453 ) ) ),
) );
ck( 'two Feedback rows on one enrollment: the one whose Course names it is kept, the other listed several_feedback, a case of its own, not placed', array( cases_of( $plan, array( 'several_feedback' ) ), array_values( array_filter( cases_of( $plan, array( 'several_rows' ) ), static function ( $c ) { return 'fb.two@example.org' === $c[1]; } ) ) ), array(
	array( array( 'several_feedback', 'fb.two@example.org', false, array( rid( 'F', 462 ), rid( 'F', 461 ) ) ) ),
	array(),
) );
ck( 'a Feedback row whose address has student rows that were not placed is counted feedback_waiting and listed nowhere', array( $plan['counts']['feedback_waiting'] ?? null, count( array_filter( $plan['problems'], static function ( $p ) { return in_array( rid( 'F', 481 ), $p['records'], true ); } ) ) ), array( 1, 0 ) );
ck( 'and the Feedback counts add up: placed, no student, waiting and the second rows left out make every row', count( $placed_on( $plan ) ) + count( problems_of( $plan, 'feedback_no_student' ) ) + ( $plan['counts']['feedback_waiting'] ?? 0 ) + count( problems_of( $plan, 'several_feedback' ) ), $plan['counts']['feedback_rows'] );
ck( 'the sentences of the two', array( array_column( problems_of( $plan, 'feedback_no_student' ), 'note' )[0] ?? null, array_column( problems_of( $plan, 'several_feedback' ), 'note' )[0] ?? null ), array(
	'No student row that makes an enrollment has this Feedback row\'s address, so its answers were not placed. Correct the address in Airtable if it is a student\'s.',
	'Two Feedback rows of this address fall on one enrollment. The record keeps the older one, or the one whose Course names the enrollment\'s track; leave one Feedback row in Airtable.',
) );
ck( 'an enrollment with no Feedback row keeps feedback empty and no Feedback ID', array( enr( $plan, rid( 'R', 402 ) )['feedback'] ?? null, enr( $plan, rid( 'R', 402 ) )['airtable']['feedback'] ?? null ), array( array(), '' ) );
ck( 'the answers placed: one entry per form by its key, the choices, ratings and F3\'s consents by column name, each form\'s first mentor, and no time Airtable does not keep', enr( $plan, rid( 'R', 401 ) )['feedback'] ?? null, array(
	'f1'    => array(
		'answers' => array( 'F1- Overall experience so far' => '4', 'F1 - How clear was choosing your contribution and project?' => 'Very clear' ),
		'mentor'  => rid( 'M', 1 ),
		'time'    => 0,
	),
	'f2'    => array( 'answers' => array(), 'mentor' => rid( 'M', 3 ), 'time' => 0 ),
	'f3'    => array(
		'answers' => array(
			'F3 - Yes, you can contact me about WordPress events, learning and skill building opportunities, and career opportunities.' => '1',
			'F3 - Report: my institution may list me in its semester report' => 'Yes, with my name',
		),
		'mentor'  => '',
		'time'    => 0,
	),
	'f4'    => array( 'answers' => array( 'F4 - What stopped you?' => 'No time' ), 'mentor' => '', 'time' => 0 ),
	'f50h'  => array( 'answers' => array( 'F50H - How relevant was what you did to what you study?' => '3' ), 'mentor' => '', 'time' => 0 ),
	'older' => array( 'answers' => array( "Rate your mentor\xE2\x80\x99s support" => 'Good' ), 'mentor' => '', 'time' => 0 ),
) );
ck( 'and the Feedback row\'s ID beside the other two', enr( $plan, rid( 'R', 401 ) )['airtable'] ?? null, array( 'students' => '', 'reports' => rid( 'R', 401 ), 'feedback' => rid( 'F', 401 ) ) );
ck( 'no free text answer and no HELD cell is anywhere in the plan', array( strpos( json_encode( $plan ), 'FREE-MARKER' ), strpos( json_encode( $plan ), 'HELD-MARKER' ) ), array( false, false ) );
ck( 'the context names each form\'s columns: the forms\' keys, then F50H and the older forms', array_keys( $context['feedback_forms'] ?? array() ), array( 'f1', 'f2', 'f3', 'f4', 'f50h', 'older' ) );
ck( 'and never a free text column of a form', array_values( array_intersect( array_merge( ...array_values( array_map( static function ( $form ) { return array_keys( $form['questions'] ?? array() ); }, $context['feedback_forms'] ?? array( array( 'questions' => array() ) ) ) ) ), $f::HELD['feedback'] ) ), array() );
ck( 'plan() is pure while it places the Feedback rows', $calls, array() );
ck( 'a row whose every answer is a choice, a rating in range or a tick drops nothing', $plan['counts']['feedback_dropped'] ?? null, 0 );

$fb_changed = $fb_rows;
$fb_changed['feedback'][ rid( 'F', 421 ) ]['fields']['F1- Overall experience so far'] = 5;
list( $plan_two ) = planned( $fb_changed );
ck( 'a changed answer changes the hash of the enrollment that holds it, alone', $changed( $plan, $plan_two ), array( rid( 'R', 422 ) ) );
$fb_held = $fb_rows;
$fb_held['feedback'][ rid( 'F', 401 ) ]['fields']['Review'] = 'HELD-MARKER-OTHER';
$fb_held['feedback'][ rid( 'F', 401 ) ]['fields']['F1 - What was hardest or most confusing?'] = 'FREE-MARKER-OTHER';
list( $plan_three ) = planned( $fb_held );
ck( 'a free text or HELD cell changes no hash', $changed( $plan, $plan_three ), array() );

echo "\n=== A typed answer in a select is never carried ===\n";

// The live base holds values typed into select cells (the fixture's "Address 1" and "Free text answer
// 1" stand for them). Only a choice of the question's own list, a whole rating from 1 to 5, a tick and a
// record ID of Airtable's shape are kept; every other value is dropped and only counted.
$typed_rows = rows( array(), array( rrow( 470, array( 'Email' => 'fb.typed@example.org', 'Status' => 'Developer Track' ) ) ) );
$typed_rows['feedback'] = array(
	rid( 'F', 470 ) => $fb( 470, 'fb.typed@example.org', array(
		'F3 - How likely are you to recommend WP Credits to another student?' => 'TYPED-MARKER-ADDRESS 1 Main Street',
		'F3 - How likely are you to keep contributing to WordPress?'          => 'Likely',
		'Interaction with mentor post-website'                                => 'TYPED-MARKER-SENTENCE I met my mentor twice.',
		'Interaction with mentor pre-website'                                 => 'Daily',
		'F1 - How easy was it to get started?'                                => 6,
		'F1- Overall experience so far'                                       => 0,
		'F1- How confident do you feel contributing?'                         => '4.5',
		"F1 - How well is your mentor's support helping you make progress?"   => 'TYPED-MARKER-RATING',
		'F2 - Overall experience so far'                                      => 4.5,
		'F2 - How confident do you feel contributing?'                        => 5,
		'F1 - How clear was choosing your contribution and project?'          => 'very clear',
		'F2 - Do the required hours feel achievable?'                         => 'Yes ',
		'F4 - What stopped you?'                                              => 'No time',
		'F3 - Yes, you can contact me about WordPress events, learning and skill building opportunities, and career opportunities.' => 'TYPED-MARKER-TICK',
		'F1 - Mentor'                                                         => array( 'TYPED-MARKER-MENTOR' ),
		'F2 - Mentor'                                                         => array( rid( 'M', 7 ) ),
		'F3 - Mentor'                                                         => array( ' ' . rid( 'M', 8 ) ),
	) ),
);
list( $plan, $calls, $context ) = planned( $typed_rows );
ck( 'only the answers on their allow-lists are kept', enr( $plan, rid( 'R', 470 ) )['feedback'] ?? null, array(
	'f2'    => array( 'answers' => array( 'F2 - How confident do you feel contributing?' => '5' ), 'mentor' => rid( 'M', 7 ), 'time' => 0 ),
	'f3'    => array( 'answers' => array( 'F3 - How likely are you to keep contributing to WordPress?' => 'Likely' ), 'mentor' => '', 'time' => 0 ),
	'f4'    => array( 'answers' => array( 'F4 - What stopped you?' => 'No time' ), 'mentor' => '', 'time' => 0 ),
	'older' => array( 'answers' => array( 'Interaction with mentor pre-website' => 'Daily' ), 'mentor' => '', 'time' => 0 ),
) );
ck( 'feedback_dropped counts the cells dropped: two typed selects, ratings of 6, 0, "4.5", text and 4.5, a choice in another case and one with a trailing space, a tick that is text, and two mentor links not of Airtable\'s shape', $plan['counts']['feedback_dropped'] ?? null, 12 );
ck( 'no dropped value is anywhere in the plan: not in a field, a problem, a hash or a count\'s key', array( strpos( json_encode( $plan ), 'TYPED-MARKER' ), strpos( json_encode( $plan ), 'Main Street' ), strpos( json_encode( $plan ), 'very clear' ), strpos( json_encode( $plan ), '4.5' ) ), array( false, false, false, false ) );
ck( 'the context gives each select its allowed choices: the form\'s own list', $context['feedback_forms']['f3']['questions']['F3 - How likely are you to recommend WP Credits to another student?'] ?? null, array( 'type' => 'select', 'choices' => array( 'Likely', 'Neither likely nor unlikely', 'Unlikely' ) ) );
ck( 'and for the older forms the fill\'s own list, the typed label left out', $context['feedback_forms']['older']['questions']['Interaction with mentor post-website'] ?? null, array( 'type' => 'select', 'choices' => array( 'A few times per week', 'Once per week', 'Daily', 'Less than once per week' ) ) );
ck( 'plan() is pure while it checks the answers', $calls, array() );

// A context that names a column the fill does not read cannot widen what is carried.
$wide = $typed_rows;
$wide['feedback'][ rid( 'F', 470 ) ]['fields']['Name'] = 'TYPED-MARKER-NAME';
$wide['feedback'][ rid( 'F', 470 ) ]['fields']['Review'] = 'HELD-MARKER-WIDE';
$wide_context = $context;
$wide_context['feedback_forms']['f1']['questions']['Name'] = array( 'type' => 'select', 'choices' => array( 'TYPED-MARKER-NAME' ) );
$wide_context['feedback_forms']['f1']['questions']['Review'] = array( 'type' => 'select', 'choices' => array( 'HELD-MARKER-WIDE' ) );
$wide_plan = WPCPM_People_Fill::plan( $wide, $wide_context, 'seal_stand_in' );
ck( 'a context naming another column, or a HELD one, carries neither', array( strpos( json_encode( $wide_plan ), 'TYPED-MARKER' ), strpos( json_encode( $wide_plan ), 'HELD-MARKER' ) ), array( false, false ) );

// A value followed by a newline is no rating and no record ID: `$` would let one through, `\z` does not
// (section 11, item 110). An unticked box is an empty cell, never a dropped one; a link that starts with
// "rec" and has the wrong length is no record ID.
$tail_rows = rows( array(), array( rrow( 471, array( 'Email' => 'fb.tail@example.org', 'Status' => 'Developer Track' ) ) ) );
$tail_rows['feedback'] = array(
	rid( 'F', 471 ) => $fb( 471, 'fb.tail@example.org', array(
		'F1- Overall experience so far' => "5\n",
		'F1 - Mentor'                   => array( rid( 'M', 9 ) . "\n" ),
		'F2 - Mentor'                   => array( 'recM00000000000010' ),
		'F3 - Yes, you can contact me about WordPress events, learning and skill building opportunities, and career opportunities.' => false,
		'F4 - What stopped you?'        => 'No time',
	) ),
);
list( $plan, $calls ) = planned( $tail_rows );
ck( 'a rating and a mentor link each followed by a newline are dropped, and so is a link of the wrong length', enr( $plan, rid( 'R', 471 ) )['feedback'] ?? null, array(
	'f4' => array( 'answers' => array( 'F4 - What stopped you?' => 'No time' ), 'mentor' => '', 'time' => 0 ),
) );
ck( 'and counted, three cells; the unticked box is not counted', $plan['counts']['feedback_dropped'] ?? null, 3 );
ck( 'plan() is pure while it reads the tails', $calls, array() );

$untick_rows = $tail_rows;
$untick_rows['feedback'][ rid( 'F', 471 ) ]['fields'] = array( 'Email' => 'fb.tail@example.org', 'F3 - Yes, you can contact me about WordPress events, learning and skill building opportunities, and career opportunities.' => false );
list( $plan ) = planned( $untick_rows );
ck( 'an unticked box alone drops nothing and places no entry', array( $plan['counts']['feedback_dropped'] ?? null, enr( $plan, rid( 'R', 471 ) )['feedback'] ?? null ), array( 0, array() ) );

// The address and the Course are never answer columns, whatever a filter of the forms names.
$GLOBALS['filters']['wpcpm_feedback_forms'] = static function ( $forms ) {
	$forms['f1']['fields']['Email']  = array( 'type' => 'select', 'choices' => array( 'fb.tail@example.org' ) );
	$forms['f1']['fields']['Course'] = array( 'type' => 'select', 'choices' => array( 'Developer Track' ) );
	$forms['f2']['mentor']           = 'Email';
	return $forms;
};
$address_rows = $tail_rows;
$address_rows['feedback'][ rid( 'F', 471 ) ]['fields'] = array( 'Email' => 'fb.tail@example.org', 'Course' => 'Developer Track', 'F4 - What stopped you?' => 'No time' );
list( $plan, $calls, $context ) = planned( $address_rows );
unset( $GLOBALS['filters']['wpcpm_feedback_forms'] );
ck( 'a filter that names Email or Course in a form puts neither in the context', array( array_key_exists( 'Email', $context['feedback_forms']['f1']['questions'] ?? array() ), array_key_exists( 'Course', $context['feedback_forms']['f1']['questions'] ?? array() ), $context['feedback_forms']['f2']['mentor'] ?? null ), array( false, false, '' ) );
$named_context                                             = $context;
$named_context['feedback_forms']['f1']['questions']['Email']  = array( 'type' => 'select', 'choices' => array( 'fb.tail@example.org' ) );
$named_context['feedback_forms']['f1']['questions']['Course'] = array( 'type' => 'select', 'choices' => array( 'Developer Track' ) );
$named_context['feedback_forms']['f2']['mentor']              = 'Email';
$named_plan = WPCPM_People_Fill::plan( $address_rows, $named_context, 'seal_stand_in' );
ck( 'and a context that names Email as a select, or Course, carries neither as an answer and counts nothing dropped', array( enr( $named_plan, rid( 'R', 471 ) )['feedback'] ?? null, $named_plan['counts']['feedback_dropped'] ?? null ), array(
	array( 'f4' => array( 'answers' => array( 'F4 - What stopped you?' => 'No time' ), 'mentor' => '', 'time' => 0 ) ),
	0,
) );

/* ---- the Mentors rows (plan task A14b, rule 2) ----------------------------- */

echo "\n=== The Mentors rows ===\n";

$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();
$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();

$mstamp = WPCPM_Mentors_Sync::META_RECORD_ID;
$act_at = WPCPM_Mentor_Provision::USER_ACTIVATED_AT;

account( 501, 'mentor.stamped@example.org', array( 'wpcpm_mentor' ), array( $mstamp => rid( 'M', 501 ), $act_at => 1767225600 ) );
account( 502, 'Mentor.B@example.org', array( 'subscriber' ) );
// The account of this address holds another Mentors row: the mentor's own fence refuses it.
account( 503, 'mentor.c@example.org', array( 'wpcpm_mentor' ), array( $mstamp => rid( 'M', 599 ) ) );
// The students sync's fence would refuse an Administrator; the mentor's does not.
account( 504, 'mentor.d@example.org', array( 'administrator' ) );
account( 505, 'mentor.e@example.org', array( 'wpcpm_mentor' ) );
// A mentor's stamp on an account found by its address is no block for the mentor.
account( 506, 'mentor.h@example.org', array( 'wpcpm_mentor' ), array( $mstamp => rid( 'M', 516 ) ) );
account( 508, 'mentor.j@example.org', array( 'wpcpm_mentor' ) );
account( 509, 'mentor.k@example.org', array( 'wpcpm_mentor' ) );
// An Inactive row's account by its stamp, at another address.
account( 510, 'other.mentor@example.org', array( 'wpcpm_mentor' ), array( $mstamp => rid( 'M', 522 ) ) );
// Two accounts carry one stamp: the site uses the one find_by_record_id() answers, by login ascending.
account( 511, 'mentor.m@example.org', array( 'wpcpm_mentor' ), array( $mstamp => rid( 'M', 524 ) ), 'login-b' );
account( 512, 'mentor.m2@example.org', array( 'wpcpm_mentor' ), array( $mstamp => rid( 'M', 524 ) ), 'login-a' );
// A student's account who mentors: adopted and not listed.
account( 513, 'mentor.l@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'R', 1 ) ) );
// An Inactive row alone at the address of an account no Mentors row holds: still not adopted.
account( 514, 'mentor.q@example.org', array( 'wpcpm_mentor' ) );

/**
 * A Mentors row, by the fixture's column names.
 */
function mrow( $n, array $cells, $created = '2026-01-05T10:00:00.000Z' ) {
	return array( 'id' => rid( 'M', $n ), 'createdTime' => $created, 'fields' => $cells );
}

/**
 * An invented mentor application, stored as the application form stores its answers, at a state.
 */
function application( $id, $email, $status = 'private', $state = '' ) {
	$GLOBALS['posts'][ $id ] = array( 'type' => WPCPM_Mentor_Application::POST_TYPE, 'status' => $status );
	$GLOBALS['pmeta'][ $id ] = array( WPCPM_Mentor_Application::META_FIELDS => array( 'name' => 'Applicant ' . $id, 'email' => $email ) );

	if ( '' !== $state ) {
		$GLOBALS['pmeta'][ $id ][ WPCPM_Mentor_Application::META_STATE ] = $state;
	}
}

application( 701, ' Mentor.B@Example.org ' );
application( 702, 'mentor.a@example.org' );
// Of several at one address: an activated one, then a selected one, then the rest, the lowest ID in each.
application( 704, 'mentor.d@example.org', 'private', WPCPM_Mentor_Application::STATE_SELECTED );
application( 703, 'mentor.d@example.org', 'private', WPCPM_Mentor_Application::STATE_NEW );
// sanitize_email() makes this address another person's, so it is no address at all.
application( 705, 'mentor.f@exa mple.org' );
application( 706, 'mentor.g@example.org' );
application( 707, 'mentor.e@example.org', 'trash' );
application( 710, 'mentor.k@example.org', 'private', WPCPM_Mentor_Application::STATE_SPAM );
application( 711, 'mentor.k@example.org', 'private', WPCPM_Mentor_Application::STATE_DECLINED );
application( 713, 'mentor.k@example.org', 'private', WPCPM_Mentor_Application::STATE_ACTIVE );
application( 712, 'mentor.k@example.org', 'private', WPCPM_Mentor_Application::STATE_ACTIVE );
application( 714, 'mentor.j@example.org', 'private', WPCPM_Mentor_Application::STATE_SPAM );
application( 715, 'mentor.m@example.org', 'private', WPCPM_Mentor_Application::STATE_SELECTED );
application( 716, 'mentor.m@example.org', 'private', WPCPM_Mentor_Application::STATE_ACTIVE );

$full_mentor = array(
	'Full Name'                                    => ' Mentor B ',
	'Email'                                        => 'Mentor.B@Example.org',
	'WordPress profile'                            => 'https://profiles.wordpress.org/mentor-two/',
	'Status'                                       => 'Active',
	'Country'                                      => array( rid( 'C', 1 ), rid( 'C', 2 ) ),
	'Languages'                                    => array( rid( 'L', 1 ), rid( 'L', 2 ), rid( 'L', 1 ) ),
	'Contribution Area - Expertise'                => array( 'Polyglots', 'Core' ),
	'Sponsored'                                    => 'Yes',
	'Sponsor company'                              => 'Company A',
	'Sponsor Company Name'                         => array( rid( 'K', 1 ) ),
	'Wants to be in the looking for sponsors list' => 'No',
	'Available hours per week'                     => 4.5,
	'Teacher from a participating institution?'    => 'No',
	"Anything else you\xE2\x80\x99d like us to know?" => 'Mentoring since a meetup.',
	'GPL & Trademark'                              => true,
	'Privacy Policy Compliance'                    => true,
	'HelpScout'                                    => 'https://help.example.org/m2',
	'Notes'                                        => 'HELD-MARKER-MENTOR-NOTES',
	'Password for Student Report personal table'   => 'NOT-READ-MARKER-PASSWORD',
	'Linked Students'                              => array( rid( 'R', 1 ) ),
);

$mentor_rows = array(
	'mentors' => array(
		rid( 'M', 501 ) => mrow( 501, array( 'Full Name' => 'Mentor A', 'Email' => 'mentor.a@example.org', 'Status' => 'Active' ) ),
		rid( 'M', 502 ) => mrow( 502, $full_mentor, '2025-09-01T08:30:00.000Z' ),
		// Inactive, with an account at its address and no stamp: never adopted by address, nothing listed.
		rid( 'M', 503 ) => mrow( 503, array( 'Full Name' => 'Mentor C', 'Email' => 'mentor.c@example.org', 'Status' => 'Inactive' ) ),
		rid( 'M', 504 ) => mrow( 504, array( 'Full Name' => 'Mentor D', 'Email' => 'mentor.d@example.org', 'Status' => 'Active' ) ),
		rid( 'M', 505 ) => mrow( 505, array( 'Email' => 'vetted@example.org', 'Status' => 'Vetted - positive' ) ),
		rid( 'M', 506 ) => mrow( 506, array( 'Email' => 'declined@example.org', 'Status' => 'Declined' ) ),
		rid( 'M', 507 ) => mrow( 507, array( 'Email' => 'info@example.org', 'Status' => 'Needs more information' ) ),
		rid( 'M', 508 ) => mrow( 508, array( 'Email' => 'dropped@example.org', 'Status' => 'Dropped out' ) ),
		rid( 'M', 509 ) => mrow( 509, array( 'Email' => 'nostatus@example.org' ) ),
		rid( 'M', 510 ) => mrow( 510, array( 'Email' => 'interested@example.org', 'Status' => 'Interested' ) ),
		rid( 'M', 511 ) => mrow( 511, array( 'Email' => 'second@example.org', 'Status' => 'Needs second opinion' ) ),
		// An Active row and an older Inactive one at one address: the Active row keeps the account.
		rid( 'M', 512 ) => mrow( 512, array( 'Email' => 'mentor.e@example.org', 'Status' => 'Active' ), '2026-02-01T10:00:00.000Z' ),
		rid( 'M', 513 ) => mrow( 513, array( 'Email' => 'mentor.e@example.org', 'Status' => 'Inactive' ), '2026-01-01T10:00:00.000Z' ),
		rid( 'M', 514 ) => mrow( 514, array( 'Email' => 'mentor.f@example.org', 'Status' => 'Active' ) ),
		rid( 'M', 515 ) => mrow( 515, array( 'Email' => 'mentor.g@exa mple.org', 'Status' => 'Active' ) ),
		rid( 'M', 516 ) => mrow( 516, array( 'Email' => 'mentor.h@example.org', 'Status' => 'Active' ) ),
		rid( 'M', 517 ) => mrow( 517, array( 'Email' => 'mentor.i@example.org', 'Status' => ' Inactive ' ) ),
		// Two Active rows of one address: the older keeps the account.
		rid( 'M', 518 ) => mrow( 518, array( 'Email' => 'mentor.j@example.org', 'Status' => 'Active' ), '2026-02-01T10:00:00.000Z' ),
		rid( 'M', 519 ) => mrow( 519, array( 'Email' => 'mentor.j@example.org', 'Status' => 'Active' ), '2026-01-01T10:00:00.000Z' ),
		// Two Active rows of one address, created together: the lower ID keeps it.
		rid( 'M', 520 ) => mrow( 520, array( 'Email' => 'mentor.k@example.org', 'Status' => 'Active' ) ),
		rid( 'M', 521 ) => mrow( 521, array( 'Email' => 'mentor.k@example.org', 'Status' => 'Active' ) ),
		rid( 'M', 522 ) => mrow( 522, array( 'Email' => 'mentor.n@example.org', 'Status' => 'Inactive' ) ),
		// Active at the address of an account stamped with another Mentors row: the fence refuses it.
		rid( 'M', 523 ) => mrow( 523, array( 'Email' => 'mentor.c@example.org', 'Status' => 'Active' ) ),
		rid( 'M', 524 ) => mrow( 524, array( 'Email' => 'mentor.m@example.org', 'Status' => 'Active', 'Country' => array( rid( 'C', 9 ) ) ) ),
		rid( 'M', 525 ) => mrow( 525, array( 'Email' => 'mentor.l@example.org', 'Status' => 'Active' ) ),
		rid( 'M', 526 ) => mrow( 526, array( 'Full Name' => 'Mentor O', 'Status' => 'Active' ) ),
		rid( 'M', 527 ) => mrow( 527, array( 'Full Name' => 'Mentor P', 'Status' => 'Inactive' ) ),
		rid( 'M', 528 ) => mrow( 528, array( 'Email' => 'mentor.q@example.org', 'Status' => 'Inactive' ) ),
	),
);

$mentor_links = array( 'links' => array( rid( 'C', 1 ) => 'Country A', rid( 'C', 2 ) => 'Country B', rid( 'L', 1 ) => 'Language A' ) );
list( $plan, $calls, $context ) = planned( $mentor_rows, 'seal_stand_in', $mentor_links );

/**
 * One planned mentor record's fields, or null.
 */
function mrec( array $plan, $key ) {
	return isset( $plan['mentors'][ $key ]['fields'] ) ? $plan['mentors'][ $key ]['fields'] : null;
}

$mkeys = array( 501, 502, 503, 504, 512, 513, 514, 515, 516, 517, 518, 519, 520, 521, 522, 523, 524, 525, 526, 527, 528 );
ck( 'only the mentors group is planned for the Mentors table alone', $plan['groups'], array( 'mentors' ) );
ck( 'Active and Inactive rows become mentor records, every other Status none', array_keys( $plan['mentors'] ), array_map( static function ( $n ) { return rid( 'M', $n ); }, $mkeys ) );
ck( 'each with its state', array_map( static function ( $m ) { return $m['fields']['state']; }, array_values( $plan['mentors'] ) ), array( 'active', 'active', 'inactive', 'active', 'active', 'inactive', 'active', 'active', 'active', 'inactive', 'active', 'active', 'active', 'active', 'inactive', 'active', 'active', 'active', 'active', 'inactive', 'inactive' ) );
ck( 'mentors_by_state counts them', $plan['counts']['mentors_by_state'], array( 'active' => 15, 'inactive' => 6 ) );
ck( 'a mentor record is fields, hash and user_id', array_keys( $plan['mentors'][ rid( 'M', 501 ) ] ?? array() ), array( 'fields', 'hash', 'user_id' ) );
ck( 'a full row: every field of design 3.5 from its column', mrec( $plan, rid( 'M', 502 ) ), array(
	'key'         => rid( 'M', 502 ),
	'user_id'     => 502,
	'state'       => 'active',
	'name'        => 'Mentor B',
	'email'       => 'mentor.b@example.org',
	'profile'     => 'https://profiles.wordpress.org/mentor-two/',
	'country'     => 'Country A, Country B',
	'languages'   => array( 'Language A', rid( 'L', 2 ) ),
	'expertise'   => array( 'Polyglots', 'Core' ),
	'sponsorship' => array(
		'Sponsored'                                    => 'Yes',
		'Sponsor company'                              => 'Company A',
		'Sponsor Company Name'                         => rid( 'K', 1 ),
		'Wants to be in the looking for sponsors list' => 'No',
	),
	'hours'       => '4.5',
	'answers'     => array(
		'Teacher from a participating institution?'       => 'No',
		"Anything else you\xE2\x80\x99d like us to know?" => 'Mentoring since a meetup.',
		'GPL & Trademark'                                 => '1',
		'Privacy Policy Compliance'                       => '1',
	),
	'application' => 701,
	'help_desk'   => 'https://help.example.org/m2',
	'since'       => 1756715400,
	'airtable'    => rid( 'M', 502 ),
) );
ck( 'a short row: the empty shapes', mrec( $plan, rid( 'M', 504 ) ), array(
	'key'         => rid( 'M', 504 ),
	'user_id'     => 504,
	'state'       => 'active',
	'name'        => 'Mentor D',
	'email'       => 'mentor.d@example.org',
	'profile'     => '',
	'country'     => '',
	'languages'   => array(),
	'expertise'   => array(),
	'sponsorship' => array(),
	'hours'       => '',
	'answers'     => array(),
	'application' => 704,
	'help_desk'   => '',
	'since'       => 1767607200,
	'airtable'    => rid( 'M', 504 ),
) );
ck( 'the country is today\'s directory text: every linked country\'s name joined by ", " where the context resolves them all, else the first linked country\'s record ID (item 122)', array( mrec( $plan, rid( 'M', 502 ) )['country'] ?? null, mrec( $plan, rid( 'M', 524 ) )['country'] ?? null ), array( 'Country A, Country B', rid( 'C', 9 ) ) );
$part_links = $mentor_rows;
$part_links['mentors'][ rid( 'M', 502 ) ]['fields']['Country'] = array( rid( 'C', 1 ), rid( 'C', 9 ) );
list( $part_plan ) = planned( $part_links, 'seal_stand_in', $mentor_links );
ck( 'one linked country the context does not resolve: the first linked country\'s record ID', mrec( $part_plan, rid( 'M', 502 ) )['country'] ?? null, rid( 'C', 1 ) );
ck( 'the account by the mentor\'s stamp first, though its address differs; since is its activation stamp', array( mrec( $plan, rid( 'M', 501 ) )['user_id'] ?? null, $plan['mentors'][ rid( 'M', 501 ) ]['user_id'] ?? null, mrec( $plan, rid( 'M', 501 ) )['since'] ?? null ), array( 501, 501, 1767225600 ) );
ck( 'else, for an Active row, by the address, any case; with no activation stamp, since is the row\'s created time', array( mrec( $plan, rid( 'M', 502 ) )['user_id'] ?? null, mrec( $plan, rid( 'M', 502 ) )['since'] ?? null ), array( 502, 1756715400 ) );
ck( 'an Administrator\'s account, one stamped with this very row, and a student\'s are adopted: the students\' fence is not the mentor\'s', array( mrec( $plan, rid( 'M', 504 ) )['user_id'] ?? null, mrec( $plan, rid( 'M', 516 ) )['user_id'] ?? null, mrec( $plan, rid( 'M', 525 ) )['user_id'] ?? null ), array( 504, 506, 513 ) );
ck( 'an Inactive row is found by its stamp only: never adopted by address, and nothing listed without a stamp', array( mrec( $plan, rid( 'M', 522 ) )['user_id'] ?? null, mrec( $plan, rid( 'M', 503 ) )['user_id'] ?? null, mrec( $plan, rid( 'M', 513 ) )['user_id'] ?? null, mrec( $plan, rid( 'M', 517 ) )['user_id'] ?? null, mrec( $plan, rid( 'M', 528 ) )['user_id'] ?? null ), array( 510, 0, 0, 0, 0 ) );
ck( 'an Active row at the address of an account that holds another Mentors row is not adopted', array( mrec( $plan, rid( 'M', 523 ) )['user_id'] ?? null, mrec( $plan, rid( 'M', 523 ) )['email'] ?? null ), array( 0, 'mentor.c@example.org' ) );
ck( 'an Active row and an older Inactive one at one address: the Active row keeps the account', array( mrec( $plan, rid( 'M', 512 ) )['user_id'] ?? null, mrec( $plan, rid( 'M', 513 ) )['user_id'] ?? null ), array( 505, 0 ) );
ck( 'two Active rows of one address: the older keeps the account, then the lower ID', array( mrec( $plan, rid( 'M', 519 ) )['user_id'] ?? null, mrec( $plan, rid( 'M', 518 ) )['user_id'] ?? null, mrec( $plan, rid( 'M', 520 ) )['user_id'] ?? null, mrec( $plan, rid( 'M', 521 ) )['user_id'] ?? null ), array( 508, 0, 509, 0 ) );
ck( 'two accounts that carry one stamp: the record goes to the account find_by_record_id() answers, the first by login', mrec( $plan, rid( 'M', 524 ) )['user_id'] ?? null, 512 );
ck( 'the mentors\' cases: same_person for every row refused an account, and for a stamp two accounts carry; no_address for an Active row with neither address nor account', cases_of( $plan, array( 'same_person', 'no_address' ) ), array(
	// A space inside is no address (section 11, item 164): M515 is a row with no address and no account.
	array( 'no_address', '', false, array( rid( 'M', 515 ) ) ),
	array( 'same_person', 'mentor.j@example.org', false, array( rid( 'M', 518 ), rid( 'M', 519 ) ) ),
	array( 'same_person', 'mentor.k@example.org', false, array( rid( 'M', 521 ), rid( 'M', 520 ) ) ),
	array( 'same_person', 'mentor.c@example.org', false, array( rid( 'M', 523 ), rid( 'M', 599 ) ) ),
	array( 'same_person', 'mentor.m@example.org', false, array( rid( 'M', 524 ) ) ),
	array( 'no_address', '', false, array( rid( 'M', 526 ) ) ),
) );
ck( 'with their sentences', array_values( array_unique( array_column( array_merge( problems_of( $plan, 'same_person' ), problems_of( $plan, 'no_address' ) ), 'note' ) ) ), array(
	'Two Mentors rows lead to one account. This row\'s record is held by its address, with no account; resolve the duplicate in Airtable.',
	'Two accounts carry this Mentors row\'s record ID. The record was placed on the account the site uses today; check which account is the mentor\'s.',
	'This Mentors row has no address and no account. The record is kept, held for no one; add the mentor\'s address in Airtable.',
) );
ck( 'an Inactive row with no address is kept and not listed', array( mrec( $plan, rid( 'M', 527 ) )['user_id'] ?? null, mrec( $plan, rid( 'M', 527 ) )['email'] ?? null ), array( 0, '' ) );
ck( 'a Status with spaces around it is read trimmed', mrec( $plan, rid( 'M', 517 ) )['state'] ?? null, 'inactive' );
ck( 'no other problem', array_values( array_diff( array_column( $plan['problems'], 'case' ), array( 'same_person', 'no_address' ) ) ), array() );
ck( 'no HELD cell and no column the fill does not name is in the plan', array( strpos( json_encode( $plan ), 'HELD-MARKER' ), strpos( json_encode( $plan ), 'NOT-READ-MARKER' ) ), array( false, false ) );
ck( 'plan() is pure while it maps the Mentors rows', $calls, array() );

echo "\n=== The applications, by address ===\n";

$apps = $context['applications'] ?? array();
ksort( $apps );
ck( 'the context holds the applications by address: through sanitize_email(), lowercased; never one in the trash, at spam, or one sanitize_email() changes; an activated one first, then a selected one, then the rest, the lowest ID in each', $apps, array(
	'mentor.a@example.org' => 702,
	'mentor.b@example.org' => 701,
	'mentor.d@example.org' => 704,
	'mentor.g@example.org' => 706,
	'mentor.k@example.org' => 712,
	'mentor.m@example.org' => 716,
) );
ck( 'the context carries no second copy of the Mentors addresses', array_key_exists( 'mentor_addresses', $context ), false );

// Item 12 of the review: before the second copy of the Mentors addresses went, a check over every row here
// and odd spellings beside them showed that the row's own address, lowercased and trimmed, matches the
// applications exactly as its address read through sanitize_email() did (an application's address is one
// sanitize_email() keeps). The odd spellings stay pinned.
$odd       = array( 'mentors' => array() );
$odd_wants = array();
foreach ( array( ' Mentor.B@Example.org ' => 701, 'mentor.b@example.org.' => 0, 'mentor b@example.org' => 0, 'MENTOR.A@EXAMPLE.ORG' => 702, 'mentor..d@example.org' => 0, 'mentor.g@exa mple.org' => 0, "mentor.a@example.org\t" => 702, 'mentor.a@@example.org' => 0 ) as $odd_email => $odd_want ) {
	$n                                   = 900 + count( $odd['mentors'] );
	$odd['mentors'][ rid( 'M', $n ) ]    = mrow( $n, array( 'Email' => $odd_email, 'Status' => 'Inactive' ) );
	$odd_wants[ rid( 'M', $n ) ]         = $odd_want;
}
list( $odd_plan ) = planned( $odd );
ck( 'odd spellings of an address match an application only when the row\'s own address, trimmed and lowercased, is the application\'s', array_map( static function ( $m ) { return $m['fields']['application']; }, $odd_plan['mentors'] ), $odd_wants );
ck( 'an application at spam is never matched', array( mrec( $plan, rid( 'M', 519 ) )['application'] ?? null, mrec( $plan, rid( 'M', 520 ) )['application'] ?? null, mrec( $plan, rid( 'M', 524 ) )['application'] ?? null ), array( 0, 712, 716 ) );
$GLOBALS['calls'] = array();
WPCPM_People_Fill::context( $mentor_rows );
ck( 'never by the salted hash: context() reads the applications without wp_hash()', array( in_array( 'wp_hash', $GLOBALS['calls'], true ), in_array( 'sanitize_email', $GLOBALS['calls'], true ) ), array( false, true ) );
$GLOBALS['calls'] = array();
ck( 'the application is matched by the row\'s address, not the account\'s', mrec( $plan, rid( 'M', 501 ) )['application'] ?? null, 702 );
ck( 'an application whose address sanitize_email() changes matches nobody, nor a row whose address it changes', array( mrec( $plan, rid( 'M', 514 ) )['application'] ?? null, mrec( $plan, rid( 'M', 515 ) )['application'] ?? null ), array( 0, 0 ) );
ck( 'no application: 0; one in the trash is none', array( mrec( $plan, rid( 'M', 503 ) )['application'] ?? null, mrec( $plan, rid( 'M', 512 ) )['application'] ?? null ), array( 0, 0 ) );

echo "\n=== The mentors' hash ===\n";

list( $one ) = planned( $mentor_rows, 'seal_stand_in', $mentor_links );
list( $two ) = planned( $mentor_rows, 'seal_stand_in', $mentor_links );
$mchanged = static function ( array $a, array $b ) {
	$out = array();
	foreach ( $a['mentors'] as $key => $m ) {
		if ( $m['hash'] !== $b['mentors'][ $key ]['hash'] ) {
			$out[] = $key;
		}
	}
	return $out;
};
ck( 'every hash is 64 hex characters, the same twice', array( count( array_filter( array_column( $one['mentors'], 'hash' ), static function ( $h ) { return 1 === preg_match( '/^[0-9a-f]{64}$/', $h ); } ) ), array_column( $one['mentors'], 'hash' ) === array_column( $two['mentors'], 'hash' ) ), array( count( $one['mentors'] ), true ) );

$GLOBALS['umeta'][501][ $act_at ] = 1767312000;
list( $three ) = planned( $mentor_rows, 'seal_stand_in', $mentor_links );
$GLOBALS['umeta'][501][ $act_at ] = 1767225600;
ck( 'a new activation stamp changes that record\'s hash alone (since, item 16)', $mchanged( $one, $three ), array( rid( 'M', 501 ) ) );

application( 708, 'mentor.f@example.org' );
list( $four ) = planned( $mentor_rows, 'seal_stand_in', $mentor_links );
unset( $GLOBALS['posts'][708], $GLOBALS['pmeta'][708] );
ck( 'an application found changes that record\'s hash alone (application)', array( $mchanged( $one, $four ), mrec( $four, rid( 'M', 514 ) )['application'] ?? null ), array( array( rid( 'M', 514 ) ), 708 ) );

account( 507, 'mentor.i.account@example.org', array( 'wpcpm_mentor' ), array( $mstamp => rid( 'M', 517 ) ) );
list( $five ) = planned( $mentor_rows, 'seal_stand_in', $mentor_links );
unset( $GLOBALS['users'][507], $GLOBALS['umeta'][507] );
ck( 'an account found changes that record\'s hash alone (user_id)', $mchanged( $one, $five ), array( rid( 'M', 517 ) ) );

$moved = $mentor_rows;
$moved['mentors'][ rid( 'M', 502 ) ]['fields']['Sponsored'] = 'No';
$moved['mentors'][ rid( 'M', 504 ) ]['fields']['Notes']     = 'HELD-MARKER-OTHER';
list( $six ) = planned( $moved, 'seal_stand_in', $mentor_links );
ck( 'one changed cell changes that record\'s hash alone; a HELD cell none', $mchanged( $one, $six ), array( rid( 'M', 502 ) ) );

$reordered            = $mentor_rows;
$reordered['mentors'][ rid( 'M', 502 ) ]['fields'] = array_reverse( $full_mentor, true );
list( $seven ) = planned( $reordered, 'seal_stand_in', $mentor_links );
ck( 'the cells\' order changes no hash: every keyed level is sorted', $mchanged( $one, $seven ), array() );

$both            = $fb_rows;
$both['mentors'] = $mentor_rows['mentors'];
account( 401, 'fb.track@example.org', array( 'wpcpm_student' ), array( $stamp => rid( 'R', 402 ), WPCPM_Students_Sync::META_COURSE => 'Developer Track' ) );
list( $plan ) = planned( $both );
ck( 'with all four tables both groups are planned', array( $plan['groups'], count( $plan['mentors'] ), $placed_on( $plan )[ rid( 'F', 401 ) ] ?? null ), array( array( 'students', 'mentors' ), 21, rid( 'R', 401 ) ) );

$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();
$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();

/* ---- the writing (plan task A15a) ------------------------------------------ */

echo "\n=== apply(): the record written by hash, under each person's lock ===\n";

// The real sealer's twin, stood in whole as section 2 asks: a sealed code is reversible by its key only, and the
// code's marker is nowhere in the sealed value. Declared here, inside a condition, so the checks above never see it.
if ( ! class_exists( 'WPCPM_Secret' ) ) {
	class WPCPM_Secret {
		// `$GLOBALS['seal_refuses']` makes it answer as the real one does with no key or no cipher (item 159's checks);
		// `$GLOBALS['seal_random']` makes it seal as the real one does, to another value each call.
		public static function seal_for_option( $code ) { return ! empty( $GLOBALS['seal_refuses'] ) ? new WP_Error( 'wpcpm_private_cipher', 'This site cannot encrypt stored values.' ) : ( ! empty( $GLOBALS['seal_random'] ) ? seal_salted( $code ) : 'sealed-v1:' . base64_encode( strrev( (string) $code ) ) ); }
		public static function unseal_from_option( $sealed ) { return 0 === strpos( (string) $sealed, 'sealed-v1:' ) ? strrev( explode( '|', (string) base64_decode( substr( (string) $sealed, 10 ) ) )[0] ) : ''; }
		public static function fingerprint( $code ) { return hash( 'sha256', 'key:' . (string) $code ); }
	}
}

// The account changers of section 2, stood in so a call would be seen; none may be made.
function add_role() { wp_called( 'add_role' ); }
function remove_role() { wp_called( 'remove_role' ); }

WPCPM_Enrollments::register_post_status();
$GLOBALS['all_calls'] = array();

$fill_stamp = WPCPM_Students_Sync::META_RECORD_ID;
$m_stamp    = WPCPM_Mentors_Sync::META_RECORD_ID;
$code_col   = 'Certificate code (Institution track)';
$style_col  = 'Practical: Style Book - Screenshot';
$land_col   = 'Practical: Landing Page with Layout Blocks - Screenshot';

/** Empty the site's posts, meta, locks and the writes seen; keep the accounts, the tracks and the other options. */
function fresh_site() {
	$GLOBALS['posts']   = array();
	$GLOBALS['pmeta']   = array();
	$GLOBALS['rows']    = array();
	$GLOBALS['writes']  = array();
	$GLOBALS['fired']   = array();
	$GLOBALS['calls']   = array();
	WPCPM_Lock::$held   = array();
	WPCPM_Lock::$takes  = array();
	unset( $GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] );
}

/** The writes made to the posts of one type, or to their meta, since the list was emptied. */
function writes_on( $type ) {
	return array_values( array_filter( $GLOBALS['writes'], static function ( $w ) use ( $type ) { return isset( $GLOBALS['posts'][ $w[1] ] ) && $type === $GLOBALS['posts'][ $w[1] ]['type']; } ) );
}

/** The record of a key, as `get()` reads it. */
function enrollment_of( $key ) {
	return WPCPM_Enrollments::get( WPCPM_Enrollments::find_by_key( $key, true ) );
}

/** The kinds of the history rows of an enrollment, oldest first. */
function filled_rows( $key ) {
	return array_reverse( array_column( WPCPM_Institution_Audit::entries_for_enrollment( $key, 0 ), 'kind' ) );
}

/** The person's-lock takes, by name, since the list was emptied. */
function person_takes() {
	return array_values( array_map( static function ( $t ) { return $t['name']; }, array_filter( WPCPM_Lock::$takes, static function ( $t ) { return 0 === strpos( $t['name'], 'wpcpm_person_' ); } ) ) );
}

/**
 * A log of writes (the recording, or the writes list) with each history row's writes put back in the order they had
 * before eraser fix 7: since then a row is made with no words, the key that lists it is written right after, then the
 * rest of its meta, then its words by an update of their own; before, the words came with the post and the key last.
 * The digests pinned on the older order are read through this, so they show that nothing else moved.
 *
 * @param array $log Recording entries, or writes.
 * @return array
 */
function fix7_rows_as_before( array $log ) {
	$log = array_values( $log );
	$out = array();
	$n   = count( $log );

	for ( $i = 0; $i < $n; ) {
		$entry = $log[ $i ];

		if ( ! is_array( $entry ) || 'wp_insert_post' !== ( $entry[0] ?? '' ) || 'wpcpm_audit_entry' !== ( $entry[2] ?? '' ) ) {
			$out[] = $entry;
			++$i;
			continue;
		}

		$id    = (int) $entry[1];
		$metas = array();
		$words = null;

		for ( $j = $i + 1; $j < $n && is_array( $log[ $j ] ) && in_array( $log[ $j ][0] ?? '', array( 'update_post_meta', 'wp_update_post' ), true ) && $id === (int) ( $log[ $j ][1] ?? 0 ); $j++ ) {
			if ( 'wp_update_post' === $log[ $j ][0] ) {
				$words = $log[ $j ];
			} else {
				$metas[] = $log[ $j ];
			}
		}

		if ( null !== $words && isset( $entry[3], $words[3]['post_content'] ) && is_array( $entry[3] ) ) {
			$entry[3]['post_content'] = wp_unslash( $words[3]['post_content'] );
		}

		$out[] = $entry;

		if ( array() !== $metas ) {
			$listing = array_shift( $metas );

			foreach ( $metas as $meta ) {
				$out[] = $meta;
			}

			$out[] = $listing;
		}

		$i = $j;
	}

	return $out;
}

/** The site's posts and meta with every write time taken out, to compare two runs; each history row's meta in the order it had before eraser fix 7 (its listing key last). */
function record_state() {
	$rows = $GLOBALS['rows'];
	foreach ( $rows as $id => $meta ) {
		foreach ( array( '_wpcpm_enr_source', '_wpcpm_mrec_source' ) as $key ) {
			if ( isset( $meta[ $key ][0]['at'] ) ) {
				$rows[ $id ][ $key ][0]['at'] = 0;
			}
		}
		if ( 'wpcpm_audit_entry' === ( $GLOBALS['posts'][ $id ]['type'] ?? '' ) && array() !== $rows[ $id ] ) {
			$listing = array_key_first( $rows[ $id ] );
			$value   = $rows[ $id ][ $listing ];
			unset( $rows[ $id ][ $listing ] );
			$rows[ $id ][ $listing ] = $value;
		}
	}
	return array( $GLOBALS['posts'], $rows );
}

$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();
account( 901, 'fill.one@example.org', array( 'wpcpm_student' ), array( $fill_stamp => rid( 'R', 901 ) ) );
account( 902, 'fill.two@example.org', array( 'wpcpm_student' ), array( $fill_stamp => rid( 'R', 902 ) ) );
// The account's own screenshot of one file column: its entry, never the Airtable copy, on its current enrollment.
account( 905, 'fill.five@example.org', array( 'wpcpm_student' ), array( $fill_stamp => rid( 'R', 905 ), WPCPM_Student_Report_Form::META_IMAGES => array( $style_col => 77 ) ) );
account( 911, 'fill.mentor@example.org', array( 'wpcpm_mentor' ), array( $m_stamp => rid( 'M', 911 ) ) );
$images_before = $GLOBALS['umeta'][905][ WPCPM_Student_Report_Form::META_IMAGES ];

// Two files of the report row stored by the tick (plan task A18): one of the column the account holds too.
$files_option = array(
	'attSTYLE000000001' => array( 'row' => rid( 'R', 905 ), 'column' => $style_col, 'stored' => array( 'airtable' => 'attSTYLE000000001', 'attachment' => 81, 'name' => 'style.png' ) ),
	'attLAND0000000001' => array( 'row' => rid( 'R', 905 ), 'column' => $land_col, 'stored' => array( 'airtable' => 'attLAND0000000001', 'attachment' => 82, 'name' => 'landing.png' ) ),
);

$fill_rows = rows(
	array(
		srow( 901, array( 'Email' => 'fill.one@example.org', 'Status' => 'Developer Track', 'Full Name' => 'Student A', 'Students Reports' => array( rid( 'R', 901 ) ), 'Accessibility needs' => 'HELD-MARKER-ACCESS', 'Notes' => 'HELD-MARKER-NOTES' ) ),
		// A Students row alone, for an address with no account.
		srow( 904, array( 'Email' => 'fill.four@example.org', 'Status' => '', 'Full Name' => 'Student D' ) ),
	),
	array(
		rrow( 901, array( 'Email' => 'fill.one@example.org', 'Status' => 'Developer Track', 'Name' => 'Student A', 'Hours' => 12 ) ),
		rrow( 902, array( 'Email' => 'fill.two@example.org', 'Status' => 'Graduate', 'Name' => 'Student B', 'Graduation date' => '2026-05-02', 'Certificate code date' => '2026-05-01', $code_col => 'CODE-MARKER-FILL' ) ),
		// A person held by address: no account yet.
		rrow( 903, array( 'Email' => 'Fill.Three@example.org', 'Status' => 'Designer Track', 'Name' => 'Student C' ) ),
		rrow( 905, array(
			'Email'     => 'fill.five@example.org',
			'Status'    => 'Designer Track',
			'Name'      => 'Student E',
			$style_col  => array( array( 'id' => 'attSTYLE000000001', 'url' => 'https://example.org/file/style', 'filename' => 'style.png' ) ),
			$land_col   => array( array( 'id' => 'attLAND0000000001', 'url' => 'https://example.org/file/landing', 'filename' => 'landing.png' ) ),
		) ),
	)
);
$fill_rows['mentors'] = array(
	rid( 'M', 911 ) => mrow( 911, array( 'Full Name' => 'Mentor A', 'Email' => 'fill.mentor@example.org', 'Status' => 'Active', 'Notes' => 'HELD-MARKER-MENTOR' ) ),
	rid( 'M', 912 ) => mrow( 912, array( 'Full Name' => 'Mentor B', 'Email' => 'fill.mentor.b@example.org', 'Status' => 'Inactive' ) ),
);

$fp_extra = array( 'fingerprint' => array( 'WPCPM_Secret', 'fingerprint' ) );
$sealer   = array( 'WPCPM_Secret', 'seal_for_option' );

fresh_site();
$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = $files_option;
$GLOBALS['posts'][81] = array( 'type' => 'attachment', 'status' => 'private', 'author' => 0 );
$GLOBALS['posts'][82] = array( 'type' => 'attachment', 'status' => 'private', 'author' => 0 );
$GLOBALS['posts'][77] = array( 'type' => 'attachment', 'status' => 'private', 'author' => 905 );
list( $fill_plan ) = planned( $fill_rows, $sealer, $fp_extra );
$enrollment_keys   = array_keys( $fill_plan['enrollments'] );
sort( $enrollment_keys );
ck( 'the plan places five enrollments and two mentor records, the report row with files carrying its attachment IDs', array( $enrollment_keys, array_keys( $fill_plan['mentors'] ), $fill_plan['enrollments'][ rid( 'R', 905 ) ]['files'] ?? null, array_keys( $fill_plan['enrollments'][ rid( 'R', 901 ) ] ) ), array(
	array( rid( 'R', 901 ), rid( 'R', 902 ), rid( 'R', 903 ), rid( 'R', 905 ), rid( 'S', 904 ) ),
	array( rid( 'M', 911 ), rid( 'M', 912 ) ),
	array( $land_col => array( 'attLAND0000000001' ), $style_col => array( 'attSTYLE000000001' ) ),
	array( 'fields', 'hash', 'user_id' ),
) );

$GLOBALS['calls']     = array();
$GLOBALS['recording'] = array();
$first_apply          = WPCPM_People_Fill::apply( $fill_plan );
$first_recording      = $GLOBALS['recording'];
$GLOBALS['recording'] = null;
$first_calls          = $GLOBALS['calls'];
ck( 'a first apply writes every enrollment and every mentor record, and is done', array( $first_apply['done'], $first_apply['written'], $first_apply['unchanged'], $first_apply['mentors_written'], $first_apply['refused'] ), array( true, 5, 0, 2, array() ) );
ck( 'one enrollment_filled row each', array_map( 'filled_rows', $enrollment_keys ), array_fill( 0, 5, array( 'enrollment_filled' ) ) );
ck( 'one mentor_rec_changed row each, actor 0 on the system ground', array_map( static function ( $key ) { $rows = WPCPM_Institution_Audit::entries_for_mentor_rec( $key, 0 ); return array( count( $rows ), $rows[0]['kind'] ?? '', $rows[0]['actor'] ?? -1, $rows[0]['ground'] ?? '' ); }, array( rid( 'M', 911 ), rid( 'M', 912 ) ) ), array_fill( 0, 2, array( 1, 'mentor_rec_changed', 0, 'system' ) ) );

// The recording of this apply (every meta write, post write and history row in order, with its values, and every take
// and release of a lock) was taken on the code that took no mentor's lock, and is pinned by its length and its digest:
// with the mentor's lock, it is the same but for the takes and releases of `wpcpm_mrec_<key>`. The digest was taken
// again when each mentor's completion stamp moved after its history row: the recording differs from the one before
// only in that stamp's place and in the row's `fill_hash`, and its length is the same. And again when a graduation
// began to name the track of a code that is another track's (`code_column_track()`): with that line off, this digest
// and the three below it (the two of `record_state()` and the whole fill's) are the ones from before. And again when
// the record gained the hours a mentor gave (1.123.164), which no fill writes: the two recordings, printed and compared,
// differ in `fill_hash` alone, a digest over every field's rows. And again, with the same difference alone, when it gained
// how many students a mentor can take (1.123.183).
$is_mrec_lock     = static function ( $entry ) {
	return in_array( $entry[0], array( 'take', 'release' ), true ) && ( 0 === strpos( $entry[1], 'wpcpm_mrec_' ) || 0 === strpos( $entry[1], 'wpcpm_account_delete_' ) );
};
$without_mrec     = array_values( array_filter( fix7_rows_as_before( $first_recording ), static function ( $entry ) use ( $is_mrec_lock ) { return ! $is_mrec_lock( $entry ); } ) );
ck( 'the first apply writes what it wrote before the mentor\'s lock, value for value and in the same order, but for the wpcpm_mrec_ takes and releases', array( count( $without_mrec ), md5( serialize( $without_mrec ) ) ), array( 164, 'dd8717de57dd9e335686d39f110e618d' ) );

/**
 * Where a mentor key's lock is taken and let go in a recording, where the first and the last write of its record are,
 * where its history row is finished (the row's key written last), and where its completion stamp is written: the
 * fill writes the stamp after the row, so the stamp is not counted as the record's last write.
 */
function mrec_span( array $recording, $key ) {
	$span = array( 'take' => -1, 'release' => -1, 'first' => -1, 'last' => -1, 'row' => -1, 'stamp' => -1 );
	$post = 0;

	foreach ( $recording as $i => $entry ) {
		if ( 'take' === $entry[0] && 'wpcpm_mrec_' . $key === $entry[1] && $entry[2] ) {
			$span['take'] = $i;
		} elseif ( 'release' === $entry[0] && 'wpcpm_mrec_' . $key === $entry[1] ) {
			$span['release'] = $i;
		} elseif ( 'wp_insert_post' === $entry[0] && WPCPM_Mentor_Records::POST_TYPE === $entry[2] && $key === ( $entry[3]['post_title'] ?? '' ) ) {
			$post          = $entry[1];
			$span['first'] = -1 === $span['first'] ? $i : $span['first'];
			$span['last']  = $i;
		} elseif ( 0 !== $post && $post === $entry[1] && 'update_post_meta' === $entry[0] && WPCPM_Mentor_Records::META_SOURCE === $entry[2] ) {
			$span['stamp'] = $i;
		} elseif ( 0 !== $post && $post === $entry[1] && 'take' !== $entry[0] && 'release' !== $entry[0] ) {
			$span['last'] = $i;
		} elseif ( 'update_post_meta' === $entry[0] && WPCPM_Institution_Audit::META_MENTOR_REC === $entry[2] && $key === $entry[3] ) {
			$span['row'] = $i;
		}
	}

	return $span;
}
$spans = array();
foreach ( array( rid( 'M', 911 ), rid( 'M', 912 ) ) as $mrec_key ) {
	$span               = mrec_span( $first_recording, $mrec_key );
	$spans[ $mrec_key ] = array( $span['take'] >= 0 && $span['take'] < $span['first'], $span['last'] < $span['row'] && $span['row'] < $span['stamp'], $span['stamp'] < $span['release'] );
}
ck( 'each mentor record is written whole while wpcpm_mrec_<its key> is held: taken before its first write, its history row finished after its last and before its completion stamp, the lock let go after that stamp', $spans, array( rid( 'M', 911 ) => array( true, true, true ), rid( 'M', 912 ) => array( true, true, true ) ) );
ck( 'each mentor\'s lock taken once, for 30 seconds, while the fill\'s lock was held, and let go', array( array_values( array_filter( WPCPM_Lock::$take_ttls, static function ( $t ) { return 0 === strpos( $t[0], 'wpcpm_mrec_' ); } ) ), array_values( array_unique( array_map( static function ( $t ) { return in_array( 'wpcpm_people_fill', $t['holding'], true ); }, array_filter( WPCPM_Lock::$takes, static function ( $t ) { return 0 === strpos( $t['name'], 'wpcpm_mrec_' ); } ) ) ) ), count( array_filter( $first_recording, static function ( $e ) { return 'release' === $e[0] && 0 === strpos( $e[1], 'wpcpm_mrec_' ); } ) ) ), array( array( array( 'wpcpm_mrec_' . rid( 'M', 911 ), 30 ), array( 'wpcpm_mrec_' . rid( 'M', 912 ), 30 ) ), array( true ), 2 ) );
ck( 'the mentor records are written as planned, the account by its stamp', array( WPCPM_Mentor_Records::get( WPCPM_Mentor_Records::find_by_key( rid( 'M', 911 ) ) )['user_id'] ?? null, WPCPM_Mentor_Records::get( WPCPM_Mentor_Records::find_by_key( rid( 'M', 912 ) ) )['state'] ?? null ), array( 911, 'inactive' ) );

ck( 'apply() took the fill\'s lock once, and one person\'s lock per enrollment written', array( count( array_filter( WPCPM_Lock::$takes, static function ( $t ) { return 'wpcpm_people_fill' === $t['name']; } ) ), person_takes() ), array( 1, array( 'wpcpm_person_901', 'wpcpm_person_902', WPCPM_Enrollments::lock_name( 0, 'fill.three@example.org' ), 'wpcpm_person_905', WPCPM_Enrollments::lock_name( 0, 'fill.four@example.org' ) ) ) );
ck( 'every person\'s lock was taken while the fill\'s lock was held', array_values( array_unique( array_map( static function ( $t ) { return in_array( 'wpcpm_people_fill', $t['holding'], true ); }, array_filter( WPCPM_Lock::$takes, static function ( $t ) { return 0 === strpos( $t['name'], 'wpcpm_person_' ); } ) ) ) ), array( true ) );
ck( 'and every lock is let go', WPCPM_Lock::$held, array() );
$takes_before = count( WPCPM_Lock::$takes );
WPCPM_Enrollments::fill( array( 'key' => 'recDIRECT00000001', 'user_id' => 0, 'state' => 'graduated', 'email' => 'direct@example.org' ), 'direct' );
ck( 'fill() itself takes no lock', count( WPCPM_Lock::$takes ) - $takes_before, 0 );
$direct = WPCPM_Enrollments::find_by_key( 'recDIRECT00000001' );
unset( $GLOBALS['posts'][ $direct ], $GLOBALS['rows'][ $direct ] );

ck( 'a person held by address is held with author 0', enrollment_of( rid( 'R', 903 ) )['user_id'] ?? null, 0 );
ck( 'the address is kept trimmed and lowercased', enrollment_of( rid( 'R', 903 ) )['email'] ?? null, 'fill.three@example.org' );
ck( 'a Students row alone is an enrollment of its own, keyed by its Students ID', array( enrollment_of( rid( 'S', 904 ) )['key'] ?? null, enrollment_of( rid( 'S', 904 ) )['state'] ?? null ), array( rid( 'S', 904 ), 'registered' ) );

$sealed = enrollment_of( rid( 'R', 902 ) )['graduation'] ?? array();
ck( 'a certificate code is written sealed: the meta holds the sealed value, not the code\'s marker', array( isset( $sealed['code'] ) && 0 === strpos( $sealed['code'], 'sealed-v1:' ), false === strpos( json_encode( $GLOBALS['rows'] ), 'CODE-MARKER' ), $sealed['date'] ?? null, $sealed['code_date'] ?? null ), array( true, true, '2026-05-02', '2026-05-01' ) );
ck( 'and WPCPM_Secret::unseal_from_option() gives the code back', WPCPM_Secret::unseal_from_option( $sealed['code'] ?? '' ), 'CODE-MARKER-FILL' );

$e_files = enrollment_of( rid( 'R', 905 ) )['files'] ?? array();
ck( 'the account\'s current enrollment holds the account\'s own image for the column it holds, and the Airtable copy of that column not at all (item 40)', $e_files[ $style_col ] ?? null, array( array( 'airtable' => '', 'attachment' => 77, 'name' => 'image-77.png' ) ) );
ck( 'and the stored Airtable file of the other column', $e_files[ $land_col ] ?? null, array( array( 'airtable' => 'attLAND0000000001', 'attachment' => 82, 'name' => 'landing.png' ) ) );
ck( 'the account\'s _wpcpm_report_images is unchanged', $GLOBALS['umeta'][905][ WPCPM_Student_Report_Form::META_IMAGES ], $images_before );
ck( 'an image no account owned is given the student\'s account, under the person\'s lock', array( $GLOBALS['posts'][82]['author'], $GLOBALS['posts'][81]['author'] ), array( 905, 905 ) );

ck( 'wpcpm_people_list is written after the last enrollment and mentor record, with autoload off', array( array_keys( $GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ]['enrollments'] ?? array() ), array_keys( $GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ]['mentors'] ?? array() ), $GLOBALS['autoload'][ WPCPM_People_Views::OPT_LIST ] ?? 'none' ), array( array( rid( 'R', 901 ), rid( 'R', 902 ), rid( 'R', 903 ), rid( 'R', 905 ), rid( 'S', 904 ) ), array( rid( 'M', 911 ), rid( 'M', 912 ) ), false ) );
ck( 'no HELD value anywhere in what was written', strpos( json_encode( array( $GLOBALS['rows'], $GLOBALS['posts'], $GLOBALS['opts'] ) ), 'HELD-MARKER' ), false );

$GLOBALS['writes'] = array();
$GLOBALS['fired_before'] = $GLOBALS['fired'];
WPCPM_Lock::$takes = array();
$second_apply      = WPCPM_People_Fill::apply( $fill_plan );
ck( 'a second apply of the same plan writes nothing at all and counts every unit unchanged', array( $second_apply['done'], $second_apply['written'], $second_apply['unchanged'], $second_apply['mentors_written'], array_values( array_filter( $GLOBALS['writes'], static function ( $w ) { return in_array( $w[0], array( 'update_post_meta', 'add_post_meta', 'wp_insert_post', 'delete_post_meta', 'wp_update_post' ), true ) && 'wpcpm_people_list' !== $w[2]; } ) ) ), array( true, 0, 7, 0, array() ) );
ck( 'and takes no person\'s lock', person_takes(), array() );

$changed_rows = $fill_rows;
$changed_rows['reports'][ rid( 'R', 901 ) ]['fields']['Hours'] = 14;
list( $changed_plan ) = planned( $changed_rows, $sealer, $fp_extra );
$GLOBALS['writes']    = array();
$changed_apply        = WPCPM_People_Fill::apply( $changed_plan );
ck( 'one changed row writes that enrollment alone', array( $changed_apply['written'], $changed_apply['unchanged'], array_values( array_unique( array_map( static function ( $w ) { return $GLOBALS['rows'][ $w[1] ]['_wpcpm_enr_key'][0] ?? ''; }, writes_on( 'wpcpm_enrollment' ) ) ) ), enrollment_of( rid( 'R', 901 ) )['hours'] ?? null ), array( 1, 6, array( rid( 'R', 901 ) ), '14' ) );
ck( 'and its one new history row', filled_rows( rid( 'R', 901 ) ), array( 'enrollment_filled', 'enrollment_filled' ) );
ck( 'no wpcpm_enrollment_moved and no wpcpm_enrollment_changed across a first, an unchanged and a changed apply', array_values( array_intersect( $GLOBALS['fired'], array( 'wpcpm_enrollment_moved', 'wpcpm_enrollment_changed' ) ) ), array() );

echo "\n=== apply(): a code that could not be sealed, an account found later ===\n";

list( $unsealed_plan ) = planned( $changed_rows, null, $fp_extra );
ck( 'with no sealer the plan holds the code back', array( $unsealed_plan['enrollments'][ rid( 'R', 902 ) ]['held'] ?? false, isset( $unsealed_plan['enrollments'][ rid( 'R', 902 ) ]['fields']['graduation']['code'] ) ), array( true, false ) );
$unsealed_apply = WPCPM_People_Fill::apply( $unsealed_plan );
ck( 'a second apply with no sealer leaves the stored code in place (item 95): its hash differs, so the unit is read under its lock, and no field of it changes', array( $unsealed_apply['written'], $unsealed_apply['unchanged'], ( enrollment_of( rid( 'R', 902 ) )['graduation']['code'] ?? '' ) === ( $sealed['code'] ?? 'none' ), enrollment_of( rid( 'R', 902 ) )['source']['hash'] ?? null ), array( 0, 7, true, $unsealed_plan['enrollments'][ rid( 'R', 902 ) ]['hash'] ) );

account( 903, 'fill.three@example.org', array( 'wpcpm_student' ) );
list( $found_plan ) = planned( $changed_rows, $sealer, $fp_extra );
WPCPM_Lock::$takes  = array();
$found_apply        = WPCPM_People_Fill::apply( $found_plan );
ck( 'a later plan with the account found writes the author', array( $found_apply['written'], enrollment_of( rid( 'R', 903 ) )['user_id'] ?? null ), array( 1, 903 ) );
// The sealed code's hash is back, so the graduate's unit is read under its lock again, then Student C's two.
ck( 'under the address\'s lock first, then the account\'s (item 42)', person_takes(), array( 'wpcpm_person_902', WPCPM_Enrollments::lock_name( 0, 'fill.three@example.org' ), 'wpcpm_person_903' ) );
ck( 'its history row names the account as written', ( WPCPM_Institution_Audit::entries_for_enrollment( rid( 'R', 903 ), 1 )[0]['data']['fields'] ?? null ), array( 'user_id' ) );

echo "\n=== apply(): the deadline and the cursor ===\n";

fresh_site();
$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = $files_option;
$GLOBALS['posts'][81] = array( 'type' => 'attachment', 'status' => 'private', 'author' => 0 );
$GLOBALS['posts'][82] = array( 'type' => 'attachment', 'status' => 'private', 'author' => 0 );
$GLOBALS['posts'][77] = array( 'type' => 'attachment', 'status' => 'private', 'author' => 905 );
unset( $GLOBALS['users'][903], $GLOBALS['umeta'][903] );
$whole = WPCPM_People_Fill::apply( $fill_plan );
$after_whole = record_state();

fresh_site();
$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = $files_option;
$GLOBALS['posts'][81] = array( 'type' => 'attachment', 'status' => 'private', 'author' => 0 );
$GLOBALS['posts'][82] = array( 'type' => 'attachment', 'status' => 'private', 'author' => 0 );
$GLOBALS['posts'][77] = array( 'type' => 'attachment', 'status' => 'private', 'author' => 905 );
$cursor  = array();
$slices  = array();
$written = 0;
for ( $i = 0; $i < 20; $i++ ) {
	$slice    = WPCPM_People_Fill::apply( $fill_plan, microtime( true ) - 1, $cursor );
	$slices[] = array( $slice['done'], $slice['cursor']['phase'] ?? '', $slice['cursor']['after'] ?? '' );
	$written += $slice['written'] + $slice['mentors_written'];
	$cursor   = $slice['cursor'];
	if ( $slice['done'] ) {
		break;
	}
	if ( 0 === $i ) {
		ck( 'a deadline gone by stops the walk after one unit, before the list is written', array( $slice['written'], isset( $GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] ) ), array( 1, false ) );
	}
}
ck( 'each slice resumes after the last key its cursor names', $slices, array(
	array( false, 'enrollments', rid( 'R', 901 ) ),
	array( false, 'enrollments', rid( 'R', 902 ) ),
	array( false, 'enrollments', rid( 'R', 903 ) ),
	array( false, 'enrollments', rid( 'R', 905 ) ),
	array( false, 'enrollments', rid( 'S', 904 ) ),
	array( false, 'mentors', rid( 'M', 911 ) ),
	array( true, 'done', '' ),
) );
ck( 'and the applies with a deadline write the same as one without', array( $written, record_state() === $after_whole ), array( $whole['written'] + $whole['mentors_written'], true ) );

echo "\n=== apply(): what it refuses ===\n";

// The fill's lock held by another process: nothing is written.
$token            = WPCPM_Lock::take( 'wpcpm_people_fill', 120 );
$GLOBALS['writes'] = array();
$busy             = WPCPM_People_Fill::apply( $fill_plan );
ck( 'with the fill\'s lock held elsewhere, nothing is written and the refusal names the lock', array( $busy['done'], $busy['refused'], $GLOBALS['writes'] ), array( false, array( 'wpcpm_people_fill' => 'wpcpm_fill_running' ), array() ) );
$held_by_caller = WPCPM_People_Fill::apply( $fill_plan, 0, array( 'lock' => $token ) );
ck( 'a caller that holds it passes its token, and the walk goes on under it', array( $held_by_caller['done'], $held_by_caller['unchanged'], WPCPM_Lock::$held['wpcpm_people_fill'] ?? '' ), array( true, 7, $token ) );
WPCPM_Lock::release( 'wpcpm_people_fill', $token );
ck( 'a token no row holds is not the lock', WPCPM_People_Fill::apply( $fill_plan, 0, array( 'lock' => '1999999999' ) )['refused'], array( 'wpcpm_people_fill' => 'wpcpm_fill_running' ) );

// A person's lock held: the unit is refused for the next run, and the rest go on.
$person_token = WPCPM_Lock::take( 'wpcpm_person_901', 30 );
list( $hours_plan ) = planned( $changed_rows, $sealer, $fp_extra );
$locked_apply = WPCPM_People_Fill::apply( $hours_plan );
ck( 'a person\'s lock held elsewhere: that unit is refused wpcpm_person_locked and written by nothing', array( $locked_apply['refused'], enrollment_of( rid( 'R', 901 ) )['hours'] ?? null ), array( array( rid( 'R', 901 ) => 'wpcpm_person_locked' ), '12' ) );
WPCPM_Lock::release( 'wpcpm_person_901', $person_token );
ck( 'and the next apply writes it', array( WPCPM_People_Fill::apply( $hours_plan )['written'], enrollment_of( rid( 'R', 901 ) )['hours'] ?? null ), array( 1, '14' ) );

// The post's person changed between the walk's read and the lock (another request gave the enrollment another account
// while the fill was planning): the lock held is no longer that person's, so the unit is refused and nothing written.
$moved_rows = $changed_rows;
$moved_rows['reports'][ rid( 'R', 901 ) ]['fields']['Hours'] = 16;
list( $moved_plan ) = planned( $moved_rows, $sealer, $fp_extra );
$moved_post         = WPCPM_Enrollments::find_by_key( rid( 'R', 901 ) );
$GLOBALS['on_take'] = array(
	'wpcpm_person_901',
	static function () use ( $moved_post ) {
		$GLOBALS['posts'][ $moved_post ]['author'] = 950;
	},
);
$GLOBALS['writes'] = array();
$moved_apply       = WPCPM_People_Fill::apply( $moved_plan );
$GLOBALS['on_take'] = null;
ck( 'a unit whose post changed person between the read and the lock is refused wpcpm_person_locked, and nothing of it is written', array( $moved_apply['refused'], enrollment_of( rid( 'R', 901 ) )['hours'] ?? null, array_values( array_filter( $GLOBALS['writes'], static function ( $w ) use ( $moved_post ) { return $moved_post === $w[1]; } ) ), WPCPM_Lock::$held ), array( array( rid( 'R', 901 ) => 'wpcpm_person_locked' ), '14', array(), array() ) );
$GLOBALS['posts'][ $moved_post ]['author'] = 901;
ck( 'the same person unchanged: filled as before', array( WPCPM_People_Fill::apply( $moved_plan )['written'], enrollment_of( rid( 'R', 901 ) )['hours'] ?? null ), array( 1, '16' ) );

// A direct fill still checks the account's guard without a supplied person lock.
account( 970, 'direct.two@example.org' );
account( 971, 'direct.previous@example.org' );
$direct_two = WPCPM_Enrollments::fill( array( 'key' => 'recDIRECT00000002', 'user_id' => 970, 'state' => 'graduated', 'email' => 'direct.two@example.org' ), 'direct-1' );
$direct_two = is_array( $direct_two ) ? $direct_two['post_id'] : 0;
$GLOBALS['posts'][ $direct_two ]['author'] = 971;
$direct_again = WPCPM_Enrollments::fill( array( 'key' => 'recDIRECT00000002', 'user_id' => 970, 'state' => 'graduated', 'email' => 'direct.two@example.org' ), 'direct-2' );
ck( 'fill() with no fourth argument on a post whose author differs from the account given writes the account, as before', array( $direct_again['written'] ?? ( $direct_again instanceof WP_Error ? $direct_again->get_error_code() : null ), $GLOBALS['posts'][ $direct_two ]['author'] ), array( true, 970 ) );
unset( $GLOBALS['posts'][ $direct_two ], $GLOBALS['rows'][ $direct_two ] );

// A second current enrollment for the account: refused by fill() and counted.
WPCPM_Enrollments::insert( array( 'key' => 'enrSITE000000S901', 'user_id' => 902, 'state' => 'enrolled', 'email' => 'fill.two@example.org' ) );
$two_rows = $changed_rows;
$two_rows['reports'][ rid( 'R', 902 ) ]['fields']['Status'] = 'Developer Track';
list( $two_plan ) = planned( $two_rows, $sealer, $fp_extra );
$GLOBALS['writes'] = array();
$two_apply = WPCPM_People_Fill::apply( $two_plan );
ck( 'a second current enrollment for a person is refused by fill() (wpcpm_enr_current) and counted in refused', array( $two_apply['refused'], enrollment_of( rid( 'R', 902 ) )['state'] ?? null ), array( array( rid( 'R', 902 ) => 'wpcpm_enr_current' ), 'graduated' ) );

// Two units that resolve to one post (item 33, ranked by the second fix round): the match by the post's own key owns it.
$one_post = WPCPM_Enrollments::insert( array( 'key' => rid( 'S', 921 ), 'user_id' => 0, 'state' => 'graduated', 'email' => 'one.post@example.org', 'airtable' => array( 'students' => rid( 'S', 921 ), 'reports' => rid( 'R', 921 ) ) ) );
$clash_rows = rows(
	array( srow( 921, array( 'Email' => 'one.post@example.org', 'Status' => 'Graduate' ) ) ),
	array( rrow( 921, array( 'Email' => 'other.post@example.org', 'Status' => 'Graduate' ) ) )
);
list( $clash_plan ) = planned( $clash_rows, $sealer, $fp_extra );
$GLOBALS['writes'] = array();
$clash_apply       = WPCPM_People_Fill::apply( $clash_plan );
ck( 'two units of one run that resolve to one post: the unit of the post\'s own key is written into it, the other waits', array( $clash_apply['refused'], array_values( array_unique( array_column( writes_on( 'wpcpm_enrollment' ), 1 ) ) ) ), array( array( rid( 'R', 921 ) => 'wpcpm_fill_same_post' ), array( $one_post ) ) );

// The key is fixed at its first write: a Students row alone that later gains its report row fills the same post.
$alone_rows = rows( array( srow( 931, array( 'Email' => 'later.pair@example.org', 'Status' => 'Developer Track' ) ) ), array() );
list( $alone_plan ) = planned( $alone_rows, $sealer, $fp_extra );
WPCPM_People_Fill::apply( $alone_plan );
$alone_post = WPCPM_Enrollments::find_by_key( rid( 'S', 931 ) );
$paired_rows = rows( array( srow( 931, array( 'Email' => 'later.pair@example.org', 'Status' => 'Developer Track', 'Students Reports' => array( rid( 'R', 931 ) ) ) ) ), array( rrow( 931, array( 'Email' => 'later.pair@example.org', 'Status' => 'Developer Track', 'Hours' => 3 ) ) ) );
list( $paired_plan ) = planned( $paired_rows, $sealer, $fp_extra );
$posts_before = count( $GLOBALS['posts'] );
WPCPM_People_Fill::apply( $paired_plan );
ck( 'a Students row alone that gains its report row fills the post its Students ID found, which keeps its key (item 33)', array( WPCPM_Enrollments::find_by_key( rid( 'R', 931 ) ), enrollment_of( rid( 'R', 931 ) )['key'] ?? null, enrollment_of( rid( 'R', 931 ) )['hours'] ?? null, count( array_filter( $GLOBALS['posts'], static function ( $p ) { return 'wpcpm_enrollment' === $p['type']; } ) ) - count( array_filter( array_slice( $GLOBALS['posts'], 0, $posts_before, true ), static function ( $p ) { return 'wpcpm_enrollment' === $p['type']; } ) ) ), array( $alone_post, rid( 'S', 931 ), '3', 0 ) );

// A mentor's lock held by another writer: that unit is refused for the next run, the rest are written.
$held_rows = array(
	'mentors' => array(
		'recMNTA000000000A' => array( 'id' => 'recMNTA000000000A', 'createdTime' => '2026-01-05T10:00:00.000Z', 'fields' => array( 'Full Name' => 'Mentor H', 'Email' => 'held.lock@example.org', 'Status' => 'Active' ) ),
		rid( 'M', 945 )     => mrow( 945, array( 'Full Name' => 'Mentor J', 'Email' => 'other.lock@example.org', 'Status' => 'Active' ) ),
	),
);
list( $held_plan )  = planned( $held_rows, $sealer, $fp_extra );
$mrec_token         = WPCPM_Lock::take( 'wpcpm_mrec_recMNTA000000000A', 30 );
$GLOBALS['writes']  = array();
$held_apply         = WPCPM_People_Fill::apply( $held_plan );
$held_mentor_writes = array_values( array_filter( $GLOBALS['writes'], static function ( $w ) { return 'wp_insert_post' === $w[0] && WPCPM_Mentor_Records::POST_TYPE === $w[2]; } ) );
ck( 'a mentor\'s lock held elsewhere: that unit is refused wpcpm_mrec_locked, nothing of it is written, and the other unit is', array( $held_apply['refused'], $held_apply['mentors_written'], WPCPM_Mentor_Records::find_by_key( 'recMNTA000000000A', true ), count( $held_mentor_writes ), WPCPM_Mentor_Records::find_by_key( rid( 'M', 945 ) ) > 0, count( WPCPM_Institution_Audit::entries_for_mentor_rec( 'recMNTA000000000A', 0 ) ) ), array( array( 'recMNTA000000000A' => 'wpcpm_mrec_locked' ), 1, 0, 1, true, 0 ) );
ck( 'and the holder\'s lock is left as it was', WPCPM_Lock::$held, array( 'wpcpm_mrec_recMNTA000000000A' => $mrec_token ) );
WPCPM_Lock::release( 'wpcpm_mrec_recMNTA000000000A', $mrec_token );
ck( 'once it is let go, the next apply writes it', array( WPCPM_People_Fill::apply( $held_plan )['mentors_written'], WPCPM_Mentor_Records::find_by_key( 'recMNTA000000000A' ) > 0 ), array( 1, true ) );

// A mentor record whose history row the log refuses is put back (item 47).
$m_rows = array( 'mentors' => array( rid( 'M', 941 ) => mrow( 941, array( 'Full Name' => 'Mentor C', 'Email' => 'put.back@example.org', 'Status' => 'Active' ) ) ) );
list( $m_plan ) = planned( $m_rows, $sealer, $fp_extra );
$GLOBALS['insert_fails_type'] = WPCPM_Institution_Audit::POST_TYPE;
$m_apply                      = WPCPM_People_Fill::apply( $m_plan );
$GLOBALS['insert_fails_type'] = '';
ck( 'a mentor record whose history row the log refuses is refused, put back with no meta, and found by no reader', array( $m_apply['refused'], $m_apply['mentors_written'], WPCPM_Mentor_Records::find_by_key( rid( 'M', 941 ), true ) ), array( array( rid( 'M', 941 ) => 'wpcpm_mrec_write' ), 0, 0 ) );
ck( 'and the next apply writes it, with its row', array( WPCPM_People_Fill::apply( $m_plan )['mentors_written'], count( WPCPM_Institution_Audit::entries_for_mentor_rec( rid( 'M', 941 ), 0 ) ) ), array( 1, 1 ) );

echo "\n=== remove() ===\n";

$note_one = WPCPM_Person_Notes::add( rid( 'R', 931 ), 'A note about Student F.', 0, array( 'author_name' => 'Administrator A', 'date' => '2026-11-20 10:00:00' ) );
$note_two = WPCPM_Person_Notes::add( rid( 'M', 911 ), 'A note about Mentor A.', 0, array( 'author_name' => 'Administrator A', 'date' => '2026-11-20 10:00:00' ) );
$GLOBALS['writes'] = array();
$remove_one = WPCPM_People_Fill::remove( rid( 'R', 931 ), 0 );
ck( 'remove() of an enrollment by an old ID: the enrollment and the person\'s notes are removed', array( $remove_one, get_post_status( $alone_post ), is_int( $note_one ) ? get_post_status( $note_one ) : $note_one ), array( true, 'wpcpm_removed', 'wpcpm_removed' ) );
ck( 'with one enrollment_changed history row, data removed true', array( filled_rows( rid( 'S', 931 ) ), WPCPM_Institution_Audit::entries_for_enrollment( rid( 'S', 931 ), 1 )[0]['data'] ?? null ), array( array( 'enrollment_filled', 'enrollment_filled', 'enrollment_changed' ), array( 'removed' => true ) ) );
$remove_two = WPCPM_People_Fill::remove( rid( 'M', 911 ), 0 );
ck( 'remove() of a mentor record: the record and its notes are removed, with a mentor_rec_changed row', array( $remove_two, get_post_status( WPCPM_Mentor_Records::find_by_key( rid( 'M', 911 ), true ) ), is_int( $note_two ) ? get_post_status( $note_two ) : $note_two, WPCPM_Institution_Audit::entries_for_mentor_rec( rid( 'M', 911 ), 1 )[0]['data'] ?? null ), array( true, 'wpcpm_removed', 'wpcpm_removed', array( 'removed' => true ) ) );
ck( 'neither wp_delete_post() nor wp_trash_post() was called', array_values( array_filter( $GLOBALS['writes'], static function ( $w ) { return in_array( $w[0], array( 'wp_delete_post', 'wp_trash_post' ), true ); } ) ), array() );
ck( 'a key nothing holds answers wpcpm_fill_unknown', array( WPCPM_People_Fill::remove( rid( 'R', 999 ), 0 )->get_error_code(), WPCPM_People_Fill::remove( 'not a key', 0 )->get_error_code() ), array( 'wpcpm_fill_unknown', 'wpcpm_fill_unknown' ) );
$GLOBALS['writes'] = array();
$after_remove      = WPCPM_People_Fill::apply( $paired_plan );
ck( 'a fill of a removed key writes nothing (item 14)', array( $after_remove['written'], writes_on( 'wpcpm_enrollment' ) ), array( 0, array() ) );

echo "\n=== Fix round 1: a held code has a hash of its own (item 118) ===\n";

/** A random sealer the stand-in WPCPM_Secret reads back: the same code sealed twice is two values. */
function seal_salted( $code ) {
	return 'sealed-v1:' . base64_encode( strrev( (string) $code ) . '|' . bin2hex( random_bytes( 4 ) ) );
}

$held_rows = rows( array(), array( rrow( 951, array( 'Email' => 'held.code@example.org', 'Status' => 'Graduate', 'Name' => 'Student H', 'Graduation date' => '2026-05-02', $code_col => 'CODE-MARKER-HELD' ) ) ) );
$gone_rows = $held_rows;
unset( $gone_rows['reports'][ rid( 'R', 951 ) ]['fields'][ $code_col ] );
list( $h_sealed ) = planned( $held_rows, $sealer, $fp_extra );
list( $h_held )   = planned( $held_rows, null, $fp_extra );
list( $h_none )   = planned( $gone_rows, null, $fp_extra );
$three = array( $h_sealed['enrollments'][ rid( 'R', 951 ) ]['hash'], $h_held['enrollments'][ rid( 'R', 951 ) ]['hash'], $h_none['enrollments'][ rid( 'R', 951 ) ]['hash'] );
ck( 'a sealed code, a held code and no code give three different hashes', count( array_unique( $three ) ), 3 );
ck( 'and the held marker is in no field: the unit says held, its graduation holds no code, only the track the code is of', array( isset( $h_held['enrollments'][ rid( 'R', 951 ) ]['fields']['graduation']['code'] ), $h_held['enrollments'][ rid( 'R', 951 ) ]['fields']['graduation'], $h_held['enrollments'][ rid( 'R', 951 ) ]['held'] ?? false ), array( false, array( 'date' => '2026-05-02', 'code_date' => '', 'track' => 'institution' ), true ) );

fresh_site();
WPCPM_People_Fill::apply( $h_sealed );
$h_code = enrollment_of( rid( 'R', 951 ) )['graduation']['code'] ?? '';
WPCPM_People_Fill::apply( $h_held );
ck( 'a run with no sealer keeps the stored code', ( enrollment_of( rid( 'R', 951 ) )['graduation']['code'] ?? '' ) === $h_code && '' !== $h_code, true );
$h_gone = WPCPM_People_Fill::apply( $h_none );
ck( 'and a code cleared in Airtable after it is removed from the record at the next run', array( $h_gone['written'], array_key_exists( 'code', enrollment_of( rid( 'R', 951 ) )['graduation'] ?? array( 'code' => 1 ) ) ), array( 1, false ) );

echo "\n=== Fix round 1: a code that did not change is not sealed again (item 118) ===\n";

fresh_site();
list( $salt_one ) = planned( $held_rows, 'seal_salted', $fp_extra );
WPCPM_People_Fill::apply( $salt_one );
$salt_code = enrollment_of( rid( 'R', 951 ) )['graduation']['code'] ?? '';
$salt_changed = $held_rows;
$salt_changed['reports'][ rid( 'R', 951 ) ]['fields']['Hours'] = 9;
list( $salt_two ) = planned( $salt_changed, 'seal_salted', $fp_extra );
ck( 'the random sealer seals the same code to another value', ( $salt_two['enrollments'][ rid( 'R', 951 ) ]['fields']['graduation']['code'] ?? '' ) !== $salt_code, true );
$GLOBALS['writes'] = array();
WPCPM_People_Fill::apply( $salt_two );
ck( 'a second apply with another field changed keeps the stored sealed code, writes that field alone and names it alone', array( ( enrollment_of( rid( 'R', 951 ) )['graduation']['code'] ?? '' ) === $salt_code, array_values( array_unique( array_map( static function ( $w ) { return $w[2]; }, array_filter( writes_on( 'wpcpm_enrollment' ), static function ( $w ) { return '_wpcpm_enr_source' !== $w[2]; } ) ) ) ), WPCPM_Institution_Audit::entries_for_enrollment( rid( 'R', 951 ), 1 )[0]['data']['fields'] ?? null ), array( true, array( '_wpcpm_enr_hours' ), array( 'hours' ) ) );
ck( 'and the plain code is nowhere in what was written or logged', strpos( json_encode( array( $GLOBALS['rows'], $GLOBALS['posts'] ) ), 'CODE-MARKER' ), false );

echo "\n=== Fix round 1: a mentor record's write refused part way is put back (items 47 and 121) ===\n";

fresh_site();
$pm_rows = array( 'mentors' => array( rid( 'M', 961 ) => mrow( 961, array( 'Full Name' => 'Mentor P', 'Email' => 'part.way@example.org', 'Status' => 'Active', 'Available hours per week' => 2 ) ) ) );
list( $pm_plan ) = planned( $pm_rows, $sealer, $fp_extra );
WPCPM_People_Fill::apply( $pm_plan );
$pm_post   = WPCPM_Mentor_Records::find_by_key( rid( 'M', 961 ) );
$pm_before = $GLOBALS['rows'][ $pm_post ];
ksort( $pm_before );
$pm_changed = $pm_rows;
$pm_changed['mentors'][ rid( 'M', 961 ) ]['fields']['Full Name']                = 'Mentor Q';
$pm_changed['mentors'][ rid( 'M', 961 ) ]['fields']['Available hours per week'] = 5;
list( $pm_plan_two ) = planned( $pm_changed, $sealer, $fp_extra );
$pm_rows_before            = count( WPCPM_Institution_Audit::entries_for_mentor_rec( rid( 'M', 961 ), 0 ) );
$GLOBALS['meta_fails_key'] = '_wpcpm_mrec_hours';
$pm_apply                  = WPCPM_People_Fill::apply( $pm_plan_two );
$GLOBALS['meta_fails_key'] = '';
$pm_after                  = $GLOBALS['rows'][ $pm_post ];
ksort( $pm_after );
ck( 'a mentor write the database refuses part way: refused, and the field written before it is put back', array( $pm_apply['refused'], $pm_after === $pm_before, get_post_meta( $pm_post, '_wpcpm_mrec_name', true ) ), array( array( rid( 'M', 961 ) => 'wpcpm_mrec_write' ), true, 'Mentor P' ) );
ck( 'with no history row', count( WPCPM_Institution_Audit::entries_for_mentor_rec( rid( 'M', 961 ), 0 ) ) - $pm_rows_before, 0 );
ck( 'and the next apply writes it, with its row', array( WPCPM_People_Fill::apply( $pm_plan_two )['mentors_written'], get_post_meta( $pm_post, '_wpcpm_mrec_name', true ), count( WPCPM_Institution_Audit::entries_for_mentor_rec( rid( 'M', 961 ), 0 ) ) - $pm_rows_before ), array( 1, 'Mentor Q', 1 ) );

// The store's last write is the key: a new mentor whose key write is refused is put back to no meta.
fresh_site();
$ns_key = rid( 'M', 9962 );
list( $ns_plan ) = planned( array( 'mentors' => array( $ns_key => mrow( 9962, array( 'Full Name' => 'Mentor S', 'Email' => 'new.stamp@example.org', 'Status' => 'Active' ) ) ) ), $sealer, $fp_extra );
$GLOBALS['meta_fails_key'] = '_wpcpm_mrec_key';
$ns_apply = WPCPM_People_Fill::apply( $ns_plan );
$GLOBALS['meta_fails_key'] = '';
$ns_posts = get_posts( array( 'post_type' => WPCPM_Mentor_Records::POST_TYPE, 'post_status' => WPCPM_Mentor_Records::ALL_STATUSES, 'title' => $ns_key, 'fields' => 'ids', 'numberposts' => -1 ) );
$ns_post = $ns_posts[0] ?? 0;
ck( 'a new mentor whose last write, its key, is refused leaves its post with no meta and no readable record', array( $ns_apply['refused'], 0 !== $ns_post, $GLOBALS['rows'][ $ns_post ] ?? array(), WPCPM_Mentor_Records::get( $ns_post ) ), array( array( $ns_key => 'wpcpm_mrec_write' ), true, array(), null ) );

// The completion stamp is the fill's own, written after the history row. Refused, nothing is put back: the record
// reads as made, with no stamp, and the next fill finishes it by that row rather than writing a second one.
fresh_site();
$nt_key = rid( 'M', 9963 );
list( $nt_plan ) = planned( array( 'mentors' => array( $nt_key => mrow( 9963, array( 'Full Name' => 'Mentor T', 'Email' => 'refused.stamp@example.org', 'Status' => 'Active' ) ) ) ), $sealer, $fp_extra );
$GLOBALS['meta_fails_key'] = '_wpcpm_mrec_source';
$nt_apply = WPCPM_People_Fill::apply( $nt_plan );
$GLOBALS['meta_fails_key'] = '';
$nt_post = WPCPM_Mentor_Records::find_by_key( $nt_key );
$nt_rows = WPCPM_Institution_Audit::entries_for_mentor_rec( $nt_key, 0 );
ck( 'a new mentor whose stamp write is refused stays readable and unstamped, with its one "made" row naming every field a fill writes but the stamp', array( $nt_apply['refused'], $nt_apply['mentors_written'], WPCPM_Mentor_Records::get( (int) $nt_post )['name'] ?? null, get_post_meta( (int) $nt_post, '_wpcpm_mrec_source', true ), count( $nt_rows ), $nt_rows[0]['data']['fields'] ?? null ), array( array( $nt_key => 'wpcpm_mrec_write' ), 0, 'Mentor T', '', 1, array_values( array_diff( array_keys( WPCPM_Mentor_Records::FIELDS ), array( 'source', 'given', 'places' ) ) ) ) );
$nt_retry = WPCPM_People_Fill::apply( $nt_plan );
$nt_posts = get_posts( array( 'post_type' => WPCPM_Mentor_Records::POST_TYPE, 'post_status' => WPCPM_Mentor_Records::ALL_STATUSES, 'title' => $nt_key, 'fields' => 'ids', 'numberposts' => -1 ) );
ck( 'and a retry finishes it on the same post, stamped, with no second row', array( $nt_retry['mentors_written'], $nt_retry['refused'], $nt_posts, get_post_meta( (int) $nt_post, '_wpcpm_mrec_source', true )['hash'] ?? null, count( WPCPM_Institution_Audit::entries_for_mentor_rec( $nt_key, 0 ) ) ), array( 1, array(), array( $nt_post ), $nt_plan['mentors'][ $nt_key ]['hash'], 1 ) );

echo "\n=== Fix round 1: two units, one post, and the post's own unit keeps it (item 119) ===\n";

fresh_site();
// A link corrected in Airtable: the Students row now links another report row. The post made from the old pair
// holds the Students ID; the old report row, now alone, is the post's own unit.
$re_post = WPCPM_Enrollments::insert( array( 'key' => rid( 'R', 971 ), 'user_id' => 0, 'state' => 'enrolled', 'email' => 'old.take@example.org', 'airtable' => array( 'students' => rid( 'S', 971 ), 'reports' => rid( 'R', 971 ) ) ) );
$re_rows = rows(
	array( srow( 971, array( 'Email' => 'new.take@example.org', 'Status' => 'Developer Track', 'Students Reports' => array( rid( 'R', 972 ) ) ) ) ),
	array(
		rrow( 971, array( 'Email' => 'old.take@example.org', 'Status' => 'Graduate' ) ),
		rrow( 972, array( 'Email' => 'new.take@example.org', 'Status' => 'Developer Track' ) ),
	)
);
list( $re_plan ) = planned( $re_rows, $sealer, $fp_extra );
$re_one          = WPCPM_People_Fill::apply( $re_plan );
ck( 'run 1: the unit that matches the post by its own key owns it and is filled; the one that matches by a Students ID alone waits', array( $re_one['refused'], $re_one['written'], get_post_meta( $re_post, '_wpcpm_enr_airtable', false ), get_post_meta( $re_post, '_wpcpm_enr_state', true ) ), array( array( rid( 'R', 972 ) => 'wpcpm_fill_same_post' ), 1, array( 'reports:' . rid( 'R', 971 ) ), 'graduated' ) );
$re_two = WPCPM_People_Fill::apply( $re_plan );
$re_new = WPCPM_Enrollments::find_by_key( rid( 'R', 972 ) );
ck( 'run 2: the owner dropped the stale Students row, so the waiting unit is made as a post of its own', array( $re_two['refused'], $re_two['written'], 0 !== $re_new && $re_new !== $re_post, get_post_meta( $re_new, '_wpcpm_enr_airtable', false ) ), array( array(), 1, true, array( 'students:' . rid( 'S', 971 ), 'reports:' . rid( 'R', 972 ) ) ) );

// Two units that find one post, ranked (fix round 2): the post keyed by a Students ID that later gained a report row.
// The Students row's unit matches it by the post's own key, the report row's unit by a report row: the key wins.
$eq_post = WPCPM_Enrollments::insert( array( 'key' => rid( 'S', 973 ), 'user_id' => 0, 'state' => 'graduated', 'email' => 'equal.one@example.org', 'airtable' => array( 'students' => rid( 'S', 973 ), 'reports' => rid( 'R', 973 ) ) ) );
$eq_rows = rows(
	array( srow( 973, array( 'Email' => 'equal.one@example.org', 'Status' => 'Graduate' ) ) ),
	array( rrow( 973, array( 'Email' => 'equal.two@example.org', 'Status' => 'Graduate' ) ) )
);
list( $eq_plan ) = planned( $eq_rows, $sealer, $fp_extra );
$GLOBALS['writes'] = array();
$eq_apply          = WPCPM_People_Fill::apply( $eq_plan );
ck( 'two units on one post: the match by the post\'s own key owns it and is filled; the match by a report row waits', array( $eq_apply['refused'], get_post_meta( $eq_post, '_wpcpm_enr_airtable', false ) ), array( array( rid( 'R', 973 ) => 'wpcpm_fill_same_post' ), array( 'students:' . rid( 'S', 973 ) ) ) );
$eq_two = WPCPM_People_Fill::apply( $eq_plan );
ck( 'and the next run makes the waiting unit a post of its own, nothing refused', array( $eq_two['refused'], $eq_two['written'], WPCPM_Enrollments::find_by_key( rid( 'R', 973 ) ) !== $eq_post && 0 !== WPCPM_Enrollments::find_by_key( rid( 'R', 973 ) ) ), array( array(), 1, true ) );

// The reviewer's case: a Students row alone made post P (key S); the pair R+S then filled it; in Airtable S is
// re-linked to R2, and R stays alone. R2+S matches P by its own key, R by a report row: R2+S owns P.
$rk_post = WPCPM_Enrollments::insert( array( 'key' => rid( 'S', 974 ), 'user_id' => 0, 'state' => 'enrolled', 'email' => 'ranked@example.org', 'airtable' => array( 'students' => rid( 'S', 974 ), 'reports' => rid( 'R', 974 ) ) ) );
$rk_rows = rows(
	array( srow( 974, array( 'Email' => 'ranked@example.org', 'Status' => 'Developer Track', 'Students Reports' => array( rid( 'R', 975 ) ) ) ) ),
	array(
		rrow( 974, array( 'Email' => 'ranked.old@example.org', 'Status' => 'Graduate' ) ),
		rrow( 975, array( 'Email' => 'ranked@example.org', 'Status' => 'Developer Track', 'Hours' => 4 ) ),
	)
);
list( $rk_plan ) = planned( $rk_rows, $sealer, $fp_extra );
$rk_one          = WPCPM_People_Fill::apply( $rk_plan );
ck( 'run 1: R2+S, matching by the post\'s own key, is written into P, which drops the report row R; R waits', array( $rk_one['refused'], get_post_meta( $rk_post, '_wpcpm_enr_airtable', false ), get_post_meta( $rk_post, '_wpcpm_enr_hours', true ) ), array( array( rid( 'R', 974 ) => 'wpcpm_fill_same_post' ), array( 'students:' . rid( 'S', 974 ), 'reports:' . rid( 'R', 975 ) ), '4' ) );
$rk_two = WPCPM_People_Fill::apply( $rk_plan );
$rk_new = WPCPM_Enrollments::find_by_key( rid( 'R', 974 ) );
ck( 'run 2: R is made a post of its own, nothing refused', array( $rk_two['refused'], $rk_two['written'], 0 !== $rk_new && $rk_new !== $rk_post, get_post_meta( $rk_new, '_wpcpm_enr_key', true ) ), array( array(), 1, true, rid( 'R', 974 ) ) );

echo "\n=== Fix round 1: one unit, two posts (item 119) ===\n";

$pair_rows_of = static function ( $n ) {
	return rows(
		array( srow( $n, array( 'Email' => 'two.posts.' . $n . '@example.org', 'Status' => 'Developer Track', 'Students Reports' => array( rid( 'R', $n ) ) ) ) ),
		array( rrow( $n, array( 'Email' => 'two.posts.' . $n . '@example.org', 'Status' => 'Developer Track', 'Hours' => 5 ) ) )
	);
};

// Both IDs find the same post: it is filled.
$tp_same = WPCPM_Enrollments::insert( array( 'key' => rid( 'R', 981 ), 'user_id' => 0, 'state' => 'enrolled', 'email' => 'two.posts.981@example.org', 'airtable' => array( 'students' => rid( 'S', 981 ), 'reports' => rid( 'R', 981 ) ) ) );
list( $tp_plan ) = planned( $pair_rows_of( 981 ), $sealer, $fp_extra );
ck( 'both IDs find one post: it is filled', array( WPCPM_People_Fill::apply( $tp_plan )['written'], get_post_meta( $tp_same, '_wpcpm_enr_hours', true ) ), array( 1, '5' ) );

// One ID finds a post, the other none: that post is filled.
$tp_one = WPCPM_Enrollments::insert( array( 'key' => rid( 'S', 982 ), 'user_id' => 0, 'state' => 'enrolled', 'email' => 'two.posts.982@example.org', 'airtable' => array( 'students' => rid( 'S', 982 ) ) ) );
list( $tp_plan ) = planned( $pair_rows_of( 982 ), $sealer, $fp_extra );
ck( 'one ID finds a post and the other none: that post is filled, and keeps its key', array( WPCPM_People_Fill::apply( $tp_plan )['written'], get_post_meta( $tp_one, '_wpcpm_enr_hours', true ), get_post_meta( $tp_one, '_wpcpm_enr_key', true ) ), array( 1, '5', rid( 'S', 982 ) ) );

// The report ID finds a removed post, the Students ID a live one: the live one gets the data.
$tp_gone = WPCPM_Enrollments::insert( array( 'key' => rid( 'R', 983 ), 'user_id' => 0, 'state' => 'graduated', 'email' => 'two.posts.983@example.org', 'airtable' => array( 'reports' => rid( 'R', 983 ) ) ) );
WPCPM_Enrollments::remove( rid( 'R', 983 ), 0 );
$tp_live = WPCPM_Enrollments::insert( array( 'key' => rid( 'S', 983 ), 'user_id' => 0, 'state' => 'enrolled', 'email' => 'two.posts.983@example.org', 'airtable' => array( 'students' => rid( 'S', 983 ) ) ) );
list( $tp_plan ) = planned( $pair_rows_of( 983 ), $sealer, $fp_extra );
$tp_apply        = WPCPM_People_Fill::apply( $tp_plan );
ck( 'one live post and one removed: the live one is filled, the removed one is left as it is', array( $tp_apply['written'], get_post_meta( $tp_live, '_wpcpm_enr_hours', true ), get_post_status( $tp_gone ), get_post_meta( $tp_gone, '_wpcpm_enr_hours', false ) ), array( 1, '5', 'wpcpm_removed', array() ) );

// Two live posts: the unit is refused and neither is written; the fill removes nothing by itself.
$tp_a = WPCPM_Enrollments::insert( array( 'key' => rid( 'R', 984 ), 'user_id' => 0, 'state' => 'graduated', 'email' => 'two.posts.984@example.org', 'airtable' => array( 'reports' => rid( 'R', 984 ) ) ) );
$tp_b = WPCPM_Enrollments::insert( array( 'key' => rid( 'S', 984 ), 'user_id' => 0, 'state' => 'enrolled', 'email' => 'two.posts.984@example.org', 'airtable' => array( 'students' => rid( 'S', 984 ) ) ) );
list( $tp_plan ) = planned( $pair_rows_of( 984 ), $sealer, $fp_extra );
$GLOBALS['writes'] = array();
$tp_apply          = WPCPM_People_Fill::apply( $tp_plan );
ck( 'two live posts: the unit is refused wpcpm_fill_two_posts, neither is written, neither removed', array( $tp_apply['refused'], writes_on( 'wpcpm_enrollment' ), get_post_status( $tp_a ), get_post_status( $tp_b ) ), array( array( rid( 'R', 984 ) => 'wpcpm_fill_two_posts' ), array(), 'private', 'private' ) );

echo "\n=== Fix round 1: the fill's lock is kept at each unit written (item 120) ===\n";

/** The site of the first checks, with the files stored by the tick. */
function files_site( $files_option ) {
	fresh_site();
	unset( $GLOBALS['users'][903], $GLOBALS['umeta'][903] );
	$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = $files_option;
	$GLOBALS['posts'][81] = array( 'type' => 'attachment', 'status' => 'private', 'author' => 0 );
	$GLOBALS['posts'][82] = array( 'type' => 'attachment', 'status' => 'private', 'author' => 0 );
	$GLOBALS['posts'][77] = array( 'type' => 'attachment', 'status' => 'private', 'author' => 905 );
}

files_site( $files_option );
$kept_token                 = WPCPM_Lock::take( 'wpcpm_people_fill', 120 );
$GLOBALS['on_audit_insert'] = static function () {
	WPCPM_Lock::$held['wpcpm_people_fill'] = '1999999998'; // Taken over by another process.
};
$kept = WPCPM_People_Fill::apply( $fill_plan, 0, array( 'lock' => $kept_token ) );
ck( 'a caller\'s lock taken over mid-walk: the walk stops with wpcpm_fill_running after the unit it was on, and writes nothing more', array( $kept['done'], $kept['written'], $kept['refused'], $kept['cursor']['after'] ?? null ), array( false, 1, array( 'wpcpm_people_fill' => 'wpcpm_fill_running' ), rid( 'R', 901 ) ) );
WPCPM_Lock::$held = array();

files_site( $files_option );
$GLOBALS['on_audit_insert'] = static function () {
	WPCPM_Lock::$held['wpcpm_people_fill'] = '1999999998';
};
$own_kept = WPCPM_People_Fill::apply( $fill_plan );
ck( 'its own lock taken over mid-walk: the same, and the other process\'s lock is not let go', array( $own_kept['done'], $own_kept['written'], $own_kept['refused'], WPCPM_Lock::$held['wpcpm_people_fill'] ?? '' ), array( false, 1, array( 'wpcpm_people_fill' => 'wpcpm_fill_running' ), '1999999998' ) );
WPCPM_Lock::$held = array();
$GLOBALS['on_audit_insert'] = null;

echo "\n=== Fix round 1: one map per call (item 120) ===\n";

/**
 * A plan of n report rows alone, each its own closed enrollment at its own address.
 */
function many_rows( $n ) {
	$reports = array();
	for ( $i = 1; $i <= $n; $i++ ) {
		$reports[] = rrow( 20000 + $i, array( 'Email' => 'many.' . $i . '@example.org', 'Status' => 'Graduate', 'Name' => 'Student ' . $i ) );
	}
	return rows( array(), $reports );
}

$query_counts = array();
foreach ( array( 60, 600 ) as $n ) {
	fresh_site();
	list( $many_plan ) = planned( many_rows( $n ), $sealer, $fp_extra );
	$GLOBALS['queries'] = array();
	WPCPM_People_Fill::apply( $many_plan );
	$first_all  = count( $GLOBALS['queries'] );
	$first_walk = count( array_filter( $GLOBALS['queries'], static function ( $q ) { return ! $q[1]; } ) );
	$GLOBALS['queries'] = array();
	$unchanged = WPCPM_People_Fill::apply( $many_plan );
	$query_counts[ $n ] = array( 'first' => $first_all, 'first_lookups' => $first_walk, 'unchanged' => count( $GLOBALS['queries'] ), 'unchanged_units' => $unchanged['unchanged'] );
}
printf( "     queries: 60 units %s; 600 units %s\n", json_encode( $query_counts[60] ), json_encode( $query_counts[600] ) );
ck( 'an unchanged apply makes as many queries for 600 units as for 60', array( $query_counts[600]['unchanged'], $query_counts[600]['unchanged_units'] ), array( $query_counts[60]['unchanged'], 600 ) );
ck( 'and a first apply\'s own lookups, outside the persons\' locks, do not grow with the units either', $query_counts[600]['first_lookups'], $query_counts[60]['first_lookups'] );

echo "\n=== Fix round 1: the stamp keeps the plan's own hash, and the files' digest apart (item 117) ===\n";

$late_option = $files_option;
unset( $late_option['attLAND0000000001']['stored'] );
files_site( $late_option );
WPCPM_People_Fill::apply( $fill_plan );
$e_source = enrollment_of( rid( 'R', 905 ) )['source'] ?? array();
ck( 'the stored hash of a unit with files is plan()\'s own', $e_source['hash'] ?? null, $fill_plan['enrollments'][ rid( 'R', 905 ) ]['hash'] );
ck( 'the files written are digested apart, and the file not stored yet is not among them', array( 1 === preg_match( '/^[0-9a-f]{64}$/', (string) ( $e_source['files'] ?? '' ) ), array_keys( enrollment_of( rid( 'R', 905 ) )['files'] ?? array() ) ), array( true, array( $style_col ) ) );
$late = WPCPM_People_Fill::apply( $fill_plan );
ck( 'a file that has not arrived changes nothing', array( $late['written'], $late['unchanged'] ), array( 0, 7 ) );
$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = $files_option;
$arrived = WPCPM_People_Fill::apply( $fill_plan );
ck( 'a file stored after the first write changes the digest once and is written', array( $arrived['written'], array_keys( enrollment_of( rid( 'R', 905 ) )['files'] ?? array() ), ( enrollment_of( rid( 'R', 905 ) )['source']['hash'] ?? null ) === $fill_plan['enrollments'][ rid( 'R', 905 ) ]['hash'] ), array( 1, array( $land_col, $style_col ), true ) );
ck( 'and the next apply writes nothing', WPCPM_People_Fill::apply( $fill_plan )['written'], 0 );

echo "\n=== Fix round 1: the author alone is corrected (item 16) ===\n";

wp_update_post( array( 'ID' => WPCPM_Enrollments::find_by_key( rid( 'R', 901 ) ), 'post_author' => 0 ) );
$GLOBALS['writes'] = array();
$attributed        = WPCPM_People_Fill::apply( $fill_plan );
ck( 'an author changed on the site (WordPress\'s "Attribute all content to"), hash and files equal: the author is written back', array( $attributed['written'], enrollment_of( rid( 'R', 901 ) )['user_id'] ?? null, array_values( array_map( static function ( $w ) { return $w[0]; }, array_filter( writes_on( 'wpcpm_enrollment' ), static function ( $w ) { return '_wpcpm_enr_source' !== $w[2]; } ) ) ) ), array( 1, 901, array( 'wp_update_post' ) ) );

echo "\n=== Fix round 1: the images, a removed unit, the locks ===\n";

$author_writes = array_values( array_filter( $GLOBALS['writes'], static function ( $w ) { return 'wp_update_post' === $w[0] && in_array( $w[1], array( 81, 82 ), true ); } ) );
files_site( $files_option );
WPCPM_People_Fill::apply( $fill_plan );
$author_writes = array_values( array_filter( $GLOBALS['writes'], static function ( $w ) { return 'wp_update_post' === $w[0] && in_array( $w[1], array( 81, 82 ), true ); } ) );
ck( 'the images are given their author under the person\'s lock, after the fill wrote the enrollment', array( count( $author_writes ), array_values( array_unique( array_map( static function ( $w ) { return in_array( 'wpcpm_person_905', $w[3], true ); }, $author_writes ) ) ), WPCPM_Enrollments::find_by_key( rid( 'R', 905 ) ) > 0 && max( array_keys( array_filter( $GLOBALS['writes'], static function ( $w ) { return WPCPM_Enrollments::find_by_key( rid( 'R', 905 ) ) === $w[1] && '_wpcpm_enr_source' === $w[2]; } ) ) ) < min( array_keys( array_filter( $GLOBALS['writes'], static function ( $w ) { return 'wp_update_post' === $w[0] && 82 === $w[1]; } ) ) ) ), array( 2, array( true ), true ) );

// A fill refused: the images keep no author.
files_site( $files_option );
WPCPM_Enrollments::insert( array( 'key' => 'enrSITE000000S905', 'user_id' => 905, 'state' => 'enrolled', 'email' => 'fill.five@example.org' ) );
$refused_images = WPCPM_People_Fill::apply( $fill_plan );
ck( 'a fill refused gives no image an author', array( $refused_images['refused'][ rid( 'R', 905 ) ] ?? '', $GLOBALS['posts'][81]['author'], $GLOBALS['posts'][82]['author'] ), array( 'wpcpm_enr_current', 0, 0 ) );

// A removed unit: counted apart, not even a lock.
files_site( $files_option );
WPCPM_People_Fill::apply( $fill_plan );
WPCPM_Enrollments::remove( rid( 'R', 903 ), 0 );
WPCPM_Lock::$takes = array();
$removed_apply     = WPCPM_People_Fill::apply( $fill_plan );
ck( 'a removed unit is counted removed, not unchanged, and costs no lock', array( $removed_apply['removed'] ?? null, $removed_apply['unchanged'], person_takes() ), array( 1, 6, array() ) );

// An enrollment erased on the site: its base row still holds the person and has changed, yet the fill passes over it
// under the person's lock, counts it unchanged, and writes nothing of it back.
files_site( $files_option );
WPCPM_People_Fill::apply( $fill_plan );
$erased_post = WPCPM_Enrollments::find_by_key( rid( 'R', 901 ) );
// The store erases only under an erasure's mark, which the privacy tools read, and this part of the suite runs
// without them: the enrollment is erased by what the store's erase writes under its lock (`erase_locked()`).
$erased_by   = new ReflectionMethod( 'WPCPM_Enrollments', 'erase_locked' );
if ( PHP_VERSION_ID < 80100 ) {
	$erased_by->setAccessible( true );
}
$erased_said = $erased_by->invoke( null, WPCPM_Enrollments::get( $erased_post ), 0 );
$erased_rows = $fill_rows;
$erased_rows['reports'][ rid( 'R', 901 ) ]['fields']['Hours'] = 18;
list( $erased_plan ) = planned( $erased_rows, $sealer, $fp_extra );
$erased_meta       = $GLOBALS['rows'][ $erased_post ];
$GLOBALS['writes'] = array();
WPCPM_Lock::$takes = array();
$erased_apply      = WPCPM_People_Fill::apply( $erased_plan );
ck( 'an enrollment erased on the site, its base row changed and still holding the person: passed over under the person\'s lock, counted unchanged, nothing of it written back',
	array( is_array( $erased_said ), $erased_apply['written'], $erased_apply['unchanged'], $erased_apply['removed'], $erased_apply['refused'], person_takes(), $GLOBALS['rows'][ $erased_post ] === $erased_meta, enrollment_of( rid( 'R', 901 ) )['name'] ?? null ),
	array( true, 0, 7, 0, array(), array( 'wpcpm_person_901' ), true, 'Erased' ) );

// The lock order when the post's account comes first: the account is gone from the plan, the address remains.
files_site( $files_option );
WPCPM_People_Fill::apply( $fill_plan );
$lost_rows = $fill_rows;
$lost      = $GLOBALS['umeta'][901];
unset( $GLOBALS['umeta'][901][ $fill_stamp ] );
$GLOBALS['users'][901]['email'] = 'someone.else@example.org';
list( $lost_plan ) = planned( $lost_rows, $sealer, $fp_extra );
WPCPM_Lock::$takes = array();
$lost_apply        = WPCPM_People_Fill::apply( $lost_plan );
ck( 'an enrollment whose account the plan no longer finds: the address\'s lock first, then the account\'s', array( $lost_apply['written'], person_takes(), enrollment_of( rid( 'R', 901 ) )['user_id'] ?? null ), array( 1, array( WPCPM_Enrollments::lock_name( 0, 'fill.one@example.org' ), 'wpcpm_person_901' ), 0 ) );
$GLOBALS['umeta'][901]          = $lost;
$GLOBALS['users'][901]['email'] = 'fill.one@example.org';

// Two locks, one held elsewhere: both let go, the unit left for the next run.
files_site( $files_option );
WPCPM_People_Fill::apply( $fill_plan );
account( 903, 'fill.three@example.org', array( 'wpcpm_student' ) );
list( $found_again ) = planned( $fill_rows, $sealer, $fp_extra );
$other = WPCPM_Lock::take( 'wpcpm_person_903', 30 );
$both  = WPCPM_People_Fill::apply( $found_again );
ck( 'two locks, the account\'s held elsewhere: the unit is refused wpcpm_person_locked, the address\'s lock let go, nothing written', array( $both['refused'], array_keys( WPCPM_Lock::$held ), enrollment_of( rid( 'R', 903 ) )['user_id'] ?? null ), array( array( rid( 'R', 903 ) => 'wpcpm_person_locked' ), array( 'wpcpm_person_903' ), 0 ) );
WPCPM_Lock::release( 'wpcpm_person_903', $other );
ck( 'and the next run writes it', array( WPCPM_People_Fill::apply( $found_again )['written'], enrollment_of( rid( 'R', 903 ) )['user_id'] ?? null ), array( 1, 903 ) );
unset( $GLOBALS['users'][903], $GLOBALS['umeta'][903] );

// The mentor path of remove() takes the fill's lock.
$busy_token = WPCPM_Lock::take( 'wpcpm_people_fill', 120 );
$busy_mrec  = WPCPM_People_Fill::remove( rid( 'M', 911 ), 0 );
ck( 'remove() of a mentor record while a fill runs is refused wpcpm_fill_running, and the record stays', array( is_wp_error( $busy_mrec ) ? $busy_mrec->get_error_code() : $busy_mrec, get_post_status( WPCPM_Mentor_Records::find_by_key( rid( 'M', 911 ) ) ) ), array( 'wpcpm_fill_running', 'private' ) );
WPCPM_Lock::release( 'wpcpm_people_fill', $busy_token );
ck( 'and taken once the fill is over, its lock let go', array( WPCPM_People_Fill::remove( rid( 'M', 911 ), 0 ), WPCPM_Lock::$held ), array( true, array() ) );

echo "\n=== Fix round 2: the list's lock, the empty digest, one digest in two classes ===\n";

// The fill's lock taken over while every unit is unchanged: the list is not written, and the next call writes it.
files_site( $files_option );
WPCPM_People_Fill::apply( $fill_plan );
unset( $GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] );
$list_token              = WPCPM_Lock::take( 'wpcpm_people_fill', 120 );
$GLOBALS['on_get_posts'] = static function () {
	WPCPM_Lock::$held['wpcpm_people_fill'] = '1999999997';
};
$list_lost = WPCPM_People_Fill::apply( $fill_plan, 0, array( 'lock' => $list_token ) );
$GLOBALS['on_get_posts'] = null;
ck( 'every unit unchanged and the lock lost before the list: wpcpm_fill_running, no list written, not done', array( $list_lost['done'], $list_lost['refused'], isset( $GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] ), $list_lost['unchanged'] ), array( false, array( 'wpcpm_people_fill' => 'wpcpm_fill_running' ), false, 7 ) );
WPCPM_Lock::$held = array();
$list_next        = WPCPM_People_Fill::apply( $fill_plan, 0, array_diff_key( $list_lost['cursor'], array( 'lock' => true ) ) );
ck( 'the next call, from that cursor, writes the list and is done', array( $list_next['done'], isset( $GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] ), $list_next['written'] + $list_next['unchanged'] ), array( true, true, 0 ) );

// A unit first written with no files at all; a file then stored: the next apply writes it.
fresh_site();
$no_files_option = array( 'attLONE0000000001' => array( 'row' => rid( 'R', 991 ), 'column' => $land_col ) );
$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = $no_files_option;
$GLOBALS['posts'][83] = array( 'type' => 'attachment', 'status' => 'private', 'author' => 0 );
$lone_rows = rows( array(), array( rrow( 991, array( 'Email' => 'no.files@example.org', 'Status' => 'Graduate', $land_col => array( array( 'id' => 'attLONE0000000001', 'url' => 'https://example.org/file/lone' ) ) ) ) ) );
list( $lone_plan ) = planned( $lone_rows, $sealer, $fp_extra );
WPCPM_People_Fill::apply( $lone_plan );
ck( 'a unit written with no files: its digest is empty', array( enrollment_of( rid( 'R', 991 ) )['files'] ?? null, enrollment_of( rid( 'R', 991 ) )['source']['files'] ?? null ), array( array(), '' ) );
$GLOBALS['opts'][ WPCPM_People_Files::OPT ]['attLONE0000000001']['stored'] = array( 'airtable' => 'attLONE0000000001', 'attachment' => 83, 'name' => 'lone.png' );
$lone_now = WPCPM_People_Fill::apply( $lone_plan );
ck( 'its file stored later: the next apply writes it, and the digest is no longer empty', array( $lone_now['written'], array_keys( enrollment_of( rid( 'R', 991 ) )['files'] ?? array() ), '' !== ( enrollment_of( rid( 'R', 991 ) )['source']['files'] ?? '' ) ), array( 1, array( $land_col ), true ) );

// The two classes' digests answer alike, so neither can drift and rewrite every unit with files at every run.
$fill_digest = new ReflectionMethod( 'WPCPM_People_Fill', 'files_digest' );
$enr_digest  = new ReflectionMethod( 'WPCPM_Enrollments', 'files_digest' );
if ( PHP_VERSION_ID < 80100 ) {
	$fill_digest->setAccessible( true );
	$enr_digest->setAccessible( true );
}
$digest_cases = array(
	'none'    => array(),
	'one'     => array( $land_col => array( array( 'airtable' => 'attA', 'attachment' => 5, 'name' => 'a.png' ) ) ),
	'several' => array( $land_col => array( array( 'airtable' => 'attA', 'attachment' => 5, 'name' => 'a.png' ), array( 'airtable' => 'attB', 'attachment' => 6, 'name' => 'b.png' ) ), $style_col => array( array( 'airtable' => '', 'attachment' => 77, 'name' => 'own.png' ) ) ),
	'nested'  => array( $land_col => array( array( 'airtable' => 'attC', 'path' => 'private/c.pdf', 'sha256' => str_repeat( 'a', 64 ), 'size' => 12, 'name' => 'c.pdf', 'extra' => array( 'deep' => array( 1, '1' ) ) ) ) ),
);
ck( 'the fill\'s digest and the record\'s answer the same: no files, one, several, nested', array_map( static function ( $files ) use ( $fill_digest, $enr_digest ) { return $fill_digest->invoke( null, $files ) === $enr_digest->invoke( null, $files ); }, $digest_cases ), array( 'none' => true, 'one' => true, 'several' => true, 'nested' => true ) );
ck( 'and they tell the cases apart, none being empty', array( $fill_digest->invoke( null, $digest_cases['none'] ), count( array_unique( array_map( static function ( $files ) use ( $fill_digest ) { return $fill_digest->invoke( null, $files ); }, $digest_cases ) ) ) ), array( '', 4 ) );

echo "\n=== Nothing leaves the site, and no account changes ===\n";

ck( 'no email, no request, no account made or changed, no role changed, across every apply and remove of this section', array_values( array_intersect( array_keys( $GLOBALS['all_calls'] ), array( 'wp_mail', 'wp_remote_get', 'wp_remote_post', 'wp_remote_request', 'wp_insert_user', 'wp_update_user', 'set_role', 'add_role', 'remove_role', 'update_user_meta' ) ) ), array() );
ck( 'no account\'s meta was written', $GLOBALS['umeta'][905][ WPCPM_Student_Report_Form::META_IMAGES ], $images_before );
ck( 'the first apply asked nothing of Airtable or the mail', array_values( array_intersect( $first_calls, array( 'wp_mail', 'wp_remote_get', 'wp_remote_post', 'wp_remote_request', 'wp_insert_user', 'wp_update_user', 'set_role' ) ) ), array() );

/* ---- the runs, read ------------------------------------------------------ */

echo "\n=== The runs ===\n";

$opt = $f::OPT_RUNS;

unset( $GLOBALS['opts'][ $opt ] );
ck( 'no option: no runs, and no complete fill', array( $f::runs(), $f::last_complete(), $f::last_complete( 'students' ) ), array( array(), 0, 0 ) );

$run = static function ( $started, $groups, $complete, $extra = array() ) {
	return array_merge(
		array(
			'started'   => $started,
			'finished'  => $started + 60,
			'groups'    => $groups,
			'complete'  => $complete,
			'short'     => $complete ? array() : array( 'reports' ),
			'written'   => 3,
			'unchanged' => 7,
			'error'     => '',
			'skipped'   => false,
		),
		$extra
	);
};

$GLOBALS['opts'][ $opt ] = array( $run( 1000, array( 'students' ), true ) );
ck( 'one complete students run: it is the one run', $f::runs(), array( $run( 1000, array( 'students' ), true ) ) );
ck( 'and the last complete students fill, with none of the mentors and so none of both', array( $f::last_complete( 'students' ), $f::last_complete( 'mentors' ), $f::last_complete() ), array( 1060, 0, 0 ) );

$GLOBALS['opts'][ $opt ] = array( $run( 1000, array( 'students' ), true ), $run( 2000, array( 'students' ), false ), $run( 1500, array( 'mentors' ), true ) );
ck( 'a newer incomplete run after a complete one: runs newest first', array_column( $f::runs(), 'started' ), array( 2000, 1500, 1000 ) );
ck( 'and the last complete fill is still the complete one\'s; of both groups the older of the two', array( $f::last_complete( 'students' ), $f::last_complete( 'mentors' ), $f::last_complete() ), array( 1060, 1560, 1060 ) );

$GLOBALS['opts'][ $opt ] = array( $run( 3000, array( 'students', 'mentors' ), true, array( 'skipped' => true ) ) );
ck( 'a skipped run is no complete fill', $f::last_complete( 'students' ), 0 );

foreach ( array( 'garbage', 42, array( 'garbage', 7, null ), array( array( 'started' => 'soon' ) ) ) as $garbage ) {
	$GLOBALS['opts'][ $opt ] = $garbage;
	ck( 'a malformed option reads as no runs yet: ' . json_encode( $garbage ), array( $f::runs(), $f::last_complete() ), array( array(), 0 ) );
}
unset( $GLOBALS['opts'][ $opt ] );

/* ---- A15b: the fill between ticks ------------------------------------------ */

/** A method of the fill called by name, or 'missing' while it is not there yet, so a check fails and nothing is fatal. */
function fill_call( $method, ...$args ) {
	return method_exists( 'WPCPM_People_Fill', $method ) ? call_user_func_array( array( 'WPCPM_People_Fill', $method ), $args ) : 'missing';
}

/** A private method of the fill, called through reflection, or 'missing'. */
function fill_private( $method, ...$args ) {
	if ( ! method_exists( 'WPCPM_People_Fill', $method ) ) {
		return 'missing';
	}
	$m = new ReflectionMethod( 'WPCPM_People_Fill', $method );
	// Needed on PHP 7.4, which this plugin still supports; a no-op since 8.1.
	if ( PHP_VERSION_ID < 80100 ) {
		$m->setAccessible( true );
	}
	return $m->invokeArgs( null, $args );
}

/** A constant of the fill, or 'missing'. */
function fill_const( $name ) {
	return defined( 'WPCPM_People_Fill::' . $name ) ? constant( 'WPCPM_People_Fill::' . $name ) : 'missing';
}

/** The staging options' names, sorted. */
function stage_names() {
	$names = array_values( array_filter( array_map( 'strval', array_keys( $GLOBALS['opts'] ) ), static function ( $k ) { return 0 === strpos( $k, 'wpcpm_people_stage_' ); } ) );
	sort( $names, SORT_STRING );
	return $names;
}

/**
 * The options table, stood in for the one read the staging makes of it: the names under a prefix, by a LIKE
 * whose wildcards are escaped as `esc_like()` escapes them.
 */
class Stand_In_Wpdb {
	public $options = 'wp_options';
	public function esc_like( $text ) { return addcslashes( (string) $text, '_%\\' ); }
	public function prepare( $query, ...$args ) { return array( (string) $query, $args ); }
	public function get_col( $prepared ) {
		$like = isset( $prepared[1][0] ) ? (string) $prepared[1][0] : '';
		$GLOBALS['like_reads'][] = $like;
		if ( '%' !== substr( $like, -1 ) || false === strpos( $prepared[0], 'option_name LIKE %s' ) ) {
			return array();
		}
		$prefix = preg_replace( '/\\\\(.)/', '$1', substr( $like, 0, -1 ) );
		// As the options table's collation compares a LIKE: without regard to case.
		return array_values( array_filter( array_map( 'strval', array_keys( $GLOBALS['opts'] ) ), static function ( $n ) use ( $prefix ) { return 0 === strncasecmp( $n, $prefix, strlen( $prefix ) ); } ) );
	}
}
$GLOBALS['wpdb'] = new Stand_In_Wpdb();

// The report of differences (stream B) is not loaded and no suite stands it in; a lookup of it is logged in the
// order of the option writes, so the run row is seen stored before the report is asked for.
spl_autoload_register(
	static function ( $class ) {
		if ( 'WPCPM_People_Parity' === $class ) {
			$GLOBALS['opt_log'][] = array( 'class_exists', $class );
		}
	}
);

echo "\n=== A15b: the plan and the read pages staged between ticks, per group ===\n";

foreach ( stage_names() as $name ) {
	unset( $GLOBALS['opts'][ $name ] );
}

$big = array(
	'read'        => 1764000000,
	'groups'      => array( 'students' ),
	'enrollments' => array(),
	'mentors'     => array(),
	'problems'    => array( array( 'case' => 'no_address', 'blocks' => true, 'who' => '', 'records' => array( rid( 'S', 7001 ) ), 'note' => 'A note.', 'group' => 'students' ) ),
	'gone'        => array( rid( 'R', 7999 ) ),
	'counts'      => array( 'students_rows' => 250, 'by_state' => array( 'enrolled' => 250 ) ),
);
for ( $i = 250; $i >= 1; $i-- ) { // Not in key order: a chunk keeps the plan's own order.
	$key = rid( 'R', 7000 + $i );
	$big['enrollments'][ $key ] = array(
		'fields'  => array( 'key' => $key, 'user_id' => 0 === $i % 3 ? 7000 + $i : 0, 'email' => 'staged.' . $i . '@example.org', 'state' => 'enrolled', 'current' => '1', 'hours' => (string) $i, 'airtable' => array( 'students' => rid( 'S', 7000 + $i ), 'reports' => $key, 'feedback' => '' ) ),
		'hash'    => hash( 'sha256', 'staged ' . $i ),
		'user_id' => 0 === $i % 3 ? 7000 + $i : 0,
	);
	if ( 0 === $i % 50 ) {
		$big['enrollments'][ $key ]['held'] = true;
	}
	if ( 0 === $i % 70 ) {
		$big['enrollments'][ $key ]['files'] = array( $land_col => array( sprintf( 'attLAND%010d', $i ) ) );
	}
}
$mplan = array(
	'read'        => 1764000100,
	'groups'      => array( 'mentors' ),
	'enrollments' => array(),
	'mentors'     => array( rid( 'M', 7101 ) => array( 'fields' => array( 'key' => rid( 'M', 7101 ), 'user_id' => 0, 'state' => 'active', 'email' => 'staged.mentor@example.org' ), 'hash' => hash( 'sha256', 'mentor' ), 'user_id' => 0 ) ),
	'problems'    => array(),
	'gone'        => array(),
	'counts'      => array( 'mentors_rows' => 1 ),
);

$GLOBALS['opt_log'] = array();
ck( 'stage_plan(): a plan of 250 enrollments is staged', fill_call( 'stage_plan', 'students', $big ), true );
ck( 'in three chunks and its head, under the group\'s own names', stage_names(), array( 'wpcpm_people_stage_plan_students_0', 'wpcpm_people_stage_plan_students_1', 'wpcpm_people_stage_plan_students_2', 'wpcpm_people_stage_plan_students_3' ) );
ck( 'PLAN_CHUNK enrollments in each chunk, the plan\'s order kept', array( count( $GLOBALS['opts']['wpcpm_people_stage_plan_students_1'] ?? array() ), count( $GLOBALS['opts']['wpcpm_people_stage_plan_students_2'] ?? array() ), count( $GLOBALS['opts']['wpcpm_people_stage_plan_students_3'] ?? array() ), array_key_first( $GLOBALS['opts']['wpcpm_people_stage_plan_students_1'] ?? array( 'none' => 1 ) ) ), array( 100, 100, 50, rid( 'R', 7250 ) ) );
ck( 'the head is a chunk of its own: the chunks\' count and the plan with no enrollment in it', array( $GLOBALS['opts']['wpcpm_people_stage_plan_students_0']['chunks'] ?? null, array_keys( $GLOBALS['opts']['wpcpm_people_stage_plan_students_0']['plan'] ?? array() ), $GLOBALS['opts']['wpcpm_people_stage_plan_students_0']['plan']['enrollments'] ?? null ), array( 3, array( 'read', 'groups', 'enrollments', 'mentors', 'problems', 'gone', 'counts' ), array() ) );
ck( 'the head is deleted before any chunk is written, and written last, once every chunk was saved', array( $GLOBALS['opt_log'][0] ?? null, end( $GLOBALS['opt_log'] ) ), array( array( 'delete', 'wpcpm_people_stage_plan_students_0' ), array( 'update', 'wpcpm_people_stage_plan_students_0' ) ) );
ck( 'staged_plan() reads it back chunk by chunk, equal to the plan staged', fill_call( 'staged_plan', 'students' ), $big );

// Fix round 2: a staged plan is whole or absent.
$big2 = $big;
foreach ( $big2['enrollments'] as $key => $unit ) {
	$big2['enrollments'][ $key ]['hash'] = hash( 'sha256', 'newer ' . $key );
}
$GLOBALS['throw_on_option'] = 'wpcpm_people_stage_plan_students_2';
$threw = false;
try {
	fill_call( 'stage_plan', 'students', $big2 );
} catch ( RuntimeException $e ) {
	$threw = true;
}
unset( $GLOBALS['throw_on_option'] );
ck( 'a request that dies after chunk 1 of a newer plan, over an older one staged: no plan, never the new chunk and the old ones read as one', array( $threw, array_key_exists( 'wpcpm_people_stage_plan_students_0', $GLOBALS['opts'] ), fill_call( 'staged_plan', 'students' ) ), array( true, false, array() ) );
ck( 'staged again, it is whole', array( fill_call( 'stage_plan', 'students', $big ), fill_call( 'staged_plan', 'students' ) === $big ), array( true, true ) );
$GLOBALS['refuse_option'] = 'wpcpm_people_stage_plan_students_2';
ck( 'a chunk the database refuses: false, no head, no plan', array( fill_call( 'stage_plan', 'students', $big2 ), array_key_exists( 'wpcpm_people_stage_plan_students_0', $GLOBALS['opts'] ), fill_call( 'staged_plan', 'students' ) ), array( false, false, array() ) );
unset( $GLOBALS['refuse_option'] );
ck( 'staged again, it is whole', array( fill_call( 'stage_plan', 'students', $big ), fill_call( 'staged_plan', 'students' ) === $big ), array( true, true ) );
$GLOBALS['opt_log'] = array();
ck( 'an empty plan: false, and nothing is written or deleted', array( fill_call( 'stage_plan', 'students', array() ), $GLOBALS['opt_log'], fill_call( 'staged_plan', 'students' ) === $big ), array( false, array(), true ) );

ck( 'the mentors\' plan is staged apart, its head alone', array( fill_call( 'stage_plan', 'mentors', $mplan ), array_values( array_filter( stage_names(), static function ( $n ) { return false !== strpos( $n, 'mentors' ); } ) ), fill_call( 'staged_plan', 'mentors' ) ), array( true, array( 'wpcpm_people_stage_plan_mentors_0' ), $mplan ) );

ck( 'stage(): each page of a table is stored', array( fill_call( 'stage', 'students', 2, array( srow( 7202, array( 'Email' => 'page.two@example.org' ) ) ) ), fill_call( 'stage', 'students', 10, array( srow( 7210, array( 'Email' => 'page.ten@example.org' ) ) ) ), fill_call( 'stage', 'students', 1, array( srow( 7201, array( 'Email' => 'page.one@example.org' ) ), srow( 7211, array( 'Email' => 'page.one.b@example.org' ) ) ) ), fill_call( 'stage', 'reports', 1, array( rrow( 7201, array( 'Email' => 'page.one@example.org' ) ) ) ), fill_call( 'stage', 'mentors', 1, array( mrow( 7101, array( 'Email' => 'staged.mentor@example.org' ) ) ) ) ), array( true, true, true, true, true ) );
ck( 'staged(): every page of the table, record ID => row, in page order (10 after 2)', array_keys( (array) fill_call( 'staged', 'students' ) ), array( rid( 'S', 7201 ), rid( 'S', 7211 ), rid( 'S', 7202 ), rid( 'S', 7210 ) ) );
ck( 'and the rows as staged; a table with no page staged is empty', array( ( fill_call( 'staged', 'students' ) )[ rid( 'S', 7202 ) ] ?? null, fill_call( 'staged', 'feedback' ) ), array( srow( 7202, array( 'Email' => 'page.two@example.org' ) ), array() ) );
ck( 'every staging option is stored with autoload off', array_values( array_unique( array_map( static function ( $n ) { return $GLOBALS['autoload'][ $n ] ?? 'unset'; }, stage_names() ) ) ), array( false ) );

$GLOBALS['core_update_option'] = true;
ck( 'update_option() answers false for an unchanged value: that is no failure, for a plan or a page', array( fill_call( 'stage_plan', 'students', $big ), fill_call( 'stage', 'students', 2, array( srow( 7202, array( 'Email' => 'page.two@example.org' ) ) ) ) ), array( true, true ) );
$GLOBALS['core_update_option'] = false;

ck( 'an unknown table or group is refused, and an unstaged group reads as no plan', array( fill_call( 'stage', 'lessons', 1, array() ), fill_call( 'stage_plan', 'nobody', $mplan ), fill_call( 'staged_plan', 'nobody' ) ), array( false, false, array() ) );
$kept_chunk = $GLOBALS['opts']['wpcpm_people_stage_plan_students_2'] ?? null;
unset( $GLOBALS['opts']['wpcpm_people_stage_plan_students_2'] );
ck( 'a chunk missing: no plan at all, never a part of one', fill_call( 'staged_plan', 'students' ), array() );
$GLOBALS['opts']['wpcpm_people_stage_plan_students_2'] = $kept_chunk;

$GLOBALS['opts']['wpcpm_people_files_kept'] = 'another option';
fill_call( 'clear_stage', 'students' );
ck( 'clear_stage( \'students\' ) leaves the mentors\' staging whole', array( stage_names(), fill_call( 'staged_plan', 'mentors' ), array_keys( (array) fill_call( 'staged', 'mentors' ) ) ), array( array( 'wpcpm_people_stage_mentors_1', 'wpcpm_people_stage_plan_mentors_0' ), $mplan, array( rid( 'M', 7101 ) ) ) );
fill_call( 'stage_plan', 'students', $big );
fill_call( 'clear_stage', 'mentors' );
ck( 'clear_stage( \'mentors\' ) leaves the students\' staging whole', array( stage_names(), fill_call( 'staged_plan', 'students' ) === $big ), array( array( 'wpcpm_people_stage_plan_students_0', 'wpcpm_people_stage_plan_students_1', 'wpcpm_people_stage_plan_students_2', 'wpcpm_people_stage_plan_students_3' ), true ) );
fill_call( 'stage', 'feedback', 3, array() );
fill_call( 'clear_stage' );
ck( 'clear_stage() leaves no option starting wpcpm_people_stage_, and touches no other', array( stage_names(), $GLOBALS['opts']['wpcpm_people_files_kept'] ?? null ), array( array(), 'another option' ) );
unset( $GLOBALS['opts']['wpcpm_people_files_kept'] );

// Fix round 2: the pattern is anchored at both ends, and the names are filtered by the prefix after the LIKE, which
// the options table compares without regard to case.
$look_alikes = array( 'wpcpm_people_stage_students_1_old', 'wpcpm_people_stage_plan_students_x', 'wpcpm_people_stage_plan_mentors_wpcpm_people_stage_students_1', 'WPCPM_PEOPLE_STAGE_students_1' );
fill_call( 'stage', 'students', 1, array( srow( 7201, array( 'Email' => 'page.one@example.org' ) ) ) );
foreach ( $look_alikes as $name ) {
	$GLOBALS['opts'][ $name ] = 'a look-alike';
}
fill_call( 'clear_stage', 'students' );
ck( 'clear_stage( \'students\' ) deletes its page and no look-alike name', array( array_key_exists( 'wpcpm_people_stage_students_1', $GLOBALS['opts'] ), array_values( array_filter( $look_alikes, static function ( $n ) { return array_key_exists( $n, $GLOBALS['opts'] ); } ) ) ), array( false, $look_alikes ) );
fill_call( 'clear_stage' );
ck( 'clear_stage() deletes what starts with the prefix, never a name the LIKE matched only without regard to case', array_values( array_filter( $look_alikes, static function ( $n ) { return array_key_exists( $n, $GLOBALS['opts'] ); } ) ), array( 'WPCPM_PEOPLE_STAGE_students_1' ) );
unset( $GLOBALS['opts']['WPCPM_PEOPLE_STAGE_students_1'] );

echo "\n=== A15b: complete(), the count guard ===\n";

$whole = static function ( $rows, $extra = array() ) {
	return array_merge( array( 'rows' => $rows, 'pages' => (int) ceil( $rows / 100 ), 'failed' => false, 'ended' => true ), $extra );
};
$held_ctx = array( 'record' => array( 'held' => array( 'students' => 1000, 'reports' => 1000, 'feedback' => 0, 'mentors' => 40 ) ) );
$short_of = static function ( $answer ) {
	return $answer instanceof WP_Error ? array( $answer->get_error_code(), $answer->get_error_data(), $answer->get_error_message() ) : $answer;
};

// A read of the students group names its three tables (fix round 2: a table of a named group not named is short).
$students_read = static function ( array $extra = array() ) use ( $whole ) {
	return array_merge( array( 'students' => $whole( 1000 ), 'reports' => $whole( 1000 ), 'feedback' => $whole( 30 ) ), $extra );
};
ck( 'a whole read is complete', fill_call( 'complete', $students_read( array( 'mentors' => $whole( 40 ) ) ), $held_ctx ), true );
ck( 'a failed page: incomplete, naming the table', $short_of( fill_call( 'complete', $students_read( array( 'reports' => $whole( 1000, array( 'failed' => true ) ) ) ), $held_ctx ) ), array( 'wpcpm_fill_incomplete', array( 'short' => array( 'reports' ) ), 'The fill read Students Reports short, so nothing was written and nothing was marked gone. The next fill reads it again.' ) );
ck( 'a missing ended: incomplete', $short_of( fill_call( 'complete', $students_read( array( 'students' => array( 'rows' => 1000, 'pages' => 10, 'failed' => false ) ) ), $held_ctx ) ), array( 'wpcpm_fill_incomplete', array( 'short' => array( 'students' ) ), 'The fill read Students short, so nothing was written and nothing was marked gone. The next fill reads it again.' ) );
ck( 'ended false (the last page still gave an offset): incomplete', $short_of( fill_call( 'complete', array( 'mentors' => $whole( 40, array( 'ended' => false ) ) ), $held_ctx ) )[1] ?? null, array( 'short' => array( 'mentors' ) ) );
ck( 'ended given as 1 or as \'true\' is short: only true ends a read', array( $short_of( fill_call( 'complete', array( 'mentors' => $whole( 40, array( 'ended' => 1 ) ) ), $held_ctx ) )[1] ?? null, $short_of( fill_call( 'complete', array( 'mentors' => $whole( 40, array( 'ended' => 'true' ) ) ), $held_ctx ) )[1] ?? null ), array( array( 'short' => array( 'mentors' ) ), array( 'short' => array( 'mentors' ) ) ) );
ck( '400 of 1,000: incomplete', $short_of( fill_call( 'complete', $students_read( array( 'reports' => $whole( 400 ) ) ), $held_ctx ) )[1] ?? null, array( 'short' => array( 'reports' ) ) );
ck( '499 of 1,000: incomplete', $short_of( fill_call( 'complete', $students_read( array( 'reports' => $whole( 499 ) ) ), $held_ctx ) )[1] ?? null, array( 'short' => array( 'reports' ) ) );
ck( '500 of 1,000: complete', fill_call( 'complete', $students_read( array( 'reports' => $whole( 500 ) ) ), $held_ctx ), true );
ck( 'a first fill (0 held) is complete, even of no rows', array( fill_call( 'complete', array( 'students' => $whole( 3 ), 'reports' => $whole( 3 ), 'feedback' => $whole( 0 ) ), array( 'record' => array( 'held' => array( 'students' => 0, 'reports' => 0, 'feedback' => 0, 'mentors' => 0 ) ) ) ), fill_call( 'complete', $students_read( array( 'feedback' => $whole( 0 ) ) ), $held_ctx ), fill_call( 'complete', array( 'students' => $whole( 2 ), 'reports' => $whole( 2 ), 'feedback' => $whole( 0 ) ), array() ) ), array( true, true, true ) );
ck( 'two tables short: both named, in the tables\' order, joined by ", "', $short_of( fill_call( 'complete', $students_read( array( 'mentors' => $whole( 10 ), 'students' => $whole( 1000, array( 'failed' => true ) ) ) ), $held_ctx ) ), array( 'wpcpm_fill_incomplete', array( 'short' => array( 'students', 'mentors' ) ), 'The fill read Students, Mentors short, so nothing was written and nothing was marked gone. The next fill reads it again.' ) );
ck( 'a mentors-only read judges Mentors alone', fill_call( 'complete', array( 'mentors' => $whole( 40 ) ), $held_ctx ), true );
ck( 'an empty $reads: every table is short', $short_of( fill_call( 'complete', array(), $held_ctx ) ), array( 'wpcpm_fill_incomplete', array( 'short' => array( 'students', 'reports', 'feedback', 'mentors' ) ), 'The fill read Students, Students Reports, Feedback, Mentors short, so nothing was written and nothing was marked gone. The next fill reads it again.' ) );
ck( 'Students and Feedback named, Students Reports not: Students Reports is short', $short_of( fill_call( 'complete', array( 'students' => $whole( 1000 ), 'feedback' => $whole( 30 ) ), $held_ctx ) )[1] ?? null, array( 'short' => array( 'reports' ) ) );

echo "\n=== A15b: the record's part of context() ===\n";

fresh_site();
$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();
account( 961, 'gone.one@example.org', array( 'wpcpm_student' ), array( $fill_stamp => rid( 'R', 961 ) ) );
account( 971, 'gone.mentor@example.org', array( 'wpcpm_mentor' ), array( $m_stamp => rid( 'M', 971 ) ) );
// Fix round 1: an account stamped with a report row's ID, whose row is then erased in Airtable.
account( 968, 'gone.eight@example.org', array( 'wpcpm_student' ), array( $fill_stamp => rid( 'R', 968 ) ) );

$g_s961 = srow( 961, array( 'Email' => 'gone.one@example.org', 'Status' => 'Developer Track', 'Full Name' => 'Student G1', 'Students Reports' => array( rid( 'R', 961 ) ) ) );
$g_r961 = rrow( 961, array( 'Email' => 'gone.one@example.org', 'Status' => 'Developer Track', 'Name' => 'Student G1', 'Hours' => 4 ) );
$g_f961 = array( 'id' => rid( 'F', 961 ), 'createdTime' => '2026-02-01T10:00:00.000Z', 'fields' => array( 'Email' => 'gone.one@example.org', 'Course' => 'Developer Track', 'F1- Overall experience so far' => 4 ) );
$g_m971 = mrow( 971, array( 'Full Name' => 'Mentor G1', 'Email' => 'gone.mentor@example.org', 'Status' => 'Active' ) );

$gone_first = rows(
	array( $g_s961 ),
	array(
		$g_r961,
		rrow( 962, array( 'Email' => 'gone.two@example.org', 'Status' => 'Designer Track', 'Name' => 'Student G2' ) ),
		rrow( 963, array( 'Email' => 'gone.three@example.org', 'Status' => 'Graduate', 'Name' => 'Student G3', 'Graduation date' => '2026-05-02' ) ),
		rrow( 964, array( 'Email' => 'gone.four@example.org', 'Status' => 'Developer Track', 'Name' => 'Student G4' ) ),
		rrow( 965, array( 'Email' => 'gone.five@example.org', 'Status' => 'Designer Track', 'Name' => 'Student G5' ) ),
		rrow( 966, array( 'Email' => 'gone.six@example.org', 'Status' => 'Developer Track', 'Name' => 'Student G6' ) ),
		rrow( 968, array( 'Email' => 'gone.eight@example.org', 'Status' => 'Designer Track', 'Name' => 'Student G8' ) ),
	)
);
$gone_first['feedback'] = array( rid( 'F', 961 ) => $g_f961 );
$gone_first['mentors']  = array(
	rid( 'M', 971 ) => $g_m971,
	rid( 'M', 972 ) => mrow( 972, array( 'Full Name' => 'Mentor G2', 'Email' => 'gone.mentor.two@example.org', 'Status' => 'Inactive' ) ),
	rid( 'M', 973 ) => mrow( 973, array( 'Full Name' => 'Mentor G3', 'Email' => 'gone.mentor.three@example.org', 'Status' => 'Active' ) ),
	// Fix round 2: a mentor record removed after the first fill.
	rid( 'M', 976 ) => mrow( 976, array( 'Full Name' => 'Mentor G6', 'Email' => 'gone.mentor.six@example.org', 'Status' => 'Inactive' ) ),
);

list( $g_plan1 ) = planned( $gone_first, $sealer, $fp_extra );
$g_apply1        = WPCPM_People_Fill::apply( $g_plan1 );
ck( 'the first fill writes seven enrollments and four mentor records', array( $g_apply1['written'], $g_apply1['mentors_written'], $g_apply1['refused'] ), array( 7, 4, array() ) );
WPCPM_People_Fill::remove( rid( 'R', 965 ), 0 );
WPCPM_People_Fill::remove( rid( 'M', 976 ), 0 );

// A post half written: no key. It is left out of the record's part.
$GLOBALS['posts'][9990] = array( 'type' => WPCPM_Enrollments::POST_TYPE, 'status' => 'private', 'title' => '', 'author' => 0, 'content' => '', 'date' => '2026-11-27 10:00:00' );
$GLOBALS['posts'][9991] = array( 'type' => WPCPM_Mentor_Records::POST_TYPE, 'status' => 'private', 'title' => '', 'author' => 0, 'content' => '', 'date' => '2026-11-27 10:00:00' );

$g_post = static function ( $key ) {
	return WPCPM_Enrollments::find_by_key( $key, true );
};
$g_record = WPCPM_People_Fill::context( $gone_first )['record'] ?? 'missing';
$g_keys   = array_keys( (array) ( $g_record['enrollments'] ?? array() ) );
sort( $g_keys, SORT_STRING );
ck( 'context() gains record: enrollments, mentors and held', is_array( $g_record ) ? array_keys( $g_record ) : $g_record, array( 'enrollments', 'mentors', 'held' ) );
ck( 'every stored key, the removed one among them; the post with no key left out', $g_keys, array( rid( 'R', 961 ), rid( 'R', 962 ), rid( 'R', 963 ), rid( 'R', 964 ), rid( 'R', 965 ), rid( 'R', 966 ), rid( 'R', 968 ) ) );
ck( 'an enrollment: post, hash, files, rows, removed, email, from the stored stamp and rows', $g_record['enrollments'][ rid( 'R', 961 ) ] ?? null, array(
	'post'    => $g_post( rid( 'R', 961 ) ),
	'hash'    => $g_plan1['enrollments'][ rid( 'R', 961 ) ]['hash'],
	'files'   => '',
	'rows'    => array_map( 'strval', get_post_meta( $g_post( rid( 'R', 961 ) ), WPCPM_Enrollments::META_AIRTABLE, false ) ),
	'removed' => false,
	'email'   => 'gone.one@example.org',
) );
ck( 'and its rows are its students:, reports: and feedback: rows', $g_record['enrollments'][ rid( 'R', 961 ) ]['rows'] ?? null, array( 'students:' . rid( 'S', 961 ), 'reports:' . rid( 'R', 961 ), 'feedback:' . rid( 'F', 961 ) ) );
ck( 'the removed one says so', $g_record['enrollments'][ rid( 'R', 965 ) ]['removed'] ?? null, true );
ck( 'a mentor record: post, hash, removed, email; the post with no key left out', array( array_keys( (array) ( $g_record['mentors'] ?? array() ) ), $g_record['mentors'][ rid( 'M', 972 ) ] ?? null ), array(
	array( rid( 'M', 971 ), rid( 'M', 972 ), rid( 'M', 973 ), rid( 'M', 976 ) ),
	array( 'post' => WPCPM_Mentor_Records::find_by_key( rid( 'M', 972 ) ), 'hash' => $g_plan1['mentors'][ rid( 'M', 972 ) ]['hash'], 'removed' => false, 'email' => 'gone.mentor.two@example.org' ),
) );
ck( 'held: the rows the live records hold per table (Feedback by its stored feedback: rows), the removed one not counted', $g_record['held'] ?? null, array( 'students' => 1, 'reports' => 6, 'feedback' => 1, 'mentors' => 3 ) );
ck( 'a removed mentor record is in the record, removed, and not in held', array( $g_record['mentors'][ rid( 'M', 976 ) ]['removed'] ?? null, $g_record['held']['mentors'] ?? null ), array( true, 3 ) );

// Fix round 2: a second post holding one key and one row of the first. The lowest post ID is kept, and held counts
// each row ID once.
$g_twin = 9992;
$GLOBALS['posts'][ $g_twin ] = array( 'type' => WPCPM_Enrollments::POST_TYPE, 'status' => 'private', 'title' => '', 'author' => 0, 'content' => '', 'date' => '2026-11-27 10:00:00' );
$GLOBALS['rows'][ $g_twin ]  = array( WPCPM_Enrollments::META_KEY => array( rid( 'R', 961 ) ), WPCPM_Enrollments::META_AIRTABLE => array( 'reports:' . rid( 'R', 961 ), 'reports:' . rid( 'R', 962 ) ) );
$g_twin_record = WPCPM_People_Fill::context( $gone_first )['record'];
ck( 'two posts holding one key: the context keeps the lowest post ID', $g_twin_record['enrollments'][ rid( 'R', 961 ) ]['post'] ?? null, $g_post( rid( 'R', 961 ) ) );
// A third post, another key, storing a row the first holds: counted once.
$GLOBALS['posts'][9993] = $GLOBALS['posts'][ $g_twin ];
$GLOBALS['rows'][9993]  = array( WPCPM_Enrollments::META_KEY => array( rid( 'R', 9993 ) ), WPCPM_Enrollments::META_AIRTABLE => array( 'reports:' . rid( 'R', 962 ), 'students:' . rid( 'S', 961 ) ) );
ck( 'held counts distinct row IDs: rows another post stores too are counted once', WPCPM_People_Fill::context( $gone_first )['record']['held'] ?? null, array( 'students' => 1, 'reports' => 6, 'feedback' => 1, 'mentors' => 3 ) );
unset( $GLOBALS['posts'][ $g_twin ], $GLOBALS['rows'][ $g_twin ], $GLOBALS['posts'][9993], $GLOBALS['rows'][9993] );

echo "\n=== A15b: gone, listed after a complete read only ===\n";

$g_m974      = mrow( 974, array( 'Full Name' => 'Mentor G4', 'Status' => 'Active' ) ); // No address, no account: the mentors planner's own row.
$gone_second = rows(
	array( $g_s961 ),
	array(
		$g_r961,
		// R962 is absent from the read; R965 too, and it was removed.
		rrow( 963, array() ), // Its cells erased.
		rrow( 964, array( 'Email' => 'gone.four@example.org', 'Status' => 'Duplicated', 'Name' => 'Student G4' ) ), // Set aside as Duplicated.
		rrow( 966, array( 'Email' => 'gone.six@example.org', 'Status' => 'No such status', 'Name' => 'Student G6' ) ), // Blocked: unknown status.
		rrow( 968, array() ), // Its cells erased, its ID stamped on an account.
		rrow( 969, array( 'Name' => 'Student G9' ) ), // One cell filled, no address: a row as before.
	)
);
$gone_second['feedback'] = array( rid( 'F', 961 ) => $g_f961 );
$gone_second['mentors']  = array(
	rid( 'M', 971 ) => $g_m971,
	// M972 is absent from the read.
	rid( 'M', 973 ) => mrow( 973, array() ), // Its cells erased.
	rid( 'M', 974 ) => $g_m974,
);

list( $g_open, $g_open_calls ) = planned( $gone_second, $sealer, $fp_extra );
ck( 'without $context[\'complete\'] nothing is listed gone', array( $g_open['gone'], problems_of( $g_open, 'gone' ) ), array( array(), array() ) );
list( $g_false ) = planned( $gone_second, $sealer, array_merge( $fp_extra, array( 'complete' => false ) ) );
ck( 'nor with it false', $g_false['gone'], array() );
$g_ctx = array_merge( WPCPM_People_Fill::context( $gone_second ), $fp_extra, array( 'complete' => true, 'encode' => 'json_encode' ) );
unset( $g_ctx['record'] );
ck( 'nor with it true and no record in the context', WPCPM_People_Fill::plan( $gone_second, $g_ctx, $sealer )['gone'], array() );

// Fix round 1: an enrollment made on the site stores no students: and no reports: row; a read cannot say it left.
$g_site_made = WPCPM_Enrollments::insert( array( 'key' => rid( 'R', 990 ), 'user_id' => 0, 'state' => 'enrolled', 'email' => 'site.made@example.org' ) );
unset( $GLOBALS['rows'][ $g_site_made ][ WPCPM_Enrollments::META_AIRTABLE ] );
ck( 'an enrollment made on the site holds no Airtable row in the record', WPCPM_People_Fill::context( $gone_second )['record']['enrollments'][ rid( 'R', 990 ) ]['rows'] ?? null, array() );

// Fix round 2, the edges of gone.
// (a) A record whose own key's row is read with a filled cell is not gone, whatever rows it stores.
$g_own = WPCPM_Enrollments::insert( array( 'key' => rid( 'R', 991 ), 'user_id' => 0, 'state' => 'enrolled', 'email' => 'own.key@example.org', 'airtable' => array( 'students' => rid( 'S', 991 ) ) ) );
$GLOBALS['rows'][ $g_own ][ WPCPM_Enrollments::META_AIRTABLE ] = array( 'students:' . rid( 'S', 991 ) );
$gone_second['reports'][ rid( 'R', 991 ) ] = rrow( 991, array( 'Email' => 'own.key@example.org', 'Status' => 'Developer Track', 'Name' => 'Student O' ) );
// (b) A mentor record whose key is the site's own, not an Airtable record ID: made on the site, never gone.
$g_mnt     = 'mnt' . str_repeat( 'A', 13 ) . '1';
$g_mnt_new = WPCPM_Mentor_Records::fill( array( 'key' => $g_mnt, 'user_id' => 0, 'state' => 'active', 'name' => 'Mentor S', 'email' => 'site.mentor@example.org' ), hash( 'sha256', 'site mentor' ) );
// (c) A Feedback row alone keeps no record from being gone; and the gone list is in key order, not post order: this
// record comes after every other on the site and its key before every other.
WPCPM_Enrollments::insert( array( 'key' => rid( 'R', 950 ), 'user_id' => 0, 'state' => 'graduated', 'email' => 'gone.fifty@example.org', 'airtable' => array( 'reports' => rid( 'R', 950 ), 'feedback' => rid( 'F', 950 ) ) ) );
$gone_second['feedback'][ rid( 'F', 950 ) ] = array( 'id' => rid( 'F', 950 ), 'createdTime' => '2026-02-01T10:00:00.000Z', 'fields' => array( 'Email' => 'gone.fifty@example.org', 'Course' => 'Developer Track', 'F1- Overall experience so far' => 4 ) );
// (c) A Students Reports row with only a file cell, only a certificate code cell, or only an answer cell is not empty:
// planned as before, on the account its ID is stamped on, and its record is not gone.
foreach ( array( 992 => array( $land_col => array( array( 'id' => 'attLAND0000000992', 'url' => 'https://example.org/file/l', 'filename' => 'l.png' ) ) ), 993 => array( $code_col => 'CODE-MARKER-993' ), 994 => array( 'Project summary' => 'A summary.' ) ) as $n => $only ) {
	account( $n, 'only.cell.' . $n . '@example.org', array( 'wpcpm_student' ), array( $fill_stamp => rid( 'R', $n ) ) );
	WPCPM_Enrollments::insert( array( 'key' => rid( 'R', $n ), 'user_id' => $n, 'state' => 'enrolled', 'email' => 'only.cell.' . $n . '@example.org', 'airtable' => array( 'reports' => rid( 'R', $n ) ) ) );
	$gone_second['reports'][ rid( 'R', $n ) ] = rrow( $n, $only );
}

// The live tracks' one answer column, for the answer cell's row (an earlier section emptied the filters).
$GLOBALS['filters']['wpcpm_report_form_fields'] = static function ( $fields, $track ) {
	if ( 'developer' === $track ) {
		$fields['Project summary'] = array( 'type' => 'textarea' );
	}
	return $fields;
};
list( $g_plan2, $g_calls ) = planned( $gone_second, $sealer, array_merge( $fp_extra, array( 'complete' => true ) ) );
unset( $GLOBALS['filters']['wpcpm_report_form_fields'] );
ck( 'a record whose own key\'s row is read with a cell filled is not gone, whatever rows it stores', array( in_array( rid( 'R', 991 ), $g_plan2['gone'], true ), isset( $g_plan2['enrollments'][ rid( 'R', 991 ) ] ) ), array( false, true ) );
ck( 'a mentor record with the site\'s own key is never gone', array( is_wp_error( $g_mnt_new ), in_array( $g_mnt, $g_plan2['gone'], true ) ), array( false, false ) );
ck( 'a removed mentor record is not listed gone', in_array( rid( 'M', 976 ), $g_plan2['gone'], true ), false );
ck( 'a Feedback row alone keeps no record from being gone', in_array( rid( 'R', 950 ), $g_plan2['gone'], true ), true );
ck( 'a report row with only a file cell, a certificate code cell or an answer cell: planned, its record not gone, no empty row', array( array_map( static function ( $n ) use ( $g_plan2 ) { return array( isset( $g_plan2['enrollments'][ rid( 'R', $n ) ] ), in_array( rid( 'R', $n ), $g_plan2['gone'], true ) ); }, array( 992, 993, 994 ) ), $g_plan2['counts']['empty_rows'] ), array( array_fill( 0, 3, array( true, false ) ), 2 ) );
ck( 'an enrollment that stores no students: and no reports: row is never gone', array( in_array( rid( 'R', 990 ), $g_plan2['gone'], true ), count( array_filter( $g_plan2['problems'], static function ( $p ) { return in_array( rid( 'R', 990 ), $p['records'], true ); } ) ) ), array( false, 0 ) );
ck( 'after a complete read: a key absent from the read, a row with its cells erased, of each group, are gone', $g_plan2['gone'], array( rid( 'R', 950 ), rid( 'R', 962 ), rid( 'R', 963 ), rid( 'R', 968 ), rid( 'M', 972 ), rid( 'M', 973 ) ) );
ck( 'the removed record is not listed; nor the Duplicated row set aside, nor the blocked unit whose row is read', array( in_array( rid( 'R', 965 ), $g_plan2['gone'], true ), in_array( rid( 'R', 964 ), $g_plan2['gone'], true ), in_array( rid( 'R', 966 ), $g_plan2['gone'], true ), $g_plan2['counts']['duplicated'], count( problems_of( $g_plan2, 'unknown_status' ) ) ), array( false, false, false, 1, 1 ) );
ck( 'one problem row each, not blocking, "Gone from Airtable", who the stored address, records the key, with its group, in key order', problems_of( $g_plan2, 'gone' ), array(
	array( 'case' => 'gone', 'blocks' => false, 'who' => 'gone.fifty@example.org', 'records' => array( rid( 'R', 950 ) ), 'note' => 'Gone from Airtable', 'group' => 'students' ),
	array( 'case' => 'gone', 'blocks' => false, 'who' => 'gone.two@example.org', 'records' => array( rid( 'R', 962 ) ), 'note' => 'Gone from Airtable', 'group' => 'students' ),
	array( 'case' => 'gone', 'blocks' => false, 'who' => 'gone.three@example.org', 'records' => array( rid( 'R', 963 ) ), 'note' => 'Gone from Airtable', 'group' => 'students' ),
	array( 'case' => 'gone', 'blocks' => false, 'who' => 'gone.eight@example.org', 'records' => array( rid( 'R', 968 ) ), 'note' => 'Gone from Airtable', 'group' => 'students' ),
	array( 'case' => 'gone', 'blocks' => false, 'who' => 'gone.mentor.two@example.org', 'records' => array( rid( 'M', 972 ) ), 'note' => 'Gone from Airtable', 'group' => 'mentors' ),
	array( 'case' => 'gone', 'blocks' => false, 'who' => 'gone.mentor.three@example.org', 'records' => array( rid( 'M', 973 ) ), 'note' => 'Gone from Airtable', 'group' => 'mentors' ),
) );
ck( 'plan() stays pure with the gone rows: no stand-in called', array( $g_calls, $g_open_calls ), array( array(), array() ) );
ck( 'every problem row carries its group: a students planner\'s row, a mentors planner\'s row', array( array_column( problems_of( $g_plan2, 'unknown_status' ), 'group' ), array_column( problems_of( $g_plan2, 'no_address' ), 'group', 'note' ) ), array( array( 'students' ), array( 'This row has no address and no account, so the enrollment cannot be held for anyone. Add the student\'s address in Airtable.' => 'students', 'This Mentors row has no address and no account. The record is kept, held for no one; add the mentor\'s address in Airtable.' => 'mentors' ) ) );
ck( 'and every row of the plan has one', array_values( array_unique( array_map( static function ( $p ) { return isset( $p['group'] ) && in_array( $p['group'], array( 'students', 'mentors' ), true ); }, $g_plan2['problems'] ) ) ), array( true ) );
// Fix round 1: a row with no cell the fill reads filled is set aside before the pairing, as a Duplicated row is. Its
// record is listed gone once and nothing else; the stamped account's erased row is not planned.
ck( 'an erased row with a record on the site: gone, and nothing else', array_column( array_filter( $g_plan2['problems'], static function ( $p ) { return in_array( rid( 'R', 963 ), $p['records'], true ); } ), 'case' ), array( 'gone' ) );
ck( 'the erased row whose ID is stamped on an account: not planned, its record gone and nothing else', array( isset( $g_plan2['enrollments'][ rid( 'R', 968 ) ] ), array_values( array_column( array_filter( $g_plan2['problems'], static function ( $p ) { return in_array( rid( 'R', 968 ), $p['records'], true ); } ), 'case' ) ) ), array( false, array( 'gone' ) ) );
ck( 'the erased rows are counted empty_rows, the Duplicated one still duplicated; the Mentors row is as it was', array( $g_plan2['counts']['empty_rows'] ?? null, $g_plan2['counts']['duplicated'] ), array( 2, 1 ) );
ck( 'a row with one cell filled is planned as before: no_address where it has no address', array_values( array_column( array_filter( $g_plan2['problems'], static function ( $p ) { return in_array( rid( 'R', 969 ), $p['records'], true ); } ), 'case' ) ), array( 'no_address' ) );
ck( 'no gone key is planned', array_values( array_intersect( $g_plan2['gone'], array_merge( array_keys( $g_plan2['enrollments'] ), array_keys( $g_plan2['mentors'] ) ) ) ), array() );

$g_gone_posts = array( $g_post( rid( 'R', 962 ) ), $g_post( rid( 'R', 963 ) ), $g_post( rid( 'R', 968 ) ), WPCPM_Mentor_Records::find_by_key( rid( 'M', 972 ) ), WPCPM_Mentor_Records::find_by_key( rid( 'M', 973 ) ) );
$g_snapshot   = static function () use ( $g_gone_posts ) {
	return array_map( static function ( $id ) { return array( $GLOBALS['rows'][ $id ] ?? array(), $GLOBALS['posts'][ $id ] ?? array() ); }, $g_gone_posts );
};
$g_before = $g_snapshot();
$GLOBALS['writes'] = array();
$g_apply2 = WPCPM_People_Fill::apply( $g_plan2 );
ck( 'apply() touches no gone record: every field, the stamp and the post status as before', array( $g_snapshot() === $g_before, array_values( array_filter( $GLOBALS['writes'], static function ( $w ) use ( $g_gone_posts ) { return in_array( $w[1], $g_gone_posts, true ); } ) ) ), array( true, array() ) );
ck( 'their stamps are still there, and they are still live', array_map( static function ( $id ) { return array( array() !== get_post_meta( $id, '_wpcpm_enr_source', false ) || array() !== get_post_meta( $id, '_wpcpm_mrec_source', false ), get_post_status( $id ) ); }, $g_gone_posts ), array_fill( 0, 5, array( true, 'private' ) ) );

echo "\n=== A15b fix round 1: a row with no cell filled is set aside before the pairing ===\n";

account( 985, 'stamped.empty@example.org', array( 'wpcpm_student' ), array( $fill_stamp => rid( 'S', 985 ) ) );
list( $e_plan ) = planned( rows( array( srow( 984, array() ) ), array() ), $sealer, $fp_extra );
ck( 'an empty row with no record: no enrollment, no case, counted empty_rows 1', array( $e_plan['enrollments'], $e_plan['problems'], $e_plan['counts']['empty_rows'] ?? null, $e_plan['counts']['duplicated'] ), array( array(), array(), 1, 0 ) );
list( $e_plan ) = planned( rows( array( srow( 985, array( 'Notes' => 'HELD-MARKER', 'Email' => '  ' ) ) ), array() ), $sealer, $fp_extra );
ck( 'an empty row whose ID is stamped on an account (a held column and spaces only) is not planned', array( $e_plan['enrollments'], $e_plan['problems'], $e_plan['counts']['empty_rows'] ?? null ), array( array(), array(), 1 ) );
list( $e_plan ) = planned( rows( array(), array( rrow( 989, array( 'Name' => '   ', 'Email' => "\t" ) ) ) ), $sealer, $fp_extra );
ck( 'a cell of spaces only is empty: a report row of spaces is set aside', array( $e_plan['enrollments'], $e_plan['problems'], $e_plan['counts']['empty_rows'] ?? null ), array( array(), array(), 1 ) );
list( $e_plan ) = planned( rows( array( srow( 986, array( 'Full Name' => 'Student X' ) ) ), array() ), $sealer, $fp_extra );
ck( 'a row with one cell filled is as before: no_address, blocking, not placed, no empty row counted', array( array_column( $e_plan['problems'], 'case' ), array_column( $e_plan['problems'], 'blocks' ), $e_plan['enrollments'], $e_plan['counts']['empty_rows'] ?? null ), array( array( 'no_address' ), array( true ), array(), 0 ) );
list( $e_plan ) = planned( rows( array( srow( 987, array( 'Email' => 'links.empty@example.org', 'Status' => 'Developer Track', 'Students Reports' => array( rid( 'R', 987 ) ) ) ) ), array( rrow( 987, array() ) ) ), $sealer, $fp_extra );
ck( 'a link that names an empty row is not followed and is no broken link: the Students row stands alone', array( array_keys( $e_plan['enrollments'] ), $e_plan['problems'], $e_plan['counts']['empty_rows'] ?? null, $e_plan['counts']['students_alone'] ), array( array( rid( 'S', 987 ) ), array(), 1, 1 ) );
list( $e_plan ) = planned( array( 'mentors' => array( rid( 'M', 988 ) => mrow( 988, array() ) ) ), $sealer, $fp_extra );
ck( 'a Mentors row is as it was: an empty one is skipped by its status, and counts no empty row', array( $e_plan['mentors'], $e_plan['problems'], $e_plan['counts']['empty_rows'] ?? null ), array( array(), array(), 0 ) );

echo "\n=== A15b: close(), the one call that ends a fill ===\n";

$parity_opt = 'wpcpm_people_parity';
// Each fill a start of its own: close() answers once per fill (fix round 2 of plan task A16b), by its start and groups.
$facts      = static function ( array $extra = array() ) {
	$GLOBALS['c_fill_seq'] = ( $GLOBALS['c_fill_seq'] ?? 0 ) + 1;
	return array_merge( array( 'started' => time() - 600 + $GLOBALS['c_fill_seq'], 'groups' => array( 'students' ), 'short' => array(), 'written' => 3, 'unchanged' => 4, 'mentors_written' => 0, 'refused' => array(), 'error' => '', 'skipped' => false, 'staged' => true ), $extra );
};
$stage_both = static function () use ( $big, $mplan ) {
	fill_call( 'stage_plan', 'students', $big );
	fill_call( 'stage', 'students', 1, array( srow( 7201, array( 'Email' => 'page.one@example.org' ) ) ) );
	fill_call( 'stage_plan', 'mentors', $mplan );
	fill_call( 'stage', 'mentors', 1, array( mrow( 7101, array( 'Email' => 'staged.mentor@example.org' ) ) ) );
};

unset( $GLOBALS['opts'][ $opt ], $GLOBALS['opts'][ $parity_opt ] );
$stage_both();
$GLOBALS['opt_log'] = array();
$GLOBALS['calls']   = array();
$c_before           = time();
$c_row              = fill_call( 'close', $g_plan2, $facts( array( 'started' => 1000, 'unchanged' => 4, 'mentors_written' => 2 ) ) );
$c_calls            = $GLOBALS['calls'];
$c_finished         = is_array( $c_row ) ? $c_row['finished'] : -1;
ck( 'close() answers the run row 4.9 names: written is enrollments and mentor records', is_array( $c_row ) ? $c_row : $c_row, array( 'started' => 1000, 'finished' => $c_finished, 'groups' => array( 'students' ), 'complete' => true, 'short' => array(), 'written' => 5, 'unchanged' => 4, 'error' => '', 'skipped' => false ) );
ck( 'finished is now', $c_finished >= $c_before && $c_finished <= time(), true );
ck( 'the run row is stored before anything else, then the report is asked for, then the group\'s staging cleared', array_slice( $GLOBALS['opt_log'], 0, 2 ), array( array( 'update', $opt ), array( 'class_exists', 'WPCPM_People_Parity' ) ) );
ck( 'and what is cleared after is the students\' staging alone', array( array_values( array_unique( array_column( array_slice( $GLOBALS['opt_log'], 2 ), 0 ) ) ), array_values( array_filter( array_column( array_slice( $GLOBALS['opt_log'], 2 ), 1 ), static function ( $n ) { return false !== strpos( $n, 'mentors' ); } ) ) ), array( array( 'delete' ), array() ) );
ck( 'runs() then answers it first, stored with autoload off', array( WPCPM_People_Fill::runs()[0] ?? null, $GLOBALS['autoload'][ $opt ] ?? 'unset' ), array( $c_row, false ) );
ck( 'with WPCPM_People_Parity not loaded: the run row, no report option, no error', array( class_exists( 'WPCPM_People_Parity', false ), array_key_exists( $parity_opt, $GLOBALS['opts'] ), count( WPCPM_People_Fill::runs() ) ), array( false, false, 1 ) );
ck( 'the run\'s staging is cleared, the other group\'s kept', stage_names(), array( 'wpcpm_people_stage_mentors_1', 'wpcpm_people_stage_plan_mentors_0' ) );
ck( 'nothing else: no email, no request, no account or role touched', array_values( array_intersect( $c_calls, array( 'wp_mail', 'wp_remote_get', 'wp_remote_post', 'wp_remote_request', 'wp_insert_user', 'wp_update_user', 'update_user_meta', 'set_role', 'add_role', 'remove_role', 'wp_insert_post', 'wp_update_post' ) ) ), array() );

// A short read: the run row says so, no plan is handed on, and the group's staging is cleared.
$stage_both();
$c_short = fill_call( 'close', array(), $facts( array( 'groups' => array( 'students' ), 'short' => array( 'reports' ), 'written' => 0, 'unchanged' => 0 ) ) );
ck( 'a short read: the run row is not complete and names the table', array( $c_short['complete'] ?? null, $c_short['short'] ?? null, WPCPM_People_Fill::runs()[0]['short'] ?? null ), array( false, array( 'reports' ), array( 'reports' ) ) );
ck( 'and clears the group\'s staging', stage_names(), array( 'wpcpm_people_stage_mentors_1', 'wpcpm_people_stage_plan_mentors_0' ) );
// The report compares exactly the groups a plan names (item 133): after a short read or an error it is handed nothing.
$empty_plan = array();
ck( 'a short read hands the report array(), nothing else', fill_private( 'report_plan', $g_plan2, array( 'groups' => array( 'students' ), 'short' => array( 'reports' ), 'error' => '' ), array() ), $empty_plan );
ck( 'so does a failed one, array()', fill_private( 'report_plan', $g_plan2, array( 'groups' => array( 'students' ), 'short' => array(), 'error' => 'Airtable did not answer.' ), array() ), $empty_plan );
ck( 'a whole read hands on the plan itself', fill_private( 'report_plan', $g_plan2, array( 'groups' => array( 'students', 'mentors' ), 'short' => array(), 'error' => '' ), array() ), $g_plan2 );
$c_both = fill_call( 'close', array(), $facts( array( 'groups' => array( 'students', 'mentors' ), 'error' => 'Airtable did not answer.' ) ) );
ck( 'a failed fill of both groups: not complete, its error kept, both groups\' staging cleared', array( $c_both['complete'] ?? null, $c_both['error'] ?? null, stage_names() ), array( false, 'Airtable did not answer.', array() ) );
$c_skip = fill_call( 'close', array(), $facts( array( 'groups' => array( 'mentors' ), 'skipped' => true, 'error' => 'skipped: a fill was running', 'written' => 0, 'unchanged' => 0 ) ) );
ck( 'a skipped fill: not complete, skipped', array( $c_skip['complete'] ?? null, $c_skip['skipped'] ?? null ), array( false, true ) );
$c_skip_plain = fill_call( 'close', array(), $facts( array( 'groups' => array( 'mentors' ), 'skipped' => true ) ) );
ck( 'skipped with no error is still not complete', $c_skip_plain['complete'] ?? null, false );

// Fix round 2: only a fill that staged clears; the command keeps everything in memory and passes no `staged`.
$stage_both();
$c_names = stage_names();
fill_call( 'close', array(), $facts( array( 'groups' => array( 'students', 'mentors' ), 'staged' => false ) ) );
ck( 'a fill that did not stage clears nothing: a sync between two ticks keeps its pages', stage_names(), $c_names );
$c_unstated = $facts( array( 'groups' => array( 'students', 'mentors' ) ) );
unset( $c_unstated['staged'] );
fill_call( 'close', array(), $c_unstated );
ck( 'nor one whose facts do not say', stage_names(), $c_names );
fill_call( 'close', array(), $facts( array( 'groups' => array( 'students', 'mentors' ) ) ) );
ck( 'a fill that staged clears its groups\' staging', stage_names(), array() );

// Fix round 2: a run with no known group is no complete fill.
$c_nogroup = fill_call( 'close', array(), $facts( array( 'groups' => array( 'lessons' ) ) ) );
ck( 'a run with no known group: not complete, and its error says so', array( $c_nogroup['groups'] ?? null, $c_nogroup['complete'] ?? null, $c_nogroup['error'] ?? null ), array( array(), false, 'The fill named no group, so nothing was filled.' ) );

// Fix round 2: a malformed row takes no slot of the twenty.
$GLOBALS['opts'][ $opt ] = array_merge( array_fill( 0, 25, array( 'started' => 'soon' ) ), array( 'garbage', $run( 500, array( 'students' ), true ) ) );
fill_call( 'close', array(), $facts( array( 'started' => 600 ) ) );
ck( 'store_run() keeps only the rows runs() would answer', array_column( (array) $GLOBALS['opts'][ $opt ], 'started' ), array( 600, 500 ) );
ck( 'a skipped run hands on the plan it was given', fill_private( 'report_plan', $g_plan2, array( 'groups' => array( 'mentors' ), 'short' => array(), 'error' => '', 'skipped' => true ), array() ), $g_plan2 );

// The refusals become rows (point 6), each blocking and each with its group.
fresh_site();
$c_a = WPCPM_Enrollments::insert( array( 'key' => rid( 'R', 1984 ), 'user_id' => 0, 'state' => 'graduated', 'email' => 'two.posts.1984@example.org', 'airtable' => array( 'reports' => rid( 'R', 1984 ) ) ) );
$c_b = WPCPM_Enrollments::insert( array( 'key' => rid( 'S', 1984 ), 'user_id' => 0, 'state' => 'enrolled', 'email' => 'two.posts.1984@example.org', 'airtable' => array( 'students' => rid( 'S', 1984 ) ) ) );
list( $c_plan ) = planned( $pair_rows_of( 1984 ), $sealer, $fp_extra );
$c_apply        = WPCPM_People_Fill::apply( $c_plan );
ck( 'the two posts\' unit is refused by apply()', $c_apply['refused'], array( rid( 'R', 1984 ) => 'wpcpm_fill_two_posts' ) );
$c_plan['enrollments'][ rid( 'R', 1985 ) ] = array( 'fields' => array( 'key' => rid( 'R', 1985 ), 'email' => 'waits@example.org', 'airtable' => array( 'students' => '', 'reports' => rid( 'R', 1985 ), 'feedback' => '' ) ), 'hash' => 'h', 'user_id' => 0 );
$c_plan['enrollments'][ rid( 'R', 1986 ) ] = array( 'fields' => array( 'key' => rid( 'R', 1986 ), 'email' => 'locked@example.org', 'airtable' => array( 'students' => '', 'reports' => rid( 'R', 1986 ), 'feedback' => '' ) ), 'hash' => 'h', 'user_id' => 0 );
$c_plan['mentors'][ rid( 'M', 1987 ) ]     = array( 'fields' => array( 'key' => rid( 'M', 1987 ), 'email' => 'refused.mentor@example.org' ), 'hash' => 'h', 'user_id' => 0 );
$c_refused = array_merge( $c_apply['refused'], array( rid( 'R', 1985 ) => 'wpcpm_fill_same_post', rid( 'R', 1986 ) => 'wpcpm_person_locked', rid( 'M', 1987 ) => 'wpcpm_mrec_write' ) );
$c_rows    = array_slice( (array) ( fill_private( 'report_plan', $c_plan, array( 'groups' => array( 'students', 'mentors' ), 'short' => array(), 'error' => '' ), $c_refused )['problems'] ?? array() ), count( $c_plan['problems'] ) );
ck( 'the two new cases', array( fill_const( 'CASE_TWO_POSTS' ), fill_const( 'CASE_NOT_WRITTEN' ) ), array( 'two_posts', 'not_written' ) );
ck( 'each refusal a blocking row: two_posts with both stored records\' keys; not_written with the unit\'s key and the code in its note', $c_rows, array(
	array( 'case' => 'two_posts', 'blocks' => true, 'who' => 'two.posts.1984@example.org', 'records' => array( rid( 'R', 1984 ), rid( 'S', 1984 ) ), 'note' => 'Two records on the site hold these rows, so neither was written. Remove the stale one with wp wpcredits people_fill --remove=<key>.', 'group' => 'students' ),
	array( 'case' => 'not_written', 'blocks' => true, 'who' => 'waits@example.org', 'records' => array( rid( 'R', 1985 ) ), 'note' => 'Waits for the next fill.', 'group' => 'students' ),
	array( 'case' => 'not_written', 'blocks' => true, 'who' => 'locked@example.org', 'records' => array( rid( 'R', 1986 ) ), 'note' => 'The site refused the write (wpcpm_person_locked).', 'group' => 'students' ),
	array( 'case' => 'not_written', 'blocks' => true, 'who' => 'refused.mentor@example.org', 'records' => array( rid( 'M', 1987 ) ), 'note' => 'The site refused the write (wpcpm_mrec_write).', 'group' => 'mentors' ),
) );
$c_kinds = array_slice( (array) ( fill_private( 'report_plan', $c_plan, array( 'groups' => array( 'students', 'mentors' ), 'short' => array(), 'error' => '' ), array( 'mnt' . str_repeat( 'B', 14 ) => 'wpcpm_mrec_write', 'enr' . str_repeat( 'C', 14 ) => 'wpcpm_person_locked' ) )['problems'] ?? array() ), count( $c_plan['problems'] ) );
ck( 'a refusal for a key the plan does not hold takes its group from the key\'s kind', array_column( $c_kinds, 'group' ), array( 'mentors', 'students' ) );
ck( 'the lock\'s entry is no row', count( array_slice( (array) ( fill_private( 'report_plan', $c_plan, array( 'groups' => array( 'students' ), 'short' => array(), 'error' => '' ), array( 'wpcpm_people_fill' => 'wpcpm_fill_running' ) )['problems'] ?? array( 'x' ) ), count( $c_plan['problems'] ) ) ), 0 );
$c_locked = fill_call( 'close', $c_plan, $facts( array( 'refused' => array_merge( $c_refused, array( 'wpcpm_people_fill' => 'wpcpm_fill_running' ) ) ) ) );
ck( 'it is the run\'s error: the run is not complete', array( $c_locked['error'] ?? null, $c_locked['complete'] ?? null ), array( 'A fill is running. Wait until it finishes, then run the command again.', false ) );

// 20 kept, newest first; last_complete() of the rows close() stores.
unset( $GLOBALS['opts'][ $opt ] );
for ( $i = 0; $i < 25; $i++ ) {
	fill_call( 'close', array(), $facts( array( 'started' => 10000 + $i ) ) );
}
ck( '20 kept, newest first, in the option as in runs()', array( count( (array) ( $GLOBALS['opts'][ $opt ] ?? array() ) ), $GLOBALS['opts'][ $opt ][0]['started'] ?? null, array_column( WPCPM_People_Fill::runs(), 'started' )[0] ?? null, array_column( WPCPM_People_Fill::runs(), 'started' )[19] ?? null ), array( 20, 10024, 10024, 10005 ) );

$GLOBALS['opts'][ $opt ] = array(
	$run( 1900, array( 'mentors' ), true ),
	$run( 900, array( 'students' ), true ),
);
$now = time();
fill_call( 'close', array(), $facts( array( 'started' => $now - 50, 'short' => array( 'reports' ) ) ) );
fill_call( 'close', array(), $facts( array( 'started' => $now - 40, 'error' => 'Airtable did not answer.' ) ) );
fill_call( 'close', array(), $facts( array( 'started' => $now - 30, 'skipped' => true ) ) );
ck( 'an incomplete, a failed and a skipped students run are not counted; last_complete() is the older of the two groups\'', array( WPCPM_People_Fill::last_complete( 'students' ), WPCPM_People_Fill::last_complete( 'mentors' ), WPCPM_People_Fill::last_complete() ), array( 960, 1960, 960 ) );
$c_mentors = fill_call( 'close', array(), $facts( array( 'started' => $now - 20, 'groups' => array( 'mentors' ) ) ) );
ck( 'a complete mentors run: the mentors\' last is its finish, both groups\' still the students\'', array( WPCPM_People_Fill::last_complete( 'mentors' ), WPCPM_People_Fill::last_complete() ), array( $c_mentors['finished'] ?? -1, 960 ) );
$c_students = fill_call( 'close', array(), $facts( array( 'started' => $now - 10 ) ) );
ck( 'and a complete students run: last_complete( \'students\' ) is the newest complete one\'s finish', array( WPCPM_People_Fill::last_complete( 'students' ), WPCPM_People_Fill::last_complete() ), array( $c_students['finished'] ?? -1, min( $c_students['finished'] ?? -1, $c_mentors['finished'] ?? -1 ) ) );
unset( $GLOBALS['opts'][ $opt ] );

echo "\n=== A15b fix round 2: the call site, with a stand-in of the report of differences ===\n";

// After every check that needs it not loaded, and in no other suite: a whole-class stand-in, declared inside a block so
// it is bound when this line runs and not when the file is compiled.
if ( true ) {
	// The switch's record of the comparison's deletion (parity retention): 0 while it was not deleted.
	class WPCPM_People_Parity_Retention {
		public static $deleted = 0;
		public static function deleted( $fresh = false ) { return self::$deleted; }
	}
	class WPCPM_People_Parity {
		public static $handed = array();
		public static $throw  = false;
		// The rows the comparison adds beside the plan's problems, as the real build does (answers that differ and the
		// rest), and the report last saved, which read() answers as the real one reads the option.
		public static $compared = array();
		public static $saved    = array();
		public static $refuse   = false;
		public static function build( array $plan ) {
			$GLOBALS['opt_log'][] = array( 'build', '' );
			self::$handed[]       = $plan;
			if ( self::$throw ) {
				throw new RuntimeException( 'A value: secret.student@example.org' );
			}
			return array( 'built' => 1, 'problems' => array_merge( isset( $plan['problems'] ) && is_array( $plan['problems'] ) ? array_values( $plan['problems'] ) : array(), self::$compared ) );
		}
		public static function save( array $report ) {
			$GLOBALS['opt_log'][] = array( 'save', '' );
			if ( self::$refuse ) {
				return false;
			}
			self::$saved = $report;
			return true;
		}
		public static function read() { return self::$saved; }
		public static function blocking( $report = null ) { return self::split( null === $report ? self::$saved : $report, true ); }
		public static function good_to_know( $report = null ) { return self::split( null === $report ? self::$saved : $report, false ); }
		private static function split( array $report, $blocks ) {
			return array_values( array_filter( isset( $report['problems'] ) ? $report['problems'] : array(), static function ( $row ) use ( $blocks ) { return empty( $row['blocks'] ) !== $blocks; } ) );
		}
	}
}

$p_close = static function ( array $plan, array $facts ) {
	WPCPM_People_Parity::$handed = array();
	$GLOBALS['opt_log']          = array();
	try {
		return fill_call( 'close', $plan, $facts );
	} catch ( Throwable $e ) {
		return 'threw: ' . get_class( $e );
	}
};
$p_calls = static function () {
	return array_values( array_filter( array_column( $GLOBALS['opt_log'], 0 ), static function ( $k ) { return 'delete' !== $k; } ) );
};
unset( $GLOBALS['opts'][ $opt ] );

$p_close( $c_plan, $facts( array( 'short' => array( 'reports' ) ) ) );
ck( 'after a short read close() hands the report array(); the run row stored, then build() and save() once each', array( WPCPM_People_Parity::$handed, $p_calls(), $GLOBALS['opt_log'][0] ?? null ), array( array( array() ), array( 'update', 'build', 'save' ), array( 'update', $opt ) ) );
$p_close( $c_plan, $facts( array( 'error' => 'Airtable did not answer.' ) ) );
ck( 'after an error, array()', WPCPM_People_Parity::$handed, array( array() ) );
$p_refused = array( rid( 'R', 1985 ) => 'wpcpm_fill_same_post' );
$p_close( $c_plan, $facts( array( 'refused' => $p_refused ) ) );
ck( 'after a whole fill, the plan with the refusal rows, build() then save() once each after the run row', array( WPCPM_People_Parity::$handed, $p_calls() ), array( array( fill_private( 'report_plan', $c_plan, array( 'groups' => array( 'students' ), 'short' => array(), 'error' => '' ), $p_refused ) ), array( 'update', 'build', 'save' ) ) );

// The comparison deleted 30 days after the switch (owner, 16 Dec 2026): save() refuses, and the fill carries on as before.
// The run rows are put back after it, so the checks below count theirs as before.
$p_runs = $GLOBALS['opts'][ $opt ] ?? null;
WPCPM_People_Parity::$refuse            = true;
WPCPM_People_Parity_Retention::$deleted = time() - 60;
$stage_both();
$p_refused_row = $p_close( $c_plan, $facts() );
WPCPM_People_Parity::$refuse            = false;
WPCPM_People_Parity_Retention::$deleted = 0;
ck( 'item 3: a save() that refuses, as it does once the comparison was deleted after the switch: close() answers the run row complete, with no error, stores it and clears the staging',
	array( is_array( $p_refused_row ) ? array( $p_refused_row['complete'], $p_refused_row['error'] ) : $p_refused_row, $p_calls(), WPCPM_People_Fill::runs()[0] ?? null, array_values( array_filter( stage_names(), static function ( $n ) { return false !== strpos( $n, 'students' ); } ) ) ),
	array( array( true, '' ), array( 'update', 'build', 'save' ), $p_refused_row, array() ) );
if ( null === $p_runs ) {
	unset( $GLOBALS['opts'][ $opt ] );
} else {
	$GLOBALS['opts'][ $opt ] = $p_runs;
}

WPCPM_People_Parity::$throw = true;
$stage_both();
$p_row = $p_close( $c_plan, $facts() );
WPCPM_People_Parity::$throw = false;
ck( 'a throw in the report: close() throws nothing on and answers the row, its error a fixed sentence, not complete', array( is_array( $p_row ) ? $p_row['error'] : $p_row, is_array( $p_row ) ? $p_row['complete'] : null ), array( 'The report of differences could not be built.', false ) );
ck( 'the stored run row is rewritten, never with the throwable\'s message', array( WPCPM_People_Fill::runs()[0]['error'] ?? null, WPCPM_People_Fill::runs()[0]['complete'] ?? null, count( WPCPM_People_Fill::runs() ), false !== strpos( serialize( $GLOBALS['opts'][ $opt ] ?? '' ), 'secret.student' ) ), array( 'The report of differences could not be built.', false, 4, false ) );
ck( 'and the staging is cleared all the same', array_values( array_filter( stage_names(), static function ( $n ) { return false !== strpos( $n, 'students' ); } ) ), array() );
unset( $GLOBALS['opts'][ $opt ] );

/* ---- A16b: the students sync's record phase, tick() ------------------------- */

echo "\n=== A16b: the columns of a read, read_fields() ===\n";

// The classes the record phase reads beside the fill: the settings (the table IDs), the sync's own retry rule and
// the count check it asks, the rehearsal test the files ask, and the import, whose private column list the fill's
// own must equal. Each the real class, loaded here so no check above sees it.
if ( ! class_exists( 'WPCPM_Settings' ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';
}
if ( ! class_exists( 'WPCPM_Sync_Guard' ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sync-guard.php';
}
if ( ! class_exists( 'WPCPM_People_Move' ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move.php';
}

// The few WordPress functions the files' fetch reaches, bound here so nothing above sees them: the environment
// (`local` is a rehearsal copy, where nothing is fetched), the temporary folder and the fetch itself, recorded.
if ( true ) {
	function wp_get_environment_type() { return isset( $GLOBALS['a16_env'] ) ? $GLOBALS['a16_env'] : 'local'; }
	function get_temp_dir() { return rtrim( sys_get_temp_dir(), '/\\' ) . '/'; }
	function wp_delete_file( $path ) { if ( 0 === strpos( (string) $path, get_temp_dir() ) && is_file( $path ) ) { unlink( $path ); } }
	function wp_safe_remote_get( $url, $args = array() ) { wp_called( 'wp_safe_remote_get' ); return new WP_Error( 'no_network', 'No network in a suite.' ); }
	function wp_remote_retrieve_response_code( $response ) { return 0; }
}

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array(
	'students_table' => 'tblA16STUDENTS01',
	'reports_table'  => 'tblA16REPORTS001',
	'feedback_table' => 'tblA16FEEDBACK01',
	'mentors_table'  => 'tblA16MENTORS001',
);

// A live track asks two questions, a certificate code typed into the form and one of the file columns.
$GLOBALS['filters']['wpcpm_report_form_fields'] = static function ( $fields, $track ) {
	return 'developer' === $track ? array(
		'Project summary'                     => array( 'type' => 'textarea' ),
		'Pull request link'                   => array( 'type' => 'url' ),
		'Certificate code (Developer Track)'  => array( 'type' => 'text' ),
		'Practical: Style Book - Screenshot'  => array( 'type' => 'image' ),
	) : $fields;
};

$a16_move_fields = new ReflectionMethod( 'WPCPM_People_Move', 'fields_of' );
if ( PHP_VERSION_ID < 80100 ) {
	$a16_move_fields->setAccessible( true );
}
$a16_held_all = array_merge( ...array_values( WPCPM_People_Fill::HELD ) );

foreach ( array( 'students', 'reports', 'feedback', 'mentors' ) as $a16_table ) {
	$a16_fields = fill_call( 'read_fields', $a16_table );
	ck( "read_fields( '$a16_table' ) is the list the import computes today (WPCPM_People_Move::fields_of())", $a16_fields, $a16_move_fields->invoke( null, $a16_table, WPCPM_People_Fill::COLUMNS[ $a16_table ] ) );
	ck( "read_fields( '$a16_table' ) names no HELD column and no certificate code column", is_array( $a16_fields ) ? array( array_values( array_intersect( $a16_fields, $a16_held_all ) ), array_values( array_filter( $a16_fields, static function ( $c ) { return 0 === stripos( ltrim( $c ), 'certificate code (' ); } ) ) ) : $a16_fields, array( array(), array() ) );
}
ck( 'the Students, Feedback and Mentors reads name their COLUMNS, in order', array( fill_call( 'read_fields', 'students' ), fill_call( 'read_fields', 'feedback' ), fill_call( 'read_fields', 'mentors' ) ), array( array_values( WPCPM_People_Fill::COLUMNS['students'] ), array_values( WPCPM_People_Fill::COLUMNS['feedback'] ), array_values( WPCPM_People_Fill::COLUMNS['mentors'] ) ) );
$a16_reports = fill_call( 'read_fields', 'reports' );
ck( 'the Students Reports read names its COLUMNS first, then a live track\'s questions, then the 13 file columns', is_array( $a16_reports ) ? array( array_slice( $a16_reports, 0, count( WPCPM_People_Fill::COLUMNS['reports'] ) ), array() === array_diff( WPCPM_People_Files::file_columns(), $a16_reports ), count( $a16_reports ) > count( WPCPM_People_Fill::COLUMNS['reports'] ) + 13 ) : $a16_reports, array( array_values( WPCPM_People_Fill::COLUMNS['reports'] ), true, true ) );
ck( 'a table the fill does not read names nothing', array( fill_call( 'read_fields', 'lessons' ), fill_call( 'read_fields', 'nothing' ) ), array( array(), array() ) );

echo "\n=== A16b: code_columns() and read_page() ===\n";

/**
 * The Airtable client of the record phase, stood in by a subclass of the real one: a table's rows served a page at a
 * time with only the cells a request names (as Airtable answers), a refusal served for a table and offset when one is
 * queued, the schema answered from the suite, and every request recorded. The writes and the comments are recorded
 * and refused: none may be asked for.
 */
class A16_Airtable extends WPCPM_Airtable {
	public $requests     = array();
	public $schema_reads = 0;
	public function __construct() { parent::__construct( array( 'api_token' => 'patA16', 'base_id' => 'appA16BASE00001' ) ); }
	public function fetch_page( $table, array $args = array() ) {
		$this->requests[] = array( 'fetch_page', (string) $table, $args );
		$offset = isset( $args['offset'] ) ? (string) $args['offset'] : '';
		$key    = $table . '@' . $offset;
		if ( ! empty( $GLOBALS['a16_fail'][ $key ] ) ) {
			$error = array_shift( $GLOBALS['a16_fail'][ $key ] );
			if ( $error instanceof WP_Error ) {
				return $error;
			}
		}
		$rows   = array_values( isset( $GLOBALS['a16_tables'][ $table ] ) ? $GLOBALS['a16_tables'][ $table ] : array() );
		$start  = '' === $offset ? 0 : (int) substr( $offset, 3 );
		$size   = isset( $GLOBALS['a16_page_size'] ) ? (int) $GLOBALS['a16_page_size'] : 2;
		$wanted = isset( $args['fields'] ) ? array_flip( (array) $args['fields'] ) : array();
		$out    = array();
		foreach ( array_slice( $rows, $start, $size ) as $row ) {
			$out[] = array( 'id' => $row['id'], 'createdTime' => $row['createdTime'], 'fields' => array() === $wanted ? $row['fields'] : array_intersect_key( $row['fields'], $wanted ) );
		}
		return array( 'records' => $out, 'offset' => $start + $size < count( $rows ) ? 'off' . ( $start + $size ) : null );
	}
	public function cached_schema() {
		++$this->schema_reads;
		if ( ! empty( $GLOBALS['a16_schema_fail'] ) ) {
			return array_shift( $GLOBALS['a16_schema_fail'] );
		}
		$schema = isset( $GLOBALS['a16_schema'] ) ? $GLOBALS['a16_schema'] : new WP_Error( 'wpcpm_airtable_error', 'No schema.', array( 'status' => 403 ) );
		return $schema instanceof WP_Error ? $schema : array( 'schema' => $schema, 'age' => 0 );
	}
	public function fetch_schema() { $this->requests[] = array( 'fetch_schema', '', array() ); return new WP_Error( 'wpcpm_airtable_error', 'No schema.', array( 'status' => 403 ) ); }
	public function get_record( $table, $record_id ) { $this->requests[] = array( 'get_record', (string) $table, array() ); return new WP_Error( 'refused', 'Not in this suite.' ); }
	public function fetch_comments( $table, $record_id ) { $this->requests[] = array( 'fetch_comments', (string) $table, array() ); return new WP_Error( 'refused', 'Not in this suite.' ); }
	public function create_records( $table, array $records ) { $this->requests[] = array( 'create_records', (string) $table, array() ); return new WP_Error( 'refused', 'Not in this suite.' ); }
	public function update_records( $table, array $records ) { $this->requests[] = array( 'update_records', (string) $table, array() ); return new WP_Error( 'refused', 'Not in this suite.' ); }
	public function delete_records( $table, array $ids ) { $this->requests[] = array( 'delete_records', (string) $table, array() ); return new WP_Error( 'refused', 'Not in this suite.' ); }
}

$a16_code_a = 'Certificate code (Foundations Track)';
$a16_code_b = 'Certificate Code (Institution track)';
$a16_file   = 'Practical: Style Book - Screenshot';

/** The stand-in schema: the report table's columns with the two code columns, the Students links to Languages. */
function a16_schema() {
	$reports = array();
	foreach ( array_merge( array_values( WPCPM_People_Fill::COLUMNS['reports'] ), array( 'Certificate code (Foundations Track)', 'Certificate code date', 'Certificate Code (Institution track)' ) ) as $name ) {
		$reports[ $name ] = array( 'type' => 'singleLineText', 'options' => array() );
	}
	$link = array( 'type' => 'multipleRecordLinks', 'options' => array( 'linkedTableId' => 'tblA16LANGUAGES1' ) );
	return array(
		'tblA16REPORTS001' => array( 'name' => 'Students Reports', 'primary' => 'Name', 'fields' => array(), 'columns' => $reports, 'ids' => array() ),
		'tblA16STUDENTS01' => array( 'name' => 'Students', 'primary' => 'Full Name', 'fields' => array(), 'columns' => array( 'Full Name' => array( 'type' => 'singleLineText', 'options' => array() ), 'Languages' => $link, 'Prefered language' => $link ), 'ids' => array() ),
		'tblA16LANGUAGES1' => array( 'name' => 'Languages', 'primary' => 'Name', 'fields' => array(), 'columns' => array( 'Name' => array( 'type' => 'singleLineText', 'options' => array() ) ), 'ids' => array() ),
	);
}

$GLOBALS['a16_schema'] = a16_schema();
$a16_at                = new A16_Airtable();
ck( 'code_columns() names the report table\'s columns that start with the prefix, in either letter case, in the schema\'s order, from one schema read', array( fill_call( 'code_columns', $a16_at ), $a16_at->schema_reads ), array( array( $a16_code_a, $a16_code_b ), 1 ) );
$GLOBALS['a16_schema'] = new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 403): no scope', array( 'status' => 403 ) );
$a16_at                = new A16_Airtable();
ck( 'a schema read that fails: no code column, and no second call', array( fill_call( 'code_columns', $a16_at ), $a16_at->schema_reads, $a16_at->requests ), array( array(), 1, array() ) );
$GLOBALS['a16_schema'] = array( 'tblOTHERTABLE001' => a16_schema()['tblA16REPORTS001'] );
ck( 'a schema without the report table: no code column', fill_call( 'code_columns', new A16_Airtable() ), array() );
$GLOBALS['a16_schema'] = a16_schema();

$GLOBALS['a16_tables'] = array(
	'tblA16STUDENTS01' => array(
		srow( 7801, array( 'Email' => 'page.one@example.org', 'Full Name' => 'Student A', 'Notes' => 'HELD-MARKER-NOTES' ) ),
		srow( 7802, array( 'Email' => 'page.two@example.org', 'Full Name' => 'Student B' ) ),
		srow( 7803, array( 'Email' => 'page.three@example.org', 'Full Name' => 'Student C' ) ),
	),
	'tblA16REPORTS001' => array( rrow( 7801, array( 'Email' => 'page.one@example.org', $a16_code_b => 'CODE-MARKER-PAGE' ) ) ),
);
$a16_at   = new A16_Airtable();
$a16_page = fill_call( 'read_page', $a16_at, 'students' );
ck( 'read_page() reads one page of a table by its setting\'s ID, naming read_fields(), no formula, from the first page', array( $a16_at->requests[0][1] ?? '', $a16_at->requests[0][2]['fields'] ?? null, isset( $a16_at->requests[0][2]['formula'] ), (string) ( $a16_at->requests[0][2]['offset'] ?? '' ) ), array( 'tblA16STUDENTS01', fill_call( 'read_fields', 'students' ), false, '' ) );
ck( 'and answers its rows by record ID, only the cells asked, and the next offset', is_array( $a16_page ) ? array( array_keys( $a16_page['rows'] ), $a16_page['rows'][ rid( 'S', 7801 ) ]['fields'] ?? null, $a16_page['offset'] ) : $a16_page, array( array( rid( 'S', 7801 ), rid( 'S', 7802 ) ), array( 'Email' => 'page.one@example.org', 'Full Name' => 'Student A' ), 'off2' ) );
$a16_page = fill_call( 'read_page', $a16_at, 'students', 'off2' );
ck( 'the last page: its rows, and the offset \'\'', is_array( $a16_page ) ? array( array_keys( $a16_page['rows'] ), $a16_page['offset'], $a16_at->requests[1][2]['offset'] ?? null ) : $a16_page, array( array( rid( 'S', 7803 ) ), '', 'off2' ) );
$a16_page = fill_call( 'read_page', $a16_at, 'reports' );
ck( 'a Students Reports page names read_fields() and then the two code columns of the schema', array( $a16_at->requests[2][2]['fields'] ?? null, $a16_page['rows'][ rid( 'R', 7801 ) ]['fields'][ $a16_code_b ] ?? null ), array( array_merge( (array) fill_call( 'read_fields', 'reports' ), array( $a16_code_a, $a16_code_b ) ), 'CODE-MARKER-PAGE' ) );
$GLOBALS['a16_fail']['tblA16STUDENTS01@'] = array( new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 403): scope', array( 'status' => 403 ) ) );
$a16_page = fill_call( 'read_page', $a16_at, 'students' );
ck( 'a refused read is the client\'s WP_Error', $a16_page instanceof WP_Error ? $a16_page->get_error_data() : $a16_page, array( 'status' => 403 ) );
$GLOBALS['a16_fail'] = array();

echo "\n=== A16b: tick(), a whole fill across ticks ===\n";

$a16_stamp = WPCPM_Students_Sync::META_RECORD_ID;

/**
 * The base the record phase reads: three Students rows (two pages), three Students Reports rows (two pages) and one
 * Feedback row, each with HELD markers beside the cells the fill reads; a code in the second code column; a file;
 * and a Languages table the Students rows link to.
 */
function a16_base() {
	$code_b = 'Certificate Code (Institution track)';
	return array(
		'tblA16STUDENTS01' => array(
			srow( 7701, array( 'Email' => 'tick.one@example.org', 'Status' => 'Developer Track', 'Full Name' => 'Student A', 'Students Reports' => array( rid( 'R', 7701 ) ), 'Languages' => array( 'recL0000000000001' ), 'Accessibility needs' => 'HELD-MARKER-ACCESS', 'Notes' => 'HELD-MARKER-NOTES' ) ),
			srow( 7702, array( 'Email' => 'tick.two@example.org', 'Status' => 'Graduate', 'Full Name' => 'Student B', 'Students Reports' => array( rid( 'R', 7702 ) ) ) ),
			srow( 7703, array( 'Email' => 'tick.three@example.org', 'Status' => 'Designer Track', 'Full Name' => 'Student C', 'Students Reports' => array( rid( 'R', 7703 ) ) ) ),
		),
		'tblA16REPORTS001' => array(
			rrow( 7701, array( 'Email' => 'tick.one@example.org', 'Status' => 'Developer Track', 'Name' => 'Student A', 'Hours' => 12 ) ),
			rrow( 7702, array( 'Email' => 'tick.two@example.org', 'Status' => 'Graduate', 'Name' => 'Student B', 'Graduation date' => '2026-05-02', 'Certificate code date' => '2026-05-01', $code_b => 'CODE-MARKER-TICK' ) ),
			rrow( 7703, array( 'Email' => 'tick.three@example.org', 'Status' => 'Designer Track', 'Name' => 'Student C', 'Practical: Style Book - Screenshot' => array( array( 'id' => 'attA16FILE0000001', 'url' => 'https://v5.airtableusercontent.com/file/a16', 'filename' => 'style.png', 'type' => 'image/png', 'size' => 10 ) ) ) ),
		),
		'tblA16FEEDBACK01' => array(
			array( 'id' => rid( 'F', 7701 ), 'createdTime' => '2026-01-05T10:00:00.000Z', 'fields' => array( 'Email' => 'tick.one@example.org', 'Course' => 'Developer Track', 'F1- Overall experience so far' => 4, 'F1 - What was hardest or most confusing?' => 'HELD-MARKER-FREE' ) ),
		),
		'tblA16LANGUAGES1' => array(
			array( 'id' => 'recL0000000000001', 'createdTime' => '2026-01-05T10:00:00.000Z', 'fields' => array( 'Name' => 'Language A' ) ),
		),
	);
}

/** A fresh site and base for one fill: no posts, no runs, no staging, no lock, the files option empty. */
function a16_world() {
	fresh_site();
	foreach ( stage_names() as $name ) {
		unset( $GLOBALS['opts'][ $name ] );
	}
	unset( $GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ], $GLOBALS['opts'][ WPCPM_People_Files::OPT ] );
	$GLOBALS['a16_tables']    = a16_base();
	$GLOBALS['a16_schema']    = a16_schema();
	$GLOBALS['a16_fail']      = array();
	$GLOBALS['a16_schema_fail'] = array();
	unset( $GLOBALS['opts']['wpcpm_people_fill_code_columns'] );
	$GLOBALS['a16_page_size'] = 2;
	$GLOBALS['a16_env']       = 'local';
	unset( $GLOBALS['throw_on_option'], $GLOBALS['refuse_option'] );
	$GLOBALS['a16_at'] = new A16_Airtable();
}

/** One tick of the students fill, as the sync calls it; what it answered, or what it threw. */
function a16_tick( array &$state, $deadline = null ) {
	if ( ! method_exists( 'WPCPM_People_Fill', 'tick' ) ) {
		return 'missing';
	}
	try {
		return WPCPM_People_Fill::tick( 'students', $state, $GLOBALS['a16_at'], null === $deadline ? microtime( true ) + 18 : $deadline );
	} catch ( Throwable $e ) {
		return 'threw: ' . get_class( $e );
	}
}

/** Whether a fill's state says it is over. */
function a16_over( array $state ) {
	return isset( $state['record']['step'] ) && 'done' === $state['record']['step'];
}

/**
 * Ticks until the fill is over, answers false, waits, or 40 ticks went by: the answers, in order.
 *
 * @param array      $state    The sync's state, by reference.
 * @param float|null $deadline Each tick's deadline; null for 18 seconds on.
 * @param callable   $between  Run after each tick, with the state.
 * @return array
 */
function a16_run( array &$state, $deadline = null, $between = null ) {
	$answers = array();
	for ( $i = 0; $i < 40; $i++ ) {
		$answer    = a16_tick( $state, $deadline );
		$answers[] = $answer;
		if ( true !== $answer || a16_over( $state ) || fill_call( 'waiting', $state ) > 0 ) {
			break;
		}
		if ( is_callable( $between ) ) {
			$between( $state );
		}
	}
	return $answers;
}

/**
 * Ticks a fill to its end as time would pass: each wait is let run out (its `wait_until` set behind the clock) and
 * counted in `$GLOBALS['a16_waited']`. The answers of every tick, in order.
 *
 * @param array      $state    The sync's state, by reference.
 * @param float|null $deadline Each tick's deadline; null for 18 seconds on.
 * @param callable   $between  Run after each tick, with the state.
 * @return array
 */
function a16_drive( array &$state, $deadline = null, $between = null ) {
	$answers               = array();
	$GLOBALS['a16_waited'] = 0;
	for ( $i = 0; $i < 600; $i++ ) {
		$answer    = a16_tick( $state, $deadline );
		$answers[] = $answer;
		if ( true !== $answer || a16_over( $state ) ) {
			break;
		}
		if ( fill_call( 'waiting', $state ) > 0 ) {
			++$GLOBALS['a16_waited'];
			$state['record']['wait_until'] = time() - 1;
		}
		if ( is_callable( $between ) ) {
			$between( $state );
		}
	}
	return $answers;
}

/** The fetch_page requests the stand-in recorded: table, the offset asked, the fields named and whether a formula was. */
function a16_reads( A16_Airtable $at ) {
	$out = array();
	foreach ( $at->requests as $request ) {
		if ( 'fetch_page' === $request[0] ) {
			$out[] = array( $request[1], (string) ( $request[2]['offset'] ?? '' ), (array) ( $request[2]['fields'] ?? array() ), ! empty( $request[2]['formula'] ) );
		}
	}
	return $out;
}

/** The enrollment keys the record holds, sorted. */
function a16_keys() {
	$keys = array();
	foreach ( $GLOBALS['rows'] as $meta ) {
		if ( isset( $meta['_wpcpm_enr_key'][0] ) ) {
			$keys[] = $meta['_wpcpm_enr_key'][0];
		}
	}
	sort( $keys );
	return $keys;
}

a16_world();
// Pages a fill that died left behind, a plan it staged, and the mentors' own staging.
$GLOBALS['opts']['wpcpm_people_stage_students_7']      = array( srow( 7799, array( 'Email' => 'stale.page@example.org' ) ) );
$GLOBALS['opts']['wpcpm_people_stage_reports_5']       = array( rrow( 7799, array( 'Email' => 'stale.page@example.org' ) ) );
$GLOBALS['opts']['wpcpm_people_stage_plan_students_0'] = array( 'chunks' => 0, 'plan' => array() );
$GLOBALS['opts']['wpcpm_people_stage_mentors_0']       = array( mrow( 7798, array( 'Email' => 'staged.mentor@example.org' ) ) );
$GLOBALS['all_calls'] = array();
$a16_state            = array( 'phase' => 'record' );
$a16_first            = a16_tick( $a16_state );
ck( 'the first tick clears the pages and the plan a dead fill left, keeps the mentors\', and stages its first page with autoload off', array( $a16_first, stage_names(), $GLOBALS['autoload']['wpcpm_people_stage_students_0'] ?? 'unset' ), array( true, array( 'wpcpm_people_stage_mentors_0', 'wpcpm_people_stage_students_0' ), false ) );
ck( 'its progress is in $state[\'record\']: reading Students, page 2 next, the offset kept, one page counted', array( $a16_state['record']['step'] ?? null, $a16_state['record']['table'] ?? null, $a16_state['record']['page'] ?? null, $a16_state['record']['offset'] ?? null, $a16_state['record']['reads']['students'] ?? null ), array( 'read', 'students', 1, 'off2', array( 'rows' => 2, 'pages' => 1, 'failed' => false, 'ended' => false ) ) );
$a16_answers = a16_run( $a16_state );
ck( 'then it reads on and fills, every tick answering true, until it says the fill is over', array( array_values( array_unique( $a16_answers, SORT_REGULAR ) ), a16_over( $a16_state ) ), array( array( true ), true ) );
$a16_reads = a16_reads( $GLOBALS['a16_at'] );
ck( 'it read every page of the three tables, then the Languages names once, in order', array_map( static function ( $r ) { return $r[0] . ' ' . $r[1]; }, $a16_reads ), array( 'tblA16STUDENTS01 ', 'tblA16STUDENTS01 off2', 'tblA16REPORTS001 ', 'tblA16REPORTS001 off2', 'tblA16FEEDBACK01 ', 'tblA16LANGUAGES1 ' ) );
ck( 'every request names its fields and none carries a formula', array_values( array_unique( array_map( static function ( $r ) { return array( array() !== $r[2], $r[3] ); }, $a16_reads ), SORT_REGULAR ) ), array( array( true, false ) ) );
ck( 'no request names a HELD column', array_values( array_intersect( array_merge( ...array_map( static function ( $r ) { return $r[2]; }, $a16_reads ) ), $a16_held_all ) ), array() );
ck( 'the Students Reports requests name the two code columns of the schema, in both letter cases', array_map( static function ( $r ) { return array_values( array_filter( $r[2], static function ( $c ) { return 0 === stripos( $c, 'certificate code (' ); } ) ); }, array_slice( $a16_reads, 2, 2 ) ), array( array( $a16_code_a, $a16_code_b ), array( $a16_code_a, $a16_code_b ) ) );
ck( 'the Languages names are read by the linked table\'s first column alone', $a16_reads[5][2] ?? null, array( 'Name' ) );
ck( 'nothing but reads: no comment endpoint, no create, update or delete, no record read one by one', array_values( array_diff( array_unique( array_column( $GLOBALS['a16_at']->requests, 0 ) ), array( 'fetch_page' ) ) ), array() );
ck( 'the fill wrote the three enrollments, the code sealed, the Languages cell as its name', array( a16_keys(), isset( enrollment_of( rid( 'R', 7702 ) )['graduation']['code'] ) && 0 === strpos( enrollment_of( rid( 'R', 7702 ) )['graduation']['code'], 'sealed-v1:' ), enrollment_of( rid( 'R', 7701 ) )['registration']['Languages'] ?? null ), array( array( rid( 'R', 7701 ), rid( 'R', 7702 ), rid( 'R', 7703 ) ), true, 'Language A' ) );
ck( 'no HELD value and no code in the clear in anything written, the sync\'s state among it', strpos( json_encode( array( $GLOBALS['rows'], $GLOBALS['posts'], $GLOBALS['opts'], $a16_state ) ), 'HELD-MARKER' ) . '|' . strpos( json_encode( array( $GLOBALS['rows'], $GLOBALS['opts'], $a16_state ) ), 'CODE-MARKER' ), '|' );
$a16_run = WPCPM_People_Fill::runs()[0] ?? array();
ck( 'one run row: complete, the students group, three written, no error', array( count( WPCPM_People_Fill::runs() ), $a16_run['complete'] ?? null, $a16_run['groups'] ?? null, $a16_run['written'] ?? null, $a16_run['error'] ?? null, $a16_run['skipped'] ?? null ), array( 1, true, array( 'students' ), 3, '', false ) );
ck( 'no staging option of the students remains; the mentors\' is untouched', stage_names(), array( 'wpcpm_people_stage_mentors_0' ) );
ck( 'the fill\'s lock is let go, and the state holds no token of it', array( WPCPM_Lock::$held, (string) ( $a16_state['record']['lock'] ?? '' ) ), array( array(), '' ) );
ck( 'the file of the Students Reports row is listed; on a rehearsal copy nothing is fetched', array( array_keys( $GLOBALS['opts'][ WPCPM_People_Files::OPT ] ?? array() ), isset( $GLOBALS['all_calls']['wp_safe_remote_get'] ) ), array( array( 'attA16FILE0000001' ), false ) );
ck( 'no email, no request off the site, no account made or changed, no role changed', array_values( array_intersect( array_keys( $GLOBALS['all_calls'] ), array( 'wp_mail', 'wp_remote_get', 'wp_remote_post', 'wp_remote_request', 'wp_insert_user', 'wp_update_user', 'set_role', 'add_role', 'remove_role', 'update_user_meta' ) ) ), array() );
ck( 'waiting() of a fill that is not waiting is 0', fill_call( 'waiting', $a16_state ), 0 );
$a16_whole_state = record_state();

// Off a rehearsal copy, a file waits for the next page when the tick has less than three seconds left.
a16_world();
$GLOBALS['a16_env'] = 'production';
$GLOBALS['all_calls'] = array();
$a16_state = array( 'phase' => 'record' );
a16_run( $a16_state, microtime( true ) + 2 );
ck( 'with less than three seconds left in the tick, no file is fetched, and the fill still ends', array( isset( $GLOBALS['all_calls']['wp_safe_remote_get'] ), a16_over( $a16_state ), WPCPM_People_Fill::runs()[0]['complete'] ?? null ), array( false, true, true ) );
a16_world();
$GLOBALS['a16_env'] = 'production';
$GLOBALS['all_calls'] = array();
$a16_state = array( 'phase' => 'record' );
a16_run( $a16_state );
ck( 'with time left, the listed file is fetched after its page; one that fails is left for later and the fill goes on', array( isset( $GLOBALS['all_calls']['wp_safe_remote_get'] ), a16_over( $a16_state ), WPCPM_People_Fill::runs()[0]['complete'] ?? null ), array( true, true, true ) );

echo "\n=== A16b fix round 1: the code columns, read once at the fill's start ===\n";

/** A whole first fill, so the record holds a sealed code and a language by name; the state of the record after it. */
function a16_filled() {
	a16_world();
	$state = array( 'phase' => 'record' );
	a16_run( $state );
	$GLOBALS['a16_at'] = new A16_Airtable();
	unset( $GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ] );
	return record_state();
}

a16_world();
$a16_state = array( 'phase' => 'record' );
a16_tick( $a16_state );
ck( 'the first tick reads the code columns once, before the first page, and keeps their names in the state', array( $a16_state['record']['codes'] ?? null, $GLOBALS['a16_at']->schema_reads, $GLOBALS['a16_at']->requests[0][1] ?? null ), array( array( $a16_code_a, $a16_code_b ), 1, 'tblA16STUDENTS01' ) );
a16_run( $a16_state );
ck( 'the schema is asked once a fill, never once a page, and every Students Reports page names the kept columns', array( $GLOBALS['a16_at']->schema_reads, array_map( static function ( $r ) { return array_slice( $r[2], -2 ); }, array_values( array_filter( a16_reads( $GLOBALS['a16_at'] ), static function ( $r ) { return 'tblA16REPORTS001' === $r[0]; } ) ) ), WPCPM_People_Fill::runs()[0]['complete'] ?? null ), array( 1, array( array( $a16_code_a, $a16_code_b ), array( $a16_code_a, $a16_code_b ) ), true ) );
$a16_at = new A16_Airtable();
$GLOBALS['a16_tables']['tblA16REPORTS001'] = a16_base()['tblA16REPORTS001'];
$a16_page = fill_call( 'read_page', $a16_at, 'reports', '', array( $a16_code_b ) );
ck( 'read_page() given the code columns names those and asks no schema', array( array_slice( $a16_at->requests[0][2]['fields'] ?? array(), -1 ), $a16_at->schema_reads ), array( array( $a16_code_b ), 0 ) );
$a16_page = fill_call( 'read_page', $a16_at, 'reports', '', array() );
ck( 'given none, it names no code column and asks no schema', array( array_values( array_filter( $a16_at->requests[1][2]['fields'] ?? array( 'missing' ), static function ( $c ) { return 0 === stripos( $c, 'certificate code (' ); } ) ), $a16_at->schema_reads ), array( array(), 0 ) );

$a16_codes_lost = 'The certificate code columns could not be read from Airtable, so nothing was written.';
$a16_before     = a16_filled();
$a16_sealed     = enrollment_of( rid( 'R', 7702 ) )['graduation']['code'] ?? null;
$GLOBALS['a16_schema'] = new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 403): no scope', array( 'status' => 403 ) );
$a16_state   = array( 'phase' => 'record' );
$a16_answers = a16_run( $a16_state );
$a16_run     = WPCPM_People_Fill::runs()[0] ?? array();
ck( 'a schema read that will not mend: the fill ends incomplete before any page is read, Students Reports short, with its sentence', array( array_values( array_unique( $a16_answers, SORT_REGULAR ) ), a16_over( $a16_state ), a16_reads( $GLOBALS['a16_at'] ), $a16_run['complete'] ?? null, $a16_run['short'] ?? null, $a16_run['error'] ?? null ), array( array( true ), true, array(), false, array( 'reports' ), $a16_codes_lost ) );
ck( 'nothing is written: the record and its sealed code are as they were, the staging cleared, the lock let go', array( record_state() == $a16_before, is_string( $a16_sealed ) && ( enrollment_of( rid( 'R', 7702 ) )['graduation']['code'] ?? null ) === $a16_sealed, stage_names(), WPCPM_Lock::$held ), array( true, true, array(), array() ) );

a16_filled();
$GLOBALS['a16_schema'] = array( 'tblOTHERTABLE001' => a16_schema()['tblA16REPORTS001'] );
$a16_state             = array( 'phase' => 'record' );
a16_run( $a16_state );
ck( 'a schema that does not hold the report table: the same', array( a16_over( $a16_state ), a16_reads( $GLOBALS['a16_at'] ), WPCPM_People_Fill::runs()[0]['short'] ?? null, WPCPM_People_Fill::runs()[0]['error'] ?? null, record_state() == $a16_before ), array( true, array(), array( 'reports' ), $a16_codes_lost, true ) );

a16_world();
$GLOBALS['a16_schema_fail'] = array( new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable asked us to wait 30 seconds before sending more requests.', array( 'status' => 429, 'retry_after' => 30 ) ) );
$a16_state                  = array( 'phase' => 'record' );
a16_run( $a16_state );
ck( 'a schema read the sync would retry waits, counted among the five, no page read', array( fill_call( 'waiting', $a16_state ) > time(), $a16_state['record']['waits'] ?? null, a16_reads( $GLOBALS['a16_at'] ) ), array( true, 1, array() ) );
$a16_state['record']['wait_until'] = time() - 1;
a16_run( $a16_state );
ck( 'and once the time is past the codes are read and the fill ends complete, as an unbroken one', array( $a16_state['record']['codes'] ?? null, WPCPM_People_Fill::runs()[0]['complete'] ?? null, record_state() == $a16_whole_state ), array( array( $a16_code_a, $a16_code_b ), true, true ) );

a16_world();
$GLOBALS['a16_schema']['tblA16REPORTS001']['columns'] = array( 'Name' => array( 'type' => 'singleLineText', 'options' => array() ) );
$a16_state = array( 'phase' => 'record' );
a16_run( $a16_state );
ck( 'a schema that holds the report table and no code column at all: the fill ends incomplete before any page, reports short', array( a16_over( $a16_state ), a16_reads( $GLOBALS['a16_at'] ), WPCPM_People_Fill::runs()[0]['short'] ?? null, WPCPM_People_Fill::runs()[0]['error'] ?? null, a16_keys() ), array( true, array(), array( 'reports' ), $a16_codes_lost, array() ) );

echo "\n=== A16b fix round 1: the names of the linked rows ===\n";

$a16_links_lost = 'The names of the linked rows could not be read from Airtable, so nothing was written.';
$a16_before     = a16_filled();
$GLOBALS['a16_fail']['tblA16LANGUAGES1@'] = array( new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 403): no access', array( 'status' => 403 ) ) );
$a16_state = array( 'phase' => 'record' );
a16_run( $a16_state );
$a16_run = WPCPM_People_Fill::runs()[0] ?? array();
ck( 'a links read that will not mend: the fill ends incomplete, no table short, with its sentence', array( a16_over( $a16_state ), $a16_run['complete'] ?? null, $a16_run['short'] ?? null, $a16_run['error'] ?? null ), array( true, false, array(), $a16_links_lost ) );
ck( 'nothing is written: every language is still its name', array( record_state() == $a16_before, enrollment_of( rid( 'R', 7701 ) )['registration']['Languages'] ?? null, stage_names(), WPCPM_Lock::$held ), array( true, 'Language A', array(), array() ) );

a16_filled();
$GLOBALS['a16_schema']['tblA16STUDENTS01']['columns']['Languages']['options'] = array();
$a16_state = array( 'phase' => 'record' );
a16_run( $a16_state );
ck( 'a schema that does not say where a link column points: the same, found at the codes step, before any page is read', array( a16_over( $a16_state ), WPCPM_People_Fill::runs()[0]['error'] ?? null, WPCPM_People_Fill::runs()[0]['short'] ?? null, record_state() == $a16_before, a16_reads( $GLOBALS['a16_at'] ) ), array( true, $a16_links_lost, array(), true, array() ) );

a16_world();
$GLOBALS['a16_fail']['tblA16LANGUAGES1@'] = array( new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable asked us to wait 30 seconds before sending more requests.', array( 'status' => 429, 'retry_after' => 30 ) ) );
$a16_state = array( 'phase' => 'record' );
a16_run( $a16_state );
ck( 'a links read the sync would retry waits at the links step', array( fill_call( 'waiting', $a16_state ) > time(), $a16_state['record']['step'] ?? null ), array( true, 'links' ) );
$a16_state['record']['wait_until'] = time() - 1;
a16_run( $a16_state );
ck( 'and then reads the names and the fill ends complete, as an unbroken one', array( WPCPM_People_Fill::runs()[0]['complete'] ?? null, record_state() == $a16_whole_state ), array( true, true ) );

a16_world();
$GLOBALS['a16_tables']['tblA16LANGUAGES1'] = array();
$a16_state = array( 'phase' => 'record' );
a16_run( $a16_state );
ck( 'a linked row deleted in Airtable: its ID is kept, and the fill ends complete', array( WPCPM_People_Fill::runs()[0]['complete'] ?? null, enrollment_of( rid( 'R', 7701 ) )['registration']['Languages'] ?? null ), array( true, 'recL0000000000001' ) );

echo "\n=== A16b: tick(), a refused read ===\n";

a16_world();
$GLOBALS['a16_fail']['tblA16REPORTS001@off2'] = array( new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable asked us to wait 30 seconds before sending more requests.', array( 'status' => 429, 'retry_after' => 30 ) ) );
$a16_state   = array( 'phase' => 'record' );
$a16_answers = a16_run( $a16_state );
$a16_wait    = fill_call( 'waiting', $a16_state );
ck( 'a 429 on a Students Reports page: the tick answers true, never a WP_Error, and the fill waits until then', array( end( $a16_answers ), $a16_wait >= time() + 29 && $a16_wait <= time() + 31, (int) ( $a16_state['record']['wait_until'] ?? 0 ) === $a16_wait, a16_over( $a16_state ) ), array( true, true, true, false ) );
$a16_count = count( $GLOBALS['a16_at']->requests );
ck( 'a tick while it waits asks nothing of Airtable and answers true', array( a16_tick( $a16_state ), count( $GLOBALS['a16_at']->requests ) - $a16_count ), array( true, 0 ) );
$a16_state['record']['wait_until'] = time() - 1;
ck( 'once the time is past, waiting() is 0', fill_call( 'waiting', $a16_state ), 0 );
a16_run( $a16_state );
$a16_reads = a16_reads( $GLOBALS['a16_at'] );
ck( 'the read resumes at that page, and the fill ends complete, as one with no wait would', array( array_map( static function ( $r ) { return $r[0] . ' ' . $r[1]; }, $a16_reads ), a16_over( $a16_state ), WPCPM_People_Fill::runs()[0]['complete'] ?? null, record_state() == $a16_whole_state ), array( array( 'tblA16STUDENTS01 ', 'tblA16STUDENTS01 off2', 'tblA16REPORTS001 ', 'tblA16REPORTS001 off2', 'tblA16REPORTS001 off2', 'tblA16FEEDBACK01 ', 'tblA16LANGUAGES1 ' ), true, true, true ) );

a16_world();
$GLOBALS['a16_fail']['tblA16REPORTS001@off2'] = array_fill( 0, 6, new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable asked us to wait 30 seconds before sending more requests.', array( 'status' => 429, 'retry_after' => 30 ) ) );
$a16_state = array( 'phase' => 'record' );
$a16_waits = 0;
for ( $i = 0; $i < 12 && ! a16_over( $a16_state ); $i++ ) {
	a16_run( $a16_state );
	if ( fill_call( 'waiting', $a16_state ) > 0 ) {
		++$a16_waits;
		$a16_state['record']['wait_until'] = time() - 1;
	}
}
ck( 'at most five waits in one fill: the sixth refusal ends it incomplete, Students Reports and the unread Feedback short, nothing written', array( $a16_waits, a16_over( $a16_state ), WPCPM_People_Fill::runs()[0]['complete'] ?? null, WPCPM_People_Fill::runs()[0]['short'] ?? null, a16_keys() ), array( 5, true, false, array( 'reports', 'feedback' ), array() ) );

a16_world();
$a16_403 = 'Airtable request failed (HTTP 403): INVALID_PERMISSIONS Check that the token has the "data.records:read" scope and access to this base.';
$GLOBALS['a16_fail']['tblA16REPORTS001@off2'] = array( new WP_Error( 'wpcpm_airtable_error', $a16_403, array( 'status' => 403, 'error_type' => 'INVALID_PERMISSIONS' ) ) );
$a16_state   = array( 'phase' => 'record' );
$a16_answers = a16_run( $a16_state );
$a16_run     = WPCPM_People_Fill::runs()[0] ?? array();
ck( 'a 403: no wait; the fill ends incomplete, every tick answering true', array( array_values( array_unique( $a16_answers, SORT_REGULAR ) ), a16_over( $a16_state ), $a16_run['complete'] ?? null, $a16_run['short'] ?? null ), array( array( true ), true, false, array( 'reports', 'feedback' ) ) );
ck( 'its error is in the fill\'s run row', $a16_run['error'] ?? null, $a16_403 );
ck( 'no enrollment written, the staging cleared, the lock let go', array( a16_keys(), stage_names(), WPCPM_Lock::$held ), array( array(), array(), array() ) );

a16_world();
$a16_expired = new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 422): LIST_RECORDS_ITERATOR_NOT_AVAILABLE', array( 'status' => 422, 'error_type' => 'LIST_RECORDS_ITERATOR_NOT_AVAILABLE' ) );
$GLOBALS['a16_fail']['tblA16STUDENTS01@off2'] = array( $a16_expired );
$a16_state = array( 'phase' => 'record' );
$a16_restarted = false;
a16_run(
	$a16_state,
	null,
	static function ( array $state ) use ( &$a16_restarted ) {
		// Between the restart and the next page: the table's pages of the first try are gone.
		if ( 'students' === ( $state['record']['table'] ?? '' ) && 0 === ( $state['record']['page'] ?? -1 ) && ! $a16_restarted ) {
			$a16_restarted = stage_names();
		}
	}
);
ck( 'a page offset Airtable no longer honors: that table is read again from its first page, its staged pages replaced', array( array_map( static function ( $r ) { return $r[0] . ' ' . $r[1]; }, array_slice( a16_reads( $GLOBALS['a16_at'] ), 0, 4 ) ), $a16_restarted, $a16_state['record']['reads']['students'] ?? null ), array( array( 'tblA16STUDENTS01 ', 'tblA16STUDENTS01 off2', 'tblA16STUDENTS01 ', 'tblA16STUDENTS01 off2' ), array(), array( 'rows' => 3, 'pages' => 2, 'failed' => false, 'ended' => true ) ) );
ck( 'and the fill ends complete, as an unbroken one', array( WPCPM_People_Fill::runs()[0]['complete'] ?? null, record_state() == $a16_whole_state ), array( true, true ) );
a16_world();
$GLOBALS['a16_fail']['tblA16STUDENTS01@off2'] = array( $a16_expired, $a16_expired, $a16_expired );
$a16_state = array( 'phase' => 'record' );
a16_run( $a16_state );
ck( 'at most twice: the third ends the fill incomplete, Students and the tables not read short', array( count( array_filter( a16_reads( $GLOBALS['a16_at'] ), static function ( $r ) { return 'tblA16STUDENTS01' === $r[0] && '' === $r[1]; } ) ), a16_over( $a16_state ), WPCPM_People_Fill::runs()[0]['short'] ?? null, a16_keys() ), array( 3, true, array( 'students', 'reports', 'feedback' ), array() ) );

echo "\n=== A16b: tick(), a read that ends short, and a page lost between two ticks ===\n";

// A first fill writes the three enrollments; then the base gives one report row of the three: fewer than half.
a16_world();
$a16_state = array( 'phase' => 'record' );
a16_run( $a16_state );
$a16_before = record_state();
$GLOBALS['a16_tables']['tblA16REPORTS001'] = array_slice( $GLOBALS['a16_tables']['tblA16REPORTS001'], 0, 1 );
$GLOBALS['a16_at']                         = new A16_Airtable();
unset( $GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ] ); // The second fill starts in the same second; one row per fill.
$a16_state                                 = array( 'phase' => 'record' );
a16_run( $a16_state );
$a16_run = WPCPM_People_Fill::runs()[0] ?? array();
ck( 'the half rule: nothing planned, nothing written, the run row names Students Reports', array( a16_over( $a16_state ), $a16_run['complete'] ?? null, $a16_run['short'] ?? null, $a16_run['written'] ?? null, record_state() == $a16_before ), array( true, false, array( 'reports' ), 0, true ) );
ck( 'with complete()\'s sentence as its error', $a16_run['error'] ?? null, 'The fill read Students Reports short, so nothing was written and nothing was marked gone. The next fill reads it again.' );

a16_world();
$a16_state = array( 'phase' => 'record' );
a16_run(
	$a16_state,
	null,
	static function ( array $state ) {
		// Once the reads are in: a page of Students Reports is lost from the staging.
		if ( 'read' !== ( $state['record']['step'] ?? '' ) ) {
			unset( $GLOBALS['opts']['wpcpm_people_stage_reports_1'] );
		}
	}
);
$a16_run = WPCPM_People_Fill::runs()[0] ?? array();
ck( 'a page lost between two ticks: that table is short, nothing planned or written', array( a16_over( $a16_state ), $a16_run['complete'] ?? null, $a16_run['short'] ?? null, a16_keys(), stage_names() ), array( true, false, array( 'reports' ), array(), array() ) );

echo "\n=== A16b: tick(), another fill holding the lock ===\n";

a16_world();
$a16_state = array( 'phase' => 'record' );
$a16_other = '1900099999';
$a16_answers = a16_drive(
	$a16_state,
	null,
	static function ( array $state ) use ( $a16_other ) {
		if ( 'read' !== ( $state['record']['step'] ?? '' ) && ! isset( WPCPM_Lock::$held['wpcpm_people_fill'] ) ) {
			WPCPM_Lock::$held['wpcpm_people_fill'] = $a16_other;
		}
	}
);
$a16_run = WPCPM_People_Fill::runs()[0] ?? array();
ck( 'held by another fill at the plan step: the fill waits once for it, then, held again, the tick answers false and the fill is over', array( $GLOBALS['a16_waited'], end( $a16_answers ), a16_over( $a16_state ) ), array( 1, false, true ) );
ck( 'a skipped run row; nothing written; the staging cleared; the other fill\'s lock kept', array( $a16_run['skipped'] ?? null, $a16_run['complete'] ?? null, a16_keys(), stage_names(), WPCPM_Lock::$held ), array( true, false, array(), array(), array( 'wpcpm_people_fill' => $a16_other ) ) );
ck( 'a skipped run row carries no error: the move card has its own sentence for a skipped fill', $a16_run['error'] ?? null, '' );

echo "\n=== A16b: tick(), the lock across apply slices ===\n";

// One unit a tick (a deadline already past), the lock let run out between two ticks with nobody holding it.
a16_world();
$a16_state  = array( 'phase' => 'record' );
$a16_lapsed = 0;
$a16_apply  = 0;
a16_run(
	$a16_state,
	microtime( true ) - 1,
	static function ( array $state ) use ( &$a16_lapsed, &$a16_apply ) {
		if ( 'apply' === ( $state['record']['step'] ?? '' ) ) {
			++$a16_apply;
			if ( 2 === $a16_apply ) {
				WPCPM_Lock::$held = array();
				++$a16_lapsed;
			}
		}
	}
);
$a16_extends = array_values( array_filter( WPCPM_Lock::$takes, static function ( $t ) { return 'wpcpm_people_fill' === $t['name']; } ) );
ck( 'apply took several ticks, the lock ran out once, and was taken again', array( $a16_apply >= 3, $a16_lapsed, count( $a16_extends ) ), array( true, 1, 2 ) );
ck( 'and the ticks wrote what one fill in one go does', array( a16_over( $a16_state ), WPCPM_People_Fill::runs()[0]['complete'] ?? null, WPCPM_People_Fill::runs()[0]['written'] ?? null, record_state() == $a16_whole_state ), array( true, true, 3, true ) );

a16_world();
$a16_state = array( 'phase' => 'record' );
$a16_apply = 0;
$a16_answers = a16_drive(
	$a16_state,
	microtime( true ) - 1,
	static function ( array $state ) use ( &$a16_apply, $a16_other ) {
		if ( 'apply' === ( $state['record']['step'] ?? '' ) && 2 === ++$a16_apply ) {
			WPCPM_Lock::$held = array( 'wpcpm_people_fill' => $a16_other );
		}
	}
);
$a16_run = WPCPM_People_Fill::runs()[0] ?? array();
ck( 'the lock taken by another between two apply ticks: the fill waits once for it, then the tick answers false and the fill ends', array( $GLOBALS['a16_waited'], end( $a16_answers ), a16_over( $a16_state ) ), array( 1, false, true ) );
ck( 'its run row says what was written so far and that a fill was running; the staging cleared', array( $a16_run['written'] ?? null, $a16_run['error'] ?? null, $a16_run['complete'] ?? null, stage_names(), WPCPM_Lock::$held ), array( count( a16_keys() ), 'A fill was running.', false, array(), array( 'wpcpm_people_fill' => $a16_other ) ) );

echo "\n=== A16b: tick(), the steps that end a fill with a fixed error ===\n";

/** Run a fill to its end with a fault arranged; its run row, whether the tick threw, and what is left. */
function a16_fault( $arrange ) {
	a16_world();
	$state   = array( 'phase' => 'record' );
	$answers = a16_run( $state, null, $arrange );
	unset( $GLOBALS['throw_on_option'], $GLOBALS['refuse_option'] );
	$run = WPCPM_People_Fill::runs()[0] ?? array();
	return array( array_values( array_filter( $answers, 'is_string' ) ), a16_over( $state ), $run['error'] ?? null, $run['complete'] ?? null, a16_keys(), stage_names(), WPCPM_Lock::$held );
}

ck( 'stage_plan() refused: the fill ends with its error, nothing applied, the staging cleared, the lock let go',
	a16_fault( static function ( array $state ) { if ( 'links' === ( $state['record']['step'] ?? '' ) || 'plan' === ( $state['record']['step'] ?? '' ) ) { $GLOBALS['refuse_option'] = 'wpcpm_people_stage_plan_students_0'; } } ),
	array( array(), true, 'The plan could not be kept between two steps.', false, array(), array(), array() ) );
ck( 'the staged plan gone at the apply step: the same',
	a16_fault( static function ( array $state ) { if ( 'apply' === ( $state['record']['step'] ?? '' ) ) { unset( $GLOBALS['opts']['wpcpm_people_stage_plan_students_0'] ); } } ),
	array( array(), true, 'The plan could not be kept between two steps.', false, array(), array(), array() ) );
ck( 'a throw inside a step (a page\'s staging write dies): nothing thrown, the fill ends with the fixed error, never the throwable\'s message',
	a16_fault( static function ( array $state ) { $GLOBALS['throw_on_option'] = 'wpcpm_people_stage_reports_0'; } ),
	array( array(), true, 'The fill stopped on a site error.', false, array(), array(), array() ) );
ck( 'a throw once the lock is held (in the plan\'s staging): the lock is let go all the same',
	a16_fault( static function ( array $state ) { if ( 'read' !== ( $state['record']['step'] ?? '' ) ) { $GLOBALS['throw_on_option'] = 'wpcpm_people_stage_plan_students_0'; } } ),
	array( array(), true, 'The fill stopped on a site error.', false, array(), array(), array() ) );
ck( 'and no run row holds a throwable\'s words', strpos( serialize( $GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ] ?? array() ), 'The request died' ), false );

echo "\n=== A16b: waiting() ===\n";

ck( 'waiting() answers wait_until while it is in the future, else 0', array( (int) fill_call( 'waiting', array( 'record' => array( 'wait_until' => time() + 50 ) ) ) - time(), fill_call( 'waiting', array( 'record' => array( 'wait_until' => time() - 5 ) ) ), fill_call( 'waiting', array() ) ), array( 50, 0, 0 ) );

echo "\n=== A16b fix round 2: a slice played twice ends the fill once ===\n";

/** Run a fill until $stop( $state ) holds, one unit an apply tick; the state, and the state before the last tick. */
function a16_until( callable $stop ) {
	$state  = array( 'phase' => 'record' );
	$before = $state;
	for ( $i = 0; $i < 60 && ! $stop( $state ) && ! a16_over( $state ); $i++ ) {
		$before = $state;
		a16_tick( $state, microtime( true ) - 1 );
	}
	return array( $state, $before );
}

// The closing apply slice, its state never stored, played again from the state before it.
a16_world();
list( $a16_state, $a16_before ) = a16_until( 'a16_over' );
$a16_handed = count( WPCPM_People_Parity::$handed );
$a16_rows   = WPCPM_People_Fill::runs();
$a16_state  = $a16_before;
$a16_again  = a16_tick( $a16_state, microtime( true ) - 1 );
ck( 'the closing slice replayed: one run row, the complete one, and no report built again', array( $a16_again, a16_over( $a16_state ), count( WPCPM_People_Fill::runs() ), WPCPM_People_Fill::runs() === $a16_rows, $a16_rows[0]['complete'] ?? null, count( WPCPM_People_Parity::$handed ) - $a16_handed ), array( true, true, 1, true, true, 0 ) );
ck( 'and the record is the unbroken fill\'s, the staging cleared, no lock left', array( record_state() == $a16_whole_state, stage_names(), WPCPM_Lock::$held ), array( true, array(), array() ) );
$a16_row = WPCPM_People_Fill::runs()[0];
$GLOBALS['opts']['wpcpm_people_stage_students_4'] = array();
ck( 'close() of a fill whose row is stored answers that row, stores nothing, and clears what its facts say is staged', array( fill_call( 'close', array(), array( 'started' => $a16_row['started'], 'groups' => array( 'students' ), 'error' => 'Something else.', 'staged' => true ) ) === $a16_row, count( WPCPM_People_Fill::runs() ), stage_names() ), array( true, 1, array() ) );
fill_call( 'close', array(), array( 'started' => $a16_row['started'], 'groups' => array( 'mentors' ), 'error' => 'Another group.' ) );
ck( 'a row of the same start for another group is a fill of its own', count( WPCPM_People_Fill::runs() ), 2 );

// The plan slice, its state never stored: the replay finds the lock held by that lost slice, waits once, and goes on.
a16_world();
list( $a16_state, $a16_before ) = a16_until( static function ( array $state ) { return 'apply' === ( $state['record']['step'] ?? '' ); } );
$a16_state = $a16_before;
$a16_lost  = WPCPM_Lock::$held['wpcpm_people_fill'] ?? '';
a16_tick( $a16_state );
// The stand-in's tokens are fixed far-future numbers, so the wait meets its cap of the lock's ordinary time (fix round 2 of A17b).
ck( 'the plan slice replayed: its lock is held by the lost slice, so the fill waits once, until just after that lock runs out, two minutes at most', array( '' !== $a16_lost, $a16_state['record']['step'] ?? null, in_array( (int) ( $a16_state['record']['wait_until'] ?? 0 ), array( min( (int) $a16_lost + 1, time() + 121 ), min( (int) $a16_lost + 1, time() + 120 ) ), true ), $a16_state['record']['waits'] ?? null ), array( true, 'plan', true, 1 ) );
WPCPM_Lock::$held['wpcpm_people_fill'] = (string) ( time() - 1 );
a16_drive( $a16_state );
ck( 'once it ran out, the replay plans again and ends complete, as an unbroken fill', array( a16_over( $a16_state ), WPCPM_People_Fill::runs()[0]['complete'] ?? null, count( WPCPM_People_Fill::runs() ), record_state() == $a16_whole_state, WPCPM_Lock::$held ), array( true, true, 1, true, array() ) );

// An apply slice, its state never stored: the replay holds the token one behind the row's.
a16_world();
$a16_applies = 0;
list( $a16_state, $a16_before ) = a16_until( static function ( array $state ) use ( &$a16_applies ) { return 'apply' === ( $state['record']['step'] ?? '' ) && 2 === ++$a16_applies; } );
$a16_state = $a16_before;
a16_tick( $a16_state, microtime( true ) - 1 );
ck( 'an apply slice replayed with the token one behind: the fill waits once for the lock', array( $a16_state['record']['step'] ?? null, fill_call( 'waiting', $a16_state ) > 0, a16_over( $a16_state ) ), array( 'apply', true, false ) );
WPCPM_Lock::$held['wpcpm_people_fill'] = (string) ( time() - 1 );
a16_drive( $a16_state, microtime( true ) - 1 );
ck( 'then takes it again and ends complete, as an unbroken fill', array( a16_over( $a16_state ), WPCPM_People_Fill::runs()[0]['complete'] ?? null, record_state() == $a16_whole_state, WPCPM_Lock::$held ), array( true, true, true, array() ) );

echo "\n=== A16b fix round 2: a newer fill, a slice that goes nowhere, a read past its pages ===\n";

a16_world();
$a16_applies = 0;
list( $a16_state ) = a16_until( static function ( array $state ) use ( &$a16_applies ) { return 'apply' === ( $state['record']['step'] ?? '' ) && 2 === ++$a16_applies; } );
// The lock ran out, and meanwhile a newer fill of the students wrote the record and ended.
WPCPM_Lock::$held = array();
$GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ] = array( array( 'started' => (int) $a16_state['record']['started'] + 10, 'finished' => (int) $a16_state['record']['started'] + 20, 'groups' => array( 'students' ), 'complete' => true, 'short' => array(), 'written' => 3, 'unchanged' => 0, 'error' => '', 'skipped' => false ) );
$a16_keys_before = a16_keys();
$a16_started     = (int) $a16_state['record']['started'];
a16_drive( $a16_state, microtime( true ) - 1 );
$a16_run = array_values( array_filter( WPCPM_People_Fill::runs(), static function ( $r ) use ( $a16_started ) { return $a16_started === $r['started']; } ) )[0] ?? array(); // The newer fill's row is first.
ck( 'the lock taken again after a newer fill wrote: the fill ends with what it wrote and says why, writing nothing more', array( a16_over( $a16_state ), $a16_run['error'] ?? null, $a16_run['written'] ?? null, a16_keys() === $a16_keys_before, count( WPCPM_People_Fill::runs() ), WPCPM_Lock::$held ), array( true, 'A newer fill wrote the record, so this one stopped.', count( $a16_keys_before ), true, 2, array() ) );

a16_world();
list( $a16_state ) = a16_until( static function ( array $state ) { return 'apply' === ( $state['record']['step'] ?? '' ); } );
WPCPM_Lock::$until_lies = 100; // Every apply() call finds its lock gone.
$a16_answers = a16_drive( $a16_state );
WPCPM_Lock::$until_lies = 0;
$a16_run = WPCPM_People_Fill::runs()[0] ?? array();
ck( 'two apply slices in a row refused for the lock with the cursor unchanged end the fill: a fill was running', array( count( $a16_answers ), a16_over( $a16_state ), $a16_run['error'] ?? null, a16_keys(), WPCPM_Lock::$held ), array( 2, true, 'A fill was running.', array(), array() ) );

a16_world();
list( $a16_state ) = a16_until( static function ( array $state ) { return 'apply' === ( $state['record']['step'] ?? '' ); } );
WPCPM_Lock::$until_lies = 1; // One apply() call finds its lock gone; the next goes on.
a16_drive( $a16_state );
$a16_run = WPCPM_People_Fill::runs()[0] ?? array();
$a16_plan = end( WPCPM_People_Parity::$handed );
ck( 'a lock lost inside one apply slice, the fill then going on: no refusal row, and not the run\'s error', array( $a16_run['complete'] ?? null, $a16_run['error'] ?? null, array_values( array_filter( array_column( (array) ( $a16_plan['problems'] ?? array() ), 'case' ), static function ( $c ) { return in_array( $c, array( 'not_written', 'two_posts' ), true ); } ) ), record_state() == $a16_whole_state ), array( true, '', array(), true ) );

a16_world();
$GLOBALS['a16_page_size'] = 1;
$GLOBALS['a16_tables']['tblA16STUDENTS01'] = array();
for ( $i = 0; $i < 401; $i++ ) {
	$GLOBALS['a16_tables']['tblA16STUDENTS01'][] = srow( 9000 + $i, array( 'Email' => sprintf( 'many.%d@example.org', $i ) ) );
}
$a16_state = array( 'phase' => 'record' );
a16_drive( $a16_state );
$a16_run = WPCPM_People_Fill::runs()[0] ?? array();
ck( 'a table read past 400 pages is marked failed: the fill ends incomplete, Students short, nothing written', array( count( a16_reads( $GLOBALS['a16_at'] ) ), a16_over( $a16_state ), $a16_run['complete'] ?? null, $a16_run['short'] ?? null, a16_keys() ), array( 400, true, false, array( 'students', 'reports', 'feedback' ), array() ) );

echo "\n=== A16b fix round 2: close() clears when its row cannot be stored ===\n";

a16_world();
list( $a16_state ) = a16_until( static function ( array $state ) { return 'apply' === ( $state['record']['step'] ?? '' ); } );
$GLOBALS['throw_on_option'] = WPCPM_People_Fill::OPT_RUNS;
$a16_answers = a16_drive( $a16_state );
unset( $GLOBALS['throw_on_option'] );
ck( 'a throw on the run rows\' option: nothing thrown, the fill over, the staging cleared, the lock let go', array( array_values( array_filter( $a16_answers, 'is_string' ) ), a16_over( $a16_state ), stage_names(), WPCPM_Lock::$held ), array( array(), true, array(), array() ) );
fill_call( 'stage', 'students', 3, array( srow( 7790, array( 'Email' => 'left.page@example.org' ) ) ) );
$GLOBALS['throw_on_option'] = WPCPM_People_Fill::OPT_RUNS;
try {
	$a16_close = fill_call( 'close', array(), array( 'started' => time(), 'groups' => array( 'students' ), 'error' => 'Something.', 'staged' => true ) );
} catch ( Throwable $e ) {
	$a16_close = 'threw';
}
unset( $GLOBALS['throw_on_option'] );
ck( 'close() itself: a throw storing its row is caught, and its staging cleared all the same', array( is_array( $a16_close ), stage_names() ), array( true, array() ) );

echo "\n=== A16b fix round 2: the edges ===\n";

// A 403 while another fill holds the lock: no lock asked, no context read, the read's own error kept.
a16_world();
WPCPM_Lock::$held['wpcpm_people_fill'] = '1900099999';
$GLOBALS['a16_fail']['tblA16REPORTS001@off2'] = array( new WP_Error( 'wpcpm_airtable_error', $a16_403, array( 'status' => 403, 'error_type' => 'INVALID_PERMISSIONS' ) ) );
$a16_state = array( 'phase' => 'record' );
WPCPM_Lock::$takes = array();
a16_drive( $a16_state );
$a16_run = WPCPM_People_Fill::runs()[0] ?? array();
ck( 'a read that failed ends the fill from the read step: no lock taken, not skipped, its error kept, the other lock untouched', array( count( WPCPM_Lock::$takes ), $a16_run['skipped'] ?? null, $a16_run['error'] ?? null, $a16_run['short'] ?? null, WPCPM_Lock::$held ), array( 0, false, $a16_403, array( 'reports', 'feedback' ), array( 'wpcpm_people_fill' => '1900099999' ) ) );

// A row Airtable serves on two pages: every page is there, so the read is whole.
a16_world();
$a16_dup = a16_base()['tblA16STUDENTS01'];
array_splice( $a16_dup, 2, 0, array( $a16_dup[1] ) );
$GLOBALS['a16_tables']['tblA16STUDENTS01'] = $a16_dup;
$a16_state = array( 'phase' => 'record' );
a16_drive( $a16_state );
ck( 'a row served on two pages does not make the read short: a lost page is judged by pages', array( $a16_state['record']['reads']['students']['rows'] ?? null, WPCPM_People_Fill::runs()[0]['complete'] ?? null, count( a16_keys() ) ), array( 4, true, 3 ) );

// A record state that lacks its keys starts the fill over, with no PHP warning.
a16_world();
$GLOBALS['opts']['wpcpm_people_stage_students_6'] = array( srow( 7796, array( 'Email' => 'old.page@example.org' ) ) );
$a16_warnings = array();
set_error_handler( static function ( $no, $text ) use ( &$a16_warnings ) { $a16_warnings[] = $text; return true; } );
$a16_state = array( 'phase' => 'record', 'record' => array( 'step' => 'apply', 'group' => 'students' ) );
a16_tick( $a16_state );
restore_error_handler();
ck( 'a record state that lacks its keys: the fill starts over from the first page, its staging cleared, no warning', array( $a16_warnings, $a16_state['record']['step'] ?? null, $a16_state['record']['table'] ?? null, $a16_state['record']['reads']['students']['pages'] ?? null, stage_names() ), array( array(), 'read', 'students', 1, array( 'wpcpm_people_stage_students_0' ) ) );
a16_drive( $a16_state );
ck( 'and ends complete, as an unbroken fill', array( WPCPM_People_Fill::runs()[0]['complete'] ?? null, record_state() == $a16_whole_state ), array( true, true ) );

// A restart of a table keeps the count of waits.
a16_world();
$GLOBALS['a16_fail']['tblA16STUDENTS01@off2'] = array( new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable asked us to wait 30 seconds before sending more requests.', array( 'status' => 429, 'retry_after' => 30 ) ), $a16_expired );
$a16_state = array( 'phase' => 'record' );
$a16_waits_at_restart = null;
a16_drive( $a16_state, null, static function ( array $state ) use ( &$a16_waits_at_restart ) { if ( null === $a16_waits_at_restart && 1 === ( $state['record']['restarts']['students'] ?? 0 ) ) { $a16_waits_at_restart = (int) ( $state['record']['waits'] ?? -1 ); } } );
ck( 'a restart of a table does not reset the count of waits', array( $a16_waits_at_restart, WPCPM_People_Fill::runs()[0]['complete'] ?? null ), array( 1, true ) );

// A 422 that is not the expired offset is a failed read, not a restart.
a16_world();
$GLOBALS['a16_fail']['tblA16STUDENTS01@off2'] = array( new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 422): INVALID_REQUEST_UNKNOWN', array( 'status' => 422, 'error_type' => 'INVALID_REQUEST_UNKNOWN' ) ) );
$a16_state = array( 'phase' => 'record' );
a16_drive( $a16_state );
ck( 'a 422 of another type is a failed read: no restart, the fill ends incomplete', array( count( array_filter( a16_reads( $GLOBALS['a16_at'] ), static function ( $r ) { return 'tblA16STUDENTS01' === $r[0] && '' === $r[1]; } ) ), $a16_state['record']['restarts'] ?? null, WPCPM_People_Fill::runs()[0]['short'] ?? null ), array( 1, array(), array( 'students', 'reports', 'feedback' ) ) );

// A sync's fill lists a record gone: the tick sets the context's complete.
a16_filled();
foreach ( array( 'tblA16STUDENTS01' => rid( 'S', 7703 ), 'tblA16REPORTS001' => rid( 'R', 7703 ) ) as $a16_table => $a16_id ) {
	$GLOBALS['a16_tables'][ $a16_table ] = array_values( array_filter( $GLOBALS['a16_tables'][ $a16_table ], static function ( $row ) use ( $a16_id ) { return $row['id'] !== $a16_id; } ) );
}
$a16_state = array( 'phase' => 'record' );
a16_drive( $a16_state );
$a16_plan = end( WPCPM_People_Parity::$handed );
ck( 'a sync\'s fill over a read that lacks a record\'s rows lists that record gone, and the fill is complete', array( WPCPM_People_Fill::runs()[0]['complete'] ?? null, $a16_plan['gone'] ?? null ), array( true, array( rid( 'R', 7703 ) ) ) );

echo "\n=== A16b fix round 3: a certificate code column gone from Airtable stops the fill ===\n";

$a16_cols_opt = 'wpcpm_people_fill_code_columns';

a16_world();
$a16_state = array( 'phase' => 'record' );
a16_run( $a16_state );
ck( 'a first fill, with no names kept, goes on and, complete, keeps the names it read, autoload off', array( WPCPM_People_Fill::runs()[0]['complete'] ?? null, $GLOBALS['opts'][ $a16_cols_opt ] ?? null, $GLOBALS['autoload'][ $a16_cols_opt ] ?? 'unset' ), array( true, array( $a16_code_a, $a16_code_b ), false ) );

/** The schema with the report table's code columns renamed: old name => new name. */
function a16_renamed( array $names ) {
	$schema = a16_schema();
	$cols   = array();
	foreach ( $schema['tblA16REPORTS001']['columns'] as $name => $col ) {
		$cols[ $names[ $name ] ?? $name ] = $col;
	}
	$schema['tblA16REPORTS001']['columns'] = $cols;
	return $schema;
}

$a16_before = a16_filled();
$a16_sealed = enrollment_of( rid( 'R', 7702 ) )['graduation']['code'] ?? null;
$GLOBALS['a16_schema'] = a16_renamed( array( $a16_code_a => 'Foundations code', $a16_code_b => 'Institution code' ) );
$a16_state = array( 'phase' => 'record' );
a16_run( $a16_state );
$a16_run = WPCPM_People_Fill::runs()[0] ?? array();
ck( 'both code columns renamed: the fill ends incomplete before any page, reports short, nothing written, the sealed code as it was', array( a16_over( $a16_state ), a16_reads( $GLOBALS['a16_at'] ), $a16_run['complete'] ?? null, $a16_run['short'] ?? null, record_state() == $a16_before, is_string( $a16_sealed ) && ( enrollment_of( rid( 'R', 7702 ) )['graduation']['code'] ?? null ) === $a16_sealed ), array( true, array(), false, array( 'reports' ), true, true ) );

a16_filled();
$GLOBALS['a16_schema'] = a16_renamed( array( $a16_code_b => 'Institution code' ) );
$a16_state = array( 'phase' => 'record' );
a16_run( $a16_state );
$a16_run = WPCPM_People_Fill::runs()[0] ?? array();
ck( 'one of two renamed: the fill ends incomplete, the sentence names it, nothing written, the kept names as they were', array( a16_over( $a16_state ), a16_reads( $GLOBALS['a16_at'] ), $a16_run['short'] ?? null, $a16_run['error'] ?? null, record_state() == $a16_before, $GLOBALS['opts'][ $a16_cols_opt ] ?? null ), array( true, array(), array( 'reports' ), 'A certificate code column read before is no longer in Airtable (' . $a16_code_b . '), so nothing was written.', true, array( $a16_code_a, $a16_code_b ) ) );

a16_filled();
$GLOBALS['a16_schema'] = a16_schema();
$GLOBALS['a16_schema']['tblA16REPORTS001']['columns']['Certificate code (New Track)'] = array( 'type' => 'singleLineText', 'options' => array() );
$a16_state = array( 'phase' => 'record' );
a16_run( $a16_state );
ck( 'a new code column goes on, and is kept once the fill closes complete', array( WPCPM_People_Fill::runs()[0]['complete'] ?? null, $GLOBALS['opts'][ $a16_cols_opt ] ?? null ), array( true, array( $a16_code_a, $a16_code_b, 'Certificate code (New Track)' ) ) );

a16_filled();
$GLOBALS['a16_schema'] = a16_schema();
$GLOBALS['a16_schema']['tblA16REPORTS001']['columns']['Certificate code (New Track)'] = array( 'type' => 'singleLineText', 'options' => array() );
$GLOBALS['a16_fail']['tblA16FEEDBACK01@'] = array( new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 403): no access', array( 'status' => 403 ) ) );
$a16_state = array( 'phase' => 'record' );
a16_run( $a16_state );
ck( 'an incomplete fill leaves the kept names as they were', array( WPCPM_People_Fill::runs()[0]['complete'] ?? null, $GLOBALS['opts'][ $a16_cols_opt ] ?? null ), array( false, array( $a16_code_a, $a16_code_b ) ) );
a16_filled();
$GLOBALS['a16_schema'] = a16_schema();
$GLOBALS['a16_schema']['tblA16REPORTS001']['columns']['Certificate code (New Track)'] = array( 'type' => 'singleLineText', 'options' => array() );
WPCPM_Lock::$held['wpcpm_people_fill'] = '1900099999';
$a16_state = array( 'phase' => 'record' );
a16_drive( $a16_state );
unset( WPCPM_Lock::$held['wpcpm_people_fill'] );
ck( 'and so does a skipped one', array( WPCPM_People_Fill::runs()[0]['skipped'] ?? null, $GLOBALS['opts'][ $a16_cols_opt ] ?? null ), array( true, array( $a16_code_a, $a16_code_b ) ) );

echo "\n=== A16b fix round 3: a start-over lets go of the old fill's lock ===\n";

a16_world();
$a16_old = (string) WPCPM_Lock::take( 'wpcpm_people_fill', 120 );
$a16_state = array( 'phase' => 'record', 'record' => array( 'step' => 'apply', 'group' => 'students', 'lock' => $a16_old ) );
a16_drive( $a16_state );
ck( 'a state not whole that holds a lock: the token is released before the start-over, and the new fill ends complete', array( WPCPM_People_Fill::runs()[0]['complete'] ?? null, WPCPM_People_Fill::runs()[0]['skipped'] ?? null, $GLOBALS['a16_waited'], WPCPM_Lock::$held ), array( true, false, 0, array() ) );

echo "\n=== A16b fix round 3: what does not stop a fill at a lock taken again ===\n";

foreach ( array( 'a skipped newer run' => array( 10, true ), 'a run of the same start' => array( 0, false ) ) as $a16_what => $a16_how ) {
	a16_world();
	$a16_applies = 0;
	list( $a16_state ) = a16_until( static function ( array $state ) use ( &$a16_applies ) { return 'apply' === ( $state['record']['step'] ?? '' ) && 2 === ++$a16_applies; } );
	WPCPM_Lock::$held = array();
	$GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ] = array( array( 'started' => (int) $a16_state['record']['started'] + $a16_how[0], 'finished' => (int) $a16_state['record']['started'] + 20, 'groups' => array( 'students' ), 'complete' => false, 'short' => array(), 'written' => 0, 'unchanged' => 0, 'error' => '', 'skipped' => $a16_how[1] ) );
	a16_drive( $a16_state, microtime( true ) - 1 );
	ck( "$a16_what does not stop a fill at a lock taken again: it writes every unit", array( a16_over( $a16_state ), a16_keys() ), array( true, array( rid( 'R', 7701 ), rid( 'R', 7702 ), rid( 'R', 7703 ) ) ) );
}

a16_world();
$a16_phase = 0;
$a16_state = array( 'phase' => 'record' );
$a16_answers = a16_drive(
	$a16_state,
	microtime( true ) - 1,
	static function ( array $state ) use ( &$a16_phase ) {
		$step = $state['record']['step'] ?? '';
		if ( 0 === $a16_phase && 'links' === $step ) {
			WPCPM_Lock::$held = array( 'wpcpm_people_fill' => '1900099999' );
			$a16_phase = 1;
		} elseif ( 1 === $a16_phase && 'plan' === $step && 1 === ( $state['record']['waits'] ?? 0 ) ) {
			WPCPM_Lock::$held = array();
			$a16_phase = 2;
		} elseif ( 2 === $a16_phase && 'apply' === $step && array() !== ( $state['record']['cursor'] ?? array() ) ) {
			WPCPM_Lock::$held = array( 'wpcpm_people_fill' => '1900099999' );
			$a16_phase = 3;
		}
	}
);
$a16_run = WPCPM_People_Fill::runs()[0] ?? array();
ck( 'a fill that waited for the lock at the plan step can wait once more at a later apply lapse: lock_waits is 0 again after the take', array( $a16_phase, $GLOBALS['a16_waited'], $a16_run['error'] ?? null ), array( 3, 2, 'A fill was running.' ) );
WPCPM_Lock::$held = array();

echo "\n=== A17a: tick() for the mentors, the mentors sync's record phase ===\n";

$a17_held = WPCPM_People_Fill::HELD['mentors'];

/** The stand-in schema with the Mentors table: its Languages column links to Languages, its Country to Countries. */
function a17_schema() {
	$schema  = a16_schema();
	$columns = array();
	foreach ( array_merge( array_values( WPCPM_People_Fill::COLUMNS['mentors'] ), array( 'Notes' ) ) as $name ) {
		$columns[ $name ] = array( 'type' => 'singleLineText', 'options' => array() );
	}
	$columns['Languages'] = array( 'type' => 'multipleRecordLinks', 'options' => array( 'linkedTableId' => 'tblA16LANGUAGES1' ) );
	$columns['Country']   = array( 'type' => 'multipleRecordLinks', 'options' => array( 'linkedTableId' => 'tblA17COUNTRIES1' ) );

	$schema['tblA16MENTORS001'] = array( 'name' => 'Mentors', 'primary' => 'Full Name', 'fields' => array(), 'columns' => $columns, 'ids' => array() );
	$schema['tblA17COUNTRIES1'] = array( 'name' => 'Countries', 'primary' => 'Country name', 'fields' => array(), 'columns' => array( 'Country name' => array( 'type' => 'singleLineText', 'options' => array() ) ), 'ids' => array() );

	return $schema;
}

/**
 * The Mentors table the record phase reads, whole (four rows, two pages): an Active mentor with one country and a
 * language, an Inactive one with two countries, a row of another Status (it makes no record, and is read all the
 * same), and an Active mentor whose country's row was deleted in Airtable; each with a HELD marker in its Notes.
 */
function a17_mentors() {
	$anything = "Anything else you\xE2\x80\x99d like us to know?";
	return array(
		mrow( 8801, array( 'Full Name' => 'Mentor A', 'Email' => 'a17.one@example.org', 'Status' => 'Active', 'Country' => array( rid( 'C', 8801 ) ), 'Languages' => array( 'recL0000000000001' ), $anything => 'Glad to help.', 'Notes' => 'HELD-MARKER-MNOTES' ) ),
		mrow( 8802, array( 'Full Name' => 'Mentor B', 'Email' => 'a17.two@example.org', 'Status' => 'Inactive', 'Country' => array( rid( 'C', 8801 ), rid( 'C', 8802 ) ), 'Languages' => array( 'recL0000000000001' ), 'Notes' => 'HELD-MARKER-MNOTES' ) ),
		mrow( 8803, array( 'Full Name' => 'Mentor C', 'Email' => 'a17.three@example.org', 'Status' => 'Vetted - positive', 'Notes' => 'HELD-MARKER-MNOTES' ) ),
		mrow( 8804, array( 'Full Name' => 'Mentor D', 'Email' => 'a17.four@example.org', 'Status' => 'Active', 'Country' => array( rid( 'C', 8809 ) ), 'Notes' => 'HELD-MARKER-MNOTES' ) ),
	);
}

/** A fresh site and base for one mentors fill: A16b's, with the Mentors and Countries tables and their schema. */
function a17_world() {
	a16_world();
	$GLOBALS['a16_tables']['tblA16MENTORS001'] = a17_mentors();
	$GLOBALS['a16_tables']['tblA17COUNTRIES1'] = array(
		array( 'id' => rid( 'C', 8801 ), 'createdTime' => '2026-01-05T10:00:00.000Z', 'fields' => array( 'Country name' => 'Country A' ) ),
		array( 'id' => rid( 'C', 8802 ), 'createdTime' => '2026-01-05T10:00:00.000Z', 'fields' => array( 'Country name' => 'Country B' ) ),
	);
	$GLOBALS['a16_schema'] = a17_schema();
}

/** One tick of the mentors fill, as the mentors sync calls it; what it answered, or what it threw. */
function a17_tick( array &$state, $deadline = null ) {
	try {
		return WPCPM_People_Fill::tick( 'mentors', $state, $GLOBALS['a16_at'], null === $deadline ? microtime( true ) + 18 : $deadline );
	} catch ( Throwable $e ) {
		return 'threw: ' . get_class( $e );
	}
}

/** Ticks a mentors fill to its end as time would pass, each wait let run out and counted in `$GLOBALS['a16_waited']`. */
function a17_drive( array &$state, $between = null ) {
	$answers               = array();
	$GLOBALS['a16_waited'] = 0;
	for ( $i = 0; $i < 200; $i++ ) {
		$answer    = a17_tick( $state );
		$answers[] = $answer;
		if ( true !== $answer || a16_over( $state ) ) {
			break;
		}
		if ( fill_call( 'waiting', $state ) > 0 ) {
			++$GLOBALS['a16_waited'];
			$state['record']['wait_until'] = time() - 1;
		}
		if ( is_callable( $between ) ) {
			$between( $state );
		}
	}
	return $answers;
}

/** A mentor record by its key, as `WPCPM_Mentor_Records::get()` reads it, or null. */
function a17_record( $n ) {
	$post = WPCPM_Mentor_Records::find_by_key( rid( 'M', $n ) );
	return $post > 0 ? WPCPM_Mentor_Records::get( $post ) : null;
}

/** The mentor records' keys, sorted. */
function a17_keys() {
	$keys = array();
	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( WPCPM_Mentor_Records::POST_TYPE === $post['type'] && isset( $GLOBALS['rows'][ $id ]['_wpcpm_mrec_key'][0] ) ) {
			$keys[] = $GLOBALS['rows'][ $id ]['_wpcpm_mrec_key'][0];
		}
	}
	sort( $keys );
	return $keys;
}

a17_world();
// Pages a mentors fill that died left behind, and the students' own staging, which a mentors fill never touches.
$GLOBALS['opts']['wpcpm_people_stage_mentors_6']       = array( mrow( 8899, array( 'Email' => 'stale.mentor@example.org', 'Status' => 'Active' ) ) );
$GLOBALS['opts']['wpcpm_people_stage_plan_mentors_0']  = array( 'chunks' => 0, 'plan' => array() );
$GLOBALS['opts']['wpcpm_people_stage_students_0']      = array( srow( 7798, array( 'Email' => 'staged.student@example.org' ) ) );
$GLOBALS['opts']['wpcpm_people_stage_plan_students_0'] = array( 'chunks' => 0, 'plan' => array() );
$a17_students_staged = array( 'wpcpm_people_stage_plan_students_0', 'wpcpm_people_stage_students_0' );
$GLOBALS['all_calls'] = array();
$a17_state            = array( 'phase' => 'record' );
$a17_first            = a17_tick( $a17_state );
ck( 'the first tick reads the schema once, clears the pages and the plan a dead mentors fill left, keeps the students\', and stages the first Mentors page with autoload off',
	array( $a17_first, $GLOBALS['a16_at']->schema_reads, stage_names(), $GLOBALS['autoload']['wpcpm_people_stage_mentors_0'] ?? 'unset', $a17_state['record']['group'] ?? null, $a17_state['record']['table'] ?? null, $a17_state['record']['page'] ?? null ),
	array( true, 1, array( 'wpcpm_people_stage_mentors_0', 'wpcpm_people_stage_plan_students_0', 'wpcpm_people_stage_students_0' ), false, 'mentors', 'mentors', 1 ) );
$a17_answers = a17_drive( $a17_state );
$a17_reads   = a16_reads( $GLOBALS['a16_at'] );
ck( 'then it reads on and fills, every tick answering true, until it says the fill is over', array( array_values( array_unique( $a17_answers, SORT_REGULAR ) ), a16_over( $a17_state ), $GLOBALS['a16_waited'] ), array( array( true ), true, 0 ) );
ck( 'it reads the Mentors table whole, every page, then the names of the linked Languages and Countries rows once each',
	array_map( static function ( $r ) { return $r[0] . ' ' . $r[1]; }, $a17_reads ),
	array( 'tblA16MENTORS001 ', 'tblA16MENTORS001 off2', 'tblA16LANGUAGES1 ', 'tblA17COUNTRIES1 ' ) );
ck( 'the Mentors requests name read_fields( \'mentors\' ), the COLUMNS of the table, and no formula: every Status is read',
	array_map( static function ( $r ) { return array( $r[2], $r[3] ); }, array_slice( $a17_reads, 0, 2 ) ),
	array_fill( 0, 2, array( fill_call( 'read_fields', 'mentors' ), false ) ) );
ck( 'each linked table is read by its first column alone, with no formula', array_map( static function ( $r ) { return array( $r[2], $r[3] ); }, array_slice( $a17_reads, 2 ) ), array( array( array( 'Name' ), false ), array( array( 'Country name' ), false ) ) );
ck( 'no request of the record phase names a HELD column', array_values( array_intersect( array_merge( ...array_map( static function ( $r ) { return $r[2]; }, $a17_reads ) ), $a17_held ) ), array() );
ck( 'nothing but reads: no comment endpoint, no create, update or delete, no record read one by one, and the schema once', array( array_values( array_diff( array_unique( array_column( $GLOBALS['a16_at']->requests, 0 ) ), array( 'fetch_page' ) ) ), $GLOBALS['a16_at']->schema_reads ), array( array(), 1 ) );
ck( 'the Active and the Inactive rows are mentor records, the row of another Status none', a17_keys(), array( rid( 'M', 8801 ), rid( 'M', 8802 ), rid( 'M', 8804 ) ) );
ck( 'the Inactive row\'s record is filled with its state, its two countries by their names joined, and its language by its name',
	array( a17_record( 8802 )['state'] ?? null, a17_record( 8802 )['country'] ?? null, a17_record( 8802 )['languages'] ?? null ),
	array( 'inactive', 'Country A, Country B', array( 'Language A' ) ) );
ck( 'the Active row\'s country and language are their names', array( a17_record( 8801 )['state'] ?? null, a17_record( 8801 )['country'] ?? null, a17_record( 8801 )['languages'] ?? null ), array( 'active', 'Country A', array( 'Language A' ) ) );
ck( 'a country whose linked row was deleted in Airtable keeps its record ID', a17_record( 8804 )['country'] ?? null, rid( 'C', 8809 ) );
ck( 'no HELD value in anything written, the sync\'s state among it', strpos( json_encode( array( $GLOBALS['rows'], $GLOBALS['posts'], $GLOBALS['opts'], $a17_state ) ), 'HELD-MARKER' ), false );
$a17_run = WPCPM_People_Fill::runs()[0] ?? array();
ck( 'one run row: complete, the mentors group, three mentor records written, no error', array( count( WPCPM_People_Fill::runs() ), $a17_run['complete'] ?? null, $a17_run['groups'] ?? null, $a17_state['record']['counts']['mentors_written'] ?? null, $a17_run['error'] ?? null, $a17_run['skipped'] ?? null ), array( 1, true, array( 'mentors' ), 3, '', false ) );
ck( 'no staging option of the mentors remains; the students\' is untouched', stage_names(), $a17_students_staged );
ck( 'the fill\'s lock is let go, and the state holds no token of it', array( WPCPM_Lock::$held, (string) ( $a17_state['record']['lock'] ?? '' ) ), array( array(), '' ) );
ck( 'a mentors fill keeps no certificate code column of its own', array_key_exists( 'wpcpm_people_fill_code_columns', $GLOBALS['opts'] ), false );
ck( 'no email, no request off the site, no account made or changed, no role changed', array_values( array_intersect( array_keys( $GLOBALS['all_calls'] ), array( 'wp_mail', 'wp_remote_get', 'wp_remote_post', 'wp_remote_request', 'wp_safe_remote_get', 'wp_insert_user', 'wp_update_user', 'set_role', 'add_role', 'remove_role', 'update_user_meta' ) ) ), array() );
$a17_whole = record_state();

// A fill again over the same base writes nothing new: every record is unchanged by its hash.
$GLOBALS['a16_at'] = new A16_Airtable();
unset( $GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ] );
$a17_state = array( 'phase' => 'record' );
a17_drive( $a17_state );
ck( 'a second fill of the same rows changes no record', array( record_state() == $a17_whole, $a17_state['record']['counts']['mentors_written'] ?? null, WPCPM_People_Fill::runs()[0]['complete'] ?? null ), array( true, 0, true ) );

$a17_links_lost = 'The names of the linked rows could not be read from Airtable, so nothing was written.';

foreach ( array( 'Countries' => 'tblA17COUNTRIES1', 'Languages' => 'tblA16LANGUAGES1' ) as $a17_name => $a17_table ) {
	a17_world();
	$GLOBALS['a16_fail'][ $a17_table . '@' ] = array( new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 403): no access', array( 'status' => 403 ) ) );
	$a17_state = array( 'phase' => 'record' );
	a17_drive( $a17_state );
	$a17_run = WPCPM_People_Fill::runs()[0] ?? array();
	ck( "a links read of $a17_name that will not mend: the fill ends incomplete with its sentence, and writes no mentor record",
		array( a16_over( $a17_state ), $a17_run['complete'] ?? null, $a17_run['short'] ?? null, $a17_run['error'] ?? null, a17_keys(), stage_names(), WPCPM_Lock::$held ),
		array( true, false, array(), $a17_links_lost, array(), array(), array() ) );
}

// Over a filled record: a links read that fails leaves every name as it was.
a17_world();
$a17_state = array( 'phase' => 'record' );
a17_drive( $a17_state );
$a17_before = record_state();
$GLOBALS['a16_at']                        = new A16_Airtable();
$GLOBALS['a16_fail']['tblA17COUNTRIES1@'] = array( new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 403): no access', array( 'status' => 403 ) ) );
unset( $GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ] );
$a17_state = array( 'phase' => 'record' );
a17_drive( $a17_state );
ck( 'over a filled record, a links read that fails writes nothing: every country is still its name', array( record_state() == $a17_before, a17_record( 8802 )['country'] ?? null, WPCPM_People_Fill::runs()[0]['error'] ?? null ), array( true, 'Country A, Country B', $a17_links_lost ) );

a17_world();
$GLOBALS['a16_schema']['tblA16MENTORS001']['columns']['Country']['options'] = array();
$a17_state = array( 'phase' => 'record' );
a17_drive( $a17_state );
ck( 'a schema that does not say where the Country column points: the fill ends at the codes step, before any page, nothing written',
	array( a16_over( $a17_state ), WPCPM_People_Fill::runs()[0]['error'] ?? null, a16_reads( $GLOBALS['a16_at'] ), a17_keys() ),
	array( true, $a17_links_lost, array(), array() ) );

a17_world();
$GLOBALS['a16_schema'] = new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 403): no scope', array( 'status' => 403 ) );
$a17_state = array( 'phase' => 'record' );
a17_drive( $a17_state );
ck( 'a schema read that will not mend: the mentors fill ends before any page, its sentence the links\', nothing written',
	array( a16_over( $a17_state ), WPCPM_People_Fill::runs()[0]['complete'] ?? null, WPCPM_People_Fill::runs()[0]['error'] ?? null, a16_reads( $GLOBALS['a16_at'] ), a17_keys() ),
	array( true, false, $a17_links_lost, array(), array() ) );

// A refused page the sync would retry waits, and the read resumes there.
a17_world();
$GLOBALS['a16_fail']['tblA16MENTORS001@off2'] = array( new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable asked us to wait 30 seconds before sending more requests.', array( 'status' => 429, 'retry_after' => 30 ) ) );
$a17_state = array( 'phase' => 'record' );
a17_drive( $a17_state );
ck( 'a 429 on the second Mentors page: the fill waits once, resumes at that page, and ends complete as an unbroken one',
	array( $GLOBALS['a16_waited'], array_map( static function ( $r ) { return $r[0] . ' ' . $r[1]; }, array_slice( a16_reads( $GLOBALS['a16_at'] ), 0, 3 ) ), WPCPM_People_Fill::runs()[0]['complete'] ?? null, record_state() == $a17_whole ),
	array( 1, array( 'tblA16MENTORS001 ', 'tblA16MENTORS001 off2', 'tblA16MENTORS001 off2' ), true, true ) );

// Another fill holding the lock (the students sync's, between two of its ticks, its staging in place): the mentors'
// fill waits once, then is skipped, and leaves the students' staging and the other fill's lock as they were.
a17_world();
$GLOBALS['opts']['wpcpm_people_stage_students_0']      = array( srow( 7797, array( 'Email' => 'beside.student@example.org' ) ) );
$GLOBALS['opts']['wpcpm_people_stage_plan_students_0'] = array( 'chunks' => 1, 'plan' => array( 'read' => 1 ) );
$GLOBALS['opts']['wpcpm_people_stage_plan_students_1'] = array( 'enrollments' => array( rid( 'R', 7797 ) => array( 'hash' => 'beside' ) ) );
$a17_beside = array_intersect_key( $GLOBALS['opts'], array_flip( array( 'wpcpm_people_stage_students_0', 'wpcpm_people_stage_plan_students_0', 'wpcpm_people_stage_plan_students_1' ) ) );
$a17_state = array( 'phase' => 'record' );
$a17_other = '1900099999';
$a17_answers = a17_drive(
	$a17_state,
	static function ( array $state ) use ( $a17_other ) {
		if ( 'plan' === ( $state['record']['step'] ?? '' ) && ! isset( WPCPM_Lock::$held['wpcpm_people_fill'] ) ) {
			WPCPM_Lock::$held['wpcpm_people_fill'] = $a17_other;
		}
	}
);
$a17_run = WPCPM_People_Fill::runs()[0] ?? array();
ck( 'held by another fill at the plan step: the mentors\' fill waits once, then, held again, the tick answers false and the fill is over',
	array( $GLOBALS['a16_waited'], end( $a17_answers ), a16_over( $a17_state ) ), array( 1, false, true ) );
ck( 'a skipped run row of the mentors; no mentor record written; the mentors\' staging cleared; the other fill\'s lock kept',
	array( $a17_run['skipped'] ?? null, $a17_run['groups'] ?? null, $a17_run['error'] ?? null, a17_keys(), WPCPM_Lock::$held ),
	array( true, array( 'mentors' ), '', array(), array( 'wpcpm_people_fill' => $a17_other ) ) );
ck( 'two fills side by side: the students\' staged page and plan chunks are as they were, value for value, and nothing of the mentors is staged',
	array( stage_names(), array_intersect_key( $GLOBALS['opts'], $a17_beside ) === $a17_beside ),
	array( array( 'wpcpm_people_stage_plan_students_0', 'wpcpm_people_stage_plan_students_1', 'wpcpm_people_stage_students_0' ), true ) );
WPCPM_Lock::$held = array();

/* ---- A17b: run(), the command that fills both groups in one process ---------- */

echo "\n=== A17b: run(), both groups to the end in one process ===\n";

// The few WordPress functions the command's part reaches, bound here so nothing above sees them: the capability of an
// account (`$GLOBALS['a17b_caps']`, user ID => capabilities) and the age of a sync's last run, said in minutes.
if ( true ) {
	function user_can( $user, $capability ) { wp_called( 'user_can' ); return in_array( $capability, $GLOBALS['a17b_caps'][ (int) ( is_object( $user ) ? $user->ID : $user ) ] ?? array(), true ); }
	function human_time_diff( $from, $to = 0 ) { return (int) round( ( (int) $to - (int) $from ) / 60 ) . ' mins'; }
}

/** The command's world: A17a's (both groups' tables and schema), each sync's last run a minute ago, distinctive cells planted. */
function a17b_world() {
	a17_world();
	$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LAST ] = time() - 60;
	$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LAST ]  = time() - 60;
	// Distinctive values the printed lines must never hold: a name, an answer and a file's name.
	$GLOBALS['a16_tables']['tblA16STUDENTS01'][0]['fields']['Full Name'] = 'Student Quillmarker';
	$GLOBALS['a16_tables']['tblA16REPORTS001'][0]['fields']['Name']      = 'Student Quillmarker';
	$GLOBALS['a16_tables']['tblA16REPORTS001'][2]['fields']['Practical: Style Book - Screenshot'][0]['filename'] = 'zrzut-ekranu-quillmarker.png';
	$GLOBALS['a16_tables']['tblA16MENTORS001'][0]['fields']["Anything else you\xE2\x80\x99d like us to know?"] = 'Answer quillmarker';
	$GLOBALS['a17b_paused'] = array();
	$GLOBALS['a17b_caps']   = array();
	$GLOBALS['opt_log']     = array();
	$GLOBALS['all_calls']   = array();
	WPCPM_Lock::$extends    = array();
	WPCPM_Lock::$ttls       = array();
	WPCPM_People_Parity::$handed   = array();
	WPCPM_People_Parity::$compared = array();
	WPCPM_People_Parity::$saved    = array();
	if ( property_exists( 'WPCPM_People_Fill', 'pause' ) ) {
		WPCPM_People_Fill::$pause = static function ( $seconds ) { $GLOBALS['a17b_paused'][] = (int) $seconds; };
	}
	if ( property_exists( 'WPCPM_People_Fill', 'slice' ) ) {
		WPCPM_People_Fill::$slice = 30;
	}
}

/** One run() of the command, with the suite's client; what it answered, or what it threw. */
function a17b_run( array $options = array(), $client = 'suite' ) {
	if ( ! method_exists( 'WPCPM_People_Fill', 'run' ) ) {
		return 'missing';
	}
	try {
		return WPCPM_People_Fill::run( 'suite' === $client ? $GLOBALS['a16_at'] : $client, $options );
	} catch ( Throwable $e ) {
		return 'threw: ' . get_class( $e ) . ': ' . $e->getMessage();
	}
}

/** An answer's part, or what it was when it is not a summary. */
function a17b_of( $summary, $key ) {
	return is_array( $summary ) ? ( $summary[ $key ] ?? null ) : ( $summary instanceof WP_Error ? 'WP_Error ' . $summary->get_error_code() : $summary );
}

/** The options a run wrote or deleted, by name, each once, sorted. */
function a17b_options_touched() {
	$names = array();
	foreach ( (array) $GLOBALS['opt_log'] as $entry ) {
		if ( in_array( $entry[0], array( 'update', 'delete' ), true ) ) {
			$names[] = $entry[0] . ' ' . $entry[1];
		}
	}
	$names = array_values( array_unique( $names ) );
	sort( $names );
	return $names;
}

$a17b_written_options = array( 'update ' . WPCPM_People_Fill::OPT_RUNS, 'update ' . WPCPM_People_Files::OPT, 'update ' . WPCPM_People_Views::OPT_LIST, 'update wpcpm_people_fill_code_columns' );
sort( $a17b_written_options );

// The two syncs' staging, sitting between two of their ticks: a page and a plan of each group.
$a17b_plant = static function () {
	$GLOBALS['opts']['wpcpm_people_stage_students_0']      = array( srow( 7796, array( 'Email' => 'staged.between@example.org' ) ) );
	$GLOBALS['opts']['wpcpm_people_stage_plan_students_0'] = array( 'chunks' => 1, 'plan' => array( 'read' => 1 ) );
	$GLOBALS['opts']['wpcpm_people_stage_plan_students_1'] = array( 'enrollments' => array( rid( 'R', 7796 ) => array( 'hash' => 'between' ) ) );
	$GLOBALS['opts']['wpcpm_people_stage_mentors_0']       = array( mrow( 8896, array( 'Email' => 'staged.mentor.between@example.org' ) ) );
	$GLOBALS['opts']['wpcpm_people_stage_plan_mentors_0']  = array( 'chunks' => 0, 'plan' => array( 'read' => 1 ) );
	return array_intersect_key( $GLOBALS['opts'], array_flip( stage_names() ) );
};

// The record two syncs' ticks write over the same rows, one group after the other.
a17b_world();
$a17b_state = array( 'phase' => 'record' );
a16_drive( $a17b_state );
$a17b_state = array( 'phase' => 'record' );
a17_drive( $a17b_state );
$a17b_by_ticks = record_state();
ck( 'the two ticks-driven fills of the same rows, for comparison: three enrollments and three mentor records', array( a16_keys(), a17_keys() ), array( array( rid( 'R', 7701 ), rid( 'R', 7702 ), rid( 'R', 7703 ) ), array( rid( 'M', 8801 ), rid( 'M', 8802 ), rid( 'M', 8804 ) ) ) );

a17b_world();
$GLOBALS['a16_env'] = 'production'; // Off a rehearsal copy, so a fetch would be made if the command asked one.
$a17b_staged        = $a17b_plant();
$a17b_runs_before   = count( WPCPM_People_Fill::runs() );
$a17b_one           = a17b_run();
$a17b_row           = a17b_of( $a17b_one, 'run' );
ck( 'run() fills both groups in one call and answers its summary, complete', array( is_array( $a17b_one ), a17b_of( $a17b_one, 'complete' ), a17b_of( $a17b_one, 'error' ) ), array( true, true, '' ) );
ck( 'one run row, of both groups, complete, six written, no error, not skipped, and the summary holds it', array( count( WPCPM_People_Fill::runs() ) - $a17b_runs_before, $a17b_row['groups'] ?? null, $a17b_row['complete'] ?? null, $a17b_row['written'] ?? null, $a17b_row['error'] ?? null, $a17b_row['skipped'] ?? null, WPCPM_People_Fill::runs()[0] ?? null ), array( 1, array( 'students', 'mentors' ), true, 6, '', false, $a17b_row ) );
ck( 'the record equals what the two ticks-driven fills of the same rows wrote', record_state() == $a17b_by_ticks, true );
ck( 'it writes no option of progress and no staging option: only the run row, the files\' list, the people list and the code columns\' names', a17b_options_touched(), $a17b_written_options );
ck( 'every staging option of either group that was there is there after it, value for value', array_intersect_key( $GLOBALS['opts'], array_flip( stage_names() ) ), $a17b_staged );
ck( 'the fill\'s lock is let go', WPCPM_Lock::$held, array() );
$a17b_reads = a16_reads( $GLOBALS['a16_at'] );
ck( 'it read every page of the four tables, then the names of the linked rows once each, the schema once', array( array_map( static function ( $r ) { return $r[0] . ' ' . $r[1]; }, $a17b_reads ), $GLOBALS['a16_at']->schema_reads ), array( array( 'tblA16STUDENTS01 ', 'tblA16STUDENTS01 off2', 'tblA16REPORTS001 ', 'tblA16REPORTS001 off2', 'tblA16FEEDBACK01 ', 'tblA16MENTORS001 ', 'tblA16MENTORS001 off2', 'tblA16LANGUAGES1 ', 'tblA17COUNTRIES1 ' ), 1 ) );
ck( 'every request names its fields and none carries a formula', array_values( array_unique( array_map( static function ( $r ) { return array( array() !== $r[2], $r[3] ); }, $a17b_reads ), SORT_REGULAR ) ), array( array( true, false ) ) );
ck( 'no request names a HELD column', array_values( array_intersect( array_merge( ...array_map( static function ( $r ) { return $r[2]; }, $a17b_reads ) ), $a16_held_all ) ), array() );
ck( 'the Students Reports requests name the two code columns of the schema', array_map( static function ( $r ) { return array_slice( $r[2], -2 ); }, array_slice( $a17b_reads, 2, 2 ) ), array( array( $a16_code_a, $a16_code_b ), array( $a16_code_a, $a16_code_b ) ) );
ck( 'nothing but reads: no comment endpoint, no create, update or delete, no record read one by one', array_values( array_diff( array_unique( array_column( $GLOBALS['a16_at']->requests, 0 ) ), array( 'fetch_page' ) ) ), array() );
ck( 'the file of the Students Reports row is listed, and none is fetched, off a rehearsal copy too', array( array_keys( $GLOBALS['opts'][ WPCPM_People_Files::OPT ] ?? array() ), isset( $GLOBALS['all_calls']['wp_safe_remote_get'] ) ), array( array( 'attA16FILE0000001' ), false ) );
ck( 'no email, no request off the site, no account or role made or changed', array_values( array_intersect( array_keys( $GLOBALS['all_calls'] ), array( 'wp_mail', 'wp_remote_get', 'wp_remote_post', 'wp_remote_request', 'wp_safe_remote_get', 'wp_insert_user', 'wp_update_user', 'set_role', 'add_role', 'remove_role', 'update_user_meta' ) ) ), array() );
ck( 'a complete run stores the code columns\' names it read', $GLOBALS['opts']['wpcpm_people_fill_code_columns'] ?? null, array( $a16_code_a, $a16_code_b ) );
ck( 'no HELD value and no code in the clear in anything written or answered', strpos( json_encode( array( $GLOBALS['rows'], $GLOBALS['posts'], $GLOBALS['opts'], $a17b_one ) ), 'HELD-MARKER' ) . '|' . strpos( json_encode( array( $GLOBALS['rows'], $GLOBALS['opts'], $a17b_one ) ), 'CODE-MARKER' ), '|' );

echo "\n=== A17b: what run() answers and the command prints, counts only ===\n";

$a17b_lines = a17b_of( $a17b_one, 'lines' );
ck( 'the summary\'s lines, one each, in order (the time taken read as a number of seconds)', is_array( $a17b_lines ) ? preg_replace( '/^Time taken: \d+ seconds?$/', 'Time taken: N seconds', $a17b_lines ) : $a17b_lines, array(
	'Rows read from Students: 3',
	'Rows read from Students Reports: 3',
	'Rows read from Feedback: 1',
	'Rows read from Mentors: 4',
	'Persons: 3',
	'Enrollments by state: enrolled 2, graduated 1',
	'Mentor records by state: active 2, inactive 1',
	'Written: 6, unchanged: 0',
	'Rows that block the move: 0, good to know: 0',
	'Files listed: 1, stored: 0',
	'Certificate codes sealed: 1, held: 0',
	'Time taken: N seconds',
) );
ck( 'and the numbers beside them', is_array( $a17b_one ) ? array_intersect_key( $a17b_one, array_flip( array( 'reads', 'persons', 'by_state', 'mentors_by_state', 'written', 'unchanged', 'blocking', 'good_to_know', 'files_listed', 'files_stored', 'codes_sealed', 'codes_held', 'stale' ) ) ) : $a17b_one, array(
	'reads'            => array( 'students' => 3, 'reports' => 3, 'feedback' => 1, 'mentors' => 4 ),
	'persons'          => 3,
	'by_state'         => array( 'enrolled' => 2, 'graduated' => 1 ),
	'mentors_by_state' => array( 'active' => 2, 'inactive' => 1 ),
	'written'          => 6,
	'unchanged'        => 0,
	'blocking'         => 0,
	'good_to_know'     => 0,
	'files_listed'     => 1,
	'files_stored'     => 0,
	'codes_sealed'     => 1,
	'codes_held'       => 0,
	'stale'            => array(),
) );
$a17b_printed = implode( "\n", is_array( $a17b_lines ) ? $a17b_lines : array( 'quillmarker' ) );
ck( 'no line holds a name, an address, an answer, a file\'s name, a record ID or a linked row\'s name of the fixtures', array( stripos( $a17b_printed, 'quillmarker' ), strpos( $a17b_printed, '@' ), preg_match( '/\b(?:rec|att|tbl)[A-Za-z0-9]{14}\b/', $a17b_printed ), preg_match( '/\b(?:Student|Mentor|Language|Country) [A-Z]\b/', $a17b_printed ), strpos( $a17b_printed, '.png' ) ), array( false, false, 0, 0, false ) );

$a17b_writes_before = count( $GLOBALS['writes'] );
$GLOBALS['opt_log'] = array();
$a17b_two           = a17b_run();
ck( 'a second run() writes nothing: every unit unchanged, no post or meta written, the record as it was', array( a17b_of( $a17b_two, 'complete' ), a17b_of( $a17b_two, 'written' ), a17b_of( $a17b_two, 'unchanged' ), array_values( array_filter( array_slice( $GLOBALS['writes'], $a17b_writes_before ), static function ( $w ) { return in_array( $w[0], array( 'update_post_meta', 'add_post_meta', 'wp_insert_post', 'delete_post_meta', 'wp_update_post' ), true ); } ) ), record_state() == $a17b_by_ticks ), array( true, 0, 6, array(), true ) );

// The age of each sync's last run: a line at 31 minutes, none at 29.
a17b_world();
$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LAST ] = time() - 31 * 60;
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LAST ]  = time() - 29 * 60;
$a17b_stale = a17b_run();
ck( 'the students sync last finished 31 minutes ago: its line; the mentors sync 29 minutes ago: none', array( array_slice( (array) a17b_of( $a17b_stale, 'lines' ), 12 ), array_keys( (array) a17b_of( $a17b_stale, 'stale' ) ), ( a17b_of( $a17b_stale, 'stale' )['students'] ?? 0 ) >= 31 * 60 ), array( array( 'The students sync last finished 31 mins ago: a change made since then shows as a difference.' ), array( 'students' ), true ) );
a17b_world();
$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LAST ] = time() - 29 * 60;
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LAST ]  = time() - 31 * 60;
$a17b_stale = a17b_run();
ck( 'and the other way round', array_slice( (array) a17b_of( $a17b_stale, 'lines' ), 12 ), array( 'The mentors sync last finished 31 mins ago: a change made since then shows as a difference.' ) );

// With people_shadow on it fills all the same.
a17b_world();
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_shadow'] = true;
$a17b_on = a17b_run();
unset( $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_shadow'] );
ck( 'run() with people_shadow on fills as with it off', array( a17b_of( $a17b_on, 'complete' ), record_state() == $a17b_by_ticks ), array( true, true ) );

echo "\n=== A17b: run() and the fill's lock ===\n";

a17b_world();
$a17b_other = '1900099999';
WPCPM_Lock::$held['wpcpm_people_fill'] = $a17b_other;
$a17b_busy = a17b_run();
ck( 'held by another fill at the start: wpcpm_fill_running with its sentence', array( $a17b_busy instanceof WP_Error ? $a17b_busy->get_error_code() : $a17b_busy, $a17b_busy instanceof WP_Error ? $a17b_busy->get_error_message() : null ), array( 'wpcpm_fill_running', 'A fill is running. Wait until it finishes, then run the command again.' ) );
ck( 'nothing read (not even the schema), nothing written, no run row, the other fill\'s lock kept', array( $GLOBALS['a16_at']->requests, $GLOBALS['a16_at']->schema_reads, a16_keys(), a17_keys(), WPCPM_People_Fill::runs(), a17b_options_touched(), WPCPM_Lock::$held ), array( array(), 0, array(), array(), array(), array(), array( 'wpcpm_people_fill' => $a17b_other ) ) );
WPCPM_Lock::$held = array();

// Extended after each page, and between apply slices: one unit a slice against a slice of 30 seconds.
a17b_world();
a17b_run();
$a17b_one_slice = count( array_keys( WPCPM_Lock::$extends, 'wpcpm_people_fill', true ) );
$a17b_whole     = record_state();
a17b_world();
if ( property_exists( 'WPCPM_People_Fill', 'slice' ) ) {
	WPCPM_People_Fill::$slice = -1;
}
$a17b_sliced  = a17b_run();
$a17b_slices  = count( array_keys( WPCPM_Lock::$extends, 'wpcpm_people_fill', true ) );
ck( 'the lock is extended after each of the seven pages, before context(), before plan(), before the one apply slice and before close() (fix round 1)', $a17b_one_slice, 11 );
ck( 'applied one unit a slice, six slices: extended once more between each two', array( $a17b_slices - $a17b_one_slice, a17b_of( $a17b_sliced, 'complete' ), record_state() == $a17b_whole, WPCPM_Lock::$held ), array( 5, true, true, array() ) );

// The lock taken over by another process between two apply slices: the run ends with what it wrote.
a17b_world();
if ( property_exists( 'WPCPM_People_Fill', 'slice' ) ) {
	WPCPM_People_Fill::$slice = -1;
}
// Another process takes the lock over at the eleventh extend, the first between two apply slices.
WPCPM_Lock::$take_over_at = array( 11, $a17b_other );
$a17b_lost                = a17b_run();
WPCPM_Lock::$take_over_at = array();
$a17b_lost_row = a17b_of( $a17b_lost, 'run' );
ck( 'the lock lost between two apply slices: the run ends through close() with what it wrote and "A fill was running."', array( a17b_of( $a17b_lost, 'complete' ), $a17b_lost_row['error'] ?? null, $a17b_lost_row['written'] ?? null, count( a16_keys() ) ), array( false, 'A fill was running.', 1, 1 ) );
ck( 'and the other\'s lock is kept', WPCPM_Lock::$held, array( 'wpcpm_people_fill' => $a17b_other ) );
WPCPM_Lock::$held = array();

// Released after an incomplete run and after a throw.
a17b_world();
$GLOBALS['a16_fail']['tblA16REPORTS001@off2'] = array( new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 403): no access', array( 'status' => 403 ) ) );
$a17b_short = a17b_run();
ck( 'released after an incomplete run', array( a17b_of( $a17b_short, 'complete' ), WPCPM_Lock::$held ), array( false, array() ) );
a17b_world();
$GLOBALS['throw_on_option'] = WPCPM_People_Files::OPT;
$a17b_thrown = a17b_run();
unset( $GLOBALS['throw_on_option'] );
ck( 'a throw ends the run through close() with the fixed sentence, never throws on, and the lock is released', array( a17b_of( $a17b_thrown, 'complete' ), a17b_of( $a17b_thrown, 'run' )['error'] ?? null, WPCPM_People_Fill::runs()[0]['error'] ?? null, WPCPM_Lock::$held ), array( false, 'The fill stopped on a site error.', 'The fill stopped on a site error.', array() ) );
ck( 'the throwable\'s message is in nothing answered or stored', strpos( json_encode( array( $a17b_thrown, $GLOBALS['opts'] ) ), 'The request died' ), false );

echo "\n=== A17b: run() is whole or not at all ===\n";

// A short Mentors read over a filled record: no enrollment and no mentor record written, though a Students row changed.
a17b_world();
a17b_run();
$a17b_before = record_state();
unset( $GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ] );
$GLOBALS['a16_tables']['tblA16REPORTS001'][0]['fields']['Hours'] = 40;
$GLOBALS['a16_tables']['tblA16MENTORS001']                      = array_slice( a17_mentors(), 0, 1 );
$a17b_mshort = a17b_run();
$a17b_mrow   = a17b_of( $a17b_mshort, 'run' );
ck( 'a short Mentors read: incomplete, the run row names Mentors, nothing of either group written', array( a17b_of( $a17b_mshort, 'complete' ), $a17b_mrow['short'] ?? null, $a17b_mrow['written'] ?? null, record_state() == $a17b_before, a17b_of( $a17b_mshort, 'error' ) ), array( false, array( 'mentors' ), 0, true, 'The fill read Mentors short, so nothing was written and nothing was marked gone. The next fill reads it again.' ) );
ck( 'the staging of the syncs is not touched by an incomplete run either', stage_names(), array() );

a17b_world();
$a17b_staged = $a17b_plant();
$GLOBALS['a16_fail']['tblA16REPORTS001@off2'] = array( new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 403): no access', array( 'status' => 403 ) ) );
$a17b_rshort = a17b_run();
$a17b_rrow   = a17b_of( $a17b_rshort, 'run' );
ck( 'a failed Students Reports page: no enrollment and no mentor record, the run row names the table, the read\'s error kept', array( a16_keys(), a17_keys(), in_array( 'reports', (array) ( $a17b_rrow['short'] ?? array() ), true ), $a17b_rrow['error'] ?? null, a17b_of( $a17b_rshort, 'error' ) ), array( array(), array(), true, 'Airtable request failed (HTTP 403): no access', 'Airtable request failed (HTTP 403): no access' ) );
ck( 'and every staging option that was there is there, value for value', array_intersect_key( $GLOBALS['opts'], array_flip( stage_names() ) ), $a17b_staged );
ck( 'an incomplete run still answers its summary with the rows read, and no Mentors page was read after the failure', array( is_array( a17b_of( $a17b_rshort, 'lines' ) ), a17b_of( $a17b_rshort, 'reads' ), count( array_filter( a16_reads( $GLOBALS['a16_at'] ), static function ( $r ) { return 'tblA16MENTORS001' === $r[0]; } ) ) ), array( true, array( 'students' => 3, 'reports' => 2, 'feedback' => 0, 'mentors' => 0 ), 0 ) );

echo "\n=== A17b: run() and the code columns ===\n";

a17b_world();
$GLOBALS['opts']['wpcpm_people_fill_code_columns'] = array( $a16_code_a, $a16_code_b, 'Certificate code (Retired track)' );
$a17b_gone = a17b_run();
$a17b_grow = a17b_of( $a17b_gone, 'run' );
ck( 'a code column the last complete fill read is missing: the run ends before any page, incomplete, nothing written', array( a16_reads( $GLOBALS['a16_at'] ), a17b_of( $a17b_gone, 'complete' ), $a17b_grow['short'] ?? null, $a17b_grow['error'] ?? null, a16_keys(), a17_keys(), $GLOBALS['opts']['wpcpm_people_fill_code_columns'] ), array( array(), false, array( 'reports' ), 'A certificate code column read before is no longer in Airtable (Certificate code (Retired track)), so nothing was written.', array(), array(), array( $a16_code_a, $a16_code_b, 'Certificate code (Retired track)' ) ) );

a17b_world();
$GLOBALS['a16_schema']['tblA16REPORTS001']['columns'] = array( 'Name' => array( 'type' => 'singleLineText', 'options' => array() ) );
$a17b_none = a17b_run();
ck( 'no code column at all: the same, with its sentence', array( a16_reads( $GLOBALS['a16_at'] ), a17b_of( $a17b_none, 'complete' ), a17b_of( $a17b_none, 'error' ) ), array( array(), false, 'The certificate code columns could not be read from Airtable, so nothing was written.' ) );

a17b_world();
$GLOBALS['a16_fail']['tblA16LANGUAGES1@'] = array( new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 403): no access', array( 'status' => 403 ) ) );
$a17b_links = a17b_run();
ck( 'a links read that will not mend: incomplete, nothing written, the links\' sentence', array( a17b_of( $a17b_links, 'complete' ), a17b_of( $a17b_links, 'error' ), a16_keys(), a17_keys() ), array( false, 'The names of the linked rows could not be read from Airtable, so nothing was written.', array(), array() ) );

echo "\n=== A17b: run() and a refused read ===\n";

a17b_world();
$GLOBALS['a16_fail']['tblA16REPORTS001@off2'] = array( new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable asked us to wait 30 seconds before sending more requests.', array( 'status' => 429, 'retry_after' => 30 ) ) );
$a17b_429 = a17b_run();
ck( 'a 429 is waited on through the injectable wait, once, and the run ends complete, the page read again', array( count( $GLOBALS['a17b_paused'] ), ( $GLOBALS['a17b_paused'][0] ?? 0 ) >= 29, a17b_of( $a17b_429, 'complete' ), record_state() == $a17b_by_ticks, count( array_filter( a16_reads( $GLOBALS['a16_at'] ), static function ( $r ) { return 'tblA16REPORTS001 off2' === $r[0] . ' ' . $r[1]; } ) ) ), array( 1, true, true, true, 2 ) );

a17b_world();
$GLOBALS['a16_fail']['tblA16REPORTS001@off2'] = array_fill( 0, 6, new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable asked us to wait 30 seconds before sending more requests.', array( 'status' => 429, 'retry_after' => 30 ) ) );
$a17b_six = a17b_run();
ck( 'five waits at most: the sixth refusal ends the run incomplete, nothing written, the lock let go', array( count( $GLOBALS['a17b_paused'] ), a17b_of( $a17b_six, 'complete' ), in_array( 'reports', (array) ( a17b_of( $a17b_six, 'run' )['short'] ?? array() ), true ), a16_keys(), a17_keys(), WPCPM_Lock::$held ), array( 5, false, true, array(), array(), array() ) );

a17b_world();
$GLOBALS['a16_schema_fail'] = array( new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable asked us to wait 30 seconds before sending more requests.', array( 'status' => 429, 'retry_after' => 30 ) ) );
$a17b_sw = a17b_run();
ck( 'a schema read the syncs would retry is waited on too, and the run ends complete', array( count( $GLOBALS['a17b_paused'] ), $GLOBALS['a16_at']->schema_reads, a17b_of( $a17b_sw, 'complete' ) ), array( 1, 2, true ) );

echo "\n=== A17b: run() with --remove ===\n";

a17b_world();
a17b_run();
$a17b_enr_post = WPCPM_Enrollments::find_by_key( rid( 'R', 7701 ), true );
$a17b_mnt_post = WPCPM_Mentor_Records::find_by_key( rid( 'M', 8801 ), true );
$a17b_requests = count( $GLOBALS['a16_at']->requests );
$a17b_runs     = count( WPCPM_People_Fill::runs() );

$a17b_preview = a17b_run( array( 'remove' => rid( 'R', 7701 ), 'yes' => false, 'actor' => 0 ), null );
ck( 'without --yes: one line naming the kind of record and no key, nothing removed; a preview, its sentence the message, no error (fix round 1)', array( a17b_of( $a17b_preview, 'lines' ), a17b_of( $a17b_preview, 'preview' ), a17b_of( $a17b_preview, 'complete' ), a17b_of( $a17b_preview, 'message' ), a17b_of( $a17b_preview, 'error' ), $GLOBALS['posts'][ $a17b_enr_post ]['status'] ?? null ), array( array( 'An enrollment would be removed.' ), true, false, 'Nothing was removed. Run the command again with --yes to remove it.', '', 'private' ) );
$a17b_preview = a17b_run( array( 'remove' => rid( 'M', 8801 ), 'yes' => false, 'actor' => 0 ), null );
ck( 'a mentor key likewise', array( a17b_of( $a17b_preview, 'lines' ), $GLOBALS['posts'][ $a17b_mnt_post ]['status'] ?? null ), array( array( 'A mentor record would be removed.' ), 'private' ) );
$a17b_unknown = a17b_run( array( 'remove' => rid( 'R', 7790 ), 'yes' => true, 'actor' => 0 ), null );
ck( 'an unknown key: wpcpm_fill_unknown with its sentence', array( $a17b_unknown instanceof WP_Error ? $a17b_unknown->get_error_code() : $a17b_unknown, $a17b_unknown instanceof WP_Error ? $a17b_unknown->get_error_message() : null ), array( 'wpcpm_fill_unknown', 'Nothing on the site has that key.' ) );
$GLOBALS['a17b_caps'] = array( 7 => array( 'read' ), 8 => array( WPCPM_Roles::CAP_MANAGE ) );
$a17b_refused = a17b_run( array( 'remove' => rid( 'R', 7701 ), 'yes' => true, 'actor' => 7 ), null );
ck( 'an account without the manage capability is refused before remove(): nothing removed, no history row', array( $a17b_refused instanceof WP_Error ? $a17b_refused->get_error_message() : $a17b_refused, $GLOBALS['posts'][ $a17b_enr_post ]['status'] ?? null, count( WPCPM_Institution_Audit::entries_for_enrollment( rid( 'R', 7701 ), 0 ) ) ), array( 'That account may not remove a record.', 'private', 1 ) );
$a17b_removed = a17b_run( array( 'remove' => rid( 'R', 7701 ), 'yes' => true, 'actor' => 8 ), null );
ck( 'with --yes, by an account that holds it: the enrollment\'s post has the removed status, and a line says so', array( a17b_of( $a17b_removed, 'complete' ), a17b_of( $a17b_removed, 'lines' ), $GLOBALS['posts'][ $a17b_enr_post ]['status'] ?? null, WPCPM_Institution_Audit::entries_for_enrollment( rid( 'R', 7701 ), 1 )[0]['actor'] ?? null ), array( true, array( 'The enrollment was removed.' ), WPCPM_People_Keys::STATUS_REMOVED, 8 ) );
$a17b_mremoved = a17b_run( array( 'remove' => rid( 'M', 8801 ), 'yes' => true, 'actor' => 0 ), null );
ck( 'account 0 is allowed: the mentor record has the removed status', array( a17b_of( $a17b_mremoved, 'complete' ), a17b_of( $a17b_mremoved, 'lines' ), $GLOBALS['posts'][ $a17b_mnt_post ]['status'] ?? null ), array( true, array( 'The mentor record was removed.' ), WPCPM_People_Keys::STATUS_REMOVED ) );
ck( 'a removal is never part of a fill: no request to Airtable, no run row, the fill\'s lock free', array( count( $GLOBALS['a16_at']->requests ) - $a17b_requests, count( WPCPM_People_Fill::runs() ) - $a17b_runs, WPCPM_Lock::$held ), array( 0, 0, array() ) );

echo "\n=== A17b fix round 1: the removal ===\n";

$a17b_history = count( WPCPM_Institution_Audit::entries_for_enrollment( rid( 'R', 7701 ), 0 ) );
foreach ( array( false, true ) as $a17b_yes ) {
	$a17b_again = a17b_run( array( 'remove' => rid( 'R', 7701 ), 'yes' => $a17b_yes, 'actor' => 0 ), null );
	ck( 'a record already removed, ' . ( $a17b_yes ? 'with' : 'without' ) . ' --yes: "That record is already removed.", nothing written, no history row', array( $a17b_again instanceof WP_Error ? $a17b_again->get_error_message() : $a17b_again, count( WPCPM_Institution_Audit::entries_for_enrollment( rid( 'R', 7701 ), 0 ) ) ), array( 'That record is already removed.', $a17b_history ) );
}
$a17b_again = a17b_run( array( 'remove' => rid( 'M', 8801 ), 'yes' => true, 'actor' => 0 ), null );
ck( 'and a mentor record already removed likewise', $a17b_again instanceof WP_Error ? $a17b_again->get_error_message() : $a17b_again, 'That record is already removed.' );
foreach ( array( '', false, true ) as $a17b_empty ) {
	$a17b_requests = count( $GLOBALS['a16_at']->requests );
	$a17b_none     = a17b_run( array( 'remove' => $a17b_empty, 'yes' => true, 'actor' => 0 ) );
	ck( 'an empty key (' . var_export( $a17b_empty, true ) . ') is refused with its sentence, and no fill runs', array( $a17b_none instanceof WP_Error ? $a17b_none->get_error_message() : $a17b_none, count( $GLOBALS['a16_at']->requests ) - $a17b_requests ), array( 'Give the key of the record to remove: --remove=<key>.', 0 ) );
}

echo "\n=== A17b fix round 1: the lock held through close() ===\n";

a17b_world();
a17b_run();
$a17b_ttls = array_values( array_filter( WPCPM_Lock::$ttls, static function ( $t ) { return 'wpcpm_people_fill' === $t[0]; } ) );
ck( 'the last extend of a whole run is the closing one, for 600 seconds, every other for 120', array( end( $a17b_ttls )[1] ?? null, array_values( array_unique( array_column( array_slice( $a17b_ttls, 0, -1 ), 1 ) ) ) ), array( 600, array( 120 ) ) );
ck( 'after a complete run of both groups the report is handed the plan, once, both groups, its units', array( count( WPCPM_People_Parity::$handed ), WPCPM_People_Parity::$handed[0]['groups'] ?? null, array_keys( WPCPM_People_Parity::$handed[0]['enrollments'] ?? array() ), array_keys( WPCPM_People_Parity::$handed[0]['mentors'] ?? array() ) ), array( 1, array( 'students', 'mentors' ), array( rid( 'R', 7701 ), rid( 'R', 7702 ), rid( 'R', 7703 ) ), array( rid( 'M', 8801 ), rid( 'M', 8802 ), rid( 'M', 8804 ) ) ) );

a17b_world();
WPCPM_Lock::$take_over_at = array( 11, $a17b_other ); // The closing extend of a one-slice run.
$a17b_closing = a17b_run();
WPCPM_Lock::$take_over_at = array();
ck( 'the lock taken over right before close(): the run ends with "A fill was running.", no report built from the plan, the other\'s lock kept', array( a17b_of( $a17b_closing, 'complete' ), a17b_of( $a17b_closing, 'run' )['error'] ?? null, WPCPM_People_Parity::$handed, WPCPM_Lock::$held ), array( false, 'A fill was running.', array( array() ), array( 'wpcpm_people_fill' => $a17b_other ) ) );
WPCPM_Lock::$held = array();

// The tick at its closing slice: the plan step extends once before it stages its plan (the wave's review), one apply
// slice extends once, then the closing extend.
a16_world();
WPCPM_Lock::$extends          = array();
WPCPM_Lock::$ttls             = array();
WPCPM_People_Parity::$handed  = array();
$a17b_tick                    = array( 'phase' => 'record' );
a16_run( $a17b_tick );
$a17b_ttls = array_values( array_filter( WPCPM_Lock::$ttls, static function ( $t ) { return 'wpcpm_people_fill' === $t[0]; } ) );
ck( 'a tick-driven fill extends the lock for 600 seconds right before its close(), after its apply slice', array( array_column( $a17b_ttls, 1 ), WPCPM_People_Fill::runs()[0]['complete'] ?? null, count( WPCPM_People_Parity::$handed ) ), array( array( 120, 120, 600 ), true, 1 ) );
a16_world();
WPCPM_Lock::$extends          = array();
WPCPM_People_Parity::$handed  = array();
WPCPM_Lock::$take_over_at     = array( 3, $a17b_other ); // The closing extend, after the plan step's and the apply slice's.
$a17b_tick                    = array( 'phase' => 'record' );
a16_run( $a17b_tick );
WPCPM_Lock::$take_over_at = array();
ck( 'the tick\'s closing extend refused: the fill closes with no plan and "A fill was running."', array( a16_over( $a17b_tick ), WPCPM_People_Fill::runs()[0]['error'] ?? null, WPCPM_People_Fill::runs()[0]['complete'] ?? null, WPCPM_People_Parity::$handed, WPCPM_Lock::$held ), array( true, 'A fill was running.', false, array( array() ), array( 'wpcpm_people_fill' => $a17b_other ) ) );
WPCPM_Lock::$held = array();

// A take-over during the reads: the run stops after that page, nothing written.
a17b_world();
WPCPM_Lock::$take_over_at = array( 3, $a17b_other );
$a17b_reading = a17b_run();
WPCPM_Lock::$take_over_at = array();
ck( 'the lock taken over at the third page: the run stops after that page, nothing written, "A fill was running."', array( count( a16_reads( $GLOBALS['a16_at'] ) ), a16_keys(), a17_keys(), a17b_of( $a17b_reading, 'error' ), WPCPM_Lock::$held ), array( 3, array(), array(), 'A fill was running.', array( 'wpcpm_people_fill' => $a17b_other ) ) );
WPCPM_Lock::$held = array();

echo "\n=== A17b fix round 1: a wait has a ceiling ===\n";

a17b_world();
$GLOBALS['a16_fail']['tblA16REPORTS001@off2'] = array( new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable asked us to wait 130 seconds before sending more requests.', array( 'status' => 429, 'retry_after' => 130 ) ) );
$a17b_long = a17b_run();
ck( 'a wait of 130 seconds: paused in steps of at most 60, the lock extended after each step, the run complete', array( $GLOBALS['a17b_paused'], count( array_keys( WPCPM_Lock::$extends, 'wpcpm_people_fill', true ) ), a17b_of( $a17b_long, 'complete' ) ), array( array( 60, 60, 10 ), 11 + 3, true ) );
a17b_world();
$GLOBALS['a16_fail']['tblA16REPORTS001@off2'] = array( new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable asked us to wait an hour.', array( 'status' => 429, 'retry_after' => 3600 ) ) );
$a17b_hour = a17b_run();
ck( 'a wait of an hour is not waited on: the read will not mend, the run ends incomplete, nothing paused or written', array( $GLOBALS['a17b_paused'], a17b_of( $a17b_hour, 'complete' ), a16_keys(), a17_keys() ), array( array(), false, array(), array() ) );
a17b_world();
$GLOBALS['a16_fail']['tblA16REPORTS001@off2'] = array( new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable asked us to wait.', array( 'status' => 429, 'retry_after' => 301 ) ) );
$a17b_state = array( 'phase' => 'record' );
a16_run( $a17b_state );
ck( 'a tick facing a wait above 300 seconds ends the fill incomplete, with no wait set', array( a16_over( $a17b_state ), WPCPM_People_Fill::runs()[0]['complete'] ?? null, (int) ( $a17b_state['record']['wait_until'] ?? 0 ) ), array( true, false, 0 ) );
$GLOBALS['a17b_slept'] = array();
WPCPM_People_Fill::$pause = static function ( $seconds ) { $GLOBALS['a17b_slept'][] = (int) $seconds; };
ck( 'pause_until() pauses 60 seconds at most in one call and answers how long', array( WPCPM_People_Fill::pause_until( time() + 500 ), WPCPM_People_Fill::pause_until( time() + 20 ), WPCPM_People_Fill::pause_until( time() - 5 ), $GLOBALS['a17b_slept'] ), array( 60, 20, 0, array( 60, 20 ) ) );

echo "\n=== A17b fix round 1: the run ===\n";

a17b_world();
$GLOBALS['a16_fail']['tblA16REPORTS001@off2'] = array( new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 403): no access', array( 'status' => 403 ) ) );
$a17b_inc = a17b_run();
ck( 'an incomplete run prints the rows read and the time taken, none of the plan\'s lines', is_array( a17b_of( $a17b_inc, 'lines' ) ) ? preg_replace( '/^Time taken: \d+ seconds?$/', 'Time taken: N seconds', a17b_of( $a17b_inc, 'lines' ) ) : a17b_of( $a17b_inc, 'lines' ), array( 'Rows read from Students: 3', 'Rows read from Students Reports: 2', 'Rows read from Feedback: 0', 'Rows read from Mentors: 0', 'Time taken: N seconds' ) );

a17b_world();
$GLOBALS['opts']['wpcpm_people_fill_code_columns'] = array( $a16_code_a );
$GLOBALS['a16_fail']['tblA16REPORTS001@off2'] = array( new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 403): no access', array( 'status' => 403 ) ) );
a17b_run();
ck( 'an incomplete run that found the code columns leaves their option as it was', $GLOBALS['opts']['wpcpm_people_fill_code_columns'], array( $a16_code_a ) );

a17b_world();
$a17b_first  = a17b_run();
$a17b_second = a17b_run();
$a17b_rows   = WPCPM_People_Fill::runs();
ck( 'two runs in one second never share a run row: the second starts a second later, stores its own row and builds its own report', array( count( $a17b_rows ), ( a17b_of( $a17b_second, 'run' )['started'] ?? 0 ) - ( a17b_of( $a17b_first, 'run' )['started'] ?? 0 ) >= 1, a17b_of( $a17b_second, 'run' )['written'] ?? null, count( WPCPM_People_Parity::$handed ) ), array( 2, true, 0, 2 ) );

a17b_world();
unset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LAST ], $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LAST ] );
$a17b_never = a17b_run();
ck( 'a sync with no finished run on record gets a line of its own', array_slice( (array) a17b_of( $a17b_never, 'lines' ), 12 ), array( 'The students sync has not finished a run on this site.', 'The mentors sync has not finished a run on this site.' ) );

// A record listed gone by the command's run: the context's complete is set.
a17b_world();
a17b_run();
$GLOBALS['a16_tables']['tblA16STUDENTS01'] = array_slice( $GLOBALS['a16_tables']['tblA16STUDENTS01'], 0, 2 );
$GLOBALS['a16_tables']['tblA16REPORTS001'] = array_slice( $GLOBALS['a16_tables']['tblA16REPORTS001'], 0, 2 );
unset( $GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ] );
WPCPM_People_Parity::$handed = array();
$a17b_gone_run = a17b_run();
ck( 'a row gone from Airtable is listed gone by the command\'s run', array( a17b_of( $a17b_gone_run, 'complete' ), WPCPM_People_Parity::$handed[0]['gone'] ?? null ), array( true, array( rid( 'R', 7703 ) ) ) );

// A table read again after Airtable no longer honors its offset: its rows neither kept twice nor lost.
a17b_world();
$GLOBALS['a16_fail']['tblA16STUDENTS01@off2'] = array( new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 422): LIST_RECORDS_ITERATOR_NOT_AVAILABLE', array( 'status' => 422, 'error_type' => 'LIST_RECORDS_ITERATOR_NOT_AVAILABLE' ) ) );
$a17b_restart = a17b_run();
ck( 'an expired offset: Students read again from its first page, three rows read, the record as the ticks write it', array( array_slice( array_map( static function ( $r ) { return $r[0] . ' ' . $r[1]; }, a16_reads( $GLOBALS['a16_at'] ) ), 0, 4 ), a17b_of( $a17b_restart, 'reads' )['students'] ?? null, a17b_of( $a17b_restart, 'complete' ), record_state() == $a17b_by_ticks ), array( array( 'tblA16STUDENTS01 ', 'tblA16STUDENTS01 off2', 'tblA16STUDENTS01 ', 'tblA16STUDENTS01 off2' ), 3, true, true ) );

// The 400-page cap.
a17b_world();
$GLOBALS['a16_page_size'] = 1;
$GLOBALS['a16_tables']['tblA16STUDENTS01'] = array();
for ( $i = 1; $i <= 401; $i++ ) {
	$GLOBALS['a16_tables']['tblA16STUDENTS01'][] = srow( 60000 + $i, array( 'Email' => 'many.' . $i . '@example.org', 'Status' => 'Developer Track' ) );
}
$a17b_capped = a17b_run();
ck( 'a table that still gives an offset after 400 pages fails: incomplete, Students short, nothing written, no page past the 400th', array( count( a16_reads( $GLOBALS['a16_at'] ) ), a17b_of( $a17b_capped, 'complete' ), in_array( 'students', (array) ( a17b_of( $a17b_capped, 'run' )['short'] ?? array() ), true ), a16_keys() ), array( 400, false, true, array() ) );

// The apply's refusals are blocking rows.
a17b_world();
WPCPM_Lock::$held[ WPCPM_Enrollments::lock_name( 0, 'tick.three@example.org' ) ] = $a17b_other;
$a17b_refusing = a17b_run();
unset( WPCPM_Lock::$held[ WPCPM_Enrollments::lock_name( 0, 'tick.three@example.org' ) ] );
ck( 'a unit the apply refuses is counted among the blocking rows', array( a17b_of( $a17b_refusing, 'complete' ), a17b_of( $a17b_refusing, 'blocking' ), a17b_of( $a17b_refusing, 'lines' )[8] ?? null ), array( true, 1, 'Rows that block the move: 1, good to know: 0' ) );

// Rehearsal 1, finding 5: the line gives the rows that block the move as the stored report of differences counts them,
// which condition 6 of the switch and people_parity --counts read: the plan's problems, the apply's refusals and what
// the comparison found (answers that differ among them), each once.
$a17b_differs = static function ( $n, $blocks ) {
	$rows = array();
	for ( $i = 1; $i <= $n; $i++ ) {
		$rows[] = array( 'case' => $blocks ? 'answers_differ' : 'gone', 'blocks' => $blocks, 'who' => '', 'records' => array(), 'note' => '' );
	}
	return $rows;
};
a17b_world();
WPCPM_People_Parity::$compared = array_merge( $a17b_differs( 3, true ), $a17b_differs( 1, false ) );
$a17b_compared                 = a17b_run();
ck( 'three answers that differ and one row good to know, found by the comparison and none by the plan: the line counts them as the report does, the number condition 6 refuses on',
	array( a17b_of( $a17b_compared, 'complete' ), a17b_of( $a17b_compared, 'lines' )[8] ?? null, a17b_of( $a17b_compared, 'blocking' ), a17b_of( $a17b_compared, 'good_to_know' ), count( WPCPM_People_Parity::blocking( WPCPM_People_Parity::read() ) ) ),
	array( true, 'Rows that block the move: 3, good to know: 1', 3, 1, 3 ) );
a17b_world();
WPCPM_People_Parity::$compared = $a17b_differs( 2, true );
WPCPM_Lock::$held[ WPCPM_Enrollments::lock_name( 0, 'tick.three@example.org' ) ] = $a17b_other;
$a17b_both = a17b_run();
unset( WPCPM_Lock::$held[ WPCPM_Enrollments::lock_name( 0, 'tick.three@example.org' ) ] );
ck( 'a refusal of the apply beside two answers that differ: three rows, the refusal counted once, as the report holds it',
	array( a17b_of( $a17b_both, 'lines' )[8] ?? null, a17b_of( $a17b_both, 'blocking' ) ),
	array( 'Rows that block the move: 3, good to know: 0', 3 ) );
ck( 'and no other line of the summary counts rows that block the move', count( array_filter( (array) a17b_of( $a17b_both, 'lines' ), static function ( $line ) { return false !== stripos( $line, 'block' ); } ) ), 1 );
// The independent look of the rehearsal fixes, finding 5: a save of the report refused without a throw (the option write
// answered false) leaves the older report stored. The run is then not complete and says the report could not be built,
// and prints no count from the older report.
a17b_world();
WPCPM_People_Parity::$saved    = array( 'built' => 1, 'fill' => array( 'started' => 1000 ), 'problems' => $a17b_differs( 5, true ) );
WPCPM_People_Parity::$compared = $a17b_differs( 3, true );
WPCPM_People_Parity::$refuse   = true;
$a17b_refused                  = a17b_run();
WPCPM_People_Parity::$refuse   = false;
ck( 'a refused save of the report: the run is not complete, says the report could not be built, and prints no count from the older report',
	array( a17b_of( $a17b_refused, 'complete' ), a17b_of( $a17b_refused, 'run' )['error'] ?? null, in_array( 'Rows that block the move: 5, good to know: 0', (array) a17b_of( $a17b_refused, 'lines' ), true ) ),
	array( false, 'The report of differences could not be built.', false ) );

echo "\n=== A17b fix round 2: the wait for a held lock is two minutes at most ===\n";

/** A students fill ticked to its plan step while another holds the lock with the closing time; the state. */
$a17b_held_close = static function () {
	a16_world();
	$state = array( 'phase' => 'record' );
	for ( $i = 0; $i < 40 && 'plan' !== ( $state['record']['step'] ?? '' ); $i++ ) {
		a16_tick( $state );
	}
	WPCPM_Lock::$held['wpcpm_people_fill'] = (string) ( time() + 600 ); // Another fill's close, its lock extended for 600 seconds.
	a16_tick( $state );
	return $state;
};
$a17b_state = $a17b_held_close();
$a17b_wait  = (int) ( $a17b_state['record']['wait_until'] ?? 0 ) - time();
ck( 'a lock held with the closing time: the fill waits 121 seconds at most, not 601', array( $a17b_state['record']['step'] ?? null, $a17b_wait >= 120 && $a17b_wait <= 121 ), array( 'plan', true ) );
WPCPM_Lock::$held = array(); // That close ended and let the lock go meanwhile.
$a17b_state['record']['wait_until'] = time() - 1;
a16_run( $a17b_state );
ck( 'the lock let go meanwhile: after the wait the fill takes it and ends complete', array( a16_over( $a17b_state ), WPCPM_People_Fill::runs()[0]['complete'] ?? null, WPCPM_People_Fill::runs()[0]['skipped'] ?? null, count( a16_keys() ) ), array( true, true, false, 3 ) );
$a17b_state  = $a17b_held_close();
$a17b_holder = WPCPM_Lock::$held['wpcpm_people_fill'];
$a17b_state['record']['wait_until'] = time() - 1;
$a17b_answer = a16_tick( $a17b_state );
ck( 'held still after the wait: the fill is skipped, nothing written, the holder\'s lock kept', array( $a17b_answer, a16_over( $a17b_state ), WPCPM_People_Fill::runs()[0]['skipped'] ?? null, a16_keys(), WPCPM_Lock::$held ), array( false, true, true, array(), array( 'wpcpm_people_fill' => $a17b_holder ) ) );
WPCPM_Lock::$held = array();

echo "\n=== The whole-branch review: a link across two addresses, a record that follows its row, the addresses (items 162 to 164) ===\n";

fresh_site();
$GLOBALS['users']   = array();
$GLOBALS['umeta']   = array();
$GLOBALS['filters'] = array();

/**
 * A plan with its enrollments and mentors in key order and its problems sorted, to compare two reads' orders. A row's
 * records are sorted too: they are listed in the read's order by design (`in_table_order()`).
 */
function w1_canon( array $plan ) {
	ksort( $plan['enrollments'], SORT_STRING );
	ksort( $plan['mentors'], SORT_STRING );
	foreach ( $plan['problems'] as $i => $p ) {
		sort( $plan['problems'][ $i ]['records'], SORT_STRING );
	}
	usort( $plan['problems'], static function ( $a, $b ) { return strcmp( json_encode( $a ), json_encode( $b ) ); } );
	return json_encode( $plan );
}

/** Whether these rows plan the same in the read's order and in reverse, every table reversed. */
function w1_same_reversed( array $rows, array $extra = array() ) {
	// One time for both plans: each carries the second it was read in, and a second can pass between the two.
	$extra += array( 'read' => time() );
	$back = array();
	foreach ( $rows as $table => $list ) {
		$back[ $table ] = array_reverse( (array) $list, true );
	}
	list( $one ) = planned( $rows, 'seal_stand_in', $extra );
	list( $two ) = planned( $back, 'seal_stand_in', $extra );
	return w1_canon( $one ) === w1_canon( $two );
}

/** The plan's problems of one case, each with the five keys a check compares. */
function w1_rows( array $plan, $case ) {
	return array_map( static function ( $p ) { return array( $p['case'], $p['blocks'], $p['who'], $p['records'], $p['group'] ?? 'no group' ); }, problems_of( $plan, $case ) );
}

$w1_other_note = 'The Students row links a Students Reports row with another address, so the link was not followed. Make the two addresses the same in Airtable, or correct the link.';

// Item 162, the reviewer's case: Student A's Students row links Student B's report row. Each person keeps their own.
$w1_b_students = array(
	srow( 1201, array( 'Full Name' => 'Student A', 'Email' => 'w1.a@example.org', 'Status' => 'In Sensei', 'Start Date' => '2026-01-01', 'Tutor ' => 'Tutor A', 'Dropped out reason' => 'Reason A', 'Students Reports' => array( rid( 'R', 1202 ) ) ) ),
	srow( 1202, array( 'Full Name' => 'Student B', 'Email' => 'w1.b@example.org', 'Status' => 'Dropped out', 'Start Date' => '2025-01-01' ) ),
);
$w1_b_reports  = array( rrow( 1202, array( 'Name' => 'Student B', 'Email' => 'w1.b@example.org', 'Status' => 'In Sensei', 'Internship Start Date' => '2026-03-01' ) ) );
$w1_b          = rows( $w1_b_students, $w1_b_reports );

list( $plan, $calls ) = planned( $w1_b );
$w1_fields = static function ( array $plan, $key ) {
	$e = $plan['enrollments'][ $key ]['fields'] ?? null;
	return null === $e ? null : array( $e['name'], $e['email'], $e['start'], $e['tutor']['name'], $e['reason'], $e['airtable']['students'], $e['airtable']['reports'] );
};
ck( 'item 162: a link to a report row of another address, no account: not followed; Student A is an enrollment of their own rows, Student B of theirs', array( $w1_fields( $plan, rid( 'S', 1201 ) ), $w1_fields( $plan, rid( 'R', 1202 ) ) ), array(
	array( 'Student A', 'w1.a@example.org', '2026-01-01', 'Tutor A', 'Reason A', rid( 'S', 1201 ), '' ),
	array( 'Student B', 'w1.b@example.org', '2025-01-01', '', '', rid( 'S', 1202 ), rid( 'R', 1202 ) ),
) );
ck( 'and the two rows are one blocking link_other_address row: both addresses, both rows, its note, its group', array( w1_rows( $plan, 'link_other_address' ), problems_of( $plan, 'link_other_address' )[0]['note'] ?? null ), array(
	array( array( 'link_other_address', true, 'w1.a@example.org, w1.b@example.org', array( rid( 'S', 1201 ), rid( 'R', 1202 ) ), 'students' ) ),
	$w1_other_note,
) );
ck( 'nothing counted paired by the link, and the plan pure', array( $plan['counts']['paired_link'], $calls ), array( 0, array() ) );
ck( 'the same, whatever the read\'s order', w1_same_reversed( $w1_b ), true );

// The same rows with Student B's two rows agreeing: the link's row is the only blocking row.
$w1_b_calm                                        = $w1_b;
$w1_b_calm['students'][ rid( 'S', 1202 ) ]['fields']['Status'] = 'In Sensei';
list( $plan ) = planned( $w1_b_calm );
ck( 'with Student B\'s rows agreeing, one blocking row: link_other_address', array_values( array_map( static function ( $p ) { return $p['case']; }, array_filter( $plan['problems'], static function ( $p ) { return $p['blocks']; } ) ) ), array( 'link_other_address' ) );

// Both rows on one account, by two stamps: the link is followed, as one person's.
account( 1210, 'w1.b@example.org', array( 'wpcpm_student' ) );
list( $plan ) = planned( $w1_b_calm, 'seal_stand_in', array( 'by_stamp' => array( rid( 'S', 1201 ) => 1210, rid( 'R', 1202 ) => 1210 ) ) );
ck( 'both rows stamped on one account: paired by the link, no link_other_address row', array( from_rows( $plan, rid( 'R', 1202 ) ), $plan['counts']['paired_link'], w1_rows( $plan, 'link_other_address' ) ), array( array( 'students' => rid( 'S', 1201 ), 'reports' => rid( 'R', 1202 ), 'feedback' => '' ), 1, array() ) );

// One row by its stamp, the other by its address, on one account: likewise.
$GLOBALS['umeta'][1210] = array( $fill_stamp => rid( 'S', 1201 ) );
list( $plan ) = planned( $w1_b_calm );
ck( 'the Students row stamped on the account the report row\'s address finds: paired by the link, no row', array( from_rows( $plan, rid( 'R', 1202 ) ), w1_rows( $plan, 'link_other_address' ) ), array( array( 'students' => rid( 'S', 1201 ), 'reports' => rid( 'R', 1202 ), 'feedback' => '' ), array() ) );
ck( 'the same, whatever the read\'s order', w1_same_reversed( $w1_b_calm ), true );

// Two accounts: not followed.
$GLOBALS['umeta'][1210] = array();
account( 1211, 'w1.a@example.org', array( 'wpcpm_student' ) );
list( $plan ) = planned( $w1_b_calm );
ck( 'each row on an account of its own: not followed, one link_other_address row', array( from_rows( $plan, rid( 'S', 1201 ) ), count( problems_of( $plan, 'link_other_address' ) ) ), array( array( 'students' => rid( 'S', 1201 ), 'reports' => '', 'feedback' => '' ), 1 ) );
unset( $GLOBALS['users'][1210], $GLOBALS['users'][1211], $GLOBALS['umeta'][1210], $GLOBALS['umeta'][1211] );

// A pair of one address, and a link to a report row with no address: followed as before.
list( $plan ) = planned( rows(
	array(
		srow( 1203, array( 'Email' => 'w1.c@example.org', 'Status' => 'In Sensei', 'Students Reports' => array( rid( 'R', 1203 ) ) ) ),
		srow( 1204, array( 'Email' => 'w1.d@example.org', 'Status' => 'In Sensei', 'Students Reports' => array( rid( 'R', 1204 ) ) ) ),
	),
	array(
		rrow( 1203, array( 'Email' => 'w1.c@example.org', 'Status' => 'Developer Track' ) ),
		rrow( 1204, array( 'Status' => 'In Sensei', 'Name' => 'Student D' ) ),
	)
) );
ck( 'a link within one address, and a link to a row with no address: both followed, no row', array( from_rows( $plan, rid( 'R', 1203 ) ), from_rows( $plan, rid( 'R', 1204 ) ), $plan['counts']['paired_link'], w1_rows( $plan, 'link_other_address' ) ), array(
	array( 'students' => rid( 'S', 1203 ), 'reports' => rid( 'R', 1203 ), 'feedback' => '' ),
	array( 'students' => rid( 'S', 1204 ), 'reports' => rid( 'R', 1204 ), 'feedback' => '' ),
	2,
	array(),
) );

// Item 164 with 162, the reviewer's case A: S1 links two report rows of its address, S2 of another address links one of them.
list( $plan ) = planned( rows(
	array(
		srow( 1231, array( 'Email' => 'w1.f@example.org', 'Status' => 'In Sensei', 'Students Reports' => array( rid( 'R', 1231 ), rid( 'R', 1232 ) ) ) ),
		srow( 1232, array( 'Email' => 'w1.g@example.org', 'Status' => 'In Sensei', 'Students Reports' => array( rid( 'R', 1231 ) ) ) ),
	),
	array(
		rrow( 1231, array( 'Email' => 'w1.f@example.org', 'Status' => 'In Sensei' ) ),
		rrow( 1232, array( 'Email' => 'w1.f@example.org', 'Status' => 'In Sensei' ) ),
	)
) );
ck( 'case A: one cannot_pair of S1 and its two rows, S2\'s link not followed and listed, three rows unpaired, S2 alone', array( w1_rows( $plan, 'cannot_pair' ), w1_rows( $plan, 'link_other_address' ), $plan['counts']['unpaired'], array_keys( $plan['enrollments'] ) ), array(
	array( array( 'cannot_pair', true, 'w1.f@example.org', array( rid( 'S', 1231 ), rid( 'R', 1231 ), rid( 'R', 1232 ) ), 'students' ) ),
	array( array( 'link_other_address', true, 'w1.f@example.org, w1.g@example.org', array( rid( 'S', 1232 ), rid( 'R', 1231 ) ), 'students' ) ),
	3,
	array( rid( 'S', 1232 ) ),
) );

// Item 164: two ties that share a row are one problem, each row counted once.
$w1_ties = rows(
	array(
		srow( 1233, array( 'Email' => 'w1.h@example.org', 'Status' => 'In Sensei', 'Students Reports' => array( rid( 'R', 1233 ), rid( 'R', 1234 ) ) ) ),
		srow( 1234, array( 'Email' => 'w1.i@example.org', 'Status' => 'In Sensei', 'Students Reports' => array( rid( 'R', 1233 ) ) ) ),
	),
	array(
		rrow( 1233, array( 'Status' => 'In Sensei', 'Name' => 'Student H' ) ), // No address: both links are followed.
		rrow( 1234, array( 'Email' => 'w1.h@example.org', 'Status' => 'In Sensei' ) ),
	)
);
list( $plan ) = planned( $w1_ties );
ck( 'two ties that share a report row: one cannot_pair naming both addresses and the four rows, four unpaired', array( w1_rows( $plan, 'cannot_pair' ), $plan['counts']['unpaired'], $plan['enrollments'] ), array(
	array( array( 'cannot_pair', true, 'w1.h@example.org, w1.i@example.org', array( rid( 'S', 1233 ), rid( 'S', 1234 ), rid( 'R', 1233 ), rid( 'R', 1234 ) ), 'students' ) ),
	4,
	array(),
) );
ck( 'the same, whatever the read\'s order', w1_same_reversed( $w1_ties ), true );

// Item 164: an address trimmed of Unicode spaces, and a value that is no single address.
account( 1240, 'w1.spaced@example.org', array( 'wpcpm_student' ) );
$w1_space = rows(
	array(
		srow( 1241, array( 'Full Name' => 'Student S', 'Email' => "w1.spaced@example.org\u{00A0}", 'Status' => 'In Sensei' ) ),
		srow( 1242, array( 'Full Name' => 'Student T', 'Email' => 'w1.spa ced@example.org', 'Status' => 'In Sensei' ) ),
		srow( 1243, array( 'Full Name' => 'Student E', 'Email' => array( 'w1.e1@example.org', 'w1.e2@example.org' ), 'Status' => 'In Sensei' ) ),
		srow( 1244, array( 'Full Name' => 'Student Z', 'Email' => "\u{FEFF}W1.Zero@example.org", 'Status' => 'In Sensei' ) ),
		srow( 1245, array( 'Full Name' => 'Student X', 'Email' => 'w1.x@example.org; w1.y@example.org', 'Status' => 'Dropped out' ) ),
		srow( 1246, array( 'Full Name' => 'Student N', 'Email' => 'w1.no.at.example.org', 'Status' => 'Dropped out' ) ),
	),
	array(
		rrow( 1241, array( 'Name' => 'Student S', 'Email' => 'w1.spaced@example.org', 'Status' => 'In Sensei' ) ),
		rrow( 1244, array( 'Name' => 'Student Z', 'Email' => 'w1.zero@example.org', 'Status' => 'In Sensei' ) ),
	)
);
$w1_space['feedback'] = array( rid( 'F', 1241 ) => array( 'id' => rid( 'F', 1241 ), 'createdTime' => '2026-02-01T10:00:00.000Z', 'fields' => array( 'Email' => "w1.spaced@example.org\u{00A0}", 'Course' => 'In Sensei', 'F1- Overall experience so far' => 4 ) ) );
list( $plan ) = planned( $w1_space );
$w1_enr = static function ( array $plan ) {
	$out = array();
	foreach ( $plan['enrollments'] as $key => $e ) {
		$out[ $key ] = array( $e['fields']['email'], $e['user_id'], $e['fields']['airtable']['students'], $e['fields']['airtable']['feedback'] );
	}
	ksort( $out, SORT_STRING );
	return $out;
};
ck( 'a trailing no-break space and a leading zero-width no-break space are trimmed: each row joins its person, its account and its Feedback row', array_intersect_key( $w1_enr( $plan ), array_flip( array( rid( 'R', 1241 ), rid( 'R', 1244 ) ) ) ), array(
	rid( 'R', 1241 ) => array( 'w1.spaced@example.org', 1240, rid( 'S', 1241 ), rid( 'F', 1241 ) ),
	rid( 'R', 1244 ) => array( 'w1.zero@example.org', 0, rid( 'S', 1244 ), '' ),
) );
ck( 'a space inside, a list of two, a semicolon, no "@": no address; the current ones block as no_address, the closed ones are kept held for no one', array( w1_rows( $plan, 'no_address' ), array_diff_key( $w1_enr( $plan ), array_flip( array( rid( 'R', 1241 ), rid( 'R', 1244 ) ) ) ) ), array(
	array(
		array( 'no_address', true, '', array( rid( 'S', 1242 ) ), 'students' ),
		array( 'no_address', true, '', array( rid( 'S', 1243 ) ), 'students' ),
		array( 'no_address', false, '', array( rid( 'S', 1245 ) ), 'students' ),
		array( 'no_address', false, '', array( rid( 'S', 1246 ) ), 'students' ),
	),
	array(
		rid( 'S', 1245 ) => array( '', 0, rid( 'S', 1245 ), '' ),
		rid( 'S', 1246 ) => array( '', 0, rid( 'S', 1246 ), '' ),
	),
) );
ck( 'the same, whatever the read\'s order', w1_same_reversed( $w1_space ), true );

// The Mentors rows and the applications: a no-break space trimmed there too.
account( 1250, 'w1.mentor@example.org', array( 'wpcpm_mentor' ) );
application( 1260, "w1.mentor@example.org\u{00A0}", 'private', WPCPM_Mentor_Application::STATE_SELECTED );
list( $plan ) = planned( array( 'mentors' => array( rid( 'M', 1250 ) => mrow( 1250, array( 'Full Name' => 'Mentor W', 'Email' => "w1.mentor@example.org\u{00A0}", 'Status' => 'Active' ) ) ) ) );
ck( 'a Mentors row with a trailing no-break space: its account and its application found, the address trimmed', array( $plan['mentors'][ rid( 'M', 1250 ) ]['user_id'] ?? null, $plan['mentors'][ rid( 'M', 1250 ) ]['fields']['email'] ?? null, $plan['mentors'][ rid( 'M', 1250 ) ]['fields']['application'] ?? null ), array( 1250, 'w1.mentor@example.org', 1260 ) );
unset( $GLOBALS['posts'][1260], $GLOBALS['pmeta'][1260] );

// Item 163: a mentor whose row left the Active status.
fresh_site();
$w1_mentor = static function ( $n, $status ) {
	$cells = array( 'Full Name' => 'Mentor L' . $n, 'Email' => 'w1.left' . $n . '@example.org' );
	if ( '' !== $status ) {
		$cells['Status'] = $status;
	}
	return array( 'mentors' => array( rid( 'M', $n ) => mrow( $n, $cells ) ) );
};
list( $plan ) = planned( $w1_mentor( 1301, 'Active' ), $sealer, $fp_extra );
WPCPM_People_Fill::apply( $plan );
list( $plan ) = planned( $w1_mentor( 1301, 'Dropped out' ), $sealer, $fp_extra );
list( $inactive ) = planned( $w1_mentor( 1301, 'Inactive' ), $sealer, $fp_extra );
ck( 'item 163: Active, then Dropped out with the record live: planned inactive, its fields as an Inactive row\'s', array( $plan['mentors'][ rid( 'M', 1301 ) ]['fields']['state'] ?? null, $plan['mentors'][ rid( 'M', 1301 ) ] ?? null ), array( 'inactive', $inactive['mentors'][ rid( 'M', 1301 ) ] ?? 'none' ) );
$w1_apply = WPCPM_People_Fill::apply( $plan );
ck( 'written inactive by apply()', array( $w1_apply['mentors_written'], WPCPM_Mentor_Records::get( WPCPM_Mentor_Records::find_by_key( rid( 'M', 1301 ) ) )['state'] ?? null ), array( 1, 'inactive' ) );
list( $again ) = planned( $w1_mentor( 1301, 'Dropped out' ), $sealer, $fp_extra );
ck( 'the hash stable at the next plan, and the next apply writes nothing', array( is_string( $again['mentors'][ rid( 'M', 1301 ) ]['hash'] ?? null ), $again['mentors'][ rid( 'M', 1301 ) ]['hash'] ?? null, WPCPM_People_Fill::apply( $again )['mentors_written'] ), array( true, $plan['mentors'][ rid( 'M', 1301 ) ]['hash'] ?? 'none', 0 ) );
list( $plan ) = planned( $w1_mentor( 1301, '' ), $sealer, $fp_extra );
ck( 'with no status, likewise planned inactive', $plan['mentors'][ rid( 'M', 1301 ) ]['fields']['state'] ?? null, 'inactive' );
list( $plan ) = planned( $w1_mentor( 1302, 'Declined' ), $sealer, $fp_extra );
ck( 'a row at such a status with no record on the site: nothing planned', $plan['mentors'], array() );
list( $plan ) = planned( $w1_mentor( 1303, 'Active' ), $sealer, $fp_extra );
WPCPM_People_Fill::apply( $plan );
WPCPM_People_Fill::remove( rid( 'M', 1303 ), 0 );
list( $plan ) = planned( $w1_mentor( 1303, 'Dropped out' ), $sealer, $fp_extra );
ck( 'and a removed record: nothing planned', $plan['mentors'], array() );

// Item 163: a live enrollment whose every stored row is now marked Duplicated.
fresh_site();
$w1_dup = static function ( $s_status, $r_status, $with_report = true ) {
	return rows(
		array( srow( 1401, array( 'Full Name' => 'Student U', 'Email' => 'w1.dup@example.org', 'Status' => $s_status, 'Students Reports' => array( rid( 'R', 1401 ) ) ) ) ),
		$with_report ? array( rrow( 1401, array( 'Name' => 'Student U', 'Email' => 'w1.dup@example.org', 'Status' => $r_status ) ) ) : array()
	);
};
list( $plan ) = planned( $w1_dup( 'Developer Track', 'Developer Track' ), $sealer, $fp_extra );
WPCPM_People_Fill::apply( $plan );
list( $plan ) = planned( $w1_dup( 'Duplicated', 'Duplicated' ), $sealer, $fp_extra );
ck( 'every stored row now Duplicated: one blocking duplicated_recorded row, the stored address, the key, its group; not planned, not gone', array( w1_rows( $plan, 'duplicated_recorded' ), isset( $plan['enrollments'][ rid( 'R', 1401 ) ] ), $plan['gone'] ), array(
	array( array( 'duplicated_recorded', true, 'w1.dup@example.org', array( rid( 'R', 1401 ) ), 'students' ) ),
	false,
	array(),
) );
ck( 'its note', problems_of( $plan, 'duplicated_recorded' )[0]['note'] ?? null, 'This record\'s rows are marked Duplicated in Airtable. Remove the record with wp wpcredits people_fill --remove=<key>.' );
list( $plan ) = planned( $w1_dup( 'Duplicated', 'Duplicated' ), $sealer, array_merge( $fp_extra, array( 'complete' => true ) ) );
ck( 'after a complete read too: listed once, not gone', array( count( problems_of( $plan, 'duplicated_recorded' ) ), $plan['gone'] ), array( 1, array() ) );
ck( 'the same, whatever the read\'s order', w1_same_reversed( $w1_dup( 'Duplicated', 'Duplicated' ), $fp_extra ), true );
list( $plan ) = planned( $w1_dup( 'Duplicated', 'Developer Track' ), $sealer, $fp_extra );
ck( 'one row Duplicated and the other still planned: not listed', array( problems_of( $plan, 'duplicated_recorded' ), isset( $plan['enrollments'][ rid( 'R', 1401 ) ] ) ), array( array(), true ) );
list( $plan ) = planned( $w1_dup( 'Duplicated', '', false ), $sealer, $fp_extra );
ck( 'the Students row Duplicated and the report row not in the read, the read not complete: not listed (a complete read lists it: the wave\'s review, below)', problems_of( $plan, 'duplicated_recorded' ), array() );
WPCPM_People_Fill::remove( rid( 'R', 1401 ), 0 );
list( $plan ) = planned( $w1_dup( 'Duplicated', 'Duplicated' ), $sealer, $fp_extra );
ck( 'a removed record whose rows are Duplicated: not listed', problems_of( $plan, 'duplicated_recorded' ), array() );

echo "\n=== The whole-branch review: a certificate code is sealed before a page is staged (item 159) ===\n";

/** The options that hold a text, by name: every option whose stored value, as JSON, holds it. */
function w1b_holding( $text ) {
	$names = array();
	foreach ( $GLOBALS['opts'] as $name => $value ) {
		if ( false !== strpos( (string) json_encode( $value ), (string) $text ) ) {
			$names[] = (string) $name;
		}
	}
	return $names;
}

$w1b_code_b = 'Certificate Code (Institution track)';
$w1b_sealed = 'The certificate codes could not be sealed, so nothing was written.';

// A whole fill, every option scanned after each tick: the code is nowhere in the clear, at any tick.
a16_world();
$w1b_plain = array();
$w1b_page  = null;
$w1b_state = array( 'phase' => 'record' );
a16_run(
	$w1b_state,
	null,
	static function ( array $state ) use ( &$w1b_plain, &$w1b_page ) {
		$held = w1b_holding( 'CODE-MARKER-TICK' );
		if ( array() !== $held ) {
			$w1b_plain[] = array( $state['record']['step'] ?? '', $held );
		}
		if ( null === $w1b_page && isset( $GLOBALS['opts']['wpcpm_people_stage_reports_0'] ) ) {
			$w1b_page = $GLOBALS['opts']['wpcpm_people_stage_reports_0'];
		}
	}
);
ck( 'a whole fill across ticks: after each tick, no option holds a certificate code in the clear', $w1b_plain, array() );
$w1b_cell = null;
foreach ( (array) $w1b_page as $w1b_row ) {
	if ( rid( 'R', 7702 ) === ( $w1b_row['id'] ?? '' ) ) {
		$w1b_cell = $w1b_row;
	}
}
ck( 'the staged Students Reports page holds the code cell sealed, and the row names the columns it sealed', array( 0 === strpos( (string) ( $w1b_cell['fields'][ $w1b_code_b ] ?? '' ), 'sealed-v1:' ), $w1b_cell['sealed'] ?? null ), array( true, array( $w1b_code_b ) ) );
ck( 'a row with no code is staged as it was read, with no mark', array_key_exists( 'sealed', (array) ( $w1b_page[0] ?? array() ) ), false );
// The record this fill writes is the one it wrote before the codes were sealed on the page (recorded on the code at
// 61d8405a): the same sealed code, the same hash.
ck( 'the record the fill writes is as before: the same sealed code, the same hash', array( md5( serialize( record_state() ) ), WPCPM_Secret::unseal_from_option( enrollment_of( rid( 'R', 7702 ) )['graduation']['code'] ?? '' ), WPCPM_People_Fill::runs()[0]['complete'] ?? null ), array( '5a3472a4365d70105153f1dafd50c919', 'CODE-MARKER-TICK', true ) );

// A sealer that refuses: the fill ends incomplete before anything is staged in the clear, nothing written.
a16_world();
$GLOBALS['seal_refuses'] = true;
$w1b_plain = array();
$w1b_state = array( 'phase' => 'record' );
a16_run(
	$w1b_state,
	null,
	static function () use ( &$w1b_plain ) {
		$w1b_plain = array_merge( $w1b_plain, w1b_holding( 'CODE-MARKER-TICK' ) );
	}
);
$GLOBALS['seal_refuses'] = false;
$w1b_run = WPCPM_People_Fill::runs()[0] ?? array();
ck( 'a sealer that refuses ends the fill incomplete, Students Reports short, with its sentence', array( a16_over( $w1b_state ), $w1b_run['complete'] ?? null, $w1b_run['short'] ?? null, $w1b_run['error'] ?? null ), array( true, false, array( 'reports' ), $w1b_sealed ) );
ck( 'and nothing is written, no code is in the clear at any tick, the staging is cleared and the lock let go', array( a16_keys(), $w1b_plain, w1b_holding( 'CODE-MARKER-TICK' ), stage_names(), WPCPM_Lock::$held ), array( array(), array(), array(), array(), array() ) );

// A staged cell that cannot be unsealed: the plan step ends the fill incomplete, nothing written.
a16_world();
list( $w1b_state ) = a16_until( static function ( array $state ) { return 'plan' === ( $state['record']['step'] ?? '' ); } );
foreach ( $GLOBALS['opts']['wpcpm_people_stage_reports_0'] as $w1b_n => $w1b_row ) {
	if ( isset( $w1b_row['fields'][ $w1b_code_b ] ) ) {
		$GLOBALS['opts']['wpcpm_people_stage_reports_0'][ $w1b_n ]['fields'][ $w1b_code_b ] = 'not-a-sealed-value';
	}
}
a16_tick( $w1b_state );
$w1b_run = WPCPM_People_Fill::runs()[0] ?? array();
ck( 'a staged code cell that cannot be unsealed ends the fill at its plan step, incomplete, Students Reports short, with the sentence', array( a16_over( $w1b_state ), $w1b_run['complete'] ?? null, $w1b_run['short'] ?? null, $w1b_run['error'] ?? null ), array( true, false, array( 'reports' ), $w1b_sealed ) );
ck( 'and nothing is written, the staging is cleared and the lock let go', array( a16_keys(), stage_names(), WPCPM_Lock::$held ), array( array(), array(), array() ) );

echo "\n=== The wave's review: a staged page holds no attachment link (B1) ===\n";

/** The names of the options that hold the fixture's link host or the word thumbnails, the files list left out or not. */
function wr_links( $with_files ) {
	$names = array();
	foreach ( $GLOBALS['opts'] as $name => $value ) {
		if ( ! $with_files && WPCPM_People_Files::OPT === $name ) {
			continue;
		}
		$text = (string) json_encode( $value, JSON_UNESCAPED_SLASHES );
		if ( false !== strpos( $text, 'airtableusercontent.com' ) || false !== stripos( $text, 'thumbnails' ) ) {
			$names[] = (string) $name;
		}
	}
	return $names;
}
/** An attachment item as Airtable sends one: its link, its thumbnails' links and a key the cut leaves out. */
function wr_attachment( $id, $name ) {
	return array(
		'id'         => $id,
		'width'      => 10,
		'height'     => 10,
		'url'        => 'https://v5.airtableusercontent.com/file/' . $name,
		'filename'   => $name . '.png',
		'size'       => 10,
		'type'       => 'image/png',
		'thumbnails' => array(
			'small' => array( 'url' => 'https://v5.airtableusercontent.com/thumb/' . $name . '-small', 'width' => 36, 'height' => 36 ),
			'large' => array( 'url' => 'https://v5.airtableusercontent.com/thumb/' . $name . '-large', 'width' => 512, 'height' => 512 ),
		),
	);
}

// The whole fill of the suite, its file now with the thumbnails and keys Airtable sends: the record is the one it wrote before.
a16_world();
$GLOBALS['a16_tables']['tblA16REPORTS001'][2]['fields'][ $a16_file ] = array( array_merge( $GLOBALS['a16_tables']['tblA16REPORTS001'][2]['fields'][ $a16_file ][0], array( 'width' => 10, 'height' => 10, 'thumbnails' => array( 'large' => array( 'url' => 'https://v5.airtableusercontent.com/thumb/a16', 'width' => 512, 'height' => 512 ) ) ) ) );
$wr_seen  = array();
$wr_page  = null;
$wr_state = array( 'phase' => 'record' );
a16_run(
	$wr_state,
	null,
	static function ( array $state ) use ( &$wr_seen, &$wr_page ) {
		$wr_seen = array_merge( $wr_seen, wr_links( false ) );
		if ( null === $wr_page && isset( $GLOBALS['opts']['wpcpm_people_stage_reports_1'] ) ) {
			$wr_page = $GLOBALS['opts']['wpcpm_people_stage_reports_1'];
		}
	}
);
$wr_seen = array_merge( $wr_seen, wr_links( false ) );
$wr_item = (array) ( $wr_page[0]['fields'][ $a16_file ][0] ?? array() );
ksort( $wr_item );
ck( 'on a copy, after each tick no option but the files list holds the link host or the word thumbnails', array_values( array_unique( $wr_seen ) ), array() );
ck( 'the staged item is cut to its ID, file name, size and type', $wr_item, array( 'filename' => 'style.png', 'id' => 'attA16FILE0000001', 'size' => 10, 'type' => 'image/png' ) );
ck( 'and the files list was handed the page as Airtable sent it: it holds the file\'s link', $GLOBALS['opts'][ WPCPM_People_Files::OPT ]['attA16FILE0000001']['link'] ?? null, 'https://v5.airtableusercontent.com/file/a16' );
ck( 'the record the fill writes is as before this change: the same hash', array( md5( serialize( record_state() ) ), WPCPM_People_Fill::runs()[0]['complete'] ?? null ), array( '5a3472a4365d70105153f1dafd50c919', true ) );

// Any table, any column, at any depth: off a copy the file is fetched in its tick, so no option at all holds a link.
a16_world();
$GLOBALS['a16_env'] = 'production';
$GLOBALS['a16_tables']['tblA16REPORTS001'][2]['fields'][ $a16_file ] = array( wr_attachment( 'attA16FILE0000001', 'style' ) );
$GLOBALS['a16_tables']['tblA16STUDENTS01'][2]['fields']['Full Name'] = array( wr_attachment( 'attA16STUDENT0001', 'student' ) );
$GLOBALS['a16_tables']['tblA16FEEDBACK01'][0]['fields']['F1- Overall experience so far'] = array( array( 'inner' => array( wr_attachment( 'attA16FEEDBACK001', 'feedback' ) ) ) );
$wr_seen  = array();
$wr_state = array( 'phase' => 'record' );
a16_run(
	$wr_state,
	null,
	static function () use ( &$wr_seen ) {
		$wr_seen = array_merge( $wr_seen, wr_links( true ) );
	}
);
$wr_seen = array_merge( $wr_seen, wr_links( true ) );
ck( 'with attachments in a Students, a report and a Feedback column, one nested: after each tick no option holds the link host or the word thumbnails', array( array_values( array_unique( $wr_seen ) ), a16_over( $wr_state ), WPCPM_People_Fill::runs()[0]['complete'] ?? null ), array( array(), true, true ) );
// The plan is made from the staged page, so a stored file still reaches its enrollment by the attachment's ID alone
// (the re-look of the wave's fix round): the file is stored before the fill, as a tick's fetch leaves it.
a16_world();
$GLOBALS['a16_tables']['tblA16REPORTS001'][2]['fields'][ $a16_file ] = array( wr_attachment( 'attA16FILE0000001', 'style' ) );
$GLOBALS['posts'][91] = array( 'type' => 'attachment', 'status' => 'private', 'author' => 0 );
$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = array( 'attA16FILE0000001' => array( 'row' => rid( 'R', 7703 ), 'column' => $a16_file, 'stored' => array( 'airtable' => 'attA16FILE0000001', 'attachment' => 91, 'name' => 'style.png' ) ) );
$wr_state = array( 'phase' => 'record' );
a16_run( $wr_state );
ck( 'a file stored before the fill reaches its enrollment through the staged page: the enrollment of the report row holds it, under its column', array( a16_over( $wr_state ), WPCPM_People_Fill::runs()[0]['complete'] ?? null, enrollment_of( rid( 'R', 7703 ) )['files'] ?? null ), array( true, true, array( $a16_file => array( array( 'airtable' => 'attA16FILE0000001', 'attachment' => 91, 'name' => 'style.png' ) ) ) ) );

echo "\n=== A page the file list's lock refused is read again ===\n";

// A tick lists the files of the Students Reports page it read: with the list's lock held by another request, the page is
// neither counted nor passed. The offset stays, and the next tick reads that page again and lists its file.
a16_world();
$busy_file = 'attA16BUSY0000001';
$GLOBALS['a16_tables']['tblA16REPORTS001'][0]['fields'][ $a16_file ] = array( wr_attachment( $busy_file, 'busy' ) );
$busy_state = array( 'phase' => 'record' );
$busy_lock  = WPCPM_Lock::take( WPCPM_People_Files::LOCK, 120 );

for ( $busy_i = 0; $busy_i < 12 && ( ! isset( $busy_state['record']['table'] ) || 'reports' !== $busy_state['record']['table'] ); $busy_i++ ) {
	a16_tick( $busy_state );
}

$busy_before = array( $busy_state['record']['table'], $busy_state['record']['offset'], $busy_state['record']['page'], $busy_state['record']['reads']['reports'] ?? null );
$busy_answer = a16_tick( $busy_state );
$busy_after  = array( $busy_state['record']['table'], $busy_state['record']['offset'], $busy_state['record']['page'], $busy_state['record']['reads']['reports'] ?? null );
$busy_listed = array_keys( $GLOBALS['opts'][ WPCPM_People_Files::OPT ] ?? array() );
WPCPM_Lock::release( WPCPM_People_Files::LOCK, $busy_lock );
$busy_next = a16_tick( $busy_state );

ck(
	'a Students Reports page whose files the list\'s busy lock refused is not counted or passed: the table, offset and page stay, nothing is listed, and the next tick reads that page again and lists its file',
	array( $busy_answer, $busy_after === $busy_before, $busy_listed, $busy_next, $busy_state['record']['offset'], $busy_state['record']['page'], array_keys( $GLOBALS['opts'][ WPCPM_People_Files::OPT ] ?? array() ), array_values( array_filter( array_map( static function ( $r ) { return $r[0] . ' ' . $r[1]; }, a16_reads( $GLOBALS['a16_at'] ) ), static function ( $r ) { return 0 === strpos( $r, 'tblA16REPORTS001' ); } ) ) ),
	array( true, true, array(), true, 'off2', 1, array( $busy_file ), array( 'tblA16REPORTS001 ', 'tblA16REPORTS001 ' ) )
);
ck( 'and the tick\'s read went to Airtable twice for that page: the files list holds it once', count( array_keys( $GLOBALS['opts'][ WPCPM_People_Files::OPT ] ?? array() ) ), 1 );

// The command's reader: the same refusal ends the run short, with the sentence for a fill that holds the lock, nothing written.
a17b_world();
$GLOBALS['a16_tables']['tblA16REPORTS001'][0]['fields'][ $a16_file ] = array( wr_attachment( $busy_file, 'busy' ) );
$busy_lock = WPCPM_Lock::take( WPCPM_People_Files::LOCK, 120 );
$busy_run  = a17b_run();
WPCPM_Lock::release( WPCPM_People_Files::LOCK, $busy_lock );

ck(
	'the command, its Students Reports page refused by the list\'s busy lock, ends short and says a fill is running; nothing of it is written',
	array( a17b_of( $busy_run, 'complete' ), a17b_of( $busy_run, 'error' ), array_key_exists( WPCPM_People_Files::OPT, $GLOBALS['opts'] ), in_array( 'reports', (array) ( a17b_of( $busy_run, 'run' )['short'] ?? array() ), true ) ),
	array( false, 'The list of stored files is busy. Wait until it finishes, then run the command again.', false, true )
);

echo "\n=== The wave's review: an address trimmed of zero-width characters (B2) ===\n";

fresh_site();
$GLOBALS['users']   = array();
$GLOBALS['umeta']   = array();
$GLOBALS['filters'] = array();
account( 1280, 'wr.zero@example.org', array( 'wpcpm_student' ) );
$wr_zero = rows(
	array(
		srow( 1281, array( 'Full Name' => 'Student Q', 'Email' => "wr.zero@example.org\u{200B}", 'Status' => 'In Sensei' ) ),
		srow( 1282, array( 'Full Name' => 'Student J', 'Email' => "\u{200C}wr.joiner@example.org\u{200D}", 'Status' => 'In Sensei' ) ),
		srow( 1283, array( 'Full Name' => 'Student W', 'Email' => "wr.word@example.org\u{2060}", 'Status' => 'In Sensei' ) ),
	),
	array(
		rrow( 1281, array( 'Name' => 'Student Q', 'Email' => 'wr.zero@example.org', 'Status' => 'In Sensei' ) ),
		rrow( 1282, array( 'Name' => 'Student J', 'Email' => 'wr.joiner@example.org', 'Status' => 'In Sensei' ) ),
		rrow( 1283, array( 'Name' => 'Student W', 'Email' => 'wr.word@example.org', 'Status' => 'In Sensei' ) ),
	)
);
list( $plan ) = planned( $wr_zero );
$wr_out = array();
foreach ( $plan['enrollments'] as $key => $e ) {
	$wr_out[ $key ] = array( $e['fields']['email'], $e['user_id'], $e['fields']['airtable']['students'] ?? '', $e['fields']['airtable']['reports'] ?? '' );
}
ksort( $wr_out, SORT_STRING );
ck( 'an address followed by U+200B pairs with its report row and finds its account; U+200C, U+200D and U+2060 are trimmed too', $wr_out, array(
	rid( 'R', 1281 ) => array( 'wr.zero@example.org', 1280, rid( 'S', 1281 ), rid( 'R', 1281 ) ),
	rid( 'R', 1282 ) => array( 'wr.joiner@example.org', 0, rid( 'S', 1282 ), rid( 'R', 1282 ) ),
	rid( 'R', 1283 ) => array( 'wr.word@example.org', 0, rid( 'S', 1283 ), rid( 'R', 1283 ) ),
) );
ck( 'nothing is listed for them, and no address the plan holds keeps such a character', array( array_column( $plan['problems'], 'case' ), preg_match( '/[\x{200B}\x{200C}\x{200D}\x{2060}]/u', (string) json_encode( $plan, JSON_UNESCAPED_UNICODE ) ) ), array( array(), 0 ) );
WPCPM_People_Fill::apply( $plan );
ck( 'and the record\'s address holds no such character', array( enrollment_of( rid( 'R', 1281 ) )['email'] ?? null, preg_match( '/[\x{200B}\x{200C}\x{200D}\x{2060}]/u', (string) json_encode( $GLOBALS['rows'], JSON_UNESCAPED_UNICODE ) ) ), array( 'wr.zero@example.org', 0 ) );

echo "\n=== The wave's review: a record whose rows are all set aside or gone (B3) ===\n";

fresh_site();
$wr_dup = static function ( $students, $reports ) {
	return rows(
		null === $students ? array() : array( srow( 1501, array( 'Full Name' => 'Student V', 'Email' => 'wr.dup@example.org', 'Status' => $students, 'Students Reports' => array( rid( 'R', 1501 ) ) ) ) ),
		null === $reports ? array() : array( rrow( 1501, array( 'Name' => 'Student V', 'Email' => 'wr.dup@example.org', 'Status' => $reports ) ) )
	);
};
$wr_complete = array_merge( $fp_extra, array( 'complete' => true ) );
list( $plan ) = planned( $wr_dup( 'Developer Track', 'Developer Track' ), $sealer, $fp_extra );
WPCPM_People_Fill::apply( $plan );
$wr_listed = array( array( 'duplicated_recorded', true, 'wr.dup@example.org', array( rid( 'R', 1501 ) ), 'students' ) );
list( $plan ) = planned( $wr_dup( 'Duplicated', null ), $sealer, $wr_complete );
ck( 'after a complete read, the Students row Duplicated and the report row absent: one blocking duplicated_recorded row, not gone', array( w1_rows( $plan, 'duplicated_recorded' ), $plan['gone'], problems_of( $plan, 'gone' ) ), array( $wr_listed, array(), array() ) );
list( $plan ) = planned( $wr_dup( null, 'Duplicated' ), $sealer, $wr_complete );
ck( 'the report row Duplicated and the Students row absent: the same', array( w1_rows( $plan, 'duplicated_recorded' ), $plan['gone'], problems_of( $plan, 'gone' ) ), array( $wr_listed, array(), array() ) );
list( $plan ) = planned( $wr_dup( 'Duplicated', 'Duplicated' ), $sealer, $wr_complete );
ck( 'both Duplicated: listed once, not gone, as before', array( w1_rows( $plan, 'duplicated_recorded' ), $plan['gone'] ), array( $wr_listed, array() ) );
list( $plan ) = planned( $wr_dup( null, null ), $sealer, $wr_complete );
ck( 'both absent: gone, as before, and not duplicated_recorded', array( problems_of( $plan, 'duplicated_recorded' ), $plan['gone'] ), array( array(), array( rid( 'R', 1501 ) ) ) );
foreach ( array( 'the Students row Duplicated, the report row absent' => array( 'Duplicated', null ), 'the report row Duplicated, the Students row absent' => array( null, 'Duplicated' ), 'both absent' => array( null, null ) ) as $wr_how => $wr_pair ) {
	list( $plan ) = planned( $wr_dup( $wr_pair[0], $wr_pair[1] ), $sealer, $fp_extra );
	ck( "an incomplete read, {$wr_how}: listed neither duplicated_recorded nor gone", array( problems_of( $plan, 'duplicated_recorded' ), $plan['gone'] ), array( array(), array() ) );
}

echo "\n=== The wave's review: the plan step holds and checks the fill's lock (B4) ===\n";

a16_world();
list( $wr_state ) = a16_until( static function ( array $state ) { return 'plan' === ( $state['record']['step'] ?? '' ); } );
WPCPM_Lock::$take_ttls = array();
WPCPM_Lock::$ttls      = array();
a16_tick( $wr_state, microtime( true ) - 1 );
ck( 'the plan step takes the lock for the closing time', array_values( array_filter( WPCPM_Lock::$take_ttls, static function ( $t ) { return 'wpcpm_people_fill' === $t[0]; } ) ), array( array( 'wpcpm_people_fill', 600 ) ) );
ck( 'and extends it for the ordinary time right before it stages its plan, keeping the new token', array( array_values( array_filter( WPCPM_Lock::$ttls, static function ( $t ) { return 'wpcpm_people_fill' === $t[0]; } ) ), $wr_state['record']['step'] ?? null, (string) ( $wr_state['record']['lock'] ?? '' ) === (string) ( WPCPM_Lock::$held['wpcpm_people_fill'] ?? 'none' ), in_array( 'wpcpm_people_stage_plan_students_0', stage_names(), true ) ), array( array( array( 'wpcpm_people_fill', 120 ) ), 'apply', true, true ) );
a16_run( $wr_state );
ck( 'and the fill ends complete, as an unbroken one', array( WPCPM_People_Fill::runs()[0]['complete'] ?? null, record_state() == $a16_whole_state ), array( true, true ) );

a16_world();
list( $wr_state ) = a16_until( static function ( array $state ) { return 'plan' === ( $state['record']['step'] ?? '' ); } );
WPCPM_Lock::$extends      = array();
WPCPM_Lock::$take_over_at = array( 1, '1999999990' );
$wr_answer                = a16_tick( $wr_state, microtime( true ) - 1 );
WPCPM_Lock::$take_over_at = array();
$wr_run                   = WPCPM_People_Fill::runs()[0] ?? array();
ck( 'a lock taken over during the plan: the fill ends with "A fill was running.", nothing staged, the other\'s lock kept', array( a16_over( $wr_state ), $wr_run['complete'] ?? null, $wr_run['error'] ?? null, stage_names(), WPCPM_Lock::$held, a16_keys() ), array( true, false, 'A fill was running.', array(), array( 'wpcpm_people_fill' => '1999999990' ), array() ) );
WPCPM_Lock::$held = array();

echo "\n=== Item 179: a pair whose two rows name different schools ===\n";

fresh_site();
$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();
unset( $GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ] );
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ] = array(
	'v'            => WPCPM_Mentors_Sync::LOOKUPS_VERSION,
	'institutions' => array( rid( 'I', 1791 ) => 'School One', rid( 'I', 1792 ) => 'School Two', rid( 'I', 1793 ) => 'School Three' ),
	'teams'        => array(),
);

$sd_note = 'The Students row and the Students Reports row name different schools. The record follows the Students row; make the two rows agree in Airtable.';

/** A Students row and a report row of one address, each with the schools given (none when empty), linked or not. */
$sd_pair = static function ( $n, $student_schools, $report_schools, $linked ) {
	$address = 'sd.' . $n . '@example.org';
	$s       = array( 'Full Name' => 'Student Sd', 'Email' => $address, 'Status' => 'In Sensei', 'Start Date' => '2026-02-01' );
	$r       = array( 'Name' => 'Student Sd', 'Email' => $address, 'Status' => 'In Sensei', 'Internship Start Date' => '2026-02-01' );
	if ( $linked ) {
		$s['Students Reports'] = array( rid( 'R', $n ) );
	}
	if ( array() !== $student_schools ) {
		$s['Educational Institutions'] = $student_schools;
	}
	if ( array() !== $report_schools ) {
		$r['Educational institution'] = $report_schools;
	}
	return array( srow( $n, $s ), rrow( $n, $r ) );
};

/** Rows of the pairs given, each pair as $sd_pair takes its arguments. */
$sd_rows = static function ( array $pairs ) use ( $sd_pair ) {
	$students = array();
	$reports  = array();
	foreach ( $pairs as $args ) {
		list( $s, $r ) = $sd_pair( ...$args );
		$students[]    = $s;
		$reports[]     = $r;
	}
	return rows( $students, $reports );
};

// Made by the link: the case, once, blocking, about the address, the two rows in order, its note, the students group.
list( $plan, $calls ) = planned( $sd_rows( array( array( 1791, array( rid( 'I', 1791 ) ), array( rid( 'I', 1792 ) ), true ) ) ) );
ck( 'item 179: a pair made by the link whose rows name two schools: one blocking institution_disagree row, the address, the Students row then the report row, its group', w1_rows( $plan, 'institution_disagree' ), array(
	array( 'institution_disagree', true, 'sd.1791@example.org', array( rid( 'S', 1791 ), rid( 'R', 1791 ) ), 'students' ),
) );
ck( 'its note, word for word', problems_of( $plan, 'institution_disagree' )[0]['note'] ?? null, $sd_note );
ck( 'the pair was made by the link, and the enrollment takes the Students row\'s school, as before', array( from_rows( $plan, rid( 'R', 1791 ) ), $plan['counts']['paired_link'], enr( $plan, rid( 'R', 1791 ) )['institution'] ?? null ), array( array( 'students' => rid( 'S', 1791 ), 'reports' => rid( 'R', 1791 ), 'feedback' => '' ), 1, rid( 'I', 1791 ) ) );
ck( 'the only blocking row of the plan, and the plan pure', array( array_values( array_map( static function ( $p ) { return $p['case']; }, array_filter( $plan['problems'], static function ( $p ) { return $p['blocks']; } ) ) ), $calls ), array( array( 'institution_disagree' ), array() ) );
$sd_listed = $plan['enrollments'][ rid( 'R', 1791 ) ] ?? null;
list( $plan ) = planned( $sd_rows( array( array( 1791, array( rid( 'I', 1791 ) ), array(), true ) ) ) );
ck( 'the case changes nothing written: the enrollment and its hash are those of the same rows with the report row naming no school', $sd_listed, $plan['enrollments'][ rid( 'R', 1791 ) ] ?? 'none' );

// Made by the address alone: the same.
list( $plan ) = planned( $sd_rows( array( array( 1792, array( rid( 'I', 1791 ) ), array( rid( 'I', 1793 ) ), false ) ) ) );
ck( 'a pair made by the address alone: paired, one blocking row, the Students row\'s school taken', array( from_rows( $plan, rid( 'R', 1792 ) ), $plan['counts']['paired_link'], w1_rows( $plan, 'institution_disagree' ), problems_of( $plan, 'institution_disagree' )[0]['note'] ?? null, enr( $plan, rid( 'R', 1792 ) )['institution'] ?? null ), array(
	array( 'students' => rid( 'S', 1792 ), 'reports' => rid( 'R', 1792 ), 'feedback' => '' ),
	0,
	array( array( 'institution_disagree', true, 'sd.1792@example.org', array( rid( 'S', 1792 ), rid( 'R', 1792 ) ), 'students' ) ),
	$sd_note,
	rid( 'I', 1791 ),
) );

// No disagreement: rows that agree, and a row that names no school, either way round.
list( $plan ) = planned( $sd_rows( array(
	array( 1793, array( rid( 'I', 1791 ) ), array( rid( 'I', 1791 ) ), true ),
	array( 1794, array(), array( rid( 'I', 1792 ) ), true ),
	array( 1795, array( rid( 'I', 1791 ) ), array(), true ),
) ) );
ck( 'a pair that agrees, a Students row with no school beside a report row with one, and the other way round: nothing listed, nothing blocks', array( problems_of( $plan, 'institution_disagree' ), array_values( array_filter( $plan['problems'], static function ( $p ) { return $p['blocks']; } ) ) ), array( array(), array() ) );
ck( 'and their schools as before: the shared one, the report row\'s, the Students row\'s', array( enr( $plan, rid( 'R', 1793 ) )['institution'] ?? null, enr( $plan, rid( 'R', 1794 ) )['institution'] ?? null, enr( $plan, rid( 'R', 1795 ) )['institution'] ?? null ), array( rid( 'I', 1791 ), rid( 'I', 1792 ), rid( 'I', 1791 ) ) );

// A Students row naming two schools, the report row's the second: the enrollment takes the first, so it is listed.
list( $plan ) = planned( $sd_rows( array( array( 1796, array( rid( 'I', 1792 ), rid( 'I', 1791 ) ), array( rid( 'I', 1791 ) ), true ) ) ) );
ck( 'a Students row naming two schools, the report row\'s its second: listed, the enrollment takes the first', array( w1_rows( $plan, 'institution_disagree' ), enr( $plan, rid( 'R', 1796 ) )['institution'] ?? null ), array(
	array( array( 'institution_disagree', true, 'sd.1796@example.org', array( rid( 'S', 1796 ), rid( 'R', 1796 ) ), 'students' ) ),
	rid( 'I', 1792 ),
) );

// Several pairs in one read: one row a pair, in the units' order, beside the pairs that agree.
$sd_many = $sd_rows( array(
	array( 1791, array( rid( 'I', 1791 ) ), array( rid( 'I', 1792 ) ), true ),
	array( 1792, array( rid( 'I', 1791 ) ), array( rid( 'I', 1793 ) ), false ),
	array( 1793, array( rid( 'I', 1791 ) ), array( rid( 'I', 1791 ) ), true ),
) );
list( $plan ) = planned( $sd_many );
ck( 'two disagreeing pairs and one that agrees, in one read: one row for each of the two', w1_rows( $plan, 'institution_disagree' ), array(
	array( 'institution_disagree', true, 'sd.1791@example.org', array( rid( 'S', 1791 ), rid( 'R', 1791 ) ), 'students' ),
	array( 'institution_disagree', true, 'sd.1792@example.org', array( rid( 'S', 1792 ), rid( 'R', 1792 ) ), 'students' ),
) );
ck( 'the same, whatever the read\'s order', w1_same_reversed( $sd_many ), true );

// Both rows naming one school the site no longer holds: they agree; the school is a broken link, as before.
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ]['institutions'] = array( rid( 'I', 1791 ) => 'School One' );
list( $plan ) = planned( $sd_rows( array( array( 1797, array( rid( 'I', 1798 ) ), array( rid( 'I', 1798 ) ), true ) ) ) );
ck( 'both rows naming one gone school: no institution_disagree row, the school left empty with its broken_link', array( problems_of( $plan, 'institution_disagree' ), enr( $plan, rid( 'R', 1797 ) )['institution'] ?? null, count( problems_of( $plan, 'broken_link' ) ) ), array( array(), '', 1 ) );
list( $plan ) = planned( $sd_rows( array( array( 1797, array( rid( 'I', 1798 ) ), array( rid( 'I', 1791 ) ), true ) ) ) );
ck( 'the Students row naming a gone school, the report row another: listed, the school left empty as before', array( count( problems_of( $plan, 'institution_disagree' ) ), enr( $plan, rid( 'R', 1797 ) )['institution'] ?? null ), array( 1, '' ) );

// The command: the case is a blocking row of its summary, and no printed line names it.
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ]['institutions'] = array( rid( 'I', 1791 ) => 'School One', rid( 'I', 1792 ) => 'School Two' );
a17b_world();
$GLOBALS['a16_tables']['tblA16STUDENTS01'][0]['fields']['Educational Institutions'] = array( rid( 'I', 1791 ) );
$GLOBALS['a16_tables']['tblA16REPORTS001'][0]['fields']['Educational institution']  = array( rid( 'I', 1792 ) );
$sd_run   = a17b_run();
$sd_lines = (array) a17b_of( $sd_run, 'lines' );
$sd_print = implode( "\n", $sd_lines );
ck( 'run(): the case counts among the rows that block the move', array( a17b_of( $sd_run, 'blocking' ), in_array( 'Rows that block the move: 1, good to know: 0', $sd_lines, true ) ), array( 1, true ) );
ck( 'and no printed line holds its name, address or record IDs', array( stripos( $sd_print, 'quillmarker' ), strpos( $sd_print, '@' ), preg_match( '/\brec[A-Za-z0-9]{14}\b/', $sd_print ), strpos( $sd_print, 'institution_disagree' ) ), array( false, false, 0, false ) );

echo "\n=== A staged read overtaken before planning ===\n";

a17b_world();
list( $older_state ) = a16_until( static function ( array $state ) { return 'plan' === ( $state['record']['step'] ?? '' ); } );
$older_state['record']['started'] -= 10;
$older_started = $older_state['record']['started'];
$GLOBALS['a16_tables']['tblA16STUDENTS01'][0]['fields']['Full Name'] = 'Student Willow';
$GLOBALS['a16_tables']['tblA16REPORTS001'][0]['fields']['Name'] = 'Student Willow';
$newer_command = a17b_run();
ck( 'the command completes while the older sync has pages ready to plan', array( a17b_of( $newer_command, 'complete' ), $older_state['record']['step'], in_array( 'wpcpm_people_stage_students_0', stage_names(), true ) ), array( true, 'plan', true ) );
$newer_record = record_state();
$GLOBALS['opt_log'] = array();
a16_tick( $older_state );
$older_run = array_values( array_filter( WPCPM_People_Fill::runs(), static function ( $row ) use ( $older_started ) { return $older_started === $row['started']; } ) )[0] ?? array();
$older_plans = array_filter( $GLOBALS['opt_log'], static function ( $write ) { return 'update' === $write[0] && 0 === strpos( $write[1], 'wpcpm_people_stage_plan_students_' ); } );
ck( 'the older sync ends at its planning lock with the existing sentence and no staged plan', array( a16_over( $older_state ), $older_run['error'] ?? null, $older_run['written'] ?? null, $older_run['skipped'] ?? null, count( $older_plans ), stage_names(), WPCPM_Lock::$held ), array( true, 'A newer fill wrote the record, so this one stopped.', 0, false, 0, array(), array() ) );
a16_drive( $older_state );
ck( 'the completed command record survives the older sync unchanged', record_state() == $newer_record, true );

echo "\n=== Mentor history and completion interrupted ===\n";

foreach ( array( 'before history', 'after history' ) as $stop_at ) {
	fresh_site();
	$interrupted_rows = array( 'mentors' => array( 'recFILL0000000001' => array( 'id' => 'recFILL0000000001', 'fields' => array( 'Full Name' => 'Mentor Willow', 'Email' => 'willow@example.org', 'Status' => 'Active' ) ) ) );
	list( $initial_plan ) = planned( $interrupted_rows, $sealer, $fp_extra );
	WPCPM_People_Fill::apply( $initial_plan );
	$interrupted_post = WPCPM_Mentor_Records::find_by_key( 'recFILL0000000001' );
	$interrupted_rows['mentors']['recFILL0000000001']['fields']['Full Name'] = 'Mentor Cedar';
	list( $interrupted_plan ) = planned( $interrupted_rows, $sealer, $fp_extra );
	$history_before = count( WPCPM_Institution_Audit::entries_for_mentor_rec( 'recFILL0000000001', 0 ) );
	$stop_fill = static function () { throw new RuntimeException( 'The request stopped.' ); };
	if ( 'before history' === $stop_at ) {
		$GLOBALS['on_audit_insert'] = $stop_fill;
	} else {
		// After the history row's last write: since eraser fix 7 its words, written after the key that lists it.
		$GLOBALS['after_post_update'] = static function ( $id ) use ( $stop_fill ) {
			if ( '' !== (string) get_post_meta( $id, WPCPM_Institution_Audit::META_MENTOR_REC, true ) ) {
				$stop_fill();
			}
		};
	}
	$stopped = false;
	try {
		WPCPM_People_Fill::apply( $interrupted_plan );
	} catch ( RuntimeException $e ) {
		$stopped = true;
	}
	unset( $GLOBALS['after_meta_update'], $GLOBALS['after_post_update'], $GLOBALS['on_audit_insert'] );
	ck( $stop_at . ': changed fields have no completion stamp', array( $stopped, get_post_meta( $interrupted_post, WPCPM_Mentor_Records::META_NAME, true ), get_post_meta( $interrupted_post, WPCPM_Mentor_Records::META_SOURCE, true ), count( WPCPM_Institution_Audit::entries_for_mentor_rec( 'recFILL0000000001', 0 ) ) - $history_before ), array( true, 'Mentor Cedar', '', 'after history' === $stop_at ? 1 : 0 ) );
	$retried = WPCPM_People_Fill::apply( $interrupted_plan );
	ck( $stop_at . ': retry finishes the same record with exactly one history row', array( $retried['mentors_written'], $retried['unchanged'], WPCPM_Mentor_Records::find_by_key( 'recFILL0000000001' ), get_post_meta( $interrupted_post, WPCPM_Mentor_Records::META_SOURCE, true )['hash'] ?? null, count( WPCPM_Institution_Audit::entries_for_mentor_rec( 'recFILL0000000001', 0 ) ) - $history_before ), array( 1, 0, $interrupted_post, $interrupted_plan['mentors']['recFILL0000000001']['hash'], 1 ) );
	ck( $stop_at . ': a completed retry is unchanged on the next fill', WPCPM_People_Fill::apply( $interrupted_plan )['unchanged'], 1 );
}

// Eraser fix 7: a request stopped right after the key that lists the history row, before the rest of the row, leaves a
// row listed that holds no kind, no words and no data; the retry writes the whole row beside it and finishes the record.
fresh_site();
$cut_rows = array( 'mentors' => array( 'recFILL0000000001' => array( 'id' => 'recFILL0000000001', 'fields' => array( 'Full Name' => 'Mentor Willow', 'Email' => 'willow@example.org', 'Status' => 'Active' ) ) ) );
list( $cut_first ) = planned( $cut_rows, $sealer, $fp_extra );
WPCPM_People_Fill::apply( $cut_first );
$cut_post = WPCPM_Mentor_Records::find_by_key( 'recFILL0000000001' );
$cut_rows['mentors']['recFILL0000000001']['fields']['Full Name'] = 'Mentor Cedar';
list( $cut_plan ) = planned( $cut_rows, $sealer, $fp_extra );
$cut_before = count( WPCPM_Institution_Audit::entries_for_mentor_rec( 'recFILL0000000001', 0 ) );
$GLOBALS['after_meta_update'] = static function ( $id, $key ) {
	if ( WPCPM_Institution_Audit::META_MENTOR_REC === $key ) {
		throw new RuntimeException( 'The request stopped.' );
	}
};
$cut_stopped = false;
try {
	WPCPM_People_Fill::apply( $cut_plan );
} catch ( RuntimeException $e ) {
	$cut_stopped = true;
}
unset( $GLOBALS['after_meta_update'] );
// Since eraser fix 7b the history passes over a row with no kind or no data; the erasure's lookup (`$every`) lists it.
$cut_every = static function () {
	return WPCPM_Institution_Audit::entries_for_mentor_rec( 'recFILL0000000001', 0, true );
};
$cut_listed = static function () {
	return WPCPM_Institution_Audit::entries_for_mentor_rec( 'recFILL0000000001', 0 );
};
$cut_left = array_slice( $cut_every(), 0, count( $cut_every() ) - $cut_before );
ck( 'stopped right after the history key: one row left, holding no kind, no words and no data, found by its key by the erasure\'s lookup and passed over by the history, and the record not stamped', array( $cut_stopped, array_map( static function ( $e ) { return array( $e['kind'], $e['message'], $e['data'] ); }, $cut_left ), count( $cut_listed() ) - $cut_before, get_post_meta( $cut_post, WPCPM_Mentor_Records::META_SOURCE, true ) ), array( true, array( array( '', '', array() ) ), 0, '' ) );
$cut_retried = WPCPM_People_Fill::apply( $cut_plan );
$cut_new     = array_slice( $cut_every(), 0, count( $cut_every() ) - $cut_before );
ck( 'and the retry finishes the record with one whole row beside the cut one, listing the name the stopped fill changed; the history lists the whole row alone', array( $cut_retried['mentors_written'], get_post_meta( $cut_post, WPCPM_Mentor_Records::META_SOURCE, true )['hash'] ?? null, array_map( static function ( $e ) { return array( $e['kind'], $e['data']['fields'] ?? null ); }, $cut_new ), array_map( static function ( $e ) { return array( $e['kind'], $e['data']['fields'] ?? null ); }, array_slice( $cut_listed(), 0, count( $cut_listed() ) - $cut_before ) ) ), array( 1, $cut_plan['mentors']['recFILL0000000001']['hash'], array( array( 'mentor_rec_changed', array( 'name' ) ), array( '', null ) ), array( array( 'mentor_rec_changed', array( 'name' ) ) ) ) );

// Eraser fix 7b (the review's finding 2): a new mentor record whose first history row was cut right after its key is
// recorded as made on the retry, as one whose fill stopped before the row is: the cut row is no history.
$made_after = array();
foreach ( array( 'after the key', 'before the row' ) as $made_case ) {
	fresh_site();
	$made_rows = array( 'mentors' => array( 'recFILL0000000001' => array( 'id' => 'recFILL0000000001', 'fields' => array( 'Full Name' => 'Mentor Rowan', 'Email' => 'rowan@example.org', 'Status' => 'Active' ) ) ) );
	list( $made_plan ) = planned( $made_rows, $sealer, $fp_extra );
	if ( 'after the key' === $made_case ) {
		$GLOBALS['after_meta_update'] = static function ( $id, $key ) {
			if ( WPCPM_Institution_Audit::META_MENTOR_REC === $key ) {
				throw new RuntimeException( 'The request stopped.' );
			}
		};
	} else {
		$GLOBALS['on_audit_insert'] = static function () {
			throw new RuntimeException( 'The request stopped.' );
		};
	}
	try {
		WPCPM_People_Fill::apply( $made_plan );
	} catch ( RuntimeException $e ) {
		unset( $e );
	}
	unset( $GLOBALS['after_meta_update'], $GLOBALS['on_audit_insert'] );
	$made_retry               = WPCPM_People_Fill::apply( $made_plan );
	$made_after[ $made_case ] = array(
		$made_retry['mentors_written'],
		array_map( static function ( $e ) { return array( $e['kind'], $e['data']['fields'] ?? null ); }, WPCPM_Institution_Audit::entries_for_mentor_rec( 'recFILL0000000001', 0 ) ),
		count( WPCPM_Institution_Audit::entries_for_mentor_rec( 'recFILL0000000001', 0, true ) ),
	);
}
ck( 'a new mentor record whose first history row was cut right after its key: the retry writes the made row, every field listed, as for one stopped before the row; the cut row is left, found by the erasure\'s lookup alone',
	array( $made_after['after the key'][0], $made_after['after the key'][1], $made_after['after the key'][1] === $made_after['before the row'][1], $made_after['after the key'][2], $made_after['before the row'][2] ),
	array( 1, $made_after['before the row'][1], true, 2, 1 ) );
ck( 'and that made row is one row of the changing kind, listing more fields than the name',
	array( count( $made_after['before the row'][1] ), $made_after['before the row'][1][0][0] ?? null, count( (array) ( $made_after['before the row'][1][0][1] ?? array() ) ) > 1 ),
	array( 1, 'mentor_rec_changed', true ) );

echo "\n=== A retried mentor fill names what the stopped fill changed ===\n";

$kept_key   = WPCPM_Mentor_Records::META_BEFORE;
$kept_stops = static function ( $stop_at ) {
	$stop_fill = static function () { throw new RuntimeException( 'The request stopped.' ); };
	if ( 'before history' === $stop_at ) {
		$GLOBALS['on_audit_insert'] = $stop_fill;
	} else {
		// After the history row's last write: since eraser fix 7 its words, written after the key that lists it.
		$GLOBALS['after_post_update'] = static function ( $id ) use ( $stop_fill ) {
			if ( '' !== (string) get_post_meta( $id, WPCPM_Institution_Audit::META_MENTOR_REC, true ) ) {
				$stop_fill();
			}
		};
	}
};
$kept_apply = static function ( array $plan ) {
	try {
		WPCPM_People_Fill::apply( $plan );
	} catch ( RuntimeException $e ) {
		$GLOBALS['kept_stopped'] = true;
	}
	unset( $GLOBALS['after_meta_update'], $GLOBALS['after_post_update'], $GLOBALS['on_audit_insert'] );
};

foreach ( array( 'before history', 'after history' ) as $stop_at ) {
	fresh_site();
	$kept_rows = array( 'mentors' => array( rid( 'F', 2 ) => array( 'id' => rid( 'F', 2 ), 'fields' => array( 'Full Name' => 'Mentor Willow', 'Email' => 'willow@example.org', 'Status' => 'Active' ) ) ) );
	list( $kept_first ) = planned( $kept_rows, $sealer, $fp_extra );
	WPCPM_People_Fill::apply( $kept_first );
	$kept_post = WPCPM_Mentor_Records::find_by_key( rid( 'F', 2 ) );
	$kept_rows['mentors'][ rid( 'F', 2 ) ]['fields']['Full Name'] = 'Mentor Cedar';
	list( $kept_plan ) = planned( $kept_rows, $sealer, $fp_extra );
	$kept_before = count( WPCPM_Institution_Audit::entries_for_mentor_rec( rid( 'F', 2 ), 0 ) );
	$kept_stops( $stop_at );
	$GLOBALS['kept_stopped'] = false;
	$kept_apply( $kept_plan );
	$kept_left = get_post_meta( $kept_post, $kept_key, true );
	ck( $stop_at . ': the stopped fill leaves the record as it was, kept on its post', array( $GLOBALS['kept_stopped'], $kept_left['meta']['_wpcpm_mrec_name'] ?? null ), array( true, array( 'Mentor Willow' ) ) );
	WPCPM_People_Fill::apply( $kept_plan );
	$kept_entries = array_slice( WPCPM_Institution_Audit::entries_for_mentor_rec( rid( 'F', 2 ), 0 ), 0, count( WPCPM_Institution_Audit::entries_for_mentor_rec( rid( 'F', 2 ), 0 ) ) - $kept_before );
	ck( $stop_at . ': the one new history row lists the name the stopped fill changed', array( count( $kept_entries ), $kept_entries[0]['data']['fields'] ?? null ), array( 1, array( 'name' ) ) );
	ck( $stop_at . ': after the finished retry no kept copy is left, and no reader shows one', array( get_post_meta( $kept_post, $kept_key, true ), array_key_exists( $kept_key, WPCPM_Mentor_Records::get( $kept_post ) ), in_array( $kept_key, WPCPM_Mentor_Records::FIELDS, true ) ), array( '', false, false ) );
}

// An older kept copy stays when the retry itself is cut short again, and the row still names the first fill's change.
fresh_site();
$kept_rows = array( 'mentors' => array( rid( 'F', 3 ) => array( 'id' => rid( 'F', 3 ), 'fields' => array( 'Full Name' => 'Mentor Willow', 'Email' => 'willow.three@example.org', 'Status' => 'Active' ) ) ) );
list( $kept_first ) = planned( $kept_rows, $sealer, $fp_extra );
WPCPM_People_Fill::apply( $kept_first );
$kept_post = WPCPM_Mentor_Records::find_by_key( rid( 'F', 3 ) );
$kept_rows['mentors'][ rid( 'F', 3 ) ]['fields']['Full Name'] = 'Mentor Cedar';
list( $kept_plan ) = planned( $kept_rows, $sealer, $fp_extra );
$kept_stops( 'before history' );
$kept_apply( $kept_plan );
$kept_stops( 'before history' );
$kept_apply( $kept_plan );
ck( 'a retry cut short again keeps the older copy: the state before the first change', get_post_meta( $kept_post, $kept_key, true )['meta']['_wpcpm_mrec_name'] ?? null, array( 'Mentor Willow' ) );
$kept_before = count( WPCPM_Institution_Audit::entries_for_mentor_rec( rid( 'F', 3 ), 0 ) );
WPCPM_People_Fill::apply( $kept_plan );
ck( 'and the row of the retry that finishes names the name', array( count( WPCPM_Institution_Audit::entries_for_mentor_rec( rid( 'F', 3 ), 0 ) ) - $kept_before, WPCPM_Institution_Audit::entries_for_mentor_rec( rid( 'F', 3 ), 1 )[0]['data']['fields'] ?? null ), array( 1, array( 'name' ) ) );

// A retry whose history row the log refuses puts the record back to the kept copy, and the copy goes.
fresh_site();
$kept_rows = array( 'mentors' => array( rid( 'F', 4 ) => array( 'id' => rid( 'F', 4 ), 'fields' => array( 'Full Name' => 'Mentor Willow', 'Email' => 'willow.four@example.org', 'Status' => 'Active' ) ) ) );
list( $kept_first ) = planned( $kept_rows, $sealer, $fp_extra );
WPCPM_People_Fill::apply( $kept_first );
$kept_post = WPCPM_Mentor_Records::find_by_key( rid( 'F', 4 ) );
$kept_rows['mentors'][ rid( 'F', 4 ) ]['fields']['Full Name'] = 'Mentor Cedar';
list( $kept_plan ) = planned( $kept_rows, $sealer, $fp_extra );
$kept_stops( 'before history' );
$kept_apply( $kept_plan );
$GLOBALS['insert_fails_type'] = WPCPM_Institution_Audit::POST_TYPE;
$kept_refused                 = WPCPM_People_Fill::apply( $kept_plan );
$GLOBALS['insert_fails_type'] = '';
ck( 'a refused history row on the retry puts the record back to the kept copy and deletes it', array( $kept_refused['refused'], get_post_meta( $kept_post, WPCPM_Mentor_Records::META_NAME, true ), get_post_meta( $kept_post, $kept_key, true ), is_array( get_post_meta( $kept_post, WPCPM_Mentor_Records::META_SOURCE, true ) ) ), array( array( rid( 'F', 4 ) => 'wpcpm_mrec_write' ), 'Mentor Willow', '', true ) );

// A new record whose fill stopped before its first history row is recorded as made, every field listed.
fresh_site();
$made_rows = array( 'mentors' => array( rid( 'F', 5 ) => array( 'id' => rid( 'F', 5 ), 'fields' => array( 'Full Name' => 'Mentor Willow', 'Email' => 'willow.five@example.org', 'Status' => 'Active' ) ) ) );
list( $made_plan ) = planned( $made_rows, $sealer, $fp_extra );
$kept_stops( 'before history' );
$kept_apply( $made_plan );
$made_post = WPCPM_Mentor_Records::find_by_key( rid( 'F', 5 ) );
ck( 'a new record stopped before its first row: made, no history row, no completion stamp, no kept copy', array( $made_post > 0, count( WPCPM_Institution_Audit::entries_for_mentor_rec( rid( 'F', 5 ), 0 ) ), get_post_meta( $made_post, WPCPM_Mentor_Records::META_SOURCE, true ), get_post_meta( $made_post, $kept_key, true ) ), array( true, 0, '', '' ) );
WPCPM_People_Fill::apply( $made_plan );
$made_fields = WPCPM_Institution_Audit::entries_for_mentor_rec( rid( 'F', 5 ), 1 )[0]['data']['fields'] ?? null;
fresh_site();
list( $made_plan ) = planned( $made_rows, $sealer, $fp_extra );
WPCPM_People_Fill::apply( $made_plan );
$new_fields = WPCPM_Institution_Audit::entries_for_mentor_rec( rid( 'F', 5 ), 1 )[0]['data']['fields'] ?? null;
ck( 'its retry\'s row lists every field, as the row of a new record does', array( $made_fields === $new_fields, in_array( 'name', (array) $made_fields, true ), in_array( 'email', (array) $made_fields, true ), count( (array) $made_fields ) > 2 ), array( true, true, true, true ) );

echo "\n=== A kept copy never outlives the fill that made it ===\n";

$copy_rows = static function ( $n, $name, $email ) {
	return array( 'mentors' => array( rid( 'F', $n ) => array( 'id' => rid( 'F', $n ), 'fields' => array( 'Full Name' => $name, 'Email' => $email, 'Status' => 'Active' ) ) ) );
};
$copy_plan  = static function ( array $rows ) use ( $sealer, $fp_extra ) {
	return planned( $rows, $sealer, $fp_extra )[0];
};
$copy_run   = static function ( array $plan ) {
	$stopped = false;
	$answer  = null;
	try {
		$answer = WPCPM_People_Fill::apply( $plan );
	} catch ( RuntimeException $e ) {
		$stopped = true;
	}
	unset( $GLOBALS['after_meta_update'], $GLOBALS['on_audit_insert'] );
	$GLOBALS['meta_fails_key']    = '';
	$GLOBALS['insert_fails_type'] = '';
	WPCPM_Lock::$held             = array();
	return array( $stopped, $answer );
};
$copy_kept  = static function ( $post ) {
	return get_post_meta( $post, WPCPM_Mentor_Records::META_BEFORE, true );
};
$copy_rows_of = static function ( $key ) {
	return array_map( static function ( $e ) { return $e['data']['fields'] ?? null; }, array_reverse( WPCPM_Institution_Audit::entries_for_mentor_rec( $key, 0 ) ) );
};

// A run stopped right after the completion stamp leaves a finished record with no kept copy, and the next fill writes nothing.
fresh_site();
$copy_run( $copy_plan( $copy_rows( 61, 'Mentor Willow', 'willow61@example.org' ) ) );
$copy_post = WPCPM_Mentor_Records::find_by_key( rid( 'F', 61 ) );
$copy_next = $copy_plan( $copy_rows( 61, 'Mentor Cedar', 'willow61@example.org' ) );
$GLOBALS['after_meta_update'] = static function ( $id, $key ) {
	if ( WPCPM_Mentor_Records::META_SOURCE === $key ) {
		throw new RuntimeException( 'The request stopped.' );
	}
};
list( $copy_stopped ) = $copy_run( $copy_next );
ck( 'a fill stopped right after its stamp: stamped, the new name, two history rows, no kept copy', array( $copy_stopped, is_array( get_post_meta( $copy_post, WPCPM_Mentor_Records::META_SOURCE, true ) ), get_post_meta( $copy_post, WPCPM_Mentor_Records::META_NAME, true ), count( WPCPM_Institution_Audit::entries_for_mentor_rec( rid( 'F', 61 ), 0 ) ), $copy_kept( $copy_post ) ), array( true, true, 'Mentor Cedar', 2, '' ) );
$copy_writes = count( $GLOBALS['writes'] );
list( , $copy_answer ) = $copy_run( $copy_next );
ck( 'and the next fill writes nothing and leaves no kept copy', array( $copy_answer['unchanged'], $copy_answer['mentors_written'], count( $GLOBALS['writes'] ) - $copy_writes, $copy_kept( $copy_post ) ), array( 1, 0, 0, '' ) );

// A kept copy seeded by hand on a stamped record is not read: a change of the address alone names the address alone.
fresh_site();
$copy_run( $copy_plan( $copy_rows( 62, 'Mentor Willow', 'willow62@example.org' ) ) );
$copy_post = WPCPM_Mentor_Records::find_by_key( rid( 'F', 62 ) );
$copy_held = array( 'author' => 0, 'meta' => array() );
foreach ( WPCPM_Mentor_Records::FIELDS as $copy_meta_key ) {
	$copy_held['meta'][ $copy_meta_key ] = (array) get_post_meta( $copy_post, $copy_meta_key, false );
}
$copy_held['meta'][ WPCPM_Mentor_Records::META_NAME ] = array( 'Mentor Alder' );
update_post_meta( $copy_post, WPCPM_Mentor_Records::META_BEFORE, $copy_held );
$copy_run( $copy_plan( $copy_rows( 62, 'Mentor Willow', 'moved62@example.org' ) ) );
$copy_all = $copy_rows_of( rid( 'F', 62 ) );
ck( 'a stale copy on a stamped record: a change of the address alone names the address alone, and no copy is left', array( end( $copy_all ), $copy_kept( $copy_post ) ), array( array( 'email' ), '' ) );

// An account another record holds is refused and leaves no kept copy.
fresh_site();
account( 940, 'shared60@example.org', array( 'wpcpm_mentor' ) );
$copy_two = array( 'mentors' => array() );
$copy_two['mentors'][ rid( 'F', 64 ) ] = $copy_rows( 64, 'Mentor Holder', 'shared60@example.org' )['mentors'][ rid( 'F', 64 ) ];
$copy_two['mentors'][ rid( 'F', 63 ) ] = $copy_rows( 63, 'Mentor Taker', 'taker63@example.org' )['mentors'][ rid( 'F', 63 ) ];
$copy_run( $copy_plan( $copy_two ) );
$copy_two['mentors'][ rid( 'F', 64 ) ]['fields']['Email'] = 'moved64@example.org';
$copy_two['mentors'][ rid( 'F', 63 ) ]['fields']['Email'] = 'shared60@example.org';
list( , $copy_answer ) = $copy_run( $copy_plan( $copy_two ) );
$copy_post = WPCPM_Mentor_Records::find_by_key( rid( 'F', 63 ) );
ck( 'a record refused for an account another record holds: refused twice, no kept copy', array( $copy_answer['refused'][ rid( 'F', 63 ) ] ?? null, $copy_kept( $copy_post ) ), array( 'wpcpm_mrec_twice', '' ) );
unset( $GLOBALS['users'][940], $GLOBALS['umeta'][940] );

// A kept copy short of one field is read without a notice, and a refused retry puts the record back whole.
foreach ( array( 'retry', 'refused retry' ) as $copy_how ) {
	fresh_site();
	$copy_run( $copy_plan( $copy_rows( 65, 'Mentor Willow', 'willow65@example.org' ) ) );
	$copy_post  = WPCPM_Mentor_Records::find_by_key( rid( 'F', 65 ) );
	$copy_stamp = get_post_meta( $copy_post, WPCPM_Mentor_Records::META_SOURCE, true );
	$copy_next  = $copy_plan( $copy_rows( 65, 'Mentor Cedar', 'willow65@example.org' ) );
	$GLOBALS['on_audit_insert'] = static function () { throw new RuntimeException( 'The request stopped.' ); };
	$copy_run( $copy_next );
	$copy_short = $copy_kept( $copy_post );
	unset( $copy_short['meta'][ WPCPM_Mentor_Records::META_HELP_DESK ] );
	update_post_meta( $copy_post, WPCPM_Mentor_Records::META_BEFORE, $copy_short );
	$GLOBALS['insert_fails_type'] = 'refused retry' === $copy_how ? WPCPM_Institution_Audit::POST_TYPE : '';
	$copy_notices = array();
	set_error_handler( static function ( $no, $text ) use ( &$copy_notices ) { $copy_notices[] = $text; return true; } );
	list( , $copy_answer ) = $copy_run( $copy_next );
	restore_error_handler();
	ck( 'a copy short of a field, ' . $copy_how . ': no notice raised', $copy_notices, array() );
	if ( 'refused retry' === $copy_how ) {
		ck( 'a copy short of a field, refused retry: put back whole, the old stamp back, the copy gone', array( $copy_answer['refused'], get_post_meta( $copy_post, WPCPM_Mentor_Records::META_NAME, true ), get_post_meta( $copy_post, WPCPM_Mentor_Records::META_SOURCE, true ), $copy_kept( $copy_post ) ), array( array( rid( 'F', 65 ) => 'wpcpm_mrec_write' ), 'Mentor Willow', $copy_stamp, '' ) );
	} else {
		$copy_all = $copy_rows_of( rid( 'F', 65 ) );
		ck( 'a copy short of a field, retry: finished with one row naming the name, no copy left', array( $copy_answer['mentors_written'], in_array( 'name', (array) end( $copy_all ), true ), count( $copy_all ), $copy_kept( $copy_post ) ), array( 1, true, 2, '' ) );
	}
}

echo "\n=== The site keeps the record: the fill refuses (People R2) ===\n";

// The reader and the switch's stamp, loaded here and not before: every check above ran without them.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-switch.php';

a17b_world();
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_on_site'] = true;
$site_runs_before = $GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ] ?? null;
$site_opts_before = $GLOBALS['opts'];
WPCPM_Lock::$takes = array();
$site_line         = "The site keeps the students' and mentors' record since the switch. Nothing was read.";
$site_fill         = a17b_run();
$site_remove       = a17b_run( array( 'remove' => rid( 'R', 7701 ), 'yes' => true, 'actor' => 0 ), null );
ck( 'in site mode run() with a client answers wpcpm_fill_site_mode with the site\'s sentence, asks the client nothing, takes no lock and writes nothing',
	array( $site_fill instanceof WP_Error ? array( $site_fill->get_error_code(), $site_fill->get_error_message() ) : $site_fill, $GLOBALS['a16_at']->requests, WPCPM_Lock::$takes, $GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ] ?? null, $GLOBALS['opts'] === $site_opts_before ),
	array( array( 'wpcpm_fill_site_mode', $site_line ), array(), array(), $site_runs_before, true ) );
ck( 'in site mode a removal answers the same, and removes nothing',
	array( $site_remove instanceof WP_Error ? array( $site_remove->get_error_code(), $site_remove->get_error_message() ) : $site_remove, WPCPM_Lock::$takes, $GLOBALS['opts'] === $site_opts_before ),
	array( array( 'wpcpm_fill_site_mode', $site_line ), array(), true ) );
// With the seventh step stamped and the UTC form's class not loaded, the sentence says the switch in place of a time:
// the UTC form is written in one place only.
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = array( 7 => array( 'at' => 1798423500, 'by' => 3, 'facts' => array() ) );
$site_stamped = a17b_run();
ck( 'in site mode with the step stamped and the UTC form\'s class not loaded, the sentence says the switch in place of a time',
	array( class_exists( 'WPCPM_People_Move_Card', false ), $site_stamped instanceof WP_Error ? $site_stamped->get_error_message() : $site_stamped ),
	array( false, $site_line ) );
unset( $GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] );
unset( $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_on_site'] );

echo "\n=== The fill with no compare option writes what it wrote before (People R2) ===\n";

/** Start a recording of every write: posts, meta and the lock's takes and releases, options, and the accounts. */
function cmp_record_start() {
	$GLOBALS['recording'] = array();
	$GLOBALS['opt_log']   = array();
	$GLOBALS['writes']    = array();
	$GLOBALS['cmp_umeta'] = $GLOBALS['umeta'];
	WPCPM_Lock::$takes    = array();
	WPCPM_Lock::$extends  = array();
	WPCPM_Lock::$ttls     = array();
}

/** End the recording: what was written, in order, and whether any account's meta changed. */
function cmp_record_stop() {
	$recorded = array(
		'recording' => $GLOBALS['recording'],
		'options'   => (array) $GLOBALS['opt_log'],
		'writes'    => $GLOBALS['writes'],
		'umeta'     => $GLOBALS['umeta'] === $GLOBALS['cmp_umeta'],
	);
	unset( $GLOBALS['recording'] );
	return $recorded;
}

// One whole fill of both groups, recorded: every post and meta write with its values, each lock taken and let go,
// each option written, the lines printed, the requests made and the lock's lifetimes. Its digest was taken on the
// code as it stood before run() learned to compare, so a fill with no compare option is pinned to make the same writes
// in the same order. It was taken again when each mentor's completion stamp moved after its history row: the recording
// differs from the one before only in that stamp's place and in the row's `fill_hash`. And again when the record gained
// the hours a mentor gave (1.123.164), and how many students they can take (1.123.183): it differs in `fill_hash` alone.
a17b_world();
cmp_record_start();
$off_one                  = a17b_run();
$off_recorded             = cmp_record_stop();
$off_recorded['lines']    = preg_replace( '/^Time taken: \d+ seconds?$/', 'Time taken: N seconds', (array) a17b_of( $off_one, 'lines' ) );
$off_recorded['reads']    = a16_reads( $GLOBALS['a16_at'] );
$off_recorded['ttls']     = WPCPM_Lock::$ttls;
$off_recorded['extends']  = WPCPM_Lock::$extends;
$off_recorded['handed']   = count( WPCPM_People_Parity::$handed );
$off_recorded['complete'] = a17b_of( $off_one, 'complete' );
// The file list's own lock, taken, moved on and let go around each write of the list, is the one line the old recording
// lacks: the recording is compared without it, and the lock is pinned apart.
$without_files_lock = static function ( $value ) use ( &$without_files_lock ) {
	if ( ! is_array( $value ) ) {
		return $value;
	}

	$kept = array();

	foreach ( $value as $key => $item ) {
		if ( WPCPM_People_Files::LOCK === $key || WPCPM_People_Files::LOCK === $item || ( is_array( $item ) && ( ( isset( $item[1] ) && WPCPM_People_Files::LOCK === $item[1] ) || ( isset( $item[0] ) && WPCPM_People_Files::LOCK === $item[0] ) ) ) ) {
			continue;
		}

		$kept[ $key ] = $without_files_lock( $item );
	}

	return array() !== $value && array_keys( $value ) === range( 0, count( $value ) - 1 ) ? array_values( $kept ) : $kept;
};
ck( 'a whole fill with no compare option makes the writes, reads and lines it made before the comparing fill was added, in the same order, bar the file list\'s own lock',
	hash( 'sha256', (string) json_encode( $without_files_lock( array_merge( $off_recorded, array( 'recording' => fix7_rows_as_before( $off_recorded['recording'] ), 'writes' => fix7_rows_as_before( $off_recorded['writes'] ) ) ) ) ) ),
	'ffb6e4e61be89fe6cd73a2b5815019a184665b542ddd34dc04b9085bb5a99368' );
ck( 'and the file list\'s lock is taken and let go in that recording, once each',
	array(
		count( array_filter( $off_recorded['recording'], static function ( $e ) { return is_array( $e ) && 'take' === $e[0] && WPCPM_People_Files::LOCK === $e[1]; } ) ),
		count( array_filter( $off_recorded['recording'], static function ( $e ) { return is_array( $e ) && 'release' === $e[0] && WPCPM_People_Files::LOCK === $e[1]; } ) ),
	),
	array( 1, 1 ) );
ck( 'and that recording is of a fill that wrote: posts, meta, the run row, the list view and the files\' list',
	array( $off_recorded['complete'], count( $off_recorded['recording'] ) > 20, in_array( array( 'update', WPCPM_People_Fill::OPT_RUNS ), $off_recorded['options'], true ), in_array( array( 'update', WPCPM_People_Views::OPT_LIST ), $off_recorded['options'], true ), in_array( array( 'update', WPCPM_People_Files::OPT ), $off_recorded['options'], true ) ),
	array( true, true, true, true, true ) );

echo "\n=== The comparing fill: it reads and plans as a fill does, and writes nothing (People R2) ===\n";

/** One comparing run with the suite's client; what it answered. */
function cmp_run( array $extra = array() ) {
	return a17b_run( array_merge( array( 'compare' => true ), $extra ) );
}

/** The counts of a compare, or what it was when it is not one. */
function cmp_counts( $answer ) {
	return is_array( $answer ) ? array( $answer['complete'] ?? null, $answer['changed'] ?? null, $answer['new'] ?? null, $answer['gone'] ?? null, $answer['keys'] ?? null ) : a17b_of( $answer, 'complete' );
}

// A whole fill first, so the record holds what Airtable holds and the files' list every attachment it names; then the
// syncs' staging planted, so a touch of it would show.
a17b_world();
a17b_run();
$cmp_staged   = $a17b_plant();
$cmp_runs     = WPCPM_People_Fill::runs();
$cmp_record   = record_state();
$cmp_opts     = $GLOBALS['opts'];
$cmp_reads_at = count( $GLOBALS['a16_at']->requests );
WPCPM_People_Parity::$handed = array();
cmp_record_start();
$cmp_same     = cmp_run();
$cmp_recorded = cmp_record_stop();
ck( 'rows equal to the stored record: complete, nothing changed, nothing new, nothing gone, no keys', cmp_counts( $cmp_same ), array( true, 0, 0, 0, array() ) );
ck( 'the answer holds complete, changed, new, gone, keys and seconds, and nothing else; seconds a whole number',
	array( is_array( $cmp_same ) ? array_keys( $cmp_same ) : $cmp_same, is_int( $cmp_same['seconds'] ?? null ) && $cmp_same['seconds'] >= 0 ),
	array( array( 'complete', 'changed', 'new', 'gone', 'keys', 'seconds' ), true ) );
ck( 'the recording of its writes holds the fill\'s lock, taken and let go, and nothing else: no post, no meta, no option, no account',
	array( $cmp_recorded['recording'], $cmp_recorded['options'], $cmp_recorded['writes'], $cmp_recorded['umeta'] ),
	array( array( array( 'take', 'wpcpm_people_fill', true ), array( 'release', 'wpcpm_people_fill' ) ), array(), array(), true ) );
ck( 'no run row, no report of differences, no files listed, no list view or code columns stored: every option, the staging among them, and the record as they were',
	array( WPCPM_People_Fill::runs() === $cmp_runs, WPCPM_People_Parity::$handed, ( $GLOBALS['opts'][ WPCPM_People_Files::OPT ] ?? null ) === ( $cmp_opts[ WPCPM_People_Files::OPT ] ?? 'none' ), $GLOBALS['opts'] === $cmp_opts, array_intersect_key( $GLOBALS['opts'], array_flip( stage_names() ) ) === $cmp_staged, record_state() == $cmp_record, WPCPM_Lock::$held ),
	array( true, array(), true, true, true, true, array() ) );
ck( 'it reads what a fill reads: every page of the four tables, the linked names once each, the schema once, and nothing but reads',
	array( array_map( static function ( $r ) { return $r[0] . ' ' . $r[1]; }, array_slice( a16_reads( $GLOBALS['a16_at'] ), -9 ) ), count( $GLOBALS['a16_at']->requests ) - $cmp_reads_at, array_values( array_diff( array_unique( array_column( $GLOBALS['a16_at']->requests, 0 ) ), array( 'fetch_page' ) ) ) ),
	array( array( 'tblA16STUDENTS01 ', 'tblA16STUDENTS01 off2', 'tblA16REPORTS001 ', 'tblA16REPORTS001 off2', 'tblA16FEEDBACK01 ', 'tblA16MENTORS001 ', 'tblA16MENTORS001 off2', 'tblA16LANGUAGES1 ', 'tblA17COUNTRIES1 ' ), 9, array() ) );
ck( 'its lock is the fill\'s, taken for the fill\'s two minutes and extended as a fill\'s, never for the closing ten',
	array( array_values( array_filter( WPCPM_Lock::$take_ttls, static function ( $t ) { return 'wpcpm_people_fill' === $t[0]; } ) )[ count( array_filter( WPCPM_Lock::$take_ttls, static function ( $t ) { return 'wpcpm_people_fill' === $t[0]; } ) ) - 1 ] ?? null, array_values( array_unique( array_column( WPCPM_Lock::$ttls, 1 ) ) ) ),
	array( array( 'wpcpm_people_fill', 120 ), array( 120 ) ) );

// One cell changed in Airtable, then a mentor's, then a new Students row.
$GLOBALS['a16_tables']['tblA16REPORTS001'][0]['fields']['Hours'] = 40;
$cmp_one = cmp_run();
ck( 'one cell of a Students Reports row changed: changed 1, its unit\'s key in keys', cmp_counts( $cmp_one ), array( true, 1, 0, 0, array( rid( 'R', 7701 ) ) ) );
$GLOBALS['a16_tables']['tblA16MENTORS001'][0]['fields']["Anything else you\xE2\x80\x99d like us to know?"] = 'Glad to help again.';
$cmp_two = cmp_run();
ck( 'and a mentor\'s cell: changed 2, the keys in key order', cmp_counts( $cmp_two ), array( true, 2, 0, 0, array( rid( 'M', 8801 ), rid( 'R', 7701 ) ) ) );
$GLOBALS['a16_tables']['tblA16STUDENTS01'][] = srow( 7704, array( 'Email' => 'tick.four@example.org', 'Status' => 'Developer Track', 'Full Name' => 'Student D' ) );
$cmp_new     = cmp_run();
$cmp_new_key = is_array( $cmp_new ) ? (string) ( $cmp_new['keys'][2] ?? '' ) : '';
ck( 'and a new Students row: new 1, its key after the changed ones', array( cmp_counts( $cmp_new ), 1 === preg_match( '/^rec[A-Z0-9]{14}$/', $cmp_new_key ), in_array( $cmp_new_key, array( rid( 'S', 7704 ), rid( 'R', 7704 ) ), true ) ), array( array( true, 2, 1, 0, array( rid( 'M', 8801 ), rid( 'R', 7701 ), $cmp_new_key ) ), true, true ) );
ck( 'and still nothing written: the record, the runs and every option as they were', array( record_state() == $cmp_record, WPCPM_People_Fill::runs() === $cmp_runs, $GLOBALS['opts'] === $cmp_opts ), array( true, true, true ) );

// The stored author is not the planned account: changed, though the hash is the same.
a17b_world();
a17b_run();
$cmp_post                                 = WPCPM_Enrollments::find_by_key( rid( 'R', 7702 ) );
$GLOBALS['posts'][ $cmp_post ]['author'] = 4242;
ck( 'a unit whose stored author is not the planned account counts changed', cmp_counts( cmp_run() ), array( true, 1, 0, 0, array( rid( 'R', 7702 ) ) ) );

// A file stored since the fill wrote the unit: the files' digest differs, so the unit counts changed.
a17b_world();
a17b_run();
$cmp_files = $GLOBALS['opts'][ WPCPM_People_Files::OPT ] ?? array();
$cmp_files['attA16FILE0000001']['stored'] = array( 'airtable' => 'attA16FILE0000001', 'attachment' => 91, 'name' => 'style.png' );
$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = $cmp_files;
ck( 'a file stored since the unit was written counts changed: the files\' digest is compared too', cmp_counts( cmp_run() ), array( true, 1, 0, 0, array( rid( 'R', 7703 ) ) ) );

// A screenshot added in Airtable since the last fill: not in the hash, not stored, not listed; the compare sees it by
// its attachment, which the files' list does not hold, and lists nothing itself. A real fill then lists it.
a17b_world();
a17b_run();
$GLOBALS['a16_tables']['tblA16REPORTS001'][0]['fields']['Practical: Style Book - Screenshot'] = array( array( 'id' => 'attA16FILE0000002', 'url' => 'https://v5.airtableusercontent.com/file/a16b', 'filename' => 'added.png', 'type' => 'image/png', 'size' => 10 ) );
$cmp_files_opt = $GLOBALS['opts'][ WPCPM_People_Files::OPT ] ?? null;
$cmp_added     = cmp_run();
ck( 'an attachment added to a Students Reports cell since the last fill counts changed, and the compare lists nothing',
	array( cmp_counts( $cmp_added ), ( $GLOBALS['opts'][ WPCPM_People_Files::OPT ] ?? null ) === $cmp_files_opt ),
	array( array( true, 1, 0, 0, array( rid( 'R', 7701 ) ) ), true ) );
a17b_run();
ck( 'and a real fill on the same rows then lists it', array_key_exists( 'attA16FILE0000002', (array) ( $GLOBALS['opts'][ WPCPM_People_Files::OPT ] ?? array() ) ), true );

// A unit the fill would refuse (two live posts) is the report's blocking row, not a change: it is in no count.
a17b_world();
WPCPM_Enrollments::insert( array( 'key' => rid( 'R', 7702 ), 'user_id' => 0, 'state' => 'graduated', 'email' => 'tick.two@example.org', 'airtable' => array( 'reports' => rid( 'R', 7702 ) ) ) );
WPCPM_Enrollments::insert( array( 'key' => rid( 'S', 7702 ), 'user_id' => 0, 'state' => 'enrolled', 'email' => 'second.post@example.org', 'airtable' => array( 'students' => rid( 'S', 7702 ) ) ) );
ck( 'a unit with two live posts, which the fill refuses: counted neither changed nor new; the units no post holds (two enrollments, three mentors) are new',
	cmp_counts( cmp_run() ),
	array( true, 0, 5, 0, array( rid( 'M', 8801 ), rid( 'M', 8802 ), rid( 'M', 8804 ), rid( 'R', 7701 ), rid( 'R', 7703 ) ) ) );

// A row gone from Airtable.
a17b_world();
a17b_run();
$GLOBALS['a16_tables']['tblA16STUDENTS01'] = array_slice( $GLOBALS['a16_tables']['tblA16STUDENTS01'], 0, 2 );
$GLOBALS['a16_tables']['tblA16REPORTS001'] = array_slice( $GLOBALS['a16_tables']['tblA16REPORTS001'], 0, 2 );
ck( 'a row gone from Airtable: gone 1, nothing changed or new', cmp_counts( cmp_run() ), array( true, 0, 0, 1, array() ) );

// A short read: incomplete, the rest zero, nothing written.
a17b_world();
a17b_run();
$cmp_opts = $GLOBALS['opts'];
$GLOBALS['a16_fail']['tblA16REPORTS001@off2'] = array( new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 403): no access', array( 'status' => 403 ) ) );
$GLOBALS['a16_tables']['tblA16REPORTS001'][0]['fields']['Hours'] = 40;
$cmp_short = cmp_run();
ck( 'a short read answers complete false and the rest zero, and writes nothing',
	array( $cmp_short, $GLOBALS['opts'] === $cmp_opts, WPCPM_Lock::$held ),
	array( array( 'complete' => false, 'changed' => 0, 'new' => 0, 'gone' => 0, 'keys' => array(), 'seconds' => 0 ), true, array() ) );

// The real sealer seals a code to another value each time; the hash is of the plain code, so nothing moved.
a17b_world();
a17b_run();
$GLOBALS['seal_random'] = true;
$cmp_salted             = array( cmp_counts( cmp_run() ), cmp_counts( cmp_run() ) );
unset( $GLOBALS['seal_random'] );
ck( 'two compares with a sealer that seals the certificate code to another value each time: nothing changed either time',
	$cmp_salted,
	array( array( true, 0, 0, 0, array() ), array( true, 0, 0, 0, array() ) ) );

// The first 50 keys only, in key order.
a17b_world();
a17b_run();
for ( $i = 1; $i <= 55; $i++ ) {
	$GLOBALS['a16_tables']['tblA16STUDENTS01'][] = srow( 7800 + $i, array( 'Email' => 'many.new.' . $i . '@example.org', 'Status' => 'Developer Track', 'Full Name' => 'Student N' ) );
}
$cmp_many = cmp_run();
$cmp_keys = is_array( $cmp_many ) ? (array) $cmp_many['keys'] : array();
$cmp_sort = $cmp_keys;
sort( $cmp_sort, SORT_STRING );
ck( '55 new rows: new 55, and keys holds the first 50 of them, in key order', array( $cmp_many['new'] ?? null, count( $cmp_keys ), $cmp_keys === $cmp_sort ), array( 55, 50, true ) );

// Held by another fill, or the site keeping the record: refused as a fill is, nothing read.
a17b_world();
WPCPM_Lock::$held['wpcpm_people_fill'] = $a17b_other;
$cmp_busy = cmp_run();
ck( 'the fill\'s lock held elsewhere: wpcpm_fill_running, nothing read', array( a17b_of( $cmp_busy, 'complete' ), $GLOBALS['a16_at']->requests ), array( 'WP_Error wpcpm_fill_running', array() ) );
WPCPM_Lock::$held = array();
a17b_world();
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_on_site'] = true;
$cmp_site = cmp_run();
unset( $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_on_site'] );
ck( 'in site mode: wpcpm_fill_site_mode, nothing read', array( a17b_of( $cmp_site, 'complete' ), $GLOBALS['a16_at']->requests ), array( 'WP_Error wpcpm_fill_site_mode', array() ) );

// The caller's own lock is held on at each hold of the fill's; a caller that lost it ends the compare.
a17b_world();
a17b_run();
$GLOBALS['cmp_holds'] = 0;
WPCPM_Lock::$extends  = array();
$cmp_held             = cmp_run( array( 'hold' => static function () { ++$GLOBALS['cmp_holds']; return true; } ) );
ck( 'a caller\'s hold is asked at each extend of the fill\'s lock, and the compare ends complete', array( $GLOBALS['cmp_holds'], $GLOBALS['cmp_holds'] === count( array_keys( WPCPM_Lock::$extends, 'wpcpm_people_fill', true ) ), cmp_counts( $cmp_held ) ), array( 9, true, array( true, 0, 0, 0, array() ) ) );
$GLOBALS['cmp_holds'] = 0;
$cmp_reads_at         = count( $GLOBALS['a16_at']->requests );
$cmp_lost             = cmp_run( array( 'hold' => static function () { return ++$GLOBALS['cmp_holds'] < 3; } ) );
ck( 'a hold that answers false at its third ask: the compare stops there, incomplete, the fill\'s lock let go',
	array( $cmp_lost, count( $GLOBALS['a16_at']->requests ) - $cmp_reads_at, WPCPM_Lock::$held ),
	array( array( 'complete' => false, 'changed' => 0, 'new' => 0, 'gone' => 0, 'keys' => array(), 'seconds' => 0 ), 3, array() ) );

$guard_apply = new ReflectionMethod( 'WPCPM_People_Fill', 'apply_mentor_locked' );
if ( PHP_VERSION_ID < 80100 ) {
	$guard_apply->setAccessible( true );
}
foreach ( array( 'old held', 'new held', 'new missing', 'both missing', 'object row', 'row refused' ) as $case ) {
	account( 9903, 'original.guard@example.org' );
	account( 9904, 'target.guard@example.org' );
	$key = 'mntGUARD000000001';
	$post = WPCPM_Mentor_Records::fill( array( 'key' => $key, 'state' => 'active', 'user_id' => 9903, 'name' => 'Original Mentor' ), 'original' );
	$post = $post['post_id'];
	if ( 'object row' === $case ) {
		$GLOBALS['rows'][ $post ]['_wpcpm_mrec_answers'] = array( (object) array( 'question' => 'Why', 'answer' => 'Because' ) );
	}
	$before = serialize( array( $GLOBALS['posts'], $GLOBALS['rows'] ) );
	$held = '';
	if ( false !== strpos( $case, 'held' ) ) {
		$name = 'wpcpm_account_delete_' . ( 'old held' === $case ? 9903 : 9904 );
		$held = WPCPM_Lock::take( $name, 30 );
	} elseif ( false !== strpos( $case, 'missing' ) || 'object row' === $case ) {
		unset( $GLOBALS['users'][9904] );

		if ( 'both missing' === $case || 'object row' === $case ) {
			unset( $GLOBALS['users'][9903] );
		}
	}
	if ( 'row refused' === $case ) {
		$GLOBALS['insert_fails_type'] = WPCPM_Institution_Audit::POST_TYPE;
	}
	$GLOBALS['recording'] = array();
	$answer = array( 'refused' => array(), 'mentors_written' => 0, 'unchanged' => 0 );
	WPCPM_Mentor_Records::with_lock( $key, static function () use ( $guard_apply, $key, $post, &$answer ) {
		$guard_apply->invokeArgs( null, array( $key, array( 'key' => $key, 'state' => 'active', 'user_id' => 9904, 'name' => 'Target Mentor' ), 'changed', array( 'post' => $post ), &$answer ) );
	} );
	$GLOBALS['insert_fails_type'] = '';
	if ( '' !== $held ) {
		WPCPM_Lock::release( $name, $held );
	}
	ck( 'a mentor fill protects both authors and its rollback: ' . $case, array( $answer['refused'], $answer['mentors_written'], array( $GLOBALS['posts'], $GLOBALS['rows'] ) == unserialize( $before ), WPCPM_Lock::$held ), array( array( $key => false !== strpos( $case, 'held' ) ? 'wpcpm_mrec_locked' : 'wpcpm_mrec_write' ), 0, true, array() ) );
	if ( 'row refused' !== $case ) {
		ck( 'a mentor fill refused before any write makes no post or meta write and leaves its author: ' . $case, array( array_values( array_filter( $GLOBALS['recording'], static function ( $entry ) { return in_array( $entry[0], array( 'add_post_meta', 'update_post_meta', 'delete_post_meta', 'wp_update_post' ), true ); } ) ), (int) get_post( $post )->post_author ), array( array(), 9903 ) );
	}
	$GLOBALS['recording'] = null;
	unset( $GLOBALS['posts'][$post], $GLOBALS['rows'][$post] );
}

foreach ( array( 0, 9904 ) as $target ) {
	foreach ( array( false, true ) as $refuse_row ) {
		account( 9903, 'departed.mentor@example.org' );
		account( 9904, 'target.mentor@example.org' );
		$key = 'mntORPHAN00000001';
		$made = WPCPM_Mentor_Records::fill( array( 'key' => $key, 'state' => 'active', 'user_id' => 9903, 'name' => 'Original Mentor' ), 'original' );
		$post = $made['post_id'];
		$GLOBALS['stale_users'][9903] = get_userdata( 9903 );
		unset( $GLOBALS['users'][9903] );
		$guard = WPCPM_Lock::take( 'wpcpm_account_delete_9903', 30 );
		$saved = serialize( array( $GLOBALS['posts'], $GLOBALS['rows'] ) );
		$busy = array( 'refused' => array(), 'mentors_written' => 0, 'unchanged' => 0 );
		WPCPM_Mentor_Records::with_lock( $key, static function () use ( $guard_apply, $key, $post, $target, &$busy ) {
			$guard_apply->invokeArgs( null, array( $key, array( 'key' => $key, 'state' => 'active', 'user_id' => $target, 'name' => 'Changed Mentor' ), 'changed', array( 'post' => $post ), &$busy ) );
		} );
		ck( 'a dead mentor author still requires its guard: ' . $target . ' ' . (int) $refuse_row, array( $busy['refused'], serialize( array( $GLOBALS['posts'], $GLOBALS['rows'] ) ) === $saved ), array( array( $key => 'wpcpm_mrec_locked' ), true ) );
		WPCPM_Lock::release( 'wpcpm_account_delete_9903', $guard );
		$GLOBALS['insert_fails_type'] = $refuse_row ? WPCPM_Institution_Audit::POST_TYPE : '';
		$GLOBALS['recording'] = array();
		$answer = array( 'refused' => array(), 'mentors_written' => 0, 'unchanged' => 0 );
		WPCPM_Mentor_Records::with_lock( $key, static function () use ( $guard_apply, $key, $post, $target, &$answer ) {
			$guard_apply->invokeArgs( null, array( $key, array( 'key' => $key, 'state' => 'active', 'user_id' => $target, 'name' => 'Changed Mentor' ), 'changed', array( 'post' => $post ), &$answer ) );
		} );
		$GLOBALS['insert_fails_type'] = '';
		$dead_writes = array_filter( $GLOBALS['recording'], static function ( $entry ) { return 'wp_update_post' === $entry[0] && 9903 === ( $entry[3]['post_author'] ?? null ); } );
		ck( 'a mentor moves off a dead author with a safe rollback: ' . $target . ' ' . (int) $refuse_row, array( $answer['refused'], $answer['mentors_written'], (int) get_post( $post )->post_author, get_post_meta( $post, WPCPM_Mentor_Records::FIELDS['name'], true ), count( $dead_writes ), isset( $GLOBALS['stale_users'][9903] ), WPCPM_Lock::$held ), array( $refuse_row ? array( $key => 'wpcpm_mrec_write' ) : array(), $refuse_row ? 0 : 1, $refuse_row ? 0 : $target, $refuse_row ? 'Original Mentor' : 'Changed Mentor', 0, false, array() ) );
		if ( ! $refuse_row ) {
			ck( 'moving a dead mentor author is recorded as an account change: ' . $target, in_array( 'user_id', WPCPM_Institution_Audit::entries_for_mentor_rec( $key, 1 )[0]['data']['fields'] ?? array(), true ), true );
		}
		$GLOBALS['recording'] = null;
		unset( $GLOBALS['posts'][$post], $GLOBALS['rows'][$post] );
	}
}

foreach ( array( false, true ) as $refuse_row ) {
	account( 9903, 'cached.mentor@example.org' );
	$key = 'mntCACHED00000001';
	$made = WPCPM_Mentor_Records::fill( array( 'key' => $key, 'state' => 'active', 'user_id' => 9903, 'name' => 'Cached Mentor' ), 'original' );
	$post = $made['post_id'];
	$GLOBALS['stale_posts'][$post] = get_post( $post );
	$GLOBALS['stale_meta'][$post] = $GLOBALS['rows'][$post];
	$GLOBALS['posts'][$post]['author'] = 0;
	$GLOBALS['rows'][$post][ WPCPM_Mentor_Records::FIELDS['name'] ] = array( 'Fresh Mentor' );
	unset( $GLOBALS['users'][9903] );
	$name = 'wpcpm_account_delete_9903';
	$held = WPCPM_Lock::take( $name, 30 );
	$GLOBALS['insert_fails_type'] = $refuse_row ? WPCPM_Institution_Audit::POST_TYPE : '';
	$answer = array( 'refused' => array(), 'mentors_written' => 0, 'unchanged' => 0 );
	WPCPM_Mentor_Records::with_lock( $key, static function () use ( $guard_apply, $key, $post, &$answer ) {
		$guard_apply->invokeArgs( null, array( $key, array( 'key' => $key, 'state' => 'active', 'user_id' => 0, 'name' => 'Changed Mentor' ), 'changed', array( 'post' => $post ), &$answer ) );
	} );
	$GLOBALS['insert_fails_type'] = '';
	WPCPM_Lock::release( $name, $held );
	ck( 'a mentor fill reads past a cached author and cached meta: ' . (int) $refuse_row, array( $answer['refused'], $answer['mentors_written'], (int) get_post( $post )->post_author, get_post_meta( $post, WPCPM_Mentor_Records::FIELDS['name'], true ), isset( $GLOBALS['stale_posts'][$post] ), isset( $GLOBALS['stale_meta'][$post] ) ), array( $refuse_row ? array( $key => 'wpcpm_mrec_write' ) : array(), $refuse_row ? 0 : 1, 0, $refuse_row ? 'Fresh Mentor' : 'Changed Mentor', false, false ) );
	unset( $GLOBALS['posts'][$post], $GLOBALS['rows'][$post], $GLOBALS['stale_posts'][$post], $GLOBALS['stale_meta'][$post] );
}

ck( 'without the privacy tools the fill keeps held fields off', WPCPM_People_Fill::held_on(), false );
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-privacy.php';
ck( 'with the privacy tools loaded the fill enables held fields', WPCPM_People_Fill::held_on(), true );
fresh_site();
unset( $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_on_site'] );
$GLOBALS['users'] = array();
$GLOBALS['umeta'] = array();
$needs = "  Captioning & extra time.\nKeep these words.  ";
$held_cells = array( 'Email' => 'held.fields@example.org', 'Course' => 'Developer Track' );
$expected_text = array();
foreach ( WPCPM_People_Fill::HELD['feedback'] as $index => $column ) {
	$text = 'DISCLOSURE-' . $index . "\nExact answer & details.";
	$held_cells[ $column ] = $text;
	$owner = preg_match( '/^F([1-4])/', $column, $found ) ? 'f' . $found[1] : ( 0 === strpos( $column, 'F50H' ) ? 'f50h' : 'older' );
	$expected_text[ $owner ][ $column ] = $text;
}
$held_input = rows(
	array( srow( 99001, array( 'Email' => 'held.fields@example.org', 'Full Name' => 'Student Needs', 'Status' => 'Developer Track', 'Accessibility needs' => $needs, 'Notes' => 'IMPORT-NOTES-ONLY', 'Students Reports' => array( rid( 'R', 99001 ) ) ) ) ),
	array( rrow( 99001, array( 'Email' => 'held.fields@example.org', 'Name' => 'Student Needs', 'Status' => 'Developer Track', 'Mentor' => array( rid( 'M', 99001 ) ) ) ) )
);
$held_input['feedback'] = array( rid( 'F', 99001 ) => array( 'id' => rid( 'F', 99001 ), 'createdTime' => '2026-01-05T10:00:00.000Z', 'fields' => $held_cells ) );
list( $held_plan, $held_calls, $held_context ) = planned( $held_input );
$held_key = rid( 'R', 99001 );
$held_fields = enr( $held_plan, $held_key );
ck( 'the enabled plan remains pure', $held_calls, array() );
ck( 'the enabled plan keeps the Students disclosure byte for byte', $held_fields['access'] ?? null, $needs );
foreach ( $expected_text as $form => $answers ) {
	$actual_answers = array_intersect_key( $held_fields['feedback'][ $form ]['answers'] ?? array(), $answers );
	ksort( $actual_answers );
	ksort( $answers );
	ck( 'the enabled plan keeps each free text answer in its form: ' . $form, $actual_answers, $answers );
	ck( 'the imported text has no invented submission time: ' . $form, $held_fields['feedback'][ $form ]['time'] ?? null, 0 );
}
ck( 'the enabled plan leaves Notes to the import', strpos( json_encode( $held_plan ), 'IMPORT-NOTES-ONLY' ), false );
$changed_input = $held_input;
$changed_input['students'][ rid( 'S', 99001 ) ]['fields']['Accessibility needs'] = 'Changed disclosure';
list( $changed_plan ) = planned( $changed_input );
ck( 'a changed disclosure changes its enrollment hash', $changed( $held_plan, $changed_plan ), array( $held_key ) );
$changed_input = $held_input;
$changed_input['feedback'][ rid( 'F', 99001 ) ]['fields']['Review'] = 'Changed feedback';
list( $changed_plan ) = planned( $changed_input );
ck( 'changed free text changes its enrollment hash', $changed( $held_plan, $changed_plan ), array( $held_key ) );
$changed_input = $held_input;
$changed_input['students'][ rid( 'S', 99001 ) ]['fields']['Notes'] = 'Changed import note';
list( $changed_plan ) = planned( $changed_input );
ck( 'a changed Notes cell still changes no hash', $changed( $held_plan, $changed_plan ), array() );
$report_only = $held_input;
$report_only['students'] = array();
list( $report_plan ) = planned( $report_only );
ck( 'an enrollment without a Students row has empty needs', enr( $report_plan, $held_key )['access'] ?? null, '' );

$held_result = WPCPM_People_Fill::apply( $held_plan );
ck( 'the enabled fill writes the enrollment', array( $held_result['written'], $held_result['refused'] ), array( 1, array() ) );
ck( 'the enabled fill writes needs and feedback on the record', array( enrollment_of( $held_key )['access'] ?? null, enrollment_of( $held_key )['feedback'] ?? null ), array( $needs, $held_fields['feedback'] ) );
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cohort.php';
$views = array( WPCPM_People_Views::build_list(), WPCPM_People_Views::rosters(), WPCPM_People_Views::mentees_for( rid( 'M', 99001 ) ) );
ck( 'access is never a list view field', array_key_exists( 'access', $views[0]['enrollments'][ $held_key ] ?? array() ), false );
ck( 'no disclosure or free text reaches a list or roster', array( strpos( json_encode( $views ), 'Captioning' ), strpos( json_encode( $views ), 'DISCLOSURE-' ) ), array( false, false ) );
ck( 'the mentee list holds no needs', $views[2][0]['accessibility'] ?? null, '' );
ck( 'the same held fields filled again write nothing', WPCPM_People_Fill::apply( $held_plan )['written'], 0 );
$cleared_input = $held_input;
unset( $cleared_input['students'][ rid( 'S', 99001 ) ]['fields']['Accessibility needs'] );
list( $cleared_plan ) = planned( $cleared_input );
ck( 'a cleared disclosure is written as empty', array( WPCPM_People_Fill::apply( $cleared_plan )['written'], enrollment_of( $held_key )['access'] ?? null ), array( 1, '' ) );

// A record being erased (it carries an erasure's mark) is its erasure's alone: a fill that would change it writes
// nothing of it and counts it unchanged, as it counts a record its store answers unwritten.
require_once __DIR__ . '/stubs/erasure-mark.php';
$frozen_post    = WPCPM_Enrollments::find_by_key( $held_key );
$GLOBALS['rows'][ $frozen_post ]['_wpcpm_erasing'] = array( 'mark-of-an-erased-address' );
$frozen_rows    = $GLOBALS['rows'][ $frozen_post ];
$frozen_history = count( WPCPM_Institution_Audit::entries_for_enrollment( $held_key, 0 ) );
$frozen_apply   = WPCPM_People_Fill::apply( $held_plan );
ck( 'a fill of an enrollment being erased writes nothing of it: counted unchanged, its fields, its mark and its history as they were',
	array( $frozen_apply['written'], $frozen_apply['unchanged'] > 0, $frozen_apply['refused'], $GLOBALS['rows'][ $frozen_post ] === $frozen_rows, count( WPCPM_Institution_Audit::entries_for_enrollment( $held_key, 0 ) ) ),
	array( 0, true, array(), true, $frozen_history ) );
unset( $GLOBALS['rows'][ $frozen_post ]['_wpcpm_erasing'] );
ck( 'and the same fill writes the record that carries no mark', array( WPCPM_People_Fill::apply( $held_plan )['written'], enrollment_of( $held_key )['access'] ?? null ), array( 1, $needs ) );

// A mentor record being erased, with the copy a fill cut short kept on it: the fill writes nothing of it, the copy
// included, which is the erasure's to delete.
account( 9905, 'frozen.mentor@example.org' );
$frozen_key  = 'mntFROZEN00000001';
$frozen_mpid = WPCPM_Mentor_Records::fill( array( 'key' => $frozen_key, 'state' => 'active', 'user_id' => 9905, 'name' => 'Frozen Mentor' ), 'original' )['post_id'];
WPCPM_Institution_Audit::record_mentor_rec( array( 'kind' => WPCPM_Institution_Audit::KIND_MENTOR_REC_CHANGED, 'mentor_rec' => $frozen_key, 'subject' => $frozen_key, 'actor' => 0, 'ground' => WPCPM_Institution_Audit::GROUND_SYSTEM, 'evidence' => WPCPM_Institution_Audit::EVIDENCE_LIVE, 'message' => 'Filled from Airtable.', 'data' => array() ) );
$GLOBALS['rows'][ $frozen_mpid ][ WPCPM_Mentor_Records::META_BEFORE ] = array( array( 'author' => 9905, 'meta' => array( WPCPM_Mentor_Records::FIELDS['name'] => array( 'Frozen Mentor' ) ) ) );
$GLOBALS['rows'][ $frozen_mpid ]['_wpcpm_erasing']                     = array( 'mark-of-an-erased-address' );
$frozen_before = serialize( array( $GLOBALS['posts'][ $frozen_mpid ], $GLOBALS['rows'][ $frozen_mpid ] ) );
$frozen_answer = array( 'refused' => array(), 'mentors_written' => 0, 'unchanged' => 0 );
WPCPM_Mentor_Records::with_lock( $frozen_key, static function () use ( $guard_apply, $frozen_key, $frozen_mpid, &$frozen_answer ) {
	$guard_apply->invokeArgs( null, array( $frozen_key, array( 'key' => $frozen_key, 'state' => 'active', 'user_id' => 9905, 'name' => 'Changed Mentor' ), 'changed', array( 'post' => $frozen_mpid ), &$frozen_answer ) );
} );
ck( 'a fill of a mentor record being erased writes nothing of it: counted unchanged, its fields, its mark and the copy a fill kept on it as they were',
	array( $frozen_answer, serialize( array( $GLOBALS['posts'][ $frozen_mpid ], $GLOBALS['rows'][ $frozen_mpid ] ) ) === $frozen_before ),
	array( array( 'refused' => array(), 'mentors_written' => 0, 'unchanged' => 1 ), true ) );

// A mentor record erased whole, with a copy an earlier fill cut short kept before the erasure (holding the mentor as
// they were), and so no stamp of a fill. Since fix 6 the mentor store's fill writes nothing of a record that reads
// erased, as the enrollments' fill keeps an erased enrollment: the fill, its history row refused or not, never reaches
// a write, so nothing is put back, from that copy or otherwise.
unset( $GLOBALS['rows'][ $frozen_mpid ]['_wpcpm_erasing'], $GLOBALS['rows'][ $frozen_mpid ][ WPCPM_Mentor_Records::META_BEFORE ] );
$frozen_kept = array( 'author' => 9905, 'meta' => array() );
foreach ( WPCPM_Mentor_Records::FIELDS as $frozen_meta_key ) {
	$frozen_kept['meta'][ $frozen_meta_key ] = (array) get_post_meta( $frozen_mpid, $frozen_meta_key, false );
}
$frozen_erased = wpcpm_test_erase_marked( 'WPCPM_Mentor_Records', $frozen_mpid, 0 );
unset( $GLOBALS['rows'][ $frozen_mpid ][ WPCPM_Mentor_Records::META_SOURCE ] );
$GLOBALS['rows'][ $frozen_mpid ][ WPCPM_Mentor_Records::META_BEFORE ] = array( $frozen_kept );
$frozen_answer                = array( 'refused' => array(), 'mentors_written' => 0, 'unchanged' => 0 );
$frozen_before                = serialize( array( $GLOBALS['posts'][ $frozen_mpid ], $GLOBALS['rows'][ $frozen_mpid ] ) );
$frozen_history               = count( WPCPM_Institution_Audit::entries_for_mentor_rec( $frozen_key, 0 ) );
$GLOBALS['insert_fails_type'] = WPCPM_Institution_Audit::POST_TYPE;
WPCPM_Mentor_Records::with_lock( $frozen_key, static function () use ( $guard_apply, $frozen_key, $frozen_mpid, &$frozen_answer ) {
	$guard_apply->invokeArgs( null, array( $frozen_key, array( 'key' => $frozen_key, 'state' => 'active', 'user_id' => 0, 'name' => 'Changed Mentor' ), 'changed', array( 'post' => $frozen_mpid ), &$frozen_answer ) );
} );
$GLOBALS['insert_fails_type'] = '';
ck( 'a fill of a mentor record erased whole, under the mentor\'s lock, writes nothing of it, as the enrollments\' fill keeps an erased enrollment: counted unchanged, its post, fields and kept copy as they read, no history row, and no name of the mentor comes back',
	array( is_array( $frozen_erased ), $frozen_answer, serialize( array( $GLOBALS['posts'][ $frozen_mpid ], $GLOBALS['rows'][ $frozen_mpid ] ) ) === $frozen_before, count( WPCPM_Institution_Audit::entries_for_mentor_rec( $frozen_key, 0 ) ), get_post_meta( $frozen_mpid, WPCPM_Mentor_Records::FIELDS['name'], true ), (int) get_post( $frozen_mpid )->post_author ),
	array( true, array( 'refused' => array(), 'mentors_written' => 0, 'unchanged' => 1 ), true, $frozen_history, 'Erased', 9905 ) );
unset( $GLOBALS['users'][9905] );
$history = WPCPM_Institution_Audit::entries_for_enrollment( $held_key, 0 );
ck( 'the fill history keeps no needs or free text value', array( strpos( json_encode( $history ), 'Captioning' ), strpos( json_encode( $history ), 'DISCLOSURE-' ) ), array( false, false ) );

echo "\n=== Eraser fix 7: the images of a fill that wrote nothing, and of a record marked during the fill ===\n";

// A5. The report row's images no account owns are given the student's only when the fill wrote the enrollment: an
// enrollment erased whole (its mark gone, so no erasure is under way) whose base row changed since, which the fill
// answers unwritten, gives no image an author; nor does one the walk finds unchanged.
$a5_authors = static function () {
	return array( $GLOBALS['posts'][81]['author'], $GLOBALS['posts'][82]['author'] );
};
// The accounts of the first checks, as they were made there; the ones of this point are put back after it.
$a5_users = array( $GLOBALS['users'], $GLOBALS['umeta'] );
account( 901, 'fill.one@example.org', array( 'wpcpm_student' ), array( $fill_stamp => rid( 'R', 901 ) ) );
account( 902, 'fill.two@example.org', array( 'wpcpm_student' ), array( $fill_stamp => rid( 'R', 902 ) ) );
account( 905, 'fill.five@example.org', array( 'wpcpm_student' ), array( $fill_stamp => rid( 'R', 905 ), WPCPM_Student_Report_Form::META_IMAGES => array( $style_col => 77 ) ) );
account( 911, 'fill.mentor@example.org', array( 'wpcpm_mentor' ), array( $m_stamp => rid( 'M', 911 ) ) );
files_site( $files_option );
WPCPM_People_Fill::apply( $fill_plan );
$a5_post = WPCPM_Enrollments::find_by_key( rid( 'R', 905 ) );
$a5_seen = array( 'written' => $a5_authors() );
$GLOBALS['posts'][81]['author'] = 0;
$GLOBALS['posts'][82]['author'] = 0;
$a5_same = WPCPM_People_Fill::apply( $fill_plan );
$a5_seen['unchanged'] = array( $a5_same['written'], $a5_authors() );
$a5_erased = wpcpm_test_erase_marked( 'WPCPM_Enrollments', $a5_post, 0 );
$GLOBALS['posts'][81]['author'] = 0;
$GLOBALS['posts'][82]['author'] = 0;
$a5_plan  = $fill_plan;
$a5_plan['enrollments'][ rid( 'R', 905 ) ]['hash'] = hash( 'sha256', 'the base row changed after the erasure' );
WPCPM_Lock::$takes = array();
$a5_after = WPCPM_People_Fill::apply( $a5_plan );
$a5_seen['erased'] = array( is_array( $a5_erased ), '' === (string) get_post_meta( $a5_post, '_wpcpm_erasing', true ), $a5_after['written'], in_array( 'wpcpm_person_905', person_takes(), true ), $a5_authors() );
ck( 'a fill that wrote nothing gives no image an author: an enrollment erased whole and no longer marked, its base row changed since, is handed to the fill under the person\'s lock, the fill writes nothing, and its images are left at author 0; one the walk finds unchanged likewise (A5)', $a5_seen, array( 'written' => array( 905, 905 ), 'unchanged' => array( 0, array( 0, 0 ) ), 'erased' => array( true, true, 0, true, array( 0, 0 ) ) ) );

// A4 (L4). An enrollment marked for erasure in the moment after the fill wrote it, before its images are looked at: the
// fill wrote, and still no image of its report row is given the student's account.
files_site( $files_option );
$GLOBALS['after_meta_update'] = static function ( $id, $key ) {
	if ( '_wpcpm_enr_source' === $key && rid( 'R', 905 ) === get_post_meta( $id, '_wpcpm_enr_key', true ) ) {
		$GLOBALS['rows'][ (int) $id ]['_wpcpm_erasing'] = array( 'mark-of-an-erased-address' );
		unset( $GLOBALS['pmeta'][ (int) $id ]['_wpcpm_erasing'] );
	}
};
$l4_apply = WPCPM_People_Fill::apply( $fill_plan );
unset( $GLOBALS['after_meta_update'] );
$l4_post = WPCPM_Enrollments::find_by_key( rid( 'R', 905 ) );
ck( 'an enrollment marked for erasure right after the fill wrote it: the fill wrote, its mark is on, and its authorless images are left at author 0', array( $l4_apply['written'] >= 1, is_array( enrollment_of( rid( 'R', 905 ) )['source'] ?? null ), get_post_meta( $l4_post, '_wpcpm_erasing', true ), $a5_authors() ), array( true, true, 'mark-of-an-erased-address', array( 0, 0 ) ) );
unset( $GLOBALS['rows'][ $l4_post ]['_wpcpm_erasing'], $GLOBALS['pmeta'][ $l4_post ]['_wpcpm_erasing'] );
list( $GLOBALS['users'], $GLOBALS['umeta'] ) = $a5_users;

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['students_table'] = 'tblHELDSTUDENTS1';
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['feedback_table'] = 'tblHELDFEEDBACK1';
$GLOBALS['a16_tables'] = array( 'tblHELDSTUDENTS1' => array_values( $held_input['students'] ), 'tblHELDFEEDBACK1' => array_values( $held_input['feedback'] ) );
$held_client = new A16_Airtable();
foreach ( array( 'students', 'feedback' ) as $table ) {
	$page = WPCPM_People_Fill::read_page( $held_client, $table );
	ck( 'the enabled page names exactly the permitted columns: ' . $table, end( $held_client->requests )[2]['fields'], WPCPM_People_Fill::read_fields( $table ) );
	ck( 'the enabled page stages and reads back whole: ' . $table, array( WPCPM_People_Fill::stage( $table, 0, $page['rows'] ), WPCPM_People_Fill::staged( $table ) ), array( true, $page['rows'] ) );
}
ck( 'the enabled read never requests Notes', array_values( array_filter( $held_client->requests, static function ( $request ) { return in_array( 'Notes', $request[2]['fields'] ?? array(), true ); } ) ), array() );
ck( 'the enabled plan stages and reads back whole', array( WPCPM_People_Fill::stage_plan( 'students', $held_plan ), WPCPM_People_Fill::staged_plan( 'students' ) ), array( true, $held_plan ) );
WPCPM_People_Fill::clear_stage( 'students' );
ck( 'the enabled staging is cleared by the same cleanup', array( WPCPM_People_Fill::staged( 'students' ), WPCPM_People_Fill::staged( 'feedback' ), WPCPM_People_Fill::staged_plan( 'students' ) ), array( array(), array(), array() ) );

printf( "\n%s (%d checks)\n", $fails ? $fails . ' FAILED' : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
