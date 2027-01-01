<?php
/**
 * Does the cohort timeline count the right students in the right months, and say the truth about
 * the mentors' places?
 *
 * Pins the rules of `WPCPM_Cohort_Timeline` (design of 10 November 2026): who is on the timeline and
 * as what, the window a row with no end date is given, the per-month load, starts, finishes and
 * students without a mentor, the state of each month against the places, the half-year bands and
 * the six-month summary the card reads.
 *
 * Run from the plugin root:  php bin/test-cohort-timeline.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['today'] = '2026-11-10';

function __( $s, $d = null ) { return $s; }
// `clock_shift` moves the real clock this stand-in reads when no moment is given, so a check can prove a drawing holds
// nothing from it (Task 18c).
function wp_date( $f, $t = null ) { return 'Y-m-d' === $f ? $GLOBALS['today'] : gmdate( $f, null === $t ? time() + (int) ( $GLOBALS['clock_shift'] ?? 0 ) : $t ); }

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

require_once __DIR__ . '/stubs/compiled-seeds.php';
require_once __DIR__ . '/stubs/settings-link.php';
require_once __DIR__ . '/stubs/parts-inventory.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cohort.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-cohort-timeline.php';

WPCPM_Tracks::init();
wpcpm_seed_compiled_options( $GLOBALS['opts'] );

$fail = 0;
function ck( $label, $actual, $expected ) {
	global $fail;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? "ok   " : "FAIL " ) . $label . "\n";
	if ( ! $ok ) {
		echo "       expected: " . var_export( $expected, true ) . "\n";
		echo "       actual:   " . var_export( $actual, true ) . "\n";
	}
}

$active = array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Designer Track', 'Paused' );
$today  = $GLOBALS['today'];

/**
 * A roster row with the fields the timeline reads.
 */
function trow( $status, $start, $end = '', $mentor = true ) {
	return array(
		'record_id'  => 'rec' . substr( md5( $status . $start . $end . mt_rand() ), 0, 14 ),
		'status'     => $status,
		'start'      => $start,
		'end'        => $end,
		'has_mentor' => $mentor,
		'reports'    => array(),
	);
}

// ---------------------------------------------------------------------------------------------
// Dates.
// ---------------------------------------------------------------------------------------------

ck( 'add_months clamps the day: 31 January plus one month is the last of February', WPCPM_Cohort_Timeline::add_months( '2027-01-31', 1 ), '2027-02-28' );
ck( 'add_months crosses a year', WPCPM_Cohort_Timeline::add_months( '2026-11-15', 3 ), '2027-02-15' );
ck( 'add_months on a leap year', WPCPM_Cohort_Timeline::add_months( '2027-12-31', 2 ), '2028-02-29' );
ck( 'last_day of February 2027', WPCPM_Cohort_Timeline::last_day( '2027-02-10' ), '2027-02-28' );
ck( 'day refuses an impossible date', WPCPM_Cohort_Timeline::day( '2027-02-31' ), '' );
ck( 'day refuses a datetime', WPCPM_Cohort_Timeline::day( '2027-02-01T00:00:00' ), '' );
ck( 'day trims a stray space', WPCPM_Cohort_Timeline::day( ' 2027-02-01 ' ), '2027-02-01' );

// ---------------------------------------------------------------------------------------------
// Classification.
// ---------------------------------------------------------------------------------------------

$kind = static function ( $row ) use ( $active, $today ) {
	$s = WPCPM_Cohort_Timeline::classify_row( $row, $active, $today, 'School' );
	return null === $s ? null : $s['kind'];
};

ck( 'a tracked status started before today is continuing', $kind( trow( 'In Sensei', '2026-09-01', '2027-01-31' ) ), 'continuing' );
ck( 'a tracked status starting after today is starting', $kind( trow( 'Developer Track', '2027-02-01', '2027-06-30' ) ), 'starting' );
ck( 'a start of today is continuing, not starting', $kind( trow( 'In Sensei', $today, '2027-03-01' ) ), 'continuing' );
ck( 'Paused is still a mentor\'s student', $kind( trow( 'Paused', '2026-09-01', '2027-01-31' ) ), 'continuing' );
ck( 'no status is a registration in review', $kind( trow( '', '2027-02-01', '2027-06-30', false ) ), 'review' );
ck( 'no status on a row that says the student is enrolled is no registration: continuing, or starting by its date',
	array( $kind( trow( '', '2026-09-01', '2027-01-31' ) + array( 'enrolled' => true ) ), $kind( trow( '', '2027-02-01', '2027-06-30' ) + array( 'enrolled' => true ) ) ), array( 'continuing', 'starting' ) );
ck( 'Interested is a lead and left out', $kind( trow( 'Interested', '2027-02-01', '2027-06-30' ) ), null );
ck( 'SPAM is left out', $kind( trow( 'SPAM', '2027-02-01', '2027-06-30' ) ), null );
ck( 'Duplicated is left out', $kind( trow( 'Duplicated', '2027-02-01', '2027-06-30' ) ), null );
ck( 'a past status is left out', $kind( trow( 'Graduate', '2026-02-01', '2026-06-30' ) ), null );
ck( 'a student waiting for graduation is of a kind of their own, whatever their dates and whatever statuses are followed', array(
	$kind( trow( 'Pending graduation', '2026-02-01', '2026-06-30' ) ),
	$kind( trow( 'Pending graduation', '2027-02-01', '2027-06-30' ) ),
	$kind( trow( 'Pending graduation', '' ) ),
	WPCPM_Cohort_Timeline::classify_row( trow( 'Pending graduation', '2026-02-01', '2027-06-30' ), array_merge( $active, array( 'Pending graduation' ) ), $today )['kind'],
	in_array( 'graduating', WPCPM_Cohort_Timeline::KINDS, true ),
), array( 'graduating', 'graduating', 'graduating', 'graduating', false ) );
ck( 'Not moving forward is left out', $kind( trow( 'Not moving forward', '2027-02-01', '2027-06-30' ) ), null );
ck( 'no usable start date is left out', $kind( trow( 'In Sensei', '', '2027-06-30' ) ), null );
ck( 'a review row whose window is over is left out', $kind( trow( '', '2025-02-01', '2025-06-30', false ) ), null );

$no_end = WPCPM_Cohort_Timeline::classify_row( trow( 'In Sensei', '2027-01-15' ), $active, $today );
ck( 'no end date: four months after the start, marked estimated', array( $no_end['end'], $no_end['estimated'] ), array( '2027-05-15', true ) );

$backwards = WPCPM_Cohort_Timeline::classify_row( trow( 'In Sensei', '2027-01-15', '2027-01-01' ), $active, $today );
ck( 'an end before the start is estimated the same way', array( $backwards['end'], $backwards['estimated'] ), array( '2027-05-15', true ) );

$overdue = WPCPM_Cohort_Timeline::classify_row( trow( 'In Sensei', '2026-03-01', '2026-08-31' ), $active, $today );
ck( 'a student in progress past their end is held to today and marked overdue', array( $overdue['kind'], $overdue['end'], $overdue['overdue'] ), array( 'continuing', $today, true ) );

$waiting = WPCPM_Cohort_Timeline::classify_row( trow( 'Developer Track', '2027-02-01', '2027-06-30', false ), $active, $today );
ck( 'a confirmed student with neither a mentor nor a report has no mentor', $waiting['mentor'], false );
ck( 'and carries the track key of the status', $waiting['track'], 'dev' );

$reg = WPCPM_Cohort_Timeline::classify_registration( array( 'start' => '2027-03-01', 'end' => '2027-07-31' ), $today, 'Uni' );
ck( 'a site registration is in review, with no mentor and no track', array( $reg['kind'], $reg['mentor'], $reg['track'], $reg['institution'] ), array( 'review', false, '', 'Uni' ) );
ck( 'a site registration with no start date is left out', WPCPM_Cohort_Timeline::classify_registration( array( 'end' => '2027-07-31' ), $today ), null );

// ---------------------------------------------------------------------------------------------
// The months.
// ---------------------------------------------------------------------------------------------

$students = array_values(
	array_filter(
		array(
			// Three in progress: two end in January, one in March.
			WPCPM_Cohort_Timeline::classify_row( trow( 'In Sensei', '2026-09-01', '2027-01-31' ), $active, $today, 'North' ),
			WPCPM_Cohort_Timeline::classify_row( trow( 'In Sensei', '2026-09-15', '2027-01-20' ), $active, $today, 'North' ),
			WPCPM_Cohort_Timeline::classify_row( trow( 'Designer Track', '2026-10-01', '2027-03-31', false ), $active, $today, 'South' ),
			// Four confirmed for February.
			WPCPM_Cohort_Timeline::classify_row( trow( 'Developer Track', '2027-02-01', '2027-06-30', false ), $active, $today, 'North' ),
			WPCPM_Cohort_Timeline::classify_row( trow( 'Developer Track', '2027-02-08', '2027-06-30', false ), $active, $today, 'North' ),
			WPCPM_Cohort_Timeline::classify_row( trow( 'In Sensei', '2027-02-15', '2027-06-30' ), $active, $today, 'South' ),
			WPCPM_Cohort_Timeline::classify_row( trow( 'In Sensei', '2027-02-20', '2027-06-30', false ), $active, $today, 'North' ),
			// Two in review for February, one for March.
			WPCPM_Cohort_Timeline::classify_registration( array( 'start' => '2027-02-01', 'end' => '2027-06-30' ), $today, 'East' ),
			WPCPM_Cohort_Timeline::classify_row( trow( '', '2027-02-01', '2027-05-31', false ), $active, $today, 'East' ),
			WPCPM_Cohort_Timeline::classify_registration( array( 'start' => '2027-03-01' ), $today, 'East' ),
			// Left out.
			WPCPM_Cohort_Timeline::classify_row( trow( 'Interested', '2027-02-01', '2027-06-30' ), $active, $today ),
		)
	)
);

ck( 'ten students reach compute()', count( $students ), 10 );

$out = WPCPM_Cohort_Timeline::compute( $students, 2, 3, $today );
$m   = array();
foreach ( $out['months'] as $month ) {
	$m[ $month['key'] ] = $month;
}

ck( 'twelve months, the current one first', array( count( $out['months'] ), $out['months'][0]['key'], $out['months'][11]['key'] ), array( 12, '2026-11', '2027-10' ) );
ck( 'with no list of mentors the places are their number times the ratio, the same every month', array( $out['places'], $m['2027-06']['places'] ), array( 6, 6 ) );
ck( 'November: the three in progress', array( $m['2026-11']['load'], $m['2026-11']['total'] ), array( array( 'continuing' => 3, 'starting' => 0, 'review' => 0 ), 3 ) );
ck( 'November fits', $m['2026-11']['state'], 'ok' );
ck( 'January: two finish', $m['2027-01']['ending'], 2 );
ck( 'February: one still in progress, four confirmed new, two in review', $m['2027-02']['load'], array( 'continuing' => 1, 'starting' => 4, 'review' => 2 ) );
ck( 'March: the March registration joins them', $m['2027-03']['load'], array( 'continuing' => 1, 'starting' => 4, 'review' => 3 ) );
ck( 'February starts: four confirmed, two in review (the March registration starts in March)', $m['2027-02']['starts'], array( 'confirmed' => 4, 'review' => 2 ) );
ck( 'February: five confirmed fit six places, seven do not: tight', array( $m['2027-02']['confirmed'], $m['2027-02']['total'], $m['2027-02']['state'] ), array( 5, 7, 'tight' ) );
ck( 'February balances', array( $m['2027-02']['balance_confirmed'], $m['2027-02']['balance_total'] ), array( 1, -1 ) );
ck( 'February: without a mentor are the four confirmed with none plus the two in review', $m['2027-02']['unassigned'], 6 );
ck( 'February needs three mentors at three each for seven students', $m['2027-02']['needed'], 3 );
ck( 'February\'s intake by institution, largest first', $m['2027-02']['institutions'], array( 'North' => 3, 'East' => 2, 'South' => 1 ) );
ck( 'February\'s intake by track, the registrations under no track', $m['2027-02']['tracks'], array( 'dev' => 2, '150h' => 2, '' => 2 ) );
ck( 'March: the estimated registration counts, the designer finishes', array( $m['2027-03']['starts']['review'], $m['2027-03']['ending'] ), array( 1, 1 ) );
ck( 'the March registration with no end is held to the start of July', array( $m['2027-06']['load']['review'], $m['2027-07']['load']['review'] ), array( 2, 1 ) );
ck( 'August is empty', $m['2027-08']['total'], 0 );

ck( 'the bands follow the half-years: two months of H2 2026, six of H1 2027, four of H2 2027', $out['bands'], array( array( 'key' => '2026-H2', 'span' => 2 ), array( 'key' => '2027-H1', 'span' => 6 ), array( 'key' => '2027-H2', 'span' => 4 ) ) );

$s = $out['summary'];
ck( 'summary: six months ahead', $s['horizon'], 6 );
ck( 'summary: four confirmed starts and three in review in the next six months', array( $s['starting_confirmed'], $s['starting_review'] ), array( 4, 3 ) );
ck( 'summary: the peak is March with eight', array( $s['peak_month'], $s['peak_load'] ), array( '2027-03', 8 ) );
ck( 'summary: tight from February, never short', array( $s['state'], $s['first_tight'], $s['first_short'] ), array( 'tight', '2027-02', '' ) );
ck( 'summary: one more mentor covers the peak of eight, two over the six places', array( $s['recruit'], $s['recruit_confirmed'] ), array( 1, 0 ) );
ck( 'summary: one estimated end date counted', $s['estimated'], 1 );

// With a single mentor, the confirmed load is short.
$short = WPCPM_Cohort_Timeline::compute( $students, 1, 3, $today );
ck( 'one mentor: February is short', $short['months'][3]['state'], 'short' );
ck( 'one mentor: the summary says short and the month', array( $short['summary']['state'], $short['summary']['first_short'] ), array( 'short', '2027-02' ) );
ck( 'one mentor: two more for the confirmed load, two for the whole', array( $short['summary']['recruit_confirmed'], $short['summary']['recruit'] ), array( 1, 2 ) );

// No mentors and no students: everything is zero and nothing divides by zero.
$empty = WPCPM_Cohort_Timeline::compute( array(), 0, 3, $today );
ck( 'empty: no places, no load, every month fits', array( $empty['places'], $empty['summary']['peak_load'], $empty['summary']['state'] ), array( 0, 0, 'ok' ) );

// The ratio is held to its bounds.
ck( 'a ratio of 0 is read as 1', WPCPM_Cohort_Timeline::compute( array(), 2, 0, $today )['places'], 2 );
ck( 'a ratio of 99 is read as 20', WPCPM_Cohort_Timeline::compute( array(), 1, 99, $today )['ratio'], 20 );

// A malformed student is ignored.
ck( 'a malformed student is ignored', WPCPM_Cohort_Timeline::compute( array( array( 'kind' => 'nope' ), 'x' ), 1, 3, $today )['months'][0]['total'], 0 );

// With no list of mentors the months, the peak and the places are what 1.123.182 answered, recorded from it: `away` came
// after it, and is 0.
$pin = static function ( array $of ) {
	$months = array_map( static function ( $month ) { unset( $month['away'] ); return $month; }, $of['months'] );
	return array( md5( json_encode( array( $months, $of['bands'], $of['summary']['peak_month'], $of['summary']['peak_load'], $of['places'], $of['mentors'] ) ) ), array_sum( array_column( $of['months'], 'away' ) ) );
};
ck( 'without the mentors the months, the bands, the peak and the places are as before they were read', array( $pin( $out ), $pin( $short ) ), array( array( '4d0c6f0a20ee844b8d47bbf698543049', 0 ), array( 'a2883186892e67aac953a12e4c85f74a', 0 ) ) );

// ---------------------------------------------------------------------------------------------
// The mentors as they are (1.123.183).
// ---------------------------------------------------------------------------------------------

/**
 * A mentor, as `read()` gives one: what they said (null for nothing), the students they have now, the days away.
 */
function tmentor( $places, $now = 0, array $away = array(), $sponsored = false ) {
	return array( 'places' => $places, 'now' => $now, 'away' => $away, 'sponsored' => $sponsored );
}
function tdays( $first, $last ) { return array( 'first' => $first, 'last' => $last ); }
$with = static function ( array $people, $ratio = 3, $of = null ) use ( $students, $today ) {
	return WPCPM_Cohort_Timeline::compute( null === $of ? $students : $of, 99, $ratio, $today, WPCPM_Cohort_Timeline::MONTHS, $people );
};
$by = static function ( array $of, $key ) { return array_column( $of['months'], $key, 'key' ); };

// One who has not said, one who takes 5, one who takes none, one with more students than they said.
$four = $with( array( tmentor( null, 1, array(), true ), tmentor( 5, 2 ), tmentor( 0, 0, array(), true ), tmentor( 2, 6 ) ) );
ck( 'each mentor gives the number they said, and the setting\'s where they said none: 3, 5, 0 and 2', array( $four['mentors'], $four['places'], array_unique( array_values( $by( $four, 'places' ) ) ), $four['summary']['places'] ), array( 4, 10, array( 10 ), 10 ) );
ck( 'the summary counts who is sponsored and who has not said a number; a 0 is a number', array( $four['summary']['mentors'], $four['summary']['sponsored'], $four['summary']['unsaid'] ), array( 4, 2, 1 ) );
ck( 'free now is what is left of each mentor\'s places, 2 and 3; one over their number takes none from the others, and with the one who takes none is full', array( $four['summary']['free'], $four['summary']['full'] ), array( 5, 2 ) );
ck( 'what a mentor can take is the setting\'s number where they have not said, whatever it is', array( $with( array( tmentor( null ), tmentor( 4 ) ), 7 )['places'], $with( array( tmentor( '' ), tmentor( '4' ) ), 7 )['places'] ), array( 11, 11 ) );
ck( 'with no active mentor there are no places, and nobody is free or full', array( $with( array() )['places'], $with( array() )['summary']['free'], $with( array() )['summary']['full'], $with( array() )['summary']['state'] ), array( 0, 0, 0, 'short' ) );

// Away: more than half of a month's days. February 2027 has 28 of them, March 31.
$away_in = static function ( array $days ) use ( $with, $by ) {
	$of = $with( array( tmentor( 4, 1, $days ), tmentor( null ) ) );
	return array( $by( $of, 'places' )['2027-02'], $by( $of, 'away' )['2027-02'], $by( $of, 'places' )['2027-03'], $by( $of, 'away' )['2027-03'] );
};
ck( 'away for 14 of February\'s 28 days is half, not more: the places stay', $away_in( array( tdays( '2027-02-01', '2027-02-14' ) ) ), array( 7, 0, 7, 0 ) );
ck( 'away for 15 of them is more: no place from that mentor in February, and March is as it was', $away_in( array( tdays( '2027-02-01', '2027-02-15' ) ) ), array( 3, 1, 7, 0 ) );
ck( 'March has 31 days: 15 are not more than half, 16 are', array( $away_in( array( tdays( '2027-03-01', '2027-03-15' ) ) ), $away_in( array( tdays( '2027-03-01', '2027-03-16' ) ) ) ), array( array( 7, 0, 7, 0 ), array( 7, 0, 3, 1 ) ) );
ck( 'days on two entries are counted once, and entries add up', array( $away_in( array( tdays( '2027-02-01', '2027-02-10' ), tdays( '2027-02-05', '2027-02-14' ) ) ), $away_in( array( tdays( '2027-02-01', '2027-02-08' ), tdays( '2027-02-20', '2027-02-26' ) ) ) ), array( array( 7, 0, 7, 0 ), array( 3, 1, 7, 0 ) ) );
ck( 'an entry over the end of a month is counted in each month by its own days', $away_in( array( tdays( '2027-02-10', '2027-03-20' ) ) ), array( 3, 1, 3, 1 ) );
ck( 'an entry that is no pair of dates is passed over', $away_in( array( tdays( '2027-02-01', 'soon' ), tdays( '', '2027-02-28' ), 'x', tdays( '2027-02-28', '2027-02-01' ) ) ), array( 7, 0, 7, 0 ) );
$gone = $with( array( tmentor( 4, 1, array( tdays( '2026-11-01', '2026-11-30' ) ) ), tmentor( 3, 1 ) ) );
ck( 'a mentor away this month has no place left now: none of theirs is among the free, and they are full', array( $gone['places'], $gone['summary']['places'], $by( $gone, 'places' )['2026-12'], $gone['summary']['free'], $gone['summary']['full'] ), array( 3, 3, 7, 2, 1 ) );

// The balance, the state and the widest gap follow the month's own places.
$late = $with( array( tmentor( 8 ), tmentor( 8, 0, array( tdays( '2027-02-01', '2027-02-28' ) ) ) ) );
ck( 'a month\'s balance and state are its own places\': February, with one of two away, still holds its seven; nobody to recruit', array( $by( $late, 'balance_total' )['2027-02'], $by( $late, 'state' )['2027-02'], $late['summary']['recruit'] ), array( 1, 'ok', 0 ) );
$wide = $with( array( tmentor( 7 ), tmentor( 2, 0, array( tdays( '2027-01-25', '2027-03-05' ) ) ), tmentor( 0 ), tmentor( 6, 0, array( tdays( '2027-02-01', '2027-02-28' ) ) ) ), 1 );
ck( 'February, with both away, has 7 places for 7 students and March all 15 for 8', array( $by( $wide, 'places' )['2027-02'], $by( $wide, 'places' )['2027-03'], $wide['summary']['state'] ), array( 7, 15, 'ok' ) );
$gap = $with( array( tmentor( 7 ), tmentor( 3, 0, array( tdays( '2027-02-01', '2027-02-28' ) ) ), tmentor( 0 ) ), 2, array_merge( $students, array_slice( $students, 3, 4 ) ) );
ck( 'mentors to recruit is the widest gap of the six months by the setting, rounded up: February\'s 11 students over 7 places are 4, March\'s 12 over 10 are 2, so 2 mentors at 2 each, though March is the peak', array( $by( $gap, 'balance_total' )['2027-02'], $by( $gap, 'balance_total' )['2027-03'], $gap['summary']['recruit'], $gap['summary']['recruit_confirmed'], $gap['summary']['peak_month'] ), array( -4, -2, 2, 1, '2027-03' ) );

// Students waiting for graduation.
$waits = array( WPCPM_Cohort_Timeline::classify_row( trow( 'Pending graduation', '2026-02-01', '2026-12-31' ), $active, $today ), WPCPM_Cohort_Timeline::classify_row( trow( 'Pending graduation', '', '' ), $active, $today ) );
$grads = WPCPM_Cohort_Timeline::compute( array_merge( $students, $waits ), 2, 3, $today );
ck( 'students waiting for graduation are in no month, in no peak and in no balance; the summary says how many they are', array( $pin( $grads ) === $pin( $out ), $grads['summary']['graduating'], $out['summary']['graduating'], $grads['summary']['estimated'] ), array( true, 2, 0, 1 ) );

// The state rule.
ck( 'state: equal to the places fits', WPCPM_Cohort_Timeline::state( 6, 6, 6 ), 'ok' );
ck( 'state: one over in review is tight', WPCPM_Cohort_Timeline::state( 6, 7, 6 ), 'tight' );
ck( 'state: one over confirmed is short', WPCPM_Cohort_Timeline::state( 7, 7, 6 ), 'short' );

// ---------------------------------------------------------------------------------------------
// The drawing: the card and the view (WPCPM_Cohort_Timeline_View).
// ---------------------------------------------------------------------------------------------

function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function number_format_i18n( $n ) { return number_format( (float) $n ); }
function admin_url( $p ) { return 'https://example.test/wp-admin/' . $p; }
function add_query_arg( $k, $v, $u ) { return $u . ( false === strpos( $u, '?' ) ? '?' : '&' ) . $k . '=' . $v; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_unslash( $v ) { return $v; }

class WPCPM_Administrators_Dashboard {
	const STYLE = 'wpcpm-administrator-dashboard';
	public static $url = 'https://example.test/administrator-dashboard/';
	public static function page_url() { return self::$url; }
	// As the class's own: the page's address and the view's argument, the page's permalink while the site knows no address.
	public static function view_url( $view = 'overview' ) { return ( '' === self::$url ? 'https://example.test/?page_id=9' : self::$url ) . ( '' === self::$url ? '&' : '?' ) . 'wpcpm_view=' . $view; }
}
class WPCPM_Administrators_Cards {
	const SHELL = array( 'prefix' => 'wpcpm-', 'section_class' => 'wpcpm-administrator__card', 'details_class' => 'wpcpm-administrator__disclosure', 'id_on' => 'section', 'title_id' => true );
	public static function tracks() { return array( 'dev' => 'Developer Track', '150h' => '150-hour track' ); }
}

// The lists the view links to, each where the menu of its mode leads.
class WPCPM_Students_View {
	public static function queue_url( string $show, array $work = array(), string $sort = '' ): string { return 'https://example.test/administrator-dashboard/?wpcpm_view=students&show=' . $show; }
}
class WPCPM_Admin_Redirects {
	public static function students( $tab = '', array $args = array() ) { return 'https://example.test/wp-admin/students?' . http_build_query( $args ); }
}
class WPCPM_Mentor_Applications_View {
	const NEEDS  = 'needs';
	const COURSE = 'course';
	public static function shown(): bool { return WPCPM_People::on_site(); }
	public static function list_url( string $show = '', string $find = '' ): string { return 'https://example.test/administrator-dashboard/?wpcpm_view=mentor-applications&show=' . $show; }
}
class WPCPM_Mentor_Application_Queue {
	public static function view_url( $view = 'waiting' ) { return 'https://example.test/wp-admin/mentors?queue=' . $view; }
}
function wp_sprintf( $pattern, $list ) { return 2 === count( $list ) ? implode( ' and ', $list ) : implode( ', ', $list ); }

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-card.php';
function current_user_can( $cap ) { return true; }
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once __DIR__ . '/stubs/guide-jobs.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-cohort-timeline-view.php';
// The shared parts, which the view and the card are drawn on alone since their old branches left (Task 18b).
function is_admin() { return false; }
function wp_style_is( ...$a ) { return true; }
function wp_enqueue_style( $handle ) { $GLOBALS['asked_styles'][] = $handle; }
function wp_script_is( ...$a ) { return true; }
function wp_enqueue_script( $handle ) { $GLOBALS['scripts_asked'][] = $handle; }
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';

function draw( $fn ) {
	ob_start();
	$fn();
	return (string) ob_get_clean();
}

// One page of the view, as its address asks for it ('' for the view's own address, with no page named).
function draw_page( array $report, $page = '', $eyebrow = '' ) {
	$had  = $_GET;
	$_GET = array( 'wpcpm_view' => 'cohort-timeline' ) + ( '' === $page ? array() : array( 'wpcpm_page' => $page ) );
	$out  = draw( static function () use ( $report, $eyebrow ) { WPCPM_Cohort_Timeline_View::render_view( $report, $eyebrow ); } );
	$_GET = $had;
	return $out;
}

// The view's row of pages: each its words, its count ('' for none), its address, whether it is the one shown and its places.
function pages_row( $html ) {
	if ( ! preg_match( '#<nav class="wpcpm-ui-pages" aria-label="([^"]*)"><ul role="list">(.*?)</ul></nav>#s', (string) $html, $nav ) ) {
		return array();
	}

	preg_match_all( '#<li><a href="([^"]*)"( aria-current="page")?(?: data-wpcpm-anchors="([^"]*)")?>([^<]*?)(?: <span class="wpcpm-ui-count">([^<]*)</span>)?</a></li>#', $nav[2], $links, PREG_SET_ORDER );

	return array_merge( array( $nav[1] ), array_map( static function ( $one ) { return array( $one[4], $one[5] ?? '', html_entity_decode( $one[1] ), '' !== $one[2], explode( ' ', $one[3] ) ); }, $links ) );
}

ck( 'scale: a peak of 9 gets ticks of 5 to 10', WPCPM_Cohort_Timeline_View::scale( 9 ), array( 'top' => 10, 'ticks' => array( 0, 5, 10 ) ) );
ck( 'scale: a peak on a tick gets room above it', WPCPM_Cohort_Timeline_View::scale( 40 )['top'], 50 );
ck( 'scale: nothing at all still has a scale', WPCPM_Cohort_Timeline_View::scale( 0 )['top'], 2 );

ck( 'the view\'s address is the dashboard\'s with the argument', WPCPM_Cohort_Timeline_View::url(), 'https://example.test/administrator-dashboard/?wpcpm_view=cohort-timeline' );
WPCPM_Administrators_Dashboard::$url = '';
ck( 'no dashboard page, no address', WPCPM_Cohort_Timeline_View::url(), '' );
WPCPM_Administrators_Dashboard::$url = 'https://example.test/administrator-dashboard/';

$_GET = array();
ck( 'not asked for without the argument', WPCPM_Cohort_Timeline_View::is_requested(), false );
$_GET = array( 'wpcpm_view' => 'Cohort-Timeline' );
ck( 'asked for with the argument, whatever its case', WPCPM_Cohort_Timeline_View::is_requested(), true );
$_GET = array( 'wpcpm_view' => array( 'cohort-timeline' ) );
ck( 'an array is not the argument', @WPCPM_Cohort_Timeline_View::is_requested(), false );
$_GET = array();

// A name holding markup is drawn as text.
$students[] = WPCPM_Cohort_Timeline::classify_registration( array( 'start' => '2027-02-03', 'end' => '2027-05-01' ), $today, '<b>Evil</b> & Co' );
$report     = WPCPM_Cohort_Timeline::compute( $students, 2, 3, $today );
$report['read'] = 0;

// Before the students sync has read any roster there is no forecast: the view says so, rather than twelve empty months
// read as covered (the release's review, 1.123.69).
$unread_view = draw( static function () use ( $report ) { WPCPM_Cohort_Timeline_View::render_view( $report ); } );
ck( 'with no roster read yet the view has no page to choose, whatever page is asked for', array( pages_row( $unread_view ), draw_page( $report, 'months' ) === $unread_view ), array( array(), true ) );
ck( 'with no roster read yet the view draws no chart, no table and no outlook but the sentence that says the sync has not read the Students table',
	array( substr_count( $unread_view, '<figure class="wpcpm-timeline"' ), substr_count( $unread_view, '<table>' ), false !== strpos( $unread_view, 'the students sync has not read the Students table' ) ),
	array( 0, 0, true ) );

$report['read'] = strtotime( $today . ' 06:00:00 UTC' );

$GLOBALS['asked_styles'] = array();
$view = draw( static function () use ( $report ) { WPCPM_Cohort_Timeline_View::render_view( $report ); } );
ck( 'the view asks for its own stylesheet, and for no other: no other page of the dashboard loads it (1.123.180)', $GLOBALS['asked_styles'], array( WPCPM_Cohort_Timeline_View::STYLE ) );

// Three pages (1.123.145): Chart, Month by month and Intakes, each at an address of its own, under one head. The four
// figures and how the numbers are made are on every one; the outlook is with the chart that shows it.
$view_months  = draw_page( $report, 'months' );
$view_intakes = draw_page( $report, 'intakes' );
$ct_counts    = static function ( $html ) {
	return array( substr_count( $html, 'Cohort timeline</h2>' ), substr_count( $html, '<ul class="wpcpm-timeline-stats">' ), substr_count( $html, '<div role="status">' ), substr_count( $html, '<figure class="wpcpm-timeline"' ), substr_count( $html, '<table class="wpcpm-ui-table' ), substr_count( $html, 'wpcpm-timeline-intakes__item' ), substr_count( $html, 'How these numbers are made' ) );
};
ck( 'the view\'s pages: Chart, the first, has the outlook and the chart, Month by month the table, Intakes the intakes; each has the title, the four figures and how the numbers are made', array( $ct_counts( $view ), $ct_counts( $view_months ), $ct_counts( $view_intakes ) ), array( array( 1, 1, 1, 1, 0, 0, 1 ), array( 1, 1, 0, 0, 1, 0, 1 ), array( 1, 1, 0, 0, 0, 2, 1 ) ) );
$ct_at  = 'https://example.test/administrator-dashboard/?wpcpm_view=cohort-timeline&wpcpm_page=';
$ct_row = static function ( $current ) use ( $ct_at ) {
	return array(
		'Cohort timeline',
		array( 'Chart', '', $ct_at . 'chart', 'Chart' === $current, array( 'wpcpm-timeline-chart-title', 'wpcpm-timeline-chart-caption' ) ),
		array( 'Month by month', '', $ct_at . 'months', 'Month by month' === $current, array( 'wpcpm-timeline-table-title' ) ),
		array( 'Intakes', '2', $ct_at . 'intakes', 'Intakes' === $current, array( 'wpcpm-timeline-intakes-title' ) ),
	);
};
ck( 'the row of pages stands under the head and over the four figures: each page its words and its address, how many intakes, the page shown marked, the places it holds', array( pages_row( $view ), pages_row( $view_months ), pages_row( $view_intakes ), array_map( static function ( $html ) { return 1 === preg_match( '#</header><nav class="wpcpm-ui-pages".*?</nav><ul class="wpcpm-timeline-stats">#s', $html ); }, array( $view, $view_months, $view_intakes ) ) ), array( $ct_row( 'Chart' ), $ct_row( 'Month by month' ), $ct_row( 'Intakes' ), array( true, true, true ) ) );
ck( 'every place a link of the row names is on its page, and no other id of the view is left out of the row but its head\'s own', array_map(
	static function ( $html, $i ) {
		preg_match_all( '# id="([^"]+)"#', $html, $ids );
		return array_values( array_diff( $ids[1], pages_row( $html )[ $i ][4] ) ) === array( 'wpcpm-cohort-timeline' ) && array_diff( pages_row( $html )[ $i ][4], $ids[1] ) === array();
	},
	array( $view, $view_months, $view_intakes ),
	array( 1, 2, 3 )
), array( true, true, true ) );
ck( 'a page named by its own address is that page, whatever its case; one that is not there, or a list of them, is Chart', array( draw_page( $report, 'chart' ) === $view, draw_page( $report, 'Months' ) === $view_months, draw_page( $report, 'nonsense' ) === $view, draw_page( $report, array( 'months' ) ) === $view ), array( true, true, true, true ) );
WPCPM_Administrators_Dashboard::$url = '';
ck( 'while the site knows no address for the dashboard the row still leads somewhere, as the menu does', pages_row( draw_page( $report ) )[2][2], 'https://example.test/?page_id=9&wpcpm_view=cohort-timeline&wpcpm_page=months' );
WPCPM_Administrators_Dashboard::$url = 'https://example.test/administrator-dashboard/';
// The note on what a registration in review is, in the words of each mode. The class of the mode is the suite's only
// for these two drawings' sake: off, the view is what it was without it.
if ( ! class_exists( 'WPCPM_People' ) ) {
	/** The one test of the mode. */
	final class WPCPM_People {
		public static $on = false;

		public static function on_site(): bool {
			return self::$on;
		}

		// The mentors while the copies hold the record: the accounts that carry a record ID.
		public static function mentors( $state = '' ): array {
			return array_values( array_filter( $GLOBALS['copied_mentors'], static function ( $row ) use ( $state ) { return '' === $state || $row['state'] === $state; } ) );
		}
	}
}

$view_with_class  = draw( static function () use ( $report ) { WPCPM_Cohort_Timeline_View::render_view( $report ); } );
WPCPM_People::$on = true;
$view_on          = draw( static function () use ( $report ) { WPCPM_Cohort_Timeline_View::render_view( $report ); } );
WPCPM_People::$on = false;
ck( 'the note on registrations in review names Airtable before the switch; once the site keeps the record it names the students waiting for a decision and Registrations, and the view says Airtable nowhere',
	array(
		$view_with_class === $view,
		substr_count( $view, '<li>Registrations in review are the students the program has not placed yet: Students rows with no status, and registrations the site has not written to Airtable. Interested leads are not counted.</li>' ),
		substr_count( $view_on, '<li>Registrations in review are the students the program has not placed yet: the students waiting for a decision, and the registrations that still wait under Registrations. Interested leads are not counted.</li>' ),
		substr_count( $view_on, 'Airtable' ),
	),
	array( true, 1, 1, 0 ) );

// With no roster read, the one sentence in the words of each mode.
$unread_report         = $report;
$unread_report['read'] = 0;
$unread_off            = draw( static function () use ( $unread_report ) { WPCPM_Cohort_Timeline_View::render_view( $unread_report ); } );
WPCPM_People::$on      = true;
$unread_on             = draw( static function () use ( $unread_report ) { WPCPM_Cohort_Timeline_View::render_view( $unread_report ); } );
WPCPM_People::$on      = false;
$unread_after          = static function ( $html ) { return html_entity_decode( (string) substr( $html, (int) strpos( $html, '</header>' ) ), ENT_QUOTES ); };
ck( 'with no roster read and the setting off the view says the students sync has not read the Students table, as it did with no mode to ask',
	array( $unread_off === $unread_view, $unread_after( $unread_off ) ),
	array( true, '</header><p class="wpcpm-ui-intro wpcpm-ui-intro--muted">Nothing to show yet: the students sync has not read the Students table.</p></div>' ) );
ck( 'with no roster read and the site keeping the record the view says the site has not read the students\' record, and names no sync',
	$unread_after( $unread_on ),
	'</header><p class="wpcpm-ui-intro wpcpm-ui-intro--muted">Nothing to show yet: the site has not read the students\' record.</p></div>' );

// The head is the frame's, the Reference view's (1.123.70): the page's name as the dashboard hands it in,
// the view's in the serif, the lede and when the records were read; and no way back of its own, which
// named the Administrator Dashboard a third time (the owner, 11 November 2026: "Duplicated").
$named = draw( static function () use ( $report ) { WPCPM_Cohort_Timeline_View::render_view( $report, '<h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1>' ); } );
ck( 'the view opens with the frame\'s head, the page\'s name in it once when the dashboard passes it and not at all otherwise, and no link back',
	array(
		0 === strpos( $named, '<div class="wpcpm-timeline-view"><header class="wpcpm-head wpcpm-timeline-view__header" id="wpcpm-cohort-timeline"><div class="wpcpm-head__copy"><h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1><h2 class="wpcpm-head__title">Cohort timeline</h2><p class="wpcpm-head__lede">Who is on the program each month' ),
		1 === preg_match( '#<p class="wpcpm-head__facts">Read from the program records on [^<]+\.</p></div></header>#', $named ),
		array( substr_count( $named, 'Administrator Dashboard' ), substr_count( $view, 'Administrator Dashboard' ) ),
		array( substr_count( $named, 'wpcpm-timeline-view__back' ), substr_count( $named, '&larr;' ) ),
	),
	array( true, true, array( 1, 0 ), array( 0, 0 ) ) );
ck( 'twelve columns, each a tab stop with a name', array( substr_count( $view, 'class="wpcpm-timeline__month ' ), substr_count( $view, 'tabindex="0" aria-label="' ) ), array( 12, 12 ) );
ck( 'an institution\'s name is escaped', array( false !== strpos( $view . $view_months . $view_intakes, '<b>Evil</b>' ), false !== strpos( $view_intakes, '&lt;b&gt;Evil&lt;/b&gt; &amp; Co' ) ), array( false, true ) );
ck( 'the tracks are named, the unplaced under their own words', array( false !== strpos( $view_intakes, 'Developer Track <span>' ), false !== strpos( $view_intakes, 'Track not assigned yet <span>' ) ), array( true, true ) );
ck( 'a tight month carries its flag', substr_count( $view, 'wpcpm-timeline__flag' ) > 0, true );
ck( 'the notes link the setting', false !== strpos( $view, '<a href="https://example.test/administrator-dashboard/?view=settings#mentors-on-program">Change students per mentor</a>' ), true );
ck( 'the estimated end date is owned up to', false !== strpos( $view, 'have no end date and are counted for 4 months' ) || false !== strpos( $view, 'has no end date and is counted for 4 months' ), true );
ck( 'no style carries a comma for a decimal', preg_match( '/style="[^"]*\d,\d/', $view ), 0 );

// The help link (M3): one in the view's head, to the cohort timeline task; none on a site with no published guide.

if ( ! class_exists( 'WP_Post' ) ) {
	class WP_Post {
		public $ID = 0, $post_status = 'publish', $post_name = 'administrator-guide', $state = '', $shows = false;
	}
}
$GLOBALS['wpcpm_guide_page'] = new WP_Post();
WPCPM_Guide_Jobs::forget();
$help_view                    = draw_page( $report );
unset( $GLOBALS['wpcpm_guide_page'] );
WPCPM_Guide_Jobs::forget();
ck( 'the view carries one help link, at the end of its line, to the cohort task; a site with no guide draws none',
	array( substr_count( $help_view, 'class="wpcpm-job-link"' ), false !== strpos( $help_view, 'have the places for them. <a class="wpcpm-job-link" href="https://example.test/administrator-guide/#read-the-cohort-timeline-do-we-need-more-mentors">How to do this<span class="screen-reader-text">: Cohort timeline</span></a></p>' ), substr_count( $view, 'class="wpcpm-job-link"' ) ),
	array( 1, true, 0 ) );
ck( 'the anchor of the card this page took the place of is on the head of each of its pages, once, so a link to it lands at the top',
	array_map( static function ( $html ) { return array( substr_count( $html, 'id="wpcpm-cohort-timeline"' ), false !== strpos( $html, '<header class="wpcpm-head wpcpm-timeline-view__header" id="wpcpm-cohort-timeline">' ) ); }, array( $view, $view_months, $view_intakes, $unread_view ) ),
	array_fill( 0, 4, array( 1, true ) ) );

$short_report = WPCPM_Cohort_Timeline::compute( $students, 1, 3, $today );
$short_report['read'] = $report['read'];

$none = WPCPM_Cohort_Timeline::compute( array(), 4, 3, $today );
$none['read'] = $report['read'];
ck( 'nothing ahead: Intakes says no intakes yet, and the row says 0', array( false !== strpos( draw_page( $none, 'intakes' ), 'No students start in the next twelve months yet.' ), pages_row( draw_page( $none ) )[3][1] ), array( true, '0' ) );

// A month less those finishing, and with those starting in the next, is the next month's number, but for the two kinds that
// Finishing leaves out. The page says so only when the numbers of its table show it.
$ct_adds = static function ( array $of ) use ( $report, $today ) {
	$drawn = WPCPM_Cohort_Timeline::compute( $of, 4, 3, $today );
	$apart = 0;
	foreach ( $drawn['months'] as $i => $month ) {
		$next   = $drawn['months'][ $i + 1 ] ?? null;
		$apart += null !== $next && $next['total'] !== $month['total'] - $month['ending'] + $next['starts']['confirmed'] + $next['starts']['review'] ? 1 : 0;
	}
	return array( $apart > 0, false !== strpos( draw_page( array( 'read' => $report['read'] ) + $drawn, 'months' ), 'so one month does not always add up to the next.' ) );
};
$ct_sure = WPCPM_Cohort_Timeline::classify_row( trow( 'In Sensei', '2026-09-01', '2027-01-31' ), $active, $today, 'North' );
$ct_new  = WPCPM_Cohort_Timeline::classify_row( trow( 'In Sensei', '2027-02-15', '2027-06-30' ), $active, $today, 'South' );
$ct_late = WPCPM_Cohort_Timeline::classify_row( trow( 'In Sensei', '2026-05-01', '2026-10-31' ), $active, $today, 'North' );
$ct_wait = WPCPM_Cohort_Timeline::classify_registration( array( 'start' => '2027-02-01', 'end' => '2027-05-31' ), $today, 'East' );
ck( 'why a month does not add up to the next: said when a registration in review ends or a student is past the end date, and not when each month does add up', array( $ct_adds( array( $ct_sure, $ct_new ) ), $ct_adds( array( $ct_sure, $ct_new, $ct_wait ) ), $ct_adds( array( $ct_sure, $ct_late ) ), $ct_adds( array() ) ), array( array( false, false ), array( true, true ), array( true, true ), array( false, false ) ) );

function ct_has( $h, $n ) { return false !== strpos( (string) $h, (string) $n ); }

// The three pages of the view on the Administrator Dashboard, with the parts on.
WPCPM_UI::set_live( array( 'administrator' ) );
WPCPM_UI::enter( 'administrator' );
$ct_on = array();
foreach ( array( '' => '', ' months' => 'months', ' intakes' => 'intakes' ) as $name => $page ) {
	$ct_on[ 'view' . $name ] = draw_page( $report, $page, '<h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1>' );
}
parts_inventory_add( $ct_on );
WPCPM_UI::leave();
WPCPM_UI::set_live( null );

// ---------------------------------------------------------------------------------------------
// The view on the shared parts, behind the switch (UI shared parts, Task 17).
// ---------------------------------------------------------------------------------------------

// The view's other states, each drawn off, with the switch on but no surface named, on a wp-admin tab and on the
// Administrator Dashboard: short (the outlook and the months short), nothing ahead (no intake: the quiet line) and no
// roster read yet (the sentence alone).
$ct_unread         = $report;
$ct_unread['read'] = 0;
// Each state's three pages: Chart under the state's name, the other two with their page's after it.
$ct_views          = static function () use ( $short_report, $none, $ct_unread ) {
	$out = array();
	foreach ( array( 'view short' => $short_report, 'view none' => $none ) as $state => $of ) {
		foreach ( array( '' => '', ' months' => 'months', ' intakes' => 'intakes' ) as $name => $page ) {
			$out[ $state . $name ] = draw_page( $of, $page, '<h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1>' );
		}
	}
	return $out + array( 'view unread' => draw_page( $ct_unread, '', '<h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1>' ) );
};
// The mentors as they are: places that step down and up, mentors away, students who wait for graduation and mentors on
// the way. One mentor is away from 20 January to 31 March, one all of February.
$ct_people = array( tmentor( 3, 1, array( tdays( '2027-01-20', '2027-03-31' ) ), true ), tmentor( null, 2, array( tdays( '2027-02-01', '2027-02-28' ) ) ), tmentor( 2, 4, array(), true ), tmentor( 0 ) );
$ct_steps  = array( 'read' => $report['read'], 'coming' => array( 'course' => 19, 'done' => 1, 'waiting' => 2 ) ) + WPCPM_Cohort_Timeline::compute( array_merge( $students, $waits ), 99, 3, $today, 12, $ct_people );
WPCPM_UI::set_live( array( 'administrator' ) );
WPCPM_UI::enter( 'administrator' );
$cv_on = $ct_views();
foreach ( array( '' => '', ' months' => 'months', ' intakes' => 'intakes' ) as $name => $page ) {
	$cv_on[ 'view mentors' . $name ] = draw_page( $ct_steps, $page, '<h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1>' );
}
parts_inventory_add( $cv_on );
WPCPM_UI::leave();
WPCPM_UI::set_live( null );
foreach ( array( '', ' months', ' intakes' ) as $name ) {
	$cv_on[ 'view tight' . $name ] = $ct_on[ 'view' . $name ];
}
// The layout harness's cases (bin/ui/layout/, the census of 19 Nov 2026): the view in each state on the Administrator
// Dashboard's parts.
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	foreach ( array( 'view tight' => 'tight', 'view tight months' => 'tight, Month by month', 'view tight intakes' => 'tight, Intakes', 'view short' => 'short', 'view short months' => 'short, Month by month', 'view short intakes' => 'short, Intakes', 'view none' => 'nothing ahead', 'view none intakes' => 'nothing ahead, Intakes', 'view mentors' => 'mentors away', 'view mentors months' => 'mentors away, Month by month', 'view unread' => 'no roster read yet' ) as $lk_key => $lk_name ) {
		wpcpm_layout_keep( 'Administrator Dashboard, Cohort timeline: ' . $lk_name, $cv_on[ $lk_key ], 'administrator/cohort-timeline' );
	}
}

// What is today's on the parts too: the frame's head, the four figures and the chart (no part draws a tile or a chart),
// the intakes (no part draws an intake's tile, its split bar or a chip with a count) and the notes' lines (sentences, one
// with a link inside it, which no part draws). Drawn by the same printers the old view used; the old view left with its
// branch (Task 18b), so each is pinned to where it stands.
$cv_cut = static function ( $html, $pattern ) { return preg_match( $pattern, $html, $m ) ? $m[0] : null; };
$cv_today = static function ( $state, $pattern ) use ( $cv_on, $cv_cut ) {
	return null !== $cv_cut( $cv_on[ $state ], $pattern );
};
ck( 'on, the frame\'s head, the four figures, the chart, the intakes and the notes\' lines are drawn where they stand, in every state that draws them', array(
	array_map( static function ( $s ) use ( $cv_today ) { return $cv_today( $s, '#^<div class="wpcpm-timeline-view"><header .*?</header>#s' ); }, array( 'view tight', 'view short', 'view none', 'view unread' ) ),
	array_map( static function ( $s ) use ( $cv_today ) { return $cv_today( $s, '#<ul class="wpcpm-timeline-stats">.*?</ul>#s' ); }, array( 'view tight', 'view short', 'view none' ) ),
	array_map( static function ( $s ) use ( $cv_today ) { return $cv_today( $s, '#<figure .*?</figure>#s' ); }, array( 'view tight', 'view short', 'view none' ) ),
	array_map( static function ( $s ) use ( $cv_today ) { return $cv_today( $s, '#<ol class="wpcpm-timeline-intakes">.*?</ol>#s' ); }, array( 'view tight intakes', 'view short intakes' ) ),
	array_map( static function ( $s ) use ( $cv_today ) { return $cv_today( $s, '#<ul><li>.*?</ul></div></details></aside></div>$#s' ); }, array( 'view tight', 'view short', 'view none' ) ),
), array( array_fill( 0, 4, true ), array_fill( 0, 3, true ), array_fill( 0, 3, true ), array_fill( 0, 2, true ), array_fill( 0, 3, true ) ) );
ck( 'on, the head, the four figures and how the numbers are made are the same on the three pages of a state', array_map( static function ( $s ) use ( $cv_on, $cv_cut ) {
	$same = array();
	foreach ( array( '#^<div class="wpcpm-timeline-view"><header .*?</header>#s', '#<ul class="wpcpm-timeline-stats">.*?</ul>#s', '#<aside .*</aside></div>$#s' ) as $pattern ) {
		$same[] = 1 === count( array_unique( array( (string) $cv_cut( $cv_on[ $s ], $pattern ), (string) $cv_cut( $cv_on[ $s . ' months' ], $pattern ), (string) $cv_cut( $cv_on[ $s . ' intakes' ], $pattern ) ) ) ) && null !== $cv_cut( $cv_on[ $s ], $pattern );
	}
	return $same;
}, array( 'view tight', 'view short', 'view none' ) ), array_fill( 0, 3, array( true, true, true ) ) );
// Pinned where they stand (Task 18c: the review of Task 18b found these sections pinned for presence only once the old
// view left): each section's bytes, in every state that draws it. Nothing in them comes from the real clock: the
// fixture's day is this suite's constant, read through the wp_date( 'Y-m-d' ) stand-in; every month is a key counted
// from it, its name drawn from the key; the read time is built from that day and printed through the date and time
// formats, which this suite leaves empty. Proven: the same states drawn with the stand-in's clock moved a day earlier,
// a day later and 400 days earlier give the same bytes.
$cv_sections = array(
	'head'    => '#^<div class="wpcpm-timeline-view"><header .*?</header>#s',
	'stats'   => '#<ul class="wpcpm-timeline-stats">.*?</ul>#s',
	'chart'   => '#<figure .*?</figure>#s',
	'intakes' => '#<ol class="wpcpm-timeline-intakes">.*?</ol>#s',
	'notes'   => '#<ul><li>(?:(?!<ul>).)*</ul>(?=</div></details></aside></div>$)#s',
);
$cv_digest = static function ( array $views ) use ( $cv_sections, $cv_cut ) {
	$out = array();
	foreach ( $cv_sections as $name => $pattern ) {
		foreach ( array( 'view tight', 'view short', 'view none', 'view unread' ) as $state ) {
			$cut = $cv_cut( $views[ 'intakes' === $name && 'view unread' !== $state ? $state . ' intakes' : $state ], $pattern );
			if ( null !== $cut ) {
				// The head's own anchor came with 1.123.148 and is checked above: without it the head is what it was.
				$out[ $name . ' ' . $state ] = md5( str_replace( ' id="wpcpm-cohort-timeline"', '', $cut ) );
			}
		}
	}
	return $out;
};
$cv_pins = array(
	'head view tight'     => '85c4c41ca04bb8ff457531857b249338',
	'head view short'     => '85c4c41ca04bb8ff457531857b249338',
	'head view none'      => '85c4c41ca04bb8ff457531857b249338',
	'head view unread'    => '47121837b1685b7343f07f3a1e10f252',
	'stats view tight'    => '48d3da5224321db025b6bd83b7c62eab',
	'stats view short'    => '3d3d4221aa46917a2d948ed4931970db',
	'stats view none'     => '1061ad3b08f434e54f75ed9f83c8144a',
	'chart view tight'    => '18445cd3c3ef0fdf6b830b861b546145',
	'chart view short'    => '23be4b49d657a5ee5e3d70cafa61f8f0',
	'chart view none'     => 'acc1beb225a3ca7665f7d702bbc2eee5',
	'intakes view tight'  => '95dff237cab11185712df66934ad76d3',
	'intakes view short'  => '95dff237cab11185712df66934ad76d3',
	'notes view tight'    => 'a693b624f22a088fed6282f4d52205e9',
	'notes view short'    => 'e8437fce20de37e7ee5e94b1347161d5',
	'notes view none'     => '6da0e7d22494322ee7e4d9f4371b89e8',
);
$cv_moved = array();
foreach ( array( -86400, 86400, -400 * 86400 ) as $shift ) {
	$GLOBALS['clock_shift'] = $shift;
	WPCPM_UI::set_live( array( 'administrator' ) );
	WPCPM_UI::enter( 'administrator' );
	$moved              = $ct_views();
	$moved['view tight']         = draw_page( $report, '', '<h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1>' );
	$moved['view tight intakes'] = draw_page( $report, 'intakes', '<h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1>' );
	WPCPM_UI::leave();
	WPCPM_UI::set_live( null );
	$cv_moved[] = $cv_digest( $moved );
}
unset( $GLOBALS['clock_shift'] );
ck( 'on, the frame\'s head, the four figures, the chart, the intakes and the notes\' lines are pinned where they stand, in every state that draws them, and the real clock moved a day either way or 400 days back moves none of them', array( $cv_digest( $cv_on ), $cv_moved ), array( $cv_pins, array_fill( 0, 3, $cv_pins ) ) );

// 13 Dec 2026: a band of one or two months shows its year, the half-year's name on hover (cut, it read
// "July to ..."); the figure names its longest flag, so no column is narrower than the flag over it, and its
// places label's length, so the room past the last month holds it.
ck( 'on, a half-year band of fewer than three months shows its year with its name as the title, and the figure carries the longest flag\'s characters and the places label\'s', array(
	ct_has( $cv_on['view tight'], '<span class="wpcpm-timeline__band wpcpm-timeline__band--odd" style="grid-column: span 2;" title="July to December 2026">2026</span>' ),
	ct_has( $cv_on['view tight'], '>January to June 2027</span>' ),
	ct_has( $cv_on['view tight'], 'style="--wpcpm-timeline-months: 12; --wpcpm-timeline-flag: 2; --wpcpm-timeline-places: 8;"' ),
	ct_has( $cv_on['view none'], 'style="--wpcpm-timeline-months: 12; --wpcpm-timeline-flag: 0; --wpcpm-timeline-places: 9;"' ),
), array( true, true, true, true ) );

$cv_t = $cv_on['view tight'];
ck( 'on, the outlook is the state as the parts\' tag, its tone the state\'s (Short red, Tight amber, Covered green), then today\'s sentence word for word as the parts\' plain line, still a status for a screen reader; no box, no icon', array(
	ct_has( $cv_t, '</ul><div role="status"><span class="wpcpm-status wpcpm-status--amber">Tight</span><p class="wpcpm-ui-intro">The confirmed students fit. From February 2027 the registrations in review would need more places: 1 more mentor covers them.</p></div><section ' ),
	ct_has( $cv_on['view short'], '</ul><div role="status"><span class="wpcpm-status wpcpm-status--red">Short</span><p class="wpcpm-ui-intro">From February 2027 the confirmed students alone need more places than the mentors have.</p></div><section ' ),
	ct_has( $cv_on['view none'], '</ul><div role="status"><span class="wpcpm-status wpcpm-status--green">Covered</span><p class="wpcpm-ui-intro">The active mentors have places for every student who needs one in the next six months, the registrations in review included.</p></div><section ' ),
	strpos( implode( '', $cv_on ), 'wpcpm-timeline-outlook' ),
	// Today's outlook put its word in bold; the chart's tooltips keep their own bold month names.
	strpos( implode( '', $cv_on ), '<p><strong>' ),
), array( true, true, true, false, false ) );
ck( 'on, each section is today\'s named region, its heading through the heading part at today\'s level with today\'s id; how the numbers are made is a closed fold of the parts at the end of the page', array(
	ct_has( $cv_t, '<section class="wpcpm-timeline-view__section" aria-labelledby="wpcpm-timeline-chart-title"><h3 class="wpcpm-ui-h" id="wpcpm-timeline-chart-title">Students on the program each month</h3><figure ' ),
	ct_has( $cv_on['view tight months'], '<section class="wpcpm-timeline-view__section" aria-labelledby="wpcpm-timeline-table-title"><h3 class="wpcpm-ui-h" id="wpcpm-timeline-table-title">Month by month</h3><p class="wpcpm-ui-intro wpcpm-ui-intro--muted">Finishing counts neither registrations in review nor students already past their end date, so one month does not always add up to the next.</p><table ' ),
	ct_has( $cv_on['view tight intakes'], '<section class="wpcpm-timeline-view__section" aria-labelledby="wpcpm-timeline-intakes-title"><h3 class="wpcpm-ui-h" id="wpcpm-timeline-intakes-title">Intakes</h3><ol class="wpcpm-timeline-intakes">' ),
	ct_has( $cv_t, '</section><aside class="wpcpm-timeline-notes">' . WPCPM_UI::inner_open( array( 'title' => 'How these numbers are made' ) ) . '<ul><li>' ),
	strpos( implode( '', $cv_on ), 'wpcpm-timeline-view__heading' ),
), array( true, true, true, true, false ) );

// The month table through the table part.
$cv_doc = static function ( $html ) {
	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>' );
	libxml_clear_errors();
	return new DOMXPath( $doc );
};
$cv_m = $cv_on['view tight months'];
$cv_x = $cv_doc( $cv_m );
ck( 'on, the month table is the table part, named by its heading as today\'s box was, with no box that scrolls (the part stacks on a phone): the month as each row\'s header, the counts as numbers, the outlook as a short cell; every value under its column\'s name for the phone', array(
	ct_has( $cv_m, 'does not always add up to the next.</p><table class="wpcpm-ui-table wpcpm-ui-table--wide wpcpm-ui-table--pairs-6 wpcpm-ui-table--joins" role="table" aria-labelledby="wpcpm-timeline-table-title"><thead role="rowgroup">' ),
	strpos( $cv_m, 'class="wpcpm-timeline-table"' ),
	array_map( static function ( $th ) { return $th->getAttribute( 'class' ) . ' ' . $th->textContent; }, iterator_to_array( $cv_x->query( '//table/thead//th' ) ) ),
	$cv_x->query( '//table/tbody/tr' )->length,
	array_map( static function ( $th ) { return $th->getAttribute( 'scope' ) . ' ' . $th->getAttribute( 'role' ) . ' ' . $th->getAttribute( 'class' ) . ' ' . $th->textContent; }, iterator_to_array( $cv_x->query( '//table/tbody/tr/th' ) ) ),
	array_values( array_unique( array_map( static function ( $td ) { return $td->getAttribute( 'data-label' ); }, iterator_to_array( $cv_x->query( '//table/tbody//td' ) ) ) ) ),
	$cv_x->query( '//table/tbody//td[not(@data-label)]' )->length,
), array(
	true,
	false,
	array( 'wpcpm-ui-cell--date Month', 'wpcpm-ui-cell--num Starting', 'wpcpm-ui-cell--num Finishing', 'wpcpm-ui-cell--num On the program', 'wpcpm-ui-cell--num Without a mentor', 'wpcpm-ui-cell--num Places', 'wpcpm-ui-cell--num Balance', 'wpcpm-ui-cell--short Outlook' ),
	12,
	array_map( static function ( $key ) { return 'row rowheader wpcpm-ui-cell--date wpcpm-ui-cell--rowhead ' . WPCPM_Cohort_Timeline_View::month_long( $key ); }, array_column( $report['months'], 'key' ) ),
	array( 'Starting', 'Finishing', 'On the program', 'Without a mentor', 'Places', 'Balance', 'Outlook' ),
	0,
) );
ck( 'on, a row: today\'s numbers, the registrations in review as the starting cell\'s second line, the balance in today\'s words with no colour, the outlook as the state\'s tag in its tone; no chip, no icon, no colour class of today\'s', array(
	ct_has( $cv_m, '<tr role="row"><th scope="row" role="rowheader" class="wpcpm-ui-cell--date wpcpm-ui-cell--rowhead">February 2027</th><td class="wpcpm-ui-cell--num" role="cell" data-label="Starting">4 <span class="wpcpm-ui-cell__sub">+3 in review</span></td><td class="wpcpm-ui-cell--num" role="cell" data-label="Finishing">0</td><td class="wpcpm-ui-cell--num" role="cell" data-label="On the program">8</td><td class="wpcpm-ui-cell--num" role="cell" data-label="Without a mentor">7</td><td class="wpcpm-ui-cell--num" role="cell" data-label="Places">6</td><td class="wpcpm-ui-cell--num" role="cell" data-label="Balance">2 short</td><td class="wpcpm-ui-cell--short wpcpm-ui-cell--joins" role="cell" data-label="Outlook"><span class="wpcpm-status wpcpm-status--amber">Tight</span></td></tr>' ),
	ct_has( $cv_m, '<tr role="row"><th scope="row" role="rowheader" class="wpcpm-ui-cell--date wpcpm-ui-cell--rowhead">November 2026</th><td class="wpcpm-ui-cell--num" role="cell" data-label="Starting">0</td><td class="wpcpm-ui-cell--num" role="cell" data-label="Finishing">0</td><td class="wpcpm-ui-cell--num" role="cell" data-label="On the program">3</td><td class="wpcpm-ui-cell--num" role="cell" data-label="Without a mentor">1</td><td class="wpcpm-ui-cell--num" role="cell" data-label="Places">6</td><td class="wpcpm-ui-cell--num" role="cell" data-label="Balance">3 free</td><td class="wpcpm-ui-cell--short wpcpm-ui-cell--joins" role="cell" data-label="Outlook"><span class="wpcpm-status wpcpm-status--green">Covered</span></td></tr>' ),
	ct_has( $cv_on['view short months'], '<td class="wpcpm-ui-cell--short wpcpm-ui-cell--joins" role="cell" data-label="Outlook"><span class="wpcpm-status wpcpm-status--red">Short</span></td>' ),
	array_map( static function ( $s ) use ( $cv_doc ) { $x = $cv_doc( $s ); return array( $x->query( '//table/tbody/tr' )->length, $x->query( '//table//svg' )->length ); }, array( $cv_on['view short months'], $cv_on['view none months'] ) ),
	array( strpos( implode( '', $cv_on ), 'wpcpm-timeline-chip' ), strpos( implode( '', $cv_on ), 'wpcpm-timeline-table__' ), strpos( implode( '', $cv_on ), 'is-num' ) ),
), array( true, true, true, array( array( 12, 0 ), array( 12, 0 ) ), array( false, false, false ) ) );
ck( 'on, with nothing ahead the intakes say so in today\'s words as the parts\' muted note (design call 25), with no empty list before it; with no roster read the one sentence is the parts\' muted note too (there is no list), nothing else after the head', array(
	ct_has( $cv_on['view none intakes'], '<h3 class="wpcpm-ui-h" id="wpcpm-timeline-intakes-title">Intakes</h3><p class="wpcpm-ui-intro wpcpm-ui-intro--muted">No students start in the next twelve months yet.</p></section>' ),
	strpos( $cv_on['view none intakes'], 'class="wpcpm-timeline-intakes' ),
	strpos( implode( '', $cv_on ), 'wpcpm-administrator__quiet' ),
	substr( $cv_on['view unread'], (int) strpos( $cv_on['view unread'], '</header>' ) ),
), array( true, false, false, '</header><p class="wpcpm-ui-intro wpcpm-ui-intro--muted">Nothing to show yet: the students sync has not read the Students table.</p></div>' ) );

// The mentors as they are, drawn (1.123.183).
$cv_s     = $cv_on['view mentors'];
$cv_stat  = static function ( $html ) {
	preg_match_all( '#stats__label">([^<]*)</span><span class="wpcpm-timeline-stats__value">([^<]*).*?stats__note">([^<]*)<#', $html, $m, PREG_SET_ORDER );
	return array_map( static function ( $one ) { return array_slice( $one, 1 ); }, $m );
};
ck( 'the four figures: the mentors and how many are sponsored, this month\'s places with the free ones and the mentors who are full, and the mentors to recruit with the widest gap and its month, or that there are enough', array( $cv_stat( $cv_s ), array_slice( $cv_stat( $cv_on['view none'] ), 1 ) ), array(
	array( array( 'Starting in the next 6 months', '8', '4 confirmed, 4 in review' ), array( 'Active mentors', '4', '2 sponsored' ), array( 'Mentor places', '8', '3 free now, 2 mentors full' ), array( 'Mentors to recruit', '2', '6 places short in February 2027' ) ),
	array( array( 'Active mentors', '4', '0 sponsored' ), array( 'Mentor places', '12', '12 free now, 0 mentors full' ), array( 'Mentors to recruit', '0', 'Enough places for the next 6 months' ) ),
) );
// The month with the widest gap is not the one with the most students: March has 9 and is 4 short, February 8 and 6 short.
ck( 'the gap, its month, and how many months are short or tight', array_intersect_key( $ct_steps['summary'], array_flip( array( 'peak_month', 'gap', 'gap_month', 'short_months', 'tight_months' ) ) ), array( 'peak_month' => '2027-03', 'gap' => 6, 'gap_month' => '2027-02', 'short_months' => $ct_steps['summary']['short_months'], 'tight_months' => $ct_steps['summary']['tight_months'] ) );
ck( 'the months counted are those of the next six whose state is short, and those not covered', array( $ct_steps['summary']['short_months'], $ct_steps['summary']['tight_months'] ), array(
	count( array_filter( array_slice( $ct_steps['months'], 0, 6 ), static function ( $m ) { return 'short' === $m['state']; } ) ),
	count( array_filter( array_slice( $ct_steps['months'], 0, 6 ), static function ( $m ) { return 'ok' !== $m['state']; } ) ),
) );
$cv_one = static function ( array $report, array $summary ) { return draw_page( array_replace_recursive( $report, array( 'summary' => $summary ) ) ); };
ck( 'a shortage of one month alone is said of that month', array(
	ct_has( $cv_one( $short_report, array( 'short_months' => 1 ) ), '>In February 2027 the confirmed students alone need more places than the mentors have.<' ),
	ct_has( $cv_one( $report, array( 'tight_months' => 1 ) ), '>The confirmed students fit. In February 2027 the registrations in review would need more places: 1 more mentor covers them.<' ),
), array( true, true ) );
ck( 'one place short is one', $cv_stat( $cv_one( $short_report, array( 'gap' => 1, 'gap_month' => '2027-02' ) ) )[3][2], '1 place short in February 2027' );
ck( 'one full mentor is one', $cv_stat( draw_page( array( 'read' => 1 ) + WPCPM_Cohort_Timeline::compute( array(), 0, 3, $today, 12, array( tmentor( 1, 1 ), tmentor( 2 ) ) ) ) )[2][2], '2 free now, 1 mentor full' );

// The places line: a run of months with the same places is one piece of it, as wide as its months, at its number; where the
// number changes the next piece begins with the step. The scale's top is 10.
$cv_line = static function ( $html ) {
	preg_match_all( '#<span class="wpcpm-timeline__places-run( wpcpm-timeline__places-run--(?:up|down))?" style="grid-column: span (\d+); bottom: ([\d.]+)%; --wpcpm-timeline-step: ([\d.]+)%;"></span>#', $html, $m, PREG_SET_ORDER );
	return array_map( static function ( $one ) { return array( strstr( $one[1], '--' ) ?: '', (int) $one[2], $one[3], $one[4] ); }, $m );
};
ck( 'the places line steps where the number changes: 8 for November to January, 2 in February, 5 in March, 8 again from April; its words at the end are the last month\'s', array( $ct_steps['summary']['places'], array_values( array_column( $ct_steps['months'], 'places' ) ), $cv_line( $cv_s ), ct_has( $cv_s, '<span class="wpcpm-timeline__places-label" style="bottom: 80%;">8 places</span>' ) ), array(
	8,
	array( 8, 8, 8, 2, 5, 8, 8, 8, 8, 8, 8, 8 ),
	array( array( '', 3, '80', '0' ), array( '--down', 1, '20', '60' ), array( '--up', 1, '20', '30' ), array( '--up', 7, '50', '30' ) ),
	true,
) );
ck( 'and is one straight piece over the twelve months while it does not change', array( $cv_line( $cv_t ), $cv_line( $cv_on['view none'] ) ), array( array( array( '', 12, '60', '0' ) ), array( array( '', 12, '80', '0' ) ) ) );
ck( 'the scale reaches the month with the most places, though this month has few', $cv_line( draw_page( array( 'read' => 1 ) + WPCPM_Cohort_Timeline::compute( array(), 0, 3, $today, 12, array( tmentor( 9, 0, array( tdays( '2026-11-01', '2026-11-30' ) ) ) ) ) ) ), array( array( '', 1, '0', '0' ), array( '--up', 11, '0', '90' ) ) );
ck( 'the legend and the chart\'s name say the fewest and the most places when they change, and the one number when they do not', array(
	ct_has( $cv_s, '</span>Mentor places (2 to 8)</li>' ),
	ct_has( $cv_s, '>Students on the program for the next 12 months against the mentor places, 2 to 8. The month table holds every number.</figcaption>' ),
	ct_has( $cv_t, '</span>Mentor places (6)</li>' ),
	ct_has( $cv_t, '>Students on the program for the next 12 months against 6 mentor places. The month table holds every number.</figcaption>' ),
), array( true, true, true, true ) );
ck( 'a month with mentors away says how many: in the tooltip, in the spoken line and in the month table, and no other month does', array(
	ct_has( $cv_s, ' starting, 0 finishing, 2 places, 6 short, 2 mentors away."' ),
	ct_has( $cv_s, '<span>2 places, 6 short</span><span>2 mentors away</span></span></li>' ),
	ct_has( $cv_s, '<span>5 places, 4 short</span><span>1 mentor away</span></span></li>' ),
	substr_count( strstr( $cv_s, 'How these numbers are made', true ), 'away' ),
	ct_has( $cv_on['view mentors months'], 'data-label="Places">2 <span class="wpcpm-ui-cell__sub">2 mentors away</span></td>' ),
	ct_has( $cv_on['view mentors months'], 'data-label="Places">5 <span class="wpcpm-ui-cell__sub">1 mentor away</span></td>' ),
	substr_count( $cv_on['view mentors months'], 'mentors away</span>' ) + substr_count( $cv_on['view mentors months'], 'mentor away</span>' ),
), array( true, true, true, 4, true, true, 2 ) );

// How the numbers are made, in the order the page gives them.
$cv_notes = static function ( $html ) {
	preg_match( '#<ul>((?:<li>(?:(?!</?ul>).)*</li>)+)</ul></div></details></aside>#s', $html, $m );
	return explode( '|', html_entity_decode( strip_tags( str_replace( '</li><li>', '|', $m[1] ?? '' ) ), ENT_QUOTES ) );
};
ck( 'how the numbers are made: how places are counted, how many have not said a number, what is free and full, the mentors to recruit, and the students who wait for graduation', array_slice( $cv_notes( $cv_s ), 0, 6 ), array(
	'Places are how many students each active mentor can take at a time, added up. A mentor away for more than half of a month gives none that month. The site cannot know who will join or leave, so every month counts today\'s mentors.',
	'A mentor who has not said a number counts as 3 students. Not said yet by 1 of 4 active mentors. Change students per mentor',
	'Free now is what is left of this month\'s places after the students each mentor has today. The month table sets all places against all students, so it can show fewer free places.',
	'A mentor with no place left is full. A mentor who is away this month, or takes no students for now, is counted as full too.',
	'Mentors to recruit cover the widest gap between students and places in the next six months, at 3 students each.',
	'2 students only wait for graduation. They need no mentor place and are not counted. Open Pending graduation',
) );
ck( 'nobody waiting for graduation is no note, and the Administrators and the mentors with no account are left out of nothing any more', array( count( preg_grep( '/graduation/', $cv_notes( $cv_t ) ) ), strpos( implode( '', $cv_on ), 'Administrators who also mentor' ) ), array( 0, false ) );
$cv_grad = static function () use ( $ct_steps ) { return preg_match( '#are not counted\. <a href="([^"]*)">Open Pending graduation</a></li>#', draw_page( $ct_steps ), $m ) ? html_entity_decode( $m[1] ) : ''; };
$cv_both = static function ( $of ) { $off = $of(); WPCPM_People::$on = true; $on = $of(); WPCPM_People::$on = false; return array( $off, $on ); };
ck( 'the note\'s link opens the students it counts, on the list of the mode', $cv_both( $cv_grad ), array( 'https://example.test/wp-admin/students?wpcpm_student_status=Pending+graduation', 'https://example.test/administrator-dashboard/?wpcpm_view=students&show=pending' ) );

// The mentors on the way, under the outlook.
$cv_way = static function ( array $coming ) use ( $ct_steps ) {
	return static function () use ( $ct_steps, $coming ) { return preg_match( '#</div><p class="wpcpm-ui-intro wpcpm-timeline-coming">(.*?)</p><section #', draw_page( array( 'coming' => $coming ) + $ct_steps ), $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : ''; };
};
ck( 'the mentors on the way: who takes the course and how many applications wait, each a link to its list, who waits to be made active, and that no place is counted for them', $cv_both( $cv_way( $ct_steps['coming'] ) ), array(
	'Mentors on the way: <a href="https://example.test/wp-admin/mentors?queue=selected">19 applicants take the mentors\' course</a> and <a href="https://example.test/wp-admin/mentors?queue=waiting">2 applications wait for a decision</a>. 1 applicant has completed the course and waits to be made active. No places are counted for them.',
	'Mentors on the way: <a href="https://example.test/administrator-dashboard/?wpcpm_view=mentor-applications&show=course">19 applicants take the mentors\' course</a> and <a href="https://example.test/administrator-dashboard/?wpcpm_view=mentor-applications&show=needs">2 applications wait for a decision</a>. 1 applicant has completed the course and waits to be made active. No places are counted for them.',
) );
ck( 'with none of one kind only the other is named, and with nobody on the way there is no line', array( $cv_way( array( 'course' => 1, 'done' => 0, 'waiting' => 0 ) )(), $cv_way( array( 'course' => 0, 'done' => 0, 'waiting' => 1 ) )(), $cv_way( array( 'course' => 0, 'done' => 0, 'waiting' => 0 ) )(), strpos( $cv_t, 'Mentors on the way' ) ), array(
	'Mentors on the way: <a href="https://example.test/wp-admin/mentors?queue=selected">1 applicant takes the mentors\' course</a>. No places are counted for them.',
	'Mentors on the way: <a href="https://example.test/wp-admin/mentors?queue=waiting">1 application waits for a decision</a>. No places are counted for them.',
	'',
	false,
) );

// No part outside the switch: the dashboard's root prints `wpcpm-ui-on` around the view while it is on, as the
// Administrator Dashboard's suite's parts_outside_switch() walks it.
$cv_outside = static function ( $html ) use ( $cv_doc ) {
	$x       = $cv_doc( $html );
	$outside = array();
	$all     = 0;
	foreach ( $x->query( '//*[@class]' ) as $node ) {
		$part = array_filter( preg_split( '/\s+/', trim( (string) $node->getAttribute( 'class' ) ) ), static function ( $c ) { return 'wpcpm-ui-on' !== $c && 1 === preg_match( '/^wpcpm-(ui-|btn$|btn--|status$|status--)/', $c ); } );
		if ( empty( $part ) ) {
			continue;
		}
		++$all;
		$inside = false;
		for ( $up = $node->parentNode; $up instanceof DOMElement; $up = $up->parentNode ) {
			if ( in_array( 'wpcpm-ui-on', preg_split( '/\s+/', (string) $up->getAttribute( 'class' ) ), true ) ) {
				$inside = true;
				break;
			}
		}
		if ( ! $inside ) {
			$outside[] = $node->nodeName . '.' . implode( '.', $part );
		}
	}
	return array( array_values( array_unique( $outside ) ), $all > 0 );
};
ck( 'on, inside the dashboard\'s root every part of the view is under the switch\'s class', array_map( static function ( $html ) use ( $cv_outside ) { return $cv_outside( '<div class="wpcpm-dashboard wpcpm-administrator wpcpm-ui-on">' . $html . '</div>' ); }, $cv_on ), array_fill_keys( array_keys( $cv_on ), array( array(), true ) ) );

// ---------------------------------------------------------------------------------------------
// What the site is read for (`read()` and `report()`), last, since the stand-ins below are its alone.
// ---------------------------------------------------------------------------------------------

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-days-away.php';
function _prime_post_caches( $ids, $terms = true, $meta = true ) { $GLOBALS['primed'][] = array( 'posts', array_values( $ids ) ); }
function cache_users( $ids ) { $GLOBALS['primed'][] = array( 'users', array_values( $ids ) ); }
function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['places_said'][ $id ] ?? ''; }
class WPCPM_Institutions_Index { public static function rows() { return $GLOBALS['schools']; } }
class WPCPM_Test_Institutions { public static function test_ids() { return array( 'recTESTSCHOOL0001' ); } }
class WPCPM_Mentors_Sync {
	public static function is_record_id( $id ) { return 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', (string) $id ); }
	public static function tracked_statuses() { return array( 'active' => array( 'In Sensei', 'Paused', 'Pending graduation' ) ); }
	public static function sponsorship() { return $GLOBALS['sponsorship']; }
}
class WPCPM_Mentor_Records { const ACTIVE = 'active'; const META_PLACES = '_wpcpm_mrec_places'; }
class WPCPM_People_Views { public static function list_view(): array { return $GLOBALS['list_view']; } }
class WPCPM_Mentors_Dashboard { public static function mentees_copy( $user_id ) { return $GLOBALS['mentees'][ $user_id ] ?? array(); } }
class WPCPM_Mentor_Availability {
	public static function get( $user_id ) { return array( 'blocked' => $GLOBALS['blocked'][ $user_id ] ?? array() ); }
	public static function date_string( $value ) { return WPCPM_Cohort_Timeline::day( $value ); }
}
class WPCPM_Settings { public static function get_value( $key, $default = '' ) { return 'students_per_mentor' === $key ? 4 : $default; } }
class WPCPM_Mentor_Application {
	const STATE_SELECTED = 'selected';
	public static function open_states() { return array( 'new', 'held', 'info', 'second' ); }
	public static function listed( array $states ) { return array_values( array_filter( $GLOBALS['applications'], static function ( $post ) use ( $states ) { return in_array( $post->state, $states, true ); } ) ); }
	public static function count_listed( array $states ) { return count( self::listed( $states ) ); }
	public static function course_shows( WP_Post $post ): bool { return ! empty( $post->shows ); }
}
$rd_list = static function ( $read, array $rows ) { return array( 'v' => WPCPM_Roster_Index::VERSION, 'read' => $read, 'rows' => $rows ); };
$rd_row  = static function ( $id, $status ) { return array( 'record_id' => $id, 'status' => $status, 'start' => '2026-09-01', 'end' => '2027-01-31', 'has_mentor' => true, 'reports' => array() ); };
$GLOBALS['schools'] = array( 'recSCHOOLEXAMPLEA' => array( 'name' => 'Example A' ), 'recSCHOOLEXAMPLEB' => array( 'name' => 'Example B' ), 'recSCHOOLEXAMPLEC' => array( 'name' => 'Example C' ), 'recTESTSCHOOL0001' => array( 'name' => 'Example Test' ) );
$GLOBALS['opts']['wpcpm_roster_recSCHOOLEXAMPLEA'] = $rd_list( 3000, array( $rd_row( 'recSTUDENT0000001', 'In Sensei' ), $rd_row( 'recSTUDENT0000002', 'Pending graduation' ) ) );
$GLOBALS['opts']['wpcpm_roster_recSCHOOLEXAMPLEB'] = $rd_list( 2000, array( $rd_row( 'recSTUDENT0000003', 'Paused' ) ) );
$GLOBALS['opts']['wpcpm_roster_recSCHOOLEXAMPLEC'] = $rd_list( 1000, array() );
$GLOBALS['opts']['wpcpm_roster_recTESTSCHOOL0001'] = $rd_list( 500, array( $rd_row( 'recSTUDENT0000009', 'In Sensei' ) ) );

// Six mentors: one who has said 2 and is away, one Administrator with an account, one with no account who said 0, one
// inactive, one who has not said, and one whose only current students do not count.
$rd_mentor = static function ( $key, $post, $user, $state = 'active' ) { return array( 'key' => $key, 'post_id' => $post, 'user_id' => $user, 'name' => 'Example', 'email' => '', 'state' => $state, 'country' => '', 'since' => '' ); };
$rd_has    = static function ( $mentor, $state, $school = 'recSCHOOLEXAMPLEA' ) { return array( 'mentor' => $mentor, 'state' => $state, 'institution' => $school ); };
$GLOBALS['list_view'] = array(
	'mentors'     => array( 'mA' => $rd_mentor( 'mA', 11, 21 ), 'mB' => $rd_mentor( 'mB', 12, 22 ), 'mC' => $rd_mentor( 'mC', 13, 0 ), 'mD' => $rd_mentor( 'mD', 14, 24, 'inactive' ), 'mE' => $rd_mentor( 'mE', 15, 25 ) ),
	'enrollments' => array( $rd_has( 'mA', 'enrolled' ), $rd_has( ' mA ', 'paused' ), $rd_has( 'mA', 'pending' ), $rd_has( 'mA', 'graduated' ), $rd_has( 'mB', 'registered' ), $rd_has( 'mD', 'enrolled' ), $rd_has( 'mE', 'pending' ), $rd_has( 'mE', 'enrolled', 'recTESTSCHOOL0001' ), $rd_has( '', 'enrolled' ) ),
);
$GLOBALS['places_said']  = array( 11 => '2', 13 => '0', 14 => '9' );
$GLOBALS['blocked']      = array( 21 => array( '2026-12-02', '2026-12-01', '2026-12-24' ), 24 => array( '2026-12-01' ) );
$GLOBALS['sponsorship']  = array( 'mB' => array( 'sponsored' => true ), 'mC' => array( 'sponsored' => false ), 'mD' => array( 'sponsored' => true ) );
$rd_app                  = static function ( $state, $shows = false ) { $post = new WP_Post(); $post->state = $state; $post->shows = $shows; return $post; };
$GLOBALS['applications'] = array( $rd_app( 'new' ), $rd_app( 'held' ), $rd_app( 'selected' ), $rd_app( 'selected', true ), $rd_app( 'selected' ), $rd_app( 'active', true ), $rd_app( 'declined' ) );
$GLOBALS['primed']       = array();
WPCPM_People::$on        = true;
$rd = WPCPM_Cohort_Timeline::read();
ck( 'read(): every active mentor, those with no account and the Administrators among them, and no inactive one: what each said, the students they have now, the days away and whether they are sponsored', $rd['mentors'], array(
	array( 'places' => 2, 'now' => 2, 'away' => array( array( 'first' => '2026-12-01', 'last' => '2026-12-02' ), array( 'first' => '2026-12-24', 'last' => '2026-12-24' ) ), 'sponsored' => false ),
	array( 'places' => null, 'now' => 1, 'away' => array(), 'sponsored' => true ),
	array( 'places' => 0, 'now' => 0, 'away' => array(), 'sponsored' => false ),
	array( 'places' => null, 'now' => 0, 'away' => array(), 'sponsored' => false ),
) );
ck( 'read(): the records and the accounts of the active ones are fetched in one go each, before they are read', $GLOBALS['primed'], array( array( 'posts', array( 11, 12, 13, 15 ) ), array( 'users', array( 21, 22, 25 ) ) ) );
ck( 'read(): the date is the oldest list\'s with students on it: neither an empty list\'s nor a test institution\'s', $rd['read'], 2000 );
$GLOBALS['opts']['wpcpm_roster_recSCHOOLEXAMPLEA']['rows'] = array();
$GLOBALS['opts']['wpcpm_roster_recSCHOOLEXAMPLEB']['rows'] = array();
ck( 'read(): while no list holds a student it is the oldest of them all, so the page does not say that nothing was read', WPCPM_Cohort_Timeline::read()['read'], 1000 );
$GLOBALS['opts']['wpcpm_roster_recSCHOOLEXAMPLEA']['rows'] = array( $rd_row( 'recSTUDENT0000001', 'In Sensei' ), $rd_row( 'recSTUDENT0000002', 'Pending graduation' ) );
$GLOBALS['opts']['wpcpm_roster_recSCHOOLEXAMPLEB']['rows'] = array( $rd_row( 'recSTUDENT0000003', 'Paused' ) );
$rd_report = WPCPM_Cohort_Timeline::report();
ck( 'report(): the four mentors, 2 and 0 and twice the setting\'s 4, for the two students who need a place; the one who waits for graduation is apart', array( $rd_report['mentors'], $rd_report['places'], $rd_report['months'][0]['total'], $rd_report['summary']['graduating'], $rd_report['summary']['free'], $rd_report['summary']['full'], $rd_report['summary']['sponsored'], $rd_report['summary']['unsaid'], $rd_report['read'] ), array( 4, 10, 2, 1, 7, 2, 1, 2, 2000 ) );
ck( 'report(): the mentors on the way: who takes the course, whose course shows as completed, and the applications that wait for a decision', $rd_report['coming'], array( 'course' => 3, 'done' => 1, 'waiting' => 2 ) );

// While the copies hold the record: the accounts' own lists, and no number from anybody.
WPCPM_People::$on          = false;
$GLOBALS['copied_mentors'] = array( $rd_mentor( 'recMENTOR00000001', 0, 21 ), $rd_mentor( 'recMENTOR00000002', 0, 22, 'inactive' ) );
$GLOBALS['mentees']        = array( 21 => array( array( 'status' => 'In Sensei', 'is_past' => false, 'institution' => 'Example A' ), array( 'status' => 'Pending graduation', 'is_past' => false, 'institution' => 'Example A' ), array( 'status' => 'Graduate', 'is_past' => true, 'institution' => 'Example A' ), array( 'status' => 'In Sensei', 'is_past' => false, 'institution' => 'Example Test' ) ) );
$GLOBALS['places_said'][0] = '7';
ck( 'read(), while the copies hold the record: the active mentors\' accounts, the students on each one\'s list by the same rules, and no number', WPCPM_Cohort_Timeline::read()['mentors'], array( array( 'places' => null, 'now' => 1, 'away' => array( array( 'first' => '2026-12-01', 'last' => '2026-12-02' ), array( 'first' => '2026-12-24', 'last' => '2026-12-24' ) ), 'sponsored' => false ) ) );

// The inventory (UI shared parts, Task 17b; bin/stubs/parts-inventory.php): every old class this suite's drawings on
// the Administrator Dashboard's parts print inside the switch's root is one the inventory names, and no other.
ck( 'the inventory: the old classes printed inside the parts are exactly the ones named in bin/stubs/parts-inventory.php', parts_inventory_found(), parts_inventory_pinned( 'cohort-timeline' ) );
echo "\n" . ( $fail ? "$fail FAILED" : 'ALL PASS' ) . "\n";
exit( $fail ? 1 : 0 );
