<?php
/**
 * WPCPM_Program_Stats: the stats page's figures, counted from the record.
 *
 * What each block pins, and why:
 *
 * - **The figures.** One record of made-up students at made-up schools, against every figure of the
 *   scale, growth, field of study, produce and outcomes sections, by the rules of section 6 of the design.
 * - **Nothing about a person.** The serialized answer is searched for an address, a name, a username and a key.
 * - **Repeat schools.** Two school records that are one school count as one through the alias.
 * - **The map.** One marker a city from the confirmed schools that are not tests, the unknown city named, the
 *   key a city is found under, the shipped list and its filter, and school rows of the wrong types.
 * - **Nothing to count, and fields of the wrong types.** Zeros and nulls, nothing divided by zero, and an
 *   enrollment counted only where no date or answer is needed.
 * - **The answer.** On a stand-in site: `copies` and nothing read while the site runs on Airtable's copies; on the
 *   record one query, the figures kept an hour, test schools left out whether or not an enrollment holds them, the
 *   published shares and the alias filter handed to `build()`, no notice on a record of the wrong shape, and one
 *   filter hooked. The partner schools, which the partner places feed lists, are the map's.
 * - **Objects where a record holds arrays.** Meta comes back as it was stored, so a part of a record can be an
 *   object. Through `answer()` and `build()` alike, each is counted as the same record with that part empty.
 * - **What the read keeps.** Of each enrollment only what `build()` reads: no name, address, username or typed link.
 * - **A read that fails.** A throwing filter, count or store, or posts found and not one read: `unavailable`, nothing
 *   kept, and one count a request whatever its outcome.
 * - **The log line.** The throwable's class, its file's base name and its line, never its message, at most one an
 *   hour; the real `WPCPM_Ceiling`, on a clock of the suite's.
 * - **What is not usable.** A rating outside 1 to 5, a context key missing or of the wrong type, a school row, an
 *   alias or a record that is not one; aliases folded as names are; two keys on one pair of coordinates.
 *
 * `build()` is a pure function, so the blocks about it stand up no WordPress; the last block stands up the site
 * `answer()` reads, as `bin/test-graduates.php` does.
 *
 * Run from the plugin root:  php bin/test-program-stats.php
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
	if ( ! empty( $GLOBALS['remove_accents_throws'] ) ) {
		throw new RuntimeException( 'the stand-in count broke' );
	}
	return strtr( $text, array( 'ñ' => 'n' ) );
}

// A filter is what a check puts in $filters under its name.
$filters = array();
function apply_filters( $hook, $value ) {
	global $filters;
	return isset( $filters[ $hook ] ) ? $filters[ $hook ]( $value ) : $value;
}

require dirname( __DIR__ ) . '/includes/modules/class-wpcpm-institution-agreement.php';
require dirname( __DIR__ ) . '/includes/modules/class-wpcpm-program-stats.php';
// What a school is part of (`WPCPM_Institution_Groups`): the pure count reads it from the rows it is handed.
require_once dirname( __DIR__ ) . '/includes/class-wpcpm-airtable.php';
require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-mentors-sync.php';
require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-institutions-index.php';
require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-institution-groups.php';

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

$now = gmmktime( 12, 0, 0, 12, 23, 2026 ); // This month is 2026-12, this quarter 2026 Q4.

function enr( array $over = array() ) {
	static $n = 0;
	++$n;
	return array_merge(
		array(
			'key' => 'k' . $n, 'removed' => false, 'state' => 'enrolled', 'institution' => 'recA',
			'name' => 'Student ' . $n, 'email' => 's' . $n . '@example.test', 'username' => 'student' . $n,
			'start' => '2026-09-01', 'end' => '', 'answers' => array(), 'registration' => array(),
			'graduation' => array(), 'feedback' => array(),
		),
		$over
	);
}
$tech = array( 'Your field of study' => 'Technology & Engineering' );
$f3   = static function ( $impact, $recommend, $keep ) {
	return array( 'f3' => array( 'answers' => array(
		'F3 - How impactful do you feel your contributions were?' => $impact,
		'F3 - How likely are you to recommend WP Credits to another student?' => $recommend,
		'F3 - How likely are you to keep contributing to WordPress?' => $keep,
	) ) );
};

$records = array(
	enr( array( 'registration' => $tech, 'answers' => array( 'Post Reflection: Your First Contribution' => 'Text', 'Personal Website URL' => 'https://example.test', 'Main Contribution Team' => 'Core, Docs' ) ) ),
	enr( array( 'state' => 'paused', 'start' => '2026-02-10', 'registration' => $tech, 'answers' => array( 'Main Contribution Team' => 'Docs , Polyglots' ) ) ),
	enr( array( 'state' => 'pending', 'institution' => 'recB', 'start' => '2026-12-01', 'feedback' => $f3( '5', 'Likely', 'Unlikely' ) ) ),
	enr( array( 'state' => 'graduated', 'start' => '2025-09-15', 'graduation' => array( 'date' => '2026-04-20' ), 'registration' => array( 'Your field of study' => 'Design & Creative Media' ), 'feedback' => $f3( 4, '', '' ), 'answers' => array( 'Post Reflection: Your First Contribution' => 'Text' ) ) ),
	enr( array( 'state' => 'graduated', 'institution' => 'recB', 'start' => '2025-10-01', 'end' => '2026-05-30', 'registration' => $tech, 'answers' => array( 'Personal Website URL' => 'https://example.test' ) ) ),
	enr( array( 'state' => 'graduated', 'start' => '2026-02-01', 'registration' => $tech ) ),
	enr( array( 'state' => 'dropped_out', 'start' => '2026-09-20', 'answers' => array( 'Post Reflection: Your First Contribution' => 'Text' ) ) ),
	enr( array( 'state' => 'failed', 'institution' => 'recB', 'start' => '2026-03-03' ) ),
	enr( array( 'state' => 'registered', 'start' => '2027-01-10' ) ),
	enr( array( 'state' => 'not_moving_forward', 'answers' => array( 'Personal Website URL' => 'https://example.test' ) ) ),
	enr( array( 'state' => 'spam', 'answers' => array( 'Post Reflection: Your First Contribution' => 'Text' ) ) ),
	enr( array( 'institution' => 'recD' ) ),                 // A test school.
	enr( array( 'start' => '2027-01-15' ) ),                 // A month that has not come.
	enr( array( 'institution' => 'recB', 'start' => '' ) ),  // No start date.
	enr( array( 'removed' => true ) ),
	enr( array( 'institution' => 'recF', 'start' => '2025-11-05' ) ),
	enr( array( 'institution' => 'recG', 'start' => '2026-05-05' ) ),
	enr( array( 'institution' => '', 'start' => '2026-10-10', 'registration' => array( 'Your field of study' => 'Rare Studies' ) ) ),
	enr( array( 'start' => '2026-13-45' ) ),                 // Not a date.
	enr( array( 'institution' => 'recC', 'start' => '2026-07-07', 'registration' => $tech ) ),
	enr( array( 'institution' => 'recE', 'start' => '2026-10-20', 'name' => 'Erased', 'email' => '', 'username' => '' ) ), // Erased: still a student.
);
for ( $i = 0; $i < 6; $i++ ) {
	$records[] = enr( array( 'start' => '2026-11-01', 'registration' => $tech ) );
}

$confirmed = WPCPM_Institution_Agreement::STAGE_CONFIRMED;
$context   = array(
	'now'          => $now,
	'schools'      => array(
		'recA' => array( 'name' => 'Example University', 'stage' => $confirmed, 'country_name' => 'Spain', 'city' => 'Madrid' ),
		'recB' => array( 'name' => 'Sample College', 'stage' => $confirmed, 'country_name' => 'Spain', 'city' => 'MADRID, ES' ),
		'recC' => array( 'name' => 'Demo Institute', 'stage' => $confirmed, 'country_name' => 'Japan', 'city' => 'Nowhere' ),
		'recD' => array( 'name' => 'Test School', 'stage' => $confirmed, 'country_name' => 'Brazil', 'city' => 'Recife' ),
		'recE' => array( 'name' => 'Draft Academy', 'stage' => 'In talks', 'country_name' => 'Kenya', 'city' => 'Nairobi' ),
		'recF' => array( 'name' => 'Sample Ingenuity', 'stage' => $confirmed, 'country_name' => 'United States', 'city' => 'Albuquerque' ),
		'recG' => array( 'name' => 'Sample Community College', 'stage' => $confirmed, 'country_name' => 'United States', 'city' => 'Albuquerque' ),
	),
	'test_schools' => array( 'recD' => true ),
	'published'    => array( 'read' => $now, 'figures' => array( 'graduation' => array( 'share' => 75, 'count' => 3, 'n' => 4 ), 'keep' => array( 'share' => 82, 'count' => 41, 'n' => 50 ) ) ),
	'coords'       => array(),
	'aliases'      => array( 'sample ingenuity' => 'sample community college' ),
);
$got = WPCPM_Program_Stats::build( $records, $context );

// 20 dated and begun, the one with no start date and the one whose start is not a date; not the one of January.
ck( 'scale: in the program, joined, countries', $got['scale'], array( 'in_program' => 16, 'joined' => 21, 'countries' => 3 ) );
ck( 'growth: every month from the first to this one', $got['growth']['months'], array( '2025-09', '2025-10', '2025-11', '2025-12', '2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12' ) );
ck( 'growth: joined', $got['growth']['joined'], array( 1, 1, 1, 0, 0, 2, 1, 0, 1, 0, 1, 0, 2, 2, 6, 1 ) );
ck( 'growth: cumulative ends on the joined card, less the two in no month', $got['growth']['cumulative'], array( 1, 2, 3, 3, 3, 5, 6, 6, 7, 7, 8, 8, 10, 12, 18, 19 ) );
ck( 'growth: graduated by the graduation date, else the end date, else no month', $got['growth']['graduated'], array( 0, 0, 0, 0, 0, 0, 0, 1, 1, 0, 0, 0, 0, 0, 0, 0 ) );
ck( 'field of study: largest first, a group under five folded into Unspecified', $got['field_of_study'], array(
	array( 'name' => 'Technology & Engineering', 'students' => 11, 'in_program' => 9, 'graduated' => 2 ),
	array( 'name' => 'Unspecified', 'students' => 10, 'in_program' => 7, 'graduated' => 1 ),
) );
ck( 'field of study: its students are the joined card\'s, those who left included', array_sum( array_column( $got['field_of_study'], 'students' ) ), $got['scale']['joined'] );
ck( 'produce: any counted state; one address is one site; the teams string split at its commas', $got['produce'], array( 'first_contributions' => 3, 'sites' => 1, 'teams' => 3 ) );
ck( 'outcomes', $got['outcomes'], array( 'graduates' => 3, 'graduated_pct' => 75, 'impact' => 4.5, 'recommend_pct' => null, 'keep_pct' => 82, 'repeat_pct' => 75, 'repeat_total' => 4 ) );
ck( 'built is the clock it was handed', $got['built'], $now );
ck( 'nothing about a person leaves', preg_match( '/@|Student \d|student\d|"k\d+"/', (string) wp_json_encode( $got ) ), 0 );

// Without the alias the two school records are two schools with one quarter each.
$plain = WPCPM_Program_Stats::build( $records, array( 'aliases' => array() ) + $context );
ck( 'repeat schools without the alias', array( $plain['outcomes']['repeat_pct'], $plain['outcomes']['repeat_total'] ), array( 40, 5 ) );

// ---- People, not enrollments ------------------------------------------------------------------
//
// One person can hold several enrollments: a second track after graduating, or a second try. The page says
// "students", so each is counted once, in the month they first joined.
$text   = array( 'Post Reflection: Your First Contribution' => 'Text' );
$design = array( 'Your field of study' => 'Design & Creative Media' );
$people = static function ( array $records ) use ( $context ) {
	$got = WPCPM_Program_Stats::build( $records, $context );
	return array( $got['scale']['in_program'], $got['scale']['joined'], $got['outcomes']['graduates'], array_sum( array_column( $got['field_of_study'], 'students' ) ), array_sum( $got['growth']['joined'] ), array_sum( $got['growth']['graduated'] ), $got['produce']['first_contributions'] );
};
$again  = array(
	enr( array( 'person' => 7, 'state' => 'graduated', 'start' => '2026-02-01', 'end' => '2026-04-20', 'registration' => $tech, 'answers' => $text ) ),
	enr( array( 'person' => 7, 'start' => '2026-09-01', 'registration' => $tech, 'answers' => $text ) ),
);
ck( 'a graduate on a second track is one student: in the program, joined, a graduate, once in the ring', $people( $again ), array( 1, 1, 1, 1, 1, 1, 1 ) );
$twice = WPCPM_Program_Stats::build( $again, $context );
ck( 'and joined in the month of the first start, whichever enrollment is read first', array( $twice['growth']['months'][0], $twice['growth']['joined'][0], WPCPM_Program_Stats::build( array_reverse( $again ), $context )['growth'] ), array( '2026-02', 1, $twice['growth'] ) );
ck( 'one who stopped and joined again is one student', $people( array( enr( array( 'person' => 7, 'state' => 'dropped_out' ) ), enr( array( 'person' => 7 ) ) ) ), array( 1, 1, 0, 1, 1, 0, 0 ) );
ck( 'one who graduated on two tracks is one graduate, in the month of the first', $people( array( enr( array( 'person' => 7, 'state' => 'graduated', 'end' => '2026-06-20' ) ), enr( array( 'person' => 7, 'state' => 'graduated', 'end' => '2026-04-20' ) ) ) ), array( 0, 1, 1, 1, 1, 1, 0 ) );
$two_ends = array( enr( array( 'person' => 7, 'state' => 'graduated', 'end' => '2026-06-20' ) ), enr( array( 'person' => 7, 'state' => 'graduated', 'end' => '2026-04-20' ) ) );
$first_of = static function ( array $records ) use ( $context ) {
	$growth = WPCPM_Program_Stats::build( $records, $context )['growth'];
	return array_keys( array_filter( array_combine( $growth['months'], $growth['graduated'] ) ) );
};
ck( 'that month is the first graduation, whichever enrollment is read first', array( $first_of( $two_ends ), $first_of( array_reverse( $two_ends ) ) ), array( array( '2026-04' ), array( '2026-04' ) ) );
ck( 'one who left one track and is on another is in the program, whichever is read first', array( $people( array( enr( array( 'person' => 7, 'state' => 'enrolled' ) ), enr( array( 'person' => 7, 'state' => 'dropped_out' ) ) ) )[0], $people( array( enr( array( 'person' => 7, 'state' => 'dropped_out' ) ), enr( array( 'person' => 7, 'state' => 'enrolled' ) ) ) )[0] ), array( 1, 1 ) );
ck( 'two people are two, and an enrollment with no person named is a person of its own', $people( array( enr( array( 'person' => 7 ) ), enr( array( 'person' => 8 ) ), enr(), enr() ) ), array( 4, 4, 0, 4, 4, 0, 0 ) );
$fields_of = static function ( array $records ) use ( $context, $tech ) {
	// Five more in each field, so that no group is folded.
	for ( $i = 0; $i < 5; $i++ ) {
		$records[] = enr( array( 'registration' => $tech ) );
		$records[] = enr( array( 'registration' => array( 'Your field of study' => 'Design & Creative Media' ) ) );
	}
	return array_column( WPCPM_Program_Stats::build( $records, $context )['field_of_study'], 'students', 'name' );
};
$moved = array( enr( array( 'person' => 7, 'start' => '2026-02-01', 'registration' => $tech ) ), enr( array( 'person' => 7, 'start' => '2026-09-01', 'registration' => $design ) ), enr( array( 'person' => 7, 'start' => '2026-10-01' ) ) );
$tied = array(
	enr( array( 'person' => 9, 'start' => '2026-05-01', 'registration' => $tech ) ),
	enr( array( 'person' => 9, 'start' => '2026-05-01', 'registration' => array( 'Your field of study' => 'Design & Creative Media' ) ) ),
);
foreach ( array( $tech, array( 'Your field of study' => 'Design & Creative Media' ) ) as $k => $told ) {
	for ( $i = 0; $i < 5; $i++ ) {
		$tied[] = enr( array( 'person' => 20 + 10 * $k + $i, 'registration' => $told ) );
	}
}
ck( 'two answers of one day: the enrollment made later', array_column( WPCPM_Program_Stats::build( $tied, $context )['field_of_study'], 'students', 'name' ), array( 'Design & Creative Media' => 6, 'Technology & Engineering' => 5 ) );
ck( 'the field of study is the latest one the person gave', array( $fields_of( $moved ), $fields_of( array_reverse( $moved ) ) ), array( array( 'Design & Creative Media' => 6, 'Technology & Engineering' => 5 ), array( 'Design & Creative Media' => 6, 'Technology & Engineering' => 5 ) ) );

// ---- Only those who have started ---------------------------------------------------------------
ck( 'a start later than today is not in the program yet and has not joined, whatever the month', $people( array( enr( array( 'start' => '2026-12-24' ) ), enr( array( 'start' => '2027-01-11', 'state' => 'pending' ) ) ) ), array( 0, 0, 0, 0, 0, 0, 0 ) );
ck( 'a start today has joined', $people( array( enr( array( 'start' => '2026-12-23' ) ) ) ), array( 1, 1, 0, 1, 1, 0, 0 ) );
ck( 'no start date: in the program and joined, as the state says, and in no month', $people( array( enr( array( 'start' => '' ) ) ) ), array( 1, 1, 0, 1, 0, 0, 0 ) );
ck( 'a graduate has joined, whatever the start date says', $people( array( enr( array( 'state' => 'graduated', 'start' => '2027-02-01', 'end' => '2026-12-01' ) ) ) ), array( 0, 1, 1, 1, 0, 1, 0 ) );
ck( 'one track running and another that starts later is one student in the program', $people( array( enr( array( 'person' => 7 ) ), enr( array( 'person' => 7, 'start' => '2027-01-11' ) ) ) ), array( 1, 1, 0, 1, 1, 0, 0 ) );
ck( 'registered, not moving forward and spam have not joined', $people( array( enr( array( 'state' => 'registered' ) ), enr( array( 'state' => 'not_moving_forward' ) ), enr( array( 'state' => 'spam' ) ) ) ), array( 0, 0, 0, 0, 0, 0, 0 ) );

// ---- What counts as a contribution and as a website --------------------------------------------
$made = static function ( array $answers, $column ) use ( $context ) {
	$records = array();
	foreach ( $answers as $answer ) {
		$records[] = enr( array( 'answers' => array( $column => $answer ) ) );
	}
	return WPCPM_Program_Stats::build( $records, $context )['produce'];
};
ck( 'a first contribution is told in words, in any script: a number or a stroke is no answer', $made( array( 'Text', '100', '/', ' ', 'Переклад', array( 'A', 'B' ), array( '1' ) ), 'Post Reflection: Your First Contribution' )['first_contributions'], 3 );
$sites = static function ( array $answers ) use ( $made ) {
	return $made( $answers, 'Personal Website URL' )['sites'];
};
ck( 'one address however it is typed is one site', $sites( array( 'https://www.Example.test/', 'example.test', 'http://example.test', ' https://example.test ', 'https://example.test/?p=1', 'example.test/#top' ) ), 1 );
ck( 'sites of one host are told apart by their path, and an admin address is its site', $sites( array( 'https://example.test/one', 'https://example.test/two/', 'https://example.test/two/wp-admin/index.php', 'https://a.example.test' ) ), 3 );
ck( 'an address inside other text is found', $sites( array( 'My site: https://one.example.test', '[https://two.example.test](https://two.example.test)' ) ), 2 );
ck( 'no address, an email address, a number and a list of nothing are no site', $sites( array( 'not yet', 'student@example.test', '2026.12', 'localhost', 'Not yet.Soon', array(), '' ) ), 0 );
ck( 'a profile or a shared document is no site the student made', $sites( array( 'https://profiles.wordpress.org/student-one/', 'https://www.linkedin.com/in/student-one', 'github.com/student-one', 'https://docs.google.com/document/d/1', 'https://es.linkedin.com/in/student-one', 'https://www.facebook.com/student-one' ) ), 0 );
ck( 'an address with an invisible character in it is that address', $sites( array( "https://example\xC2\xAD.test/", 'https://example.test', "\xE2\x80\x8Bexample.test" ) ), 1 );
ck( 'and counts when it is the only one', array( $sites( array( "https://example\xC2\xAD.test/" ) ), $sites( array( "\xE2\x80\x8Bexample.test" ) ) ), array( 1, 1 ) );
ck( 'a page whose name only begins like the admin address is a site of its own', $sites( array( 'https://example.test/', 'https://example.test/wp-admin-guide', 'https://example.test/wp-admin/post.php', 'https://example.test/wp-login.php?x=1' ) ), 2 );
$soon = static function ( $start ) use ( $context ) {
	$got = WPCPM_Program_Stats::build( array( enr( array( 'start' => '2026-09-01' ) ), enr( array( 'start' => $start, 'answers' => array( 'Main Contribution Team' => 'Core' ) ) ) ), $context );
	return array( $got['produce']['teams'], $got['outcomes']['repeat_pct'], $got['outcomes']['repeat_total'] );
};
ck( 'a student who starts next week brings no team yet, and the school no second cohort; from the day itself both', array( $soon( '2026-12-30' ), $soon( '2026-12-23' ) ), array( array( 0, 0, 1 ), array( 1, 100, 1 ) ) );
ck( 'an address in letters of another script is one', $sites( array( 'https://приклад.test', 'приклад.test' ) ), 1 );
ck( 'a site hosted by GitHub or WordPress.com is one', $sites( array( 'https://student-one.github.io', 'https://student-one.wordpress.com' ) ), 2 );

// Review focus 1, 3 and 5.
$bare = WPCPM_Program_Stats::build( array(), array( 'published' => array(), 'schools' => array() ) + $context );
ck( 'an empty record: zeros and nulls, no month', array( $bare['scale'], $bare['growth']['months'], $bare['field_of_study'], $bare['outcomes'] ), array(
	array( 'in_program' => 0, 'joined' => 0, 'countries' => 0 ),
	array(),
	array(),
	array( 'graduates' => 0, 'graduated_pct' => null, 'impact' => null, 'recommend_pct' => null, 'keep_pct' => null, 'repeat_pct' => null, 'repeat_total' => 0 ),
) );
$odd = WPCPM_Program_Stats::build(
	array(
		enr( array( 'start' => 20260901, 'end' => array(), 'answers' => 'none', 'registration' => null, 'graduation' => 'soon', 'feedback' => 'x' ) ),
		enr( array( 'state' => array( 'enrolled' ) ) ),
	),
	$context
);
ck(
	'fields of the wrong types: counted where no date or answer is needed, and nowhere else',
	array( $odd['scale']['in_program'], $odd['scale']['joined'], $odd['growth']['months'], $odd['field_of_study'], $odd['produce'] ),
	array( 1, 1, array(), array( array( 'name' => 'Unspecified', 'students' => 1, 'in_program' => 1, 'graduated' => 0 ) ), array( 'first_contributions' => 0, 'sites' => 0, 'teams' => 0 ) )
);

// A year before 2000 is a typing slip, not a date: it must not stretch the chart back to it.
$slip = WPCPM_Program_Stats::build( array_merge( $records, array( enr( array( 'start' => '0225-03-01' ) ) ) ), $context );
ck(
	'a start before 2000 is no date: the same months and last cumulative, and one more on the card',
	array( $slip['growth']['months'], $slip['scale']['joined'], end( $slip['growth']['cumulative'] ) ),
	array( $got['growth']['months'], $got['scale']['joined'] + 1, end( $got['growth']['cumulative'] ) )
);
$slip = WPCPM_Program_Stats::build( array_merge( $records, array( enr( array( 'state' => 'graduated', 'start' => '', 'graduation' => array( 'date' => '1026-05-01' ) ) ) ) ), $context );
ck(
	'a graduation date before 2000 is no date: no earlier month and no graduate added to the chart',
	array( $slip['growth']['months'], $slip['growth']['graduated'] ),
	array( $got['growth']['months'], $got['growth']['graduated'] )
);

// The map: the confirmed schools that are not tests, one marker a city.
$context['coords'] = array(
	'madrid|spain'              => array( 'city' => 'Madrid', 'lat' => 40.4168, 'lng' => -3.7038 ),
	'albuquerque|united states' => array( 'city' => 'Albuquerque', 'lat' => 35.0841, 'lng' => -106.651 ),
	'recife|brazil'             => array( 'city' => 'Recife', 'lat' => -8.0476, 'lng' => -34.877 ),
	'nairobi|kenya'             => array( 'city' => 'Nairobi', 'lat' => -1.2921, 'lng' => 36.8219 ),
);
$map = WPCPM_Program_Stats::build( $records, $context )['map'];
ck( 'map: one marker a city, two spellings of a city one marker; a test school and an unconfirmed one on none', $map['markers'], array(
	array( 'city' => 'Madrid', 'country' => 'Spain', 'lat' => 40.4168, 'lng' => -3.7038, 'institutions' => array( 'Example University', 'Sample College' ) ),
	array( 'city' => 'Albuquerque', 'country' => 'United States', 'lat' => 35.0841, 'lng' => -106.651, 'institutions' => array( 'Sample Ingenuity', 'Sample Community College' ) ),
) );
ck( 'map: a city the list does not know is named', $map['skipped'], array( 'Nowhere, Japan' ) );
ck( 'map: no coordinates handed over, two empty lists', WPCPM_Program_Stats::build( $records, array_diff_key( $context, array( 'coords' => true ) ) )['map'], array( 'markers' => array(), 'skipped' => array() ) );

// School rows with a part missing or of the wrong type, and coordinates that are not numbers.
$school = static function ( $name, $city, $country = 'Spain' ) use ( $confirmed ) {
	return array( 'name' => $name, 'stage' => $confirmed, 'country_name' => $country, 'city' => $city );
};
$map    = WPCPM_Program_Stats::build(
	array(),
	array(
		'schools' => array(
			'rec1' => $school( 'Example University', 'Madrid' ),
			'rec2' => $school( 'Example University', 'Madrid' ),  // The same name twice: listed once.
			'rec3' => $school( '', 'Madrid' ),                    // No name: nothing to show, nothing to fix on the map.
			'rec4' => $school( array( 'x' ), 'Madrid' ),
			'rec5' => $school( 'Sample College', '' ),
			'rec6' => $school( 'Demo Institute', 12 ),            // Not a string: the same as no city.
			'rec7' => $school( 'Draft Academy', 'Seville' ),      // Coordinates that are not numbers.
			'rec8' => $school( 'Test School', 'Bilbao', null ),
		),
		'coords'  => array(
			'madrid|spain'  => array( 'city' => 'Madrid', 'lat' => '40.4168', 'lng' => '-3.7038' ),
			'seville|spain' => array( 'city' => 'Seville', 'lat' => 'north', 'lng' => -5.98 ),
		),
	) + $context
)['map'];
ck( 'map: school rows and coordinates of the wrong types', $map, array(
	'markers' => array( array( 'city' => 'Madrid', 'country' => 'Spain', 'lat' => 40.4168, 'lng' => -3.7038, 'institutions' => array( 'Example University' ) ) ),
	'skipped' => array( '(no city), Spain', 'Seville, Spain', 'Bilbao, (no country)' ),
) );

// Departments: every count is by institution. Three institutions and a college that stands alone, in eight records.
$part = static function ( $name, $city, $stage, $part_of = '', $more = array() ) {
	return array_merge( WPCPM_Institutions_Index::empty_row(), array( 'name' => $name, 'stage' => $stage, 'country_name' => 'Exampleland', 'city' => $city, 'part_of' => $part_of ), $more );
};
$parts   = array(
	'recEXA00000000010' => $part( 'Example College', 'Zero', $confirmed ),
	'recEXA00000000011' => $part( 'Example City College, Arts', 'One', $confirmed, 'name:Example City College' ),
	'recEXA00000000012' => $part( 'Example City College, Science', 'One', $confirmed, 'name:example  CITY college' ),
	'recEXA00000000013' => $part( 'Example North University', 'Two', $confirmed ),
	'recEXA00000000014' => $part( 'Example North University, Law', 'Three', $confirmed, 'recEXA00000000013' ),
	'recEXA00000000015' => $part( 'Example Test Department', 'Four', $confirmed, 'recEXA00000000013' ),
	'recEXA00000000016' => $part( 'Example West Institute, Test', 'Five', $confirmed, 'name:Example West Institute' ),
	'recEXA00000000017' => $part( 'Example West Institute, Talks', 'Five', 'Info Sent', 'name:Example West Institute' ),
);
$spots   = array();
foreach ( array( 'Zero', 'One', 'Two', 'Three', 'Four', 'Five' ) as $n => $city ) {
	$spots[ strtolower( $city ) . '|exampleland' ] = array( 'city' => $city, 'lat' => (float) $n, 'lng' => (float) $n );
}
$grouped = array(
	'now'          => $now,
	'schools'      => $parts,
	'test_schools' => array( 'recEXA00000000015' => true, 'recEXA00000000016' => true ),
	'coords'       => $spots,
	'aliases'      => array(),
);
$at      = static function ( $school, $start ) {
	return enr( array( 'institution' => $school, 'start' => $start ) );
};
$cohorts = array(
	$at( 'recEXA00000000010', '2026-03-01' ),
	$at( 'recEXA00000000011', '2026-03-01' ),
	$at( 'recEXA00000000012', '2026-09-01' ),
	$at( 'recEXA00000000013', '2026-03-01' ),
	$at( 'recEXA00000000014', '2026-06-01' ),
	$at( 'recEXA00000000015', '2025-03-01' ), // At a test record: counted nowhere.
	$at( 'recEXA00000000016', '2025-03-01' ),
);
$by_inst = WPCPM_Program_Stats::build( $cohorts, $grouped );
ck(
	'departments: a marker names the institution, once a city; an institution in two cities is on both; a test department adds no marker and no name',
	array_column( $by_inst['map']['markers'], 'institutions', 'city' ),
	array( 'Zero' => array( 'Example College' ), 'One' => array( 'Example City College' ), 'Two' => array( 'Example North University' ), 'Three' => array( 'Example North University' ) )
);
ck( 'departments: an institution whose only confirmed record is a test is in no answer', array( false === strpos( wp_json_encode( $by_inst ), 'West' ), $by_inst['map']['skipped'] ), array( true, array() ) );
ck( 'departments: the schools with more than one cohort are counted by institution: three, two of them with two quarters', array( $by_inst['outcomes']['repeat_total'], $by_inst['outcomes']['repeat_pct'] ), array( 3, 67 ) );
ck( 'departments: the countries and the students are as before', array( $by_inst['scale']['countries'], $by_inst['scale']['joined'] ), array( 1, 5 ) );
$alone = $grouped;
foreach ( $alone['schools'] as $id => $row ) {
	$alone['schools'][ $id ]['part_of'] = '';
}
$by_rec = WPCPM_Program_Stats::build( $cohorts, $alone );
ck( 'departments: with nothing part of anything the same records count one by one', array( $by_rec['outcomes']['repeat_total'], $by_rec['outcomes']['repeat_pct'], array_column( $by_rec['map']['markers'], 'institutions', 'city' )['One'] ), array( 5, 0, array( 'Example City College, Arts', 'Example City College, Science' ) ) );
$odd = $grouped;
$odd['schools']['recEXA00000000014']['part_of'] = 'recZZZZZZZZZZZZZZ';   // A record the site does not hold.
$odd['schools']['recEXA00000000011']['part_of'] = 'recEXA00000000011';   // Itself.
$odd['schools']['recEXA00000000012']['part_of'] = array( 'x' );          // Not text.
$by_odd = WPCPM_Program_Stats::build( $cohorts, $odd );
ck( 'departments: a stored value that makes no sense reads as standing alone', array( array_column( $by_odd['map']['markers'], 'institutions', 'city' )['Three'], array_column( $by_odd['map']['markers'], 'institutions', 'city' )['One'], $by_odd['outcomes']['repeat_total'] ), array( array( 'Example North University, Law' ), array( 'Example City College, Arts', 'Example City College, Science' ), 5 ) );
$named = $grouped;
$named['schools']['recEXA00000000018'] = $part( 'EXAMPLE NORTH UNIVERSITY', 'Two', $confirmed );
$named['aliases']                      = array( 'example college' => 'example city college' );
$by_name = WPCPM_Program_Stats::build( array_merge( $cohorts, array( $at( 'recEXA00000000018', '2026-09-01' ) ) ), $named );
ck( 'departments: the name list still joins by name, an institution\'s name as any other: a second record of the same name, and an alias onto a kept name', array( $by_name['outcomes']['repeat_total'], $by_name['outcomes']['repeat_pct'] ), array( 2, 100 ) );

ck( 'city key: lower case, no accents, nothing after a comma', WPCPM_Program_Stats::city_key( 'A Coruña, Galicia', ' Spain ' ), 'a coruna|spain' );
ck( 'city key: nothing without both parts', array( WPCPM_Program_Stats::city_key( '', 'Spain' ), WPCPM_Program_Stats::city_key( 'Madrid', null ) ), array( '', '' ) );
$listed = WPCPM_Program_Stats::coords();
$placed = array_filter( $listed, static function ( $p ) { return isset( $p['lat'], $p['lng'] ) && is_numeric( $p['lat'] ) && is_numeric( $p['lng'] ); } );
ck( 'the shipped list holds 64 cities, each with a latitude and a longitude', array( count( $listed ), count( $placed ) ), array( 64, 64 ) );

$filters['wpcpm_program_stats_city_coords'] = static function ( $coords ) {
	return $coords + array( 'nowhere|japan' => array( 'city' => 'Nowhere', 'lat' => 1, 'lng' => 2 ) );
};
ck( 'the shipped list goes through its filter', array( count( WPCPM_Program_Stats::coords() ), isset( WPCPM_Program_Stats::coords()['nowhere|japan'] ) ), array( 65, true ) );
$filters['wpcpm_program_stats_city_coords'] = static function () {
	return 'not a list';
};
ck( 'a filter that answers no list gives an empty one', WPCPM_Program_Stats::coords(), array() );

// ---- The answer, on a stand-in site ------------------------------------------------------------
//
// The stand-ins of bin/test-graduates.php, as far as answer() reaches them, with a transient store that keeps what
// it is given.

$GLOBALS['opts']              = array();
$GLOBALS['posts']             = array();
$GLOBALS['pmeta']             = array();
$GLOBALS['queries']           = array();
$GLOBALS['primed']            = array();
$GLOBALS['post_statuses']     = array();
$GLOBALS['hooked']            = array();
$GLOBALS['transients']        = array();
$GLOBALS['transient_seconds'] = array();
unset( $filters['wpcpm_program_stats_city_coords'] );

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
	if ( ! empty( $GLOBALS['add_option_throws'] ) ) {
		throw new RuntimeException( 'the stand-in options broke' );
	}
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
	if ( ! empty( $GLOBALS['transient_drops'] ) ) {
		return false; // A store that never holds a value.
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
	if ( ! empty( $GLOBALS['query_fails'] ) ) {
		$GLOBALS['wpdb']->last_error = 'the stand-in database went away';
		return array();
	}
	if ( ! empty( $GLOBALS['connection_lost'] ) ) {
		return array();
	}

	$out = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		// `query_lists_all`: posts removed after the query listed them, so their status no longer matches it.
		if ( $post->post_type === $args['post_type'] && ( ! empty( $GLOBALS['query_lists_all'] ) || in_array( $post->post_status, (array) $args['post_status'], true ) ) ) {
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

/** The published outcome figures: what a check puts in $GLOBALS['published']. */
class WPCPM_Outcome_Figures {
	public static function published() { return $GLOBALS['published']; }
}

require_once __DIR__ . '/stubs/compiled-seeds.php';
foreach ( array( 'class-wpcpm-ceiling', 'class-wpcpm-settings', 'class-wpcpm-airtable', 'modules/class-wpcpm-mentors-sync', 'modules/class-wpcpm-people-keys', 'modules/class-wpcpm-enrollment-states', 'modules/class-wpcpm-enrollments', 'modules/class-wpcpm-people', 'modules/class-wpcpm-sponsors-index', 'modules/class-wpcpm-institutions-index', 'modules/class-wpcpm-test-institutions', 'modules/class-wpcpm-institution-student-form' ) as $class_file ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/' . $class_file . '.php';
}
WPCPM_Enrollments::register_post_status();

// The ceiling's hours are cut by the suite's clock, so a check says when one turns.
$GLOBALS['clock'] = 1798027200;
WPCPM_Ceiling::for_tests( static function () {
	return $GLOBALS['clock'];
} );

function set_on_site( $on ) {
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array( 'people_on_site' => (bool) $on );
}

function sch( $n ) { return sprintf( 'recSCH%011d', $n ); }

/** An enrollment in the stand-in's tables, its key from its number; an empty key leaves a post `get()` refuses. */
function an_enrollment( $n, array $fields, $status = 'private' ) {
	$post              = new WP_Post();
	$post->ID          = 100 + $n;
	$post->post_type   = WPCPM_Enrollments::POST_TYPE;
	$post->post_status = $status;

	$GLOBALS['posts'][ $post->ID ] = $post;

	$fields += array(
		'key'      => sprintf( 'enrSTUDENT%07d', $n ),
		'name'     => 'Stand-in Student ' . $n,
		'email'    => 'standin' . $n . '@example.test',
		'username' => 'standin' . $n,
	);
	foreach ( $fields as $field => $value ) {
		$GLOBALS['pmeta'][ $post->ID ][ WPCPM_Enrollments::FIELDS[ $field ] ] = array( $value );
	}
}

$GLOBALS['published'] = array( 'read' => 1, 'figures' => array( 'graduation' => array( 'share' => 75, 'count' => 30, 'n' => 40 ) ) );

$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ] = array(
	'v'    => WPCPM_Institutions_Index::VERSION,
	'read' => 1,
	'rows' => array(
		sch( 1 ) => $school( 'Stand-in University', 'Madrid' ),
		sch( 2 ) => $school( 'Stand-in College', 'Nowhereville' ),
		sch( 3 ) => $school( 'TEST - Stand-in School', 'Krakow', 'Poland' ),
		sch( 4 ) => $school( 'TEST - Empty Stand-in', 'Kathmandu', 'Nepal' ), // No enrollment holds it.
		sch( 5 ) => 'not a row',
		sch( 6 ) => array( 'name' => 'Stand-in Odd', 'stage' => array( 'x' ), 'country_name' => 'Spain', 'city' => 'Madrid' ),
	),
);
// A test school the index no longer holds, remembered by the sync.
$GLOBALS['opts'][ WPCPM_Test_Institutions::OPTION ] = array( sch( 9 ) );

an_enrollment( 1, array( 'state' => 'enrolled', 'institution' => sch( 1 ), 'start' => '2026-01-05', 'answers' => array( 'Personal Website URL' => 'https://example.test' ) ) );
an_enrollment( 2, array( 'state' => 'graduated', 'institution' => sch( 2 ), 'start' => '2025-09-01', 'graduation' => array( 'date' => '2026-03-01' ) ) );
an_enrollment( 3, array( 'state' => 'spam', 'institution' => sch( 1 ), 'start' => '2026-01-05' ) );
an_enrollment( 4, array( 'state' => 'enrolled', 'institution' => sch( 1 ), 'start' => '2026-01-05' ), WPCPM_People_Keys::STATUS_REMOVED );
an_enrollment( 5, array( 'state' => 'enrolled', 'institution' => sch( 3 ), 'start' => '2026-01-05' ) );
an_enrollment( 6, array( 'state' => 'enrolled', 'institution' => sch( 9 ), 'start' => '2026-01-05' ) );
an_enrollment( 7, array( 'state' => 'enrolled', 'institution' => sch( 1 ), 'answers' => 'none', 'registration' => 'x', 'graduation' => 'soon', 'feedback' => 'y' ) );
an_enrollment( 8, array( 'state' => array( 'enrolled' ), 'institution' => array( 'x' ), 'start' => array() ) );
an_enrollment( 9, array( 'key' => '', 'state' => 'enrolled', 'institution' => sch( 1 ), 'start' => '2026-01-05' ) );

/** What the class remembers for one request, forgotten: the next call stands for another request. */
function new_request() {
	if ( ! property_exists( 'WPCPM_Program_Stats', 'answered' ) ) {
		return;
	}
	$answered = new ReflectionProperty( 'WPCPM_Program_Stats', 'answered' );
	if ( PHP_VERSION_ID < 80100 ) {
		$answered->setAccessible( true );
	}
	$answered->setValue( null, null );
}

$raised = array();
set_error_handler(
	static function ( $level, $message ) use ( &$raised ) {
		$raised[] = $message;
		return true;
	}
);

// Off: the copies.
set_on_site( false );
ck( 'off: the source and nothing else', WPCPM_Program_Stats::answer( null ), array( 'source' => 'copies' ) );
ck( 'off: no enrollment is read and nothing is cached', array( $GLOBALS['queries'], isset( $GLOBALS['transients'][ WPCPM_Program_Stats::TRANSIENT ] ) ), array( array(), false ) );

// On: the record.
set_on_site( true );
$answer = WPCPM_Program_Stats::answer( 'whatever was passed in' );
ck( 'on: the source, then the parts of the contract', array_keys( $answer ), array( 'source', 'built', 'scale', 'growth', 'map', 'field_of_study', 'produce', 'outcomes' ) );
ck( 'on: one query for the live enrollments, primed once', array( count( $GLOBALS['queries'] ), count( $GLOBALS['primed'] ) ), array( 1, 1 ) );
// A query WordPress keeps would answer a failed query's empty list again, and its error would be another query's.
ck( 'on: the query is not read from WordPress\'s kept queries, nor kept there', array_column( $GLOBALS['queries'], 'cache_results' ), array( false ) );
ck( 'on: with enrollments found, the connection is not asked after', $GLOBALS['wpdb']->checks, array() );
new_request();
ck( 'on: the second call within the hour reads nothing', array( WPCPM_Program_Stats::answer( null ), count( $GLOBALS['queries'] ) ), array( $answer, 1 ) );
ck( 'on: kept for one hour', $GLOBALS['transient_seconds'][ WPCPM_Program_Stats::TRANSIENT ], HOUR_IN_SECONDS );
ck( 'on: nothing about a person leaves', preg_match( '/@|"k\d+"|https?:/', (string) wp_json_encode( $answer ) ), 0 );
ck( 'on: no name, key or record ID of the stand-in site leaves', preg_match( '/Stand-in Student|standin\d|enrSTUDENT|recSCH/', (string) wp_json_encode( $answer ) ), 0 );
ck( 'on: a removed, a spam and a test school\'s enrollment are counted nowhere, and a post that is no enrollment is passed over', array( $answer['scale']['in_program'], $answer['scale']['joined'], $answer['outcomes']['graduates'] ), array( 2, 3, 1 ) );
ck( 'on: a marker for the confirmed school in a city of the shipped list, the unknown city named', array( array_column( $answer['map']['markers'], 'institutions' ), $answer['map']['skipped'] ), array( array( array( 'Stand-in University' ) ), array( 'Nowhereville, Spain' ) ) );
ck( 'on: a test school with no enrollment adds neither a marker nor a country', array( $answer['scale']['countries'], array_column( $answer['map']['markers'], 'city' ) ), array( 1, array( 'Madrid' ) ) );
ck( 'on: the partner schools are the map\'s, the confirmed ones that are not tests, by record ID, as the index holds them', method_exists( 'WPCPM_Program_Stats', 'partner_schools' ) ? array( array_keys( WPCPM_Program_Stats::partner_schools() ), WPCPM_Program_Stats::partner_schools()[ sch( 1 ) ] === WPCPM_Institutions_Index::rows()[ sch( 1 ) ] ) : null, array( array( sch( 1 ), sch( 2 ) ), true ) );
ck( 'on: the published share is handed over', $answer['outcomes']['graduated_pct'], 75 );
ck( 'on: two schools are two schools while no alias joins them', array( $answer['outcomes']['repeat_pct'], $answer['outcomes']['repeat_total'] ), array( 0, 2 ) );

set_on_site( false );
ck( 'off again: kept figures are not answered', WPCPM_Program_Stats::answer( null ), array( 'source' => 'copies' ) );
set_on_site( true );

$GLOBALS['transients']                             = array();
new_request();
$filters['wpcpm_program_stats_school_aliases'] = static function () {
	return array( 'stand-in college' => 'stand-in university' );
};
$joined = WPCPM_Program_Stats::answer( null );
ck( 'on: what the alias filter answers is handed over', array( $joined['outcomes']['repeat_pct'], $joined['outcomes']['repeat_total'] ), array( 100, 1 ) );

$GLOBALS['transients']                             = array();
new_request();
$filters['wpcpm_program_stats_school_aliases'] = static function () {
	return array( 'stand-in college' => array( 'x' ) );
};
$odd_alias = WPCPM_Program_Stats::answer( null );
$GLOBALS['transients']                             = array();
new_request();
$filters['wpcpm_program_stats_school_aliases'] = static function () {
	return 'not a list';
};
$no_alias = WPCPM_Program_Stats::answer( null );
ck( 'on: aliases of the wrong type are no aliases', array( $odd_alias['outcomes']['repeat_total'], $no_alias['outcomes']['repeat_total'] ), array( 2, 2 ) );
unset( $filters['wpcpm_program_stats_school_aliases'] );

$GLOBALS['transients'] = array( WPCPM_Program_Stats::TRANSIENT => 'not an answer' );
new_request();
ck( 'on: something else in the store is counted over', WPCPM_Program_Stats::answer( null )['scale']['in_program'], 2 );

restore_error_handler();
ck( 'answer() raised no notice or warning on a record of the wrong shape', $raised, array() );

$GLOBALS['hooked'] = array();
WPCPM_Program_Stats::init();
ck( 'init() adds exactly one filter, on wpcpm_program_stats, and no action', $GLOBALS['hooked'], array( array( 'filter', 'wpcpm_program_stats' ) ) );

// ---- Objects where a record holds arrays -------------------------------------------------------
//
// Meta is unserialized as it was stored, so any part of a record can come back an object. Each case is one
// enrollment with everything else well shaped: it must count as the same enrollment with that part empty.

$f3_of   = static function ( $impact ) {
	return array( 'f3' => array( 'answers' => array( 'F3 - How impactful do you feel your contributions were?' => $impact ) ) );
};
$running = array( 'state' => 'enrolled', 'institution' => sch( 1 ), 'start' => '2026-01-05', 'registration' => $tech );
$team    = 'Main Contribution Team';
$first   = 'Post Reflection: Your First Contribution';

// Label => the enrollment with the object, and the same with that part empty.
$cases = array(
	'answers'                  => array(
		array( 'answers' => new stdClass(), 'feedback' => $f3_of( 5 ) ) + $running,
		array( 'answers' => array(), 'feedback' => $f3_of( 5 ) ) + $running,
	),
	'registration'             => array(
		array( 'registration' => new stdClass(), 'answers' => array( $team => 'Core', $first => 'Text' ), 'feedback' => $f3_of( 4 ) ) + $running,
		array( 'registration' => array(), 'answers' => array( $team => 'Core', $first => 'Text' ), 'feedback' => $f3_of( 4 ) ) + $running,
	),
	'graduation'               => array(
		array( 'state' => 'graduated', 'end' => '2026-04-10', 'graduation' => new stdClass(), 'feedback' => $f3_of( 3 ) ) + $running,
		array( 'state' => 'graduated', 'end' => '2026-04-10', 'graduation' => array(), 'feedback' => $f3_of( 3 ) ) + $running,
	),
	'feedback'                 => array(
		array( 'feedback' => new stdClass(), 'answers' => array( 'Personal Website URL' => 'https://example.test' ) ) + $running,
		array( 'feedback' => array(), 'answers' => array( 'Personal Website URL' => 'https://example.test' ) ) + $running,
	),
	'feedback form 3'          => array(
		array( 'feedback' => array( 'f3' => new stdClass() ) ) + $running,
		array( 'feedback' => array( 'f3' => array() ) ) + $running,
	),
	'feedback form 3\'s answers' => array(
		array( 'feedback' => array( 'f3' => array( 'answers' => new stdClass() ) ) ) + $running,
		array( 'feedback' => array( 'f3' => array( 'answers' => array() ) ) ) + $running,
	),
	'team answer'              => array(
		array( 'answers' => array( $team => new stdClass(), $first => 'Text' ) ) + $running,
		array( 'answers' => array( $first => 'Text' ) ) + $running,
	),
);

/** What a call gives, without the time it was made; or the message of what it threw. */
function outcome( callable $call ) {
	try {
		return array_diff_key( $call(), array( 'built' => true ) );
	} catch ( Throwable $thrown ) {
		return $thrown->getMessage();
	}
}

/** `answer()` on a record of these enrollments alone, counted afresh. */
function answer_for( array $enrollments ) {
	$GLOBALS['posts']      = array();
	$GLOBALS['pmeta']      = array();
	$GLOBALS['transients'] = array();
	new_request();
	foreach ( array_values( $enrollments ) as $i => $fields ) {
		an_enrollment( $i + 1, $fields );
	}
	return outcome( static function () {
		return WPCPM_Program_Stats::answer( null );
	} );
}

$raised = array();
set_error_handler(
	static function ( $level, $message ) use ( &$raised ) {
		$raised[] = $message;
		return true;
	}
);

foreach ( $cases as $label => $case ) {
	ck( 'answer(): an object for the ' . $label . ' counts as that part empty', answer_for( array( $case[0] ) ), answer_for( array( $case[1] ) ) );
	ck(
		'build(): an object for the ' . $label . ' counts as that part empty',
		outcome( static function () use ( $case, $context ) {
			return WPCPM_Program_Stats::build( array( enr( $case[0] ) ), $context );
		} ),
		outcome( static function () use ( $case, $context ) {
			return WPCPM_Program_Stats::build( array( enr( $case[1] ) ), $context );
		} )
	);
}

// All seven at once, and what they add up to: six in the program and one graduate; the ratings 5, 4 and 3.
$odd_records = array_column( array_values( $cases ), 0 );
$counted     = static function ( $got ) {
	if ( ! is_array( $got ) ) {
		return $got;
	}
	return array( $got['scale']['in_program'], $got['scale']['joined'], $got['outcomes']['graduates'], array_sum( $got['growth']['graduated'] ), $got['field_of_study'], $got['produce'], $got['outcomes']['impact'] );
};
$want        = array(
	6,
	7,
	1,
	1,
	array(
		array( 'name' => 'Technology & Engineering', 'students' => 6, 'in_program' => 5, 'graduated' => 1 ),
		array( 'name' => 'Unspecified', 'students' => 1, 'in_program' => 1, 'graduated' => 0 ),
	),
	array( 'first_contributions' => 2, 'sites' => 1, 'teams' => 1 ),
	4.0,
);
$all         = answer_for( $odd_records );
ck( 'answer(): the full contract with all of them', is_array( $all ) ? array_keys( $all ) : $all, array( 'source', 'scale', 'growth', 'map', 'field_of_study', 'produce', 'outcomes' ) );
ck( 'answer(): what they count as', $counted( $all ), $want );
ck(
	'build(): what they count as',
	$counted( outcome( static function () use ( $odd_records, $context ) {
		return WPCPM_Program_Stats::build( array_map( 'enr', $odd_records ), $context );
	} ) ),
	$want
);

restore_error_handler();
ck( 'no notice or warning on any of them', $raised, array() );

// ---- One person, several enrollments, through the read --------------------------------------------
//
// The account says whose an enrollment is, and the address does for one that has no account yet.
$run      = array( 'state' => 'enrolled', 'institution' => sch( 1 ), 'start' => '2026-01-05' );
$students = static function ( array $enrollments, array $authors ) {
	$GLOBALS['posts']      = array();
	$GLOBALS['pmeta']      = array();
	$GLOBALS['transients'] = array();
	new_request();
	foreach ( $enrollments as $i => $fields ) {
		an_enrollment( $i + 1, $fields );
		$GLOBALS['posts'][ 101 + $i ]->post_author = $authors[ $i ];
	}
	$got = WPCPM_Program_Stats::answer( null );
	return array( $got['scale']['in_program'], $got['scale']['joined'] );
};
ck( 'two enrollments of one account are one student, whatever their addresses', $students( array( $run, $run ), array( 5, 5 ) ), array( 1, 1 ) );
ck( 'two accounts are two', $students( array( $run, $run ), array( 5, 6 ) ), array( 2, 2 ) );
$same = array( 'email' => 'Standin@example.test' ) + $run;
$low  = array( 'email' => 'standin@example.test ' ) + $run;
ck( 'no account: one address, however it is typed, is one student', $students( array( $same, $low ), array( 0, 0 ) ), array( 1, 1 ) );
ck( 'an account and an earlier enrollment that has only its address are one student, in either order', array( $students( array( $same, $low ), array( 0, 5 ) ), $students( array( $same, $low ), array( 5, 0 ) ) ), array( array( 1, 1 ), array( 1, 1 ) ) );
$gone = array( 'email' => '' ) + $run;
ck( 'two erased people are two', $students( array( $gone, $gone ), array( 0, 0 ) ), array( 2, 2 ) );
ck( 'an address two accounts have says nothing of whose an enrollment without one is: three, in every order', array( $students( array( $same, $low, $same ), array( 5, 6, 0 ) ), $students( array( $same, $low, $same ), array( 6, 0, 5 ) ), $students( array( $same, $low, $same, $same ), array( 5, 6, 5, 0 ) ) ), array( array( 3, 3 ), array( 3, 3 ), array( 3, 3 ) ) );
$unwanted = array( 'state' => 'spam' ) + $same;
$tested   = array( 'institution' => sch( 9 ) ) + $same;
ck( 'nor does an account on a spam enrollment, or on one at a test school, take part', array( $students( array( $same, $unwanted, $low ), array( 5, 6, 0 ) ), $students( array( $same, $tested, $low ), array( 5, 6, 0 ) ) ), array( array( 1, 1 ), array( 1, 1 ) ) );
$GLOBALS['posts']      = array();
$GLOBALS['pmeta']      = array();
$GLOBALS['transients'] = array();
new_request();
for ( $i = 1; $i <= 6; $i++ ) {
	an_enrollment( $i, array( 'registration' => array( 'Your field of study' => 'standin@example.test' ) ) + $run );
	$GLOBALS['posts'][ 100 + $i ]->post_author = $i;
}
$told = WPCPM_Program_Stats::answer( null );
ck( 'a field the form does not offer is printed nowhere, however many hold it', array( $told['field_of_study'], false !== strpos( serialize( $GLOBALS['transients'] ), 'standin' ) ), array( array( array( 'name' => 'Unspecified', 'students' => 6, 'in_program' => 6, 'graduated' => 0 ) ), false ) );

// ---- What the read keeps -----------------------------------------------------------------------
//
// A visitor's request walks the whole record, so the read holds of each enrollment only what build() reads.

$raised = array();
set_error_handler(
	static function ( $level, $message ) use ( &$raised ) {
		$raised[] = $message;
		return true;
	}
);

$question = 'F3 - How impactful do you feel your contributions were?';
$full     = array(
	'state'        => 'graduated',
	'institution'  => sch( 1 ),
	'start'        => '2026-01-05',
	'end'          => '2026-04-10',
	'answers'      => array( $team => 'Core', $first => 'My first patch', 'Personal Website URL' => 'https://standin.example.test/blog', 'Accessibility needs' => 'Stand-in Student 1 wrote this' ),
	'registration' => $tech + array( 'Your address' => 'standin1@example.test' ),
	'graduation'   => array( 'date' => '2026-03-01', 'certificate' => 'https://standin.example.test/certificate' ),
	'feedback'     => array(
		'f1' => array( 'answers' => array( 'F1 - What helped you most in getting started?' => 'Stand-in Student 1' ) ),
		'f3' => array( 'answers' => array( $question => 4, 'F3 - Quote' => 'standin1' ), 'sent' => 'standin1@example.test' ),
	),
	'mailed'       => array( 'welcome' => 'standin1@example.test' ),
);
$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();
an_enrollment( 1, $full );
an_enrollment( 2, array( 'state' => 'enrolled', 'institution' => sch( 2 ), 'start' => '2026-02-02' ) );

$read = new ReflectionMethod( 'WPCPM_Program_Stats', 'read' );
if ( PHP_VERSION_ID < 80100 ) {
	$read->setAccessible( true );
}
$handed = $read->invoke( null )[0];

$allowed = array_flip( array( 'removed', 'state', 'institution', 'start', 'end', 'answers', 'site', 'registration', 'graduation', 'feedback', 'person' ) );
$extra   = array();
foreach ( $handed as $record ) {
	$extra = array_merge(
		$extra,
		array_keys( array_diff_key( $record, $allowed ) ),
		array_keys( array_diff_key( $record['answers'] ?? array(), array_flip( array( $team, $first, 'Personal Website URL' ) ) ) ),
		array_keys( array_diff_key( $record['registration'] ?? array(), array( 'Your field of study' => true ) ) ),
		array_keys( array_diff_key( $record['graduation'] ?? array(), array( 'date' => true ) ) ),
		array_keys( array_diff_key( $record['feedback'] ?? array(), array( 'f3' => true ) ) ),
		array_keys( array_diff_key( $record['feedback']['f3'] ?? array(), array( 'answers' => true ) ) ),
		array_keys( array_diff_key( $record['feedback']['f3']['answers'] ?? array(), array( $question => true ) ) )
	);
}
ck( 'read(): each record holds only what build() reads', array( count( $handed ), $extra ), array( 2, array() ) );
ck( 'read(): no name, address, username, email or typed link is held', preg_match( '/Stand-in Student|standin|My first patch|https?:|@/', serialize( $handed ) ), 0 );
ck(
	'read(): what is held counts as the whole record does',
	outcome( static function () use ( $handed, $context ) {
		return WPCPM_Program_Stats::build( $handed, $context );
	} ),
	outcome( static function () use ( $full, $context ) {
		return WPCPM_Program_Stats::build( array( $full, array( 'state' => 'enrolled', 'institution' => sch( 2 ), 'start' => '2026-02-02' ) ), $context );
	} )
);

// ---- A read that fails -------------------------------------------------------------------------

$log     = tempnam( sys_get_temp_dir(), 'wpcpm-stats-log' );
$old_log = ini_set( 'error_log', $log );

/** The lines written to the log since it was last emptied. */
function logged( $log ) {
	$lines = file( $log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
	file_put_contents( $log, '' );
	return $lines;
}

/**
 * Another request, an hour after the last unless it is said to be in the same one: what answer() gives or the
 * message of what it threw, and whether anything was kept.
 */
function fresh_answer( $same_hour = false ) {
	$GLOBALS['clock']     += $same_hour ? 0 : HOUR_IN_SECONDS;
	$GLOBALS['transients'] = array();
	$GLOBALS['queries']    = array();
	new_request();
	return array( outcome( static function () {
		return WPCPM_Program_Stats::answer( null );
	} ), isset( $GLOBALS['transients'][ WPCPM_Program_Stats::TRANSIENT ] ) );
}

$unavailable = array( array( 'source' => 'unavailable' ), false );

/** The log's one line, without the time PHP puts before it. */
function line_of( array $lines ) {
	return 1 === count( $lines ) ? preg_replace( '/^\[[^\]]*\] /', '', $lines[0] ) : $lines;
}

/** The line the class writes for a throwable. */
function counted_line( $class, $line ) {
	return sprintf( 'WPCredits Program Manager: the program figures could not be counted (%1$s, %2$s:%3$d).', $class, basename( __FILE__ ), $line );
}

foreach ( array( 'wpcpm_program_stats_city_coords' => 'city coordinates', 'wpcpm_program_stats_school_aliases' => 'school aliases' ) as $hook => $what ) {
	$thrown_at        = __LINE__ + 2;
	$filters[ $hook ] = static function () {
		throw new RuntimeException( "made-up.student@example.test\nsecond line of the message" );
	};
	ck( 'a throwing filter on the ' . $what . ': unavailable, nothing thrown, nothing kept', fresh_answer(), $unavailable );
	$lines = logged( $log );
	ck( 'and one line in the error log: the class, the file\'s base name and the line', line_of( $lines ), counted_line( 'RuntimeException', $thrown_at ) );
	ck( 'and nothing of its message', preg_match( '/made-up|example\.test|second line/', implode( "\n", $lines ) ), 0 );
	unset( $filters[ $hook ] );
}

// Within the request a failure is remembered: the page asks once a section.
$filters['wpcpm_program_stats_city_coords'] = static function () {
	throw new RuntimeException( 'the stand-in filter broke' );
};
fresh_answer();
$second = outcome( static function () {
	return WPCPM_Program_Stats::answer( null );
} );
ck( 'after a failed read, the same request answers unavailable without reading again', array( $second, count( $GLOBALS['queries'] ), count( logged( $log ) ) ), array( array( 'source' => 'unavailable' ), 1, 1 ) );
unset( $filters['wpcpm_program_stats_city_coords'] );

// One line an hour: a fault that repeats on every request fills no log.
$filters['wpcpm_program_stats_city_coords'] = static function () {
	throw new RuntimeException( 'the stand-in filter broke' );
};
fresh_answer();
$first_lines = count( logged( $log ) );
$again       = fresh_answer( true );
ck( 'a second failing request in the same hour: unavailable, and no second line', array( $first_lines, $again, count( logged( $log ) ) ), array( 1, $unavailable, 0 ) );
fresh_answer();
ck( 'one in the next hour writes a line again', count( logged( $log ) ), 1 );

$anonymous_at                               = __LINE__ + 2;
$filters['wpcpm_program_stats_city_coords'] = static function () {
	throw new class( 'broke' ) extends RuntimeException {};
};
fresh_answer();
$lines = logged( $log );
// PHP 7.4 calls every anonymous class `class@anonymous`; since 8.0 the name says what it extends.
ck( 'an anonymous class is named for what it extends, with no path', array( line_of( $lines ), false === strpos( implode( '', $lines ), __DIR__ ) ), array( counted_line( PHP_VERSION_ID < 80000 ? 'class@anonymous' : 'RuntimeException@anonymous', $anonymous_at ), true ) );
unset( $filters['wpcpm_program_stats_city_coords'] );

// The count itself, after the read has succeeded.
$GLOBALS['remove_accents_throws'] = true;
ck( 'a count that throws: unavailable, nothing thrown, nothing kept', fresh_answer(), $unavailable );
ck( 'and the read had been made', array( count( $GLOBALS['queries'] ), count( logged( $log ) ) ), array( 1, 1 ) );
$GLOBALS['remove_accents_throws'] = false;

// The store can throw too.
foreach ( array( 'transient_read_throws' => 'read', 'transient_write_throws' => 'write' ) as $switch => $what ) {
	$GLOBALS[ $switch ] = true;
	ck( 'a store that throws on a ' . $what . ': unavailable, nothing thrown, nothing kept', fresh_answer(), $unavailable );
	$second = outcome( static function () {
		return WPCPM_Program_Stats::answer( null );
	} );
	ck( 'and the request remembers it, with one line in the log', array( $second, count( logged( $log ) ) ), array( array( 'source' => 'unavailable' ), 1 ) );
	$GLOBALS[ $switch ] = false;
}

// A line that cannot be counted is not written, and nothing leaves answer() for it.
$filters['wpcpm_program_stats_city_coords'] = static function () {
	throw new RuntimeException( 'the stand-in filter broke' );
};
$GLOBALS['add_option_throws'] = true;
ck( 'a ceiling that cannot be claimed: unavailable all the same, and no line', array( fresh_answer(), count( logged( $log ) ) ), array( $unavailable, 0 ) );
$GLOBALS['add_option_throws'] = false;
unset( $filters['wpcpm_program_stats_city_coords'] );

$next = fresh_answer();
ck( 'the next request on a healthy site answers the figures', array( $next[0]['source'] ?? null, $next[0]['scale']['in_program'] ?? null, $next[1] ), array( 'record', 1, true ) );

// A query that fails answers no post, as a program with nobody in it does: the database's error tells them apart.
$GLOBALS['query_fails'] = true;
ck( 'a query for the enrollments that fails: unavailable, nothing kept', fresh_answer(), $unavailable );
$failed_lines = logged( $log );
ck( 'and one line in the error log, with nothing of the database\'s message', array( count( $failed_lines ), preg_match( '/went away/', implode( "\n", $failed_lines ) ) ), array( 1, 0 ) );
unset( $GLOBALS['query_fails'] );

// A connection that is lost and cannot be made again leaves no post and no error once a page is being drawn.
$GLOBALS['wpdb']->checks    = array();
$GLOBALS['connection_lost'] = true;
ck( 'a query for the enrollments on a lost connection: unavailable, nothing kept', fresh_answer(), $unavailable );
ck( 'and one line in the error log, the connection asked after without leave to stop the page', array( count( logged( $log ) ), $GLOBALS['wpdb']->checks ), array( 1, array( false ) ) );
unset( $GLOBALS['connection_lost'] );

// A database that is not ready answers nothing at all.
$GLOBALS['wpdb']->ready = false;
ck( 'a database that is not ready: unavailable, nothing kept', fresh_answer(), $unavailable );
ck( 'and one line in the error log', count( logged( $log ) ), 1 );
$GLOBALS['wpdb']->ready = true;

// No enrollment at all, on a database that answers, is a program with nobody in it.
$held_posts              = $GLOBALS['posts'];
$GLOBALS['posts']        = array();
$GLOBALS['wpdb']->checks = array();
$empty                   = fresh_answer();
ck( 'no enrollment on a database that answers: the record with nobody in it, kept, the connection asked after once', array( $empty[0]['source'] ?? null, $empty[0]['scale']['in_program'] ?? null, $empty[1], $GLOBALS['wpdb']->checks, logged( $log ) ), array( 'record', 0, true, array( false ), array() ) );
$GLOBALS['posts'] = $held_posts;

// An error an earlier query left says nothing of a query that found its records.
$GLOBALS['wpdb']->last_error = 'an older error of another query';
$after_old = fresh_answer();
ck( 'an error left by another query, and the query answered: the record, kept', array( $after_old[0]['source'] ?? null, $after_old[1] ), array( 'record', true ) );
logged( $log );

// Posts that are found and not one of them read: the meta read failed.
$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();
an_enrollment( 1, array( 'key' => '', 'state' => 'enrolled' ) );
an_enrollment( 2, array( 'key' => '', 'state' => 'enrolled' ) );
ck( 'every record found reads as null: unavailable, nothing kept', fresh_answer(), $unavailable );
ck( 'and one line in the error log', count( logged( $log ) ), 1 );

// A record read and marked removed is a read record: here one removed between the query and the read.
$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();
an_enrollment( 1, array( 'state' => 'enrolled' ), WPCPM_People_Keys::STATUS_REMOVED );
$GLOBALS['query_lists_all'] = true;
$gone                       = fresh_answer();
$GLOBALS['query_lists_all'] = false;
ck( 'removed enrollments alone: the figures, at zero', array( $gone[0]['source'] ?? null, $gone[0]['scale']['in_program'] ?? null ), array( 'record', 0 ) );

$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();
$none             = fresh_answer();
ck( 'no enrollment at all: the figures, at zero, and kept', array( $none[0]['source'] ?? null, $none[0]['scale']['in_program'] ?? null, $none[1], count( logged( $log ) ) ), array( 'record', 0, true, 0 ) );

// A store that never holds a value: one count a request all the same.
an_enrollment( 1, array( 'state' => 'enrolled' ) );
$GLOBALS['transient_drops'] = true;
$one                        = fresh_answer();
$two                        = outcome( static function () {
	return WPCPM_Program_Stats::answer( null );
} );
ck( 'two calls in one request run the IDs query once', array( $two, count( $GLOBALS['queries'] ) ), array( $one[0], 1 ) );
set_on_site( false );
ck( 'a switch back within the request still answers the copies', WPCPM_Program_Stats::answer( null ), array( 'source' => 'copies' ) );
set_on_site( true );
$GLOBALS['transient_drops'] = false;

ini_set( 'error_log', (string) $old_log );
WPCPM_Ceiling::for_tests( null );
unlink( $log );

// ---- A rating is from 1 to 5 -------------------------------------------------------------------

$rated = static function ( array $ratings ) use ( $context, $f3_of ) {
	$records = array();
	foreach ( $ratings as $rating ) {
		$records[] = enr( array( 'feedback' => $f3_of( $rating ) ) );
	}
	return WPCPM_Program_Stats::build( $records, $context )['outcomes']['impact'];
};
ck( 'impact: of 5, "50", "1e3", " 4" and "-2", the 5 and the " 4" are ratings', $rated( array( 5, '50', '1e3', ' 4', '-2' ) ), 4.5 );
ck( 'impact: 0 and 6 are passed over; 1 and 5 count', array( $rated( array( 0, 6, 1, 5 ) ), $rated( array( 0, 6 ) ) ), array( 3.0, null ) );

// ---- A context or a row that is not usable -----------------------------------------------------

/** build()'s whole answer, or the message of what it threw. */
function built( array $records, array $context ) {
	try {
		return WPCPM_Program_Stats::build( $records, $context );
	} catch ( Throwable $thrown ) {
		return $thrown->getMessage();
	}
}
$empty = array(
	'built'          => 0,
	'scale'          => array( 'in_program' => 0, 'joined' => 0, 'countries' => 0 ),
	'growth'         => array( 'months' => array(), 'joined' => array(), 'graduated' => array(), 'cumulative' => array() ),
	'map'            => array( 'markers' => array(), 'skipped' => array() ),
	'field_of_study' => array(),
	'produce'        => array( 'first_contributions' => 0, 'sites' => 0, 'teams' => 0 ),
	'outcomes'       => array( 'graduates' => 0, 'graduated_pct' => null, 'impact' => null, 'recommend_pct' => null, 'keep_pct' => null, 'repeat_pct' => null, 'repeat_total' => 0 ),
);
ck( 'build() with nothing: the whole shape, zeros, empty lists and nulls', built( array(), array() ), $empty );
ck( 'context values of the wrong types are their empty values', built( array(), array( 'now' => 'x', 'schools' => 'x', 'test_schools' => 1, 'published' => new stdClass(), 'coords' => 'x', 'aliases' => 'x' ) ), $empty );
ck( 'published figures that are an object are none', built( array(), array( 'published' => array( 'figures' => new stdClass() ) ) ), $empty );

$aliased = built( $records, array( 'aliases' => array( 'sample ingenuity' => array( 'x' ) ) ) + $context );
ck( 'an alias that is not text is passed over', is_array( $aliased ) ? array( $aliased['outcomes']['repeat_pct'], $aliased['outcomes']['repeat_total'] ) : $aliased, array( 40, 5 ) );

$with_row = built( $records, array( 'schools' => $context['schools'] + array( 'recZ' => new stdClass() ) ) + $context );
ck( 'a school row that is an object is passed over', is_array( $with_row ) ? array( $with_row['scale']['countries'], count( $with_row['map']['markers'] ) ) : $with_row, array( 3, 2 ) );

$with_record = built( array_merge( $records, array( new stdClass(), 'x' ) ), $context );
ck( 'a record that is no array is passed over', is_array( $with_record ) ? array( $with_record['scale']['in_program'], $with_record['scale']['joined'] ) : $with_record, array( 16, 21 ) );

// ---- Aliases as a filter may write them --------------------------------------------------------

$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows'] = array(
	sch( 1 ) => $school( 'Example Tech', 'Madrid' ),
	sch( 2 ) => $school( 'Example Institute of Technology', 'Madrid' ),
);
$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();
an_enrollment( 1, array( 'state' => 'enrolled', 'institution' => sch( 1 ), 'start' => '2026-01-05' ) );
an_enrollment( 2, array( 'state' => 'enrolled', 'institution' => sch( 2 ), 'start' => '2025-09-01' ) );
$filters['wpcpm_program_stats_school_aliases'] = static function ( $aliases ) {
	return $aliases + array( ' Example Tech ' => 'Example Institute Of Technology' );
};
$folded = fresh_answer()[0];
ck( 'an alias with capitals and stray spaces joins the two as its folded form does', array( $folded['outcomes']['repeat_pct'] ?? null, $folded['outcomes']['repeat_total'] ?? null ), array( 100, 1 ) );
unset( $filters['wpcpm_program_stats_school_aliases'] );

restore_error_handler();
ck( 'no notice or warning in any of these', $raised, array() );

// ---- Two keys, one place -----------------------------------------------------------------------

$shared = WPCPM_Program_Stats::build(
	array(),
	array(
		'schools' => array(
			'rec1' => $school( 'Example Harbor University', 'Genova', 'Italy' ),
			'rec2' => $school( 'Sample Lantern College', 'Genoa', 'Italy' ),
		),
		'coords'  => WPCPM_Program_Stats::coords(),
	) + $context
)['map'];
ck( 'map: two keys with one pair of coordinates are one marker that names both', array( count( $shared['markers'] ), $shared['markers'][0]['institutions'] ?? null, $shared['skipped'] ), array( 1, array( 'Example Harbor University', 'Sample Lantern College' ), array() ) );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
