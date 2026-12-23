<?php
/**
 * WPCPM_People_Owed: what the site still owes Airtable before the freeze, and `--write` for the registrations.
 *
 * - **The lines**, letter for letter: one for each count of `WPCPM_People_Guard::owed()` above 0 (the guard is the
 *   plugin's own, its reads stood in as its suite stands them in), each with its singular or plural; "Nothing is owed
 *   to Airtable." when every count is 0; whether either sync runs; when each is next due, in UTC. No line holds an
 *   address or a name of the registrations it counts.
 * - **`write()`**: every waiting or failed registration, oldest first, through the registration process with the
 *   client passed through, each outcome the process can answer counted; one at another state is never tried.
 * - **The freeze first, then the mode.** Frozen, in either mode, `write()` answers `wpcpm_people_frozen` with the
 *   freeze's line for a press with nothing typed, and reads and tries nothing; with the setting on it answers
 *   `wpcpm_owed_site_mode`, and so does the command without `--write`.
 * - **The command** prints the lines, or what `--write` did, and a refusal through `WP_CLI::error()`.
 * - **Off.** Nothing hooks the class: no file of the plugin but the command's wrapper names it.
 *
 * Run from the plugin root:  php bin/test-people-owed.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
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
class WP_User {
	public $ID = 0;
	public function __construct( $id ) { $this->ID = (int) $id; }
}
class WP_Post {
	public $ID; public $post_date_gmt; public $post_title = ''; public $post_status = 'private';
	public function __construct( array $a ) { foreach ( $a as $k => $v ) { $this->$k = $v; } }
}

function __( $t, $d = null ) { return $t; }
function _n( $single, $plural, $n, $d = null ) { return 1 === (int) $n ? $single : $plural; }
function absint( $n ) { return abs( (int) $n ); }
function get_current_user_id() { return 0; }
function wp_date( $format, $time, $zone = null ) { return gmdate( $format, (int) $time ); }

/**
 * Every read and write of the site, kept, so a refusal can be seen to read nothing.
 *
 * @param string $what The reader and what it was asked.
 */
function rec( $what ) {
	$GLOBALS['calls'][] = $what;
}

// The site, as the stand-ins read it; `site()` sets an empty one, off and not frozen.
$GLOBALS['S']     = array();
$GLOBALS['calls'] = array();

/*
 * The options. With `$GLOBALS['request_copies']` on, the process keeps a copy of each option it read, as WordPress
 * keeps one for as long as a command runs: an option once read, present or absent, is answered from the copy, so a
 * freeze another request writes straight into the table (`$GLOBALS['S']['opts']`) is not seen by `get_option()`.
 */
function get_option( $k, $d = false ) {
	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		if ( ! isset( $GLOBALS['copies'] ) || ! array_key_exists( $k, $GLOBALS['copies'] ) ) {
			$GLOBALS['copies'][ $k ] = array_key_exists( $k, $GLOBALS['S']['opts'] ) ? array( $GLOBALS['S']['opts'][ $k ] ) : array();
		}
		return $GLOBALS['copies'][ $k ] ? $GLOBALS['copies'][ $k ][0] : $d;
	}
	return array_key_exists( $k, $GLOBALS['S']['opts'] ) ? $GLOBALS['S']['opts'][ $k ] : $d;
}
if ( ! function_exists( 'maybe_unserialize' ) ) {
	function maybe_unserialize( $v ) { return is_string( $v ) && 1 === preg_match( '/^(a|O|s|i|b|d|N)[:;]/', $v ) ? unserialize( $v ) : $v; }
}
/**
 * `$wpdb`, for the one question asked of it: the freeze's row by its name (`WPCPM_People_Freeze::holds_fresh()`),
 * answered from the site's options, each read kept as sent (`$statements`). A read planted to fail
 * (`$GLOBALS['wpdb_fail_read']`, the option's name) answers null with the reason in `last_error`, as a lock wait does.
 */
class Owed_Options_Table {
	public $options    = 'wp_options';
	public $statements = array();
	public $last_error = '';
	public function prepare( $query, ...$args ) { return str_replace( '%s', "'" . addslashes( (string) $args[0] ) . "'", $query ); }
	public function get_var( $sql ) {
		$this->statements[] = (string) $sql;
		$this->last_error   = '';
		if ( ! preg_match( "/^SELECT option_value FROM wp_options WHERE option_name = '([^']*)'$/", (string) $sql, $m ) ) {
			$this->last_error = 'not modeled';
			return null;
		}
		if ( isset( $GLOBALS['wpdb_fail_read'] ) && $GLOBALS['wpdb_fail_read'] === $m[1] ) {
			$this->last_error = 'Lock wait timeout exceeded; try restarting transaction';
			return null;
		}
		return array_key_exists( $m[1], $GLOBALS['S']['opts'] ) ? serialize( $GLOBALS['S']['opts'][ $m[1] ] ) : null;
	}
}
$GLOBALS['wpdb'] = new Owed_Options_Table();
function get_users( array $args ) {
	rec( 'get_users:' . ( isset( $args['meta_key'] ) ? $args['meta_key'] : '' ) );
	return isset( $args['meta_key'] ) && 'wpcpm_mentor_row_pending' === $args['meta_key'] ? $GLOBALS['S']['pending'] : array();
}
function get_posts( array $args ) {
	rec( 'get_posts:' . $args['post_type'] );
	$out = array();
	if ( 'wpcpm_import_batch' !== $args['post_type'] || 'private' !== $args['post_status'] ) {
		return $out;
	}
	$clause = $args['meta_query'][0];
	foreach ( $GLOBALS['S']['batches'] as $id => $state ) {
		// The state asked as one value or, with `IN`, as a list.
		$asked = isset( $clause['compare'] ) && 'IN' === $clause['compare'] ? (array) $clause['value'] : ( ! isset( $clause['compare'] ) || '=' === $clause['compare'] ? array( $clause['value'] ) : array() );
		if ( '_wpcpm_batch_state' === $clause['key'] && in_array( $state, $asked, true ) ) {
			$out[] = $id;
		}
	}
	return $out;
}
function wp_next_scheduled( $hook ) { rec( 'wp_next_scheduled:' . $hook ); return isset( $GLOBALS['S']['next'][ $hook ] ) ? $GLOBALS['S']['next'][ $hook ] : false; }

/** The settings, as far as the mode reads them. */
class WPCPM_Settings {
	public static function get_value( $key, $default = null ) { return isset( $GLOBALS['S']['settings'][ $key ] ) ? $GLOBALS['S']['settings'][ $key ] : $default; }
}
/** The two syncs: whether each runs, and their events' names. */
class WPCPM_Students_Sync {
	const CRON_AUTO = 'wpcpm_students_daily';
	public static function is_running() { rec( 'students:is_running' ); return $GLOBALS['S']['running']['students']; }
}
class WPCPM_Mentors_Sync {
	const CRON_DAILY = 'wpcpm_mentors_daily';
	public static function is_running() { rec( 'mentors:is_running' ); return $GLOBALS['S']['running']['mentors']; }
}
/** The registrations: id => array( state, queued time, address, name ). */
class WPCPM_Student_Registration {
	const STATE_WAITING = 'waiting';
	const STATE_WRITTEN = 'written';
	const STATE_ACCOUNT = 'account';
	const STATE_ALREADY = 'already';
	const STATE_FAILED  = 'failed';
	const STATE_SPAM    = 'spam';
	public static function in_states( array $states, $limit = 0, $order = 'DESC', $without = '' ) {
		rec( 'registration:in_states:' . implode( ',', $states ) . ':' . $limit . ':' . $order . ':' . $without );
		$rows = array();
		foreach ( $GLOBALS['S']['registrations'] as $id => $row ) {
			if ( in_array( $row[0], $states, true ) ) {
				$rows[ $id ] = $row;
			}
		}
		uksort(
			$rows,
			static function ( $a, $b ) use ( $rows, $order ) {
				$by = $rows[ $a ][1] === $rows[ $b ][1] ? $a - $b : $rows[ $a ][1] - $rows[ $b ][1];
				return 'ASC' === $order ? $by : -$by;
			}
		);
		$out = array();
		foreach ( $rows as $id => $row ) {
			$out[] = new WP_Post( array( 'ID' => $id, 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $row[1] ), 'post_title' => $row[2] ) );
		}
		return $out;
	}
}
/** The registration process: each call kept, each answer from the site's map. */
class WPCPM_Student_Registration_Process {
	public static $calls = array();
	public static function process( $post_id, $airtable = null, $now = 0 ) {
		rec( 'process:' . $post_id );
		self::$calls[] = array( (int) $post_id, $airtable );
		// What another request does the moment this registration is written, as a check plants it: run once.
		if ( isset( $GLOBALS['S']['after_process'][ (int) $post_id ] ) ) {
			$then = $GLOBALS['S']['after_process'][ (int) $post_id ];
			unset( $GLOBALS['S']['after_process'][ (int) $post_id ] );
			$then();
		}
		return isset( $GLOBALS['S']['answers'][ (int) $post_id ] ) ? $GLOBALS['S']['answers'][ (int) $post_id ] : 'written';
	}
}
class WPCPM_Mentor_Provision {
	const USER_ROW_PENDING = 'wpcpm_mentor_row_pending';
}
class WPCPM_Student_Graduation {
	public static function owing() { rec( 'graduation:owing' ); return $GLOBALS['S']['owing']; }
}
class WPCPM_Institution_Import {
	const POST_TYPE      = 'wpcpm_import_batch';
	const META_STATE     = '_wpcpm_batch_state';
	const STATE_STAGED   = 'staged';
	const STATE_CREATING = 'creating';
	const STATE_DONE     = 'done';
	const STATE_BLOCKED  = 'blocked';
}
/** WP-CLI: what the command prints, kept; an error stops the command as WP-CLI's does. */
class WP_CLI {
	public static function log( $text ) { $GLOBALS['cli'][] = array( 'log', (string) $text ); }
	public static function success( $text ) { $GLOBALS['cli'][] = array( 'success', (string) $text ); }
	public static function error( $text ) {
		$GLOBALS['cli'][] = array( 'error', (string) $text );
		throw new RuntimeException( 'stopped' );
	}

	public static function get_config( $key = null ) {
		return false;
	}
}

// The mode, the freeze and its line, and the guard's counts are the plugin's own.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-guard.php';
$owed_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-owed.php';
if ( file_exists( $owed_file ) ) {
	require_once $owed_file;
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

/**
 * Call a method of the class under test, or answer what its absence is.
 *
 * @param string $method The method.
 * @param array  $args   Its arguments.
 * @return mixed
 */
function owed( $method, array $args = array() ) {
	if ( ! class_exists( 'WPCPM_People_Owed' ) ) {
		return 'no class';
	}
	return call_user_func_array( array( 'WPCPM_People_Owed', $method ), $args );
}

/**
 * Run the command and keep what it printed.
 *
 * @param array $assoc_args The command's options.
 * @return array Each line as array( kind, text ).
 */
function run_command( array $assoc_args ) {
	$GLOBALS['cli'] = array();
	try {
		owed( 'command', array( array(), $assoc_args ) );
	} catch ( RuntimeException $e ) {
		// WP_CLI::error() stops the command.
	}
	return $GLOBALS['cli'];
}

/**
 * A WP_Error as its code and message, or what it was.
 *
 * @param mixed $answer An answer.
 * @return mixed
 */
function said( $answer ) {
	return is_wp_error( $answer ) ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer;
}

// Wednesday 23 December 2026: the students sync next at 06:00 UTC, the mentors sync at 09:00.
const NOW            = 1797984000;
const STUDENTS_NEXT  = NOW + 6 * HOUR_IN_SECONDS;
const MENTORS_NEXT   = NOW + 9 * HOUR_IN_SECONDS;
const STUDENTS_LINE  = 'The students sync is next due at 2026-12-23 06:00 UTC.';
const MENTORS_LINE   = 'The mentors sync is next due at 2026-12-23 09:00 UTC.';
const REGISTRATIONS3 = '3 registrations are waiting or failed. Write them: Students > Registrations, Write it now, or wp wpcredits people_owed --write.';
const SITE_MODE      = 'The site keeps the students\' and mentors\' record now, so nothing is owed to Airtable. Nothing was written.';

/** A new request: what the freeze's class keeps for the rest of one request (a freeze it saw afresh) is gone. */
function freeze_new_request() {
	if ( class_exists( 'WPCPM_People_Freeze', false ) && property_exists( 'WPCPM_People_Freeze', 'seen_fresh' ) ) {
		Closure::bind( static function () { self::$seen_fresh = null; }, null, 'WPCPM_People_Freeze' )();
	}
}

/** A site off and not frozen, owing nothing, neither sync running, both scheduled. */
function site() {
	$GLOBALS['S'] = array(
		'opts'          => array(),
		'settings'      => array(),
		'running'       => array( 'students' => false, 'mentors' => false ),
		'next'          => array( 'wpcpm_students_daily' => STUDENTS_NEXT, 'wpcpm_mentors_daily' => MENTORS_NEXT ),
		'registrations' => array(),
		'answers'       => array(),
		'pending'       => array(),
		'owing'         => array(),
		'batches'       => array(),
	);
	freeze_new_request();
	$GLOBALS['calls']                           = array();
	WPCPM_Student_Registration_Process::$calls = array();
}

/** The site's debts: two waiting and one failed registration, one written; one mentor row, one graduation, one batch creating. */
function owing_site() {
	site();
	$GLOBALS['S']['registrations'] = array(
		41 => array( 'waiting', NOW - 3 * DAY_IN_SECONDS, 'zdzblo-one@example.org', 'Źdźbło Łąkowe' ),
		42 => array( 'failed', NOW - 5 * DAY_IN_SECONDS, 'padure-two@example.org', 'Pădure Înaltă' ),
		43 => array( 'waiting', NOW - DAY_IN_SECONDS, 'oasis-three@example.org', 'الواحة الخضراء' ),
		44 => array( 'written', NOW - 9 * DAY_IN_SECONDS, 'kakuu-four@example.org', '架空 花子' ),
	);
	$GLOBALS['S']['pending'] = array( 71 );
	$GLOBALS['S']['owing']   = array( 81 => array( 'missing' => array( 'graduation date' ) ) );
	$GLOBALS['S']['batches'] = array( 91 => 'creating', 92 => 'done' );
}

/** The record frozen until Monday 28 December, 02:00 UTC, as `WPCPM_People_Freeze::on()` stores it. */
function freeze_record() {
	$GLOBALS['S']['opts'][ WPCPM_People_Freeze::OPT ] = array(
		'since' => gmmktime( 0, 5, 0, 12, 28, 2026 ),
		'until' => gmmktime( 2, 0, 0, 12, 28, 2026 ),
		'by'    => 7,
		'moved' => 0,
	);
}

/** The freeze's line for a press with nothing typed. */
$card_line = "The program's records are being moved to this site. You can read everything; saving comes back by Monday 28 December, 02:00\u{00A0}UTC.";

echo "=== The class ===\n";

ck( 'the class is there', class_exists( 'WPCPM_People_Owed' ), true );

$public = array();
if ( class_exists( 'WPCPM_People_Owed' ) ) {
	foreach ( ( new ReflectionClass( 'WPCPM_People_Owed' ) )->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
		$public[] = $method->getName();
	}
	sort( $public );
}
ck( 'its public face: lines(), write(), command()', $public, array( 'command', 'lines', 'write' ) );

echo "\n=== lines(): what is owed, then the two syncs ===\n";

owing_site();
$lines = owed( 'lines' );
ck(
	'three registrations, one mentor row, one graduation, one school import; neither sync running; both next due, in UTC',
	$lines,
	array(
		REGISTRATIONS3,
		'1 mentor row is owed. On the application\'s page, press Write the Airtable row again.',
		'1 graduation is owed. The Students waiting to graduate card says what Airtable lacks for each.',
		'1 school import is being created. It carries on by itself, and Continue on the school\'s import page picks it up now.',
		'Neither sync is running.',
		STUDENTS_LINE,
		MENTORS_LINE,
	)
);

$found = array();
foreach ( $GLOBALS['S']['registrations'] as $row ) {
	foreach ( array( $row[2], $row[3], strstr( $row[2], '@', true ) ) as $needle ) {
		if ( false !== strpos( implode( "\n", (array) $lines ), $needle ) ) {
			$found[] = $needle;
		}
	}
}
ck( 'no line holds a registration\'s address, the address\'s name part or the name typed', $found, array() );
ck( 'no line holds an at sign', false === strpos( implode( "\n", (array) $lines ), '@' ), true );
ck( 'it writes nothing and tries nothing', WPCPM_Student_Registration_Process::$calls, array() );

owing_site();
$GLOBALS['S']['registrations'] = array( 41 => array( 'failed', NOW - DAY_IN_SECONDS, 'zdzblo-one@example.org', 'Źdźbło Łąkowe' ) );
$GLOBALS['S']['pending']       = array( 71, 72 );
$GLOBALS['S']['owing']         = array( 81 => array(), 82 => array() );
$GLOBALS['S']['batches']       = array( 91 => 'creating', 93 => 'blocked', 94 => 'creating' );
ck(
	'one registration and two of each other: the singular and the plurals',
	array_slice( (array) owed( 'lines' ), 0, 4 ),
	array(
		'1 registration is waiting or failed. Write it: Students > Registrations, Write it now, or wp wpcredits people_owed --write.',
		'2 mentor rows are owed. On each application\'s page, press Write the Airtable row again.',
		'2 graduations are owed. The Students waiting to graduate card says what Airtable lacks for each.',
		'2 school imports are being created. Each carries on by itself, and Continue on each school\'s import page picks it up now.',
	)
);

owing_site();
$GLOBALS['S']['pending'] = array();
$GLOBALS['S']['owing']   = array();
$GLOBALS['S']['batches'] = array( 92 => 'done' );
ck( 'only the counts above 0 have a line', array_slice( (array) owed( 'lines' ), 0, 2 ), array( REGISTRATIONS3, 'Neither sync is running.' ) );

site();
ck( 'nothing owed: the one sentence, then the syncs', owed( 'lines' ), array( 'Nothing is owed to Airtable.', 'Neither sync is running.', STUDENTS_LINE, MENTORS_LINE ) );

// A school import stopped part way is never resumed, so it owes Airtable nothing: no line counts it.
site();
$GLOBALS['S']['batches'] = array( 93 => 'blocked', 95 => 'blocked', 96 => 'staged', 92 => 'done' );
ck( 'school imports stopped part way (blocked), staged or done: nothing is owed', owed( 'lines' ), array( 'Nothing is owed to Airtable.', 'Neither sync is running.', STUDENTS_LINE, MENTORS_LINE ) );

site();
$GLOBALS['S']['running']['students'] = true;
ck( 'the students sync running', array_slice( (array) owed( 'lines' ), 1, 1 ), array( 'The students sync is running.' ) );

site();
$GLOBALS['S']['running']['mentors'] = true;
ck( 'the mentors sync running', array_slice( (array) owed( 'lines' ), 1, 1 ), array( 'The mentors sync is running.' ) );

site();
$GLOBALS['S']['running'] = array( 'students' => true, 'mentors' => true );
ck( 'both running: a line for each', array_slice( (array) owed( 'lines' ), 1, 2 ), array( 'The students sync is running.', 'The mentors sync is running.' ) );

site();
$GLOBALS['S']['next'] = array();
ck( 'neither scheduled', array_slice( (array) owed( 'lines' ), 2 ), array( 'The students sync is not scheduled.', 'The mentors sync is not scheduled.' ) );

site();
$GLOBALS['S']['next'] = array( 'wpcpm_mentors_daily' => MENTORS_NEXT );
ck( 'the students sync not scheduled, the mentors sync due', array_slice( (array) owed( 'lines' ), 2 ), array( 'The students sync is not scheduled.', MENTORS_LINE ) );

echo "\n=== write(): every waiting or failed registration through the process ===\n";

owing_site();
$GLOBALS['S']['registrations'][45] = array( 'failed', NOW - 2 * DAY_IN_SECONDS, 'zdzblo-five@example.org', 'Źdźbło Łąkowe' );
$GLOBALS['S']['registrations'][46] = array( 'account', NOW - 4 * DAY_IN_SECONDS, 'padure-six@example.org', 'Pădure Înaltă' );
$GLOBALS['S']['answers']           = array( 42 => 'written', 41 => 'failed', 45 => 'busy', 43 => 'account' );
$client                            = new stdClass();
$counts                            = owed( 'write', array( $client ) );
ck( 'three waiting and one failed... four calls, oldest first; the written and the account one not tried', array_map( static function ( $c ) { return $c[0]; }, WPCPM_Student_Registration_Process::$calls ), array( 42, 41, 45, 43 ) );
ck( 'the client is passed through to each call', array_map( static function ( $c ) use ( $client ) { return $c[1] === $client; }, WPCPM_Student_Registration_Process::$calls ), array( true, true, true, true ) );
ck( 'the registrations are read waiting and failed, every one, oldest first, held ones too', in_array( 'registration:in_states:waiting,failed:0:ASC:', $GLOBALS['calls'], true ), true );
ck( 'what each answered, counted, every outcome there', $counts, array( 'written' => 1, 'account' => 1, 'already' => 0, 'waiting' => 0, 'failed' => 1, 'busy' => 1, 'skipped' => 0 ) );

site();
$GLOBALS['S']['registrations'] = array(
	51 => array( 'waiting', NOW - 7 * DAY_IN_SECONDS, 'a-one@example.org', 'Źdźbło Łąkowe' ),
	52 => array( 'waiting', NOW - 6 * DAY_IN_SECONDS, 'a-two@example.org', 'Pădure Înaltă' ),
	53 => array( 'waiting', NOW - 5 * DAY_IN_SECONDS, 'a-three@example.org', 'الواحة الخضراء' ),
	54 => array( 'failed', NOW - 4 * DAY_IN_SECONDS, 'a-four@example.org', '架空 花子' ),
	55 => array( 'failed', NOW - 3 * DAY_IN_SECONDS, 'a-five@example.org', 'Źdźbło Łąkowe' ),
	56 => array( 'waiting', NOW - 2 * DAY_IN_SECONDS, 'a-six@example.org', 'Pădure Înaltă' ),
	57 => array( 'waiting', NOW - DAY_IN_SECONDS, 'a-seven@example.org', 'الواحة الخضراء' ),
);
$GLOBALS['S']['answers'] = array( 51 => 'written', 52 => 'account', 53 => 'already', 54 => 'waiting', 55 => 'failed', 56 => 'busy', 57 => 'skipped' );
ck( 'each of the seven answers the process gives is counted', owed( 'write' ), array( 'written' => 1, 'account' => 1, 'already' => 1, 'waiting' => 1, 'failed' => 1, 'busy' => 1, 'skipped' => 1 ) );
ck( 'and with no client given, none is passed', array_unique( array_map( static function ( $c ) { return null === $c[1]; }, WPCPM_Student_Registration_Process::$calls ) ), array( true ) );

site();
ck( 'none waiting: no call, every count 0', array( owed( 'write' ), WPCPM_Student_Registration_Process::$calls ), array( array( 'written' => 0, 'account' => 0, 'already' => 0, 'waiting' => 0, 'failed' => 0, 'busy' => 0, 'skipped' => 0 ), array() ) );

echo "\n=== The freeze first, then the mode ===\n";

owing_site();
freeze_record();
$GLOBALS['calls'] = array();
ck( 'frozen: wpcpm_people_frozen, with the freeze\'s line for a press with nothing typed', said( owed( 'write', array( new stdClass() ) ) ), array( 'wpcpm_people_frozen', $card_line ) );
ck( 'frozen: no registration read, none tried', array( $GLOBALS['calls'], WPCPM_Student_Registration_Process::$calls ), array( array(), array() ) );
ck( 'the line is not the sentence of a form that kept what was typed', false === strpos( $card_line, 'What you typed is kept' ), true );

owing_site();
freeze_record();
$GLOBALS['S']['settings'][ WPCPM_People::SETTING ] = true;
$GLOBALS['calls']                                  = array();
ck( 'frozen with the setting on (the switch\'s last two steps): the freeze answers, not the mode', said( owed( 'write' ) ), array( 'wpcpm_people_frozen', $card_line ) );
ck( 'and nothing is read or tried', array( $GLOBALS['calls'], WPCPM_Student_Registration_Process::$calls ), array( array(), array() ) );

owing_site();
$GLOBALS['S']['settings'][ WPCPM_People::SETTING ] = true;
$GLOBALS['calls']                                  = array();
ck( 'the setting on: wpcpm_owed_site_mode', said( owed( 'write' ) ), array( 'wpcpm_owed_site_mode', SITE_MODE ) );
ck( 'and nothing is read or tried', array( $GLOBALS['calls'], WPCPM_Student_Registration_Process::$calls ), array( array(), array() ) );

echo "\n=== The command ===\n";

owing_site();
ck(
	'people_owed prints the lines, one log each',
	run_command( array() ),
	array(
		array( 'log', REGISTRATIONS3 ),
		array( 'log', '1 mentor row is owed. On the application\'s page, press Write the Airtable row again.' ),
		array( 'log', '1 graduation is owed. The Students waiting to graduate card says what Airtable lacks for each.' ),
		array( 'log', '1 school import is being created. It carries on by itself, and Continue on the school\'s import page picks it up now.' ),
		array( 'log', 'Neither sync is running.' ),
		array( 'log', STUDENTS_LINE ),
		array( 'log', MENTORS_LINE ),
	)
);
ck( 'and tries nothing', WPCPM_Student_Registration_Process::$calls, array() );

owing_site();
freeze_record();
ck( 'frozen, people_owed still prints what is owed: reading goes on', count( run_command( array() ) ), 7 );

site();
$GLOBALS['S']['registrations'] = array(
	51 => array( 'waiting', NOW - 7 * DAY_IN_SECONDS, 'a-one@example.org', 'Źdźbło Łąkowe' ),
	52 => array( 'waiting', NOW - 6 * DAY_IN_SECONDS, 'a-two@example.org', 'Pădure Înaltă' ),
	53 => array( 'failed', NOW - 5 * DAY_IN_SECONDS, 'a-three@example.org', 'الواحة الخضراء' ),
	54 => array( 'failed', NOW - 4 * DAY_IN_SECONDS, 'a-four@example.org', '架空 花子' ),
);
$GLOBALS['S']['answers'] = array( 51 => 'written', 52 => 'written', 53 => 'failed', 54 => 'busy' );
ck(
	'--write: a line for each outcome counted, in the order written, account, already, waiting, failed, busy, settled',
	run_command( array( 'write' => true ) ),
	array(
		array( 'log', '2 registrations written.' ),
		array( 'log', '1 registration failed. Students > Registrations says why.' ),
		array( 'log', '1 registration not tried: another request holds its address. Run the command again.' ),
	)
);

site();
$GLOBALS['S']['registrations'] = array(
	51 => array( 'waiting', NOW - 7 * DAY_IN_SECONDS, 'a-one@example.org', 'Źdźbło Łąkowe' ),
	52 => array( 'waiting', NOW - 6 * DAY_IN_SECONDS, 'a-two@example.org', 'Pădure Înaltă' ),
	53 => array( 'waiting', NOW - 5 * DAY_IN_SECONDS, 'a-three@example.org', 'الواحة الخضراء' ),
	54 => array( 'failed', NOW - 4 * DAY_IN_SECONDS, 'a-four@example.org', '架空 花子' ),
	55 => array( 'failed', NOW - 3 * DAY_IN_SECONDS, 'a-five@example.org', 'Źdźbło Łąkowe' ),
	56 => array( 'waiting', NOW - 2 * DAY_IN_SECONDS, 'a-six@example.org', 'Pădure Înaltă' ),
	57 => array( 'waiting', NOW - DAY_IN_SECONDS, 'a-seven@example.org', 'الواحة الخضراء' ),
);
$GLOBALS['S']['answers'] = array( 51 => 'written', 52 => 'account', 53 => 'already', 54 => 'waiting', 55 => 'failed', 56 => 'busy', 57 => 'skipped' );
ck(
	'--write: each outcome\'s singular',
	run_command( array( 'write' => true ) ),
	array(
		array( 'log', '1 registration written.' ),
		array( 'log', '1 registration filed: its address has an account already.' ),
		array( 'log', '1 registration filed: registered already.' ),
		array( 'log', '1 registration still waiting. The hourly run tries it again.' ),
		array( 'log', '1 registration failed. Students > Registrations says why.' ),
		array( 'log', '1 registration not tried: another request holds its address. Run the command again.' ),
		array( 'log', '1 registration settled meanwhile.' ),
	)
);
foreach ( $GLOBALS['S']['registrations'] as $id => $row ) {
	$GLOBALS['S']['registrations'][ $id + 10 ] = $row;
	$GLOBALS['S']['answers'][ $id + 10 ]       = $GLOBALS['S']['answers'][ $id ];
}
ck(
	'--write: each outcome\'s plural',
	run_command( array( 'write' => true ) ),
	array(
		array( 'log', '2 registrations written.' ),
		array( 'log', '2 registrations filed: their addresses have accounts already.' ),
		array( 'log', '2 registrations filed: registered already.' ),
		array( 'log', '2 registrations still waiting. The hourly run tries them again.' ),
		array( 'log', '2 registrations failed. Students > Registrations says why.' ),
		array( 'log', '2 registrations not tried: other requests hold their addresses. Run the command again.' ),
		array( 'log', '2 registrations settled meanwhile.' ),
	)
);

site();
ck( '--write with none waiting', run_command( array( 'write' => true ) ), array( array( 'log', 'No registration is waiting or failed, so nothing was written.' ) ) );

owing_site();
freeze_record();
ck( '--write frozen: the refusal through WP_CLI::error(), nothing tried', array( run_command( array( 'write' => true ) ), WPCPM_Student_Registration_Process::$calls ), array( array( array( 'error', $card_line ) ), array() ) );

owing_site();
$GLOBALS['S']['settings'][ WPCPM_People::SETTING ] = true;
ck( '--write with the setting on: the site\'s sentence through WP_CLI::error()', array( run_command( array( 'write' => true ) ), WPCPM_Student_Registration_Process::$calls ), array( array( array( 'error', SITE_MODE ) ), array() ) );
$GLOBALS['calls'] = array();
ck( 'people_owed with the setting on: the same, and nothing read', array( run_command( array() ), $GLOBALS['calls'] ), array( array( array( 'error', SITE_MODE ) ), array() ) );

echo "\n=== --write asks the freeze afresh before each registration ===\n";

/*
 * The command runs in one process that keeps its copy of each option it read: one that read "not frozen" at its start
 * goes on being told so by `holds()`. It writes one registration after another, so it asks the freeze's own row
 * (`holds_fresh()`) before each; once it answers frozen, that registration and every one after it waits, as each
 * answers while the record is frozen, and the command says so.
 */

/** The read of the freeze's row, as `holds_fresh()` sends it. */
const FREEZE_READ = "SELECT option_value FROM wp_options WHERE option_name = 'wpcpm_people_freeze'";

/**
 * `--write` over three waiting registrations, the process keeping its copies.
 *
 * @param string $when `never`, or `behind`: the freeze written into the table the moment the first is written.
 * @param bool   $fail Whether the read of the freeze's row fails.
 * @return array{printed: array, tried: int[], reads: int, others: string[]}
 */
function write_with_freeze( $when, $fail = false ) {
	site();
	$GLOBALS['S']['registrations'] = array(
		61 => array( 'waiting', NOW - 3 * DAY_IN_SECONDS, 'b-one@example.org', 'Invented One' ),
		62 => array( 'waiting', NOW - 2 * DAY_IN_SECONDS, 'b-two@example.org', 'Invented Two' ),
		63 => array( 'failed', NOW - DAY_IN_SECONDS, 'b-three@example.org', 'Invented Three' ),
	);
	if ( 'behind' === $when ) {
		$GLOBALS['S']['after_process'][61] = 'freeze_record';
	}
	$GLOBALS['copies']            = array();
	$GLOBALS['request_copies']    = true;
	$GLOBALS['wpdb']->statements  = array();
	$GLOBALS['wpdb_fail_read']    = $fail ? WPCPM_People_Freeze::OPT : null;
	$printed                      = run_command( array( 'write' => true ) );
	$GLOBALS['request_copies']    = false;
	$GLOBALS['wpdb_fail_read']    = null;
	$reads                        = 0;
	$others                       = array();
	foreach ( $GLOBALS['wpdb']->statements as $sql ) {
		if ( FREEZE_READ === $sql ) {
			++$reads;
		} else {
			$others[] = $sql;
		}
	}
	return array(
		'printed' => $printed,
		'tried'   => array_column( WPCPM_Student_Registration_Process::$calls, 0 ),
		'reads'   => $reads,
		'others'  => $others,
	);
}

ck(
	'never frozen: all three written, the freeze\'s row read once a registration and nothing else sent',
	write_with_freeze( 'never' ),
	array( 'printed' => array( array( 'log', '3 registrations written.' ) ), 'tried' => array( 61, 62, 63 ), 'reads' => 3, 'others' => array() )
);
ck(
	'the freeze begun behind the process\'s back as the first is written: the second and third are not tried, nothing is asked of Airtable for them, and the command says one written and two still waiting',
	write_with_freeze( 'behind' ),
	array(
		'printed' => array( array( 'log', '1 registration written.' ), array( 'log', '2 registrations still waiting. The hourly run tries them again.' ) ),
		'tried'   => array( 61 ),
		'reads'   => 2,
		'others'  => array(),
	)
);
ck(
	'the read of the freeze\'s row failing: none tried, and the command says all three still waiting',
	write_with_freeze( 'never', true ),
	array( 'printed' => array( array( 'log', '3 registrations still waiting. The hourly run tries them again.' ) ), 'tried' => array(), 'reads' => 1, 'others' => array() )
);
site();

echo "\n=== Off: nothing reaches the class but the command ===\n";

$named = array();
$files = array_merge(
	array( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php', WPCPM_PLUGIN_DIR . 'uninstall.php' ),
	iterator_to_array( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ), false )
);
foreach ( $files as $file ) {
	$path = (string) $file;
	if ( '.php' !== substr( $path, -4 ) || ! is_file( $path ) ) {
		continue;
	}
	$source = (string) file_get_contents( $path );
	if ( false !== strpos( $source, 'WPCPM_People_Owed' ) && basename( $path ) !== 'class-wpcpm-people-owed.php' ) {
		$named[] = substr( $path, strlen( WPCPM_PLUGIN_DIR ) );
	}
}
sort( $named );
ck( 'no file of the plugin names the class but the command\'s wrapper', array_values( array_diff( $named, array( 'includes/class-wpcpm-cli.php' ) ) ), array() );

$own = file_exists( $owed_file ) ? (string) file_get_contents( $owed_file ) : '';
ck( 'the class hooks nothing and schedules nothing', 0 === preg_match( '/\b(add_action|add_filter|wp_schedule_event|wp_schedule_single_event|register_rest_route|add_menu_page|add_submenu_page)\s*\(/', $own ) && '' !== $own, true );
ck( 'the mode is asked through WPCPM_People::on_site() alone, the freeze through holds() and, before each registration written, holds_fresh()', array( substr_count( $own, 'WPCPM_People::on_site()' ), substr_count( $own, 'WPCPM_People_Freeze::holds()' ), substr_count( $own, 'WPCPM_People_Freeze::holds_fresh()' ), substr_count( $own, 'people_on_site' ) ), array( 2, 1, 2, 0 ) );

echo "\n" . ( $checks - $fail ) . " of $checks checks passed.\n";
exit( $fail > 0 ? 1 : 0 );
