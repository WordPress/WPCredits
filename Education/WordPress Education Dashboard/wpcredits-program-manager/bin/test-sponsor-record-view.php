<?php
/**
 * One company's page on the Administrator Dashboard (`WPCPM_Sponsor_Record_View`, `WPCPM_Sponsor_Record_Form`, 1.123.143).
 *
 * What this pins, over the whole plugin (bin/stubs/sponsor-record-world.php):
 *
 * - The way back: a press on the page comes back to the part it was made on, a part being one of a fixed list and never a
 *   posted address, and its outcome is said there; a press with no part goes where it went.
 * - The six pages a company is split into: the address of each, the one shown marked, the counts from the records, and that
 *   every part a press or a link names is on the page its address opens.
 * - Every part, for a company with everything and for one with nothing, and each press the old screen had for one company:
 *   read off the drawn page, posted as a browser posts it, and followed to the page it comes back to.
 * - The folds of the record: closed, each says what it holds; one that holds a refused or a kept field opens by itself.
 * - A save over somebody else's newer one is refused, with everything typed kept.
 * - A key that is no company's, and a report named without its company.
 * - What is private stays here: the Sponsor Dashboard shows no note, no way back and nothing of this page.
 * - The two forms, the old screen's and this one's, post the same fields with the same values.
 *
 * Run from the plugin root:  php bin/test-sponsor-record-view.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/stubs/sponsor-record-world.php';

$total = 0;
$fails = 0;
function ck( $label, $actual, $expected = true ) {
	global $total, $fails;
	++$total;
	if ( $actual === $expected ) {
		echo "ok   $label\n";
		return;
	}
	++$fails;
	echo "FAIL $label\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . substr( var_export( $actual, true ), 0, 900 ) . "\n";
}
function has( $haystack, $needle ) {
	return false !== strpos( (string) $haystack, (string) $needle );
}
/** The one form of an action on a page, or of the ones whose fields hold these values; null when there is none or more. */
function form( $html, $action, array $holding = array() ) {
	$found = array_values( array_filter( forms( $html, $action ), static function ( $form ) use ( $holding ) { return $holding === array_intersect_assoc( $holding, array_filter( $form['fields'], 'is_string' ) ); } ) );

	return 1 === count( $found ) ? $found[0] : null;
}
/** What the page says it did, inside one part: the words of the message that is that part's own. */
function said( $html, $id ) {
	$x     = dom( part( $html, $id ) );
	$found = $x->query( '//*[@data-wpcpm-card-message]' );

	return 1 === $found->length ? trim( $found->item( 0 )->textContent ) : $found->length . ' messages';
}
/** The page each part of a company stands on, '' for the Overview; the report editor is named by its report, not by a page. */
const PAGE_OF = array( 'sponsor-now' => '', 'sponsor-people' => 'accounts', 'sponsor-record' => 'record', 'sponsor-agreement' => 'agreement', 'sponsor-reports' => 'reports', 'sponsor-offers' => 'offers' );
/** The address of one page of a company. */
function page_url( $key, $page = '' ) {
	return 'https://example.test/administrator-dashboard/?wpcpm_view=sponsors&wpcpm_sponsor=' . $key . ( '' !== $page ? '&wpcpm_sponsor_page=' . $page : '' );
}
/** The page of a company a part stands on, at that part. */
function at( $key, $part, $more = '' ) {
	return page_url( $key, isset( PAGE_OF[ $part ] ) ? PAGE_OF[ $part ] : '' ) . $more . '#wpcpm-' . $part;
}

echo "== The way back ==\n";
empty_site();
$harbor = company( 'Harbor Example' );

/** The fields the way back prints for a part. */
function back_fields( $key, $part, $item = 0 ) {
	ob_start();
	WPCPM_Return::view_field( 'sponsors', $key );
	WPCPM_Return::part_field( $part, $item );

	return hidden_fields_of( (string) ob_get_clean() );
}
/** Where a press with these fields goes back to, and the card it names. */
function way_back( array $fields ) {
	next_request();
	request( array(), $fields );
	$url = WPCPM_Return::url( 'https://example.test/old-screen/' );
	next_request();

	return array( $url, WPCPM_Dashboard_Card::targeted() );
}
$tried = run( static function () use ( $harbor ) { return back_fields( $harbor, 'sponsor-people' ); } );
ck( 'a form on a part names the view, the company and the part', $tried['value'], array( 'wpcpm_return' => 'dashboard', 'wpcpm_return_view' => 'sponsors', 'wpcpm_return_record' => $harbor, 'wpcpm_return_part' => 'sponsor-people' ) );
foreach ( array( 'sponsor-now', 'sponsor-people', 'sponsor-record', 'sponsor-agreement', 'sponsor-reports', 'sponsor-offers' ) as $name ) {
	ck( "a press on $name comes back to it, and its outcome is said there", got( run( static function () use ( $harbor, $name ) { return way_back( back_fields( $harbor, $name ) ); } ), static function ( $out ) { return $out['value']; } ), array( at( $harbor, $name ), 'wpcpm-' . $name ) );
}
ck( 'a press in the report editor comes back to the same report', got( run( static function () use ( $harbor ) { return way_back( back_fields( $harbor, 'sreport-editor', 77 ) ); } ), static function ( $out ) { return $out['value']; } ), array( at( $harbor, 'sreport-editor', '&wpcpm_sreport=77' ), 'wpcpm-sreport-editor' ) );
ck( 'the form that adds a company comes back to itself', got( run( static function () { return way_back( back_fields( '', 'sponsor-add' ) ); } ), static function ( $out ) { return $out['value']; } ), array( 'https://example.test/administrator-dashboard/?wpcpm_view=sponsors&wpcpm_sponsors_add=1#wpcpm-sponsor-add', 'wpcpm-sponsor-add' ) );
ck( 'a part of no list is never printed', got( run( static function () use ( $harbor ) { return back_fields( $harbor, 'https://elsewhere.test/' ); } ), static function ( $out ) { return isset( $out['value']['wpcpm_return_part'] ); } ), false );
ck( 'nor followed when it is posted', way_back( array( 'wpcpm_return' => 'dashboard', 'wpcpm_return_view' => 'sponsors', 'wpcpm_return_record' => $harbor, 'wpcpm_return_part' => '//elsewhere.test' ) ), array( 'https://example.test/administrator-dashboard/?wpcpm_view=sponsors&wpcpm_sponsor=' . $harbor, '' ) );
ck( 'a press with no part goes where it went', way_back( array( 'wpcpm_return' => 'dashboard', 'wpcpm_return_view' => 'sponsors', 'wpcpm_return_record' => $harbor ) ), array( 'https://example.test/administrator-dashboard/?wpcpm_view=sponsors&wpcpm_sponsor=' . $harbor, '' ) );
ck( 'and a part belongs to the Sponsors view alone', way_back( array( 'wpcpm_return' => 'dashboard', 'wpcpm_return_view' => 'students', 'wpcpm_return_part' => 'sponsor-people' ) ), array( 'https://example.test/administrator-dashboard/?wpcpm_view=students', '' ) );
ck( 'the old screen names no part', got( run( static function () { request( array(), array( 'wpcpm_tab' => 'accounts' ) ); return WPCPM_Return::part(); } ), static function ( $out ) { return $out['value']; } ), '' );

/* ---- what the checks below ask of a page ------------------------------------- */

/** One page of a company, the Overview without a page's name. */
function company_page( $key, $page = '', array $more = array() ) {
	return drawn( array( 'wpcpm_sponsor' => $key ) + ( '' !== $page ? array( 'wpcpm_sponsor_page' => $page ) : array() ) + $more );
}
/** The form that saves a company's record. */
function record_form( $key ) {
	return form( company_page( $key, 'record' ), WPCPM_Sponsors::ACTION_EDIT );
}
/** The folds of a page's part, each its title, what its closed line says and whether it is open, in their order. */
function folds_of( $html, $id ) {
	$folds = array();
	$x     = dom( part( $html, $id ) );
	foreach ( $x->query( '//details' ) as $one ) {
		$title  = $x->query( './summary//*[contains(@class,"wpcpm-ui-fold__title")]', $one );
		$second = $x->query( './summary//*[contains(@class,"wpcpm-ui-fold__second")]', $one );
		$folds[ $title->length ? trim( $title->item( 0 )->textContent ) : '?' ] = array( $second->length ? trim( $second->item( 0 )->textContent ) : '', $one->hasAttribute( 'open' ) );
	}

	return $folds;
}
/** The names of the folds that are open. */
function open_folds( $html, $id ) {
	return array_keys( array_filter( folds_of( $html, $id ), static function ( $one ) { return $one[1]; } ) );
}
/** The facts of a page's part, each its label and its words. */
function facts_of( $html, $id ) {
	$facts = array();
	$x     = dom( part( $html, $id ) );
	foreach ( $x->query( '//dl/div' ) as $one ) {
		$facts[ trim( $x->query( './dt', $one )->item( 0 )->textContent ) ] = trim( preg_replace( '/\s+/u', ' ', $x->query( './dd', $one )->item( 0 )->textContent ) );
	}

	return $facts;
}
/** Press one form of a company's page and follow it: where it went, what the part says, and the page drawn there. */
function follow( $form, array $typed = array() ) {
	$to   = press( $form, $typed );
	$html = 0 === strpos( $to, 'https://' ) ? drawn( $to ) : '';
	$at   = (string) parse_url( $to, PHP_URL_FRAGMENT );

	return array( 'to' => $to, 'said' => '' !== $at ? said( $html, $at ) : 'no part', 'html' => $html );
}
/** The ids of the page's parts, in the order they stand. */
function parts_of( $html ) {
	$ids = array();
	foreach ( dom( $html )->query( '//article[starts-with(@id,"wpcpm-s")]' ) as $one ) {
		$ids[] = $one->getAttribute( 'id' );
	}

	return $ids;
}
/** Where a page's link with these words goes, '' for none. */
function goes( $html, $said ) {
	foreach ( dom( $html )->query( '//a' ) as $one ) {
		if ( $said === trim( preg_replace( '/\s+/u', ' ', $one->textContent ) ) ) {
			return $one->getAttribute( 'href' );
		}
	}

	return '';
}
/** One box of a page by its id: its value, or its words for a box of text. */
function box( $html, $id ) {
	$found = dom( $html )->query( '//*[@id="' . $id . '"]' );
	if ( 1 !== $found->length ) {
		return $found->length . ' boxes';
	}

	return 'textarea' === $found->item( 0 )->nodeName ? preg_replace( '/^\n/', '', $found->item( 0 )->textContent ) : $found->item( 0 )->getAttribute( 'value' );
}
/** The form that adds a person to a company. */
function add_form( $html ) {
	return form( $html, WPCPM_Sponsors::ACTION_MEMBERS, array( 'wpcpm_op' => 'add' ) );
}
/** The words that stand under one box. */
function hint_in( $html, $id ) {
	$found = dom( $html )->query( '//*[@id="' . $id . '-hint"]' );

	return $found->length ? trim( $found->item( 0 )->textContent ) : '';
}
/** What is said to be wrong at one box. */
function problem_in( $html, $id ) {
	$found = dom( $html )->query( '//*[@id="' . WPCPM_Form_Errors::problem_id( $id ) . '"]' );

	return $found->length ? trim( $found->item( 0 )->textContent ) : '';
}
/** A term's last day, so many days from now. */
function day_in( $days ) {
	return gmdate( 'Y-m-d', time() + 86400 * $days );
}
/** The six pages by their names in the address, each its words in the row of links and the parts it draws. */
const PAGES = array(
	''          => array( 'Overview', array( 'wpcpm-sponsor-now', 'wpcpm-sponsor-facts' ) ),
	'record'    => array( 'Record', array( 'wpcpm-sponsor-record' ) ),
	'accounts'  => array( 'Accounts', array( 'wpcpm-sponsor-people' ) ),
	'agreement' => array( 'Agreement', array( 'wpcpm-sponsor-agreement' ) ),
	'reports'   => array( 'Reports', array( 'wpcpm-sponsor-reports' ) ),
	'offers'    => array( 'Offers', array( 'wpcpm-sponsor-offers' ) ),
);

echo "\n== What the address opens ==\n";
empty_site();
$bare = company( 'Bare Example', array( 'status' => 'Added' ) );
$html = company_page( $bare );
ck( 'a company opens on its Overview', parts_of( $html ), PAGES[''][1] );
ck( 'under its name', has( words( $html ), 'Bare Example' ) );
ck( 'with its status', has( words( strstr( $html, 'wpcpm-sponsor-now', true ) ), 'Added' ) );
ck( 'and the way back to the list', goes( $html, 'Back to All sponsors' ), 'https://example.test/administrator-dashboard/?wpcpm_view=sponsors' );
ck( 'and its Sponsor Dashboard as the company sees it', goes( $html, 'See the Sponsor Dashboard' ), WPCPM_Sponsors::dashboard_link( $bare ) );
foreach ( array( 'spoNOBODY00000001' => 'a key nobody has', 'https://elsewhere.test/' => 'a value that is no key', 'RECbad' => 'a key in the wrong letters' ) as $key => $what ) {
	$html = company_page( $key );
	ck( "$what is said, with the way back, and no part is drawn", array( has( words( $html ), 'That link names no sponsor on this site.' ), '' !== goes( $html, 'Back to All sponsors' ), parts_of( $html ), has( $html, 'elsewhere.test' ) ), array( true, true, array(), false ) );
}
$mixed = company( 'Mixed Example', array( 'record_id' => 'recEXAMPLEMIXED12' ) );
ck( 'a key that came with the move keeps its capitals', array( has( words( company_page( $mixed ) ), 'Mixed Example' ), has( words( company_page( strtolower( $mixed ) ) ), 'That link names no sponsor on this site.' ) ), array( true, true ) );
ck( 'the list draws no company', parts_of( drawn( array() ) ), array() );

echo "\n== What can be done now ==\n";
/** The words of the Overview's first part. */
function now_words( $key ) {
	return words( part( company_page( $key ), 'wpcpm-sponsor-now' ) );
}
ck( 'a company that is not Approved: why no account and no offer yet, and no such button', array( has( now_words( $bare ), 'Set its status to Approved first' ), forms( part( company_page( $bare ), 'wpcpm-sponsor-now' ) ) ), array( true, array() ) );
$ready = company( 'Ready Example', array( 'contact_email' => 'ada@example.org' ) );
$html  = company_page( $ready );
$make  = form( part( $html, 'wpcpm-sponsor-now' ), WPCPM_Sponsors::ACTION_PROVISION );
ck( 'an Approved one with a contact address: Create account', null !== $make && array( 'Create account' ) === $make['buttons'] );
ck( 'and before the press, who gets an email', has( now_words( $ready ), WPCPM_Mail::mask_address( 'ada@example.org' ) ) && has( now_words( $ready ), 'invitation' ) );
$out = follow( $make );
ck( 'it makes the account and comes back to the same part, which says so', array( $out['to'], $out['said'], count( WPCPM_Sponsor_Members::members_of( $ready ) ) ), array( at( $ready, 'sponsor-now' ), 'The account was created and its invitation queued.', 1 ) );
ck( 'and is offered no second time', form( $out['html'], WPCPM_Sponsors::ACTION_PROVISION ), null );
$no_mail = company( 'Silent Example' );
ck( 'one with no contact address: why, and a link to its box on the record', array( has( now_words( $no_mail ), 'has no contact address' ), form( company_page( $no_mail ), WPCPM_Sponsors::ACTION_PROVISION ), goes( company_page( $no_mail ), 'Add a contact address' ) ), array( true, null, page_url( $no_mail, 'record' ) . '#wpcpm-record-contact-email' ) );
$admins = company( 'Office Example', array( 'contact_email' => 'olga@example.org' ) );
ck( 'one whose address is an Administrator\'s: why', array( has( now_words( $admins ), 'belongs to an Administrator' ), form( company_page( $admins ), WPCPM_Sponsors::ACTION_PROVISION ) ), array( true, null ) );
person( 12, 'Known Example', array(), 'known@example.org' );
$known = company( 'Known Company Example', array( 'contact_email' => 'known@example.org' ) );
ck( 'one whose address already has an account: the press attaches it, and the page says so before', has( now_words( $known ), 'already uses' ) );
$out = follow( form( company_page( $known ), WPCPM_Sponsors::ACTION_PROVISION ) );
ck( 'and does', array( $out['said'], array_values( array_map( static function ( $one ) { return (int) $one->ID; }, WPCPM_Sponsor_Members::members_of( $known ) ) ) ), array( 'An account with that address already existed and now acts for the sponsor.', array( 12 ) ) );
ck( 'an agreement: nothing on file, and a link to the part that records one', array( has( now_words( $ready ), 'No agreement' ), goes( part( company_page( $ready ), 'wpcpm-sponsor-now' ), 'Record an agreement' ) ), array( true, at( $ready, 'sponsor-agreement' ) ) );
ck( 'an offer: a link to write one on the Sponsor Dashboard as the company', goes( part( company_page( $ready ), 'wpcpm-sponsor-now' ), 'Write an offer' ), WPCPM_Sponsors_Dashboard::card_url( 'offers', $ready, WPCPM_Sponsor_Offers::NEW_ID ) );

echo "\n== Its people ==\n";
empty_site();
$alone = company( 'Alone Example', array( 'contact_email' => 'alone@example.org' ) );
$html  = company_page( $alone, 'accounts' );
$add   = add_form( $html );
ck( 'no account yet: its page has the one form for everybody, and no second Create account', array( null !== $add ? $add['buttons'] : null, form( $html, WPCPM_Sponsors::ACTION_PROVISION ), has( words( part( $html, 'wpcpm-sponsor-people' ) ), 'No account yet.' ) ), array( array( 'Add this person' ), null, true ) );
ck( 'filled in with the contact address of the record, which the page says, and with the first offer the account brings', array( box( $html, 'wpcpm-person-name' ), box( $html, 'wpcpm-person-email' ), has( words( $html ), 'The contact address from the record is filled in below.' ), has( words( $html ), 'The first account brings a first offer, as a draft.' ) ), array( '', 'alone@example.org', true, true ) );
$out = follow( $add, array( 'wpcpm_person_name' => 'Ola Example' ) );
ck( 'it makes the account, says so there, and the first offer stands as a draft, as after Create account', array( $out['to'], $out['said'], count( WPCPM_Sponsor_Members::members_of( $alone ) ), count( WPCPM_Sponsor_Offers::offers_of( $alone ) ) ), array( at( $alone, 'sponsor-people' ), 'An account was made for Ola Example, and the invitation was emailed.', 1, 1 ) );
ck( 'and the next form is empty, with no word about a first account', array( box( $out['html'], 'wpcpm-person-name' ), box( $out['html'], 'wpcpm-person-email' ), has( words( $out['html'] ), 'filled in below' ), has( words( $out['html'] ), 'first offer' ) ), array( '', '', false, false ) );
$both = company( 'Both Example', array( 'contact_email' => 'both@example.org', 'contact_person' => 'Bo "B" Example' ) );
$html = company_page( $both, 'accounts' );
ck( 'a record with a contact person fills in the name too', array( box( $html, 'wpcpm-person-name' ), box( $html, 'wpcpm-person-email' ), has( words( $html ), 'The contact person and the contact address from the record are filled in below.' ) ), array( 'Bo "B" Example', 'both@example.org', true ) );
$office = company( 'Office Two Example', array( 'contact_email' => 'olga@example.org', 'contact_person' => 'Olga Example' ) );
$html   = company_page( $office, 'accounts' );
ck( 'an Administrator\'s address is not filled in, since it cannot be added', array( box( $html, 'wpcpm-person-name' ), box( $html, 'wpcpm-person-email' ), has( words( $html ), 'filled in below' ) ), array( '', '', false ) );
$bare_one = company( 'No Address Example', array( 'contact_person' => 'Nobody Example' ) );
$html     = company_page( $bare_one, 'accounts' );
ck( 'nor anything from a record with no address', array( box( $html, 'wpcpm-person-name' ), box( $html, 'wpcpm-person-email' ), null !== add_form( $html ), has( words( $html ), 'filled in below' ) ), array( '', '', true, false ) );
$waits = company( 'Waiting Example', array( 'status' => 'Added' ) );
$lead  = page_url( $waits, 'record' ) . '#wpcpm-record-status';
ck( 'a company that is not Approved: its Accounts, its Reports and its Offers say why and lead to its status', array( goes( company_page( $waits, 'accounts' ), 'Change the status' ), goes( company_page( $waits, 'reports' ), 'Change the status' ), goes( company_page( $waits, 'offers' ), 'Change the status' ) ), array( $lead, $lead, $lead ) );
empty_site();
$harbor = company( 'Harbor Example', array( 'contact_email' => 'harbor@example.org' ) );
$people = part( company_page( $harbor, 'accounts' ), 'wpcpm-sponsor-people' );
ck( 'nobody yet, in words', has( words( $people ), 'No account yet.' ) );
ck( 'and posting does not count nobody', array( has( words( $people ), 'so nobody can write a post' ), has( words( $people ), '0 accounts' ) ), array( true, false ) );
$add = add_form( $people );
ck( 'one form for everybody: a name, an address and Add this person, and no Attach account', array( null !== $add ? $add['buttons'] : null, rows_of( company_page( $harbor, 'accounts' ), 'wpcpm-sponsor-people' ), has( words( $people ), 'Attach' ) ), array( array( 'Add this person' ), array( array( 'person_name', 'person_email' ) ), false ) );
ck( 'what will happen is said before the press, for an address with an account and for one without', has( words( $people ), 'If the address has an account, the person joins this company and the account keeps its name. They are emailed an invitation only if they never had one. If the address has none, the site makes the account and emails an invitation with a link to set a password.' ) );
ck( 'the name is not asked for before the press, since an account that exists keeps its own', array( dom( $people )->query( '//*[@id="wpcpm-person-name"][@required]' )->length, dom( $people )->query( '//*[@id="wpcpm-person-email"][@required]' )->length, hint_in( $people, 'wpcpm-person-name' ) ), array( 0, 1, 'For a new account only.' ) );

/** What a press of the form came to: the sentence at the part, what is marked at each box, and what each box holds. */
function added( $form, $name, $email ) {
	$before = array( count( $GLOBALS['users'] ), count( $GLOBALS['mails'] ) );
	$out    = follow( $form, array( 'wpcpm_person_name' => $name, 'wpcpm_person_email' => $email ) );

	return array(
		'said'     => $out['said'],
		'marked'   => array_filter( array( 'name' => problem_in( $out['html'], 'wpcpm-person-name' ), 'email' => problem_in( $out['html'], 'wpcpm-person-email' ) ) ),
		'kept'     => array( box( $out['html'], 'wpcpm-person-name' ), box( $out['html'], 'wpcpm-person-email' ) ),
		'accounts' => count( $GLOBALS['users'] ) - $before[0],
		'mails'    => count( $GLOBALS['mails'] ) - $before[1],
		'html'     => $out['html'],
		'to'       => $out['to'],
	);
}
/** The same, without the page and its address. */
function outcome_of( array $one ) {
	return array_diff_key( $one, array( 'html' => 1, 'to' => 1 ) );
}
/** A press refused at one box. */
function marked_at( $box, $problem, $name, $email ) {
	return array( 'said' => 'Nobody was added. The box marked below needs a change.', 'marked' => array( $box => $problem ), 'kept' => array( $name, $email ), 'accounts' => 0, 'mails' => 0 );
}
$not_one = 'This does not read as an email address. Check it for a space or a missing part.';
foreach ( array( 'no body@example.test', 'nobody', 'robin;x@example.org' ) as $typed ) {
	ck( "\"$typed\" is no address: nobody is added, nothing else is made of it, and the typing stays", outcome_of( added( $add, 'Robin Example', $typed ) ), marked_at( 'email', $not_one, 'Robin Example', $typed ) );
}
ck( 'an address with an "&" is one an account cannot hold: nobody is added, the page says why, and the typing stays', outcome_of( added( $add, 'Robin Example', 'a&b@example.org' ) ), marked_at( 'email', 'An account cannot hold an address with "&". Type another address.', 'Robin Example', 'a&b@example.org' ) );
ck( 'an empty address is asked for', outcome_of( added( $add, 'Robin Example', '  ' ) )['marked'], array( 'email' => 'Type the person\'s email address.' ) );
ck( 'an address with no account and no name: the name is asked for, and why', outcome_of( added( $add, ' ', 'robin@example.org' ) ), marked_at( 'name', 'This address has no account yet. Type the name for the new one.', ' ', 'robin@example.org' ) );
ck( 'a name the site would take words from is refused', outcome_of( added( $add, 'Robin <b>Example', 'robin@example.org' ) )['marked'], array( 'name' => 'WordPress would remove part of this name. Put a space after each "<" and after each "%", or leave them out.' ) );
ck( 'and one that is too long', outcome_of( added( $add, str_repeat( 'r', 201 ), 'robin@example.org' ) )['marked'], array( 'name' => 'This name is longer than 200 characters. Shorten it.' ) );
ck( 'what was typed is gone on the next visit', array( box( company_page( $harbor, 'accounts' ), 'wpcpm-person-name' ), box( company_page( $harbor, 'accounts' ), 'wpcpm-person-email' ) ), array( '', 'harbor@example.org' ) );

$GLOBALS['during_send'] = static function () { $GLOBALS['turn_while_sending'] = WPCPM_Lock::take( WPCPM_Sponsor_Person::LOCK . md5( 'robin@example.org' ), 60 ); };
$robin = added( $add, 'Robin Example', 'robin@example.org' );
$made  = get_user_by( 'email', 'robin@example.org' );
ck( 'an address with no account: the account is made and the invitation sent, and the answer says so', outcome_of( $robin ), array( 'said' => 'An account was made for Robin Example, and the invitation was emailed.', 'marked' => array(), 'kept' => array( '', '' ), 'accounts' => 1, 'mails' => 1 ) );
ck( 'the address is held until the invitation is out, so a second press at that moment cannot make or send another, and is let go after', array( $GLOBALS['turn_while_sending'] ?? 'never sent', WPCPM_Lock::until( WPCPM_Sponsor_Person::LOCK . md5( 'robin@example.org' ) ) ), array( '', 0 ) );
ck( 'it comes back to the part, where the person is in the list', array( $robin['to'], has( words( part( $robin['html'], 'wpcpm-sponsor-people' ) ), 'robin@example.org' ) ), array( at( $harbor, 'sponsor-people' ), true ) );
ck( 'the account holds the name and the Sponsor role and acts for the company, whose record says it has one', array( $made->display_name, $made->roles, WPCPM_Sponsor_Members::sponsor_of( $made ), (bool) WPCPM_Sponsors_Index::row( $harbor )['dashboard_account'] ), array( 'Robin Example', array( WPCPM_Roles::ROLE_SPONSOR ), $harbor, true ) );
ck( 'the history has a row for the account and one for the person who joined', array_count_values( array_column( WPCPM_Institution_Audit::entries_for_sponsor( $harbor ), 'kind' ) ), array( WPCPM_Sponsors::LOG_PROVISIONED => 1, WPCPM_Sponsor_Members::KIND_MEMBER_ADDED => 1 ) );
ck( 'the press sent twice makes one account, sends one email and gives the same answer', outcome_of( added( $add, 'Robin Example', 'robin@example.org' ) ), array( 'said' => $robin['said'], 'marked' => array(), 'kept' => array( '', '' ), 'accounts' => 0, 'mails' => 0 ) );
$GLOBALS['transient'] = array();
ck( 'the same address some minutes later: nothing changes, and that is said', outcome_of( added( $add, 'Another Name', 'robin@example.org' ) ), array( 'said' => 'Robin Example acts for this company already, so nothing was changed.', 'marked' => array(), 'kept' => array( '', '' ), 'accounts' => 0, 'mails' => 0 ) );
$turn = WPCPM_Lock::take( WPCPM_Sponsor_Person::LOCK . md5( 'sam@example.org' ), 60 );
ck( 'two presses at one moment: the one that has to wait too long adds nobody, and says so', outcome_of( added( $add, 'Sam Example', 'Sam@example.org' ) ), array( 'said' => 'This press changed nothing, because the same address was being added at that moment. Look for the person in the list. If they are not in it, press again.', 'marked' => array(), 'kept' => array( 'Sam Example', 'Sam@example.org' ), 'accounts' => 0, 'mails' => 0 ) );
WPCPM_Lock::release( WPCPM_Sponsor_Person::LOCK . md5( 'sam@example.org' ), $turn );
$GLOBALS['mail_fails'] = true;
$sam                   = added( $add, 'Sam Example', 'sam@example.org' );
ck( 'an invitation that could not be sent is said, with the way to send it again', array( $sam['said'], $sam['accounts'] ), array( 'An account was made for Sam Example, but the invitation could not be sent. Press Send invite beside the name to try again.', 1 ) );
$again = array_values( array_filter( forms( part( $sam['html'], 'wpcpm-sponsor-people' ), WPCPM_Sponsors::ACTION_INVITE ), static function ( $one ) { return array( 'Send invite Sam Example' ) === $one['buttons']; } ) );
ck( 'and that button is there and sends it', array( count( $again ), has( follow( isset( $again[0] ) ? $again[0] : null )['said'], 'Sam Example' ), count( $GLOBALS['mails'] ) ), array( 1, true, 3 ) );

person( 10, 'Ada Example', array(), 'ada@example.org' );
$ada = added( $add, 'Somebody Else', 'ada@example.org' );
ck( 'an account that exists joins and keeps its name, and is sent the invitation it never had', array( outcome_of( $ada ), get_user_by( 'email', 'ada@example.org' )->display_name ), array( array( 'said' => 'Ada Example had an account already, and it now acts for this company. The invitation was emailed.', 'marked' => array(), 'kept' => array( '', '' ), 'accounts' => 0, 'mails' => 1 ), 'Ada Example' ) );
person( 20, 'Mia Example', array( WPCPM_Roles::ROLE_MENTOR ), 'mia@example.org' );
update_user_meta( 20, WPCPM_Mail::STAMPS[ WPCPM_Roles::ROLE_MENTOR ], time() - 86400 );
ck( 'a mentor may act for a company too, as today, and one who had an invitation is not emailed again', outcome_of( added( $add, '', 'mia@example.org' ) ), array( 'said' => 'Mia Example had an account already, and it now acts for this company. An invitation was sent before, so no email went out now.', 'marked' => array(), 'kept' => array( '', '' ), 'accounts' => 0, 'mails' => 0 ) );
person( 21, 'Wim Example', array(), 'wim@example.org' );
WPCPM_Mail::queue_invites( array( 21 ) );
ck( 'nor is one whose invitation waits in the queue', outcome_of( added( $add, '', 'wim@example.org' ) ), array( 'said' => 'Wim Example had an account already, and it now acts for this company. The invitation is waiting to be sent.', 'marked' => array(), 'kept' => array( '', '' ), 'accounts' => 0, 'mails' => 0 ) );
WPCPM_Mail::clear_queue( true );
person( 22, 'Hal Example', array(), 'hal@example.org' );
update_user_meta( 22, WPCPM_Mentor_Provision::USER_INVITE_HELD, 1 );
ck( 'nor one whose invitation is on hold, which says what to check', array( WPCPM_Mail::is_held( 22 ), outcome_of( added( $add, '', 'hal@example.org' ) ) ), array( true, array( 'said' => 'Hal Example had an account already, and it now acts for this company. The invitation is on hold: check that the account is this person\'s, then press Send invite beside the name.', 'marked' => array(), 'kept' => array( '', '' ), 'accounts' => 0, 'mails' => 0 ) ) );

$elsewhere = company( 'Elsewhere Example' );
person( 23, 'Eli Example', array(), 'eli@example.org' );
WPCPM_Sponsor_Members::attach( 23, $elsewhere, WPCPM_Sponsor_Members::HOW_MANAGER, 1 );
person( 24, 'Stu Example', array( WPCPM_Roles::ROLE_STUDENT ), 'stu@example.org' );
update_user_meta( 24, WPCPM_Students_Sync::META_RECORD_ID, 'recSTUDENTEXAMPLE' );
person( 25, 'Ina Example', array( WPCPM_Roles::ROLE_INSTITUTION ), 'ina@example.org' );
update_user_meta( 25, WPCPM_Institution_Members::META_RECORD_ID, 'recSCHOOLEXAMPLE1' );
update_user_meta( 25, WPCPM_Institution_Members::META_ACTIVE, 1 );
foreach ( array( 'ina@example.org' => 'That account acts for an institution. One person cannot act for a school and for a company that sells to its students.', 'olga@example.org' => 'An administrator already manages every sponsor and is not attached to one.', 'eli@example.org' => 'That account already acts for another sponsor. Remove it there first.', 'stu@example.org' => 'That account belongs to a student. A student cannot represent a sponsor while in the program.' ) as $typed => $why ) {
	ck( "$typed is refused as today, with the reason, and the typing stays", outcome_of( added( $add, 'Typed Example', $typed ) ), array( 'said' => 'That account cannot act for this sponsor: ' . $why, 'marked' => array(), 'kept' => array( 'Typed Example', $typed ), 'accounts' => 0, 'mails' => 0 ) );
}
WPCPM_Sponsors_Index::patch( $harbor, array( 'status' => 'Paused' ) );
ck( 'a page left open while the company stopped being Approved adds nobody', array_slice( outcome_of( added( $add, 'Late Example', 'late@example.org' ) ), 3 ) + array( 'there' => get_user_by( 'email', 'late@example.org' ) ), array( 'accounts' => 0, 'mails' => 0, 'there' => false ) );
WPCPM_Sponsors_Index::patch( $harbor, array( 'status' => 'Approved' ) );
$GLOBALS['uid'] = 23;
ck( 'nobody but an Administrator adds a person', array( 0 === strpos( (string) press( $add, array( 'wpcpm_person_name' => 'Late Example', 'wpcpm_person_email' => 'late@example.org' ) ), 'died ' ), get_user_by( 'email', 'late@example.org' ) ), array( true, false ) );
$GLOBALS['uid'] = 1;
ck( 'an address it was typed for is in no address bar: every press comes back without it', has( $robin['to'] . $ada['to'], '%40' ) || has( $robin['to'] . $ada['to'], '@' ), false );

empty_site();
$harbor = company( 'Harbor Example', array( 'contact_email' => 'harbor@example.org' ) );
person( 10, 'Ada Example', array(), 'ada@example.org' );
WPCPM_Sponsor_Members::attach( 10, $harbor, 'manager', 1 );
person( 11, 'Bea Example', array(), 'bea@example.org' );
WPCPM_Sponsor_Members::attach( 11, $harbor, 'manager', 1 );
$html   = company_page( $harbor, 'accounts' );
$invite = form( $html, WPCPM_Sponsors::ACTION_INVITE );
$forms  = forms( part( $html, 'wpcpm-sponsor-people' ), WPCPM_Sponsors::ACTION_INVITE );
ck( 'each account never invited has Send invite', array_map( static function ( $one ) { return $one['buttons']; }, $forms ), array( array( 'Send invite Ada Example' ), array( 'Send invite Bea Example' ) ) );
ck( 'which asks first', isset( $forms[0] ) && '' !== $forms[0]['asks'] );
$before = count( $GLOBALS['mails'] );
$out    = follow( isset( $forms[0] ) ? $forms[0] : null );
ck( 'it sends one email and names the person', array( $out['to'], count( $GLOBALS['mails'] ) - $before, has( $out['said'], 'Ada Example' ) ), array( at( $harbor, 'sponsor-people' ), 1, true ) );
$forms = forms( part( $out['html'], 'wpcpm-sponsor-people' ), WPCPM_Sponsors::ACTION_INVITE );
ck( 'and the next one is Resend invite', isset( $forms[0] ) ? $forms[0]['buttons'] : null, array( 'Resend invite Ada Example' ) );
$out = follow( isset( $forms[0] ) ? $forms[0] : null );
ck( 'pressed again at once, nothing more is sent, and the page says why', array( count( $GLOBALS['mails'] ) - $before, '' !== $out['said'] && ! has( $out['said'], 'messages' ) ), array( 1, true ) );
$remove = form( $html, WPCPM_Sponsors::ACTION_MEMBERS, array( 'wpcpm_op' => 'detach', 'wpcpm_user' => '11' ) );
ck( 'Remove asks, with the person\'s and the company\'s names', null !== $remove && has( $remove['asks'], 'Remove Bea Example' ) && has( $remove['asks'], 'Harbor Example' ) );
$out = follow( $remove );
ck( 'and takes the account off, there', array( $out['to'], $out['said'], count( WPCPM_Sponsor_Members::members_of( $harbor ) ) ), array( at( $harbor, 'sponsor-people' ), 'The account no longer acts for the sponsor.', 1 ) );
$post = form( $out['html'], WPCPM_Sponsor_Posts::ACTION_FLAGS );
ck( 'posting is on, and can be turned off', array( null !== $post ? $post['buttons'] : null, has( words( part( $out['html'], 'wpcpm-sponsor-people' ) ), 'Posting is on' ) ), array( array( 'Turn posting off' ), true ) );
$out = follow( $post );
ck( 'it is, there', array( $out['to'], $out['said'], WPCPM_Sponsor_Posts::posting_enabled( $harbor ) ), array( at( $harbor, 'sponsor-people' ), 'Posting is off for this sponsor: its accounts can no longer write posts.', false ) );
ck( 'and on again', array( follow( form( $out['html'], WPCPM_Sponsor_Posts::ACTION_FLAGS ) )['said'], WPCPM_Sponsor_Posts::posting_enabled( $harbor ) ), array( 'Posting is on for this sponsor: its accounts can write posts and submit them for review.', true ) );
$words  = now_words( $harbor );
WPCPM_Sponsors_Index::patch( $harbor, array( 'status' => 'Paused' ) );
ck( 'adding another person is named only while it is Approved', array( has( $words, 'Add another person' ), has( now_words( $harbor ), 'Add another person' ), has( now_words( $harbor ), 'last seen, under Accounts' ) ), array( true, false, true ) );
WPCPM_Sponsors_Index::patch( $harbor, array( 'status' => 'Approved' ) );
$paused = company( 'Paused Example', array( 'status' => 'Added' ) );
ck( 'a company that is not Approved: no form and no posting, and why', array( form( company_page( $paused, 'accounts' ), WPCPM_Sponsors::ACTION_MEMBERS ), form( company_page( $paused, 'accounts' ), WPCPM_Sponsor_Posts::ACTION_FLAGS ), has( words( part( company_page( $paused, 'accounts' ), 'wpcpm-sponsor-people' ) ), 'This sponsor is not Approved, so nobody can be added to it and its posting cannot be switched.' ) ), array( null, null, true ) );

echo "\n== Its record ==\n";
$full = array(
	'contact_person'  => 'Ada "Harbor" Example',
	'contact_email'   => 'harbor@example.org',
	'website'         => 'https://harbor.example.org/?a=1&b=2',
	'support'         => array( WPCPM_Sponsor_Interests::CHOICES[0] ),
	'tier'            => 'champion',
	'tier_until'      => day_in( 90 ),
	'funded_line'     => 'The stipends of 2 mentors & more',
	'notes'           => "PRIVATE-NOTE one\ntwo <b> &amp; 50% off",
	'interests'       => "2026-10-01: Mentors. An older line\n2026-11-02: Events. A newer line",
	'event_allowance' => array( 'until' => day_in( 90 ), 'extra' => 2 ),
);
$known  = company( 'Full & Whole Example', $full );
/** The old screen's Edit form of a company. */
function old_form( $key ) {
	next_request();
	request( array( 'page' => 'wpcpm-sponsors', 'tab' => 'sponsors', 'edit' => $key ) );
	$out = run(
		static function () {
			$draw = new ReflectionMethod( 'WPCPM_Sponsors', 'render_edit' );
			if ( PHP_VERSION_ID < 80100 ) {
				$draw->setAccessible( true );
			}
			ob_start();
			$draw->invoke( new WPCPM_Sponsors(), WPCPM_Sponsors_Index::rows() );

			return (string) ob_get_clean();
		}
	);

	return form( (string) $out['value'], WPCPM_Sponsors::ACTION_EDIT );
}
/** What a form posts, but for where it goes back to and the referer. */
function posts( $form ) {
	if ( ! is_array( $form ) ) {
		return 'no such form';
	}
	$fields = array_diff_key( $form['fields'], array_flip( array( '_wp_http_referer', 'wpcpm_tab', 'wpcpm_return', 'wpcpm_return_view', 'wpcpm_return_record', 'wpcpm_return_part' ) ) );
	ksort( $fields );

	return $fields;
}
$html = company_page( $known, 'record' );
$edit = form( $html, WPCPM_Sponsors::ACTION_EDIT );
ck( 'the form posts what the old screen\'s posts, field for field', posts( $edit ), posts( old_form( $known ) ) );
$out = follow( $edit );
ck( 'saved untouched, nothing changes, and it comes back to the record', array( $out['to'], $out['said'] ), array( at( $known, 'sponsor-record' ), 'Nothing changed, so nothing was saved.' ) );
$out = follow( record_form( $known ), array( 'wpcpm_name' => 'Renamed Example', 'wpcpm_notes' => 'PRIVATE-NOTE three' ) );
ck( 'a change is saved', array( $out['said'], WPCPM_Sponsors_Index::row( $known )['name'], has( words( $out['html'] ), 'Renamed Example' ), box( $out['html'], 'wpcpm-record-notes' ) ), array( 'The sponsor was saved.', 'Renamed Example', true, 'PRIVATE-NOTE three' ) );
ck( 'the notes say who sees them', has( words( part( $out['html'], 'wpcpm-sponsor-record' ) ), 'Only Administrators see them' ) );
$held = form( $out['html'], WPCPM_Sponsors::ACTION_EDIT );
WPCPM_Sponsors_Index::patch( $known, array( 'contact_person' => 'Somebody Else Example', 'modified' => (string) ( time() + 5 ), 'modified_by' => '2' ) );
WPCPM_Sponsors_Index::forget();
$out = follow( $held, array( 'wpcpm_name' => 'Typed "over" <it> Example', 'wpcpm_notes' => "\nKept &amp; whole\n", 'wpcpm_support' => array( '', WPCPM_Sponsor_Interests::CHOICES[1] ), 'wpcpm_tier' => 'backer' ) );
ck( 'a save over somebody else\'s newer one is refused there, and nothing is written', array( $out['to'], has( $out['said'], 'Piotr Example' ), WPCPM_Sponsors_Index::row( $known )['name'], WPCPM_Sponsors_Index::row( $known )['contact_person'] ), array( at( $known, 'sponsor-record' ), true, 'Renamed Example', 'Somebody Else Example' ) );
$again = form( $out['html'], WPCPM_Sponsors::ACTION_EDIT );
ck( 'with everything typed kept', null === $again ? null : array_intersect_key( $again['fields'], array_flip( array( 'wpcpm_name', 'wpcpm_notes', 'wpcpm_support', 'wpcpm_tier' ) ) ), array( 'wpcpm_name' => 'Typed "over" <it> Example', 'wpcpm_support' => array( '', WPCPM_Sponsor_Interests::CHOICES[1] ), 'wpcpm_tier' => 'backer', 'wpcpm_notes' => "\nKept &amp; whole\n" ) );
$out = follow( record_form( $known ), array( 'wpcpm_name' => '', 'wpcpm_website' => 'not a site at all', 'wpcpm_funded_line' => 'Kept too' ) );
ck( 'a save with a box to correct is refused there', array( $out['to'], $out['said'] ), array( at( $known, 'sponsor-record' ), 'Nothing was saved. The fields marked below need a change.' ) );
$record = part( $out['html'], 'wpcpm-sponsor-record' );
ck( 'each refused box is marked, and linked from the summary', array( substr_count( $record, 'aria-invalid="true"' ) >= 1, has( $record, 'href="#wpcpm-record-name"' ), box( $out['html'], 'wpcpm-record-funded-line' ) ), array( true, true, 'Kept too' ) );
ck( 'the read only lines: key and listing handle', has( words( $record ), $known ) );
$owing = company( 'Owing Example', array( 'tier' => 'partner', 'tier_until' => day_in( 300 ), 'report_owed' => array( 'until' => day_in( -2 ), 'tier' => 'partner' ) ) );
$html  = company_page( $owing, 'record' );
$not   = form( $html, WPCPM_Sponsor_Report_Screen::ACTION_NOT_RENEWAL );
ck( 'a term that owes a report: Not a renewal, which asks', array( null !== $not ? $not['buttons'] : null, null !== $not && '' !== $not['asks'] ), array( array( 'Not a renewal' ), true ) );
$out = follow( $not );
ck( 'it comes back to the record, with the day', array( $out['to'], 0 === strpos( $out['said'], 'Done: the term to ' ), WPCPM_Sponsors_Index::row( $owing )['report_owed'] ), array( at( $owing, 'sponsor-record' ), true, array() ) );
ck( 'and is gone', form( $out['html'], WPCPM_Sponsor_Report_Screen::ACTION_NOT_RENEWAL ), null );

echo "\n== Fields side by side ==\n";
/** The rows of fields of a page's part, each the names of its boxes in their order, a button by its words. */
function rows_of( $html, $id ) {
	$rows = array();
	$x    = dom( part( $html, $id ) );
	foreach ( $x->query( '//*[contains(concat( " ", @class, " " )," wpcpm-ui-fields ")]' ) as $row ) {
		$names = array();
		foreach ( $x->query( './/input[not(@type="hidden")]|.//select|.//textarea|.//button', $row ) as $one ) {
			$names[] = 'button' === $one->nodeName ? trim( $one->textContent ) : preg_replace( '/^wpcpm_/', '', $one->getAttribute( 'name' ) );
		}
		$rows[] = $names;
	}

	return $rows;
}
$company = array( array( 'name', 'website' ), array( 'status', 'product_type', 'manager' ), array( 'contact_person', 'contact_email' ), array( 'option' ) );
WPCPM_Sponsors_Index::patch( $known, array( 'tier' => 'champion', 'tier_until' => day_in( 90 ) ) );
$html = company_page( $known, 'record' );
ck( 'the record: fields that belong together stand in one row', rows_of( $html, 'wpcpm-sponsor-record' ), array_merge( $company, array( array( 'tier', 'tier_until', 'event_allowance' ), array( 'funded_line' ) ) ) );
ck( 'a tier with no extra events: its row has the other two', rows_of( company_page( $harbor, 'record' ), 'wpcpm-sponsor-record' ), array_merge( $company, array( array( 'tier', 'tier_until' ), array( 'funded_line' ) ) ) );
$fills = static function ( $page ) {
	$found = dom( $page )->query( '//*[contains(@class,"wpcpm-sponsor-fields--")][.//*[@id="wpcpm-record-tier"]]' );

	return 1 === $found->length ? preg_replace( '/^.*--/', '', $found->item( 0 )->getAttribute( 'class' ) ) : $found->length . ' rows';
};
ck( 'and either way the row fills the width', array( $fills( $html ), $fills( company_page( $harbor, 'record' ) ) ), array( 'thirds', 'halves' ) );
ck( 'Add a sponsor: the same rows', rows_of( drawn( array( 'wpcpm_sponsors_add' => '1' ) ), 'wpcpm-sponsor-add' ), $company );
$order = array();
foreach ( dom( part( $html, 'wpcpm-sponsor-record' ) )->query( '//form//*[self::input or self::select or self::textarea][not(@type="hidden")]' ) as $one ) {
	$order[] = preg_replace( '/^wpcpm_|\[\]$/', '', $one->getAttribute( 'name' ) );
}
ck( 'the box Test sponsor says what ticking it does, not what is so now', has( words( $GLOBALS['record_page'] ?? company_page( $known, 'record' ) ), 'When ticked, it is on no public list' ) );
ck( 'the order in the page is the order they are read in', array_values( array_unique( array_diff( $order, array( 'mentors' ) ) ) ), array( 'name', 'website', 'status', 'product_type', 'manager', 'contact_person', 'contact_email', 'test', 'option', 'support', 'tier', 'tier_until', 'event_allowance', 'funded_line', 'notes' ) );
ck( 'the boxes of Would like to support stand in columns', dom( part( $html, 'wpcpm-sponsor-record' ) )->query( '//fieldset[contains(@class,"wpcpm-ui-choices--columns")]//input[@name="wpcpm_support[]"]' )->length, count( WPCPM_Sponsor_Interests::CHOICES ) );
ck( 'Add a person: the name and the address are one row', rows_of( company_page( $known, 'accounts' ), 'wpcpm-sponsor-people' ), array( array( 'person_name', 'person_email' ) ) );
ck( 'a signed copy: the link and the day are one row', rows_of( company_page( $known, 'agreement' ), 'wpcpm-sponsor-agreement' ), array( array( preg_replace( '/^wpcpm_/', '', WPCPM_Sponsor_Agreement::FIELD_DRIVE ), preg_replace( '/^wpcpm_/', '', WPCPM_Sponsor_Agreement::FIELD_SIGNED_ON ) ) ) );
$long = array();
foreach ( array( 'wpcpm-sponsor-record' => $html, 'wpcpm-sponsor-add' => drawn( array( 'wpcpm_sponsors_add' => '1' ) ) ) as $id => $page ) {
	foreach ( dom( part( $page, $id ) )->query( '//*[contains(@class,"__hint")]' ) as $one ) {
		if ( mb_strlen( trim( $one->textContent ) ) > 150 ) {
			$long[] = trim( $one->textContent );
		}
	}
}
ck( 'no hint is a paragraph', $long, array() );
$say = static function ( $id, array $facts ) use ( $html ) {
	$found = dom( $html )->query( '//*[@id="' . $id . '-hint"]' );
	$hint  = 1 === $found->length ? $found->item( 0 )->textContent : '';

	return array_values( array_filter( $facts, static function ( $fact ) use ( $hint ) { return ! has( $hint, $fact ); } ) );
};
ck( 'and each keeps its facts: Term ends, Extra events, what it funds, Test sponsor', array(
	$say( 'wpcpm-record-tier-until', array( 'After this day', 'Friend', 'no term' ) ),
	$say( 'wpcpm-record-event-allowance', array( 'its tier', 'Needs a term', 'back to 0' ) ),
	$say( 'wpcpm-record-funded-line', array( 'From Backer up', 'dashboard', 'report', 'never on the Partners page', 'For example' ) ),
	$say( 'wpcpm-record-test', array( 'public list', 'students and mentors', 'offers, posts or events', 'Its own accounts still see its Sponsor Dashboard' ) ),
), array( array(), array(), array(), array() ) );
$sheet = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/administrator.css' );
ck( 'the sheet: a box of text that grows, and nothing left of the list On this page', array( 1 === preg_match( '/\.wpcpm-sponsor-part \.wpcpm-ui-field__control--textarea \{[^}]*field-sizing: content/', $sheet ), 1 === preg_match( '/wpcpm-sponsor-(contents|up|end)\b/', $sheet ) ), array( true, false ) );

echo "\n== Its agreement ==\n";
$html = company_page( $harbor, 'agreement' );
$file = form( $html, WPCPM_Sponsor_Agreement::ACTION_ON_FILE );
ck( 'nothing on file, in words, and the form that records one', array( has( words( part( $html, 'wpcpm-sponsor-agreement' ) ), 'Nothing on file' ), null !== $file ? $file['buttons'] : null ), array( true, array( 'Record it as on file' ) ) );
ck( 'that nobody is emailed stands over Record it as on file, once', array( strpos( $html, 'It is in force at once. Nobody is emailed.' ) < strpos( $html, 'Record it as on file' ), substr_count( $html, 'It is in force at once. Nobody is emailed.' ) ), array( true, 1 ) );
$out = follow( $file, array( WPCPM_Sponsor_Agreement::FIELD_DRIVE => 'https://elsewhere.test/a?b=%20c', 'wpcpm_sponsor_agr_signed_on' => '2026-09-01' ) );
ck( 'a link that is not the Drive\'s is refused there, and both boxes keep what was typed', array( $out['to'], has( $out['said'], 'messages' ), box( $out['html'], 'wpcpm-agreement-drive' ), box( $out['html'], 'wpcpm-agreement-signed' ) ), array( at( $harbor, 'sponsor-agreement' ), false, 'https://elsewhere.test/a?b=%20c', '2026-09-01' ) );
$out = follow( $file, array( WPCPM_Sponsor_Agreement::FIELD_DRIVE => 'https://drive.google.com/file/d/abc%20d/view', 'wpcpm_sponsor_agr_signed_on' => '2026-09-01' ) );
$sum = WPCPM_Sponsor_Agreement::summary( $harbor );
ck( 'one from the Drive is recorded', array( $out['to'], $sum['state'], has( words( part( $out['html'], 'wpcpm-sponsor-agreement' ) ), 'holds a signed copy' ) ), array( at( $harbor, 'sponsor-agreement' ), WPCPM_Sponsor_Agreement::SUMMARY_ON_FILE, true ) );
ck( 'and its copy is a link', goes( part( $out['html'], 'wpcpm-sponsor-agreement' ), 'Open the signed copy' ), 'https://drive.google.com/file/d/abc%20d/view' );
$take = form( $out['html'], WPCPM_Sponsor_Agreement::ACTION_REVOKE );
ck( 'in force: Take it out of force, with a required note, and who is emailed', array( null !== $take ? $take['buttons'] : null, has( part( $out['html'], 'wpcpm-sponsor-agreement' ), ' required' ), has( words( part( $out['html'], 'wpcpm-sponsor-agreement' ) ), 'emailed to everybody at the company' ), form( $out['html'], WPCPM_Sponsor_Agreement::ACTION_ON_FILE ) ), array( array( 'Take it out of force' ), true, true, null ) );
$out = follow( $take, array( WPCPM_Sponsor_Agreement::FIELD_NOTE => 'x' ) );
ck( 'a note too short is refused there and kept', array( $out['to'], WPCPM_Sponsor_Agreement::summary( $harbor )['state'], box( $out['html'], 'wpcpm-agreement-note' ) ), array( at( $harbor, 'sponsor-agreement' ), WPCPM_Sponsor_Agreement::SUMMARY_ON_FILE, 'x' ) );
$out = follow( $take, array( WPCPM_Sponsor_Agreement::FIELD_NOTE => 'The company asked us to end it at the end of this term.' ) );
ck( 'a real one takes it out of force', array( $out['to'], WPCPM_Sponsor_Agreement::summary( $harbor )['state'] ), array( at( $harbor, 'sponsor-agreement' ), WPCPM_Sponsor_Agreement::SUMMARY_REVOKED ) );
$back = form( $out['html'], WPCPM_Sponsor_Agreement::ACTION_REINSTATE );
ck( 'and Reinstate is offered, which asks', array( null !== $back ? $back['buttons'] : null, form( $out['html'], WPCPM_Sponsor_Agreement::ACTION_REVOKE ) ), array( array( 'Reinstate' ), null ) );
$said_back = 'It is in force again from the press. Everybody at the company is emailed.';
$part_back = part( $out['html'], 'wpcpm-sponsor-agreement' );
ck( 'and who is emailed stands over it, once', array( strpos( $part_back, $said_back ) < strpos( $part_back, '>Reinstate' ), substr_count( $part_back, $said_back ) ), array( true, 1 ) );
$out = follow( $back );
ck( 'and brings it back', array( $out['to'], WPCPM_Sponsor_Agreement::summary( $harbor )['state'], has( $out['said'], 'messages' ) ), array( at( $harbor, 'sponsor-agreement' ), WPCPM_Sponsor_Agreement::SUMMARY_ON_FILE, false ) );
$own = (int) WPCPM_Sponsor_Agreement::summary( $harbor )['agreement_id'];
update_post_meta( $own, WPCPM_Sponsor_Agreement::META_KIND, WPCPM_Sponsor_Agreement::KIND_OWN );
update_post_meta( $own, WPCPM_Sponsor_Agreement::META_DRIVE_URL, '' );
ck( 'one the company uploaded is there to download', goes( part( company_page( $harbor, 'agreement' ), 'wpcpm-sponsor-agreement' ), 'Download the signed agreement' ), html_entity_decode( WPCPM_Sponsor_Agreement::download_url( $own ) ) );
$held = get_post_meta( $own, WPCPM_Sponsor_Agreement::META_STATE, true );
update_post_meta( $own, WPCPM_Sponsor_Agreement::META_STATE, WPCPM_Sponsor_Agreement::STATE_SUBMITTED );
$card = WPCPM_Administrators_Dashboard::card_url( 'sponsor-agreements', 'wpcpm-sponsor-agreement-' . $own );
$both = array( part( company_page( $harbor ), 'wpcpm-sponsor-now' ), part( company_page( $harbor, 'agreement' ), 'wpcpm-sponsor-agreement' ) );
ck( 'one that waits: both pages lead to the card that decides it, and neither says "on Overview", which is a page of the company too', array( goes( $both[0], 'Read the agreement' ), goes( $both[1], 'Read the one that waits' ), has( words( $both[0] . $both[1] ), 'on Overview' ) ), array( $card, $card, false ) );
update_post_meta( $own, WPCPM_Sponsor_Agreement::META_STATE, $held );

echo "\n== Its reports ==\n";
$none = company_page( $harbor, 'reports' );
ck( 'a tier without a report: why there is no form, and a link to where the tier is set', array( has( words( part( $none, 'wpcpm-sponsor-reports' ) ), 'No report for this tier' ), form( $none, WPCPM_Sponsor_Report_Screen::ACTION_DRAFT ), goes( part( $none, 'wpcpm-sponsor-reports' ), 'Change the tier' ) ), array( true, null, page_url( $harbor, 'record' ) . '#wpcpm-record-tier' ) );
$partner = company( 'Partner Example', array( 'tier' => 'partner', 'tier_until' => day_in( 20 ), 'contact_email' => 'partner@example.org' ) );
$html    = company_page( $partner, 'reports' );
$draft   = form( $html, WPCPM_Sponsor_Report_Screen::ACTION_DRAFT );
ck( 'one with a report: the draft form, the term\'s last day in its box', array( null !== $draft ? $draft['buttons'] : null, null !== $draft ? $draft['fields']['wpcpm_until'] : null ), array( array( 'Draft a report' ), day_in( 20 ) ) );
$out     = follow( $draft );
$reports = WPCPM_Sponsor_Report::reports_of( $partner );
$report  = isset( $reports[0] ) ? (int) $reports[0]->ID : 0;
ck( 'it opens the report it made, in its editor', array( $out['to'], $out['said'] ), array( at( $partner, 'sreport-editor', '&wpcpm_sreport=' . $report ), trim( WPCPM_Sponsor_Report_Screen::messages()['sreport-drafted'][1] ) ) );
ck( 'the editor stands alone, with the way back to the reports', array( parts_of( $out['html'] ), goes( $out['html'], 'Back to the reports' ), substr_count( $out['html'], 'Back to the reports' ) ), array( array( 'wpcpm-sreport-editor' ), at( $partner, 'sponsor-reports' ), 1 ) );
ck( 'the reports part lists it, each a link to its editor', has( part( company_page( $partner, 'reports' ), 'wpcpm-sponsor-reports' ), 'wpcpm_sreport=' . $report ) );
ck( 'the same day again: said there', array( follow( $draft )['to'], has( follow( $draft )['said'], 'messages' ) ), array( at( $partner, 'sponsor-reports' ), false ) );
$typed = follow( form( company_page( $partner, 'reports' ), WPCPM_Sponsor_Report_Screen::ACTION_DRAFT ), array( 'wpcpm_until' => '2019-02-30' ) );
ck( 'a day that cannot be is refused there, with the day typed still in the box, once', array( $typed['to'], box( $typed['html'], 'wpcpm-report-until' ), box( company_page( $partner, 'reports' ), 'wpcpm-report-until' ) ), array( at( $partner, 'sponsor-reports' ), '2019-02-30', day_in( 20 ) ) );
$alone = drawn( array( 'wpcpm_sreport' => (string) $report ) );
ck( 'a report named without its company finds it', array( parts_of( $alone ), has( words( $alone ), 'Partner Example' ) ), array( array( 'wpcpm-sreport-editor' ), true ) );
$gone = drawn( array( 'wpcpm_sreport' => '99999' ) );
ck( 'one that is on the site no more is said, with the way back', array( has( words( $gone ), 'That report is not on this site anymore.' ), '' !== goes( $gone, 'Back to All sponsors' ), parts_of( $gone ) ), array( true, true, array() ) );
$gone = company_page( $partner, '', array( 'wpcpm_sreport' => '99999' ) );
ck( 'and named with its company, on the page of its reports', array( parts_of( $gone ), has( words( part( $gone, 'wpcpm-sponsor-reports' ) ), 'That report is not on this site anymore.' ) ), array( PAGES['reports'][1], true ) );
$at    = at( $partner, 'sreport-editor', '&wpcpm_sreport=' . $report );
$save  = form( $alone, WPCPM_Sponsor_Report_Screen::ACTION_SAVE );
$boxes = null === $save ? array() : array_values( preg_grep( '/^wpcpm_sreport_text/', array_keys( $save['fields'] ) ) );
ck( 'its text has boxes, and one Save', array( null !== $save ? $save['buttons'] : null, count( $boxes ) > 0 ), array( array( 'Save the text' ), true ) );
/** A box's hint, '' for none. */
function hint_of( $html, $id ) {
	$found = dom( $html )->query( '//*[@id="' . $id . '-hint"]' );

	return 1 === $found->length ? trim( $found->item( 0 )->textContent ) : '';
}
ck( 'the cost line and Looking ahead each say what goes in it', array( hint_of( $alone, 'wpcpm-sreport-text-cost_line' ), has( $alone, 'id="wpcpm-sreport-text-ahead"' ), hint_of( $alone, 'wpcpm-sreport-text-ahead' ) ), array( 'What the sponsorship paid for, with the figures from the program\'s cost audit.', true, 'What comes next. The sponsor reads it in the report.' ) );
$tall = array();
foreach ( dom( $alone )->query( '//article[@id="wpcpm-sreport-editor"]//textarea' ) as $one ) {
	$tall[] = $one->getAttribute( 'rows' );
}
ck( 'each box is six lines high', array_unique( $tall ), array( '6' ) );
/** The forms of a page's part in their order, each by its action. */
function steps( $html, $id ) {
	$found = array();
	foreach ( dom( part( $html, $id ) )->query( '//form//input[@name="action"]' ) as $one ) {
		$found[] = $one->getAttribute( 'value' );
	}

	return $found;
}
ck( 'Regenerate stands with the figures, over the text, and Mark final is the last step', steps( $alone, 'wpcpm-sreport-editor' ), array( WPCPM_Sponsor_Report_Screen::ACTION_REGENERATE, WPCPM_Sponsor_Report_Screen::ACTION_SAVE, WPCPM_Sponsor_Report_Files::ACTION_UPLOAD, WPCPM_Sponsor_Report_Screen::ACTION_FINAL ) );
$folds = folds_of( $alone, 'wpcpm-sreport-editor' );
$held  = WPCPM_Sponsor_Report::snapshot( get_post( $report ) );
ck( 'the figures are one closed line: the few that matter, and the day they were read', $folds, array( 'The figures' => array( sprintf( 'Students this year: %1$s started, %2$s finished, %3$s active. Counted on %4$s.', $held['program']['started'], $held['program']['finished'], $held['program']['active'], WPCPM_Dates::day( $held['as_of'] ) ), false ) ) );
$x = dom( part( $alone, 'wpcpm-sreport-editor' ) );
ck( 'the way down to the last steps says where it goes, and Looking ahead says what to write', array( '' !== goes( $alone, 'Go to the PDF and Mark final' ), has( words( $alone ), 'What comes next. The sponsor reads it in the report.' ) ), array( true, true ) );
ck( 'every table of them is in it', array( $x->query( '//table' )->length > 1, $x->query( '//table[not(ancestor::details)]' )->length ), array( true, 0 ) );
ck( 'and no box of text, and Regenerate stands beside it, not in it', array( $x->query( '//details//textarea' )->length, $x->query( '//details//form' )->length ), array( 0, 0 ) );
ck( 'the texts stand side by side, in one row', array( count( $boxes ) > 1, array_values( array_filter( rows_of( $alone, 'wpcpm-sreport-editor' ), static function ( $row ) { return 1 === preg_match( '/^sreport_text/', (string) $row[0] ); } ) ) ), array( true, array( array_map( static function ( $name ) { return (string) preg_replace( '/^wpcpm_/', '', $name ); }, $boxes ) ) ) );
$again = form( $alone, WPCPM_Sponsor_Report_Screen::ACTION_REGENERATE );
ck( 'Regenerate says and asks about the text below it', array( has( words( $alone ), 'The saved text is kept.' ), null !== $again && has( $again['asks'], 'words typed below and not saved are not' ) ), array( true, true ) );
$last = words( strstr( $alone, 'id="wpcpm-sreport-final"' ) );
ck( 'Mark final says before the press who can read the report, where, and who is emailed', array( has( $last, 'every account of Partner Example can read this report on the Sponsor Dashboard' ), has( $last, 'The site emails nobody' ), has( $last, 'cannot be changed until you reopen the report' ) ), array( true, true, true ) );
/** What stands directly over the button with these words, inside its form: the paragraph of the step (1 January 2027). */
$over_button = static function ( $html, $said ) {
	foreach ( dom( $html )->query( '//button' ) as $one ) {
		if ( $said === trim( $one->textContent ) ) {
			$row  = $one->parentNode;
			$over = $row->previousSibling;

			return array( null !== $over && 'p' === $over->nodeName ? trim( $over->textContent ) : '', trim( $row->textContent ) );
		}
	}

	return array( '', '' );
};
ck( 'over the button, not beside it: that the site emails nobody, so the Administrator writes to the company', $over_button( $alone, 'Mark final' ), array( 'The site emails nobody, so write to the company yourself once they can read it. The text and the figures cannot be changed until you reopen the report.', 'Mark final' ) );
ck( 'and that a company with no account has nobody to read it yet', has( $last, 'The company has no account yet' ) );
/** The kind of the button with these words: its class after `wpcpm-btn--`, '' for the primary one. */
function kind_of( $html, $said ) {
	foreach ( dom( $html )->query( '//button' ) as $one ) {
		if ( $said === trim( $one->textContent ) ) {
			return trim( str_replace( array( 'wpcpm-btn--', 'wpcpm-btn' ), '', $one->getAttribute( 'class' ) ) );
		}
	}

	return 'no such button';
}
ck( 'and looks unlike Regenerate: it is the last step', array( kind_of( $alone, 'Mark final' ), kind_of( $alone, 'Regenerate' ) ), array( '', 'secondary' ) );
$name = isset( $boxes[0] ) ? $boxes[0] : 'none';
$out  = follow( $save, array( $name => "A good year\n& 50% more" ) );
ck( 'a save comes back to the editor', array( $out['to'], $out['said'], has( words( $out['html'] ), 'A good year & 50% more' ) ), array( $at, trim( WPCPM_Sponsor_Report_Screen::messages()['sreport-saved'][1] ), true ) );
$out = follow( $save, array( $name => str_repeat( 'long ', 2000 ) ) );
// Kept up to the room its box was drawn with, as the wp-admin editor keeps it.
ck( 'one too long is refused there, and kept', array( $out['to'], has( $out['said'], 'is longer than' ), has( $out['html'], str_repeat( 'long ', 999 ) ) ), array( $at, true, true ) );
$out = follow( form( drawn( $at ), WPCPM_Sponsor_Report_Screen::ACTION_REGENERATE ) );
ck( 'Regenerate comes back to it', array( $out['to'], $out['said'] ), array( $at, trim( WPCPM_Sponsor_Report_Screen::messages()['sreport-regenerated'][1] ) ) );
$out = follow( form( drawn( $at ), WPCPM_Sponsor_Report_Files::ACTION_UPLOAD ) );
ck( 'Attach the PDF with no file is refused there', array( $out['to'], $out['said'] ), array( $at, trim( WPCPM_Sponsor_Report_Files::manager_messages()['sreport-pdf-no-file'][1] ) ) );
$out = follow( form( drawn( $at ), WPCPM_Sponsor_Report_Screen::ACTION_FINAL ) );
ck( 'Mark final comes back to it', array( $out['to'], $out['said'], $report ? WPCPM_Sponsor_Report::state( get_post( $report ) ) : '' ), array( $at, trim( WPCPM_Sponsor_Report_Screen::messages()['sreport-final'][1] ), 'final' ) );
$finished = $out['html'];
ck( 'over Reopen, not beside it: what it takes away, and that nobody is emailed', $over_button( $finished, 'Reopen' ), array( 'Reopened, the report is a draft again: the sponsor no longer sees it, and its text and figures can change. Nobody is emailed.', 'Reopen' ) );
ck( 'the texts of a final one stand side by side too, and its figures are one line', array( dom( part( $finished, 'wpcpm-sreport-editor' ) )->query( '//*[contains(concat( " ", @class, " " )," wpcpm-ui-fields ")]//h3[starts-with(@id,"wpcpm-sreport-text-")]' )->length, open_folds( $finished, 'wpcpm-sreport-editor' ), count( folds_of( $finished, 'wpcpm-sreport-editor' ) ) ), array( count( $boxes ), array(), 1 ) );
ck( 'a final report has no box to type in, its words are read, and it can be reopened', array( form( $out['html'], WPCPM_Sponsor_Report_Screen::ACTION_SAVE ), has( words( $out['html'] ), 'A good year & 50% more' ), form( $out['html'], WPCPM_Sponsor_Report_Screen::ACTION_FINAL ) ), array( null, true, null ) );
$out = follow( form( $out['html'], WPCPM_Sponsor_Report_Screen::ACTION_REOPEN ) );
ck( 'with no PDF, the editor says that a report can be final without one', has( words( $out['html'] ), 'No PDF is attached yet. A report can be final without one.' ) );
ck( 'Reopen comes back to it', array( $out['to'], $out['said'] ), array( $at, trim( WPCPM_Sponsor_Report_Screen::messages()['sreport-reopened'][1] ) ) );
update_post_meta( $report, WPCPM_Sponsor_Report::META_FILE, array( 'path' => 'reports/a.pdf', 'sha256' => str_repeat( 'a', 64 ), 'size' => 2048 ) );
update_post_meta( $report, WPCPM_Sponsor_Report::META_FILE_NAME, 'year.pdf' );
$html = drawn( $at );
ck( 'before a PDF is attached, who gets it and that nobody is emailed', has( words( $html ), 'The sponsor can download it once the report is final. Nobody is emailed.' ) );
ck( 'its PDF by name, Replace and Remove', array( has( words( $html ), 'year.pdf' ), null !== form( $html, WPCPM_Sponsor_Report_Files::ACTION_UPLOAD ) ? form( $html, WPCPM_Sponsor_Report_Files::ACTION_UPLOAD )['buttons'] : null ), array( true, array( 'Choose a file', 'Replace the PDF' ) ) );
$out = follow( form( $html, WPCPM_Sponsor_Report_Files::ACTION_REMOVE ) );
ck( 'Remove the PDF comes back to it', array( $out['to'], $out['said'] ), array( $at, trim( WPCPM_Sponsor_Report_Files::manager_messages()['sreport-pdf-removed'][1] ) ) );

echo "\n== What it wrote, and its offers ==\n";
$html = company_page( $known );
$said = words( part( $html, 'wpcpm-sponsor-interests' ) );
ck( 'every message, the newest first', strpos( $said, 'A newer line' ) < strpos( $said, 'An older line' ) && has( $said, 'A newer line' ) );
WPCPM_Sponsors_Index::patch( $known, array( 'interests' => "2026-11-02 by Bea Example: first of the day\n2026-11-02 by Bea Example: second of the day\n2026-10-01 by Bea Example: put in later" ) );
$said = words( part( company_page( $known ), 'wpcpm-sponsor-interests' ) );
$at   = array( strpos( $said, 'second of the day' ), strpos( $said, 'first of the day' ), strpos( $said, 'put in later' ) );
$sort = $at;
sort( $sort );
ck( 'by the day each opens with, two of one day the later first', array( $at, in_array( false, $at, true ) ), array( $sort, false ) );
ck( 'each day as the page writes days', array( has( $said, WPCPM_Dates::day( '2026-10-01' ) ), has( $said, '2026-10-01' ) ), array( true, false ) );
ck( 'nothing written: said in one line, with nothing to open', array( has( words( part( company_page( $harbor ), 'wpcpm-sponsor-interests' ) ), 'None yet' ), folds_of( company_page( $harbor ), 'wpcpm-sponsor-interests' ) ), array( true, array() ) );
$seed = form( company_page( $harbor, 'offers' ), WPCPM_Sponsors::ACTION_SEED );
ck( 'an account and no offer: Create the first offer', null !== $seed ? $seed['buttons'] : null, array( 'Create the first offer' ) );
$out   = follow( $seed );
$offer = WPCPM_Sponsor_Offers::offers_of( $harbor );
$offer = $offer ? reset( $offer ) : array( 'id' => 0, 'title' => 'none' );
ck( 'it makes a draft, says so there, and is not offered again', array( $out['to'], has( $out['said'], 'The first offer was created in draft' ), form( $out['html'], WPCPM_Sponsors::ACTION_SEED ) ), array( at( $harbor, 'sponsor-offers' ), true, null ) );
ck( 'the offer is a link to its own page', goes( part( $out['html'], 'wpcpm-sponsor-offers' ), $offer['title'] ), WPCPM_Sponsor_Offers_View::url( (int) $offer['id'] ) );

echo "\n== Six pages ==\n";
$bare = company( 'Bare Example', array( 'status' => 'Added' ) );
/** The row of links under a company's name: its own name, each link's words and address, and the words of the one marked. */
function row_of_pages( $html ) {
	$x   = dom( $html );
	$row = $x->query( '//nav[contains(@class,"wpcpm-ui-pages")]' );
	$out = array( 'label' => $row->length ? $row->item( 0 )->getAttribute( 'aria-label' ) : $row->length . ' rows', 'links' => array(), 'here' => array() );
	foreach ( $x->query( '//nav[contains(@class,"wpcpm-ui-pages")]//a' ) as $one ) {
		$said                  = trim( preg_replace( '/\s+/u', ' ', $one->textContent ) );
		$out['links'][ $said ] = $one->getAttribute( 'href' );
		if ( 'page' === $one->getAttribute( 'aria-current' ) ) {
			$out['here'][] = $said;
		}
	}

	return $out;
}
/** All six pages of a company, one after another. */
function all_pages( $key ) {
	return implode( ' ', array_map( static function ( $page ) use ( $key ) { return company_page( $key, (string) $page ); }, array_keys( PAGES ) ) );
}
/** The words over the row of links: a page's head. */
function head_words( $html ) {
	return words( (string) strstr( $html, '<nav class="wpcpm-ui-pages"', true ) );
}
foreach ( array( $harbor => 'a company with accounts and an offer', $partner => 'one with a report', $bare => 'one with nothing' ) as $key => $who ) {
	$many  = array( 'accounts' => count( WPCPM_Sponsor_Members::members_of( $key ) ), 'reports' => count( WPCPM_Sponsor_Report::reports_of( $key ) ), 'offers' => count( WPCPM_Sponsor_Offers::offers_of( $key ) ) );
	$links = array();
	$wants = array();
	$drew  = array();
	foreach ( PAGES as $page => $is ) {
		$links[ $is[0] . ( isset( $many[ $page ] ) ? ' ' . $many[ $page ] : '' ) ] = page_url( $key, $page );
	}
	foreach ( PAGES as $page => $is ) {
		$html           = company_page( $key, $page );
		$row            = row_of_pages( $html );
		$drew[ $page ]  = array( $row['label'], $row['links'], $row['here'], parts_of( $html ) );
		$wants[ $page ] = array( WPCPM_Sponsors_Index::row( $key )['name'], $links, array( $is[0] . ( isset( $many[ $page ] ) ? ' ' . $many[ $page ] : '' ) ), $is[1] );
	}
	ck( "$who: six pages, each at its own address, the one shown marked, the lists with how many they hold", $drew, $wants );
}
ck( 'the counts are not all of nothing', array( count( WPCPM_Sponsor_Members::members_of( $harbor ) ) > 0, count( WPCPM_Sponsor_Report::reports_of( $partner ) ) > 0, count( WPCPM_Sponsor_Offers::offers_of( $harbor ) ) > 0 ), array( true, true, true ) );
ck( 'a report in its editor is one of the reports', row_of_pages( $alone )['here'], array( 'Reports 1' ) );
$heads = array();
foreach ( array_keys( PAGES ) as $page ) {
	$html           = company_page( $known, $page );
	$said           = head_words( $html );
	$heads[ $page ] = array( has( $said, 'Renamed Example' ), has( $said, 'Approved' ), '' !== goes( strstr( $html, '<nav class="wpcpm-ui-pages"', true ), 'Back to All sponsors' ), has( $said, 'waits for you' ) || has( $said, 'Waiting for you' ), has( $said, 'See the Sponsor Dashboard' ), has( (string) strstr( $html, '<nav class="wpcpm-ui-pages"', true ), 'href="https://harbor.example.org/' ) );
}
ck( 'the head of every page is the name, the status and the way back; what waits, the website and the Sponsor Dashboard are on the Overview alone', $heads, array( '' => array( true, true, true, true, true, true ) ) + array_fill_keys( array_keys( PAGES ), array( true, true, true, false, false, false ) ) );
$line = strstr( (string) strstr( company_page( $known, 'record' ), '<p class="wpcpm-head__facts">' ), '</p>', true );
ck( 'on the other pages the way back stands on the status\'s line, so the page starts higher', array( '' !== goes( (string) $line, 'Back to All sponsors' ), has( strstr( company_page( $known, 'record' ), '<nav class="wpcpm-ui-pages"', true ), 'wpcpm-head__actions' ), has( strstr( company_page( $known ), '<nav class="wpcpm-ui-pages"', true ), 'wpcpm-head__actions' ) ), array( true, false, true ) );
ck( 'a page that does not exist is the Overview', array_map( static function ( $page ) use ( $harbor ) { $html = company_page( $harbor, $page ); return array( row_of_pages( $html )['here'], parts_of( $html ) ); }, array( 'nope', 'overview', 'sponsor-record', 'records' ) ), array_fill( 0, 4, array( array( 'Overview' ), PAGES[''][1] ) ) );
$lost = array();
foreach ( WPCPM_Return::PARTS as $name ) {
	next_request();
	$url  = WPCPM_Return::part_url( 'sponsor-add' === $name ? '' : $partner, $name, 'sreport-editor' === $name ? $report : 0 );
	$html = drawn( $url );
	if ( 'wpcpm-' . $name !== (string) parse_url( $url, PHP_URL_FRAGMENT ) || 1 !== dom( $html )->query( '//*[@id="wpcpm-' . $name . '"]' )->length ) {
		$lost[ $name ] = $url;
	}
}
next_request();
ck( 'every part a press can name is on the page its address opens, one by one', array( count( WPCPM_Return::PARTS ), $lost ), array( 8, array() ) );
$old = array();
foreach ( array( 'wpcpm-sponsor-record' => array( 'sponsors', array( 'edit' => $partner ) ), 'wpcpm-sponsor-people' => array( 'accounts', array( 'wpcpm_sponsor' => $partner ) ), 'wpcpm-sreport-editor' => array( 'reports', array( 'wpcpm_sreport' => $report ) ) ) as $id => $asks ) {
	$url        = WPCPM_Admin_Redirects::sponsors( $asks[0], $asks[1] );
	$old[ $id ] = array( (string) parse_url( $url, PHP_URL_FRAGMENT ), dom( drawn( $url ) )->query( '//*[@id="' . $id . '"]' )->length );
}
ck( 'and so is the part an address of the old screen leads to', $old, array( 'wpcpm-sponsor-record' => array( 'wpcpm-sponsor-record', 1 ), 'wpcpm-sponsor-people' => array( 'wpcpm-sponsor-people', 1 ), 'wpcpm-sreport-editor' => array( 'wpcpm-sreport-editor', 1 ) ) );
$dead = array();
$went = 0;
$seen = array();
foreach ( array( $known, $harbor, $bare, $partner ) as $key ) {
	foreach ( array_keys( PAGES ) as $page ) {
		$html = company_page( $key, $page );
		foreach ( dom( $html )->query( '//a[contains(@href,"#wpcpm-")]' ) as $one ) {
			$to = $one->getAttribute( 'href' );
			if ( '#' !== $to[0] && ! has( $to, 'wpcpm_sponsor=' ) || isset( $seen[ $key . $page . $to ] ) ) {
				continue;
			}
			$seen[ $key . $page . $to ] = true;
			++$went;
			if ( 1 !== dom( '#' === $to[0] ? $html : drawn( $to ) )->query( '//*[@id="' . parse_url( $to, PHP_URL_FRAGMENT ) . '"]' )->length ) {
				$dead[] = trim( $one->textContent ) . ' > ' . $to;
			}
		}
	}
}
ck( 'no link of the pages to a part of a company leads to a page without it', array( $went > 10, $dead ), array( true, array() ) );
$its = array();
foreach ( array( all_pages( $known ), all_pages( $harbor ), all_pages( $bare ), all_pages( $partner ), $alone ) as $page ) {
	foreach ( dom( $page )->query( '//article[starts-with(@id,"wpcpm-s")]//*[self::h2 or self::h3 or self::h4 or self::a or self::button or self::caption or self::summary]' ) as $one ) {
		if ( 1 === preg_match( '/^(Its|What it wrote|See its|Change its)\b/', trim( $one->textContent ) ) ) {
			$its[] = trim( $one->textContent );
		}
	}
}
ck( 'no heading, link or button of the pages begins with Its', $its, array() );
ck( 'no page has a list On this page, nor a way back to one', preg_match( '/On this page|wpcpm-sponsor-contents|wpcpm-sponsor-up/', all_pages( $known ) ), 0 );

echo "\n== The Overview ==\n";
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_SPONSORSHIP ] = array( 'rows' => array( 'recMENTORX0000001' => array( 'name' => 'Cleo Example', 'status' => 'Active' ), 'recMENTORX0000002' => array( 'name' => 'Dana Example', 'status' => 'Inactive' ), 'recMENTORX0000003' => array( 'name' => 'Not Theirs Example', 'status' => 'Active' ) ) );
$whole = company(
	'Whole Example',
	array(
		'contact_person'  => 'Ada "Harbor" Example',
		'contact_email'   => 'whole@example.org',
		'product_type'    => 'Hosting',
		'manager'         => '2',
		'option'          => WPCPM_Sponsor_Application::OPTION_CHOICES[1],
		'support'         => array_slice( WPCPM_Sponsor_Interests::CHOICES, 1, 3 ),
		'tier'            => 'champion',
		'tier_until'      => day_in( 90 ),
		'event_allowance' => array( 'until' => day_in( 90 ), 'extra' => 2 ),
		'funded_line'     => 'The stipends of 2 mentors',
		'mentors'         => array( 'recMENTORX0000002', 'recMENTORX0000001' ),
		'notes'           => "Call in spring\nand <again> in autumn",
		'interests'       => "2026-10-01: Mentors. An older line\n2026-11-02: Events. A newer line",
	)
);
$html  = company_page( $whole );
$facts = facts_of( $html, 'wpcpm-sponsor-facts' );
ck( 'the record to read: its people, its term, what it offered and the notes', $facts, array(
	'Contact person'             => 'Ada "Harbor" Example',
	'Assigned Administrator'     => 'Piotr Example',
	'Contact email'              => 'whole@example.org',
	'Type of product'            => 'Hosting',
	'Tier'                       => 'Champion',
	'Term ends'                  => WPCPM_Dates::day( day_in( 90 ) ),
	'Extra events this term'     => '2',
	'Sponsored mentors'          => 'Cleo Example, Dana Example (Inactive)',
	'Sponsorship option'         => 'Sponsor mentors + tools/services',
	'Would like to support'      => implode( '; ', array_slice( WPCPM_Sponsor_Interests::CHOICES, 1, 3 ) ),
	'What the sponsorship funds' => 'The stipends of 2 mentors',
	'Notes for Administrators'   => 'Call in spring and <again> in autumn',
) );
ck( 'an address has a phone\'s whole line, so it is not cut in two', has( part( $html, 'wpcpm-sponsor-facts' ), '<div class="wpcpm-ui-facts__long"><dt>Contact email</dt>' ), true );
ck( 'with a link that opens its form', goes( part( $html, 'wpcpm-sponsor-facts' ), 'Change the record' ), at( $whole, 'sponsor-record' ) );
ck( 'one with nothing: the people and the term it has not, and no row of empty facts under them', facts_of( company_page( $bare ), 'wpcpm-sponsor-facts' ), array( 'Contact person' => 'Not recorded', 'Assigned Administrator' => 'Nobody yet', 'Contact email' => 'Not recorded', 'Type of product' => 'Not recorded', 'Tier' => WPCPM_Sponsor_Tiers::label( '' ), 'Term ends' => 'No term' ) );
WPCPM_Sponsors_Index::patch( $whole, array( 'tier_until' => day_in( -3 ) ) );
ck( 'a term that is over says so', facts_of( company_page( $whole ), 'wpcpm-sponsor-facts' )['Term ends'], sprintf( 'Ended on %s', WPCPM_Dates::day( day_in( -3 ) ) ) );
WPCPM_Sponsors_Index::patch( $whole, array( 'tier_until' => day_in( 90 ) ) );
/** The fold of the messages, as the Overview draws it: what its closed line says, and whether it is open. */
function messages_line( $key ) {
	$folds = folds_of( company_page( $key ), 'wpcpm-sponsor-interests' );

	return isset( $folds['Messages to the program'] ) ? $folds['Messages to the program'] : $folds;
}
ck( 'the messages to the program: one closed line, how many and the day of the last', messages_line( $whole ), array( sprintf( '2, the last on %s', WPCPM_Dates::day( '2026-11-02' ) ), false ) );
WPCPM_Sponsors_Index::patch( $whole, array( 'interests' => '2026-11-02: Events. The only line' ) );
ck( 'one message: its day', messages_line( $whole ), array( sprintf( '1, on %s', WPCPM_Dates::day( '2026-11-02' ) ), false ) );
WPCPM_Sponsors_Index::patch( $whole, array( 'interests' => 'A line without a day' ) );
ck( 'one with no day: how many', messages_line( $whole ), array( '1', false ) );

echo "\n== The folds of the record ==\n";
$folds = folds_of( company_page( $whole, 'record' ), 'wpcpm-sponsor-record' );
$fold  = array( 'offered' => 'What it offered', 'sponsorship' => 'The sponsorship', 'mentors' => 'Sponsored mentors', 'notes' => 'Notes for Administrators' );
ck( 'four folds under the company\'s own fields, all closed', array( array_keys( $folds ), array_filter( array_column( $folds, 1 ) ) ), array( array_values( $fold ), array() ) );
$line = static function ( array $folds, $title ) { return isset( $folds[ $title ] ) ? $folds[ $title ][0] : 'no such fold'; };
ck( 'each says what it holds', array_map( static function ( $title ) use ( $folds, $line ) { return $line( $folds, $title ); }, $fold ), array(
	'offered'     => 'Sponsor mentors + tools/services; would like to support: ' . implode( '; ', array_slice( WPCPM_Sponsor_Interests::CHOICES, 1, 2 ) ) . ' and 1 more',
	'sponsorship' => sprintf( 'Champion until %s; extra events this term: 2; funds: The stipends of 2 mentors', WPCPM_Dates::day( day_in( 90 ) ) ),
	'mentors'     => 'Cleo Example, Dana Example (Inactive)',
	'notes'       => 'Call in spring and <again> in autumn',
) );
$folds = folds_of( company_page( $bare, 'record' ), 'wpcpm-sponsor-record' );
ck( 'and one with nothing says that', array( array_filter( array_column( $folds, 1 ) ), array_map( static function ( $title ) use ( $folds, $line ) { return $line( $folds, $title ); }, $fold ) ), array( array(), array( 'offered' => 'Nothing recorded', 'sponsorship' => WPCPM_Sponsor_Tiers::label( '' ) . ', no term', 'mentors' => 'Nobody chosen', 'notes' => 'None' ) ) );
WPCPM_Sponsors_Index::patch( $whole, array( 'notes' => str_repeat( 'A long note. ', 60 ) ) );
ck( 'a long note is cut on its closed line, and whole in its box', array( mb_strlen( folds_of( company_page( $whole, 'record' ), 'wpcpm-sponsor-record' )['Notes for Administrators'][0] ) <= 121, strlen( box( company_page( $whole, 'record' ), 'wpcpm-record-notes' ) ) >= 779 ), array( true, true ) );
WPCPM_Sponsors_Index::patch( $whole, array( 'notes' => 'Short' ) );
WPCPM_Sponsors_Index::patch( $whole, array( 'tier_until' => day_in( -3 ) ) );
ck( 'a term that is over says so there too', 0 === strpos( $line( folds_of( company_page( $whole, 'record' ), 'wpcpm-sponsor-record' ), 'The sponsorship' ), sprintf( 'Champion, ended on %s', WPCPM_Dates::day( day_in( -3 ) ) ) ) );
WPCPM_Sponsors_Index::patch( $whole, array( 'tier_until' => day_in( 90 ) ) );
/** Save a company's record with one thing to correct and these fields typed: the page it comes back to. */
function refused( $key, array $typed ) {
	return follow( record_form( $key ), $typed + array( 'wpcpm_name' => '' ) );
}
$out = follow( record_form( $whole ), array( 'wpcpm_event_allowance' => '99' ) );
ck( 'extra events refused: the fold that holds them is open, with the number typed, marked and linked from the summary', array( $out['to'], open_folds( $out['html'], 'wpcpm-sponsor-record' ), box( $out['html'], 'wpcpm-record-event-allowance' ), has( $out['html'], 'href="#wpcpm-record-event-allowance"' ), 1 === dom( $out['html'] )->query( '//*[@id="wpcpm-record-event-allowance"][@aria-invalid="true"]' )->length ), array( at( $whole, 'sponsor-record' ), array( 'The sponsorship' ), '99', true, true ) );
$typed = array(
	'option'          => array( 'What it offered', array( 'wpcpm_option' => WPCPM_Sponsor_Application::OPTION_CHOICES[0] ) ),
	'support'         => array( 'What it offered', array( 'wpcpm_support' => array( '', WPCPM_Sponsor_Interests::CHOICES[4] ) ) ),
	'support, none'   => array( 'What it offered', array( 'wpcpm_support' => array( '' ) ) ),
	'tier'            => array( 'The sponsorship', array( 'wpcpm_tier' => 'backer' ) ),
	'tier_until'      => array( 'The sponsorship', array( 'wpcpm_tier_until' => day_in( 200 ) ) ),
	'event_allowance' => array( 'The sponsorship', array( 'wpcpm_event_allowance' => '1' ) ),
	'funded_line'     => array( 'The sponsorship', array( 'wpcpm_funded_line' => 'Typed & kept' ) ),
	'mentors'         => array( 'Sponsored mentors', array( 'wpcpm_mentors' => array( '', 'recMENTORX0000003' ) ) ),
	'mentors, none'   => array( 'Sponsored mentors', array( 'wpcpm_mentors' => array( '' ) ) ),
	'notes'           => array( 'Notes for Administrators', array( 'wpcpm_notes' => "Typed\r\nand kept" ) ),
);
$opens = array();
$wants = array();
foreach ( $typed as $what => $one ) {
	$out            = refused( $whole, $one[1] );
	$again          = form( $out['html'], WPCPM_Sponsors::ACTION_EDIT );
	$held           = null === $again ? null : array_intersect_key( $again['fields'], $one[1] );
	$opens[ $what ] = array( open_folds( $out['html'], 'wpcpm-sponsor-record' ), $held );
	$wants[ $what ] = array( array( $one[0] ), 'notes' === $what ? array( 'wpcpm_notes' => "Typed\nand kept" ) : $one[1] );
}
ck( 'a save refused for its name: the one fold that holds what was typed and not saved is open, whatever its field, with the typing kept', $opens, $wants );
ck( 'nothing typed in them: none is', open_folds( refused( $whole, array() )['html'], 'wpcpm-sponsor-record' ), array() );
$out = follow( record_form( $whole ), array( 'wpcpm_funded_line' => str_repeat( 'long ', 400 ) ) );
ck( 'what it funds refused for its length, which no summary names: its fold is open', array( has( $out['said'], 'messages' ), open_folds( $out['html'], 'wpcpm-sponsor-record' ) ), array( false, array( 'The sponsorship' ) ) );
$out = follow( record_form( $whole ), array( 'wpcpm_notes' => str_repeat( 'long ', 3000 ) ) );
ck( 'the notes too', array( has( $out['said'], 'messages' ), open_folds( $out['html'], 'wpcpm-sponsor-record' ) ), array( false, array( 'Notes for Administrators' ) ) );
$held = record_form( $whole );
WPCPM_Sponsors_Index::patch( $whole, array( 'contact_person' => 'Somebody Else Example' ) );
WPCPM_Sponsors_Index::forget();
$out = follow( $held, array( 'wpcpm_tier' => 'backer', 'wpcpm_notes' => 'Typed over it' ) );
ck( 'a save over somebody else\'s newer one: the folds that hold the typing are open', array( $out['to'], open_folds( $out['html'], 'wpcpm-sponsor-record' ) ), array( at( $whole, 'sponsor-record' ), array( 'The sponsorship', 'Notes for Administrators' ) ) );
$owing = company( 'Owing Again Example', array( 'tier' => 'partner', 'tier_until' => day_in( 300 ), 'report_owed' => array( 'until' => day_in( -2 ), 'tier' => 'partner' ) ) );
$folds = folds_of( company_page( $owing, 'record' ), 'wpcpm-sponsor-record' );
ck( 'a term that still owes a report: the closed line says so', $folds['The sponsorship'] ?? null, array( sprintf( 'Partner until %s; a report is still due for the term to %s', WPCPM_Dates::day( day_in( 300 ) ), WPCPM_Dates::day( day_in( -2 ) ) ), false ) );
ck( 'and a save comes back to it open, where the question stands', open_folds( follow( record_form( $owing ) )['html'], 'wpcpm-sponsor-record' ), array( 'The sponsorship' ) );
ck( 'and closed once it is answered', open_folds( follow( form( company_page( $owing, 'record' ), WPCPM_Sponsor_Report_Screen::ACTION_NOT_RENEWAL ) )['html'], 'wpcpm-sponsor-record' ), array() );
ck( 'no fold stands inside another', dom( company_page( $whole, 'record' ) )->query( '//details//details' )->length, 0 );
ck( 'Add a sponsor has no closed fold: nothing is recorded yet to say in one', dom( drawn( array( 'wpcpm_sponsors_add' => '1' ) ) )->query( '//article//details[not(@open)]' )->length, 0 );

echo "\n== What waits ==\n";
$head = static function ( $key ) { return strstr( company_page( $key ), 'id="wpcpm-sponsor-now"', true ); };
ck( 'nothing waits: said', has( words( $head( $harbor ) ), 'Nothing from this company waits for you' ) );
update_post_meta( (int) $offer['id'], WPCPM_Sponsor_Offers::META_STATE, WPCPM_Sponsor_Offers::STATE_REVIEW );
$x = $head( $harbor );
ck( 'an offer to review: a link to its card on Overview', goes( $x, '1 offer' ), WPCPM_Administrators_Dashboard::card_url( 'sponsor-offers-review' ) );
ck( 'what waits names no place, for the same reason', has( words( $x ), 'Waiting for you: 1 offer' ) );
ck( 'a draft report: a link to its card', goes( $head( $partner ), '1 report' ), WPCPM_Administrators_Dashboard::card_url( 'sponsor-reports' ) );
ck( 'another company\'s are not counted', array( goes( $head( $partner ), '1 offer' ), goes( $x, '1 report' ) ), array( '', '' ) );

echo "\n== Add a sponsor ==\n";
$html = drawn( array( 'wpcpm_sponsors_add' => '1' ) );
$add  = form( $html, WPCPM_Sponsors::ACTION_ADD );
ck( 'its own page, with the way back and one form', array( parts_of( $html ), null !== $add ? $add['buttons'] : null, '' !== goes( $html, 'Back to All sponsors' ) ), array( array( 'wpcpm-sponsor-add' ), array( 'Add the sponsor' ), true ) );
ck( 'which says that nobody is emailed', has( words( $html ), 'Nobody is emailed' ) );
ck( 'no tier, term, mentors or extra events yet', null === $add ? null : array_values( preg_grep( '/tier|mentors|allowance|funded|version/', array_keys( $add['fields'] ) ) ), array() );
$out = follow( $add, array( 'wpcpm_name' => '', 'wpcpm_contact_person' => 'Kept Example' ) );
ck( 'refused, it comes back to itself with the typing kept', array( $out['to'], $out['said'], box( $out['html'], 'wpcpm-add-contact-person' ) ), array( 'https://example.test/administrator-dashboard/?wpcpm_view=sponsors&wpcpm_sponsors_add=1#wpcpm-sponsor-add', 'Nothing was saved. The fields marked below need a change.', 'Kept Example' ) );
$out = follow( $add, array( 'wpcpm_name' => 'New Example' ) );
$new = query_of( $out['to'] );
$new = isset( $new['wpcpm_sponsor'] ) ? $new['wpcpm_sponsor'] : '';
ck( 'added, its page opens at what to do next', array( $out['to'], has( $out['said'], 'The sponsor was added.' ), has( words( $out['html'] ), 'New Example' ) ), array( at( $new, 'sponsor-now' ), true, true ) );

echo "\n== With Sponsor tiers off ==\n";
$tiers = static function ( $on ) {
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array_merge( isset( $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] ) ? (array) $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] : array(), array( WPCPM_Sponsor_Tiers::OPT_LIVE => $on ? '1' : '0' ) );
	next_request();
};
foreach ( array( true, false ) as $on ) {
	$tiers( $on );
	ck( 'the form posts what the old screen\'s posts with the switch ' . ( $on ? 'on' : 'off' ), array( WPCPM_Sponsor_Tiers::live(), posts( record_form( $known ) ) ), array( $on, posts( old_form( $known ) ) ) );
	$last = words( strstr( drawn( array( 'wpcpm_sreport' => (string) $report ) ), 'id="wpcpm-sreport-final"' ) );
	ck( 'and Mark final says ' . ( $on ? 'nothing of the switch' : 'that the company waits for the switch' ), has( $last, 'Sponsor tiers is switched off in Settings' ), ! $on );
	ck( 'and says so under the tier', has( words( part( company_page( $known, 'record' ), 'wpcpm-sponsor-record' ) ), 'only while Sponsor tiers is switched on in Settings' ) );
}

echo "\n== What stays here ==\n";
WPCPM_Sponsor_Members::attach( 10, $known, 'manager', 1 );
$GLOBALS['uid'] = 1;
$private = array( 'PRIVATE-NOTE', 'wpcpm_return_part', 'wpcpm-sponsor-record', 'Only Administrators see them' );
ck( 'the notes are on these pages', array( has( company_page( $known ), 'PRIVATE-NOTE' ), has( company_page( $known, 'record' ), 'PRIVATE-NOTE' ) ), array( true, true ) );
foreach ( array( 1 => 'an Administrator who looks as the company', 10 => 'the company\'s own account' ) as $id => $who ) {
	$sees = array();
	foreach ( array( 'overview', 'sponsorship', 'offers', 'reached', 'mentors', 'company', 'agreement' ) as $view ) {
		next_request();
		$GLOBALS['uid'] = $id;
		request( array( 'wpcpm_view' => $view, WPCPM_Sponsor_Roster::ARG_VIEW => $known ) );
		$drew = run( static function () { return (string) WPCPM_Sponsors_Dashboard::render(); } );
		$sees[] = '' !== $drew['error'] ? 'threw ' . $drew['error'] : ( strlen( (string) $drew['value'] ) > 500 ? array_values( array_filter( $private, static function ( $word ) use ( $drew ) { return has( $drew['value'], $word ); } ) ) : 'drew nothing' );
	}
	ck( "the Sponsor Dashboard shows none of it to $who", $sees, array_fill( 0, 7, array() ) );
}
$GLOBALS['uid'] = 1;

echo "\n== The words ==\n";
$tiers( true );
$all = implode( ' ', array( all_pages( $known ), all_pages( $harbor ), all_pages( $bare ), all_pages( $partner ), $alone, drawn( array( 'wpcpm_sponsors_add' => '1' ) ), company_page( 'spoNOBODY00000001' ) ) );
ck( 'no long dash, no Airtable and no task called a job', preg_match( '/\x{2013}|\x{2014}|Airtable|\bjobs?\b/ui', words( $all ) ), 0 );
$said_by_report = implode( ' ', array_map( static function ( $one ) { return is_array( $one[1] ) ? implode( ' ', $one[1] ) : $one[1]; }, WPCPM_Sponsor_Report_Screen::messages() ) );
ck( 'the word narrative is on no page, and in nothing a report\'s press says', preg_match( '/narrative/i', words( $all ) . ' ' . words( $finished ) . ' ' . $said_by_report ), 0 );
ck( 'and no word sends to the old screen', preg_match( '/Edit form|No account view|Sponsors tab|Accounts tab|wp-admin\/admin\.php/', $all ), 0 );
$twice   = array();
$unknown = array();
foreach ( array( $known, $harbor, $bare ) as $key ) {
	foreach ( array_keys( PAGES ) as $page ) {
		$x   = dom( company_page( $key, $page ) );
		$ids = array();
		foreach ( $x->query( '//*[@id]' ) as $one ) {
			$ids[] = $one->getAttribute( 'id' );
		}
		$twice = array_merge( $twice, array_keys( array_filter( array_count_values( array_diff( $ids, array( '_wpnonce' ) ) ), static function ( $many ) { return $many > 1; } ) ) );
		foreach ( $x->query( '//label[@for]' ) as $one ) {
			if ( ! in_array( $one->getAttribute( 'for' ), $ids, true ) ) {
				$unknown[] = $one->getAttribute( 'for' );
			}
		}
	}
}
ck( 'no id twice on a page', $twice, array() );
ck( 'every label has its box', $unknown, array() );

echo "\n$total checks, $fails failures\n";
exit( $fails > 0 ? 1 : 0 );
