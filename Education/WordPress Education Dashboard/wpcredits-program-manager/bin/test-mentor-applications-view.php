<?php
/**
 * The Mentor applications view of the Administrator Dashboard (1.123.141): what the wp-admin Mentors screen's Waiting for
 * review tab held, as a list with a page for each application.
 *
 * - **What needs a decision is first**, the longest wait on top, and every other set is one press away with its count.
 * - **A row says where the application is**, and leads to its page: its answers, its history and its decisions.
 * - **A press comes back where it was made**, with its outcome, by the rules and the emails of the tab.
 * - **One taken for spam is found by nobody's search**, as in the tab, and an ID the site does not hold says so.
 *
 * The applications, their states and the handlers are the plugin's own; the mail and the activation are stand-ins.
 *
 * Run: php bin/test-mentor-applications-view.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/mentor-applications-world.php';
require_once __DIR__ . '/stubs/settings-link.php';

foreach ( array( 'mentor-applications-bulk', 'mentor-applications-bulk-view', 'mentor-applications-view' ) as $file ) {
	if ( ! file_exists( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-' . $file . '.php' ) ) {
		ck( 'the Mentor applications view is built', false, true );
		finish();
	}

	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-' . $file . '.php';
}

class_alias( 'WPCPM_Mentor_Applications_View', 'View' );

const SHOW = 'wpcpm_mentor_applications_show';
const FIND = 'wpcpm_mentor_applications_find';
const ONE  = 'wpcpm_mentor_applications_one';

/** A mentor's row in the list of mentors, by their account. */
function a_mentor( $key, $user ) { return array( 'key' => $key, 'user_id' => $user, 'post_id' => 1, 'name' => $key, 'state' => 'active' ); }
/** One of each state; their IDs by name. */
function several() {
	here();
	$ids = array(
		'Ana'  => applied( 'Ana', 'new', '2026-12-20' ),
		'Ben'  => applied( 'Ben', 'held', '2026-12-10', '', array( 'confirmed' => false, 'signals' => array( WPCPM_Mentor_Application_Form::SIGNAL_DUPLICATE ) ) ),
		'Cora' => applied( 'Cora', 'info', '2026-12-12', '2026-12-14' ),
		'Dag'  => applied( 'Dag', 'second', '2026-12-15', '2026-12-16', array( 'note' => 'Please read the last answer.' ) ),
		'Eli'  => applied( 'Eli', 'selected', '2026-11-20', '2026-11-25' ),
		'Fen'  => applied( 'Fen', 'selected', '2026-11-10', '2026-11-28', array( 'confirmed' => false ) ),
		'Gil'  => applied( 'Gil', 'active', '2026-10-01', '2026-12-01' ),
		'Hana' => applied( 'Hana', 'lapsed', '2026-08-01', '2026-11-30' ),
		'Ivo'  => applied( 'Ivo', 'declined', '2026-09-01', '2026-09-05', array( 'note' => 'No time this year.' ) ),
		'Jon'  => applied( 'Jon', 'spam', '2026-12-21', '', array( 'confirmed' => false, 'signals' => array( WPCPM_Mentor_Application_Form::SIGNAL_HONEYPOT ) ) ),
	);
	an_account( 70, 'Example Gil', 'gil@example.test', array( 'wpcpm_mentor' ) );
	$GLOBALS['users'][70]->user_login = 'gil-example';
	update_post_meta( $ids['Gil'], App::META_USER, 70 );
	$GLOBALS['mentors'] = array( a_mentor( 'mentor-gil', 70 ) );
	return $ids;
}
/** The names of a list, each with its reference left out. */
function names( array $get = array() ) { return array_map( static function ( $r ) { return (string) strstr( $r[0] . ' MAPP', ' MAPP', true ); }, rows_in( page( $get ) ) ); }
/** One cell of each row, by its place. */
function column( $html, $at ) { return array_map( static function ( $r ) use ( $at ) { return $r[ $at ] ?? null; }, rows_in( $html ) ); }

echo "\n=== The list ===\n";

$ids  = several();
$list = page();
ck( 'it opens with those that need somebody, the longest wait first', names(), array( 'Example Ben', 'Example Cora', 'Example Dag', 'Example Ana' ) );
ck( 'its title, and how many need the reader', array( title_in( $list ), ledes_in( $list ) ), array( 'Mentor applications', array( '4 applications need you. Change the course link or the deadline' ) ) );
ck( 'the sets, each with its count, the ones taken for spam in no other', choices_in( $list ), array( 'Needs you 4', 'Course pending 2', 'All 9', 'Made a mentor 1', 'Closed 1', 'Declined 1', 'Spam 1' ) );
ck( 'what each column holds', heads_in( $list ), array( 'Applicant', 'Applied', 'Where it is', 'Action' ) );
ck( 'the two that sort', sorts_in( $list ), array( 'Applicant', 'Applied' ) );
ck( 'a row says where the application is, and what stands in the way of a decision', column( $list, 2 ), array(
	'Held Possible duplicate Address not confirmed',
	'Asked for more information December 14, 2026',
	'Second opinion December 16, 2026',
	'New',
) );
ck( 'each has the way to its page', array( column( $list, 3 )[0], has( $list, 'href="' . esc_url( HERE . '&' . ONE . '=' . $ids['Ben'] ) . '"' ) ), array( 'Review Example Ben', true ) );
ck( 'an address or a telephone is not drawn in a list', has( $list, '@example.test' ), false );
ck( 'the line under the count says what to press', has( plain( $list ), '4 applications Press Review to read the answers and decide.' ), true );
ck( 'nobody of these can be selected, so there is no box and no bar', array( cans_in( $list ), has( $list, 'wpcpm-ui-pick-bar' ) ), array( array(), false ) );

$course = page( array( SHOW => 'course' ) );
ck( 'Course pending: the longest wait first, the day each was selected and what the check found', array( names( array( SHOW => 'course' ) ), column( $course, 2 ) ), array( array( 'Example Fen', 'Example Eli' ), array(
	'Course pending Selected November 28, 2026, closes February 26, 2027',
	'Course pending Selected November 25, 2026, closes February 23, 2027',
) ) );
// The reminders of the course: the day of the last one on the row, and a row of the history for each.
App::add_event( $ids['Fen'], App::EVENT_REMINDED, 0, 'The email said that the application closes on 2027-02-26.', strtotime( '2026-12-12 10:00:00 UTC' ) );
$told = column( page( array( SHOW => 'course' ) ), 2 );
ck( 'a row says when somebody was last reminded, and nothing of it while nobody was', $told, array( 'Course pending Selected November 28, 2026, closes February 26, 2027 Reminded December 12, 2026', 'Course pending Selected November 25, 2026, closes February 23, 2027' ) );
App::add_event( $ids['Fen'], App::EVENT_REMINDED_CLOSING, 0, 'The email said that the application closes on 2027-02-26.', strtotime( '2027-02-12 10:00:00 UTC' ) );
$told = plain( page( array( ONE => (string) $ids['Fen'] ) ) );
ck( 'the last of two is the one on the row, and the history has both, each by the site with the day it named', array( has( column( page( array( SHOW => 'course' ) ), 2 )[0], 'Reminded February 12, 2027' ), has( $told, 'Sent the email that the application closes soon February 12, 2027 12:00 pm By the site The email said that the application closes on 2027-02-26.' ), has( $told, 'Sent the reminder of the course December 12, 2026 12:00 pm By the site The email said that the application closes on 2027-02-26.' ) ), array( true, true, true ) );
ck( 'its page says the same closing day, in a sentence', has( $told, 'Selected on November 28, 2026. It closes on February 26, 2027 if the course has not shown by then.' ), true );

// On the days after its closing day it waits for a look at the profile, two days at most: what the row and the page say then.
$days_told = array();
$the_clock = $GLOBALS['now'];
foreach ( array( '2027-02-26 23:50', '2027-02-27 00:10', '2027-02-28 12:00', '2027-03-02 12:00' ) as $moment ) {
	$GLOBALS['now']       = strtotime( $moment . ':00 UTC' ) - (int) $GLOBALS['site_offset'];
	$days_told[ $moment ] = array( strstr( column( page( array( SHOW => 'course' ) ), 2 )[0], ' Reminded', true ), 1 === preg_match( '#Selected on November 28, 2026\. .*? by then\.#', plain( page( array( ONE => (string) $ids['Fen'] ) ) ), $m ) ? $m[0] : '' );
}
$GLOBALS['now'] = $the_clock;
ck( 'while its closing day lasts both name that day; once it is over, the last day it closes on, and never a day that is past', $days_told, array(
	'2027-02-26 23:50' => array( 'Course pending Selected November 28, 2026, closes February 26, 2027', 'Selected on November 28, 2026. It closes on February 26, 2027 if the course has not shown by then.' ),
	'2027-02-27 00:10' => array( 'Course pending Selected November 28, 2026, closes by February 28, 2027', 'Selected on November 28, 2026. Its time ended on February 26, 2027. It closes by February 28, 2027 if the course has not shown by then.' ),
	'2027-02-28 12:00' => array( 'Course pending Selected November 28, 2026, closes by February 28, 2027', 'Selected on November 28, 2026. Its time ended on February 26, 2027. It closes by February 28, 2027 if the course has not shown by then.' ),
	'2027-03-02 12:00' => array( 'Course pending Selected November 28, 2026, closes by March 2, 2027', 'Selected on November 28, 2026. Its time ended on February 26, 2027. It closes by March 2, 2027 if the course has not shown by then.' ),
) );
App::decide( $ids['Fen'], 'selected', App::EVENT_SELECTED, 9, '', strtotime( '2027-03-01 10:00:00 UTC' ) );
ck( 'selected again, the days start again, and no reminder of the time before is on the row', column( page( array( SHOW => 'course' ) ), 2 )[0], 'Course pending Selected March 1, 2027, closes May 30, 2027' );
$ids = several();
update_post_meta( $ids['Fen'], WPCPM_People_Move::META_IMPORTED, 'recMNT00000000001' );
ck( 'an application whose days have not started says no closing day, on the list and on its page', array( column( page( array( SHOW => 'course' ) ), 2 )[0], has( plain( page( array( ONE => (string) $ids['Fen'] ) ) ), 'Selected on November 28, 2026.' ), has( plain( page( array( ONE => (string) $ids['Fen'] ) ) ), 'closes on' ) ), array( 'Course pending Selected November 28, 2026', true, false ) );
$ids  = several();
$next = array();
foreach ( array( array( true, true ), array( true, false ), array( false, true ) ) as $daily ) {
	list( $GLOBALS['settings']['checker_cron_enabled'], $GLOBALS['settings']['checker_cron_promotes'] ) = $daily;
	$next[] = plain( page( array( SHOW => 'course' ) ) );
}
unset( $GLOBALS['settings']['checker_cron_enabled'], $GLOBALS['settings']['checker_cron_promotes'] );
ck( 'and what happens next, with what the reader can do meanwhile: with the daily check making mentors, with it looking alone, and with it off', array(
	has( $next[0], 'Every day the site looks for the course on their WordPress.org profiles, and makes a mentor of each one who has completed it. If you know that somebody has, select them and press The course is completed.' ),
	has( $next[1], 'Every day the site looks for the course on their WordPress.org profiles. When a row says that it shows, or you know it yourself, select the applicant and press The course is completed. They become a mentor and get an invitation.' ),
	has( $next[2], 'When you know that somebody has completed the course, select them and press The course is completed. They become a mentor and get an invitation.' ) && ! has( $next[2], 'Every day' ),
), array( true, true, true ) );
$GLOBALS['settings']['mentor_activation_enabled'] = false;
$off = page( array( SHOW => 'course' ) );
ck( 'while Make mentors from applications is off, it says that they wait, and there is no box', array( has( plain( $off ), 'Nobody is made a mentor now: Make mentors from applications is off, in Settings under Mentor applications.' ), cans_in( $off ) ), array( true, array() ) );
$ids = several();
App::note_check( $ids['Eli'], 'completed', '' );
$today   = wp_date( 'F j, Y', App::last_check( App::application( $ids['Eli'] ) )['at'] );
$shows   = array();
$its_own = static function () use ( $ids ) { $html = page( array( ONE => (string) $ids['Eli'] ) ); return array( facts_in( $html, 'Where it is' ), in_array( 'The course is completed (blue)', decisions_in( $html ), true ), 1 === preg_match( '#<h2 class="wpcpm-ui-h">Decide</h2><p class="wpcpm-ui-intro">([^<]*)</p>#', $html, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : '' ); };
foreach ( array( 'on' => true, 'off' => false ) as $is => $makes ) {
	$GLOBALS['settings']['mentor_activation_enabled'] = $makes;
	$shows[ $is ] = array( column( page( array( SHOW => 'course' ) ), 2 )[1], $its_own() );
}
unset( $GLOBALS['settings']['mentor_activation_enabled'] );
ck( 'a course that shows on the profile is said on the row, which names no day it closes, since it does not', $shows['on'][0], 'Course pending Selected November 25, 2026 Checked on ' . $today . ': the course shows on the profile.' );
ck( 'and on its page, over the button that makes the applicant a mentor', array( $shows['on'][1][0]['Where it is'], $shows['on'][1][0]['Course'], $shows['on'][1][1], $shows['on'][1][2] ), array( 'Course pending Selected on November 25, 2026.', 'Checked on ' . $today . ': the course shows on the profile.', true, 'The course shows on the applicant\'s WordPress.org profile. Press The course is completed to make them a mentor.' ) );
ck( 'while Make mentors from applications is off the row is the same, and the page says what it waits for', array( $shows['off'][0], $shows['off'][1][0]['Where it is'], $shows['off'][1][0]['Course'], $shows['off'][1][1], $shows['off'][1][2] ), array( $shows['on'][0], 'Course pending Selected on November 25, 2026.', 'Make mentors from applications is off in Settings: this applicant waits. Checked on ' . $today . ': the course shows on the profile.', false, '' ) );
$ids  = several();
$made = page( array( SHOW => 'made' ) );
ck( 'Made a mentor: the day, and the way to the mentor', array( rows_in( $made )[0], has( $made, 'href="' . esc_url( 'https://example.test/administrator-dashboard/?wpcpm_view=mentors&wpcpm_mentor=mentor-gil' ) . '"' ) ), array( array( 'Example Gil ' . App::reference( $ids['Gil'] ), 'October 1, 2026', 'Made a mentor December 1, 2026', 'Open the mentor Example Gil' ), true ) );
ck( 'the closed ones say their day, and have no button of their own', array( heads_in( page( array( SHOW => 'lapsed' ) ) ), column( page( array( SHOW => 'lapsed' ) ), 2 ), column( page( array( SHOW => 'declined' ) ), 2 ), column( page( array( SHOW => 'spam' ) ), 2 ) ), array( array( 'Applicant', 'Applied', 'Where it is' ), array( 'Closed November 30, 2026' ), array( 'Declined September 5, 2026' ), array( 'Spam ' . wp_date( 'F j, Y', App::decided_at( App::application( $ids['Jon'] ) ) ) ) ) );
$info = page( array( SHOW => 'info' ) );
ck( 'the two lists inside Needs you that an old bookmark opens: those asked for more information, and those that wait for a second opinion', array( names( array( SHOW => 'info' ) ), names( array( SHOW => 'second' ) ) ), array( array( 'Example Cora' ), array( 'Example Dag' ) ) );
ck( 'the filter names the one shown, with its count, after Needs you, and only while it is shown', array( choices_in( $info ), choices_in( page( array( SHOW => 'second' ) ) )[1], count( choices_in( $list ) ) ), array( array( 'Needs you 4', 'Asked for more information 1', 'Course pending 2', 'All 9', 'Made a mentor 1', 'Closed 1', 'Declined 1', 'Spam 1' ), 'Second opinion 1', 7 ) );
ck( 'it is the one marked as shown', 1 === preg_match( '#<a [^>]*aria-current="[^"]*"[^>]*>\s*(?:<[^>]*>)*Asked for more information#', $info ), true );
ck( 'each is reviewed from there, and its page leads back there', array( column( $info, 3 ), has( page( array( SHOW => 'info', ONE => (string) $ids['Cora'] ) ), 'href="' . esc_url( HERE . '&' . SHOW . '=info' ) . '"' ) ), array( array( 'Review Example Cora' ), true ) );
ck( 'All: the last one to apply first', names( array( SHOW => 'all' ) ), array( 'Example Ana', 'Example Dag', 'Example Cora', 'Example Ben', 'Example Eli', 'Example Fen', 'Example Gil', 'Example Ivo', 'Example Hana' ) );
ck( 'the counts that do not add up say why: All leaves the spam out, Spam is in no other set, and the two parts are counted in Needs you too', array_map( static function ( $show ) { return 1 === preg_match( '#<p class="wpcpm-ui-list-head__note">(.*?\.)[ <]#', page( array( SHOW => $show ) ), $m ) ? $m[1] : ''; }, array( 'all', 'spam', 'info', 'second', 'needs' ) ), array( 'Applications taken for spam are only under Spam.', 'These are not counted under All.', 'These are counted under Needs you too.', 'These are counted under Needs you too.', 'Press Review to read the answers and decide.' ) );
ck( 'sorted by name', names( array( SHOW => 'all', 'wpcpm_mentor_applications_sort' => 'applicant' ) )[0], 'Example Ana' );
ck( 'an unknown set opens the first one', count( names( array( SHOW => 'everything' ) ) ), 4 );
here();
ck( 'nobody asked for more, and no second opinion wanted: each says so in its own words', array( has( plain( page( array( SHOW => 'info' ) ) ), 'No application waits for more information.' ), has( plain( page( array( SHOW => 'second' ) ) ), 'No application waits for a second opinion.' ) ), array( true, true ) );
ck( 'none has closed: it says so', has( plain( page( array( SHOW => 'lapsed' ) ) ), 'No application has closed.' ), true );
ck( 'nothing at all: it says so', array( ledes_in( page() ), has( plain( page() ), 'No application needs you.' ), has( plain( page( array( SHOW => 'spam' ) ) ), 'No application was taken for spam.' ) ), array( array( 'No application needs you. Change the course link or the deadline' ), true, true ) );

echo "\n=== Find ===\n";

$ids = several();
ck( 'by name, by address, by username and by reference', array( names( array( SHOW => 'all', FIND => 'fen' ) ), names( array( SHOW => 'all', FIND => 'hana@example.test' ) ), names( array( SHOW => 'all', FIND => 'ivo-example' ) ), names( array( SHOW => 'all', FIND => strtolower( App::reference( $ids['Gil'] ) ) ) ) ), array( array( 'Example Fen' ), array( 'Example Hana' ), array( 'Example Ivo' ), array( 'Example Gil' ) ) );
$found = page( array( FIND => 'Fen' ) );
ck( 'a search with no result says where it looked and how many match in all, with the way there, and says it once', array( names( array( FIND => 'Fen' ) ), has( plain( $found ), 'No application matches. Searched for "Fen" under Needs you. Show 1 under All' ) && ! has( plain( $found ), 'more match' ), has( $found, esc_url( HERE . '&' . SHOW . '=all&' . FIND . '=Fen' ) ) ), array( array(), true, true ) );
ck( 'one taken for spam is found by no search, not by its reference either, and the page says nothing of it', array_map( static function ( $words ) use ( $ids ) { $html = page( array( SHOW => 'all', FIND => $words ) ); return array( rows_in( $html ), has( $html, 'more match' ), has( plain( $html ), 'No application matches.' ) ); }, array( 'Jon', App::reference( $ids['Jon'] ) ) ), array( array( array(), false, true ), array( array(), false, true ) ) );
ck( 'on a site with plain addresses the search brings the dashboard\'s page, or it would open the site\'s home page', wpcpm_test_search_fields( wpcpm_test_on_plain_addresses( static function () { return page( array( SHOW => 'all' ) ); } ) ), array( 'page_id' => '42', 'wpcpm_view' => 'mentor-applications', 'wpcpm_mentor_applications_show' => 'all' ) );
ck( 'a search asked in Spam looks in All', array( names( array( SHOW => 'spam', FIND => 'Example' ) )[0], count( names( array( SHOW => 'spam', FIND => 'Example' ) ) ) ), array( 'Example Ana', 9 ) );

echo "\n=== One application ===\n";

$ids = several();
$one = page( array( ONE => (string) $ids['Ana'] ) );
ck( 'its page: who, when, and the way back', array( title_in( $one ), ledes_in( $one ) ), array( 'Example Ana', array( 'Applied December 20, 2026. Back to the applications' ) ) );
ck( 'what is known of it', array_keys( facts_in( $one, 'Where it is' ) ), array( 'Where it is', 'Reference' ) );
ck( 'its decisions: the one that takes it on first, the red ones last', decisions_in( $one ), array( 'Select for the course (blue)', 'Ask for more information', 'Second opinion', 'Decline (red)', 'Mark as spam (red)' ) );
ck( 'and what each does, said before one is pressed', has( plain( $one ), 'Select for the course, Ask for more information and Decline email the applicant. Second opinion and Mark as spam send nothing. The site asks you to confirm each one first.' ), true );
ck( 'over the buttons, not under them, and once', array( 1 === preg_match( '#<h2 class="wpcpm-ui-h">Decide</h2><p class="wpcpm-ui-intro">Select for the course, Ask for more information and Decline email the applicant\.#', $one ), substr_count( $one, 'send nothing. The site asks you' ) ), array( true, 1 ) );
ck( 'under the answers, the way back up to the decisions', array( has( $one, 'href="#wpcpm-mentor-application-' . $ids['Ana'] . '"' ), has( $one, 'id="wpcpm-mentor-application-' . $ids['Ana'] . '"' ), strpos( plain( $one ), 'I lead a meetup.' ) < strpos( plain( $one ), 'Back to Decide' ), strpos( plain( $one ), 'Back to Decide' ) < strpos( plain( $one ), 'History' ) ), array( true, true, true, true ) );
$asked = facts_in( $one, 'Answers' );
ck( 'every answer, in the order asked, with whether the address is confirmed', array( $asked['Email address'] ?? ( $asked['Email'] ?? '' ), in_array( 'I lead a meetup.', $asked, true ), in_array( 'English, Polish', $asked, true ) ), array( 'ana@example.test (confirmed)', true, true ) );
ck( 'what the applicant did, the history says the applicant did', has( plain( $one ), 'By the applicant' ) && ! has( plain( $one ), 'By the site' ), true );
ck( 'its history, the newest line first', array( has( plain( $one ), 'Confirmed the address' ), strpos( plain( $one ), 'Confirmed the address' ) < strpos( plain( $one ), 'Applied', strpos( plain( $one ), 'History' ) ) ), array( true, true ) );

$held = page( array( ONE => (string) $ids['Ben'] ) );
ck( 'an address not confirmed: no decision that emails them, but the link to send again, and why', array( decisions_in( $held ), facts_in( $held, 'Where it is' )['Address not confirmed'] ?? '' ), array( array( 'Send the confirmation link again', 'Second opinion', 'Mark as spam (red)' ), 'The applicant has not followed the link in the acknowledgement yet, so Select for the course, Ask for more information and Decline wait.' ) );
ck( 'what the form\'s checks found', array_keys( facts_in( $held, 'Where it is' ) ), array( 'Where it is', 'Possible duplicate', 'Address not confirmed', 'Reference' ) );
$dag = page( array( ONE => (string) $ids['Dag'] ) );
ck( 'a colleague\'s note is in the history', has( plain( $dag ), 'Asked for a second opinion December 16, 2026 at 10:00 am' ) || has( plain( $dag ), 'Please read the last answer.' ), true );
$eli = page( array( ONE => (string) $ids['Eli'] ) );
ck( 'one that waits for the course: what the check found, and its two decisions', array( facts_in( $eli, 'Where it is' )['Course'] ?? '', decisions_in( $eli ) ), array( 'Not checked yet: the Mentor Status Checker reads the profile on its next run.', array( 'The course is completed (blue)', 'Withdraw (red)' ) ) );
ck( 'an application brought here with its address never confirmed is not said to wait for that', array_keys( facts_in( page( array( ONE => (string) $ids['Fen'] ) ), 'Where it is' ) ), array( 'Where it is', 'Course', 'Reference' ) );
$gil = page( array( ONE => (string) $ids['Gil'] ) );
ck( 'one made a mentor: the account, the invitation and the way to the mentor', array( facts_in( $gil, 'Where it is' )['Account'] ?? '', isset( facts_in( $gil, 'Where it is' )['Invitation'] ), has( plain( $gil ), 'Open the mentor' ), has( $gil, 'wpcpm-ui-decide' ) ), array( 'gil-example', true, true, false ) );
unset( $GLOBALS['users'][70] );
ck( 'whose account is gone since: it says so, and leads nowhere', array( facts_in( $gil = page( array( ONE => (string) $ids['Gil'] ) ), 'Where it is' )['Account'] ?? '', has( plain( $gil ), 'Open the mentor' ) ), array( 'The account made for this mentor no longer exists.', false ) );
ck( 'the closed ones: Select after all, or back in the queue', array( decisions_in( page( array( ONE => (string) $ids['Hana'] ) ) ), decisions_in( page( array( ONE => (string) $ids['Ivo'] ) ) ), decisions_in( page( array( ONE => (string) $ids['Jon'] ) ) ) ), array( array( 'Select for the course (blue)' ), array( 'Select for the course (blue)' ), array( 'Put back in the queue' ) ) );
ck( 'an ID the site does not hold: the list, and that it is no longer kept', array_map( static function ( $id ) { $html = page( array( ONE => $id ) ); return array( title_in( $html ), told_in( $html ) ); }, array( '99999', 'x', '9' ) ), array_fill( 0, 3, array( 'Mentor applications', array( 'warning: That application is no longer kept.' ) ) ) );

echo "\n=== The decisions ===\n";

$ids  = several();
$at   = array( SHOW => 'all', FIND => 'Ana', 'wpcpm_mentor_applications_sort' => 'applicant' );
$one  = page( $at + array( ONE => (string) $ids['Ana'] ) );
$went = press( $one, 'Select and send the email', array( Queue::FIELD_NOTE => 'Runs a meetup.' ) );
ck( 'Select, with a note: the state, the email and the history are the tab\'s', array( App::state_of( App::application( $ids['Ana'] ) ), $GLOBALS['mail'], array_slice( App::events( $ids['Ana'] ), -1 )[0]['note'] ), array( 'selected', array( array( 'mentor-selected', 'ana@example.test' ) ), 'Runs a meetup.' ) );
ck( 'and it comes back to the page it was pressed on, which leads to the list as it stood', array( way( $went ), told_in( $back = page( way( $went ) ) ), has( $back, esc_url( HERE . '&' . SHOW . '=all&' . FIND . '=Ana&wpcpm_mentor_applications_sort=applicant' ) ) ), array( $at + array( ONE => (string) $ids['Ana'] ), array( 'success: Example Ana (' . App::reference( $ids['Ana'] ) . '): The applicant is selected, and the selection email with the mentors\' course invitation link is sent. The application waits for the course under Course pending.' ), true ) );
$ids = several();
$one = page( array( ONE => (string) $ids['Ana'] ) );
press( $one, 'Ask for a second opinion', array( Queue::FIELD_NOTE => 'Short' ) );
$again = page( array( ONE => (string) $ids['Ana'] ) );
ck( 'a note that is too short: nothing is done, and its box is open again with what was typed and why', array( App::state_of( App::application( $ids['Ana'] ) ), has( $again, 'data-wpcpm-open' ), has( $again, 'Short</textarea>' ), told_in( $again )[0] ), array( 'new', true, true, 'error: Example Ana (' . App::reference( $ids['Ana'] ) . '): Nothing was done. This decision needs a note of at least 10 characters, for whoever reads the application next.' ) );
press( $again, 'Decline and send the email' );
ck( 'Decline sends its email', array( App::state_of( App::application( $ids['Ana'] ) ), $GLOBALS['mail'] ), array( 'declined', array( array( 'mentor-declined', 'ana@example.test' ) ) ) );
$GLOBALS['mail'] = array();
press( page( array( ONE => (string) $ids['Ben'] ) ), 'Send the confirmation link again' );
press( page( array( ONE => (string) $ids['Ben'] ) ), 'Mark as spam' );
press( page( array( ONE => (string) $ids['Jon'] ) ), 'Put back in the queue' );
ck( 'the link again, spam, and back in the queue', array( $GLOBALS['mail'], App::state_of( App::application( $ids['Ben'] ) ), App::state_of( App::application( $ids['Jon'] ) ) ), array( array( array( 'mentor-application-received', 'ben@example.test' ), array( 'mentor-application-received', 'jon@example.test' ) ), 'spam', 'new' ) );
press( page( array( ONE => (string) $ids['Eli'] ) ), 'Make Example Eli a mentor', array( Queue::FIELD_NOTE => 'Saw the certificate.' ) );
press( page( array( ONE => (string) $ids['Fen'] ) ), 'Withdraw the application', array( Queue::FIELD_NOTE => 'Wrote that they have no time.' ) );
ck( 'The course is completed and Withdraw', array( WPCPM_Mentor_Activation::$calls, App::state_of( App::application( $ids['Fen'] ) ), WPCPM_Mentor_Checker_Slack::$flushed ), array( array( array( $ids['Eli'], 9, 'Saw the certificate.' ) ), 'lapsed', 1 ) );
$ids = several();
$one = page( array( ONE => (string) $ids['Ana'] ) );
press( page( array( ONE => (string) $ids['Ana'] ), 11 ), 'Decline and send the email', array(), 11 );
$GLOBALS['mail'] = array();
press( $one, 'Select and send the email' );
ck( 'one a colleague decided meanwhile is not decided twice, and the message says who did', array( $GLOBALS['mail'], App::state_of( App::application( $ids['Ana'] ) ), has( told_in( page( array( ONE => (string) $ids['Ana'] ) ) )[0] ?? '', 'Example Olaf already decided this application: declined' ) ), array( array(), 'declined', true ) );

echo "\n=== The card on Overview ===\n";

$ids  = several();
$card = drawn( static function () { View::render_card( View::needing() ); } );
ck( 'those that need somebody, the longest wait first, each with where it is and its one button', array( array_column( array_map( static function ( $post ) { return array( $post->ID ); }, View::needing() ), 0 ), has( plain( $card ), '4 waiting' ), substr_count( $card, '>Review<' ), has( plain( $card ), 'Applied December 10, 2026' ), has( $card, 'id="wpcpm-mentor-applications"' ), has( $card, 'admin.php?page=wpcpm-mentors' ) ), array( array( $ids['Ben'], $ids['Cora'], $ids['Dag'], $ids['Ana'] ), true, 4, true, true, false ) );
ck( 'and how long each waits, in the words of every card', array( substr_count( plain( $card ), ' waiting' ) - 1, has( plain( $card ), 'Applied December 10, 2026 ' . WPCPM_Dashboard_Card::waited( strtotime( '2026-12-10 10:00:00 UTC' ) ) ) ), array( 4, true ) );
for ( $i = 0; $i < 8; $i++ ) { applied( 'Kim' . $i, 'new', '2026-12-2' . $i ); }
$card = drawn( static function () { View::render_card( View::needing() ); } );
ck( 'more than ten: ten, how many there are, and the way to them all', array( substr_count( $card, '>Review<' ), has( plain( $card ), 'The 10 that have waited longest, of 12.' ), has( plain( $card ), 'Show all 12' ) ), array( 10, true, true ) );

echo "\n=== Who and when ===\n";

$ids = several();
$GLOBALS['manage'] = array( 11 );
ck( 'only who manages the program', page(), '' );
$GLOBALS['manage'] = array( 9 );
$GLOBALS['settings']['people_on_site'] = false;
ck( 'and only once the site keeps the record', array( View::shown(), page(), View::needing() ), array( false, '', array() ) );

echo "\n=== One word for one thing ===\n";
$ids = several();
App::decide( $ids['Fen'], 'lapsed', App::EVENT_LAPSED, 0, '', strtotime( '2027-02-26 10:00:00 UTC' ) );
$shut = plain( page( array( ONE => (string) $ids['Fen'] ) ) );
ck( 'an application whose days ran out is closed: its tag and its history say so, and no word of its page says that it lapsed', array( has( $shut, 'Where it is Closed' ), has( $shut, 'Closed February 26, 2027 12:00 pm By the site' ), stripos( $shut, 'lapse' ) ), array( true, true, false ) );
ck( 'the decision that closes it by hand says where it goes', has( plain( page( array( ONE => (string) $ids['Eli'] ) ) ), 'For an applicant who wrote that they are not going on. The application moves to Closed, and nothing is sent.' ), true );
$lapses = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( 'php' !== $file->getExtension() ) { continue; }
	$code = array_values( array_filter( token_get_all( (string) file_get_contents( $file->getPathname() ) ), static function ( $token ) { return ! is_array( $token ) || T_WHITESPACE !== $token[0]; } ) );
	foreach ( $code as $n => $token ) {
		// The words of a translated string, without the keys in backticks, which addresses and answers go on using.
		if ( is_array( $token ) && T_CONSTANT_ENCAPSED_STRING === $token[0] && '(' === ( $code[ $n - 1 ] ?? '' ) && is_array( $code[ $n - 2 ] ?? null ) && in_array( $code[ $n - 2 ][1], array( '__', '_x', '_n', 'esc_html__', 'esc_attr__', 'esc_html_e', 'esc_attr_e', '_e' ), true ) && 1 === preg_match( '/\blaps(?:e|es|ed|ing)\b/i', (string) preg_replace( '/`[^`]*`/', '', $token[1] ) ) ) { $lapses[] = $file->getBasename() . ' ' . $token[1]; }
	}
}
ck( 'and no sentence of the plugin says lapse: a mentor application closes', $lapses, array() );

finish();
