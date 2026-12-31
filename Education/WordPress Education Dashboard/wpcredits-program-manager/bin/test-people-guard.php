<?php
/**
 * WPCPM_People_Guard: whether the students' and mentors' record may move to the site (design 8.3).
 *
 * - The twelve conditions in their order (what is owed asked right after the freeze), the first that refuses
 *   answered, each sentence letter for letter; each refuses what it cannot read.
 * - A dry run before the freeze judges the report, the history and the tracks on the newest fills; a rehearsal copy
 *   is not asked for the screenshots.
 * - `judge()` and `all()` read their argument alone: while they run no stand-in records a call.
 * - `facts()` reads the site through stand-ins of every reader it asks, each call kept: the fills and the freeze for
 *   changed, the report and the enrollments and copies for blocking, the debts, the history import and the
 *   files, the track logs, the email states and the list view, the certificate codes and the privacy tools.
 * - The classes of the other stream are stood in only when they are not loaded; the certificate codes, the privacy
 *   tools and the history import's `last_run()` are left out in a second process of this suite (`bare`), so each
 *   condition is seen refusing while its class is not there.
 * - `WPCPM_People::may_turn_on()` is `judge( facts() )`, and nothing else in the plugin reaches the guard.
 *
 * Run from the plugin root:  php bin/test-people-guard.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );

$bare = isset( $argv[1] ) && 'bare' === $argv[1];

class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $code = '', $message = '', $data = null ) { $this->code = $code; $this->message = $message; $this->data = $data; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $t ) { return $t instanceof WP_Error; }
class WP_User {
	public $ID = 0;
	public function __construct( $id ) { $this->ID = (int) $id; }
}
class WP_Post {
	public $ID; public $post_date_gmt; public $post_modified_gmt; public $post_status = 'publish';
	public function __construct( array $a ) { foreach ( $a as $k => $v ) { $this->$k = $v; } }
}

function __( $t, $d = null ) { return $t; }
function _n( $single, $plural, $n, $d = null ) { return 1 === (int) $n ? $single : $plural; }
function absint( $n ) { return abs( (int) $n ); }
// Core's list joining in English: "A", "A and B", "A, B, and C".
function wp_sprintf_l( $pattern, $args ) { $args = array_values( (array) $args ); if ( count( $args ) < 2 ) { return implode( '', $args ); } $last = array_pop( $args ); return implode( ', ', $args ) . ( count( $args ) > 1 ? ', and ' : ' and ' ) . $last; }

/**
 * Every read of the site, kept: the purity check reads the list.
 *
 * @param string $what The reader and what it was asked.
 */
function rec( $what ) {
	$GLOBALS['calls'][] = $what;
}
$GLOBALS['calls'] = array();

// The site, as the stand-ins read it; `site()` sets one where every condition is met.
$GLOBALS['S'] = array();

function get_option( $k, $d = false ) { rec( 'get_option:' . $k ); return array_key_exists( $k, $GLOBALS['S']['opts'] ) ? $GLOBALS['S']['opts'][ $k ] : $d; }
function get_post( $id ) { rec( 'get_post:' . $id ); return isset( $GLOBALS['S']['posts'][ (int) $id ] ) ? $GLOBALS['S']['posts'][ (int) $id ] : null; }
function apply_filters( $hook, $value ) { rec( 'apply_filters:' . $hook ); return isset( $GLOBALS['S']['filters'][ $hook ] ) ? $GLOBALS['S']['filters'][ $hook ] : $value; }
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

/** The institutions' index, as far as institutions reads it. */
class WPCPM_Institutions_Index {
	public static function on_site() { rec( 'institutions:on_site' ); return $GLOBALS['S']['institutions']; }
}
/** The two syncs: whether each runs, and the copies the students sync keeps. */
class WPCPM_Students_Sync {
	public static function is_running() { rec( 'students:is_running' ); return $GLOBALS['S']['running']['students']; }
	public static function record_copy_user( $record_id ) {
		rec( 'students:record_copy_user:' . $record_id );
		return isset( $GLOBALS['S']['copy_users'][ $record_id ] ) ? new WP_User( $GLOBALS['S']['copy_users'][ $record_id ] ) : null;
	}
	public static function program_copy( $user_id ) { rec( 'students:program_copy:' . $user_id ); return isset( $GLOBALS['S']['copies'][ (int) $user_id ] ) ? $GLOBALS['S']['copies'][ (int) $user_id ] : array(); }
}
class WPCPM_Mentors_Sync {
	public static function is_running() { rec( 'mentors:is_running' ); return $GLOBALS['S']['running']['mentors']; }
}
/** The fill's runs, newest first, as `runs()` answers them. */
class WPCPM_People_Fill {
	public static function runs() { rec( 'fill:runs' ); return $GLOBALS['S']['runs']; }
}
/** The stored report of differences. */
class WPCPM_People_Parity {
	public static function read() { rec( 'parity:read' ); return $GLOBALS['S']['report']; }
	public static function blocking( $report = null ) { rec( 'parity:blocking' ); return array_values( array_filter( $report['problems'] ?? array(), static function ( $r ) { return ! empty( $r['blocks'] ); } ) ); }
	public static function good_to_know( $report = null ) { rec( 'parity:good_to_know' ); return array_values( array_filter( $report['problems'] ?? array(), static function ( $r ) { return empty( $r['blocks'] ); } ) ); }
}
/** The enrollments, by key; the constants the real states class names. */
class WPCPM_Enrollments {
	const META_REASON      = '_wpcpm_enr_reason';
	const META_CLOSED_FROM = '_wpcpm_enr_closed_from';
	const META_CURRENT     = '_wpcpm_enr_current';
	const META_STATE       = '_wpcpm_enr_state';
	public static function find_by_key( $key, $with_removed = false ) { rec( 'enrollments:find_by_key:' . $key ); return isset( $GLOBALS['S']['enrollments'][ $key ] ) ? $GLOBALS['S']['enrollments'][ $key ]['post_id'] : 0; }
	public static function get( $post_id ) {
		rec( 'enrollments:get:' . $post_id );
		foreach ( $GLOBALS['S']['enrollments'] as $row ) {
			if ( $row['post_id'] === (int) $post_id ) {
				return $row;
			}
		}
		return null;
	}
}
/** The live tracks, status => row, and the program's names. */
class WPCPM_Tracks {
	public static function live() { rec( 'tracks:live' ); return $GLOBALS['S']['live']; }
}
class WPCPM_Program {
	public static function labels() { rec( 'program:labels' ); return $GLOBALS['S']['labels']; }
}
class WPCPM_Track_Store {
	public static function log_entries( $post_id ) { rec( 'track_store:log_entries:' . $post_id ); return isset( $GLOBALS['S']['logs'][ (int) $post_id ] ) ? $GLOBALS['S']['logs'][ (int) $post_id ] : array(); }
}
/** The files the fill listed, per column. */
class WPCPM_People_Files {
	public static function progress() { rec( 'files:progress' ); return $GLOBALS['S']['files']; }
	public static function may_fetch() { rec( 'files:may_fetch' ); return ! $GLOBALS['S']['rehearsal']; }
}
/** Emails and the catalog's names. */
class WPCPM_Mail_Templates {
	const STATE_SHIPPED   = 'shipped';
	const STATE_EDITED    = 'edited';
	const STATE_CHANGED   = 'changed';
	const STATE_SET_ASIDE = 'set-aside';
	public static function state( $id ) {
		rec( 'mail:state:' . $id );
		return array( 'state' => isset( $GLOBALS['S']['mail'][ $id ] ) ? $GLOBALS['S']['mail'][ $id ] : self::STATE_SHIPPED, 'reason' => '', 'by' => 0, 'at' => 0 );
	}
	public static function saved_at( $id ) {
		rec( 'mail:saved_at:' . $id );
		return isset( $GLOBALS['S']['mail_saved'][ $id ] ) ? $GLOBALS['S']['mail_saved'][ $id ] : 0;
	}
}
class WPCPM_Mail_Catalog {
	public static function label( $id ) { rec( 'catalog:label:' . $id ); return isset( $GLOBALS['S']['mail_labels'][ $id ] ) ? $GLOBALS['S']['mail_labels'][ $id ] : 'Other email'; }
}
/** The list view of the record. */
class WPCPM_People_Views {
	public static function list_view() { rec( 'views:list_view' ); return array( 'built' => 1, 'enrollments' => $GLOBALS['S']['list'], 'mentors' => array() ); }

	public static function account_keys_for( $user_id, $profiles = true ) {
		return array();
	}
}
/** What the site can owe Airtable. */
class WPCPM_Student_Registration {
	const STATE_WAITING = 'waiting';
	const STATE_FAILED  = 'failed';
	public static function in_states( array $states, $limit = 0, $order = 'DESC', $without = '' ) {
		rec( 'registration:in_states:' . implode( ',', $states ) );
		$out = array();
		foreach ( $GLOBALS['S']['registrations'] as $id => $row ) {
			if ( in_array( $row[0], $states, true ) ) {
				$out[] = new WP_Post( array( 'ID' => $id, 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $row[1] ) ) );
			}
		}
		return $out;
	}
	/** A registration's answers: the third part of its row, when a check gives one. */
	public static function fields_of( WP_Post $post ) {
		rec( 'registration:fields_of:' . $post->ID );
		return isset( $GLOBALS['S']['registrations'][ $post->ID ][2] ) ? $GLOBALS['S']['registrations'][ $post->ID ][2] : array();
	}
	public static function __callStatic( $name, $args ) { rec( 'registration:' . $name ); return 0; }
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
// The history import of release 1, and the classes of the other stream, stood in whole only where they are not
// loaded: the main process gives the import its `last_run()`; the bare one leaves it out, and the other two too.
if ( ! class_exists( 'WPCPM_People_Move' ) ) {
	if ( $bare ) {
		class WPCPM_People_Move {
			public static function plan( array $read ) { rec( 'move:plan' ); return array(); }
		}
	} else {
		class WPCPM_People_Move {
			public static function last_run() { rec( 'move:last_run' ); return $GLOBALS['S']['last_run']; }
		}
	}
}
if ( ! $bare && ! class_exists( 'WPCPM_Certificate_Codes' ) ) {
	class WPCPM_Certificate_Codes {
		public static function missing() { rec( 'codes:missing' ); return $GLOBALS['S']['missing']; }
		public static function unruled() { rec( 'codes:unruled' ); return $GLOBALS['S']['unruled']; }
	}
}
if ( ! $bare && ! class_exists( 'WPCPM_People_Privacy' ) ) {
	class WPCPM_People_Privacy {
		const ID = 'wpcpm-people';

		public static function erasing( $post_id = 0 ) {
			return false;
		}
	}
}

require_once __DIR__ . '/../includes/modules/class-wpcpm-enrollment-states.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-freeze.php';
$guard_file = __DIR__ . '/../includes/modules/class-wpcpm-people-guard.php';
if ( file_exists( $guard_file ) ) {
	require_once $guard_file;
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

// Monday 28 December 2026: the freeze began at 00:05 UTC; two fills of both groups ran after it, then the import.
const FROZE = 1798416300;
const OLDER = FROZE + 600;
const NEWER = FROZE + 1800;

const P = 'The students\' and mentors\' record was not moved: ';

// The history's sentence when the import is behind the fill, and the report's when the last fill did not build it.
const HISTORY = P . 'the history is not current. Run wp wpcredits people_import --since-last, then run the command again.';
const STALE   = P . 'the report of differences was not built by the last fill. Run wp wpcredits people_fill twice and this command again.';

/** A complete fill of both groups. */
function run( $started, array $extra = array() ) {
	return array_merge( array( 'started' => $started, 'finished' => $started + 300, 'groups' => array( 'students', 'mentors' ), 'complete' => true, 'short' => array(), 'written' => 0, 'unchanged' => 120, 'error' => '', 'skipped' => false ), $extra );
}

/** A site where every condition is met. */
function site() {
	$GLOBALS['S'] = array(
		'institutions'  => true,
		'running'       => array( 'students' => false, 'mentors' => false ),
		'opts'          => array(
			'wpcpm_people_freeze'        => array( 'since' => FROZE, 'until' => FROZE + 7140, 'by' => 1, 'moved' => 0 ),
			'wp_page_for_privacy_policy' => 50,
			'wpcpm_people_tools_since'   => FROZE - 10 * DAY_IN_SECONDS,
		),
		'posts'         => array( 50 => new WP_Post( array( 'ID' => 50, 'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', FROZE - DAY_IN_SECONDS ) ) ) ),
		'filters'       => array( 'wp_privacy_personal_data_exporters' => array( 'wpcpm-people' => array( 'exporter_friendly_name' => 'Students' ) ) ),
		'runs'          => array( run( NEWER ), run( OLDER, array( 'written' => 4 ) ) ),
		'report'        => array( 'fill' => run( NEWER ), 'problems' => array() ),
		'enrollments'   => array(),
		'copy_users'    => array(),
		'copies'        => array(),
		'live'          => array(
			'In Sensei'  => array( 'key' => 'trackA', 'label' => 'Track A', 'post' => 7 ),
			'Design Way' => array( 'key' => 'trackB', 'label' => 'Track B', 'post' => 8 ),
		),
		'labels'        => array( 'In Sensei' => 'Pădure Înaltă', 'Design Way' => 'Źdźbło Łąkowe' ),
		'logs'          => array(
			7 => array( array( 'at' => FROZE - 5 * DAY_IN_SECONDS, 'by' => 1, 'did' => 'publish' ), array( 'at' => FROZE - DAY_IN_SECONDS, 'by' => 1, 'did' => 'save' ) ),
			8 => array( array( 'at' => FROZE - 9 * DAY_IN_SECONDS, 'by' => 1, 'did' => 'publish' ) ),
		),
		'rehearsal'     => false,
		'files'         => array( 'Screenshot' => array( 'listed' => 3, 'stored' => 3, 'failed' => array() ), 'Certificate' => array( 'listed' => 0, 'stored' => 0, 'failed' => array() ) ),
		'last_run'      => array( 'started' => NEWER + 400, 'finished' => NEWER + 900 ),
		'mail'          => array(
			'enrollment-not-moving-forward' => 'edited',
			'enrollment-dropped-out'        => 'edited',
			'enrollment-withdrawn'          => 'changed',
			'enrollment-certificate'        => 'edited',
			'enrollment-registered'         => 'edited',
			'enrollment-welcome-trackA'     => 'edited',
		),
		'mail_saved'    => array(),
		'mail_labels'   => array(
			'enrollment-not-moving-forward' => 'Not continuing, to the student',
			'enrollment-dropped-out'        => 'Dropped out, to the student',
			'enrollment-withdrawn'          => 'Withdrawal, to the student',
			'enrollment-certificate'        => 'Certificate, to the student',
			'enrollment-registered'         => 'New student registered, to Administrators',
			'enrollment-welcome-trackA'     => 'Track welcome: Pădure Înaltă, to the student',
			'enrollment-welcome-trackB'     => 'Track welcome: Źdźbło Łąkowe, to the student',
		),
		'list'          => array(
			'enr-A1' => array( 'key' => 'enr-A1', 'track' => 'trackA', 'state' => 'enrolled' ),
			'enr-A2' => array( 'key' => 'enr-A2', 'track' => 'trackA', 'state' => 'paused' ),
			'enr-B1' => array( 'key' => 'enr-B1', 'track' => 'trackB', 'state' => 'graduated' ),
		),
		'registrations' => array(),
		'pending'       => array(),
		'owing'         => array(),
		'batches'       => array( 90 => 'done' ),
		'missing'       => array(),
		'unruled'       => array(),
	);
}

/** Facts written by hand where every condition is met. */
function passing() {
	return array(
		'institutions' => array( 'on' => true ),
		'frozen'       => array( 'holds' => true ),
		'sync'         => array( 'students' => false, 'mentors' => false ),
		'changed'      => array(
			'since'    => FROZE,
			'runs'     => array( run( NEWER ), run( OLDER, array( 'written' => 4 ) ) ),
			'compared' => array( 'complete' => true, 'changed' => array(), 'new' => array(), 'gone' => array() ),
		),
		'blocking'     => array( 'report' => array( 'started' => NEWER, 'blocking' => 0 ), 'gone' => array( 'graduated', '' ), 'no_enrollment' => array( 'graduated' ) ),
		'owed'         => array( 'registrations' => 0, 'mentor_rows' => 0, 'graduations' => 0, 'batches' => 0 ),
		'history'      => array( 'last_run' => NEWER + 900, 'listed' => 3, 'stored' => 3, 'rehearsal' => false ),
		'confirmed'    => array( 'yes' => true ),
		'tracks'       => array( array( 'label' => 'Pădure Înaltă', 'published' => FROZE - DAY_IN_SECONDS ), array( 'label' => 'Źdźbło Łąkowe', 'published' => 0 ) ),
		'emails'       => array( array( 'id' => 'enrollment-registered', 'label' => 'New student registered, to Administrators', 'state' => 'edited' ), array( 'id' => 'enrollment-welcome-trackA', 'label' => 'Track welcome: Pădure Înaltă, to the student', 'state' => 'changed' ) ),
		'codes'        => array( 'loaded' => true, 'missing' => array(), 'unruled' => array(), 'live' => array( 'Pădure Înaltă', 'Źdźbło Łąkowe' ) ),
		'privacy'      => array( 'loaded' => true, 'registered' => true, 'published' => true, 'modified' => FROZE - DAY_IN_SECONDS, 'since' => FROZE - 10 * DAY_IN_SECONDS ),
	);
}

/** An answer as its code and sentence, or true. */
function said( $answer ) {
	return $answer instanceof WP_Error ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer;
}

/** The guard's answer on the site as the stand-ins hold it. */
function on_site( array $options = array( 'yes' => true, 'compared' => array( 'complete' => true, 'changed' => array(), 'new' => array(), 'gone' => array() ) ) ) {
	return said( WPCPM_People_Guard::judge( WPCPM_People_Guard::facts( $options ) ) );
}

$loaded = class_exists( 'WPCPM_People_Guard' );
ck( 'the class is there', $loaded, true );
if ( ! $loaded ) {
	echo "\n$fail of $checks checks FAILED\n";
	exit( 1 );
}

$sentences = array(
	'institutions' => P . 'the institutions\' record is still Airtable\'s. Move it first, then run the command again.',
	'frozen'       => P . 'the record is not frozen. Run wp wpcredits people_freeze on first.',
	'sync'         => P . 'a students or mentors sync is running. Wait until it finishes, then run the command again.',
	'changed'      => P . 'a row changed in Airtable after the last fill. Find it in Settings, on Site checks, then run wp wpcredits people_fill twice and this command again.',
	'blocking'     => P . 'the report of differences has 2 rows that block the move. Read them on the Administrator Dashboard, in Settings, on Site checks, then run the command again.',
	'owed'         => P . 'the site owed Airtable 3 registrations, 1 mentor row, 1 graduation, and 1 school import when the freeze began. Run wp wpcredits people_freeze off, settle them as wp wpcredits people_owed says, and start the sitting again.',
	'history'      => P . '2 screenshots are not stored. Run wp wpcredits people_fill for the screenshots, then wp wpcredits people_import --since-last, then run the command again.',
	'confirmed'    => P . 'the Airtable steps of the day are not confirmed. Read the list above, and run the command again with --yes once each is done.',
	'tracks'       => P . 'the track Źdźbło Łąkowe was published after the last fill. Run wp wpcredits people_fill, then run the command again.',
	'emails'       => P . 'New student registered, to Administrators has not been read and saved under Emails on the Administrator Dashboard, so it would go out with its shipped words. Save it there, then run the command again.',
	'codes'        => P . 'the certificate code of Pădure Înaltă is not typed in. Type it with wp wpcredits certificate_code, then run the command again.',
	'privacy'      => P . 'the Privacy Notice has not been updated since the site began keeping students\' records. Update it, then run the command again.',
);

/** The passing facts with one condition's entry broken, as its refusal above says. */
function broken( $condition ) {
	$f = passing();
	switch ( $condition ) {
		case 'institutions': $f['institutions']['on'] = false; break;
		case 'frozen': $f['frozen']['holds'] = false; break;
		case 'sync': $f['sync']['mentors'] = true; break;
		case 'changed': $f['changed']['compared']['changed'] = array( 'recSTU0000000001A' ); break;
		case 'blocking': $f['blocking']['report']['blocking'] = 2; break;
		case 'owed': $f['owed'] = array( 'registrations' => 3, 'mentor_rows' => 1, 'graduations' => 1, 'batches' => 1 ); break;
		case 'history': $f['history']['stored'] = 1; break;
		case 'confirmed': $f['confirmed']['yes'] = false; break;
		case 'tracks': $f['tracks'][1]['published'] = NEWER + 1; break;
		case 'emails': $f['emails'][0]['state'] = 'shipped'; break;
		case 'codes': $f['codes']['missing'] = array( 'Pădure Înaltă' ); break;
		case 'privacy': $f['privacy']['modified'] = FROZE - 20 * DAY_IN_SECONDS; break;
	}
	return $f;
}

if ( $bare ) {
	echo "\n=== Without the classes of the other stream, and without last_run() ===\n";
	site();
	ck( 'the three are not loaded here, and the import has no last_run()', array( class_exists( 'WPCPM_Certificate_Codes' ), class_exists( 'WPCPM_People_Privacy' ), is_callable( array( 'WPCPM_People_Move', 'last_run' ) ) ), array( false, false, false ) );
	$all = WPCPM_People_Guard::all( WPCPM_People_Guard::facts( array( 'yes' => true, 'compared' => array( 'complete' => true, 'changed' => array(), 'new' => array(), 'gone' => array() ) ) ) );
	ck( 'history refuses while last_run() cannot be asked, every file stored: the history\'s sentence', said( $all['history'] ), array( 'wpcpm_guard_history', HISTORY ) );
	$GLOBALS['S']['files']['Screenshot'] = array( 'listed' => 3, 'stored' => 1, 'failed' => array() );
	ck( 'and the history\'s sentence still, with screenshots not stored: the import cannot be asked, so it is the first cause', said( WPCPM_People_Guard::all( WPCPM_People_Guard::facts( array() ) )['history'] ), array( 'wpcpm_guard_history', HISTORY ) );
	site();
	ck( 'codes refuses while the certificate codes are not loaded, naming every live track joined as a list', said( $all['codes'] ), array( 'wpcpm_guard_codes', P . 'the certificate code of Pădure Înaltă and Źdźbło Łąkowe is not typed in. Type it with wp wpcredits certificate_code, then run the command again.' ) );
	ck( 'privacy refuses while the privacy tools are not loaded', said( $all['privacy'] ), array( 'wpcpm_guard_privacy', $sentences['privacy'] ) );
	ck( 'and every other condition is met', array_keys( array_filter( $all, static function ( $a ) { return true !== $a; } ) ), array( 'history', 'codes', 'privacy' ) );
	ck( 'the first refusal is history', said( WPCPM_People_Guard::judge( WPCPM_People_Guard::facts( array( 'yes' => true, 'compared' => array( 'complete' => true, 'changed' => array(), 'new' => array(), 'gone' => array() ) ) ) ) )[0], 'wpcpm_guard_history' );
	ck( 'nothing of the import was called but what it has', in_array( 'move:plan', $GLOBALS['calls'], true ), false );
	echo "\n" . ( 0 === $fail ? "ALL PASS ($checks checks)" : "$fail of $checks checks FAILED" ) . "\n";
	exit( 0 === $fail ? 0 : 1 );
}

echo "\n=== The conditions and a passing site ===\n";
ck( 'the twelve conditions, what is owed asked right after the freeze', WPCPM_People_Guard::CONDITIONS, array( 'institutions', 'frozen', 'owed', 'sync', 'changed', 'blocking', 'history', 'confirmed', 'tracks', 'emails', 'codes', 'privacy' ) );
ck( 'facts that meet every condition: judge() answers true', WPCPM_People_Guard::judge( passing() ), true );
ck( 'and all() answers twelve true, in order', WPCPM_People_Guard::all( passing() ), array_fill_keys( WPCPM_People_Guard::CONDITIONS, true ) );
site();
ck( 'a site that meets every condition: judge( facts() ) answers true', on_site(), true );
ck( 'facts() answers one entry for each condition, in order', array_keys( WPCPM_People_Guard::facts( array() ) ), WPCPM_People_Guard::CONDITIONS );

echo "\n=== Each condition, broken alone ===\n";
foreach ( WPCPM_People_Guard::CONDITIONS as $n => $condition ) {
	ck( ( $n + 1 ) . '. ' . $condition . ': its code and its whole sentence', said( WPCPM_People_Guard::judge( broken( $condition ) ) ), array( 'wpcpm_guard_' . $condition, $sentences[ $condition ] ) );
}
$two = passing();
$two['sync']['students'] = true;
$two['tracks'][0]['published'] = NEWER + 60;
ck( 'sync and tracks both broken: judge() answers the first, the sync', said( WPCPM_People_Guard::judge( $two ) )[0], 'wpcpm_guard_sync' );
$all = WPCPM_People_Guard::all( $two );
$owed_first = broken( 'owed' );
$owed_first['changed']['compared']['changed'] = array( 'recSTU0000000001A' );
ck( 'what is owed and changed both broken: judge() answers what is owed', said( WPCPM_People_Guard::judge( $owed_first ) )[0], 'wpcpm_guard_owed' );
ck( 'and all() names both, with the track first published after the fill', array( said( $all['sync'] ), said( $all['tracks'] ), count( array_filter( $all, static function ( $a ) { return true === $a; } ) ) ), array( array( 'wpcpm_guard_sync', $sentences['sync'] ), array( 'wpcpm_guard_tracks', P . 'the track Pădure Înaltă was published after the last fill. Run wp wpcredits people_fill, then run the command again.' ), 10 ) );

echo "\n=== changed: the fills since the freeze, and the comparing fill ===\n";
$code = static function ( array $facts ) {
	$answer = WPCPM_People_Guard::judge( $facts );
	return $answer instanceof WP_Error ? $answer->get_error_code() : $answer;
};
$f = passing();
$f['changed']['runs'] = array( run( NEWER ) );
ck( 'one complete fill of both groups since the freeze refuses', $code( $f ), 'wpcpm_guard_changed' );
$f = passing();
$f['changed']['runs'][0]['written'] = 1;
ck( 'two, the newer one having written a row, refuse', $code( $f ), 'wpcpm_guard_changed' );
$f = passing();
$f['changed']['runs'][1]['groups'] = array( 'students' );
ck( 'a fill of the students group alone does not count', $code( $f ), 'wpcpm_guard_changed' );
$f = passing();
$f['changed']['runs'][1]['started'] = FROZE - 60;
ck( 'a fill started before the freeze does not count', $code( $f ), 'wpcpm_guard_changed' );
$f = passing();
$f['changed']['runs'][1]['complete'] = false;
ck( 'nor one not complete', $code( $f ), 'wpcpm_guard_changed' );
$f = passing();
$f['changed']['runs'][1]['skipped'] = true;
ck( 'nor one skipped', $code( $f ), 'wpcpm_guard_changed' );
$f = passing();
$f['changed']['runs'][] = run( FROZE + 100, array( 'written' => 9 ) );
ck( 'a third, older one, is not read: the two newest count', $code( $f ), true );
$f = passing();
$f['changed']['since'] = 0;
ck( 'no fill counts while the record is not frozen', $code( $f ), 'wpcpm_guard_changed' );
$f = passing();
$f['changed']['compared']['complete'] = false;
ck( 'a comparing fill that was not complete refuses', $code( $f ), 'wpcpm_guard_changed' );
$f = passing();
$f['changed']['compared']['new'] = array( 'recSTU0000000002B' );
ck( 'one that found a new row refuses', $code( $f ), 'wpcpm_guard_changed' );
$f = passing();
unset( $f['changed']['compared']['new'] );
ck( 'one whose answer lacks new refuses', $code( $f ), 'wpcpm_guard_changed' );
$f = passing();
unset( $f['changed']['compared']['changed'] );
ck( 'and one that lacks changed', $code( $f ), 'wpcpm_guard_changed' );
$f = passing();
array_unshift( $f['changed']['runs'], run( NEWER + 600, array( 'complete' => false, 'error' => 'Airtable answered 503.', 'written' => 5 ) ) );
ck( 'a newer fill of both groups that stopped after writing rows refuses, with changed\'s sentence', said( WPCPM_People_Guard::judge( $f ) ), array( 'wpcpm_guard_changed', $sentences['changed'] ) );
$f = passing();
array_unshift( $f['changed']['runs'], run( NEWER + 600, array( 'complete' => false, 'skipped' => true ) ) );
ck( 'a newer one skipped is not read', $code( $f ), true );
$f = passing();
array_unshift( $f['changed']['runs'], run( NEWER + 600, array( 'complete' => false, 'groups' => array( 'mentors' ), 'written' => 2 ) ) );
ck( 'nor a newer one of the mentors alone', $code( $f ), true );
$f = passing();
$f['changed']['compared']['gone'] = array( 'recSTU0000000003C' );
ck( 'one row gone alone passes: it is blocking\'s', $code( $f ), true );
$f = passing();
unset( $f['changed']['compared'] );
ck( 'with no comparing fill, judge() refuses', said( WPCPM_People_Guard::judge( $f ) ), array( 'wpcpm_guard_changed', $sentences['changed'] ) );
$all = WPCPM_People_Guard::all( $f );
ck( 'and all() judges the fills alone: true, marked compared false after the twelve', array( $all['changed'], $all['compared'], array_slice( array_keys( $all ), 0, 12 ), count( $all ) ), array( true, false, WPCPM_People_Guard::CONDITIONS, 13 ) );
$f['changed']['runs'] = array( run( NEWER ) );
$all = WPCPM_People_Guard::all( $f );
ck( 'the fills alone refusing: the refusal carries the data compared false', array( said( $all['changed'] ), $all['changed']->get_error_data(), $all['compared'] ), array( array( 'wpcpm_guard_changed', $sentences['changed'] ), array( 'compared' => false ), false ) );
site();
unset( $GLOBALS['S']['opts']['wpcpm_people_freeze'] );
$GLOBALS['S']['runs']     = array( run( FROZE - DAY_IN_SECONDS + 600 ), run( FROZE - DAY_IN_SECONDS ) );
$GLOBALS['S']['report']   = array( 'fill' => run( FROZE - DAY_IN_SECONDS + 600 ), 'problems' => array() );
$GLOBALS['S']['last_run'] = array( 'started' => FROZE - DAY_IN_SECONDS + 1200, 'finished' => FROZE - DAY_IN_SECONDS + 1500 );
$all = WPCPM_People_Guard::all( WPCPM_People_Guard::facts( array( 'yes' => true ) ) );
ck( 'a dry run before the freeze, two fills of yesterday: the report, the history and the tracks are judged on them, the freeze and changed refuse', array( $all['blocking'], $all['history'], $all['tracks'], said( $all['frozen'] )[0], said( $all['changed'] )[0] ), array( true, true, true, 'wpcpm_guard_frozen', 'wpcpm_guard_changed' ) );
ck( 'and judge() answers the freeze', on_site()[0], 'wpcpm_guard_frozen' );
$GLOBALS['S']['logs'][7][] = array( 'at' => FROZE - DAY_IN_SECONDS + 700, 'by' => 1, 'did' => 'publish' );
ck( 'a track published after yesterday\'s newer fill is still named', said( WPCPM_People_Guard::all( WPCPM_People_Guard::facts( array() ) )['tracks'] )[0], 'wpcpm_guard_tracks' );
site();
$GLOBALS['S']['runs'] = array( run( NEWER ), run( FROZE + 300, array( 'groups' => array( 'mentors' ) ) ), run( FROZE - 900 ) );
ck( 'read from the site: a mentors-only fill and one before the freeze leave one, and it refuses', on_site()[0], 'wpcpm_guard_changed' );

echo "\n=== confirmed: only by true itself ===\n";
foreach ( array( 'no', 1, 'yes' ) as $yes ) {
	$f                     = passing();
	$f['confirmed']['yes'] = $yes;
	ck( 'yes given as ' . var_export( $yes, true ) . ' refuses', $code( $f ), 'wpcpm_guard_confirmed' );
}
site();
ck( 'read from the options: the string no refuses', on_site( array( 'yes' => 'no', 'compared' => array( 'complete' => true, 'changed' => array(), 'new' => array(), 'gone' => array() ) ) )[0], 'wpcpm_guard_confirmed' );

echo "\n=== blocking: the report, the gone rows and the cards ===\n";
site();
$GLOBALS['S']['report']['fill'] = run( OLDER );
ck( 'a report built by the older fill refuses: not built by the last fill', on_site(), array( 'wpcpm_guard_blocking', STALE ) );
$GLOBALS['S']['report']['problems'] = array( array( 'case' => 'institution_disagree', 'blocks' => true, 'who' => '', 'records' => array(), 'note' => '' ) );
ck( 'and so, with a blocking row in it: a stale report\'s count is not told', on_site(), array( 'wpcpm_guard_blocking', STALE ) );
site();
$GLOBALS['S']['report']['fill'] = array();
ck( 'no report refuses: not built by the last fill', on_site(), array( 'wpcpm_guard_blocking', STALE ) );
// The comparison deleted 30 days after the switch (owner, 16 Dec 2026): read() answers array(), and the switch's record
// holds the deletion and its counts. The guard reads it as no report, with every warning an error.
site();
$GLOBALS['S']['report']                            = array();
$GLOBALS['S']['opts']['wpcpm_people_switch_steps'] = array(
	8        => array( 'at' => FROZE, 'by' => 1, 'facts' => array() ),
	'parity' => array( 'deleted' => FROZE + 30 * DAY_IN_SECONDS, 'built' => NEWER, 'counts' => array( 'persons' => 3 ) ),
);
set_error_handler(
	static function ( $number, $message ) {
		throw new ErrorException( $message, 0, $number );
	}
);
try {
	$deleted_facts = WPCPM_People_Guard::facts( array( 'yes' => true ) );
	$deleted_all   = WPCPM_People_Guard::all( $deleted_facts );
	$deleted_said  = on_site();
} catch ( Throwable $fault ) {
	$deleted_facts = null;
	$deleted_all   = null;
	$deleted_said  = get_class( $fault ) . ': ' . $fault->getMessage();
} finally {
	restore_error_handler();
}
ck( 'item 5: the comparison deleted after the switch: the guard reads no report, with no warning, and refuses as with none',
	array( $deleted_facts['blocking']['report'] ?? null, is_array( $deleted_all ) ? said( $deleted_all['blocking'] ) : $deleted_all, $deleted_said ),
	array( array( 'started' => 0, 'blocking' => 0 ), array( 'wpcpm_guard_blocking', STALE ), array( 'wpcpm_guard_blocking', STALE ) ) );
site();
$GLOBALS['S']['report']['problems'] = array( array( 'case' => 'institution_disagree', 'blocks' => true, 'who' => '', 'records' => array(), 'note' => '' ), array( 'case' => 'no_address', 'blocks' => false, 'who' => '', 'records' => array(), 'note' => '' ) );
ck( 'one blocking row: the singular', on_site(), array( 'wpcpm_guard_blocking', P . 'the report of differences has 1 row that blocks the move. Read them on the Administrator Dashboard, in Settings, on Site checks, then run the command again.' ) );
$gone = static function ( $key ) {
	return array( 'case' => 'gone', 'blocks' => false, 'who' => 'student.a' . chr( 64 ) . 'example.edu', 'records' => array( $key ), 'note' => '' );
};
site();
$GLOBALS['S']['enrollments'] = array( 'enr-G1' => array( 'post_id' => 501, 'key' => 'enr-G1', 'state' => 'enrolled', 'removed' => false ) );
$GLOBALS['S']['report']['problems'] = array( $gone( 'enr-G1' ) );
ck( 'a gone row whose enrollment is Enrolled: the gone sentence, singular', on_site(), array( 'wpcpm_guard_blocking', P . '1 student who is current on the site is gone from Airtable. Find them in Settings, on Site checks, under Good to know, put the row back in Airtable or remove the record with wp wpcredits people_fill --remove=<key> --yes, then run the command again.' ) );
ck( 'its enrollment was looked up by the key the row lists', array( in_array( 'enrollments:find_by_key:enr-G1', $GLOBALS['calls'], true ), in_array( 'enrollments:get:501', $GLOBALS['calls'], true ) ), array( true, true ) );
$GLOBALS['S']['enrollments']['enr-G2'] = array( 'post_id' => 502, 'key' => 'enr-G2', 'state' => 'pending', 'removed' => false );
$GLOBALS['S']['report']['problems'][] = $gone( 'enr-G2' );
ck( 'two, the plural', on_site(), array( 'wpcpm_guard_blocking', P . '2 students who are current on the site are gone from Airtable. Find them in Settings, on Site checks, under Good to know, put each row back in Airtable or remove the record with wp wpcredits people_fill --remove=<key> --yes, then run the command again.' ) );
$GLOBALS['S']['enrollments']['enr-G1']['state'] = 'graduated';
$GLOBALS['S']['enrollments']['enr-G2']['removed'] = true;
$GLOBALS['S']['report']['problems'][] = $gone( 'enr-G3' );
ck( 'a gone row graduated, one removed and one with no enrollment pass', on_site(), true );
$card = static function ( $record ) {
	return array( 'case' => 'no_enrollment', 'blocks' => false, 'who' => 'student.b' . chr( 64 ) . 'example.edu', 'records' => array( $record ), 'note' => '' );
};
site();
$GLOBALS['S']['copy_users'] = array( 'recSTU0000000004D' => 31 );
$GLOBALS['S']['copies']     = array( 31 => array( 'program' => 'In Sensei', 'record_id' => 'recSTU0000000004D' ) );
$GLOBALS['S']['report']['problems'] = array( $card( 'recSTU0000000004D' ) );
ck( 'an account with no enrollment whose copy is at "In Sensei": the card sentence', on_site(), array( 'wpcpm_guard_blocking', P . '1 student has a Student Report Card today and no enrollment on the site, so they would lose it. Find them in Settings, on Site checks, then run wp wpcredits people_fill and this command again.' ) );
ck( 'the account found by the copies\' record ID, its copy read', array( in_array( 'students:record_copy_user:recSTU0000000004D', $GLOBALS['calls'], true ), in_array( 'students:program_copy:31', $GLOBALS['calls'], true ) ), array( true, true ) );
$GLOBALS['S']['copy_users']['recSTU0000000005E'] = 32;
$GLOBALS['S']['copies'][32] = array( 'program' => 'Paused' );
$GLOBALS['S']['report']['problems'][] = $card( 'recSTU0000000005E' );
ck( 'two, the plural', on_site(), array( 'wpcpm_guard_blocking', P . '2 students have a Student Report Card today and no enrollment on the site, so they would lose it. Find them in Settings, on Site checks, then run wp wpcredits people_fill and this command again.' ) );
site();
$GLOBALS['S']['copy_users'] = array( 'recSTU0000000004D' => 31 );
$GLOBALS['S']['copies']     = array( 31 => array( 'program' => 'Graduate' ) );
$GLOBALS['S']['report']['problems'] = array( $card( 'recSTU0000000004D' ), $card( 'recSTU0000000006F' ) );
ck( 'one at "Graduate", and one with no account, pass', on_site(), true );

echo "\n=== owed: what the site owed Airtable ===\n";
site();
$GLOBALS['S']['registrations'] = array(
	201 => array( 'waiting', FROZE - 3 * HOUR_IN_SECONDS ),
	202 => array( 'waiting', FROZE - 60 ),
	203 => array( 'waiting', FROZE + 60 ),
	204 => array( 'failed', FROZE - DAY_IN_SECONDS ),
	205 => array( 'written', FROZE - DAY_IN_SECONDS ),
);
$GLOBALS['S']['pending'] = array( 41 );
$GLOBALS['S']['owing']   = array( 42 => array( 'at' => FROZE - 600 ) );
$GLOBALS['S']['batches'] = array( 90 => 'creating', 91 => 'done' );
ck( 'owed(): two waiting before the freeze, one failed before it, the one after left out; one mentor row, one graduation, one batch creating', WPCPM_People_Guard::owed(), array( 'registrations' => 3, 'mentor_rows' => 1, 'graduations' => 1, 'batches' => 1 ) );
ck( 'it asked for the waiting and the failed registrations', in_array( 'registration:in_states:waiting,failed', $GLOBALS['calls'], true ), true );
ck( 'owed names each count, joined as a list', on_site(), array( 'wpcpm_guard_owed', $sentences['owed'] ) );
// A batch stopped part way (`WPCPM_Institution_Create::park()`) is never resumed: nothing sets a blocked batch back to
// staged or creating, and every slice refuses one. So it owes Airtable nothing more, nor does a staged or a done one.
$GLOBALS['S']['batches'] = array( 90 => 'blocked', 91 => 'staged', 92 => 'done' );
ck( 'owed(): a school import stopped part way (blocked) is not owed, nor a staged or a done one: only one being created is', WPCPM_People_Guard::owed()['batches'], 0 );
$GLOBALS['S']['batches'] = array( 90 => 'blocked', 91 => 'creating', 92 => 'blocked' );
ck( 'and beside two blocked, the one being created is counted alone', WPCPM_People_Guard::owed()['batches'], 1 );
$GLOBALS['S']['batches'] = array( 90 => 'creating', 91 => 'blocked' );
$GLOBALS['S']['pending'] = array();
$GLOBALS['S']['owing']   = array( 42 => array(), 43 => array() );
$GLOBALS['S']['registrations'] = array( 201 => array( 'waiting', FROZE - 60 ) );
ck( 'only the counts that are not zero, each with its singular or plural', on_site(), array( 'wpcpm_guard_owed', P . 'the site owed Airtable 1 registration, 2 graduations, and 1 school import when the freeze began. Run wp wpcredits people_freeze off, settle them as wp wpcredits people_owed says, and start the sitting again.' ) );
unset( $GLOBALS['S']['opts']['wpcpm_people_freeze'] );
$GLOBALS['S']['registrations'] = array( 201 => array( 'waiting', FROZE + 60 ), 202 => array( 'failed', FROZE + 600 ) );
ck( 'not frozen, every waiting or failed registration is owed', WPCPM_People_Guard::owed()['registrations'], 2 );
// Rehearsal 1, finding 6: the dry run before the freeze asks every condition, and with no freeze on the owed sentence
// says what the site owes now, not when a freeze began; the frozen condition's own sentence says to turn it on.
$unfrozen = WPCPM_People_Guard::all( WPCPM_People_Guard::facts( array( 'yes' => true ) ) );
ck( 'not frozen, the dry run: the frozen condition refuses, and the owed one says what the site owes Airtable now',
	array( said( $unfrozen['frozen'] )[0], said( $unfrozen['owed'] ) ),
	array( 'wpcpm_guard_frozen', array( 'wpcpm_guard_owed', P . 'the site owes Airtable 2 registrations, 2 graduations, and 1 school import now. Settle them as wp wpcredits people_owed says, then run the command again.' ) ) );
$f           = passing();
$f['frozen'] = array( 'holds' => false );
$f['owed']   = array( 'registrations' => 0, 'mentor_rows' => 1, 'graduations' => 0, 'batches' => 0 );
ck( 'all() on facts by hand, no freeze and one mentor row: the same sentence', said( WPCPM_People_Guard::all( $f )['owed'] ), array( 'wpcpm_guard_owed', P . 'the site owes Airtable 1 mentor row now. Settle them as wp wpcredits people_owed says, then run the command again.' ) );
$f['frozen'] = array( 'holds' => true );
ck( 'and with the freeze on, the sentence of when it began', said( WPCPM_People_Guard::all( $f )['owed'] ), array( 'wpcpm_guard_owed', P . 'the site owed Airtable 1 mentor row when the freeze began. Run wp wpcredits people_freeze off, settle them as wp wpcredits people_owed says, and start the sitting again.' ) );
unset( $f['frozen'] );
ck( 'and with no frozen fact at all, the sentence of now', said( WPCPM_People_Guard::all( $f )['owed'] ), array( 'wpcpm_guard_owed', P . 'the site owes Airtable 1 mentor row now. Settle them as wp wpcredits people_owed says, then run the command again.' ) );

echo "\n=== history: the history and the screenshots ===\n";
site();
ck( 'last_run() finished after the newer fill began and every file stored: met', said( WPCPM_People_Guard::all( WPCPM_People_Guard::facts( array() ) )['history'] ), true );
$GLOBALS['S']['last_run']['finished'] = NEWER - 60;
ck( 'finished before the newer fill began, every file stored: the history\'s sentence', on_site(), array( 'wpcpm_guard_history', HISTORY ) );
$GLOBALS['S']['files']['Screenshot'] = array( 'listed' => 3, 'stored' => 2, 'failed' => array() );
ck( 'and with a screenshot not stored too: the screenshots first, whose steps end with the import', on_site(), array( 'wpcpm_guard_history', P . '1 screenshot is not stored. Run wp wpcredits people_fill for the screenshots, then wp wpcredits people_import --since-last, then run the command again.' ) );
site();
$GLOBALS['S']['files']['Screenshot'] = array( 'listed' => 3, 'stored' => 1, 'failed' => array() );
ck( 'three listed and one stored: 2 screenshots', on_site(), array( 'wpcpm_guard_history', $sentences['history'] ) );
$GLOBALS['S']['files']['Screenshot'] = array( 'listed' => 1, 'stored' => 0, 'failed' => array() );
ck( 'one listed and none stored: the singular', on_site(), array( 'wpcpm_guard_history', P . '1 screenshot is not stored. Run wp wpcredits people_fill for the screenshots, then wp wpcredits people_import --since-last, then run the command again.' ) );
$GLOBALS['S']['files'] = array( 'Screenshot' => array( 'listed' => 2, 'stored' => 1, 'failed' => array() ), 'Certificate' => array( 'listed' => 2, 'stored' => 1, 'failed' => array() ) );
ck( 'the columns summed', on_site()[1], $sentences['history'] );
$f = passing();
$f['history']['last_run'] = null;
ck( 'last_run() not callable (null in the facts) refuses with the history\'s sentence', said( WPCPM_People_Guard::judge( $f ) ), array( 'wpcpm_guard_history', HISTORY ) );
$f['history']['stored'] = 0;
ck( 'and with no screenshot stored, still the history\'s: the first cause', said( WPCPM_People_Guard::judge( $f ) ), array( 'wpcpm_guard_history', HISTORY ) );
site();
$GLOBALS['S']['rehearsal']           = true;
$GLOBALS['S']['files']['Screenshot'] = array( 'listed' => 3, 'stored' => 0, 'failed' => array() );
$all = WPCPM_People_Guard::all( WPCPM_People_Guard::facts( array( 'yes' => true, 'compared' => array( 'complete' => true, 'changed' => array(), 'new' => array(), 'gone' => array() ) ) ) );
ck( 'a rehearsal copy, three files listed and none stored: met, and the answer marks rehearsal', array( $all['history'], isset( $all['rehearsal'] ) ? $all['rehearsal'] : null ), array( true, true ) );
ck( 'and judge() passes there', on_site(), true );
$GLOBALS['S']['last_run']['finished'] = NEWER - 60;
$all = WPCPM_People_Guard::all( WPCPM_People_Guard::facts( array() ) );
ck( 'the same rehearsal copy with the history older than the fill: refused, no mark', array( said( $all['history'] ), array_key_exists( 'rehearsal', $all ) ), array( array( 'wpcpm_guard_history', HISTORY ), false ) );
site();
$GLOBALS['S']['files']['Screenshot'] = array( 'listed' => 3, 'stored' => 0, 'failed' => array() );
$all = WPCPM_People_Guard::all( WPCPM_People_Guard::facts( array() ) );
ck( 'the same files on a live site: refused, three screenshots, no mark', array( said( $all['history'] ), array_key_exists( 'rehearsal', $all ) ), array( array( 'wpcpm_guard_history', P . '3 screenshots are not stored. Run wp wpcredits people_fill for the screenshots, then wp wpcredits people_import --since-last, then run the command again.' ), false ) );
site();
$GLOBALS['S']['rehearsal'] = true;
$all                       = WPCPM_People_Guard::all( WPCPM_People_Guard::facts( array() ) );
ck( 'a rehearsal copy with every listed file stored: met, and no mark, since no screenshot was skipped', array( $all['history'], array_key_exists( 'rehearsal', $all ) ), array( true, false ) );
$GLOBALS['S']['files'] = array( 'Screenshot' => array( 'listed' => 0, 'stored' => 0, 'failed' => array() ), 'Certificate' => array( 'listed' => 0, 'stored' => 0, 'failed' => array() ) );
$all                   = WPCPM_People_Guard::all( WPCPM_People_Guard::facts( array() ) );
ck( 'a rehearsal copy with no file listed: met, and no mark', array( $all['history'], array_key_exists( 'rehearsal', $all ) ), array( true, false ) );
$GLOBALS['S']['files']['Screenshot'] = array( 'listed' => 3, 'stored' => 0, 'failed' => array() );
$all                                 = WPCPM_People_Guard::all( WPCPM_People_Guard::facts( array() ) );
ck( 'the same copy with three listed and none stored: met, and the mark', array( $all['history'], isset( $all['rehearsal'] ) ? $all['rehearsal'] : null ), array( true, true ) );
exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' bare 2>&1', $bare_out, $bare_status );
echo '  ' . implode( "\n  ", $bare_out ) . "\n";
ck( 'the second process, with no last_run(), no certificate codes and no privacy tools, passes its checks', $bare_status, 0 );

echo "\n=== tracks: a track published after the fill ===\n";
site();
$GLOBALS['S']['logs'][7][] = array( 'at' => NEWER + 30, 'by' => 1, 'did' => 'publish' );
ck( 'a live track published after the newer fill began refuses, named byte for byte', on_site(), array( 'wpcpm_guard_tracks', P . 'the track Pădure Înaltă was published after the last fill. Run wp wpcredits people_fill, then run the command again.' ) );
site();
$GLOBALS['S']['logs'][8][] = array( 'at' => NEWER + 30, 'by' => 1, 'did' => 'save' );
ck( 'a save after the fill is no publish: met', on_site(), true );
site();
unset( $GLOBALS['S']['labels']['Design Way'] );
$GLOBALS['S']['logs'][8][] = array( 'at' => NEWER + 30, 'by' => 1, 'did' => 'publish' );
ck( 'a track the program does not name is named by its compiled row', on_site()[1], P . 'the track Track B was published after the last fill. Run wp wpcredits people_fill, then run the command again.' );

echo "\n=== emails: the Enrollments emails ===\n";
site();
ck( 'the five fixed emails and the welcome of the one track with a current enrollment, in order', array_column( WPCPM_People_Guard::facts( array() )['emails'], 'id' ), array( 'enrollment-not-moving-forward', 'enrollment-dropped-out', 'enrollment-withdrawn', 'enrollment-certificate', 'enrollment-registered', 'enrollment-welcome-trackA' ) );
ck( 'the welcome of a track holding no current enrollment is not asked', array( in_array( 'mail:state:enrollment-welcome-trackB', $GLOBALS['calls'], true ), in_array( 'mail:state:enrollment-welcome-trackA', $GLOBALS['calls'], true ) ), array( false, true ) );
ck( 'an email edited with its shipped text changed since (changed) passes', array( $GLOBALS['S']['mail']['enrollment-withdrawn'], on_site() ), array( 'changed', true ) );
$GLOBALS['S']['mail']['enrollment-certificate'] = 'shipped';
ck( 'one at its shipped text refuses, named by its catalog name', on_site(), array( 'wpcpm_guard_emails', P . 'Certificate, to the student has not been read and saved under Emails on the Administrator Dashboard, so it would go out with its shipped words. Save it there, then run the command again.' ) );
$GLOBALS['S']['mail']['enrollment-certificate'] = 'set-aside';
ck( 'and one whose edit was set aside', on_site()[0], 'wpcpm_guard_emails' );
// Rehearsal 1, finding 2: a save in Emails whose words read as the shipped ones stores no edit, so the email
// stays at its shipped text; the time it was saved is recorded, and the condition passes on that record.
$GLOBALS['S']['mail']['enrollment-certificate'] = 'shipped';
$GLOBALS['S']['mail_saved']                     = array( 'enrollment-certificate' => FROZE - DAY_IN_SECONDS );
ck( 'one at its shipped text and saved in Emails with those words: met', on_site(), true );
ck( 'the fact carries the time it was saved, and 0 for an email with none recorded', array_column( WPCPM_People_Guard::facts( array() )['emails'], 'saved', 'id' ), array( 'enrollment-not-moving-forward' => 0, 'enrollment-dropped-out' => 0, 'enrollment-withdrawn' => 0, 'enrollment-certificate' => FROZE - DAY_IN_SECONDS, 'enrollment-registered' => 0, 'enrollment-welcome-trackA' => 0 ) );
$GLOBALS['S']['mail']['enrollment-certificate'] = 'set-aside';
ck( 'an edit set aside still refuses, whatever time was recorded: it would go out with the shipped words, which the save did not keep', on_site()[0], 'wpcpm_guard_emails' );
$f = passing();
$f['emails'][0] = array( 'id' => 'enrollment-registered', 'label' => 'New student registered, to Administrators', 'state' => 'shipped', 'saved' => FROZE - 60 );
ck( 'judge() on facts by hand: shipped with a time saved passes', said( WPCPM_People_Guard::judge( $f ) ), true );
$f['emails'][0]['saved'] = 0;
ck( 'shipped with none, refused', said( WPCPM_People_Guard::judge( $f ) ), array( 'wpcpm_guard_emails', $sentences['emails'] ) );
unset( $f['emails'][0]['saved'] );
ck( 'shipped with no time in the fact at all, refused', said( WPCPM_People_Guard::judge( $f ) ), array( 'wpcpm_guard_emails', $sentences['emails'] ) );
$f['emails'][0]['saved'] = 'yesterday';
ck( 'a time it cannot read as one, refused', said( WPCPM_People_Guard::judge( $f ) ), array( 'wpcpm_guard_emails', $sentences['emails'] ) );
site();
$GLOBALS['S']['list']['enr-B2'] = array( 'key' => 'enr-B2', 'track' => 'trackB', 'state' => 'registered' );
ck( 'a track whose student waits for a decision: its welcome is asked, and refuses', on_site()[1], P . 'Track welcome: Źdźbło Łąkowe, to the student has not been read and saved under Emails on the Administrator Dashboard, so it would go out with its shipped words. Save it there, then run the command again.' );

// A registration that arrived during the freeze is made an enrollment waiting for a decision by the switch's step 2, on
// the track it names: that track's welcome is asked now, at step 1 and in the dry run, not first at step 7.
$welcome_b = P . 'Track welcome: Źdźbło Łąkowe, to the student has not been read and saved under Emails on the Administrator Dashboard, so it would go out with its shipped words. Save it there, then run the command again.';
site();
$GLOBALS['S']['registrations'] = array( 301 => array( 'waiting', FROZE + 60, array( 'track' => 'Design Way' ) ) );
ck( 'a registration waiting to be made on a track with no current enrollment and no saved welcome: emails refuses in judge() and in all()',
	array( on_site(), said( WPCPM_People_Guard::all( WPCPM_People_Guard::facts( array( 'yes' => true ) ) )['emails'] ) ),
	array( array( 'wpcpm_guard_emails', $welcome_b ), array( 'wpcpm_guard_emails', $welcome_b ) ) );
$GLOBALS['S']['mail']['enrollment-welcome-trackB'] = 'edited';
ck( 'with that welcome saved: met', on_site(), true );
site();
$GLOBALS['S']['registrations'] = array( 302 => array( 'failed', FROZE + 600, array( 'track' => 'Design Way' ) ) );
ck( 'one that failed to be written waits to be made too', on_site(), array( 'wpcpm_guard_emails', $welcome_b ) );
site();
$GLOBALS['S']['registrations'] = array( 307 => array( 'waiting', FROZE - 60, array( 'track' => 'Design Way' ) ) );
ck( 'one queued before the freeze is owed, not made by the switch: its track\'s welcome is not asked',
	in_array( 'enrollment-welcome-trackB', array_column( WPCPM_People_Guard::facts( array() )['emails'], 'id' ), true ),
	false );
site();
$GLOBALS['S']['registrations'] = array(
	303 => array( 'waiting', FROZE + 60, array( 'track' => 'not-sure' ) ),
	304 => array( 'waiting', FROZE + 60, array() ),
	305 => array( 'waiting', FROZE + 60, array( 'track' => 'Retired Way' ) ),
	306 => array( 'written', FROZE + 60, array( 'track' => 'Design Way' ) ),
);
ck( 'registrations that name no live track (not sure, none, a track no longer live), and one already written: nothing more is asked',
	array( on_site(), array_column( WPCPM_People_Guard::facts( array() )['emails'], 'id' ) ),
	array( true, array( 'enrollment-not-moving-forward', 'enrollment-dropped-out', 'enrollment-withdrawn', 'enrollment-certificate', 'enrollment-registered', 'enrollment-welcome-trackA' ) ) );

// Not frozen, no registration is the switch's to make: a waiting one on a track whose welcome is not saved changes
// neither the emails asked nor the emails condition (what is owed counts it, as it counts every one then).
site();
unset( $GLOBALS['S']['opts']['wpcpm_people_freeze'] );
$thawed_all    = array_map( 'said', WPCPM_People_Guard::all( WPCPM_People_Guard::facts( array( 'yes' => true ) ) ) );
$thawed_emails = array_column( WPCPM_People_Guard::facts( array() )['emails'], 'id' );
$GLOBALS['S']['registrations'] = array( 308 => array( 'waiting', FROZE + 60, array( 'track' => 'Design Way' ) ) );
$waiting_all    = array_map( 'said', WPCPM_People_Guard::all( WPCPM_People_Guard::facts( array( 'yes' => true ) ) ) );
$waiting_emails = array_column( WPCPM_People_Guard::facts( array() )['emails'], 'id' );
unset( $thawed_all['owed'], $waiting_all['owed'] );
ck( 'not frozen, a registration waiting on a track whose welcome is not saved: the emails asked and every answer but what is owed are as without it, emails met',
	array( $waiting_emails, $waiting_all, $waiting_all['emails'] ?? null ),
	array( $thawed_emails, $thawed_all, true ) );

echo "\n=== codes: the certificate codes ===\n";
site();
$GLOBALS['S']['unruled'] = array( 'trackA' );
ck( 'missing() empty and unruled() one track: the rule sentence, singular', on_site(), array( 'wpcpm_guard_codes', P . 'Pădure Înaltă has no certificate rule yet. Give it with wp wpcredits track_certificate, then run the command again.' ) );
$GLOBALS['S']['unruled'] = array( 'trackA', 'trackB' );
ck( 'two tracks: "have"', on_site(), array( 'wpcpm_guard_codes', P . 'Pădure Înaltă and Źdźbło Łąkowe have no certificate rule yet. Give it with wp wpcredits track_certificate, then run the command again.' ) );
$GLOBALS['S']['missing'] = array( 'trackB' );
ck( 'missing() is asked first', on_site(), array( 'wpcpm_guard_codes', P . 'the certificate code of Źdźbło Łąkowe is not typed in. Type it with wp wpcredits certificate_code, then run the command again.' ) );
$GLOBALS['S']['missing'] = array();
$GLOBALS['S']['unruled'] = array();
ck( 'both empty: met', on_site(), true );

echo "\n=== privacy: the privacy tools and the Privacy Notice ===\n";
site();
$GLOBALS['S']['filters'] = array();
ck( 'the exporter not registered refuses', on_site(), array( 'wpcpm_guard_privacy', $sentences['privacy'] ) );
site();
$GLOBALS['S']['posts'][50]->post_modified_gmt = gmdate( 'Y-m-d H:i:s', FROZE - 11 * DAY_IN_SECONDS );
ck( 'the page saved before the tools first ran refuses', on_site()[0], 'wpcpm_guard_privacy' );
site();
unset( $GLOBALS['S']['opts']['wp_page_for_privacy_policy'] );
ck( 'no Privacy Notice page refuses', on_site()[0], 'wpcpm_guard_privacy' );
site();
unset( $GLOBALS['S']['opts']['wpcpm_people_tools_since'] );
ck( 'the time the tools first ran absent refuses', on_site(), array( 'wpcpm_guard_privacy', $sentences['privacy'] ) );
site();
$GLOBALS['S']['opts']['wpcpm_people_tools_since'] = '2026-12-01 10:00:00';
ck( 'that time stored as a date string refuses', on_site(), array( 'wpcpm_guard_privacy', $sentences['privacy'] ) );
site();
$GLOBALS['S']['opts']['wpcpm_people_tools_since'] = 0;
ck( 'and stored as 0', on_site()[0], 'wpcpm_guard_privacy' );
site();
$GLOBALS['S']['posts'][50]->post_status       = 'trash';
$GLOBALS['S']['posts'][50]->post_modified_gmt = gmdate( 'Y-m-d H:i:s', FROZE - 60 );
ck( 'the Privacy Notice page in the trash refuses, its modified time fresh', on_site(), array( 'wpcpm_guard_privacy', $sentences['privacy'] ) );

echo "\n=== The Airtable steps of the day ===\n";
ck( 'four lines, as the command prints them before --yes', WPCPM_People_Guard::airtable_steps(), array(
	'The 27 Airtable automations of students and mentors are off, each one undeployed.',
	'Airtable is read-only for everyone but its owner, and the site\'s token holder when the write test asked for it.',
	'The Airtable forms of students and mentors are closed.',
	'The shared Airtable views are switched off.',
) );

echo "\n=== Purity ===\n";
$GLOBALS['calls'] = array();
$answers = array( WPCPM_People_Guard::judge( passing() ), WPCPM_People_Guard::all( passing() ) );
foreach ( WPCPM_People_Guard::CONDITIONS as $condition ) {
	$answers[] = WPCPM_People_Guard::judge( broken( $condition ) );
	$answers[] = WPCPM_People_Guard::all( broken( $condition ) );
}
$f = passing();
unset( $f['changed']['compared'] );
$answers[] = WPCPM_People_Guard::all( $f );
$answers[] = WPCPM_People_Guard::judge( array() );
$answers[] = WPCPM_People_Guard::all( array() );
ck( 'while judge() and all() run, no stand-in records a call: no option, no query, no reader of the site', $GLOBALS['calls'], array() );
ck( 'empty facts refuse at the first condition', said( WPCPM_People_Guard::judge( array() ) )[0], 'wpcpm_guard_institutions' );
site();
$GLOBALS['calls'] = array();
WPCPM_People_Guard::facts( array() );
ck( 'facts() reads the site, and writes nothing: every call it made is a read', array_values( array_filter( $GLOBALS['calls'], static function ( $c ) { return 0 === strpos( $c, 'update_' ) || 0 === strpos( $c, 'delete_' ) || 0 === strpos( $c, 'add_' ); } ) ), array() );

echo "\n=== The door, and nothing else reaches the guard ===\n";
site();
ck( 'may_turn_on() on a passing site, with the steps confirmed and the comparing fill clean, answers true', WPCPM_People::may_turn_on( array( 'yes' => true, 'compared' => array( 'complete' => true, 'changed' => array(), 'new' => array(), 'gone' => array() ) ) ), true );
ck( 'and without --yes, confirmed', said( WPCPM_People::may_turn_on( array( 'compared' => array( 'complete' => true, 'changed' => array(), 'new' => array(), 'gone' => array() ) ) ) ), array( 'wpcpm_guard_confirmed', $sentences['confirmed'] ) );
$people_src = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-people.php' );
ck( 'may_turn_on() is judge( facts() ) and nothing else', 1 === preg_match( '/public static function may_turn_on\( array \$options = array\(\) \) \{\s*return WPCPM_People_Guard::judge\( WPCPM_People_Guard::facts\( \$options \) \);\s*\}/', $people_src ), true );

/** A PHP file's code with its comments taken out. */
function code_of( $path ) {
	$out = '';
	foreach ( token_get_all( (string) file_get_contents( $path ) ) as $token ) {
		if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
			// Below PHP 8.0 a line comment's token holds its line's end: keep it, so no two lines join.
			$out .= "\n" === substr( $token[1], -1 ) ? "\n" : '';
			continue;
		}
		$out .= is_array( $token ) ? $token[1] : $token;
	}
	return $out;
}
$reach = array();
$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ) . '/includes' ) );
foreach ( $files as $file ) {
	if ( ! $file->isFile() || 'php' !== $file->getExtension() ) {
		continue;
	}
	$code = code_of( $file->getPathname() );
	if ( false !== strpos( $code, 'WPCPM_People_Guard' ) || false !== strpos( $code, 'WPCPM_People::may_turn_on' ) ) {
		$reach[] = basename( $file->getPathname() );
	}
}
sort( $reach );
// What is owed reads `owed()` for people_owed, and only that command reaches it (bin/test-people-owed.php pins it).
ck( 'off: no file under includes/ names the guard or the door but the guard, the reader, the switch and what is owed, so no page, cron or hook reaches it', array_values( array_diff( $reach, array( 'class-wpcpm-people-guard.php', 'class-wpcpm-people.php', 'class-wpcpm-people-switch.php', 'class-wpcpm-people-owed.php' ) ) ), array() );
ck( 'and the reader names it in the door alone', substr_count( code_of( __DIR__ . '/../includes/modules/class-wpcpm-people.php' ), 'WPCPM_People_Guard' ), 2 );
$guard_src = code_of( $guard_file );
ck( 'the guard hooks nothing and has no init()', array( false !== strpos( $guard_src, 'add_action' ), false !== strpos( $guard_src, 'add_filter' ), false !== strpos( $guard_src, 'function init' ) ), array( false, false, false ) );
ck( 'the guard writes nothing', array_values( array_filter( array( 'update_option', 'add_option', 'delete_option', 'update_post_meta', 'update_user_meta', 'wp_insert_post', 'wp_update_post', 'set_transient' ), static function ( $w ) use ( $guard_src ) { return false !== strpos( $guard_src, $w . '(' ); } ) ), array() );
ck( 'plain hyphens: no em or en dash; and no sentence starts with "Please"', array( preg_match( '/\x{2014}|\x{2013}/u', (string) file_get_contents( $guard_file ) ), preg_match( "/__\(\s*'Please/", $guard_src ) ), array( 0, 0 ) );

echo "\n" . ( 0 === $fail ? "ALL PASS ($checks checks)" : "$fail of $checks checks FAILED" ) . "\n";
exit( 0 === $fail ? 0 : 1 );
