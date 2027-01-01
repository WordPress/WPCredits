<?php
/**
 * Several students at once in the Students view (1.123.140), on the screen: the boxes, the bar with every action from the
 * start, the page to check first, and what a press says. What is done to each student's record is held, on the real
 * record, by bin/test-enrollment-card.php.
 *
 * - **What can be done is in sight before anybody is selected**: every action a student of the list can take is a button, on whatever page the student is.
 * - **Nothing is done by the bar.** It opens a page that says who it is for, who is left out and why, and what it asks.
 * - **Every way back is to the list as it stood**, with the same students selected after Go back.
 *
 * Run: php bin/test-students-bulk.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/stubs/students-world.php';

class_alias( 'WPCPM_Students_Bulk_View', 'Bulk' );
/** The record, while it takes no change. */
class WPCPM_People_Freeze {
	public static function holds() { return ! empty( $GLOBALS['frozen'] ); }
	public static function card_line() { return 'The record is frozen.'; }
}

/** The bar's buttons: by group, each its value, its words and whether it is red. */
function acts_in( $html ) {
	$out = array();
	foreach ( array_slice( explode( '<div class="wpcpm-ui-pick-bar__group"', $html ), 1 ) as $group ) {
		preg_match( '#aria-label="([^"]*)"#', $group, $name );
		preg_match_all( '#<button type="submit" class="([^"]*)" name="wpcpm_students_do" value="([^"]*)" data-wpcpm-do="([^"]*)">([^<]*)</button>#', $group, $m, PREG_SET_ORDER );
		$out[ $name[1] ] = array_map( static function ( $b ) { return $b[4] . ( has( $b[1], 'danger' ) ? ' (red)' : '' ) . ( $b[2] === $b[3] ? '' : ' MISNAMED' ); }, $m );
	}
	return $out;
}
/** What each box can be selected for, by the row's key. */
function cans_in( $html ) {
	preg_match_all( '#<input type="checkbox" class="wpcpm-ui-pick__box" form="wpcpm-students-bulk" name="wpcpm_students_selected\[\]" value="([^"]*)"[^>]*?(?: data-wpcpm-can="([^"]*)")?>#', $html, $m, PREG_SET_ORDER );
	return array_combine( array_column( $m, 1 ), array_map( static function ( $one ) { return $one[2] ?? ''; }, $m ) );
}
/** The rows drawn selected. */
function selected_in( $html ) {
	preg_match_all( '#class="wpcpm-ui-pick__box"[^>]*value="([^"]*)" checked#', $html, $m );
	return $m[1];
}
/** One of the two presses, as its form is drawn; `$over` over its fields. */
function bulk_press( $method, $html, $words, array $over, $uid = 7 ) {
	list( $fields ) = form_with( $html, $words );
	$GLOBALS['uid'] = (int) $uid;
	View::forget();
	Invites::forget();
	$_POST = $over + (array) $fields;
	try { Bulk::$method(); } catch ( Exception $e ) { $_POST = array(); return $e->getMessage(); }
	$_POST = array();
	return 'no end';
}
/** A press of the bar. */
function check( $action, array $keys, array $list = array( 'wpcpm_students_show' => 'all' ), $uid = 7 ) {
	return bulk_press( 'handle_check', page( $list, $uid ), 'several students at once', array( Bulk::name( 'do' ) => $action, Bulk::name( 'selected' ) => $keys ), $uid );
}
/** The address a press went to, as a request's arguments. */
function way( $went ) {
	parse_str( (string) parse_url( substr( $went, strlen( 'redirect:' ) ), PHP_URL_QUERY ), $out );
	unset( $out['wpcpm_view'] );
	return $out;
}
/** The page a press of the bar opens. */
function opened( $action, array $keys, array $list = array( 'wpcpm_students_show' => 'all' ) ) { return page( way( check( $action, $keys, $list ) ) ); }
/** The messages of a page, each its tone and its words. */
function told_in( $html ) {
	preg_match_all( '#<p class="wpcpm-dashboard__message wpcpm-dashboard__message--([a-z]+)[^>]*>(.*?)</p>#s', $html, $m, PREG_SET_ORDER );
	return array_map( static function ( $one ) { return $one[1] . ': ' . plain( $one[2] ); }, $m );
}
/** A page's title, its ledes and what it says of those left out. */
function title_in( $html ) { return preg_match( '#<p class="wpcpm-head__title">(.*?)</p>#s', $html, $m ) ? plain( $m[1] ) : ''; }
function ledes_in( $html ) { preg_match_all( '#<p class="wpcpm-head__lede">(.*?)</p>#s', $html, $m ); return array_map( 'plain', $m[1] ); }
function out_in( $html ) { return preg_match( '#<div class="wpcpm-students-check__out">(.*?)</div>#s', $html, $m ) ? array_map( 'plain', array_filter( explode( '</p>', $m[1] ) ) ) : array(); }

$S = 'Wyższa Szkoła Górnołąćka';

echo "=== The bar and the boxes ===\n";

here();
$GLOBALS['meta_reads'] = array();
$list = page( array( 'wpcpm_students_show' => 'all' ) );
ck( 'before anybody is selected, every action a student of this list can take is a button, in three groups; the ones that end an enrollment are red', acts_in( $list ), array(
	'Enrollment' => array( 'Enroll', 'Graduate', 'Mark as pending graduation', 'Pause', 'Reopen' ),
	'Email'      => array( 'Send invites', 'Resend invites', 'Send the welcome email' ),
	'Leaving'    => array( 'Drop out (red)', 'Not continuing (red)', 'Did not complete (red)', 'Mark as spam (red)' ),
) );
ck( 'no button of the bar is filled, and none asks or sends by itself', array( has( strstr( strstr( $list, 'wpcpm-ui-pick-bar__acts' ), '</form>', true ), 'class="wpcpm-btn"' ), has( strstr( strstr( $list, 'class="wpcpm-ui-pick-bar' ), '</form>', true ), 'data-wpcpm-confirm' ) ), array( false, false ) );
ck( 'the bar says what it is for, what to do first and what happens then', has( plain( $list ), 'What you can do with several students at once Select them in the list below, then press a button. You check everything on the next page before it is done. Select all 10 on this page' ), true );
ck( 'the current students have no Enroll, so the bar says where it is', array( has( plain( page() ), 'You check everything on the next page before it is done. To enroll students, open Waiting for a decision above.' ), has( plain( $list ), 'To enroll students' ), has( plain( page( array( 'wpcpm_students_show' => 'left' ) ) ), 'To enroll students' ) ), array( true, false, false ) );
ck( 'every row has a box that knows what its student can take: by the state, the welcome email and the invitation', cans_in( $list ), array(
	'ada'     => 'graduate pause pending welcome drop_out not_continuing failed invite',
	'bob'     => 'graduate pause pending welcome drop_out not_continuing failed invite',
	'bob-old' => 'reopen invite',
	'cid'     => 'graduate pause pending welcome drop_out not_continuing failed resend',
	'dan'     => 'graduate pause pending welcome drop_out not_continuing failed',
	'eve'     => 'graduate pause pending welcome drop_out not_continuing failed',
	'fay'     => 'enroll not_continuing spam',
	'gus'     => 'graduate pause pending welcome drop_out not_continuing failed',
	'hal'     => 'reopen invite',
	'ida'     => 'graduate pause pending welcome drop_out not_continuing failed resend',
) );
ck( 'which emails went is read by that one meta key', array_values( array_unique( $GLOBALS['meta_reads'] ) ), array( WPCPM_Enrollments::FIELDS['mailed'] ) );
$GLOBALS['mailed'] = array_fill_keys( array( 'ada', 'bob', 'cid', 'dan', 'eve', 'gus', 'ida' ), array( 'welcome' => array( 'by' => 'site' ) ) );
ck( 'an action nobody of the list can take is no button: the welcome email once everybody has had it', acts_in( page() )['Email'], array( 'Send invites', 'Resend invites' ) );
ck( 'the students who left can be reopened, and those never invited still can be', acts_in( page( array( 'wpcpm_students_show' => 'left' ) ) ), array( 'Enrollment' => array( 'Reopen' ), 'Email' => array( 'Send invites' ) ) );
ck( 'the boxes and the bar are the same under Never invited', array( array_keys( cans_in( page( array( 'wpcpm_students_invite' => 'never' ) ) ) ), array_keys( acts_in( page( array( 'wpcpm_students_invite' => 'never' ) ) ) ) ), array( array( 'ada', 'bob', 'dan', 'eve' ), array( 'Enrollment', 'Email', 'Leaving' ) ) );
ck( 'where to change one student alone is said over the list', has( plain( $list ), 'Press a name to open one student and change their track, mentor or dates.' ), true );
ck( 'Select all, with no script: the page drawn with every student selected, and the bar counts them', array( count( selected_in( page( array( 'wpcpm_students_show' => 'all', Bulk::name( 'select' ) => '1' ) ) ) ), has( plain( page( array( 'wpcpm_students_show' => 'all', Bulk::name( 'select' ) => '1' ) ) ), count( cans_in( $list ) ) . ' selected Press a button.' ) ), array( count( cans_in( $list ) ), true ) );
ck( 'nobody in the list: no bar', has( page( array( 'wpcpm_students_find' => 'nobody' ) ), 'wpcpm-ui-pick-bar' ), false );
$GLOBALS['on_site'] = false;
$off                = page();
$GLOBALS['on_site'] = true;
ck( 'while the site does not keep the record: no box and no bar', array( cans_in( $off ), has( $off, 'wpcpm-ui-pick-bar' ), has( $off, 'method="post"' ) ), array( array(), false, false ) );

echo "\n=== The page to check first ===\n";

here();
$GLOBALS['enrollments'][1]['state'] = 'paused';
$GLOBALS['enrollments'][3]['state'] = 'pending';
$first = static function ( $action ) { return array_values( array_slice( out_in( opened( $action, array( 'ada', 'bob', 'cid' ) ) ), 1 ) ); };
ck( 'one step away: which button to press for them first; none where that would undo what is asked', array( $first( 'graduate' ), $first( 'drop_out' ), $first( 'pause' ), $first( 'pending' ) ), array(
	array( 'Paused now, so this does not fit: Example Bob. Press Resume for them first.' ),
	array( 'Pending graduation now, so this does not fit: Example Cid. Press Back to the track for them first.' ),
	array( 'Paused now, so this does not fit: Example Bob.', 'Pending graduation now, so this does not fit: Example Cid. Press Back to the track for them first.' ),
	array( 'Paused now, so this does not fit: Example Bob. Press Resume for them first.', 'Pending graduation now, so this does not fit: Example Cid.' ),
) );

here();
$at   = array( 'wpcpm_students_show' => 'all', 'wpcpm_students_track' => 'track-dev', 'wpcpm_students_sort' => 'started' );
$went = check( 'graduate', array( 'ada', 'cid', 'fay', 'hal' ), $at );
$way  = way( $went );
ck( 'a press of the bar does nothing but open the page, whose address holds the list as it stood', array( $GLOBALS['performed'], array_diff_key( $way, array( Bulk::name( 'check' ) => 1 ) ), strlen( $way[ Bulk::name( 'check' ) ] ?? '' ) ), array( array(), $at, 20 ) );
$page = page( $way );
ck( 'its title says the act and for how many, then what happens and that nothing has yet', array( title_in( $page ), ledes_in( $page ) ), array( 'Graduate 2 students', array( 'They graduate on the day you choose.', 'Nothing is done until you press Graduate 2 students.' ) ) );
ck( 'who is left out, and why, by name', out_in( $page ), array( '2 of the 4 you selected are left out', 'Waiting for a decision now, so this does not fit: Example Fay.', 'Dropped out now, so this does not fit: Example Hal.' ) );
ck( 'the students it is for: their state now and after, and who gets an email, since it differs', array( heads_in( $page ), rows_in( $page ) ), array( array( 'Student', 'Track', 'Now', 'After', 'Email' ), array(
	array( 'Example Ada ' . $S, 'Developer', 'Enrolled', 'Graduated', 'The student is emailed.' ),
	array( 'Example Cid ' . $S, 'Developer', 'Enrolled', 'Graduated', 'The student and their tutor are emailed.' ),
) ) );
ck( 'it asks the day once, today unless another is chosen, and a note', array( 1 === preg_match( '#<input type="date"[^>]*name="graduates_on"[^>]*value="' . gmdate( 'Y-m-d' ) . '"#', $page ) || 1 === preg_match( '#name="graduates_on"[^>]*#', $page, $m ) && has( $m[0], gmdate( 'Y-m-d' ) ), has( $page, 'name="note"' ), has( $page, 'name="reason"' ) ), array( true, true, false ) );
ck( 'it stands in the list\'s place: no bar, no box', array( cans_in( $page ), has( $page, 'wpcpm-ui-pick-bar' ) ), array( array(), false ) );
ck( 'the button is the act in full, filled; Go back is beside it', array( 1 === preg_match( '#<button type="submit" class="wpcpm-btn">Graduate 2 students</button>#', $page ), 1 === preg_match( '#<a class="[^"]*btn--secondary[^"]*" href="([^"]*)">Go back</a>#', $page, $m ) ), array( true, true ) );
$back = page( way( 'redirect:' . html_entity_decode( $m[1] ) ) );
ck( 'Go back: the list as it stood, with the same students selected', array( selected_in( $back ), has( plain( $back ), '4 selected' ) ), array( array( 'ada', 'cid', 'fay', 'hal' ), true ) );
ck( 'one sentence where everybody gets the same email, and no column for it', array( heads_in( $same = opened( 'pause', array( 'ada', 'cid' ) ) ), ledes_in( $same )[0] ), array( array( 'Student', 'Track', 'Now', 'After' ), 'Each enrollment stands still until you press Resume. Nobody is emailed.' ) );
ck( 'one that ends an enrollment is red, asks for what the record needs and names it', array( 1 === preg_match( '#<button type="submit" class="[^"]*btn--danger[^"]*">Record 1 student as dropped out</button>#', $red = opened( 'drop_out', array( 'ada' ) ) ), has( $red, 'name="reason"' ), has( plain( $red ), 'Choose a reason Withdrew No answer' ), has( plain( $red ), 'What the email says of the reason.' ) ), array( true, true, true, true ) );
ck( 'the three that end an enrollment say whom each is for, so a wrong choice is seen here', array( ledes_in( $red )[0], ledes_in( opened( 'not_continuing', array( 'ada' ) ) )[0], ledes_in( opened( 'failed', array( 'ada' ) ) )[0] ), array( 'For students who left or stopped taking part. They are recorded as dropped out. The student is emailed.', 'For students who will not go on for another reason. They are recorded as not continuing. Nobody is emailed.', 'For students whose time ended with the work not finished. They are recorded as not having completed the program. Nobody is emailed.' ) );
ck( 'to enroll: a mentor for all or each student\'s own, a start date or each student\'s own, and the welcome email', array( title_in( $in = opened( 'enroll', array( 'fay' ) ) ), has( $in, 'name="mentor"' ), has( plain( $in ), 'Each student\'s own, if they have one' ), has( $in, 'name="start"' ), has( $in, 'name="welcome"' ) ), array( 'Enroll 1 student', true, true, true, true ) );
$GLOBALS['enrollments'][] = enrollment( 'fay2', 0, 'Example Fay Two', 'registered' );
$GLOBALS['said']          = array(
	'fay'  => array( 'chose' => '', 'asked' => 'The student asked for: Developer.' ),
	'fay2' => array( 'chose' => 'The school chose: Developer.', 'asked' => 'The student asked for: Designer.' ),
);
$whose                    = way( check( 'enroll', array( 'fay', 'fay2' ), array( 'wpcpm_students_show' => 'all' ) ) );
$GLOBALS['history_reads'] = array();
$whose                    = page( $whose );
ck( 'and it says the track each is enrolled in, and whose choice it is, in the words of the student\'s own page', array( ledes_in( $whose )[0], array_column( rows_in( $whose ), 1 ) ), array( 'Each student is enrolled in the track shown.', array( 'Developer The student asked for: Developer.', 'Developer The school chose: Developer. The student asked for: Designer.' ) ) );
ck( 'read once for the page, not once for each', $GLOBALS['history_reads'], array( array( 'fay', 'fay2' ) ) );
ck( 'the page to check of another action says a wish as a wish', array_column( rows_in( opened( 'spam', array( 'fay', 'fay2' ) ) ), 1 ), array( 'Asked for: Developer', 'Developer' ) );
here();
$nobody = opened( 'enroll', array( 'ada', 'cid' ) );
ck( 'nobody it fits: it says so and why, with nothing to press but Go back', array( title_in( $nobody ), out_in( $nobody ), has( $nobody, 'type="submit"' ), has( plain( $nobody ), 'Go back' ) ), array( 'Nothing to do for the students you selected', array( 'Why', 'Enrolled now, so this does not fit: Example Ada, Example Cid.' ), false, true ) );
here();
$GLOBALS['enrollments'][7]['state'] = 'dropped_out';
$GLOBALS['enrollments'][8]['track'] = 'taken-off';
$GLOBALS['tracks_off']              = array( 'taken-off' );
ck( 'nobody is reopened on a track that is not on the live site: they are left out, and it says what has to be done first', array( array_column( array_slice( $GLOBALS['enrollments'], 7, 2 ), 'key' ), title_in( $page = opened( 'reopen', array( 'gus', 'hal' ) ) ), out_in( $page ) ), array( array( 'gus', 'hal' ), 'Reopen 1 enrollment', array( '1 of the 2 you selected is left out', 'Their track has to be on the live site first. Publish it in the Track Builder, then reopen them: Example Hal.' ) ) );
unset( $GLOBALS['tracks_off'] );
here();
$many = array();
foreach ( range( 1, 12 ) as $n ) { $GLOBALS['enrollments'][] = enrollment( 'more' . $n, 0, 'Example More ' . $n ); $many[] = 'more' . $n; }
ck( 'a long list has its two buttons over it too', substr_count( opened( 'pause', $many ), '>Pause 12 enrollments</button>' ), 2 );

echo "\n=== The invitations ===\n";

here();
$page = opened( 'invite', array( 'ada', 'bob', 'bob-old', 'cid', 'dan', 'eve', 'fay', 'gus' ) );
ck( 'only those who can be sent a first one, each person once', array( title_in( $page ), heads_in( $page ), array_column( rows_in( $page ), 0 ) ), array( 'Send 2 invitations', array( 'Student', 'Track', 'Invitation sent' ), array( 'Example Ada ' . $S, 'Example Bob ' . $S ) ) );
ck( 'and why not the others, with where to go instead', out_in( $page ), array(
	'5 of the 7 you selected are left out',
	'Invited before. On the list, press Resend invites for them: Example Cid.',
	'Their invitation is waiting to be sent already: Example Dan.',
	'On hold. Press the name in the list, check that the account is this person\'s, and invite them there: Example Eve.',
	'No student account, so there is nobody to invite: Example Fay, Example Gus.',
) );
ck( 'they are queued as first invitations, and the list says so', array( bulk_press( 'handle_do', $page, 'Send 2 invitations', array() ), $GLOBALS['queued'], told_in( page() ) ), array( 'redirect:' . HERE . '&wpcpm_students_show=all', array( array( array( 201, 202 ), false ) ), array( 'success: Queued 2, resend 0. They go to: Example Ada, Example Bob.', 'info: Left out: 5. Invited before. On the list, press Resend invites for them: Example Cid. Their invitation is waiting to be sent already: Example Dan. On hold. Press the name in the list, check that the account is this person\'s, and invite them there: Example Eve. No student account, so there is nobody to invite: Example Fay, Example Gus.' ) ) );
$GLOBALS['invite_queue'] = array( 204 ); // The two went.
$page                    = opened( 'resend', array( 'ada', 'cid' ) );
ck( 'another one: when the last went, and what it does to the link in it', array( rows_in( $page ), ledes_in( $page )[0], out_in( $page )[1] ), array( array( array( 'Example Cid ' . $S, 'Developer', '3 September 2026' ) ), 'Each student gets an email with a new link to set a password. The link in their earlier email stops working.', 'Never invited. On the list, press Send invites for them: Example Ada.' ) );
$GLOBALS['queued']        = array();
$GLOBALS['queue_refuses'] = array( 203 );
$went                     = bulk_press( 'handle_do', $page, 'Resend 1 invitation', array() );
$page                     = page( way( $went ) );
ck( 'queued as another one; when the queue is busy the page stays, to press again', array( $GLOBALS['queued'], told_in( $page ), title_in( $page ), array_column( rows_in( $page ), 0 ) ), array( array( array( array( 203 ), true ) ), array( 'info: The queue was busy for a moment and nothing was queued. Press the button again.', 'info: Left out: 1. Never invited. On the list, press Send invites for them: Example Ada.' ), 'Resend 1 invitation', array( 'Example Cid ' . $S ) ) );

$GLOBALS['queue_refuses'] = array();
$GLOBALS['invite_queue']  = array( 204 );
$GLOBALS['queue_sends']   = array( 201 );
$gone                     = bulk_press( 'handle_do', opened( 'invite', array( 'ada', 'bob' ) ), 'Send 2 invitations', array() );
ck( 'one the site sent at that very moment is no longer in the queue, and is counted with the others, not offered again', told_in( page( way( $gone ) ) ), array( 'success: Queued 2, resend 0. They go to: Example Ada, Example Bob.' ) );
unset( $GLOBALS['queue_sends'], $GLOBALS['umeta'][201] );

$GLOBALS['queue_refuses'] = array( 202 );
$GLOBALS['invite_queue']  = array( 204 );
$page                     = opened( 'invite', array( 'ada', 'bob' ) );
$went                     = bulk_press( 'handle_do', $page, 'Send 2 invitations', array() );
$rest                     = page( way( $went ) );
ck( 'who the queue did not take is on the page still, and the message names only those it took', array( told_in( $rest ), title_in( $rest ), array_column( rows_in( $rest ), 0 ) ), array( array( 'success: Queued 1, resend 0. They go to: Example Ada.', 'info: 1 student is still to do. Press Send 1 invitation to go on.' ), 'Send 1 invitation', array( 'Example Bob ' . $S ) ) );
$GLOBALS['queued']        = array();
$GLOBALS['queue_refuses'] = array();
$old                      = bulk_press( 'handle_do', $page, 'Send 2 invitations', array() );
$said                     = told_in( page() );
bulk_press( 'handle_do', $rest, 'Send 1 invitation', array() );
ck( 'the first page, open in a second tab, does nothing more; the page that followed it does', array( $old, $said, $GLOBALS['queued'] ), array( 'redirect:' . HERE . '&wpcpm_students_show=all', array( 'error: That page is out of date, so nothing was done. Select the students again.' ), array( array( array( 202 ), false ) ) ) );

here();
foreach ( range( 301, 360 ) as $n ) {
	student( $n, 'Example Many ' . $n );
	$GLOBALS['enrollments'][] = enrollment( 'm' . $n, $n, 'Example Many ' . $n );
}
$GLOBALS['queued'] = array();
$keys              = array_map( static function ( $n ) { return 'm' . $n; }, range( 301, 360 ) );
$draft             = WPCPM_Students_Bulk::draft( 'invite', $keys );
$first             = WPCPM_Students_Bulk::press( $draft, $keys, array(), 7, 0.0 );
ck( 'a long run of invitations stops at its time too, and the rest wait under an id of their own', array( count( $first['asked'] ), $first['left'], $first['id'] === $draft, count( WPCPM_Students_Bulk::drafted( $first['id'] )['rows'] ), array_map( static function ( $one ) { return count( $one[0] ); }, $GLOBALS['queued'] ) ), array( 25, 35, false, 35, array( 25 ) ) );
$second = WPCPM_Students_Bulk::press( $first['id'], $keys, array(), 7 );
ck( 'the next press takes the rest', array( count( $second['asked'] ), $second['left'], count( $GLOBALS['invite_queue'] ) ), array( 35, 0, 61 ) );

here();
$draft = WPCPM_Students_Bulk::draft( 'pause', array( 'ada', 'cid' ) );
$first = WPCPM_Students_Bulk::press( $draft, array( 'ada', 'cid' ), array( 'note' => 'So' ), 7, 0.0 );
ck( 'so does a decision that ran out of time: an id of its own, with what was typed', array( $first['left'], $first['id'] === $draft, WPCPM_Students_Bulk::press( $draft, array( 'ada', 'cid' ), array(), 7 ), WPCPM_Students_Bulk::drafted( $first['id'] )['typed'] ), array( 1, false, null, array( 'note' => 'So' ) ) );

echo "\n=== The press ===\n";

here();
$way  = way( check( 'graduate', array( 'ada', 'cid', 'hal' ), $at ) );
$page = page( $way );
$went = bulk_press( 'handle_do', $page, 'Graduate 2 students', array( 'graduates_on' => gmdate( 'Y-m-d' ), 'note' => 'Together' ) );
ck( 'each student is graduated by the code of their own page, with what the page asked, the state it was drawn in and who pressed', array( $GLOBALS['performed'], $GLOBALS['batches'] ), array( array_map( static function ( $key ) { return array( 'graduate', $key, array( 'graduates_on' => gmdate( 'Y-m-d' ), 'note' => 'Together' ), 7, 'enrolled' ); }, array( 'ada', 'cid' ) ), 1 ) );
$list = page( way( $went ) );
ck( 'back on the list as it stood: who is graduated now, how many were emailed, and who was left out', array( way( $went ), told_in( $list ), selected_in( $list ) ), array( $at, array( 'success: 2 students are now Graduated: Example Ada, Example Cid. The certificate email went to each of them.', 'info: Left out: 1. Dropped out now, so this does not fit: Example Hal.' ), array() ) );
ck( 'said once', told_in( page() ), array() );
ck( 'the same page pressed again does nothing', array( bulk_press( 'handle_do', $page, 'Graduate 2 students', array( 'graduates_on' => gmdate( 'Y-m-d' ) ) ), count( $GLOBALS['performed'] ), told_in( page() ) ), array( $went, 2, array( 'error: That page is out of date, so nothing was done. Select the students again.' ) ) );
ck( 'its address opened again shows the list, and says so', array( told_in( $old = page( $way ) ), has( $old, 'wpcpm-ui-pick-bar' ) ), array( array( 'error: That page is out of date, so nothing was done. Select the students again.' ), true ) );

here();
$later = gmdate( 'Y-m-d', time() + 5 * DAY_IN_SECONDS );
bulk_press( 'handle_do', opened( 'graduate', array( 'ada' ) ), 'Graduate 1 student', array( 'graduates_on' => $later ) );
ck( 'for a later day: when they graduate, and that the email goes then', told_in( page() ), array( 'success: 1 student graduates on ' . WPCPM_Dates::day( $later ) . ': Example Ada. The certificate email goes on that day.' ) );

here();
$went = bulk_press( 'handle_do', $page = opened( 'drop_out', array( 'ada', 'bob' ) ), 'Record 2 students as dropped out', array( 'reason' => '', 'note' => 'So far' ) );
$page = page( way( $went ) );
ck( 'a field that needs something: the page again, saying what, with what was typed', array( title_in( $page ), told_in( $page ), has( plain( $page ), 'Choose a reason.' ), has( $page, ">\nSo far</textarea>" ), WPCPM_People::enrollment( 'ada' )['state'] ), array( 'Record 2 students as dropped out', array( 'error: Choose a reason.' ), true, true, 'enrolled' ) );
$GLOBALS['refuse'] = array( 'bob' => 'Nothing was changed: somebody else was changing this student\'s record at that moment. Try again in a minute.' );
bulk_press( 'handle_do', $page, 'Record 2 students as dropped out', array( 'reason' => 'Withdrew' ) );
ck( 'one refused is named with the reason, beside who was done', told_in( page() ), array( 'success: 1 student is now Dropped out: Example Ada. An email went to them.', 'warning: Example Bob: Nothing was changed: somebody else was changing this student\'s record at that moment. Try again in a minute.' ) );

here();
foreach ( $many as $n => $key ) { $GLOBALS['enrollments'][] = enrollment( $key, 0, 'Example More ' . ( $n + 1 ) ); }
bulk_press( 'handle_do', opened( 'pause', array_slice( $many, 0, 7 ) ), 'Pause 7 enrollments', array() );
ck( 'a long line of names is cut after five', told_in( page() ), array( 'success: 7 students are now Paused: Example More 1, Example More 2, Example More 3, Example More 4, Example More 5 and 2 more. Nobody was emailed.' ) );

here();
$page = opened( 'pause', array( 'ada', 'bob', 'cid' ) );
$GLOBALS['enrollments'][1]['state'] = 'paused';
bulk_press( 'handle_do', $page, 'Pause 3 enrollments', array() );
ck( 'one somebody else changed while the page was open is left as it is, and named', array( told_in( page() ), array_column( $GLOBALS['performed'], 1 ) ), array( array( 'success: 2 students are now Paused: Example Ada, Example Cid. Nobody was emailed.', 'warning: Changed by somebody else in the meantime, so nothing was done for them: Example Bob.' ), array( 'ada', 'cid' ) ) );

here();
$page                                = opened( 'invite', array( 'ada', 'bob' ) );
$GLOBALS['users'][202]->user_email = 'other@example.test';
$GLOBALS['queued']                   = array();
bulk_press( 'handle_do', $page, 'Send 2 invitations', array() );
ck( 'one whose account got another address since the page was drawn is sent nothing, and is named', array( $GLOBALS['queued'], told_in( page() ) ), array( array( array( array( 201 ), false ) ), array( 'success: Queued 1, resend 0. They go to: Example Ada.', 'warning: Changed by somebody else in the meantime, so nothing was done for them: Example Bob.' ) ) );
here();
student( 220, 'Example Zoe' );
$page                                 = opened( 'graduate', array( 'ada', 'cid' ) );
$GLOBALS['enrollments'][0]['user_id'] = 220;
bulk_press( 'handle_do', $page, 'Graduate 2 students', array( 'graduates_on' => gmdate( 'Y-m-d' ) ) );
ck( 'and one whose enrollment got another account is not graduated, since the certificate email would go there', array( array_column( $GLOBALS['performed'], 1 ), told_in( page() )[1] ?? '' ), array( array( 'cid' ), 'warning: Changed by somebody else in the meantime, so nothing was done for them: Example Ada.' ) );
here();
$GLOBALS['enrollments'][0]['user_id'] = 0;
$page                                 = opened( 'pause', array( 'ada' ) );
$GLOBALS['enrollments'][0]['email']   = 'other@example.test';
bulk_press( 'handle_do', $page, 'Pause 1 enrollment', array() );
ck( 'with no account it is the enrollment\'s own address that counts', array( $GLOBALS['performed'], has( told_in( page() )[0] ?? '', 'Changed by somebody else in the meantime, so nothing was done for them: Example Ada.' ) ), array( array(), true ) );

here();
WPCPM_Flash::keep( WPCPM_Students_Bulk::KEPT, array( 'id' => 'before', 'action' => 'pause', 'rows' => array( 'ada enrolled' ), 'spared' => array() ), array(), HOUR_IN_SECONDS );
ck( 'a page drawn before 1.123.141, which kept no account and no address, is out of date', WPCPM_Students_Bulk::drafted( 'before' ), null );

echo "\n=== Everybody the filters leave, on every page ===\n";

/** The bar's links: words => the request each opens. */
function links_in( $html ) {
	preg_match_all( '#<a class="wpcpm-ui-pick-bar__link" href="([^"]*)"[^>]*>([^<]*)</a>#', $html, $m, PREG_SET_ORDER );
	return array_combine( array_column( $m, 2 ), array_map( static function ( $one ) { return way( 'redirect:' . html_entity_decode( $one[1] ) ); }, $m ) );
}
/** The ten enrollments of here(), and 60 more, the last five paused. */
function crowd() {
	here();
	$GLOBALS['enrollments'][2]['key'] = 'bobold'; // A key as the record makes them, which a press takes.
	foreach ( range( 1, 60 ) as $n ) { $GLOBALS['enrollments'][] = enrollment( 'z' . sprintf( '%02d', $n ), 0, 'Example Zoe ' . sprintf( '%02d', $n ), $n > 55 ? 'paused' : 'enrolled' ); }
}
crowd();
$all  = array( 'wpcpm_students_show' => 'all' );
$list = page( $all );
ck( 'a list of more pages than one offers them all, beside the page\'s own', array_keys( links_in( $list ) ), array( 'Select all 20 on this page', 'Select all 70 on all 4 pages', 'Clear selection' ) );
ck( 'a list of one page does not', array_keys( links_in( page( array( 'wpcpm_students_show' => 'paused' ) ) ) ), array( 'Select all 5 on this page', 'Clear selection' ) );
$every = links_in( $list )['Select all 70 on all 4 pages'];
$whole = page( $every );
ck( 'chosen: the page\'s rows are selected, and the bar counts everybody and says where the others are', array( count( selected_in( $whole ) ), has( plain( $whole ), '70 selected, 50 of them on other pages To leave one out, clear the box; the others stay selected. Press a button.' ) ), array( 20, true ) );
ck( 'what the script needs to go on counting: how many are on other pages, and what they can take', 1 === preg_match( '#data-wpcpm-rest="50" data-wpcpm-rest-can="([^"]*)"#', $whole, $m ) ? array_values( array_diff( explode( ' ', $m[1] ), array( 'graduate', 'pause', 'pending', 'welcome', 'drop_out', 'not_continuing', 'failed' ) ) ) : 'none', array( 'resume' ) );
ck( 'an action only a student of another page can take is a button too, before anybody is selected as well: the list goes on in pages, what can be done with it does not', array( in_array( 'Resume', acts_in( $list )['Enrollment'], true ), in_array( 'Resume', acts_in( $whole )['Enrollment'], true ), acts_in( $list ) === acts_in( page( $all + array( 'wpcpm_students_page' => '4' ) ) ) ), array( true, true, true ) );
ck( 'and nobody is said to be selected for it', array( has( $list, 'data-wpcpm-rest' ), has( plain( $list ), 'on other pages' ) ), array( false, false ) );
ck( 'the page alone, and nobody, are one press away again', array( links_in( $whole )['Select only the 20 on this page'] ?? null, links_in( $whole )['Clear selection'] ?? null, isset( links_in( $whole )['Select all 70 on all 4 pages'] ) ), array( $all + array( Bulk::name( 'select' ) => '1' ), $all, false ) );
$press = static function ( $html, $act, array $keys ) { return bulk_press( 'handle_check', $html, 'Clear selection', array( Bulk::name( 'do' ) => $act, Bulk::name( 'selected' ) => $keys ) ); };
$went  = $press( $whole, 'pause', selected_in( $whole ) );
$page  = page( way( $went ) );
ck( 'the page to check is for everybody of every page it fits, and names who is left out', array( title_in( $page ), count( rows_in( $page ) ), out_in( $page )[0] ?? '' ), array( 'Pause 62 enrollments', 62, '8 of the 70 you selected are left out' ) );
$back = page( way( 'redirect:' . html_entity_decode( preg_match( '#href="([^"]*)">Go back</a>#', $page, $m ) ? $m[1] : '' ) ) );
ck( 'Go back keeps those on other pages selected too', array( count( selected_in( $back ) ), has( plain( $back ), '70 selected, 50 of them on other pages' ) ), array( 20, true ) );
ck( 'and a press from there is for all of them again', title_in( page( way( $press( $back, 'pause', selected_in( $back ) ) ) ) ), 'Pause 62 enrollments' );
$some = array_values( array_diff( selected_in( $whole ), array( 'ada', 'z01' ) ) );
$page = page( way( $press( $whole, 'pause', $some ) ) );
ck( 'one unticked on the page is left alone', array( title_in( $page ), has( plain( $page ), 'Example Ada' ), has( plain( $page ), 'Example Zoe 01' ), has( plain( $page ), 'Example Zoe 02' ) ), array( 'Pause 60 enrollments', true, true, true ) );
ck( 'and is named, so that nobody has to wonder', array_values( array_filter( out_in( $page ), static function ( $one ) { return has( $one, 'cleared' ); } ) ), array( 'Not selected, because you cleared their box: Example Ada, Example Zoe 01.' ) );
ck( 'they are not among those it is for', array_intersect( array( 'Example Ada ' . $S, 'Example Zoe 01 ' . $S ), array_column( rows_in( $page ), 0 ) ), array() );
$back = page( way( 'redirect:' . html_entity_decode( preg_match( '#href="([^"]*)">Go back</a>#', $page, $m ) ? $m[1] : '' ) ) );
$page = page( way( $press( $back, 'pause', array_merge( selected_in( $back ), array( 'ada' ) ) ) ) );
ck( 'gone back, one ticked again is selected again, and the other is named still', array( title_in( $page ), has( plain( $page ), 'cleared their box: Example Zoe 01.' ) ), array( 'Pause 61 enrollments', true ) );
$tracked = array( 'wpcpm_students_find' => 'zoe 5' );
$page    = page( $tracked );
ck( 'everybody is everybody the filters leave', array( array_keys( links_in( page( $all + array( 'wpcpm_students_find' => 'zoe', 'wpcpm_students_rows' => '20' ) ) ) )[1], array_keys( links_in( $page ) ) ), array( 'Select all 60 on all 3 pages', array( 'Select all 10 on this page', 'Clear selection' ) ) );
$found = page( links_in( page( $all + array( 'wpcpm_students_find' => 'zoe', 'wpcpm_students_rows' => '20' ) ) )['Select all 60 on all 3 pages'] );
ck( 'and nobody else', title_in( page( way( $press( $found, 'drop_out', selected_in( $found ) ) ) ) ), 'Record 60 students as dropped out' );
$GLOBALS['enrollments'][] = enrollment( 'zz1', 0, 'Example Zoe 99' );
ck( 'one who came since the list was drawn is on the page to check with the others', title_in( page( way( $press( $found, 'drop_out', selected_in( $found ) ) ) ) ), 'Record 61 students as dropped out' );

crowd();
foreach ( range( 61, 170 ) as $n ) { $GLOBALS['enrollments'][] = enrollment( 'z' . $n, 0, 'Example Zoe ' . $n ); }
$whole = page( array( 'wpcpm_students_find' => 'zoe', Bulk::name( 'select' ) => 'every' ) );
$page  = page( way( $press( $whole, 'graduate', selected_in( $whole ) ) ) );
ck( 'the page to check lists every one of them, however many', array( title_in( $page ), count( rows_in( $page ) ) ), array( 'Graduate 165 students', 165 ) );
bulk_press( 'handle_do', $page, 'Graduate 165 students', array( 'graduates_on' => gmdate( 'Y-m-d' ) ) );
ck( 'and each of them is graduated', array( count( $GLOBALS['performed'] ), told_in( page() )[0] ), array( 165, 'success: 165 students are now Graduated: Example Zoe 01, Example Zoe 02, Example Zoe 03, Example Zoe 04, Example Zoe 05 and 160 more. The certificate email went to each of them.' ) );
crowd();
$whole = page( array( 'wpcpm_students_show' => 'all', Bulk::name( 'select' ) => 'every' ) );
$page  = page( way( $press( $whole, 'resume', selected_in( $whole ) ) ) );
ck( 'more than twenty left out: a few are named, then counted', 1 === preg_match( '#Enrolled now, so this does not fit: ([^.]*)\.#', implode( ' ', out_in( $page ) ), $m ) ? array( substr_count( $m[1], 'Example' ), 1 === preg_match( '# and \d+ more$#', $m[1] ) ) : 'not said', array( 5, true ) );
ck( 'and all of them are one press away, before anything is done', preg_match_all( '#<details class="wpcpm-students-check__all"><summary>([^<]*)</summary><p[^>]*>([^<]*)</p></details>#', $page, $m, PREG_SET_ORDER ) ? array( count( $m ), $m[0][1], substr_count( $m[0][2], ', ' ) + 1, false !== strpos( $m[0][2], 'Example Zoe 55' ) ) : 'none', array( 1, 'Show all 62 names', 62, true ) );
here();
$GLOBALS['enrollments'] = array();
foreach ( range( 1, WPCPM_Students_Bulk::MAX + 1 ) as $n ) { $GLOBALS['enrollments'][] = enrollment( 'k' . $n, 0, 'Example K' . $n ); }
$whole = page( array( Bulk::name( 'select' ) => 'every' ) );
$press( $whole, 'pause', selected_in( $whole ) );
ck( 'more than one press can hold: nothing is cut off, and it says what to do', told_in( page() ), array( 'error: You selected 5001 students, and 5000 is the most at once. Narrow the list first, for example by institution.' ) );
here();
ck( 'a selection that is gone, or is another\'s, says so', array( bulk_press( 'handle_check', page(), 'several students at once', array( Bulk::name( 'do' ) => 'pause', Bulk::name( 'base' ) => 'gone', Bulk::name( 'drawn' ) => '', Bulk::name( 'selected' ) => array( 'ada' ) ) ), told_in( page() ) ), array( 'redirect:' . HERE . '#wpcpm-students-bulk', array( 'error: That page is out of date, so nothing was done. Select the students again.' ) ) );

echo "\n=== What the page listed, and nothing else ===\n";

here();
$GLOBALS['enrollments'][6]['track'] = '';
$GLOBALS['enrollments'][]           = enrollment( 'fay2', 0, 'Example Fay Two', 'registered' );
$page = opened( 'enroll', array( 'fay', 'fay2' ) );
$GLOBALS['enrollments'][6]['track'] = 'track-dev';
bulk_press( 'handle_do', $page, 'Enroll 1 student', array( 'mentor' => '', 'start' => '', 'welcome' => '' ) );
ck( 'one the page left out stays left out, also when the action has come to fit them since', array( array_column( $GLOBALS['performed'], 1 ), told_in( page() )[0] ), array( array( 'fay2' ), 'success: 1 student is now Enrolled: Example Fay Two. Nobody was emailed.' ) );
here();
$page = opened( 'graduate', array( 'ada' ) );
$GLOBALS['holding'][ WPCPM_Students_Bulk::LOCK . 7 ] = true;
bulk_press( 'handle_do', $page, 'Graduate 1 student', array( 'graduates_on' => gmdate( 'Y-m-d' ) ) );
ck( 'a second press of the same page, while the first takes it, does nothing', array( $GLOBALS['performed'], told_in( page() ) ), array( array(), array( 'error: That page is out of date, so nothing was done. Select the students again.' ) ) );
unset( $GLOBALS['holding'][ WPCPM_Students_Bulk::LOCK . 7 ] );
$GLOBALS['umeta'][203]['wpcpm_student_invited'] = time() - 600;
$page = opened( 'resend', array( 'ida', 'cid' ) );
ck( 'one invited ten minutes ago is not promised another yet: the queue would refuse it', array( array_column( rows_in( $page ), 0 ), out_in( $page )[1] ), array( array( 'Example Ida ' . $S ), 'Invited less than 15 minutes ago, so wait a little before another one: Example Cid.' ) );
ck( 'to enroll: that a new mentor gets an email', has( plain( opened( 'enroll', array( 'fay' ) ) ), 'A new mentor is emailed about their students.' ), true );
WPCPM_Settings::$values['mentor_assigned_email'] = false;
$unmailed = plain( opened( 'enroll', array( 'fay' ) ) );
unset( WPCPM_Settings::$values['mentor_assigned_email'] );
ck( 'and with that email switched off in Settings, that they do not', array( has( $unmailed, 'A new mentor is not emailed: that email is switched off in Settings.' ), has( $unmailed, 'A new mentor is emailed' ) ), array( true, false ) );
here();
$GLOBALS['answers'] = array( 'ada' => array( 'info', 'Nothing was sent: the welcome email was sent already.' ) );
bulk_press( 'handle_do', opened( 'welcome', array( 'ada', 'bob' ) ), 'Send 2 welcome emails', array() );
$GLOBALS['answers'] = array();
ck( 'a welcome email that went a moment before is not counted as sent by this press', told_in( page() ), array( 'success: 1 student got the welcome email: Example Bob.', 'warning: Example Ada: Nothing was sent: the welcome email was sent already.' ) );
$page = opened( 'graduate', array( 'ada' ) );
$GLOBALS['frozen'] = true;
$went = bulk_press( 'handle_do', $page, 'Graduate 1 student', array( 'graduates_on' => '2026-12-31', 'note' => 'Typed before' ) );
$GLOBALS['frozen'] = false;
$page = page( way( $went ) );
ck( 'while the record takes no change: nothing is done, and what was typed waits on the page', array( $GLOBALS['performed'], has( $page, ">\nTyped before</textarea>" ), has( $page, '2026-12-31' ) ), array( array_slice( $GLOBALS['performed'], 0, 2 ), true, true ) );

echo "\n=== What is refused ===\n";

here();
ck( 'nobody selected: back at the bar, saying so', array( $none = check( 'graduate', array(), array( 'wpcpm_students_track' => 'track-dev' ) ), told_in( page() ) ), array( 'redirect:' . HERE . '&wpcpm_students_track=track-dev#wpcpm-students-bulk', array( 'error: Select at least one student first.' ) ) );
ck( 'an action the bar does not have', array( check( 'erase', array( 'ada' ) ), told_in( page() ) ), array( 'redirect:' . HERE . '&wpcpm_students_show=all#wpcpm-students-bulk', array( 'error: Press one of the buttons of the bar.' ) ) );
$list = page();
$page = opened( 'pause', array( 'ada' ) );
$bar  = array( Bulk::name( 'do' ) => 'pause', Bulk::name( 'selected' ) => array( 'ada' ) );
ck( 'no nonce; no Administrator; and while the site does not keep the record', array(
	has( bulk_press( 'handle_check', $list, 'several students at once', array( '_wpnonce' => 'bad' ) + $bar ), 'nonce:' ),
	has( bulk_press( 'handle_do', $page, 'Pause 1 enrollment', array( '_wpnonce' => 'bad' ) ), 'nonce:' ),
	has( bulk_press( 'handle_check', $list, 'several students at once', $bar, 40 ), 'permission' ),
	has( bulk_press( 'handle_do', $page, 'Pause 1 enrollment', array(), 40 ), 'permission' ),
	( static function () use ( $list, $page, $bar ) { $GLOBALS['on_site'] = false; $said = array( has( bulk_press( 'handle_check', $list, 'several students at once', $bar ), 'only once the site keeps' ), has( bulk_press( 'handle_do', $page, 'Pause 1 enrollment', array() ), 'only once the site keeps' ) ); $GLOBALS['on_site'] = true; return $said; } )(),
	$GLOBALS['performed'],
), array( true, true, true, true, array( true, true ), array() ) );
ck( 'another Administrator\'s page is not theirs to press', array( has( bulk_press( 'handle_do', $page, 'Pause 1 enrollment', array(), 11 ), 'redirect:' ), $GLOBALS['performed'], told_in( page( array(), 11 ) ) ), array( true, array(), array( 'error: That page is out of date, so nothing was done. Select the students again.' ) ) );

printf( "\n%s (%d checks)\n", $fails ? $fails . ' FAILED' : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
