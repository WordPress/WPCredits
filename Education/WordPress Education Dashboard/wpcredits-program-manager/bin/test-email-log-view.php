<?php
/**
 * The Email log on the Administrator Dashboard: every email the site sent in the last 30 days, and what narrows it.
 *
 * What each block pins:
 *
 * - **A row**: when, in the site's time zone; the person, linked, and the address in full; the email, its subject, its area
 *   and the kind of person; the status in words, the Test mark, and why one failed.
 * - **Narrowing**: each field alone, dates given with When left empty, and a value no field offers. What the page prints as
 *   chosen is what is applied, and each choice comes off alone.
 * - **Pages**: 20 rows, 50 or 100 when asked, and every page's link keeps what is chosen.
 * - **A person's link**: where their account is now, by the role it holds now.
 * - **What is never there**: a sent text, core's list table, and the log for anyone who is not an Administrator.
 *
 * The rows are the log's own, in a table SQLite holds. Every address is an example's and nothing is sent.
 *
 * Run from the plugin root:  php bin/test-email-log-view.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/emails-world.php';

/** The page's own address, which every link of it starts with. */
const LOG = EMAILS . '&wpcpm_emails=log';

new_administrator();

/** An email in the log: what a row holds unless the check says otherwise. */
function logged( array $row ) {
	WPCPM_Mail_Log::add( $row + array( 'sent_at' => '2026-10-07 12:00:00', 'to_email' => 'ada@example.test', 'recipient_type' => 'student', 'module' => 'calls', 'template' => 'call-booked-mentor', 'subject' => 'Call booked', 'status' => 'sent' ) );
}

/** The log's page with these of its own arguments, each without its `wpcpm_log_`. */
function log_page( array $asked = array() ) {
	$query = array( 'wpcpm_emails' => 'log' );

	foreach ( $asked as $name => $value ) {
		$query[ 'wpcpm_log_' . $name ] = $value;
	}

	return page( $query );
}

/** The rows of a page, each cell's words. */
function rows_of( $html ) {
	preg_match_all( '#<tr\b[^>]*>(.*?)</tr>#s', preg_match( '#<tbody\b.*?</tbody>#s', (string) $html, $body ) ? $body[0] : '', $rows );

	return array_map(
		static function ( $row ) {
			preg_match_all( '#<t[hd]\b[^>]*>(.*?)</t[hd]>#s', $row, $cells );

			// An address holds places where a long one may break, which are no words.
			return array_map( static function ( $cell ) { return words_of( str_replace( '<wbr>', '', $cell ) ); }, $cells[1] );
		},
		$rows[1]
	);
}

/** The addresses a page lists, in its order. */
function listed( $html ) {
	return preg_match_all( '#[a-z.+]+@example\.test#', implode( "\n", array_column( rows_of( $html ), 1 ) ), $found ) ? $found[0] : array();
}

/** What a field of the page holds: a select's chosen option, or a box's text; null for a field that is not there. */
function holds( $html, $name ) {
	$form = forms_of( $html )['get'] ?? '';

	if ( preg_match( '#<select\b[^>]*\sname="wpcpm_log_' . $name . '".*?</select>#s', $form, $select ) ) {
		return preg_match( '#<option value="([^"]*)"[^>]*\sselected#', $select[0], $m ) ? $m[1] : '';
	}

	return preg_match( '#<input\b[^>]*\sname="wpcpm_log_' . $name . '"[^>]*>#', $form, $input ) && preg_match( '#\svalue="([^"]*)"#', $input[0] . ' value=""', $m ) ? $m[1] : null;
}

/** What is chosen, as the page says it: each choice's words => the address that takes it off. */
function chosen_on( $html ) {
	return preg_match( '#<ul class="wpcpm-ui-chosen__items".*?</ul>#s', (string) $html, $list ) ? links_of( $list[0] ) : array();
}

/** What each status means, as the page explains it. */
const SENT_MEANS        = 'Handed to the mail server: the site passed the email on, which does not mean it reached the inbox.';
const UNCONFIRMED_MEANS = 'Not confirmed: the site handed the email over and got no word back.';
const FAILED_MEANS      = 'Failed: the email was not sent. Where a reason came back, its row gives it.';

/** The line that explains the statuses, '' for none. */
function status_words( $html ) {
	return preg_match( '#<p class="[^"]*wpcpm-emails__statuses"[^>]*>.*?</p>#s', (string) $html, $line ) ? words_of( str_replace( array( '<strong>', '</strong>' ), '', $line[0] ) ) : '';
}

// The rows here are of October, so a page must not run the cleanup over them: it ran a moment ago.
$GLOBALS['opts'][ WPCPM_Mail_Log::OPT_PURGED ] = time();

$GLOBALS['users'][107] = new WP_User( 107, 'Ada Example', 'ada@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['users'][108] = new WP_User( 108, 'Ben Example', 'ben@example.test', array( WPCPM_Roles::ROLE_MENTOR ) );

echo "=== A row ===\n";

// 23:30 UTC on 9 October is 01:30 on 10 October in Warsaw, the site's time zone.
logged( array( 'sent_at' => '2026-10-09 23:30:00', 'user_id' => 107, 'to_name' => 'Ada Example' ) );
$html = log_page();
$rows = rows_of( $html );
ck( 'the page is the Email log, one of the three pages', array( 1 === preg_match( '#<a [^>]*aria-current="page"[^>]*>Email log</a>#', $html ), has( $html, '<h2 class="screen-reader-text">Email log</h2>' ) ), array( true, true ) );
ck( 'its first line says what it holds, a failed one too', has( words_of( strstr( $html, '</header>', true ) ), 'Every email the site tried to send in the last 30 days, newest first.' ), true );
ck( 'under the fields, what the status on the page means, and no other', array( status_words( $html ), strpos( $html, '</form>' ) < strpos( $html, 'wpcpm-emails__statuses' ), strpos( $html, 'wpcpm-emails__statuses' ) < strpos( $html, '1 email matches.' ) ), array( SENT_MEANS, true, true ) );
ck( 'a row says when in the site\'s time, the person and the address, the email and its subject, the area and the kind of person, and the status', $rows, array( array( '10 Oct 2026, 01:30', 'Ada Example ada@example.test', 'Call booked, to the mentor Call booked', 'Mentor calls Student', 'Handed to the mail server' ) ) );
ck( 'one email matches', has( words_of( $html ), '1 email matches.' ), true );
ck( 'nothing is chosen, so there is nothing to take off', chosen_on( $html ), array() );

logged( array( 'sent_at' => '2026-10-06 10:00:00', 'to_email' => 'cleo@example.test', 'template' => 'not-an-email-now', 'module' => 'gone-area', 'recipient_type' => '', 'subject' => '', 'status' => 'failed', 'error' => 'SMTP <connect> failed' ) );
logged( array( 'sent_at' => '2026-10-05 10:00:00', 'to_email' => 'dora@example.test', 'module' => 'sponsors', 'template' => 'offer-low-stock', 'recipient_type' => 'sponsor', 'subject' => 'Codes running low', 'status' => 'unconfirmed', 'is_test' => 1 ) );
$html = log_page();
$rows = rows_of( $html );
ck( 'the newest is first', listed( $html ), array( 'ada@example.test', 'cleo@example.test', 'dora@example.test' ) );
ck( 'a failed email says why, escaped', array( $rows[1][4], has( $html, 'SMTP &lt;connect&gt; failed' ), has( $html, '<connect>' ) ), array( 'Failed SMTP <connect> failed', true, false ) );
ck( 'what was not kept says so, and an email or area the site no longer names is Other', array( $rows[1][1], $rows[1][2], $rows[1][3] ), array( 'cleo@example.test', 'Other email Not recorded', WPCPM_Mail_Catalog::modules()[ WPCPM_Mail_Catalog::MODULE_OTHER ] . ' Not recorded' ) );
ck( 'a test is marked, and a status nobody confirmed is said', $rows[2][4], 'Not confirmed Test' );
ck( 'Failed is red and Not confirmed amber, each a word, and the rest is plain', array( substr_count( $html, 'wpcpm-status--red' ), substr_count( $html, 'wpcpm-status--amber' ), substr_count( $html, 'wpcpm-status--green' ) ), array( 1, 1, 0 ) );

ck( 'each status on the page is explained once, in the order of the Status field', status_words( $html ), SENT_MEANS . ' ' . FAILED_MEANS . ' ' . UNCONFIRMED_MEANS );
ck( 'the status asked for is explained even where no email has it, and a list with none explains none', array( status_words( log_page( array( 'status' => 'unconfirmed', 'find' => 'nobody' ) ) ), status_words( log_page( array( 'find' => 'nobody' ) ) ), status_words( log_page( array( 'status' => 'failed' ) ) ) ), array( UNCONFIRMED_MEANS, '', FAILED_MEANS ) );
ck( 'a row keeps its subject on a phone: nothing marks one to be hidden', array( has( $html, 'wpcpm-emails__named' ), has( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/emails-view.css' ), 'wpcpm-emails__named' ) ), array( false, false ) );

echo "\n=== Narrowing ===\n";

$form = forms_of( $html )['get'] ?? '';
preg_match_all( '#<label\b[^>]*>(.*?)</label>#s', $form, $labels );
preg_match_all( '#\sname="([^"]*)"#', $form, $names );
ck( 'every field is in view, the two dates last, right after When, then Show', array( array_map( 'words_of', $labels[1] ), 1 === preg_match( '#Show</button>\s*</div>\s*</div>\s*</form>\z#', $form ) ), array( array( 'Person or subject', 'Email', 'Status', 'Area', 'Recipient type', 'When', 'From date', 'To date' ), true ) );
preg_match( '#<div class="wpcpm-emails__dates" role="group" aria-labelledby="wpcpm-log-dates">(.*)<div class="wpcpm-ui-narrow__send">#s', $form, $dates );
ck( 'the two dates stand together under one name, Dates', array( words_of( $dates[1] ?? '' ), substr_count( $dates[1] ?? '', 'type="date"' ), has( $dates[1] ?? '', 'id="wpcpm-log-dates"' ) ), array( 'Dates From date To date', 2, true ) );
ck( 'the form is read by GET, names the page, carries no nonce, and no name of it is one WordPress reads itself', array( array_values( array_diff( $names[1], preg_grep( '/^wpcpm_/', $names[1] ) ) ), has( $form, 'name="wpcpm_view" value="emails"' ), has( $form, 'name="wpcpm_emails" value="log"' ), has( $form, 'nonce' ) ), array( array(), true, true, false ) );

$all    = array( 'ada@example.test', 'cleo@example.test', 'dora@example.test' );
$narrow = array(
	'a person\'s name'                    => array( array( 'find' => ' ada ex ' ), array( 'ada@example.test' ) ),
	'an address'                          => array( array( 'find' => 'dora@' ), array( 'dora@example.test' ) ),
	'a subject\'s words'                  => array( array( 'find' => 'running low' ), array( 'dora@example.test' ) ),
	'Email'                               => array( array( 'email' => 'offer-low-stock' ), array( 'dora@example.test' ) ),
	'Status, Handed to the mail server'   => array( array( 'status' => 'sent' ), array( 'ada@example.test' ) ),
	'Status, Failed'                      => array( array( 'status' => 'failed' ), array( 'cleo@example.test' ) ),
	'Status, Test'                        => array( array( 'status' => 'test' ), array( 'dora@example.test' ) ),
	'Area'                                => array( array( 'area' => 'calls' ), array( 'ada@example.test' ) ),
	'Recipient type'                      => array( array( 'type' => 'sponsor' ), array( 'dora@example.test' ) ),
	'Email, Other email: every one the list calls so' => array( array( 'email' => 'other' ), array( 'cleo@example.test' ) ),
	'Area, Other: every one the list calls so' => array( array( 'area' => 'other' ), array( 'cleo@example.test' ) ),
	'the two dates the wrong way round'   => array( array( 'from' => '2026-10-06', 'to' => '2026-10-05' ), array( 'cleo@example.test', 'dora@example.test' ) ),
	'From and To, a whole day of the site' => array( array( 'when' => 'range', 'from' => '2026-10-10', 'to' => '2026-10-10' ), array( 'ada@example.test' ) ),
	'From and To with When left empty'    => array( array( 'from' => '2026-10-05', 'to' => '2026-10-06' ), array( 'cleo@example.test', 'dora@example.test' ) ),
	'To alone'                            => array( array( 'to' => '2026-10-05' ), array( 'dora@example.test' ) ),
	'two fields together'                 => array( array( 'area' => 'sponsors', 'status' => 'sent' ), array() ),
	'a value no field offers'             => array( array( 'area' => 'nowhere', 'type' => 'nobody', 'status' => 'lost', 'email' => 'nothing', 'when' => 'never' ), $all ),
	'dates, whatever When was'            => array( array( 'when' => 'today', 'from' => '2026-10-05', 'to' => '2026-10-06' ), array( 'cleo@example.test', 'dora@example.test' ) ),
	'the dates given, with none given'    => array( array( 'when' => 'range' ), $all ),
	'dates that are not dates'            => array( array( 'from' => 'yesterday', 'to' => '2026-13-40' ), $all ),
);

foreach ( $narrow as $words => $case ) {
	$html = log_page( $case[0] );
	ck( 'narrowed by ' . $words, array( listed( $html ), has( words_of( $html ), 1 === count( $case[1] ) ? '1 email matches.' : count( $case[1] ) . ' emails match.' ) ), array( $case[1], true ) );
}

$html = log_page( array( 'from' => '2026-10-05', 'to' => '2026-10-06' ) );
ck( 'dates given with When empty: When says so, and the boxes hold the dates', array( holds( $html, 'when' ), has( $html, '<option value="range" selected>The dates given</option>' ), holds( $html, 'from' ), holds( $html, 'to' ) ), array( 'range', true, '2026-10-05', '2026-10-06' ) );
$html = log_page( array( 'when' => 'today', 'from' => '2026-10-05', 'to' => '2026-10-06' ) );
ck( 'dates given beside another When count, and When says so', array( holds( $html, 'when' ), holds( $html, 'from' ), holds( $html, 'to' ), array_keys( chosen_on( $html ) ) ), array( 'range', '2026-10-05', '2026-10-06', array( 'From date: October 5, 2026', 'To date: October 6, 2026' ) ) );
$html = log_page( array( 'from' => '2026-10-06', 'to' => '2026-10-05' ) );
ck( 'dates the wrong way round change places, in the boxes and among the choices too', array( holds( $html, 'from' ), holds( $html, 'to' ), chosen_on( $html ) ), array( '2026-10-05', '2026-10-06', array( 'From date: October 5, 2026' => LOG . '&wpcpm_log_to=2026-10-06', 'To date: October 6, 2026' => LOG . '&wpcpm_log_from=2026-10-05' ) ) );
ck( 'and in an address that leads to the log', WPCPM_Email_Log_View::address( array( 'from' => '2026-10-06', 'to' => '2026-10-05' ) ), LOG . '&wpcpm_log_from=2026-10-05&wpcpm_log_to=2026-10-06' );
$html = log_page( array( 'when' => 'today', 'from' => 'yesterday' ) );
ck( 'a date that is not one leaves When as it was chosen', array( holds( $html, 'when' ), holds( $html, 'from' ), array_keys( chosen_on( $html ) ) ), array( 'today', '', array( 'When: Today' ) ) );
$html = log_page( array( 'when' => 'range' ) );
ck( 'and The dates given with no date is Any time again', array( holds( $html, 'when' ), chosen_on( $html ) ), array( '', array() ) );
$html = log_page( $narrow['a value no field offers'][0] + array( 'from' => 'yesterday' ) );
ck( 'and a value no field offers, or a date that is not one, is in no field and among no choices', array( holds( $html, 'area' ), holds( $html, 'type' ), holds( $html, 'status' ), holds( $html, 'email' ), holds( $html, 'when' ), holds( $html, 'from' ), chosen_on( $html ) ), array( '', '', '', '', '', '', array() ) );

$html = log_page( array( 'find' => 'a & b', 'email' => 'call-booked-mentor', 'from' => '2026-10-05', 'to' => '2026-10-10' ) );
ck( 'each choice is said in words and comes off alone; dates are two choices, not three', chosen_on( $html ), array(
	'Person or subject: a & b'          => LOG . '&wpcpm_log_email=call-booked-mentor&wpcpm_log_from=2026-10-05&wpcpm_log_to=2026-10-10',
	'Email: Call booked, to the mentor' => LOG . '&wpcpm_log_find=a%20%26%20b&wpcpm_log_from=2026-10-05&wpcpm_log_to=2026-10-10',
	'From date: October 5, 2026'        => LOG . '&wpcpm_log_find=a%20%26%20b&wpcpm_log_email=call-booked-mentor&wpcpm_log_to=2026-10-10',
	'To date: October 10, 2026'         => LOG . '&wpcpm_log_find=a%20%26%20b&wpcpm_log_email=call-booked-mentor&wpcpm_log_from=2026-10-05',
) );
ck( 'and Clear all leads to the whole log', links_of( $html )['Clear all'] ?? '', LOG );
$html = log_page( array( 'find' => 'nobody', 'area' => 'wordpress' ) );
ck( 'when nothing matches the page says so, and the fields still hold what was asked', array( has( words_of( $html ), '0 emails match.' ), has( words_of( $html ), 'No email matches.' ), has( $html, '<table' ), holds( $html, 'find' ), holds( $html, 'area' ) ), array( true, true, false, 'nobody', 'wordpress' ) );

// When, in the site's time zone: Today from its midnight, whole local days for From and To.
$now    = strtotime( '2026-10-10 08:00:00 UTC' ); // 10:00 in Warsaw.
$ranges = array(
	'Today runs from the site\'s midnight, in UTC' => array( array( 'today', '', '' ), '2026-10-09 22:00:00', '' ),
	'the last 7 days count back from now'          => array( array( '7', '', '' ), '2026-10-03 08:00:00', '' ),
	'the last 30 days count back from now'         => array( array( '30', '', '' ), '2026-09-10 08:00:00', '' ),
	'From and To take whole days of the site'      => array( array( 'range', '2026-10-01', '2026-10-02' ), '2026-09-30 22:00:00', '2026-10-02 22:00:00' ),
	'a date that is not one is left out'           => array( array( 'range', 'yesterday', '2026-13-40' ), '', '' ),
	'and no choice is the 30 days the log keeps'   => array( array( '', '', '' ), '', '' ),
);

foreach ( $ranges as $words => $case ) {
	ck( $words, WPCPM_Email_Log_View::range( $case[0][0], $case[0][1], $case[0][2], $now ), array( 'from' => $case[1], 'to' => $case[2] ) );
}

echo "\n=== The Email field, with the script and without ===\n";

$form = forms_of( log_page() )['get'] ?? '';
preg_match( '#<select\b[^>]*\sname="wpcpm_log_email".*?</select>#s', $form, $select );
preg_match_all( '#<option value="([^"]*)"[^>]*>([^<]*)</option>#', $select[0] ?? '', $options );
$choices = array_combine( array_map( 'html_entity_decode', $options[1] ), array_map( 'html_entity_decode', $options[2] ) );
$names   = array_values( array_slice( $choices, 1 ) );
$sorted  = $names;
usort( $sorted, array( 'WPCPM_Dashboards', 'compare_names' ) );
ck( 'without the script it is a plain select: Every email, then every email of the catalog and Other email, A to Z', array( array_slice( $choices, 0, 1 ), count( $names ), $names === $sorted, in_array( 'Other email', $names, true ) ), array( array( '' => 'Every email' ), count( WPCPM_Mail_Catalog::emails() ) + 1, true, true ) );
ck( 'and the page loads the script that turns it into one field to type and pick', in_array( WPCPM_Dashboards::SWITCHER_SCRIPT, $GLOBALS['scripts'], true ), true );

$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );

if ( '' === $node ) {
	echo "skip the Email field was not run: node is not on the path\n";
} else {
	$found   = array_values( array_filter( $choices, static function ( $label ) { return false !== stripos( $label, 'call' ); } ) );
	$process = proc_open( escapeshellarg( $node ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'bin/js/emails-field.js' ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'assets/js/switcher.js' ) . ' - 2>&1', array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ) ), $pipes );
	fwrite( $pipes[0], (string) json_encode( array( 'html' => $form, 'name' => 'wpcpm_log_email', 'query' => 'call' ) ) );
	fclose( $pipes[0] );
	$did = json_decode( (string) stream_get_contents( $pipes[1] ), true );
	fclose( $pipes[1] );
	proc_close( $process );

	ck( 'with it, typing narrows the list and says how many, and Enter picks the first, which the form sends', array( $did['wired']['select_hidden'] ?? null, $did['typed'] ?? null, $did['picked']['sent'] ?? null ), array( true, array( 'listed' => $found, 'said' => 'Emails in the list: ' . count( $found ) ), array( (string) array_search( $found[0] ?? '', $choices, true ) ) ) );
	ck( 'and a list that names no label is left a plain select: the control for the check above', $did['unwired'] ?? null, array( 'select_hidden' => false, 'combo_shown' => false ) );
}

echo "\n=== Pages ===\n";

for ( $i = 0; $i < 51; $i++ ) {
	logged( array( 'sent_at' => gmdate( 'Y-m-d H:i:s', strtotime( '2026-10-01 12:00:00 UTC' ) - 60 * $i ), 'to_email' => 'many@example.test', 'module' => 'sponsors', 'template' => 'offer-low-stock', 'recipient_type' => 'sponsor', 'subject' => 'Codes, row ' . $i ) );
}

$html  = log_page( array( 'find' => 'Codes, row' ) );
$links = links_of( $html );
ck( '20 rows a page, and the line under them says which', array( count( rows_of( $html ) ), has( words_of( $html ), '1 to 20 of 51' ), has( words_of( $html ), '51 emails match.' ), has( words_of( $html ), 'Page 1 of 3' ) ), array( 20, true, true, true ) );
ck( 'the next page and the sizes keep what is chosen', array( $links['Next'] ?? '', $links['50'] ?? '' ), array( LOG . '&wpcpm_log_find=Codes%2C%20row&wpcpm_log_page=2&wpcpm_log_rows=20', LOG . '&wpcpm_log_find=Codes%2C%20row&wpcpm_log_rows=50' ) );
$html = page( $links['Next'] ?? '' );
ck( 'the next page goes on where the first ended', array( rows_of( $html )[0][2] ?? '', has( words_of( $html ), '21 to 40 of 51' ) ), array( 'Codes running low Codes, row 20', true ) );
$html = log_page( array( 'find' => 'Codes, row', 'page' => '9' ) );
ck( 'a page past the last is the last', array( count( rows_of( $html ) ), has( words_of( $html ), '41 to 51 of 51' ), has( words_of( $html ), 'Page 3 of 3' ) ), array( 11, true, true ) );
ck( '50 rows when they are asked for, and kept for the person', array( count( rows_of( page( $links['50'] ?? '' ) ) ), count( rows_of( log_page() ) ) ), array( 50, 50 ) );
new_administrator();
ck( 'and for that person alone', count( rows_of( log_page() ) ), 20 );

echo "\n=== A person's link ===\n";

/** The Accounts tab of a wp-admin screen, found by the account's address. */
function accounts_url( $screen, $email ) {
	return 'https://example.test/wp-admin/admin.php?page=wpcpm-' . $screen . '&tab=accounts&s=' . rawurlencode( $email ) . '#wpcpm-accounts-list';
}

$editor = 'https://example.test/wp-admin/user-edit.php?user_id=';
$people = array(
	110 => array( 'Eli Example', 'eli.new@example.test', array( WPCPM_Roles::ROLE_MENTOR ), array(), 'student', 'a student who is a mentor now: the mentors\' accounts, by the address the account has now', accounts_url( 'mentors', 'eli.new@example.test' ) ),
	111 => array( 'Fay Example', 'fay@example.test', array(), array( WPCPM_Roles::CAP_MANAGE ), 'other', 'the program\'s capability and no role: the user editor', $editor . 111 ),
	112 => array( 'Gus Example', 'gus@example.test', array( 'administrator' ), array(), 'administrator', 'an Administrator: the Administrators\' accounts', accounts_url( 'administrators', 'gus@example.test' ) ),
	113 => array( 'Hal Example', 'hal+lms@example.test', array( WPCPM_Roles::ROLE_STUDENT, WPCPM_Roles::ROLE_MENTOR ), array(), 'mentor', 'two roles: the one the email went to, the plus in the address encoded', accounts_url( 'mentors', 'hal+lms@example.test' ) ),
	114 => array( 'Ivy Example', 'ivy@example.test', array( WPCPM_Roles::ROLE_MENTOR, 'administrator' ), array( WPCPM_Roles::CAP_MANAGE ), 'administrator', 'a mentor written to as an Administrator: the Administrators\' accounts', accounts_url( 'administrators', 'ivy@example.test' ) ),
	115 => array( 'Jan Example', 'jan@example.test', array( 'subscriber' ), array(), 'other', 'no part in the program: the user editor', $editor . 115 ),
	116 => array( 'Una Example', 'una@example.test', array( WPCPM_Roles::ROLE_STUDENT ), array(), 'student', 'a student: the students\' accounts', accounts_url( 'students', 'una@example.test' ) ),
	117 => array( 'Sol Example', 'sol@example.test', array( WPCPM_Roles::ROLE_SPONSOR ), array(), 'sponsor', 'a sponsor: the sponsors\' accounts', accounts_url( 'sponsors', 'sol@example.test' ) ),
);

foreach ( $people as $id => $one ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, $one[0], $one[1], $one[2], $one[3] );
	logged( array( 'user_id' => $id, 'to_name' => $one[0], 'to_email' => 'old@example.test', 'recipient_type' => $one[4], 'subject' => 'Welcome' ) );
}

logged( array( 'user_id' => 107, 'to_name' => 'Ada Example', 'subject' => 'Welcome' ) );
logged( array( 'user_id' => 110, 'to_name' => 'Eli Example', 'to_email' => 'old@example.test', 'subject' => 'Welcome' ) );
logged( array( 'user_id' => 999, 'to_name' => 'Gone Example', 'subject' => 'Welcome' ) );
logged( array( 'to_name' => 'Guest Example', 'subject' => 'Welcome' ) );

$GLOBALS['cached'] = array();
$html              = log_page( array( 'find' => 'Welcome' ) );
$links             = links_of( $html );

foreach ( $people as $one ) {
	ck( $one[5], $links[ $one[0] ] ?? '', $one[6] );
}

// The accounts table names the anchor. The page does not load it, so the two are held equal here.
preg_match( "/const LIST_ANCHOR = '([^']+)'/", (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-accounts-table.php' ), $anchor );
ck( 'every link to a list of accounts ends at the list', array_values( array_unique( array_filter( array_map( static function ( $href ) { return (string) parse_url( $href, PHP_URL_FRAGMENT ); }, $links ) ) ) ), array( $anchor[1] ?? '' ) );

$asked = $GLOBALS['cached'][0] ?? array();
sort( $asked );
ck( 'an account that is gone, and a person with none, are words and no link', array( has( $html, 'Gone Example' ), has( $html, 'Guest Example' ), isset( $links['Gone Example'] ), isset( $links['Guest Example'] ) ), array( true, true, false, false ) );
ck( 'the accounts of a page are read in one go, each once', array( count( $GLOBALS['cached'] ), $asked ), array( 1, array_merge( array( 107 ), array_keys( $people ), array( 999 ) ) ) );
$GLOBALS['cached'] = array();
log_page( array( 'find' => 'nobody' ) );
ck( 'and a page that names nobody asks for none', $GLOBALS['cached'], array() );

// Once the site keeps the record, the accounts of students, mentors and sponsors are found on the dashboard. Declared
// inside a condition, so that they are there from here on alone.
if ( ! class_exists( 'WPCPM_People' ) ) {
	class WPCPM_People { public static function on_site() { return true; } }
	class WPCPM_Enrollments {
		public static function by_person( $user_id ) { return array( 107 => array( 501, 502 ), 118 => array( 503, 504 ) )[ (int) $user_id ] ?? array(); }
		public static function by_email( $email ) { return 'kim@example.test' === $email ? array( 505 ) : array(); }
		public static function current_of( $user_id, $email = '' ) { return 107 === (int) $user_id ? 501 : 0; }
		public static function get( $post_id ) { return array( 'key' => 'enrSITE0000000' . $post_id ); }
	}
	class WPCPM_Mentor_Records {
		public static function for_user( $user_id ) { return 110 === (int) $user_id ? 601 : 0; }
		public static function get( $post_id ) { return 601 === (int) $post_id ? array( 'key' => 'mntSITE0000000001' ) : null; }
	}
	class WPCPM_Sponsors_Migration { public static function report() { return array( 'complete' => true ); } }
	class WPCPM_Sponsors_Index { public static function is_key( $v ) { return is_string( $v ) && 1 === preg_match( '/^(rec|spo)[A-Za-z0-9]{14}\z/', $v ); } }
	class WPCPM_Sponsor_Members { public static function sponsor_of( $user = null ) { return 117 === (int) $user->ID ? 'spoSITE0000000001' : ''; } }
	class WPCPM_Sponsors { public static function accounts_view_url( $record ) { return WPCPM_Admin_Redirects::sponsors( 'accounts', array( 'wpcpm_sponsor' => $record ) ); } }
}

$GLOBALS['users'][118] = new WP_User( 118, 'Lee Example', 'lee@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['users'][119] = new WP_User( 119, 'Kim Example', 'kim@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
logged( array( 'user_id' => 118, 'to_name' => 'Lee Example', 'subject' => 'Welcome' ) );
logged( array( 'user_id' => 119, 'to_name' => 'Kim Example', 'subject' => 'Welcome' ) );

$html  = log_page( array( 'find' => 'Welcome' ) );
$links = links_of( $html );
ck( 'on a site that keeps the record: a student at their own page, by the enrollment they are in now, else their last, else one held by their address', array( $links['Ada Example'] ?? '', $links['Lee Example'] ?? '', $links['Kim Example'] ?? '' ), array( DASHBOARD . '?wpcpm_view=students&wpcpm_enrollment=enrSITE0000000501', DASHBOARD . '?wpcpm_view=students&wpcpm_enrollment=enrSITE0000000504', DASHBOARD . '?wpcpm_view=students&wpcpm_enrollment=enrSITE0000000505' ) );
ck( 'a student with no enrollment at the user editor, and no student\'s address in a link', array( $links['Una Example'] ?? '', preg_match( '#href="[^"]*(?:ada|lee|kim|una)(?:%40|@)#', $html ) ), array( $editor . 116, 0 ) );
ck( 'a mentor on their own page, and one with no record at the user editor', array( $links['Eli Example'] ?? '', $links['Hal Example'] ?? '' ), array( DASHBOARD . '?wpcpm_view=mentors&wpcpm_mentor=mntSITE0000000001', $editor . 113 ) );
ck( 'and a sponsor on their company\'s page, at its people', $links['Sol Example'] ?? '', DASHBOARD . '?wpcpm_view=sponsors&wpcpm_sponsor=spoSITE0000000001&wpcpm_sponsor_page=accounts#wpcpm-sponsor-people' );

echo "\n=== What is never there ===\n";

// An edit whose text holds a private link, sent as a test: the log keeps that it went, and none of its words.
edit_as( 'call-booked-mentor', 'Subject kept by the log', "Hello {recipient_name}\nPRIVATE-MARKER" );
logged( array( 'subject' => 'Subject kept by the log', 'body' => 'PRIVATE-MARKER', 'message' => 'PRIVATE-MARKER' ) );
$html = log_page( array( 'find' => 'kept by the log' ) );
$code = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-email-log-view.php' );
ck( 'a sent text: the row is there, its body is nowhere, and the page\'s code never asks for a text', array( count( rows_of( $html ) ), has( $html, 'PRIVATE-MARKER' ), has( $code, 'WPCPM_Mail_Templates' ) ), array( 1, false, false ) );
ck( 'nor is it found by its words', count( rows_of( log_page( array( 'find' => 'PRIVATE-MARKER' ) ) ) ), 0 );
ck( 'core\'s list table', class_exists( 'WP_List_Table', false ), false );
$html = log_page();
ck( 'the word module, and an em or en dash', array( preg_match( '/\bmodules?\b/i', words_of( $html ) ), preg_match( '/\x{2013}|\x{2014}/u', $html ) ), array( 0, 0 ) );

$GLOBALS['can'] = false;
ck( 'the log, for anyone who is not an Administrator', log_page(), '' );
$GLOBALS['can'] = true;

echo "\n=== The cleanup, and a site with no log yet ===\n";

logged( array( 'sent_at' => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ), 'to_email' => 'new@example.test' ) );
logged( array( 'sent_at' => gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS ), 'to_email' => 'past@example.test' ) );
$GLOBALS['opts'][ WPCPM_Mail_Log::OPT_PURGED ] = time() - 2 * DAY_IN_SECONDS;
$html                                          = log_page();
ck( 'opening the page runs a cleanup that is a day late, so nothing older than 30 days is listed', array( listed( $html )[0] ?? '', in_array( 'past@example.test', listed( $html ), true ), time() - $GLOBALS['opts'][ WPCPM_Mail_Log::OPT_PURGED ] < 60 ), array( 'new@example.test', false, true ) );

foreach ( array( '7' => 'When: The last 7 days', '30' => 'When: The last 30 days' ) as $days => $words ) {
	$html = log_page( array( 'when' => (string) $days ) );
	ck( 'narrowed by ' . $words, array( listed( $html ), holds( $html, 'when' ), chosen_on( $html ) ), array( array( 'new@example.test' ), (string) $days, array( $words => LOG ) ) );
}

$GLOBALS['wpdb']->drop_mail_log();
WPCPM_Mail_Log::reset();
$html = log_page();
ck( 'with no table the page says so and what to do, keeps the links to its two neighbors, and draws no field and no list', array( has( words_of( $html ), 'The email log is not ready yet. It is created the next time a page of the site loads; if this stays, tell the person who maintains the site.' ), isset( links_of( $html )['Email texts'], links_of( $html )['Signature and footer'] ), has( $html, '<form' ), has( $html, '<table' ) ), array( true, true, false, false ) );

finish();
