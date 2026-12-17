<?php
/**
 * The Student Duplicate Finder's scan: three tables read every three hours, duplicates kept.
 *
 * What each block pins, and why:
 *
 * - **It runs where the three syncs do not.** The shared three-hour recurrence, registered before
 *   the event is placed (an event on a recurrence WordPress cannot name is dropped without a word),
 *   150 minutes into the cycle.
 * - A run reads Students, Students Reports and Feedback page by page and keeps **only** the
 *   addresses with more than one row in some table, each classified by the real rules. A row with
 *   no address is counted and left out: it cannot be grouped.
 * - What the site points at is read by value from user and post meta, so a row a site account uses
 *   is locked; the finder's own copies are not a reason to keep a row, nor is the site's record of
 *   students and mentors or its history rows (section 11, item 166).
 * - **A failed or an empty read ends the run and keeps the last good list** (spec decision 3.4),
 *   instead of the sync behavior of staying "running" with no next tick. So does a failed read
 *   of what the site points at, which is never "nothing points at these rows" (DUPLICATES-3).
 * - Cancel keeps the list too, and a deletion takes its rows out of the stored list at once.
 *
 * Fixtures are synthetic: example.test addresses and record IDs that spell what they are.
 *
 * Run from the plugin root:  php bin/test-duplicates-scan.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['opts']       = array();
$GLOBALS['cron']       = array();
$GLOBALS['recurrence'] = array();
$GLOBALS['pages']      = array();
$GLOBALS['fail_page']  = array();
$GLOBALS['usermeta']   = array();
$GLOBALS['postmeta']   = array();
$GLOBALS['connected']  = true;
$GLOBALS['interval']   = false;
$GLOBALS['fail_query'] = '';
$GLOBALS['null_query'] = '';

class WP_Error {
	private $code, $message, $data;
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function add_action( $hook, $callback = null, $priority = 10, $args = 1 ) { $GLOBALS['actions'][ $hook ] = $callback; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; $GLOBALS['autoload'][ $k ] = $a; return true; }
function add_option( $k, $v, $dep = '', $a = null ) {
	if ( array_key_exists( $k, $GLOBALS['opts'] ) ) {
		return false;
	}
	$GLOBALS['opts'][ $k ] = $v;
	return true;
}
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function wp_next_scheduled( $hook ) { return isset( $GLOBALS['cron'][ $hook ] ) ? $GLOBALS['cron'][ $hook ] : false; }
function wp_get_schedules() {
	$schedules = array( 'daily' => array( 'interval' => DAY_IN_SECONDS ) );
	if ( $GLOBALS['interval'] ) {
		$schedules['wpcpm_three_hours'] = array( 'interval' => 3 * HOUR_IN_SECONDS );
	}
	return $schedules;
}
function wp_schedule_event( $ts, $recurrence, $hook ) {
	if ( ! isset( wp_get_schedules()[ $recurrence ] ) ) {
		return false;
	}
	$GLOBALS['cron'][ $hook ]       = $ts;
	$GLOBALS['recurrence'][ $hook ] = $recurrence;
	return true;
}
function wp_schedule_single_event( $ts, $hook ) { $GLOBALS['cron'][ $hook ] = $ts; return true; }
function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['cron'][ $hook ], $GLOBALS['recurrence'][ $hook ] ); return 0; }
function wp_get_scheduled_event( $hook ) {
	if ( ! isset( $GLOBALS['cron'][ $hook ] ) ) {
		return false;
	}
	return (object) array(
		'hook'      => $hook,
		'timestamp' => $GLOBALS['cron'][ $hook ],
		'schedule'  => isset( $GLOBALS['recurrence'][ $hook ] ) ? $GLOBALS['recurrence'][ $hook ] : false,
	);
}

/* ---- the other pieces, stubbed to their contracts ----------------------- */

/** The client: pages handed out from $GLOBALS['pages'][ table ], the offset being the page index. */
class WPCPM_Airtable {
	public function __construct( $settings = null ) {}
	public function fetch_page( $table, array $args = array() ) {
		$GLOBALS['fetched'][] = $table;
		$index = empty( $args['offset'] ) ? 0 : (int) $args['offset'];
		if ( isset( $GLOBALS['fail_page'][ $table ] ) && $GLOBALS['fail_page'][ $table ] === $index ) {
			return new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 503): no further detail' );
		}
		$pages = isset( $GLOBALS['pages'][ $table ] ) ? $GLOBALS['pages'][ $table ] : array();
		return array(
			'records' => isset( $pages[ $index ] ) ? $pages[ $index ] : array(),
			'offset'  => isset( $pages[ $index + 1 ] ) ? (string) ( $index + 1 ) : null,
		);
	}
	public static function is_record_id( $value ) { return is_scalar( $value ) && 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) ); }
}
class WPCPM_Settings {
	public static function get() { return array( 'students_table' => 'tblSTUDENTS', 'reports_table' => 'tblREPORTS', 'feedback_table' => 'tblFEEDBACK' ); }
	public static function is_connected() { return $GLOBALS['connected']; }
	/** The reader's one setting, `people_on_site`, from `$GLOBALS['on_site']`: off unless a check turns it on. */
	public static function get_value( $key, $fallback = null ) { return 'people_on_site' === $key ? ! empty( $GLOBALS['on_site'] ) : $fallback; }
}
/** The three-hour recurrence is the students sync's; this stand-in only records that it was asked for. */
class WPCPM_Students_Sync {
	const EVERY_THREE_HOURS = 'wpcpm_three_hours';
	public static function register_interval() { $GLOBALS['interval'] = true; }
	public static function cycle_start() { return 1789000000; }
}
class WPCPM_Mentors_Sync {
	public static function tracked_statuses( $settings = null ) {
		$active = array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Designer Track', 'Paused', 'Pending graduation' );
		return array( 'active' => $active, 'past' => array( 'Graduate', 'Dropped out' ), 'all' => $active );
	}
}
class WPCPM_Program {
	public static function labels() { return array( 'In Sensei' => '150h', 'Developer Track' => 'Developer Track' ); }
	public static function track( $status ) { return 'In Sensei' === $status ? '150h' : 'dev'; }
}
class WPCPM_Student_Report_Form {
	public static function fields( $track ) {
		return '150h' === $track
			? array( 'Beginner WordPress User - final grade' => array(), 'Post Reflection: Building Your Personal Website' => array() )
			: array( 'Beginner WordPress Developer' => array(), 'Post Reflection: Building Your Personal Website' => array() );
	}
}

/**
 * Reads by value from user meta and post meta, the two queries `refs_for()` makes.
 *
 * A query named in $GLOBALS['fail_query'] fails the way wpdb's does: an empty list, with the
 * reason in `last_error`, which every query resets first. A query named in $GLOBALS['null_query']
 * answers null, what `get_results()` gives a statement `prepare()` could not build, while the
 * other query answers as usual, so each query's own check is what must catch it.
 */
class Test_WPDB {
	public $usermeta = 'wp_usermeta', $postmeta = 'wp_postmeta', $posts = 'wp_posts', $last_error = '';
	public function prepare( $sql, $args ) { return array( $sql, (array) $args ); }
	public function get_results( $prepared, $output = null ) {
		$this->last_error = '';
		list( $sql, $ids ) = $prepared;
		if ( '' !== $GLOBALS['null_query'] && false !== strpos( $sql, $GLOBALS['null_query'] ) ) {
			return null;
		}
		if ( '' !== $GLOBALS['fail_query'] && false !== strpos( $sql, $GLOBALS['fail_query'] ) ) {
			$this->last_error = 'Lock wait timeout exceeded; try restarting transaction';
			return array();
		}
		$rows = array();
		$from = false !== strpos( $sql, 'wp_usermeta' ) ? $GLOBALS['usermeta'] : $GLOBALS['postmeta'];
		foreach ( $from as $row ) {
			if ( in_array( $row['meta_value'], $ids, true ) ) {
				$rows[] = $row;
			}
		}
		return $rows;
	}
}
$GLOBALS['wpdb'] = new Test_WPDB();

require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-duplicate-rules.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-duplicates-scan.php';
// The reader the scan asks whether the site keeps the record: off in every block but the one about it.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
// The freeze, under which nothing books the scan either: not frozen in every block but its own.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';

$fails = 0;
$total = 0;

/**
 * Assert and report.
 *
 * @param string $label What is being checked.
 * @param mixed  $got   Actual.
 * @param mixed  $want  Expected.
 */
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

/**
 * A record ID that says what it is.
 *
 * @param string $tag Up to fourteen letters and digits.
 * @return string
 */
function rid( $tag ) {
	return 'rec' . str_pad( strtoupper( $tag ), 14, '0' );
}

/**
 * A record in the shape the API returns.
 *
 * @param string $tag     Record ID tag.
 * @param string $created ISO 8601.
 * @param array  $fields  Cells.
 * @return array
 */
function record( $tag, $created, array $fields ) {
	return array(
		'id'          => rid( $tag ),
		'createdTime' => $created,
		'fields'      => $fields,
	);
}

/** Run ticks until the scan stops, the way the screen's poll does. */
function run_to_end() {
	for ( $i = 0; $i < 50 && WPCPM_Duplicates_Scan::is_running(); $i++ ) {
		WPCPM_Duplicates_Scan::run_tick( WPCPM_Duplicates_Scan::BUDGET_AJAX );
	}
}

/**
 * The base the scan reads: one student applied twice (every table twice), one student once, a
 * Students row with no address, and the same address spelled once in capitals.
 */
function base() {
	$GLOBALS['pages'] = array(
		'tblSTUDENTS' => array(
			array(
				record( 'stuold', '2026-01-27T10:00:00.000Z', array( 'Email' => 'student@example.test', 'Full Name' => 'A Student', 'Status' => 'Not moving forward' ) ),
				record( 'stuonce', '2026-03-01T10:00:00.000Z', array( 'Email' => 'once@example.test', 'Full Name' => 'Once Only', 'Status' => 'In Sensei' ) ),
			),
			array(
				record( 'stunomail', '2026-03-02T10:00:00.000Z', array( 'Full Name' => 'No Address', 'Status' => 'Interested' ) ),
			),
			array(
				record( 'stunew', '2026-09-09T10:00:00.000Z', array( 'Email' => 'Student@Example.test', 'Full Name' => 'A Student', 'Status' => 'In Sensei' ) ),
			),
		),
		'tblREPORTS'  => array(
			array(
				record( 'repold', '2026-02-02T10:00:00.000Z', array( 'Email' => 'student@example.test', 'Name' => 'A Student', 'Status' => 'Not moving forward' ) ),
				record( 'reponce', '2026-03-01T10:00:00.000Z', array( 'Email' => 'once@example.test', 'Name' => 'Once Only', 'Status' => 'In Sensei', 'Beginner WordPress User - final grade' => 90 ) ),
			),
			array(
				record( 'repnew', '2026-09-09T10:00:05.000Z', array( 'Email' => 'student@example.test', 'Name' => 'A Student', 'Status' => 'In Sensei' ) ),
			),
		),
		'tblFEEDBACK' => array(
			array(
				record( 'fbold', '2026-02-02T10:00:00.000Z', array( 'Email' => 'student@example.test', 'Name' => 'A Student' ) ),
				record( 'fbnew', '2026-09-09T10:00:05.000Z', array( 'Email' => 'student@example.test', 'Name' => 'A Student', 'Course' => 'In Sensei' ) ),
				record( 'fbonce', '2026-03-01T10:00:00.000Z', array( 'Email' => 'once@example.test', 'Name' => 'Once Only', 'Course' => 'In Sensei' ) ),
			),
		),
	);
}

$key = WPCPM_Duplicate_Rules::key( 'student@example.test' );

/* ---- the schedule ------------------------------------------------------- */

echo "\n=== The schedule ===\n";

WPCPM_Duplicates_Scan::register_cron();
ck( 'the recurring run is on the shared three-hour recurrence, registered before it was placed', array( $GLOBALS['interval'], $GLOBALS['recurrence'][ WPCPM_Duplicates_Scan::CRON_SCAN ] ), array( true, 'wpcpm_three_hours' ) );
ck( '150 minutes into the cycle, inside it', array( $GLOBALS['cron'][ WPCPM_Duplicates_Scan::CRON_SCAN ] - 1789000000, WPCPM_Duplicates_Scan::SCHEDULE_OFFSET_MINUTES < 180 ), array( 150 * 60, true ) );
ck( 'both events hooked', array( isset( $GLOBALS['actions'][ WPCPM_Duplicates_Scan::CRON_SCAN ] ), isset( $GLOBALS['actions'][ WPCPM_Duplicates_Scan::CRON_TICK ] ) ), array( true, true ) );

$GLOBALS['cron'][ WPCPM_Duplicates_Scan::CRON_SCAN ]       = 123;
$GLOBALS['recurrence'][ WPCPM_Duplicates_Scan::CRON_SCAN ] = 'daily';
WPCPM_Duplicates_Scan::schedule();
ck( 'an event on another recurrence is moved onto this one', $GLOBALS['recurrence'][ WPCPM_Duplicates_Scan::CRON_SCAN ], 'wpcpm_three_hours' );

/* ---- starting ----------------------------------------------------------- */

echo "\n=== Starting ===\n";

$GLOBALS['connected'] = false;
ck( 'without an Airtable connection it will not start, and says why', array( WPCPM_Duplicates_Scan::start()->get_error_code(), WPCPM_Duplicates_Scan::is_running(), '' !== get_option( WPCPM_Duplicates_Scan::OPT_ERROR, '' ) ), array( 'wpcpm_not_connected', false, true ) );
$GLOBALS['connected'] = true;

base();
ck( 'a run starts on Students', array( WPCPM_Duplicates_Scan::start(), WPCPM_Duplicates_Scan::is_running(), get_option( WPCPM_Duplicates_Scan::OPT_STATE )['phase'] ), array( true, true, 'students' ) );
$state = get_option( WPCPM_Duplicates_Scan::OPT_STATE );
ck( 'with the context read once: the active statuses, and every track\'s report-form columns', array( $state['context']['live'][0], $state['context']['work_columns'] ), array( 'In Sensei', array( 'Beginner WordPress User - final grade', 'Post Reflection: Building Your Personal Website', 'Beginner WordPress Developer' ) ) );
ck( 'the working state is not autoloaded', $GLOBALS['autoload'][ WPCPM_Duplicates_Scan::OPT_STATE ], false );
ck( 'and the next tick is on the clock', false !== wp_next_scheduled( WPCPM_Duplicates_Scan::CRON_TICK ), true );

/* ---- a run -------------------------------------------------------------- */

echo "\n=== A run ===\n";

$GLOBALS['usermeta'] = array( array( 'user_id' => 9, 'meta_key' => 'wpcpm_student_record_id', 'meta_value' => rid( 'repnew' ) ) );
$GLOBALS['postmeta'] = array(
	array( 'ID' => 501, 'post_type' => 'wpcpm_mentor_note', 'post_status' => 'private', 'meta_key' => '_wpcpm_student_record', 'meta_value' => rid( 'repnew' ) ),
	array( 'ID' => 502, 'post_type' => 'wpcpm_dup_copy', 'post_status' => 'private', 'meta_key' => '_wpcpm_dup_record', 'meta_value' => rid( 'fbold' ) ),
);

run_to_end();
$report = WPCPM_Duplicates_Scan::report();

ck( 'it read the three tables, page by page', $GLOBALS['fetched'], array( 'tblSTUDENTS', 'tblSTUDENTS', 'tblSTUDENTS', 'tblREPORTS', 'tblREPORTS', 'tblFEEDBACK' ) );
ck( 'and finished: no working state, no lock, no tick, the time recorded', array( WPCPM_Duplicates_Scan::is_running(), get_option( WPCPM_Duplicates_Scan::OPT_LOCK, 'none' ), wp_next_scheduled( WPCPM_Duplicates_Scan::CRON_TICK ), WPCPM_Duplicates_Scan::last_read() > 0 ), array( false, 'none', false, true ) );
ck( 'the report counts every row read, and the one with no address', array( $report['totals'], $report['no_email'] ), array( array( 'students' => 4, 'reports' => 3, 'feedback' => 3 ), 1 ) );
ck( 'it keeps only the address with more than one row, whatever its capitals', array_keys( $report['groups'] ), array( $key ) );
ck( 'the student is headed with a name and an address', array( $report['groups'][ $key ]['name'], strtolower( $report['groups'][ $key ]['email'] ) ), array( 'A Student', 'student@example.test' ) );
ck( 'and flagged for the two spellings', $report['groups'][ $key ]['flags'], array( 'spelling' ) );

$by_id = array();
foreach ( $report['groups'][ $key ]['rows'] as $rows ) {
	foreach ( $rows as $row ) {
		$by_id[ $row['id'] ] = $row;
	}
}
ck( 'each row carries the rules\' proposal', array( $by_id[ rid( 'stuold' ) ]['proposal'], $by_id[ rid( 'repold' ) ]['proposal'], $by_id[ rid( 'fbold' ) ]['proposal'] ), array( 'delete', 'delete', 'delete' ) );
ck( 'the report row a site account and a mentor note point at is locked', array( $by_id[ rid( 'repnew' ) ]['locked'], count( $report['groups'][ $key ]['refs'][ rid( 'repnew' ) ] ) ), array( true, 2 ) );
ck( 'the finder\'s own copy of a row is no reason to keep it', array( $by_id[ rid( 'fbold' ) ]['locked'], isset( $report['groups'][ $key ]['refs'][ rid( 'fbold' ) ] ) ), array( false, false ) );
ck( 'the counts the tiles read', $report['counts'], array( 'addresses' => 1, 'ready' => 1, 'decide' => 0, 'candidates' => array( 'students' => 1, 'reports' => 1, 'feedback' => 1 ), 'held' => array( 'students' => 0, 'reports' => 0, 'feedback' => 0 ) ) );
ck( 'the report is not autoloaded', $GLOBALS['autoload'][ WPCPM_Duplicates_Scan::OPT_REPORT ], false );

/* ---- failing closed ------------------------------------------------------- */

echo "\n=== A failed or an empty read ends the run and keeps the last list ===\n";

$good               = $report;
$GLOBALS['fetched'] = array();
$GLOBALS['fail_page'] = array( 'tblREPORTS' => 1 );
WPCPM_Duplicates_Scan::start();
run_to_end();
ck( 'a page Airtable refused ends the run: not running, no state, no tick', array( WPCPM_Duplicates_Scan::is_running(), get_option( WPCPM_Duplicates_Scan::OPT_STATE, 'none' ), wp_next_scheduled( WPCPM_Duplicates_Scan::CRON_TICK ) ), array( false, 'none', false ) );
ck( 'the error is kept for the screen', get_option( WPCPM_Duplicates_Scan::OPT_ERROR ), 'Airtable request failed (HTTP 503): no further detail' );
ck( 'and the last good list stands', WPCPM_Duplicates_Scan::report(), $good );
ck( 'so the next run can start', WPCPM_Duplicates_Scan::start(), true );
$GLOBALS['fail_page'] = array();
WPCPM_Duplicates_Scan::cancel();

$GLOBALS['pages']['tblFEEDBACK'] = array( array() );
WPCPM_Duplicates_Scan::start();
run_to_end();
ck( 'a table that answers with no rows at all is an error, not a base without students', get_option( WPCPM_Duplicates_Scan::OPT_ERROR ), 'Airtable returned no rows for feedback_table, so the last list is kept.' );
ck( 'and the last good list stands', WPCPM_Duplicates_Scan::report(), $good );
base();

// What the site points at is what locks a row, so a read of it that failed is not "nothing
// points at these rows": one check for each of the two queries (DUPLICATES-3).
foreach ( array( 'wp_usermeta' => 'user meta', 'wp_postmeta' => 'post meta' ) as $table => $words ) {
	$GLOBALS['fail_query'] = $table;
	WPCPM_Duplicates_Scan::start();
	run_to_end();
	$GLOBALS['fail_query'] = '';
	ck( 'a failed read of what the site points at, in ' . $words . ', ends the run, says so and keeps the last good list', array( WPCPM_Duplicates_Scan::is_running(), get_option( WPCPM_Duplicates_Scan::OPT_ERROR, 'none' ), WPCPM_Duplicates_Scan::report() === $good ), array( false, 'The site\'s database did not answer which of its records point at these rows.', true ) );
}

// One query at a time, the other answering as usual, so each query's own check must catch it.
foreach ( array( 'wp_usermeta' => 'user meta', 'wp_postmeta' => 'post meta' ) as $table => $words ) {
	$GLOBALS['null_query'] = $table;
	$refs                  = WPCPM_Duplicates_Scan::refs_for( array( rid( 'repnew' ) ) );
	$GLOBALS['null_query'] = '';
	ck( 'and so is an answer from ' . $words . ' that is not a list, which a statement that could not be prepared gives', is_wp_error( $refs ) ? $refs->get_error_code() : $refs, 'wpcpm_duplicates_refs' );
}

WPCPM_Duplicates_Scan::start();
WPCPM_Duplicates_Scan::cancel();
ck( 'Cancel stops the run and keeps the list', array( WPCPM_Duplicates_Scan::is_running(), WPCPM_Duplicates_Scan::report() === $good ), array( false, true ) );

/* ---- the lock and progress ------------------------------------------------ */

echo "\n=== The lock, and what the progress bar reads ===\n";

WPCPM_Duplicates_Scan::start();
$GLOBALS['opts'][ WPCPM_Duplicates_Scan::OPT_LOCK ] = time();
WPCPM_Duplicates_Scan::run_tick( 1 );
ck( 'a tick another request holds the lock for does nothing', get_option( WPCPM_Duplicates_Scan::OPT_STATE )['phase'], 'students' );
$progress = WPCPM_Duplicates_Scan::progress();
ck( 'the progress carries every key assets/js/admin.js reads', array_keys( $progress ), array( 'running', 'phase', 'label', 'detail', 'percent', 'step', 'step_total', 'step_label', 'stats', 'elapsed', 'idle', 'error', 'stalled' ) );
ck( 'the first phase, as the bar words it', array( $progress['label'], $progress['step_label'], $progress['percent'] ), array( 'Reading Students…', 'Step 1 of 4', 0 ) );
$GLOBALS['opts'][ WPCPM_Duplicates_Scan::OPT_LOCK ] = time() - WPCPM_Duplicates_Scan::LOCK_TIMEOUT - 5;
run_to_end();
ck( 'a stale lock is taken over and the run finishes', array( WPCPM_Duplicates_Scan::is_running(), array_keys( WPCPM_Duplicates_Scan::report()['groups'] ) ), array( false, array( $key ) ) );

/* ---- a delete, reflected at once ------------------------------------------ */

echo "\n=== Deleted rows leave the stored list at once ===\n";

WPCPM_Duplicates_Scan::drop_deleted( array( array( 'key' => $key, 'table' => 'feedback', 'id' => rid( 'fbold' ) ) ) );
$after = WPCPM_Duplicates_Scan::report();
ck( 'one row gone: the student stays, with two tables still doubled', array( array_keys( $after['groups'] ), $after['groups'][ $key ]['counts'], $after['totals']['feedback'] ), array( array( $key ), array( 'students' => 2, 'reports' => 2, 'feedback' => 1 ), 2 ) );

WPCPM_Duplicates_Scan::drop_deleted(
	array(
		array( 'key' => $key, 'table' => 'students', 'id' => rid( 'stuold' ) ),
		array( 'key' => $key, 'table' => 'reports', 'id' => rid( 'repold' ) ),
	)
);
$after = WPCPM_Duplicates_Scan::report();
ck( 'the rest gone: the student leaves the list and the counts say so', array( $after['groups'], $after['counts']['addresses'], $after['counts']['ready'] ), array( array(), 0, 0 ) );

/* ---- an address typed with a space around it ------------------------------ */

echo "\n=== An address typed with a space around it ===\n";

base();
$GLOBALS['pages']['tblFEEDBACK'][0][] = record( 'fbpad', '2026-03-05T10:00:00.000Z', array( 'Email' => ' once@example.test ', 'Name' => 'Once Only', 'Course' => 'In Sensei' ) );
WPCPM_Duplicates_Scan::start();
run_to_end();
$once = WPCPM_Duplicate_Rules::key( 'once@example.test' );
$pad  = WPCPM_Duplicates_Scan::report();
ck( 'is grouped with the student\'s other rows, and flagged as a second spelling (DUPLICATES-4)', isset( $pad['groups'][ $once ] ) ? array( $pad['groups'][ $once ]['counts'], $pad['groups'][ $once ]['flags'] ) : array(), array( array( 'students' => 1, 'reports' => 1, 'feedback' => 2 ), array( 'spelling' ) ) );
base();

/* ---- the site's record of students and mentors ---------------------------- */

echo "\n=== The site's record is no reason to keep a row (section 11, item 166) ===\n";

/**
 * As the stand-in above, and it answers the third read `refs_for()` makes: which of the history rows found are the
 * record's (an `_wpcpm_log_enrollment` or `_wpcpm_log_mentor_rec` row on the post). Every statement is kept.
 */
class Test_WPDB_Record extends Test_WPDB {
	public $asked = array();
	public function get_results( $prepared, $output = null ) {
		list( $sql, $args ) = $prepared;
		$this->asked[]      = $sql;
		if ( false === strpos( $sql, 'SELECT post_id' ) ) {
			return parent::get_results( $prepared, $output );
		}
		$this->last_error = '';
		if ( ! empty( $GLOBALS['fail_history'] ) ) {
			$this->last_error = 'Lock wait timeout exceeded; try restarting transaction';
			return array();
		}
		$keys = array_slice( $args, 0, 2 );
		$ids  = array_map( 'intval', array_slice( $args, 2 ) );
		$rows = array();
		foreach ( $GLOBALS['postmeta'] as $row ) {
			if ( in_array( $row['meta_key'], $keys, true ) && in_array( (int) $row['ID'], $ids, true ) ) {
				$rows[] = array( 'post_id' => (string) $row['ID'], 'meta_key' => $row['meta_key'] );
			}
		}
		return $rows;
	}
}

$plain_wpdb      = $GLOBALS['wpdb'];
$GLOBALS['wpdb'] = new Test_WPDB_Record();
$held_by_school  = array( 'kind' => 'wpcpm_audit_entry', 'key' => '_wpcpm_log_institution', 'object' => 607, 'status' => 'private' );
$GLOBALS['usermeta'] = array();
$GLOBALS['postmeta'] = array(
	// The record: an enrollment's key, an enrollment's and a mentor record's history rows, a mentor record, a note.
	array( 'ID' => 601, 'post_type' => 'wpcpm_enrollment', 'post_status' => 'private', 'meta_key' => '_wpcpm_enr_key', 'meta_value' => rid( 'repold' ) ),
	array( 'ID' => 603, 'post_type' => 'wpcpm_audit_entry', 'post_status' => 'private', 'meta_key' => '_wpcpm_log_subject', 'meta_value' => rid( 'repold' ) ),
	array( 'ID' => 603, 'post_type' => 'wpcpm_audit_entry', 'post_status' => 'private', 'meta_key' => '_wpcpm_log_enrollment', 'meta_value' => rid( 'repold' ) ),
	array( 'ID' => 604, 'post_type' => 'wpcpm_mentor_rec', 'post_status' => 'wpcpm_removed', 'meta_key' => '_wpcpm_mrec_airtable', 'meta_value' => rid( 'fbold' ) ),
	array( 'ID' => 605, 'post_type' => 'wpcpm_person_note', 'post_status' => 'private', 'meta_key' => '_wpcpm_pnote_subject', 'meta_value' => rid( 'fbold' ) ),
	array( 'ID' => 606, 'post_type' => 'wpcpm_audit_entry', 'post_status' => 'private', 'meta_key' => '_wpcpm_log_subject', 'meta_value' => rid( 'fbold' ) ),
	array( 'ID' => 606, 'post_type' => 'wpcpm_audit_entry', 'post_status' => 'private', 'meta_key' => '_wpcpm_log_mentor_rec', 'meta_value' => 'mntHISTORY0000001' ),
	// Anything else: a school's history row and a mentor's note hold their rows, as today.
	array( 'ID' => 607, 'post_type' => 'wpcpm_audit_entry', 'post_status' => 'private', 'meta_key' => '_wpcpm_log_institution', 'meta_value' => rid( 'stuold' ) ),
	array( 'ID' => 501, 'post_type' => 'wpcpm_mentor_note', 'post_status' => 'private', 'meta_key' => '_wpcpm_student_record', 'meta_value' => rid( 'repnew' ) ),
);
$record_refs = WPCPM_Duplicates_Scan::refs_for( array( rid( 'repold' ), rid( 'fbold' ), rid( 'stuold' ), rid( 'repnew' ) ) );
ck( 'refs_for(): an enrollment\'s key, its history rows, a mentor record, its history and a note are left out; a school\'s row and a note about the student are found as today', $record_refs, array( rid( 'stuold' ) => array( $held_by_school ), rid( 'repnew' ) => array( array( 'kind' => 'wpcpm_mentor_note', 'key' => '_wpcpm_student_record', 'object' => 501, 'status' => 'private' ) ) ) );

base();
WPCPM_Duplicates_Scan::start();
run_to_end();
$rec_report = WPCPM_Duplicates_Scan::report();
$rec_by_id  = array();
foreach ( $rec_report['groups'][ $key ]['rows'] as $rows ) {
	foreach ( $rows as $row ) {
		$rec_by_id[ $row['id'] ] = $row;
	}
}
ck( 'a scan: the report row that is an enrollment\'s key and sits in its history is not held, nor the feedback row the record names', array( $rec_by_id[ rid( 'repold' ) ]['locked'], isset( $rec_report['groups'][ $key ]['refs'][ rid( 'repold' ) ] ), $rec_by_id[ rid( 'fbold' ) ]['locked'] ), array( false, false, false ) );
ck( 'and a row a school\'s history row points at is held, with what points at it as today', array( $rec_by_id[ rid( 'stuold' ) ]['locked'], $rec_report['groups'][ $key ]['refs'][ rid( 'stuold' ) ] ?? null ), array( true, array( $held_by_school ) ) );

$GLOBALS['fail_history'] = true;
$history_refs            = WPCPM_Duplicates_Scan::refs_for( array( rid( 'repold' ), rid( 'stuold' ) ) );
$GLOBALS['fail_history'] = false;
ck( 'a failed read of which history rows are the record\'s fails closed, never a shorter list', is_wp_error( $history_refs ) ? $history_refs->get_error_code() : $history_refs, 'wpcpm_duplicates_refs' );

$GLOBALS['wpdb']->asked = array();
$GLOBALS['postmeta']    = array( array( 'ID' => 501, 'post_type' => 'wpcpm_mentor_note', 'post_status' => 'private', 'meta_key' => '_wpcpm_student_record', 'meta_value' => rid( 'repnew' ) ) );
WPCPM_Duplicates_Scan::refs_for( array( rid( 'repnew' ) ) );
ck( 'with no history row among what is found, the two reads of today are all that is asked', count( $GLOBALS['wpdb']->asked ), 2 );

// Spelled out in the scan so it loads without them: pinned to the three classes' own constants and the audit's keys.
$const_of = static function ( $file, $name ) {
	return preg_match( "/const {$name} = '([a-z_]+)';/", (string) file_get_contents( WPCPM_PLUGIN_DIR . $file ), $m ) ? $m[1] : null;
};
ck( 'the record\'s three types are the classes\' own POST_TYPE', WPCPM_Duplicates_Scan::RECORD_POST_TYPES, array( $const_of( 'includes/modules/class-wpcpm-enrollments.php', 'POST_TYPE' ), $const_of( 'includes/modules/class-wpcpm-mentor-records.php', 'POST_TYPE' ), $const_of( 'includes/modules/class-wpcpm-person-notes.php', 'POST_TYPE' ) ) );
ck( 'and its history rows are told by the audit\'s own two keys', array( WPCPM_Duplicates_Scan::RECORD_HISTORY_TYPE, WPCPM_Duplicates_Scan::RECORD_HISTORY_KEYS ), array( $const_of( 'includes/modules/class-wpcpm-institution-audit.php', 'POST_TYPE' ), array( $const_of( 'includes/modules/class-wpcpm-institution-audit.php', 'META_ENROLLMENT' ), $const_of( 'includes/modules/class-wpcpm-institution-audit.php', 'META_MENTOR_REC' ) ) ) );

$GLOBALS['wpdb'] = $plain_wpdb;
base();

/* ---- once the site keeps the record ---------------------------------------- */

echo "\n=== Once the site keeps the record, the scan does not run ===\n";

$retired = "The Student Duplicate Finder is retired: the site keeps the students' and mentors' record, and Airtable is no longer read for them.";

WPCPM_Duplicates_Scan::cancel();
delete_option( WPCPM_Duplicates_Scan::OPT_ERROR );
$GLOBALS['on_site'] = true;
$GLOBALS['fetched'] = array();

foreach ( array( 'Scan now' => false, 'the command line' => true ) as $who => $first_tick ) {
	$opts_before = $GLOBALS['opts'];
	$cron_before = $GLOBALS['cron'];
	$started     = WPCPM_Duplicates_Scan::start( $first_tick );
	ck( "start() from {$who} answers wpcpm_sync_site_mode with the retired sentence, letter for letter, and writes no option, books no tick and reads nothing",
		array( is_wp_error( $started ) ? array( $started->get_error_code(), $started->get_error_message() ) : $started, $GLOBALS['opts'] === $opts_before, $GLOBALS['cron'] === $cron_before, $GLOBALS['fetched'], WPCPM_Duplicates_Scan::is_running() ),
		array( array( 'wpcpm_sync_site_mode', $retired ), true, true, array(), false ) );
}

$opts_before = $GLOBALS['opts'];
$cron_before = $GLOBALS['cron'];
WPCPM_Duplicates_Scan::cron_scan();
WPCPM_Duplicates_Scan::run_tick();
ck( 'the recurring run and a tick, fired in site mode, read nothing, write nothing and book no tick',
	array( $GLOBALS['fetched'], $GLOBALS['opts'] === $opts_before, $GLOBALS['cron'] === $cron_before ), array( array(), true, true ) );

// A run started while the setting was off, met by a tick once it is on: it ends as a cancel ends it, its list kept.
$GLOBALS['on_site'] = false;
WPCPM_Duplicates_Scan::start();
$list_before        = WPCPM_Duplicates_Scan::report();
$GLOBALS['on_site'] = true;
WPCPM_Duplicates_Scan::run_tick();
ck( 'a run going when the site began keeping the record ends at its next tick, reading nothing, with no tick booked and the last list kept',
	array( $GLOBALS['fetched'], WPCPM_Duplicates_Scan::is_running(), get_option( WPCPM_Duplicates_Scan::OPT_STATE, 'none' ), wp_next_scheduled( WPCPM_Duplicates_Scan::CRON_TICK ), WPCPM_Duplicates_Scan::report() === $list_before ),
	array( array(), false, 'none', false, true ) );

// The recurring event: nothing books it again while the site keeps the record, so the switch's clearing of it lasts.
wp_clear_scheduled_hook( WPCPM_Duplicates_Scan::CRON_SCAN );
WPCPM_Duplicates_Scan::register_cron();
WPCPM_Duplicates_Scan::activate();
WPCPM_Duplicates_Scan::schedule();
ck( 'a request in site mode that finds no recurring event books none: not register_cron(), not activation, not schedule()',
	wp_next_scheduled( WPCPM_Duplicates_Scan::CRON_SCAN ), false );
ck( 'and both events are still hooked, so an event that fires meets the gate', array( isset( $GLOBALS['actions'][ WPCPM_Duplicates_Scan::CRON_SCAN ] ), isset( $GLOBALS['actions'][ WPCPM_Duplicates_Scan::CRON_TICK ] ) ), array( true, true ) );

$GLOBALS['cron'][ WPCPM_Duplicates_Scan::CRON_SCAN ]       = 1789009000;
$GLOBALS['recurrence'][ WPCPM_Duplicates_Scan::CRON_SCAN ] = 'daily';
WPCPM_Duplicates_Scan::register_cron();
ck( 'an event already on the clock is left as it is in site mode, not moved and not cleared',
	array( wp_next_scheduled( WPCPM_Duplicates_Scan::CRON_SCAN ), $GLOBALS['recurrence'][ WPCPM_Duplicates_Scan::CRON_SCAN ] ), array( 1789009000, 'daily' ) );

// The way back: with the setting off again, the first request books the scan as it does today.
wp_clear_scheduled_hook( WPCPM_Duplicates_Scan::CRON_SCAN );
$GLOBALS['on_site'] = false;
WPCPM_Duplicates_Scan::register_cron();
ck( 'with the setting off again, register_cron() books the scan on the three-hour recurrence, 150 minutes into the cycle',
	array( wp_next_scheduled( WPCPM_Duplicates_Scan::CRON_SCAN ), $GLOBALS['recurrence'][ WPCPM_Duplicates_Scan::CRON_SCAN ] ), array( 1789000000 + 150 * 60, 'wpcpm_three_hours' ) );
ck( 'and Scan now starts a run again', array( WPCPM_Duplicates_Scan::start(), WPCPM_Duplicates_Scan::is_running() ), array( true, true ) );
WPCPM_Duplicates_Scan::cancel();

// The switch clears the event with the setting still off and turns it on a step later: while the record is frozen
// nothing books the scan either, so a request between the two steps does not put it back.
$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
wp_clear_scheduled_hook( WPCPM_Duplicates_Scan::CRON_SCAN );
WPCPM_Duplicates_Scan::register_cron();
WPCPM_Duplicates_Scan::activate();
WPCPM_Duplicates_Scan::schedule();
ck( 'frozen with the setting off and no event: register_cron(), activation and schedule() book nothing', wp_next_scheduled( WPCPM_Duplicates_Scan::CRON_SCAN ), false );

$GLOBALS['cron'][ WPCPM_Duplicates_Scan::CRON_SCAN ]       = 1789009000;
$GLOBALS['recurrence'][ WPCPM_Duplicates_Scan::CRON_SCAN ] = 'daily';
WPCPM_Duplicates_Scan::register_cron();
ck( 'frozen with an event on the clock: left as it is, not moved and not cleared',
	array( wp_next_scheduled( WPCPM_Duplicates_Scan::CRON_SCAN ), $GLOBALS['recurrence'][ WPCPM_Duplicates_Scan::CRON_SCAN ] ), array( 1789009000, 'daily' ) );

wp_clear_scheduled_hook( WPCPM_Duplicates_Scan::CRON_SCAN );
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
WPCPM_Duplicates_Scan::register_cron();
ck( 'the freeze lifted: the next register_cron() books the scan on its recurrence, 150 minutes into the cycle',
	array( wp_next_scheduled( WPCPM_Duplicates_Scan::CRON_SCAN ), $GLOBALS['recurrence'][ WPCPM_Duplicates_Scan::CRON_SCAN ] ), array( 1789000000 + 150 * 60, 'wpcpm_three_hours' ) );
base();

/* ---- uninstall ------------------------------------------------------------ */

echo "\n=== Uninstall ===\n";

WPCPM_Duplicates_Scan::uninstall();
ck( 'uninstall takes the list, the times, the error and both events', array( get_option( WPCPM_Duplicates_Scan::OPT_REPORT, 'none' ), get_option( WPCPM_Duplicates_Scan::OPT_LAST, 'none' ), wp_next_scheduled( WPCPM_Duplicates_Scan::CRON_SCAN ), wp_next_scheduled( WPCPM_Duplicates_Scan::CRON_TICK ) ), array( 'none', 'none', false, false ) );

$source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-duplicates-scan.php' );
ck( 'no dash but the plain hyphen in the class', 1 === preg_match( '/\x{2013}|\x{2014}/u', $source ), false );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
