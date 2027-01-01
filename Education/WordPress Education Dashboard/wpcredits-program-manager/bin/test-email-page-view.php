<?php
/**
 * One email's page on the Administrator Dashboard, and the signature and footer's: read, test, edit, save and restore.
 *
 * What each block pins:
 *
 * - **Reading**: who gets the email, what sends it and where its edit stands; the email as it is sent now, filled with
 *   example values, footer and all; each button with what it does beside it, before it is pressed.
 * - **Send me a test**: one email, to the person who pressed and to nobody else, and nothing stored; none without the
 *   right or the form's own nonce.
 * - **Editing, saving, restoring**: a refused save comes back to the boxes with what was typed in them and no word of it in
 *   any message; a good one to the reading page. A text comes back out of its box exactly as it is stored.
 * - **Restore the original** deletes the edit its page showed and no other, asked on a page of its own or not.
 * - **A page opened before the site was updated**: its Save stores nothing and its Send me a test sends nothing, and what
 *   was typed is in the boxes of today.
 * - **Signature and footer**: the same pages for the block every email ends with.
 *
 * Every press is made with the fields of the form as drawn, so a form that lost its nonce or its email fails here. The mail
 * is kept in a list and never sent.
 *
 * Run from the plugin root:  php bin/test-email-page-view.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/emails-world.php';

new_administrator();

$GLOBALS['users'][50] = new WP_User( 50, 'Otto Example', 'otto@example.org', array( 'administrator' ) );

/** The email's page, or, with `edit`, its boxes. */
function email_page( $id, $edit = false, array $more = array() ) {
	return page( array( 'wpcpm_emails_one' => $id ) + ( $edit ? array( 'wpcpm_emails_do' => 'edit' ) : array() ) + $more );
}

/** The texts a page shows as they are sent, in their order, decoded: the preview's, then the shipped text's. */
function texts_of( $html ) {
	preg_match_all( '#<pre[^>]*>(.*?)</pre>#s', (string) $html, $found );

	return array_map( static function ( $text ) { return html_entity_decode( $text, ENT_QUOTES | ENT_HTML5 ); }, $found[1] );
}

/** One card of a page, by its id, up to its end. */
function card_of( $html, $id ) {
	return preg_match( '#<section[^>]*id="' . $id . '"[^>]*>.*?</section>#s', (string) $html, $found ) ? $found[0] : '';
}

/** The card that shows a text as it is sent. */
function sample_of( $html ) { return card_of( $html, 'wpcpm-email-sent' ); }

/** What follows that card, on the same page. */
function after_sample( $html ) {
	return '' === sample_of( $html ) ? '' : substr( $html, strpos( $html, sample_of( $html ) ) + strlen( sample_of( $html ) ) );
}

/** The facts of a page: each value's words by its label. */
function facts_of( $html ) {
	preg_match_all( '#<dt>(.*?)</dt><dd[^>]*>(.*?)</dd>#s', (string) $html, $found );

	return array_combine( array_map( 'words_of', $found[1] ), array_map( 'words_of', $found[2] ) );
}

/** An email as it goes out now, filled with its example values, the footer under it: what the page has to show. */
function sent_now( $id ) {
	$mail = WPCPM_Mail_Templates::render( $id, WPCPM_Mail_Templates::example_values( $id ) );

	return array( $mail['subject'], WPCPM_Mail_Templates::add_footer( $mail['body'], null, $id, WPCPM_Mail_Templates::footer_examples( $id ) ) );
}

const TEST_SAYS    = 'Sends this email as it is saved now, filled with example values and marked [Test], to your own address and to nobody else.';
const RESTORE_SAYS = 'Your text is deleted and cannot be brought back. The original text is sent from now on. This sends nothing.';
const WAY_BACK     = array( 'wpcpm_return' => 'dashboard', 'wpcpm_return_view' => 'emails' );

echo "=== One email, reading ===\n";

$all  = WPCPM_Mail_Templates::all();
$page = email_page( 'session-reminder', false, array( 'wpcpm_emails_find' => 'group & session', 'wpcpm_emails_state' => 'edited' ) );
$head = (string) strstr( $page, '</header>', true );
$now  = sent_now( 'session-reminder' );

ck( 'the title is the email\'s name, and under it the way back to the list as it stood', array( has( words_of( $head ), $all['session-reminder']['label'] ), links_of( $head ) ), array( true, array( 'Back to Email texts' => EMAILS . '&wpcpm_emails_find=group%20%26%20session&wpcpm_emails_state=edited' ) ) );
ck( 'the facts: who gets it, when it was last edited and what sends it', facts_of( $page ), array( 'Who gets it' => 'The people it concerns', 'Last edited' => 'Never, this is the original text', 'What sends it' => $all['session-reminder']['trigger'] ) );
ck( 'the email as it is sent now: its subject, its body and the footer, filled with example values', array( has( words_of( $page ), 'As it is sent now' ), has( words_of( $page ), 'Subject: ' . $now[0] ), texts_of( $page ) ), array( true, true, array( $now[1] ) ) );
ck( 'and that it ends with the footer', has( $now[1], "\n-- \n" ), true );

$forms = forms_of( $page );
ck( 'Edit the text leads to the same page\'s boxes, and Send me a test is a form of its own that posts the email\'s id and the way back, and none of its text', array( links_of( $page )['Edit the text'] ?? '', array_keys( $forms ), fields_of( $forms['wpcpm_email_test'] ?? '' ) ), array(
	EMAILS . '&wpcpm_emails_one=session-reminder&wpcpm_emails_do=edit&wpcpm_emails_find=group%20%26%20session&wpcpm_emails_state=edited',
	array( 'wpcpm_email_test' ),
	array( '_wpnonce' => 'nonce:wpcpm_email_test', 'action' => 'wpcpm_email_test', 'wpcpm_email' => 'session-reminder' ) + WAY_BACK + array( 'wpcpm_return_list' => array( 'wpcpm_emails_find' => 'group & session', 'wpcpm_emails_state' => 'edited' ) ),
) );
ck( 'both stand over the sample, and the sample holds the email and nothing else: its subject, its text and the footer', array(
	strpos( $page, '>Edit the text</a>' ) < strpos( $page, 'id="wpcpm-email-sent"' ),
	strpos( $page, 'Send me a test' ) < strpos( $page, 'id="wpcpm-email-sent"' ),
	words_of( sample_of( $page ) ),
), array( true, true, words_of( 'As it is sent now Subject: ' . esc_html( $now[0] ) . ' ' . esc_html( $now[1] ) ) ) );
ck( 'what the test does is said beside it, before the press', array( has( words_of( $forms['wpcpm_email_test'] ?? '' ), 'Send me a test ' . TEST_SAYS ), has( $forms['wpcpm_email_test'] ?? '', 'data-wpcpm-once' ) ), array( true, true ) );
ck( 'an email nobody edited has no Restore the original and no original to compare', array( has( $page, 'Restore the original' ), has( $page, 'The original text' ) ), array( false, false ) );

const WHOSE_LINK = 'The dashboard link in it is each person\'s own.';

ck( 'under it, that the values are examples, and for an email to several kinds of people whose page the link at the end is', array( has( words_of( after_sample( $page ) ), 'It is shown with example values.' ), has( words_of( after_sample( $page ) ), WHOSE_LINK ) ), array( true, true ) );
ck( 'an email to several kinds that has it in its footer says it too', has( words_of( email_page( 'event-joined' ) ), WHOSE_LINK ), true );
ck( 'an email to one kind of people does not say it, nor one whose link is the sponsor\'s for everybody', array( has( words_of( email_page( 'invite-student' ) ), WHOSE_LINK ), has( words_of( email_page( 'offer-low-stock' ) ), WHOSE_LINK ) ), array( false, false ) );
$GLOBALS['opts'][ WPCPM_Mail_Templates::OPTION ] = array( 'templates' => array(), 'footer' => array( 'subject' => '', 'body' => 'Kind regards', 'by' => 50, 'at' => 1790000000, 'shipped' => '' ) );
ck( 'nor does one whose footer names no dashboard, unless its own text does', array( has( words_of( email_page( 'event-joined' ) ), 'Kind regards' ), has( words_of( email_page( 'event-joined' ) ), WHOSE_LINK ), has( words_of( email_page( 'session-reminder' ) ), WHOSE_LINK ) ), array( true, false, true ) );
$GLOBALS['opts'][ WPCPM_Mail_Templates::OPTION ] = array();

$drawn = array();

foreach ( $all as $id => $entry ) {
	$one = email_page( $id );

	if ( texts_of( $one ) !== array( sent_now( $id )[1] ) || ! has( words_of( strstr( $one, '</header>', true ) ), words_of( esc_html( $entry['label'] ) ) ) ) {
		$drawn[] = $id;
	}
}

ck( 'every email the site can edit has its page, and shows what goes out', $drawn, array() );

edit_as( 'invite-student', 'Edited for {site_name}', "An edited body.\n\n{set_password_link}", null, 50 );
$page  = email_page( 'invite-student' );
$forms = forms_of( $page );
ck( 'an edited email shows the edit as it is sent, who saved it and when', array( texts_of( $page )[0] ?? '', facts_of( $page )['Last edited'] ?? '' ), array( sent_now( 'invite-student' )[1], wp_date( 'j M Y, H:i', 1790000000 ) . ', by Otto Example' ) );
ck( 'and under the sample a fold, closed, with the original text and Restore the original in it', array(
	1 === preg_match( '#<details class="wpcpm-ui-fold"><summary[^>]*>(?:(?!</summary>).)*The original text(?:(?!</details>).)*Restore the original#s', $page ),
	strpos( $page, 'id="wpcpm-email-sent"' ) < strpos( $page, 'id="wpcpm-email-shipped"' ),
	texts_of( $page )[1] ?? '',
	has( words_of( $page ), 'Subject: ' . $all['invite-student']['subject'] ),
), array( true, true, $all['invite-student']['body'], true ) );
ck( 'Restore posts the email\'s id and the edit it is to delete with its own nonce, says what it deletes beside the button, and asks first where the browser runs scripts', array( fields_of( $forms['wpcpm_email_restore'] ?? '' ), has( words_of( $forms['wpcpm_email_restore'] ?? '' ), 'Restore the original ' . RESTORE_SAYS ), has( $forms['wpcpm_email_restore'] ?? '', 'data-wpcpm-confirm="Restore the original? Your edit is dropped, and the original text is sent from now on."' ) ), array(
	array( '_wpnonce' => 'nonce:wpcpm_email_restore', 'action' => 'wpcpm_email_restore', 'wpcpm_email' => 'invite-student' ) + WAY_BACK + array( 'wpcpm_edit_at' => '1790000000' ),
	true,
	true,
) );

edit_as( 'session-reminder', 'Kept', $all['session-reminder']['body'], md5( 'an older shipped text' ), 50 );
$page = email_page( 'session-reminder' );
ck( 'one whose original an update changed says so, amber, with the original text open at the end of the page', array(
	has( words_of( $page ), 'An update changed the original text since this edit was saved. Your edit is still the one sent; the new original is at the end of this page, to compare. Saving your edit again clears this.' ),
	has( (string) strstr( $page, '<dt>Last edited</dt>' ), WPCPM_UI::tag( 'Original changed', 'amber' ) ),
	1 === preg_match( '#<details class="wpcpm-ui-fold" open><summary[^>]*>(?:(?!</summary>).)*The original text#s', $page ),
), array( true, true, true ) );

edit_as( 'invite-mentor', 'Set aside', 'No link to set a password', null, 50 );
$page = email_page( 'invite-mentor' );
ck( 'one an update set aside says why, in red, and that the original text is what goes out, which the page shows', array(
	has( words_of( $page ), 'Edit set aside: it lacks {set_password_link}, which this email needs. The original text is sent until the edit is saved again in a form this email can use.' ),
	has( $page, WPCPM_UI::tag( 'Edit set aside', 'red' ) ),
	texts_of( $page )[0] ?? '',
	isset( forms_of( $page )['wpcpm_email_restore'] ),
), array( true, true, sent_now( 'invite-mentor' )[1], true ) );

foreach ( array( 'no-such-email', 'invite student', '' ) as $id ) {
	$page = email_page( $id );
	ck( "an address that names no email (\"$id\") draws the list", array( has( $page, '<p class="wpcpm-head__title">Emails</p>' ), has( $page, 'name="wpcpm_emails_find"' ) ), array( true, true ) );
}

$GLOBALS['can'] = false;
ck( 'and an account that may not manage the program gets nothing', email_page( 'invite-student' ), '' );
$GLOBALS['can'] = true;

// The dashboard is a block of a page: WordPress makes quotation marks, dashes and dots typographic in the text of every
// block, corrects one spelling and runs short codes, and only a few tags are safe from some of it. What an email says has to
// be read, and later saved, exactly as it is, so no character those filters look for is in the page's own markup.
edit_as( 'invite-student', "\"It's\" 9x9 -- [caption] ... (tm) Wordpress", "\"It's\" 9x9 -- [caption] ... (tm) Wordpress :-) <b> &amp;\n\n{set_password_link}", null, 50 );
$page = email_page( 'invite-student' );
preg_match( '#<pre[^>]*>(.*?)</pre>#s', $page, $raw );
ck( 'an email\'s text is written so that nothing of WordPress\'s changes it: no quotation mark, dash, dot or bracket stands bare', array( preg_match( '#["\'\[\]().:<>x-]|Wordpress#', preg_replace( '/&\#\d+;/', '', $raw[1] ?? '"' ) ), texts_of( $page )[0] ?? '', has( words_of( $page ), 'Subject: ' . sent_now( 'invite-student' )[0] ) ), array( 0, sent_now( 'invite-student' )[1], true ) );

$GLOBALS['opts'][ WPCPM_Mail_Templates::OPTION ] = array();

echo "\n=== Send me a test ===\n";

/** The message a page opens with after a press: its tone and its words, or '' for none. */
function said_on( $html ) {
	return preg_match( '#<p class="wpcpm-dashboard__message [^"]*is-([a-z]+)"[^>]*>(.*?)</p>#s', (string) $html, $found ) ? $found[1] . ': ' . words_of( $found[2] ) : '';
}

/** The presser's own address. */
function my_address() { return $GLOBALS['users'][ $GLOBALS['uid'] ]->user_email; }

const READING = EMAILS . '&wpcpm_emails_one=invite-student';

edit_as( 'invite-student', 'Hello from {site_name}', "PRIVATE-MARKER, an edit that is saved.\n\n{set_password_link}", null, 50 );
$stored = $GLOBALS['opts'];
new_administrator();
$me              = my_address();
$fields          = fields_of( forms_of( email_page( 'invite-student' ) )['wpcpm_email_test'] );
$GLOBALS['mail'] = array();
$went            = press( 'handle_test', $fields );
$mail            = $GLOBALS['mail'];

ck( 'the press, with the form\'s own fields, sends one email, to the person who pressed and to nobody else', array( count( $mail ), array_column( $mail, 'to' ) ), array( 1, array( $me ) ) );
ck( 'marked [Test] in its subject and as a test for the log, under the email\'s own name', array( $mail[0]['subject'] ?? '', $mail[0]['test'] ?? null, $mail[0]['context'] ?? null ), array( '[Test] ' . sent_now( 'invite-student' )[0], true, 'invite-student' ) );
ck( 'it is the email as it is saved, filled with the example values, the footer under it', $mail[0]['body'] ?? '', sent_now( 'invite-student' )[1] );
ck( 'nothing is stored by it', $GLOBALS['opts'], $stored );
ck( 'and the person is back on the email\'s own page', $went, READING );
$after = page( $went );
ck( 'which says once where the test went', array( said_on( $after ), $GLOBALS['umeta'][ $GLOBALS['uid'] ][ WPCPM_Flash::META ]['emails'] ?? null ), array( 'success: The test is on its way to your own address, ' . $me . '.', null ) );

// What a press posts beside the email's id is not read: not an address, and not a text.
new_administrator();
$me              = my_address();
$GLOBALS['mail'] = array();
press( 'handle_test', $fields + array( 'to' => 'somebody@example.org', 'email' => 'somebody@example.org', 'subject' => 'Another subject', 'body' => 'Another body' ) );
ck( 'an address or a text posted with it changes neither who gets it nor what it says', array( array_column( $GLOBALS['mail'], 'to' ), $GLOBALS['mail'][0]['body'] ?? '', $GLOBALS['opts'] ), array( array( $me ), sent_now( 'invite-student' )[1], $stored ) );

$GLOBALS['mail'] = array();
$GLOBALS['can']  = false;
$no_right        = press( 'handle_test', $fields );
$GLOBALS['can']  = true;
$no_nonce        = press( 'handle_test', array_diff_key( $fields, array( '_wpnonce' => '' ) ) );
$other_nonce     = press( 'handle_test', array( '_wpnonce' => 'nonce:wpcpm_email_save' ) + $fields );
ck( 'without the right, without a nonce, or with another form\'s, nothing is sent', array( $no_right, $no_nonce, $other_nonce, $GLOBALS['mail'] ), array( 'died: You do not have permission to manage the program.', 'died: The link you followed has expired.', 'died: The link you followed has expired.', array() ) );

$went = press( 'handle_test', array( 'wpcpm_email' => 'no-such-email' ) + $fields );
ck( 'an email the site does not have sends nothing, and the list says so', array( $GLOBALS['mail'], $went, said_on( page( $went ) ) ), array( array(), EMAILS, 'error: Nothing was sent: the site has no such email.' ) );

$GLOBALS['mail_ok'] = false;
$went               = press( 'handle_test', $fields );
$GLOBALS['mail_ok'] = true;
ck( 'a mail server that refuses it is said, on the email\'s page', array( $went, said_on( page( $went ) ) ), array( READING, 'error: The test could not be sent: whatever handles mail on this site refused it, so the real email would not arrive either.' ) );

$from_list = fields_of( forms_of( email_page( 'invite-student', false, array( 'wpcpm_emails_find' => 'a & b', 'wpcpm_emails_state' => 'edited' ) ) )['wpcpm_email_test'] );
ck( 'a press made on the way from a narrowed list keeps the way back to it', links_of( page( press( 'handle_test', $from_list ) ) )['Back to Email texts'] ?? '', EMAILS . '&wpcpm_emails_find=a%20%26%20b&wpcpm_emails_state=edited' );

$GLOBALS['hooked'] = array();
( new WPCPM_Emails() )->boot();
ck( 'the three presses are answered, each at its own action', array_values( preg_grep( '/^admin_post_/', $GLOBALS['hooked'] ) ), array( 'admin_post_wpcpm_email_save', 'admin_post_wpcpm_email_restore', 'admin_post_wpcpm_email_test' ) );

echo "\n=== Editing, saving, restoring ===\n";

const EDITING = READING . '&wpcpm_emails_do=edit';

/** What the two boxes of a page hold, as a browser shows them. */
function boxes_of( $html ) {
	$form   = forms_of( $html )['wpcpm_email_save'] ?? '';
	$fields = '' === $form ? array() : fields_of( $form );

	return array( $fields['subject'] ?? null, isset( $fields['body'] ) ? str_replace( "\r\n", "\n", $fields['body'] ) : null );
}

/** The edit stored for an email: its subject and body, or null. */
function stored_edit( $id ) {
	$edit = WPCPM_Mail_Templates::edit( $id );

	return null === $edit ? null : array( $edit['subject'], $edit['body'] );
}

$GLOBALS['opts'][ WPCPM_Mail_Templates::OPTION ] = array();
new_administrator();

$page  = email_page( 'invite-student', true, array( 'wpcpm_emails_find' => 'invitation' ) );
$form  = forms_of( $page )['wpcpm_email_save'] ?? '';
$ships = $all['invite-student'];
ck( 'the boxes open with the text that is sent, the shipped one while nobody edited it', boxes_of( $page ), array( $ships['subject'], $ships['body'] ) );
ck( 'the form carries its nonce, its email, the edit it was drawn from, the way back and the mark of these boxes', array_diff_key( fields_of( $form ), array( 'subject' => 0, 'body' => 0 ) ), array( '_wpnonce' => 'nonce:wpcpm_email_save', 'action' => 'wpcpm_email_save', 'wpcpm_email' => 'invite-student' ) + WAY_BACK + array( 'wpcpm_return_list' => array( 'wpcpm_emails_find' => 'invitation' ), 'wpcpm_edit_at' => '0', 'wpcpm_boxes' => '1' ) );
ck( 'Subject takes 200 letters on one line, Body 10,000 on 18 lines', array( 1 === preg_match( '#<input type="text"[^>]* name="subject" maxlength="200"#', $form ), 1 === preg_match( '#<textarea[^>]* name="body" maxlength="10000"[^>]* rows="18"#', $form ), preg_match_all( '#<label[^>]*for="(wpcpm-email-[a-z]+)"[^>]*>(Subject|Body)</label>#', $form ) ), array( true, true, 2 ) );
ck( 'Save is the form\'s first and only button, so Enter in Subject saves; Cancel is a link to the email\'s page; and what Save does, with the translations that stop, is said over it', array( preg_match_all( '#<button\b[^>]*type="submit"[^>]*>(.*?)</button>#s', $form, $buttons ), array_map( 'words_of', $buttons[1] ), links_of( $form )['Cancel'] ?? '', 1 === preg_match( '#<p class="wpcpm-ui-intro">It counts from the next email on\. Saving sends nothing\. Once you change the original words, their translations stop: everybody gets your text as you wrote it, whatever language they read\.</p><div class="wpcpm-ui-actions"><button#', $form ) ), array( 1, array( 'Save' ), READING . '&wpcpm_emails_find=invitation', true ) );
ck( 'no test is sent from the page of the boxes', array( array_keys( forms_of( $page ) ), has( $page, 'Send me a test' ) ), array( array( 'wpcpm_email_save' ), false ) );
ck( 'the title is the email\'s name, with the way back to its page', links_of( strstr( $page, '</header>', true ) ), array( 'Back to the email' => READING . '&wpcpm_emails_find=invitation' ) );

$side = (string) strstr( $page, 'Placeholders</h3>' );
$told = array();

foreach ( WPCPM_Mail_Templates::examples_of( $ships['placeholders'] ) as $name => $example ) {
	$told[] = has( words_of( $side ), '{' . $name . '}' . ( empty( $ships['placeholders'][ $name ]['required'] ) ? '' : ' Required' ) . ' ' . words_of( esc_html( $ships['placeholders'][ $name ]['means'] ) ) . ' Example: ' . ( '' === $example ? 'Empty here' : words_of( esc_html( $example ) ) ) ) ? '' : $name;
}

ck( 'beside the boxes, each placeholder with what it means, its example and whether it is required', implode( ' ', array_filter( $told ) ), '' );
ck( 'and what becomes of the ones with no value', has( words_of( $side ), 'Each one is replaced by its value as the email is sent. A sentence whose placeholders are all empty is left out' ), true );

// The Monday email of follow-ups needs one of two lists: neither is required by itself.
$weekly = (string) strstr( email_page( 'institution-follow-ups-weekly', true ), 'Placeholders</h3>' );
ck( 'where one of two is needed, both say so', array( has( words_of( $weekly ), '{follow_ups} One of these is required' ), has( words_of( $weekly ), '{unassigned_follow_ups} One of these is required' ), substr_count( $weekly, 'One of these is required' ) ), array( true, true, 2 ) );

$wrong = array();

foreach ( $all as $id => $entry ) {
	if ( boxes_of( email_page( $id, true ) ) !== array( $entry['subject'], $entry['body'] ) ) {
		$wrong[] = $id;
	}
}

ck( 'every email\'s boxes hold its text to the letter', $wrong, array() );

// A good save.
new_administrator();
$saver           = $GLOBALS['uid'];
$typed           = "\"It's\" 9x9 -- 5 & 6 [caption] ... (tm) Wordpress :-)";
$fields          = fields_of( forms_of( email_page( 'invite-student', true, array( 'wpcpm_emails_find' => 'invitation' ) ) )['wpcpm_email_save'] ?? '' );
$GLOBALS['mail'] = array();
$went            = press( 'handle_save', array( 'subject' => $typed, 'body' => "$typed\r\n\r\n{set_password_link}" ) + $fields );
$after           = page( $went );
ck( 'a good save lands on the email\'s page, which says so in today\'s words and shows the new text', array( $went, said_on( $after ), texts_of( $after )[0] ?? '', facts_of( $after )['Last edited'] ?? '' ), array( EMAILS . '&wpcpm_emails_find=invitation&wpcpm_emails_one=invite-student', 'success: Saved. The email is sent as you wrote it from now on.', sent_now( 'invite-student' )[1], wp_date( 'j M Y, H:i', WPCPM_Mail_Templates::state( 'invite-student' )['at'] ) . ', by Ida Example' ) );
ck( 'it is stored under the person who saved it, and saving sent nothing', array( WPCPM_Mail_Templates::state( 'invite-student' )['by'], WPCPM_Mail_Templates::state( 'invite-student' )['state'], $GLOBALS['mail'] ), array( $saver, 'edited', array() ) );

$page = email_page( 'invite-student', true );
preg_match( '#<textarea[^>]*>\n(.*?)</textarea>#s', $page, $raw );
ck( 'its boxes hold it as it was typed, and nothing of WordPress\'s can change what is in the Body box', array( boxes_of( $page ), preg_match( '#["\'\[\]().:<>x-]|Wordpress#', preg_replace( '/&\#\d+;/', '', $raw[1] ?? '"' ) ) ), array( array( $typed, "$typed\n\n{set_password_link}" ), 0 ) );

$before = stored_edit( 'invite-student' );
press( 'handle_save', fields_of( forms_of( $page )['wpcpm_email_save'] ?? '' ) );
ck( 'saved again untouched, it is the same to the letter', stored_edit( 'invite-student' ), $before );

// What the box shows as "&lt;" is stored as "&amp;lt;", and stays so.
edit_as( 'session-reminder', 'About &amp;lt;b&amp;gt;', 'Type &amp;lt;b&amp;gt;. ' . $all['session-reminder']['body'], null, 50 );
$before = $GLOBALS['opts'][ WPCPM_Mail_Templates::OPTION ];
$went   = press( 'handle_save', fields_of( forms_of( email_page( 'session-reminder', true ) )['wpcpm_email_save'] ?? '' ) );
ck( 'an edit saved as it was drawn stays as it is stored, with who saved it and when, and the page says Saved', array( $GLOBALS['opts'][ WPCPM_Mail_Templates::OPTION ], said_on( page( $went ) ) ), array( $before, 'success: Saved. The email is sent as you wrote it from now on.' ) );

// A refused save.
$fields = fields_of( forms_of( email_page( 'invite-student', true, array( 'wpcpm_emails_state' => 'edited' ) ) )['wpcpm_email_save'] ?? '' );
$stored = $GLOBALS['opts'];
$typing = array( 'PRIVATE-MARKER in the "subject"', "PRIVATE-MARKER, and no link -- to set a password.\n\nhttps://example.test/private?a=1&amp;b=2" );
$went   = press( 'handle_save', array( 'subject' => $typing[0], 'body' => str_replace( "\n", "\r\n", $typing[1] ) ) + $fields );
$page   = page( $went );
ck( 'a save without what the email needs lands on the page of the boxes, and stores nothing', array( $went, $GLOBALS['opts'] ), array( EMAILS . '&wpcpm_emails_state=edited&wpcpm_emails_one=invite-student&wpcpm_emails_do=edit', $stored ) );
ck( 'what was typed is in the boxes, to the letter', boxes_of( $page ), $typing );
ck( 'the page says what is missing, and no word of what was typed', array( strpos( said_on( $page ), 'error: ' ), has( said_on( $page ), '{set_password_link}' ), has( said_on( $page ), 'PRIVATE-MARKER' ), has( said_on( $page ), 'example.test/private' ) ), array( 0, true, false, false ) );
ck( 'and what was typed is on no part of the page but the two boxes', substr_count( html_entity_decode( $page, ENT_QUOTES | ENT_HTML5 ), 'PRIVATE-MARKER' ), 2 );

// Two people edit the same email: the second save is refused, and says so.
$went = press( 'handle_save', array( 'wpcpm_edit_at' => '1', 'subject' => 'PRIVATE-MARKER later', 'body' => "PRIVATE-MARKER later\r\n\r\n{set_password_link}" ) + $fields );
$page = page( $went );
ck( 'a save made over somebody else\'s lands on the boxes too, with what was typed in them, and stores nothing', array( $went, boxes_of( $page ), $GLOBALS['opts'] ), array( EMAILS . '&wpcpm_emails_state=edited&wpcpm_emails_one=invite-student&wpcpm_emails_do=edit', array( 'PRIVATE-MARKER later', "PRIVATE-MARKER later\n\n{set_password_link}" ), $stored ) );
ck( 'its message is an error with no word of the typing, and the form is drawn from the edit that is stored now, so saving again is a choice', array( strpos( said_on( $page ), 'error: ' ), has( said_on( $page ), 'PRIVATE-MARKER' ), fields_of( forms_of( $page )['wpcpm_email_save'] ?? '' )['wpcpm_edit_at'] ?? '' ), array( 0, false, (string) WPCPM_Mail_Templates::state( 'invite-student' )['at'] ) );

// What the other Administrator saved is under the boxes, so the two can be compared before the next Save.
$now = card_of( $page, 'wpcpm-email-now' );
ck( 'under the boxes, the email as the other Administrator saved it, with when and by whom, and that the next Save replaces it', array(
	has( words_of( $now ), 'As it is saved now Saved ' . WPCPM_Emails_View::edited_by( WPCPM_Mail_Templates::state( 'invite-student' ) ) . '. Compare it with your words in the boxes: the next Save replaces it.' ),
	has( words_of( $now ), 'Subject: ' . $typed ),
	texts_of( $now ),
	has( $now, 'PRIVATE-MARKER' ),
	strpos( $page, '>Save</button>' ) < strpos( $page, 'id="wpcpm-email-now"' ),
	strpos( $page, 'id="wpcpm-email-now"' ) < strpos( $page, 'id="wpcpm-email-placeholders"' ),
), array( true, true, array( "$typed\n\n{set_password_link}" ), false, true, true ) );
$left = $GLOBALS['umeta'][ $GLOBALS['uid'] ][ WPCPM_Flash::META ] ?? array();
new_administrator();
$GLOBALS['umeta'][ $GLOBALS['uid'] ][ WPCPM_Flash::META ] = $left;
ck( 'it is there while the typing is, and not on the boxes opened afresh, nor after a save refused for its words', array( has( email_page( 'invite-student', true ), 'wpcpm-email-now' ), has( page( press( 'handle_save', array( 'body' => 'No link' ) + $fields ) ), 'wpcpm-email-now' ) ), array( false, false ) );

// The other Administrator restored the original meanwhile: there is no edit, and the email is its original again.
$GLOBALS['opts'][ WPCPM_Mail_Templates::OPTION ] = array();
$page = page( press( 'handle_save', array( 'subject' => 'PRIVATE-MARKER later', 'body' => "PRIVATE-MARKER later\r\n\r\n{set_password_link}" ) + $fields ) );
$now  = card_of( $page, 'wpcpm-email-now' );
ck( 'an email restored meanwhile shows its original there, and the message has no word of the plugin\'s own', array( said_on( $page ), has( words_of( $now ), 'As it is saved now This is the original text. Compare it with your words in the boxes: the next Save replaces it.' ), texts_of( $now ), boxes_of( $page )[0] ), array( 'error: Nothing was saved: this email went back to its original text after you opened it. Your wording is still in the boxes: check it against the email as it is now, and save again.', true, array( $all['invite-student']['body'] ), 'PRIVATE-MARKER later' ) );
$GLOBALS['opts'] = $stored;

// A page opened before the site was updated posts no mark of these boxes: what language its text was drawn in, or from
// which edit, is not known, so nothing is stored and nothing sent until the text was looked at in the boxes of today.
$old     = array( '_wpnonce' => 'nonce:wpcpm_email_save', 'action' => 'wpcpm_email_save', 'wpcpm_email' => 'invite-student', 'wpcpm_edit_at' => (string) WPCPM_Mail_Templates::state( 'invite-student' )['at'], 'subject' => 'PRIVATE-MARKER old', 'body' => "PRIVATE-MARKER old\r\n\r\n{set_password_link}" );
$from_it = array( 'PRIVATE-MARKER old', "PRIVATE-MARKER old\n\n{set_password_link}" );
$went    = press( 'handle_save', $old );
$page    = page( $went );
ck( 'a Save from a page opened before the update stores nothing, and lands on the boxes with what was typed in them', array( $went, boxes_of( $page ), $GLOBALS['opts'] ), array( EDITING, $from_it, $stored ) );
ck( 'the page says that the site was updated meanwhile and what to do, with no word of the typing', said_on( $page ), 'error: Nothing was saved: the site was updated while the page was open. Your wording is still in the boxes: check it against the text as it is now, and press Save again.' );
ck( 'the email as it is saved now is under the boxes, to check against', array( texts_of( card_of( $page, 'wpcpm-email-now' ) ), has( words_of( card_of( $page, 'wpcpm-email-now' ) ), 'by Ida Example. Compare it' ) ), array( array( "$typed\n\n{set_password_link}" ), true ) );
$went = press( 'handle_save', fields_of( forms_of( $page )['wpcpm_email_save'] ?? '' ) );
ck( 'and pressed again there, it is saved', array( said_on( page( $went ) ), stored_edit( 'invite-student' ) ), array( 'success: Saved. The email is sent as you wrote it from now on.', $from_it ) );
$GLOBALS['opts'] = $stored;
$GLOBALS['mail'] = array();
$went            = press( 'handle_save', array( 'wpcpm_then' => 'test' ) + $old );
$page            = page( $went );
ck( 'its Send me a test sends nothing, stores nothing and lands on the boxes too, with its own words', array( $GLOBALS['mail'], $GLOBALS['opts'], $went, boxes_of( $page ), said_on( $page ) ), array( array(), $stored, EDITING, $from_it, 'error: Nothing was sent: the site was updated while the page was open. Your wording is still in the boxes: check it against the text as it is now, press Save or Cancel, and then Send me a test on the page that opens.' ) );

// Another change is being saved: this one waits, then says so, and the boxes still know what they were drawn from.
$fields_now = array( 'subject' => 'PRIVATE-MARKER busy', 'body' => "PRIVATE-MARKER busy\r\n\r\n{set_password_link}" ) + fields_of( forms_of( email_page( 'invite-student', true ) )['wpcpm_email_save'] ?? '' );
$GLOBALS['opts']['wpcpm_mail_templates_lock'] = (string) ( time() + 60 );
$went = press( 'handle_save', $fields_now );
unset( $GLOBALS['opts']['wpcpm_mail_templates_lock'] );
$nothing = $GLOBALS['opts'] === $stored;
edit_as( 'invite-student', 'By Otto', "By Otto\n\n{set_password_link}", null, 50, 1890000000 );
$page = page( $went );
ck( 'a save that could not wait for another stores nothing, says so, and keeps what was typed', array( $nothing, $went, said_on( $page ), boxes_of( $page )[0] ), array( true, EDITING, 'error: Nothing was saved: the site was busy saving another change to the emails. Your wording is still in the boxes: press Save again.', 'PRIVATE-MARKER busy' ) );
$page = page( press( 'handle_save', fields_of( forms_of( $page )['wpcpm_email_save'] ?? '' ) ) );
ck( 'and pressed again it is not saved over what the other one saved, unread', array( stored_edit( 'invite-student' )[0], has( said_on( $page ), 'Nothing was saved: Otto Example changed this email at ' ), has( words_of( card_of( $page, 'wpcpm-email-now' ) ), 'Subject: By Otto' ) ), array( 'By Otto', true, true ) );
$GLOBALS['opts'] = $stored;

// A text over the limit comes back whole, so nothing of it is lost, and the limit counts what was typed.
$long = array( str_repeat( 'S', 200 ) . 'PRIVATE-END', str_repeat( "Line &amp; \"quote\"\n", 600 ) . "{set_password_link}\nPRIVATE-END" );
$page = page( press( 'handle_save', array( 'subject' => $long[0], 'body' => str_replace( "\n", "\r\n", $long[1] ) ) + $fields ) );
ck( 'a text over the limit is refused, and comes back to the boxes whole', array( strlen( $long[1] ) > 10000, said_on( $page ), boxes_of( $page ) === $long, $GLOBALS['opts'] === $stored ), array( true, 'error: Nothing was saved: the subject is longer than 200 characters.', true, true ) );
$full = str_pad( "{set_password_link}\n&amp; &lt;\n", 10000, 'x' );
$over = page( press( 'handle_save', array( 'subject' => 'Full', 'body' => str_replace( "\n", "\r\n", $full . 'x' ) ) + $fields ) );
$went = press( 'handle_save', array( 'subject' => 'Full', 'body' => str_replace( "\n", "\r\n", $full ) ) + $fields );
ck( 'the limit counts what was typed: 10,001 characters are refused and 10,000 are saved, an entity counted as it was typed and a line break once', array( said_on( $over ), boxes_of( $over )[1] === $full . 'x', said_on( page( $went ) ) ), array( 'error: Nothing was saved: the body is longer than 10,000 characters.', true, 'success: Saved. The email is sent as you wrote it from now on.' ) );
$GLOBALS['opts'] = $stored;

$GLOBALS['can'] = false;
$no_right       = press( 'handle_save', $fields );
$no_restore     = press( 'handle_restore', array( '_wpnonce' => 'nonce:wpcpm_email_restore' ) + $fields );
$GLOBALS['can'] = true;
ck( 'without the right, or with no nonce, nothing is saved and nothing restored', array( $no_right, $no_restore, press( 'handle_save', array( '_wpnonce' => '' ) + $fields ), press( 'handle_restore', $fields ), $GLOBALS['opts'] ), array( 'died: You do not have permission to manage the program.', 'died: You do not have permission to manage the program.', 'died: The link you followed has expired.', 'died: The link you followed has expired.', $stored ) );
ck( 'an email the site does not have is said on the list', said_on( page( press( 'handle_save', array( 'wpcpm_email' => 'no-such-email' ) + $fields ) ) ), 'error: Nothing was saved: the site has no such email.' );

// An edit an update changed or set aside: its words are over the boxes too, with the shipped text under them to compare.
edit_as( 'session-reminder', 'Kept', $all['session-reminder']['body'], md5( 'an older shipped text' ), 50 );
$page = email_page( 'session-reminder', true );
ck( 'over the boxes, what an update did to the edit; under them the shipped text to compare, open, with no Restore beside the boxes', array(
	has( words_of( $page ), 'An update changed the original text since this edit was saved. Your edit is still the one sent; the new original is at the end of this page, to compare.' ),
	boxes_of( $page ),
	1 === preg_match( '#<details class="wpcpm-ui-fold" open><summary[^>]*>(?:(?!</summary>).)*The original text#s', $page ),
	strpos( $page, '>Save</button>' ) < strpos( $page, 'The original text' ),
	texts_of( $page ),
	has( $page, 'Restore the original' ),
), array( true, array( 'Kept', $all['session-reminder']['body'] ), true, true, array( $all['session-reminder']['body'] ), false ) );

$went = press( 'handle_save', fields_of( forms_of( $page )['wpcpm_email_save'] ?? '' ) );
ck( 'and saving the edit again clears it', array( WPCPM_Mail_Templates::state( 'session-reminder' )['state'], said_on( page( $went ) ) ), array( 'edited', 'success: Saved. The email is sent as you wrote it from now on.' ) );

// Restore the original, from the form as drawn.
$restore = fields_of( forms_of( email_page( 'session-reminder' ) )['wpcpm_email_restore'] ?? '' );
$kept    = stored_edit( 'session-reminder' );
$asked   = press( 'handle_restore', $restore );
$again   = fields_of( forms_of( $asked )['wpcpm_email_restore'] ?? '' );
ck( 'without the browser\'s question Restore the original is asked on a page of its own, which deletes nothing and carries the edit it asks about', array(
	(int) ( $again['wpcpm_edit_at'] ?? 0 ) === WPCPM_Mail_Templates::state( 'session-reminder' )['at'],
	has( words_of( $asked ), 'Restore the original of "' . $all['session-reminder']['label'] . '"? Your edit is deleted and cannot be brought back, and the original text is sent from now on. This sends nothing.' ),
	links_of( $asked )['Go back without changing anything'] ?? '',
	null !== $kept && stored_edit( 'session-reminder' ) === $kept,
	$again,
), array( true, true, EMAILS . '&wpcpm_emails_one=session-reminder', true, $restore + array( 'wpcpm_confirmed' => '1' ) ) );

// Somebody else saved another edit since: after the page was opened, or while the question stood on its page.
$first = $GLOBALS['opts'];
edit_as( 'session-reminder', 'By Otto', $all['session-reminder']['body'], null, 50, 1890000000 );
$changed = $GLOBALS['opts'];
$told    = 'error: Nothing was restored: Otto Example changed this email at ' . wp_date( 'F j, Y g:i a', 1890000000 ) . ', after you opened it. Read it as it is now, and press Restore the original again if you still want the original text.';

foreach ( array( 'the button' => $restore, 'the button, asked first by the browser' => $restore + array( 'wpcpm_confirmed' => '1' ), 'the page that asks' => $again ) as $from => $posted ) {
	$went = press( 'handle_restore', $posted );
	$page = page( $went );
	ck( "Restore the original over somebody else's edit, from $from, deletes nothing: the email's page shows the edit and says who made it and when", array( $went, $GLOBALS['opts'], said_on( $page ), has( words_of( $page ), 'Subject: By Otto' ) ), array( EMAILS . '&wpcpm_emails_one=session-reminder', $changed, $told, true ) );
}

ck( 'and that page\'s own button deletes it', array( press( 'handle_restore', array( 'wpcpm_confirmed' => '1' ) + fields_of( forms_of( $page )['wpcpm_email_restore'] ?? '' ) ), stored_edit( 'session-reminder' ) ), array( EMAILS . '&wpcpm_emails_one=session-reminder', null ) );
$GLOBALS['opts'] = $first;

$GLOBALS['opts']['wpcpm_mail_templates_lock'] = (string) ( time() + 60 );
$went = press( 'handle_restore', $again );
unset( $GLOBALS['opts']['wpcpm_mail_templates_lock'] );
ck( 'while another change is being saved it waits, and then deletes nothing and says so', array( $GLOBALS['opts'], said_on( page( $went ) ) ), array( $first, 'error: Nothing was restored: the site was busy saving another change to the emails. Press Restore the original again.' ) );

$unnamed = array_diff_key( $again, array( 'wpcpm_edit_at' => 0 ) );
$went    = press( 'handle_restore', $unnamed );
ck( 'a button of a page opened before the site was updated names no edit: nothing is deleted, and one more press is asked for', array( $went, $GLOBALS['opts'], said_on( page( $went ) ) ), array( EMAILS . '&wpcpm_emails_one=session-reminder', $first, 'error: Nothing was restored: the site was updated while the page was open. This is the text as it is now: to go back to the original, press Restore the original again.' ) );
$went    = press( 'handle_restore', $again );
$page    = page( $went );
ck( 'Restore the original deletes the edit and lands on the email\'s page, which says the shipped text is back and offers no second one', array( $went, stored_edit( 'session-reminder' ), said_on( $page ), has( $page, 'Restore the original' ) ), array( EMAILS . '&wpcpm_emails_one=session-reminder', null, 'success: The original text is back, and is sent from now on.', false ) );
ck( 'pressed again from another tab, it says there was nothing to restore, and so does one of a page opened before the update', array( said_on( page( press( 'handle_restore', $restore ) ) ), said_on( page( press( 'handle_restore', $unnamed ) ) ) ), array_fill( 0, 2, 'info: There was no edit to restore: the original text is already the one sent.' ) );

// The shipped words saved as they are: the way an Administrator says an email was read and approved.
$fields = fields_of( forms_of( email_page( 'session-reminder', true ) )['wpcpm_email_save'] ?? '' );
ck( 'the shipped words saved untouched are sent as shipped, and the save is recorded', array( said_on( page( press( 'handle_save', $fields ) ) ), WPCPM_Mail_Templates::state( 'session-reminder' )['state'], WPCPM_Mail_Templates::saved_at( 'session-reminder' ) > 0 ), array( 'success: Saved. These are the original words, so the original text goes on being sent.', 'shipped', true ) );

echo "\n=== Signature and footer ===\n";

const FOOTER_PAGE = EMAILS . '&wpcpm_emails=footer';
const FOOTER_BACK = WAY_BACK + array( 'wpcpm_return_show' => 'footer' );

/** The signature and footer's page, or its box. */
function footer_page( $edit = false ) {
	return page( array( 'wpcpm_emails' => 'footer' ) + ( $edit ? array( 'wpcpm_emails_do' => 'edit' ) : array() ) );
}

/** The block as it goes out now under an email, to an Administrator. */
function footer_now() {
	return WPCPM_Mail_Templates::add_footer( 'The text of the email.', null, 'footer-test', WPCPM_Mail_Templates::footer_examples( 'footer-test' ) );
}

$GLOBALS['opts'][ WPCPM_Mail_Templates::OPTION ] = array();
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]     = array( 'mail_contact' => 'desk@example.test' );
new_administrator();

$page  = footer_page();
$words = words_of( $page );
$forms = forms_of( $page );
ck( 'the page is Emails\' third, its three links under the title, and says what the block is and which emails do not end with it', array( has( $page, '<p class="wpcpm-head__title">Emails</p>' ), has( $page, 'aria-current="page">Signature and footer<' ), has( $words, 'Every email listed here ends with this block, under a line of two hyphens. WordPress\'s own emails and those of the Two Factor plugin do not have it.' ) ), array( true, true, true ) );
ck( 'the facts: when the text was last edited, and the contact address with the way to change it', facts_of( $page ), array( 'Last edited' => 'Never, this is the original text', 'Contact address' => 'desk@example.test Change the contact address' ) );
ck( 'the link leads to the card of the contact address on Settings, from the line old links to this tool\'s settings open at', array( links_of( $page )['Change the contact address'] ?? '', 1 === preg_match( '#<dt>Contact address</dt><dd[^>]*><span id="settings">desk@example\.test</span>#', $page ) ), array( WPCPM_Settings_View::card_url( 'mail-contact' ), true ) );
ck( 'the block as it is sent now, under a line of text, the address in it', array( texts_of( $page ), has( footer_now(), "\n\n-- \n" ), has( footer_now(), 'desk@example.test' ) ), array( array( footer_now() ), true, true ) );

$people = array();

foreach ( WPCPM_Mail_Templates::dashboard_pages() as $one ) {
	$people[] = $one['who'] . ': ' . $one['page'] . ', ' . $one['url'];
}

preg_match( '#<ul class="wpcpm-emails__dashboards">(.*?)</ul>#s', $page, $note );
preg_match_all( '#<li>(.*?)</li>#s', $note[1] ?? '', $lines );
ck( 'under it, whose footer it shows and which page each kind of person is given, by its full name and its address', array(
	has( $words, 'The preview and Send me a test show the footer as an Administrator gets it. In each email, {dashboard_link} links to the recipient\'s own page, unless the email names that page already:' ),
	array_map( 'words_of', $lines[1] ),
	count( $people ),
	has( $words, 'Somebody with no account, such as an applicant, gets no dashboard link, and its line is left out.' ),
), array( true, $people, 5, true ) );
ck( 'Edit the text and Send me a test, each with what it does, and no Restore for the shipped block', array( links_of( $page )['Edit the text'] ?? '', array_keys( $forms ), fields_of( $forms['wpcpm_email_test'] ?? '' ), has( words_of( $forms['wpcpm_email_test'] ?? '' ), 'Send me a test Sends an email that ends with this block as it is saved now, filled with example values and marked [Test], to your own address and to nobody else.' ) ), array(
	FOOTER_PAGE . '&wpcpm_emails_do=edit',
	array( 'wpcpm_email_test' ),
	array( '_wpnonce' => 'nonce:wpcpm_email_test', 'action' => 'wpcpm_email_test', 'wpcpm_email' => 'footer' ) + FOOTER_BACK,
	true,
) );

ck( 'both stand over the sample, which holds the block and nothing else; the pages of each kind of person and the contact address come after it', array(
	strpos( $page, '>Edit the text</a>' ) < strpos( $page, 'id="wpcpm-email-sent"' ),
	strpos( $page, 'Send me a test' ) < strpos( $page, 'id="wpcpm-email-sent"' ),
	words_of( sample_of( $page ) ),
	has( after_sample( $page ), '<ul class="wpcpm-emails__dashboards">' ),
	has( after_sample( $page ), '<dt>Contact address</dt>' ),
), array( true, true, words_of( 'As it is sent now ' . esc_html( footer_now() ) ), true, true ) );

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array();
$page = footer_page();
ck( 'with no contact address, the line says so and what becomes of its sentence, and the block has no such sentence', array( facts_of( $page )['Contact address'] ?? '', has( texts_of( $page )[0] ?? 'Questions?', 'Questions?' ) ), array( 'None is set, so the footer leaves out the sentence that names it. Change the contact address', false ) );

// Its test.
$stored          = $GLOBALS['opts'];
$GLOBALS['mail'] = array();
$me              = my_address();
$went            = press( 'handle_test', fields_of( forms_of( $page )['wpcpm_email_test'] ?? '' ) );
ck( 'its test is one email, to the person who pressed, ending with the block, and nothing is stored', array( array_column( $GLOBALS['mail'], 'to' ), strpos( $GLOBALS['mail'][0]['subject'] ?? '', '[Test] ' ), $GLOBALS['mail'][0]['test'] ?? null, has( str_replace( "\r\n", "\n", $GLOBALS['mail'][0]['body'] ?? '' ), strstr( footer_now(), "\n-- \n" ) ), $GLOBALS['opts'] ), array( array( $me ), 0, true, true, $stored ) );
ck( 'and the person is back on this page, which says so', array( $went, said_on( page( $went ) ) ), array( FOOTER_PAGE, 'success: The test is on its way to your own address, ' . $me . '.' ) );

// Its box.
$page = footer_page( true );
$form = forms_of( $page )['wpcpm_email_save'] ?? '';
ck( 'its box opens with the shipped block, five lines of it, and it has no Subject', array( boxes_of( $page ), 1 === preg_match( '#<textarea[^>]* name="body" maxlength="10000"[^>]* rows="5"#', $form ), 1 === preg_match( '#<label[^>]*for="wpcpm-email-body"[^>]*>Signature and footer</label>#', $form ) ), array( array( null, WPCPM_Mail_Templates::footer_shipped() ), true, true ) );
ck( 'what Save does is said for every email, Cancel leads back to the page, and so does the link under the title', array( 1 === preg_match( '#<p class="wpcpm-ui-intro">It counts for every email from the next one on\. Saving sends nothing\. Once you change the original words, their translations stop: everybody gets your text as you wrote it, whatever language they read\.</p><div class="wpcpm-ui-actions"><button#', $form ), links_of( $form )['Cancel'] ?? '', links_of( strstr( $page, '</header>', true ) ) ), array( true, FOOTER_PAGE, array( 'Back to Signature and footer' => FOOTER_PAGE ) ) );
preg_match_all( '#<code>\{([a-z_]+)\}</code>#', (string) strstr( $page, 'Placeholders</h3>' ), $names );
ck( 'beside it, its four placeholders', $names[1], array_keys( WPCPM_Mail_Templates::footer_placeholders() ) );

$fields          = fields_of( $form );
$GLOBALS['mail'] = array();
$went            = press( 'handle_save', array( 'body' => "Kind regards,\r\n\"{site_name}\"" ) + $fields );
$page            = page( $went );
ck( 'a good save lands on this page, which says every email ends so from now on and shows it, and nothing was sent', array( $went, said_on( $page ), texts_of( $page )[0] ?? '', has( texts_of( $page )[0] ?? '', "-- \nKind regards,\n\"WordPress Credits\"" ), has( facts_of( $page )['Last edited'] ?? '', ', by ' ), $GLOBALS['mail'] ), array( FOOTER_PAGE, 'success: Saved. Every email ends with the signature and footer as you wrote it from now on.', footer_now(), true, true, array() ) );
ck( 'and every email\'s own page ends with it', has( str_replace( "\r\n", "\n", texts_of( email_page( 'invite-student' ) )[0] ?? '' ), "-- \nKind regards,\n\"WordPress Credits\"" ), true );
ck( 'the original block and Restore the original are at the end of the page', array( texts_of( $page )[1] ?? '', fields_of( forms_of( $page )['wpcpm_email_restore'] ?? '' ), has( words_of( forms_of( $page )['wpcpm_email_restore'] ?? '' ), RESTORE_SAYS ) ), array( WPCPM_Mail_Templates::footer_shipped(), array( '_wpnonce' => 'nonce:wpcpm_email_restore', 'action' => 'wpcpm_email_restore', 'wpcpm_email' => 'footer' ) + FOOTER_BACK + array( 'wpcpm_edit_at' => (string) WPCPM_Mail_Templates::state( 'footer' )['at'] ), true ) );

$stored = $GLOBALS['opts'];
$went   = press( 'handle_save', array( 'body' => "PRIVATE-MARKER {no_such_thing}" ) + fields_of( forms_of( footer_page( true ) )['wpcpm_email_save'] ?? '' ) );
$back   = page( $went );
ck( 'a refused save lands on the box, with what was typed in it and no word of it in the message, and stores nothing', array( $went, boxes_of( $back ), strpos( said_on( $back ), 'error: ' ), has( said_on( $back ), 'PRIVATE-MARKER' ), $GLOBALS['opts'] ), array( FOOTER_PAGE . '&wpcpm_emails_do=edit', array( null, 'PRIVATE-MARKER {no_such_thing}' ), 0, false, $stored ) );

$went = press( 'handle_restore', array( 'wpcpm_confirmed' => '1' ) + fields_of( forms_of( $page )['wpcpm_email_restore'] ?? '' ) );
ck( 'Restore the original brings the shipped block back, and lands here', array( $went, stored_edit( 'footer' ), said_on( page( $went ) ) ), array( FOOTER_PAGE, null, 'success: The original text is back, and is sent from now on.' ) );
ck( 'an address that asks for the footer as if it were an email draws the list', has( email_page( 'footer' ), 'name="wpcpm_emails_find"' ), true );

$GLOBALS['can'] = false;
ck( 'and an account that may not manage the program gets nothing of either page', array( footer_page(), footer_page( true ) ), array( '', '' ) );
$GLOBALS['can'] = true;

echo "\n=== The same presses with the browser's script ===\n";

/** The forms of a page as forms.js meets them: action => its attributes and its controls, in their order. */
function drawn_forms( $html ) {
	$page = new DOMDocument();
	@$page->loadHTML( '<?xml encoding="utf-8"?>' . $html ); // The parser does not know every element of HTML 5.
	$out  = array();
	$told = static function ( $node ) {
		$attrs = array();
		foreach ( $node->attributes as $attr ) {
			$attrs[ $attr->name ] = $attr->value;
		}
		return $attrs;
	};

	foreach ( $page->getElementsByTagName( 'form' ) as $form ) {
		$controls = array();
		$action   = '';
		foreach ( $form->getElementsByTagName( '*' ) as $node ) {
			if ( in_array( $node->nodeName, array( 'input', 'textarea', 'select', 'button' ), true ) ) {
				$attrs      = $told( $node );
				$controls[] = array( 'tag' => $node->nodeName, 'attrs' => (object) $attrs, 'label' => 'button' === $node->nodeName ? trim( $node->textContent ) : '' );
				$action     = 'action' === ( $attrs['name'] ?? '' ) ? $attrs['value'] : $action;
			}
		}
		$out[ $action ] = array( 'attrs' => (object) $told( $form ), 'controls' => $controls );
	}

	return $out;
}

if ( '' === trim( (string) shell_exec( 'command -v node 2>/dev/null' ) ) ) {
	echo "skip the forms were not pressed with forms.js: node is not on the path\n";
} else {
	edit_as( 'invite-student', 'Edited', "An edit.\n\n{set_password_link}", null, 50 );
	new_administrator();
	$forms = drawn_forms( email_page( 'invite-student' ) ) + drawn_forms( email_page( 'invite-student', true ) );
	$pipes   = array();
	$node    = proc_open( array( 'node', __DIR__ . '/js/emails-forms.js', dirname( __DIR__ ) . '/assets/js/forms.js' ), array( array( 'pipe', 'r' ), array( 'pipe', 'w' ) ), $pipes );
	fwrite( $pipes[0], json_encode( $forms ) );
	fclose( $pipes[0] );
	$pressed = json_decode( stream_get_contents( $pipes[1] ), true );
	fclose( $pipes[1] );
	proc_close( $node );

	$once = static function ( $reads ) {
		return array( 'asked' => array(), 'posted' => array( true, false ), 'reads' => $reads, 'lost' => array() );
	};
	$asks = 'Restore the original? Your edit is dropped, and the original text is sent from now on.';

	ck( 'Send me a test asks nothing, is posted once however often it is pressed, and says it is working', $pressed['wpcpm_email_test']['yes'] ?? null, $once( 'Working' ) );
	ck( 'Save too, and every box of its form is still posted', $pressed['wpcpm_email_save']['yes'] ?? null, $once( 'Saving' ) );
	ck( 'Restore the original asks first: No posts nothing, and it can be pressed again', $pressed['wpcpm_email_restore']['no'] ?? null, array( 'asked' => array( $asks, $asks ), 'posted' => array( false, false ), 'reads' => 'Restore the original', 'lost' => array() ) );
	ck( 'and Yes posts it once', $pressed['wpcpm_email_restore']['yes'] ?? null, array( 'asked' => array( $asks ) ) + $once( 'Restoring' ) );
}

finish();
