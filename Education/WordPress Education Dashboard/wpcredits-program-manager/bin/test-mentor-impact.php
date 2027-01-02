<?php
/**
 * WPCPM_Mentor_Impact: the mentor impact figures, counted from the record.
 *
 * What each block pins, and why:
 *
 * - **The figures.** One record of made-up mentors, schools and students, against every public figure, every total
 *   and the row per mentor, by the rules of section 6 of the design.
 * - **What holds between the views.** The five sums that tie the rows to the totals, while no student names two
 *   mentors.
 * - **Each student once, from their start day.** A second record, of people with two enrollments: one mentor twice,
 *   two mentors, a mentor and none, a start to come beside one that has come. Each figure counts the person once, a
 *   student of two mentors is in both rows, and the sums then hold as "at least" (design, section 14).
 * - **Beside the stats reader.** Both records through `WPCPM_Program_Stats::build()`: the students in the program
 *   are the same students, and with every enrollment naming an active mentor the three student figures are the
 *   stats page's. The class repeats that reader's rule of who counts, so this is what holds the two together.
 * - **Nothing about a person.** The public parts and the totals are searched for an address, a name, a key, a country
 *   and a language.
 * - **Nothing to count, and fields of the wrong types.** Zeros, empty lists and no median, nothing divided by zero,
 *   and a record counted only where the field at fault is not needed.
 *
 * - **The three answers.** On a stand-in site: `copies` and nothing read while the site runs on Airtable's copies; on
 *   the record one query a kind of record, the people numbered by account and by address and nothing else of a
 *   person handed on, the public answer key by key, the figures kept an hour with no row and no list of every area,
 *   the totals from what is kept, the report counted afresh and kept nowhere, and one filter hooked. A kept answer of
 *   another shape is counted again.
 * - **A read that fails.** Records found and not one read, a store that breaks, a mentor list that breaks, a throwing
 *   filter: `unavailable`, nothing kept, and one line in the error log an hour with the throwable's class, its file's
 *   base name and its line, never its message; the real `WPCPM_Ceiling`, on a clock of the suite's.
 * - **A record with nobody in it.** Zeros, and no median.
 *
 * `build()` is a pure function, so the blocks about it stand up no WordPress; the later blocks stand up the site the
 * answers read, as `bin/test-program-stats.php` does.
 *
 * Run from the plugin root:  php bin/test-mentor-impact.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'HOUR_IN_SECONDS', 3600 );

function wp_json_encode( $data ) {
	return json_encode( $data );
}

// The one accented letter the checks use is enough of WordPress's remove_accents().
function remove_accents( $text ) {
	return strtr( $text, array( 'ñ' => 'n' ) );
}

// A filter is what a check puts in $filters under its name.
$filters = array();
function apply_filters( $hook, $value ) {
	global $filters;
	return isset( $filters[ $hook ] ) ? $filters[ $hook ]( $value ) : $value;
}

require dirname( __DIR__ ) . '/includes/modules/class-wpcpm-institution-agreement.php';
// What a school is part of (`WPCPM_Institution_Groups`), which the stats' count reads from its rows.
require_once dirname( __DIR__ ) . '/includes/class-wpcpm-airtable.php';
require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-mentors-sync.php';
require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-institutions-index.php';
require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-institution-groups.php';
require dirname( __DIR__ ) . '/includes/modules/class-wpcpm-program-stats.php';
require dirname( __DIR__ ) . '/includes/modules/class-wpcpm-mentor-records.php';
require dirname( __DIR__ ) . '/includes/modules/class-wpcpm-mentor-impact.php';

$fails = 0;
$total = 0;

function ck( $label, $got, $want ) {
	global $fails, $total;
	++$total;
	if ( $got === $want ) {
		echo 'ok   ' . $label . "\n";
		return;
	}
	++$fails;
	echo 'FAIL ' . $label . "\n";
	echo '       expected: ' . var_export( $want, true ) . "\n";
	echo '       actual:   ' . var_export( $got, true ) . "\n";
}

// Whether a row's To date is under one of the three columns it holds.
function under_a_part( $row ) {
	return $row['to_date'] < max( $row['now'], $row['graduated'], $row['left'] );
}

$now = gmmktime( 12, 0, 0, 12, 23, 2026 ); // Today is 23 December 2026, UTC.

// A mentor record as WPCPM_Mentor_Records::get() gives one: active, one area, no month of joining.
function men( $key, array $over = array() ) {
	static $n = 0;
	++$n;
	return array_merge(
		array(
			'key'       => $key,
			'removed'   => false,
			'state'     => 'active',
			'name'      => 'Mentor ' . strtoupper( substr( $key, 1 ) ),
			'email'     => $key . '@example.test',
			'expertise' => array( 'Core' ),
			'since'     => 0,
			'post_id'   => 10 + $n,
			'user_id'   => 100 + $n,
		),
		$over
	);
}

// An enrollment as WPCPM_Enrollments::get() gives one: enrolled at a real school with mentor A since September 2026.
function enr( array $over = array() ) {
	static $n = 0;
	++$n;
	return array_merge(
		array(
			'key'          => 'k' . $n,
			'removed'      => false,
			'state'        => 'enrolled',
			'institution'  => 'recA',
			'mentor'       => 'mA',
			'start'        => '2026-09-01',
			'end'          => '',
			'answers'      => array(),
			'registration' => array(),
			'graduation'   => array(),
			'feedback'     => array(),
		),
		$over
	);
}

/*
 * ------------------------------------------------------------------
 * The figures
 * ------------------------------------------------------------------
 */

$mentors = array(
	men( 'mA', array( 'expertise' => array( 'Core', 'Docs' ), 'since' => gmmktime( 0, 0, 0, 9, 10, 2025 ) ) ),
	men( 'mB', array( 'expertise' => 'core, Polyglots, Design', 'since' => '2025-11-03' ) ),
	men( 'mC', array( 'expertise' => array( 'Core', 'Core', 'design' ), 'since' => 0, 'user_id' => 0 ) ), // No since, no account.
	men( 'mD', array( 'name' => '', 'since' => gmmktime( 0, 0, 0, 1, 5, 2026 ) ) ),                      // Active, not listed.
	men( 'mE', array( 'state' => 'inactive', 'since' => gmmktime( 0, 0, 0, 9, 20, 2025 ) ) ),
	men( 'mF', array( 'removed' => true ) ),
	men( 'mG', array( 'expertise' => array( 'Core', 'Docs' ), 'since' => (string) gmmktime( 0, 0, 0, 11, 20, 2025 ) ) ),
	men( 'mH', array( 'since' => gmmktime( 0, 0, 0, 2, 1, 2027 ) ) ),                                    // A month that has not come.
);
$public  = array(
	'mA' => array( 'country' => 'Spain', 'languages' => array( 'Spanish', 'English' ) ),
	'mB' => array( 'country' => 'Spain, Portugal', 'languages' => array( 'Bangla' ) ),
	'mC' => array( 'country' => 'portugal', 'languages' => array( 'Bengali', 'english' ) ),
	'mG' => array( 'country' => 'Kenya', 'languages' => array( 'Swahili' ) ),
	'mH' => array( 'country' => '', 'languages' => array() ),
	'mE' => array( 'country' => 'Japan', 'languages' => array( 'Japanese' ) ), // A row for an inactive record: not public.
	'mZ' => array( 'country' => 'Peru', 'languages' => array( 'Quechua' ) ),   // A row with no record: not public.
);

$enrollments = array(
	enr(),
	enr( array( 'state' => 'paused', 'mentor' => ' mA ', 'institution' => 'recB', 'start' => '2026-02-10' ) ), // A key held with spaces.
	enr( array( 'state' => 'pending', 'mentor' => 'mB', 'start' => '2026-12-23' ) ),     // Starts today: started.
	enr( array( 'state' => 'graduated', 'start' => '2025-09-15' ) ),
	enr( array( 'state' => 'graduated', 'mentor' => 'mE', 'start' => '2025-10-01' ) ),
	enr( array( 'state' => 'dropped_out', 'mentor' => 'mE', 'start' => '2026-03-03' ) ),
	enr( array( 'state' => 'failed', 'mentor' => 'mB', 'start' => '2026-04-04' ) ),
	enr( array( 'mentor' => 'mE', 'start' => '2026-10-10' ) ),                          // In the program, naming an inactive mentor.
	enr( array( 'mentor' => '' ) ),
	enr( array( 'mentor' => 'mNONE' ) ),                                               // A mentor with no record.
	enr( array( 'state' => 'graduated', 'mentor' => 'mF', 'start' => '2026-01-05' ) ), // A removed record is no record.
	enr( array( 'start' => '2027-01-15' ) ),                                            // A day that has not come.
	enr( array( 'mentor' => 'mB', 'start' => '' ) ),                                    // No start date: no day to wait for.
	enr( array( 'state' => 'registered' ) ),
	enr( array( 'state' => 'not_moving_forward' ) ),
	enr( array( 'state' => 'spam' ) ),
	enr( array( 'institution' => 'recD' ) ),                                            // A test school.
	enr( array( 'removed' => true ) ),
	enr( array( 'mentor' => 'mG', 'start' => '2026-13-45' ) ),                          // Not a date: none to wait for either.
	enr( array( 'mentor' => 'mG', 'start' => '2026-12-28' ) ),                          // This month, and its day has not come.
);
for ( $i = 0; $i < 6; $i++ ) {
	$enrollments[] = enr( array( 'mentor' => 'mC', 'institution' => 'recC', 'start' => '2026-11-01' ) );
}

$context = array(
	'now'          => $now,
	'test_schools' => array( 'recD' => true ),
	'aliases'      => array( 'bangla' => 'bengali' ),
	'public'       => $public,
);
$got     = WPCPM_Mentor_Impact::build( $mentors, $enrollments, $context );

ck( 'the parts, in order', array_keys( $got ), array( 'built', 'mentors', 'mentoring', 'growth', 'teams', 'totals', 'rows', 'areas' ) );
ck( 'built is the clock it was handed', $got['built'], $now );
ck( 'the mentors: a public row with a live, active record; a country cell split at its commas; two spellings of a language once', $got['mentors'], array( 'active' => 5, 'countries' => 3, 'languages' => 4 ) );
ck( 'the mentoring: a student from their start day, and one with no start date from Enrolled on', $got['mentoring'], array( 'mentored' => 18, 'now' => 11, 'graduates' => 3 ) );
ck( 'growth: every month from the first to this one', $got['growth']['months'], array( '2025-09', '2025-10', '2025-11', '2025-12', '2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12' ) );
ck(
	'growth: public mentors by the month of since, a Unix time, digits or a date; none for no since or a month not come',
	array( $got['growth']['joined'], $got['growth']['cumulative'] ),
	array( array( 1, 0, 2, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0 ), array( 1, 1, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3 ) )
);
// From the final review: a Unix time after the year 9999 has a month with five digits for its year, which sorts before
// this month as text. One such since made the chart ten thousand months long, and the theme then refused the whole
// answer, with no line in the log. It is no moment the chart can hold: the mentor is in the cards and in no month, and
// the row says no since, as for a year before FIRST_YEAR.
$far = WPCPM_Mentor_Impact::build(
	array(
		men( 'mA', array( 'since' => gmmktime( 0, 0, 0, 9, 10, 2025 ) ) ),
		men( 'mG', array( 'since' => 300000000000 ) ),
		men( 'mH', array( 'since' => '300000000000' ) ),
		men( 'mB', array( 'since' => gmmktime( 23, 59, 59, 12, 31, 9999 ) ) ), // The last moment there is: a month that has not come.
	),
	array(),
	$context
);
ck(
	'a since after the year 9999 is in the cards and in no month, and its row says no since',
	array( $far['mentors']['active'], $far['growth']['months'][0] ?? null, count( $far['growth']['months'] ), array_sum( $far['growth']['joined'] ), array_column( $far['rows'], 'since', 'key' ) ),
	array( 4, '2025-09', 16, 1, array( 'mA' => gmmktime( 0, 0, 0, 9, 10, 2025 ), 'mB' => gmmktime( 23, 59, 59, 12, 31, 9999 ), 'mG' => 0, 'mH' => 0 ) ) // The rows by name.
);
ck(
	'areas: public mentors only, once a mentor, case aside, spelled as first met; most named first, then A to Z',
	$got['areas'],
	array(
		array( 'name' => 'Core', 'mentors' => 5, 'public' => true ),
		array( 'name' => 'Design', 'mentors' => 2, 'public' => false ),
		array( 'name' => 'Docs', 'mentors' => 2, 'public' => false ),
		array( 'name' => 'Polyglots', 'mentors' => 1, 'public' => false ),
	)
);
ck( 'teams: the areas at least five mentors name, a name and a count', $got['teams'], array( array( 'name' => 'Core', 'mentors' => 5 ) ) );
ck(
	'the totals',
	$got['totals'],
	array(
		'active'                 => 6,
		'active_not_listed'      => 1,
		'inactive'               => 1,
		'with_students'          => 4,
		'without_students'       => 2,
		'over_five'              => 1,
		'largest'                => 6,
		'median'                 => 2.0,
		'with_a_graduate'        => 2,
		'no_active_mentor'       => 3,
		'naming_none'            => 1,
		'naming_inactive'        => 1,
		'naming_no_record'       => 1,
		'not_started'            => 2,
		'of_no_record'           => 2,
		'graduates_of_no_record' => 1,
	)
);
ck(
	'the rows: every live record, the most students in the program first, then by name, then by key; To date also holds a student still to start',
	array_map(
		static function ( $row ) {
			return array( $row['key'], $row['now'], $row['to_date'], $row['graduated'], $row['left'], $row['schools'] );
		},
		$got['rows']
	),
	array( array( 'mC', 6, 6, 0, 0, 1 ), array( 'mA', 2, 4, 1, 0, 2 ), array( 'mB', 2, 3, 0, 1, 1 ), array( 'mE', 1, 3, 1, 1, 1 ), array( 'mG', 1, 2, 0, 0, 1 ), array( 'mD', 0, 0, 0, 0, 0 ), array( 'mH', 0, 0, 0, 0, 0 ) )
);
ck(
	'a row: the keys, with the record\'s own post, account, name, state and since',
	$got['rows'][1],
	array(
		'key'       => 'mA',
		'post_id'   => 11,
		'user_id'   => 101,
		'name'      => 'Mentor A',
		'state'     => 'active',
		'since'     => gmmktime( 0, 0, 0, 9, 10, 2025 ),
		'now'       => 2,
		'to_date'   => 4,
		'graduated' => 1,
		'left'      => 0,
		'schools'   => 2,
	)
);
ck(
	'a row\'s since is a Unix time whatever it was held as, and 0 for none',
	array_column( $got['rows'], 'since', 'key' ),
	array(
		'mC' => 0,
		'mA' => gmmktime( 0, 0, 0, 9, 10, 2025 ),
		'mB' => gmmktime( 0, 0, 0, 11, 3, 2025 ),
		'mE' => gmmktime( 0, 0, 0, 9, 20, 2025 ),
		'mG' => gmmktime( 0, 0, 0, 11, 20, 2025 ),
		'mD' => gmmktime( 0, 0, 0, 1, 5, 2026 ),
		'mH' => gmmktime( 0, 0, 0, 2, 1, 2027 ),
	)
);

/*
 * ------------------------------------------------------------------
 * What holds between the views (design, section 14), while no student names two mentors
 * ------------------------------------------------------------------
 */

$rows   = $got['rows'];
$active = array_filter(
	$rows,
	static function ( $row ) {
		return 'active' === $row['state'];
	}
);
ck( 'the active rows\' In the program is Students with a mentor now', array_sum( array_column( $active, 'now' ) ), $got['mentoring']['now'] );
ck( 'the three kinds with no active mentor add up', $got['totals']['naming_none'] + $got['totals']['naming_inactive'] + $got['totals']['naming_no_record'], $got['totals']['no_active_mentor'] );
ck( 'the rows\' Graduated and the graduates of no record', array_sum( array_column( $rows, 'graduated' ) ) + $got['totals']['graduates_of_no_record'], $got['mentoring']['graduates'] );
ck( 'the rows\' To date and the students of no record', array_sum( array_column( $rows, 'to_date' ) ) + $got['totals']['of_no_record'], $got['mentoring']['mentored'] + $got['totals']['not_started'] );
ck(
	'each row\'s To date is its three parts and the students still to start, who are Not started yet',
	array_sum( array_column( $rows, 'to_date' ) ) - array_sum( array_column( $rows, 'now' ) ) - array_sum( array_column( $rows, 'graduated' ) ) - array_sum( array_column( $rows, 'left' ) ),
	$got['totals']['not_started']
);
ck( 'no row\'s To date is under one of its parts', array_filter( $rows, 'under_a_part' ), array() );

// Left counts whatever the start day, as To date does: a student who left before starting is in both, and in no
// other column. The view's line under the table says so.
$early = WPCPM_Mentor_Impact::build(
	array( men( 'mA' ) ),
	array( enr( array( 'state' => 'dropped_out', 'start' => '2027-02-01' ) ) ),
	array( 'now' => $now )
);
ck(
	'a student who left before their start day: To date and Left in the row, no other column, and Not started yet',
	array( $early['rows'][0]['now'], $early['rows'][0]['to_date'], $early['rows'][0]['graduated'], $early['rows'][0]['left'], $early['totals']['not_started'], $early['mentoring'] ),
	array( 0, 1, 0, 1, 1, array( 'mentored' => 0, 'now' => 0, 'graduates' => 0 ) )
);

/*
 * ------------------------------------------------------------------
 * Each student once, from their start day (design, section 14)
 * ------------------------------------------------------------------
 *
 * Eleven people, each with the number the read gives a person. Without a number an enrollment is a person of its own,
 * and so is one whose number is no whole number.
 */

$twice = array(
	// 1: two tracks under way with one mentor, at two schools.
	enr( array( 'person' => 1 ) ),
	enr( array( 'person' => 1, 'institution' => 'recB' ) ),
	enr( array( 'person' => 1, 'mentor' => 'mB', 'removed' => true ) ),
	// 2: graduated with one mentor, under way with another.
	enr( array( 'person' => 2, 'state' => 'graduated', 'start' => '2025-09-01' ) ),
	enr( array( 'person' => 2, 'mentor' => 'mB' ) ),
	// 3: one track names no mentor and the other an active one: the student has a mentor now.
	enr( array( 'person' => 3, 'mentor' => '' ) ),
	enr( array( 'person' => 3, 'mentor' => 'mC' ) ),
	// 4: an inactive mentor and a mentor with no record: counted under the inactive one.
	enr( array( 'person' => 4, 'mentor' => 'mE' ) ),
	enr( array( 'person' => 4, 'mentor' => 'mNONE' ) ),
	// 5: one track started and one still to start, with one mentor: mentored, and not Not started yet.
	enr( array( 'person' => 5, 'mentor' => 'mG', 'start' => '2026-10-01' ) ),
	enr( array( 'person' => 5, 'mentor' => 'mG', 'start' => '2027-02-01' ) ),
	// 6: still to start.
	enr( array( 'person' => 6, 'mentor' => 'mG', 'start' => '2027-02-01' ) ),
	// A number that is no whole number: a person of its own, and not person 5.
	enr( array( 'person' => '5', 'mentor' => 'mG', 'start' => '2026-10-01' ) ),
	// 8: a spam enrollment, one at a test school and a registered one: nobody to count.
	enr( array( 'person' => 8, 'state' => 'spam' ) ),
	enr( array( 'person' => 8, 'institution' => 'recD' ) ),
	enr( array( 'person' => 8, 'state' => 'registered' ) ),
	// 9: under way with a mentor of no record, after leaving an inactive mentor: the track under way says the kind.
	enr( array( 'person' => 9, 'mentor' => 'mNONE' ) ),
	enr( array( 'person' => 9, 'mentor' => 'mE', 'state' => 'dropped_out', 'start' => '2026-03-01' ) ),
	// 10: graduated twice, with two mentors, at another school.
	enr( array( 'person' => 10, 'state' => 'graduated', 'institution' => 'recC', 'start' => '2025-09-01' ) ),
	enr( array( 'person' => 10, 'state' => 'graduated', 'institution' => 'recC', 'mentor' => 'mB', 'start' => '2025-10-01' ) ),
	// 11: under way with two active mentors.
	enr( array( 'person' => 11 ) ),
	enr( array( 'person' => 11, 'mentor' => 'mB', 'institution' => 'recB' ) ),
);
$once  = WPCPM_Mentor_Impact::build( $mentors, $twice, $context );

ck( 'each student once: mentored to date, with a mentor now, graduates who had a mentor', $once['mentoring'], array( 'mentored' => 9, 'now' => 6, 'graduates' => 2 ) );
ck(
	'each student once: with no active mentor, by the track under way, an inactive mentor before one of no record; still to start; of no record',
	array_intersect_key( $once['totals'], array_flip( array( 'no_active_mentor', 'naming_none', 'naming_inactive', 'naming_no_record', 'not_started', 'of_no_record', 'graduates_of_no_record' ) ) ),
	array(
		'no_active_mentor'       => 2,
		'naming_none'            => 0,
		'naming_inactive'        => 1,
		'naming_no_record'       => 1,
		'not_started'            => 1,
		'of_no_record'           => 2,
		'graduates_of_no_record' => 0,
	)
);
ck(
	'each student once in a column of a row, a student of two mentors in both rows, a school once',
	array_map(
		static function ( $row ) {
			return array( $row['key'], $row['now'], $row['to_date'], $row['graduated'], $row['left'], $row['schools'] );
		},
		$once['rows']
	),
	array( array( 'mA', 2, 4, 2, 0, 3 ), array( 'mB', 2, 3, 1, 0, 3 ), array( 'mG', 2, 3, 0, 0, 1 ), array( 'mC', 1, 1, 0, 0, 1 ), array( 'mE', 1, 2, 0, 1, 1 ), array( 'mD', 0, 0, 0, 0, 0 ), array( 'mH', 0, 0, 0, 0, 0 ) )
);
// Departments: a mentor's schools are institutions. One student at each of two departments is one school.
$dept_students = array(
	enr( array( 'person' => 31, 'institution' => 'recEXA00000000011' ) ),
	enr( array( 'person' => 32, 'institution' => 'recEXA00000000012' ) ),
	enr( array( 'person' => 33, 'institution' => 'recEXA00000000013' ) ),
	enr( array( 'person' => 34, 'institution' => 'recEXA00000000014' ) ),
	enr( array( 'person' => 35, 'institution' => 'recEXA00000000010' ) ),
);
$dept_parts    = array( 'recEXA00000000011' => 'name:example city college', 'recEXA00000000012' => 'name:example city college', 'recEXA00000000014' => 'recEXA00000000013' );
$dept_row      = static function ( array $context ) use ( $dept_students, $now ) {
	$row = WPCPM_Mentor_Impact::build( array( men( 'mA' ) ), $dept_students, array( 'now' => $now ) + $context )['rows'][0];
	return array( $row['now'], $row['schools'] );
};
ck( 'departments: a mentor with a student at each of two departments has one school; an institution and its department are one', $dept_row( array( 'institutions' => $dept_parts ) ), array( 5, 3 ) );
ck( 'departments: with nothing part of anything the same students are at five schools', array( $dept_row( array() ), $dept_row( array( 'institutions' => array() ) ) ), array( array( 5, 5 ), array( 5, 5 ) ) );
ck( 'departments: what is no list, and an entry that is no text, are read as nothing part of anything', array( $dept_row( array( 'institutions' => 'none' ) ), $dept_row( array( 'institutions' => array( 'recEXA00000000011' => array( 'x' ), 'recEXA00000000012' => '', 'recEXA00000000014' => 7 ) ) ) ), array( array( 5, 5 ), array( 5, 5 ) ) );

ck(
	'the mentors\' figures come from those rows',
	array_intersect_key( $once['totals'], array_flip( array( 'with_students', 'without_students', 'over_five', 'largest', 'median', 'with_a_graduate' ) ) ),
	array(
		'with_students'    => 4,
		'without_students' => 2,
		'over_five'        => 0,
		'largest'          => 2,
		'median'           => 2.0,
		'with_a_graduate'  => 2,
	)
);

$once_rows   = $once['rows'];
$once_active = array_filter(
	$once_rows,
	static function ( $row ) {
		return 'active' === $row['state'];
	}
);
ck( 'a student under way with two active mentors: the active rows\' In the program is over Students with a mentor now, by that student', array_sum( array_column( $once_active, 'now' ) ) - $once['mentoring']['now'], 1 );
ck( 'the three kinds with no active mentor still add up', $once['totals']['naming_none'] + $once['totals']['naming_inactive'] + $once['totals']['naming_no_record'], $once['totals']['no_active_mentor'] );
ck( 'a graduate of two mentors: the rows\' Graduated is over Graduates who had a mentor, by that graduate', array_sum( array_column( $once_rows, 'graduated' ) ) + $once['totals']['graduates_of_no_record'] - $once['mentoring']['graduates'], 1 );
ck( 'the rows\' To date and the students of no record are over the students, by each second mentor', array_sum( array_column( $once_rows, 'to_date' ) ) + $once['totals']['of_no_record'] - $once['mentoring']['mentored'] - $once['totals']['not_started'], 5 );
ck( 'no row\'s To date is under one of its parts, here either', array_filter( $once_rows, 'under_a_part' ), array() );

/*
 * ------------------------------------------------------------------
 * Beside the stats reader, for the same records
 * ------------------------------------------------------------------
 */

foreach (
	array(
		'an enrollment a student' => array( $enrollments, $got, array( 19, 14, 3 ) ),
		'students of two tracks'  => array( $twice, $once, array( 9, 8, 2 ) ),
	) as $label => list( $records, $counted, $figures )
) {
	$stats = WPCPM_Program_Stats::build( $records, array( 'now' => $now, 'test_schools' => array( 'recD' => true ) ) );
	ck( $label . ': the stats page\'s joined, in the program and graduates', array( $stats['scale']['joined'], $stats['scale']['in_program'], $stats['outcomes']['graduates'] ), $figures );
	ck( $label . ': in the program is the stats page\'s: with a mentor now and with no active mentor', $counted['mentoring']['now'] + $counted['totals']['no_active_mentor'], $stats['scale']['in_program'] );
	ck( $label . ': never over the stats page', array( $counted['mentoring']['mentored'] <= $stats['scale']['joined'], $counted['mentoring']['graduates'] <= $stats['outcomes']['graduates'] ), array( true, true ) );
	$all_a = array_map(
		static function ( $row ) {
			return array( 'mentor' => 'mA' ) + $row;
		},
		$records
	);
	$same  = WPCPM_Mentor_Impact::build( $mentors, $all_a, $context );
	ck(
		$label . ': every enrollment naming an active mentor: the stats page\'s three figures',
		$same['mentoring'],
		array(
			'mentored'  => $stats['scale']['joined'],
			'now'       => $stats['scale']['in_program'],
			'graduates' => $stats['outcomes']['graduates'],
		)
	);
}

/*
 * ------------------------------------------------------------------
 * Nothing about a person
 * ------------------------------------------------------------------
 */

ck( 'nothing about a person leaves the public parts or the totals', preg_match( '/@|Mentor [A-H]|"m[A-Z]"|spain|portugal|kenya|bengali|swahili/i', (string) wp_json_encode( array_diff_key( $got, array( 'rows' => 1 ) ) ) ), 0 );

/*
 * ------------------------------------------------------------------
 * Nothing to count, and fields of the wrong types
 * ------------------------------------------------------------------
 */

$bare = WPCPM_Mentor_Impact::build( array(), array(), array() );
ck(
	'an empty record: zeros, no month, no area, no row, no median',
	array( $bare['mentors'], $bare['mentoring'], $bare['growth'], $bare['teams'], $bare['rows'], $bare['areas'], $bare['totals']['median'], array_sum( array_diff_key( $bare['totals'], array( 'median' => 1 ) ) ), count( $bare['totals'] ), $bare['built'] ),
	array(
		array( 'active' => 0, 'countries' => 0, 'languages' => 0 ),
		array( 'mentored' => 0, 'now' => 0, 'graduates' => 0 ),
		array( 'months' => array(), 'joined' => array(), 'cumulative' => array() ),
		array(),
		array(),
		array(),
		null,
		0,
		16,
		0,
	)
);

$raised = array();
set_error_handler(
	static function ( $level, $message ) use ( &$raised ) {
		$raised[] = $message;
		return true;
	}
);
$odd = WPCPM_Mentor_Impact::build(
	array(
		'not a record',
		men( 'mX', array( 'state' => array( 'active' ), 'name' => array( 'x' ), 'expertise' => null, 'since' => 'soon' ) ),
		men( 'mY', array( 'expertise' => array( array( 'x' ), ' ', 7 ), 'since' => array() ) ),
		array( 'removed' => false ),
	),
	array(
		'not a record',
		enr( array( 'state' => array( 'enrolled' ), 'mentor' => 'mY' ) ),
		enr( array( 'mentor' => array( 'mY' ), 'start' => 20260901 ) ),
		enr( array( 'mentor' => 'mY', 'institution' => array( 'x' ), 'start' => null ) ),
		enr( array( 'mentor' => 'mY', 'start' => '', 'person' => array( 3 ) ) ),
		enr( array( 'mentor' => 'mY', 'start' => '', 'person' => '3' ) ),
		enr( array( 'mentor' => 'mY', 'start' => '', 'person' => 3.0 ) ),
	),
	array(
		'now'          => 'noon',
		'test_schools' => 'none',
		'aliases'      => array( 'bangla' => array() ),
		'public'       => array(
			'mY' => 'not a row',
			'mX' => array( 'country' => array( 'x' ), 'languages' => 'Spanish' ),
		),
	)
);
restore_error_handler();
ck(
	'fields of the wrong types: no notice, each record counted where the field is not needed, and a number that is no whole number nobody\'s',
	array( $raised, $odd['built'], $odd['totals']['active'], $odd['totals']['inactive'], $odd['mentors'], $odd['mentoring'], array_column( $odd['areas'], 'name' ), $odd['totals']['naming_none'], array_column( $odd['rows'], 'name', 'key' ) ),
	array(
		array(),
		0,
		1,
		1,
		array( 'active' => 1, 'countries' => 0, 'languages' => 0 ),
		array( 'mentored' => 4, 'now' => 4, 'graduates' => 0 ),
		array( '7' ),
		1,
		array( 'mY' => 'Mentor Y', 'mX' => '' ),
	)
);

/*
 * ------------------------------------------------------------------
 * The three answers, on a stand-in site
 * ------------------------------------------------------------------
 *
 * The stand-ins of bin/test-program-stats.php, as far as the class reaches them, with a transient store that keeps
 * what it is given. The public mentor list is a stand-in that answers what a check puts in $GLOBALS['directory'].
 */

$GLOBALS['opts']              = array();
$GLOBALS['posts']             = array();
$GLOBALS['pmeta']             = array();
$GLOBALS['queries']           = array();
$GLOBALS['primed']            = array();
$GLOBALS['post_statuses']     = array();
$GLOBALS['hooked']            = array();
$GLOBALS['transients']        = array();
$GLOBALS['transient_seconds'] = array();
$GLOBALS['directory']         = array();
$GLOBALS['directory_calls']   = 0;

class WP_Post {
	public $ID          = 0;
	public $post_type   = 'post';
	public $post_status = 'draft';
	public $post_author = '0';
}

function add_filter( $tag, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooked'][] = array( 'filter', $tag );
	return true;
}
function add_action( $tag, $callback = null, $priority = 10, $args = 1 ) {
	$GLOBALS['hooked'][] = array( 'action', $tag );
	return true;
}
function __( $s, $d = null ) { return $s; }
function get_option( $key, $fallback = false ) { return array_key_exists( $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $key ] : $fallback; }
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['opts'][ $key ] = $value; return true; }
function add_option( $key, $value, $deprecated = '', $autoload = null ) {
	if ( array_key_exists( $key, $GLOBALS['opts'] ) ) {
		return false;
	}
	return update_option( $key, $value );
}
function register_post_status( $status, $args = array() ) { $GLOBALS['post_statuses'][ $status ] = $args; }
function get_transient( $name ) {
	if ( ! empty( $GLOBALS['transient_read_throws'] ) ) {
		throw new RuntimeException( 'the stand-in store broke on a read' );
	}
	return isset( $GLOBALS['transients'][ $name ] ) ? $GLOBALS['transients'][ $name ] : false;
}
function set_transient( $name, $value, $seconds = 0 ) {
	if ( ! empty( $GLOBALS['transient_write_throws'] ) ) {
		throw new RuntimeException( 'the stand-in store broke on a write' );
	}
	$GLOBALS['transients'][ $name ]        = $value;
	$GLOBALS['transient_seconds'][ $name ] = $seconds;
	return true;
}
function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) { $GLOBALS['primed'][] = array( array_values( array_map( 'intval', (array) $ids ) ), $update_meta_cache ); }
function get_post( $id ) { return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null; }
function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	$rows = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();
	if ( $single ) {
		return empty( $rows ) ? '' : $rows[0];
	}
	return $rows;
}
function get_posts( $args = array() ) {
	$GLOBALS['queries'][] = $args;

	// As the database class does. One that is not ready answers nothing and empties nothing. Each query then empties
	// the last error: one that fails leaves its error and no post, and one on a connection that is lost and cannot be
	// made again leaves no post and no error.
	if ( ! $GLOBALS['wpdb']->ready ) {
		return array();
	}
	$GLOBALS['wpdb']->last_error = '';
	if ( ( $GLOBALS['query_fails'] ?? '' ) === $args['post_type'] ) {
		$GLOBALS['wpdb']->last_error = 'the stand-in database went away';
		return array();
	}
	if ( ( $GLOBALS['connection_lost'] ?? '' ) === $args['post_type'] ) {
		return array();
	}

	$out = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( $post->post_type === $args['post_type'] && in_array( $post->post_status, (array) $args['post_status'], true ) ) {
			$out[] = $post->ID;
		}
	}
	return $out;
}

/** The database, as far as the reader looks at it: the error the last query left, whether it is ready, and whether it can still be reached. */
class Test_WPDB {
	public $last_error = '';
	public $ready      = true;
	/** @var bool[] Each time the connection was checked: whether the check had leave to stop the page. */
	public $checks = array();
	public function check_connection( $allow_bail = true ) {
		$this->checks[] = $allow_bail;
		return empty( $GLOBALS['connection_lost'] );
	}
}
$GLOBALS['wpdb'] = new Test_WPDB();

/** The public mentor list: the rows a check puts in $GLOBALS['directory'], and how often it was asked. */
class WPCPM_People_Views {
	public static function directory() {
		++$GLOBALS['directory_calls'];
		if ( ! empty( $GLOBALS['directory_throws'] ) ) {
			throw new RuntimeException( 'the stand-in list broke' );
		}
		return array( 'v' => 1, 'read' => 1, 'rows' => $GLOBALS['directory'] );
	}
}

require_once __DIR__ . '/stubs/compiled-seeds.php';
foreach ( array( 'class-wpcpm-ceiling', 'class-wpcpm-settings', 'class-wpcpm-airtable', 'modules/class-wpcpm-mentors-sync', 'modules/class-wpcpm-people-keys', 'modules/class-wpcpm-enrollment-states', 'modules/class-wpcpm-enrollments', 'modules/class-wpcpm-people', 'modules/class-wpcpm-sponsors-index', 'modules/class-wpcpm-institutions-index', 'modules/class-wpcpm-institution-groups', 'modules/class-wpcpm-test-institutions' ) as $class_file ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/' . $class_file . '.php';
}
WPCPM_Enrollments::register_post_status();

// The ceiling's hours are cut by the suite's clock, so a check says when one turns.
$GLOBALS['clock'] = 1798027200;
WPCPM_Ceiling::for_tests(
	static function () {
		return $GLOBALS['clock'];
	}
);

function set_on_site( $on ) {
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array( 'people_on_site' => (bool) $on );
}

function sch( $n ) {
	return sprintf( 'recSCH%011d', $n );
}
function mnt( $n ) {
	return sprintf( 'mntSITE%010d', $n );
}

/** A post of the stand-in's tables with these fields as its meta. */
function a_post( $id, $type, array $meta_keys, array $fields, $status, $author = 0 ) {
	$post              = new WP_Post();
	$post->ID          = $id;
	$post->post_type   = $type;
	$post->post_status = $status;
	$post->post_author = (string) $author;

	$GLOBALS['posts'][ $id ] = $post;
	foreach ( $fields as $field => $value ) {
		$GLOBALS['pmeta'][ $id ][ $meta_keys[ $field ] ] = array( $value );
	}
}

/** A mentor record, its key from its number; an empty key leaves a post `get()` refuses. */
function a_mentor( $n, array $fields, $status = 'private', $author = 0 ) {
	$fields += array(
		'key'       => mnt( $n ),
		'state'     => 'active',
		'name'      => 'Stand-in Mentor ' . $n,
		'email'     => 'standin.mentor' . $n . '@example.test',
		'expertise' => array( 'Core' ),
		'since'     => (string) gmmktime( 0, 0, 0, 9, 10, 2025 ),
	);
	a_post( 500 + $n, WPCPM_Mentor_Records::POST_TYPE, WPCPM_Mentor_Records::FIELDS, $fields, $status, $author );
}

/** An enrollment, its key from its number; `$author` is the account it belongs to, 0 for none. */
function an_enrollment( $n, array $fields, $status = 'private', $author = 0 ) {
	$fields += array(
		'key'         => sprintf( 'enrSTUDENT%07d', $n ),
		'name'        => 'Stand-in Student ' . $n,
		'email'       => 'standin' . $n . '@example.test',
		'username'    => 'standin' . $n,
		'state'       => 'enrolled',
		'institution' => sch( 1 ),
		'start'       => '2026-01-05',
	);
	a_post( 100 + $n, WPCPM_Enrollments::POST_TYPE, WPCPM_Enrollments::FIELDS, $fields, $status, $author );
}

$confirmed = WPCPM_Institution_Agreement::STAGE_CONFIRMED;
$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ] = array(
	'v'    => WPCPM_Institutions_Index::VERSION,
	'read' => 1,
	'rows' => array(
		sch( 1 ) => array( 'name' => 'Stand-in University', 'stage' => $confirmed, 'country_name' => 'Spain', 'city' => 'Madrid' ),
		sch( 3 ) => array( 'name' => 'TEST - Stand-in School', 'stage' => $confirmed, 'country_name' => 'Poland', 'city' => 'Krakow' ),
	),
);
// A test school the index no longer holds, remembered by the sync.
$GLOBALS['opts'][ WPCPM_Test_Institutions::OPTION ] = array( sch( 9 ) );

a_mentor( 1, array( 'expertise' => array( 'Core', 'Docs' ) ), 'private', 41 );
a_mentor( 2, array( 'expertise' => 'Core, Docs', 'since' => '2025-11-03' ), 'private', 42 );
a_mentor( 3, array() );
a_mentor( 4, array( 'name' => '' ) );                                  // Active, not on the list.
a_mentor( 5, array( 'state' => 'inactive' ) );
a_mentor( 6, array(), WPCPM_People_Keys::STATUS_REMOVED );             // Removed: no record to count.
a_mentor( 7, array( 'key' => '' ) );                                   // A post `get()` refuses.

$GLOBALS['directory'] = array(
	mnt( 1 ) => array( 'name' => 'Stand-in Mentor 1', 'profile' => 'standinmentor1', 'country' => 'Spain', 'languages' => array( 'Spanish', 'Bangla' ), 'sponsored' => false ),
	mnt( 2 ) => array( 'name' => 'Stand-in Mentor 2', 'profile' => 'standinmentor2', 'country' => 'Spain, Portugal', 'languages' => array( 'Bengali' ), 'sponsored' => false ),
	mnt( 3 ) => array( 'name' => 'Stand-in Mentor 3', 'profile' => 'standinmentor3', 'country' => 'Kenya', 'languages' => array( 'Swahili' ), 'sponsored' => true ),
);

an_enrollment( 1, array( 'mentor' => mnt( 1 ) ) );
an_enrollment( 2, array( 'mentor' => mnt( 5 ) ) );                                           // On the inactive mentor.
an_enrollment( 3, array( 'mentor' => '' ) );
an_enrollment( 4, array( 'state' => 'graduated', 'mentor' => mnt( 2 ), 'start' => '2025-09-01' ) );
an_enrollment( 5, array( 'state' => 'spam', 'mentor' => mnt( 1 ) ) );
an_enrollment( 6, array( 'mentor' => mnt( 1 ) ), WPCPM_People_Keys::STATUS_REMOVED );
an_enrollment( 7, array( 'mentor' => mnt( 1 ), 'institution' => sch( 3 ) ) );                // A test school.
an_enrollment( 8, array( 'mentor' => mnt( 1 ), 'institution' => sch( 9 ) ) );                // A test school the index no longer holds.
an_enrollment( 9, array( 'key' => '', 'mentor' => mnt( 1 ) ) );                              // A post `get()` refuses.
an_enrollment( 10, array( 'mentor' => mnt( 6 ) ) );                                          // On the removed record.
an_enrollment( 11, array( 'mentor' => ' ' . mnt( 3 ) . ' ', 'start' => '2037-06-01' ) );    // A day that has not come.

// One person with two enrollments, as the read has to find them (design, section 14).
an_enrollment( 12, array( 'mentor' => mnt( 1 ) ), 'private', 71 );                              // One account, two addresses.
an_enrollment( 13, array( 'mentor' => mnt( 1 ) ), 'private', 71 );
an_enrollment( 14, array( 'mentor' => mnt( 2 ), 'email' => 'shared.address@example.test' ) );   // No account, one address, case aside.
an_enrollment( 15, array( 'mentor' => mnt( 2 ), 'email' => ' Shared.Address@Example.test' ) );
an_enrollment( 16, array( 'mentor' => mnt( 3 ), 'email' => 'held.by.account@example.test' ), 'private', 72 );
an_enrollment( 17, array( 'mentor' => mnt( 3 ), 'email' => 'held.by.account@example.test' ) );  // The one account that holds the address.
// And people who stay apart.
an_enrollment( 18, array( 'mentor' => mnt( 1 ), 'email' => 'two.accounts@example.test' ), 'private', 73 );
an_enrollment( 19, array( 'mentor' => mnt( 1 ), 'email' => 'two.accounts@example.test' ), 'private', 74 );
an_enrollment( 20, array( 'mentor' => mnt( 1 ), 'email' => 'two.accounts@example.test' ) );     // Two accounts hold it: nobody's but its own.
an_enrollment( 21, array( 'mentor' => mnt( 2 ), 'email' => '' ) );                              // No account and no address, twice.
an_enrollment( 22, array( 'mentor' => mnt( 2 ), 'email' => '' ) );
an_enrollment( 23, array( 'state' => 'spam', 'email' => 'lent@example.test' ), 'private', 75 );
an_enrollment( 24, array( 'mentor' => mnt( 2 ), 'email' => 'lent@example.test' ) );             // A spam enrollment's account lends no address.
an_enrollment( 25, array( 'institution' => sch( 3 ), 'email' => 'lent.too@example.test' ), 'private', 76 );
an_enrollment( 26, array( 'mentor' => mnt( 2 ), 'email' => 'lent.too@example.test' ) );         // Nor does a test school's.

// Whose the enrollments of one person are, said by hand: `wanted()` counts with these, and the read has to find them.
$GLOBALS['whose'] = array( 12 => 1, 13 => 1, 14 => 2, 15 => 2, 16 => 3, 17 => 3 );

/** What `build()` gives for the stand-in site's records, read one by one. */
function wanted() {
	$mentors     = array();
	$enrollments = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( WPCPM_Mentor_Records::POST_TYPE === $post->post_type ) {
			$mentors[] = WPCPM_Mentor_Records::get( $post->ID );
			continue;
		}
		$record = WPCPM_Enrollments::get( $post->ID );
		if ( is_array( $record ) && isset( $GLOBALS['whose'][ $post->ID - 100 ] ) ) {
			$record['person'] = $GLOBALS['whose'][ $post->ID - 100 ];
		}
		$enrollments[] = $record;
	}
	return WPCPM_Mentor_Impact::build(
		array_values( array_filter( $mentors ) ),
		array_values( array_filter( $enrollments ) ),
		array(
			'now'          => time(),
			'test_schools' => array( sch( 3 ) => true, sch( 9 ) => true ),
			'aliases'      => array( 'bangla' => 'bengali' ),
			'public'       => $GLOBALS['directory'],
		)
	);
}
$want = wanted();
ck(
	'the stand-in record, counted: three public mentors of four active, one inactive; the students of a removed record are of no record; a person of two enrollments once',
	array( $want['mentors'], $want['mentoring'], $want['totals']['active'], $want['totals']['inactive'], $want['totals']['no_active_mentor'], $want['totals']['naming_inactive'], $want['totals']['naming_no_record'], $want['totals']['not_started'], count( $want['rows'] ), array_column( $want['areas'], 'mentors', 'name' ) ),
	array( array( 'active' => 3, 'countries' => 3, 'languages' => 3 ), array( 'mentored' => 14, 'now' => 11, 'graduates' => 1 ), 4, 1, 3, 1, 1, 1, 5, array( 'Core' => 3, 'Docs' => 2 ) )
);

// What the read hands the count of each enrollment, and whose it says each is. The read is private: the answers below
// show its figures, and this shows what it keeps of a person.
$the_read = new ReflectionMethod( 'WPCPM_Mentor_Impact', 'read' );
if ( PHP_VERSION_ID < 80100 ) {
	$the_read->setAccessible( true );
}
$handed = $the_read->invoke( null )[1];

// The read hands over which institution a school is part of, for the schools that are part of one and no other.
$index_at = $GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ];
$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows'][ sch( 21 ) ] = array( 'name' => 'Example City College, Arts', 'stage' => $confirmed, 'country_name' => 'Spain', 'city' => 'Madrid', 'part_of' => 'name:Example City College' );
$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows'][ sch( 22 ) ] = array( 'name' => 'Stand-in University, Law', 'stage' => $confirmed, 'country_name' => 'Spain', 'city' => 'Madrid', 'part_of' => sch( 1 ) );
WPCPM_Institution_Groups::forget();
ck( 'the read hands on which institution a school is part of, by the institution\'s key', $the_read->invoke( null )[2]['institutions'] ?? null, array( sch( 21 ) => 'name:example city college', sch( 22 ) => sch( 1 ) ) );
$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ] = $index_at;
WPCPM_Institution_Groups::forget();
ck( 'and nothing while no school is part of another', $the_read->invoke( null )[2]['institutions'] ?? null, array() );
$held   = array();
foreach ( $handed as $row ) {
	$held += array_fill_keys( array_keys( $row ), true );
}
ksort( $held );
ck( 'the read hands on a state, a school, a mentor, a start and a number for the person: no address and no account', array_keys( $held ), array( 'institution', 'mentor', 'person', 'start', 'state' ) );

// The live enrollments that can be read, in the order of their posts: 6 is removed and 9 is refused.
$whose = array_combine(
	array_merge( array( 1, 2, 3, 4, 5, 7, 8, 10, 11 ), range( 12, 26 ) ),
	array_map(
		static function ( $row ) {
			return $row['person'] ?? null;
		},
		$handed
	)
);
ck(
	'one person: one account whatever the address; one address, case and spaces aside, with no account; an address and the one account that holds it',
	array( is_int( $whose[12] ), $whose[12] === $whose[13], is_int( $whose[14] ), $whose[14] === $whose[15], is_int( $whose[16] ), $whose[16] === $whose[17] ),
	array_fill( 0, 6, true )
);
ck(
	'apart: an address two accounts hold, from both; an address a spam enrollment\'s account holds, or a test school\'s; and every other student',
	array( count( array_unique( array( $whose[18], $whose[19], $whose[20] ) ) ), $whose[23] !== $whose[24], $whose[25] !== $whose[26], count( array_unique( array_filter( $whose, 'is_int' ) ) ) ),
	array( 3, true, true, 19 )
);
ck( 'no account and no address: no number, so each is a person of its own', array( array_key_exists( 21, $whose ) ? $whose[21] : 0, array_key_exists( 22, $whose ) ? $whose[22] : 0 ), array( null, null ) );
$GLOBALS['queries']         = array();
$GLOBALS['primed']          = array();
$GLOBALS['directory_calls'] = 0;

$public_parts = array( 'mentors' => 1, 'mentoring' => 1, 'growth' => 1, 'teams' => 1 );
$kept_keys    = array( 'source', 'built', 'mentors', 'mentoring', 'growth', 'teams', 'totals' );

// While the site runs on Airtable's copies.
set_on_site( false );
ck( 'off: each answer is the source and nothing else', array( WPCPM_Mentor_Impact::answer( null ), WPCPM_Mentor_Impact::totals(), WPCPM_Mentor_Impact::report() ), array_fill( 0, 3, array( 'source' => 'copies' ) ) );
ck( 'off: nothing is read and nothing is kept', array( $GLOBALS['queries'], $GLOBALS['directory_calls'], isset( $GLOBALS['transients'][ WPCPM_Mentor_Impact::TRANSIENT ] ) ), array( array(), 0, false ) );

// Once the record is in charge.
set_on_site( true );
WPCPM_Mentor_Impact::forget();
$answer = WPCPM_Mentor_Impact::answer( 'whatever was passed in' );
ck( 'on: the public answer, key by key', array_keys( $answer ), array( 'source', 'built', 'mentors', 'mentoring', 'growth', 'teams' ) );
ck( 'on: it says the record, and when', array( $answer['source'], is_int( $answer['built'] ) && abs( time() - $answer['built'] ) < 5 ), array( 'record', true ) );
ck( 'on: the figures build() gives for the same records', array_diff_key( $answer, array( 'source' => 1, 'built' => 1 ) ), array_intersect_key( $want, $public_parts ) );
ck(
	'on: one query for the mentor records and one for the enrollments, each primed once with its meta, the list asked once',
	array( array_column( $GLOBALS['queries'], 'post_type' ), array_column( $GLOBALS['queries'], 'fields' ), array_column( $GLOBALS['queries'], 'suppress_filters' ), array_column( $GLOBALS['primed'], 1 ), $GLOBALS['directory_calls'] ),
	array( array( WPCPM_Mentor_Records::POST_TYPE, WPCPM_Enrollments::POST_TYPE ), array( 'ids', 'ids' ), array( true, true ), array( true, true ), 1 )
);
// A query WordPress keeps would answer a failed query's empty list again, and its error would be another query's.
ck( 'on: neither query is read from WordPress\'s kept queries, nor kept there', array_column( $GLOBALS['queries'], 'cache_results' ), array( false, false ) );
ck( 'on: with records found, the connection is not asked after', $GLOBALS['wpdb']->checks, array() );
ck( 'on: the live records only are asked for', array_column( $GLOBALS['queries'], 'post_status' ), array( WPCPM_Mentor_Records::READ_STATUSES, WPCPM_Enrollments::READ_STATUSES ) );
ck( 'on: kept for one hour, counts only: no row and no list of every area', array( $GLOBALS['transient_seconds'][ WPCPM_Mentor_Impact::TRANSIENT ] ?? null, array_keys( $GLOBALS['transients'][ WPCPM_Mentor_Impact::TRANSIENT ] ?? array() ) ), array( HOUR_IN_SECONDS, $kept_keys ) );
ck( 'on: no name, address, key or record ID of the stand-in site is answered or kept', preg_match( '/Stand-in|standin|@|mntSITE|enrSTUDENT|recSCH|spain|bengali/i', (string) wp_json_encode( array( $answer, $GLOBALS['transients'] ) ) ), 0 );
ck( 'on: asked again in the request, nothing is read again', array( WPCPM_Mentor_Impact::answer( null ) === $answer, count( $GLOBALS['queries'] ), $GLOBALS['directory_calls'] ), array( true, 2, 1 ) );

WPCPM_Mentor_Impact::forget();
ck(
	'on: in another request the totals come from what is kept, with the three student figures',
	array( WPCPM_Mentor_Impact::totals(), WPCPM_Mentor_Impact::answer( null ) === $answer, count( $GLOBALS['queries'] ) ),
	array( array( 'source' => 'record', 'built' => $answer['built'], 'mentoring' => $want['mentoring'], 'totals' => $want['totals'] ), true, 2 )
);

WPCPM_Mentor_Impact::forget();
$kept_before = $GLOBALS['transients'];
$report      = WPCPM_Mentor_Impact::report();
ck(
	'on: the report counts afresh and keeps nothing',
	array( array_keys( $report ), $report['source'], $report['mentoring'], $report['totals'], $report['rows'], $report['areas'], count( $GLOBALS['queries'] ), $GLOBALS['transients'] === $kept_before ),
	array( array( 'source', 'built', 'mentoring', 'totals', 'rows', 'areas' ), 'record', $want['mentoring'], $want['totals'], $want['rows'], $want['areas'], 4, true )
);
ck( 'on: a row is the record\'s: its post, its account, its key', array( $report['rows'][0]['post_id'], $report['rows'][0]['user_id'], $report['rows'][0]['key'] ), array( 501, 41, mnt( 1 ) ) );

$GLOBALS['hooked'] = array();
WPCPM_Mentor_Impact::init();
ck( 'init() adds exactly one filter, on wpcpm_mentor_impact, and no action', $GLOBALS['hooked'], array( array( 'filter', 'wpcpm_mentor_impact' ) ) );
ck( 'the names other code asks by', array( WPCPM_Mentor_Impact::FILTER, WPCPM_Mentor_Impact::TRANSIENT, WPCPM_Mentor_Impact::TTL ), array( 'wpcpm_mentor_impact', 'wpcpm_mentor_impact', HOUR_IN_SECONDS ) );

set_on_site( false );
WPCPM_Mentor_Impact::forget();
ck( 'off again: kept figures are not answered', array( WPCPM_Mentor_Impact::answer( null ), WPCPM_Mentor_Impact::totals() ), array( array( 'source' => 'copies' ), array( 'source' => 'copies' ) ) );
set_on_site( true );

// Review focus 5: a kept answer of another shape is counted again.
$kept = $GLOBALS['transients'][ WPCPM_Mentor_Impact::TRANSIENT ];
foreach (
	array(
		'no totals'                => array_diff_key( $kept, array( 'totals' => 1 ) ),
		'totals that are no array' => array( 'totals' => 7 ) + $kept,
		'a built that is no time'  => array( 'built' => 'today' ) + $kept,
		'another source'           => array( 'source' => 'copies' ) + $kept,
		'another thing'            => 'kept',
		// From the final review: every part there and an array, and a part without its figures.
		'totals with no figure'    => array( 'totals' => array() ) + $kept,
		'totals less one figure'   => array( 'totals' => array_diff_key( $kept['totals'], array( 'with_a_graduate' => 1 ) ) ) + $kept,
		'mentors less one figure'  => array( 'mentors' => array_diff_key( $kept['mentors'], array( 'languages' => 1 ) ) ) + $kept,
		'mentoring of other keys'  => array( 'mentoring' => array( 'students' => 3 ) ) + $kept,
		'growth less its months'   => array( 'growth' => array_diff_key( $kept['growth'], array( 'months' => 1 ) ) ) + $kept,
	) as $label => $odd_kept
) {
	$GLOBALS['transients'][ WPCPM_Mentor_Impact::TRANSIENT ] = $odd_kept;
	$GLOBALS['queries']                                      = array();
	WPCPM_Mentor_Impact::forget();
	ck( 'kept with ' . $label . ': counted again, whole, and kept whole', array( WPCPM_Mentor_Impact::totals()['totals'] ?? null, count( $GLOBALS['queries'] ), array_keys( (array) $GLOBALS['transients'][ WPCPM_Mentor_Impact::TRANSIENT ] ) ), array( $want['totals'], 2, $kept_keys ) );
}

// The languages counted as one, through the filter.
$filters['wpcpm_mentor_impact_language_aliases'] = static function () { return array( ' Farsi ' => 'Persian', 'odd' => array( 'list' ), '' => 'x', 'blank' => ' ' ); };
ck( 'the spellings are given as they can be used: in lower case, whatever a filter gave, and what is no text left out', WPCPM_Mentor_Impact::language_aliases(), array( 'farsi' => 'persian' ) );
$filters['wpcpm_mentor_impact_language_aliases'] = static function () { return 'nothing'; };
ck( 'and a filter that gives no list gives none', WPCPM_Mentor_Impact::language_aliases(), array() );
$filters['wpcpm_mentor_impact_language_aliases'] = static function ( $aliases ) {
	return array( 'made-up' => 'language' ) === $aliases ? $aliases : array();
};
$GLOBALS['transients']                           = array();
WPCPM_Mentor_Impact::forget();
ck( 'the language aliases go through a filter: without Bangla as Bengali they are two languages', WPCPM_Mentor_Impact::answer( null )['mentors']['languages'], 4 );
unset( $filters['wpcpm_mentor_impact_language_aliases'] );

/*
 * ------------------------------------------------------------------
 * A read that fails
 * ------------------------------------------------------------------
 */

$log     = tempnam( sys_get_temp_dir(), 'wpcpm-mentor-impact-log' );
$old_log = ini_set( 'error_log', $log );

/** The lines written to the log since it was last emptied, without the time PHP puts before each. */
function logged( $log ) {
	$lines = (array) file( $log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
	file_put_contents( $log, '' );
	return array_map(
		static function ( $line ) {
			return preg_replace( '/^\[[^\]]*\] /', '', $line );
		},
		$lines
	);
}

/** Another request, an hour after the last unless it is said to be in the same one: the three answers, and whether anything was kept. */
function fresh_answers( $same_hour = false ) {
	$GLOBALS['clock']     += $same_hour ? 0 : HOUR_IN_SECONDS;
	$GLOBALS['transients'] = array();
	$GLOBALS['queries']    = array();
	WPCPM_Mentor_Impact::forget();
	try {
		return array( WPCPM_Mentor_Impact::answer( null ), WPCPM_Mentor_Impact::totals(), WPCPM_Mentor_Impact::report(), isset( $GLOBALS['transients'][ WPCPM_Mentor_Impact::TRANSIENT ] ) );
	} catch ( Throwable $thrown ) {
		return 'thrown: ' . $thrown->getMessage();
	}
}

$unavailable = array( array( 'source' => 'unavailable' ), array( 'source' => 'unavailable' ), array( 'source' => 'unavailable' ), false );
$line_form   = '/^WPCredits Program Manager: the mentor impact figures could not be counted \(RuntimeException, (test-mentor-impact\.php|class-wpcpm-mentor-impact\.php):\d+\)\.$/';
$all_meta    = $GLOBALS['pmeta'];
$no_meta     = static function ( $type ) use ( $all_meta ) {
	$meta = $all_meta;
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( $type === $post->post_type ) {
			unset( $meta[ $post->ID ] );
		}
	}
	return $meta;
};

$faults = array(
	'mentor records found and none read' => array(
		static function () use ( $no_meta ) {
			$GLOBALS['pmeta'] = $no_meta( WPCPM_Mentor_Records::POST_TYPE );
		},
		static function () use ( $all_meta ) {
			$GLOBALS['pmeta'] = $all_meta;
		},
	),
	'enrollments found and none read'    => array(
		static function () use ( $no_meta ) {
			$GLOBALS['pmeta'] = $no_meta( WPCPM_Enrollments::POST_TYPE );
		},
		static function () use ( $all_meta ) {
			$GLOBALS['pmeta'] = $all_meta;
		},
	),
	'a query for the mentor records that fails' => array(
		static function () {
			$GLOBALS['query_fails'] = WPCPM_Mentor_Records::POST_TYPE;
		},
		static function () {
			unset( $GLOBALS['query_fails'] );
		},
	),
	'a query for the enrollments that fails' => array(
		static function () {
			$GLOBALS['query_fails'] = WPCPM_Enrollments::POST_TYPE;
		},
		static function () {
			unset( $GLOBALS['query_fails'] );
		},
	),
	'a query for the mentor records on a lost connection' => array(
		static function () {
			$GLOBALS['connection_lost'] = WPCPM_Mentor_Records::POST_TYPE;
		},
		static function () {
			unset( $GLOBALS['connection_lost'] );
		},
	),
	'a query for the enrollments on a lost connection' => array(
		static function () {
			$GLOBALS['connection_lost'] = WPCPM_Enrollments::POST_TYPE;
		},
		static function () {
			unset( $GLOBALS['connection_lost'] );
		},
	),
	'a database that is not ready'       => array(
		static function () {
			$GLOBALS['wpdb']->ready = false;
		},
		static function () {
			$GLOBALS['wpdb']->ready = true;
		},
	),
	'a store that breaks on a read'      => array(
		static function () {
			$GLOBALS['transient_read_throws'] = true;
		},
		static function () {
			unset( $GLOBALS['transient_read_throws'] );
		},
	),
	'a store that breaks on a write'     => array(
		static function () {
			$GLOBALS['transient_write_throws'] = true;
		},
		static function () {
			unset( $GLOBALS['transient_write_throws'] );
		},
	),
	'a mentor list that breaks'          => array(
		static function () {
			$GLOBALS['directory_throws'] = true;
		},
		static function () {
			unset( $GLOBALS['directory_throws'] );
		},
	),
	'a throwing filter on the aliases'   => array(
		static function () use ( &$filters ) {
			$filters['wpcpm_mentor_impact_language_aliases'] = static function () {
				throw new RuntimeException( "made-up.mentor@example.test\nsecond line of the message" );
			};
		},
		static function () use ( &$filters ) {
			unset( $filters['wpcpm_mentor_impact_language_aliases'] );
		},
	),
);

logged( $log );
foreach ( $faults as $label => $fault ) {
	$fault[0]();
	$got_fault = fresh_answers();
	$lines     = logged( $log );
	$fault[1]();

	// The report keeps nothing and reads no store, so a store that breaks does not stop it.
	$wanted_fault = $unavailable;
	if ( 0 === strpos( $label, 'a store' ) ) {
		$wanted_fault[2] = is_array( $got_fault ) ? $got_fault[2] : null;
		ck( $label . ': the report, which reads no store, still counts', array( $got_fault[2]['source'] ?? null, $got_fault[2]['totals'] ?? null ), array( 'record', $want['totals'] ) );
	}
	ck( $label . ': the answers say unavailable, nothing is thrown, nothing is kept', $got_fault, $wanted_fault );
	ck( $label . ': a line in the error log with the class, the file\'s base name and the line', array( count( $lines ) >= 1, 1 === preg_match( $line_form, $lines[0] ?? '' ) ), array( true, true ) );
	ck( $label . ': one line an hour, and nothing of the message', array( count( $lines ), preg_match( '/stand-in|made-up|example\.test|second line|found|went away/', implode( "\n", $lines ) ) ), array( 1, 0 ) );
}

// The connection is asked after only when no post came back, and never with leave to stop the page. The report
// reads afresh, so it asks again.
ck( 'a lost connection is found by asking, each time without leave to stop the page', array( count( $GLOBALS['wpdb']->checks ) >= 2, array_values( array_unique( $GLOBALS['wpdb']->checks ) ) ), array( true, array( false ) ) );

// Within the request a failure is remembered: the page asks once a section.
$GLOBALS['directory_throws'] = true;
fresh_answers();
$asked_once = count( $GLOBALS['queries'] );
ck( 'a failure is remembered for the request: asked again, the answer and the totals read nothing more', array( WPCPM_Mentor_Impact::answer( null ), WPCPM_Mentor_Impact::totals(), count( $GLOBALS['queries'] ) ), array( array( 'source' => 'unavailable' ), array( 'source' => 'unavailable' ), $asked_once ) );
logged( $log );
fresh_answers( true );
ck( 'a second failure in the same hour leaves no second line', logged( $log ), array() );
unset( $GLOBALS['directory_throws'] );

// An error an earlier query left says nothing of a query that found its records.
$GLOBALS['wpdb']->last_error = 'an older error of another query';
$after_old = fresh_answers();
ck( 'an error left by another query, and both queries answered: the record, kept', array( $after_old[0]['source'] ?? null, $after_old[3] ?? null ), array( 'record', true ) );
logged( $log );

$after = fresh_answers();
ck( 'the fault gone, the next request reads again and keeps the figures', array( $after[0]['source'] ?? null, $after[1]['totals'] ?? null, $after[3] ?? null, logged( $log ) ), array( 'record', $want['totals'], true, array() ) );

ini_set( 'error_log', (string) $old_log );
unlink( $log );

/*
 * ------------------------------------------------------------------
 * A record with nobody in it
 * ------------------------------------------------------------------
 */

$GLOBALS['posts']      = array();
$GLOBALS['pmeta']      = array();
$GLOBALS['directory']  = array();
$GLOBALS['transients'] = array();
$GLOBALS['primed']     = array();
$GLOBALS['wpdb']->checks = array();
WPCPM_Mentor_Impact::forget();
$nobody        = WPCPM_Mentor_Impact::answer( null );
$nobody_checks = $GLOBALS['wpdb']->checks;
ck(
	'no mentor and no enrollment, and no error from the database: the record, with zeros, and nothing primed',
	array( $nobody['source'], $nobody['mentors'], $nobody['mentoring'], $nobody['growth']['months'], $nobody['teams'], WPCPM_Mentor_Impact::totals()['totals']['median'], WPCPM_Mentor_Impact::report()['rows'], $GLOBALS['primed'] ),
	array( 'record', array( 'active' => 0, 'countries' => 0, 'languages' => 0 ), array( 'mentored' => 0, 'now' => 0, 'graduates' => 0 ), array(), array(), null, array(), array() )
);

ck( 'no record of either kind: the connection is asked after for each, and it answers', $nobody_checks, array( false, false ) );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
