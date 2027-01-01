<?php
/**
 * The Emails pages of the Administrator Dashboard: their addresses, their head and links, and the list of the emails.
 *
 * What each block pins:
 *
 * - **The route**: `?wpcpm_view=emails` opens Email texts, one argument opens the Email log or the Signature and footer,
 *   and every argument starts with `wpcpm_`, since WordPress reads some short names itself. An account that may not manage
 *   the program gets nothing.
 * - **The list**: seven groups by who gets the email, whose numbers add up to every email the site can edit; an email that
 *   needs a look is over them and in its own group too.
 * - **What it never prints**: no word of an edited text, in the list or by a search, since a text can hold a private link.
 *
 * bin/test-administrators-dashboard.php checks the dashboard's own part: the menu's row and which view an address draws.
 *
 * Run from the plugin root:  php bin/test-emails-view.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/emails-world.php';

new_administrator();

echo "=== The route ===\n";

$page = page();
$head = (string) strstr( $page, '</header>', true );

ck( 'the view draws its title under the page\'s name, then the page\'s own messages', array(
	has( $head, 'Administrator Dashboard</h1><p class="wpcpm-head__title">Emails</p>' ),
	has( $page, '</header><!-- the page\'s own messages -->' ),
), array( true, true ) );

preg_match( '#<nav class="wpcpm-ui-pages".*?</nav>#s', $page, $nav );
$nav = $nav[0] ?? '';

ck( 'three links under it lead to the texts, the log and the footer, the texts\' the one shown', array( links_of( $nav ), preg_match_all( '#aria-current="page">([^<]*)<#', $nav, $now ), $now[1] ), array(
	array(
		'Email texts'          => EMAILS,
		'Email log'            => EMAILS . '&wpcpm_emails=log',
		'Signature and footer' => EMAILS . '&wpcpm_emails=footer',
	),
	1,
	array( 'Email texts' ),
) );

foreach ( array( 'log' => 'Email log', 'footer' => 'Signature and footer', 'nothing-here' => 'Email texts' ) as $asked => $name ) {
	preg_match( '#aria-current="page">([^<]*)<#', page( array( 'wpcpm_emails' => $asked ) ), $now );
	ck( "the address that asks for \"$asked\" shows $name", $now[1] ?? '', $name );
}

ck( 'each address, as the other places ask for it', array(
	WPCPM_Emails_View::url(),
	WPCPM_Emails_View::url( 'log' ),
	WPCPM_Emails_View::url( 'footer' ),
	WPCPM_Emails_View::url( 'footer', '', true ),
	WPCPM_Emails_View::url( '', 'invite-student' ),
	WPCPM_Emails_View::url( '', 'invite-student', true ),
	WPCPM_Emails_View::url( '', WPCPM_Mail_Templates::FOOTER ),
), array(
	EMAILS,
	EMAILS . '&wpcpm_emails=log',
	EMAILS . '&wpcpm_emails=footer',
	EMAILS . '&wpcpm_emails=footer&wpcpm_emails_do=edit',
	EMAILS . '&wpcpm_emails_one=invite-student',
	EMAILS . '&wpcpm_emails_one=invite-student&wpcpm_emails_do=edit',
	EMAILS . '&wpcpm_emails=footer',
) );

$GLOBALS['can'] = false;
ck( 'an account that may not manage the program gets nothing of it, on any of the pages', array( page(), page( array( 'wpcpm_emails' => 'log' ) ), page( array( 'wpcpm_emails' => 'footer' ) ), page( array( 'wpcpm_emails_one' => 'invite-student' ) ) ), array( '', '', '', '' ) );
$GLOBALS['can'] = true;

$GLOBALS['tool_out'] = true;
$out                 = WPCPM_Emails_View::shown();
$GLOBALS['tool_out'] = false;
ck( 'the view is there with the tool, and gone on a site that takes the tool out, whose buttons nothing would answer', array( WPCPM_Emails_View::shown(), $out ), array( true, false ) );

echo "\n=== The way to the guide ===\n";

$plain = page() . page( array( 'wpcpm_emails' => 'log' ) ) . page( array( 'wpcpm_emails' => 'footer' ) );

$GLOBALS['wpcpm_guide_page'] = new WP_Post();
WPCPM_Guide_Jobs::forget();

$ways = array();

foreach ( array( 'texts', 'log', 'footer' ) as $asked ) {
	preg_match_all( '/<a class="wpcpm-job-link" href="[^"#]*#([^"]*)">([^<]*)</', page( array( 'wpcpm_emails' => $asked ) ), $found );
	$ways[ $asked ] = array_combine( $found[1], $found[2] );
}

ck( 'each page has one link to its own task in the guide, and none while no guide is published', array( $ways, has( $plain, 'wpcpm-job-link' ) ), array(
	array(
		'texts'  => array( 'edit-an-email' => 'How to do this' ),
		'log'    => array( 'see-what-the-site-sent-to-someone' => 'How to do this' ),
		'footer' => array( 'change-the-signature-footer-or-contact-address' => 'How to do this' ),
	),
	false,
) );

$GLOBALS['wpcpm_guide_page'] = null;
WPCPM_Guide_Jobs::forget();

echo "\n=== Email texts ===\n";

/** The folds of a list: each group's title, its number in words, whether it is open, and its rows' names by their addresses. */
function folds_of( $html ) {
	$out = array();

	foreach ( array_slice( preg_split( '#(?=<section class="wpcpm-ui-fold-card)#', (string) $html ), 1 ) as $fold ) {
		preg_match( '#<h3[^>]*>(.*?)</h3>#s', $fold, $title );
		preg_match( '#<summary[^>]*>(.*?)</summary>#s', $fold, $head );
		preg_match_all( '#<th scope="row"[^>]*><a href="([^"]*)">(.*?)</a>#s', $fold, $rows, PREG_SET_ORDER );

		$title         = words_of( $title[1] ?? '' );
		$out[ $title ] = array(
			'phrase' => trim( str_replace( $title, '', words_of( $head[1] ?? '' ) ) ),
			'open'   => 1 === preg_match( '#<details[^>]* open>#', $fold ),
			'rows'   => array(),
		);

		foreach ( $rows as $row ) {
			parse_str( (string) parse_url( html_entity_decode( $row[1], ENT_QUOTES | ENT_HTML5 ), PHP_URL_QUERY ), $query );
			$out[ $title ]['rows'][ $query['wpcpm_emails_one'] ?? '?' ] = words_of( $row[2] );
		}
	}

	return $out;
}

/** One row of the list, by its email's id. */
function row_of( $html, $id ) {
	foreach ( preg_split( '#(?=<tr\b)#', (string) $html ) as $row ) {
		if ( has( $row, 'wpcpm_emails_one=' . $id . '"' ) || has( $row, 'wpcpm_emails_one=' . $id . '&' ) ) {
			return (string) strstr( $row, '</tr>', true );
		}
	}

	return '';
}

$all    = WPCPM_Mail_Templates::all();
$labels = array_map( static function ( $entry ) { return $entry['label']; }, $all );
$list   = page();
$folds  = folds_of( $list );
$groups = array( 'To students', 'To mentors', 'To institution members', 'To sponsor members', 'To Administrators', 'To applicants with no account', 'To several kinds of people' );
$rows   = array();

foreach ( $folds as $fold ) {
	$rows += $fold['rows'];
}

ck( 'under the title: what the page is, and where the people who get the emails about what is new are set', array(
	has( words_of( $list ), 'The emails this site sends, and what each one says. One nobody edited is sent in its original words. Who gets the emails about new applications, signed agreements and reports is set in Settings > Who is emailed.' ),
	links_of( strstr( $list, '</header>', true ) )['Settings > Who is emailed'] ?? '',
), array( true, WPCPM_Settings_View::card_url( 'who-is-emailed' ) ) );
ck( 'seven groups, each named by who gets its emails, in their order and closed', array( array_keys( $folds ), array_column( $folds, 'open' ) ), array( $groups, array_fill( 0, 7, false ) ) );
ck( 'whose numbers add up to every email the site can edit, each once, by its name', array( array_sum( array_map( static function ( $fold ) { return (int) $fold['phrase']; }, $folds ) ), count( $rows ), array_diff_assoc( $labels, $rows ) ), array( count( $all ), count( $all ), array() ) );
ck( 'and each number is its rows\'', array_map( static function ( $fold ) { return $fold['phrase']; }, $folds ), array_map( static function ( $fold ) { return count( $fold['rows'] ) . ' emails'; }, $folds ) );
ck( 'an email stands under the people it goes to, and one that goes to several kinds of them under the last', array( isset( $folds['To students']['rows']['invite-student'] ), isset( $folds['To several kinds of people']['rows']['session-reminder'] ) ), array( true, true ) );
ck( 'the count over them', has( words_of( $list ), count( $all ) . ' emails, 0 edited.' ), true );

$row = row_of( $list, 'session-reminder' );
ck( 'a row says the email\'s name, what sends it and to whom, its state and that nobody edited it', words_of( $row ), $all['session-reminder']['label'] . ' ' . $all['session-reminder']['trigger'] . ' Not edited Never' );
ck( 'and what it goes to is the email\'s own page', links_of( $row ), array( $all['session-reminder']['label'] => EMAILS . '&wpcpm_emails_one=session-reminder' ) );

$form = forms_of( $list )['get'] ?? '';
preg_match_all( '#<label[^>]*>(.*?)</label>#s', $form, $fields );
preg_match_all( '#<option value="([^"]*)"[^>]*>([^<]*)</option>#', $form, $options );
ck( 'the fields that narrow the list are in view: Find an email, State and Show, sent by GET to the same view', array( array_map( 'words_of', $fields[1] ), array_combine( $options[1], $options[2] ), has( $form, '>Show</button>' ), fields_of( $form ) ), array(
	array( 'Find an email', 'State' ),
	array( '' => 'All', 'unedited' => 'Not edited', 'edited' => 'Edited', 'changed' => 'Original changed', 'set-aside' => 'Edit set aside' ),
	true,
	array( 'wpcpm_view' => 'emails', 'wpcpm_emails_find' => '' ),
) );

ck( 'under Find an email, what it searches, tied to the box', array( preg_match( '#<input type="search"[^>]*aria-describedby="wpcpm-emails-find-hint"#', $form ), has( $form, 'id="wpcpm-emails-find-hint">Searches the name, the subject and when it is sent.</p>' ) ), array( 1, true ) );

// Three edits, each with a private word in it: one that stands, one whose shipped text an update changed since, and one an
// update left without what the email needs. The names of the people who saved them are the list's to say; their words are not.
$GLOBALS['users'][50] = new WP_User( 50, 'Otto Example', 'otto@example.org', array( 'administrator' ) );
edit_as( 'invite-student', 'PRIVATE-MARKER {site_name}', "PRIVATE-MARKER https://example.test/private\n\n{set_password_link}", null, 50 );
edit_as( 'session-reminder', 'PRIVATE-MARKER', 'PRIVATE-MARKER ' . $all['session-reminder']['body'], md5( 'an older shipped text' ), 50 );
edit_as( 'invite-mentor', 'PRIVATE-MARKER', 'PRIVATE-MARKER, and no link to set a password', null, 999 );
ck( 'the three edits are what the checks below need them to be', array( WPCPM_Mail_Templates::state( 'invite-student' )['state'], WPCPM_Mail_Templates::state( 'session-reminder' )['state'], WPCPM_Mail_Templates::state( 'invite-mentor' )['state'] ), array( 'edited', 'changed', 'set-aside' ) );

$list  = page();
$folds = folds_of( $list );
$look  = $folds['Needs a look'] ?? array();
ck( 'Needs a look stands over the groups, open, with the edit an update set aside and the one whose shipped text has changed', array( array_keys( $folds ), $look ), array( array_merge( array( 'Needs a look' ), $groups ), array( 'phrase' => '2 emails', 'open' => true, 'rows' => array( 'invite-mentor' => $labels['invite-mentor'], 'session-reminder' => $labels['session-reminder'] ) ) ) );
ck( 'and each is in its own group too, so the groups\' numbers still add up', array( isset( $folds['To mentors']['rows']['invite-mentor'] ), isset( $folds['To several kinds of people']['rows']['session-reminder'] ), array_sum( array_map( static function ( $fold ) { return (int) $fold['phrase']; }, array_diff_key( $folds, array( 'Needs a look' => 0 ) ) ) ) ), array( true, true, count( $all ) ) );
ck( 'the count says how many hold an edit, the one set aside included', has( words_of( $list ), count( $all ) . ' emails, 3 edited.' ), true );
ck( 'a changed one is amber, one set aside red, each in words; an edit that stands is plain', array(
	has( row_of( $list, 'session-reminder' ), WPCPM_UI::tag( 'Original changed', 'amber' ) ),
	has( row_of( $list, 'invite-mentor' ), WPCPM_UI::tag( 'Edit set aside', 'red' ) ),
	has( words_of( row_of( $list, 'invite-student' ) ), ' Edited ' . wp_date( 'j M Y, H:i', 1790000000 ) . ', by Otto Example' ),
	has( row_of( $list, 'invite-student' ), 'wpcpm-status' ),
	has( words_of( row_of( $list, 'invite-mentor' ) ), ', by an account since removed' ),
), array( true, true, true, false, true ) );

ck( 'the folds stand together in one block of the page, so they are as near each other as the folds of a list', array( substr_count( $list, '<div class="wpcpm-emails__groups"><section class="wpcpm-ui-fold-card' ), substr_count( (string) strstr( $list, '<div class="wpcpm-emails__groups">' ), '<section class="wpcpm-ui-fold-card' ) ), array( 1, 8 ) );
ck( 'no word of an edited text is on the list', has( $list, 'PRIVATE-MARKER' ) || has( $list, 'example.test/private' ), false );

foreach ( array( 'example.test/private', 'and no link to set a password' ) as $words ) {
	$found = page( array( 'wpcpm_emails_find' => $words ) );
	ck( "a search for \"$words\" with no result says that it looked in the whole list", has( words_of( $found ), 'No email matches. Searched for "' . $words . '" in the whole list.' ), true );
	ck( "and a search for \"$words\" finds nothing, and says only what was typed", array( folds_of( $found ), has( words_of( $found ), '0 emails match.' ), has( words_of( $found ), 'No email matches.' ), substr_count( $found, $words ) ), array( array(), true, true, 4 ) );
}

ck( 'nor is a word that only an original body holds found', folds_of( page( array( 'wpcpm_emails_find' => 'replaces the link in the ones before it' ) ) ), array() );

// The subject is searched as it is sent now: an edit's own, and the original of one nobody edited or one set aside.
$rows_of = static function ( $html ) { return array_merge( array(), ...array_values( array_map( static function ( $fold ) { return array_keys( $fold['rows'] ); }, folds_of( $html ) ) ) ); };
$found   = page( array( 'wpcpm_emails_find' => 'private-marker' ) );
ck( 'a search by a word of the subject finds the emails sent under it, and the list prints no subject', array( $rows_of( $found ), has( $found, 'PRIVATE-MARKER' ) ), array( array( 'invite-student', 'session-reminder' ), false ) );
ck( 'the original subject is searched where it is the one sent', array( has( $all['call-reminder-student']['label'] . $all['call-reminder-student']['trigger'], 'your call with' ), $rows_of( page( array( 'wpcpm_emails_find' => 'reminder: your call with' ) ) ) ), array( false, array( 'call-reminder-student', 'call-reminder-mentor' ) ) );

$found = page( array( 'wpcpm_emails_find' => '  INVITATION: ' ) );
$folds = folds_of( $found );
ck( 'a search by a name, whatever its capitals and the spaces around it, opens the groups that match and leaves out the rest', array(
	array_diff( array( 'To students', 'To mentors' ), array_keys( $folds ) ),
	in_array( false, array_column( $folds, 'open' ), true ),
	isset( $folds['Needs a look'] ),
	array_filter( array_merge( ...array_column( $folds, 'rows' ) ), static function ( $name ) { return false === stripos( $name, 'invitation:' ); } ),
	has( words_of( $found ), array_sum( array_map( static function ( $fold ) { return count( $fold['rows'] ); }, $folds ) ) . ' emails match.' ),
), array( array(), false, false, array(), true ) );
ck( 'the search is in its box, and named under the fields with a link that takes it off', array( has( $found, 'value="INVITATION:"' ), links_of( $found )['Find an email: INVITATION:'] ?? '', links_of( $found )['Clear all'] ?? '' ), array( true, EMAILS, EMAILS ) );
ck( 'the way to an email carries the search, so the way back leads to the list as it stood', links_of( row_of( $found, 'invite-student' ) )[ $labels['invite-student'] ] ?? '', EMAILS . '&wpcpm_emails_one=invite-student&wpcpm_emails_find=INVITATION%3A' );

$who = folds_of( page( array( 'wpcpm_emails_find' => 'applicant (no account)' ) ) );
ck( 'a search by who gets it finds their emails', array( count( $who['To applicants with no account']['rows'] ?? array() ) ), array( count( array_filter( $all, static function ( $entry ) { return 'applicant' === $entry['audience']; } ) ) ) );
ck( 'and a search by what sends it finds that email', isset( folds_of( page( array( 'wpcpm_emails_find' => 'a day before a group session' ) ) )['To several kinds of people']['rows']['session-reminder'] ), true );

$edited = page( array( 'wpcpm_emails_state' => 'edited' ) );
$rest   = page( array( 'wpcpm_emails_state' => 'unedited' ) );
$needs  = page( array( 'wpcpm_emails_state' => 'changed' ) );
$aside  = page( array( 'wpcpm_emails_state' => 'set-aside' ) );
$names  = $rows_of;
ck( 'State Edited keeps every email that holds an edit', array( $names( $edited ), has( words_of( $edited ), '3 emails match.' ), has( $edited, '<option value="edited" selected' ) ), array( array( 'invite-student', 'invite-mentor', 'session-reminder' ), true, true ) );
ck( 'State Not edited keeps the others', array( count( $names( $rest ) ), array_intersect( $names( $rest ), $names( $edited ) ) ), array( count( $all ) - 3, array() ) );
ck( 'State Original changed and State Edit set aside keep the one each, under its own group', array( $names( $needs ), array_keys( folds_of( $needs ) ), has( words_of( $needs ), '1 email matches.' ), links_of( $needs )['State: Original changed'] ?? '', $names( $aside ), links_of( $aside )['State: Edit set aside'] ?? '' ), array( array( 'session-reminder' ), array( 'To several kinds of people' ), true, EMAILS, array( 'invite-mentor' ), EMAILS ) );
ck( 'the two together narrow by both, and each link takes off its own', array( $names( page( array( 'wpcpm_emails_state' => 'changed', 'wpcpm_emails_find' => 'group session' ) ) ), links_of( page( array( 'wpcpm_emails_state' => 'changed', 'wpcpm_emails_find' => 'group session' ) ) )['State: Original changed'] ?? '' ), array( array( 'session-reminder' ), EMAILS . '&wpcpm_emails_find=group%20session' ) );
ck( 'a state that is none of them narrows nothing', count( $names( page( array( 'wpcpm_emails_state' => 'nothing-here' ) ) ) ), count( $all ) + 2 );
ck( 'the list takes a stylesheet of its own, for its rows on a phone', in_array( WPCPM_Emails_View::STYLE, $GLOBALS['styles'], true ), true );
ck( 'and it says "original" and "edited", never what a plugin ships', 1 === preg_match( '/\bship/i', words_of( $list . $found . $edited ) ), false );
ck( 'nothing it says holds a long dash', 1 === preg_match( '/\x{2013}|\x{2014}/u', $list . $found . $edited ), false );

finish();
