<?php
/**
 * The mentors sync tells the mentors (the assign step hands every mentor's list to
 * WPCPM_Mentor_Assigned, and the run's report says what came of it).
 *
 * What this pins, and why:
 *
 * - **The first run tells nobody.** A site with no stored set writes the lists as before, sends
 *   nothing, and reports `told` 0.
 * - **The first run keeps the lists it is about to replace.** While no set exists, the revoke step
 *   puts every account's stored list (IDs only) in the run's state before it deletes any, and the
 *   assign step hands them to the class as `known`: a mentor the first read leaves out is remembered,
 *   and not emailed about every student they already have when a later run reads them again.
 * - **A new student is told once.** The next run, with one more current student for one mentor,
 *   emails that mentor, reports `told` 1, and the list is on the mentor's account before the email
 *   goes out (the email's link opens a card that holds the student).
 * - **By hand or by the schedule.** `start()` keeps `by_hand` in the run's state: false under cron,
 *   true anywhere else, and a state from before this release reads as false. The brake lets a run
 *   started by hand through and holds one started by the schedule.
 * - **The notices.** Mentors left for the next run, emails refused, and mentors the brake held each
 *   say so in the run's notices when their number is above 0, in numbers only: never a name or an
 *   address.
 * - **A mentor with no account** is passed over as before, and every other stat of the run is what it
 *   was. A sync that lost its lock stops sending. A dry run neither sends nor writes the set.
 * - **`people_shadow`** (People R1, A17a): off, a whole run makes the requests, the writes, the hooks, the cron
 *   calls and the lock statements it made before the setting reached the mentors sync, pinned from a recording of
 *   the code as it stood; on, the run lists `record` after `assign`, writes its outputs at the end of `assign` in
 *   two slices, after every list and every assignment email, and the record phase runs the fill's tick for the
 *   mentors (stood in here; bin/test-people-fill.php runs the real one), its waits, its ends and its letting go.
 *
 * Runs on the shared stand-in (bin/stubs/mentor-applications.php) with the real WPCPM_Mentors_Sync and
 * WPCPM_Mentor_Assigned, and stand-ins for the mail layer and the settings. Every person is invented,
 * at example.org.
 *
 * Run from the plugin root:  php bin/test-mentors-sync.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

/**
 * The recording of a whole run (People R1, A17a): every request to Airtable, every write the sync makes, every
 * hook it fires and filter it asks, every write to and deletion from the object cache, every cron call, every
 * statement of the tick lock and every statement the options table's stand-in does not model, in the order made,
 * with its values. The moments it writes are read as one mark, so they are checked apart. Off
 * while `$GLOBALS['rec']` is not an array, so every other check runs as before. The tick lock's statements reach
 * the options table by `$wpdb`, not by `update_option()`: each entry first takes up the statements sent since the
 * last one, so they stand in their place in the order (as bin/test-students-sync.php records its run).
 *
 * @param string $op      What was done.
 * @param mixed  ...$args What it was done with.
 */
function rec( $op, ...$args ) {
	if ( ! isset( $GLOBALS['rec'] ) || ! is_array( $GLOBALS['rec'] ) ) {
		return;
	}

	rec_lock_statements();

	$GLOBALS['rec'][] = array_merge( array( $op ), $args );
}

/**
 * The statements sent to `$wpdb` since the recording last looked, each as an entry of its own: the tick lock's
 * (`lock_sql`), and any the stand-in does not model (`wpdb_unmodeled`), so a query or a read the options table's
 * stand-in passes over is still in the recording.
 */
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

	$odd  = isset( $GLOBALS['wpdb']->unmodeled ) ? $GLOBALS['wpdb']->unmodeled : array();
	$seen = isset( $GLOBALS['rec_odd_seen'] ) ? (int) $GLOBALS['rec_odd_seen'] : 0;

	foreach ( array_slice( $odd, $seen ) as $sql ) {
		$GLOBALS['rec'][] = array( 'wpdb_unmodeled', $sql );
	}

	$GLOBALS['rec_odd_seen'] = count( $odd );
}

/*
 * The shared stand-in (bin/stubs/mentor-applications.php), loaded as every mentors suite loads it but with its
 * writers renamed, so this suite can put a recording one in front of each: the same code, run from the same text,
 * with `function update_option(` read as `function wpcpm_stub_update_option(` and so on, and its account class as
 * `WPCPM_Stub_User`, which `WP_User` below extends. With the recording off, every one of them only hands its call on.
 */
$wpcpm_stub_writers = array( 'update_option', 'add_option', 'delete_option', 'update_user_meta', 'delete_user_meta', 'add_post_meta', 'update_post_meta', 'delete_post_meta', 'wp_insert_post', 'wp_delete_post', 'wp_insert_user', 'wp_update_user', 'wp_schedule_event', 'wp_clear_scheduled_hook', 'do_action', 'set_transient', 'delete_transient', 'apply_filters', 'wp_cache_delete', 'wp_cache_set', 'get_option' );
$wpcpm_stub_text    = (string) file_get_contents( __DIR__ . '/stubs/mentor-applications.php' );
$wpcpm_stub_text    = str_replace( '__DIR__', var_export( __DIR__ . '/stubs', true ), preg_replace( '/\A<\?php/', '', $wpcpm_stub_text ) );
foreach ( $wpcpm_stub_writers as $wpcpm_writer ) {
	$wpcpm_stub_text = str_replace( 'function ' . $wpcpm_writer . '(', 'function wpcpm_stub_' . $wpcpm_writer . '(', $wpcpm_stub_text );
}
$wpcpm_stub_text = str_replace( "\nclass WP_User {", "\nclass WPCPM_Stub_User {", $wpcpm_stub_text );
eval( $wpcpm_stub_text ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- The shared stand-in, its writers renamed for the recording.
unset( $wpcpm_stub_text, $wpcpm_writer );

/** The stand-in's account, its role changes recorded. */
class WP_User extends WPCPM_Stub_User {
	public function add_role( $role ) {
		parent::add_role( $role );
		rec( 'roles', $this->ID, $this->roles );
	}
	public function remove_role( $role ) {
		parent::remove_role( $role );
		rec( 'roles', $this->ID, $this->roles );
	}
	public function set_role( $role ) {
		parent::set_role( $role );
		rec( 'roles', $this->ID, $this->roles );
	}
}

/**
 * The stand-in's `get_option()`. For the checks that turn them on (`$GLOBALS['request_copies']`), the request keeps a
 * copy of each option it reads, present or absent, as WordPress's object cache does, and answers from it; another
 * request's write is a write straight into `$GLOBALS['opts']`, which this request's copy does not see. This request's
 * own writes keep its copy.
 */
function get_option( $key, $default = false ) {
	if ( empty( $GLOBALS['request_copies'] ) ) {
		return wpcpm_stub_get_option( $key, $default );
	}
	if ( ! array_key_exists( $key, $GLOBALS['copies'] ) ) {
		$GLOBALS['copies'][ $key ] = array_key_exists( $key, $GLOBALS['opts'] ) ? array( wpcpm_stub_get_option( $key, $default ) ) : null;
	}
	return null === $GLOBALS['copies'][ $key ] ? $default : $GLOBALS['copies'][ $key ][0];
}
$GLOBALS['request_copies'] = false;
$GLOBALS['copies']         = array();
function update_option( $key, $value, $autoload = null ) {
	rec( 'update_option', $key, $value, $autoload );
	unset( $GLOBALS['copies'][ $key ] );
	return wpcpm_stub_update_option( $key, $value, $autoload );
}
function add_option( $key, $value, $deprecated = '', $autoload = null ) {
	rec( 'add_option', $key, $value, $autoload );
	unset( $GLOBALS['copies'][ $key ] );
	return wpcpm_stub_add_option( $key, $value, $deprecated, $autoload );
}
function delete_option( $key ) {
	rec( 'delete_option', $key );
	unset( $GLOBALS['copies'][ $key ] );
	return wpcpm_stub_delete_option( $key );
}
function update_user_meta( $id, $key, $value ) {
	rec( 'update_user_meta', $id, $key, $value );
	return wpcpm_stub_update_user_meta( $id, $key, $value );
}
function delete_user_meta( $id, $key, $value = '' ) {
	rec( 'delete_user_meta', $id, $key, $value );
	return wpcpm_stub_delete_user_meta( $id, $key, $value );
}
function add_post_meta( $id, $key, $value, $unique = false ) {
	rec( 'add_post_meta', $id, $key, $value );
	return wpcpm_stub_add_post_meta( $id, $key, $value, $unique );
}
function update_post_meta( $id, $key, $value ) {
	rec( 'update_post_meta', $id, $key, $value );
	return wpcpm_stub_update_post_meta( $id, $key, $value );
}
function delete_post_meta( $id, $key, $value = '' ) {
	rec( 'delete_post_meta', $id, $key, $value );
	return wpcpm_stub_delete_post_meta( $id, $key, $value );
}
function wp_insert_post( $args, $wp_error = false ) {
	rec( 'wp_insert_post', $args );
	return wpcpm_stub_wp_insert_post( $args, $wp_error );
}
function wp_delete_post( $id, $force = false ) {
	rec( 'wp_delete_post', $id, $force );
	return wpcpm_stub_wp_delete_post( $id, $force );
}
function wp_insert_user( $userdata ) {
	rec( 'wp_insert_user', $userdata );
	return wpcpm_stub_wp_insert_user( $userdata );
}
function wp_update_user( $userdata ) {
	rec( 'wp_update_user', $userdata );
	return wpcpm_stub_wp_update_user( $userdata );
}
function wp_schedule_event( $time, $recurrence, $hook, $args = array() ) {
	rec( 'wp_schedule_event', $time, $recurrence, $hook );
	return wpcpm_stub_wp_schedule_event( $time, $recurrence, $hook, $args );
}
function wp_clear_scheduled_hook( $hook ) {
	rec( 'wp_clear_scheduled_hook', $hook );
	return wpcpm_stub_wp_clear_scheduled_hook( $hook );
}
function do_action( $hook, ...$args ) {
	rec( 'do_action', $hook, $args );
	return wpcpm_stub_do_action( $hook, ...$args );
}
function set_transient( $key, $value, $expiration = 0 ) {
	rec( 'set_transient', $key, $value, $expiration );
	return wpcpm_stub_set_transient( $key, $value, $expiration );
}
function delete_transient( $key ) {
	rec( 'delete_transient', $key );
	return wpcpm_stub_delete_transient( $key );
}
function apply_filters( $hook, $value, ...$args ) {
	rec( 'apply_filters', $hook, $value, $args );
	return wpcpm_stub_apply_filters( $hook, $value, ...$args );
}
function wp_cache_delete( $key, $group = '' ) {
	rec( 'wp_cache_delete', $key, $group );
	return wpcpm_stub_wp_cache_delete( $key, $group );
}
// The stand-in defines its own only where none is (it keeps no cache, and answers true): this one stands in its place.
function wp_cache_set( $key, $value, $group = '', $expire = 0 ) {
	rec( 'wp_cache_set', $key, $value, $group, $expire );
	return true;
}
// A mail log: a sync sends through `WPCPM_Mail`, never `wp_mail()` itself, and the recording holds it to that.
if ( ! function_exists( 'wp_mail' ) ) {
	function wp_mail() {
		rec( 'wp_mail', func_get_args() );
		return true;
	}
}

$GLOBALS['settings'] = array();
$GLOBALS['cron_now'] = false;
$GLOBALS['mail']     = array();
$GLOBALS['take']     = true;
$GLOBALS['steal']    = false;
$GLOBALS['seen']     = array();

function wp_doing_cron() {
	return (bool) $GLOBALS['cron_now'];
}
if ( ! function_exists( 'date_i18n' ) ) {
	function date_i18n( $format, $time ) {
		return gmdate( $format, $time );
	}
}
if ( ! function_exists( 'wp_schedule_single_event' ) ) {
	function wp_schedule_single_event( $time, $hook, $args = array() ) {
		rec( 'wp_schedule_single_event', (int) $time, $hook );
		$GLOBALS['cron'][ $hook ] = array( 'at' => (int) $time, 'every' => '' );
		return true;
	}
}
if ( ! function_exists( 'wp_get_scheduled_event' ) ) {
	function wp_get_scheduled_event( $hook ) {
		return false;
	}
}

class WPCPM_Settings {
	public static function is_connected() {
		// What another request does the moment this is asked, fired once and forgotten: the freeze written between a
		// start's own check and its write of the state.
		if ( isset( $GLOBALS['on_connected'] ) && is_callable( $GLOBALS['on_connected'] ) ) {
			$then = $GLOBALS['on_connected'];
			unset( $GLOBALS['on_connected'] );
			$then();
		}

		return ! array_key_exists( 'connected', $GLOBALS ) || $GLOBALS['connected'];
	}
	public static function get() {
		return array_merge(
			array(
				'mentors_table'      => 'Mentors',
				'mentor_status'      => 'Active',
				'student_statuses'   => array( 'In Sensei' ),
				'past_statuses'      => array( 'Graduate' ),
				'on_inactive'        => 'revoke',
				'reports_table'      => 'Reports',
				'students_table'     => 'Students',
				'institutions_table' => 'Institutions',
				'teams_table'        => 'Teams',
			),
			$GLOBALS['settings']
		);
	}
	public static function get_value( $key, $fallback = null ) {
		$all = self::get();

		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}
}

/**
 * Airtable, as far as a run reaches it. With no base set (`$GLOBALS['base']` unset) every page is empty, as the
 * checks of the assign step want it. With one, a table's rows are served two a page, the offset naming the next
 * row (`off2`, `off4`), and a refusal queued for a table (`$GLOBALS['base_fail'][ table ]`) is answered once in place
 * of its next page. Every request is recorded.
 */
class WPCPM_Airtable {
	public function formula_in( $field, array $values ) {
		return 'OR(' . $field . ')';
	}
	public function fetch_page( $table, array $args ) {
		rec( 'airtable_fetch_page', $table, $args );

		if ( ! isset( $GLOBALS['base'] ) ) {
			return array( 'records' => array(), 'offset' => null );
		}

		if ( ! empty( $GLOBALS['base_fail'][ $table ] ) ) {
			return array_shift( $GLOBALS['base_fail'][ $table ] );
		}

		$rows  = array_values( isset( $GLOBALS['base'][ $table ] ) ? $GLOBALS['base'][ $table ] : array() );
		$start = empty( $args['offset'] ) ? 0 : (int) substr( (string) $args['offset'], 3 );

		return array(
			'records' => array_slice( $rows, $start, 2 ),
			'offset'  => $start + 2 < count( $rows ) ? 'off' . ( $start + 2 ) : null,
		);
	}
	public static function flatten( $value ) {
		return is_array( $value ) ? implode( ', ', array_map( 'strval', $value ) ) : (string) $value;
	}
	public function fetch_schema() {
		rec( 'airtable_fetch_schema' );
		return new WP_Error( 'wpcpm_airtable_error', 'No schema scope.' );
	}
	public function fetch_all( $table, array $args = array() ) {
		rec( 'airtable_fetch_all', $table, $args );
		return isset( $GLOBALS['base'][ $table ] ) ? array_values( $GLOBALS['base'][ $table ] ) : array();
	}
	/** As the real client reads a linked cell: its record IDs, from strings or from objects. */
	public static function link_ids( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$ids = array();
		foreach ( $value as $item ) {
			if ( is_string( $item ) && 0 === strpos( $item, 'rec' ) ) {
				$ids[] = $item;
			} elseif ( is_array( $item ) && ! empty( $item['id'] ) ) {
				$ids[] = (string) $item['id'];
			}
		}
		return $ids;
	}
	/** The record ID's shape, as the real client holds it. */
	public static function is_record_id( $value ) {
		return is_scalar( $value ) && 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) );
	}
}

class WPCPM_Program {
	public static function label( $status ) {
		return trim( (string) $status );
	}
	/** No track is compiled in this suite: every status keeps the 150-hour link, as a finished one does. */
	public static function track( $status ) {
		return '';
	}
}

/** A client that answers each table with the rows a check gives it, one page. */
class Rows_Airtable extends WPCPM_Airtable {
	public $rows;
	public function __construct( array $rows ) { $this->rows = $rows; }
	public function fetch_page( $table, array $args ) {
		return array( 'records' => isset( $this->rows[ $table ] ) ? $this->rows[ $table ] : array(), 'offset' => null );
	}
}
// The site's rule (`WPCPM_Sponsors_Index::is_test_name()`): the word TEST, in capitals, first.
class WPCPM_Test_Institutions {
	public static function is_test( $name ) {
		return is_string( $name ) && 1 === preg_match( '/^TEST(?![\p{L}\p{N}])/u', trim( $name ) );
	}
}
class WPCPM_Mail_Catalog {
	const TYPE_MENTOR = 'mentor';
}
class WPCPM_Mail_Templates {
	public static function page_of_type( $type ) {
		return 'https://example.org/mentor-report-card/';
	}
	public static function mail( $id, $values ) {
		return array(
			'subject' => '[' . $values['site_name'] . '] ' . $values['count'] . ' assigned to you',
			'body'    => $values['students_list'] . "\n" . $values['dashboard_link'],
		);
	}
}

/** The mail layer: records each email, and what the mentor's list held when it went out. */
class WPCPM_Mail {
	const QUEUE_BUSY = -1;
	public static function site_name() {
		return 'Example Site';
	}
	/** The invitation queue, recorded: a run of this suite sends no welcome (the setting is off), so none is asked. */
	public static function queue_invite( $user_id ) {
		rec( 'queue_invite', (int) $user_id );
		return 1;
	}
	public static function is_held( $user_id ) {
		return false;
	}
	public static function never_invited( $user_id ) {
		return false;
	}
	public static function send( $user_id, $context, $build ) {
		$mail   = call_user_func( $build, null );
		rec( 'mail_send', (int) $user_id, $context, $mail );
		$list   = (array) get_user_meta( $user_id, WPCPM_Mentors_Sync::META_MENTEES, true );
		$report = array();

		foreach ( $list as $row ) {
			$report[] = isset( $row['record_id'] ) ? $row['record_id'] : '';
		}

		$GLOBALS['mail'][] = array(
			'to'      => (int) $user_id,
			'subject' => $mail['subject'],
			'on_list' => $report,
		);

		if ( $GLOBALS['steal'] ) {
			// Another tick takes the lock after this email: this one is no longer the sync's.
			$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOCK ] = '99999999999';
		}

		return (bool) $GLOBALS['take'];
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sync-guard.php';
require_once __DIR__ . '/stubs/options-lock-wpdb.php';
require_once __DIR__ . '/stubs/user-count-query.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-provision.php';
// The public list of active mentors a whole run writes once it has read the Mentors table, and the reading of a
// profile cell it uses (as bin/test-mentors-sync-welcome.php loads them).
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-mentor-checker-profile.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-directory.php';
if ( getenv( 'WPCPM_RECORD_RUN' ) ) {
	/** A recording stand-in: what the sync hands to run(), answered as the check says. */
	class WPCPM_Mentor_Assigned {
		public static function run( array $lists, array $options = array() ) {
			$GLOBALS['recorded'] = array( 'lists' => $lists, 'by_hand' => $options['by_hand'], 'alive' => is_callable( $options['alive'] ) );

			return array( 'seeded' => false, 'told' => 0, 'students' => 0, 'waiting' => 0, 'failed' => 0, 'braked' => 0 );
		}
	}
} else {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-assigned.php';
}

$fails = 0;

function ck( $label, $got, $want ) {
	global $fails;

	if ( $got === $want ) {
		printf( "ok   %s\n", $label );
		return;
	}

	++$fails;
	printf( "FAIL %s\n     got:  %s\n     want: %s\n", $label, var_export( $got, true ), var_export( $want, true ) );
}

// Run again by bin/test-people-way-back.php with the switch's class loaded from the start: every check below then
// passes with it loaded, the recordings of the off branch among them.
if ( getenv( 'WPCPM_LOAD_PEOPLE_SWITCH' ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-switch.php';
	ck( 'the switch\'s class is loaded from the start', class_exists( 'WPCPM_People_Switch', false ), true );
}

function fresh() {
	$GLOBALS['users']    = array();
	$GLOBALS['umeta']    = array();
	$GLOBALS['opts']     = array( 'date_format' => 'j F Y' );
	$GLOBALS['cron']     = array();
	$GLOBALS['settings'] = array();
	$GLOBALS['cron_now'] = false;
	$GLOBALS['mail']     = array();
	$GLOBALS['take']     = true;
	$GLOBALS['steal']    = false;
}

function record( $n ) {
	return sprintf( 'recMENTOR%04d', $n );
}

/** A state at the assign step: `$mentors` mentors (the first `$no_account` without an account). */
function assign_state( $mentors, array $reports, $by_hand = null, $no_account = 0 ) {
	$list = array();

	for ( $n = 1; $n <= $mentors; $n++ ) {
		$list[ record( $n ) ] = array(
			'user_id' => $n <= $no_account ? 0 : 1000 + $n,
			'name'    => 'Mentor ' . $n,
		);
	}

	$state = array(
		'phase'   => 'assign',
		'offset'  => null,
		// Each state is a sync of its own, so each has its own start: the email's ceiling counts per start.
		'started' => time() + ( $GLOBALS['sync_starts'] = ( $GLOBALS['sync_starts'] ?? 0 ) + 1 ),
		'touched' => time(),
		'steps'   => array(),
		'mentors' => $list,
		'reports' => $reports,
		'tutors'  => array(),
		'study'   => array(),
		'access'  => array(),
		'stats'   => WPCPM_Mentors_Sync::empty_stats(),
		'notices' => array(),
	);

	if ( null !== $by_hand ) {
		$state['by_hand'] = $by_hand;
	}

	return $state;
}

/** A report row for mentor number `$n`. */
function report( $id, $n, $name = 'Ada Example' ) {
	return array(
		'record_id'  => $id,
		'name'       => $name,
		'email'      => 'ada@example.org',
		'email_key'  => 'ada@example.org',
		'status'     => 'In Sensei',
		'is_past'    => false,
		'start'      => '2026-12-02',
		'end'        => '2027-03-01',
		'institution' => 'Example University',
		'mentor_ids' => array( record( $n ) ),
	);
}

/** `$count` mentors each with a student they already have. */
function known( $count ) {
	$reports = array();

	for ( $n = 1; $n <= $count; $n++ ) {
		$reports[] = report( sprintf( 'recKNOWN%04d', $n ), $n, 'Ben Example' );
	}

	return $reports;
}

/** `$k` of those mentors with one more current student. */
function more( array $reports, $k ) {
	for ( $n = 1; $n <= $k; $n++ ) {
		$reports[] = report( sprintf( 'recNEW%06d', $n ), $n, 'Cy Example' );
	}

	return $reports;
}

function assign( array &$state ) {
	// The tick holds the lock while it works the step: the email's `alive` asks it.
	delete_option( WPCPM_Mentors_Sync::OPT_LOCK );
	$GLOBALS['opts'] = array_diff_key( $GLOBALS['opts'], array( WPCPM_Mentors_Sync::OPT_LOCK => 1 ) );
	$take = new ReflectionMethod( 'WPCPM_Mentors_Sync', 'acquire_lock' );
	if ( PHP_VERSION_ID < 80100 ) {
		$take->setAccessible( true );
	}
	$take->invoke( null );

	$method = new ReflectionMethod( 'WPCPM_Mentors_Sync', 'phase_assign' );
	if ( PHP_VERSION_ID < 80100 ) {
		$method->setAccessible( true );
	}

	return $method->invokeArgs( null, array( &$state ) );
}

/** The revoke step, as a tick runs it. */
function revoke( array &$state ) {
	$method = new ReflectionMethod( 'WPCPM_Mentors_Sync', 'phase_revoke' );
	if ( PHP_VERSION_ID < 80100 ) {
		$method->setAccessible( true );
	}

	return $method->invokeArgs( null, array( &$state, WPCPM_Settings::get() ) );
}

/** A run at the assign step, seeded by a first run over `$reports_before`. */
function seeded( $mentors, array $before, $no_account = 0 ) {
	$state = assign_state( $mentors, $before, true, $no_account );
	assign( $state );
	$GLOBALS['mail'] = array();
}

if ( getenv( 'WPCPM_RECORD_RUN' ) ) {
	// The child process: mentor 1 has no account, mentor 2 a student, mentor 3 none.
	fresh();
	$state = assign_state( 3, known( 2 ), true, 1 );
	unset( $state['reports'][0] );
	$state['reports'] = array_values( $state['reports'] );
	assign( $state );
	$out = array();
	foreach ( $GLOBALS['recorded']['lists'] as $id => $entry ) {
		$out[ $id ] = array( $entry['user_id'], array_column( $entry['rows'], 'record_id' ) );
	}
	echo 'RECORDED ' . json_encode( array( $out, $GLOBALS['recorded']['by_hand'], $GLOBALS['recorded']['alive'] ) ) . "\n";
	exit( 0 );
}
echo "\n=== The first run tells nobody ===\n";
fresh();
$state = assign_state( 3, known( 3 ), false );
assign( $state );
ck( 'the lists are written as before, no email goes, and told is 0',
	array( count( $GLOBALS['mail'] ), $state['stats']['told'], $state['stats']['assigned'], $state['stats']['mentors_with_students'], $state['notices'], $state['phase'] ),
	array( 0, 0, 3, 3, array( 'The site now remembers who is on every mentor\'s list. Nobody was emailed about students already there.' ), 'done' ) );
ck( 'every mentor holds their list', count( get_user_meta( 1002, WPCPM_Mentors_Sync::META_MENTEES, true ) ), 1 );

echo "\n=== A new student is told once ===\n";
$state = assign_state( 3, more( known( 3 ), 1 ), false );
assign( $state );
ck( 'one more current student for one mentor: one email to that mentor, told is 1',
	array( array_column( $GLOBALS['mail'], 'to' ), $state['stats']['told'], $state['notices'] ),
	array( array( 1001 ), 1, array() ) );
ck( 'the second run has no seeding notice (above: notices are empty)', $state['notices'], array() );
ck( 'the list was on the account when the email went out, the new student on it',
	in_array( 'recNEW000001', $GLOBALS['mail'][0]['on_list'], true ),
	true );
ck( 'no name or address is in the subject', 0 === preg_match( '/Cy|example\.org/i', $GLOBALS['mail'][0]['subject'] ), true );

$GLOBALS['mail'] = array();
$state           = assign_state( 3, more( known( 3 ), 1 ), false );
assign( $state );
ck( 'the same list again tells nobody', array( count( $GLOBALS['mail'] ), $state['stats']['told'] ), array( 0, 0 ) );

echo "\n=== The first run keeps the lists it is about to replace ===\n";
// Three registered mentors, each holding the one student 1.123.89 stored on their account. The first
// full run after the release reads only two of them: the third is not Active in that read, so revoke
// deletes their list. Then a run that reads all three.
fresh();
for ( $n = 1; $n <= 3; $n++ ) {
	$uid                    = 1000 + $n;
	$GLOBALS['users'][ $uid ] = new WP_User( $uid, 'Mentor ' . $n, 'm' . $n . '@example.org', array( 'wpcpm_mentor' ) );
	$row                    = known( 3 )[ $n - 1 ];
	unset( $row['mentor_ids'], $row['email_key'] );
	$GLOBALS['umeta'][ $uid ] = array(
		WPCPM_Mentors_Sync::META_RECORD_ID => record( $n ),
		WPCPM_Mentors_Sync::META_ACTIVE    => 1,
		WPCPM_Mentors_Sync::META_MENTEES   => array( $row ),
	);
}
$state = assign_state( 2, array_slice( known( 3 ), 0, 2 ), false );
$state['phase'] = 'revoke';
$revoked = revoke( $state );
ck( 'the first run: revoke passes and deletes the third mentor\'s list', array( $revoked, get_user_meta( 1003, WPCPM_Mentors_Sync::META_MENTEES, true ) ), array( true, '' ) );
ck( 'but the run\'s state kept every stored list first, IDs only',
	isset( $state['stored_lists'] ) ? $state['stored_lists'] : null,
	array( record( 1 ) => array( 'recKNOWN0001' ), record( 2 ) => array( 'recKNOWN0002' ), record( 3 ) => array( 'recKNOWN0003' ) ) );
$state['phase'] = 'assign';
assign( $state );
$set = get_option( WPCPM_Mentor_Assigned::OPT_TOLD );
ck( 'nobody is emailed by the first run', array( count( $GLOBALS['mail'] ), $state['stats']['told'] ), array( 0, 0 ) );
ck( 'and the third mentor\'s student is in the remembered set',
	isset( $set['told'][ record( 3 ) ] ) ? $set['told'][ record( 3 ) ] : null,
	array( 'recKNOWN0003' ) );
$GLOBALS['users'][1003]->roles                                  = array( 'wpcpm_mentor' );
$GLOBALS['umeta'][1003][ WPCPM_Mentors_Sync::META_ACTIVE ]      = 1;
$state          = assign_state( 3, known( 3 ), false );
$state['phase'] = 'revoke';
revoke( $state );
ck( 'with a set in place, the next run keeps no lists in its state', array_key_exists( 'stored_lists', $state ), false );
$state['phase'] = 'assign';
assign( $state );
ck( 'the run that reads all three emails nobody', array( count( $GLOBALS['mail'] ), $state['stats']['told'] ), array( 0, 0 ) );

fresh();
$GLOBALS['users'][1001]  = new WP_User( 1001, 'Mentor 1', 'm1@example.org', array( 'wpcpm_mentor' ) );
$GLOBALS['umeta'][1001] = array( WPCPM_Mentors_Sync::META_RECORD_ID => record( 1 ), WPCPM_Mentors_Sync::META_ACTIVE => 1, WPCPM_Mentors_Sync::META_MENTEES => array( array( 'record_id' => 'recKNOWN0001' ) ) );
$state                  = assign_state( 1, known( 1 ), false );
$state['phase']         = 'revoke';
$state['stored_lists']  = array( record( 1 ) => array( 'recKEPT00001' ) );
revoke( $state );
ck( 'a state that already holds the lists keeps them: a revoke run again does not read them twice', $state['stored_lists'], array( record( 1 ) => array( 'recKEPT00001' ) ) );

echo "\n=== By hand or by the schedule ===\n";
foreach ( array( true, false ) as $cron_says ) {
	fresh();
	$GLOBALS['cron_now']              = $cron_says;
	$GLOBALS['settings']['auto_sync'] = true;
	WPCPM_Mentors_Sync::cron_daily();
	$by_schedule = get_option( WPCPM_Mentors_Sync::OPT_STATE );
	WPCPM_Mentors_Sync::cancel();
	WPCPM_Mentors_Sync::start();
	$by_user = get_option( WPCPM_Mentors_Sync::OPT_STATE );
	WPCPM_Mentors_Sync::cancel();
	ck( 'wp_doing_cron() answering ' . var_export( $cron_says, true ) . ': a run started through cron_daily() has by_hand false, a direct start() true',
		array( $by_schedule['by_hand'], $by_user['by_hand'] ),
		array( false, true ) );
}

fresh();
$GLOBALS['connected']             = false;
$GLOBALS['settings']['auto_sync'] = true;
WPCPM_Mentors_Sync::cron_daily();
$GLOBALS['connected'] = true;
WPCPM_Mentors_Sync::start();
ck( 'the scheduled flag is cleared when start() answers an error: the next direct start is by hand', get_option( WPCPM_Mentors_Sync::OPT_STATE )['by_hand'], true );
WPCPM_Mentors_Sync::cancel();
unset( $GLOBALS['connected'] );

// Thirty mentors, each with a new student: more than half of the mentors who have students.
fresh();
seeded( 30, known( 30 ) );
$state = assign_state( 30, more( known( 30 ), 30 ), false );
assign( $state );
ck( 'a run started by the schedule that would tell all thirty mentors tells nobody: the brake holds',
	array( count( $GLOBALS['mail'] ), $state['stats']['told'] ),
	array( 0, 0 ) );
ck( 'and says so, in numbers only',
	$state['notices'],
	array( '30 mentors would have been emailed about students assigned to them at once, more than half of the mentors who have students, so nobody was emailed. If the assignments are real, start a mentors sync by hand: each sync started by hand emails up to 25 mentors, so start another until none wait. If they are not, switch "Email a mentor when a student is assigned to them" off, in Settings under Who is emailed, run a sync and switch it on again: nobody is emailed about them.' ) );

$state = assign_state( 30, more( known( 30 ), 30 ), true );
assign( $state );
ck( 'the same run started by hand passes the brake (the ceiling of 25 still holds)',
	array( count( $GLOBALS['mail'] ), $state['stats']['told'] ),
	array( 25, 25 ) );
ck( 'and the five left wait for the next sync, said in numbers',
	$state['notices'],
	array( '5 more mentors have students assigned and are emailed at the next sync.' ) );

// What the brake's notice promises: a sync started by hand emails up to 25 and leaves the rest;
// a later scheduled sync holds again while more than half (and at least 20) still wait, and another
// sync by hand goes on. Sixty mentors, every one with a student assigned.
fresh();
seeded( 60, known( 60 ) );
$state = assign_state( 60, more( known( 60 ), 60 ), false );
assign( $state );
ck( 'sixty mentors waiting: the scheduled sync holds', array( count( $GLOBALS['mail'] ), $state['stats']['told'] ), array( 0, 0 ) );
$GLOBALS['mail'] = array();
$state           = assign_state( 60, more( known( 60 ), 60 ), true );
assign( $state );
ck( 'a sync started by hand passes the brake and stops at the ceiling: 25 emailed, 35 wait',
	array( count( $GLOBALS['mail'] ), $state['stats']['told'], $state['notices'] ),
	array( WPCPM_Mentor_Assigned::MAX_EMAILS, 25, array( '35 more mentors have students assigned and are emailed at the next sync.' ) ) );
$GLOBALS['mail'] = array();
$state           = assign_state( 60, more( known( 60 ), 60 ), false );
assign( $state );
ck( 'with 35 of 60 still waiting, the next scheduled sync holds again and says so',
	array( count( $GLOBALS['mail'] ), $state['stats']['told'], $state['notices'] ),
	array( 0, 0, array( '35 ' . 'mentors would have been emailed about students assigned to them at once, more than half of the mentors who have students, so nobody was emailed. If the assignments are real, start a mentors sync by hand: each sync started by hand emails up to 25 mentors, so start another until none wait. If they are not, switch "Email a mentor when a student is assigned to them" off, in Settings under Who is emailed, run a sync and switch it on again: nobody is emailed about them.' ) ) );
$GLOBALS['mail'] = array();
$state           = assign_state( 60, more( known( 60 ), 60 ), true );
assign( $state );
ck( 'another sync started by hand emails the next 25, and 10 wait', array( count( $GLOBALS['mail'] ), $state['notices'] ), array( 25, array( '10 more mentors have students assigned and are emailed at the next sync.' ) ) );
$GLOBALS['mail'] = array();
$state           = assign_state( 60, more( known( 60 ), 60 ), false );
assign( $state );
ck( 'with 10 waiting (under 20), the scheduled sync emails them', array( count( $GLOBALS['mail'] ), $state['notices'] ), array( 10, array() ) );

fresh();
seeded( 30, known( 30 ) );
$state = assign_state( 30, more( known( 30 ), 30 ) );
assign( $state );
ck( 'a state from before this release has no by_hand and reads as false: the brake holds', array( count( $GLOBALS['mail'] ), $state['stats']['told'] ), array( 0, 0 ) );

echo "\n=== The notices ===\n";
fresh();
seeded( 100, known( 100 ) );
$state = assign_state( 100, more( known( 100 ), 26 ), false );
assign( $state );
ck( '26 mentors with new students: 25 are told, one waits, and the notice has the singular form',
	array( count( $GLOBALS['mail'] ), $state['stats']['told'], $state['notices'] ),
	array( 25, 25, array( '1 more mentor has students assigned and is emailed at the next sync.' ) ) );

fresh();
seeded( 3, known( 3 ) );
$GLOBALS['take'] = false;
$state           = assign_state( 3, more( known( 3 ), 1 ), false );
assign( $state );
ck( 'an email the mail layer refuses is not counted as told; the notice has the singular form',
	array( $state['stats']['told'], $state['notices'] ),
	array( 0, array( '1 mentor could not be emailed about students assigned to them; the next sync tries again.' ) ) );

fresh();
seeded( 4, known( 4 ) );
$GLOBALS['take'] = false;
$state           = assign_state( 4, more( known( 4 ), 2 ), false );
assign( $state );
ck( 'two refused: the plural form', $state['notices'], array( '2 mentors could not be emailed about students assigned to them; the next sync tries again.' ) );
ck( 'no notice holds a name or an address', 0 === preg_match( '/Ada|Ben|Cy|example\.org/', implode( ' ', $state['notices'] ) ), true );

echo "\n=== A set that could not be saved ===\n";
$unsaved_notice = 'The site could not save its record of the students mentors have been emailed about, so the next sync tries again. Leave "Email a mentor when a student is assigned to them", in Settings under Who is emailed, as it is until a sync ends without this line.';
fresh();
$GLOBALS['refuse_option'] = array( WPCPM_Mentor_Assigned::OPT_TOLD => true );
$state = assign_state( 3, known( 3 ), false );
assign( $state );
ck( '(m) the first run cannot save the set: the notice once, and no seeding notice', array( count( $GLOBALS['mail'] ), $state['notices'], $state['phase'] ), array( 0, array( $unsaved_notice ), 'done' ) );
$GLOBALS['refuse_option'] = array();
$state = assign_state( 3, known( 3 ), false );
assign( $state );
ck( '(m) the next sync saves it: the seeding notice, and not this one', $state['notices'], array( 'The site now remembers who is on every mentor\'s list. Nobody was emailed about students already there.' ) );
$state = assign_state( 3, more( known( 3 ), 1 ), false );
assign( $state );
ck( '(m) a sync that saves: no notice', array( count( $GLOBALS['mail'] ), $state['notices'] ), array( 1, array() ) );

echo "\n=== The ceiling holds when the last step runs again ===\n";
fresh();
seeded( 30, known( 30 ) );
$state = assign_state( 30, more( known( 30 ), 30 ), true );
assign( $state );
$first = count( $GLOBALS['mail'] );
$GLOBALS['mail'] = array();
$state['phase']  = 'assign';
assign( $state );
ck( 'the same sync\'s last step again: 25 emails in all, not 30', array( $first, count( $GLOBALS['mail'] ) ), array( 25, 0 ) );
$state = assign_state( 30, more( known( 30 ), 30 ), true );
$GLOBALS['mail'] = array();
assign( $state );
ck( 'and the next sync emails the 5 left', count( $GLOBALS['mail'] ), 5 );

// The report counts every email accepted under the sync, also those an earlier call of the step sent.
fresh();
seeded( 5, known( 5 ) );
$state = assign_state( 5, more( known( 5 ), 5 ), true );
$again = $state; // The state as it was saved before the step ran, for a call that died before answering.
assign( $state );
$GLOBALS['mail'] = array();
assign( $again );
ck( 'the step run again from the saved state: nobody is emailed twice, and the report counts the 5 already sent', array( count( $GLOBALS['mail'] ), $again['stats']['told'] ), array( 0, 5 ) );

echo "\n=== A mentor with no account, and every other stat ===\n";
fresh();
seeded( 3, known( 3 ), 1 );
$state = assign_state( 3, more( known( 3 ), 3 ), false, 1 );
assign( $state );
ck( 'a mentor with no account is passed over: nothing for them, the other two are told',
	array( array_column( $GLOBALS['mail'], 'to' ), $state['stats']['told'], $state['stats']['assigned'], $state['stats']['mentors_with_students'] ),
	array( array( 1002, 1003 ), 2, 4, 2 ) );
ck( 'and nothing is written for them', array( get_user_meta( 1001, WPCPM_Mentors_Sync::META_MENTEES, true ) ), array( '' ) );
ck( 'the stat starts at 0 in a fresh run', WPCPM_Mentors_Sync::empty_stats()['told'], 0 );

echo "\n=== A run in flight at the deploy ===\n";
fresh();
seeded( 3, known( 3 ) );
$state = assign_state( 3, more( known( 3 ), 1 ), false );
unset( $state['stats']['told'] );
$warned = 0;
set_error_handler(
	static function () use ( &$warned ) {
		++$warned;
		return true;
	}
);
assign( $state );
restore_error_handler();
ck( 'a saved state whose stats lack told finishes assign with no warning, and a told value', array( $warned, $state['stats']['told'], $state['phase'] ), array( 0, 1, 'done' ) );

echo "\n=== What run() is handed ===\n";
$child = (string) shell_exec( 'WPCPM_RECORD_RUN=1 ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' 2>&1' );
preg_match( '/RECORDED (.*)/', $child, $m );
$got = isset( $m[1] ) ? json_decode( $m[1], true ) : null;
ck( 'every mentor of the run is handed over: no account with user ID 0, a mentor with no rows with an empty array, the rows by report ID; by_hand and a callable alive',
	$got,
	array(
		array(
			record( 1 ) => array( 0, array() ),
			record( 2 ) => array( 1002, array( 'recKNOWN0002' ) ),
			record( 3 ) => array( 1003, array() ),
		),
		true,
		true,
	) );

echo "\n=== A sync that lost its lock stops sending ===\n";
fresh();
seeded( 3, known( 3 ) );
$GLOBALS['steal'] = true;
$state            = assign_state( 3, more( known( 3 ), 3 ), true );
update_option( WPCPM_Mentors_Sync::OPT_STATE, $state );
unset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOCK ] );
WPCPM_Mentors_Sync::run_tick();
ck( 'after the first email another tick takes the lock: the sync sends no second one', count( $GLOBALS['mail'] ), 1 );
ck( 'and the saved state is still at assign: the run was not marked done', get_option( WPCPM_Mentors_Sync::OPT_STATE )['phase'], 'assign' );

echo "\n=== The report's row ===\n";
$screen = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors.php' );
ck( 'the stat told is labelled Mentors emailed about assigned students', false !== strpos( $screen, "'told'             => __( 'Mentors emailed about assigned students', 'wpcredits-program-manager' )," ), true );

echo "\n=== A student whose two rows name different schools ===\n";

/**
 * The reports, Students and assign steps of one run, over rows of the check's making: the two read
 * steps as a tick runs them, through a client that answers each table with the rows given, then the
 * assign step. One mentor, record( 1 ), with an account.
 */
function through_assign( array $reports, array $students ) {
	$state           = assign_state( 1, array(), true );
	$state['phase']  = 'reports';
	$client          = new Rows_Airtable( array( 'Reports' => $reports, 'Students' => $students ) );
	$GLOBALS['opts'] = array_diff_key( $GLOBALS['opts'], array( WPCPM_Mentors_Sync::OPT_LOCK => 1 ) );
	$take            = new ReflectionMethod( 'WPCPM_Mentors_Sync', 'acquire_lock' );
	if ( PHP_VERSION_ID < 80100 ) {
		$take->setAccessible( true );
	}
	$take->invoke( null );

	foreach ( array( 'phase_reports', 'phase_students' ) as $phase ) {
		$step = new ReflectionMethod( 'WPCPM_Mentors_Sync', $phase );
		if ( PHP_VERSION_ID < 80100 ) {
			$step->setAccessible( true );
		}
		$step->invokeArgs( null, array( &$state, $client, WPCPM_Settings::get() ) );
	}

	assign( $state );

	return $state;
}

$school_a = 'recINSTSCHOOLA001';
$school_b = 'recINSTSCHOOLB001';
$report_of = static function ( $id, $email, $school ) use ( $school_a ) {
	$cells = array( 'Name' => 'Pat Example', 'Email' => $email, 'Status' => 'In Sensei', 'Mentor' => array( record( 1 ) ) );
	if ( '' !== $school ) { $cells['Educational institution'] = array( $school ); }
	return array( 'id' => $id, 'fields' => $cells );
};
$student_of = static function ( $id, $email, $school ) {
	$cells = array( 'Email' => $email, 'Tutor ' => 'Marker Tutor', 'Your field of study' => 'Marker Study', 'Accessibility needs' => 'Marker Access' );
	if ( '' !== $school ) { $cells['Educational Institutions'] = array( $school ); }
	return array( 'id' => $id, 'fields' => $cells );
};
$mentee_three = static function () {
	$rows = (array) get_user_meta( 1001, WPCPM_Mentors_Sync::META_MENTEES, true );
	$row  = isset( $rows[0] ) && is_array( $rows[0] ) ? $rows[0] : array();
	return array( $row['tutor'] ?? null, $row['field_of_study'] ?? null, $row['accessibility'] ?? null );
};
$markers_written = static function () {
	$all = json_encode( array( $GLOBALS['umeta'], $GLOBALS['opts'] ) );
	return array( false !== strpos( $all, 'Marker Tutor' ), false !== strpos( $all, 'Marker Study' ), false !== strpos( $all, 'Marker Access' ) );
};

fresh();
through_assign( array( $report_of( 'recRSPLIT00000001', 'split@example.org', $school_b ) ), array( $student_of( 'recSSPLIT00000001', 'split@example.org', $school_a ) ) );
ck( 'the report row at one school and the Students row at another: the mentee row has the three empty', $mentee_three(), array( '', '', '' ) );
ck( 'and no option or meta the run wrote holds any of the Students row\'s three values', $markers_written(), array( false, false, false ) );

fresh();
through_assign(
	array( $report_of( 'recRSPLIT00000002', 'twice@example.org', $school_a ) ),
	array( $student_of( 'recSSPLIT00000002', 'twice@example.org', $school_a ), $student_of( 'recSSPLIT00000003', 'Twice@Example.org', $school_b ) )
);
ck( 'two Students rows of one address that disagree with each other: a conflict too, the three empty', array( $mentee_three(), $markers_written() ), array( array( '', '', '' ), array( false, false, false ) ) );

fresh();
through_assign( array( $report_of( 'recRAGREE00000001', 'agree@example.org', $school_a ) ), array( $student_of( 'recSAGREE00000001', 'agree@example.org', $school_a ) ) );
ck( 'a pair that agrees: the three are copied, as before', $mentee_three(), array( 'Marker Tutor', 'Marker Study', 'Marker Access' ) );

fresh();
through_assign( array( $report_of( 'recRBLANK00000001', 'blank-s@example.org', $school_b ) ), array( $student_of( 'recSBLANK00000001', 'blank-s@example.org', '' ) ) );
ck( 'a Students row with no school: copied, as before', $mentee_three(), array( 'Marker Tutor', 'Marker Study', 'Marker Access' ) );

fresh();
through_assign( array( $report_of( 'recRBLANK00000002', 'blank-r@example.org', '' ) ), array( $student_of( 'recSBLANK00000002', 'blank-r@example.org', $school_a ) ) );
ck( 'a report row with no school: copied, as before', $mentee_three(), array( 'Marker Tutor', 'Marker Study', 'Marker Access' ) );
ck( 'and the stored mentee row keeps its shape: no key of the join is left on it',
	array_keys( (array) ( get_user_meta( 1001, WPCPM_Mentors_Sync::META_MENTEES, true )[0] ?? array() ) ),
	array( 'record_id', 'name', 'email', 'status', 'is_past', 'start', 'end', 'institution', 'profile', 'username', 'slack', 'team', 'website', 'hours', 'link', 'tutor', 'field_of_study', 'accessibility' ) );

echo "\n=== A dry run ===\n";
$cli = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cli.php' );
preg_match( '/private function dry_run\(\) \{(.*?)\n\t\}\n/s', $cli, $m );
$body = isset( $m[1] ) ? $m[1] : '';
ck( 'the command line\'s dry run is found', '' !== $body, true );
ck( 'and neither tells mentors, starts a run, nor writes an option', array( false !== strpos( $body, 'Mentor_Assigned' ), false !== strpos( $body, 'update_option' ), false !== strpos( $body, '::start(' ) ), array( false, false, false ) );

echo "\n=== people_shadow (People R1, A17a): off, a whole run is today's, request for request and write for write ===\n";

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
			case 'wp_clear_scheduled_hook':
			case 'do_action':
				$what = (string) $entry[1];
				break;
			case 'update_user_meta':
			case 'delete_user_meta':
				$what = $entry[1] . ' ' . $entry[2];
				break;
			case 'airtable_fetch_page':
				$what = $entry[1] . ( empty( $entry[2]['offset'] ) ? '' : ' ' . $entry[2]['offset'] );
				break;
			case 'airtable_fetch_all':
			case 'roles':
			case 'mail_send':
			case 'queue_invite':
				$what = (string) $entry[1];
				break;
			case 'lock_sql':
			case 'wpdb_unmodeled':
				$what = preg_match( '/^(\w+)/', (string) $entry[1], $m ) ? $m[1] : '';
				break;
			case 'apply_filters':
				$what = (string) $entry[1];
				break;
			case 'wp_cache_set':
			case 'wp_cache_delete':
				$what = ( 'wp_cache_set' === $op ? $entry[3] : $entry[2] ) . ' ' . $entry[1];
				break;
			case 'wp_schedule_single_event':
				$what = (string) $entry[2];
				break;
			default:
				$what = '';
		}

		$lines[] = trim( $op . ' ' . $what ) . ' #' . substr( sha1( serialize( $entry ) ), 0, 12 );
	}

	return $lines;
}

/** A Mentors, Students Reports, Students or other row's ID, fourteen characters after `rec` as Airtable's are. */
function a17_id( $kind, $n ) {
	return 'rec' . substr( str_pad( $kind, 9, 'X' ), 0, 9 ) . sprintf( '%05d', $n );
}

/** A Mentors row of the base, Active as the sync reads it. */
function a17_mentor( $n ) {
	return array(
		'id'          => a17_id( 'MENTOR', $n ),
		'createdTime' => '2026-01-05T10:00:00.000Z',
		'fields'      => array(
			'Full Name'         => 'Mentor ' . $n,
			'Email'             => 'a17-mentor-' . $n . '@example.org',
			// An invented handle, `a17-mentor-<n>-example`, built so no address in this file names a handle in part.
			'WordPress profile' => 'https://profiles.wordpress.org/' . 'a17-mentor-' . $n . '-example/',
			'Status'            => 'Active',
		),
	);
}

/** A Students Reports row of the base: a current student of mentor `$mentor`. */
function a17_report( $n, $mentor ) {
	return array(
		'id'          => a17_id( 'REPORT', $n ),
		'createdTime' => '2026-01-05T10:00:00.000Z',
		'fields'      => array(
			'Name'                    => 'Student ' . $n,
			'Email'                   => 'a17-student-' . $n . '@example.org',
			'Status'                  => 'In Sensei',
			'Mentor'                  => array( a17_id( 'MENTOR', $mentor ) ),
			'Educational institution' => array( a17_id( 'INSTITUTE', 1 ) ),
			'Main Contribution Team'  => array( a17_id( 'TEAM', 1 ) ),
			'Internship Start Date'   => '2026-10-01',
			'Internship End Date'     => '2027-01-0' . ( 1 + $n % 9 ),
		),
	);
}

/** A Students row of the base, with the tutor the assign step joins by address. */
function a17_student( $n ) {
	return array(
		'id'          => a17_id( 'STUDENT', $n ),
		'createdTime' => '2026-01-05T10:00:00.000Z',
		'fields'      => array(
			'Email'  => 'a17-student-' . $n . '@example.org',
			'Tutor ' => 'Tutor ' . $n,
		),
	);
}

/** The base: `$mentors` Active mentors, each report `$n => mentor`, a Students row for each report. */
function a17_base( array $mentors, array $reports ) {
	$base = array(
		'Institutions' => array( array( 'id' => a17_id( 'INSTITUTE', 1 ), 'fields' => array( 'Name' => 'Example University' ) ) ),
		'Teams'        => array( array( 'id' => a17_id( 'TEAM', 1 ), 'fields' => array( 'Name' => 'Example Team' ) ) ),
		'Mentors'      => array(),
		'Reports'      => array(),
		'Students'     => array(),
	);
	foreach ( $mentors as $n ) {
		$base['Mentors'][] = a17_mentor( $n );
	}
	foreach ( $reports as $n => $mentor ) {
		$base['Reports'][]  = a17_report( $n, $mentor );
		$base['Students'][] = a17_student( $n );
	}
	return $base;
}

/** What a run reads beside the stand-in's own settings. */
function a17_settings() {
	return array(
		'institutions_name_field' => 'Name',
		'teams_name_field'        => 'Name',
	);
}

/** The world as a check keeps it: the options, the accounts (copies), their meta, the cron, the base, the posts. */
function a17_keep() {
	return array( $GLOBALS['opts'], serialize( $GLOBALS['users'] ), $GLOBALS['umeta'], $GLOBALS['cron'], $GLOBALS['base'], $GLOBALS['posts'], $GLOBALS['pmeta'], $GLOBALS['transients'] );
}

/** Put a kept world back. */
function a17_restore( array $world ) {
	list( $GLOBALS['opts'], $users, $GLOBALS['umeta'], $GLOBALS['cron'], $GLOBALS['base'], $GLOBALS['posts'], $GLOBALS['pmeta'], $GLOBALS['transients'] ) = $world;
	$GLOBALS['users'] = unserialize( $users );
}

/**
 * A whole run as the Sync tab starts one: `start()`, then ticks until the run's state is gone, the run stopped, or
 * `$ticks` went by.
 *
 * @param int $ticks At most this many ticks.
 */
function a17_run_sync( $ticks = 20 ) {
	WPCPM_Mentors_Sync::start();

	for ( $i = 0; $i < $ticks; $i++ ) {
		$state = get_option( WPCPM_Mentors_Sync::OPT_STATE );

		if ( ! is_array( $state ) || 'done' === ( $state['phase'] ?? '' ) || ! empty( $state['guard'] ) ) {
			break;
		}

		WPCPM_Mentors_Sync::run_tick( 60 );
	}
}

/**
 * One whole run from a kept world, recorded: `start()` and the ticks it takes, `people_shadow` set as given (null
 * leaves it out of the settings, as on a site that never saved it).
 *
 * `$arrange` runs before `start()`, unrecorded; `$then` runs after the run's ticks, recorded, for a run that takes
 * more than one go (a refused read waited out, a tick that died and the one that resumes it).
 *
 * @param bool|null     $shadow  The setting.
 * @param array         $world   The world to start from.
 * @param callable|null $arrange What is set up before the run.
 * @param callable|null $then    What happens after its ticks.
 * @return array{0: string[], 1: array} The lines, and the raw recording.
 */
function a17_recorded_run( $shadow, array $world, $arrange = null, $then = null ) {
	a17_restore( $world );

	unset( $GLOBALS['base_fail'], $GLOBALS['after_write'] );

	$GLOBALS['settings'] = a17_settings();
	$GLOBALS['mail']     = array();
	$GLOBALS['take']     = true;
	$GLOBALS['steal']    = false;
	$GLOBALS['cron_now'] = false;
	$GLOBALS['password'] = 0;
	$GLOBALS['next_user'] = 2000;

	if ( null !== $shadow ) {
		$GLOBALS['settings']['people_shadow'] = $shadow;
	}

	if ( is_callable( $arrange ) ) {
		$arrange();
	}

	$t0                       = time();
	$GLOBALS['rec_lock_seen'] = count( $GLOBALS['wpdb']->statements );
	$GLOBALS['rec_odd_seen']  = count( $GLOBALS['wpdb']->unmodeled );
	$GLOBALS['rec']           = array();

	try {
		a17_run_sync();
	} catch ( RuntimeException $died ) {
		$GLOBALS['run_crash'] = $died->getMessage();
	}

	if ( is_callable( $then ) ) {
		$then();
	}

	rec_lock_statements();

	$recording      = $GLOBALS['rec'];
	$GLOBALS['rec'] = null;

	return array( rec_lines( $recording, $t0 ), $recording );
}

// The world before the recorded run: three mentors linked to their accounts and a fourth the first run made an
// account for, each with the students the first run stored and the remembered set it seeded; a fifth account
// linked to a mentor the base no longer holds as Active. Then the base gains a student for mentor 1 and a fifth
// Active mentor with no account, so the recorded run links, creates, revokes, assigns and emails.
fresh();
$GLOBALS['settings'] = a17_settings();
$GLOBALS['posts']      = array();
$GLOBALS['pmeta']      = array();
$GLOBALS['transients'] = array();
for ( $n = 1; $n <= 3; $n++ ) {
	an_account( 1000 + $n, 'Mentor ' . $n, 'a17-mentor-' . $n . '@example.org', array( 'wpcpm_mentor' ), array( WPCPM_Mentors_Sync::META_RECORD_ID => a17_id( 'MENTOR', $n ), WPCPM_Mentors_Sync::META_ACTIVE => 1 ) );
}
an_account( 1009, 'Mentor 9', 'a17-mentor-9@example.org', array( 'wpcpm_mentor' ), array( WPCPM_Mentors_Sync::META_RECORD_ID => a17_id( 'MENTOR', 9 ), WPCPM_Mentors_Sync::META_ACTIVE => 1 ) );
$GLOBALS['base']      = a17_base( array( 1, 2, 3, 4, 9 ), array( 1 => 1, 2 => 2, 3 => 1 ) );
$GLOBALS['password']  = 0;
$GLOBALS['next_user'] = 1500;
a17_run_sync();
$a17_seeded = get_option( WPCPM_Mentor_Assigned::OPT_TOLD );
$GLOBALS['base'] = a17_base( array( 1, 2, 3, 4, 5 ), array( 1 => 1, 2 => 2, 3 => 1, 4 => 1, 5 => 2 ) );
$GLOBALS['mail'] = array();
$a17_world       = a17_keep();

ck( 'the world is set: the first run ended, stored its lists and seeded the set, and mentor 9 is still linked and active',
	array( get_option( WPCPM_Mentors_Sync::OPT_STATE ), is_array( $a17_seeded ), count( get_user_meta( 1001, WPCPM_Mentors_Sync::META_MENTEES, true ) ), (int) get_user_meta( 1009, WPCPM_Mentors_Sync::META_ACTIVE, true ) ),
	array( false, true, 2, 1 ) );

/** A refused read of the Students Reports table (a rate limit), waited out: the tick that resumes it, as cron would. */
$a17_refused_arrange = static function () {
	$GLOBALS['base_fail']['Reports'] = array( new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable rate limit hit.', array( 'status' => 429, 'retry_after' => 30 ) ) );
};
$a17_refused_then    = static function () {
	unset( $GLOBALS['cron'][ WPCPM_Mentors_Sync::CRON_TICK ] );
	WPCPM_Mentors_Sync::run_tick( 60 );
};

/**
 * A tick that dies in the middle of the run, the moment after the state of its first Students Reports slice was
 * written (a fatal: nothing after it runs, the tick lock is not let go), and the tick that resumes the run once the
 * lock ran out.
 */
$a17_died_arrange = static function () {
	$watch = static function () use ( &$watch ) {
		if ( 'reports' === ( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['phase'] ?? '' ) && ! empty( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['offset'] ) ) {
			throw new RuntimeException( 'The tick died.' );
		}

		$GLOBALS['after_write'][ WPCPM_Mentors_Sync::OPT_STATE ] = $watch;
	};

	$GLOBALS['after_write'][ WPCPM_Mentors_Sync::OPT_STATE ] = $watch;
};
$a17_died_then    = static function () {
	unset( $GLOBALS['after_write'] );
	// The lock's time ran out: a row whose time is long past, as the database holds one.
	$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOCK ] = '1';
	WPCPM_Mentors_Sync::run_tick( 60 );
};

list( $a17_today, $a17_today_raw ) = a17_recorded_run( null, $a17_world );
$a17_today_mail                      = $GLOBALS['mail'];
$a17_today_report                    = get_option( WPCPM_Mentors_Sync::OPT_REPORT );
list( $a17_refused )                 = a17_recorded_run( null, $a17_world, $a17_refused_arrange, $a17_refused_then );
list( $a17_died )                    = a17_recorded_run( null, $a17_world, $a17_died_arrange, $a17_died_then );

if ( getenv( 'WPCPM_PRINT_RECORDING' ) ) {
	echo var_export( $a17_today, true ), "\n";
	printf( "today %d %s\nrefused %d %s\ndied %d %s\n", count( $a17_today ), sha1( implode( "\n", $a17_today ) ), count( $a17_refused ), sha1( implode( "\n", $a17_refused ) ), count( $a17_died ), sha1( implode( "\n", $a17_died ) ) );
}

// The run pinned from the code as it stood before the mentors sync knew people_shadow (56aec094), recorded and kept
// before the sync was changed: a whole run, in order. Each line is what was done, to what, and a fingerprint of every
// value it was done with, the clock read as `~t`. Run with WPCPM_PRINT_RECORDING=1 to print them again. Retaken with
// 1.123.108, in ten lines and the two fingerprints below: the run's state also keeps `schools` and `report_schools`,
// and the Students read also asks for the institution column. With those two left out, every line is the one pinned.
$a17_pinned_today = array(
	'update_option wpcpm_mentors_state #46badda94005',
	'delete_option wpcpm_mentors_last_error #991130619981',
	'wp_schedule_single_event wpcpm_mentors_sync_tick #073d3cc1c8ef',
	'lock_sql INSERT #56fb9b020d62',
	'airtable_fetch_schema #5954b96d3777',
	'lock_sql UPDATE #45c52afbd1e2',
	'update_option wpcpm_mentors_state #f31ea818a7c2',
	'airtable_fetch_all Institutions #13f2ccd87137',
	'update_option wpcpm_mentors_lookups #f5b00d41026c',
	'lock_sql UPDATE #45c52afbd1e2',
	'update_option wpcpm_mentors_state #7f0a6fc3a40a',
	'airtable_fetch_all Teams #15b87777e970',
	'update_option wpcpm_mentors_lookups #f5b00d41026c',
	'lock_sql UPDATE #45c52afbd1e2',
	'update_option wpcpm_mentors_state #0f3ee833f6f6',
	'lock_sql UPDATE #45c52afbd1e2',
	'update_option wpcpm_mentors_state #50c029296ec7',
	'apply_filters wpcpm_mentors_fields #422732de3469',
	'airtable_fetch_page Mentors #4ec7fd572cf1',
	'lock_sql UPDATE #45c52afbd1e2',
	'update_user_meta 1001 wpcpm_mentor_record_id #aa6470989df7',
	'delete_user_meta 1001 wpcpm_mentor_row_pending #6bb24eca7f5a',
	'update_user_meta 1001 wpcpm_mentor_profile #ec6801681adc',
	'update_user_meta 1001 wpcpm_mentor_active #d41323405a23',
	'update_user_meta 1002 wpcpm_mentor_record_id #a886ae06102d',
	'delete_user_meta 1002 wpcpm_mentor_row_pending #079217bcc9c7',
	'update_user_meta 1002 wpcpm_mentor_profile #e4233289c352',
	'update_user_meta 1002 wpcpm_mentor_active #e2ef42bffd8d',
	'lock_sql UPDATE #45c52afbd1e2',
	'update_option wpcpm_mentors_state #166694ab0c38',
	'apply_filters wpcpm_mentors_fields #422732de3469',
	'airtable_fetch_page Mentors off2 #6804aaabe046',
	'lock_sql UPDATE #45c52afbd1e2',
	'update_user_meta 1003 wpcpm_mentor_record_id #7f2a437db922',
	'delete_user_meta 1003 wpcpm_mentor_row_pending #09c73ebccf1a',
	'update_user_meta 1003 wpcpm_mentor_profile #857a690a93f0',
	'update_user_meta 1003 wpcpm_mentor_active #be47c7d4da78',
	'update_user_meta 1500 wpcpm_mentor_record_id #8e8fd52c8a8c',
	'delete_user_meta 1500 wpcpm_mentor_row_pending #981c08974dc7',
	'update_user_meta 1500 wpcpm_mentor_profile #60e043e83142',
	'update_user_meta 1500 wpcpm_mentor_active #71fd49bcdd47',
	'lock_sql UPDATE #45c52afbd1e2',
	'update_option wpcpm_mentors_state #ae4717e38789',
	'apply_filters wpcpm_mentors_fields #422732de3469',
	'airtable_fetch_page Mentors off4 #d5a955d96b07',
	'lock_sql UPDATE #45c52afbd1e2',
	'wp_insert_user #820912b65780',
	'update_user_meta 2000 wpcpm_mentor_record_id #6b1faae5a435',
	'update_user_meta 2000 wpcpm_mentor_profile #1f0b59ecda03',
	'update_user_meta 2000 wpcpm_mentor_active #db28638e2eae',
	'update_option wpcpm_mentors_sponsorship #af4292f3cf96',
	'update_option wpcpm_mentors_directory #b3bc4851e4f9',
	'lock_sql UPDATE #45c52afbd1e2',
	'update_option wpcpm_mentors_state #037f15d76855',
	'update_user_meta 1009 wpcpm_mentor_active #672e73576d6c',
	'delete_user_meta 1009 wpcpm_mentees #755a4d2e57db',
	'roles 1009 #f903ea4313c4',
	'roles 1009 #2a6d34354a83',
	'lock_sql UPDATE #45c52afbd1e2',
	'update_option wpcpm_mentors_state #614f4bdc9a2c',
	'apply_filters wpcpm_mentors_fields #422732de3469',
	'airtable_fetch_page Reports #213f298a5f68',
	'lock_sql UPDATE #45c52afbd1e2',
	'lock_sql UPDATE #45c52afbd1e2',
	'update_option wpcpm_mentors_state #621bd785b328',
	'apply_filters wpcpm_mentors_fields #422732de3469',
	'airtable_fetch_page Reports off2 #c061d5edc40d',
	'lock_sql UPDATE #45c52afbd1e2',
	'lock_sql UPDATE #45c52afbd1e2',
	'update_option wpcpm_mentors_state #2b6acd58a525',
	'apply_filters wpcpm_mentors_fields #422732de3469',
	'airtable_fetch_page Reports off4 #a96bc5a777ba',
	'lock_sql UPDATE #45c52afbd1e2',
	'lock_sql UPDATE #45c52afbd1e2',
	'update_option wpcpm_mentors_state #f4c82a43410a',
	'apply_filters wpcpm_mentors_fields #422732de3469',
	'airtable_fetch_page Students #6b7258867053',
	'lock_sql UPDATE #45c52afbd1e2',
	'lock_sql UPDATE #45c52afbd1e2',
	'update_option wpcpm_mentors_state #d7245cd04c2b',
	'apply_filters wpcpm_mentors_fields #422732de3469',
	'airtable_fetch_page Students off2 #a735c35f9e4e',
	'lock_sql UPDATE #45c52afbd1e2',
	'lock_sql UPDATE #45c52afbd1e2',
	'update_option wpcpm_mentors_state #61bc523f9d2c',
	'apply_filters wpcpm_mentors_fields #422732de3469',
	'airtable_fetch_page Students off4 #048af6dfa9a0',
	'lock_sql UPDATE #45c52afbd1e2',
	'lock_sql UPDATE #45c52afbd1e2',
	'update_option wpcpm_mentors_state #1079606af74c',
	'update_user_meta 1001 wpcpm_mentees #f1724ff4b6c3',
	'update_user_meta 1001 wpcpm_mentee_count #f946d3020775',
	'update_user_meta 1001 wpcpm_mentee_past_count #dcdcc751dcdb',
	'update_user_meta 1001 wpcpm_mentees_updated #07ac48d3b46c',
	'update_user_meta 1002 wpcpm_mentees #405c2af19f6a',
	'update_user_meta 1002 wpcpm_mentee_count #a18c9c144c68',
	'update_user_meta 1002 wpcpm_mentee_past_count #d7356a7e076e',
	'update_user_meta 1002 wpcpm_mentees_updated #ac74f184d04f',
	'delete_user_meta 1003 wpcpm_mentees #a07317e2eec4',
	'delete_user_meta 1003 wpcpm_mentee_count #83b0a0a5cbfe',
	'delete_user_meta 1003 wpcpm_mentee_past_count #f2c50b92e413',
	'update_user_meta 1003 wpcpm_mentees_updated #d20b45bd6061',
	'delete_user_meta 1500 wpcpm_mentees #6aa61b0d66d0',
	'delete_user_meta 1500 wpcpm_mentee_count #0f5255787c1e',
	'delete_user_meta 1500 wpcpm_mentee_past_count #fc2e423c37f6',
	'update_user_meta 1500 wpcpm_mentees_updated #543ee74a1c34',
	'delete_user_meta 2000 wpcpm_mentees #8ce2e12362e4',
	'delete_user_meta 2000 wpcpm_mentee_count #1cb8e8532ae6',
	'delete_user_meta 2000 wpcpm_mentee_past_count #a0211550d81a',
	'update_user_meta 2000 wpcpm_mentees_updated #29f217d26cd4',
	'mail_send 1001 #0304024a2e75',
	'update_option wpcpm_mentees_told #a7ec67da05b5',
	'lock_sql UPDATE #45c52afbd1e2',
	'mail_send 1002 #679df5057c28',
	'update_option wpcpm_mentees_told #7e256cefd302',
	'lock_sql UPDATE #45c52afbd1e2',
	'update_option wpcpm_mentors_state #461616d90013',
	'lock_sql DELETE #9f465330ac94',
	'update_option wpcpm_mentors_report #485beb589ab4',
	'delete_option wpcpm_mentors_last_error #991130619981',
	'update_option wpcpm_mentors_last_sync #78bb66a8f0d5',
	'delete_option wpcpm_mentors_state #e242f41df94b',
	'wp_clear_scheduled_hook wpcpm_mentors_sync_tick #acd80e9eea3b',
);

ck( 'off, a whole run makes the requests, the writes, the hooks, the cron calls, the filters, the cache and every statement to the database it made before people_shadow reached the mentors sync: the same 123, in the same order, with the same values',
	$a17_today, $a17_pinned_today );
// Two runs of more than one tick, pinned by their count and a fingerprint of their whole list.
ck( 'off, a run whose Students Reports read is refused and waited out is the run it was, tick for tick',
	array( count( $a17_refused ), sha1( implode( "\n", $a17_refused ) ) ), array( 130, '09069e7d2af7eb1a1cb8d1ed5f7736a52fdce4ba' ) );
ck( 'off, a run whose tick dies in the Students Reports read and is resumed once its lock runs out is the run it was',
	array( count( $a17_died ), sha1( implode( "\n", $a17_died ) ) ), array( 125, '85cc4460c6d91ea5ffc6dd300d9004a655bf9b52' ) );
list( $a17_false ) = a17_recorded_run( false, $a17_world );
ck( 'and stored as false, the setting makes the same run as a site that never saved it', $a17_false, $a17_pinned_today );
ck( 'no statement of any recorded run got past the options table\'s stand-in unrecorded: none is unmodeled',
	array( $GLOBALS['wpdb']->unmodeled, array_values( array_filter( $a17_today, static function ( $l ) { return 0 === strpos( $l, 'wpdb_unmodeled' ); } ) ) ), array( array(), array() ) );

// The recording reads every moment within a day as one mark, so the moments the run writes are checked here: a run
// with the setting off whose start is set two hours back before its last tick writes the report's end and the
// last-run time from that tick's clock, never the run's start.
a17_restore( $a17_world );
$GLOBALS['settings'] = a17_settings();
WPCPM_Mentors_Sync::start();
$a17_back = time() - 2 * HOUR_IN_SECONDS;
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['started'] = $a17_back;
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['touched'] = $a17_back;
$a17_from = time();
WPCPM_Mentors_Sync::run_tick( 60 );
$a17_to       = time();
$a17_finished = (int) ( get_option( WPCPM_Mentors_Sync::OPT_REPORT )['finished'] ?? 0 );
$a17_last     = (int) get_option( WPCPM_Mentors_Sync::OPT_LAST );
ck( 'off, the report\'s end and the last-run time fall within the last tick\'s seconds, not at the run\'s start two hours back',
	array( isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ), $a17_finished >= $a17_from && $a17_finished <= $a17_to, $a17_last >= $a17_from && $a17_last <= $a17_to, (int) ( get_option( WPCPM_Mentors_Sync::OPT_REPORT )['started'] ?? 0 ) ),
	array( false, true, true, $a17_back ) );

echo "\n=== people_shadow (People R1, A17a): on, the outputs are written at the end of assign, and the record phase runs the fill's tick ===\n";

/*
 * `WPCPM_People_Fill`, stood in whole, as bin/test-students-sync.php stands it in: this suite pins the record phase's
 * wiring in the mentors sync, and bin/test-people-fill.php pins the fill's tick for the mentors on the real class.
 * Each call is kept; `$script`, when set, is the tick (handed the state by reference, answering as the real one
 * does); unset, a tick ends the fill at once. `clear_stage()` deletes the staging names of the group it is given, as
 * the real one does, so a check can see none remains. Nothing here records a write, so a recording is the sync's own.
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

/**
 * A recording's lines less the run's own working state and the tick lock: what the run read and what it wrote for
 * others to read, in order.
 *
 * @param string[] $lines The lines.
 * @return string[]
 */
function a17_outward( array $lines ) {
	return array_values(
		array_filter(
			$lines,
			static function ( $line ) {
				return 0 !== strpos( $line, 'update_option ' . WPCPM_Mentors_Sync::OPT_STATE . ' ' ) && 0 !== strpos( $line, 'lock_sql ' );
			}
		)
	);
}

/** Whether a line writes one of the run's outputs: the report, the cleared error, the last-run time. */
function a17_is_output( $line ) {
	return 1 === preg_match( '/^(update_option (wpcpm_mentors_report|wpcpm_mentors_last_sync)|delete_option wpcpm_mentors_last_error) /', $line );
}

/** The outputs a recording writes, in order, from the first tick on (`start()` clears the last error too). */
function a17_outputs( array $lines ) {
	$ticks = false;
	$out   = array();

	foreach ( $lines as $line ) {
		$ticks = $ticks || 0 === strpos( $line, 'lock_sql ' );

		if ( $ticks && a17_is_output( $line ) ) {
			$out[] = $line;
		}
	}

	return $out;
}

/** The phase of each state the run wrote, with whether its outputs were due or written by then, in order. */
function a17_phases( array $raw ) {
	$phases = array();

	foreach ( $raw as $entry ) {
		if ( 'update_option' === $entry[0] && WPCPM_Mentors_Sync::OPT_STATE === $entry[1] ) {
			$phase = (string) ( $entry[2]['phase'] ?? '' );
			$phase = ! empty( $entry[2]['outputs'] ) ? $phase . '+outputs' : ( ! empty( $entry[2]['outputs_at'] ) ? $phase . '+due' : $phase );

			if ( empty( $phases ) || end( $phases ) !== $phase ) {
				$phases[] = $phase;
			}
		}
	}

	return $phases;
}

/** The index of the first state write at a phase, or -1. */
function a17_first_at( array $raw, $phase ) {
	foreach ( $raw as $i => $entry ) {
		if ( 'update_option' === $entry[0] && WPCPM_Mentors_Sync::OPT_STATE === $entry[1] && $phase === ( $entry[2]['phase'] ?? '' ) ) {
			return (int) $i;
		}
	}

	return -1;
}

/** The indexes of the entries of one kind. */
function a17_at( array $raw, $op ) {
	return array_keys( array_filter( $raw, static function ( $entry ) use ( $op ) { return $op === $entry[0]; } ) );
}

/** The calls the stood-in fill was given since the list was emptied, by name. */
function a17_fill_calls( $name ) {
	return array_values( array_filter( WPCPM_People_Fill::$calls, static function ( $c ) use ( $name ) { return $name === $c[0]; } ) );
}

/** Some of the fill's staging, the students' among it, as two fills between their ticks leave it. */
function a17_stage_some() {
	$GLOBALS['opts']['wpcpm_people_stage_mentors_0']       = array( array( 'id' => 'recSTAGED00000003' ) );
	$GLOBALS['opts']['wpcpm_people_stage_mentors_1']       = array( array( 'id' => 'recSTAGED00000004' ) );
	$GLOBALS['opts']['wpcpm_people_stage_plan_mentors_0']  = array( 'chunks' => 0, 'plan' => array() );
	$GLOBALS['opts']['wpcpm_people_stage_students_0']      = array( array( 'id' => 'recSTAGED00000001' ) );
	$GLOBALS['opts']['wpcpm_people_stage_plan_students_0'] = array( 'chunks' => 0, 'plan' => array() );
}

/** The staging options' names, sorted. */
function a17_staged() {
	$names = array_values( array_filter( array_map( 'strval', array_keys( $GLOBALS['opts'] ) ), static function ( $n ) { return 0 === strpos( $n, 'wpcpm_people_stage_' ); } ) );
	sort( $names );
	return $names;
}

$a17_today_outward = a17_outward( $a17_today );
$a17_today_outputs = a17_outputs( $a17_today );
$a17_students_kept = array( 'wpcpm_people_stage_plan_students_0', 'wpcpm_people_stage_students_0' );

ck( 'off, phases() is today\'s seven, in their order',
	array_keys( WPCPM_Mentors_Sync::phases() ), array( 'schema', 'lookups', 'mentors', 'revoke', 'reports', 'students', 'assign' ) );
ck( 'off, the run ends done after assign, its three outputs written once, by the end of the run',
	array( a17_phases( $a17_today_raw ), $a17_today_outputs ),
	array( array( 'schema', 'lookups', 'mentors', 'revoke', 'reports', 'students', 'assign', 'done' ), array( 'update_option wpcpm_mentors_report #485beb589ab4', 'delete_option wpcpm_mentors_last_error #991130619981', 'update_option wpcpm_mentors_last_sync #78bb66a8f0d5' ) ) );

$GLOBALS['settings']['people_shadow'] = true;
$a17_phases_on = WPCPM_Mentors_Sync::phases();
unset( $GLOBALS['settings']['people_shadow'] );

ck( 'on, phases() is eight, record last, after assign, with the label the students sync gives its own',
	array( array_keys( $a17_phases_on ), $a17_phases_on['record']['label'] ?? null, array_slice( $a17_phases_on, 0, 7, true ) === WPCPM_Mentors_Sync::phases() ),
	array( array( 'schema', 'lookups', 'mentors', 'revoke', 'reports', 'students', 'assign', 'record' ), "Filling the site's record", true ) );

// A fill of three slices, each answering true.
WPCPM_People_Fill::$calls  = array();
$a17_slices                = 0;
WPCPM_People_Fill::$script = static function ( array &$state ) use ( &$a17_slices ) {
	++$a17_slices;
	$state['record']['step'] = 3 === $a17_slices ? 'done' : 'read';
	return true;
};
list( $a17_on, $a17_on_raw ) = a17_recorded_run( true, $a17_world );
$a17_on_mail                 = $GLOBALS['mail'];
$a17_on_report               = get_option( WPCPM_Mentors_Sync::OPT_REPORT );
WPCPM_People_Fill::$script   = null;
$a17_on_record               = a17_first_at( $a17_on_raw, 'record' );
$a17_on_before               = a17_outputs( array_slice( $a17_on, 0, max( 0, $a17_on_record ) ) );
$a17_on_after                = array_values( array_filter( array_slice( $a17_on, max( 0, $a17_on_record ) ), 'a17_is_output' ) );

ck( 'on, the run goes through record to done: the assign slice marks the outputs due, the next writes them and moves to record, and the state carries the mark from then on',
	a17_phases( $a17_on_raw ), array( 'schema', 'lookups', 'mentors', 'revoke', 'reports', 'students', 'assign', 'assign+due', 'record+outputs', 'done+outputs' ) );
ck( 'on, the report, the cleared error and the last-run time are written before the phase is record, each once, with the values they had off; none at done',
	array( $a17_on_record > 0, $a17_on_before, $a17_on_after ), array( true, $a17_today_outputs, array() ) );
ck( 'on, the record phase calls the fill\'s tick for the mentors, with the run\'s client and the tick\'s deadline, until it says the fill is over',
	array( a17_fill_calls( 'tick' ), $a17_slices ), array( array_fill( 0, 3, array( 'tick', 'mentors', true ) ), 3 ) );
ck( 'on, what the run reads and writes for others is today\'s, request for request and write for write: every mentor\'s list, its counts and its time, and the emails, to the same mentors in the same order; only its own state and its lock differ',
	a17_outward( $a17_on ), $a17_today_outward );
ck( 'on, the assignment emails are the same messages to the same mentors as a run with the setting off, and every one went before the record phase began',
	array( $a17_on_mail, count( $a17_on_mail ) > 0, array() !== a17_at( $a17_on_raw, 'mail_send' ) && max( a17_at( $a17_on_raw, 'mail_send' ) ) < $a17_on_record ),
	array( $a17_today_mail, true, true ) );
ck( 'on, the run\'s stats and notices are those of a run with the setting off, and no error was written',
	array( ( $a17_on_report['stats'] ?? null ) === ( $a17_today_report['stats'] ?? 'none' ), ( $a17_on_report['notices'] ?? null ) === ( $a17_today_report['notices'] ?? 'none' ), get_option( WPCPM_Mentors_Sync::OPT_ERROR, '' ) ),
	array( true, true, '' ) );
ck( 'on, the run still ends as today: its state deleted and its tick unscheduled, last',
	array_slice( $a17_on, -2 ), array_slice( $a17_today, -2 ) );

// A fill that failed (the stood-in tick ends it with its error kept in the fill's own state): the sync's error
// option is never written, by any line of the run.
WPCPM_People_Fill::$script = static function ( array &$state ) {
	$state['record']['step']  = 'done';
	$state['record']['error'] = 'Airtable request failed (HTTP 403): no access';
	return true;
};
list( $a17_failed, $a17_failed_raw ) = a17_recorded_run( true, $a17_world );
WPCPM_People_Fill::$script           = null;
ck( 'a fill that failed: the sync never writes its error option, and ends done with the outputs of a run with the setting off',
	array( array_values( array_filter( $a17_failed, static function ( $l ) { return 0 === strpos( $l, 'update_option ' . WPCPM_Mentors_Sync::OPT_ERROR . ' ' ); } ) ), get_option( WPCPM_Mentors_Sync::OPT_ERROR, '' ), a17_outputs( $a17_failed ), isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ) ),
	array( array(), '', $a17_today_outputs, false ) );

// The two slices of item 124: a tick that dies once the outputs are due and before they are written, and the tick
// that resumes the run once its lock ran out, writes them once, whole, with the mark's moment.
$a17_die_when = static function ( callable $when ) {
	return static function () use ( $when ) {
		$watch = static function () use ( &$watch, $when ) {
			if ( $when() ) {
				throw new RuntimeException( 'The tick died.' );
			}

			$GLOBALS['after_write'][ WPCPM_Mentors_Sync::OPT_STATE ] = $watch;
		};

		$GLOBALS['after_write'][ WPCPM_Mentors_Sync::OPT_STATE ] = $watch;
	};
};
$a17_resume   = static function () {
	unset( $GLOBALS['after_write'] );
	$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOCK ] = '1';
	WPCPM_Mentors_Sync::run_tick( 60 );
};
$a17_due      = static function () {
	$state = $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ?? array();
	return ! empty( $state['outputs_at'] ) && empty( $state['outputs'] );
};

unset( $GLOBALS['run_crash'] );
list( $a17_died_due, $a17_died_due_raw ) = a17_recorded_run( true, $a17_world, $a17_die_when( $a17_due ), $a17_resume );
ck( 'on, a tick that dies once the outputs are due: the resumed run writes them once, sends no email again, and reads and writes for others what an unbroken run does',
	array( $GLOBALS['run_crash'] ?? null, a17_outputs( $a17_died_due ), a17_outward( $a17_died_due ), $GLOBALS['mail'], isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ) ),
	array( 'The tick died.', $a17_today_outputs, $a17_today_outward, $a17_today_mail, false ) );

$a17_mark = 0;
a17_recorded_run(
	true,
	$a17_world,
	$a17_die_when( $a17_due ),
	static function () use ( $a17_resume, &$a17_mark ) {
		$a17_mark = time() - 2 * HOUR_IN_SECONDS;
		$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['outputs_at'] = $a17_mark;
		$a17_resume();
	}
);
ck( 'on, the resumed run stamps the report\'s end and the last-run time with the mark\'s moment, never the clock of the tick that writes them',
	array( get_option( WPCPM_Mentors_Sync::OPT_REPORT )['finished'] ?? null, get_option( WPCPM_Mentors_Sync::OPT_LAST ), isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ) ),
	array( $a17_mark, $a17_mark, false ) );

// A tick that dies after the report is written: the resumed run writes them all again, each with the value it had.
list( $a17_died_writing ) = a17_recorded_run(
	true,
	$a17_world,
	static function () {
		$GLOBALS['after_write'][ WPCPM_Mentors_Sync::OPT_REPORT ] = static function () {
			throw new RuntimeException( 'The tick died.' );
		};
	},
	$a17_resume
);
ck( 'on, a tick that dies after the report is written: the resumed run writes every output, the report again with the value it had',
	a17_outputs( $a17_died_writing ), array_merge( array( $a17_today_outputs[0] ), $a17_today_outputs ) );

// Turned either way during a run.
$a17_switch_at = static function ( $phase, $to ) {
	return static function () use ( $phase, $to ) {
		$watch = static function () use ( &$watch, $phase, $to ) {
			if ( $phase === ( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['phase'] ?? '' ) ) {
				$GLOBALS['settings']['people_shadow'] = $to;

				return;
			}

			$GLOBALS['after_write'][ WPCPM_Mentors_Sync::OPT_STATE ] = $watch;
		};

		$GLOBALS['after_write'][ WPCPM_Mentors_Sync::OPT_STATE ] = $watch;
	};
};

WPCPM_People_Fill::$calls  = array();
WPCPM_People_Fill::$script = static function ( array &$state ) {
	a17_stage_some();
	$state['record']['step']              = 'read';
	$GLOBALS['settings']['people_shadow'] = false;
	return true;
};
list( $a17_off_mid, $a17_off_mid_raw ) = a17_recorded_run( true, $a17_world );
WPCPM_People_Fill::$script             = null;
ck( 'turned off mid-fill: the next slice clears the mentors\' staging, keeps the students\', and ends the run done, its outputs written once, before record',
	array( a17_fill_calls( 'clear_stage' ), a17_staged(), count( a17_fill_calls( 'tick' ) ), a17_phases( $a17_off_mid_raw ), a17_outputs( $a17_off_mid ), a17_outward( $a17_off_mid ), isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ) ),
	array( array( array( 'clear_stage', 'mentors' ) ), $a17_students_kept, 1, array( 'schema', 'lookups', 'mentors', 'revoke', 'reports', 'students', 'assign', 'assign+due', 'record+outputs', 'done+outputs' ), $a17_today_outputs, $a17_today_outward, false ) );

list( $a17_off_in_assign ) = a17_recorded_run( true, $a17_world, $a17_switch_at( 'students', false ) );
ck( 'turned off before assign ends, a run that started on is today\'s run, write for write', $a17_off_in_assign, $a17_pinned_today );

list( $a17_off_when_due, $a17_off_when_due_raw ) = a17_recorded_run(
	true,
	$a17_world,
	static function () {
		$watch = static function () use ( &$watch ) {
			if ( ! empty( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['outputs_at'] ) ) {
				$GLOBALS['settings']['people_shadow'] = false;

				return;
			}

			$GLOBALS['after_write'][ WPCPM_Mentors_Sync::OPT_STATE ] = $watch;
		};

		$GLOBALS['after_write'][ WPCPM_Mentors_Sync::OPT_STATE ] = $watch;
	}
);
ck( 'turned off once the outputs are due, the next slice still writes them, once, and the run ends done with no record phase',
	array( a17_phases( $a17_off_when_due_raw ), a17_outputs( $a17_off_when_due ), a17_outward( $a17_off_when_due ) ),
	array( array( 'schema', 'lookups', 'mentors', 'revoke', 'reports', 'students', 'assign', 'assign+due', 'done+outputs' ), $a17_today_outputs, $a17_today_outward ) );

WPCPM_People_Fill::$script = null;
list( $a17_on_plain )      = a17_recorded_run( true, $a17_world );
list( $a17_on_in_run )     = a17_recorded_run( false, $a17_world, $a17_switch_at( 'students', true ) );
ck( 'turned on before assign ends, a run that started off is the run that started on', $a17_on_in_run, $a17_on_plain );

// The fill answers false (another fill holds its lock): the phase is done at once, no error.
WPCPM_People_Fill::$calls  = array();
WPCPM_People_Fill::$script = static function ( array &$state ) {
	return false;
};
list( , $a17_false_raw )   = a17_recorded_run( true, $a17_world );
WPCPM_People_Fill::$script = null;
ck( 'a tick that answers false ends the phase done, no error written',
	array( count( a17_fill_calls( 'tick' ) ), a17_phases( $a17_false_raw ), get_option( WPCPM_Mentors_Sync::OPT_ERROR, '' ), isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ) ),
	array( 1, array( 'schema', 'lookups', 'mentors', 'revoke', 'reports', 'students', 'assign', 'assign+due', 'record+outputs', 'done+outputs' ), '', false ) );

// A fill that waits: the tick ends, the state is kept at record, the next tick is scheduled for then, no error and no
// notice; a tick while it waits asks the fill once and waits again; once the time is past, the fill goes on.
a17_restore( $a17_world );
$GLOBALS['settings']                  = a17_settings();
$GLOBALS['settings']['people_shadow'] = true;
WPCPM_People_Fill::$calls             = array();
$a17_wait_at                          = time() + 45;
WPCPM_People_Fill::$script            = static function ( array &$state ) use ( $a17_wait_at ) {
	if ( empty( $state['record']['waited'] ) ) {
		$state['record']['waited']     = true;
		$state['record']['wait_until'] = $a17_wait_at;
		return true;
	}
	if ( (int) ( $state['record']['wait_until'] ?? 0 ) > time() ) {
		return true;
	}
	$state['record']['step'] = 'done';
	return true;
};
WPCPM_Mentors_Sync::start();
unset( $GLOBALS['cron'][ WPCPM_Mentors_Sync::CRON_TICK ] ); // As cron does once it runs the tick it held.
WPCPM_Mentors_Sync::run_tick( 60 );
$a17_wait_state = $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ?? array();
ck( 'a waiting fill: the tick ends with the run kept at record, its state stored, the next tick scheduled for the time the fill resumes',
	array( $a17_wait_state['phase'] ?? null, (int) ( $a17_wait_state['record']['wait_until'] ?? 0 ), $GLOBALS['cron'][ WPCPM_Mentors_Sync::CRON_TICK ]['at'] ?? null, count( a17_fill_calls( 'tick' ) ) ),
	array( 'record', $a17_wait_at, $a17_wait_at, 1 ) );
ck( 'with no error written and no notice, and the tick lock let go',
	array( get_option( WPCPM_Mentors_Sync::OPT_ERROR, '' ), array_values( array_filter( (array) ( $a17_wait_state['notices'] ?? array() ), static function ( $n ) { return false !== strpos( (string) $n, 'refused' ); } ) ), isset( $a17_wait_state['retried'] ), isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOCK ] ) ),
	array( '', array(), false, false ) );
unset( $GLOBALS['cron'][ WPCPM_Mentors_Sync::CRON_TICK ] );
WPCPM_Mentors_Sync::run_tick( 60 );
ck( 'a tick while the fill waits asks it once and waits again, scheduled for the same time',
	array( count( a17_fill_calls( 'tick' ) ), $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['phase'] ?? null, $GLOBALS['cron'][ WPCPM_Mentors_Sync::CRON_TICK ]['at'] ?? null ),
	array( 2, 'record', $a17_wait_at ) );
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['record']['wait_until'] = time() - 1;
WPCPM_Mentors_Sync::run_tick( 60 );
ck( 'once the time is past, the fill goes on and the run ends', array( count( a17_fill_calls( 'tick' ) ), isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ), get_option( WPCPM_Mentors_Sync::OPT_ERROR, '' ) ), array( 3, false, '' ) );
WPCPM_People_Fill::$script = null;

// A completed run's fill leaves no staging of the mentors (the stood-in fill clears its group at its end, as the
// real one does through close()); the students' is untouched.
a17_restore( $a17_world );
a17_stage_some();
$GLOBALS['settings']                  = a17_settings();
$GLOBALS['settings']['people_shadow'] = true;
WPCPM_People_Fill::$calls             = array();
WPCPM_People_Fill::$script            = static function ( array &$state ) {
	WPCPM_People_Fill::clear_stage( 'mentors' );
	$state['record']['step'] = 'done';
	return true;
};
a17_run_sync();
WPCPM_People_Fill::$script = null;
ck( 'a completed run: no staging of the mentors remains, the students\' is untouched, and the sync asked only the fill\'s own tick',
	array( a17_staged(), isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ), a17_fill_calls( 'tick' ), count( a17_fill_calls( 'clear_stage' ) ) ),
	array( $a17_students_kept, false, array( array( 'tick', 'mentors', true ) ), 1 ) );

// The sync canceled mid-fill: the mentors' staging is cleared, and the fill's lock let go when the run holds it.
foreach ( array( 'held by the run' => true, 'held by another fill' => false ) as $a17_whose => $a17_ours ) {
	a17_restore( $a17_world );
	WPCPM_People_Fill::$calls = array();
	a17_stage_some();
	$a17_token = (string) WPCPM_Lock::take( WPCPM_People_Fill::LOCK, 120 );
	$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] = array( 'phase' => 'record', 'started' => time(), 'touched' => time(), 'steps' => array(), 'stats' => WPCPM_Mentors_Sync::empty_stats(), 'record' => array( 'step' => 'apply', 'lock' => $a17_ours ? $a17_token : (string) ( (int) $a17_token + 7 ) ) );
	WPCPM_Mentors_Sync::cancel();
	ck( "canceled at record, the fill's lock $a17_whose: the mentors' staging cleared, the students' kept, the lock " . ( $a17_ours ? 'let go' : 'kept' ),
		array( a17_fill_calls( 'clear_stage' ), a17_staged(), (string) get_option( WPCPM_People_Fill::LOCK, '' ) === $a17_token, isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ) ),
		array( array( array( 'clear_stage', 'mentors' ) ), $a17_students_kept, ! $a17_ours, false ) );
	WPCPM_Lock::release( WPCPM_People_Fill::LOCK, $a17_token );
}

// A run stalled at record and started over lets go of its fill: no mentors' staging and no fill's lock of its own.
a17_restore( $a17_world );
$GLOBALS['settings']      = a17_settings();
WPCPM_People_Fill::$calls = array();
a17_stage_some();
$a17_token = (string) WPCPM_Lock::take( WPCPM_People_Fill::LOCK, 120 );
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] = array( 'phase' => 'record', 'started' => time() - 4000, 'touched' => time() - 4000, 'steps' => array(), 'stats' => WPCPM_Mentors_Sync::empty_stats(), 'record' => array( 'step' => 'apply', 'lock' => $a17_token ) );
WPCPM_Mentors_Sync::start( false, false, true );
ck( 'a run stalled at record and started over: the mentors\' staging cleared, the students\' kept, the fill\'s lock let go, the new run at its first phase',
	array( a17_fill_calls( 'clear_stage' ), a17_staged(), get_option( WPCPM_People_Fill::LOCK, '' ), $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['phase'] ?? null, isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['record'] ) ),
	array( array( array( 'clear_stage', 'mentors' ) ), $a17_students_kept, '', 'schema', false ) );
WPCPM_Mentors_Sync::cancel();

// The same through start() with no restart, as Sync now and the scheduled run reach a run stalled at record.
foreach ( array( 'Sync now' => false, 'the scheduled run' => true ) as $a17_who => $a17_by_cron ) {
	a17_restore( $a17_world );
	$GLOBALS['settings']      = a17_settings();
	WPCPM_People_Fill::$calls = array();
	a17_stage_some();
	$a17_token = (string) WPCPM_Lock::take( WPCPM_People_Fill::LOCK, 120 );
	$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] = array( 'phase' => 'record', 'started' => time() - 4000, 'touched' => time() - 4000, 'steps' => array(), 'stats' => WPCPM_Mentors_Sync::empty_stats(), 'record' => array( 'step' => 'apply', 'lock' => $a17_token ) );
	if ( $a17_by_cron ) {
		$GLOBALS['cron_now']              = true;
		$GLOBALS['settings']['auto_sync'] = true;
		WPCPM_Mentors_Sync::cron_daily();
		$GLOBALS['cron_now'] = false;
	} else {
		WPCPM_Mentors_Sync::start();
	}
	ck( "a run stalled at record and started again by $a17_who, with no restart: the mentors' staging cleared, the students' kept, the fill's lock let go, the new run at its first phase",
		array( a17_fill_calls( 'clear_stage' ), a17_staged(), get_option( WPCPM_People_Fill::LOCK, '' ), $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['phase'] ?? null, isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['record'] ) ),
		array( array( array( 'clear_stage', 'mentors' ) ), $a17_students_kept, '', 'schema', false ) );
	WPCPM_Mentors_Sync::cancel();
}

// With the setting off, start() and cancel() ask nothing of the fill: a state without record.
a17_restore( $a17_world );
$GLOBALS['settings']      = a17_settings();
WPCPM_People_Fill::$calls = array();
WPCPM_Mentors_Sync::start();
WPCPM_Mentors_Sync::start( false, false, true );
WPCPM_Mentors_Sync::cancel();
WPCPM_Mentors_Sync::cancel();
ck( 'with the setting off, start(), a start over and cancel() make no call of the fill', WPCPM_People_Fill::$calls, array() );

echo "\n=== people_shadow (People R1, A17a): the progress of the record phase ===\n";

/** The progress of a run held at a phase and step, as the Sync tab reads it. */
function a17_progress_at( $phase, $step, array $record = array() ) {
	$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] = array(
		'phase'   => $phase,
		'steps'   => array( $phase => $step ),
		'started' => time(),
		'touched' => time(),
		'stats'   => WPCPM_Mentors_Sync::empty_stats(),
	);
	if ( array() !== $record ) {
		$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['record'] = $record;
	}

	$progress = WPCPM_Mentors_Sync::progress();

	unset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] );

	return $progress;
}

$GLOBALS['settings'] = a17_settings();
$a17_pct_old         = array();
$a17_pct_now         = array();
$a17_pct_list        = WPCPM_Mentors_Sync::phases();

foreach ( $a17_pct_list as $a17_phase => $a17_config ) {
	for ( $a17_step = 0; $a17_step <= $a17_config['steps'] + 2; $a17_step++ ) {
		// The formula as it stood: the weights before the phase, and the phase's own weight times its share of its
		// steps, at most nine tenths, never past 99.
		$a17_done = 0;

		foreach ( $a17_pct_list as $a17_slug => $a17_c ) {
			if ( $a17_slug === $a17_phase ) {
				break;
			}
			$a17_done += $a17_c['weight'];
		}

		$a17_pct_old[ "$a17_phase:$a17_step" ] = (int) min( 99, round( $a17_done + ( $a17_config['weight'] * min( 0.9, $a17_step / max( 1, (int) $a17_config['steps'] ) ) ) ) );
		$a17_pct_now[ "$a17_phase:$a17_step" ] = a17_progress_at( $a17_phase, $a17_step )['percent'];
	}
}

ck( 'off, the weights add up to 100 and the percent at every step of every phase is the one the formula before people_shadow gave',
	array( array_sum( array_column( $a17_pct_list, 'weight' ) ), $a17_pct_now ),
	array( 100, $a17_pct_old ) );

$GLOBALS['settings']['people_shadow'] = true;
$a17_steps_on                         = (int) ( WPCPM_Mentors_Sync::phases()['record']['steps'] ?? 0 );
$a17_pct_record                       = array();

for ( $a17_step = 0; $a17_step <= $a17_steps_on + 2; $a17_step++ ) {
	$a17_pct_record[ $a17_step ] = a17_progress_at( 'record', $a17_step )['percent'];
}

$a17_grows = $a17_steps_on > 0;

for ( $a17_step = 1; $a17_step <= $a17_steps_on + 2; $a17_step++ ) {
	$a17_grows = $a17_grows && $a17_pct_record[ $a17_step ] >= $a17_pct_record[ $a17_step - 1 ];
}

$a17_high = array_keys( array_filter( $a17_pct_record, static function ( $p ) { return $p >= 99; } ) );

ck( 'on, the percent is out of the weights of the eight phases: at record it starts below 90, never falls, and reaches 99 only in the last tenth of its steps, never 100 while running',
	array( $a17_pct_record[0] < 90, $a17_grows, a17_progress_at( 'assign', 0 )['percent'] < $a17_pct_record[0], array() !== $a17_high && min( $a17_high ) >= 0.9 * $a17_steps_on, max( $a17_pct_record ), a17_progress_at( 'assign', 0 )['percent'] < $a17_pct_old['assign:0'] ),
	array( true, true, true, true, 99, true ) );

foreach (
	array(
		array( array( 'step' => 'read', 'table' => 'mentors', 'page' => 1 ), 'Reading Mentors, page 2' ),
		array( array( 'step' => 'read', 'table' => 'mentors', 'page' => 0 ), 'Reading Mentors, page 1' ),
		array( array( 'step' => 'apply', 'counts' => array( 'written' => 0, 'mentors_written' => 1234 ) ), 'Writing the record: ' . number_format_i18n( 1234 ) . ' written' ),
		array( array( 'step' => 'plan' ), '' ),
	) as $a17_detail
) {
	ck( 'the Sync tab says, at record: ' . var_export( $a17_detail[1], true ), a17_progress_at( 'record', 1, $a17_detail[0] )['detail'] ?? null, $a17_detail[1] );
}

$a17_record_on = a17_progress_at( 'record', 1 );
ck( 'on, a run at record shows its label, step 8 of 8',
	array( $a17_record_on['label'], $a17_record_on['step'], $a17_record_on['step_total'] ),
	array( "Filling the site's record\u{2026}", 8, 8 ) );

// Turned off while a run sits at record: for the one tick that is left, the run shows as the last listed phase,
// finishing, never as step 1 at 0 percent.
unset( $GLOBALS['settings']['people_shadow'] );
$a17_left = a17_progress_at( 'record', 3 );
ck( 'turned off at record, the progress shows the last listed phase finishing: its label, step 7 of 7, 99 percent',
	array( $a17_left['running'], $a17_left['label'], $a17_left['step'], $a17_left['step_total'], $a17_left['step_label'], $a17_left['percent'] ),
	array( true, "Assigning students to mentors\u{2026}", 7, 7, 'Step 7 of 7', 99 ) );
$GLOBALS['settings'] = array();

echo "\n=== The whole-branch review: the staging outlives no cancel, and a record slice holds the tick lock (items 160, 161) ===\n";

/**
 * A run at its record phase, the setting on, its outputs written: the state a tick finds, stored.
 *
 * @param array $record  The fill's progress.
 * @param int   $touched When the run last moved on.
 * @return array The state stored.
 */
function w1b_at_record( array $record = array( 'step' => 'read' ), $touched = null ) {
	a17_restore( $GLOBALS['a17_world'] );
	$GLOBALS['settings']                  = a17_settings();
	$GLOBALS['settings']['people_shadow'] = true;
	$GLOBALS['settings']['auto_sync']     = true;
	WPCPM_People_Fill::$calls = array();
	$touched = null === $touched ? time() : (int) $touched;
	$state   = array( 'phase' => 'record', 'started' => time() - 900, 'touched' => $touched, 'steps' => array( 'record' => 2 ), 'stats' => WPCPM_Mentors_Sync::empty_stats(), 'notices' => array(), 'outputs' => true, 'record' => $record );
	$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] = $state;
	return $state;
}

// Item 160: a cancel lands while a record slice is in flight, and the slice stages its page after it.
w1b_at_record();
WPCPM_People_Fill::$script = static function ( array &$state ) {
	WPCPM_Mentors_Sync::cancel();
	a17_stage_some();
	$state['record']['step'] = 'read';
	return true;
};
WPCPM_Mentors_Sync::run_tick( 60 );
WPCPM_People_Fill::$script = null;
ck( 'a cancel during a record slice: the tick, its lock gone, finds no run and clears the mentors\' staging the slice wrote; the students\' is kept, nothing is stored or scheduled',
	array( a17_staged(), isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ), $GLOBALS['cron'][ WPCPM_Mentors_Sync::CRON_TICK ] ?? null ),
	array( $a17_students_kept, false, null ) );

// A restart lands during the slice: the new run is kept as it was started, and the old slice's staging cleared.
w1b_at_record();
WPCPM_People_Fill::$script = static function ( array &$state ) {
	WPCPM_Mentors_Sync::start( false, false, true );
	a17_stage_some();
	$state['record']['step'] = 'read';
	return true;
};
WPCPM_Mentors_Sync::run_tick( 60 );
WPCPM_People_Fill::$script = null;
ck( 'a restart during a record slice: the new run is kept at its first phase, and the old slice\'s staging is cleared',
	array( a17_staged(), $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['phase'] ?? null, isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['record'] ) ),
	array( $a17_students_kept, 'schema', false ) );

// The lock lost while the run is still at record (another tick of the same run took it): its staging is that tick's.
w1b_at_record();
WPCPM_People_Fill::$script = static function ( array &$state ) {
	a17_stage_some();
	delete_option( WPCPM_Mentors_Sync::OPT_LOCK );
	WPCPM_Lock::take( WPCPM_Mentors_Sync::OPT_LOCK, 120 );
	$state['record']['step'] = 'read';
	return true;
};
WPCPM_Mentors_Sync::run_tick( 60 );
WPCPM_People_Fill::$script = null;
ck( 'a lock lost while the run is still at record: the tick writes nothing and leaves the staging to the tick that holds the run',
	array( a17_staged(), $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['phase'] ?? null, a17_fill_calls( 'clear_stage' ) ),
	array( array( 'wpcpm_people_stage_mentors_0', 'wpcpm_people_stage_mentors_1', 'wpcpm_people_stage_plan_mentors_0', 'wpcpm_people_stage_plan_students_0', 'wpcpm_people_stage_students_0' ), 'record', array() ) );
delete_option( WPCPM_Mentors_Sync::OPT_LOCK );

// Item 161: a slice that outlasts the tick's 120 seconds, the run read as stalled meanwhile.
$w1b_seen = array();
$w1b_old  = w1b_at_record( array( 'step' => 'read' ), time() - 3000 );
WPCPM_People_Fill::$script = static function ( array &$state ) use ( &$w1b_seen ) {
	$stored   = $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ];
	$w1b_seen = array(
		'lock_until' => WPCPM_Lock::until( WPCPM_Mentors_Sync::OPT_LOCK ),
		'touched'    => (int) ( $stored['touched'] ?? 0 ),
	);
	$stored['touched'] = time() - 200;
	$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] = $stored;
	$w1b_seen['stalled'] = WPCPM_Mentors_Sync::progress()['stalled'] ?? null;
	$started             = WPCPM_Mentors_Sync::start();
	$w1b_seen['start']   = $started instanceof WP_Error ? $started->get_error_code() : $started;
	$GLOBALS['cron_now'] = true;
	WPCPM_Mentors_Sync::cron_daily();
	$GLOBALS['cron_now'] = false;
	$w1b_seen['phase']   = $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['phase'] ?? null;
	$state['record']['step']       = 'read';
	$state['record']['wait_until'] = time() + 60;
	return true;
};
WPCPM_Mentors_Sync::run_tick( 60 );
WPCPM_People_Fill::$script = null;
ck( 'before a record slice the tick lock is held for the closing time (the fill\'s and the tick\'s) and the run\'s touched is stored',
	array( $w1b_seen['lock_until'] >= time() + 600 + 120 - 2, $w1b_seen['touched'] >= time() - 2 ),
	array( true, true ) );
ck( 'during the slice the run is not read as stalled: a start that is no restart and the scheduled start are refused, the run left at record',
	array( $w1b_seen['stalled'], $w1b_seen['start'], $w1b_seen['phase'] ),
	array( false, 'wpcpm_sync_running', 'record' ) );
ck( 'and the old run, back from its slice, stores its own state whole and books its next tick',
	array( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['phase'] ?? null, $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['started'] ?? null, $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['steps']['record'] ?? null, isset( $GLOBALS['cron'][ WPCPM_Mentors_Sync::CRON_TICK ] ) ),
	array( 'record', $w1b_old['started'], 3, true ) );

// A run at record whose tick lock ran out and whose fill does not wait: stalled, started over as today, the fill let go.
w1b_at_record( array( 'step' => 'apply', 'lock' => '' ), time() - 3000 );
a17_stage_some();
$w1b_stalled = WPCPM_Mentors_Sync::progress()['stalled'] ?? null;
$GLOBALS['cron_now'] = true;
WPCPM_Mentors_Sync::cron_daily();
$GLOBALS['cron_now'] = false;
ck( 'a run at record, its tick lock run out and its fill not waiting: stalled, and the scheduled start starts it over, the fill let go',
	array( $w1b_stalled, $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['phase'] ?? null, a17_staged(), a17_fill_calls( 'clear_stage' ) ),
	array( true, 'schema', $a17_students_kept, array( array( 'clear_stage', 'mentors' ) ) ) );

// A run at record whose fill waits, no tick lock held: not stalled, not started over.
$w1b_waiting = w1b_at_record( array( 'step' => 'read', 'wait_until' => time() + 200 ), time() - 3000 );
$w1b_stalled = WPCPM_Mentors_Sync::progress()['stalled'] ?? null;
$w1b_start   = WPCPM_Mentors_Sync::start();
$GLOBALS['cron_now'] = true;
WPCPM_Mentors_Sync::cron_daily();
$GLOBALS['cron_now'] = false;
ck( 'a run at record whose fill waits: not stalled; a start that is no restart and the scheduled start are refused, the state untouched',
	array( $w1b_stalled, $w1b_start instanceof WP_Error ? $w1b_start->get_error_code() : $w1b_start, $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] === $w1b_waiting, a17_fill_calls( 'clear_stage' ) ),
	array( false, 'wpcpm_sync_running', true, array() ) );
WPCPM_Mentors_Sync::start( false, false, true );
ck( 'a restart asked for by a person still starts it over, letting go of the fill',
	array( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['phase'] ?? null, a17_fill_calls( 'clear_stage' ) ),
	array( 'schema', array( array( 'clear_stage', 'mentors' ) ) ) );

// The twin of the students' "a stalled run may be started again" (the wave's review): the live tick lock keeps only a
// run at its record phase from reading as stalled. A run at another phase, idle past the timeout, is stalled with its
// tick lock still live, and a start that is no restart starts it again.
w1b_at_record();
$w1b_other_phase = array_merge( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ], array( 'phase' => 'mentors', 'touched' => time() - 200, 'marker' => 'the run going' ) );
unset( $w1b_other_phase['record'] );
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] = $w1b_other_phase;
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOCK ]  = (string) ( time() + 100 );
$w1b_stalled = WPCPM_Mentors_Sync::progress()['stalled'] ?? null;
$w1b_start   = WPCPM_Mentors_Sync::start();
$w1b_fresh   = $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ?? array();
ck( 'a run at another phase than record, idle past the timeout with its tick lock live: stalled, and a start that is no restart starts it again',
	array( $w1b_stalled, $w1b_start instanceof WP_Error ? $w1b_start->get_error_code() : $w1b_start, $w1b_fresh['phase'] ?? null, array_key_exists( 'marker', $w1b_fresh ) ),
	array( true, true, 'schema', false ) );
delete_option( WPCPM_Mentors_Sync::OPT_LOCK );
WPCPM_Mentors_Sync::cancel();
a17_restore( $a17_world );
$GLOBALS['settings'] = array();

echo "\n=== The freeze of the record for the move (People R2) ===\n";

// Loaded here and not before: every check above ran with no freeze class, as the code ran before the freeze existed.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
if ( file_exists( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php' ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
}
ck( 'the freeze is loaded for the checks below', class_exists( 'WPCPM_People_Freeze' ), true );

list( $a17_freeze_loaded ) = a17_recorded_run( null, $a17_world );
ck( 'off and not frozen, with the freeze loaded: a whole run is today\'s run, write for write', $a17_freeze_loaded, $a17_pinned_today );

/** A new request: what the freeze's class keeps for the rest of one request (a freeze it saw afresh) is gone. */
function freeze_new_request() {
	if ( class_exists( 'WPCPM_People_Freeze', false ) && property_exists( 'WPCPM_People_Freeze', 'seen_fresh' ) ) {
		Closure::bind( static function () { self::$seen_fresh = null; }, null, 'WPCPM_People_Freeze' )();
	}
}

/**
 * Run one entry of the mentors sync with the recording on, from the recorded run's world, the record frozen since
 * Monday 28 December 2026, 00:05 UTC unless `$frozen` is false.
 *
 * @param callable $what   The entry.
 * @param array    $state  The run's state to start from; none when empty.
 * @param bool     $frozen Whether the freeze's option is there.
 * @return array{0: mixed, 1: string[]} What the entry answered, and each recorded entry as its op and first word.
 */
function m_freeze_rec( callable $what, array $state = array(), $frozen = true ) {
	freeze_new_request();
	a17_restore( $GLOBALS['a17_world'] );
	unset( $GLOBALS['on_connected'], $GLOBALS['after_write'], $GLOBALS['base_fail'] );

	$GLOBALS['settings']                              = array_merge( a17_settings(), array( 'auto_sync' => true ) );
	$GLOBALS['cron'][ WPCPM_Mentors_Sync::CRON_DAILY ] = array( 'at' => 1798420000, 'every' => 'daily' );
	$GLOBALS['take']                                  = true;
	$GLOBALS['steal']                                 = false;
	$GLOBALS['cron_now']                              = false;

	if ( $frozen ) {
		$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
	}

	if ( array() !== $state ) {
		$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] = $state;
		$GLOBALS['cron'][ WPCPM_Mentors_Sync::CRON_TICK ] = array( 'at' => time() + 10, 'every' => '' );
	}

	$GLOBALS['rec_lock_seen'] = count( $GLOBALS['wpdb']->statements );
	$GLOBALS['rec_odd_seen']  = count( $GLOBALS['wpdb']->unmodeled );
	$GLOBALS['rec']           = array();
	$GLOBALS['run_crash']     = '';

	try {
		$answer = $what();
	} catch ( RuntimeException $died ) {
		$answer               = null;
		$GLOBALS['run_crash'] = $died->getMessage();
	}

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

/** The recorded lines that write what a run leaves for others to read: its report and its last-run time. */
function m_freeze_outputs( array $lines ) {
	return array_values( array_filter( $lines, static function ( $l ) { return 1 === preg_match( '/^update_option (wpcpm_mentors_report|wpcpm_mentors_last_sync)/', $l ); } ) );
}

$GLOBALS['a17_world'] = $a17_world;
// The shared stand-in's wp_date() moves every time by the site's offset whatever zone it is given; the freeze's line
// is written in UTC by a zone given, which the real wp_date() honors, so the offset is put at nothing here.
$m_site_offset          = $GLOBALS['site_offset'];
$GLOBALS['site_offset'] = 0;
$m_frozen_line        = "The record is frozen for the move since Monday 28 December, 00:05\u{00A0}UTC, so this sync does not run.";
$m_ended_run          = array(
	'delete_option ' . WPCPM_Mentors_Sync::OPT_STATE,
	'delete_option ' . WPCPM_Mentors_Sync::OPT_ERROR,
	'delete_option ' . WPCPM_Mentors_Sync::OPT_LOCK,
	'wp_clear_scheduled_hook ' . WPCPM_Mentors_Sync::CRON_TICK,
);
$m_going_state        = array( 'phase' => 'mentors', 'offset' => null, 'started' => time(), 'touched' => time(), 'steps' => array(), 'mentors' => array(), 'stats' => WPCPM_Mentors_Sync::empty_stats(), 'notices' => array(), 'by_hand' => true );
$m_stopped_state      = array_merge( $m_going_state, array( 'phase' => 'revoke', 'guard' => array( 'read' => 0, 'linked' => 140 ) ) );

foreach ( array( 'start()' => array( false, false, false ), 'start() for the command line, accepted, as a restart' => array( true, true, true ) ) as $m_label => $m_args ) {
	list( $m_answer, $m_lines ) = m_freeze_rec( static function () use ( $m_args ) { return WPCPM_Mentors_Sync::start( ...$m_args ); } );
	ck( "frozen, {$m_label} answers wpcpm_people_frozen with the Sync tab's line, and the recording holds nothing: no request, no option, no cron, no lock",
		array( $m_answer instanceof WP_Error ? array( $m_answer->get_error_code(), $m_answer->get_error_message() ) : $m_answer, $m_lines, isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ) ),
		array( array( 'wpcpm_people_frozen', $m_frozen_line ), array(), false ) );
}

list( , $m_lines ) = m_freeze_rec( static function () { WPCPM_Mentors_Sync::run_tick( 60 ); } );
ck( 'frozen with no run, run_tick() records nothing', $m_lines, array() );
list( , $m_lines ) = m_freeze_rec( static function () { WPCPM_Mentors_Sync::cron_daily(); } );
ck( 'frozen with no run, cron_daily() records nothing and leaves the daily event where it was', array( $m_lines, wp_next_scheduled( WPCPM_Mentors_Sync::CRON_DAILY ) ), array( array(), 1798420000 ) );

list( $m_answer, $m_lines ) = m_freeze_rec( static function () { return WPCPM_Mentors_Sync::accept(); }, $m_stopped_state );
ck( 'frozen, Run anyway on a stopped run answers false, writes nothing, and the run keeps its guard', array( $m_answer, $m_lines, $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ?? null ), array( false, array(), $m_stopped_state ) );
list( , $m_lines ) = m_freeze_rec( static function () { WPCPM_Mentors_Sync::run_tick( 60 ); WPCPM_Mentors_Sync::cron_daily(); }, $m_stopped_state );
ck( 'frozen, a stopped run is left as it is by a tick and by the daily start: nothing recorded, its guard kept', array( $m_lines, $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ?? null ), array( array(), $m_stopped_state ) );
list( $m_answer ) = m_freeze_rec( static function () { return WPCPM_Mentors_Sync::accept(); }, $m_stopped_state, false );
ck( 'not frozen, Run anyway on a stopped run goes on as before', array( $m_answer, empty( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['guard'] ) ), array( true, true ) );

foreach ( array( 'a tick' => static function () { WPCPM_Mentors_Sync::run_tick( 60 ); }, 'the daily start' => static function () { WPCPM_Mentors_Sync::cron_daily(); } ) as $m_label => $m_entry ) {
	list( , $m_lines ) = m_freeze_rec( $m_entry, $m_going_state );
	ck( "frozen, a run going when {$m_label} comes ends itself as a cancel ends it: its state, error, lock and tick gone, nothing read, nothing else written",
		array( $m_lines, isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ), wp_next_scheduled( WPCPM_Mentors_Sync::CRON_TICK ), WPCPM_Mentors_Sync::is_running() ),
		array( $m_ended_run, false, false, false ) );
}

// The freeze written in the moment between start()'s own check and its write of the state: the start goes on, and
// the tick it booked meets the freeze, ends the run and writes nothing.
list( $m_answer, $m_lines ) = m_freeze_rec(
	static function () {
		$GLOBALS['on_connected'] = static function () {
			$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
		};
		$started = WPCPM_Mentors_Sync::start();
		WPCPM_Mentors_Sync::run_tick( 60 );
		return $started;
	},
	array(),
	false
);
ck( 'the freeze written between start()\'s check and its state: the start was taken, its tick read nothing, wrote no output and left no run',
	array( $m_answer, array_values( array_filter( $m_lines, static function ( $l ) { return 0 === strpos( $l, 'airtable_' ); } ) ), m_freeze_outputs( $m_lines ), isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ), wp_next_scheduled( WPCPM_Mentors_Sync::CRON_TICK ), WPCPM_Mentors_Sync::is_running(), array_slice( $m_lines, -4 ) ),
	array( true, array(), array(), false, false, false, $m_ended_run ) );

// The freeze written while a run is at its assign step: the run is past every check at the top of an entry, and meets
// the freeze again before it writes its outputs, with people_shadow off (at its end) and on (at the end of assign):
// it ends itself and writes none of them.
foreach ( array( 'off' => false, 'on' => true ) as $m_label => $m_shadow ) {
	list( , $m_lines ) = m_freeze_rec(
		static function () use ( $m_shadow ) {
			$GLOBALS['settings']['people_shadow'] = $m_shadow;
			$watch                                = static function () use ( &$watch ) {
				if ( 'assign' === ( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['phase'] ?? '' ) ) {
					$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
					return;
				}
				$GLOBALS['after_write'][ WPCPM_Mentors_Sync::OPT_STATE ] = $watch;
			};
			$GLOBALS['after_write'][ WPCPM_Mentors_Sync::OPT_STATE ] = $watch;
			a17_run_sync();
		},
		array(),
		false
	);
	ck( "people_shadow {$m_label}: the freeze written at the assign step: no output written, and no run left",
		array( m_freeze_outputs( $m_lines ), isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ), wp_next_scheduled( WPCPM_Mentors_Sync::CRON_TICK ), WPCPM_Mentors_Sync::is_running(), $GLOBALS['run_crash'], isset( $GLOBALS['opts']['wpcpm_people_freeze'] ) ),
		array( array(), false, false, false, '', true ) );
}

// The same, in a request that keeps copies of the options, as a cron request running several events does: it read
// "not frozen" before the freeze another request wrote straight into the table. The tick and the daily start read the
// freeze's row, so they meet it and end the run as they do under a freeze begun before the request; and a run in the
// middle of its steps meets it before its outputs.
$m_behind_back = static function ( callable $entry ) {
	return static function () use ( $entry ) {
		$GLOBALS['request_copies'] = true;
		$GLOBALS['copies']         = array();
		WPCPM_People_Freeze::holds();
		$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
		try {
			$entry();
		} finally {
			$GLOBALS['request_copies'] = false;
			$GLOBALS['copies']         = array();
		}
	};
};
foreach ( array( 'a tick' => static function () { WPCPM_Mentors_Sync::run_tick( 60 ); }, 'the daily start' => static function () { WPCPM_Mentors_Sync::cron_daily(); } ) as $m_label => $m_entry ) {
	list( , $m_lines ) = m_freeze_rec( $m_behind_back( $m_entry ), $m_going_state, false );
	ck( "the freeze begun behind the back of a request that read \"not frozen\": a run going when {$m_label} comes ends itself as under a freeze begun before",
		array( $m_lines, isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ), wp_next_scheduled( WPCPM_Mentors_Sync::CRON_TICK ), WPCPM_Mentors_Sync::is_running() ),
		array( $m_ended_run, false, false, false ) );
}
// A tick that met the freeze through its fresh read, in a request that had read "not frozen": the start that follows in
// the same request (what the command line runs and prints) refuses with the Sync tab's line, the freeze's own.
list( $m_answer, $m_lines ) = m_freeze_rec(
	static function () {
		$GLOBALS['request_copies'] = true;
		$GLOBALS['copies']         = array();
		WPCPM_People_Freeze::holds();
		$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
		try {
			WPCPM_Mentors_Sync::run_tick( 60 );
			return WPCPM_Mentors_Sync::start();
		} finally {
			$GLOBALS['request_copies'] = false;
			$GLOBALS['copies']         = array();
		}
	},
	$m_going_state,
	false
);
ck( 'after a tick met the freeze through its fresh read, the start in the same request answers the freeze\'s own line and starts nothing',
	array( $m_answer instanceof WP_Error ? array( $m_answer->get_error_code(), $m_answer->get_error_message() ) : $m_answer, $m_lines, isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ) ),
	array( array( 'wpcpm_people_frozen', $m_frozen_line ), $m_ended_run, false ) );
list( , $m_lines ) = m_freeze_rec(
	static function () {
		$GLOBALS['request_copies'] = true;
		$GLOBALS['copies']         = array();
		WPCPM_People_Freeze::holds();
		$watch = static function () use ( &$watch ) {
			if ( 'assign' === ( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ]['phase'] ?? '' ) ) {
				$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
				return;
			}
			$GLOBALS['after_write'][ WPCPM_Mentors_Sync::OPT_STATE ] = $watch;
		};
		$GLOBALS['after_write'][ WPCPM_Mentors_Sync::OPT_STATE ] = $watch;
		try {
			a17_run_sync();
		} finally {
			$GLOBALS['request_copies'] = false;
			$GLOBALS['copies']         = array();
		}
	},
	array(),
	false
);
ck( 'the freeze written behind the back of a request at the assign step: no output written, and no run left',
	array( m_freeze_outputs( $m_lines ), isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] ), WPCPM_Mentors_Sync::is_running(), $GLOBALS['run_crash'] ),
	array( array(), false, false, '' ) );

unset( $GLOBALS['after_write'], $GLOBALS['on_connected'] );
freeze_new_request();
$GLOBALS['site_offset'] = $m_site_offset;
a17_restore( $a17_world );
$GLOBALS['settings'] = array();

echo "\n=== The way back: a mentor kept by the stamp ===\n";

/**
 * Three mentors read Active (1001 to 1003), and two linked to records this read does not hold: 1071, stamped by the
 * way back (`wpcpm_people_kept`), and 1075, not stamped. The revoke step run alone, as the tick runs it.
 */
function way_back_mentors() {
	fresh();
	$GLOBALS['settings'] = array( 'on_inactive' => 'revoke' );
	$ids                 = array( 1001 => 1, 1002 => 2, 1003 => 3, 1071 => 71, 1075 => 75 );
	foreach ( $ids as $uid => $n ) {
		$GLOBALS['users'][ $uid ] = new WP_User( $uid, 'Mentor ' . ( 71 === $n ? 'Seventyone' : ( 75 === $n ? 'Seventyfive' : 'Number' ) ), 'm' . $n . '@example.org', array( 'wpcpm_mentor' ) );
		$GLOBALS['umeta'][ $uid ] = array(
			WPCPM_Mentors_Sync::META_RECORD_ID => record( $n ),
			WPCPM_Mentors_Sync::META_ACTIVE    => 1,
			WPCPM_Mentors_Sync::META_MENTEES   => array( array( 'record_id' => 'recKNOWN' . sprintf( '%04d', $n ) ) ),
		);
	}
	$GLOBALS['umeta'][1071]['wpcpm_people_kept'] = 1798420500;
	$state          = assign_state( 3, known( 3 ), true );
	$state['phase'] = 'revoke';
	return $state;
}

if ( ! class_exists( 'WPCPM_People_Switch', false ) ) {
	$m_state = way_back_mentors();
	revoke( $m_state );
	ck( 'with the switch\'s class not loaded no account is kept: the stamped mentor loses the role and the list as any other, and no notice',
		array( $GLOBALS['users'][1071]->roles, get_user_meta( 1071, WPCPM_Mentors_Sync::META_MENTEES, true ), $m_state['notices'], $m_state['stats']['revoked'] ),
		array( array( 'subscriber' ), '', array(), 2 ) );
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-switch.php';
}

$m_state  = way_back_mentors();
$m_passed = revoke( $m_state );
ck( 'stamped and not in the read set: the Mentor role, the active flag and the list of students stay',
	array( $m_passed, $GLOBALS['users'][1071]->roles, (int) get_user_meta( 1071, WPCPM_Mentors_Sync::META_ACTIVE, true ), get_user_meta( 1071, WPCPM_Mentors_Sync::META_MENTEES, true ) ),
	array( true, array( 'wpcpm_mentor' ), 1, array( array( 'record_id' => 'recKNOWN0071' ) ) ) );
ck( 'one notice names it by its login, and no count is added to the report',
	array( $m_state['notices'], $m_state['stats']['revoked'] ),
	array( array( '"mentorseventyone" kept: changed on the site after the move.' ), 1 ) );
ck( 'not stamped and not in the read set: the role and the list go as today',
	array( $GLOBALS['users'][1075]->roles, (int) get_user_meta( 1075, WPCPM_Mentors_Sync::META_ACTIVE, true ), get_user_meta( 1075, WPCPM_Mentors_Sync::META_MENTEES, true ) ),
	array( array( 'subscriber' ), 0, '' ) );
$GLOBALS['settings'] = array();

echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
exit( $fails ? 1 : 0 );
