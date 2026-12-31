<?php
/**
 * WPCPM_People_Freeze: the freeze of the students' and mentors' record for the move (design 8.2, decision 32).
 *
 * - `holds()` is the option alone: the until time is what people are told, and nothing lifts the freeze when it
 *   passes, so a clock past it still holds and still draws the card's line.
 * - `on()` refuses in its order, each refusal writing nothing: the site keeping the record already, before the time
 *   is read; a time that is missing, unreadable or past; a sync running (the students' first, then the mentors'),
 *   with the length of that sync's last run, and never a start or a cancel of it; while frozen, a second move or one
 *   of more than 30 minutes. A first move within 30 minutes rewrites the time and writes no history row.
 * - `off()` ends it for one of three reasons; while nothing is frozen it writes nothing.
 * - One history row at each start and end, on the program; a refused row undoes the write.
 * - The sentences, letter for letter, each time in UTC, and the account's own zone first where it chose one.
 *
 * The options, the accounts' meta and the settings are stood in; the audit is the real one, on post stand-ins as
 * bin/test-audit.php has them; the two syncs and the Mentors module are stood in whole when they are not loaded, each
 * call to them kept. The clock is held at Monday 28 December 2026, 00:00 UTC.
 *
 * Run from the plugin root:  php bin/test-people-freeze.php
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
define( 'DAY_IN_SECONDS', 86400 );

class WP_Error {
	public $code;
	public $message;
	public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $t ) { return $t instanceof WP_Error; }
class WP_Post {
	public $ID; public $post_type; public $post_status; public $post_author; public $post_content; public $post_title; public $post_date_gmt;
	public function __construct( array $a ) { foreach ( $a as $k => $v ) { $this->$k = $v; } }
}
class WP_User {
	public $ID = 0;
	public function __construct( $id ) { $this->ID = (int) $id; }
}

function __( $t, $d = null ) { return $t; }
function _n( $single, $plural, $n, $d = null ) { return 1 === (int) $n ? $single : $plural; }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function sanitize_text_field( $t ) { return trim( strip_tags( (string) $t ) ); }
function sanitize_textarea_field( $t ) { return trim( strip_tags( (string) $t ) ); }
function absint( $n ) { return abs( (int) $n ); }
// Core's wp_date() in English: the format on the zone given, else on the site's (UTC here).
function wp_date( $format, $time = null, $zone = null ) {
	$date = new DateTime( '@' . ( null === $time ? time() : (int) $time ) );
	$date->setTimezone( $zone instanceof DateTimeZone ? $zone : new DateTimeZone( 'UTC' ) );
	return $date->format( (string) $format );
}
function wp_timezone_string() { return 'UTC'; }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function add_action() {}
function register_post_type() {}
function get_current_user_id() { return isset( $GLOBALS['signed_in'] ) ? (int) $GLOBALS['signed_in'] : 0; }

// Every write the freeze can make, in order: an option, a history row.
$GLOBALS['writes'] = array();

/**
 * The options table (`$GLOBALS['opts']`, each value as PHP holds it), and the object cache as WordPress keeps it: per
 * request a copy (`$GLOBALS['local'][ request ]`, the request now running in `$GLOBALS['req']`) that a get answers
 * from first (unless forced, with a persistent store), and, with a persistent object cache (`$GLOBALS['persistent']`), one store every request
 * shares (`$GLOBALS['shared']`), which a set writes and a forced or missed get reads. An option once read is answered
 * from the copy, and one read while absent from the list of options known absent (`notoptions`), until this request
 * writes it. A write straight into `$GLOBALS['opts']` is another request's with no persistent cache; with one, another
 * request writes through `as_request()`. Each cache call is counted (`$GLOBALS['cache_calls']`), and each read that
 * reaches the table (`$GLOBALS['option_reads']`, and the statements `$wpdb` is sent). A check can make the delete of an
 * option fail (`$GLOBALS['delete_fails']`), as a refused query does, the copy kept, and play another request in the
 * moment before it (`$GLOBALS['before_delete']`).
 */
$GLOBALS['opts']          = array();
$GLOBALS['local']         = array();
$GLOBALS['shared']        = array();
$GLOBALS['persistent']    = false;
$GLOBALS['req']           = 'A';
$GLOBALS['cache_calls']   = 0;
$GLOBALS['option_reads']  = array();
$GLOBALS['delete_fails']  = array();
$GLOBALS['before_delete'] = null;
function wp_cache_get( $k, $g = '', $force = false, &$found = null ) {
	++$GLOBALS['cache_calls'];
	$key   = $g . ':' . $k;
	$local = $GLOBALS['local'][ $GLOBALS['req'] ] ?? array();
	// Core's own cache, with no store beyond the request, answers a forced get from the request's copy too.
	if ( ( ! $force || ! $GLOBALS['persistent'] ) && array_key_exists( $key, $local ) ) {
		$found = true;
		return $local[ $key ];
	}
	if ( $GLOBALS['persistent'] && array_key_exists( $key, $GLOBALS['shared'] ) ) {
		$found                                       = true;
		$GLOBALS['local'][ $GLOBALS['req'] ][ $key ] = $GLOBALS['shared'][ $key ];
		return $GLOBALS['shared'][ $key ];
	}
	$found = false;
	return false;
}
function wp_cache_set( $k, $v, $g = '', $e = 0 ) {
	++$GLOBALS['cache_calls'];
	$GLOBALS['local'][ $GLOBALS['req'] ][ $g . ':' . $k ] = $v;
	if ( $GLOBALS['persistent'] ) {
		$GLOBALS['shared'][ $g . ':' . $k ] = $v;
	}
	return true;
}
function wp_cache_delete( $k, $g = '' ) {
	++$GLOBALS['cache_calls'];
	unset( $GLOBALS['local'][ $GLOBALS['req'] ][ $g . ':' . $k ], $GLOBALS['shared'][ $g . ':' . $k ] );
	return true;
}
/** Run what another request does, with its own copy of the cache. */
function as_request( $request, callable $what ) {
	$was            = $GLOBALS['req'];
	$GLOBALS['req'] = $request;
	$out            = $what();
	$GLOBALS['req'] = $was;
	return $out;
}
/** Drop an option's name from the list of options known absent, as core does when it writes one. */
function freeze_known_present( $k ) {
	$absent = wp_cache_get( 'notoptions', 'options' );
	if ( is_array( $absent ) && isset( $absent[ $k ] ) ) {
		unset( $absent[ $k ] );
		wp_cache_set( 'notoptions', $absent, 'options' );
	}
}
function maybe_serialize( $v ) { return is_array( $v ) || is_object( $v ) ? serialize( $v ) : $v; }
function maybe_unserialize( $v ) {
	if ( ! is_string( $v ) || 1 !== preg_match( '/^(a|O|s|i|b|d|N):/', $v ) ) {
		return $v;
	}
	$read = @unserialize( $v ); // phpcs:ignore
	return false === $read && 'b:0;' !== $v ? $v : $read;
}
function get_option( $k, $d = false ) {
	$absent = wp_cache_get( 'notoptions', 'options' );
	if ( is_array( $absent ) && isset( $absent[ $k ] ) ) {
		return $d;
	}
	$all = wp_cache_get( 'alloptions', 'options' );
	if ( is_array( $all ) && array_key_exists( $k, $all ) ) {
		return $all[ $k ];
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
function update_option( $k, $v, $a = null ) {
	$GLOBALS['writes'][]   = array( 'option', $k, $a );
	$GLOBALS['opts'][ $k ] = $v;
	wp_cache_set( $k, $v, 'options' );
	freeze_known_present( $k );
	return true;
}
function add_option( $k, $v, $d = '', $a = null ) {
	if ( array_key_exists( $k, $GLOBALS['opts'] ) ) {
		return false;
	}
	$GLOBALS['writes'][]   = array( 'option', $k, $a );
	$GLOBALS['opts'][ $k ] = $v;
	wp_cache_set( $k, $v, 'options' );
	freeze_known_present( $k );
	return true;
}
function delete_option( $k ) {
	if ( is_callable( $GLOBALS['before_delete'] ) ) {
		$then                     = $GLOBALS['before_delete'];
		$GLOBALS['before_delete'] = null;
		$then();
	}
	if ( ! empty( $GLOBALS['delete_fails'][ $k ] ) || ! array_key_exists( $k, $GLOBALS['opts'] ) ) {
		$GLOBALS['writes'][] = array( 'delete refused', $k );
		return false;
	}
	$GLOBALS['writes'][] = array( 'delete', $k );
	unset( $GLOBALS['opts'][ $k ] );
	wp_cache_delete( $k, 'options' );
	$absent       = wp_cache_get( 'notoptions', 'options' );
	$absent       = is_array( $absent ) ? $absent : array();
	$absent[ $k ] = true;
	wp_cache_set( 'notoptions', $absent, 'options' );
	return true;
}
/**
 * The database, as far as a read of one option's row reaches it: each statement kept, the value as stored. As wpdb's
 * own, each query first clears the error the last one left (`last_error`); a check can make the read of one option
 * fail (`$fail_read`, its name), as a lock wait or a deadlock does: no value, and the reason in `last_error`.
 */
class Freeze_Test_Wpdb {
	public $options    = 'wp_options';
	public $statements = array();
	public $unmodeled  = array();
	public $last_error = '';
	public $fail_read  = '';
	public function prepare( $query, ...$args ) {
		$i = 0;
		return preg_replace_callback( '/%s/', function () use ( &$i, $args ) { return "'" . addslashes( (string) $args[ $i++ ] ) . "'"; }, $query );
	}
	public function get_var( $sql ) {
		$this->statements[] = (string) $sql;
		$this->last_error   = '';
		if ( preg_match( "/^SELECT option_value FROM wp_options WHERE option_name = '([^']*)'$/", (string) $sql, $m ) ) {
			if ( '' !== $this->fail_read && $this->fail_read === $m[1] ) {
				$this->last_error = 'Lock wait timeout exceeded; try restarting transaction';
				return null;
			}
			return array_key_exists( $m[1], $GLOBALS['opts'] ) ? (string) maybe_serialize( $GLOBALS['opts'][ $m[1] ] ) : null;
		}
		$this->unmodeled[] = (string) $sql;
		return null;
	}
}
$GLOBALS['wpdb'] = new Freeze_Test_Wpdb();

// The accounts' meta: the zone an account chose to read times in.
$GLOBALS['umeta'] = array();
function get_user_meta( $id, $k, $single = false ) { return isset( $GLOBALS['umeta'][ (int) $id ][ $k ] ) ? $GLOBALS['umeta'][ (int) $id ][ $k ] : ''; }

// The posts the audit writes its rows as; a check can refuse the next row (`$GLOBALS['refuse_row']`).
$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();
$GLOBALS['next']  = 100;
function wp_insert_post( array $a, $wp_error = false ) {
	if ( ! empty( $GLOBALS['refuse_row'] ) ) {
		return new WP_Error( 'db_insert_error', 'Could not insert post into the database.' );
	}
	$id                      = $GLOBALS['next']++;
	$a                       = stripslashes_deep( $a );
	$a['ID']                 = $id;
	$GLOBALS['posts'][ $id ] = new WP_Post( $a );
	$GLOBALS['writes'][]     = array( 'row', $id );
	return $id;
}

// As core's update: the fields given set on the post already there, unslashed as the insert unslashes them; its ID,
// or 0 for none. Since eraser fix 7 a history row's words are written by one, after the key that lists the row.
function wp_update_post( $postarr, $wp_error = false ) {
	$id = (int) ( $postarr['ID'] ?? 0 );
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) { return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0; }
	foreach ( array( 'post_title', 'post_content', 'post_status' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) { $GLOBALS['posts'][ $id ]->$field = stripslashes( (string) $postarr[ $field ] ); }
	}
	return $id;
}
function update_post_meta( $id, $k, $v ) { $GLOBALS['pmeta'][ $id ][ $k ] = stripslashes_deep( $v ); return true; }
function get_post_meta( $id, $k, $single = false ) { return isset( $GLOBALS['pmeta'][ $id ][ $k ] ) ? $GLOBALS['pmeta'][ $id ][ $k ] : ''; }
function wp_slash( $v ) { if ( is_array( $v ) ) { return array_map( 'wp_slash', $v ); } return is_string( $v ) ? addslashes( $v ) : $v; }
function stripslashes_deep( $v ) { return is_array( $v ) ? array_map( 'stripslashes_deep', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }

/** The settings, as far as `WPCPM_People::on_site()` reads them. */
class WPCPM_Settings {
	public static function get_value( $key, $fallback = null ) { return array_key_exists( $key, $GLOBALS['settings'] ) ? $GLOBALS['settings'][ $key ] : $fallback; }
}
$GLOBALS['settings'] = array();

/**
 * The two syncs, stood in whole: whether each is running, as a check sets it, and the report of its last run. Every
 * call to them is kept, so a check sees that the freeze asked whether each runs and did nothing else to it.
 */
$GLOBALS['sync_calls'] = array();
$GLOBALS['running']    = array( 'students' => false, 'mentors' => false );
if ( ! class_exists( 'WPCPM_Students_Sync' ) ) {
	class WPCPM_Students_Sync {
		const OPT_REPORT = 'wpcpm_students_report';
		public static function is_running() { $GLOBALS['sync_calls'][] = 'students:is_running'; return $GLOBALS['running']['students']; }
		public static function __callStatic( $name, $args ) { $GLOBALS['sync_calls'][] = 'students:' . $name; return null; }
	}
}
if ( ! class_exists( 'WPCPM_Mentors_Sync' ) ) {
	class WPCPM_Mentors_Sync {
		const OPT_REPORT = 'wpcpm_mentors_report';
		public static function is_running() { $GLOBALS['sync_calls'][] = 'mentors:is_running'; return $GLOBALS['running']['mentors']; }
		public static function __callStatic( $name, $args ) { $GLOBALS['sync_calls'][] = 'mentors:' . $name; return null; }
	}
}
/**
 * A school's import, stood in whole (this suite does not load it): whether one is running, each ask answered from a
 * list a check sets (false once the list is used up), and each ask kept.
 */
$GLOBALS['import_answers'] = array();
$GLOBALS['import_calls']   = 0;
if ( ! class_exists( 'WPCPM_Institution_Create' ) ) {
	class WPCPM_Institution_Create {
		public static function running() {
			++$GLOBALS['import_calls'];
			return array() === $GLOBALS['import_answers'] ? false : (bool) array_shift( $GLOBALS['import_answers'] );
		}
	}
}
// The Mentors module's way of writing a run's length, as its own (bin/test-mentors-screen.php draws the real one).
if ( ! class_exists( 'WPCPM_Mentors' ) ) {
	class WPCPM_Mentors {
		public static function format_duration( $seconds ) {
			$seconds = max( 0, (int) $seconds );
			if ( $seconds >= HOUR_IN_SECONDS ) {
				return sprintf( '%d:%02d:%02d', intdiv( $seconds, HOUR_IN_SECONDS ), intdiv( $seconds % HOUR_IN_SECONDS, MINUTE_IN_SECONDS ), $seconds % MINUTE_IN_SECONDS );
			}
			return sprintf( '%d:%02d', intdiv( $seconds, MINUTE_IN_SECONDS ), $seconds % MINUTE_IN_SECONDS );
		}
	}
}

require_once __DIR__ . '/../includes/modules/class-wpcpm-institution-audit.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-mentor-availability.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-move-card.php';

// Loaded only when it is there, so that before the class exists its checks fail as checks.
$freeze_file = __DIR__ . '/../includes/modules/class-wpcpm-people-freeze.php';
if ( file_exists( $freeze_file ) ) {
	require_once $freeze_file;
}

$fail   = 0;
$checks = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $checks;
	++$checks;
	if ( $actual === $expected ) { echo "ok   $label\n"; return; }
	++$fail;
	echo "FAIL $label\n  expected: " . var_export( $expected, true ) . "\n  actual:   " . var_export( $actual, true ) . "\n";
}

$loaded = class_exists( 'WPCPM_People_Freeze' );
ck( 'the class is there, with its option and the most an until time moves', $loaded ? array( WPCPM_People_Freeze::OPT, WPCPM_People_Freeze::MOVE_MAX ) : null, array( 'wpcpm_people_freeze', 1800 ) );
if ( ! $loaded ) {
	echo "\n$fail of $checks checks FAILED\n";
	exit( 1 );
}

// Monday 28 December 2026, 00:00 UTC; 02:00 is 1798423200.
$GLOBALS['now']              = 1798416000;
WPCPM_People_Freeze::$clock = static function () {
	return $GLOBALS['now'];
};

/** Start a check from a known site: not frozen, off, no sync running, no rows, an empty log. */
function fresh( array $opts = array() ) {
	$GLOBALS['opts']          = $opts;
	$GLOBALS['local']         = array();
	$GLOBALS['shared']        = array();
	$GLOBALS['persistent']    = false;
	$GLOBALS['req']           = 'A';
	$GLOBALS['cache_calls']   = 0;
	$GLOBALS['option_reads']  = array();
	$GLOBALS['delete_fails']  = array();
	$GLOBALS['before_delete'] = null;
	$GLOBALS['wpdb']          = new Freeze_Test_Wpdb();
	$GLOBALS['settings']      = array();
	$GLOBALS['posts']      = array();
	$GLOBALS['pmeta']      = array();
	$GLOBALS['writes']     = array();
	$GLOBALS['refuse_row'] = false;
	$GLOBALS['running']    = array( 'students' => false, 'mentors' => false );
	$GLOBALS['sync_calls'] = array();
	$GLOBALS['now']        = 1798416000;

	$GLOBALS['import_answers'] = array();
	$GLOBALS['import_calls']   = 0;

	// A new request: what the class keeps for the rest of one request (a freeze it saw afresh) is gone.
	if ( class_exists( 'WPCPM_People_Freeze' ) && property_exists( 'WPCPM_People_Freeze', 'seen_fresh' ) ) {
		Closure::bind( static function () { self::$seen_fresh = null; }, null, 'WPCPM_People_Freeze' )();
	}
}

/** The history rows on the program, each as its kind, ground, evidence, actor, data and message. */
function program_rows() {
	$rows = array();
	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( 'program' !== get_post_meta( $id, WPCPM_Institution_Audit::META_PROGRAM, true ) ) {
			continue;
		}
		$rows[] = array(
			'kind'     => get_post_meta( $id, WPCPM_Institution_Audit::META_KIND, true ),
			'ground'   => get_post_meta( $id, WPCPM_Institution_Audit::META_GROUND, true ),
			'evidence' => get_post_meta( $id, WPCPM_Institution_Audit::META_EVIDENCE, true ),
			'actor'    => (int) get_post_meta( $id, WPCPM_Institution_Audit::META_ACTOR, true ),
			'data'     => get_post_meta( $id, WPCPM_Institution_Audit::META_DATA, true ),
			'message'  => $post->post_content,
		);
	}
	return $rows;
}

/** A WP_Error as its code and message, anything else as it is. */
function answer( $value ) {
	return is_wp_error( $value ) ? array( $value->get_error_code(), $value->get_error_message() ) : $value;
}

$until_sentence   = 'Give the time the freeze is planned to end, in UTC: --until="2026-12-28 02:00".';
$moved_sentence   = 'The freeze\'s time was moved once already, or this moves it by more than 30 minutes. Abandon the sitting: wp wpcredits people_switch --abandon.';
$history_sentence = 'The change could not be written to the history, so it was not made. Try again in a while.';
$nbsp             = "\u{00A0}";

echo "=== on() starts the freeze ===\n";
fresh();
ck( 'not frozen: holds() is false and state() is empty', array( WPCPM_People_Freeze::holds(), WPCPM_People_Freeze::state() ), array( false, array() ) );
ck( 'on( "2026-12-28 02:00", 3 ) answers true', WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 ), true );
ck( 'then it holds, since 00:00, until 02:00, by account 3, not moved', array( WPCPM_People_Freeze::holds(), WPCPM_People_Freeze::state() ), array( true, array( 'since' => 1798416000, 'until' => 1798423200, 'by' => 3, 'moved' => 0 ) ) );
ck( 'the option is written once, autoload off, before the history row', array( $GLOBALS['writes'][0], count( $GLOBALS['writes'] ), $GLOBALS['writes'][1][0] ), array( array( 'option', 'wpcpm_people_freeze', false ), 2, 'row' ) );
ck( 'one history row on the program: people_frozen, the manager ground for account 3, live, its data and the start\'s message', program_rows(), array(
	array(
		'kind'     => 'people_frozen',
		'ground'   => 'manager',
		'evidence' => 'live',
		'actor'    => 3,
		'data'     => array( 'state' => 'on', 'until' => 1798423200, 'why' => 'command' ),
		'message'  => 'The record was frozen for the move.',
	),
) );
ck( 'the row is under _wpcpm_log_program, which holds program', get_post_meta( $GLOBALS['writes'][1][1], '_wpcpm_log_program', true ), 'program' );

fresh();
WPCPM_People_Freeze::on( 1798423200, 0 );
ck( 'an int is taken as the until time; with no account the row is the system\'s', array( WPCPM_People_Freeze::state()['until'], program_rows()[0]['ground'], program_rows()[0]['actor'] ), array( 1798423200, 'system', 0 ) );

echo "\n=== The freeze never lifts by itself ===\n";
fresh();
WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 );
$GLOBALS['now'] = 1798423200 + 7200;
ck( 'with the clock two hours past the until time, holds() is still true and the card\'s line is still drawn', array( WPCPM_People_Freeze::holds(), '' !== WPCPM_People_Freeze::card_line( 0 ), '' !== WPCPM_People_Freeze::sync_line() ), array( true, true, true ) );

echo "\n=== How long a save refused under the freeze keeps what was typed ===\n";
fresh();
ck( 'not frozen: kept_for() is the store\'s own lifetime', WPCPM_People_Freeze::kept_for( 600 ), 600 );
// Around the real now, since kept_for() counts on time() and not on the clock this suite holds.
$GLOBALS['now'] = time();
$kept_until     = time() + 7200;
WPCPM_People_Freeze::on( $kept_until, 3 );
ck( 'frozen: until its end and a day more, counted from now on time(), the clock the stores date their entries by',
	abs( WPCPM_People_Freeze::kept_for( 600 ) - ( $kept_until + 86400 - time() ) ) <= 1, true );
ck( 'and never less than the store\'s own lifetime', WPCPM_People_Freeze::kept_for( $kept_until + 86400 - time() + 3600 ) >= $kept_until + 86400 - time() + 3600, true );
$kept_for_homes = array();
foreach ( array_merge( glob( __DIR__ . '/../includes/*.php' ), glob( __DIR__ . '/../includes/*/*.php' ) ) as $kept_for_file ) {
	if ( false !== strpos( (string) file_get_contents( $kept_for_file ), 'DAY_IN_SECONDS - time()' ) ) {
		$kept_for_homes[] = basename( $kept_for_file );
	}
}
ck( 'the lifetime is worked out in one place, kept_for(), and the forms that keep under the freeze call it', array( $kept_for_homes, substr_count( (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-student-report-form.php' ), 'WPCPM_People_Freeze::kept_for( WPCPM_Flash::KEPT_FOR )' ), substr_count( (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-student-feedback.php' ), 'WPCPM_People_Freeze::kept_for( WPCPM_Flash::KEPT_FOR )' ), substr_count( (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-institution-student-form.php' ), 'WPCPM_People_Freeze::kept_for( WPCPM_Typed_Text::KEPT_FOR )' ) ), array( array( 'class-wpcpm-people-freeze.php' ), 1, 1, 1 ) );

echo "\n=== on() refuses, writing nothing ===\n";
fresh();
$GLOBALS['settings'] = array( 'people_on_site' => true );
ck( 'in site mode: wpcpm_freeze_on_site with its sentence, before the time is read (an empty time given)', answer( WPCPM_People_Freeze::on( '', 3 ) ), array( 'wpcpm_freeze_on_site', 'The site keeps the record now, so there is nothing to freeze.' ) );
ck( 'and nothing was written, no sync asked', array( $GLOBALS['writes'], $GLOBALS['sync_calls'], WPCPM_People_Freeze::holds() ), array( array(), array(), false ) );
foreach ( array( '', 'tomorrow', '2026-12-28', '2026-12-27 23:59', '2026-12-28 00:00', '2026-12-28 02:00:00', '2026-02-30 02:00', ' 2026-12-28 02:00', null, true, 1798416000, '2027-02-30 02:00', '2026-12-28 24:00', '2026-12-28 01:60', '2026-12-30 00:01', 1798416000 + 2 * 86400 + 1, PHP_INT_MAX ) as $bad ) {
	fresh();
	ck( 'until ' . var_export( $bad, true ) . ': wpcpm_freeze_until with its sentence, nothing written, no sync asked', array( answer( WPCPM_People_Freeze::on( $bad, 3 ) ), $GLOBALS['writes'], $GLOBALS['sync_calls'] ), array( array( 'wpcpm_freeze_until', $until_sentence ), array(), array() ) );
}

fresh( array( 'wpcpm_students_report' => array( 'started' => 1798300000, 'finished' => 1798303903 ), 'wpcpm_mentors_report' => array( 'started' => 1798300000, 'finished' => 1798300065 ) ) );
$GLOBALS['running']['students'] = true;
$GLOBALS['writes']              = array();
ck( 'the students sync running: its sentence with its last run\'s length, 1:05:03',
	answer( WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 ) ),
	array( 'wpcpm_freeze_sync_running', 'The record was not frozen: the students sync is running. Wait until it finishes (its last run took 1:05:03, on its Sync tab), then run the command again.' ) );
ck( 'nothing written, and the students sync asked only whether it runs', array( $GLOBALS['writes'], $GLOBALS['sync_calls'], WPCPM_People_Freeze::holds() ), array( array(), array( 'students:is_running' ), false ) );
$GLOBALS['running']    = array( 'students' => false, 'mentors' => true );
$GLOBALS['sync_calls'] = array();
ck( 'the mentors sync running: the same sentence, with "mentors" and its last run\'s length',
	answer( WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 ) ),
	array( 'wpcpm_freeze_sync_running', 'The record was not frozen: the mentors sync is running. Wait until it finishes (its last run took 1:05, on its Sync tab), then run the command again.' ) );
ck( 'nothing written; both syncs asked only whether each runs, the students\' first', array( $GLOBALS['writes'], $GLOBALS['sync_calls'] ), array( array(), array( 'students:is_running', 'mentors:is_running' ) ) );
fresh( array( 'wpcpm_students_report' => array( 'started' => 1798300000, 'finished' => 0 ) ) );
$GLOBALS['running']['students'] = true;
ck( 'with no finished run: "an unknown time"', answer( WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 ) )[1], 'The record was not frozen: the students sync is running. Wait until it finishes (its last run took an unknown time, on its Sync tab), then run the command again.' );

// A school's import running: a slice of it may have an Airtable create in flight, which the comparing fill could miss.
$import_refusal = array( 'wpcpm_freeze_import_running', "The record was not frozen: a school's import is running. Wait a minute, then run the command again." );
fresh();
$GLOBALS['import_answers'] = array( true );
ck( 'an import running at the first ask: wpcpm_freeze_import_running with its sentence, nothing written, no row, not frozen',
	array( answer( WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 ) ), $GLOBALS['writes'], program_rows(), WPCPM_People_Freeze::holds(), $GLOBALS['import_calls'] ),
	array( $import_refusal, array(), array(), false, 1 ) );
fresh();
$GLOBALS['import_answers'] = array( false, true );
ck( 'an import begun between the two asks: the option written, then taken away, no people_frozen row, the same refusal',
	array( answer( WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 ) ), $GLOBALS['writes'], program_rows(), WPCPM_People_Freeze::holds(), $GLOBALS['import_calls'] ),
	array( $import_refusal, array( array( 'option', 'wpcpm_people_freeze', false ), array( 'delete', 'wpcpm_people_freeze' ) ), array(), false, 2 ) );
fresh();
ck( 'no import at either ask: frozen, the option then one row, the import asked twice',
	array( WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 ), array_column( $GLOBALS['writes'], 0 ), array_column( program_rows(), 'kind' ), $GLOBALS['import_calls'] ),
	array( true, array( 'option', 'row' ), array( 'people_frozen' ), 2 ) );
$GLOBALS['import_answers'] = array( true, true );
$GLOBALS['import_calls']   = 0;
$GLOBALS['writes']         = array();
ck( 'frozen already, a move of the until time asks no import, whatever it would answer, and moves',
	array( WPCPM_People_Freeze::on( '2026-12-28 02:20', 3 ), $GLOBALS['import_calls'], WPCPM_People_Freeze::state()['until'], $GLOBALS['writes'] ),
	array( true, 0, 1798424400, array( array( 'option', 'wpcpm_people_freeze', false ) ) ) );
fresh( array( 'wpcpm_students_report' => array( 'started' => 1798300000, 'finished' => 1798303903 ) ) );
$GLOBALS['running']['students'] = true;
$GLOBALS['import_answers']      = array( true );
ck( 'a sync running and an import running: the sync\'s sentence, and the import not asked',
	array( answer( WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 ) )[0], $GLOBALS['import_calls'], $GLOBALS['writes'] ),
	array( 'wpcpm_freeze_sync_running', 0, array() ) );

// A day or an hour past its end is read by PHP as a later time (24:00 as the next day's 00:00, 01:60 as 02:00, 30
// February as 2 March): the ones that land inside the next 48 hours are refused by the round trip alone. A time more
// than 48 hours away is no sitting's, on either path; exactly 48 hours is taken.
fresh();
ck( 'the until time 48 hours from now is taken, as a string and as an int', array( WPCPM_People_Freeze::on( '2026-12-30 00:00', 3 ), WPCPM_People_Freeze::state()['until'] ), array( true, 1798416000 + 2 * 86400 ) );
fresh();
ck( 'and as an int', array( WPCPM_People_Freeze::on( 1798416000 + 2 * 86400, 3 ), WPCPM_People_Freeze::state()['until'] ), array( true, 1798416000 + 2 * 86400 ) );
ck( 'the bound is two days', defined( 'WPCPM_People_Freeze::UNTIL_MAX' ) ? WPCPM_People_Freeze::UNTIL_MAX : null, 2 * 86400 );

echo "\n=== While frozen, the until time moves once, by 30 minutes at most ===\n";
fresh();
WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 );
$GLOBALS['writes'] = array();
ck( 'on( "2026-12-28 02:00" ) again answers true and writes nothing', array( WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 ), $GLOBALS['writes'] ), array( true, array() ) );
ck( 'on( "2026-12-28 02:30" ) answers true: until 02:30, moved 1, since and by as they were', array( WPCPM_People_Freeze::on( '2026-12-28 02:30', 4 ), WPCPM_People_Freeze::state() ), array( true, array( 'since' => 1798416000, 'until' => 1798425000, 'by' => 3, 'moved' => 1 ) ) );
ck( 'the move rewrote the option and wrote no history row', array( $GLOBALS['writes'], count( program_rows() ) ), array( array( array( 'option', 'wpcpm_people_freeze', false ) ), 1 ) );
$GLOBALS['writes'] = array();
ck( 'a second move, to 02:20, is wpcpm_freeze_moved, and writes nothing', array( answer( WPCPM_People_Freeze::on( '2026-12-28 02:20', 3 ) ), $GLOBALS['writes'], WPCPM_People_Freeze::state()['until'] ), array( array( 'wpcpm_freeze_moved', $moved_sentence ), array(), 1798425000 ) );
ck( 'the time it moved to again answers true, writing nothing', array( WPCPM_People_Freeze::on( '2026-12-28 02:30', 3 ), $GLOBALS['writes'] ), array( true, array() ) );
fresh();
WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 );
$GLOBALS['writes'] = array();
ck( 'from fresh, a move of 31 minutes (02:31) is wpcpm_freeze_moved, and writes nothing', array( answer( WPCPM_People_Freeze::on( '2026-12-28 02:31', 3 ) ), $GLOBALS['writes'] ), array( array( 'wpcpm_freeze_moved', $moved_sentence ), array() ) );
ck( 'a move back by 30 minutes, to 01:30, is taken', array( WPCPM_People_Freeze::on( '2026-12-28 01:30', 3 ), WPCPM_People_Freeze::state()['until'], WPCPM_People_Freeze::state()['moved'] ), array( true, 1798421400, 1 ) );

echo "\n=== off() ===\n";
fresh();
WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 );
$GLOBALS['writes'] = array();
ck( 'off( 3, "abandon" ) answers true, the option is gone', array( WPCPM_People_Freeze::off( 3, 'abandon' ), WPCPM_People_Freeze::holds(), array_key_exists( 'wpcpm_people_freeze', $GLOBALS['opts'] ) ), array( true, false, false ) );
ck( 'the option deleted, then one row', array( $GLOBALS['writes'][0], count( $GLOBALS['writes'] ), $GLOBALS['writes'][1][0] ), array( array( 'delete', 'wpcpm_people_freeze' ), 2, 'row' ) );
ck( 'the end\'s row: state off, the until time, why abandon, its message', program_rows()[1], array(
	'kind'     => 'people_frozen',
	'ground'   => 'manager',
	'evidence' => 'live',
	'actor'    => 3,
	'data'     => array( 'state' => 'off', 'until' => 1798423200, 'why' => 'abandon' ),
	'message'  => 'The freeze was lifted.',
) );
$GLOBALS['writes'] = array();
ck( 'off() while not frozen answers true, writes nothing, no row', array( WPCPM_People_Freeze::off( 3, 'command' ), $GLOBALS['writes'], count( program_rows() ) ), array( true, array(), 2 ) );
fresh();
WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 );
$GLOBALS['writes'] = array();
ck( 'off( 0, "later" ) is wpcpm_freeze_why, and writes nothing', array( answer( WPCPM_People_Freeze::off( 0, 'later' ) ), $GLOBALS['writes'], WPCPM_People_Freeze::holds() ), array( array( 'wpcpm_freeze_why', 'That is not a way the freeze ends.' ), array(), true ) );
ck( 'off( 0, "switch" ): the system\'s row, why switch', array( WPCPM_People_Freeze::off( 0, 'switch' ), program_rows()[1]['ground'], program_rows()[1]['actor'], program_rows()[1]['data'] ), array( true, 'system', 0, array( 'state' => 'off', 'until' => 1798423200, 'why' => 'switch' ) ) );

echo "\n=== A refused history row undoes the write ===\n";
fresh();
$GLOBALS['refuse_row'] = true;
ck( 'on() with the row refused: wpcpm_people_history with its sentence, and no option left', array( answer( WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 ) ), WPCPM_People_Freeze::holds(), array_key_exists( 'wpcpm_people_freeze', $GLOBALS['opts'] ) ), array( array( 'wpcpm_people_history', $history_sentence ), false, false ) );
fresh();
WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 );
WPCPM_People_Freeze::on( '2026-12-28 02:10', 3 );
$before                = $GLOBALS['opts']['wpcpm_people_freeze'];
$GLOBALS['refuse_row'] = true;
ck( 'off() with the row refused: wpcpm_people_history, and the option as it was', array( answer( WPCPM_People_Freeze::off( 3, 'command' ) ), WPCPM_People_Freeze::holds(), $GLOBALS['opts']['wpcpm_people_freeze'] ), array( array( 'wpcpm_people_history', $history_sentence ), true, $before ) );

echo "\n=== A loop asks afresh: holds_fresh() reads the table, not the request's copy ===\n";
$frozen_since = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
fresh();
ck( 'holds_fresh() is there', method_exists( 'WPCPM_People_Freeze', 'holds_fresh' ), true );
$fresh_of = static function () {
	return method_exists( 'WPCPM_People_Freeze', 'holds_fresh' ) ? WPCPM_People_Freeze::holds_fresh() : null;
};
/** What one ask costs: the statements sent to the database, and the cache calls, around `$what`. */
$cost_of = static function ( callable $what ) {
	$sent                   = count( $GLOBALS['wpdb']->statements );
	$GLOBALS['cache_calls'] = 0;
	$answer                 = $what();
	return array( $answer, array_slice( $GLOBALS['wpdb']->statements, $sent ), $GLOBALS['cache_calls'] );
};
$row_query = "SELECT option_value FROM wp_options WHERE option_name = 'wpcpm_people_freeze'";
fresh();
$read_first                             = WPCPM_People_Freeze::holds();
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_since;
ck( 'a request that read "not frozen", the freeze then written by another: holds() still answers false, holds_fresh() true, and holds() true after it, the freeze seen afresh believed',
	array( $read_first, WPCPM_People_Freeze::holds(), $fresh_of(), WPCPM_People_Freeze::holds() ),
	array( false, false, true, true ) );
ck( 'and holds_fresh() wrote nothing', array( $GLOBALS['writes'], $GLOBALS['opts'] ), array( array(), array( 'wpcpm_people_freeze' => $frozen_since ) ) );
fresh( array( 'wpcpm_people_freeze' => $frozen_since ) );
$read_first = WPCPM_People_Freeze::holds();
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
ck( 'deleted behind the request\'s back: holds() still answers true, holds_fresh() false, writing nothing',
	array( $read_first, WPCPM_People_Freeze::holds(), $fresh_of(), $GLOBALS['writes'], $GLOBALS['opts'] ),
	array( true, true, false, array(), array() ) );
fresh( array( 'wpcpm_people_freeze' => $frozen_since ) );
WPCPM_People_Freeze::holds();
$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 0, 'until' => 1798423200 );
ck( 'changed behind it to a row with no beginning: holds_fresh() false, as holds() reads such a row',
	array( WPCPM_People_Freeze::holds(), $fresh_of() ),
	array( true, false ) );
fresh( array( 'wpcpm_people_freeze' => $frozen_since ) );
ck( 'present and absent: true and false', array( $fresh_of(), ( static function () use ( $fresh_of ) { unset( $GLOBALS['opts']['wpcpm_people_freeze'] ); return $fresh_of(); } )() ), array( true, false ) );
fresh();
WPCPM_People_Freeze::holds();
ck( 'one ask is one query of the freeze\'s row by its name, and no cache call',
	$cost_of( $fresh_of ),
	array( false, array( $row_query ), 0 ) );
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_since;
ck( 'and the same with the freeze there', $cost_of( $fresh_of ), array( true, array( $row_query ), 0 ) );
ck( 'and no option read through get_option()', array( $GLOBALS['option_reads'], $GLOBALS['wpdb']->unmodeled ), array( array( 'wpcpm_people_freeze' => 1 ), array() ) );

// With a persistent object cache: a long loop (request A) read the freeze absent and, earlier, the switch's steps
// absent; the switch (request B) then stores its steps, and a person (request F) freezes, then lifts. A's fresh asks
// put nothing back in the store every request shares: a request C begun after them reads the steps that are there.
fresh();
$GLOBALS['persistent'] = true;
as_request( 'A', static function () { WPCPM_People_Freeze::holds(); get_option( 'wpcpm_people_switch_steps' ); } );
as_request( 'B', static function () { add_option( 'wpcpm_people_switch_steps', array( 'fill' => 1 ), '', false ); } );
as_request( 'F', static function () use ( $frozen_since ) { get_option( 'wpcpm_people_freeze' ); add_option( 'wpcpm_people_freeze', $frozen_since, '', false ); } );
$shared_before = $GLOBALS['shared'];
$asks          = array( $fresh_of() );
as_request( 'F', static function () { delete_option( 'wpcpm_people_freeze' ); } );
$shared_lifted = $GLOBALS['shared'];
for ( $n = 0; $n < 5; $n++ ) {
	$asks[] = $fresh_of();
}
ck( 'a shared store: A\'s fresh asks see the freeze and its lift, and leave the shared store as the other requests left it, the list of absent options with it',
	array( $asks, $shared_before === $shared_lifted ? 'lift changed nothing' : 'lift wrote', $GLOBALS['shared'] === $shared_lifted ),
	array( array( true, false, false, false, false, false ), 'lift wrote', true ) );
ck( 'and a request begun after them reads the switch\'s steps that are there',
	as_request( 'C', static function () { return get_option( 'wpcpm_people_switch_steps', 'absent' ); } ),
	array( 'fill' => 1 ) );

// A read of the row that fails (a lock wait, a timeout, a deadlock) answers "frozen": a loop is about to write, and
// stopping costs one run's delay. A row that is absent, read with no error, answers "not frozen".
fresh( array( 'wpcpm_people_freeze' => $frozen_since ) );
$GLOBALS['wpdb']->fail_read = 'wpcpm_people_freeze';
ck( 'the freeze there and the read failing: true', $fresh_of(), true );
fresh();
$GLOBALS['wpdb']->fail_read = 'wpcpm_people_freeze';
ck( 'the freeze absent and the read failing: true, and holds() still reads the request\'s copy', array( $fresh_of(), WPCPM_People_Freeze::holds() ), array( true, false ) );
fresh();
ck( 'absent, read with no error: false', $fresh_of(), false );
fresh();
$GLOBALS['wpdb']->last_error = 'Deadlock found when trying to get lock; try restarting transaction';
ck( 'an error left by an earlier, other query, then a clean read of an absent row: false, the old error cleared by the read', array( $fresh_of(), $GLOBALS['wpdb']->last_error ), array( false, '' ) );

echo "\n=== A freeze seen afresh is believed for the rest of the request ===\n";
/** Every answer the class gives of the freeze, for account 20 (no zone of its own). */
$answers_of = static function () {
	$refusal = WPCPM_People_Freeze::refusal( 20 );
	return array(
		'holds'      => WPCPM_People_Freeze::holds(),
		'state'      => WPCPM_People_Freeze::state(),
		'refusal'    => array( $refusal->get_error_code(), $refusal->get_error_message() ),
		'sentence'   => WPCPM_People_Freeze::sentence( 20 ),
		'card_line'  => WPCPM_People_Freeze::card_line( 20 ),
		'sync_line'  => WPCPM_People_Freeze::sync_line(),
		'until_text' => WPCPM_People_Freeze::until_text( 20 ),
		'kept_for'   => WPCPM_People_Freeze::kept_for( 600 ) > 600,
	);
};
fresh( array( 'wpcpm_people_freeze' => $frozen_since ) );
$from_start = $answers_of();
fresh();
$not_frozen = $answers_of();
ck( 'the answers of a request that saw the freeze from its start, and of one with no freeze, differ', $from_start !== $not_frozen && '' !== $from_start['sentence'] && '' === $not_frozen['sentence'], true );
fresh();
WPCPM_People_Freeze::holds();
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_since;
$seen_afresh                            = $fresh_of();
ck( 'a request that read "not frozen", a freeze begun behind its back, read afresh: true, and every answer after it, letter for letter, a request\'s that saw the freeze from its start',
	array( $seen_afresh, $answers_of() ),
	array( true, $from_start ) );
fresh();
WPCPM_People_Freeze::holds();
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_since;
ck( 'a request that never asks afresh is as today: not frozen, every sentence empty', $answers_of(), $not_frozen );
fresh();
WPCPM_People_Freeze::holds();
$fresh_of();
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_since;
ck( 'a fresh read of "not frozen" keeps nothing: the freeze begun after it is not believed by holds() or the sentences', $answers_of(), $not_frozen );
fresh();
WPCPM_People_Freeze::holds();
$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 0, 'until' => 1798423200 );
ck( 'a fresh read of a row that holds no freeze (no beginning) keeps nothing: not frozen, every sentence empty', array( $fresh_of(), $answers_of() ), array( false, $not_frozen ) );
fresh();
WPCPM_People_Freeze::holds();
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_since;
$GLOBALS['wpdb']->fail_read             = 'wpcpm_people_freeze';
ck( 'a failed read answers true and keeps nothing: the answers are the request\'s copy\'s',
	array( $fresh_of(), $answers_of() ),
	array( true, $not_frozen ) );
fresh();
WPCPM_People_Freeze::holds();
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_since;
$fresh_of();
ck( 'this request\'s own off() after a freeze seen afresh: lifted, its row written, and nothing kept: not frozen, every sentence empty',
	array( WPCPM_People_Freeze::off( 3, 'command' ), array_key_exists( 'wpcpm_people_freeze', $GLOBALS['opts'] ), array_column( program_rows(), 'data' ), $answers_of() ),
	array( true, false, array( array( 'state' => 'off', 'until' => 1798423200, 'why' => 'command' ) ), $not_frozen ) );
fresh();
WPCPM_People_Freeze::holds();
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_since;
$lift_seen                              = array( $fresh_of() );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
$lift_seen[] = $fresh_of();
ck( 'another request\'s lift behind this request\'s back: a later fresh read answers false, and holds() and the sentences then believe it: not frozen',
	array( $lift_seen, $answers_of() ),
	array( array( true, false ), $not_frozen ) );

echo "\n=== on() reads its own state afresh ===\n";
// Two people freezing at once: this request read "not frozen" before another froze. on() then sees the freeze that
// holds and treats the time as a move of it, rather than writing a second beginning over it.
fresh();
WPCPM_People_Freeze::holds();
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_since;
ck( 'frozen by another after this request read "not frozen": the same until time answers true, writes nothing, no row, and the freeze as the other wrote it',
	array( WPCPM_People_Freeze::on( '2026-12-28 02:00', 4 ), $GLOBALS['writes'], program_rows(), $GLOBALS['opts']['wpcpm_people_freeze'] ),
	array( true, array(), array(), $frozen_since ) );
fresh();
WPCPM_People_Freeze::holds();
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_since;
ck( 'and a time more than 30 minutes from it is the move\'s refusal, writing nothing',
	array( answer( WPCPM_People_Freeze::on( '2026-12-28 03:00', 4 ) ), $GLOBALS['writes'] ),
	array( array( 'wpcpm_freeze_moved', $moved_sentence ), array() ) );
// With a persistent object cache: this request read the freeze and the switch's steps absent; another stored the
// steps and froze. on() sees that freeze, and what it lets go of puts no older list of absent options in the store.
fresh();
$GLOBALS['persistent'] = true;
WPCPM_People_Freeze::holds();
get_option( 'wpcpm_people_switch_steps' );
as_request( 'B', static function () use ( $frozen_since ) { add_option( 'wpcpm_people_switch_steps', array( 'fill' => 1 ), '', false ); get_option( 'wpcpm_people_freeze' ); add_option( 'wpcpm_people_freeze', $frozen_since, '', false ); } );
$GLOBALS['writes'] = array();
ck( 'a shared store, frozen by another: on() with the same time is a move, writing nothing, and a request begun after reads the steps that are there',
	array( WPCPM_People_Freeze::on( '2026-12-28 02:00', 4 ), $GLOBALS['writes'], program_rows(), as_request( 'C', static function () { return get_option( 'wpcpm_people_switch_steps', 'absent' ); } ) ),
	array( true, array(), array(), array( 'fill' => 1 ) ) );

echo "\n=== A freeze that could not be taken back says so ===\n";
$stuck_sentence = "A school's import is running, and the freeze that had just begun could not be taken back, so the record is frozen now. Lift it with wp wpcredits people_freeze off, wait a minute, then freeze again.";
fresh();
$GLOBALS['import_answers']                      = array( false, true );
$GLOBALS['delete_fails']['wpcpm_people_freeze'] = true;
ck( 'an import begun between the two asks and the delete refused: wpcpm_freeze_stuck with its sentence, letter for letter',
	answer( WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 ) ),
	array( 'wpcpm_freeze_stuck', $stuck_sentence ) );
ck( 'the record reads frozen, read afresh, and its beginning is in the history, as any beginning',
	array( $fresh_of(), array_column( $GLOBALS['writes'], 0 ), program_rows() ),
	array( true, array( 'option', 'delete refused', 'row' ), array(
		array(
			'kind'     => 'people_frozen',
			'ground'   => 'manager',
			'evidence' => 'live',
			'actor'    => 3,
			'data'     => array( 'state' => 'on', 'until' => 1798423200, 'why' => 'command' ),
			'message'  => 'The record was frozen for the move.',
		),
	) ) );
ck( 'the command the sentence names is the one the class\'s own help gives for lifting a freeze',
	false !== strpos( (string) file_get_contents( $freeze_file ), 'or wp wpcredits people_freeze off.' ), true );
fresh();
$GLOBALS['import_answers'] = array( false, true );
ck( 'the delete taken: the refusal as before, nothing frozen, no row',
	array( answer( WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 ) ), $GLOBALS['writes'], program_rows(), $fresh_of() ),
	array( $import_refusal, array( array( 'option', 'wpcpm_people_freeze', false ), array( 'delete', 'wpcpm_people_freeze' ) ), array(), false ) );
fresh();
$GLOBALS['import_answers'] = array( false, true );
$GLOBALS['before_delete']  = static function () { unset( $GLOBALS['opts']['wpcpm_people_freeze'] ); };
ck( 'the delete answering false because the row is already gone behind the request\'s back: nothing frozen, the running import\'s refusal, no row',
	array( answer( WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 ) ), array_column( $GLOBALS['writes'], 0 ), program_rows(), $fresh_of() ),
	array( $import_refusal, array( 'option', 'delete refused' ), array(), false ) );
fresh();
$GLOBALS['import_answers']                      = array( false, true );
$GLOBALS['delete_fails']['wpcpm_people_freeze'] = true;
$GLOBALS['refuse_row']                          = true;
ck( 'the delete refused and the history row refused too: still the stuck sentence, and the record frozen',
	array( answer( WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 ) ), $fresh_of(), program_rows() ),
	array( array( 'wpcpm_freeze_stuck', $stuck_sentence ), true, array() ) );
fresh();
$GLOBALS['import_answers']                      = array( false, true );
$GLOBALS['delete_fails']['wpcpm_people_freeze'] = true;
$GLOBALS['before_delete']                       = static function () { $GLOBALS['wpdb']->fail_read = 'wpcpm_people_freeze'; };
ck( 'the delete refused and the fresh read failing: the stuck sentence, the safe side',
	answer( WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 ) ),
	array( 'wpcpm_freeze_stuck', $stuck_sentence ) );

echo "\n=== The sentences ===\n";
fresh();
ck( 'not frozen: card_line(), sync_line(), sentence() and until_text() are empty', array( WPCPM_People_Freeze::card_line( 0 ), WPCPM_People_Freeze::sync_line(), WPCPM_People_Freeze::sentence( 0 ), WPCPM_People_Freeze::until_text( 0 ) ), array( '', '', '', '' ) );
WPCPM_People_Freeze::on( '2026-12-28 02:00', 3 );
$GLOBALS['umeta'][21] = array( 'wpcpm_timezone' => 'America/Sao_Paulo' );
$GLOBALS['umeta'][22] = array( 'wpcpm_timezone' => 'Asia/Tokyo' );
$GLOBALS['umeta'][23] = array( 'wpcpm_timezone' => '  ' );
$GLOBALS['umeta'][24] = array( 'wpcpm_timezone' => 'UTC' );
$GLOBALS['umeta'][25] = array( 'wpcpm_timezone' => 'Not/A_Zone' );
$GLOBALS['umeta'][26] = array( 'wpcpm_timezone' => 'Europe/London' );
$no_zone              = "Monday 28 December, 02:00{$nbsp}UTC";
ck( 'sentence() for an account with no zone', WPCPM_People_Freeze::sentence( 20 ), "The program's records are being moved to this site. Saving is paused until {$no_zone}. What you typed is kept, so you can save it then." );
ck( 'card_line() for an account with no zone', WPCPM_People_Freeze::card_line( 20 ), "The program's records are being moved to this site. You can read everything; saving comes back by {$no_zone}." );
ck( 'sync_line(): the since time in UTC', WPCPM_People_Freeze::sync_line(), "The record is frozen for the move since Monday 28 December, 00:00{$nbsp}UTC, so this sync does not run." );
$refusal = WPCPM_People_Freeze::refusal( 20 );
ck( 'refusal(): wpcpm_people_frozen with sentence()', answer( $refusal ), array( 'wpcpm_people_frozen', WPCPM_People_Freeze::sentence( 20 ) ) );
ck( 'until_text() for America/Sao_Paulo: the account\'s time, its zone named, then UTC', WPCPM_People_Freeze::until_text( 21 ), "Sunday 27 December, 23:00 (America / Sao Paulo), which is {$no_zone}" );
ck( 'until_text() for Asia/Tokyo', WPCPM_People_Freeze::until_text( 22 ), "Monday 28 December, 11:00 (Asia / Tokyo), which is {$no_zone}" );
ck( 'a zone of blanks is no zone', WPCPM_People_Freeze::until_text( 23 ), $no_zone );
ck( 'a reader who chose UTC reads the time once, in the UTC form alone', WPCPM_People_Freeze::until_text( 24 ), $no_zone );
ck( 'a reader whose stored zone is no valid zone reads the UTC form alone', WPCPM_People_Freeze::until_text( 25 ), $no_zone );
ck( 'a reader in London, on UTC\'s clock in December, keeps the two parts: it is their own clock', WPCPM_People_Freeze::until_text( 26 ), "Monday 28 December, 02:00 (Europe / London), which is {$no_zone}" );
ck( 'an account given as a WP_User reads its own zone', WPCPM_People_Freeze::until_text( new WP_User( 21 ) ), "Sunday 27 December, 23:00 (America / Sao Paulo), which is {$no_zone}" );
$GLOBALS['signed_in'] = 22;
ck( 'with no account given, the signed-in account\'s zone', array( WPCPM_People_Freeze::until_text(), WPCPM_People_Freeze::sentence() ), array( "Monday 28 December, 11:00 (Asia / Tokyo), which is {$no_zone}", "The program's records are being moved to this site. Saving is paused until Monday 28 December, 11:00 (Asia / Tokyo), which is {$no_zone}. What you typed is kept, so you can save it then." ) );
unset( $GLOBALS['signed_in'] );
$printed = array();
foreach ( array( 0, 20, 21, 22, 23, 24, 25, 26 ) as $who ) {
	$printed[] = WPCPM_People_Freeze::sentence( $who );
	$printed[] = WPCPM_People_Freeze::card_line( $who );
	$printed[] = WPCPM_People_Freeze::until_text( $who );
	$printed[] = WPCPM_People_Freeze::refusal( $who )->get_error_message();
}
$printed[] = WPCPM_People_Freeze::sync_line();
ck( 'no line the class prints with a time lacks "UTC", held to the hour by a no-break space', array_values( array_filter( $printed, static function ( $line ) use ( $nbsp ) { return false === strpos( $line, $nbsp . 'UTC' ); } ) ), array() );

echo "\n=== The history takes the two kinds ===\n";
fresh();
foreach ( array( 'people_frozen', 'people_moved' ) as $kind ) {
	WPCPM_Institution_Audit::record_program( array( 'kind' => $kind, 'ground' => 'system', 'evidence' => 'live', 'actor' => 0, 'data' => array(), 'message' => 'A row.' ) );
}
ck( 'record_program() writes a row of each, under _wpcpm_log_program, its kind as given', array_column( program_rows(), 'kind' ), array( 'people_frozen', 'people_moved' ) );
ck( 'and the class names them', array( WPCPM_Institution_Audit::KIND_PEOPLE_FROZEN, WPCPM_Institution_Audit::KIND_PEOPLE_MOVED ), array( 'people_frozen', 'people_moved' ) );

echo "\n=== The source ===\n";
$src = (string) file_get_contents( $freeze_file );
ck( 'holds() compares no time with now: its body names no clock', 1 === preg_match( '/function holds\(\)[^{]*\{(.*?)\n\t\}/s', $src, $hm ) ? array( false !== strpos( $hm[1], 'now(' ), false !== strpos( $hm[1], 'time(' ), false !== strpos( $hm[1], 'until' ) ) : null, array( false, false, false ) );
ck( 'plain hyphens: no em or en dash; and no sentence starts with "Please"', array( preg_match( '/\x{2014}|\x{2013}/u', $src ), preg_match( "/__\(\s*'Please/", $src ) ), array( 0, 0 ) );
ck( 'the option is written with autoload off', array( false !== strpos( $src, 'update_option( self::OPT, $state, false )' ) ), array( true ) );
// The import's class may not be loaded: the call stands behind class_exists().
$src_code = '';
foreach ( token_get_all( $src ) as $src_token ) {
	if ( ! is_array( $src_token ) || ! in_array( $src_token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
		$src_code .= is_array( $src_token ) ? $src_token[1] : $src_token;
	} elseif ( "\n" === substr( $src_token[1], -1 ) ) {
		// Below PHP 8.0 a line comment's token holds its line's end: keep it, so no two lines join.
		$src_code .= "\n";
	}
}
ck( 'the import is asked behind class_exists(), and only there',
	array(
		1 === preg_match( "/function import_running\(\)[^{]*\{\s*return class_exists\( 'WPCPM_Institution_Create' \)\s*&& \(bool\) call_user_func\( array\( 'WPCPM_Institution_Create', 'running' \) \);\s*\}/", $src_code ),
		substr_count( $src_code, 'WPCPM_Institution_Create' ),
	),
	array( true, 2 ) );

echo "\n=== Every writer of the student's, the school's, the link and both syncs ask the freeze first ===\n";

/**
 * A function's body in a plugin file, its comments taken out: from its declaration to the brace that closes it at the
 * declaration's own indent.
 *
 * @param string $file The file, under the plugin root.
 * @param string $name The function's name.
 * @return string '' when it is not there.
 */
function freeze_body( $file, $name ) {
	$text = (string) file_get_contents( __DIR__ . '/../' . $file );

	if ( 1 !== preg_match( '/\n(\t+)(?:(?:public|private|protected) )?(?:static )?function ' . preg_quote( $name, '/' ) . '\(.*?\n\1\}/s', $text, $m ) ) {
		return '';
	}

	$out = '';

	foreach ( token_get_all( '<?php ' . $m[0] ) as $token ) {
		if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
			// Below PHP 8.0 a line comment's token holds its line's end: keep it, so no two lines join.
			$out .= "\n" === substr( $token[1], -1 ) ? "\n" : '';
			continue;
		}
		$out .= is_array( $token ) ? $token[1] : $token;
	}

	return $out;
}

/**
 * Where the freeze is asked in a body, and where the first read or write of Airtable, the program row, an option, the
 * cron, a start, an acceptance, the tick lock, a dry run or a slice is: the ask must come first.
 *
 * @param string $body The body.
 * @return array{0: int|false, 1: int|false} The ask's offset, and the first other's.
 */
function freeze_order( $body ) {
	$ask = false;
	foreach ( array( 'WPCPM_People_Freeze::holds()', 'self::frozen()', 'self::frozen_fresh()', 'self::meets_freeze()', '$this->people_frozen()' ) as $token ) {
		$at = strpos( $body, $token );
		if ( false !== $at && ( false === $ask || $at < $ask ) ) {
			$ask = $at;
		}
	}

	$first = false;
	foreach ( array( 'WPCPM_Airtable', 'update_records(', 'get_program(', 'update_option(', 'delete_option(', 'wp_schedule_single_event(', '::start(', '::accept(', 'acquire_lock(', 'dry_run(', 'is_going(', 'phase_', 'confirm_unconfirmed(', 'update_user_meta(' ) as $token ) {
		$at = strpos( $body, $token );
		if ( false !== $at && ( false === $first || $at < $first ) ) {
			$first = $at;
		}
	}

	return array( $ask, $first );
}

$freeze_entries = array(
	array( 'includes/modules/class-wpcpm-student-report-form.php', 'handle_save' ),
	array( 'includes/modules/class-wpcpm-student-report-form.php', 'handle_image_remove' ),
	array( 'includes/modules/class-wpcpm-student-feedback.php', 'handle_save' ),
	array( 'includes/modules/class-wpcpm-sync-module.php', 'handle_sync' ),
	array( 'includes/modules/class-wpcpm-sync-module.php', 'handle_accept' ),
	array( 'includes/modules/class-wpcpm-students-sync.php', 'start' ),
	array( 'includes/modules/class-wpcpm-students-sync.php', 'run_tick' ),
	array( 'includes/modules/class-wpcpm-students-sync.php', 'cron_auto' ),
	array( 'includes/modules/class-wpcpm-students-sync.php', 'accept' ),
	array( 'includes/modules/class-wpcpm-students-sync.php', 'write_outputs' ),
	array( 'includes/modules/class-wpcpm-mentors-sync.php', 'start' ),
	array( 'includes/modules/class-wpcpm-mentors-sync.php', 'run_tick' ),
	array( 'includes/modules/class-wpcpm-mentors-sync.php', 'cron_daily' ),
	array( 'includes/modules/class-wpcpm-mentors-sync.php', 'accept' ),
	array( 'includes/modules/class-wpcpm-mentors-sync.php', 'write_outputs' ),
	array( 'includes/class-wpcpm-cli.php', 'sync_mentors' ),
	array( 'includes/modules/class-wpcpm-mentors.php', 'handle_confirm_match' ),
);
foreach ( $freeze_entries as $freeze_entry ) {
	list( $freeze_ask, $freeze_first ) = freeze_order( freeze_body( $freeze_entry[0], $freeze_entry[1] ) );
	ck( basename( $freeze_entry[0] ) . ' ' . $freeze_entry[1] . '(): the freeze is asked before the first read or write of Airtable, the program row, an option, the cron or the lock',
		array( false !== $freeze_ask, false === $freeze_first || ( false !== $freeze_ask && $freeze_ask < $freeze_first ) ),
		array( true, true ) );
}

// Once the site keeps the record (People R2) the same entries ask that first: before the freeze, and before the first
// read or write the freeze's ask comes before.
foreach ( $freeze_entries as $freeze_entry ) {
	if ( 0 === strpos( $freeze_entry[0], 'includes/modules/class-wpcpm-student-' ) ) {
		continue;
	}
	$site_body = freeze_body( $freeze_entry[0], $freeze_entry[1] );
	$site_ask  = false;
	foreach ( array( '$this->people_site()', 'self::site_mode()', 'self::meets_site_mode()', 'WPCPM_Students_Sync::site_mode()' ) as $site_token ) {
		$site_at = strpos( $site_body, $site_token );
		if ( false !== $site_at && ( false === $site_ask || $site_at < $site_ask ) ) {
			$site_ask = $site_at;
		}
	}
	list( $freeze_ask, $freeze_first ) = freeze_order( $site_body );
	ck( basename( $freeze_entry[0] ) . ' ' . $freeze_entry[1] . '(): the site mode is asked before the freeze and before the first read or write',
		array( false !== $site_ask, false !== $site_ask && false !== $freeze_ask && $site_ask < $freeze_ask, false === $freeze_first || ( false !== $site_ask && $site_ask < $freeze_first ) ),
		array( true, true, true ) );
}

// Each way of asking is the freeze's own `holds()`, behind `class_exists()`, and the syncs' ask ends a run going.
foreach ( array( 'includes/modules/class-wpcpm-students-sync.php', 'includes/modules/class-wpcpm-mentors-sync.php' ) as $freeze_file_of ) {
	ck( basename( $freeze_file_of ) . ': frozen() is holds() behind class_exists(), frozen_fresh() is holds_fresh() behind it, and meets_freeze() asks the fresh one and ends a run going as a cancel ends it',
		array(
			false !== strpos( freeze_body( $freeze_file_of, 'frozen' ), "return class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds();" ),
			false !== strpos( freeze_body( $freeze_file_of, 'frozen_fresh' ), "return class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds_fresh();" ),
			1 === preg_match( '/if \( ! self::frozen_fresh\(\) \) \{\s*return false;\s*\}\s*if \( self::is_running\(\) \) \{\s*self::cancel\(\);\s*\}/', freeze_body( $freeze_file_of, 'meets_freeze' ) ),
		),
		array( true, true, true ) );
}
// The school's writers and the link: before the claim, which reads the live Students row, before any Airtable client,
// write or history row, and only after the nonce (and the status form's guard 1, which costs nothing).
foreach ( array(
	array( 'includes/modules/class-wpcpm-institution-student-form.php', 'handle_save', 'check_admin_referer(' ),
	array( 'includes/modules/class-wpcpm-institution-student-track.php', 'handle_save', 'check_admin_referer(' ),
	array( 'includes/modules/class-wpcpm-institution-students.php', 'handle_change', 'isset( $states[ $state ] )' ),
	array( 'includes/modules/class-wpcpm-institutions.php', 'handle_link', '$this->verify(' ),
) as $freeze_entry ) {
	$freeze_school = freeze_body( $freeze_entry[0], $freeze_entry[1] );
	$freeze_ask    = strpos( $freeze_school, "class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds()" );
	$freeze_first  = false;
	foreach ( array( 'claim(', 'WPCPM_Airtable', 'update_records(', 'record(' ) as $freeze_token ) {
		$freeze_at = strpos( $freeze_school, $freeze_token );
		if ( false !== $freeze_at && ( false === $freeze_first || $freeze_at < $freeze_first ) ) {
			$freeze_first = $freeze_at;
		}
	}
	$freeze_after = strpos( $freeze_school, $freeze_entry[2] );
	ck( basename( $freeze_entry[0] ) . ' ' . $freeze_entry[1] . '(): the freeze is asked behind class_exists(), after ' . $freeze_entry[2] . ', before the first claim, Airtable client, write or history row',
		array( false !== $freeze_ask, false !== $freeze_first, false !== $freeze_after && false !== $freeze_ask && $freeze_after < $freeze_ask, false !== $freeze_ask && false !== $freeze_first && $freeze_ask < $freeze_first ),
		array( true, true, true, true ) );
}

ck( 'class-wpcpm-sync-module.php: people_frozen() is holds() behind class_exists(), for the Students and Mentors syncs alone',
	1 === preg_match( "/in_array\( \\\$this->sync_class\(\), array\( 'WPCPM_Students_Sync', 'WPCPM_Mentors_Sync' \), true \)\s*&& class_exists\( 'WPCPM_People_Freeze' \)\s*&& WPCPM_People_Freeze::holds\(\);/", freeze_body( 'includes/modules/class-wpcpm-sync-module.php', 'people_frozen' ) ),
	true );

echo "\n" . ( 0 === $fail ? "ALL PASS ($checks checks)" : "$fail of $checks checks FAILED" ) . "\n";
exit( 0 === $fail ? 0 : 1 );
