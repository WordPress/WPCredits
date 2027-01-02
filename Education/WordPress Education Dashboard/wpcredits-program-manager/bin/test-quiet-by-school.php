<?php
/**
 * The quiet students of one school (1.123.184): how many Partnerships says on the school's row and in its file, how many
 * its Partnership card says, and the page Students gone quiet narrowed to it. Each of the four is the real class, and
 * the one list they read is stored as the night stores it, so the number here and the rows there are compared as an
 * Administrator would compare them.
 *
 * Run: php bin/test-quiet-by-school.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/stubs/talks-world.php';
require_once __DIR__ . '/stubs/settings-link.php';
foreach ( array( 'class-wpcpm-list-state', 'class-wpcpm-return', 'modules/class-wpcpm-institution-export' ) as $file ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/' . $file . '.php';
}
if ( ! class_exists( 'WPCPM_Program' ) ) {
	class WPCPM_Program { public static function labels() { return array( 'In Sensei' => 'WordPress Credits Program 150h' ); } }
}
class WPCPM_Students_Sync { const META_INSTITUTION = 'wpcpm_institution'; }
class WPCPM_Students_Dashboard { public static function page_url() { return 'https://example.test/student-report-card/'; } }
class WPCPM_Institution_Application {
	const META_COUNTRY      = '_c';
	const META_COUNTRY_NAME = '_n';
	public static function application_ids( $states ) { return array(); }
}
if ( ! class_exists( 'WPCPM_Institutions' ) ) {
	class WPCPM_Institutions { public static function open_states() { return array(); } }
}
if ( ! function_exists( '_x' ) ) { function _x( $s, $c = '', $d = null ) { return $s; } }
if ( ! function_exists( 'cache_users' ) ) { function cache_users( $ids ) {} }
foreach ( array( 'institution-tracks', 'institution-talks-view', 'institution-talks-bulk', 'institution-talks-bulk-view', 'student-flags', 'work-filter', 'administrators-cards', 'quiet-students', 'quiet-students-view' ) as $file ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-' . $file . '.php';
}

const PART   = 'recEXA00000000008'; // Part of S, with a row and students of its own.
const TESTER = 'recEXA00000000007'; // A test school.
const NIGHT  = 1800000000;

/** A student of the list, and the school on their account. */
function quiet( $id, $school, array $more = array() ) {
	$GLOBALS['umeta'][ $id ][ WPCPM_Students_Sync::META_INSTITUTION ] = $school;
	$GLOBALS['users'][ $id ] = new WP_User( $id, 'Student ' . $id, 'student-' . $id . '@example.test' );
	return $more + array( 'user_id' => $id, 'record' => 'enr' . $id, 'name' => 'Student ' . $id, 'days' => 30, 'last_at' => NIGHT - 30 * 86400, 'last_kind' => 'sign_in', 'mentor_id' => 0, 'manager_id' => 7, 'test' => TESTER === $school, 'reminded_at' => 0, 'would_remind' => false, 'start_from' => '' );
}
/** Three schools, one part of another, and a test one; their quiet students, one of whom somebody has talked with since. */
function night() {
	fresh();
	$rows           = &$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows'];
	$rows[ PART ]   = row( PART, 'Example Faculty', 'Confirmed', array( 'country' => PL, 'country_name' => 'Polska', 'part_of' => S ) );
	$rows[ TESTER ] = row( TESTER, 'Example Test School', 'Confirmed', array( 'country' => PL, 'country_name' => 'Polska' ) );
	unset( $rows );
	$GLOBALS['tests']       = array( TESTER => 'Example Test School' );
	$GLOBALS['students_now'] = array( S => 12, PART => 5, TESTER => 2, DONE => 4 );
	WPCPM_Institutions_Index::forget_cached();
	WPCPM_Settings::$values['student_flags_mode'] = 'preview';
	WPCPM_Settings::$values['student_quiet_days'] = 21;
	$GLOBALS['opts'][ WPCPM_Student_Flags::OPT_SNAPSHOT ] = array(
		'at'   => NIGHT,
		'rows' => array( quiet( 201, S ), quiet( 202, PART ), quiet( 203, S ), quiet( 204, S ), quiet( 205, TESTER ), quiet( 206, PART ), quiet( 207, '' ), quiet( 208, S ), quiet( 209, PART ), quiet( 210, TESTER ), quiet( 211, S ) ),
	);
	WPCPM_Student_Flags::forget_student( 208 );
	WPCPM_Student_Flags::forget_student( 211 );
}
/** A page of the Administrator Dashboard, as a request of its own. */
function of_view( $class, array $get ) {
	$GLOBALS['uid'] = 7;
	$_GET           = $get;
	WPCPM_Institution_Talks_View::forget();
	WPCPM_UI::enter( 'administrator' );
	ob_start();
	if ( 'talks' === $class ) { WPCPM_Institution_Talks_View::render( $GLOBALS['users'][7] ); } else { WPCPM_Quiet_Students_View::render(); }
	$html = (string) ob_get_clean();
	WPCPM_UI::leave();
	$_GET = array();
	return $html;
}
function words( $html ) { return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( str_replace( array( '<wbr>', '<' ), array( '', ' <' ), (string) $html ) ), ENT_QUOTES ) ) ); }
/** The facts of a school's row on Partnerships. */
function row_words( $html, $name ) {
	foreach ( array_slice( explode( '<li class="wpcpm-ui-list__row', $html ), 1 ) as $piece ) {
		if ( has( str_replace( '<wbr>', '', $piece ), '>' . $name . '</a>' ) ) { return words( '<li class="' . strstr( $piece, '</li>', true ) ); }
	}
	return '(no row)';
}
/** What the school's Partnership card says of its quiet students, and where its link goes. */
function card_says( $key, $uid = 7 ) {
	WPCPM_Institution_Talks_View::forget();
	$html = draw( $uid, $key );
	return 1 === preg_match( '#<p class="wpcpm-ui-intro"[^>]*>([^<]* quiet for [^<]*)<a href="([^"]*)">([^<]*)</a></p>#', $html, $m ) ? array( trim( $m[1] ), html_entity_decode( $m[2] ), $m[3] ) : ( has( words( $html ), 'quiet' ) ? words( $html ) : '' );
}
/** The number each place says, in the order row, file, card, page (its rows, then its count). */
function numbers( $key, $name ) {
	$row = row_words( of_view( 'talks', array( 'wpcpm_talks_who' => 'all' ) ), $name );
	$csv = array_column( file_rows(), null, 0 );
	$say = card_says( $key );
	parse_str( (string) parse_url( is_array( $say ) ? $say[1] : '?wpcpm_quiet_school=' . $key, PHP_URL_QUERY ), $get );
	$page = of_view( 'quiet', $get );
	preg_match( '#<p class="wpcpm-ui-list-head__count">(\d+) of#', $page, $count );
	return array(
		1 === preg_match( '/(\d+) quiet students?/', $row, $m ) ? (int) $m[1] : 0,
		(int) ( $csv[ $name ][ QUIET_AT ] ?? -1 ),
		is_array( $say ) ? (int) $say[0] : 0,
		substr_count( $page, ' formaction="' ),
		(int) ( $count[1] ?? 0 ),
	);
}
const QUIET_AT = 8;
/** The file of Partnerships, every school in it, as its cells. */
function file_rows() {
	WPCPM_Institution_Talks_View::forget();
	$matrix = new ReflectionMethod( 'WPCPM_Institution_Talks_View', 'matrix' );
	if ( PHP_VERSION_ID < 80100 ) { $matrix->setAccessible( true ); }
	return $matrix->invoke( null, array_values( WPCPM_Institution_Talks_View::facts() ) );
}

$s_name = 'Wyższa Szkoła Górnołąćka';

echo "=== One number in four places ===\n";

night();
ck( 'a school: its row, the file, its card, the page\'s rows and the page\'s count say the same, without the two somebody has talked with, and without its part\'s', numbers( S, $s_name ), array( 3, 3, 3, 3, 3 ) );
ck( 'the school that is part of it has its own number on its own row, card and page', numbers( PART, 'Example Faculty' ), array( 3, 3, 3, 3, 3 ) );
WPCPM_Student_Flags::forget_student( 202 );
ck( 'one press of "We\'ve already talked" later, every place has one fewer', numbers( PART, 'Example Faculty' ), array( 2, 2, 2, 2, 2 ) );

$stored = &$GLOBALS['opts'][ WPCPM_Student_Flags::OPT_SNAPSHOT ]['rows'];
foreach ( $stored as $at => $one ) { $stored[ $at ] = array_intersect_key( $one, array_flip( array( 'user_id', 'record', 'name', 'days', 'last_at', 'last_kind', 'mentor_id', 'manager_id', 'test' ) ) ); }
unset( $stored );
ck( 'a list an older version stored, with less on each row, counts the same', array( numbers( S, $s_name ), numbers( PART, 'Example Faculty' ) ), array( array( 3, 3, 3, 3, 3 ), array( 2, 2, 2, 2, 2 ) ) );

echo "\n=== The row and the file ===\n";

night();
$list = of_view( 'talks', array( 'wpcpm_talks_who' => 'all' ) );
ck( 'the fact stands after the students now', has( row_words( $list, $s_name ), '12 students now 3 quiet students' ), true );
ck( 'a school with none, and a test school, say nothing of it', array( has( row_words( $list, 'جامعة الواحة الخضراء المتخيلة' ), 'quiet' ), has( row_words( $list, 'Example Test School' ), 'quiet' ) ), array( false, false ) );
$GLOBALS['opts'][ WPCPM_Student_Flags::OPT_SNAPSHOT ]['rows'] = array( quiet( 201, S ) );
ck( 'one is said as one', array( has( row_words( of_view( 'talks', array( 'wpcpm_talks_who' => 'all' ) ), $s_name ), '1 quiet student' ), has( row_words( of_view( 'talks', array( 'wpcpm_talks_who' => 'all' ) ), $s_name ), '1 quiet students' ) ), array( true, false ) );
night();
$file = file_rows();
ck( 'the file has the column beside the students now: a number for every school, 0 too, and none for a test school', array( array_slice( $file[0], 7, 3 ), array_column( $file, QUIET_AT, 0 ) ), array(
	array( 'Students now', 'Quiet students', 'Privacy consent' ),
	array( 'School' => 'Quiet students', $s_name => '3', $GLOBALS['long_name'] => '0', 'جامعة الواحة الخضراء المتخيلة' => '0', 'Example Faculty' => '3', 'Example Test School (Test)' => '' ),
) );
$lead = WPCPM_Institution_Leads::add( array( 'name' => 'Example Lead', 'country' => PL, 'assigned' => 7 ), 7, false );
ck( 'nor for a lead, which has no students', array( array_column( file_rows(), QUIET_AT, 0 )['Example Lead'], has( row_words( of_view( 'talks', array( 'wpcpm_talks_who' => 'all' ) ), 'Example Lead' ), 'quiet' ), card_says( $lead ) ), array( '', false, '' ) );

echo "\n=== The card ===\n";

night();
ck( 'the line says how many of how many and for how many days, and its link opens the page narrowed to the school', card_says( S ), array( '3 of 12 students have been quiet for 21 days or more.', 'https://example.test/administrator-dashboard/?wpcpm_view=students-quiet&wpcpm_quiet_school=' . S, 'Open Students gone quiet' ) );
$GLOBALS['opts'][ WPCPM_Student_Flags::OPT_SNAPSHOT ]['rows'] = array( quiet( 201, S ) );
ck( 'the line stands with the name above it and a field\'s room from the form under it', array( false !== strpos( draw( 7, S ), '<p class="wpcpm-ui-intro" id="wpcpm-talks-quiet">' ), 1 === preg_match( '/#wpcpm-talks-quiet \{\s*margin: 4px 0 16px;\s*\}/', (string) file_get_contents( __DIR__ . '/../assets/css/institution.css' ) ) ), array( true, true ) );
ck( 'one of twelve', card_says( S )[0], '1 of 12 students has been quiet for 21 days or more.' );
$GLOBALS['students_now'][ S ] = 1;
ck( 'a school\'s only student', card_says( S )[0], '1 student has been quiet for 21 days or more.' );
night();
$GLOBALS['students_now'][ S ] = 2;
ck( 'a student who left since the night is on the list until the next one, so the whole is never less than its part', card_says( S )[0], '3 of 3 students have been quiet for 21 days or more.' );
night();
ck( 'none quiet, and a test school: no line', array( card_says( DONE ), card_says( TESTER ) ), array( '', '' ) );
WPCPM_Settings::$values['student_flags_mode'] = 'off';
ck( 'with the setting off there is no line, no fact and no figure anywhere', array( card_says( S ), has( row_words( of_view( 'talks', array( 'wpcpm_talks_who' => 'all' ) ), $s_name ), 'quiet' ), array_unique( array_slice( array_column( file_rows(), QUIET_AT ), 1 ) ) ), array( '', false, array( '' ) ) );
night();
$GLOBALS['opts'][ WPCPM_Student_Flags::OPT_SNAPSHOT ] = array( 'at' => 0, 'rows' => array() );
ck( 'before the first night the file leaves the cells empty: nobody has counted yet', array_unique( array_slice( array_column( file_rows(), QUIET_AT ), 1 ) ), array( '' ) );

/* ---- layout: the three pages as they say it, with the longest name a school here has ------------- */

if ( function_exists( 'wpcpm_layout_keep' ) ) {
	night();
	$GLOBALS['students_now'][ LONG ] = 9;
	foreach ( array( 202, 209 ) as $id ) { $GLOBALS['umeta'][ $id ][ WPCPM_Students_Sync::META_INSTITUTION ] = LONG; }
	wpcpm_layout_keep( 'Partnerships view: a school with quiet students', of_view( 'talks', array( 'wpcpm_talks_who' => 'all' ) ), 'administrator/talks' );
	foreach ( array( 'a school' => S, 'a school with a long name' => LONG ) as $what => $key ) {
		wpcpm_layout_keep( 'Partnership card: the line about quiet students, ' . $what, draw( 7, $key ), 'administrator/talks' );
		wpcpm_layout_keep( 'Students gone quiet: narrowed to ' . $what, of_view( 'quiet', array( 'wpcpm_quiet_admin' => '', WPCPM_Work_Filter::ARG_SCHOOL => $key ) ), 'administrator/students-quiet' );
	}
}

printf( "\n%s (%d checks)\n", $fails ? $fails . ' FAILED' : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
