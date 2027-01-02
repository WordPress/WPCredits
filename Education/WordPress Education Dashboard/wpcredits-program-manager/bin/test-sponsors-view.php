<?php
/**
 * The Administrator Dashboard's list All sponsors (1.123.143), which took the place of three lists of the wp-admin Sponsors
 * screen: its Sponsors, Accounts and Agreements tabs, and the handbook listing.
 *
 * - **The Approved companies come first**, and each other status has its count. A test company is in the lists, marked, and
 *   in no count.
 * - **Every field narrows by what a row says**, so a reader finds what they chose in the rows they get.
 * - **A company without an account says why**, by the rule the press asks (`WPCPM_Sponsors_Bulk::barred()`).
 * - **An address of the old screen** (`WPCPM_Admin_Redirects::SPONSOR_LISTS`) opens the list it means.
 * - **What is under the list is there only while there is one**: accounts that act for no company, accounts locked today,
 *   the cards New interests and Sponsor terms ending (1.123.148), and, while Sponsor tiers is on, the listing for the
 *   handbook.
 * - **No email address is printed.**
 *
 * Several companies at once are held by bin/test-sponsors-bulk.php.
 *
 * Run: php bin/test-sponsors-view.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/stubs/sponsors-world.php';

/** How many applications wait for a decision, as the head reads it. */
class WPCPM_Sponsor_Application {
	public static function pending_count( $limit = 0 ) { return (int) ( $GLOBALS['sponsor_applications'] ?? 0 ); }
}

/** The filter's items: their words with the count, and the one shown. */
function statuses_in( $html ) {
	preg_match_all( '#<a class="wpcpm-ui-filter__item([^"]*)" href="([^"]*)"[^>]*data-wpcpm-filter="([^"]*)">(.*?)</a>#s', $html, $m, PREG_SET_ORDER );
	return array( array_map( static function ( $one ) { return plain( $one[4] ); }, $m ), array_values( array_map( static function ( $one ) { return $one[3]; }, array_filter( $m, static function ( $one ) { return has( $one[1], '--current' ); } ) ) ) );
}
/** A cell of one company's row, by the heading. */
function cell_of( $html, $name, $head ) {
	$at = array_search( $head, heads_in( $html ), true );
	foreach ( rows_in( $html ) as $row ) { if ( 0 === strpos( $row[0], $name ) ) { return $row[ $at ] ?? null; } }
	return null;
}
/** The words of the options of a field. */
function options_in( $html, $name ) { return preg_match( '#<select[^>]*name="' . $name . '"[^>]*>(.*?)</select>#s', $html, $m ) && preg_match_all( '#<option[^>]*>([^<]*)</option>#', $m[1], $o ) ? $o[1] : array(); }
function day_of( $day ) { return WPCPM_Dates::day( strtotime( $day . ' 10:00:00 UTC' ) ); }

echo "=== The head ===\n";

here();
$list = page();
ck( 'the title, and how many companies are Approved and how many of those have no account; no test company among them', array( title_in( $list ), ledes_in( $list ) ), array( 'All sponsors', array( '10 Approved companies; 8 of them have no account.' ) ) );
$GLOBALS['sponsor_applications'] = 3;
ck( 'applications that wait are said there, with the way to where they are decided', array( ledes_in( page() ), has( page(), 'administrator-dashboard/#wpcpm-sponsor-applications">3 applications wait for you.</a>' ) || has( page(), '#wpcpm-sponsor-applications">3 applications wait for you.</a>' ) ), array( array( '10 Approved companies; 8 of them have no account. 3 applications wait for you.' ), true ) );
$GLOBALS['sponsor_applications'] = 1;
ck( 'one application', ledes_in( page() ), array( '10 Approved companies; 8 of them have no account. 1 application waits for you.' ) );
$GLOBALS['sponsor_applications'] = 0;
ck( 'the page\'s own messages are printed under it', has( $list, '<!--messages-->' ), true );
ck( 'Add a sponsor is on top, and opens the form', preg_match( '#<div class="wpcpm-head__actions"><a class="[^"]*" href="([^"]*)"[^>]*>([^<]*)#', $list, $m ) ? array( html_entity_decode( $m[1] ), $m[2] ) : array(), array( HERE . '&wpcpm_sponsors_add=1', 'Add a sponsor' ) );
ck( 'the line over the list: how many companies it shows, the test ones said apart, and what pressing a name does', has( plain( $list ), '10 companies and 1 test company Press a name to open one company, with everything about it.' ), true );
ck( 'one company, and none', array( has( plain( page( array( 'wpcpm_sponsors_show' => 'paused' ) ) ), '1 company Press' ), has( plain( page( array( 'wpcpm_sponsors_show' => 'rejected' ) ) ), 'No company matches.' ), has( plain( page( array( 'wpcpm_sponsors_find' => 'nettle' ) ) ), '1 test company Press' ) ), array( true, true, true ) );

// A search stays inside the status chosen, so an empty one says where the company is.
$elsewhere = static function ( array $asked ) {
	$html = page( $asked );
	preg_match( '#<p class="wpcpm-ui-list__empty">.*?</p>#s', $html, $m );

	return array( trim( plain( $m[0] ?? '' ) ), preg_match( '#<a href="([^"]*)"#', $m[0] ?? '', $l ) ? html_entity_decode( $l[1] ) : '' );
};
ck( 'a company of another status is said, with the way to it: the same search over every status, the other choices kept', array( $elsewhere( array( 'wpcpm_sponsors_find' => 'juniper' ) ), $elsewhere( array( 'wpcpm_sponsors_find' => 'juniper', 'wpcpm_sponsors_account' => 'none' ) ) ), array(
	array( 'No company matches. Searched for "juniper" under Approved. Show 1 under All', HERE . '&wpcpm_sponsors_show=all&wpcpm_sponsors_find=juniper' ),
	array( 'No company matches. Searched for "juniper" under Approved, with Account: No account. Show 1 under All', HERE . '&wpcpm_sponsors_show=all&wpcpm_sponsors_find=juniper&wpcpm_sponsors_account=none' ),
) );
ck( 'nothing is offered when no status has it, and over every status', array( $elsewhere( array( 'wpcpm_sponsors_find' => 'zzz' ) ), $elsewhere( array( 'wpcpm_sponsors_find' => 'zzz', 'wpcpm_sponsors_show' => 'all' ) ) ), array( array( 'No company matches. Searched for "zzz" under Approved. None under All either.', '' ), array( 'No company matches. Searched for "zzz" under All.', '' ) ) );

echo "\n=== The status ===\n";

here();
ck( 'the Approved ones first and by default, then every status with its count, those without one, and all', statuses_in( page() ), array( array( 'Approved 10', 'In review 1', 'Paused 1', 'Not Moving Forward 1', 'Rejected 0', 'No status 1', 'All 14' ), array( 'approved' ) ) );
ck( 'which companies that is', drawn( array() ), array( 'alder', 'birch', 'cedar', 'dogwood', 'elm', 'fir', 'gorse', 'hazel', 'iris', 'olive', 'nettle' ) );
ck( 'each other status, those without one, and all', array( drawn( array( 'wpcpm_sponsors_show' => 'in-review' ) ), drawn( array( 'wpcpm_sponsors_show' => 'paused' ) ), drawn( array( 'wpcpm_sponsors_show' => 'not-moving-forward' ) ), drawn( array( 'wpcpm_sponsors_show' => 'none' ) ), count( drawn( ALL ) ) ), array( array( 'kelp' ), array( 'juniper' ), array( 'larch' ), array( 'maple' ), 15 ) );
ck( 'a status the list does not have shows the Approved ones', array( statuses_in( page( array( 'wpcpm_sponsors_show' => 'lost' ) ) )[1], count( drawn( array( 'wpcpm_sponsors_show' => 'lost' ) ) ) ), array( array( 'approved' ), 11 ) );
ck( 'another status keeps the search and the fields', preg_match( '#href="([^"]*)"[^>]*data-wpcpm-filter="all"#', page( array( 'wpcpm_sponsors_find' => 'example', 'wpcpm_sponsors_account' => 'none' ) ), $m ) ? html_entity_decode( $m[1] ) : '', HERE . '&wpcpm_sponsors_show=all&wpcpm_sponsors_find=example&wpcpm_sponsors_account=none' );
company( 'quince', 'Quince Example', 'On the moon' );
ck( 'a company whose status is none of the five is not lost: it is under No status, and its own word is shown', array( drawn( array( 'wpcpm_sponsors_show' => 'none' ) ), cell_of( page( ALL ), 'Quince', 'Status' ), statuses_in( page() )[0][5] ), array( array( 'maple', 'quince' ), 'On the moon', 'No status 2' ) );

echo "\n=== The row ===\n";

here();
$list = page( ALL );
ck( 'six columns', heads_in( $list ), array( 'Company', 'Status', 'Account', 'Agreement', 'Administrator', 'Missing' ) );
$rows = array_column( rows_in( $list ), null, 0 );
ck( 'a company with everything: who acts for it and when they were invited, the agreement, the Administrator, nothing missing', $rows['Birch Example Plugins'] ?? null, array( 'Birch Example Plugins', 'Approved', 'Example Bea Invited ' . day_of( '2026-09-03' ), 'In force Since ' . day_of( '2026-09-10' ), 'Piotr Admin', 'Nothing' ) );
ck( 'one without an account that can have one, the last document returned, and what is missing', $rows['Alder Example Hosting'] ?? null, array( 'Alder Example Hosting', 'Approved', 'No account Can be created now', 'None The last document was returned', 'Ana Admin', 'Logo' ) );
ck( 'a company that is not moving on needs nothing now', $rows['Larch Example'] ?? null, array( 'Larch Example', 'Not Moving Forward', 'No account Only when Approved', 'None', 'Nobody', 'Not needed now' ) );
ck( 'why each of the others has no account', array_map( static function ( $name ) use ( $list ) { return cell_of( $list, $name, 'Account' ); }, array( 'Dogwood', 'Elm', 'Fir', 'Gorse', 'Hazel', 'Iris', 'Juniper' ) ), array(
	'No account No contact email that can be used',
	'No account The contact email is an Administrator\'s',
	'No account The contact email is a student\'s',
	'No account The contact email is used for an institution',
	'No account The contact email is used for Birch Example Plugins',
	'No account Can be created now',
	'No account Only when Approved',
) );
ck( 'two accounts are both named, each with its invitation', cell_of( $list, 'Olive', 'Account' ), 'Example Ole Never invited Example Oda Invited ' . day_of( '2026-09-10' ) );
ck( 'the agreements: a signed copy on file, a document that waits, one taken out of force', array( cell_of( $list, 'Iris', 'Agreement' ), cell_of( $list, 'Olive', 'Agreement' ), cell_of( $list, 'Juniper', 'Agreement' ) ), array( 'In force Signed copy on file', 'Waiting for review', 'Ended' ) );
ck( 'everything that is missing, in words', cell_of( $list, 'Dogwood', 'Missing' ), 'Contact person, contact email, website, product, logo' );
ck( 'no status is said, not left empty', cell_of( $list, 'Maple', 'Status' ), 'No status' );
ck( 'a test company is marked', cell_of( $list, 'TEST Nettle', 'Company' ), 'TEST Nettle Example Test' );
ck( 'a name opens the company\'s page', has( $list, 'href="' . esc_url( HERE . '&wpcpm_sponsor=' . key_of( 'birch' ) ) . '"' ), true );
WPCPM_Sponsors_Index::patch( key_of( 'birch' ), array( 'manager' => '201' ) );
ck( 'an Administrator who is none now is named so, until somebody chooses another', cell_of( page(), 'Birch', 'Administrator' ), 'Example Bea (not an Administrator now)' );
update_option( WPCPM_Mail::QUEUE_OPTION, array( 206 ) );
ck( 'an invitation that waits in the queue says so', cell_of( page(), 'TEST Nettle', 'Account' ), 'Example Nan Invitation waiting to be sent' );
ck( 'no email address is on the page', 0 === preg_match( '/[a-z0-9.]+@example\.org/i', $list ), true );

echo "\n=== The fields ===\n";

here();
$list = page();
ck( 'four fields beside the status, always in view', preg_match_all( '#<label[^>]*for="wpcpm-sponsors-([a-z]+)"[^>]*>([^<]*)#', $list, $m ) ? array_values( array_diff( $m[2], array( 'Sort by' ) ) ) : array(), array( 'Find a company', 'Account', 'Agreement', 'Administrator' ) );
ck( 'what each offers', array( options_in( $list, 'wpcpm_sponsors_account' ), options_in( $list, 'wpcpm_sponsors_agreement' ), options_in( $list, 'wpcpm_sponsors_admin' ) ), array( array( 'Any', 'No account', 'Never invited', 'Invited' ), array( 'Any', 'None', 'Waiting for review', 'In force', 'Ended' ), array( 'Anyone', 'You', 'Piotr Admin', 'Nobody' ) ) );
$find = static function ( $words ) { return drawn( ALL + array( 'wpcpm_sponsors_find' => $words ) ); };
ck( 'Find: a company\'s name, whatever the letter case and the accents', array( $find( 'PLUGINS' ), $find( 'pługins' ) ), array( array( 'birch' ), array( 'birch' ) ) );
ck( 'its contact person and their address, and its key', array( $find( 'example ada' ), $find( 'jo@example.org' ), $find( key_of( 'larch' ) ) ), array( array( 'alder', 'cedar' ), array( 'juniper' ), array( 'larch' ) ) );
ck( 'its accounts, by name, username and address', array( $find( 'example oda' ), $find( 'login207' ), $find( 'nan@' ) ), array( array( 'olive' ), array( 'olive' ), array( 'nettle' ) ) );
$account = static function ( $choice ) { return drawn( ALL + array( 'wpcpm_sponsors_account' => $choice ) ); };
ck( 'Account: none at all; at least one never invited; at least one invited', array( count( $account( 'none' ) ), array_intersect( $account( 'none' ), array( 'birch', 'olive', 'nettle' ) ), $account( 'never' ), $account( 'sent' ) ), array( 12, array(), array( 'olive', 'nettle' ), array( 'birch', 'olive' ) ) );
$agreement = static function ( $choice ) { return drawn( ALL + array( 'wpcpm_sponsors_agreement' => $choice ) ); };
ck( 'Agreement: waiting, in force, ended, and none, with the one whose last document was returned', array( $agreement( 'waiting' ), $agreement( 'force' ), $agreement( 'ended' ), count( $agreement( 'none' ) ), in_array( 'alder', $agreement( 'none' ), true ) ), array( array( 'olive' ), array( 'birch', 'iris' ), array( 'juniper' ), 11, true ) );
paper( 'birch', WPCPM_Sponsor_Agreement::STATE_SUBMITTED );
ck( 'an agreement in force with a new document waiting is under both, and its row says both', array( $agreement( 'waiting' ), $agreement( 'force' ), cell_of( page(), 'Birch', 'Agreement' ) ), array( array( 'birch', 'olive' ), array( 'birch', 'iris' ), 'In force A new document waits for review' ) );
$admin = static function ( $choice, $uid = 7 ) { return array_map( 'short', array_keys( cans_in( page( ALL + array( 'wpcpm_sponsors_admin' => $choice ), $uid ) ) ) ); };
ck( 'Administrator: one of them, and nobody', array( $admin( '7' ), $admin( '11' ), count( $admin( 'none' ) ) ), array( array( 'alder' ), array( 'birch', 'juniper' ), 12 ) );
ck( 'a choice no field has narrows nothing', count( drawn( ALL + array( 'wpcpm_sponsors_account' => 'sometimes', 'wpcpm_sponsors_agreement' => 'lost', 'wpcpm_sponsors_admin' => '999' ) ) ), 15 );
WPCPM_Sponsors_Index::patch( key_of( 'larch' ), array( 'manager' => '201' ) );
ck( 'somebody who is no Administrator now and has a company still can be chosen', array( options_in( page(), 'wpcpm_sponsors_admin' ), $admin( '201' ) ), array( array( 'Anyone', 'You', 'Example Bea (not an Administrator now)', 'Piotr Admin', 'Nobody' ), array( 'larch' ) ) );
$narrow = page( ALL + array( 'wpcpm_sponsors_find' => 'example', 'wpcpm_sponsors_account' => 'none', 'wpcpm_sponsors_admin' => '7' ) );
ck( 'what is chosen is said, each with a way to take it off', preg_match_all( '#class="wpcpm-ui-chosen__item" href="([^"]*)" aria-label="([^"]*)"#', $narrow, $m ) ? array( $m[2], html_entity_decode( $m[1][1] ) ) : array(), array( array( 'Remove Find a company: example', 'Remove Account: No account', 'Remove Administrator: You' ), HERE . '&wpcpm_sponsors_show=all&wpcpm_sponsors_find=example&wpcpm_sponsors_admin=7' ) );
ck( 'the counts of the statuses stay those of the whole list', statuses_in( $narrow )[0][6], 'All 14' );
ck( 'on a site with plain addresses the search brings the dashboard\'s page', wpcpm_test_search_fields( wpcpm_test_on_plain_addresses( static function () { return page( ALL ); } ) ), array( 'page_id' => '42', 'wpcpm_view' => 'sponsors', 'wpcpm_sponsors_show' => 'all' ) );

echo "\n=== The order and the pages ===\n";

here();
$by = static function ( $sort, $dir = 'asc' ) { return drawn( ALL + array( 'wpcpm_sponsors_sort' => $sort, 'wpcpm_sponsors_dir' => $dir ) ); };
ck( 'every heading sorts but Agreement', sorts_in( page() ), array( 'Company', 'Status', 'Account', 'Administrator', 'Missing' ) );
ck( 'by company, the other way round', array_slice( $by( 'company', 'desc' ), 0, 2 ), array( 'nettle', 'olive' ) );
ck( 'by Administrator, and whoever has none last both ways', array( array_slice( $by( 'administrator' ), 0, 4 ), array_slice( $by( 'administrator', 'desc' ), 0, 3 ) ), array( array( 'alder', 'birch', 'juniper', 'cedar' ), array( 'birch', 'juniper', 'alder' ) ) );
ck( 'by account, by the person\'s name; by the last invitation, the latest first', array( array_slice( $by( 'account' ), 0, 3 ), array_slice( $by( 'invited', 'desc' ), 0, 2 ) ), array( array( 'birch', 'nettle', 'olive' ), array( 'olive', 'birch' ) ) );
ck( 'by how much is missing, and a company that needs nothing now last both ways', array( $by( 'missing' )[0], $by( 'missing', 'desc' )[0], array_slice( $by( 'missing' ), -2 ), array_slice( $by( 'missing', 'desc' ), -2 ) ), array( 'birch', 'dogwood', array( 'juniper', 'larch' ), array( 'juniper', 'larch' ) ) );
for ( $i = 10; $i < 40; $i++ ) { company( 'more' . $i . 'x', 'More Example ' . $i, 'Approved' ); }
$small = page( array( 'wpcpm_sponsors_rows' => (string) WPCPM_List_State::SIZES[0] ) );
ck( 'a page at a time, and how many there are', array( count( rows_in( $small ) ), has( plain( $small ), '1 to ' . WPCPM_List_State::SIZES[0] . ' of 41' ) ), array( WPCPM_List_State::SIZES[0], true ) );

echo "\n=== The addresses other places have ===\n";

here();
ck( 'the old screen\'s lists open what they held', array( drawn( array( 'wpcpm_sponsors_account' => 'none' ) ), drawn( array( 'wpcpm_sponsors_show' => 'all', 'wpcpm_sponsors_account' => 'never' ) ), drawn( array( 'wpcpm_sponsors_show' => 'all', 'wpcpm_sponsors_account' => 'sent' ) ) ), array( array( 'alder', 'cedar', 'dogwood', 'elm', 'fir', 'gorse', 'hazel', 'iris' ), array( 'olive', 'nettle' ), array( 'birch', 'olive' ) ) );
$address = new ReflectionMethod( View::class, 'address' );
if ( PHP_VERSION_ID < 80100 ) { $address->setAccessible( true ); }
ck( 'the list\'s address, with its choices', array( $address->invoke( null, array() ), $address->invoke( null, array( 'show' => 'all', 'account' => 'never' ) ), $address->invoke( null, array( 'agreement' => 'waiting', 'admin' => '7' ) ) ), array( HERE, HERE . '&wpcpm_sponsors_show=all&wpcpm_sponsors_account=never', HERE . '&wpcpm_sponsors_agreement=waiting&wpcpm_sponsors_admin=7' ) );
ck( 'a company, one of its reports and Add a sponsor open the company\'s page in the list\'s place', array( page( array( 'wpcpm_sponsor' => key_of( 'birch' ) ) ), page( array( 'wpcpm_sreport' => '12' ) ), page( array( 'wpcpm_sponsors_add' => '1' ) ) ), array( '<!--company ' . key_of( 'birch' ) . '-->', '<!--company -->', '<!--add-->' ) );
ck( 'nothing is drawn for somebody who does not manage the program', page( array(), 201 ), '' );

echo "\n=== Under the list ===\n";

here();
$under = plain( page() );
ck( 'an account with the role that acts for no company is named, with what to do', has( $under, '1 account has the Sponsor role and acts for no company: Example Zed (login209). To let it act for a company, open the company and attach it there.' ), true );
ck( 'nobody is locked, and Sponsor tiers is off: neither is there', array( has( $under, 'locked' ), has( page(), 'wpcpm-sponsors-listing' ) ), array( false, false ) );
unset( $GLOBALS['users'][209] );
ck( 'no such account: no line', has( plain( page() ), 'the Sponsor role' ), false );
$GLOBALS['locked'] = array( 201, 206 );
ck( 'accounts locked today, and when that ends', has( plain( page() ), '2 accounts are locked for the rest of today: Example Bea (login201), Example Nan (login206). Each asked for more changes than one day allows. The lock lifts by itself on ' . WPCPM_Dates::moment( 1790121600 ) . '.' ), true );
$GLOBALS['tiers'] = true;
$list             = page();
ck( 'while Sponsor tiers is on: the listing for the handbook in a fold, as HTML to copy', array( 1 === preg_match( '#<(section|details)[^>]*id="wpcpm-sponsors-listing"#', $list ), has( $list, esc_textarea( WPCPM_Sponsors_Listing::plain() ) ), has( $list, 'data-wpcpm-copy="#wpcpm-sponsors-listing-html"' ), 1 === preg_match( '#<textarea(?=[^>]* id="wpcpm-sponsors-listing-html")[^>]* readonly="readonly"#', $list ), has( $list, 'class="wpcpm-copy__status" role="status"' ), isset( $GLOBALS['scripts']['enqueued']['wpcpm-copy'] ) ), array( true, true, true, true, true, true ) );
ck( 'the box shows the markup as it is copied: a bracket a sponsor typed is a character reference there too', array( has( $list, 'Sons &amp;#091;audio]&lt;/li&gt;' ), has( $list, 'Sons [audio]' ), has( $list, 'Sons &#091;audio]' ) ), array( true, false, false ) );
ck( 'no new interest and no term that ends soon: neither card is there', array( has( $list, 'id="wpcpm-interests"' ), has( $list, 'id="wpcpm-tiers-ending"' ) ), array( false, false ) );
$GLOBALS['card_interests']    = array( array(), array() );
$GLOBALS['card_tiers_ending'] = array( array() );
$cards                        = page();
preg_match_all( '#locked for the rest|id="wpcpm-interests">2<|id="wpcpm-tiers-ending">1<|id="wpcpm-sponsors-listing"#', $cards, $found );
ck( 'with something in them, both stand under the list and what is wrong with accounts, over the listing, each on the anchor its line on Overview opens', $found[0], array( 'locked for the rest', 'id="wpcpm-interests">2<', 'id="wpcpm-tiers-ending">1<', 'id="wpcpm-sponsors-listing"' ) );
$GLOBALS['card_reads'] = array();
$GLOBALS['frame_rows'] = array( 'interests' => array( array(), array(), array() ), 'tiers_ending' => array() );
preg_match_all( '#id="wpcpm-(?:interests|tiers-ending)">\\d<#', page(), $found );
ck( 'the rows the dashboard has collected are the rows drawn, and neither is read a second time', array( $found[0], $GLOBALS['card_reads'] ), array( array( 'id="wpcpm-interests">3<' ), array() ) );
unset( $GLOBALS['card_interests'], $GLOBALS['card_tiers_ending'], $GLOBALS['frame_rows'] );
ck( 'closed, and at the end', array( has( $list, '<details open' ), strpos( $list, 'wpcpm-sponsors-listing' ) > strpos( $list, 'locked for the rest' ) ), array( false, true ) );

echo "\n=== No company at all ===\n";

here();
$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();
ck( 'says where the first one comes from', has( plain( page() ), 'No sponsors yet. Press Add a sponsor, or approve an application on Overview.' ), true );

echo "\n=== What it reads ===\n";

here();
$GLOBALS['get_posts_calls'] = array();
page( ALL );
ck( 'the companies and their agreements are two reads, however many there are', count( $GLOBALS['get_posts_calls'] ), 2 );

// The sponsors are the site's own records, so nothing asks whether the views may be drawn or their companies changed:
// the views have no switch of their own, and the list has no sentence for companies it may not change.
$words = new ReflectionMethod( 'WPCPM_Sponsors_Bulk_View', 'words' );

if ( PHP_VERSION_ID < 80100 ) {
	$words->setAccessible( true );
}

ck( 'the Sponsors view has no switch to be off by, and the companies no sentence for it',
	array( method_exists( 'WPCPM_Sponsors_View', 'shown' ), array_key_exists( 'off', $words->invoke( null ) ) ),
	array( false, false ) );

printf( "\n%s (%d checks)\n", $fails ? $fails . ' FAILED' : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
