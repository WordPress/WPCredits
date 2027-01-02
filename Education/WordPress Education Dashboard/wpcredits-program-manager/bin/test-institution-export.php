<?php
/**
 * The two CSV exports: the roster file and the single-student file.
 *
 * What each block pins, and why it is worth pinning:
 *
 * - **The file opens with a UTF-8 BOM.** Excel reads a BOM-less UTF-8 CSV as the machine's
 *   legacy code page, so the fixture's "Ana Example" - accented, like most names in this
 *   program - comes out mangled for every school in Latin America and half of Europe. Three
 *   bytes, written once, before anything else.
 * - **A cell that begins `=`, `+`, `-` or `@` is prefixed with an apostrophe.** Those four
 *   begin a formula in every spreadsheet the file will be opened in. The import refuses such a
 *   value at the door; an export cannot, because the value is already in the base and was put
 *   there by somebody nobody can go back and ask, so it is neutralized instead. The fixture
 *   holds one such name, from before the import's rule existed.
 * - **`accessibility` is in no column and no cell of either file.** The fixture student carries
 *   a disclosure on her index row *and* inside her cached `wpcpm_student_program` block, which
 *   is the block two of these columns are read out of. It was disclosed to the program to be
 *   accommodated, not to the school.
 * - **Course grades are in the single-student file and in no other.** They are on one screen
 *   and in one file by design; a roster export carrying them would hand a school a grade list
 *   of a whole cohort for one click.
 * - The rows are `WPCPM_Roster_Index::groups()`'s rows, so SPAM and Duplicated are dropped by
 *   the index's own contract and the cohort narrows before anything is written. The file and
 *   the screen are the same list or they are two lists that will disagree.
 * - Both files have the same shape, so one can be filed under the other.
 * - The fence is asked with `ACT_EXPORT` and its answer is passed through `scope()`, so a
 *   ground that one day narrows fields narrows the files too.
 * - **The sample list** (Institutions release 2) is a third file, made on request for the import form's
 *   "Download a sample list" and never a file of the repository, whose public mirror refuses an address
 *   in a tracked .csv. Its handler asks `ACT_ADD_STUDENT`, the import's own question, on the institution
 *   the page resolves, behind a nonce keyed to that institution; the file it sends is read in a child
 *   process, since the handler ends the request.
 *
 * Run from the plugin root:  php bin/test-institution-export.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

$GLOBALS['today']   = '2026-09-03';
$GLOBALS['umeta']   = array();
$GLOBALS['index']   = array();
$GLOBALS['allowed'] = true;
$GLOBALS['fields']  = null;
$GLOBALS['asked']   = array();
$GLOBALS['hooks']   = array();
$GLOBALS['referer'] = array();
$GLOBALS['imports_on'] = true;
$GLOBALS['manager'] = false;

class WP_User {
	public $ID = 0, $display_name = '', $user_email = '';
	public function __construct( $id = 0, $name = '', $email = '' ) {
		$this->ID = $id; $this->display_name = $name; $this->user_email = $email;
	}
	public function exists() { return $this->ID > 0; }
}

class WP_Error {
	private $code, $message;
	public function __construct( $c = '', $m = '' ) { $this->code = $c; $this->message = $m; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
// The report form's filter answers a check's own questions when it sets some, so a check can hand the
// export a Track Builder track's questions the way the plugin does. Everything else runs what was
// hooked, which is where the four original tracks' forms come from (bin/stubs/compiled-seeds.php).
function apply_filters( $t, $v, ...$a ) { return 'wpcpm_report_form_fields' === $t && isset( $GLOBALS['form_fields'] ) ? $GLOBALS['form_fields'] : wpcpm_stub_apply_filters( $t, $v, ...$a ); }
function add_action( $hook = '', $callback = null ) { $GLOBALS['hooks'][] = $hook; }
function absint( $v ) { return abs( (int) $v ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_unslash( $v ) { return $v; }
function get_user_meta( $id, $k, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function wp_date( $f, $t = null, $z = null ) {
	if ( 'Y-m-d' === $f && null === $t ) { return $GLOBALS['today']; }
	return gmdate( $f, null === $t ? time() : (int) $t );
}

/* ---- the other pieces, stubbed to their contracts ------------------------ */

function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function add_query_arg( $args, $url = '' ) {
	$sep = false === strpos( (string) $url, '?' ) ? '?' : '&';
	return (string) $url . $sep . http_build_query( (array) $args );
}
/** Core hashes the action away; here it stays readable, so an assertion can say what a token was keyed to. */
function wp_nonce_url( $url, $action = -1, $name = '_wpnonce' ) {
	$sep = false === strpos( (string) $url, '?' ) ? '?' : '&';
	return (string) $url . $sep . $name . '=nonce-' . $action;
}
function check_admin_referer( $action = -1, $q = '_wpnonce' ) { $GLOBALS['referer'][] = $action; return true; }
function current_user_can( $cap ) { return ! empty( $GLOBALS['manager'] ); }
function wp_get_current_user() { return new WP_User( 7, 'Member' ); }
function nocache_headers() {}
function wp_die( $message = '', $code = 0 ) { throw new Exception( 'wp_die:' . $code . ':' . $message ); }

class WPCPM_Mentors_Sync {
	const RECORD_ID_PATTERN = '/^rec[A-Za-z0-9]{14}$/';
	public static function is_record_id( $value ) {
		return is_scalar( $value ) && (bool) preg_match( self::RECORD_ID_PATTERN, trim( (string) $value ) );
	}
	/** The settings' defaults, which is what the roster index reads for its two lists. */
	public static function tracked_statuses( $settings = null ) {
		return array(
			'active' => array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Paused', 'Pending graduation' ),
			'past'   => array( 'Graduate', 'Dropped out' ),
			'all'    => array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Paused', 'Pending graduation', 'Graduate', 'Dropped out' ),
		);
	}
	/** A stored link as text, as the real one reads a value that names no record (the views' program row asks it). */
	public static function resolve_stored( $value, $type ) { return is_scalar( $value ) ? trim( (string) $value ) : ''; }
	/** The username a WordPress.org profile address names, '' for none (the views' mentor card asks it). */
	public static function wporg_username( $profile ) { return preg_match( '#profiles\.wordpress\.org/([^/]+)#', (string) $profile, $m ) ? $m[1] : ''; }
}

class WPCPM_Students_Sync {
	const META_INSTITUTION = 'wpcpm_student_institution';
	const META_PROGRAM = 'wpcpm_student_program';
	const META_MENTOR  = 'wpcpm_student_mentor';
	const META_COURSE  = 'wpcpm_student_course';
}

class WPCPM_Roles {
	const CAP_MANAGE = 'wpcpm_manage_program';
}

/** The fence. Every call is recorded, so the action the export names can be asserted. */
class WPCPM_Institution_Policy {
	const ACT_EXPORT      = 'export';
	const ACT_ADD_STUDENT = 'add_student';
	public static function subject_institution( $record_id ) {
		return array( 'type' => 'institution', 'id' => (string) $record_id, 'institution_ids' => array( (string) $record_id ), 'evidence' => 'index' );
	}
	/** Placed by the account's stamp, as the real builder places it. */
	public static function subject_student_account( $user_id ) {
		$stamp = (string) ( $GLOBALS['umeta'][ (int) $user_id ][ WPCPM_Students_Sync::META_INSTITUTION ] ?? '' );
		return array( 'type' => 'student', 'id' => (int) $user_id, 'institution_ids' => '' === $stamp ? array() : array( $stamp ), 'evidence' => 'cache' );
	}
	/**
	 * `$GLOBALS['allowed']`'s answer, and where a check asks for it (`$GLOBALS['decide_by_school']`) the policy's own
	 * rule beside it: a subject is allowed only when it is placed at the school the reader acts for.
	 */
	public static function decide( $action, array $subject, $user = null ) {
		$GLOBALS['asked'][] = array( $action, $subject['id'] );
		$allowed            = (bool) $GLOBALS['allowed'] && ( empty( $GLOBALS['decide_by_school'] ) || in_array( $GLOBALS['acting_school'] ?? '', $subject['institution_ids'], true ) );
		return array(
			'allowed'     => $allowed,
			'ground'      => $allowed ? 'member' : '',
			'institution' => $allowed ? (string) $subject['id'] : '',
			'fields'      => $allowed ? $GLOBALS['fields'] : array(),
			'why'         => '',
		);
	}
	/** The real one, byte for byte: the order is the caller's and null means everything. */
	public static function scope( array $decision, array $keyed ) {
		if ( empty( $decision['allowed'] ) || ! array_key_exists( 'fields', $decision ) ) { return array(); }
		if ( null === $decision['fields'] ) { return $keyed; }
		$permitted = array();
		foreach ( (array) $decision['fields'] as $key ) { $permitted[ (string) $key ] = true; }
		return array_intersect_key( $keyed, $permitted );
	}
	public static function refusal() { return new WP_Error( 'wpcpm_inst_unknown', 'That record is not on your roster.' ); }
}

/**
 * The roster index, stubbed to its contract.
 *
 * `groups()` is a faithful miniature of the real one: the cohort filter first, SPAM and
 * Duplicated dropped outright, the two tracked lists deciding current from finished and an
 * empty `reports` list and no `has_mentor` deciding waiting from current, no status at all once the site keeps the
 * record deciding who waits for a decision, everything else the residue. The export
 * reads nothing else, which is the point of stubbing it this way rather than returning a list.
 */
class WPCPM_Roster_Index {
	const NEVER_SHOWN = array( 'SPAM', 'Duplicated' );

	public static function read( $record_id ) {
		$store = $GLOBALS['index'][ (string) $record_id ] ?? array( 'read' => 0, 'rows' => array() );
		return array( 'v' => 1, 'read' => (int) $store['read'], 'rows' => $store['rows'] );
	}
	public static function rows( $record_id ) {
		return self::read( $record_id )['rows'];
	}
	public static function groups( $record_id, $cohort = '' ) {
		$groups  = array( 'registered' => array(), 'current' => array(), 'waiting' => array(), 'finished' => array(), 'not_started' => array() );
		$tracked = WPCPM_Mentors_Sync::tracked_statuses();
		$narrow  = WPCPM_Cohort::is_key( $cohort );

		foreach ( self::rows( $record_id ) as $key => $row ) {
			$status = trim( (string) ( $row['status'] ?? '' ) );
			if ( in_array( $status, self::NEVER_SHOWN, true ) ) { continue; }
			if ( $narrow && WPCPM_Cohort::key( $row['start'] ?? '' ) !== $cohort ) { continue; }
			// Once the site keeps the record, no status is a student who waits for a decision (1.123.162).
			if ( '' === $status && ! empty( $GLOBALS['on_site'] ) && empty( $row['enrolled'] ) ) { $groups['registered'][ $key ] = $row; continue; }
			if ( in_array( $status, $tracked['active'], true ) ) {
				$groups[ ( empty( $row['reports'] ) && empty( $row['has_mentor'] ) ) ? 'waiting' : 'current' ][ $key ] = $row;
				continue;
			}
			if ( in_array( $status, $tracked['past'], true ) ) { $groups['finished'][ $key ] = $row; continue; }
			$groups['not_started'][ $key ] = $row;
		}

		return $groups;
	}
}

class WPCPM_Institutions_Index {
	public static function row( $record_id ) {
		return array( 'record_id' => (string) $record_id, 'name' => 'Universidad Example' );
	}
}

class WPCPM_Institution_Roster {
	const TYPE_REPORT = 'report';
	const ARG_VIEW    = 'wpcpm_institution_view';
	public static function resolve_institution( $viewer, $can_manage ) { return $GLOBALS['acting'] ?? ''; }
	/**
	 * Once the site keeps the record, as the real one answers: the enrollment the key names, placed by the school it
	 * names; a key it does not name is a subject of no school. While the copies are in charge nothing here calls it.
	 */
	public static function cached_subject( $record, $type, $institution = '' ) {
		$enrollment = class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ? WPCPM_People::enrollment( $record, WPCPM_People::SOURCE_RECORD ) : null;
		if ( null === $enrollment ) {
			return array( 'type' => 'student', 'id' => trim( (string) $record ), 'institution_ids' => array(), 'evidence' => 'cache' );
		}
		return array( 'type' => (string) $type, 'id' => $enrollment['key'], 'institution_ids' => array( $enrollment['institution'] ), 'evidence' => 'live' );
	}
	public static function claim( $record, $action, $type = 'student', $user = null ) {
		// Once the site keeps the record, as the real claim answers: the enrollment the key names, decided on the school
		// it names against the school the reader acts for, or for an Administrator (`$GLOBALS['acting_admin']`) on any
		// school, and `record.fields` empty. The enrollment is handed with it whole, the tutor's own address among it,
		// though the real claim hands the tutor by name alone: a file that printed what a claim handed would show it here.
		if ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) {
			$enrollment = WPCPM_People::enrollment( $record, WPCPM_People::SOURCE_RECORD );
			$admin      = ! empty( $GLOBALS['acting_admin'] );

			if ( null === $enrollment || ( ! $admin && $enrollment['institution'] !== ( $GLOBALS['acting_school'] ?? '' ) ) ) {
				return WPCPM_Institution_Policy::refusal();
			}

			return array(
				'record'     => array( 'id' => $enrollment['key'], 'fields' => array() ),
				'decision'   => array( 'allowed' => true, 'ground' => $admin ? 'manager' : 'member', 'institution' => $enrollment['institution'], 'fields' => $admin ? null : $GLOBALS['fields'], 'why' => '' ),
				'enrollment' => $enrollment,
			);
		}

		return WPCPM_Institution_Policy::refusal();
	}
}

/** The account's key: none, but where the record's cases give one (`$GLOBALS['student_records']`). */
class WPCPM_Mentor_Calls {
	public static function student_record( $user_id ) { return (string) ( $GLOBALS['student_records'][ (int) $user_id ] ?? '' ); }
}

/** The one question the sample list asks of the import form: whether this site takes imports at all. */
class WPCPM_Institution_Import_Form {
	public static function enabled() { return ! empty( $GLOBALS['imports_on'] ); }
}

// Declares add_filter() and get_option(), neither of which this suite had any use for until the
// program map was made of filters.
require_once __DIR__ . '/stubs/compiled-seeds.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cohort.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-report-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-roster-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-export.php';

// The sample list's handler ends the request after it has sent the file, so the suite reads what it sent
// from a second run of itself: the same stubs, the handler called for an allowed member, and nothing else.
if ( isset( $argv[1] ) && 'sample-child' === $argv[1] ) {
	$GLOBALS['acting'] = 'recINSTAAA0000001';
	WPCPM_Institution_Export::handle_sample();
	exit( 3 );
}

// The program map and the report forms are the compiled tracks' (bin/stubs/compiled-seeds.php).
WPCPM_Tracks::init();
wpcpm_seed_compiled_options( $GLOBALS['opts'] );

// The single-student file once the site keeps the record, read from a further run of the suite for the same reason:
// `school-a` as School A's member, whose claim the record allows; `school-b` as School B's, whose student's account
// stamp is stale and whose claim the record refuses.
if ( isset( $argv[1] ) && 'site-child' === $argv[1] ) {
	site_child( isset( $argv[2] ) ? (string) $argv[2] : '' );
	exit( 3 );
}

// Account 61's enrollments at two schools, read through the real store and the real views in a run of their own, since
// the views load the record's classes this suite otherwise stands in for: `data` prints what the views write (both
// schools' roster rows and the account's keys), which this suite's roster files and the roster view's suite
// (bin/test-institution-roster-view.php) are drawn from; `student-a` and `student-b` send account 61's single-student
// file to School A's member and to School B's.
if ( isset( $argv[1] ) && 'views-child' === $argv[1] ) {
	views_child( isset( $argv[2] ) ? (string) $argv[2] : '' );
	exit( 3 );
}

$fail  = 0;
$total = 0;

/**
 * Assert and report.
 *
 * @param string $label    What is being checked, as a sentence.
 * @param mixed  $actual   What the code returned.
 * @param mixed  $expected What it should have returned.
 */
function ck( $label, $actual, $expected ) {
	global $fail, $total;

	++$total;
	$ok = $actual === $expected;

	if ( ! $ok ) { $fail++; }

	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";

	if ( ! $ok ) {
		echo '       expected: ' . var_export( $expected, true ) . "\n";
		echo '       actual:   ' . var_export( $actual, true ) . "\n";
	}
}

/* ---- reading a written file back ---------------------------------------- */

/**
 * A written file parsed back into rows, the way a spreadsheet would read it.
 *
 * The BOM is stripped here rather than ignored, so the assertions about it are the ones that
 * test it and no other assertion accidentally passes because of it.
 *
 * @param string $csv The file.
 * @return array[] Rows of cells.
 */
function rows_of( $csv ) {
	$body = ( 0 === strpos( $csv, WPCPM_Institution_Export::BOM ) ) ? substr( $csv, 3 ) : $csv;
	$body = rtrim( $body, "\r\n" );

	if ( '' === $body ) { return array(); }

	$out = array();

	foreach ( explode( "\r\n", $body ) as $line ) { $out[] = str_getcsv( $line, ',', '"', '' ); }

	return $out;
}

/** One column of a parsed file, by its position in the header row. */
function column_of( array $rows, $index ) {
	$out = array();

	foreach ( array_slice( $rows, 1 ) as $row ) { $out[] = $row[ $index ] ?? null; }

	return $out;
}

/** Where a heading sits in the header row, or -1. */
function heading_at( array $rows, $heading ) {
	$found = isset( $rows[0] ) ? array_search( $heading, $rows[0], true ) : false;

	return false === $found ? -1 : (int) $found;
}

function has( $haystack, $needle ) { return false !== strpos( (string) $haystack, (string) $needle ); }

/* ---- the fixture -------------------------------------------------------- */

$A = 'recINSTAAA0000001';

$GLOBALS['acting'] = $A;

/**
 * One index row, in the shape the students sync writes.
 *
 * @param string $record Students record ID.
 * @param string $name   Full name.
 * @param string $status Airtable status.
 * @param string $start  Start date.
 * @param array  $extra  Overrides.
 * @return array
 */
function row( $record, $name, $status, $start, array $extra = array() ) {
	return $extra + array(
		'record_id'      => $record,
		'name'           => $name,
		'email'          => strtolower( str_replace( ' ', '.', $name ) ) . '@example.test',
		'email_key'      => strtolower( str_replace( ' ', '.', $name ) ) . '@example.test',
		'status'         => $status,
		'institution'    => 'recINSTAAA0000001',
		'start'          => $start,
		'end'            => '',
		'has_mentor'     => false,
		'username'       => '',
		'field_of_study' => '',
		'tutor'          => '',
		'import_key'     => '',
		'reports'        => array(),
		'user_id'        => 0,
	);
}

$GLOBALS['index'][ $A ] = array(
	'read' => 1756900000,
	'rows' => array(
		'recSTU00000000001' => row(
			'recSTU00000000001',
			'Ana Example',
			'In Sensei',
			'2026-02-10',
			array(
				'reports'        => array( 'recREP00000000001' ),
				'user_id'        => 11,
				'username'       => 'anafi',
				'field_of_study' => 'Computer Science',
				'tutor'          => 'Dr. Ruiz',
				'end'            => '2026-08-10',
				// The disclosure, on the row itself. The real index's `clean()` drops it; this
				// stub deliberately does not, because what is being asserted is that the export
				// never prints it whatever the row it is handed carries.
				'accessibility'  => 'Uses a screen reader',
			)
		),
		'recSTU00000000002' => row( 'recSTU00000000002', 'Bruno Kowalski', 'In Sensei 50h', '2026-02-11' ),
		// A name from before the import refused one starting with a formula character. It is in
		// the base, it belongs to a real person, and it has to come out of the export as text.
		'recSTU00000000003' => row(
			'recSTU00000000003',
			'=cmd|\' /C calc\'!A0',
			'Graduate',
			'2025-09-01',
			array( 'reports' => array( 'recREP00000000003' ), 'user_id' => 13 )
		),
		'recSTU00000000004' => row( 'recSTU00000000004', 'Dana Nowak', 'Not moving forward', '' ),
		'recSTU00000000005' => row( 'recSTU00000000005', 'Spammer', 'SPAM', '2026-02-10' ),
		'recSTU00000000006' => row( 'recSTU00000000006', 'Twice Over', 'Duplicated', '2026-02-10' ),
		'recSTU00000000007' => row(
			'recSTU00000000007',
			'Ewa Zielinska',
			'In Sensei',
			'2026-02-12',
			array( 'reports' => array( 'recREP00000000007' ), 'user_id' => 14, 'tutor' => '-Smith' )
		),
	),
);

$GLOBALS['umeta'][11] = array(
	WPCPM_Students_Sync::META_PROGRAM => array(
		'name'          => 'Ana Example',
		'email'         => 'ana.example@example.test',
		'program'       => 'In Sensei',
		'team'          => 'Documentation, Polyglots',
		'website'       => 'https://ana.example.test/',
		// One array key away from the two that are read. A loop over this block would print it.
		'accessibility' => 'Uses a screen reader',
	),
	WPCPM_Students_Sync::META_MENTOR  => array( 'name' => 'Marta Mentor', 'email' => 'marta@example.test' ),
);

$GLOBALS['umeta'][14] = array(
	WPCPM_Students_Sync::META_PROGRAM => array( 'program' => 'In Sensei', 'team' => '', 'website' => '' ),
);

// A student the Students table has no row for at all: the dashboard's fifth list. Their card is
// drawn from the program block alone, and so is their export.
$GLOBALS['umeta'][21] = array(
	WPCPM_Students_Sync::META_PROGRAM => array(
		'name'    => 'Iker Reports-Only',
		'program' => 'In Sensei 50h',
		'team'    => 'Training',
		'website' => 'https://iker.example.test/',
		'start'   => '2026-03-01',
	),
);

/** The decision the fence would return for a member of this institution. */
function allowed_for( $record ) {
	return WPCPM_Institution_Policy::decide( WPCPM_Institution_Policy::ACT_EXPORT, WPCPM_Institution_Policy::subject_institution( $record ) );
}

echo "\n=== The BOM, and one file per call ===\n";

$csv = WPCPM_Institution_Export::csv( array( array( 'Student' ), array( 'Ana' ) ) );

// Three bytes, and they are the first three. A file that carries them anywhere else carries
// them nowhere useful: Excel looks at the start of the file and nowhere else.
ck( 'the file opens with the UTF-8 byte order mark', substr( $csv, 0, 3 ), "\xEF\xBB\xBF" );
ck( 'the mark is EF BB BF and not another encoding\'s', bin2hex( substr( $csv, 0, 3 ) ), 'efbbbf' );

// One BOM. A second one inside the file is two characters a spreadsheet prints in a cell.
ck( 'the mark appears exactly once', substr_count( $csv, WPCPM_Institution_Export::BOM ), 1 );
ck( 'the heading follows it immediately', substr( $csv, 3, 7 ), 'Student' );

// RFC 4180 says CRLF, and Notepad and a handful of Windows tools show a bare-newline file as
// one very long line. A school that opens the file in the wrong thing first should still see rows.
ck( 'rows end CRLF', substr_count( $csv, "\r\n" ), 2 );
ck( 'and the file ends with one', substr( $csv, -2 ), "\r\n" );

echo "\n=== Formula characters are neutralised, never refused ===\n";

// Each of the four begins a formula in Excel, LibreOffice and Google Sheets alike. The apostrophe
// is the one prefix all three read as "the rest of this is text", and all three strip it again on
// display, so the school sees the value that is in the base.
ck( 'a leading equals sign is prefixed', WPCPM_Institution_Export::cell( '=1+1' ), "'=1+1" );
ck( 'a leading plus is prefixed', WPCPM_Institution_Export::cell( '+1' ), "'+1" );
ck( 'a leading hyphen is prefixed', WPCPM_Institution_Export::cell( '-Smith' ), "'-Smith" );
ck( 'a leading at sign is prefixed', WPCPM_Institution_Export::cell( '@SUM(A1)' ), "'@SUM(A1)" );

// The value survives the prefix. Neutralizing is not sanitizing: nothing is dropped, so the
// school can still read what the base holds and a program manager can still find the row.
ck( 'the original text is kept whole after the prefix', substr( WPCPM_Institution_Export::cell( '=cmd|x' ), 1 ), '=cmd|x' );

// Excel trims a cell before deciding whether it is a formula, so a first-character test alone
// would let a space in front of the equals sign through - the same attack with padding.
ck( 'a space before the equals sign does not get it past', WPCPM_Institution_Export::cell( ' =1+1' ), "' =1+1" );
ck( 'nor does a tab', WPCPM_Institution_Export::cell( "\t=1+1" ), "'\t=1+1" );
ck( 'nor a carriage return', WPCPM_Institution_Export::cell( "\r=1+1" ), "'\r=1+1" );

// An address is the common value holding an at sign, and it holds it in the middle. Prefixing
// every address would put an apostrophe in front of every mentor's email on every export.
ck( 'an at sign anywhere but the front is left alone', WPCPM_Institution_Export::cell( 'ana@example.test' ), 'ana@example.test' );
ck( 'so is a hyphen inside a date', WPCPM_Institution_Export::cell( '2026-02-10' ), '2026-02-10' );
ck( 'and an ordinary name is untouched', WPCPM_Institution_Export::cell( 'Ana Example' ), 'Ana Example' );

ck( 'an empty cell stays empty rather than becoming an apostrophe', WPCPM_Institution_Export::cell( '' ), '' );
ck( 'whitespace alone is not a formula', WPCPM_Institution_Export::cell( '   ' ), '   ' );
ck( 'an array is a cell with nothing in it, not a warning', WPCPM_Institution_Export::cell( array( 'x' ) ), '' );
ck( 'a number is written as itself', WPCPM_Institution_Export::cell( 87.5 ), '87.5' );

// Headings go through the same function, because a translation is somebody else's string: the
// day a locale renders a heading starting with a hyphen, the file must still be a table.
$headed = rows_of( WPCPM_Institution_Export::csv( array( array( '-Total', 'Student' ), array( 'x', 'y' ) ) ) );
ck( 'a heading is neutralised like any other cell', $headed[0][0], "'-Total" );

echo "\n=== Quoting is fputcsv's, not a hand-rolled join ===\n";

$quoted = WPCPM_Institution_Export::csv( array( array( 'Docs, Polyglots', 'say "hi"', 'C:\\path\\', "line\nbreak" ) ) );
$read   = str_getcsv( substr( $quoted, 3, -2 ), ',', '"', '' );

// A comma inside a cell is ordinary here: a student on two contribution teams has one.
ck( 'a comma inside a cell survives the round trip', $read[0], 'Docs, Polyglots' );
ck( 'so does a quotation mark', $read[1], 'say "hi"' );

// PHP's default escape is a backslash, which is not part of CSV at all and makes a Windows path
// unreadable to every other parser. RFC 4180 has one escape, the doubled quotation mark.
ck( 'a backslash is not doubled or escaped', $read[2], 'C:\\path\\' );
ck( 'a newline inside a quoted cell survives', $read[3], "line\nbreak" );

echo "\n=== The roster export is the roster ===\n";

$decision = allowed_for( $A );
$matrix   = WPCPM_Institution_Export::roster_matrix( $A, '', $decision );
$file     = rows_of( WPCPM_Institution_Export::csv( $matrix ) );

ck( 'the fence is asked with the export action', $GLOBALS['asked'][ count( $GLOBALS['asked'] ) - 1 ][0], 'export' );

ck(
	'the header is every column, in order',
	$file[0],
	array( 'Roster group', 'Student', 'Program', 'Start date', 'End date', 'Cohort', 'Mentor', 'WordPress.org', 'Team', 'Website', 'Field of study', 'Tutor', 'Hours' )
);

// Five people, not seven. SPAM is somebody's abuse of the public form and Duplicated is a row
// naming a student who is already on the list; asking a school to explain either is asking it
// to explain a stranger.
ck( 'five students, the SPAM and Duplicated rows dropped', count( $file ) - 1, 5 );
ck( 'the SPAM row is not in the file', has( implode( '|', array_map( 'implode', array_fill( 0, count( $file ), '|' ), $file ) ), 'Spammer' ), false );
ck( 'nor the Duplicated one', has( implode( '|', array_map( 'implode', array_fill( 0, count( $file ), '|' ), $file ) ), 'Twice Over' ), false );

// The groups in the dashboard's order, so the file reads top to bottom the way the page does.
ck(
	'rows come out in the groups, in the screen\'s order',
	column_of( $file, 0 ),
	array( 'Current', 'Current', 'Waiting for a mentor', 'Finished', 'Not on the program now' )
);

// The apostrophe is in the file, so a plain CSV parser reads it back. That is the point of it:
// a spreadsheet strips it on display and refuses to evaluate what follows, so the school sees
// the name the base holds and Excel does not run it.
ck(
	'and the students with them, the formula name neutralised',
	column_of( $file, 1 ),
	array( 'Ana Example', 'Ewa Zielinska', 'Bruno Kowalski', '\'=cmd|\' /C calc\'!A0', 'Dana Nowak' )
);

ck( 'the neutralised name is quoted as one cell, not split at its spaces', has( WPCPM_Institution_Export::csv( $matrix ), '"\'=cmd|\' /C calc\'!A0"' ), true );
ck( 'a tutor beginning with a hyphen is neutralised too', has( WPCPM_Institution_Export::csv( $matrix ), "'-Smith" ), true );

ck( 'the program is the label, not the raw status', $file[1][2], 'WordPress Credits Program 150h' );
// The roster page prints this student's pipeline status as "Not continuing"; the file keeps the
// base's own words, which are what a school's spreadsheet is filtered and counted by.
ck( 'a pipeline status the page puts in plain words is still the base\'s own word in the file', $file[5][2], 'Not moving forward' );
ck( 'the dates are the base\'s ISO strings, which every locale reads as dates', array( $file[1][3], $file[1][4] ), array( '2026-02-10', '2026-08-10' ) );
ck( 'the cohort is derived from the start date', $file[1][5], 'January to June 2026' );
ck( 'a row with no start date says so rather than guessing', $file[5][5], 'No start date' );
ck( 'the mentor is a name from the cached card', $file[1][6], 'Marta Mentor' );
ck( 'the WordPress.org cell is the handle, not the profile URL', $file[1][7], 'anafi' );
ck( 'the team comes from the cached program block', $file[1][8], 'Documentation, Polyglots' );
ck( 'and so does the website', $file[1][9], 'https://ana.example.test/' );
ck( 'a student with no account has no mentor and no team rather than a notice', array( $file[3][6], $file[3][8] ), array( '', '' ) );

echo "\n=== What is not in the roster file ===\n";

$raw = WPCPM_Institution_Export::csv( $matrix );

// The one column this module exists to keep out. It is on the Students table and inside the
// cached program block, so both sources these cells are built from carry it; it was disclosed
// to the program to be accommodated, not to the school.
ck( 'no column is named accessibility', heading_at( $file, 'Accessibility needs' ), -1 );
ck( 'the word appears nowhere in the file', false !== stripos( $raw, 'accessib' ), false );
ck( 'and neither does the disclosure itself', has( $raw, 'Uses a screen reader' ), false );

// Grades are on one screen and in one file. A roster export carrying them would hand a school a
// grade list of a whole cohort for one click, which is the difference between reading a record
// and ranking students on the program's data.
ck( 'no grade column is in the roster file', heading_at( $file, 'Open source basics and WordPress' ), -1 );
ck( 'not one of the eleven', count( array_intersect( $file[0], array_values( WPCPM_Institution_Export::grade_columns( '150h' ) ) ) ), 0 );

// The student card writes its rows out one at a time and has no address among them either: a
// school reaching its own students is not what the program's roster is for.
ck( 'there is no email column', heading_at( $file, 'Email' ), -1 );
ck( 'and no address is in the file', has( $raw, '@example.test' ), false );

// A days-left number is wrong the day after the file is written; an end date is true for as
// long as the file is.
ck( 'there is no days-left column', heading_at( $file, 'Days left' ), -1 );

echo "\n=== The cohort narrows before anything is written ===\n";

$spring = rows_of( WPCPM_Institution_Export::csv( WPCPM_Institution_Export::roster_matrix( $A, '2026-H1', $decision ) ) );

ck( 'January to June 2026 holds three of the five', count( $spring ) - 1, 3 );
ck( 'the graduate who started in 2025 is not among them', has( implode( '|', $spring[1] ) . implode( '|', $spring[2] ) . implode( '|', $spring[3] ), 'calc' ), false );

$none = rows_of( WPCPM_Institution_Export::csv( WPCPM_Institution_Export::roster_matrix( $A, WPCPM_Cohort::NONE, $decision ) ) );

ck( 'the no-start-date bucket is a cohort like any other', column_of( $none, 1 ), array( 'Dana Nowak' ) );

$empty = rows_of( WPCPM_Institution_Export::csv( WPCPM_Institution_Export::roster_matrix( $A, '2030-H1', $decision ) ) );

// A header and nothing under it. An institution with nobody in a semester gets a file saying
// what would have been in it, which is a different thing from being refused.
ck( 'a cohort with nobody in it is still a file with headings', count( $empty ), 1 );
ck( 'and the headings are the whole list', count( $empty[0] ), 13 );

echo "\n=== The fence, and the field scope it may one day carry ===\n";

$GLOBALS['allowed'] = false;
$refused            = WPCPM_Institution_Export::roster_matrix( $A, '', allowed_for( $A ) );

// Not an empty file: an empty matrix. The handler tells "no columns permitted" from "no
// students" and refuses the first, because a refusal that arrives as a valid empty CSV is a
// file a school might keep and believe.
ck( 'a refused decision writes no matrix at all', $refused, array() );
$GLOBALS['allowed'] = true;

$GLOBALS['fields'] = array( 'site|cohort', 'students|Full Name' );
$narrow            = rows_of( WPCPM_Institution_Export::csv( WPCPM_Institution_Export::roster_matrix( $A, '2026-H1', allowed_for( $A ) ) ) );

// `scope()` keeps the caller's order, not the fields list's, so a ground that names its columns
// in any order cannot reshuffle the file's columns under the reader.
ck( 'a scoped decision keeps only its columns, in the export\'s order', $narrow[0], array( 'Student', 'Cohort' ) );
ck( 'and the cells follow the headings', $narrow[1], array( 'Ana Example', 'January to June 2026' ) );
$GLOBALS['fields'] = null;

echo "\n=== The single-student export ===\n";

$student = new WP_User( 11, 'Ana Example', 'ana.example@example.test' );
$grades  = array(
	'Open source basics and WordPress - final grade' => 92.5,
	'How decisions are made in the WordPress project - final grade' => 0,
	'Beginner WordPress Developer'                  => 78,
	// A column the form does not ask on this track, and one it never asks at all. Neither may
	// reach the file: the columns are the form's list, not whatever the record happens to hold.
	'Hours'                                         => 150,
	'Accessibility needs'                           => 'Uses a screen reader',
);

$one  = WPCPM_Institution_Export::student_matrix( 11, allowed_for( $A ), $grades, $student );
$card = rows_of( WPCPM_Institution_Export::csv( $one ) );

ck( 'the file is a header and one student', count( $card ), 2 );

// The same shape as the roster export, so a school can file one under the other. A two-column
// "field, value" layout - the obvious way to write one record out - could not be.
ck( 'the first thirteen columns are the roster export\'s, in its order', array_slice( $card[0], 0, 13 ), $file[0] );
ck( 'then this track\'s eleven grades', count( $card[0] ), 24 );

ck( 'the student is the one asked for', $card[1][1], 'Ana Example' );
ck( 'and the row carries the roster group the card sits under', $card[1][0], 'Current' );

ck( 'a grade is written out', $card[1][ heading_at( $card, 'Open source basics and WordPress' ) ], '92.5' );

// A final grade of 0 is a grade. An empty cell would turn a mark somebody earned into a course
// they never took, which is the difference between a record and an accusation.
ck( 'a grade of zero prints as zero, not as blank', $card[1][ heading_at( $card, 'How decisions are made in the WordPress project' ) ], '0' );
ck( 'a course mark is a column of its own', $card[1][ heading_at( $card, 'Beginner WordPress Developer' ) ], '78' );

// Absent from the record is not zero either: nobody has entered it.
ck( 'a grade nobody has entered is empty rather than zero', $card[1][ heading_at( $card, 'Community meeting etiquette' ) ], '' );

$raw_card = WPCPM_Institution_Export::csv( $one );

ck( 'accessibility is in no column of this file either', false !== stripos( $raw_card, 'accessib' ), false );
ck( 'and the disclosure is in no cell, although the record handed one over', has( $raw_card, 'Uses a screen reader' ), false );
ck( 'hours are not a column here, whatever the record holds', heading_at( $card, 'Hours contributed' ), -1 );
ck( 'nor is the student\'s own address', has( $raw_card, '@example.test' ), false );

echo "\n=== One student, one track's worth of grades ===\n";

// A student waiting to graduate is filed with the grades of the course she took, the form the
// school's copy of her card draws, rather than the 150-hour form every student on no track reads.
$GLOBALS['umeta'][11][ WPCPM_Students_Sync::META_PROGRAM ]['program'] = 'Pending graduation';
$GLOBALS['umeta'][11][ WPCPM_Students_Sync::META_COURSE ]             = 'In Sensei 50h';

$pending_card = rows_of( WPCPM_Institution_Export::csv( WPCPM_Institution_Export::student_matrix( 11, allowed_for( $A ), $grades, $student ) ) );

ck( 'a pending 50-hour student\'s file carries the 50-hour form\'s three grades', count( $pending_card[0] ), 16 );
ck( 'and the Program column still says what her badge says', $pending_card[1][ heading_at( $pending_card, 'Program' ) ], 'Pending graduation' );

$GLOBALS['umeta'][11][ WPCPM_Students_Sync::META_COURSE ] = '';

ck( 'with no course known, the long form\'s eleven, as before',
	count( rows_of( WPCPM_Institution_Export::csv( WPCPM_Institution_Export::student_matrix( 11, allowed_for( $A ), $grades, $student ) ) )[0] ), 24 );

unset( $GLOBALS['umeta'][11][ WPCPM_Students_Sync::META_COURSE ] );
$GLOBALS['umeta'][11][ WPCPM_Students_Sync::META_PROGRAM ]['program'] = 'In Sensei';

ck( 'the 150-hour form asks eleven', count( WPCPM_Institution_Export::grade_columns( '150h' ) ), 11 );

// Fewer courses, fewer columns. The file's shape follows the form the student actually filled
// in, so a 50-hour student's export has no blank columns for courses nobody asked them to take.
ck( 'the 50-hour form asks three', count( WPCPM_Institution_Export::grade_columns( '50h' ) ), 3 );
ck( 'the developer track asks the long form\'s eleven', count( WPCPM_Institution_Export::grade_columns( 'dev' ) ), 11 );
ck( 'every grade column is keyed on the Students Reports table', array_unique( array_map( function ( $key ) { return substr( $key, 0, 8 ); }, array_keys( WPCPM_Institution_Export::grade_columns( '150h' ) ) ) ), array( 'reports|' ) );

// The form's own list, read through `fields()`, so the base's spelling of these columns stays
// settled in one file. The trailing " - final grade" is part of the column name and not of the heading.
ck( 'the column names are the base\'s', array_key_exists( 'reports|Open source basics and WordPress - final grade', WPCPM_Institution_Export::grade_columns( '150h' ) ), true );
ck( 'and the headings are the course names a person reads', WPCPM_Institution_Export::grade_columns( '150h' )['reports|Open source basics and WordPress - final grade'], 'Open source basics and WordPress' );

// A Track Builder question can be flagged "Kept off everything an institution reads", which the
// student card honors through `for_institution()`. The file honors it too, or the flag would be a
// promise kept on one surface and broken on the other, and the one it is broken on is the file a
// school keeps (the final review of T3c).
$GLOBALS['form_fields'] = array(
	'Private mark' => array( 'label' => 'A mark the school does not see', 'type' => 'number', 'group' => 'onboarding', 'hide_from_institution' => true ),
	'Course mark'  => array( 'label' => 'A course mark', 'type' => 'number', 'group' => 'onboarding' ),
);

ck( 'a grade flagged to be kept off everything an institution reads is no column of the file, and an unflagged one still is',
    WPCPM_Institution_Export::grade_columns( 'authored' ), array( 'reports|Course mark' => 'A course mark' ) );

unset( $GLOBALS['form_fields'] );

$unmentored = rows_of( WPCPM_Institution_Export::csv( WPCPM_Institution_Export::student_matrix( 14, allowed_for( $A ), array(), new WP_User( 14, 'Ewa Zielinska' ) ) ) );

ck( 'a 150-hour student with no report record still gets every grade column', count( $unmentored[0] ), 24 );

// A student waiting for a mentor has no Students Reports row at all, because the automation
// that creates one fires on the assignment. Empty grade columns are the truth about them; a
// refusal would make "waiting for a mentor" an unexportable state, which for a school's first
// term is most of its roster.
ck( 'and every one of them is empty', array_unique( array_slice( $unmentored[1], 13 ) ), array( '' ) );

echo "\n=== A student the Students table has no row for ===\n";

$iker = rows_of(
	WPCPM_Institution_Export::csv(
		WPCPM_Institution_Export::student_matrix( 21, allowed_for( $A ), array(), new WP_User( 21, 'Iker Reports-Only' ) )
	)
);

// The dashboard's fifth list: an account the sync could only place from the reports side. Their
// card is drawn from the program block alone and so is their file, or a school would be told a
// student it sent does not exist.
ck( 'their name comes from the account', $iker[1][1], 'Iker Reports-Only' );
ck( 'their program comes from the cached block', $iker[1][2], 'WordPress Credits Program 50h' );
ck( 'their team and website come with it', array( $iker[1][8], $iker[1][9] ), array( 'Training', 'https://iker.example.test/' ) );
ck( 'and the roster group is empty, because they are on no roster row', $iker[1][0], '' );
ck( 'the 50-hour form gives them sixteen columns', count( $iker[0] ), 16 );

echo "\n=== The two lists that have to agree ===\n";

// The link between the screen's columns and the file's is this assertion rather than a shared
// array: the headings and the values legitimately differ, and one shared array would force a
// screen's phrasing on a file. What must not differ is which Airtable column each key names.
ck(
	'every column on the roster screen has a column in the export',
	array_values( array_diff( array_keys( WPCPM_Institution_Roster_View::columns() ), array_keys( WPCPM_Institution_Export::columns() ) ) ),
	array()
);

// A rename on either side has to fail something. Without this the link that carries the cohort
// would quietly stop matching and every export would be of the whole roster.
ck( 'the cohort argument is the roster view\'s', WPCPM_Institution_Export::ARG_COHORT, WPCPM_Institution_Roster_View::ARG_COHORT );

// The groups are the index's and the headings are the screen's, so a group added to
// either shows up in the file under its own name instead of being dropped.
ck( 'the group column uses the screen\'s headings', array_values( WPCPM_Institution_Roster_View::group_labels() ), array( 'Waiting for a decision', 'Current', 'Waiting for a mentor', 'Finished', 'Not on the program now' ) );

// The four characters are one rule with two halves: the import refuses them, the export
// neutralizes them. Listed as data so the two halves can be read side by side.
ck( 'the formula characters are the four the import refuses', WPCPM_Institution_Export::FORMULA_LEADERS, array( '=', '+', '-', '@' ) );

echo "\n=== The sample list ===\n";

$sample_body = "\xEF\xBB\xBFname,email,field_of_study,tutor\r\nAna Example,ana@example.test,Technology & Engineering,Tutor Example\r\n";

ck( 'the action and the file name', array( WPCPM_Institution_Export::ACTION_SAMPLE, WPCPM_Institution_Export::sample_filename() ), array( 'wpcpm_import_sample', 'students-sample.csv' ) );
ck( 'the file is the four headers and one example row, with the mark first and CRLF between', WPCPM_Institution_Export::sample_csv(), $sample_body );
ck( 'it is made in PHP: no sample file is kept in the repository', array(
	file_exists( WPCPM_PLUGIN_DIR . 'students-sample.csv' ),
	file_exists( WPCPM_PLUGIN_DIR . 'docs/students-sample.csv' ),
	file_exists( WPCPM_PLUGIN_DIR . 'assets/students-sample.csv' ),
), array( false, false, false ) );

$GLOBALS['hooks'] = array();
WPCPM_Institution_Export::init();
ck( 'the handler is registered beside the two exports, for a signed-in reader only', $GLOBALS['hooks'], array( 'admin_post_wpcpm_export_roster', 'admin_post_wpcpm_export_student', 'admin_post_wpcpm_import_sample' ) );

// The link: nonced, and keyed to the institution it is for, as the import's own forms are.
$member_url = 'https://example.test/wp-admin/admin-post.php?action=wpcpm_import_sample&_wpnonce=nonce-wpcpm_import_sample_' . $A;
ck( 'the link a member is given is the handler, with a nonce keyed to their institution', WPCPM_Institution_Export::sample_url( $A ), $member_url );

// A manager's switcher has to travel, or the nonce the handler checks is keyed to another school.
$GLOBALS['manager'] = true;
ck( 'a manager\'s link also names the institution the page shows, as the import form\'s own address does',
	WPCPM_Institution_Export::sample_url( $A ),
	'https://example.test/wp-admin/admin-post.php?action=wpcpm_import_sample&wpcpm_institution_view=' . $A . '&_wpnonce=nonce-wpcpm_import_sample_' . $A );
$GLOBALS['manager'] = false;

/** Run the handler and say how it ended: the file it would have sent never gets here, a refusal does. */
function sample_attempt( array $over = array() ) {
	$GLOBALS['referer'] = array();
	$GLOBALS['asked']   = array();
	$GLOBALS['allowed'] = isset( $over['allowed'] ) ? $over['allowed'] : true;
	$GLOBALS['acting']  = isset( $over['acting'] ) ? $over['acting'] : $GLOBALS['fixture_institution'];
	$GLOBALS['imports_on'] = isset( $over['imports'] ) ? $over['imports'] : true;

	try {
		WPCPM_Institution_Export::handle_sample();
	} catch ( Exception $e ) {
		return $e->getMessage();
	}

	return 'sent';
}

$GLOBALS['fixture_institution'] = $A;
$refusal = 'wp_die:403:That record is not on your roster.';

ck( 'an account refused ACT_ADD_STUDENT is refused with the one message', sample_attempt( array( 'allowed' => false ) ), $refusal );
ck( 'the question was the import\'s own, asked of the institution the page resolved', $GLOBALS['asked'], array( array( 'add_student', $A ) ) );
ck( 'an account that resolves to no institution is refused the same way', sample_attempt( array( 'acting' => '' ) ), $refusal );
ck( 'and so is every account while this site takes no imports', sample_attempt( array( 'imports' => false ) ), $refusal );

// The nonce is the institution's, as the import's handlers key theirs, and it is checked on the way to the file.
$GLOBALS['allowed'] = true;
$GLOBALS['referer'] = array();
$child = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' sample-child 2>/dev/null' );

ck( 'an allowed member is sent the sample list, byte for byte', $child, $sample_body );

$handler_src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-export.php' );
$body        = '';
if ( preg_match( '/public static function handle_sample\(\)\s*\{(.*?)\n\t\}\n/s', $handler_src, $m ) ) { $body = $m[1]; }

ck( 'the handler decides ACT_ADD_STUDENT, then checks the nonce keyed to that institution, then sends',
	1 === preg_match( '/ACT_ADD_STUDENT.*check_admin_referer\( self::ACTION_SAMPLE \. \'_\' \. \$institution \).*self::send\( self::sample_csv\(\), self::sample_filename\(\) \)/s', $body ), true );
ck( 'and it reads nothing else from the request: the institution is the page\'s answer, never a posted value',
	array( has( $body, '$_POST' ), has( $body, '$_GET' ), has( $body, '$_REQUEST' ), has( $body, 'WPCPM_Request::' ) ), array( false, false, false, false ) );

echo "\n=== A tutor's hand-made posts to the exports are refused (Institutions release 1) ===\n";

// The policy here is this suite's stand-in, so a tutor is the account it refuses: the real rule, that a tutor
// holds the four view grounds and neither export row nor the import's is among them, is
// `bin/test-institution-policy.php`'s. What this suite holds is the three handlers' half: each asks the policy
// first, refuses on its no with the one message, and writes nothing and sends no file (the stand-in's claim()
// would refuse the grades' read too).
if ( ! function_exists( 'get_userdata' ) ) {
	function get_userdata( $id ) { return new WP_User( (int) $id, 'Ana Example', 'ana.example@example.test' ); }
}
$GLOBALS['acting']     = $A;
$GLOBALS['imports_on'] = true;
$GLOBALS['allowed']    = false;
$GLOBALS['asked']      = array();
$GLOBALS['referer'] = array();
$tutor_refusal      = 'wp_die:403:That record is not on your roster.';
$_GET               = array( WPCPM_Institution_Export::ARG_STUDENT => '11' );
$ended              = array();
foreach ( array( 'handle_roster', 'handle_student', 'handle_sample' ) as $handler ) {
	try {
		call_user_func( array( 'WPCPM_Institution_Export', $handler ) );
		$ended[ $handler ] = 'sent';
	} catch ( Exception $e ) {
		$ended[ $handler ] = $e->getMessage();
	}
}
ck( 'a tutor\'s roster export, student export and sample list are each refused with the one message', $ended, array( 'handle_roster' => $tutor_refusal, 'handle_student' => $tutor_refusal, 'handle_sample' => $tutor_refusal ) );
ck( 'each asked the policy for its own action: export, export, add_student', array_column( $GLOBALS['asked'], 0 ), array( 'export', 'export', 'add_student' ) );
$GLOBALS['allowed'] = true;
$_GET               = array();
$GLOBALS['acting']  = $A;

echo "\n=== Once the site keeps the record ===\n";

/**
 * What a run in site mode needs and the suite above did not: the reader (its one test of the mode, and an enrollment
 * by any key it holds), the record's keys, and an Airtable client that records whatever is asked of it, so that "asked
 * nothing" is a fact of the run and not of a missing class. Declared once, when first asked for, so every check above
 * ran with none of them.
 */
function declare_site_stand_ins() {
	if ( ! class_exists( 'WPCPM_People' ) ) {
		/** The reader, from the suite's globals. */
		class WPCPM_People {
			const SOURCE_RECORD = 'record';
			public static function on_site() { return ! empty( $GLOBALS['on_site'] ); }
			public static function enrollment( $key, $source = '' ) {
				foreach ( $GLOBALS['site_enrollments'] ?? array() as $enrollment ) {
					if ( in_array( trim( (string) $key ), $enrollment['keys'], true ) ) {
						return $enrollment;
					}
				}
				return null;
			}
		}
	}
	if ( ! class_exists( 'WPCPM_Settings' ) ) {
		/** The settings the copies' read of a report takes its table from. */
		class WPCPM_Settings {
			public static function get() { return array( 'reports_table' => 'tblReports' ); }
		}
	}
	if ( ! class_exists( 'WPCPM_Airtable' ) ) {
		/** A client that records every request and answers none. */
		class WPCPM_Airtable {
			public function __construct( $settings = array() ) { $GLOBALS['airtable_asked'][] = 'client'; }
			public function get_record( $table, $id ) {
				$GLOBALS['airtable_asked'][] = 'get_record ' . $table . ' ' . $id;
				return new WP_Error( 'wpcpm_test_no_network', 'No request is answered here.' );
			}
		}
	}
	if ( ! function_exists( 'get_transient' ) ) {
		function get_transient( $key ) { return false; }
		function set_transient( $key, $value, $ttl = 0 ) { return true; }
	}
	if ( ! function_exists( 'sanitize_title' ) ) {
		function sanitize_title( $text ) { return trim( strtolower( (string) preg_replace( '/[^A-Za-z0-9]+/', '-', (string) $text ) ), '-' ); }
		function sanitize_file_name( $name ) { return (string) $name; }
	}
	if ( ! function_exists( 'get_userdata' ) ) {
		function get_userdata( $id ) { return $GLOBALS['site_users'][ (int) $id ] ?? false; }
	}
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
}

/**
 * Two invented schools and account 61, imported from Airtable and placed by the record at School A, as the views write
 * her roster row and program row and as the record holds her enrollment: her answers to two course marks, one of them
 * kept off everything a school reads, her address, and a tutor whose own address the record holds beside the name.
 * School A's roster also holds a student registered on the site, who waits for a decision, and a graduate.
 */
function site_fixture() {
	$school_a = 'recSCHOOLA0000001';
	$row      = static function ( $key, $name, $status, array $extra ) use ( $school_a ) {
		return array_merge(
			array(
				'record_id' => $key, 'name' => $name, 'email' => '', 'email_key' => '', 'status' => $status, 'institution' => $school_a,
				'start' => '', 'end' => '', 'has_mentor' => false, 'username' => '', 'field_of_study' => '', 'tutor' => '',
				'mentor_name' => '', 'team' => '', 'website' => '', 'hours' => '', 'import_key' => '', 'reports' => array(),
				'user_id' => 0, 'touched' => 0,
			),
			$extra
		);
	};

	$GLOBALS['index'][ $school_a ] = array(
		'read' => 1788336000,
		'rows' => array(
			'recSTU0000000061B' => $row( 'recSTU0000000061B', '架空 花子', 'In Sensei', array(
				'email' => 'hanako.kakuu@example.edu', 'email_key' => 'hanako.kakuu@example.edu', 'start' => '2026-07-01', 'end' => '2026-12-31',
				'has_mentor' => true, 'username' => 'kakuuhanako', 'field_of_study' => 'Design & Creative Media', 'tutor' => 'Tutor Example',
				'mentor_name' => 'Mentor Example', 'team' => 'Polyglots', 'hours' => '12', 'reports' => array( 'recREP0000000061A' ), 'user_id' => 61,
			) ),
			'enrSITE0000000062' => $row( 'enrSITE0000000062', 'Źdźbło Łąkowe', '', array(
				'email' => 'zdzblo.lakowe@example.edu', 'email_key' => 'zdzblo.lakowe@example.edu', 'start' => '2026-10-01', 'end' => '2027-03-31',
				'field_of_study' => 'Technology & Engineering', 'tutor' => 'Tutor Example',
			) ),
			'recSTU0000000063B' => $row( 'recSTU0000000063B', 'Pădure Înaltă', 'Graduate', array(
				'email' => 'padure.inalta@example.edu', 'email_key' => 'padure.inalta@example.edu', 'start' => '2026-07-01', 'end' => '2026-08-31',
				'has_mentor' => true, 'tutor' => 'Tutor Example', 'mentor_name' => 'Mentor Example', 'hours' => '150', 'reports' => array( 'recREP0000000063A' ),
			) ),
		),
	);

	$GLOBALS['umeta'][61] = array(
		WPCPM_Students_Sync::META_PROGRAM => array(
			'record_id' => 'recREP0000000061A', 'name' => '架空 花子', 'email' => 'hanako.kakuu@example.edu', 'program' => 'In Sensei',
			'is_past' => false, 'start' => '2026-07-01', 'end' => '2026-12-31', 'institution' => $school_a, 'profile' => '',
			'username' => 'kakuuhanako', 'slack' => '', 'team' => 'Polyglots', 'website' => '', 'hours' => '12', 'link' => '',
			'tutor' => 'Tutor Example', 'field_of_study' => 'Design & Creative Media', 'accessibility' => '', 'report_files' => array(),
			'institution_source' => 'students',
		),
		WPCPM_Students_Sync::META_MENTOR  => array( 'record_id' => 'recMEN0000000071C', 'name' => 'Mentor Example', 'email' => 'mentor.example@example.org' ),
	);

	$GLOBALS['student_records'][61] = 'recREP0000000061A';
	$GLOBALS['site_users'][61]      = new WP_User( 61, '架空 花子', 'hanako.kakuu@example.edu' );
	$GLOBALS['site_enrollments']    = array(
		array(
			'keys'        => array( 'recREP0000000061A', 'recSTU0000000061B' ),
			'key'         => 'recREP0000000061A',
			'post_id'     => 9061,
			'user_id'     => 61,
			'name'        => '架空 花子',
			'email'       => 'hanako.kakuu@example.edu',
			'track'       => 'In Sensei',
			'status'      => 'In Sensei',
			'state'       => 'enrolled',
			'institution' => $school_a,
			'mentor'      => 'recMEN0000000071C',
			'tutor'       => array( 'name' => 'Tutor Example', 'email' => 'tutor.example@example.edu', 'official' => array() ),
			'start'       => '2026-07-01',
			'end'         => '2026-12-31',
			'hours'       => '12',
			'answers'     => array( 'Course mark A' => '71', 'Course mark B' => '88' ),
		),
	);

	// The track's two course marks: "Course mark A" kept off everything an institution reads, "Course mark B" not.
	$GLOBALS['form_fields'] = array(
		'Course mark A' => array( 'label' => 'Course mark A', 'type' => 'number', 'group' => 'onboarding', 'hide_from_institution' => true ),
		'Course mark B' => array( 'label' => 'Course mark B', 'type' => 'number', 'group' => 'onboarding' ),
	);
}

/**
 * The single-student export in site mode, as the child run sends it: the file, then what the Airtable client was asked.
 *
 * `stale-a` and `stale-b` are School A's and School B's members once more, with account 61's stamp left naming School
 * B while the record places her at School A, and the policy's rule that a subject is allowed only at the school it is
 * placed at; `stale-off-a` is School A's member so, with the setting off. Those runs print after the file whether the
 * student card draws the download link, asked as the card asks it (`ACT_EXPORT` on `cached_subject()` of the account's
 * key, and on the account's stamp with the setting off), and the subject of the handler's first decision.
 *
 * @param string $who `school-a`, `school-b`, `stale-a`, `stale-b` or `stale-off-a`.
 */
function site_child( $who ) {
	declare_site_stand_ins();
	site_fixture();

	$GLOBALS['on_site']        = 'stale-off-a' !== $who;
	$GLOBALS['allowed']        = true;
	$GLOBALS['airtable_asked'] = array();
	$GLOBALS['acting_school']  = in_array( $who, array( 'school-b', 'stale-b' ), true ) ? 'recSCHOOLB0000001' : 'recSCHOOLA0000001';
	$_GET                      = array( WPCPM_Institution_Export::ARG_STUDENT => '61' );

	if ( in_array( $who, array( 'stale-a', 'stale-b', 'stale-off-a' ), true ) ) {
		$GLOBALS['umeta'][61][ WPCPM_Students_Sync::META_INSTITUTION ] = 'recSCHOOLB0000001';
		$GLOBALS['decide_by_school']                                   = true;

		$link = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_EXPORT,
			$GLOBALS['on_site'] ? WPCPM_Institution_Roster::cached_subject( WPCPM_Mentor_Calls::student_record( 61 ), WPCPM_Institution_Roster::TYPE_REPORT ) : WPCPM_Institution_Policy::subject_student_account( 61 )
		);
		$first = count( $GLOBALS['asked'] );
		register_shutdown_function(
			static function () use ( $link, $first ) {
				echo "\n--link--" . json_encode( $link['allowed'] ) . "\n--first--" . json_encode( $GLOBALS['asked'][ $first ] ?? null );
			}
		);
	}

	register_shutdown_function(
		static function () {
			echo "\n--asked--" . json_encode( $GLOBALS['airtable_asked'] );
		}
	);

	try {
		WPCPM_Institution_Export::handle_student();
	} catch ( Exception $e ) {
		echo $e->getMessage();
	}
}

/**
 * One child run: the file or the refusal it ended with, and what the Airtable client was asked.
 *
 * @param string $who `school-a` or `school-b`.
 * @return array{0: string, 1: mixed}
 */
function site_child_run( $who ) {
	$out   = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' site-child ' . escapeshellarg( $who ) . ' 2>/dev/null' );
	$parts = explode( "\n--asked--", $out, 2 );

	return array( $parts[0], isset( $parts[1] ) ? json_decode( $parts[1], true ) : null );
}

/**
 * One child run with account 61's stamp left stale: whether the card draws the link, the file or the refusal, the
 * subject of the handler's first decision, and what the Airtable client was asked.
 *
 * @param string $who `stale-a`, `stale-b` or `stale-off-a`.
 * @return array{link: mixed, file: string, first: mixed, asked: mixed}
 */
function stale_child_run( $who ) {
	$out   = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' site-child ' . escapeshellarg( $who ) . ' 2>/dev/null' );
	$parts = explode( "\n--asked--", $out, 2 );
	$file  = explode( "\n--link--", $parts[0], 2 );
	$rest  = explode( "\n--first--", isset( $file[1] ) ? $file[1] : '', 2 );

	return array(
		'link'  => isset( $file[1] ) ? json_decode( $rest[0], true ) : null,
		'file'  => $file[0],
		'first' => isset( $rest[1] ) ? json_decode( $rest[1], true ) : null,
		'asked' => isset( $parts[1] ) ? json_decode( $parts[1], true ) : null,
	);
}

$school_a = 'recSCHOOLA0000001';

/**
 * Both files the setting leaves as they were while it is off: School A's roster and account 61's, with the record's
 * answers handed in as the claim's read would hand them.
 *
 * @return string[] By file.
 */
function site_files() {
	$decision = array( 'allowed' => true, 'ground' => 'member', 'institution' => 'recSCHOOLA0000001', 'fields' => null, 'why' => '' );

	return array(
		'roster'  => WPCPM_Institution_Export::csv( WPCPM_Institution_Export::roster_matrix( 'recSCHOOLA0000001', '', $decision ) ),
		'student' => WPCPM_Institution_Export::csv( WPCPM_Institution_Export::student_matrix( 61, $decision, array( 'Course mark A' => '71', 'Course mark B' => '88', 'Hours' => '12' ), new WP_User( 61, '架空 花子', 'hanako.kakuu@example.edu' ) ) ),
	);
}

site_fixture();
$off_absent = site_files();
declare_site_stand_ins();
$GLOBALS['on_site'] = false;
$off                = site_files();

ck( 'with the setting off both files are those of the code before', array_map( 'sha1', $off ), array(
	'roster'  => 'b3c1842541b6dc96fe816f2f7d78fd0de784d33e',
	'student' => 'f8c17aae17f45bc7513ce403ed25d7cfaef9db18',
) );
ck( 'and the same with the reader not loaded at all', array_map( 'sha1', $off_absent ), array_map( 'sha1', $off ) );

$GLOBALS['on_site'] = true;
$site_roster        = rows_of( site_files()['roster'] );
$site_roster_raw    = site_files()['roster'];

ck( 'School A\'s roster file holds the student registered on the site first, under "Waiting for a decision", with the other two', array(
	column_of( $site_roster, 1 ),
	column_of( $site_roster, 0 ),
), array( array( 'Źdźbło Łąkowe', '架空 花子', 'Pădure Înaltă' ), array( 'Waiting for a decision', 'Current', 'Finished' ) ) );
ck( 'and no email column, and no address: the students\', the tutor\'s or the mentor\'s', array(
	heading_at( $site_roster, 'Email' ),
	has( $site_roster_raw, '@' ),
), array( -1, false ) );

list( $site_file, $site_asked ) = site_child_run( 'school-a' );
$site_card                      = rows_of( $site_file );

ck( 'School A\'s member is sent account 61\'s file, its grade columns read by name from the enrollment\'s answers', array(
	count( $site_card ),
	$site_card[1][1] ?? null,
	$site_card[1][0] ?? null,
	$site_card[1][ heading_at( $site_card, 'Course mark B' ) ] ?? null,
), array( 2, '架空 花子', 'Current', '88' ) );
ck( 'the mark kept off everything a school reads is no column and no cell of the file', array(
	heading_at( $site_card, 'Course mark A' ),
	in_array( '71', $site_card[1] ?? array(), true ),
), array( -1, false ) );
ck( 'no email column, and no address in the file: hers, her tutor\'s, though the claim handed the tutor\'s, or her mentor\'s', array(
	heading_at( $site_card, 'Email' ),
	has( $site_file, '@' ),
	has( $site_file, 'tutor.example' ),
), array( -1, false, false ) );
ck( 'and Airtable was asked nothing: no client was made', $site_asked, array() );

list( $refused_file, $refused_asked ) = site_child_run( 'school-b' );

ck( 'School B\'s member, whose student\'s stale stamp names School B, is refused: the record places her at School A', array( $refused_file, $refused_asked ), array( 'wp_die:403:That record is not on your roster.', array() ) );

// The first, cheap decision of the export is the card's: a stamp left naming School B would otherwise draw School A's
// member a link the export then refused, and send School B's to the claim.
// With the setting off the first decision is the account's stamp's, as before, and the card's link with it.
$stale_a   = stale_child_run( 'stale-a' );
$stale_b   = stale_child_run( 'stale-b' );
$stale_off = stale_child_run( 'stale-off-a' );
ck( 'a stamp left naming School B while the record places her at School A: the card\'s link and the file agree, School A\'s member is given both and School B\'s neither, Airtable is asked nothing, and with the setting off the first decision is the stamp\'s as before', array(
	$stale_a['link'],
	count( rows_of( $stale_a['file'] ) ),
	rows_of( $stale_a['file'] )[1][1] ?? null,
	$stale_a['first'],
	$stale_b['link'],
	$stale_b['file'],
	$stale_b['first'],
	$stale_a['asked'],
	$stale_b['asked'],
	array( $stale_off['link'], $stale_off['file'], $stale_off['first'] ),
), array(
	true,
	2,
	'架空 花子',
	array( 'export', 'recREP0000000061A' ),
	false,
	'wp_die:403:That record is not on your roster.',
	array( 'export', 'recREP0000000061A' ),
	array(),
	array(),
	array( false, 'wp_die:403:That record is not on your roster.', array( 'export', 61 ) ),
) );

unset( $GLOBALS['form_fields'] );

// A student waiting to graduate, once the site keeps the record. Her status names no track, so her file's grade columns
// are the form of the track her enrollment holds, the form its report is drawn with, handed in from the claim's
// enrollment; the course her account keeps is the account's, kept from the enrollment it follows, and is not read.
$site_decision = array( 'allowed' => true, 'ground' => 'member', 'institution' => $school_a, 'fields' => null, 'why' => '' );
$site_pending  = static function ( $key, $track, array $values = array() ) use ( $site_decision ) {
	return rows_of( WPCPM_Institution_Export::csv( WPCPM_Institution_Export::student_matrix( 61, $site_decision, $values, new WP_User( 61, '架空 花子', 'hanako.kakuu@example.edu' ), $key, $track ) ) );
};
$long_grades   = array_values( WPCPM_Institution_Export::grade_columns( '150h' ) );
$fifty_grades  = array_values( WPCPM_Institution_Export::grade_columns( '50h' ) );
$fifty_answers = array();
foreach ( array_keys( WPCPM_Institution_Export::grade_columns( '50h' ) ) as $column ) {
	$fifty_answers[ substr( $column, strlen( 'reports|' ) ) ] = 'FIFTY-87';
}

$GLOBALS['index'][ $school_a ]['rows']['recSTU0000000061B']['status'] = 'Pending graduation';
$GLOBALS['umeta'][61][ WPCPM_Students_Sync::META_COURSE ]             = 'In Sensei 50h';
$long_with_course = $site_pending( 'recREP0000000061A', '150h' );
unset( $GLOBALS['umeta'][61][ WPCPM_Students_Sync::META_COURSE ] );
$long_no_course = $site_pending( 'recREP0000000061A', '150h' );

ck( 'a student waiting to graduate on the 150-hour track: her file carries its eleven grades, and the 50-hour course her account keeps changes nothing', array(
	array_slice( $long_with_course[0] ?? array(), 13 ),
	count( array_slice( $long_with_course[0] ?? array(), 13 ) ),
	$long_with_course[1][ heading_at( $long_with_course, 'Program' ) ] ?? null,
	$long_with_course[0] ?? null,
), array( $long_grades, 11, 'Pending graduation', $long_no_course[0] ?? null ) );

$GLOBALS['umeta'][61][ WPCPM_Students_Sync::META_COURSE ] = 'In Sensei';
$fifty_row    = $site_pending( 'recREP0000000061A', '50h', $fifty_answers );
$fifty_no_row = $site_pending( 'recREP0000000099Z', '50h', $fifty_answers );
unset( $GLOBALS['umeta'][61][ WPCPM_Students_Sync::META_COURSE ] );

ck( 'and on the 50-hour track: the three grades its form asks, each her answer, and no column for a course she was never asked to take, with her row or with none, whatever course her account keeps', array(
	array_slice( $fifty_row[0] ?? array(), 13 ),
	array_slice( $fifty_row[1] ?? array(), 13 ),
	count( $fifty_row[0] ?? array() ),
	$fifty_row[1][ heading_at( $fifty_row, 'Program' ) ] ?? null,
	array_slice( $fifty_no_row[0] ?? array(), 13 ),
	array_slice( $fifty_no_row[1] ?? array(), 13 ),
	$fifty_no_row[1][ heading_at( $fifty_no_row, 'Program' ) ] ?? null,
), array( $fifty_grades, array( 'FIFTY-87', 'FIFTY-87', 'FIFTY-87' ), 16, 'Pending graduation', $fifty_grades, array( 'FIFTY-87', 'FIFTY-87', 'FIFTY-87' ), '' ) );

$GLOBALS['index'][ $school_a ]['rows']['recSTU0000000061B']['status'] = 'In Sensei';
$GLOBALS['on_site'] = false;

echo "\n=== One account at two schools, through the real views ===\n";

/**
 * The record's posts as the store and the views read them, on stand-ins: the posts in `$GLOBALS['posts']`, their meta
 * one row per value in `$GLOBALS['pmeta']`, as core keeps it, and the one query they ask, by type, status, author or
 * `author__in` and one meta pair compared without regard to letter case, as the database compares it, in post ID
 * order, IDs when asked. Declared when a run of the views first asks for them, so nothing above read a post.
 */
function declare_post_stand_ins() {
	if ( ! class_exists( 'WP_Post' ) ) {
		/** A post, as far as the record reads one. */
		class WP_Post {
			public $ID = 0, $post_type = '', $post_status = 'private', $post_author = '0', $post_title = '';
			public function __construct( $id = 0, $type = '' ) { $this->ID = $id; $this->post_type = $type; }
		}
	}
	if ( ! function_exists( 'get_post_meta' ) ) {
		function get_post_meta( $id, $k = '', $single = false ) {
			if ( '' === $k ) { return wpcpm_test_all_meta( $id ); }
			$rows = $GLOBALS['pmeta'][ (int) $id ][ $k ] ?? array();
			return $single ? ( array() === $rows ? '' : $rows[0] ) : $rows;
		}
		function get_post( $id = null ) { return is_object( $id ) ? $id : ( $GLOBALS['posts'][ (int) $id ] ?? null ); }
		function _prime_post_caches( $ids, $terms = true, $meta = true ) {}
		function get_posts( $a = array() ) {
			$out = array();
			foreach ( $GLOBALS['posts'] ?? array() as $post ) {
				if ( isset( $a['post_type'] ) && ! in_array( $post->post_type, (array) $a['post_type'], true ) ) { continue; }
				if ( isset( $a['post_status'] ) && ! in_array( $post->post_status, (array) $a['post_status'], true ) ) { continue; }
				if ( isset( $a['author'] ) && (int) $post->post_author !== (int) $a['author'] ) { continue; }
				if ( isset( $a['author__in'] ) && ! in_array( (int) $post->post_author, array_map( 'intval', (array) $a['author__in'] ), true ) ) { continue; }
				if ( isset( $a['meta_key'] ) ) {
					$rows = $GLOBALS['pmeta'][ $post->ID ][ $a['meta_key'] ] ?? array();
					$low  = array_map( static function ( $r ) { return is_scalar( $r ) ? strtolower( (string) $r ) : ''; }, $rows );
					if ( array() === $rows || ( isset( $a['meta_value'] ) && ! in_array( strtolower( (string) $a['meta_value'] ), $low, true ) ) ) { continue; }
				}
				$out[] = $post;
			}
			usort( $out, static function ( $x, $y ) { return $x->ID - $y->ID; } );
			return ( isset( $a['fields'] ) && 'ids' === $a['fields'] ) ? array_map( static function ( $p ) { return $p->ID; }, $out ) : $out;
		}
	}
}

/**
 * One post of the record, written as the store writes it: a meta row per field, and a row per Airtable ID it came from.
 *
 * @param string $type     The post type.
 * @param array  $map      The store's `FIELDS`, field => meta key.
 * @param int    $author   The account that holds it.
 * @param array  $fields   Field => value.
 * @param string $from_key The store's meta key of the Airtable IDs.
 * @param array  $airtable Table => record ID.
 * @return int The post ID.
 */
function store_post( $type, array $map, $author, array $fields, $from_key, array $airtable = array() ) {
	$id                      = 9100 + count( $GLOBALS['posts'] ?? array() );
	$post                    = new WP_Post( $id, $type );
	$post->post_author       = (string) (int) $author;
	$GLOBALS['posts'][ $id ] = $post;

	foreach ( $fields as $field => $value ) {
		$GLOBALS['pmeta'][ $id ][ $map[ $field ] ] = array( $value );
	}
	foreach ( $airtable as $table => $record ) {
		$GLOBALS['pmeta'][ $id ][ $from_key ][] = $table . ':' . $record;
	}

	return $id;
}

/**
 * Account 61, Ilinca Exemplu, as the record keeps her, read by the real store and the real views: three enrollments,
 * each with facts of its own and a tutor whose own address the record holds beside the name. At School A, imported from
 * Airtable, one she dropped out of (Mentor Alpha, Alpha Team, 12 hours, Tutor Alpha). At School B, one imported she
 * dropped out of before (Mentor Charlie, Charlie Team, 77 hours, Tutor Charlie), and the one she is on, made on the
 * site (Mentor Bravo, Bravo Team, 999 hours, Tutor Bravo), which her account follows. The views write both schools'
 * roster rows and the account's keys from them, and the reader is handed those: the index, the account's blocks, her
 * key, and the enrollments by every key they hold.
 *
 * @return array `rows` (school => the views' roster rows) and `keys` (the account's keys, as the views write them).
 */
function views_fixture() {
	declare_site_stand_ins();
	declare_post_stand_ins();
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-views.php';

	$school_a = 'recSCHOOLA0000001';
	$school_b = 'recSCHOOLB0000001';
	$person   = array( 'name' => 'Ilinca Exemplu', 'email' => 'ilinca.exemplu@example.edu', 'username' => 'ilincaexemplu', 'track' => 'In Sensei' );

	$GLOBALS['posts'] = array();
	$GLOBALS['pmeta'] = array();

	$enrollment = static function ( $key, array $fields, array $airtable ) use ( $person ) {
		store_post( WPCPM_Enrollments::POST_TYPE, WPCPM_Enrollments::FIELDS, 61, array_merge( array( 'key' => $key ), $person, $fields ), WPCPM_Enrollments::META_AIRTABLE, $airtable );
	};
	$facts = static function ( $word, $field_of_study, $mark ) {
		return array(
			'tutor'        => array( 'name' => 'Tutor ' . ucfirst( $word ), 'email' => 'tutor.' . $word . '@example.edu', 'official' => array() ),
			'answers'      => array( 'Main Contribution Team' => ucfirst( $word ) . ' Team', 'Personal Website URL' => 'https://' . $word . '.example.org/', 'Course mark B' => $mark ),
			'registration' => array( 'Your field of study' => $field_of_study ),
		);
	};

	$enrollment(
		'recREP0000000061A',
		array_merge( $facts( 'alpha', 'Design & Creative Media', '41' ), array( 'institution' => $school_a, 'state' => 'dropped_out', 'status' => 'Dropped out', 'current' => '0', 'start' => '2026-07-06', 'end' => '2026-08-14', 'hours' => '12', 'mentor' => 'mntMENTORALPHA001' ) ),
		array( 'students' => 'recSTU0000000061A', 'reports' => 'recREP0000000061A' )
	);
	$enrollment(
		'recREP0000000061C',
		array_merge( $facts( 'charlie', 'Humanities', '17' ), array( 'institution' => $school_b, 'state' => 'dropped_out', 'status' => 'Dropped out', 'current' => '0', 'start' => '2026-07-01', 'end' => '2026-07-31', 'hours' => '77', 'mentor' => 'mntMENTORCHARL001' ) ),
		array( 'students' => 'recSTU0000000061C', 'reports' => 'recREP0000000061C' )
	);
	$enrollment(
		'enrILINCAEXEMP061',
		array_merge( $facts( 'bravo', 'Technology & Engineering', '93' ), array( 'institution' => $school_b, 'state' => 'enrolled', 'status' => 'In Sensei', 'current' => '1', 'start' => '2026-08-03', 'end' => '2026-12-18', 'hours' => '999', 'mentor' => 'mntMENTORBRAVO001' ) ),
		array()
	);

	foreach ( array(
		'mntMENTORALPHA001' => array( 81, 'Mentor Alpha', 'mentor.alpha@example.org' ),
		'mntMENTORCHARL001' => array( 82, 'Mentor Charlie', 'mentor.charlie@example.org' ),
		'mntMENTORBRAVO001' => array( 83, 'Mentor Bravo', 'mentor.bravo@example.org' ),
	) as $key => $mentor ) {
		store_post( WPCPM_Mentor_Records::POST_TYPE, WPCPM_Mentor_Records::FIELDS, $mentor[0], array( 'key' => $key, 'state' => WPCPM_Mentor_Records::ACTIVE, 'name' => $mentor[1], 'email' => $mentor[2] ), WPCPM_Mentor_Records::META_AIRTABLE );
	}

	$data = views_written( new WP_User( 61, 'Ilinca Exemplu', 'ilinca.exemplu@example.edu' ) );

	// The track's one course mark, which the single-student file carries.
	$GLOBALS['form_fields'] = array( 'Course mark B' => array( 'label' => 'Course mark B', 'type' => 'number', 'group' => 'onboarding' ) );

	return $data;
}

/**
 * What the real views write of account 61's enrollments in the record, handed to the reader: both schools' roster rows,
 * held by the index, the account's keys and its key, and the enrollments by every key they hold.
 *
 * @param WP_User $student Account 61.
 * @return array `rows` (school => the views' roster rows) and `keys` (the account's keys, as the views write them).
 */
function views_written( WP_User $student ) {
	$school_a = 'recSCHOOLA0000001';
	$school_b = 'recSCHOOLB0000001';

	$GLOBALS['umeta'][61] = array();

	$keys = WPCPM_People_Views::account_keys_for( 61, false );
	$rows = array(
		$school_a => WPCPM_People_Views::roster_rows_for( $school_a ),
		$school_b => WPCPM_People_Views::roster_rows_for( $school_b ),
	);

	$GLOBALS['umeta'][61]           = $keys;
	$GLOBALS['student_records'][61] = isset( $keys['wpcpm_student_record_id'] ) ? (string) $keys['wpcpm_student_record_id'] : '';
	$GLOBALS['site_users'][61]      = $student;
	$GLOBALS['site_enrollments']    = array();

	foreach ( $rows as $school => $school_rows ) {
		$GLOBALS['index'][ $school ] = array( 'read' => 1788336000, 'rows' => $school_rows );
	}
	foreach ( array_keys( $GLOBALS['posts'] ) as $post_id ) {
		$record = WPCPM_Enrollments::get( $post_id );

		if ( null !== $record ) {
			$record['keys']                = array_values( array_filter( array( $record['key'], $record['airtable']['reports'], $record['airtable']['students'] ), 'strlen' ) );
			$GLOBALS['site_enrollments'][] = $record;
		}
	}

	return array( 'rows' => $rows, 'keys' => $keys );
}

/**
 * Account 61 as another student, Oriana Proba, read by the real store and the real views with the real report forms:
 * one enrollment at School A she dropped out of, on the 150-hour track, and the one at School B she has finished and is
 * waiting to graduate from, on the 50-hour track, or for `150h` on the 150-hour one. Each answers every grade its own
 * track's form asks, School A's `ALPHA-41`, School B's `FIFTY-87` (50-hour) or `LONG-87` (150-hour). Her account follows
 * School B's and keeps as its course the other track's, so a file that read it would show.
 *
 * @param string $track School B's enrollment's track: `50h` or `150h`.
 * @return array As `views_written()`.
 */
function pending_fixture( $track ) {
	declare_site_stand_ins();
	declare_post_stand_ins();
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-views.php';

	unset( $GLOBALS['form_fields'] );

	$GLOBALS['posts'] = array();
	$GLOBALS['pmeta'] = array();

	$grades = static function ( $form, $mark ) {
		$answers = array();
		foreach ( array_keys( WPCPM_Institution_Export::grade_columns( $form ) ) as $column ) {
			$answers[ substr( $column, strlen( 'reports|' ) ) ] = $mark;
		}
		return $answers;
	};
	$enrollment = static function ( $key, $word, array $fields, array $grades, array $airtable ) {
		$facts = array(
			'key'          => $key,
			'name'         => 'Oriana Proba',
			'email'        => 'oriana.proba@example.edu',
			'username'     => 'orianaproba',
			'mentor'       => 'mntMENTOR' . strtoupper( $word ) . '001',
			'tutor'        => array( 'name' => 'Tutor ' . $word, 'email' => 'tutor.' . strtolower( $word ) . '@example.edu', 'official' => array() ),
			'answers'      => array_merge( array( 'Main Contribution Team' => $word . ' Team', 'Personal Website URL' => 'https://' . strtolower( $word ) . '.example.org/' ), $grades ),
			'registration' => array( 'Your field of study' => $word . ' Studies' ),
		);
		store_post( WPCPM_Enrollments::POST_TYPE, WPCPM_Enrollments::FIELDS, 61, array_merge( $facts, $fields ), WPCPM_Enrollments::META_AIRTABLE, $airtable );
	};

	$enrollment(
		'recREP0000000062A',
		'Alpha',
		array( 'track' => '150h', 'institution' => 'recSCHOOLA0000001', 'state' => 'dropped_out', 'status' => 'Dropped out', 'current' => '0', 'start' => '2026-07-06', 'end' => '2026-08-14', 'hours' => '12' ),
		$grades( '150h', 'ALPHA-41' ),
		array( 'students' => 'recSTU0000000062A', 'reports' => 'recREP0000000062A' )
	);
	$enrollment(
		'recREP0000000062B',
		'Bravo',
		array( 'track' => $track, 'institution' => 'recSCHOOLB0000001', 'state' => 'pending', 'status' => 'Pending graduation', 'current' => '1', 'start' => '2026-08-03', 'end' => '2026-12-18', 'hours' => '999' ),
		$grades( $track, '50h' === $track ? 'FIFTY-87' : 'LONG-87' ),
		array( 'students' => 'recSTU0000000062B', 'reports' => 'recREP0000000062B' )
	);

	foreach ( array(
		'mntMENTORALPHA001' => array( 81, 'Mentor Alpha', 'mentor.alpha@example.org' ),
		'mntMENTORBRAVO001' => array( 83, 'Mentor Bravo', 'mentor.bravo@example.org' ),
	) as $key => $mentor ) {
		store_post( WPCPM_Mentor_Records::POST_TYPE, WPCPM_Mentor_Records::FIELDS, $mentor[0], array( 'key' => $key, 'state' => WPCPM_Mentor_Records::ACTIVE, 'name' => $mentor[1], 'email' => $mentor[2] ), WPCPM_Mentor_Records::META_AIRTABLE );
	}

	$data = views_written( new WP_User( 61, 'Oriana Proba', 'oriana.proba@example.edu' ) );

	$GLOBALS['umeta'][61][ WPCPM_Students_Sync::META_COURSE ] = '50h' === $track ? 'In Sensei' : 'In Sensei 50h';

	return $data;
}

/**
 * A run of the views (`views-child`): `data` prints what the views wrote, as JSON; `student-a` and `student-b` send
 * account 61's single-student file to School A's member and to School B's, on the policy's rule that a subject is
 * allowed only at the school it is placed at, then print what the Airtable client was asked.
 *
 * `pending50-<reader>` and `pending150-<reader>` send the file of `pending_fixture()`'s student, whose enrollment at
 * School B waits to graduate on the 50-hour or the 150-hour track, to School A's member (`a`), School B's (`b`) or an
 * Administrator (`admin`); `pending50-norow-<reader>` does so with that enrollment's row taken off School B's roster, as
 * the roster leaves an enrollment whose Students ID another enrollment's row holds.
 *
 * @param string $what `data`, `student-a`, `student-b`, or a pending run.
 */
function views_child( $what ) {
	$pending = preg_match( '/^pending(50|150)(-norow)?-(a|b|admin)$/', $what, $match ) ? $match : null;
	$data    = null === $pending ? views_fixture() : pending_fixture( $pending[1] . 'h' );

	if ( 'data' === $what ) {
		echo json_encode( $data, JSON_UNESCAPED_UNICODE );
		return;
	}

	if ( null !== $pending && '' !== $pending[2] ) {
		foreach ( $GLOBALS['index']['recSCHOOLB0000001']['rows'] as $id => $row ) {
			if ( in_array( 'recREP0000000062B', (array) ( $row['reports'] ?? array() ), true ) ) {
				unset( $GLOBALS['index']['recSCHOOLB0000001']['rows'][ $id ] );
			}
		}
	}

	$reader = null === $pending ? ( 'student-b' === $what ? 'b' : 'a' ) : $pending[3];

	$GLOBALS['on_site']          = true;
	$GLOBALS['allowed']          = true;
	$GLOBALS['decide_by_school'] = 'admin' !== $reader;
	$GLOBALS['acting_admin']     = 'admin' === $reader;
	$GLOBALS['airtable_asked']   = array();
	$GLOBALS['acting_school']    = array( 'a' => 'recSCHOOLA0000001', 'b' => 'recSCHOOLB0000001', 'admin' => '' )[ $reader ];
	$_GET                        = array( WPCPM_Institution_Export::ARG_STUDENT => '61' );

	register_shutdown_function(
		static function () {
			echo "\n--asked--" . json_encode( $GLOBALS['airtable_asked'] );
		}
	);

	try {
		WPCPM_Institution_Export::handle_student();
	} catch ( Exception $e ) {
		echo $e->getMessage();
	}
}

/**
 * One run of the views, as it printed.
 *
 * @param string $what `data`, `student-a` or `student-b`.
 * @return string
 */
function views_child_run( $what ) {
	return (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -d error_reporting=-1 -d display_errors=1 ' . escapeshellarg( __FILE__ ) . ' views-child ' . escapeshellarg( $what ) . ' 2>&1' );
}

/**
 * A file's lines as heading => cell.
 *
 * @param string $csv The file.
 * @return array[]
 */
function lines_of( $csv ) {
	$rows  = rows_of( $csv );
	$heads = isset( $rows[0] ) ? $rows[0] : array();
	$lines = array();

	foreach ( array_slice( $rows, 1 ) as $row ) {
		$lines[] = count( $heads ) === count( $row ) ? array_combine( $heads, $row ) : array();
	}

	return $lines;
}

/**
 * What a line says of one enrollment: its group, program, dates, mentor, team, website, field of study, tutor, hours.
 *
 * @param array $line A line of `lines_of()`.
 * @return string[]
 */
function facts_of( array $line ) {
	$facts = array();

	foreach ( array( 'Roster group', 'Program', 'Start date', 'End date', 'Mentor', 'Team', 'Website', 'Field of study', 'Tutor', 'Hours' ) as $heading ) {
		$facts[] = isset( $line[ $heading ] ) ? $line[ $heading ] : null;
	}

	return $facts;
}

/**
 * The words of a list that a text holds.
 *
 * @param string   $text  The text.
 * @param string[] $words The words looked for.
 * @return string[]
 */
function words_in( $text, array $words ) {
	return array_values( array_filter( $words, static function ( $word ) use ( $text ) { return has( $text, $word ); } ) );
}

$views    = json_decode( views_child_run( 'data' ), true );
$views    = is_array( $views ) ? $views : array( 'rows' => array(), 'keys' => array() );
$school_b = 'recSCHOOLB0000001';

ck( 'the views write School A one row of account 61\'s and School B two, and the account follows the enrollment she is on at School B', array(
	array_keys( $views['rows'][ $school_a ] ?? array() ),
	array_keys( $views['rows'][ $school_b ] ?? array() ),
	$views['keys']['wpcpm_student_record_id'] ?? null,
	$views['keys']['wpcpm_student_program']['team'] ?? null,
), array( array( 'recREP0000000061A' ), array( 'recREP0000000061C', 'enrILINCAEXEMP061' ), 'enrILINCAEXEMP061', 'Bravo Team' ) );

foreach ( array( $school_a, $school_b ) as $school ) {
	$GLOBALS['index'][ $school ] = array( 'read' => 1788336000, 'rows' => $views['rows'][ $school ] ?? array() );
}
$GLOBALS['umeta'][61] = $views['keys'];
$GLOBALS['on_site']   = true;

$member_of  = static function ( $school ) {
	return array( 'allowed' => true, 'ground' => 'member', 'institution' => $school, 'fields' => null, 'why' => '' );
};
$views_a    = WPCPM_Institution_Export::csv( WPCPM_Institution_Export::roster_matrix( $school_a, '', $member_of( $school_a ) ) );
$views_b    = WPCPM_Institution_Export::csv( WPCPM_Institution_Export::roster_matrix( $school_b, '', $member_of( $school_b ) ) );
$alpha      = array( 'Finished', 'Dropped out', '2026-07-06', '2026-08-14', 'Mentor Alpha', 'Alpha Team', 'https://alpha.example.org/', 'Design & Creative Media', 'Tutor Alpha', '12' );
$charlie    = array( 'Finished', 'Dropped out', '2026-07-01', '2026-07-31', 'Mentor Charlie', 'Charlie Team', 'https://charlie.example.org/', 'Humanities', 'Tutor Charlie', '77' );
$bravo      = array( 'Current', WPCPM_Program::label( 'In Sensei' ), '2026-08-03', '2026-12-18', 'Mentor Bravo', 'Bravo Team', 'https://bravo.example.org/', 'Technology & Engineering', 'Tutor Bravo', '999' );
$not_school = array(
	'a' => array( 'Bravo', 'bravo', 'Charlie', 'charlie', '999', '77' ),
	'b' => array( 'Alpha', 'alpha' ),
);

ck( 'School A\'s roster file holds her enrollment at School A with its own facts, and nothing of the two at School B', array(
	array_map( 'facts_of', lines_of( $views_a ) ),
	words_in( $views_a, $not_school['a'] ),
), array( array( $alpha ), array() ) );
ck( 'School B\'s holds each of her two enrollments there with its own facts, and nothing of the one at School A', array(
	array_map( 'facts_of', lines_of( $views_b ) ),
	words_in( $views_b, $not_school['b'] ),
), array( array( $bravo, $charlie ), array() ) );

$views_student = explode( "\n--asked--", views_child_run( 'student-b' ), 2 );
$views_refused = explode( "\n--asked--", views_child_run( 'student-a' ), 2 );
$student_lines = lines_of( $views_student[0] );

ck( 'School B\'s member is sent her file of the enrollment she is on there: its own facts and course mark, nothing of her other two', array(
	array_map( 'facts_of', $student_lines ),
	$student_lines[0]['Student'] ?? null,
	$student_lines[0]['Course mark B'] ?? null,
	words_in( $views_student[0], array( 'Alpha', 'alpha', 'Charlie', 'charlie' ) ),
	isset( $views_student[1] ) ? json_decode( $views_student[1], true ) : null,
), array( array( $bravo ), 'Ilinca Exemplu', '93', array(), array() ) );
ck( 'and School A\'s member is refused it: the record places the enrollment she is on at School B', array(
	$views_refused[0],
	isset( $views_refused[1] ) ? json_decode( $views_refused[1], true ) : null,
), array( 'wp_die:403:That record is not on your roster.', array() ) );

// Every row and block the views wrote carries her address, and the record holds each tutor's beside the name.
$addresses = array( 'ilinca.exemplu@example.edu', 'tutor.alpha@example.edu', 'tutor.charlie@example.edu', 'tutor.bravo@example.edu', 'mentor.bravo@example.org' );
ck( 'no address in either roster file or in her file: hers, a tutor\'s or a mentor\'s', array(
	words_in( $views_a . $views_b . $views_student[0], $addresses ),
	has( $views_a, '@' ) || has( $views_b, '@' ) || has( $views_student[0], '@' ),
	words_in( (string) json_encode( $views ), $addresses ),
), array( array(), false, array( 'ilinca.exemplu@example.edu', 'mentor.bravo@example.org' ) ) );

// A student waiting to graduate on the 50-hour track at School B, her other enrollment at School A on the 150-hour one,
// through the real views, the real report forms and the handler, her account keeping the other track's course. The file
// is her enrollment's: the thirteen columns every file has and the grades of the track it holds, each her answer, and no
// column for a course her form never asked, which her status alone, naming no track, would draw.
$pending_runs = array();
foreach ( array( 'pending50-b', 'pending50-admin', 'pending50-a', 'pending50-norow-b', 'pending50-norow-admin', 'pending150-b', 'pending150-admin' ) as $run ) {
	$pending_runs[ $run ] = explode( "\n--asked--", views_child_run( $run ), 2 );
}
$file_shape = static function ( array $run ) {
	$rows = rows_of( $run[0] );

	return array(
		count( $rows ),
		array_slice( $rows[0] ?? array(), 0, 13 ),
		array_slice( $rows[0] ?? array(), 13 ),
		array_slice( $rows[1] ?? array(), 13 ),
		$rows[1][ heading_at( $rows, 'Program' ) ] ?? null,
		isset( $run[1] ) ? json_decode( $run[1], true ) : null,
	);
};
$identity = array( 'Roster group', 'Student', 'Program', 'Start date', 'End date', 'Cohort', 'Mentor', 'WordPress.org', 'Team', 'Website', 'Field of study', 'Tutor', 'Hours' );
$fifty    = array( 2, $identity, $fifty_grades, array_fill( 0, 3, 'FIFTY-87' ), 'Pending graduation', array() );

ck( 'a student waiting to graduate on the 50-hour track: School B\'s member and an Administrator are sent the thirteen columns every file has and the three grades her form asks, each her answer, and School A\'s member nothing', array(
	$file_shape( $pending_runs['pending50-b'] ),
	$file_shape( $pending_runs['pending50-admin'] ),
	$pending_runs['pending50-a'][0],
	isset( $pending_runs['pending50-a'][1] ) ? json_decode( $pending_runs['pending50-a'][1], true ) : null,
), array( $fifty, $fifty, 'wp_die:403:That record is not on your roster.', array() ) );
ck( 'with her enrollment\'s row off School B\'s roster the grades are still the three of her track, and on the 150-hour track they are its eleven: the course her account keeps is borrowed by neither', array(
	$file_shape( $pending_runs['pending50-norow-b'] ),
	$file_shape( $pending_runs['pending50-norow-admin'] ),
	$file_shape( $pending_runs['pending150-b'] ),
	$file_shape( $pending_runs['pending150-admin'] ),
), array(
	array_replace( $fifty, array( 4 => '' ) ),
	array_replace( $fifty, array( 4 => '' ) ),
	array( 2, $identity, $long_grades, array_fill( 0, 11, 'LONG-87' ), 'Pending graduation', array() ),
	array( 2, $identity, $long_grades, array_fill( 0, 11, 'LONG-87' ), 'Pending graduation', array() ),
) );

$GLOBALS['on_site'] = false;
unset( $GLOBALS['umeta'][61] );

echo "\n=== House rules ===\n";

$dashes = array();

foreach ( array(
	'includes/modules/class-wpcpm-institution-export.php',
	'bin/test-institution-export.php',
) as $rel ) {
	if ( preg_match( '/\x{2013}|\x{2014}/u', (string) file_get_contents( WPCPM_PLUGIN_DIR . $rel ) ) ) {
		$dashes[] = $rel;
	}
}

ck( 'no dash but the plain hyphen in either file', $dashes, array() );

printf( "\n%s (%d checks)\n", $fail ? sprintf( '%d FAILED', $fail ) : 'ALL PASS', $total );

exit( $fail ? 1 : 0 );
