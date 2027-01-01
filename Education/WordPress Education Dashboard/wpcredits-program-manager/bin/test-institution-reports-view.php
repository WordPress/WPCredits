<?php
/**
 * The Semester reports view of the Administrator Dashboard (1.123.139): what the wp-admin Institutions screen's Semester
 * reports tab held. Three lists (the drafts to review, the semesters due for drafting, the approved reports), a form that
 * drafts any semester, the log, and the file.
 *
 * - **Which report is in which list** is the report's own state, and what is due is the nightly job's own rule. A figure
 *   never counts a test school; a list shows it.
 * - **Each row names what to do next.** Review and Open lead to the report on the school's own page, where it is read,
 *   edited and approved; Draft now posts the handler's own fields and a refusal comes back here.
 * - **Every draft is listed**, whatever its age, and a report whose school left the list is not lost.
 *
 * Run: php bin/test-institution-reports-view.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/stubs/talks-world.php';
require_once __DIR__ . '/stubs/settings-link.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cohort.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-list-state.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-return.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-export.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-talks-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-semester-report.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-semester-report-screen.php';

if ( ! file_exists( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-reports-view.php' ) ) {
	ck( 'the view is built', false, true );
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-reports-view.php';

class_alias( 'WPCPM_Institution_Reports_View', 'View' );
class_alias( 'WPCPM_Semester_Report', 'Report' );

$GLOBALS['views'] = array( 'institution-reports' );

const TRY_ = 'recEXA00000000013'; // A test school.
const AWAY = 'recEXA00000000099'; // Its row has left the site's list.
const HERE = 'https://example.test/administrator-dashboard/?wpcpm_view=institution-reports';

/** One report. */
function report( $school, $cohort, $state, $drafted, $edited, array $more = array() ) {
	$id = wp_insert_post( array( 'post_type' => Report::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Semester report', 'post_content' => '' ) );
	$GLOBALS['posts'][ $id ]->post_modified_gmt = $edited . ' 10:00:00';
	foreach ( array( Report::META_INSTITUTION => $school, Report::META_COHORT => $cohort, Report::META_STATE => $state, Report::META_GENERATED => strtotime( $drafted . ' 08:00:00 UTC' ) ) + $more as $key => $value ) {
		update_post_meta( $id, $key, $value );
	}
	return $id;
}
/** A roster row: a student of a semester, finished or not. */
function student( $start, $end, $status = 'Graduated' ) { return array( 'start' => $start, 'end' => $end, 'status' => $status ); }
/** The world: three drafts, one of a test school, two approved reports, two semesters due and one of a test school's. */
function here() {
	fresh();
	$rows          = &$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows'];
	$rows[ TRY_ ]  = row( TRY_, 'Example Test College', 'Confirmed', array( 'country' => PL, 'country_name' => 'Polska' ) );
	unset( $rows );
	WPCPM_Institutions_Index::forget_cached();
	$GLOBALS['tests'] = array( TRY_ => 'Example Test College' );
	WPCPM_Settings::$values['past_statuses'] = array( 'Graduated' );
	$auto = array( Report::META_ORIGIN => Report::ORIGIN_AUTO );
	$GLOBALS['roster'] = array(
		S    => array( student( '2026-03-01', '2026-06-20' ), student( '2025-09-01', '2025-12-10' ) ),
		LONG => array( student( '2025-10-01', '2025-12-20' ), student( '2025-10-01', '', 'Enrolled' ) ),
		DONE => array( student( '2025-08-01', '2025-11-20' ), student( '2025-02-01', '2025-05-20' ) ),
		TRY_ => array( student( '2025-08-01', '2025-11-20' ) ),
	);
	return array(
		'late'  => report( S, '2026-H1', Report::STATE_DRAFT, '2026-08-20', '2026-08-20', $auto ),
		'first' => report( LONG, '2026-H1', Report::STATE_DRAFT, '2026-07-20', '2026-12-01' ),
		'away'  => report( AWAY, '2025-H1', Report::STATE_DRAFT, '2026-09-01', '2026-09-02', $auto ),
		'try'   => report( TRY_, '2026-H1', Report::STATE_DRAFT, '2026-09-03', '2026-09-03', $auto ),
		'yes'   => report( S, '2025-H2', Report::STATE_APPROVED, '2026-01-10', '2026-02-01', array( Report::META_APPROVED => array( 'at' => strtotime( '2026-02-01 09:00:00 UTC' ), 'by' => 11 ) ) ),
		'yes2'  => report( DONE, '2025-H1', Report::STATE_APPROVED, '2025-09-10', '2025-10-01', $auto + array( Report::META_APPROVED => array( 'at' => strtotime( '2025-10-01 09:00:00 UTC' ), 'by' => 0 ) ) ),
	);
}
/** The view for one reader, as a request of its own. */
function page( array $get = array(), $uid = 7 ) {
	$GLOBALS['uid'] = (int) $uid;
	$_GET           = $get;
	WPCPM_Institution_Talks_View::forget();
	View::forget();
	WPCPM_UI::enter( 'administrator' );
	ob_start();
	View::render( array( 'page_name' => '<h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1>', 'messages' => static function () { echo '<!--messages-->'; } ) );
	$html = (string) ob_get_clean();
	WPCPM_UI::leave();
	$_GET = array();
	return $html;
}
/** A table's rows, by its caption: the words of each cell, the row's name first. */
function rows_in( $html, $caption = 'Semester reports' ) {
	$out = array();
	foreach ( explode( '<table', $html ) as $table ) {
		if ( 1 !== preg_match( '#<caption[^>]*>' . preg_quote( $caption, '#' ) . '</caption>#', $table ) ) { continue; }
		preg_match_all( '#<tr[^>]*>(.*?)</tr>#s', (string) strstr( (string) strstr( $table, '</table>', true ), '<tbody' ), $m );
		foreach ( $m[1] as $row ) {
			preg_match_all( '#<t[hd][^>]*>(.*?)</t[hd]>#s', $row, $cells );
			$out[] = array_map( 'plain', $cells[1] );
		}
	}
	return $out;
}
function names_in( $html ) { return array_column( rows_in( $html ), 0 ); }
/** The filter's items: label => count. */
function chips( $html ) {
	$out = array();
	foreach ( array( 'To review', 'Due for drafting', 'Approved' ) as $label ) {
		if ( preg_match( '#>\s*' . $label . '\s*(?:<[^>]*>\s*)*(\d+)#', $html, $m ) ) { $out[ $label ] = (int) $m[1]; }
	}
	return $out;
}
/** Every link of the row a name is in: words => address. */
function links_of( $html, $name ) {
	foreach ( explode( '<tr', $html ) as $row ) {
		$row = (string) strstr( $row . '</tr>', '</tr>', true );
		if ( ! has( plain( '<tr' . $row ), $name ) ) { continue; }
		preg_match_all( '#<a [^>]*href="([^"]*)"[^>]*>(.*?)</a>#s', $row, $m );
		return array_combine( array_map( 'plain', $m[2] ), array_map( static function ( $h ) { return html_entity_decode( $h, ENT_QUOTES ); }, $m[1] ) );
	}
	return array();
}
/** The fields of the form that holds some words. */
function form_with( $html, $words ) {
	foreach ( explode( '<form ', $html ) as $piece ) {
		$piece = (string) strstr( $piece . '</form>', '</form>', true );
		if ( has( plain( '<form ' . $piece ), $words ) && has( $piece, 'admin-post.php' ) && has( $piece, 'method="post"' ) ) { return as_drawn( '<form ' . $piece . '</form>' ); }
	}
	return null;
}
function press( array $fields, $uid = 7 ) {
	$GLOBALS['uid'] = (int) $uid;
	$_POST          = $fields;
	try { WPCPM_Semester_Report_Screen::handle_draft(); } catch ( Exception $e ) { $_POST = array(); return $e->getMessage(); }
	$_POST = array();
	return 'came back';
}
$long = $GLOBALS['long_name'];

echo "=== The three lists ===\n";

here();
$html = page();
ck( 'it opens with every draft to review, the one that waits longest first, a test school\'s marked', rows_in( $html ), array(
	array( $long, 'January to June 2026', 'Not assigned', '20 July 2026 by an Administrator', '1 December 2026', 'Review ' . $long . ', January to June 2026' ),
	array( 'Wyższa Szkoła Górnołąćka', 'January to June 2026', 'Piotr Admin', '20 August 2026 by the site', '20 August 2026', 'Review Wyższa Szkoła Górnołąćka, January to June 2026' ),
	array( 'Not in the site\'s list of institutions', 'January to June 2025', 'Not assigned', '1 September 2026 by the site', '2 September 2026', 'Review Not in the site\'s list of institutions, January to June 2025' ),
	array( 'Example Test College Test', 'January to June 2026', 'Not assigned', '3 September 2026 by the site', '3 September 2026', 'Review Example Test College, January to June 2026' ),
) );
ck( 'the filter counts the program\'s reports, never a test school\'s', chips( $html ), array( 'To review' => 3, 'Due for drafting' => 2, 'Approved' => 2 ) );
ck( 'the head says what waits', has( plain( $html ), '3 drafts wait for review. 2 semesters are due for drafting.' ), true );
ck( 'the line over the list says the test school\'s apart, and what a review leads to', array( has( plain( $html ), '3 drafts and 1 of a test school' ), has( plain( $html ), 'A school sees its report only after an Administrator approves it.' ) ), array( true, true ) );
ck( 'the outcome of a press has its place under the head', strpos( $html, '<!--messages-->' ) > strpos( $html, '</header>' ), true );
ck( 'a row leads to the report on the school\'s own page, and its name to all that school\'s reports', links_of( $html, 'Górnołąćka' ), array(
	'Wyższa Szkoła Górnołąćka' => WPCPM_Institutions_Dashboard::card_url( 'report', S ),
	'Review Wyższa Szkoła Górnołąćka, January to June 2026' => WPCPM_Institutions_Dashboard::card_url( 'report', S, '', array( 'wpcpm_report' => '2026-H1' ) ),
) );
ck( 'a report whose state was never written is a draft here too', ( static function () { $ids = here(); delete_post_meta( $ids['late'], Report::META_STATE ); return chips( page() ); } )(), array( 'To review' => 3, 'Due for drafting' => 2, 'Approved' => 2 ) );

here();
$due = page( array( 'wpcpm_reports_show' => 'due' ) );
ck( 'due: the semesters the nightly job would draft, with the students still in progress', array_map( static function ( $r ) { return array_slice( $r, 0, 5 ); }, rows_in( $due ) ), array(
	array( 'Example Test College Test', 'July to December 2025', 'Not assigned', '31 December 2025', '0' ),
	array( $long, 'July to December 2025', 'Not assigned', '31 December 2025', '1' ),
	array( 'جامعة الواحة الخضراء المتخيلة', 'July to December 2025', 'Not assigned', '31 December 2025', '0' ),
) );
ck( 'due: the note says the site does it by itself', has( plain( $due ), 'The site drafts up to 10 of these every night. Draft one now if you need it today.' ), true );
WPCPM_Settings::$values['report_autodraft'] = false;
ck( 'due: with the nightly job off, it says so instead', array( has( plain( page( array( 'wpcpm_reports_show' => 'due' ) ) ), 'The site drafts up to' ), has( plain( page( array( 'wpcpm_reports_show' => 'due' ) ) ), 'Drafting every night is switched off, so each one is drafted here.' ) ), array( false, true ) );
unset( WPCPM_Settings::$values['report_autodraft'] );

$approved = page( array( 'wpcpm_reports_show' => 'approved' ) );
ck( 'approved: the newest first, with who approved it', rows_in( $approved ), array(
	array( 'Wyższa Szkoła Górnołąćka', 'July to December 2025', 'Piotr Admin', '1 February 2026 by Piotr Admin', '1 February 2026', 'Open Wyższa Szkoła Górnołąćka, July to December 2025' ),
	array( 'جامعة الواحة الخضراء المتخيلة', 'January to June 2025', 'Not assigned', '1 October 2025', '1 October 2025', 'Open جامعة الواحة الخضراء المتخيلة, January to June 2025' ),
) );
ck( 'an unknown list is the first one', rows_in( page( array( 'wpcpm_reports_show' => 'nope' ) ) ), rows_in( $html ) );

echo "\n=== Narrow and sort ===\n";

ck( 'by name, by Administrator, by country and by semester', array(
	names_in( page( array( 'wpcpm_reports_find' => 'gorn' ) ) ),
	names_in( page( array( 'wpcpm_reports_admin' => '11' ) ) ),
	names_in( page( array( 'wpcpm_reports_country' => 'România' ) ) ),
	names_in( page( array( 'wpcpm_reports_semester' => '2025-H1' ) ) ),
), array( array( 'Wyższa Szkoła Górnołąćka' ), array( 'Wyższa Szkoła Górnołąćka' ), array( $long ), array( 'Not in the site\'s list of institutions' ) ) );
ck( 'the semesters offered are the list\'s own, newest first', ( static function ( $html ) { preg_match( '#<select[^>]*name="wpcpm_reports_semester"[^>]*>(.*?)</select>#s', $html, $m ); preg_match_all( '#value="([^"]*)"#', $m[1] ?? '', $v ); return $v[1]; } )( $html ), array( '', '2026-H1', '2025-H1' ) );
ck( 'the counts stay the whole program\'s', chips( page( array( 'wpcpm_reports_admin' => '11' ) ) ), array( 'To review' => 3, 'Due for drafting' => 2, 'Approved' => 2 ) );
ck( 'a search with no result says where it looked', has( plain( page( array( 'wpcpm_reports_find' => 'zzz' ) ) ), 'No report matches. Searched for "zzz" under ' ), true );
ck( 'a choice that leaves nothing says so and offers to clear it', array( has( plain( page( array( 'wpcpm_reports_find' => 'zzz' ) ) ), 'No report matches.' ), has( plain( page( array( 'wpcpm_reports_find' => 'zzz' ) ) ), 'Clear all' ) ), array( true, true ) );
ck( 'by the last edit, the newest first when asked', names_in( page( array( 'wpcpm_reports_sort' => 'edited', 'wpcpm_reports_dir' => 'desc' ) ) ), array( $long, 'Example Test College Test', 'Not in the site\'s list of institutions', 'Wyższa Szkoła Górnołąćka' ) );
ck( 'another list opens in its own order, at its first page', array( has( $html, 'href="' . esc_url( HERE . '&wpcpm_reports_show=due' ) . '"' ), has( page( array( 'wpcpm_reports_sort' => 'edited', 'wpcpm_reports_page' => '2' ) ), 'href="' . esc_url( HERE . '&wpcpm_reports_show=approved' ) . '"' ) ), array( true, true ) );

echo "\n=== Nothing waits ===\n";

fresh();
$GLOBALS['roster'] = array();
ck( 'each list says so in its own words', array(
	has( plain( page() ), 'No draft is waiting for review.' ),
	has( plain( page( array( 'wpcpm_reports_show' => 'due' ) ) ), 'Nothing is waiting: every finished semester has a report, or is not finished yet.' ),
	has( plain( page( array( 'wpcpm_reports_show' => 'approved' ) ) ), 'No report is approved yet.' ),
	has( plain( page() ), 'No draft waits for review. No semester is due for drafting.' ),
), array( true, true, true, true ) );

echo "\n=== Draft now ===\n";

here();
$due  = page( array( 'wpcpm_reports_show' => 'due' ) );
$form = form_with( $due, 'Draft now جامعة' );
ck( 'it posts the handler\'s own fields and the way back here', $form, array(
	'_wpnonce'          => 'nonce-' . WPCPM_Semester_Report_Screen::ACTION_DRAFT,
	'_wp_http_referer'  => '/institution-dashboard/',
	'action'            => WPCPM_Semester_Report_Screen::ACTION_DRAFT,
	'institution'       => DONE,
	'cohort'            => '2025-H2',
	'wpcpm_return'      => 'dashboard',
	'wpcpm_return_view' => 'institution-reports',
	'wpcpm_return_show' => 'due',
) );
ck( 'a refusal comes back to this view, on the list the press was made on', press( array( 'cohort' => 'soon' ) + (array) $form ), 'redirect:' . HERE . '&wpcpm_reports_show=due' );
$kept = $GLOBALS['umeta'][7][ WPCPM_List_State::META ] ?? null;
$GLOBALS['umeta'][7][ WPCPM_List_State::META ] = array( 'wpcpm_reports' => 20 );
$drawn = form_with( page( array( 'wpcpm_reports_show' => 'due', 'wpcpm_reports_page' => '2' ) ), 'Draft this semester' );
parse_str( http_build_query( array( 'institution' => DONE, 'cohort' => 'soon' ) + (array) $drawn ), $posted );
ck( 'on the page it was made on, with the rows a page the reader keeps', press( $posted ), 'redirect:' . HERE . '&wpcpm_reports_show=due&wpcpm_reports_page=2&wpcpm_reports_rows=20' );
if ( null === $kept ) { unset( $GLOBALS['umeta'][7][ WPCPM_List_State::META ] ); } else { $GLOBALS['umeta'][7][ WPCPM_List_State::META ] = $kept; }
$narrow = array( 'wpcpm_reports_show' => 'due', 'wpcpm_reports_semester' => '2025-H2', 'wpcpm_reports_sort' => 'progress', 'wpcpm_reports_dir' => 'desc' );
foreach ( array( 'Draft now جامعة', 'Draft this semester' ) as $words ) {
	$drawn = form_with( page( $narrow ), $words );
	parse_str( http_build_query( array( 'institution' => DONE, 'cohort' => 'soon' ) + (array) $drawn ), $posted );
	ck( 'and as that list was narrowed and sorted: ' . strtok( $words, ' ' ) . ' ' . strtok( ' ' ), press( $posted ), 'redirect:' . HERE . '&wpcpm_reports_show=due&wpcpm_reports_semester=2025-H2&wpcpm_reports_sort=progress&wpcpm_reports_dir=desc' );
}

echo "\n=== Draft any semester ===\n";

$form = form_with( $due, 'Draft another semester' );
$form = null === $form ? form_with( $due, 'Draft this semester' ) : $form;
ck( 'offered under the list of what is due, and on no other list', array( has( plain( $due ), 'Draft another semester' ), has( plain( $html ), 'Draft another semester' ) ), array( true, false ) );
ck( 'its button stands in the row of its two fields', preg_match( '#<div class="wpcpm-ui-fields wpcpm-ui-fields--act">(?:(?!</form>).)*Draft this semester</button></div></form>#s', $due ), 1 );
ck( 'it names a school and a semester, and comes back here', array_diff_key( (array) $form, array( 'institution' => 1, 'cohort' => 1 ) ), array(
	'_wpnonce'          => 'nonce-' . WPCPM_Semester_Report_Screen::ACTION_DRAFT,
	'_wp_http_referer'  => '/institution-dashboard/',
	'action'            => WPCPM_Semester_Report_Screen::ACTION_DRAFT,
	'wpcpm_return'      => 'dashboard',
	'wpcpm_return_view' => 'institution-reports',
	'wpcpm_return_show' => 'due',
) );
$offer = WPCPM_Semester_Report_Screen::draft_choices();
ck( 'the schools with students, a test one named as one, and their semesters with the current and the last', array( array_keys( $offer['institutions'] ), array_slice( array_keys( $offer['cohorts'] ), -4 ) ), array( array( TRY_, LONG, S, DONE ), array( '2026-H2', '2026-H1', '2025-H2', '2025-H1' ) ) );
ck( 'a semester that school has no student in is refused, back here', array( press( array( 'institution' => DONE, 'cohort' => '2024-H1' ) + (array) $form ), WPCPM_Flash::take( WPCPM_Semester_Report_Screen::FLASH )['status'] ?? null ), array( 'redirect:' . HERE . '&wpcpm_reports_show=due', 'no-rows' ) );
$GLOBALS['roster'] = array();
ck( 'with no student anywhere there is nothing to choose, and it says so', has( plain( page( array( 'wpcpm_reports_show' => 'due' ) ) ), 'No school has students in the site\'s list yet.' ), true );

echo "\n=== The log ===\n";

here();
$quiet = plain( (string) strstr( page(), 'id="wpcpm-reports-log"' ) );
ck( 'folded, under the list, and empty it says so', has( $quiet, 'Nothing has happened to a report yet.' ), true );
Report::log( Report::LOG_DRAFTED, S, '2026-H1', 0 );
Report::log( Report::LOG_DRAFT_FAILED, LONG, '2026-H1', 11, array( 'why' => 'The records could not be read.' ) );
Report::log( Report::LOG_APPROVED, AWAY, '2025-H1', 7 );
Report::log( Report::LOG_REOPENED, TRY_, '2026-H1', 999 );
$today = WPCPM_Dates::day( time() );
$html  = page();
ck( 'newest first: when, what, which school and semester, and who', array_map( static function ( $r ) use ( $today ) { return array( 0 === strpos( $r[0], $today ) ) + $r; }, rows_in( $html, 'Report log' ) ), array(
	array( true, 'Reopened', 'Example Test College Test', 'January to June 2026', 'A former Administrator' ),
	array( true, 'Approved', 'Not in the site\'s list of institutions', 'January to June 2025', 'Ana Admin' ),
	array( true, 'Not drafted The records could not be read.', $long, 'January to June 2026', 'Piotr Admin' ),
	array( true, 'Drafted', 'Wyższa Szkoła Górnołąćka', 'January to June 2026', 'The site' ),
) );
ck( 'its fold says how much there is', has( plain( (string) strstr( $html, 'id="wpcpm-reports-log"' ) ), '4 entries' ), true );
for ( $i = 0; $i < 60; $i++ ) { Report::log( Report::LOG_DRAFTED, S, '2026-H1', 0 ); }
$html = page();
ck( 'it has pages, and stays folded until one is asked', array( count( rows_in( $html, 'Report log' ) ), has( (string) strstr( (string) strstr( $html, 'id="wpcpm-reports-log"' ), '<summary', true ), ' open' ) ), array( 20, false ) );
$html = page( array( 'wpcpm_report_log_page' => '4' ) );
ck( 'the last page, open', array( count( rows_in( $html, 'Report log' ) ), has( (string) strstr( (string) strstr( $html, 'id="wpcpm-reports-log"' ), '<summary', true ), ' open' ) ), array( 4, true ) );

echo "\n=== Who may, and the file ===\n";

here();
ck( 'a member is shown nothing', page( array(), 40 ), '' );
ck( 'the view is there only once the site keeps the record', array( View::shown(), ( static function () { $GLOBALS['on_site'] = false; $shown = View::shown(); $GLOBALS['on_site'] = true; return $shown; } )() ), array( true, false ) );
$GLOBALS['uid'] = 7;
WPCPM_Institution_Talks_View::forget();
View::forget();
$matrix = new ReflectionMethod( 'WPCPM_Institution_Reports_View', 'matrix' );
$picked = new ReflectionMethod( 'WPCPM_Institution_Reports_View', 'picked' );
$matrix->setAccessible( true );
$picked->setAccessible( true );
$none = array( 'admin' => '', 'country' => '', 'semester' => '' );
ck( 'the file holds nine columns and no word of a report', array( $matrix->invoke( null, $picked->invoke( null, 'review', 'test', $none ) ), $matrix->invoke( null, $picked->invoke( null, 'due', '', array( 'country' => 'România' ) + $none ) )[1], $matrix->invoke( null, $picked->invoke( null, 'approved', '', array( 'admin' => '11' ) + $none ) )[1] ), array(
	array(
		array( 'School', 'Country', 'Administrator', 'Semester', 'Report', 'Drafted', 'Last edited', 'Approved', 'Students in progress' ),
		array( 'Example Test College (Test)', 'Polska', '', 'January to June 2026', 'Draft', '2026-09-03', '2026-09-03', '', '0' ),
	),
	array( $long, 'România', '', 'July to December 2025', 'Not drafted', '', '', '', '1' ),
	array( 'Wyższa Szkoła Górnołąćka', 'Polska', 'Piotr Admin', 'July to December 2025', 'Approved', '2026-01-10', '2026-02-01', '2026-02-01', '0' ),
) );
$file = static function ( $uid, $nonce ) {
	$GLOBALS['uid'] = $uid;
	$_REQUEST       = array( '_wpnonce' => $nonce );
	$_GET           = $_REQUEST;
	$_POST          = $_REQUEST;
	try { View::handle_csv(); } catch ( Exception $e ) { $_GET = $_POST = $_REQUEST = array(); return $e->getMessage(); }
	return 'sent';
};
$good = 'nonce-' . View::ACTION_CSV;
ck( 'refused without the nonce, then to a member, then while the site does not keep the record', array( has( $file( 40, 'bad' ), 'permission' ), has( $file( 40, $good ), 'permission' ), ( static function () use ( $file, $good ) { $GLOBALS['on_site'] = false; $said = $file( 7, $good ); $GLOBALS['on_site'] = true; return has( $said, 'listed here only once' ); } )() ), array( false, true, true ) );
ck( 'the list\'s choices go into the file\'s form', array( has( page( array( 'wpcpm_reports_show' => 'due', 'wpcpm_reports_country' => 'România' ) ), '<input type="hidden" name="wpcpm_reports_country" value="România" />' ), has( $html, 'name="action" value="' . View::ACTION_CSV . '"' ) ), array( true, true ) );
ck( 'on a site with plain addresses the search brings the dashboard\'s page, or it would open the site\'s home page', wpcpm_test_search_fields( wpcpm_test_on_plain_addresses( static function () { return page( array( 'wpcpm_reports_show' => 'review' ) ); } ) ), array( 'page_id' => '42', 'wpcpm_view' => 'institution-reports', 'wpcpm_reports_show' => 'review' ) );

ck( 'the head ends in the way to the setting it names', substr_count( page(), ' ' . WPCPM_Settings_View::link( 'agreements-reports', 'Change when reports are drafted' ) . '</p>' ), 1 );

printf( "\n%s\n", $fails ? "{$fails} FAILED ({$total} checks)" : "ALL PASS ({$total} checks)" );
exit( $fails ? 1 : 0 );
