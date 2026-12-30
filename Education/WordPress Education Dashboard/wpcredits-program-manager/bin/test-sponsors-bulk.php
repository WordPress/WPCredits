<?php
/**
 * One action for several companies of the Administrator Dashboard's list All sponsors (1.123.143): Create account, Send
 * invites and Resend invites (`WPCPM_Sponsors_Bulk`, `WPCPM_Sponsors_Bulk_View`).
 *
 * - **The page to check names everybody it leaves out, and why**, each reason with what to do about it. The reasons about
 *   the account at a company's contact email are those `WPCPM_Sponsor_Members::attach()` refuses for.
 * - **One contact email makes one account, and one account acts for one company.** Of two companies that share one, the
 *   first gets it, and the second is named with what to do. So it is when the account came about after the page was drawn.
 * - **An invitation is for an account.** A company with two accounts has two on the page, and each gets its own email.
 * - **Nothing is done for a company that somebody else changed** between the check and the press.
 * - **Every email goes through the mail's queue**, and nothing is sent by the press itself.
 *
 * The list itself is held by bin/test-sponsors-view.php.
 *
 * Run: php bin/test-sponsors-bulk.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/stubs/sponsors-world.php';

/** What each reason says, for the companies named. */
function why( $code, $names, $other = '' ) {
	$words = array(
		'status'      => 'Only an Approved company gets an account. Change the status on the company\'s page first: %s.',
		'account'     => 'There is an account already. To add another person, open the company: %s.',
		'address'     => 'There is no contact email that can be used. Add one on the company\'s page: %s.',
		'admin'       => 'The contact email belongs to an Administrator, who already reaches every company. Give the company another contact email: %s.',
		'student'     => 'The contact email belongs to a student, who cannot act for a company while in the program. Give the company another contact email: %s.',
		'institution' => 'The contact email belongs to an account that acts for an institution, and one person cannot act for both. Give the company another contact email: %s.',
		'elsewhere'   => 'The contact email belongs to an account that acts for another company (' . $other . '), and an account acts for one company only. Give the company another contact email, or attach another account on its page: %s.',
		'shared'      => 'The contact email is also that of ' . $other . ', which gets the account, and an account acts for one company only. Give the company another contact email, or attach another account on its page: %s.',
		'nobody'      => 'There is no account, so there is nobody to invite. Create the account first: %s.',
	);
	return str_replace( '%s', $names, $words[ $code ] );
}
function queue_now() { return array_map( 'intval', WPCPM_Mail::queue() ); }
function made() { return $GLOBALS['inserted']; }

echo "=== The bar and the boxes ===\n";

here();
$list = page( ALL );
ck( 'before anything is selected, every action is a button, in two groups', acts_in( $list ), array( 'Account' => array( 'Create account' ), 'Email' => array( 'Send invites', 'Resend invites' ) ) );
ck( 'the bar says what it is for, what to do first and what happens then', has( plain( $list ), 'What you can do with several companies at once Select them in the list below, then press a button. You check everything on the next page before it is done. Select all 15 on this page' ), true );
$cans = array();
foreach ( cans_in( $list ) as $key => $can ) { $cans[ short( $key ) ] = $can; }
ck( 'every row has a box that knows which buttons fit it; one that none fits can be selected all the same, so that the page to check says why', $cans, array(
	'alder'   => 'create',
	'birch'   => 'resend',
	'cedar'   => 'create',
	'dogwood' => 'nothing',
	'elm'     => 'nothing',
	'fir'     => 'nothing',
	'gorse'   => 'nothing',
	'hazel'   => 'nothing',
	'iris'    => 'create',
	'juniper' => 'nothing',
	'kelp'    => 'nothing',
	'larch'   => 'nothing',
	'maple'   => 'nothing',
	'olive'   => 'invite resend',
	'nettle'  => 'invite',
) );
$every = page( ALL + array( Bulk::name( 'select' ) => '1' ) );
ck( 'Select all, with no script: the page drawn with every company selected, and what a gray button is', array( count( selected_in( $every ) ), has( plain( $every ), '15 selected Press a button. You check everything on the next page before it is done. A gray button fits none of the companies you selected.' ) ), array( 15, true ) );
ck( 'nothing in the list: no bar', has( page( array( 'wpcpm_sponsors_find' => 'nobody' ) ), 'wpcpm-ui-pick-bar' ), false );

echo "\n=== Create account: the page to check first ===\n";

here();
$at   = ALL + array( 'wpcpm_sponsors_account' => 'none', 'wpcpm_sponsors_sort' => 'status' );
$went = check( 'create', array( 'alder', 'iris' ), $at );
$way  = way( $went );
ck( 'a press of the bar does nothing but open the page, whose address holds the list as it stood', array( made(), queue_now(), array_diff_key( $way, array( Bulk::name( 'check' ) => 1 ) ), strlen( $way[ Bulk::name( 'check' ) ] ?? '' ) ), array( array(), array(), $at, 20 ) );
$page = page( $way );
ck( 'its title says the act and for how many, then what happens, who gets an email, and that nothing has happened yet', array( title_in( $page ), ledes_in( $page ) ), array( 'Create 2 accounts', array( 'Each company gets one account, for its contact person. 1 of the 2 people gets an email with a link to set a password; the table says who. An email cannot be recalled.', 'Nothing is done until you press Create 2 accounts.' ) ) );
ck( 'who gets one: a new account, or the one that uses the address already, and whether an email goes', array( heads_in( $page ), rows_in( $page ) ), array(
	array( 'Company', 'Account for', 'What happens', 'Email' ),
	array(
		array( 'Alder Example Hosting', 'Example Ada a***@example.org', 'A new account', 'An invitation' ),
		array( 'Iris Example', 'Example Ida i***@example.org', 'The account with this address acts for the company', 'None Invited before, on ' . WPCPM_Dates::day( strtotime( '2026-08-20 10:00:00 UTC' ) ) ),
	),
) );
ck( 'all of them new: everybody gets an email', ledes_in( opened( 'create', array( 'alder' ) ) )[0], 'The company gets one account, for its contact person, who gets an email with a link to set a password. An email cannot be recalled.' );
ck( 'none of them: nobody does', ledes_in( opened( 'create', array( 'iris' ) ) )[0], 'The company gets one account, for its contact person. Nobody is emailed.' );
$page = opened( 'create', array( 'alder', 'birch', 'dogwood', 'elm', 'fir', 'gorse', 'hazel', 'juniper', 'kelp', 'maple' ) );
ck( 'who is left out, each reason once, with what to do', array( title_in( $page ), out_in( $page ) ), array( 'Create 1 account', array(
	'9 of the 10 you selected are left out',
	why( 'account', 'Birch Example Plugins' ),
	why( 'address', 'Dogwood Example' ),
	why( 'admin', 'Elm Example' ),
	why( 'student', 'Fir Example' ),
	why( 'institution', 'Gorse Example' ),
	why( 'elsewhere', 'Hazel Example', 'Birch Example Plugins' ),
	why( 'status', 'Juniper Example, Kelp Example, Maple Example' ),
) ) );
$page = opened( 'create', array( 'larch' ) );
ck( 'nobody it fits: the page says why, and has no button but Go back', array( title_in( $page ), out_in( $page ), has( $page, 'method="post"' ), has( $page, 'Go back' ) ), array( 'Nothing to do for the companies you selected', array( 'Why', why( 'status', 'Larch Example' ) ), false, true ) );
$page = opened( 'create', array( 'alder', 'dogwood' ) );
ck( 'Go back: the list as it stood, with the same companies selected', array_map( 'short', selected_in( page( way( 'redirect:' . html_entity_decode( preg_match( '#<a class="[^"]*btn--secondary[^"]*" href="([^"]*)">Go back</a>#', $page, $m ) ? $m[1] : '' ) ) ) ) ), array( 'alder', 'dogwood' ) );
ck( 'nothing selected: back at the bar, saying so', array( check( 'create', array() ), told_in( page( ALL ) ) ), array( 'redirect:' . HERE . '&wpcpm_sponsors_show=all#wpcpm-sponsors-bulk', array( 'error: Select at least one company first.' ) ) );
ck( 'an action the bar does not have', array( check( 'erase', array( 'alder' ) ), told_in( page( ALL ) ) ), array( 'redirect:' . HERE . '&wpcpm_sponsors_show=all#wpcpm-sponsors-bulk', array( 'error: Press one of the buttons of the bar.' ) ) );

echo "\n=== Two companies with one contact email ===\n";

here();
$page = opened( 'create', array( 'alder', 'cedar' ) );
ck( 'the first gets the account; the second is left out, with why and what to do, whatever the letter case of the address', array( title_in( $page ), array_column( rows_in( $page ), 0 ), out_in( $page ) ), array( 'Create 1 account', array( 'Alder Example Hosting' ), array( '1 of the 2 you selected is left out', why( 'shared', 'Cedar Example Themes', 'Alder Example Hosting' ) ) ) );
carry_out( $page, 'Create 1 account' );
ck( 'the press makes one account, for the first', array( made(), acting( 901 ), told_in( page( ALL ) ) ), array( array( 'ada@example.org' ), 'alder', array( 'success: 1 account was created, for: Alder Example Hosting. An invitation by email is on its way to: Alder Example Hosting.', 'info: Left out: 1. ' . why( 'shared', 'Cedar Example Themes', 'Alder Example Hosting' ) ) ) );
ck( 'from then on the second one\'s row says whose account it is', has( plain( page() ), 'No account The contact email is used for Alder Example Hosting' ), true );
here();
$page = opened( 'create', array( 'alder', 'cedar' ) );
WPCPM_Sponsors_Index::patch( key_of( 'alder' ), array( 'status' => 'Paused' ) );
carry_out( $page, 'Create 1 account' );
ck( 'the first is paused between the check and the press: the second, which the page left out, does not take its place', array( made(), told_in( page( ALL ) ) ), array( array(), array( 'info: Left out: 1. ' . why( 'status', 'Alder Example Hosting' ) ) ) );
here();
$page = opened( 'create', array( 'cedar', 'iris' ) );
account( 220, 'Example Ada', 'ada@example.org', array( 'wpcpm_sponsor' ), acts_for( 'alder' ) );
carry_out( $page, 'Create 2 accounts' );
ck( 'the account came about between the check and the press, for another company: the company is left out with that reason, and the others are done', array( made(), acting( 205 ), acting( 220 ), told_in( page( ALL ) ) ), array( array(), 'iris', 'alder', array( 'success: 1 account that existed now acts for its company: Iris Example. Nobody was emailed.', 'info: Left out: 1. ' . why( 'elsewhere', 'Cedar Example Themes', 'Alder Example Hosting' ) ) ) );
here();
$page = opened( 'create', array( 'alder' ) );
account( 221, 'Example Ada', 'ada@example.org', array( 'wpcpm_student' ), array( WPCPM_Students_Sync::META_RECORD_ID => 'recSTUDENT0000002' ) );
carry_out( $page, 'Create 1 account' );
ck( 'or it became a student\'s: that reason', array( made(), acting( 221 ), told_in( page( ALL ) ) ), array( array(), '', array( 'info: Left out: 1. ' . why( 'student', 'Alder Example Hosting' ) ) ) );

echo "\n=== Create account: the act ===\n";

here();
$page = opened( 'create', array( 'alder', 'iris', 'dogwood' ) );
$went = carry_out( $page, 'Create 2 accounts' );
ck( 'a new account with the Sponsor role, and the one that existed, each acting for its company', array( $went, made(), acting( 901 ), $GLOBALS['users'][901]->display_name, $GLOBALS['users'][901]->roles, acting( 205 ), in_array( 'wpcpm_sponsor', $GLOBALS['users'][205]->roles, true ), in_array( 'wpcpm_mentor', $GLOBALS['users'][205]->roles, true ) ), array( 'redirect:' . HERE . '&wpcpm_sponsors_show=all', array( 'ada@example.org' ), 'alder', 'Example Ada', array( 'wpcpm_sponsor' ), 'iris', true, true ) );
ck( 'the invitation waits in the mail\'s queue, for the new one alone; the press sends nothing itself', array( queue_now(), $GLOBALS['mails'] ), array( array( 901 ), array() ) );
$list = page( ALL );
ck( 'the list says what was done, for whom, who is emailed, and who was left out', told_in( $list ), array( 'success: 1 account was created, for: Alder Example Hosting. 1 account that existed now acts for its company: Iris Example. An invitation by email is on its way to: Alder Example Hosting.', 'info: Left out: 1. ' . why( 'address', 'Dogwood Example' ) ) );
$rows = array_column( rows_in( $list ), 2, 0 );
ck( 'and holds the accounts', array( $rows['Alder Example Hosting'], $rows['Iris Example'] ), array( 'Example Ada Invitation waiting to be sent', 'Example Ida Invited ' . WPCPM_Dates::day( strtotime( '2026-08-20 10:00:00 UTC' ) ) ) );
ck( 'each is written down in the history, with the Administrator who pressed', array_values( array_unique( array_map( static function ( $one ) { return $one['actor']; }, $GLOBALS['audit'] ) ) ), array( 7 ) );
ck( 'the page is used up: a second press does nothing', array( carry_out( $page, 'Create 2 accounts' ), told_in( page( ALL ) ), count( made() ) ), array( 'redirect:' . HERE . '&wpcpm_sponsors_show=all', array( 'error: That page is out of date, so nothing was done. Select the companies again.' ), 1 ) );
here();
$page = opened( 'create', array( 'alder' ) );
WPCPM_Sponsors_Index::patch( key_of( 'alder' ), array( 'contact_email' => 'new@example.org' ) );
carry_out( $page, 'Create 1 account' );
ck( 'a company somebody gave another contact email since the page was drawn: nothing is done, and it is named', array( made(), queue_now(), told_in( page( ALL ) ) ), array( array(), array(), array( 'warning: Changed by somebody else in the meantime, so nothing was done for them: Alder Example Hosting.' ) ) );
here();
$page = opened( 'create', array( 'alder', 'iris' ) );
WPCPM_Sponsors_Index::patch( key_of( 'alder' ), array( 'status' => 'Paused' ) );
carry_out( $page, 'Create 2 accounts' );
ck( 'one that is Approved no more: left out with that reason, and the other is done', array( made(), acting( 205 ), told_in( page( ALL ) )[1] ?? '' ), array( array(), 'iris', 'info: Left out: 1. ' . why( 'status', 'Alder Example Hosting' ) ) );
here();
$page                    = opened( 'create', array( 'alder', 'iris' ) );
$GLOBALS['insert_fails'] = true;
carry_out( $page, 'Create 2 accounts' );
ck( 'one that WordPress refuses to make is named with why, and the other is done', told_in( page( ALL ) ), array( 'success: 1 account that existed now acts for its company: Iris Example. Nobody was emailed.', 'warning: Alder Example Hosting: Sorry, that username already exists!' ) );
here();
$page                                     = opened( 'create', array( 'alder' ) );
$GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] = (string) ( time() + 600 );
carry_out( $page, 'Create 1 account' );
ck( 'the account is made while the mail\'s queue is busy: the list says that nobody was emailed, and what to press', array( acting( 901 ), queue_now(), told_in( page( ALL ) ) ), array( 'alder', array(), array( 'success: 1 account was created, for: Alder Example Hosting. Nobody was emailed.', 'warning: The invitation could not be queued, because the queue was busy. Select them and press Send invites: Alder Example Hosting.' ) ) );
here();
$page = opened( 'create', array( 'alder', 'iris' ) );
preg_match( '#name="draft" value="([^"]*)"#', $page, $m );
$short = WPCPM_Sponsors_Bulk::press( $m[1], array( key_of( 'alder' ), key_of( 'iris' ) ), array(), 7, 0.0 );
ck( 'the time ran out: one is done, and the other waits on a page of its own', array( count( $short['done'] ), $short['left'], $short['id'] !== $m[1], title_in( page( ALL + array( Bulk::name( 'check' ) => $short['id'] ) ) ) ), array( 1, 1, true, 'Create 1 account' ) );

echo "\n=== The invitations ===\n";

here();
$page = opened( 'invite', array( 'alder', 'birch', 'olive', 'nettle' ) );
ck( 'an invitation is for an account: one row each, with the company and the person', array( title_in( $page ), ledes_in( $page )[0], heads_in( $page ), rows_in( $page ) ), array(
	'Send 2 invitations',
	'Each person below gets an email with a link to set a password. An email cannot be recalled.',
	array( 'Company', 'Account', 'Invitation sent' ),
	array( array( 'Olive Example', 'Example Ole o***@example.org', 'Never' ), array( 'TEST Nettle Example', 'Example Nan n***@example.org', 'Never' ) ),
) );
ck( 'who is left out, and why; a company with two accounts names the person', out_in( $page ), array( '3 of the 5 you selected are left out', why( 'nobody', 'Alder Example Hosting' ), 'Invited before. On the list, press Resend invites for them: Birch Example Plugins, Olive Example (Example Oda).' ) );
carry_out( $page, 'Send 2 invitations' );
ck( 'they go to the mail\'s queue, the press sends nothing itself, and the list says to whom', array( queue_now(), $GLOBALS['mails'], told_in( page( ALL ) )[0] ), array( array( 207, 206 ), array(), 'success: 2 invitations queued. They go out in the background, and the progress is shown below. They go to: Olive Example (Example Ole), TEST Nettle Example.' ) );
ck( 'Go back from there: companies are selected, not accounts', array_map( 'short', selected_in( page( ALL + array( Bulk::name( 'back' ) => way( check( 'invite', array( 'olive', 'alder' ) ) )[ Bulk::name( 'check' ) ] ) ) ) ), array( 'alder', 'olive' ) );
here();
$page = opened( 'resend', array( 'birch', 'olive' ) );
ck( 'Resend: who was invited, with the day, and what happens to the earlier link', array( title_in( $page ), ledes_in( $page )[0], array_column( rows_in( $page ), 0 ), out_in( $page ) ), array( 'Resend 2 invitations', 'Each person below gets an email with a new link to set a password. The link in their earlier email stops working.', array( 'Birch Example Plugins', 'Olive Example' ), array( '1 of the 3 you selected is left out', 'Never invited. On the list, press Send invites for them: Olive Example (Example Ole).' ) ) );
ck( 'the company whose contact email is another company\'s account does not invite that account', out_in( opened( 'resend', array( 'birch', 'hazel' ) ) ), array( '1 of the 2 you selected is left out', why( 'nobody', 'Hazel Example' ) ) );
$GLOBALS['users'][201]->roles = array( 'subscriber' );
$GLOBALS['users'][206]->roles = array( 'administrator' );
$GLOBALS['umeta'][208]['wpcpm_sponsor_invited'] = time() - 60;
ck( 'an account without the Sponsor role, an Administrator, and one invited a moment ago', out_in( opened( 'resend', array( 'birch', 'olive', 'nettle' ) ) ), array( 'Why', 'The account does not have the Sponsor role, so it is not invited: Birch Example Plugins.', 'Never invited. On the list, press Send invites for them: Olive Example (Example Ole).', 'Invited less than 15 minutes ago, so wait a little before another one: Olive Example (Example Oda).', 'Administrators, who need no invitation: TEST Nettle Example.' ) );
here();
$page = opened( 'invite', array( 'olive', 'nettle' ) );
$GLOBALS['users'][207]->user_email = 'other@example.org';
carry_out( $page, 'Send 2 invitations' );
ck( 'an account whose address is another one since the page was drawn gets nothing, and is named', array( queue_now(), told_in( page( ALL ) )[1] ?? '' ), array( array( 206 ), 'warning: Changed by somebody else in the meantime, so nothing was done for them: Olive Example (Example Ole).' ) );
here();
$page = opened( 'invite', array( 'nettle', 'olive' ) );
$GLOBALS['umeta'][206] = acts_for( 'birch' );
carry_out( $page, 'Send 2 invitations' );
ck( 'nor one that acts for another company by then', array( queue_now(), has( told_in( page( ALL ) )[1] ?? '', 'Changed by somebody else in the meantime, so nothing was done for them: TEST Nettle Example.' ) ), array( array( 207 ), true ) );
here();
opened( 'invite', array( 'olive' ) );
opened( 'create', array( 'alder' ) );
ck( 'the draft holds no address', array( has( serialize( $GLOBALS['umeta'][7] ), 'ole@example.org' ), has( serialize( $GLOBALS['umeta'][7] ), 'ada@example.org' ) ), array( false, false ) );

echo "\n=== Who may press ===\n";

here();
$page    = opened( 'create', array( 'alder' ) );
$nonce   = array( '_wpnonce' => wp_create_nonce( 'wpcpm_sponsors_bulk_check' ) );
$refused = array( press( 'handle_check', array() ), press( 'handle_check', $nonce, 201 ), carry_out( $page, 'Create 1 account', array( '_wpnonce' => 'x' ) ), carry_out( $page, 'Create 1 account', array(), 201 ) );
$GLOBALS['moved'] = false;
$refused[]        = press( 'handle_check', $nonce );
$refused[]        = carry_out( $page, 'Create 1 account' );
ck( 'no nonce, nobody but an Administrator, and nothing before the sponsors have moved', $refused, array( 'die:The link you followed has expired.', 'die:You do not have permission to manage the program.', 'die:The link you followed has expired.', 'die:You do not have permission to manage the program.', 'die:Companies are changed here only once the sponsors have moved to the site.', 'die:Companies are changed here only once the sponsors have moved to the site.' ) );
$GLOBALS['moved'] = true;
ck( 'another Administrator\'s page is not theirs to press', array( carry_out( $page, 'Create 1 account', array(), 11 ), made() ), array( 'redirect:' . HERE . '&wpcpm_sponsors_show=all', array() ) );

echo "\n=== More than one page ===\n";

here();
for ( $i = 10; $i < 40; $i++ ) { company( 'more' . $i . 'x', 'More Example ' . $i, 'Approved', array( 'contact_email' => 'more' . $i . '@example.org' ) ); }
$size  = WPCPM_List_State::SIZES[0];
$small = ALL + array( 'wpcpm_sponsors_rows' => (string) $size );
$first = page( $small );
ck( 'the bar offers this page, and everybody on every page', array( preg_match( '#href="([^"]*)"[^>]*>Select all 45 on all ' . (int) ceil( 45 / $size ) . ' pages</a>#', $first, $m ), has( plain( $first ), 'Select all ' . $size . ' on this page' ) ), array( 1, true ) );
$whole = page( way( 'redirect:' . html_entity_decode( $m[1] ?? '' ) ) );
$went  = bulk_press( 'handle_check', $whole, 'You check everything on the next page', array( Bulk::name( 'do' ) => 'create', Bulk::name( 'selected' ) => array_values( array_diff( selected_in( $whole ), array( key_of( 'iris' ) ) ) ) ) );
$page  = page( way( $went ) );
ck( 'everybody selected and one box cleared: that company is out, and the page to check names it', array( title_in( $page ), has( implode( ' ', out_in( $page ) ), 'Not selected, because you cleared their box: Iris Example.' ) ), array( 'Create 31 accounts', true ) );
ck( 'every one of them a new account: each gets an email', ledes_in( $page )[0], 'Each company gets one account, for its contact person, who gets an email with a link to set a password. An email cannot be recalled.' );

printf( "\n%s (%d checks)\n", $fails ? $fails . ' FAILED' : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
