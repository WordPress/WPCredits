<?php
/**
 * WPCPM_People_Switch::off(), the way back (design 8.9), and the kept accounts.
 *
 * - **The kept stamps first.** Every account that is the author of a record with a site key, or of a record a
 *   history row of kind `enrollment_moved`, `enrollment_changed` or `mentor_rec_changed` names since the switch, is
 *   stamped `wpcpm_people_kept` before the setting is written; an account whose only change left no such row (an email
 *   stamp), or whose row is from before the switch, is not. The first stamp stays, and every account the way back
 *   keeps is counted, whether this call stamped it or a call before it did.
 * - **Then the setting and its row, then the registrations.** Each registration the site made into an enrollment
 *   goes back to waiting, read by its `enrollment` key alone; one written to Airtable is left, whatever try it
 *   carries, and so is a spam one. A refused row puts the setting back on and moves no registration.
 * - **One way back at a time.** It takes the switch's lock and reads the steps and the setting again from the table
 *   under it, past the request's copy (kept as WordPress keeps it, the settings' row among the rows read at once); a
 *   held lock is the switch's sentence and writes nothing, and so does a read that fails, whose sentence says only
 *   that nothing was written. Two requests finishing one way back write one row and set one sitting aside; the second
 *   is told nothing is owed, and the setting's command, whether it read the setting on or off, says it is already off.
 *   A way back killed between the setting and its row writes the row at the next call, once.
 * - **A switch killed at its last step** is refused, with nothing written; the sentence names the abandon only while
 *   the sitting's freeze holds.
 * - **A completed way back sets the sitting aside**: its stamps and step 6's values move under `earlier`, with when,
 *   by whom and the way back's marker, so no step reads stamped and the switch runs from the first; a way back cut
 *   short sets nothing aside until it is finished, and the finishing call counts the registrations the cut-short call
 *   put back. The list keeps the newest ten.
 * - **A setting turned off outside the switch** (off, the steps stamped, no marker) is finished as a way back, the
 *   setting not written: the stamps, step 6's values put back, the marker, the row, then the registrations; the
 *   setting's command and its dry run say so.
 * - **No guard is asked**, and a kept Feedback form 3 send is left as it is.
 * - `kept()` and `clear_kept()`.
 * - With the switch's class loaded, both syncs' suites pass unchanged (their recordings of the off branch included).
 *
 * The settings, the lock, the cron, the guard and the users are stood in, each write kept in one log; the record's
 * classes, the registrations and the audit are the real ones, on post stand-ins. The records' posts are written by
 * hand, as the stores write them: the post type, the account as the author, the key under its meta key.
 *
 * Run from the plugin root:  php bin/test-people-way-back.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

require_once __DIR__ . '/stubs/temp-dir.php';
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );

class WP_Error {
	public $code;
	public $message;
	public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $t ) { return $t instanceof WP_Error; }
class WP_Post {
	public $ID; public $post_type; public $post_status; public $post_author = 0; public $post_content; public $post_title; public $post_date_gmt;
	public function __construct( array $a ) { foreach ( $a as $k => $v ) { $this->$k = $v; } }
}

function __( $t, $d = null ) { return $t; }
function _n( $single, $plural, $n, $d = null ) { return 1 === (int) $n ? $single : $plural; }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function sanitize_text_field( $t ) { return trim( strip_tags( (string) $t ) ); }
function sanitize_textarea_field( $t ) { return trim( strip_tags( (string) $t ) ); }
function absint( $n ) { return abs( (int) $n ); }
function wp_date( $f, $t = null ) { return gmdate( $f, null === $t ? time() : $t ); }
function add_action() {}
function add_filter() {}
/**
 * The account a command acts as. A check may play another request once, at the first read after it sets one: the
 * command makes that read after its check of the way back and before its call of the switch. Where it was read from
 * is kept, so the check knows the play fell between the two.
 */
function get_current_user_id() {
	$meanwhile = $GLOBALS['at_actor_read'] ?? null;
	if ( is_callable( $meanwhile ) ) {
		$GLOBALS['at_actor_read'] = null;
		$GLOBALS['actor_read_in'] = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 2 )[1]['function'] ?? '';
		$meanwhile();
	}
	return 0;
}
function register_post_type() {}
function register_post_status() {}
function wp_hash( $data ) { return md5( 'suite-salt|' . $data ); }
// The object cache, as far as the options go: its options group is the request's own copy, kept as WordPress keeps it
// (below): the list of the rows read at once (`alloptions`, the autoloaded rows: here the settings' row), the list of
// the rows found missing (`notoptions`), each held whole under its own name (`$GLOBALS['req_lists']`), and an entry of
// its own for every other row read (`$GLOBALS['req_copy']`). A row let go is read from the table again, and a row set is
// held as the table holds it.
function wp_cache_get( $key, $group = '', $force = false, &$found = null ) {
	if ( 'options' === $group && ! empty( $GLOBALS['req_copy_on'] ) && is_array( $GLOBALS['req_lists'][ $key ] ?? null ) ) {
		$found = true;
		return $GLOBALS['req_lists'][ $key ];
	}
	$found = false;
	return false;
}
function wp_cache_set( $key, $value, $group = '', $expire = 0 ) {
	if ( 'options' === $group && ! empty( $GLOBALS['req_copy_on'] ) ) {
		if ( array_key_exists( $key, $GLOBALS['req_lists'] ) ) {
			$GLOBALS['req_lists'][ $key ] = (array) $value;
		} else {
			$GLOBALS['req_copy'][ $key ] = is_string( $value ) && 1 === preg_match( '/^(a|O|s|i|b|d|N)[:;]/', $value ) ? unserialize( $value ) : $value;
		}
	}
	return true;
}
function wp_cache_delete( $key, $group = '' ) {
	if ( 'options' === $group ) {
		if ( array_key_exists( $key, $GLOBALS['req_lists'] ) ) {
			$GLOBALS['req_lists'][ $key ] = null;
		} else {
			unset( $GLOBALS['req_copy'][ $key ] );
		}
	}
	return true;
}

/** A process killed where a check says. */
class Killed extends Exception {}

// Every write, in order: a setting's patch, an option, the cron, a post meta of a registration, a user meta, a row.
$GLOBALS['writes'] = array();

/**
 * Log one write; then die there when the check's `$GLOBALS['kill_when']` answers true for it, or run the check's
 * `$GLOBALS['meanwhile']` once (another request, in the middle of this one).
 *
 * @param array $entry The entry.
 */
function logged( array $entry ) {
	$GLOBALS['writes'][] = $entry;
	if ( isset( $GLOBALS['kill_when'] ) && is_callable( $GLOBALS['kill_when'] ) && call_user_func( $GLOBALS['kill_when'], $entry ) ) {
		$GLOBALS['kill_when'] = null;
		throw new Killed( 'killed' );
	}
	if ( isset( $GLOBALS['meanwhile'] ) && is_array( $GLOBALS['meanwhile'] ) && call_user_func( $GLOBALS['meanwhile'][0], $entry ) ) {
		$then                 = $GLOBALS['meanwhile'][1];
		$GLOBALS['meanwhile'] = null;
		$then();
	}
}

// The options table, and a request's own copy of it, as WordPress keeps one. The request's first read loads every
// autoloaded row at once into `alloptions` (here the settings' row, `$GLOBALS['settings']`; every other row is not
// autoloaded). A read then looks in `notoptions` (a row found missing), then in `alloptions`, then in the row's own
// entry, and only then in the table, keeping what it found there in the row's entry, or the row's name in
// `notoptions`. Only the request's own writes change its copy. A check turns the copy on for the requests it plays
// (`$GLOBALS['req_copy_on']`); off, every read is the table's.
const SETTINGS_ROW      = 'wpcpm_settings';
$GLOBALS['opts']        = array();
$GLOBALS['req_copy_on'] = false;
$GLOBALS['req_copy']    = array();
$GLOBALS['req_lists']   = array( 'alloptions' => null, 'notoptions' => null );
/** A request's copy let go: no list loaded, no row read. */
function copy_let_go() {
	$GLOBALS['req_copy']  = array();
	$GLOBALS['req_lists'] = array( 'alloptions' => null, 'notoptions' => null );
}
function get_option( $k, $d = false ) {
	$there = SETTINGS_ROW === $k || array_key_exists( $k, $GLOBALS['opts'] );
	$row   = SETTINGS_ROW === $k ? $GLOBALS['settings'] : ( $GLOBALS['opts'][ $k ] ?? null );
	if ( empty( $GLOBALS['req_copy_on'] ) ) {
		return $there ? $row : $d;
	}
	$lists = &$GLOBALS['req_lists'];
	if ( isset( $lists['notoptions'][ $k ] ) ) {
		return $d;
	}
	if ( null === $lists['alloptions'] ) {
		$lists['alloptions'] = array( SETTINGS_ROW => $GLOBALS['settings'] );
	}
	if ( array_key_exists( $k, $lists['alloptions'] ) ) {
		return $lists['alloptions'][ $k ];
	}
	if ( array_key_exists( $k, $GLOBALS['req_copy'] ) ) {
		return $GLOBALS['req_copy'][ $k ];
	}
	if ( ! $there ) {
		$lists['notoptions']       = (array) $lists['notoptions'];
		$lists['notoptions'][ $k ] = true;
		return $d;
	}
	$GLOBALS['req_copy'][ $k ] = $row;
	return $row;
}
/** A write of the request's own, kept in its copy as WordPress keeps it: in `alloptions` while the row is there, else in its own entry; no longer missing. */
function copy_written( $k, $v, $autoload = null ) {
	if ( empty( $GLOBALS['req_copy_on'] ) ) {
		return;
	}
	$lists = &$GLOBALS['req_lists'];
	if ( is_array( $lists['notoptions'] ) ) {
		unset( $lists['notoptions'][ $k ] );
	}
	if ( is_array( $lists['alloptions'] ) && array_key_exists( $k, $lists['alloptions'] ) && false !== $autoload ) {
		$lists['alloptions'][ $k ] = $v;
		return;
	}
	if ( is_array( $lists['alloptions'] ) ) {
		unset( $lists['alloptions'][ $k ] );
	}
	$GLOBALS['req_copy'][ $k ] = $v;
}
function update_option( $k, $v, $a = null ) {
	$GLOBALS['opts'][ $k ] = $v;
	copy_written( $k, $v, $a );
	logged( array( 'option', $k ) );
	return true;
}
function delete_option( $k ) {
	unset( $GLOBALS['opts'][ $k ] );
	if ( ! empty( $GLOBALS['req_copy_on'] ) ) {
		unset( $GLOBALS['req_copy'][ $k ] );
		if ( is_array( $GLOBALS['req_lists']['alloptions'] ) ) {
			unset( $GLOBALS['req_lists']['alloptions'][ $k ] );
		}
		$GLOBALS['req_lists']['notoptions']       = (array) $GLOBALS['req_lists']['notoptions'];
		$GLOBALS['req_lists']['notoptions'][ $k ] = true;
	}
	logged( array( 'option', $k ) );
	return true;
}

/**
 * The database, as far as the switch reaches it past the request's copy: one option's row read straight from the
 * table, as the column holds it (an array serialized), the settings' row being `$GLOBALS['settings']`. A check can make
 * the read of one row fail (`$GLOBALS['wpdb_fail_read']`, its name), as a lock wait does: no value, and why in
 * `last_error`. Any other statement is no part of this suite, and stops it.
 */
class Way_Back_Wpdb {
	public $options    = 'wp_options';
	public $last_error = '';
	public function prepare( $query, ...$args ) { return str_replace( '%s', "'" . addslashes( (string) $args[0] ) . "'", $query ); }
	public function get_var( $sql ) {
		$this->last_error = '';
		if ( 1 !== preg_match( "/^SELECT option_value FROM wp_options WHERE option_name = '([a-z0-9_]+)'$/", (string) $sql, $m ) ) {
			throw new LogicException( 'Not in this suite: ' . $sql );
		}
		if ( ( $GLOBALS['wpdb_fail_read'] ?? '' ) === $m[1] ) {
			$this->last_error = 'Lock wait timeout exceeded; try restarting transaction';
			return null;
		}
		if ( WPCPM_Settings::OPT_NAME === $m[1] ) {
			return serialize( $GLOBALS['settings'] );
		}
		if ( ! array_key_exists( $m[1], $GLOBALS['opts'] ) ) {
			return null;
		}
		$value = $GLOBALS['opts'][ $m[1] ];
		return is_array( $value ) || is_object( $value ) ? serialize( $value ) : (string) $value;
	}
}
$GLOBALS['wpdb'] = new Way_Back_Wpdb();

// The cron.
$GLOBALS['cron'] = array();
function wp_next_scheduled( $hook ) { return isset( $GLOBALS['cron'][ $hook ] ) ? $GLOBALS['cron'][ $hook ]['at'] : false; }
function wp_schedule_event( $at, $every, $hook ) { $GLOBALS['cron'][ $hook ] = array( 'at' => (int) $at, 'every' => $every ); logged( array( 'schedule', $hook ) ); return true; }
function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['cron'][ $hook ] ); logged( array( 'clear', $hook ) ); return 1; }

// The posts: the records, the registrations and the history rows; a check can refuse the next row.
$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();
$GLOBALS['next']  = 100;
function wp_insert_post( array $a, $wp_error = false ) {
	if ( ! empty( $GLOBALS['refuse_row'] ) && ( $a['post_type'] ?? '' ) === 'wpcpm_audit_entry' ) {
		return new WP_Error( 'db_insert_error', 'Could not insert post into the database.' );
	}
	$id                      = $GLOBALS['next']++;
	$a                       = stripslashes_deep( $a );
	$a['ID']                 = $id;
	$a['post_date_gmt']      = $a['post_date_gmt'] ?? gmdate( 'Y-m-d H:i:s' );
	$GLOBALS['posts'][ $id ] = new WP_Post( $a );
	if ( 'wpcpm_audit_entry' === ( $a['post_type'] ?? '' ) ) {
		logged( array( 'row', $id ) );
	}
	return $id;
}
function wp_update_post( $a, $wp_error = false ) {
	$a = stripslashes_deep( (array) $a );
	if ( ! isset( $GLOBALS['posts'][ (int) $a['ID'] ] ) ) {
		return 0;
	}
	foreach ( $a as $k => $v ) {
		$GLOBALS['posts'][ (int) $a['ID'] ]->$k = $v;
	}
	return (int) $a['ID'];
}
function get_post( $id ) { return $GLOBALS['posts'][ (int) $id ] ?? null; }
/**
 * The posts of a type, or of a list of types, whose meta match every clause given (a key that exists, a key and its
 * value, a value `IN` a list, or a list whose stored form is `NOT LIKE` a text), in the statuses named; newest first,
 * or oldest first when `orderby` is a list asking ASC. Every query is kept, for the checks that count them.
 */
function get_posts( array $args ) {
	$GLOBALS['queries'][] = $args;
	$out      = array();
	$order    = isset( $args['orderby'] ) && is_array( $args['orderby'] ) ? strtoupper( (string) reset( $args['orderby'] ) ) : ( strtoupper( (string) ( $args['order'] ?? 'DESC' ) ) );
	$posts    = 'ASC' === $order ? $GLOBALS['posts'] : array_reverse( $GLOBALS['posts'], true );
	$types    = (array) ( $args['post_type'] ?? '' );
	$statuses = isset( $args['post_status'] ) && 'any' !== $args['post_status'] ? (array) $args['post_status'] : null;
	foreach ( $posts as $id => $post ) {
		if ( ! in_array( $post->post_type, $types, true ) || ( null !== $statuses && ! in_array( $post->post_status, $statuses, true ) ) ) {
			continue;
		}
		foreach ( (array) ( $args['meta_query'] ?? array() ) as $clause ) {
			if ( ! is_array( $clause ) || ! isset( $clause['key'] ) ) {
				continue;
			}
			$has     = isset( $GLOBALS['pmeta'][ $id ][ $clause['key'] ] );
			$stored  = $has ? $GLOBALS['pmeta'][ $id ][ $clause['key'] ] : '';
			$compare = strtoupper( (string) ( $clause['compare'] ?? '=' ) );
			if ( 'NOT LIKE' === $compare ) {
				if ( false !== strpos( is_array( $stored ) ? serialize( $stored ) : (string) $stored, (string) $clause['value'] ) ) {
					continue 2;
				}
				continue;
			}
			if ( ! $has ) {
				continue 2;
			}
			if ( 'IN' === $compare ) {
				if ( ! in_array( (string) $stored, array_map( 'strval', (array) $clause['value'] ), true ) ) {
					continue 2;
				}
			} elseif ( array_key_exists( 'value', $clause ) && (string) $stored !== (string) $clause['value'] ) {
				continue 2;
			}
		}
		$out[] = 'ids' === ( $args['fields'] ?? '' ) ? $id : $post;
	}
	$limit = (int) ( $args['numberposts'] ?? -1 );
	return $limit > 0 ? array_slice( $out, 0, $limit ) : $out;
}
function update_post_meta( $id, $k, $v ) {
	$GLOBALS['pmeta'][ $id ][ $k ] = stripslashes_deep( $v );
	if ( 'wpcpm_stu_reg' === ( $GLOBALS['posts'][ $id ]->post_type ?? '' ) ) {
		logged( array( 'registration', $id ) );
	}
	return true;
}
function get_post_meta( $id, $k, $single = false ) { return isset( $GLOBALS['pmeta'][ $id ][ $k ] ) ? $GLOBALS['pmeta'][ $id ][ $k ] : ( $single ? '' : array() ); }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['pmeta'][ $id ][ $k ] ); return true; }
function wp_slash( $v ) { if ( is_array( $v ) ) { return array_map( 'wp_slash', $v ); } return is_string( $v ) ? addslashes( $v ) : $v; }
function stripslashes_deep( $v ) { return is_array( $v ) ? array_map( 'stripslashes_deep', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }

// The users' meta: each write logged; `get_users()` by a meta key, in ID order, as `fields` ID answers them.
$GLOBALS['umeta'] = array();
function get_user_meta( $id, $k, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; logged( array( 'umeta', (int) $id ) ); return true; }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); logged( array( 'umeta deleted', (int) $id ) ); return true; }
function get_users( array $args ) {
	$GLOBALS['user_queries'][] = $args;
	$ids                       = array();
	foreach ( $GLOBALS['umeta'] as $id => $meta ) {
		if ( isset( $args['meta_key'] ) && array_key_exists( $args['meta_key'], $meta ) ) {
			$ids[] = (int) $id;
		}
	}
	sort( $ids );
	return $ids;
}

/**
 * The settings, as far as the switch reaches them: read, and patched one change at a time, each patch logged. Their row
 * is `$GLOBALS['settings']`; a request with its copy on reads it through the copy, as any option.
 */
class WPCPM_Settings {
	/** The connection is whole here: the warning of a missing token is bin/test-cli.php's to check. */
	public static function is_connected() { return true; }
	const NOTIFY_LISTS = array();
	const OPT_NAME     = 'wpcpm_settings';
	public static function defaults() {
		return array(
			'people_shadow'         => false,
			'people_on_site'        => false,
			'checker_skip_airtable' => false,
		);
	}
	public static function get() {
		return array_merge( self::defaults(), (array) get_option( self::OPT_NAME, array() ) );
	}
	public static function get_value( $key, $fallback = null ) { $all = self::get(); return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback; }
	public static function patch( array $changes, $dry = false ) {
		$written = self::get();
		foreach ( $changes as $key => $value ) {
			$written[ $key ] = (bool) $value;
		}
		$GLOBALS['settings'] = $written;
		copy_written( self::OPT_NAME, $written );
		logged( array( 'patch', $changes ) );
		return $written;
	}
}
$GLOBALS['settings'] = array();

/**
 * The two syncs, as far as the way back reaches them: whether a run is going or was stopped by its count check
 * (`$GLOBALS['sync_runs'][ which ]`: `running`, `stopped` or none), and their cancel, logged.
 */
class WPCPM_Students_Sync {
	const EVERY_THREE_HOURS = 'wpcpm_three_hours';
	public static function is_running() { return 'running' === ( $GLOBALS['sync_runs']['students'] ?? '' ); }
	public static function is_stopped() { return 'stopped' === ( $GLOBALS['sync_runs']['students'] ?? '' ); }
	public static function cancel() { unset( $GLOBALS['sync_runs']['students'] ); logged( array( 'cancel', 'students' ) ); }
}
class WPCPM_Mentors_Sync {
	public static function is_running() { return 'running' === ( $GLOBALS['sync_runs']['mentors'] ?? '' ); }
	public static function is_stopped() { return 'stopped' === ( $GLOBALS['sync_runs']['mentors'] ?? '' ); }
	public static function cancel() { unset( $GLOBALS['sync_runs']['mentors'] ); logged( array( 'cancel', 'mentors' ) ); }
}

/** WP-CLI, as far as the command's wrapper reaches it: each line kept; an error ends the command. */
class Cli_Exit extends Exception {}
class WP_CLI {
	public static $lines = array();
	public static function log( $m ) { self::$lines[] = 'log: ' . $m; }
	public static function line( $m ) { self::$lines[] = 'line: ' . $m; }
	public static function success( $m ) { self::$lines[] = 'success: ' . $m; }
	public static function warning( $m ) { self::$lines[] = 'warning: ' . $m; }
	public static function error( $m ) { self::$lines[] = 'error: ' . $m; throw new Cli_Exit( $m ); }

	public static function get_config( $key = null ) {
		return false;
	}
}

// The lock, stood in whole: one token a name; a take refused while it is held; each take and release logged.
class WPCPM_Lock {
	public static $held = array();
	private static $next = 1900000000;
	public static function take( $name, $ttl ) {
		if ( isset( self::$held[ (string) $name ] ) ) {
			logged( array( 'take refused', (string) $name ) );
			return '';
		}
		self::$next                  += 1000;
		self::$held[ (string) $name ] = (string) self::$next;
		logged( array( 'take', (string) $name . ':' . (int) $ttl ) );
		return self::$held[ (string) $name ];
	}
	public static function extend( $name, $token, $ttl ) { return isset( self::$held[ (string) $name ] ) && self::$held[ (string) $name ] === (string) $token ? (string) $token : ''; }
	public static function release( $name, $token ) {
		if ( isset( self::$held[ (string) $name ] ) && self::$held[ (string) $name ] === (string) $token ) {
			unset( self::$held[ (string) $name ] );
			logged( array( 'release', (string) $name ) );
			return true;
		}
		return false;
	}
	public static function until( $name ) { return isset( self::$held[ (string) $name ] ) ? 1798420800 : 0; }
}

/** The guard, stood in whole: every ask of it is logged, and the way back must make none. */
class WPCPM_People_Guard {
	public static function facts( array $options = array() ): array { logged( array( 'guard', 'facts' ) ); return array(); }
	public static function judge( array $facts ) { logged( array( 'guard', 'judge' ) ); return true; }
	public static function all( array $facts ): array { logged( array( 'guard', 'all' ) ); return array(); }
	public static function airtable_steps(): array { logged( array( 'guard', 'steps' ) ); return array(); }
}

require_once __DIR__ . '/../includes/class-wpcpm-typed-text.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-keys.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-enrollment-states.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-mentor-records.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-enrollments.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-institution-audit.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-move-card.php';
require_once __DIR__ . '/../includes/tools/class-wpcpm-duplicates-scan.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-student-registration.php';
// The freeze, real: the refusal at an interrupted switch asks whether the sitting's freeze still holds.
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-freeze.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-switch.php';
require_once __DIR__ . '/../includes/class-wpcpm-cli.php';

$fail   = 0;
$checks = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $checks;
	++$checks;
	if ( $actual === $expected ) { echo "ok   $label\n"; return; }
	++$fail;
	echo "FAIL $label\n  expected: " . var_export( $expected, true ) . "\n  actual:   " . var_export( $actual, true ) . "\n";
}
function said( $answer ) { return $answer instanceof WP_Error ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer; }

const SWITCHED_AT = 1798419480;
const KEPT        = 'wpcpm_people_kept';

/** The steps of a switch that ended: 1 to 8 stamped, step 7 at SWITCHED_AT. */
function switched_steps() {
	$steps = array();
	foreach ( array_keys( WPCPM_People_Switch::STEPS ) as $step ) {
		$steps[ $step ] = array( 'at' => SWITCHED_AT - 600 + 60 * $step, 'by' => 3, 'facts' => array() );
	}
	$steps[7]['at'] = SWITCHED_AT;
	return $steps;
}

/** Start from a known site: the settings and the switch's option given, nothing else. */
function fresh( array $settings, $steps ) {
	$GLOBALS['settings']     = $settings;
	$GLOBALS['opts']         = null === $steps ? array() : array( WPCPM_People_Switch::OPT_STEPS => $steps );
	$GLOBALS['cron']         = array();
	$GLOBALS['posts']        = array();
	$GLOBALS['pmeta']        = array();
	$GLOBALS['umeta']        = array();
	$GLOBALS['writes']       = array();
	$GLOBALS['queries']      = array();
	$GLOBALS['user_queries'] = array();
	$GLOBALS['refuse_row']   = false;
	$GLOBALS['kill_when']    = null;
	$GLOBALS['meanwhile']    = null;
	$GLOBALS['sync_runs']    = array();
	WPCPM_Lock::$held        = array();
	copy_let_go();
	$GLOBALS['req_copy_on']  = false;
}

/** `wp wpcredits setting set people_on_site <typed>`, through the command's wrapper, with the flags given: its lines. */
function cli_set( $typed, array $assoc = array() ) {
	WP_CLI::$lines = array();
	try {
		( new WPCPM_CLI() )->setting( array( 'set', 'people_on_site', $typed ), $assoc );
	} catch ( Cli_Exit $e ) {
		unset( $e );
	}
	return WP_CLI::$lines;
}

/** Kill a way back right after the setting is written, before its row; its lock runs out by itself. */
function killed_after_setting( $actor = 3 ) {
	$GLOBALS['kill_when'] = static function ( $entry ) { return 'patch' === $entry[0] && array_key_exists( 'people_on_site', $entry[1] ) && false === $entry[1]['people_on_site']; };
	try {
		WPCPM_People_Switch::off( $actor );
	} catch ( Killed $e ) {
		unset( $e );
	}
	WPCPM_Lock::$held = array();
}

/** A record's post, as its store writes it: the type, both statuses' first, the account as author, the key. */
function a_record( $type, $key, $author, $status = 'private' ) {
	$id = wp_insert_post( array( 'post_type' => $type, 'post_status' => $status, 'post_author' => $author, 'post_title' => $key ) );
	update_post_meta( $id, WPCPM_Enrollments::POST_TYPE === $type ? WPCPM_Enrollments::META_KEY : WPCPM_Mentor_Records::META_KEY, $key );
	return $id;
}

/** A history row about a record, as the audit writes it, dated as given: its data too, which every finished row holds. */
function a_row( $kind, $meta, $key, $at ) {
	$id = wp_insert_post( array( 'post_type' => WPCPM_Institution_Audit::POST_TYPE, 'post_status' => 'private', 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $at ), 'post_content' => 'A change.' ) );
	update_post_meta( $id, WPCPM_Institution_Audit::META_KIND, $kind );
	update_post_meta( $id, $meta, $key );
	update_post_meta( $id, WPCPM_Institution_Audit::META_DATA, array() );
	return $id;
}

/** A registration, in a state with an outcome set by hand. */
function a_registration( $address, $state, array $outcome = array() ) {
	$id = WPCPM_Student_Registration::store( array( 'name' => 'Student ' . $address, 'email' => $address, 'track' => 'Developer Track' ), 'waiting', array(), array() );
	if ( 'waiting' !== $state ) {
		WPCPM_Student_Registration::set_state( $id, $state, $outcome );
	}
	return $id;
}

function reg_state( $id ) { return get_post_meta( $id, WPCPM_Student_Registration::META_STATE, true ); }

/** The site of the main case: switched at SWITCHED_AT, the setting on, five accounts and their records. */
function the_site() {
	fresh( array( 'people_on_site' => true, 'checker_skip_airtable' => true ), switched_steps() + array( 'kept' => array( 'checker_skip_airtable' => false ) ) );
	// 70: an enrollment a school's import made on the site.
	a_record( WPCPM_Enrollments::POST_TYPE, 'enrSITE0000000070', 70 );
	// 71: a mentor activated on the site.
	a_record( WPCPM_Mentor_Records::POST_TYPE, 'mntSITE0000000071', 71 );
	// 72: an imported enrollment moved to paused after the switch.
	a_record( WPCPM_Enrollments::POST_TYPE, 'recIMPORTED000072', 72 );
	a_row( WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED, WPCPM_Institution_Audit::META_ENROLLMENT, 'recIMPORTED000072', 1798420000 );
	// 73: an imported enrollment whose only change is an email stamp, which writes no row.
	a_record( WPCPM_Enrollments::POST_TYPE, 'recMAILED00000073', 73 );
	// 74: an imported enrollment whose row is from before the switch.
	a_record( WPCPM_Enrollments::POST_TYPE, 'recBEFORE00000074', 74 );
	a_row( WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, WPCPM_Institution_Audit::META_ENROLLMENT, 'recBEFORE00000074', 1798400000 );
	// A site key held by an address, with no account yet: nobody to stamp.
	a_record( WPCPM_Enrollments::POST_TYPE, 'enrSITE0000000000', 0 );
	// A row of another kind after the switch, about 73: an email stamp writes none, the fill's row is no change.
	a_row( WPCPM_Institution_Audit::KIND_ENROLLMENT_FILLED, WPCPM_Institution_Audit::META_ENROLLMENT, 'recMAILED00000073', 1798421000 );
	$GLOBALS['writes'] = array();
}

/** Who holds the stamp now. */
function stamped() {
	$out = array();
	foreach ( $GLOBALS['umeta'] as $id => $meta ) {
		if ( isset( $meta[ KEPT ] ) ) {
			$out[] = (int) $id;
		}
	}
	sort( $out );
	return $out;
}

/** The log reduced to what wrote what. */
function write_kinds() {
	$out = array();
	foreach ( $GLOBALS['writes'] as $write ) {
		if ( 'patch' === $write[0] ) {
			$parts = array();
			foreach ( $write[1] as $key => $value ) {
				$parts[] = $key . '=' . ( $value ? '1' : '0' );
			}
			$out[] = 'patch:' . implode( ',', $parts );
		} elseif ( 'row' === $write[0] ) {
			$out[] = 'row';
		} else {
			$out[] = $write[0] . ':' . $write[1];
		}
	}
	return $out;
}

/** The people_moved rows, each as its data, actor and ground. */
function moved_rows() {
	$rows = array();
	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( WPCPM_Institution_Audit::POST_TYPE === $post->post_type && WPCPM_Institution_Audit::KIND_PEOPLE_MOVED === get_post_meta( $id, WPCPM_Institution_Audit::META_KIND, true ) ) {
			$rows[] = array( get_post_meta( $id, WPCPM_Institution_Audit::META_DATA, true ), (int) get_post_meta( $id, WPCPM_Institution_Audit::META_ACTOR, true ), get_post_meta( $id, WPCPM_Institution_Audit::META_GROUND, true ) );
		}
	}
	return $rows;
}

/** Where the first write of a kind is in the log, or -1. */
function first_at( $kind ) {
	$at = array_search( $kind, write_kinds(), true );
	return false === $at ? -1 : (int) $at;
}

/** Where the last write of a kind is in the log, or -1. */
function last_at( $prefix ) {
	$last = -1;
	foreach ( write_kinds() as $i => $kind ) {
		if ( 0 === strpos( $kind, $prefix ) ) {
			$last = $i;
		}
	}
	return $last;
}

function back_marker() {
	$all = get_option( WPCPM_People_Switch::OPT_STEPS, array() );
	return is_array( $all ) && array_key_exists( 'back', $all ) ? $all['back'] : null;
}

/** What off() answers: the two counts, the lines said after them, and why it stopped short, null when it did not. */
function back_answer( $kept, $registrations, array $lines = array(), $stopped = null ) {
	return array( 'kept' => $kept, 'registrations' => $registrations, 'lines' => $lines, 'stopped' => $stopped );
}

/** A finished way back's last line: every school's roster is still filed by the enrollments' keys until that sync. */
const SYNC_LINE = 'Run the students sync now, so that the schools\' rosters follow Airtable again.';

/** What off() answers once the way back is finished: the lines said after the two counts end with SYNC_LINE. */
function done_answer( $kept, $registrations, array $lines = array() ) {
	return back_answer( $kept, $registrations, array_merge( $lines, array( SYNC_LINE ) ) );
}

/** The sittings set aside, oldest first; 'missing' while the switch cannot say. */
function earlier_now() {
	return method_exists( 'WPCPM_People_Switch', 'earlier' ) ? WPCPM_People_Switch::earlier() : 'missing';
}

/** The keys the steps' option holds now, in order. */
function option_keys() {
	$all = get_option( WPCPM_People_Switch::OPT_STEPS, 'gone' );
	return is_array( $all ) ? array_keys( $all ) : $all;
}

$running_sentence    = 'The switch is running in another process, or one that stopped still holds its place until Monday 28 December, 01:20' . "\u{00A0}" . 'UTC. Wait, then run the command again.';
$unfinished_sentence = 'The switch was interrupted at its last step, so the record cannot be turned off from here. Run the switch again to finish it, or wp wpcredits people_switch --abandon to undo it.';
$history_sentence    = 'The change could not be written to the history, so it was not made. Try again in a while.';

echo "=== The constant ===\n";
ck( 'META_KEPT is wpcpm_people_kept, public', array( defined( 'WPCPM_People_Switch::META_KEPT' ) ? WPCPM_People_Switch::META_KEPT : null, defined( 'WPCPM_People_Switch::META_KEPT' ) && ( new ReflectionClassConstant( 'WPCPM_People_Switch', 'META_KEPT' ) )->isPublic() ), array( 'wpcpm_people_kept', true ) );

echo "\n=== off(): the kept stamps ===\n";
the_site();
$reg_one  = a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
$reg_two  = a_registration( 'wahat@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG02', 'mail' => 'sent' ) );
$reg_air  = a_registration( 'kakuu.hanako@example.org', 'written', array( 'record' => 'recSTUDENTROW0001' ) );
$reg_try  = a_registration( 'zdzblo@example.org', 'written', array( 'record' => 'recSTUDENTROW0002', 'enrollment_try' => 'enrSITE00000TRY03' ) );
$reg_half = a_registration( 'lake@example.org', 'written', array( 'enrollment_try' => 'enrSITE00000TRY04' ) );
$reg_spam = a_registration( 'bot@example.org', 'spam' );
$GLOBALS['umeta'][61] = array( 'wpcpm_student_pending_sent' => 1798419900 );
$GLOBALS['writes']    = array();
$off = WPCPM_People_Switch::off( 3 );
ck( 'it answers 3 kept and 2 registrations put back, the line that says to run the students sync after them, and no stop', $off, done_answer( 3, 2 ) );
ck( 'stamped: 70 (a site enrollment), 71 (a site mentor record), 72 (a row since the switch); not 73 (an email stamp, no row of those kinds), not 74 (a row from before)', stamped(), array( 70, 71, 72 ) );
ck( 'each stamp is the time it was written', array_values( array_map( static function ( $id ) { return abs( (int) $GLOBALS['umeta'][ $id ][ KEPT ] - time() ) < 5; }, stamped() ) ), array( true, true, true ) );
ck( 'every stamp is written before the setting, and before the row',
	array( last_at( 'umeta:' ) >= 0, last_at( 'umeta:' ) < first_at( 'patch:people_on_site=0' ), last_at( 'umeta:' ) < first_at( 'row' ), first_at( 'patch:people_on_site=0' ) < first_at( 'row' ) ),
	array( true, true, true, true ) );
ck( 'the registrations go back only after the row', first_at( 'row' ) < first_at( 'registration:' . $reg_one ) && first_at( 'row' ) < first_at( 'registration:' . $reg_two ), true );
ck( 'the two the site made into enrollments are waiting again; one written to Airtable, one written to Airtable with a try, one with a try alone and a spam one are untouched',
	array( reg_state( $reg_one ), reg_state( $reg_two ), reg_state( $reg_air ), reg_state( $reg_try ), reg_state( $reg_half ), reg_state( $reg_spam ) ),
	array( 'waiting', 'waiting', 'written', 'written', 'written', 'spam' ) );
ck( 'the setting is off, step 6\'s value put back, one row to Airtable on the manager\'s ground',
	array( WPCPM_People::on_site(), WPCPM_Settings::get()['checker_skip_airtable'], moved_rows() ),
	array( false, false, array( array( array( 'to' => 'airtable' ), 3, 'manager' ) ) ) );
ck( 'under the switch\'s lock, 300 seconds, let go at the end; the marker back is taken out',
	array( write_kinds()[0], end( $GLOBALS['writes'] ), WPCPM_Lock::$held, back_marker() ),
	array( 'take:wpcpm_people_switch:300', array( 'release', 'wpcpm_people_switch' ), array(), null ) );
ck( 'the marker back was written before the setting, with when and by whom',
	array( first_at( 'option:wpcpm_people_switch_steps' ) < first_at( 'patch:people_on_site=0' ), last_at( 'umeta:' ) < first_at( 'option:wpcpm_people_switch_steps' ) ),
	array( true, true ) );
ck( 'no guard is asked', count( array_filter( $GLOBALS['writes'], static function ( $w ) { return 'guard' === $w[0]; } ) ), 0 );
ck( 'a Feedback form 3 send kept on an account is left as it is: the daily run settles it once the record is turned on again', $GLOBALS['umeta'][61], array( 'wpcpm_student_pending_sent' => 1798419900 ) );
ck( 'the records read in one query of each type, both statuses, and the rows in one query of the three kinds',
	array_map( static function ( $q ) { return array( $q['post_type'], $q['post_status'] ?? null, isset( $q['meta_query'][0]['value'] ) ? $q['meta_query'][0]['value'] : null ); }, array_slice( $GLOBALS['queries'], 0, 3 ) ),
	array(
		array( 'wpcpm_enrollment', array( 'private', 'wpcpm_removed' ), null ),
		array( 'wpcpm_mentor_rec', array( 'private', 'wpcpm_removed' ), null ),
		array( 'wpcpm_audit_entry', 'private', array( 'enrollment_moved', 'enrollment_changed', 'mentor_rec_changed' ) ),
	) );

// The marker's content, seen by a kill right after it is written.
the_site();
$GLOBALS['kill_when'] = static function ( $entry ) { return 'option' === $entry[0] && null !== back_marker(); };
try {
	WPCPM_People_Switch::off( 3 );
} catch ( Killed $e ) {
	unset( $e );
}
$marker = back_marker();
ck( 'the marker back holds when (at), by whom (by) and how many accounts this way back kept (kept), and nothing else', array( array_keys( (array) $marker ), abs( (int) ( $marker['at'] ?? 0 ) - time() ) < 5, $marker['by'] ?? null, $marker['kept'] ?? null ), array( array( 'at', 'by', 'kept' ), true, 3, 3 ) );

// The first stamp stays.
the_site();
$GLOBALS['umeta'][70] = array( KEPT => 1798000000 );
$again                = WPCPM_People_Switch::off();
ck( 'an account stamped before keeps its first time, and is counted among the accounts this way back keeps', array( $again['kept'] ?? null, $GLOBALS['umeta'][70][ KEPT ], stamped() ), array( 3, 1798000000, array( 70, 71, 72 ) ) );

// Killed right after its first stamp, then run again: the rerun keeps the same three, and says so.
the_site();
$GLOBALS['kill_when'] = static function ( $entry ) { return 'umeta' === $entry[0]; };
try {
	WPCPM_People_Switch::off( 3 );
} catch ( Killed $e ) {
	unset( $e );
}
WPCPM_Lock::$held = array();
$after_stamp      = array( stamped(), WPCPM_People::on_site(), back_marker() );
$rerun            = WPCPM_People_Switch::off( 3 );
$rerun_list       = earlier_now();
ck( 'killed right after its first stamp: one account stamped, the setting on, no marker; run again, it keeps all three, says 3, and the sitting it sets aside says 3',
	array( $after_stamp, $rerun['kept'] ?? null, $rerun_list[0]['back']['kept'] ?? null ),
	array( array( array( 70 ), true, null ), 3, 3 ) );

// A switch whose step 7 has no stamp (an older site, or one set by hand): every row counts.
fresh( array( 'people_on_site' => true ), null );
a_record( WPCPM_Enrollments::POST_TYPE, 'recBEFORE00000074', 74 );
a_row( WPCPM_Institution_Audit::KIND_MENTOR_REC_CHANGED, WPCPM_Institution_Audit::META_MENTOR_REC, 'recMENTOR00000075', 1798400000 );
a_record( WPCPM_Mentor_Records::POST_TYPE, 'recMENTOR00000075', 75 );
a_row( WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, WPCPM_Institution_Audit::META_ENROLLMENT, 'recBEFORE00000074', 1798400000 );
WPCPM_People_Switch::off();
ck( 'with no switch time every row of those kinds counts: a mentor record\'s row as well', stamped(), array( 74, 75 ) );

echo "\n=== off(): a refused row ===\n";
the_site();
$reg_refused           = a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
$GLOBALS['refuse_row'] = true;
$refused               = WPCPM_People_Switch::off( 3 );
ck( 'the history\'s sentence', said( $refused ), array( 'wpcpm_people_history', $history_sentence ) );
ck( 'the setting back on, step 6\'s value as it left it, no registration moved, the stamps stay, the marker gone, the lock let go',
	array( WPCPM_People::on_site(), WPCPM_Settings::get()['checker_skip_airtable'], reg_state( $reg_refused ), stamped(), back_marker(), WPCPM_Lock::$held ),
	array( true, true, 'written', array( 70, 71, 72 ), null, array() ) );

echo "\n=== off() with the setting off ===\n";
fresh( array( 'people_on_site' => false ), null );
$zeros = WPCPM_People_Switch::off( 3 );
ck( 'no sitting: zeros, and nothing written: no lock taken, no stamp, no row, no guard', array( $zeros, $GLOBALS['writes'] ), array( back_answer( 0, 0 ), array() ) );
fresh( array( 'people_on_site' => false ), array( 'earlier' => array( array( 'at' => SWITCHED_AT + 60, 'by' => 3, 'back' => array( 'at' => SWITCHED_AT + 60, 'by' => 3, 'kept' => 3 ), 'steps' => switched_steps() ) ) ) );
ck( 'a sitting set aside by a completed way back: zeros, and nothing written', array( WPCPM_People_Switch::off( 3 ), $GLOBALS['writes'] ), array( back_answer( 0, 0 ), array() ) );
$interrupted_off = switched_steps();
unset( $interrupted_off[7], $interrupted_off[8] );
fresh( array( 'people_on_site' => false ), $interrupted_off );
ck( 'steps 1 to 6 stamped, the seventh not: zeros, and nothing written, as before', array( WPCPM_People_Switch::off( 3 ), $GLOBALS['writes'] ), array( back_answer( 0, 0 ), array() ) );

echo "\n=== Two ways back at once ===\n";
the_site();
a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
$GLOBALS['writes']    = array();
$GLOBALS['second']    = null;
$GLOBALS['meanwhile'] = array(
	static function ( $entry ) { return 'patch' === $entry[0] && array_key_exists( 'people_on_site', $entry[1] ); },
	static function () { $GLOBALS['second'] = WPCPM_People_Switch::off( 4 ); },
);
$first = WPCPM_People_Switch::off( 3 );
ck( 'a second call while the first holds the lock: the switch\'s sentence with its until time, and nothing written by it',
	array( said( $GLOBALS['second'] ), count( array_keys( write_kinds(), 'take refused:wpcpm_people_switch', true ) ) ),
	array( array( 'wpcpm_people_switch_running', $running_sentence ), 1 ) );
ck( 'the first ends as alone: one row, one registration back', array( $first, count( moved_rows() ) ), array( done_answer( 3, 1 ), 1 ) );
$third = WPCPM_People_Switch::off( 4 );
ck( 'one after it finds the setting off: zeros, still one row', array( $third, count( moved_rows() ) ), array( back_answer( 0, 0 ), 1 ) );

// The setting read again under the lock: another request turned it off between the first read and the lock.
the_site();
$GLOBALS['meanwhile'] = array(
	static function ( $entry ) { return 'take' === $entry[0]; },
	static function () {
		// Another request's way back, ended: the setting off and the sitting set aside.
		$GLOBALS['settings']['people_on_site']             = false;
		$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = array( 'earlier' => array( array( 'at' => time(), 'by' => 4, 'back' => array( 'at' => time(), 'by' => 4, 'kept' => 3 ), 'steps' => switched_steps() ) ) );
	},
);
$late = WPCPM_People_Switch::off( 3 );
ck( 'turned off by another request before the lock was taken: zeros with the mark that nothing was owed under the lock, no stamp, no row', array( $late, stamped(), moved_rows() ), array( back_answer( 0, 0 ) + array( 'owed' => false ), array(), array() ) );

echo "\n=== A way back killed between the setting and its row ===\n";
the_site();
$reg_killed           = a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
$GLOBALS['kill_when'] = static function ( $entry ) { return 'patch' === $entry[0] && array_key_exists( 'people_on_site', $entry[1] ) && false === $entry[1]['people_on_site']; };
try {
	WPCPM_People_Switch::off( 3 );
} catch ( Killed $e ) {
	unset( $e );
}
// A process killed lets go of nothing: its lock runs out by itself.
WPCPM_Lock::$held = array();
ck( 'killed: the setting off, no row, the marker there, the stamps written, the registration not moved',
	array( WPCPM_People::on_site(), moved_rows(), null !== back_marker(), stamped(), reg_state( $reg_killed ) ),
	array( false, array(), true, array( 70, 71, 72 ), 'written' ) );
$GLOBALS['writes'] = array();
$after_kill        = WPCPM_People_Switch::off( 5 );
ck( 'called again: the missing row, by the one who began it, the registration back, the marker gone; it answers the accounts the call cut short kept',
	array( moved_rows(), reg_state( $reg_killed ), back_marker(), $after_kill ),
	array( array( array( array( 'to' => 'airtable' ), 3, 'manager' ) ), 'waiting', null, done_answer( 3, 1 ) ) );
ck( 'and no second stamp, no setting written', array( count( array_filter( write_kinds(), static function ( $k ) { return 0 === strpos( $k, 'umeta' ) || 0 === strpos( $k, 'patch' ); } ) ) ), array( 0 ) );
ck( 'called a third time: zeros, one row', array( WPCPM_People_Switch::off( 5 ), count( moved_rows() ) ), array( back_answer( 0, 0 ), 1 ) );

// Killed after the row and before the marker was taken out (at the first registration's write): the next call writes
// no second row.
the_site();
$reg_late             = a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
$reg_late_two         = a_registration( 'wahat@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG02' ) );
$GLOBALS['writes']    = array();
$GLOBALS['kill_when'] = static function ( $entry ) { return 'registration' === $entry[0] && in_array( 'row', write_kinds(), true ); };
try {
	WPCPM_People_Switch::off( 3 );
} catch ( Killed $e ) {
	unset( $e );
}
WPCPM_Lock::$held = array();
$after_row        = WPCPM_People_Switch::off( 3 );
ck( 'killed after the row, the first registration half moved: called again, still one row, both registrations back, the marker gone',
	array( count( moved_rows() ), reg_state( $reg_late ), reg_state( $reg_late_two ), back_marker() ),
	array( 1, 'waiting', 'waiting', null ) );

// The row refused at the call that finishes: the marker stays for the next.
the_site();
$GLOBALS['kill_when'] = static function ( $entry ) { return 'patch' === $entry[0] && array_key_exists( 'people_on_site', $entry[1] ) && false === $entry[1]['people_on_site']; };
try {
	WPCPM_People_Switch::off( 3 );
} catch ( Killed $e ) {
	unset( $e );
}
WPCPM_Lock::$held      = array();
$GLOBALS['refuse_row'] = true;
$finish_refused        = WPCPM_People_Switch::off( 3 );
ck( 'the missing row refused: the history\'s sentence, the setting still off, the marker kept for the next call',
	array( said( $finish_refused ), WPCPM_People::on_site(), null !== back_marker(), moved_rows() ),
	array( array( 'wpcpm_people_history', $history_sentence ), false, true, array() ) );

echo "\n=== A switch interrupted at its last step ===\n";
$unfinished_switch   = 'The switch was interrupted at its last step, so the record cannot be turned off from here. Run the switch again to finish it.';
$sitting_freeze      = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
$interrupted         = switched_steps();
unset( $interrupted[7], $interrupted[8] );
// Step 1 keeps when the sitting's freeze began, and that freeze still holds.
$interrupted[1]['facts'] = array( 'since' => 1798416300 );
$interrupted['turning']  = array( 'at' => SWITCHED_AT, 'by' => 3 );
$interrupted['kept']     = array( 'checker_skip_airtable' => false );
fresh( array( 'people_on_site' => true, 'checker_skip_airtable' => true ), $interrupted );
$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = $sitting_freeze;
a_record( WPCPM_Enrollments::POST_TYPE, 'enrSITE0000000070', 70 );
$reg_held          = a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
$GLOBALS['writes'] = array();
$unfinished        = WPCPM_People_Switch::off( 3 );
ck( 'steps stamped, step 7 not, the setting on, the sitting\'s freeze still holding: refused, letter for letter, naming the abandon as well', said( $unfinished ), array( 'wpcpm_people_switch_unfinished', $unfinished_sentence ) );
ck( 'and nothing written: no stamp, no setting, no option, no row, no registration moved; the lock let go',
	array( array_values( array_diff( write_kinds(), array( 'take:wpcpm_people_switch:300', 'release:wpcpm_people_switch' ) ) ), stamped(), WPCPM_People::on_site(), WPCPM_Settings::get()['checker_skip_airtable'], reg_state( $reg_held ), WPCPM_Lock::$held ),
	array( array(), array(), true, true, 'written', array() ) );

// The sitting's freeze lifted by hand: the abandon refuses then, since the open site may have written, so the
// refusal names the switch alone.
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
$GLOBALS['writes'] = array();
$unfinished_open   = WPCPM_People_Switch::off( 3 );
ck( 'the same, the sitting\'s freeze lifted by hand: refused, letter for letter, naming the switch alone, and nothing written',
	array( said( $unfinished_open ), array_values( array_diff( write_kinds(), array( 'take:wpcpm_people_switch:300', 'release:wpcpm_people_switch' ) ) ), WPCPM_People::on_site() ),
	array( array( 'wpcpm_people_switch_unfinished', $unfinished_switch ), array(), true ) );
// Frozen again by hand since: a freeze holds, but not the one the sitting began under.
$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => 1798418000, 'until' => 1798425000, 'by' => 3, 'moved' => 0 );
ck( 'the same, the record frozen again by hand since: not the sitting\'s freeze, so the switch alone', said( WPCPM_People_Switch::off( 3 ) ), array( 'wpcpm_people_switch_unfinished', $unfinished_switch ) );

$interrupted_steps = switched_steps();
unset( $interrupted_steps[7], $interrupted_steps[8] );
fresh( array( 'people_on_site' => true ), $interrupted_steps );
ck( 'steps 1 to 6 stamped and no turning marker: refused all the same', said( WPCPM_People_Switch::off( 3 ) )[0] ?? null, 'wpcpm_people_switch_unfinished' );
fresh( array( 'people_on_site' => true ), array( 'turning' => array( 'at' => SWITCHED_AT, 'by' => 3 ) ) );
ck( 'the turning marker alone, no step stamped and nothing frozen: refused all the same, naming the abandon, which runs there', said( WPCPM_People_Switch::off( 3 ) ), array( 'wpcpm_people_switch_unfinished', $unfinished_sentence ) );

echo "\n=== off(): the rows that count ===\n";
the_site();
a_record( WPCPM_Enrollments::POST_TYPE, 'recSECOND00000077', 77 );
a_row( WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, WPCPM_Institution_Audit::META_ENROLLMENT, 'recSECOND00000077', SWITCHED_AT );
WPCPM_People_Switch::off( 3 );
ck( 'a row dated in the very second of the switch counts', in_array( 77, stamped(), true ), true );

// With no step stamped (a site set by hand) every row counts but the fill's own: its mentor rows are of the changing
// kind, and are told by their data, which holds the fields it filled (`fields`), as no writer of the site's own does.
fresh( array( 'people_on_site' => true ), null );
a_record( WPCPM_Mentor_Records::POST_TYPE, 'recMENTOR00000076', 76 );
$filled = a_row( WPCPM_Institution_Audit::KIND_MENTOR_REC_CHANGED, WPCPM_Institution_Audit::META_MENTOR_REC, 'recMENTOR00000076', 1798400000 );
update_post_meta( $filled, WPCPM_Institution_Audit::META_DATA, array( 'fields' => array( 'hours' => array( 'from' => '', 'to' => '10' ) ) ) );
a_record( WPCPM_Mentor_Records::POST_TYPE, 'recMENTOR00000078', 78 );
$changed = a_row( WPCPM_Institution_Audit::KIND_MENTOR_REC_CHANGED, WPCPM_Institution_Audit::META_MENTOR_REC, 'recMENTOR00000078', 1798400000 );
update_post_meta( $changed, WPCPM_Institution_Audit::META_DATA, array( 'hours' => array( 'from' => '10', 'to' => '12' ) ) );
WPCPM_People_Switch::off( 3 );
ck( 'a mentor row the fill wrote stamps nobody; a mentor row a writer of the site wrote stamps its account', stamped(), array( 78 ) );

echo "\n=== off(): a refused row after a way back cut short before its setting ===\n";
// The kept values put back and the scan booked, then killed before the setting; the next call's row refused.
fresh(
	array( 'people_on_site' => true, 'checker_skip_airtable' => true ),
	switched_steps() + array( 'kept' => array( 'checker_skip_airtable' => false, 'scan' => time() + 3600 ) )
);
$GLOBALS['kill_when'] = static function ( $entry ) { return 'schedule' === $entry[0]; };
try {
	WPCPM_People_Switch::off( 3 );
} catch ( Killed $e ) {
	unset( $e );
}
WPCPM_Lock::$held      = array();
$GLOBALS['refuse_row'] = true;
$second_refused        = WPCPM_People_Switch::off( 3 );
ck( 'the row refused: the setting on, and the Airtable tools as step 6 left them: the checker\'s switch on, the scan off the clock',
	array( said( $second_refused )[0] ?? null, WPCPM_People::on_site(), WPCPM_Settings::get()['checker_skip_airtable'], isset( $GLOBALS['cron']['wpcpm_duplicates_scan'] ) ),
	array( 'wpcpm_people_history', true, true, false ) );

echo "\n=== off(): a run the count check stopped ===\n";
the_site();
$GLOBALS['sync_runs'] = array( 'students' => 'stopped', 'mentors' => 'stopped' );
WPCPM_People_Switch::off( 3 );
ck( 'a stopped run of each sync is cancelled as its cancel does, after the row', array( array_values( array_filter( write_kinds(), static function ( $k ) { return 0 === strpos( $k, 'cancel:' ); } ) ), first_at( 'row' ) < first_at( 'cancel:students' ), $GLOBALS['sync_runs'] ), array( array( 'cancel:students', 'cancel:mentors' ), true, array() ) );
the_site();
$GLOBALS['sync_runs'] = array( 'students' => 'running', 'mentors' => 'running' );
WPCPM_People_Switch::off( 3 );
ck( 'a running one is left alone: its lock is its own', array( count( array_filter( write_kinds(), static function ( $k ) { return 0 === strpos( $k, 'cancel:' ); } ) ), $GLOBALS['sync_runs'] ), array( 0, array( 'students' => 'running', 'mentors' => 'running' ) ) );
the_site();
WPCPM_People_Switch::off( 3 );
ck( 'none stopped: nothing cancelled', count( array_filter( write_kinds(), static function ( $k ) { return 0 === strpos( $k, 'cancel:' ); } ) ), 0 );
the_site();
killed_after_setting();
$GLOBALS['sync_runs'] = array( 'mentors' => 'stopped' );
WPCPM_People_Switch::off( 3 );
ck( 'the recovery cancels a stopped run too', $GLOBALS['sync_runs'], array() );

echo "\n=== wp wpcredits setting set people_on_site off ===\n";
the_site();
$cli_reg_one = a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
$cli_reg_two = a_registration( 'wahat@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG02' ) );
ck( 'a way back through the command: its own line, then the accounts it kept and the registrations it put back',
	cli_set( 'off' ),
	array( 'success: Changed people_on_site from on to off.', 'log: Accounts kept by this way back: 3.', 'log: Registrations put back to waiting: 2.', 'log: ' . SYNC_LINE ) );

the_site();
// Three accounts kept, 70 stamped before.
$GLOBALS['umeta'][70] = array( KEPT => 1798000000 );
a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
ck( 'one account stamped before and one registration: all three counted, and the singular', cli_set( '0' ), array( 'success: Changed people_on_site from on to off.', 'log: Accounts kept by this way back: 3.', 'log: Registration put back to waiting: 1.', 'log: ' . SYNC_LINE ) );

fresh( array( 'people_on_site' => true ), switched_steps() );
a_record( WPCPM_Enrollments::POST_TYPE, 'enrSITE0000000070', 70 );
ck( 'one account kept and none put back: the singular, and the zero said', cli_set( 'off' ), array( 'success: Changed people_on_site from on to off.', 'log: Account kept by this way back: 1.', 'log: Registrations put back to waiting: 0.', 'log: ' . SYNC_LINE ) );

the_site();
$cut_reg = a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
killed_after_setting();
$GLOBALS['writes'] = array();
$cut_lines         = cli_set( 'off' );
ck( 'cut short between the setting and its row, then the command: it finishes it and says so',
	$cut_lines,
	array( 'log: An earlier way back was cut short. It is finished now.', 'log: Registration put back to waiting: 1.', 'log: ' . SYNC_LINE ) );
ck( '   one row, the registration back, the marker gone', array( count( moved_rows() ), reg_state( $cut_reg ), back_marker() ), array( 1, 'waiting', null ) );
$GLOBALS['writes'] = array();
ck( 'run once more: already off, and nothing written', array( cli_set( 'off' ), $GLOBALS['writes'] ), array( array( 'log: people_on_site is already off. Nothing was written.' ), array() ) );
ck( 'cut_short() says whether a way back was cut short', array( WPCPM_People_Switch::cut_short(), WPCPM_People_Switch::cut_short() ), array( false, false ) );
the_site();
killed_after_setting();
ck( '   and says so while one is', WPCPM_People_Switch::cut_short(), true );

echo "\n=== A completed way back sets the sitting aside ===\n";
the_site();
a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
$aside_before      = get_option( WPCPM_People_Switch::OPT_STEPS );
$GLOBALS['writes'] = array();
$aside             = WPCPM_People_Switch::off( 3 );
$aside_list        = earlier_now();
$aside_one         = is_array( $aside_list ) && isset( $aside_list[0] ) && is_array( $aside_list[0] ) ? $aside_list[0] : array();
ck( 'a way back that ends with nothing owed: the steps\' option holds the list of earlier sittings alone; no step reads stamped, no marker is left, switched_at() is 0 and nothing is cut short',
	array( $aside, option_keys(), WPCPM_People_Switch::steps(), back_marker(), WPCPM_People_Switch::switched_at(), WPCPM_People_Switch::cut_short() ),
	array( done_answer( 3, 1 ), array( 'earlier' ), array(), null, 0, false ) );
ck( 'the list holds this sitting: when it was set aside and by whom, the way back\'s marker with the accounts it kept, and the stamps and step 6\'s values as they were',
	array( is_array( $aside_list ) ? count( $aside_list ) : $aside_list, array_keys( $aside_one ), abs( (int) ( $aside_one['at'] ?? 0 ) - time() ) < 5, $aside_one['by'] ?? null, array_keys( (array) ( $aside_one['back'] ?? array() ) ), $aside_one['back']['by'] ?? null, $aside_one['back']['kept'] ?? null, ( $aside_one['steps'] ?? null ) === $aside_before ),
	array( 1, array( 'at', 'by', 'back', 'steps' ), true, 3, array( 'at', 'by', 'kept' ), 3, 3, true ) );
ck( 'set aside in the write that takes the marker out, the last before the lock is let go: two writes of the option in all, as before',
	array( array_slice( write_kinds(), -2 ), count( array_keys( write_kinds(), 'option:wpcpm_people_switch_steps', true ) ) ),
	array( array( 'option:wpcpm_people_switch_steps', 'release:wpcpm_people_switch' ), 2 ) );
$GLOBALS['writes'] = array();
ck( 'called again with the setting off: zeros, nothing written, the list as it was', array( WPCPM_People_Switch::off( 3 ), $GLOBALS['writes'], earlier_now() === $aside_list ), array( back_answer( 0, 0 ), array(), true ) );

// A second sitting, switched and taken back the same way.
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = array( 'earlier' => is_array( $aside_list ) ? $aside_list : array() ) + switched_steps();
$GLOBALS['settings']['people_on_site']             = true;
$second_back = WPCPM_People_Switch::off( 4 );
$aside_two   = earlier_now();
ck( 'a second sitting set aside after it: two, oldest first, the first as it was, the second set aside by its own way back',
	array( is_array( $aside_two ) ? count( $aside_two ) : $aside_two, ( $aside_two[0] ?? null ) === $aside_one, $aside_two[1]['by'] ?? null, $aside_two[1]['back']['by'] ?? null, option_keys() ),
	array( 2, true, 4, 4, array( 'earlier' ) ) );
ck( '   its accounts all stamped by the first way back: it keeps the same three, says 3, and the sitting it set aside says 3',
	array( $second_back['kept'] ?? null, $aside_two[1]['back']['kept'] ?? null, stamped() ),
	array( 3, 3, array( 70, 71, 72 ) ) );

// The list keeps the newest ten.
$aside_many = array();
for ( $n = 1; $n <= 10; $n++ ) {
	$aside_many[] = array( 'at' => 1798000000 + $n, 'by' => 3, 'back' => array( 'at' => 1798000000 + $n, 'by' => 3, 'kept' => 0 ), 'steps' => array( 7 => array( 'at' => 1798000000 + $n, 'by' => 3, 'facts' => array() ) ) );
}
fresh( array( 'people_on_site' => true ), array( 'earlier' => $aside_many ) + switched_steps() );
WPCPM_People_Switch::off( 3 );
$aside_ten = earlier_now();
ck( 'an eleventh sitting set aside: the list keeps the newest ten, the oldest dropped',
	array( is_array( $aside_ten ) ? count( $aside_ten ) : $aside_ten, $aside_ten[0]['at'] ?? null, ( $aside_ten[9]['steps'][7]['at'] ?? null ) === SWITCHED_AT ),
	array( 10, 1798000002, true ) );

// Cut short after the setting: nothing set aside until it is finished.
the_site();
killed_after_setting( 3 );
ck( 'a way back cut short after its setting sets nothing aside: the stamps and the marker stay, no list',
	array( isset( get_option( WPCPM_People_Switch::OPT_STEPS )[7] ), null !== back_marker(), earlier_now() ),
	array( true, true, array() ) );
WPCPM_People_Switch::off( 5 );
$aside_cut = earlier_now();
ck( 'finished by another account: set aside then, by that account, with the marker of the call that began it and the accounts that call kept',
	array( option_keys(), is_array( $aside_cut ) ? count( $aside_cut ) : $aside_cut, $aside_cut[0]['by'] ?? null, $aside_cut[0]['back']['by'] ?? null, $aside_cut[0]['back']['kept'] ?? null, isset( $aside_cut[0]['steps'][8] ) ),
	array( array( 'earlier' ), 1, 5, 3, 3, true ) );

// Refused: the change was not made, so nothing is set aside.
the_site();
$GLOBALS['refuse_row'] = true;
WPCPM_People_Switch::off( 3 );
$GLOBALS['refuse_row'] = false;
ck( 'a way back whose row is refused sets nothing aside: the stamps as they were, no list', array( isset( get_option( WPCPM_People_Switch::OPT_STEPS )[7] ), earlier_now() ), array( true, array() ) );

// A setting turned on with nothing of a switch: no sitting to set aside.
fresh( array( 'people_on_site' => true ), null );
$no_sitting_back = WPCPM_People_Switch::off( 3 );
ck( 'a way back with nothing of a switch in the option sets nothing aside: the option is left empty, as before', array( get_option( WPCPM_People_Switch::OPT_STEPS, 'gone' ), earlier_now() ), array( array(), array() ) );
ck( '   and it says to run the students sync all the same: while the setting was on, the views kept the rosters', $no_sitting_back['lines'] ?? null, array( SYNC_LINE ) );

// After step 8, which lifted the sitting's freeze and told its registrations: the way back says nothing more.
the_site();
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ][1]['facts'] = array( 'since' => 1798416300 );
$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ]                     = $sitting_freeze;
$GLOBALS['writes']                                               = array();
$after_eight                                                     = WPCPM_People_Switch::off( 3 );
ck( 'a way back made after step 8 says nothing after its two counts but that the students sync is to be run, and lifts nothing, even a freeze the sitting began under',
	array( $after_eight['lines'] ?? null, WPCPM_People_Freeze::holds(), first_at( 'option:wpcpm_people_freeze' ), option_keys() ),
	array( array( SYNC_LINE ), true, -1, array( 'earlier' ) ) );

echo "\n=== The finishing call counts what the cut-short call put back ===\n";
the_site();
$fw_one   = a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
$fw_two   = a_registration( 'wahat@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG02' ) );
$fw_three = a_registration( 'lake@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG03' ) );
// Put back long ago by an abandon, still waiting: not this way back's.
$fw_old = a_registration( 'old@example.org', 'waiting' );
update_post_meta( $fw_old, WPCPM_Student_Registration::META_OUTCOME, array( 'back' => true ) );
update_post_meta( $fw_old, WPCPM_Student_Registration::META_QUEUED, time() - 24 * HOUR_IN_SECONDS );
// Killed inside the second registration's move, after its state and before its outcome: the first went back whole.
$GLOBALS['kill_when'] = static function ( $entry ) use ( $fw_two ) { return array( 'registration', $fw_two ) === $entry && 'waiting' === reg_state( $fw_two ); };
try {
	WPCPM_People_Switch::off( 3 );
} catch ( Killed $e ) {
	unset( $e );
}
WPCPM_Lock::$held = array();
// One that arrived after it, waiting as any new one does.
$fw_new = a_registration( 'new@example.org', 'waiting' );
ck( 'killed inside the second registration\'s move: the first waits with its mark, the second waits with its old outcome, the third is still written',
	array( reg_state( $fw_one ), get_post_meta( $fw_one, WPCPM_Student_Registration::META_OUTCOME, true ), reg_state( $fw_two ), get_post_meta( $fw_two, WPCPM_Student_Registration::META_OUTCOME, true )['enrollment'] ?? null, reg_state( $fw_three ) ),
	array( 'waiting', array( 'back' => true ), 'waiting', 'enrSITE00000REG02', 'written' ) );
ck( 'finished through the command: the line counts the two the cut-short call put back and the one this call put back, and no other waiting registration',
	cli_set( 'off' ),
	array( 'log: An earlier way back was cut short. It is finished now.', 'log: Registrations put back to waiting: 3.', 'log: ' . SYNC_LINE ) );
ck( '   all three wait, the new one and the old one as they were, the sitting set aside', array( reg_state( $fw_three ), reg_state( $fw_new ), reg_state( $fw_old ), option_keys() ), array( 'waiting', 'waiting', 'waiting', array( 'earlier' ) ) );

echo "\n=== The setting turned off outside the switch ===\n";

/** The site of the main case with the setting written off by hand: no way back's marker, every step still stamped. */
function the_site_turned_off() {
	the_site();
	$GLOBALS['settings']['people_on_site'] = false;
}

/** Whether the switch finds the setting turned off outside it, or 'missing' where it cannot say. */
function outside_now() {
	return is_callable( array( 'WPCPM_People_Switch', 'turned_off_outside' ) ) ? WPCPM_People_Switch::turned_off_outside() : 'missing';
}

the_site_turned_off();
$out_one           = a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
$out_two           = a_registration( 'wahat@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG02' ) );
$out_air           = a_registration( 'kakuu.hanako@example.org', 'written', array( 'record' => 'recSTUDENTROW0001' ) );
$GLOBALS['writes'] = array();
$out_state         = array( WPCPM_People::on_site(), WPCPM_People_Switch::cut_short(), outside_now(), WPCPM_Settings::get()['checker_skip_airtable'] );
$out_back          = WPCPM_People_Switch::off( 3 );
$out_list          = earlier_now();
ck( 'the setting off, every step stamped, no marker: turned off outside the switch, nothing cut short, the Airtable tools still retired',
	$out_state, array( false, false, true, true ) );
ck( 'off() finishes it as a way back: the three accounts kept and the two registrations the site made put back; the one written to Airtable left',
	array( $out_back, stamped(), reg_state( $out_one ), reg_state( $out_two ), reg_state( $out_air ) ),
	array( done_answer( 3, 2 ), array( 70, 71, 72 ), 'waiting', 'waiting', 'written' ) );
ck( '   step 6\'s value put back, one row to Airtable on the manager\'s ground, the setting never written, the sitting set aside by its own way back',
	array( WPCPM_Settings::get()['checker_skip_airtable'], moved_rows(), first_at( 'patch:people_on_site=0' ), option_keys(), $out_list[0]['by'] ?? null, $out_list[0]['back']['by'] ?? null, $out_list[0]['back']['kept'] ?? null, outside_now() ),
	array( false, array( array( array( 'to' => 'airtable' ), 3, 'manager' ) ), -1, array( 'earlier' ), 3, 3, 3, false ) );
ck( '   under the switch\'s lock, in this order: the stamps, step 6\'s value, the marker, the row, then the registrations',
	array( write_kinds()[0] ?? null, last_at( 'umeta:' ) < first_at( 'patch:checker_skip_airtable=0' ), first_at( 'patch:checker_skip_airtable=0' ) < first_at( 'option:wpcpm_people_switch_steps' ), first_at( 'option:wpcpm_people_switch_steps' ) < first_at( 'row' ), first_at( 'row' ) < first_at( 'registration:' . $out_one ), end( $GLOBALS['writes'] ) ),
	array( 'take:wpcpm_people_switch:300', true, true, true, true, array( 'release', 'wpcpm_people_switch' ) ) );
$GLOBALS['writes'] = array();
ck( '   called again: zeros, nothing written', array( WPCPM_People_Switch::off( 3 ), $GLOBALS['writes'] ), array( back_answer( 0, 0 ), array() ) );

// Its row refused: the Airtable tools as step 6 left them, the marker taken out, so it is as it was.
the_site_turned_off();
$out_refused_reg       = a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
$GLOBALS['refuse_row'] = true;
$out_refused           = WPCPM_People_Switch::off( 3 );
$GLOBALS['refuse_row'] = false;
ck( 'its row refused: the history\'s sentence; the setting still off, the Airtable tools as step 6 left them, no marker, the registration not moved, the stamps stay, nothing set aside, still turned off outside the switch',
	array( said( $out_refused ), WPCPM_People::on_site(), WPCPM_Settings::get()['checker_skip_airtable'], back_marker(), reg_state( $out_refused_reg ), stamped(), earlier_now(), outside_now() ),
	array( array( 'wpcpm_people_history', $history_sentence ), false, true, null, 'written', array( 70, 71, 72 ), array(), true ) );
ck( '   the next call finishes it, and counts the three kept', WPCPM_People_Switch::off( 3 ), done_answer( 3, 1 ) );

// Killed right after its marker: a way back cut short, the Airtable tools already put back, which the next call ends.
the_site_turned_off();
$out_cut_reg          = a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
$GLOBALS['kill_when'] = static function ( $entry ) { return 'option' === $entry[0] && null !== back_marker(); };
try {
	WPCPM_People_Switch::off( 3 );
} catch ( Killed $e ) {
	unset( $e );
}
WPCPM_Lock::$held = array();
ck( 'killed right after its marker: cut short, the Airtable tools put back, no row, the registration not moved',
	array( WPCPM_People_Switch::cut_short(), outside_now(), WPCPM_Settings::get()['checker_skip_airtable'], moved_rows(), reg_state( $out_cut_reg ) ),
	array( true, false, false, array(), 'written' ) );
$out_cut_end = WPCPM_People_Switch::off( 5 );
ck( '   the next call ends it as a way back cut short: the row by the one who began it, the registration back, the three kept said, the sitting set aside',
	array( $out_cut_end, moved_rows(), reg_state( $out_cut_reg ), option_keys() ),
	array( done_answer( 3, 1 ), array( array( array( 'to' => 'airtable' ), 3, 'manager' ) ), 'waiting', array( 'earlier' ) ) );

// Killed after its first stamp, before step 6's value: still turned off outside the switch, and the rerun counts all.
the_site_turned_off();
$GLOBALS['kill_when'] = static function ( $entry ) { return 'umeta' === $entry[0]; };
try {
	WPCPM_People_Switch::off( 3 );
} catch ( Killed $e ) {
	unset( $e );
}
WPCPM_Lock::$held = array();
ck( 'killed after its first stamp: still turned off outside the switch; the rerun keeps all three and says 3',
	array( outside_now(), WPCPM_People_Switch::off( 3 )['kept'] ?? null ),
	array( true, 3 ) );

// The command, its dry run first.
the_site_turned_off();
$cli_out_one       = a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
a_registration( 'wahat@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG02' ) );
$GLOBALS['writes'] = array();
ck( 'setting set people_on_site off --dry-run: it says the way back would be finished, and writes nothing',
	array( cli_set( 'off', array( 'dry-run' => true ) ), $GLOBALS['writes'] ),
	array( array( 'log: Dry run: the setting was turned off outside the switch; the way back would be finished. Nothing was written.' ), array() ) );
ck( 'setting set people_on_site off: it finishes it and says so, then the accounts it kept and the registrations it put back',
	cli_set( 'off' ),
	array( 'log: The setting was turned off outside the switch. The way back is finished now.', 'log: Accounts kept by this way back: 3.', 'log: Registrations put back to waiting: 2.', 'log: ' . SYNC_LINE ) );
$GLOBALS['writes'] = array();
ck( '   run once more: already off, and nothing written', array( cli_set( 'off' ), $GLOBALS['writes'], reg_state( $cli_out_one ) ), array( array( 'log: people_on_site is already off. Nothing was written.' ), array(), 'waiting' ) );

echo "\n=== Another request finishes the way back while the command is on its way to it ===\n";
/** Run what is given as one request, answered from its own copy of the options from its first read; the copy let go after. */
function one_request( callable $run ) {
	copy_let_go();
	$GLOBALS['req_copy_on'] = true;
	try {
		return $run();
	} finally {
		copy_let_go();
		$GLOBALS['req_copy_on'] = false;
	}
}

/** Run what is given as another request, with a copy of its own: the calling request's copy is kept as it was. */
function another_request( callable $run ) {
	$mine                   = array( $GLOBALS['req_copy'], $GLOBALS['req_lists'] );
	$was_on                 = $GLOBALS['req_copy_on'];
	copy_let_go();
	$GLOBALS['req_copy_on'] = true;
	try {
		return $run();
	} finally {
		list( $GLOBALS['req_copy'], $GLOBALS['req_lists'] ) = $mine;
		$GLOBALS['req_copy_on'] = $was_on;
	}
}

/** Another request's whole way back, finished while the command is between its check and its call: its writes put by. */
function finished_meanwhile() {
	return static function () {
		another_request( static function () { WPCPM_Switch_Meanwhile::$answered = WPCPM_People_Switch::off( 5 ); } );
		$GLOBALS['writes'] = array();
	};
}

/** What the other request's way back answered. */
class WPCPM_Switch_Meanwhile {
	public static $answered = null;
}

/** The sittings set aside: how many, and who set the newest aside. */
function set_aside_by() {
	$earlier = WPCPM_People_Switch::earlier();
	$newest  = array() === $earlier ? array() : end( $earlier );
	return array( count( $earlier ), $newest['by'] ?? null );
}

// Turned off outside the switch: the command's check sees it, then another request finishes it before the command
// calls the switch. Each request is answered from its own copy, as in WordPress: the command's copy still says a way
// back is owed, and the switch, reading the steps and the setting afresh under its lock, finds none. The command says
// the setting is already off, and claims nothing.
the_site_turned_off();
$race_reg                 = a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
$GLOBALS['actor_read_in'] = '';
$GLOBALS['at_actor_read'] = finished_meanwhile();
$race_lines               = one_request( static function () { return cli_set( 'off' ); } );
ck( 'turned off outside the switch, then finished by another request between the command\'s check and its call, each request answered from its own copy: already off; the lock taken and given back, nothing else written; one went-back row, the other request\'s; one sitting set aside, by the other request',
	array( $race_lines, array_column( $GLOBALS['writes'], 0 ), $GLOBALS['actor_read_in'], WPCPM_Switch_Meanwhile::$answered['kept'] ?? null, reg_state( $race_reg ), array_column( moved_rows(), 1 ), option_keys(), set_aside_by() ),
	array( array( 'log: people_on_site is already off. Nothing was written.' ), array( 'take', 'release' ), 'finish_people_way_back', 3, 'waiting', array( 5 ), array( 'earlier' ), array( 1, 5 ) ) );

// The same with a way back cut short after its setting's write.
the_site();
$race_cut_reg = a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
killed_after_setting();
$GLOBALS['actor_read_in'] = '';
$GLOBALS['at_actor_read'] = finished_meanwhile();
$race_cut_lines           = one_request( static function () { return cli_set( 'off' ); } );
ck( 'a way back cut short, then finished by another request between the command\'s check and its call, each request answered from its own copy: already off; the lock taken and given back, nothing else written; one went-back row, by the account that began the way back; one sitting set aside, by the other request',
	array( $race_cut_lines, array_column( $GLOBALS['writes'], 0 ), $GLOBALS['actor_read_in'], WPCPM_Switch_Meanwhile::$answered['registrations'] ?? null, reg_state( $race_cut_reg ), array_column( moved_rows(), 1 ), option_keys(), set_aside_by() ),
	array( array( 'log: people_on_site is already off. Nothing was written.' ), array( 'take', 'release' ), 'finish_people_way_back', 1, 'waiting', array( 3 ), array( 'earlier' ), array( 1, 5 ) ) );

// The record on: the command turns it off, and another request's whole way back ends between the command's check and
// its call. The command's copy still says on; the switch, reading afresh under its lock, finds nothing owed. The
// command says the setting is already off, and claims no change.
the_site();
$from_on_reg              = a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
$GLOBALS['actor_read_in'] = '';
$GLOBALS['at_actor_read'] = finished_meanwhile();
$from_on_lines            = one_request( static function () { return cli_set( 'off' ); } );
ck( 'the record on, the command turning it off while another request\'s way back ends between its check and its call, each request answered from its own copy: already off, no change claimed; the lock taken and given back, nothing else written; one went-back row and one sitting set aside, both by the other request',
	array( $from_on_lines, array_column( $GLOBALS['writes'], 0 ), $GLOBALS['actor_read_in'], reg_state( $from_on_reg ), array_column( moved_rows(), 1 ), option_keys(), set_aside_by() ),
	array( array( 'log: people_on_site is already off. Nothing was written.' ), array( 'take', 'release' ), 'set_people_switch', 'waiting', array( 5 ), array( 'earlier' ), array( 1, 5 ) ) );

// Two ways back at once, each request answered from its own copy: one has read the record on, as the page it was
// pressed on did, when the other's way back ends; the lock is then its own, and the steps and the setting read afresh
// under it say nothing is owed. It writes nothing, and says so with its mark.
the_site();
$both_reg = a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
$both     = one_request(
	static function () {
		$read_on = WPCPM_People::on_site() && array() !== WPCPM_People_Switch::steps();
		another_request( static function () { WPCPM_People_Switch::off( 5 ); } );
		$GLOBALS['writes'] = array();
		return array( $read_on, WPCPM_People_Switch::off( 3 ) );
	}
);
ck( 'two ways back at once, each request answered from its own copy: the second, which read the record on, finds nothing owed under the lock and answers zeros with its mark; the lock taken and given back, nothing else written; one went-back row, by the first; one sitting set aside, by the first',
	array( $both[0], $both[1], array_column( $GLOBALS['writes'], 0 ), array_column( moved_rows(), 1 ), set_aside_by(), reg_state( $both_reg ), option_keys() ),
	array( true, back_answer( 0, 0 ) + array( 'owed' => false ), array( 'take', 'release' ), array( 5 ), array( 1, 5 ), 'waiting', array( 'earlier' ) ) );

// The record on with no steps' row (turned on by hand, the switch never run): this request reads the steps' row and
// finds it missing, then another request's way back is cut short after its setting. Under its lock the switch reads the
// steps' row afresh, past the request's list of rows found missing, finds the way back cut short, and finishes it.
the_site();
unset( $GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] );
$missing_reg = a_registration( 'pad@example.org', 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
$missing     = one_request(
	static function () {
		$read = array( WPCPM_People::on_site(), WPCPM_People_Switch::steps(), isset( $GLOBALS['req_lists']['notoptions'][ WPCPM_People_Switch::OPT_STEPS ] ) );
		another_request( static function () { killed_after_setting( 5 ); } );
		$GLOBALS['writes'] = array();
		return array( $read, WPCPM_People_Switch::off( 3 ) );
	}
);
ck( 'the record on with no steps\' row, found missing by this request; another request\'s way back cut short after its setting; this request\'s way back reads the steps\' row afresh under its lock and finishes it: no mark that nothing was owed, its row by the account that began it, the registration back, nothing left cut short',
	array( $missing[0], array_key_exists( 'owed', (array) $missing[1] ), $missing[1]['registrations'] ?? null, array_column( moved_rows(), 1 ), reg_state( $missing_reg ), WPCPM_People_Switch::cut_short() ),
	array( array( true, array(), true ), false, 1, array( 5 ), 'waiting', false ) );

// A read of the steps' row or the setting's that fails under the lock may hide a way back owed: nothing is written, and
// the person is told so in one sentence true of every state the read could have found, the record on, turned off
// outside the switch, or a way back cut short (which the command then does not call finished).
$unread_sentence = 'The setting could not be read just now, so the switch wrote nothing. Try again in a while.';
foreach ( array( WPCPM_People_Switch::OPT_STEPS => 'the steps\' row', WPCPM_Settings::OPT_NAME => 'the setting\'s row' ) as $row => $named ) {
	the_site();
	$GLOBALS['wpdb_fail_read'] = $row;
	$unread                    = WPCPM_People_Switch::off( 3 );
	$GLOBALS['wpdb_fail_read'] = '';
	ck( 'a read of ' . $named . ' that fails under the lock: the sentence that says the setting could not be read and the switch wrote nothing; the lock taken and given back, nothing else written; the record on, no row',
		array( said( $unread ), array_column( $GLOBALS['writes'], 0 ), WPCPM_People::on_site(), count( moved_rows() ) ),
		array( array( 'wpcpm_people_switch_setting', $unread_sentence ), array( 'take', 'release' ), true, 0 ) );

	the_site_turned_off();
	$GLOBALS['writes']         = array();
	$GLOBALS['wpdb_fail_read'] = $row;
	$unread_outside            = WPCPM_People_Switch::off( 3 );
	$GLOBALS['wpdb_fail_read'] = '';
	ck( '   and with the setting turned off outside the switch: the same sentence, nothing else written, the way back still owed and no row',
		array( said( $unread_outside ), array_column( $GLOBALS['writes'], 0 ), outside_now(), count( moved_rows() ) ),
		array( array( 'wpcpm_people_switch_setting', $unread_sentence ), array( 'take', 'release' ), true, 0 ) );

	the_site();
	killed_after_setting();
	$GLOBALS['writes']         = array();
	$GLOBALS['wpdb_fail_read'] = $row;
	$unread_lines              = cli_set( 'off' );
	$GLOBALS['wpdb_fail_read'] = '';
	ck( '   and with a way back cut short, through the command: the same sentence as the error, nothing else written, the way back still cut short',
		array( $unread_lines, array_column( $GLOBALS['writes'], 0 ), WPCPM_People_Switch::cut_short(), count( moved_rows() ) ),
		array( array( 'error: ' . $unread_sentence ), array( 'take', 'release' ), true, 0 ) );
}

// A way back cut short that kept no account and has nothing to put back answers zeros too, and the command finished it:
// it says so, with its zero.
fresh( array( 'people_on_site' => true, 'checker_skip_airtable' => true ), switched_steps() + array( 'kept' => array( 'checker_skip_airtable' => false ) ) );
killed_after_setting();
ck( 'a way back cut short that kept no account and has nothing to put back: the command finishes it and says so, with the zero; its row, the sitting set aside',
	array( cli_set( 'off' ), count( moved_rows() ), option_keys() ),
	array( array( 'log: An earlier way back was cut short. It is finished now.', 'log: Registrations put back to waiting: 0.', 'log: ' . SYNC_LINE ), 1, array( 'earlier' ) ) );

echo "\n=== The setting's dry run after a way back cut short ===\n";
the_site();
killed_after_setting();
$GLOBALS['writes'] = array();
ck( 'a way back cut short, then setting set people_on_site off --dry-run: it says the earlier way back would be finished, writes nothing, and the marker stays',
	array( cli_set( 'off', array( 'dry-run' => true ) ), $GLOBALS['writes'], null !== back_marker() ),
	array( array( 'log: Dry run: an earlier way back was cut short; it would be finished. Nothing was written.' ), array(), true ) );
cli_set( 'off' );
$GLOBALS['writes'] = array();
ck( 'once it is finished the dry run says what it said before: already off, nothing written',
	array( cli_set( 'off', array( 'dry-run' => true ) ), $GLOBALS['writes'] ),
	array( array( 'log: people_on_site is already off. Nothing was written.' ), array() ) );

echo "\n=== kept() and clear_kept() ===\n";
the_site();
WPCPM_People_Switch::off( 3 );
$GLOBALS['umeta'][80] = array( 'nickname' => 'someone-else' );
ck( 'kept() lists 70, 71, 72 in ID order, from one query by the meta key',
	array( WPCPM_People_Switch::kept(), array_map( static function ( $q ) { return $q['meta_key'] ?? null; }, $GLOBALS['user_queries'] ) ),
	array( array( 70, 71, 72 ), array( KEPT ) ) );
ck( 'clear_kept() answers them and leaves none, and nothing else of an account', array( WPCPM_People_Switch::clear_kept(), stamped(), WPCPM_People_Switch::kept(), $GLOBALS['umeta'][80] ), array( array( 70, 71, 72 ), array(), array(), array( 'nickname' => 'someone-else' ) ) );

echo "\n=== The source ===\n";
$source = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-people-switch.php' );
ck( 'the switch never calls requeue(): a spam registration is the hourly run\'s to put back, not the way back\'s', preg_match( '/requeue\s*\(/', $source ), 0 );

echo "\n=== Both syncs' suites with the switch's class loaded ===\n";
foreach ( array( 'bin/test-students-sync.php', 'bin/test-mentors-sync.php' ) as $suite ) {
	$out  = array();
	$code = 0;
	exec( 'WPCPM_LOAD_PEOPLE_SWITCH=1 ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( dirname( __DIR__ ) . '/' . $suite ) . ' 2>&1', $out, $code );
	$loaded = (bool) preg_grep( '/^the switch\'s class is loaded from the start$/', array_map( static function ( $l ) { return preg_replace( '/^\s*ok\s+/', '', $l ); }, $out ) );
	ck( $suite . ' with the switch\'s class loaded from the start: every check passes, its recordings of the off branch among them', array( $code, $loaded ), array( 0, true ) );
}

echo "\n" . ( 0 === $fail ? "ALL PASS ($checks checks)" : "$fail FAILED of $checks" ) . "\n";
exit( $fail ? 1 : 0 );
