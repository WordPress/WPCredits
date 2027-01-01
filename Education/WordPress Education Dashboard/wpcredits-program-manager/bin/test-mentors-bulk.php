<?php
/**
 * The Mentors view's invitations, what there is to follow up, and several mentors at once (1.123.141), on the screen: what
 * the wp-admin Mentors screen's Accounts and Engagement tabs held. The one change of state is held, on the real record, by
 * bin/test-mentor-card.php.
 *
 * - **What can be done is in sight before anybody is selected**: every action is a button, whoever is on the page.
 * - **Nothing is done by the bar.** It opens a page that says who it is for, who is left out and why, and what it asks.
 * - **One rule says who is invited**: an active mentor whose account has the Mentor role and is no Administrator's. The
 *   list, the mentor's page, the press for one and the press for several all ask it, and say why another is not.
 * - **An invitation goes where the page to check was drawn for**: a record with another account since, or an account with
 *   another address, is left out and named.
 * - **A figure and its list name the same people**: Follow up asks the engagement figures' own rule.
 * - **Every way back is to the list as it stood**, with the same mentors selected after Go back.
 * - **A page to check is used once**: what is still to do gets a page of its own.
 *
 * Run: php bin/test-mentors-bulk.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/stubs/mentors-world.php';

const ALL = array( 'wpcpm_mentors_show' => 'all' );
/** The names a list draws. */
function names( array $get ) { return names_in( page( $get ) ); }
/** The same of a page drawn: the languages under a name are no part of it. */
function names_in( $html ) { return array_column( rows_in( preg_replace( '#<span class="wpcpm-ui-cell__sub">.*?</span>#s', '', $html ) ), 0 ); }
/** The bar's links as drawn: the words and the address of each. */
function lines_in( $html ) {
	preg_match_all( '#<a class="wpcpm-ui-pick-bar__link" href="([^"]*)"[^>]*>([^<]*)</a>#', $html, $m, PREG_SET_ORDER );
	return array_map( static function ( $one ) { return array( $one[2], html_entity_decode( $one[1] ) ); }, $m );
}
/** The same from the part that every list's bar takes them from. */
function lines_of( $arg, $bar, $html, array $counts ) {
	$here  = (string) strstr( lines_in( $html )[2][1] ?? '', '#', true );
	$links = WPCPM_List_State::pick_links( $here, $arg, $bar, $counts );
	return array( array( $links['all_label'], $links['all'] ), array( $links['every_label'], $links['every'] ), array( 'Clear selection', $links['none'] ) );
}
/** A press of the page to check. */
function carry_out( $html, $words, array $over = array(), $uid = 7 ) { return bulk_press( 'handle_do', $html, $words, $over, $uid ); }

echo "=== The list ===\n";

here();
$list = page( ALL );
$day  = static function ( $ago ) { return WPCPM_Dates::day( time() - $ago * DAY_IN_SECONDS ); };
ck( 'a mentor a row, with their languages under the name, as many as fit one line, the hours a week they said they have, or that none are recorded, when each was last seen, or that there is no record of it, or no account', array( heads_in( $list ), rows_in( $list ) ), array(
	array( 'Mentor', 'Country', 'Hours a week', 'Current students', 'Last seen', 'State' ),
	array(
		array( 'Example Ana Portuguese (Brazil), and 3 more', 'Polska', '5', '2', $day( 2 ), 'Active' ),
		array( 'Example Ben', 'Not recorded', 'Not recorded', '0', 'Not on record', 'Active' ),
		array( 'Example Cora Polish, English', 'Not recorded', 'Not recorded', '1', $day( 40 ), 'Active' ),
		array( 'Example Dag', 'Not recorded', '12', '0', 'Not on record', 'Active' ),
		array( 'Example Eli', 'Not recorded', 'Not recorded', '0', 'Not on record', 'Active' ),
		array( 'Example Fen', 'Not recorded', 'Not recorded', '0', 'No account', 'Inactive' ),
		array( 'Example Gil', 'Not recorded', '2.5', '1', $day( 1 ), 'Active' ),
		array( 'Example Hana', 'Not recorded', 'Not recorded', '0', $day( 50 ), 'Inactive' ),
		array( 'Example Ivo', 'Not recorded', 'Not recorded', '0', 'Not on record', 'Inactive' ),
	),
) );
ck( 'the languages and the hours are read once for the list, not once a row', array_count_values( $GLOBALS['wpdb']->asked ), array( WPCPM_Mentor_Records::META_LANGUAGES => 1, WPCPM_Mentor_Records::META_HOURS => 1 ) );
ck( 'by hours a week, as numbers, and whoever gave none, a 0 among them, last both ways', array( array_slice( names( ALL + array( 'wpcpm_mentors_sort' => 'hours' ) ), 0, 4 ), array_slice( names( ALL + array( 'wpcpm_mentors_sort' => 'hours', 'wpcpm_mentors_dir' => 'desc' ) ), 0, 4 ) ), array(
	array( 'Example Gil', 'Example Ana', 'Example Dag', 'Example Ben' ),
	array( 'Example Dag', 'Example Ana', 'Example Gil', 'Example Ben' ),
) );
ck( 'every heading sorts but State', sorts_in( $list ), array( 'Mentor', 'Country', 'Hours a week', 'Current students', 'Last seen' ) );
ck( 'by Last seen, the longest ago first, and whoever was never seen last both ways', array( names( ALL + array( 'wpcpm_mentors_sort' => 'seen' ) ), array_slice( names( ALL + array( 'wpcpm_mentors_sort' => 'seen', 'wpcpm_mentors_dir' => 'desc' ) ), 0, 5 ) ), array(
	array( 'Example Hana', 'Example Cora', 'Example Ana', 'Example Gil', 'Example Ben', 'Example Dag', 'Example Eli', 'Example Fen', 'Example Ivo' ),
	array( 'Example Gil', 'Example Ana', 'Example Cora', 'Example Hana', 'Example Ben' ),
) );
ck( 'what pressing a name does is said over the list', has( plain( $list ), 'Press a name to open one mentor and change their details, or to write a note.' ), true );
ck( 'the fields, side by side and always in view', preg_match_all( '#<label[^>]*for="wpcpm-mentors-([a-z]+)"#', $list, $m ) ? array_values( array_diff( $m[1], array( 'sort' ) ) ) : array(), array( 'find', 'country', 'language', 'students', 'invite', 'follow' ) );

echo "\n=== The invitation ===\n";

here();
$never = page( ALL + array( 'wpcpm_mentors_invite' => 'never' ) );
ck( 'Never invited: every account with the Mentor role that was not, the one waiting and the one on hold among them; no Administrator, no other role, nobody without an account', array( heads_in( $never ), array_map( static function ( $r ) { return array_slice( $r, 0, 5 ); }, rows_in( $never ) ) ), array(
	array( 'Mentor', 'Current students', 'Last seen', 'Invitation sent', 'State', 'Action' ),
	array(
		array( 'Example Ana Portuguese (Brazil), and 3 more', '2', $day( 2 ), 'Never', 'Active' ),
		array( 'Example Ben', '0', 'Not on record', 'Never', 'Active' ),
		array( 'Example Dag', '0', 'Not on record', 'Waiting to be sent', 'Active' ),
		array( 'Example Eli', '0', 'Not on record', 'On hold Check that the account is this person\'s, then press Send invite.', 'Active' ),
	),
) );
ck( 'each has its button, but the one whose invitation is on its way', array_map( static function ( $r ) { return has( $r[5], 'Send invite' ); }, rows_in( $never ) ), array( true, true, false, true ) );
$sent = page( ALL + array( 'wpcpm_mentors_invite' => 'sent' ) );
ck( 'Invited: the day each was, and a button for another; an inactive mentor has the reason and no button', array_map( static function ( $r ) { return array( $r[0], $r[3], has( $r[5], 'Resend invite' ) ); }, rows_in( $sent ) ), array( array( 'Example Cora Polish, English', WPCPM_Dates::day( strtotime( '2026-09-03 10:00 UTC' ) ), true ), array( 'Example Hana', WPCPM_Dates::day( strtotime( '2026-09-10 10:00 UTC' ) ) . ' Inactive, so press Make active before you invite them', false ) ) );
ck( 'the one an invitation went to last first', names( way( 'redirect:' . View::invited_last() ) ), array( 'Example Hana', 'Example Cora' ) );
ck( 'an unknown choice narrows nothing', count( names( ALL + array( 'wpcpm_mentors_invite' => 'sometimes' ) ) ), 9 );
preg_match( '#<form (?:(?!</form>).)*name="wpcpm_invite_mentor" value="301".*?</form>#s', $never, $m );
$fields = as_drawn( $m[0] ?? '' );
ck( 'one press sends one mentor an invitation, and comes back to the list as it stood', array( posted( array( 'Invites', 'handle' ), (array) $fields ), $GLOBALS['mentors_invited'], told_in( page( ALL ) ) ), array( 'redirect:' . HERE . '&wpcpm_mentors_show=all&wpcpm_mentors_invite=never', array( 301 ), array( 'success: Invitation email sent to Example Ana.' ) ) );
ck( 'a mentor\'s own page: the invitation\'s words, or why they are not invited', array( plain( Invites::told( 303, 'active' ) ), Invites::told( 307, 'active' ), Invites::told( 309, 'active' ), Invites::told( 0, 'active' ), Invites::told( 304, 'inactive' ) ), array( WPCPM_Dates::day( strtotime( '2026-09-03 10:00 UTC' ) ), 'An Administrator, who needs no invitation', 'The account does not have the Mentor role, so it is not invited', 'No account, so there is nobody to invite', 'Waiting to be sent' ) );
$own = HERE . '&wpcpm_mentor=ben';
ob_start();
( Invites::decision( 302, $own, 'active' )['hidden'] )();
$fields_own = as_drawn( '<form method="post">' . ob_get_clean() . '</form>' );
ck( 'its press sends the one invitation and comes back to that page', array( Invites::decision( 302, $own, 'active' )['label'], Invites::decision( 303, $own, 'active' )['label'], Invites::decision( 304, $own, 'active' ), Invites::decision( 307, $own, 'active' ), posted( array( 'Invites', 'handle' ), (array) $fields_own ), end( $GLOBALS['mentors_invited'] ) ), array( 'Send invite', 'Resend invite', array(), array(), 'redirect:' . $own, 302 ) );
$refused            = array(
	posted( array( 'Invites', 'handle' ), array( '_wpnonce' => 'x' ) + (array) $fields ),
	posted( array( 'Invites', 'handle' ), (array) $fields, 301 ),
);
$GLOBALS['on_site'] = false;
$refused[]          = posted( array( 'Invites', 'handle' ), (array) $fields );
ck( 'without the nonce, to a member, and while the site does not keep the record: refused', $refused, array( 'nonce:wpcpm_mentor_invites', 'wp_die:You do not have permission to manage the program.', 'wp_die:Mentors are invited here only once the site keeps the record of mentors.' ) );
$off = page( ALL + array( 'wpcpm_mentors_invite' => 'never' ) );
ck( 'and then the list has no such field, no box, no bar and no form that posts', array( has( $off, 'wpcpm-mentors-invite' ), cans_in( $off ), has( $off, 'wpcpm-ui-pick-bar' ), has( $off, 'method="post"' ), count( rows_in( $off ) ) ), array( false, array(), false, false, 9 ) );

echo "\n=== Follow up ===\n";

here();
$summary = WPCPM_Mentor_Engagement::report()['summary'];
$found   = array();
foreach ( array( 'no-hours', 'quiet', 'never', 'idle' ) as $view ) { $found[ $view ] = names( array( 'wpcpm_mentors_follow' => $view ) ); }
ck( 'each choice finds whom the figure of the same name counts: active mentors, no Administrator', $found, array(
	'no-hours' => array( 'Example Cora' ),
	'quiet'    => array( 'Example Cora' ),
	'never'    => array( 'Example Ben', 'Example Dag', 'Example Eli' ),
	'idle'     => array( 'Example Ben', 'Example Cora', 'Example Eli' ),
) );
ck( 'and as many as the figure says', count( $found['never'] ), (int) $summary['never'] );
ck( 'the choices are named as the figures are', preg_match( '#<select[^>]*name="wpcpm_mentors_follow"[^>]*>(.*?)</select>#s', page(), $m ) ? plain( $m[1] ) : '', 'All Students, no hours open for calls Not seen in 30 days No sign-in on record No program action' );
ck( 'an address the other places link to', array( View::list_url( array( 'follow' => 'quiet' ) ), View::list_url( array( 'show' => 'all', 'invite' => 'never' ) ), View::list_url() ), array( HERE . '&wpcpm_mentors_follow=quiet', HERE . '&wpcpm_mentors_show=all&wpcpm_mentors_invite=never', HERE ) );

echo "\n=== The bar and the boxes ===\n";

here();
$list = page( ALL );
ck( 'before anybody is selected, every action is a button, in two groups; the one that ends something is red', acts_in( $list ), array(
	'Email' => array( 'Send invites', 'Resend invites' ),
	'State' => array( 'Make active', 'Make inactive (red)' ),
) );
ck( 'the bar says what it is for, what to do first and what happens then', has( plain( $list ), 'What you can do with several mentors at once Select them in the list below, then press a button. You check everything on the next page before it is done. Select all 9 on this page' ), true );
ck( 'every row has a box that knows what its mentor can take', cans_in( $list ), array(
	'ana'  => 'inactive invite',
	'ben'  => 'inactive invite',
	'cora' => 'inactive resend',
	'dag'  => 'inactive',
	'eli'  => 'inactive',
	'fen'  => 'active',
	'gil'  => 'inactive',
	'hana' => 'active',
	'ivo'  => 'active',
) );
ck( 'an action nobody of the page can take is a button too, gray until it fits somebody selected', array( acts_in( $never = page( array( 'wpcpm_mentors_invite' => 'never' ) ) ), has( $never, 'A gray button fits none of the mentors you selected.' ) ), array( array( 'Email' => array( 'Send invites', 'Resend invites' ), 'State' => array( 'Make active', 'Make inactive (red)' ) ), true ) );
ck( 'on a page of inactive mentors as well', acts_in( page( array( 'wpcpm_mentors_show' => 'inactive' ) ) ), acts_in( $never ) );
$every = page( ALL + array( Bulk::name( 'select' ) => '1' ) );
ck( 'Select all, with no script: the page drawn with every mentor selected, and the bar counts them', array( count( selected_in( $every ) ), has( plain( $every ), '9 selected Press a button.' ) ), array( 9, true ) );
ck( 'nobody in the list: no bar', has( page( array( 'wpcpm_mentors_find' => 'nobody' ) ), 'wpcpm-ui-pick-bar' ), false );

echo "\n=== The page to check first ===\n";

here();
$at   = ALL + array( 'wpcpm_mentors_students' => 'without', 'wpcpm_mentors_sort' => 'seen' );
$went = check( 'invite', array( 'ben', 'dag', 'eli', 'fen', 'hana', 'ivo' ), $at );
$way  = way( $went );
ck( 'a press of the bar does nothing but open the page, whose address holds the list as it stood', array( $GLOBALS['queued'], array_diff_key( $way, array( Bulk::name( 'check' ) => 1 ) ), strlen( $way[ Bulk::name( 'check' ) ] ?? '' ) ), array( array(), $at, 20 ) );
$page = page( $way );
ck( 'its title says the act and for how many, then what happens and that nothing has yet', array( title_in( $page ), ledes_in( $page ) ), array( 'Send 1 invitation', array( 'Each mentor gets an email with a link to set a password. An email cannot be recalled.', 'Nothing is done until you press Send 1 invitation.' ) ) );
ck( 'who is left out, and why, by name', out_in( $page ), array(
	'5 of the 6 you selected are left out',
	'Their invitation is waiting to be sent already: Example Dag.',
	'On hold. Press the name in the list, check that the account is this person\'s, and invite them there: Example Eli.',
	'They have no account, so there is nobody to invite: Example Fen.',
	'Inactive, so they are not invited. Make them active first: Example Hana, Example Ivo.',
) );
account( 310, 'Example Jan', '', 0, array( 'subscriber' ) );
mentor( 'jan', 310, 'Example Jan' );
ck( 'one invited before, and one whose account has another role', array_slice( out_in( opened( 'invite', array( 'ana', 'cora', 'jan' ) ) ), 1 ), array( 'Invited before. On the list, press Resend invites for them: Example Cora.', 'Their account does not have the Mentor role, so it is not invited: Example Jan.' ) );
ck( 'an Administrator who mentors is not invited either, and the page says so', out_in( opened( 'invite', array( 'ana', 'gil' ) ) ), array( '1 of the 2 you selected is left out', 'Administrators, who need no invitation: Example Gil.' ) );
ck( 'whom it is for, with their students and when they were invited', array( heads_in( $page ), rows_in( $page ) ), array( array( 'Mentor', 'Current students', 'Invitation sent' ), array( array( 'Example Ben', '0', 'Never' ) ) ) );
$page = opened( 'inactive', array( 'ana', 'cora', 'hana' ) );
ck( 'Make inactive: the languages, the hours a week, how many students each keeps, the state now and after, and the note it may hold', array( title_in( $page ), ledes_in( $page )[0], heads_in( $page ), rows_in( $page ), has( $page, 'name="note"' ), out_in( $page ) ), array(
	'Make 2 mentors inactive',
	'Their current students keep them as their mentor until you change it on each enrollment. The mentors keep their accounts. Nobody is emailed.',
	array( 'Mentor', 'Hours a week', 'Current students', 'Now', 'After' ),
	array( array( 'Example Ana Portuguese (Brazil), and 3 more', '5', '2', 'Active', 'Inactive' ), array( 'Example Cora Polish, English', 'Not recorded', '1', 'Active', 'Inactive' ) ),
	true,
	array( '1 of the 3 you selected is left out', 'Inactive already: Example Hana.' ),
) );
ck( 'it stands in the list\'s place: no bar, no box; its button is red, and Go back is beside it', array( cans_in( $page ), has( $page, 'wpcpm-ui-pick-bar' ), 1 === preg_match( '#<button type="submit" class="[^"]*danger[^"]*">Make 2 mentors inactive</button>#', $page ), 1 === preg_match( '#<a class="[^"]*btn--secondary[^"]*" href="([^"]*)">Go back</a>#', $page, $m ) ), array( array(), false, true, true ) );
ck( 'Go back: the list as it stood, with the same mentors selected', selected_in( page( way( 'redirect:' . html_entity_decode( $m[1] ?? '' ) ) ) ), array( 'ana', 'cora', 'hana' ) );
ck( 'Make active asks nothing', array( title_in( $page = opened( 'active', array( 'fen', 'hana' ) ) ), has( $page, 'name="note"' ), ledes_in( $page )[0] ), array( 'Make 2 mentors active', false, 'They can be chosen as a student\'s mentor again. Nobody is emailed.' ) );
ck( 'an action that fits nobody selected: the page says why, and has no button but Go back', array( title_in( $page = opened( 'active', array( 'ana' ) ) ), out_in( $page ), has( $page, 'method="post"' ), has( $page, 'Go back' ) ), array( 'Nothing to do for the mentors you selected', array( 'Why', 'Active already: Example Ana.' ), false, true ) );
ck( 'nobody selected: back at the bar, saying so', array( check( 'inactive', array() ), told_in( page( ALL ) ) ), array( 'redirect:' . HERE . '&wpcpm_mentors_show=all#wpcpm-mentors-bulk', array( 'error: Select at least one mentor first.' ) ) );
ck( 'an action the bar does not have', array( check( 'erase', array( 'ana' ) ), told_in( page( ALL ) ) ), array( 'redirect:' . HERE . '&wpcpm_mentors_show=all#wpcpm-mentors-bulk', array( 'error: Press one of the buttons of the bar.' ) ) );

echo "\n=== The act ===\n";

here();
$page = opened( 'inactive', array( 'ana', 'cora', 'hana' ) );
$went = carry_out( $page, 'Make 2 mentors inactive', array( 'note' => 'Example note' ) );
ck( 'each is done by the code of the mentor\'s own page, with the note, as one rebuild of the shared views', array( $went, $GLOBALS['changed'], $GLOBALS['batches'] ), array( 'redirect:' . HERE . '&wpcpm_mentors_show=all', array( array( 'ana', 'inactive', 'Example note', 7 ), array( 'cora', 'inactive', 'Example note', 7 ) ), 1 ) );
ck( 'the list says what was done, for whom, that nobody was emailed, and who was left out', told_in( $done = page( ALL ) ), array( 'success: 2 mentors are now inactive: Example Ana, Example Cora. Nobody was emailed.', 'info: Left out: 1. Inactive already: Example Hana.' ) );
ck( 'and holds their new state', array_column( rows_in( $done ), 5 )[0], 'Inactive' );
ck( 'the page is used up: a second press does nothing', array( carry_out( $page, 'Make 2 mentors inactive' ), told_in( page( ALL ) ), count( $GLOBALS['changed'] ) ), array( 'redirect:' . HERE . '&wpcpm_mentors_show=all', array( 'error: That page is out of date, so nothing was done. Select the mentors again.' ), 2 ) );
$page = opened( 'inactive', array( 'ben', 'dag' ) );
$went = carry_out( $page, 'Make 2 mentors inactive', array( 'note' => str_repeat( 'a', 41 ) ) );
$page = page( way( $went ) );
ck( 'a note that is too long: nothing is done, and the page is there again with what was typed', array( count( $GLOBALS['changed'] ), told_in( $page ), has( $page, str_repeat( 'a', 41 ) ), title_in( $page ) ), array( 2, array( 'error: The note is too long.' ), true, 'Make 2 mentors inactive' ) );
$GLOBALS['refuse']['ben'] = 'Nothing was changed: somebody else was changing this mentor\'s record at that moment. Try again in a minute.';
carry_out( $page, 'Make 2 mentors inactive', array( 'note' => '' ) );
ck( 'one the record refuses is named with why, and the others are done', told_in( page( ALL ) ), array( 'success: 1 mentor is now inactive: Example Dag. Nobody was emailed.', 'warning: Example Ben: Nothing was changed: somebody else was changing this mentor\'s record at that moment. Try again in a minute.' ) );
here();
$page                           = opened( 'inactive', array( 'ana', 'ben' ) );
$GLOBALS['mentors'][0]['state'] = 'inactive';
carry_out( $page, 'Make 2 mentors inactive' );
ck( 'one whom somebody else changed meanwhile is left alone, and named', array( array_column( $GLOBALS['changed'], 0 ), told_in( page( ALL ) )[1] ?? '' ), array( array( 'ben' ), 'warning: Changed by somebody else in the meantime, so nothing was done for them: Example Ana.' ) );
here();
$page              = opened( 'inactive', array( 'ana' ) );
$GLOBALS['frozen'] = true;
$went              = carry_out( $page, 'Make 1 mentor inactive', array( 'note' => 'Example note' ) );
$again             = page( way( $went ) );
$GLOBALS['frozen'] = false;
ck( 'while the record is frozen: nothing is done, the page says so and keeps what was typed', array( $GLOBALS['changed'], told_in( $again ), has( $again, 'Example note' ) ), array( array(), array( 'warning: The record is frozen.' ), true ) );
ck( 'another Administrator\'s page is not theirs to press', array( carry_out( $page, 'Make 1 mentor inactive', array(), 11 ), $GLOBALS['changed'] ), array( 'redirect:' . HERE . '&wpcpm_mentors_show=all', array() ) );
$nonce              = array( '_wpnonce' => 'nonce-wpcpm_mentors_bulk_check' );
$refused            = array( posted( array( 'Bulk', 'handle_check' ), array() ), posted( array( 'Bulk', 'handle_check' ), $nonce, 301 ) );
$GLOBALS['on_site'] = false;
$refused[]          = posted( array( 'Bulk', 'handle_check' ), $nonce );
ck( 'no nonce; no Administrator; and while the site does not keep the record', $refused, array( 'nonce:wpcpm_mentors_bulk_check', 'wp_die:You do not have permission to manage the program.', 'wp_die:Mentors are changed here only once the site keeps the record of mentors.' ) );
here();
$page = opened( 'inactive', array( 'ana', 'ben', 'cora' ) );
preg_match( '#name="draft" value="([^"]*)"#', $page, $m );
$short = WPCPM_Mentors_Bulk::press( $m[1], array( 'ana', 'ben', 'cora' ), array( 'note' => 'Example note' ), 7, 0.0 );
ck( 'the time ran out: one is done, and the others wait on a page of their own with what was typed; the first page is used up', array( count( $short['done'] ), $short['left'], $short['id'] !== $m[1], WPCPM_Mentors_Bulk::drafted( $m[1] ), WPCPM_Mentors_Bulk::drafted( $short['id'] )['typed'] ), array( 1, 2, true, null, array( 'note' => 'Example note' ) ) );

echo "\n=== Invitations for several ===\n";

here();
carry_out( opened( 'invite', array( 'ana', 'ben' ) ), 'Send 2 invitations' );
ck( 'they go to the mail\'s queue, and the list says to whom', array( $GLOBALS['queued'], told_in( page( ALL ) ) ), array( array( array( array( 301, 302 ), false ) ), array( 'success: Queued 2, resend 0. They go to: Example Ana, Example Ben.' ) ) );
here();
$GLOBALS['queue_refuses'] = array( 302 );
$page                     = page( way( carry_out( opened( 'invite', array( 'ana', 'ben' ) ), 'Send 2 invitations' ) ) );
ck( 'whom the queue did not take is still to do, on a page of its own', array( title_in( $page ), array_column( rows_in( $page ), 0 ), told_in( $page ) ), array( 'Send 1 invitation', array( 'Example Ben' ), array( 'success: Queued 1, resend 0. They go to: Example Ana.', 'info: 1 mentor is still to do. Press Send 1 invitation to go on.' ) ) );
here();
$GLOBALS['umeta'][301]['wpcpm_mentor_invited'] = strtotime( '2026-09-10 10:00 UTC' );
$GLOBALS['umeta'][303]['wpcpm_mentor_invited'] = time() - 60;
ck( 'one invited a moment ago waits a little, and Send invites does not point to the button that would refuse them too', array_map( static function ( $press ) { return out_in( opened( $press, array( 'ben', 'ana', 'cora' ) ) ); }, array( 'invite' => 'invite', 'resend' => 'resend' ) )['invite'], array( '2 of the 3 you selected are left out', 'Invited before. On the list, press Resend invites for them: Example Ana.', 'Invited less than 15 minutes ago, so wait a little before another one: Example Cora.' ) );
ck( 'and Resend invites says the same of them', out_in( opened( 'resend', array( 'ana', 'cora' ) ) ), array( '1 of the 2 you selected is left out', 'Invited less than 15 minutes ago, so wait a little before another one: Example Cora.' ) );

here();
account( 320, 'Example Zoe' );
$page                             = opened( 'invite', array( 'ana', 'ben' ) );
$GLOBALS['mentors'][0]['user_id'] = 320;
carry_out( $page, 'Send 2 invitations' );
ck( 'a mentor whose record got another account since the page was drawn: no invitation to either account, and they are named', array( $GLOBALS['queued'], told_in( page( ALL ) ) ), array( array( array( array( 302 ), false ) ), array( 'success: Queued 1, resend 0. They go to: Example Ben.', 'warning: Changed by somebody else in the meantime, so nothing was done for them: Example Ana.' ) ) );
here();
$page                                = opened( 'invite', array( 'ana', 'ben' ) );
$GLOBALS['users'][302]->user_email = 'other@example.test';
carry_out( $page, 'Send 2 invitations' );
ck( 'nor to one whose account got another address', array( $GLOBALS['queued'], told_in( page( ALL ) ) ), array( array( array( array( 301 ), false ) ), array( 'success: Queued 1, resend 0. They go to: Example Ana.', 'warning: Changed by somebody else in the meantime, so nothing was done for them: Example Ben.' ) ) );
here();
$page                                = opened( 'invite', array( 'ana' ) );
$GLOBALS['users'][301]->user_email = 'other@example.test';
$went                                = carry_out( $page, 'Send 1 invitation' );
ck( 'nobody else on the page: nothing is sent, and the list says why', array( $GLOBALS['queued'], told_in( page( ALL ) ) ), array( array(), array( 'warning: Changed by somebody else in the meantime, so nothing was done for them: Example Ana.' ) ) );
here();
$GLOBALS['queue_refuses'] = array( 302 );
$rest                     = page( way( carry_out( opened( 'invite', array( 'ana', 'ben' ) ), 'Send 2 invitations' ) ) );
$GLOBALS['queue_refuses']            = array();
$GLOBALS['queued']                   = array();
$GLOBALS['users'][302]->user_email = 'other@example.test';
carry_out( $rest, 'Send 1 invitation' );
ck( 'the page of what was still to do holds the account and the address of the first page', array( $GLOBALS['queued'], has( told_in( page( ALL ) )[0] ?? '', 'Changed by somebody else in the meantime, so nothing was done for them: Example Ben.' ) ), array( array(), true ) );
here();
opened( 'invite', array( 'ana' ) );
ck( 'the draft holds no address', has( serialize( $GLOBALS['umeta'][7] ), 'user301@example.test' ), false );

echo "\n=== Who is not invited ===\n";

/** The words of a mentor's own page, the button of theirs, and what a press of it answers. */
function single( $id, $state ) {
	$GLOBALS['mentors_invited'] = array();
	posted( array( 'Invites', 'handle' ), array( '_wpnonce' => 'nonce-wpcpm_mentor_invites', 'wpcpm_invite_mentor' => (string) $id ) );
	return array( plain( Invites::told( $id, $state ) ), Invites::decision( $id, HERE, $state )['label'] ?? '', $GLOBALS['mentors_invited'], told_in( page( ALL ) ) );
}
here();
$day = WPCPM_Dates::day( strtotime( '2026-09-10 10:00 UTC' ) );
$why = 'Inactive, so press Make active before you invite them';
ck( 'an inactive mentor whose account kept the Mentor role: the day and why not on their page, no button, and the press for one refuses', single( 308, 'inactive' ), array( $day . ' ' . $why, '', array(), array( 'error: Nothing was sent. ' . $why . '.' ) ) );
ck( 'the press for several leaves them out for the same reason', array( title_in( $page = opened( 'resend', array( 'cora', 'hana' ) ) ), out_in( $page ) ), array( 'Resend 1 invitation', array( '1 of the 2 you selected is left out', 'Inactive, so they are not invited. Make them active first: Example Hana.' ) ) );
ck( 'and the list draws the day, why not, and no button', array_map( static function ( $r ) { return array( $r[0], $r[3], $r[5] ); }, array_values( array_filter( rows_in( page( ALL + array( 'wpcpm_mentors_invite' => 'sent' ) ) ), static function ( $r ) { return 'Example Hana' === $r[0]; } ) ) ), array( array( 'Example Hana', $day . ' ' . $why, '' ) ) );
$GLOBALS['users'][302]->roles = array( 'administrator', 'wpcpm_mentor' );
$why                          = 'An Administrator, who needs no invitation';
ck( 'an Administrator who has the Mentor role too: the same on their page and for the press for one', single( 302, 'active' ), array( $why, '', array(), array( 'error: Nothing was sent. ' . $why . '.' ) ) );
ck( 'and for the press for several, whose box offers no invitation', array( out_in( opened( 'invite', array( 'ana', 'ben' ) ) ), cans_in( page( ALL ) )['ben'] ), array( array( '1 of the 2 you selected is left out', 'Administrators, who need no invitation: Example Ben.' ), 'inactive' ) );
ck( 'an account that no active mentor has is not invited by the press for one', array( single( 309, 'inactive' )[2], single( 7, 'active' )[2], single( 999, 'active' )[2] ), array( array(), array(), array() ) );
ck( 'the others are, as before', single( 301, 'active' ), array( 'Never', 'Send invite', array( 301 ), array( 'success: Invitation email sent to Example Ana.' ) ) );

echo "\n=== More than one page ===\n";

here();
for ( $i = 10; $i < 40; $i++ ) { account( 400 + $i, 'Example M' . $i ); mentor( 'more-' . $i, 400 + $i, 'Example M' . $i ); }
$small = ALL + array( 'wpcpm_mentors_rows' => (string) WPCPM_List_State::SIZES[0] );
$size  = WPCPM_List_State::SIZES[0];
$pages = (int) ceil( 39 / $size );
$first = page( $small );
ck( 'the bar offers this page, and everybody on every page', array( preg_match( '#href="([^"]*)"[^>]*>Select all 39 on all ' . $pages . ' pages</a>#', $first, $m ), has( plain( $first ), 'Select all ' . $size . ' on this page' ) ), array( 1, true ) );
$whole = page( way( 'redirect:' . html_entity_decode( $m[1] ?? '' ) ) );
ck( 'everybody selected: the page\'s boxes, the count of all, once how to leave one out, and what the first link does now', array( count( selected_in( $whole ) ), has( plain( $whole ), '39 selected, 19 of them on other pages To leave one out, clear the box; the others stay selected. Press a button.' ), substr_count( plain( $whole ), 'the others stay selected' ), has( plain( $whole ), 'Select only the ' . $size . ' on this page' ), has( plain( $whole ), 'on all ' . $pages . ' pages' ) ), array( $size, true, 1, true, false ) );
ck( 'and the lines of the bar are the ones every list has', lines_in( $first ), lines_of( 'wpcpm_mentors_select', 'wpcpm-mentors-bulk', $first, array( 'page' => $size, 'on' => 0, 'rest' => 0, 'whole' => 39, 'pages' => $pages ) ) );
$went = bulk_press( 'handle_check', $whole, 'You check everything on the next page', array( Bulk::name( 'do' ) => 'invite', Bulk::name( 'selected' ) => array_values( array_diff( selected_in( $whole ), array( 'ben' ) ) ) ) );
$page = page( way( $went ) );
$who  = array_column( rows_in( $page ), 0 );
ck( 'a box cleared on the page takes that mentor out and no other, and the page to check names them', array( title_in( $page ), in_array( 'Example Ben', $who, true ), has( implode( ' ', out_in( $page ) ), 'Not selected, because you cleared their box: Example Ben.' ) ), array( 'Send 31 invitations', false, true ) );
ck( 'a long page has its two buttons over the table as well', substr_count( $page, '>Send 31 invitations</button>' ), 2 );
$page = page( way( bulk_press( 'handle_check', $whole, 'You check everything on the next page', array( Bulk::name( 'do' ) => 'resend', Bulk::name( 'selected' ) => selected_in( $whole ) ) ) ) );
ck( 'more than twenty left out for one reason: five names, how many more, and a fold with them all', array( has( plain( $page ), 'Example M10, Example M11, Example M12' ), 1 === preg_match( '#<summary>Show all 32 names</summary>#', $page ), has( plain( $page ), 'and 27 more' ) ), array( true, true, true ) );

printf( "\n%s (%d checks)\n", $fails ? $fails . ' FAILED' : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
