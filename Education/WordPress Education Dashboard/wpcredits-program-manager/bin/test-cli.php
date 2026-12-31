<?php
/**
 * The WP-CLI command that needs no Airtable: `wp wpcredits seed_tracks` (Track Builder, phase T3c);
 * `wp wpcredits check_mentors`; `wp wpcredits outcome_figures` (1.122.24), its read stood in; and
 * `wp wpcredits mentor_engagement` (1.122.26), its report read from the engagement reader's test input; and
 * `wp wpcredits mentor_airtable_row` (1.122.33), the Mentors row an application would write and the check row,
 * both read from a stand-in of the row class; and `wp wpcredits mcp_log` (1.123.30), the latest calls of Claude
 * access read from a stand-in of the audit log, dated by the real date class; and `wp wpcredits mentor`, what a
 * mentor's page will list, through the real lookup of a mentor and the real list of their students, which the
 * abilities share (1.123.48): it prints what it always printed.
 *
 * WP_CLI is stood in for so that what the command prints and how it exits can be read, and the
 * track store so that a seed can be made to fail. `WP_CLI::error()` exits the process; here it
 * throws, and the runner reads the throw as exit code 1.
 *
 * Run from the plugin root:  php bin/test-cli.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

function __( $text, $domain = '' ) { return $text; }
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }

class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $code = '', $message = '', $data = null ) { $this->code = $code; $this->message = $message; $this->data = $data; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}

/** What WP_CLI::error() does, as something a check can catch. */
class ExitSignal extends Exception {}

class WP_CLI {
	public static $lines = array();
	public static function log( $message ) { self::$lines[] = 'log: ' . $message; }
	public static function line( $message ) { self::$lines[] = 'line: ' . $message; }
	public static function warning( $message ) { self::$lines[] = 'warning: ' . $message; }
	public static function success( $message ) { self::$lines[] = 'success: ' . $message; }
	public static function error( $message ) { self::$lines[] = 'error: ' . $message; throw new ExitSignal( $message ); }
	/** WP-CLI's own: --yes skips the question, and a no is an abort. */
	public static function confirm( $question, $assoc_args = array() ) {
		if ( ! empty( $assoc_args['yes'] ) ) { return; }
		self::$lines[] = 'confirm: ' . $question;
		if ( empty( $GLOBALS['confirm_yes'] ) ) { self::$lines[] = 'error: Aborted'; throw new ExitSignal( 'Aborted' ); }
	}

	public static function get_config( $key = null ) {
		return false;
	}
}

// `WP_CLI\Utils\format_items()`, kept in `WP_CLI::$lines` as 'items: <format> <json>'.
require __DIR__ . '/stubs/wp-cli-utils.php';

define( 'DAY_IN_SECONDS', 86400 );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

function wp_json_encode( $d, $flags = 0 ) { return json_encode( $d, $flags ); }
if ( ! function_exists( 'absint' ) ) {
	function absint( $n ) { return abs( (int) $n ); }
}
function number_format_i18n( $n ) { return number_format( (float) $n ); }

// The site's clock and formats, for the real date class: UTC, WordPress's own default formats.
function get_option( $key, $fallback = false ) {
	if ( array_key_exists( $key, $GLOBALS['options'] ) ) {
		return $GLOBALS['options'][ $key ];
	}
	return 'date_format' === $key ? 'F j, Y' : ( 'time_format' === $key ? 'g:i a' : $fallback );
}

/**
 * The options table and the cron, as far as `wp wpcredits sync_mentors` reaches them through the real
 * mentors sync: the run's state, its lock, its error and report, and the tick it books (1.123.58).
 */
$GLOBALS['options'] = array();
$GLOBALS['cron']    = array();
function update_option( $key, $value, $autoload = null ) { $GLOBALS['options'][ $key ] = $value; return true; }
// The tick lock writes its row straight to the options table (1.123.58): the stand-in's table is this one.
$GLOBALS['opts'] = &$GLOBALS['options'];
require_once __DIR__ . '/stubs/options-lock-wpdb.php';
function add_option( $key, $value, $deprecated = '', $autoload = null ) { if ( array_key_exists( $key, $GLOBALS['options'] ) ) { return false; } $GLOBALS['options'][ $key ] = $value; return true; }
function delete_option( $key ) { unset( $GLOBALS['options'][ $key ] ); return true; }
// The object cache, empty: every option above is read from its table, so there is no copy for the freeze to let go.
function wp_cache_get( $key, $group = '', $force = false, &$found = null ) { $found = false; return false; }
function wp_cache_set( $key, $value, $group = '', $expire = 0 ) { return true; }
function wp_cache_delete( $key, $group = '' ) { return true; }
function wp_next_scheduled( $hook ) { return isset( $GLOBALS['cron'][ $hook ] ) ? $GLOBALS['cron'][ $hook ] : false; }
function wp_schedule_single_event( $time, $hook ) { $GLOBALS['cron'][ $hook ] = (int) $time; return true; }
function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['cron'][ $hook ] ); return 1; }
function _n( $single, $plural, $number, $domain = '' ) { return 1 === (int) $number ? $single : $plural; }
function apply_filters( $hook, $value, ...$args ) { return $value; }

/**
 * The count the guard is given: how many accounts are linked to a mentor's record and marked active,
 * as a check sets it (`$GLOBALS['linked_active']`).
 */
$GLOBALS['linked_active'] = 0;
class WP_User_Query {
	public function __construct( array $args ) {}
	public function get_total() { return $GLOBALS['linked_active']; }
}
/**
 * And the accounts linked to a record, which the revoke step of an accepted run walks: none here. Asked by the way
 * back's stamp, the accounts `$GLOBALS['kept_accounts']` names, but those whose stamp a delete took away since.
 */
function get_users( $args = array() ) {
	if ( 'wpcpm_people_kept' !== ( $args['meta_key'] ?? '' ) ) {
		return array();
	}
	$cleared = array();
	foreach ( (array) ( $GLOBALS['cli_umeta'] ?? array() ) as $write ) {
		if ( 'delete' === $write[0] && 'wpcpm_people_kept' === $write[2] ) {
			$cleared[] = $write[1];
		}
	}
	return array_values( array_diff( (array) ( $GLOBALS['kept_accounts'] ?? array() ), $cleared ) );
}

/**
 * The account half of making a mentor, stood in: each mentor the run reads is counted as provisioned,
 * and given no account, so the run reads them and links none.
 */
class WPCPM_Mentor_Provision {
	const USER_ROW_PENDING  = 'wpcpm_mentor_row_pending';
	const USER_ACTIVATED_AT = 'wpcpm_mentor_activated_at';
	public static function provision( array $mentor, array &$report, $found = null ) { return 0; }
	/** Needs confirming holds nothing here, so a run that passes the check forgets nothing. */
	public static function unconfirmed() { return array(); }
	public static function forget_unconfirmed( $record_id ) {}
}
function wp_date( $format, $time = null ) { return gmdate( $format, $time ); }

/** An account, as `get_userdata()` gives one: the fields the command reads. */
class WP_User {
	public $ID = 0, $user_login = '', $display_name = '', $user_email = '';
	public function __construct( $id, $login, $name ) { $this->ID = $id; $this->user_login = $login; $this->display_name = $name; }
}
$GLOBALS['users'] = array(); // User ID => WP_User.
function get_userdata( $id ) { return isset( $GLOBALS['users'][ (int) $id ] ) ? $GLOBALS['users'][ (int) $id ] : false; }

/**
 * The accounts `wp wpcredits mentor` looks a mentor up among (`$GLOBALS['accounts']`), and the lists of
 * students their accounts keep (`$GLOBALS['mentees']`, user ID => rows), through core's own functions as far
 * as the lookup reaches: an account by its login or by its address, a list of students by its meta key.
 */
$GLOBALS['accounts'] = array();
$GLOBALS['mentees']  = array();
function is_email( $email ) { return false !== filter_var( (string) $email, FILTER_VALIDATE_EMAIL ); }
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['accounts'] as $user ) {
		if ( 'login' === $field && $user->user_login === (string) $value ) { return $user; }
		if ( 'email' === $field && '' !== $user->user_email && strtolower( $user->user_email ) === strtolower( (string) $value ) ) { return $user; }
	}
	return false;
}
function get_user_meta( $user_id, $key, $single = false ) {
	return 'wpcpm_mentees' === $key && isset( $GLOBALS['mentees'][ (int) $user_id ] ) ? $GLOBALS['mentees'][ (int) $user_id ] : '';
}

/**
 * The audit log's calls, for `wp wpcredits mcp_log`: `mcp_entries()` answers what a check sets, newest first
 * as the real one lists them, cut to the limit it is asked for, and keeps every limit it was asked.
 */
class WPCPM_Institution_Audit {
	/** The history's post type and the keys of its rows about a person, which `people_views` reads after a rebuild. */
	const POST_TYPE          = 'wpcpm_audit_entry';
	const META_ENROLLMENT    = '_wpcpm_log_enrollment';
	const META_MENTOR_REC    = '_wpcpm_log_mentor_rec';
	/** The keys the switch's step 7 reads its own row back by; this stand-in keeps its rows in `$program`, so none is found. */
	const META_PROGRAM       = '_wpcpm_log_program';
	const META_KIND          = '_wpcpm_log_kind';
	const META_DATA          = '_wpcpm_log_data';
	const KIND_PEOPLE_MOVED  = 'people_moved';
	const KIND_PEOPLE_FROZEN = 'people_frozen';
	const GROUND_MANAGER    = 'manager';
	const GROUND_SYSTEM     = 'system';
	const EVIDENCE_LIVE     = 'live';
	public static $entries = array();
	public static $asked   = array();
	/** The rows about the program's own work, for `setting set people_on_site`; refused while `$refuse` is set, or, when it is a function, for each row it answers true for. */
	public static $program = array();
	public static $refuse  = false;
	public static function mcp_entries( $limit = 100 ) { self::$asked[] = $limit; return $limit > 0 ? array_slice( self::$entries, 0, $limit ) : self::$entries; }
	public static function record_program( array $entry ) {
		if ( self::$refuse instanceof Closure ? call_user_func( self::$refuse, $entry ) : self::$refuse ) { return new WP_Error( 'db_insert_error', 'Could not insert post into the database.' ); }
		self::$program[] = $entry;
		return count( self::$program );
	}
}

/**
 * The store, answering whatever a check seeds: a post id, false for a track already held, or a
 * WP_Error. Its `seed()` runs the one compile the store's own ends with, so a compile the command
 * added would count as a second.
 */
class WPCPM_Track_Store {
	public static $seeded   = array();
	public static $compiled = 0;
	public static function seed() { ++self::$compiled; return self::$seeded; }
	public static function compile() { ++self::$compiled; }
}

/** The lock of what is live, stood in: a rebuild compiles, or waits while a check says that somebody else holds it (the real one: bin/test-track-live.php). */
class WPCPM_Track_Live {
	public static $held_by_other = false;
	public static function rebuild() {
		if ( self::$held_by_other ) { return false; }
		WPCPM_Track_Store::compile();
		return true;
	}
	public static function waits() { return self::$held_by_other; }
}

/**
 * The Mentor Status Checker, for `wp wpcredits check_mentors`: one mentor promoted, and a sentence about the Slack message.
 * `$configured` is the Airtable connection and `$skip` Stop checking mentors in Airtable, each set by a check.
 */
class WPCPM_Mentor_Checker {
	public static $configured = true;
	public static $skip       = false;
	public static function is_configured() { return self::$configured; }
	public static function config() { return array( 'source_status' => 'Vetted - positive', 'target_status' => 'Active', 'course_title' => 'The course', 'skip_airtable' => self::$skip ); }
}
class WPCPM_Mentor_Checker_Runner {
	public static $airtable_error = '';
	public function __construct( $settings = null ) {}
	public function run_all( $apply = false, $progress = null ) {
		$row = array( 'name' => 'Mentor One', 'state' => 'completed', 'action_note' => 'Moved from "Vetted - positive" to "Active".' );
		call_user_func( $progress, $row );
		return array( 'rows' => array( $row ), 'summary' => array( 'checked' => 1, 'promoted' => 1 ), 'airtable_error' => self::$airtable_error );
	}
	/** The note a row is printed with: here, the one it kept, as for every row but an application's. */
	public static function note_of( array $row ) { return isset( $row['action_note'] ) ? $row['action_note'] : ''; }
}
class WPCPM_Mentor_Checker_Slack {
	public static $sentence = '';
	public static $since    = null;
	public static function status_sentence( $since = 0 ) { self::$since = $since; return self::$sentence; }
}

/**
 * The outcome figures, for `wp wpcredits outcome_figures`: each answers what a check sets, and the
 * command's every call of refresh() is kept with what it asked.
 */
class WPCPM_Outcome_Figures {
	const FIGURES = array( 'graduation', 'recommend', 'keep' );
	public static $run       = array();
	public static $asked     = array();
	public static $names     = array();
	public static $stored    = array();
	public static $published = array();
	public static $status    = array();
	public static function refresh( array $args = array() ) { self::$asked[] = $args; return self::$run; }
	public static function field_names() { return self::$names; }
	public static function stored() { return self::$stored; }
	public static function published() { return self::$published; }
	public static function status() { return self::$status; }
}

/**
 * The Mentors row, for `wp wpcredits mentor_airtable_row`: an application is a post for one reference, and the
 * row class answers what a check sets. `preview()` and `check_row()` keep what they were asked; `check_row()`
 * answers the next of `$checks`. `left_out_sentence()` is the real one's sentence for a name the base lacks.
 */
class WP_Post {
	public $ID = 0;
}
/**
 * The client, as far as the mentors sync reaches it in `wp wpcredits sync_mentors`: no schema, empty
 * lookups, the mentors a check sets (`$GLOBALS['mentor_rows']`), and for any other table a refusal
 * that will not pass, so an accepted run stops at the reports with its state kept.
 */
class WPCPM_Airtable {
	/** Whether a command holds the old base open just now, and how many asked to. */
	public static $open    = false;
	public static $by_hand = 0;
	public static function by_hand( callable $command ) {
		++self::$by_hand;
		self::$open = true;

		try {
			return $command();
		} finally {
			self::$open = false;
		}
	}
	// Every request is kept in `$GLOBALS['cli_asked']`, so a check can say none was made.
	public function fetch_schema() { $GLOBALS['cli_asked'][] = 'schema'; return new WP_Error( 'wpcpm_airtable_no_schema', 'No schema here.' ); }
	public function fetch_all( $table, array $args = array() ) { $GLOBALS['cli_asked'][] = $table; return array(); }
	public function formula_in( $field, array $values ) { return 'OR()'; }
	public function fetch_page( $table, array $args = array() ) {
		$GLOBALS['cli_asked'][] = $table;
		if ( 'Mentors' !== $table ) {
			// A whole run (People R1, A17b): every other table answers with no rows.
			if ( ! empty( $GLOBALS['serve_all'] ) ) {
				return array( 'records' => array(), 'offset' => null );
			}
			return new WP_Error( 'wpcpm_no_table', 'The reports are not read here.' );
		}
		// A run that needs several turns (fix round 1 of People R1, A17b): one mentor a page, and at every second page
		// read another tick's lock planted on the sync, expired ('turn': this slice is lost and the next turn takes the
		// lock over and reads that page again, so each turn moves the run one page on) or not ('held': no turn moves it).
		if ( ! empty( $GLOBALS['mentor_pages'] ) ) {
			$at                        = isset( $args['offset'] ) && '' !== (string) $args['offset'] ? (int) substr( (string) $args['offset'], 1 ) : 0;
			$GLOBALS['mentor_fetches'] = ( isset( $GLOBALS['mentor_fetches'] ) ? (int) $GLOBALS['mentor_fetches'] : 0 ) + 1;
			if ( 0 === $GLOBALS['mentor_fetches'] % 2 ) {
				$GLOBALS['options'][ WPCPM_Mentors_Sync::OPT_LOCK ] = 'held' === $GLOBALS['mentor_pages'] ? (string) ( time() + 600 ) : '1';
			}
			return array( 'records' => array_slice( $GLOBALS['mentor_rows'], $at, 1 ), 'offset' => $at + 1 < count( $GLOBALS['mentor_rows'] ) ? 'p' . ( $at + 1 ) : null );
		}
		return array( 'records' => $GLOBALS['mentor_rows'], 'offset' => null );
	}
	public static function flatten( $value ) { return is_array( $value ) ? implode( ', ', $value ) : (string) $value; }
	/** The real one's test of a record ID, which the views ask through the mentors sync. */
	public static function is_record_id( $value ) { return is_scalar( $value ) && 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) ); }
}
$GLOBALS['mentor_rows'] = array();
/** The connection, for the commands that read or write Airtable: configured, unless a check says not. */
class WPCPM_Settings {
	const OPT_NAME        = 'wpcpm_settings';
	const NOTIFY_LISTS    = array( 'agreement_notify', 'report_notify', 'sponsor_notify', 'mentor_notify', 'student_interest_notify' );
	const EVERYONE_SUFFIX = '_everyone';
	public static $connected = true;
	/** Setting => the sentence this stand-in refuses it with, and the settings it leaves as stored as a live track would. */
	public static $refuse  = array();
	public static $hold    = array();
	/** What `patch()` was asked, in order: array( changes, dry ). */
	public static $patched = array();
	private static $refused = array();
	public static function is_connected() { return self::$connected; }
	public static function defaults() {
		return array(
			'mentor_applications_enabled' => false,
			'mentor_lapse_days'           => 90,
			'mentor_course_link'          => '',
			'student_statuses'            => array( 'In Sensei', 'Paused' ),
			'past_statuses'               => array( 'Graduate' ),
			'agreement_notify'            => '',
			'report_notify'               => '',
			'sponsor_notify'              => '',
			'mentor_notify'               => '',
			'api_token'                   => '',
			'schema_token'                => '',
			'checker_slack_webhook'       => '',
			'institutions_on_site'        => false,
			'people_on_site'              => false,
		);
	}
	public static function get() { return array_merge( self::defaults(), $GLOBALS['settings'] ); }
	public static function get_value( $key, $fallback = null ) { $all = self::get(); return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback; }
	/** Writes into `$GLOBALS['settings']` unless dry; refuses and holds what a check says to. The box is read as the real one reads it: ticked, the list is written empty. */
	public static function patch( array $changes, $dry = false ) {
		self::$patched[] = array( $changes, $dry );
		self::$refused   = array();
		$written         = self::get();

		foreach ( $changes as $key => $value ) {
			if ( ! array_key_exists( $key, self::defaults() ) ) { continue; }
			if ( isset( self::$refuse[ $key ] ) ) { self::$refused[ $key ] = self::$refuse[ $key ]; continue; }
			if ( in_array( $key, self::$hold, true ) ) { continue; }
			$written[ $key ] = $value;
		}

		if ( ! $dry ) { $GLOBALS['settings'] = $written; }

		return $written;
	}
	public static function last_refused() { return self::$refused; }
	public static function masked_token() { return self::mask( 'api_token' ); }
	public static function masked_schema_token() { return self::mask( 'schema_token' ); }
	public static function masked_slack_webhook() { return self::mask( 'checker_slack_webhook' ); }
	private static function mask( $key ) { $v = (string) self::get_value( $key, '' ); return '' === $v ? '' : str_repeat( '•', 12 ) . substr( $v, -4 ); }
}
$GLOBALS['settings'] = array();
class WPCPM_Mentor_Application {
	public static function by_reference( $reference ) {
		if ( 'MAPP-2026-0503' !== $reference ) {
			return null;
		}

		$post     = new WP_Post();
		$post->ID = 503;

		return $post;
	}
}
class WPCPM_Mentor_Airtable_Row {
	public static $preview = array();
	public static $checks  = array();
	public static $asked   = array();
	public static $reasons = array();
	public static $lines_when_asked = array();
	/** Whether each ask came while the command held the old base open (`WPCPM_Airtable::by_hand()`). */
	public static $open    = array();
	public static function preview( WP_Post $post, WPCPM_Airtable $airtable ) { self::$asked[] = array( 'preview', $post->ID ); self::$open[] = WPCPM_Airtable::$open; return self::$preview; }
	public static function check_row( $email, WPCPM_Airtable $airtable ) { self::$asked[] = array( 'check', $email ); self::$open[] = WPCPM_Airtable::$open; self::$lines_when_asked = WP_CLI::$lines; return array_shift( self::$checks ); }
	/** The real one's sentences for a name the base lacks and for columns that could not be read, with the reason when it is asked for, which is kept. */
	public static function left_out_sentence( array $left_out, $reasons = false ) {
		self::$reasons[] = $reasons;
		$sentences       = array();

		foreach ( $left_out as $column => $entry ) {
			if ( 'unread' === $entry['why'] ) {
				$sentences[] = 'The base\'s columns could not be read' . ( $reasons ? ': ' . implode( ', ', $entry['values'] ) : '.' );
				continue;
			}

			$sentences[] = sprintf( '%1$s: not in the base: %2$s.', $column, implode( ', ', $entry['values'] ) );
		}

		return implode( ' ', $sentences );
	}
}

require_once __DIR__ . '/../includes/class-wpcpm-roles.php';
require_once __DIR__ . '/../includes/class-wpcpm-dates.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-mentor-engagement.php';
// The real lookup of a mentor and the real list of their students, which `wp wpcredits mentor` prints,
// and the real sync `wp wpcredits sync_mentors` runs, with its guard and the wait it shares.
require_once __DIR__ . '/../includes/modules/class-wpcpm-sync-guard.php';
require_once __DIR__ . '/../includes/class-wpcpm-lock.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-students-sync.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-mentors-sync.php';
require_once __DIR__ . '/../includes/tools/class-wpcpm-mentor-checker-profile.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-mentor-directory.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-mentors-dashboard.php';
require_once __DIR__ . '/../includes/class-wpcpm-cli.php';

/*
 * The three pieces of the Institutions module the switch of the institutions' record asks (round 2 of the whole-branch
 * wave, point 5), at their contracts: the guard's answer (`$GLOBALS['move_answer']`, true by default, each ask
 * counted), the list of index changes owed (each emptying noting what the switch was stored as then), and the names of
 * the schools whose copies Airtable has not taken (`$GLOBALS['copy_names']`). The switch itself is the real one.
 */
class WPCPM_Institutions_Index {
	/** As the real one answers, for the mentors sync's question whether the site keeps the record. */
	public static function on_site() { return ! empty( WPCPM_Settings::get_value( 'institutions_on_site', false ) ); }
	/** No school of its own: the names are the stored ones (1.123.143). */
	public static function rows() { return array(); }
	public static function may_turn_on() {
		$GLOBALS['move_asked'] = ( $GLOBALS['move_asked'] ?? 0 ) + 1;
		return $GLOBALS['move_answer'] ?? true;
	}
}
class WPCPM_Institution_Agreement {
	public static function forget_index_debts() {
		$GLOBALS['debts_forgotten'][] = ! empty( WPCPM_Settings::get()['institutions_on_site'] );
		return true;
	}
}
require_once __DIR__ . '/../includes/modules/class-wpcpm-institutions-switch.php';
// The switch of the students' and mentors' record, real, and the reader it asks whether the setting is on.
require_once __DIR__ . '/../includes/modules/class-wpcpm-people.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-switch.php';

$fails = 0;
$total = 0;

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

/** Run the command; its exit code. */
function run_seed() {
	WP_CLI::$lines               = array();
	WPCPM_Track_Store::$compiled = 0;

	try {
		( new WPCPM_CLI() )->seed_tracks();
	} catch ( ExitSignal $e ) {
		return 1;
	}

	return 0;
}

echo "=== wp wpcredits seed_tracks ===\n";

WPCPM_Track_Store::$seeded = array( '150h' => 41, 'sensei' => false, 'design' => 43, 'dev' => 44 );
$exit                      = run_seed();

ck( 'every seed is reported, created and published or already there, the tracks compiled once, by seed(), and the command exits 0',
    array( $exit, WP_CLI::$lines, WPCPM_Track_Store::$compiled ),
    array(
        0,
        array(
            'log: 150h   created as track 41 and published',
            'log: sensei already in the Track Builder',
            'log: design created as track 43 and published',
            'log: dev    created as track 44 and published',
            'success: The four original tracks are in the Track Builder, and every published track is compiled.',
        ),
        1,
    ) );

WPCPM_Track_Store::$seeded = array(
	'150h'   => 41,
	'sensei' => new WP_Error( 'wpcpm_track_insert', 'The post could not be created.' ),
	'design' => new WP_Error( 'wpcpm_track_insert', 'The post could not be created.' ),
	'dev'    => 44,
);
$exit                      = run_seed();

ck( 'a seed that fails is warned about, the rest are still tried and compiled once, by seed(), and the command exits non-zero naming the ones that failed (decision 33)',
    array( $exit, WP_CLI::$lines, WPCPM_Track_Store::$compiled ),
    array(
        1,
        array(
            'log: 150h   created as track 41 and published',
            'warning: sensei: The post could not be created.',
            'warning: design: The post could not be created.',
            'log: dev    created as track 44 and published',
            'error: Not created: sensei, design. The others are in the Track Builder; run the command again once the reason is put right.',
        ),
        1,
    ) );

echo "\n=== wp wpcredits institutions_seed ===\n";

/** The seed, stood in: what the command does around it is what is read here (the seed's own suite reads the seed). */
class WPCPM_Institution_Seed {
	public static $plan    = array( 'areas' => array() );
	public static $done    = array();
	public static $applied = 0;
	public static function plan( $client ) { return self::$plan; }
	public static function summary( array $plan ) { return array( 'Line one.', 'Line two.' ); }
	public static function apply( array $plan ) { ++self::$applied; return self::$done; }
}

/** The command with its Airtable client stood in. */
class Seed_CLI extends WPCPM_CLI {
	protected function seed_client() { return new stdClass(); }
}

function run_institutions_seed( array $assoc ) {
	WP_CLI::$lines              = array();
	WPCPM_Institution_Seed::$applied = 0;

	try {
		( new Seed_CLI() )->institutions_seed( array(), $assoc );
	} catch ( ExitSignal $e ) {
		return 1;
	}

	return 0;
}

WPCPM_Institution_Seed::$done = array( 'areas' => 1, 'areas_kept' => false, 'booking' => 2, 'assigned_area' => 1, 'assigned_original' => 2, 'tutors' => 4, 'failed' => array() );
$written                     = 'Written: 1 country is given an Administrator; 2 booking links are added; 3 institutions are assigned; 4 tutors are added.';

$exit = run_institutions_seed( array( 'dry-run' => true ) );
ck( '--dry-run prints the summary and says nothing was written, asks nothing and writes nothing',
    array( $exit, WP_CLI::$lines, WPCPM_Institution_Seed::$applied ),
    array( 0, array( 'log: Line one.', 'log: Line two.', 'success: Dry run: nothing was written.' ), 0 ) );

$exit = run_institutions_seed( array( 'yes' => true ) );
ck( '--yes writes without asking, and says what was written',
    array( $exit, WP_CLI::$lines, WPCPM_Institution_Seed::$applied ),
    array( 0, array( 'log: Line one.', 'log: Line two.', 'success: ' . $written ), 1 ) );

$GLOBALS['confirm_yes'] = true;
$exit                   = run_institutions_seed( array() );
ck( 'with no flag it asks, and on a yes writes',
    array( $exit, WP_CLI::$lines, WPCPM_Institution_Seed::$applied ),
    array( 0, array( 'log: Line one.', 'log: Line two.', 'confirm: Write this to the site?', 'success: ' . $written ), 1 ) );

$GLOBALS['confirm_yes'] = false;
$exit                   = run_institutions_seed( array() );
ck( 'on a no it writes nothing and exits non-zero',
    array( $exit, WP_CLI::$lines, WPCPM_Institution_Seed::$applied ),
    array( 1, array( 'log: Line one.', 'log: Line two.', 'confirm: Write this to the site?', 'error: Aborted' ), 0 ) );

WPCPM_Institution_Seed::$done['failed'] = array( 'The site refused the areas, so none was written.' );
$exit                                   = run_institutions_seed( array( 'yes' => true ) );
ck( 'a refused write ends the command with an error naming it, as seed_tracks does, after what was written',
    array( $exit, WP_CLI::$lines ),
    array( 1, array( 'log: Line one.', 'log: Line two.', 'log: ' . $written, 'error: Not everything was written. The site refused the areas, so none was written.' ) ) );

// The sentence is the site's, so it is translated, with a note saying what fills it (1.123.84).
ck( 'and that sentence is translatable, with a note for translators',
    1 === preg_match( "#/\\* translators: [^*]+\\*/\\s*__\\( 'Not everything was written\\. %s', 'wpcredits-program-manager' \\)#", (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cli.php' ) ),
    true );

WPCPM_Institution_Seed::$plan = new WP_Error( 'wpcpm_airtable_down', 'Airtable said no.' );
$exit                         = run_institutions_seed( array( 'yes' => true ) );
ck( 'a read that fails is the error, and nothing is written',
    array( $exit, WP_CLI::$lines, WPCPM_Institution_Seed::$applied ),
    array( 1, array( 'error: Airtable said no.' ), 0 ) );

echo "\n=== wp wpcredits institutions_import ===\n";

/**
 * The import, stood in: what the command does around it is read here (the import's own suite reads the import). Each
 * call is recorded, and each answer is what a check sets.
 */
class WPCPM_Institutions_Move {
	public static $ready   = true;
	public static $read    = array( 'v' => 1, 'read' => 1 );
	public static $file    = array( 'v' => 1, 'read' => 2 );
	public static $saved   = true;
	public static $plan    = array( 'plan' => true );
	public static $done    = array( 'failed' => array() );
	public static $calls   = array();
	public static function ready( $at ) { self::$calls[] = 'ready'; return self::$ready; }
	public static function read( $client, array $options = array() ) { self::$calls[] = 'read ' . ( false === $options['comments'] ? 'without comments' : 'with comments' ); return self::$read; }
	public static function read_file( $path ) { self::$calls[] = 'read_file ' . $path; return self::$file; }
	public static function encode( array $read ) { return '{"read":' . $read['read'] . '}'; }
	public static function save( array $read, $path ) { self::$calls[] = 'save ' . $path; return self::$saved; }
	public static function plan( array $read ) { self::$calls[] = 'plan ' . $read['read']; return self::$plan; }
	public static function summary( array $plan ) { return array( 'Summary one.', 'Summary two.' ); }
	public static function apply( array $plan ) { self::$calls[] = 'apply'; return self::$done; }
	public static function written( array $done ) { return 'Written: it all.'; }
	/** Whether this is a rehearsal copy, as a check says: the switch's --stop-after asks it. */
	public static $rehearsal = false;
	public static function rehearsal() { return self::$rehearsal; }
}

/** The command with its client and its two streams stood in. */
class Import_CLI extends WPCPM_CLI {
	protected function seed_client() { WPCPM_Institutions_Move::$calls[] = 'client'; return new stdClass(); }
	protected function to_stdout( $text ) { WP_CLI::$lines[] = 'stdout: ' . $text; }
	protected function to_stderr( $line ) { WP_CLI::$lines[] = 'stderr: ' . $line; }
}

function run_import( array $assoc ) {
	WP_CLI::$lines                   = array();
	WPCPM_Institutions_Move::$calls = array();

	try {
		( new Import_CLI() )->institutions_import( array(), $assoc );
	} catch ( ExitSignal $e ) {
		return 1;
	}

	return 0;
}

$exit = run_import( array( 'dry-run' => true ) );
ck( '--dry-run reads with the comments, prints the summary and writes nothing',
    array( $exit, WP_CLI::$lines, WPCPM_Institutions_Move::$calls ),
    array( 0, array( 'log: Summary one.', 'log: Summary two.', 'success: Dry run: nothing was written.' ), array( 'ready', 'client', 'read with comments', 'plan 1' ) ) );

$exit = run_import( array( 'dry-run' => true, 'skip-comments' => true ) );
ck( '--skip-comments reads without them', WPCPM_Institutions_Move::$calls, array( 'ready', 'client', 'read without comments', 'plan 1' ) );

$GLOBALS['confirm_yes'] = false;
$exit                   = run_import( array() );
ck( 'with no flag it prints the summary first and asks; on a no it writes nothing and exits non-zero',
    array( $exit, WP_CLI::$lines, in_array( 'apply', WPCPM_Institutions_Move::$calls, true ) ),
    array( 1, array( 'log: Summary one.', 'log: Summary two.', 'confirm: Write this to the site?', 'error: Aborted' ), false ) );

$exit = run_import( array( 'yes' => true ) );
ck( '--yes writes without asking, and says what was written',
    array( $exit, WP_CLI::$lines, WPCPM_Institutions_Move::$calls ),
    array( 0, array( 'log: Summary one.', 'log: Summary two.', 'success: Written: it all.' ), array( 'ready', 'client', 'read with comments', 'plan 1', 'apply' ) ) );

WPCPM_Institutions_Move::$done = array( 'failed' => array( 'The note x was not added: no.' ) );
$exit                          = run_import( array( 'yes' => true ) );
ck( 'a refused write ends with an error naming it, after what was written',
    array( $exit, array_slice( WP_CLI::$lines, -2 ) ),
    array( 1, array( 'log: Written: it all.', 'error: Not everything was written. The note x was not added: no.' ) ) );
WPCPM_Institutions_Move::$done = array( 'failed' => array() );

$exit = run_import( array( 'dry-run' => true, 'save' => '/some/where/read.json' ) );
ck( '--save writes the read to the file, says so, then the summary',
    array( $exit, WP_CLI::$lines, WPCPM_Institutions_Move::$calls ),
    array( 0, array( 'log: The read is saved in /some/where/read.json, for your account alone.', 'log: Summary one.', 'log: Summary two.', 'success: Dry run: nothing was written.' ), array( 'ready', 'client', 'read with comments', 'save /some/where/read.json', 'plan 1' ) ) );

WPCPM_Institutions_Move::$saved = new WP_Error( 'wpcpm_import_save_place', 'That file would sit in a repository or on the site. Save it under ~/Projects/wpcredits-airtable-exit/ instead.' );
$exit                           = run_import( array( 'yes' => true, 'save' => '/a/repo/read.json' ) );
ck( 'a refused place stops the command before the plan, with the refusal',
    array( $exit, WP_CLI::$lines, in_array( 'plan 1', WPCPM_Institutions_Move::$calls, true ) ),
    array( 1, array( 'error: That file would sit in a repository or on the site. Save it under ~/Projects/wpcredits-airtable-exit/ instead.' ), false ) );
WPCPM_Institutions_Move::$saved = true;

$exit = run_import( array( 'yes' => true, 'save' => '-' ) );
ck( '--save=- puts the read on standard output and the summary on standard error, and writes nothing to the site',
    array( $exit, WP_CLI::$lines, in_array( 'apply', WPCPM_Institutions_Move::$calls, true ) ),
    array( 0, array( 'stdout: {"read":1}', 'stderr: Summary one.', 'stderr: Summary two.', 'stderr: Dry run: nothing was written.' ), false ) );

$exit = run_import( array( 'yes' => true, 'from' => '/some/where/read.json' ) );
ck( '--from reads the file instead of Airtable, with no client, and plans and writes from it',
    array( $exit, WPCPM_Institutions_Move::$calls ),
    array( 0, array( 'ready', 'read_file /some/where/read.json', 'plan 2', 'apply' ) ) );

WPCPM_Institutions_Move::$ready = new WP_Error( 'wpcpm_import_on_site', 'The site already keeps the record. The import runs before the switch.' );
$exit                           = run_import( array( 'dry-run' => true ) );
ck( 'a refusal before the read is the error, and nothing is read',
    array( $exit, WP_CLI::$lines, WPCPM_Institutions_Move::$calls ),
    array( 1, array( 'error: The site already keeps the record. The import runs before the switch.' ), array( 'ready' ) ) );
WPCPM_Institutions_Move::$ready = true;

WPCPM_Institutions_Move::$read = new WP_Error( 'wpcpm_import_comments', 'Airtable refused the record comments, so nothing was brought over.' );
$exit                          = run_import( array( 'dry-run' => true ) );
ck( 'a read Airtable refuses is the error, and nothing is planned',
    array( $exit, WP_CLI::$lines, in_array( 'plan 1', WPCPM_Institutions_Move::$calls, true ) ),
    array( 1, array( 'error: Airtable refused the record comments, so nothing was brought over.' ), false ) );
WPCPM_Institutions_Move::$read = array( 'v' => 1, 'read' => 1 );

echo "\n=== wp wpcredits people_import and people_parity ===\n";

/**
 * The import of the students and mentors and the report of differences, each stood in whole: the command's method is
 * two lines, and what it hands on is read here (each class's own suite reads its body).
 */
class WPCPM_People_Move {
	public static $calls = array();
	public static function command( array $args, array $assoc_args, $client = null ): void { self::$calls[] = array( 'command', $args, $assoc_args, null === $client ? 'no client' : 'a client' ); }
}

class WPCPM_People_Parity {
	public static $calls = array();
	public static function command( array $args, array $assoc_args ): void { self::$calls[] = array( $args, $assoc_args ); }
}

/** The command with its client stood in. */
class People_CLI extends WPCPM_CLI {
	protected function seed_client() { WPCPM_People_Move::$calls[] = 'client'; return new stdClass(); }
}

WPCPM_People_Move::$calls = array();
( new People_CLI() )->people_import( array(), array( 'dry-run' => true ) );
ck( 'people_import asks for the client, then hands its options and the client to the import',
    WPCPM_People_Move::$calls,
    array( 'client', array( 'command', array(), array( 'dry-run' => true ), 'a client' ) ) );

WPCPM_People_Move::$calls = array();
( new People_CLI() )->people_import( array(), array( 'from' => '/some/where/read.json', 'yes' => true ) );
ck( 'with --from it asks for no client: a saved read needs no Airtable',
    WPCPM_People_Move::$calls,
    array( array( 'command', array(), array( 'from' => '/some/where/read.json', 'yes' => true ), 'no client' ) ) );

WPCPM_People_Move::$calls = array();
( new People_CLI() )->people_import( array(), array( 'archive' => '-' ) );
ck( 'the archive is read from Airtable, so it asks for the client',
    WPCPM_People_Move::$calls,
    array( 'client', array( 'command', array(), array( 'archive' => '-' ), 'a client' ) ) );

WPCPM_People_Parity::$calls = array();
( new People_CLI() )->people_parity( array(), array( 'counts' => true ) );
( new People_CLI() )->people_parity( array(), array() );
ck( 'people_parity hands its options to the report, and asks for no client',
    array( WPCPM_People_Parity::$calls, WPCPM_People_Move::$calls ),
    array( array( array( array(), array( 'counts' => true ) ), array( array(), array() ) ), array( 'client', array( 'command', array(), array( 'archive' => '-' ), 'a client' ) ) ) );

echo "\n=== wp wpcredits check_mentors ===\n";

// Since 1.122.4 a promoting run sends the Slack message as it ends, and whoever ran it from a shell
// sees how that went, after the counts and before the last word.
WP_CLI::$lines                       = array();
WPCPM_Mentor_Checker_Slack::$sentence = 'Last Slack message sent 1 min ago, naming 1 mentor.';
$before                              = time();
( new WPCPM_CLI() )->check_mentors( array(), array( 'promote' => true ) );

ck( 'a run says how the Slack message went, after the counts and before the last word',
    array_slice( WP_CLI::$lines, -2 ),
    array( 'log: Last Slack message sent 1 min ago, naming 1 mentor.', 'success: Mentor status check complete.' ) );
ck( 'and asks only about a send since the run began, so an older message is not reported as this run\'s',
    is_int( WPCPM_Mentor_Checker_Slack::$since ) && WPCPM_Mentor_Checker_Slack::$since >= $before && WPCPM_Mentor_Checker_Slack::$since <= time(), true );

WP_CLI::$lines                       = array();
WPCPM_Mentor_Checker_Slack::$sentence = '';
( new WPCPM_CLI() )->check_mentors( array(), array() );

ck( 'and says nothing of Slack when there is nothing to say', array_slice( WP_CLI::$lines, -2 ), array( 'log: promoted     1', 'success: Mentor status check complete.' ) );

/**
 * Run check_mentors with the Airtable connection and the stop as given; the lines it wrote.
 *
 * @param bool   $configured Whether Airtable is connected.
 * @param bool   $skip       Whether Stop checking mentors in Airtable is ticked.
 * @param bool   $promote    Whether --promote is given.
 * @param string $error      Why Airtable's mentors could not be read, or ''.
 * @return string[]
 */
function run_check_mentors( $configured, $skip, $promote = false, $error = '' ) {
	WP_CLI::$lines                               = array();
	WPCPM_Mentor_Checker::$configured            = $configured;
	WPCPM_Mentor_Checker::$skip                  = $skip;
	WPCPM_Mentor_Checker_Runner::$airtable_error = $error;
	WPCPM_Mentor_Checker_Slack::$sentence        = '';

	( new WPCPM_CLI() )->check_mentors( array(), $promote ? array( 'promote' => true ) : array() );

	WPCPM_Mentor_Checker::$configured            = true;
	WPCPM_Mentor_Checker::$skip                  = false;
	WPCPM_Mentor_Checker_Runner::$airtable_error = '';

	return WP_CLI::$lines;
}

$both = run_check_mentors( true, false );
$site = run_check_mentors( false, false );

ck( 'check_mentors names the sources it reads: the site\'s applications and Airtable\'s mentors, or the site\'s alone, and says when Airtable is not connected',
	array( array_slice( $both, 0, 2 ), array_slice( $site, 0, 3 ) ),
	array(
		array(
			'log: Checking the applications selected on this site and the Airtable mentors with status "Vetted - positive" for "The course" - report only.',
			'log: [  1] Mentor One                   completed        Moved from "Vetted - positive" to "Active".',
		),
		array(
			'log: Checking the applications selected on this site for "The course" - report only.',
			'log: Airtable is not connected: only the applications selected on this site are checked.',
			'log: [  1] Mentor One                   completed        Moved from "Vetted - positive" to "Active".',
		),
	) );
ck( 'and it no longer refuses without the connection: it runs to its last word',
	array( end( $site ), in_array( 'error: Airtable is not configured.', $site, true ) ), array( 'success: Mentor status check complete.', false ) );

$stopped = run_check_mentors( true, true, true );

ck( 'with Stop checking mentors in Airtable ticked the site\'s are named alone, and nothing says Airtable is not connected, since it is; --promote is said as it was',
	array_slice( $stopped, 0, 2 ),
	array(
		'log: Checking the applications selected on this site for "The course" - will promote to "Active".',
		'log: [  1] Mentor One                   completed        Moved from "Vetted - positive" to "Active".',
	) );

$both_down = run_check_mentors( false, true );

ck( 'ticked and not connected both, the site\'s alone are named and the connection is said too', array_slice( $both_down, 0, 2 ),
	array(
		'log: Checking the applications selected on this site for "The course" - report only.',
		'log: Airtable is not connected: only the applications selected on this site are checked.',
	) );

// Once the site keeps the students' and mentors' record the run reads the applications alone, connected or not.
$GLOBALS['settings'] = array( 'people_on_site' => true );
$kept                = array( run_check_mentors( true, false ), run_check_mentors( false, false ) );
$GLOBALS['settings'] = array();

ck( 'in site mode the site\'s applications alone are named, connected or not, and nothing says Airtable is not connected',
	array( array_slice( $kept[0], 0, 2 ), $kept[1] === $kept[0], preg_grep( '/Airtable/', $kept[1] ) ),
	array(
		array(
			'log: Checking the applications selected on this site for "The course" - report only.',
			'log: [  1] Mentor One                   completed        Moved from "Vetted - positive" to "Active".',
		),
		true,
		array(),
	) );

$unread = run_check_mentors( true, false, false, 'Airtable is out of reach.' );

ck( 'an Airtable read that failed is a warning above the counts, with what is left out',
	array( array_slice( $unread, 2, 2 ) ),
	array( array(
		'warning: Airtable could not be read, so its mentors were left out of this run: Airtable is out of reach.',
		'log: checked      1',
	) ) );
ck( 'and no warning is printed for a run that read both', in_array( true, array_map( function ( $line ) { return 0 === strpos( $line, 'warning:' ); }, $both ), true ), false );

echo "\n=== wp wpcredits outcome_figures ===\n";

/**
 * Run the command with some options; its exit code.
 *
 * @param array $options The options, as WP-CLI hands them over.
 * @return int
 */
function run_figures( array $options ) {
	WP_CLI::$lines                = array();
	WPCPM_Outcome_Figures::$asked = array();

	try {
		( new WPCPM_CLI() )->outcome_figures( array(), $options );
	} catch ( ExitSignal $e ) {
		return 1;
	}

	return 0;
}

$today_run = array(
	'result'  => 'dry_run',
	'reason'  => '',
	'message' => '',
	'figures' => array(
		'graduation' => array( 'share' => 87, 'count' => 361, 'n' => 413 ),
		'recommend'  => array( 'share' => 88, 'count' => 277, 'n' => 315 ),
		'keep'       => array( 'share' => 79, 'count' => 245, 'n' => 310 ),
	),
	'rows'    => array( 'reports' => 413, 'feedback' => 834 ),
);
$counts    = array(
	'log: Students Reports: 413 rows read',
	'log:   Graduates (G):           361',
	'log:   Dropped out (D):         52',
	'log:   Graduation share:        87% of 413',
	'log: Feedback: 834 rows read (P: the answers of Likely, N: every answer to the question)',
	'log:   Would recommend:         P 277 of N 315, 88%',
	'log:   Keep contributing:       P 245 of N 310, 79%',
);

WPCPM_Outcome_Figures::$run   = $today_run;
WPCPM_Outcome_Figures::$names = array(
	'fldyXVlkChJaO9Q47' => 'Name',
	'fldCMdqqJGAUQ9nbV' => 'Status',
	'fldZXbvOTIGad6r90' => 'F4 How likely are you to recommend the program?',
	'fld8RZMdCLYKtwcLN' => '',
);
$exit = run_figures( array( 'refresh' => true, 'dry-run' => true ) );

ck( '--refresh --dry-run reads once, asking to store nothing, prints G, D, N and P for both questions, with P and N defined, and under a heading the name the base gives each field ID, and exits 0',
	array( $exit, WPCPM_Outcome_Figures::$asked, WP_CLI::$lines ),
	array(
		0,
		array( array( 'dry_run' => true, 'accept' => false ) ),
		array_merge(
			$counts,
			array(
				'log: The base\'s names for the four field IDs:',
				'log:   fldyXVlkChJaO9Q47    Name',
				'log:   fldCMdqqJGAUQ9nbV    Status',
				'log:   fldZXbvOTIGad6r90    F4 How likely are you to recommend the program?',
				'log:   fld8RZMdCLYKtwcLN    (not in its table)',
				'success: Dry run complete - nothing was stored.',
			)
		),
	) );

WPCPM_Outcome_Figures::$names = new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 403): no further detail' );
run_figures( array( 'refresh' => true, 'dry-run' => true ) );

ck( 'a token that may not read the base\'s metadata is a warning, and the counts still stand',
	array_slice( WP_CLI::$lines, -2 ),
	array( 'warning: The base\'s names for the four fields could not be read: Airtable request failed (HTTP 403): no further detail', 'success: Dry run complete - nothing was stored.' ) );

// A base with no answers to a question has no share to print: the dry run says so rather than 0%.
WPCPM_Outcome_Figures::$run = array_merge(
	$today_run,
	array(
		'figures' => array(
			'graduation' => array( 'share' => null, 'count' => 0, 'n' => 0 ),
			'recommend'  => array( 'share' => null, 'count' => 0, 'n' => 0 ),
			'keep'       => array( 'share' => null, 'count' => 0, 'n' => 0 ),
		),
		'rows'    => array( 'reports' => 0, 'feedback' => 0 ),
	)
);
run_figures( array( 'refresh' => true, 'dry-run' => true ) );

ck( 'a dry run over a base with nothing to count says there is no share, and counts zero for each',
	array_slice( WP_CLI::$lines, 0, 7 ),
	array(
		'log: Students Reports: 0 rows read',
		'log:   Graduates (G):           0',
		'log:   Dropped out (D):         0',
		'log:   Graduation share:        no share of 0',
		'log: Feedback: 0 rows read (P: the answers of Likely, N: every answer to the question)',
		'log:   Would recommend:         P 0 of N 0, no share',
		'log:   Keep contributing:       P 0 of N 0, no share',
	) );

WPCPM_Outcome_Figures::$run = array_merge( $today_run, array( 'result' => 'stored' ) );
$exit                       = run_figures( array( 'refresh' => true ) );

ck( '--refresh stores what passes the guards, after the counts',
	array( $exit, WPCPM_Outcome_Figures::$asked, WP_CLI::$lines ),
	array( 0, array( array( 'dry_run' => false, 'accept' => false ) ), array_merge( $counts, array( 'success: The outcome figures are stored.' ) ) ) );

WPCPM_Outcome_Figures::$run = array_merge( $today_run, array( 'result' => 'held', 'reason' => 'moved', 'message' => 'Held: the graduation share moved from 87% to 76%, by more than 10 points.' ) );
$exit                       = run_figures( array( 'refresh' => true ) );

ck( 'a held read prints its counts, says why and how to store it once checked, and exits non-zero',
	array( $exit, array_slice( WP_CLI::$lines, -1 ) ),
	array( 1, array( 'error: Held: the graduation share moved from 87% to 76%, by more than 10 points. Nothing was stored. Once the counts above are checked, --refresh --accept stores them.' ) ) );

// A numerator of zero is never stored, with --accept or without: a hold for it must not send a person
// to --accept (the first parity run is where a renamed status or answer shows up as a zero).
WPCPM_Outcome_Figures::$run = array_merge(
	$today_run,
	array(
		'result'  => 'held',
		'reason'  => 'zero',
		'message' => 'Held: no answers of likely to keep contributing were counted.',
		'figures' => array_merge( $today_run['figures'], array( 'keep' => array( 'share' => 0, 'count' => 0, 'n' => 310 ) ) ),
	)
);
$zero_sentence = 'error: Held: no answers of likely to keep contributing were counted. Nothing was stored. --accept never stores a count of zero; a zero usually means a renamed status or answer, so check the base with --refresh --dry-run.';
$zero_runs     = array();

foreach ( array( array( 'refresh' => true ), array( 'refresh' => true, 'accept' => true ) ) as $options ) {
	$zero_runs[] = array( run_figures( $options ), array_slice( WP_CLI::$lines, -1 ), false !== strpos( implode( "\n", WP_CLI::$lines ), '--refresh --accept stores' ) );
}

ck( 'a hold for a count of zero ends in its own sentence, with --refresh alone and with --refresh --accept: nothing stored, --accept never stores a zero, check the base with a dry run, and never "--refresh --accept stores them"; non-zero exit',
	$zero_runs, array( array( 1, array( $zero_sentence ), false ), array( 1, array( $zero_sentence ), false ) ) );

WPCPM_Outcome_Figures::$run = array_merge( $today_run, array( 'result' => 'stored' ) );
run_figures( array( 'refresh' => true, 'accept' => true ) );

ck( '--refresh --accept asks to store a read the guards would hold',
	WPCPM_Outcome_Figures::$asked, array( array( 'dry_run' => false, 'accept' => true ) ) );

$refusals = array();

foreach ( array(
	array( 'result' => 'failed', 'reason' => 'refused', 'message' => 'Failed: Airtable refused the token.', 'figures' => array(), 'rows' => array() ),
	array( 'result' => 'busy', 'reason' => 'busy', 'message' => 'Another read of the outcome figures is running. Try again in a few minutes.', 'figures' => array(), 'rows' => array() ),
	array( 'result' => 'not_connected', 'reason' => 'not_connected', 'message' => 'Not connected.', 'figures' => array(), 'rows' => array() ),
) as $refused ) {
	WPCPM_Outcome_Figures::$run = $refused;
	$refusals[]                 = array( run_figures( array( 'refresh' => true ) ), WP_CLI::$lines );
}

ck( 'a failed read, a read already running and a site with no token each end at once with their sentence and a non-zero exit',
	$refusals,
	array(
		array( 1, array( 'error: Failed: Airtable refused the token.' ) ),
		array( 1, array( 'error: Another read of the outcome figures is running. Try again in a few minutes.' ) ),
		array( 1, array( 'error: Airtable is not configured.' ) ),
	) );

$misused = array();

foreach ( array( array( 'dry-run' => true ), array( 'accept' => true ), array( 'refresh' => true, 'dry-run' => true, 'accept' => true ) ) as $options ) {
	$misused[] = array( run_figures( $options ), WP_CLI::$lines, WPCPM_Outcome_Figures::$asked );
}

ck( '--dry-run or --accept without --refresh, or the two together, are refused before anything is read',
	$misused,
	array(
		array( 1, array( 'error: --dry-run and --accept go with --refresh.' ), array() ),
		array( 1, array( 'error: --dry-run and --accept go with --refresh.' ), array() ),
		array( 1, array( 'error: Use --dry-run or --accept, not both.' ), array() ),
	) );

WPCPM_Outcome_Figures::$stored    = array(
	'read'       => 1791788405,
	'graduation' => array( 'share' => 87, 'count' => 361, 'n' => 413 ),
	'recommend'  => array( 'share' => 88, 'count' => 277, 'n' => 315 ),
	'keep'       => array( 'share' => 41, 'count' => 9, 'n' => 22 ),
);
WPCPM_Outcome_Figures::$published = array(
	'read'    => 1791788405,
	'figures' => array(
		'graduation' => array( 'share' => 87, 'count' => 361, 'n' => 413 ),
		'recommend'  => array( 'share' => 88, 'count' => 277, 'n' => 315 ),
	),
);
WPCPM_Outcome_Figures::$status    = array( 'time' => 1792393209, 'result' => 'failed', 'reason' => 'unreachable', 'message' => 'Failed: Airtable request failed (HTTP 503): no further detail' );
$exit                             = run_figures( array() );

ck( 'with no option it reads nothing: the stored set and when it was read, what the homepage may show of it, and the last attempt',
	array( $exit, WPCPM_Outcome_Figures::$asked, WP_CLI::$lines ),
	array(
		0,
		array(),
		array(
			'log: Stored, read 2026-10-12 07:00 UTC:',
			'log:   graduation   87%, 361 of 413',
			'log:   recommend    88%, 277 of 315',
			'log:   keep         41%, 9 of 22',
			'log: Shown on the homepage: graduation, recommend',
			'log: Last attempt, 2026-10-19 07:00 UTC: failed - Failed: Airtable request failed (HTTP 503): no further detail',
			'success: Nothing was read or stored.',
		),
	) );

WPCPM_Outcome_Figures::$status = array( 'time' => 1792393209, 'result' => 'stored', 'reason' => '', 'message' => '' );
run_figures( array() );

ck( 'a stored attempt has no sentence, so the last attempt ends at its result',
	array_slice( WP_CLI::$lines, -2, 1 ), array( 'log: Last attempt, 2026-10-19 07:00 UTC: stored' ) );

WPCPM_Outcome_Figures::$stored    = array();
WPCPM_Outcome_Figures::$published = array();
WPCPM_Outcome_Figures::$status    = array();
run_figures( array() );

ck( 'and on a site that never stored any, says so',
	WP_CLI::$lines, array( 'log: No figures are stored yet.', 'log: Shown on the homepage: none', 'success: Nothing was read or stored.' ) );

// The weekly run holds the first set: the last attempt says how to check it and store it.
WPCPM_Outcome_Figures::$status = array( 'time' => 1791788405, 'result' => 'held', 'reason' => 'first', 'message' => 'Held: the first figures are stored by a person, not by the weekly read. Run wp wpcredits outcome_figures --refresh --dry-run and compare its counts with the WordPress Credits impact dashboard\'s, then store them with wp wpcredits outcome_figures --refresh.' );
run_figures( array() );

ck( 'a first set the weekly run held: nothing stored, and the last attempt says to compare the counts with the dashboard\'s with --refresh --dry-run and store them with --refresh',
	WP_CLI::$lines,
	array(
		'log: No figures are stored yet.',
		'log: Shown on the homepage: none',
		'log: Last attempt, 2026-10-12 07:00 UTC: held - Held: the first figures are stored by a person, not by the weekly read. Run wp wpcredits outcome_figures --refresh --dry-run and compare its counts with the WordPress Credits impact dashboard\'s, then store them with wp wpcredits outcome_figures --refresh.',
		'success: Nothing was read or stored.',
	) );

// The run option edited by hand: a part missing, or not the type a run writes. The line leaves it
// out, and no warning comes of it.
$cli_warnings = array();

set_error_handler( static function ( $number, $message ) use ( &$cli_warnings ) { $cli_warnings[] = $message; return true; } );

$odd_attempts = array();

foreach ( array(
	array( 'result' => 'failed' ),
	array( 'time' => '1792393209', 'result' => 'held', 'message' => array( 'Held' ) ),
	array( 'time' => 1792393209, 'result' => array( 'stored' ), 'message' => 7 ),
) as $odd ) {
	WPCPM_Outcome_Figures::$status = $odd;
	run_figures( array() );
	$odd_attempts[] = WP_CLI::$lines[2];
}

restore_error_handler();
WPCPM_Outcome_Figures::$status = array();

ck( 'a last attempt with no time, no sentence, or one of either that is not what a run writes, prints what it has, with no warning',
	array( $odd_attempts, $cli_warnings ),
	array( array( 'log: Last attempt: failed', 'log: Last attempt: held', 'log: Last attempt, 2026-10-19 07:00 UTC: unknown' ), array() ) );

echo "\n=== wp wpcredits sync_mentors and the count check (1.123.58) ===\n";

// The real mentors sync, over twelve mentors read while 140 accounts are linked: a run the guard stops
// ends with the command's own sentence, and --accept starts a run that goes past it.
$GLOBALS['settings'] = array(
	'mentor_status'      => 'Active',
	'mentors_table'      => 'Mentors',
	'reports_table'      => 'Reports',
	'students_table'     => 'Students',
	'institutions_table' => 'Institutions',
	'institutions_name_field' => 'Name',
	'teams_table'        => 'Teams',
	'teams_name_field'   => 'Name',
	'on_inactive'        => 'revoke',
);
$GLOBALS['mentor_rows'] = array();
for ( $i = 1; $i <= 12; $i++ ) {
	$GLOBALS['mentor_rows'][] = array( 'id' => sprintf( 'recMENTOR%04d', $i ), 'fields' => array( 'Full Name' => 'Mentor ' . $i ) );
}
$GLOBALS['linked_active'] = 140;
$GLOBALS['options']       = array();

$stopped_lines = cli_lines( 'sync_mentors', array() );
ck( 'a CLI run the guard stops ends with its own sentence, naming --accept',
	array( end( $stopped_lines ), WPCPM_Mentors_Sync::is_stopped() ),
	array( 'error: Airtable returned 12 mentors. That is under half of the 140 accounts linked to a mentor\'s record, so the mentors sync stopped before taking anyone\'s Mentor role, and every account was kept. If the base really holds that few now, run the command again with --accept.', true ) );

$GLOBALS['options']     = array();
$GLOBALS['mentor_rows'] = array();
$GLOBALS['linked_active'] = 1;
$none_lines = cli_lines( 'sync_mentors', array() );
ck( 'and a read of none says so, the one account in the singular', end( $none_lines ), 'error: Airtable returned no mentors. That is under half of the 1 account linked to a mentor\'s record, so the mentors sync stopped before taking anyone\'s Mentor role, and every account was kept. If the base really holds that few now, run the command again with --accept.' );

$GLOBALS['options'] = array();
$accepted_lines     = cli_lines( 'sync_mentors', array(), array( 'accept' => true ) );
$accepted_state     = get_option( WPCPM_Mentors_Sync::OPT_STATE );
ck( 'sync_mentors --accept starts an accepted run, which goes past the count check',
	array( ! empty( $accepted_state['accepted'] ), $accepted_state['phase'], array_key_exists( 'guard', $accepted_state ), end( $accepted_lines ) ),
	array( true, 'reports', false, 'error: The reports are not read here.' ) );

// One run at a time (LOG-05, 1.123.58): a run going and not stalled is not started over by the
// command, which says how to start it again; --restart is the deliberate restart, from the first step.
$going = array(
	'phase'   => 'reports',
	'offset'  => 'page2',
	'started' => time() - 30,
	'touched' => time(),
	'marker'  => 'the run going',
);
$GLOBALS['options']                                = array();
$GLOBALS['options'][ WPCPM_Mentors_Sync::OPT_STATE ] = $going;
$refused_lines                                       = cli_lines( 'sync_mentors', array() );
ck( 'sync_mentors refuses during a run and says how to restart',
	array( $refused_lines, get_option( WPCPM_Mentors_Sync::OPT_STATE ) === $going ),
	array( array( 'error: A sync is already running. Run the command with --restart to start it again from the beginning.' ), true ) );

$GLOBALS['options'][ WPCPM_Mentors_Sync::OPT_STATE ] = $going;
$GLOBALS['linked_active']                           = 140;
$restart_lines                                      = cli_lines( 'sync_mentors', array(), array( 'restart' => true ) );
$restarted                                          = get_option( WPCPM_Mentors_Sync::OPT_STATE );
ck( '--restart starts again',
	array( is_array( $restarted ) && ! array_key_exists( 'marker', $restarted ), WPCPM_Mentors_Sync::is_stopped(), false !== strpos( (string) end( $restart_lines ), 'run the command again with --accept' ) ),
	array( true, true, true ) );

$GLOBALS['settings']      = array();
$GLOBALS['options']       = array();
$GLOBALS['cron']          = array();
$GLOBALS['linked_active'] = 0;

echo "\n=== wp wpcredits sync_mentors waits with the fill (People R1, A17b) ===\n";

/**
 * A whole run of the real mentors sync, from the command: the twelve mentors read, every other table answered with no
 * rows, no account linked, so the run goes through every phase to its end; its lines.
 *
 * @param bool $shadow Whether `people_shadow` is on.
 */
function whole_run_lines( $shadow ) {
	$GLOBALS['settings'] = array(
		'mentor_status'           => 'Active',
		'mentors_table'           => 'Mentors',
		'reports_table'           => 'Reports',
		'students_table'          => 'Students',
		'institutions_table'      => 'Institutions',
		'institutions_name_field' => 'Name',
		'teams_table'             => 'Teams',
		'teams_name_field'        => 'Name',
		'on_inactive'             => 'revoke',
		'people_shadow'           => $shadow,
	);
	$GLOBALS['mentor_rows'] = array();
	for ( $i = 1; $i <= 12; $i++ ) {
		$GLOBALS['mentor_rows'][] = array( 'id' => sprintf( 'recMENTOR%04d', $i ), 'fields' => array( 'Full Name' => 'Mentor ' . $i ) );
	}
	$GLOBALS['serve_all']     = true;
	$GLOBALS['linked_active'] = 0;
	$GLOBALS['options']       = array();
	$GLOBALS['cron']          = array();

	$lines = cli_lines( 'sync_mentors', array() );

	$GLOBALS['serve_all'] = false;

	return $lines;
}

// The lines of a whole run with the setting off, recorded on the command as it was before this task (People R1, A17b):
// with the setting off the command prints them line for line.
$off_lines = whole_run_lines( false );
ck( 'with people_shadow off a whole run prints what the unchanged command printed, line for line',
	$off_lines,
	array(
		'log: [100%] Finished.',
		'log: described                0',
		'log: lookups                  0',
		'log: mentors_seen             12',
		'log: created                  0',
		'log: linked                   0',
		'log: updated                  0',
		'log: invited                  0',
		'log: relinked_invited         0',
		'log: revoked                  0',
		'log: skipped                  0',
		'log: conflicts                0',
		'log: students_seen            0',
		'log: past_seen                0',
		'log: assigned                 0',
		'log: unassigned               0',
		'log: orphaned                 0',
		'log: mentors_with_students    0',
		'log: told                     0',
		'warning: Could not read field descriptions from Airtable, so the built-in descriptions are being shown instead. Add the "schema.bases:read" scope to the token to use the descriptions written in Airtable. (No schema here.)',
		'success: Mentor sync complete.',
	) );
ck( 'and the run is done', WPCPM_Mentors_Sync::is_running(), false );

/** A whole run with the setting off whose mentors are read one page a turn ('turn'), or never past the second ('held'). */
function paged_run_lines( $mode ) {
	$GLOBALS['mentor_pages']   = $mode;
	$GLOBALS['mentor_fetches'] = 0;
	$lines                     = whole_run_lines( false );
	$GLOBALS['mentor_pages']   = '';
	return $lines;
}

$paged_lines = paged_run_lines( 'turn' );
ck( 'with people_shadow off, a run that needs several turns prints what the unchanged command printed for it, line for line (fix round 1)',
	$paged_lines,
	array(
		'log: [ 30%] Provisioning mentor accounts - 1 mentors read · 0 created · 0 linked',
		'log: [ 30%] Provisioning mentor accounts - 2 mentors read · 0 created · 0 linked',
		'log: [ 30%] Provisioning mentor accounts - 3 mentors read · 0 created · 0 linked',
		'log: [ 30%] Provisioning mentor accounts - 4 mentors read · 0 created · 0 linked',
		'log: [ 30%] Provisioning mentor accounts - 5 mentors read · 0 created · 0 linked',
		'log: [ 30%] Provisioning mentor accounts - 6 mentors read · 0 created · 0 linked',
		'log: [ 30%] Provisioning mentor accounts - 7 mentors read · 0 created · 0 linked',
		'log: [ 30%] Provisioning mentor accounts - 8 mentors read · 0 created · 0 linked',
		'log: [ 30%] Provisioning mentor accounts - 9 mentors read · 0 created · 0 linked',
		'log: [ 30%] Provisioning mentor accounts - 10 mentors read · 0 created · 0 linked',
		'log: [ 30%] Provisioning mentor accounts - 11 mentors read · 0 created · 0 linked',
		'log: [100%] Finished.',
		'log: described                0',
		'log: lookups                  0',
		'log: mentors_seen             12',
		'log: created                  0',
		'log: linked                   0',
		'log: updated                  0',
		'log: invited                  0',
		'log: relinked_invited         0',
		'log: revoked                  0',
		'log: skipped                  0',
		'log: conflicts                0',
		'log: students_seen            0',
		'log: past_seen                0',
		'log: assigned                 0',
		'log: unassigned               0',
		'log: orphaned                 0',
		'log: mentors_with_students    0',
		'log: told                     0',
		'warning: Could not read field descriptions from Airtable, so the built-in descriptions are being shown instead. Add the "schema.bases:read" scope to the token to use the descriptions written in Airtable. (No schema here.)',
		'success: Mentor sync complete.',
	) );
ck( 'and that run is done', WPCPM_Mentors_Sync::is_running(), false );
$held_lines = paged_run_lines( 'held' );
ck( 'with people_shadow off, a run still going after its 200 turns ends with the warning in place of the false "Finished." and success',
	array( WPCPM_Mentors_Sync::is_running(), in_array( 'log: [100%] Finished.', $held_lines, true ), count( preg_grep( '/^success:/', $held_lines ) ), end( $held_lines ) ),
	array( true, false, 0, 'warning: The sync is still running. Its next step runs by cron.' ) );

/*
 * The fill, stood in whole for the mentors sync's record phase and for the command (`WPCPM_People_Fill` is not loaded
 * in this suite): `tick()` makes the fill wait `$waits` times, 30 seconds of the stand-in's clock each, then ends it;
 * with `$hang` it plants another tick's lock on the sync, so each of the command's turns returns at once with the run
 * still at its record phase. `waiting()` reads the stand-in's clock, which `pause_until()` moves on to the time it is
 * asked to wait for, recording how long that was; nothing sleeps. `run()` keeps what it was asked and answers `$answer`.
 */
if ( true ) {
	class WPCPM_People_Fill {
		const LOCK = 'wpcpm_people_fill';
		public static $clock  = 0;
		public static $waits  = 0;
		public static $hang   = false;
		public static $ticks  = 0;
		public static $paused = array();
		public static $ran    = array();
		public static $answer = null;
		public static function now() { return time() + self::$clock; }
		public static function tick( $group, array &$state, $airtable, $deadline ) {
			++self::$ticks;
			$record = isset( $state['record'] ) && is_array( $state['record'] ) ? $state['record'] : array( 'step' => 'read', 'wait_until' => 0 );
			if ( (int) $record['wait_until'] > self::now() ) {
				return true;
			}
			if ( self::$hang ) {
				$GLOBALS['options'][ WPCPM_Mentors_Sync::OPT_LOCK ] = (string) ( time() + 600 );
			} elseif ( self::$waits > 0 ) {
				--self::$waits;
				$record['wait_until'] = self::now() + self::$wait;
			} else {
				$record['step']       = 'done';
				$record['wait_until'] = 0;
			}
			$state['record'] = $record;
			return true;
		}
		public static function waiting( array $state ) {
			$until = isset( $state['record']['wait_until'] ) ? (int) $state['record']['wait_until'] : 0;
			return $until > self::now() ? $until : 0;
		}
		public static $wait   = 30;
		/** As the real one: 60 seconds at most in one call, answering how long it paused. */
		public static function pause_until( $until ) {
			$seconds = min( 60, (int) $until - self::now() );
			if ( $seconds <= 0 ) {
				return 0;
			}
			self::$paused[] = $seconds;
			self::$clock   += $seconds;
			return $seconds;
		}
		public static function clear_stage( $group = '' ) {}
		public static function run( $airtable, array $options = array() ) {
			self::$ran[] = array( null === $airtable ? 'no client' : 'a client', $options );
			return self::$answer;
		}
		/** No fill ran since the switch compared the record. */
		public static function runs() { return array(); }
	}
}

/** A whole run with people_shadow on, the fill waiting this many times; its lines. */
function shadow_run_lines( $waits, $hang = false, $wait = 30 ) {
	WPCPM_People_Fill::$wait   = $wait;
	WPCPM_People_Fill::$clock  = 0;
	WPCPM_People_Fill::$waits  = $waits;
	WPCPM_People_Fill::$hang   = $hang;
	WPCPM_People_Fill::$ticks  = 0;
	WPCPM_People_Fill::$paused = array();

	return whole_run_lines( true );
}

$on_lines = shadow_run_lines( 3 );
ck( 'with people_shadow on, a fill that waits three times: the command waits through the fill\'s wait each time, for the fill\'s time',
	WPCPM_People_Fill::$paused,
	array( 30, 30, 30 ) );
ck( 'and ends "Finished." and "Mentor sync complete." only once the run is done',
	array( WPCPM_Mentors_Sync::is_running(), in_array( 'log: [100%] Finished.', $on_lines, true ), end( $on_lines ) ),
	array( false, true, 'success: Mentor sync complete.' ) );

$capped_lines = shadow_run_lines( 1, false, 130 );
ck( 'a fill that waits 130 seconds: the command pauses in steps of at most 60 until the time has come (fix round 1)',
	array( WPCPM_People_Fill::$paused, end( $capped_lines ) ),
	array( array( 60, 60, 10 ), 'success: Mentor sync complete.' ) );

$many_lines = shadow_run_lines( 250 );
ck( 'a waiting turn is not counted against the 200: a fill that waits 250 times still ends the run, and the command with it',
	array( count( WPCPM_People_Fill::$paused ), WPCPM_Mentors_Sync::is_running(), end( $many_lines ) ),
	array( 250, false, 'success: Mentor sync complete.' ) );

$hung_lines = shadow_run_lines( 0, true );
ck( 'a run still going after its 200 turns: neither "Finished." nor the success line, a warning last, after the report\'s lines',
	array( WPCPM_Mentors_Sync::is_running(), in_array( 'log: [100%] Finished.', $hung_lines, true ), count( preg_grep( '/^success:/', $hung_lines ) ), end( $hung_lines ), count( preg_grep( '/^log: mentors_seen\s/', $hung_lines ) ) ),
	array( true, false, 0, 'warning: The sync is still running. Its next step runs by cron.', 1 ) );
WPCPM_People_Fill::$hang = false;

ck( 'with the setting off, the fill loaded, the lines are still the unchanged command\'s', whole_run_lines( false ), $off_lines );

$GLOBALS['settings']      = array();
$GLOBALS['options']       = array();
$GLOBALS['cron']          = array();
$GLOBALS['linked_active'] = 0;

echo "\n=== wp wpcredits people_fill ===\n";

if ( true ) {
	function get_current_user_id() { return isset( $GLOBALS['cli_user'] ) ? (int) $GLOBALS['cli_user'] : 0; }
}

/** The command with its client stood in, each ask of it kept. */
class Fill_CLI extends WPCPM_CLI {
	public static $asked = 0;
	protected function seed_client() { ++self::$asked; return new stdClass(); }
}

/** Run people_fill; its lines, and whether it asked for the client. */
function fill_lines( array $assoc, $answer ) {
	WP_CLI::$lines              = array();
	Fill_CLI::$asked            = 0;
	WPCPM_People_Fill::$ran     = array();
	WPCPM_People_Fill::$answer  = $answer;

	try {
		if ( ! method_exists( 'WPCPM_CLI', 'people_fill' ) ) {
			return array( 'missing' );
		}
		( new Fill_CLI() )->people_fill( array(), $assoc );
	} catch ( ExitSignal $e ) {
		unset( $e );
	}

	return WP_CLI::$lines;
}

$complete = array( 'complete' => true, 'error' => '', 'message' => 'The fill of the site\'s record of students and mentors is complete.', 'lines' => array( 'Rows read from Students: 3', 'Persons: 3' ) );
ck( 'people_fill asks for the client, calls run() with no option, prints run()\'s lines and ends with success',
	array( fill_lines( array(), $complete ), Fill_CLI::$asked, WPCPM_People_Fill::$ran ),
	array( array( 'log: Rows read from Students: 3', 'log: Persons: 3', 'success: The fill of the site\'s record of students and mentors is complete.' ), 1, array( array( 'a client', array() ) ) ) );

$incomplete = array( 'complete' => false, 'error' => 'The fill read Mentors short, so nothing was written and nothing was marked gone. The next fill reads it again.', 'message' => '', 'lines' => array( 'Rows read from Mentors: 1' ) );
ck( 'an incomplete fill: its lines, then an error with the run\'s error',
	fill_lines( array(), $incomplete ),
	array( 'log: Rows read from Mentors: 1', 'error: The fill read Mentors short, so nothing was written and nothing was marked gone. The next fill reads it again.' ) );

ck( 'a refusal: an error with its sentence, nothing else',
	fill_lines( array(), new WP_Error( 'wpcpm_fill_running', 'A fill is running. Wait until it finishes, then run the command again.' ) ),
	array( 'error: A fill is running. Wait until it finishes, then run the command again.' ) );

$GLOBALS['cli_user'] = 0;
$preview             = array( 'complete' => false, 'preview' => true, 'error' => '', 'message' => 'Nothing was removed. Run the command again with --yes to remove it.', 'lines' => array( 'An enrollment would be removed.' ) );
ck( '--remove without --yes: no client, run() asked for the key with yes false and the account WP-CLI runs as, its line, then its sentence logged, and no error (fix round 1: exit code 0)',
	array( fill_lines( array( 'remove' => 'recRPREVIEW000001' ), $preview ), Fill_CLI::$asked, WPCPM_People_Fill::$ran ),
	array( array( 'log: An enrollment would be removed.', 'log: Nothing was removed. Run the command again with --yes to remove it.' ), 0, array( array( 'no client', array( 'remove' => 'recRPREVIEW000001', 'yes' => false, 'actor' => 0 ) ) ) ) );
foreach ( array( '', true ) as $empty ) {
	ck( '--remove with ' . var_export( $empty, true ) . ' selects the removal all the same: no client, no fill, run() given an empty key, its refusal the error (fix round 1)',
		array( fill_lines( array( 'remove' => $empty ), new WP_Error( 'wpcpm_fill_no_key', 'Give the key of the record to remove: --remove=<key>.' ) ), Fill_CLI::$asked, WPCPM_People_Fill::$ran ),
		array( array( 'error: Give the key of the record to remove: --remove=<key>.' ), 0, array( array( 'no client', array( 'remove' => '', 'yes' => false, 'actor' => 0 ) ) ) ) );
}
$GLOBALS['cli_user'] = 12;
$removed             = array( 'complete' => true, 'error' => '', 'message' => 'Removed.', 'lines' => array( 'The enrollment with the key recRPREVIEW000001 was removed.' ) );
ck( '--remove with --yes passes yes and the account WP-CLI runs as',
	array( fill_lines( array( 'remove' => 'recRPREVIEW000001', 'yes' => true ), $removed ), WPCPM_People_Fill::$ran ),
	array( array( 'log: The enrollment with the key recRPREVIEW000001 was removed.', 'success: Removed.' ), array( array( 'no client', array( 'remove' => 'recRPREVIEW000001', 'yes' => true, 'actor' => 12 ) ) ) ) );
unset( $GLOBALS['cli_user'] );

/** The command with the plugin's own client: Airtable not connected is its error, and each ask of it kept. */
class Fill_Client_CLI extends WPCPM_CLI {
	protected function seed_client() { ++Fill_CLI::$asked; return parent::seed_client(); }
}

// Once the site keeps the record the command says the site's sentence before it builds a client, connected or not, for
// a fill and for a removal alike, and runs nothing. No seventh step is stamped here, so the sentence says the switch.
$GLOBALS['settings'] = array( 'people_on_site' => true );
$site_fill_said      = array();
foreach ( array( 'connected' => true, 'not connected' => false ) as $site_label => $site_connected ) {
	WPCPM_Settings::$connected = $site_connected;
	foreach ( array( 'a fill' => array(), 'a removal' => array( 'remove' => 'recRPREVIEW000001', 'yes' => true ) ) as $site_kind => $site_assoc ) {
		WP_CLI::$lines          = array();
		Fill_CLI::$asked        = 0;
		WPCPM_People_Fill::$ran = array();
		try {
			( new Fill_Client_CLI() )->people_fill( array(), $site_assoc );
		} catch ( ExitSignal $e ) {
			unset( $e );
		}
		$site_fill_said[ "{$site_label}, {$site_kind}" ] = array( WP_CLI::$lines, Fill_CLI::$asked, WPCPM_People_Fill::$ran );
	}
}
WPCPM_Settings::$connected = true;
$GLOBALS['settings']       = array();
$site_fill_line            = array( array( "error: The site keeps the students' and mentors' record since the switch. Nothing was read." ), 0, array() );
ck( 'in site mode, people_fill and people_fill --remove=<key> --yes, connected or not, exit with the site\'s sentence, ask for no client and run nothing',
	$site_fill_said,
	array( 'connected, a fill' => $site_fill_line, 'connected, a removal' => $site_fill_line, 'not connected, a fill' => $site_fill_line, 'not connected, a removal' => $site_fill_line ) );

$fill_doc = method_exists( 'WPCPM_CLI', 'people_fill' ) ? (string) ( new ReflectionMethod( 'WPCPM_CLI', 'people_fill' ) )->getDocComment() : '';
ck( 'its examples run people_fill and people_fill --remove=<key> --yes, and name no other command',
	array( preg_match_all( '/^\s*\*\s{5}(wp wpcredits .+)$/m', $fill_doc, $examples ) ? $examples[1] : array() ),
	array( array( 'wp wpcredits people_fill', 'wp wpcredits people_fill --remove=<key> --yes' ) ) );
ck( 'its help documents both options and says what it does not do',
	array( false !== strpos( $fill_doc, '[--remove=<key>]' ), false !== strpos( $fill_doc, '[--yes]' ), false !== strpos( $fill_doc, 'sends no email' ), false !== strpos( $fill_doc, 'writes nothing to Airtable' ), false !== stripos( $fill_doc, 'screenshot' ), false !== strpos( $fill_doc, 'an Administrator\'s account' ), false !== strpos( $fill_doc, 'manages the program' ) ),
	array( true, true, true, true, false, true, false ) );

echo "\n=== The help names each command as WP-CLI registers it ===\n";

// WP-CLI registers each public method under its own name, underscores and all, unless a
// `@subcommand` tag gives another (CommandFactory::create_subcommand() reads the tag, then the
// method's name, and replaces nothing). `sync_mentors` is `wp wpcredits sync_mentors`; the hyphen
// form is no command, and an example that says so is copied into an error. So the examples of each
// command, and every sentence naming one, are read here against the names WP-CLI would register.
$main    = (string) file_get_contents( __DIR__ . '/../wpcredits-program-manager.php' );
$reflect = new ReflectionClass( 'WPCPM_CLI' );
$root    = 1 === preg_match( "/WP_CLI::add_command\( '([a-z-]+)', 'WPCPM_CLI' \)/", $main, $found ) ? $found[1] : '';

$registered = array();

foreach ( $reflect->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
	// What WP-CLI's own is_good_method() lets through: public, not static, not a magic method.
	if ( $method->isStatic() || 0 === strpos( $method->getName(), '__' ) ) {
		continue;
	}

	$doc                 = (string) $method->getDocComment();
	$name                = 1 === preg_match( '/^\s*\*\s*@subcommand\s+(\S+)/m', $doc, $tag ) ? $tag[1] : $method->getName();
	$registered[ $name ] = $doc;
}

/** The commands a text runs, as `wp wpcredits <command>` names them. */
function named_commands( $text, $root ) {
	preg_match_all( '/\bwp\s+' . preg_quote( $root, '/' ) . '\s+([A-Za-z0-9_-]+)/', (string) $text, $named );

	return $named[1];
}

ck( 'the plugin registers the class as the command the help names', $root, 'wpcredits' );
ck( 'and the commands whose names carry an underscore are registered with it', array(
	isset( $registered['sync_mentors'] ),
	isset( $registered['check_mentors'] ),
	isset( $registered['seed_tracks'] ),
	isset( $registered['sync-mentors'] ),
), array( true, true, true, false ) );

foreach ( $registered as $name => $doc ) {
	ck( sprintf( '%s: its examples run %s, and it has at least one', $name, $name ), array_values( array_unique( named_commands( $doc, $root ) ) ), array( $name ) );
}

ck( 'the class description names only commands that are registered', array_values( array_diff( named_commands( $reflect->getDocComment(), $root ), array_keys( $registered ) ) ), array() );

// The readme's description and the guides say how to run these from a shell too. The readme's
// changelog is what each release said at the time, so it is left as it was written.
$texts = array( 'readme.txt' => (string) preg_replace( '/^== Changelog ==.*\z/ms', '', (string) file_get_contents( __DIR__ . '/../readme.txt' ) ) );

foreach ( array_merge( (array) glob( __DIR__ . '/../docs/*.md' ), (array) glob( __DIR__ . '/../docs/sections/*.md' ) ) as $guide ) {
	$texts[ 'docs/' . ( 'sections' === basename( dirname( $guide ) ) ? 'sections/' : '' ) . basename( $guide ) ] = (string) file_get_contents( $guide );
}

$unknown = array();

foreach ( $texts as $file => $text ) {
	foreach ( array_unique( array_diff( named_commands( $text, $root ), array_keys( $registered ) ) ) as $word ) {
		$unknown[] = $file . ': ' . $word;
	}
}

ck( 'the readme and the guides name only commands that are registered', $unknown, array() );

echo "\n=== wp wpcredits mentor_engagement ===\n";

// Every warning, notice and deprecation of this section is kept; the last check names any.
$me_warnings = array();

set_error_handler( static function ( $number, $message ) use ( &$me_warnings ) { $me_warnings[] = $message; return true; } );

$me_rows = array(
	array( 'id' => 1, 'name' => 'Ada', 'login' => 'ada', 'email' => 'ada@example.test', 'roles' => array( 'wpcpm_mentor' ), 'active' => true, 'students_now' => 2, 'students_past' => 0, 'last_sign_in' => 1792000000, 'last_visit' => 1792000000, 'schedule_saved' => true, 'weekly_hours' => true, 'meeting_link' => false ),
	array( 'id' => 2, 'name' => 'Bo', 'login' => 'bo', 'email' => 'bo@example.test', 'roles' => array( 'wpcpm_mentor' ), 'active' => true, 'students_now' => 0, 'students_past' => 0, 'last_sign_in' => 0, 'last_visit' => 0, 'schedule_saved' => false, 'weekly_hours' => false, 'meeting_link' => false ),
);
WPCPM_Mentor_Engagement::for_tests( array( 'accounts' => $me_rows, 'notes' => array(), 'calls' => array() ) );
$cli = new WPCPM_CLI();

WP_CLI::$lines = array();
$cli->mentor_engagement( array(), array( 'summary' => true, 'format' => 'json', 'now' => 1792100000 ) );
$json = json_decode( substr( WP_CLI::$lines[0], strlen( 'line: ' ) ), true );
ck( '--summary --format=json prints the summary as one object', array( count( WP_CLI::$lines ), $json['active'], $json['never'], $json['with_students_hours'] ), array( 1, 2, 1, 1 ) );

WP_CLI::$lines = array();
$cli->mentor_engagement( array(), array( 'view' => 'never', 'format' => 'csv', 'now' => 1792100000 ) );
ck( 'a view prints its rows with the export fields, and no email anywhere', array( false !== strpos( WP_CLI::$lines[0], '"Bo"' ), false === strpos( WP_CLI::$lines[0], '"Ada"' ), false === strpos( WP_CLI::$lines[0], '@example.test' ), 0 === strpos( WP_CLI::$lines[0], 'items: csv ' ) ), array( true, true, true, true ) );

foreach ( array( array( 'format' => 'xml' ), array( 'view' => 'nope' ) ) as $bad ) {
	WP_CLI::$lines = array();
	$threw = '';
	try {
		$cli->mentor_engagement( array(), $bad );
	} catch ( ExitSignal $e ) {
		$threw = $e->getMessage();
	}
	ck( 'refused: ' . json_encode( $bad ), '' !== $threw, true );
}

// Review finding H1: --now is a Unix time, a positive whole number, or the command refuses.
foreach ( array( 'abc', '-5', '0', '1.5', '1e9', '', ' 1792100000', true, 1.5, 0, -5 ) as $bad_now ) {
	WP_CLI::$lines = array();
	$threw         = '';
	try {
		$cli->mentor_engagement( array(), array( 'summary' => true, 'format' => 'json', 'now' => $bad_now ) );
	} catch ( ExitSignal $e ) {
		$threw = $e->getMessage();
	}
	ck( 'refused with the way to say it, and nothing printed: --now=' . var_export( $bad_now, true ), array( $threw, WP_CLI::$lines ), array( 'Use --now=<Unix time>.', array( 'error: Use --now=<Unix time>.' ) ) );
}

foreach ( array( '1792100000', 1792100000 ) as $good_now ) {
	WP_CLI::$lines = array();
	$cli->mentor_engagement( array(), array( 'summary' => true, 'format' => 'json', 'now' => $good_now ) );
	ck( 'a whole number is taken, as a string or an int: --now=' . var_export( $good_now, true ), array( count( WP_CLI::$lines ), 0 === strpos( WP_CLI::$lines[0], 'line: {' ) ), array( 1, true ) );
}

// Review finding H2: --view means nothing to --summary, and the command says so on STDERR.
WP_CLI::$lines = array();
$cli->mentor_engagement( array(), array( 'summary' => true, 'view' => 'never', 'format' => 'json', 'now' => 1792100000 ) );
ck(
	'--summary with --view warns that --view is ignored, and the JSON stays one line',
	array(
		array_values( array_filter( WP_CLI::$lines, static function ( $l ) { return 0 === strpos( $l, 'warning: ' ); } ) ),
		count( array_filter( WP_CLI::$lines, static function ( $l ) { return 0 === strpos( $l, 'line: ' ); } ) ),
		count( WP_CLI::$lines ),
	),
	array( array( 'warning: --view is ignored with --summary.' ), 1, 2 )
);

WP_CLI::$lines = array();
$cli->mentor_engagement( array(), array( 'summary' => true, 'format' => 'json', 'now' => 1792100000 ) );
ck( '--summary alone warns of nothing', count( WP_CLI::$lines ), 1 );

WP_CLI::$lines = array();
$cli->mentor_engagement( array(), array( 'view' => 'never', 'format' => 'csv', 'now' => 1792100000 ) );
ck( '--view alone warns of nothing', array_filter( WP_CLI::$lines, static function ( $l ) { return 0 === strpos( $l, 'warning: ' ); } ), array() );

WPCPM_Mentor_Engagement::for_tests( null );

restore_error_handler();

ck( 'and the section raised no PHP warning, notice or deprecation', $me_warnings, array() );

echo "\n=== wp wpcredits mentor_airtable_row ===\n";

/** Run the command; what it printed, the exit read from the last line. */
function cli_lines( $method, $args, $assoc = array() ) {
	WP_CLI::$lines = array();

	try {
		( new WPCPM_CLI() )->$method( $args, $assoc );
	} catch ( ExitSignal $e ) {
		// WP_CLI::error() has printed its line, and the process would have ended there.
		unset( $e );
	}

	return WP_CLI::$lines;
}

$row_warnings = array();

set_error_handler( static function ( $number, $message ) use ( &$row_warnings ) { $row_warnings[] = $message; return true; } );

WPCPM_Mentor_Airtable_Row::$preview = array(
	'cells'    => array(
		'Full Name'                => 'Ada Example',
		'Languages'                => array( 'recLANGENGLISH001', 'recLANGPOLISH0001' ),
		'Available hours per week' => 2.5,
	),
	'left_out' => array( 'Languages' => array( 'why' => 'unmatched', 'values' => array( 'Wu Chinese (Shanghainese)' ) ) ),
);
ck( 'mentor_airtable_row prints each cell an application would write, lists values with commas, says what would be left out, and writes nothing',
	cli_lines( 'mentor_airtable_row', array( 'MAPP-2026-0503' ) ),
	array( 'log: Full Name: Ada Example', 'log: Languages: recLANGENGLISH001, recLANGPOLISH0001', 'log: Available hours per week: 2.5', 'log: Languages: not in the base: Wu Chinese (Shanghainese).', 'success: Nothing was written to Airtable.' ) );
ck( 'and asked the row class about that application alone', WPCPM_Mentor_Airtable_Row::$asked, array( array( 'preview', 503 ) ) );
WPCPM_Mentor_Airtable_Row::$preview = array(
	'cells'    => array( 'Full Name' => 'Ada Example', 'WordPress profile' => 'https://profiles.wordpress.org/ada-example/', 'Email' => 'ada@example.test', 'Status' => 'Active' ),
	'left_out' => array( '*' => array( 'why' => 'unread', 'values' => array( 'Operation timed out after 20000 milliseconds.' ) ) ),
);
WPCPM_Mentor_Airtable_Row::$reasons = array();
ck( 'columns that could not be read are said with the reason, which nothing else in the preview says: the command asks the row class for the reasons',
	array( cli_lines( 'mentor_airtable_row', array( 'MAPP-2026-0503' ) ), WPCPM_Mentor_Airtable_Row::$reasons ),
	array(
		array( 'log: Full Name: Ada Example', 'log: WordPress profile: https://profiles.wordpress.org/ada-example/', 'log: Email: ada@example.test', 'log: Status: Active', 'log: The base\'s columns could not be read: Operation timed out after 20000 milliseconds.', 'success: Nothing was written to Airtable.' ),
		array( true ),
	) );
WPCPM_Mentor_Airtable_Row::$preview = array(
	'cells'    => array( 'Teacher from a participating institution?' => false, 'Sponsored' => true ),
	'left_out' => array(),
);
ck( 'a yes or no cell prints as Yes or No, and nothing left out adds no line',
	cli_lines( 'mentor_airtable_row', array( 'MAPP-2026-0503' ) ),
	array( 'log: Teacher from a participating institution?: No', 'log: Sponsored: Yes', 'success: Nothing was written to Airtable.' ) );
ck( 'and refuses a reference no application carries', cli_lines( 'mentor_airtable_row', array( 'MAPP-2026-9999' ) ), array( 'error: No mentor application has the reference MAPP-2026-9999.' ) );
ck( 'and asks for a reference when it is given none', cli_lines( 'mentor_airtable_row', array() ), array( 'error: Give the application\'s reference, such as MAPP-2026-0503, or use --check.' ) );

/** What the check row answers when it wrote, read back and deleted a row with nothing wrong. */
function check_result( array $over = array() ) {
	$columns = array( 'Full Name', 'WordPress profile', 'Email', 'Status', 'Country' );

	return array_merge(
		array(
			'written'      => $columns,
			'record'       => 'recNEWMENTOR00001',
			'kept'         => $columns,
			'missing'      => array(),
			'stops'        => array(),
			'notes'        => array(),
			'found_before' => array(),
			'cleaned'      => array(),
			'deleted'      => true,
			'error'        => '',
			'read_error'   => '',
			'delete_error' => '',
			'transport'    => false,
		),
		$over
	);
}

/** The line the check logs before it asks the row class anything, naming the address to look for if the run is killed. */
$check_announced = 'log: Writing the check row for owner+check@example.test. If this stops before it ends, look for that address in the Mentors table and delete the row by hand.';

/**
 * The check as the command is asked it, with the next answer the row class gives: the lines it
 * printed after the one that announces the address, which the checks of the announcement pin.
 */
function check_lines( array $result, array $assoc = array( 'check' => true, 'email' => 'owner+check@example.test' ) ) {
	global $check_announced;

	WPCPM_Mentor_Airtable_Row::$checks = array( $result );
	$lines                             = cli_lines( 'mentor_airtable_row', array(), $assoc );

	return isset( $lines[0] ) && $check_announced === $lines[0] ? array_slice( $lines, 1 ) : $lines;
}

WPCPM_Mentor_Airtable_Row::$asked = array();
ck( 'the check prints what was written and kept, a note as a note, and says the row is gone and nothing on the site changed',
	check_lines( check_result( array( 'notes' => array( 'Contribution Area - Expertise: not in the base: Hosting.' ) ) ) ),
	array( 'log: Written: Full Name, WordPress profile, Email, Status, Country', 'log: Kept by the base: Full Name, WordPress profile, Email, Status, Country', 'log: Only left out: Contribution Area - Expertise: not in the base: Hosting.', 'success: The check row recNEWMENTOR00001 was written, read back and deleted. Nothing on this site changed.' ) );
ck( 'it asks the row class for the address given, and previews nothing', WPCPM_Mentor_Airtable_Row::$asked, array( array( 'check', 'owner+check@example.test' ) ) );
ck( 'it logs the address to look for before the row class is asked anything, so a process killed in the middle leaves the line in the output',
	WPCPM_Mentor_Airtable_Row::$lines_when_asked,
	array( $check_announced ) );
WPCPM_Mentor_Airtable_Row::$checks = array( check_result() );
ck( 'and that line is the first of the check\'s output, whatever follows', array_slice( cli_lines( 'mentor_airtable_row', array(), array( 'check' => true, 'email' => 'owner+check@example.test' ) ), 0, 2 ), array( $check_announced, 'log: Written: Full Name, WordPress profile, Email, Status, Country' ) );
ck( 'a stop is a warning, and the check ends in an error that holds the sitting',
	check_lines( check_result( array( 'kept' => array( 'Full Name', 'WordPress profile', 'Email', 'Status' ), 'missing' => array( 'Country' ), 'stops' => array( 'Country: sent, and not read back.' ) ) ) ),
	array( 'log: Written: Full Name, WordPress profile, Email, Status, Country', 'log: Kept by the base: Full Name, WordPress profile, Email, Status', 'warning: Country: sent, and not read back.', 'error: The check row recNEWMENTOR00001 was written, read back and deleted, but the live base would not take the whole row. Put that right before switching Make mentors from applications on.' ) );
ck( 'a row already holding the check address is named, and nothing was written',
	check_lines( check_result( array( 'written' => array(), 'record' => '', 'kept' => array(), 'deleted' => false, 'found_before' => array( 'recLEFTOVER000001' ), 'error' => 'Rows with the check address are already in the Mentors table: recLEFTOVER000001. Delete them by hand, then check again.' ) ) ),
	array( 'error: Rows with the check address are already in the Mentors table: recLEFTOVER000001. Delete them by hand, then check again.' ) );
ck( 'a refused create is printed in the base\'s words with what the search after it found',
	check_lines( check_result( array( 'record' => '', 'kept' => array(), 'deleted' => false, 'error' => 'Airtable refused the write. The search after it found nothing, so nothing was stored and nothing was deleted.' ) ) ),
	array( 'error: Airtable refused the check row: Airtable refused the write. The search after it found nothing, so nothing was stored and nothing was deleted.' ) );
ck( 'a create whose row the search after it found and deleted says so in the same line',
	check_lines( check_result( array( 'record' => '', 'kept' => array(), 'deleted' => false, 'cleaned' => array( 'recLOSTCHECK00001' ), 'error' => 'Operation timed out after 20000 milliseconds. The search after it found recLOSTCHECK00001 and deleted it.', 'transport' => true ) ) ),
	array( 'error: The check row\'s create failed: Operation timed out after 20000 milliseconds. The search after it found recLOSTCHECK00001 and deleted it.' ) );
ck( 'a search after the create that failed too names the address to look for by hand',
	check_lines( check_result( array( 'record' => '', 'kept' => array(), 'deleted' => false, 'error' => 'Operation timed out after 20000 milliseconds. Could not search the Mentors table after the create failed, so a row may have been stored: look for owner+check@example.test in the Mentors table and delete it by hand.', 'transport' => true ) ) ),
	array( 'error: The check row\'s create failed: Operation timed out after 20000 milliseconds. Could not search the Mentors table after the create failed, so a row may have been stored: look for owner+check@example.test in the Mentors table and delete it by hand.' ) );
ck( 'and a row the search found that could not be deleted names the row to delete by hand',
	check_lines( check_result( array( 'record' => '', 'kept' => array(), 'deleted' => false, 'error' => 'Operation timed out after 20000 milliseconds. The row recLOSTCHECK00001 could not be deleted: delete it by hand in the Mentors table.', 'transport' => true ) ) ),
	array( 'error: The check row\'s create failed: Operation timed out after 20000 milliseconds. The row recLOSTCHECK00001 could not be deleted: delete it by hand in the Mentors table.' ) );
ck( 'and a transport error whose search found no row says Airtable may still store it, after the neutral prefix, never as a refusal',
	check_lines( check_result( array( 'record' => '', 'kept' => array(), 'deleted' => false, 'error' => 'Operation timed out after 20000 milliseconds. The search found no row yet, but Airtable may still store it: look for owner+check@example.test in the Mentors table in a minute and delete it by hand.', 'transport' => true ) ) ),
	array( 'error: The check row\'s create failed: Operation timed out after 20000 milliseconds. The search found no row yet, but Airtable may still store it: look for owner+check@example.test in the Mentors table in a minute and delete it by hand.' ) );
ck( 'a check stopped before anything was sent prints the reason as it is',
	check_lines( check_result( array( 'written' => array(), 'record' => '', 'kept' => array(), 'deleted' => false, 'error' => 'The activation\'s status, Active, is not a choice of the Status column.' ) ) ),
	array( 'error: The activation\'s status, Active, is not a choice of the Status column.' ) );
ck( 'a refused delete names the row to delete by hand',
	check_lines( check_result( array( 'deleted' => false, 'delete_error' => 'Airtable refused the delete.' ) ) ),
	array( 'log: Written: Full Name, WordPress profile, Email, Status, Country', 'log: Kept by the base: Full Name, WordPress profile, Email, Status, Country', 'error: The check row recNEWMENTOR00001 was written but could not be deleted: Airtable refused the delete. Delete it in Airtable by hand.' ) );
ck( 'a refused delete that has no full stop is closed with one, and comes after the warnings',
	check_lines( check_result( array( 'deleted' => false, 'delete_error' => 'Operation timed out', 'stops' => array( 'Country: sent, and not read back.' ), 'missing' => array( 'Country' ), 'kept' => array( 'Full Name' ) ) ) ),
	array( 'log: Written: Full Name, WordPress profile, Email, Status, Country', 'log: Kept by the base: Full Name', 'warning: Country: sent, and not read back.', 'error: The check row recNEWMENTOR00001 was written but could not be deleted: Operation timed out. Delete it in Airtable by hand.' ) );
ck( 'a read-back that failed says the check proved nothing about the columns, and prints no list of what the base kept',
	check_lines( check_result( array( 'kept' => array(), 'read_error' => 'Airtable is out of reach.' ) ) ),
	array( 'log: Written: Full Name, WordPress profile, Email, Status, Country', 'error: The check row recNEWMENTOR00001 was written and deleted, but it could not be read back: Airtable is out of reach. Run the check again.' ) );
WPCPM_Mentor_Airtable_Row::$asked = array();
ck( 'and without an address it asks for one, and logs no address', cli_lines( 'mentor_airtable_row', array(), array( 'check' => true ) ), array( 'error: Give the test mailbox\'s address as --email=<address>.' ) );
ck( 'and asks the row class nothing', WPCPM_Mentor_Airtable_Row::$asked, array() );

WPCPM_Settings::$connected = false;
WPCPM_Mentor_Airtable_Row::$asked = array();
ck( 'with no Airtable connection configured the preview refuses as the dry run does, and asks nothing',
	array( cli_lines( 'mentor_airtable_row', array( 'MAPP-2026-0503' ) ), WPCPM_Mentor_Airtable_Row::$asked ),
	array( array( 'error: Airtable is not configured.' ), array() ) );
WPCPM_Mentor_Airtable_Row::$checks = array( check_result() );
ck( 'and so does the check, before it logs an address',
	array( cli_lines( 'mentor_airtable_row', array(), array( 'check' => true, 'email' => 'owner+check@example.test' ) ), WPCPM_Mentor_Airtable_Row::$asked ),
	array( array( 'error: Airtable is not configured.' ), array() ) );
WPCPM_Settings::$connected = true;
ck( 'an address given as a bare flag is no address', cli_lines( 'mentor_airtable_row', array(), array( 'check' => true, 'email' => true ) ), array( 'error: Give the test mailbox\'s address as --email=<address>.' ) );

ck( 'the preview and the check each ask while the command holds the old base open, and it is closed again after',
	array( count( WPCPM_Mentor_Airtable_Row::$open ) > 0, array_values( array_unique( WPCPM_Mentor_Airtable_Row::$open ) ), WPCPM_Airtable::$by_hand === count( WPCPM_Mentor_Airtable_Row::$open ), WPCPM_Airtable::$open ),
	array( true, array( true ), true, false ) );

restore_error_handler();

ck( 'and the section raised no PHP warning, notice or deprecation', $row_warnings, array() );

echo "\n=== wp wpcredits mcp_log ===\n";

$GLOBALS['users'] = array(
	3 => new WP_User( 3, 'admin-one', 'First Administrator' ),
	7 => new WP_User( 7, 'admin-two', 'Second Administrator' ),
);

/** A log row as `WPCPM_Institution_Audit::mcp_entries()` shapes it, the call's facts under `data`. */
function mcp_row( $id, $time, $actor, array $data ) {
	return array(
		'id'          => $id,
		'kind'        => 'mcp_call',
		'institution' => '',
		'sponsor'     => '',
		'subject'     => '',
		'actor'       => $actor,
		'ground'      => 'manager',
		'evidence'    => 'index',
		'message'     => '',
		'data'        => $data,
		'time'        => $time,
	);
}

// Newest first, as the log lists them: an answer, an hour ceiling's refusal, a password the door turned away
// (no ability), and a call of an account that has since been deleted.
WPCPM_Institution_Audit::$entries = array(
	mcp_row( 504, 1792272800, 3, array( 'ability' => 'wpcpm/program-counts', 'outcome' => 'answered', 'reason' => '', 'input' => array(), 'rows' => 0, 'records' => array(), 'ms' => 1234, 'password' => 'Claude - laptop', 'password_id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee' ) ),
	mcp_row( 503, 1792186400, 7, array( 'ability' => 'wpcpm/institution-summary', 'outcome' => 'refused', 'reason' => 'hour_limit', 'input' => array( 'institution' => 'Example' ), 'rows' => 0, 'records' => array(), 'ms' => 2, 'password' => 'claude', 'password_id' => 'bbbbbbbb-bbbb-cccc-dddd-eeeeeeeeeeee' ) ),
	mcp_row( 502, 1792100500, 3, array( 'ability' => '', 'outcome' => 'refused', 'reason' => 'wrong_password', 'input' => array(), 'rows' => 0, 'records' => array(), 'ms' => 0, 'password' => '', 'password_id' => '' ) ),
	mcp_row( 501, 1792100000, 99, array( 'ability' => 'wpcpm/institution-summary', 'outcome' => 'answered', 'reason' => '', 'input' => array( 'institution' => 'Example' ), 'rows' => 2, 'records' => array( 'recINST0000000001', 'recINST0000000002' ), 'ms' => 87, 'password' => 'Claude - desk', 'password_id' => 'cccccccc-bbbb-cccc-dddd-eeeeeeeeeeee' ) ),
);

$mcp_fields = array( 'when', 'account', 'password', 'ability', 'outcome', 'reason', 'rows', 'ms' );
$mcp_items  = array(
	array( 'when' => 'October 17, 2026 9:33 pm', 'account' => 'admin-one', 'password' => 'Claude - laptop', 'ability' => 'wpcpm/program-counts', 'outcome' => 'answered', 'reason' => '', 'rows' => 0, 'ms' => 1234 ),
	array( 'when' => 'October 16, 2026 9:33 pm', 'account' => 'admin-two', 'password' => 'claude', 'ability' => 'wpcpm/institution-summary', 'outcome' => 'refused', 'reason' => 'hour_limit', 'rows' => 0, 'ms' => 2 ),
	array( 'when' => 'October 15, 2026 9:41 pm', 'account' => 'admin-one', 'password' => '', 'ability' => '', 'outcome' => 'refused', 'reason' => 'wrong_password', 'rows' => 0, 'ms' => 0 ),
	array( 'when' => 'October 15, 2026 9:33 pm', 'account' => 'A removed account', 'password' => 'Claude - desk', 'ability' => 'wpcpm/institution-summary', 'outcome' => 'answered', 'reason' => '', 'rows' => 2, 'ms' => 87 ),
);

// JSON and CSV show what was asked and what went out: `input` (the row's input, JSON-encoded) and
// `records` (its record IDs, joined with ", ") beside `reason`. The table keeps its eight columns.
$mcp_detail_fields = array( 'when', 'account', 'password', 'ability', 'outcome', 'reason', 'input', 'records', 'rows', 'ms' );
$mcp_detail_asked  = array( '[]', '{"institution":"Example"}', '[]', '{"institution":"Example"}' );
$mcp_detail_sent   = array( '', '', '', 'recINST0000000001, recINST0000000002' );
$mcp_detail_items  = array();
foreach ( $mcp_items as $at => $item ) {
	$mcp_detail_items[] = array_merge( array_slice( $item, 0, 6 ), array( 'input' => $mcp_detail_asked[ $at ], 'records' => $mcp_detail_sent[ $at ] ), array_slice( $item, 6 ) );
}

/** The command's lines for the options given, and the limits it asked the log for. */
function mcp_log_run( array $assoc = array() ) {
	WP_CLI::$lines                 = array();
	WPCPM_Institution_Audit::$asked = array();

	try {
		( new WPCPM_CLI() )->mcp_log( array(), $assoc );
	} catch ( ExitSignal $e ) {
		unset( $e );
	}

	return array( WP_CLI::$lines, WPCPM_Institution_Audit::$asked );
}

$mcp_warnings = array();

set_error_handler( static function ( $number, $message ) use ( &$mcp_warnings ) { $mcp_warnings[] = $message; return true; } );

ck( 'mcp_log prints the calls newest first as a table of when, account, password, ability, outcome, reason, rows and ms, the time in the site\'s format, the account by its login ("A removed account" for one that is gone), a door refusal with no ability and no password, and asks the log for 100',
	mcp_log_run(),
	array( array( 'items: table ' . json_encode( array( 'fields' => $mcp_fields, 'items' => $mcp_items ) ) ), array( 100 ) ) );
ck( '--format=json and --format=csv are passed to WP-CLI\'s formatter with two more columns after reason: input, the row\'s input JSON-encoded, and records, its record IDs joined with a comma and a space',
	array( mcp_log_run( array( 'format' => 'json' ) )[0], mcp_log_run( array( 'format' => 'csv' ) )[0] ),
	array( array( 'items: json ' . json_encode( array( 'fields' => $mcp_detail_fields, 'items' => $mcp_detail_items ) ) ), array( 'items: csv ' . json_encode( array( 'fields' => $mcp_detail_fields, 'items' => $mcp_detail_items ) ) ) ) );
ck( 'and --format=table is given the eight columns it always had, nothing of the two',
	mcp_log_run( array( 'format' => 'table' ) )[0],
	array( 'items: table ' . json_encode( array( 'fields' => $mcp_fields, 'items' => $mcp_items ) ) ) );

$count_of = static function ( array $assoc ) {
	$run = mcp_log_run( $assoc );

	return array( $run[1], 0 === strpos( (string) end( $run[0] ), 'error: ' ) ? 'error' : count( json_decode( substr( $run[0][0], strlen( 'items: table ' ) ), true )['items'] ) );
};

ck( '--limit is what the log is asked for, and the rows printed are as many as the log gives', array( $count_of( array( 'limit' => '2' ) ), $count_of( array( 'limit' => 3 ) ) ), array( array( array( 2 ), 2 ), array( array( 3 ), 3 ) ) );
ck( '--limit is held to 1 to 1000: 0 and a negative number are 1, 1000 stays and 5000 is 1000',
	array( mcp_log_run( array( 'limit' => '0' ) )[1], mcp_log_run( array( 'limit' => '-7' ) )[1], mcp_log_run( array( 'limit' => '1000' ) )[1], mcp_log_run( array( 'limit' => '5000' ) )[1], mcp_log_run( array( 'limit' => '1' ) )[1] ),
	array( array( 1 ), array( 1 ), array( 1000 ), array( 1000 ), array( 1 ) ) );
ck( 'a --limit that is not a whole number is refused before the log is asked',
	array( mcp_log_run( array( 'limit' => 'many' ) ), mcp_log_run( array( 'limit' => '2.5' ) )[1], mcp_log_run( array( 'limit' => true ) )[1] ),
	array( array( array( 'error: Use --limit=<a whole number from 1 to 1000>.' ), array() ), array(), array() ) );
ck( 'a --format that is not table, json or csv is refused before the log is asked',
	mcp_log_run( array( 'format' => 'xml' ) ),
	array( array( 'error: Use --format=table, json or csv.' ), array() ) );

WPCPM_Institution_Audit::$entries = array();
ck( 'with nothing logged it prints no rows, with the same columns', array( mcp_log_run()[0], mcp_log_run( array( 'format' => 'json' ) )[0] ), array( array( 'items: table ' . json_encode( array( 'fields' => $mcp_fields, 'items' => array() ) ) ), array( 'items: json ' . json_encode( array( 'fields' => $mcp_detail_fields, 'items' => array() ) ) ) ) );

// What was asked is JSON as it reads, not as it is escaped for a browser: a name keeps its letters and a
// slash its look; a cleaned input of several keys, and a list of records of any length.
WPCPM_Institution_Audit::$entries = array(
	mcp_row( 710, 1792272800, 3, array( 'ability' => 'wpcpm/institution-summary', 'outcome' => 'answered', 'reason' => '', 'input' => array( 'institution' => "Krak\u{f3}w / Uni", 'cohort' => '2026-H2' ), 'rows' => 3, 'records' => array( 'recINST0000000001', 'recINST0000000002', 'recINST0000000003' ), 'ms' => 5, 'password' => 'Claude - laptop', 'password_id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee' ) ),
);
$detail = mcp_log_run( array( 'format' => 'json' ) )[0];
$detail = json_decode( substr( $detail[0], strlen( 'items: json ' ) ), true );
ck( 'the input keeps its letters and slashes, and several keys stay one JSON object; the records are joined, all of them',
	array( $detail['items'][0]['input'], $detail['items'][0]['records'] ),
	array( '{"institution":"Krak' . "\u{f3}" . 'w / Uni","cohort":"2026-H2"}', 'recINST0000000001, recINST0000000002, recINST0000000003' ) );

// A row that lacks a fact (a row from a later version of the plugin, or an older one) prints blanks and zeros
// rather than a notice.
WPCPM_Institution_Audit::$entries = array( mcp_row( 700, 1792272800, 3, array() ) );
ck( 'a row without its facts prints empty cells and zeros', mcp_log_run()[0], array( 'items: table ' . json_encode( array( 'fields' => $mcp_fields, 'items' => array( array( 'when' => 'October 17, 2026 9:33 pm', 'account' => 'admin-one', 'password' => '', 'ability' => '', 'outcome' => '', 'reason' => '', 'rows' => 0, 'ms' => 0 ) ) ) ) ) );
ck( 'and in JSON and CSV too: an empty input and no records, not a notice', mcp_log_run( array( 'format' => 'csv' ) )[0], array( 'items: csv ' . json_encode( array( 'fields' => $mcp_detail_fields, 'items' => array( array( 'when' => 'October 17, 2026 9:33 pm', 'account' => 'admin-one', 'password' => '', 'ability' => '', 'outcome' => '', 'reason' => '', 'input' => '', 'records' => '', 'rows' => 0, 'ms' => 0 ) ) ) ) ) );
// A row from a version that kept its input or its records as something else prints what it can.
WPCPM_Institution_Audit::$entries = array( mcp_row( 701, 1792272800, 3, array( 'input' => 'text', 'records' => 'recINST0000000001' ) ) );
$odd = json_decode( substr( mcp_log_run( array( 'format' => 'json' ) )[0][0], strlen( 'items: json ' ) ), true )['items'][0];
ck( 'an input that is not a list is encoded as it is, and records that are not a list are none', array( $odd['input'], $odd['records'] ), array( '"text"', '' ) );

// The command's help, which `wp help wpcredits mcp_log` prints: every call is a row, answered, refused or
// failed, since a build that throws is logged as failed.
$cli_source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cli.php' );
$mcp_help   = substr( $cli_source, (int) strpos( $cli_source, 'List the latest calls Claude access has logged' ) );
$mcp_help   = substr( $mcp_help, 0, (int) strpos( $mcp_help, 'public function mcp_log' ) );

ck( 'mcp_log\'s help says every call is a row, answered, refused or failed',
	array( false !== strpos( $mcp_help, 'answered, refused or failed' ), false !== strpos( $mcp_help, 'answered or refused' ) ),
	array( true, false ) );

restore_error_handler();

ck( 'and the section raised no PHP warning, notice or deprecation', $mcp_warnings, array() );

echo "\n=== wp wpcredits mentor (what a mentor's page will list) ===\n";

// Two mentors, one with two students (one with no end date and no tutor) and one with none, and a third
// account that is no mentor's. The accounts are found by login, by address and by WordPress.org profile
// address, as the command always found them.
$mentor_columns = array( 'name', 'status', 'start', 'end', 'tutor', 'institution', 'wporg', 'slack', 'team' );
$one            = new WP_User( 61, 'mentor-one-example', 'Mentor Display One' );
$one->user_email = 'Mentor-One@example.test';
$two            = new WP_User( 62, 'mentor-two-example', 'Mentor Display Two' );
$two->user_email = 'mentor-two@example.test';
$GLOBALS['accounts'] = array( 61 => $one, 62 => $two );
$GLOBALS['mentees']  = array(
	61 => array(
		array( 'record_id' => 'recSTUD0000000001', 'name' => 'Pupil Name Alpha', 'status' => 'In Sensei', 'start' => '2026-02-01', 'end' => '2026-08-01', 'tutor' => 'Tutor Name Beta', 'institution' => 'University of Example', 'username' => 'pupil-alpha-example', 'slack' => 'pupil-alpha-slack', 'team' => 'Polyglots' ),
		array( 'record_id' => 'recSTUD0000000002', 'name' => 'Pupil Name Beta', 'status' => 'Pending graduation' ),
	),
);

$printed = array(
	array( 'name' => 'Pupil Name Alpha', 'status' => 'In Sensei', 'start' => '2026-02-01', 'end' => '2026-08-01', 'tutor' => 'Tutor Name Beta', 'institution' => 'University of Example', 'wporg' => 'pupil-alpha-example', 'slack' => 'pupil-alpha-slack', 'team' => 'Polyglots' ),
	array( 'name' => 'Pupil Name Beta', 'status' => 'Pending graduation', 'start' => '', 'end' => '', 'tutor' => '', 'institution' => '', 'wporg' => '', 'slack' => '', 'team' => '' ),
);
$expected = array(
	'log: Mentor Display One (mentor-one-example) - 2 student(s)',
	'items: table ' . json_encode( array( 'fields' => $mentor_columns, 'items' => $printed ) ),
);

ck( 'a login prints the mentor, how many students, and one table row each with the nine columns', cli_lines( 'mentor', array( 'mentor-one-example' ) ), $expected );
ck( 'an email address finds the same account, in any case', cli_lines( 'mentor', array( 'MENTOR-ONE@example.test' ) ), $expected );
ck( 'a WordPress.org profile address finds the account whose login is the username in it', cli_lines( 'mentor', array( 'https://profiles.wordpress.org/mentor-one-example/' ) ), $expected );
ck( 'and so does an @-handle', cli_lines( 'mentor', array( '@Mentor-One-Example' ) ), $expected );
ck( 'a mentor with no students is printed alone, with no table', cli_lines( 'mentor', array( 'mentor-two-example' ) ), array( 'log: Mentor Display Two (mentor-two-example) - 0 student(s)' ) );
ck( 'an account nobody has is refused with the words the command always used, the way it was asked', cli_lines( 'mentor', array( 'nobody-example' ) ), array( 'error: No account found for "nobody-example".' ) );
ck( 'and so is an address nobody has', cli_lines( 'mentor', array( 'nobody@example.test' ) ), array( 'error: No account found for "nobody@example.test".' ) );
ck( 'and no argument at all', cli_lines( 'mentor', array() ), array( 'error: No account found for "".' ) );

// A name with a letter a username cannot hold is not tried as the username without it (1.123.48).
$three = new WP_User( 63, 'xample-example', 'Mentor Display Three' );
$three->user_email = 'mentor-three@example.test';
$GLOBALS['accounts'][63] = $three;
ck( 'a name with an accented first letter is refused, as it was asked, and does not print the account named without the letter',
	cli_lines( 'mentor', array( "\u{00C9}xample-example" ) ), array( "error: No account found for \"\u{00C9}xample-example\"." ) );
ck( 'nor does a profile address whose username holds one',
	cli_lines( 'mentor', array( "https://profiles.wordpress.org/\u{00C9}xample-example/" ) ), array( "error: No account found for \"https://profiles.wordpress.org/\u{00C9}xample-example/\"." ) );
ck( 'while the account\'s own username, an @handle and a profile address find it, as ever',
	array( cli_lines( 'mentor', array( 'xample-example' ) ), cli_lines( 'mentor', array( '@Xample-Example' ) ), cli_lines( 'mentor', array( 'https://profiles.wordpress.org/xample-example/' ) ) ),
	array_fill( 0, 3, array( 'log: Mentor Display Three (xample-example) - 0 student(s)' ) ) );

$GLOBALS['accounts'] = array();
$GLOBALS['mentees']  = array();

echo "\n=== wp wpcredits setting ===\n";

$GLOBALS['settings']   = array( 'mentor_applications_enabled' => true, 'mentor_lapse_days' => 90, 'student_statuses' => array( 'In Sensei', 'Paused' ), 'api_token' => 'patEXAMPLE0000000000001', 'agreement_notify' => 'ana@program.example,pat@program.example' );
WPCPM_Settings::$patched = array();

ck( 'setting get prints a setting, a boolean as on or off, a list joined, a secret masked',
    array(
        cli_lines( 'setting', array( 'get', 'mentor_applications_enabled' ) ),
        cli_lines( 'setting', array( 'get', 'mentor_lapse_days' ) ),
        cli_lines( 'setting', array( 'get', 'student_statuses' ) ),
        cli_lines( 'setting', array( 'get', 'api_token' ) ),
        cli_lines( 'setting', array( 'get', 'schema_token' ) ),
    ),
    array(
        array( 'line: on' ),
        array( 'line: 90' ),
        array( 'line: In Sensei, Paused' ),
        array( 'line: ' . str_repeat( '•', 12 ) . '0001' ),
        array( 'line: ' ),
    ) );
ck( 'and a secret is never printed as stored', false !== strpos( implode( ' ', cli_lines( 'setting', array( 'get', 'api_token' ) ) ), 'patEXAMPLE' ), false );
ck( 'and refuses a key there is none of with the sentence',
    array( cli_lines( 'setting', array( 'get', 'no_such_setting' ) ), cli_lines( 'setting', array( 'set', 'no_such_setting', '1' ) ), WPCPM_Settings::$patched ),
    array( array( 'error: There is no setting called no_such_setting.' ), array( 'error: There is no setting called no_such_setting.' ), array() ) );

// Everyone: the five lists of Who is emailed, written empty through patch() with the box.
$lines = cli_lines( 'setting', array( 'set', 'agreement_notify', 'everyone' ) );
ck( 'setting set <key> everyone writes the list empty through patch() with the box, and says from what to what',
    array( $lines, WPCPM_Settings::$patched, WPCPM_Settings::get()['agreement_notify'] ),
    array(
        array( 'success: Changed agreement_notify from ana@program.example,pat@program.example to every Administrator account.' ),
        array( array( array( 'agreement_notify' => '', 'agreement_notify_everyone' => true ), false ) ),
        '',
    ) );
ck( 'and everyone for a list already empty writes nothing',
    array( cli_lines( 'setting', array( 'set', 'agreement_notify', 'everyone' ) ), count( WPCPM_Settings::$patched ) ),
    array( array( 'log: agreement_notify is already every Administrator account. Nothing was written.' ), 1 ) );
ck( 'and get names a list that mails every Administrator account rather than printing nothing',
    cli_lines( 'setting', array( 'get', 'agreement_notify' ) ),
    array( 'line: every Administrator account' ) );
ck( 'while everyone for any other key is refused with the sentence that lists the five (the students\' interest list since 1.123.64), and writes nothing',
    array( cli_lines( 'setting', array( 'set', 'mentor_lapse_days', 'everyone' ) ), count( WPCPM_Settings::$patched ) ),
    array( array( 'error: everyone is a value only for the five lists of Who is emailed: agreement_notify, report_notify, sponsor_notify, mentor_notify, student_interest_notify.' ), 1 ) );

// A write.
WPCPM_Settings::$patched = array();
ck( 'setting set writes through patch(), and says from what to what',
    array( cli_lines( 'setting', array( 'set', 'mentor_lapse_days', '120' ) ), WPCPM_Settings::$patched, WPCPM_Settings::get()['mentor_lapse_days'] ),
    array( array( 'success: Changed mentor_lapse_days from 90 to 120.' ), array( array( array( 'mentor_lapse_days' => 120 ), false ) ), 120 ) );
ck( 'a switch is taken as 1, 0, on, off, true or false, and printed on or off; a list as comma-separated',
    array(
        cli_lines( 'setting', array( 'set', 'mentor_applications_enabled', 'off' ) ),
        cli_lines( 'setting', array( 'set', 'mentor_applications_enabled', 'TRUE' ) ),
        cli_lines( 'setting', array( 'set', 'past_statuses', 'Graduate, Withdrawn' ) ),
        WPCPM_Settings::get()['past_statuses'],
    ),
    array(
        array( 'success: Changed mentor_applications_enabled from on to off.' ),
        array( 'success: Changed mentor_applications_enabled from off to on.' ),
        array( 'success: Changed past_statuses from Graduate to Graduate, Withdrawn.' ),
        array( 'Graduate', 'Withdrawn' ),
    ) );
WPCPM_Track_Live::$held_by_other = true;
ck( 'a change the live tracks follow while somebody else holds their lock says that they follow later, and is made',
    array( cli_lines( 'setting', array( 'set', 'past_statuses', 'Graduate' ) ), WPCPM_Settings::get()['past_statuses'] ),
    array( array( 'log: Somebody else was changing the tracks on the live site at that moment, so the tracks follow this change in a minute or two, on their own.', 'success: Changed past_statuses from Graduate, Withdrawn to Graduate.' ), array( 'Graduate' ) ) );
WPCPM_Track_Live::$held_by_other = false;
ck( 'a secret is changed and printed masked on both sides, never as typed',
    cli_lines( 'setting', array( 'set', 'api_token', 'patEXAMPLE0000000000002' ) ),
    array( 'success: Changed api_token from ' . str_repeat( '•', 12 ) . '0001 to ' . str_repeat( '•', 12 ) . '0002.' ) );

// The value stored.
WPCPM_Settings::$patched = array();
ck( 'set to the value stored writes nothing and says so',
    array( cli_lines( 'setting', array( 'set', 'mentor_lapse_days', '120' ) ), cli_lines( 'setting', array( 'set', 'mentor_applications_enabled', '1' ) ), WPCPM_Settings::$patched ),
    array( array( 'log: mentor_lapse_days is already 120. Nothing was written.' ), array( 'log: mentor_applications_enabled is already on. Nothing was written.' ), array() ) );

// Dry run.
ck( 'set --dry-run hands patch() the dry flag and says what would change, writing nothing',
    array( cli_lines( 'setting', array( 'set', 'mentor_lapse_days', '200' ), array( 'dry-run' => true ) ), WPCPM_Settings::$patched, WPCPM_Settings::get()['mentor_lapse_days'] ),
    array( array( 'log: Dry run: mentor_lapse_days would change from 120 to 200. Nothing was written.' ), array( array( array( 'mentor_lapse_days' => 200 ), true ) ), 120 ) );

// A refusal.
WPCPM_Settings::$refuse  = array( 'mentor_course_link' => 'Give a link that starts with https://. The link saved before was kept.' );
WPCPM_Settings::$patched = array();
ck( 'a refused value is not written, and the refusal\'s sentence is the CLI\'s error',
    array( cli_lines( 'setting', array( 'set', 'mentor_course_link', 'http://learn.example.test/' ) ), WPCPM_Settings::get()['mentor_course_link'] ),
    array( array( 'error: mentor_course_link was not changed: Give a link that starts with https://. The link saved before was kept.' ), '' ) );
WPCPM_Settings::$refuse = array();

// A status list a live track holds.
WPCPM_Settings::$hold = array( 'student_statuses' );
ck( 'a status list a live track holds is left, and the CLI says why',
    array( cli_lines( 'setting', array( 'set', 'student_statuses', 'Paused' ) ), WPCPM_Settings::get()['student_statuses'] ),
    array( array( 'error: student_statuses was left as it was: a track on the live site runs on a status this change would take out, or would make past. Take the track off the live site in the Track Builder first.' ), array( 'In Sensei', 'Paused' ) ) );
WPCPM_Settings::$hold = array();

// Round 2 of the whole-branch wave, point 5: `setting set institutions_on_site` asks the guard, empties the changes
// owed and warns at going back, through the same method the settings screen's save calls.
echo "\n=== wp wpcredits setting set institutions_on_site ===\n";

/**
 * Set the switch from the command line, from a stored value, and say what happened.
 *
 * @param string $typed  The value typed.
 * @param bool   $from   The switch as stored before.
 * @param array  $assoc  The flags.
 * @return array The lines, the switch after, what patch() was asked, the guard's asks and the emptyings.
 */
function cli_switch( $typed, $from, array $assoc = array() ) {
	$GLOBALS['settings']        = array( 'institutions_on_site' => $from );
	$GLOBALS['move_asked']      = 0;
	$GLOBALS['debts_forgotten'] = array();
	WPCPM_Settings::$patched    = array();
	$lines                      = cli_lines( 'setting', array( 'set', 'institutions_on_site', $typed ), $assoc );

	return array( $lines, WPCPM_Settings::get()['institutions_on_site'], count( WPCPM_Settings::$patched ), $GLOBALS['move_asked'], $GLOBALS['debts_forgotten'] );
}

$cli_refusals = array(
	'running' => 'The institutions\' record was not moved: the sync is running. Wait until it finishes, then save again.',
	'stale'   => 'The institutions\' record was not moved: the site has not finished reading the Institutions table in the last 15 minutes. Run the sync on Institutions > Sync and storage, then save again.',
	'behind'  => 'The institutions\' record was not moved: the site\'s list is behind on the agreement of Universidad Example. Run the sync on Institutions > Sync and storage, then save again.',
);
$cli_refused = array();
$cli_want    = array();

foreach ( $cli_refusals as $why => $sentence ) {
	$GLOBALS['move_answer'] = new WP_Error( 'wpcpm_move_' . $why, $sentence );
	$cli_refused[ $why ]    = cli_switch( 'on', false );
	$cli_want[ $why ]       = array( array( 'error: ' . $sentence ), false, 0, 1, array() );
}

ck( 'cli_switch_refused: on, refused by each of the three questions, is the guard\'s own sentence as the error, nothing stored and nothing emptied', $cli_refused, $cli_want );

$GLOBALS['move_answer'] = true;
ck( 'cli_switch_on: on with all clean stores it, the changes owed emptied first, before the value is stored',
    cli_switch( 'on', false ),
    array( array( 'success: Changed institutions_on_site from off to on.' ), true, 1, 1, array( false ) ) );

ck( 'cli_switch_off_refused: off is always refused, in its own sentence: nothing stored, nothing emptied, the guard not asked; a dry run says the same',
    array( cli_switch( 'off', true ), cli_switch( 'off', true, array( 'dry-run' => true ) ) ),
    array_fill( 0, 2, array( array( 'error: The institutions\' record stays on the site: this cannot be turned off.' ), true, 0, 0, array() ) ) );

$GLOBALS['move_answer'] = new WP_Error( 'wpcpm_move_running', $cli_refusals['running'] );
$cli_dry_refused        = cli_switch( 'on', false, array( 'dry-run' => true ) );
$GLOBALS['move_answer'] = true;
ck( 'cli_switch_dry: --dry-run asks the guard and says its refusal, or what would change, and stores and empties nothing',
    array( $cli_dry_refused, cli_switch( 'on', false, array( 'dry-run' => true ) ) ),
    array( array( array( 'error: ' . $cli_refusals['running'] ), false, 0, 1, array() ), array( array( 'log: Dry run: institutions_on_site would change from off to on. Nothing was written.' ), false, 0, 1, array() ) ) );

$GLOBALS['move_answer'] = new WP_Error( 'wpcpm_move_running', $cli_refusals['running'] );
ck( 'cli_switch_same: already on, set on asks nothing and empties nothing; get is unchanged',
    array( cli_switch( 'on', true ), cli_lines( 'setting', array( 'get', 'institutions_on_site' ) ) ),
    array( array( array( 'log: institutions_on_site is already on. Nothing was written.' ), true, 0, 0, array() ), array( 'line: on' ) ) );
$GLOBALS['move_answer'] = true;
$GLOBALS['settings'] = array();

// The students' and mentors' record (People R2): `setting set people_on_site` goes through the switch's one way of
// changing it, as the settings screen's save does (`WPCPM_People_Switch::change()`): on is refused with the command's
// sentence and writes nothing; off runs the way back and writes its one history row.
echo "\n=== wp wpcredits setting set people_on_site ===\n";

/**
 * Set the record's setting from the command line, from a stored value, and say what happened.
 *
 * @param string $typed The value typed.
 * @param bool   $from  The setting as stored before.
 * @param array  $assoc The flags.
 * @return array The lines, the setting after, how many patches were made, and the history rows' kinds and data.
 */
function cli_people( $typed, $from, array $assoc = array() ) {
	$GLOBALS['settings']             = array( 'people_on_site' => $from );
	$GLOBALS['cli_user']             = 3;
	WPCPM_Settings::$patched         = array();
	WPCPM_Institution_Audit::$program = array();
	$lines                           = cli_lines( 'setting', array( 'set', 'people_on_site', $typed ), $assoc );
	$rows                            = array_map(
		static function ( $row ) {
			return array( $row['kind'], $row['data'], $row['ground'] );
		},
		WPCPM_Institution_Audit::$program
	);
	unset( $GLOBALS['cli_user'] );

	return array( $lines, WPCPM_Settings::get()['people_on_site'], count( WPCPM_Settings::$patched ), $rows );
}

$people_command = 'Turn the students\' and mentors\' record on with wp wpcredits people_switch: it runs in steps that must be able to resume.';

ck( 'cli_people_on: setting set people_on_site 1 is the command\'s sentence as the error, and writes nothing; so is a dry run of it',
    array( cli_people( '1', false ), cli_people( 'on', false, array( 'dry-run' => true ) ) ),
    array( array( array( 'error: ' . $people_command ), false, 0, array() ), array( array( 'error: ' . $people_command ), false, 0, array() ) ) );
ck( 'cli_people_off: 0 while on runs the way back: the change said, then what it kept and put back, one people_moved row to Airtable on the Administrator\'s ground',
    cli_people( '0', true ),
    array( array( 'success: Changed people_on_site from on to off.', 'log: Accounts kept by this way back: 0.', 'log: Registrations put back to waiting: 0.', 'log: Run the students sync now, so that the schools\' rosters follow Airtable again.' ), false, 1, array( array( 'people_moved', array( 'to' => 'airtable' ), 'manager' ) ) ) );
// The outside review of 28 Dec 2026: the way back is made whatever the connection, and says at once when the sync it
// asks for next cannot start, because the token was taken away once the site kept both records.
WPCPM_Settings::$connected = false;
$no_token                  = cli_people( '0', true );
WPCPM_Settings::$connected = true;
ck( 'cli_people_off with no token saved: the way back is made, and a warning names the token and the Connection tab before the sync is run',
    array( $no_token[0], $no_token[1] ),
    array( array( 'success: Changed people_on_site from on to off.', 'log: Accounts kept by this way back: 0.', 'log: Registrations put back to waiting: 0.', 'log: Run the students sync now, so that the schools\' rosters follow Airtable again.', 'warning: The connection to Airtable has no access token or no base ID, so no sync can start yet. Add them in Settings, on the Connection tab, before you run the students sync.' ), false ) );
ck( 'cli_people_same: 0 while off says it is already off and writes nothing',
    cli_people( '0', false ),
    array( array( 'log: people_on_site is already off. Nothing was written.' ), false, 0, array() ) );
ck( 'cli_people_dry: --dry-run says what would change, and writes nothing and no row',
    cli_people( 'off', true, array( 'dry-run' => true ) ),
    array( array( 'log: Dry run: people_on_site would change from on to off. Nothing was written.' ), true, 0, array() ) );

WPCPM_Institution_Audit::$refuse = true;
$cli_people_refused              = cli_people( '0', true );
WPCPM_Institution_Audit::$refuse = false;
ck( 'cli_people_refused: the way back\'s row refused is the history\'s sentence as the error, and the setting stays on',
    array( $cli_people_refused[0], $cli_people_refused[1], $cli_people_refused[3] ),
    array( array( 'error: The change could not be written to the history, so it was not made. Try again in a while.' ), true, array() ) );

$GLOBALS['settings'] = array();

// The freeze of the record for the move (People R2): `people_freeze on --until` and `people_freeze off`, through the real
// freeze on this suite's options, with the real syncs asked whether each runs. The actor is the account WP-CLI runs as:
// a user given with --user is named on the manager ground; none is the system's (account 0).
echo "\n=== wp wpcredits people_freeze ===\n";

require_once __DIR__ . '/../includes/modules/class-wpcpm-people-move-card.php';
if ( file_exists( __DIR__ . '/../includes/modules/class-wpcpm-people-freeze.php' ) ) {
	require_once __DIR__ . '/../includes/modules/class-wpcpm-people-freeze.php';
}
$freeze_loaded = class_exists( 'WPCPM_People_Freeze' ) && method_exists( 'WPCPM_CLI', 'people_freeze' );
ck( 'the people_freeze command is there, with the freeze behind it', $freeze_loaded, true );

if ( $freeze_loaded ) {
	// Monday 28 December 2026, 00:00 UTC.
	WPCPM_People_Freeze::$clock = static function () {
		return 1798416000;
	};

	/**
	 * Run people_freeze as an account; its lines, and the history rows it wrote as kind, data, ground and actor.
	 *
	 * @param array $args  The positional arguments.
	 * @param array $assoc The flags.
	 * @param int   $user  The account WP-CLI runs as; 0 with no --user.
	 * @return array
	 */
	function cli_freeze( array $args, array $assoc = array(), $user = 3 ) {
		$GLOBALS['cli_user']              = $user;
		WPCPM_Institution_Audit::$program = array();
		$lines                            = cli_lines( 'people_freeze', $args, $assoc );
		unset( $GLOBALS['cli_user'] );

		return array(
			$lines,
			array_map(
				static function ( $row ) {
					return array( $row['kind'], $row['data'], $row['ground'], $row['actor'] );
				},
				WPCPM_Institution_Audit::$program
			),
		);
	}

	$GLOBALS['settings'] = array();
	unset( $GLOBALS['options'][ WPCPM_People_Freeze::OPT ], $GLOBALS['options'][ WPCPM_Students_Sync::OPT_STATE ], $GLOBALS['options'][ WPCPM_Mentors_Sync::OPT_STATE ] );
	$nbsp = "\u{00A0}";

	ck( 'people_freeze on --until: the record frozen until that time, in UTC; one row naming the account on the manager ground',
		cli_freeze( array( 'on' ), array( 'until' => '2026-12-28 02:00' ), 3 ),
		array( array( "success: The record is frozen until Monday 28 December, 02:00{$nbsp}UTC." ), array( array( 'people_frozen', array( 'state' => 'on', 'until' => 1798423200, 'why' => 'command' ), 'manager', 3 ) ) ) );
	ck( 'a move to 02:30: the freeze now ends then; no row',
		cli_freeze( array( 'on' ), array( 'until' => '2026-12-28 02:30' ), 3 ),
		array( array( "success: The freeze now ends at Monday 28 December, 02:30{$nbsp}UTC." ), array() ) );
	ck( 'a second move is refused with its sentence as the error',
		cli_freeze( array( 'on' ), array( 'until' => '2026-12-28 02:20' ), 3 ),
		array( array( 'error: The freeze\'s time was moved once already, or this moves it by more than 30 minutes. Abandon the sitting: wp wpcredits people_switch --abandon.' ), array() ) );
	ck( 'the same time again: frozen until it, nothing written',
		cli_freeze( array( 'on' ), array( 'until' => '2026-12-28 02:30' ), 3 ),
		array( array( "success: The record is frozen until Monday 28 December, 02:30{$nbsp}UTC." ), array() ) );
	ck( 'people_freeze off: the freeze is lifted; one row naming the account, why command',
		cli_freeze( array( 'off' ), array(), 3 ),
		array( array( 'success: The freeze is lifted.' ), array( array( 'people_frozen', array( 'state' => 'off', 'until' => 1798425000, 'why' => 'command' ), 'manager', 3 ) ) ) );
	ck( 'people_freeze off while not frozen: said in a line, not an error (exit 0), nothing written',
		cli_freeze( array( 'off' ), array(), 3 ),
		array( array( 'log: The record is not frozen. Nothing was changed.' ), array() ) );
	ck( 'with no --user (account 0): on and off are the system\'s rows, actor 0',
		array( cli_freeze( array( 'on' ), array( 'until' => '2026-12-28 02:00' ), 0 )[1], cli_freeze( array( 'off' ), array(), 0 )[1] ),
		array(
			array( array( 'people_frozen', array( 'state' => 'on', 'until' => 1798423200, 'why' => 'command' ), 'system', 0 ) ),
			array( array( 'people_frozen', array( 'state' => 'off', 'until' => 1798423200, 'why' => 'command' ), 'system', 0 ) ),
		) );
	ck( 'the refusals are errors with their sentences: no --until, a past time',
		array( cli_freeze( array( 'on' ) ), cli_freeze( array( 'on' ), array( 'until' => '2026-12-27 23:00' ) ) ),
		array(
			array( array( 'error: Give the time the freeze is planned to end, in UTC: --until="2026-12-28 02:00".' ), array() ),
			array( array( 'error: Give the time the freeze is planned to end, in UTC: --until="2026-12-28 02:00".' ), array() ),
		) );
	$GLOBALS['options'][ WPCPM_Mentors_Sync::OPT_STATE ]  = array( 'phase' => 'mentors', 'started' => 1798415000 );
	$GLOBALS['options'][ WPCPM_Mentors_Sync::OPT_REPORT ] = array( 'started' => 1798300000, 'finished' => 1798300754 );
	ck( 'the mentors sync running: its sentence as the error, nothing written, the run left as it was',
		array( cli_freeze( array( 'on' ), array( 'until' => '2026-12-28 02:00' ) ), get_option( WPCPM_Mentors_Sync::OPT_STATE ), isset( $GLOBALS['options'][ WPCPM_People_Freeze::OPT ] ) ),
		array( array( array( 'error: The record was not frozen: the mentors sync is running. Wait until it finishes (its last run took 12:34, on its Sync tab), then run the command again.' ), array() ), array( 'phase' => 'mentors', 'started' => 1798415000 ), false ) );
	unset( $GLOBALS['options'][ WPCPM_Mentors_Sync::OPT_STATE ], $GLOBALS['options'][ WPCPM_Mentors_Sync::OPT_REPORT ] );
	$GLOBALS['settings'] = array( 'people_on_site' => true );
	ck( 'in site mode: its sentence as the error',
		cli_freeze( array( 'on' ), array( 'until' => '2026-12-28 02:00' ) ),
		array( array( 'error: The site keeps the record now, so there is nothing to freeze.' ), array() ) );
	$GLOBALS['settings'] = array();
	WPCPM_Institution_Audit::$refuse = true;
	ck( 'the row refused: the history\'s sentence as the error, and the record not frozen',
		array( cli_freeze( array( 'on' ), array( 'until' => '2026-12-28 02:00' ) ), isset( $GLOBALS['options'][ WPCPM_People_Freeze::OPT ] ) ),
		array( array( array( 'error: The change could not be written to the history, so it was not made. Try again in a while.' ), array() ), false ) );
	WPCPM_Institution_Audit::$refuse = false;

	ck( 'people_freeze nonsense: the "Say on or off" error, letter for letter, and nothing written (no option, no row)',
		array( cli_freeze( array( 'nonsense' ), array( 'until' => '2026-12-28 02:00' ) ), isset( $GLOBALS['options'][ WPCPM_People_Freeze::OPT ] ) ),
		array( array( array( 'error: Say on or off: wp wpcredits people_freeze on --until="2026-12-28 02:00", or wp wpcredits people_freeze off.' ), array() ), false ) );

	// While the record is frozen the mentors sync does not run from the command line either: the Sync tab's line as the
	// error, before --dry-run is read, and no request to Airtable, no run started.
	$GLOBALS['options'][ WPCPM_People_Freeze::OPT ] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
	$GLOBALS['cli_asked']                          = array();
	ck( 'frozen, sync_mentors and sync_mentors --dry-run each end with the Sync tab\'s line as the error, ask Airtable nothing and start no run',
		array( cli_lines( 'sync_mentors', array() ), cli_lines( 'sync_mentors', array(), array( 'dry-run' => true ) ), $GLOBALS['cli_asked'], isset( $GLOBALS['options'][ WPCPM_Mentors_Sync::OPT_STATE ] ) ),
		array( array( "error: The record is frozen for the move since Monday 28 December, 00:05{$nbsp}UTC, so this sync does not run." ), array( "error: The record is frozen for the move since Monday 28 December, 00:05{$nbsp}UTC, so this sync does not run." ), array(), false ) );
	unset( $GLOBALS['options'][ WPCPM_People_Freeze::OPT ] );

	// Once the site keeps the record the mentors sync reads nothing from the command line: the site's sentence as the
	// error, before --dry-run is read, asked before the freeze, and no request to Airtable, no run started. With no
	// seventh step stamped the sentence says "the switch" in place of a time.
	$GLOBALS['settings']                                   = array( 'people_on_site' => true );
	$GLOBALS['options'][ WPCPM_People_Switch::OPT_STEPS ] = array( 7 => array( 'at' => 1798423500, 'by' => 3, 'facts' => array() ) );
	$GLOBALS['cli_asked']                                  = array();
	$site_read = "error: The site keeps the students' and mentors' record since Monday 28 December, 02:05{$nbsp}UTC. Nothing was read.";
	ck( 'in site mode, sync_mentors and sync_mentors --dry-run each end with the site\'s sentence as the error, ask Airtable nothing and start no run',
		array( cli_lines( 'sync_mentors', array() ), cli_lines( 'sync_mentors', array(), array( 'dry-run' => true ) ), $GLOBALS['cli_asked'], isset( $GLOBALS['options'][ WPCPM_Mentors_Sync::OPT_STATE ] ) ),
		array( array( $site_read ), array( $site_read ), array(), false ) );
	$GLOBALS['options'][ WPCPM_People_Freeze::OPT ] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
	ck( 'frozen and in site mode at once, sync_mentors ends with the site\'s sentence, not the freeze\'s', cli_lines( 'sync_mentors', array() ), array( $site_read ) );
	unset( $GLOBALS['options'][ WPCPM_People_Freeze::OPT ], $GLOBALS['options'][ WPCPM_People_Switch::OPT_STEPS ] );
	ck( 'in site mode with no seventh step stamped, sync_mentors says the switch in place of a time',
		cli_lines( 'sync_mentors', array() ),
		array( "error: The site keeps the students' and mentors' record since the switch. Nothing was read." ) );
	$GLOBALS['settings'] = array();

	$freeze_doc = (string) ( new ReflectionMethod( 'WPCPM_CLI', 'people_freeze' ) )->getDocComment();
	ck( 'its help names <on|off> and [--until=<datetime>] (one word, so WP-CLI registers the option), with "2026-12-28 02:00" in its example',
		array( false !== strpos( $freeze_doc, '<on|off>' ), false !== strpos( $freeze_doc, '[--until=<datetime>]' ), preg_match_all( '/^\s*\*\s{5}(wp wpcredits .+)$/m', $freeze_doc, $freeze_examples ) ? $freeze_examples[1] : array() ),
		array( true, true, array( 'wp wpcredits people_freeze on --until="2026-12-28 02:00"', 'wp wpcredits people_freeze off' ) ) );
	unset( $GLOBALS['options'][ WPCPM_People_Freeze::OPT ] );
	$spaced = array();
	foreach ( ( new ReflectionClass( 'WPCPM_CLI' ) )->getMethods( ReflectionMethod::IS_PUBLIC ) as $cli_method ) {
		if ( preg_match_all( '/^\s*\*\s+\[?(?:--[a-z-]+=)?<([^>]*\s[^>]*)>\]?\s*$/m', (string) $cli_method->getDocComment(), $cli_parts ) ) {
			foreach ( $cli_parts[1] as $cli_part ) {
				$spaced[] = $cli_method->getName() . ': <' . $cli_part . '>';
			}
		}
	}
	ck( 'no command\'s help puts a space inside a placeholder, which WP-CLI reads as a broken synopsis and so never registers the option', $spaced, array() );
}

echo "\n=== wp wpcredits track_certificate and certificate_code ===\n";

// The certificate's rule and its codes (People R2): each command is a wrapper of two lines whose work is its class's,
// so what is pinned here is the wrapper itself, read off the source. The synopsis is WP-CLI's: it checks the arguments
// against it before the method runs: it prints an extra positional it does not expect ("Too many positional
// arguments: ..."), and with --prompt it reads standard input for each argument the synopsis declares and prints the
// command line it built. So certificate_code declares no synopsis at all: WP-CLI then checks none and prompts for
// none, every argument reaches its class, and its class refuses what it must without printing anything typed.

/**
 * A command's synopsis, as WP-CLI reads it off the docblock: each `<...>` or `[...]` line under `## OPTIONS`.
 *
 * @param string $doc The method's docblock.
 * @return string[]
 */
function cli_synopsis( $doc ) {
	$options = (string) substr( (string) $doc, (int) strpos( (string) $doc, '## OPTIONS' ) );
	$options = (string) substr( $options, 0, (int) strpos( $options, '## EXAMPLES' ) );

	return preg_match_all( '/^\s*\*\s((?:<|\[)\S+)\s*$/m', $options, $parts ) ? $parts[1] : array();
}

/**
 * A method's body, read off the source with its comments and blank lines removed.
 *
 * @param string $method A method of WPCPM_CLI.
 * @return string[] Its statements, one a line, trimmed.
 */
function cli_body( $method ) {
	$reflected = new ReflectionMethod( 'WPCPM_CLI', $method );
	$lines     = array_slice( file( $reflected->getFileName() ), $reflected->getStartLine(), $reflected->getEndLine() - $reflected->getStartLine() - 1 );

	return array_values( array_filter( array_map( 'trim', $lines ), static function ( $line ) { return '' !== $line && 0 !== strpos( $line, '//' ); } ) );
}

$certificate_commands = array(
	'track_certificate' => array( array( '<track>', '[--remove]', '[--dry-run]' ), array( 'WPCPM_Track_Store::certificate_command( $args, $assoc_args );' ) ),
	'certificate_code'  => array( array(), array( 'WPCPM_Certificate_Codes::command( $args, $assoc_args );' ) ),
);

foreach ( $certificate_commands as $command => $want ) {
	$there = method_exists( 'WPCPM_CLI', $command ) && isset( $registered[ $command ] );
	ck( "$command is a command of wp wpcredits", $there, true );

	if ( $there ) {
		ck( "$command's synopsis is " . ( array() === $want[0] ? 'none' : implode( ' ', $want[0] ) ), cli_synopsis( $registered[ $command ] ), $want[0] );
		ck( "$command calls its class's command and nothing else", cli_body( $command ), $want[1] );
	}
}

// WP-CLI refuses an option its synopsis does not list, before the method runs. A handler that keeps a list of the
// options it takes (a constant named OPTIONS) is found in the plugin's source, with the command that calls it.
$option_handlers = array();

foreach ( array_merge( glob( dirname( __DIR__ ) . '/includes/*.php' ), glob( dirname( __DIR__ ) . '/includes/*/*.php' ) ) as $source_file ) {
	$source = (string) file_get_contents( $source_file );

	if ( 1 !== preg_match( '/^(?:final\s+|abstract\s+)?class\s+(\w+)/m', $source, $class_found ) || 1 !== preg_match( '/const\s+OPTIONS\s*=\s*array\(([^)]*)\)/', $source, $list_found ) ) {
		continue;
	}

	preg_match_all( "/'([a-z-]+)'/", $list_found[1], $names );

	foreach ( $reflect->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
		if ( array() !== array_filter( cli_body( $method->getName() ), static function ( $line ) use ( $class_found ) { return 0 === strpos( $line, $class_found[1] . '::command( $args, $assoc_args' ); } ) ) {
			$option_handlers[ $method->getName() ] = $names[1];
		}
	}
}

ck( 'the handlers that keep a list of their options are found: the people import\'s ten, behind people_import', array_map( 'count', $option_handlers ), array( 'people_import' => 10 ) );

foreach ( $option_handlers as $command => $options ) {
	$synopsis = isset( $registered[ $command ] ) ? implode( ' ', cli_synopsis( $registered[ $command ] ) ) : '';
	ck( "$command's synopsis names every option its handler takes, so WP-CLI lets each through",
		array_values( array_filter( $options, static function ( $option ) use ( $synopsis ) { return 1 !== preg_match( '/\[--' . preg_quote( $option, '/' ) . '[\]=]/', $synopsis ); } ) ),
		array() );
}

ck( 'people_import\'s synopsis is whole', cli_synopsis( $registered['people_import'] ),
	array( '[--dry-run]', '[--since-last]', '[--files]', '[--save=<file>]', '[--from=<file>]', '[--archive=<file>]', '[--held]', '[--skip-comments]', '[--comments-only]', '[--yes]' ) );

if ( isset( $registered['certificate_code'] ) ) {
	$code_doc = preg_replace( '/^\s*\/\*\*|\*\/\s*$/', '', $registered['certificate_code'] );
	ck( 'certificate_code\'s docblock holds no ## OPTIONS section and no line that starts with <, [ or --',
		array( false !== strpos( $code_doc, '## OPTIONS' ), preg_match_all( '/^\s*\*\s*(<|\[|--)/m', $code_doc ) ),
		array( false, 0 ) );
}

$cli_methods = array_map(
	static function ( $method ) {
		return $method->getName();
	},
	$reflect->getMethods( ReflectionMethod::IS_PUBLIC )
);
ck( 'people_changes comes right after people_freeze (A30b), then track_certificate and certificate_code', array_slice( $cli_methods, (int) array_search( 'people_freeze', $cli_methods, true ), 4 ), array( 'people_freeze', 'people_changes', 'track_certificate', 'certificate_code' ) );

echo "\n=== wp wpcredits guides ===\n";

/** The guide index and its sources, stood in: what the command reads and what it is handed. */
class WPCPM_Guide_Sources {
	const AUDIENCES   = array( 'student', 'mentor', 'institution', 'sponsor', 'administrator', 'public' );
	const OPT_HANDBOOK = 'wpcpm_guide_handbook_state';
	const LOCK         = 'wpcpm_guide_index_lock';
	const LOCK_TTL     = 300;
	public static $rebuild = array();
	public static $sync    = array( 'ok' => true, 'pages' => 0, 'changed' => 0, 'removed' => 0, 'error' => '' );
	public static $calls   = array();
	public static function pages() { return array( 'student-guide' => array(), 'faq' => array() ); }
	public static function rebuild( $handbook = true ) { self::$calls[] = array( 'rebuild', $handbook ); return self::$rebuild; }
	public static function sync_handbook( $from_file = '' ) { self::$calls[] = array( 'sync_handbook', $from_file ); return self::$sync; }
	// Records whether the index's lock was held while the page was written: a take that finds it held answers ''.
	public static function index_page( $page ) { self::$calls[] = array( 'index_page', $page->ID, '' === WPCPM_Lock::take( self::LOCK, 1 ) ); return 7; }
}
class WPCPM_Guide_Index {
	public static $sources = array();
	public static $state   = array();
	public static function sources() { return self::$sources; }
	public static function state() { return self::$state; }
	public static function count() { return 12; }
}
class WPCPM_Guide_Search {
	public static $rows  = array();
	public static $calls = array();
	public static function rank( array $words, array $audiences, string $home = '', int $limit = 5 ) { self::$calls[] = array( $words, $audiences, $home, $limit ); return self::$rows; }
}
$GLOBALS['pages_by_path'] = array();
if ( ! defined( 'OBJECT' ) ) { define( 'OBJECT', 'OBJECT' ); }
function get_page_by_path( $path, $output = OBJECT, $type = 'page' ) { return isset( $GLOBALS['pages_by_path'][ $path ] ) ? $GLOBALS['pages_by_path'][ $path ] : null; }

$guides_usage = 'error: Use guides status, guides reindex [--source=<page:ID|handbook>], guides sync_handbook [--from-file=<path>], or guides search <words> [--as=<audience>] [--limit=<n>].';

ck( 'a missing or unknown action, and an option the action does not take, is the usage line',
    array( cli_lines( 'guides', array() ), cli_lines( 'guides', array( 'purge' ) ), cli_lines( 'guides', array( 'status' ), array( 'source' => 'handbook' ) ), cli_lines( 'guides', array( 'reindex' ), array( 'as' => 'student' ) ), cli_lines( 'guides', array( 'sync_handbook' ), array( 'from-file' => true ) ), cli_lines( 'guides', array( 'status', 'extra' ) ) ),
    array_fill( 0, 6, array( $guides_usage ) ) );

// status.
WPCPM_Guide_Index::$sources = array(
	'page:5'               => array( 'kind' => 'guide', 'audience' => 'student', 'passages' => 40, 'indexed_at' => 1700000000 ),
	'handbook:program-faq' => array( 'kind' => 'handbook', 'audience' => 'public', 'passages' => 3, 'indexed_at' => 1700000060 ),
);
WPCPM_Guide_Index::$state = array( 'built_for' => '1.123.101' );
$GLOBALS['options']       = array( WPCPM_Guide_Sources::OPT_HANDBOOK => array( 'synced_at' => 1700000120, 'ok' => true, 'error' => '', 'pages' => 12 ) );
ck( 'status prints a table of the sources, the passage total, the handbook\'s last sync and the version the index was built for',
    cli_lines( 'guides', array( 'status' ) ),
    array(
        'items: table ' . json_encode( array( 'fields' => array( 'source', 'kind', 'audience', 'passages', 'indexed' ), 'items' => array(
            array( 'source' => 'page:5', 'kind' => 'guide', 'audience' => 'student', 'passages' => 40, 'indexed' => '2023-11-14 22:13' ),
            array( 'source' => 'handbook:program-faq', 'kind' => 'handbook', 'audience' => 'public', 'passages' => 3, 'indexed' => '2023-11-14 22:14' ),
        ) ) ),
        'log: Passages in the index: 12',
        'log: Handbook last synced: 2023-11-14 22:15 (ok, 12 pages)',
        'log: Index built for plugin version: 1.123.101',
    ) );

WPCPM_Guide_Index::$sources = array();
WPCPM_Guide_Index::$state   = array();
$GLOBALS['options']         = array( WPCPM_Guide_Sources::OPT_HANDBOOK => array( 'synced_at' => 1700000120, 'ok' => false, 'error' => 'No answer.', 'pages' => 0 ) );
ck( 'status on an empty index says so, and says how the last handbook sync went and that no build is noted',
    cli_lines( 'guides', array( 'status' ) ),
    array( 'log: The index holds nothing yet. Run guides reindex.', 'log: Passages in the index: 12', 'log: Handbook last synced: 2023-11-14 22:15 (failed: No answer., 0 pages)', 'log: Index built for plugin version: not yet' ) );
$GLOBALS['options'] = array();
ck( 'and a handbook never synced is "never"', array_slice( cli_lines( 'guides', array( 'status' ) ), 2, 1 ), array( 'log: Handbook last synced: never' ) );

// reindex.
WPCPM_Guide_Sources::$rebuild = array( 'page:5' => 40, 'handbook:program-faq' => 3 );
WPCPM_Guide_Sources::$calls   = array();
ck( 'reindex with no source runs the rebuild, handbook included, and reports each source',
    array( cli_lines( 'guides', array( 'reindex' ) ), WPCPM_Guide_Sources::$calls ),
    array( array( 'log: page:5: 40 passages', 'log: handbook:program-faq: 3 passages', 'success: Rebuilt the index.' ), array( array( 'rebuild', true ) ) ) );

WPCPM_Guide_Sources::$rebuild = array( 'busy' => true );
ck( 'a rebuild that answers busy is the error', cli_lines( 'guides', array( 'reindex' ) ), array( 'error: A rebuild is already running.' ) );
WPCPM_Guide_Sources::$rebuild = array( 'page:5' => 40, 'lost' => true );
ck( 'and one that lost its lock is an error too', array_slice( cli_lines( 'guides', array( 'reindex' ) ), -1 ), array( 'error: The rebuild lost its lock before it finished. Run it again.' ) );

WPCPM_Guide_Sources::$rebuild = array( 'page:5' => 40, 'page:6' => 0, 'problems' => array( 'pages' => array( 'Mentor guide' ), 'handbook' => 'The handbook could not be reached.', 'refused' => false ) );
ck( 'one that did not write or read everything ends in an error that names what it missed, after the sources it did write',
    cli_lines( 'guides', array( 'reindex' ) ), array( 'log: page:5: 40 passages', 'log: page:6: 0 passages', 'error: The index is not complete. Not written: Mentor guide. The handbook could not be reached. Run it again.' ) );

function guide_post( $id ) { $post = new WP_Post(); $post->ID = $id; return $post; }
$GLOBALS['pages_by_path'] = array( 'student-guide' => guide_post( 5 ), 'faq' => guide_post( 9 ), 'other' => guide_post( 77 ) );
WPCPM_Guide_Sources::$calls = array();
ck( 'reindex --source=page:<ID> reindexes that page alone, under the index\'s lock, which it lets go after',
    array( cli_lines( 'guides', array( 'reindex' ), array( 'source' => 'page:9' ) ), WPCPM_Guide_Sources::$calls, ( function () { $t = WPCPM_Lock::take( WPCPM_Guide_Sources::LOCK, 300 ); WPCPM_Lock::release( WPCPM_Guide_Sources::LOCK, $t ); return '' !== $t; } )() ),
    array( array( 'success: Reindexed page:9: 7 passages.' ), array( array( 'index_page', 9, true ) ), true ) );

// Every other writer takes the lock (WPCPM_Guide_Sources::LOCK); so does this one, and it says so when it is held.
$guides_held                = WPCPM_Lock::take( WPCPM_Guide_Sources::LOCK, 300 );
WPCPM_Guide_Sources::$calls = array();
ck( 'while another run holds the index, reindex --source=page:<ID> writes nothing and says a rebuild is running, and the lock stays the other run\'s',
    array( cli_lines( 'guides', array( 'reindex' ), array( 'source' => 'page:9' ) ), WPCPM_Guide_Sources::$calls, '' === WPCPM_Lock::take( WPCPM_Guide_Sources::LOCK, 300 ) ),
    array( array( 'error: A rebuild is already running.' ), array(), true ) );
WPCPM_Lock::release( WPCPM_Guide_Sources::LOCK, $guides_held );
WPCPM_Guide_Sources::$calls = array();
$not_listed = array( 'error: %s is not one of the pages the index reads. Use page:<ID> of one of them, or handbook.' );
ck( 'an ID that is not one of the listed pages, a page at no listed path, and a source that is not page:<ID> or handbook are refused, nothing reindexed',
    array( cli_lines( 'guides', array( 'reindex' ), array( 'source' => 'page:77' ) ), cli_lines( 'guides', array( 'reindex' ), array( 'source' => 'page:123' ) ), cli_lines( 'guides', array( 'reindex' ), array( 'source' => 'faq' ) ), WPCPM_Guide_Sources::$calls ),
    array( array( sprintf( $not_listed[0], 'page:77' ) ), array( sprintf( $not_listed[0], 'page:123' ) ), array( sprintf( $not_listed[0], 'faq' ) ), array() ) );

WPCPM_Guide_Sources::$sync  = array( 'ok' => true, 'pages' => 12, 'changed' => 2, 'removed' => 1, 'error' => '' );
WPCPM_Guide_Sources::$calls = array();
ck( 'reindex --source=handbook runs sync_handbook(), from no file',
    array( cli_lines( 'guides', array( 'reindex' ), array( 'source' => 'handbook' ) ), WPCPM_Guide_Sources::$calls ),
    array( array( 'success: Handbook synced: 12 pages, 2 changed, 1 removed.' ), array( array( 'sync_handbook', '' ) ) ) );

// sync_handbook.
WPCPM_Guide_Sources::$calls = array();
ck( 'sync_handbook --from-file hands the path to sync_handbook()',
    array( cli_lines( 'guides', array( 'sync_handbook' ), array( 'from-file' => '/tmp/handbook.json' ) ), WPCPM_Guide_Sources::$calls ),
    array( array( 'success: Handbook synced: 12 pages, 2 changed, 1 removed.' ), array( array( 'sync_handbook', '/tmp/handbook.json' ) ) ) );
WPCPM_Guide_Sources::$sync = array( 'ok' => false, 'pages' => 0, 'changed' => 0, 'removed' => 0, 'error' => 'The file could not be read.' );
ck( 'a sync that fails is the error, with its own sentence', cli_lines( 'guides', array( 'sync_handbook' ) ), array( 'error: The file could not be read.' ) );

// A write the database refused fails the sync (the outside review's finding 4): the command ends in an error that
// says how many pages failed and what did change, whichever way the handbook is synced.
WPCPM_Guide_Sources::$sync = array( 'ok' => false, 'pages' => 12, 'changed' => 3, 'removed' => 1, 'error' => '2 of the handbook\'s pages could not be updated in the index. The next run tries again.', 'more' => false, 'malformed' => 0, 'failed' => 2 );
$hb_failed_line            = array( 'error: The handbook was read, but 2 of its pages could not be updated in the index (3 changed, 1 removed). Run it again.' );
ck( 'a sync with pages the database refused ends in an error naming how many, for sync_handbook and reindex --source=handbook alike',
    array( cli_lines( 'guides', array( 'sync_handbook' ) ), cli_lines( 'guides', array( 'reindex' ), array( 'source' => 'handbook' ) ) ),
    array( $hb_failed_line, $hb_failed_line ) );
WPCPM_Guide_Sources::$sync['failed'] = 1;
ck( 'one page is one page', cli_lines( 'guides', array( 'sync_handbook' ) ), array( 'error: The handbook was read, but 1 of its pages could not be updated in the index (3 changed, 1 removed). Run it again.' ) );

// An incomplete entry keeps what the index holds (finding 2): the sync succeeds and says how many there were.
WPCPM_Guide_Sources::$sync = array( 'ok' => true, 'pages' => 12, 'changed' => 1, 'removed' => 0, 'error' => '', 'more' => false, 'malformed' => 1, 'failed' => 0 );
ck( 'a sync with an incomplete entry succeeds and says it kept it as the index held it',
    cli_lines( 'guides', array( 'sync_handbook' ) ), array( 'success: Handbook synced: 12 pages, 1 changed, 0 removed. 1 of its pages came incomplete and was kept as the index held it.' ) );
WPCPM_Guide_Sources::$sync['malformed'] = 2;
ck( 'two incomplete entries', cli_lines( 'guides', array( 'sync_handbook' ) ), array( 'success: Handbook synced: 12 pages, 1 changed, 0 removed. 2 of its pages came incomplete and were kept as the index held them.' ) );
$GLOBALS['options'] = array( WPCPM_Guide_Sources::OPT_HANDBOOK => array( 'synced_at' => 1700000120, 'ok' => true, 'error' => '', 'pages' => 12, 'more' => false, 'malformed' => 2 ) );
ck( 'and status names them after the pages', array_slice( cli_lines( 'guides', array( 'status' ) ), 2, 1 ), array( 'log: Handbook last synced: 2023-11-14 22:15 (ok, 12 pages, 2 incomplete)' ) );
$GLOBALS['options']        = array();
WPCPM_Guide_Sources::$sync = array( 'ok' => true, 'pages' => 12, 'changed' => 2, 'removed' => 1, 'error' => '' );

// search.
WPCPM_Guide_Search::$rows = array(
	array( 'id' => 1, 'score' => 3.14159, 'title' => 'Student Guide', 'heading' => 'Your certificate', 'url' => 'https://example.test/student-guide/#cert' ),
);
$table = 'items: table ' . json_encode( array( 'fields' => array( 'score', 'page', 'section', 'address' ), 'items' => array( array( 'score' => '3.14', 'page' => 'Student Guide', 'section' => 'Your certificate', 'address' => 'https://example.test/student-guide/#cert' ) ) ) );
WPCPM_Guide_Search::$calls = array();
ck( 'search ranks the words as an Administrator over all six audiences, limit 5, and prints score, page, section and address',
    array( cli_lines( 'guides', array( 'search', 'my', 'certificate' ) ), WPCPM_Guide_Search::$calls ),
    array( array( $table ), array( array( array( 'my certificate' ), array( 'student', 'mentor', 'institution', 'sponsor', 'administrator', 'public' ), 'administrator', 5 ) ) ) );
WPCPM_Guide_Search::$calls = array();
cli_lines( 'guides', array( 'search', 'certificate' ), array( 'as' => 'student', 'limit' => '3' ) );
cli_lines( 'guides', array( 'search', 'certificate' ), array( 'as' => 'public', 'limit' => '20' ) );
ck( 'with --as the ranking reads public and that audience, with that guide as home; public has no home; --limit is passed',
    WPCPM_Guide_Search::$calls,
    array( array( array( 'certificate' ), array( 'public', 'student' ), 'student', 3 ), array( array( 'certificate' ), array( 'public' ), '', 20 ) ) );
WPCPM_Guide_Search::$rows = array();
ck( 'a search that finds nothing says so', cli_lines( 'guides', array( 'search', 'zzz' ) ), array( 'log: Nothing in the index matches.' ) );
WPCPM_Guide_Search::$calls = array();
ck( 'search with no words, an audience that is not one of six, or a limit outside 1 to 20 is an error, nothing ranked',
    array( cli_lines( 'guides', array( 'search' ) ), cli_lines( 'guides', array( 'search', 'a' ), array( 'as' => 'owner' ) ), cli_lines( 'guides', array( 'search', 'a' ), array( 'limit' => '0' ) ), cli_lines( 'guides', array( 'search', 'a' ), array( 'limit' => '21' ) ), cli_lines( 'guides', array( 'search', 'a' ), array( 'limit' => 'many' ) ), WPCPM_Guide_Search::$calls ),
    array(
        array( $guides_usage ),
        array( 'error: --as takes one of student, mentor, institution, sponsor, administrator, public.' ),
        array( 'error: --limit takes a number from 1 to 20.' ),
        array( 'error: --limit takes a number from 1 to 20.' ),
        array( 'error: --limit takes a number from 1 to 20.' ),
        array(),
    ) );
$GLOBALS['options'] = array();

// The whole rebuild of the views (People R2): `people_views --rebuild [--yes]`, through the real views and the real
// roster index, over the two stores stood in at their contract, holding a site this section builds: schools, a
// student at each, an active and an inactive mentor, and an enrollment whose account was deleted. It writes no
// history row, so it names no actor: the account WP-CLI runs as changes nothing.
echo "\n=== wp wpcredits people_views ===\n";

if ( ! class_exists( 'WPCPM_Enrollments' ) ) {
	/** The enrollments' store, as far as the views read it: the site's records by post ID. */
	class WPCPM_Enrollments {
		const POST_TYPE     = 'wpcpm_enrollment';
		const READ_STATUSES = array( 'private' );
		// What the way back reads of the store to find the accounts to keep: both statuses and the key's meta.
		const ALL_STATUSES = array( 'private', 'wpcpm_removed' );
		const META_KEY     = '_wpcpm_enr_key';
		public static function get( $post_id ) { return isset( $GLOBALS['cli_site']['enrollments'][ (int) $post_id ] ) ? $GLOBALS['cli_site']['enrollments'][ (int) $post_id ] : null; }
		public static function by_person( $user_id ) {
			$ids = array();
			foreach ( $GLOBALS['cli_site']['enrollments'] as $id => $record ) {
				if ( (int) $user_id > 0 && $record['user_id'] === (int) $user_id ) { $ids[] = $id; }
			}
			return $ids;
		}
		public static function find_by_key( $key ) {
			foreach ( $GLOBALS['cli_site']['enrollments'] as $id => $record ) {
				if ( $record['key'] === $key && empty( $record['removed'] ) ) { return $id; }
			}
			return 0;
		}
		/** The real one's contract, as far as the abandon reaches it: the record marked removed, nothing of it deleted. */
		public static function remove( $key, $actor ) {
			foreach ( $GLOBALS['cli_site']['enrollments'] as $id => $record ) {
				if ( $record['key'] === $key ) {
					$GLOBALS['cli_site']['enrollments'][ $id ]['removed'] = true;
					$GLOBALS['cli_removed'][]                             = array( $key, (int) $actor );
					return true;
				}
			}
			return new WP_Error( 'wpcpm_enr_unknown', 'There is no enrollment with that key.' );
		}
	}
}
if ( ! class_exists( 'WPCPM_Mentor_Records' ) ) {
	/** The mentor records' store, as far as the views read it. */
	class WPCPM_Mentor_Records {
		const POST_TYPE     = 'wpcpm_mentor_rec';
		const READ_STATUSES = array( 'private' );
		const ALL_STATUSES  = array( 'private', 'wpcpm_removed' );
		const META_KEY      = '_wpcpm_mrec_key';
		const ACTIVE        = 'active';
		const INACTIVE      = 'inactive';
		public static function get( $post_id ) { return isset( $GLOBALS['cli_site']['mentors'][ (int) $post_id ] ) ? $GLOBALS['cli_site']['mentors'][ (int) $post_id ] : null; }
		public static function for_user( $user_id ) {
			foreach ( $GLOBALS['cli_site']['mentors'] as $id => $record ) {
				if ( (int) $user_id > 0 && $record['user_id'] === (int) $user_id ) { return $id; }
			}
			return 0;
		}
		public static function find_by_key( $key ) {
			foreach ( $GLOBALS['cli_site']['mentors'] as $id => $record ) {
				if ( $record['key'] === $key ) { return $id; }
			}
			return 0;
		}
	}
}
if ( ! function_exists( 'get_posts' ) ) {
	/** A whole post type's posts, each read kept by its type; the history holds no row written while a run ran. */
	function get_posts( $args = array() ) {
		$GLOBALS['cli_scans'][] = $args['post_type'];
		if ( ! in_array( $args['post_type'], array( 'wpcpm_enrollment', 'wpcpm_mentor_rec' ), true ) ) {
			return array();
		}
		$store                  = 'wpcpm_enrollment' === $args['post_type'] ? 'enrollments' : 'mentors';
		$posts                  = array();
		foreach ( array_keys( $GLOBALS['cli_site'][ $store ] ) as $id ) {
			$posts[] = (object) array( 'ID' => $id );
		}
		return $posts;
	}
}
if ( ! function_exists( 'wp_slash' ) ) {
	function wp_slash( $value ) { return is_array( $value ) ? array_map( 'wp_slash', $value ) : ( is_string( $value ) ? addslashes( $value ) : $value ); }
}
if ( ! function_exists( 'update_user_meta' ) ) {
	/** Every user meta write and delete is kept, account and key, in `$GLOBALS['cli_umeta']`. */
	function update_user_meta( $id, $key, $value ) { $GLOBALS['cli_umeta'][] = array( 'write', (int) $id, $key ); return true; }
}
if ( ! function_exists( 'delete_user_meta' ) ) {
	function delete_user_meta( $id, $key, $value = '' ) { $GLOBALS['cli_umeta'][] = array( 'delete', (int) $id, $key ); return true; }
}
foreach ( array( 'includes/modules/class-wpcpm-people-keys.php', 'includes/modules/class-wpcpm-enrollment-states.php', 'includes/class-wpcpm-program.php', 'includes/class-wpcpm-cohort.php', 'includes/class-wpcpm-roster-index.php' ) as $views_needs ) {
	require_once __DIR__ . '/../' . $views_needs;
}
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-views.php';

/**
 * A site of schools, a student at each with an account, an active and an inactive mentor, and an enrollment whose
 * account was deleted.
 *
 * @param int $schools How many schools.
 * @return string[] Every name, address and key the site holds.
 */
function cli_views_site( $schools ) {
	$GLOBALS['cli_site'] = array(
		'enrollments' => array(),
		'mentors'     => array(),
	);
	$GLOBALS['users']    = array();
	$said                = array();

	foreach ( array( 1 => 'active', 2 => 'inactive' ) as $m => $state ) {
		$GLOBALS['cli_site']['mentors'][ 500 + $m ] = array(
			'key'         => sprintf( 'recCLIMENTOR%05d', $m ),
			'name'        => sprintf( 'Mentor %02d', $m ),
			'email'       => sprintf( 'mentor%02d@example.org', $m ),
			'state'       => $state,
			'profile'     => sprintf( 'mentor-%02d', $m ),
			'country'     => '',
			'languages'   => array(),
			'expertise'   => array(),
			'sponsorship' => array(),
			'since'       => '',
			'application' => 0,
			'post_id'     => 500 + $m,
			'user_id'     => 3000 + $m,
			'removed'     => false,
		);
		$GLOBALS['users'][ 3000 + $m ] = new WP_User( 3000 + $m, sprintf( 'mentor%02d', $m ), sprintf( 'Mentor %02d', $m ) );
		$said = array_merge( $said, array( sprintf( 'recCLIMENTOR%05d', $m ), sprintf( 'Mentor %02d', $m ), sprintf( 'mentor%02d@example.org', $m ), sprintf( 'mentor-%02d', $m ) ) );
	}

	// Two enrollments more, each of an account that was deleted.
	for ( $i = 1; $i <= $schools + 2; $i++ ) {
		$deleted = $i > $schools;
		$account = $deleted ? 9998 + $i - $schools : 1000 + $i;
		$record  = array(
			'key'          => sprintf( 'recCLIREPORT%05d', $i ),
			'name'         => sprintf( 'Student %02d', $i ),
			'email'        => sprintf( 'student%02d@example.edu', $i ),
			'username'     => sprintf( 'student%02d', $i ),
			'track'        => 'developer',
			'status'       => 'Developer Track',
			'state'        => 'enrolled',
			'current'      => '1',
			'institution'  => sprintf( 'recCLISCHOOL%05d', $deleted ? 1 : $i ),
			'mentor'       => sprintf( 'recCLIMENTOR%05d', 1 + $i % 2 ),
			'tutor'        => array(),
			'start'        => '2026-09-01',
			'end'          => '',
			'hours'        => '2',
			'answers'      => array(),
			'files'        => array(),
			'registration' => array(),
			'airtable'     => array(
				'students' => sprintf( 'recCLISTUDNT%05d', $i ),
				'reports'  => sprintf( 'recCLIREPORT%05d', $i ),
			),
			'post_id'      => 700 + $i,
			'user_id'      => $account,
			'removed'      => false,
		);

		$GLOBALS['cli_site']['enrollments'][ 700 + $i ] = $record;

		if ( ! $deleted ) {
			$GLOBALS['users'][ $account ] = new WP_User( $account, $record['username'], $record['name'] );
		}

		$said = array_merge( $said, array( $record['key'], $record['name'], $record['email'], $record['username'], $record['institution'], $record['airtable']['students'] ) );
	}

	return $said;
}

/**
 * Run people_views as WP-CLI would, with the setting given; its lines, its exit code, and what it wrote: user meta,
 * options changed, store reads, history rows and Airtable requests.
 */
function cli_views( array $assoc, $on, $user = 0 ) {
	$GLOBALS['settings']              = array( 'people_on_site' => $on );
	$GLOBALS['cli_umeta']             = array();
	$GLOBALS['cli_scans']             = array();
	$GLOBALS['cli_asked']             = array();
	$GLOBALS['cli_user']              = $user;
	WPCPM_Institution_Audit::$program = array();
	WP_CLI::$lines                    = array();
	// No list view stored before a run, so one written in the same second as the last is seen as written.
	unset( $GLOBALS['options'][ WPCPM_People_Views::OPT_LIST ] );
	$options = $GLOBALS['options'];
	$exit                             = 0;

	try {
		if ( method_exists( 'WPCPM_CLI', 'people_views' ) ) {
			( new WPCPM_CLI() )->people_views( array(), $assoc );
		} else {
			WP_CLI::$lines = array( 'no people_views command' );
		}
	} catch ( ExitSignal $e ) {
		unset( $e );
		$exit = 1;
	}

	$changed = array();
	foreach ( $GLOBALS['options'] as $name => $value ) {
		if ( ! array_key_exists( $name, $options ) || $options[ $name ] !== $value ) {
			$changed[] = $name;
		}
	}

	unset( $GLOBALS['cli_user'] );
	$GLOBALS['settings'] = array();

	return array(
		'lines'   => WP_CLI::$lines,
		'exit'    => $exit,
		'umeta'   => count( $GLOBALS['cli_umeta'] ),
		'options' => $changed,
		'scans'   => count( $GLOBALS['cli_scans'] ),
		'history' => WPCPM_Institution_Audit::$program,
		'asked'   => $GLOBALS['cli_asked'],
	);
}

$views_off_line = 'error: The site does not keep the students\' and mentors\' record yet, so the views were not written.';
$views_said     = cli_views_site( 40 );
$views_nothing  = array( 'umeta' => 0, 'options' => array(), 'scans' => 0, 'history' => array(), 'asked' => array() );

$views_run = cli_views( array( 'rebuild' => true, 'yes' => true ), false );
ck( 'with the setting off, people_views --rebuild --yes exits with the off sentence, reads nothing and writes nothing', $views_run, array_merge( array( 'lines' => array( $views_off_line ), 'exit' => 1 ), $views_nothing ) );

$views_run = cli_views( array( 'rebuild' => true ), false );
ck( 'with the setting off and no --yes, the off sentence all the same, nothing read or written', $views_run, array_merge( array( 'lines' => array( $views_off_line ), 'exit' => 1 ), $views_nothing ) );

$views_run = cli_views( array( 'rebuild' => true ), true );
ck( 'on, without --yes: it says what it does and how to run it, exit 0, nothing read or written', $views_run, array_merge( array( 'lines' => array( 'log: This rebuilds every view of the students\' and mentors\' record from the record. Run it again with --yes.' ), 'exit' => 0 ), $views_nothing ) );

$views_run = cli_views( array( 'yes' => true ), true );
ck( 'without --rebuild: an error that names the dry run, nothing read or written', $views_run, array_merge( array( 'lines' => array( 'error: Say what to do: wp wpcredits people_views --rebuild.' ), 'exit' => 1 ), $views_nothing ) );

/** The lines of a rebuild, the time made a pattern. */
function cli_views_lines( array $lines ) {
	return array_map(
		static function ( $line ) {
			return preg_replace( '/^log: Took \d+\.\d\d seconds\.$/', 'log: Took N seconds.', $line );
		},
		$lines
	);
}

foreach ( array( 'no --user' => 0, '--user' => 3 ) as $views_label => $views_user ) {
	$views_run = cli_views( array( 'rebuild' => true, 'yes' => true ), true, $views_user );
	ck(
		'on, with --yes and ' . $views_label . ', on 40 schools: the eight lines in order, each count with its own form (the inactive mentor\'s list deleted, not counted), exit 0',
		array( cli_views_lines( $views_run['lines'] ), $views_run['exit'] ),
		array( array( 'log: List view: written.', 'log: Rosters: 40 schools.', 'log: Mentors\' lists: 1.', 'log: Accounts\' keys: 42.', 'log: Refused: 2 accounts.', 'log: Cleared: 0 accounts.', 'log: Took N seconds.', 'success: The views were rebuilt.' ), 0 )
	);
	ck( 'it wrote the views, no history row, asked Airtable nothing', array( $views_run['umeta'] > 0, in_array( WPCPM_People_Views::OPT_LIST, $views_run['options'], true ), $views_run['history'], $views_run['asked'] ), array( true, true, array(), array() ) );
	$views_leaks = array();
	foreach ( $views_run['lines'] as $line ) {
		foreach ( $views_said as $said ) {
			if ( false !== stripos( $line, $said ) ) {
				$views_leaks[] = $said;
			}
		}
	}
	ck( 'no line holds a name, an address, a username or a key of the site', $views_leaks, array() );
}

cli_views_site( 1 );
$views_run = cli_views( array( 'rebuild' => true, 'yes' => true ), true );
ck( 'on one school: "Rosters: 1 school."', array_slice( $views_run['lines'], 1, 1 ), array( 'log: Rosters: 1 school.' ) );

$views_doc = method_exists( 'WPCPM_CLI', 'people_views' ) ? (string) ( new ReflectionMethod( 'WPCPM_CLI', 'people_views' ) )->getDocComment() : '';
ck( 'its help names --rebuild and [--yes], says it prints counts only, what Cleared means and what a run costs, and its example runs people_views --rebuild --yes',
	array( false !== strpos( $views_doc, '--rebuild' ), false !== strpos( $views_doc, '[--yes]' ), false !== strpos( $views_doc, 'counts only' ), false !== strpos( $views_doc, 'Cleared counts' ), false !== strpos( $views_doc, '10 to 40 seconds' ), preg_match_all( '/^\s*\*\s{5}(wp wpcredits .+)$/m', $views_doc, $views_examples ) ? $views_examples[1] : array() ),
	array( true, true, true, true, true, array( 'wp wpcredits people_views --rebuild', 'wp wpcredits people_views --rebuild --yes' ) ) );
$GLOBALS['users']   = array();
$GLOBALS['options'] = array();

echo "\n=== wp wpcredits people_switch ===\n";

// The guard, stood in whole in the shape the real one answers (it is not loaded here), and the two classes the switch
// names a constant or a question of: the files' and the scan's.
if ( ! class_exists( 'WPCPM_People_Guard' ) ) {
	class WPCPM_People_Guard {
		const CONDITIONS = array( 'institutions', 'frozen', 'owed', 'sync', 'changed', 'blocking', 'history', 'confirmed', 'tracks', 'emails', 'codes', 'privacy' );
		public static $facts = array();
		public static function facts( array $options = array() ): array { self::$facts[] = $options; return array(); }
		public static function judge( array $facts ) { return true; }
		public static function all( array $facts ): array { return array_merge( array_fill_keys( self::CONDITIONS, true ), array( 'compared' => false ) ); }
		public static function airtable_steps(): array { return array( 'Airtable step one.', 'Airtable step two.', 'Airtable step three.', 'Airtable step four.' ); }
	}
}
if ( ! class_exists( 'WPCPM_People_Files' ) ) {
	class WPCPM_People_Files {
		public static function may_fetch(): bool { return true; }
	}
}
if ( ! class_exists( 'WPCPM_Duplicates_Scan' ) ) {
	class WPCPM_Duplicates_Scan {
		const CRON_SCAN = 'wpcpm_duplicates_scan';
	}
}

/** The command with its client stood in, each ask of it kept. */
class Switch_CLI extends WPCPM_CLI {
	public static $asked = 0;
	protected function seed_client() { ++self::$asked; return new stdClass(); }
}

/**
 * Run people_switch as WP-CLI would, as an account; its lines, its exit code, whether it asked for the client, what
 * the comparing fill was asked, the stamps' authors and the history rows it wrote.
 */
function cli_people_switch( array $args, array $assoc, $user = 3 ) {
	$GLOBALS['cli_user']              = $user;
	WP_CLI::$lines                    = array();
	Switch_CLI::$asked                = 0;
	WPCPM_People_Fill::$ran           = array();
	WPCPM_Institution_Audit::$program = array();
	$exit                             = 0;

	try {
		if ( method_exists( 'WPCPM_CLI', 'people_switch' ) ) {
			( new Switch_CLI() )->people_switch( $args, $assoc );
		} else {
			WP_CLI::$lines = array( 'no people_switch command' );
		}
	} catch ( ExitSignal $e ) {
		unset( $e );
		$exit = 1;
	}

	unset( $GLOBALS['cli_user'] );

	$by = array();
	foreach ( (array) get_option( 'wpcpm_people_switch_steps', array() ) as $step => $stamp ) {
		if ( is_int( $step ) ) {
			$by[ $step ] = $stamp['by'] ?? null;
		}
	}
	ksort( $by );

	return array(
		'lines'  => WP_CLI::$lines,
		'exit'   => $exit,
		'client' => Switch_CLI::$asked,
		'fill'   => array_map( static function ( $ran ) { return array( $ran[0], array_keys( $ran[1] ) ); }, WPCPM_People_Fill::$ran ),
		'by'     => $by,
		'rows'   => array_map( static function ( $row ) { return array( $row['kind'], $row['ground'], $row['actor'], $row['data'] ); }, WPCPM_Institution_Audit::$program ),
	);
}

/** A site ready to switch: the views' site, frozen, steps 2 and 3 stamped by hand, the compare clean. */
function cli_people_switch_site() {
	$said                 = cli_views_site( 3 );
	$GLOBALS['settings']  = array();
	$GLOBALS['options']   = array(
		'wpcpm_people_switch_steps' => array(
			2 => array( 'at' => 1798416602, 'by' => 5, 'facts' => array() ),
			3 => array( 'at' => 1798416603, 'by' => 5, 'facts' => array() ),
		),
		WPCPM_People_Freeze::OPT    => array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 ),
	);
	$GLOBALS['cron']      = array();
	WPCPM_People_Fill::$answer = array( 'complete' => true, 'changed' => 0, 'new' => 0, 'gone' => 0, 'keys' => array(), 'seconds' => 12 );
	WPCPM_Institutions_Move::$rehearsal = false;
	return $said;
}

$switch_steps = array( 'log: Airtable step one.', 'log: Airtable step two.', 'log: Airtable step three.', 'log: Airtable step four.' );
$switch_next  = 'Nothing after this step was run. Run the command again to go on from here.';
$switch_step  = 'This step of the switch is not built yet, so the switch stopped here.';

$switch_said = cli_people_switch_site();
$switch_dry  = cli_people_switch( array(), array( 'dry-run' => true ) );
ck( 'people_switch --dry-run: the four Airtable steps, then one line for each of the twelve conditions, then the accounts that would be cleared; exit 0, no client, no fill, no stamp, no row',
	array( $switch_dry, get_option( 'wpcpm_people_switch_steps' ) ),
	array(
		array(
			'lines'  => array_merge( $switch_steps, array( 'log: 1. Met.', 'log: 2. Met.', 'log: 3. Met.', 'log: 4. Met.', 'log: 5. Met. The comparing fill runs only in the real run, at its first step.', 'log: 6. Met.', 'log: 7. Met.', 'log: 8. Met.', 'log: 9. Met.', 'log: 10. Met.', 'log: 11. Met.', 'log: 12. Met.', 'log: The switch would clear the keys of 0 accounts that hold no record.' ) ),
			'exit'   => 0,
			'client' => 0,
			'fill'   => array(),
			'by'     => array( 2 => 5, 3 => 5 ),
			'rows'   => array(),
		),
		array( 2 => array( 'at' => 1798416602, 'by' => 5, 'facts' => array() ), 3 => array( 'at' => 1798416603, 'by' => 5, 'facts' => array() ) ),
	) );

if ( ! class_exists( 'WPCPM_Student_Registration_Process' ) ) {
	/** The sender of the move's registration emails: it keeps whom it was asked to tell, and answers what a check sets, `sent` otherwise. */
	class WPCPM_Student_Registration_Process {
		const SIGNAL_HELD = 'held';
		public static $told   = array();
		public static $answer = array();
		public static function announce_switched( $post_id ) {
			self::$told[] = (int) $post_id;
			return isset( self::$answer[ (int) $post_id ] ) ? self::$answer[ (int) $post_id ] : 'sent';
		}
	}
}

if ( ! class_exists( 'WPCPM_Enrollment_Emails' ) ) {
	class WPCPM_Enrollment_Emails { public static function registered( $key ) { return false; } }
}

foreach ( array( '--user' => 3, 'no --user' => 0 ) as $switch_label => $switch_user ) {
	cli_people_switch_site();
	$switch_yes = cli_people_switch( array(), array( 'yes' => true ), $switch_user );
	ck( 'people_switch --yes with ' . $switch_label . ' on a passing site: the Airtable steps, the lines of steps 1 to 8 as they happen, with a word before the compare and the rebuild, then exit 0',
		array( $switch_yes['lines'], $switch_yes['exit'], $switch_yes['client'], $switch_yes['fill'] ),
		array(
			array_merge(
				$switch_steps,
				array(
					'log: Comparing with Airtable. This can take several minutes, and nothing is written.',
					'log: Step 1, comparing with Airtable: done.',
					'log: Step 2, the registrations of the freeze: stamped before.',
					'log: Step 3, the emails marked as sent: stamped before.',
					'log: Rebuilding the views. This can take about a minute.',
					'log: Step 4, the views rebuilt: done.',
					'log: Cleared: 0 accounts.',
					'log: Step 5, the accounts\' keys: done.',
					// This suite's user meta keeps no value, so step 5 finds every stamp missing and writes it: said.
					'log: Accounts\' stamps put right: 3.',
					'log: Step 6, the Airtable tools retired: done.',
					'log: Step 7, the setting turned on: done.',
					'log: Step 8, the freeze lifted: done.',
				)
			),
			0,
			1,
			array( array( 'a client', array( 'compare', 'hold' ) ) ),
		) );
	ck( 'and each stamp and the history row name the account it ran as (' . $switch_label . ')',
		array( $switch_yes['by'], $switch_yes['rows'], WPCPM_People::on_site() ),
		array( array( 1 => $switch_user, 2 => 5, 3 => 5, 4 => $switch_user, 5 => $switch_user, 6 => $switch_user, 7 => $switch_user, 8 => $switch_user ), array( array( 'people_moved', $switch_user > 0 ? 'manager' : 'system', $switch_user, array( 'to' => 'site' ) ), array( 'people_frozen', $switch_user > 0 ? 'manager' : 'system', $switch_user, array( 'state' => 'off', 'until' => 1798423200, 'why' => 'switch' ) ) ), true ) );
	$switch_leaks = array();
	foreach ( $switch_yes['lines'] as $line ) {
		foreach ( $switch_said as $said ) {
			if ( false !== stripos( $line, $said ) ) {
				$switch_leaks[] = $said;
			}
		}
	}
	ck( 'no line holds a name, an address, a username or a key of the site (' . $switch_label . ')', $switch_leaks, array() );
}

cli_people_switch_site();
$switch_again = cli_people_switch( array(), array( 'yes' => true ) );
$switch_again = cli_people_switch( array(), array( 'yes' => true ) );
ck( 'run again finds every step finished and compares and writes nothing, and prints every line',
	array( $switch_again['exit'], $switch_again['fill'], $switch_again['rows'], $switch_again['lines'] ),
	array( 1, array(), array(), array_merge( $switch_steps, array( "error: The site already keeps the students' and mentors' record, since " . WPCPM_People_Move_Card::utc( WPCPM_People_Switch::switched_at() ) . '.' ) ) ) );

// Step 8 with the setting off: its refusal names the way back's own command and no line about running the command again follows.
cli_people_switch_site();
foreach ( array( 4, 5, 6, 7 ) as $cli_step ) {
	$GLOBALS['options']['wpcpm_people_switch_steps'][ $cli_step ] = array( 'at' => 1798416600 + $cli_step, 'by' => 3, 'facts' => array() );
}
$GLOBALS['options']['wpcpm_people_switch_steps'][1] = array( 'at' => 1798416600, 'by' => 3, 'facts' => array() );
$GLOBALS['settings'] = array( 'people_on_site' => false );
$switch_back_off     = cli_people_switch( array(), array( 'yes' => true ) );
ck( 'people_switch with the setting off after step 7: the refusal is the way back\'s command alone, exit 1, nothing compared or written',
	array( array_slice( $switch_back_off['lines'], -2 ), $switch_back_off['exit'], $switch_back_off['fill'], $switch_back_off['rows'] ),
	array( array( 'log: Step 7, the setting turned on: stamped before.', 'error: The record went back to Airtable after the setting was turned on, so this step sends nothing and lifts nothing. Finish the way back with wp wpcredits setting set people_on_site off: it tells these students and lifts the freeze.' ), 1, array(), array() ) );

// The abandon, through the real switch over the registrations and their sender stood in at their contract (neither
// class is loaded here): each registration by its post ID in `$GLOBALS['cli_regs']`, at its state with its outcome.
if ( ! class_exists( 'WPCPM_Student_Registration' ) ) {
	class WPCPM_Student_Registration {
		const STATE_WAITING = 'waiting';
		const STATE_WRITTEN = 'written';
		const STATE_ALREADY = 'already';
		public static function forget_cached( $post_id ) {}
		public static function registration( $post_id ) {
			if ( ! isset( $GLOBALS['cli_regs'][ (int) $post_id ] ) ) { return null; }
			$post     = new WP_Post();
			$post->ID = (int) $post_id;
			return $post;
		}
		public static function state_of( $post ) { return $GLOBALS['cli_regs'][ (int) $post->ID ]['state']; }
		public static function outcome_of( $post ) { return array_merge( array( 'mail' => '' ), $GLOBALS['cli_regs'][ (int) $post->ID ]['outcome'] ); }
		public static function signals_of( $post ) { return array(); }
		public static function in_states( array $states, $limit = 0, $order = 'DESC', $without = '' ) {
			$found = array();
			foreach ( (array) ( $GLOBALS['cli_regs'] ?? array() ) as $id => $held ) {
				if ( in_array( $held['state'], $states, true ) ) { $found[] = self::registration( $id ); }
			}
			return $found;
		}
		/** One written with an enrollment's key waits again, its outcome saying it went back. */
		public static function back_to_waiting( $post_id ) {
			$GLOBALS['cli_regs'][ (int) $post_id ] = array( 'state' => self::STATE_WAITING, 'outcome' => array( 'back' => true ) );
			return true;
		}
	}
}

/**
 * The site above in the middle of a sitting: steps 1 and 2 stamped, two registrations step 2 made into enrollments,
 * and two it filed as registered already with nothing sent, the second one's email refused by the mail layer.
 *
 * @return string[] The two enrollments' keys.
 */
function cli_abandon_site() {
	cli_people_switch_site();
	$keys = array( WPCPM_People_Keys::mint_enrollment(), WPCPM_People_Keys::mint_enrollment() );
	// Each as a record of the site above, waiting for a decision and held by its address.
	$model = reset( $GLOBALS['cli_site']['enrollments'] );
	foreach ( array( 9101 => array( $keys[0], 'Źdźbło Łąkowe', 'zdzblo@example.org' ), 9102 => array( $keys[1], 'Pădure Înaltă', 'padure@example.org' ) ) as $id => $made ) {
		$GLOBALS['cli_site']['enrollments'][ $id ] = array_merge( $model, array( 'key' => $made[0], 'name' => $made[1], 'email' => $made[2], 'username' => '', 'state' => 'registered', 'mentor' => '', 'user_id' => 0, 'post_id' => $id, 'removed' => false ) );
	}
	$GLOBALS['cli_regs']                      = array(
		501 => array( 'state' => 'written', 'outcome' => array( 'enrollment' => $keys[0] ) ),
		502 => array( 'state' => 'written', 'outcome' => array( 'enrollment' => $keys[1] ) ),
		503 => array( 'state' => 'already', 'outcome' => array() ),
		504 => array( 'state' => 'already', 'outcome' => array() ),
	);
	$GLOBALS['cli_removed']                             = array();
	WPCPM_Student_Registration_Process::$told           = array();
	WPCPM_Student_Registration_Process::$answer         = array( 504 => 'failed' );
	$GLOBALS['options']['wpcpm_people_switch_steps'] = array(
		1 => array( 'at' => 1798416601, 'by' => 5, 'facts' => array( 'complete' => true, 'changed' => 0, 'new' => 0, 'gone' => 0, 'seconds' => 12, 'since' => 1798416300, 'began' => 1798416500 ) ),
		2 => array( 'at' => 1798416602, 'by' => 5, 'facts' => array( 'registrations' => array( 501 => $keys[0], 502 => $keys[1], 503 => 'already', 504 => 'already' ) ) ),
	);
	return $keys;
}

$abandon_lines = array( 'log: Enrollments removed: 2.', 'log: Registrations back to waiting: 2.', 'log: Registered already email sent: 1.', 'log: 504: failed', 'log: The sitting was abandoned and the freeze is lifted.' );

foreach ( array( '--user' => 3, 'no --user' => 0 ) as $abandon_label => $abandon_user ) {
	$abandon_keys = cli_abandon_site();
	$abandon_run  = cli_people_switch( array(), array( 'abandon' => true ), $abandon_user );
	ck( 'people_switch --abandon with ' . $abandon_label . ': no Airtable step printed; the three counts in order, the email that was not sent named by its post ID and the answer, then that the sitting was abandoned; exit 0, no client asked, nothing compared',
		array( $abandon_run['lines'], $abandon_run['exit'], $abandon_run['client'], $abandon_run['fill'] ),
		array( $abandon_lines, 0, 0, array() ) );
	ck( 'both enrollments removed and the lift and the abandon written to the history as the account it ran as, both registrations waiting, the two filed already asked of the sender, the steps gone, the record not frozen (' . $abandon_label . ')',
		array( $GLOBALS['cli_removed'], $abandon_run['rows'], array( $GLOBALS['cli_regs'][501]['state'], $GLOBALS['cli_regs'][502]['state'] ), WPCPM_Student_Registration_Process::$told, get_option( 'wpcpm_people_switch_steps', 'gone' ), WPCPM_People_Freeze::holds() ),
		array(
			array( array( $abandon_keys[0], $abandon_user ), array( $abandon_keys[1], $abandon_user ) ),
			array(
				array( 'people_frozen', $abandon_user > 0 ? 'manager' : 'system', $abandon_user, array( 'state' => 'off', 'until' => 1798423200, 'why' => 'abandon' ) ),
				array( 'people_moved', $abandon_user > 0 ? 'manager' : 'system', $abandon_user, array( 'abandoned' => true ) ),
			),
			array( 'waiting', 'waiting' ),
			array( 503, 504 ),
			'gone',
			false,
		) );
	ck( 'no line holds a name, an address or a key (' . $abandon_label . ')',
		preg_grep( '/Łąkowe|Pădure|example\.org|' . preg_quote( $abandon_keys[0], '/' ) . '|' . preg_quote( $abandon_keys[1], '/' ) . '/u', $abandon_run['lines'] ),
		array() );
}

ck( 'people_switch --abandon once more, with nothing left to abandon: one line saying so, exit 0, no row',
	cli_people_switch( array(), array( 'abandon' => true ) ),
	array( 'lines' => array( 'log: There is no sitting to abandon. Nothing was changed.' ), 'exit' => 0, 'client' => 0, 'fill' => array(), 'by' => array(), 'rows' => array() ) );

cli_abandon_site();
$abandon_dry_before = $GLOBALS['options'];
$abandon_dry        = cli_people_switch( array(), array( 'abandon' => true, 'dry-run' => true ) );
ck( 'people_switch --abandon --dry-run abandons nothing: no Airtable step, what an abandon would do, each line beginning Dry run: and the abandon\'s own count after it, the last saying that nothing was written; exit 0, no client; the steps, the enrollments, the registrations and the freeze as they were, nobody told, no row',
	array( $abandon_dry['lines'], $abandon_dry['exit'], $abandon_dry['client'], $abandon_dry['rows'], $GLOBALS['options'] === $abandon_dry_before, $GLOBALS['cli_removed'], $GLOBALS['cli_regs'][501]['state'], WPCPM_Student_Registration_Process::$told, WPCPM_People_Freeze::holds() ),
	array( array( 'log: Dry run: Enrollments removed: 2.', 'log: Dry run: Registrations back to waiting: 2.', 'log: Dry run: Registered already emails sent: 2.', 'log: Dry run: the sitting would be abandoned and the freeze lifted. Nothing was written.' ), 0, 0, array(), true, array(), 'written', array(), true ) );

// The way back made after step 7 and before step 8, through the setting's command: it tells the sitting's registered
// already registrations and lifts the sitting's freeze, then the sitting is set aside and the abandon finds none.
cli_abandon_site();
foreach ( array( 3, 4, 5, 6, 7 ) as $cli_step ) {
	$GLOBALS['options']['wpcpm_people_switch_steps'][ $cli_step ] = array( 'at' => 1798416600 + $cli_step, 'by' => 3, 'facts' => array() );
}
$GLOBALS['settings']              = array( 'people_on_site' => true );
$GLOBALS['cli_user']              = 3;
WPCPM_Institution_Audit::$program = array();
$cli_back                         = cli_lines( 'setting', array( 'set', 'people_on_site', '0' ) );
unset( $GLOBALS['cli_user'] );
ck( 'setting set people_on_site 0 between steps 7 and 8: the change, the two counts, then the registered already count, the email not sent named by its post ID and the answer, and that the freeze is lifted',
	$cli_back,
	array( 'success: Changed people_on_site from on to off.', 'log: Accounts kept by this way back: 0.', 'log: Registrations put back to waiting: 2.', 'log: Registered already email sent: 1.', 'log: 504: failed', 'log: The freeze is lifted.', 'log: Run the students sync now, so that the schools\' rosters follow Airtable again.' ) );
ck( '   the two filed already asked of the sender, the freeze lifted with the way back as its why, the sitting set aside',
	array( WPCPM_Student_Registration_Process::$told, WPCPM_People_Freeze::holds(), array_map( static function ( $row ) { return array( $row['kind'], $row['data'] ); }, WPCPM_Institution_Audit::$program ), array_keys( (array) get_option( 'wpcpm_people_switch_steps', array() ) ) ),
	array( array( 503, 504 ), false, array( array( 'people_moved', array( 'to' => 'airtable' ) ), array( 'people_frozen', array( 'state' => 'off', 'until' => 1798423200, 'why' => 'back' ) ) ), array( 'earlier' ) ) );
ck( 'people_switch --abandon after that way back: there is no sitting, exit 0, no row',
	cli_people_switch( array(), array( 'abandon' => true ) ),
	array( 'lines' => array( 'log: There is no sitting to abandon. Nothing was changed.' ), 'exit' => 0, 'client' => 0, 'fill' => array(), 'by' => array(), 'rows' => array() ) );
ck( 'and its dry run says so',
	cli_people_switch( array(), array( 'abandon' => true, 'dry-run' => true ) )['lines'],
	array( 'log: Dry run: there is no sitting to abandon. Nothing was written.' ) );

// The address of one filed already held elsewhere at both askings: what the way back did is said, then why it stopped.
cli_abandon_site();
foreach ( array( 3, 4, 5, 6, 7 ) as $cli_step ) {
	$GLOBALS['options']['wpcpm_people_switch_steps'][ $cli_step ] = array( 'at' => 1798416600 + $cli_step, 'by' => 3, 'facts' => array() );
}
$GLOBALS['settings']                        = array( 'people_on_site' => true );
WPCPM_Student_Registration_Process::$answer = array( 503 => 'busy', 504 => 'failed' );
$GLOBALS['cli_user']                        = 3;
$cli_back_busy                              = cli_lines( 'setting', array( 'set', 'people_on_site', '0' ) );
unset( $GLOBALS['cli_user'] );
ck( 'setting set people_on_site 0 with an address held elsewhere at both askings: the change and the counts, the line of the email not sent, then the way back\'s busy sentence as the error; the freeze holding, the marker kept',
	array( $cli_back_busy, WPCPM_Student_Registration_Process::$told, WPCPM_People_Freeze::holds(), isset( get_option( 'wpcpm_people_switch_steps' )['back'] ), WPCPM_People::on_site() ),
	array(
		array( 'success: Changed people_on_site from on to off.', 'log: Accounts kept by this way back: 0.', 'log: Registrations put back to waiting: 2.', 'log: Registered already emails sent: 0.', 'log: 504: failed', 'error: 1 registration was being changed elsewhere at that moment, so the way back is not finished. A change that was cut short holds its place for five minutes at most. Run wp wpcredits setting set people_on_site off to finish it.' ),
		array( 503, 504, 503 ),
		true,
		true,
		false,
	) );
ck( 'people_switch --abandon then: refused, the way back to be finished first, exit 1, nothing undone',
	array( cli_people_switch( array(), array( 'abandon' => true ) ), $GLOBALS['cli_removed'] ),
	array( array( 'lines' => array( 'error: A way back was cut short and is not finished. Finish it with wp wpcredits setting set people_on_site off, then run this again.' ), 'exit' => 1, 'client' => 0, 'fill' => array(), 'by' => array( 1 => 5, 2 => 5, 3 => 3, 4 => 3, 5 => 3, 6 => 3, 7 => 3 ), 'rows' => array() ), array() ) );
ck( 'and setting set people_on_site off --dry-run says the earlier way back would be finished, writing nothing',
	cli_people( 'off', false, array( 'dry-run' => true ) ),
	array( array( 'log: Dry run: an earlier way back was cut short; it would be finished. Nothing was written.' ), false, 0, array() ) );
WPCPM_Student_Registration_Process::$answer = array();
$GLOBALS['options']['wpcpm_people_switch_steps'] = array();

// The lift's row refused: what the way back did is said, then why it stopped, in the way back's words.
cli_abandon_site();
foreach ( array( 3, 4, 5, 6, 7 ) as $cli_step ) {
	$GLOBALS['options']['wpcpm_people_switch_steps'][ $cli_step ] = array( 'at' => 1798416600 + $cli_step, 'by' => 3, 'facts' => array() );
}
$GLOBALS['settings']              = array( 'people_on_site' => true );
WPCPM_Institution_Audit::$refuse  = static function ( $entry ) { return 'people_frozen' === $entry['kind']; };
$GLOBALS['cli_user']              = 3;
$cli_lift_refused                 = cli_lines( 'setting', array( 'set', 'people_on_site', 'off' ) );
WPCPM_Institution_Audit::$refuse  = false;
unset( $GLOBALS['cli_user'] );
ck( 'setting set people_on_site off with the lift\'s row refused: the change, the counts and the email lines, then the error that the freeze was not lifted and the way back is not finished, with the command that finishes it; the freeze holding, the marker kept',
	array( $cli_lift_refused, WPCPM_People_Freeze::holds(), isset( get_option( 'wpcpm_people_switch_steps' )['back'] ), WPCPM_People::on_site() ),
	array(
		array( 'success: Changed people_on_site from on to off.', 'log: Accounts kept by this way back: 0.', 'log: Registrations put back to waiting: 2.', 'log: Registered already email sent: 1.', 'log: 504: failed', 'error: The freeze could not be lifted, because the change could not be written to the history, so the way back is not finished. Run wp wpcredits setting set people_on_site off to finish it.' ),
		true,
		true,
		false,
	) );
$GLOBALS['options']['wpcpm_people_switch_steps'] = array();

// The setting written off by hand after step 7: no way back's marker, so the command finishes it as a way back.
cli_abandon_site();
foreach ( array( 3, 4, 5, 6, 7 ) as $cli_step ) {
	$GLOBALS['options']['wpcpm_people_switch_steps'][ $cli_step ] = array( 'at' => 1798416600 + $cli_step, 'by' => 3, 'facts' => array() );
}
$cli_outside_before = $GLOBALS['options'];
ck( 'the setting written off by hand after step 7, then setting set people_on_site off --dry-run: it says the way back would be finished, and writes nothing',
	array( cli_people( 'off', false, array( 'dry-run' => true ) ), $GLOBALS['options'] === $cli_outside_before, WPCPM_Student_Registration_Process::$told ),
	array( array( array( 'log: Dry run: the setting was turned off outside the switch; the way back would be finished. Nothing was written.' ), false, 0, array() ), true, array() ) );
ck( '   then setting set people_on_site off: it finishes it and says so, then the two counts, the registered already count, the email not sent named by its post ID and the answer, and that the freeze is lifted; the way back\'s row and the lift\'s on the manager\'s ground, the setting never written',
	cli_people( 'off', false ),
	array(
		array( 'log: The setting was turned off outside the switch. The way back is finished now.', 'log: Accounts kept by this way back: 0.', 'log: Registrations put back to waiting: 2.', 'log: Registered already email sent: 1.', 'log: 504: failed', 'log: The freeze is lifted.', 'log: Run the students sync now, so that the schools\' rosters follow Airtable again.' ),
		false,
		0,
		array( array( 'people_moved', array( 'to' => 'airtable' ), 'manager' ), array( 'people_frozen', array( 'state' => 'off', 'until' => 1798423200, 'why' => 'back' ), 'manager' ) ),
	) );
ck( '   the two filed already asked of the sender, both registrations waiting, the freeze lifted, the sitting set aside; once more, already off',
	array( WPCPM_Student_Registration_Process::$told, array( $GLOBALS['cli_regs'][501]['state'], $GLOBALS['cli_regs'][502]['state'] ), WPCPM_People_Freeze::holds(), array_keys( (array) get_option( 'wpcpm_people_switch_steps', array() ) ), cli_people( 'off', false )[0] ),
	array( array( 503, 504 ), array( 'waiting', 'waiting' ), false, array( 'earlier' ), array( 'log: people_on_site is already off. Nothing was written.' ) ) );
$GLOBALS['options']['wpcpm_people_switch_steps'] = array();

cli_abandon_site();
$GLOBALS['options']['wpcpm_people_switch_steps'][7] = array( 'at' => 1798423500, 'by' => 3, 'facts' => array() );
$GLOBALS['settings']                                = array( 'people_on_site' => true );
ck( 'people_switch --abandon once step 7 is stamped: the error that the site keeps the record now, and nothing undone',
	array( cli_people_switch( array(), array( 'abandon' => true ) ), $GLOBALS['cli_removed'], WPCPM_People::on_site(), WPCPM_People_Freeze::holds() ),
	array( array( 'lines' => array( 'error: The site keeps the record now. To go back, untick the setting: see the way back.' ), 'exit' => 1, 'client' => 0, 'fill' => array(), 'by' => array( 1 => 5, 2 => 5, 7 => 3 ), 'rows' => array() ), array(), true, true ) );

// The sender answering an error: the line holds the registration's post ID and the error's code, never its sentence.
cli_abandon_site();
WPCPM_Student_Registration_Process::$answer = array( 504 => new WP_Error( 'wpcpm_sreg_state', 'Pădure Înaltă at padure@example.org is not waiting to be made into an enrollment.' ) );
$abandon_error = cli_people_switch( array(), array( 'abandon' => true ) );
ck( 'people_switch --abandon when the sender answers an error whose sentence names a person: the line is the post ID and the error\'s code alone, and the abandon ends',
	array( array_slice( $abandon_error['lines'], 2 ), $abandon_error['exit'], preg_grep( '/Pădure|example\.org|not waiting/u', $abandon_error['lines'] ) ),
	array( array( 'log: Registered already email sent: 1.', 'log: 504: wpcpm_sreg_state', 'log: The sitting was abandoned and the freeze is lifted.' ), 0, array() ) );

// An address held elsewhere at both askings: what this run did is printed, then the abandon's busy sentence as the error.
cli_abandon_site();
WPCPM_Student_Registration_Process::$answer = array( 503 => 'busy', 504 => 'failed' );
$abandon_busy = cli_people_switch( array(), array( 'abandon' => true ) );
ck( 'people_switch --abandon with one address held elsewhere at both askings: the three counts and the line of the email not sent, then the busy sentence as the error; asked twice, the steps kept, no row of the abandon',
	array( $abandon_busy['lines'], $abandon_busy['exit'], WPCPM_Student_Registration_Process::$told, array_keys( $abandon_busy['by'] ), array_column( $abandon_busy['rows'], 0 ) ),
	array(
		array( 'log: Enrollments removed: 2.', 'log: Registrations back to waiting: 2.', 'log: Registered already emails sent: 0.', 'log: 504: failed', 'error: 1 registration was being changed elsewhere at that moment, so the abandon is not finished. A change that was cut short holds its place for five minutes at most. Run the command again with --abandon to finish it.' ),
		1,
		array( 503, 504, 503 ),
		array( 1, 2 ),
		array( 'people_frozen' ),
	) );

// That abandon left its marker: the switch and its dry run print the refusal alone, with no Airtable step above it.
$abandon_begun = 'error: An abandon of this sitting was begun and is not finished. Run the command again with --abandon to finish it. Nothing was changed.';
$steps_begun   = get_option( 'wpcpm_people_switch_steps' );
$switch_waits  = cli_people_switch( array(), array( 'yes' => true ) );
$dry_waits     = cli_people_switch( array(), array( 'dry-run' => true ) );
ck( 'while an abandon that was begun is not finished, people_switch --yes and people_switch --dry-run each print that refusal alone: no Airtable step above it, nothing compared, no row, the steps as they were',
	array( $switch_waits['lines'], $switch_waits['exit'], $switch_waits['fill'], $switch_waits['rows'], $dry_waits['lines'], $dry_waits['exit'], $dry_waits['rows'], get_option( 'wpcpm_people_switch_steps' ) === $steps_begun, isset( $steps_begun['abandoning']['at'] ) ),
	array( array( $abandon_begun ), 1, array(), array(), array( $abandon_begun ), 1, array(), true, true ) );
// The address is free now, and the sender answers the one whose email was refused before as it does: told.
WPCPM_Student_Registration_Process::$answer = array( 504 => 'told' );
$abandon_then                               = cli_people_switch( array(), array( 'abandon' => true ) );
ck( 'the abandon run again then tells the one left and ends: its own counts, one email, no line for the one whose email was refused before',
	array( $abandon_then['lines'], $abandon_then['exit'], get_option( 'wpcpm_people_switch_steps', 'gone' ) ),
	array( array( 'log: Enrollments removed: 0.', 'log: Registrations back to waiting: 0.', 'log: Registered already email sent: 1.', 'log: The sitting was abandoned and the freeze is lifted.' ), 0, 'gone' ) );
$GLOBALS['cli_regs'] = array();

cli_people_switch_site();

$switch_unknown = 'error: The switch does not take %s. Its options are --dry-run, --yes, --abandon and --stop-after=<step>. Nothing was run.';
WPCPM_Settings::$connected = false;
ck( 'an option it does not take, or a word given to it, on a site without Airtable: that error, before any client is built, and nothing run',
	array( cli_people_switch( array(), array( 'yes' => true, 'force' => true ) ), cli_people_switch( array( 'now' ), array( 'yes' => true ) )['lines'], cli_people_switch( array(), array( 'stop_after' => '4' ) )['fill'] ),
	array( array( 'lines' => array( 'error: ' . sprintf( substr( $switch_unknown, 7 ), '--force' ) ), 'exit' => 1, 'client' => 0, 'fill' => array(), 'by' => array( 2 => 5, 3 => 5 ), 'rows' => array() ), array( sprintf( $switch_unknown, 'now' ) ), array() ) );
WPCPM_Settings::$connected = true;

cli_people_switch_site();
ck( '--stop-after off a rehearsal copy: the Airtable steps, then its sentence as the error, nothing run',
	cli_people_switch( array(), array( 'yes' => true, 'stop-after' => '4' ) ),
	array( 'lines' => array_merge( $switch_steps, array( 'error: --stop-after is for a rehearsal copy only, so nothing was run.' ) ), 'exit' => 1, 'client' => 1, 'fill' => array(), 'by' => array( 2 => 5, 3 => 5 ), 'rows' => array() ) );
WPCPM_Institutions_Move::$rehearsal = true;
$switch_four = cli_people_switch( array(), array( 'yes' => true, 'stop-after' => '4' ) );
WPCPM_Institutions_Move::$rehearsal = false;
ck( '--stop-after=4 on a rehearsal copy: steps through 4, exit 0, step 5 not run',
	array( array_slice( $switch_four['lines'], -2 ), $switch_four['exit'], array_keys( $switch_four['by'] ) ),
	array( array( 'log: Step 4, the views rebuilt: done.', 'log: Cleared: 0 accounts.' ), 0, array( 1, 2, 3, 4 ) ) );

// The record no longer frozen when the views are to be rebuilt: the refusal is the error alone, with no line to run again.
cli_people_switch_site();
unset( $GLOBALS['options'][ WPCPM_People_Freeze::OPT ] );
$switch_thawed = cli_people_switch( array(), array( 'yes' => true ) );
ck( 'the record not frozen without a break: step 4 refused, its sentence the error and nothing after it, exit 1',
	array( array_slice( $switch_thawed['lines'], -1 ), $switch_thawed['exit'], array_keys( $switch_thawed['by'] ) ),
	array( array( 'error: The record was not frozen without a break since the switch began, so the switch stopped before this step. Start over: wp wpcredits people_switch --abandon, then freeze the record and run the switch again.' ), 1, array( 1, 2, 3 ) ) );

$switch_doc = method_exists( 'WPCPM_CLI', 'people_switch' ) ? (string) ( new ReflectionMethod( 'WPCPM_CLI', 'people_switch' ) )->getDocComment() : '';
ck( 'its help names [--dry-run], [--abandon], [--yes] and [--stop-after=<step>], says the last is for a rehearsal copy, and its examples run people_switch',
	array( false !== strpos( $switch_doc, '[--dry-run]' ), false !== strpos( $switch_doc, '[--abandon]' ), false !== strpos( $switch_doc, '[--yes]' ), false !== strpos( $switch_doc, '[--stop-after=<step>]' ), false !== strpos( $switch_doc, 'rehearsal copy' ), false !== strpos( $switch_doc, '--user' ), preg_match_all( '/^\s*\*\s{5}(wp wpcredits .+)$/m', $switch_doc, $switch_examples ) ? $switch_examples[1] : array() ),
	array( true, true, true, true, true, true, array( 'wp wpcredits people_switch --dry-run', 'wp wpcredits people_switch --yes --user=<login>', 'wp wpcredits people_switch --abandon --user=<login>' ) ) );
ck( 'the help of --abandon says what it undoes, that it lifts the freeze, the one email it sends, and that with --dry-run nothing is abandoned and it says what an abandon would do',
	1 === preg_match( '/\[--abandon\]\s+\*\s+: [^\[]*undoes[^\[]*lifts the freeze[^\[]*registered already email[^\[]*--dry-run[^\[]*nothing is abandoned[^\[]*what an abandon would do/s', $switch_doc ),
	true );

$GLOBALS['users']    = array();
$GLOBALS['options']  = array();
$GLOBALS['settings'] = array();



echo "\n=== wp wpcredits people_kept ===\n";

/** Run people_kept as WP-CLI would: its lines and its exit code. */
function cli_people_kept( array $assoc ) {
	WP_CLI::$lines = array();
	$exit          = 0;

	try {
		if ( method_exists( 'WPCPM_CLI', 'people_kept' ) ) {
			( new WPCPM_CLI() )->people_kept( array(), $assoc );
		} else {
			WP_CLI::$lines = array( 'no people_kept command' );
		}
	} catch ( ExitSignal $e ) {
		unset( $e );
		$exit = 1;
	}

	return array( WP_CLI::$lines, $exit );
}

$GLOBALS['cli_umeta']     = array();
$GLOBALS['kept_accounts'] = array( 70, 71, 72 );
foreach ( array( 70 => 'student-seventy', 71 => 'mentor-seventyone', 72 => 'student-seventytwo' ) as $kept_id => $kept_login ) {
	$GLOBALS['accounts'][ $kept_id ] = new WP_User( $kept_id, $kept_login, 'Kept ' . $kept_id );
	$GLOBALS['accounts'][ $kept_id ]->user_email = $kept_login . '@example.org';
}
$kept_list = cli_people_kept( array() );
ck( 'people_kept: one account ID a line, then how many; exit 0', $kept_list, array( array( 'log: 70', 'log: 71', 'log: 72', 'log: Kept accounts: 3.' ), 0 ) );
$kept_preview = cli_people_kept( array( 'clear' => true ) );
ck( 'people_kept --clear without --yes: what it would do, and nothing cleared',
	array( $kept_preview, $GLOBALS['cli_umeta'] ),
	array( array( array( 'log: This clears the stamp of every kept account, so the next sync may take a role away. Run it again with --yes.' ), 0 ), array() ) );
$kept_cleared = cli_people_kept( array( 'clear' => true, 'yes' => true ) );
ck( 'people_kept --clear --yes: each ID it cleared, then how many; the stamps deleted',
	array( $kept_cleared, $GLOBALS['cli_umeta'] ),
	array( array( array( 'log: 70', 'log: 71', 'log: 72', 'log: Stamps cleared: 3.' ), 0 ), array( array( 'delete', 70, 'wpcpm_people_kept' ), array( 'delete', 71, 'wpcpm_people_kept' ), array( 'delete', 72, 'wpcpm_people_kept' ) ) ) );
ck( 'and then none is kept', cli_people_kept( array() ), array( array( 'log: No account is kept.' ), 0 ) );
ck( 'no line of the three names a login or an address', preg_grep( '/seventy|example\.org/', array_merge( $kept_list[0], $kept_preview[0], $kept_cleared[0] ) ), array() );
$GLOBALS['cli_umeta']     = array();
$GLOBALS['kept_accounts'] = array( 72 );
ck( 'one account: the singular, through _n()', array( cli_people_kept( array() )[0], cli_people_kept( array( 'clear' => true, 'yes' => true ) )[0] ), array( array( 'log: 72', 'log: Kept account: 1.' ), array( 'log: 72', 'log: Stamp cleared: 1.' ) ) );
$wrapper_doc = method_exists( 'WPCPM_CLI', 'people_kept' ) ? ( new ReflectionMethod( 'WPCPM_CLI', 'people_kept' ) )->getDocComment() : '';
ck( 'the wrapper\'s docblock names [--clear] and [--yes]', array( false !== strpos( (string) $wrapper_doc, '[--clear]' ), false !== strpos( (string) $wrapper_doc, '[--yes]' ) ), array( true, true ) );
unset( $GLOBALS['kept_accounts'] );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILURE(S)', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
