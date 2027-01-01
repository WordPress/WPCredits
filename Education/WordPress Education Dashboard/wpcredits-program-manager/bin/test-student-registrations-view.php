<?php
/**
 * The Registrations view of the Administrator Dashboard (1.123.140): what the wp-admin Students screen's Registrations
 * tab held, as a list with a page for each form sent.
 *
 * - **A student who says they registered is found**, whatever became of the form: All holds the ones not confirmed too,
 *   and a search says how many more it finds under Spam.
 * - **A row says what happened in one line**, and leads to the student the form became.
 * - **A press comes back where it was made**, to the list as it stood or to the form's own page, with its outcome.
 * - **Nothing is deleted without a question**, with scripts off too.
 *
 * The registrations, their states and the handlers are the plugin's own; the mail and the enrollments are stand-ins.
 *
 * Run: php bin/test-student-registrations-view.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/student-forms.php';
require_once __DIR__ . '/stubs/settings-link.php';

if ( ! file_exists( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registrations-view.php' ) ) {
	ck( 'the Registrations view is built', false, true );
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registrations-view.php';

class_alias( 'WPCPM_Student_Registrations_View', 'View' );
class_alias( 'WPCPM_Student_Registrations_Tab', 'Tab' );
class_alias( 'WPCPM_Student_Registration', 'Reg' );

const HERE = 'https://example.test/administrator-dashboard/?wpcpm_view=student-registrations';

/** The form's answers of an invented student. */
function answers( $name, $email, array $more = array() ) {
	return array_merge(
		array(
			'name'        => $name,
			'email'       => $email,
			'institution' => 'recINSTITUTION001',
			'study'       => 'technology & engineering',
			'tutor'       => '',
			'tutor_email' => '',
			'start'       => '2026-12-01',
			'end'         => '2027-03-31',
			'hours'       => '150',
			'languages'   => array( 'Polish', 'English' ),
			'preferred'   => 'English',
			'access'      => '',
			'english'     => true,
		),
		$more
	);
}
/** One form, in a state, sent on a day, with what the site noted on it. */
function sent( $name, $state, $day, array $outcome = array(), array $signals = array(), array $more = array() ) {
	$id = Reg::store( answers( 'Example ' . $name, strtolower( $name ) . '@example.test', $more ), 'spam' === $state || 'unconfirmed' === $state ? $state : 'waiting', $signals, array( 'at' => strtotime( $day . ' 10:00:00 UTC' ), 'sentence' => 'I agree to the Privacy Policy.', 'ip' => '203.0.113.0', 'agent' => 'Test browser' ) );
	if ( ! in_array( $state, array( 'waiting', 'spam', 'unconfirmed' ), true ) ) {
		Reg::set_state( $id, $state, $outcome );
	} elseif ( array() !== $outcome ) {
		update_post_meta( $id, Reg::META_OUTCOME, array_merge( Reg::outcome_of( Reg::registration( $id ) ), $outcome ) );
	}
	update_post_meta( $id, Reg::META_SENT_ON, strtotime( $day . ' 10:00:00 UTC' ) );
	return $id;
}
/** An enrollment on the list of students. */
function enrollment( $key, $state, $user = 0 ) {
	return array( 'key' => $key, 'post_id' => 1, 'user_id' => $user, 'name' => $key, 'state' => $state );
}
/**
 * Ada became a student on the site; Bob before the record moved; Cid could not be added; Dan is held; Eve waits; Fay did
 * not confirm; Gus is spam; Hal has an account; Ida is of a test school; Jan registered twice.
 */
function here() {
	$GLOBALS['posts']    = array();
	$GLOBALS['pmeta']    = array();
	$GLOBALS['umeta']    = array();
	$GLOBALS['users']    = array();
	$GLOBALS['opts']     = array( 'date_format' => 'F j, Y', 'time_format' => 'H:i' );
	$GLOBALS['next_id']  = 500;
	$GLOBALS['uid']      = 9;
	$GLOBALS['manage']   = array( 9 );
	$GLOBALS['settings'] = array( 'people_on_site' => true, 'application_spam_days' => 30, 'application_rejected_days' => 365 );
	an_account( 9, 'Example Admin', 'admin@example.test', array( 'administrator' ) );
	update_option( WPCPM_Institutions_Index::OPT_NAME, array( 'v' => WPCPM_Institutions_Index::VERSION, 'read' => 1, 'rows' => array(
		'recINSTITUTION001' => array( 'record_id' => 'recINSTITUTION001', 'name' => 'Example University', 'stage' => 'Confirmed' ),
		'recINSTITUTION005' => array( 'record_id' => 'recINSTITUTION005', 'name' => 'TEST - Example institution', 'stage' => 'Confirmed' ),
	) ) );
	$GLOBALS['enrollments'] = array( enrollment( 'enrSITE0000000001', 'registered' ), enrollment( 'recSTUDENTROW0002', 'enrolled' ), enrollment( 'recSTUDENTROW0008', 'graduated', 208 ) );
	$ids        = array();
	$ids['ada'] = sent( 'Ada', 'written', '2026-12-01', array( 'enrollment' => 'enrSITE0000000001' ) );
	$ids['bob'] = sent( 'Bob', 'written', '2026-12-02', array( 'record' => 'recSTUDENTROW0002' ) );
	$ids['cid'] = sent( 'Cid', 'failed', '2026-12-03', array( 'error' => 'wpcpm_enr_write', 'tries' => 3, 'tried_at' => strtotime( '2026-12-06 11:30:00 UTC' ) ) );
	$ids['dan'] = sent( 'Dan', 'waiting', '2026-12-04', array(), array( WPCPM_Student_Registration_Process::SIGNAL_HELD ) );
	$ids['eve'] = sent( 'Eve', 'waiting', '2026-12-05' );
	$ids['fay'] = sent( 'Fay', 'unconfirmed', '2026-12-06' );
	$ids['gus'] = sent( 'Gus', 'spam', '2026-12-07' );
	$ids['hal'] = sent( 'Hal', 'account', '2026-12-08', array( 'user' => 208 ) );
	$ids['ida'] = sent( 'Ida', 'written', '2026-12-09', array( 'record' => 'recGONE0000000001' ), array(), array( 'institution' => 'recINSTITUTION005' ) );
	return $ids;
}
/** The view, as a request of its own. */
function page( array $get = array() ) {
	View::forget();
	return drawn( static function () { View::render( array( 'page_name' => '<h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1>', 'messages' => static function () { echo '<!--messages-->'; } ) ); }, $get );
}
/** The first table's rows: the words of each cell. */
function rows_in( $html ) {
	$out  = array();
	$body = (string) strstr( (string) strstr( $html . '</table>', '</table>', true ), '<tbody' );
	preg_match_all( '#<tr[^>]*>(.*?)</tr>#s', $body, $m );
	foreach ( $m[1] as $row ) {
		preg_match_all( '#<t[hd][^>]*>(.*?)</t[hd]>#s', $row, $cells );
		$out[] = array_map( 'plain', $cells[1] );
	}
	return $out;
}
/** The names on the list, in its order. */
function names_in( $html ) {
	return array_map( static function ( $row ) { return explode( ' ', $row[0] )[1]; }, rows_in( $html ) );
}
/** A press, with the way back the page's form carries: its status and where it goes. */
function press( $html, $action, $id, array $more = array() ) {
	return pressed( $html, $action, Tab::FIELD_REGISTRATION, $id, array( 'WPCPM_Student_Registrations_Tab', array( Tab::ACTION_WRITE => 'handle_write', Tab::ACTION_RESTORE => 'handle_restore', Tab::ACTION_DELETE => 'handle_delete', Tab::ACTION_SPAM => 'handle_spam' )[ $action ] ), $more );
}

echo "\n=== The list ===\n";

$ids = here();
$all = page();

ck( 'all of them but spam, the last one sent first', names_in( $all ), array( 'Ida', 'Hal', 'Fay', 'Eve', 'Dan', 'Cid', 'Bob', 'Ada' ) );
$GLOBALS['manage'] = array();
ck( 'nothing is drawn for an account without the capability', page(), '' );
$ids = here();
$GLOBALS['settings']['people_on_site'] = false;
ck( 'the view is there only while the site keeps the record', array( View::shown(), page() ), array( false, '' ) );
$ids = here();
ck( 'the head names the page and what needs an Administrator', array( says( $all, 'Registrations' ), says( $all, '2 registrations need you.' ) ), array( true, true ) );
ck( 'the line over the list counts them, a test school\'s apart', says( $all, '7 registrations and 1 of a test school' ), true );
preg_match( '#<div class="wpcpm-ui-bar">.*?</div>#s', $all, $bar );
ck( 'the filter: each set and how many it holds, a test school\'s left out', plain( $bar[0] ?? '' ), 'All 7 Needs you 2 Waiting 1 Not confirmed 1 Spam 1' );

$sets = array();
foreach ( array( 'needs', 'waiting', 'unconfirmed', 'spam', 'no-such-set' ) as $set ) { $sets[ $set ] = names_in( page( array( 'wpcpm_registrations_show' => $set ) ) ); }
ck( 'each set holds its own, and one that is not a set is All', $sets, array( 'needs' => array( 'Dan', 'Cid' ), 'waiting' => array( 'Eve' ), 'unconfirmed' => array( 'Fay' ), 'spam' => array( 'Gus' ), 'no-such-set' => array( 'Ida', 'Hal', 'Fay', 'Eve', 'Dan', 'Cid', 'Bob', 'Ada' ) ) );

echo "\n=== A row ===\n";

$row = array();
foreach ( rows_in( $all ) as $cells ) { $row[ strtolower( explode( ' ', $cells[0] )[1] ) ] = $cells; }
foreach ( rows_in( page( array( 'wpcpm_registrations_show' => 'spam' ) ) ) as $cells ) { $row['gus'] = $cells; }

ck( 'who, where, when, what happened and where the student is now', $row['ada'], array( 'Example Ada ada@example.test', 'Example University', 'December 1, 2026', 'Added Now: Waiting for a decision', 'Open the student Example Ada' ) );
ck( 'one added before the record moved leads to its student too', array( $row['bob'][3], $row['bob'][4] ), array( 'Added Now: Enrolled', 'Open the student Example Bob' ) );
ck( 'one whose student the record holds no more says so, and offers nothing', array( $row['ida'][1], $row['ida'][3], $row['ida'][4] ), array( 'TEST - Example institution Test', 'Added The student is no longer on the site\'s record.', '' ) );
ck( 'one that could not be added says why and offers another try', array( $row['cid'][3], $row['cid'][4] ), array( 'Could not be added The site could not save the enrollment.', 'Try again Example Cid' ) );
ck( 'a held one says why, and leads to its form: it is read before it is added', array( $row['dan'][3], $row['dan'][4] ), array( 'Held for you More than 200 registrations arrived that day, so this one waits for you.', 'Read the form Example Dan' ) );
ck( 'one that waits for the hourly run needs nobody', array( $row['eve'][3], $row['eve'][4] ), array( 'Waiting The student could not be added yet. The site tries again every hour.', '' ) );
ck( 'one not confirmed says what will happen to it', array( 0 === strpos( $row['fay'][3], 'Not confirmed ' ), strlen( $row['fay'][3] ) > 30, $row['fay'][4] ), array( true, true, '' ) );
ck( 'one whose address has an account leads to that student', array( $row['hal'][3], $row['hal'][4] ), array( 'Has an account already Now: Graduated', 'Open the student Example Hal' ) );
ck( 'spam can be put back or deleted', array( $row['gus'][3], $row['gus'][4] ), array( 'Spam', 'Put back Example Gus Delete for good Example Gus' ) );
ck( 'the tones: red for what needs somebody, amber for what waits, green for added, none for the rest',
	array_map( static function ( $words ) use ( $all ) { return 1 === preg_match( '#<span class="wpcpm-status([^"]*)"[^>]*>' . $words . '</span>#', $all, $m ) ? trim( $m[1] ) : 'no tag'; }, array( 'Could not be added', 'Held for you', 'Waiting', 'Added', 'Not confirmed' ) ),
	array( 'wpcpm-status--red', 'wpcpm-status--red', 'wpcpm-status--amber', 'wpcpm-status--green', '' ) );
ck( 'the name opens the form\'s own page', false !== strpos( $all, '<a href="' . esc_url( HERE . '&wpcpm_registrations_one=' . $ids['cid'] ) . '">' ), true );
ck( 'the button opens the student\'s own page', false !== strpos( $all, esc_url( 'https://example.test/administrator-dashboard/?wpcpm_view=students&wpcpm_enrollment=recSTUDENTROW0002' ) ), true );
ck( 'nothing on the page names or links Airtable', array( stripos( $all, 'airtable' ), stripos( $all, 'to be written' ) ), array( false, false ) );

$jan = sent( 'Jan', 'written', '2026-12-10', array( 'record' => 'recSTUDENTROW0002' ) );
$two = Reg::store( array(), 'waiting', array(), array() );
Reg::set_state( $two, 'already', array() );
update_post_meta( $two, Reg::META_FIRST, $jan );
update_post_meta( $two, Reg::META_SENT_ON, strtotime( '2026-12-11 10:00:00 UTC' ) );
$again = rows_in( page() )[0];
ck( 'a second form from one address is named by the first, and leads to its student', array( $again[0], $again[1], $again[3], $again[4] ), array( 'Example Jan jan@example.test', 'Example University', 'Registered already Now: Enrolled. Earlier registration', 'Open the student Example Jan' ) );
$to_first = static function ( array $asked ) use ( $jan ) { return preg_match( '#<a href="([^"]*)">Earlier registration</a>#', page( $asked ), $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : ''; };
ck( 'Registered already links the earlier registration, from the list with the reader\'s search, and from its own page', array( $to_first( array( 'wpcpm_registrations_find' => 'jan' ) ), $to_first( array( 'wpcpm_registrations_one' => (string) $two ) ) ), array( HERE . '&wpcpm_registrations_one=' . $jan . '&wpcpm_registrations_find=jan', HERE . '&wpcpm_registrations_one=' . $jan ) );
ck( 'no other registration has one', substr_count( page(), '>Earlier registration</a>' ), 1 );

$mail = here();
update_post_meta( $mail['ada'], Reg::META_SIGNALS, array( WPCPM_Student_Registration_Process::SIGNAL_MAIL_FAILED ) );
ck( 'an email that did not go is said on the row', says( implode( ' ', rows_in( page() )[7] ), 'The email to the student could not be sent.' ), true );

$ids = here();
$kay = sent( 'Kay', 'unconfirmed', gmdate( 'Y-m-d' ), array( 'confirm_mail' => 'ceiling' ) );
$GLOBALS['posts'][ $kay ]->post_date     = gmdate( 'Y-m-d H:i:s' );
$GLOBALS['posts'][ $kay ]->post_date_gmt = gmdate( 'Y-m-d H:i:s' );
$late = rows_in( page( array( 'wpcpm_registrations_show' => 'unconfirmed' ) ) )[0][3] ?? '';
ck( 'one whose email is still to go out does not read as a student who did not confirm', array( 0 === strpos( $late, 'Email not sent yet The email with the link to confirm is not sent yet. The site tries again every hour until ' ), false !== strpos( $late, ' After that day the student has to send the form again.' ) ), array( true, true ) );

$ids = here();
update_post_meta( $ids['fay'], Reg::META_STATE, Reg::STATE_PUBLISHING );
ck( 'one whose answers are still being stored stands with those not confirmed, with nothing to press', array( names_in( page( array( 'wpcpm_registrations_show' => 'unconfirmed' ) ) ), says( page( array( 'wpcpm_registrations_show' => 'unconfirmed' ) ), 'Not confirmed' ), substr_count( page( array( 'wpcpm_registrations_show' => 'unconfirmed' ) ), 'name="action"' ) ), array( array( 'Fay' ), true, 0 ) );
$ids = here();

echo "\n=== Finding somebody ===\n";

$ids = here();
$by  = static function ( $words, $show = '' ) { return page( array( 'wpcpm_registrations_find' => $words, 'wpcpm_registrations_show' => $show ) ); };
ck( 'by a part of the name, in any letters', names_in( $by( 'exaMPLE a' ) ), array( 'Ada' ) );
ck( 'by the address', names_in( $by( 'fay@example' ) ), array( 'Fay' ) );
ck( 'one that is not there', array( names_in( $by( 'nobody' ) ), says( $by( 'nobody' ), 'No registration matches.' ) ), array( array(), true ) );
$spam = $by( 'gus' );
ck( 'on a site with plain addresses the search brings the dashboard\'s page, or it would open the site\'s home page', wpcpm_test_search_fields( wpcpm_test_on_plain_addresses( static function () { return page( array( 'wpcpm_registrations_show' => 'needs' ) ); } ) ), array( 'page_id' => '42', 'wpcpm_view' => 'student-registrations', 'wpcpm_registrations_show' => 'needs' ) );
ck( 'one the site took for spam is pointed to, with the search kept', array( names_in( $spam ), says( $spam, 'No registration matches. Searched for "gus" under All. Show 1 under Spam' ), false !== strpos( $spam, esc_url( HERE . '&wpcpm_registrations_show=spam&wpcpm_registrations_find=gus' ) ) ), array( array(), true, true ) );
$fail = $by( 'ada', 'needs' );
ck( 'a search with no result in one set says where it looked and what All holds, once', array( says( $fail, 'No registration matches. Searched for "ada" under Needs you. Show 1 under All' ) && ! says( $fail, 'more match' ), false !== strpos( $fail, esc_url( HERE . '&wpcpm_registrations_find=ada' ) ) ), array( true, true ) );
ck( 'one that no set holds: that All holds none either', says( $by( 'nobody', 'needs' ), 'No registration matches. Searched for "nobody" under Needs you. None under All either.' ), true );
ck( 'and nothing is said when there is nothing more', array( says( $by( 'ada' ), 'under Spam' ), says( page(), 'under Spam' ) ), array( false, false ) );
$chosen = $by( 'ada' );
ck( 'what was typed stays in the field, and one press takes it away', array( false !== strpos( $chosen, 'value="ada"' ), false !== strpos( $chosen, 'href="' . esc_url( HERE ) . '"' ) ), array( true, true ) );

$since = static function ( $day, array $more = array() ) { return page( array( 'wpcpm_registrations_from' => $day ) + $more ); };
$late  = $since( '2026-12-04' );
$counts = static function ( $html ) { preg_match_all( '#<span class="wpcpm-ui-count">([^<]*)<#', $html, $m ); return $m[1]; };
ck( 'Sent on or after keeps that day and the later ones, newest first', names_in( $late ), array( 'Ida', 'Hal', 'Fay', 'Eve', 'Dan' ) );
ck( 'the list\'s own count follows it, the filter\'s counts stay those of the whole sets, as under a search', array( says( $late, '4 registrations and 1 of a test school' ), $counts( $late ), $counts( page() ) ), array( true, array( '7', '2', '1', '1', '1' ), array( '7', '2', '1', '1', '1' ) ) );
ck( 'one field, which keeps the day, and the chip that says it, with the way to take it off', array( preg_match_all( '#<input[^>]* type="date"[^>]* name="wpcpm_registrations_from"[^>]* value="2026-12-04"|<input[^>]* name="wpcpm_registrations_from"[^>]* type="date"[^>]* value="2026-12-04"#', $late ), says( $late, 'Sent on or after: December 4, 2026' ), false !== strpos( $late, 'href="' . esc_url( HERE ) . '"' ) ), array( 1, true, true ) );
ck( 'the sets, the headings, a registration\'s page and its way back, and a press keep it', array(
	false !== strpos( $late, esc_url( HERE . '&wpcpm_registrations_show=needs&wpcpm_registrations_from=2026-12-04' ) ),
	1 === preg_match( '#href="[^"]*wpcpm_registrations_from=2026-12-04[^"]*wpcpm_registrations_sort=student#', $late ),
	false !== strpos( $late, esc_url( HERE . '&wpcpm_registrations_one=' . $ids['dan'] . '&wpcpm_registrations_from=2026-12-04' ) ),
	false !== strpos( page( array( 'wpcpm_registrations_one' => (string) $ids['dan'], 'wpcpm_registrations_from' => '2026-12-04' ) ), 'href="' . esc_url( HERE . '&wpcpm_registrations_from=2026-12-04' ) . '"' ),
	false !== strpos( $since( '2026-12-02', array( 'wpcpm_registrations_show' => 'needs' ) ), '[wpcpm_registrations_from]" value="2026-12-02"' ),
), array( true, true, true, true, true ) );
ck( 'with the search and the set, both stand', array( names_in( $since( '2026-12-04', array( 'wpcpm_registrations_find' => 'cid' ) ) ), says( $since( '2026-12-04', array( 'wpcpm_registrations_find' => 'cid', 'wpcpm_registrations_show' => 'needs' ) ), 'No registration matches. Searched for "cid" under Needs you, with Sent on or after: December 4, 2026. None under All either.' ) ), array( array(), true ) );
ck( 'a later day than any: where it looked', says( $since( '2027-02-01' ), 'No registration matches. Looked under All, with Sent on or after: February 1, 2027.' ), true );
ck( 'a value that is no day narrows nothing, and is not said as chosen', array( count( names_in( $since( '2026-02-31' ) ) ), count( names_in( $since( 'yesterday' ) ) ), says( $since( 'yesterday' ), 'Sent on or after:' ) ), array( 8, 8, false ) );
$sorted = static function ( $sort, $dir ) { return names_in( page( array( 'wpcpm_registrations_sort' => $sort, 'wpcpm_registrations_dir' => $dir ) ) ); };
ck( 'the order: by the student, by the institution, by the day', array( $sorted( 'student', 'asc' ), $sorted( 'institution', 'desc' )[0], $sorted( 'sent', 'asc' )[0] ), array( array( 'Ada', 'Bob', 'Cid', 'Dan', 'Eve', 'Fay', 'Hal', 'Ida' ), 'Ida', 'Ada' ) );

foreach ( range( 1, 55 ) as $n ) { sent( 'More' . $n, 'written', '2026-11-01', array( 'record' => 'recSTUDENTROW0002' ) ); }
$first = page();
$many = $since( '2026-11-01' );
ck( 'its pages follow it: none past the last row it leaves', array( count( rows_in( $since( '2026-12-04', array( 'wpcpm_registrations_page' => '4' ) ) ) ), false !== strpos( $many, 'wpcpm_registrations_from=2026-11-01&#038;wpcpm_registrations_page=2' ) ), array( 5, true ) );
ck( 'more than one page: twenty rows and the way to the next', array( count( rows_in( $first ) ), false !== strpos( $first, 'wpcpm_registrations_page=2' ), count( rows_in( page( array( 'wpcpm_registrations_page' => '4' ) ) ) ) ), array( 20, true, 3 ) );

echo "\n=== Nothing there ===\n";

$ids = here();
$GLOBALS['posts'] = array();
ck( 'an empty list says what would be on it', array_map( static function ( $set ) { preg_match( '#<p class="wpcpm-ui-list__empty">(.*?)</p>#s', page( array( 'wpcpm_registrations_show' => $set ) ), $m ); return plain( $m[1] ?? '' ); }, array( '', 'needs', 'spam' ) ), array( 'Nobody has registered through the form on the site yet.', 'No registration needs you.', 'No registration was taken for spam.' ) );
ck( 'and the head asks for nothing', says( page(), 'No registration needs you.' ), true );

echo "\n=== One registration's page ===\n";

$ids = here();
$one = page( array( 'wpcpm_registrations_one' => (string) $ids['cid'], 'wpcpm_registrations_show' => 'needs', 'wpcpm_registrations_find' => 'cid' ) );

ck( 'its name, where it got to and the facts', array( says( $one, 'Example Cid' ), says( $one, 'Could not be added' ), says( $one, 'cid@example.test' ), says( $one, 'Example University' ), says( $one, 'Sent December 3, 2026' ) ), array( true, true, true, true, true ) );
ck( 'what happened, with the tries', array( says( $one, 'The site could not save the enrollment.' ), says( $one, 'Tried 3 times, last on December 6, 2026 13:30.' ) ), array( true, true ) );
ck( 'every answer, one not given in words', array( says( $one, 'technology & engineering' ), says( $one, 'Polish, English' ), says( $one, 'Agreed' ), says( $one, 'No answer' ) ), array( true, true, true, true ) );
ck( 'a day answered is written as the site writes a day', array( says( $one, 'December 1, 2026' ), says( $one, '2026-12-01' ) ), array( true, false ) );
ck( 'the address is said once, among the answers', substr_count( $one, 'cid@example.test' ), 1 );
ck( 'the consent, when and from where', array( says( $one, 'I agree to the Privacy Policy.' ), says( $one, 'December 3, 2026 12:00' ), says( $one, '203.0.113.0' ) ), array( true, true, true ) );
ck( 'the way back is to the list as it stood', false !== strpos( $one, 'href="' . esc_url( HERE . '&wpcpm_registrations_show=needs&wpcpm_registrations_find=cid' ) . '"' ), true );
$over = static function ( $html ) { return 1 === preg_match( '#<h2 class="wpcpm-ui-h">Decide</h2>(?:<span class="wpcpm-status [^"]*--amber[^"]*">.*?Needs you</span></div>)?<p class="wpcpm-ui-intro">([^<]*)</p><div class="wpcpm-ui-actions">#', $html, $m ) ? plain( $m[1] ) : ''; };
$orange = array_map( static function ( $who ) use ( $ids ) { return false !== strpos( page( array( 'wpcpm_registrations_one' => (string) $ids[ $who ] ) ), 'wpcpm-ui-decide--waits' ); }, array( 'cid', 'dan', 'eve', 'fay', 'ada', 'bob', 'gus' ) );
ck( 'the decision is an orange notice while it is the reader\'s: one that failed and one held, and no other', $orange, array( true, true, false, false, false, false, false ) );
$stages_of = static function ( $id ) {
	preg_match_all( '#<li class="([^"]*)"([^>]*)>(.*?)</li>#s', (string) strstr( (string) strstr( page( array( 'wpcpm_registrations_one' => (string) $id ) ), '<ol class="wpcpm-ui-stages"' ), '</ol>', true ), $m, PREG_SET_ORDER );
	return array_map( static function ( $li ) { return ( false !== strpos( $li[1], '--done' ) ? 'done: ' : ( false !== strpos( $li[2], 'aria-current="step"' ) ? 'now: ' : 'later: ' ) ) . trim( (string) preg_replace( '#\s+#', ' ', plain( str_replace( '<', ' <', $li[3] ) ) ) ); }, $m );
};
$where = static function ( $id ) use ( $stages_of ) { return implode( ' ', array_map( static function ( $said ) { return strstr( $said, ':', true ); }, $stages_of( $id ) ) ); };
// The first step by what became of the link: one that works, one still to be sent, and one that no link can confirm.
$fay_was = array( $GLOBALS['posts'][ $ids['fay'] ]->post_date, $GLOBALS['posts'][ $ids['fay'] ]->post_date_gmt, get_post_meta( $ids['fay'], Reg::META_OUTCOME, true ), get_post_meta( $ids['fay'], Reg::META_CONFIRM, true ) );
ck( 'one whose link has ended has no steps: no link confirms it any more', $stages_of( $ids['fay'] ), array() );
$GLOBALS['posts'][ $ids['fay'] ]->post_date     = gmdate( 'Y-m-d H:i:s' );
$GLOBALS['posts'][ $ids['fay'] ]->post_date_gmt = gmdate( 'Y-m-d H:i:s' );
foreach ( array( 'superseded', 'failed' ) as $sent ) {
	update_post_meta( $ids['fay'], Reg::META_OUTCOME, array( 'confirm_mail' => $sent ) );
	ck( 'nor has one that a later registration replaced, or whose email could not be sent: ' . $sent, array( Reg::link_fate( get_post( $ids['fay'] ) )['fate'], $stages_of( $ids['fay'] ) ), array( 'superseded' === $sent ? 'newer' : 'unsent', array() ) );
}
update_post_meta( $ids['fay'], Reg::META_OUTCOME, array( 'confirm_mail' => 'ceiling' ) );
ck( 'one whose link is still to be sent says so', $stages_of( $ids['fay'] )[0] ?? '', 'now: 1 They confirm their address The email with the link is not sent yet. The site tries again every hour.' );
update_post_meta( $ids['fay'], Reg::META_STATE, Reg::STATE_PUBLISHING );
ck( 'and so does one the site is still storing', $stages_of( $ids['fay'] )[0] ?? '', 'now: 1 They confirm their address The student gets an email with a link to confirm. The site sends it within the hour.' );
update_post_meta( $ids['fay'], Reg::META_STATE, Reg::STATE_UNCONFIRMED );
update_post_meta( $ids['fay'], Reg::META_OUTCOME, array( 'confirm_mail' => 'sent' ) );
update_post_meta( $ids['fay'], Reg::META_CONFIRM, array( 'hash' => str_repeat( 'a', 64 ), 'expires' => time() + 3600 ) );
ck( 'the three steps to an enrolled student, and the one it is at', $stages_of( $ids['fay'] ), array( 'now: 1 They confirm their address The link in their email works for three days.', 'later: 2 The site adds them This happens by itself. You get the email "New student registered".', 'later: 3 You enroll them Press Enroll on the student\'s page. The site sends the welcome email.' ) );
list( $GLOBALS['posts'][ $ids['fay'] ]->post_date, $GLOBALS['posts'][ $ids['fay'] ]->post_date_gmt ) = $fay_was;
update_post_meta( $ids['fay'], Reg::META_OUTCOME, $fay_was[2] );
update_post_meta( $ids['fay'], Reg::META_CONFIRM, $fay_was[3] );
ck( 'by the registration, and once it is a student by the student', array_map( $where, array_intersect_key( $ids, array_flip( array( 'ada', 'bob', 'cid', 'dan', 'eve', 'gus', 'ida' ) ) ) ), array( 'ada' => 'done done now', 'bob' => 'done done done', 'cid' => 'done now later', 'dan' => 'done now later', 'eve' => 'done now later', 'gus' => '', 'ida' => '' ) );
$steps_then = array();
foreach ( array( 'registered', 'enrolled', 'paused', 'pending', 'graduated', 'dropped_out', 'not_moving_forward', 'failed' ) as $state ) {
	$GLOBALS['enrollments'][0]['state'] = $state;
	$steps_then[ $state ] = $where( $ids['ada'] );
}
$GLOBALS['enrollments'][0]['state'] = 'registered';
ck( 'all three are done for a student who is enrolled, paused, waiting to graduate or graduated; one who did not go on has no steps', $steps_then, array( 'registered' => 'done done now', 'enrolled' => 'done done done', 'paused' => 'done done done', 'pending' => 'done done done', 'graduated' => 'done done done', 'dropped_out' => '', 'not_moving_forward' => '', 'failed' => '' ) );
ck( 'the step that waits for the reader says what to press: one held, one the site could not add', array( $stages_of( $ids['dan'] )[1], $stages_of( $ids['cid'] )[1] ), array( 'now: 2 The site adds them The site holds this one for you. Press Add now if the student is real.', 'now: 2 The site adds them The site could not do it. Read why above, then press Try again.' ) );
ck( 'over the buttons: what the one there is does, and who is emailed', array( $over( $one ), $over( page( array( 'wpcpm_registrations_one' => (string) $ids['dan'] ) ) ), says( $one, 'Add now' ) ), array( 'Try again adds the student at once and emails them, or says why it could not. If the address is registered already, they are emailed that. Mark as spam emails nobody.', 'Add now adds the student at once and emails them, or says why it could not. If the address is registered already, they are emailed that. Mark as spam emails nobody.', false ) );
ck( 'and for one in Spam, on its page and over the list', array( $over( page( array( 'wpcpm_registrations_one' => (string) $ids['gus'] ) ) ), says( page( array( 'wpcpm_registrations_show' => 'spam' ) ), 'Put back sends the student a link, unless one they hold still works or they have registered again since. The registration counts once they open it. Delete for good emails nobody.' ), says( page( array( 'wpcpm_registrations_show' => 'needs' ) ), 'Try again adds the student at once and emails them, or says why it could not.' ) ), array( 'Put back sends the student a link, unless one they hold still works or they have registered again since. The registration counts once they open it. Delete for good emails nobody.', true, true ) );
ck( 'the list itself is not drawn', false !== strpos( $one, 'role="search"' ), false );
$ada = page( array( 'wpcpm_registrations_one' => (string) $ids['ada'] ) );
ck( 'one that became a student leads there, and offers no press', array( says( $ada, 'Open the student' ), false !== strpos( $ada, '<form' ) ), array( true, false ) );
$gone = page( array( 'wpcpm_registrations_one' => '99999' ) );
ck( 'one the site holds no more says so over the list', array( says( $gone, 'That registration is no longer kept.' ), count( rows_in( $gone ) ) ), array( true, 8 ) );
ck( 'a post that is no registration is not one', says( page( array( 'wpcpm_registrations_one' => (string) wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'A page' ) ) ) ), 'That registration is no longer kept.' ), true );

$ids = here();
$GLOBALS['enrollments'][] = array( 'email' => 'hal@example.test' ) + enrollment( 'recSTUDENTROW0009', 'enrolled', 209 );
$hal = rows_in( page( array( 'wpcpm_registrations_find' => 'hal' ) ) )[0];
ck( 'the account it was filed under comes before a later student with the same address', $hal[3], 'Has an account already Now: Graduated' );

echo "\n=== The presses ===\n";

$ids  = here();
$list = page( array( 'wpcpm_registrations_show' => 'spam', 'wpcpm_registrations_find' => 'gus' ) );
ck( 'deleting asks first in the browser, by name', 1 === preg_match( '#data-wpcpm-confirm="Delete the registration of Example Gus for good\? It cannot be brought back\."#', $list ), true );
$asked = press( $list, Tab::ACTION_DELETE, $ids['gus'] );
ck( 'and on a page of its own where the browser did not', array( is_array( $asked ) && 0 === strpos( (string) $asked[1], 'wp_die: ' ), null !== Reg::registration( $ids['gus'] ) ), array( true, true ) );
$yes = array( WPCPM_Request::CONFIRMED => WPCPM_Request::CONFIRMED_VALUE );
ck( 'answered, it deletes and comes back to the list as it stood', array( press( $list, Tab::ACTION_DELETE, $ids['gus'], $yes ), Reg::registration( $ids['gus'] ) ), array( array( 'sreg-deleted', 'redirect: ' . HERE . '&wpcpm_registrations_show=spam&wpcpm_registrations_find=gus' ), null ) );
$told = page( array( 'wpcpm_registrations_show' => 'spam' ) );
ck( 'the list says so, once', array( says( $told, 'The registration of Example Gus is deleted for good.' ), says( page( array( 'wpcpm_registrations_show' => 'spam' ) ), 'deleted for good.' ) ), array( true, false ) );

$ids = here();
$own = page( array( 'wpcpm_registrations_one' => (string) $ids['gus'], 'wpcpm_registrations_show' => 'spam' ) );
ck( 'a press on the form\'s own page comes back to it', press( $own, Tab::ACTION_DELETE, $ids['gus'], $yes ), array( 'sreg-deleted', 'redirect: ' . HERE . '&wpcpm_registrations_show=spam&wpcpm_registrations_one=' . $ids['gus'] ) );
$left = page( array( 'wpcpm_registrations_show' => 'spam', 'wpcpm_registrations_one' => (string) $ids['gus'] ) );
ck( 'which, deleted, is the list with the outcome alone', array( says( $left, 'The registration of Example Gus is deleted for good.' ), says( $left, 'no longer kept' ) ), array( true, false ) );

$ids = here();
ck( 'a press on a set with nothing looked for comes back to it', press( page( array( 'wpcpm_registrations_show' => 'spam' ) ), Tab::ACTION_DELETE, $ids['gus'], $yes ), array( 'sreg-deleted', 'redirect: ' . HERE . '&wpcpm_registrations_show=spam' ) );
$ids = here();
$_POST = array( 'action' => Tab::ACTION_DELETE, Tab::FIELD_REGISTRATION => (string) $ids['gus'], '_wpnonce' => wp_create_nonce( Tab::ACTION_DELETE . '_' . $ids['gus'] ), WPCPM_Request::CONFIRMED => WPCPM_Request::CONFIRMED_VALUE );
$_REQUEST = $_POST;
ck( 'a press from the old screen, left open since before it moved, comes to the new page', run( array( 'WPCPM_Student_Registrations_Tab', 'handle_delete' ) )['stop'], 'redirect: https://example.test/administrator-dashboard/?wpcpm_view=student-registrations' );
$_POST = array();

$ids  = here();
$list = page( array( 'wpcpm_registrations_show' => 'needs' ) );
$own  = page( array( 'wpcpm_registrations_one' => (string) $ids['cid'], 'wpcpm_registrations_show' => 'needs' ) );
$mark = 'value="' . Tab::ACTION_SPAM . '"';
ck( 'one that is no student\'s is marked as spam on its own page, where the answers are read, and not in the list', array( substr_count( $own, $mark ), substr_count( $list, $mark ), says( $list, 'To add one held for you, or to mark one as spam, open it first.' ) ), array( 1, 0, true ) );
ck( 'the press moves it to Spam, says so by name, and comes back to it', array( press( $own, Tab::ACTION_SPAM, $ids['cid'] ), Reg::state_of( Reg::registration( $ids['cid'] ) ), (int) get_post_meta( $ids['cid'], Reg::META_SETTLED, true ) > 0 ), array( array( 'sreg-spam', 'redirect: ' . HERE . '&wpcpm_registrations_show=needs&wpcpm_registrations_one=' . $ids['cid'] ), 'spam', true ) );
$told = page( array( 'wpcpm_registrations_one' => (string) $ids['cid'], 'wpcpm_registrations_show' => 'needs' ) );
ck( 'and it no longer needs anybody', array( says( $told, 'The registration of Example Cid is marked as spam. The student is sent nothing.' ), names_in( page( array( 'wpcpm_registrations_show' => 'needs' ) ) ), names_in( page( array( 'wpcpm_registrations_show' => 'spam' ) ) ) ), array( true, array( 'Dan' ), array( 'Gus', 'Cid' ) ) );
$own = page( array( 'wpcpm_registrations_one' => (string) $ids['dan'] ) );
ck( 'so does one held for an Administrator', array( press( $own, Tab::ACTION_SPAM, $ids['dan'] )[0], Reg::state_of( Reg::registration( $ids['dan'] ) ) ), array( 'sreg-spam', 'spam' ) );
$ids  = here();
$own  = page( array( 'wpcpm_registrations_one' => (string) $ids['cid'] ) );
$lock = WPCPM_Lock::take( Reg::lock_name( 'cid@example.test' ), 300 );
$them = page( array( 'wpcpm_registrations_one' => (string) $ids['dan'] ) );
$dans = WPCPM_Lock::take( Reg::lock_name( 'dan@example.test' ), 300 );
ck( 'Add now, while another press holds that address, changes nothing: the hold stays', array( press( $them, Tab::ACTION_WRITE, $ids['dan'] )[0], Tab::is_held( Reg::registration( $ids['dan'] ) ) ), array( 'sreg-busy', true ) );
WPCPM_Lock::release( Reg::lock_name( 'dan@example.test' ), $dans );
ck( 'while the site tries it at that moment the press changes nothing and says so', array( press( $own, Tab::ACTION_SPAM, $ids['cid'] )[0], Reg::state_of( Reg::registration( $ids['cid'] ) ) ), array( 'sreg-busy', 'failed' ) );
WPCPM_Lock::release( Reg::lock_name( 'cid@example.test' ), $lock );
$own = page( array( 'wpcpm_registrations_one' => (string) $ids['cid'] ) );
Reg::set_state( $ids['cid'], 'written' );
ck( 'one added since stays added', array( press( $own, Tab::ACTION_SPAM, $ids['cid'] )[0], Reg::state_of( Reg::registration( $ids['cid'] ) ) ), array( 'sreg-state', 'written' ) );
$_POST = array( 'action' => Tab::ACTION_SPAM, Tab::FIELD_REGISTRATION => (string) $ids['eve'], '_wpnonce' => wp_create_nonce( Tab::ACTION_SPAM . '_' . $ids['eve'] ) );
$_REQUEST = $_POST;
run( array( 'WPCPM_Student_Registrations_Tab', 'handle_spam' ) );
ck( 'and one the site tries by itself is left to it', Reg::state_of( Reg::registration( $ids['eve'] ) ), 'waiting' );
$_POST = array();
WPCPM_Flash::take( Tab::FLASH );
WPCPM_Flash::take( Tab::FLASH_WHO );
$ids = here();

$named = Tab::messages( 'Example <b>Ola</b>' );
ck( 'a result names the student, so two cases in a row are told apart', array_map( static function ( $key ) use ( $named ) { return $named[ $key ][1]; }, array( 'sreg-written', 'sreg-settled', 'sreg-waiting', 'sreg-failed', 'sreg-written-unsent' ) ), array(
	'Example <b>Ola</b> is added and waits for a decision under Students. An email tells them the registration was received.',
	'Example <b>Ola</b> was not added: this email address is registered already.',
	'Example <b>Ola</b> could not be added yet. The site tries again every hour.',
	'Example <b>Ola</b> could not be added. The registration says why.',
	'Example <b>Ola</b> is added and waits for a decision under Students. The email to them was not sent: the registration says why.',
) );
ck( 'one with no name keeps the plain words, and so does a result about none', array( Tab::messages( '' )['sreg-settled'][1], $named['sreg-unknown'][1] ), array( 'Nobody was added: this email address is registered already.', 'There is no registration with that ID.' ) );
WPCPM_Flash::set( Tab::FLASH, 'sreg-settled' );
WPCPM_Flash::set( Tab::FLASH_WHO, 'Example <b>Ola</b>' );
$told = page( array() );
ck( 'a name is text on the page', array( false !== strpos( $told, 'Example &lt;b&gt;Ola&lt;/b&gt; was not added' ), false !== strpos( $told, '<b>Ola' ) ), array( true, false ) );

echo "\n=== The card on Overview ===\n";

/** The card as Overview draws it. */
function card() {
	View::forget();
	return drawn( static function () { View::render_card( View::needing() ); } );
}
$ids  = here();
$rows = View::needing();
ck( 'it holds the ones that need an Administrator, the oldest first', array_map( static function ( $row ) { return $row['name']; }, $rows ), array( 'Example Cid', 'Example Dan' ) );
ck( 'each with its institution and the day it was sent, for the page\'s counts and ages', array( $rows[0]['institution'], $rows[0]['at'] ), array( 'recINSTITUTION001', strtotime( '2026-12-03 10:00:00 UTC' ) ) );
$card = card();
ck( 'its name, its number and its way to the list', array( says( $card, 'Registrations to check' ), says( $card, '2 waiting' ), false !== strpos( $card, 'id="wpcpm-registrations"' ), false !== strpos( $card, esc_url( HERE . '&wpcpm_registrations_show=needs' ) ) ), array( true, true, true, true ) );
// One printer for every card (`WPCPM_Dashboard_Card::waiting_item()`, 1.123.145): the name, how long the student waits,
// the state; the first is open.
$days = static function ( $day ) { return WPCPM_Dashboard_Card::waited( strtotime( $day . ' 10:00:00 UTC' ) ); };
/** The card's lines: "open" or "closed", what the line says, then what it opens on. */
$items_of = static function ( $html ) {
	preg_match_all( '#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner"( open)?><summary[^>]*>(.*?)</summary>(.*?)</article>#s', $html, $m, PREG_SET_ORDER );
	return array_map( static function ( $one ) { return array( '' !== $one[1] ? 'open' : 'closed', plain( $one[2] ), plain( $one[3] ) ); }, $m );
};
$items = $items_of( $card );
ck( 'each is a line: who, how long, the state; it opens on from where, since when, why, and what to press', $items, array(
	array( 'open', 'Example Cid ' . $days( '2026-12-03' ) . ' Could not be added', 'Example University Sent December 3, 2026 The site could not save the enrollment. Try again Example Cid Read the form Example Cid' ),
	array( 'closed', 'Example Dan ' . $days( '2026-12-04' ) . ' Held for you', 'Example University Sent December 4, 2026 More than 200 registrations arrived that day, so this one waits for you. Read the form Example Dan' ),
) );
WPCPM_Dashboard_Card::target( 'wpcpm-registrations', $rows[1]['id'] );
$named = drawn( static function () { WPCPM_Dashboard_Card::forget(); WPCPM_Dashboard_Card::targeted(); View::render_card( View::needing() ); } );
WPCPM_Dashboard_Card::forget();
ck( 'the one the last press was made on is open too', array_column( $items_of( $named ), 0 ), array( 'open', 'open' ) );
$from = array( 'wpcpm_return' => 'dashboard', 'wpcpm_return_to' => 'registrations' );
preg_match( '#<form.*?</form>#s', $card, $form );
ck( 'a press on it comes back to it, and names it', array( false !== strpos( $form[0] ?? '', 'name="wpcpm_return" value="dashboard"' ), false !== strpos( $form[0] ?? '', 'name="wpcpm_return_to" value="registrations"' ), false !== strpos( $form[0] ?? '', 'name="wpcpm_return_item" value="' . $rows[0]['id'] . '"' ) ), array( true, true, true ) );
foreach ( range( 1, 12 ) as $n ) { sent( 'Held' . $n, 'waiting', '2026-12-20', array(), array( WPCPM_Student_Registration_Process::SIGNAL_HELD ) ); }
$many = card();
ck( 'more than ten: the ten that waited longest, and how many there are', array( count( $items_of( $many ) ), says( $many, 'The 10 that have waited longest, of 14.' ), says( $many, 'Show all 14' ) ), array( 10, true, true ) );
// Ten older ones of a test school and one newer real one: the count names the real one, so the card has to show it.
here();
foreach ( range( 1, 11 ) as $n ) { sent( 'Try' . $n, 'waiting', '2026-12-01', array(), array( WPCPM_Student_Registration_Process::SIGNAL_HELD ), array( 'institution' => 'recINSTITUTION005' ) ); }
$tries = $items_of( card() );
$names = array_map( static function ( $one ) { return substr( $one[1], 0, 12 ); }, $tries );
ck( 'more than ten with a test school among them: the real ones first, the oldest of them open, then as many of the test ones as fit', array( count( $tries ), $names[0], $names[1], $names[2], array_keys( array_column( $tries, 0 ), 'open', true ) ), array( 10, 'Example Cid ', 'Example Dan ', 'Example Try1', array( 0 ) ) );
here();
foreach ( range( 1, 3 ) as $n ) { sent( 'Try' . $n, 'waiting', '2026-12-01', array(), array( WPCPM_Student_Registration_Process::SIGNAL_HELD ), array( 'institution' => 'recINSTITUTION005' ) ); }
$tries = $items_of( card() );
ck( 'ten or fewer: every one is there, in the order they waited, as before', array_map( static function ( $one ) { return substr( $one[1], 0, 12 ); }, $tries ), array( 'Example Try1', 'Example Try2', 'Example Try3', 'Example Cid ', 'Example Dan ' ) );
ck( 'the head ends in the way to the setting it names', substr_count( page(), ' ' . WPCPM_Settings_View::link( 'public-forms', 'Open or close the registration form' ) . '</p>' ), 1 );
$GLOBALS['settings']['people_on_site'] = false;
View::forget();
ck( 'none while the site does not keep the record', View::needing(), array() );

ck( 'nothing unmodeled was asked', array_values( array_unique( $GLOBALS['unmodeled'] ?? array() ) ), array() );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
