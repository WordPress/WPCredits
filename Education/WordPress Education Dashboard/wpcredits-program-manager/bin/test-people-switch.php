<?php
/**
 * WPCPM_People_Switch: the setting `people_on_site`, its one way to change and its one way off.
 *
 * - `change()` refuses every turn on, with the command's sentence, and stores the rest unless it is a dry run; a turn
 *   off runs `off()`, then stores, and an `off()` refused is the answer's refusal, stored as it was; what the way back
 *   said after its counts, and why it stopped short, are handed on with the answer.
 * - `off()` with the setting off writes nothing, unless a way back is owed: one cut short, or the setting turned off
 *   outside the switch after step 7, which it finishes as a way back. On, under the switch's lock and its marker, it
 *   puts back what step 6 kept (the Mentor Status Checker's Airtable setting and the scan's event), then the setting,
 *   then one history row on the program, in that order; a refused row puts the setting back on, and step 6's values
 *   as they were, and says so. The kept stamps and the registrations are bin/test-people-way-back.php's.
 * - `switched_at()` is step 7's stamp, 0 when absent.
 * - The source check: no file under includes/ but the reader reads the setting by name, and none but this class
 *   patches it; and the setting is named, by its literal or its constant, in the files of an allow-list only, each
 *   as many times as it is pinned.
 *
 * The settings and the cron are stood in, each write kept in one log; the audit is the real one, on post stand-ins
 * as bin/test-audit.php has them.
 *
 * Run from the plugin root:  php bin/test-people-switch.php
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
	public $ID; public $post_type; public $post_status; public $post_author; public $post_content; public $post_title; public $post_date_gmt;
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
function get_current_user_id() { return isset( $GLOBALS['signed_in'] ) ? (int) $GLOBALS['signed_in'] : 0; }
function register_post_type() {}

// Every write the switch can make, in order: a setting's patch, an option, the cron, a history row.
$GLOBALS['writes'] = array();

// The options table.
$GLOBALS['opts'] = array();
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { killed_before( $k, $v ); $GLOBALS['opts'][ $k ] = $v; $GLOBALS['autoload'][ $k ] = $a; logged( array( 'option', $k ) ); return true; }
function add_option( $k, $v, $d = '', $a = null ) { killed_before( $k, $v ); $GLOBALS['opts'][ $k ] = $v; $GLOBALS['autoload'][ $k ] = $a; logged( array( 'option', $k ) ); return true; }
function delete_option( $k ) {
	killed_before( $k, null );
	// A check can make the database refuse one delete (`$GLOBALS['refuse_delete']`, the option's name).
	if ( isset( $GLOBALS['refuse_delete'] ) && $GLOBALS['refuse_delete'] === $k ) {
		logged( array( 'refused', $k ) );
		return false;
	}
	unset( $GLOBALS['opts'][ $k ] );
	logged( array( 'option', $k ) );
	return true;
}
// The database, as far as the switch reads a row straight from the options table under its lock: this table. A check can
// make the read of one row fail (`$GLOBALS['wpdb_fail_read']`, its name), as a lock wait does.
require_once __DIR__ . '/stubs/options-lock-wpdb.php';
// The object cache, empty: every option above is read from its table, so there is no copy to let go or to set.
function wp_cache_get( $key, $group = '', $force = false, &$found = null ) { $found = false; return false; }
function wp_cache_set( $key, $value, $group = '', $expire = 0 ) { return true; }

// The cron.
$GLOBALS['cron'] = array();
function wp_next_scheduled( $hook ) { return isset( $GLOBALS['cron'][ $hook ] ) ? $GLOBALS['cron'][ $hook ]['at'] : false; }
function wp_schedule_event( $at, $every, $hook ) { $GLOBALS['cron'][ $hook ] = array( 'at' => (int) $at, 'every' => $every ); logged( array( 'schedule', $hook, (int) $at, $every ) ); return true; }
function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['cron'][ $hook ] ); logged( array( 'clear', $hook ) ); return 1; }

// The posts the audit writes its rows as; a check can refuse every row (`$GLOBALS['refuse_row']` true), or the rows a
// callable it puts there answers true for, handed the post about to be written.
$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();
$GLOBALS['next']  = 100;
function wp_insert_post( array $a, $wp_error = false ) {
	if ( ! empty( $GLOBALS['refuse_row'] ) && ( ! is_callable( $GLOBALS['refuse_row'] ) || call_user_func( $GLOBALS['refuse_row'], $a ) ) ) {
		return new WP_Error( 'db_insert_error', 'Could not insert post into the database.' );
	}
	$id                      = $GLOBALS['next']++;
	$a                       = stripslashes_deep( $a );
	$a['ID']                 = $id;
	$a['post_date_gmt']      = $a['post_date_gmt'] ?? gmdate( 'Y-m-d H:i:s' );
	$GLOBALS['posts'][ $id ] = new WP_Post( $a );
	logged( array( 'row', $id ) );
	return $id;
}
/**
 * The posts of a type whose meta match every clause given (a key that exists, a key and its value, a value `IN` a list,
 * or a list whose stored form is `NOT LIKE` a text), newest first, or oldest first when `orderby` is a list asking ASC.
 */
function get_posts( array $args ) {
	$out   = array();
	$order = isset( $args['orderby'] ) && is_array( $args['orderby'] ) ? strtoupper( (string) reset( $args['orderby'] ) ) : 'DESC';
	$posts = 'ASC' === $order ? $GLOBALS['posts'] : array_reverse( $GLOBALS['posts'], true );
	foreach ( $posts as $id => $post ) {
		if ( ( $args['post_type'] ?? '' ) !== $post->post_type ) {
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
function update_post_meta( $id, $k, $v ) { $GLOBALS['pmeta'][ $id ][ $k ] = stripslashes_deep( $v ); meta_logged( $id, $k ); return true; }
/** A post's meta written or deleted, among the writes when a check asks (`$GLOBALS['log_meta']`): `meta:<post>:<key>`. */
function meta_logged( $id, $k ) {
	if ( ! empty( $GLOBALS['log_meta'] ) ) {
		logged( array( 'meta', (int) $id . ':' . $k ) );
	}
}
function get_post_meta( $id, $k, $single = false ) { return isset( $GLOBALS['pmeta'][ $id ][ $k ] ) ? $GLOBALS['pmeta'][ $id ][ $k ] : ''; }
function wp_slash( $v ) { if ( is_array( $v ) ) { return array_map( 'wp_slash', $v ); } return is_string( $v ) ? addslashes( $v ) : $v; }
function stripslashes_deep( $v ) { return is_array( $v ) ? array_map( 'stripslashes_deep', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }

/** The settings, as far as the switch reaches them: read, and patched one change at a time, each patch logged. */
class WPCPM_Settings {
	const OPT_NAME = 'wpcpm_settings';
	public static function defaults() {
		return array(
			'people_shadow'         => false,
			'people_on_site'        => false,
			'checker_skip_airtable' => false,
			'agreement_max_mb'      => 10,
		);
	}
	public static function get() { return array_merge( self::defaults(), $GLOBALS['settings'] ); }
	public static function get_value( $key, $fallback = null ) { $all = self::get(); return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback; }
	public static function patch( array $changes, $dry = false ) {
		$written = self::get();
		foreach ( $changes as $key => $value ) {
			// `$GLOBALS['ignore_patch'][ key ]` = the value whose write the database does not keep.
			if ( array_key_exists( $key, self::defaults() ) && ! ( isset( $GLOBALS['ignore_patch'] ) && array_key_exists( $key, $GLOBALS['ignore_patch'] ) && (bool) $GLOBALS['ignore_patch'][ $key ] === (bool) $value ) ) {
				$written[ $key ] = (bool) $value;
			}
		}
		if ( ! $dry ) {
			$GLOBALS['settings'] = $written;
		}
		logged( array( 'patch', $changes ) );
		return $written;
	}
}
$GLOBALS['settings'] = array();

// The students sync, as far as the scan's booking reaches it: its interval and the start of its cycle.
if ( ! class_exists( 'WPCPM_Students_Sync' ) ) {
	class WPCPM_Students_Sync {
		const EVERY_THREE_HOURS = 'wpcpm_three_hours';
		public static function register_interval() {}
		public static function cycle_start() { return time(); }
	}
}
function add_filter() {}
function wp_get_scheduled_event( $hook ) { return isset( $GLOBALS['cron'][ $hook ] ) ? (object) array( 'hook' => $hook, 'timestamp' => $GLOBALS['cron'][ $hook ]['at'], 'schedule' => $GLOBALS['cron'][ $hook ]['every'] ) : false; }

/** A process killed where a check says: thrown by the log right after the write it names. */
class Killed extends Exception {}

/**
 * Die right before an option is written or deleted, when the check's `$GLOBALS['kill_before']` answers true for its
 * name and value: the moment between a step's work and its stamp.
 *
 * @param string $name  The option.
 * @param mixed  $value What would be written; null for a delete.
 */
function killed_before( $name, $value ) {
	if ( isset( $GLOBALS['kill_before'] ) && is_callable( $GLOBALS['kill_before'] ) && call_user_func( $GLOBALS['kill_before'], $name, $value ) ) {
		$GLOBALS['kill_before'] = null;
		throw new Killed( 'killed' );
	}
}

/**
 * Log one write, or one call of a stood-in class, in order; then die there when the check's `$GLOBALS['kill_when']`
 * answers true for it, as a killed process stops after its last write.
 *
 * @param array $entry The entry.
 */
function logged( array $entry ) {
	$GLOBALS['writes'][] = $entry;
	if ( isset( $GLOBALS['kill_when'] ) && is_callable( $GLOBALS['kill_when'] ) && call_user_func( $GLOBALS['kill_when'], $entry, count( $GLOBALS['writes'] ) ) ) {
		$GLOBALS['kill_when'] = null;
		throw new Killed( 'killed' );
	}
}

// The lock, stood in whole, each take, extend and release logged: one token a name; a take refused while it is held.
if ( ! class_exists( 'WPCPM_Lock' ) ) {
	class WPCPM_Lock {
		public static $held = array();
		public static $ttls = array();
		private static $next = 1900000000;
		public static function take( $name, $ttl ) {
			self::$ttls[] = array( 'take', (string) $name, (int) $ttl );
			if ( isset( self::$held[ (string) $name ] ) ) {
				logged( array( 'take refused', (string) $name ) );
				return '';
			}
			self::$next                  += 1000;
			self::$held[ (string) $name ] = (string) self::$next;
			logged( array( 'take', (string) $name ) );
			return self::$held[ (string) $name ];
		}
		public static function extend( $name, $token, $ttl ) {
			self::$ttls[] = array( 'extend', (string) $name, (int) $ttl );
			if ( ! isset( self::$held[ (string) $name ] ) || self::$held[ (string) $name ] !== (string) $token ) {
				logged( array( 'extend refused', (string) $name ) );
				return '';
			}
			self::$held[ (string) $name ] = (string) ( (int) $token + 1 );
			logged( array( 'extend', (string) $name ) );
			return self::$held[ (string) $name ];
		}
		public static function release( $name, $token ) {
			if ( isset( self::$held[ (string) $name ] ) && self::$held[ (string) $name ] === (string) $token ) {
				unset( self::$held[ (string) $name ] );
				logged( array( 'release', (string) $name ) );
				return true;
			}
			return false;
		}
		public static function until( $name ) {
			return isset( self::$held[ (string) $name ] ) ? (int) self::$held[ (string) $name ] : 0;
		}
	}
}

/**
 * The fill, stood in whole: `run()` keeps what it was asked and answers `$GLOBALS['fill_answer']`; with `hold` it asks
 * it once, as the real one does after each hold of its own lock.
 */
if ( ! class_exists( 'WPCPM_People_Fill' ) ) {
	class WPCPM_People_Fill {
		public static $asked = array();
		public static function run( $client, array $options = array() ) {
			self::$asked[] = array( $client, array_keys( $options ), $options['compare'] ?? null );
			if ( isset( $options['hold'] ) && is_callable( $options['hold'] ) && ! call_user_func( $options['hold'] ) ) {
				return array( 'complete' => false, 'changed' => 0, 'new' => 0, 'gone' => 0, 'keys' => array(), 'seconds' => 0 );
			}
			logged( array( 'fill', ! empty( $options['compare'] ) ? 'compare' : 'fill' ) );
			return $GLOBALS['fill_answer'];
		}
		/** The fills' run rows a check sets, newest first, in the shape the real one answers. */
		public static function runs(): array {
			return $GLOBALS['fill_runs'] ?? array();
		}
	}
}

/**
 * The guard, stood in whole in the shape the real one answers: `facts()` keeps the options it was given, `judge()`
 * answers `$GLOBALS['guard_answer']`, `all()` answers `$GLOBALS['guard_all']`, and `airtable_steps()` the four lines.
 */
if ( ! class_exists( 'WPCPM_People_Guard' ) ) {
	class WPCPM_People_Guard {
		const CONDITIONS = array( 'institutions', 'frozen', 'owed', 'sync', 'changed', 'blocking', 'history', 'confirmed', 'tracks', 'emails', 'codes', 'privacy' );
		public static $facts = array();
		public static function facts( array $options = array() ): array {
			self::$facts[] = $options;
			logged( array( 'facts', '' ) );
			return array( 'asked' => $options );
		}
		public static function judge( array $facts ) {
			logged( array( 'judge', '' ) );
			// `$GLOBALS['guard_answers']`: an answer for each ask, in turn, before `guard_answer`.
			if ( ! empty( $GLOBALS['guard_answers'] ) ) {
				return array_shift( $GLOBALS['guard_answers'] );
			}
			return $GLOBALS['guard_answer'];
		}
		public static function all( array $facts ): array {
			logged( array( 'all', '' ) );
			return $GLOBALS['guard_all'];
		}
		public static function airtable_steps(): array {
			return array( 'Airtable step one.', 'Airtable step two.', 'Airtable step three.', 'Airtable step four.' );
		}
	}
}

/**
 * The views, stood in whole: each writer logged with the token it was given, answering `$GLOBALS['views_answer']`,
 * `$GLOBALS['stamps_answer']` and `$GLOBALS['to_clear']`.
 */
if ( ! class_exists( 'WPCPM_People_Views' ) ) {
	class WPCPM_People_Views {
		const FOR_SWITCH = 'switch';
		public static function rebuild_all( $token = '' ) {
			logged( array( 'rebuild_all', (string) $token ) );
			// The schools' rosters a check names, one option each in turn, as the views write them, to be killed between.
			foreach ( isset( $GLOBALS['views_rosters'] ) ? (array) $GLOBALS['views_rosters'] : array() as $name ) {
				update_option( $name, array( 'rows' => array() ), false );
			}
			return $GLOBALS['views_answer'];
		}
		public static function write_stamps( $token = '' ) {
			logged( array( 'write_stamps', (string) $token ) );
			return $GLOBALS['stamps_answer'];
		}
		public static function to_clear( $token = '' ) {
			logged( array( 'to_clear', (string) $token ) );
			return $GLOBALS['to_clear'];
		}

		public static function account_keys_for( $user_id, $profiles = true ) {
			return array();
		}
	}
}

// A rehearsal copy or not, and whether the site fetches the screenshots, as a check says.
if ( ! class_exists( 'WPCPM_Institutions_Move' ) ) {
	class WPCPM_Institutions_Move {
		public static function rehearsal() { return ! empty( $GLOBALS['rehearsal'] ); }
	}
}
if ( ! class_exists( 'WPCPM_People_Files' ) ) {
	class WPCPM_People_Files {
		public static function may_fetch(): bool { return ! array_key_exists( 'may_fetch', $GLOBALS ) || ! empty( $GLOBALS['may_fetch'] ); }
	}
}

require_once __DIR__ . '/../includes/modules/class-wpcpm-institution-audit.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-freeze.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-move-card.php';
require_once __DIR__ . '/../includes/tools/class-wpcpm-duplicates-scan.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-switch.php';

$fail   = 0;
$checks = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $checks;
	++$checks;
	if ( $actual === $expected ) { echo "ok   $label\n"; return; }
	++$fail;
	echo "FAIL $label\n  expected: " . var_export( $expected, true ) . "\n  actual:   " . var_export( $actual, true ) . "\n";
}

/** Start a check from a known site: the settings given, the options given, no cron, no rows, an empty log. */
function fresh( array $settings = array(), array $opts = array() ) {
	$GLOBALS['settings']   = $settings;
	$GLOBALS['opts']       = $opts;
	$GLOBALS['cron']       = array();
	$GLOBALS['posts']      = array();
	$GLOBALS['pmeta']      = array();
	$GLOBALS['writes']     = array();
	$GLOBALS['refuse_row'] = false;
}

/** The history rows written, each as its kind, ground, evidence, actor, data and message. */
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

/** The log reduced to what wrote what: `patch:<keys>`, `option:<key>`, `schedule:<hook>`, `clear:<hook>`, `row`. */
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

$history_sentence = 'The change could not be written to the history, so it was not made. Try again in a while.';
$command_sentence = 'Turn the students\' and mentors\' record on with wp wpcredits people_switch: it runs in steps that must be able to resume.';

echo "=== The constants ===\n";
ck( 'STEPS is the eight steps, in their order', WPCPM_People_Switch::STEPS, array( 1 => 'compare', 2 => 'arrivals', 3 => 'stamps', 4 => 'views', 5 => 'accounts', 6 => 'retire', 7 => 'setting', 8 => 'open' ) );
ck( 'the steps\' option and the lock', array( WPCPM_People_Switch::OPT_STEPS, WPCPM_People_Switch::LOCK ), array( 'wpcpm_people_switch_steps', 'wpcpm_people_switch' ) );

echo "\n=== off() ===\n";

/** What off() answers: the two counts, the lines said after them, and why it stopped short, null when it did not. */
function back_answer( $kept, $registrations, array $lines = array(), $stopped = null ) {
	return array( 'kept' => $kept, 'registrations' => $registrations, 'lines' => $lines, 'stopped' => $stopped );
}

/** The last line of a finished way back, and of an abandon made after step 4. */
const SYNC_SENTENCE = 'Run the students sync now, so that the schools\' rosters follow Airtable again.';

/** What off() answers once the way back is finished: the lines said after the two counts end with SYNC_SENTENCE. */
function done_answer( $kept, $registrations, array $lines = array() ) {
	return back_answer( $kept, $registrations, array_merge( $lines, array( SYNC_SENTENCE ) ) );
}

fresh();
$off_while_off = WPCPM_People_Switch::off( 3 );
ck( 'while off it answers zeros', $off_while_off, back_answer( 0, 0 ) );
ck( 'and writes no setting, no option, no event and no row', array( $GLOBALS['writes'], program_rows() ), array( array(), array() ) );

fresh( array( 'people_on_site' => false ), array( WPCPM_People_Switch::OPT_STEPS => array( 'kept' => array( 'checker_skip_airtable' => false, 'scan' => time() + 3600 ) ) ) );
WPCPM_People_Switch::off( 3 );
ck( 'while off, with step 6\'s values kept, it still writes nothing', $GLOBALS['writes'], array() );

$scan_at = time() + 3600;
fresh(
	array( 'people_on_site' => true, 'checker_skip_airtable' => true ),
	array( WPCPM_People_Switch::OPT_STEPS => array( 'kept' => array( 'checker_skip_airtable' => false, 'scan' => $scan_at ) ) )
);
$off_on = WPCPM_People_Switch::off( 3 );
ck( 'while on, with no record and no registration, it answers zeros, and the line that says to run the students sync', $off_on, done_answer( 0, 0 ) );
ck( 'under the switch\'s lock and its marker back, it puts back what step 6 kept, then turns the setting off, then writes the row, then takes the marker out: in that order',
    write_kinds(),
    array( 'take:wpcpm_people_switch', 'option:wpcpm_people_switch_steps', 'patch:checker_skip_airtable=0', 'schedule:wpcpm_duplicates_scan', 'patch:people_on_site=0', 'row', 'option:wpcpm_people_switch_steps', 'release:wpcpm_people_switch' ) );
ck( 'the checker\'s Airtable setting is as kept, the scan is on the clock at the kept time on the three-hour recurrence, and the setting is off',
    array( WPCPM_Settings::get()['checker_skip_airtable'], $GLOBALS['cron'], WPCPM_People::on_site() ),
    array( false, array( 'wpcpm_duplicates_scan' => array( 'at' => $scan_at, 'every' => 'wpcpm_three_hours' ) ), false ) );
ck( 'one row on the program: people_moved, the manager\'s ground for an Administrator, live, data to airtable, and its sentence',
    program_rows(),
    array(
        array(
            'kind'     => 'people_moved',
            'ground'   => 'manager',
            'evidence' => 'live',
            'actor'    => 3,
            'data'     => array( 'to' => 'airtable' ),
            'message'  => 'The students\' and mentors\' record went back to Airtable.',
        ),
    ) );

fresh( array( 'people_on_site' => true ) );
WPCPM_People_Switch::off();
$system_rows = program_rows();
ck( 'with nothing kept it turns the setting off and writes the row alone; for actor 0 the ground is system',
    array( write_kinds(), $system_rows[0]['ground'] ?? '', $system_rows[0]['actor'] ?? -1 ),
    array( array( 'take:wpcpm_people_switch', 'option:wpcpm_people_switch_steps', 'patch:people_on_site=0', 'row', 'option:wpcpm_people_switch_steps', 'release:wpcpm_people_switch' ), 'system', 0 ) );

// A kept scan time that has passed: the next time on the scan's three-hour recurrence after now.
$past = time() - ( 7 * HOUR_IN_SECONDS ) - 600;
fresh( array( 'people_on_site' => true ), array( WPCPM_People_Switch::OPT_STEPS => array( 'kept' => array( 'scan' => $past ) ) ) );
$before_off = time();
WPCPM_People_Switch::off( 3 );
$next_at = $GLOBALS['cron']['wpcpm_duplicates_scan']['at'] ?? 0;
ck( 'a kept scan time that has passed puts the scan at its next time on the recurrence: in the future, three-hour steps from the kept time',
    array( $next_at > $before_off, $next_at - $before_off <= 3 * HOUR_IN_SECONDS, 0 === ( $next_at - $past ) % ( 3 * HOUR_IN_SECONDS ) ),
    array( true, true, true ) );

// A scan already on the clock is left as it is.
fresh( array( 'people_on_site' => true ), array( WPCPM_People_Switch::OPT_STEPS => array( 'kept' => array( 'scan' => time() + 3600 ) ) ) );
$GLOBALS['cron']['wpcpm_duplicates_scan'] = array( 'at' => time() + 60, 'every' => 'wpcpm_three_hours' );
WPCPM_People_Switch::off( 3 );
ck( 'a scan already on the clock is not booked twice', write_kinds(), array( 'take:wpcpm_people_switch', 'option:wpcpm_people_switch_steps', 'patch:people_on_site=0', 'row', 'option:wpcpm_people_switch_steps', 'release:wpcpm_people_switch' ) );

// The row refused: the setting back on, step 6's values as they were, and the history's sentence.
fresh(
	array( 'people_on_site' => true, 'checker_skip_airtable' => true ),
	array( WPCPM_People_Switch::OPT_STEPS => array( 'kept' => array( 'checker_skip_airtable' => false, 'scan' => time() + 3600 ) ) )
);
$GLOBALS['refuse_row'] = true;
$off_refused           = WPCPM_People_Switch::off( 3 );
ck( 'the row refused: wpcpm_people_history with its sentence',
    array( is_wp_error( $off_refused ) ? $off_refused->get_error_code() : '', is_wp_error( $off_refused ) ? $off_refused->get_error_message() : '' ),
    array( 'wpcpm_people_history', $history_sentence ) );
ck( 'and the setting is back on, the checker\'s setting as step 6 left it, the scan off the clock, and no row',
    array( WPCPM_People::on_site(), WPCPM_Settings::get()['checker_skip_airtable'], $GLOBALS['cron'], program_rows() ),
    array( true, true, array(), array() ) );

// The setting's write not taken: no way back was made, so nothing after it is done and nothing is set aside.
fresh(
	array( 'people_on_site' => true, 'checker_skip_airtable' => true ),
	array( WPCPM_People_Switch::OPT_STEPS => array( 7 => array( 'at' => 1798423500, 'by' => 3, 'facts' => array() ), 'kept' => array( 'checker_skip_airtable' => false, 'scan' => time() + 3600 ) ) )
);
$GLOBALS['ignore_patch'] = array( 'people_on_site' => false );
$off_not_taken           = WPCPM_People_Switch::off( 3 );
$GLOBALS['ignore_patch'] = array();
ck( 'the setting\'s write not taken: wpcpm_people_switch_setting with its sentence; the setting on, the checker\'s setting and the scan as step 6 left them, no row, no marker, and the stamps where they were',
	array( said( $off_not_taken ), WPCPM_People::on_site(), WPCPM_Settings::get()['checker_skip_airtable'], $GLOBALS['cron'], program_rows(), array_keys( (array) get_option( WPCPM_People_Switch::OPT_STEPS ) ) ),
	array( array( 'wpcpm_people_switch_setting', 'The setting could not be turned off, so the record stays on the site. Try again in a while.' ), true, true, array(), array(), array( 7, 'kept' ) ) );

echo "\n=== change() ===\n";
/** A store that counts its calls and answers the setting as stored. */
function counted_store() {
	$GLOBALS['stores'] = array();
	return static function ( $allowed ) {
		$GLOBALS['stores'][] = $allowed;
		return WPCPM_People::on_site();
	};
}

fresh();
$dry_on = WPCPM_People_Switch::change( true, counted_store(), true );
ck( 'a dry turn on is refused with the command\'s sentence and calls no store',
    array( $dry_on['refusal'] instanceof WP_Error ? $dry_on['refusal']->get_error_code() : '', $dry_on['refusal'] instanceof WP_Error ? $dry_on['refusal']->get_error_message() : '', $dry_on['stored'], $dry_on['warning'], $GLOBALS['stores'], $GLOBALS['writes'] ),
    array( 'wpcpm_people_switch_command', $command_sentence, null, '', array(), array() ) );
ck( 'its answer holds refusal, stored and warning, then what the way back said after its counts and why it stopped short', array_keys( $dry_on ), array( 'refusal', 'stored', 'warning', 'lines', 'stopped' ) );

fresh();
$turn_on = WPCPM_People_Switch::change( true, counted_store() );
ck( 'a turn on is refused, and the store is called once with false, so the rest is saved',
    array( $turn_on['refusal'] instanceof WP_Error ? $turn_on['refusal']->get_error_code() : '', $GLOBALS['stores'], $turn_on['stored'], WPCPM_People::on_site() ),
    array( 'wpcpm_people_switch_command', array( false ), false, false ) );

fresh( array( 'people_on_site' => true ) );
$turn_off = WPCPM_People_Switch::change( false, counted_store() );
ck( 'a turn off runs off() first, then the store with true; a way back that said nothing more and did not stop short passes the line on the students sync alone, and no stop',
    array( $turn_off['refusal'], $GLOBALS['stores'], $turn_off['stored'], write_kinds(), count( program_rows() ), $turn_off['lines'] ?? 'missing', array_key_exists( 'stopped', $turn_off ) ? $turn_off['stopped'] : 'missing' ),
    array( null, array( true ), false, array( 'take:wpcpm_people_switch', 'option:wpcpm_people_switch_steps', 'patch:people_on_site=0', 'row', 'option:wpcpm_people_switch_steps', 'release:wpcpm_people_switch' ), 1, array( SYNC_SENTENCE ), null ) );

fresh( array( 'people_on_site' => true ) );
$dry_off = WPCPM_People_Switch::change( false, counted_store(), true );
ck( 'a dry turn off calls nothing: no off(), no store',
    array( $dry_off['refusal'], $dry_off['stored'], $GLOBALS['stores'], $GLOBALS['writes'], WPCPM_People::on_site() ),
    array( null, null, array(), array(), true ) );

fresh( array( 'people_on_site' => true ) );
$GLOBALS['refuse_row'] = true;
$off_said_no           = WPCPM_People_Switch::change( false, counted_store() );
ck( 'off() refused is the answer\'s refusal, and the store is called with false',
    array( $off_said_no['refusal'] instanceof WP_Error ? $off_said_no['refusal']->get_error_code() : '', $GLOBALS['stores'], $off_said_no['stored'], WPCPM_People::on_site() ),
    array( 'wpcpm_people_history', array( false ), true, true ) );

echo "\n=== switched_at() ===\n";
fresh();
$none_at = WPCPM_People_Switch::switched_at();
fresh( array(), array( WPCPM_People_Switch::OPT_STEPS => array( 6 => array( 'at' => 1798423000 ) ) ) );
$six_only = WPCPM_People_Switch::switched_at();
fresh( array(), array( WPCPM_People_Switch::OPT_STEPS => array( 7 => array( 'at' => 1798423500, 'by' => 3, 'facts' => array() ) ) ) );
$seven = WPCPM_People_Switch::switched_at();
fresh( array(), array( WPCPM_People_Switch::OPT_STEPS => 'not a list' ) );
$broken = WPCPM_People_Switch::switched_at();
ck( 'switched_at(): step 7\'s time; 0 with no option, with step 7 not stamped, or with an option that is not a list',
    array( $none_at, $six_only, $seven, $broken ),
    array( 0, 0, 1798423500, 0 ) );

echo "\n=== run(): the steps in order, each stamped once its work ended ===\n";

$step_sentence = 'This step of the switch is not built yet, so the switch stopped here.';
$next_line     = 'Nothing after this step was run. Run the command again to go on from here.';
$running_line  = static function ( $until ) { return 'The switch is running in another process, or one that stopped still holds its place until ' . WPCPM_People_Move_Card::utc( $until ) . '. Wait, then run the command again.'; };
$thawed_line   = 'The record was not frozen without a break since the switch began, so the switch stopped before this step. Start over: wp wpcredits people_switch --abandon, then freeze the record and run the switch again.';
$filled_line   = 'The record was filled again after the switch compared it, so the switch stopped before this step. Start over: wp wpcredits people_switch --abandon, then run the switch again.';
$setting_line  = 'The setting could not be turned on, so nothing was moved. Try again in a while.';
$truth_line    = 'The change could not be written to the history, and the setting could not be turned back off: the site keeps the record now. Run the command again to write the history.';
$comparing     = 'Comparing with Airtable. This can take several minutes, and nothing is written.';
$rebuilding    = 'Rebuilding the views. This can take about a minute.';
$moved_message = 'The students\' and mentors\' record moved to the site.';
$frozen_guard  = 'The students\' and mentors\' record was not moved: the record is not frozen. Run wp wpcredits people_freeze on first.';
$GLOBALS['scan_at'] = time() + 5400;

/** Stamps made by hand for steps not built here, so the switch reaches the steps after them. */
function by_hand( array $steps ) {
	$out = array();
	foreach ( $steps as $n ) {
		$out[ $n ] = array( 'at' => 1798416600 + $n, 'by' => 5, 'facts' => array() );
	}
	return $out;
}

/**
 * A site ready to switch: frozen, the scan on the clock, the given steps stamped by hand (2 and 3 by default), the
 * guard passing, the compare clean, the views answering their counts; off a rehearsal copy, fetching screenshots.
 *
 * @param int[] $steps    The steps stamped by hand.
 * @param array $settings The settings.
 */
function ready( array $steps = array( 2, 3 ), array $settings = array() ) {
	fresh( $settings, array( WPCPM_People_Switch::OPT_STEPS => by_hand( $steps ), WPCPM_People_Freeze::OPT => array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 ) ) );
	$GLOBALS['cron']['wpcpm_duplicates_scan'] = array( 'at' => $GLOBALS['scan_at'], 'every' => 'wpcpm_three_hours' );
	$GLOBALS['fill_answer']   = array( 'complete' => true, 'changed' => 0, 'new' => 0, 'gone' => 0, 'keys' => array( 'recRKEYNAMED00001' ), 'seconds' => 41 );
	$GLOBALS['guard_answer']  = true;
	$GLOBALS['views_answer']  = array( 'list' => true, 'rosters' => 12, 'mentors' => 9, 'accounts' => 140, 'refused' => array( 77 => 'wpcpm_people_views_account' ), 'cleared' => 2, 'seconds' => 3.25 );
	$GLOBALS['stamps_answer'] = array( 'accounts' => 140, 'changed' => 0 );
	$GLOBALS['to_clear']      = 2;
	$GLOBALS['guard_all']     = array_fill_keys( WPCPM_People_Guard::CONDITIONS, true );
	$GLOBALS['rehearsal']     = false;
	$GLOBALS['kill_when']     = null;
	$GLOBALS['kill_before']   = null;
	$GLOBALS['autoload']      = array();
	$GLOBALS['fill_runs']     = array();
	$GLOBALS['guard_answers'] = array();
	$GLOBALS['ignore_patch']  = array();
	$GLOBALS['said']          = array();
	$GLOBALS['say_in_log']    = false;
	unset( $GLOBALS['may_fetch'] );
	WPCPM_Lock::$held          = array();
	WPCPM_Lock::$ttls          = array();
	WPCPM_People_Fill::$asked  = array();
	WPCPM_People_Guard::$facts = array();
}

/** One run of the switch; what it answered, 'killed' when the process was killed, or 'missing'. */
function switch_run( array $options ) {
	if ( ! method_exists( 'WPCPM_People_Switch', 'run' ) ) {
		return 'missing';
	}
	// What the run says as it goes, kept, and logged among the writes when a check asks.
	$options += array(
		'say' => static function ( $line ) {
			$GLOBALS['said'][] = $line;
			if ( ! empty( $GLOBALS['say_in_log'] ) ) {
				logged( array( 'say', $line ) );
			}
		},
	);
	try {
		return WPCPM_People_Switch::run( $options );
	} catch ( Killed $killed ) {
		unset( $killed );
		return 'killed';
	}
}

/** An answer's part, or what the answer was when it is no array. */
function part( $answer, $key ) {
	if ( is_array( $answer ) ) {
		return $answer[ $key ] ?? null;
	}
	return $answer instanceof WP_Error ? 'WP_Error ' . $answer->get_error_code() : $answer;
}

/** A refusal as its code and sentence. */
function said( $error ) {
	return $error instanceof WP_Error ? array( $error->get_error_code(), $error->get_error_message() ) : $error;
}

/** The stamps as the option holds them, the times taken out: step => by and facts; `rebuilding`; and `kept`. */
function stamps() {
	$out = array();
	foreach ( (array) get_option( WPCPM_People_Switch::OPT_STEPS, array() ) as $key => $value ) {
		$facts = is_int( $key ) && is_array( $value ) ? ( $value['facts'] ?? null ) : null;
		// The time the compare began is a time: read as whether it is one, no later than the stamp.
		if ( is_array( $facts ) && array_key_exists( 'began', $facts ) ) {
			$facts['began'] = (int) $facts['began'] > 0 && (int) $facts['began'] <= (int) ( $value['at'] ?? 0 );
		}
		if ( is_int( $key ) && is_array( $value ) ) {
			$out[ $key ] = array( 'by' => $value['by'] ?? null, 'facts' => $facts, 'at' => isset( $value['at'] ) && (int) $value['at'] > 0 );
		} elseif ( 'rebuilding' === $key && is_array( $value ) ) {
			// The rebuild's own stamp is a time too, read as whether it is one: two runs a second apart hold the same.
			$value['at'] = isset( $value['at'] ) && (int) $value['at'] > 0;
			$out[ $key ] = $value;
		} else {
			$out[ $key ] = $value;
		}
	}
	// The steps by number, then the words: ksort() alone puts a word before the numbers below PHP
	// 8.0, which compares a word with a number as the number 0.
	uksort(
		$out,
		static function ( $a, $b ) {
			if ( is_int( $a ) !== is_int( $b ) ) {
				return is_int( $a ) ? -1 : 1;
			}
			return is_int( $a ) ? $a - $b : strcmp( $a, $b );
		}
	);
	return $out;
}

/** The steps stamped, by number, in order. */
function stamped() {
	$steps = array_values( array_filter( array_keys( (array) get_option( WPCPM_People_Switch::OPT_STEPS, array() ) ), 'is_int' ) );
	sort( $steps );
	return $steps;
}

/** What a step's work leaves in the log: the entries that are that step's own writes or calls. */
function work_of( $step, array $writes ) {
	$kinds = array(
		1 => array( 'fill:compare' ),
		4 => array( 'rebuild_all:switch' ),
		5 => array( 'write_stamps:switch' ),
		6 => array( 'patch:checker_skip_airtable=1', 'clear:wpcpm_duplicates_scan' ),
		7 => array( 'patch:people_on_site=1', 'row' ),
	);
	return count( array_intersect( $writes, $kinds[ $step ] ) );
}

$client = new stdClass();

ready();
$full        = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
$full_writes = write_kinds();
ck( 'every condition passing, steps 2 and 3 stamped by hand: the lock, then each step\'s work and right after it its stamp, steps 1, 4, 5, 6 and 7 in that order, the lock extended before each step and before each stamp, step 4\'s marker written before its rebuild, the guard asked again before step 7, the marker written before the setting, and the lock let go at the end',
	$full_writes,
	array(
		'take:wpcpm_people_switch',
		'extend:wpcpm_people_switch',
		'extend:wpcpm_people_switch',
		'fill:compare',
		'facts:',
		'judge:',
		'extend:wpcpm_people_switch',
		'option:wpcpm_people_switch_steps',
		'extend:wpcpm_people_switch',
		'option:wpcpm_people_switch_steps',
		'rebuild_all:switch',
		'extend:wpcpm_people_switch',
		'option:wpcpm_people_switch_steps',
		'extend:wpcpm_people_switch',
		'write_stamps:switch',
		'extend:wpcpm_people_switch',
		'option:wpcpm_people_switch_steps',
		'extend:wpcpm_people_switch',
		'option:wpcpm_people_switch_steps',
		'patch:checker_skip_airtable=1',
		'clear:wpcpm_duplicates_scan',
		'extend:wpcpm_people_switch',
		'option:wpcpm_people_switch_steps',
		'extend:wpcpm_people_switch',
		'facts:',
		'judge:',
		'option:wpcpm_people_switch_steps',
		'patch:people_on_site=1',
		'row',
		'extend:wpcpm_people_switch',
		'option:wpcpm_people_switch_steps',
		'extend:wpcpm_people_switch',
		'release:wpcpm_people_switch',
	) );
ck( 'it answers each step and the refusal of step 8, whose senders are missing',
	array( part( $full, 'steps' ), said( part( $full, 'refusal' ) ) ),
	array( array( 1 => 'done', 2 => 'stamped before', 3 => 'stamped before', 4 => 'done', 5 => 'done', 6 => 'done', 7 => 'done', 8 => 'refused' ), array( 'wpcpm_people_switch_step', $step_sentence ) ) );
ck( 'its lines: one a step, the views\' cleared count after step 4, then the refusal\'s sentence and what to do next',
	part( $full, 'lines' ),
	array(
		'Step 1, comparing with Airtable: done.',
		'Step 2, the registrations of the freeze: stamped before.',
		'Step 3, the emails marked as sent: stamped before.',
		'Step 4, the views rebuilt: done.',
		'Cleared: 2 accounts.',
		'Step 5, the accounts\' keys: done.',
		'Step 6, the Airtable tools retired: done.',
		'Step 7, the setting turned on: done.',
		$step_sentence,
		$next_line,
	) );
ck( 'the setting is on, the checker\'s Airtable setting on, the scan off the clock, and one people_moved row on the manager\'s ground, data to site, with its sentence',
	array( WPCPM_People::on_site(), WPCPM_Settings::get()['checker_skip_airtable'], $GLOBALS['cron'], program_rows() ),
	array( true, true, array(), array( array( 'kind' => 'people_moved', 'ground' => 'manager', 'evidence' => 'live', 'actor' => 3, 'data' => array( 'to' => 'site' ), 'message' => $moved_message ) ) ) );
$steps_now = (array) get_option( WPCPM_People_Switch::OPT_STEPS, array() );
ck( 'each step is stamped with its time, its actor and counts only: the compare\'s complete, changed, new, gone and seconds, with the freeze\'s since; the views\' counts, cleared among them; the keys\' counts; step 6\'s earlier values kept; and step 4\'s marker left in, its time alone, no later than step 4\'s stamp',
	array( array_diff_key( stamps(), array( 'rebuilding' => true ) ), array_keys( (array) ( $steps_now['rebuilding'] ?? array() ) ), (int) ( $steps_now['rebuilding']['at'] ?? 0 ) > 0 && (int) ( $steps_now['rebuilding']['at'] ?? 0 ) <= (int) ( $steps_now[4]['at'] ?? 0 ) ),
	array(
		array(
			1      => array( 'by' => 3, 'facts' => array( 'complete' => true, 'changed' => 0, 'new' => 0, 'gone' => 0, 'seconds' => 41, 'since' => 1798416300, 'began' => true ), 'at' => true ),
			2      => array( 'by' => 5, 'facts' => array(), 'at' => true ),
			3      => array( 'by' => 5, 'facts' => array(), 'at' => true ),
			4      => array( 'by' => 3, 'facts' => array( 'list' => true, 'rosters' => 12, 'mentors' => 9, 'accounts' => 140, 'refused' => 1, 'cleared' => 2, 'seconds' => 3.25 ), 'at' => true ),
			5      => array( 'by' => 3, 'facts' => array( 'accounts' => 140, 'changed' => 0 ), 'at' => true ),
			6      => array( 'by' => 3, 'facts' => array(), 'at' => true ),
			7      => array( 'by' => 3, 'facts' => array(), 'at' => true ),
			'kept' => array( 'checker_skip_airtable' => false, 'scan' => $GLOBALS['scan_at'] ),
		),
		array( 'at' ),
		true,
	) );
ck( 'the steps\' option is kept with autoload off, and switched_at() is step 7\'s time',
	array( $GLOBALS['autoload'][ WPCPM_People_Switch::OPT_STEPS ] ?? 'unset', WPCPM_People_Switch::switched_at() > 0, WPCPM_People_Switch::switched_at() === (int) ( get_option( WPCPM_People_Switch::OPT_STEPS )[7]['at'] ?? -1 ) ),
	array( false, true, true ) );
ck( 'the compare was the fill run with the client given and compare true, with a hold; the guard was asked with yes and the compare\'s answer, then again before step 7 with the stamped counts',
	array( WPCPM_People_Fill::$asked, WPCPM_People_Guard::$facts ),
	array( array( array( $client, array( 'compare', 'hold' ), true ) ), array( array( 'yes' => true, 'compared' => $GLOBALS['fill_answer'] ), array( 'yes' => true, 'compared' => array( 'complete' => true, 'changed' => 0, 'new' => 0, 'gone' => 0 ) ) ) ) );
ck( 'the lock is the switch\'s, for 300 seconds at each take and extend, and it is let go',
	array( array_values( array_unique( array_map( static function ( $t ) { return $t[1] . ' ' . $t[2]; }, WPCPM_Lock::$ttls ) ) ), WPCPM_Lock::$held ),
	array( array( 'wpcpm_people_switch 300' ), array() ) );
$leaks = json_encode( array( get_option( WPCPM_People_Switch::OPT_STEPS ), part( $full, 'lines' ), program_rows() ) );
ck( 'nothing stamped, printed or logged holds a key the compare found, an address, or an account the views refused',
	array( strpos( $leaks, 'recRKEYNAMED00001' ), strpos( $leaks, chr( 64 ) ), strpos( $leaks, '"77"' ), preg_match( '/\brec[A-Za-z0-9]{14}\b/', $leaks ) ),
	array( false, false, false, 0 ) );
ck( 'steps(): the stamps by step, and kept', array_keys( WPCPM_People_Switch::steps() ), array( 1, 2, 3, 4, 5, 6, 7, 'kept' ) );

// The system's run (no --user): every stamp by 0, the row the system's.
ready();
switch_run( array( 'yes' => true, 'actor' => 0, 'client' => $client ) );
$system_rows = program_rows();
ck( 'with actor 0 (no --user): each stamp by 0, and the row on the system ground, actor 0',
	array( array_values( array_unique( array_column( array_filter( stamps(), static function ( $s, $k ) { return is_int( $k ) && ! in_array( $k, array( 2, 3 ), true ); }, ARRAY_FILTER_USE_BOTH ), 'by' ) ) ), $system_rows[0]['ground'] ?? '', $system_rows[0]['actor'] ?? -1 ),
	array( array( 0 ), 'system', 0 ) );

echo "\n=== run(): a refusal stamps nothing and runs nothing after it ===\n";

ready();
$GLOBALS['guard_answer'] = new WP_Error( 'wpcpm_guard_frozen', $frozen_guard );
$refused                 = switch_run( array( 'actor' => 3, 'client' => $client ) );
ck( 'the guard refusing at step 1: the guard\'s refusal, its sentence and the line that says what to do next, step 1 refused',
	array( said( part( $refused, 'refusal' ) ), part( $refused, 'steps' ), part( $refused, 'lines' ) ),
	array( array( 'wpcpm_guard_frozen', $frozen_guard ), array( 1 => 'refused' ), array( $frozen_guard, $next_line ) ) );
ck( 'nothing stamped, no step after it run, the lock let go; the compare asked with compare true and the guard with yes false and the compare\'s answer',
	array( get_option( WPCPM_People_Switch::OPT_STEPS ), array_values( array_intersect( write_kinds(), array( 'rebuild_all:switch', 'write_stamps:switch', 'patch:checker_skip_airtable=1', 'patch:people_on_site=1', 'row' ) ) ), WPCPM_Lock::$held, WPCPM_People_Fill::$asked[0][2] ?? null, WPCPM_People_Guard::$facts ),
	array( by_hand( array( 2, 3 ) ), array(), array(), true, array( array( 'yes' => false, 'compared' => $GLOBALS['fill_answer'] ) ) ) );

ready();
$GLOBALS['fill_answer'] = new WP_Error( 'wpcpm_fill_running', 'A fill is running. Wait until it finishes, then run the command again.' );
$fill_busy              = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'the compare refused (a fill running): its refusal is step 1\'s, the guard not asked, nothing stamped',
	array( said( part( $fill_busy, 'refusal' ) ), part( $fill_busy, 'steps' ), WPCPM_People_Guard::$facts, get_option( WPCPM_People_Switch::OPT_STEPS ) ),
	array( array( 'wpcpm_fill_running', 'A fill is running. Wait until it finishes, then run the command again.' ), array( 1 => 'refused' ), array(), by_hand( array( 2, 3 ) ) ) );

ready( array() );
$no_two = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'step 2 not built and not stamped: step 1 done and stamped, step 2 refused with its sentence, nothing after it run',
	array( part( $no_two, 'steps' ), said( part( $no_two, 'refusal' ) ), part( $no_two, 'lines' ), stamped(), work_of( 4, write_kinds() ) ),
	array( array( 1 => 'done', 2 => 'refused' ), array( 'wpcpm_people_switch_step', $step_sentence ), array( 'Step 1, comparing with Airtable: done.', $step_sentence, $next_line ), array( 1 ), 0 ) );

ready();
$GLOBALS['views_answer'] = new WP_Error( 'wpcpm_people_views_busy', 'The views are being written by another request.' );
$busy = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'step 4 refused by the views (busy): its refusal, step 4 unstamped, step 5 not run',
	array( said( part( $busy, 'refusal' ) ), part( $busy, 'steps' ), isset( get_option( WPCPM_People_Switch::OPT_STEPS )[4] ), work_of( 5, write_kinds() ), array_slice( (array) part( $busy, 'lines' ), -2 ) ),
	array( array( 'wpcpm_people_views_busy', 'The views are being written by another request.' ), array( 1 => 'done', 2 => 'stamped before', 3 => 'stamped before', 4 => 'refused' ), false, 0, array( 'The views are being written by another request.', $next_line ) ) );
$GLOBALS['views_answer'] = array( 'list' => true, 'rosters' => 12, 'mentors' => 9, 'accounts' => 140, 'refused' => array(), 'cleared' => 1, 'seconds' => 2.0 );
WPCPM_People_Fill::$asked = array();
$GLOBALS['writes']        = array();
$busy_again               = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'run again, it resumes at step 4 and runs it, the compare not asked again; "Cleared: 1 account."',
	array( part( $busy_again, 'steps' ), WPCPM_People_Fill::$asked, work_of( 4, write_kinds() ), array_slice( (array) part( $busy_again, 'lines' ), 3, 2 ) ),
	array( array( 1 => 'stamped before', 2 => 'stamped before', 3 => 'stamped before', 4 => 'done', 5 => 'done', 6 => 'done', 7 => 'done', 8 => 'refused' ), array(), 1, array( 'Step 4, the views rebuilt: done.', 'Cleared: 1 account.' ) ) );

echo "\n=== run(): killed, then run again ===\n";

// Killed after step 4's work and before its stamp: the views rebuilt, step 4 not stamped.
ready();
$GLOBALS['kill_when'] = static function ( $entry ) { return 'rebuild_all' === $entry[0]; };
$killed               = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'killed right after rebuild_all() returned: step 4 not stamped, the lock let go by the run\'s own ending',
	array( $killed, stamped(), WPCPM_Lock::$held ),
	array( 'killed', array( 1, 2, 3 ), array() ) );
WPCPM_People_Fill::$asked = array();
$GLOBALS['writes']        = array();
$resumed                  = switch_run( array( 'yes' => true, 'actor' => 7, 'client' => $client ) );
ck( 'the next run starts at step 4, rebuilds once more, never asks the compare again; steps 1 to 3 stamped before',
	array( part( $resumed, 'steps' ), work_of( 4, write_kinds() ), WPCPM_People_Fill::$asked ),
	array( array( 1 => 'stamped before', 2 => 'stamped before', 3 => 'stamped before', 4 => 'done', 5 => 'done', 6 => 'done', 7 => 'done', 8 => 'refused' ), 1, array() ) );
ck( 'resumed by another account: each stamp keeps who made it, step 1 the first account\'s, the rest the second\'s, and the row names the second',
	array( array_map( static function ( $s ) { return is_array( $s ) && isset( $s['by'] ) ? $s['by'] : null; }, array_filter( stamps(), 'is_int', ARRAY_FILTER_USE_KEY ) ), program_rows()[0]['actor'] ?? null ),
	array( array( 1 => 3, 2 => 5, 3 => 5, 4 => 7, 5 => 7, 6 => 7, 7 => 7 ), 7 ) );

// Killed between each step's work and its stamp: the resume runs that step once, and no stamped step again.
$between = array();
foreach ( array( 1, 4, 5, 6, 7 ) as $n ) {
	ready();
	$GLOBALS['kill_before'] = static function ( $name, $value ) use ( $n ) {
		return WPCPM_People_Switch::OPT_STEPS === $name && isset( $value[ $n ] ) && ! isset( get_option( WPCPM_People_Switch::OPT_STEPS, array() )[ $n ] );
	};
	$first                  = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
	$first_writes           = write_kinds();
	$stamped                = stamped();
	$GLOBALS['writes']      = array();
	WPCPM_Lock::$held       = array(); // A killed process's lock runs out.
	$second                 = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
	$twice                  = array();
	foreach ( array( 1, 4, 5, 6, 7 ) as $m ) {
		if ( $m < $n && work_of( $m, write_kinds() ) > 0 ) {
			$twice[] = $m;
		}
	}
	// Step 7 found its setting on and its row written: it has nothing left to do but its stamp.
	$between[ $n ] = array( $first, in_array( $n, $stamped, true ), work_of( $n, $first_writes ) > 0, 7 === $n ? 0 === work_of( $n, write_kinds() ) : work_of( $n, write_kinds() ) > 0, $twice, part( $second, 'steps' )[ $n ] ?? null, WPCPM_People::on_site() );
}
ck( 'killed between its work and its stamp, steps 1, 4, 5, 6 and 7 each: not stamped, its work done; the resume runs it once more (step 7, its setting on and its row written, only stamps), done, and runs no earlier step again',
	$between,
	array_fill_keys( array( 1, 4, 5, 6, 7 ), array( 'killed', false, true, true, array(), 'done', true ) ) );
ck( 'and step 7 killed between its row and its stamp writes no second row on the resume: one row, the marker gone',
	array( count( program_rows() ), array_key_exists( 'turning', (array) get_option( WPCPM_People_Switch::OPT_STEPS ) ) ),
	array( 1, false ) );

// Killed after every single write of a whole run, then run again: the same site at the end, and no stamped step run twice.
ready();
switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
$whole_end = array( stamps(), WPCPM_Settings::get(), $GLOBALS['cron'] );
$points    = count( $GLOBALS['writes'] );
$wrong     = array();
for ( $k = 1; $k <= $points; $k++ ) {
	ready();
	$GLOBALS['kill_when'] = static function ( $entry, $n ) use ( $k ) { return $n === $k; };
	$first                = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
	$stamped              = stamped();
	$GLOBALS['writes']    = array();
	WPCPM_Lock::$held     = array();
	$second               = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
	$again                = array_values( array_filter( array( 1, 4, 5, 6, 7 ), static function ( $m ) use ( $stamped ) { return in_array( $m, $stamped, true ) && work_of( $m, write_kinds() ) > 0; } ) );
	if ( array( stamps(), WPCPM_Settings::get(), $GLOBALS['cron'] ) != $whole_end || array() !== $again || count( program_rows() ) !== 1 || ( 'killed' !== $first && $k < $points ) ) {
		$wrong[ $k ] = $again;
	}
}
ck( 'killed after each of the ' . $points . ' writes and calls of a whole run, then run again: every stamp, the settings and the cron as one whole run leaves them, no stamped step run again, and one row, whatever the point', $wrong, array() );

echo "\n=== run(): step 6 keeps the earlier values once ===\n";

ready();
$GLOBALS['kill_when'] = static function ( $entry ) { return 'patch' === $entry[0] && isset( $entry[1]['checker_skip_airtable'] ); };
switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
$kept_then = get_option( WPCPM_People_Switch::OPT_STEPS )['kept'] ?? null;
WPCPM_Lock::$held = array();
switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'step 6 keeps checker_skip_airtable (false) and the scan\'s next time before it patches; killed after the patch and resumed, kept still holds false, not true',
	array( $kept_then, get_option( WPCPM_People_Switch::OPT_STEPS )['kept'] ?? null, WPCPM_Settings::get()['checker_skip_airtable'], $GLOBALS['cron'] ),
	array( array( 'checker_skip_airtable' => false, 'scan' => $GLOBALS['scan_at'] ), array( 'checker_skip_airtable' => false, 'scan' => $GLOBALS['scan_at'] ), true, array() ) );

ready( array( 2, 3 ), array( 'checker_skip_airtable' => true ) );
$GLOBALS['cron'] = array();
switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'a checker already set and no scan on the clock: kept holds true and false, as they were',
	get_option( WPCPM_People_Switch::OPT_STEPS )['kept'] ?? null,
	array( 'checker_skip_airtable' => true, 'scan' => false ) );

// The scan's event: cleared at step 6 with the setting still off, and not booked again by any request after it.
ready();
$GLOBALS['rehearsal'] = true;
switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client, 'stop_after' => 6 ) );
WPCPM_Duplicates_Scan::register_cron();
$after_six = array( WPCPM_People::on_site(), WPCPM_People_Freeze::holds(), $GLOBALS['cron'] );
switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client, 'stop_after' => 7 ) );
WPCPM_Duplicates_Scan::register_cron();
$after_seven = array( WPCPM_People::on_site(), $GLOBALS['cron'] );
ck( 'after step 6 (setting off, the record frozen) a request\'s register_cron() books no scan; after step 7 none either',
	array( $after_six, $after_seven ),
	array( array( false, true, array() ), array( true, array() ) ) );
fresh();
WPCPM_Duplicates_Scan::register_cron();
ck( 'while the record is neither frozen nor on the site, register_cron() books it: the check above can fail', array_keys( $GLOBALS['cron'] ), array( 'wpcpm_duplicates_scan' ) );

echo "\n=== run(): step 7 ===\n";

ready();
$GLOBALS['refuse_row'] = true;
$no_row                = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'the history row refused: the setting off again, wpcpm_people_history with its sentence, step 7 unstamped',
	array( said( part( $no_row, 'refusal' ) ), part( $no_row, 'steps' )[7] ?? null, WPCPM_People::on_site(), isset( get_option( WPCPM_People_Switch::OPT_STEPS )[7] ), array_slice( write_kinds(), -5 ), array_slice( (array) part( $no_row, 'lines' ), -2 ) ),
	array( array( 'wpcpm_people_history', $history_sentence ), 'refused', false, false, array( 'option:wpcpm_people_switch_steps', 'patch:people_on_site=1', 'patch:people_on_site=0', 'option:wpcpm_people_switch_steps', 'release:wpcpm_people_switch' ), array( $history_sentence, $next_line ) ) );
ck( 'and the marker is taken out with the setting turned back off', array_key_exists( 'turning', (array) get_option( WPCPM_People_Switch::OPT_STEPS ) ), false );

echo "\n=== run(): --stop-after, the lock, and a switch already made ===\n";

ready();
$GLOBALS['rehearsal'] = true;
$four                 = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client, 'stop_after' => '4' ) );
ck( 'stop_after 4 on a rehearsal copy: steps through 4 stamped, 5 not; no refusal and no line of what to do next',
	array( part( $four, 'steps' ), said( part( $four, 'refusal' ) ), stamped(), array_slice( (array) part( $four, 'lines' ), -2 ) ),
	array( array( 1 => 'done', 2 => 'stamped before', 3 => 'stamped before', 4 => 'done' ), null, array( 1, 2, 3, 4 ), array( 'Step 4, the views rebuilt: done.', 'Cleared: 2 accounts.' ) ) );

// Rehearsal 1, finding 4: a resume whose stop is a step stamped before stops there too, as a stop after a step it ran
// does: no other line, nothing after it run, nothing written.
$GLOBALS['writes'] = array();
$again_four        = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client, 'stop_after' => 4 ) );
ck( 'run again with stop_after 4 once step 4 is stamped: steps 1 to 4 stamped before, it stops there, the setting off, nothing written but the lock',
	array( part( $again_four, 'steps' ), said( part( $again_four, 'refusal' ) ), stamped(), array_slice( (array) part( $again_four, 'lines' ), -1 ), WPCPM_People::on_site(), WPCPM_People_Freeze::holds(), array_values( array_diff( write_kinds(), array( 'take:wpcpm_people_switch', 'release:wpcpm_people_switch' ) ) ) ),
	array( array( 1 => 'stamped before', 2 => 'stamped before', 3 => 'stamped before', 4 => 'stamped before' ), null, array( 1, 2, 3, 4 ), array( 'Step 4, the views rebuilt: stamped before.' ), false, true, array() ) );
$GLOBALS['writes'] = array();
$at_two            = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client, 'stop_after' => '2' ) );
ck( 'and with stop_after 2, a step stamped before the last stamped one: it stops at step 2, its line the last',
	array( part( $at_two, 'steps' ), said( part( $at_two, 'refusal' ) ), stamped(), part( $at_two, 'lines' ), WPCPM_People::on_site() ),
	array( array( 1 => 'stamped before', 2 => 'stamped before' ), null, array( 1, 2, 3, 4 ), array( 'Step 1, comparing with Airtable: stamped before.', 'Step 2, the registrations of the freeze: stamped before.' ), false ) );
$five_after_stamped = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client, 'stop_after' => 5 ) );
ck( 'and with stop_after 5, the first step not stamped: steps 1 to 4 stamped before, step 5 run, and it stops after it',
	array( part( $five_after_stamped, 'steps' ), stamped(), WPCPM_People::on_site() ),
	array( array( 1 => 'stamped before', 2 => 'stamped before', 3 => 'stamped before', 4 => 'stamped before', 5 => 'done' ), array( 1, 2, 3, 4, 5 ), false ) );

$rehearsal_line = '--stop-after is for a rehearsal copy only, so nothing was run.';
$stop_line      = '--stop-after takes the number of a step, from 1 to 8, so nothing was run.';
$stops          = array();
foreach ( array( 4, '4', 0, 9, 'four', true, '', '4.5', -1 ) as $stop ) {
	foreach ( array( false, true ) as $copy ) {
		foreach ( array( false, true ) as $dry_too ) {
			ready();
			$GLOBALS['rehearsal'] = $copy;
			$outcome              = switch_run( array( 'dry' => $dry_too, 'yes' => true, 'actor' => 3, 'client' => $client, 'stop_after' => $stop ) );
			$wrote                = array_values( array_diff( write_kinds(), array( 'facts:', 'all:', 'to_clear:switch' ) ) );
			$stops[ var_export( $stop, true ) . ( $copy ? ' on a copy' : ' live' ) . ( $dry_too ? ', dry' : '' ) ] = $outcome instanceof WP_Error ? $outcome->get_error_code() . ( array() === $wrote ? '' : ' (wrote)' ) : 'ran';
		}
	}
}
$stops_want = array();
foreach ( array( '4', '\'4\'', '0', '9', '\'four\'', 'true', '\'\'', '\'4.5\'', '-1' ) as $stop ) {
	$valid = in_array( $stop, array( '4', '\'4\'' ), true );
	$stops_want[ $stop . ' live' ]            = 'wpcpm_people_switch_rehearsal';
	$stops_want[ $stop . ' live, dry' ]       = 'wpcpm_people_switch_rehearsal';
	$stops_want[ $stop . ' on a copy' ]       = $valid ? 'ran' : 'wpcpm_people_switch_stop_after';
	$stops_want[ $stop . ' on a copy, dry' ]  = $valid ? 'ran' : 'wpcpm_people_switch_stop_after';
}
ck( 'stop_after off a rehearsal copy, any value, dry or not: wpcpm_people_switch_rehearsal and nothing written; on a copy, a value that is no step from 1 to 8: wpcpm_people_switch_stop_after and nothing written',
	$stops,
	$stops_want );
ready();
ck( 'and their sentences', array( said( switch_run( array( 'stop_after' => 4 ) ) ), said( switch_run( array( 'stop_after' => 'four', 'dry' => true ) ) ) ), array( array( 'wpcpm_people_switch_rehearsal', $rehearsal_line ), array( 'wpcpm_people_switch_rehearsal', $rehearsal_line ) ) );
$GLOBALS['rehearsal'] = true;
ck( 'and on a copy', said( switch_run( array( 'stop_after' => 'four' ) ) ), array( 'wpcpm_people_switch_stop_after', $stop_line ) );

ready();
WPCPM_Lock::$held['wpcpm_people_switch'] = '1900000001';
$busy = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'the lock held by another run: wpcpm_people_switch_running with its sentence, until when its place is held, in UTC; no step run, nothing written, the other\'s lock kept',
	array( said( $busy ), write_kinds(), WPCPM_People_Fill::$asked, WPCPM_Lock::$held ),
	array( array( 'wpcpm_people_switch_running', $running_line( 1900000001 ) ), array( 'take refused:wpcpm_people_switch' ), array(), array( 'wpcpm_people_switch' => '1900000001' ) ) );

// A read of the steps' row or of the setting's that fails under the lock: no step is run and nothing is written but the
// lock's own, and the person is told the setting could not be read, so the switch wrote nothing, and to try again.
foreach ( array( WPCPM_People_Switch::OPT_STEPS => 'the steps\' row', WPCPM_Settings::OPT_NAME => 'the setting\'s row' ) as $row => $named ) {
	ready();
	$stamped_before            = stamped();
	$GLOBALS['wpdb_fail_read'] = $row;
	$unread                    = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
	$GLOBALS['wpdb_fail_read'] = '';
	ck( 'a read of ' . $named . ' that fails under the lock: the sentence that says the setting could not be read and the switch wrote nothing; no step run, the lock taken and given back and nothing else written',
		array( said( $unread ), write_kinds(), WPCPM_People_Fill::$asked, stamped() === $stamped_before, WPCPM_Lock::$held ),
		array( array( 'wpcpm_people_switch_setting', 'The setting could not be read just now, so the switch wrote nothing. Try again in a while.' ), array( 'take:wpcpm_people_switch', 'release:wpcpm_people_switch' ), array(), true, array() ) );
}

ready();
// The lock taken over by another run while this one held it (its 900 seconds ran out): the run stops before the stamp.
$GLOBALS['kill_when'] = static function ( $entry ) {
	if ( 'rebuild_all' === $entry[0] ) {
		WPCPM_Lock::$held['wpcpm_people_switch'] = '1900099999';
	}
	return false;
};
$lost = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'the lock taken over by another run after step 4\'s work: step 4 is not stamped and nothing more runs; the running sentence; the other\'s lock kept',
	array( said( part( $lost, 'refusal' ) ), part( $lost, 'steps' ), stamped(), WPCPM_Lock::$held ),
	array( array( 'wpcpm_people_switch_running', $running_line( 1900099999 ) ), array( 1 => 'done', 2 => 'stamped before', 3 => 'stamped before', 4 => 'refused' ), array( 1, 2, 3 ), array( 'wpcpm_people_switch' => '1900099999' ) ) );

fresh( array( 'people_on_site' => true ), array( WPCPM_People_Switch::OPT_STEPS => array_replace( by_hand( array( 1, 2, 3, 4, 5, 6, 8 ) ), array( 7 => array( 'at' => 1798419480, 'by' => 3, 'facts' => array() ) ) ) ) );
WPCPM_Lock::$held = array();
$made             = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'every step stamped: wpcpm_people_switch_on with its sentence and step 7\'s time in UTC; nothing run, the lock let go',
	array( said( $made ), array_values( array_diff( write_kinds(), array( 'take:wpcpm_people_switch', 'release:wpcpm_people_switch' ) ) ), WPCPM_Lock::$held ),
	array( array( 'wpcpm_people_switch_on', "The site already keeps the students' and mentors' record, since Monday 28 December, 00:58\u{00A0}UTC." ), array(), array() ) );

fresh( array( 'people_on_site' => true ), array( WPCPM_People_Switch::OPT_STEPS => by_hand( array( 1, 2, 3, 4, 5, 6, 7 ) ) ) );
$open = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'the setting already on and step 7 stamped: steps 1 to 7 stamped before, step 8 refused, nothing changed',
	array( part( $open, 'steps' ), said( part( $open, 'refusal' ) ), array_values( array_diff( write_kinds(), array( 'take:wpcpm_people_switch', 'extend:wpcpm_people_switch', 'release:wpcpm_people_switch' ) ) ) ),
	array( array( 1 => 'stamped before', 2 => 'stamped before', 3 => 'stamped before', 4 => 'stamped before', 5 => 'stamped before', 6 => 'stamped before', 7 => 'stamped before', 8 => 'refused' ), array( 'wpcpm_people_switch_step', $step_sentence ), array() ) );

// The two guards that ask whether a sender is callable are tried in a run of this file of their own, with the
// enrollment sender holding its notice alone: the real senders are loaded further down, and a class stays once defined.
if ( '1' === getenv( 'SW_SENDER_GUARDS' ) ) {
	class WPCPM_Enrollment_Emails {
		public static $sent = array();
		public static function registered( $key ) {
			self::$sent[] = $key;
			return true;
		}
	}

	echo "GUARDS-BEGIN\n";
	ready( array( 2 ) );
	$no_marking = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
	ck( 'step 3 with the marking method missing: refused with the step sentence, unstamped, nothing sent, nothing after it run',
		array( part( $no_marking, 'steps' ), said( part( $no_marking, 'refusal' ) ), stamped(), WPCPM_Enrollment_Emails::$sent, work_of( 4, write_kinds() ) ),
		array( array( 1 => 'done', 2 => 'stamped before', 3 => 'refused' ), array( 'wpcpm_people_switch_step', $step_sentence ), array( 1, 2 ), array(), 0 ) );

	$by_hand_up_to_seven                = by_hand( array( 1, 2, 3, 4, 5, 6, 7 ) );
	$by_hand_up_to_seven[2]['facts']    = array( 'registrations' => array( 901 => 'enrSITE0000000091' ) );
	fresh( array( 'people_on_site' => true ), array( WPCPM_People_Switch::OPT_STEPS => $by_hand_up_to_seven ) );
	$no_announce = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
	ck( 'step 8 with the registrations\' sender missing: refused with the step sentence, unstamped, nothing sent',
		array( part( $no_announce, 'steps' )[8], said( part( $no_announce, 'refusal' ) ), stamped(), WPCPM_Enrollment_Emails::$sent ),
		array( 'refused', array( 'wpcpm_people_switch_step', $step_sentence ), array( 1, 2, 3, 4, 5, 6, 7 ), array() ) );
	exit( $fail ? 1 : 0 );
}

putenv( 'SW_SENDER_GUARDS=1' );
$guards_output = array();
exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' 2>&1', $guards_output, $guards_status );
putenv( 'SW_SENDER_GUARDS' );
$guards_from = array_search( 'GUARDS-BEGIN', $guards_output, true );
echo implode( "\n", false === $guards_from ? array_slice( $guards_output, -10 ) : array_slice( $guards_output, $guards_from + 1 ) ) . "\n";
ck( 'the guards of step 3 and step 8 on a sender not callable hold in a run of their own, and both of its checks ran',
	array( $guards_status, count( preg_grep( '/^ok\s+step 3 with the marking method missing/', $guards_output ) ), count( preg_grep( '/^ok\s+step 8 with the registrations\' sender missing/', $guards_output ) ) ), array( 0, 1, 1 ) );

echo "\n=== run(): a dry run ===\n";

ready();
$changed_line              = 'The students\' and mentors\' record was not moved: a row changed in Airtable after the last fill. Find it in Settings, on Site checks, then run wp wpcredits people_fill twice and this command again.';
$blocking_line             = 'The students\' and mentors\' record was not moved: the report of differences was not built by the last fill. Run wp wpcredits people_fill twice and this command again.';
$GLOBALS['guard_all']      = array_merge( array_fill_keys( WPCPM_People_Guard::CONDITIONS, true ), array( 'changed' => new WP_Error( 'wpcpm_guard_changed', $changed_line ), 'blocking' => new WP_Error( 'wpcpm_guard_blocking', $blocking_line ), 'compared' => false ) );
$dry                       = switch_run( array( 'dry' => true, 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'a dry run: no lock, no stamp, no fill, no option or setting written; the guard\'s facts asked with yes alone and all() once, and how many accounts would be cleared',
	array( write_kinds(), WPCPM_People_Fill::$asked, WPCPM_People_Guard::$facts, get_option( WPCPM_People_Switch::OPT_STEPS ), part( $dry, 'steps' ), part( $dry, 'refusal' ) ),
	array( array( 'facts:', 'all:', 'to_clear:switch' ), array(), array( array( 'yes' => true ) ), by_hand( array( 2, 3 ) ), array(), null ) );
ck( 'its lines: one for each of the twelve conditions in order, "Met." or the refusal\'s sentence, the comparing fill\'s words on condition 5, then the accounts that would be cleared',
	part( $dry, 'lines' ),
	array( '1. Met.', '2. Met.', '3. Met.', '4. Met.', '5. ' . $changed_line . ' The comparing fill runs only in the real run, at its first step.', '6. ' . $blocking_line, '7. Met.', '8. Met.', '9. Met.', '10. Met.', '11. Met.', '12. Met.', 'The switch would clear the keys of 2 accounts that hold no record.' ) );
ready();
$GLOBALS['guard_all'] = array_merge( array_fill_keys( WPCPM_People_Guard::CONDITIONS, true ), array( 'compared' => false, 'rehearsal' => true ) );
$GLOBALS['to_clear']  = 1;
$GLOBALS['may_fetch'] = false;
$dry_one              = switch_run( array( 'dry' => true ) );
ck( 'on a copy that fetches no screenshot, its line first; condition 5 met by its first half says so too; one account: the singular; the guard asked with yes false',
	array( part( $dry_one, 'lines' )[0] ?? null, part( $dry_one, 'lines' )[5] ?? null, part( $dry_one, 'lines' )[13] ?? null, count( (array) part( $dry_one, 'lines' ) ), WPCPM_People_Guard::$facts ),
	array( 'This is a rehearsal copy: no screenshot is fetched here, so the guard does not ask for them.', '5. Met. The comparing fill runs only in the real run, at its first step.', 'The switch would clear the keys of 1 account that holds no record.', 14, array( array( 'yes' => false ) ) ) );
ready();
$GLOBALS['to_clear'] = new WP_Error( 'wpcpm_people_views_off', 'The site does not keep the students\' and mentors\' record yet, so the views were not written.' );
$dry_no_clear        = switch_run( array( 'dry' => true, 'yes' => true ) );
ck( 'the views\' count refused: no such line, the twelve alone', count( (array) part( $dry_no_clear, 'lines' ) ), 12 );

ready();
$GLOBALS['may_fetch'] = false;
$real_copy            = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'a real run on a copy that fetches no screenshot prints the same line before its first step', array_slice( (array) part( $real_copy, 'lines' ), 0, 2 ), array( 'This is a rehearsal copy: no screenshot is fetched here, so the guard does not ask for them.', 'Step 1, comparing with Airtable: done.' ) );

echo "\n=== run(): a resume asks again what may have changed ===\n";

/** A run killed right after step 5's work, its lock run out, the log and what was said emptied. */
function killed_at_five( $client ) {
	ready();
	$GLOBALS['kill_when'] = static function ( $entry ) { return 'write_stamps' === $entry[0]; };
	switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
	WPCPM_Lock::$held  = array();
	$GLOBALS['writes'] = array();
	$GLOBALS['said']   = array();
}

/** A resume's refusal, its steps and lines, the setting, how much of steps 5 to 7 it worked, and the steps stamped. */
function resumed( $answer ) {
	return array( said( part( $answer, 'refusal' ) ), part( $answer, 'steps' ), part( $answer, 'lines' ), WPCPM_People::on_site(), work_of( 5, write_kinds() ) + work_of( 6, write_kinds() ) + work_of( 7, write_kinds() ), stamped() );
}

$before_five = array( 'Step 1, comparing with Airtable: stamped before.', 'Step 2, the registrations of the freeze: stamped before.', 'Step 3, the emails marked as sent: stamped before.', 'Step 4, the views rebuilt: stamped before.' );
$at_five     = array( 1 => 'stamped before', 2 => 'stamped before', 3 => 'stamped before', 4 => 'stamped before', 5 => 'refused' );

killed_at_five( $client );
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
ck( 'killed at step 5, the freeze lifted, run again: step 5 refused wpcpm_people_switch_thawed, its sentence alone with no "run the command again" line, nothing after it run, the setting off',
	resumed( switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) ) ),
	array( array( 'wpcpm_people_switch_thawed', $thawed_line ), $at_five, array_merge( $before_five, array( $thawed_line ) ), false, 0, array( 1, 2, 3, 4 ) ) );

killed_at_five( $client );
$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => 1798419000, 'until' => 1798425000, 'by' => 3, 'moved' => 0 );
ck( 'the freeze lifted and taken again (people could save in the gap): the same refusal, nothing after it run',
	resumed( switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) ) ),
	array( array( 'wpcpm_people_switch_thawed', $thawed_line ), $at_five, array_merge( $before_five, array( $thawed_line ) ), false, 0, array( 1, 2, 3, 4 ) ) );

// A fill run after step 4: it rewrites the list view, so the views step 4 built are stale.
ready();
$GLOBALS['rehearsal'] = true;
switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client, 'stop_after' => 4 ) );
$GLOBALS['fill_runs'] = array( array( 'started' => (int) get_option( WPCPM_People_Switch::OPT_STEPS )[1]['at'] + 60, 'finished' => (int) get_option( WPCPM_People_Switch::OPT_STEPS )[1]['at'] + 200, 'groups' => array( 'students', 'mentors' ), 'complete' => true, 'short' => array(), 'written' => 0, 'unchanged' => 9, 'error' => '', 'skipped' => false ) );
$GLOBALS['writes']    = array();
ck( 'a fill started after step 1\'s stamp, then run again: step 5 refused wpcpm_people_switch_filled, its sentence alone, nothing after it run, the setting off',
	resumed( switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) ) ),
	array( array( 'wpcpm_people_switch_filled', $filled_line ), $at_five, array_merge( $before_five, array( $filled_line ) ), false, 0, array( 1, 2, 3, 4 ) ) );
$GLOBALS['fill_runs'][0]['started'] = (int) get_option( WPCPM_People_Switch::OPT_STEPS )[1]['at'] - 600;
$GLOBALS['writes']                  = array();
$before_one                         = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'a fill started before step 1\'s stamp, the same freeze and nothing changed: the resume runs on to step 7',
	array( part( $before_one, 'steps' ), WPCPM_People::on_site(), count( program_rows() ) ),
	array( array( 1 => 'stamped before', 2 => 'stamped before', 3 => 'stamped before', 4 => 'stamped before', 5 => 'done', 6 => 'done', 7 => 'done', 8 => 'refused' ), true, 1 ) );

// A track published between step 1 and step 7: the guard, asked again, refuses step 7.
$tracks_line = 'The students\' and mentors\' record was not moved: the track Track A was published after the last fill. Run wp wpcredits people_fill, then run the command again.';
ready();
$GLOBALS['guard_answers'] = array( true, new WP_Error( 'wpcpm_guard_tracks', $tracks_line ) );
$late_track               = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'a track published before step 7: step 7 refused with the guard\'s sentence and the usual next line; the setting never patched, no row, no stamp, no marker',
	array( said( part( $late_track, 'refusal' ) ), part( $late_track, 'steps' )[7] ?? null, array_slice( (array) part( $late_track, 'lines' ), -2 ), WPCPM_People::on_site(), in_array( 'patch:people_on_site=1', write_kinds(), true ), program_rows(), stamped(), array_key_exists( 'turning', (array) get_option( WPCPM_People_Switch::OPT_STEPS ) ) ),
	array( array( 'wpcpm_guard_tracks', $tracks_line ), 'refused', array( $tracks_line, $next_line ), false, false, array(), array( 1, 2, 3, 4, 5, 6 ), false ) );
ck( 'the guard was asked again with yes and step 1\'s stamped counts as the compare', WPCPM_People_Guard::$facts[1] ?? null, array( 'yes' => true, 'compared' => array( 'complete' => true, 'changed' => 0, 'new' => 0, 'gone' => 0 ) ) );

// The tests pinned at step 7 while the setting is off: a fill started between step 6's stamp and step 7 is refused there.
ready();
$GLOBALS['kill_when'] = static function ( $entry ) {
	$steps = (array) get_option( WPCPM_People_Switch::OPT_STEPS, array() );
	if ( 'option' === $entry[0] && isset( $steps[6] ) && empty( $GLOBALS['fill_runs'] ) ) {
		$GLOBALS['fill_runs'] = array( array( 'started' => time(), 'finished' => time() + 100, 'groups' => array( 'students', 'mentors' ), 'complete' => true, 'short' => array(), 'written' => 0, 'unchanged' => 9, 'error' => '', 'skipped' => false ) );
	}
	return false;
};
$late_fill = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'a fill started between step 6\'s stamp and step 7, writing nothing: step 7 refused wpcpm_people_switch_filled, its sentence alone; the setting never patched, no row',
	array( said( part( $late_fill, 'refusal' ) ), part( $late_fill, 'steps' )[7] ?? null, array_slice( (array) part( $late_fill, 'lines' ), -1 ), WPCPM_People::on_site(), in_array( 'patch:people_on_site=1', write_kinds(), true ), program_rows() ),
	array( array( 'wpcpm_people_switch_filled', $filled_line ), 'refused', array( $filled_line ), false, false, array() ) );

// The fill test reads the time the compare began, not step 1's stamp: a fill started in the seconds between the two is
// after the compare, and one started in the very second it began is taken as after it.
$fill_at = static function ( $started ) {
	return array( array( 'started' => $started, 'finished' => $started + 100, 'groups' => array( 'students', 'mentors' ), 'complete' => true, 'short' => array(), 'written' => 0, 'unchanged' => 9, 'error' => '', 'skipped' => false ) );
};
$window = array();
foreach ( array( 'between the compare and its stamp' => 5, 'in the second the compare began' => 0, 'the second before it began' => -1 ) as $window_label => $offset ) {
	ready();
	$GLOBALS['rehearsal'] = true;
	switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client, 'stop_after' => 4 ) );
	$all          = get_option( WPCPM_People_Switch::OPT_STEPS );
	$began        = (int) ( $all[1]['facts']['began'] ?? 0 );
	$all[1]['at'] = $began + 10; // A compare that took ten seconds to stamp.
	$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = $all;
	$GLOBALS['fill_runs']                               = $fill_at( $began + $offset );
	$window[ $window_label ]                            = part( switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) ), 'steps' )[5] ?? null;
}
ck( 'a fill started between the compare and its stamp, or in the second the compare began, refuses step 5; one the second before runs on',
	$window,
	array( 'between the compare and its stamp' => 'refused', 'in the second the compare began' => 'refused', 'the second before it began' => 'done' ) );

echo "\n=== run(): a setting already on is finished without the freeze ===\n";

foreach ( array( 'after the patch' => static function ( $entry ) { return 'patch' === $entry[0] && ! empty( $entry[1]['people_on_site'] ); }, 'after the row' => static function ( $entry ) { return 'extend' === $entry[0] && 'row' === ( $GLOBALS['writes'][ count( $GLOBALS['writes'] ) - 2 ][0] ?? '' ); } ) as $kill_label => $kill_point ) {
	ready();
	$GLOBALS['kill_when'] = $kill_point;
	switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
	WPCPM_Lock::$held = array();
	unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] ); // The settings screen shows the move made: somebody lifts the freeze.
	$GLOBALS['fill_runs'] = $fill_at( time() + 1 );       // And a fill ran, which the site now refuses: it is not asked.
	$finished             = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
	ck( 'killed inside step 7 ' . $kill_label . ', the freeze lifted, run again: step 7 finishes, one row, stamped, the marker gone, the setting on',
		array( part( $finished, 'steps' )[7] ?? null, count( program_rows() ), in_array( 7, stamped(), true ), array_key_exists( 'turning', (array) get_option( WPCPM_People_Switch::OPT_STEPS ) ), WPCPM_People::on_site() ),
		array( 'done', 1, true, false, true ) );
}

echo "\n=== run(): step 7 turns the setting on once ===\n";

/** A whole run killed where `$when` says, then run again: the rows to the site, step 7's stamp, the marker, the setting. */
function step_seven_killed( $client, callable $when ) {
	ready();
	$GLOBALS['kill_when'] = $when;
	$first                = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
	$marked               = array_key_exists( 'turning', (array) get_option( WPCPM_People_Switch::OPT_STEPS ) );
	WPCPM_Lock::$held     = array();
	switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
	return array( $first, $marked, count( program_rows() ), in_array( 7, stamped(), true ), array_key_exists( 'turning', (array) get_option( WPCPM_People_Switch::OPT_STEPS ) ), WPCPM_People::on_site() );
}

ck( 'killed after the marker and before the patch, then run again: one row, step 7 stamped, the marker gone, the setting on',
	step_seven_killed( $client, static function ( $entry ) { return 'option' === $entry[0] && array_key_exists( 'turning', (array) get_option( WPCPM_People_Switch::OPT_STEPS ) ) && ! WPCPM_People::on_site(); } ),
	array( 'killed', true, 1, true, false, true ) );
ck( 'killed after the patch and before the row: one row',
	step_seven_killed( $client, static function ( $entry ) { return 'patch' === $entry[0] && ! empty( $entry[1]['people_on_site'] ); } ),
	array( 'killed', true, 1, true, false, true ) );
ck( 'killed after the row and before the stamp: one row, never two',
	step_seven_killed( $client, static function ( $entry ) { return 'extend' === $entry[0] && 'row' === ( $GLOBALS['writes'][ count( $GLOBALS['writes'] ) - 2 ][0] ?? '' ); } ),
	array( 'killed', true, 1, true, false, true ) );

// A row of an earlier sitting, dated before the marker, is not this step's row.
ready();
$GLOBALS['posts'][90] = new WP_Post( array( 'ID' => 90, 'post_type' => WPCPM_Institution_Audit::POST_TYPE, 'post_status' => 'private', 'post_content' => $moved_message, 'post_date_gmt' => '2026-12-01 10:00:00' ) );
$GLOBALS['pmeta'][90] = array( WPCPM_Institution_Audit::META_PROGRAM => 'program', WPCPM_Institution_Audit::META_KIND => 'people_moved', WPCPM_Institution_Audit::META_DATA => array( 'to' => 'site' ), WPCPM_Institution_Audit::META_ACTOR => 3, WPCPM_Institution_Audit::META_GROUND => 'manager', WPCPM_Institution_Audit::META_EVIDENCE => 'live' );
$GLOBALS['kill_when'] = static function ( $entry ) { return 'patch' === $entry[0] && ! empty( $entry[1]['people_on_site'] ); };
switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
WPCPM_Lock::$held = array();
switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'a people_moved row of an earlier sitting, dated before the marker, does not stand for this one: the resume writes its own', count( program_rows() ), 2 );

ready();
$GLOBALS['ignore_patch'] = array( 'people_on_site' => true );
$not_on                  = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'the setting turned on and read back off: wpcpm_people_switch_setting with its sentence and the next line; no row, no stamp, no marker, the setting off',
	array( said( part( $not_on, 'refusal' ) ), array_slice( (array) part( $not_on, 'lines' ), -2 ), program_rows(), in_array( 7, stamped(), true ), array_key_exists( 'turning', (array) get_option( WPCPM_People_Switch::OPT_STEPS ) ), WPCPM_People::on_site() ),
	array( array( 'wpcpm_people_switch_setting', $setting_line ), array( $setting_line, $next_line ), array(), false, false, false ) );

ready();
$GLOBALS['refuse_row']   = true;
$GLOBALS['ignore_patch'] = array( 'people_on_site' => false );
$stuck_on                = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'the row refused and the setting not turned back off: the truth, wpcpm_people_history saying the site keeps the record now; the marker kept, no stamp, the setting on',
	array( said( part( $stuck_on, 'refusal' ) ), array_slice( (array) part( $stuck_on, 'lines' ), -2 ), program_rows(), in_array( 7, stamped(), true ), array_key_exists( 'turning', (array) get_option( WPCPM_People_Switch::OPT_STEPS ) ), WPCPM_People::on_site() ),
	array( array( 'wpcpm_people_history', $truth_line ), array( $truth_line, $next_line ), array(), false, true, true ) );
$GLOBALS['refuse_row']   = false;
$GLOBALS['ignore_patch'] = array();
WPCPM_Lock::$held        = array();
$written_now             = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'run again: step 7 writes the one row, is stamped, and the marker is taken out',
	array( part( $written_now, 'steps' )[7] ?? null, count( program_rows() ), in_array( 7, stamped(), true ), array_key_exists( 'turning', (array) get_option( WPCPM_People_Switch::OPT_STEPS ) ), WPCPM_People::on_site() ),
	array( 'done', 1, true, false, true ) );

echo "\n=== run(): what the person sees, as it happens ===\n";

ready();
$GLOBALS['say_in_log'] = true;
$said_run              = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'each line is said as it is ready: before the compare and before the rebuild that they take a while, each step\'s line after its stamp',
	array_values( array_filter( write_kinds(), static function ( $kind ) { return 0 === strpos( $kind, 'say:' ) || in_array( $kind, array( 'fill:compare', 'rebuild_all:switch', 'write_stamps:switch', 'row' ), true ); } ) ),
	array( 'say:' . $comparing, 'fill:compare', 'say:Step 1, comparing with Airtable: done.', 'say:Step 2, the registrations of the freeze: stamped before.', 'say:Step 3, the emails marked as sent: stamped before.', 'say:' . $rebuilding, 'rebuild_all:switch', 'say:Step 4, the views rebuilt: done.', 'say:Cleared: 2 accounts.', 'write_stamps:switch', 'say:Step 5, the accounts\' keys: done.', 'say:Step 6, the Airtable tools retired: done.', 'row', 'say:Step 7, the setting turned on: done.' ) );
ck( 'and the answer\'s lines are as they were: the refusal\'s sentence and the next line are left to the caller, not said',
	array( count( (array) part( $said_run, 'lines' ) ), array_slice( (array) part( $said_run, 'lines' ), -2 ) ),
	array( 10, array( $step_sentence, $next_line ) ) );

foreach ( array( 3 => 'Accounts\' stamps put right: 3.', 1 => 'Accounts\' stamp put right: 1.' ) as $put_right => $put_line ) {
	ready();
	$GLOBALS['stamps_answer'] = array( 'accounts' => 140, 'changed' => $put_right );
	$fives                    = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
	ck( 'step 5 changed ' . $put_right . ': its count on the line after step 5\'s', array_slice( (array) part( $fives, 'lines' ), 5, 2 ), array( 'Step 5, the accounts\' keys: done.', $put_line ) );
}

// With the setting off and no switch run, nothing of the switch runs on a page load: it hooks nothing.
$switch_calls = array();
foreach ( token_get_all( (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-people-switch.php' ) ) as $token ) {
	if ( is_array( $token ) && T_STRING === $token[0] && in_array( $token[1], array( 'add_action', 'add_filter', 'register_activation_hook', 'wp_schedule_event', 'wp_schedule_single_event' ), true ) ) {
		$switch_calls[] = $token[1];
	}
}
ck( 'the switch adds no hook and books nothing on a page load: its one booking is the way back\'s scan', $switch_calls, array( 'wp_schedule_event' ) );

echo "\n=== Step 2: the registrations of the freeze ===\n";

/*
 * The registrations' own classes, real, on the suite's post stand-ins, loaded here only: every check above ran with
 * them absent, where step 2 says it is not built. The enrollments' store, the tracks, the mail and the Airtable row's
 * columns are stood in as far as a registration made at the switch reaches them; the store refuses a key it ever
 * held, as the real one does, and counts every insert.
 */
function get_post( $id ) { return $GLOBALS['posts'][ (int) $id ] ?? null; }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['pmeta'][ $id ][ $k ] ); meta_logged( $id, $k ); return true; }
/** A post deleted for good, or put in the trash: kept, since nothing of the move ever does either. */
function wp_delete_post( $id, $force = false ) { $GLOBALS['deleted_posts'][] = (int) $id; unset( $GLOBALS['posts'][ (int) $id ] ); return true; }
function wp_trash_post( $id ) { $GLOBALS['deleted_posts'][] = (int) $id; return true; }
function wp_hash( $data ) { return md5( 'suite-salt|' . $data ); }
function wp_update_post( $a, $wp_error = false ) {
	$a = stripslashes_deep( (array) $a );
	if ( ! isset( $GLOBALS['posts'][ (int) $a['ID'] ] ) ) {
		return 0;
	}
	// Since eraser fix 7 a history row's words are written by an update, after the key that lists the row: a callable
	// that refuses the rows holding some words is handed the row as it would be with them, and refuses the update.
	if ( isset( $a['post_content'] ) && is_callable( $GLOBALS['refuse_row'] ?? null ) && call_user_func( $GLOBALS['refuse_row'], array_merge( get_object_vars( $GLOBALS['posts'][ (int) $a['ID'] ] ), $a ) ) ) {
		return $wp_error ? new WP_Error( 'db_update_error', 'Could not update post in the database.' ) : 0;
	}
	foreach ( $a as $k => $v ) {
		$GLOBALS['posts'][ (int) $a['ID'] ]->$k = $v;
	}
	return (int) $a['ID'];
}
function get_user_by( $field, $value ) { return false; }
function wp_cache_delete( $key, $group = '' ) { return true; }
function wp_specialchars_decode( $text, $quotes = 0 ) { return htmlspecialchars_decode( (string) $text, ENT_QUOTES ); }
/** Every email the site tries to send, by either door. */
function wp_mail( ...$args ) { $GLOBALS['mailed'][] = $args; return true; }

class WPCPM_Mail {
	public static function send_to( $address, $mail_id, $build ) {
		// The mail layer refuses the addresses a check names (`$GLOBALS['mail_refuse']`), and takes every other.
		if ( in_array( $address, (array) ( $GLOBALS['mail_refuse'] ?? array() ), true ) ) {
			return false;
		}
		$GLOBALS['mailed'][] = array( $address, $mail_id );
		logged( array( 'mail', $mail_id ) );
		return true;
	}
}
class WPCPM_Form_Guard {
	const MAIL_PER_DAY = 3;
	public static function claim_mail( $key, $limit, $address ) { return true; }
}
class WPCPM_Mail_Templates {
	public static function program_contact() { return ''; }
	public static function mail( $id, array $values, array $args = array() ) { return array(); }
}
class WPCPM_Enrollments {
	// What the way back reads of the store: its post type, both statuses and the key's meta, so it finds the records.
	const POST_TYPE    = 'wpcpm_enrollment';
	const ALL_STATUSES = array( 'private', 'wpcpm_removed' );
	const META_KEY     = '_wpcpm_enr_key';
	public static function insert( array $fields, $actor = 0, $ground = 'system', $source = '' ) {
		$GLOBALS['enr_inserts'][] = array( 'fields' => $fields, 'actor' => $actor, 'ground' => $ground, 'source' => $source );
		if ( is_callable( $GLOBALS['enr_during_insert'] ?? null ) ) {
			$during                       = $GLOBALS['enr_during_insert'];
			$GLOBALS['enr_during_insert'] = null;
			$during();
		}
		if ( isset( $GLOBALS['enr_refuse'][ strtolower( (string) $fields['email'] ) ] ) ) {
			// The refusal's code, as the suite sets it for the address; true is the one-current rule's.
			$code = $GLOBALS['enr_refuse'][ strtolower( (string) $fields['email'] ) ];

			return new WP_Error( true === $code ? 'wpcpm_enr_current' : (string) $code, 'This student already has a current enrollment. Close it first, or change its track.' );
		}
		if ( isset( $GLOBALS['enr'][ $fields['key'] ] ) ) {
			return new WP_Error( 'wpcpm_enr_exists', 'This enrollment key is already in use.' );
		}
		$id                               = 80000 + count( $GLOBALS['enr'] ) + 1;
		$GLOBALS['enr'][ $fields['key'] ] = array_merge( array( 'user_id' => 0, 'email' => '' ), $fields, array( 'post_id' => $id ) );
		// A request killed right after the store wrote the enrollment, before the registration names it.
		if ( (int) ( $GLOBALS['enr_kill_at'] ?? 0 ) === count( $GLOBALS['enr_inserts'] ) ) {
			throw new Killed( 'killed' );
		}
		return $id;
	}
	/**
	 * The real one's contract: a key nothing holds is `wpcpm_enr_unknown`; one already removed answers true and writes
	 * nothing; else the row is marked removed, nothing of it deleted. A check can refuse a key by a code of the real
	 * one's (`$GLOBALS['enr_remove_refuse']`): the person's lock held, or the history row refused.
	 */
	public static function remove( $key, $actor ) {
		$GLOBALS['enr_removes'][] = array( $key, $actor );
		if ( ! is_string( $key ) || ! isset( $GLOBALS['enr'][ $key ] ) ) {
			return new WP_Error( 'wpcpm_enr_unknown', 'There is no enrollment with that key.' );
		}
		if ( ! empty( $GLOBALS['enr'][ $key ]['removed'] ) ) {
			return true;
		}
		if ( isset( $GLOBALS['enr_remove_refuse'][ $key ] ) ) {
			return new WP_Error( (string) $GLOBALS['enr_remove_refuse'][ $key ], 'The store refused it.' );
		}
		$GLOBALS['enr'][ $key ]['removed'] = true;
		logged( array( 'remove', $key ) );
		return true;
	}
	public static function current_of( $user_id, $email = '' ): int {
		foreach ( $GLOBALS['enr'] as $row ) {
			$mine = (int) $user_id > 0 ? (int) $row['user_id'] === (int) $user_id : 0 === (int) $row['user_id'] && '' !== trim( (string) $email ) && strtolower( trim( (string) $row['email'] ) ) === strtolower( trim( (string) $email ) );
			if ( $mine && empty( $row['removed'] ) && WPCPM_Enrollment_States::is_current( $row['state'] ) ) {
				return (int) $row['post_id'];
			}
		}
		return 0;
	}
	// The person seen whole, as the store's own test reads one: for an address, one it holds with no account; else one
	// stored at it under any account; else one held by the account whose own address it is.
	public static function current_of_person( $user_id, $email = '', $except = 0 ): int {
		$address = strtolower( trim( (string) $email ) );
		$found   = (int) $user_id > 0 ? self::current_of( (int) $user_id ) : 0;
		if ( 0 !== $found || '' === $address ) {
			return $found;
		}
		$found = self::current_of( 0, $address );
		foreach ( 0 === $found ? $GLOBALS['enr'] : array() as $row ) {
			if ( strtolower( trim( (string) $row['email'] ) ) === $address && empty( $row['removed'] ) && WPCPM_Enrollment_States::is_current( $row['state'] ) ) {
				return (int) $row['post_id'];
			}
		}
		$account = 0 === $found ? get_user_by( 'email', $address ) : false;
		return is_object( $account ) && (int) $account->ID !== (int) $user_id ? self::current_of( (int) $account->ID ) : $found;
	}
	public static function find_by_key( $key, $with_removed = false ): int {
		foreach ( is_string( $key ) ? $GLOBALS['enr'] : array() as $row_key => $row ) {
			if ( $row_key === $key && ( $with_removed || empty( $row['removed'] ) ) ) {
				return (int) $row['post_id'];
			}
		}
		return 0;
	}
	public static function get( $post_id ): ?array {
		foreach ( $GLOBALS['enr'] as $row ) {
			if ( (int) $row['post_id'] === (int) $post_id ) {
				return array_merge( array( 'removed' => false ), $row );
			}
		}
		return null;
	}
}
class WPCPM_Enrollment_States {
	public static function is_current( $state ): bool { return in_array( $state, array( 'registered', 'enrolled', 'paused', 'pending' ), true ); }
}
class WPCPM_Tracks {
	public static function live() { return array( 'Developer Track' => array( 'key' => 'track-a', 'label' => 'Developer Track' ) ); }
}
class WPCPM_Mentors_Sync {
	public static function fields() { return array(); }
	public static function is_record_id( $value ) { return is_string( $value ) && 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', $value ); }
}
class WPCPM_Student_Airtable_Row {
	const ANSWERS = array( 'name' => 'student_record_name', 'email' => 'student_email' );
	public static function institution_links() { return array(); }
	public static function languages() { return array(); }
}

require_once __DIR__ . '/../includes/class-wpcpm-typed-text.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-keys.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-student-registration.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-student-registration-process.php';

/** A site ready for step 2: as `ready()`, step 3 stamped by hand, a rehearsal copy so a run can stop after step 2. */
function arrivals_world() {
	ready( array( 3 ) );
	$GLOBALS['rehearsal']         = true;
	$GLOBALS['enr']               = array();
	$GLOBALS['enr_inserts']       = array();
	$GLOBALS['enr_refuse']        = array();
	$GLOBALS['enr_kill_at']       = 0;
	$GLOBALS['enr_during_insert'] = null;
	$GLOBALS['mailed']            = array();
	// The freeze began an hour ago, so a registration stored now arrived inside it.
	$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ]['since'] = time() - HOUR_IN_SECONDS;
}

/** Move a registration's arrival to a time, as its post keeps it in UTC. */
function arrived_at( $id, $at ) {
	$GLOBALS['posts'][ $id ]->post_date_gmt = gmdate( 'Y-m-d H:i:s', $at );
	return $id;
}

/** A registration that arrived during the freeze, waiting, on the live track. */
function freeze_reg( $name, $address, array $signals = array() ) {
	return WPCPM_Student_Registration::store( array( 'name' => $name, 'email' => $address, 'track' => 'Developer Track' ), 'waiting', $signals, array() );
}

/** A run of the switch up to step 2. */
function to_two( $client, $stop = 2 ) {
	return switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client, 'stop_after' => $stop ) );
}

function reg_state_now( $id ) { return get_post_meta( $id, WPCPM_Student_Registration::META_STATE, true ); }
function reg_outcome_now( $id ) { return WPCPM_Student_Registration::outcome_of( get_post( $id ) ); }
function reg_key( $id ) { return (string) ( reg_outcome_now( $id )['enrollment'] ?? '' ); }

/** Step 2's stamped facts, or 'unstamped'. */
function step_two_facts() {
	$all = (array) get_option( WPCPM_People_Switch::OPT_STEPS, array() );
	return isset( $all[2]['facts'] ) ? $all[2]['facts'] : 'unstamped';
}

/** How often a lock was asked for and refused in the log. */
function refused_takes( $name ) {
	return count( array_keys( write_kinds(), 'take refused:' . $name, true ) );
}

$step_two_line = 'Step 2, the registrations of the freeze: done.';
$one_busy      = '1 registration was being changed elsewhere at that moment, so this step is not finished. A change that was cut short holds its place for five minutes at most.';
$two_busy      = '2 registrations were being changed elsewhere at that moment, so this step is not finished. A change that was cut short holds its place for five minutes at most.';
ck( 'the address\'s lock lasts 300 seconds, the five minutes the busy sentence names', WPCPM_Student_Registration::LOCK_TTL, 300 );

arrivals_world();
$reg_a = freeze_reg( 'Źdźbło Łąkowe', 'zdzblo@example.org' );
$reg_b = freeze_reg( 'الواحة الخضراء', 'wahat@example.org' );
$reg_c = freeze_reg( '架空 花子', 'kakuu.hanako@example.org' );
$three = to_two( $client );
ck( 'three registrations of the freeze: step 2 done, its one line after step 1\'s, nothing refused',
	array( part( $three, 'steps' ), part( $three, 'refusal' ), part( $three, 'lines' ) ),
	array( array( 1 => 'done', 2 => 'done' ), null, array( 'Step 1, comparing with Airtable: done.', $step_two_line ) ) );
ck( 'three inserts, oldest first: each at registered, held by its address, by the system (actor 0), source switch',
	array_map( static function ( $made ) { return array( $made['fields']['state'], $made['fields']['user_id'], $made['fields']['email'], $made['fields']['name'], $made['actor'], $made['ground'], $made['source'] ); }, $GLOBALS['enr_inserts'] ),
	array(
		array( 'registered', 0, 'zdzblo@example.org', 'Źdźbło Łąkowe', 0, 'system', 'switch' ),
		array( 'registered', 0, 'wahat@example.org', 'الواحة الخضراء', 0, 'system', 'switch' ),
		array( 'registered', 0, 'kakuu.hanako@example.org', '架空 花子', 0, 'system', 'switch' ),
	) );
ck( 'each registration written with its enrollment\'s key, no try left, and its mail left empty for the last step',
	array_map( static function ( $id ) { $o = reg_outcome_now( $id ); return array( reg_state_now( $id ), WPCPM_People_Keys::is_enrollment_key( $o['enrollment'] ?? '' ), array_key_exists( 'enrollment_try', $o ), $o['mail'] ); }, array( $reg_a, $reg_b, $reg_c ) ),
	array_fill( 0, 3, array( 'written', true, false, '' ) ) );
ck( 'step 2 stamped with the three keys by registration, the keys the inserts made, and nothing else',
	step_two_facts(),
	array( 'registrations' => array( $reg_a => $GLOBALS['enr_inserts'][0]['fields']['key'], $reg_b => $GLOBALS['enr_inserts'][1]['fields']['key'], $reg_c => $GLOBALS['enr_inserts'][2]['fields']['key'] ) ) );
ck( 'no email was sent, by wp_mail() or the plugin\'s mail', $GLOBALS['mailed'], array() );
$leak = json_encode( get_option( WPCPM_People_Switch::OPT_STEPS ), JSON_UNESCAPED_UNICODE ) . implode( "\n", (array) part( $three, 'lines' ) );
ck( 'no name and no address in the stamp or the lines', array( strpos( $leak, chr( 64 ) ), strpos( $leak, 'Źdźbło' ), strpos( $leak, '花子' ) ), array( false, false, false ) );
ck( 'the address\'s lock was taken and let go for each, as to_enrollment() takes it itself',
	array( count( array_filter( write_kinds(), static function ( $k ) { return 0 === strpos( $k, 'take:wpcpm_sreg_lock_' ); } ) ), count( array_filter( write_kinds(), static function ( $k ) { return 0 === strpos( $k, 'release:wpcpm_sreg_lock_' ); } ) ) ),
	array( 3, 3 ) );

// An address holding a current enrollment, an already of before the freeze (its email sent), and a held registration.
arrivals_world();
$GLOBALS['enr']['enrCURRENT00000001'] = array( 'key' => 'enrCURRENT00000001', 'user_id' => 0, 'email' => 'padure@example.org', 'state' => 'enrolled', 'post_id' => 79001 );
$before = WPCPM_Student_Registration::store( array( 'email' => 'vechi@example.org' ), 'already', array(), array() );
update_post_meta( $before, WPCPM_Student_Registration::META_OUTCOME, array( 'mail' => 'sent' ) );
$held   = freeze_reg( 'Ilse Gehalten', 'ilse.gehalten@example.org', array( WPCPM_Student_Registration_Process::SIGNAL_HELD ) );
$reg_d  = freeze_reg( 'Pădure Înaltă', 'padure@example.org' );
$reg_e  = freeze_reg( 'Ola Zwykła', 'ola.zwykla@example.org' );
to_two( $client );
ck( 'an address that holds a current enrollment: no insert for it, filed already with its mail empty, listed already, no email',
	array( array_column( array_column( $GLOBALS['enr_inserts'], 'fields' ), 'email' ), reg_state_now( $reg_d ), reg_outcome_now( $reg_d )['mail'], step_two_facts()['registrations'][ $reg_d ] ?? null, $GLOBALS['mailed'] ),
	array( array( 'ola.zwykla@example.org' ), 'already', '', 'already', array() ) );
ck( 'a registration held for an Administrator: not taken, still waiting, not in the facts; an already of before the freeze, its email sent, not listed',
	array( reg_state_now( $held ), step_two_facts() ),
	array( 'waiting', array( 'registrations' => array( $reg_d => 'already', $reg_e => reg_key( $reg_e ) ) ) ) );

// An insert the store refuses as current: the registration is filed already, its mail left for the last step, and the step is stamped all the same.
arrivals_world();
$reg_a = freeze_reg( 'Źdźbło Łąkowe', 'zdzblo@example.org' );
$reg_b = freeze_reg( 'الواحة الخضراء', 'wahat@example.org' );
$reg_c = freeze_reg( '架空 花子', 'kakuu.hanako@example.org' );
$GLOBALS['enr_refuse']['wahat@example.org'] = true;
$one_waits = to_two( $client );
ck( 'an insert refused as current for the second: it is filed already with its mail empty, listed already, the others made, and step 2 stamped',
	array( part( $one_waits, 'steps' ), reg_state_now( $reg_b ), reg_outcome_now( $reg_b )['mail'], step_two_facts() ),
	array( array( 1 => 'done', 2 => 'done' ), 'already', '', array( 'registrations' => array( $reg_a => reg_key( $reg_a ), $reg_b => 'already', $reg_c => reg_key( $reg_c ) ) ) ) );

// An insert the store could not write: the registration waits for the hourly run, and the step is stamped all the same.
arrivals_world();
$reg_a = freeze_reg( 'Źdźbło Łąkowe', 'zdzblo@example.org' );
$reg_b = freeze_reg( 'الواحة الخضراء', 'wahat@example.org' );
$reg_c = freeze_reg( '架空 花子', 'kakuu.hanako@example.org' );
$GLOBALS['enr_refuse']['wahat@example.org'] = 'wpcpm_enr_write';
$one_waits = to_two( $client );
ck( 'an insert the store could not write for the second: it is listed waiting, its try noted by its code, the others made, and step 2 stamped',
	array( part( $one_waits, 'steps' ), reg_state_now( $reg_b ), reg_outcome_now( $reg_b )['error'], step_two_facts() ),
	array( array( 1 => 'done', 2 => 'done' ), 'waiting', 'wpcpm_enr_write', array( 'registrations' => array( $reg_a => reg_key( $reg_a ), $reg_b => 'waiting', $reg_c => reg_key( $reg_c ) ) ) ) );

// The address's lock held elsewhere through both askings: no stamp; let go, the command run again finishes.
arrivals_world();
$reg_a = freeze_reg( 'Źdźbło Łąkowe', 'zdzblo@example.org' );
$reg_b = freeze_reg( 'الواحة الخضراء', 'wahat@example.org' );
$reg_c = freeze_reg( '架空 花子', 'kakuu.hanako@example.org' );
$lock_a = WPCPM_Student_Registration::lock_name( 'zdzblo@example.org' );
WPCPM_Lock::$held[ $lock_a ] = '1900000005';
$busy_two = to_two( $client );
ck( 'the first\'s address lock held through both askings: the other two made, the first still waiting, asked twice; refused wpcpm_people_switch_busy with its sentence and the usual next line; step 2 not stamped',
	array( said( part( $busy_two, 'refusal' ) ), part( $busy_two, 'steps' ), array_slice( (array) part( $busy_two, 'lines' ), -2 ), array( reg_state_now( $reg_a ), reg_state_now( $reg_b ), reg_state_now( $reg_c ) ), count( $GLOBALS['enr_inserts'] ), refused_takes( $lock_a ), stamped() ),
	array( array( 'wpcpm_people_switch_busy', $one_busy ), array( 1 => 'done', 2 => 'refused' ), array( $one_busy, $next_line ), array( 'waiting', 'written', 'written' ), 2, 2, array( 1, 3 ) ) );
unset( WPCPM_Lock::$held[ $lock_a ] );
$busy_again = to_two( $client );
ck( 'the lock let go and the command run again: the first made, insert() counted 3 over both runs, the facts with the three keys',
	array( part( $busy_again, 'steps' ), count( $GLOBALS['enr_inserts'] ), step_two_facts() ),
	array( array( 1 => 'stamped before', 2 => 'done' ), 3, array( 'registrations' => array( $reg_a => reg_key( $reg_a ), $reg_b => reg_key( $reg_b ), $reg_c => reg_key( $reg_c ) ) ) ) );

arrivals_world();
freeze_reg( 'Źdźbło Łąkowe', 'zdzblo@example.org' );
freeze_reg( 'الواحة الخضراء', 'wahat@example.org' );
WPCPM_Lock::$held[ WPCPM_Student_Registration::lock_name( 'zdzblo@example.org' ) ] = '1900000005';
WPCPM_Lock::$held[ WPCPM_Student_Registration::lock_name( 'wahat@example.org' ) ]  = '1900000007';
ck( 'two held: the plural', said( part( to_two( $client ), 'refusal' ) ), array( 'wpcpm_people_switch_busy', $two_busy ) );

arrivals_world();
$reg_a  = freeze_reg( 'Źdźbło Łąkowe', 'zdzblo@example.org' );
$lock_a = WPCPM_Student_Registration::lock_name( 'zdzblo@example.org' );
WPCPM_Lock::$held[ $lock_a ] = '1900000005';
// Let go by the other request between the two askings: the second asking makes it.
$GLOBALS['kill_when'] = static function ( $entry ) use ( $lock_a ) {
	if ( array( 'take refused', $lock_a ) === $entry ) {
		unset( WPCPM_Lock::$held[ $lock_a ] );
	}
	return false;
};
$second_ask = to_two( $client );
ck( 'a lock let go before the second asking: made then, step 2 stamped', array( part( $second_ask, 'steps' ), step_two_facts() ), array( array( 1 => 'done', 2 => 'done' ), array( 'registrations' => array( $reg_a => reg_key( $reg_a ) ) ) ) );

// Killed halfway, then run again: nobody is made twice.
arrivals_world();
$reg_a = freeze_reg( 'Źdźbło Łąkowe', 'zdzblo@example.org' );
$reg_b = freeze_reg( 'الواحة الخضراء', 'wahat@example.org' );
$reg_c = freeze_reg( '架空 花子', 'kakuu.hanako@example.org' );
$GLOBALS['enr_kill_at'] = 2;
$killed_two             = to_two( $client );
$kept_try               = (string) ( reg_outcome_now( $reg_b )['enrollment_try'] ?? '' );
$first_run              = array( $killed_two, stamped(), reg_state_now( $reg_b ), WPCPM_Lock::$held );
$resumed_two            = to_two( $client );
ck( 'killed inside the second registration\'s insert, after the store wrote it: step 2 unstamped, the second waiting with its try, every lock let go',
	$first_run, array( 'killed', array( 1, 3 ), 'waiting', array() ) );
ck( 'run again: the second takes its own enrollment by the try, the third is made, insert() counted 3 over both runs, the facts list all three',
	array( part( $resumed_two, 'steps' ), count( $GLOBALS['enr_inserts'] ), reg_key( $reg_b ) === $kept_try, step_two_facts() ),
	array( array( 1 => 'stamped before', 2 => 'done' ), 3, true, array( 'registrations' => array( $reg_a => reg_key( $reg_a ), $reg_b => $kept_try, $reg_c => reg_key( $reg_c ) ) ) ) );

arrivals_world();
$reg_a = freeze_reg( 'Źdźbło Łąkowe', 'zdzblo@example.org' );
$reg_b = freeze_reg( 'الواحة الخضراء', 'wahat@example.org' );
$reg_c = freeze_reg( '架空 花子', 'kakuu.hanako@example.org' );
$GLOBALS['kill_before'] = static function ( $name, $value ) {
	return WPCPM_People_Switch::OPT_STEPS === $name && isset( $value[2] ) && ! isset( get_option( WPCPM_People_Switch::OPT_STEPS, array() )[2] );
};
$before_stamp = to_two( $client );
$made_first   = array( $before_stamp, count( $GLOBALS['enr_inserts'] ), stamped() );
WPCPM_Lock::$held = array();
$after_stamp      = to_two( $client );
ck( 'killed after all three were made and before the stamp, then run again: insert() counted 3 over both runs, the facts list all three',
	array( $made_first, part( $after_stamp, 'steps' ), count( $GLOBALS['enr_inserts'] ), step_two_facts() ),
	array( array( 'killed', 3, array( 1, 3 ) ), array( 1 => 'stamped before', 2 => 'done' ), 3, array( 'registrations' => array( $reg_a => reg_key( $reg_a ), $reg_b => reg_key( $reg_b ), $reg_c => reg_key( $reg_c ) ) ) ) );

// The freeze: lifted and taken again after step 1, step 2 refuses; a resume inside the same freeze runs.
arrivals_world();
$reg_a = freeze_reg( 'Źdźbło Łąkowe', 'zdzblo@example.org' );
to_two( $client, 1 );
$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => 1798419000, 'until' => 1798425000, 'by' => 3, 'moved' => 0 );
$thawed_two = to_two( $client );
ck( 'the freeze lifted and taken again after step 1: step 2 refused wpcpm_people_switch_thawed, its sentence alone, no registration made',
	array( said( part( $thawed_two, 'refusal' ) ), part( $thawed_two, 'steps' ), array_slice( (array) part( $thawed_two, 'lines' ), -1 ), count( $GLOBALS['enr_inserts'] ), reg_state_now( $reg_a ), stamped() ),
	array( array( 'wpcpm_people_switch_thawed', $thawed_line ), array( 1 => 'stamped before', 2 => 'refused' ), array( $thawed_line ), 0, 'waiting', array( 1, 3 ) ) );

arrivals_world();
$reg_a = freeze_reg( 'Źdźbło Łąkowe', 'zdzblo@example.org' );
to_two( $client, 1 );
$same_freeze = to_two( $client );
ck( 'a resume inside the same freeze: step 2 runs and makes the registration',
	array( part( $same_freeze, 'steps' ), reg_state_now( $reg_a ), count( $GLOBALS['enr_inserts'] ) ),
	array( array( 1 => 'stamped before', 2 => 'done' ), 'written', 1 ) );

arrivals_world();
$reg_a = freeze_reg( 'Źdźbło Łąkowe', 'zdzblo@example.org' );
$reg_b = freeze_reg( 'الواحة الخضراء', 'wahat@example.org' );
$GLOBALS['enr_during_insert'] = static function () { unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] ); };
$lifted_inside = to_two( $client );
ck( 'the freeze lifted while step 2 works: refused wpcpm_people_switch_thawed, the registration after it left waiting, no stamp',
	array( said( part( $lifted_inside, 'refusal' ) ), reg_state_now( $reg_a ), reg_state_now( $reg_b ), count( $GLOBALS['enr_inserts'] ), stamped() ),
	array( array( 'wpcpm_people_switch_thawed', $thawed_line ), 'written', 'waiting', 1, array( 1, 3 ) ) );

// The switch's lock taken over by another run after the first registration: this run stops there.
arrivals_world();
$reg_a  = freeze_reg( 'Źdźbło Łąkowe', 'zdzblo@example.org' );
$reg_b  = freeze_reg( 'الواحة الخضراء', 'wahat@example.org' );
$reg_c  = freeze_reg( '架空 花子', 'kakuu.hanako@example.org' );
$lock_a = WPCPM_Student_Registration::lock_name( 'zdzblo@example.org' );
$GLOBALS['kill_when'] = static function ( $entry ) use ( $lock_a ) {
	if ( array( 'release', $lock_a ) === $entry ) {
		WPCPM_Lock::$held['wpcpm_people_switch'] = '1900099999';
	}
	return false;
};
$taken_over = to_two( $client );
ck( 'the switch\'s lock taken over after the first registration: the running refusal, step 2 not stamped, the two after it not made',
	array( said( part( $taken_over, 'refusal' ) )[0] ?? null, part( $taken_over, 'steps' ), stamped(), array( reg_state_now( $reg_a ), reg_state_now( $reg_b ), reg_state_now( $reg_c ) ), count( $GLOBALS['enr_inserts'] ) ),
	array( 'wpcpm_people_switch_running', array( 1 => 'done', 2 => 'refused' ), array( 1, 3 ), array( 'written', 'waiting', 'waiting' ), 1 ) );
WPCPM_Lock::$held = array(); // The other run ended.
$after_taken = to_two( $client );
ck( 'a later run finishes: insert() counted 3 over both runs, every registration listed with its key',
	array( part( $after_taken, 'steps' ), count( $GLOBALS['enr_inserts'] ), step_two_facts() ),
	array( array( 1 => 'stamped before', 2 => 'done' ), 3, array( 'registrations' => array( $reg_a => reg_key( $reg_a ), $reg_b => reg_key( $reg_b ), $reg_c => reg_key( $reg_c ) ) ) ) );

// A registration written to Airtable before the freeze, and one with no address, beside the three.
arrivals_world();
$airtable = arrived_at( freeze_reg( 'Mira Dawniej', 'mira.dawniej@example.org' ), time() - 30 * 86400 );
WPCPM_Student_Registration::set_state( $airtable, WPCPM_Student_Registration::STATE_WRITTEN, array( 'record' => 'recAIRTABLE0000001' ) );
$reg_a     = freeze_reg( 'Źdźbło Łąkowe', 'zdzblo@example.org' );
$no_address = freeze_reg( 'Bez Adresu', '' );
$reg_b     = freeze_reg( 'الواحة الخضراء', 'wahat@example.org' );
$reg_c     = freeze_reg( '架空 花子', 'kakuu.hanako@example.org' );
$beside    = to_two( $client );
ck( 'a registration written to Airtable before the freeze is not listed; one with no address is passed over and listed waiting; step 2 stamped and nothing says start over',
	array( part( $beside, 'steps' ), part( $beside, 'refusal' ), part( $beside, 'lines' ), reg_state_now( $no_address ), count( $GLOBALS['enr_inserts'] ), step_two_facts() ),
	array( array( 1 => 'done', 2 => 'done' ), null, array( 'Step 1, comparing with Airtable: done.', $step_two_line ), 'waiting', 3, array( 'registrations' => array( $reg_a => reg_key( $reg_a ), $no_address => 'waiting', $reg_b => reg_key( $reg_b ), $reg_c => reg_key( $reg_c ) ) ) ) );

// Registered already, its mail empty: listed only when it arrived inside this freeze.
arrivals_world();
$since_now = (int) $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ]['since'];
$long_ago  = arrived_at( WPCPM_Student_Registration::store( array( 'name' => 'Ewa Dawna', 'email' => 'ewa.dawna@example.org' ), 'already', array(), array() ), $since_now - 86400 );
$inside    = arrived_at( WPCPM_Student_Registration::store( array( 'name' => 'Ewa Nowa', 'email' => 'ewa.nowa@example.org' ), 'already', array(), array() ), $since_now + 60 );
$bounded   = to_two( $client );
$bound_out = json_encode( array( get_option( WPCPM_People_Switch::OPT_STEPS ), part( $bounded, 'lines' ) ), JSON_UNESCAPED_UNICODE );
ck( 'registered already with its mail empty: one that arrived a day before the freeze is not listed, one that arrived inside it is; the stamp and the lines hold no name and no address',
	array( step_two_facts(), strpos( $bound_out, 'Ewa' ), strpos( $bound_out, chr( 64 ) ) ),
	array( array( 'registrations' => array( $inside => 'already' ) ), false, false ) );

echo "\n=== A setting already on: only step 7 goes without the freeze and the fill ===\n";

/** Step 1 stamped with its freeze and compare time, the steps from 2 to before `$n` by hand, the setting on. */
function stamped_up_to( $n, $frozen ) {
	ready( array(), array( 'people_on_site' => true ) );
	$steps    = by_hand( $n > 2 ? range( 2, $n - 1 ) : array() );
	$steps[1] = array( 'at' => 1798416500, 'by' => 3, 'facts' => array( 'complete' => true, 'changed' => 0, 'new' => 0, 'gone' => 0, 'seconds' => 1, 'since' => 1798416300, 'began' => 1798416400 ) );
	ksort( $steps );
	$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = $steps;
	if ( ! $frozen ) {
		unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
	}
}

$no_freeze = array();
$late_fill = array();
foreach ( array( 2, 3, 4, 5, 6, 7 ) as $n ) {
	stamped_up_to( $n, false );
	$thawed_answer   = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
	$no_freeze[ $n ] = ( part( $thawed_answer, 'refusal' ) instanceof WP_Error ? part( $thawed_answer, 'refusal' )->get_error_code() : 'none' ) . ' at ' . array_search( 'refused', (array) part( $thawed_answer, 'steps' ), true );
	if ( $n >= 4 ) {
		stamped_up_to( $n, true );
		$GLOBALS['fill_runs'] = array( array( 'started' => 1798416450, 'finished' => 1798416550, 'groups' => array( 'students', 'mentors' ), 'complete' => true, 'short' => array(), 'written' => 0, 'unchanged' => 9, 'error' => '', 'skipped' => false ) );
		$filled_answer        = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
		$late_fill[ $n ]      = array_search( 'refused', (array) part( $filled_answer, 'steps' ), true ) . ' ' . ( part( $filled_answer, 'refusal' ) instanceof WP_Error ? part( $filled_answer, 'refusal' )->get_error_code() : '' );
	}
}
ck( 'the setting on and the freeze lifted: steps 2 to 6 each refuse wpcpm_people_switch_thawed at their own step; step 7 finishes, and only step 8 refuses',
	$no_freeze,
	array( 2 => 'wpcpm_people_switch_thawed at 2', 3 => 'wpcpm_people_switch_thawed at 3', 4 => 'wpcpm_people_switch_thawed at 4', 5 => 'wpcpm_people_switch_thawed at 5', 6 => 'wpcpm_people_switch_thawed at 6', 7 => 'wpcpm_people_switch_step at 8' ) );
ck( 'the setting on, frozen, a fill started after the compare: steps 4 to 6 each refuse wpcpm_people_switch_filled; step 7 finishes',
	$late_fill,
	array( 4 => '4 wpcpm_people_switch_filled', 5 => '5 wpcpm_people_switch_filled', 6 => '6 wpcpm_people_switch_filled', 7 => '8 wpcpm_people_switch_step' ) );

// Nothing but the switch's run reaches step 2: its worker is private, called from step() alone, which run() alone calls.
$includes_naming = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ) . '/includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( 'php' === $file->getExtension() && preg_match_all( '/\barrivals\s*\(/', (string) file_get_contents( $file->getPathname() ) ) > 0 ) {
		$includes_naming[] = str_replace( dirname( __DIR__ ) . '/', '', $file->getPathname() );
	}
}
$switch_source = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-people-switch.php' );
preg_match_all( '/(function|self::)\s*arrivals\s*\(/', $switch_source, $named );
preg_match_all( '/self::step\s*\(/', $switch_source, $stepped );
sort( $named[1] );
$worker = method_exists( 'WPCPM_People_Switch', 'arrivals' ) ? new ReflectionMethod( 'WPCPM_People_Switch', 'arrivals' ) : null;
ck( 'step 2\'s worker is private, defined once and called once, from step(), which only run() calls; no other file under includes/ names it',
	array( null !== $worker && $worker->isPrivate(),$named[1], count( $stepped[0] ), $includes_naming ),
	array( true, array( 'function', 'self::' ), 1, array( 'includes/modules/class-wpcpm-people-switch.php' ) ) );

echo "\n=== abandon(): the sitting undone ===\n";

$late_sentence   = 'The site keeps the record now. To go back, untick the setting: see the way back.';
$not_off_line    = 'The setting could not be turned off, so nothing was abandoned. Try again in a while.';
$nothing_line    = 'There is no sitting to abandon. Nothing was changed.';
// Every sitting below is abandoned after step 4, which filed every school's roster by the enrollments' keys: the last
// line says to run the students sync. Before step 4 it is the freeze's sentence alone (`$abandoned_before_four`).
$abandoned_before_four       = 'The sitting was abandoned and the freeze is lifted.';
$abandoned_plain_before_four = 'The sitting was abandoned.';
$abandoned_line              = 'The sitting was abandoned and the freeze is lifted. ' . SYNC_SENTENCE;
$abandoned_plain             = 'The sitting was abandoned. ' . SYNC_SENTENCE;
$lift_message    = 'The freeze was lifted.';
$back_message    = 'The students\' and mentors\' record went back to Airtable.';
$gone_message    = 'The move was abandoned.';
$already_mail    = 'student-registration-already';
$begun_sentence  = 'An abandon of this sitting was begun and is not finished. Run the command again with --abandon to finish it. Nothing was changed.';
$open_sentence   = 'The site keeps the record and the freeze was lifted, so the record may have changed since. This sitting can no longer be abandoned. Run the switch again to finish it. Then, to go back, untick the setting: see the way back.';
$one_busy_left   = '1 registration was being changed elsewhere at that moment, so the abandon is not finished. A change that was cut short holds its place for five minutes at most. Run the command again with --abandon to finish it.';
$two_busy_left   = '2 registrations were being changed elsewhere at that moment, so the abandon is not finished. A change that was cut short holds its place for five minutes at most. Run the command again with --abandon to finish it.';
$back_unfinished = 'A way back was cut short and is not finished. Finish it with wp wpcredits setting set people_on_site off, then run this again.';

/** A row of the program's history as an Administrator's (account 3), live: its kind, data and message. */
function program_row( $kind, array $data, $message, $actor = 3 ) {
	return array( 'kind' => $kind, 'ground' => $actor > 0 ? 'manager' : 'system', 'evidence' => 'live', 'actor' => $actor, 'data' => $data, 'message' => $message );
}

/**
 * A sitting stopped after a step, on a rehearsal copy: the freeze's registrations given (a name => its address), stored
 * in that order before the switch ran, and the addresses that hold a current enrollment already, whose registrations
 * step 2 so files as registered already. The log, what was said and the mail are emptied after the run.
 *
 * @return int[] The registrations' post IDs, in the order given.
 */
function sitting( $client, array $people, $stop = 6, array $current = array() ) {
	arrivals_world();
	$GLOBALS['enr_removes']       = array();
	$GLOBALS['enr_remove_refuse'] = array();
	$GLOBALS['mail_refuse']       = array();
	$GLOBALS['deleted_posts']     = array();
	$GLOBALS['log_meta']          = false;
	foreach ( array_values( $current ) as $n => $address ) {
		$key                    = 'enrCURRENT' . str_pad( (string) ( $n + 1 ), 7, '0', STR_PAD_LEFT );
		$GLOBALS['enr'][ $key ] = array( 'key' => $key, 'user_id' => 0, 'email' => $address, 'state' => 'enrolled', 'post_id' => 79001 + $n, 'mailed' => array( 'enrollment-welcome' => array( 'at' => 1798000000, 'by' => 'before' ) ) );
	}
	$ids = array();
	foreach ( $people as $name => $address ) {
		$ids[] = freeze_reg( $name, $address );
	}
	switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client, 'stop_after' => $stop ) );
	WPCPM_Lock::$held  = array();
	$GLOBALS['writes'] = array();
	$GLOBALS['said']   = array();
	$GLOBALS['mailed'] = array();
	return $ids;
}

/** The sitting above, then the switch run on and killed inside its seventh step where `$when` says: the setting on, the step not stamped. */
function sitting_killed_at_seven( $client, array $people, array $current, callable $when ) {
	$ids                  = sitting( $client, $people, 6, $current );
	$GLOBALS['kill_when'] = $when;
	switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
	$GLOBALS['kill_when'] = null;
	WPCPM_Lock::$held     = array();
	$GLOBALS['writes']    = array();
	$GLOBALS['said']      = array();
	$GLOBALS['mailed']    = array();
	return $ids;
}

/** One abandon, as an account; what it answered, 'killed' when the process was killed, or 'missing'. */
function abandon_run( $actor = 3 ) {
	if ( ! method_exists( 'WPCPM_People_Switch', 'abandon' ) ) {
		return 'missing';
	}
	try {
		return WPCPM_People_Switch::abandon(
			array(
				'actor' => $actor,
				'say'   => static function ( $line ) {
					$GLOBALS['said'][] = $line;
				},
			)
		);
	} catch ( Killed $killed ) {
		unset( $killed );
		return 'killed';
	}
}

/** The log as the parts of an abandon, in order; the lock's holds and the address's locks left out. */
function abandon_order() {
	$out = array();
	foreach ( write_kinds() as $kind ) {
		if ( 'take:wpcpm_people_switch' === $kind ) {
			$out[] = 'lock';
		} elseif ( 'release:wpcpm_people_switch' === $kind ) {
			$out[] = 'unlock';
		} elseif ( 'option:wpcpm_people_switch_steps' === $kind ) {
			$out[] = 'steps';
		} elseif ( 'patch:people_on_site=0' === $kind ) {
			$out[] = 'setting off';
		} elseif ( 'patch:people_on_site=1' === $kind ) {
			$out[] = 'setting on';
		} elseif ( 'patch:checker_skip_airtable=0' === $kind ) {
			$out[] = 'checker back';
		} elseif ( 'schedule:wpcpm_duplicates_scan' === $kind ) {
			$out[] = 'scan back';
		} elseif ( 0 === strpos( $kind, 'remove:' ) ) {
			$out[] = 'removed';
		} elseif ( 0 === strpos( $kind, 'meta:' ) && false !== strpos( $kind, WPCPM_Student_Registration::META_STATE ) ) {
			$out[] = 'waiting';
		} elseif ( 'option:wpcpm_people_freeze' === $kind ) {
			$out[] = 'freeze';
		} elseif ( 'row' === $kind ) {
			$out[] = 'row';
		} elseif ( 0 === strpos( $kind, 'mail:' ) ) {
			$out[] = 'mail';
		}
	}
	return $out;
}

/** How the store's rows differ from an earlier copy of them: key => the fields that changed; and how many rows there are. */
function store_changes( array $before ) {
	$changed = array();
	foreach ( $GLOBALS['enr'] as $key => $row ) {
		$was = $before[ $key ] ?? array();
		$now = array();
		foreach ( $row as $field => $value ) {
			if ( ! array_key_exists( $field, $was ) || $was[ $field ] !== $value ) {
				$now[ $field ] = $value;
			}
		}
		if ( array() !== $now || count( $row ) !== count( $was ) ) {
			$changed[ $key ] = $now;
		}
	}
	return array( $changed, count( $GLOBALS['enr'] ) - count( $before ) );
}

$three_people = array( 'Źdźbło Łąkowe' => 'zdzblo@example.org', 'الواحة الخضراء' => 'wahat@example.org', 'Pădure Înaltă' => 'padure@example.org' );
$four_lines   = array( 'Enrollments removed: 2.', 'Registrations back to waiting: 2.', 'Registered already email sent: 1.', $abandoned_line );
$lift_row     = program_row( 'people_frozen', array( 'state' => 'off', 'until' => 1798423200, 'why' => 'abandon' ), $lift_message );

// Steps 1 to 6 made: two registrations made into enrollments, one filed as registered already with nothing sent.
list( $ab_a, $ab_b, $ab_d ) = sitting( $client, $three_people, 6, array( 'padure@example.org' ) );
$key_a               = reg_key( $ab_a );
$key_b               = reg_key( $ab_b );
$store_before        = $GLOBALS['enr'];
$GLOBALS['log_meta'] = true;
$whole               = abandon_run();
$GLOBALS['log_meta'] = false;
ck( 'steps 1 to 6 made, two registrations made into enrollments and one filed already: it answers what it did, and says each line as it goes',
	array( part( $whole, 'abandoned' ), part( $whole, 'removed' ), part( $whole, 'waiting' ), part( $whole, 'sent' ), part( $whole, 'passed' ), part( $whole, 'lifted' ), part( $whole, 'lines' ), $GLOBALS['said'] ),
	array( true, 2, 2, 1, array(), true, $four_lines, $four_lines ) );
ck( 'the two values step 6 changed are as they were before it: the checker reads Airtable, the scan is on the clock at its kept time',
	array( WPCPM_Settings::get()['checker_skip_airtable'], $GLOBALS['cron'] ),
	array( false, array( 'wpcpm_duplicates_scan' => array( 'at' => $GLOBALS['scan_at'], 'every' => 'wpcpm_three_hours' ) ) ) );
ck( 'both enrollments are removed by their keys, as the account that abandons, and marked so with nothing else of them changed; no other enrollment is touched, none is deleted',
	array( $GLOBALS['enr_removes'], store_changes( $store_before ), $GLOBALS['deleted_posts'] ),
	array( array( array( $key_a, 3 ), array( $key_b, 3 ) ), array( array( $key_a => array( 'removed' => true ), $key_b => array( 'removed' => true ) ), 0 ), array() ) );
ck( 'both registrations wait again, their outcome saying they went back and naming no enrollment; the one filed already stays filed, and is told',
	array( reg_state_now( $ab_a ), reg_state_now( $ab_b ), get_post_meta( $ab_a, WPCPM_Student_Registration::META_OUTCOME, true ), get_post_meta( $ab_b, WPCPM_Student_Registration::META_OUTCOME, true ), reg_state_now( $ab_d ), reg_outcome_now( $ab_d )['mail'] ),
	array( 'waiting', 'waiting', array( 'back' => true ), array( 'back' => true ), 'already', 'sent' ) );
ck( 'the freeze is lifted as an abandon, one email went, the registered already one to the address so filed, and the history holds the lift and then one row of the abandon',
	array( WPCPM_People_Freeze::holds(), $GLOBALS['mailed'], program_rows() ),
	array( false, array( array( 'padure@example.org', $already_mail ) ), array( $lift_row, program_row( 'people_moved', array( 'abandoned' => true ), $gone_message ) ) ) );
ck( 'the steps\' option is gone, and the lock is let go', array( array_key_exists( WPCPM_People_Switch::OPT_STEPS, $GLOBALS['opts'] ), WPCPM_Lock::$held ), array( false, array() ) );
ck( 'in this order: its marker, the checker\'s setting and the scan, each enrollment removed and then its registration put back, the freeze and its row, the email, the row of the abandon last, then the steps deleted',
	abandon_order(),
	array( 'lock', 'steps', 'checker back', 'scan back', 'removed', 'waiting', 'removed', 'waiting', 'freeze', 'row', 'mail', 'row', 'steps', 'unlock' ) );
ck( 'the lock is held on after each registration and after each email', count( array_keys( write_kinds(), 'extend:wpcpm_people_switch', true ) ), 3 );
$whole_said = json_encode( array( part( $whole, 'lines' ), program_rows() ), JSON_UNESCAPED_UNICODE );
ck( 'no line and no row holds a name, an address or a key', array( strpos( $whole_said, chr( 64 ) ), strpos( $whole_said, 'Łąkowe' ), strpos( $whole_said, 'Pădure' ), strpos( $whole_said, $key_a ) ), array( false, false, false, false ) );

// With no account given the rows are the system's, and so is the removal.
list( $ab_a ) = sitting( $client, array( 'Źdźbło Łąkowe' => 'zdzblo@example.org' ) );
$key_a        = reg_key( $ab_a );
$by_system    = abandon_run( 0 );
ck( 'with no account the lift, the row of the abandon and the removal are the system\'s; one enrollment, one registration: the singular',
	array( array_column( program_rows(), 'ground' ), array_column( program_rows(), 'actor' ), $GLOBALS['enr_removes'], array_slice( (array) part( $by_system, 'lines' ), 0, 3 ) ),
	array( array( 'system', 'system' ), array( 0, 0 ), array( array( $key_a, 0 ) ), array( 'Enrollment removed: 1.', 'Registration back to waiting: 1.', 'Registered already emails sent: 0.' ) ) );

// Stopped before step 4 (step 3 is stamped by hand in this world, so the run stops after step 2): no school's roster
// was written by the enrollments' keys, so the last line is as it was.
list( $ab_a )    = sitting( $client, array( 'Źdźbło Łąkowe' => 'zdzblo@example.org' ), 2 );
$stamped_three   = array_keys( WPCPM_People_Switch::steps() );
$before_four     = abandon_run();
ck( 'abandoned after step 3, before step 4: the last line is the freeze\'s sentence alone, byte for byte as before',
	array( $stamped_three, part( $before_four, 'abandoned' ), array_slice( (array) part( $before_four, 'lines' ), -1 ), array_slice( $GLOBALS['said'], -1 ) ),
	array( array( 1, 2, 3 ), true, array( $abandoned_before_four ), array( $abandoned_before_four ) ) );

// Stopped after step 4: every school's roster is filed by the enrollments' keys until the next students sync.
list( $ab_a )  = sitting( $client, array( 'Źdźbło Łąkowe' => 'zdzblo@example.org' ), 4 );
$stamped_four  = array_keys( WPCPM_People_Switch::steps() );
$after_four    = abandon_run();
ck( 'abandoned after step 4: the last line says the sitting was abandoned and the freeze lifted, then to run the students sync now',
	array( $stamped_four, part( $after_four, 'abandoned' ), array_slice( (array) part( $after_four, 'lines' ), -1 ), array_slice( $GLOBALS['said'], -1 ) ),
	array( array( 1, 2, 3, 4 ), true, array( 'The sitting was abandoned and the freeze is lifted. Run the students sync now, so that the schools\' rosters follow Airtable again.' ), array( 'The sitting was abandoned and the freeze is lifted. Run the students sync now, so that the schools\' rosters follow Airtable again.' ) ) );

// Step 4 killed after one school's roster and before its stamp: that roster is filed by the enrollments' keys, and
// step 4 is not stamped.
list( $ab_a )             = sitting( $client, array( 'Źdźbło Łąkowe' => 'zdzblo@example.org' ), 2 );
$GLOBALS['views_rosters'] = array( 'wpcpm_roster_recSCHOOLB0000001', 'wpcpm_roster_recSCHOOLC0000001' );
$GLOBALS['kill_when']     = static function ( $entry ) {
	return array( 'option', 'wpcpm_roster_recSCHOOLB0000001' ) === $entry;
};
$cut_four                 = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
$cut_four_state           = array( $cut_four, array_keys( WPCPM_People_Switch::steps() ), array_key_exists( 'wpcpm_roster_recSCHOOLB0000001', $GLOBALS['opts'] ), array_key_exists( 'wpcpm_roster_recSCHOOLC0000001', $GLOBALS['opts'] ) );
unset( $GLOBALS['views_rosters'] );
$GLOBALS['kill_when']     = null;
WPCPM_Lock::$held         = array();
$GLOBALS['said']          = array();
$after_cut_four           = abandon_run();
ck( 'step 4 killed after one school\'s roster, not stamped: the abandon\'s last line says the sitting was abandoned and the freeze lifted, then to run the students sync now',
	array( $cut_four_state, part( $after_cut_four, 'abandoned' ), array_slice( (array) part( $after_cut_four, 'lines' ), -1 ), array_slice( $GLOBALS['said'], -1 ), get_option( WPCPM_People_Switch::OPT_STEPS, 'gone' ) ),
	array( array( 'killed', array( 1, 2, 3 ), true, false ), true, array( $abandoned_line ), array( $abandoned_line ), 'gone' ) );

echo "\n=== abandon(): too late, nothing to abandon, the lock ===\n";

ready( array( 1, 2, 3, 4, 5, 6, 7 ), array( 'people_on_site' => true, 'checker_skip_airtable' => true ) );
$late = abandon_run();
ck( 'step 7 stamped: wpcpm_people_abandon_late with its sentence, and nothing written: the steps, the setting and the freeze as they were, no row',
	array( said( $late ), write_kinds(), stamped(), WPCPM_People::on_site(), WPCPM_People_Freeze::holds(), program_rows() ),
	array( array( 'wpcpm_people_abandon_late', $late_sentence ), array( 'take:wpcpm_people_switch', 'release:wpcpm_people_switch' ), array( 1, 2, 3, 4, 5, 6, 7 ), true, true, array() ) );

// Step 7 stamped and the setting off again, as a way back leaves it: the stamp alone refuses.
ready( array( 1, 2, 3, 4, 5, 6, 7 ) );
$late_and_off = abandon_run();
ck( 'step 7 stamped and the setting off since: refused all the same, the steps and the freeze as they were, nothing written',
	array( said( $late_and_off ), write_kinds(), stamped(), WPCPM_People_Freeze::holds(), program_rows() ),
	array( array( 'wpcpm_people_abandon_late', $late_sentence ), array( 'take:wpcpm_people_switch', 'release:wpcpm_people_switch' ), array( 1, 2, 3, 4, 5, 6, 7 ), true, array() ) );

ready( array(), array( 'people_on_site' => true ) );
$GLOBALS['opts'] = array();
$on_by_hand      = abandon_run();
ck( 'the setting on with no step and no marker of the switch: the same refusal, since the way back is the way out, and nothing written',
	array( said( $on_by_hand ), write_kinds(), WPCPM_People::on_site() ),
	array( array( 'wpcpm_people_abandon_late', $late_sentence ), array( 'take:wpcpm_people_switch', 'release:wpcpm_people_switch' ), true ) );

ready( array() );
$GLOBALS['opts'] = array();
$no_sitting      = abandon_run();
ck( 'nothing stamped, nothing kept and not frozen: it says there is no sitting, and writes no option, no setting, no row',
	array( part( $no_sitting, 'abandoned' ), part( $no_sitting, 'lines' ), $GLOBALS['said'], write_kinds(), program_rows(), $GLOBALS['opts'] ),
	array( false, array( $nothing_line ), array( $nothing_line ), array( 'take:wpcpm_people_switch', 'release:wpcpm_people_switch' ), array(), array() ) );

ready( array() );
$GLOBALS['opts'] = array( WPCPM_People_Switch::OPT_STEPS => array( 'back' => array( 'at' => 1798425000, 'by' => 3 ) ) );
$only_back       = abandon_run();
ck( 'a way back cut short, nothing frozen: refused with the sentence that says to finish the way back first, nothing written, its marker left for the way back to finish',
	array( said( $only_back ), write_kinds(), $GLOBALS['opts'] ),
	array( array( 'wpcpm_people_back_unfinished', $back_unfinished ), array( 'take:wpcpm_people_switch', 'release:wpcpm_people_switch' ), array( WPCPM_People_Switch::OPT_STEPS => array( 'back' => array( 'at' => 1798425000, 'by' => 3 ) ) ) ) );

ready( array() );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = array( 'back' => array( 'at' => 1798425000, 'by' => 3 ) );
$back_frozen                                       = abandon_run();
ck( 'frozen, with the marker of a way back cut short in the steps\' option: refused all the same, the freeze holding and the marker there',
	array( said( $back_frozen ), WPCPM_People_Freeze::holds(), get_option( WPCPM_People_Switch::OPT_STEPS ) ),
	array( array( 'wpcpm_people_back_unfinished', $back_unfinished ), true, array( 'back' => array( 'at' => 1798425000, 'by' => 3 ) ) ) );

ready( array() );
$only_frozen = abandon_run();
ck( 'frozen with no step stamped: the freeze is lifted, three counts of 0 each in its plural, the lift and the row of the abandon written, the option gone',
	array( part( $only_frozen, 'lines' ), WPCPM_People_Freeze::holds(), array_column( program_rows(), 'message' ), array_key_exists( WPCPM_People_Switch::OPT_STEPS, $GLOBALS['opts'] ) ),
	array( array( 'Enrollments removed: 0.', 'Registrations back to waiting: 0.', 'Registered already emails sent: 0.', $abandoned_before_four ), false, array( $lift_message, $gone_message ), false ) );

list( $ab_a, $ab_b, $ab_d )              = sitting( $client, $three_people, 6, array( 'padure@example.org' ) );
WPCPM_Lock::$held['wpcpm_people_switch'] = '1900000009';
$lock_held                               = abandon_run();
ck( 'the switch\'s lock held elsewhere: the running refusal, and nothing written',
	array( said( $lock_held ), write_kinds(), count( $GLOBALS['enr_removes'] ), WPCPM_People_Freeze::holds() ),
	array( array( 'wpcpm_people_switch_running', $running_line( 1900000009 ) ), array( 'take refused:wpcpm_people_switch' ), 0, true ) );
WPCPM_Lock::$held = array();

// A read of the steps' row or of the setting's that fails under the lock: nothing is undone or written but the lock's
// own, and the person is told the setting could not be read, so the switch wrote nothing, and to try again.
foreach ( array( WPCPM_People_Switch::OPT_STEPS => 'the steps\' row', WPCPM_Settings::OPT_NAME => 'the setting\'s row' ) as $row => $named ) {
	list( $ab_a, $ab_b, $ab_d ) = sitting( $client, $three_people, 6, array( 'padure@example.org' ) );
	$GLOBALS['wpdb_fail_read']  = $row;
	$unread                     = abandon_run();
	$GLOBALS['wpdb_fail_read']  = '';
	ck( 'a read of ' . $named . ' that fails under the lock: the sentence that says the setting could not be read and the switch wrote nothing; nothing undone, the lock taken and given back and nothing else written, the freeze holding',
		array( said( $unread ), write_kinds(), count( $GLOBALS['enr_removes'] ), array( reg_state_now( $ab_a ), reg_state_now( $ab_b ) ), WPCPM_People_Freeze::holds(), WPCPM_Lock::$held ),
		array( array( 'wpcpm_people_switch_setting', 'The setting could not be read just now, so the switch wrote nothing. Try again in a while.' ), array( 'take:wpcpm_people_switch', 'release:wpcpm_people_switch' ), 0, array( 'written', 'written' ), true, array() ) );
}

list( $ab_a, $ab_b, $ab_d ) = sitting( $client, $three_people, 6, array( 'padure@example.org' ) );
$GLOBALS['kill_when']       = static function ( $entry ) {
	if ( 'remove' === $entry[0] ) {
		WPCPM_Lock::$held['wpcpm_people_switch'] = '1900099999';
	}
	return false;
};
$taken_from_it              = abandon_run();
$GLOBALS['kill_when']       = null;
ck( 'the lock taken over after the first registration: it stops there with the running refusal; the second is not touched, the freeze holds, no row',
	array( said( $taken_from_it )[0] ?? null, array( reg_state_now( $ab_a ), reg_state_now( $ab_b ) ), count( $GLOBALS['enr_removes'] ), WPCPM_People_Freeze::holds(), program_rows() ),
	array( 'wpcpm_people_switch_running', array( 'waiting', 'written' ), 1, true, array() ) );
WPCPM_Lock::$held = array();

echo "\n=== abandon(): only what this sitting made ===\n";

// The freeze lifted by hand in the middle of the sitting: the abandon runs to its end, and says so without the freeze.
list( $ab_a, $ab_b, $ab_d ) = sitting( $client, $three_people, 6, array( 'padure@example.org' ) );
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
// A registration that arrived after it and was written to Airtable the old way, its email sent.
$old_way = freeze_reg( 'Mira Dawniej', 'mira.dawniej@example.org' );
WPCPM_Student_Registration::set_state( $old_way, WPCPM_Student_Registration::STATE_WRITTEN, array( 'record' => 'recAIRTABLE0000002', 'mail' => 'sent' ) );
// And one written with an enrollment's key that this sitting's second step did not make.
$not_ours_key                    = WPCPM_People_Keys::mint_enrollment();
$GLOBALS['enr'][ $not_ours_key ] = array( 'key' => $not_ours_key, 'user_id' => 0, 'email' => 'ola.zwykla@example.org', 'state' => 'registered', 'post_id' => 79200 );
$not_ours                        = freeze_reg( 'Ola Zwykła', 'ola.zwykla@example.org' );
WPCPM_Student_Registration::set_state( $not_ours, WPCPM_Student_Registration::STATE_WRITTEN, array( 'enrollment' => $not_ours_key, 'mail' => 'sent' ) );
$meta_before = array( $GLOBALS['pmeta'][ $old_way ], $GLOBALS['pmeta'][ $not_ours ] );
$thawed_run  = abandon_run();
ck( 'the freeze lifted by hand before it: it runs to its end all the same, the last line without the freeze, and no row of a lift',
	array( part( $thawed_run, 'lifted' ), part( $thawed_run, 'lines' ), array_column( program_rows(), 'message' ), array_key_exists( WPCPM_People_Switch::OPT_STEPS, $GLOBALS['opts'] ), array( reg_state_now( $ab_a ), reg_state_now( $ab_b ) ) ),
	array( false, array( 'Enrollments removed: 2.', 'Registrations back to waiting: 2.', 'Registered already email sent: 1.', $abandoned_plain ), array( $gone_message ), false, array( 'waiting', 'waiting' ) ) );
ck( 'a registration written to Airtable after the freeze was lifted is left exactly as it is',
	array( $GLOBALS['pmeta'][ $old_way ] === $meta_before[0], reg_state_now( $old_way ) ),
	array( true, 'written' ) );
ck( 'an enrollment this sitting\'s second step did not make is not removed, and its registration stays as it is: only the two it made were asked of the store',
	array( empty( $GLOBALS['enr'][ $not_ours_key ]['removed'] ), $GLOBALS['pmeta'][ $not_ours ] === $meta_before[1], count( $GLOBALS['enr_removes'] ), in_array( $not_ours_key, array_column( $GLOBALS['enr_removes'], 0 ), true ) ),
	array( true, true, 2, false ) );

// Lifted by hand and frozen again: the freeze that holds is lifted.
list( $ab_a ) = sitting( $client, array( 'Źdźbło Łąkowe' => 'zdzblo@example.org' ) );
$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => time() - 60, 'until' => 1798425000, 'by' => 3, 'moved' => 0 );
$frozen_again = abandon_run();
ck( 'lifted by hand and frozen again: the freeze that holds is lifted, and the last line says so',
	array( array_slice( (array) part( $frozen_again, 'lines' ), -1 ), WPCPM_People_Freeze::holds(), array_column( program_rows(), 'message' ) ),
	array( array( $abandoned_line ), false, array( $lift_message, $gone_message ) ) );

// The second step killed halfway: one filed already, one made, one whose enrollment the store wrote before the kill.
arrivals_world();
$GLOBALS['enr_removes']                = array();
$GLOBALS['enr_remove_refuse']          = array();
$GLOBALS['mail_refuse']                = array();
$GLOBALS['enr']['enrCURRENT0000001']   = array( 'key' => 'enrCURRENT0000001', 'user_id' => 0, 'email' => 'padure@example.org', 'state' => 'enrolled', 'post_id' => 79001 );
$kd                                    = freeze_reg( 'Pădure Înaltă', 'padure@example.org' );
$ka                                    = freeze_reg( 'Źdźbło Łąkowe', 'zdzblo@example.org' );
$kb                                    = freeze_reg( 'الواحة الخضراء', 'wahat@example.org' );
$kc                                    = freeze_reg( '架空 花子', 'kakuu.hanako@example.org' );
$GLOBALS['enr_kill_at']                = 2;
$killed_step                           = to_two( $client );
$GLOBALS['enr_kill_at']                = 0;
WPCPM_Lock::$held                      = array();
$GLOBALS['mailed']                     = array();
$made_key                              = reg_key( $ka );
$tried_key                             = (string) ( reg_outcome_now( $kb )['enrollment_try'] ?? '' );
// And one waiting that an earlier way back, cut short, left naming an enrollment of the site's own under `enrollment`.
$older_key                    = WPCPM_People_Keys::mint_enrollment();
$GLOBALS['enr'][ $older_key ] = array( 'key' => $older_key, 'user_id' => 0, 'email' => 'kakuu.hanako@example.org', 'state' => 'registered', 'post_id' => 79300 );
update_post_meta( $kc, WPCPM_Student_Registration::META_OUTCOME, array( 'enrollment' => $older_key ) );
$third_before = $GLOBALS['pmeta'][ $kc ];
$after_kill   = abandon_run();
ck( 'step 2 killed inside its second insert, not stamped: the enrollment it made and the one the store wrote before the kill are both removed, the first\'s registration put back, the one filed already told',
	array( $killed_step, step_two_facts(), part( $after_kill, 'lines' ), ! empty( $GLOBALS['enr'][ $made_key ]['removed'] ), '' !== $tried_key && ! empty( $GLOBALS['enr'][ $tried_key ]['removed'] ), array_column( $GLOBALS['enr_removes'], 0 ), $GLOBALS['mailed'] ),
	array( 'killed', 'unstamped', array( 'Enrollments removed: 2.', 'Registration back to waiting: 1.', 'Registered already email sent: 1.', $abandoned_before_four ), true, true, array( $made_key, $tried_key ), array( array( 'padure@example.org', $already_mail ) ) ) );
ck( 'the registration whose insert was cut short still waits, holding its try; the waiting one that names an enrollment this sitting did not make is as it was, that enrollment live, and so is the one the address held before',
	array( reg_state_now( $ka ), reg_state_now( $kb ), (string) ( reg_outcome_now( $kb )['enrollment_try'] ?? '' ) === $tried_key, $GLOBALS['pmeta'][ $kc ] === $third_before, empty( $GLOBALS['enr'][ $older_key ]['removed'] ), empty( $GLOBALS['enr']['enrCURRENT0000001']['removed'] ) ),
	array( 'waiting', 'waiting', true, true, true, true ) );

// A registration the step made that names another enrollment by now is no longer as the sitting left it.
list( $ab_a, $ab_b )            = sitting( $client, array( 'Źdźbło Łąkowe' => 'zdzblo@example.org', 'الواحة الخضراء' => 'wahat@example.org' ) );
$first_key                      = reg_key( $ab_a );
$since_key                      = WPCPM_People_Keys::mint_enrollment();
$GLOBALS['enr'][ $since_key ]   = array( 'key' => $since_key, 'user_id' => 0, 'email' => 'zdzblo@example.org', 'state' => 'registered', 'post_id' => 79400 );
$GLOBALS['enr'][ $first_key ]['removed'] = true;
update_post_meta( $ab_a, WPCPM_Student_Registration::META_OUTCOME, array( 'enrollment' => $since_key, 'mail' => 'sent' ) );
$renamed = abandon_run();
ck( 'a registration the step made that names another enrollment since: left written, with that enrollment live; the other is undone',
	array( array_slice( (array) part( $renamed, 'lines' ), 0, 2 ), reg_state_now( $ab_a ), reg_key( $ab_a ) === $since_key, empty( $GLOBALS['enr'][ $since_key ]['removed'] ), reg_state_now( $ab_b ) ),
	array( array( 'Enrollment removed: 1.', 'Registration back to waiting: 1.' ), 'written', true, true, 'waiting' ) );

echo "\n=== abandon(): a removal the store refuses ===\n";

list( $ab_a, $ab_b, $ab_d )               = sitting( $client, $three_people, 6, array( 'padure@example.org' ) );
$key_a                                    = reg_key( $ab_a );
$key_b                                    = reg_key( $ab_b );
$GLOBALS['enr_remove_refuse'][ $key_a ]   = 'wpcpm_person_locked';
$person_busy                              = abandon_run();
ck( 'the first enrollment\'s person being changed elsewhere: its registration is left written, the second is undone, what this run did is said, and it stops there with the abandon\'s own busy sentence; the freeze holds, nobody is told, no row, the steps kept',
	array( said( $person_busy ), $GLOBALS['said'], array( reg_state_now( $ab_a ), reg_state_now( $ab_b ) ), array( empty( $GLOBALS['enr'][ $key_a ]['removed'] ), empty( $GLOBALS['enr'][ $key_b ]['removed'] ) ), WPCPM_People_Freeze::holds(), $GLOBALS['mailed'], program_rows(), in_array( 2, stamped(), true ) ),
	array( array( 'wpcpm_people_switch_busy', $one_busy_left ), array( 'Enrollment removed: 1.', 'Registration back to waiting: 1.' ), array( 'written', 'waiting' ), array( true, false ), true, array(), array(), true ) );
$GLOBALS['enr_remove_refuse'] = array();
$GLOBALS['said']              = array();
$after_busy                   = abandon_run();
ck( 'run again once it is free: the first is undone, the second not asked again, and it ends',
	array( part( $after_busy, 'lines' ), array( reg_state_now( $ab_a ), reg_state_now( $ab_b ) ), array_column( $GLOBALS['enr_removes'], 0 ), array_column( program_rows(), 'message' ) ),
	array( array( 'Enrollment removed: 1.', 'Registration back to waiting: 1.', 'Registered already email sent: 1.', $abandoned_line ), array( 'waiting', 'waiting' ), array( $key_a, $key_b, $key_a ), array( $lift_message, $gone_message ) ) );

list( $ab_a, $ab_b, $ab_d )                         = sitting( $client, $three_people, 6, array( 'padure@example.org' ) );
$GLOBALS['enr_remove_refuse'][ reg_key( $ab_a ) ]   = 'wpcpm_person_locked';
$GLOBALS['enr_remove_refuse'][ reg_key( $ab_b ) ]   = 'wpcpm_person_locked';
$both_busy                                          = abandon_run();
ck( 'both being changed elsewhere: the plural, after two counts of 0, and step 2\'s own sentence is not the abandon\'s',
	array( said( $both_busy ), $GLOBALS['said'], $one_busy_left === $one_busy ),
	array( array( 'wpcpm_people_switch_busy', $two_busy_left ), array( 'Enrollments removed: 0.', 'Registrations back to waiting: 0.' ), false ) );

list( $ab_a, $ab_b, $ab_d )             = sitting( $client, $three_people, 6, array( 'padure@example.org' ) );
$key_a                                  = reg_key( $ab_a );
$GLOBALS['enr_remove_refuse'][ $key_a ] = 'wpcpm_enr_write';
$removal_unwritten                      = abandon_run();
ck( 'a removal the history could not hold: it stops at once with the history\'s sentence, that registration and the one after it still written, the freeze held',
	array( said( $removal_unwritten ), array( reg_state_now( $ab_a ), reg_state_now( $ab_b ) ), count( $GLOBALS['enr_removes'] ), WPCPM_People_Freeze::holds(), program_rows() ),
	array( array( 'wpcpm_people_history', $history_sentence ), array( 'written', 'written' ), 1, true, array() ) );

list( $ab_a, $ab_b, $ab_d ) = sitting( $client, $three_people, 6, array( 'padure@example.org' ) );
unset( $GLOBALS['enr'][ reg_key( $ab_a ) ] );
$unknown_key = abandon_run();
ck( 'an enrollment the store no longer holds: nothing to remove, and its registration is put back all the same',
	array( array_slice( (array) part( $unknown_key, 'lines' ), 0, 2 ), array( reg_state_now( $ab_a ), reg_state_now( $ab_b ) ) ),
	array( array( 'Enrollment removed: 1.', 'Registrations back to waiting: 2.' ), array( 'waiting', 'waiting' ) ) );

echo "\n=== abandon(): the registered already emails ===\n";

// Three filed as registered already by this sitting: one to tell, one told meanwhile, one whose email the mail layer refuses.
$told_people = array( 'Źdźbło Łąkowe' => 'zdzblo@example.org', 'Pădure Înaltă' => 'padure@example.org', 'Ewa Nowa' => 'ewa.nowa@example.org', 'Ewa Dawna' => 'ewa.dawna@example.org' );
$told_holds  = array( 'padure@example.org', 'ewa.nowa@example.org', 'ewa.dawna@example.org' );
list( $ab_a, $ab_d, $ab_e, $ab_f ) = sitting( $client, $told_people, 6, $told_holds );
update_post_meta( $ab_e, WPCPM_Student_Registration::META_OUTCOME, array_merge( reg_outcome_now( $ab_e ), array( 'mail' => 'sent' ) ) );
$GLOBALS['mail_refuse'] = array( 'ewa.dawna@example.org' );
$GLOBALS['refuse_row']  = static function ( $post ) use ( $gone_message ) {
	return $gone_message === ( $post['post_content'] ?? '' );
};
$GLOBALS['log_meta']    = true;
$told_first             = abandon_run();
$GLOBALS['log_meta']    = false;
$said_first             = $GLOBALS['said'];
$mailed_first           = $GLOBALS['mailed'];
ck( 'one to tell, one told already, one the mail layer refuses: one email, the count 1, the refused one on a line of its own by its post ID and the answer; and the registration made into an enrollment is told nothing',
	array( $said_first, $mailed_first, array( reg_outcome_now( $ab_d )['mail'], reg_outcome_now( $ab_e )['mail'], reg_outcome_now( $ab_f )['mail'] ), reg_state_now( $ab_a ), (string) reg_outcome_now( $ab_a )['mail'] ),
	array( array( 'Enrollment removed: 1.', 'Registration back to waiting: 1.', 'Registered already email sent: 1.', $ab_f . ': failed' ), array( array( 'padure@example.org', $already_mail ) ), array( 'sent', 'sent', 'failed' ), 'waiting', '' ) );
// Since eraser fix 7 a history row is made before its words, and the words are what the refusal here matches: the
// abandon's row is made after the email, and refused at its words.
ck( 'the email goes after the freeze is lifted and before the row of the abandon is asked for',
	array_values( array_intersect( abandon_order(), array( 'freeze', 'row', 'mail' ) ) ),
	array( 'freeze', 'row', 'mail', 'row' ) );
ck( 'the row of the abandon refused: the history\'s sentence, and the steps are kept for a second run',
	array( said( $told_first ), in_array( 1, stamped(), true ), array_column( program_rows(), 'message' ) ),
	array( array( 'wpcpm_people_history', $history_sentence ), true, array( $lift_message ) ) );
$GLOBALS['refuse_row'] = false;
$GLOBALS['said']       = array();
$told_second           = abandon_run();
ck( 'run again: nobody is written to twice, the one refused is not tried again and not named again, the count is 0, and it ends with the freeze\'s line and one row of the abandon',
	array( $GLOBALS['mailed'], part( $told_second, 'lines' ), array_column( program_rows(), 'message' ), array_key_exists( WPCPM_People_Switch::OPT_STEPS, $GLOBALS['opts'] ), count( $GLOBALS['enr_removes'] ) ),
	array( array( array( 'padure@example.org', $already_mail ) ), array( 'Enrollments removed: 0.', 'Registrations back to waiting: 0.', 'Registered already emails sent: 0.', $abandoned_line ), array( $lift_message, $gone_message ), false, 1 ) );

// An address whose lock another request holds when its email is asked for: asked once more after the pass.
list( $ab_a, $ab_d )         = sitting( $client, array( 'Źdźbło Łąkowe' => 'zdzblo@example.org', 'Pădure Înaltă' => 'padure@example.org' ), 6, array( 'padure@example.org' ) );
$lock_d                      = WPCPM_Student_Registration::lock_name( 'padure@example.org' );
WPCPM_Lock::$held[ $lock_d ] = '1900000005';
// Let go by the other request between the two askings.
$GLOBALS['kill_when'] = static function ( $entry ) use ( $lock_d ) {
	if ( array( 'take refused', $lock_d ) === $entry ) {
		unset( WPCPM_Lock::$held[ $lock_d ] );
	}
	return false;
};
$busy_once            = abandon_run();
$GLOBALS['kill_when'] = null;
ck( 'an address being changed elsewhere at the first asking and free at the second: asked again and told, the count 1, no line of its own, and the abandon ends',
	array( part( $busy_once, 'lines' ), part( $busy_once, 'passed' ), $GLOBALS['mailed'], refused_takes( $lock_d ), array_key_exists( WPCPM_People_Switch::OPT_STEPS, $GLOBALS['opts'] ) ),
	array( array( 'Enrollment removed: 1.', 'Registration back to waiting: 1.', 'Registered already email sent: 1.', $abandoned_line ), array(), array( array( 'padure@example.org', $already_mail ) ), 1, false ) );
WPCPM_Lock::$held = array();

// Still held at the second asking: the abandon stops there with its steps, so that nobody is left untold.
$busy_people = array( 'Źdźbło Łąkowe' => 'zdzblo@example.org', 'Pădure Înaltă' => 'padure@example.org', 'Ewa Nowa' => 'ewa.nowa@example.org', 'Ewa Dawna' => 'ewa.dawna@example.org' );
list( $ab_a, $ab_d, $ab_g, $ab_f ) = sitting( $client, $busy_people, 6, array( 'padure@example.org', 'ewa.nowa@example.org', 'ewa.dawna@example.org' ) );
$lock_g                            = WPCPM_Student_Registration::lock_name( 'ewa.nowa@example.org' );
WPCPM_Lock::$held[ $lock_g ]       = '1900000005';
$GLOBALS['mail_refuse']            = array( 'ewa.dawna@example.org' );
$busy_stays                        = abandon_run();
ck( 'one still being changed elsewhere at the second asking: asked twice; the count and the line of the one the mail layer refused are said, then the abandon\'s busy sentence; the steps and the marker kept, the freeze lifted, no row of the abandon',
	array( said( $busy_stays ), $GLOBALS['said'], refused_takes( $lock_g ), $GLOBALS['mailed'], in_array( 1, stamped(), true ), array_key_exists( 'abandoning', (array) get_option( WPCPM_People_Switch::OPT_STEPS ) ), WPCPM_People_Freeze::holds(), array_column( program_rows(), 'message' ) ),
	array( array( 'wpcpm_people_switch_busy', $one_busy_left ), array( 'Enrollment removed: 1.', 'Registration back to waiting: 1.', 'Registered already email sent: 1.', $ab_f . ': failed' ), 2, array( array( 'padure@example.org', $already_mail ) ), true, true, false, array( $lift_message ) ) );
unset( WPCPM_Lock::$held[ $lock_g ] );
$GLOBALS['said'] = array();
$busy_after      = abandon_run();
ck( 'the lock freed and the abandon run again: the one left is told and nobody else again, one email each in all, the row written, the steps gone',
	array( part( $busy_after, 'lines' ), $GLOBALS['mailed'], array_column( program_rows(), 'message' ), array_key_exists( WPCPM_People_Switch::OPT_STEPS, $GLOBALS['opts'] ) ),
	array( array( 'Enrollments removed: 0.', 'Registrations back to waiting: 0.', 'Registered already email sent: 1.', $abandoned_line ), array( array( 'padure@example.org', $already_mail ), array( 'ewa.nowa@example.org', $already_mail ) ), array( $lift_message, $gone_message ), false ) );
WPCPM_Lock::$held = array();

// No first step stamped: the second step never ran in this sitting, so nothing of the record is read as its work.
arrivals_world();
$GLOBALS['enr_removes']         = array();
$GLOBALS['enr_remove_refuse']   = array();
$GLOBALS['mail_refuse']         = array();
$earlier_key                    = WPCPM_People_Keys::mint_enrollment();
$GLOBALS['enr'][ $earlier_key ] = array( 'key' => $earlier_key, 'user_id' => 0, 'email' => 'mira.dawniej@example.org', 'state' => 'registered', 'post_id' => 79700 );
$earlier_reg                    = freeze_reg( 'Mira Dawniej', 'mira.dawniej@example.org' );
WPCPM_Student_Registration::set_state( $earlier_reg, WPCPM_Student_Registration::STATE_WRITTEN, array( 'enrollment' => $earlier_key, 'mail' => 'sent' ) );
$earlier_meta = $GLOBALS['pmeta'][ $earlier_reg ];
$no_first     = abandon_run();
ck( 'frozen, the first step not stamped, and a registration written with an enrollment of an earlier time on the site: nothing is read as this sitting\'s work; that enrollment is live, its registration as it was, and the abandon ends',
	array( stamped(), part( $no_first, 'lines' ), $GLOBALS['enr_removes'], empty( $GLOBALS['enr'][ $earlier_key ]['removed'] ), $GLOBALS['pmeta'][ $earlier_reg ] === $earlier_meta ),
	array( array(), array( 'Enrollments removed: 0.', 'Registrations back to waiting: 0.', 'Registered already emails sent: 0.', $abandoned_before_four ), array(), true, true ) );

echo "\n=== abandon(): killed after each part, then run again ===\n";

/**
 * A sitting of two registrations made and one filed already, abandoned twice, the first abandon killed where `$when`
 * says (after a write) or `$before` does (right before an option is written or deleted): how the first ended, the second's last line, how often each enrollment was removed and each registration put
 * back over both, the emails, the history, and the site at the end.
 */
function abandoned_twice( $client, array $people, $when, $before = null ) {
	list( $a, $b, $d )      = sitting( $client, $people, 6, array( 'padure@example.org' ) );
	$keys                   = array( reg_key( $a ), reg_key( $b ) );
	$GLOBALS['log_meta']    = true;
	$GLOBALS['kill_when']   = $when;
	$GLOBALS['kill_before'] = $before;
	$first                  = abandon_run();
	$GLOBALS['kill_when']   = null;
	$GLOBALS['kill_before'] = null;
	WPCPM_Lock::$held     = array();
	$second               = abandon_run();
	$GLOBALS['log_meta']  = false;
	$kinds                = write_kinds();
	return array(
		'first'    => is_array( $first ) ? 'ended' : $first,
		'second'   => is_array( $second ) ? array_slice( $second['lines'], -1 ) : $second,
		'removed'  => array( count( array_keys( $kinds, 'remove:' . $keys[0], true ) ), count( array_keys( $kinds, 'remove:' . $keys[1], true ) ) ),
		'put back' => array( count( array_keys( $kinds, 'meta:' . $a . ':' . WPCPM_Student_Registration::META_STATE, true ) ), count( array_keys( $kinds, 'meta:' . $b . ':' . WPCPM_Student_Registration::META_STATE, true ) ) ),
		'mailed'   => $GLOBALS['mailed'],
		'history'  => array_column( program_rows(), 'message' ),
		'site'     => array(
			'steps'    => array_key_exists( WPCPM_People_Switch::OPT_STEPS, $GLOBALS['opts'] ),
			'on site'  => WPCPM_People::on_site(),
			'frozen'   => WPCPM_People_Freeze::holds(),
			'checker'  => WPCPM_Settings::get()['checker_skip_airtable'],
			'scan'     => ( $GLOBALS['cron']['wpcpm_duplicates_scan']['at'] ?? 0 ) === $GLOBALS['scan_at'],
			'states'   => array( reg_state_now( $a ), reg_state_now( $b ), reg_state_now( $d ) ),
			'live'     => array( empty( $GLOBALS['enr'][ $keys[0] ]['removed'] ), empty( $GLOBALS['enr'][ $keys[1] ]['removed'] ) ),
			'locks'    => WPCPM_Lock::$held,
		),
	);
}

$once_each = array(
	'first'    => 'killed',
	'second'   => array( $abandoned_line ),
	'removed'  => array( 1, 1 ),
	'put back' => array( 1, 1 ),
	'mailed'   => array( array( 'padure@example.org', $already_mail ) ),
	'history'  => array( $lift_message, $gone_message ),
	'site'     => array( 'steps' => false, 'on site' => false, 'frozen' => false, 'checker' => false, 'scan' => true, 'states' => array( 'waiting', 'waiting', 'already' ), 'live' => array( false, false ), 'locks' => array() ),
);
$newest_row = static function () {
	$ids = array_keys( $GLOBALS['posts'] );
	return (string) $GLOBALS['posts'][ end( $ids ) ]->post_content;
};
// The first write after a history row with a message was written whole, its own meta included.
$after_whole_row = static function ( $message ) use ( $newest_row ) {
	return static function ( $entry ) use ( $message, $newest_row ) {
		if ( in_array( $entry[0], array( 'row', 'meta' ), true ) || $message !== $newest_row() ) {
			return false;
		}
		for ( $i = count( $GLOBALS['writes'] ) - 2; $i >= 0; $i-- ) {
			if ( 'meta' !== $GLOBALS['writes'][ $i ][0] ) {
				return 'row' === $GLOBALS['writes'][ $i ][0];
			}
		}
		return false;
	};
};
$kill_points = array(
	'after its marker'                                         => static function ( $entry ) { return array( 'option', 'wpcpm_people_switch_steps' ) === $entry; },
	'after the checker\'s setting is back'                     => static function ( $entry ) { return 'patch' === $entry[0] && array_key_exists( 'checker_skip_airtable', $entry[1] ); },
	'after the scan is back'                                   => static function ( $entry ) { return 'schedule' === $entry[0]; },
	'after the first enrollment is removed'                    => static function ( $entry ) { return 'remove' === $entry[0]; },
	'inside the first registration\'s way back, at its state'  => static function ( $entry ) { return 'meta' === $entry[0] && false !== strpos( $entry[1], WPCPM_Student_Registration::META_STATE ); },
	'after the first registration is back'                     => static function ( $entry ) { return 'meta' === $entry[0] && false !== strpos( $entry[1], WPCPM_Student_Registration::META_OUTCOME ); },
	'after the freeze is lifted and its row written'           => $after_whole_row( $lift_message ),
	'after the email went and was noted'                       => static function ( $entry ) { return 'meta' === $entry[0] && false !== strpos( $entry[1], WPCPM_Student_Registration::META_OUTCOME ) && 'mail' === ( $GLOBALS['writes'][ count( $GLOBALS['writes'] ) - 2 ][0] ?? '' ); },
);
foreach ( $kill_points as $kill_label => $kill_point ) {
	ck( 'killed ' . $kill_label . ', then run again: each enrollment removed once, each registration put back once, one email, one lift and one row of the abandon, and the site as an abandon leaves it',
		abandoned_twice( $client, $three_people, $kill_point ),
		$once_each );
}
// What a second run prints is what it did itself: an enrollment the first run removed is not counted again.
list( $ab_a, $ab_b, $ab_d ) = sitting( $client, $three_people, 6, array( 'padure@example.org' ) );
$GLOBALS['kill_when']       = static function ( $entry ) { return 'remove' === $entry[0]; };
abandon_run();
$GLOBALS['kill_when'] = null;
WPCPM_Lock::$held     = array();
$counted_once         = abandon_run();
ck( 'killed after the first enrollment is removed, then run again: the second run counts the one enrollment it removed and the two registrations it put back, and asks the store for the removed one no more',
	array( array_slice( (array) part( $counted_once, 'lines' ), 0, 2 ), count( $GLOBALS['enr_removes'] ) ),
	array( array( 'Enrollment removed: 1.', 'Registrations back to waiting: 2.' ), 2 ) );

ck( 'killed after the row of the abandon and before the steps are deleted, then run again: the same, and no second row of the abandon',
	abandoned_twice( $client, $three_people, null, static function ( $name, $value ) use ( $newest_row, $gone_message ) { return WPCPM_People_Switch::OPT_STEPS === $name && null === $value && $gone_message === $newest_row(); } ),
	$once_each );

// The freeze's own row refused: it stops there, before anybody is told; run again once the history takes rows, it ends.
list( $ab_a, $ab_b, $ab_d ) = sitting( $client, $three_people, 6, array( 'padure@example.org' ) );
$GLOBALS['refuse_row']      = static function ( $post ) use ( $lift_message ) {
	return $lift_message === ( $post['post_content'] ?? '' );
};
$lift_refused               = abandon_run();
ck( 'the freeze\'s row refused: the history\'s sentence, the record still frozen, nobody told, no row, the steps kept',
	array( said( $lift_refused ), WPCPM_People_Freeze::holds(), $GLOBALS['mailed'], program_rows(), in_array( 1, stamped(), true ) ),
	array( array( 'wpcpm_people_history', $history_sentence ), true, array(), array(), true ) );
$GLOBALS['refuse_row'] = false;
$lift_again            = abandon_run();
ck( 'run again once the history takes rows: it ends, and no enrollment was removed twice',
	array( array_slice( (array) part( $lift_again, 'lines' ), -1 ), count( array_filter( write_kinds(), static function ( $k ) { return 0 === strpos( $k, 'remove:' ); } ) ), $GLOBALS['mailed'], array_column( program_rows(), 'message' ) ),
	array( array( $abandoned_line ), 2, array( array( 'padure@example.org', $already_mail ) ), array( $lift_message, $gone_message ) ) );

echo "\n=== abandon(): the setting on and step 7 not stamped ===\n";

$after_the_patch = static function ( $entry ) { return 'patch' === $entry[0] && ! empty( $entry[1]['people_on_site'] ); };
$after_its_row   = static function ( $entry ) { return 'extend' === $entry[0] && 'row' === ( $GLOBALS['writes'][ count( $GLOBALS['writes'] ) - 2 ][0] ?? '' ); };

list( $ab_a, $ab_b, $ab_d ) = sitting_killed_at_seven( $client, $three_people, array( 'padure@example.org' ), $after_the_patch );
$seven_state                = array( WPCPM_People::on_site(), in_array( 7, stamped(), true ), array_key_exists( 'turning', (array) get_option( WPCPM_People_Switch::OPT_STEPS ) ), program_rows() );
$key_a                      = reg_key( $ab_a );
$key_b                      = reg_key( $ab_b );
$GLOBALS['log_meta']        = true;
$from_seven                 = abandon_run();
$GLOBALS['log_meta']        = false;
ck( 'the switch killed inside step 7 after the setting and before its row: the setting on, the step not stamped, its marker there, no row',
	$seven_state, array( true, false, true, array() ) );
ck( 'it is abandoned: the same four lines, the setting off at the end, the checker\'s setting and the scan as before step 6, both enrollments removed and both registrations waiting, the freeze lifted',
	array( part( $from_seven, 'lines' ), WPCPM_People::on_site(), WPCPM_Settings::get()['checker_skip_airtable'], ( $GLOBALS['cron']['wpcpm_duplicates_scan']['at'] ?? 0 ) === $GLOBALS['scan_at'], array( ! empty( $GLOBALS['enr'][ $key_a ]['removed'] ), ! empty( $GLOBALS['enr'][ $key_b ]['removed'] ) ), array( reg_state_now( $ab_a ), reg_state_now( $ab_b ) ), WPCPM_People_Freeze::holds(), array_key_exists( WPCPM_People_Switch::OPT_STEPS, $GLOBALS['opts'] ) ),
	array( $four_lines, false, false, true, array( true, true ), array( 'waiting', 'waiting' ), false, false ) );
ck( 'the history says the setting went back to Airtable, then the lift, then one row of the abandon',
	program_rows(),
	array( program_row( 'people_moved', array( 'to' => 'airtable' ), $back_message ), $lift_row, program_row( 'people_moved', array( 'abandoned' => true ), $gone_message ) ) );
ck( 'the setting is put back first, under the lock and after the abandon\'s marker, its row right after it and step 7\'s marker taken out; then everything else, in the order of any abandon',
	abandon_order(),
	array( 'lock', 'steps', 'setting off', 'row', 'steps', 'checker back', 'scan back', 'removed', 'waiting', 'removed', 'waiting', 'freeze', 'row', 'mail', 'row', 'steps', 'unlock' ) );

list( $ab_a, $ab_b, $ab_d ) = sitting_killed_at_seven( $client, $three_people, array( 'padure@example.org' ), $after_its_row );
$rows_at_kill               = array_column( program_rows(), 'message' );
abandon_run();
ck( 'killed after step 7\'s row and before its stamp: the history reads moved to the site, went back to Airtable, the lift, the abandon; the setting off',
	array( $rows_at_kill, array_column( program_rows(), 'message' ), WPCPM_People::on_site() ),
	array( array( $moved_message ), array( $moved_message, $back_message, $lift_message, $gone_message ), false ) );

// The row that says the setting went back is refused: the setting is put back on, and nothing else was touched.
list( $ab_a, $ab_b, $ab_d ) = sitting_killed_at_seven( $client, $three_people, array( 'padure@example.org' ), $after_the_patch );
$steps_at_kill              = get_option( WPCPM_People_Switch::OPT_STEPS );
$GLOBALS['refuse_row']      = true;
$back_refused               = abandon_run();
$GLOBALS['refuse_row']      = false;
ck( 'the row of the setting put back refused: the history\'s sentence, the setting on again, and nothing else changed: the steps\' option as it was, the tools retired, the enrollments live, the record frozen',
	array( said( $back_refused ), WPCPM_People::on_site(), get_option( WPCPM_People_Switch::OPT_STEPS ) === $steps_at_kill, WPCPM_Settings::get()['checker_skip_airtable'], $GLOBALS['cron'], $GLOBALS['enr_removes'], array( reg_state_now( $ab_a ), reg_state_now( $ab_b ) ), WPCPM_People_Freeze::holds(), program_rows() ),
	array( array( 'wpcpm_people_history', $history_sentence ), true, true, true, array(), array(), array( 'written', 'written' ), true, array() ) );
$back_then = abandon_run();
ck( 'run again once the history takes rows: abandoned whole, one row of the setting put back and one of the abandon',
	array( array_slice( (array) part( $back_then, 'lines' ), -1 ), WPCPM_People::on_site(), array_column( program_rows(), 'message' ) ),
	array( array( $abandoned_line ), false, array( $back_message, $lift_message, $gone_message ) ) );

// The setting does not go off: said as it is, and nothing is abandoned.
list( $ab_a, $ab_b, $ab_d ) = sitting_killed_at_seven( $client, $three_people, array( 'padure@example.org' ), $after_the_patch );
$steps_at_kill              = get_option( WPCPM_People_Switch::OPT_STEPS );
$GLOBALS['ignore_patch']    = array( 'people_on_site' => false );
$stays_on                   = abandon_run();
$GLOBALS['ignore_patch']    = array();
ck( 'the setting turned off and read back on: wpcpm_people_switch_setting with its sentence, no row, the steps\' option as it was, nothing undone',
	array( said( $stays_on ), WPCPM_People::on_site(), program_rows(), get_option( WPCPM_People_Switch::OPT_STEPS ) === $steps_at_kill, $GLOBALS['enr_removes'], WPCPM_People_Freeze::holds() ),
	array( array( 'wpcpm_people_switch_setting', $not_off_line ), true, array(), true, array(), true ) );

// Killed right after the setting was put back, or after the row that says so: the second run writes that row once.
$on_site_kills = array(
	'after the setting is put back off'                               => array( static function ( $entry ) { return 'patch' === $entry[0] && array_key_exists( 'people_on_site', $entry[1] ) && empty( $entry[1]['people_on_site'] ); }, null ),
	'after the row that says it went back, step 7\'s marker still in' => array( null, static function ( $name, $value ) use ( $newest_row, $back_message ) { return WPCPM_People_Switch::OPT_STEPS === $name && is_array( $value ) && ! array_key_exists( 'turning', $value ) && $back_message === $newest_row(); } ),
	'after step 7\'s marker is taken out'                             => array( static function ( $entry ) { return array( 'option', 'wpcpm_people_switch_steps' ) === $entry && ! array_key_exists( 'turning', (array) get_option( WPCPM_People_Switch::OPT_STEPS ) ); }, null ),
);
foreach ( $on_site_kills as $kill_label => $kill_point ) {
	list( $ab_a, $ab_b, $ab_d ) = sitting_killed_at_seven( $client, $three_people, array( 'padure@example.org' ), $after_the_patch );
	$GLOBALS['kill_when']       = $kill_point[0];
	$GLOBALS['kill_before']     = $kill_point[1];
	$first_on                   = abandon_run();
	$GLOBALS['kill_when']       = null;
	$GLOBALS['kill_before']     = null;
	WPCPM_Lock::$held           = array();
	$second_on                  = abandon_run( 5 );
	ck( 'the setting on, the abandon killed ' . $kill_label . ', then run again by another account: the setting off, one row of the setting put back, by the account that put it back, one lift and one row of the abandon by the one that ended it, both registrations waiting, one email',
		array( $first_on, array_slice( (array) part( $second_on, 'lines' ), -1 ), WPCPM_People::on_site(), array_column( program_rows(), 'message' ), array_column( program_rows(), 'actor' ), array( reg_state_now( $ab_a ), reg_state_now( $ab_b ) ), $GLOBALS['mailed'], array_key_exists( WPCPM_People_Switch::OPT_STEPS, $GLOBALS['opts'] ) ),
		array( 'killed', array( $abandoned_line ), false, array( $back_message, $lift_message, $gone_message ), array( 3, 5, 5 ), array( 'waiting', 'waiting' ), array( array( 'padure@example.org', $already_mail ) ), false ) );
}

// The setting on with step 7's marker and no step stamped: a switch cut short all the same, and abandoned.
ready( array(), array( 'people_on_site' => true ) );
$GLOBALS['opts'] = array( WPCPM_People_Switch::OPT_STEPS => array( 'turning' => array( 'at' => time() - 60, 'by' => 3 ) ) );
$marker_alone    = abandon_run();
ck( 'the setting on with step 7\'s marker alone, not frozen: abandoned, the setting off, its row and the row of the abandon, the option gone',
	array( array_slice( (array) part( $marker_alone, 'lines' ), -1 ), WPCPM_People::on_site(), array_column( program_rows(), 'message' ), array_key_exists( WPCPM_People_Switch::OPT_STEPS, $GLOBALS['opts'] ) ),
	array( array( $abandoned_plain_before_four ), false, array( $back_message, $gone_message ), false ) );

// Step 7's marker goes with the setting: left behind, a later turn on would take the row of this sitting for its own.
list( $ab_a, $ab_b, $ab_d ) = sitting_killed_at_seven( $client, $three_people, array( 'padure@example.org' ), $after_its_row );
$GLOBALS['kill_when']       = static function ( $entry ) { return 'patch' === $entry[0] && array_key_exists( 'checker_skip_airtable', $entry[1] ); };
abandon_run();
$GLOBALS['kill_when'] = null;
WPCPM_Lock::$held     = array();
ck( 'by the time the abandon reaches the checker\'s setting, the setting is off, its row is written after step 7\'s own, and step 7\'s marker is gone',
	array( WPCPM_People::on_site(), array_key_exists( 'turning', (array) get_option( WPCPM_People_Switch::OPT_STEPS ) ), array_column( program_rows(), 'message' ) ),
	array( false, false, array( $moved_message, $back_message ) ) );


echo "\n=== abandon(): the setting on, and the freeze lifted by hand ===\n";

/** An account's meta, as far as the way back's stamp reaches it. */
function get_user_meta( $id, $key, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $key ] ?? ''; }
function update_user_meta( $id, $key, $value ) { $GLOBALS['umeta'][ (int) $id ][ $key ] = $value; return true; }

// The switch killed inside step 7 with the setting on, then the freeze lifted by hand: the site is open and keeps the
// record. It made a registration into an enrollment itself, and an Administrator enrolled one of step 2's students,
// whose account was given the record.
list( $ab_a, $ab_b, $ab_d ) = sitting_killed_at_seven( $client, $three_people, array( 'padure@example.org' ), $after_the_patch );
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
$GLOBALS['umeta']             = array();
$key_a                        = reg_key( $ab_a );
$site_key                     = WPCPM_People_Keys::mint_enrollment();
$GLOBALS['enr'][ $site_key ]  = array( 'key' => $site_key, 'user_id' => 0, 'email' => 'ola.zwykla@example.org', 'state' => 'registered', 'post_id' => 79500 );
$site_reg                     = freeze_reg( 'Ola Zwykła', 'ola.zwykla@example.org' );
WPCPM_Student_Registration::set_state( $site_reg, WPCPM_Student_Registration::STATE_WRITTEN, array( 'enrollment' => $site_key, 'mail' => 'sent' ) );
$GLOBALS['enr'][ $key_a ]['state']   = 'enrolled';
$GLOBALS['enr'][ $key_a ]['user_id'] = 61;
// The record's post of that enrollment, which the way back reads for the account to keep.
$GLOBALS['posts'][79600] = new WP_Post( array( 'ID' => 79600, 'post_type' => WPCPM_Enrollments::POST_TYPE, 'post_status' => 'private', 'post_author' => 61, 'post_content' => '', 'post_date_gmt' => gmdate( 'Y-m-d H:i:s' ) ) );
$GLOBALS['pmeta'][79600] = array( WPCPM_Enrollments::META_KEY => $key_a );
$GLOBALS['writes']       = array();
$open_before             = array( $GLOBALS['opts'], $GLOBALS['settings'], $GLOBALS['enr'], $GLOBALS['pmeta'], $GLOBALS['cron'] );
$open_site               = abandon_run();
ck( 'the setting on, steps 1 to 6 stamped, the freeze lifted by hand and the open site has written: refused with its sentence, and nothing written but the lock taken and let go: the setting on, the steps, the enrollments, the registrations and the tools as they were, no row',
	array( said( $open_site ), write_kinds(), WPCPM_People::on_site(), array( $GLOBALS['opts'], $GLOBALS['settings'], $GLOBALS['enr'], $GLOBALS['pmeta'], $GLOBALS['cron'] ) === $open_before, $GLOBALS['enr_removes'], program_rows() ),
	array( array( 'wpcpm_people_abandon_open', $open_sentence ), array( 'take:wpcpm_people_switch', 'release:wpcpm_people_switch' ), true, true, array(), array() ) );
$open_finish = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
WPCPM_Lock::$held = array();
$open_on     = array( part( $open_finish, 'steps' )[7] ?? null, in_array( 7, stamped(), true ), WPCPM_People::on_site() );
$open_back   = WPCPM_People_Switch::off( 3 );
ck( 'the way out it names works: the switch run again finishes step 7, and the way back then keeps the account the open site gave the record, and puts back the three registrations, the open site\'s own among them',
	array( $open_on, $open_back, WPCPM_People::on_site(), array( reg_state_now( $ab_a ), reg_state_now( $ab_b ), reg_state_now( $site_reg ) ), array( empty( $GLOBALS['enr'][ $key_a ]['removed'] ), empty( $GLOBALS['enr'][ $site_key ]['removed'] ) ), array_column( program_rows(), 'message' ), '' !== (string) get_user_meta( 61, WPCPM_People_Switch::META_KEPT, true ) ),
	array( array( 'done', true, true ), done_answer( 1, 3, array( 'Registered already email sent: 1.' ) ), false, array( 'waiting', 'waiting', 'waiting' ), array( true, true ), array( $moved_message, $back_message ), true ) );
WPCPM_Lock::$held = array();

// Eraser fix 7b: a history row its writer did not finish (its kind written, its data not) keeps no account; a finished
// row of the same kind does. Two records kept from Airtable (no site key), each with one row of a change.
$sk_saved = array( $GLOBALS['posts'], $GLOBALS['pmeta'], $GLOBALS['umeta'] );
$GLOBALS['umeta']        = array();
$GLOBALS['posts'][79700] = new WP_Post( array( 'ID' => 79700, 'post_type' => WPCPM_Enrollments::POST_TYPE, 'post_status' => 'private', 'post_author' => 62, 'post_content' => '', 'post_date_gmt' => '2030-01-01 00:00:00' ) );
$GLOBALS['pmeta'][79700] = array( WPCPM_Enrollments::META_KEY => 'recKEPTCUT0000001' );
$GLOBALS['posts'][79701] = new WP_Post( array( 'ID' => 79701, 'post_type' => WPCPM_Enrollments::POST_TYPE, 'post_status' => 'private', 'post_author' => 63, 'post_content' => '', 'post_date_gmt' => '2030-01-01 00:00:00' ) );
$GLOBALS['pmeta'][79701] = array( WPCPM_Enrollments::META_KEY => 'recKEPTWHOLE00001' );
$GLOBALS['posts'][79702] = new WP_Post( array( 'ID' => 79702, 'post_type' => WPCPM_Institution_Audit::POST_TYPE, 'post_status' => 'private', 'post_author' => 3, 'post_content' => '', 'post_date_gmt' => '2030-01-01 00:00:00' ) );
$GLOBALS['pmeta'][79702] = array( WPCPM_Institution_Audit::META_ENROLLMENT => 'recKEPTCUT0000001', WPCPM_Institution_Audit::META_KIND => WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED );
$GLOBALS['posts'][79703] = new WP_Post( array( 'ID' => 79703, 'post_type' => WPCPM_Institution_Audit::POST_TYPE, 'post_status' => 'private', 'post_author' => 3, 'post_content' => '', 'post_date_gmt' => '2030-01-01 00:00:00' ) );
$GLOBALS['pmeta'][79703] = array( WPCPM_Institution_Audit::META_ENROLLMENT => 'recKEPTWHOLE00001', WPCPM_Institution_Audit::META_KIND => WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, WPCPM_Institution_Audit::META_DATA => array( 'name' => array( 'changed' => true ) ) );
$sk_stamp = new ReflectionMethod( 'WPCPM_People_Switch', 'stamp_kept' );
if ( PHP_VERSION_ID < 80100 ) {
	$sk_stamp->setAccessible( true );
}
$sk_stamp->invoke( null );
ck( 'the way back keeps the account a finished history row names, and not the one whose only row has its kind and no data',
	array( '' !== (string) get_user_meta( 63, WPCPM_People_Switch::META_KEPT, true ), '' !== (string) get_user_meta( 62, WPCPM_People_Switch::META_KEPT, true ) ),
	array( true, false ) );
list( $GLOBALS['posts'], $GLOBALS['pmeta'], $GLOBALS['umeta'] ) = $sk_saved;

// Eraser fix 7b (the review's NIT 7): stamps() reads the rebuild's stamp as whether it is a time, as it reads every
// numbered step's, so two runs whose rebuild began a second apart compare the same.
$st_saved = $GLOBALS['opts'];
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = array( 4 => array( 'by' => 3, 'at' => 1798423200 ), 'rebuilding' => array( 'at' => 1798423200 ) );
$st_first = stamps();
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = array( 4 => array( 'by' => 3, 'at' => 1798423201 ), 'rebuilding' => array( 'at' => 1798423201 ) );
$st_second = stamps();
$GLOBALS['opts'] = $st_saved;
ck( 'stamps() reads the rebuild\'s stamp as whether it is a time: two runs a second apart compare the same',
	array( $st_first === $st_second, $st_first['rebuilding'] ?? null ),
	array( true, array( 'at' => true ) ) );

// An abandon that wrote its marker and was killed before it put the setting back; then the freeze lifted by hand.
list( $ab_a, $ab_b, $ab_d ) = sitting_killed_at_seven( $client, $three_people, array( 'padure@example.org' ), $after_the_patch );
$GLOBALS['kill_when']       = static function ( $entry ) { return array( 'option', 'wpcpm_people_switch_steps' ) === $entry; };
$cut_before_setting         = abandon_run();
$GLOBALS['kill_when']       = null;
WPCPM_Lock::$held           = array();
$marker_left                = array_key_exists( 'abandoning', (array) get_option( WPCPM_People_Switch::OPT_STEPS ) );
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
$steps_unmarked = (array) get_option( WPCPM_People_Switch::OPT_STEPS );
unset( $steps_unmarked['abandoning'] );
$GLOBALS['writes'] = array();
$open_marked       = abandon_run();
ck( 'an abandon killed after its marker and before the setting is put back, the freeze then lifted by hand, abandoned again: refused, its marker taken out and nothing else written; the setting on, no row, no enrollment asked of the store',
	array( $cut_before_setting, $marker_left, said( $open_marked ), write_kinds(), get_option( WPCPM_People_Switch::OPT_STEPS ) === $steps_unmarked, WPCPM_People::on_site(), program_rows(), $GLOBALS['enr_removes'] ),
	array( 'killed', true, array( 'wpcpm_people_abandon_open', $open_sentence ), array( 'take:wpcpm_people_switch', 'option:wpcpm_people_switch_steps', 'release:wpcpm_people_switch' ), true, true, array(), array() ) );
$marked_finish    = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
WPCPM_Lock::$held = array();
$marked_on        = array( part( $marked_finish, 'steps' )[7] ?? null, in_array( 7, stamped(), true ) );
$marked_back      = WPCPM_People_Switch::off( 3 );
ck( 'with the marker out the switch is not held: it finishes step 7, and the way back runs',
	array( $marked_on, $marked_back, WPCPM_People::on_site(), array( reg_state_now( $ab_a ), reg_state_now( $ab_b ) ) ),
	array( array( 'done', true ), done_answer( 0, 2, array( 'Registered already email sent: 1.' ) ), false, array( 'waiting', 'waiting' ) ) );
WPCPM_Lock::$held = array();

echo "\n=== The switch waits for an abandon that was begun ===\n";

// An abandon stopped four ways, each leaving its marker with the setting off.
$begun_stops = array(
	'killed after it put back what step 6 kept'    => static function () {
		$GLOBALS['kill_when'] = static function ( $entry ) { return 'schedule' === $entry[0]; };
	},
	'killed after it removed step 2\'s enrollments' => static function () {
		$GLOBALS['kill_before'] = static function ( $name, $value ) { return WPCPM_People_Freeze::OPT === $name && null === $value; };
	},
	'refused, a student being changed elsewhere'   => static function () {
		$GLOBALS['enr_remove_refuse'][ reg_key( $GLOBALS['begun_first'] ) ] = 'wpcpm_person_locked';
	},
	'refused at the freeze\'s row'                  => static function () use ( $lift_message ) {
		$GLOBALS['refuse_row'] = static function ( $post ) use ( $lift_message ) { return $lift_message === ( $post['post_content'] ?? '' ); };
	},
);
foreach ( $begun_stops as $stop_label => $stop ) {
	list( $ab_a, $ab_b, $ab_d ) = sitting( $client, $three_people, 6, array( 'padure@example.org' ) );
	$GLOBALS['begun_first']     = $ab_a;
	$stop();
	$stopped                      = abandon_run();
	$GLOBALS['kill_when']         = null;
	$GLOBALS['kill_before']       = null;
	$GLOBALS['refuse_row']        = false;
	$GLOBALS['enr_remove_refuse'] = array();
	WPCPM_Lock::$held             = array();
	$GLOBALS['writes']            = array();
	$GLOBALS['said']              = array();
	$begun_before                 = array( $GLOBALS['opts'], $GLOBALS['settings'], $GLOBALS['enr'], $GLOBALS['pmeta'], $GLOBALS['cron'], count( $GLOBALS['posts'] ) );
	$switch_held                  = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
	$dry_held                     = switch_run( array( 'dry' => true, 'yes' => true ) );
	ck( 'an abandon ' . $stop_label . ', then the switch, then its dry run: each refused with the sentence of an abandon begun, no step run, nothing written, nothing said before the refusal',
		array( is_array( $stopped ) ? 'ended' : ( $stopped instanceof WP_Error ? $stopped->get_error_code() : $stopped ), said( $switch_held ), said( $dry_held ), write_kinds(), $GLOBALS['said'], array( $GLOBALS['opts'], $GLOBALS['settings'], $GLOBALS['enr'], $GLOBALS['pmeta'], $GLOBALS['cron'], count( $GLOBALS['posts'] ) ) === $begun_before, WPCPM_People::on_site() ),
		array( in_array( $stop_label, array( 'refused, a student being changed elsewhere' ), true ) ? 'wpcpm_people_switch_busy' : ( 'refused at the freeze\'s row' === $stop_label ? 'wpcpm_people_history' : 'killed' ), array( 'wpcpm_people_switch_abandoning', $begun_sentence ), array( 'wpcpm_people_switch_abandoning', $begun_sentence ), array(), array(), true, false ) );
	$begun_finished = abandon_run();
	$steps_gone     = ! array_key_exists( WPCPM_People_Switch::OPT_STEPS, $GLOBALS['opts'] );
	// A new sitting: the record frozen again, the switch run to its first step.
	$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => time() - 30, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
	$new_sitting                                 = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client, 'stop_after' => 1 ) );
	WPCPM_Lock::$held                            = array();
	ck( 'then the abandon run again finishes it, and a new sitting starts clean: its first step done, nothing refused (' . $stop_label . ')',
		array( array_slice( (array) part( $begun_finished, 'lines' ), -1 ), $steps_gone, array( reg_state_now( $ab_a ), reg_state_now( $ab_b ) ), part( $new_sitting, 'steps' ), part( $new_sitting, 'refusal' ), stamped() ),
		array( array( $abandoned_line ), true, array( 'waiting', 'waiting' ), array( 1 => 'done' ), null, array( 1 ) ) );
}

// A key of that name that is no marker of an abandon holds nothing.
ready();
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ]['abandoning'] = array();
$no_marker        = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
WPCPM_Lock::$held = array();
ck( 'an empty list under the marker\'s name is no abandon begun: the switch runs its steps',
	array( part( $no_marker, 'steps' )[1] ?? null, part( $no_marker, 'steps' )[7] ?? null ),
	array( 'done', 'done' ) );

echo "\n=== Step 7 run again never turns off a setting it found on ===\n";

$kept_on_line = 'The site keeps the record, and the change could not be written to the history. Run the command again to write the history.';

// Step 7 killed before its row, then the freeze lifted by hand: the open site made an enrollment of its own and an
// Administrator enrolled one of step 2's students, whose account was given the record. The abandon refuses and says
// to run the switch; the switch is run while the history refuses rows.
list( $ab_a, $ab_b, $ab_d ) = sitting_killed_at_seven( $client, $three_people, array( 'padure@example.org' ), $after_the_patch );
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
$GLOBALS['umeta']            = array();
$key_a                       = reg_key( $ab_a );
$site_key                    = WPCPM_People_Keys::mint_enrollment();
$GLOBALS['enr'][ $site_key ] = array( 'key' => $site_key, 'user_id' => 0, 'email' => 'ola.zwykla@example.org', 'state' => 'registered', 'post_id' => 79500 );
$site_reg                    = freeze_reg( 'Ola Zwykła', 'ola.zwykla@example.org' );
WPCPM_Student_Registration::set_state( $site_reg, WPCPM_Student_Registration::STATE_WRITTEN, array( 'enrollment' => $site_key, 'mail' => 'sent' ) );
$GLOBALS['enr'][ $key_a ]['state']   = 'enrolled';
$GLOBALS['enr'][ $key_a ]['user_id'] = 61;
$GLOBALS['posts'][79600]             = new WP_Post( array( 'ID' => 79600, 'post_type' => WPCPM_Enrollments::POST_TYPE, 'post_status' => 'private', 'post_author' => 61, 'post_content' => '', 'post_date_gmt' => gmdate( 'Y-m-d H:i:s' ) ) );
$GLOBALS['pmeta'][79600]             = array( WPCPM_Enrollments::META_KEY => $key_a );
$sent_to_switch                      = abandon_run();
$GLOBALS['writes']                   = array();
$GLOBALS['said']                     = array();
$GLOBALS['refuse_row']               = true;
$found_on_before                     = array( $GLOBALS['opts'], $GLOBALS['settings'], $GLOBALS['enr'], $GLOBALS['pmeta'], $GLOBALS['cron'] );
$found_on                            = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
$GLOBALS['refuse_row']               = false;
WPCPM_Lock::$held                    = array();
ck( 'the open site, the abandon refused, and the switch run again while the history refuses rows: step 7 refuses with its own sentence and the usual next line; the setting still on, its marker kept, the step not stamped, and nothing written: no patch, no option, no row',
	array(
		said( $sent_to_switch )[0] ?? null,
		said( part( $found_on, 'refusal' ) ),
		array_slice( (array) part( $found_on, 'lines' ), -2 ),
		WPCPM_People::on_site(),
		array_key_exists( 'turning', (array) get_option( WPCPM_People_Switch::OPT_STEPS ) ),
		in_array( 7, stamped(), true ),
		array_values( array_filter( write_kinds(), static function ( $kind ) { return 0 === strpos( $kind, 'patch:' ) || 0 === strpos( $kind, 'option:' ) || 'row' === $kind; } ) ),
		array( $GLOBALS['opts'], $GLOBALS['settings'], $GLOBALS['enr'], $GLOBALS['pmeta'], $GLOBALS['cron'] ) === $found_on_before,
		program_rows(),
	),
	array( 'wpcpm_people_abandon_open', array( 'wpcpm_people_history', $kept_on_line ), array( $kept_on_line, $next_line ), true, true, false, array(), true, array() ) );
$found_on_then    = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
WPCPM_Lock::$held = array();
$found_on_rows    = array_column( program_rows(), 'message' );
$found_on_stamp   = array( part( $found_on_then, 'steps' )[7] ?? null, in_array( 7, stamped(), true ), array_key_exists( 'turning', (array) get_option( WPCPM_People_Switch::OPT_STEPS ) ) );
$found_on_back    = WPCPM_People_Switch::off( 3 );
ck( 'the history takes rows again and the switch is run again: step 7 writes its one row and is stamped, its marker out; the way back then keeps the account the open site gave the record and puts back the three registrations',
	array( $found_on_stamp, $found_on_rows, $found_on_back, WPCPM_People::on_site(), array( reg_state_now( $ab_a ), reg_state_now( $ab_b ), reg_state_now( $site_reg ) ), array( empty( $GLOBALS['enr'][ $key_a ]['removed'] ), empty( $GLOBALS['enr'][ $site_key ]['removed'] ) ) ),
	array( array( 'done', true, false ), array( $moved_message ), done_answer( 1, 3, array( 'Registered already email sent: 1.' ) ), false, array( 'waiting', 'waiting', 'waiting' ), array( true, true ) ) );
WPCPM_Lock::$held = array();

echo "\n=== Three more rules of the abandon, and the switch's second asking ===\n";

// The freeze lifted and the record frozen again by hand since: a freeze holds, but not the one the sitting began under.
list( $ab_a, $ab_b, $ab_d ) = sitting_killed_at_seven( $client, $three_people, array( 'padure@example.org' ), $after_the_patch );
$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => time() - 30, 'until' => 1798425000, 'by' => 3, 'moved' => 0 );
$GLOBALS['writes']                           = array();
$other_freeze                                = abandon_run();
ck( 'the setting on, step 7 not stamped, and the record frozen again by hand after the sitting\'s freeze was lifted: it is not the sitting\'s freeze, so the abandon is refused all the same, nothing written',
	array( said( $other_freeze ), write_kinds(), WPCPM_People::on_site(), WPCPM_People_Freeze::holds(), $GLOBALS['enr_removes'] ),
	array( array( 'wpcpm_people_abandon_open', $open_sentence ), array( 'take:wpcpm_people_switch', 'release:wpcpm_people_switch' ), true, true, array() ) );

// An abandon killed right after it put the setting back off; the freeze then lifted by hand; abandoned again.
$setting_put_back           = static function ( $entry ) { return 'patch' === $entry[0] && array_key_exists( 'people_on_site', $entry[1] ) && empty( $entry[1]['people_on_site'] ); };
list( $ab_a, $ab_b, $ab_d ) = sitting_killed_at_seven( $client, $three_people, array( 'padure@example.org' ), $after_the_patch );
$GLOBALS['kill_when']       = $setting_put_back;
$cut_after_setting          = abandon_run();
$GLOBALS['kill_when']       = null;
WPCPM_Lock::$held           = array();
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
$after_thaw = abandon_run();
ck( 'an abandon killed after it put the setting back off, the freeze then lifted by hand, abandoned again: this call finds the setting off, so it finishes; the row of the setting put back written once, no row of a lift, both registrations waiting, the steps gone',
	array( $cut_after_setting, array_slice( (array) part( $after_thaw, 'lines' ), -1 ), WPCPM_People::on_site(), array_column( program_rows(), 'message' ), array( reg_state_now( $ab_a ), reg_state_now( $ab_b ) ), array_key_exists( WPCPM_People_Switch::OPT_STEPS, $GLOBALS['opts'] ) ),
	array( 'killed', array( $abandoned_line ), false, array( $back_message, $gone_message ), array( 'waiting', 'waiting' ), false ) );

// An abandon begun with the setting on, killed at three places after it put the setting back: the switch waits for it too.
$begun_on_stops = array(
	'after the setting is back off'   => array( $setting_put_back, null ),
	'after what step 6 kept is back'  => array( static function ( $entry ) { return 'schedule' === $entry[0]; }, null ),
	'after the removals'              => array( null, static function ( $name, $value ) { return WPCPM_People_Freeze::OPT === $name && null === $value; } ),
);
foreach ( $begun_on_stops as $stop_label => $stop ) {
	list( $ab_a, $ab_b, $ab_d ) = sitting_killed_at_seven( $client, $three_people, array( 'padure@example.org' ), $after_the_patch );
	$GLOBALS['kill_when']       = $stop[0];
	$GLOBALS['kill_before']     = $stop[1];
	$begun_on                   = abandon_run();
	$GLOBALS['kill_when']       = null;
	$GLOBALS['kill_before']     = null;
	WPCPM_Lock::$held           = array();
	$GLOBALS['writes']          = array();
	$GLOBALS['said']            = array();
	$begun_on_mark              = (array) ( get_option( WPCPM_People_Switch::OPT_STEPS )['abandoning'] ?? array() );
	$begun_on_switch            = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
	$begun_on_dry               = switch_run( array( 'dry' => true, 'yes' => true ) );
	ck( 'an abandon begun with the setting on and killed ' . $stop_label . ': its marker says it found the setting on, and the switch and its dry run are refused as for any abandon begun, nothing written, nothing said, the setting off',
		array( $begun_on, ! empty( $begun_on_mark['back'] ), said( $begun_on_switch ), said( $begun_on_dry ), write_kinds(), $GLOBALS['said'], WPCPM_People::on_site() ),
		array( 'killed', true, array( 'wpcpm_people_switch_abandoning', $begun_sentence ), array( 'wpcpm_people_switch_abandoning', $begun_sentence ), array(), array(), false ) );
}

// Two addresses held elsewhere at the first asking. At the second, the mail layer refuses one's email, and the other's
// registration is no longer one the sender takes: each is named on its line as one refused at the first asking is.
$second_people = array( 'Źdźbło Łąkowe' => 'zdzblo@example.org', 'Pădure Înaltă' => 'padure@example.org', 'Ewa Nowa' => 'ewa.nowa@example.org' );
list( $ab_a, $ab_d, $ab_g )  = sitting( $client, $second_people, 6, array( 'padure@example.org', 'ewa.nowa@example.org' ) );
$lock_d                      = WPCPM_Student_Registration::lock_name( 'padure@example.org' );
$lock_g                      = WPCPM_Student_Registration::lock_name( 'ewa.nowa@example.org' );
WPCPM_Lock::$held[ $lock_d ] = '1900000005';
WPCPM_Lock::$held[ $lock_g ] = '1900000007';
$GLOBALS['mail_refuse']      = array( 'padure@example.org' );
$GLOBALS['kill_when']        = static function ( $entry ) use ( $lock_d, $lock_g, $ab_g ) {
	if ( array( 'take refused', $lock_d ) === $entry ) {
		unset( WPCPM_Lock::$held[ $lock_d ] );
	}
	if ( array( 'take refused', $lock_g ) === $entry ) {
		unset( WPCPM_Lock::$held[ $lock_g ] );
		// The other request settled it meanwhile as one the sender does not take.
		update_post_meta( $ab_g, WPCPM_Student_Registration::META_STATE, WPCPM_Student_Registration::STATE_SPAM );
	}
	return false;
};
$second_asking               = abandon_run();
$GLOBALS['kill_when']        = null;
ck( 'two held at the first asking; at the second one\'s email is refused by the mail layer and the other answers an error: each on its line by its post ID and the answer, nothing sent, and the abandon ends',
	array( part( $second_asking, 'lines' ), part( $second_asking, 'passed' ), $GLOBALS['mailed'], array_key_exists( WPCPM_People_Switch::OPT_STEPS, $GLOBALS['opts'] ) ),
	array( array( 'Enrollment removed: 1.', 'Registration back to waiting: 1.', 'Registered already emails sent: 0.', $ab_d . ': failed', $ab_g . ': wpcpm_sreg_state', $abandoned_line ), array( $ab_d => 'failed', $ab_g => 'wpcpm_sreg_state' ), array(), false ) );
WPCPM_Lock::$held = array();

// An abandon that begins between the switch's first asking and its lock: asked once more under the lock.
ready();
$GLOBALS['kill_when'] = static function ( $entry ) {
	if ( array( 'take', 'wpcpm_people_switch' ) === $entry ) {
		$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ]['abandoning'] = array( 'at' => time(), 'by' => 3, 'frozen' => true, 'back' => false );
	}
	return false;
};
$begun_under_lock     = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
$GLOBALS['kill_when'] = null;
ck( 'an abandon\'s marker written the moment the switch takes its lock: asked again under the lock, the same refusal, no step run, nothing said, the lock let go',
	array( said( $begun_under_lock ), write_kinds(), $GLOBALS['said'], WPCPM_Lock::$held, stamped() ),
	array( array( 'wpcpm_people_switch_abandoning', $begun_sentence ), array( 'take:wpcpm_people_switch', 'release:wpcpm_people_switch' ), array(), array(), array( 2, 3 ) ) );

// Nothing but the command reaches the abandon: it is defined once and called once, in the switch's own file, so no
// page, no cron and no hook of the plugin calls it.
$abandon_named = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ) . '/includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( 'php' !== $file->getExtension() ) {
		continue;
	}
	$tokens = array();
	foreach ( token_get_all( (string) file_get_contents( $file->getPathname() ) ) as $token ) {
		if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT, T_WHITESPACE ), true ) ) {
			continue;
		}
		$tokens[] = is_array( $token ) ? $token[1] : $token;
	}
	foreach ( $tokens as $i => $token ) {
		if ( 'abandon' === $token && '(' === ( $tokens[ $i + 1 ] ?? '' ) ) {
			$abandon_named[] = str_replace( dirname( __DIR__ ) . '/', '', $file->getPathname() ) . ': ' . ( $tokens[ $i - 2 ] ?? '' ) . ' ' . ( $tokens[ $i - 1 ] ?? '' );
		}
	}
}
sort( $abandon_named );
ck( 'the abandon is defined once and called once, from the command in the switch\'s own file; no other file under includes/ calls it',
	$abandon_named,
	array( 'includes/modules/class-wpcpm-people-switch.php: self ::', 'includes/modules/class-wpcpm-people-switch.php: static function' ) );

echo "\n=== The way back made after step 7 and before step 8 ===\n";

$way_back_lifted = 'The freeze is lifted.';
$by_hand_line    = 'The record is frozen by hand, so it was left frozen. Lift it with wp wpcredits people_freeze off when you are ready.';
$back_busy_one   = '1 registration was being changed elsewhere at that moment, so the way back is not finished. A change that was cut short holds its place for five minutes at most. Run wp wpcredits setting set people_on_site off to finish it.';
$back_lift_row   = program_row( 'people_frozen', array( 'state' => 'off', 'until' => 1798423200, 'why' => 'back' ), $lift_message );
$lift_refused    = 'The freeze could not be lifted, because the change could not be written to the history, so the way back is not finished. Run wp wpcredits setting set people_on_site off to finish it.';

// The two stops a way back can end with once the setting is off, as a person who pressed Save reads them at the
// setting's row: a Save with the box unticked first, then the command; the command keeps its own words.
ck( 'the busy stop and the lift\'s refused row in a Save\'s words, one and two registrations, and in the command\'s',
	array(
		method_exists( 'WPCPM_People_Switch', 'busy_sentence' ) ? array( WPCPM_People_Switch::busy_sentence( 1, true ), WPCPM_People_Switch::busy_sentence( 2, true ), WPCPM_People_Switch::busy_sentence( 1 ) ) : 'missing',
		method_exists( 'WPCPM_People_Switch', 'lift_refused_sentence' ) ? array( WPCPM_People_Switch::lift_refused_sentence( true ), WPCPM_People_Switch::lift_refused_sentence() ) : 'missing',
	),
	array(
		array(
			'1 registration was being changed elsewhere at that moment, so the way back is not finished. A change that was cut short holds its place for five minutes at most. Save with the box unticked, or run wp wpcredits setting set people_on_site off, to finish it.',
			'2 registrations were being changed elsewhere at that moment, so the way back is not finished. A change that was cut short holds its place for five minutes at most. Save with the box unticked, or run wp wpcredits setting set people_on_site off, to finish it.',
			$back_busy_one,
		),
		array(
			'The freeze could not be lifted, because the change could not be written to the history, so the way back is not finished. Save with the box unticked, or run wp wpcredits setting set people_on_site off, to finish it.',
			$lift_refused,
		),
	) );

/** The sitting above run on through step 7: the setting on, steps 1 to 7 stamped, the sitting's freeze holding. */
function sitting_through_seven( $client, array $people, array $current ) {
	$ids = sitting( $client, $people, 6, $current );
	switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
	WPCPM_Lock::$held  = array();
	$GLOBALS['writes'] = array();
	$GLOBALS['said']   = array();
	$GLOBALS['mailed'] = array();
	return $ids;
}

/** One way back, as an account: what it answered, or 'killed'. */
function back_run( $actor = 3 ) {
	try {
		return WPCPM_People_Switch::off( $actor );
	} catch ( Killed $killed ) {
		unset( $killed );
		return 'killed';
	}
}

/** Where the first write of a kind is in the log, or -1. */
function first_write( $kind ) {
	$at = array_search( $kind, write_kinds(), true );
	return false === $at ? -1 : (int) $at;
}

/** The keys the steps' option holds now, in order, or 'gone'. */
function option_keys() {
	$all = get_option( WPCPM_People_Switch::OPT_STEPS, 'gone' );
	return is_array( $all ) ? array_keys( $all ) : $all;
}

list( $wb_a, $wb_b, $wb_d ) = sitting_through_seven( $client, $three_people, array( 'padure@example.org' ) );
$wb_seven                   = array( WPCPM_People::on_site(), stamped(), WPCPM_People_Freeze::holds(), reg_outcome_now( $wb_d )['mail'] );
$GLOBALS['log_meta']        = true;
$wb                         = back_run();
$GLOBALS['log_meta']        = false;
ck( 'the switch run through step 7: the setting on, steps 1 to 7 stamped, the sitting\'s freeze holding, the one filed as registered already not told',
	$wb_seven, array( true, array( 1, 2, 3, 4, 5, 6, 7 ), true, '' ) );
ck( 'the way back then puts both registrations back, tells the one filed as registered already, lifts the sitting\'s freeze, and says the count and the lift after its two counts',
	$wb, done_answer( 0, 2, array( 'Registered already email sent: 1.', $way_back_lifted ) ) );
ck( 'one email, the registered already one, to the address so filed, its registration noting it; the two made into enrollments wait again and are told nothing now',
	array( $GLOBALS['mailed'], reg_outcome_now( $wb_d )['mail'], reg_state_now( $wb_a ), reg_state_now( $wb_b ), (string) reg_outcome_now( $wb_a )['mail'] ),
	array( array( array( 'padure@example.org', $already_mail ) ), 'sent', 'waiting', 'waiting', '' ) );
ck( 'the history: the move to the site, the way back to Airtable, then the lift, whose why is the way back',
	program_rows(),
	array( program_row( 'people_moved', array( 'to' => 'site' ), $moved_message ), program_row( 'people_moved', array( 'to' => 'airtable' ), $back_message ), $back_lift_row ) );
ck( 'the freeze no longer holds, and the sitting is set aside: no step stamped, the option holds the list alone',
	array( WPCPM_People_Freeze::holds(), stamped(), option_keys() ),
	array( false, array(), array( 'earlier' ) ) );
ck( 'in this order: the marker, step 6\'s values, the setting off and its row, the registrations back, the email, the freeze and its row, then the sitting set aside',
	abandon_order(),
	array( 'lock', 'steps', 'checker back', 'scan back', 'setting off', 'row', 'waiting', 'waiting', 'mail', 'freeze', 'row', 'steps', 'unlock' ) );
$wb_said = json_encode( array( $wb, program_rows(), get_option( WPCPM_People_Switch::OPT_STEPS ) ), JSON_UNESCAPED_UNICODE );
ck( 'no line, no row and nothing set aside holds a name or an address', array( strpos( $wb_said, chr( 64 ) ), strpos( $wb_said, 'Łąkowe' ), strpos( $wb_said, 'Pădure' ) ), array( false, false, false ) );

// The freeze lifted by hand before the way back: nothing to lift, and nothing said of it.
list( $wb_a, $wb_b, $wb_d ) = sitting_through_seven( $client, $three_people, array( 'padure@example.org' ) );
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
$wb_thawed = back_run();
ck( 'the sitting\'s freeze lifted by hand before the way back: the one filed already told, no lift, no line of the freeze, the sitting set aside',
	array( $wb_thawed, array_column( program_rows(), 'message' ), option_keys() ),
	array( done_answer( 0, 2, array( 'Registered already email sent: 1.' ) ), array( $moved_message, $back_message ), array( 'earlier' ) ) );

// Cut short after the setting, the sitting's freeze then lifted and the record frozen again by hand.
list( $wb_a, $wb_b, $wb_d ) = sitting_through_seven( $client, $three_people, array( 'padure@example.org' ) );
$GLOBALS['kill_when']       = static function ( $entry ) { return 'patch' === $entry[0] && array_key_exists( 'people_on_site', $entry[1] ) && empty( $entry[1]['people_on_site'] ); };
$wb_cut                     = back_run();
$GLOBALS['kill_when']       = null;
WPCPM_Lock::$held           = array();
$wb_cut_state               = array( $wb_cut, WPCPM_People::on_site(), WPCPM_People_Switch::cut_short(), stamped(), $GLOBALS['mailed'] );
WPCPM_People_Freeze::off( 3 );
$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => time() - 30, 'until' => 1798425000, 'by' => 3, 'moved' => 0 );
$GLOBALS['writes']                           = array();
$wb_hand                                     = back_run( 5 );
ck( 'a way back killed after its setting: the setting off, the marker there, the stamps kept, nobody told yet',
	$wb_cut_state, array( 'killed', false, true, array( 1, 2, 3, 4, 5, 6, 7 ), array() ) );
ck( 'finished once the record was frozen again by hand: the one filed already told, the registrations the first call put back counted, the freeze left as it is with a line of its own, no lift written, the sitting set aside',
	array( $wb_hand, WPCPM_People_Freeze::holds(), first_write( 'option:wpcpm_people_freeze' ), option_keys(), $GLOBALS['mailed'] ),
	array( done_answer( 0, 2, array( 'Registered already email sent: 1.', $by_hand_line ) ), true, -1, array( 'earlier' ), array( array( 'padure@example.org', $already_mail ) ) ) );

// The address held elsewhere at both askings: the marker stays, so running the way back again tells that person.
list( $wb_a, $wb_b, $wb_d )  = sitting_through_seven( $client, $three_people, array( 'padure@example.org' ) );
$lock_d                      = WPCPM_Student_Registration::lock_name( 'padure@example.org' );
WPCPM_Lock::$held[ $lock_d ] = '1900000005';
$wb_busy                     = back_run();
ck( 'the address of the one filed already held elsewhere at both askings: the setting off and its row, both registrations back, the count of 0 said, then why it stopped: the way back\'s busy sentence; asked twice; the marker kept, the freeze holding, the stamps kept',
	array( $wb_busy['kept'] ?? null, $wb_busy['registrations'] ?? null, $wb_busy['lines'] ?? null, said( $wb_busy['stopped'] ?? null ), refused_takes( $lock_d ), WPCPM_People::on_site(), WPCPM_People_Switch::cut_short(), WPCPM_People_Freeze::holds(), stamped(), $GLOBALS['mailed'] ),
	array( 0, 2, array( 'Registered already emails sent: 0.' ), array( 'wpcpm_people_switch_busy', $back_busy_one ), 2, false, true, true, array( 1, 2, 3, 4, 5, 6, 7 ), array() ) );
unset( WPCPM_Lock::$held[ $lock_d ] );
$wb_busy_after = back_run( 5 );
ck( 'the lock freed and the way back run again: the one left told, the two registrations the first call put back counted, the sitting\'s freeze lifted, the sitting set aside; one row of the way back in all',
	array( $wb_busy_after, $GLOBALS['mailed'], WPCPM_People_Freeze::holds(), option_keys(), array_column( program_rows(), 'message' ) ),
	array( done_answer( 0, 2, array( 'Registered already email sent: 1.', $way_back_lifted ) ), array( array( 'padure@example.org', $already_mail ) ), false, array( 'earlier' ), array( $moved_message, $back_message, $lift_message ) ) );

// Free at the second asking: told then, and the way back ends.
list( $wb_a, $wb_b, $wb_d )  = sitting_through_seven( $client, $three_people, array( 'padure@example.org' ) );
WPCPM_Lock::$held[ $lock_d ] = '1900000005';
$GLOBALS['kill_when']        = static function ( $entry ) use ( $lock_d ) {
	if ( array( 'take refused', $lock_d ) === $entry ) {
		unset( WPCPM_Lock::$held[ $lock_d ] );
	}
	return false;
};
$wb_busy_once         = back_run();
$GLOBALS['kill_when'] = null;
ck( 'held at the first asking and free at the second: asked again and told, and the way back ends',
	array( $wb_busy_once, refused_takes( $lock_d ), option_keys() ),
	array( done_answer( 0, 2, array( 'Registered already email sent: 1.', $way_back_lifted ) ), 1, array( 'earlier' ) ) );
WPCPM_Lock::$held = array();

// The mail layer refusing it: named by its post ID and the answer, and passed over.
list( $wb_a, $wb_b, $wb_d ) = sitting_through_seven( $client, $three_people, array( 'padure@example.org' ) );
$GLOBALS['mail_refuse']     = array( 'padure@example.org' );
$wb_failed                  = back_run();
ck( 'the email refused by the mail layer: the count of 0, the registration named by its post ID and the answer on a line of its own, and the way back ends',
	array( $wb_failed, option_keys() ),
	array( done_answer( 0, 2, array( 'Registered already emails sent: 0.', $wb_d . ': failed', $way_back_lifted ) ), array( 'earlier' ) ) );
$GLOBALS['mail_refuse'] = array();

// The lift's row refused: the way back stops with the freeze holding, and the next call lifts it.
list( $wb_a, $wb_b, $wb_d ) = sitting_through_seven( $client, $three_people, array( 'padure@example.org' ) );
$GLOBALS['refuse_row']      = static function ( $post ) use ( $lift_message ) {
	return $lift_message === ( $post['post_content'] ?? '' );
};
$wb_lift_refused       = back_run();
$GLOBALS['refuse_row'] = false;
ck( 'the lift\'s row refused: told, then why it stopped, in the way back\'s words: the freeze not lifted, the way back not finished, and the command that finishes it; the freeze holding, the marker and the stamps kept',
	array( $wb_lift_refused['lines'] ?? null, said( $wb_lift_refused['stopped'] ?? null ), WPCPM_People_Freeze::holds(), WPCPM_People_Switch::cut_short(), stamped() ),
	array( array( 'Registered already email sent: 1.' ), array( 'wpcpm_people_history', $lift_refused ), true, true, array( 1, 2, 3, 4, 5, 6, 7 ) ) );
$wb_lift_again = back_run();
ck( 'run again: nobody told twice, the freeze lifted, the sitting set aside',
	array( $wb_lift_again, count( $GLOBALS['mailed'] ), WPCPM_People_Freeze::holds(), option_keys() ),
	array( done_answer( 0, 2, array( 'Registered already emails sent: 0.', $way_back_lifted ) ), 1, false, array( 'earlier' ) ) );

// After step 8, which told and lifted: the way back tells nobody and lifts nothing.
list( $wb_a, $wb_b, $wb_d )                          = sitting_through_seven( $client, $three_people, array( 'padure@example.org' ) );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ][8] = array( 'at' => time(), 'by' => 3, 'facts' => array() );
$wb_eight                                            = back_run();
ck( 'a way back made after step 8: nobody told, nothing lifted, nothing said after its two counts but the line on the students sync, and the sitting set aside',
	array( $wb_eight, $GLOBALS['mailed'], WPCPM_People_Freeze::holds(), array_column( program_rows(), 'message' ), option_keys() ),
	array( done_answer( 0, 2 ), array(), true, array( $moved_message, $back_message ), array( 'earlier' ) ) );

// The same way back through change(), as the settings screen's Save runs it: what it said after its counts, and why it
// stopped short, are handed on with the store's answer.
list( $wb_a, $wb_b, $wb_d ) = sitting_through_seven( $client, $three_people, array( 'padure@example.org' ) );
$wb_change                  = WPCPM_People_Switch::change( false, counted_store() );
ck( 'change() between steps 7 and 8: the store called with true, and the way back\'s lines handed on, with no stop',
	array( $wb_change['refusal'], $GLOBALS['stores'], $wb_change['lines'] ?? 'missing', array_key_exists( 'stopped', $wb_change ) ? $wb_change['stopped'] : 'missing' ),
	array( null, array( true ), array( 'Registered already email sent: 1.', $way_back_lifted, SYNC_SENTENCE ), null ) );
list( $wb_a, $wb_b, $wb_d )  = sitting_through_seven( $client, $three_people, array( 'padure@example.org' ) );
WPCPM_Lock::$held[ $lock_d ] = '1900000005';
$wb_change_busy              = WPCPM_People_Switch::change( false, counted_store() );
WPCPM_Lock::$held            = array();
ck( 'change() stopped short by an address held at both askings: the setting off and stored, no refusal, the line said, and the way back\'s busy sentence as the stop',
	array( $wb_change_busy['refusal'], $GLOBALS['stores'], $wb_change_busy['stored'], $wb_change_busy['lines'] ?? 'missing', said( $wb_change_busy['stopped'] ?? null ) ),
	array( null, array( true ), false, array( 'Registered already emails sent: 0.' ), array( 'wpcpm_people_switch_busy', $back_busy_one ) ) );

echo "\n=== The setting turned off outside the switch after step 7 ===\n";

/** Whether the switch finds the setting turned off outside it, or 'missing' where it cannot say. */
function outside_now() {
	return is_callable( array( 'WPCPM_People_Switch', 'turned_off_outside' ) ) ? WPCPM_People_Switch::turned_off_outside() : 'missing';
}

// The switch run through step 7, then the setting written off by hand: no way back's marker, so nothing is cut short.
list( $wb_a, $wb_b, $wb_d )            = sitting_through_seven( $client, $three_people, array( 'padure@example.org' ) );
$GLOBALS['settings']['people_on_site'] = false;
$outside_state                         = array(
	WPCPM_People::on_site(),
	WPCPM_People_Switch::cut_short(),
	outside_now(),
	WPCPM_Settings::get()['checker_skip_airtable'],
	isset( $GLOBALS['cron']['wpcpm_duplicates_scan'] ),
);
$GLOBALS['log_meta'] = true;
$outside             = back_run();
$GLOBALS['log_meta'] = false;
$outside_list        = WPCPM_People_Switch::earlier();
ck( 'the setting off, steps 1 to 7 stamped and no marker: turned off outside the switch, nothing cut short, the Airtable tools still retired',
	$outside_state, array( false, false, true, true, false ) );
ck( 'off() finishes it as a way back: both registrations back, the one filed as registered already told, the sitting\'s freeze lifted, the same lines a way back says',
	array( $outside, reg_state_now( $wb_a ), reg_state_now( $wb_b ), $GLOBALS['mailed'], WPCPM_People_Freeze::holds() ),
	array( done_answer( 0, 2, array( 'Registered already email sent: 1.', $way_back_lifted ) ), 'waiting', 'waiting', array( array( 'padure@example.org', $already_mail ) ), false ) );
ck( '   the history: the move to the site, the way back to Airtable, then the lift, whose why is the way back',
	program_rows(),
	array( program_row( 'people_moved', array( 'to' => 'site' ), $moved_message ), program_row( 'people_moved', array( 'to' => 'airtable' ), $back_message ), $back_lift_row ) );
ck( '   what step 6 kept put back, the setting never written, and the sitting set aside with the way back\'s marker',
	array( WPCPM_Settings::get()['checker_skip_airtable'], $GLOBALS['cron']['wpcpm_duplicates_scan']['at'] ?? null, WPCPM_People::on_site(), option_keys(), count( $outside_list ), array_keys( (array) ( $outside_list[0]['back'] ?? array() ) ), $outside_list[0]['back']['by'] ?? null, outside_now() ),
	array( false, $GLOBALS['scan_at'], false, array( 'earlier' ), 1, array( 'at', 'by', 'kept' ), 3, false ) );
$outside_stamped = array_values( array_filter( array_keys( (array) ( $outside_list[0]['steps'] ?? array() ) ), 'is_int' ) );
sort( $outside_stamped );
ck( '   the sitting set aside holds step 4\'s marker with the stamps and step 6\'s values',
	array( isset( $outside_list[0]['steps']['rebuilding']['at'] ), $outside_stamped, isset( $outside_list[0]['steps']['kept'] ) ),
	array( true, array( 1, 2, 3, 4, 5, 6, 7 ), true ) );
ck( '   in this order: step 6\'s values, the marker, the row, the registrations back, the email, the freeze and its row, then the sitting set aside; no write of the setting',
	abandon_order(),
	array( 'lock', 'checker back', 'scan back', 'steps', 'row', 'waiting', 'waiting', 'mail', 'freeze', 'row', 'steps', 'unlock' ) );
$GLOBALS['writes'] = array();
ck( '   called again: zeros, and nothing written', array( back_run(), $GLOBALS['writes'] ), array( back_answer( 0, 0 ), array() ) );

// Its row refused: what it changed is put back and the marker taken out, so the next call finds it as it was.
list( $wb_a, $wb_b, $wb_d )            = sitting_through_seven( $client, $three_people, array( 'padure@example.org' ) );
$GLOBALS['settings']['people_on_site'] = false;
$GLOBALS['refuse_row']                 = true;
$outside_refused                       = back_run();
$GLOBALS['refuse_row']                 = false;
ck( 'turned off outside the switch, the way back\'s row refused: the history\'s sentence; the Airtable tools as step 6 left them, no marker, nobody told, both registrations still written, the freeze holding, the steps kept',
	array( said( $outside_refused ), WPCPM_Settings::get()['checker_skip_airtable'], isset( $GLOBALS['cron']['wpcpm_duplicates_scan'] ), WPCPM_People_Switch::cut_short(), outside_now(), $GLOBALS['mailed'], reg_state_now( $wb_a ), WPCPM_People_Freeze::holds(), stamped(), program_rows() === array( program_row( 'people_moved', array( 'to' => 'site' ), $moved_message ) ) ),
	array( array( 'wpcpm_people_history', $history_sentence ), true, false, false, true, array(), 'written', true, array( 1, 2, 3, 4, 5, 6, 7 ), true ) );
ck( '   the next call finishes it',
	array( back_run(), option_keys(), WPCPM_People_Freeze::holds() ),
	array( done_answer( 0, 2, array( 'Registered already email sent: 1.', $way_back_lifted ) ), array( 'earlier' ), false ) );

// Killed right after its marker: a way back cut short, which the next call finishes as any other.
list( $wb_a, $wb_b, $wb_d )            = sitting_through_seven( $client, $three_people, array( 'padure@example.org' ) );
$GLOBALS['settings']['people_on_site'] = false;
$GLOBALS['kill_when']                  = static function ( $entry ) {
	$all = get_option( WPCPM_People_Switch::OPT_STEPS, array() );
	return array( 'option', WPCPM_People_Switch::OPT_STEPS ) === $entry && is_array( $all ) && isset( $all['back'] );
};
$outside_killed       = back_run();
$GLOBALS['kill_when'] = null;
WPCPM_Lock::$held     = array();
$outside_cut          = array( $outside_killed, WPCPM_People_Switch::cut_short(), outside_now(), WPCPM_Settings::get()['checker_skip_airtable'], program_rows() === array( program_row( 'people_moved', array( 'to' => 'site' ), $moved_message ) ) );
ck( 'turned off outside the switch and killed right after the marker: cut short, with step 6\'s values already put back and no row yet',
	$outside_cut, array( 'killed', true, false, false, true ) );
ck( '   the next call finishes it as a way back cut short: the row, the registrations, the email and the lift, the sitting set aside',
	array( back_run( 5 ), array_column( program_rows(), 'message' ), option_keys() ),
	array( done_answer( 0, 2, array( 'Registered already email sent: 1.', $way_back_lifted ) ), array( $moved_message, $back_message, $lift_message ), array( 'earlier' ) ) );

echo "\n=== The abandon and the switch after a way back ===\n";

list( $wb_a, $wb_b, $wb_d ) = sitting_through_seven( $client, $three_people, array( 'padure@example.org' ) );
back_run();
$wb_list           = get_option( WPCPM_People_Switch::OPT_STEPS );
$GLOBALS['writes'] = array();
$after_back        = abandon_run();
ck( '--abandon after a completed way back: there is no sitting, nothing changed, the list as it was',
	array( part( $after_back, 'abandoned' ), part( $after_back, 'lines' ), write_kinds(), get_option( WPCPM_People_Switch::OPT_STEPS ) === $wb_list ),
	array( false, array( $nothing_line ), array( 'take:wpcpm_people_switch', 'release:wpcpm_people_switch' ), true ) );
// The record frozen again by hand: a new sitting has begun, and giving it up keeps the list.
$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => time() - 30, 'until' => 1798425000, 'by' => 3, 'moved' => 0 );
abandon_run();
ck( 'frozen again by hand after it, then abandoned: the freeze lifted, and the list of earlier sittings kept as it was',
	array( WPCPM_People_Freeze::holds(), get_option( WPCPM_People_Switch::OPT_STEPS, 'gone' ) === $wb_list ),
	array( false, true ) );
$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => time() - 30, 'until' => 1798425000, 'by' => 3, 'moved' => 0 );
$from_one                                    = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client, 'stop_after' => 1 ) );
WPCPM_Lock::$held                            = array();
ck( 'and the switch runs from its first step, stamped beside the list',
	array( part( $from_one, 'steps' ), part( $from_one, 'refusal' ), stamped(), option_keys() ),
	array( array( 1 => 'done' ), null, array( 1 ), array( 'earlier', 1 ) ) );

// A way back cut short: the abandon says to finish it first.
list( $wb_a, $wb_b, $wb_d ) = sitting_through_seven( $client, $three_people, array( 'padure@example.org' ) );
$GLOBALS['kill_when']       = static function ( $entry ) { return 'patch' === $entry[0] && array_key_exists( 'people_on_site', $entry[1] ) && empty( $entry[1]['people_on_site'] ); };
back_run();
$GLOBALS['kill_when'] = null;
WPCPM_Lock::$held     = array();
$GLOBALS['writes']    = array();
$cut_then_abandon     = abandon_run();
ck( '--abandon with a way back cut short after step 7: refused with the sentence that says to finish the way back first, and nothing written',
	array( said( $cut_then_abandon ), write_kinds(), stamped(), WPCPM_People_Switch::cut_short() ),
	array( array( 'wpcpm_people_back_unfinished', $back_unfinished ), array( 'take:wpcpm_people_switch', 'release:wpcpm_people_switch' ), array( 1, 2, 3, 4, 5, 6, 7 ), true ) );

echo "\n=== abandon(): the dry run ===\n";

/** The abandon's dry run, as an account: what it answered. */
function abandon_dry( $actor = 3 ) {
	$GLOBALS['said'] = array();
	return WPCPM_People_Switch::abandon(
		array(
			'actor' => $actor,
			'dry'   => true,
			'say'   => static function ( $line ) {
				$GLOBALS['said'][] = $line;
			},
		)
	);
}

/** Everything a dry run must leave as it was. */
function dry_world() {
	return serialize( array( $GLOBALS['opts'], $GLOBALS['settings'], $GLOBALS['enr'], $GLOBALS['pmeta'], $GLOBALS['cron'], count( $GLOBALS['posts'] ), $GLOBALS['mailed'], $GLOBALS['umeta'] ?? array() ) );
}

$dry_last   = 'Dry run: the sitting would be abandoned and the freeze lifted. Nothing was written.';
$dry_lines  = array( 'Dry run: Enrollments removed: 2.', 'Dry run: Registrations back to waiting: 2.', 'Dry run: Registered already email sent: 1.', $dry_last );
$dry_prefix = static function ( $sentence ) { return 'Dry run: ' . $sentence . ' Nothing was written.'; };

list( $ab_a, $ab_b, $ab_d ) = sitting( $client, $three_people, 6, array( 'padure@example.org' ) );
$dry_before                 = dry_world();
$dry                        = abandon_dry();
ck( 'steps 1 to 6 made: what an abandon would do, each line beginning Dry run: and the abandon\'s own count after it, the last saying the freeze would be lifted and that nothing was written; said as it goes',
	array( part( $dry, 'lines' ), $GLOBALS['said'], part( $dry, 'removed' ), part( $dry, 'waiting' ), part( $dry, 'sent' ), part( $dry, 'lifted' ) ),
	array( $dry_lines, $dry_lines, 2, 2, 1, true ) );
ck( 'and nothing written: no lock taken, no marker, no removal, no registration changed, no email, no row',
	array( write_kinds(), dry_world() === $dry_before, $GLOBALS['enr_removes'], program_rows() ),
	array( array(), true, array(), array() ) );
$real = abandon_run();
ck( 'the abandon run after it does what the dry run said, line for line',
	array_map( static function ( $line ) { return 'Dry run: ' . $line; }, array_slice( (array) part( $real, 'lines' ), 0, 3 ) ),
	array_slice( $dry_lines, 0, 3 ) );

list( $ab_a, $ab_b, $ab_d ) = sitting_killed_at_seven( $client, $three_people, array( 'padure@example.org' ), $after_the_patch );
$dry_before                 = dry_world();
$dry_on                     = abandon_dry();
ck( 'the switch killed inside step 7 with the setting on: it says first that the setting would be turned back off, and writes nothing',
	array( part( $dry_on, 'lines' ), write_kinds(), dry_world() === $dry_before, WPCPM_People::on_site() ),
	array( array_merge( array( 'Dry run: the setting would be turned back off.' ), $dry_lines ), array(), true, true ) );

list( $ab_a, $ab_b, $ab_d ) = sitting( $client, $three_people, 6, array( 'padure@example.org' ) );
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
ck( 'the freeze lifted by hand in the middle of the sitting: the counts, and the last line without the freeze',
	array_slice( (array) part( abandon_dry(), 'lines' ), -1 ),
	array( 'Dry run: the sitting would be abandoned. Nothing was written.' ) );

list( $ab_a, $ab_b, $ab_d )              = sitting( $client, $three_people, 6, array( 'padure@example.org' ) );
WPCPM_Lock::$held['wpcpm_people_switch'] = '1900000009';
$dry_running                             = abandon_dry();
ck( 'the switch\'s lock held elsewhere: the refusal the abandon would give, after Dry run: and before Nothing was written, and the lock not asked for',
	array( said( $dry_running ), write_kinds() ),
	array( array( 'wpcpm_people_switch_running', $dry_prefix( $running_line( 1900000009 ) ) ), array() ) );
WPCPM_Lock::$held = array();

ready( array( 1, 2, 3, 4, 5, 6, 7 ), array( 'people_on_site' => true, 'checker_skip_airtable' => true ) );
ck( 'step 7 stamped: the refusal the abandon would give', array( said( abandon_dry() ), write_kinds() ), array( array( 'wpcpm_people_abandon_late', $dry_prefix( $late_sentence ) ), array() ) );

list( $ab_a, $ab_b, $ab_d ) = sitting_killed_at_seven( $client, $three_people, array( 'padure@example.org' ), $after_the_patch );
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ]['abandoning'] = array( 'at' => time(), 'by' => 3, 'frozen' => true, 'back' => true );
$dry_before = dry_world();
ck( 'the setting on, step 7 not stamped and the freeze lifted by hand: the refusal the abandon would give, and the marker of an abandon found there left as it is',
	array( said( abandon_dry() ), write_kinds(), dry_world() === $dry_before ),
	array( array( 'wpcpm_people_abandon_open', $dry_prefix( $open_sentence ) ), array(), true ) );

ready( array() );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = array( 'back' => array( 'at' => 1798425000, 'by' => 3 ) );
ck( 'a way back cut short: the refusal the abandon would give', said( abandon_dry() ), array( 'wpcpm_people_back_unfinished', $dry_prefix( $back_unfinished ) ) );

ready( array() );
$GLOBALS['opts'] = array();
ck( 'nothing stamped and not frozen: one line, that there is no sitting to abandon and nothing was written',
	array( part( abandon_dry(), 'lines' ), write_kinds() ),
	array( array( 'Dry run: there is no sitting to abandon. Nothing was written.' ), array() ) );

echo "\n=== Off: a site that never switched ===\n";

// Nothing stamped, nothing set aside and not frozen, the guard refusing as it does then: the switch writes nothing.
ready();
$GLOBALS['opts']         = array();
$GLOBALS['guard_answer'] = new WP_Error( 'wpcpm_guard_frozen', $frozen_guard );
$never                   = switch_run( array( 'yes' => true, 'actor' => 3, 'client' => $client ) );
ck( 'nothing stamped and not frozen: the switch refuses at step 1 with the guard\'s sentence and writes nothing: no option, no setting, no event, no row, no meta',
	array( part( $never, 'steps' ), array_values( array_filter( write_kinds(), static function ( $kind ) { return 1 === preg_match( '/^(option|patch|schedule|clear|row|umeta|meta|remove|mail|status)/', $kind ); } ) ), $GLOBALS['opts'], program_rows(), WPCPM_Lock::$held ),
	array( array( 1 => 'refused' ), array(), array(), array(), array() ) );
$GLOBALS['writes'] = array();
ck( 'and the way back there answers zeros and writes nothing', array( WPCPM_People_Switch::off( 3 ), $GLOBALS['writes'], WPCPM_People_Switch::earlier() ), array( back_answer( 0, 0 ), array(), array() ) );

echo "\n=== The source check ===\n";
/**
 * The files under a folder that read `people_on_site` by name, or patch it, with their comments taken out.
 *
 * A read is a call of `get_value(` or `get(` whose arguments, or the subscript right after it, name the key or
 * `WPCPM_People::SETTING`; a patch is a call of `WPCPM_Settings::patch(` whose arguments name either.
 *
 * @param string $root The folder.
 * @return array{reads: string[], patches: string[]} Paths relative to the plugin's root.
 */
function setting_by_name( $root ) {
	$plugin = dirname( __DIR__ ) . '/';
	$out    = array(
		'reads'   => array(),
		'patches' => array(),
	);
	$files  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );

	foreach ( $files as $file ) {
		if ( 'php' !== $file->getExtension() ) {
			continue;
		}

		$path   = str_replace( $plugin, '', $file->getPathname() );
		$tokens = array();

		foreach ( token_get_all( (string) file_get_contents( $file->getPathname() ) ) as $token ) {
			if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT, T_WHITESPACE ), true ) ) {
				continue;
			}
			$tokens[] = is_array( $token ) ? $token[1] : $token;
		}

		$count = count( $tokens );

		for ( $i = 0; $i < $count; $i++ ) {
			$name = $tokens[ $i ];

			if ( ! in_array( $name, array( 'get_value', 'get', 'patch' ), true ) || '(' !== ( $tokens[ $i + 1 ] ?? '' ) ) {
				continue;
			}

			if ( 'patch' === $name && ! ( '::' === ( $tokens[ $i - 1 ] ?? '' ) && 'WPCPM_Settings' === ( $tokens[ $i - 2 ] ?? '' ) ) ) {
				continue;
			}

			// The call's arguments, to the parenthesis that closes them, then a subscript right after it.
			$depth = 0;
			$text  = '';
			$j     = $i + 1;

			for ( ; $j < $count; $j++ ) {
				$depth += '(' === $tokens[ $j ] ? 1 : ( ')' === $tokens[ $j ] ? -1 : 0 );
				$text  .= $tokens[ $j ];
				if ( 0 === $depth ) {
					break;
				}
			}

			if ( 'patch' !== $name && '[' === ( $tokens[ $j + 1 ] ?? '' ) ) {
				for ( $k = $j + 1; $k < $count && ']' !== $tokens[ $k ]; $k++ ) {
					$text .= $tokens[ $k ];
				}
			}

			if ( 1 !== preg_match( '/[\'"]people_on_site[\'"]|WPCPM_People::SETTING/', $text ) ) {
				continue;
			}

			$out[ 'patch' === $name ? 'patches' : 'reads' ][] = $path;
		}
	}

	$out['reads']   = array_values( array_unique( $out['reads'] ) );
	$out['patches'] = array_values( array_unique( $out['patches'] ) );
	sort( $out['reads'] );
	sort( $out['patches'] );

	return $out;
}

$by_name = setting_by_name( dirname( __DIR__ ) . '/includes' );
ck( 'outside the reader no file under includes/ reads people_on_site by name',
    array_values( array_diff( $by_name['reads'], array( 'includes/modules/class-wpcpm-people.php' ) ) ),
    array() );
ck( 'and outside the switch none patches it',
    array_values( array_diff( $by_name['patches'], array( 'includes/modules/class-wpcpm-people-switch.php' ) ) ),
    array() );

// The check finds what it is for: a read by name, a read by the constant, a read through the subscript of get(), and a
// patch, each in a file of its own; and a comment that names the key, which is no read.
$probe = wpcpm_test_temp_dir() . 'probe';
mkdir( $probe . '/modules', 0700, true );
file_put_contents( $probe . '/a.php', "<?php\n\$on = WPCPM_Settings::get_value( 'people_on_site', false );\n" );
file_put_contents( $probe . '/modules/b.php', "<?php\n\$on = ! empty( WPCPM_Settings::get_value( WPCPM_People::SETTING ) );\n" );
file_put_contents( $probe . '/c.php', "<?php\n\$on = WPCPM_Settings::get()[ 'people_on_site' ];\n" );
file_put_contents( $probe . '/d.php', "<?php\nWPCPM_Settings::patch(\n\tarray(\n\t\t'people_on_site' => true,\n\t)\n);\n" );
file_put_contents( $probe . '/e.php', "<?php\n// WPCPM_Settings::get_value( 'people_on_site' ) is the reader's.\n\$x = WPCPM_Settings::get_value( 'people_shadow' );\n" );
$found = setting_by_name( $probe );
foreach ( array( 'a.php', 'modules/b.php', 'c.php', 'd.php', 'e.php' ) as $made ) {
	unlink( $probe . '/' . $made );
}
rmdir( $probe . '/modules' );
rmdir( $probe );
$strip = static function ( array $paths ) use ( $probe ) {
	return array_map(
		static function ( $path ) use ( $probe ) {
			return substr( $path, strrpos( $path, basename( $probe ) ) + strlen( basename( $probe ) ) + 1 );
		},
		$paths
	);
};
ck( 'and it names each file that reads or patches the setting elsewhere, and not one whose comment names it',
    array( $strip( $found['reads'] ), $strip( $found['patches'] ) ),
    array( array( 'a.php', 'c.php', 'modules/b.php' ), array( 'd.php' ) ) );

echo "\n=== The allow-list of the setting's names ===\n";
/**
 * Every PHP file under a folder but `bin/` and `docs/`, read with its comments taken out, and in each the
 * `'people_on_site'` literals, the `WPCPM_People::SETTING` constants (with a leading backslash or without), and, in the class that declares it, its own
 * `self::SETTING` (or `static::SETTING`): path => array( literals, constants ), for the files that hold any.
 *
 * @param string $root The folder.
 * @return array
 */
function setting_names( $root ) {
	$root  = rtrim( $root, '/' ) . '/';
	$out   = array();
	$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );

	foreach ( $files as $file ) {
		$path = substr( $file->getPathname(), strlen( $root ) );

		if ( 'php' !== $file->getExtension() || 1 === preg_match( '#^(bin|docs|node_modules|vendor|\.worktrees)/#', $path ) ) {
			continue;
		}

		$tokens = array();

		foreach ( token_get_all( (string) file_get_contents( $file->getPathname() ) ) as $token ) {
			if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT, T_WHITESPACE ), true ) ) {
				continue;
			}
			$tokens[] = is_array( $token ) ? $token[1] : $token;
		}

		$declares = false;
		$count    = count( $tokens );

		for ( $i = 0; $i < $count - 1; $i++ ) {
			if ( 'class' === strtolower( $tokens[ $i ] ) && 'WPCPM_People' === $tokens[ $i + 1 ] ) {
				$declares = true;
			}
		}

		$literals  = 0;
		$constants = 0;

		for ( $i = 0; $i < $count; $i++ ) {
			if ( in_array( $tokens[ $i ], array( "'people_on_site'", '"people_on_site"' ), true ) ) {
				++$literals;
			}
			if ( 'SETTING' === $tokens[ $i ] && '::' === ( $tokens[ $i - 1 ] ?? '' ) ) {
				// PHP 8 reads `\WPCPM_People` as one name, the leading backslash in it; PHP 7.4 as two tokens.
				$owner = strtolower( ltrim( (string) ( $tokens[ $i - 2 ] ?? '' ), '\\' ) );
				if ( 'wpcpm_people' === $owner || ( $declares && in_array( $owner, array( 'self', 'static' ), true ) ) ) {
					++$constants;
				}
			}
		}

		if ( $literals + $constants > 0 ) {
			$out[ $path ] = array( $literals, $constants );
		}
	}

	ksort( $out );

	return $out;
}

ck( 'the setting is named, by its literal or by WPCPM_People::SETTING, in these files only, this many times each: the reader, the switch with its abandon, the settings\' defaults, scope and flags, the screen\'s routing, its save that finishes a way back cut short, its row\'s marks, the sentence of a box left on and the way back\'s stop marked at the box, the second box a way back needs and the keys it is asked for, and the command\'s, its line for a way back another request ended first among them',
	setting_names( dirname( __DIR__ ) ),
	array(
		'includes/class-wpcpm-cli.php'                   => array( 9, 0 ),
		'includes/class-wpcpm-settings-screen.php'       => array( 16, 0 ),
		'includes/class-wpcpm-settings.php'              => array( 3, 0 ),
		'includes/modules/class-wpcpm-people-switch.php' => array( 0, 6 ),
		'includes/modules/class-wpcpm-people.php'        => array( 1, 1 ),
	) );

// The count finds what it is for: a literal, the constant, a class's own constant, in any file; not a comment, not
// another class's own SETTING, and nothing under bin/.
$names_probe = wpcpm_test_temp_dir() . 'names-probe';
mkdir( $names_probe . '/includes', 0700, true );
mkdir( $names_probe . '/bin', 0700, true );
file_put_contents( $names_probe . '/includes/a.php', "<?php\n// 'people_on_site' in a comment.\n\$on = WPCPM_Settings::get_value( 'people_on_site' );\n\$or = WPCPM_Settings::get_value( WPCPM_People::SETTING );\n" );
file_put_contents( $names_probe . '/includes/b.php', "<?php\nclass WPCPM_People { const SETTING = \"people_on_site\"; public static function on() { return self::SETTING; } }\n" );
file_put_contents( $names_probe . '/includes/c.php', "<?php\nclass WPCPM_Other { const SETTING = 'other'; public static function on() { return self::SETTING; } }\n" );
file_put_contents( $names_probe . '/bin/d.php', "<?php\n\$x = 'people_on_site';\n" );
// The constant named from the global namespace, with a leading backslash, as a namespaced file must name it.
file_put_contents( $names_probe . '/includes/e.php', "<?php\nnamespace Elsewhere;\n\$on = \\WPCPM_Settings::get_value( \\WPCPM_People::SETTING );\n" );
$names_found = setting_names( $names_probe );
foreach ( array( 'includes/a.php', 'includes/b.php', 'includes/c.php', 'bin/d.php', 'includes/e.php' ) as $made ) {
	unlink( $names_probe . '/' . $made );
}
rmdir( $names_probe . '/includes' );
rmdir( $names_probe . '/bin' );
rmdir( $names_probe );
ck( 'and it counts what it is for, in any file, the constant with a leading backslash too, and nothing else', $names_found, array( 'includes/a.php' => array( 1, 1 ), 'includes/b.php' => array( 1, 1 ), 'includes/e.php' => array( 0, 1 ) ) );

echo "\n=== The saved comparison, deleted once the 30 days after the switch end (owner, 16 Dec 2026) ===\n";
// The comparison's class is the real one: `read()` puts the counts together from the stored parts, and reads nothing
// else. The deletion's class is loaded when it is there, so each check below fails, and none dies, on a tree without it.
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-parity.php';
$retention_file = __DIR__ . '/../includes/modules/class-wpcpm-people-parity-retention.php';
if ( file_exists( $retention_file ) ) {
	require_once $retention_file;
}
$retention_src = file_exists( $retention_file ) ? (string) file_get_contents( $retention_file ) : '';

/** The deletion's daily run: what it answered, 'killed' when the process was killed, or 'missing' with no class. */
function retention_run() {
	if ( ! is_callable( array( 'WPCPM_People_Parity_Retention', 'run' ) ) ) {
		return 'missing';
	}
	try {
		return WPCPM_People_Parity_Retention::run();
	} catch ( Killed $killed ) {
		unset( $killed );
		return 'killed';
	}
}

/**
 * A saved comparison of two invented students and one invented mentor, as `WPCPM_People_Parity::save()` keeps one: its
 * rows name them, their addresses, a username, their keys and an answer; its counts hold, besides the numbers, a key
 * that is an address, a key that is a person's key and a value that is a username, which the record must not keep.
 */
function retention_report() {
	return array(
		'built'    => 1797000000,
		'fill'     => array( 'started' => 1796999900, 'finished' => 1796999990, 'groups' => array( 'students', 'mentors' ), 'complete' => true, 'short' => array(), 'written' => 3, 'unchanged' => 0, 'error' => '', 'skipped' => false ),
		'compared' => array( 'students', 'mentors' ),
		'parts'    => array(
			'students' => array(
				'compared' => 1796999990,
				'started'  => 1796999900,
				'problems' => array( array( 'case' => 'no_account', 'blocks' => true, 'who' => 'Zofia Wymyślona, zofia.wymyslona@example.org', 'records' => array( 'recINVENTEDZW0001' ), 'note' => 'zofiawymyslona holds no account yet.' ) ),
				'rows'     => array( array( 'case' => 'answers_differ', 'blocks' => false, 'who' => 'ignacy.zmyslony@example.org', 'records' => array( 'enrINVENTEDIZ0002' ), 'note' => '' ) ),
				'answers'  => array( array( 'key' => 'enrINVENTEDIZ0002', 'field' => 'name', 'copies' => 'Ignacy Zmyślony', 'record' => 'Ignacy Zmyslony' ) ),
				'counts'   => array(
					'students_rows'     => 2,
					'persons'           => 2,
					'by_state'          => array( 'enrolled' => 1, 'graduated' => 1, 'zofia.wymyslona@example.org' => 1 ),
					'answers_compared'  => 2,
					'compared_by_state' => array( 'copies' => array( 'enrolled' => 2 ), 'record' => array( 'enrolled' => 1, 'graduated' => 1 ) ),
					'enrINVENTEDIZ0002' => 1,
					'last_username'     => 'zofiawymyslona',
				),
				'flags'    => array(),
			),
			'mentors'  => array(
				'compared' => 1796999990,
				'started'  => 1796999900,
				'problems' => array(),
				'rows'     => array( array( 'case' => 'mentors_no_account', 'blocks' => false, 'who' => 'Marta Nieistniejąca, marta.nieistniejaca@example.org', 'records' => array( 'recINVENTEDMN0003' ), 'note' => '' ) ),
				'answers'  => array(),
				'counts'   => array( 'mentors_rows' => 1, 'mentors_by_state' => array( 'active' => 1 ), 'answers_compared' => 1 ),
				'flags'    => array(),
			),
		),
		'files'    => array(),
	);
}

/** The words of the invented people a check looks for: names, addresses, the username and their keys. */
$retention_words = array( 'Zofia', 'Wymyślona', 'Ignacy', 'Zmyślony', 'Zmyslony', 'Marta', 'Nieistniejąca', 'zofia.wymyslona', 'ignacy.zmyslony', 'marta.nieistniejaca', '@example.org', 'zofiawymyslona', 'INVENTED' );

/** The words of `$words` the given value holds, serialized as the options table keeps it. */
function retention_found( $value, array $words ) {
	$stored = serialize( $value );
	return array_values( array_filter( $words, static function ( $word ) use ( $stored ) { return false !== strpos( $stored, $word ); } ) );
}

/**
 * A site that switched: steps 1 to 8 stamped, a minute apart, the eighth `$days` days ago; the setting as given; the
 * saved comparison of the invented people; nothing booked, no lock held, an empty log.
 *
 * @param float $days How long ago the eighth step was stamped, in days.
 * @param bool  $on   Whether the site keeps the record.
 */
function retention_site( $days, $on = true ) {
	$open  = time() - (int) round( $days * DAY_IN_SECONDS );
	$steps = array();
	foreach ( range( 1, 8 ) as $n ) {
		$steps[ $n ] = array( 'at' => $open - ( 8 - $n ) * 60, 'by' => 3, 'facts' => array() );
	}
	fresh( array( 'people_on_site' => $on ), array( WPCPM_People_Switch::OPT_STEPS => $steps, 'wpcpm_people_parity' => retention_report() ) );
	WPCPM_Lock::$held     = array();
	WPCPM_Lock::$ttls     = array();
	$GLOBALS['kill_when']   = null;
	$GLOBALS['kill_before'] = null;
}

/** The record the deletion kept in the switch's record, its time read as whether it is one, no later than now. */
function retention_record() {
	$steps  = get_option( WPCPM_People_Switch::OPT_STEPS, array() );
	$record = is_array( $steps ) && isset( $steps['parity'] ) ? $steps['parity'] : null;
	if ( is_array( $record ) && array_key_exists( 'deleted', $record ) ) {
		$record['deleted'] = (int) $record['deleted'] > 0 && (int) $record['deleted'] <= time();
	}
	return $record;
}

/** The counts the deletion keeps of `retention_report()`: those `read()` puts together, numbers only. */
$retention_counts = array(
	'students_rows'     => 2,
	'persons'           => 2,
	'by_state'          => array( 'enrolled' => 1, 'graduated' => 1 ),
	'answers_compared'  => 3,
	'compared_by_state' => array( 'copies' => array( 'enrolled' => 2 ), 'record' => array( 'enrolled' => 1, 'graduated' => 1 ) ),
	'mentors_rows'      => 1,
	'mentors_by_state'  => array( 'active' => 1 ),
	'answers_differ'    => 1,
	'by_case'           => array(
		'no_account'         => array( 'blocking' => 1, 'good_to_know' => 0 ),
		'answers_differ'     => array( 'blocking' => 0, 'good_to_know' => 1 ),
		'mentors_no_account' => array( 'blocking' => 0, 'good_to_know' => 1 ),
	),
);

$retention_days = class_exists( 'WPCPM_People_Parity_Retention' ) && defined( 'WPCPM_People_Parity_Retention::DAYS' ) ? WPCPM_People_Parity_Retention::DAYS : null;
ck( 'item 1: the 30 days are one named constant, whose docblock cites the design\'s sentence of the way back',
	array( $retention_days, false !== strpos( $retention_src, '"Airtable' . "\n\t * is frozen, not deleted, for 30 days after the switch, and the syncs' code stays for those 30 days\"" ), substr_count( $retention_src, 'const DAYS' ) ),
	array( 30, true, 1 ) );

retention_site( 29 );
$retention_29 = retention_run();
ck( 'item 1: 29 days after the eighth step nothing is deleted, nothing is written and no lock is taken',
	array( $retention_29, get_option( 'wpcpm_people_parity' ) === retention_report(), retention_record(), $GLOBALS['writes'] ),
	array( 'not_due', true, null, array() ) );

retention_site( 30 - 60 / DAY_IN_SECONDS );
ck( 'item 1: a minute short of the 30 days, still nothing', array( retention_run(), get_option( 'wpcpm_people_parity' ) === retention_report() ), array( 'not_due', true ) );

retention_site( 30 );
$retention_30 = retention_run();
ck( 'item 1 and 2: 30 days after the eighth step the comparison is deleted, and the run answers so',
	array( $retention_30, get_option( 'wpcpm_people_parity', 'gone' ) ),
	array( 'deleted', 'gone' ) );
ck( 'item 2: under the switch\'s lock and then the fill\'s, as the erasure takes them, the counts kept before the one delete, the locks let go in the other order',
	write_kinds(),
	array( 'take:wpcpm_people_switch', 'take:wpcpm_people_fill', 'option:' . WPCPM_People_Switch::OPT_STEPS, 'option:wpcpm_people_parity', 'release:wpcpm_people_fill', 'release:wpcpm_people_switch' ) );
ck( 'item 2: each lock taken for the erasure\'s two minutes, and none still held',
	array( WPCPM_Lock::$ttls, WPCPM_Lock::$held ),
	array( array( array( 'take', 'wpcpm_people_switch', 120 ), array( 'take', 'wpcpm_people_fill', 120 ) ), array() ) );
ck( 'item 4: the switch\'s record keeps the deletion\'s time, the comparison\'s built time and its counts as read() puts them together, numbers only',
	retention_record(),
	array( 'deleted' => true, 'built' => 1797000000, 'counts' => $retention_counts ) );
ck( 'item 4: and nothing else of the switch\'s record changed, its eight stamps kept as they were',
	array_keys( (array) get_option( WPCPM_People_Switch::OPT_STEPS ) ),
	array( 1, 2, 3, 4, 5, 6, 7, 8, 'parity' ) );
ck( 'item 4: the stored record holds no name, address, username or key of the invented people, and no answer',
	retention_found( get_option( WPCPM_People_Switch::OPT_STEPS ), $retention_words ),
	array() );
ck( 'item 4: the comparison held them all before, so the check looks for what was there',
	retention_found( retention_report(), $retention_words ),
	$retention_words );
ck( 'item 4: the switch\'s step 1 keeps the comparing fill\'s facts, not these counts, so the counts are kept here and not left to it',
	array( false !== strpos( (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-people-switch.php' ), "foreach ( array( 'complete', 'changed', 'new', 'gone', 'seconds' ) as \$count ) {" ), preg_match_all( '/by_case|answers_compared|students_rows|WPCPM_People_Parity::read/', (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-people-switch.php' ) ) ),
	array( true, 0 ) );

$GLOBALS['writes'] = array();
$retention_again   = retention_run();
ck( 'item 2: run again, it finds the deletion made and does nothing: no lock, no write, the record as it was',
	array( $retention_again, $GLOBALS['writes'], retention_record() ),
	array( 'done', array(), array( 'deleted' => true, 'built' => 1797000000, 'counts' => $retention_counts ) ) );

retention_site( 33 );
ck( 'item 2: a run missed on the thirtieth day deletes at the next one',
	array( retention_run(), get_option( 'wpcpm_people_parity', 'gone' ), retention_record()['built'] ?? null ),
	array( 'deleted', 'gone', 1797000000 ) );

retention_site( 31 );
unset( $GLOBALS['opts']['wpcpm_people_parity'] );
ck( 'item 2 and 4: no comparison saved at the time: the deletion is still kept, with no counts, and no delete is made',
	array( retention_run(), retention_record(), in_array( 'option:wpcpm_people_parity', write_kinds(), true ) ),
	array( 'deleted', array( 'deleted' => true, 'built' => 0, 'counts' => array() ), false ) );

retention_site( 31 );
WPCPM_Lock::$held['wpcpm_people_fill'] = 'a fill';
$retention_busy                        = retention_run();
ck( 'item 2: the fill\'s lock held: nothing deleted, nothing kept, the switch\'s lock let go',
	array( $retention_busy, get_option( 'wpcpm_people_parity' ) === retention_report(), retention_record(), WPCPM_Lock::$held ),
	array( 'busy', true, null, array( 'wpcpm_people_fill' => 'a fill' ) ) );
WPCPM_Lock::$held = array();
ck( 'item 2: and the next run deletes it', array( retention_run(), get_option( 'wpcpm_people_parity', 'gone' ) ), array( 'deleted', 'gone' ) );

retention_site( 31 );
$GLOBALS['kill_when'] = static function ( $entry ) { return array( 'option', WPCPM_People_Switch::OPT_STEPS ) === $entry; };
$retention_killed     = retention_run();
$retention_kept       = get_option( WPCPM_People_Switch::OPT_STEPS )['parity'] ?? null;
ck( 'item 2: killed between the counts and the delete: both locks let go in the finally, the comparison still there',
	array( $retention_killed, WPCPM_Lock::$held, get_option( 'wpcpm_people_parity' ) === retention_report() ),
	array( 'killed', array(), true ) );
$GLOBALS['writes'] = array();
ck( 'item 2: the next run deletes it and keeps the counts it kept, unchanged',
	array( retention_run(), get_option( 'wpcpm_people_parity', 'gone' ), get_option( WPCPM_People_Switch::OPT_STEPS )['parity'] ?? null, write_kinds() ),
	array( 'deleted', 'gone', $retention_kept, array( 'take:wpcpm_people_switch', 'take:wpcpm_people_fill', 'option:wpcpm_people_parity', 'release:wpcpm_people_fill', 'release:wpcpm_people_switch' ) ) );

retention_site( 45, false );
$GLOBALS['cron']['wpcpm_people_parity_delete'] = array( 'at' => time(), 'every' => 'daily' );
ck( 'item 1: the setting off, 45 days on: nothing deleted, nothing kept, and the event cleared',
	array( retention_run(), get_option( 'wpcpm_people_parity' ) === retention_report(), retention_record(), write_kinds() ),
	array( 'off', true, null, array( 'clear:wpcpm_people_parity_delete' ) ) );

retention_site( 31 );
$retention_steps = get_option( WPCPM_People_Switch::OPT_STEPS );
unset( $retention_steps[8] );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = $retention_steps;
ck( 'item 1: the eighth step not stamped: nothing, however long ago the others were', array( retention_run(), retention_record() ), array( 'not_due', null ) );

// A way back after the deletion, a real one: the sitting, its eighth step 31 days ago, the comparison deleted.
sitting_through_seven( $client, $three_people, array( 'padure@example.org' ) );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ][8] = array( 'at' => time() - 31 * DAY_IN_SECONDS, 'by' => 3, 'facts' => array() );
$GLOBALS['opts']['wpcpm_people_parity']               = retention_report();
$retention_deleted                                    = retention_run();
$retention_back                                       = back_run();
$retention_earlier                                    = WPCPM_People_Switch::earlier();
$retention_set                                        = end( $retention_earlier );
ck( 'way back: the sitting whose comparison was deleted goes back, and is set aside with its record of the deletion',
	array( $retention_deleted, is_array( $retention_back ) && null === ( $retention_back['refusal'] ?? null ), option_keys(), isset( $retention_set['steps']['parity']['deleted'] ), $retention_set['steps']['parity']['built'] ?? null ),
	array( 'deleted', true, array( 'earlier' ), true, 1797000000 ) );
$GLOBALS['opts']['wpcpm_people_parity'] = retention_report();
$GLOBALS['writes']                      = array();
ck( 'way back: a comparison saved again after it is deleted by nothing, however long ago the set aside sitting\'s eighth step was, and the event is cleared',
	array( retention_run(), get_option( 'wpcpm_people_parity' ) === retention_report(), is_callable( array( 'WPCPM_People_Parity_Retention', 'deleted' ) ) ? WPCPM_People_Parity_Retention::deleted() : null, write_kinds() ),
	array( 'off', true, 0, array( 'clear:wpcpm_people_parity_delete' ) ) );

// A later sitting: switched on again, its own eighth step 29 days ago, the set aside one 60 days ago.
$retention_later = array( 'earlier' => $retention_earlier );
foreach ( range( 1, 8 ) as $n ) {
	$retention_later[ $n ] = array( 'at' => time() - 29 * DAY_IN_SECONDS - ( 8 - $n ) * 60, 'by' => 3, 'facts' => array() );
}
$retention_later['earlier'][ count( $retention_later['earlier'] ) - 1 ]['steps'][8]['at'] = time() - 60 * DAY_IN_SECONDS;
fresh( array( 'people_on_site' => true ), array( WPCPM_People_Switch::OPT_STEPS => $retention_later, 'wpcpm_people_parity' => retention_report() ) );
ck( 'way back: a later sitting counts its own 30 days, not the set aside one\'s, so 29 days after its eighth step nothing goes',
	array( retention_run(), get_option( 'wpcpm_people_parity' ) === retention_report(), retention_record() ),
	array( 'not_due', true, null ) );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ][8]['at'] = time() - 30 * DAY_IN_SECONDS;
ck( 'way back: and at its own 30 days the comparison goes, the earlier sitting\'s record kept as it was set aside',
	array( retention_run(), get_option( 'wpcpm_people_parity', 'gone' ), retention_record()['built'] ?? null, get_option( WPCPM_People_Switch::OPT_STEPS )['earlier'] === $retention_later['earlier'] ),
	array( 'deleted', 'gone', 1797000000, true ) );

// The booking. The switch books when it stamps its eighth step (the mail checks below run that step whole); a site that
// switched before this release has its eighth step stamped and nothing booked, so `init` books while the setting is on.
fresh( array( 'people_on_site' => true ) );
$retention_book = is_callable( array( 'WPCPM_People_Parity_Retention', 'book' ) );
if ( $retention_book ) {
	WPCPM_People_Parity_Retention::book();
	WPCPM_People_Parity_Retention::book();
}
ck( 'item 2: book() books one daily event, an hour on, however often it is asked',
	array( $retention_book, write_kinds(), $GLOBALS['cron']['wpcpm_people_parity_delete']['every'] ?? null, ( $GLOBALS['cron']['wpcpm_people_parity_delete']['at'] ?? 0 ) - time() > 3500 ),
	array( true, array( 'schedule:wpcpm_people_parity_delete' ), 'daily', true ) );
fresh( array( 'people_on_site' => false ) );
if ( is_callable( array( 'WPCPM_People_Parity_Retention', 'schedule' ) ) ) {
	WPCPM_People_Parity_Retention::schedule();
}
$retention_off_cron = $GLOBALS['cron'];
fresh( array( 'people_on_site' => true ) );
if ( is_callable( array( 'WPCPM_People_Parity_Retention', 'schedule' ) ) ) {
	WPCPM_People_Parity_Retention::schedule();
}
ck( 'item 2: on init it books nothing while the setting is off, and the daily event once it is on',
	array( $retention_off_cron, array_keys( $GLOBALS['cron'] ) ),
	array( array(), array( 'wpcpm_people_parity_delete' ) ) );

$retention_main = (string) file_get_contents( __DIR__ . '/../wpcredits-program-manager.php' );
ck( 'item 2: the daily event calls a listener that answers nothing, and that listener runs the deletion',
	array(
		false !== strpos( $retention_src, "add_action( self::CRON, array( __CLASS__, 'daily' ) );" ),
		is_callable( array( 'WPCPM_People_Parity_Retention', 'daily' ) ) && 'void' === (string) ( new ReflectionMethod( 'WPCPM_People_Parity_Retention', 'daily' ) )->getReturnType(),
		1 === preg_match( '/public static function daily\(\): void \{\s*self::run\(\);\s*\}/', $retention_src ),
	),
	array( true, true, true )
);

$retention_out  = (string) file_get_contents( __DIR__ . '/../uninstall.php' );
$retention_cron = class_exists( 'WPCPM_People_Parity_Retention' ) ? WPCPM_People_Parity_Retention::CRON : '';
ck( 'item 2: the plugin loads the class, starts it in wpcpm_bootstrap(), and clears its event at deactivation and at uninstall, by the name the class keeps',
	array(
		false !== strpos( $retention_main, "require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-parity-retention.php';" ),
		1 === preg_match( '/function wpcpm_bootstrap\(\) \{(?:(?!\n\}).)*?\n\tWPCPM_People_Parity_Retention::init\(\);/s', $retention_main ),
		1 === preg_match( "/function wpcpm_deactivate\\(\\) \\{(?:(?!\\n\\}).)*?\\n\\twp_unschedule_hook\\( '" . $retention_cron . "' \\);/s", $retention_main ),
		substr_count( $retention_out, "wp_unschedule_hook( '" . $retention_cron . "' );" ),
		$retention_cron,
	),
	array( true, true, true, 1, 'wpcpm_people_parity_delete' ) );

$retention_locks = class_exists( 'WPCPM_People_Parity_Retention' ) ? ( new ReflectionClassConstant( 'WPCPM_People_Parity_Retention', 'LOCKS' ) )->getValue() : array();
$retention_steps = class_exists( 'WPCPM_People_Parity_Retention' ) ? ( new ReflectionClassConstant( 'WPCPM_People_Parity_Retention', 'STEPS' ) )->getValue() : '';
ck( 'item 2: the locks are the switch\'s and the fill\'s, in the erasure\'s order, and the record is the switch\'s own option',
	array( $retention_locks, 1 === preg_match( "/const LOCK = 'wpcpm_people_fill';/", (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-people-fill.php' ) ), false !== strpos( (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-people-privacy.php' ), "foreach ( array( 'wpcpm_people_switch', 'wpcpm_people_fill' ) as \$lock ) {" ), $retention_steps ),
	array( array( WPCPM_People_Switch::LOCK, 'wpcpm_people_fill' ), true, true, WPCPM_People_Switch::OPT_STEPS ) );
ck( 'item 2: the one delete is the comparison\'s option, the one write the switch\'s record, and the locks are let go in a finally',
	array( substr_count( $retention_src, 'delete_option(' ), substr_count( $retention_src, 'delete_option( WPCPM_People_Parity::OPT )' ), substr_count( $retention_src, 'update_option(' ), substr_count( $retention_src, 'update_option( self::STEPS, $steps, false )' ), preg_match_all( '/\badd_option\(|\bset_transient\(|\bdelete_transient\(|\bwp_delete_post\(|\bdelete_post_meta\(|\bdelete_user_meta\(/', $retention_src ), 1 === preg_match( '/\} finally \{\s*foreach \( array_reverse\( \$held, true \) as \$lock => \$token \) \{\s*WPCPM_Lock::release\( \$lock, \$token \);/', $retention_src ) ),
	array( 1, 1, 1, 1, 0, true ) );
ck( 'plain hyphens in the class: no em or en dash', preg_match( '/\x{2014}|\x{2013}/u', $retention_src ), 0 );
// A cached list of options that names the option is dropped whole. It is never written back with the name taken out:
// another request may change another option between the read of the list and that write.
ck( 'item 2: letting go of an option\'s copies drops a cached list that names it and writes no list back',
	array( substr_count( $retention_src, 'wp_cache_set(' ), substr_count( $retention_src, "wp_cache_delete( \$list, 'options' );" ), substr_count( $retention_src, "wp_cache_delete( \$name, 'options' );" ) ),
	array( 0, 1, 1 ) );

// Fix 4 of the look: the delete refused after the counts were kept. The run answers something other than `deleted`,
// keeps the counts, lets both locks go, and the next daily run deletes the comparison and keeps the counts unchanged.
retention_site( 31 );
$GLOBALS['refuse_delete'] = 'wpcpm_people_parity';
$retention_refused        = retention_run();
$retention_refused_kept   = get_option( WPCPM_People_Switch::OPT_STEPS )['parity'] ?? null;
ck( 'fix 4: the delete refused: the run answers undeleted, the counts are kept, the comparison is still there, both locks let go',
	array( $retention_refused, is_array( $retention_refused_kept ) && isset( $retention_refused_kept['deleted'] ), get_option( 'wpcpm_people_parity' ) === retention_report(), WPCPM_Lock::$held ),
	array( 'undeleted', true, true, array() ) );
unset( $GLOBALS['refuse_delete'] );
ck( 'fix 4: the next daily run deletes it, the counts kept as the first run kept them',
	array( retention_run(), get_option( 'wpcpm_people_parity', 'gone' ), get_option( WPCPM_People_Switch::OPT_STEPS )['parity'] ?? null ),
	array( 'deleted', 'gone', $retention_refused_kept ) );

// Fix 3 of the look: the setting off in the sitting that was deleted (a way back cut short), a fill saves the comparison
// again; on again in that sitting, the next daily run deletes it and keeps the counts it kept at the first deletion.
retention_site( 31 );
retention_run();
$retention_first                                           = get_option( WPCPM_People_Switch::OPT_STEPS )['parity'] ?? null;
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ]['back'] = array( 'at' => time() - 600, 'by' => 3, 'kept' => 0 );
$GLOBALS['settings']['people_on_site']                     = false;
$retention_resaved                                         = WPCPM_People_Parity::save( retention_report() );
$retention_off                                             = is_callable( array( 'WPCPM_People_Parity_Retention', 'deleted' ) ) ? WPCPM_People_Parity_Retention::deleted() : null;
$GLOBALS['settings']['people_on_site']                     = true;
ck( 'fix 3: a way back cut short after the deletion: the comparison is saved again, deleted() says 0 with the setting off; on again, the next run deletes it, the first counts kept',
	array( $retention_resaved, $retention_off, retention_run(), get_option( 'wpcpm_people_parity', 'gone' ), get_option( WPCPM_People_Switch::OPT_STEPS )['parity'] ?? null ),
	array( true, 0, 'deleted', 'gone', $retention_first ) );

// Fix 2 of the look: on a switched site once the comparison was deleted, the dry run's line for the report says when it
// was deleted, in UTC, and asks for no fill; every other line is as before. Before the deletion, the guard's own line.
$retention_met = static function ( $sixth ) {
	$lines = array();
	foreach ( range( 1, 12 ) as $n ) {
		$lines[] = 6 === $n ? '6. ' . $sixth : $n . '. Met.';
	}
	$lines[] = 'The switch would clear the keys of 2 accounts that hold no record.';
	return $lines;
};
ready();
retention_site( 29 );
$GLOBALS['guard_all'] = array_merge( array_fill_keys( WPCPM_People_Guard::CONDITIONS, true ), array( 'blocking' => new WP_Error( 'wpcpm_guard_blocking', $blocking_line ) ) );
ck( 'fix 2: in the 30 days the dry run\'s line for the report is the guard\'s, as before', part( switch_run( array( 'dry' => true, 'yes' => true ) ), 'lines' ), $retention_met( $blocking_line ) );
retention_site( 31 );
retention_run();
$retention_gone_at = (int) ( get_option( WPCPM_People_Switch::OPT_STEPS )['parity']['deleted'] ?? 0 );
$GLOBALS['writes'] = array();
ck( 'fix 2: once the comparison was deleted, the dry run\'s line for the report says when, in UTC, once 30 days had passed since the switch, and asks for no fill; nothing written',
	array( part( switch_run( array( 'dry' => true, 'yes' => true ) ), 'lines' ), $retention_gone_at > 0, array_values( array_filter( write_kinds(), static function ( $kind ) { return 0 !== strpos( $kind, 'to_clear' ) && 0 !== strpos( $kind, 'facts' ) && 0 !== strpos( $kind, 'all' ); } ) ) ),
	array( $retention_met( 'The saved comparison was deleted on ' . gmdate( 'l j F Y, H:i', $retention_gone_at ) . ' UTC, once 30 days had passed since the switch, as planned.' ), true, array() ) );

/** The mail checks run over their own WordPress stand-ins and real stores in a fresh process. */
function mail_switch_harness() {
	return <<<'MAIL_SWITCH_PHP'
<?php

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['posts']         = array();
$GLOBALS['pmeta']         = array();
$GLOBALS['post_types']    = array();
$GLOBALS['post_statuses'] = array();
$GLOBALS['hooks']         = array();
$GLOBALS['calls']         = array();
$GLOBALS['queries']       = array();
$GLOBALS['mails']         = array();
$GLOBALS['remote']        = array();
$GLOBALS['actions']       = array();
$GLOBALS['fired']         = array();
$GLOBALS['opts']          = array();
$GLOBALS['events']        = array();

$GLOBALS['request_copies'] = false;
$GLOBALS['pcopies']        = array();
$GLOBALS['mcopies']        = array();

$GLOBALS['qcopies']        = array();
$GLOBALS['post_loads']     = array();
$GLOBALS['meta_loads']     = array();
$GLOBALS['cache_deletes']  = array();

class WP_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_data( $code = '' ) {
		return $this->data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}
}

class WP_Post {
	public $ID          = 0;
	public $post_type   = 'post';
	public $post_status = 'draft';
	public $post_title  = '';
	public $post_name   = '';
	public $post_author = '0';
	public $post_content = '';
	public $post_date_gmt = '';
}

function wpcpm_test_call( $name, $args ) {
	$GLOBALS['calls'][] = array( $name, $args );
}

function wpcpm_test_calls( $name ) {
	return count(
		array_filter(
			$GLOBALS['calls'],
			static function ( $call ) use ( $name ) {
				return $call[0] === $name;
			}
		)
	);
}

function wpcpm_test_writes() {
	return array(
		'wp_insert_post'   => wpcpm_test_calls( 'wp_insert_post' ),
		'wp_update_post'   => wpcpm_test_calls( 'wp_update_post' ),
		'update_post_meta' => wpcpm_test_calls( 'update_post_meta' ),
		'add_post_meta'    => wpcpm_test_calls( 'add_post_meta' ),
		'delete_post_meta' => wpcpm_test_calls( 'delete_post_meta' ),
	);
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function __( $text, $domain = null ) {
	return $text;
}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][] = array( $hook, $callback, $priority, $args );
}

function do_action( $hook, ...$args ) {
	wpcpm_test_call( 'do_action', array( $hook ) );
	$GLOBALS['actions'][] = array_merge( array( $hook ), $args );
	$GLOBALS['fired'][]   = $hook;
	$GLOBALS['events'][]  = 'action ' . $hook;
	$hooks = $GLOBALS['hooks'];
	usort( $hooks, static function ( $a, $b ) { return $a[2] <=> $b[2]; } );
	foreach ( $hooks as $row ) {
		if ( $row[0] === $hook ) { call_user_func_array( $row[1], array_slice( $args, 0, $row[3] ) ); }
	}
}

function register_post_type( $type, $args ) {
	$GLOBALS['post_types'][ $type ] = $args;
}

function register_post_status( $status, $args = array() ) {
	wpcpm_test_call( 'register_post_status', array( $status ) );
	$GLOBALS['post_statuses'][ $status ] = $args;
}

function wpcpm_test_registered_statuses() {
	return array_merge( array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit' ), array_keys( $GLOBALS['post_statuses'] ) );
}

function update_meta_cache( $type, $ids ) { wpcpm_test_call( 'update_meta_cache', array( $type, $ids ) ); }

function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function sanitize_text_field( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function sanitize_textarea_field( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function absint( $number ) {
	return abs( (int) $number );
}

function wp_date( $format, $timestamp = null, $zone = null ) {
	$GLOBALS['date_calls'][] = array( $format, $timestamp, $zone ? $zone->getName() : '' );
	return ( new DateTimeImmutable( '@' . (int) $timestamp ) )->setTimezone( $zone ?: new DateTimeZone( 'UTC' ) )->format( $format );
}

function get_post_time( $format, $gmt = false, $post = null, $translate = false ) {
	$id = (int) ( is_object( $post ) ? $post->ID : $post );
	return isset( $GLOBALS['audit_clock'][ $id ] ) ? $GLOBALS['audit_clock'][ $id ] : 1764000000 + $id;
}

function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {
	wpcpm_test_call( '_prime_post_caches', array( array_map( 'intval', (array) $ids ), $update_term_cache, $update_meta_cache ) );

	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		foreach ( (array) $ids as $id ) {
			wpcpm_test_copy_post( $id );

			if ( $update_meta_cache ) {
				wpcpm_test_copy_meta( $id );
			}
		}
	}
}

function wpcpm_test_copy_post( $id ) {
	if ( ! array_key_exists( (int) $id, $GLOBALS['pcopies'] ) ) {
		$GLOBALS['post_loads'][]         = (int) $id;
		$GLOBALS['pcopies'][ (int) $id ] = isset( $GLOBALS['posts'][ (int) $id ] ) ? clone $GLOBALS['posts'][ (int) $id ] : null;
	}
}

function wpcpm_test_copy_meta( $id ) {
	if ( ! array_key_exists( (int) $id, $GLOBALS['mcopies'] ) ) {
		$GLOBALS['meta_loads'][]         = (int) $id;
		$GLOBALS['mcopies'][ (int) $id ] = isset( $GLOBALS['pmeta'][ (int) $id ] ) ? $GLOBALS['pmeta'][ (int) $id ] : array();
	}
}

function wpcpm_test_table_meta( $id, $key ) {
	return isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();
}

function wp_cache_delete( $key, $group = '' ) {
	$GLOBALS['cache_deletes'][] = array( $key, $group );

	if ( 'posts' === $group ) {
		unset( $GLOBALS['pcopies'][ (int) $key ] );
	}

	if ( 'post_meta' === $group ) {
		unset( $GLOBALS['mcopies'][ (int) $key ] );
	}

	return true;
}

function wpcpm_test_new_request( $copies ) {
	$GLOBALS['request_copies'] = (bool) $copies;
	$GLOBALS['pcopies']        = array();
	$GLOBALS['mcopies']        = array();
	$GLOBALS['qcopies']        = array();
	$GLOBALS['post_loads']     = array();
	$GLOBALS['meta_loads']     = array();
	$GLOBALS['cache_deletes']  = array();
	$GLOBALS['actions']        = array();
}

function wpcpm_test_other_request( callable $work ) {
	$mine = array();

	foreach ( array( 'pcopies', 'mcopies', 'qcopies', 'post_loads', 'meta_loads', 'cache_deletes', 'actions' ) as $kept ) {
		$mine[ $kept ]     = $GLOBALS[ $kept ];
		$GLOBALS[ $kept ] = array();
	}

	try {
		return $work();
	} finally {
		foreach ( $mine as $kept => $value ) {
			$GLOBALS[ $kept ] = $value;
		}
	}
}

function wpcpm_test_primed() {
	$primed = array();

	foreach ( $GLOBALS['calls'] as $call ) {
		if ( '_prime_post_caches' === $call[0] ) {
			$primed[] = $call[1];
		}
	}

	return $primed;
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

	if ( 'wpcpm_audit_entry' === ( $postarr['post_type'] ?? '' ) ) {
		$GLOBALS['events'][] = 'history row';

		if ( isset( $GLOBALS['on_audit_insert'] ) && is_callable( $GLOBALS['on_audit_insert'] ) ) {
			$hook                       = $GLOBALS['on_audit_insert'];
			$GLOBALS['on_audit_insert'] = null;
			$hook();
		}
	}

	if ( ! empty( $GLOBALS['insert_fails'] ) || ( isset( $GLOBALS['insert_fails_type'] ) && $GLOBALS['insert_fails_type'] === ( $postarr['post_type'] ?? '' ) ) ) {
		return $wp_error ? new WP_Error( 'db_insert_error', 'refused' ) : 0;
	}

	$postarr                  = wp_unslash( $postarr );
	$GLOBALS['posts_next_id'] = isset( $GLOBALS['posts_next_id'] ) ? $GLOBALS['posts_next_id'] : 100;
	$id                       = $GLOBALS['posts_next_id']++;
	$post                     = new WP_Post();

	foreach ( array( 'post_type', 'post_status', 'post_title', 'post_name', 'post_content' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$post->$field = $postarr[ $field ];
		}
	}

	$post->post_date_gmt = gmdate( 'Y-m-d H:i:s' );
	$post->ID          = $id;
	$post->post_author = isset( $postarr['post_author'] ) ? (string) (int) $postarr['post_author'] : '0';

	$GLOBALS['posts'][ $id ] = $post;
	$GLOBALS['qcopies']      = array();

	return $id;
}

function wp_update_post( $postarr, $wp_error = false ) {
	wpcpm_test_call( 'wp_update_post', $postarr );

	if ( ! empty( $GLOBALS['update_fails'] ) ) {
		return $wp_error ? new WP_Error( 'db_update_error', 'refused' ) : 0;
	}
	$postarr = wp_unslash( $postarr );
	$id      = (int) ( isset( $postarr['ID'] ) ? $postarr['ID'] : 0 );

	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) {
		return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0;
	}

	foreach ( array( 'post_title', 'post_status', 'post_name' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$GLOBALS['posts'][ $id ]->$field = $postarr[ $field ];
		}
	}

	if ( isset( $postarr['post_author'] ) ) {
		$GLOBALS['posts'][ $id ]->post_author = (string) (int) $postarr['post_author'];
	}

	unset( $GLOBALS['pcopies'][ $id ], $GLOBALS['mcopies'][ $id ] );
	$GLOBALS['qcopies'] = array();

	return $id;
}

function get_post( $id ) {
	if ( is_object( $id ) ) {
		return $id;
	}

	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		wpcpm_test_copy_post( $id );

		return null === $GLOBALS['pcopies'][ (int) $id ] ? null : clone $GLOBALS['pcopies'][ (int) $id ];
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

	if ( is_bool( $value ) ) {
		return $value ? '1' : '';
	}

	return null === $value ? '' : (string) $value;
}

function get_post_meta( $id, $key = '', $single = false ) {
	$GLOBALS['reads'][] = array( $id, $key );
	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		wpcpm_test_copy_meta( $id );
		$rows = isset( $GLOBALS['mcopies'][ (int) $id ][ $key ] ) ? $GLOBALS['mcopies'][ (int) $id ][ $key ] : array();
	} else {
		$rows = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();
	}

	if ( $single ) {
		return empty( $rows ) ? '' : $rows[0];
	}

	return $rows;
}

function update_post_meta( $id, $key, $value ) {
	sw_fault( 'meta', $key, $value );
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
		unset( $GLOBALS['mcopies'][ (int) $id ] );
		$GLOBALS['qcopies'] = array();
		return true;
	}

	$set = array_fill( 0, count( $rows ), $value );

	if ( serialize( $rows ) === serialize( $set ) ) {
		return false;
	}

	$GLOBALS['pmeta'][ (int) $id ][ $key ] = $set;
	unset( $GLOBALS['mcopies'][ (int) $id ] );
	$GLOBALS['qcopies'] = array();

	return true;
}

function wpcpm_test_refused( $function, $key ) {
	if ( ! isset( $GLOBALS['refuse_call'] ) || ! is_array( $GLOBALS['refuse_call'] ) || $function !== $GLOBALS['refuse_call'][0] || $key !== $GLOBALS['refuse_call'][1] ) {
		return false;
	}

	if ( --$GLOBALS['refuse_call'][2] > 0 ) {
		return false;
	}

	$GLOBALS['refuse_call'] = null;

	return true;
}

function add_post_meta( $id, $key, $value, $unique = false ) {
	wpcpm_test_call( 'add_post_meta', array( $id, $key, $unique ) );

	if ( ( $GLOBALS['meta_fails_key'] ?? '' ) === $key || wpcpm_test_refused( 'add_post_meta', $key ) ) {
		return false;
	}

	if ( $unique && ! empty( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ) {
		return false;
	}

	$GLOBALS['pmeta'][ (int) $id ][ $key ][] = wpcpm_test_as_meta( wp_unslash( $value ) );
	unset( $GLOBALS['mcopies'][ (int) $id ] );
	$GLOBALS['qcopies'] = array();

	return true;
}

function delete_post_meta( $id, $key, $value = '' ) {
	wpcpm_test_call( 'delete_post_meta', array( $id, $key ) );

	if ( ( $GLOBALS['meta_fails_key'] ?? '' ) === $key || wpcpm_test_refused( 'delete_post_meta', $key ) ) {
		return false;
	}

	$rows = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();

	if ( '' === $value || null === $value ) {
		unset( $GLOBALS['pmeta'][ (int) $id ][ $key ], $GLOBALS['mcopies'][ (int) $id ] );
		$GLOBALS['qcopies'] = array();
		return array() !== $rows;
	}

	$kept = array_values( array_filter( $rows, static function ( $row ) use ( $value ) { return serialize( $row ) !== serialize( wpcpm_test_as_meta( wp_unslash( $value ) ) ); } ) );

	if ( count( $kept ) === count( $rows ) ) {
		return false;
	}

	if ( array() === $kept ) {
		unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	} else {
		$GLOBALS['pmeta'][ (int) $id ][ $key ] = $kept;
	}

	unset( $GLOBALS['mcopies'][ (int) $id ] );
	$GLOBALS['qcopies'] = array();

	return true;
}

function wp_delete_post( $id, $force = false ) {
	wpcpm_test_call( 'wp_delete_post', array( $id, $force ) );
	unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ], $GLOBALS['pcopies'][ (int) $id ], $GLOBALS['mcopies'][ (int) $id ] );
	$GLOBALS['qcopies'] = array();
	return true;
}

function wp_trash_post( $id ) {
	wpcpm_test_call( 'wp_trash_post', array( $id ) );
	return false;
}

function update_option( $name, $value, $autoload = null ) {
	sw_fault( 'option', $name, $value );
	wpcpm_test_call( 'update_option', array( $name ) );
	$GLOBALS['opts'][ $name ] = $value;
	return true;
}

function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	wpcpm_test_call( 'add_option', array( $name ) );
	if ( array_key_exists( $name, $GLOBALS['opts'] ) ) { return false; }
	$GLOBALS['opts'][ $name ] = $value;
	return true;
}

function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
	$GLOBALS['mails'][] = array( 'to' => $to, 'subject' => $subject, 'body' => $message, 'headers' => $headers, 'context' => WPCPM_Mail::take_context() );
	$GLOBALS['events'][] = 'mail';
	if ( is_callable( $GLOBALS['mail_hook'] ?? null ) ) {
		$hook = $GLOBALS['mail_hook'];
		$GLOBALS['mail_hook'] = null;
		$hook();
	}
	return ! in_array( $to, $GLOBALS['refuse_addresses'] ?? array(), true ) && $GLOBALS['accept_mail'];
}

function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['remote'][] = $url;
	return new WP_Error( 'http_request_failed', 'no network in a suite' );
}

function wp_remote_get( $url, $args = array() ) {
	return wp_remote_request( $url, $args );
}

function wp_remote_post( $url, $args = array() ) {
	return wp_remote_request( $url, $args );
}

function get_posts( $args = array() ) {
	$GLOBALS['queries'][] = $args;

	$copy_key = serialize( $args );
	$copied   = ! empty( $GLOBALS['request_copies'] ) && 'ids' === ( $args['fields'] ?? '' ) && ( ! array_key_exists( 'cache_results', $args ) || false !== $args['cache_results'] );

	if ( $copied && array_key_exists( $copy_key, $GLOBALS['qcopies'] ) ) {
		return $GLOBALS['qcopies'][ $copy_key ];
	}

	$out = array();

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) {
			continue;
		}

		$statuses = isset( $args['post_status'] ) ? $args['post_status'] : 'publish';

		if ( 'any' === $statuses ) {
			if ( in_array( $post->post_status, array( 'trash', 'auto-draft', 'wpcpm_removed' ), true ) ) {
				continue;
			}
		} elseif ( ! in_array( $post->post_status, array_intersect( (array) $statuses, wpcpm_test_registered_statuses() ), true ) ) {

			continue;
		}

		if ( isset( $args['title'] ) && 0 !== strcasecmp( (string) $post->post_title, (string) $args['title'] ) ) {
			continue;
		}

		if ( isset( $args['author'] ) && (int) $post->post_author !== (int) $args['author'] ) {
			continue;
		}

		if ( isset( $args['author__in'] ) && ! in_array( (int) $post->post_author, array_map( 'intval', (array) $args['author__in'] ), true ) ) {
			continue;
		}

		$clauses_hold = true;

		foreach ( isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array() as $clause ) {
			if ( ! is_array( $clause ) || ! isset( $clause['key'] ) ) {
				continue;
			}

			$found = false;

			foreach ( wpcpm_test_table_meta( $post->ID, $clause['key'] ) as $have ) {
				if ( 'NOT LIKE' === ( $clause['compare'] ?? '' ) ) {
					$found = false === strpos( is_array( $have ) ? serialize( $have ) : (string) $have, (string) $clause['value'] );
				} elseif ( isset( $clause['compare'] ) && 'EXISTS' === $clause['compare'] ) {
					$found = true;
				} elseif ( 'IN' === ( $clause['compare'] ?? '' ) ? in_array( $have, (array) $clause['value'], true ) : ( is_scalar( $have ) && wpcpm_test_loose( $have ) === wpcpm_test_loose( $clause['value'] ?? '' ) ) ) {
					$found = true;
				}
			}

			$clauses_hold = $clauses_hold && $found;
		}

		if ( ! $clauses_hold ) {
			continue;
		}

		if ( isset( $args['meta_key'] ) ) {
			$want  = (string) ( isset( $args['meta_value'] ) ? $args['meta_value'] : '' );
			$match = false;

			foreach ( wpcpm_test_table_meta( $post->ID, $args['meta_key'] ) as $have ) {
				if ( is_scalar( $have ) && '' !== (string) $have && wpcpm_test_loose( $have ) === wpcpm_test_loose( $want ) ) {
					$match = true;
				}
			}

			if ( ! $match ) {
				continue;
			}
		}

		$out[] = $post;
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

	if ( 'ids' === ( isset( $args['fields'] ) ? $args['fields'] : '' ) ) {
		$out = array_map(
			static function ( $post ) {
				return $post->ID;
			},
			$out
		);
	}

	if ( $copied ) {
		$GLOBALS['qcopies'][ $copy_key ] = $out;
	}

	return $out;
}

function wpcpm_test_loose( $value ) {
	$folded = strtr( (string) $value, array( 'á' => 'a', 'Á' => 'A', 'é' => 'e', 'É' => 'E', 'ó' => 'o', 'Ó' => 'O', 'ą' => 'a', 'ę' => 'e', 'ł' => 'l', 'ś' => 's', 'ż' => 'z', 'ź' => 'z' ) );

	return rtrim( strtolower( $folded ), ' ' );
}

$GLOBALS['users'] = array();

function wpcpm_test_user( $id, $email ) {
	$GLOBALS['users'][ $id ] = (object) array(
		'ID'         => $id,
		'user_email' => $email,
		'user_login' => 'account' . $id,
	);
}

function get_userdata( $id ) {
	return is_numeric( $id ) && isset( $GLOBALS['users'][ (int) $id ] ) ? $GLOBALS['users'][ (int) $id ] : false;
}

function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( 'email' === $field && wpcpm_test_loose( $user->user_email ) === wpcpm_test_loose( $value ) ) {
			return $user;
		}

		if ( 'id' === $field && $user->ID === (int) $value ) {
			return $user;
		}
	}

	return false;
}

class WPCPM_Airtable {
	public static $asked = array();

	public function __construct( ...$args ) {
		self::$asked[] = '__construct';
	}

	public function __call( $name, $args ) {
		self::$asked[] = $name;
		return new WP_Error( 'wpcpm_airtable_refused', 'Every request fails in this suite.' );
	}

	public static function __callStatic( $name, $args ) {
		self::$asked[] = $name;
		return new WP_Error( 'wpcpm_airtable_refused', 'Every request fails in this suite.' );
	}
}

require_once __DIR__ . '/stubs/options-lock-wpdb.php';

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

class WPCPM_Test_Take_Wpdb extends WPCPM_Test_Options_Wpdb {
	public $take_hook = null;
	public $postmeta = 'wp_postmeta';

	/** @var array[] Each read of post meta the lists made: the keys asked and the post IDs. */
	public $meta_selects = array();

	/**
	 * The one read of post meta the lists make: the named keys of the named posts, a row for each value, in the order the
	 * table holds them; an array value comes back serialized, as the column holds it.
	 */
	public function get_results( $sql, $output = 'OBJECT' ) {
		if ( 1 !== preg_match( "/^SELECT post_id, meta_key, meta_value FROM wp_postmeta WHERE meta_key IN \\(((?:'[^']*'(?:, )?)+)\\) AND post_id IN \\((\\d+(?:, \\d+)*)\\) ORDER BY meta_id$/", (string) $sql, $m ) ) {
			$this->unmodeled[] = (string) $sql;
			return null;
		}

		$keys = array_map( static function ( $key ) { return trim( $key, "'" ); }, explode( ', ', $m[1] ) );
		$ids  = array_map( 'intval', explode( ', ', $m[2] ) );
		$rows = array();

		$this->meta_selects[] = array( 'keys' => $keys, 'ids' => $ids );

		foreach ( $ids as $id ) {
			foreach ( $keys as $key ) {
				foreach ( isset( $GLOBALS['pmeta'][ $id ][ $key ] ) ? $GLOBALS['pmeta'][ $id ][ $key ] : array() as $value ) {
					$rows[] = array( 'post_id' => (string) $id, 'meta_key' => $key, 'meta_value' => is_array( $value ) ? serialize( $value ) : (string) $value );
				}
			}
		}

		return $rows;
	}

	public function query( $sql ) {
		if ( is_callable( $this->take_hook ) && 0 === strpos( (string) $sql, 'INSERT IGNORE' ) ) {
			$hook            = $this->take_hook;
			$this->take_hook = null;
			$hook();
		}

		return parent::query( $sql );
	}
}

$GLOBALS['wpdb'] = new WPCPM_Test_Take_Wpdb();

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';

/** Enrollment mail behavior over in-memory WordPress stand-ins from bin/test-enrollments.php. */
class WP_User {
	public $ID, $display_name, $user_email, $user_login, $roles;
	public function __construct( $id, $name, $email ) {
		$this->ID = $id; $this->display_name = $name; $this->user_email = $email;
		$this->user_login = 'student-a'; $this->roles = array( 'wpcpm_student' );
	}
	public function exists() { return $this->ID > 0; }
}
function get_option( $key, $default = false ) { return $GLOBALS['opts'][ $key ] ?? $default; }
function get_user_locale( $id ) { $GLOBALS['locale_users'][] = $id; return 'ro_RO'; }
function get_locale() { return 'en_US'; }
function switch_to_locale( $locale ) { $GLOBALS['locales'][] = $locale; return true; }
function restore_previous_locale() { $GLOBALS['locales'][] = 'restored'; return true; }
function get_current_user_id() { return 0; }
function get_user_meta( $id, $key, $single = false ) { return ''; }
function user_can( $user, $cap ) { return false; }
function apply_filters( $hook, $value, ...$args ) { return $value; }
function add_filter( ...$args ) {}
function wp_parse_args( $args, $defaults = array() ) { return array_merge( $defaults, (array) $args ); }
function home_url( $path = '' ) { return 'https://example.org' . $path; }
function get_bloginfo( $key = '' ) { return 'School A'; }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function is_email( $value ) { return filter_var( $value, FILTER_VALIDATE_EMAIL ) ? $value : false; }
function _n( $one, $many, $number, $domain = '' ) { return 1 === (int) $number ? $one : $many; }
function wp_login_url() { return home_url( '/wp-login.php' ); }
function wp_lostpassword_url() { return wp_login_url(); }
function admin_url( $path = '' ) { return home_url( '/wp-admin/' . $path ); }
function add_query_arg( ...$args ) {
	$pairs = is_array( $args[0] ) ? $args[0] : array( $args[0] => $args[1] );
	$url = is_array( $args[0] ) ? $args[1] : $args[2];
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $pairs );
}
function number_format_i18n( $number ) { return number_format( $number ); }
require_once __DIR__ . '/stubs/specialchars.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-typed-text.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-mail.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-catalog.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-templates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-secret.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-certificate-codes.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

/** A stop injected at a WordPress write, before it takes effect. */
class Switch_Stopped extends RuntimeException {}
function sw_fault( $kind, $name, $value ) {
	if ( is_callable( $GLOBALS['sw_fault'] ?? null ) && ( $GLOBALS['sw_fault'] )( $kind, $name, $value ) ) {
		$GLOBALS['sw_fault'] = null;
		throw new Switch_Stopped( 'The request stopped.' );
	}
}
function delete_option( $name ) {
	sw_fault( 'delete', $name, null );
	unset( $GLOBALS['opts'][ $name ] );
	return true;
}
function wp_cache_get( $key, $group = '', $force = false, &$found = null ) { $found = false; return false; }
function wp_cache_set( $key, $value, $group = '', $expire = 0 ) { return true; }
function wp_hash( $value ) { return hash( 'sha256', 'suite|' . $value ); }
class WPCPM_Settings {
	const OPT_NAME = 'wpcpm_settings';
	public static function get_value( $key, $default = null ) { return $GLOBALS['opts'][ self::OPT_NAME ][ $key ] ?? $default; }
}
if ( ! class_exists( 'WPCPM_Institutions_Move' ) ) {
	class WPCPM_Institutions_Move { public static function rehearsal() { return true; } }
}
if ( ! class_exists( 'WPCPM_People_Files' ) ) {
	class WPCPM_People_Files { public static function may_fetch() { return true; } }
}
if ( ! class_exists( 'WPCPM_People_Fill' ) ) {
	class WPCPM_People_Fill { public static function runs() { return array(); } }
}
if ( ! class_exists( 'WPCPM_People_Guard' ) ) {
	class WPCPM_People_Guard {
		const CONDITIONS = array();
		public static function facts( array $args = array() ) { return array(); }
		public static function all( array $facts ) { return array(); }
		public static function airtable_steps() { return array(); }
	}
}
if ( ! class_exists( 'WPCPM_People_Views' ) ) {
	class WPCPM_People_Views { const FOR_SWITCH = 'switch'; public static function to_clear() { return 0; } public static function account_keys_for( $user_id, $profiles = true ) { return array(); } }
}
if ( ! class_exists( 'WPCPM_Tracks' ) ) {
	class WPCPM_Tracks { public static function live() { return array( 'In Track A' => array( 'key' => 'track-a', 'label' => 'Track A' ) ); } }
}
if ( ! class_exists( 'WPCPM_Program' ) ) {
	class WPCPM_Program { public static function labels() { return array( 'In Track A' => 'Track A' ); } }
}
if ( ! class_exists( 'WPCPM_Institutions_Index' ) ) {
	class WPCPM_Institutions_Index { public static function row( $key ) { return $GLOBALS['schools'][ $key ] ?? null; } }
}
if ( ! class_exists( 'WPCPM_Institution_Areas' ) ) {
	class WPCPM_Institution_Areas { public static function administrator_for( $country ) { return 'recCOUNTRY0000001' === $country ? 7 : 0; } }
}
if ( ! class_exists( 'WPCPM_Institutions' ) ) {
	class WPCPM_Institutions { public static function managers() { return array( $GLOBALS['users'][7], $GLOBALS['users'][8] ); } }
}
if ( ! class_exists( 'WPCPM_Administrators_Dashboard' ) ) {
	class WPCPM_Administrators_Dashboard { public static function view_url( $view = 'overview' ) { return home_url( '/administrators/' ); } }
}
if ( ! class_exists( 'WPCPM_Mentors_Sync' ) ) {
	class WPCPM_Mentors_Sync { public static function fields() { return array( 'student_requested_track' => 'Requested track', 'student_import_key' => 'Site import key' ); } }
}
if ( ! class_exists( 'WPCPM_Student_Airtable_Row' ) ) {
	class WPCPM_Student_Airtable_Row {
		const ANSWERS = array( 'name' => 'student_record_name', 'email' => 'student_email' );
		public static function institution_links() { return array(); }
		public static function languages() { return array(); }
	}
}
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ceiling.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-guard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-process.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-switch.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-tracks.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-student-track.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-emails.php';
// The cron, as far as the eighth step books the daily deletion of the saved comparison: each event by its hook.
$GLOBALS['sw_cron'] = array();
function wp_next_scheduled( $hook ) { return $GLOBALS['sw_cron'][ $hook ]['at'] ?? false; }
function wp_schedule_event( $at, $every, $hook ) { $GLOBALS['sw_cron'][ $hook ] = array( 'at' => (int) $at, 'every' => $every ); return true; }
// Loaded when it is there, so the booking's check fails, and nothing dies, on a tree without it.
if ( file_exists( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-parity-retention.php' ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-parity-retention.php';
}
WPCPM_Enrollment_Emails::init();
WPCPM_Enrollments::register_post_status();
$sw_checks = 0;
$sw_failed = 0;
function sw_eq( $actual, $expected ) {
	if ( $actual !== $expected ) { throw new RuntimeException( 'Expected ' . var_export( $expected, true ) . '; got ' . var_export( $actual, true ) ); }
}
function sw_test( $name, callable $test ) {
	++$GLOBALS['sw_checks'];
	try { $test(); echo "ok   $name\n"; }
	catch ( Throwable $error ) { ++$GLOBALS['sw_failed']; echo "FAIL $name: " . $error->getMessage() . "\n"; }
}
function sw_steps( $numbers ) {
	$steps = array();
	foreach ( $numbers as $n ) { $steps[ $n ] = array( 'at' => time(), 'by' => 3, 'facts' => array() ); }
	$steps[1]['facts'] = array( 'since' => time() - HOUR_IN_SECONDS, 'began' => time() );
	return $steps;
}
function sw_world( $open = true ) {
	foreach ( array( 'posts', 'pmeta', 'opts', 'calls', 'queries', 'reads', 'mails', 'events', 'pcopies', 'mcopies', 'qcopies', 'users', 'remote', 'fired', 'actions', 'sw_cron' ) as $key ) { $GLOBALS[ $key ] = array(); }
	$GLOBALS['request_copies'] = false;
	$GLOBALS['posts_next_id'] = 100;
	$GLOBALS['accept_mail'] = true;
	$GLOBALS['refuse_addresses'] = array();
	$GLOBALS['sw_fault'] = null;
	$GLOBALS['insert_fails'] = false;
	$GLOBALS['insert_fails_type'] = '';
	$GLOBALS['meta_fails_key'] = '';
	$GLOBALS['dies_at_key'] = '';
	$GLOBALS['wpdb']->take_hook = null;
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array( 'people_on_site' => $open );
	$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = sw_steps( $open ? range( 1, 7 ) : array( 1, 2 ) );
	$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => time() - HOUR_IN_SECONDS, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
	$GLOBALS['schools'] = array( 'recSCHOOLA0000001' => array( 'name' => 'School A', 'country' => 'recCOUNTRY0000001' ) );
	$GLOBALS['users'][7] = new WP_User( 7, 'Administrator A', 'administrator-a@example.org' );
	$GLOBALS['users'][8] = new WP_User( 8, 'Administrator B', 'administrator-b@example.org' );
}
function sw_seed( $key, $state, $email, $mentor = '' ) {
	$id = WPCPM_Enrollments::insert( array( 'key' => $key, 'user_id' => 0, 'name' => 'Student A', 'email' => $email, 'state' => $state, 'track' => 'track-a', 'status' => 'In Track A', 'mentor' => $mentor, 'institution' => 'recSCHOOLA0000001' ), 0, 'system', 'switch' );
	if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
	return $id;
}
function sw_registration( $name, $email, $state, $outcome = array(), $first = 0 ) {
	$id = WPCPM_Student_Registration::store( array( 'name' => $name, 'email' => $email, 'track' => 'In Track A', 'institution_name' => 'School A', 'institution' => 'recSCHOOLA0000001' ), $first > 0 ? 'already' : 'waiting', array(), array(), $first );
	if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
	WPCPM_Student_Registration::set_state( $id, $state, $outcome );
	return $id;
}
function sw_fixture() {
	sw_world();
	$enrollment = sw_seed( 'enrSITE0000000091', 'registered', 'zdzblo@example.org' );
	update_post_meta( $enrollment, WPCPM_Enrollments::META_NAME, 'Źdźbło Łąkowe' );
	$a = sw_registration( 'Źdźbło Łąkowe', 'zdzblo@example.org', 'written', array( 'enrollment' => 'enrSITE0000000091' ) );
	$b = sw_registration( 'الواحة الخضراء', 'wahat@example.org', 'already' );
	$holder = sw_registration( '架空 花子', 'hanako@example.org', 'written', array( 'mail' => 'sent' ) );
	$c = sw_registration( '架空 花子', 'hanako@example.org', 'already', array(), $holder );
	$d = sw_registration( 'Student B', 'waiting@example.org', 'waiting' );
	$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ][2]['facts']['registrations'] = array( $a => ' enrSITE0000000091 ', $b => 'already', $c => 'already', $d => 'waiting' );
	return array( $a, $b, $c, $d );
}
function sw_run( $options = array() ) { return WPCPM_People_Switch::run( array_merge( array( 'yes' => true, 'actor' => 3 ), $options ) ); }
function sw_facts( $n ) { return WPCPM_People_Switch::steps()[ $n ]['facts'] ?? null; }
function sw_refusal( $answer ) {
	$error = is_wp_error( $answer ) ? $answer : ( $answer['refusal'] ?? null );
	return is_wp_error( $error ) ? array( $error->get_error_code(), $error->get_error_message() ) : null;
}
function sw_mail( $id ) { return WPCPM_Student_Registration::outcome_of( get_post( $id ) )['mail']; }
function sw_addresses() { return array_column( $GLOBALS['mails'], 'to' ); }
function sw_lifts() {
	$rows = array();
	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( 'people_frozen' === get_post_meta( $id, WPCPM_Institution_Audit::META_KIND, true ) ) { $rows[] = get_post_meta( $id, WPCPM_Institution_Audit::META_DATA, true ); }
	}
	return $rows;
}
$notice_refusal = array( 'wpcpm_people_switch_notices', '1 email of the registrations of the freeze could not be sent, so the freeze is still on.' );
$back_refusal = array( 'wpcpm_people_switch_back', 'The record went back to Airtable after the setting was turned on, so this step sends nothing and lifts nothing. Finish the way back with wp wpcredits setting set people_on_site off: it tells these students and lifts the freeze.' );
$back_cut_short = array( 'wpcpm_people_switch_back', 'A way back was cut short and is not finished. Finish it with wp wpcredits setting set people_on_site off.' );
$no_tail = 'Nothing after this step was run. Run the command again to go on from here.';
$notice_why = ' The email could not be sent just now. Nothing was marked as sent.';
$notice_refused = array( 'wpcpm_people_switch_notices', '1 email of the registrations of the freeze could not be sent, so the freeze is still on.' . $notice_why );
$notice_refusal_free = array( 'wpcpm_people_switch_notices', '1 email of the registrations of the freeze could not be sent.' . $notice_why );
$expected_addresses = array( 'administrator-a@example.org', 'zdzblo@example.org', 'wahat@example.org', 'hanako@example.org' );
$expected_counts = array( 'notices' => 1, 'received' => 1, 'already' => 2, 'not_sent' => 0 );

sw_test( 'private mail steps are reached only through the dispatcher and registration callers stay fenced', static function () {
	$source = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-switch.php' );
	foreach ( array( 'stamps', 'open' ) as $name ) {
		sw_eq( preg_match( '/private static function ' . $name . '\(/', $source ), 1 );
		$step = new ReflectionMethod( 'WPCPM_People_Switch', 'step' );
		$body = implode( '', array_slice( file( $step->getFileName() ), $step->getStartLine() - 1, $step->getEndLine() - $step->getStartLine() + 1 ) );
		sw_eq( substr_count( $body, 'self::' . $name . '(' ), 1 );
		sw_eq( substr_count( $source, 'self::' . $name . '(' ), 1 );
	}
	$callers = array();
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes' ) ) as $file ) {
		if ( 'php' !== $file->getExtension() ) { continue; }
		$source = '';
		foreach ( token_get_all( file_get_contents( $file->getPathname() ) ) as $token ) {
			if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) { continue; }
			$source .= is_array( $token ) ? $token[1] : $token;
		}
		sw_eq( preg_match( '/WPCPM_People_Switch::(?:stamps|open)\s*\(/', $source ), 0 );
		if ( preg_match( '/(?:self|WPCPM_Student_Registration_Process)::announce_switched\s*\(/', $source ) ) { $callers[] = $file->getBasename(); }
		if ( 'class-wpcpm-student-registration-process.php' === $file->getBasename() ) {
			$teller = new ReflectionMethod( 'WPCPM_Student_Registration_Process', 'tell_owed' );
			$body = implode( '', array_slice( file( $teller->getFileName() ), $teller->getStartLine() - 1, $teller->getEndLine() - $teller->getStartLine() + 1 ) );
			sw_eq( preg_match_all( '/(?:self|WPCPM_Student_Registration_Process)::announce_switched\s*\(/', $source ), 1 );
			sw_eq( preg_match_all( '/self::announce_switched\s*\(/', $body ), 1 );
		}
	}
	sort( $callers );
	sw_eq( $callers, array( 'class-wpcpm-people-switch.php', 'class-wpcpm-student-registration-process.php' ) );
} );
sw_test( 'dry run before marking keeps every email and stamp untouched', static function () {
	sw_world( false ); $id = sw_seed( 'enrSITE0000000001', 'enrolled', 'old-a@example.org' );
	$before = $GLOBALS['opts']; sw_run( array( 'dry' => true ) );
	sw_eq( array( $GLOBALS['opts'], WPCPM_Enrollments::get( $id )['mailed'], $GLOBALS['mails'] ), array( $before, array(), array() ) );
} );
sw_test( 'marking keeps exact counts and the new registration untold', static function () {
	sw_world( false );
	$a = sw_seed( 'enrSITE0000000001', 'enrolled', 'old-a@example.org', 'mntSITE0000000001' );
	$b = sw_seed( 'enrSITE0000000002', 'enrolled', 'old-b@example.org' );
	$c = sw_seed( 'enrSITE0000000003', 'graduated', 'old-c@example.org' );
	$d = sw_seed( 'enrSITE0000000091', 'registered', 'zdzblo@example.org' );
	$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ][2]['facts']['registrations'] = array( 901 => 'enrSITE0000000091' );
	$answer = sw_run( array( 'stop_after' => 3 ) );
	$counts = array_fill_keys( array( 'enrollment-welcome', 'enrollment-not-moving-forward', 'enrollment-dropped-out', 'enrollment-withdrawn', 'enrollment-certificate', 'enrollment-registered' ), 0 );
	$counts['enrollment-welcome'] = 3;
	foreach ( array( 'enrollment-not-moving-forward', 'enrollment-dropped-out', 'enrollment-withdrawn', 'enrollment-certificate' ) as $key ) { $counts[ $key ] = 1; }
	sw_eq( sw_facts( 3 ), array( 'stamped' => $counts, 'owed' => 1 ) );
	sw_eq( end( $answer['lines'] ), '1 student enrolled with no mentor may be owed a welcome; Site checks, in Settings, lists each once the site keeps the record.' );
	sw_eq( array( WPCPM_Enrollments::get( $d )['mailed'], $GLOBALS['mails'] ), array( array(), array() ) );
} );
sw_test( 'held person refuses marking and resumes with only the newly stamped count', static function () {
	sw_world( false ); sw_seed( 'enrSITE0000000001', 'enrolled', 'old-a@example.org', 'mntSITE0000000001' );
	$id = sw_seed( 'enrSITE0000000002', 'enrolled', 'old-b@example.org' );
	$lock = WPCPM_Enrollments::lock_name( 0, 'old-b@example.org' ); $token = WPCPM_Lock::take( $lock, 300 );
	$answer = sw_run( array( 'stop_after' => 3 ) );
	sw_eq( sw_refusal( $answer ), array( 'wpcpm_people_switch_stamps', "1 enrollment could not be marked: somebody else was changing that student's record at that moment." ) );
	sw_eq( array( sw_facts( 3 ), sw_facts( 4 ), $GLOBALS['mails'] ), array( null, null, array() ) );
	sw_eq( end( $answer['lines'] ), 'Nothing after this step was run. Run the command again to go on from here.' );
	WPCPM_Lock::release( $lock, $token );
	sw_eq( sw_refusal( sw_run( array( 'stop_after' => 3 ) ) ), null );
	sw_eq( array( sw_facts( 3 )['stamped']['enrollment-welcome'], sw_facts( 3 )['owed'] ), array( 1, 1 ) );
} );
sw_test( 'opening sends exactly the four owed emails in order with counts and one lift', static function () use ( $expected_addresses, $expected_counts ) {
	$ids = sw_fixture(); $waiting = get_post_meta( $ids[3], WPCPM_Student_Registration::META_OUTCOME, true );
	$answer = sw_run();
	sw_eq( sw_refusal( $answer ), null ); sw_eq( sw_addresses(), $expected_addresses );
	sw_eq( array_column( $GLOBALS['mails'], 'context' ), array( 'enrollment-registered', 'student-registration-received', 'student-registration-already', 'student-registration-already' ) );
	sw_eq( array_map( 'sw_mail', array_slice( $ids, 0, 3 ) ), array( 'sent', 'sent', 'sent' ) );
	sw_eq( sw_facts( 8 ), $expected_counts );
	sw_eq( WPCPM_People_Freeze::holds(), false ); sw_eq( count( sw_lifts() ), 1 ); sw_eq( sw_lifts()[0]['why'], 'switch' );
	sw_eq( get_post_meta( $ids[3], WPCPM_Student_Registration::META_OUTCOME, true ), $waiting );
	foreach ( $GLOBALS['mails'] as $mail ) { sw_eq( preg_grep( '/^(?:Cc|Bcc):/i', (array) $mail['headers'] ), array() ); }
	sw_eq( strpos( $GLOBALS['mails'][0]['body'], 'Źdźbło Łąkowe' ) !== false, true );
} );
sw_test( 'item 2: the eighth step books the daily event that deletes the saved comparison when it is stamped, once, and a step stopped before its stamp books nothing', static function () {
	sw_fixture();
	$GLOBALS['sw_fault'] = static function ( $kind, $name, $value ) { return 'option' === $kind && WPCPM_People_Switch::OPT_STEPS === $name && isset( $value[8] ); };
	$stopped = false;
	try { sw_run(); } catch ( Switch_Stopped $error ) { $stopped = true; }
	sw_eq( array( $stopped, sw_facts( 8 ), $GLOBALS['sw_cron'] ), array( true, null, array() ) );
	sw_eq( sw_refusal( sw_run() ), null );
	sw_eq( array( isset( WPCPM_People_Switch::steps()[8]['at'] ), array_keys( $GLOBALS['sw_cron'] ), $GLOBALS['sw_cron']['wpcpm_people_parity_delete']['every'] ?? null ), array( true, array( 'wpcpm_people_parity_delete' ), 'daily' ) );
	$booked = $GLOBALS['sw_cron'];
	sw_run();
	sw_eq( $GLOBALS['sw_cron'], $booked );
} );
foreach ( array( 'before any send', 'before lifting', 'before stamping' ) as $point ) {
	sw_test( 'a stop ' . $point . ' resumes without repeating accepted emails or the lift row', static function () use ( $point, $expected_addresses ) {
		sw_fixture();
		$GLOBALS['sw_fault'] = static function ( $kind, $name, $value ) use ( $point ) {
			return 'before lifting' === $point ? ( 'delete' === $kind && WPCPM_People_Freeze::OPT === $name ) : ( 'before stamping' === $point && 'option' === $kind && WPCPM_People_Switch::OPT_STEPS === $name && isset( $value[8] ) );
		};
		if ( 'before any send' === $point ) {
			// The switch's own lock is taken first; the next lock taken is the first person's, before the first email.
			$GLOBALS['wpdb']->take_hook = static function () {
				$GLOBALS['wpdb']->take_hook = static function () { throw new Switch_Stopped( 'The request stopped.' ); };
			};
		}
		$stopped = false;
		try { sw_run(); } catch ( Switch_Stopped $error ) { $stopped = true; }
		sw_eq( $stopped, true ); sw_eq( sw_facts( 8 ), null );
		sw_eq( sw_addresses(), 'before any send' === $point ? array() : $expected_addresses );
		$GLOBALS['sw_fault'] = null; $GLOBALS['wpdb']->take_hook = null;
		sw_eq( sw_refusal( sw_run() ), null );
		sw_eq( sw_addresses(), $expected_addresses ); sw_eq( count( sw_lifts() ), 1 ); sw_eq( WPCPM_People_Freeze::holds(), false );
		sw_eq( sw_facts( 8 ), 'before any send' === $point ? array( 'notices' => 1, 'received' => 1, 'already' => 2, 'not_sent' => 0 ) : array( 'notices' => 0, 'received' => 0, 'already' => 0, 'not_sent' => 0 ) );
	} );
}
foreach ( array( 1 => 'the notice', 2 => 'the received email', 3 => 'the first already email' ) as $sent => $label ) {
	sw_test( 'a stop between two sends, after ' . $label . ', resumes with every email sent once and one lift row', static function () use ( $sent, $expected_addresses ) {
		sw_fixture();
		$GLOBALS['mail_n'] = 0;
		$GLOBALS['mail_hook'] = $count = static function () use ( &$count, $sent ) {
			if ( ++$GLOBALS['mail_n'] >= $sent ) {
				// The next lock taken is the next send's person or address: the request stops there, after this email's mark.
				$GLOBALS['wpdb']->take_hook = static function () { throw new Switch_Stopped( 'The request stopped.' ); };
				return;
			}
			$GLOBALS['mail_hook'] = $count;
		};
		$stopped = false;
		try { sw_run(); } catch ( Switch_Stopped $error ) { $stopped = true; }
		$GLOBALS['mail_hook'] = null; $GLOBALS['wpdb']->take_hook = null;
		sw_eq( $stopped, true ); sw_eq( sw_addresses(), array_slice( $expected_addresses, 0, $sent ) );
		sw_eq( array( WPCPM_People_Freeze::holds(), sw_facts( 8 ), sw_lifts() ), array( true, null, array() ) );
		sw_eq( sw_refusal( sw_run() ), null );
		sw_eq( sw_addresses(), $expected_addresses ); sw_eq( count( sw_lifts() ), 1 ); sw_eq( WPCPM_People_Freeze::holds(), false );
	} );
}
foreach ( array( 1 => 'the notice', 2 => 'the received email', 3 => 'the first already email', 4 => 'the last already email' ) as $sent => $label ) {
	sw_test( 'the switch\'s lock taken over after ' . $label . ' sends no further email, holds the freeze and stamps nothing, and the resume sends every email once', static function () use ( $sent, $expected_addresses ) {
		sw_fixture();
		$GLOBALS['mail_n'] = 0;
		$GLOBALS['mail_hook'] = $count = static function () use ( &$count, $sent ) {
			if ( ++$GLOBALS['mail_n'] >= $sent ) {
				$GLOBALS['opts'][ WPCPM_People_Switch::LOCK ] = (string) ( time() + 999 );
				return;
			}
			$GLOBALS['mail_hook'] = $count;
		};
		$answer = sw_run();
		$GLOBALS['mail_hook'] = null;
		sw_eq( sw_refusal( $answer )[0] ?? null, 'wpcpm_people_switch_running' );
		sw_eq( sw_addresses(), array_slice( $expected_addresses, 0, $sent ) );
		sw_eq( array( WPCPM_People_Freeze::holds(), sw_lifts(), sw_facts( 8 ) ), array( true, array(), null ) );
		unset( $GLOBALS['opts'][ WPCPM_People_Switch::LOCK ] );
		sw_eq( sw_refusal( sw_run() ), null );
		sw_eq( sw_addresses(), $expected_addresses ); sw_eq( count( sw_lifts() ), 1 ); sw_eq( WPCPM_People_Freeze::holds(), false );
	} );
}
sw_test( 'a refused notice holds the freeze while other students are told then retries only the notice', static function () use ( $notice_refused, $expected_addresses ) {
	sw_fixture(); $GLOBALS['refuse_addresses'] = array( 'administrator-a@example.org' );
	$answer = sw_run();
	sw_eq( sw_refusal( $answer ), $notice_refused ); sw_eq( sw_addresses(), $expected_addresses );
	sw_eq( array( WPCPM_People_Freeze::holds(), sw_facts( 8 ), sw_lifts() ), array( true, null, array() ) );
	$GLOBALS['refuse_addresses'] = array(); $GLOBALS['mails'] = array();
	sw_eq( sw_refusal( sw_run() ), null ); sw_eq( sw_addresses(), array( 'administrator-a@example.org' ) );
	sw_eq( sw_facts( 8 ), array( 'notices' => 1, 'received' => 0, 'already' => 0, 'not_sent' => 0 ) );
	sw_eq( WPCPM_People_Freeze::holds(), false );
} );
sw_test( 'a held holder address refuses then tells that student once', static function () use ( $notice_refusal ) {
	$ids = sw_fixture(); $lock = WPCPM_Student_Registration::lock_name( 'hanako@example.org' ); $token = WPCPM_Lock::take( $lock, 300 );
	sw_eq( sw_refusal( sw_run() ), $notice_refusal ); sw_eq( sw_mail( $ids[2] ), '' ); sw_eq( sw_facts( 8 ), null );
	WPCPM_Lock::release( $lock, $token ); $GLOBALS['mails'] = array();
	sw_eq( sw_refusal( sw_run() ), null ); sw_eq( sw_addresses(), array( 'hanako@example.org' ) );
} );
sw_test( 'a refused notice with the freeze lifted by hand does not say the freeze is still on', static function () use ( $notice_refusal_free, $no_tail ) {
	sw_fixture(); WPCPM_People_Freeze::off( 3, 'command' ); $GLOBALS['refuse_addresses'] = array( 'administrator-a@example.org' );
	$answer = sw_run();
	sw_eq( WPCPM_People_Freeze::holds(), false );
	sw_eq( sw_refusal( $answer ), $notice_refusal_free );
	sw_eq( array_slice( $answer['lines'], -2 ), array( $notice_refusal_free[1], $no_tail ) );
} );
sw_test( 'two refused emails with the freeze lifted by hand are counted in the plural without the freeze clause', static function () use ( $notice_why ) {
	sw_fixture(); WPCPM_People_Freeze::off( 3, 'command' ); $GLOBALS['refuse_addresses'] = array( 'administrator-a@example.org' );
	$lock = WPCPM_Student_Registration::lock_name( 'hanako@example.org' ); $token = WPCPM_Lock::take( $lock, 300 );
	sw_eq( sw_refusal( sw_run() ), array( 'wpcpm_people_switch_notices', '2 emails of the registrations of the freeze could not be sent.' . $notice_why ) );
	WPCPM_Lock::release( $lock, $token );
} );
sw_test( 'two refused emails with the freeze held are counted in the plural with the freeze clause', static function () use ( $notice_why ) {
	sw_fixture(); $GLOBALS['refuse_addresses'] = array( 'administrator-a@example.org' );
	$lock = WPCPM_Student_Registration::lock_name( 'hanako@example.org' ); $token = WPCPM_Lock::take( $lock, 300 );
	sw_eq( sw_refusal( sw_run() ), array( 'wpcpm_people_switch_notices', '2 emails of the registrations of the freeze could not be sent, so the freeze is still on.' . $notice_why ) );
	sw_eq( WPCPM_People_Freeze::holds(), true );
	WPCPM_Lock::release( $lock, $token );
} );
sw_test( 'two keyed registrations with their notices refused for different reasons: the count, then the first refusal\'s own sentence once', static function () use ( $notice_why ) {
	sw_fixture();
	sw_seed( 'enrSITE0000000092', 'registered', 'second-student@example.org' );
	$post = sw_registration( 'Second Student', 'second-student@example.org', 'written', array( 'enrollment' => 'enrSITE0000000092' ) );
	$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ][2]['facts']['registrations'][ $post ] = 'enrSITE0000000092';
	$GLOBALS['refuse_addresses'] = array( 'administrator-a@example.org' );
	$lock = WPCPM_Enrollments::lock_name( 0, 'second-student@example.org' ); $token = WPCPM_Lock::take( $lock, 300 );
	$refusal = sw_refusal( sw_run() );
	WPCPM_Lock::release( $lock, $token );
	sw_eq( $refusal, array( 'wpcpm_people_switch_notices', '2 emails of the registrations of the freeze could not be sent, so the freeze is still on.' . $notice_why ) );
} );
sw_test( 'no Administrator with an address: the refusal gives its count and then the sender\'s own sentence', static function () {
	sw_fixture(); $GLOBALS['users'][7]->user_email = ''; $GLOBALS['users'][8]->user_email = '';
	$refusal = sw_refusal( sw_run() );
	$notice = WPCPM_Enrollment_Emails::registered( 'enrSITE0000000091' );
	sw_eq( is_wp_error( $notice ), true );
	sw_eq( $refusal, array( 'wpcpm_people_switch_notices', '1 email of the registrations of the freeze could not be sent, so the freeze is still on. ' . $notice->get_error_message() ) );
	sw_eq( WPCPM_People_Freeze::holds(), true );
} );
sw_test( 'the spent daily address limit records ceiling and continues with the exact line', static function () {
	$ids = sw_fixture();
	for ( $i = 0; $i < WPCPM_Form_Guard::MAIL_PER_RECIPIENT; ++$i ) { WPCPM_Form_Guard::claim_mail( WPCPM_Student_Registration_Process::MAIL_KEY, WPCPM_Form_Guard::MAIL_PER_DAY, 'hanako@example.org' ); }
	$answer = sw_run(); sw_eq( sw_refusal( $answer ), null ); sw_eq( sw_mail( $ids[2] ), 'ceiling' );
	sw_eq( sw_facts( 8 ), array( 'notices' => 1, 'received' => 1, 'already' => 1, 'not_sent' => 1 ) );
	sw_eq( end( $answer['lines'] ), "1 student's registration email was not sent; Registrations marks it." );
	sw_eq( WPCPM_People_Freeze::holds(), false );
} );
sw_test( 'a failed student email is recorded once and does not hold the freeze', static function () {
	$ids = sw_fixture(); $GLOBALS['refuse_addresses'] = array( 'hanako@example.org' );
	$answer = sw_run(); sw_eq( sw_refusal( $answer ), null ); sw_eq( sw_mail( $ids[2] ), 'failed' ); sw_eq( sw_facts( 8 )['not_sent'], 1 );
} );
sw_test( 'a manually lifted freeze still sends all owed emails without another history row', static function () use ( $expected_addresses ) {
	sw_fixture(); WPCPM_People_Freeze::off( 3, 'command' );
	sw_eq( sw_refusal( sw_run() ), null ); sw_eq( sw_addresses(), $expected_addresses ); sw_eq( count( sw_lifts() ), 1 );
} );
foreach ( array( 'no marker' => false, 'a way back cut short' => true ) as $label => $marker ) {
	sw_test( 'the setting off with ' . $label . ' refuses with the way back\'s own command, no tail, and that command then tells and lifts', static function () use ( $back_refusal, $no_tail, $marker ) {
		$ids = sw_fixture(); $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_on_site'] = false;
		if ( $marker ) { $GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ]['back'] = array( 'at' => time(), 'by' => 3 ); }
		$answer = sw_run();
		sw_eq( sw_refusal( $answer ), $back_refusal );
		sw_eq( end( $answer['lines'] ), $back_refusal[1] ); sw_eq( in_array( $no_tail, $answer['lines'], true ), false );
		sw_eq( array( $GLOBALS['mails'], WPCPM_People_Freeze::holds(), sw_facts( 8 ) ), array( array(), true, null ) );
		$back = WPCPM_People_Switch::off( 3 );
		sw_eq( is_wp_error( $back ), false );
		sw_eq( sw_addresses(), array( 'wahat@example.org', 'hanako@example.org' ) );
		sw_eq( array( sw_mail( $ids[1] ), sw_mail( $ids[2] ), WPCPM_People_Freeze::holds() ), array( 'sent', 'sent', false ) );
	} );
}
sw_test( 'a way back cut short with the setting on refuses with the way back\'s command and no tail', static function () use ( $back_cut_short, $no_tail ) {
	sw_fixture(); $GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ]['back'] = array( 'at' => time(), 'by' => 3 );
	$answer = sw_run();
	sw_eq( sw_refusal( $answer ), $back_cut_short );
	sw_eq( end( $answer['lines'] ), $back_cut_short[1] ); sw_eq( in_array( $no_tail, $answer['lines'], true ), false );
	sw_eq( array( $GLOBALS['mails'], WPCPM_People_Freeze::holds(), sw_facts( 8 ) ), array( array(), true, null ) );
} );
sw_test( 'a registration returned to waiting is still given its enrollment\'s notice and owes no student email', static function () {
	// Not a state step 8 meets since a finished way back sets the sitting aside; the notice follows the enrollment, not the registration's state.
	$ids = sw_fixture();
	update_post_meta( $ids[0], WPCPM_Student_Registration::META_STATE, 'waiting' );
	update_post_meta( $ids[0], WPCPM_Student_Registration::META_OUTCOME, array( 'back' => true, 'enrollment' => 'enrSITE0000000091' ) );
	sw_eq( sw_refusal( sw_run() ), null ); sw_eq( sw_mail( $ids[0] ), '' );
	sw_eq( sw_addresses(), array( 'administrator-a@example.org', 'wahat@example.org', 'hanako@example.org' ) );
	sw_eq( sw_facts( 8 ), array( 'notices' => 1, 'received' => 0, 'already' => 2, 'not_sent' => 0 ) );
} );
sw_test( 'a refused lift history leaves the step unstamped and resumes without mail', static function () {
	sw_fixture(); $GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
	sw_eq( sw_refusal( sw_run() )[0] ?? null, 'wpcpm_people_history' );
	sw_eq( array( WPCPM_People_Freeze::holds(), sw_facts( 8 ) ), array( true, null ) );
	$GLOBALS['insert_fails_type'] = ''; $GLOBALS['mails'] = array();
	sw_eq( sw_refusal( sw_run() ), null ); sw_eq( $GLOBALS['mails'], array() ); sw_eq( count( sw_lifts() ), 1 );
} );
sw_test( 'a registration stopped between its outcome and state makes one enrollment and is told once', static function () {
	sw_world( false ); unset( $GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ][2] );
	$id = sw_registration( 'Źdźbło Łąkowe', 'zdzblo@example.org', 'waiting' );
	$GLOBALS['sw_fault'] = static function ( $kind, $name, $value ) { return 'meta' === $kind && WPCPM_Student_Registration::META_STATE === $name && 'written' === $value; };
	$stopped = false;
	try { sw_run( array( 'stop_after' => 2 ) ); } catch ( Switch_Stopped $error ) { $stopped = true; }
	sw_eq( $stopped, true );
	$key = WPCPM_Student_Registration::outcome_of( get_post( $id ) )['enrollment'] ?? '';
	sw_eq( WPCPM_People_Keys::is_enrollment_key( $key ), true ); sw_eq( sw_facts( 2 ), null );
	sw_eq( sw_refusal( sw_run( array( 'stop_after' => 2 ) ) ), null );
	sw_eq( sw_facts( 2 )['registrations'], array( $id => $key ) );
	sw_eq( count( get_posts( array( 'post_type' => WPCPM_Enrollments::POST_TYPE, 'post_status' => 'any', 'numberposts' => -1 ) ) ), 1 );
	$steps = sw_steps( range( 1, 7 ) ); $steps[2]['facts'] = sw_facts( 2 ); $GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = $steps;
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_on_site'] = true;
	sw_eq( sw_refusal( sw_run() ), null ); sw_eq( sw_addresses(), array( 'administrator-a@example.org', 'zdzblo@example.org' ) );
} );
printf( "\n%d mail switch checks, %d failed\n", $sw_checks, $sw_failed );
exit( $sw_failed ? 1 : 0 );

MAIL_SWITCH_PHP;
}
$mail_script = wpcpm_test_tempnam( 'switch-mail-', 'php' );
file_put_contents( $mail_script, str_replace( '__DIR__', var_export( __DIR__, true ), mail_switch_harness() ) );
passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $mail_script ), $mail_status );
ck( 'the real mail and freeze checks pass', $mail_status, 0 );

echo "\n" . ( 0 === $fail ? "ALL PASS ($checks checks)" : "$fail FAILED of $checks" ) . "\n";
exit( $fail ? 1 : 0 );
