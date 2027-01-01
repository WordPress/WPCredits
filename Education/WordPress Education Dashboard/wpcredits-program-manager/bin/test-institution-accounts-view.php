<?php
/**
 * The Accounts view of the Administrator Dashboard (1.123.139): what the wp-admin Institutions screen's Accounts tab held.
 * Four lists (the Confirmed schools with no account, the accounts never invited, the schools whose contact has none, and
 * every account), the presses that create accounts and send invitations, and the file.
 *
 * - **It opens on the work.** The schools with no account come first, the ones ready for one on top, and a row that is
 *   held back says why and leads to where that is put right.
 * - **A press comes back to the list as it stood**, with its outcome, and a press for several asks first.
 * - **No address is printed**, on the page or in the file.
 * - **Everybody the filters leave, on every page**: a second link selects them, the question says how many and how many of
 *   them are on other pages, a press is for the rows the list held when it was drawn and no other, and going back keeps
 *   who was selected.
 *
 * Run: php bin/test-institution-accounts-view.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/stubs/talks-world.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-list-state.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-invites.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-export.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-talks-view.php';

if ( ! file_exists( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-accounts-view.php' ) ) {
	ck( 'the view is built', false, true );
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-accounts-view.php';

class_alias( 'WPCPM_Institution_Accounts_View', 'View' );

/** The Institutions module, as far as the view asks: the worklist, and the two presses, noted. */
class WPCPM_Institutions {
	const PROVISION_LIMIT = 25;
	const PROVISION_NAMES = 5;
	public static function provision_worklist() { return $GLOBALS['worklist']; }
	public static function provision_one( $record ) { $GLOBALS['made'][] = $record; return $GLOBALS['made_answer']; }
	public static function provision_ticked( array $records, $seconds = 0 ) {
		$GLOBALS['made'][]    = $records;
		$GLOBALS['seconds']   = $seconds;
		if ( isset( $GLOBALS['during_make'] ) ) { $meanwhile = $GLOBALS['during_make']; unset( $GLOBALS['during_make'] ); $meanwhile(); }
		return $GLOBALS['made_answer'];
	}
}
class WPCPM_Institution_People {
	const ADD_ID  = 'wpcpm-people-add';
	const ARG_ADD = 'wpcpm_people_add';
	const CONTACT = 'contact';
	public static function level_label( $level ) { return 'tutor' === $level ? 'Tutor' : 'Representative'; }
}
class WPCPM_Institution_Agreements_View { const VIEW = 'institution-agreements'; }
class WPCPM_Institution_Roster { public static function locked_today() { return array_map( 'get_userdata', $GLOBALS['locked'] ); } }
class WPCPM_Accounts_Table { public static function selected_sentence( array $detail ) { return 'Queued ' . $detail['queued'] . ', resend ' . (int) $detail['resend'] . '.'; } }
class WPCPM_Institutions_Table { public static function queue_ticked( array $ids, $resend ) { $GLOBALS['queued'][] = array( $ids, $resend ); return $GLOBALS['queue_answer'] ?? array( 'invites-queued', array( 'queued' => count( $ids ), 'resend' => $resend ) ); } }
function wpcpm_load_accounts_tables() {}
function get_users( $args = array() ) { return array_values( array_filter( $GLOBALS['users'], static function ( $u ) use ( $args ) { return isset( $args['role'] ) ? in_array( $args['role'], $u->roles, true ) : metadata_exists( 'user', $u->ID, $args['meta_key'] ); } ) ); }
function metadata_exists( $type, $id, $key ) { return isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ); }
function get_edit_user_link( $id = 0 ) { return 'https://example.test/wp-admin/user-edit.php?user_id=' . (int) $id; }
function wp_verify_nonce( $nonce, $action ) { return 'nonce-' . $action === $nonce; }
function wp_nonce_ays( $action ) { throw new Exception( 'ays:' . $action ); }

const READY = 'recEXA00000000021'; // Confirmed, ready for its account.
const NOPAP = 'recEXA00000000022'; // No agreement recorded.
const NOBOX = 'recEXA00000000023'; // No contact email.
const WASIN = 'recEXA00000000024'; // Had a member before.
const TAKEN = 'recEXA00000000025'; // The contact's address has an account.
const TRY_  = 'recEXA00000000013'; // A test school, ready.
const HERE  = 'https://example.test/administrator-dashboard/?wpcpm_view=institution-accounts';
$GLOBALS['views'] = array( 'institution-accounts', 'institution-agreements' );

/** A row of the worklist. */
function waits( $id, $name, $reason = '' ) { return array( 'id' => $id, 'name' => $name, 'contact' => '', 'reason' => $reason, 'ready' => '' === $reason ); }
/** An institution account. */
function account( $id, $name, $record, $since, $invited, array $more = array() ) {
	$user        = new WP_User( $id, $name, strtolower( str_replace( ' ', '.', $name ) ) . '@example.test' );
	$user->roles = array( WPCPM_Roles::ROLE_INSTITUTION );
	$GLOBALS['users'][ $id ] = $user;
	$GLOBALS['umeta'][ $id ] = $more + array_filter( array(
		WPCPM_Institution_Members::META_RECORD_ID  => $record,
		WPCPM_Institution_Members::META_ACTIVE     => '1',
		WPCPM_Institution_Members::META_MEMBERSHIP => $since ? array( 'since' => strtotime( $since . ' 09:00:00 UTC' ) ) : '',
		'wpcpm_inst_invited'                       => $invited ? strtotime( $invited . ' 10:00:00 UTC' ) : 0,
	) );
}
/** The world: six Confirmed schools with no account, one of them a test one, and five accounts at two schools and none. */
function here( $gate = true ) {
	fresh();
	foreach ( array_keys( $GLOBALS['users'] ) as $id ) { if ( $id >= 100 ) { unset( $GLOBALS['users'][ $id ] ); } }
	$rows = &$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows'];
	$in   = static function ( $id, $name, $land, $person, $email ) { return row( $id, $name, 'Confirmed', array( 'country' => 'Polska' === $land ? PL : RO, 'country_name' => $land, 'contact_person' => $person, 'contact_email' => $email ) ); };
	$rows[ READY ] = $in( READY, 'Example Academy', 'Polska', 'Contact Ready', 'ready@example.test' );
	$rows[ NOPAP ] = $in( NOPAP, 'Example Brook College', 'Polska', 'Contact Paper', 'paper@example.test' );
	$rows[ NOBOX ] = $in( NOBOX, 'Example Cove School', 'România', 'Contact Box', '' );
	$rows[ WASIN ] = $in( WASIN, 'Example Dale School', 'România', '', 'was@example.test' );
	$rows[ TAKEN ] = $in( TAKEN, 'Example Elm School', 'România', 'Contact Taken', 'taken@example.test' );
	$rows[ TRY_ ]  = $in( TRY_, 'Example Test College', 'Polska', 'Contact Test', 'test@example.test' );
	unset( $rows );
	WPCPM_Institutions_Index::forget_cached();
	WPCPM_Institution_Record::set( READY, array( 'assigned' => 11 ) );
	$GLOBALS['tests']    = array( TRY_ => 'Example Test College' );
	$GLOBALS['worklist'] = array( waits( READY, 'Example Academy' ), waits( TRY_, 'Example Test College' ), waits( NOBOX, 'Example Cove School', 'no_email' ), waits( WASIN, 'Example Dale School', 'former_member' ), waits( TAKEN, 'Example Elm School', 'account_exists' ) );
	if ( $gate ) { $GLOBALS['worklist'][] = waits( NOPAP, 'Example Brook College', 'no_agreement' ); }
	account( 101, 'Rep One', S, '2026-09-10', '2026-09-11' );
	account( 102, 'Rep Two', S, '2026-09-01', '' );
	account( 103, 'Tutor One', S, '2026-08-01', '2026-08-02' );
	account( 104, 'Rep Three', DONE, '', '' );
	account( 105, 'Former One', '', '2026-01-10', '2026-01-11', array( WPCPM_Institution_Members::META_ACTIVE => '0', WPCPM_Institution_Members::META_RECORD_ID_WAS => DONE ) );
	unset( $GLOBALS['umeta'][105][ WPCPM_Institution_Members::META_RECORD_ID ] );
	// As `WPCPM_Institution_Members::detach()` leaves an account: without the role.
	$GLOBALS['users'][105]->roles = array( 'subscriber' );
	$GLOBALS['levels']       = array( 103 => 'tutor' );
	$GLOBALS['locked']       = array( 101 );
	$GLOBALS['made']         = array();
	$GLOBALS['queued']       = array();
	$GLOBALS['sent']         = array();
	$GLOBALS['made_answer']  = array( 'provisioned', array( 'created' => 1 ) );
	$GLOBALS['invite_queue'] = array();
	$GLOBALS['invite_held']  = array();
	unset( $GLOBALS['send_answer'], $GLOBALS['queue_answer'], $GLOBALS['invite_run'], $GLOBALS['invite_progress'] );
	WPCPM_Settings::$values['institution_provision'] = false;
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
/** The table's rows: the words of each cell, the box's label left out. */
function rows_in( $html ) {
	$out  = array();
	$body = (string) strstr( (string) strstr( $html . '</table>', '</table>', true ), '<tbody' );
	preg_match_all( '#<tr[^>]*>(.*?)</tr>#s', $body, $m );
	foreach ( $m[1] as $row ) {
		preg_match_all( '#<t[hd][^>]*>(.*?)</t[hd]>#s', $row, $cells );
		$out[] = array_map( static function ( $c ) { return plain( preg_replace( '#<label class="wpcpm-ui-pick">.*?</label>#s', '', $c ) ); }, $cells[1] );
	}
	return $out;
}
function names_in( $html ) { return array_column( rows_in( $html ), 0 ); }
/** The filter's items: label => count. */
function chips( $html ) {
	$out = array();
	foreach ( array( 'No account', 'Never invited', 'Contact has no account', 'All accounts' ) as $label ) {
		if ( preg_match( '#>\s*' . $label . '\s*(?:<[^>]*>\s*)*(\d+)#', $html, $m ) ) { $out[ $label ] = (int) $m[1]; }
	}
	return $out;
}
/** The boxes: value => on, off or a blank. */
function boxes( $html ) {
	preg_match_all( '#<input type="checkbox" class="wpcpm-ui-pick__box" form="([^"]*)" name="([^"]*)" value="([^"]*)"( disabled| checked)?>#', $html, $m, PREG_SET_ORDER );
	$out = array();
	foreach ( $m as $one ) { $out[ $one[3] ] = trim( $one[4] ?? '' ); }
	return $out;
}
/** Every link of the row a name is in: words => address. */
function links_of( $html, $name ) {
	foreach ( explode( '<tr', $html ) as $row ) {
		$row = (string) strstr( $row . '</tr>', '</tr>', true );
		if ( ! has( plain( '<tr' . $row ), $name ) || has( $row, '<th scope="col"' ) ) { continue; }
		preg_match_all( '#<a [^>]*href="([^"]*)"[^>]*>(.*?)</a>#s', $row, $m );
		return array_combine( array_map( 'plain', $m[2] ), array_map( static function ( $h ) { return html_entity_decode( $h, ENT_QUOTES ); }, $m[1] ) );
	}
	return array();
}
/** The fields of the posting form that holds some words, and the form as drawn. */
function form_with( $html, $words ) {
	foreach ( explode( '<form ', $html ) as $piece ) {
		$piece = (string) strstr( $piece . '</form>', '</form>', true );
		if ( has( plain( '<form ' . $piece ), $words ) && has( $piece, 'admin-post.php' ) && has( $piece, 'method="post"' ) ) { return array( as_drawn( '<form ' . $piece . '</form>' ), '<form ' . $piece ); }
	}
	return array( null, '' );
}
/** A press; `$yes` answers its question. */
function press( $handler, array $fields, $yes = true, $uid = 7 ) {
	$GLOBALS['uid'] = (int) $uid;
	WPCPM_Institution_Talks_View::forget();
	View::forget();
	$_POST = $fields + ( $yes ? array( WPCPM_Request::CONFIRMED => WPCPM_Request::CONFIRMED_VALUE ) : array() );
	try { View::$handler(); } catch ( Exception $e ) { $_POST = array(); return $e->getMessage(); }
	$_POST = array();
	return 'came back';
}
/** The outcome the next page prints: the dashboard's own message, and none of the lines under it. */
function said() { return preg_match( '#<p class="wpcpm-dashboard__message[^>]*>(.*?)</p>#s', page(), $m ) ? plain( $m[1] ) : ''; }

echo "=== No account ===\n";

here();
$html = page();
ck( 'it opens with the Confirmed schools that have no account: the ready ones first, then by what is missing, a test one marked', rows_in( $html ), array(
	array( 'Example Academy', 'Piotr Admin', 'Contact Ready', 'Can be created', 'Create account Example Academy' ),
	array( 'Example Test College Test', 'Not assigned', 'Contact Test', 'Can be created', 'Create account Example Test College' ),
	array( 'Example Brook College', 'Not assigned', 'Contact Paper', 'No agreement recorded', 'Open the agreement Example Brook College' ),
	array( 'Example Cove School', 'Not assigned', 'Contact Box', 'No contact email', 'Add the email Example Cove School' ),
	array( 'Example Dale School', 'Not assigned', 'No name recorded', 'Had an account before', 'Open its people Example Dale School' ),
	array( 'Example Elm School', 'Not assigned', 'Contact Taken', 'Email already in use', 'Open its people Example Elm School' ),
) );
ck( 'the filter counts the program\'s, never a test school\'s', chips( $html ), array( 'No account' => 5, 'Never invited' => 2, 'Contact has no account' => 1, 'All accounts' => 5 ) );
ck( 'the head says what waits', has( plain( $html ), '5 Confirmed schools have no account. 2 accounts were never invited.' ), true );
ck( 'over the list: how many, the test one apart, and what a press sends', array( has( plain( $html ), '5 schools and 1 test school' ), has( plain( $html ), 'Creating an account emails the contact a link to set a password.' ), has( plain( $html ), 'by itself' ) ), array( true, true, false ) );
WPCPM_Settings::$values['institution_provision'] = true;
ck( 'with the site creating them too, it says so', has( plain( page() ), 'The site also creates these by itself, every three hours.' ), true );
WPCPM_Settings::$values['institution_provision'] = false;
ck( 'a row held back leads to where it is put right', array( links_of( $html, 'Example Brook' ), links_of( $html, 'Example Cove' ), links_of( $html, 'Example Dale' ), links_of( $html, 'Example Elm' ) ), array_map( static function ( $of ) {
	return array( $of[1] => WPCPM_Institutions_Dashboard::card_url( 'people', $of[0] ), $of[2] . ' ' . $of[1] => WPCPM_Institutions_Dashboard::card_url( $of[3], $of[0] ) );
}, array( array( NOPAP, 'Example Brook College', 'Open the agreement', 'agreement' ), array( NOBOX, 'Example Cove School', 'Add the email', 'details' ), array( WASIN, 'Example Dale School', 'Open its people', 'people' ), array( TAKEN, 'Example Elm School', 'Open its people', 'people' ) ) ) );
ck( 'a school that lacks its agreement holds no other one up: a box a row, only the ready ones can be selected, and no line asks for an agreement first (1.123.140)', array(
	boxes( $html ),
	has( plain( $html ), 'first record the agreement' ),
), array( array( READY => '', TRY_ => '', NOPAP => 'disabled', NOBOX => 'disabled', WASIN => 'disabled', TAKEN => 'disabled' ), false ) );
ck( 'no address is printed in the list; the question before an account is made names the one the email goes to, and the press carries it', array( has( plain( $html ), '@example.test' ), substr_count( $html, 'ready@example.test' ), 1 === preg_match( '#data-wpcpm-confirm="[^"]*ready@example\.test#', $html ) ), array( false, 2, true ) );

here( false );
$html = page();
ck( 'with every agreement recorded: a box a row, only the ready ones can be selected', boxes( $html ), array( READY => '', TRY_ => '', NOBOX => 'disabled', WASIN => 'disabled', TAKEN => 'disabled' ) );
list( $bar, $drawn ) = form_with( $html, 'Create several accounts at once' );
ck( 'the bar posts the list as it stood, and asks before it sends', array( $bar, has( $drawn, 'data-wpcpm-confirm="Create an account for every selected school? Each contact gets an email with a link to set a password, and an email cannot be recalled."' ), has( plain( $drawn ), 'Select all 2 on this page' ) ), array( array(
	'action'     => View::ACTION_CREATE,
	'_wpnonce'   => 'nonce-' . View::ACTION_CREATE,
	'wpcpm_view' => 'institution-accounts',
), true, true ) );
ck( 'select all marks the ones that can be', boxes( page( array( View::ARG_ALL => '1' ) ) ), array( READY => 'checked', TRY_ => 'checked', NOBOX => 'disabled', WASIN => 'disabled', TAKEN => 'disabled' ) );

echo "\n=== The accounts ===\n";

here();
$never = page( array( 'wpcpm_accounts_show' => 'never' ) );
ck( 'never invited: the one that has waited longest first, one with no day last', rows_in( $never ), array(
	array( 'Rep Two reptwo', 'Wyższa Szkoła Górnołąćka Representative', '1 September 2026', 'Never', 'Send invite Rep Two' ),
	array( 'Rep Three repthree', 'جامعة الواحة الخضراء المتخيلة Representative', 'Not recorded', 'Never', 'Send invite Rep Three' ),
) );
ck( 'its bar sends to several', array( has( plain( $never ), 'Send several invitations at once' ), boxes( $never ) ), array( true, array( 102 => '', 104 => '' ) ) );
$all = page( array( 'wpcpm_accounts_show' => 'all' ) );
ck( 'all accounts, by school: who, for which school and as what, since when, invited when, and what stands out beside the name', rows_in( $all ), array(
	array( 'Rep One Locked today repone', 'Wyższa Szkoła Górnołąćka Representative', '10 September 2026', '11 September 2026', 'Resend invite Rep One' ),
	array( 'Rep Two reptwo', 'Wyższa Szkoła Górnołąćka Representative', '1 September 2026', 'Never', 'Send invite Rep Two' ),
	array( 'Tutor One tutorone', 'Wyższa Szkoła Górnołąćka Tutor', '1 August 2026', '2 August 2026', 'Resend invite Tutor One' ),
	array( 'Former One Membership ended formerone', 'جامعة الواحة الخضراء المتخيلة', '10 January 2026', '11 January 2026', '' ),
	array( 'Rep Three repthree', 'جامعة الواحة الخضراء المتخيلة Representative', 'Not recorded', 'Never', 'Send invite Rep Three' ),
) );
ck( 'and where another person of a school is added', has( plain( $all ), 'To add another person to a school, open the school. A new invitation cancels the link in the earlier one.' ), true );
ck( 'only one invited before can be sent another from the bar', boxes( $all ), array( 101 => '', 102 => 'disabled', 103 => '', 105 => 'disabled', 104 => 'disabled' ) );
ck( 'a name leads to the account, the school to its people', links_of( $all, 'Rep One' ), array( 'Rep One' => 'https://example.test/wp-admin/user-edit.php?user_id=101', 'Wyższa Szkoła Górnołąćka' => WPCPM_Institutions_Dashboard::card_url( 'people', S ) ) );
ck( 'the accounts locked today are named over the list that holds them, and over no other', array( has( plain( $all ), '1 institution account is locked out of roster changes for the rest of today. Each was refused more claims than the daily ceiling allows: Rep One.' ), has( plain( page() ), 'locked' ) ), array( true, false ) );
ck( 'the schools with no account are sorted by what is ready, in those words', has( plain( $html ), 'Account, can be created first' ), true );
ck( 'by state', array( names_in( page( array( 'wpcpm_accounts_show' => 'all', 'wpcpm_accounts_state' => 'locked' ) ) ), names_in( page( array( 'wpcpm_accounts_show' => 'all', 'wpcpm_accounts_state' => 'ended' ) ) ), count( names_in( page( array( 'wpcpm_accounts_show' => 'all', 'wpcpm_accounts_state' => 'active' ) ) ) ) ), array( array( 'Rep One Locked today repone' ), array( 'Former One Membership ended formerone' ), 4 ) );
$GLOBALS['invite_queue'] = array( 102 );
$GLOBALS['invite_held']  = array( 104 );
$wait = page( array( 'wpcpm_accounts_show' => 'never' ) );
ck( 'one in the queue says so and offers no second; one on hold says what to check first, and only its own button sends it; with nobody to select there is no bar', array( rows_in( $wait )[0], rows_in( $wait )[1], boxes( $wait ) ), array(
	array( 'Rep Two reptwo', 'Wyższa Szkoła Górnołąćka Representative', '1 September 2026', 'Waiting to be sent', '' ),
	array( 'Rep Three repthree', 'جامعة الواحة الخضراء المتخيلة Representative', 'Not recorded', 'On hold Check that the account is this person\'s, then press Send invite.', 'Send invite Rep Three' ),
	array(),
) );

echo "\n=== The contact has no account ===\n";

here();
$contact = page( array( 'wpcpm_accounts_show' => 'contact' ) );
ck( 'the schools with accounts whose contact is not among them', rows_in( $contact ), array( array( 'Wyższa Szkoła Górnołąćka', 'Piotr Admin', 'Kontakt Jeden', '3', 'Add an account Wyższa Szkoła Górnołąćka' ) ) );
ck( 'the action opens the school\'s form with the contact filled in, no address in the link', links_of( $contact, 'Górnołąćka' )['Add an account Wyższa Szkoła Górnołąćka'] ?? '', WPCPM_Institutions_Dashboard::card_url( 'people', S, 'wpcpm-people-add', array( 'wpcpm_people_add' => 'contact' ) ) );
$GLOBALS['users'][102]->user_email = 'KONTAKT@example.test';
ck( 'the address is compared whatever its letters\' case, and then nothing is left', array( rows_in( page( array( 'wpcpm_accounts_show' => 'contact' ) ) ), has( plain( page( array( 'wpcpm_accounts_show' => 'contact' ) ) ), 'At every school with accounts, the contact has one.' ) ), array( array(), true ) );

echo "\n=== Find, narrow, sort ===\n";

here();
ck( 'a school by its name; a person by name, username, address or school', array(
	names_in( page( array( 'wpcpm_accounts_find' => 'cove' ) ) ),
	names_in( page( array( 'wpcpm_accounts_show' => 'all', 'wpcpm_accounts_find' => 'tutor' ) ) ),
	names_in( page( array( 'wpcpm_accounts_show' => 'all', 'wpcpm_accounts_find' => 'rep.three@' ) ) ),
	count( names_in( page( array( 'wpcpm_accounts_show' => 'all', 'wpcpm_accounts_find' => 'gorn' ) ) ) ),
), array( array( 'Example Cove School' ), array( 'Tutor One tutorone' ), array( 'Rep Three repthree' ), 3 ) );
ck( 'by Administrator and by country', array( names_in( page( array( 'wpcpm_accounts_admin' => '11' ) ) ), count( names_in( page( array( 'wpcpm_accounts_country' => 'România' ) ) ) ), count( names_in( page( array( 'wpcpm_accounts_show' => 'all', 'wpcpm_accounts_admin' => '11' ) ) ) ) ), array( array( 'Example Academy' ), 3, 3 ) );
ck( 'a search with no result says where it looked, and that All accounts holds none either', array( has( plain( page( array( 'wpcpm_accounts_find' => 'zzz' ) ) ), 'No school matches. Searched for "zzz" under No account. None under All accounts either.' ), has( plain( page( array( 'wpcpm_accounts_show' => 'all', 'wpcpm_accounts_find' => 'zzz' ) ) ), 'No account matches. Searched for "zzz" under All accounts.' ) ), array( true, true ) );
ck( 'a choice that leaves nothing says so and offers to clear it', array( has( plain( page( array( 'wpcpm_accounts_find' => 'zzz' ) ) ), 'No school matches.' ), has( plain( page( array( 'wpcpm_accounts_show' => 'all', 'wpcpm_accounts_find' => 'zzz' ) ) ), 'No account matches.' ), has( plain( page( array( 'wpcpm_accounts_find' => 'zzz' ) ) ), 'Clear all' ) ), array( true, true, true ) );
ck( 'by the day invited, the newest first, never invited last', names_in( page( array( 'wpcpm_accounts_show' => 'all', 'wpcpm_accounts_sort' => 'invited', 'wpcpm_accounts_dir' => 'desc' ) ) ), array( 'Rep One Locked today repone', 'Tutor One tutorone', 'Former One Membership ended formerone', 'Rep Two reptwo', 'Rep Three repthree' ) );
ck( 'an unknown list is the first one', rows_in( page( array( 'wpcpm_accounts_show' => 'nope' ) ) ), rows_in( page() ) );

echo "\n=== Creating accounts ===\n";

here( false );
list( $one, $drawn ) = form_with( page( array( 'wpcpm_accounts_find' => 'academy' ) ), 'Create account Example Academy' );
ck( 'one school: its form names the school and the list, and asks', array( $one, has( $drawn, 'data-wpcpm-confirm="Create an account for Example Academy? An email with a link to set a password goes to ready@example.test, and cannot be recalled."' ) ), array( array(
	'action'              => View::ACTION_CREATE,
	'_wpnonce'            => 'nonce-' . View::ACTION_CREATE,
	'wpcpm_view'          => 'institution-accounts',
	'wpcpm_accounts_find' => 'academy',
	'school'              => READY,
	'wpcpm_account_to'    => 'ready@example.test',
), true ) );
ck( 'with scripts off the site asks, and nothing is made yet', array( has( press( 'handle_create', (array) $one, false ), 'Create an account for Example Academy? An email with a link to set a password goes to ready@example.test, and cannot be recalled.' ), $GLOBALS['made'] ), array( true, array() ) );
ck( 'a yes makes it, and comes back to the list as it stood', array( press( 'handle_create', (array) $one ), $GLOBALS['made'] ), array( 'redirect:' . HERE . '&wpcpm_accounts_find=academy', array( READY ) ) );
ck( 'and says which school, once', array( said(), said() ), array( 'An account was created for Example Academy, and its invitation is queued.', '' ) );
$moved = 'Nothing was created: the contact email of Example Academy is not the one you confirmed. Press Create account again to see it.';
$GLOBALS['made'] = array();
$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows'][ READY ]['contact_email'] = 'other@example.test';
WPCPM_Institutions_Index::forget_cached();
ck( 'a yes is for the address it was asked about: another by now, and nothing is made', array( press( 'handle_create', (array) $one ), said(), $GLOBALS['made'] ), array( 'redirect:' . HERE . '&wpcpm_accounts_find=academy', $moved, array() ) );
ck( 'nor is it asked about an address the reader did not see', array( press( 'handle_create', (array) $one, false ), said(), $GLOBALS['made'] ), array( 'redirect:' . HERE . '&wpcpm_accounts_find=academy', $moved, array() ) );
ck( 'and a press that names no address makes nothing', array( press( 'handle_create', array_diff_key( (array) $one, array( 'wpcpm_account_to' => 1 ) ) ), said(), $GLOBALS['made'] ), array( 'redirect:' . HERE . '&wpcpm_accounts_find=academy', $moved, array() ) );
list( , $drawn ) = form_with( page( array( 'wpcpm_accounts_find' => 'academy' ) ), 'Create account Example Academy' );
ck( 'the question names the address the account is created with', has( $drawn, 'goes to other@example.test, and cannot be recalled.' ), true );
$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows'][ READY ]['contact_email'] = 'ready%20one@example.test';
WPCPM_Institutions_Index::forget_cached();
list( $odd ) = form_with( page( array( 'wpcpm_accounts_find' => 'academy' ) ), 'Create account Example Academy' );
ck( 'an address with a percent sign in it is the same address', array( press( 'handle_create', (array) $odd ), $GLOBALS['made'] ), array( 'redirect:' . HERE . '&wpcpm_accounts_find=academy', array( READY ) ) );
said();
$GLOBALS['made'] = array();
$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows'][ READY ]['contact_email'] = 'ready@example.test';
WPCPM_Institutions_Index::forget_cached();
$tell = static function ( $status, array $detail = array(), $record = READY ) use ( $one ) {
	$GLOBALS['made_answer'] = array( $status, $detail );
	press( 'handle_create', array( 'school' => $record ) + (array) $one );
	return said();
};
ck( 'one that has an account by now, one refused, one that failed', array( $tell( 'provision-already' ), $tell( 'provision-refused' ), $tell( 'provision-failed', array( 'failed' => array( 'Example Academy (No room)' ), 'failed_more' => 0 ) ) ), array(
	'Example Academy already has an account.',
	'Example Academy cannot be given an account yet. The Account column says what is missing.',
	'This could not be created: Example Academy (No room).',
) );
$GLOBALS['made'] = array();
ck( 'several: nothing selected says so, and no question is asked', array( press( 'handle_create', $bar, false ), said(), $GLOBALS['made'] ), array( 'redirect:' . HERE, 'Select at least one school first.', array() ) );
$GLOBALS['made_answer'] = array( 'provision-failed', array( 'created' => 2, 'held' => 1, 'left' => array( TRY_ ), 'names' => array( 'Example Elm School' ), 'more' => 0, 'already' => array( 'Example Oak School' ), 'already_more' => 0 ) );
ck( 'several: what was made, what is left and why', array( press( 'handle_create', array( View::FIELD_SCHOOLS => array( READY, TRY_, 'nope', array( 'x' ) ) ) + $bar ), $GLOBALS['made'], said() ), array(
	'redirect:' . HERE . '&wpcpm_accounts_all=kept',
	array( array( READY, TRY_ ) ),
	'2 accounts were created, each with an invitation queued. 1 selected school is still to do. It is still selected: press Create accounts again. Example Oak School already had an account. These could not be given an account: Example Elm School. The Account column says what is missing.',
) );
$GLOBALS['made'] = array();
$tint = static function ( array $detail ) use ( $bar ) {
	$GLOBALS['made_answer'] = array( 'provision-failed', $detail );
	press( 'handle_create', array( View::FIELD_SCHOOLS => array( READY, TRY_ ) ) + $bar );
	return preg_match( '#<p class="wpcpm-dashboard__message ([^" ]*)#', page(), $m ) ? $m[1] : '';
};
ck( 'some made and some not is a warning; none made is an error', array( $tint( array( 'created' => 2, 'names' => array( 'Example Elm School' ), 'more' => 0 ) ), $tint( array( 'created' => 0, 'names' => array( 'Example Elm School' ), 'more' => 0 ) ) ), array( 'wpcpm-dashboard__message--warning', 'wpcpm-dashboard__message--error' ) );
$GLOBALS['made'] = array();
ck( 'refused without the nonce, then to a member, then while the site does not keep the record', array(
	has( press( 'handle_create', array( '_wpnonce' => 'bad' ) + (array) $one ), 'nonce:' ),
	has( press( 'handle_create', (array) $one, true, 40 ), 'permission' ),
	( static function () use ( $one ) { $GLOBALS['on_site'] = false; $said = press( 'handle_create', (array) $one ); $GLOBALS['on_site'] = true; return has( $said, 'only once the site keeps' ); } )(),
	$GLOBALS['made'],
), array( true, true, true, array() ) );

echo "\n=== Sending invitations ===\n";

here();
list( $one, $drawn ) = form_with( page( array( 'wpcpm_accounts_show' => 'never' ) ), 'Send invite Rep Two' );
ck( 'one person: no question, sent at once, back on the list', array( has( $drawn, 'data-wpcpm-confirm' ), press( 'handle_invite', (array) $one, false ), $GLOBALS['sent'], said() ), array( false, 'redirect:' . HERE . '&wpcpm_accounts_show=never', array( 102 ), 'Invitation email sent to Rep Two.' ) );
$GLOBALS['send_answer'] = new WP_Error( 'invite-too-soon', 'x' );
press( 'handle_invite', (array) $one );
$soon                   = said();
$GLOBALS['send_answer'] = new WP_Error( 'error', 'x' );
press( 'handle_invite', (array) $one );
ck( 'one not sent says why', array( $soon, said() ), array( 'Nothing was sent: this person was sent an invitation a moment ago.', 'The invitation could not be sent.' ) );
press( 'handle_invite', array( 'person' => '30' ) + (array) $one );
ck( 'an account that is no institution\'s is sent nothing', array( count( $GLOBALS['sent'] ), said() ), array( 3, 'The invitation could not be sent.' ) );
list( $bar, $drawn ) = form_with( page( array( 'wpcpm_accounts_show' => 'never' ) ), 'Send several invitations at once' );
ck( 'several: asked, then queued, and the queue\'s own words said', array( has( $drawn, 'data-wpcpm-confirm="Send an invitation to every selected person? An email cannot be recalled."' ), press( 'handle_invite', array( View::FIELD_PEOPLE => array( '102', '104', 'x' ) ) + $bar ), $GLOBALS['queued'], said() ), array( true, 'redirect:' . HERE . '&wpcpm_accounts_show=never', array( array( array( 102, 104 ), false ) ), 'Queued 2, resend 0.' ) );
list( $bar, $drawn ) = form_with( page( array( 'wpcpm_accounts_show' => 'all' ) ), 'Resend several invitations at once' );
ck( 'from All accounts it is a second invitation, and the question says what that does', array( abs( time() - (int) $bar[ View::FIELD_DRAWN ] ) < 60, has( $drawn, 'data-wpcpm-confirm="Send every selected person a new invitation? The link in their earlier one stops working, and an email cannot be recalled."' ), press( 'handle_invite', array( View::FIELD_PEOPLE => array( '101' ) ) + $bar ), end( $GLOBALS['queued'] ) ), array( true, true, 'redirect:' . HERE . '&wpcpm_accounts_show=all', array( array( 101 ), true ) ) );
said();
press( 'handle_invite', $bar, false );
ck( 'nobody selected says so', said(), 'Select at least one account first.' );
$GLOBALS['queue_answer'] = array( 'invites-busy', array( 'resend' => true ) );
press( 'handle_invite', array( View::FIELD_PEOPLE => array( '101' ) ) + $bar );
ck( 'a busy queue says to press again', said(), 'The queue was busy for a moment and nothing was queued. Press the button again.' );

echo "\n=== Everybody the filters leave, on every page ===\n";

/** The links of the bar over the list: words => the arguments they add to the list's address. */
function links_in( $html ) {
	$bar = preg_match( '#<form [^>]*id="' . View::BAR . '".*?</form>#s', $html, $m ) ? $m[0] : '';
	preg_match_all( '#<a class="wpcpm-ui-pick-bar__link" href="([^"]*)"([^>]*)>(.*?)</a>#', $bar, $m, PREG_SET_ORDER );
	$out = array();
	foreach ( $m as $one ) {
		if ( has( $one[2], 'hidden' ) ) { continue; }
		parse_str( (string) parse_url( html_entity_decode( $one[1], ENT_QUOTES ), PHP_URL_QUERY ), $out[ $one[3] ] );
	}
	return $out;
}
function selected_in( $html ) { return array_map( 'strval', array_keys( boxes( $html ), 'checked', true ) ); }
/** What pressing the bar's button posts: its fields, and the page's ticked boxes but the ones cleared. */
function bar_press( $html, array $cleared = array() ) {
	$field = has( $html, 'name="' . View::FIELD_PEOPLE . '[]"' ) ? View::FIELD_PEOPLE : View::FIELD_SCHOOLS;
	$bar   = preg_match( '#<form [^>]*id="' . View::BAR . '".*?</form>#s', $html, $m ) ? $m[0] : '';
	return array_filter( array( $field => array_values( array_diff( selected_in( $html ), $cleared ) ) ) ) + as_drawn( $bar );
}
/** The page a question's way back leads to, and the question's words. */
function asked_back( $page ) {
	preg_match( '#<a href="([^"]*)">Go back without changing anything</a>#', $page, $m );
	$to = html_entity_decode( $m[1] ?? '', ENT_QUOTES );
	parse_str( (string) parse_url( $to, PHP_URL_QUERY ), $get );
	return array( page( $get ), (string) parse_url( $to, PHP_URL_FRAGMENT ) );
}
/** The world with 45 more schools ready for an account and 45 more accounts, the last 20 of them invited before; 20 rows a page. */
function crowd() {
	here( false );
	for ( $i = 1; $i <= 45; $i++ ) {
		$id                    = sprintf( 'recMANY%010d', $i );
		$name                  = sprintf( 'Example Many %02d', $i );
		$GLOBALS['worklist'][] = waits( $id, $name );
		$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows'][ $id ] = row( $id, $name, 'Confirmed', array( 'contact_email' => "many{$i}@example.test" ) );
		account( 200 + $i, sprintf( 'Rep Many %02d', $i ), S, '2026-10-' . sprintf( '%02d', 1 + $i % 28 ), $i > 25 ? '2026-10-30' : '' );
	}
	WPCPM_Institutions_Index::forget_cached();
}
const SMALL = array( 'wpcpm_accounts_rows' => '20' );
$sets = array( 'missing' => array( 20, 47, 3 ), 'never' => array( 20, 27, 2 ), 'all' => array( 19, 22, 3 ) );
$seen = array();
crowd();
foreach ( $sets as $set => $what ) {
	$list         = page( SMALL + array( 'wpcpm_accounts_show' => $set, 'wpcpm_accounts_sort' => 'all' === $set ? 'invited' : '' ) );
	$links        = links_in( $list );
	$whole        = page( $links[ "Select all {$what[1]} on all {$what[2]} pages" ] ?? array() );
	$seen[ $set ] = array( array_keys( $links ), count( selected_in( $whole ) ), has( plain( $whole ), "{$what[1]} selected, " . ( $what[1] - $what[0] ) . ' of them on other pages To leave one out, clear the box; the others stay selected. Now press' ), array_keys( links_in( $whole ) ), array_diff_key( $links[ "Select all {$what[1]} on all {$what[2]} pages" ] ?? array(), array( 'wpcpm_view' => 1, View::ARG_ALL => 1 ) ) );
}
ck( 'each list with more pages than one has a second link, which works with no script: the list as it stood, everybody selected, the bar counting them and saying where the others are; the page\'s own link then says it leaves them out', $seen, array(
	'missing' => array( array( 'Select all 20 on this page', 'Select all 47 on all 3 pages' ), 20, true, array( 'Select only the 20 on this page', 'Clear selection' ), array() ),
	'never'   => array( array( 'Select all 20 on this page', 'Select all 27 on all 2 pages' ), 20, true, array( 'Select only the 20 on this page', 'Clear selection' ), array( 'wpcpm_accounts_show' => 'never' ) ),
	'all'     => array( array( 'Select all 19 on this page', 'Select all 22 on all 3 pages' ), 19, true, array( 'Select only the 19 on this page', 'Clear selection' ), array( 'wpcpm_accounts_show' => 'all', 'wpcpm_accounts_sort' => 'invited' ) ),
) );
ck( 'a list of one page has none', array_keys( links_in( page( array( 'wpcpm_accounts_rows' => '100' ) ) ) ), array( 'Select all 47 on this page' ) );
ck( 'nor do the contacts, who are added one by one', links_in( page( SMALL + array( 'wpcpm_accounts_show' => 'contact' ) ) ), array() );
$third = page( SMALL + array( 'wpcpm_accounts_page' => '3', 'wpcpm_accounts_sort' => 'account', 'wpcpm_accounts_dir' => 'desc', 'wpcpm_accounts_find' => 'example' ) );
ck( 'the link keeps the filters and the order', array_diff_key( links_in( $third )['Select all 47 on all 3 pages'] ?? array(), array( 'wpcpm_view' => 1 ) ), array( 'wpcpm_accounts_find' => 'example', 'wpcpm_accounts_dir' => 'desc', 'wpcpm_accounts_page' => '3', 'wpcpm_accounts_rows' => '20', View::ARG_ALL => 'every' ) );

crowd();
$whole = page( SMALL + array( View::ARG_ALL => 'every' ) );
$first = selected_in( $whole )[0];
$post  = bar_press( $whole, array( $first ) );
$GLOBALS['worklist'][] = waits( 'recNEWCOMER000001', 'Example Newcomer' );
$asks  = press( 'handle_create', $post, false );
ck( 'with scripts off the site\'s question says how many, and how many of them are on other pages', array( has( $asks, '46 selected, 27 of them on other pages. Create an account for every selected school? Each contact gets an email' ), $GLOBALS['made'] ), array( true, array() ) );
page( SMALL );
list( $kept, $where ) = asked_back( $asks );
ck( 'going back keeps who was selected, the one cleared still cleared, whatever other page was opened meanwhile', array( count( selected_in( $kept ) ), in_array( $first, selected_in( $kept ), true ), has( plain( $kept ), '46 selected, 27 of them on other pages' ), $where ), array( 19, false, true, View::BAR ) );
$again = bar_press( $kept );
press( 'handle_create', $again );
$made = $GLOBALS['made'][0] ?? array();
ck( 'a yes is for the rows selected on every page: the one cleared is not among them, nor a school that came to the list since', array( count( $made ), count( array_unique( $made ) ), in_array( $first, $made, true ), in_array( 'recNEWCOMER000001', $made, true ), $GLOBALS['seconds'] > 0 ), array( 46, 46, false, false, true ) );
$GLOBALS['made'] = array();
said();
press( 'handle_create', array( View::FIELD_OTHERS => 'recMANY0000000009 nope <b> recMANY0000000010x recMANY0000000009' ) + bar_press( page( SMALL ) ) );
ck( 'a posted word that is no school is none, and one named twice is one', $GLOBALS['made'], array( array( 'recMANY0000000009' ) ) );

crowd();
$whole = page( SMALL + array( 'wpcpm_accounts_show' => 'never', View::ARG_ALL => 'every' ) );
$post  = bar_press( $whole, array( '102' ) );
$asks  = press( 'handle_invite', $post, false );
press( 'handle_invite', $post );
ck( 'invitations: the question says how many on every page, and everybody selected is queued', array( has( $asks, '26 selected, 7 of them on other pages. Send an invitation to every selected person? An email cannot be recalled.' ), count( $GLOBALS['queued'][0][0] ?? array() ), in_array( 102, $GLOBALS['queued'][0][0] ?? array(), true ), said() ), array( true, 26, false, 'Queued 26, resend 0.' ) );
ck( 'once they are, the list opens with nobody selected', array( selected_in( page( SMALL + array( 'wpcpm_accounts_show' => 'never', View::ARG_ALL => 'kept' ) ) ) ), array( array() ) );
$GLOBALS['queue_answer'] = array( 'invites-busy', array( 'resend' => false ) );
$end = press( 'handle_invite', $post );
parse_str( (string) parse_url( $end, PHP_URL_QUERY ), $get );
ck( 'a busy queue says to press again, so everybody is still selected', has( plain( page( $get ) ), '26 selected, 7 of them on other pages' ), true );

crowd();
$GLOBALS['made_answer'] = array( 'provisioned', array( 'created' => 40, 'held' => 7, 'left' => array_map( static function ( $i ) { return sprintf( 'recMANY%010d', $i ); }, range( 39, 45 ) ) ) );
$end = press( 'handle_create', bar_press( page( SMALL + array( View::ARG_ALL => 'every' ) ) ) );
parse_str( (string) parse_url( $end, PHP_URL_QUERY ), $get );
foreach ( range( 1, 38 ) as $i ) { unset( $GLOBALS['worklist'][ 4 + $i ] ); }
$html = page( $get );
ck( 'a list too long for one press: what was made is said, and the rest is still selected for the next one', array( has( plain( $html ), '40 accounts were created, each with an invitation queued. 7 selected schools are still to do. They are still selected: press Create accounts again.' ), count( selected_in( $html ) ) ), array( true, 7 ) );
ck( 'and still is when the page is loaded again', count( selected_in( page( $get ) ) ), 7 );

crowd();
$post = bar_press( page( SMALL + array( View::ARG_ALL => 'every' ) ) );
$GLOBALS['during_make'] = static function () use ( $post, &$second ) { $second = array( press( 'handle_create', $post ), count( $GLOBALS['made'] ) ); };
press( 'handle_create', $post );
parse_str( (string) parse_url( $second[0], PHP_URL_QUERY ), $get );
ck( 'the same press from a second tab while the first runs makes nothing, says so, and keeps who was selected', array( $second[1], has( plain( page( $get ) ), '47 selected, 27 of them on other pages' ), isset( $GLOBALS['holding'] ) ? $GLOBALS['holding'] : null ), array( 1, true, array() ) );

crowd();
$post = bar_press( page( SMALL + array( 'wpcpm_accounts_show' => 'all', View::ARG_ALL => 'every' ) ) );
$GLOBALS['umeta'][101]['wpcpm_inst_invited'] = time() + 5;
$asks = press( 'handle_invite', $post, false );
press( 'handle_invite', $post );
ck( 'a second tab sends nobody the invitation the first one sent: whoever got one since the page was opened is left out, and counted', array( has( $asks, '21 selected' ), count( $GLOBALS['queued'][0][0] ?? array() ), in_array( 101, $GLOBALS['queued'][0][0] ?? array( 101 ), true ), said() ), array( true, 21, false, 'Queued 21, resend 1. 1 person was left out: they were sent an invitation after this page was opened.' ) );
foreach ( array_keys( $GLOBALS['users'] ) as $id ) { if ( $id > 100 ) { $GLOBALS['umeta'][ $id ]['wpcpm_inst_invited'] = time() + 5; } }
$GLOBALS['queued'] = array();
press( 'handle_invite', $post );
ck( 'and with everybody sent one since, nothing is', array( $GLOBALS['queued'], said() ), array( array(), 'Nothing was sent: everybody you selected was sent an invitation after this page was opened.' ) );

crowd();
$GLOBALS['worklist'] = array_merge( array_slice( $GLOBALS['worklist'], 0, 5 ), array_map( static function ( $i ) { return waits( sprintf( 'recPAPER%09d', $i ), sprintf( 'Example Paper %02d', $i ), 'no_agreement' ); }, range( 1, 30 ) ) );
$bare = page( SMALL + array( 'wpcpm_accounts_page' => '2' ) );
ck( 'a page with no row to select has the link for every page alone', array_keys( links_in( $bare ) ), array( 'Select all 2 on all 2 pages' ) );
ck( 'and what is selected on another page can be pressed from it', array( has( plain( page( links_in( $bare )['Select all 2 on all 2 pages'] ?? array() ) ), '2 selected, 2 of them on other pages' ) ), array( true ) );

echo "\n=== A run of invitations ===\n";

$GLOBALS['invite_run']      = array( 'total' => 12, 'started' => 1, 'finished' => 0, 'unsent' => 0 );
$GLOBALS['invite_progress'] = array( 'running' => true, 'sent' => 3, 'total' => 12, 'waiting' => 9, 'count' => 'Sending: 3 of 12 sent.', 'detail' => '9 still to go.' );
$html = page();
list( $stop, $drawn ) = form_with( $html, 'Stop and cancel the remaining 9' );
ck( 'while it runs: how far it is, and a Stop that comes back here with its words', array( has( plain( $html ), 'Sending: 3 of 12 sent. 9 still to go. Check again' ), $stop, has( $drawn, 'data-wpcpm-confirm="Stop sending? This cancels every invitation still waiting, not only the ones to people on this list. The ones already sent cannot be recalled."' ) ), array( true, array(
	'_wpnonce'         => 'nonce-' . WPCPM_Mail::ACTION_STOP,
	'_wp_http_referer' => '/institution-dashboard/',
	'action'           => WPCPM_Mail::ACTION_STOP,
	'wpcpm_flash'      => View::FLASH,
), true ) );
WPCPM_Flash::set( View::FLASH, 'invites-stopped' );
unset( $GLOBALS['invite_run'], $GLOBALS['invite_progress'] );
ck( 'and after it', said(), 'Sending stopped. Invitations already sent cannot be recalled.' );
$GLOBALS['invite_run']      = array( 'total' => 12, 'started' => 1, 'finished' => 2, 'unsent' => 2 );
$GLOBALS['invite_progress'] = array( 'sent' => 10, 'total' => 12 );
ck( 'over with some not sent: how many, and what to do', array( has( plain( page() ), 'The last run of invitations is over: 10 of 12 were sent. Anyone it left out is still under Never invited, or can be sent another from All accounts.' ), null !== form_with( page(), 'Hide this' )[0] ), array( true, true ) );
$GLOBALS['invite_run']['unsent'] = 0;
$GLOBALS['invite_run']['finished'] = time() - HOUR_IN_SECONDS;
$GLOBALS['invite_progress'] = array( 'sent' => 12, 'total' => 12 );
ck( 'with the way to who was invited last', 1 === preg_match( '#<a href="([^"]*)">See who was invited last</a>#', page(), $m ) ? html_entity_decode( $m[1] ) : '', 'https://example.test/administrator-dashboard/?wpcpm_view=institution-accounts&wpcpm_accounts_show=all&wpcpm_accounts_sort=invited&wpcpm_accounts_dir=desc' );
ck( 'over with every one sent: when, for a day, and it can be hidden', array( has( plain( page() ), 'All 12 invitations were sent, the last one on ' . WPCPM_Dates::moment( WPCPM_Mail::run()['finished'] ) . '.' ), null !== form_with( page(), 'Hide this' )[0] ), array( true, true ) );
$GLOBALS['invite_run']['finished'] = time() - DAY_IN_SECONDS - 1;
ck( 'a day later there is nothing to say', array( has( plain( page() ), 'invitations were sent' ), form_with( page(), 'Hide this' )[0] ), array( false, null ) );

echo "\n=== Who may, nothing waiting, and the file ===\n";

here();
ck( 'a member is shown nothing', page( array(), 40 ), '' );
ck( 'the view is there only once the site keeps the record', array( View::shown(), ( static function () { $GLOBALS['on_site'] = false; $shown = View::shown(); $GLOBALS['on_site'] = true; return $shown; } )() ), array( true, false ) );
$file   = static function ( array $get ) {
	$GLOBALS['uid'] = 7;
	WPCPM_Institution_Talks_View::forget();
	View::forget();
	$_GET   = $get;
	$matrix = new ReflectionMethod( 'WPCPM_Institution_Accounts_View', 'asked_matrix' );
	$matrix->setAccessible( true );
	$out  = $matrix->invoke( null );
	$_GET = array();
	return $out;
};
ck( 'the file of the schools', array_slice( $file( array() ), 0, 4 ), array(
	array( 'School', 'Country', 'Administrator', 'Contact', 'Account' ),
	array( 'Example Academy', 'Polska', 'Piotr Admin', 'Contact Ready', 'Can be created' ),
	array( 'Example Test College (Test)', 'Polska', '', 'Contact Test', 'Can be created' ),
	array( 'Example Brook College', 'Polska', '', 'Contact Paper', 'No agreement recorded' ),
) );
ck( 'the file of the schools whose contact has none', $file( array( 'wpcpm_accounts_show' => 'contact' ) ), array( array( 'School', 'Country', 'Administrator', 'Contact', 'Accounts' ), array( 'Wyższa Szkoła Górnołąćka', 'Polska', 'Piotr Admin', 'Kontakt Jeden', '3' ) ) );
ck( 'the file of the accounts, with no address', array_slice( $file( array( 'wpcpm_accounts_show' => 'all' ) ), 0, 3 ), array(
	array( 'Name', 'Username', 'School', 'Country', 'Administrator', 'Acts as', 'Member since', 'Invitation sent', 'State' ),
	array( 'Rep One', 'repone', 'Wyższa Szkoła Górnołąćka', 'Polska', 'Piotr Admin', 'Representative', '2026-09-10', '2026-09-11', 'Active, locked today' ),
	array( 'Rep Two', 'reptwo', 'Wyższa Szkoła Górnołąćka', 'Polska', 'Piotr Admin', 'Representative', '2026-09-01', '', 'Active' ),
) );
$send = static function ( $uid, $nonce ) {
	$GLOBALS['uid'] = $uid;
	$_POST          = array( '_wpnonce' => $nonce );
	try { View::handle_csv(); } catch ( Exception $e ) { $_POST = array(); return $e->getMessage(); }
	return 'sent';
};
ck( 'the file is refused without the nonce and to a member', array( has( $send( 7, 'bad' ), 'nonce:' ), has( $send( 40, 'nonce-' . View::ACTION_CSV ), 'permission' ) ), array( true, true ) );
ck( 'the list\'s choices go into the file\'s form', has( page( array( 'wpcpm_accounts_show' => 'all', 'wpcpm_accounts_state' => 'locked' ) ), '<input type="hidden" name="wpcpm_accounts_state" value="locked" />' ), true );
$GLOBALS['worklist'] = array();
$GLOBALS['locked']   = array();
foreach ( array( 101, 102, 103, 104, 105 ) as $id ) { unset( $GLOBALS['users'][ $id ] ); }
ck( 'nothing in any list: each says so in its own words', array( has( plain( page() ), 'Every Confirmed school has an account.' ), has( plain( page( array( 'wpcpm_accounts_show' => 'never' ) ) ), 'Everyone with an account has been invited.' ), has( plain( page( array( 'wpcpm_accounts_show' => 'all' ) ) ), 'No school has an account yet.' ), has( plain( page() ), 'Every Confirmed school has an account. Everyone with an account has been invited.' ) ), array( true, true, true, true ) );

// The old wp-admin address of a search leads to this view by names of its own, so that it loads nothing to send a browser on.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin-redirects.php';
ck( 'the redirects write this view\'s own address names', array( WPCPM_Admin_Redirects::ARG_ACCOUNTS_SHOW, WPCPM_Admin_Redirects::ACCOUNTS_ALL, WPCPM_Admin_Redirects::ARG_ACCOUNTS_FIND ), array( View::ARG_SHOW, View::EVERY, View::ARG_FIND ) );
ck( 'on a site with plain addresses the search brings the dashboard\'s page, or it would open the site\'s home page', wpcpm_test_search_fields( wpcpm_test_on_plain_addresses( static function () { return page( array( 'wpcpm_accounts_show' => 'all' ) ); } ) ), array( 'page_id' => '42', 'wpcpm_view' => 'institution-accounts', 'wpcpm_accounts_show' => 'all' ) );

printf( "\n%s\n", $fails ? "{$fails} FAILED ({$total} checks)" : "ALL PASS ({$total} checks)" );
exit( $fails ? 1 : 0 );
