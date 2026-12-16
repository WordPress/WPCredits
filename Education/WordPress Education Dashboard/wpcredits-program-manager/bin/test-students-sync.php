<?php
/**
 * The students sync's Students-table pass, the institution stamp, and the roster it writes.
 *
 * The sync that provisions every student account gained a second job in the Institutions
 * module (design spec section 8.1): read the Students table once into a per-institution
 * index, join each report to its Students row by email, and stamp the account with its
 * institution's record ID. What this suite pins:
 *
 * - the thirteen columns the pass asks for exist in the Students fixture by exact name,
 *   and the fake Airtable returns only what was asked for, so a column the sync forgot to
 *   request is an absent value here rather than a quiet blank in production;
 * - the reconciliation card's numbers against a synthetic base shaped to the spec's
 *   measured ones (31 / 19 / 10 / 9 / 3) and the reference institution of the spec (15 / 8 / 2 / 5);
 * - whose word the stamp is on: `students` from a joined row, `reports` only when the
 *   Students table has no row for the address at all, and no stamp at all when the row it
 *   does have names no institution, when one address is filed under two institutions, and
 *   again after the student leaves the synced set;
 * - the accessibility disclosure never reaches a roster row, while `wpcpm_student_program`
 *   keeps every key it had, plus `institution_source`;
 * - `Hours` is asked for, carried onto the roster row and into the cached program block, and
 *   arrives as the base holds it: fractional values undivided, a logged 0 told apart from a
 *   cell nobody has filled in, and a count past the target neither clamped nor doubted;
 * - a roster edit or an import that lands between the run's Students-table read and its
 *   `finish()` survives the rewrite, on a roster the run refilled and on one it would have
 *   emptied, and the run after it - which read the table with the edit in it - replaces it;
 * - which of two report rows for one address an account follows is decided, not inherited
 *   from arrival order: a re-enrolled student moves to this term's row, a fresh pair follows
 *   the row created last whichever came back first, an account on a live row stays on it, a
 *   stamp for a record the run no longer fetches is replaced, and one account under two
 *   addresses is still the conflict it was;
 * - the account keeps the last course status the sync saw while the report says Pending
 *   graduation (and Paused on the way there), takes the new course when the student is on one
 *   again, including a track the site does not run yet, which then names no course until a track
 *   holds it, keeps the course its replaced row named on the first run after an update, and a
 *   pending student the site knows no course for is seeded once from their Feedback row's Course:
 *   a batch of addresses to a request, matched case-insensitively, the account's own address where
 *   the report has none, no row for a student with no address at all, the row the surveys' stamp
 *   trusts or else the row they would choose, the Course kept as read, a refused read noted and
 *   never stopped on, and no request at all once everyone waiting has been answered;
 * - a mentor read refused for the run (a rate limit) stops the tick and is resumed, while a
 *   404 for one mentor is that one mentor's; and a refused page read is retried when the
 *   base said to come back, not when a stalled-run timer happens to fire, while a credential
 *   error stops the run for good;
 * - `people_shadow` (People R1, A16a): off, a whole run makes the requests and the writes it made before the
 *   setting existed, pinned from a recording of the code as it stood; on, the run lists `record` after
 *   `provision` and writes its outputs once, before it, through a setting turned either way mid-run and a tick
 *   that dies on the way.
 *
 * Every address is under example.test and every name is invented.
 *
 * Run from the plugin root:  php bin/test-students-sync.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
// Run again by bin/test-people-way-back.php with the switch's class loaded from the start: every check below then
// passes with it loaded, the recordings of the off branch among them.
if ( getenv( 'WPCPM_LOAD_PEOPLE_SWITCH' ) ) {
	require_once __DIR__ . '/../includes/modules/class-wpcpm-people-switch.php';
}
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opts']     = array();
$GLOBALS['users']    = array();
$GLOBALS['umeta']    = array();
$GLOBALS['cron']     = array();
$GLOBALS['airtable'] = array();
$GLOBALS['fetches']  = array();
$GLOBALS['states']   = array();

/**
 * The recording of the people_shadow pin (People R1, A16a): every request to Airtable and every write the sync
 * makes, in the order made, with its values. Off while `$GLOBALS['rec']` is not an array, so every other check
 * runs as before. The tick lock's statements reach the options table by `$wpdb`, not by `update_option()`: each
 * entry first takes up the statements sent since the last one, so they stand in their place in the order.
 *
 * @param string $op   What was done.
 * @param mixed  ...$args What it was done with.
 */
function rec( $op, ...$args ) {
	if ( ! isset( $GLOBALS['rec'] ) || ! is_array( $GLOBALS['rec'] ) ) {
		return;
	}

	rec_lock_statements();

	$GLOBALS['rec'][] = array_merge( array( $op ), $args );
}

/** The tick lock's statements sent since the recording last looked, each as an entry of its own. */
function rec_lock_statements() {
	$sent = isset( $GLOBALS['wpdb']->statements ) ? $GLOBALS['wpdb']->statements : array();
	$seen = isset( $GLOBALS['rec_lock_seen'] ) ? (int) $GLOBALS['rec_lock_seen'] : 0;

	foreach ( array_slice( $sent, $seen ) as $sql ) {
		// A read of the freeze's row (`WPCPM_People_Freeze::holds_fresh()`) is a read, counted on its own
		// (`$GLOBALS['freeze_row_reads']`), so the recordings keep what a run writes and sends.
		if ( "SELECT option_value FROM wp_options WHERE option_name = 'wpcpm_people_freeze'" === $sql ) {
			$GLOBALS['freeze_row_reads'] = ( $GLOBALS['freeze_row_reads'] ?? 0 ) + 1;
			continue;
		}
		$GLOBALS['rec'][] = array( 'lock_sql', $sql );
	}

	$GLOBALS['rec_lock_seen'] = count( $sent );
}

class WP_Error {
	private $code, $message, $data;
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_message() { return $this->message; }
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}

/**
 * A user hydrated from `$GLOBALS['users']`, whose role changes are written back.
 *
 * `revoke_departed()` builds a fresh `new WP_User( $id )` and reads `->roles` on it, so a
 * stub that kept roles on the object alone would show the sync a stale list.
 */
class WP_User {
	public $ID = 0, $user_login = '', $user_email = '', $display_name = '', $user_url = '', $roles = array();
	public function __construct( $id = 0 ) {
		$this->ID = (int) $id;
		$data     = $GLOBALS['users'][ $this->ID ] ?? array();

		$this->user_login   = $data['login'] ?? '';
		$this->user_email   = $data['email'] ?? '';
		$this->display_name = $data['name'] ?? '';
		$this->user_url     = $data['url'] ?? '';
		$this->roles        = $data['roles'] ?? array();
	}
	public function exists() { return $this->ID > 0; }
	public function add_role( $r ) { $this->roles = array_values( array_unique( array_merge( $this->roles, array( $r ) ) ) ); $this->save(); }
	public function remove_role( $r ) { $this->roles = array_values( array_diff( $this->roles, array( $r ) ) ); $this->save(); }
	public function set_role( $r ) { $this->roles = array( $r ); $this->save(); }
	private function save() { rec( 'roles', $this->ID, $this->roles ); $GLOBALS['users'][ $this->ID ]['roles'] = $this->roles; }
}
class WP_Post { public $ID = 0, $post_title = '', $post_type = '', $post_status = 'publish'; }

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function _x( $s, $c, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return $s; }
function esc_url_raw( $s, $p = null ) { return $s; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_email( $s ) { return trim( (string) $s ); }
function is_email( $s ) { return false !== filter_var( (string) $s, FILTER_VALIDATE_EMAIL ); }
function sanitize_user( $s, $strict = false ) { return preg_replace( $strict ? '/[^a-z0-9 _.\-@]/i' : '/[^a-z0-9 _.\-@]/i', '', (string) $s ); }
function wp_generate_password() { return 'not-a-real-password'; }
// A mail log: the sync sends nothing, and the checks below hold it to that.
if ( ! function_exists( 'wp_mail' ) ) { function wp_mail() { rec( 'wp_mail', func_get_args() ); $GLOBALS['mail_log'][] = func_get_args(); return true; } }
function absint( $v ) { return abs( (int) $v ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function add_action() {} function remove_filter() { return true; }
function do_action() { rec( 'do_action', func_get_args() ); }
function number_format_i18n( $n, $d = 0 ) { return (string) round( $n, $d ); }
// Core's `remove_accents()`, as far as the names of the checks below reach it. The letters are
// written as escapes, as the suites write every non-ASCII character.
function remove_accents( $text, $locale = '' ) { return strtr( (string) $text, array( "\u{00C1}" => 'A', "\u{00E1}" => 'a', "\u{00C9}" => 'E', "\u{00E9}" => 'e', "\u{0141}" => 'L', "\u{0142}" => 'l', "\u{00D6}" => 'O', "\u{00F6}" => 'o' ) ); }
function wp_date( $f, $t = null ) { return gmdate( $f, null === $t ? time() : $t ); }
/**
 * `get_option()`, with what another request does the moment before a read: `$GLOBALS['on_read'][ key ]`, fired once
 * and forgotten (the freeze written between a start's own check and its write of the state).
 */
function get_option( $k, $d = false ) {
	if ( isset( $GLOBALS['on_read'][ $k ] ) && is_callable( $GLOBALS['on_read'][ $k ] ) ) {
		$then = $GLOBALS['on_read'][ $k ];
		unset( $GLOBALS['on_read'][ $k ] );
		$then();
	}

	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		return copied_option( $k, $d );
	}

	return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d;
}
/**
 * The request's own copies of the options, as WordPress keeps them in its object cache, for the checks that turn them
 * on (`$GLOBALS['request_copies']`): an option once read is answered from its copy, and one read while absent from the
 * list of options known absent (`notoptions`), until this request writes it. Another request's write is a write
 * straight into `$GLOBALS['opts']`, so this request's copy stays as it was. Each read that reaches the table is
 * counted (`$GLOBALS['option_reads']`).
 */
$GLOBALS['ocache']       = array();
$GLOBALS['option_reads'] = array();
if ( ! function_exists( 'wp_cache_get' ) ) {
	function wp_cache_get( $k, $g = '', $force = false, &$found = null ) {
		$found = isset( $GLOBALS['ocache'][ $g ] ) && array_key_exists( $k, $GLOBALS['ocache'][ $g ] );
		return $found ? $GLOBALS['ocache'][ $g ][ $k ] : false;
	}
	function wp_cache_set( $k, $v, $g = '', $e = 0 ) { $GLOBALS['ocache'][ $g ][ $k ] = $v; return true; }
	function wp_cache_delete( $k, $g = '' ) { unset( $GLOBALS['ocache'][ $g ][ $k ] ); return true; }
}
/**
 * An option read through the request's copies.
 *
 * @param string $k The option.
 * @param mixed  $d What an absent option answers.
 * @return mixed
 */
function copied_option( $k, $d ) {
	$absent = wp_cache_get( 'notoptions', 'options' );
	if ( is_array( $absent ) && isset( $absent[ $k ] ) ) {
		return $d;
	}
	$copy = wp_cache_get( $k, 'options', false, $found );
	if ( $found ) {
		return $copy;
	}
	$GLOBALS['option_reads'][ $k ] = ( $GLOBALS['option_reads'][ $k ] ?? 0 ) + 1;
	if ( array_key_exists( $k, $GLOBALS['opts'] ) ) {
		wp_cache_set( $k, $GLOBALS['opts'][ $k ], 'options' );
		return $GLOBALS['opts'][ $k ];
	}
	$absent       = is_array( $absent ) ? $absent : array();
	$absent[ $k ] = true;
	wp_cache_set( 'notoptions', $absent, 'options' );
	return $d;
}
/**
 * This request's own write of an option, as core keeps its copies: the value copied, its name known present.
 *
 * @param string $k       The option.
 * @param mixed  $v       Its value.
 * @param bool   $deleted Whether it was deleted.
 */
function copied_write( $k, $v, $deleted = false ) {
	if ( empty( $GLOBALS['request_copies'] ) ) {
		return;
	}
	$absent = wp_cache_get( 'notoptions', 'options' );
	$absent = is_array( $absent ) ? $absent : array();
	if ( $deleted ) {
		wp_cache_delete( $k, 'options' );
		$absent[ $k ] = true;
	} else {
		wp_cache_set( $k, $v, 'options' );
		unset( $absent[ $k ] );
	}
	wp_cache_set( 'notoptions', $absent, 'options' );
}
/**
 * `update_option()`, keeping every version of the sync's own state.
 *
 * A tick runs every phase to completion, so by the time `run_tick()` returns the state option
 * has been deleted and the rows the Students pass built are gone. They are written back after
 * each phase step, though, so keeping each write is how a suite that cannot pause a tick can
 * still read what one phase handed to the next.
 */
function update_option( $k, $v, $a = null ) {
	rec( 'update_option', $k, $v, $a );
	$GLOBALS['opts'][ $k ] = $v;
	copied_write( $k, $v );

	if ( WPCPM_Students_Sync::OPT_STATE === $k ) {
		$GLOBALS['states'][] = $v;
	}

	// What another request does the moment after this write: fired once, and forgotten (1.123.58).
	if ( isset( $GLOBALS['after_write'][ $k ] ) && is_callable( $GLOBALS['after_write'][ $k ] ) ) {
		$then = $GLOBALS['after_write'][ $k ];
		unset( $GLOBALS['after_write'][ $k ] );
		$then();
	}

	return true;
}
function add_option( $k, $v, $x = '', $a = null ) { rec( 'add_option', $k, $v, $a ); if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; } $GLOBALS['opts'][ $k ] = $v; copied_write( $k, $v ); return true; }
function delete_option( $k ) { rec( 'delete_option', $k ); unset( $GLOBALS['opts'][ $k ] ); copied_write( $k, null, true ); return true; }
function wp_next_scheduled( $h ) { return isset( $GLOBALS['cron'][ $h ] ) ? $GLOBALS['cron'][ $h ] : false; }
function wp_get_scheduled_event( $h ) { return false; }
function wp_schedule_event() { rec( 'wp_schedule_event', func_get_args() ); return true; }
function wp_schedule_single_event( $when, $hook ) { rec( 'wp_schedule_single_event', $when, $hook ); $GLOBALS['cron'][ $hook ] = (int) $when; return true; }
function wp_clear_scheduled_hook( $h = '' ) { rec( 'wp_clear_scheduled_hook', $h ); unset( $GLOBALS['cron'][ $h ] ); return 1; }

// As core's: an ID that is not a number, a row object among them, reads nothing (get_metadata_raw()).
// Each read is counted by account and key (`$GLOBALS['meta_reads']`), and a check may act on one (`$GLOBALS['on_meta_read']`).
function get_user_meta( $id, $key, $single = false ) {
	if ( is_numeric( $id ) ) {
		$GLOBALS['meta_reads'][ (int) $id ][ $key ] = ( $GLOBALS['meta_reads'][ (int) $id ][ $key ] ?? 0 ) + 1;
		if ( isset( $GLOBALS['on_meta_read'] ) && is_callable( $GLOBALS['on_meta_read'] ) ) {
			call_user_func( $GLOBALS['on_meta_read'], (int) $id, $key );
		}
	}
	return is_numeric( $id ) ? ( $GLOBALS['umeta'][ (int) $id ][ $key ] ?? '' ) : false;
}
// As core's: what is written is unslashed first, at any depth, so words reach it as slashed copies.
function update_user_meta( $id, $key, $value ) { rec( 'update_user_meta', $id, $key, $value ); if ( ! empty( $GLOBALS['meta_throw'][ $key ] ) ) { throw new RuntimeException( 'The database refused the write.' ); } if ( ! empty( $GLOBALS['meta_false'][ $key ] ) ) { return false; } $GLOBALS['meta_writes'][] = array( 'update', (int) $id, $key ); $GLOBALS['umeta'][ (int) $id ][ $key ] = stripslashes_deep( $value ); return true; }
function wp_slash( $v ) { if ( is_array( $v ) ) { return array_map( 'wp_slash', $v ); } return is_string( $v ) ? addslashes( $v ) : $v; }
function stripslashes_deep( $v ) { return is_array( $v ) ? array_map( 'stripslashes_deep', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function delete_user_meta( $id, $key ) { rec( 'delete_user_meta', $id, $key ); $GLOBALS['meta_writes'][] = array( 'delete', (int) $id, $key ); unset( $GLOBALS['umeta'][ (int) $id ][ $key ] ); return true; }
function metadata_exists( $type, $id, $key ) { return 'user' === $type && isset( $GLOBALS['umeta'][ (int) $id ] ) && array_key_exists( $key, $GLOBALS['umeta'][ (int) $id ] ); }

function get_user_by( $field, $value ) {
	if ( 'id' === $field ) {
		return isset( $GLOBALS['users'][ (int) $value ] ) ? new WP_User( (int) $value ) : false;
	}

	foreach ( $GLOBALS['users'] as $id => $data ) {
		if ( 'email' === $field && strtolower( $data['email'] ) === strtolower( (string) $value ) ) {
			return new WP_User( $id );
		}
	}

	return false;
}
function username_exists( $login ) {
	foreach ( $GLOBALS['users'] as $id => $data ) {
		if ( $data['login'] === $login ) {
			return $id;
		}
	}

	return false;
}
// The mentors sync's link to an existing account sets the address the profile names. As core's, it
// expects its input slashed (it slashes the stored user, merges, and the insert unslashes the row);
// what it was handed is kept as well, for the check that it was handed a slashed copy.
function wp_update_user( array $data ) {
	rec( 'wp_update_user', $data );
	$GLOBALS['user_updates'][] = $data;
	if ( isset( $data['user_url'] ) ) { $GLOBALS['users'][ (int) $data['ID'] ]['url'] = stripslashes( (string) $data['user_url'] ); }
	return (int) $data['ID'];
}
function wp_insert_user( array $data ) {
	static $next = 500;

	rec( 'wp_insert_user', $data );

	if ( get_user_by( 'email', $data['user_email'] ) ) {
		return new WP_Error( 'existing_user_email', 'Sorry, that email address is already used!' );
	}

	// The people_shadow pin numbers the accounts its run makes from a base of its own, so a check added before it
	// that makes accounts leaves its recording as it was.
	$id = isset( $GLOBALS['next_user_id'] ) ? ++$GLOBALS['next_user_id'] : ++$next;

	// Unslashed, as core's insert unslashes the row: the helper hands it a slashed copy.
	$GLOBALS['users'][ $id ] = array(
		'login' => $data['user_login'],
		'email' => stripslashes( $data['user_email'] ),
		'name'  => stripslashes( $data['display_name'] ?? '' ),
		'roles' => array( $data['role'] ),
	);

	return $id;
}

/**
 * Users by exact meta match, or by a meta key existing, honoring `fields`.
 */
function get_users( $args = array() ) {
	$GLOBALS['user_queries'] = ( $GLOBALS['user_queries'] ?? 0 ) + 1;
	$out                     = array();

	foreach ( $GLOBALS['umeta'] as $id => $meta ) {
		if ( isset( $args['meta_key'] ) ) {
			// A key with no value asked for is "has the key", as core reads it (the owing accounts, 1.123.95).
			if ( ! isset( $meta[ $args['meta_key'] ] ) || ( array_key_exists( 'meta_value', $args ) && $meta[ $args['meta_key'] ] !== $args['meta_value'] ) ) {
				continue;
			}
		} elseif ( isset( $args['meta_query'][0]['key'] ) ) {
			if ( ! array_key_exists( $args['meta_query'][0]['key'], $meta ) ) {
				continue;
			}
		}

		// `$GLOBALS['users_as_rows']` answers an ID query with stdClass rows, as this program's site
		// does (WPCPM_Roles::id_of(); the deep check of 1.109.1, SURFACES-3).
		if ( 'ID' === ( $args['fields'] ?? 'all' ) ) {
			$out[] = empty( $GLOBALS['users_as_rows'] ) ? (int) $id : (object) array( 'ID' => (int) $id );
		} else {
			$out[] = new WP_User( $id );
		}
	}

	return $out;
}

// The count the syncs' guard is given (1.123.58), over the accounts' meta below.
require_once __DIR__ . '/stubs/user-count-query.php';

/**
 * An Airtable that answers from `$GLOBALS['airtable'][ table ]`.
 *
 * Two things are faithful on purpose. Only the requested columns come back, as the API
 * does it, so a column the sync forgot to ask for is absent rather than empty. And the
 * reports table is filtered by the status formula, so a reports row in a status the
 * settings do not track is never seen, which is the production truth the reconciliation
 * numbers have to be read against.
 *
 * Three more things can be arranged. `$GLOBALS['fetch_error'][ table ]` and
 * `$GLOBALS['get_record_error']` are answered instead of a page or a record, so a run can be
 * shown a rate limit or a dead connection. `$GLOBALS['after_read'][ table ]` is a callback
 * fired once, the moment that table's page has been built and before it is returned: what a
 * school member or an import does on the site while the sync is between its read and its
 * finish. And a fixture record's own `createdTime` is honored, because which of two report
 * rows for one address was created last is now something the sync decides on.
 */
class WPCPM_Airtable {
	const RECORD_ID_PATTERN = '/^rec[A-Za-z0-9]{14}$/';
	public static function is_record_id( $value ) { return is_scalar( $value ) && 1 === preg_match( self::RECORD_ID_PATTERN, trim( (string) $value ) ); }
	public function __construct( $settings = null ) {}
	/** The timeout a caller gave this client (1.123.95), recorded with each read and write; 20 as the real one's. */
	private $timeout = 20;
	public function set_timeout( $seconds ) { $this->timeout = max( 1, min( 20, (float) $seconds ) ); return $this; }
	/** A slow base: each read or write moves the retry's clock on by `$GLOBALS['g_step']` seconds. */
	private static function tick() {
		if ( ! empty( $GLOBALS['g_step'] ) ) {
			$GLOBALS['g_clock'] += $GLOBALS['g_step'];
		}
	}
	public function formula_in( $field, array $values, $lower = false ) {
		$values = array_values( array_map( 'strval', $values ) );

		return 'IN:' . json_encode( array( 'field' => $field, 'values' => $lower ? array_map( 'strtolower', $values ) : $values, 'lower' => (bool) $lower ) );
	}
	/**
	 * One record by ID, as `phase_mentors()` reads mentor cards.
	 *
	 * A record the table does not hold is a 404 the way the real client answers one:
	 * `wpcpm_airtable_error` with the status in the error data, which is the shape the sync
	 * tells "this one record is gone" from "the base is refusing me" by.
	 */
	public function get_record( $table, $id ) {
		rec( 'airtable_get_record', $table, $id, $this->timeout );
		$GLOBALS['fetches'][] = array( 'table' => $table, 'get' => $id, 'timeout' => $this->timeout );
		self::tick();

		// A fault inside the read, or the base not answering, for one record (the retry's step, 1.123.95).
		if ( ! empty( $GLOBALS['throw_on'][ $id ] ) ) {
			throw new RuntimeException( 'A fault inside the read.' );
		}

		if ( isset( $GLOBALS['transport_on'][ $id ] ) ) {
			return $GLOBALS['transport_on'][ $id ] instanceof WP_Error ? $GLOBALS['transport_on'][ $id ] : new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		}

		if ( isset( $GLOBALS['get_record_error'] ) && $GLOBALS['get_record_error'] instanceof WP_Error ) {
			return $GLOBALS['get_record_error'];
		}

		foreach ( $GLOBALS['airtable'][ $table ] ?? array() as $record ) {
			if ( $record['id'] === $id ) {
				// `$GLOBALS['live'][ id ]`: what the records hold now, read after the run's own read of the table (1.123.95).
				return array( 'id' => $record['id'], 'createdTime' => $record['createdTime'] ?? '2026-01-05T10:00:00.000Z', 'fields' => array_merge( $record['fields'], $GLOBALS['live'][ $id ] ?? array() ) );
			}
		}

		return new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 404): NOT_FOUND', array( 'status' => 404 ) );
	}
	public function fetch_page( $table, array $args = array() ) {
		$wanted = isset( $args['fields'] ) ? (array) $args['fields'] : array();
		$filter = null;

		rec( 'airtable_fetch_page', $table, $args );
		$GLOBALS['fetches'][] = array( 'table' => $table, 'fields' => $wanted );

		if ( isset( $GLOBALS['fetch_error'][ $table ] ) && $GLOBALS['fetch_error'][ $table ] instanceof WP_Error ) {
			return $GLOBALS['fetch_error'][ $table ];
		}

		if ( ! empty( $args['formula'] ) && 0 === strpos( $args['formula'], 'IN:' ) ) {
			$filter = json_decode( substr( $args['formula'], 3 ), true );
		}

		$out = array();

		foreach ( $GLOBALS['airtable'][ $table ] ?? array() as $record ) {
			$cells = $record['fields'];

			$cell = (string) ( $cells[ $filter['field'] ?? '' ] ?? '' );

			if ( $filter && ! in_array( empty( $filter['lower'] ) ? $cell : strtolower( $cell ), $filter['values'], true ) ) {
				continue;
			}

			if ( $wanted ) {
				$cells = array_intersect_key( $cells, array_flip( $wanted ) );
			}

			$out[] = array( 'id' => $record['id'], 'createdTime' => $record['createdTime'] ?? '2026-01-05T10:00:00.000Z', 'fields' => $cells );
		}

		// Fires once and forgets itself, so what it does lands inside exactly one run.
		if ( isset( $GLOBALS['after_read'][ $table ] ) && is_callable( $GLOBALS['after_read'][ $table ] ) ) {
			$callback = $GLOBALS['after_read'][ $table ];
			unset( $GLOBALS['after_read'][ $table ] );
			$callback();
		}

		// `$GLOBALS['pages_left'][ table ]` pages the table: the same records on each page, and an
		// offset to the next while pages are left, so a phase can be shown a long read.
		$more = false;

		if ( ! empty( $GLOBALS['pages_left'][ $table ] ) ) {
			--$GLOBALS['pages_left'][ $table ];
			$more = $GLOBALS['pages_left'][ $table ] > 0;
		}

		return array( 'records' => $out, 'offset' => $more ? 'page-next' : null );
	}
	public function fetch_all( $table, array $args = array() ) {
		$page = $this->fetch_page( $table, $args );

		return is_wp_error( $page ) ? $page : $page['records'];
	}
	/**
	 * Cells written to records, as the real client answers: record ID => true for each record sent, or the error
	 * `$GLOBALS['update_error']` holds. Kept in `$GLOBALS['writes']`; written into the fixture only when
	 * accepted, so the next run reads what the base would hold (1.123.95: the status a finished Form 3 owes).
	 */
	public function update_records( $table, array $records ) {
		rec( 'airtable_update_records', $table, $records, $this->timeout );
		$GLOBALS['writes'][] = array( 'table' => $table, 'records' => $records, 'timeout' => $this->timeout );
		self::tick();

		if ( isset( $GLOBALS['update_error'] ) && $GLOBALS['update_error'] instanceof WP_Error ) {
			return $GLOBALS['update_error'];
		}

		$done = array();

		// As the real client answers: every record sent is named in the answer, once Airtable took the request.
		foreach ( $records as $record ) {
			$done[ $record['id'] ] = true;

			foreach ( $GLOBALS['airtable'][ $table ] ?? array() as $i => $row ) {
				if ( $row['id'] === $record['id'] ) {
					$GLOBALS['airtable'][ $table ][ $i ]['fields'] = array_merge( $row['fields'], $record['fields'] );
				}
			}
		}

		return $done;
	}
	public static function flatten( $value, $glue = ', ' ) {
		if ( is_array( $value ) ) {
			if ( isset( $value['name'] ) && is_scalar( $value['name'] ) ) {
				return (string) $value['name'];
			}
			$parts = array();
			foreach ( $value as $item ) {
				if ( is_scalar( $item ) ) {
					$parts[] = (string) $item;
				} elseif ( is_array( $item ) && isset( $item['name'] ) && is_scalar( $item['name'] ) ) {
					$parts[] = (string) $item['name'];
				}
			}
			return implode( $glue, array_filter( $parts, 'strlen' ) );
		}
		return is_scalar( $value ) ? (string) $value : '';
	}
	public static function link_ids( $value ) {
		$ids = array();
		foreach ( is_array( $value ) ? $value : array() as $item ) {
			if ( is_string( $item ) && 0 === strpos( $item, 'rec' ) ) {
				$ids[] = $item;
			} elseif ( is_array( $item ) && ! empty( $item['id'] ) ) {
				$ids[] = (string) $item['id'];
			}
		}
		return $ids;
	}
}

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

// Declares add_filter() and apply_filters(), which run what is hooked: the program map is made of filters.
require_once __DIR__ . '/stubs/compiled-seeds.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sync-guard.php';
// The tick lock is a row of the options table the lock writes straight to it (1.123.58): the stand-in
// runs its statements over `$GLOBALS['opts']`.
require_once __DIR__ . '/stubs/options-lock-wpdb.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-provision.php';
// The Students pass tests a row's key as an enrollment's, through the keys class the plugin loads before the sync.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php';
// The report form owns the list of screenshot columns; the sync asks Airtable for them.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-report-form.php';
// The surveys own the Feedback table, the row a Pending graduation student's course is seeded from.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-feedback.php';
// The status a Feedback form 3 finished on the site owes the base, tried again on each run (1.123.95).
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-graduation.php';
// The audit trail, as far as the status write reaches it: its rows, kept for the checks (round 6). The real class is
// held to these names in bin/test-feedback.php.
if ( ! class_exists( 'WPCPM_Institution_Audit' ) ) {
	class WPCPM_Institution_Audit {
		const GROUND_SYSTEM = 'system';
		const EVIDENCE_LIVE = 'live';
		public static function record_program( array $entry ) {
			rec( 'audit_record_program', $entry );
			$GLOBALS['audit_rows'][] = $entry;
			return 1;
		}
	}
}
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-activity.php';
// The name order the reconciliation lists its status disagreements in is the switchers' own.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php';
// A test institution's students are left out of the reconciliation's numbers: the real index, the real
// rule for a test name and the one helper that asks it.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-test-institutions.php';

// The program map and the report forms, the screenshot columns among them, are the compiled
// tracks' (bin/stubs/compiled-seeds.php).
WPCPM_Tracks::init();
wpcpm_seed_compiled_options( $GLOBALS['opts'] );

/*
 * `WPCPM_Group_Sessions` belongs to the calls module. The sync hands it each student whose mentor
 * card it has just written, so a student re-paired with a new mentor is taken off the old one's
 * sessions (the deep check of 1.109.1, SESSIONS-7). This records whom it was handed and the card
 * that student held at that moment, which is what the real one reads; the removal itself is proved
 * in bin/test-handlers.php and bin/test-group-sessions.php.
 */
if ( ! class_exists( 'WPCPM_Group_Sessions' ) ) {
	class WPCPM_Group_Sessions {
		public static function leave_former( $student_id ) {
			rec( 'leave_former', $student_id );
			$GLOBALS['left_former'][ (int) $student_id ] = get_user_meta( (int) $student_id, WPCPM_Students_Sync::META_MENTOR, true );

			// What the real one answers: group sessions left plus one-to-one calls canceled.
			return (int) ( $GLOBALS['leave_former_answer'] ?? 0 );
		}
	}
}

/*
 * `WPCPM_People_Fill` (People R1, A16b), stood in whole: this suite pins the record phase's wiring in the sync, and
 * bin/test-people-fill.php pins the fill's tick on the real class. Each call is kept; `$script`, when set, is the
 * tick (it is handed the state by reference and answers as the real one does); unset, a tick ends the fill at once.
 * `clear_stage()` deletes the staging names of the group it is given, as the real one does, so a check can see none
 * remains. Nothing here records a write, so a recording of a run is the sync's own.
 */
if ( ! class_exists( 'WPCPM_People_Fill' ) ) {
	class WPCPM_People_Fill {
		const LOCK      = 'wpcpm_people_fill';
		const CLOSE_TTL = 600;
		public static $calls  = array();
		public static $script = null;
		public static function tick( $group, array &$state, WPCPM_Airtable $airtable, $deadline ): bool {
			self::$calls[] = array( 'tick', (string) $group, is_float( $deadline ) && $deadline > microtime( true ) );
			if ( is_callable( self::$script ) ) {
				$script = self::$script;
				return (bool) $script( $state );
			}
			$state['record']['step'] = 'done';
			return true;
		}
		public static function waiting( array $state ): int {
			$until = isset( $state['record']['wait_until'] ) ? (int) $state['record']['wait_until'] : 0;
			return $until > time() ? $until : 0;
		}
		public static function clear_stage( $group = '' ): void {
			self::$calls[] = array( 'clear_stage', (string) $group );
			$tables = array( 'students' => 'students|reports|feedback|plan_students', 'mentors' => 'mentors|plan_mentors' );
			foreach ( array_keys( $GLOBALS['opts'] ) as $name ) {
				if ( isset( $tables[ (string) $group ] ) && 1 === preg_match( '/\Awpcpm_people_stage_(?:' . $tables[ (string) $group ] . ')_\d+\z/', (string) $name ) ) {
					unset( $GLOBALS['opts'][ $name ] );
				}
			}
		}
	}
}

/*
 * `WPCPM_Cohort` belongs to another piece; this is its section 7.7 contract, no more.
 */
if ( ! class_exists( 'WPCPM_Cohort' ) ) {
	class WPCPM_Cohort {
		const NONE          = 'none';
		const NOT_SIGNED_UP = array( 'SPAM', 'Duplicated', 'Interested' );
		public static function key( $date ) {
			if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $date, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				return $m[1] . '-H' . ( (int) $m[2] <= 6 ? '1' : '2' );
			}
			return self::NONE;
		}
		public static function is_key( $key ) { return 1 === preg_match( '/^\d{4}-H[12]$/', (string) $key ) || self::NONE === $key; }
		public static function compare( $a, $b ) {
			if ( $a === $b ) { return 0; }
			if ( self::NONE === $a ) { return 1; }
			if ( self::NONE === $b ) { return -1; }
			return strcmp( $a, $b );
		}
		public static function participation( array $rows, $key ) {
			$out = array( 'signed_up' => 0, 'graduated' => 0, 'pending' => 0, 'active' => 0, 'withdrawn' => 0, 'not_started' => 0, 'other' => 0 );
			foreach ( $rows as $row ) {
				if ( self::key( $row['start'] ?? '' ) !== $key ) { continue; }
				$status = trim( (string) ( $row['status'] ?? '' ) );
				if ( in_array( $status, self::NOT_SIGNED_UP, true ) ) { continue; }
				++$out['signed_up'];
				if ( 'Graduate' === $status ) { ++$out['graduated']; }
				elseif ( 'Pending graduation' === $status ) { ++$out['pending']; }
				elseif ( WPCPM_Program::is_track( $status ) || 'Paused' === $status ) { ++$out['active']; }
				elseif ( in_array( $status, array( 'Dropped out', 'Fail' ), true ) ) { ++$out['withdrawn']; }
				elseif ( 'Not moving forward' === $status ) { ++$out['not_started']; }
				else { ++$out['other']; }
			}
			return $out;
		}
	}
}

$fail  = 0;
$total = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $total;
	++$total;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? "ok   " : "FAIL " ) . $label . "\n";
	if ( ! $ok ) {
		echo "       expected: " . var_export( $expected, true ) . "\n";
		echo "       actual:   " . var_export( $actual, true ) . "\n";
	}
}

if ( getenv( 'WPCPM_LOAD_PEOPLE_SWITCH' ) ) {
	ck( 'the switch\'s class is loaded from the start', class_exists( 'WPCPM_People_Switch', false ), true );
}

$defaults       = WPCPM_Settings::defaults();
$students_table = $defaults['students_table'];
$reports_table  = $defaults['reports_table'];
$fields         = WPCPM_Mentors_Sync::fields();

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array(
	'api_token'          => 'patTEST',
	'base_id'            => 'appTEST',
	'auto_sync'          => true,
	'send_welcome_email' => false,
	'student_on_inactive' => 'revoke',
);

// Institutions, as the lookups map the mentors sync leaves behind: the resolved name is
// what `wpcpm_student_program['institution']` has always held, and still does.
$reference = 'recINSTREF0000001';
$bee       = 'recINSTBEE0000001';
$cee       = 'recINSTCEE0000001';
$dee       = 'recINSTDEE0000001';
$eee       = 'recINSTEEE0000001';
$fff       = 'recINSTFFF0000001';

$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ] = array(
	'v'            => WPCPM_Mentors_Sync::LOOKUPS_VERSION,
	'institutions' => array(
		$reference => 'Reference University of Example',
		$bee       => 'Bee Institute of Example',
		$cee       => 'Cee College of Example',
		$dee       => 'Dee University of Example',
		$eee       => 'Eee School of Example',
		$fff       => 'Eff Academy of Example',
	),
	// One team, so a reports row that names it resolves to a name rather than to nothing: the
	// roster prints the name and the record ID would be meaningless on a school's screen.
	'teams'        => array( 'recTEAM0000000001' => 'Polyglots' ),
);

/*
 * The synthetic base. Airtable omits an empty cell rather than sending it, so the
 * builders do the same.
 */
$GLOBALS['airtable'][ $students_table ] = array();
$GLOBALS['airtable'][ $reports_table ]  = array();
$ids = array();

function next_record( $prefix ) {
	static $n = 0;
	++$n;
	return $prefix . str_pad( (string) $n, 17 - strlen( $prefix ), '0', STR_PAD_LEFT );
}

/**
 * A Students row. `$institution` '' means no link; `$start` '' means no date.
 */
function student_row( $name, $email, $status, $institution, $start, array $extra = array() ) {
	global $students_table, $fields;

	$cells = array();

	if ( '' !== $name ) { $cells[ $fields['student_record_name'] ] = $name; }
	if ( '' !== $email ) { $cells[ $fields['student_email'] ] = $email; }
	if ( '' !== $status ) { $cells[ $fields['student_status'] ] = $status; }
	if ( '' !== $institution ) { $cells[ $fields['student_institution'] ] = array( $institution ); }
	if ( '' !== $start ) { $cells[ $fields['student_start'] ] = $start; }

	$id = next_record( 'recS' );

	$GLOBALS['airtable'][ $students_table ][] = array( 'id' => $id, 'fields' => array_merge( $cells, $extra ) );

	return $id;
}

/**
 * A Students Reports row. `$created` is Airtable's `createdTime`; '' takes the fake's default.
 */
function report_row( $name, $email, $status, $institution, array $extra = array(), $created = '' ) {
	global $reports_table, $fields;

	$cells = array(
		$fields['report_name']   => $name,
		$fields['report_email']  => $email,
		$fields['report_status'] => $status,
	);

	if ( '' !== $institution ) { $cells[ $fields['report_instituton'] ] = array( $institution ); }

	$id     = next_record( 'recR' );
	$record = array( 'id' => $id, 'fields' => array_merge( $cells, $extra ) );

	if ( '' !== $created ) { $record['createdTime'] = $created; }

	$GLOBALS['airtable'][ $reports_table ][] = $record;

	return $id;
}

// The reference institution: 15 rows, all 2026 H1: 8 Graduate, 2 Pending graduation, 5 Not moving forward.
for ( $i = 1; $i <= 8; $i++ ) {
	$email = "reference-grad-$i@example.test";
	$ids[ "k$i" ]  = student_row( "Reference Graduate $i", $email, 'Graduate', $reference, '2026-02-16' );
	// The first one carries a profile on its reports row and none on its Students row, which
	// is what every row at one real university looks like: see the assertion further down.
	$ids[ "rk$i" ] = report_row(
		"Reference Graduate $i",
		$email,
		'Graduate',
		$reference,
		1 === $i ? array(
			$fields['report_profile'] => 'https://profiles.wordpress.org/reference-grad-one/',
			$fields['report_website'] => 'https://reference-grad-one.example.test',
			$fields['report_team']    => array( 'recTEAM0000000001' ),
			// A number, and a fractional one, which is what the live column holds for some
			// students: Airtable sends it as a number and the sync has to keep every digit.
			$fields['report_hours']   => 135.5,
		) : array()
	);
}
for ( $i = 9; $i <= 10; $i++ ) {
	$email = "reference-pending-$i@example.test";
	$ids[ "k$i" ]  = student_row( "Reference Pending $i", $email, 'Pending graduation', $reference, '2026-03-02', 9 === $i ? array(
		$fields['student_access']     => 'Screen reader user',
		$fields['student_tutor']      => 'Ola Tutor',
		$fields['student_study']      => 'Technology & Engineering',
		$fields['student_profile']    => 'https://profiles.wordpress.org/reference-pending-nine/',
		$fields['student_mentor']     => array( 'recMENTOR00000001' ),
		$fields['student_end']        => '2026-06-30',
		$fields['student_import_key'] => 'batch-1:9',
	) : array() );
	// Nine has logged zero hours, which is an answer somebody recorded and not a blank cell.
	$ids[ "rk$i" ] = report_row( "Reference Pending $i", $email, 'Pending graduation', $reference, 9 === $i ? array(
		$fields['report_hours']  => 0,
		// Airtable's Last modified time column, as the API sends it (ISO 8601, UTC).
		$fields['report_edited'] => '2026-11-08T10:15:00.000Z',
	) : array( $fields['report_edited'] => 'not a date' ) );
}
for ( $i = 11; $i <= 15; $i++ ) {
	$ids[ "k$i" ] = student_row( "Reference Applicant $i", "reference-nmf-$i@example.test", 'Not moving forward', $reference, '2026-02-16' );
}
// A reports row in a status the settings do not track: the formula never returns it, so
// its student still counts as having no report.
report_row( 'Reference Applicant 11', 'reference-nmf-11@example.test', 'Not moving forward', $reference );

// Bee: four addresses each on two rows, both rows filed under Bee, each with one report.
for ( $i = 1; $i <= 4; $i++ ) {
	$email = "bee-twice-$i@example.test";
	$ids[ "b{$i}a" ] = student_row( "Bee Student $i", $email, 'In Sensei', $bee, '2026-08-03' );
	$ids[ "b{$i}b" ] = student_row( "Bee Student $i (again)", strtoupper( $email ), 'In Sensei', $bee, '2026-08-03' );
	// Bee Student 1 has run well past the 150 hours their track is worked to, which four
	// students on the live base have done.
	$ids[ "rb$i" ]   = report_row( "Bee Student $i", $email, 'In Sensei', $bee, 1 === $i ? array( $fields['report_hours'] => 400 ) : array() );
}

// Cee: three duplicated addresses, all Graduate in 2025 H2, none with a report.
for ( $i = 1; $i <= 3; $i++ ) {
	$email = "cee-twice-$i@example.test";
	student_row( "Cee Graduate $i", $email, 'Graduate', $cee, '2025-10-06' );
	student_row( "Cee Graduate $i (again)", $email, 'Graduate', $cee, '2025-10-06' );
}

// One address filed under two institutions, with a report naming Eee.
$ids['e']  = student_row( 'Shared Address', 'shared@example.test', 'In Sensei', $eee, '2026-08-03' );
$ids['f']  = student_row( 'Shared Address', 'shared@example.test', 'In Sensei', $fff, '2026-08-03' );
$ids['re'] = report_row( 'Shared Address', 'shared@example.test', 'In Sensei', $eee );

// Dee: ten status disagreements (six Graduate and four Paused on the Students side, all
// In Sensei on the reports side), one Developer Track row with no start date, the
// students-only rows, and the reports-only rows.
for ( $i = 1; $i <= 6; $i++ ) {
	$email = "dee-disagree-$i@example.test";
	student_row( "Dee Disagreement $i", $email, 'Graduate', $dee, '2026-05-04' );
	report_row( "Dee Disagreement $i", $email, 'In Sensei', $dee );
}
for ( $i = 7; $i <= 10; $i++ ) {
	$email = "dee-disagree-$i@example.test";
	student_row( "Dee Disagreement $i", $email, 'Paused', $dee, '2026-05-04' );
	report_row( "Dee Disagreement $i", $email, 'In Sensei', $dee );
}
$ids['dev']  = student_row( 'Dee Developer', 'dee-dev@example.test', 'Developer Track', $dee, '' );
$ids['rdev'] = report_row( 'Dee Developer', 'dee-dev@example.test', 'Developer Track', $dee );

for ( $i = 1; $i <= 9; $i++ ) {
	student_row( "Dee Applicant $i", "dee-nmf-$i@example.test", 'Not moving forward', $dee, $i <= 3 ? '' : '2026-05-04' );
}
for ( $i = 1; $i <= 6; $i++ ) {
	// One of them has no email at all, which is the third way a row can have no report.
	student_row( "Dee Blank $i", 6 === $i ? '' : "dee-blank-$i@example.test", '', $dee, 1 === $i ? '' : '2026-05-04' );
}
student_row( 'Dee Current 1', 'dee-current-1@example.test', 'In Sensei', $dee, '2026-08-03' );
student_row( 'Dee Current 2', 'dee-current-2@example.test', 'In Sensei', $dee, '2026-08-03' );
student_row( 'Dee Spam', 'dee-spam@example.test', 'SPAM', $dee, '2026-08-03' );

$reports_only = array( 'In Sensei' => 7, 'Graduate' => 6, 'Paused' => 4, 'Developer Track' => 1, 'Pending graduation' => 1 );
foreach ( $reports_only as $status => $count ) {
	for ( $i = 1; $i <= $count; $i++ ) {
		$key = sanitize_key( $status ) . "-$i";
		$id  = report_row( "Reports Only $key", "reports-only-$key@example.test", $status, $dee );

		if ( 'In Sensei' === $status && 1 === $i ) {
			$ids['ronly'] = $id;
		}
	}
}

// No institution on the Students side: one with a report naming Dee, two with nothing.
$ids['u1']  = student_row( 'Unlinked Current', 'unlinked-1@example.test', 'In Sensei', '', '2026-08-03' );
$ids['ru1'] = report_row( 'Unlinked Current', 'unlinked-1@example.test', 'In Sensei', $dee );
student_row( 'Unlinked Applicant', 'unlinked-2@example.test', 'Not moving forward', '', '' );
student_row( 'Unlinked Blank', 'unlinked-3@example.test', '', '', '' );

// A graduate who already has an account: past students are not created, but one that
// exists is refreshed, and must keep its stamp through `revoke_departed()`.
$GLOBALS['users'][100] = array( 'login' => 'reference-grad-1', 'email' => 'reference-grad-1@example.test', 'name' => 'Reference Graduate 1', 'roles' => array( 'subscriber' ) );

echo "=== The columns the pass asks for ===\n";

$fixture = json_decode( file_get_contents( __DIR__ . '/fixtures/students-table-fields.json' ), true );
$student_keys = array( 'student_record_name', 'student_email', 'student_status', 'student_institution', 'student_start', 'student_end', 'student_mentor', 'student_profile', 'student_tutor', 'student_tutors', 'student_study', 'student_access', 'student_import_key' );

ck( 'fields() names thirteen Students columns',
	count( array_intersect_key( $fields, array_flip( $student_keys ) ) ), 13 );

foreach ( $student_keys as $key ) {
	ck( sprintf( "'%s' is a column of the Students table, byte for byte", $fields[ $key ] ),
		in_array( $fields[ $key ], $fixture['fields'], true ), true );
}

ck( 'the phase label says what it reads now',
	WPCPM_Students_Sync::phases()['tutors']['label'], 'Reading the Students table' );

// The world as the base and the site stand before any run: the people_shadow pin replays a run from here.
$kept_before_runs = array( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] );

echo "\n=== One run ===\n";

/**
 * Start a run and drive it to the end in one tick, returning when it started.
 */
function run_sync() {
	$GLOBALS['fetches'] = array();
	$GLOBALS['states']  = array();

	$started = WPCPM_Students_Sync::start();

	if ( true !== $started ) {
		return 0;
	}

	$when = $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['started'];

	// A throw out of the tick is a stalled run: kept for the checks to name, never a crash of the suite (1.123.95).
	$GLOBALS['run_crash'] = '';

	try {
		WPCPM_Students_Sync::run_tick( 60 );
	} catch ( Throwable $e ) {
		$GLOBALS['run_crash'] = $e->getMessage();
	}

	return $when;
}

$started = run_sync();

ck( 'the run started', $started > 0, true );
ck( 'and finished: the working state is gone', isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ), false );
ck( 'with no error recorded', get_option( WPCPM_Students_Sync::OPT_ERROR, '' ), '' );

$report = get_option( WPCPM_Students_Sync::OPT_REPORT );
$stats  = $report['stats'];

$students_fetch = array_values( array_filter( $GLOBALS['fetches'], static function ( $f ) use ( $students_table ) { return $f['table'] === $students_table; } ) );
$wanted         = array_map( static function ( $key ) use ( $fields ) { return $fields[ $key ]; }, $student_keys );

ck( 'the Students table was read once', count( $students_fetch ), 1 );
sort( $wanted );
sort( $students_fetch[0]['fields'] );
ck( 'asking for exactly the thirteen columns', $students_fetch[0]['fields'], $wanted );
ck( 'every Students row was read', $stats['rows_read'], count( $GLOBALS['airtable'][ $students_table ] ) );

echo "\n=== The reconciliation card ===\n";

$counts = WPCPM_Roster_Index::counts();
$recon  = $counts['reconciliation'];

ksort( $recon['students_without_reports'] );
ksort( $recon['reports_without_students'] );
ksort( $recon['duplicate_emails'] );
ksort( $recon['no_start_date'] );

ck( 'Students rows with no report: 31, split by status',
	$recon['students_without_reports'],
	array( '' => 7, 'Graduate' => 6, 'In Sensei' => 2, 'Not moving forward' => 15, 'SPAM' => 1 ) );
ck( 'which sum to 31', array_sum( $recon['students_without_reports'] ), 31 );
ck( 'reports rows with no Students row: 19, split by status',
	$recon['reports_without_students'],
	array( 'Developer Track' => 1, 'Graduate' => 6, 'In Sensei' => 7, 'Paused' => 4, 'Pending graduation' => 1 ) );
ck( 'which sum to 19', array_sum( $recon['reports_without_students'] ), 19 );
ck( 'status disagreements on joined rows: 10', $recon['status_disagreements'], 10 );

// The count says how many; the list says who. Each disagreeing student is kept with the name the
// Students row carries, both statuses and the two rows to open, and nothing else of her: no
// address, no institution, no start date. The fixture's ten are Dee Disagreement 1 to 10, six
// Graduate and four Paused on the Students side, all In Sensei on the reports side.
$listed       = isset( $recon['status_disagreement_rows'] ) && is_array( $recon['status_disagreement_rows'] ) ? $recon['status_disagreement_rows'] : array();
$students_by  = array();
$reports_by   = array();

foreach ( $GLOBALS['airtable'][ $students_table ] as $record ) { $students_by[ $record['id'] ] = $record['fields']; }
foreach ( $GLOBALS['airtable'][ $reports_table ] as $record ) { $reports_by[ $record['id'] ] = $record['fields']; }

ck( 'the ten who disagree are listed beside the count, by name as a person counts: 1, 2, 3 and on to 10',
	array_column( $listed, 'name' ),
	array_map( static function ( $n ) { return "Dee Disagreement $n"; }, range( 1, 10 ) ) );
ck( 'each entry holds the name, the two statuses, the two records and whether its institution is a test one, and nothing else',
	array_unique( array_map( static function ( $row ) { $keys = array_keys( $row ); sort( $keys ); return implode( ',', $keys ); }, $listed ) ),
	array( 'name,reports_record,reports_status,students_record,students_status,test' ) );
ck( 'the statuses are each table\'s own: Graduate for the first six and Paused for the rest on the Students side, In Sensei on the reports side',
	array( array_column( array_slice( $listed, 0, 6 ), 'students_status' ), array_column( array_slice( $listed, 6 ), 'students_status' ), array_unique( array_column( $listed, 'reports_status' ) ) ),
	array( array_fill( 0, 6, 'Graduate' ), array_fill( 0, 4, 'Paused' ), array( 'In Sensei' ) ) );
ck( 'the two records are the rows that say so: the Students row carries the name and the first status, the reports row the second',
	array_unique( array_map(
		static function ( $row ) use ( $students_by, $reports_by, $fields ) {
			return array(
				isset( $students_by[ $row['students_record'] ] ) ? $students_by[ $row['students_record'] ][ $fields['student_record_name'] ] === $row['name'] && $students_by[ $row['students_record'] ][ $fields['student_status'] ] === $row['students_status'] : false,
				isset( $reports_by[ $row['reports_record'] ] ) ? $reports_by[ $row['reports_record'] ][ $fields['report_status'] ] === $row['reports_status'] : false,
			);
		},
		$listed
	), SORT_REGULAR ),
	array( array( true, true ) ) );
ck( 'no address is kept for them: the reconciliation holds none of the ten\'s',
	false !== strpos( serialize( $recon['status_disagreement_rows'] ?? array() ), 'dee-disagree' ), false );

// More than the cap: the count stays whole and the list stops at the cap, so the option holds a
// page of names and not the base's every disagreement. The private method is called on a state
// built here, sixty students whose two tables disagree and one pair that agrees. They are fed
// from the last to the first, so the first fifty by name are not the first fifty fed.
$recon_of = static function ( array $state ) {
	$m = new ReflectionMethod( 'WPCPM_Students_Sync', 'reconciliation' );

	// Before PHP 8.1 a private method has to be made accessible first, or the call is refused.
	if ( PHP_VERSION_ID < 80100 ) {
		$m->setAccessible( true );
	}

	return $m->invoke( null, $state );
};
$many = array( 'rows' => array(), 'students' => array() );

for ( $i = 60; $i >= 1; $i-- ) {
	$email = "many-$i@example.test";

	$many['rows'][ sprintf( 'recMANYS%010d', $i ) ] = array( 'record_id' => sprintf( 'recMANYS%010d', $i ), 'name' => "Many $i", 'email_key' => $email, 'status' => 'Graduate', 'institution' => '', 'start' => '2026-05-04', 'has_mentor' => false, 'reports' => array() );
	$many['students'][]                              = array( 'record_id' => sprintf( 'recMANYR%010d', $i ), 'name' => "Many $i", 'email_key' => $email, 'program' => 'In Sensei' );
}

$many['rows']['recMANYSAGREE000']  = array( 'record_id' => 'recMANYSAGREE000', 'name' => 'Agreeing', 'email_key' => 'agree@example.test', 'status' => 'Graduate', 'institution' => '', 'start' => '2026-05-04', 'has_mentor' => false, 'reports' => array() );
$many['students'][]                 = array( 'record_id' => 'recMANYRAGREE000', 'name' => 'Agreeing', 'email_key' => 'agree@example.test', 'program' => 'Graduate' );

$capped = $recon_of( $many );

ck( 'sixty disagreements are counted whole, and the pair that agrees is not one', $capped['status_disagreements'], 60 );
ck( 'the list holds the first fifty by name and says how many it stopped at',
	array( count( $capped['status_disagreement_rows'] ?? array() ), defined( 'WPCPM_Students_Sync::DISAGREEMENT_ROWS_MAX' ) ? WPCPM_Students_Sync::DISAGREEMENT_ROWS_MAX : 'undefined', ( $capped['status_disagreement_rows'][0]['name'] ?? '' ), ( $capped['status_disagreement_rows'][49]['name'] ?? '' ) ),
	array( 50, 50, 'Many 1', 'Many 50' ) );
ck( 'and the fifty are exactly Many 1 to Many 50, the ten after them left out, fed last to first',
	array_column( $capped['status_disagreement_rows'] ?? array(), 'name' ),
	array_map( static function ( $n ) { return "Many $n"; }, range( 1, 50 ) ) );

/**
 * A state of Students rows that each disagree with the report row on the same address, in the
 * order given: each entry is a Students record, a name, and the name its report row carries.
 *
 * @param array[] $people Entries `array( record, name, report name )`, fed to the sync in this order.
 * @return array A state for `reconciliation()`.
 */
$disagreeing = static function ( array $people ) {
	$state = array( 'rows' => array(), 'students' => array() );

	foreach ( $people as $n => $person ) {
		$email = "person-$n@example.test";

		$state['rows'][ $person[0] ] = array( 'record_id' => $person[0], 'name' => $person[1], 'email_key' => $email, 'status' => 'Graduate', 'institution' => '', 'start' => '2026-05-04', 'has_mentor' => false, 'reports' => array() );
		$state['students'][]         = array( 'record_id' => 'recR' . substr( $person[0], 4 ), 'name' => $person[2], 'email_key' => $email, 'program' => 'In Sensei' );
	}

	return $state;
};
$names_of = static function ( array $recon_out ) {
	return array_column( $recon_out['status_disagreement_rows'] ?? array(), 'name' );
};

// A person counts 2 before 10, which a comparison byte by byte does not.
ck( 'names are in the order a person counts, Student 2 before Student 10, fed 10, 2, 1',
	$names_of( $recon_of( $disagreeing( array( array( 'recNAT000000010', 'Student 10', '' ), array( 'recNAT000000002', 'Student 2', '' ), array( 'recNAT000000001', 'Student 1', '' ) ) ) ) ),
	array( 'Student 1', 'Student 2', 'Student 10' ) );

// Two of one name keep a place from one run to the next, by the Students record, however the
// base hands them back; the second is fed first here.
$same = $recon_of( $disagreeing( array( array( 'recSAME00000000B', 'Same Name', '' ), array( 'recSAME00000000A', 'Same Name', '' ) ) ) );

ck( 'two students of one name are in the order of their Students records, fed B then A',
	array_column( $same['status_disagreement_rows'] ?? array(), 'students_record' ),
	array( 'recSAME00000000A', 'recSAME00000000B' ) );

// A Students row with no name (or a blank one) is still found: the report row's name stands in.
$nameless = $recon_of( $disagreeing( array( array( 'recNONAME0000001', '', 'Name From Report' ), array( 'recBLANK00000001', '   ', 'Blank Row Report' ) ) ) );

ck( 'a Students row with no name, or a blank one, takes the name its report row carries',
	$names_of( $nameless ),
	array( 'Blank Row Report', 'Name From Report' ) );
ck( 'and a row with no name on either side is listed, with an empty name, rather than dropped',
	array( $recon_of( $disagreeing( array( array( 'recNOBODY0000001', '', '' ) ) ) )['status_disagreements'], $names_of( $recon_of( $disagreeing( array( array( 'recNOBODY0000001', '', '' ) ) ) ) ) ),
	array( 1, array( '' ) ) );

// Past the cap the names cut are the last in the order, so an accented first letter has to sort
// where a reader looks for it: Alvaro among the A's and Lukasz among the L's, as the accounts
// lists order a name, and not after Z where their bytes put them.
$accents = $recon_of( $disagreeing( array(
	array( 'recACC00000000Z', 'Zoe Zed', '' ),
	array( 'recACC00000000L', "\u{0141}ukasz Lis", '' ),
	array( 'recACC00000000B', 'Beth Bay', '' ),
	array( 'recACC00000000A', "\u{00C1}lvaro Ant", '' ),
) ) );

ck( 'an accented first letter sorts among its plain letter: Alvaro, Beth, Lukasz, Zoe',
	$names_of( $accents ),
	array( "\u{00C1}lvaro Ant", 'Beth Bay', "\u{0141}ukasz Lis", 'Zoe Zed' ) );

// The order is the Viewing as switchers' (`WPCPM_Dashboards::compare_names()`), in every script:
// a Cyrillic capital is read as its small letter, so Anna with a capital and anna without one are
// side by side, settled by their Students records, and Zoya comes after both, where a comparison
// that folds only the Latin capitals puts every Cyrillic capital before every small letter. Numbers
// inside a Cyrillic name are read as numbers too, student 2 before Student 10.
$cyrillic = $recon_of( $disagreeing( array(
	array( 'recCYR00000000Z', "\u{0417}\u{043E}\u{044F}", '' ),
	array( 'recCYR00000000T', "\u{0421}\u{0442}\u{0443}\u{0434}\u{0435}\u{043D}\u{0442} 10", '' ),
	array( 'recCYR00000000B', "\u{0430}\u{043D}\u{043D}\u{0430}", '' ),
	array( 'recCYR00000000S', "\u{0441}\u{0442}\u{0443}\u{0434}\u{0435}\u{043D}\u{0442} 2", '' ),
	array( 'recCYR00000000A', "\u{0410}\u{043D}\u{043D}\u{0430}", '' ),
) ) );

ck( 'a Cyrillic name sorts without regard to case, and its numbers as numbers: Anna, anna, Zoya, student 2, Student 10',
	array_column( $cyrillic['status_disagreement_rows'] ?? array(), 'students_record' ),
	array( 'recCYR00000000A', 'recCYR00000000B', 'recCYR00000000Z', 'recCYR00000000S', 'recCYR00000000T' ) );

// One address on two Students rows is one disagreement, as the count has always said, and one
// entry: the first Students row that disagrees.
$twice = array(
	'rows'     => array(
		'recTWICES0000001' => array( 'record_id' => 'recTWICES0000001', 'name' => 'Twice A', 'email_key' => 'twice@example.test', 'status' => 'Paused', 'institution' => '', 'start' => '', 'has_mentor' => false, 'reports' => array() ),
		'recTWICES0000002' => array( 'record_id' => 'recTWICES0000002', 'name' => 'Twice B', 'email_key' => 'twice@example.test', 'status' => 'Graduate', 'institution' => '', 'start' => '', 'has_mentor' => false, 'reports' => array() ),
	),
	'students' => array( array( 'record_id' => 'recTWICER0000001', 'name' => 'Twice', 'email_key' => 'twice@example.test', 'program' => 'In Sensei' ) ),
);
$twice = $recon_of( $twice );

ck( 'one report row sharing its address with two Students rows is one entry, the first row that disagrees',
	array( $twice['status_disagreements'], count( $twice['status_disagreement_rows'] ?? array() ), $twice['status_disagreement_rows'][0]['students_record'] ?? '' ),
	array( 1, 1, 'recTWICES0000001' ) );
ck( 'duplicate emails per institution: 9 across four institutions',
	$recon['duplicate_emails'],
	array( $bee => 4, $cee => 3, $eee => 1, $fff => 1 ) );
ck( 'which sum to 9', array_sum( $recon['duplicate_emails'] ), 9 );
ck( 'rows with no institution: 3', $recon['no_institution'], 3 );
ck( 'rows with no start date, split by status',
	$recon['no_start_date'],
	array( '' => 2, 'Developer Track' => 1, 'Not moving forward' => 4 ) );
ck( 'the counts carry the read time of the run', $counts['read'], $started );

echo "\n=== A test institution's students are listed and tallied in none of the reconciliation's numbers ===\n";

// The same world twice, with and without a test institution's four Students rows: one with no report, no
// start date and an address another of its rows holds, one of them with a status its report row disagrees
// with, and a mentored one the address join missed. Every number is the one the world without them gives,
// and the lists still hold them.
$T_INST = 'recTESTINSTITUT01';
$R_INST = 'recINSTITUTION001';
WPCPM_Institutions_Index::write(
	array(
		$T_INST => array( 'record_id' => $T_INST, 'name' => 'TEST - Example Institution', 'stage' => 'Confirmed' ),
		$R_INST => array( 'record_id' => $R_INST, 'name' => 'Real University', 'stage' => 'Confirmed' ),
	),
	time()
);

$row_of = static function ( $record, $name, $email, $status, $institution, $start, $extra = array() ) {
	return array_merge( array( 'record_id' => $record, 'name' => $name, 'email_key' => $email, 'email' => $email, 'status' => $status, 'institution' => $institution, 'start' => $start, 'has_mentor' => false, 'reports' => array() ), $extra );
};
$world  = array(
	'rows'     => array(
		'recREALS0000001' => $row_of( 'recREALS0000001', 'Real One', 'real-one@example.test', 'Graduate', $R_INST, '2026-05-04', array( 'reports' => array( 'recREALR0000001' ) ) ),
		'recREALS0000002' => $row_of( 'recREALS0000002', 'Real Two', 'real-two@example.test', 'In Sensei', $R_INST, '' ),
		'recREALS0000003' => $row_of( 'recREALS0000003', 'Real Three', 'real-three@example.test', 'In Sensei', $R_INST, '2026-05-04', array( 'reports' => array( 'recREALR0000003' ) ) ),
	),
	'students' => array(
		array( 'record_id' => 'recREALR0000001', 'name' => 'Real One', 'email_key' => 'real-one@example.test', 'email' => 'real-one@example.test', 'program' => 'Graduate', 'institution_id' => $R_INST ),
		array( 'record_id' => 'recREALR0000003', 'name' => 'Real Three', 'email_key' => 'real-three@example.test', 'email' => 'real-three@example.test', 'program' => 'Paused', 'institution_id' => $R_INST ),
	),
);
$with   = $world;

$with['rows']['recTESTS0000001'] = $row_of( 'recTESTS0000001', 'Test One', 'shared-test@example.test', 'In Sensei', $T_INST, '' );
$with['rows']['recTESTS0000002'] = $row_of( 'recTESTS0000002', 'Test Two', 'shared-test@example.test', 'In Sensei', $T_INST, '2026-05-04' );
$with['rows']['recTESTS0000003'] = $row_of( 'recTESTS0000003', 'Test Three', 'test-three@example.test', 'Graduate', $T_INST, '2026-05-04', array( 'reports' => array( 'recTESTR0000003' ) ) );
$with['rows']['recTESTS0000004'] = $row_of( 'recTESTS0000004', 'Test Four', 'test-four@example.test', 'In Sensei', $T_INST, '2026-05-04', array( 'has_mentor' => true ) );
$with['students'][]              = array( 'record_id' => 'recTESTR0000003', 'name' => 'Test Three', 'email_key' => 'test-three@example.test', 'email' => 'test-three@example.test', 'program' => 'In Sensei', 'institution_id' => $T_INST );

$recon_without = $recon_of( $world );
$recon_with    = $recon_of( $with );
$figures       = static function ( array $recon ) {
	return array( $recon['students_without_reports'], $recon['reports_without_students'], $recon['status_disagreements'], $recon['duplicate_emails'], $recon['no_institution'], $recon['no_start_date'] );
};

ck( 'the world without a test institution has what the checks below need: a student with no report, no start date, and a disagreement',
	array( $recon_without['students_without_reports'], $recon_without['no_start_date'], $recon_without['status_disagreements'] ),
	array( array( 'In Sensei' => 1 ), array( 'In Sensei' => 1 ), 1 ) );
ck( 'students_without_reports, reports_without_students, status_disagreements, duplicate_emails, no_institution and no_start_date are those of the world without the test institution',
	$figures( $recon_with ), $figures( $recon_without ) );
ck( 'a status disagreement of the test institution\'s is still listed, marked as a test one, beside the real one, which is not', array(
	array_column( $recon_with['status_disagreement_rows'], 'name' ),
	array_column( $recon_with['status_disagreement_rows'], 'test' ),
	array_column( $recon_without['status_disagreement_rows'], 'test' ),
), array( array( 'Real Three', 'Test Three' ), array( false, true ), array( false ) ) );
ck( 'and the mentored student the address join missed at the test institution is still listed',
	array_column( $recon_with['mentored_without_reports'], 'students_record' ), array( 'recTESTS0000004' ) );

// A test institution's report row with no Students row is left out of reports_without_students; a real one's is not.
$orphans = $world;
$orphans['students'][] = array( 'record_id' => 'recTESTORPH0001', 'name' => 'Test Orphan', 'email_key' => 'orphan-test@example.test', 'email' => 'orphan-test@example.test', 'program' => 'In Sensei', 'institution_id' => $T_INST );
ck( 'a test institution\'s Students Reports row with no Students row is tallied in none of the numbers', $recon_of( $orphans )['reports_without_students'], $recon_without['reports_without_students'] );
$orphans['students'][] = array( 'record_id' => 'recREALORPH0001', 'name' => 'Real Orphan', 'email_key' => 'orphan-real@example.test', 'email' => 'orphan-real@example.test', 'program' => 'In Sensei', 'institution_id' => $R_INST );
ck( 'while a real one\'s is', $recon_of( $orphans )['reports_without_students'], array( 'In Sensei' => 1 ) );

// A test row on a real row's address: no duplicate for the real institution, and the real row's disagreement is
// counted and listed first, with the test row's listed after it, tallied in nothing.
$shared             = $world;
$shared['rows']['recREALS0000002']['email_key'] = 'real-three@example.test';
$shared['rows']['recREALS0000002']['status']    = 'Paused';
unset( $shared['rows']['recREALS0000003'] );
$shared['students'][1]['program']               = 'In Sensei';
$shared_without = $recon_of( $shared );
$shared['rows'] = array( 'recTESTS0000000' => $row_of( 'recTESTS0000000', 'Test Shared', 'real-three@example.test', 'Graduate', $T_INST, '2026-05-04' ) ) + $shared['rows'];
$shared_with = $recon_of( $shared );
ck( 'a test row sharing an address with a real row: the same duplicates and disagreements as without it, the real row\'s disagreement still counted',
	array( $shared_with['duplicate_emails'], $shared_with['status_disagreements'] ), array( $shared_without['duplicate_emails'], $shared_without['status_disagreements'] ) );
ck( 'and the real row\'s disagreement is the one listed for the address', array_column( $shared_with['status_disagreement_rows'], 'students_record' ), array_column( $shared_without['status_disagreement_rows'], 'students_record' ) );
ck( 'the shared-address world holds a real disagreement', $shared_without['status_disagreements'], 1 );

// With no test institution at all, the row listed for an address is the first in file order, as it always was
// (here the later record ID comes first in the file).
$plain_order = array( 'rows' => array(
	'recZZZORDER0001' => $row_of( 'recZZZORDER0001', 'Order Z', 'order@example.test', 'Paused', $R_INST, '2026-05-04' ),
	'recAAAORDER0001' => $row_of( 'recAAAORDER0001', 'Order A', 'order@example.test', 'Graduate', $R_INST, '2026-05-04' ),
), 'students' => array( array( 'record_id' => 'recORDERREP0001', 'name' => 'Order', 'email_key' => 'order@example.test', 'email' => 'order@example.test', 'program' => 'In Sensei', 'institution_id' => $R_INST ) ) );
ck( 'one report address matching several disagreeing Students rows lists the first in file order', array_column( $recon_of( $plain_order )['status_disagreement_rows'], 'students_record' ), array( 'recZZZORDER0001' ) );

// A test institution renamed away from TEST is real again: its rows are tallied like any other.
WPCPM_Institutions_Index::write(
	array(
		$T_INST => array( 'record_id' => $T_INST, 'name' => 'Example Institution', 'stage' => 'Confirmed' ),
		$R_INST => array( 'record_id' => $R_INST, 'name' => 'Real University', 'stage' => 'Confirmed' ),
	),
	time()
);

$recon_real = $recon_of( $with );

ck( 'renamed away from TEST, the same rows are counted: one more disagreement, a duplicate address, three more students with no report and one more with no start date',
	array( $recon_real['status_disagreements'], $recon_real['duplicate_emails'], $recon_real['students_without_reports'], $recon_real['no_start_date'] ),
	array( 2, array( $T_INST => 1 ), array( 'In Sensei' => 4 ), array( 'In Sensei' => 2 ) ) );

unset( $GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ] );

echo "\n=== The reference report ===\n";

ck( 'Reference has one cohort, 2026 H1', array_keys( $counts['institutions'][ $reference ] ), array( '2026-H1' ) );
ck( 'and participation() reads 15 / 8 / 2 / 5',
	$counts['institutions'][ $reference ]['2026-H1'],
	array( 'signed_up' => 15, 'graduated' => 8, 'pending' => 2, 'active' => 0, 'withdrawn' => 0, 'not_started' => 5, 'other' => 0 ) );

$roster = WPCPM_Roster_Index::read( $reference );

ck( 'The reference roster holds its 15 rows', count( $roster['rows'] ), 15 );
ck( 'stamped with the run\'s start time', $roster['read'], $started );
ck( 'Dee has cohorts for May, August and the rows with no date, in that order',
	array_keys( $counts['institutions'][ $dee ] ), array( '2026-H1', '2026-H2', 'none' ) );
ck( 'the three unlinked rows are on the manager\'s list', count( WPCPM_Roster_Index::unlinked() ), 3 );

echo "\n=== What a roster row holds ===\n";

$k9 = $roster['rows'][ $ids['k9'] ];

ck( 'the row is in the index shape', array_keys( $k9 ), WPCPM_Roster_Index::KEYS );

// **And it was in that shape before `clean()` ever saw it.** The Students pass builds each row
// once; the join, the mentor fill and `phase_provision()` then write into it by key, and
// `WPCPM_Roster_Index::clean()` runs only at the end. A key the builder leaves out is therefore
// a key nothing in between can lend into without testing for its existence first, which is how
// a column ends up silently absent for every student on a roster.
$mid = null;

foreach ( $GLOBALS['states'] as $state ) {
	if ( 'provision' === ( $state['phase'] ?? '' ) && ! empty( $state['rows'] ) ) {
		$mid = $state;
		break;
	}
}

$built    = array_keys( $mid['rows'][ $ids['k9'] ] );
$declared = WPCPM_Roster_Index::KEYS;

sort( $built );
sort( $declared );

ck( 'the Students pass built it with every key the index declares', $built, $declared );
ck( 'with the columns read from the table',
	array( $k9['name'], $k9['email_key'], $k9['status'], $k9['institution'], $k9['start'], $k9['end'], $k9['has_mentor'], $k9['username'], $k9['field_of_study'], $k9['tutor'], $k9['import_key'] ),
	array( 'Reference Pending 9', 'reference-pending-9@example.test', 'Pending graduation', $reference, '2026-03-02', '2026-06-30', true, 'reference-pending-nine', 'Technology & Engineering', 'Ola Tutor', 'batch-1:9' ) );
ck( 'its report and its account were filled in', array( $k9['reports'], $k9['user_id'] > 0 ), array( array( $ids['rk9'] ), true ) );

// **The profile lives on the reports row, not on the Students row.** Measured on the live
// base: at one university the Students table's `WP Profile` column is empty for all fifteen
// of their students while the reports row carries one for eleven of the same fifteen, so a
// roster reading only the Students column showed no WordPress.org profile at all and read as
// though nobody in the program had one. It is the first step of onboarding.
$k1 = $roster['rows'][ $ids['k1'] ];

ck( 'a student with no profile on their Students row takes the one on their report', $k1['username'], 'reference-grad-one' );
// Only when the Students side gave nothing: a school that does populate its own column keeps
// what it wrote there.
ck( 'and a Students row that has its own keeps it', $k9['username'], 'reference-pending-nine' );
// A student with neither is still empty, rather than borrowing somebody else's.
ck( 'a student with neither has none', $roster['rows'][ $ids['k2'] ]['username'], '' );

// The same for every other column the reports row can lend. Each of these was found by
// somebody looking at a real roster and asking why a cell was blank, one at a time, so they
// are asserted together: the roster reads all of them off the index for a student who has
// never signed in, which is most students on a school's roster.
ck( 'the website comes off the report record too', $k1['website'], 'https://reference-grad-one.example.test' );
ck( 'and so does the contribution team', $k1['team'], 'Polyglots' );
// A row the reports side never reached lends nothing, rather than borrowing a neighbor's.
ck( 'a student with no report record has none of them', array( $roster['rows'][ $ids['k2'] ]['website'], $roster['rows'][ $ids['k2'] ]['team'] ), array( '', '' ) );

echo "\n=== Hours reach the roster ===\n";

// Airtable returns only the fields a request names, so a column left out of the pass's list
// arrives as an absent cell rather than as an error: the roster would read "Not recorded" for
// every student in the program and nothing anywhere would say why.
$reports_fetch  = array_values( array_filter( $GLOBALS['fetches'], static function ( $f ) use ( $reports_table ) { return $f['table'] === $reports_table; } ) );
$reports_fields = json_decode( file_get_contents( __DIR__ . '/fixtures/reports-table-fields.json' ), true );

ck( 'the reports pass asks Airtable for the hours column',
	in_array( $fields['report_hours'], $reports_fetch[0]['fields'], true ), true );
// The name is the base's, byte for byte. A column asked for under a name the base does not
// have is not an error either: Airtable answers with the rows and without that field.
ck( sprintf( "'%s' is a column of the Students Reports table, byte for byte", $fields['report_hours'] ),
	in_array( $fields['report_hours'], $reports_fields['fields'], true ), true );

// The Mentors table's own fixture, checked the same way: a rename in the grid must fail here
// before it fails a PATCH, the way it already does for the Students and Reports columns above.
$mentors_fixture = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/mentors-table-fields.json' ), true );
$mentor_names    = array();
foreach ( WPCPM_Mentors_Sync::fields() as $key => $name ) {
	if ( 0 === strpos( $key, 'mentor_' ) ) {
		$mentor_names[ $key ] = $name;
	}
}
ck( 'every mentor_* column of fields() is a field of the Mentors table', array_values( array_diff( $mentor_names, (array) $mentors_fixture['fields'] ) ), array() );

// **Fractional, and kept that way.** 135.5 is a real value on the live base. An `intval()` or
// a `round()` anywhere on this path prints 135 and tells a school half an hour of somebody's
// term did not happen, so the sync carries the number as the string the base sent.
ck( 'a fractional count reaches the roster row undivided and unrounded', $k1['hours'], '135.5' );

// **Zero is an answer, and `empty()` cannot tell it from silence.** The lend guard compares
// against '' for exactly this row: a student who has logged nothing is not a student nobody
// has logged for, and lending on truthiness would file the first under the second.
ck( 'a logged zero is lent onto the roster row', $k9['hours'], '0' );

// The other half of the same rule. A report row with no hours cell at all leaves the roster
// row empty, so the two students render differently: "0 of 150" against "Not recorded".
ck( 'a report row with no hours cell lends nothing', $roster['rows'][ $ids['k2'] ]['hours'], '' );
ck( 'and a student with no report record has none either', $roster['rows'][ $ids['k11'] ]['hours'], '' );

// **Past the target, and printed as it stands.** Four students on the live base have run over
// 150 hours; nothing on this path may clamp to the target or treat it as a ceiling.
$roster_bee = WPCPM_Roster_Index::rows( $bee );

ck( 'a count past the track target is carried whole', $roster_bee[ $ids['b1a'] ]['hours'], '400' );
// Both Students rows join the one report, the case-only duplicate included, so the lend has to
// reach both of them rather than the first one it meets.
ck( 'and reaches the case-only duplicate of that row too', $roster_bee[ $ids['b1b'] ]['hours'], '400' );

// Graduate 2, not 1: Graduate 1 is the one with a pre-existing account.
$k2 = $roster['rows'][ $ids['k2'] ];

ck( 'a graduate with a report but no account still lists the report',
	array( $k2['reports'], $k2['user_id'] ), array( array( $ids['rk2'] ), 0 ) );
ck( 'and the graduate whose account exists is pointed at it',
	$roster['rows'][ $ids['k1'] ]['user_id'], 100 );

echo "\n=== The report's last edit reaches user meta ===\n";

ck( 'the reports pass asks Airtable for the report-edited column',
	in_array( $fields['report_edited'], $reports_fetch[0]['fields'], true ), true );
ck( sprintf( "'%s' is a column of the Students Reports table, byte for byte", $fields['report_edited'] ),
	in_array( $fields['report_edited'], $reports_fields['fields'], true ), true );

$edited_user = user_id_for( 'reference-pending-9@example.test' );
ck( 'an ISO 8601 cell is written as a Unix time',
	$GLOBALS['umeta'][ $edited_user ][ WPCPM_Student_Activity::META_EDITED ] ?? null, strtotime( '2026-11-08T10:15:00.000Z' ) );
$unparsed_user = user_id_for( 'reference-pending-10@example.test' );
ck( 'a cell that does not parse leaves the meta as it was (absent)',
	isset( $GLOBALS['umeta'][ $unparsed_user ] ) && array_key_exists( WPCPM_Student_Activity::META_EDITED, $GLOBALS['umeta'][ $unparsed_user ] ), false );
ck( 'and the edit time is not kept in the program row',
	isset( $GLOBALS['umeta'][ $edited_user ][ WPCPM_Students_Sync::META_PROGRAM ]['report_edited'] ), false );
ck( 'a row without a report has neither',
	array( $roster['rows'][ $ids['k11'] ]['reports'], $roster['rows'][ $ids['k11'] ]['user_id'] ), array( array(), 0 ) );

$leak = false;
foreach ( $GLOBALS['opts'] as $name => $value ) {
	if ( 0 === strpos( (string) $name, WPCPM_Roster_Index::OPT_PREFIX ) && false !== strpos( wp_json_encode( $value ), 'accessibility' ) ) {
		$leak = $name;
	}
	if ( 0 === strpos( (string) $name, WPCPM_Roster_Index::OPT_PREFIX ) && false !== strpos( wp_json_encode( $value ), 'Screen reader' ) ) {
		$leak = $name;
	}
}
ck( 'no roster option holds an accessibility key or the disclosure itself', $leak, false );

echo "\n=== The stamp, and whose word it is on ===\n";

/**
 * The account behind an address, with its stamp and its program row.
 */
function account( $email ) {
	$user = get_user_by( 'email', $email );

	if ( ! $user ) {
		return array( 'id' => 0, 'stamp' => '(no account)', 'program' => array() );
	}

	$meta = $GLOBALS['umeta'][ $user->ID ] ?? array();

	return array(
		'id'      => $user->ID,
		'stamp'   => array_key_exists( WPCPM_Students_Sync::META_INSTITUTION, $meta ) ? $meta[ WPCPM_Students_Sync::META_INSTITUTION ] : '(absent)',
		'program' => $meta[ WPCPM_Students_Sync::META_PROGRAM ] ?? array(),
	);
}

$a = account( 'reference-pending-9@example.test' );

ck( 'a joined account is stamped with the Students row\'s institution', $a['stamp'], $reference );
ck( 'on the Students table\'s word', $a['program']['institution_source'], 'students' );
ck( 'and the roster row points back at the account', $k9['user_id'], $a['id'] );

$a = account( 'bee-twice-1@example.test' );

ck( 'two Students rows that agree stamp their institution', $a['stamp'], $bee );
ck( 'still on the Students table\'s word', $a['program']['institution_source'], 'students' );
$roster_b = WPCPM_Roster_Index::rows( $bee );

ck( 'both rows list the report and the account, the case-only duplicate included',
	array(
		$roster_b[ $ids['b1a'] ]['reports'],
		$roster_b[ $ids['b1a'] ]['user_id'],
		$roster_b[ $ids['b1b'] ]['reports'],
		$roster_b[ $ids['b1b'] ]['user_id'],
	),
	array( array( $ids['rb1'] ), $a['id'], array( $ids['rb1'] ), $a['id'] ) );

$a = account( 'reports-only-' . sanitize_key( 'In Sensei' ) . '-1@example.test' );

ck( 'a reports-only account is stamped from the reports-side link', $a['stamp'], $dee );
ck( 'marked as the reports table\'s word', $a['program']['institution_source'], 'reports' );

$a = account( 'unlinked-1@example.test' );

// The authority's blank wins over the reports-side link. The stamp is the fence key, so
// stamping this account from the reports side would hand Dee's roster an account the
// Students table - the authority, design decision 2 - files under nobody, which is the
// failure design decision 1 exists to prevent. The reports-side link is the fallback only
// where the authority is silent, and a row that names no institution is not silence.
ck( 'a Students row that names no institution leaves the account unstamped', $a['stamp'], '(absent)' );
ck( 'still on the Students table\'s word, which is blank', $a['program']['institution_source'], 'students' );
ck( 'and its row is on the unlinked list with the account filled in',
	WPCPM_Roster_Index::unlinked()[ $ids['u1'] ]['user_id'], $a['id'] );

// Counted once and once only: the row is an institution-less row on the reconciliation
// card and on the unlinked list above, and is not also a reports-side stamp.
$on_a_roster = array();

foreach ( array_keys( $counts['institutions'] ) as $institution ) {
	if ( isset( WPCPM_Roster_Index::rows( $institution )[ $ids['u1'] ] ) ) {
		$on_a_roster[] = $institution;
	}
}

// The count is in the label so a run that grouped no rosters at all cannot pass this quietly.
ck( sprintf( 'and on none of the %d institution rosters', count( $counts['institutions'] ) ), $on_a_roster, array() );
ck( 'the reports-side stamps count only the addresses the Students table has no row for',
	$stats['stamped_from_reports'], 13 );

$a = account( 'shared@example.test' );

ck( 'one address under two institutions gets an account', $a['id'] > 0, true );
ck( 'but no stamp at all, not an empty one', $a['stamp'], '(absent)' );
ck( 'and no source', $a['program']['institution_source'], '' );
ck( 'the conflict is counted', $stats['conflicts'], 1 );
ck( 'and named, with the reason',
	count( array_filter( $report['notices'], static function ( $n ) { return false !== strpos( $n, 'duplicate email in the Students table' ) && false !== strpos( $n, 'Shared Address' ); } ) ),
	1 );
ck( 'neither disputed row is given the account or the report',
	array(
		WPCPM_Roster_Index::rows( $eee )[ $ids['e'] ]['user_id'], WPCPM_Roster_Index::rows( $eee )[ $ids['e'] ]['reports'],
		WPCPM_Roster_Index::rows( $fff )[ $ids['f'] ]['user_id'], WPCPM_Roster_Index::rows( $fff )[ $ids['f'] ]['reports'],
	),
	array( 0, array(), 0, array() ) );

$a = account( 'reference-grad-1@example.test' );

ck( 'a graduate with an existing account is stamped', $a['stamp'], $reference );
ck( 'and kept inactive, as before', $GLOBALS['umeta'][ $a['id'] ][ WPCPM_Students_Sync::META_ACTIVE ], 0 );
ck( 'and not given the Student role: a graduate who had lost it, or never held it, gets nothing back', in_array( WPCPM_Roles::ROLE_STUDENT, $GLOBALS['users'][ $a['id'] ]['roles'], true ), false );
ck( 'a graduate with no account gets none', account( 'reference-grad-2@example.test' )['id'], 0 );

echo "\n=== wpcpm_student_program keeps its shape ===\n";

$program = account( 'reference-pending-9@example.test' )['program'];

ck( 'every key the row had, plus institution_source, and nothing else',
	array_keys( $program ),
	array( 'record_id', 'name', 'email', 'program', 'is_past', 'start', 'end', 'institution', 'profile', 'username', 'slack', 'team', 'website', 'hours', 'link', 'tutor', 'field_of_study', 'accessibility', 'report_files', 'institution_source' ) );
// **`hours` has to be one of them.** This block is replaced whole on every run, and
// `apply_report()` writes the student's own saved hours into it between runs; a sync that
// rebuilt the block without the key would delete that value on every run, and the roster reads
// this copy before it reads the index.
ck( 'the hours the report row carried are in the cached block', $program['hours'], '0' );
ck( 'the institution is still the resolved name the cards print', $program['institution'], 'Reference University of Example' );
ck( 'the accessibility needs still reach the program row', $program['accessibility'], 'Screen reader user' );
ck( 'and so do the tutor and the field of study',
	array( $program['tutor'], $program['field_of_study'] ), array( 'Ola Tutor', 'Technology & Engineering' ) );
ck( 'the reports-side record ID never becomes a program key', isset( $program['institution_id'] ), false );

echo "\n=== Leaving the synced set ===\n";

// Reference Pending 9 is removed from both tables; the next run must clear the stamp.
$k9_id = account( 'reference-pending-9@example.test' )['id'];

foreach ( array( $students_table, $reports_table ) as $table ) {
	$GLOBALS['airtable'][ $table ] = array_values( array_filter( $GLOBALS['airtable'][ $table ], static function ( $r ) use ( $fields ) {
		return 'reference-pending-9@example.test' !== ( $r['fields']['Email'] ?? '' );
	} ) );
}

$second = run_sync();

ck( 'the second run finished', $second > 0 && ! isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ), true );
ck( 'the departed student\'s stamp is deleted', array_key_exists( WPCPM_Students_Sync::META_INSTITUTION, $GLOBALS['umeta'][ $k9_id ] ), false );
ck( 'and the account is inactive', $GLOBALS['umeta'][ $k9_id ][ WPCPM_Students_Sync::META_ACTIVE ], 0 );
ck( 'with the Student role gone', in_array( WPCPM_Roles::ROLE_STUDENT, ( new WP_User( $k9_id ) )->roles, true ), false );
ck( 'the classmate who stayed keeps the stamp', account( 'reference-pending-10@example.test' )['stamp'], $reference );
ck( 'the graduate\'s stamp survives too: finished is not departed', account( 'reference-grad-1@example.test' )['stamp'], $reference );
ck( 'The reference roster is down to 14 rows', count( WPCPM_Roster_Index::rows( $reference ) ), 14 );
ck( 'and reads as of the second run', WPCPM_Roster_Index::read( $reference )['read'], $second );

echo "\n=== A run started under the previous version ===\n";

// Its state has no `rows`; finishing it must not replace the index with an empty one.
$snapshot = array_filter( $GLOBALS['opts'], static function ( $name ) { return 0 === strpos( (string) $name, WPCPM_Roster_Index::OPT_PREFIX ); }, ARRAY_FILTER_USE_KEY );

$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] = array(
	'phase'    => 'provision',
	'offset'   => null,
	'cursor'   => 0,
	'started'  => time() - 300,
	'touched'  => time(),
	'steps'    => array(),
	'students' => array(),
	'mentors'  => array(),
	'pending'  => array(),
	'tutors'   => array(),
	'study'    => array(),
	'access'   => array(),
	'stats'    => array( 'students_seen' => 0, 'mentors_seen' => 0, 'profiles_read' => 0, 'created' => 0, 'linked' => 0, 'updated' => 0, 'invited' => 0, 'assigned' => 0, 'revoked' => 0, 'skipped' => 0, 'conflicts' => 0, 'no_mentor' => 0 ),
	'notices'  => array(),
	// It read nobody, which the count check would stop (1.123.58): accepted, so the run reaches its
	// finish, which is what this block reads.
	'accepted' => true,
);

WPCPM_Students_Sync::run_tick( 60 );

$after = array_filter( $GLOBALS['opts'], static function ( $name ) { return 0 === strpos( (string) $name, WPCPM_Roster_Index::OPT_PREFIX ); }, ARRAY_FILTER_USE_KEY );

ck( 'the old run finished', isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ), false );
ck( 'and left every roster option exactly as it was', $after, $snapshot );

echo "\n=== A roster edit and an import landing while a run is in flight ===\n";

/**
 * The Students record ID behind an address in the fixture.
 */
function student_record_for( $email ) {
	global $students_table, $fields;

	foreach ( $GLOBALS['airtable'][ $students_table ] as $record ) {
		if ( strtolower( $record['fields'][ $fields['student_email'] ] ?? '' ) === strtolower( $email ) ) {
			return $record['id'];
		}
	}

	return '';
}

$edited   = student_record_for( 'dee-current-1@example.test' );
$stale    = student_record_for( 'dee-current-2@example.test' );
$imported = 'recIMPORTED000001';
$new_inst = 'recINSTNEW0000001';

// A row an import wrote a minute before this run: stamped, but before the run's read, so it is
// the sync's to replace. Its stored copy is given a status the table does not say.
$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $dee ) ]['rows'][ $stale ]['status']  = 'Paused';
$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $dee ) ]['rows'][ $stale ]['touched'] = time() - 60;

$GLOBALS['seen'] = array();
$GLOBALS['after_read'][ $students_table ] = static function () use ( $dee, $edited, $imported, $new_inst, $students_table, $fields ) {
	// A school member presses "Mark as graduated": Airtable is written first, then
	// WPCPM_Institution_Students::forget() writes the roster through update().
	foreach ( $GLOBALS['airtable'][ $students_table ] as $i => $record ) {
		if ( $record['id'] === $edited ) {
			$GLOBALS['airtable'][ $students_table ][ $i ]['fields'][ $fields['student_status'] ] = 'Graduate';
		}
	}

	$updated = WPCPM_Roster_Index::update( $dee, $edited, array( 'status' => 'Graduate' ) );

	// An import slice creates a student for an institution the run found no Students rows
	// for at all: WPCPM_Institution_Create::announce() writes the roster through insert().
	WPCPM_Roster_Index::insert( $new_inst, array( 'record_id' => $imported, 'name' => 'Imported Student', 'email' => 'imported@example.test', 'status' => 'In Sensei', 'institution' => $new_inst, 'start' => '2026-09-01' ) );

	$GLOBALS['seen'] = array(
		'updated'  => $updated,
		'status'   => WPCPM_Roster_Index::rows( $dee )[ $edited ]['status'],
		'imported' => isset( WPCPM_Roster_Index::rows( $new_inst )[ $imported ] ),
	);
};

$third    = run_sync();
$dee_rows = WPCPM_Roster_Index::rows( $dee );

ck( 'the edit and the import landed after the Students table was read, and were on the rosters at once',
	$GLOBALS['seen'], array( 'updated' => true, 'status' => 'Graduate', 'imported' => true ) );
ck( 'when the run finished, the graduate press stood', $dee_rows[ $edited ]['status'], 'Graduate' );
ck( 'with its stamp, dated inside the run', $dee_rows[ $edited ]['touched'] >= $third, true );
ck( "the imported student is on the new institution's roster, which the run would otherwise have emptied",
	isset( WPCPM_Roster_Index::rows( $new_inst )[ $imported ] ), true );
ck( 'and that institution is in the counts, with no participation to report yet',
	WPCPM_Roster_Index::counts()['institutions'][ $new_inst ], array() );
ck( "the row written before the run began was replaced by the run's copy",
	array( $dee_rows[ $stale ]['status'], $dee_rows[ $stale ]['touched'] ), array( 'In Sensei', 0 ) );
ck( "the rest of the roster is the run's and carries no stamp", $dee_rows[ $ids['dev'] ]['touched'], 0 );
ck( 'the roster reads as of this run', WPCPM_Roster_Index::read( $dee )['read'], $third );

// The next run began after the edit and read the table with it in it, so its copy wins: the
// press is in the table now, and the imported student, whom this fixture's table never gets,
// is off the roster again. A second has to pass, or the run begins in the stamp's own second.
sleep( 1 );
run_sync();

ck( "the next run's copy of the graduated student is the table's, unstamped",
	array( WPCPM_Roster_Index::rows( $dee )[ $edited ]['status'], WPCPM_Roster_Index::rows( $dee )[ $edited ]['touched'] ), array( 'Graduate', 0 ) );
ck( 'and the student the table never had is off the roster', WPCPM_Roster_Index::rows( $new_inst ), array() );
ck( 'whose institution left the counts with them', isset( WPCPM_Roster_Index::counts()['institutions'][ $new_inst ] ), false );

echo "\n=== Two report rows for one address ===\n";

/**
 * The account behind an address, or 0.
 */
function user_id_for( $email ) {
	foreach ( $GLOBALS['users'] as $id => $user ) {
		if ( $user['email'] === $email ) {
			return $id;
		}
	}

	return 0;
}

/**
 * Delete the account behind an address, meta and all.
 */
function forget_user( $email ) {
	$id = user_id_for( $email );

	unset( $GLOBALS['users'][ $id ], $GLOBALS['umeta'][ $id ] );
}

$mentors_table = $defaults['mentors_table'];

// Two mentors, neither with a WordPress.org profile, so no profile is fetched.
$GLOBALS['airtable'][ $mentors_table ] = array(
	array( 'id' => 'recMENTOR00000001', 'fields' => array( $fields['mentor_name'] => 'Mentor Example', $fields['mentor_email'] => 'mentor@example.test' ) ),
	array( 'id' => 'recMENTOR00000002', 'fields' => array( $fields['mentor_name'] => 'Second Mentor', $fields['mentor_email'] => 'second@example.test' ) ),
);

// A re-enrollment: last term's row, created first and now Dropped out, and this term's, In
// Sensei with a mentor. The account last term's sync made is stamped with the old row.
$email = 're-enrolled@example.test';
$s_re  = student_row( 'Re-enrolled Student', $email, 'In Sensei', $dee, '2026-08-03' );
$r_old = report_row( 'Re-enrolled Student', $email, 'Dropped out', $dee, array(), '2025-09-01T09:00:00.000Z' );
$r_new = report_row( 'Re-enrolled Student', $email, 'In Sensei', $dee, array( $fields['report_mentor'] => array( 'recMENTOR00000001' ) ), '2026-08-20T09:00:00.000Z' );

$GLOBALS['users'][200] = array( 'login' => 're-enrolled', 'email' => $email, 'name' => 'Re-enrolled Student', 'roles' => array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['umeta'][200] = array( WPCPM_Students_Sync::META_RECORD_ID => $r_old, WPCPM_Students_Sync::META_ACTIVE => 1 );

// A fresh pair, both In Sensei, the mentor only on the row created second.
$pair = 'pair@example.test';
student_row( 'Pair Student', $pair, 'In Sensei', $dee, '2026-08-03' );
$p_1 = report_row( 'Pair Student', $pair, 'In Sensei', $dee, array(), '2026-08-01T09:00:00.000Z' );
$p_2 = report_row( 'Pair Student', $pair, 'In Sensei', $dee, array( $fields['report_mentor'] => array( 'recMENTOR00000001' ) ), '2026-08-02T09:00:00.000Z' );

// An account stamped with a row the run no longer fetches: marked Duplicated, say.
$moved = 'moved@example.test';
student_row( 'Moved Student', $moved, 'In Sensei', $dee, '2026-08-03' );
$r_moved = report_row( 'Moved Student', $moved, 'In Sensei', $dee );

$GLOBALS['users'][201] = array( 'login' => 'moved', 'email' => $moved, 'name' => 'Moved Student', 'roles' => array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['umeta'][201] = array( WPCPM_Students_Sync::META_RECORD_ID => 'recRGONE000000001', WPCPM_Students_Sync::META_ACTIVE => 1 );

// Two live rows, the account stamped with the older; the newer names a second mentor.
$steady = 'steady@example.test';
student_row( 'Steady Student', $steady, 'In Sensei', $dee, '2026-08-03' );
$d_old = report_row( 'Steady Student', $steady, 'In Sensei', $dee, array(), '2026-01-10T09:00:00.000Z' );
$d_new = report_row( 'Steady Student', $steady, 'In Sensei', $dee, array( $fields['report_mentor'] => array( 'recMENTOR00000002' ) ), '2026-06-10T09:00:00.000Z' );

$GLOBALS['users'][202] = array( 'login' => 'steady', 'email' => $steady, 'name' => 'Steady Student', 'roles' => array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['umeta'][202] = array( WPCPM_Students_Sync::META_RECORD_ID => $d_old, WPCPM_Students_Sync::META_ACTIVE => 1 );

// One account, two rows under two addresses: the conflict that is still a conflict.
student_row( 'Two Addresses', 'two-a@example.test', 'In Sensei', $dee, '2026-08-03' );
$e_a = report_row( 'Two Addresses', 'two-a@example.test', 'In Sensei', $dee );
$e_b = report_row( 'Two Addresses (again)', 'two-b@example.test', 'In Sensei', $dee );

$GLOBALS['users'][203] = array( 'login' => 'two', 'email' => 'two-b@example.test', 'name' => 'Two Addresses', 'roles' => array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['umeta'][203] = array( WPCPM_Students_Sync::META_RECORD_ID => $e_a, WPCPM_Students_Sync::META_ACTIVE => 1 );

run_sync();
$report  = get_option( WPCPM_Students_Sync::OPT_REPORT );
$notices = implode( "\n", $report['notices'] );

ck( 'the run finished', isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ), false );

echo "--- a re-enrolled student follows this term's row ---\n";

ck( 'the account is re-stamped with the active row', get_user_meta( 200, WPCPM_Students_Sync::META_RECORD_ID, true ), $r_new );
ck( 'and is active', get_user_meta( 200, WPCPM_Students_Sync::META_ACTIVE, true ), 1 );
ck( 'its program row says In Sensei', get_user_meta( 200, WPCPM_Students_Sync::META_PROGRAM, true )['program'], 'In Sensei' );
ck( 'with the mentor the new row names', get_user_meta( 200, WPCPM_Students_Sync::META_MENTOR, true )['name'] ?? '', 'Mentor Example' );
ck( 'and the Student role kept', in_array( WPCPM_Roles::ROLE_STUDENT, $GLOBALS['users'][200]['roles'], true ), true );
ck( 'the move is named once, with the reason', substr_count( $notices, 'Re-enrolled Student: the account "re-enrolled" now follows report record ' . $r_new . ' rather than ' . $r_old . ', a record with the same address and a past status.' ), 1 );
ck( 'and the choice is logged', substr_count( $notices, 'Re-enrolled Student has 2 report records with the same address. The account follows ' . $r_new . ', the most recently created one with a current status; the others were left as they are.' ), 1 );
ck( 'the old row is no conflict', strpos( $notices, 'Skipped Re-enrolled Student' ), false );
ck( 'the roster row joins both report rows to the student, and the account',
	array( WPCPM_Roster_Index::rows( $dee )[ $s_re ]['reports'], WPCPM_Roster_Index::rows( $dee )[ $s_re ]['user_id'] ), array( array( $r_old, $r_new ), 200 ) );

echo "--- a fresh pair follows the most recently created row, whichever came back first ---\n";

$uid = user_id_for( $pair );

ck( 'an account was created for the pair', $uid > 0, true );
ck( 'stamped with the row created second', get_user_meta( $uid, WPCPM_Students_Sync::META_RECORD_ID, true ), $p_2 );
ck( 'so the student has the mentor that row names', get_user_meta( $uid, WPCPM_Students_Sync::META_MENTOR, true )['name'] ?? '', 'Mentor Example' );
ck( 'the first row is no conflict', strpos( $notices, 'Skipped Pair Student' ), false );

echo "--- an account whose row left the tracked set follows the row that remains ---\n";

ck( 'the account is re-stamped', get_user_meta( 201, WPCPM_Students_Sync::META_RECORD_ID, true ), $r_moved );
ck( 'active', get_user_meta( 201, WPCPM_Students_Sync::META_ACTIVE, true ), 1 );
ck( 'with the Student role', in_array( WPCPM_Roles::ROLE_STUDENT, $GLOBALS['users'][201]['roles'], true ), true );
ck( 'and the move is named', substr_count( $notices, 'Moved Student: the account "moved" was linked to report record recRGONE000000001, which is no longer among the tracked records, so it now follows ' . $r_moved . '.' ), 1 );

echo "--- an account on a live row stays on it ---\n";

ck( 'the account keeps the row it had, although a newer live row exists', get_user_meta( 202, WPCPM_Students_Sync::META_RECORD_ID, true ), $d_old );
ck( 'so its mentor card is still empty: the old row names none', get_user_meta( 202, WPCPM_Students_Sync::META_MENTOR, true ), array() );
ck( 'and the choice says why', substr_count( $notices, 'Steady Student has 2 report records with the same address. The account follows ' . $d_old . ', the record the account was already linked to; the others were left as they are.' ), 1 );
ck( 'the newer row is no conflict', strpos( $notices, 'Skipped Steady Student' ), false );

echo "--- one account under two addresses is still a conflict ---\n";

ck( 'the account keeps its own row', get_user_meta( 203, WPCPM_Students_Sync::META_RECORD_ID, true ), $e_a );
ck( 'the row under the other address is skipped as a conflict', substr_count( $notices, 'Skipped Two Addresses (again)' ), 1 );
ck( 'and counted: the shared-address conflict of the first run, plus this one', $report['stats']['conflicts'], 2 );

// The order the base returns the pair in changes nothing.
forget_user( $pair );

$rows = $GLOBALS['airtable'][ $reports_table ];
$i1   = array_search( $p_1, array_column( $rows, 'id' ), true );
$i2   = array_search( $p_2, array_column( $rows, 'id' ), true );

list( $rows[ $i1 ], $rows[ $i2 ] ) = array( $rows[ $i2 ], $rows[ $i1 ] );

$GLOBALS['airtable'][ $reports_table ] = $rows;

run_sync();
$uid     = user_id_for( $pair );
$notices = implode( "\n", get_option( WPCPM_Students_Sync::OPT_REPORT )['notices'] );

ck( 'with the pair returned in the other order the account follows the same row', get_user_meta( $uid, WPCPM_Students_Sync::META_RECORD_ID, true ), $p_2 );
ck( 'and has the same mentor', get_user_meta( $uid, WPCPM_Students_Sync::META_MENTOR, true )['name'] ?? '', 'Mentor Example' );
ck( 'the re-enrolled account, found by its new stamp, is not moved again', strpos( $notices, 'now follows report record ' . $r_new ), false );
ck( 'and still follows it', get_user_meta( 200, WPCPM_Students_Sync::META_RECORD_ID, true ), $r_new );

echo "\n=== A mentor read that fails for the run, not for one mentor ===\n";

$before_card                 = get_user_meta( 200, WPCPM_Students_Sync::META_MENTOR, true );
$GLOBALS['get_record_error'] = new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable asked us to wait 30 seconds before sending more requests.', array( 'status' => 429, 'retry_after' => 30 ) );
$GLOBALS['fetches']          = array();

WPCPM_Students_Sync::start();
unset( $GLOBALS['cron'][ WPCPM_Students_Sync::CRON_TICK ] );
$now = time();
WPCPM_Students_Sync::run_tick( 60 );

ck( 'the tick stopped in the mentors phase', $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['phase'] ?? '', 'mentors' );
ck( 'after one refused read, not after burning through every pending mentor',
	count( array_filter( $GLOBALS['fetches'], static function ( $f ) { return isset( $f['get'] ); } ) ), 1 );
ck( 'the error is recorded for the screen', get_option( WPCPM_Students_Sync::OPT_ERROR ), 'Airtable asked us to wait 30 seconds before sending more requests.' );
ck( 'the mentor cards were not touched', get_user_meta( 200, WPCPM_Students_Sync::META_MENTOR, true ), $before_card );
$when = wp_next_scheduled( WPCPM_Students_Sync::CRON_TICK );
ck( 'and the tick is back in half a minute', $when >= $now + 30 && $when <= $now + 32, true );

unset( $GLOBALS['get_record_error'] );
WPCPM_Students_Sync::run_tick( 60 );
$report = get_option( WPCPM_Students_Sync::OPT_REPORT );

ck( 'the resumed run finished', isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ), false );
ck( 'with every mentor card in place', get_user_meta( 200, WPCPM_Students_Sync::META_MENTOR, true )['name'] ?? '', 'Mentor Example' );
ck( 'the error cleared', get_option( WPCPM_Students_Sync::OPT_ERROR, '' ), '' );
ck( 'and the run report saying a read was refused and waited out',
	substr_count( implode( "\n", $report['notices'] ), 'A read was refused during this run (Airtable asked us to wait 30 seconds before sending more requests.). The run waited and carried on from where it stopped.' ), 1 );

echo "--- one mentor the base does not have is one mentor ---\n";

$GLOBALS['airtable'][ $mentors_table ] = array_slice( $GLOBALS['airtable'][ $mentors_table ], 0, 1 );

run_sync();
$report = get_option( WPCPM_Students_Sync::OPT_REPORT );

ck( 'the run finished', isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ), false );
ck( 'the missing mentor is named', substr_count( implode( "\n", $report['notices'] ), 'Could not read mentor recMENTOR00000002' ), 1 );
ck( "and the other mentor's card is written", get_user_meta( 200, WPCPM_Students_Sync::META_MENTOR, true )['name'] ?? '', 'Mentor Example' );

echo "\n=== A Designer Track row: the screenshots the base holds, counted ===\n";

/*
 * The Student Report Card never links an Airtable attachment URL - the base's own addresses
 * expire within hours - so the card has to be told how many files a screenshot column holds
 * without being given a way to reach them. The sync asks for the columns and keeps the count.
 */
$shot_local  = 'Practical: Local WordPress Environment for Design Testing - Screenshot';
$shot_style  = 'Practical: Style Book - Screenshot';
$design_mail = 'designer@example.test';

student_row( 'Dana Designer', $design_mail, 'Designer Track', $dee, '2026-02-01' );
report_row(
	'Dana Designer',
	$design_mail,
	'Designer Track',
	$dee,
	array(
		// The shape Airtable sends an attachment column in: a list of objects, each with the
		// expiring URL this code must never keep.
		$shot_local => array(
			array( 'id' => 'attONE0000000001', 'url' => 'https://v5.airtableusercontent.com/expiring/one.png', 'filename' => 'one.png' ),
			array( 'id' => 'attTWO0000000002', 'url' => 'https://v5.airtableusercontent.com/expiring/two.png', 'filename' => 'two.png' ),
		),
	)
);

run_sync();

$design_uid  = user_id_for( $design_mail );
$design_row  = get_user_meta( $design_uid, WPCPM_Students_Sync::META_PROGRAM, true );
$last_report = array_values( array_filter( $GLOBALS['fetches'], static function ( $f ) use ( $reports_table ) { return $f['table'] === $reports_table && ! empty( $f['fields'] ); } ) );

ck( 'the account exists and is on the fourth track', array( $design_uid > 0, $design_row['program'] ), array( true, 'Designer Track' ) );

// Asked for by name, like every other column the sync reads: Airtable returns only what a
// request lists, so a column left out arrives as an absent cell rather than as an error.
ck( 'the reports read asks for all ten screenshot columns',
	count( array_intersect( WPCPM_Student_Report_Form::image_columns(), $last_report[0]['fields'] ) ), 10 );

ck( 'the row carries the count of each screenshot column that holds something',
	$design_row['report_files'], array( $shot_local => 2 ) );

// Only what is there: ten zeroes on every student of every track would be a row of nothing,
// written to user meta for all of them.
ck( 'and says nothing about the columns that are empty',
	array_key_exists( $shot_style, $design_row['report_files'] ), false );

ck( 'a student on another track carries no counts at all',
	get_user_meta( 200, WPCPM_Students_Sync::META_PROGRAM, true )['report_files'], array() );

// The point of the count: not one Airtable address is kept anywhere the card could reach.
ck( 'and no expiring Airtable URL was stored',
	false !== strpos( wp_json_encode( $design_row ), 'airtableusercontent' ), false );

echo "\n=== A refused page read is resumed; a credential error is not ===\n";

$GLOBALS['fetch_error'][ $reports_table ] = new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable asked us to wait 45 seconds before sending more requests.', array( 'status' => 429, 'retry_after' => 45 ) );

WPCPM_Students_Sync::start();
unset( $GLOBALS['cron'][ WPCPM_Students_Sync::CRON_TICK ] );
$now = time();
WPCPM_Students_Sync::run_tick( 60 );
$progress = WPCPM_Students_Sync::progress();

ck( 'the tick stopped on the first page', $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['phase'] ?? '', 'reports' );
ck( 'the run is still running, and not stalled', array( $progress['running'], $progress['stalled'] ), array( true, false ) );
$when = wp_next_scheduled( WPCPM_Students_Sync::CRON_TICK );
ck( 'and the next tick is scheduled for when Airtable said, not the half-minute default', $when >= $now + 45 && $when <= $now + 47, true );

unset( $GLOBALS['fetch_error'], $GLOBALS['cron'][ WPCPM_Students_Sync::CRON_TICK ] );
$GLOBALS['left_former'] = array();

// One student's card is stale before the run, so a hand-off made before the run rewrites the card
// would carry the stale one and be told apart from a hand-off made after it.
foreach ( $GLOBALS['umeta'] as $carded => $meta ) {
	if ( ! empty( $meta[ WPCPM_Students_Sync::META_MENTOR ] ) ) {
		$GLOBALS['umeta'][ $carded ][ WPCPM_Students_Sync::META_MENTOR ] = array( 'record_id' => 'recSTALECARDXXXXX' );
		break;
	}
}

// The run was in flight when the release that counts `moved_off` was deployed: its stats have no
// such key, and the run must count from nothing rather than warn.
$GLOBALS['leave_former_answer'] = 2;
unset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['stats']['moved_off'] );
$moved_warnings = array();
set_error_handler(
	function ( $no, $msg ) use ( &$moved_warnings ) {
		$moved_warnings[] = $msg;
		return true;
	}
);
WPCPM_Students_Sync::run_tick( 60 );
restore_error_handler();
unset( $GLOBALS['leave_former_answer'] );

ck( 'the resumed run finished', isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ), false );
ck( 'the report counts what was taken off moved students, the sum of what leave_former() answered, with no warning for a run that began without the key',
	array( (int) ( get_option( WPCPM_Students_Sync::OPT_REPORT )['stats']['moved_off'] ?? -1 ), $moved_warnings ),
	array( 2 * count( $GLOBALS['left_former'] ), array() ) );
ck( 'a new run starts the count at nothing', WPCPM_Students_Sync::empty_stats()['moved_off'] ?? null, 0 );
$students_screen_src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students.php' );
ck( 'the Students screen labels the count in the run\'s report', false !== strpos( $students_screen_src, "'moved_off'     => __( 'Calls and group sessions taken off students whose mentor changed', 'wpcredits-program-manager' )," ), true );
ck( 'with the error cleared', get_option( WPCPM_Students_Sync::OPT_ERROR, '' ), '' );

// SESSIONS-7: every student the run assigned is handed to the sessions module, after their card is
// written, so a student whose pairing has settled on a new mentor leaves the old one's sessions.
$handed_cards = array();

foreach ( array_keys( $GLOBALS['left_former'] ) as $handed ) {
	$handed_cards[ $handed ] = get_user_meta( $handed, WPCPM_Students_Sync::META_MENTOR, true );
}

ck( 'every student the run assigned is handed on to leave a former mentor\'s sessions, each holding the card the run had just written',
    array( count( $GLOBALS['left_former'] ), $GLOBALS['left_former'] === $handed_cards, isset( $GLOBALS['left_former'][ $carded ] ), 'recSTALECARDXXXXX' !== ( $GLOBALS['umeta'][ $carded ][ WPCPM_Students_Sync::META_MENTOR ]['record_id'] ?? '' ) ),
    array( (int) get_option( WPCPM_Students_Sync::OPT_REPORT )['stats']['assigned'], true, true, true ) );

$transient = array(
	'a 502 from Airtable'          => new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 502): Bad Gateway', array( 'status' => 502 ) ),
	'a transport failure'          => new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ),
	'a body that would not decode' => new WP_Error( 'wpcpm_airtable_bad_response', 'Airtable returned an unexpected response.' ),
);

foreach ( $transient as $what => $error ) {
	$GLOBALS['fetch_error'][ $reports_table ] = $error;

	WPCPM_Students_Sync::start();
	unset( $GLOBALS['cron'][ WPCPM_Students_Sync::CRON_TICK ] );
	$now = time();
	WPCPM_Students_Sync::run_tick( 60 );
	$when = wp_next_scheduled( WPCPM_Students_Sync::CRON_TICK );

	ck( "$what is retried in half a minute", $when >= $now + 30 && $when <= $now + 32, true );

	WPCPM_Students_Sync::cancel();
}

$lasting = array(
	'a missing token'             => new WP_Error( 'wpcpm_no_token', 'No Airtable Personal Access Token is configured.' ),
	'a 403 from Airtable'         => new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 403): NOT_AUTHORIZED', array( 'status' => 403 ) ),
	'a table the base does not have' => new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 404): TABLE_NOT_FOUND', array( 'status' => 404 ) ),
);

foreach ( $lasting as $what => $error ) {
	$GLOBALS['fetch_error'][ $reports_table ] = $error;

	WPCPM_Students_Sync::start();
	unset( $GLOBALS['cron'][ WPCPM_Students_Sync::CRON_TICK ] );
	WPCPM_Students_Sync::run_tick( 60 );

	ck( "$what stops the run: no tick is scheduled", wp_next_scheduled( WPCPM_Students_Sync::CRON_TICK ), false );
	ck( 'and the state is kept for the screen, with the error',
		array( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['phase'] ?? '', get_option( WPCPM_Students_Sync::OPT_ERROR ) ),
		array( 'reports', $error->get_error_message() ) );

	WPCPM_Students_Sync::cancel();
}

unset( $GLOBALS['fetch_error'] );

echo "\n=== Counting the students on a track ===\n";

// The Track Builder's list shows how many students each track has now, and T2c refuses to
// unpublish a track while any synced student still holds its status (spec 7.5).
update_user_meta( 900, WPCPM_Students_Sync::META_PROGRAM, array( 'program' => 'Counting Track' ) );
update_user_meta( 901, WPCPM_Students_Sync::META_PROGRAM, array( 'program' => 'Counting Track' ) );
update_user_meta( 902, WPCPM_Students_Sync::META_PROGRAM, array( 'program' => 'Other Track' ) );

ck( 'the students on a track are counted', WPCPM_Students_Sync::count_on_status( 'Counting Track' ), 2 );
ck( 'a track nobody holds counts none, and so does no status at all',
    array( WPCPM_Students_Sync::count_on_status( 'Writing Track' ), WPCPM_Students_Sync::count_on_status( '' ) ),
    array( 0, 0 ) );

$all_counts = WPCPM_Students_Sync::counts_by_status();

ck( 'every status is counted in one answer',
    array_intersect_key( $all_counts, array( 'Counting Track' => 0, 'Other Track' => 0 ) ),
    array( 'Counting Track' => 2, 'Other Track' => 1 ) );

ck( 'and the statuses the rest of this suite set up are in the same answer, so it is one walk for all of them',
    array( isset( $all_counts['In Sensei'] ), count( $all_counts ) > 2 ), array( true, true ) );

/**
 * Let the held counts go, as a new request would: the answer lives for one request, and nothing in
 * production lets it go before then (T3c dropped the unused forget_counts()).
 */
function let_counts_go() {
	$let_go = Closure::bind(
		static function () {
			self::$counts = null;
		},
		null,
		'WPCPM_Students_Sync'
	);
	$let_go();
}

// The track list asks once per row, and a query per row grew with the roster (the T2b
// whole-branch review). Four rows now cost one walk, not four.
let_counts_go();
$GLOBALS['user_queries'] = 0;

foreach ( array( 'Counting Track', 'Other Track', 'Writing Track', 'Another Track' ) as $one ) {
	WPCPM_Students_Sync::count_on_status( $one );
}

ck( 'and four rows cost one walk over the students, not four', $GLOBALS['user_queries'], 1 );

// A process that changes a status and reads it again asks for the walk to happen afresh.
update_user_meta( 903, WPCPM_Students_Sync::META_PROGRAM, array( 'program' => 'Counting Track' ) );

ck( 'the held answer stands until it is let go', WPCPM_Students_Sync::count_on_status( 'Counting Track' ), 2 );

let_counts_go();

ck( 'and nothing in the class lets it go by hand any more', method_exists( 'WPCPM_Students_Sync', 'forget_counts' ), false );

ck( 'and then the next read walks again', WPCPM_Students_Sync::count_on_status( 'Counting Track' ), 3 );

echo "\n=== An ID query answered with rows (SURFACES-3) ===\n";

// The deep check of 1.109.1, SURFACES-3: asked for `'ID'`, `get_users()` answers stdClass rows on
// this program's site, and counts_by_status() and revoke_departed() cast each row straight to an
// int. Every row became 1 with a warning: the count came out 0, which let Unpublish take down a
// track students were on, and a departed student kept the role. Both read a row through id_of().
$GLOBALS['users_as_rows'] = true;
$row_warnings             = array();

set_error_handler(
	function ( $number, $message ) use ( &$row_warnings ) {
		$row_warnings[] = $message;

		return true;
	}
);

let_counts_go();
$counted_from_rows = WPCPM_Students_Sync::count_on_status( 'Counting Track' );

// Last in the suite, since the walk deactivates every linked account the empty set below leaves out.
$GLOBALS['users'][950] = array( 'login' => 'departed', 'email' => 'departed@example.test', 'name' => 'Departed Student', 'roles' => array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['umeta'][950] = array(
	WPCPM_Students_Sync::META_RECORD_ID => 'recDEPARTEDXXXXXX',
	WPCPM_Students_Sync::META_ACTIVE    => 1,
);
$revoke                = Closure::bind(
	static function ( array $state, array $settings ) {
		self::revoke_departed( $state, $settings );

		return $state;
	},
	null,
	'WPCPM_Students_Sync'
);
$revoke( array( 'students' => array(), 'stats' => array( 'revoked' => 0 ) ), array( 'student_on_inactive' => 'revoke' ) );

restore_error_handler();
$GLOBALS['users_as_rows'] = false;

ck( 'rows handed back for an ID query are read as the accounts they are: the students on a track are counted, a departed one loses the role, and nothing warns',
    array( $counted_from_rows, (int) get_user_meta( 950, WPCPM_Students_Sync::META_ACTIVE, true ), in_array( WPCPM_Roles::ROLE_STUDENT, $GLOBALS['users'][950]['roles'], true ), $row_warnings ),
    array( 3, 0, false, array() ) );

echo "\n=== A mentored student the email join misses (WPCredits#222) ===\n";

// The Students row carries the mentor and the school address; the Students Reports row carries
// the same mentor under the student's own address. The join is by address alone, so the row's
// `reports` list stays empty - and the roster used to call her "Waiting for a mentor" while her
// own card named her mentor.
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ]['institutions']['recINSTLICEO00001'] = 'Liceo of Example';
$s_222 = student_row( 'Mismatched Student', 'mismatched@school.example.test', 'In Sensei', 'recINSTLICEO00001', '2026-08-03', array( $fields['student_mentor'] => array( 'recMENTOR00000001' ) ) );
$s_223 = student_row( 'Unmentored Student', 'unmentored@example.test', 'In Sensei', 'recINSTLICEO00001', '2026-08-03' );
$r_222 = report_row( 'Mismatched Student', 'mismatched@home.example.test', 'In Sensei', 'recINSTLICEO00001', array( $fields['report_mentor'] => array( 'recMENTOR00000001' ) ) );

run_sync();

$liceo_row    = WPCPM_Roster_Index::rows( 'recINSTLICEO00001' )[ $s_222 ] ?? array();
$liceo_groups = WPCPM_Roster_Index::groups( 'recINSTLICEO00001' );

ck( 'the join still misses her: no report record on the row, a mentor beside it',
	array( $liceo_row['reports'] ?? null, $liceo_row['has_mentor'] ?? null ), array( array(), true ) );
ck( 'but she is Current, not waiting for a mentor',
	array( isset( $liceo_groups['current'][ $s_222 ] ), isset( $liceo_groups['waiting'][ $s_222 ] ) ), array( true, false ) );
ck( 'while a student with neither a mentor nor a report is still waiting',
	array( isset( $liceo_groups['current'][ $s_223 ] ), isset( $liceo_groups['waiting'][ $s_223 ] ) ), array( false, true ) );

echo "\n=== The reconciliation names the mentored rows the address join missed ===\n";

// Three shapes. Mismatched Student (above) is `unmatched`: her report row matched no Students
// row. Twice Filed is `elsewhere`: a second Students row of her name, under another
// institution, carries the report's address, so the report joined that row. Lonely Mentored
// is `none`: no report row of her name exists yet.
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ]['institutions']['recINSTOTHER00001'] = 'Other School of Example';
$s_twice_a = student_row( 'Twice Filed', 'twice@school.example.test', 'In Sensei', 'recINSTLICEO00001', '2026-08-03', array( $fields['student_mentor'] => array( 'recMENTOR00000001' ) ) );
$s_twice_b = student_row( 'Twice Filed', 'twice@home.example.test', 'In Sensei', 'recINSTOTHER00001', '2026-08-03', array( $fields['student_mentor'] => array( 'recMENTOR00000001' ) ) );
$r_twice   = report_row( 'Twice Filed', 'twice@home.example.test', 'In Sensei', 'recINSTOTHER00001', array( $fields['report_mentor'] => array( 'recMENTOR00000001' ) ) );
$s_lonely  = student_row( 'Lonely Mentored', 'lonely@school.example.test', 'In Sensei', 'recINSTLICEO00001', '2026-08-03', array( $fields['student_mentor'] => array( 'recMENTOR00000001' ) ) );

run_sync();

$missed = WPCPM_Roster_Index::counts()['reconciliation']['mentored_without_reports'] ?? null;
$by_row = array();
foreach ( (array) $missed as $entry ) { $by_row[ $entry['students_record'] ] = $entry; }

ck( 'three rows are named, and the unmentored student is not one of them',
	array( count( (array) $missed ), isset( $by_row[ $s_223 ] ) ), array( 3, false ) );
ck( 'the mismatched address: her report row, both addresses, and the outcome',
	array( $by_row[ $s_222 ]['outcome'] ?? null, $by_row[ $s_222 ]['reports_record'] ?? null, $by_row[ $s_222 ]['email'] ?? null, $by_row[ $s_222 ]['reports_email'] ?? null, $by_row[ $s_222 ]['institution'] ?? null, $by_row[ $s_222 ]['status'] ?? null ),
	array( 'unmatched', $r_222, 'mismatched@school.example.test', 'mismatched@home.example.test', 'recINSTLICEO00001', 'In Sensei' ) );
ck( 'the second Students row: the report is on the other row, filed under the other school',
	array( $by_row[ $s_twice_a ]['outcome'] ?? null, $by_row[ $s_twice_a ]['reports_record'] ?? null, $by_row[ $s_twice_a ]['joined_to'] ?? null, $by_row[ $s_twice_a ]['joined_to_institution'] ?? null ),
	array( 'elsewhere', $r_twice, $s_twice_b, 'recINSTOTHER00001' ) );
ck( 'the other row itself is joined, so it is not on the list', isset( $by_row[ $s_twice_b ] ), false );
ck( 'no report row at all: outcome none, the extra fields empty strings',
	array( $by_row[ $s_lonely ]['outcome'] ?? null, $by_row[ $s_lonely ]['reports_record'] ?? null, $by_row[ $s_lonely ]['reports_email'] ?? null, $by_row[ $s_lonely ]['joined_to'] ?? null ),
	array( 'none', '', '', '' ) );
ck( 'every entry has every key', array_keys( (array) ( $by_row[ $s_lonely ] ?? array() ) ),
	array( 'students_record', 'name', 'email', 'institution', 'status', 'outcome', 'reports_record', 'reports_email', 'joined_to', 'joined_to_institution' ) );

$report = get_option( WPCPM_Students_Sync::OPT_REPORT );
ck( 'the run report says so, once, with the count and where to look',
	substr_count( implode( "\n", (array) ( $report['notices'] ?? array() ) ), '3 students have a mentor but no report record under their address. The Reconciliation card on the Institutions screen\'s Sync and storage tab names each row and the address to fix.' ), 1 );

echo "\n=== What the base holds is what the cached rows keep ===\n";

// User meta unslashes what it is handed, as core's does, and the rows are decoded from Airtable's
// answer unslashed: a name, a Slack name or a mentor's name keeps a backslash only when the
// student's cached rows are written as slashed copies.
$typed_name   = 'Zoe C:\drafts, two \\\\ in a row, "Slash"';
$typed_slack  = '@zoe C:\drafts \\\\ "dm me"';
$typed_mentor = 'Mia C:\drafts, two \\\\ in a row, "Mentor"';

$GLOBALS['airtable'][ $mentors_table ][] = array( 'id' => 'recMENTOR00000009', 'fields' => array( $fields['mentor_name'] => $typed_mentor, $fields['mentor_email'] => 'mia@example.test' ) );
student_row( $typed_name, 'zoe.slash@example.test', 'In Sensei', $dee, '2026-08-03' );
report_row( $typed_name, 'zoe.slash@example.test', 'In Sensei', $dee, array( $fields['report_slack'] => $typed_slack, $fields['report_mentor'] => array( 'recMENTOR00000009' ) ) );

run_sync();
$typed_id = user_id_for( 'zoe.slash@example.test' );

ck( 'the student has an account', $typed_id > 0, true );
ck( 'and the cached program row keeps the name and the Slack name exactly',
	array( get_user_meta( $typed_id, WPCPM_Students_Sync::META_PROGRAM, true )['name'] ?? null, get_user_meta( $typed_id, WPCPM_Students_Sync::META_PROGRAM, true )['slack'] ?? null ),
	array( $typed_name, $typed_slack ) );
ck( 'and the cached mentor row the mentor\'s name', get_user_meta( $typed_id, WPCPM_Students_Sync::META_MENTOR, true )['name'] ?? null, $typed_mentor );
ck( 'and the account it made carries the name exactly', $GLOBALS['users'][ $typed_id ]['name'] ?? null, $typed_name );

echo "\n=== What the base holds is what the mentors sync keeps ===\n";

// The mentors sync's writers, called as its phases call them: no suite runs that sync end to end
// (its schema and profile reads have no stand-in here), and these three are where it writes words.
// The two account writers moved to the shared provisioning step in 1.122.33, so they are called on
// `WPCPM_Mentor_Provision`; the mentees' writer stayed with the sync. User meta unslashes what it
// is handed, so the profile cell and the mentees' rows keep a backslash only as slashed copies.
$typed_profile = 'https://profiles.wordpress.org/mia-example/ C:\drafts \\\\ "x"';
$mentor_calls  = static function ( $class, $method, array $args ) {
	$m = new ReflectionMethod( $class, $method );

	// Before PHP 8.1 a private method has to be made accessible first, or the call is refused.
	if ( PHP_VERSION_ID < 80100 ) {
		$m->setAccessible( true );
	}

	return $m->invokeArgs( null, $args );
};
$mentor_state  = array( 'mentors' => array(), 'reports' => array(), 'tutors' => array(), 'study' => array(), 'access' => array(), 'notices' => array(), 'stats' => WPCPM_Mentors_Sync::empty_stats() );
$typed_mentor_row = array( 'record_id' => 'recMENTOR0000000A', 'name' => 'Mia Typed', 'profile' => $typed_profile );

$args       = array( 'miatyped', 'mia.typed@example.test', $typed_mentor_row );
$args[]     = &$mentor_state;
$created_id = (int) $mentor_calls( 'WPCPM_Mentor_Provision', 'create_mentor_user', $args );

ck( 'a mentor account the sync creates keeps the profile exactly as the base holds it', $created_id > 0 ? get_user_meta( $created_id, WPCPM_Mentors_Sync::META_PROFILE, true ) : null, $typed_profile );

$GLOBALS['users'][700] = array( 'login' => 'linked', 'email' => 'linked@example.test', 'name' => 'Linked Mentor', 'roles' => array( WPCPM_Roles::ROLE_MENTOR ) );
$args   = array( new WP_User( 700 ), array_merge( $typed_mentor_row, array( 'record_id' => 'recMENTOR0000000B' ) ), 'email' );
$args[] = &$mentor_state;
$mentor_calls( 'WPCPM_Mentor_Provision', 'link_existing_user', $args );

ck( 'and so does one it links to an existing account', get_user_meta( 700, WPCPM_Mentors_Sync::META_PROFILE, true ), $typed_profile );
// The address it sets is `esc_url_raw()`'s, which on a site drops a backslash but keeps a quote:
// core is handed it slashed, once, and keeps it as it was.
ck( 'the account\'s address is handed to core as a slashed copy, once', end( $GLOBALS['user_updates'] )['user_url'] ?? null, wp_slash( esc_url_raw( $typed_profile ) ) );
// This suite's `esc_url_raw()` keeps everything (it is the identity), so the check below pins
// the stand-in's path only: on a site `esc_url_raw()` has dropped the backslash before the update
// sees it, and the check above, the slashed copy handed over once, is the one that holds there.
ck( 'and kept as the profile names it', $GLOBALS['users'][700]['url'] ?? null, esc_url_raw( $typed_profile ) );

$mentor_state['mentors'] = array( 'recMENTOR0000000A' => array( 'user_id' => $created_id ) );
$mentor_state['reports'] = array( array( 'record_id' => 'recRTYPED00000001', 'name' => $typed_name, 'email_key' => 'zoe.slash@example.test', 'mentor_ids' => array( 'recMENTOR0000000A' ), 'is_past' => false ) );
$args = array();
$args[] = &$mentor_state;
$mentor_calls( 'WPCPM_Mentors_Sync', 'phase_assign', $args );

ck( 'and the mentee row it assigns keeps the student\'s name', get_user_meta( $created_id, WPCPM_Mentors_Sync::META_MENTEES, true )[0]['name'] ?? null, $typed_name );

echo "\n=== The course a Pending graduation student keeps ===\n";

// Pending graduation is on no track, and the status is the only place the base keeps a track: the
// sync's own row is replaced whole on every run. So the account keeps the last track status the
// sync saw, on a key of its own, and keeps it while the student waits to graduate.
$feedback_table = $defaults['feedback_table'];
$course_of      = static function ( $email ) {
	$id = user_id_for( $email );

	return ( $id && array_key_exists( WPCPM_Students_Sync::META_COURSE, $GLOBALS['umeta'][ $id ] ?? array() ) ) ? $GLOBALS['umeta'][ $id ][ WPCPM_Students_Sync::META_COURSE ] : '(absent)';
};
$feedback_reads = static function () use ( $feedback_table ) {
	return array_values( array_filter( $GLOBALS['fetches'], static function ( $f ) use ( $feedback_table ) { return $f['table'] === $feedback_table; } ) );
};
$set_status     = static function ( $record, $status ) use ( $reports_table, $fields ) {
	foreach ( $GLOBALS['airtable'][ $reports_table ] as $i => $row ) {
		if ( $row['id'] === $record ) {
			$GLOBALS['airtable'][ $reports_table ][ $i ]['fields'][ $fields['report_status'] ] = $status;
		}
	}
};

$GLOBALS['airtable'][ $feedback_table ] = array();

student_row( 'Pat Developer', 'pat.dev@example.test', 'Developer Track', $dee, '2026-08-03' );
$pat = report_row( 'Pat Developer', 'pat.dev@example.test', 'Developer Track', $dee );
student_row( 'Fay Fifty', 'fay.fifty@example.test', 'In Sensei 50h', $dee, '2026-08-03' );
$fay = report_row( 'Fay Fifty', 'fay.fifty@example.test', 'In Sensei 50h', $dee );

run_sync();

ck( 'a student on a track has that track remembered', array( $course_of( 'pat.dev@example.test' ), $course_of( 'fay.fifty@example.test' ) ), array( 'Developer Track', 'In Sensei 50h' ) );

$set_status( $pat, 'Pending graduation' );
$set_status( $fay, 'Pending graduation' );
run_sync();

ck( 'and keeps it once their status is Pending graduation', array( $course_of( 'pat.dev@example.test' ), $course_of( 'fay.fifty@example.test' ) ), array( 'Developer Track', 'In Sensei 50h' ) );
ck( 'while the program row says what the base says', get_user_meta( user_id_for( 'pat.dev@example.test' ), WPCPM_Students_Sync::META_PROGRAM, true )['program'] ?? null, 'Pending graduation' );
ck( 'and nothing is read from the Feedback table for a student whose course the site already knows', count( $feedback_reads() ), 0 );

// Back on a track: the track they are on now is the one remembered.
$set_status( $pat, 'Designer Track' );
run_sync();

ck( 'a student back on a track has the new track remembered in place of the old', $course_of( 'pat.dev@example.test' ), 'Designer Track' );

// Paused is on no track as well, and keeps what was remembered: the key only ever holds the last
// track seen, so a student paused and then put up for graduation still has their course.
$set_status( $pat, 'Paused' );
run_sync();

ck( 'a paused student keeps the last track too', $course_of( 'pat.dev@example.test' ), 'Designer Track' );

$set_status( $pat, 'Pending graduation' );
run_sync();

ck( 'and has it when they move on to Pending graduation', $course_of( 'pat.dev@example.test' ), 'Designer Track' );

// The first run after an update: an account the key was never written on, whose last row still names
// the track it was on. The row being replaced is read before it goes, so that track is kept.
unset( $GLOBALS['umeta'][ user_id_for( 'fay.fifty@example.test' ) ][ WPCPM_Students_Sync::META_COURSE ] );
$GLOBALS['umeta'][ user_id_for( 'fay.fifty@example.test' ) ][ WPCPM_Students_Sync::META_PROGRAM ]['program'] = 'In Sensei 50h';
run_sync();

ck( 'an account with no key yet keeps the track its last row named', $course_of( 'fay.fifty@example.test' ), 'In Sensei 50h' );
ck( 'and reading it cost no Feedback request', count( $feedback_reads() ), 0 );

// A track the base has and the site does not run yet: a student moved onto it is no longer on the
// course they were on before, so that course must not come back when they finish. The status is
// kept as the base spells it, and `course_status()` names it only once a track on the site holds it.
$settings_before = $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ];
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['student_statuses'] = array_merge( $defaults['student_statuses'], array( 'Translator Track' ) );

student_row( 'Quin Moving', 'quin.moving@example.test', 'In Sensei', $dee, '2026-08-03' );
$quin = report_row( 'Quin Moving', 'quin.moving@example.test', 'In Sensei', $dee );
run_sync();
$set_status( $quin, 'Graduate' );
run_sync();
$set_status( $quin, 'Translator Track' );
run_sync();

ck( 'a student moved onto a track the site does not run yet has that track kept, not the one before it', $course_of( 'quin.moving@example.test' ), 'Translator Track' );

$set_status( $quin, 'Pending graduation' );
run_sync();

$quin_id     = user_id_for( 'quin.moving@example.test' );
$quin_field  = WPCPM_Program::program_field( 'Pending graduation', $quin_id );
$quin_course = WPCPM_Program::course_status( 'Pending graduation', $quin_id );

// The hours read the way the cards read them: against the course, or the status when there is none.
ck( 'and once pending they show Pending graduation alone: no course, no link, no 150-hour target',
	array( $course_of( 'quin.moving@example.test' ), $quin_course, $quin_field['value'], $quin_field['url'], isset( $quin_field['html'] ), WPCPM_Program::hours_text( '12', '' !== $quin_course ? $quin_course : 'Pending graduation' ) ),
	array( 'Translator Track', '', 'Pending graduation', '', false, '12 h' ) );

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = $settings_before;

echo "\n=== Seeded once from the Feedback row ===\n";

// Students who were already pending before the site remembered anything: their last row says Pending
// graduation and no key was ever written. Their Feedback row's Course names the track the row was
// made for, so it seeds the key once, by the address the surveys match on.
$seeded = array(
	'gil.pending@example.test' => 'In Sensei 50h',
	'hal.pending@example.test' => 'Developer Track',
	'ivy.pending@example.test' => 'Translator Track',
	'jon.pending@example.test' => null,
	'kim.pending@example.test' => '',
	'lou.pending@example.test' => 'In Sensei',
);

foreach ( array_keys( $seeded ) as $email ) {
	$name = ucfirst( strtok( $email, '.' ) ) . ' Pending';
	student_row( $name, $email, 'Pending graduation', $dee, '2026-03-02' );
	report_row( $name, $email, 'Pending graduation', $dee );
}

// Gil's row was typed in capitals, which the surveys' case-insensitive match finds. Jon has no
// Feedback row at all; Kim has one with no Course. Ivy's names a course this site runs no track for.
// Lou has two rows, one filed under another school, and the one filed under Dee is theirs.
$GLOBALS['airtable'][ $feedback_table ] = array(
	array( 'id' => 'recFEED0000000001', 'fields' => array( 'Email' => 'GIL.PENDING@example.test', 'Course' => 'In Sensei 50h' ) ),
	array( 'id' => 'recFEED0000000002', 'fields' => array( 'Email' => 'hal.pending@example.test', 'Course' => 'Developer Track', 'Institution' => array( $dee ) ) ),
	array( 'id' => 'recFEED0000000003', 'fields' => array( 'Email' => 'ivy.pending@example.test', 'Course' => 'Translator Track' ) ),
	array( 'id' => 'recFEED0000000004', 'fields' => array( 'Email' => 'kim.pending@example.test' ) ),
	array( 'id' => 'recFEED0000000005', 'fields' => array( 'Email' => 'lou.pending@example.test', 'Course' => 'Developer Track', 'Institution' => array( $eee ) ) ),
	array( 'id' => 'recFEED0000000006', 'fields' => array( 'Email' => 'lou.pending@example.test', 'Course' => 'In Sensei', 'Institution' => array( $dee ) ) ),
	// Somebody nobody asked about, who must not be read into anyone's key.
	array( 'id' => 'recFEED0000000007', 'fields' => array( 'Email' => 'pat.dev@example.test', 'Course' => 'In Sensei' ) ),
);

run_sync();

$reads = $feedback_reads();

ck( 'a pending student with a Feedback Course is seeded from it, matched whatever the case', $course_of( 'gil.pending@example.test' ), 'In Sensei 50h' );
ck( 'the Developer Track maps to the Developer Track', $course_of( 'hal.pending@example.test' ), 'Developer Track' );
ck( 'the row filed under the student\'s own school is the one read, as the surveys choose it', $course_of( 'lou.pending@example.test' ), 'In Sensei' );
ck( 'a Course no track on this site holds is kept as the row has it, and is not asked again', $course_of( 'ivy.pending@example.test' ), 'Translator Track' );
ck( 'and names no course while no track holds it', WPCPM_Program::course_status( 'Pending graduation', user_id_for( 'ivy.pending@example.test' ) ), '' );

// The day a track with that status is published, the seeded course is named, with nobody asked again.
add_filter( 'wpcpm_program_labels', static function ( $labels ) { $labels['Translator Track'] = 'Translator Track'; return $labels; }, 99 );
add_filter( 'wpcpm_program_courses', static function ( $courses ) { $courses['Translator Track'] = 'https://learn.example.test/course/translator/'; return $courses; }, 99 );

$ivy_field = WPCPM_Program::program_field( 'Pending graduation', user_id_for( 'ivy.pending@example.test' ) );

ck( 'a Translator Track seed names the course once a Translator track is added',
	array( WPCPM_Program::course_status( 'Pending graduation', user_id_for( 'ivy.pending@example.test' ) ), $ivy_field['url'], $ivy_field['html'] ?? null ),
	array( 'Translator Track', 'https://learn.example.test/course/translator/', '<a href="https://learn.example.test/course/translator/" target="_blank" rel="noopener noreferrer">Translator Track</a> <span class="wpcpm-badge wpcpm-badge--pending">Pending graduation</span>' ) );

unset( $GLOBALS['wpcpm_stub_filters']['wpcpm_program_labels'][99], $GLOBALS['wpcpm_stub_filters']['wpcpm_program_courses'][99] );
ck( 'a Feedback row with no Course seeds nothing, and is not asked again', $course_of( 'kim.pending@example.test' ), '' );
ck( 'an address with no Feedback row seeds nothing, and is not asked again', $course_of( 'jon.pending@example.test' ), '' );
ck( 'a student whose course is known is not overwritten by their Feedback row', $course_of( 'pat.dev@example.test' ), 'Designer Track' );
ck( 'the six addresses are read in one request', count( $reads ), 1 );
ck( 'asking only for the address, the school and the Course', isset( $reads[0] ) ? $reads[0]['fields'] : null, array( 'Email', 'Institution', 'Course' ) );

$errors = get_option( WPCPM_Students_Sync::OPT_ERROR, '' );
ck( 'and the run finished with no error', array( isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ), $errors ), array( false, '' ) );

run_sync();

ck( 'once every pending student has been seeded, the next run reads nothing from the Feedback table', count( $feedback_reads() ), 0 );

// A refused read is the run's to forget, not to stop on: the course is a convenience, and a sync that
// stopped on it would leave every card and the roster unwritten. The key stays unwritten, so the next
// run asks again.
student_row( 'Mo Pending', 'mo.pending@example.test', 'Pending graduation', $dee, '2026-03-02' );
report_row( 'Mo Pending', 'mo.pending@example.test', 'Pending graduation', $dee );
$GLOBALS['airtable'][ $feedback_table ][] = array( 'id' => 'recFEED0000000008', 'fields' => array( 'Email' => 'mo.pending@example.test', 'Course' => 'Designer Track' ) );
$GLOBALS['fetch_error'][ $feedback_table ] = new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 403): INVALID_PERMISSIONS', array( 'status' => 403 ) );

run_sync();

ck( 'a refused Feedback read leaves the key unwritten', $course_of( 'mo.pending@example.test' ), '(absent)' );
ck( 'and the run still finishes, with nothing stopped on it',
	array( isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ), get_option( WPCPM_Students_Sync::OPT_ERROR, '' ) ),
	array( false, '' ) );
ck( 'and the run report says the course could not be read',
	false !== strpos( implode( "\n", (array) ( get_option( WPCPM_Students_Sync::OPT_REPORT )['notices'] ?? array() ) ), 'INVALID_PERMISSIONS' ), true );

unset( $GLOBALS['fetch_error'][ $feedback_table ] );
run_sync();

ck( 'and the next run seeds it', $course_of( 'mo.pending@example.test' ), 'Designer Track' );

// A report row with no address, on an account the sync already follows by record ID: the account's
// own address is the one asked, as the surveys ask it.
$sam_record            = report_row( 'Sam Pending', '', 'Pending graduation', $dee );
$GLOBALS['users'][801] = array( 'login' => 'sampending', 'email' => 'sam.pending@example.test', 'name' => 'Sam Pending', 'roles' => array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['umeta'][801] = array( WPCPM_Students_Sync::META_RECORD_ID => $sam_record );

// A student whose surveys already trust one of two rows: the stamp the surveys keep, resolved for
// the school the student is placed at, is the row read, though the other is filed under that school.
student_row( 'Rae Pending', 'rae.pending@example.test', 'Pending graduation', $dee, '2026-03-02' );
report_row( 'Rae Pending', 'rae.pending@example.test', 'Pending graduation', $dee );
$GLOBALS['users'][802] = array( 'login' => 'raepending', 'email' => 'rae.pending@example.test', 'name' => 'Rae Pending', 'roles' => array( 'subscriber' ) );
$GLOBALS['umeta'][802] = array( WPCPM_Student_Feedback::META_RECORD => 'recFEEDRAE0000002', WPCPM_Student_Feedback::META_RECORD_PLACEMENT => $dee );

$GLOBALS['airtable'][ $feedback_table ][] = array( 'id' => 'recFEEDSAM0000001', 'fields' => array( 'Email' => 'sam.pending@example.test', 'Course' => 'In Sensei 50h' ) );
$GLOBALS['airtable'][ $feedback_table ][] = array( 'id' => 'recFEEDRAE0000001', 'fields' => array( 'Email' => 'rae.pending@example.test', 'Course' => 'In Sensei', 'Institution' => array( $dee ) ) );
$GLOBALS['airtable'][ $feedback_table ][] = array( 'id' => 'recFEEDRAE0000002', 'fields' => array( 'Email' => 'rae.pending@example.test', 'Course' => 'Developer Track' ) );

run_sync();

ck( 'a report row with no address is seeded through the account\'s own address', $course_of( 'sam.pending@example.test' ), 'In Sensei 50h' );
ck( 'the row the surveys\' stamp trusts is the one read', $course_of( 'rae.pending@example.test' ), 'Developer Track' );

// A stamp resolved for another placement is not trusted, as the surveys do not trust it: the row
// filed under the student's own school is read again.
$GLOBALS['umeta'][802][ WPCPM_Student_Feedback::META_RECORD_PLACEMENT ] = $eee;
unset( $GLOBALS['umeta'][802][ WPCPM_Students_Sync::META_COURSE ] );
run_sync();

ck( 'a stamp made for another school is not, and the school\'s own row is read instead', $course_of( 'rae.pending@example.test' ), 'In Sensei' );

// Many at once go in batches, a few requests a run, never one per student.
for ( $i = 1; $i <= 45; $i++ ) {
	$email = "batch-pending-$i@example.test";
	student_row( "Batch Pending $i", $email, 'Pending graduation', $dee, '2026-03-02' );
	report_row( "Batch Pending $i", $email, 'Pending graduation', $dee );
	$GLOBALS['airtable'][ $feedback_table ][] = array( 'id' => next_record( 'recF' ), 'fields' => array( 'Email' => $email, 'Course' => 'In Sensei' ) );
}

run_sync();

ck( 'forty-five students waiting for a seed are read in three requests', count( $feedback_reads() ), 3 );
ck( 'and all of them are seeded', count( array_filter( range( 1, 45 ), static function ( $i ) use ( $course_of ) { return 'In Sensei' === $course_of( "batch-pending-$i@example.test" ); } ) ), 45 );

// A student handed to the read with no address finds no row, even when the base answers a row
// whose Email is empty, as a formula over the asked addresses never would, and reading them warns
// of nothing.
$unfiltered    = new class() extends WPCPM_Airtable {
	public function fetch_all( $table, array $args = array() ) {
		return array(
			array( 'id' => 'recFEEDBLANK00001', 'fields' => array( 'Email' => '', 'Course' => 'Developer Track' ) ),
			array( 'id' => 'recFEEDGIL0000002', 'fields' => array( 'Email' => 'gil.pending@example.test', 'Course' => 'In Sensei 50h' ) ),
		);
	}
};
$seed_warnings = array();

set_error_handler(
	static function ( $number, $message ) use ( &$seed_warnings ) {
		$seed_warnings[] = $message;

		return true;
	}
);

$addressless = WPCPM_Student_Feedback::courses(
	array(
		'none' => array( 'institution' => '', 'record' => '' ),
		'gil'  => array( 'email' => 'gil.pending@example.test', 'institution' => '', 'record' => '' ),
	),
	$unfiltered,
	$feedback_table
);

restore_error_handler();

ck( 'a student with no address is read as having no row, and nothing warns',
	array( $addressless, $seed_warnings ),
	array( array( 'none' => '', 'gil' => 'In Sensei 50h' ), array() ) );

echo "\n=== The mentors sync's revoke, where an ID query is answered with rows ===\n";

// The mentors sync asks for every account linked to a Mentors record by ID, the shape this suite's
// SURFACES-3 check answers with rows, and read each row as an ID: core reads a row object's meta as
// nothing, so every linked account would be skipped and no mentor who left would be marked inactive
// or lose the role. Two accounts on their own: Gil left the Mentors table, Hana is still on it.
$kept_users               = $GLOBALS['users'];
$kept_umeta               = $GLOBALS['umeta'];
$GLOBALS['users']         = array(
	960 => array( 'login' => 'gil', 'email' => 'gil@example.test', 'name' => 'Gil Gone', 'roles' => array( WPCPM_Roles::ROLE_MENTOR ) ),
	961 => array( 'login' => 'hana', 'email' => 'hana@example.test', 'name' => 'Hana Here', 'roles' => array( WPCPM_Roles::ROLE_MENTOR ) ),
);
$GLOBALS['umeta']         = array(
	960 => array(
		WPCPM_Mentors_Sync::META_RECORD_ID => 'recMENTORGONEXXXX',
		WPCPM_Mentors_Sync::META_ACTIVE    => 1,
		WPCPM_Mentors_Sync::META_MENTEES   => array( array( 'name' => 'A Student' ) ),
	),
	961 => array(
		WPCPM_Mentors_Sync::META_RECORD_ID => 'recMENTORHEREXXXX',
		WPCPM_Mentors_Sync::META_ACTIVE    => 1,
	),
);
$GLOBALS['users_as_rows'] = true;
$mentor_warnings          = array();

set_error_handler(
	function ( $number, $message ) use ( &$mentor_warnings ) {
		$mentor_warnings[] = $message;

		return true;
	}
);

$mentors_revoke = Closure::bind(
	static function ( array $state, array $settings ) {
		self::phase_revoke( $state, $settings );

		return $state;
	},
	null,
	'WPCPM_Mentors_Sync'
);
$after_revoke   = $mentors_revoke(
	array(
		'mentors' => array( 'recMENTORHEREXXXX' => array() ),
		'stats'   => array( 'revoked' => 0 ),
	),
	array( 'on_inactive' => 'revoke' )
);

restore_error_handler();
$GLOBALS['users_as_rows'] = false;

ck( 'rows handed back for an ID query are read as the accounts they are: Gil, gone from the table, is marked inactive and loses the student list and the role, Hana keeps the role, and nothing warns',
	array(
		$after_revoke['stats']['revoked'],
		(int) get_user_meta( 960, WPCPM_Mentors_Sync::META_ACTIVE, true ),
		metadata_exists( 'user', 960, WPCPM_Mentors_Sync::META_MENTEES ),
		$GLOBALS['users'][960]['roles'],
		(int) get_user_meta( 961, WPCPM_Mentors_Sync::META_ACTIVE, true ),
		$GLOBALS['users'][961]['roles'],
		$mentor_warnings,
	),
	array( 1, 0, false, array( 'subscriber' ), 1, array( WPCPM_Roles::ROLE_MENTOR ), array() ) );

$GLOBALS['users'] = $kept_users;
$GLOBALS['umeta'] = $kept_umeta;

echo "\n=== The count check before the Student role is taken (LOG-01, 1.123.58) ===\n";

// The provision step's last slice takes the Student role from every linked account the run did not
// read. A run that read none, or under half as many current students as there are accounts linked to
// a record and marked active, stops before it: every account is kept, the state waits at the step,
// and the Students screen's Sync tab offers Run anyway. Past students are read but are not current,
// so they are not counted.
$kept_site = array( $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] );

/** `$count` accounts holding the Student role, each linked to its record and marked active. */
function guard_students( $count ) {
	$GLOBALS['users']   = array();
	$GLOBALS['umeta']   = array();
	$GLOBALS['cron']    = array();
	$GLOBALS['user_counts'] = array();
	unset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ], $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_ERROR ], $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LOCK ] );

	for ( $n = 1; $n <= $count; $n++ ) {
		$GLOBALS['users'][ 5000 + $n ] = array( 'login' => 'student-' . $n, 'email' => 'student-' . $n . '@example.test', 'name' => 'Student ' . $n, 'roles' => array( WPCPM_Roles::ROLE_STUDENT ) );
		$GLOBALS['umeta'][ 5000 + $n ] = array(
			WPCPM_Students_Sync::META_RECORD_ID => sprintf( 'recSTUDENT%04d', $n ),
			WPCPM_Students_Sync::META_ACTIVE    => 1,
		);
	}
}

/** How many accounts still hold the Student role. */
function holding_student_role() {
	return count( array_filter( $GLOBALS['users'], static function ( $user ) { return in_array( WPCPM_Roles::ROLE_STUDENT, $user['roles'], true ); } ) );
}

/**
 * The state of a run at the provision step's last slice, having read the first `$current` linked
 * students as current and the `$past` after them as past.
 */
function provision_end( $current, $past = 0 ) {
	$students = array();

	for ( $n = 1; $n <= $current + $past; $n++ ) {
		$students[] = array(
			'record_id' => sprintf( 'recSTUDENT%04d', $n ),
			'is_past'   => $n > $current,
			'email_key' => 'student-' . $n . '@example.test',
		);
	}

	return array(
		'phase'    => 'provision',
		'offset'   => null,
		'cursor'   => count( $students ),
		'started'  => time(),
		'touched'  => time(),
		'steps'    => array(),
		'students' => $students,
		'stats'    => WPCPM_Students_Sync::empty_stats(),
		'notices'  => array(),
	);
}

$provision_step = new ReflectionMethod( 'WPCPM_Students_Sync', 'phase_provision' );
if ( PHP_VERSION_ID < 80100 ) {
	$provision_step->setAccessible( true );
}
$student_sentence = WPCPM_Sync_Guard::sentence( 'students', 0, 140 );

guard_students( 140 );
update_option( WPCPM_Students_Sync::OPT_STATE, provision_end( 0 ) );
WPCPM_Students_Sync::run_tick( 60 );
$stopped = get_option( WPCPM_Students_Sync::OPT_STATE );
ck( 'a run that read nothing while 140 students are linked takes nobody\'s role, keeps its state and stops with both counts',
	array( holding_student_role(), get_option( WPCPM_Students_Sync::OPT_ERROR ), $stopped['guard'] ?? null, $stopped['phase'] ?? '', $stopped['stats']['revoked'] ?? -1 ),
	array( 140, $student_sentence, array( 'read' => 0, 'linked' => 140 ), 'provision', 0 ) );
ck( 'the stop is never retried: no tick is booked for it', wp_next_scheduled( WPCPM_Students_Sync::CRON_TICK ), false );
ck( 'the count is one query of the accounts holding a record and the active flag, asking for the total alone',
	array( count( $GLOBALS['user_counts'] ), $GLOBALS['user_counts'][0]['fields'], $GLOBALS['user_counts'][0]['number'], $GLOBALS['user_counts'][0]['count_total'], array_column( array_filter( $GLOBALS['user_counts'][0]['meta_query'], 'is_array' ), 'key' ) ),
	array( 1, 'ID', 1, true, array( WPCPM_Students_Sync::META_RECORD_ID, WPCPM_Students_Sync::META_ACTIVE ) ) );

$before = get_option( WPCPM_Students_Sync::OPT_STATE );
WPCPM_Students_Sync::run_tick( 60 );
ck( 'a stopped run does not run: is_running() is false, is_stopped() true, and run_tick() does nothing',
	array( WPCPM_Students_Sync::is_running(), WPCPM_Students_Sync::is_stopped(), get_option( WPCPM_Students_Sync::OPT_STATE ) === $before, holding_student_role() ),
	array( false, true, true, 140 ) );

$progress = WPCPM_Students_Sync::progress();
ck( 'progress() reports the stop with both counts and its sentence',
	array( $progress['stopped'], $progress['running'], $progress['guard'], $progress['stalled'] ),
	array( true, false, array( 'read' => 0, 'linked' => 140, 'sentence' => $student_sentence ), false ) );

WPCPM_Students_Sync::cron_auto();
ck( 'the recurring start leaves a stopped run alone', get_option( WPCPM_Students_Sync::OPT_STATE ) === $before, true );

$accepted = WPCPM_Students_Sync::accept();
$state    = get_option( WPCPM_Students_Sync::OPT_STATE );
ck( 'accept() lets the stopped run go on, for that run, and the next start is without it',
	array( $accepted, ! empty( $state['accepted'] ), array_key_exists( 'guard', $state ), WPCPM_Students_Sync::is_running(), get_option( WPCPM_Students_Sync::OPT_ERROR ), false !== wp_next_scheduled( WPCPM_Students_Sync::CRON_TICK ) ),
	array( true, true, false, true, false, true ) );
WPCPM_Students_Sync::run_tick( 60 );
ck( 'and the accepted run takes the role of every linked account it did not read, and finishes', array( holding_student_role(), isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ) ), array( 0, false ) );
WPCPM_Students_Sync::start();
ck( 'a later start writes a state with no acceptance in it', array_key_exists( 'accepted', get_option( WPCPM_Students_Sync::OPT_STATE ) ), false );
WPCPM_Students_Sync::cancel();
WPCPM_Students_Sync::start( false, true );
ck( 'and a start asked to accept writes one with it', ! empty( get_option( WPCPM_Students_Sync::OPT_STATE )['accepted'] ), true );
ck( 'accept() on a run the guard did not stop does nothing, and says so', WPCPM_Students_Sync::accept(), false );
WPCPM_Students_Sync::cancel();

guard_students( 140 );
$state  = provision_end( 70 );
$result = $provision_step->invokeArgs( null, array( &$state, WPCPM_Settings::get(), null ) );
ck( 'the provision step\'s end of a run that read exactly half of the linked students takes the role of the ones it did not read',
	array( $result, $state['stats']['revoked'], holding_student_role(), array_key_exists( 'guard', $state ), $state['phase'] ),
	array( true, 70, 70, false, 'done' ) );

guard_students( 140 );
$state  = provision_end( 69 );
$result = $provision_step->invokeArgs( null, array( &$state, WPCPM_Settings::get(), null ) );
ck( 'one under half stops: no role is taken, and the state holds both counts',
	array( WPCPM_Sync_Guard::is_stop( $result ), holding_student_role(), $state['guard'] ?? null, $state['phase'] ),
	array( true, 140, array( 'read' => 69, 'linked' => 140 ), 'provision' ) );

guard_students( 140 );
$state  = provision_end( 60, 20 );
$result = $provision_step->invokeArgs( null, array( &$state, WPCPM_Settings::get(), null ) );
ck( 'a past student read is not a current one: 60 current and 20 past of 140 linked stop the run',
	array( WPCPM_Sync_Guard::is_stop( $result ), $state['guard'] ?? null ),
	array( true, array( 'read' => 60, 'linked' => 140 ) ) );

$delay = new ReflectionMethod( 'WPCPM_Students_Sync', 'retry_delay' );
ck( 'retry_delay() answers 0 for the guard\'s two codes, and is public for the other syncs to ask',
	array( $delay->isPublic(), WPCPM_Students_Sync::retry_delay( WPCPM_Sync_Guard::check( 'students', 0, 9 ) ), WPCPM_Students_Sync::retry_delay( WPCPM_Sync_Guard::check( 'students', 1, 9 ) ), WPCPM_Students_Sync::retry_delay( new WP_Error( 'wpcpm_airtable_error', 'x', array( 'status' => 503 ) ) ) ),
	array( true, 0, 0, WPCPM_Students_Sync::RETRY_DELAY ) );
ck( 'and 0 for the setting errors no wait puts right: a read past the page cap, a read with no names, no Countries table set, and a site\'s list of institutions that reads as empty',
	array_map( static function ( $code ) { return WPCPM_Students_Sync::retry_delay( new WP_Error( $code, 'x' ) ); }, array( 'wpcpm_airtable_capped', 'wpcpm_institutions_no_fields', 'wpcpm_countries_no_table', 'wpcpm_institutions_empty_index' ) ),
	array( 0, 0, 0, 0 ) );

guard_students( 140 );
update_option( WPCPM_Students_Sync::OPT_STATE, provision_end( 0 ) );
WPCPM_Students_Sync::run_tick( 60 );
WPCPM_Students_Sync::cancel();
ck( 'Cancel on a stopped run ends it with its last error, so no stop\'s sentence is left asking for Run anyway',
	array( isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ), get_option( WPCPM_Students_Sync::OPT_ERROR ) ),
	array( false, false ) );

list( $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $kept_site;

echo "\n=== One run at a time, on the atomic lock (LOG-05, LOG-07, 1.123.58) ===\n";

// Sync now pressed during a run used to wipe the run and start again from the first page, and two
// ticks could both take the lock a moment apart. `start()` now refuses a run that is going and has
// not stalled (idle past LOCK_TIMEOUT, the rule the recurring start uses), unless asked to restart;
// the tick lock is the atomic one, held by its token, and a long read holds it longer after each page.
$kept_site = array( $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] );

/** A run part of the way through its Students-table pass, last moved on `$ago` seconds ago. */
function going_state( $ago ) {
	return array(
		'phase'    => 'tutors',
		'offset'   => 'page-next',
		'cursor'   => 0,
		'started'  => time() - $ago - 60,
		'touched'  => time() - $ago,
		'steps'    => array( 'reports' => 3 ),
		'students' => array(),
		'rows'     => array(),
		'stats'    => WPCPM_Students_Sync::empty_stats(),
		'notices'  => array(),
		'marker'   => 'the run going',
	);
}

/** The tick lock's three private steps, as a tick takes them. */
function students_lock( $method ) {
	$m = new ReflectionMethod( 'WPCPM_Students_Sync', $method );
	if ( PHP_VERSION_ID < 80100 ) {
		$m->setAccessible( true );
	}

	return $m->invoke( null );
}

$GLOBALS['cron'] = array();
unset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_ERROR ] );
update_option( WPCPM_Students_Sync::OPT_STATE, going_state( 10 ) );
$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LOCK ] = (string) ( time() + 100 );
$lock_before                                     = $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LOCK ];
$refused                                         = WPCPM_Students_Sync::start();
ck( 'start() refuses while a run is going and has not stalled, and leaves the state and the lock as they were',
	array( is_wp_error( $refused ) ? $refused->get_error_code() : $refused, get_option( WPCPM_Students_Sync::OPT_STATE ) === going_state( 10 ), $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LOCK ] ?? null, get_option( WPCPM_Students_Sync::OPT_ERROR ) ),
	array( 'wpcpm_sync_running', true, $lock_before, false ) );

update_option( WPCPM_Students_Sync::OPT_STATE, going_state( 200 ) );
$started = WPCPM_Students_Sync::start();
$fresh   = get_option( WPCPM_Students_Sync::OPT_STATE );
ck( 'a stalled run may be started again', array( $started, $fresh['phase'], array_key_exists( 'marker', $fresh ) ), array( true, 'reports', false ) );

update_option( WPCPM_Students_Sync::OPT_STATE, going_state( 10 ) );
$restarted = WPCPM_Students_Sync::start( false, false, true );
$fresh     = get_option( WPCPM_Students_Sync::OPT_STATE );
ck( 'start() with restart starts again from the beginning, and lets the lock go with the run it replaced',
	array( $restarted, $fresh['phase'], array_key_exists( 'marker', $fresh ), isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LOCK ] ) ),
	array( true, 'reports', false, false ) );
WPCPM_Students_Sync::cancel();

$GLOBALS['wpdb'] = new WPCPM_Test_Options_Wpdb();
$first           = students_lock( 'acquire_lock' );
$second          = students_lock( 'acquire_lock' );
ck( 'two ticks taking the lock at once: one gets it', array( $first, $second, count( preg_grep( '/^INSERT IGNORE INTO wp_options .*wpcpm_students_lock/', $GLOBALS['wpdb']->statements ) ) ), array( true, false, 2 ) );
students_lock( 'release_lock' );
ck( 'and the one that got it lets it go', isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LOCK ] ), false );

students_lock( 'acquire_lock' );
// The lock ran out under this tick, and a second tick took it over.
// One reading of the clock for both sides: two readings can fall on either side of a second and fail the check.
$successor_until                                  = time() + 500;
$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LOCK ] = (string) $successor_until;
students_lock( 'release_lock' );
ck( 'a tick whose lock was taken over does not let go of its successor\'s', WPCPM_Lock::until( WPCPM_Students_Sync::OPT_LOCK ), $successor_until );
unset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LOCK ] );

$tutors_step                                = new ReflectionMethod( 'WPCPM_Students_Sync', 'phase_tutors' );
if ( PHP_VERSION_ID < 80100 ) {
	$tutors_step->setAccessible( true );
}
$students_table                             = WPCPM_Settings::get()['students_table'];
$GLOBALS['pages_left'][ $students_table ] = 3;
$state                                      = going_state( 0 );
$state['offset']                            = null;
students_lock( 'acquire_lock' );
$untils = array( WPCPM_Lock::until( WPCPM_Students_Sync::OPT_LOCK ) );
for ( $page = 1; $page <= 3; $page++ ) {
	$tutors_step->invokeArgs( null, array( &$state, new WPCPM_Airtable(), WPCPM_Settings::get() ) );
	$untils[] = WPCPM_Lock::until( WPCPM_Students_Sync::OPT_LOCK );
}
ck( 'a long read refreshes its lock after every page',
	array( $untils[1] > $untils[0], $untils[2] > $untils[1], $untils[3] > $untils[2], $state['phase'] ),
	array( true, true, true, 'provision' ) );
students_lock( 'release_lock' );

// The lock taken over in the middle of the read: the next page ends the tick at once, as a tick
// that lost its lock, and nothing of what it read is stored.
$GLOBALS['pages_left'][ $students_table ] = 3;
update_option( WPCPM_Students_Sync::OPT_STATE, array_merge( going_state( 0 ), array( 'offset' => null ) ) );
$GLOBALS['after_read'][ $students_table ] = static function () {
	$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LOCK ] = (string) ( time() + 900 );
};
$before_lost = get_option( WPCPM_Students_Sync::OPT_STATE );
WPCPM_Students_Sync::run_tick( 60 );
ck( 'a tick that lost its lock under a long read stops at once: no further page, no state written, the successor\'s lock left',
	array( get_option( WPCPM_Students_Sync::OPT_STATE ) === $before_lost, $GLOBALS['pages_left'][ $students_table ], WPCPM_Lock::until( WPCPM_Students_Sync::OPT_LOCK ) ),
	array( true, 2, time() + 900 ) );
unset( $GLOBALS['pages_left'], $GLOBALS['after_read'] );

// A restart while a tick works a phase that reads no pages: the restart lets the lock go, and the old
// tick finds it gone when it next holds it, before its next state write, and stops.
$skipped = array();
for ( $n = 0; $n < 30; $n++ ) {
	$skipped[] = array( 'record_id' => '', 'email_key' => '', 'is_past' => false );
}
$restarted_run = array_merge( going_state( 0 ), array( 'phase' => 'reports', 'marker' => 'the restarted run' ) );
update_option( WPCPM_Students_Sync::OPT_STATE, array_merge( going_state( 0 ), array( 'phase' => 'provision', 'offset' => null, 'students' => $skipped ) ) );
unset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LOCK ] );
$GLOBALS['states']                                     = array();
$GLOBALS['after_write'][ WPCPM_Students_Sync::OPT_STATE ] = static function () use ( $restarted_run ) {
	$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] = $restarted_run;
	$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LOCK ]  = (string) ( time() + 900 );
};
WPCPM_Students_Sync::run_tick( 60 );
ck( 'a tick whose lock was taken over in a non-paging phase stops before its next state write',
	array( count( $GLOBALS['states'] ), $GLOBALS['states'][0]['cursor'] ?? null, get_option( WPCPM_Students_Sync::OPT_STATE ) === $restarted_run, WPCPM_Lock::until( WPCPM_Students_Sync::OPT_LOCK ) ),
	array( 1, 15, true, time() + 900 ) );
unset( $GLOBALS['after_write'] );

echo "\n=== A run that crosses the deploy (final review, Minor 4) ===\n";

// A run started under 1.123.59 holds student rows read before the report-edited column was asked
// for, with no `report_edited` key; the provision step finishing it under 1.123.60 must read them
// without a warning. The rows are the first provision step's of the reference run above.
list( $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $kept_site;
$crossing           = $mid;
$crossing['cursor'] = 0;
$crossing_edited    = 0;
foreach ( $crossing['students'] as $n => $crossing_row ) {
	$crossing_edited += isset( $crossing_row['report_edited'] ) && '' !== (string) $crossing_row['report_edited'] ? 1 : 0;
	unset( $crossing['students'][ $n ]['report_edited'] );
}
$crossing_warnings = array();
set_error_handler(
	static function ( $number, $message ) use ( &$crossing_warnings ) {
		$crossing_warnings[] = $message;

		return true;
	}
);
$crossing_result = $provision_step->invokeArgs( null, array( &$crossing, WPCPM_Settings::get(), null ) );
restore_error_handler();
ck( 'report_edited_absent_no_warning: rows with no report-edited key are provisioned without a warning about it',
	array( $crossing_edited > 0, true === $crossing_result, $crossing['cursor'] > 0, array_values( preg_grep( '/report_edited/', $crossing_warnings ) ) ),
	array( true, true, true, array() ) );

list( $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $kept_site;

echo "\n=== A graduate keeps the Student role and the Student Report Card ===\n";

// Its own small base and its own accounts, so nothing above or below is disturbed. The default
// lists: past = Graduate, Dropped out; student_on_inactive = revoke.
$kept_for_graduates = array( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] );
$GLOBALS['airtable'] = array( $students_table => array(), $reports_table => array() );
$GLOBALS['users']    = array();
$GLOBALS['umeta']    = array();
$GLOBALS['mail_log'] = array();

$grad_mk = static function ( $uid, $login, $roles, $record ) use ( $reference ) {
	$GLOBALS['users'][ $uid ] = array( 'login' => $login, 'email' => "$login@example.test", 'name' => $login, 'roles' => $roles );
	if ( '' !== $record ) {
		$GLOBALS['umeta'][ $uid ] = array( WPCPM_Students_Sync::META_RECORD_ID => $record, WPCPM_Students_Sync::META_ACTIVE => 1, WPCPM_Students_Sync::META_INSTITUTION => $reference );
	}
};
$grad_roles = static function ( $uid ) { return $GLOBALS['users'][ $uid ]['roles']; };

// Current students keep the count check satisfied.
for ( $i = 1; $i <= 3; $i++ ) {
	$rec = report_row( "Grad Current $i", "grad-current-$i@example.test", 'In Sensei', $reference );
	$grad_mk( 3000 + $i, "grad-current-$i", array( WPCPM_Roles::ROLE_STUDENT ), $rec );
}

$r_grad     = report_row( 'Grad Kept', 'grad-kept@example.test', 'Graduate', $reference );
$r_dropped  = report_row( 'Grad Dropped', 'grad-dropped@example.test', 'Dropped out', $reference );
$r_revoked  = report_row( 'Grad Revoked', 'grad-revoked@example.test', 'Graduate', $reference );
$r_admin    = report_row( 'Grad Admin', 'grad-admin@example.test', 'Graduate', $reference );
$r_completed = report_row( 'Grad Completed', 'grad-completed@example.test', 'Completed 50h', $reference );
$r_matched  = report_row( 'Grad Matched', 'grad-matched@example.test', 'Graduate', $reference );
$r_nocreate = report_row( 'Grad Nobody', 'grad-nobody@example.test', 'Graduate', $reference );

$grad_mk( 3101, 'grad-kept', array( WPCPM_Roles::ROLE_STUDENT ), $r_grad );
$grad_mk( 3102, 'grad-dropped', array( WPCPM_Roles::ROLE_STUDENT ), $r_dropped );
$grad_mk( 3103, 'grad-revoked', array( 'subscriber' ), $r_revoked );
$grad_mk( 3104, 'grad-admin', array( WPCPM_Roles::ROLE_ADMIN ), $r_admin );
$grad_mk( 3105, 'grad-completed', array( WPCPM_Roles::ROLE_STUDENT ), $r_completed );
$grad_mk( 3106, 'grad-matched', array( 'subscriber' ), '' );
// Linked to a record the run does not read at all.
$grad_mk( 3107, 'grad-unread', array( WPCPM_Roles::ROLE_STUDENT ), 'recUNREADXXXXXXXX' );

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['past_statuses'] = array( 'Graduate', 'Dropped out', 'Completed 50h' );

$mail_before = count( $GLOBALS['mail_log'] );
$run         = run_sync();
$grad_report = get_option( WPCPM_Students_Sync::OPT_REPORT );

ck( 'the graduates run finished', $run > 0 && ! isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ) && '' === get_option( WPCPM_Students_Sync::OPT_ERROR, '' ), true );
ck( 'a graduate holding the Student role keeps it', in_array( WPCPM_Roles::ROLE_STUDENT, $grad_roles( 3101 ), true ), true );
ck( 'and is inactive', $GLOBALS['umeta'][3101][ WPCPM_Students_Sync::META_ACTIVE ], 0 );
ck( 'a past status added in the settings that reads as completed is kept too: the test is the name', in_array( WPCPM_Roles::ROLE_STUDENT, $grad_roles( 3105 ), true ), true );
ck( 'a student at Dropped out loses the role and is left a Subscriber', $grad_roles( 3102 ), array( 'subscriber' ) );
// The rule is for new graduates only (the product owner, 13 November 2026): a graduate who had
// already lost the role is not given it back, whether linked already or found by address.
ck( 'a graduate who had already lost the role still holds only subscriber', $grad_roles( 3103 ), array( 'subscriber' ) );
ck( 'and was made inactive, as a past row is', $GLOBALS['umeta'][3103][ WPCPM_Students_Sync::META_ACTIVE ], 0 );
ck( 'a graduate found by address is stamped and kept inactive, and is not given the Student role', array(
	$GLOBALS['umeta'][3106][ WPCPM_Students_Sync::META_RECORD_ID ] ?? '',
	$GLOBALS['umeta'][3106][ WPCPM_Students_Sync::META_ACTIVE ] ?? null,
	$grad_roles( 3106 ),
), array( $r_matched, 0, array( 'subscriber' ) ) );
ck( 'the run sent no mail, and none of the graduates was emailed', count( $GLOBALS['mail_log'] ) - $mail_before, 0 );
ck( 'an Administrator linked to a graduate record keeps exactly its roles', $grad_roles( 3104 ), array( WPCPM_Roles::ROLE_ADMIN ) );
ck( 'an account linked to a record the run did not read loses the role', $grad_roles( 3107 ), array( 'subscriber' ) );
ck( 'and the institution stamp', array_key_exists( WPCPM_Students_Sync::META_INSTITUTION, $GLOBALS['umeta'][3107] ), false );
ck( 'a graduate with no account still gets none', get_user_by( 'email', 'grad-nobody@example.test' ), false );
// The count check's two numbers, reached as the suite reaches them above: linked_active() is public,
// and current_read() is private, so it is called through a bound closure over rows built as the run
// builds them (past rows carry is_graduate). The graduates hold the role and are in neither number.
$grad_rows = array();
foreach ( array( 'Graduate', 'Graduate', 'Completed 50h' ) as $st ) {
	$grad_rows[] = array( 'record_id' => 'recGRAD' . count( $grad_rows ), 'is_past' => true, 'is_graduate' => WPCPM_Program::is_graduation( $st ) );
}
foreach ( array( 1, 2, 3 ) as $n ) {
	$grad_rows[] = array( 'record_id' => 'recCUR' . $n, 'is_past' => false, 'is_graduate' => false );
}
$grad_current_read = Closure::bind( static function ( array $rows ) { return self::current_read( $rows ); }, null, 'WPCPM_Students_Sync' );
ck( 'the count check reads three current students: graduates holding the role are not among them', $grad_current_read( $grad_rows ), 3 );
ck( 'and counts three linked active accounts: the graduates are inactive though they hold the role',
	array( WPCPM_Students_Sync::linked_active(), in_array( WPCPM_Roles::ROLE_STUDENT, $grad_roles( 3101 ), true ), in_array( WPCPM_Roles::ROLE_STUDENT, $grad_roles( 3105 ), true ) ),
	array( 3, true, true ) );
ck( 'revoked counts the dropped-out student and the unread account only', $grad_report['stats']['revoked'], 2 );

foreach ( array( 'Graduate', 'Completed 50h', 'Finished', 'Passed', 'Graduated (no mentor)', 'Graduated - no longer active', 'Completed (no extension)', 'Nottingham cohort graduate', 'Note: passed' ) as $status ) {
	ck( "is_graduation() is true for $status", WPCPM_Program::is_graduation( $status ), true );
}
// A status that says the opposite of a graduation is not one, though it holds the word (final review,
// finding 4): a false match would keep the Student role for a student who did not graduate.
foreach ( array( 'Not completed', 'Incomplete', 'Did not pass', 'Didn\'t finish', "Didn\u{2019}t pass", 'Didnt finish', 'No pass', 'Never finished', 'Unfinished', 'Uncompleted', 'Ungraduated', 'Failed to complete', 'Non-graduate', 'Nongraduate', 'Non graduate', 'Withdrew before completion', 'Left without finishing', 'Dropped before passing', 'Quit, course not passed', 'Dropped out', 'Paused', '' ) as $status ) {
	ck( "is_graduation() is false for '$status'", WPCPM_Program::is_graduation( $status ), false );
}

// The lifecycle the rule is about: a current student holding the role in one run, at Graduate in the
// next, still holds it after the second run.
$r_life = report_row( 'Grad Lifecycle', 'grad-life@example.test', 'In Sensei', $reference );
$grad_mk( 3108, 'grad-life', array( WPCPM_Roles::ROLE_STUDENT ), $r_life );
run_sync();
$life_first = array( in_array( WPCPM_Roles::ROLE_STUDENT, $grad_roles( 3108 ), true ), (int) $GLOBALS['umeta'][3108][ WPCPM_Students_Sync::META_ACTIVE ] );
foreach ( $GLOBALS['airtable'][ $reports_table ] as $at => $record ) {
	if ( $r_life === $record['id'] ) {
		$GLOBALS['airtable'][ $reports_table ][ $at ]['fields'][ $fields['report_status'] ] = 'Graduate';
	}
}
$life_mail = count( $GLOBALS['mail_log'] );
run_sync();
ck( 'a current student holding the role who graduates before the next run still holds it after that run, inactive, with no mail',
	array( $life_first, in_array( WPCPM_Roles::ROLE_STUDENT, $grad_roles( 3108 ), true ), (int) $GLOBALS['umeta'][3108][ WPCPM_Students_Sync::META_ACTIVE ], count( $GLOBALS['mail_log'] ) - $life_mail ),
	array( array( true, 1 ), true, 0, 0 ) );

// A run that read its rows under the release before this one and reaches the role step after the
// deploy: its saved rows hold `is_past` and the status, and no `is_graduate`. A graduate must not
// lose the role to that one run (the outside review of 1.123.89, finding 1), since no run gives it back.
$GLOBALS['users'][3201] = array( 'login' => 'spanning-graduate', 'email' => 'spanning-graduate@example.test', 'name' => 'Spanning Graduate', 'roles' => array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['umeta'][3201] = array( WPCPM_Students_Sync::META_RECORD_ID => 'recSPANGRAD000001', WPCPM_Students_Sync::META_ACTIVE => 1 );
$GLOBALS['users'][3202] = array( 'login' => 'spanning-dropped', 'email' => 'spanning-dropped@example.test', 'name' => 'Spanning Dropped', 'roles' => array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['umeta'][3202] = array( WPCPM_Students_Sync::META_RECORD_ID => 'recSPANDROP000001', WPCPM_Students_Sync::META_ACTIVE => 1 );
$span_rows = array();
foreach ( $GLOBALS['umeta'] as $span_uid => $span_meta ) {
	// Every other linked account stays as the run found it: current, so the walk leaves it alone.
	if ( ! empty( $span_meta[ WPCPM_Students_Sync::META_RECORD_ID ] ) && ! in_array( $span_uid, array( 3201, 3202 ), true ) ) {
		$span_rows[] = array( 'record_id' => $span_meta[ WPCPM_Students_Sync::META_RECORD_ID ], 'is_past' => false, 'program' => 'In Sensei' );
	}
}
$span_rows[] = array( 'record_id' => 'recSPANGRAD000001', 'is_past' => true, 'program' => 'Graduate' );
$span_rows[] = array( 'record_id' => 'recSPANDROP000001', 'is_past' => true, 'program' => 'Dropped out' );
$span_state  = $revoke( array( 'students' => $span_rows, 'stats' => array( 'revoked' => 0 ) ), array( 'student_on_inactive' => 'revoke' ) );
ck( 'a run that spans the upgrade (rows with no is_graduate) still leaves a graduate the role, takes it from a dropped-out student, and marks both inactive',
	array( in_array( WPCPM_Roles::ROLE_STUDENT, $grad_roles( 3201 ), true ), in_array( WPCPM_Roles::ROLE_STUDENT, $grad_roles( 3202 ), true ), (int) $GLOBALS['umeta'][3201][ WPCPM_Students_Sync::META_ACTIVE ], (int) $GLOBALS['umeta'][3202][ WPCPM_Students_Sync::META_ACTIVE ], (int) $span_state['stats']['revoked'] ),
	array( true, false, 0, 0, 1 ) );

list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $kept_for_graduates;

echo "\n=== The moment a student is first seen pending (1.123.93) ===\n";

// The Administrator Dashboard's card of the students waiting to graduate reads, per account, when the sync first saw
// the Students table's status at Pending graduation. Its own small base and its own accounts, as above.
$kept_for_pending    = array( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] );
$GLOBALS['airtable'] = array( $students_table => array(), $reports_table => array(), $feedback_table => array() );
$GLOBALS['users']    = array();
$GLOBALS['umeta']    = array();
unset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_PENDING_FROM ] );

$pend_status = static function ( $table, $record, $status ) use ( $students_table, $fields ) {
	$cell = $table === $students_table ? $fields['student_status'] : $fields['report_status'];

	foreach ( $GLOBALS['airtable'][ $table ] as $i => $row ) {
		if ( $row['id'] === $record ) {
			$GLOBALS['airtable'][ $table ][ $i ]['fields'][ $cell ] = $status;
		}
	}
};
$pend_of     = static function ( $email ) {
	$id = user_id_for( $email );

	return ( $id && array_key_exists( WPCPM_Students_Sync::META_PENDING, $GLOBALS['umeta'][ $id ] ?? array() ) ) ? $GLOBALS['umeta'][ $id ][ WPCPM_Students_Sync::META_PENDING ] : '(absent)';
};
$pend_writes = static function () {
	return array_values(
		array_filter(
			(array) ( $GLOBALS['meta_writes'] ?? array() ),
			static function ( $write ) {
				return WPCPM_Students_Sync::META_PENDING === $write[2];
			}
		)
	);
};

// Already pending on both tables when the release lands; pending on the Students table alone (the roster's word wins);
// pending on the reports table alone (it does not); pending with no Students row at all; and one on a track.
$s_ana = student_row( 'Ana Already', 'ana.already@example.test', 'Pending graduation', $dee, '2026-03-02' );
$r_ana = report_row( 'Ana Already', 'ana.already@example.test', 'Pending graduation', $dee );
$s_cy  = student_row( 'Cy Roster', 'cy.roster@example.test', 'Pending graduation', $dee, '2026-03-02' );
$r_cy  = report_row( 'Cy Roster', 'cy.roster@example.test', 'In Sensei', $dee );
$s_di  = student_row( 'Di Reports', 'di.reports@example.test', 'In Sensei', $dee, '2026-03-02' );
$r_di  = report_row( 'Di Reports', 'di.reports@example.test', 'Pending graduation', $dee );
$r_eve = report_row( 'Eve Unrostered', 'eve.unrostered@example.test', 'Pending graduation', $dee );
$s_ben = student_row( 'Ben Current', 'ben.current@example.test', 'In Sensei', $dee, '2026-08-03' );
$r_ben = report_row( 'Ben Current', 'ben.current@example.test', 'In Sensei', $dee );
// Sixteen more on a track, so one slice of the provision step (fifteen) does not reach everybody.
for ( $i = 1; $i <= 16; $i++ ) {
	student_row( "Pending Filler $i", "pending-filler-$i@example.test", 'In Sensei', $dee, '2026-08-03' );
	report_row( "Pending Filler $i", "pending-filler-$i@example.test", 'In Sensei', $dee );
}

$t_before = time();
run_sync();
$t_after  = time();
$first    = $pend_of( 'ana.already@example.test' );
$from     = get_option( WPCPM_Students_Sync::OPT_PENDING_FROM, false );

ck( 'the first run after the release stamps a student already pending, marked as already pending, at the run\'s moment',
	array( is_array( $first ), $first['before'] ?? null, ( $first['at'] ?? 0 ) >= $t_before && ( $first['at'] ?? 0 ) <= $t_after ),
	array( true, true, true ) );
ck( 'and that run, once finished, records the moment the stamps began: later sights are first sights',
	array( is_int( $from ), $from, ( $first['at'] ?? 0 ) ),
	array( true, $first['at'] ?? -1, $from ) );
ck( 'the Students table\'s status is the one read: pending there and not on the reports row is stamped, the other way round is not',
	array( is_array( $pend_of( 'cy.roster@example.test' ) ), $pend_of( 'cy.roster@example.test' )['before'] ?? null, $pend_of( 'di.reports@example.test' ) ),
	array( true, true, '(absent)' ) );
ck( 'an account with no Students row this run is not stamped (its status was not read), nor one on a track',
	array( user_id_for( 'eve.unrostered@example.test' ) > 0, $pend_of( 'eve.unrostered@example.test' ), $pend_of( 'ben.current@example.test' ) ),
	array( true, '(absent)', '(absent)' ) );
ck( 'every stamp of one run carries the same moment, so the card can order them by end date and name after it',
	( $pend_of( 'cy.roster@example.test' )['at'] ?? -1 ), $first['at'] ?? -2 );

$GLOBALS['meta_writes'] = array();
$pend_status( $students_table, $s_ben, 'Pending graduation' );
run_sync();
$ben = $pend_of( 'ben.current@example.test' );
$students_reads = array_values( array_filter( $GLOBALS['fetches'], static function ( $f ) use ( $students_table ) { return $f['table'] === $students_table; } ) );
$tables_read    = array_values( array_unique( array_column( $GLOBALS['fetches'], 'table' ) ) );
sort( $tables_read );
$tables_known   = array( $students_table, $reports_table, $feedback_table );
sort( $tables_known );

ck( 'the next run keeps a stamp while the status stays pending, the mark and the moment as they were',
	$pend_of( 'ana.already@example.test' ), $first );
ck( 'and stamps a student it sees pending for the first time with that run\'s moment, not marked',
	array( is_array( $ben ), $ben['before'] ?? null, ( $ben['at'] ?? 0 ) >= $first['at'] ),
	array( true, false, true ) );
ck( 'a run writes the stamp only where it changes: one write, Ben\'s, and nothing for the students it kept',
	array_map( static function ( $write ) { return array( $write[0], $write[1] ); }, $pend_writes() ),
	array( array( 'update', user_id_for( 'ben.current@example.test' ) ) ) );
ck( 'and asks Airtable for nothing more: the Students table once, and no table beyond the ones it read before',
	array( count( $students_reads ), array_values( array_diff( $tables_read, $tables_known ) ) ),
	array( 1, array() ) );
ck( 'the moment the stamps began is not moved by a later run', get_option( WPCPM_Students_Sync::OPT_PENDING_FROM, false ), $from );

$pend_status( $students_table, $s_ana, 'Graduate' );
$pend_status( $reports_table, $r_ana, 'Graduate' );
run_sync();

ck( 'a status that is no longer pending clears the stamp', $pend_of( 'ana.already@example.test' ), '(absent)' );

$pend_status( $students_table, $s_ana, 'Pending graduation' );
$pend_status( $reports_table, $r_ana, 'Pending graduation' );
run_sync();
$again = $pend_of( 'ana.already@example.test' );

ck( 'a second pending spell is stamped again, as a first sight, from the run that saw it',
	array( is_array( $again ), $again['before'] ?? null, ( $again['at'] ?? 0 ) >= $ben['at'] ),
	array( true, false, true ) );

// A run that stops half way: the state the Students-table pass left for the provision step, one slice provisioned, and
// the run never finished. Ben is reached and is now on a track; Cy, also on a track by then, is not reached.
$mid_states = array_values( array_filter( $GLOBALS['states'], static function ( $s ) { return 'provision' === ( $s['phase'] ?? '' ) && 0 === (int) ( $s['cursor'] ?? -1 ); } ) );
$half       = $mid_states[0];
$cy_before  = $pend_of( 'cy.roster@example.test' );
$ben_key    = null;
$cy_key     = null;
foreach ( $half['students'] as $n => $row ) {
	if ( $r_ben === $row['record_id'] ) { $ben_key = $n; }
	if ( $r_cy === $row['record_id'] ) { $cy_key = $n; }
}
$ben_row = $half['students'][ $ben_key ];
$cy_row  = $half['students'][ $cy_key ];
unset( $half['students'][ $ben_key ], $half['students'][ $cy_key ] );
$half['students'] = array_merge( array( $ben_row ), array_values( $half['students'] ), array( $cy_row ) );
$half['rows'][ $s_ben ]['status'] = 'In Sensei';
$half['rows'][ $s_cy ]['status']  = 'In Sensei';
$half_result = $provision_step->invokeArgs( null, array( &$half, WPCPM_Settings::get(), null ) );

ck( 'a run that stops after one slice clears the stamp of a student it reached and read on a track',
	array( true === $half_result, $half['cursor'] < count( $half['students'] ), $pend_of( 'ben.current@example.test' ) ),
	array( true, true, '(absent)' ) );
ck( 'and a student it did not reach keeps the stamp they had', $pend_of( 'cy.roster@example.test' ), $cy_before );

// A run already in flight at the deploy: its first slices were provisioned by the release before, which stamped nobody.
// It finishes under this one and must not record that the stamps began, or the students of those slices would be
// stamped as first seen by the next run instead of as already pending.
unset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_PENDING_FROM ] );
$crossing_run           = $mid_states[0];
$crossing_run['cursor'] = 15;
update_option( WPCPM_Students_Sync::OPT_STATE, $crossing_run );
WPCPM_Students_Sync::run_tick( 60 );

ck( 'a run whose first slices ran before the release finishes without recording that the stamps began',
	array( isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ), get_option( WPCPM_Students_Sync::OPT_PENDING_FROM, false ) ),
	array( false, false ) );

$GLOBALS['meta_writes'] = array();
list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $kept_for_pending;

echo "\n=== A Pending graduation owed for a Form 3 finished on the site is tried again on each run (1.123.95) ===\n";

// A student who finished Feedback form 3 on the site while the records refused the status: the account says what is
// owed (`WPCPM_Student_Graduation::META_OWED`). At the end of each run every owing account is looked at: written when
// its rows are still on a track and still the student's, read live first; cleared when it can no longer be paid; kept
// with the no-row reason when it has no Students row.
$kept_for_owed       = array( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] );
$GLOBALS['airtable'] = array( $students_table => array(), $reports_table => array(), $feedback_table => array() );
$GLOBALS['users']    = array();
$GLOBALS['umeta']    = array();
$GLOBALS['writes']   = array();
$GLOBALS['live']     = array();
$GLOBALS['mail_log'] = array();

$s_fay = student_row( 'Fay Finished', 'fay.finished@example.test', 'In Sensei', $dee, '2026-03-02' );
report_row( 'Fay Finished', 'fay.finished@example.test', 'In Sensei', $dee );
$s_gus = student_row( 'Gus Graduated', 'gus.graduated@example.test', 'In Sensei', $dee, '2026-03-02' );
report_row( 'Gus Graduated', 'gus.graduated@example.test', 'In Sensei', $dee );
$s_hal = student_row( 'Hal Basesform', 'hal.basesform@example.test', 'In Sensei', $dee, '2026-03-02' );
report_row( 'Hal Basesform', 'hal.basesform@example.test', 'In Sensei', $dee );
report_row( 'Ivy Norow', 'ivy.norow@example.test', 'In Sensei', $dee );
$s_jon = student_row( 'Jon Liveread', 'jon.liveread@example.test', 'In Sensei', $dee, '2026-03-02' );
report_row( 'Jon Liveread', 'jon.liveread@example.test', 'In Sensei', $dee );
$s_kim = student_row( 'Kim Reportsdone', 'kim.reportsdone@example.test', 'In Sensei', $dee, '2026-03-02' );
$r_kim = report_row( 'Kim Reportsdone', 'kim.reportsdone@example.test', 'In Sensei', $dee );
$s_mia = student_row( 'Mia Moved', 'mia.moved@example.test', 'In Sensei', $dee, '2026-03-02' );
report_row( 'Mia Moved', 'mia.moved@example.test', 'In Sensei', $dee );
$s_ned = student_row( 'Ned Neighbour', 'ned.neighbour@example.test', 'In Sensei', $dee, '2026-03-02' );
report_row( 'Ned Neighbour', 'ned.neighbour@example.test', 'In Sensei', $dee );

run_sync();

$owe_on  = static function ( $id ) {
	// What the debt was made for (round 4): the account's reports record and the track it was on.
	$GLOBALS['umeta'][ $id ][ WPCPM_Student_Graduation::META_OWED ] = array( 'at' => 1790000000, 'by' => $id, 'as' => 'student', 'reason' => 'Refused.', 'tried' => 1790000000, 'report' => (string) ( $GLOBALS['umeta'][ $id ][ WPCPM_Students_Sync::META_RECORD_ID ] ?? '' ), 'track' => 'In Sensei' );
	return $id;
};
$owed_of = static function ( $id ) {
	return $GLOBALS['umeta'][ $id ][ WPCPM_Student_Graduation::META_OWED ] ?? '(absent)';
};
$cell_of = static function ( $record ) use ( $students_table, $fields ) {
	foreach ( $GLOBALS['airtable'][ $students_table ] as $row ) {
		if ( $row['id'] === $record ) {
			return $row['fields'][ $fields['student_status'] ] ?? '';
		}
	}
	return '(no row)';
};
$live_reads = static function () use ( $students_table ) {
	return array_values( array_map( static function ( $f ) { return $f['get']; }, array_filter( $GLOBALS['fetches'], static function ( $f ) use ( $students_table ) { return $f['table'] === $students_table && isset( $f['get'] ); } ) ) );
};
$written_ids = static function () {
	$ids = array();
	foreach ( $GLOBALS['writes'] as $w ) {
		foreach ( $w['records'] as $r ) { $ids[] = $r['id']; }
	}
	return $ids;
};
$fay = $owe_on( user_id_for( 'fay.finished@example.test' ) );
$gus = $owe_on( user_id_for( 'gus.graduated@example.test' ) );
$hal = $owe_on( user_id_for( 'hal.basesform@example.test' ) );
$ivy = $owe_on( user_id_for( 'ivy.norow@example.test' ) );
$jon = $owe_on( user_id_for( 'jon.liveread@example.test' ) );
$kim = $owe_on( user_id_for( 'kim.reportsdone@example.test' ) );
$mia = $owe_on( user_id_for( 'mia.moved@example.test' ) );
$ned = user_id_for( 'ned.neighbour@example.test' );
// An owing account no run reads any more: a student the program no longer knows.
$GLOBALS['users'][990] = array( 'login' => 'leo-left', 'email' => 'leo.left@example.test', 'name' => 'Leo Left', 'roles' => array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['umeta'][990] = array( WPCPM_Students_Sync::META_RECORD_ID => 'recRNOTREADANY001', WPCPM_Students_Sync::META_PROGRAM => array( 'program' => 'In Sensei', 'email' => 'leo.left@example.test' ) );
$owe_on( 990 );

$pend_status( $students_table, $s_gus, 'Graduate' );
$pend_status( $students_table, $s_hal, 'Pending graduation' );
$pend_status( $reports_table, $r_kim, 'Graduate' );
// What the records say when the row is read again, after the run's own read of the table.
$GLOBALS['live'][ $s_jon ] = array( $fields['student_status'] => 'Graduate' );
$GLOBALS['live'][ $s_mia ] = array( $fields['student_email'] => 'mia.elsewhere@example.test' );

$GLOBALS['writes']       = array();
$GLOBALS['update_error'] = new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 422): INVALID_MULTIPLE_CHOICE_OPTIONS', array( 'status' => 422 ) );
$t_tried                 = time();
run_sync();
unset( $GLOBALS['update_error'] );
$fay_owed = $owed_of( $fay );
$report   = get_option( WPCPM_Students_Sync::OPT_REPORT );
$reads    = $live_reads();
sort( $reads );
$want_reads = array( $s_fay, $s_hal, $s_jon, $s_mia );
sort( $want_reads );

ck( 'I2/I3 retry_failed: the run reads the owed rows on a track live, writes only Fay\'s, and a refusal keeps her debt with the new reason and time', array(
	$reads,
	$written_ids(),
	$fay_owed['reason'] ?? null,
	( $fay_owed['tried'] ?? 0 ) >= $t_tried,
	$fay_owed['at'] ?? null,
	$cell_of( $s_fay ),
	isset( $GLOBALS['umeta'][ $fay ][ WPCPM_Student_Graduation::META_SET ] ),
), array( $want_reads, array( $s_fay ), 'Airtable request failed (HTTP 422): INVALID_MULTIPLE_CHOICE_OPTIONS', true, 1790000000, 'In Sensei', false ) );
ck( 'and the run report says so in the program\'s words, naming the student, and the run still finishes', array(
	array_values( array_filter( (array) ( $report['notices'] ?? array() ), static function ( $n ) { return false !== strpos( $n, 'Fay Finished' ); } ) ),
	isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ),
), array( array( 'Fay Finished finished Feedback form 3 on this site, and their status could not be set to Pending graduation in the program\'s records (Airtable request failed (HTTP 422): INVALID_MULTIPLE_CHOICE_OPTIONS). The next run tries again.' ), false ) );
ck( 'I2 retry_settled_elsewhere: a row the run read at Graduate settles the debt with nothing read or written, and no set meta', array(
	$owed_of( $gus ),
	$cell_of( $s_gus ),
	isset( $GLOBALS['umeta'][ $gus ][ WPCPM_Student_Graduation::META_SET ] ),
	in_array( $s_gus, $reads, true ),
), array( '(absent)', 'Graduate', false, false ) );
$audit_of = static function ( $record ) {
	foreach ( array_reverse( $GLOBALS['audit_rows'] ?? array() ) as $entry ) {
		if ( ( $entry['subject'] ?? '' ) === $record ) {
			return $entry['message'] ?? '';
		}
	}
	return '(none)';
};
$hal_set = $GLOBALS['umeta'][ $hal ][ WPCPM_Student_Graduation::META_SET ] ?? array();
ck( 'R6.1 found_row: the audit row for a status the retry found already pending says so', $audit_of( $s_hal ), 'Status: In Sensei to Pending graduation (found already set in the program\'s records).' );
ck( 'R4.4 landed_is_ours: a row already at Pending graduation for the debt\'s own program is the site\'s write that landed: set meta from the debt\'s first day, waiting stamp that day, course kept, debt cleared, no second write', array(
	$owed_of( $hal ),
	array( $hal_set['finished'] ?? null, $hal_set['via'] ?? null, $hal_set['records'] ?? null, $hal_set['track'] ?? null ),
	$GLOBALS['umeta'][ $hal ][ WPCPM_Students_Sync::META_PENDING ]['at'] ?? null,
	$GLOBALS['umeta'][ $hal ][ WPCPM_Students_Sync::META_COURSE ] ?? null,
	in_array( $s_hal, $written_ids(), true ),
), array( '(absent)', array( 1790000000, 'sync', array( $s_hal ), 'In Sensei' ), 1790000000, 'In Sensei', false ) );
ck( 'I3 retry_live: a row the run read on a track and the records now hold at Graduate is not written, and the debt is cleared', array( $owed_of( $jon ), $cell_of( $s_jon ), in_array( $s_jon, $written_ids(), true ) ), array( '(absent)', 'In Sensei', false ) );
ck( 'I4 retry_reports_done: Students rows on a track with the reports row not on a track are not written: the debt is cleared', array( $owed_of( $kim ), $cell_of( $s_kim ), in_array( $s_kim, $reads, true ) ), array( '(absent)', 'In Sensei', false ) );
ck( 'I2 retry_unknown: an owing account the run no longer reads as a student is cleared, nothing read or written', $owed_of( 990 ), '(absent)' );
ck( 'I2 retry_no_row: a student the run joins to no Students row keeps the debt, with the no-row reason, and nothing is written', array(
	$owed_of( $ivy )['reason'] ?? null,
	$owed_of( $ivy )['at'] ?? null,
), array( 'The site holds no Students row for this student.', 1790000000 ) );
ck( 'M3 retry_address: a row whose address read now is not the student\'s is not written; the debt stays and says why', array(
	$owed_of( $mia )['reason'] ?? null,
	in_array( $s_mia, $written_ids(), true ),
), array( 'The Students row on a track holds an email address other than this student\'s, so it was not written.', false ) );
ck( 'I4 the neighbour: an account owing nothing has its row neither read nor written', array( in_array( $s_ned, $reads, true ), $cell_of( $s_ned ) ), array( false, 'In Sensei' ) );

$GLOBALS['writes'] = array();
$t_written         = time();
run_sync();
$fay_set = $GLOBALS['umeta'][ $fay ][ WPCPM_Student_Graduation::META_SET ] ?? array();
$roster  = WPCPM_Roster_Index::rows( $dee );

ck( 'retry_written: the next run writes it, and the account is cleared and records the write as the sync\'s, for the student who saved the form', array(
	$cell_of( $s_fay ),
	$owed_of( $fay ),
	$fay_set['by'] ?? null,
	$fay_set['as'] ?? null,
	$fay_set['via'] ?? null,
	$fay_set['records'] ?? null,
	( $fay_set['at'] ?? 0 ) >= $t_written,
), array( 'Pending graduation', '(absent)', $fay, 'student', 'sync', array( $s_fay ), true ) );
ck( 'I6 retry_finished_day: the day the form was finished is kept: "finished" and "Waiting since" are the debt\'s first day, not the retry\'s', array(
	$fay_set['finished'] ?? null,
	$GLOBALS['umeta'][ $fay ][ WPCPM_Students_Sync::META_PENDING ] ?? null,
), array( 1790000000, array( 'at' => 1790000000, 'before' => false ) ) );
ck( 'and the same run puts the student on the card: the roster row it writes says Pending graduation, its course kept', array(
	$roster[ $s_fay ]['status'] ?? null,
	$GLOBALS['umeta'][ $fay ][ WPCPM_Students_Sync::META_COURSE ] ?? null,
), array( 'Pending graduation', 'In Sensei' ) );
ck( 'one write, Fay\'s', $written_ids(), array( $s_fay ) );
ck( 'R6.1 own_write_sync: the audit row for a status the retry wrote itself reads as before', $audit_of( $s_fay ), 'Status: In Sensei to Pending graduation.' );

$GLOBALS['writes'] = array();
run_sync();
ck( 'once settled, a run writes nothing more, and the waiting stamp stays the day the form was finished', array( $GLOBALS['writes'], $GLOBALS['umeta'][ $fay ][ WPCPM_Students_Sync::META_PENDING ]['at'] ?? null ), array( array(), 1790000000 ) );
ck( 'the sync sends no mail for any of it', $GLOBALS['mail_log'], array() );

// I5: a run already in flight when the site set the status read the row on a track. It must not take the waiting
// stamp away from an account the site set after the run began; one set before the run began is the run's to judge.
$flight = array_values( array_filter( $GLOBALS['states'], static function ( $st ) { return 'provision' === ( $st['phase'] ?? '' ) && 0 === (int) ( $st['cursor'] ?? -1 ); } ) )[0];
$flight['rows'][ $s_fay ]['status'] = 'In Sensei';
$flight['started']                  = time() - 600;
$GLOBALS['umeta'][ $fay ][ WPCPM_Student_Graduation::META_SET ]['at'] = time() - 60;
$GLOBALS['umeta'][ $fay ][ WPCPM_Students_Sync::META_PENDING ]        = array( 'at' => 1790000000, 'before' => false );
$flight_copy = $flight;
$provision_step->invokeArgs( null, array( &$flight, WPCPM_Settings::get(), null ) );
ck( 'I5 in_flight_stamp: a run that began before the site set the status keeps the account\'s waiting stamp', $GLOBALS['umeta'][ $fay ][ WPCPM_Students_Sync::META_PENDING ] ?? '(absent)', array( 'at' => 1790000000, 'before' => false ) );
$GLOBALS['umeta'][ $fay ][ WPCPM_Student_Graduation::META_SET ]['at'] = time() - 6000;
$provision_step->invokeArgs( null, array( &$flight_copy, WPCPM_Settings::get(), null ) );
ck( 'and one set before the run began is cleared by it as before, when the run reads a track', $GLOBALS['umeta'][ $fay ][ WPCPM_Students_Sync::META_PENDING ] ?? '(absent)', '(absent)' );

$GLOBALS['meta_writes'] = array();
unset( $GLOBALS['live'] );
list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $kept_for_owed;

echo "\n=== The retry step never stalls the run (1.123.95, fix round 2) ===\n";

// Four owing students, one a run no longer reads (the departed account, which proves the run reached its revoke), and
// the step's faults: a throw in one account's retry, a slow base, the base not answering. Each run must reach its end.
$kept_for_step       = array( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] );
$GLOBALS['airtable'] = array( $students_table => array(), $reports_table => array(), $feedback_table => array() );
$GLOBALS['users']    = array();
$GLOBALS['umeta']    = array();
$step_rows           = array();

foreach ( array( 'Abe', 'Bea', 'Cal', 'Dot' ) as $step_name ) {
	$step_rows[ $step_name ] = student_row( "$step_name Stepper", strtolower( $step_name ) . '.stepper@example.test', 'In Sensei', $dee, '2026-03-02' );
	report_row( "$step_name Stepper", strtolower( $step_name ) . '.stepper@example.test', 'In Sensei', $dee );
}

run_sync();

$step_ids  = array();
foreach ( array( 'Abe', 'Bea', 'Cal', 'Dot' ) as $step_name ) {
	$step_ids[ $step_name ] = user_id_for( strtolower( $step_name ) . '.stepper@example.test' );
}
$step_owe  = static function () use ( $step_ids ) {
	foreach ( $step_ids as $id ) {
		$GLOBALS['umeta'][ $id ][ WPCPM_Student_Graduation::META_OWED ] = array( 'at' => 1790000000, 'by' => $id, 'as' => 'student', 'reason' => 'Refused.', 'tried' => 1790000000, 'kind' => 'retry', 'report' => (string) ( $GLOBALS['umeta'][ $id ][ WPCPM_Students_Sync::META_RECORD_ID ] ?? '' ), 'track' => 'In Sensei' );
		unset( $GLOBALS['umeta'][ $id ][ WPCPM_Student_Graduation::META_SET ] );
	}
	// A linked account no run reads: the run's revoke takes its Student role, which is how a check sees the end reached.
	$GLOBALS['users'][991] = array( 'login' => 'gone-student', 'email' => 'gone.student@example.test', 'name' => 'Gone Student', 'roles' => array( WPCPM_Roles::ROLE_STUDENT ) );
	$GLOBALS['umeta'][991] = array( WPCPM_Students_Sync::META_RECORD_ID => 'recRDEPARTED00001' );
	$GLOBALS['writes']     = array();
};
$step_end  = static function () {
	return array(
		isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ),
		in_array( WPCPM_Roles::ROLE_STUDENT, $GLOBALS['users'][991]['roles'], true ),
		$GLOBALS['run_crash'] ?? '',
	);
};
$step_note = static function ( $needle ) {
	$report = get_option( WPCPM_Students_Sync::OPT_REPORT );
	return array_values( array_filter( (array) ( $report['notices'] ?? array() ), static function ( $n ) use ( $needle ) { return false !== strpos( $n, $needle ); } ) );
};
$step_owed = static function ( $name ) use ( $step_ids ) {
	return $GLOBALS['umeta'][ $step_ids[ $name ] ][ WPCPM_Student_Graduation::META_OWED ] ?? '(absent)';
};

$step_owe();
$GLOBALS['throw_on'] = array( $step_rows['Abe'] => true );
run_sync();
unset( $GLOBALS['throw_on'] );
ck( 'N1 retry_throws: a fault in one account\'s retry is that account\'s debt, kept with its words and one notice; the others are written; the run reaches its end', array(
	$step_owed( 'Abe' )['reason'] ?? null,
	$step_note( 'A fault inside the read.' ),
	array( $step_owed( 'Bea' ), $step_owed( 'Cal' ), $step_owed( 'Dot' ) ),
	$step_end(),
), array(
	'A fault inside the read.',
	array( 'Abe Stepper finished Feedback form 3 on this site, and their status could not be set to Pending graduation in the program\'s records (A fault inside the read.). The next run tries again.' ),
	array( '(absent)', '(absent)', '(absent)' ),
	array( false, false, '' ),
) );

// Put the four back on a track, each owing again.
foreach ( $step_rows as $step_record ) {
	$pend_status( $students_table, $step_record, 'In Sensei' );
}
$step_owe();
$GLOBALS['transport_on'] = array( $step_rows['Abe'] => true );
$GLOBALS['fetches']      = array();
run_sync();
unset( $GLOBALS['transport_on'] );
$step_gets = array_values( array_filter( $GLOBALS['fetches'], static function ( $f ) use ( $students_table ) { return $f['table'] === $students_table && isset( $f['get'] ); } ) );
ck( 'N1 retry_transport: the base not answering stops the step at the first account: no other row is read, every debt stays, one notice says how many wait; the run reaches its end', array(
	array_column( $step_gets, 'get' ),
	array( $step_owed( 'Abe' )['reason'] ?? null, is_array( $step_owed( 'Bea' ) ), is_array( $step_owed( 'Cal' ) ), is_array( $step_owed( 'Dot' ) ) ),
	$step_note( 'still owe their status' ),
	$GLOBALS['writes'],
	$step_end(),
), array(
	array( $step_rows['Abe'] ),
	array( 'cURL error 28: Operation timed out', true, true, true ),
	array( '3 students still owe their status: the next run goes on.' ),
	array(),
	array( false, false, '' ),
) );

$GLOBALS['g_clock']                = 5000.0;
$GLOBALS['g_step']                 = 6;
WPCPM_Student_Graduation::$clock   = static function () { return (float) $GLOBALS['g_clock']; };
$GLOBALS['fetches']                = array();
run_sync();
WPCPM_Student_Graduation::$clock   = null;
$GLOBALS['g_step']                 = 0;
$step_gets = array_values( array_filter( $GLOBALS['fetches'], static function ( $f ) use ( $students_table ) { return $f['table'] === $students_table && isset( $f['get'] ); } ) );
$step_left = array_filter( array( 'Abe', 'Bea', 'Cal', 'Dot' ), static function ( $n ) use ( $step_owed ) { return is_array( $step_owed( $n ) ); } );
ck( 'N1 retry_slow: on a slow base each retry request is given five seconds at most, the step stops at its twenty, what is left is left to the next run with one notice; the run reaches its end', array(
	count( $step_gets ) > 0 && max( array_merge( array_column( $step_gets, 'timeout' ), array_column( $GLOBALS['writes'], 'timeout' ), array( 0 ) ) ) <= 5,
	count( $step_gets ) + count( $GLOBALS['writes'] ) <= 4,
	count( $step_left ) >= 2,
	$step_note( 'still owe their status' ),
	$step_end(),
), array(
	true,
	true,
	true,
	array( sprintf( '%d students still owe their status: the next run goes on.', count( $step_left ) ) ),
	array( false, false, '' ),
) );

// Round 3: put the four back on a track, each owing again, before each case below.
$step_reset = static function () use ( $step_rows, $step_owe, $pend_status, $students_table ) {
	foreach ( $step_rows as $step_record ) {
		$pend_status( $students_table, $step_record, 'In Sensei' );
	}
	$step_owe();
	$GLOBALS['fetches'] = array();
};

$step_reset();
$GLOBALS['throw_on']                                         = array( $step_rows['Abe'] => true );
$GLOBALS['meta_throw'][ WPCPM_Student_Graduation::META_OWED ] = true;
run_sync();
unset( $GLOBALS['throw_on'], $GLOBALS['meta_throw'] );
ck( 'm1 keep_owed_throws: a fault while keeping a fault\'s debt still leaves the step and the run reaching its end, with a notice; the others are written', array(
	$step_end(),
	count( $step_note( 'Abe Stepper' ) ) >= 1,
	array( $step_owed( 'Bea' ), $step_owed( 'Cal' ), $step_owed( 'Dot' ) ),
), array( array( false, false, '' ), true, array( '(absent)', '(absent)', '(absent)' ) ) );

foreach ( array( 401, 403 ) as $step_code ) {
	$step_reset();
	$GLOBALS['transport_on'] = array( $step_rows['Abe'] => new WP_Error( 'wpcpm_airtable_error', "Airtable request failed (HTTP $step_code): NOT_AUTHORIZED", array( 'status' => $step_code ) ) );
	run_sync();
	unset( $GLOBALS['transport_on'] );
	$step_gets = array_values( array_filter( $GLOBALS['fetches'], static function ( $f ) use ( $students_table ) { return $f['table'] === $students_table && isset( $f['get'] ); } ) );
	ck( "m3 retry_$step_code: a $step_code refuses every row alike, so it stops the step like a timeout; the run reaches its end", array(
		array_column( $step_gets, 'get' ),
		$step_note( 'still owe their status' ),
		$step_end(),
	), array( array( $step_rows['Abe'] ), array( '3 students still owe their status: the next run goes on.' ), array( false, false, '' ) ) );
}

$step_reset();
$step_settings = $GLOBALS['opts']['wpcpm_settings'];
// Taken away once the run has read the Students table: the retry finds the setting missing, the run's own reads did not.
$GLOBALS['after_read'][ $students_table ] = static function () {
	$GLOBALS['opts']['wpcpm_settings']['students_table'] = '';
};
run_sync();
$GLOBALS['opts']['wpcpm_settings'] = $step_settings;
ck( 'm3 retry_no_setting: a missing setting stops the step at the first account, its debt saying so; the run reaches its end', array(
	$step_owed( 'Abe' )['reason'] ?? null,
	$step_note( 'still owe their status' ),
	$step_end(),
), array( 'The settings name no Students table or status column.', array( '3 students still owe their status: the next run goes on.' ), array( false, false, '' ) ) );

echo "\n=== Round 4: a debt is for one program, the gate holds, the marker is checked, a shared refusal stops ===\n";

$step_gets_now = static function () use ( $students_table ) {
	return array_column( array_values( array_filter( $GLOBALS['fetches'], static function ( $f ) use ( $students_table ) { return $f['table'] === $students_table && isset( $f['get'] ); } ) ), 'get' );
};
$abe = $step_ids['Abe'];

// 1. Same program: retried. A new reports record, or the same record on another track: cleared, nothing written.
$step_reset();
$GLOBALS['umeta'][ $step_ids['Bea'] ][ WPCPM_Student_Graduation::META_OWED ]['report'] = 'recROLDPROGRAM001';
$GLOBALS['umeta'][ $step_ids['Cal'] ][ WPCPM_Student_Graduation::META_OWED ]['track']  = 'Developer Track';
unset( $GLOBALS['umeta'][ $step_ids['Dot'] ][ WPCPM_Student_Graduation::META_OWED ]['report'] );
run_sync();
ck( 'R4.1 one_program: a debt is retried only for the program and track it was made for; another program, another track or a debt naming none is cleared, nothing read or written', array(
	array( $step_owed( 'Abe' ), isset( $GLOBALS['umeta'][ $abe ][ WPCPM_Student_Graduation::META_SET ] ) ),
	array( $step_owed( 'Bea' ), isset( $GLOBALS['umeta'][ $step_ids['Bea'] ][ WPCPM_Student_Graduation::META_SET ] ) ),
	array( $step_owed( 'Cal' ), isset( $GLOBALS['umeta'][ $step_ids['Cal'] ][ WPCPM_Student_Graduation::META_SET ] ) ),
	array( $step_owed( 'Dot' ), isset( $GLOBALS['umeta'][ $step_ids['Dot'] ][ WPCPM_Student_Graduation::META_SET ] ) ),
	$step_gets_now(),
	$written_ids(),
), array(
	array( '(absent)', true ),
	array( '(absent)', false ),
	array( '(absent)', false ),
	array( '(absent)', false ),
	array( $step_rows['Abe'] ),
	array( $step_rows['Abe'] ),
) );

// 3. A debt beside a set meta that blocks this program: cleared without a read or a write.
$step_reset();
$GLOBALS['umeta'][ $abe ][ WPCPM_Student_Graduation::META_SET ] = array( 'at' => 1790000000, 'finished' => 1790000000, 'by' => $abe, 'as' => 'student', 'records' => array( $step_rows['Abe'] ), 'via' => 'form', 'report' => (string) $GLOBALS['umeta'][ $abe ][ WPCPM_Students_Sync::META_RECORD_ID ], 'track' => 'In Sensei' );
run_sync();
ck( 'R4.3 gate_holds: a debt beside a set meta for the same program is cleared without a read or a write', array(
	$step_owed( 'Abe' ),
	in_array( $step_rows['Abe'], $step_gets_now(), true ),
	in_array( $step_rows['Abe'], $written_ids(), true ),
), array( '(absent)', false, false ) );

// 5. The marker could not be written: the debt is kept, with a reason.
$step_reset();
$GLOBALS['meta_false'][ WPCPM_Student_Graduation::META_SET ] = true;
run_sync();
unset( $GLOBALS['meta_false'] );
ck( 'R4.5 marker_checked: a set meta the database did not keep leaves the debt in place, with a reason', array(
	is_array( $step_owed( 'Abe' ) ),
	$step_owed( 'Abe' )['reason'] ?? null,
	isset( $GLOBALS['umeta'][ $abe ][ WPCPM_Student_Graduation::META_SET ] ),
	$step_end(),
), array( true, 'The status was set in the program\'s records, but the site could not record that it set it: the next students sync looks again.', false, array( false, false, '' ) ) );

// 4. A write whose answer timed out had landed: the next run finds the row pending and settles it as the site's.
$step_reset();
$pend_status( $students_table, $step_rows['Abe'], 'Pending graduation' );
run_sync();
ck( 'R4.4 landed_after_timeout: the row reads pending: set meta made with the finished day kept, the debt cleared, no write', array(
	$step_owed( 'Abe' ),
	$GLOBALS['umeta'][ $abe ][ WPCPM_Student_Graduation::META_SET ]['finished'] ?? null,
	in_array( $step_rows['Abe'], $written_ids(), true ),
), array( '(absent)', 1790000000, false ) );

// 6. The same refusal twice running is one every row meets: the step stops. One row's own refusal lets the next go.
foreach ( array( 404 => 'NOT_FOUND', 422 => 'UNKNOWN_FIELD_NAME' ) as $step_code => $step_type ) {
	$step_reset();
	$step_error = new WP_Error( 'wpcpm_airtable_error', "Airtable request failed (HTTP $step_code): $step_type", array( 'status' => $step_code, 'error_type' => $step_type ) );
	$GLOBALS['transport_on'] = array_fill_keys( array_values( $step_rows ), $step_error );
	run_sync();
	unset( $GLOBALS['transport_on'] );
	ck( "R4.6 shared_refusal_$step_code: the same $step_code twice running stops the step: two requests, then the notice of how many wait", array(
		count( $step_gets_now() ),
		$step_note( 'still owe their status' ),
		$step_end(),
	), array( 2, array( '2 students still owe their status: the next run goes on.' ), array( false, false, '' ) ) );
}

$step_reset();
$GLOBALS['transport_on'] = array( $step_rows['Abe'] => new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 422): INVALID_VALUE_FOR_COLUMN', array( 'status' => 422, 'error_type' => 'INVALID_VALUE_FOR_COLUMN' ) ) );
run_sync();
unset( $GLOBALS['transport_on'] );
ck( 'R4.6 own_refusal: a 422 for one row, then a success for the next: every account is tried', array(
	count( $step_gets_now() ),
	is_array( $step_owed( 'Abe' ) ),
	array( $step_owed( 'Bea' ), $step_owed( 'Cal' ), $step_owed( 'Dot' ) ),
	$step_note( 'still owe their status' ),
), array( 4, true, array( '(absent)', '(absent)', '(absent)' ), array() ) );

echo "\n=== Round 5: the landed write, once the records have copied it to the reports row ===\n";

// The order things really happen: the write landed, its answer timed out, and the records' automation copied the
// Students row's status to the reports row before the next run. The program status the site reads is then Pending
// graduation, and the debt for this same reports record is the site's own write, settled with no read and no write.
$abe_report = (string) $GLOBALS['umeta'][ $abe ][ WPCPM_Students_Sync::META_RECORD_ID ];
$r5_case    = static function ( $report_status, $debt_report = null ) use ( $step_reset, $pend_status, $students_table, $reports_table, $step_rows, $abe, $abe_report ) {
	$step_reset();
	$pend_status( $students_table, $step_rows['Abe'], 'Pending graduation' );
	$pend_status( $reports_table, $abe_report, $report_status );
	if ( null !== $debt_report ) {
		$GLOBALS['umeta'][ $abe ][ WPCPM_Student_Graduation::META_OWED ]['report'] = $debt_report;
	}
	run_sync();
	$pend_status( $reports_table, $abe_report, 'In Sensei' );
};

$r5_case( 'Pending graduation' );
$r5_set = $GLOBALS['umeta'][ $abe ][ WPCPM_Student_Graduation::META_SET ] ?? array();
ck( 'R5 (a) landed_and_copied: program status Pending graduation, debt for this reports record: settled as ours with no read and no write; the set meta holds the debt\'s track and first day; waiting since that day', array(
	$step_owed( 'Abe' ),
	in_array( $step_rows['Abe'], $step_gets_now(), true ),
	in_array( $step_rows['Abe'], $written_ids(), true ),
	array( $r5_set['track'] ?? null, $r5_set['report'] ?? null, $r5_set['finished'] ?? null, $r5_set['via'] ?? null, $r5_set['records'] ?? null ),
	$GLOBALS['umeta'][ $abe ][ WPCPM_Students_Sync::META_PENDING ]['at'] ?? null,
	$GLOBALS['umeta'][ $abe ][ WPCPM_Students_Sync::META_COURSE ] ?? null,
), array( '(absent)', false, false, array( 'In Sensei', $abe_report, 1790000000, 'sync', array( $step_rows['Abe'] ) ), 1790000000, 'In Sensei' ) );
ck( 'and the set meta then blocks the same program once an Administrator puts the student back on that track', WPCPM_Student_Graduation::blocks( $abe, array( 'record_id' => $abe_report, 'program' => 'In Sensei' ) ), true );

ck( 'R6.1 found_program: the audit row for a status found pending on the program row says so', $audit_of( $step_rows['Abe'] ), 'Status: In Sensei to Pending graduation (found already set in the program\'s records).' );

$r5_case( 'Graduate' );
ck( 'R5 (b) graduated: program status Graduate: the debt is cleared with no set meta', array( $step_owed( 'Abe' ), isset( $GLOBALS['umeta'][ $abe ][ WPCPM_Student_Graduation::META_SET ] ) ), array( '(absent)', false ) );

$r5_case( 'Pending graduation', 'recROLDPROGRAM001' );
ck( 'R5 (c) other_report: program status Pending graduation but a debt for another reports record: cleared, no set meta', array( $step_owed( 'Abe' ), isset( $GLOBALS['umeta'][ $abe ][ WPCPM_Student_Graduation::META_SET ] ) ), array( '(absent)', false ) );

echo "\n=== Round 6: the accounts not reached go first next time ===\n";

// The first two refused the same way, so the step stops before the last two; the next run tries those two first.
$step_reset();
$r6_error = new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 404): NOT_FOUND', array( 'status' => 404, 'error_type' => 'NOT_FOUND' ) );
$GLOBALS['transport_on'] = array( $step_rows['Abe'] => $r6_error, $step_rows['Bea'] => $r6_error );
$r6_now = time();
run_sync();
$r6_first = $step_gets_now();
$r6_tried = array( ( $step_owed( 'Abe' )['tried'] ?? 0 ) >= $r6_now, ( $step_owed( 'Bea' )['tried'] ?? 0 ) >= $r6_now, $step_owed( 'Cal' )['tried'] ?? null );
$GLOBALS['fetches'] = array();
run_sync();
unset( $GLOBALS['transport_on'] );
ck( 'R6.2 fair_order: the step stops after the two the same refusal met, stamps them tried, and the next run tries the two not reached first', array(
	$r6_first,
	$r6_tried,
	array_slice( $step_gets_now(), 0, 2 ),
), array(
	array( $step_rows['Abe'], $step_rows['Bea'] ),
	array( true, true, 1790000000 ),
	array( $step_rows['Cal'], $step_rows['Dot'] ),
) );

// The four owing again, kept for the step under the freeze, which is loaded further down.
$step_reset();
$step_world_owing = array( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] );

$GLOBALS['meta_writes'] = array();
list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $kept_for_step;

echo "\n=== people_shadow (People R1, A16a): off, the run is today's, request for request and write for write ===\n";

/**
 * A value with every moment of the run in it read as one word, `~t`: an integer within a day of the recording's
 * start, and ten digits of one inside a string (the tick lock's statements carry its time as text). Nothing else
 * is touched, so a value that differs in anything but the clock differs here.
 *
 * @param mixed $value What was recorded.
 * @param int   $t0    When the recording began.
 * @return mixed
 */
function rec_normal( $value, $t0 ) {
	if ( is_array( $value ) ) {
		$out = array();

		foreach ( $value as $key => $item ) {
			$out[ $key ] = rec_normal( $item, $t0 );
		}

		return $out;
	}

	if ( is_int( $value ) && $value >= $t0 - 60 && $value <= $t0 + DAY_IN_SECONDS ) {
		return '~t';
	}

	if ( is_string( $value ) ) {
		return preg_replace_callback(
			'/(?<!\d)\d{10}(?!\d)/',
			static function ( $m ) use ( $t0 ) {
				return ( (int) $m[0] >= $t0 - 60 && (int) $m[0] <= $t0 + DAY_IN_SECONDS ) ? '~t' : $m[0];
			},
			$value
		);
	}

	return $value;
}

/**
 * One line per entry of a recording: what was done, to what, and a fingerprint of everything it was done with
 * (every argument, the values written among them, the clock read as `~t`).
 *
 * @param array $recording The entries, in order.
 * @param int   $t0        When the recording began.
 * @return string[]
 */
function rec_lines( array $recording, $t0 ) {
	$lines = array();

	foreach ( $recording as $entry ) {
		$entry = rec_normal( $entry, $t0 );
		$op    = (string) $entry[0];

		switch ( $op ) {
			case 'update_option':
			case 'add_option':
			case 'delete_option':
				$what = (string) $entry[1];
				break;
			case 'update_user_meta':
			case 'delete_user_meta':
				$what = $entry[1] . ' ' . $entry[2];
				break;
			case 'airtable_fetch_page':
				$what = $entry[1] . ( empty( $entry[2]['offset'] ) ? '' : ' ' . $entry[2]['offset'] );
				break;
			case 'airtable_get_record':
				$what = $entry[1] . ' ' . $entry[2];
				break;
			case 'lock_sql':
				$what = preg_match( "/^(\\w+)/", $entry[1], $m ) ? $m[1] : '';
				break;
			case 'wp_schedule_single_event':
				$what = (string) $entry[2];
				break;
			case 'wp_clear_scheduled_hook':
			case 'leave_former':
				$what = (string) $entry[1];
				break;
			default:
				$what = '';
		}

		$lines[] = trim( $op . ' ' . $what ) . ' #' . substr( sha1( serialize( $entry ) ), 0, 12 );
	}

	return $lines;
}

/**
 * One whole run from the world before any run, recorded: `start()` and the ticks it takes, `people_shadow` set as
 * given (null leaves it out of the stored settings, as on a site that never saved it).
 *
 * `$arrange` runs before `start()`, unrecorded; `$then` runs after the first tick, recorded, for a run that takes
 * more than one tick (a refused read waited out, a tick that died and the one that resumes it).
 *
 * @param bool|null     $shadow  The setting.
 * @param array         $world   The world to start from.
 * @param callable|null $arrange What is set up before the run.
 * @param callable|null $then    What happens after its first tick.
 * @return array{0: string[], 1: array} The lines, and the raw recording.
 */
function recorded_run( $shadow, array $world, $arrange = null, $then = null ) {
	list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $world;

	foreach ( array( 'fetch_error', 'get_record_error', 'after_read', 'after_write', 'pages_left', 'transport_on', 'throw_on', 'live', 'update_error', 'meta_throw', 'meta_false', 'users_as_rows', 'leave_former_answer' ) as $left ) {
		unset( $GLOBALS[ $left ] );
	}

	$GLOBALS['g_step']                = 0;
	WPCPM_Student_Graduation::$clock  = null;

	if ( null !== $shadow ) {
		$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_shadow'] = $shadow;
	}

	if ( is_callable( $arrange ) ) {
		$arrange();
	}

	$GLOBALS['next_user_id']  = 900;
	$t0                       = time();
	$GLOBALS['rec_lock_seen'] = count( $GLOBALS['wpdb']->statements );
	$GLOBALS['rec']           = array();

	run_sync();

	if ( is_callable( $then ) ) {
		$then();
	}

	rec_lock_statements();

	$recording      = $GLOBALS['rec'];
	$GLOBALS['rec'] = null;
	unset( $GLOBALS['next_user_id'] );

	return array( rec_lines( $recording, $t0 ), $recording );
}

/** A refused read of the Students table (a rate limit), waited out: the tick that resumes it, called as cron would. */
$rec_refused_arrange = static function () use ( $students_table ) {
	$GLOBALS['fetch_error'][ $students_table ] = new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable rate limit hit.', array( 'status' => 429, 'retry_after' => 30 ) );
};
$rec_refused_then    = static function () use ( $students_table ) {
	unset( $GLOBALS['fetch_error'][ $students_table ] );
	WPCPM_Students_Sync::run_tick( 60 );
};

/**
 * A tick that dies in the middle of provisioning, the moment after the state of its first slice was written (a
 * fatal: nothing after it runs, the tick lock is not let go), and the tick that resumes the run once the lock ran out.
 */
$rec_died_arrange = static function () {
	$watch = static function () use ( &$watch ) {
		$state = $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ?? array();

		if ( 'provision' === ( $state['phase'] ?? '' ) && (int) ( $state['cursor'] ?? 0 ) > 0 ) {
			throw new RuntimeException( 'The tick died.' );
		}

		$GLOBALS['after_write'][ WPCPM_Students_Sync::OPT_STATE ] = $watch;
	};

	$GLOBALS['after_write'][ WPCPM_Students_Sync::OPT_STATE ] = $watch;
};
$rec_died_then    = static function () {
	unset( $GLOBALS['after_write'] );
	// The lock's time ran out: a row whose time is long past, as the database holds one.
	$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LOCK ] = '1';
	WPCPM_Students_Sync::run_tick( 60 );
};

list( $rec_today )   = recorded_run( null, $kept_before_runs );
list( $rec_refused ) = recorded_run( null, $kept_before_runs, $rec_refused_arrange, $rec_refused_then );
list( $rec_died )    = recorded_run( null, $kept_before_runs, $rec_died_arrange, $rec_died_then );

if ( getenv( 'WPCPM_PRINT_RECORDING' ) ) {
	echo var_export( array( 'today' => $rec_today, 'refused' => $rec_refused, 'died' => $rec_died ), true ), "\n";
	printf( "refused %d %s\ndied %d %s\n", count( $rec_refused ), sha1( implode( "\n", $rec_refused ) ), count( $rec_died ), sha1( implode( "\n", $rec_died ) ) );
}

// The lists pinned from the code as it stood before people_shadow existed (19b46c9a), recorded and kept before
// the sync was changed: a whole run, in order. Each line is what was done, to what, and a fingerprint of every
// value it was done with, the clock read as `~t`. Run with WPCPM_PRINT_RECORDING=1 to print them again. Retaken with
// 1.123.108, in one line and the two fingerprints below: the roster's counts now hold the reconciliation's
// `split_addresses`. With that key left out, every line is the one pinned.
$rec_pinned_today = array(
	'update_option wpcpm_students_state #8743eb5d03b9',
	'delete_option wpcpm_students_last_error #1d6f2db20642',
	'wp_schedule_single_event wpcpm_students_sync_tick #a10235c33dd9',
	'lock_sql INSERT #7ded2c70fe18',
	'airtable_fetch_page tbljYkkVGbeoaWEtY #68f995e8f2b2',
	'lock_sql UPDATE #36d5c1deee6d',
	'lock_sql UPDATE #36d5c1deee6d',
	'update_option wpcpm_students_state #976d8bf2dea2',
	'lock_sql UPDATE #36d5c1deee6d',
	'update_option wpcpm_students_state #9d6d31e7bb12',
	'airtable_fetch_page tbla8GZg5x6NY7aWt #6d344dcf2b16',
	'lock_sql UPDATE #36d5c1deee6d',
	'lock_sql UPDATE #36d5c1deee6d',
	'update_option wpcpm_students_state #1cd6af2c3cbf',
	'update_user_meta 100 wpcpm_student_record_id #0c87b146388e',
	'update_user_meta 100 wpcpm_student_active #3dea0709aa15',
	'update_user_meta 100 wpcpm_student_program #00a6944cfc24',
	'update_user_meta 100 wpcpm_student_mentor #cc354f3f7a01',
	'update_user_meta 100 wpcpm_student_updated #e734954f7ea8',
	'update_user_meta 100 wpcpm_student_institution #729fd8025ce3',
	'leave_former 100 #16e2cf9cd132',
	'wp_insert_user #a01c7b97c57c',
	'update_user_meta 901 wpcpm_student_record_id #ddbd8aad8651',
	'update_user_meta 901 wpcpm_student_active #1f3c99eae3c6',
	'update_user_meta 901 wpcpm_student_program #41f4acf081f2',
	'update_user_meta 901 wpcpm_report_edited #cab9e1a8c51c',
	'update_user_meta 901 wpcpm_student_mentor #994aaa2b0c38',
	'update_user_meta 901 wpcpm_student_updated #185b402d4a81',
	'update_user_meta 901 wpcpm_student_institution #91ef656f9943',
	'update_user_meta 901 wpcpm_student_pending_since #ddc451c328b0',
	'leave_former 901 #6233caf531f0',
	'wp_insert_user #2d5787b94e19',
	'update_user_meta 902 wpcpm_student_record_id #6afd63293a9b',
	'update_user_meta 902 wpcpm_student_active #c4927b73e92f',
	'update_user_meta 902 wpcpm_student_program #b0c1718a9358',
	'update_user_meta 902 wpcpm_student_mentor #59dd460c9f6b',
	'update_user_meta 902 wpcpm_student_updated #c0ad51cdda9c',
	'update_user_meta 902 wpcpm_student_institution #4e8bcdc85cd3',
	'update_user_meta 902 wpcpm_student_pending_since #3dae1254e4fd',
	'leave_former 902 #b0dcecdcd955',
	'wp_insert_user #8a89c46f8bde',
	'update_user_meta 903 wpcpm_student_record_id #c9a6168dc603',
	'update_user_meta 903 wpcpm_student_active #44c16f41af85',
	'update_user_meta 903 wpcpm_student_program #d85922d9f088',
	'update_user_meta 903 wpcpm_student_course #bf646c14adcd',
	'update_user_meta 903 wpcpm_student_mentor #2e9719e54a86',
	'update_user_meta 903 wpcpm_student_updated #59c175e66013',
	'update_user_meta 903 wpcpm_student_institution #08d02b6e451d',
	'leave_former 903 #6f6ad1d1091f',
	'wp_insert_user #dd6d4a2c5c2d',
	'update_user_meta 904 wpcpm_student_record_id #e18be0de17f0',
	'update_user_meta 904 wpcpm_student_active #53d0ed5be504',
	'update_user_meta 904 wpcpm_student_program #18dbc2deb975',
	'update_user_meta 904 wpcpm_student_course #816831415536',
	'update_user_meta 904 wpcpm_student_mentor #db043364e6a1',
	'update_user_meta 904 wpcpm_student_updated #0f52e9e70404',
	'update_user_meta 904 wpcpm_student_institution #4f00640c1fe8',
	'leave_former 904 #21945df349f2',
	'wp_insert_user #1640a08bc0a0',
	'update_user_meta 905 wpcpm_student_record_id #bdec11bcbe9d',
	'update_user_meta 905 wpcpm_student_active #eee8d8eeefc6',
	'update_user_meta 905 wpcpm_student_program #23f3d1a4ff54',
	'update_user_meta 905 wpcpm_student_course #d14c5ce6c8ce',
	'update_user_meta 905 wpcpm_student_mentor #981b04de572c',
	'update_user_meta 905 wpcpm_student_updated #9339f58edbe5',
	'update_user_meta 905 wpcpm_student_institution #602f717994ec',
	'leave_former 905 #9fff72aba6c0',
	'wp_insert_user #9b4d559c99d1',
	'update_user_meta 906 wpcpm_student_record_id #3cda1930e6f2',
	'update_user_meta 906 wpcpm_student_active #ef03c9c47a77',
	'update_user_meta 906 wpcpm_student_program #32e8b7912941',
	'update_user_meta 906 wpcpm_student_course #7da4c59b5640',
	'update_user_meta 906 wpcpm_student_mentor #08d192249c82',
	'update_user_meta 906 wpcpm_student_updated #90c54947cae6',
	'update_user_meta 906 wpcpm_student_institution #26f1b572c545',
	'leave_former 906 #2adf5582511d',
	'wp_insert_user #01e309fedb58',
	'update_user_meta 907 wpcpm_student_record_id #990f5fda1683',
	'update_user_meta 907 wpcpm_student_active #35c9cd804c0f',
	'update_user_meta 907 wpcpm_student_program #e6425feb0d97',
	'update_user_meta 907 wpcpm_student_course #fcf50c40c957',
	'update_user_meta 907 wpcpm_student_mentor #dbb6f007430c',
	'update_user_meta 907 wpcpm_student_updated #4019712e67c0',
	'delete_user_meta 907 wpcpm_student_institution #67beaf6cf973',
	'leave_former 907 #bc7a0654d854',
	'lock_sql UPDATE #36d5c1deee6d',
	'update_option wpcpm_students_state #b0fcc581e148',
	'wp_insert_user #ae8a0209035c',
	'update_user_meta 908 wpcpm_student_record_id #6bfc754689a3',
	'update_user_meta 908 wpcpm_student_active #c1aa3194d3e3',
	'update_user_meta 908 wpcpm_student_program #f626ae6401cc',
	'update_user_meta 908 wpcpm_student_course #9483eec79c95',
	'update_user_meta 908 wpcpm_student_mentor #ed914a7f0015',
	'update_user_meta 908 wpcpm_student_updated #fc3c5f4e7839',
	'update_user_meta 908 wpcpm_student_institution #e64323879d23',
	'leave_former 908 #02bdb05daabd',
	'wp_insert_user #871aaf570dff',
	'update_user_meta 909 wpcpm_student_record_id #7f2a235d88ff',
	'update_user_meta 909 wpcpm_student_active #d4cd6d30eab4',
	'update_user_meta 909 wpcpm_student_program #7f454fd34529',
	'update_user_meta 909 wpcpm_student_course #22d70de73a75',
	'update_user_meta 909 wpcpm_student_mentor #32cc80c52e93',
	'update_user_meta 909 wpcpm_student_updated #e109e4e174fc',
	'update_user_meta 909 wpcpm_student_institution #bcce0f98e5cf',
	'leave_former 909 #dd2865b475fe',
	'wp_insert_user #5d5296d6426b',
	'update_user_meta 910 wpcpm_student_record_id #c62cc16b161f',
	'update_user_meta 910 wpcpm_student_active #1d957850a419',
	'update_user_meta 910 wpcpm_student_program #9d6ce5d2fd4e',
	'update_user_meta 910 wpcpm_student_course #556bde1ae7ad',
	'update_user_meta 910 wpcpm_student_mentor #8617de7c6652',
	'update_user_meta 910 wpcpm_student_updated #facc947c0d3c',
	'update_user_meta 910 wpcpm_student_institution #e0d7ddd6d90d',
	'leave_former 910 #f614f0d71797',
	'wp_insert_user #7c338d807efc',
	'update_user_meta 911 wpcpm_student_record_id #5d3d86eebc74',
	'update_user_meta 911 wpcpm_student_active #33fc3a8c44cd',
	'update_user_meta 911 wpcpm_student_program #c2f984d1fe5b',
	'update_user_meta 911 wpcpm_student_course #a828d9d6e0b1',
	'update_user_meta 911 wpcpm_student_mentor #ed8395aba20c',
	'update_user_meta 911 wpcpm_student_updated #79982dd3668a',
	'update_user_meta 911 wpcpm_student_institution #09781375a4a9',
	'leave_former 911 #14dbcc801840',
	'wp_insert_user #bb8db94d0e47',
	'update_user_meta 912 wpcpm_student_record_id #c6ad722ae393',
	'update_user_meta 912 wpcpm_student_active #01eb22a56cc0',
	'update_user_meta 912 wpcpm_student_program #5b0b4c8e3833',
	'update_user_meta 912 wpcpm_student_course #e44b2b004096',
	'update_user_meta 912 wpcpm_student_mentor #151127027782',
	'update_user_meta 912 wpcpm_student_updated #4ed8ba9fc8d8',
	'update_user_meta 912 wpcpm_student_institution #2ee85e499ae5',
	'leave_former 912 #6b723c7cd2dc',
	'wp_insert_user #f8e99a4d413c',
	'update_user_meta 913 wpcpm_student_record_id #19bfe1bb28e5',
	'update_user_meta 913 wpcpm_student_active #4d4b3e76f143',
	'update_user_meta 913 wpcpm_student_program #97dcb8ae5ed2',
	'update_user_meta 913 wpcpm_student_course #8898ea4a5614',
	'update_user_meta 913 wpcpm_student_mentor #c03c155746c8',
	'update_user_meta 913 wpcpm_student_updated #85906bf68984',
	'update_user_meta 913 wpcpm_student_institution #20502ccfe5e1',
	'leave_former 913 #7cc81cf97a26',
	'wp_insert_user #eec572aa87d7',
	'update_user_meta 914 wpcpm_student_record_id #455ceae3c639',
	'update_user_meta 914 wpcpm_student_active #0679a686a0f5',
	'update_user_meta 914 wpcpm_student_program #d92120f2547a',
	'update_user_meta 914 wpcpm_student_course #0a9acea96759',
	'update_user_meta 914 wpcpm_student_mentor #2129085b76fc',
	'update_user_meta 914 wpcpm_student_updated #321e5bc82edd',
	'update_user_meta 914 wpcpm_student_institution #c6baf7f47363',
	'leave_former 914 #cd3f3f6a2bbb',
	'wp_insert_user #b6c24a8c0bea',
	'update_user_meta 915 wpcpm_student_record_id #d104890fa0b6',
	'update_user_meta 915 wpcpm_student_active #6d8c75d43963',
	'update_user_meta 915 wpcpm_student_program #636fa13c2041',
	'update_user_meta 915 wpcpm_student_course #0d64ffc2192a',
	'update_user_meta 915 wpcpm_student_mentor #c1ef73a429bf',
	'update_user_meta 915 wpcpm_student_updated #c1f5b80107ca',
	'update_user_meta 915 wpcpm_student_institution #1f91617fb0c8',
	'leave_former 915 #7634143b6477',
	'wp_insert_user #c23673296876',
	'update_user_meta 916 wpcpm_student_record_id #3018aba8e16d',
	'update_user_meta 916 wpcpm_student_active #eda6f9a03de2',
	'update_user_meta 916 wpcpm_student_program #e3fe36488bcd',
	'update_user_meta 916 wpcpm_student_course #2e2fe239cb7e',
	'update_user_meta 916 wpcpm_student_mentor #9822e2acddae',
	'update_user_meta 916 wpcpm_student_updated #a7aadbafef5f',
	'update_user_meta 916 wpcpm_student_institution #f836517aed98',
	'leave_former 916 #705a2008e47d',
	'wp_insert_user #d7a9f9d6ccc1',
	'update_user_meta 917 wpcpm_student_record_id #3b7a0d84ea25',
	'update_user_meta 917 wpcpm_student_active #60d300afce1d',
	'update_user_meta 917 wpcpm_student_program #3b9d2f9a2900',
	'update_user_meta 917 wpcpm_student_course #4c60fa78f713',
	'update_user_meta 917 wpcpm_student_mentor #7e95297243a8',
	'update_user_meta 917 wpcpm_student_updated #49e14ceb2dcf',
	'update_user_meta 917 wpcpm_student_institution #f785be9e08c5',
	'leave_former 917 #934908bf95fe',
	'wp_insert_user #4b5fff099144',
	'update_user_meta 918 wpcpm_student_record_id #2c39804726b5',
	'update_user_meta 918 wpcpm_student_active #b0e773ba8baa',
	'update_user_meta 918 wpcpm_student_program #e8cb06928aee',
	'update_user_meta 918 wpcpm_student_course #fc8e2f9388d5',
	'update_user_meta 918 wpcpm_student_mentor #024b74ecbac8',
	'update_user_meta 918 wpcpm_student_updated #a0c76e8b5719',
	'update_user_meta 918 wpcpm_student_institution #7f63030ca936',
	'leave_former 918 #464c50b0261c',
	'wp_insert_user #4628ace578e3',
	'update_user_meta 919 wpcpm_student_record_id #6ba9a9f46cce',
	'update_user_meta 919 wpcpm_student_active #09e0f07dafdf',
	'update_user_meta 919 wpcpm_student_program #55641416e709',
	'update_user_meta 919 wpcpm_student_course #aeb7e295e58b',
	'update_user_meta 919 wpcpm_student_mentor #ca0ee8b8e3c3',
	'update_user_meta 919 wpcpm_student_updated #b864c75e7eda',
	'update_user_meta 919 wpcpm_student_institution #faca10e6ede1',
	'leave_former 919 #a473c4e2b802',
	'wp_insert_user #fd53dc35e210',
	'update_user_meta 920 wpcpm_student_record_id #7623f71a9f91',
	'update_user_meta 920 wpcpm_student_active #04052298f32d',
	'update_user_meta 920 wpcpm_student_program #7f13f8641a12',
	'update_user_meta 920 wpcpm_student_course #228c816849fa',
	'update_user_meta 920 wpcpm_student_mentor #611379e8c341',
	'update_user_meta 920 wpcpm_student_updated #3e0deba6bf77',
	'update_user_meta 920 wpcpm_student_institution #948c48a66c47',
	'leave_former 920 #fba39dedba91',
	'wp_insert_user #d81c7135b26a',
	'update_user_meta 921 wpcpm_student_record_id #63992534929e',
	'update_user_meta 921 wpcpm_student_active #c58097a7c3ab',
	'update_user_meta 921 wpcpm_student_program #1974aca19ec5',
	'update_user_meta 921 wpcpm_student_course #76830e106f3e',
	'update_user_meta 921 wpcpm_student_mentor #632be0bb6f33',
	'update_user_meta 921 wpcpm_student_updated #1a65041dbc39',
	'update_user_meta 921 wpcpm_student_institution #047e3d4722f9',
	'leave_former 921 #1bb1ee3b95cc',
	'wp_insert_user #ed5ba87eedf5',
	'update_user_meta 922 wpcpm_student_record_id #6051b9db69b1',
	'update_user_meta 922 wpcpm_student_active #57680c73e14d',
	'update_user_meta 922 wpcpm_student_program #74d14ec9b584',
	'update_user_meta 922 wpcpm_student_course #dc752771de4a',
	'update_user_meta 922 wpcpm_student_mentor #bdc4480df1ee',
	'update_user_meta 922 wpcpm_student_updated #e9873c669757',
	'update_user_meta 922 wpcpm_student_institution #64e624544ca9',
	'leave_former 922 #84211efa4008',
	'lock_sql UPDATE #36d5c1deee6d',
	'update_option wpcpm_students_state #3a0e1fab067a',
	'wp_insert_user #3bb4728faeea',
	'update_user_meta 923 wpcpm_student_record_id #bd109c7ab6aa',
	'update_user_meta 923 wpcpm_student_active #00b9e0febe60',
	'update_user_meta 923 wpcpm_student_program #fb35f6c623a7',
	'update_user_meta 923 wpcpm_student_course #d0bf0896a1bd',
	'update_user_meta 923 wpcpm_student_mentor #2db334e8df1e',
	'update_user_meta 923 wpcpm_student_updated #6ab1eb517640',
	'update_user_meta 923 wpcpm_student_institution #1b8cacf011fd',
	'leave_former 923 #f2bc7cc001bf',
	'wp_insert_user #558bbc470bd7',
	'update_user_meta 924 wpcpm_student_record_id #a9fd89fbac42',
	'update_user_meta 924 wpcpm_student_active #906a7e6934a1',
	'update_user_meta 924 wpcpm_student_program #8872cfc09ee2',
	'update_user_meta 924 wpcpm_student_course #797284085f25',
	'update_user_meta 924 wpcpm_student_mentor #c7091e10d5df',
	'update_user_meta 924 wpcpm_student_updated #bc41047975d7',
	'update_user_meta 924 wpcpm_student_institution #d7b285b4a210',
	'leave_former 924 #bb308babb455',
	'wp_insert_user #2d6e8fe3288c',
	'update_user_meta 925 wpcpm_student_record_id #1d9a476e2de5',
	'update_user_meta 925 wpcpm_student_active #06970081c1c6',
	'update_user_meta 925 wpcpm_student_program #6551fddb19e8',
	'update_user_meta 925 wpcpm_student_course #973fa8665664',
	'update_user_meta 925 wpcpm_student_mentor #594ec85a7e41',
	'update_user_meta 925 wpcpm_student_updated #7da4eb870ec8',
	'update_user_meta 925 wpcpm_student_institution #02e8ba6da6fd',
	'leave_former 925 #0679cf99af0a',
	'wp_insert_user #6b410271621b',
	'update_user_meta 926 wpcpm_student_record_id #37785a231e1c',
	'update_user_meta 926 wpcpm_student_active #6c2edfef5af4',
	'update_user_meta 926 wpcpm_student_program #8a0f7a1c366e',
	'update_user_meta 926 wpcpm_student_mentor #cf0cc15f42f5',
	'update_user_meta 926 wpcpm_student_updated #7cf5d72f0509',
	'update_user_meta 926 wpcpm_student_institution #053223cb2767',
	'leave_former 926 #cddae2c7749b',
	'wp_insert_user #7a4e9b3f5d90',
	'update_user_meta 927 wpcpm_student_record_id #6c1aeacc3bb2',
	'update_user_meta 927 wpcpm_student_active #7821da43a1d4',
	'update_user_meta 927 wpcpm_student_program #5bf5ea6634f0',
	'update_user_meta 927 wpcpm_student_mentor #269825e0f633',
	'update_user_meta 927 wpcpm_student_updated #8fe5efbd851c',
	'update_user_meta 927 wpcpm_student_institution #0d44318320ff',
	'leave_former 927 #d12f43d1c9a8',
	'wp_insert_user #28a4a6d89d89',
	'update_user_meta 928 wpcpm_student_record_id #76d7bbe039dd',
	'update_user_meta 928 wpcpm_student_active #db89c1076742',
	'update_user_meta 928 wpcpm_student_program #8e375bf43776',
	'update_user_meta 928 wpcpm_student_mentor #64b3e4e5908c',
	'update_user_meta 928 wpcpm_student_updated #4df5f1b7fccf',
	'update_user_meta 928 wpcpm_student_institution #b557c3ad9209',
	'leave_former 928 #e5f819e67c1b',
	'wp_insert_user #6d29a1322783',
	'update_user_meta 929 wpcpm_student_record_id #0f2d965db042',
	'update_user_meta 929 wpcpm_student_active #d74a2df2c434',
	'update_user_meta 929 wpcpm_student_program #d8e0942307ac',
	'update_user_meta 929 wpcpm_student_mentor #1a4839a6b2f8',
	'update_user_meta 929 wpcpm_student_updated #35090b2da710',
	'update_user_meta 929 wpcpm_student_institution #1e9ac0c185cf',
	'leave_former 929 #d4c31bc245c6',
	'wp_insert_user #0248e413d1e2',
	'update_user_meta 930 wpcpm_student_record_id #df14312b0fc1',
	'update_user_meta 930 wpcpm_student_active #be9fe1cfdddb',
	'update_user_meta 930 wpcpm_student_program #4fee15233f7f',
	'update_user_meta 930 wpcpm_student_course #77491a0bbcfa',
	'update_user_meta 930 wpcpm_student_mentor #9ca5b8255b3e',
	'update_user_meta 930 wpcpm_student_updated #eac02f3f622e',
	'update_user_meta 930 wpcpm_student_institution #84f97e587495',
	'leave_former 930 #4307a0962c91',
	'wp_insert_user #0106dcc6a046',
	'update_user_meta 931 wpcpm_student_record_id #ce15d8759a6c',
	'update_user_meta 931 wpcpm_student_active #c6ff8dad7248',
	'update_user_meta 931 wpcpm_student_program #eca25a8900d1',
	'update_user_meta 931 wpcpm_student_mentor #a8d146128236',
	'update_user_meta 931 wpcpm_student_updated #65ea962666cd',
	'update_user_meta 931 wpcpm_student_institution #14062661d5f7',
	'leave_former 931 #a64ad675e2f7',
	'lock_sql UPDATE #36d5c1deee6d',
	'update_option wpcpm_students_state #4414fa130f58',
	'wp_insert_user #f4021798679b',
	'update_user_meta 932 wpcpm_student_record_id #5b302d55bae8',
	'update_user_meta 932 wpcpm_student_active #4f09886c3e9e',
	'update_user_meta 932 wpcpm_student_program #6eea98e6d861',
	'update_user_meta 932 wpcpm_student_course #808d7d99175d',
	'update_user_meta 932 wpcpm_student_mentor #720ec09945fb',
	'update_user_meta 932 wpcpm_student_updated #5699e2fd7f09',
	'delete_user_meta 932 wpcpm_student_institution #2050f033d98d',
	'leave_former 932 #48f9bdf1853f',
	'lock_sql UPDATE #36d5c1deee6d',
	'update_option wpcpm_students_state #12448273e901',
	'airtable_fetch_page tblx3TH6fp4edQJDm #b85a29b5c91e',
	'update_user_meta 901 wpcpm_student_course #b26e10416a2f',
	'update_user_meta 902 wpcpm_student_course #c0b07eddb01e',
	'update_user_meta 931 wpcpm_student_course #1c6d091cb70a',
	'update_user_meta 100 wpcpm_student_active #3dea0709aa15',
	'lock_sql UPDATE #36d5c1deee6d',
	'update_option wpcpm_students_state #603bea4caae4',
	'lock_sql DELETE #2362358c80d3',
	'update_option wpcpm_students_report #f65ed430c1c3',
	'update_option wpcpm_roster_recINSTREF0000001 #c585b45de380',
	'update_option wpcpm_roster_recINSTBEE0000001 #5d189f866dfa',
	'update_option wpcpm_roster_recINSTCEE0000001 #f8b1486c1bc9',
	'update_option wpcpm_roster_recINSTEEE0000001 #983cb6780058',
	'update_option wpcpm_roster_recINSTFFF0000001 #8bbd014b3d04',
	'update_option wpcpm_roster_recINSTDEE0000001 #36fc741a0128',
	'update_option wpcpm_roster_unlinked #2d2516677313',
	'update_option wpcpm_roster_counts #8fca47f63d24',
	'delete_option wpcpm_students_last_error #1d6f2db20642',
	'update_option wpcpm_students_pending_from #c5daab69cc96',
	'update_option wpcpm_students_last_sync #31f0b63b4f10',
	'delete_option wpcpm_students_state #44ba557b1d43',
	'wp_clear_scheduled_hook wpcpm_students_sync_tick #e2fd21b92bd7',
);

ck( 'off, a whole run makes the requests and the writes it made before people_shadow existed: the same 335, in the same order, with the same values',
	$rec_today, $rec_pinned_today );

// Two runs of more than one tick, pinned by their count and a fingerprint of their whole list.
ck( 'off, a run whose Students read is refused and waited out is the run it was, tick for tick',
	array( count( $rec_refused ), sha1( implode( "\n", $rec_refused ) ) ), array( 341, '7c4b08809da698c5915fb279e80f649911d89cd0' ) );
ck( 'off, a run whose tick dies mid-provisioning and is resumed once its lock runs out is the run it was',
	array( count( $rec_died ), sha1( implode( "\n", $rec_died ) ) ), array( 337, '9565eeff010771ee0069c6fbe730b28ee51fc963' ) );

list( $rec_false ) = recorded_run( false, $kept_before_runs );
ck( 'and stored as false, the setting makes the same run as a site that never saved it', $rec_false, $rec_pinned_today );

/**
 * A recording's lines less the run's own working state and the tick lock: what the run read and what it wrote for
 * others to read, in order.
 *
 * @param string[] $lines The lines.
 * @return string[]
 */
function rec_outward( array $lines ) {
	return array_values(
		array_filter(
			$lines,
			static function ( $line ) {
				return 0 !== strpos( $line, 'update_option ' . WPCPM_Students_Sync::OPT_STATE . ' ' ) && 0 !== strpos( $line, 'lock_sql ' );
			}
		)
	);
}

/**
 * Whether a line writes one of the run's outputs: the report, a roster option, the last-run time, the cleared
 * error, the first pending run's moment.
 *
 * @param string $line A line.
 * @return bool
 */
function rec_is_output( $line ) {
	return 1 === preg_match( '/^(update_option (wpcpm_students_report|wpcpm_roster_\S+|wpcpm_students_last_sync|wpcpm_students_pending_from)|delete_option wpcpm_students_last_error) /', $line );
}

/**
 * The outputs a recording writes, in order: the lines `rec_is_output()` takes, from the first tick on (`start()`
 * clears the last error too, and that is not an output).
 *
 * @param string[] $lines The lines.
 * @return string[]
 */
function rec_outputs( array $lines ) {
	$ticks = false;
	$out   = array();

	foreach ( $lines as $line ) {
		$ticks = $ticks || 0 === strpos( $line, 'lock_sql ' );

		if ( $ticks && rec_is_output( $line ) ) {
			$out[] = $line;
		}
	}

	return $out;
}

/**
 * The phase of each state the run wrote, with whether its outputs were due or written by then, in order.
 *
 * @param array $raw A raw recording.
 * @return string[] `phase`, `phase+due` or `phase+outputs`.
 */
function rec_phases( array $raw ) {
	$phases = array();

	foreach ( $raw as $entry ) {
		if ( 'update_option' === $entry[0] && WPCPM_Students_Sync::OPT_STATE === $entry[1] ) {
			$phase = (string) ( $entry[2]['phase'] ?? '' );
			$phase = ! empty( $entry[2]['outputs'] ) ? $phase . '+outputs' : ( ! empty( $entry[2]['outputs_at'] ) ? $phase . '+due' : $phase );

			if ( empty( $phases ) || end( $phases ) !== $phase ) {
				$phases[] = $phase;
			}
		}
	}

	return $phases;
}

/**
 * The index of the first state write at a phase, or -1.
 *
 * @param array  $raw   A raw recording.
 * @param string $phase The phase.
 * @return int
 */
function rec_first_at( array $raw, $phase ) {
	foreach ( $raw as $i => $entry ) {
		if ( 'update_option' === $entry[0] && WPCPM_Students_Sync::OPT_STATE === $entry[1] && $phase === ( $entry[2]['phase'] ?? '' ) ) {
			return (int) $i;
		}
	}

	return -1;
}

$rec_today_outward = rec_outward( $rec_today );
$rec_today_outputs = rec_outputs( $rec_today );

ck( 'off, phases() is today\'s four, in their order, with their labels',
	array_map( static function ( $p ) { return $p['label']; }, WPCPM_Students_Sync::phases() ),
	array( 'reports' => 'Reading student records', 'mentors' => 'Reading mentor contact details', 'tutors' => 'Reading the Students table', 'provision' => 'Creating and updating student accounts' ) );
ck( 'off, the run ends done after provision, its outputs written once, by the end of the run', array( rec_phases( recorded_run( null, $kept_before_runs )[1] ), count( $rec_today_outputs ), count( array_unique( array_map( static function ( $l ) { return preg_replace( '/ #.*/', '', $l ); }, $rec_today_outputs ) ) ) ), array( array( 'reports', 'mentors', 'tutors', 'provision', 'done' ), 12, 12 ) );

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_shadow'] = true;
$rec_phases_on = WPCPM_Students_Sync::phases();
unset( $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_shadow'] );

ck( 'on, phases() is five, record last, after provision, with its label, its weight and its steps',
	array( array_keys( $rec_phases_on ), $rec_phases_on['record'] ?? null, array_slice( $rec_phases_on, 0, 4, true ) === WPCPM_Students_Sync::phases() ),
	array( array( 'reports', 'mentors', 'tutors', 'provision', 'record' ), array( 'label' => "Filling the site's record", 'weight' => 15, 'steps' => 40 ), true ) );

list( $rec_on, $raw_on ) = recorded_run( true, $kept_before_runs );
$rec_on_record           = rec_first_at( $raw_on, 'record' );
$rec_on_before           = rec_outputs( array_slice( $rec_on, 0, max( 0, $rec_on_record ) ) );
$rec_on_after            = array_values( array_filter( array_slice( $rec_on, max( 0, $rec_on_record ) ), 'rec_is_output' ) );

ck( 'on, the run goes through record to done: the last provision slice marks the outputs due, the next writes them and moves to record, and the state carries the mark from then on',
	rec_phases( $raw_on ), array( 'reports', 'mentors', 'tutors', 'provision', 'provision+due', 'record+outputs', 'done+outputs' ) );
ck( 'on, the report, the rosters, the last-run time and the cleared error are written before the phase is record, each once, with the values they had off; none at done',
	array( $rec_on_record > 0, $rec_on_before, $rec_on_after ), array( true, $rec_today_outputs, array() ) );
ck( 'on, what the run reads and writes for others is today\'s, request for request and write for write: only its own state and its lock differ',
	rec_outward( $rec_on ), $rec_today_outward );
ck( 'on, the run still ends as today: its state deleted and its tick unscheduled, last',
	array_slice( $rec_on, -2 ), array_slice( $rec_today, -2 ) );

// Turned off during a run: at record, the next slice ends the run done and writes nothing again; before provision
// ends, the run is today's, write for write; turned on during a run, it is the run that started on, unless provision
// had already ended, when finish() writes the outputs as today.
$rec_switch_at = static function ( $phase, $to ) {
	return static function () use ( $phase, $to ) {
		$watch = static function () use ( &$watch, $phase, $to ) {
			if ( $phase === ( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['phase'] ?? '' ) ) {
				$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_shadow'] = $to;

				return;
			}

			$GLOBALS['after_write'][ WPCPM_Students_Sync::OPT_STATE ] = $watch;
		};

		$GLOBALS['after_write'][ WPCPM_Students_Sync::OPT_STATE ] = $watch;
	};
};

list( $rec_off_at_record, $raw_off_at_record ) = recorded_run( true, $kept_before_runs, $rec_switch_at( 'record', false ) );
list( $rec_off_in_provision )                   = recorded_run( true, $kept_before_runs, $rec_switch_at( 'provision', false ) );
list( $rec_off_when_due, $raw_off_when_due )     = recorded_run(
	true,
	$kept_before_runs,
	static function () {
		$watch = static function () use ( &$watch ) {
			if ( ! empty( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['outputs_at'] ) ) {
				$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_shadow'] = false;

				return;
			}

			$GLOBALS['after_write'][ WPCPM_Students_Sync::OPT_STATE ] = $watch;
		};

		$GLOBALS['after_write'][ WPCPM_Students_Sync::OPT_STATE ] = $watch;
	}
);
list( $rec_on_in_provision )                    = recorded_run( false, $kept_before_runs, $rec_switch_at( 'provision', true ) );
list( $rec_on_at_done )                         = recorded_run( false, $kept_before_runs, $rec_switch_at( 'done', true ) );
unset( $GLOBALS['after_write'] );

ck( 'turned off at record, the run ends done with its outputs written once, before record',
	array( rec_phases( $raw_off_at_record ), rec_outputs( $rec_off_at_record ), rec_outward( $rec_off_at_record ), isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ) ),
	array( array( 'reports', 'mentors', 'tutors', 'provision', 'provision+due', 'record+outputs', 'done+outputs' ), $rec_today_outputs, $rec_today_outward, false ) );
ck( 'turned off during provision, a run that started on is today\'s run, write for write', $rec_off_in_provision, $rec_pinned_today );
ck( 'turned off once the outputs are due, the next slice still writes them, once, and the run ends done with no record phase',
	array( rec_phases( $raw_off_when_due ), rec_outputs( $rec_off_when_due ), rec_outward( $rec_off_when_due ) ),
	array( array( 'reports', 'mentors', 'tutors', 'provision', 'provision+due', 'done+outputs' ), $rec_today_outputs, $rec_today_outward ) );
ck( 'turned on during provision, a run that started off is the run that started on', $rec_on_in_provision, $rec_on );
ck( 'turned on once provision had ended, finish() writes the outputs as today, once', $rec_on_at_done, $rec_pinned_today );

// The next tick of a run left at record (its outputs written) while the setting is off: done, the state deleted,
// nothing of the outputs written again.
$rec_record_state = null;

foreach ( $raw_on as $entry ) {
	if ( 'update_option' === $entry[0] && WPCPM_Students_Sync::OPT_STATE === $entry[1] && 'record' === ( $entry[2]['phase'] ?? '' ) ) {
		$rec_record_state = $entry[2];
		break;
	}
}

foreach ( array( false, true ) as $rec_setting ) {
	list( $rec_next ) = recorded_run(
		$rec_setting,
		$kept_before_runs,
		null,
		static function () use ( $rec_record_state ) {
			$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] = $rec_record_state;
			$GLOBALS['rec']                                    = array();
			$GLOBALS['rec_lock_seen']                          = count( $GLOBALS['wpdb']->statements );
			WPCPM_Students_Sync::run_tick( 60 );
		}
	);

	ck( sprintf( 'a tick of a run at record with the setting %s ends it done, writes none of its outputs again, and ends as today', $rec_setting ? 'on' : 'off' ),
		array( is_array( $rec_record_state ) && ! empty( $rec_record_state['outputs'] ), array_values( array_filter( $rec_next, 'rec_is_output' ) ), array_slice( $rec_next, -2 ), isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ) ),
		array( true, array(), array_slice( $rec_today, -2 ), false ) );
}

// A tick that dies on the way, setting on, and the tick that resumes the run once its lock ran out: the outputs are
// written, never skipped, and never twice with different values.
$rec_die_when = static function ( callable $when ) {
	return static function () use ( $when ) {
		$watch = static function () use ( &$watch, $when ) {
			if ( $when() ) {
				throw new RuntimeException( 'The tick died.' );
			}

			$GLOBALS['after_write'][ WPCPM_Students_Sync::OPT_STATE ] = $watch;
		};

		$GLOBALS['after_write'][ WPCPM_Students_Sync::OPT_STATE ] = $watch;
	};
};
$rec_resume   = static function () {
	unset( $GLOBALS['after_write'] );
	$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LOCK ] = '1';
	WPCPM_Students_Sync::run_tick( 60 );
};

list( $rec_died_due ) = recorded_run(
	true,
	$kept_before_runs,
	$rec_die_when( static function () { $state = $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ?? array(); return ! empty( $state['outputs_at'] ) && empty( $state['outputs'] ); } ),
	$rec_resume
);
list( $rec_died_record ) = recorded_run(
	true,
	$kept_before_runs,
	$rec_die_when( static function () { return 'record' === ( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['phase'] ?? '' ); } ),
	$rec_resume
);
$rec_died_record_crash = $GLOBALS['run_crash'];

ck( 'on, a tick that dies once the outputs are due and before they are written: the resumed run writes them once, and reads and writes for others what an unbroken run does',
	array( rec_outputs( $rec_died_due ), rec_outward( $rec_died_due ), $GLOBALS['run_crash'] ),
	array( $rec_today_outputs, $rec_today_outward, 'The tick died.' ) );
// The same death, with the mark set two hours back before the resume (outside the recording's window for the
// clock): the report's end and the last-run time are the mark's moment, read from what is stored, not the clock.
$rec_mark_moment = 0;
recorded_run(
	true,
	$kept_before_runs,
	$rec_die_when( static function () { $state = $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ?? array(); return ! empty( $state['outputs_at'] ) && empty( $state['outputs'] ); } ),
	static function () use ( $rec_resume, &$rec_mark_moment ) {
		$rec_mark_moment = time() - 2 * HOUR_IN_SECONDS;
		$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['outputs_at'] = $rec_mark_moment;
		$rec_resume();
	}
);

ck( 'on, the resumed run stamps the report\'s end and the last-run time with the mark\'s moment, never the clock of the tick that writes them',
	array( get_option( WPCPM_Students_Sync::OPT_REPORT )['finished'] ?? null, get_option( WPCPM_Students_Sync::OPT_LAST ), isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ) ),
	array( $rec_mark_moment, $rec_mark_moment, false ) );

// A stored string that reads as off: "0" and "" list today's four phases, and the run ends done after provision.
foreach ( array( '0', '' ) as $rec_text ) {
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_shadow'] = $rec_text;
	$rec_text_phases = array_keys( WPCPM_Students_Sync::phases() );
	list( , $rec_text_raw ) = recorded_run( $rec_text, $kept_before_runs );

	ck( sprintf( 'stored as %s, the setting is off: phases() is four, and the run ends done after provision', var_export( $rec_text, true ) ),
		array( $rec_text_phases, rec_phases( $rec_text_raw ) ),
		array( array( 'reports', 'mentors', 'tutors', 'provision' ), array( 'reports', 'mentors', 'tutors', 'provision', 'done' ) ) );
}

unset( $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_shadow'] );

ck( 'on, a tick that dies at record: the resumed run ends done and writes none of the outputs again',
	array( $rec_died_record_crash, rec_outputs( $rec_died_record ), rec_outward( $rec_died_record ), isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ) ),
	array( 'The tick died.', $rec_today_outputs, $rec_today_outward, false ) );

// A tick that dies in the middle of writing the outputs, after the report: the resumed run writes them all again,
// from the first, each with the value it had the first time.
list( $rec_died_writing ) = recorded_run(
	true,
	$kept_before_runs,
	static function () {
		$GLOBALS['after_write'][ WPCPM_Students_Sync::OPT_REPORT ] = static function () {
			throw new RuntimeException( 'The tick died.' );
		};
	},
	$rec_resume
);
$rec_written_twice = rec_outputs( $rec_died_writing );

ck( 'on, a tick that dies after the report is written: the resumed run writes every output, the report again with the value it had, never one with another value',
	array( $rec_written_twice, rec_outward( array_values( array_filter( $rec_died_writing, static function ( $l ) use ( $rec_written_twice ) { return $l !== $rec_written_twice[0]; } ) ) ) ),
	array( array_merge( array( $rec_today_outputs[0] ), $rec_today_outputs ), array_values( array_filter( $rec_today_outward, static function ( $l ) use ( $rec_today_outputs ) { return $l !== $rec_today_outputs[0]; } ) ) ) );

// The progress bar: the percent is the weights of the phases listed at that moment, scaled to their sum. Off, the sum
// is 100 and every phase at every step gives what the formula before people_shadow gave.
/**
 * The progress of a run held at a phase and step, as the Sync tab reads it.
 *
 * @param string $phase The phase.
 * @param int    $step  The slices that phase has taken.
 * @return array
 */
function progress_at( $phase, $step ) {
	$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] = array(
		'phase'   => $phase,
		'steps'   => array( $phase => $step ),
		'started' => time(),
		'touched' => time(),
		'stats'   => WPCPM_Students_Sync::empty_stats(),
	);

	$progress = WPCPM_Students_Sync::progress();

	unset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] );

	return $progress;
}

unset( $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_shadow'] );

$pct_old  = array();
$pct_now  = array();
$pct_list = WPCPM_Students_Sync::phases();

foreach ( $pct_list as $pct_phase => $pct_config ) {
	for ( $pct_step = 0; $pct_step <= $pct_config['steps'] + 2; $pct_step++ ) {
		// The formula as it stood: the weights before the phase, and the phase's own weight times its share of its
		// steps, at most nine tenths, never past 99.
		$pct_done = 0;

		foreach ( $pct_list as $pct_slug => $pct_c ) {
			if ( $pct_slug === $pct_phase ) {
				break;
			}
			$pct_done += $pct_c['weight'];
		}

		$pct_old[ "$pct_phase:$pct_step" ] = (int) min( 99, round( $pct_done + ( $pct_config['weight'] * min( 0.9, $pct_step / max( 1, (int) $pct_config['steps'] ) ) ) ) );
		$pct_now[ "$pct_phase:$pct_step" ] = progress_at( $pct_phase, $pct_step )['percent'];
	}
}

ck( 'off, the weights add up to 100 and the percent at every step of every phase is the one the formula before people_shadow gave',
	array( array_sum( array_column( $pct_list, 'weight' ) ), count( $pct_now ), $pct_now ),
	array( 100, 54, $pct_old ) );

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_shadow'] = true;
$pct_record = array();

for ( $pct_step = 0; $pct_step <= 42; $pct_step++ ) {
	$pct_record[ $pct_step ] = progress_at( 'record', $pct_step )['percent'];
}

$pct_grows = true;

for ( $pct_step = 1; $pct_step <= 42; $pct_step++ ) {
	$pct_grows = $pct_grows && $pct_record[ $pct_step ] >= $pct_record[ $pct_step - 1 ];
}

$pct_high = array_keys( array_filter( $pct_record, static function ( $p ) { return $p >= 99; } ) );

ck( 'on, the percent at record starts below 90, never falls, and reaches 99 only at its end (its last tenth of steps), never 100 while running',
	array( $pct_record[0] < 90, $pct_grows, $pct_record[0] < $pct_record[20], min( $pct_high ), max( $pct_record ), progress_at( 'provision', 0 )['percent'] < progress_at( 'record', 0 )['percent'] ),
	array( true, true, true, 36, 99, true ) );

// Turned off while a run sits at record: for the one tick that is left, the run shows as the last listed phase,
// finishing, never as step 1 at 0 percent.
unset( $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_shadow'] );
$pct_left = progress_at( 'record', 3 );

ck( 'turned off at record, the progress shows the last listed phase finishing: its label, step 4 of 4, 99 percent',
	array( $pct_left['running'], $pct_left['label'], $pct_left['step'], $pct_left['step_total'], $pct_left['step_label'], $pct_left['percent'] ),
	array( true, "Creating and updating student accounts\u{2026}", 4, 4, 'Step 4 of 4', 99 ) );

echo "\n=== people_shadow (People R1, A16b): the record phase runs the fill's tick ===\n";

/** The calls the stood-in fill was given since the list was emptied, by name. */
function fill_calls( $name ) {
	return array_values( array_filter( WPCPM_People_Fill::$calls, static function ( $c ) use ( $name ) { return $name === $c[0]; } ) );
}

/** Some of the fill's staging, the mentors' among it, as a fill between two ticks leaves it. */
function stage_some() {
	$GLOBALS['opts']['wpcpm_people_stage_students_0']      = array( array( 'id' => 'recSTAGED00000001' ) );
	$GLOBALS['opts']['wpcpm_people_stage_reports_1']       = array( array( 'id' => 'recSTAGED00000002' ) );
	$GLOBALS['opts']['wpcpm_people_stage_plan_students_0'] = array( 'chunks' => 0, 'plan' => array() );
	$GLOBALS['opts']['wpcpm_people_stage_mentors_0']       = array( array( 'id' => 'recSTAGED00000003' ) );
}

/** The staging options' names, sorted. */
function staged_names() {
	$names = array_values( array_filter( array_map( 'strval', array_keys( $GLOBALS['opts'] ) ), static function ( $n ) { return 0 === strpos( $n, 'wpcpm_people_stage_' ); } ) );
	sort( $names );
	return $names;
}

// A fill of three slices, each answering true; the run's outputs, its stats and what it reads and writes for others
// are those of a run with the setting off.
WPCPM_People_Fill::$calls  = array();
$fill_slices               = 0;
WPCPM_People_Fill::$script = static function ( array &$state ) use ( &$fill_slices ) {
	++$fill_slices;
	$state['record']['step'] = 3 === $fill_slices ? 'done' : 'read';
	return true;
};
recorded_run( null, $kept_before_runs );
$stats_off                   = get_option( WPCPM_Students_Sync::OPT_REPORT )['stats'] ?? null;
$notices_off                 = get_option( WPCPM_Students_Sync::OPT_REPORT )['notices'] ?? null;
list( $rec_fill, $raw_fill ) = recorded_run( true, $kept_before_runs );
$stats_on                    = get_option( WPCPM_Students_Sync::OPT_REPORT )['stats'] ?? null;
$notices_on                  = get_option( WPCPM_Students_Sync::OPT_REPORT )['notices'] ?? null;
WPCPM_People_Fill::$script   = null;

ck( 'on, the record phase calls the fill\'s tick for the students, with the run\'s client and the tick\'s deadline, until it says the fill is over',
	array( fill_calls( 'tick' ), $fill_slices, rec_phases( $raw_fill ) ),
	array( array_fill( 0, 3, array( 'tick', 'students', true ) ), 3, array( 'reports', 'mentors', 'tutors', 'provision', 'provision+due', 'record+outputs', 'done+outputs' ) ) );
ck( 'and the run\'s outputs, its stats, and what it reads and writes for others are a run\'s with the setting off',
	array( rec_outputs( $rec_fill ), rec_outward( $rec_fill ), is_array( $stats_on ) && $stats_on === $stats_off, array_slice( $rec_fill, -2 ) ),
	array( $rec_today_outputs, $rec_today_outward, true, array_slice( $rec_today, -2 ) ) );
ck( 'no error, no notice of the fill, and the state gone at the end', array( get_option( WPCPM_Students_Sync::OPT_ERROR, '' ), is_array( $notices_on ) && $notices_on === $notices_off, isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ) ), array( '', true, false ) );

// The fill answers false (another fill holds its lock): the phase is done at once.
WPCPM_People_Fill::$calls  = array();
WPCPM_People_Fill::$script = static function ( array &$state ) {
	return false;
};
list( , $raw_false )       = recorded_run( true, $kept_before_runs );
WPCPM_People_Fill::$script = null;
ck( 'a tick that answers false ends the phase done, no error written', array( count( fill_calls( 'tick' ) ), rec_phases( $raw_false ), get_option( WPCPM_Students_Sync::OPT_ERROR, '' ), isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ) ), array( 1, array( 'reports', 'mentors', 'tutors', 'provision', 'provision+due', 'record+outputs', 'done+outputs' ), '', false ) );

// A fill that waits: the tick ends, the state is kept at record, the next tick is scheduled for then, no error and no
// notice; a tick while it waits asks the fill once and waits again; once the time is past, the fill goes on.
list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $kept_before_runs;
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_shadow'] = true;
WPCPM_People_Fill::$calls  = array();
$fill_wait_at              = time() + 45;
WPCPM_People_Fill::$script = static function ( array &$state ) use ( $fill_wait_at ) {
	if ( empty( $state['record']['waited'] ) ) {
		$state['record']['waited']     = true;
		$state['record']['wait_until'] = $fill_wait_at;
		return true;
	}
	if ( (int) ( $state['record']['wait_until'] ?? 0 ) > time() ) {
		return true;
	}
	$state['record']['step'] = 'done';
	return true;
};
WPCPM_Students_Sync::start();
unset( $GLOBALS['cron'][ WPCPM_Students_Sync::CRON_TICK ] ); // As cron does once it runs the tick it held.
WPCPM_Students_Sync::run_tick( 60 );
$fill_state = $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ?? array();
ck( 'a waiting fill: the tick ends with the run kept at record, its state stored, the next tick scheduled for the time the fill resumes',
	array( $fill_state['phase'] ?? null, (int) ( $fill_state['record']['wait_until'] ?? 0 ), $GLOBALS['cron'][ WPCPM_Students_Sync::CRON_TICK ] ?? null, count( fill_calls( 'tick' ) ) ),
	array( 'record', $fill_wait_at, $fill_wait_at, 1 ) );
ck( 'with no error written and no notice, and the tick lock let go',
	array( get_option( WPCPM_Students_Sync::OPT_ERROR, '' ), array_values( array_filter( (array) ( $fill_state['notices'] ?? array() ), static function ( $n ) { return false !== strpos( (string) $n, 'refused' ); } ) ), isset( $fill_state['retried'] ), isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LOCK ] ) ),
	array( '', array(), false, false ) );
unset( $GLOBALS['cron'][ WPCPM_Students_Sync::CRON_TICK ] );
WPCPM_Students_Sync::run_tick( 60 );
ck( 'a tick while the fill waits asks it once and waits again, scheduled for the same time', array( count( fill_calls( 'tick' ) ), $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['phase'] ?? null, $GLOBALS['cron'][ WPCPM_Students_Sync::CRON_TICK ] ?? null ), array( 2, 'record', $fill_wait_at ) );
$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['record']['wait_until'] = time() - 1;
WPCPM_Students_Sync::run_tick( 60 );
ck( 'once the time is past, the fill goes on and the run ends', array( count( fill_calls( 'tick' ) ), isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ), get_option( WPCPM_Students_Sync::OPT_ERROR, '' ) ), array( 3, false, '' ) );
WPCPM_People_Fill::$script = null;

// The setting turned off at record: the students' staging is cleared, the mentors' kept, the run done.
list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $kept_before_runs;
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_shadow'] = true;
WPCPM_People_Fill::$calls  = array();
WPCPM_People_Fill::$script = static function ( array &$state ) {
	stage_some();
	$state['record']['step'] = 'read';
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_shadow'] = false;
	return true;
};
WPCPM_Students_Sync::start();
WPCPM_Students_Sync::run_tick( 60 );
WPCPM_People_Fill::$script = null;
ck( 'turned off mid-fill: the next slice clears the students\' staging, keeps the mentors\', and ends the run done',
	array( fill_calls( 'clear_stage' ), staged_names(), isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ), count( fill_calls( 'tick' ) ) ),
	array( array( array( 'clear_stage', 'students' ) ), array( 'wpcpm_people_stage_mentors_0' ), false, 1 ) );

// The sync canceled mid-fill: the students' staging is cleared, and the fill's lock let go when the run holds it.
foreach ( array( 'held by the run' => true, 'held by another fill' => false ) as $fill_whose => $fill_ours ) {
	list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $kept_before_runs;
	WPCPM_People_Fill::$calls = array();
	stage_some();
	$fill_token = (string) WPCPM_Lock::take( WPCPM_People_Fill::LOCK, 120 );
	$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] = array( 'phase' => 'record', 'started' => time(), 'touched' => time(), 'steps' => array(), 'stats' => WPCPM_Students_Sync::empty_stats(), 'record' => array( 'step' => 'apply', 'lock' => $fill_ours ? $fill_token : (string) ( (int) $fill_token + 7 ) ) );
	WPCPM_Students_Sync::cancel();
	ck( "canceled at record, the fill's lock $fill_whose: the students' staging cleared, the mentors' kept, the lock " . ( $fill_ours ? 'let go' : 'kept' ),
		array( fill_calls( 'clear_stage' ), staged_names(), (string) get_option( WPCPM_People_Fill::LOCK, '' ) === $fill_token, isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ) ),
		array( array( array( 'clear_stage', 'students' ) ), array( 'wpcpm_people_stage_mentors_0' ), ! $fill_ours, false ) );
	WPCPM_Lock::release( WPCPM_People_Fill::LOCK, $fill_token );
}

// A run stalled at record and started over lets go of its fill: no students' staging and no fill's lock of its own.
list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $kept_before_runs;
WPCPM_People_Fill::$calls = array();
stage_some();
$fill_token = (string) WPCPM_Lock::take( WPCPM_People_Fill::LOCK, 120 );
$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] = array( 'phase' => 'record', 'started' => time() - 4000, 'touched' => time() - 4000, 'steps' => array(), 'stats' => WPCPM_Students_Sync::empty_stats(), 'record' => array( 'step' => 'apply', 'lock' => $fill_token ) );
WPCPM_Students_Sync::start( false, false, true );
ck( 'a run stalled at record and started over: the students\' staging cleared, the mentors\' kept, the fill\'s lock let go, the new run at its first phase',
	array( fill_calls( 'clear_stage' ), staged_names(), get_option( WPCPM_People_Fill::LOCK, '' ), $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['phase'] ?? null, isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['record'] ) ),
	array( array( array( 'clear_stage', 'students' ) ), array( 'wpcpm_people_stage_mentors_0' ), '', 'reports', false ) );

// With the setting off, start() and cancel() ask nothing of the fill: a state without record.
list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $kept_before_runs;
WPCPM_People_Fill::$calls = array();
WPCPM_Students_Sync::start();
WPCPM_Students_Sync::start( false, false, true );
WPCPM_Students_Sync::cancel();
WPCPM_Students_Sync::cancel();
ck( 'with the setting off, start(), a start over and cancel() make no call of the fill', WPCPM_People_Fill::$calls, array() );

// The Sync tab's line while the record phase runs.
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_shadow'] = true;
foreach (
	array(
		array( array( 'step' => 'read', 'table' => 'reports', 'page' => 2 ), 'Reading Students Reports, page 3' ),
		array( array( 'step' => 'read', 'table' => 'students', 'page' => 0 ), 'Reading Students, page 1' ),
		array( array( 'step' => 'apply', 'counts' => array( 'written' => 1234, 'mentors_written' => 0 ) ), 'Writing the record: ' . number_format_i18n( 1234 ) . ' written' ),
		array( array( 'step' => 'plan' ), '' ),
	) as $fill_detail
) {
	$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] = array( 'phase' => 'record', 'steps' => array( 'record' => 1 ), 'started' => time(), 'touched' => time(), 'stats' => WPCPM_Students_Sync::empty_stats(), 'record' => $fill_detail[0] );
	ck( 'the Sync tab says, at record: ' . var_export( $fill_detail[1], true ), WPCPM_Students_Sync::progress()['detail'] ?? null, $fill_detail[1] );
}
unset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ], $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_shadow'] );

list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $kept_for_step;

list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $kept_for_step;

echo "\n=== The whole-branch review: the staging outlives no cancel, and a record slice holds the tick lock (items 160, 161) ===\n";

/**
 * A run at its record phase, the setting on, its outputs written: the state a tick finds, stored.
 *
 * @param array $record  The fill's progress.
 * @param int   $touched When the run last moved on.
 * @return array The state stored.
 */
function w1b_at_record( array $record = array( 'step' => 'read' ), $touched = null ) {
	list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $GLOBALS['kept_before_runs'];
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_shadow'] = true;
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['auto_sync']     = true;
	WPCPM_People_Fill::$calls = array();
	$touched = null === $touched ? time() : (int) $touched;
	$state   = array( 'phase' => 'record', 'started' => time() - 900, 'touched' => $touched, 'steps' => array( 'record' => 2 ), 'stats' => WPCPM_Students_Sync::empty_stats(), 'notices' => array(), 'outputs' => true, 'record' => $record );
	$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] = $state;
	return $state;
}

// Item 160, the probe: a cancel lands while a record slice is in flight, and the slice stages its page after it.
w1b_at_record();
WPCPM_People_Fill::$script = static function ( array &$state ) {
	WPCPM_Students_Sync::cancel();
	stage_some();
	$state['record']['step'] = 'read';
	return true;
};
WPCPM_Students_Sync::run_tick( 60 );
WPCPM_People_Fill::$script = null;
ck( 'a cancel during a record slice: the tick, its lock gone, finds no run and clears the students\' staging the slice wrote; the mentors\' is kept, nothing is stored or scheduled',
	array( staged_names(), isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ), $GLOBALS['cron'][ WPCPM_Students_Sync::CRON_TICK ] ?? null ),
	array( array( 'wpcpm_people_stage_mentors_0' ), false, null ) );

// A restart lands during the slice: the new run is kept as it was started, and the old slice's staging cleared.
w1b_at_record();
WPCPM_People_Fill::$script = static function ( array &$state ) {
	WPCPM_Students_Sync::start( false, false, true );
	stage_some();
	$state['record']['step'] = 'read';
	return true;
};
WPCPM_Students_Sync::run_tick( 60 );
WPCPM_People_Fill::$script = null;
ck( 'a restart during a record slice: the new run is kept at its first phase, and the old slice\'s staging is cleared',
	array( staged_names(), $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['phase'] ?? null, isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['record'] ) ),
	array( array( 'wpcpm_people_stage_mentors_0' ), 'reports', false ) );

// The lock lost while the run is still at record (another tick of the same run took it): its staging is that tick's.
w1b_at_record();
WPCPM_People_Fill::$script = static function ( array &$state ) {
	stage_some();
	delete_option( WPCPM_Students_Sync::OPT_LOCK );
	WPCPM_Lock::take( WPCPM_Students_Sync::OPT_LOCK, 120 );
	$state['record']['step'] = 'read';
	return true;
};
WPCPM_Students_Sync::run_tick( 60 );
WPCPM_People_Fill::$script = null;
ck( 'a lock lost while the run is still at record: the tick writes nothing and leaves the staging to the tick that holds the run',
	array( staged_names(), $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['phase'] ?? null, fill_calls( 'clear_stage' ) ),
	array( array( 'wpcpm_people_stage_mentors_0', 'wpcpm_people_stage_plan_students_0', 'wpcpm_people_stage_reports_1', 'wpcpm_people_stage_students_0' ), 'record', array() ) );
delete_option( WPCPM_Students_Sync::OPT_LOCK );

// Item 161, the probe: a slice that outlasts the tick's 120 seconds, the run read as stalled meanwhile.
$w1b_seen = array();
$w1b_old  = w1b_at_record( array( 'step' => 'read' ), time() - 3000 );
WPCPM_People_Fill::$script = static function ( array &$state ) use ( &$w1b_seen ) {
	$stored    = $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ];
	$w1b_seen  = array(
		'lock_until' => WPCPM_Lock::until( WPCPM_Students_Sync::OPT_LOCK ),
		'touched'    => (int) ( $stored['touched'] ?? 0 ),
	);
	// The slice runs on past the tick lock's 120 seconds: nothing has touched the stored state meanwhile.
	$stored['touched'] = time() - 200;
	$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] = $stored;
	$w1b_seen['stalled'] = WPCPM_Students_Sync::progress()['stalled'] ?? null;
	$started             = WPCPM_Students_Sync::start();
	$w1b_seen['start']   = $started instanceof WP_Error ? $started->get_error_code() : $started;
	WPCPM_Students_Sync::cron_auto();
	$w1b_seen['phase']   = $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['phase'] ?? null;
	$state['record']['step']       = 'read';
	$state['record']['wait_until'] = time() + 60;
	return true;
};
WPCPM_Students_Sync::run_tick( 60 );
WPCPM_People_Fill::$script = null;
ck( 'before a record slice the tick lock is held for the closing time (the fill\'s and the tick\'s) and the run\'s touched is stored',
	array( $w1b_seen['lock_until'] >= time() + 600 + 120 - 2, $w1b_seen['touched'] >= time() - 2 ),
	array( true, true ) );
ck( 'during the slice the run is not read as stalled: a start that is no restart and the recurring start are refused, the run left at record',
	array( $w1b_seen['stalled'], $w1b_seen['start'], $w1b_seen['phase'] ),
	array( false, 'wpcpm_sync_running', 'record' ) );
ck( 'and the old run, back from its slice, stores its own state whole and books its next tick',
	array( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['phase'] ?? null, $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['started'] ?? null, $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['steps']['record'] ?? null, isset( $GLOBALS['cron'][ WPCPM_Students_Sync::CRON_TICK ] ) ),
	array( 'record', $w1b_old['started'], 3, true ) );

// A run at record whose tick lock ran out and whose fill does not wait: stalled, started over as today, the fill let go.
w1b_at_record( array( 'step' => 'apply', 'lock' => '' ), time() - 3000 );
stage_some();
$w1b_stalled = WPCPM_Students_Sync::progress()['stalled'] ?? null;
WPCPM_Students_Sync::cron_auto();
ck( 'a run at record, its tick lock run out and its fill not waiting: stalled, and the recurring start starts it over, the fill let go',
	array( $w1b_stalled, $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['phase'] ?? null, staged_names(), fill_calls( 'clear_stage' ) ),
	array( true, 'reports', array( 'wpcpm_people_stage_mentors_0' ), array( array( 'clear_stage', 'students' ) ) ) );

// A run at record whose fill waits, no tick lock held: not stalled, not started over.
$w1b_waiting = w1b_at_record( array( 'step' => 'read', 'wait_until' => time() + 200 ), time() - 3000 );
$w1b_stalled = WPCPM_Students_Sync::progress()['stalled'] ?? null;
$w1b_start   = WPCPM_Students_Sync::start();
WPCPM_Students_Sync::cron_auto();
ck( 'a run at record whose fill waits: not stalled; a start that is no restart and the recurring start are refused, the state untouched',
	array( $w1b_stalled, $w1b_start instanceof WP_Error ? $w1b_start->get_error_code() : $w1b_start, $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] === $w1b_waiting, fill_calls( 'clear_stage' ) ),
	array( false, 'wpcpm_sync_running', true, array() ) );
WPCPM_Students_Sync::start( false, false, true );
ck( 'a restart asked for by a person still starts it over, letting go of the fill',
	array( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['phase'] ?? null, fill_calls( 'clear_stage' ) ),
	array( 'reports', array( array( 'clear_stage', 'students' ) ) ) );

list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $kept_for_step;

echo "\n=== One address whose Students row and report row name different schools ===\n";

$kept_for_split = array( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] );
$split_a        = 'recINSTSPLITA0001';
$split_b        = 'recINSTSPLITB0001';
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ]['institutions'][ $split_a ] = 'Split School A';
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ]['institutions'][ $split_b ] = 'Split School B';

run_sync();
$split_before = (int) get_option( WPCPM_Students_Sync::OPT_REPORT )['stats']['conflicts'];

$lend = array(
	$fields['report_profile'] => 'https://profiles.wordpress.org/split-lender-example/',
	$fields['report_website'] => 'https://split-lender.example.test',
	$fields['report_team']    => array( 'recTEAM0000000001' ),
	$fields['report_hours']   => 42,
	$fields['report_mentor']  => array( 'recMENTOR00000001' ),
);
$answers = array( $fields['student_tutor'] => 'Row Tutor', $fields['student_study'] => 'Row Study', $fields['student_access'] => 'Row Access' );
$kept    = array( 'tutor' => 'Kept Tutor', 'field_of_study' => 'Kept Study', 'accessibility' => 'Kept Access' );
$s_split = student_row( 'Split Student', 'split@example.test', 'In Sensei', $split_a, '2026-08-03', array_merge( array( $fields['student_mentor'] => array( 'recMENTOR00000001' ) ), $answers ) );
$r_split = report_row( 'Split Student', 'split@example.test', 'In Sensei', $split_b, $lend );

// The split address already has an account, holding answers of its own.
$GLOBALS['users'][400] = array( 'login' => 'split-student', 'email' => 'split@example.test', 'name' => 'Split Student', 'roles' => array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['umeta'][400] = array( WPCPM_Students_Sync::META_RECORD_ID => $r_split, WPCPM_Students_Sync::META_ACTIVE => 1, WPCPM_Students_Sync::META_PROGRAM => $kept );

// The existing duplicate-address pair: its first Students row now carries answers, and its account answers of its own.
foreach ( $GLOBALS['airtable'][ $students_table ] as $n => $row ) {
	if ( $row['id'] === $ids['e'] ) {
		$GLOBALS['airtable'][ $students_table ][ $n ]['fields'] = array_merge( $row['fields'], $answers );
	}
}
$shared_id = user_id_for( 'shared@example.test' );
$GLOBALS['umeta'][ $shared_id ][ WPCPM_Students_Sync::META_PROGRAM ] = array_merge( (array) ( $GLOBALS['umeta'][ $shared_id ][ WPCPM_Students_Sync::META_PROGRAM ] ?? array() ), $kept );

$s_agree = student_row( 'Agreeing Student', 'agree@example.test', 'In Sensei', $split_a, '2026-08-03' );
$r_agree = report_row( 'Agreeing Student', 'agree@example.test', 'In Sensei', $split_a, $lend );
// Two Students rows that agree on one school, beside a report row that names another.
$s_pair_1 = student_row( 'Paired Split', 'paired-split@example.test', 'In Sensei', $split_a, '2026-08-03' );
$s_pair_2 = student_row( 'Paired Split (again)', 'paired-split@example.test', 'In Sensei', $split_a, '2026-08-03' );
$r_pair   = report_row( 'Paired Split', 'paired-split@example.test', 'In Sensei', $split_b, $lend );
$s_blank = student_row( 'Blank School Student', 'blank-school@example.test', 'In Sensei', '', '2026-08-03' );
$r_blank = report_row( 'Blank School Student', 'blank-school@example.test', 'In Sensei', $split_b );

run_sync();
$split_report = get_option( WPCPM_Students_Sync::OPT_REPORT );
$split_row    = WPCPM_Roster_Index::rows( $split_a )[ $s_split ] ?? array();
$agree_row    = WPCPM_Roster_Index::rows( $split_a )[ $s_agree ] ?? array();
$blank_row    = WPCPM_Roster_Index::unlinked()[ $s_blank ] ?? array();
$a            = account( 'split@example.test' );
$three        = static function ( $program ) {
	return array( $program['tutor'] ?? null, $program['field_of_study'] ?? null, $program['accessibility'] ?? null );
};

ck( 'the run finished', isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ), false );
ck( 'the split address gets an account', $a['id'] > 0, true );
ck( 'but no school stamped on it, and no source', array( $a['stamp'], $a['program']['institution_source'] ?? null ), array( '(absent)', '' ) );
ck( 'a conflict writes none of the Students row\'s tutor, field of study or accessibility needs onto the account: it keeps its own',
	$three( $a['program'] ), array( 'Kept Tutor', 'Kept Study', 'Kept Access' ) );
ck( 'nor does the duplicate-address conflict',
	array( $shared_id > 0, $three( account( 'shared@example.test' )['program'] ) ), array( true, array( 'Kept Tutor', 'Kept Study', 'Kept Access' ) ) );
ck( 'the conflict is counted once for each address', (int) $split_report['stats']['conflicts'] - $split_before, 2 );
ck( 'and named once, with the reason',
	substr_count( implode( "\n", $split_report['notices'] ), 'No institution recorded for Split Student: the Students table and the Students Reports table name different institutions for the same email.' ), 1 );
ck( 'the Students row is given neither the account nor the report',
	array( $split_row['user_id'] ?? null, $split_row['reports'] ?? null ), array( 0, array() ) );
ck( 'and nothing is lent to it from the report row',
	array( $split_row['username'] ?? null, $split_row['team'] ?? null, $split_row['website'] ?? null, $split_row['hours'] ?? null, $split_row['mentor_name'] ?? null ),
	array( '', '', '', '', '' ) );

$pair_rows = WPCPM_Roster_Index::rows( $split_a );
$p         = account( 'paired-split@example.test' );
ck( 'two Students rows that agree with each other beside a report row of another school are the same conflict: no stamp, no source, named',
	array( $p['stamp'], $p['program']['institution_source'] ?? null, substr_count( implode( "\n", $split_report['notices'] ), 'No institution recorded for Paired Split: the Students table and the Students Reports table name different institutions for the same email.' ) ),
	array( '(absent)', '', 1 ) );
ck( 'and neither row is given the account, the report or anything lent',
	array( $pair_rows[ $s_pair_1 ]['user_id'] ?? null, $pair_rows[ $s_pair_1 ]['reports'] ?? null, $pair_rows[ $s_pair_1 ]['username'] ?? null, $pair_rows[ $s_pair_2 ]['user_id'] ?? null, $pair_rows[ $s_pair_2 ]['reports'] ?? null, $pair_rows[ $s_pair_2 ]['hours'] ?? null ),
	array( 0, array(), '', 0, array(), '' ) );

$split_missed = array();
foreach ( (array) ( WPCPM_Roster_Index::counts()['reconciliation']['mentored_without_reports'] ?? array() ) as $entry ) { $split_missed[ $entry['students_record'] ] = $entry; }
ck( 'no split row is on the list of mentored rows the join missed, mentor or not',
	array( isset( $split_missed[ $s_split ] ), isset( $split_missed[ $s_pair_1 ] ), isset( $split_missed[ $s_pair_2 ] ) ), array( false, false, false ) );
ck( 'each split address is listed once, by name, on a list of its own, mentor or not',
	WPCPM_Roster_Index::counts()['reconciliation']['split_addresses'] ?? null,
	array(
		array( 'name' => 'Paired Split', 'institution' => $split_a, 'status' => 'In Sensei', 'students_record' => $s_pair_1, 'reports_record' => $r_pair, 'reports_institution' => $split_b ),
		array( 'name' => 'Split Student', 'institution' => $split_a, 'status' => 'In Sensei', 'students_record' => $s_split, 'reports_record' => $r_split, 'reports_institution' => $split_b ),
	) );

$a = account( 'agree@example.test' );
ck( 'a pair that agrees is stamped with the school, on the Students table\'s word', array( $a['stamp'], $a['program']['institution_source'] ?? null ), array( $split_a, 'students' ) );
ck( 'and its row is joined and lent to as before',
	array( $agree_row['user_id'] ?? null, $agree_row['reports'] ?? null, $agree_row['username'] ?? null, $agree_row['team'] ?? null, $agree_row['website'] ?? null, $agree_row['hours'] ?? null, $agree_row['mentor_name'] ?? null ),
	array( $a['id'], array( $r_agree ), 'split-lender-example', 'Polyglots', 'https://split-lender.example.test', '42', 'Mentor Example' ) );

$a = account( 'blank-school@example.test' );
ck( 'a Students row with no school beside a report with one leaves the account unstamped, as before', array( $a['stamp'], $a['program']['institution_source'] ?? null ), array( '(absent)', 'students' ) );
ck( 'and is joined as before', array( $blank_row['user_id'] ?? null, $blank_row['reports'] ?? null ), array( $a['id'], array( $r_blank ) ) );
ck( 'neither is named as a conflict',
	array( strpos( implode( "\n", $split_report['notices'] ), 'for Agreeing Student' ), strpos( implode( "\n", $split_report['notices'] ), 'for Blank School Student' ) ), array( false, false ) );

$GLOBALS['split_recon'] = WPCPM_Roster_Index::counts()['reconciliation'];

$GLOBALS['meta_writes'] = array();
list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $kept_for_split;

echo "\n=== The freeze of the record for the move (People R2) ===\n";

// Loaded here and not before: every check above ran with no freeze class, as the code ran before the freeze existed.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
if ( file_exists( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php' ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
}
ck( 'the freeze is loaded for the checks below', class_exists( 'WPCPM_People_Freeze' ), true );

list( $rec_freeze_loaded ) = recorded_run( null, $kept_before_runs );
ck( 'off and not frozen, with the freeze loaded: a whole run is today\'s run, write for write', $rec_freeze_loaded, $rec_pinned_today );

/** A new request: what the freeze's class keeps for the rest of one request (a freeze it saw afresh) is gone. */
function freeze_new_request() {
	if ( class_exists( 'WPCPM_People_Freeze', false ) && property_exists( 'WPCPM_People_Freeze', 'seen_fresh' ) ) {
		Closure::bind( static function () { self::$seen_fresh = null; }, null, 'WPCPM_People_Freeze' )();
	}
}

/**
 * Run one entry of the sync with the recording on, from the world before the runs, the record frozen since
 * Monday 28 December 2026, 00:05 UTC unless `$frozen` is false.
 *
 * @param callable $what   The entry.
 * @param array    $state  The run's state to start from; none when empty.
 * @param bool     $frozen Whether the freeze's option is there.
 * @return array{0: mixed, 1: string[]} What the entry answered, and each recorded entry as its op and first word.
 */
function freeze_rec( callable $what, array $state = array(), $frozen = true ) {
	freeze_new_request();
	list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $GLOBALS['kept_before_runs'];
	unset( $GLOBALS['on_read'], $GLOBALS['after_read'], $GLOBALS['after_write'] );

	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['auto_sync'] = true;
	$GLOBALS['cron'][ WPCPM_Students_Sync::CRON_AUTO ]       = 1798420000;

	if ( $frozen ) {
		$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
	}

	if ( array() !== $state ) {
		$GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] = $state;
		$GLOBALS['cron'][ WPCPM_Students_Sync::CRON_TICK ] = time() + 10;
	}

	$GLOBALS['rec_lock_seen'] = count( $GLOBALS['wpdb']->statements );
	$GLOBALS['rec']           = array();
	$answer                   = $what();

	rec_lock_statements();

	$recording      = $GLOBALS['rec'];
	$GLOBALS['rec'] = null;

	return array(
		$answer,
		array_map(
			static function ( $entry ) {
				return $entry[0] . ( isset( $entry[1] ) && is_string( $entry[1] ) ? ' ' . $entry[1] : '' );
			},
			$recording
		),
	);
}

/** Whether a recorded line is a request to Airtable or a write of what a run leaves for others to read. */
function freeze_outward( $line ) {
	return 0 === strpos( $line, 'airtable_' ) || 1 === preg_match( '/^update_option (wpcpm_students_report|wpcpm_students_last_sync|wpcpm_students_pending_from|wpcpm_roster_)/', $line );
}

$GLOBALS['kept_before_runs'] = $kept_before_runs;
$frozen_line                 = "The record is frozen for the move since Monday 28 December, 00:05\u{00A0}UTC, so this sync does not run.";
$ended_run                   = array(
	'delete_option ' . WPCPM_Students_Sync::OPT_STATE,
	'delete_option ' . WPCPM_Students_Sync::OPT_ERROR,
	'delete_option ' . WPCPM_Students_Sync::OPT_LOCK,
	'wp_clear_scheduled_hook ' . WPCPM_Students_Sync::CRON_TICK,
);
$going_state                 = array( 'phase' => 'reports', 'offset' => null, 'cursor' => 0, 'started' => time(), 'touched' => time(), 'steps' => array(), 'students' => array(), 'stats' => WPCPM_Students_Sync::empty_stats(), 'notices' => array() );
$stopped_state               = array_merge( $going_state, array( 'phase' => 'provision', 'guard' => array( 'read' => 0, 'linked' => 140 ) ) );

foreach ( array( 'start()' => array( false, false, false ), 'start() for the command line, accepted, as a restart' => array( true, true, true ) ) as $label => $args ) {
	list( $answer, $lines ) = freeze_rec( static function () use ( $args ) { return WPCPM_Students_Sync::start( ...$args ); } );
	ck( "frozen, {$label} answers wpcpm_people_frozen with the Sync tab's line, and the recording holds nothing: no request, no option, no cron, no lock",
		array( is_wp_error( $answer ) ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer, $lines, isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ) ),
		array( array( 'wpcpm_people_frozen', $frozen_line ), array(), false ) );
}

list( , $lines ) = freeze_rec( static function () { WPCPM_Students_Sync::run_tick( 60 ); } );
ck( 'frozen with no run, run_tick() records nothing', $lines, array() );
list( , $lines ) = freeze_rec( static function () { WPCPM_Students_Sync::cron_auto(); } );
ck( 'frozen with no run, cron_auto() records nothing and leaves the recurring event where it was', array( $lines, wp_next_scheduled( WPCPM_Students_Sync::CRON_AUTO ) ), array( array(), 1798420000 ) );

list( $answer, $lines ) = freeze_rec( static function () { return WPCPM_Students_Sync::accept(); }, $stopped_state );
ck( 'frozen, Run anyway on a stopped run answers false, writes nothing, and the run keeps its guard', array( $answer, $lines, $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ?? null ), array( false, array(), $stopped_state ) );
list( , $lines ) = freeze_rec( static function () { WPCPM_Students_Sync::run_tick( 60 ); WPCPM_Students_Sync::cron_auto(); }, $stopped_state );
ck( 'frozen, a stopped run is left as it is by a tick and by the recurring start: nothing recorded, its guard kept', array( $lines, $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ?? null ), array( array(), $stopped_state ) );
list( $answer, $lines ) = freeze_rec( static function () { return WPCPM_Students_Sync::accept(); }, $stopped_state, false );
ck( 'not frozen, Run anyway on a stopped run goes on as before', array( $answer, empty( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ]['guard'] ) ), array( true, true ) );

foreach ( array( 'a tick' => static function () { WPCPM_Students_Sync::run_tick( 60 ); }, 'the recurring start' => static function () { WPCPM_Students_Sync::cron_auto(); } ) as $label => $entry ) {
	list( , $lines ) = freeze_rec( $entry, $going_state );
	ck( "frozen, a run going when {$label} comes ends itself as a cancel ends it: its state, error, lock and tick gone, nothing read, nothing else written",
		array( $lines, isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ), wp_next_scheduled( WPCPM_Students_Sync::CRON_TICK ), WPCPM_Students_Sync::is_running() ),
		array( $ended_run, false, false, false ) );
}

// The freeze written in the moment between start()'s own check and its write of the state: the start goes on, and
// the tick it booked meets the freeze, ends the run and writes nothing.
list( $answer, $lines ) = freeze_rec(
	static function () {
		$GLOBALS['on_read'][ WPCPM_Students_Sync::OPT_STATE ] = static function () {
			$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
		};
		$started = WPCPM_Students_Sync::start();
		WPCPM_Students_Sync::run_tick( 60 );
		return $started;
	},
	array(),
	false
);
ck( 'the freeze written between start()\'s check and its state: the start was taken, its tick read nothing, wrote no output and left no run',
	array( $answer, array_values( array_filter( $lines, 'freeze_outward' ) ), isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ), wp_next_scheduled( WPCPM_Students_Sync::CRON_TICK ), WPCPM_Students_Sync::is_running(), array_slice( $lines, -4 ) ),
	array( true, array(), false, false, false, $ended_run ) );

// The freeze written while a run reads the Students table: the run is past every check at the top of an entry, and
// meets the freeze again before it writes its outputs, with people_shadow off (at its end) and on (at the end of
// provision): it ends itself and writes none of them.
foreach ( array( 'off' => false, 'on' => true ) as $label => $shadow ) {
	list( , $lines ) = freeze_rec(
		static function () use ( $shadow, $students_table ) {
			$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_shadow'] = $shadow;
			$GLOBALS['after_read'][ $students_table ] = static function () {
				$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
			};
			run_sync();
		},
		array(),
		false
	);
	ck( "people_shadow {$label}: the freeze written in the middle of a run: no output written, and no run left",
		array(
			array_values( array_filter( $lines, static function ( $l ) { return 1 === preg_match( '/^update_option (wpcpm_students_report|wpcpm_students_last_sync|wpcpm_students_pending_from|wpcpm_roster_)/', $l ); } ) ),
			isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ),
			wp_next_scheduled( WPCPM_Students_Sync::CRON_TICK ),
			WPCPM_Students_Sync::is_running(),
			$GLOBALS['run_crash'],
		),
		array( array(), false, false, false, '' ) );
}

// The same, in a request that keeps copies of the options, as a cron request running several events does: it read
// "not frozen" before the freeze another request wrote straight into the table. The tick and the recurring start read
// the freeze's row, so they meet it and end the run as they do under a freeze begun before the request.
$behind_back = static function ( callable $entry ) {
	return static function () use ( $entry ) {
		$GLOBALS['request_copies'] = true;
		$GLOBALS['ocache']         = array();
		WPCPM_People_Freeze::holds();
		$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
		try {
			$entry();
		} finally {
			$GLOBALS['request_copies'] = false;
			$GLOBALS['ocache']         = array();
		}
	};
};
foreach ( array( 'a tick' => static function () { WPCPM_Students_Sync::run_tick( 60 ); }, 'the recurring start' => static function () { WPCPM_Students_Sync::cron_auto(); } ) as $label => $entry ) {
	list( , $lines ) = freeze_rec( $behind_back( $entry ), $going_state, false );
	ck( "the freeze begun behind the back of a request that read \"not frozen\": a run going when {$label} comes ends itself as under a freeze begun before",
		array( $lines, isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ), wp_next_scheduled( WPCPM_Students_Sync::CRON_TICK ), WPCPM_Students_Sync::is_running() ),
		array( $ended_run, false, false, false ) );
}
// A tick that met the freeze through its fresh read, in a request that had read "not frozen": the request believes the
// freeze from then on, so the start that follows in it (what the command line runs and prints) refuses with the Sync
// tab's line, the freeze's own, and starts no run.
list( $answer, $lines ) = freeze_rec(
	static function () {
		$GLOBALS['request_copies'] = true;
		$GLOBALS['ocache']         = array();
		WPCPM_People_Freeze::holds();
		$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
		try {
			WPCPM_Students_Sync::run_tick( 60 );
			return WPCPM_Students_Sync::start();
		} finally {
			$GLOBALS['request_copies'] = false;
			$GLOBALS['ocache']         = array();
		}
	},
	$going_state,
	false
);
ck( 'after a tick met the freeze through its fresh read, the start in the same request answers the freeze\'s own line and starts nothing',
	array( is_wp_error( $answer ) ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer, $lines, isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ) ),
	array( array( 'wpcpm_people_frozen', $frozen_line ), $ended_run, false ) );

// The read of the freeze's row failing (a lock wait) when a tick comes to a run going: the tick ends the run as under a
// freeze, nothing read or written.
list( , $lines ) = freeze_rec(
	static function () {
		$GLOBALS['wpdb_fail_read'] = 'wpcpm_people_freeze';
		try {
			WPCPM_Students_Sync::run_tick( 60 );
		} finally {
			unset( $GLOBALS['wpdb_fail_read'] );
		}
	},
	$going_state,
	false
);
ck( 'the read of the freeze\'s row failing when a tick comes to a run going: the run ends itself as under a freeze, nothing read, nothing else written',
	array( $lines, isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ), WPCPM_Students_Sync::is_running() ),
	array( $ended_run, false, false ) );

// And while a run reads the Students table, in a request that read "not frozen" first: the run meets the freeze's row
// before it writes its outputs, ends itself and writes none of them.
list( , $lines ) = freeze_rec(
	static function () use ( $students_table ) {
		$GLOBALS['request_copies'] = true;
		$GLOBALS['ocache']         = array();
		WPCPM_People_Freeze::holds();
		$GLOBALS['after_read'][ $students_table ] = static function () {
			$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
		};
		try {
			run_sync();
		} finally {
			$GLOBALS['request_copies'] = false;
			$GLOBALS['ocache']         = array();
		}
	},
	array(),
	false
);
ck( 'the freeze written behind the back of a request in the middle of a run: no output written, and no run left',
	array(
		array_values( array_filter( $lines, static function ( $l ) { return 1 === preg_match( '/^update_option (wpcpm_students_report|wpcpm_students_last_sync|wpcpm_students_pending_from|wpcpm_roster_)/', $l ); } ) ),
		isset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ] ),
		WPCPM_Students_Sync::is_running(),
		$GLOBALS['run_crash'],
	),
	array( array(), false, false, '' ) );

// The owed step of a run already going when the freeze is written: a run meets the freeze at its tick and never
// reaches the step, so the step is run alone, on the four owing students of the retry step's checks and a state
// holding their rows. Every account's retry answers the freeze's refusal: the step stops at the first, with no
// notice, reads no row and leaves every debt as it was, for the first run after the freeze.
if ( ! function_exists( 'get_current_user_id' ) ) {
	// The freeze's sentence is written for the signed-in account: a run has none.
	function get_current_user_id() { return 0; }
}
$owed_step = new ReflectionMethod( 'WPCPM_Students_Sync', 'settle_owed_step' );
if ( PHP_VERSION_ID < 80100 ) {
	$owed_step->setAccessible( true );
}
$owed_step_run = static function ( $frozen ) use ( $owed_step, $step_world_owing, $step_ids, $step_rows ) {
	freeze_new_request();
	list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $step_world_owing;
	unset( $GLOBALS['on_read'], $GLOBALS['after_read'], $GLOBALS['after_write'], $GLOBALS['transport_on'], $GLOBALS['throw_on'] );
	if ( $frozen ) {
		$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
	}
	$state = array( 'students' => array(), 'rows' => array(), 'notices' => array() );
	$debts = array();
	foreach ( $step_ids as $name => $id ) {
		$state['students'][]                  = array( 'record_id' => (string) $GLOBALS['umeta'][ $id ][ WPCPM_Students_Sync::META_RECORD_ID ], 'name' => "$name Stepper" );
		$state['rows'][ $step_rows[ $name ] ] = array( 'user_id' => $id, 'status' => 'In Sensei' );
		$debts[ $name ]                       = $GLOBALS['umeta'][ $id ][ WPCPM_Student_Graduation::META_OWED ];
	}
	// One row refused, so a step that goes on writes that row's notice.
	$GLOBALS['transport_on'] = array( $step_rows['Abe'] => new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 422): INVALID_VALUE_FOR_COLUMN', array( 'status' => 422, 'error_type' => 'INVALID_VALUE_FOR_COLUMN' ) ) );
	$GLOBALS['fetches']      = array();
	$owed_step->invokeArgs( null, array( &$state ) );
	unset( $GLOBALS['transport_on'] );
	$after = array();
	foreach ( $step_ids as $name => $id ) {
		$after[ $name ] = $GLOBALS['umeta'][ $id ][ WPCPM_Student_Graduation::META_OWED ] ?? '(absent)';
	}
	return array( $state['notices'], $GLOBALS['fetches'], $after === $debts, $after );
};
$owed_frozen = $owed_step_run( true );
ck( 'frozen, the owed step stops at the freeze\'s answer: no notice, no row read, and every debt as it was, its tried time with it',
	array( $owed_frozen[0], $owed_frozen[1], $owed_frozen[2] ),
	array( array(), array(), true ) );
$owed_free = $owed_step_run( false );
ck( 'and not frozen, the same step reads the rows, writes the refused row\'s notice, and settles the others',
	array( count( $owed_free[0] ), count( $owed_free[1] ) > 0, is_array( $owed_free[3]['Abe'] ), array( $owed_free[3]['Bea'], $owed_free[3]['Cal'], $owed_free[3]['Dot'] ) ),
	array( 1, true, true, array( '(absent)', '(absent)', '(absent)' ) ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );

// The step in a request that keeps copies of the options, as a real one does: it read "not frozen" once, and the freeze
// begun by another request is a write straight into the table. The step asks the freeze afresh before each account,
// so it stops at the first account after the freeze began. Each account's stamp (its Students Reports ID, the first
// thing the step reads of it) is counted, and the reads of the freeze's option.
$owed_order = array_values( $step_ids );
sort( $owed_order );
/**
 * Run the step, the freeze written behind the request's back when the step reads the stamp of the account `$at` (1 for
 * the first), 0 for a freeze held from the start, null for none.
 *
 * @return array{0: string[], 1: int[], 2: string[], 3: int, 4: array, 5: bool}
 *         The notices, the stamp's reads per account in the step's order, the records written, the reads of the
 *         freeze's row,
 *         each account's debt after in the step's order, and whether the request read "not frozen" first.
 */
$owed_fresh_run = static function ( $at ) use ( $owed_step, $step_world_owing, $owed_order, $step_ids, $step_rows ) {
	freeze_new_request();
	list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $step_world_owing;
	unset( $GLOBALS['on_read'], $GLOBALS['after_read'], $GLOBALS['after_write'], $GLOBALS['transport_on'], $GLOBALS['throw_on'] );
	$GLOBALS['request_copies'] = true;
	$GLOBALS['ocache']         = array();
	if ( 0 === $at ) {
		$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
	}
	// The request read the freeze once already, as a run's tick does at its top.
	$read_first                = WPCPM_People_Freeze::holds();
	$GLOBALS['option_reads']   = array();
	$sent_before               = count( $GLOBALS['wpdb']->statements );
	$GLOBALS['meta_reads']     = array();
	$GLOBALS['writes']         = array();
	$GLOBALS['fetches']        = array();
	$GLOBALS['on_meta_read']   = null;
	if ( null !== $at && $at > 0 ) {
		$behind                  = $owed_order[ $at - 1 ];
		$GLOBALS['on_meta_read'] = static function ( $id, $key ) use ( $behind ) {
			if ( $behind === $id && WPCPM_Students_Sync::META_RECORD_ID === $key ) {
				$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
				$GLOBALS['on_meta_read']                = null;
			}
		};
	}
	$state = array( 'students' => array(), 'rows' => array(), 'notices' => array() );
	foreach ( $step_ids as $name => $id ) {
		$state['students'][]                  = array( 'record_id' => (string) $GLOBALS['umeta'][ $id ][ WPCPM_Students_Sync::META_RECORD_ID ], 'name' => "$name Stepper" );
		$state['rows'][ $step_rows[ $name ] ] = array( 'user_id' => $id, 'status' => 'In Sensei' );
	}
	$owed_step->invokeArgs( null, array( &$state ) );
	$GLOBALS['on_meta_read']   = null;
	$GLOBALS['request_copies'] = false;
	$stamps                    = array();
	$debts                     = array();
	foreach ( $owed_order as $id ) {
		$stamps[] = $GLOBALS['meta_reads'][ $id ][ WPCPM_Students_Sync::META_RECORD_ID ] ?? 0;
		$debts[]  = $GLOBALS['umeta'][ $id ][ WPCPM_Student_Graduation::META_OWED ] ?? '(absent)';
	}
	$written = array();
	foreach ( $GLOBALS['writes'] as $w ) {
		foreach ( $w['records'] as $r ) {
			$written[] = $r['id'];
		}
	}
	$freeze_reads = count( array_keys( array_slice( $GLOBALS['wpdb']->statements, $sent_before ), "SELECT option_value FROM wp_options WHERE option_name = 'wpcpm_people_freeze'", true ) );
	return array( $state['notices'], $stamps, $written, $freeze_reads, $debts, $read_first );
};
$owed_rows_in_order  = array();
$owed_debts_as_were  = array();
foreach ( $owed_order as $owed_id ) {
	$owed_rows_in_order[] = $step_rows[ array_search( $owed_id, $step_ids, true ) ];
	$owed_debts_as_were[] = $step_world_owing[2][ $owed_id ][ WPCPM_Student_Graduation::META_OWED ];
}
$owed_none = $owed_fresh_run( null );
ck( 'never frozen, the step asks the freeze once an account, reads each account\'s stamp, writes every row and settles every debt, with no notice',
	array( $owed_none[0], min( $owed_none[1] ) > 0, $owed_none[2], $owed_none[3], $owed_none[4], $owed_none[5] ),
	array( array(), true, $owed_rows_in_order, 4, array( '(absent)', '(absent)', '(absent)', '(absent)' ), false ) );
$owed_behind = $owed_fresh_run( 2 );
ck( 'the freeze begun behind the request\'s back while it settled the second account: the third and later are not read, nothing is written for them, no notice, and their debts stay as they were',
	array( $owed_behind[0], $owed_behind[1], $owed_behind[2], $owed_behind[3], $owed_behind[4], $owed_behind[5] ),
	array( array(), array( $owed_none[1][0], $owed_none[1][1], 0, 0 ), array_slice( $owed_rows_in_order, 0, 2 ), 3, array( '(absent)', '(absent)', $owed_debts_as_were[2], $owed_debts_as_were[3] ), false ) );
$owed_start = $owed_fresh_run( 0 );
ck( 'a freeze held from the start: the step asks once and stops, before any account\'s stamp is read; nothing written, no notice, every debt as it was',
	array( $owed_start[0], $owed_start[1], $owed_start[2], $owed_start[3], $owed_start[4], $owed_start[5] ),
	array( array(), array( 0, 0, 0, 0 ), array(), 1, $owed_debts_as_were, true ) );
$GLOBALS['wpdb_fail_read'] = 'wpcpm_people_freeze';
$owed_failing              = $owed_fresh_run( null );
unset( $GLOBALS['wpdb_fail_read'] );
ck( 'the read of the freeze\'s row failing (a lock wait): the step stops as under a freeze, before any account\'s stamp is read; nothing written, no notice, every debt as it was',
	array( $owed_failing[0], $owed_failing[1], $owed_failing[2], $owed_failing[3], $owed_failing[4] ),
	array( array(), array( 0, 0, 0, 0 ), array(), 1, $owed_debts_as_were ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
$GLOBALS['ocache']     = array();
$GLOBALS['meta_reads'] = array();

list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $kept_before_runs;
freeze_new_request();

echo "\n=== A Students row's key, tested as an enrollment's key ===\n";

// The Students pass places a row by its record ID read through WPCPM_People_Keys::is_enrollment_key(): a padded ID is
// placed under the ID itself, as before, and an `enr` key, which the Students table never sends, is placed too, where
// the record-ID test placed none.
unset( $GLOBALS['on_read'], $GLOBALS['after_read'], $GLOBALS['after_write'] );
$GLOBALS['airtable'][ $students_table ][] = array( 'id' => 'recSTU0000000001A ', 'fields' => array( $fields['student_record_name'] => 'Padded Key', $fields['student_email'] => 'padded-key@example.org', $fields['student_status'] => 'Graduate' ) );
$GLOBALS['airtable'][ $students_table ][] = array( 'id' => 'enrSTU0000000001A', 'fields' => array( $fields['student_record_name'] => 'Site Key', $fields['student_email'] => 'site-key@example.org', $fields['student_status'] => 'Graduate' ) );
run_sync();
$keyed_rows = array();
foreach ( $GLOBALS['states'] as $state ) {
	if ( 'provision' === ( $state['phase'] ?? '' ) && ! empty( $state['rows'] ) ) {
		$keyed_rows = $state['rows'];
		break;
	}
}
ck( 'a Students row whose ID carries a trailing space is placed under the ID, as before',
	array( isset( $keyed_rows['recSTU0000000001A'] ), $keyed_rows['recSTU0000000001A']['record_id'] ?? null, isset( $keyed_rows['recSTU0000000001A '] ) ),
	array( true, 'recSTU0000000001A', false ) );
ck( 'a Students row whose ID is an enrollment key is placed, where the record-ID test placed none', array( isset( $keyed_rows['enrSTU0000000001A'] ), $keyed_rows['enrSTU0000000001A']['name'] ?? null ), array( true, 'Site Key' ) );

list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $kept_before_runs;
freeze_new_request();

echo "\n=== The way back: an account kept by its stamp ===\n";

/**
 * Two departed students, linked to records this read does not hold: account 72, stamped by the way back
 * (`wpcpm_people_kept`), and account 75, not stamped. The revoke step run alone, as the tick runs it.
 */
function way_back_world() {
	$GLOBALS['users'] = array(
		72 => array( 'login' => 'student-seventytwo', 'email' => 'seventytwo@example.org', 'name' => 'Student Seventytwo', 'roles' => array( WPCPM_Roles::ROLE_STUDENT ) ),
		75 => array( 'login' => 'student-seventyfive', 'email' => 'seventyfive@example.org', 'name' => 'Student Seventyfive', 'roles' => array( WPCPM_Roles::ROLE_STUDENT ) ),
	);
	$GLOBALS['umeta'] = array(
		72 => array(
			WPCPM_Students_Sync::META_RECORD_ID   => 'recIMPORTED000072',
			WPCPM_Students_Sync::META_ACTIVE      => 1,
			WPCPM_Students_Sync::META_INSTITUTION => 'recINSTLICEO00001',
			'wpcpm_people_kept'                   => 1798420500,
		),
		75 => array(
			WPCPM_Students_Sync::META_RECORD_ID   => 'recIMPORTED000075',
			WPCPM_Students_Sync::META_ACTIVE      => 1,
			WPCPM_Students_Sync::META_INSTITUTION => 'recINSTLICEO00001',
		),
	);
	$GLOBALS['meta_writes'] = array();
}

/** The revoke step over a read that holds neither account; its state after. */
function way_back_revoke() {
	$revoke = Closure::bind(
		static function ( array $state, array $settings ) {
			self::revoke_departed( $state, $settings );

			return $state;
		},
		null,
		'WPCPM_Students_Sync'
	);

	return $revoke( array( 'students' => array( array( 'record_id' => 'recSTILLHERE00001' ) ), 'stats' => array( 'revoked' => 0 ), 'notices' => array() ), array( 'student_on_inactive' => 'revoke' ) );
}

if ( ! class_exists( 'WPCPM_People_Switch', false ) ) {
	way_back_world();
	$unloaded = way_back_revoke();
	ck( 'with the switch\'s class not loaded no account is kept: the stamped one loses its role, its flag and its school as any other, and no notice',
		array( $GLOBALS['users'][72]['roles'], (int) get_user_meta( 72, WPCPM_Students_Sync::META_ACTIVE, true ), get_user_meta( 72, WPCPM_Students_Sync::META_INSTITUTION, true ), $unloaded['notices'], $unloaded['stats']['revoked'] ),
		array( array( 'subscriber' ), 0, '', array(), 2 ) );
	require_once __DIR__ . '/../includes/modules/class-wpcpm-people-switch.php';
}

way_back_world();
$kept_run = way_back_revoke();
ck( 'stamped and not in the read set: the Student role, the active flag and the school stay, and nothing is written for it',
	array( $GLOBALS['users'][72]['roles'], (int) get_user_meta( 72, WPCPM_Students_Sync::META_ACTIVE, true ), get_user_meta( 72, WPCPM_Students_Sync::META_INSTITUTION, true ), array_values( array_filter( $GLOBALS['meta_writes'], static function ( $w ) { return 72 === $w[1]; } ) ) ),
	array( array( WPCPM_Roles::ROLE_STUDENT ), 1, 'recINSTLICEO00001', array() ) );
ck( 'one notice names it by its login, and no count is added to the report',
	array( $kept_run['notices'], $kept_run['stats'] ),
	array( array( '"student-seventytwo" kept: changed on the site after the move.' ), array( 'revoked' => 1 ) ) );
ck( 'not stamped and not in the read set: the role goes as today', array( $GLOBALS['users'][75]['roles'], (int) get_user_meta( 75, WPCPM_Students_Sync::META_ACTIVE, true ), get_user_meta( 75, WPCPM_Students_Sync::META_INSTITUTION, true ) ), array( array( 'subscriber' ), 0, '' ) );

list( $GLOBALS['airtable'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['cron'] ) = $kept_before_runs;
freeze_new_request();

printf( "\n%s (%d checks)\n", $fail ? sprintf( '%d FAILURE(S)', $fail ) : 'ALL PASS', $total );
exit( $fail ? 1 : 0 );
