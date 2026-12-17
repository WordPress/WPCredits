<?php
/**
 * Both syncs once the site keeps the students' and mentors' record (People R2): neither reads Airtable at any entry.
 *
 * What this pins, and why:
 *
 * - **`start()` refuses before it reads or writes.** In site mode each sync's `start()` answers `wpcpm_sync_site_mode`
 *   with the Sync tab's line, "The site keeps the students' and mentors' record since %s, so this sync reads nothing.",
 *   the time the switch's seventh step stamped in UTC, or "the switch" with no stamp; and the recording holds nothing:
 *   no request, no option written, no cron booked, no lock statement. Site mode is asked before the freeze, so a site
 *   both frozen and switched says the site mode's line.
 * - **The schedules stay.** The tick, the students sync's recurring start and the mentors sync's daily start return
 *   at once: no request, no write, and the next time of each recurring event the same before and after. A run left
 *   stopped by its count check is left as it is, its guard kept, and Run anyway (`accept()`) answers false and writes
 *   nothing. A run going when site mode is met ends itself as a cancel ends it, as it does under the freeze.
 * - **No record phase.** With `people_shadow` on, `phases()` lists `record` only while the setting is off.
 *
 * The two syncs are the real classes; the small WordPress around them is the shared stand-in
 * (bin/stubs/mentor-applications.php) with its writers recorded, as bin/test-mentors-sync.php loads it, and the
 * settings and Airtable stood in, each request recorded. The reader (`WPCPM_People`), the switch's stamp
 * (`WPCPM_People_Switch`), the UTC form (`WPCPM_People_Move_Card::utc()`) and the freeze are the real classes.
 *
 * Run from the plugin root:  php bin/test-sync-site-mode.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

/**
 * Record one thing an entry did, while a check records (`$GLOBALS['rec']` an array).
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

/** The statements sent to `$wpdb` since the recording last looked, each as an entry of its own. */
function rec_lock_statements() {
	$sent = isset( $GLOBALS['wpdb']->statements ) ? $GLOBALS['wpdb']->statements : array();
	$seen = isset( $GLOBALS['rec_lock_seen'] ) ? (int) $GLOBALS['rec_lock_seen'] : 0;

	foreach ( array_slice( $sent, $seen ) as $sql ) {
		$GLOBALS['rec'][] = array( 'lock_sql', $sql );
	}

	$GLOBALS['rec_lock_seen'] = count( $sent );
}

// The shared stand-in, its writers renamed so a recording one stands in front of each (as bin/test-mentors-sync.php).
$wpcpm_stub_writers = array( 'update_option', 'add_option', 'delete_option', 'update_user_meta', 'delete_user_meta', 'wp_schedule_event', 'wp_clear_scheduled_hook', 'do_action', 'set_transient', 'delete_transient' );
$wpcpm_stub_text    = (string) file_get_contents( __DIR__ . '/stubs/mentor-applications.php' );
$wpcpm_stub_text    = str_replace( '__DIR__', var_export( __DIR__ . '/stubs', true ), preg_replace( '/\A<\?php/', '', $wpcpm_stub_text ) );
foreach ( $wpcpm_stub_writers as $wpcpm_writer ) {
	$wpcpm_stub_text = str_replace( 'function ' . $wpcpm_writer . '(', 'function wpcpm_stub_' . $wpcpm_writer . '(', $wpcpm_stub_text );
}
eval( $wpcpm_stub_text ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- The shared stand-in, its writers renamed for the recording.
unset( $wpcpm_stub_text, $wpcpm_writer );

function update_option( $key, $value, $autoload = null ) {
	rec( 'update_option', $key );
	return wpcpm_stub_update_option( $key, $value, $autoload );
}
function add_option( $key, $value, $deprecated = '', $autoload = null ) {
	rec( 'add_option', $key );
	return wpcpm_stub_add_option( $key, $value, $deprecated, $autoload );
}
function delete_option( $key ) {
	rec( 'delete_option', $key );
	return wpcpm_stub_delete_option( $key );
}
function update_user_meta( $id, $key, $value ) {
	rec( 'update_user_meta', $key );
	return wpcpm_stub_update_user_meta( $id, $key, $value );
}
function delete_user_meta( $id, $key, $value = '' ) {
	rec( 'delete_user_meta', $key );
	return wpcpm_stub_delete_user_meta( $id, $key, $value );
}
function wp_schedule_event( $time, $recurrence, $hook, $args = array() ) {
	rec( 'wp_schedule_event', $hook );
	return wpcpm_stub_wp_schedule_event( $time, $recurrence, $hook, $args );
}
function wp_clear_scheduled_hook( $hook ) {
	rec( 'wp_clear_scheduled_hook', $hook );
	return wpcpm_stub_wp_clear_scheduled_hook( $hook );
}
function do_action( $hook, ...$args ) {
	rec( 'do_action', $hook );
	return wpcpm_stub_do_action( $hook, ...$args );
}
function set_transient( $key, $value, $expiration = 0 ) {
	rec( 'set_transient', $key );
	return wpcpm_stub_set_transient( $key, $value, $expiration );
}
function delete_transient( $key ) {
	rec( 'delete_transient', $key );
	return wpcpm_stub_delete_transient( $key );
}
function wp_schedule_single_event( $time, $hook, $args = array() ) {
	rec( 'wp_schedule_single_event', $hook );
	$GLOBALS['cron'][ $hook ] = array( 'at' => (int) $time, 'every' => '' );
	return true;
}
function wp_get_scheduled_event( $hook ) {
	return false;
}
function wp_doing_cron() {
	return false;
}

$GLOBALS['settings'] = array();

/** The settings, as far as the syncs and the reader ask them: `$GLOBALS['settings']` over a connected site's. */
class WPCPM_Settings {
	public static function is_connected() {
		rec( 'is_connected' );
		return true;
	}
	public static function get() {
		return array_merge(
			array(
				'mentors_table'    => 'Mentors',
				'reports_table'    => 'Reports',
				'students_table'   => 'Students',
				'mentor_status'    => 'Active',
				'student_statuses' => array( 'In Sensei' ),
				'past_statuses'    => array( 'Graduate' ),
				'auto_sync'        => true,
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
 * Airtable: the client's making and every call recorded. A call ends the entry there (no run of a sync is modeled
 * here, and none should reach Airtable), so the recording shows the first request and stops.
 */
class WPCPM_Airtable {
	public function __construct() {
		rec( 'airtable_client' );
	}
	public function __call( $name, $args ) {
		rec( 'airtable_' . $name );
		throw new RuntimeException( 'Airtable was asked: ' . $name );
	}
	public static function is_record_id( $value ) {
		return is_scalar( $value ) && 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) );
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sync-guard.php';
require_once __DIR__ . '/stubs/options-lock-wpdb.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-switch.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
// What a run's outputs write through, for the check that none is written: the roster index and its reconciliation.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-test-institutions.php';

// The shared stand-in moves every time by the site's offset whatever zone it is given; the sentences write a time in
// UTC by a zone given, which the real wp_date() honors, so the offset is put at nothing here.
$GLOBALS['site_offset'] = 0;

$fails = 0;
$total = 0;

/**
 * One check.
 *
 * @param string $label What is checked.
 * @param mixed  $got   What came.
 * @param mixed  $want  What should.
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

// Monday 28 December 2026: the switch's seventh step at 02:05 UTC, the freeze since 00:05 UTC.
const SWITCHED_AT = 1798423500;
const FROZEN      = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );

/**
 * A site switched to its own record: the setting on, the seventh step stamped unless `$stamped` is false, both
 * recurring events on the clock, frozen when `$frozen`, and a run's state when one is given.
 *
 * @param bool  $stamped Whether the seventh step is stamped.
 * @param bool  $frozen  Whether the freeze's option is there.
 * @param array $states  Sync class => the run's state.
 * @param bool  $on      Whether the setting is on.
 */
function site( $stamped = true, $frozen = false, array $states = array(), $on = true ) {
	$GLOBALS['opts']     = array();
	$GLOBALS['cron']     = array(
		WPCPM_Students_Sync::CRON_AUTO => array( 'at' => 1798430000, 'every' => 'wpcpm_every_three_hours' ),
		WPCPM_Mentors_Sync::CRON_DAILY => array( 'at' => 1798440000, 'every' => 'daily' ),
	);
	$GLOBALS['settings'] = array( 'people_on_site' => $on, 'people_shadow' => true );

	if ( $stamped ) {
		$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = array( 7 => array( 'at' => SWITCHED_AT, 'by' => 3, 'facts' => array() ) );
	}

	if ( $frozen ) {
		$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = FROZEN;
	}

	foreach ( $states as $class => $state ) {
		$GLOBALS['opts'][ $class::OPT_STATE ] = $state;
		$GLOBALS['cron'][ $class::CRON_TICK ] = array( 'at' => time() + 10, 'every' => '' );
	}
}

/**
 * Run one entry with the recording on.
 *
 * @param callable $what The entry.
 * @return array{0: mixed, 1: string[]} What it answered, and each recorded entry as its op and first word.
 */
function recorded( callable $what ) {
	$GLOBALS['rec_lock_seen'] = count( $GLOBALS['wpdb']->statements );
	$GLOBALS['rec']           = array();

	try {
		$answer = $what();
	} catch ( RuntimeException $asked ) {
		$answer = $asked->getMessage();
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

/**
 * An answer as its code and message, or as it is.
 *
 * @param mixed $answer What an entry answered.
 * @return mixed
 */
function said( $answer ) {
	return $answer instanceof WP_Error ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer;
}

$tab_line    = "The site keeps the students' and mentors' record since Monday 28 December, 02:05\u{00A0}UTC, so this sync reads nothing.";
$switch_line = "The site keeps the students' and mentors' record since the switch, so this sync reads nothing.";
$syncs       = array(
	'students' => 'WPCPM_Students_Sync',
	'mentors'  => 'WPCPM_Mentors_Sync',
);

echo "\n=== start() in site mode ===\n";

foreach ( $syncs as $who => $class ) {
	foreach ( array( 'start()' => array( false, false, false ), 'start() for the command line, accepted, as a restart' => array( true, true, true ) ) as $label => $args ) {
		site();
		list( $answer, $lines ) = recorded( static function () use ( $class, $args ) { return $class::start( ...$args ); } );
		ck( "the {$who} sync's {$label} answers wpcpm_sync_site_mode with the Sync tab's line, and the recording holds nothing: no request, no option, no cron, no lock",
			array( said( $answer ), $lines, isset( $GLOBALS['opts'][ $class::OPT_STATE ] ) ),
			array( array( 'wpcpm_sync_site_mode', $tab_line ), array(), false ) );
	}

	site( true, true );
	list( $answer, $lines ) = recorded( static function () use ( $class ) { return $class::start(); } );
	ck( "the {$who} sync frozen and in site mode at once: start() answers the site mode's code and line, not the freeze's",
		array( said( $answer ), $lines ),
		array( array( 'wpcpm_sync_site_mode', $tab_line ), array() ) );

	site( false );
	list( $answer ) = recorded( static function () use ( $class ) { return $class::start(); } );
	ck( "the {$who} sync in site mode with no seventh step stamped: the line says the switch in place of a time", said( $answer ), array( 'wpcpm_sync_site_mode', $switch_line ) );
}

echo "\n=== The tick and the schedules in site mode ===\n";

$cron_of = array(
	'students' => array( WPCPM_Students_Sync::CRON_AUTO, 'cron_auto' ),
	'mentors'  => array( WPCPM_Mentors_Sync::CRON_DAILY, 'cron_daily' ),
);

foreach ( $syncs as $who => $class ) {
	list( $hook, $entry ) = $cron_of[ $who ];

	site();
	$before = array( wp_next_scheduled( WPCPM_Students_Sync::CRON_AUTO ), wp_next_scheduled( WPCPM_Mentors_Sync::CRON_DAILY ) );
	list( , $tick_lines ) = recorded( static function () use ( $class ) { $class::run_tick( 60 ); } );
	list( , $cron_lines ) = recorded( static function () use ( $class, $entry ) { $class::$entry(); } );
	ck( "the {$who} sync in site mode: run_tick() and {$entry}() make no request and write nothing, and both recurring events keep their times",
		array( $tick_lines, $cron_lines, array( wp_next_scheduled( WPCPM_Students_Sync::CRON_AUTO ), wp_next_scheduled( WPCPM_Mentors_Sync::CRON_DAILY ) ) ),
		array( array(), array(), $before ) );
}

$going = array(
	'WPCPM_Students_Sync' => array( 'phase' => 'reports', 'offset' => null, 'cursor' => 0, 'started' => time(), 'touched' => time(), 'steps' => array(), 'students' => array(), 'stats' => WPCPM_Students_Sync::empty_stats(), 'notices' => array() ),
	'WPCPM_Mentors_Sync'  => array( 'phase' => 'mentors', 'offset' => null, 'started' => time(), 'touched' => time(), 'steps' => array(), 'mentors' => array(), 'stats' => WPCPM_Mentors_Sync::empty_stats(), 'notices' => array(), 'by_hand' => true ),
);
$stopped_phase = array(
	'WPCPM_Students_Sync' => 'provision',
	'WPCPM_Mentors_Sync'  => 'revoke',
);

foreach ( $syncs as $who => $class ) {
	list( , $entry ) = $cron_of[ $who ];
	$stopped         = array_merge( $going[ $class ], array( 'phase' => $stopped_phase[ $class ], 'guard' => array( 'read' => 0, 'linked' => 140 ) ) );

	site( true, false, array( $class => $stopped ) );
	list( $answer, $lines ) = recorded( static function () use ( $class ) { return $class::accept(); } );
	ck( "the {$who} sync in site mode: Run anyway on a stopped run answers false, writes nothing, and the run keeps its guard",
		array( $answer, $lines, $GLOBALS['opts'][ $class::OPT_STATE ] ?? null ),
		array( false, array(), $stopped ) );

	site( true, false, array( $class => $stopped ) );
	list( , $lines ) = recorded( static function () use ( $class, $entry ) { $class::run_tick( 60 ); $class::$entry(); } );
	ck( "the {$who} sync in site mode: a stopped run is left as it is by a tick and by the schedule, its guard kept",
		array( $lines, $GLOBALS['opts'][ $class::OPT_STATE ] ?? null ),
		array( array(), $stopped ) );

	site( true, false, array( $class => $going[ $class ] ) );
	list( , $lines ) = recorded( static function () use ( $class ) { $class::run_tick( 60 ); } );
	ck( "the {$who} sync in site mode: a run going when a tick comes ends itself as a cancel ends it, and reads nothing",
		array( $lines, isset( $GLOBALS['opts'][ $class::OPT_STATE ] ), wp_next_scheduled( $class::CRON_TICK ), $class::is_running() ),
		array( array( 'delete_option ' . $class::OPT_STATE, 'delete_option ' . $class::OPT_ERROR, 'delete_option ' . $class::OPT_LOCK, 'wp_clear_scheduled_hook ' . $class::CRON_TICK ), false, false, false ) );
}

echo "\n=== The outputs in site mode ===\n";

// The setting turned on after a run's start() passed its own test: the run, reaching its outputs (the closing write of
// each sync, reached here directly, with the phases between them not modeled), writes no report, no last-run time and
// no roster, and ends itself, so no run is left.
foreach ( $syncs as $who => $class ) {
	site( true, false, array(), false );
	$began = $class::start();
	$GLOBALS['settings']['people_on_site'] = true;
	$state = get_option( $class::OPT_STATE );
	$gate  = new ReflectionMethod( $class, 'write_outputs' );
	if ( PHP_VERSION_ID < 80100 ) {
		$gate->setAccessible( true );
	}
	list( $answer, $lines ) = recorded( static function () use ( $gate, &$state ) { return $gate->invokeArgs( null, array( &$state ) ); } );
	$outputs = array_values( array_filter( $lines, static function ( $line ) { return 1 === preg_match( '/^update_option (wpcpm_(students|mentors)_(report|last_sync|pending_from)|wpcpm_roster_)/', $line ); } ) );
	ck( "the {$who} sync: the setting turned on between start() and the outputs: none written, and the run ended with nothing left",
		array( $began, $answer, $outputs, isset( $GLOBALS['opts'][ $class::OPT_STATE ] ), wp_next_scheduled( $class::CRON_TICK ), $class::is_running() ),
		array( true, false, array(), false, false, false ) );
}

echo "\n=== The phases in site mode ===\n";

site( true, false, array(), false );
$off_phases = array( array_keys( WPCPM_Students_Sync::phases() ), array_keys( WPCPM_Mentors_Sync::phases() ) );
site();
$on_phases = array( array_keys( WPCPM_Students_Sync::phases() ), array_keys( WPCPM_Mentors_Sync::phases() ) );
ck( 'with people_shadow on and the setting off, both syncs list their record phase', array( in_array( 'record', $off_phases[0], true ), in_array( 'record', $off_phases[1], true ) ), array( true, true ) );
ck( 'with people_shadow on and the setting on, the students sync lists its four phases and the mentors sync its own, with no record phase',
	$on_phases,
	array( array( 'reports', 'mentors', 'tutors', 'provision' ), array_values( array_diff( $off_phases[1], array( 'record' ) ) ) ) );

echo "\n=== Publishing a track and the Student Duplicate Finder: site mode is asked first ===\n";

/**
 * The body of one method in a source file, its comments taken out, from its opening brace to the brace that closes it.
 *
 * @param string $file   The file, from the plugin's root.
 * @param string $method The method's name.
 * @return string '' when the file holds no such method.
 */
function method_body( $file, $method ) {
	$code = '';

	foreach ( token_get_all( (string) file_get_contents( WPCPM_PLUGIN_DIR . $file ) ) as $token ) {
		if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
			// Below PHP 8.0 a line comment's token holds its line's end: keep it, so no two lines join.
			$code .= "\n" === substr( $token[1], -1 ) ? "\n" : '';
			continue;
		}

		$code .= is_array( $token ) ? $token[1] : $token;
	}

	if ( ! preg_match( '/function\s+' . preg_quote( $method, '/' ) . '\s*\(/', $code, $found, PREG_OFFSET_CAPTURE ) ) {
		return '';
	}

	$open  = strpos( $code, '{', $found[0][1] );
	$depth = 0;

	for ( $at = $open, $end = strlen( $code ); $at < $end; $at++ ) {
		if ( '{' === $code[ $at ] ) {
			++$depth;
		} elseif ( '}' === $code[ $at ] && 0 === --$depth ) {
			return substr( $code, $open, $at - $open + 1 );
		}
	}

	return '';
}

$airtable_tokens = array( 'WPCPM_Airtable', 'fetch_schema(', 'create_field(', 'update_option(' );
$entries         = array(
	'WPCPM_Track_Publish::preflight()'  => array( 'includes/tracks/class-wpcpm-track-publish.php', 'preflight', 'self::site_mode()', $airtable_tokens ),
	'WPCPM_Track_Publish::run()'        => array( 'includes/tracks/class-wpcpm-track-publish.php', 'run', 'self::site_mode()', $airtable_tokens ),
	'WPCPM_Track_Publish::verify()'     => array( 'includes/tracks/class-wpcpm-track-publish.php', 'verify', 'self::site_mode()', $airtable_tokens ),
	'WPCPM_Duplicates_Scan::start()'    => array( 'includes/tools/class-wpcpm-duplicates-scan.php', 'start', 'self::site_mode()', $airtable_tokens ),
	'WPCPM_Duplicates_Scan::cron_scan()' => array( 'includes/tools/class-wpcpm-duplicates-scan.php', 'cron_scan', 'self::site_mode()', array( 'self::is_running(', 'self::start(' ) ),
	'WPCPM_Duplicate_Vault::still_in_airtable()' => array( 'includes/tools/class-wpcpm-duplicate-vault.php', 'still_in_airtable', 'WPCPM_People::on_site()', array( 'WPCPM_Settings::get(', 'WPCPM_Airtable', 'get_record(' ) ),
	'WPCPM_Track_Builder::schema_line()' => array( 'includes/tools/class-wpcpm-track-builder.php', 'schema_line', 'WPCPM_People::on_site()', array( 'WPCPM_Settings::get(', 'WPCPM_Airtable', 'cached_schema(' ) ),
	'WPCPM_Duplicates_Scan::run_tick()' => array( 'includes/tools/class-wpcpm-duplicates-scan.php', 'run_tick', 'self::site_mode()', array_merge( $airtable_tokens, array( 'get_option(', 'wp_schedule_single_event(' ) ) ),
	'WPCPM_Duplicates_Scan::schedule()' => array( 'includes/tools/class-wpcpm-duplicates-scan.php', 'schedule', 'self::site_mode()', array( 'wp_schedule_event(', 'wp_clear_scheduled_hook(' ) ),
	'WPCPM_Duplicate_Delete::run()'     => array( 'includes/tools/class-wpcpm-duplicate-delete.php', 'run', 'WPCPM_People::on_site()', array( 'WPCPM_People_Freeze::holds()', 'WPCPM_Settings::get(', 'acquire_lock(', 'run_locked(' ) ),
);

foreach ( $entries as $entry => $spec ) {
	list( $file, $method, $test, $tokens ) = $spec;

	$body  = method_body( $file, $method );
	$at    = strpos( $body, $test );
	$after = array();

	foreach ( $tokens as $token ) {
		$found = strpos( $body, $token );

		if ( false !== $found && ( false === $at || $found < $at ) ) {
			$after[] = $token;
		}
	}

	ck( "{$entry}: the site-mode test is in it, and comes before its first " . implode( ', ', $tokens ), array( '' !== $body, false !== $at, $after ), array( true, true, array() ) );
}

echo "\n=== The list of contribution teams stays as the last sync left it ===\n";

/**
 * The PHP files under `includes/`, each as its path from the plugin's root and its code with the comments taken out.
 *
 * @return array<string, string>
 */
function lookups_sources() {
	$out   = array();
	$root  = WPCPM_PLUGIN_DIR . 'includes/';
	$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );

	foreach ( $files as $file ) {
		if ( 'php' !== $file->getExtension() ) {
			continue;
		}

		$code = '';

		foreach ( token_get_all( (string) file_get_contents( $file->getPathname() ) ) as $token ) {
			if ( ! is_array( $token ) || ! in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$code .= is_array( $token ) ? $token[1] : $token;
			} elseif ( "\n" === substr( $token[1], -1 ) ) {
				// Below PHP 8.0 a line comment's token holds its line's end: keep it, so no two lines join.
				$code .= "\n";
			}
		}

		$out[ 'includes/' . substr( $file->getPathname(), strlen( $root ) ) ] = $code;
	}

	ksort( $out );

	return $out;
}

/**
 * Every write of the mentors' lookups option in the code given, by its constant (named through its class anywhere, or
 * as `self::` or `static::` in the sync's own file) or by its name, with or without a space before the parenthesis,
 * through `call_user_func()` with the function's name, or through a variable given the constant or the name first,
 * each as its file and the function it is in; and every mention of the constant or of the name at all, each as its
 * file and the function it is in, or `const` for the constant's own definition, so a write written any other way is
 * still seen where it is.
 *
 * @param array<string, string> $sources Path => code, its comments taken out.
 * @return array{delete_option: string[], update_option: string[], add_option: string[], mentions: string[]}
 */
function lookups_writes( array $sources ) {
	$out = array(
		'delete_option' => array(),
		'update_option' => array(),
		'add_option'    => array(),
		'mentions'      => array(),
	);

	$where = static function ( $code, $offset ) {
		preg_match_all( '/function\s+(\w+)\s*\(/', substr( $code, 0, $offset ), $functions );

		return (string) end( $functions[1] );
	};

	foreach ( $sources as $path => $code ) {
		$owners = 'includes/modules/class-wpcpm-mentors-sync.php' === $path ? '\\\\?WPCPM_Mentors_Sync|self|static' : '\\\\?WPCPM_Mentors_Sync';

		$option = '(?:(?:' . $owners . ')\s*::\s*OPT_LOOKUPS|([\'"])wpcpm_mentors_lookups\2)';
		$ways   = array(
			// Called by its name, a space before the parenthesis or none.
			'/\b(delete_option|update_option|add_option)\s*\(\s*' . $option . '/',
			// Called through call_user_func(), its name in quotes.
			'/\bcall_user_func\s*\(\s*([\'"])(delete_option|update_option|add_option)\1\s*,\s*' . str_replace( '\\2', '\\3', $option ) . '/',
		);

		foreach ( $ways as $n => $way ) {
			if ( preg_match_all( $way, $code, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
				foreach ( $found as $match ) {
					$out[ 0 === $n ? $match[1][0] : $match[2][0] ][] = $path . ' ' . $where( $code, $match[0][1] );
				}
			}
		}

		// Called with a variable that holds the option: the variable's name given the constant or the name, then the
		// call with that variable.
		if ( preg_match_all( '/\$(\w+)\s*=\s*' . $option . '\s*;/', $code, $held, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			foreach ( $held as $hold ) {
				if ( preg_match_all( '/\b(delete_option|update_option|add_option)\s*\(\s*\$' . preg_quote( $hold[1][0], '/' ) . '\b/', substr( $code, $hold[0][1] ), $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
					foreach ( $found as $match ) {
						$out[ $match[1][0] ][] = $path . ' ' . $where( $code, $hold[0][1] + $match[0][1] );
					}
				}
			}
		}

		if ( preg_match_all( '/\bconst\s+OPT_LOOKUPS\b|\bOPT_LOOKUPS\b|wpcpm_mentors_lookups/', $code, $found, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $found[0] as $match ) {
				$place = 0 === strpos( $match[0], 'const' ) ? 'const' : $where( $code, $match[1] );

				// The definition's own name and value are one mention.
				if ( preg_match( '/const\s+OPT_LOOKUPS\s*=\s*[\'"]$/', substr( $code, 0, $match[1] ) ) ) {
					$place = 'const';
				}

				$out['mentions'][] = $path . ' ' . $place;
			}
		}
	}

	$out['mentions'] = array_values( array_unique( $out['mentions'] ) );

	return $out;
}

$lookups_writes = lookups_writes( lookups_sources() );
ck( 'the list of contribution teams is deleted in one place under includes/, the Mentors module\'s uninstall(), which the plugin\'s uninstaller alone calls',
	$lookups_writes['delete_option'],
	array( 'includes/modules/class-wpcpm-mentors.php uninstall' ) );
ck( 'and written in one, the mentors sync\'s lookups phase, which site mode never reaches; never added',
	array( $lookups_writes['update_option'], $lookups_writes['add_option'] ),
	array( array( 'includes/modules/class-wpcpm-mentors-sync.php phase_lookups' ), array() ) );
ck( 'its constant and its name are mentioned in four places and no other: the constant\'s definition, the sync\'s writer, the sync\'s reader, the uninstaller',
	$lookups_writes['mentions'],
	array(
		'includes/modules/class-wpcpm-mentors-sync.php const',
		'includes/modules/class-wpcpm-mentors-sync.php phase_lookups',
		'includes/modules/class-wpcpm-mentors-sync.php lookups',
		'includes/modules/class-wpcpm-mentors.php uninstall',
	) );

// The same reading of code written other ways, each in a function of its own.
$lookups_other = lookups_writes(
	array(
		'includes/modules/class-wpcpm-a.php' => "<?php class A { public static function spaced() { delete_option ( WPCPM_Mentors_Sync::OPT_LOOKUPS ); } }",
		'includes/modules/class-wpcpm-b.php' => "<?php class B { public static function named() { delete_option (\n'wpcpm_mentors_lookups' ); } }",
		'includes/modules/class-wpcpm-c.php' => "<?php class C { public static function held() { \$name = WPCPM_Mentors_Sync::OPT_LOOKUPS; delete_option( \$name ); } }",
		'includes/modules/class-wpcpm-d.php' => "<?php class D { public static function called() { call_user_func( 'delete_option', WPCPM_Mentors_Sync::OPT_LOOKUPS ); } }",
		'includes/modules/class-wpcpm-e.php' => "<?php class E { public static function quiet() { return get_option( 'wpcpm_mentors_lookups' ); } }",
	)
);
ck( 'a delete written with a space before its parenthesis, through a variable holding the constant, or through call_user_func() is a delete; each is a mention where it is, as a read is',
	array( $lookups_other['delete_option'], $lookups_other['mentions'] ),
	array(
		array( 'includes/modules/class-wpcpm-a.php spaced', 'includes/modules/class-wpcpm-b.php named', 'includes/modules/class-wpcpm-c.php held', 'includes/modules/class-wpcpm-d.php called' ),
		array( 'includes/modules/class-wpcpm-a.php spaced', 'includes/modules/class-wpcpm-b.php named', 'includes/modules/class-wpcpm-c.php held', 'includes/modules/class-wpcpm-d.php called', 'includes/modules/class-wpcpm-e.php quiet' ),
	) );

$lookups_kept = array(
	'institutions' => array( 'recINSTITUTION001' => 'School A' ),
	'teams'        => array( 'recTEAM0000000001' => 'Pădure Înaltă', 'recTEAM0000000002' => 'Źdźbło Łąkowe' ),
	'read'         => 1798400000,
	'v'            => WPCPM_Mentors_Sync::LOOKUPS_VERSION,
);
foreach ( array( 'start()' => static function () { return WPCPM_Mentors_Sync::start(); }, 'run_tick()' => static function () { WPCPM_Mentors_Sync::run_tick( 60 ); }, 'cron_daily()' => static function () { WPCPM_Mentors_Sync::cron_daily(); }, 'accept()' => static function () { return WPCPM_Mentors_Sync::accept(); } ) as $label => $entry ) {
	site( true, false, array( 'WPCPM_Mentors_Sync' => $going['WPCPM_Mentors_Sync'] ) );
	$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ] = $lookups_kept;
	recorded( $entry );
	ck( "in site mode the mentors sync's {$label} leaves the list of contribution teams as it was, byte for byte",
		serialize( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ] ?? null ),
		serialize( $lookups_kept ) );
}

echo "\n=== Off: the setting off, nothing of the above ===\n";

foreach ( $syncs as $who => $class ) {
	$stopped = array_merge( $going[ $class ], array( 'phase' => $stopped_phase[ $class ], 'guard' => array( 'read' => 0, 'linked' => 140 ) ) );
	site( true, false, array( $class => $stopped ), false );
	ck( "the {$who} sync with the setting off: Run anyway on a stopped run goes on as before", array( $class::accept(), empty( $GLOBALS['opts'][ $class::OPT_STATE ]['guard'] ) ), array( true, true ) );
}

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILURE(S)', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
