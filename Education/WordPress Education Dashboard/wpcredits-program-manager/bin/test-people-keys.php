<?php
/**
 * WPCPM_People_Keys: the shapes of an enrollment key and a mentor key, and the site's own.
 *
 * What each block pins, and why:
 *
 * - **The shapes.** An enrollment key is `rec` or `enr` and 14 letters and digits; a mentor key
 *   is `rec` or `mnt` and 14; a key the site minted is `enr` or `mnt` and 14. Nothing else is a
 *   key: not 13 or 15 characters, not a hyphen or a colon inside, not a trailing newline (the
 *   patterns end in `\z`, not `$`), and not a value that is not a string.
 * - **Minting.** 1,000 keys of each kind: each one passes its own test and the site's, starts
 *   with its own prefix, and no two are the same.
 * - **The report route.** A minted key matches the route's pattern as the report form's source
 *   writes it, so the site's own keys reach `/report/<key>` as Airtable's do.
 * - **The removed status.** `STATUS_REMOVED` is the one name of the status both streams use.
 * - **The draw.** The source draws with `random_int(`, never with `rand(`, `mt_rand(` or
 *   `uniqid(`.
 * - **The key tests still on `is_record_id(`.** Read off the files design 3.9 names: every
 *   function that calls it is in `$still` (a student's or a mentor's key, with the task that
 *   moves it), in `$institution`, or in `$not_a_key`; a stale row or a new call fails, naming
 *   it, and each list's count is pinned. Each row owns a number of calls, and a function's
 *   rows own exactly the calls the scan finds there. A second scan pins the functions that
 *   test a literal record-ID pattern instead.
 *
 * Run from the plugin root:  php bin/test-people-keys.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

$fail  = 0;
$total = 0;

/**
 * Assert and report.
 *
 * @param string $label What is being checked.
 * @param mixed  $got   Actual.
 * @param mixed  $want  Expected.
 */
function ck( $label, $got, $want ) {
	global $fail, $total;
	++$total;
	if ( $got === $want ) {
		echo 'ok   ' . $label . "\n";
		return;
	}
	++$fail;
	echo 'FAIL ' . $label . "\n";
	echo '       expected: ' . var_export( $want, true ) . "\n";
	echo '       actual:   ' . var_export( $got, true ) . "\n";
}

$file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';

if ( ! file_exists( $file ) ) {
	ck( 'includes/modules/class-wpcpm-people-keys.php exists', false, true );
	printf( "\n%d FAILURE(S) (%d checks)\n", $fail, $total );
	exit( 1 );
}

require_once $file;

$fourteen = 'Ab3De6Gh9Jk2Mn';
ck( 'the sample tail is 14 characters', strlen( $fourteen ), 14 );

// --- Enrollment keys. ---
ck( 'enrollment: rec and 14 is a key', WPCPM_People_Keys::is_enrollment_key( 'rec' . $fourteen ), true );
ck( 'enrollment: enr and 14 is a key', WPCPM_People_Keys::is_enrollment_key( 'enr' . $fourteen ), true );
ck( 'enrollment: mnt and 14 is no key', WPCPM_People_Keys::is_enrollment_key( 'mnt' . $fourteen ), false );
ck( 'enrollment: enr and 13 is no key', WPCPM_People_Keys::is_enrollment_key( 'enr' . substr( $fourteen, 0, 13 ) ), false );
ck( 'enrollment: enr and 15 is no key', WPCPM_People_Keys::is_enrollment_key( 'enr' . $fourteen . 'x' ), false );
ck( 'enrollment: a hyphen inside is no key', WPCPM_People_Keys::is_enrollment_key( 'enrAb3De6G-9Jk2Mn' ), false );
ck( 'enrollment: a colon inside is no key', WPCPM_People_Keys::is_enrollment_key( 'enrAb3De6G:9Jk2Mn' ), false );
ck( 'enrollment: a trailing newline is no key', WPCPM_People_Keys::is_enrollment_key( 'enr' . $fourteen . "\n" ), false );
ck( 'enrollment: an integer is no key', WPCPM_People_Keys::is_enrollment_key( 12345678901234567 ), false );
ck( 'enrollment: an array is no key', WPCPM_People_Keys::is_enrollment_key( array( 'enr' . $fourteen ) ), false );
ck( 'enrollment: null is no key', WPCPM_People_Keys::is_enrollment_key( null ), false );
ck( 'enrollment: the empty string is no key', WPCPM_People_Keys::is_enrollment_key( '' ), false );
ck( 'enrollment: an upper-case prefix is no key', WPCPM_People_Keys::is_enrollment_key( 'ENR' . $fourteen ), false );

// --- Mentor keys. ---
ck( 'mentor: rec and 14 is a key', WPCPM_People_Keys::is_mentor_key( 'rec' . $fourteen ), true );
ck( 'mentor: mnt and 14 is a key', WPCPM_People_Keys::is_mentor_key( 'mnt' . $fourteen ), true );
ck( 'mentor: enr and 14 is no key', WPCPM_People_Keys::is_mentor_key( 'enr' . $fourteen ), false );
ck( 'mentor: mnt and 13 is no key', WPCPM_People_Keys::is_mentor_key( 'mnt' . substr( $fourteen, 0, 13 ) ), false );
ck( 'mentor: mnt and 15 is no key', WPCPM_People_Keys::is_mentor_key( 'mnt' . $fourteen . 'x' ), false );
ck( 'mentor: a trailing newline is no key', WPCPM_People_Keys::is_mentor_key( 'mnt' . $fourteen . "\n" ), false );
ck( 'mentor: an integer is no key', WPCPM_People_Keys::is_mentor_key( 7 ), false );
ck( 'mentor: null is no key', WPCPM_People_Keys::is_mentor_key( null ), false );

// --- The site's own keys. ---
ck( 'site: enr and 14 is the site\'s', WPCPM_People_Keys::is_site_key( 'enr' . $fourteen ), true );
ck( 'site: mnt and 14 is the site\'s', WPCPM_People_Keys::is_site_key( 'mnt' . $fourteen ), true );
ck( 'site: rec and 14 is not the site\'s', WPCPM_People_Keys::is_site_key( 'rec' . $fourteen ), false );
ck( 'site: a trailing newline is no key', WPCPM_People_Keys::is_site_key( 'enr' . $fourteen . "\n" ), false );
ck( 'site: an array is no key', WPCPM_People_Keys::is_site_key( array() ), false );
ck( 'site: null is no key', WPCPM_People_Keys::is_site_key( null ), false );

// --- The patterns as constants. ---
ck( 'ENROLLMENT_PATTERN', WPCPM_People_Keys::ENROLLMENT_PATTERN, '/^(rec|enr)[A-Za-z0-9]{14}\z/' );
ck( 'MENTOR_PATTERN', WPCPM_People_Keys::MENTOR_PATTERN, '/^(rec|mnt)[A-Za-z0-9]{14}\z/' );
ck( 'SITE_PATTERN', WPCPM_People_Keys::SITE_PATTERN, '/^(enr|mnt)[A-Za-z0-9]{14}\z/' );

// --- The report route's pattern, read off the report form's source. ---
$form_src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-report-form.php' );
$route    = '(?P<record>[A-Za-z0-9]+)';
ck( 'the report form names the route pattern ' . $route, false !== strpos( $form_src, $route ), true );
$route_re = '#^' . $route . '\z#';

// --- Minting. ---
foreach ( array(
	'enrollment' => array( 'mint_enrollment', 'is_enrollment_key', 'enr' ),
	'mentor'     => array( 'mint_mentor', 'is_mentor_key', 'mnt' ),
) as $kind => $spec ) {
	list( $mint, $test, $prefix ) = $spec;

	$seen      = array();
	$own_ok    = true;
	$site_ok   = true;
	$prefix_ok = true;
	$string_ok = true;
	$route_ok  = true;
	for ( $i = 0; $i < 1000; $i++ ) {
		$key = WPCPM_People_Keys::$mint();
		if ( ! is_string( $key ) ) {
			$string_ok = false;
			continue;
		}
		$own_ok    = $own_ok && WPCPM_People_Keys::$test( $key );
		$site_ok   = $site_ok && WPCPM_People_Keys::is_site_key( $key );
		$prefix_ok = $prefix_ok && 0 === strpos( $key, $prefix );
		$route_ok  = $route_ok && 1 === preg_match( $route_re, $key );
		$seen[ $key ] = true;
	}
	ck( $kind . ': 1,000 mints are strings', $string_ok, true );
	ck( $kind . ': each passes ' . $test . '()', $own_ok, true );
	ck( $kind . ': each passes is_site_key()', $site_ok, true );
	ck( $kind . ': each starts ' . $prefix, $prefix_ok, true );
	ck( $kind . ': all 1,000 are distinct', count( $seen ), 1000 );
	ck( $kind . ': each matches the report route', $route_ok, true );
}

ck( 'a minted enrollment key is no mentor key', WPCPM_People_Keys::is_mentor_key( WPCPM_People_Keys::mint_enrollment() ), false );
ck( 'a minted mentor key is no enrollment key', WPCPM_People_Keys::is_enrollment_key( WPCPM_People_Keys::mint_mentor() ), false );

// --- An institution's ID made by the site: an Airtable record ID's shape, and no student's or mentor's key. ---
$schools = array();
for ( $n = 0; $n < 200; $n++ ) {
	$schools[] = WPCPM_People_Keys::mint_institution();
}
ck( 'a minted institution ID is recSite and 10 letters or digits, every time', count( preg_grep( '/^recSite[A-Za-z0-9]{10}$/D', $schools ) ), 200 );
ck( 'and passes the test every reader of a record ID makes', count( preg_grep( '/^rec[A-Za-z0-9]{14}$/D', $schools ) ), 200 );
ck( 'no two of 200 are the same', count( array_unique( $schools ) ), 200 );
ck( 'and it is no key the site makes for a student or a mentor', count( array_filter( $schools, array( 'WPCPM_People_Keys', 'is_site_key' ) ) ), 0 );

// The outside review of 28 Dec 2026 (F3): an ID the site already lists is never given out, because its callers take
// a row under the ID they are given for their own. The list here says the first three IDs drawn are taken.
if ( ! class_exists( 'WPCPM_Institutions_Index' ) ) {
	/** The list of institutions, answering only whether it holds an ID: the first `$taken` asked about are held. */
	class WPCPM_Institutions_Index {
		public static $asked = array();
		public static $taken = 0;
		public static function has( $record_id ) {
			self::$asked[] = $record_id;
			return count( self::$asked ) <= self::$taken;
		}
	}
}
WPCPM_Institutions_Index::$asked = array();
WPCPM_Institutions_Index::$taken = 3;
$free                            = WPCPM_People_Keys::mint_institution();
ck( 'an ID the site already lists is drawn again: three taken, the fourth given, each asked about once',
	array( count( WPCPM_Institutions_Index::$asked ), $free === end( WPCPM_Institutions_Index::$asked ), in_array( $free, array_slice( WPCPM_Institutions_Index::$asked, 0, 3 ), true ), count( array_unique( WPCPM_Institutions_Index::$asked ) ) ),
	array( 4, true, false, 4 ) );
WPCPM_Institutions_Index::$taken = 0;

// --- The removed status. ---
ck( 'STATUS_REMOVED is wpcpm_removed', WPCPM_People_Keys::STATUS_REMOVED, 'wpcpm_removed' );

// --- The class's shape. ---
$ref = new ReflectionClass( 'WPCPM_People_Keys' );
ck( 'the class is final', $ref->isFinal(), true );
$methods = array();
foreach ( $ref->getMethods( ReflectionMethod::IS_PUBLIC ) as $m ) {
	$methods[] = $m->getName();
}
sort( $methods );
ck( 'the public methods are the six of the interface', $methods, array( 'is_enrollment_key', 'is_mentor_key', 'is_site_key', 'mint_enrollment', 'mint_institution', 'mint_mentor' ) );
ck( 'the constants are the four of the interface', array_keys( $ref->getConstants() ), array( 'ENROLLMENT_PATTERN', 'MENTOR_PATTERN', 'SITE_PATTERN', 'STATUS_REMOVED' ) );

// --- The draw, read off the source. ---
$src  = (string) file_get_contents( $file );
$code = '';
foreach ( token_get_all( $src ) as $tok ) {
	if ( is_array( $tok ) && in_array( $tok[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
		// Below PHP 8.0 a line comment's token holds its line's end: keep it, so no two lines join.
		$code .= "\n" === substr( $tok[1], -1 ) ? "\n" : '';
		continue;
	}
	$code .= is_array( $tok ) ? $tok[1] : $tok;
}
ck( 'the source draws with random_int(', false !== strpos( $code, 'random_int(' ), true );
ck( 'the source draws each character with random_int( 0, 61 )', false !== strpos( $code, 'random_int( 0, 61 )' ), true );
ck( 'the source never calls rand(', 1 === preg_match( '/(?<![A-Za-z0-9_])rand\s*\(/', $code ), false );
ck( 'the source never calls mt_rand(', false !== strpos( $code, 'mt_rand(' ), false );
ck( 'the source never calls uniqid(', false !== strpos( $code, 'uniqid(' ), false );

// --- The alphabet, read off the source. ---
$alphabet = preg_match( "/\\\$alphabet\s*=\s*'([^']*)'/", $code, $am ) ? $am[1] : '';
ck( 'the source assigns the alphabet one literal', '' !== $alphabet, true );
ck( 'the alphabet is 62 characters long', strlen( $alphabet ), 62 );
ck( 'the alphabet\'s characters are all distinct', count( array_unique( str_split( $alphabet ) ) ), 62 );
ck( 'the alphabet is exactly 0-9, A-Z and a-z', $alphabet, implode( '', array_merge( range( '0', '9' ), range( 'A', 'Z' ), range( 'a', 'z' ) ) ) );

// --- The key tests still on is_record_id(, read off the source (design 3.9). ---
//
// Every function in the files design 3.9 names whose body (comments removed) calls
// `is_record_id(` (through `WPCPM_Mentors_Sync::`, `WPCPM_Airtable::` or `self::`, or passed
// as the callable `'is_record_id'`) is in `$still` (a student's or a mentor's key, with the
// task that moves it), in `$institution` (an institution's key), or in `$not_a_key`. A
// function that tests both kinds is in both lists, one row each, and must hold two calls.

/**
 * Each function of a PHP file holding a token the matcher takes, with how many it holds.
 *
 * Comments and whitespace are dropped first. A closure's tokens are its enclosing
 * function's; one outside every function is filed under `(outside a function)`.
 *
 * @param string   $src   PHP source, with its opening tag.
 * @param callable $match Given the tokens and an index, whether that token counts.
 * @return array Function name => number of tokens taken.
 */
function functions_holding( $src, $match ) {
	$tokens = array();
	foreach ( token_get_all( $src ) as $tok ) {
		if ( is_array( $tok ) && in_array( $tok[0], array( T_COMMENT, T_DOC_COMMENT, T_WHITESPACE ), true ) ) {
			continue;
		}
		$tokens[] = $tok;
	}

	$found   = array();
	$current = null;
	$pending = null;
	$depth   = 0;
	$opened  = -1;
	$count   = count( $tokens );

	for ( $i = 0; $i < $count; $i++ ) {
		$tok  = $tokens[ $i ];
		$text = is_array( $tok ) ? $tok[1] : $tok;

		if ( null === $current && is_array( $tok ) && T_FUNCTION === $tok[0] ) {
			$next = isset( $tokens[ $i + 1 ] ) ? $tokens[ $i + 1 ] : null;
			if ( '&' === $next ) {
				$next = isset( $tokens[ $i + 2 ] ) ? $tokens[ $i + 2 ] : null;
			}
			if ( is_array( $next ) && T_STRING === $next[0] ) {
				$pending = $next[1];
			}
		}

		if ( '{' === $text || ( is_array( $tok ) && in_array( $tok[0], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) ) {
			if ( null !== $pending ) {
				$current = $pending;
				$opened  = $depth;
				$pending = null;
			}
			++$depth;
		} elseif ( '}' === $text ) {
			--$depth;
			if ( null !== $current && $depth === $opened ) {
				$current = null;
				$opened  = -1;
			}
		} elseif ( ';' === $text && null !== $pending ) {
			$pending = null;
		}

		if ( $match( $tokens, $i ) ) {
			$name           = null === $current ? '(outside a function)' : $current;
			$found[ $name ] = isset( $found[ $name ] ) ? $found[ $name ] + 1 : 1;
		}
	}

	return $found;
}

/**
 * Each function of a PHP file that calls `is_record_id(`, with how many calls it holds.
 *
 * A call is the name followed by `(`, in any letter case (PHP's method names ignore it), or
 * a string callable: `'is_record_id'` (inside `array( 'WPCPM_Airtable', 'is_record_id' )`) or
 * one ending in `::is_record_id`. The declaration `function is_record_id(` is not a call.
 *
 * @param string $src PHP source, with its opening tag.
 * @return array Function name => number of calls.
 */
function record_id_callers( $src ) {
	return functions_holding(
		$src,
		function ( array $tokens, $i ) {
			$tok = $tokens[ $i ];
			if ( ! is_array( $tok ) ) {
				return false;
			}
			if ( T_STRING === $tok[0] && 'is_record_id' === strtolower( $tok[1] ) ) {
				$prev = isset( $tokens[ $i - 1 ] ) ? $tokens[ $i - 1 ] : null;
				return isset( $tokens[ $i + 1 ] ) && '(' === $tokens[ $i + 1 ] && ! ( is_array( $prev ) && T_FUNCTION === $prev[0] );
			}
			if ( T_CONSTANT_ENCAPSED_STRING === $tok[0] ) {
				$value = strtolower( substr( $tok[1], 1, -1 ) );
				return 'is_record_id' === $value || '::is_record_id' === substr( $value, -14 );
			}
			return false;
		}
	);
}

/**
 * Each function of a PHP file whose constant strings hold a literal record-ID pattern
 * (the characters `rec[A-Za-z0-9]{14}`), with how many strings hold one.
 *
 * @param string $src PHP source, with its opening tag.
 * @return array Function name => number of strings.
 */
function literal_record_patterns( $src ) {
	return functions_holding(
		$src,
		function ( array $tokens, $i ) {
			$tok = $tokens[ $i ];
			return is_array( $tok )
				&& in_array( $tok[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE ), true )
				&& false !== strpos( $tok[1], 'rec[A-Za-z0-9]{14}' );
		}
	);
}

// The files design 3.9 names, as the code holds them. `class-wpcpm-airtable.php` is named
// there only as the home of the test itself, so it is not read.
$keys_files = array(
	'includes/class-wpcpm-ability-answers.php',
	'includes/class-wpcpm-roster-index.php',
	'includes/modules/class-wpcpm-students-sync.php',
	'includes/modules/class-wpcpm-students-dashboard.php',
	'includes/modules/class-wpcpm-students-table.php',
	'includes/modules/class-wpcpm-student-flags.php',
	'includes/modules/class-wpcpm-student-feedback.php',
	'includes/modules/class-wpcpm-student-graduation.php',
	'includes/modules/class-wpcpm-student-report-form.php',
	'includes/modules/class-wpcpm-mentor-calls.php',
	'includes/modules/class-wpcpm-mentor-notes.php',
	'includes/modules/class-wpcpm-tutor-transcripts-view.php',
	'includes/modules/class-wpcpm-tutor-store.php',
	'includes/modules/class-wpcpm-mentor-assigned.php',
	'includes/modules/class-wpcpm-mentors-dashboard.php',
	'includes/modules/class-wpcpm-institution-roster.php',
	'includes/modules/class-wpcpm-institution-roster-view.php',
	'includes/modules/class-wpcpm-institution-students.php',
	'includes/modules/class-wpcpm-institution-student-form.php',
	'includes/modules/class-wpcpm-sponsor-members.php',
	'includes/modules/class-wpcpm-institution-members.php',
	'includes/tools/class-wpcpm-duplicate-finder.php',
	'includes/tools/class-wpcpm-duplicate-rules.php',
	'includes/tools/class-wpcpm-duplicate-vault.php',
	'includes/tools/class-wpcpm-duplicate-finder-screen.php',
	'includes/modules/class-wpcpm-students.php',
	'includes/modules/class-wpcpm-mentor-engagement.php',
	'includes/modules/class-wpcpm-mentor-activation.php',
	'includes/modules/class-wpcpm-mentor-provision.php',
	'includes/modules/class-wpcpm-mentor-airtable-row.php',
	'includes/modules/class-wpcpm-mentor-application-form.php',
	'includes/modules/class-wpcpm-group-sessions.php',
	'includes/modules/class-wpcpm-student-questions.php',
	'includes/modules/class-wpcpm-mentors-sync.php',
	'includes/tools/class-wpcpm-mentor-checker.php',
	'includes/modules/class-wpcpm-mentors.php',
	'includes/modules/class-wpcpm-mentor-directory.php',
	// Two files 3.9 does not list, read because they test a student's key: the Students
	// row writer (design 14 gives it to A41) and the Student Duplicate Finder's scan.
	'includes/modules/class-wpcpm-student-airtable-row.php',
	'includes/tools/class-wpcpm-duplicates-scan.php',
	// Read because it tests a student's key: the audit log's test of the student an AI Mentor
	// transcript's opening is about.
	'includes/modules/class-wpcpm-institution-audit.php',
	// Read because a registration becomes a student's record: the registration, its process and the
	// Registrations tab, so a call of the old test added there is seen.
	'includes/modules/class-wpcpm-student-registration.php',
	'includes/modules/class-wpcpm-student-registration-process.php',
	'includes/modules/class-wpcpm-student-registrations-tab.php',
);

// The files of the Student Duplicate Finder that 3.9 retires with it: its four, and its scan.
$retired_files = array(
	'includes/tools/class-wpcpm-duplicate-finder.php',
	'includes/tools/class-wpcpm-duplicate-rules.php',
	'includes/tools/class-wpcpm-duplicate-vault.php',
	'includes/tools/class-wpcpm-duplicate-finder-screen.php',
	'includes/tools/class-wpcpm-duplicates-scan.php',
);
$retired = 'retired with the Student Duplicate Finder';

// Each row: file, function, reason, and how many of the function's calls the row owns.
//
// A student's or a mentor's key, each row with the task that moves it. Each task of 3.9
// removes its rows and lowers the count pinned below.
// The students sync's phase_tutors() tested a Students row ID here too, and now asks
// WPCPM_People_Keys::is_enrollment_key(); its institution's test stays below.
$ab   = 'includes/class-wpcpm-ability-answers.php';
$ri   = 'includes/class-wpcpm-roster-index.php';
$mod  = 'includes/modules/class-wpcpm-';
$tool = 'includes/tools/class-wpcpm-';

$still = array(
	array( $tool . 'duplicate-vault.php', 'keep', $retired, 1 ),
	array( $tool . 'duplicates-scan.php', 'refs_for', $retired, 1 ),
);

// An institution's key, left on is_record_id( by design 3.9. Read in the code, not in the
// design's list: the roster index's groups(), write_all() and same_record() test only an
// institution's key, and so does the roster view's hidden_fields() (the switcher's argument).
$institution = array(
	array( $ab, 'institutions', 'institution', 1 ),
	array( $ab, 'application_of', 'institution', 1 ),
	array( $ab, 'roster_pool', 'institution', 2 ),
	array( $ri, 'read', 'institution', 1 ),
	array( $ri, 'groups', 'institution', 1 ),
	array( $ri, 'current_counts', 'institution', 1 ),
	array( $ri, 'unlinked_for', 'institution', 1 ),
	array( $ri, 'write_all', 'institution', 2 ),
	array( $ri, 'write_one', 'institution', 2 ),
	array( $ri, 'insert', 'institution', 1 ),
	array( $ri, 'update', 'institution', 1 ),
	array( $ri, 'same_record', 'institution', 2 ),
	array( $mod . 'students-sync.php', 'phase_reports', 'institution', 1 ),
	array( $mod . 'students-sync.php', 'phase_tutors', 'institution', 1 ),
	array( $mod . 'students-sync.php', 'phase_provision', 'institution', 1 ),
	array( $mod . 'students-sync.php', 'queue_course_seed', 'institution', 1 ),
	array( $mod . 'students-sync.php', 'join_students_rows', 'institution', 2 ),
	array( $mod . 'students-sync.php', 'write_roster', 'institution', 1 ),
	array( $mod . 'students-sync.php', 'reconciliation', 'institution', 1 ),
	array( $mod . 'students-table.php', 'roster', 'institution', 1 ),
	array( $mod . 'student-feedback.php', 'record_for', 'institution', 1 ),
	array( $mod . 'institution-roster.php', 'resolve_institution', 'institution', 1 ),
	array( $mod . 'institution-roster.php', 'switcher_options', 'institution', 1 ),
	array( $mod . 'institution-roster.php', 'index_subject', 'institution', 2 ),
	array( $mod . 'institution-roster.php', 'enrollment_subject', 'institution', 1 ),
	array( $mod . 'institution-roster-view.php', 'render', 'institution', 1 ),
	array( $mod . 'institution-roster-view.php', 'hidden_fields', 'institution', 1 ),
	array( $mod . 'institution-students.php', 'index_row', 'institution', 1 ),
	array( $mod . 'institution-students.php', 'handle_change', 'institution', 1 ),
	array( $mod . 'institution-student-form.php', 'resolve_claim', 'institution', 1 ),
	array( $mod . 'institution-members.php', 'institution_of', 'institution', 1 ),
	array( $mod . 'institution-members.php', 'members_of', 'institution', 1 ),
	array( $mod . 'institution-members.php', 'former_members_of', 'institution', 1 ),
	array( $mod . 'institution-members.php', 'attach', 'institution', 1 ),
	array( $mod . 'institution-members.php', 'detach', 'institution', 1 ),
	array( $mod . 'institution-members.php', 'same', 'institution', 2 ),
	array( $mod . 'mentors-sync.php', 'first_link', 'institution', 1 ),
	array( $mod . 'mentors-sync.php', 'schools_conflict', 'institution', 2 ),
	array( $mod . 'institution-audit.php', 'record', 'institution', 1 ),
	array( $mod . 'institution-audit.php', 'move_lead_rows', 'institution', 1 ),
	array( $mod . 'student-registration.php', 'is_test_registration', 'institution', 1 ),
);

// Not a key test, not counted: link IDs resolved to names (design 3.9 names resolve_stored();
// site_names() feeds it, and the mentor row's link_names() and site_country_names() do the
// same for a linked table), and the alias itself. Nor a key test still to move: the audit
// log's is_student_record() and the graduation's rows_of() are student key tests that ask
// WPCPM_People_Keys::is_enrollment_key(), and the one remaining call of the old test in each is
// the fallback for a process that did not load the keys class; and the Students row writer's
// ids_holding() and create() test the row IDs Airtable sends back, which a registration asks for
// only with the setting off; and so do the mentor row's rows_by_email() and first_record_id() and the
// checker's ajax_promote(), whose Mentors row IDs are read, and promoted, with the setting off only; and
// the feedback forms' handle_save() tests the Mentors row ID of the copies' mentor card with the setting
// off only, since once the site keeps the record its save leaves before that test and asks
// WPCPM_People_Keys::is_mentor_key(); and the Institution Dashboard's claim, its cheap subject and its live read
// test a Students or Students Reports row ID with the setting off only, since once the site keeps the record the
// claim and the cheap subject leave before that test and ask WPCPM_People_Keys::is_enrollment_key(); and so do the
// school's correction form's drawing, its diff and its proof of the Students row, since once the site keeps the
// record the form is drawn from the enrollment the claim's reader answers and the save writes that enrollment; and so
// do the school's status change's drawing, its proof of the Students row and its forgetting of the report rows, since
// once the site keeps the record the card is drawn from the enrollment the claim's reader answers, the change moves
// the enrollment the claim decided on, and the roster follows the record.
$not_a_key = array(
	array( $mod . 'mentors-sync.php', 'is_record_id', 'the alias itself', 1 ),
	array( $mod . 'mentors-sync.php', 'resolve_stored', 'link IDs resolved to names', 1 ),
	array( $mod . 'mentors-sync.php', 'site_names', 'link IDs resolved to names', 1 ),
	array( $mod . 'mentor-airtable-row.php', 'link_names', 'link IDs resolved to names', 1 ),
	array( $mod . 'mentor-airtable-row.php', 'site_country_names', 'link IDs resolved to names', 1 ),
	array( $mod . 'student-airtable-row.php', 'refresh_languages', 'link IDs resolved to names', 1 ),
	array( $mod . 'student-airtable-row.php', 'copy', 'link IDs resolved to names', 1 ),
	array( $ab, 'wish', 'a language\'s link ID an old record holds in place of its name, left out of the answer', 1 ),
	array( $mod . 'institution-audit.php', 'is_student_record', 'the fallback when the keys class is not loaded', 1 ),
	array( $mod . 'student-graduation.php', 'rows_of', 'the fallback when the keys class is not loaded', 1 ),
	array( $mod . 'student-airtable-row.php', 'ids_holding', 'they test a row ID Airtable sends back and run with the setting off only', 1 ),
	array( $mod . 'student-airtable-row.php', 'create', 'they test a row ID Airtable sends back and run with the setting off only', 1 ),
	array( $mod . 'mentor-airtable-row.php', 'rows_by_email', 'a Mentors row ID Airtable sends back, read with the setting off only', 1 ),
	array( $mod . 'mentor-airtable-row.php', 'first_record_id', 'a Mentors row ID Airtable sends back, read with the setting off only', 1 ),
	array( $tool . 'mentor-checker.php', 'ajax_promote', 'a Mentors row ID Airtable sends back, read with the setting off only', 1 ),
	array( $mod . 'student-feedback.php', 'handle_save', 'a Mentors row ID read from the copies\' mentor card, with the setting off only', 1 ),
	array( $mod . 'institution-roster.php', 'cached_subject', 'a Students or Students Reports row ID, tested with the setting off only; site mode asks WPCPM_People_Keys', 1 ),
	array( $mod . 'institution-roster.php', 'claim', 'a Students or Students Reports row ID, tested with the setting off only; site mode asks WPCPM_People_Keys', 1 ),
	array( $mod . 'institution-roster.php', 'live_students_row', 'a Students or Students Reports row ID, tested with the setting off only; site mode asks WPCPM_People_Keys', 1 ),
	array( $mod . 'institution-students.php', 'render_form', 'a Students or Students Reports row ID, tested with the setting off only; site mode asks WPCPM_People_Keys', 1 ),
	array( $mod . 'institution-students.php', 'claimed_students_id', 'a Students or Students Reports row ID, tested with the setting off only; site mode asks WPCPM_People_Keys', 1 ),
	array( $mod . 'institution-students.php', 'forget', 'a Students or Students Reports row ID, tested with the setting off only; site mode asks WPCPM_People_Keys', 1 ),
	array( $mod . 'institution-student-form.php', 'render_form', 'a Students or Students Reports row ID, tested with the setting off only; site mode asks WPCPM_People_Keys', 1 ),
	array( $mod . 'institution-student-form.php', 'diff_cells', 'a Students or Students Reports row ID, tested with the setting off only; site mode asks WPCPM_People_Keys', 1 ),
	array( $mod . 'institution-student-form.php', 'students_row_for', 'a Students or Students Reports row ID, tested with the setting off only; site mode asks WPCPM_People_Keys', 2 ),
);

$callers = array();
$missing = array();
foreach ( $keys_files as $rel ) {
	$path = WPCPM_PLUGIN_DIR . $rel;
	if ( ! file_exists( $path ) ) {
		$missing[] = $rel;
		continue;
	}
	$callers[ $rel ] = record_id_callers( (string) file_get_contents( $path ) );
}
ck( 'every file design 3.9 names exists', $missing, array() );

/**
 * The rows of a list whose function holds no is_record_id( call in its file.
 *
 * @param array $rows    Each array( file, function, reason ).
 * @param array $callers File => function => calls.
 * @return string[] Each "file::function".
 */
function stale_rows( array $rows, array $callers ) {
	$stale = array();
	foreach ( $rows as $row ) {
		if ( empty( $callers[ $row[0] ][ $row[1] ] ) ) {
			$stale[] = $row[0] . '::' . $row[1];
		}
	}
	return $stale;
}

/**
 * A list's rows as "file::function" => reason, and the rows written twice.
 *
 * @param array $rows Each array( file, function, reason ).
 * @return array array( keyed rows, doubled rows ).
 */
function keyed_rows( array $rows ) {
	$keyed   = array();
	$doubled = array();
	foreach ( $rows as $row ) {
		$key = $row[0] . '::' . $row[1];
		if ( isset( $keyed[ $key ] ) ) {
			$doubled[] = $key;
		}
		$keyed[ $key ] = $row[2];
	}
	return array( $keyed, $doubled );
}

list( $still_keyed, $still_doubled )             = keyed_rows( $still );
list( $institution_keyed, $institution_doubled ) = keyed_rows( $institution );
list( $not_a_key_keyed, $not_a_key_doubled )     = keyed_rows( $not_a_key );

ck( 'no row of $still is written twice', $still_doubled, array() );
ck( 'no row of $institution is written twice', $institution_doubled, array() );
ck( 'no row of $not_a_key is written twice', $not_a_key_doubled, array() );
ck( 'every row of $still names a function that calls is_record_id( in its file', stale_rows( $still, $callers ), array() );
ck( 'every row of $institution names a function that calls is_record_id( in its file', stale_rows( $institution, $callers ), array() );
ck( 'every row of $not_a_key names a function that calls is_record_id( in its file', stale_rows( $not_a_key, $callers ), array() );

$unlisted = array();
foreach ( $callers as $rel => $functions ) {
	foreach ( $functions as $function => $calls ) {
		$key = $rel . '::' . $function;
		if ( ! isset( $still_keyed[ $key ] ) && ! isset( $institution_keyed[ $key ] ) && ! isset( $not_a_key_keyed[ $key ] ) ) {
			$unlisted[] = $key;
		}
	}
}
ck( 'every function of the 3.9 files that calls is_record_id( is listed', $unlisted, array() );

// Counted by the call: each row says how many of its function's calls it owns, and the rows
// of a function own exactly the calls the scan finds there. A second call added to a listed
// function, or one of two calls moved and the other forgotten, fails here, naming it.
$owned = array();
foreach ( array( $still, $institution, $not_a_key ) as $rows ) {
	foreach ( $rows as $row ) {
		$key           = $row[0] . '::' . $row[1];
		$owned[ $key ] = ( isset( $owned[ $key ] ) ? $owned[ $key ] : 0 ) + $row[3];
	}
}
$found = array();
foreach ( $callers as $rel => $functions ) {
	foreach ( $functions as $function => $calls ) {
		$found[ $rel . '::' . $function ] = $calls;
	}
}
$miscounted = array();
foreach ( $found + $owned as $key => $unused ) {
	$has = isset( $found[ $key ] ) ? $found[ $key ] : 0;
	$own = isset( $owned[ $key ] ) ? $owned[ $key ] : 0;
	if ( $has !== $own ) {
		$miscounted[] = $key . ': ' . $has . ' found, ' . $own . ' in the rows';
	}
}
ck( 'the rows of each function own exactly the calls the scan finds there', $miscounted, array() );

// The functions in both lists, and how many of their calls each list owns.
$split = array();
foreach ( $still as $row ) {
	foreach ( $institution as $other ) {
		if ( $row[0] === $other[0] && $row[1] === $other[1] ) {
			$split[ $row[0] . '::' . $row[1] ] = array( 'still' => $row[3], 'institution' => $other[3] );
		}
	}
}
ck(
	'the functions in both lists, each list\'s calls',
	$split,
	array()
);
ck( 'no row of $not_a_key is also in $still or $institution', array_keys( array_intersect_key( $not_a_key_keyed, $still_keyed + $institution_keyed ) ), array() );

$tasks     = array( 'A34', 'A35', 'A36', 'A37', 'A38', 'A39', 'A41', 'A42', 'A44', 'B9', 'B23', $retired );
$bad_tasks = array();
$by_task   = array();
foreach ( $still_keyed as $key => $task ) {
	if ( ! in_array( $task, $tasks, true ) ) {
		$bad_tasks[] = $key;
	}
	$by_task[ $task ] = isset( $by_task[ $task ] ) ? $by_task[ $task ] + 1 : 1;
}
ksort( $by_task );
ck( 'every row of $still names a task that moves it', $bad_tasks, array() );
ck( 'every row of $institution gives the reason institution', array_keys( array_diff( $institution_keyed, array( 'institution' ) ) ), array() );

$retired_wrong = array();
foreach ( $retired_files as $rel ) {
	foreach ( isset( $callers[ $rel ] ) ? array_keys( $callers[ $rel ] ) : array() as $function ) {
		$key = $rel . '::' . $function;
		if ( ! isset( $still_keyed[ $key ] ) || $retired !== $still_keyed[ $key ] ) {
			$retired_wrong[] = $key;
		}
	}
}
foreach ( $still_keyed as $key => $task ) {
	if ( $retired === $task && ! in_array( strstr( $key, '::', true ), $retired_files, true ) ) {
		$retired_wrong[] = $key;
	}
}
ck( 'every call in the five retired Student Duplicate Finder files is in $still, ' . $retired, $retired_wrong, array() );
ck( 'the retired Student Duplicate Finder rows: 2 (the vault\'s keep() and the scan\'s refs_for())', isset( $by_task[ $retired ] ) ? $by_task[ $retired ] : 0, 2 );

// Plan 5, item 18: five functions design 3.9 lists hold no key test at the base.
$empty_five = array(
	'includes/modules/class-wpcpm-students-sync.php::user_for_record',
	'includes/modules/class-wpcpm-students-sync.php::find_by_record_id',
	'includes/modules/class-wpcpm-mentors-dashboard.php::get_mentees',
	'includes/modules/class-wpcpm-mentors-dashboard.php::is_mentor',
	'includes/modules/class-wpcpm-mentors-dashboard.php::all_mentors',
);
$five_calls = array();
foreach ( $empty_five as $key ) {
	list( $rel, $function ) = explode( '::', $key );
	if ( ! empty( $callers[ $rel ][ $function ] ) ) {
		$five_calls[] = $key;
	}
}
ck( 'the five functions of plan 5, item 18 call no is_record_id(', $five_calls, array() );

// Pinned on 27 November 2026. Each task of 3.9 that moves a caller removes its rows and
// lowers these numbers in the same commit; a new call raises them only with its row.
ck( 'count( $still ) is 2', count( $still ), 2 );
ck( 'count( $institution ) is 41', count( $institution ), 41 );
ck( 'count( $not_a_key ) is 25', count( $not_a_key ), 25 );

/**
 * The calls a list's rows own, added up.
 *
 * @param array $rows Each array( file, function, reason, calls ).
 * @return int
 */
function owned_calls( array $rows ) {
	$sum = 0;
	foreach ( $rows as $row ) {
		$sum += $row[3];
	}
	return $sum;
}
ck( 'the calls of $still: 2', owned_calls( $still ), 2 );
ck( 'the calls of $institution: 49', owned_calls( $institution ), 49 );
ck( 'the calls of $not_a_key: 26', owned_calls( $not_a_key ), 26 );
ck( 'the calls the scan finds in the files read: 77', array_sum( $found ), 77 );
ck(
	'the rows of $still by task',
	$by_task,
	array(
		$retired => 2,
	)
);

// --- The call shapes the scan must see, on a small source of its own. ---
$shapes = record_id_callers( "<?php\nfunction by_string( \$x ) { return array_filter( \$x, 'WPCPM_Airtable::is_record_id' ); }\nfunction by_case( \$y ) { return self::Is_Record_ID( \$y ); }\nfunction plain( \$z ) { return WPCPM_Mentors_Sync::is_record_id( \$z ) && array_filter( \$z, array( 'WPCPM_Airtable', 'is_record_id' ) ); }\nfunction is_record_id( \$v ) { return true; }\n// self::is_record_id( \$w ) in a comment is no call.\n" );
ck( 'the scan sees a string callable ending in ::is_record_id', isset( $shapes['by_string'] ) ? $shapes['by_string'] : 0, 1 );
ck( 'the scan sees a call in another letter case', isset( $shapes['by_case'] ) ? $shapes['by_case'] : 0, 1 );
ck( 'the scan sees a static call and an array callable, two in one function', isset( $shapes['plain'] ) ? $shapes['plain'] : 0, 2 );
ck( 'the scan reads no declaration and no comment as a call', array_keys( $shapes ), array( 'by_string', 'by_case', 'plain' ) );

// --- Key tests on a literal record-ID pattern, which the call scan cannot see. ---
//
// A constant string holding `rec[A-Za-z0-9]{14}`, outside comments, in the same files. Each
// function holding one is pinned with its reason; a new literal test fails, naming it.
$literal_reasons = array(
	$tool . 'duplicate-finder.php::(outside a function)' => $retired . ' (PAIR_PATTERN)',
	$tool . 'duplicate-rules.php::reduce'                => $retired,
	$mod . 'mentor-directory.php::listed'                => 'a link ID the design excludes',
	$mod . 'mentor-assigned.php::line'                   => 'an institution\'s key',
	$mod . 'institution-audit.php::is_student_record'    => 'the fallback when the keys class is not loaded',
	$ab . '::masked'                                     => 'a record ID in a note\'s text stays visible, not a key',
);
$literals = array();
foreach ( $keys_files as $rel ) {
	if ( ! file_exists( WPCPM_PLUGIN_DIR . $rel ) ) {
		continue;
	}
	foreach ( literal_record_patterns( (string) file_get_contents( WPCPM_PLUGIN_DIR . $rel ) ) as $function => $n ) {
		$literals[ $rel . '::' . $function ] = $n;
	}
}
ksort( $literals );
$pinned_literals = array_keys( $literal_reasons );
sort( $pinned_literals );
ck( 'every function holding a literal record-ID pattern is pinned, and every pinned one holds one', array_keys( $literals ), $pinned_literals );
ck( 'the literal record-ID patterns: 6', array_sum( $literals ), 6 );
$literal_shapes = literal_record_patterns( "<?php\nfunction one( \$a ) { return preg_match( '/^rec[A-Za-z0-9]{14}\$/', \$a ); }\n// '/^rec[A-Za-z0-9]{14}\$/' in a comment is no test.\n" );
ck( 'the literal scan sees a pattern in a function and none in a comment', $literal_shapes, array( 'one' => 1 ) );

printf( "\n%s (%d checks)\n", $fail ? sprintf( '%d FAILURE(S)', $fail ) : 'ALL PASS', $total );

exit( $fail ? 1 : 0 );
