<?php
/**
 * Feedback form 3 on the record: what `WPCPM_Student_Graduation` does with the setting off, under the freeze and once
 * the site keeps the students' record.
 *
 * What each block pins, and why:
 *
 * - **Off and not frozen.** A recording of `form_finished()`'s Airtable requests, the account's meta it writes, the
 *   roster row it touches and the audit rows it writes, for `set`, `owed` and `not-in-base`, taken on the code as it
 *   was before the record could be kept on the site, is pinned here as literal text; `owing()` and `retry()` answer as
 *   they did. With the setting off nothing a person meets changes.
 * - **Frozen.** Feedback form 3 is refused by its own save under the freeze, so `form_finished()` is not reached from
 *   the form; as a writer of the record it still guards itself, with the setting off and with it on (the moment
 *   between the switch's last two steps): no request, no history row, no move, the answer `frozen`. With the setting
 *   off it writes no meta at all. With it on, the answers of a save that passed the door before a freeze began are
 *   written, so the send is kept on the account, and the daily run makes the move once, after the freeze is lifted.
 *   `retry()` answers the freeze's refusal. `owing()` is a read and answers as before.
 * - **Site mode.** The student's current enrollment moves to Pending graduation through
 *   `WPCPM_Enrollment_States::move()`, on the `student` ground when the student sent the form and on `manager` when
 *   an Administrator saved it for them, with no Airtable request and no owed stamp on the account. A second send
 *   answers `already-set`; a current enrollment that is not Enrolled, or none, answers `not-track`. A move refused (the
 *   person's lock held) is tried once more at `shutdown`: made there, one history row of the move and none of the
 *   refusal; refused again, `owed` and one `enrollment_changed` row on the `system` ground that names no person.
 *   `owing()` is empty with no query, `retry()` answers `array()`, `on_track()` reads the record.
 * - **Once a program, in site mode too.** Every move the site makes stamps the account (`META_SET`) with the keys the
 *   copies' stamp has, its `report` and `track` read from the program row before the move, and `blocks()` is asked
 *   before a move: a student an Administrator put back on the same enrollment and track is not moved again by the
 *   same form finished once more, while another track or a new enrollment is moved.
 * - **The keys.** `rows_of()` reads a roster row keyed by the site's own enrollment key as it reads an Airtable ID,
 *   padded or not.
 *
 * The record's classes are the real ones (the enrollment store, the states, the person's lock, the audit log, the
 * freeze, the people door, the students and mentors syncs, the roster index and the Airtable client), over stand-ins
 * of the posts, their meta, the query, the options table, the accounts and the HTTP layer. The feedback save is stood
 * in by calling `form_finished()` as `WPCPM_Student_Feedback::handle_save()` calls it, after the answers are saved.
 *
 * Run from the plugin root:  php bin/test-enrollment-graduation.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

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
$GLOBALS['umeta_log']     = array();
$GLOBALS['users']         = array();
$GLOBALS['uqueries']      = array();
$GLOBALS['posts']         = array();
$GLOBALS['pmeta']         = array();
$GLOBALS['post_statuses'] = array();
$GLOBALS['actions']       = array();
$GLOBALS['hooks']         = array();
$GLOBALS['filters']       = array();
$GLOBALS['sent']          = array();
$GLOBALS['queue']         = array();
$GLOBALS['uid']           = 0;

class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data( $code = '' ) { return $this->data; }
}

class WP_User {
	public $ID           = 0;
	public $display_name = '';
	public $user_email   = '';
	public $user_login   = '';
	public $roles        = array();
	public function __construct( $id = 0, $name = '', $email = '' ) {
		$this->ID           = (int) $id;
		$this->display_name = $name;
		$this->user_email   = $email;
		$this->user_login   = 'student' . (int) $id;
	}
	public function exists() { return $this->ID > 0; }
}

class WP_Post {
	public $ID           = 0;
	public $post_type    = 'post';
	public $post_status  = 'draft';
	public $post_title   = '';
	public $post_author  = '0';
	public $post_content = '';
}

function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function _x( $s, $c, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $s, $p = null ) { return (string) $s; }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_slash( $v ) { return is_array( $v ) ? array_map( 'wp_slash', $v ) : ( is_string( $v ) ? addslashes( $v ) : $v ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function stripslashes_deep( $v ) { return wp_unslash( $v ); }
function absint( $v ) { return abs( (int) $v ); }
function wp_json_encode( $v, $o = 0 ) { return json_encode( $v, $o ); }
function wp_date( $format, $timestamp = null, $zone = null ) {
	$date = new DateTime( '@' . ( null === $timestamp ? time() : (int) $timestamp ) );
	$date->setTimezone( $zone instanceof DateTimeZone ? $zone : new DateTimeZone( 'UTC' ) );
	return $date->format( $format );
}
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function is_email( $s ) { return false !== strpos( (string) $s, chr( 64 ) ); }
function remove_accents( $s ) { return (string) $s; }
function trailingslashit( $s ) { return rtrim( (string) $s, '/\\' ) . '/'; }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/\\' ); }
function add_query_arg( $k, $v = null, $url = '' ) {
	if ( is_array( $k ) ) {
		$url   = (string) $v;
		$pairs = $k;
	} else {
		$pairs = array( $k => $v );
	}
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $pairs );
}

/** The hooks: a filter runs what is hooked; an action added is kept, so a check can fire `shutdown` itself. */
function add_filter( $tag, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['filters'][ $tag ][] = $callback;
	return true;
}
function apply_filters( $tag, $value, ...$rest ) {
	foreach ( isset( $GLOBALS['filters'][ $tag ] ) ? $GLOBALS['filters'][ $tag ] : array() as $callback ) {
		$value = call_user_func( $callback, $value, ...$rest );
	}
	return $value;
}
function add_action( $tag, $callback = null, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][ $tag ][] = $callback;
	return true;
}
function do_action( $tag, ...$args ) {
	$GLOBALS['actions'][] = array_merge( array( $tag ), $args );
	// A check can play what a listener elsewhere would do at the moment of an action (`on_action`).
	if ( isset( $GLOBALS['on_action'] ) && is_callable( $GLOBALS['on_action'] ) ) {
		call_user_func( $GLOBALS['on_action'], $tag, $args );
	}
}

// ---- The cron: what is scheduled, and every call that schedules or clears ------------------------------------------

$GLOBALS['cron']       = array();
$GLOBALS['cron_calls'] = array();
function wp_next_scheduled( $hook, $args = array() ) {
	$GLOBALS['cron_calls'][] = array( 'next', $hook );
	return isset( $GLOBALS['cron'][ $hook ] ) ? $GLOBALS['cron'][ $hook ]['at'] : false;
}
function wp_schedule_event( $at, $recurrence, $hook, $args = array(), $wp_error = false ) {
	$GLOBALS['cron_calls'][]   = array( 'schedule', (int) $at, $recurrence, $hook );
	$GLOBALS['cron'][ $hook ] = array( 'at' => (int) $at, 'every' => $recurrence );
	return true;
}
function wp_schedule_single_event( $at, $hook, $args = array(), $wp_error = false ) {
	$GLOBALS['cron_calls'][]   = array( 'single', (int) $at, $hook );
	$GLOBALS['cron'][ $hook ] = array( 'at' => (int) $at, 'every' => false );
	return true;
}
function wp_clear_scheduled_hook( $hook, $args = array(), $wp_error = false ) {
	$GLOBALS['cron_calls'][] = array( 'clear', $hook );
	unset( $GLOBALS['cron'][ $hook ] );
	return 1;
}
/** What core does at the end of the request: run every callback added to `shutdown`, once, and forget them. */
function wpcpm_test_shutdown() {
	$callbacks                   = isset( $GLOBALS['hooks']['shutdown'] ) ? $GLOBALS['hooks']['shutdown'] : array();
	$GLOBALS['hooks']['shutdown'] = array();
	$answers                     = array();
	foreach ( $callbacks as $callback ) {
		$answers[] = wpcpm_test_shutdown_answer( $callback );
	}
	return $answers;
}
/**
 * The answer of one shutdown callback. The plugin's own callback answers nothing (an action's callback has no answer to
 * give), so the answer the checks read is the one of the method it calls, `settle_at_shutdown()`, taken with the
 * arguments the callback was made with.
 *
 * @param callable $callback The callback.
 * @return mixed
 */
function wpcpm_test_shutdown_answer( $callback ) {
	if ( $callback instanceof Closure ) {
		$vars = ( new ReflectionFunction( $callback ) )->getStaticVariables();
		if ( array( 'student_id', 'actor_id', 'ground' ) === array_keys( $vars ) ) {
			$method = new ReflectionMethod( 'WPCPM_Student_Graduation', 'settle_at_shutdown' );
			$method->setAccessible( true );
			return $method->invoke( null, $vars['student_id'], $vars['actor_id'], $vars['ground'] );
		}
	}
	return call_user_func( $callback );
}

// ---- The options table, which the person's lock writes through $wpdb --------------------------------------------

function get_option( $key, $fallback = false ) {
	$GLOBALS['opt_reads'][] = $key;
	return array_key_exists( $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $key ] : $fallback; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['opts'][ $key ] = $value; return true; }
function add_option( $key, $value = '', $deprecated = '', $autoload = null ) {
	if ( array_key_exists( $key, $GLOBALS['opts'] ) ) {
		return false;
	}
	$GLOBALS['opts'][ $key ] = $value;
	return true;
}
function delete_option( $key ) { unset( $GLOBALS['opts'][ $key ] ); return true; }
function get_transient( $key ) { return array_key_exists( 'T_' . $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ 'T_' . $key ] : false; }
function set_transient( $key, $value, $expires = 0 ) { $GLOBALS['opts'][ 'T_' . $key ] = $value; return true; }
function delete_transient( $key ) { unset( $GLOBALS['opts'][ 'T_' . $key ] ); return true; }
function wp_cache_get_last_changed( $group ) { return '0.1'; }

require_once __DIR__ . '/stubs/options-lock-wpdb.php';

/**
 * The options table of the lock, with one more door: a check can play another request once, just before the next lock
 * is taken, which is the moment `move()` begins. The door is handed the statement, so it can wait for one lock's.
 */
class WPCPM_Test_Graduation_Wpdb extends WPCPM_Test_Options_Wpdb {
	public $take_hook = null;

	public function query( $sql ) {
		if ( is_callable( $this->take_hook ) && 0 === strpos( (string) $sql, 'INSERT IGNORE' ) ) {
			$hook            = $this->take_hook;
			$this->take_hook = null;
			$hook( $sql );
		}

		return parent::query( $sql );
	}
}

$GLOBALS['wpdb'] = new WPCPM_Test_Graduation_Wpdb();

// ---- The accounts ---------------------------------------------------------------------------------------------------

/** Every write to an account's meta, in order: the recording reads it. */
function get_user_meta( $id, $key = '', $single = false ) {
	$value = isset( $GLOBALS['umeta'][ (int) $id ] ) && array_key_exists( $key, $GLOBALS['umeta'][ (int) $id ] ) ? $GLOBALS['umeta'][ (int) $id ][ $key ] : null;
	if ( null === $value ) {
		return $single ? '' : array();
	}
	return $single ? $value : array( $value );
}
function update_user_meta( $id, $key, $value ) {
	$GLOBALS['umeta_keys_ever'][ $key ] = true;
	$GLOBALS['umeta_log'][]               = array( 'update', (int) $id, $key, wp_unslash( $value ) );
	$GLOBALS['umeta'][ (int) $id ][ $key ] = wp_unslash( $value );
	return true;
}
function add_user_meta( $id, $key, $value, $unique = false ) { return update_user_meta( $id, $key, $value ); }
function delete_user_meta( $id, $key, $value = '' ) {
	$GLOBALS['umeta_log'][] = array( 'delete', (int) $id, $key );
	$had                    = isset( $GLOBALS['umeta'][ (int) $id ] ) && array_key_exists( $key, $GLOBALS['umeta'][ (int) $id ] );
	unset( $GLOBALS['umeta'][ (int) $id ][ $key ] );
	return $had;
}
function get_userdata( $id ) { return isset( $GLOBALS['users'][ (int) $id ] ) ? $GLOBALS['users'][ (int) $id ] : false; }
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( ( 'id' === $field && $user->ID === (int) $value ) || ( 'email' === $field && $user->user_email === $value ) ) {
			return $user;
		}
	}
	return false;
}
/** The users query, by a meta key that exists: every query recorded, so a check can say none was made. */
function get_users( $args = array() ) {
	$GLOBALS['uqueries'][] = $args;
	$found                 = array();
	foreach ( $GLOBALS['users'] as $user ) {
		if ( isset( $args['meta_key'] ) && ! ( isset( $GLOBALS['umeta'][ $user->ID ] ) && array_key_exists( $args['meta_key'], $GLOBALS['umeta'][ $user->ID ] ) ) ) {
			continue;
		}
		$found[] = $user;
	}
	return $found;
}
function cache_users( $ids ) {}

// ---- The posts, their meta and the query, as bin/test-enrollment-states.php keeps them --------------------------

function register_post_type( $type, $args = array() ) {}
function register_post_status( $status, $args = array() ) { $GLOBALS['post_statuses'][ $status ] = $args; }
function update_meta_cache( $type, $ids ) {}
function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {}
function get_post_time( $format, $gmt = false, $post = null, $translate = false ) { return 1764000000 + (int) ( is_object( $post ) ? $post->ID : $post ); }

function wp_insert_post( $postarr, $wp_error = false ) {
	// A row type the database refuses once (`fail_type`), and from then on a meta key it refuses (`fail_meta_then`).
	if ( ! empty( $GLOBALS['fail_type'] ) && $GLOBALS['fail_type'] === ( $postarr['post_type'] ?? '' ) ) {
		$GLOBALS['fail_type'] = '';
		$GLOBALS['fail_meta'] = $GLOBALS['fail_meta_then'] ?? '';
		return $wp_error ? new WP_Error( 'db_insert_error', 'refused' ) : 0;
	}
	$postarr                  = wp_unslash( $postarr );
	$GLOBALS['posts_next_id'] = isset( $GLOBALS['posts_next_id'] ) ? $GLOBALS['posts_next_id'] : 100;
	$id                       = $GLOBALS['posts_next_id']++;
	$post                     = new WP_Post();
	foreach ( array( 'post_type', 'post_status', 'post_title', 'post_content' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$post->$field = $postarr[ $field ];
		}
	}
	$post->ID                = $id;
	$post->post_author       = isset( $postarr['post_author'] ) ? (string) (int) $postarr['post_author'] : '0';
	$GLOBALS['posts'][ $id ] = $post;
	return $id;
}
// The words set as the insert sets them: since eraser fix 7 a history row's are written by an update, after the key
// that lists the row.
function wp_update_post( $postarr, $wp_error = false ) {
	$postarr = wp_unslash( $postarr );
	if ( isset( $postarr['post_content'], $GLOBALS['posts'][ (int) ( $postarr['ID'] ?? 0 ) ] ) ) {
		$GLOBALS['posts'][ (int) $postarr['ID'] ]->post_content = $postarr['post_content'];
	}
	return (int) ( $postarr['ID'] ?? 0 );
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
function wpcpm_test_as_meta( $value ) {
	if ( is_array( $value ) ) {
		return $value;
	}
	return is_bool( $value ) ? ( $value ? '1' : '' ) : ( null === $value ? '' : (string) $value );
}
function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	$rows = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();
	return $single ? ( empty( $rows ) ? '' : $rows[0] ) : $rows;
}
function update_post_meta( $id, $key, $value ) {
	if ( ! empty( $GLOBALS['fail_meta'] ) && $GLOBALS['fail_meta'] === $key ) {
		return false;
	}
	$value = wpcpm_test_as_meta( wp_unslash( $value ) );
	$rows  = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();
	if ( 1 === count( $rows ) && serialize( $rows[0] ) === serialize( $value ) ) {
		return false;
	}
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value );
	return true;
}
function add_post_meta( $id, $key, $value, $unique = false ) {
	$GLOBALS['pmeta'][ (int) $id ][ $key ][] = wpcpm_test_as_meta( wp_unslash( $value ) );
	return true;
}
function delete_post_meta( $id, $key, $value = '' ) {
	if ( ! empty( $GLOBALS['fail_meta'] ) && $GLOBALS['fail_meta'] === $key ) {
		return false;
	}
	$had = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	return $had;
}
function get_posts( $args = array() ) {
	$GLOBALS['pqueries'][] = $args;
	$asks_day              = isset( $args['meta_query'] ) && false !== strpos( serialize( $args['meta_query'] ), '_wpcpm_enr_graduates_on' );
	// The graduation day's query made to fail (`fail_due`), or another request played just after it (`after_due`).
	if ( $asks_day && ! empty( $GLOBALS['fail_due'] ) ) {
		throw new RuntimeException( 'The days could not be read.' );
	}
	// A query of a post type the database cannot answer (`fail_query`): the history's reader made to fail.
	if ( ! empty( $GLOBALS['fail_query'] ) && $GLOBALS['fail_query'] === ( $args['post_type'] ?? '' ) ) {
		throw new RuntimeException( 'The history could not be read.' );
	}
	$known = array_merge( array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit' ), array_keys( $GLOBALS['post_statuses'] ) );
	$out   = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) {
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
		$pairs = isset( $args['meta_key'] ) ? array( array( 'key' => $args['meta_key'], 'value' => $args['meta_value'] ?? '' ) ) : array();
		foreach ( isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array() as $clause ) {
			if ( is_array( $clause ) && isset( $clause['key'] ) ) {
				$pairs[] = $clause;
			}
		}
		$holds = true;
		foreach ( $pairs as $pair ) {
			$found = false;
			foreach ( get_post_meta( $post->ID, $pair['key'], false ) as $have ) {
				// A list of values, as IN compares them.
				if ( isset( $pair['compare'] ) && 'IN' === $pair['compare'] ) {
					if ( is_scalar( $have ) && in_array( (string) $have, (array) $pair['value'], true ) ) {
						$found = true;
					}
					continue;
				}
				// A day compared as the database compares a DATE: on or before the day asked.
				if ( isset( $pair['compare'] ) && '<=' === $pair['compare'] ) {
					if ( is_scalar( $have ) && '' !== (string) $have && strcmp( (string) $have, (string) $pair['value'] ) <= 0 ) {
						$found = true;
					}
					continue;
				}
				if ( is_scalar( $have ) && '' !== (string) $have && 0 === strcasecmp( (string) $have, (string) ( $pair['value'] ?? '' ) ) ) {
					$found = true;
				}
			}
			$holds = $holds && $found;
		}
		if ( $holds ) {
			$out[] = $post;
		}
	}
	$newest_first = isset( $args['orderby'] ) && is_array( $args['orderby'] ) && 'DESC' === ( $args['orderby']['date'] ?? '' );
	usort(
		$out,
		static function ( $a, $b ) use ( $newest_first ) {
			return $newest_first ? $b->ID - $a->ID : $a->ID - $b->ID;
		}
	);
	if ( isset( $args['numberposts'] ) && (int) $args['numberposts'] > 0 ) {
		$out = array_slice( $out, 0, (int) $args['numberposts'] );
	}
	if ( $asks_day && isset( $GLOBALS['after_due'] ) && is_callable( $GLOBALS['after_due'] ) ) {
		call_user_func( $GLOBALS['after_due'] );
	}
	return 'ids' === ( $args['fields'] ?? '' ) ? array_map( static function ( $post ) { return $post->ID; }, $out ) : $out;
}

// ---- The HTTP layer: every request recorded and answered from a queue; an empty queue throws ------------------

function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['sent'][] = array( 'url' => $url, 'args' => $args );
	if ( empty( $GLOBALS['queue'] ) ) {
		throw new Exception( 'wp_remote_request() called with nothing queued: ' . $url );
	}
	return array_shift( $GLOBALS['queue'] );
}
function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) ? ( $r['response']['code'] ?? 200 ) : 0; }
function wp_remote_retrieve_body( $r ) { return is_array( $r ) ? ( $r['body'] ?? '' ) : ''; }
function wp_remote_retrieve_header( $r, $h ) { return ''; }

/** A canned answer of Airtable's, in the shape `wp_remote_request()` returns. */
function response( $code, array $body = array() ) {
	return array( 'response' => array( 'code' => $code ), 'headers' => array(), 'body' => json_encode( $body ) );
}

require_once __DIR__ . '/stubs/compiled-seeds.php';
require_once __DIR__ . '/stubs/erasure-mark.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-language.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-views.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-students.php';
// The whole rebuild of the views runs for real in the daily run: the readers it calls.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-directory.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries-added.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-wporg-profile.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-mentor-checker-profile.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-graduation.php';

WPCPM_Tracks::init();
wpcpm_seed_compiled_options( $GLOBALS['opts'] );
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

// ---- The program's people ------------------------------------------------------------------------------------------

define( 'STUDENT', 61 );
define( 'SENT_KEY', 'wpcpm_student_pending_sent' );
define( 'SET_KEY', 'wpcpm_student_pending_set' );
define( 'DAILY_NOTE', 'Feedback form 3 was sent earlier; the daily run made the move.' );
define( 'ADMIN', 7 );
define( 'HERE', 'recINSTITUTION001' );
define( 'STUDENTS_ROW', 'recSTUDENTROW0001' );

$GLOBALS['users'][ STUDENT ] = new WP_User( STUDENT, 'Źdźbło Łąkowe', 'zdzblo.lakowe' . chr( 64 ) . 'example.edu' );
$GLOBALS['users'][ ADMIN ]   = new WP_User( ADMIN, 'Administrator A', 'administrator' . chr( 64 ) . 'example.org' );

$GLOBALS['opts']['wpcpm_settings'] = array(
	'api_token'      => 'pat-test',
	'base_id'        => 'appTest',
	'feedback_table' => 'tblFeedback',
	'students_table' => 'tblStudents',
);

/** Turn the setting on or off, the one way `WPCPM_People::on_site()` reads it. */
function set_on_site( $on ) {
	$GLOBALS['opts']['wpcpm_settings']['people_on_site'] = (bool) $on;
}

/** Freeze the record, or lift the freeze, as the option the freeze keeps says it. */
function set_frozen( $on ) {
	if ( $on ) {
		$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => time() - 600, 'until' => gmmktime( 2, 0, 0, 12, 28, 2026 ), 'by' => 0, 'moved' => 0 );
		return;
	}
	unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
}

/** Every number that is a time made of the clock, as `T`, so a recording reads the same on any day. */
function untimed( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'untimed', $value );
	}
	return ( is_int( $value ) || is_float( $value ) ) && $value > 1000000000 ? 'T' : $value;
}

/** The audit rows of the program's own work (`record_program()`), as kind, subject, actor, ground, message and data. */
function program_rows() {
	$out = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( 'wpcpm_audit_entry' !== $post->post_type ) {
			continue;
		}
		$out[] = array(
			get_post_meta( $post->ID, WPCPM_Institution_Audit::META_KIND, true ),
			get_post_meta( $post->ID, WPCPM_Institution_Audit::META_SUBJECT, true ),
			(int) get_post_meta( $post->ID, WPCPM_Institution_Audit::META_ACTOR, true ),
			get_post_meta( $post->ID, WPCPM_Institution_Audit::META_GROUND, true ),
			$post->post_content,
			get_post_meta( $post->ID, WPCPM_Institution_Audit::META_DATA, true ),
		);
	}
	return $out;
}

/**
 * The world of a student on a track with the setting off: the program row the students sync keeps, one Students row
 * on the roster, the account's stamps cleared, nothing sent and nothing written yet.
 */
function off_world() {
	$GLOBALS['umeta'][ STUDENT ] = array(
		WPCPM_Students_Sync::META_PROGRAM => array(
			'email'     => 'zdzblo.lakowe' . chr( 64 ) . 'example.edu',
			'name'      => 'Źdźbło Łąkowe',
			'program'   => 'In Sensei',
			'record_id' => 'recREPORTROW00001',
		),
	);
	$GLOBALS['opts']['wpcpm_roster_counts']    = array( 'v' => 4, 'read' => 1700000000, 'institutions' => array( HERE => array() ), 'reconciliation' => array() );
	$GLOBALS['opts'][ 'wpcpm_roster_' . HERE ] = array( 'v' => 4, 'read' => 1700000000, 'rows' => array( STUDENTS_ROW => array( 'record_id' => STUDENTS_ROW, 'name' => 'Źdźbło Łąkowe', 'status' => 'In Sensei', 'institution' => HERE, 'user_id' => STUDENT, 'reports' => array(), 'touched' => 0 ) ) );
	$GLOBALS['opts']['wpcpm_roster_unlinked']  = array( 'v' => 4, 'read' => 1700000000, 'rows' => array() );
	$GLOBALS['posts']     = array_filter( $GLOBALS['posts'], static function ( $p ) { return 'wpcpm_audit_entry' !== $p->post_type; } );
	$GLOBALS['sent']      = array();
	$GLOBALS['umeta_log'] = array();
	$GLOBALS['uqueries']  = array();
}

/** The live read of the Students row, saying `$status`. */
function students_read( $status ) {
	return response( 200, array( 'id' => STUDENTS_ROW, 'fields' => array( 'Status' => $status, 'Email' => 'zdzblo.lakowe' . chr( 64 ) . 'example.edu' ) ) );
}

/**
 * Finish Feedback form 3 with the setting off, over the world above, and say everything that left or changed: the
 * answer, each request (method, address, body), each write to the account's meta, the roster row's status and the
 * audit rows.
 *
 * @param int   $actor Who saved the form.
 * @param array $queue Airtable's answers, in order.
 * @return array
 */
function off_recording( $actor, array $queue ) {
	off_world();
	$GLOBALS['queue'] = $queue;
	$answer           = WPCPM_Student_Graduation::form_finished( STUDENT, $actor );
	return untimed(
		array(
			'answer'   => $answer,
			'requests' => array_map(
				static function ( $s ) {
					return array( $s['args']['method'] ?? 'GET', $s['url'], isset( $s['args']['body'] ) ? json_decode( $s['args']['body'], true ) : null );
				},
				$GLOBALS['sent']
			),
			'meta'     => $GLOBALS['umeta_log'],
			'roster'   => $GLOBALS['opts'][ 'wpcpm_roster_' . HERE ]['rows'][ STUDENTS_ROW ]['status'],
			'audit'    => program_rows(),
			'left'     => count( $GLOBALS['queue'] ),
		)
	);
}


echo "=== With the setting off and nothing frozen: as before ===\n";

/** A recording as text, as `json_encode()` writes it here, so a pin below reads as what left the site. */
function as_text( $value ) {
	return json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
}

/** Airtable's answer to the status write. */
function students_written() {
	return response( 200, array( 'records' => array( array( 'id' => STUDENTS_ROW, 'fields' => array( 'Status' => 'Pending graduation' ) ) ) ) );
}

// Taken on the code as it stood before the setting could be on, and pinned as it printed: the same requests, the same
// writes to the account, the same roster row and the same audit row, for each of the three answers.
$rec_set  = off_recording( STUDENT, array( students_read( 'In Sensei' ), students_written() ) );
$rec_none = off_recording( STUDENT, array( students_read( 'Graduate' ) ) );
$rec_owed = off_recording( ADMIN, array( response( 404, array( 'error' => 'NOT_FOUND' ) ) ) );

ck( 'off, set: the Students row read and written, the account stamped, the roster row and the audit row as before', as_text( $rec_set ), '{"answer":"set","requests":[["GET","https://api.airtable.com/v0/appTest/tblStudents/recSTUDENTROW0001",null],["PATCH","https://api.airtable.com/v0/appTest/tblStudents",{"records":[{"id":"recSTUDENTROW0001","fields":{"Status":"Pending graduation"}}]}]],"meta":[["update",61,"wpcpm_student_pending_set",{"at":"T","finished":"T","by":61,"as":"student","records":["recSTUDENTROW0001"],"via":"form","report":"recREPORTROW00001","track":"In Sensei"}],["delete",61,"wpcpm_student_pending_owed"],["update",61,"wpcpm_student_course","In Sensei"],["update",61,"wpcpm_student_pending_since",{"at":"T","before":false}]],"roster":"Pending graduation","audit":[["student_pending","recSTUDENTROW0001",61,"system","Status: In Sensei to Pending graduation.",{"field":"Status","from":"In Sensei","to":"Pending graduation","students_record":"recSTUDENTROW0001","as":"student"}]],"left":0}' );
ck( 'off, not-in-base: the row read, nothing written but the roster row\'s status read now', as_text( $rec_none ), '{"answer":"not-in-base","requests":[["GET","https://api.airtable.com/v0/appTest/tblStudents/recSTUDENTROW0001",null]],"meta":[],"roster":"Graduate","audit":[],"left":0}' );
ck( 'off, owed: a row that could not be read is a debt on the account, saved by an Administrator, as before', as_text( $rec_owed ), '{"answer":"owed","requests":[["GET","https://api.airtable.com/v0/appTest/tblStudents/recSTUDENTROW0001",null]],"meta":[["update",61,"wpcpm_student_pending_owed",{"at":"T","by":7,"as":"administrator","reason":"Airtable request failed (HTTP 404): NOT_FOUND","tried":"T","kind":"retry","report":"recREPORTROW00001","track":"In Sensei"}]],"roster":"In Sensei","audit":[],"left":0}' );

$GLOBALS['uqueries'] = array();
ck( 'off: owing() lists the debt, from one query of the accounts', array( as_text( untimed( WPCPM_Student_Graduation::owing() ) ), count( $GLOBALS['uqueries'] ) ), array( '{"61":{"at":"T","by":7,"as":"administrator","reason":"Airtable request failed (HTTP 404): NOT_FOUND","tried":"T","kind":"retry","report":"recREPORTROW00001","track":"In Sensei"}}', 1 ) );
ck( 'off: on_track() reads the program row the students sync keeps', array( WPCPM_Student_Graduation::on_track( STUDENT ), WPCPM_Student_Graduation::on_track( ADMIN ) ), array( true, false ) );

$GLOBALS['umeta_log'] = array();
$GLOBALS['sent']      = array();
$GLOBALS['queue']     = array( students_read( 'In Sensei' ), students_written() );
$rec_retry            = untimed(
	array(
		'answer'   => WPCPM_Student_Graduation::retry( STUDENT, array( STUDENTS_ROW => 'In Sensei' ), true ),
		'requests' => count( $GLOBALS['sent'] ),
		'meta'     => $GLOBALS['umeta_log'],
		'audit'    => program_rows(),
		'owing'    => WPCPM_Student_Graduation::owing(),
	)
);
ck( 'off: retry() pays the debt as before, and owing() is empty after it', as_text( $rec_retry ), '{"answer":["recSTUDENTROW0001"],"requests":2,"meta":[["update",61,"wpcpm_student_pending_set",{"at":"T","finished":"T","by":7,"as":"administrator","records":["recSTUDENTROW0001"],"via":"sync","report":"recREPORTROW00001","track":"In Sensei"}],["delete",61,"wpcpm_student_pending_owed"],["update",61,"wpcpm_student_course","In Sensei"],["update",61,"wpcpm_student_pending_since",{"at":"T","before":false}]],"audit":[["student_pending","recSTUDENTROW0001",7,"system","Status: In Sensei to Pending graduation.",{"field":"Status","from":"In Sensei","to":"Pending graduation","students_record":"recSTUDENTROW0001","as":"administrator"}]],"owing":[]}' );
ck( 'off: no form_finished() or retry() added anything to shutdown', isset( $GLOBALS['hooks']['shutdown'] ) ? count( $GLOBALS['hooks']['shutdown'] ) : 0, 0 );
ck( 'off: the stamp of a send kept in site mode is named META_SENT, and no off path ever wrote it', array( defined( 'WPCPM_Student_Graduation::META_SENT' ) ? constant( 'WPCPM_Student_Graduation::META_SENT' ) : null, isset( $GLOBALS['umeta_keys_ever'][ SENT_KEY ] ) ), array( SENT_KEY, false ) );
$GLOBALS['uqueries'] = array();
ck( 'off: sent_waiting() is array() and asks nothing; settle_sent() answers not-site and writes nothing', array( sent_waiting(), $GLOBALS['uqueries'], settle_sent( STUDENT ), isset( $GLOBALS['umeta_keys_ever'][ SENT_KEY ] ) ), array( array(), array(), 'not-site', false ) );

echo "\n=== rows_of(): a roster row keyed by the site's own key ===\n";

off_world();
$GLOBALS['opts'][ 'wpcpm_roster_' . HERE ]['rows'] = array(
	'enrSITE0000000001'     => array( 'record_id' => 'enrSITE0000000001', 'status' => 'In Sensei', 'user_id' => STUDENT ),
	' recSTU00000000010 '   => array( 'record_id' => 'recSTU00000000010', 'status' => 'In Sensei', 'user_id' => STUDENT ),
	'mntSITE0000000001'     => array( 'record_id' => 'mntSITE0000000001', 'status' => 'In Sensei', 'user_id' => STUDENT ),
	'recSTU00000000011'     => array( 'record_id' => 'recSTU00000000011', 'status' => 'SPAM', 'user_id' => STUDENT ),
	'recSTU00000000012'     => array( 'record_id' => 'recSTU00000000012', 'status' => 'In Sensei', 'user_id' => 62 ),
);
$GLOBALS['opts']['wpcpm_roster_unlinked']['rows'] = array(
	'recSTU00000000013' => array( 'record_id' => 'recSTU00000000013', 'status' => 'Paused', 'user_id' => STUDENT ),
);
ck( 'rows_of() takes a row keyed enrSITE0000000001 and one keyed " recSTU00000000010 " as before; never a mentor\'s key, a SPAM row or another account\'s', WPCPM_Student_Graduation::rows_of( STUDENT ), array(
	'enrSITE0000000001'   => array( 'institution' => HERE, 'status' => 'In Sensei' ),
	' recSTU00000000010 ' => array( 'institution' => HERE, 'status' => 'In Sensei' ),
	'recSTU00000000013'   => array( 'institution' => '', 'status' => 'Paused' ),
) );
set_on_site( true );
ck( 'and the same rows in site mode: the roster index\'s in both states', array_keys( WPCPM_Student_Graduation::rows_of( STUDENT ) ), array( 'enrSITE0000000001', ' recSTU00000000010 ', 'recSTU00000000013' ) );
set_on_site( false );

echo "\n=== Frozen: nothing is written, owed or asked ===\n";

$freeze_said = static function ( $answer ) {
	return $answer instanceof WP_Error ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer;
};

/** retry(), its fault (a request nobody queued) named by the check rather than ending the suite. */
function retry_safely( $user_id, array $rows, $known ) {
	try {
		return WPCPM_Student_Graduation::retry( $user_id, $rows, $known );
	} catch ( Throwable $fault ) {
		return 'threw: ' . $fault->getMessage();
	}
}

off_world();
set_frozen( true );
$GLOBALS['queue'] = array();
$frozen_off       = WPCPM_Student_Graduation::form_finished( STUDENT, STUDENT );
ck( 'frozen, setting off: form_finished() answers frozen, asks Airtable nothing, writes nothing on the account, the roster or the audit log, and owes nothing at shutdown', array(
	$frozen_off,
	$GLOBALS['sent'],
	$GLOBALS['umeta_log'],
	$GLOBALS['opts'][ 'wpcpm_roster_' . HERE ]['rows'][ STUDENTS_ROW ]['status'],
	program_rows(),
	isset( $GLOBALS['hooks']['shutdown'] ) ? count( $GLOBALS['hooks']['shutdown'] ) : 0,
), array( 'frozen', array(), array(), 'In Sensei', array(), 0 ) );
ck( 'and so for an Administrator saving it for the student', array( WPCPM_Student_Graduation::form_finished( STUDENT, ADMIN ), $GLOBALS['sent'], $GLOBALS['umeta_log'] ), array( 'frozen', array(), array() ) );
ck( 'the freeze\'s sentence is there to be said', '' !== WPCPM_People_Freeze::sentence(), true );
ck( 'frozen, setting off: retry() answers the freeze\'s refusal, its code and its sentence, and reads nothing', array( $freeze_said( retry_safely( STUDENT, array( STUDENTS_ROW => 'In Sensei' ), true ) ), $GLOBALS['sent'], $GLOBALS['umeta_log'] ), array( array( 'wpcpm_people_frozen', WPCPM_People_Freeze::sentence() ), array(), array() ) );

// owing() is a read: under the freeze with the setting off it counts what is owed as before, so the guard's count of
// graduations owed before the switch is what it was.
$GLOBALS['umeta'][ STUDENT ][ WPCPM_Student_Graduation::META_OWED ] = array( 'at' => 1764000000, 'by' => STUDENT, 'as' => 'student', 'reason' => 'Airtable request failed (HTTP 503).', 'tried' => 1764000000, 'kind' => 'retry', 'report' => 'recREPORTROW00001', 'track' => 'In Sensei' );
ck( 'frozen, setting off: owing() still lists a debt from before the freeze', array_keys( WPCPM_Student_Graduation::owing() ), array( STUDENT ) );
ck( 'and on_track() reads the program row as before', WPCPM_Student_Graduation::on_track( STUDENT ), true );
unset( $GLOBALS['umeta'][ STUDENT ][ WPCPM_Student_Graduation::META_OWED ] );
set_frozen( false );

// ---- The record ---------------------------------------------------------------------------------------------------

/** An enrollment of one person, at a state, made through the real store. */
function enroll( $user_id, $key, $state, array $over = array() ) {
	$id = WPCPM_Enrollments::insert(
		array_merge(
			array(
				'user_id' => $user_id,
				'key'     => $key,
				'state'   => $state,
				'name'    => 'Źdźbło Łąkowe',
				'email'   => 'student' . $user_id . chr( 64 ) . 'example.edu',
				'track'   => 'In Sensei',
			),
			$over
		)
	);
	return is_int( $id ) ? $id : 0;
}

/** The state an enrollment holds, as stored. */
function state_of( $key ) {
	return (string) get_post_meta( WPCPM_Enrollments::find_by_key( $key ), WPCPM_Enrollments::META_STATE, true );
}

/** The rows of an enrollment's history, oldest first, less the one `insert()` writes when it is made. */
function history_of( $key ) {
	$rows = array_reverse( WPCPM_Institution_Audit::entries_for_enrollment( $key, 0 ) );
	return array_values( array_filter( $rows, static function ( $row ) { return ! array_key_exists( 'made', $row['data'] ); } ) );
}

/** A history row, as kind, actor, ground, message and data. */
function row_said( array $row ) {
	return array( $row['kind'], (int) $row['actor'], $row['ground'], $row['message'], $row['data'] );
}

/**
 * What a send in site mode left of the copies' bookkeeping: no request, and no write to any account but the two stamps
 * of the site's own move (the send kept, and the set stamp), which the checks read on their own.
 */
function nothing_of_airtable() {
	return array( $GLOBALS['sent'], array_values( array_filter( $GLOBALS['umeta_log'], static function ( $write ) { return SENT_KEY !== $write[2] && SET_KEY !== $write[2]; } ) ) );
}

/** The stamp of a Feedback form 3 sent in site mode whose move is not yet known to be made, or '' for none. */
function sent_stamp( $user_id ) {
	return get_user_meta( $user_id, SENT_KEY, true );
}

/** The account's set stamp, its times as `T`, or '' for none. */
function set_stamp( $user_id ) {
	return untimed( get_user_meta( $user_id, SET_KEY, true ) );
}

/** The writes of the set stamp to an account since the log was last cleared. */
function set_writes( $user_id ) {
	return count( array_filter( $GLOBALS['umeta_log'], static function ( $write ) use ( $user_id ) { return (int) $user_id === $write[1] && SET_KEY === $write[2]; } ) );
}

/** `sent_waiting()`, or a word saying it is not there. */
function sent_waiting() {
	return method_exists( 'WPCPM_Student_Graduation', 'sent_waiting' ) ? WPCPM_Student_Graduation::sent_waiting() : 'no sent_waiting()';
}

/** `settle_sent()`, or a word saying it is not there. */
function settle_sent( $user_id ) {
	return method_exists( 'WPCPM_Student_Graduation', 'settle_sent' ) ? WPCPM_Student_Graduation::settle_sent( $user_id ) : 'no settle_sent()';
}

define( 'K_STUDENT', 'enrSITE0000000061' );
define( 'K_OLD', 'recSTUOLD00000061' );

foreach ( array( STUDENT, 62, 63, 64, 65, 66, 67, 68, 69 ) as $id ) {
	if ( ! isset( $GLOBALS['users'][ $id ] ) ) {
		$GLOBALS['users'][ $id ] = new WP_User( $id, 'Pădure Înaltă', 'student' . $id . chr( 64 ) . 'example.edu' );
	}
}

// The student holds two enrollments: an earlier one, closed, and the current one.
enroll( STUDENT, K_OLD, 'graduated', array( 'closed_from' => 'pending', 'start' => '2025-02-01' ) );
enroll( STUDENT, K_STUDENT, 'enrolled', array( 'start' => '2026-09-01' ) );

echo "\n=== Frozen with the setting on: between the switch's last two steps, nothing is moved and the send is kept ===\n";

off_world();
set_on_site( true );
set_frozen( true );
$GLOBALS['actions'] = array();
ck( 'frozen, setting on: form_finished() answers frozen; the enrollment is not moved, no history row is written, nothing is asked of Airtable, the account\'s one write is the send kept, and nothing waits for shutdown', array(
	WPCPM_Student_Graduation::form_finished( STUDENT, STUDENT ),
	state_of( K_STUDENT ),
	history_of( K_STUDENT ),
	$GLOBALS['actions'],
	$GLOBALS['sent'],
	untimed( $GLOBALS['umeta_log'] ),
	isset( $GLOBALS['hooks']['shutdown'] ) ? count( $GLOBALS['hooks']['shutdown'] ) : 0,
), array( 'frozen', 'enrolled', array(), array(), array(), array( array( 'update', STUDENT, SENT_KEY, 'T' ) ), 0 ) );
$kept_at = sent_stamp( STUDENT );
ck( 'frozen, setting on, sent again: frozen, the send kept with its first time, nothing more written', array( WPCPM_Student_Graduation::form_finished( STUDENT, ADMIN ), sent_stamp( STUDENT ), count( $GLOBALS['umeta_log'] ), state_of( K_STUDENT ) ), array( 'frozen', $kept_at, 1, 'enrolled' ) );
ck( 'frozen, setting on: retry() answers the freeze\'s refusal, not site mode\'s nothing', $freeze_said( retry_safely( STUDENT, array(), true ) ), array( 'wpcpm_people_frozen', WPCPM_People_Freeze::sentence() ) );
set_frozen( false );

echo "\n=== Site mode: Feedback form 3 moves the enrollment to Pending graduation ===\n";

off_world();
$GLOBALS['queue']   = array();
$GLOBALS['actions'] = array();
$sent_once          = WPCPM_Student_Graduation::form_finished( STUDENT, STUDENT );
ck( 'the student sends it: set, the current enrollment moved to Pending graduation, the closed one left', array( $sent_once, state_of( K_STUDENT ), state_of( K_OLD ) ), array( 'set', 'pending', 'graduated' ) );
ck( 'one history row, the move, on the student ground with the student as its actor', array_map( 'row_said', history_of( K_STUDENT ) ), array( array( 'enrollment_moved', STUDENT, 'student', 'Moved from Enrolled to Pending graduation.', array( 'from' => 'enrolled', 'to' => 'pending', 'reason' => '' ) ) ) );
ck( 'and it is announced once', $GLOBALS['actions'], array( array( 'wpcpm_enrollment_moved', K_STUDENT, 'enrolled', 'pending', STUDENT ) ) );
// The set stamp's record and status are the program row's, which `blocks()` is given: the row follows the current
// enrollment, which holds no track here and so says no status words. `records` names the enrollment moved.
ck( 'no Airtable request and no owed stamp; the account\'s writes are the send kept while the move is tried, the set stamp once it is made, and the send let go; nothing waits for shutdown', array( $GLOBALS['sent'], untimed( $GLOBALS['umeta_log'] ), isset( $GLOBALS['hooks']['shutdown'] ) ? count( $GLOBALS['hooks']['shutdown'] ) : 0 ), array( array(), array(
	array( 'update', STUDENT, SENT_KEY, 'T' ),
	array( 'update', STUDENT, SET_KEY, array( 'at' => 'T', 'finished' => 'T', 'by' => STUDENT, 'as' => 'student', 'records' => array( K_STUDENT ), 'via' => 'site', 'report' => K_STUDENT, 'track' => '' ) ),
	array( 'delete', STUDENT, SENT_KEY ),
), 0 ) );
ck( 'the earlier, closed enrollment has no row of it', history_of( K_OLD ), array() );
ck( 'a move made at once leaves no stamp of the send', array( sent_stamp( STUDENT ), isset( $GLOBALS['umeta_keys_ever'][ SENT_KEY ] ) ), array( '', true ) );

$set_61             = set_stamp( STUDENT );
$GLOBALS['actions'] = array();
ck( 'sent a second time: already-set, nothing moved, written or announced, and the set stamp not written again', array( WPCPM_Student_Graduation::form_finished( STUDENT, STUDENT ), count( history_of( K_STUDENT ) ), $GLOBALS['actions'], nothing_of_airtable(), set_writes( STUDENT ), set_stamp( STUDENT ) === $set_61 ), array( 'already-set', 1, array(), array( array(), array() ), 1, true ) );

enroll( 62, 'enrSITE0000000062', 'enrolled' );
$GLOBALS['actions'] = array();
ck( 'an Administrator saves it for a student: set, the move on the manager ground with the Administrator as its actor', array(
	WPCPM_Student_Graduation::form_finished( 62, ADMIN ),
	state_of( 'enrSITE0000000062' ),
	array_map( 'row_said', history_of( 'enrSITE0000000062' ) ),
	$GLOBALS['actions'],
	nothing_of_airtable(),
), array( 'set', 'pending', array( array( 'enrollment_moved', ADMIN, 'manager', 'Moved from Enrolled to Pending graduation.', array( 'from' => 'enrolled', 'to' => 'pending', 'reason' => '' ) ) ), array( array( 'wpcpm_enrollment_moved', 'enrSITE0000000062', 'enrolled', 'pending', ADMIN ) ), array( array(), array() ) ) );
ck( 'and the set stamp names the Administrator who saved it', set_stamp( 62 ), array( 'at' => 'T', 'finished' => 'T', 'by' => ADMIN, 'as' => 'administrator', 'records' => array( 'enrSITE0000000062' ), 'via' => 'site', 'report' => 'enrSITE0000000062', 'track' => '' ) );

enroll( 63, 'enrSITE0000000063', 'paused' );
enroll( 66, 'enrSITE0000000066', 'registered' );
enroll( 67, 'enrSITE0000000067', 'graduated', array( 'closed_from' => 'pending' ) );
$GLOBALS['umeta'][68][ WPCPM_Students_Sync::META_PROGRAM ] = array( 'program' => 'In Sensei', 'record_id' => 'recREPORTROW00068' );
$GLOBALS['actions'] = array();
ck( 'not-track: a current enrollment paused or waiting for a decision, only a graduated one, or none at all; nothing moved, written or asked', array(
	WPCPM_Student_Graduation::form_finished( 63, 63 ),
	WPCPM_Student_Graduation::form_finished( 66, 66 ),
	WPCPM_Student_Graduation::form_finished( 67, 67 ),
	WPCPM_Student_Graduation::form_finished( 68, 68 ),
	state_of( 'enrSITE0000000063' ),
	state_of( 'enrSITE0000000066' ),
	state_of( 'enrSITE0000000067' ),
	$GLOBALS['actions'],
	nothing_of_airtable(),
	isset( $GLOBALS['hooks']['shutdown'] ) ? count( $GLOBALS['hooks']['shutdown'] ) : 0,
), array( 'not-track', 'not-track', 'not-track', 'not-track', 'paused', 'registered', 'graduated', array(), array( array(), array() ), 0 ) );
ck( 'not-track: no set stamp on any of them', array( set_stamp( 63 ), set_stamp( 66 ), set_stamp( 67 ), set_stamp( 68 ) ), array( '', '', '', '' ) );

echo "\n=== Site mode: what is owed, and the record read ===\n";

$GLOBALS['umeta'][ STUDENT ][ WPCPM_Student_Graduation::META_OWED ] = array( 'at' => 1764000000, 'by' => STUDENT, 'as' => 'student', 'reason' => 'Airtable request failed (HTTP 503).', 'tried' => 1764000000, 'kind' => 'retry', 'report' => 'recREPORTROW00001', 'track' => 'In Sensei' );
$GLOBALS['uqueries'] = array();
ck( 'owing() is empty in site mode, with no query of the accounts, even beside a debt from before', array( WPCPM_Student_Graduation::owing(), $GLOBALS['uqueries'] ), array( array(), array() ) );
$GLOBALS['umeta_log'] = array();
$GLOBALS['sent']      = array();
ck( 'retry() is array() in site mode and does nothing: no request, the old debt left as it is', array( retry_safely( STUDENT, array( STUDENTS_ROW => 'In Sensei' ), true ), $GLOBALS['sent'], $GLOBALS['umeta_log'] ), array( array(), array(), array() ) );
unset( $GLOBALS['umeta'][ STUDENT ][ WPCPM_Student_Graduation::META_OWED ] );

enroll( 69, 'enrSITE0000000069', 'enrolled' );
ck( 'on_track() in site mode: true only when the current enrollment is Enrolled; Pending graduation, Paused, Waiting for a decision, only a closed one, or none is not; a program row on a track is not read', array(
	WPCPM_Student_Graduation::on_track( 69 ),
	WPCPM_Student_Graduation::on_track( STUDENT ),
	WPCPM_Student_Graduation::on_track( 63 ),
	WPCPM_Student_Graduation::on_track( 66 ),
	WPCPM_Student_Graduation::on_track( 67 ),
	WPCPM_Student_Graduation::on_track( 68 ),
), array( true, false, false, false, false, false ) );

echo "\n=== Site mode: a move refused, tried once more at shutdown ===\n";

$form3_row = array( 'enrollment_changed', 64, 'system', 'Feedback form 3 was sent, but the move to Pending graduation was refused. The daily run tries it again.', array( 'form3' => 'not moved' ) );

enroll( 64, 'enrSITE0000000064', 'enrolled' );
$held               = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 64 ), 30 );
$GLOBALS['actions'] = array();
$first              = WPCPM_Student_Graduation::form_finished( 64, 64 );
ck( 'the person\'s lock held: owed, nothing moved and no row of the refusal, one try waiting for shutdown', array( '' !== $held, $first, state_of( 'enrSITE0000000064' ), history_of( 'enrSITE0000000064' ), $GLOBALS['actions'], count( $GLOBALS['hooks']['shutdown'] ?? array() ) ), array( true, 'owed', 'enrolled', array(), array(), 1 ) );
ck( 'a second send in the same moment waits for the same one try', array( WPCPM_Student_Graduation::form_finished( 64, 64 ), count( $GLOBALS['hooks']['shutdown'] ?? array() ) ), array( 'owed', 1 ) );
$at_shutdown = wpcpm_test_shutdown();
$rows_64     = history_of( 'enrSITE0000000064' );
ck( 'held still at shutdown: owed, and one enrollment_changed row on the system ground saying so, letter for letter', array( $at_shutdown, state_of( 'enrSITE0000000064' ), array_map( 'row_said', $rows_64 ), $GLOBALS['actions'] ), array( array( 'owed' ), 'enrolled', array( $form3_row ), array() ) );
ck( 'the row is drawn as it is stored', isset( $rows_64[0] ) ? WPCPM_Enrollments::history_sentence( $rows_64[0] ) : null, $form3_row[3] );
ck( 'no owed stamp is written on the account, owing() is still array(), and no request was made', array( nothing_of_airtable(), WPCPM_Student_Graduation::owing() ), array( array( array(), array() ), array() ) );
ck( 'the send is kept: the stamp holds its time, and sent_waiting() lists the account', array( is_int( sent_stamp( 64 ) ) && sent_stamp( 64 ) > 1000000000, sent_waiting() ), array( true, array( 64 ) ) );
ck( 'a move refused twice writes no set stamp', set_stamp( 64 ), '' );
$sent_64 = sent_stamp( 64 );
$row_text = serialize( isset( $rows_64[0] ) ? array( $rows_64[0]['message'], $rows_64[0]['data'], $rows_64[0]['subject'] ) : array() );
ck( 'the row holds no name and no address', array( false !== strpos( $row_text, 'Pădure' ), false !== strpos( $row_text, chr( 64 ) ), false !== strpos( $row_text, 'student64' ) ), array( false, false, false ) );
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 64 ), $held );
ck( 'nothing more waits for shutdown', wpcpm_test_shutdown(), array() );
$GLOBALS['actions'] = array();
ck( 'the lock let go, settle_sent() makes the move: set, one row of the move on the system ground with actor 0, the stamp gone, nothing waiting', array(
	settle_sent( 64 ),
	state_of( 'enrSITE0000000064' ),
	array_map( 'row_said', array_slice( history_of( 'enrSITE0000000064' ), 1 ) ),
	$GLOBALS['actions'],
	sent_stamp( 64 ),
	sent_waiting(),
), array( 'set', 'pending', array( array( 'enrollment_moved', 0, 'system', 'Moved from Enrolled to Pending graduation.', array( 'from' => 'enrolled', 'to' => 'pending', 'reason' => '', 'note' => DAILY_NOTE ) ) ), array( array( 'wpcpm_enrollment_moved', 'enrSITE0000000064', 'enrolled', 'pending', 0 ) ), '', array() ) );
ck( 'the daily run\'s move stamps the account too: by nobody, on the system\'s word, the form finished when the send was kept', array( set_stamp( 64 ), get_user_meta( 64, SET_KEY, true )['finished'] ?? null ), array( array( 'at' => 'T', 'finished' => 'T', 'by' => 0, 'as' => 'system', 'records' => array( 'enrSITE0000000064' ), 'via' => 'daily', 'report' => 'enrSITE0000000064', 'track' => '' ), $sent_64 ) );
$GLOBALS['actions'] = array();
ck( 'settle_sent() again: already-set, nothing written', array( settle_sent( 64 ), count( history_of( 'enrSITE0000000064' ) ), $GLOBALS['actions'], sent_stamp( 64 ) ), array( 'already-set', 2, array(), '' ) );

enroll( 65, 'enrSITE0000000065', 'enrolled' );
$held               = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 65 ), 30 );
$GLOBALS['actions'] = array();
$first              = WPCPM_Student_Graduation::form_finished( 65, 65 );
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 65 ), $held );
$at_shutdown = wpcpm_test_shutdown();
ck( 'the lock let go before shutdown: the move is made there, exactly one history row of the move and none of the refusal', array(
	$first,
	$at_shutdown,
	state_of( 'enrSITE0000000065' ),
	array_map( 'row_said', history_of( 'enrSITE0000000065' ) ),
	$GLOBALS['actions'],
	nothing_of_airtable(),
), array( 'owed', array( 'set' ), 'pending', array( array( 'enrollment_moved', 65, 'student', 'Moved from Enrolled to Pending graduation.', array( 'from' => 'enrolled', 'to' => 'pending', 'reason' => '' ) ) ), array( array( 'wpcpm_enrollment_moved', 'enrSITE0000000065', 'enrolled', 'pending', 65 ) ), array( array(), array() ) ) );
ck( 'the move made at shutdown stamps the account as the save\'s own would', set_stamp( 65 ), array( 'at' => 'T', 'finished' => 'T', 'by' => 65, 'as' => 'student', 'records' => array( 'enrSITE0000000065' ), 'via' => 'site', 'report' => 'enrSITE0000000065', 'track' => '' ) );
ck( 'and no lock is left held', array_values( array_filter( array_keys( $GLOBALS['opts'] ), static function ( $name ) { return 0 === strpos( $name, 'wpcpm_person_' ); } ) ), array() );

// The move made by somebody else before shutdown: the try there finds Pending graduation and writes nothing.
$GLOBALS['users'][70] = new WP_User( 70, 'Student Seventy', 'student70@example.org' );
enroll( 70, 'enrSITE0000000070', 'enrolled' );
$GLOBALS['users'][70] = new WP_User( 70, 'الواحة الخضراء', 'student70' . chr( 64 ) . 'example.edu' );
$held                 = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 70 ), 30 );
WPCPM_Student_Graduation::form_finished( 70, ADMIN );
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 70 ), $held );
WPCPM_Enrollment_States::move( 'enrSITE0000000070', 'pending', array( 'actor' => ADMIN, 'ground' => 'manager' ) );
ck( 'moved by an Administrator before shutdown: the try there answers already-set and writes no row', array( wpcpm_test_shutdown(), count( history_of( 'enrSITE0000000070' ) ) ), array( array( 'already-set' ), 1 ) );
ck( 'and the stamp of its send is deleted there, with no set stamp: the site did not make that move', array( sent_stamp( 70 ), set_stamp( 70 ) ), array( '', '' ) );

echo "\n=== Site mode: a send is kept until its move is made ===\n";

foreach ( array( 71, 72, 73, 74 ) as $id ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, '架空 花子', 'student' . $id . chr( 64 ) . 'example.edu' );
}

// The stamp is written before the move is tried: read at the moment move() takes the person's lock.
enroll( 71, 'enrSITE0000000071', 'enrolled' );
$seen                         = 'move() never ran';
$GLOBALS['wpdb']->take_hook   = static function () use ( &$seen ) {
	$seen = get_user_meta( 71, SENT_KEY, true );
};
$answer_71                    = WPCPM_Student_Graduation::form_finished( 71, 71 );
ck( 'the stamp is there when move() begins, and gone once the move is made', array( $answer_71, is_int( $seen ) && $seen > 1000000000, sent_stamp( 71 ), state_of( 'enrSITE0000000071' ) ), array( 'set', true, '', 'pending' ) );

// A move whose history row is refused and whose state the database will not put back is left made and announced.
enroll( 72, 'enrSITE0000000072', 'enrolled' );
$GLOBALS['actions']        = array();
$GLOBALS['fail_type']      = 'wpcpm_audit_entry';
$GLOBALS['fail_meta_then'] = WPCPM_Enrollments::META_STATE;
$answer_72                 = WPCPM_Student_Graduation::form_finished( 72, 72 );
$GLOBALS['fail_meta']      = '';
$GLOBALS['fail_meta_then'] = '';
ck( 'a move left made with no history row (wpcpm_enr_write, moved) is set: announced once, nothing waits for shutdown, the stamp gone', array(
	$answer_72,
	state_of( 'enrSITE0000000072' ),
	$GLOBALS['actions'],
	count( $GLOBALS['hooks']['shutdown'] ?? array() ),
	sent_stamp( 72 ),
), array( 'set', 'pending', array( array( 'wpcpm_enrollment_moved', 'enrSITE0000000072', 'enrolled', 'pending', 72 ) ), 0, '' ) );

// An account that is the student and an Administrator too sends their own form: the student ground.
enroll( 73, 'enrSITE0000000073', 'enrolled' );
$GLOBALS['users'][73]->roles = array( 'administrator', 'subscriber' );
WPCPM_Student_Graduation::form_finished( 73, 73 );
ck( 'the student who is also an Administrator moves on the student ground', array_map( 'row_said', history_of( 'enrSITE0000000073' ) ), array( array( 'enrollment_moved', 73, 'student', 'Moved from Enrolled to Pending graduation.', array( 'from' => 'enrolled', 'to' => 'pending', 'reason' => '' ) ) ) );

// The try at shutdown clears its mark: a later refused send for the same student waits for one try again.
enroll( 74, 'enrSITE0000000074', 'enrolled' );
$held = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 74 ), 30 );
WPCPM_Student_Graduation::form_finished( 74, 74 );
wpcpm_test_shutdown();
ck( 'after the try at shutdown, a new refused send for the same student adds one try again', array( WPCPM_Student_Graduation::form_finished( 74, 74 ), count( $GLOBALS['hooks']['shutdown'] ?? array() ) ), array( 'owed', 1 ) );

// The request killed before shutdown: the try there never runs; the stamp is what is left, and the daily run moves it.
$GLOBALS['hooks']['shutdown'] = array();
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 74 ), $held );
ck( 'a request killed before shutdown leaves the stamp, and settle_sent() makes the move', array( is_int( sent_stamp( 74 ) ), sent_waiting(), settle_sent( 74 ), state_of( 'enrSITE0000000074' ), sent_stamp( 74 ) ), array( true, array( 74 ), 'set', 'pending', '' ) );

// settle_sent() for an enrollment no longer Enrolled: nothing to move, the stamp deleted.
foreach ( array( 63, 67, 68 ) as $id ) {
	update_user_meta( $id, SENT_KEY, 1764000000 );
}
$GLOBALS['actions'] = array();
ck( 'settle_sent() for a paused enrollment, a graduated one and none: not-track, nothing moved, each stamp deleted', array(
	settle_sent( 63 ),
	settle_sent( 67 ),
	settle_sent( 68 ),
	state_of( 'enrSITE0000000063' ),
	state_of( 'enrSITE0000000067' ),
	$GLOBALS['actions'],
	array( sent_stamp( 63 ), sent_stamp( 67 ), sent_stamp( 68 ) ),
), array( 'not-track', 'not-track', 'not-track', 'paused', 'graduated', array(), array( '', '', '' ) ) );

// settle_sent() refused: owed, the stamp kept, no row (the next day's run tries again).
$GLOBALS['users'][75] = new WP_User( 75, 'Student Seventy Five', 'student75@example.org' );
enroll( 75, 'enrSITE0000000075', 'enrolled' );
update_user_meta( 75, SENT_KEY, 1764000000 );
$held = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 75 ), 30 );
ck( 'settle_sent() refused: owed, the stamp kept with its first time, no row, nothing waiting for shutdown', array( settle_sent( 75 ), sent_stamp( 75 ), history_of( 'enrSITE0000000075' ), count( $GLOBALS['hooks']['shutdown'] ?? array() ) ), array( 'owed', 1764000000, array(), 0 ) );
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 75 ), $held );

// Under the freeze, in both modes: frozen, the stamp kept, nothing written.
set_frozen( true );
$GLOBALS['actions'] = array();
$frozen_site        = settle_sent( 75 );
set_on_site( false );
$frozen_off         = settle_sent( 75 );
ck( 'settle_sent() under the freeze answers frozen with the setting on and off; the stamp kept, nothing moved', array( $frozen_site, $frozen_off, sent_stamp( 75 ), state_of( 'enrSITE0000000075' ), $GLOBALS['actions'] ), array( 'frozen', 'frozen', 1764000000, 'enrolled', array() ) );
set_frozen( false );
$GLOBALS['uqueries'] = array();
ck( 'with the setting off: settle_sent() answers not-site, the stamp kept; sent_waiting() is array() with no query', array( settle_sent( 75 ), sent_stamp( 75 ), sent_waiting(), $GLOBALS['uqueries'] ), array( 'not-site', 1764000000, array(), array() ) );
set_on_site( true );
ck( 'owing() never reads the stamp: empty in site mode', WPCPM_Student_Graduation::owing(), array() );
set_on_site( false );
ck( 'and with the setting off it lists no account for the stamp alone', array_keys( WPCPM_Student_Graduation::owing() ), array() );
set_on_site( true );

echo "\n=== Site mode: the daily run's move gives way to a move made after the send ===\n";

foreach ( array( 80, 81, 82, 83 ) as $id ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, 'Źdźbło Łąkowe', 'student' . $id . chr( 64 ) . 'example.edu' );
}

/** A send's time on the suite's clock: a history row is dated by its post, so a row made after this is dated after it. */
function next_row_time( $later = 0 ) {
	return 1764000000 + ( isset( $GLOBALS['posts_next_id'] ) ? $GLOBALS['posts_next_id'] : 100 ) + $later;
}

// The reviewer's sequence: the send's move refused and its request ended; an Administrator moves the student to
// Pending graduation and back to Enrolled on purpose; then the daily run.
enroll( 80, 'enrSITE0000000080', 'enrolled' );
$held = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 80 ), 30 );
WPCPM_Student_Graduation::form_finished( 80, 80 );
$GLOBALS['hooks']['shutdown'] = array();
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 80 ), $held );
update_user_meta( 80, SENT_KEY, next_row_time() );
WPCPM_Enrollment_States::move( 'enrSITE0000000080', 'pending', array( 'actor' => ADMIN, 'ground' => 'manager' ) );
WPCPM_Enrollment_States::move( 'enrSITE0000000080', 'enrolled', array( 'actor' => ADMIN, 'ground' => 'manager' ) );
$rows_80            = count( history_of( 'enrSITE0000000080' ) );
$GLOBALS['actions'] = array();
ck( 'moved by hand after the send and back to Enrolled: superseded, the state stays Enrolled, the stamp gone, no row written by the run', array( settle_sent( 80 ), state_of( 'enrSITE0000000080' ), sent_stamp( 80 ), count( history_of( 'enrSITE0000000080' ) ) - $rows_80, $GLOBALS['actions'] ), array( 'superseded', 'enrolled', '', 0, array() ) );

// Moved after the send to another state and back.
enroll( 81, 'enrSITE0000000081', 'enrolled' );
update_user_meta( 81, SENT_KEY, next_row_time() );
WPCPM_Enrollment_States::move( 'enrSITE0000000081', 'paused', array( 'actor' => ADMIN, 'ground' => 'manager' ) );
WPCPM_Enrollment_States::move( 'enrSITE0000000081', 'enrolled', array( 'actor' => ADMIN, 'ground' => 'manager' ) );
$rows_81 = count( history_of( 'enrSITE0000000081' ) );
ck( 'paused after the send and Enrolled again: superseded, nothing moved, the stamp gone', array( settle_sent( 81 ), state_of( 'enrSITE0000000081' ), sent_stamp( 81 ), count( history_of( 'enrSITE0000000081' ) ) - $rows_81 ), array( 'superseded', 'enrolled', '', 0 ) );

// Moves made before the send do not give way: the move is made, its row carrying the note.
enroll( 82, 'enrSITE0000000082', 'enrolled' );
WPCPM_Enrollment_States::move( 'enrSITE0000000082', 'paused', array( 'actor' => ADMIN, 'ground' => 'manager' ) );
WPCPM_Enrollment_States::move( 'enrSITE0000000082', 'enrolled', array( 'actor' => ADMIN, 'ground' => 'manager' ) );
update_user_meta( 82, SENT_KEY, next_row_time( 1000 ) );
$answer_82 = settle_sent( 82 );
$rows_82   = history_of( 'enrSITE0000000082' );
ck( 'moves dated before the send do not supersede it: set, and the run\'s row holds the note', array( $answer_82, state_of( 'enrSITE0000000082' ), sent_stamp( 82 ), row_said( end( $rows_82 ) ) ), array( 'set', 'pending', '', array( 'enrollment_moved', 0, 'system', 'Moved from Enrolled to Pending graduation.', array( 'from' => 'enrolled', 'to' => 'pending', 'reason' => '', 'note' => DAILY_NOTE ) ) ) );

// A history that cannot be read moves nothing and keeps the stamp.
enroll( 83, 'enrSITE0000000083', 'enrolled' );
$stamp_83 = next_row_time();
update_user_meta( 83, SENT_KEY, $stamp_83 );
$GLOBALS['fail_query'] = 'wpcpm_audit_entry';
$answer_83             = settle_sent( 83 );
$GLOBALS['fail_query'] = '';
ck( 'the history\'s reader fails: owed, the stamp kept, nothing moved', array( $answer_83, sent_stamp( 83 ), state_of( 'enrSITE0000000083' ), history_of( 'enrSITE0000000083' ) ), array( 'owed', $stamp_83, 'enrolled', array() ) );

echo "\n=== Site mode: the move is made once a program ===\n";

foreach ( range( 201, 204 ) as $id ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, 'Pădure Înaltă', 'student' . $id . chr( 64 ) . 'example.edu' );
}

/** An Administrator moves an enrollment back to Enrolled. */
function put_back( $key ) {
	return WPCPM_Enrollment_States::move( $key, 'enrolled', array( 'actor' => ADMIN, 'ground' => 'manager' ) );
}

/** The two values of the program row that `blocks()` compares: its record ID and its status, as the students sync reads them. */
function program_pair( $user_id ) {
	$program = WPCPM_Students_Sync::get_program( $user_id );
	return array( isset( $program['record_id'] ) ? $program['record_id'] : null, WPCPM_Students_Sync::status_of( $program ) );
}

define( 'K_ONCE', 'enrSITE0000000201' );
enroll( 201, K_ONCE, 'enrolled', array( 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'start' => '2026-09-01' ) );
$pair_before = program_pair( 201 );
ck( 'site mode: the program row blocks() is given reads the enrollment\'s key as its record and the track\'s status words as its status', $pair_before, array( K_ONCE, WPCPM_Program::STATUS_150H ) );
ck( 'the student finishes Form 3: set, moved, and the set stamp names that record and that status', array( WPCPM_Student_Graduation::form_finished( 201, 201 ), state_of( K_ONCE ), set_stamp( 201 ) ), array( 'set', 'pending', array( 'at' => 'T', 'finished' => 'T', 'by' => 201, 'as' => 'student', 'records' => array( K_ONCE ), 'via' => 'site', 'report' => K_ONCE, 'track' => WPCPM_Program::STATUS_150H ) ) );
ck( 'the stamp has the keys the copies\' stamp has, in their order', array_keys( (array) get_user_meta( 201, SET_KEY, true ) ), array_keys( $rec_set['meta'][0][3] ) );

put_back( K_ONCE );
ck( 'an Administrator moves the student back to Enrolled: the program row reads as it did before the move, and blocks() holds', array( state_of( K_ONCE ), program_pair( 201 ), WPCPM_Student_Graduation::blocks( 201, WPCPM_Students_Sync::get_program( 201 ) ) ), array( 'enrolled', $pair_before, true ) );
$rows_once            = count( history_of( K_ONCE ) );
$set_once             = set_stamp( 201 );
$GLOBALS['actions']   = array();
$GLOBALS['umeta_log'] = array();
ck( 'the student clears one answer and types it again, so the form is finished once more: already-set, nothing moved, no row, nothing announced, nothing waiting for shutdown, and nothing written on the account', array(
	WPCPM_Student_Graduation::form_finished( 201, 201 ),
	state_of( K_ONCE ),
	count( history_of( K_ONCE ) ) - $rows_once,
	$GLOBALS['actions'],
	count( $GLOBALS['hooks']['shutdown'] ?? array() ),
	$GLOBALS['umeta_log'],
), array( 'already-set', 'enrolled', 0, array(), 0, array() ) );
ck( 'and so when an Administrator saves it for the student', array( WPCPM_Student_Graduation::form_finished( 201, ADMIN ), state_of( K_ONCE ), count( history_of( K_ONCE ) ) - $rows_once, $GLOBALS['umeta_log'], set_stamp( 201 ) === $set_once ), array( 'already-set', 'enrolled', 0, array(), true ) );

// A send kept for the same program, dated after the move back: the daily run lets it go and moves nothing.
update_user_meta( 201, SENT_KEY, next_row_time( 1000 ) );
ck( 'a send kept for the same program: the daily run\'s try answers already-set, moves nothing, and lets the send go', array( settle_sent( 201 ), state_of( K_ONCE ), count( history_of( K_ONCE ) ) - $rows_once, sent_stamp( 201 ) ), array( 'already-set', 'enrolled', 0, '' ) );

// Put on another track by an Administrator, then finished there: another program.
$retracked = WPCPM_Enrollments::patch( WPCPM_Enrollments::find_by_key( K_ONCE ), array( 'track' => '50h', 'status' => WPCPM_Program::STATUS_50H ), ADMIN, 'manager' );
ck( 'put on another track and finished there: not blocked; set, moved, the stamp naming the new track', array( is_array( $retracked ), WPCPM_Student_Graduation::blocks( 201, WPCPM_Students_Sync::get_program( 201 ) ), WPCPM_Student_Graduation::form_finished( 201, 201 ), state_of( K_ONCE ), array_slice( (array) set_stamp( 201 ), 6 ) ), array( true, false, 'set', 'pending', array( 'report' => K_ONCE, 'track' => WPCPM_Program::STATUS_50H ) ) );

// A new enrollment after a graduation, on another track and on the same one: each is a program of its own.
enroll( 202, 'enrSITE0000000202', 'enrolled', array( 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'start' => '2025-09-01' ) );
enroll( 203, 'enrSITE0000000204', 'enrolled', array( 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'start' => '2025-09-01' ) );
$first_finish = array( WPCPM_Student_Graduation::form_finished( 202, 202 ), WPCPM_Student_Graduation::form_finished( 203, 203 ) );
WPCPM_Enrollment_States::move( 'enrSITE0000000202', 'graduated', array( 'actor' => ADMIN, 'ground' => 'manager' ) );
WPCPM_Enrollment_States::move( 'enrSITE0000000204', 'graduated', array( 'actor' => ADMIN, 'ground' => 'manager' ) );
enroll( 202, 'enrSITE0000000203', 'enrolled', array( 'track' => '50h', 'status' => WPCPM_Program::STATUS_50H, 'start' => '2026-09-01' ) );
enroll( 203, 'enrSITE0000000205', 'enrolled', array( 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'start' => '2026-09-01' ) );
ck( 'a new enrollment after a graduation, on another track and on the same track: neither blocked; each set, the new one moved, the old one left, the stamp naming the new one', array(
	$first_finish,
	WPCPM_Student_Graduation::blocks( 202, WPCPM_Students_Sync::get_program( 202 ) ),
	WPCPM_Student_Graduation::blocks( 203, WPCPM_Students_Sync::get_program( 203 ) ),
	WPCPM_Student_Graduation::form_finished( 202, 202 ),
	WPCPM_Student_Graduation::form_finished( 203, 203 ),
	array( state_of( 'enrSITE0000000203' ), state_of( 'enrSITE0000000202' ), state_of( 'enrSITE0000000205' ), state_of( 'enrSITE0000000204' ) ),
	array_slice( (array) set_stamp( 202 ), 6 ),
	array_slice( (array) set_stamp( 203 ), 6 ),
), array( array( 'set', 'set' ), false, false, 'set', 'set', array( 'pending', 'graduated', 'pending', 'graduated' ), array( 'report' => 'enrSITE0000000203', 'track' => WPCPM_Program::STATUS_50H ), array( 'report' => 'enrSITE0000000205', 'track' => WPCPM_Program::STATUS_150H ) ) );

// The daily run's move is a move of the site's too: put back after it, the form finished once more moves nothing.
put_back( 'enrSITE0000000064' );
ck( 'moved by the daily run, put back by an Administrator, finished once more: already-set, still Enrolled', array( WPCPM_Student_Graduation::form_finished( 64, 64 ), state_of( 'enrSITE0000000064' ) ), array( 'already-set', 'enrolled' ) );

set_on_site( false );

echo "\n=== Graduate with a day ===\n";

// The source: no file under includes/ calls graduate() but the screens that are given it, each named here.
$graduate_callers = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $source_file ) {
	if ( 'php' === $source_file->getExtension() && false !== strpos( (string) file_get_contents( $source_file->getPathname() ), 'WPCPM_Student_Graduation::graduate(' ) ) {
		$graduate_callers[] = substr( $source_file->getPathname(), strlen( WPCPM_PLUGIN_DIR ) );
	}
}
sort( $graduate_callers );
ck( 'no file under includes/ calls WPCPM_Student_Graduation::graduate( but the screens that are given it, each named in this list: the enrollment card\'s Graduate decision and the school\'s status change', $graduate_callers, array( 'includes/modules/class-wpcpm-enrollment-card.php', 'includes/modules/class-wpcpm-institution-students.php' ) );

/** Today's day in UTC, and a day some days from it. */
function utc_day( $days = 0 ) {
	return gmdate( 'Y-m-d', time() + (int) $days * DAY_IN_SECONDS );
}

/** An answer as its code and sentence, or as it is. */
function said( $answer ) {
	return $answer instanceof WP_Error ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer;
}

/** `graduate()`, said, or a word saying it is not there. */
function grad( $key, $day, array $args = array() ) {
	return method_exists( 'WPCPM_Student_Graduation', 'graduate' ) ? said( WPCPM_Student_Graduation::graduate( $key, $day, $args ) ) : 'no graduate()';
}

/** `daily()`, or a word saying it is not there. */
function run_day( $now = 0 ) {
	$keys = array( 'graduated', 'failed', 'dropped', 'sends', 'accounts', 'roles', 'codes', 'retained', 'pictures', 'views' );
	if ( ! method_exists( 'WPCPM_Student_Graduation', 'daily' ) ) {
		return array_fill_keys( $keys, 'no daily()' );
	}
	// A throw out of the run is the run's failure, named by the checks that read its answer.
	try {
		return WPCPM_Student_Graduation::daily( $now );
	} catch ( Throwable $fault ) {
		return array_fill_keys( $keys, 'threw: ' . $fault->getMessage() );
	}
}

/** A field of an enrollment, as the store reads it. */
function field_of( $key, $field ) {
	$record = WPCPM_Enrollments::get( WPCPM_Enrollments::find_by_key( $key ) );
	return null === $record ? null : $record[ $field ];
}

/** The rows of one kind of an enrollment's history, oldest first, as kind, actor, ground, message and data. */
function rows_of_kind( $key, $kind ) {
	return array_values( array_map( 'row_said', array_filter( history_of( $key ), static function ( $row ) use ( $kind ) { return $kind === $row['kind']; } ) ) );
}

/** The moves announced since the actions were last cleared. */
function moves_announced() {
	return array_values( array_filter( $GLOBALS['actions'], static function ( $action ) { return 'wpcpm_enrollment_moved' === $action[0]; } ) );
}

/** Everything stored of the posts and their meta, so a check can say nothing was written. */
function record_print() {
	return serialize( array( array_keys( $GLOBALS['posts'] ), $GLOBALS['pmeta'] ) );
}

foreach ( range( 90, 129 ) as $id ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, 'Pădure Înaltă', 'student' . $id . chr( 64 ) . 'example.edu' );
}
$GLOBALS['offered'] = false;
add_filter( 'wpcpm_institution_graduation_offered', static function () { return (bool) $GLOBALS['offered']; } );

/**
 * The whole rebuilds since the statements were cleared: each takes the views lock for its long hold (`rebuild_all()`),
 * where one person's or a batch's rebuild takes it for half a minute.
 */
function whole_rebuilds() {
	$count = 0;
	foreach ( $GLOBALS['wpdb']->statements as $sql ) {
		if ( 1 === preg_match( "/^INSERT IGNORE .*'wpcpm_people_views', '(\\d+)'/", (string) $sql, $m ) && (int) $m[1] - time() > 200 ) {
			++$count;
		}
	}
	return $count;
}

/** Set a graduation day as the store writes it, by an Administrator: its history row says when it was chosen. */
function set_day( $key, $day ) {
	return WPCPM_Enrollments::patch( WPCPM_Enrollments::find_by_key( $key ), array( 'graduates_on' => $day ), ADMIN, 'manager' );
}

/** The moves to Graduated announced since the actions were last cleared. */
function graduations_announced() {
	return array_values( array_filter( moves_announced(), static function ( $action ) { return 'graduated' === $action[3]; } ) );
}

/** Move an enrollment by an Administrator. */
function move_by_hand( $key, $to ) {
	return WPCPM_Enrollment_States::move( $key, $to, array( 'actor' => ADMIN, 'ground' => 'manager' ) );
}

/** The day's history rows of a key that carry a given field in their data, as kind, actor, ground, message and data. */
function rows_with( $key, $field ) {
	return array_values( array_map( 'row_said', array_filter( history_of( $key ), static function ( $row ) use ( $field ) { return array_key_exists( $field, $row['data'] ); } ) ) );
}

define( 'DROPPED_SENTENCE', 'The graduation day was dropped: the enrollment was moved after the day was chosen.' );

set_on_site( true );
enroll( 90, 'enrSITE0000000001', 'enrolled', array( 'name' => 'Pădure Înaltă' ) );
update_post_meta( WPCPM_Enrollments::find_by_key( 'enrSITE0000000001' ), WPCPM_Enrollments::META_GRADUATION, array( 'code_date' => '2026-11-30', 'track' => 'trkSITE0000000001' ) );
$GLOBALS['actions'] = array();
$today_answer       = grad( 'enrSITE0000000001', utc_day(), array( 'actor' => ADMIN, 'ground' => 'manager', 'note' => '  Late: exam re-sit  ' ) );
ck( 'today: graduated, the state Graduated, and the graduation holds today\'s date with the rest of it kept', array( $today_answer, state_of( 'enrSITE0000000001' ), field_of( 'enrSITE0000000001', 'graduation' ) ), array( 'graduated', 'graduated', array( 'code_date' => '2026-11-30', 'track' => 'trkSITE0000000001', 'date' => utc_day() ) ) );
ck( 'today: one enrollment_moved row, on the manager ground by the Administrator, its data holding the note trimmed', rows_of_kind( 'enrSITE0000000001', 'enrollment_moved' ), array( array( 'enrollment_moved', ADMIN, 'manager', 'Moved from Enrolled to Graduated.', array( 'from' => 'enrolled', 'to' => 'graduated', 'reason' => '', 'note' => 'Late: exam re-sit' ) ) ) );
ck( 'today: one wpcpm_enrollment_moved, to Graduated', moves_announced(), array( array( 'wpcpm_enrollment_moved', 'enrSITE0000000001', 'enrolled', 'graduated', ADMIN ) ) );
ck( 'today: the graduation\'s own change is the Administrator\'s, on the manager ground', array_map( static function ( $row ) { return array( $row[1], $row[2] ); }, rows_with( 'enrSITE0000000001', 'graduation' ) ), array( array( ADMIN, 'manager' ) ) );

// Today, with a later day chosen before: the day is spent by the graduation, by the same hand.
enroll( 96, 'enrSITE0000000007', 'enrolled' );
set_day( 'enrSITE0000000007', utc_day( 4 ) );
ck( 'today with a later day chosen before: graduated, and the day is gone, cleared after the move by the Administrator on the manager ground', array(
	grad( 'enrSITE0000000007', utc_day(), array( 'actor' => ADMIN, 'ground' => 'manager' ) ),
	field_of( 'enrSITE0000000007', 'graduates_on' ),
	array_map( static function ( $row ) { return array( $row[0], $row[1], $row[2], $row[4]['graduates_on'] ); }, rows_with( 'enrSITE0000000007', 'graduates_on' ) ),
	array_map( static function ( $row ) { return $row['kind']; }, array_values( array_filter( history_of( 'enrSITE0000000007' ), static function ( $row ) { return 'enrollment_moved' === $row['kind'] || array_key_exists( 'graduates_on', $row['data'] ); } ) ) ),
), array( 'graduated', '', array( array( 'enrollment_changed', ADMIN, 'manager', array( 'from' => '', 'to' => utc_day( 4 ) ) ), array( 'enrollment_changed', ADMIN, 'manager', array( 'from' => utc_day( 4 ), 'to' => '' ) ) ), array( 'enrollment_changed', 'enrollment_moved', 'enrollment_changed' ) ) );

enroll( 91, 'enrSITE0000000002', 'enrolled' );
$before             = record_print();
$GLOBALS['actions'] = array();
ck( 'a day before today: wpcpm_graduate_past with its sentence, nothing written or announced', array( grad( 'enrSITE0000000002', utc_day( -1 ), array( 'actor' => ADMIN, 'ground' => 'manager' ) ), record_print() === $before, $GLOBALS['actions'] ), array( array( 'wpcpm_graduate_past', 'Choose today or a later day.' ), true, array() ) );
ck( 'a day that is no day: 2026-02-30, 2026-2-3, today with a time, an empty one and a list are each wpcpm_graduate_day, nothing written', array(
	grad( 'enrSITE0000000002', '2026-02-30', array( 'actor' => ADMIN, 'ground' => 'manager' ) ),
	grad( 'enrSITE0000000002', '2026-2-3', array( 'actor' => ADMIN, 'ground' => 'manager' ) ),
	grad( 'enrSITE0000000002', utc_day() . ' 10:00', array( 'actor' => ADMIN, 'ground' => 'manager' ) ),
	grad( 'enrSITE0000000002', '', array( 'actor' => ADMIN, 'ground' => 'manager' ) ),
	grad( 'enrSITE0000000002', array( utc_day() ), array( 'actor' => ADMIN, 'ground' => 'manager' ) ),
	record_print() === $before,
), array_merge( array_fill( 0, 5, array( 'wpcpm_graduate_day', 'Choose a day.' ) ), array( true ) ) );
ck( 'today on a ground that may not graduate (student): the move\'s ground refusal, nothing written', array( grad( 'enrSITE0000000002', utc_day(), array( 'actor' => 91, 'ground' => 'student' ) ), record_print() === $before ), array( array( 'wpcpm_move_ground', 'That change is not yours to make.' ), true ) );

$GLOBALS['actions'] = array();
ck( 'a later day: scheduled, graduates_on that day, the state still Enrolled, no move announced and no note row', array(
	grad( 'enrSITE0000000002', utc_day( 3 ), array( 'actor' => ADMIN, 'ground' => 'manager' ) ),
	field_of( 'enrSITE0000000002', 'graduates_on' ),
	state_of( 'enrSITE0000000002' ),
	moves_announced(),
	array_values( array_filter( history_of( 'enrSITE0000000002' ), static function ( $row ) { return array_key_exists( 'note', $row['data'] ); } ) ),
), array( 'scheduled', utc_day( 3 ), 'enrolled', array(), array() ) );
ck( 'a later day: the "Graduation day changed." row is the Administrator\'s, on the manager ground', array_map( static function ( $row ) { return array( $row[1], $row[2], WPCPM_Enrollments::history_sentence( array( 'kind' => $row[0], 'actor' => $row[1], 'ground' => $row[2], 'message' => $row[3], 'data' => $row[4] ) ) ); }, rows_with( 'enrSITE0000000002', 'graduates_on' ) ), array( array( ADMIN, 'manager', 'Graduation day changed.' ) ) );

enroll( 92, 'enrSITE0000000003', 'enrolled' );
$GLOBALS['actions'] = array();
ck( 'a later day with the note "Exam re-sit": scheduled, and one more enrollment_changed row holding only the note', array(
	grad( 'enrSITE0000000003', utc_day( 10 ), array( 'actor' => ADMIN, 'ground' => 'manager', 'note' => ' Exam re-sit ' ) ),
	array_values( array_filter( rows_of_kind( 'enrSITE0000000003', 'enrollment_changed' ), static function ( $row ) { return array_key_exists( 'note', $row[4] ); } ) ),
	moves_announced(),
), array( 'scheduled', array( array( 'enrollment_changed', ADMIN, 'manager', 'A note was kept with the graduation day.', array( 'note' => 'Exam re-sit' ) ) ), array() ) );

// A later day is an Administrator's, for an enrollment that can graduate.
enroll( 97, 'enrSITE0000000008', 'paused' );
$before = record_print();
ck( 'a later day on the student ground: the ground refusal; for a paused enrollment and for a graduated one: the move\'s refusal; nothing written', array(
	grad( 'enrSITE0000000003', utc_day( 5 ), array( 'actor' => 92, 'ground' => 'student' ) ),
	grad( 'enrSITE0000000008', utc_day( 5 ), array( 'actor' => ADMIN, 'ground' => 'manager' ) ),
	grad( 'enrSITE0000000001', utc_day( 5 ), array( 'actor' => ADMIN, 'ground' => 'manager' ) ),
	record_print() === $before,
), array(
	array( 'wpcpm_move_ground', 'That change is not yours to make.' ),
	array( 'wpcpm_move_refused', sprintf( 'This enrollment cannot move from %1$s to %2$s.', WPCPM_Enrollment_States::words( 'paused' ), WPCPM_Enrollment_States::words( 'graduated' ) ) ),
	array( 'wpcpm_move_refused', sprintf( 'This enrollment cannot move from %1$s to %2$s.', WPCPM_Enrollment_States::words( 'graduated' ), WPCPM_Enrollment_States::words( 'graduated' ) ) ),
	true,
) );

// A day is at most a year ahead.
$before = record_print();
ck( 'a day more than 366 days ahead: wpcpm_graduate_far with its sentence, nothing written; 366 days ahead: scheduled', array(
	grad( 'enrSITE0000000003', '2099-12-31', array( 'actor' => ADMIN, 'ground' => 'manager' ) ),
	grad( 'enrSITE0000000003', utc_day( 367 ), array( 'actor' => ADMIN, 'ground' => 'manager' ) ),
	record_print() === $before,
	grad( 'enrSITE0000000003', utc_day( 366 ), array( 'actor' => ADMIN, 'ground' => 'manager' ) ),
), array( array( 'wpcpm_graduate_far', 'Choose a day within a year from today.' ), array( 'wpcpm_graduate_far', 'Choose a day within a year from today.' ), true, 'scheduled' ) );
set_day( 'enrSITE0000000003', '' );

enroll( 93, 'enrSITE0000000004', 'enrolled' );
$member_refusal     = array( 'wpcpm_move_refused', sprintf( 'This enrollment cannot move from %1$s to %2$s.', WPCPM_Enrollment_States::words( 'enrolled' ), WPCPM_Enrollment_States::words( 'graduated' ) ) );
$before             = record_print();
$GLOBALS['actions'] = array();
ck( 'a school today while graduation is not offered: the move\'s refusal, nothing written or announced', array( grad( 'enrSITE0000000004', utc_day(), array( 'actor' => 93, 'ground' => 'member' ) ), record_print() === $before, $GLOBALS['actions'] ), array( $member_refusal, true, array() ) );
$GLOBALS['offered'] = true;
ck( 'a school asking for a later day, offered or not: wpcpm_graduate_past, nothing written', array( grad( 'enrSITE0000000004', utc_day( 2 ), array( 'actor' => 93, 'ground' => 'member' ) ), record_print() === $before ), array( array( 'wpcpm_graduate_past', 'Choose today or a later day.' ), true ) );
ck( 'a school today while it is offered: graduated, on the member ground', array( grad( 'enrSITE0000000004', utc_day(), array( 'actor' => 93, 'ground' => 'member' ) ), state_of( 'enrSITE0000000004' ), rows_of_kind( 'enrSITE0000000004', 'enrollment_moved' )[0][2] ?? null ), array( 'graduated', 'graduated', 'member' ) );
$GLOBALS['offered'] = false;

enroll( 94, 'enrSITE0000000005', 'paused' );
$before = record_print();
ck( 'today for a paused enrollment: the move\'s refusal, and no graduation date written before it', array( grad( 'enrSITE0000000005', utc_day(), array( 'actor' => ADMIN, 'ground' => 'manager' ) ), record_print() === $before ), array( array( 'wpcpm_move_refused', sprintf( 'This enrollment cannot move from %1$s to %2$s.', WPCPM_Enrollment_States::words( 'paused' ), WPCPM_Enrollment_States::words( 'graduated' ) ) ), true ) );
ck( 'today for a key no enrollment holds: wpcpm_enr_unknown', grad( 'enrSITE0000000099', utc_day(), array( 'actor' => ADMIN, 'ground' => 'manager' ) ), array( 'wpcpm_enr_unknown', 'The enrollment was not found.' ) );

enroll( 95, 'enrSITE0000000006', 'enrolled' );
set_day( 'enrSITE0000000006', utc_day( -1 ) );
set_frozen( true );
$before             = record_print();
$GLOBALS['actions'] = array();
$frozen_grad        = grad( 'enrSITE0000000006', utc_day(), array( 'actor' => ADMIN, 'ground' => 'manager' ) );
$frozen_later       = grad( 'enrSITE0000000006', utc_day( 5 ), array( 'actor' => ADMIN, 'ground' => 'manager' ) );
$frozen_day         = run_day( time() );
ck( 'frozen: graduate() answers the freeze\'s refusal for today and for a later day, and daily() answers its zeros; nothing written or announced', array( $frozen_grad, $frozen_later, is_array( $frozen_day ) ? array( $frozen_day['graduated'], $frozen_day['failed'], $frozen_day['dropped'], $frozen_day['retained'] ) : $frozen_day, record_print() === $before, $GLOBALS['actions'] ), array( array( 'wpcpm_people_frozen', WPCPM_People_Freeze::sentence() ), array( 'wpcpm_people_frozen', WPCPM_People_Freeze::sentence() ), array( 0, array(), array(), array() ), true, array() ) );
set_frozen( false );
set_day( 'enrSITE0000000006', '' );

echo "\n=== The daily run ===\n";

// The sends kept by the checks above are put away: this part keeps its own.
foreach ( array_keys( $GLOBALS['umeta'] ) as $id ) {
	unset( $GLOBALS['umeta'][ $id ][ SENT_KEY ] );
}

/** The keys of a daily answer, in order. */
define( 'DAILY_KEYS', array( 'graduated', 'failed', 'dropped', 'sends', 'accounts', 'roles', 'codes', 'retained', 'pictures', 'views' ) );

enroll( 100, 'enrSITE0000000011', 'enrolled' );
enroll( 101, 'enrSITE0000000012', 'pending' );
enroll( 102, 'enrSITE0000000013', 'enrolled' );
enroll( 103, 'enrSITE0000000014', 'enrolled' );
set_day( 'enrSITE0000000011', utc_day( -2 ) );
set_day( 'enrSITE0000000012', utc_day() );
set_day( 'enrSITE0000000013', utc_day( -1 ) );
set_day( 'enrSITE0000000014', utc_day( 1 ) );
move_by_hand( 'enrSITE0000000013', 'paused' );

$GLOBALS['actions']  = array();
$GLOBALS['pqueries'] = array();
$first_day           = run_day( time() );
ck( 'daily(): the answer\'s keys, in order', is_array( $first_day ) ? array_keys( $first_day ) : $first_day, DAILY_KEYS );
ck( 'daily(): two graduated (the Enrolled and the Pending graduation one), the one paused after its day was chosen dropped, nothing failed, tomorrow\'s left', array( $first_day['graduated'], $first_day['failed'], $first_day['dropped'], state_of( 'enrSITE0000000011' ), state_of( 'enrSITE0000000012' ), state_of( 'enrSITE0000000013' ), state_of( 'enrSITE0000000014' ) ), array( 2, array(), array( 'enrSITE0000000013' ), 'graduated', 'graduated', 'paused', 'enrolled' ) );
ck( 'daily(): the two moved on the system ground by nobody, announced once each', moves_announced(), array( array( 'wpcpm_enrollment_moved', 'enrSITE0000000011', 'enrolled', 'graduated', 0 ), array( 'wpcpm_enrollment_moved', 'enrSITE0000000012', 'pending', 'graduated', 0 ) ) );
ck( 'daily(): each history row of the move is the system\'s, actor 0', array( rows_of_kind( 'enrSITE0000000011', 'enrollment_moved' ), rows_of_kind( 'enrSITE0000000012', 'enrollment_moved' ) ), array( array( array( 'enrollment_moved', 0, 'system', 'Moved from Enrolled to Graduated.', array( 'from' => 'enrolled', 'to' => 'graduated', 'reason' => '' ) ) ), array( array( 'enrollment_moved', 0, 'system', 'Moved from Pending graduation to Graduated.', array( 'from' => 'pending', 'to' => 'graduated', 'reason' => '' ) ) ) ) );
ck( 'daily(): the graduation dated today, and the day spent: gone from both, and from the dropped one; tomorrow\'s kept', array( field_of( 'enrSITE0000000011', 'graduation' ), field_of( 'enrSITE0000000011', 'graduates_on' ), field_of( 'enrSITE0000000012', 'graduates_on' ), field_of( 'enrSITE0000000013', 'graduates_on' ), field_of( 'enrSITE0000000014', 'graduates_on' ) ), array( array( 'date' => utc_day() ), '', '', '', utc_day( 1 ) ) );
ck( 'daily(): the dropped day\'s row, on the system ground by nobody, letter for letter', array_values( array_filter( rows_of_kind( 'enrSITE0000000013', 'enrollment_changed' ), static function ( $row ) { return DROPPED_SENTENCE === $row[3]; } ) ), array( array( 'enrollment_changed', 0, 'system', DROPPED_SENTENCE, array( 'dropped' => utc_day( -1 ) ) ) ) );
ck( 'the row is drawn as it is stored', WPCPM_Enrollments::history_sentence( array( 'kind' => 'enrollment_changed', 'actor' => 0, 'ground' => 'system', 'message' => DROPPED_SENTENCE, 'data' => array( 'dropped' => utc_day( -1 ) ) ) ), DROPPED_SENTENCE );
$due_query = array_values( array_filter( $GLOBALS['pqueries'], static function ( $args ) { return isset( $args['meta_query'] ) && false !== strpos( serialize( $args['meta_query'] ), WPCPM_Enrollments::META_GRADUATES_ON ); } ) );
ck( 'the day\'s query: one, by the day as a DATE and the three states of an enrolled student, from the states class', array( count( $due_query ), isset( $due_query[0] ) ? array_values( array_filter( $due_query[0]['meta_query'], 'is_array' ) ) : null ), array( 1, array(
	array( 'key' => WPCPM_Enrollments::META_GRADUATES_ON, 'value' => utc_day(), 'compare' => '<=', 'type' => 'DATE' ),
	array( 'key' => WPCPM_Enrollments::META_STATE, 'value' => array( 'enrolled', 'paused', 'pending' ), 'compare' => 'IN' ),
) ) );
ck( 'daily(): nothing for the steps whose classes are not loaded: accounts, roles and codes null, retained array()', array( $first_day['accounts'], $first_day['roles'], $first_day['codes'], $first_day['retained'] ), array( null, null, null, array() ) );
ck( 'daily(): the whole rebuild is booked as an event of its own, one minute on, and not run here', array( $first_day['views'], isset( $GLOBALS['cron']['wpcpm_enrollments_rebuild'] ) ? $GLOBALS['cron']['wpcpm_enrollments_rebuild']['at'] - time() : null, whole_rebuilds() ), array( 'booked', 60, 0 ) );

$GLOBALS['actions'] = array();
$second_day         = run_day( time() );
ck( 'daily() again the same day: none graduated, none dropped, no move announced, so no second certificate; the event not booked twice', array( $second_day['graduated'], $second_day['dropped'], moves_announced(), state_of( 'enrSITE0000000013' ), $second_day['views'], count( array_filter( $GLOBALS['cron_calls'], static function ( $call ) { return 'single' === $call[0]; } ) ) ), array( 0, array(), array(), 'paused', 'booked', 1 ) );

echo "\n=== A graduation day is used once, and gives way to any later move ===\n";

// The days chosen above for later nights are put away: the nights below are this part's own.
foreach ( array( 'enrSITE0000000002', 'enrSITE0000000003', 'enrSITE0000000014' ) as $key ) {
	set_day( $key, '' );
}

foreach ( range( 130, 199 ) as $id ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, '架空 花子', 'student' . $id . chr( 64 ) . 'example.edu' );
}

/** Nights from today, as a run's time. */
function night( $days ) {
	return time() + (int) $days * DAY_IN_SECONDS;
}

// Graduated today by hand with a later day still set, then reopened: the later day's night moves nothing.
enroll( 130, 'enrSITE0000000130', 'enrolled' );
$GLOBALS['actions'] = array();
grad( 'enrSITE0000000130', utc_day( 3 ), array( 'actor' => ADMIN, 'ground' => 'manager' ) );
grad( 'enrSITE0000000130', utc_day(), array( 'actor' => ADMIN, 'ground' => 'manager' ) );
move_by_hand( 'enrSITE0000000130', 'enrolled' );
run_day( night( 3 ) );
ck( 'graduated by hand with a later day set, then reopened: on that day nothing moves; one graduation in all, the day gone', array( count( graduations_announced() ), state_of( 'enrSITE0000000130' ), field_of( 'enrSITE0000000130', 'graduates_on' ) ), array( 1, 'enrolled', '' ) );

// Graduated by the run, reopened, the next night.
enroll( 131, 'enrSITE0000000131', 'enrolled' );
set_day( 'enrSITE0000000131', utc_day() );
$GLOBALS['actions'] = array();
run_day( time() );
move_by_hand( 'enrSITE0000000131', 'enrolled' );
$moves_before = count( moves_announced() );
$next_night   = run_day( night( 1 ) );
ck( 'graduated by the run and reopened: the next night moves and announces nothing; one graduation in all, the day gone', array( count( graduations_announced() ), count( moves_announced() ) - $moves_before, state_of( 'enrSITE0000000131' ), field_of( 'enrSITE0000000131', 'graduates_on' ), $next_night['dropped'] ), array( 1, 0, 'enrolled', '', array() ) );

// At Pending graduation with a day, sent back to Enrolled before the day: the day is dropped, nobody graduated.
enroll( 132, 'enrSITE0000000132', 'pending' );
set_day( 'enrSITE0000000132', utc_day( 2 ) );
move_by_hand( 'enrSITE0000000132', 'enrolled' );
$GLOBALS['actions'] = array();
$that_day           = run_day( night( 2 ) );
ck( 'at Pending graduation with a day, sent back to Enrolled before it: on the day it is dropped, nothing moved or announced, the day gone', array( $that_day['dropped'], graduations_announced(), state_of( 'enrSITE0000000132' ), field_of( 'enrSITE0000000132', 'graduates_on' ) ), array( array( 'enrSITE0000000132' ), array(), 'enrolled', '' ) );

// Paused past its day and enrolled again weeks later: the day is dropped, nobody graduated that night.
enroll( 133, 'enrSITE0000000133', 'enrolled' );
set_day( 'enrSITE0000000133', utc_day( 1 ) );
move_by_hand( 'enrSITE0000000133', 'paused' );
$GLOBALS['actions'] = array();
$paused_night       = run_day( night( 2 ) );
move_by_hand( 'enrSITE0000000133', 'enrolled' );
$weeks_later = run_day( night( 23 ) );
ck( 'paused past its day, enrolled again weeks later: dropped while paused, nothing moved that night or weeks later, the day gone', array( $paused_night['dropped'], $weeks_later['dropped'], graduations_announced(), state_of( 'enrSITE0000000133' ), field_of( 'enrSITE0000000133', 'graduates_on' ) ), array( array( 'enrSITE0000000133' ), array(), array(), 'enrolled', '' ) );

// A move refused on the day: the day kept, graduated the next night.
enroll( 134, 'enrSITE0000000134', 'enrolled' );
set_day( 'enrSITE0000000134', utc_day() );
$held               = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 134 ), 30 );
$GLOBALS['actions'] = array();
$refused_night      = run_day( time() );
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 134 ), $held );
$refused_day = field_of( 'enrSITE0000000134', 'graduates_on' );
$after_night = run_day( night( 1 ) );
ck( 'a move refused on the day: failed with the store\'s code and the day kept; the next night graduated once and the day gone', array( $refused_night['failed'], $refused_day, $after_night['graduated'], state_of( 'enrSITE0000000134' ), count( graduations_announced() ), field_of( 'enrSITE0000000134', 'graduates_on' ) ), array( array( 'enrSITE0000000134' => 'wpcpm_person_locked' ), utc_day(), 1, 'graduated', 1, '' ) );

// A request ended between the move and the clearing: the day is left on a graduated enrollment. The next night does
// not read it (no state it can graduate from) and moves nothing; reopened, the next night drops it and moves nothing.
enroll( 135, 'enrSITE0000000135', 'enrolled' );
set_day( 'enrSITE0000000135', utc_day() );
WPCPM_Enrollments::patch( WPCPM_Enrollments::find_by_key( 'enrSITE0000000135' ), array( 'graduation' => array( 'date' => utc_day() ) ), 0, 'system' );
WPCPM_Enrollment_States::move( 'enrSITE0000000135', 'graduated', array( 'actor' => 0, 'ground' => 'system' ) );
$GLOBALS['actions'] = array();
$cut_night          = run_day( night( 1 ) );
ck( 'a request ended between the move and the clearing: the next night moves and announces nothing, and leaves the graduated enrollment\'s day', array( $cut_night['graduated'], $cut_night['dropped'], moves_announced(), field_of( 'enrSITE0000000135', 'graduates_on' ) ), array( 0, array(), array(), utc_day() ) );
move_by_hand( 'enrSITE0000000135', 'enrolled' );
$GLOBALS['actions'] = array();
$reopened_night     = run_day( night( 2 ) );
ck( 'reopened, the next night drops that day and moves nothing', array( $reopened_night['dropped'], moves_announced(), state_of( 'enrSITE0000000135' ), field_of( 'enrSITE0000000135', 'graduates_on' ) ), array( array( 'enrSITE0000000135' ), array(), 'enrolled', '' ) );

// The day read again after the query: one moved later meanwhile is not used.
enroll( 136, 'enrSITE0000000136', 'enrolled' );
set_day( 'enrSITE0000000136', utc_day() );
$GLOBALS['after_due'] = static function () {
	$GLOBALS['after_due'] = null;
	set_day( 'enrSITE0000000136', utc_day( 5 ) );
};
$GLOBALS['actions'] = array();
$moved_later        = run_day( time() );
ck( 'a day moved later between the query and the read: not graduated, not dropped, the later day kept', array( $moved_later['graduated'], $moved_later['dropped'], graduations_announced(), field_of( 'enrSITE0000000136', 'graduates_on' ) ), array( 0, array(), array(), utc_day( 5 ) ) );
set_day( 'enrSITE0000000136', '' );

echo "\n=== The same day chosen again after a move is chosen then ===\n";

define( 'CONFIRMED_SENTENCE', 'The graduation day was confirmed.' );

/** The "confirmed" rows of a key, as kind, actor, ground, message and data. */
function confirmed_rows( $key ) {
	return array_values( array_filter( rows_of_kind( $key, 'enrollment_changed' ), static function ( $row ) { return CONFIRMED_SENTENCE === $row[3]; } ) );
}

// The reviewer's sequence: chosen, paused, enrolled again, the same day chosen again.
enroll( 150, 'enrSITE0000000150', 'enrolled' );
grad( 'enrSITE0000000150', utc_day( 3 ), array( 'actor' => ADMIN, 'ground' => 'manager' ) );
move_by_hand( 'enrSITE0000000150', 'paused' );
move_by_hand( 'enrSITE0000000150', 'enrolled' );
$GLOBALS['actions'] = array();
$again              = grad( 'enrSITE0000000150', utc_day( 3 ), array( 'actor' => ADMIN, 'ground' => 'manager' ) );
ck( 'the same day chosen again after a move: scheduled, and one "confirmed" row, the Administrator\'s on the manager ground, holding only the day', array( $again, confirmed_rows( 'enrSITE0000000150' ) ), array( 'scheduled', array( array( 'enrollment_changed', ADMIN, 'manager', CONFIRMED_SENTENCE, array( 'confirmed' => utc_day( 3 ) ) ) ) ) );
ck( 'the row is drawn as it is stored', WPCPM_Enrollments::history_sentence( array( 'kind' => 'enrollment_changed', 'actor' => ADMIN, 'ground' => 'manager', 'message' => CONFIRMED_SENTENCE, 'data' => array( 'confirmed' => utc_day( 3 ) ) ) ), CONFIRMED_SENTENCE );
$confirmed_night = run_day( night( 3 ) );
ck( 'and on the day the student is graduated once, the day spent', array( $confirmed_night['dropped'], count( graduations_announced() ), state_of( 'enrSITE0000000150' ), field_of( 'enrSITE0000000150', 'graduates_on' ) ), array( array(), 1, 'graduated', '' ) );

// The same press with no move in between writes nothing.
enroll( 151, 'enrSITE0000000151', 'enrolled' );
grad( 'enrSITE0000000151', utc_day( 3 ), array( 'actor' => ADMIN, 'ground' => 'manager' ) );
$before = record_print();
ck( 'the same day chosen again with no move in between: scheduled, and nothing written', array( grad( 'enrSITE0000000151', utc_day( 3 ), array( 'actor' => ADMIN, 'ground' => 'manager' ) ), record_print() === $before ), array( 'scheduled', true ) );
set_day( 'enrSITE0000000151', '' );

// The press three times after one move: one row.
enroll( 152, 'enrSITE0000000152', 'enrolled' );
grad( 'enrSITE0000000152', utc_day( 3 ), array( 'actor' => ADMIN, 'ground' => 'manager' ) );
move_by_hand( 'enrSITE0000000152', 'paused' );
move_by_hand( 'enrSITE0000000152', 'enrolled' );
$thrice = array();
foreach ( range( 1, 3 ) as $press ) {
	$thrice[] = grad( 'enrSITE0000000152', utc_day( 3 ), array( 'actor' => ADMIN, 'ground' => 'manager' ) );
}
ck( 'the same day pressed three times after one move: scheduled each time, and one "confirmed" row', array( $thrice, count( confirmed_rows( 'enrSITE0000000152' ) ) ), array( array( 'scheduled', 'scheduled', 'scheduled' ), 1 ) );
set_day( 'enrSITE0000000152', '' );

// The row refused: the refusal, and on the day the day is dropped as before.
enroll( 153, 'enrSITE0000000153', 'enrolled' );
grad( 'enrSITE0000000153', utc_day( 3 ), array( 'actor' => ADMIN, 'ground' => 'manager' ) );
move_by_hand( 'enrSITE0000000153', 'paused' );
move_by_hand( 'enrSITE0000000153', 'enrolled' );
$GLOBALS['fail_type']      = 'wpcpm_audit_entry';
$GLOBALS['fail_meta_then'] = '';
$refused_press             = grad( 'enrSITE0000000153', utc_day( 3 ), array( 'actor' => ADMIN, 'ground' => 'manager' ) );
$GLOBALS['fail_type']      = '';
$GLOBALS['actions']        = array();
$refused_press_night       = run_day( night( 3 ) );
ck( 'the "confirmed" row refused: the press answers the log\'s refusal as the database gave it, not scheduled; on the day the day is dropped, nobody graduated', array( is_array( $refused_press ) ? $refused_press[0] : $refused_press, confirmed_rows( 'enrSITE0000000153' ), $refused_press_night['dropped'], graduations_announced(), field_of( 'enrSITE0000000153', 'graduates_on' ) ), array( 'db_insert_error', array(), array( 'enrSITE0000000153' ), array(), '' ) );

echo "\n=== What the rule reads ===\n";

// A change that is not a move keeps the day: hours, an answer, an address, a mentor, the graduation's other fields, and
// an enrollment held by an address given to an account.
enroll( 0, 'enrSITE0000000154', 'enrolled', array( 'email' => 'held154' . chr( 64 ) . 'example.org' ) );
set_day( 'enrSITE0000000154', utc_day( 2 ) );
$p154    = WPCPM_Enrollments::find_by_key( 'enrSITE0000000154' );
$changes = array(
	'hours'      => WPCPM_Enrollments::patch( $p154, array( 'hours' => 12 ), ADMIN, 'manager' ),
	'answers'    => WPCPM_Enrollments::patch( $p154, array( 'answers' => array( 'Your field of study' => 'Fale Morskie' ) ), ADMIN, 'manager' ),
	'email'      => WPCPM_Enrollments::patch( $p154, array( 'email' => 'fixed154' . chr( 64 ) . 'example.org' ), ADMIN, 'manager' ),
	'mentor'     => WPCPM_Enrollments::patch( $p154, array( 'mentor' => 'mntSITE0000000001' ), ADMIN, 'manager' ),
	'graduation' => WPCPM_Enrollments::patch( $p154, array( 'graduation' => array( 'code_date' => utc_day() ) ), ADMIN, 'manager' ),
);
$GLOBALS['users'][154] = new WP_User( 154, 'Fale Morskie', 'fixed154' . chr( 64 ) . 'example.org' );
$changes['account']    = WPCPM_Enrollments::assign_account( $p154, 154, ADMIN, 'manager' );
$GLOBALS['actions']    = array();
$kept_night            = run_day( night( 2 ) );
ck( 'after hours, an answer, an address, a mentor, the graduation\'s other fields and an account given, none of them a move: each written, and on the day graduated once', array(
	array_map( static function ( $answer ) { return is_wp_error( $answer ) ? $answer->get_error_code() : 'written'; }, $changes ),
	$kept_night['dropped'],
	count( graduations_announced() ),
	state_of( 'enrSITE0000000154' ),
), array( array_fill_keys( array( 'hours', 'answers', 'email', 'mentor', 'graduation', 'account' ), 'written' ), array(), 1, 'graduated' ) );

// The newest choice counts: after a move, the day moved to another day and back.
enroll( 155, 'enrSITE0000000155', 'enrolled' );
set_day( 'enrSITE0000000155', utc_day( 3 ) );
move_by_hand( 'enrSITE0000000155', 'paused' );
move_by_hand( 'enrSITE0000000155', 'enrolled' );
set_day( 'enrSITE0000000155', utc_day( 4 ) );
set_day( 'enrSITE0000000155', utc_day( 3 ) );
$GLOBALS['actions'] = array();
$newest_night       = run_day( night( 3 ) );
ck( 'after a move, the day moved to another day and back: the newest choice counts, graduated on the day', array( $newest_night['dropped'], count( graduations_announced() ), state_of( 'enrSITE0000000155' ) ), array( array(), 1, 'graduated' ) );

// A day that no row chose counts as moved: dropped, nothing moved.
enroll( 156, 'enrSITE0000000156', 'enrolled' );
update_post_meta( WPCPM_Enrollments::find_by_key( 'enrSITE0000000156' ), WPCPM_Enrollments::META_GRADUATES_ON, utc_day() );
$GLOBALS['actions'] = array();
$unchosen_night     = run_day( time() );
ck( 'a day written with no history row: dropped, nothing moved, the day gone', array( $unchosen_night['dropped'], graduations_announced(), state_of( 'enrSITE0000000156' ), field_of( 'enrSITE0000000156', 'graduates_on' ) ), array( array( 'enrSITE0000000156' ), array(), 'enrolled', '' ) );

// The state read again after the query: paused meanwhile, the day is dropped; dropped out meanwhile, the closed
// enrollment keeps its day until its next move.
enroll( 157, 'enrSITE0000000157', 'enrolled' );
set_day( 'enrSITE0000000157', utc_day() );
$GLOBALS['after_due'] = static function () {
	$GLOBALS['after_due'] = null;
	move_by_hand( 'enrSITE0000000157', 'paused' );
};
$GLOBALS['actions'] = array();
$paused_meanwhile   = run_day( time() );
ck( 'paused between the query and the read: not graduated, the day dropped', array( $paused_meanwhile['dropped'], graduations_announced(), state_of( 'enrSITE0000000157' ), field_of( 'enrSITE0000000157', 'graduates_on' ) ), array( array( 'enrSITE0000000157' ), array(), 'paused', '' ) );
enroll( 158, 'enrSITE0000000158', 'enrolled' );
set_day( 'enrSITE0000000158', utc_day() );
$GLOBALS['after_due'] = static function () {
	$GLOBALS['after_due'] = null;
	WPCPM_Enrollment_States::move( 'enrSITE0000000158', 'dropped_out', array( 'actor' => ADMIN, 'ground' => 'manager', 'reason' => 'Moved away' ) );
};
$GLOBALS['actions'] = array();
$closed_meanwhile   = run_day( time() );
ck( 'dropped out between the query and the read: not graduated, not dropped, the closed enrollment keeps its day', array( $closed_meanwhile['dropped'], graduations_announced(), state_of( 'enrSITE0000000158' ), field_of( 'enrSITE0000000158', 'graduates_on' ) ), array( array(), array(), 'dropped_out', utc_day() ) );

echo "\n=== The daily run's steps, in their order and in one batch ===\n";

$GLOBALS['steps'] = array();

/** How deep in `WPCPM_People_Views::batch()` the code runs now. */
function batch_depth() {
	$depth = new ReflectionProperty( 'WPCPM_People_Views', 'batch_depth' );
	if ( PHP_VERSION_ID < 80100 ) {
		$depth->setAccessible( true );
	}
	return (int) $depth->getValue();
}

// The classes the daily run asks after its graduations and kept sends, stood in: the suite loads none of their files.
if ( ! class_exists( 'WPCPM_People_Accounts' ) ) {
	final class WPCPM_People_Accounts {
		public static $asked        = array();
		public static $freeze_after = 0;
		public static $throw_for    = '';
		public static $heal_throws  = false;
		public static $heal_freezes = false;
		public static function follow( $key ) {
			self::$asked[]       = $key;
			$GLOBALS['steps'][] = array( 'accounts', batch_depth() );
			if ( self::$freeze_after > 0 && count( self::$asked ) === self::$freeze_after ) {
				set_frozen( true );
			}
			if ( self::$throw_for === $key ) {
				throw new RuntimeException( 'The account could not be read.' );
			}
			if ( 'enrSITE0000000033' === $key ) {
				return new WP_Error( 'wpcpm_accounts_address', 'The enrollment\'s address is not one an account can be made for, so no account was given.' );
			}
			return array( 'account' => 500 + count( self::$asked ), 'made' => true, 'adopted' => false, 'role' => 'given' );
		}
		public static function heal() {
			$GLOBALS['steps'][] = array( 'roles', batch_depth() );
			if ( self::$heal_freezes ) {
				set_frozen( true );
			}
			if ( self::$heal_throws ) {
				throw new RuntimeException( 'The roles could not be read.' );
			}
			return array( 'students' => 1, 'mentors' => 0, 'busy' => 0 );
		}
	}
}
if ( ! class_exists( 'WPCPM_Certificate_Codes' ) ) {
	// The codes' writer answers as the real one does: three whole numbers, and never an error. What can go wrong
	// inside it is a fault, which `$throws` plays.
	final class WPCPM_Certificate_Codes {
		public static $throws = false;
		public static function settle_imported() {
			$GLOBALS['steps'][] = array( 'codes', batch_depth() );
			if ( self::$throws ) {
				throw new RuntimeException( 'The enrollments could not be read.' );
			}
			return array( 'dropped' => 2, 'differs' => 1, 'left' => 0 );
		}
	}
}
if ( ! class_exists( 'WPCPM_People_Privacy' ) ) {
	final class WPCPM_People_Privacy {
		public static $now = null;
		public static function retain( $now = 0 ) {
			self::$now          = $now;
			$GLOBALS['steps'][] = array( 'retained', batch_depth() );
			return array( 'access_cleared' => 1, 'spam_deleted' => 0 );
		}

		/** The stores' writers ask whether a record carries an erasure's mark, as the eraser reads it. */
		public static function erasing( $post_id ) {
			$mark = get_post_meta( (int) $post_id, '_wpcpm_erasing', true );

			return is_string( $mark ) && '' !== $mark;
		}

		/** The stores' erase asks whether the record carries the mark it is handed. */
		public static function carries( $post_id, $mark ) {
			return is_string( $mark ) && '' !== $mark && get_post_meta( (int) $post_id, '_wpcpm_erasing', true ) === $mark;
		}
	}
}

if ( ! class_exists( 'WPCPM_Report_Pictures' ) ) {
	final class WPCPM_Report_Pictures {
		public static $now = null;
		public static function sweep( $now ) {
			self::$now          = $now;
			$GLOBALS['steps'][] = array( 'pictures', batch_depth() );
			return 3;
		}
	}
}

$GLOBALS['on_action'] = static function ( $tag, $args ) {
	if ( 'wpcpm_enrollment_moved' === $tag ) {
		$GLOBALS['steps'][] = array( 'graduated' === $args[2] ? 'graduated' : 'sends', batch_depth() );
	}
};

enroll( 104, 'enrSITE0000000021', 'enrolled' );
set_day( 'enrSITE0000000021', utc_day() );
enroll( 105, 'enrSITE0000000022', 'enrolled' );
update_user_meta( 105, SENT_KEY, 1764000000 );
enroll( 0, 'enrSITE0000000031', 'enrolled', array( 'email' => 'held31' . chr( 64 ) . 'example.org' ) );
enroll( 0, 'enrSITE0000000032', 'enrolled', array( 'email' => 'held32' . chr( 64 ) . 'example.org' ) );
enroll( 0, 'enrSITE0000000033', 'enrolled', array( 'email' => 'held33' . chr( 64 ) . 'example.org' ) );
enroll( 0, 'enrSITE0000000034', 'registered', array( 'email' => 'held34' . chr( 64 ) . 'example.org' ) );

unset( $GLOBALS['cron']['wpcpm_enrollments_rebuild'] );
$GLOBALS['wpdb']->statements = array();
$GLOBALS['steps']             = array();
$steps_day                    = run_day( time() );
ck( 'the steps in order: the day\'s graduation, the kept send, an account for each Enrolled enrollment no account holds, the roles, the codes, the retention, the screenshots, each inside one batch', $GLOBALS['steps'], array(
	array( 'graduated', 1 ),
	array( 'sends', 1 ),
	array( 'accounts', 1 ),
	array( 'accounts', 1 ),
	array( 'accounts', 1 ),
	array( 'roles', 1 ),
	array( 'codes', 1 ),
	array( 'retained', 1 ),
	array( 'pictures', 1 ),
) );
ck( 'then the whole rebuild booked, not run, and outside the batch', array( $steps_day['views'], isset( $GLOBALS['cron']['wpcpm_enrollments_rebuild'] ), whole_rebuilds(), batch_depth() ), array( 'booked', true, 0, 0 ) );
ck( 'the answer: one graduated, the send set, three asked and two given an account (an address it cannot serve is no failure), heal\'s, the codes\', the retention\'s', array(
	$steps_day['graduated'],
	$steps_day['failed'],
	$steps_day['dropped'],
	$steps_day['sends'],
	$steps_day['accounts'],
	$steps_day['roles'],
	$steps_day['codes'],
	$steps_day['retained'],
), array( 1, array(), array(), array( 'set' => 1 ), array( 'asked' => 3, 'given' => 2 ), array( 'students' => 1, 'mentors' => 0, 'busy' => 0 ), array( 'dropped' => 2, 'differs' => 1, 'left' => 0 ), array( 'access_cleared' => 1, 'spam_deleted' => 0 ) ) );
ck( 'the accounts were asked for the three Enrolled enrollments held by an address, in order, never one Waiting for a decision', WPCPM_People_Accounts::$asked, array( 'enrSITE0000000031', 'enrSITE0000000032', 'enrSITE0000000033' ) );
ck( 'the retention is given the run\'s time', is_int( WPCPM_People_Privacy::$now ) && WPCPM_People_Privacy::$now > 1000000000, true );
ck( 'the screenshots nothing names are cleaned up after it, at the run\'s time, and the answer says how many went', array( $steps_day['pictures'], WPCPM_Report_Pictures::$now === WPCPM_People_Privacy::$now ), array( 3, true ) );
ck( 'the kept send was moved and its stamp is gone', array( state_of( 'enrSITE0000000022' ), sent_stamp( 105 ) ), array( 'pending', '' ) );

echo "\n=== A step that fails does not stop the ones after it ===\n";

WPCPM_People_Accounts::$asked       = array();
WPCPM_People_Accounts::$heal_throws = true;
WPCPM_Certificate_Codes::$throws    = true;
$GLOBALS['steps']                   = array();
$failing_day                        = run_day( time() );
WPCPM_People_Accounts::$heal_throws = false;
WPCPM_Certificate_Codes::$throws    = false;
ck( 'heal() throws, and so does the codes\' step: each key holds the fault\'s code, and the steps after each ran, the rebuild booked', array( $failing_day['roles'], $failing_day['codes'], $failing_day['views'], array_column( $GLOBALS['steps'], 0 ) ), array( 'wpcpm_daily_fault', 'wpcpm_daily_fault', 'booked', array( 'accounts', 'accounts', 'accounts', 'roles', 'codes', 'retained', 'pictures' ) ) );

// One account's follow() throws: the two after it are still asked and given.
WPCPM_People_Accounts::$asked     = array();
WPCPM_People_Accounts::$throw_for = 'enrSITE0000000031';
$throwing_accounts                = run_day( time() );
WPCPM_People_Accounts::$throw_for = '';
ck( 'follow() throws for the first of three: the other two asked and given, the run goes on to the roles', array( $throwing_accounts['accounts'], WPCPM_People_Accounts::$asked, is_array( $throwing_accounts['roles'] ) ), array( array( 'asked' => 3, 'given' => 1 ), array( 'enrSITE0000000031', 'enrSITE0000000032', 'enrSITE0000000033' ), true ) );

// A listener throws while the first of three is graduated: the other two are graduated, the first is failed with its code.
foreach ( array( 141, 142, 143 ) as $id ) {
	enroll( $id, 'enrSITE0000000' . $id, 'enrolled' );
	set_day( 'enrSITE0000000' . $id, utc_day() );
}
$GLOBALS['on_action'] = static function ( $tag, $args ) {
	if ( 'wpcpm_enrollment_moved' === $tag && 'enrSITE0000000141' === $args[0] ) {
		throw new RuntimeException( 'A listener failed.' );
	}
};
$GLOBALS['actions'] = array();
$listener_night     = run_day( time() );
$GLOBALS['on_action'] = null;
ck( 'a listener throws at the first of three graduations: the other two graduated, the first failed with a code of its own, the run goes on', array( $listener_night['graduated'], $listener_night['failed'], state_of( 'enrSITE0000000142' ), state_of( 'enrSITE0000000143' ), is_array( $listener_night['sends'] ), $listener_night['views'] ), array( 2, array( 'enrSITE0000000141' => 'wpcpm_daily_fault' ), 'graduated', 'graduated', true, 'booked' ) );
ck( 'and the next night the first, moved already with its day left, is dropped, not moved again', array( run_day( night( 1 ) )['dropped'] ?? null, field_of( 'enrSITE0000000141', 'graduates_on' ) ), array( array(), utc_day() ) );

// The day's query throws: the graduations hold the code, the steps after run.
$GLOBALS['fail_due'] = true;
$GLOBALS['steps']    = array();
$query_night         = run_day( time() );
$GLOBALS['fail_due'] = false;
ck( 'the day\'s query throws: graduated holds the code, and the kept sends, the accounts, the roles, the codes and the retention still run', array( $query_night['graduated'], array_values( array_unique( array_column( $GLOBALS['steps'], 0 ) ) ), $query_night['views'] ), array( 'wpcpm_daily_fault', array( 'accounts', 'roles', 'codes', 'retained', 'pictures' ), 'booked' ) );

echo "\n=== A freeze or the setting turned off during the run stops it there ===\n";

/** Close what a check leaves Enrolled for the run, so the next check starts clean. */
function close_all( array $keys ) {
	foreach ( $keys as $key ) {
		WPCPM_Enrollment_States::move( $key, 'failed', array( 'actor' => ADMIN, 'ground' => 'manager' ) );
	}
}
close_all( array( 'enrSITE0000000031', 'enrSITE0000000032', 'enrSITE0000000033' ) );

/** The keys of a run passed over, each holding what stopped it. */
function passed_over( array $day, array $keys ) {
	$out = array();
	foreach ( $keys as $key ) {
		$out[ $key ] = $day[ $key ];
	}
	return $out;
}

// The graduations: the freeze begins as the second is moved.
foreach ( array( 41, 42, 43 ) as $n ) {
	enroll( 69 + $n, 'enrSITE00000000' . $n, 'enrolled' );
	set_day( 'enrSITE00000000' . $n, utc_day( -1 ) );
}
enroll( 106, 'enrSITE0000000044', 'enrolled' );
update_user_meta( 106, SENT_KEY, 1764000000 );
$moved_to_graduated   = 0;
$GLOBALS['on_action'] = static function ( $tag, $args ) use ( &$moved_to_graduated ) {
	if ( 'wpcpm_enrollment_moved' === $tag && 'graduated' === $args[2] && 2 === ++$moved_to_graduated ) {
		set_frozen( true );
	}
};
$GLOBALS['steps']             = array();
WPCPM_People_Accounts::$asked = array();
unset( $GLOBALS['cron']['wpcpm_enrollments_rebuild'] );
$frozen_graduations = run_day( time() );
$frozen_steps       = $GLOBALS['steps'];
set_frozen( false );
ck( 'frozen after the second graduation: two graduated, the third left Enrolled and not listed as failed, and the kept send, the accounts, the roles, the codes, the retention and the booking passed over', array(
	$frozen_graduations['graduated'],
	$frozen_graduations['failed'],
	array( state_of( 'enrSITE0000000041' ), state_of( 'enrSITE0000000042' ), state_of( 'enrSITE0000000043' ), state_of( 'enrSITE0000000044' ) ),
	passed_over( $frozen_graduations, array( 'sends', 'accounts', 'roles', 'codes', 'retained', 'pictures', 'views' ) ),
	$frozen_steps,
	isset( $GLOBALS['cron']['wpcpm_enrollments_rebuild'] ),
), array( 2, array(), array( 'graduated', 'graduated', 'enrolled', 'enrolled' ), array_fill_keys( array( 'sends', 'accounts', 'roles', 'codes', 'retained', 'pictures', 'views' ), 'wpcpm_people_frozen' ), array(), false ) );
close_all( array( 'enrSITE0000000043' ) );

// The setting turned off at the first graduation: the second is not graduated, and the rest is passed over.
foreach ( array( 45, 46 ) as $n ) {
	enroll( 100 + $n, 'enrSITE00000000' . $n, 'enrolled' );
	set_day( 'enrSITE00000000' . $n, utc_day( -1 ) );
}
$GLOBALS['on_action'] = static function ( $tag, $args ) {
	if ( 'wpcpm_enrollment_moved' === $tag && 'graduated' === $args[2] ) {
		set_on_site( false );
	}
};
$off_midway           = run_day( time() );
$GLOBALS['on_action'] = null;
set_on_site( true );
ck( 'the setting turned off at the first graduation: one graduated, the second left Enrolled, and the rest passed over with its own code', array( $off_midway['graduated'], state_of( 'enrSITE0000000045' ), state_of( 'enrSITE0000000046' ), passed_over( $off_midway, array( 'sends', 'views' ) ) ), array( 1, 'graduated', 'enrolled', array( 'sends' => 'wpcpm_daily_off', 'views' => 'wpcpm_daily_off' ) ) );
close_all( array( 'enrSITE0000000046' ) );

// The kept sends: the freeze begins as the second is moved.
foreach ( array( 107, 108 ) as $id ) {
	enroll( $id, 'enrSITE0000000' . $id, 'enrolled' );
	update_user_meta( $id, SENT_KEY, 1764000000 );
}
$moved_to_pending     = 0;
$GLOBALS['on_action'] = static function ( $tag, $args ) use ( &$moved_to_pending ) {
	if ( 'wpcpm_enrollment_moved' === $tag && 'pending' === $args[2] && 2 === ++$moved_to_pending ) {
		set_frozen( true );
	}
};
WPCPM_People_Accounts::$asked = array();
$frozen_sends                 = run_day( time() );
set_frozen( false );
ck( 'frozen after the second kept send: two set, the third kept, and the accounts and the rest passed over', array(
	$frozen_sends['sends'],
	array( state_of( 'enrSITE0000000044' ), state_of( 'enrSITE0000000107' ), state_of( 'enrSITE0000000108' ), is_int( sent_stamp( 108 ) ) ),
	passed_over( $frozen_sends, array( 'accounts', 'roles', 'codes', 'retained', 'pictures', 'views' ) ),
	WPCPM_People_Accounts::$asked,
), array( array( 'set' => 2 ), array( 'pending', 'pending', 'enrolled', true ), array_fill_keys( array( 'accounts', 'roles', 'codes', 'retained', 'pictures', 'views' ), 'wpcpm_people_frozen' ), array() ) );
delete_user_meta( 108, SENT_KEY );
$GLOBALS['on_action'] = null;

// The accounts: the freeze begins as the second is asked.
foreach ( array( 51, 52, 53 ) as $n ) {
	enroll( 0, 'enrSITE00000000' . $n, 'enrolled', array( 'email' => 'held' . $n . chr( 64 ) . 'example.org' ) );
}
WPCPM_People_Accounts::$asked        = array();
WPCPM_People_Accounts::$freeze_after = 2;
$GLOBALS['steps']                    = array();
$frozen_accounts                     = run_day( time() );
WPCPM_People_Accounts::$freeze_after = 0;
set_frozen( false );
ck( 'frozen after the second account: two asked, two given, the third not asked, and the roles and the rest passed over', array(
	$frozen_accounts['accounts'],
	WPCPM_People_Accounts::$asked,
	passed_over( $frozen_accounts, array( 'roles', 'codes', 'retained', 'pictures', 'views' ) ),
	array_column( $GLOBALS['steps'], 0 ),
), array( array( 'asked' => 2, 'given' => 2 ), array( 'enrSITE0000000051', 'enrSITE0000000052' ), array_fill_keys( array( 'roles', 'codes', 'retained', 'pictures', 'views' ), 'wpcpm_people_frozen' ), array( 'accounts', 'accounts' ) ) );
close_all( array( 'enrSITE0000000051', 'enrSITE0000000052', 'enrSITE0000000053' ) );

// Between two steps: the freeze begins while the roles are put right.
WPCPM_People_Accounts::$heal_freezes = true;
$GLOBALS['steps']                    = array();
$frozen_roles                        = run_day( time() );
WPCPM_People_Accounts::$heal_freezes = false;
set_frozen( false );
ck( 'frozen while the roles are put right: the roles answered, and the codes, the retention and the booking passed over', array(
	$frozen_roles['roles'],
	passed_over( $frozen_roles, array( 'codes', 'retained', 'pictures', 'views' ) ),
	array_column( $GLOBALS['steps'], 0 ),
), array( array( 'students' => 1, 'mentors' => 0, 'busy' => 0 ), array_fill_keys( array( 'codes', 'retained', 'pictures', 'views' ), 'wpcpm_people_frozen' ), array( 'roles' ) ) );

echo "\n=== The whole rebuild, an event of its own ===\n";

/** `run_rebuild()`, or a word saying it is not there. */
function run_rebuild() {
	return method_exists( 'WPCPM_Student_Graduation', 'run_rebuild' ) ? WPCPM_Student_Graduation::run_rebuild() : 'no run_rebuild()';
}

$GLOBALS['wpdb']->statements = array();
unset( $GLOBALS['opts']['wpcpm_people_rebuild_last'] );
$rebuilt = run_rebuild();
$last    = $GLOBALS['opts']['wpcpm_people_rebuild_last'] ?? null;
ck( 'the event rebuilds once, and keeps the last run\'s time, seconds and outcome, nothing else, and lets its lock go', array( $rebuilt, whole_rebuilds(), is_array( $last ) ? array_keys( $last ) : $last, is_array( $last ) ? array( is_int( $last['at'] ) && $last['at'] > 1000000000, is_float( $last['seconds'] ) || is_int( $last['seconds'] ), $last['outcome'] ) : null, array_key_exists( 'wpcpm_people_rebuild_lock', $GLOBALS['opts'] ) ), array( 'done', 1, array( 'at', 'seconds', 'outcome' ), array( true, true, 'done' ), false ) );
// During a run, read when the rebuild takes the views' lock: the option says it is running, since when, and the
// rebuild's own lock lives ten minutes.
$during = null;
$GLOBALS['wpdb']->take_hook = static function () use ( &$during ) {
	$GLOBALS['wpdb']->take_hook = static function () use ( &$during ) {
		$during = array( $GLOBALS['opts']['wpcpm_people_rebuild_last'] ?? null, WPCPM_Lock::until( 'wpcpm_people_rebuild_lock' ) - time() );
	};
};
$during_answer = run_rebuild();
ck( 'while it runs the option holds running and the time it began; the rebuild\'s lock is held for 600 seconds', array( $during_answer, is_array( $during[0] ?? null ) ? array( $during[0]['outcome'], is_int( $during[0]['at'] ) && $during[0]['at'] > 1000000000 ) : $during, ( $during[1] ?? 0 ) >= 595 && ( $during[1] ?? 0 ) <= 600 ), array( 'done', array( 'running', true ), true ) );

$views_held = WPCPM_Lock::take( 'wpcpm_people_views', 300 );
$refused_rebuild = run_rebuild();
WPCPM_Lock::release( 'wpcpm_people_views', $views_held );
ck( 'a refused rebuild: the option holds its code', array( $refused_rebuild, $GLOBALS['opts']['wpcpm_people_rebuild_last']['outcome'] ?? null ), array( 'wpcpm_people_views_busy', 'wpcpm_people_views_busy' ) );
$GLOBALS['fail_query'] = 'wpcpm_audit_entry';
$failed_rebuild        = run_rebuild();
$GLOBALS['fail_query'] = '';
ck( 'a rebuild that throws: the option holds the fault\'s code', array( $failed_rebuild, $GLOBALS['opts']['wpcpm_people_rebuild_last']['outcome'] ?? null ), array( 'wpcpm_daily_fault', 'wpcpm_daily_fault' ) );

ck( 'its option names the class\'s constant', defined( 'WPCPM_Student_Graduation::OPT_REBUILD' ) ? WPCPM_Student_Graduation::OPT_REBUILD : null, 'wpcpm_people_rebuild_last' );

$rebuild_held = WPCPM_Lock::take( 'wpcpm_people_rebuild_lock', 60 );
$GLOBALS['wpdb']->statements = array();
ck( 'two at once: the second answers busy and rebuilds nothing', array( run_rebuild(), whole_rebuilds() ), array( 'busy', 0 ) );
WPCPM_Lock::release( 'wpcpm_people_rebuild_lock', $rebuild_held );

set_frozen( true );
$GLOBALS['opt_reads']        = array();
$GLOBALS['pqueries']         = array();
$GLOBALS['wpdb']->statements = array();
$before                      = serialize( $GLOBALS['opts'] );
// The freeze is read afresh, from its row: one statement, and no option read a request could have kept a copy of.
ck( 'frozen: the event reads the setting and the freeze\'s row afresh, and does nothing', array( run_rebuild(), array_values( array_unique( $GLOBALS['opt_reads'] ) ), $GLOBALS['pqueries'], $GLOBALS['wpdb']->statements, serialize( $GLOBALS['opts'] ) === $before ), array( '', array( 'wpcpm_settings' ), array(), array( "SELECT option_value FROM wp_options WHERE option_name = 'wpcpm_people_freeze'" ), true ) );
set_frozen( false );

echo "\n=== With the setting off, the daily run reads nothing but the setting ===\n";

enroll( 109, 'enrSITE0000000161', 'enrolled' );
set_day( 'enrSITE0000000161', utc_day( -1 ) );
update_user_meta( 109, SENT_KEY, 1764000000 );
enroll( 0, 'enrSITE0000000162', 'enrolled', array( 'email' => 'held62' . chr( 64 ) . 'example.org' ) );
set_on_site( false );

/** Clear every recording a run could leave. */
function clear_recordings() {
	$GLOBALS['opt_reads']             = array();
	$GLOBALS['pqueries']              = array();
	$GLOBALS['uqueries']              = array();
	$GLOBALS['umeta_log']             = array();
	$GLOBALS['actions']               = array();
	$GLOBALS['steps']                 = array();
	$GLOBALS['cron_calls']            = array();
	$GLOBALS['wpdb']->statements      = array();
	WPCPM_People_Accounts::$asked     = array();
	WPCPM_People_Privacy::$now        = null;
}

$zeros = array(
	'graduated' => 0,
	'failed'    => array(),
	'dropped'   => array(),
	'sends'     => array(),
	'accounts'  => null,
	'roles'     => null,
	'codes'     => null,
	'retained'  => array(),
	'pictures'  => null,
	'views'     => null,
);
$before = record_print();
clear_recordings();
$off_day = run_day( time() );
ck( 'off: daily() answers its zeros, having read the setting and nothing else: no query, no write, no account or meta read, no booking, no call into the accounts, the views, the codes or the retention', array(
	$off_day,
	array_values( array_unique( $GLOBALS['opt_reads'] ) ),
	$GLOBALS['pqueries'],
	$GLOBALS['uqueries'],
	$GLOBALS['umeta_log'],
	$GLOBALS['actions'],
	$GLOBALS['steps'],
	$GLOBALS['cron_calls'],
	WPCPM_People_Accounts::$asked,
	WPCPM_People_Privacy::$now,
	$GLOBALS['wpdb']->statements,
	record_print() === $before,
), array( $zeros, array( 'wpcpm_settings' ), array(), array(), array(), array(), array(), array(), array(), null, array(), true ) );
clear_recordings();
$off_run = method_exists( 'WPCPM_Student_Graduation', 'run_daily' ) ? WPCPM_Student_Graduation::run_daily() : 'no run_daily()';
ck( 'off: run_daily() likewise: its zeros, the setting read and nothing else, no lock taken', array(
	$off_run,
	array_values( array_unique( $GLOBALS['opt_reads'] ) ),
	$GLOBALS['pqueries'],
	$GLOBALS['uqueries'],
	$GLOBALS['actions'],
	$GLOBALS['steps'],
	$GLOBALS['wpdb']->statements,
	record_print() === $before,
), array( $zeros, array( 'wpcpm_settings' ), array(), array(), array(), array(), array(), true ) );
clear_recordings();
$before_opts = serialize( $GLOBALS['opts'] );
ck( 'off: the rebuild\'s event reads the setting and nothing else, and does nothing', array( run_rebuild(), array_values( array_unique( $GLOBALS['opt_reads'] ) ), $GLOBALS['pqueries'], $GLOBALS['wpdb']->statements, serialize( $GLOBALS['opts'] ) === $before_opts ), array( '', array( 'wpcpm_settings' ), array(), array(), true ) );

echo "\n=== One run at a time ===\n";

set_on_site( true );
$daily_held = WPCPM_Lock::take( 'wpcpm_people_daily_lock', 60 );
clear_recordings();
ck( 'a run already going: run_daily() answers false and graduates nothing', array( '' !== $daily_held, method_exists( 'WPCPM_Student_Graduation', 'run_daily' ) ? WPCPM_Student_Graduation::run_daily() : 'no run_daily()', state_of( 'enrSITE0000000161' ), $GLOBALS['actions'] ), array( true, false, 'enrolled', array() ) );
WPCPM_Lock::release( 'wpcpm_people_daily_lock', $daily_held );
$alone = method_exists( 'WPCPM_Student_Graduation', 'run_daily' ) ? WPCPM_Student_Graduation::run_daily() : 'no run_daily()';
ck( 'alone: run_daily() makes the day\'s run, and lets its lock go', array( is_array( $alone ) ? $alone['graduated'] : $alone, state_of( 'enrSITE0000000161' ), array_key_exists( 'wpcpm_people_daily_lock', $GLOBALS['opts'] ) ), array( 1, 'graduated', false ) );
close_all( array( 'enrSITE0000000162' ) );

echo "\n=== The cron ===\n";

ck( 'the events are wpcpm_enrollments_daily and wpcpm_enrollments_rebuild', array( defined( 'WPCPM_Student_Graduation::CRON_DAILY' ) ? WPCPM_Student_Graduation::CRON_DAILY : null, defined( 'WPCPM_Student_Graduation::CRON_REBUILD' ) ? WPCPM_Student_Graduation::CRON_REBUILD : null ), array( 'wpcpm_enrollments_daily', 'wpcpm_enrollments_rebuild' ) );
$GLOBALS['opts']['gmt_offset']      = 2;
$GLOBALS['opts']['timezone_string'] = 'Europe/Warsaw';
$next_run                           = static function ( $now ) {
	return method_exists( 'WPCPM_Student_Graduation', 'next_run' ) ? WPCPM_Student_Graduation::next_run( $now ) : 'no next_run()';
};
ck( 'next_run() at 2026-12-07 00:14:59 UTC is 00:15:00 UTC that day; at 00:15:00 it is the next day\'s, whatever the site\'s zone', array( $next_run( gmmktime( 0, 14, 59, 12, 7, 2026 ) ), $next_run( gmmktime( 0, 15, 0, 12, 7, 2026 ) ), $next_run( gmmktime( 23, 59, 59, 12, 6, 2026 ) ) ), array( gmmktime( 0, 15, 0, 12, 7, 2026 ), gmmktime( 0, 15, 0, 12, 8, 2026 ), gmmktime( 0, 15, 0, 12, 7, 2026 ) ) );

set_on_site( false );
$GLOBALS['cron']       = array();
$GLOBALS['cron_calls'] = array();
$GLOBALS['hooks']      = array();
$before_opts           = serialize( $GLOBALS['opts'] );
$GLOBALS['umeta_log']  = array();
if ( method_exists( 'WPCPM_Student_Graduation', 'init' ) ) {
	WPCPM_Student_Graduation::init();
}
$scheduled = array_values( array_filter( $GLOBALS['cron_calls'], static function ( $call ) { return 'schedule' === $call[0] || 'single' === $call[0]; } ) );
ck( 'init() with the setting off: the daily and the rebuild events hooked (on_daily_event() and on_rebuild_event(), which call run_daily() and run_rebuild()), the daily event scheduled once, daily, at the next 00:15 UTC, and nothing else written', array(
	$GLOBALS['hooks']['wpcpm_enrollments_daily'] ?? array(),
	$GLOBALS['hooks']['wpcpm_enrollments_rebuild'] ?? array(),
	count( $scheduled ),
	isset( $scheduled[0] ) ? array( $scheduled[0][0], $scheduled[0][1] === $next_run( time() ), $scheduled[0][2], $scheduled[0][3] ) : null,
	serialize( $GLOBALS['opts'] ) === $before_opts,
	$GLOBALS['umeta_log'],
), array( array( array( 'WPCPM_Student_Graduation', 'on_daily_event' ) ), array( array( 'WPCPM_Student_Graduation', 'on_rebuild_event' ) ), 1, array( 'schedule', true, 'daily', 'wpcpm_enrollments_daily' ), true, array() ) );
if ( method_exists( 'WPCPM_Student_Graduation', 'init' ) ) {
	WPCPM_Student_Graduation::init();
}
ck( 'init() again with one scheduled: not scheduled a second time', count( array_filter( $GLOBALS['cron_calls'], static function ( $call ) { return 'schedule' === $call[0]; } ) ), 1 );
$GLOBALS['cron']['wpcpm_enrollments_rebuild'] = array( 'at' => time() + 60, 'every' => false );
$GLOBALS['cron_calls']                        = array();
if ( method_exists( 'WPCPM_Student_Graduation', 'unschedule' ) ) {
	WPCPM_Student_Graduation::unschedule();
}
ck( 'unschedule() clears both events', array( $GLOBALS['cron_calls'], $GLOBALS['cron'] ), array( array( array( 'clear', 'wpcpm_enrollments_daily' ), array( 'clear', 'wpcpm_enrollments_rebuild' ) ), array() ) );
if ( method_exists( 'WPCPM_Student_Graduation', 'schedule' ) ) {
	WPCPM_Student_Graduation::schedule();
}
ck( 'schedule() puts the daily one back', isset( $GLOBALS['cron']['wpcpm_enrollments_daily'] ) ? $GLOBALS['cron']['wpcpm_enrollments_daily']['every'] : null, 'daily' );

set_on_site( false );

echo "\n=== Site mode: a Feedback form 3 written as a freeze begins keeps its send ===\n";

set_on_site( true );

// The sends kept by the checks above are put away, so the daily runs here settle this one alone.
foreach ( array_keys( $GLOBALS['umeta'] ) as $id ) {
	unset( $GLOBALS['umeta'][ $id ][ SENT_KEY ] );
}

define( 'K_FROZE', 'enrSITE0000000206' );
$GLOBALS['users'][206] = new WP_User( 206, 'Źdźbło Łąkowe', 'student206' . chr( 64 ) . 'example.edu' );
enroll( 206, K_FROZE, 'enrolled', array( 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'start' => '2026-09-01' ) );

// The save passed the door before the freeze; the freeze begins at the store's lock, and the store writes the answers.
$GLOBALS['wpdb']->take_hook = static function () {
	set_frozen( true );
};
$froze_patch = WPCPM_Enrollments::patch( WPCPM_Enrollments::find_by_key( K_FROZE ), array( 'feedback' => array( 'f3' => array( 'answers' => array( 'F3 - One main change that would improve the program' => 'Shorter calls.' ), 'mentor' => '', 'time' => time() ) ) ), 206, 'student' );
ck( 'the answers written as the freeze began: the store took them, and the record is frozen now', array( is_array( $froze_patch ), isset( field_of( K_FROZE, 'feedback' )['f3'] ), WPCPM_People_Freeze::holds() ), array( true, true, true ) );

$rows_froze           = count( history_of( K_FROZE ) );
$GLOBALS['actions']   = array();
$GLOBALS['umeta_log'] = array();
ck( 'form_finished() then meets the freeze: frozen, nothing moved, no row, nothing announced, nothing waiting for shutdown, no set stamp; the send is kept, the account\'s one write', array(
	WPCPM_Student_Graduation::form_finished( 206, 206 ),
	state_of( K_FROZE ),
	count( history_of( K_FROZE ) ) - $rows_froze,
	$GLOBALS['actions'],
	count( $GLOBALS['hooks']['shutdown'] ?? array() ),
	set_stamp( 206 ),
	untimed( $GLOBALS['umeta_log'] ),
), array( 'frozen', 'enrolled', 0, array(), 0, '', array( array( 'update', 206, SENT_KEY, 'T' ) ) ) );
$froze_sent = sent_stamp( 206 );
ck( 'the daily run while frozen settles nothing: the send kept, nothing moved', array( run_day( time() )['sends'], state_of( K_FROZE ), sent_stamp( 206 ) ), array( array(), 'enrolled', $froze_sent ) );

set_frozen( false );
$GLOBALS['actions'] = array();
$after_lift         = run_day( time() );
ck( 'the freeze lifted, the daily run moves it: set, on the system ground by nobody with its note, announced once, the send let go, the set stamp written', array(
	$after_lift['sends'],
	state_of( K_FROZE ),
	array_map( 'row_said', array_slice( history_of( K_FROZE ), $rows_froze ) ),
	moves_announced(),
	sent_stamp( 206 ),
	set_stamp( 206 ),
), array(
	array( 'set' => 1 ),
	'pending',
	array( array( 'enrollment_moved', 0, 'system', 'Moved from Enrolled to Pending graduation.', array( 'from' => 'enrolled', 'to' => 'pending', 'reason' => '', 'note' => DAILY_NOTE ) ) ),
	array( array( 'wpcpm_enrollment_moved', K_FROZE, 'enrolled', 'pending', 0 ) ),
	'',
	array( 'at' => 'T', 'finished' => 'T', 'by' => 0, 'as' => 'system', 'records' => array( K_FROZE ), 'via' => 'daily', 'report' => K_FROZE, 'track' => WPCPM_Program::STATUS_150H ),
) );
ck( 'the stamp says the form was finished when its send was kept', ( get_user_meta( 206, SET_KEY, true )['finished'] ?? null ), $froze_sent );

$GLOBALS['actions'] = array();
$next_day           = run_day( time() );
ck( 'the daily run again: once, nothing more settled, moved or written', array( $next_day['sends'], state_of( K_FROZE ), count( history_of( K_FROZE ) ) - $rows_froze, moves_announced() ), array( array(), 'pending', 1, array() ) );

put_back( K_FROZE );
$GLOBALS['actions'] = array();
ck( 'put back by an Administrator: the daily run moves nothing, and the form finished once more moves nothing', array( run_day( time() )['sends'], WPCPM_Student_Graduation::form_finished( 206, 206 ), state_of( K_FROZE ), moves_announced() ), array( array(), 'already-set', 'enrolled', array() ) );

echo "\n=== Each writer of a graduation writes its own keys, from a fresh read under the person's lock ===\n";

/**
 * Play another request once, in the moment one person's lock is next taken: after a writer read the enrollment, and
 * before it reads it again under the lock and writes.
 */
function at_person_lock( $user_id, callable $other ) {
	$door = null;
	$door = static function ( $sql = '' ) use ( $user_id, $other, &$door ) {
		if ( false === strpos( (string) $sql, "VALUES ('wpcpm_person_" . $user_id . "'" ) ) {
			$GLOBALS['wpdb']->take_hook = $door;
			return;
		}
		$other();
	};
	$GLOBALS['wpdb']->take_hook = $door;
}

/** The certificate's day and its track recorded by another request, beside what the graduation holds then. */
function record_code_day( $key, $track ) {
	$post_id                 = WPCPM_Enrollments::find_by_key( $key );
	$graduation              = WPCPM_Enrollments::get( $post_id )['graduation'];
	$graduation['code_date'] = '2026-12-01';
	$graduation['track']     = $track;
	return WPCPM_Enrollments::patch( $post_id, array( 'graduation' => $graduation ), 0, 'system' );
}

foreach ( range( 221, 225 ) as $id ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, 'Pădure Înaltă', 'student' . $id . chr( 64 ) . 'example.edu' );
}
set_on_site( true );

enroll( 221, 'enrSITE0000000221', 'enrolled' );
at_person_lock( 221, static function () { record_code_day( 'enrSITE0000000221', 'trkSITE0000000221' ); } );
ck( 'graduated today: the certificate\'s day and track another request recorded between the graduation\'s read and its write are kept, the date written beside them',
	array( grad( 'enrSITE0000000221', utc_day(), array( 'actor' => ADMIN, 'ground' => 'manager' ) ), state_of( 'enrSITE0000000221' ), field_of( 'enrSITE0000000221', 'graduation' ) ),
	array( 'graduated', 'graduated', array( 'code_date' => '2026-12-01', 'track' => 'trkSITE0000000221', 'date' => utc_day() ) ) );

enroll( 222, 'enrSITE0000000222', 'enrolled' );
set_day( 'enrSITE0000000222', utc_day() );
at_person_lock( 222, static function () { record_code_day( 'enrSITE0000000222', 'trkSITE0000000222' ); } );
$GLOBALS['actions'] = array();
run_day( time() );
ck( 'graduated by the daily run on the day chosen ahead: the certificate\'s day and track another request recorded between the run\'s read and its write are kept, the date written beside them',
	array( state_of( 'enrSITE0000000222' ), field_of( 'enrSITE0000000222', 'graduation' ), field_of( 'enrSITE0000000222', 'graduates_on' ) ),
	array( 'graduated', array( 'code_date' => '2026-12-01', 'track' => 'trkSITE0000000222', 'date' => utc_day() ), '' ) );
$GLOBALS['wpdb']->take_hook = null;

// An erased enrollment with a graduation day chosen ahead: the erasure clears the day, with the setting off as with it
// on, so the daily run of that day moves neither; the certificate's day the graduation holds stays, for the counts.
set_on_site( false );
$gw_off = enroll( 223, 'enrSITE0000000223', 'enrolled' );
set_day( 'enrSITE0000000223', utc_day() );
$gw_off_erased = wpcpm_test_erase_marked( 'WPCPM_Enrollments', $gw_off, 0 );
set_on_site( true );
$gw_on = enroll( 224, 'enrSITE0000000224', 'enrolled', array( 'graduation' => array( 'date' => '', 'code_date' => '2026-11-30' ) ) );
set_day( 'enrSITE0000000224', utc_day() );
$gw_on_erased = wpcpm_test_erase_marked( 'WPCPM_Enrollments', $gw_on, 0 );
$gw_rows      = array( count( history_of( 'enrSITE0000000223' ) ), count( history_of( 'enrSITE0000000224' ) ) );
$GLOBALS['actions'] = array();
run_day( time() );
ck( 'an erased enrollment with a graduation day chosen ahead, erased with the setting off and with it on: the day is cleared, and the daily run of that day moves neither, writes no row about them and announces nothing',
	array(
		in_array( 'graduates_on', (array) $gw_off_erased, true ),
		in_array( 'graduates_on', (array) $gw_on_erased, true ),
		field_of( 'enrSITE0000000223', 'graduates_on' ),
		field_of( 'enrSITE0000000224', 'graduates_on' ),
		state_of( 'enrSITE0000000223' ),
		state_of( 'enrSITE0000000224' ),
		array( count( history_of( 'enrSITE0000000223' ) ), count( history_of( 'enrSITE0000000224' ) ) ) === $gw_rows,
		array_values( array_filter( $GLOBALS['actions'], static function ( $action ) { return in_array( $action[1], array( 'enrSITE0000000223', 'enrSITE0000000224' ), true ); } ) ),
		field_of( 'enrSITE0000000224', 'graduation' ),
	),
	array( true, true, '', '', 'enrolled', 'enrolled', true, array(), array( 'date' => '', 'code_date' => '2026-11-30' ) ) );

set_on_site( false );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
