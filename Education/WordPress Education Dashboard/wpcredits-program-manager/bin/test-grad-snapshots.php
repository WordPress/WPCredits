<?php
/**
 * The post-graduation snapshots: `WPCPM_Grad_Snapshots`, the two private routes the snapshot script uses, the
 * capability they answer, the post type that keeps a snapshot, and WordPress's Export and Erase Personal Data tools.
 *
 * What is pinned here and why:
 *
 * - **The capability.** `GET /graduates` and `POST /snapshots` answer only an account that holds `wpcpm_snapshots`:
 *   an anonymous request gets core's 401, an account without it, an Administrator among them, a 403. No role holds
 *   the capability.
 * - **`GET /graduates`.** With the setting on, one row per username (username, graduation month, track), from the
 *   enrollment with the latest graduation date, read in one query; a removed enrollment, a graduate with no
 *   username and anything that is not a graduate are left out; no name, address or key is answered. With the
 *   setting off the answer says `copies`, lists nobody and reads nothing.
 * - **`POST /snapshots`.** One private post a username and month, found by its pair under a lock; a second request
 *   for the pair replaces the first; every refusal is a 400 that writes nothing; a held lock is a 409; the answer is
 *   the same with the setting off and with the record frozen, since a snapshot is not the people's record.
 * - **The post is written whole.** The pair is the last write, so a write cut short leaves a post nobody reads.
 * - **`delete_all()`** leaves no post of the type.
 * - **Export and erase.** A person's snapshots are found by the usernames of the enrollments their address holds:
 *   the asked account's, wherever they are stored, and those stored at the address that nobody or an account that is
 *   gone holds, removed ones included, never another live account's; compared exactly. Another person's snapshots, a look-alike username's among them, are never
 *   read or erased. The eraser runs ahead of the one that blanks the usernames.
 *
 * Run from the plugin root:  php bin/test-grad-snapshots.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

// ---- The stand-in site (the suite's own) --------------------------------------------------

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );

$GLOBALS['opts']          = array();
$GLOBALS['umeta']         = array();
$GLOBALS['users']         = array();
$GLOBALS['posts']         = array();
$GLOBALS['pmeta']         = array();
$GLOBALS['post_statuses'] = array();
$GLOBALS['post_types']    = array();
$GLOBALS['pqueries']      = array();
$GLOBALS['calls']         = array();
$GLOBALS['primed']        = array();
$GLOBALS['filters']       = array();
$GLOBALS['actions']       = array();
$GLOBALS['routes']        = array();
$GLOBALS['caps']          = array();
$GLOBALS['mails']         = array();
$GLOBALS['remote']        = array();
$GLOBALS['current_user']  = 0;
$GLOBALS['next_id']       = 100;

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

class WP_Post {
	public $ID          = 0;
	public $post_type   = 'post';
	public $post_status = 'draft';
	public $post_title   = '';
	public $post_excerpt = '';
	public $post_author  = '0';
}

/** A request, as far as the routes read one: the decoded JSON body. */
class WP_REST_Request {
	public $json = null;
	public function get_json_params() { return $this->json; }
}

class WP_REST_Response {
	public $data;
	public $status;
	public $headers = array();
	public function __construct( $data = null, $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}
	public function header( $key, $value ) { $this->headers[ $key ] = $value; }
}

function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function _x( $s, $c, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function absint( $v ) { return abs( (int) $v ); }
function remove_accents( $s ) { return (string) $s; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function add_shortcode() {}
function do_action() {}
function get_option( $key, $fallback = false ) { return array_key_exists( $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $key ] : $fallback; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['opts'][ $key ] = $value; return true; }
function get_user_meta( $id, $key = '', $single = false ) { return $single ? '' : array(); }

/** As core's: a plain address with a dot in its host. */
function is_email( $s ) { return 1 === preg_match( '/^[^@\s]+@[^@\s.]+(\.[^@\s.]+)+\z/', (string) $s ); }

/** The hooks, recorded with their priority, and run as core runs them: by priority, then in the order added. */
function add_filter( $tag, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['filters'][ $tag ][] = array( $priority, count( $GLOBALS['filters'][ $tag ] ?? array() ), $callback );
	return true;
}
function add_action( $tag, $callback = null, $priority = 10, $args = 1 ) {
	$GLOBALS['actions'][ $tag ][] = array( $priority, $callback );
	return true;
}
function apply_filters( $tag, $value ) {
	$rows = $GLOBALS['filters'][ $tag ] ?? array();
	usort(
		$rows,
		static function ( $a, $b ) {
			return $a[0] === $b[0] ? $a[1] - $b[1] : $a[0] - $b[0];
		}
	);
	foreach ( $rows as $row ) {
		$value = call_user_func( $row[2], $value );
	}
	return $value;
}

/** The accounts and what they may do: a capability list each. */
function current_user_can( $cap ) {
	return in_array( $cap, $GLOBALS['caps'][ $GLOBALS['current_user'] ] ?? array(), true );
}
function is_user_logged_in() { return $GLOBALS['current_user'] > 0; }

/** A value as the database compares it: without regard to letter case or accents, trailing spaces ignored. */
function wpcpm_test_loose( $value ) {
	$folded = strtr( (string) $value, array( 'á' => 'a', 'é' => 'e', 'ó' => 'o', 'ą' => 'a', 'ę' => 'e', 'ł' => 'l', 'ś' => 's', 'ż' => 'z', 'ź' => 'z' ) );

	return rtrim( strtolower( $folded ), ' ' );
}

/** An account finds an address as the database does, accents and letter case aside. */
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( 'email' === $field && wpcpm_test_loose( $user->user_email ) === wpcpm_test_loose( $value ) ) {
			return $user;
		}
		if ( 'id' === $field && $user->ID === (int) $value ) {
			return $user;
		}
		if ( 'login' === $field && $user->user_login === $value ) {
			return $user;
		}
	}
	return false;
}

/** An account by its ID, or false when there is none, as core gives it. */
function get_userdata( $id ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( $user->ID === (int) $id ) {
			return $user;
		}
	}
	return false;
}

function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['remote'][] = $url;
	return new WP_Error( 'http_request_failed', 'no network in a suite' );
}
function wp_remote_get( $url, $args = array() ) { return wp_remote_request( $url, $args ); }
function wp_remote_post( $url, $args = array() ) { return wp_remote_request( $url, $args ); }
function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) { $GLOBALS['mails'][] = $to; return true; }

function register_post_type( $type, $args = array() ) { $GLOBALS['post_types'][ $type ] = $args; }
function register_post_status( $status, $args = array() ) { $GLOBALS['post_statuses'][ $status ] = $args; }
function register_rest_route( $namespace, $route, $args = array() ) {
	$GLOBALS['routes'][ $namespace ][ $route ] = $args;
	return true;
}
function update_meta_cache( $type, $ids ) {}
function wp_cache_get_last_changed( $group ) { return '0.1'; }
function get_transient( $name ) { return false; }
function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {
	$GLOBALS['primed'][] = array( array_values( array_map( 'intval', (array) $ids ) ), $update_term_cache, $update_meta_cache );
}

/** Every call a writer receives, by name. */
function wpcpm_test_call( $name, $args ) { $GLOBALS['calls'][] = array( $name, $args ); }

/** How many writes of each kind were made since the calls were last cleared. */
function wpcpm_test_writes() {
	$count = array();
	foreach ( array( 'wp_insert_post', 'wp_update_post', 'update_post_meta', 'add_post_meta', 'delete_post_meta', 'wp_delete_post' ) as $name ) {
		$count[ $name ] = count(
			array_filter(
				$GLOBALS['calls'],
				static function ( $call ) use ( $name ) {
					return $call[0] === $name;
				}
			)
		);
	}
	return $count;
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

function wp_insert_post( $postarr, $wp_error = false ) {
	wpcpm_test_call( 'wp_insert_post', $postarr );

	if ( ! empty( $GLOBALS['insert_fails'] ) ) {
		return $wp_error ? new WP_Error( 'db_insert_error', 'refused' ) : 0;
	}

	$postarr = wp_unslash( $postarr );
	$id      = $GLOBALS['next_id']++;
	$post    = new WP_Post();

	foreach ( array( 'post_type', 'post_status', 'post_title', 'post_excerpt' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$post->$field = $postarr[ $field ];
		}
	}

	$post->ID          = $id;
	$post->post_author = isset( $postarr['post_author'] ) ? (string) (int) $postarr['post_author'] : (string) (int) $GLOBALS['current_user'];

	$GLOBALS['posts'][ $id ] = $post;

	return $id;
}

function wp_update_post( $postarr, $wp_error = false ) {
	wpcpm_test_call( 'wp_update_post', $postarr );
	return 0;
}

/**
 * A read of a post: each one a statement of its own, which clears the database's last error first, as wpdb's do. A
 * read planted to fail (`$GLOBALS['post_read_fails']`, the post's ID, once) answers null and leaves the reason in
 * `last_error`, as a lock wait does.
 */
function get_post( $id ) {
	if ( is_object( $id ) ) {
		return $id;
	}
	if ( isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) ) {
		$GLOBALS['wpdb']->last_error = '';
	}
	if ( ( $GLOBALS['post_read_fails'] ?? 0 ) === (int) $id ) {
		$GLOBALS['post_read_fails'] = 0;
		if ( isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) ) {
			$GLOBALS['wpdb']->last_error = 'Lock wait timeout exceeded; try restarting transaction';
		}
		return null;
	}
	return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null;
}

function get_post_type( $post = null ) {
	$post = get_post( $post );
	return $post instanceof WP_Post ? $post->post_type : false;
}

/** The posts the suite reads are never held in a copy: a drop is only recorded. */
function wp_cache_delete( $key, $group = '' ) {
	$GLOBALS['cache_dropped'][] = array( $group, $key );
	return true;
}

/** A scalar comes back from post meta as a string, as core gives it; an array comes back with its own types. */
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
	$GLOBALS['meta_reads'][] = array( (int) $id, $key );
	$rows                    = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();

	if ( $single ) {
		return empty( $rows ) ? '' : $rows[0];
	}
	return $rows;
}

/** As core's: false for a write the database refuses, and false too for a value already held. */
function update_post_meta( $id, $key, $value ) {
	wpcpm_test_call( 'update_post_meta', array( $id, $key ) );

	if ( ( $GLOBALS['dies_at_key'] ?? '' ) === $key ) {
		$GLOBALS['dies_at_key'] = '';
		throw new RuntimeException( 'The request was cut short.' );
	}
	if ( ( $GLOBALS['meta_fails_key'] ?? '' ) === $key ) {
		return false;
	}

	$value = wpcpm_test_as_meta( wp_unslash( $value ) );
	$rows  = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();

	if ( array() === $rows ) {
		$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value );
		return true;
	}
	if ( serialize( $rows ) === serialize( array_fill( 0, count( $rows ), $value ) ) ) {
		return false;
	}

	$GLOBALS['pmeta'][ (int) $id ][ $key ] = array_fill( 0, count( $rows ), $value );

	return true;
}

function add_post_meta( $id, $key, $value, $unique = false ) {
	wpcpm_test_call( 'add_post_meta', array( $id, $key, $unique ) );

	// Another request, played in the moment before the row goes in.
	if ( isset( $GLOBALS['before_add_meta'] ) && is_callable( $GLOBALS['before_add_meta'] ) ) {
		call_user_func( $GLOBALS['before_add_meta'], (int) $id, $key );
	}

	if ( ( $GLOBALS['dies_at_key'] ?? '' ) === $key ) {
		$GLOBALS['dies_at_key'] = '';
		throw new RuntimeException( 'The request was cut short.' );
	}
	if ( ( $GLOBALS['meta_fails_key'] ?? '' ) === $key ) {
		return false;
	}
	if ( $unique && ! empty( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ) {
		return false;
	}

	$GLOBALS['pmeta'][ (int) $id ][ $key ][] = wpcpm_test_as_meta( wp_unslash( $value ) );

	return count( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
}

function delete_post_meta( $id, $key, $value = '' ) {
	wpcpm_test_call( 'delete_post_meta', array( $id, $key ) );
	$had = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	return $had;
}

/**
 * As core's for posts: with `$delete_all`, every row of the key that holds the value, on any post or on none, since
 * the database's rows are not joined to the posts; without it, one post's rows. The value is unslashed, as core does.
 */
function delete_metadata( $type, $object_id, $key, $value = '', $delete_all = false ) {
	wpcpm_test_call( 'delete_metadata', array( $type, $object_id, $key, $delete_all ) );

	if ( 'post' !== $type ) {
		return false;
	}

	$value   = wpcpm_test_as_meta( wp_unslash( $value ) );
	$deleted = false;

	foreach ( array_keys( $GLOBALS['pmeta'] ) as $id ) {
		if ( ( ! $delete_all && (int) $object_id !== (int) $id ) || ! isset( $GLOBALS['pmeta'][ $id ][ $key ] ) ) {
			continue;
		}

		$kept = array_values(
			array_filter(
				$GLOBALS['pmeta'][ $id ][ $key ],
				static function ( $row ) use ( $value ) {
					return '' !== $value && $row !== $value;
				}
			)
		);

		$deleted = $deleted || count( $kept ) !== count( $GLOBALS['pmeta'][ $id ][ $key ] );

		if ( array() === $kept ) {
			unset( $GLOBALS['pmeta'][ $id ][ $key ] );
		} else {
			$GLOBALS['pmeta'][ $id ][ $key ] = $kept;
		}
	}

	return $deleted;
}

/** A delete WordPress refuses, for the IDs a check names. */
function wp_delete_post( $id, $force = false ) {
	wpcpm_test_call( 'wp_delete_post', array( $id, $force ) );

	if ( in_array( (int) $id, $GLOBALS['delete_refused'] ?? array(), true ) ) {
		return false;
	}

	$post = get_post( $id );
	unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ] );

	return $post;
}

/**
 * The query, stood in: by type, by the statuses named (only those registered), by author, by one meta key and
 * value, and by a meta query of equal, EXISTS and LIKE clauses, in post ID order. A meta value is compared without
 * regard to letter case, and LIKE finds the text anywhere in the value, as the database does. Every call is kept.
 */
function get_posts( $args = array() ) {
	$GLOBALS['pqueries'][] = $args;
	$known                 = array_merge( array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit' ), array_keys( $GLOBALS['post_statuses'] ) );
	$out                   = array();

	foreach ( $GLOBALS['posts'] as $post ) {
		// A `pre_get_posts` filter of another plugin can let a post of another type into the snapshots' query.
		$let_through = isset( $args['post_type'] ) && WPCPM_Grad_Snapshots::POST_TYPE === $args['post_type'] && in_array( $post->ID, $GLOBALS['let_through'] ?? array(), true );
		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] && ! $let_through ) {
			continue;
		}
		if ( ! in_array( $post->post_status, array_intersect( (array) ( $args['post_status'] ?? 'publish' ), $known ), true ) ) {
			continue;
		}
		if ( isset( $args['author'] ) && (int) $post->post_author !== (int) $args['author'] ) {
			continue;
		}
		if ( isset( $args['author__in'] ) && ! in_array( (int) $post->post_author, array_map( 'intval', (array) $args['author__in'] ), true ) ) {
			continue;
		}

		foreach ( $args['meta_query'] ?? array() as $clause ) {
			$found = false;
			foreach ( get_post_meta( $post->ID, $clause['key'], false ) as $have ) {
				if ( ! is_scalar( $have ) ) {
					continue;
				}
				$compare = $clause['compare'] ?? '=';
				if ( 'EXISTS' === $compare ) {
					$found = true;
				} elseif ( 'LIKE' === $compare ) {
					$found = $found || false !== strpos( wpcpm_test_loose( $have ), wpcpm_test_loose( $clause['value'] ) );
				} else {
					$found = $found || wpcpm_test_loose( $have ) === wpcpm_test_loose( $clause['value'] );
				}
			}
			if ( ! $found ) {
				continue 2;
			}
		}

		if ( isset( $args['meta_key'] ) ) {
			$match = false;
			foreach ( get_post_meta( $post->ID, $args['meta_key'], false ) as $have ) {
				if ( is_scalar( $have ) && '' !== (string) $have && wpcpm_test_loose( $have ) === wpcpm_test_loose( $args['meta_value'] ?? '' ) ) {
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

	if ( isset( $args['numberposts'] ) && (int) $args['numberposts'] > 0 ) {
		$out = array_slice( $out, 0, (int) $args['numberposts'] );
	}
	if ( 'ids' === ( $args['fields'] ?? '' ) ) {
		$out = array_map( static function ( $post ) { return $post->ID; }, $out );
	}

	return $out;
}

require_once __DIR__ . '/stubs/compiled-seeds.php';
require_once __DIR__ . '/stubs/options-lock-wpdb.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php';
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

/** The freeze, stood in (its class is not loaded here): frozen, and how often it was asked. */
if ( ! class_exists( 'WPCPM_People_Freeze' ) ) {
	class WPCPM_People_Freeze {
		public static $asked = 0;
		public static function holds() {
			++self::$asked;
			return true;
		}
		public static function holds_fresh() {
			return self::holds();
		}
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-grad-snapshots.php';

WPCPM_Enrollments::register_post_status();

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

/** One column of a list of rows, or null when there is no list. */
function cols( $rows, $key ) {
	return is_array( $rows ) ? array_column( $rows, $key ) : null;
}

/** A private constant of the class, read by reflection. */
function private_const( $name ) {
	try {
		return ( new ReflectionClassConstant( 'WPCPM_Grad_Snapshots', $name ) )->getValue();
	} catch ( ReflectionException $e ) {
		return null;
	}
}

/** Turn the setting on or off, the one way `WPCPM_People::on_site()` reads it. */
function set_on_site( $on ) {
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array( 'people_on_site' => (bool) $on );
}

/** A clean site: no posts, queries, calls, locks or recorded requests; the accounts stay. */
function fresh() {
	$GLOBALS['posts']          = array();
	$GLOBALS['pmeta']          = array();
	$GLOBALS['pqueries']       = array();
	$GLOBALS['calls']          = array();
	$GLOBALS['primed']         = array();
	$GLOBALS['meta_reads']     = array();
	$GLOBALS['mails']          = array();
	$GLOBALS['remote']         = array();
	$GLOBALS['delete_refused'] = array();
	$GLOBALS['meta_fails_key'] = '';
	$GLOBALS['dies_at_key']    = '';
	$GLOBALS['insert_fails']   = false;
	$GLOBALS['opts']           = array();
	$GLOBALS['current_user']   = 0;
	$GLOBALS['next_id']        = 100;
	$GLOBALS['wpdb']           = new WPCPM_Test_Options_Wpdb();
	WPCPM_People_Freeze::$asked = 0;
	set_on_site( true );
}

/** Forget what the stand-ins recorded, keeping the posts. */
function forget() {
	$GLOBALS['pqueries']   = array();
	$GLOBALS['calls']      = array();
	$GLOBALS['primed']     = array();
	$GLOBALS['meta_reads'] = array();
}

/** The queries made of a post type. */
function queries_of( $type ) {
	return array_values(
		array_filter(
			$GLOBALS['pqueries'],
			static function ( $query ) use ( $type ) {
				return ( $query['post_type'] ?? '' ) === $type;
			}
		)
	);
}

/**
 * A request to a route, as the REST server dispatches it: the permission callback first, and core's answer when it
 * says no (401 for nobody signed in, 403 for an account), then the route's callback.
 *
 * @param string $route  `/graduates` or `/snapshots`.
 * @param int    $user   The account signed in, 0 for nobody.
 * @param mixed  $body   The decoded JSON body.
 */
function dispatch( $route, $user, $body = null ) {
	$GLOBALS['current_user'] = $user;
	$args                    = $GLOBALS['routes']['wpcpm/v1'][ $route ] ?? null;

	if ( null === $args ) {
		return new WP_REST_Response( array( 'code' => 'rest_no_route' ), 404 );
	}

	if ( ! call_user_func( $args['permission_callback'] ) ) {
		return new WP_REST_Response( array( 'code' => 'rest_forbidden' ), is_user_logged_in() ? 403 : 401 );
	}

	$request       = new WP_REST_Request();
	$request->json = $body;

	return call_user_func( $args['callback'], $request );
}

/** The accounts: 61 holds the capability, 7 is an Administrator, 31 is nobody in particular. */
$GLOBALS['caps'][61] = array( 'wpcpm_snapshots' );
$GLOBALS['caps'][7]  = array_merge( array( WPCPM_Roles::CAP_MANAGE, 'manage_options' ), WPCPM_Roles::administrator_caps() );
$GLOBALS['caps'][31] = array( 'read' );

/**
 * Put an enrollment straight into the stand-in's tables, as the fill leaves one.
 *
 * @param int    $author The account, 0 for a person held by address.
 * @param array  $fields Field names of `WPCPM_Enrollments::FIELDS`.
 * @param string $status Post status.
 * @return int The post ID.
 */
function rec_enrollment( $author, array $fields, $status = 'private' ) {
	$post              = new WP_Post();
	$post->ID          = $GLOBALS['next_id']++;
	$post->post_type   = WPCPM_Enrollments::POST_TYPE;
	$post->post_status = $status;
	$post->post_title  = $fields['key'];
	$post->post_author = (string) (int) $author;

	$GLOBALS['posts'][ $post->ID ] = $post;

	foreach ( $fields as $field => $value ) {
		$GLOBALS['pmeta'][ $post->ID ][ WPCPM_Enrollments::FIELDS[ $field ] ] = array( $value );
	}

	return $post->ID;
}

/** A snapshot row as the routes store it, from the pair's parts and what differs. */
function a_row( $username, $month, array $over = array() ) {
	$fixture = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/archive-tables-fields.json' ), true );
	$row     = array_fill_keys( $fixture['snapshots_fields'], null );

	return array_merge(
		$row,
		array(
			'Snapshot'      => $username . ' ' . $month,
			'WP Username'   => $username,
			'Snapshot Date' => $month . '-01',
			'Track'         => 'track-a',
		),
		$over
	);
}

/** A snapshot post put straight into the tables, as the route leaves one. */
function snapshot_post( $pair, array $row ) {
	$post              = new WP_Post();
	$post->ID          = $GLOBALS['next_id']++;
	$post->post_type   = WPCPM_Grad_Snapshots::POST_TYPE;
	$post->post_status = 'private';
	$post->post_title  = (string) ( $row['Snapshot'] ?? $pair );

	$GLOBALS['posts'][ $post->ID ] = $post;

	$GLOBALS['pmeta'][ $post->ID ][ private_const( 'META_ROW' ) ]  = array( $row );
	$GLOBALS['pmeta'][ $post->ID ][ private_const( 'META_PAIR' ) ] = array( $pair );

	return $post->ID;
}

/** The posts of the snapshot type. */
function snapshot_ids() {
	$ids = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( WPCPM_Grad_Snapshots::POST_TYPE === $post->post_type ) {
			$ids[] = $post->ID;
		}
	}
	return $ids;
}

/** A valid body for the snapshot route, with what differs. */
function body( array $over = array() ) {
	return array_merge(
		array(
			'WP Username'       => 'zdzblo',
			'Snapshot Date'     => '2026-12-01',
			'Grad Date'         => '2026-11-20',
			'Grad Date Source'  => 'badge',
			'Months Since Grad' => 0,
			'Recent 30d'        => 3,
			'Recent 90d'        => 5,
			'Recent 365d'       => 12,
			'Track'             => 'track-b',
		),
		$over
	);
}

$fixture = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/archive-tables-fields.json' ), true );

// ---- The names -----------------------------------------------------------------------------

echo "=== The names ===\n";

ck( 'the post type is wpcpm_grad_snapshot', WPCPM_Grad_Snapshots::POST_TYPE, 'wpcpm_grad_snapshot' );
ck( 'the two routes are /graduates and /snapshots', array( WPCPM_Grad_Snapshots::ROUTE_GRADUATES, WPCPM_Grad_Snapshots::ROUTE_SNAPSHOTS ), array( '/graduates', '/snapshots' ) );
ck( 'the privacy id is wpcpm-grad-snapshots', WPCPM_Grad_Snapshots::PRIVACY_ID, 'wpcpm-grad-snapshots' );
ck( 'the capability is wpcpm_snapshots, the pair and row meta keys are the entry\'s', array( private_const( 'CAP' ), private_const( 'META_PAIR' ), private_const( 'META_ROW' ) ), array( 'wpcpm_snapshots', '_wpcpm_gsnap_pair', '_wpcpm_gsnap_row' ) );
ck( 'the ten fields are the fixture\'s snapshot fields, in its order', private_const( 'FIELDS' ), $fixture['snapshots_fields'] );
ck( 'the page of the exporter is 50', private_const( 'PRIVACY_PAGE' ), 50 );
ck( 'the private constant equals WPCPM_Roles::CAP_SNAPSHOTS where defined', defined( 'WPCPM_Roles::CAP_SNAPSHOTS' ) ? constant( 'WPCPM_Roles::CAP_SNAPSHOTS' ) : 'wpcpm_snapshots', private_const( 'CAP' ) );
ck( 'the Administrator role is not given the capability', in_array( 'wpcpm_snapshots', WPCPM_Roles::administrator_caps(), true ), false );

// ---- init() ------------------------------------------------------------------------------------

echo "\n=== init() ===\n";

// An eraser of another class, at the priority the people's privacy class uses, that blanks the usernames of the
// enrollments an address holds. It is added before ours, so only a lower priority puts ours ahead of it.
$blank_usernames = static function ( $email ) {
	$count = 0;
	$user  = get_user_by( 'email', $email );
	foreach ( $GLOBALS['posts'] as $post ) {
		// The people's eraser blanks the enrollments of the address and those of the account.
		$at_address = strtolower( trim( (string) ( $GLOBALS['pmeta'][ $post->ID ][ WPCPM_Enrollments::META_EMAIL ][0] ?? '' ) ) ) === strtolower( $email );
		$of_account = $user && ! empty( $user->ID ) && (int) $post->post_author === (int) $user->ID;
		if ( WPCPM_Enrollments::POST_TYPE === $post->post_type && ( $at_address || $of_account ) ) {
			unset( $GLOBALS['pmeta'][ $post->ID ][ WPCPM_Enrollments::META_USERNAME ] );
			++$count;
		}
	}
	return array(
		'items_removed'  => $count > 0,
		'items_retained' => false,
		'messages'       => array(),
		'done'           => true,
	);
};
add_filter(
	'wp_privacy_personal_data_erasers',
	static function ( $erasers ) use ( $blank_usernames ) {
		$erasers['wpcpm-people'] = array(
			'eraser_friendly_name' => 'People',
			'callback'             => $blank_usernames,
		);
		return $erasers;
	},
	10
);

WPCPM_Grad_Snapshots::init();

$hooked = static function ( $tag ) {
	return array_map(
		static function ( $row ) {
			return array( $row[0], $row[1] ?? null );
		},
		$GLOBALS['actions'][ $tag ] ?? array()
	);
};

ck( 'init() registers the post type on init', $hooked( 'init' ), array( array( 10, array( 'WPCPM_Grad_Snapshots', 'register_post_type' ) ) ) );
ck( 'init() registers the routes on rest_api_init', $hooked( 'rest_api_init' ), array( array( 10, array( 'WPCPM_Grad_Snapshots', 'register_routes' ) ) ) );
ck(
	'init() adds the exporter at priority 10 and the eraser at priority 5, to the two privacy filters',
	array(
		array_map(
			static function ( $row ) {
				return array( $row[0], $row[2] );
			},
			$GLOBALS['filters']['wp_privacy_personal_data_exporters'] ?? array()
		),
		array_values(
			array_filter(
				array_map(
					static function ( $row ) {
						return array( $row[0], $row[2] );
					},
					$GLOBALS['filters']['wp_privacy_personal_data_erasers'] ?? array()
				),
				static function ( $row ) {
					return is_array( $row[1] );
				}
			)
		),
	),
	array(
		array( array( 10, array( 'WPCPM_Grad_Snapshots', 'register_exporter' ) ) ),
		array( array( 5, array( 'WPCPM_Grad_Snapshots', 'register_eraser' ) ) ),
	)
);

$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
$erasers   = apply_filters( 'wp_privacy_personal_data_erasers', array() );
ck(
	'the exporter and the eraser are named Post-graduation snapshots and call export() and erase()',
	array( $exporters[ WPCPM_Grad_Snapshots::PRIVACY_ID ] ?? null, $erasers[ WPCPM_Grad_Snapshots::PRIVACY_ID ] ?? null ),
	array(
		array(
			'exporter_friendly_name' => 'Post-graduation snapshots',
			'callback'               => array( 'WPCPM_Grad_Snapshots', 'export' ),
		),
		array(
			'eraser_friendly_name' => 'Post-graduation snapshots',
			'callback'             => array( 'WPCPM_Grad_Snapshots', 'erase' ),
		),
	)
);
ck( 'WordPress asks the snapshots\' eraser before the one that blanks the usernames', array_keys( $erasers ), array( WPCPM_Grad_Snapshots::PRIVACY_ID, 'wpcpm-people' ) );

WPCPM_Grad_Snapshots::register_post_type();
$type = $GLOBALS['post_types'][ WPCPM_Grad_Snapshots::POST_TYPE ] ?? array();
ck(
	'the post type is private everywhere: not public, no screen, no REST, not exported, no rewrite, a capability pair nobody holds',
	array(
		$type['public'] ?? null,
		$type['publicly_queryable'] ?? null,
		$type['show_ui'] ?? null,
		$type['show_in_menu'] ?? null,
		$type['show_in_rest'] ?? null,
		$type['can_export'] ?? null,
		$type['has_archive'] ?? null,
		$type['rewrite'] ?? null,
		$type['query_var'] ?? null,
		$type['capability_type'] ?? null,
		$type['map_meta_cap'] ?? null,
	),
	array( false, false, false, false, false, false, false, false, false, array( 'wpcpm_grad_snapshot', 'wpcpm_grad_snapshots' ), true )
);

WPCPM_Grad_Snapshots::register_routes();
$graduates_route = $GLOBALS['routes']['wpcpm/v1']['/graduates'] ?? array();
$snapshots_route = $GLOBALS['routes']['wpcpm/v1']['/snapshots'] ?? array();
ck(
	'the routes are GET /graduates, taking no argument, and POST /snapshots, both under wpcpm/v1',
	array( $graduates_route['methods'] ?? null, isset( $graduates_route['args'] ), $graduates_route['callback'] ?? null, $snapshots_route['methods'] ?? null, $snapshots_route['callback'] ?? null ),
	array( 'GET', false, array( 'WPCPM_Grad_Snapshots', 'rest_graduates' ), 'POST', array( 'WPCPM_Grad_Snapshots', 'rest_snapshot' ) )
);

// ---- The capability ------------------------------------------------------------------------

echo "\n=== The capability ===\n";

fresh();
$answers = array();
foreach ( array( '/graduates' => null, '/snapshots' => body() ) as $route => $payload ) {
	foreach ( array( 0, 7, 31, 61 ) as $user ) {
		$answers[ $route ][ $user ] = dispatch( $route, $user, $payload )->status;
	}
}
ck( 'GET /graduates: nobody 401, the Administrator 403, an account without the capability 403, the account with it 200', $answers['/graduates'], array( 0 => 401, 7 => 403, 31 => 403, 61 => 200 ) );
ck( 'POST /snapshots: nobody 401, the Administrator 403, an account without the capability 403, the account with it 201', $answers['/snapshots'], array( 0 => 401, 7 => 403, 31 => 403, 61 => 201 ) );

fresh();
dispatch( '/snapshots', 7, body() );
dispatch( '/snapshots', 31, body() );
dispatch( '/snapshots', 0, body() );
ck( 'a refused request writes nothing and reads nothing of the record', array( wpcpm_test_writes() === array_fill_keys( array_keys( wpcpm_test_writes() ), 0 ), snapshot_ids(), $GLOBALS['pqueries'], $GLOBALS['meta_reads'], $GLOBALS['primed'] ), array( true, array(), array(), array(), array() ) );

// ---- GET /graduates, on the site -----------------------------------------------------------

echo "\n=== GET /graduates, the site keeps the record ===\n";

fresh();
$GLOBALS['users'][61] = new WP_User( 61, 'Script Account', 'script@example.org', array() );
rec_enrollment( 11, array( 'key' => 'enrSITE0000000001', 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo@example.org', 'username' => 'zdzblo', 'track' => 'track-a', 'state' => 'graduated', 'graduation' => array( 'date' => '2026-06-15' ) ) );
rec_enrollment( 11, array( 'key' => 'enrSITE0000000002', 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo@example.org', 'username' => 'zdzblo', 'track' => 'track-b', 'state' => 'graduated', 'graduation' => array( 'date' => '2026-11-20' ) ) );
rec_enrollment( 12, array( 'key' => 'enrSITE0000000003', 'name' => 'Pădure Înaltă', 'email' => 'padure@example.org', 'username' => '', 'track' => 'track-a', 'state' => 'graduated', 'graduation' => array( 'date' => '2026-10-01' ) ) );
rec_enrollment( 13, array( 'key' => 'enrSITE0000000004', 'name' => '架空 花子', 'email' => 'kaku@example.org', 'username' => 'kakuu', 'track' => 'track-a', 'state' => 'graduated' ) );
rec_enrollment( 14, array( 'key' => 'enrSITE0000000005', 'name' => 'الواحة الخضراء', 'email' => 'oasis@example.org', 'username' => 'alwaha', 'track' => 'track-a', 'state' => 'graduated', 'graduation' => array( 'date' => '2026-09-09' ) ), WPCPM_People_Keys::STATUS_REMOVED );
rec_enrollment( 15, array( 'key' => 'enrSITE0000000006', 'name' => 'Student E', 'email' => 'e@example.org', 'username' => 'studente', 'track' => 'track-a', 'state' => 'enrolled', 'graduation' => array( 'date' => '2026-08-08' ) ) );
forget();

$answer = dispatch( '/graduates', 61 );
ck( 'with the record on the site the answer says record, counts two and lists the latest graduation of a username and the one with no date', $answer->data, array(
	'v'         => 1,
	'source'    => 'record',
	'count'     => 2,
	'graduates' => array(
		array( 'username' => 'zdzblo', 'month' => '2026-11', 'track' => 'track-b' ),
		array( 'username' => 'kakuu', 'month' => '', 'track' => 'track-a' ),
	),
) );
ck( 'the answer is 200 and may not be kept by a cache', array( $answer->status, $answer->headers ), array( 200, array( 'Cache-Control' => 'private, no-store' ) ) );
$text = json_encode( $answer->data, JSON_UNESCAPED_UNICODE );
ck( 'the JSON holds no at-sign, no key and no name', array( false !== strpos( $text, chr( 64 ) ), false !== strpos( $text, 'enrSITE' ), false !== strpos( $text, 'Łąkowe' ), false !== strpos( $text, '架空' ) ), array( false, false, false, false ) );
ck( 'the removed enrollment (alwaha), the one with no username, and the one still enrolled are not listed', cols( ( $answer->data['graduates'] ?? null ), 'username' ), array( 'zdzblo', 'kakuu' ) );
$enrollment_queries = queries_of( WPCPM_Enrollments::POST_TYPE );
ck( 'the enrollments are read in one query, naming the live statuses and the Graduated state, and primed once', array( count( $enrollment_queries ), $enrollment_queries[0]['post_status'] ?? null, $enrollment_queries[0]['meta_value'] ?? null, count( $GLOBALS['primed'] ) ), array( 1, WPCPM_Enrollments::READ_STATUSES, 'graduated', 1 ) );

// A tie on the date goes to the higher post ID.
fresh();
rec_enrollment( 11, array( 'key' => 'enrSITE0000000001', 'name' => 'Student A', 'email' => 'a@example.org', 'username' => 'tied', 'track' => 'track-a', 'state' => 'graduated', 'graduation' => array( 'date' => '2026-11-20' ) ) );
rec_enrollment( 11, array( 'key' => 'enrSITE0000000002', 'name' => 'Student A', 'email' => 'a@example.org', 'username' => 'tied', 'track' => 'track-b', 'state' => 'graduated', 'graduation' => array( 'date' => '2026-11-20' ) ) );
rec_enrollment( 12, array( 'key' => 'enrSITE0000000003', 'name' => 'Student B', 'email' => 'b@example.org', 'username' => 'dated', 'track' => 'track-a', 'state' => 'graduated', 'graduation' => array( 'date' => '2026-02-30' ) ) );
rec_enrollment( 12, array( 'key' => 'enrSITE0000000004', 'name' => 'Student B', 'email' => 'b@example.org', 'username' => 'dated', 'track' => 'track-b', 'state' => 'graduated', 'graduation' => array( 'date' => '2026-03-01' ) ) );
rec_enrollment( 13, array( 'key' => 'enrSITE0000000005', 'name' => 'Student C', 'email' => 'c@example.org', 'username' => 'nodayonly', 'track' => 'track-a', 'state' => 'graduated', 'graduation' => array( 'date' => '2026-02-30' ) ) );
rec_enrollment( 14, array( 'key' => 'enrSITE0000000006', 'name' => 'Student D', 'email' => 'd@example.org', 'username' => 'capitalg', 'track' => 'track-a', 'state' => 'Graduated', 'graduation' => array( 'date' => '2026-05-05' ) ) );
$answer = dispatch( '/graduates', 61 );
ck( 'the same graduation day goes to the higher post ID, and a date that is no day counts as no date and loses to a real one, whatever the ID', array_slice( ( $answer->data['graduates'] ?? array() ), 0, 2 ), array(
	array( 'username' => 'tied', 'month' => '2026-11', 'track' => 'track-b' ),
	array( 'username' => 'dated', 'month' => '2026-03', 'track' => 'track-b' ),
) );
ck( 'a graduate whose only date is no day (2026-02-30) is listed with no month', ( $answer->data['graduates'][2] ?? null ), array( 'username' => 'nodayonly', 'month' => '', 'track' => 'track-a' ) );
ck( 'an enrollment at state Graduated with a capital G is not a graduate, though the database matches it, and the count is three', array( cols( ( $answer->data['graduates'] ?? array() ), 'username' ), $answer->data['count'] ?? null ), array( array( 'tied', 'dated', 'nodayonly' ), 3 ) );

// ---- GET /graduates, the setting off -------------------------------------------------------

echo "\n=== GET /graduates, the setting off ===\n";

set_on_site( false );
forget();
$answer = dispatch( '/graduates', 61 );
ck( 'with the setting off the answer says copies, counts nothing and lists nobody', $answer->data, array( 'v' => 1, 'source' => 'copies', 'count' => 0, 'graduates' => array() ) );
ck( 'and keeps no cache', $answer->headers, array( 'Cache-Control' => 'private, no-store' ) );
ck( 'and nothing was read: no query of enrollments, no meta read', array( queries_of( WPCPM_Enrollments::POST_TYPE ), $GLOBALS['meta_reads'], $GLOBALS['primed'] ), array( array(), array(), array() ) );

// ---- POST /snapshots -----------------------------------------------------------------------

echo "\n=== POST /snapshots ===\n";

fresh();
$answer = dispatch( '/snapshots', 61, body( array( 'Snapshot' => 'sent text', 'WP Username' => ' ZDZBLO ' ) ) );
$ids    = snapshot_ids();
$post   = $ids ? $GLOBALS['posts'][ ( $ids[0] ?? 0 ) ] : null;
$row    = $ids ? ( $GLOBALS['pmeta'][ ( $ids[0] ?? 0 ) ][ private_const( 'META_ROW' ) ][0] ?? null ) : null;
ck( 'a new pair is stored: 201 and stored true', array( $answer->status, $answer->data ), array( 201, array( 'stored' => true ) ) );
ck( 'one private post of the type, titled with the pair\'s snapshot, written by nobody', array( count( $ids ), $post ? $post->post_type : null, $post ? $post->post_status : null, $post ? $post->post_title : null, $post ? $post->post_author : null ), array( 1, 'wpcpm_grad_snapshot', 'private', 'zdzblo 2026-12', '0' ) );
ck( 'its row holds the ten fields in the fixture\'s order, the username as taken and Snapshot written by the site whatever was sent', $row, array(
	'Snapshot'          => 'zdzblo 2026-12',
	'WP Username'       => 'zdzblo',
	'Snapshot Date'     => '2026-12-01',
	'Grad Date'         => '2026-11-20',
	'Grad Date Source'  => 'badge',
	'Months Since Grad' => 0,
	'Recent 30d'        => 3,
	'Recent 90d'        => 5,
	'Recent 365d'       => 12,
	'Track'             => 'track-b',
) );
ck( 'the keys of the row are the fixture\'s fields in the fixture\'s order', is_array( $row ) ? array_keys( $row ) : null, $fixture['snapshots_fields'] );
ck( 'its pair is the username, a bar and the month, written after the row', array( $GLOBALS['pmeta'][ ( $ids[0] ?? 0 ) ][ private_const( 'META_PAIR' ) ] ?? null, array_keys( $GLOBALS['pmeta'][ ( $ids[0] ?? 0 ) ] ?? array() ) ), array( array( 'zdzblo|2026-12' ), array( '_wpcpm_gsnap_row', '_wpcpm_gsnap_pair' ) ) );
ck( 'no history row, no email, no Airtable request', array( count( array_filter( $GLOBALS['posts'], static function ( $p ) { return 'wpcpm_audit_entry' === $p->post_type; } ) ), $GLOBALS['mails'], $GLOBALS['remote'] ), array( 0, array(), array() ) );

$answer = dispatch( '/snapshots', 61, body( array( 'Snapshot Date' => '2026-12-15', 'Recent 30d' => 9, 'Recent 90d' => 10, 'Recent 365d' => 40, 'Months Since Grad' => 1 ) ) );
$row    = $GLOBALS['pmeta'][ ( $ids[0] ?? 0 ) ][ private_const( 'META_ROW' ) ][0] ?? null;
ck( 'the same pair on another day of the month is replaced: 200 and replaced true', array( $answer->status, $answer->data ), array( 200, array( 'replaced' => true ) ) );
ck( 'still one post, and its counts and day are the new ones', array( count( snapshot_ids() ), $row['Snapshot Date'] ?? null, $row['Recent 30d'] ?? null, $row['Recent 90d'] ?? null, $row['Recent 365d'] ?? null, $row['Months Since Grad'] ?? null ), array( 1, '2026-12-15', 9, 10, 40, 1 ) );

$answer = dispatch( '/snapshots', 61, body( array( 'Snapshot Date' => '2026-12-15', 'Recent 30d' => 9, 'Recent 90d' => 10, 'Recent 365d' => 40, 'Months Since Grad' => 1 ) ) );
ck( 'the same body sent again is a replacement that changes nothing, still 200 and still one post', array( $answer->status, $answer->data, count( snapshot_ids() ) ), array( 200, array( 'replaced' => true ), 1 ) );

$answer = dispatch( '/snapshots', 61, body( array( 'Snapshot Date' => '2027-01-01' ) ) );
ck( 'the next month is a second post', array( $answer->status, count( snapshot_ids() ) ), array( 201, 2 ) );

$answer = dispatch( '/snapshots', 61, body( array( 'WP Username' => ' ZDZBLO ', 'Snapshot Date' => '2027-01-20', 'Recent 30d' => 1 ) ) );
ck( 'a padded, upper-case username is the same username: the pair is replaced, not added', array( $answer->status, count( snapshot_ids() ) ), array( 200, 2 ) );

$answer = dispatch( '/snapshots', 61, array( 'WP Username' => 'kakuu', 'Snapshot Date' => '2026-12-03' ) );
$stored = $GLOBALS['pmeta'][ max( snapshot_ids() ?: array( 0 ) ) ][ private_const( 'META_ROW' ) ][0] ?? null;
ck( 'a body with only the username and the day is stored, every other field null', array( $answer->status, is_array( $stored ) ? array_values( array_filter( $stored, static function ( $v ) { return null !== $v; } ) ) : null ), array( 201, array( 'kakuu 2026-12', 'kakuu', '2026-12-03' ) ) );

$answer = dispatch( '/snapshots', 61, body( array( 'WP Username' => 'kakuu', 'Snapshot Date' => '2026-12-04', 'Grad Date' => '', 'Grad Date Source' => '', 'Track' => '' ) ) );
ck( 'an empty grad date, source and track are allowed', $answer->status, 200 );

// A pair that differs only by letter case is another pair: the database finds it, the exact comparison does not.
fresh();
snapshot_post( 'ZDZBLO|2026-12', a_row( 'ZDZBLO', '2026-12' ) );
$answer = dispatch( '/snapshots', 61, body() );
ck( 'a stored pair that differs by letter case is not the pair: a second post is made, the first is left alone', array( $answer->status, count( snapshot_ids() ) ), array( 201, 2 ) );

foreach ( $fixture['snapshots_choices']['Grad Date Source'] as $choice ) {
	$answer = dispatch( '/snapshots', 61, body( array( 'WP Username' => 'choice-' . $choice, 'Grad Date Source' => $choice ) ) );
	ck( 'the source "' . $choice . '" is one of the fixture\'s choices', $answer->status, 201 );
}

// ---- The refusals ------------------------------------------------------------------------

echo "\n=== The refusals ===\n";

$refusals = array(
	'a key the site does not keep (Email)'              => array( body( array( 'Email' => 'zdzblo@example.org' ) ), 'wpcpm_snapshot_field', 'The snapshot has a field this site does not keep: Email.' ),
	'a username that is an address'                      => array( body( array( 'WP Username' => 'zdzblo@example.org' ) ), 'wpcpm_snapshot_username', 'The snapshot needs a WordPress.org username.' ),
	'a username of true'                                 => array( body( array( 'WP Username' => true ) ), 'wpcpm_snapshot_username', 'The snapshot needs a WordPress.org username.' ),
	'a username that is a number'                        => array( body( array( 'WP Username' => 12345 ) ), 'wpcpm_snapshot_username', 'The snapshot needs a WordPress.org username.' ),
	'a username of 61 characters'                        => array( body( array( 'WP Username' => str_repeat( 'a', 61 ) ) ), 'wpcpm_snapshot_username', 'The snapshot needs a WordPress.org username.' ),
	'no username'                                        => array( array_diff_key( body(), array( 'WP Username' => 1 ) ), 'wpcpm_snapshot_username', 'The snapshot needs a WordPress.org username.' ),
	'a day that is no day (2026-02-30)'                  => array( body( array( 'Snapshot Date' => '2026-02-30' ) ), 'wpcpm_snapshot_date', "Give the snapshot's date as YYYY-MM-DD." ),
	'a snapshot date in another shape'                   => array( body( array( 'Snapshot Date' => '2026-2-3' ) ), 'wpcpm_snapshot_date', "Give the snapshot's date as YYYY-MM-DD." ),
	'no snapshot date'                                   => array( array_diff_key( body(), array( 'Snapshot Date' => 1 ) ), 'wpcpm_snapshot_date', "Give the snapshot's date as YYYY-MM-DD." ),
	'a grad date that is no day'                         => array( body( array( 'Grad Date' => '20 November' ) ), 'wpcpm_snapshot_date', "Give the snapshot's date as YYYY-MM-DD." ),
	'a count of -1'                                      => array( body( array( 'Recent 30d' => -1 ) ), 'wpcpm_snapshot_number', 'A count must be a whole number of 0 or more.' ),
	'a count sent as text ("3")'                         => array( body( array( 'Recent 30d' => '3' ) ), 'wpcpm_snapshot_number', 'A count must be a whole number of 0 or more.' ),
	'a count with a fraction'                            => array( body( array( 'Recent 90d' => 2.5 ) ), 'wpcpm_snapshot_number', 'A count must be a whole number of 0 or more.' ),
	'a negative Months Since Grad'                       => array( body( array( 'Months Since Grad' => -3 ) ), 'wpcpm_snapshot_number', 'A count must be a whole number of 0 or more.' ),
	'a Recent 365d of true'                              => array( body( array( 'Recent 365d' => true ) ), 'wpcpm_snapshot_number', 'A count must be a whole number of 0 or more.' ),
	'a track in another shape ("Track A")'               => array( body( array( 'Track' => 'Track A' ) ), 'wpcpm_snapshot_field', 'The snapshot has a field this site does not keep: Track.' ),
	'a track of 41 characters'                           => array( body( array( 'Track' => str_repeat( 'a', 41 ) ) ), 'wpcpm_snapshot_field', 'The snapshot has a field this site does not keep: Track.' ),
	'a track with a trailing line break'                 => array( body( array( 'Track' => "track-b\n" ) ), 'wpcpm_snapshot_field', 'The snapshot has a field this site does not keep: Track.' ),
	'a grad date source that is not a choice'            => array( body( array( 'Grad Date Source' => 'guess' ) ), 'wpcpm_snapshot_field', 'The snapshot has a field this site does not keep: Grad Date Source.' ),
);
foreach ( $refusals as $label => $case ) {
	fresh();
	$answer = dispatch( '/snapshots', 61, $case[0] );
	ck( 'refused with 400: ' . $label, array( $answer->status, $answer->data ), array( 400, array( 'code' => $case[1], 'message' => $case[2] ) ) );
	ck( '    and nothing was written', array( wpcpm_test_writes() === array_fill_keys( array_keys( wpcpm_test_writes() ), 0 ), snapshot_ids() ), array( true, array() ) );
}

fresh();
$answer = dispatch( '/snapshots', 61, body( array( 'WP Username' => str_repeat( 'a', 60 ) ) ) );
ck( 'a username of 60 characters is taken', array( $answer->status, count( snapshot_ids() ) ), array( 201, 1 ) );

// The limit is measured on the username, not on the profile address it is typed as.
fresh();
$address = 'https://profiles.wordpress.org/' . str_repeat( 'a', 29 ) . '/';
$answer  = dispatch( '/snapshots', 61, body( array( 'WP Username' => $address ) ) );
ck( 'a profile address of ' . strlen( $address ) . ' characters with a short username is taken, stored under the username', array( strlen( $address ), $answer->status, count( snapshot_ids() ), $GLOBALS['pmeta'][ snapshot_ids()[0] ?? 0 ]['_wpcpm_gsnap_pair'][0] ?? null ), array( 61, 201, 1, str_repeat( 'a', 29 ) . '|2026-12' ) );

fresh();
$answer = dispatch( '/snapshots', 61, body( array( 'WP Username' => 'https://profiles.wordpress.org/' . str_repeat( 'a', 61 ) . '/' ) ) );
ck( 'a profile address whose username is 61 characters is refused with the username sentence', array( $answer->status, $answer->data, snapshot_ids() ), array( 400, array( 'code' => 'wpcpm_snapshot_username', 'message' => 'The snapshot needs a WordPress.org username.' ), array() ) );

fresh();
$answer = dispatch( '/snapshots', 61, array( 'a', 'b' ) );
ck( 'a body that is a list, not an object, is refused for its first key', array( $answer->status, $answer->data['code'] ?? null ), array( 400, 'wpcpm_snapshot_field' ) );
$answer = dispatch( '/snapshots', 61, null );
ck( 'a body with nothing in it asks for a username', array( $answer->status, $answer->data['code'] ?? null ), array( 400, 'wpcpm_snapshot_username' ) );

fresh();
$pair  = 'zdzblo|2026-12';
$token = WPCPM_Lock::take( 'wpcpm_people_snapshot_' . md5( $pair ), 30 );
$answer = dispatch( '/snapshots', 61, body() );
ck( 'the pair\'s lock held by another request: 409 and the sentence', array( $answer->status, $answer->data ), array( 409, array( 'code' => 'wpcpm_snapshot_busy', 'message' => 'Another request is writing this snapshot. Try again in a minute.' ) ) );
ck( 'nothing was written while it was held', array( wpcpm_test_writes() === array_fill_keys( array_keys( wpcpm_test_writes() ), 0 ), snapshot_ids() ), array( true, array() ) );
$other = dispatch( '/snapshots', 61, body( array( 'Snapshot Date' => '2027-01-02' ) ) );
ck( 'another pair is not held by it', $other->status, 201 );
WPCPM_Lock::release( 'wpcpm_people_snapshot_' . md5( $pair ), $token );
$answer = dispatch( '/snapshots', 61, body() );
ck( 'and the lock is let go after a write: the pair is written once the other request lets go', $answer->status, 201 );
$answer = dispatch( '/snapshots', 61, body() );
ck( 'the request\'s own lock is let go as well: the same pair again is a replacement, not a 409', $answer->status, 200 );
ck( 'the lock rows hold nothing once the requests are done', array_filter( array_keys( $GLOBALS['opts'] ), static function ( $name ) { return 0 === strpos( $name, 'wpcpm_people_snapshot_' ); } ), array() );

// A write refused.
fresh();
$GLOBALS['insert_fails'] = true;
$answer                  = dispatch( '/snapshots', 61, body() );
ck( 'a post the database refuses: 500 and the sentence', array( $answer->status, $answer->data ), array( 500, array( 'code' => 'wpcpm_snapshot_write', 'message' => 'The snapshot could not be written. Try again in a while.' ) ) );
ck( 'and the lock is let go after it', dispatch( '/snapshots', 61, body() )->status, 500 );

fresh();
$GLOBALS['meta_fails_key'] = private_const( 'META_ROW' );
$answer                    = dispatch( '/snapshots', 61, body() );
ck( 'a row the database refuses: 500', array( $answer->status, $answer->data['code'] ?? null ), array( 500, 'wpcpm_snapshot_write' ) );
$GLOBALS['meta_fails_key'] = '';
$found                     = get_posts( array( 'post_type' => WPCPM_Grad_Snapshots::POST_TYPE, 'post_status' => array( 'private' ), 'meta_key' => private_const( 'META_PAIR' ), 'meta_value' => 'zdzblo|2026-12', 'fields' => 'ids' ) );
ck( 'and the post it left has no pair, so no reader finds it by the pair', $found, array() );
$answer = dispatch( '/snapshots', 61, body() );
ck( 'the same snapshot sent again is stored whole', array( $answer->status, count( get_posts( array( 'post_type' => WPCPM_Grad_Snapshots::POST_TYPE, 'post_status' => array( 'private' ), 'meta_key' => private_const( 'META_PAIR' ), 'meta_value' => 'zdzblo|2026-12', 'fields' => 'ids' ) ) ) ), array( 201, 1 ) );

fresh();
$GLOBALS['meta_fails_key'] = private_const( 'META_PAIR' );
$answer                    = dispatch( '/snapshots', 61, body() );
ck( 'a pair the database refuses: 500', array( $answer->status, $answer->data['code'] ?? null ), array( 500, 'wpcpm_snapshot_write' ) );

fresh();
dispatch( '/snapshots', 61, body() );
$GLOBALS['meta_fails_key'] = private_const( 'META_ROW' );
$answer                    = dispatch( '/snapshots', 61, body( array( 'Recent 30d' => 99 ) ) );
ck( 'a replacement the database refuses: 500, and the old row is still there', array( $answer->status, $answer->data['code'] ?? null, $GLOBALS['pmeta'][ ( snapshot_ids()[0] ?? 0 ) ][ private_const( 'META_ROW' ) ][0]['Recent 30d'] ), array( 500, 'wpcpm_snapshot_write', 3 ) );

// A request cut short between the row and the pair.
fresh();
$GLOBALS['dies_at_key'] = private_const( 'META_ROW' );
$caught                 = false;
try {
	dispatch( '/snapshots', 61, body() );
} catch ( RuntimeException $e ) {
	$caught = true;
}
$found = get_posts( array( 'post_type' => WPCPM_Grad_Snapshots::POST_TYPE, 'post_status' => array( 'private' ), 'meta_key' => private_const( 'META_PAIR' ), 'meta_value' => 'zdzblo|2026-12', 'fields' => 'ids' ) );
ck( 'a request cut short at the row leaves no post the pair finds, and the lock it held runs out by itself', array( $caught, $found, isset( $GLOBALS['pmeta'][ ( snapshot_ids()[0] ?? 0 ) ][ private_const( 'META_PAIR' ) ] ) ), array( true, array(), false ) );

// ---- The setting off, the record frozen ---------------------------------------------------

echo "\n=== The mode and the freeze do not matter ===\n";

fresh();
set_on_site( false );
$answer = dispatch( '/snapshots', 61, body() );
ck( 'with the setting off the same POST is stored', array( $answer->status, $answer->data, count( snapshot_ids() ) ), array( 201, array( 'stored' => true ), 1 ) );
$answer = dispatch( '/snapshots', 61, body( array( 'Recent 30d' => 4 ) ) );
ck( 'and replaced', array( $answer->status, $answer->data, count( snapshot_ids() ) ), array( 200, array( 'replaced' => true ), 1 ) );

fresh();
WPCPM_People_Freeze::$asked = 0;
$answer                     = dispatch( '/snapshots', 61, body() );
ck( 'with the record frozen the same POST is stored, and the freeze was never asked', array( $answer->status, WPCPM_People_Freeze::$asked ), array( 201, 0 ) );
set_on_site( false );
$answer = dispatch( '/snapshots', 61, body( array( 'Snapshot Date' => '2027-02-02' ) ) );
ck( 'with the setting off and the record frozen as well', array( $answer->status, WPCPM_People_Freeze::$asked ), array( 201, 0 ) );

// ---- delete_all() ----------------------------------------------------------------------------

echo "\n=== delete_all() ===\n";

fresh();
dispatch( '/snapshots', 61, body() );
dispatch( '/snapshots', 61, body( array( 'Snapshot Date' => '2027-01-01' ) ) );
$half = wp_insert_post( array( 'post_type' => WPCPM_Grad_Snapshots::POST_TYPE, 'post_status' => 'private', 'post_title' => 'half 2026-12' ), true );
$draft = wp_insert_post( array( 'post_type' => WPCPM_Grad_Snapshots::POST_TYPE, 'post_status' => 'draft', 'post_title' => 'draft 2026-12' ), true );
$trash = wp_insert_post( array( 'post_type' => WPCPM_Grad_Snapshots::POST_TYPE, 'post_status' => 'trash', 'post_title' => 'trash 2026-12' ), true );
$GLOBALS['pmeta'][ $draft ]['_other'] = array( 'x' );
$bystander = rec_enrollment( 11, array( 'key' => 'enrSITE0000000001', 'name' => 'Student A', 'email' => 'a@example.org', 'username' => 'a', 'state' => 'graduated' ) );
$gone      = WPCPM_Grad_Snapshots::delete_all();
ck( 'delete_all() leaves no post of the type, a half-written one with no pair among them, a draft and one in the trash too', array( $gone, snapshot_ids() ), array( 5, array() ) );
ck( 'and takes their meta, and leaves an enrollment alone', array( isset( $GLOBALS['pmeta'][ $half ] ), isset( $GLOBALS['pmeta'][ $draft ] ), isset( $GLOBALS['posts'][ $bystander ] ) ), array( false, false, true ) );
ck( 'each was deleted for good', count( array_filter( $GLOBALS['calls'], static function ( $call ) { return 'wp_delete_post' === $call[0] && true === $call[1][1]; } ) ), 5 );

// ---- Export and erase ------------------------------------------------------------------------

echo "\n=== Export and erase ===\n";

/** The privacy data set: three people, their snapshots, and look-alikes of the first one's. */
function privacy_site() {
	fresh();
	// Account 51: its address in capitals, one enrollment of the account.
	$GLOBALS['users'][51] = new WP_User( 51, 'Zdzblo Lakowe', 'Zdzblo@Example.org', array() );
	// Account 71: an address the database matches to the same one by accent, which is another person's.
	$GLOBALS['users'][71] = new WP_User( 71, 'Accent Person', 'zdzblo@examplé.test', array() );
	// Account 62: kakuu's.
	$GLOBALS['users'][62] = new WP_User( 62, 'Kaku Hanako', 'kaku@example.org', array() );

	rec_enrollment( 51, array( 'key' => 'enrSITE0000000001', 'name' => 'Źdźbło Łąkowe', 'email' => 'Zdzblo@Example.org', 'username' => 'zdzblo', 'state' => 'graduated' ) );
	// Held by the address alone, no account, a second username.
	rec_enrollment( 0, array( 'key' => 'enrSITE0000000002', 'name' => 'Źdźbło Łąkowe', 'email' => 'ZDZBLO@Example.org ', 'username' => 'zdzblo-two', 'state' => 'enrolled' ) );
	rec_enrollment( 62, array( 'key' => 'enrSITE0000000003', 'name' => '架空 花子', 'email' => 'kaku@example.org', 'username' => 'kakuu', 'state' => 'graduated' ) );
	rec_enrollment( 71, array( 'key' => 'enrSITE0000000004', 'name' => 'Accent Person', 'email' => 'zdzblo@examplé.test', 'username' => 'accent-user', 'state' => 'graduated' ) );
	// Held by an address that differs from the asked one by a letter, with no account.
	rec_enrollment( 0, array( 'key' => 'enrSITE0000000005', 'name' => 'Student Z', 'email' => 'zdzblo@example.com', 'username' => 'other-domain', 'state' => 'graduated' ) );
	// A removed enrollment of the account: its snapshots are the person's too.
	rec_enrollment( 51, array( 'key' => 'enrSITE0000000006', 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo@example.org', 'username' => 'removed-name', 'state' => 'graduated' ), WPCPM_People_Keys::STATUS_REMOVED );
	// A live enrollment of the account stored at an address the account no longer has: only the account query finds it.
	rec_enrollment( 51, array( 'key' => 'enrSITE0000000009', 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo-old@example.org', 'username' => 'zdzblo-acct', 'state' => 'graduated' ) );
	// An enrollment held by the address in another live account's name, and one held by an account that is gone.
	$GLOBALS['users'][90] = new WP_User( 90, 'Other Person', 'other@example.org', array() );
	rec_enrollment( 90, array( 'key' => 'enrSITE0000000007', 'name' => 'Other Person', 'email' => 'zdzblo@example.org', 'username' => 'other-persons', 'state' => 'graduated' ) );
	rec_enrollment( 95, array( 'key' => 'enrSITE0000000008', 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo@example.org', 'username' => 'gone-holder', 'state' => 'graduated' ) );

	$ids                = array();
	$ids['zdzblo']      = snapshot_post( 'zdzblo|2026-12', a_row( 'zdzblo', '2026-12', array( 'Snapshot Date' => '2026-12-15', 'Grad Date' => '2026-11-20', 'Grad Date Source' => 'badge', 'Months Since Grad' => 0, 'Recent 30d' => 3, 'Recent 90d' => 5, 'Recent 365d' => 12 ) ) );
	$ids['two']         = snapshot_post( 'zdzblo-two|2027-01', a_row( 'zdzblo-two', '2027-01', array( 'Track' => '<b>track</b>' ) ) );
	$ids['kakuu']       = snapshot_post( 'kakuu|2026-12', a_row( 'kakuu', '2026-12' ) );
	$ids['look_prefix'] = snapshot_post( 'zdzblo2|2026-12', a_row( 'zdzblo2', '2026-12' ) );
	$ids['look_inside'] = snapshot_post( 'xzdzblo|2026-12', a_row( 'xzdzblo', '2026-12' ) );
	$ids['look_case']   = snapshot_post( 'ZDZBLO|2026-11', a_row( 'ZDZBLO', '2026-11' ) );
	$ids['accent']      = snapshot_post( 'accent-user|2026-12', a_row( 'accent-user', '2026-12' ) );
	$ids['domain']      = snapshot_post( 'other-domain|2026-12', a_row( 'other-domain', '2026-12' ) );
	$ids['removed']     = snapshot_post( 'removed-name|2026-12', a_row( 'removed-name', '2026-12' ) );
	$ids['other']       = snapshot_post( 'other-persons|2026-12', a_row( 'other-persons', '2026-12' ) );
	$ids['gone']        = snapshot_post( 'gone-holder|2026-12', a_row( 'gone-holder', '2026-12', array( 'Snapshot Date' => '2026-12-02' ) ) );
	// The earliest of the person's snapshots is the last post made, so the day and the post ID disagree.
	$ids['early']       = snapshot_post( 'zdzblo|2026-10', a_row( 'zdzblo', '2026-10' ) );
	// The live enrollment of the account at another address: the latest of the person's snapshots.
	$ids['acct']        = snapshot_post( 'zdzblo-acct|2027-02', a_row( 'zdzblo-acct', '2027-02' ) );

	return $ids;
}

/** The row's ten fields as an export item holds them, null ones left out. */
function item_fields( array $item ) {
	$names = array();
	foreach ( $item['data'] as $field ) {
		$names[] = $field['name'];
	}
	return $names;
}

$ids = privacy_site();
forget();
$out   = WPCPM_Grad_Snapshots::export( 'zdzblo@example.org' );
$read_enrollments = count( queries_of( WPCPM_Enrollments::POST_TYPE ) );
$read_primed      = count( $GLOBALS['primed'] );
$items = $out['data'] ?? array();
$mine  = array();
foreach ( array( 'early', 'removed', 'gone', 'zdzblo', 'two', 'acct' ) as $name ) {
	$mine[] = 'wpcpm-grad-snapshots-' . $ids[ $name ];
}
ck( 'the export gives the person\'s snapshots, a removed enrollment\'s, a gone account\'s and a live enrollment of the account at another address among them, by their snapshot date and not by their post, and not kakuu\'s, another live account\'s nor a look-alike\'s', cols( $items, 'item_id' ), $mine );
ck( 'and says it is done', $out['done'] ?? null, true );
ck( 'each item names the group and its label', array( $items[3]['group_id'] ?? null, $items[3]['group_label'] ?? null ), array( 'wpcpm-grad-snapshots', 'Post-graduation snapshots' ) );
ck(
	'an item holds the fields of its row by the fixture\'s names, in order, a null one left out',
	$items[3]['data'] ?? null,
	array(
		array( 'name' => 'Snapshot', 'value' => 'zdzblo 2026-12' ),
		array( 'name' => 'WP Username', 'value' => 'zdzblo' ),
		array( 'name' => 'Snapshot Date', 'value' => '2026-12-15' ),
		array( 'name' => 'Grad Date', 'value' => '2026-11-20' ),
		array( 'name' => 'Grad Date Source', 'value' => 'badge' ),
		array( 'name' => 'Months Since Grad', 'value' => '0' ),
		array( 'name' => 'Recent 30d', 'value' => '3' ),
		array( 'name' => 'Recent 90d', 'value' => '5' ),
		array( 'name' => 'Recent 365d', 'value' => '12' ),
		array( 'name' => 'Track', 'value' => 'track-a' ),
	)
);
ck( 'the second item leaves its null fields out, and a value goes through esc_html()', array( item_fields( $items[4] ?? array( 'data' => array() ) ), $items[4]['data'][ count( $items[4]['data'] ?? array() ) - 1 ]['value'] ?? null ), array( array( 'Snapshot', 'WP Username', 'Snapshot Date', 'Track' ), '&lt;b&gt;track&lt;/b&gt;' ) );
ck( 'the exporter is asked with the address in capitals and padded, and finds the same', cols( WPCPM_Grad_Snapshots::export( "  ZDZBLO@example.ORG " )['data'], 'item_id' ), cols( $items, 'item_id' ) );
ck( 'the account\'s enrollments and the address\'s are read in one query each, primed, and the snapshots are read by pair', array( $read_enrollments, $read_primed >= 2 ), array( 2, true ) );
ck( 'the look-alikes, an address that differs by its domain and an enrollment another live account holds are not exported either', array_diff( cols( $items, 'item_id' ), $mine ), array() );
ck( 'the snapshot of the enrollment another live account holds, stored at the address, is not in the export', in_array( 'wpcpm-grad-snapshots-' . $ids['other'], cols( $items, 'item_id' ), true ), false );

// The person's only enrollment is removed: its snapshots are still the person's to export and to erase.
fresh();
$GLOBALS['users'] = array( 52 => new WP_User( 52, 'Gone Name', 'gone@example.org', array() ) );
// One is the account's under another address, one is held by the address alone, one is both.
rec_enrollment( 52, array( 'key' => 'enrSITE0000000003', 'name' => 'Student C', 'email' => 'gone@example.org', 'username' => 'gonename', 'state' => 'graduated' ), WPCPM_People_Keys::STATUS_REMOVED );
rec_enrollment( 52, array( 'key' => 'enrSITE0000000004', 'name' => 'Student C', 'email' => 'gone-old@example.org', 'username' => 'gone-by-account', 'state' => 'graduated' ), WPCPM_People_Keys::STATUS_REMOVED );
rec_enrollment( 0, array( 'key' => 'enrSITE0000000005', 'name' => 'Student C', 'email' => 'gone@example.org', 'username' => 'gone-by-address', 'state' => 'graduated' ), WPCPM_People_Keys::STATUS_REMOVED );
$removed_only = array(
	snapshot_post( 'gonename|2026-10', a_row( 'gonename', '2026-10' ) ),
	snapshot_post( 'gone-by-account|2026-10', a_row( 'gone-by-account', '2026-10' ) ),
	snapshot_post( 'gone-by-address|2026-10', a_row( 'gone-by-address', '2026-10' ) ),
);
ck( 'the snapshots of removed enrollments are exported, whether the account or the address finds them', count( WPCPM_Grad_Snapshots::export( 'gone@example.org' )['data'] ), 3 );
ck( 'and erased', array( WPCPM_Grad_Snapshots::erase( 'gone@example.org' )['items_removed'], snapshot_ids() ), array( true, array() ) );

// An enrollment stored at the address but held by another live account is that account's: neither exported nor erased.
fresh();
$GLOBALS['users'] = array(
	51 => new WP_User( 51, 'Zdzblo', 'zdzblo@example.org', array() ),
	90 => new WP_User( 90, 'Other Person', 'other@example.org', array() ),
);
rec_enrollment( 51, array( 'key' => 'enrSITE0000000001', 'name' => 'Student A', 'email' => 'zdzblo@example.org', 'username' => 'zdzblo', 'state' => 'graduated' ) );
rec_enrollment( 90, array( 'key' => 'enrSITE0000000002', 'name' => 'Student B', 'email' => 'zdzblo@example.org', 'username' => 'otherperson', 'state' => 'graduated' ) );
rec_enrollment( 90, array( 'key' => 'enrSITE0000000003', 'name' => 'Student B', 'email' => 'zdzblo@example.org', 'username' => 'otherremoved', 'state' => 'graduated' ), WPCPM_People_Keys::STATUS_REMOVED );
$mine_post  = snapshot_post( 'zdzblo|2026-12', a_row( 'zdzblo', '2026-12' ) );
$other_post = snapshot_post( 'otherperson|2026-12', a_row( 'otherperson', '2026-12' ) );
$other_gone = snapshot_post( 'otherremoved|2026-12', a_row( 'otherremoved', '2026-12' ) );
ck( 'the export gives none of the snapshots of another live account\'s enrollments, removed or not', cols( WPCPM_Grad_Snapshots::export( 'zdzblo@example.org' )['data'], 'item_id' ), array( 'wpcpm-grad-snapshots-' . $mine_post ) );
WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
ck( 'the eraser deletes none of them, and the person\'s own is gone', array( isset( $GLOBALS['posts'][ $other_post ] ), isset( $GLOBALS['posts'][ $other_gone ] ), isset( $GLOBALS['posts'][ $mine_post ] ) ), array( true, true, false ) );
// With no account of the address at all, the same enrollment is still the other account's.
fresh();
$GLOBALS['users'] = array( 90 => new WP_User( 90, 'Other Person', 'other@example.org', array() ) );
rec_enrollment( 90, array( 'key' => 'enrSITE0000000002', 'name' => 'Student B', 'email' => 'nobody@example.org', 'username' => 'otherperson', 'state' => 'graduated' ) );
$other_post = snapshot_post( 'otherperson|2026-12', a_row( 'otherperson', '2026-12' ) );
ck( 'with no account of the address, an enrollment another live account holds is still not read', array( WPCPM_Grad_Snapshots::export( 'nobody@example.org' )['data'], WPCPM_Grad_Snapshots::erase( 'nobody@example.org' )['items_removed'], isset( $GLOBALS['posts'][ $other_post ] ) ), array( array(), false, true ) );
$GLOBALS['users'] = array();
$ids              = privacy_site();
forget();

// An account the database matches to the address by its accents is another person: its enrollment and its snapshots
// are neither exported nor erased, though it is the only account the address finds.
fresh();
$GLOBALS['users'] = array( 71 => new WP_User( 71, 'Accent Person', 'zdzblo@examplé.test', array() ) );
rec_enrollment( 71, array( 'key' => 'enrSITE0000000004', 'name' => 'Accent Person', 'email' => 'zdzblo@examplé.test', 'username' => 'accent-user', 'state' => 'graduated' ) );
$accent = snapshot_post( 'accent-user|2026-12', a_row( 'accent-user', '2026-12' ) );
ck( 'an account whose address only the database matches (by accent) is not the person: nothing is exported', WPCPM_Grad_Snapshots::export( 'zdzblo@example.org' ), array( 'data' => array(), 'done' => true ) );
ck( 'and nothing is erased', array( WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' )['items_removed'], isset( $GLOBALS['posts'][ $accent ] ) ), array( false, true ) );
ck( 'while its own address finds it', cols( WPCPM_Grad_Snapshots::export( 'zdzblo@examplé.test' )['data'], 'item_id' ), array( 'wpcpm-grad-snapshots-' . $accent ) );
$GLOBALS['users'] = array();
$ids              = privacy_site();
forget();

$kakuu = WPCPM_Grad_Snapshots::export( 'kaku@example.org' );
ck( 'another person\'s address exports that person\'s snapshot alone', cols( $kakuu['data'], 'item_id' ), array( 'wpcpm-grad-snapshots-' . $ids['kakuu'] ) );

forget();
$nobody = WPCPM_Grad_Snapshots::export( 'zdzblo@example.or' );
ck( 'an address no account and no enrollment holds gives nothing, done, checking only durable retry markers', array( $nobody, count( queries_of( WPCPM_Grad_Snapshots::POST_TYPE ) ), queries_of( WPCPM_Grad_Snapshots::POST_TYPE )[0]['meta_key'] ?? '' ), array( array( 'data' => array(), 'done' => true ), 1, private_const( 'META_ERASING' ) ) );
forget();
$empty = WPCPM_Grad_Snapshots::export( '' );
ck( 'an empty address gives nothing and reads nothing at all', array( $empty, $GLOBALS['pqueries'], $GLOBALS['meta_reads'] ), array( array( 'data' => array(), 'done' => true ), array(), array() ) );
forget();
$bad = WPCPM_Grad_Snapshots::export( 'not an address' );
ck( 'an address that is none gives nothing and reads nothing', array( $bad, $GLOBALS['pqueries'] ), array( array( 'data' => array(), 'done' => true ), array() ) );

set_on_site( false );
ck( 'the export is the same with the setting off', cols( WPCPM_Grad_Snapshots::export( 'zdzblo@example.org' )['data'], 'item_id' ), cols( $items, 'item_id' ) );
set_on_site( true );

// Paging.
fresh();
$GLOBALS['users'][81] = new WP_User( 81, 'Pager', 'pager@example.org', array() );
rec_enrollment( 81, array( 'key' => 'enrSITE0000000001', 'name' => 'Pager', 'email' => 'pager@example.org', 'username' => 'pager', 'state' => 'graduated' ) );
for ( $i = 1; $i <= 51; $i++ ) {
	$month = sprintf( '%04d-%02d', 2020 + intdiv( $i - 1, 12 ), ( ( $i - 1 ) % 12 ) + 1 );
	snapshot_post( 'pager|' . $month, a_row( 'pager', $month ) );
}
$page_one = WPCPM_Grad_Snapshots::export( 'pager@example.org', 1 );
$page_two = WPCPM_Grad_Snapshots::export( 'pager@example.org', 2 );
ck( 'fifty snapshots a page: the first page is full and not done, the second holds the last and is done', array( count( $page_one['data'] ), $page_one['done'], count( $page_two['data'] ), $page_two['done'] ), array( 50, false, 1, true ) );
ck( 'the pages follow the snapshot date, so the last page holds the latest month', array( $page_two['data'][0]['data'][2]['value'] ?? null, $page_one['data'][0]['data'][2]['value'] ?? null ), array( '2024-03-01', '2020-01-01' ) );

// Erase.
$ids = privacy_site();
forget();
$erased = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
ck( 'the eraser answers items removed, none retained, no message, done', $erased, array( 'items_removed' => true, 'items_retained' => false, 'messages' => array(), 'done' => true ) );
ck( 'the six snapshots of the person are gone, a removed enrollment\'s and a gone account\'s among them, and every other snapshot, kakuu\'s, another live account\'s and the look-alikes\' among them, is still there', array_values( array_diff( array_values( $ids ), snapshot_ids() ) ), array( $ids['zdzblo'], $ids['two'], $ids['removed'], $ids['gone'], $ids['early'], $ids['acct'] ) );
ck( 'each went for good, with its meta', array( count( array_filter( $GLOBALS['calls'], static function ( $call ) { return 'wp_delete_post' === $call[0] && true === $call[1][1]; } ) ), isset( $GLOBALS['pmeta'][ $ids['zdzblo'] ] ) ), array( 6, false ) );
$again = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
ck( 'erased again, nothing is removed', $again, array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true ) );
$empty = WPCPM_Grad_Snapshots::erase( '' );
ck( 'an empty address erases nothing', $empty['items_removed'], false );
$nobody = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.or' );
ck( 'an address nobody holds erases nothing', array( $nobody['items_removed'], count( snapshot_ids() ) ), array( false, 7 ) );
set_on_site( false );
$ids2 = privacy_site();
set_on_site( false );
$erased = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
ck( 'the eraser runs with the setting off as well', array( $erased['items_removed'], count( snapshot_ids() ) ), array( true, 7 ) );
ck( 'and under the freeze: it never asks it', WPCPM_People_Freeze::$asked, 0 );
set_on_site( true );

// A delete refused.
$ids = privacy_site();
$GLOBALS['delete_refused'] = array( $ids['two'] );
$erased                    = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
ck( 'a delete WordPress refuses keeps that post: removed true for the other, retained true, and the sentence', $erased, array(
	'items_removed'  => true,
	'items_retained' => true,
	'messages'       => array( 'A snapshot could not be deleted just now. Run the erasure again.' ),
	'done'           => true,
) );
ck( 'the refused one is still there, the other is gone', array( isset( $GLOBALS['posts'][ $ids['two'] ] ), isset( $GLOBALS['posts'][ $ids['zdzblo'] ] ) ), array( true, false ) );
$GLOBALS['delete_refused'] = array( $ids['two'] );
$erased                    = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
ck( 'run again with the refusal still on, nothing went and one was retained', array( $erased['items_removed'], $erased['items_retained'], count( $erased['messages'] ) ), array( false, true, 1 ) );
$GLOBALS['delete_refused'] = array();
$erased                    = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
ck( 'and once WordPress lets the delete through, the run that follows removes it', array( $erased['items_removed'], $erased['items_retained'], isset( $GLOBALS['posts'][ $ids['two'] ] ) ), array( true, false, false ) );

// In WordPress's order.
$ids     = privacy_site();
$erasers = apply_filters( 'wp_privacy_personal_data_erasers', array() );
foreach ( $erasers as $eraser ) {
	call_user_func( $eraser['callback'], 'zdzblo@example.org', 1 );
}
ck( 'run in WordPress\'s order, the snapshots go before the usernames are blanked', array( isset( $GLOBALS['posts'][ $ids['zdzblo'] ] ), isset( $GLOBALS['posts'][ $ids['two'] ] ), isset( $GLOBALS['posts'][ $ids['kakuu'] ] ) ), array( false, false, true ) );

// The order matters: the same two erasers the other way round find nothing to erase.
$ids = privacy_site();
call_user_func( $blank_usernames, 'zdzblo@example.org', 1 );
$late = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
ck( 'proof that the order matters: once the usernames are blanked, the eraser finds none of the snapshots', array( $late['items_removed'], isset( $GLOBALS['posts'][ $ids['zdzblo'] ] ) ), array( false, true ) );

// Nothing leaves the site.
ck( 'no email and no Airtable request in any of it', array( $GLOBALS['mails'], $GLOBALS['remote'] ), array( array(), array() ) );

// Fix 8: refused deletion retry after usernames are blanked (F3), and unfinished snapshots (F4).
$ids = privacy_site();
$GLOBALS['delete_refused'] = array( $ids['two'] );
foreach ( apply_filters( 'wp_privacy_personal_data_erasers', array() ) as $eraser ) {
	call_user_func( $eraser['callback'], 'zdzblo@example.org', 1 );
}
$f8_retry = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
ck( 'F3 refused snapshot is still reported retained after the later eraser blanks usernames', $f8_retry['items_retained'], true );
ck( 'F3 refused snapshot remains exportable after usernames are blanked', in_array( 'wpcpm-grad-snapshots-' . $ids['two'], cols( WPCPM_Grad_Snapshots::export( 'zdzblo@example.org' )['data'], 'item_id' ), true ), true );
$GLOBALS['delete_refused'] = array();
$f8_retry = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
$f8_again = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
ck( 'F3 retry removes the refused snapshot after usernames are blanked', array( $f8_retry['items_removed'], $f8_retry['items_retained'], isset( $GLOBALS['posts'][ $ids['two'] ] ), $f8_again['items_removed'], $f8_again['items_retained'] ), array( true, false, false, false, false ) );

$ids      = privacy_site();
$f8_lname = private_const( 'LOCK_PREFIX' ) . md5( 'zdzblo-two|2027-01' );
$f8_ltok  = WPCPM_Lock::take( $f8_lname, 30 );
foreach ( apply_filters( 'wp_privacy_personal_data_erasers', array() ) as $eraser ) {
	call_user_func( $eraser['callback'], 'zdzblo@example.org', 1 );
}
WPCPM_Lock::release( $f8_lname, $f8_ltok );
$f8_busy_retry = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
ck( 'F3 busy snapshot lock keeps its retry marker after usernames are blanked', array( $f8_busy_retry['items_removed'], isset( $GLOBALS['posts'][ $ids['two'] ] ) ), array( true, false ) );

privacy_site();
$GLOBALS['dies_at_key'] = private_const( 'META_PAIR' );
try {
	dispatch( '/snapshots', 61, body( array( 'Snapshot Date' => '2028-03-01' ) ) );
} catch ( RuntimeException $e ) {
	// The inserted post has its row and insertion marker, but no final pair.
}
$f8_orphan_pair = max( snapshot_ids() );
$f8_exp_pair    = WPCPM_Grad_Snapshots::export( 'zdzblo@example.org' );
$f8_has_pair    = in_array( 'wpcpm-grad-snapshots-' . $f8_orphan_pair, cols( $f8_exp_pair['data'], 'item_id' ), true );
WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
ck( 'F4 unfinished snapshot stopped before pair write is exported and erased through its insertion marker', array( isset( $GLOBALS['pmeta'][ $f8_orphan_pair ][ private_const( 'META_PAIR' ) ] ), $f8_has_pair, isset( $GLOBALS['posts'][ $f8_orphan_pair ] ) ), array( false, true, false ) );

privacy_site();
$GLOBALS['dies_at_key'] = private_const( 'META_ROW' );
try {
	dispatch( '/snapshots', 61, body( array( 'Snapshot Date' => '2028-03-01' ) ) );
} catch ( RuntimeException $e ) {
	// The inserted post has neither row nor final pair.
}
$f8_orphan_row = max( snapshot_ids() );
$f8_exp_row    = WPCPM_Grad_Snapshots::export( 'zdzblo@example.org' );
$f8_has_row    = in_array( 'wpcpm-grad-snapshots-' . $f8_orphan_row, cols( $f8_exp_row['data'], 'item_id' ), true );
WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
ck( 'F4 unfinished snapshot stopped before row write is exported and erased through its insertion marker', array( $f8_has_row, isset( $GLOBALS['posts'][ $f8_orphan_row ] ) ), array( true, false ) );

privacy_site();
$GLOBALS['meta_fails_key'] = private_const( 'META_PAIR' );
$f8_from_pair              = $GLOBALS['next_id'];
$f8_ans_pair               = dispatch( '/snapshots', 61, body( array( 'Snapshot Date' => '2028-03-01' ) ) );
$GLOBALS['meta_fails_key'] = private_const( 'META_ROW' );
$f8_from_row               = $GLOBALS['next_id'];
$f8_ans_row                = dispatch( '/snapshots', 61, body( array( 'Snapshot Date' => '2028-04-01' ) ) );
$GLOBALS['meta_fails_key'] = '';
ck( 'F4 refused snapshot creation cleans up its unfinished post', array( $f8_ans_pair->status, isset( $GLOBALS['posts'][ $f8_from_pair ] ), $f8_ans_row->status, isset( $GLOBALS['posts'][ $f8_from_row ] ) ), array( 500, false, 500, false ) );

// Fix 9, finding 8: the post a busy pair's own write deletes between the eraser's read and its mark leaves no row.
$ids     = privacy_site();
$f9_lock = private_const( 'LOCK_PREFIX' ) . md5( 'zdzblo-two|2027-01' );
$f9_tok  = WPCPM_Lock::take( $f9_lock, 30 );
$f9_two  = $ids['two'];
$GLOBALS['before_add_meta'] = static function ( $id, $key ) use ( $f9_two ) {
	if ( $f9_two === $id && private_const( 'META_ERASING' ) === $key ) {
		// store() was refused a write and deleted its own unfinished post, as WordPress deletes one: with its meta.
		unset( $GLOBALS['posts'][ $id ], $GLOBALS['pmeta'][ $id ] );
	}
};
$f9_busy = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
$GLOBALS['before_add_meta'] = null;
WPCPM_Lock::release( $f9_lock, $f9_tok );
ck(
	'F9 finding 8: a mark added after the busy pair\'s own delete is taken away again, so no row on no post keeps the address, and the gone post is not retained',
	array( $GLOBALS['pmeta'][ $f9_two ] ?? array(), $f9_busy['items_removed'], $f9_busy['items_retained'] ),
	array( array(), true, false )
);

// A mark the database refuses: under the pair's lock the delete still goes; a busy pair is retained as before.
$ids                       = privacy_site();
$GLOBALS['meta_fails_key'] = private_const( 'META_ERASING' );
$f9_refused                = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
$ids                       = privacy_site();
$f9_tok                    = WPCPM_Lock::take( $f9_lock, 30 );
$GLOBALS['meta_fails_key'] = private_const( 'META_ERASING' );
$f9_refused_busy           = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
$GLOBALS['meta_fails_key'] = '';
WPCPM_Lock::release( $f9_lock, $f9_tok );
ck(
	'F9 finding 8: a refused mark still lets the delete go under the pair\'s lock, and a busy pair is retained',
	array( $f9_refused['items_removed'], $f9_refused['items_retained'], $f9_refused_busy['items_retained'], isset( $GLOBALS['posts'][ $ids['two'] ] ) ),
	array( true, false, true, true )
);

// Fix 9, finding 9: a filter that lets a post of another type into the query never sends it to the permanent delete.
$ids                       = privacy_site();
$f9_foreign                = new WP_Post();
$f9_foreign->ID            = $GLOBALS['next_id']++;
$f9_foreign->post_type     = 'post';
$f9_foreign->post_status   = 'private';
$f9_foreign->post_title    = 'Another plugin\'s post';
$f9_foreign->post_excerpt  = 'zdzblo|2026-09';
$GLOBALS['posts'][ $f9_foreign->ID ] = $f9_foreign;
$GLOBALS['let_through']    = array( $f9_foreign->ID );
$f9_typed                  = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
$GLOBALS['let_through']    = array();
ck(
	'F9 finding 9: a post of another type the query lets through is neither marked nor deleted, and the person\'s snapshots still go',
	array( isset( $GLOBALS['posts'][ $f9_foreign->ID ] ), in_array( array( 'wp_delete_post', array( $f9_foreign->ID, true ) ), $GLOBALS['calls'], true ), $GLOBALS['pmeta'][ $f9_foreign->ID ] ?? array(), $f9_typed['items_removed'], $f9_typed['items_retained'], count( snapshot_ids() ) ),
	array( true, false, array(), true, false, 7 )
);

// Fix 10, new finding 6 (a): store()'s own delete read the post's meta rows before a busy erasure's mark went in, so
// it deleted the post and left the mark on no post, where no query finds it. Once nothing is retained, it goes.
$ids                       = privacy_site();
$f10_tok                   = WPCPM_Lock::take( $f9_lock, 30 );
$f10_two                   = $ids['two'];
$f10_first                 = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
$f10_mark                  = $GLOBALS['pmeta'][ $f10_two ][ private_const( 'META_ERASING' ) ] ?? array();
$GLOBALS['pmeta'][ $f10_two ] = array( private_const( 'META_ERASING' ) => $f10_mark );
unset( $GLOBALS['posts'][ $f10_two ] );
WPCPM_Lock::release( $f9_lock, $f10_tok );
// Another person's mark on no post, and another key's row holding the address, are not this erasure's.
$GLOBALS['pmeta'][9999] = array(
	private_const( 'META_ERASING' ) => array( 'someone.else@example.org' ),
	'_another_key'                  => array( 'zdzblo@example.org' ),
);
$f10_second = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
ck(
	'F10 new finding 6: a mark left on no post by store()\'s own delete is deleted once nothing is retained; another address\'s mark and another key stay',
	array( $f10_first['items_retained'], $f10_mark, $f10_second['items_retained'], $GLOBALS['pmeta'][ $f10_two ] ?? array(), $GLOBALS['pmeta'][9999] ),
	array( true, array( 'zdzblo@example.org' ), false, array(), array( private_const( 'META_ERASING' ) => array( 'someone.else@example.org' ), '_another_key' => array( 'zdzblo@example.org' ) ) )
);

// While a snapshot is retained, the marks stay: the retry finds the post by its mark.
$ids        = privacy_site();
$f10_tok    = WPCPM_Lock::take( $f9_lock, 30 );
$f10_busy   = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
WPCPM_Lock::release( $f9_lock, $f10_tok );
ck(
	'F10 new finding 6: while a busy snapshot is retained its mark is kept for the retry',
	array( $f10_busy['items_retained'], $GLOBALS['pmeta'][ $ids['two'] ][ private_const( 'META_ERASING' ) ] ?? array() ),
	array( true, array( 'zdzblo@example.org' ) )
);

// Fix 10, new finding 6 (b): the read that checks the post after the mark fails. The post is not taken as gone: a busy
// pair is retained with its mark, and under the pair's lock the delete goes.
$ids                         = privacy_site();
$f10_tok                     = WPCPM_Lock::take( $f9_lock, 30 );
$f10_two                     = $ids['two'];
$GLOBALS['before_add_meta']  = static function ( $id, $key ) use ( $f10_two ) {
	if ( $f10_two === $id && private_const( 'META_ERASING' ) === $key ) {
		$GLOBALS['post_read_fails'] = $id;
	}
};
$f10_failed_busy             = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
$GLOBALS['before_add_meta']  = null;
WPCPM_Lock::release( $f9_lock, $f10_tok );
ck(
	'F10 new finding 6: a failed read after a busy pair\'s mark retains the snapshot and keeps the mark',
	array( $f10_failed_busy['items_retained'], isset( $GLOBALS['posts'][ $f10_two ] ), $GLOBALS['pmeta'][ $f10_two ][ private_const( 'META_ERASING' ) ] ?? array() ),
	array( true, true, array( 'zdzblo@example.org' ) )
);
$ids                        = privacy_site();
$f10_two                    = $ids['two'];
$GLOBALS['before_add_meta'] = static function ( $id, $key ) use ( $f10_two ) {
	if ( $f10_two === $id && private_const( 'META_ERASING' ) === $key ) {
		$GLOBALS['post_read_fails'] = $id;
	}
};
$f10_failed                 = WPCPM_Grad_Snapshots::erase( 'zdzblo@example.org' );
$GLOBALS['before_add_meta'] = null;
ck(
	'F10 new finding 6: a failed read after the mark, under the pair\'s lock, still sends the post to the delete',
	array( $f10_failed['items_removed'], $f10_failed['items_retained'], isset( $GLOBALS['posts'][ $f10_two ] ), in_array( array( 'wp_delete_post', array( $f10_two, true ) ), $GLOBALS['calls'], true ) ),
	array( true, false, false, true )
);

printf( "\n%s (%d checks)\n", $fails ? $fails . ' FAILED' : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
