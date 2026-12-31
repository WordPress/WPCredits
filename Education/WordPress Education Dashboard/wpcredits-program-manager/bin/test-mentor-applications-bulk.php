<?php
/**
 * The course is completed, for several applicants of the Mentor applications view at once (1.123.141).
 *
 * - **One press opens a page to check**, which names who it is for, says what happens and who is emailed, and does nothing.
 * - **Each applicant is made a mentor by the code of their own page**, with the same note in the history.
 * - **Whoever is left out is named, with the reason**, before the press and after it.
 * - **A page is used once**, and what one press cannot finish waits on a page of its own.
 *
 * The engine, the screens and the applications are the plugin's own; the step that makes a mentor is a stand-in.
 *
 * Run: php bin/test-mentor-applications-bulk.php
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
		ck( 'the action for several applicants is built', false, true );
		finish();
	}

	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-' . $file . '.php';
}

class_alias( 'WPCPM_Mentor_Applications_Bulk', 'Bulk' );

const SHOW  = 'wpcpm_mentor_applications_show';
const PICK  = 'wpcpm_mentor_applications_selected';
const DOING = 'wpcpm_mentor_applications_do';
const BAR   = 'several applicants at once';
const LAST  = 'You check everything on the next page';

/** The set the bar stands over. */
function course( array $more = array(), $uid = 9 ) { return page( array( SHOW => 'course' ) + $more, $uid ); }
/** Four who wait for the course, the first to apply first, and one who does not. */
function waiting() {
	here();
	return array(
		'Ana' => applied( 'Ana', 'selected', '2026-11-01', '2026-11-05' ),
		'Ben' => applied( 'Ben', 'selected', '2026-11-02', '2026-11-06' ),
		'Cas' => applied( 'Cas', 'selected', '2026-11-03', '2026-11-07' ),
		'Dee' => applied( 'Dee', 'selected', '2026-11-04', '2026-11-08' ),
		'Eva' => applied( 'Eva', 'new', '2026-11-05' ),
	);
}
/** Select some and press the button: the page to check, and its address. */
function check( array $ids, $uid = 9 ) {
	$went = press( course( array(), $uid ), BAR, array( PICK => array_map( 'strval', $ids ), DOING => 'complete' ), $uid );
	return array( page( way( $went ), $uid ), $went );
}
/** The states of some applications. */
function states( array $ids ) { return array_map( static function ( $id ) { return App::state_of( App::application( $id ) ); }, array_values( $ids ) ); }

echo "\n=== The bar ===\n";

$ids  = waiting();
$list = course();
ck( 'it stands over the applicants who wait for the course, with its button and what to do first', array( acts_in( $list ), has( plain( $list ), 'What you can do with several applicants at once' ), has( plain( $list ), 'Select them in the list below, then press the button.' ) ), array( array( 'Course' => array( 'The course is completed' ) ), true, true ) );
ck( 'every row has a box, by its name', array( cans_in( $list ), selected_in( $list ), has( $list, 'Select Example Ana' ) ), array( array_fill_keys( array( $ids['Ana'], $ids['Ben'], $ids['Cas'], $ids['Dee'] ), 'complete' ), array(), true ) );
ck( 'a press with nobody selected says so, and goes back to the list', array( press( $list, BAR, array( DOING => 'complete' ) ), told_in( course() ) ), array( 'redirect: ' . HERE . '&' . SHOW . '=course#wpcpm-mentor-applications-bulk', array( 'error: Select at least one applicant first.' ) ) );
$GLOBALS['settings']['mentor_activation_enabled'] = false;
ck( 'while nobody is made a mentor there is no bar and no box', array( cans_in( course() ), acts_in( course() ) ), array( array(), array() ) );

echo "\n=== The page to check ===\n";

$ids = waiting();
list( $page, $went ) = check( array( $ids['Ana'], $ids['Cas'] ) );
ck( 'its title says the act in full, and the lines under it what happens and who is emailed', array( title_in( $page ), ledes_in( $page ) ), array( 'Make 2 applicants mentors', array( WPCPM_Mentor_Applications_Bulk_View::makes(), 'Nothing is done until you press Make 2 applicants mentors.' ) ) );
ck( 'who it is for, since when they wait, and what the site found', rows_in( $page ), array(
	array( 'Example Ana', 'November 5, 2026', 'Not checked yet: the Mentor Status Checker reads the profile on its next run.' ),
	array( 'Example Cas', 'November 7, 2026', 'Not checked yet: the Mentor Status Checker reads the profile on its next run.' ),
) );
ck( 'nothing is done yet', array( WPCPM_Mentor_Activation::$calls, states( $ids ) ), array( array(), array( 'selected', 'selected', 'selected', 'selected', 'new' ) ) );
ck( 'Go back leads to the list with the two selected still', selected_in( page( way( 'redirect:' . html_entity_decode( preg_replace( '#^.*href="([^"]+)"[^>]*>Go back.*$#s', '$1', $page ) ) ) ) ), array( (string) $ids['Ana'], (string) $ids['Cas'] ) );

echo "\n=== The press ===\n";

$went = press( $page, 'Make 2 applicants mentors', array( 'note' => "  Saw both certificates.\n" ) );
ck( 'each is made a mentor by the code of their own page, with the note, in one rebuild and one message to Slack', array( WPCPM_Mentor_Activation::$calls, states( $ids ), $GLOBALS['batches'], WPCPM_Mentor_Checker_Slack::$flushed ), array( array( array( $ids['Ana'], 9, 'Saw both certificates.' ), array( $ids['Cas'], 9, 'Saw both certificates.' ) ), array( 'active', 'selected', 'active', 'selected', 'new' ), 1, 1 ) );
ck( 'it comes back to the list, which names them and says the invitation is on its way', array( way( $went ), told_in( course() ) ), array( array( SHOW => 'course' ), array( 'success: 2 applicants are mentors now: Example Ana, Example Cas. The invitation with the welcome is on its way.' ) ) );
WPCPM_Mentor_Activation::$calls = array();
press( $page, 'Make 2 applicants mentors' );
ck( 'the page works once', array( WPCPM_Mentor_Activation::$calls, told_in( course() ) ), array( array(), array( 'error: That page is out of date, so nothing was done. Select the applicants again.' ) ) );

$ids = waiting();
$GLOBALS['answers'] = array(
	$ids['Ana'] => array( 'outcome' => 'activated', 'airtable' => 'site', 'held' => 'login' ),
	$ids['Ben'] => array( 'outcome' => 'activated', 'airtable' => 'site', 'held' => '', 'invited' => false ),
	$ids['Cas'] => array( 'outcome' => 'no-account', 'message' => 'Nothing.' ),
);
list( $page ) = check( array( $ids['Ana'], $ids['Ben'], $ids['Cas'], $ids['Dee'] ) );
press( $page, 'Make 4 applicants mentors' );
ck( 'whose invitation is held, who needs none, and who could not be made one: each is named with what to do', told_in( course() ), array(
	'success: 3 applicants are mentors now: Example Ana, Example Ben, Example Dee. The invitation with the welcome is on its way to Example Dee.',
	'warning: No invitation yet: an account they had was linked by its WordPress.org username alone. Open the mentor, check that the account is theirs, and invite them there: Example Ana. No invitation, because they are Administrators and sign in already: Example Ben. Their account could not be made, so they still wait. The reason is on their page: Example Cas.',
) );

$ids = waiting();
$GLOBALS['answers'] = array( $ids['Ana'] => array( 'outcome' => 'activated', 'airtable' => 'site', 'held' => '', 'invited' => false, 'unqueued' => true ), $ids['Ben'] => array( 'outcome' => 'activated', 'airtable' => 'site', 'held' => '', 'invited' => true, 'unqueued' => false ) );
list( $page ) = check( array( $ids['Ana'], $ids['Ben'] ) );
press( $page, 'Make 2 applicants mentors' );
ck( 'whose invitation the queue did not take: named with what to do, and not among those it is on its way to', told_in( course() ), array(
	'success: 2 applicants are mentors now: Example Ana, Example Ben. The invitation with the welcome is on its way to Example Ben.',
	'warning: No invitation yet: the queue was busy. Open the mentor and invite them there: Example Ana.',
) );

$ids = waiting();
$GLOBALS['answers'] = array( $ids['Ana'] => array( 'outcome' => 'already-mentor' ), $ids['Ben'] => array( 'outcome' => 'busy' ) );
list( $page ) = check( array( $ids['Ana'], $ids['Ben'] ) );
press( $page, 'Make 2 applicants mentors' );
ck( 'nobody new: nothing is claimed, and Slack is told nothing', array( told_in( course() ), WPCPM_Mentor_Checker_Slack::$flushed ), array( array( 'warning: Mentors already, so their application was only filed under Made a mentor: Example Ana. Another request was working on their application at that moment. Try again in a minute: Example Ben.' ), 0 ) );

echo "\n=== What changes in between ===\n";

$ids = waiting();
list( $page, $went ) = check( array( $ids['Ana'], $ids['Ben'], $ids['Cas'] ) );
App::decide( $ids['Ana'], App::STATE_LAPSED, App::EVENT_WITHDRAWN, 11, 'Wrote to us.' );
App::decide( $ids['Ben'], App::STATE_SPAM, App::EVENT_SPAM, 11 );
$again = page( way( $went ) );
ck( 'one a colleague closed is left out and named, one filed as spam since is not spoken of', array( title_in( $again ), has( plain( $again ), 'Changed by somebody else in the meantime, so nothing was done for them: Example Ana.' ), has( $again, 'Example Ben' ) ), array( 'Make 1 applicant a mentor', true, false ) );
press( $page, 'Make 3 applicants mentors' );
ck( 'and a press of the older page does nothing for them either', array( array_column( WPCPM_Mentor_Activation::$calls, 0 ), states( $ids ) ), array( array( $ids['Cas'] ), array( 'lapsed', 'spam', 'active', 'selected', 'new' ) ) );

$ids = waiting();
list( $page ) = check( array( $ids['Ana'], $ids['Ben'], $ids['Cas'] ) );
update_post_meta( $ids['Ana'], App::META_FIELDS, array( 'email' => 'other@example.org' ) + App::fields_of( App::application( $ids['Ana'] ) ) );
update_post_meta( $ids['Ben'], App::META_USER, 77 );
press( $page, 'Make 3 applicants mentors' );
ck( 'one whose application got another address, or another account, is not made a mentor from the older page: the invitation would go there', array( array_column( WPCPM_Mentor_Activation::$calls, 0 ), has( implode( ' ', told_in( course() ) ), 'Changed by somebody else in the meantime, so nothing was done for them: Example Ana, Example Ben.' ) ), array( array( $ids['Cas'] ), true ) );

$ids = waiting();
list( $page, $went ) = check( array( $ids['Ana'] ) );
$GLOBALS['settings']['mentor_activation_enabled'] = false;
ck( 'the setting turned off meanwhile: the page has no button, and says why', array( title_in( $again = page( way( $went ) ) ), has( plain( $again ), 'Make mentors from applications is off in Settings, so nobody is made a mentor: Example Ana.' ) ), array( 'Nothing to do for the applicants you selected', true ) );

$ids = waiting();
list( $page, $went ) = check( array( $ids['Ana'], $ids['Ben'] ) );
$went = press( $page, 'Make 2 applicants mentors', array( 'note' => str_repeat( 'x', 2001 ) ) );
$again = page( way( $went ) );
ck( 'a note that is too long: nothing is done, and the page is there again with the note and what is wrong', array( WPCPM_Mentor_Activation::$calls, title_in( $again ), has( $again, str_repeat( 'x', 2001 ) ), told_in( $again ) ), array( array(), 'Make 2 applicants mentors', true, array( 'error: Nothing was done. The note is longer than 2,000 characters: shorten it and press again.' ) ) );

$ids = waiting();
list( $page, $went ) = check( array( $ids['Ana'], $ids['Ben'] ) );
$draft = way( $went )['wpcpm_mentor_applications_check'];
$done  = Bulk::press( $draft, array( (string) $ids['Ana'], (string) $ids['Ben'] ), array( 'note' => 'Seen.' ), 9, 0.0 );
$again = page( array( SHOW => 'course', 'wpcpm_mentor_applications_check' => $done['id'] ) );
ck( 'what one press has no time for waits on a page of its own, with the note', array( count( $done['done'] ), $done['left'], $done['id'] !== $draft, title_in( $again ), rows_in( $again )[0][0], has( $again, 'Seen.</textarea>' ) ), array( 1, 1, true, 'Make 1 applicant a mentor', 'Example Ben', true ) );

echo "\n=== Who and when ===\n";

$ids = waiting();
$GLOBALS['frozen'] = true;
list( $page, $went ) = check( array( $ids['Ana'] ) );
ck( 'while the record is frozen nothing is started', array( isset( way( $went )['wpcpm_mentor_applications_check'] ), told_in( $page ) ), array( false, array( 'warning: The record is frozen.' ) ) );
$ids = waiting();
$list = course();
$GLOBALS['manage'] = array( 11 );
ck( 'only who manages the program', array( has( (string) press( $list, BAR, array( PICK => array( (string) $ids['Ana'] ), DOING => 'complete' ) ), 'administrator-dashboard' ), WPCPM_Mentor_Activation::$calls ), array( false, array() ) );
$ids = waiting();
for ( $i = 0; $i < 60; $i++ ) { applied( 'Pat' . sprintf( '%02d', $i ), 'selected', '2026-12-01', '2026-12-02' ); }
$every = page( array( SHOW => 'course', 'wpcpm_mentor_applications_select' => 'every' ) );
ck( 'everybody on every page selected: how many are out of sight, once how to leave one out, and the way to this page alone', array( has( plain( $every ), '64 selected, 44 of them on other pages To leave one out, clear the box; the others stay selected. Press the button.' ), substr_count( plain( $every ), 'the others stay selected' ), has( plain( $every ), 'Select only the 20 on this page' ) ), array( true, 1, true ) );
$went  = press( $every, LAST, array( DOING => 'complete', PICK => array_slice( selected_in( $every ), 1 ) ) );
ck( 'everybody on every page but the one whose box was cleared', array( title_in( $page = page( way( $went ) ) ), has( plain( $page ), 'Not selected, because you cleared their box: Example Ana.' ) ), array( 'Make 63 applicants mentors', true ) );

finish();
