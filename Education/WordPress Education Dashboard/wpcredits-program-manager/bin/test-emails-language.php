<?php
/**
 * Which language an email is sent in, edited and not, and what its page says of it.
 *
 * An email nobody edited is built in its reader's language; an edit is one text, which everybody gets. So the boxes open
 * with the words of the site's language, whichever language the Administrator reads the dashboard in: a German reader who
 * adds a line to an invitation would otherwise send everybody German. `WPCPM_Language` is the real class, with the answer it
 * gives WordPress for the signed-in reader; the switch of languages is WordPress's rule (bin/stubs/emails-world.php).
 *
 * Run from the plugin root:  php bin/test-emails-language.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

function did_action( $hook ) { return 1; }
function wp_doing_cron() { return false; }
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }

require_once __DIR__ . '/stubs/emails-world.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-language.php';

// The site is in English; everything the plugin says has a German and a Spanish translation, "de_DE: " before the words.
$GLOBALS['locale']             = 'en_US';
$GLOBALS['wp_locale_switcher'] = true;
$GLOBALS['translated']         = array( 'de_DE', 'es_ES' );

add_filter( 'pre_determine_locale', array( 'WPCPM_Language', 'follow' ) );

/** A new Administrator who reads the site in a language, '' for one who chose none. */
function administrator_who_reads( $locale ) {
	$user = new_administrator();

	$GLOBALS['umeta'][ $user->ID ]['locale'] = $locale;

	return $user;
}

/** An email as it is sent to a person who reads a language, or, with null, to an address with no account. */
function sent_to( $id, $locale ) {
	$GLOBALS['mail'] = array();
	$build           = static function () use ( $id ) {
		return WPCPM_Mail_Templates::mail( $id, WPCPM_Mail_Templates::example_values( $id ) );
	};

	if ( null === $locale ) {
		WPCPM_Mail::send_to( 'somebody@example.org', $id, $build );
	} else {
		$GLOBALS['users'][ 500 ]           = new WP_User( 500, 'Sam Example', 'sam@example.org', array( 'wpcpm_student' ) );
		$GLOBALS['umeta'][ 500 ]['locale'] = $locale;
		WPCPM_Mail::send( 500, $id, $build );
	}

	return $GLOBALS['mail'][0] ?? array( 'subject' => 'nothing', 'body' => 'was sent' );
}

/** The two boxes of an email's page as they are drawn, as the reader of the page has them. */
function boxes_of( $id ) {
	$fields = fields_of( forms_of( page( array( 'wpcpm_emails_one' => $id, 'wpcpm_emails_do' => 'edit' ) ) )[ WPCPM_Emails::ACTION_SAVE ] ?? '' );

	return array( $fields['subject'] ?? null, str_replace( "\r\n", "\n", (string) ( $fields['body'] ?? '' ) ) );
}

/** The footer's box as it is drawn. */
function boxes_of_footer() {
	$fields = fields_of( forms_of( page( array( 'wpcpm_emails' => 'footer', 'wpcpm_emails_do' => 'edit' ) ) )[ WPCPM_Emails::ACTION_SAVE ] ?? '' );

	return str_replace( "\r\n", "\n", (string) ( $fields['body'] ?? '' ) );
}

/** Whether a text of the plugin's is in German. */
function german( $text ) { return has( $text, 'de_DE: ' ); }

const ONE = 'call-booked-student';

administrator_who_reads( '' );

$ships = WPCPM_Mail_Templates::get( ONE );
$words = array( $ships['subject'], $ships['body'] );
$foot  = WPCPM_Mail_Templates::footer_shipped();

/*
 * How an email is sent.
 */

administrator_who_reads( 'es_ES' );

ck( 'the reader of the page has it in the language they chose', determine_locale(), 'es_ES' );
ck( 'an email nobody edited goes to a person who reads German in German', array( german( sent_to( ONE, 'de_DE' )['subject'] ), german( sent_to( ONE, 'de_DE' )['body'] ) ), array( true, true ) );
ck( 'to one who chose no language in the site\'s', array( has( sent_to( ONE, '' )['subject'], '_' ), has( sent_to( ONE, '' )['body'], 'es_ES: ' ) ), array( false, false ) );
ck( 'and to an address with no account in the site\'s, whoever pressed', array( has( sent_to( 'student-registration-received', null )['subject'], 'es_ES' ), has( sent_to( 'student-registration-received', null )['body'], 'es_ES' ) ), array( false, false ) );

/*
 * The boxes hold the site's language.
 */

ck( 'the boxes open with the original in the site\'s language, whatever language the Administrator reads', boxes_of( ONE ), $words );
ck( 'the footer\'s box does too', boxes_of_footer(), $foot );


// A save of the words as they were drawn stores no edit, so the email goes on being translated.
administrator_who_reads( 'es_ES' );
$form = fields_of( forms_of( page( array( 'wpcpm_emails_one' => ONE, 'wpcpm_emails_do' => 'edit' ) ) )[ WPCPM_Emails::ACTION_SAVE ] );
press( 'handle_save', $form );
ck( 'a Save of the boxes as they were drawn stores no edit', WPCPM_Mail_Templates::edit( ONE ), null );
ck( 'and the email is still translated', german( sent_to( ONE, 'de_DE' )['subject'] ), true );

/*
 * An edit is one text for everybody.
 */

administrator_who_reads( 'es_ES' );
$form['subject'] = 'Your call, in our own words';
press( 'handle_save', $form );

$everybody = array( sent_to( ONE, 'de_DE' )['subject'], sent_to( ONE, 'es_ES' )['subject'], sent_to( ONE, '' )['subject'] );
ck( 'an edited email goes out in its own words, whatever language the person reads', $everybody, array_fill( 0, 3, 'Your call, in our own words' ) );
ck( 'its body too', has( sent_to( ONE, 'de_DE' )['body'], 'de_DE: ' . substr( $words[1], 0, 12 ) ), false );

$states = array();

// Not `$locale`: that is WordPress's own global, the site's language.
foreach ( array( 'es_ES', 'de_DE', '' ) as $reads ) {
	administrator_who_reads( $reads );
	$states[] = WPCPM_Mail_Templates::state( ONE )['state'];
}

ck( 'Administrators who read three languages see the same state', $states, array_fill( 0, 3, WPCPM_Mail_Templates::STATE_EDITED ) );

administrator_who_reads( 'de_DE' );
$page = page( array( 'wpcpm_emails_one' => ONE ) );
$fold = strstr( $page, 'id="wpcpm-email-shipped"' );
ck( 'the original an edit is compared with is in the site\'s language, on the page that is read', array( has( $fold, 'es_ES: ' ), has( words_of( $fold ), 'de_DE: ' . $words[0] ), has( words_of( $fold ), $words[0] ) ), array( false, false, true ) );
$fold = strstr( page( array( 'wpcpm_emails_one' => ONE, 'wpcpm_emails_do' => 'edit' ) ), 'id="wpcpm-email-shipped"' );
ck( 'and under the boxes', array( has( words_of( $fold ), 'de_DE: ' . $words[0] ), has( words_of( $fold ), $words[0] ) ), array( false, true ) );

ck( 'nothing is left switched', is_locale_switched(), false );

/*
 * What the pages say of it.
 */

$GLOBALS['translated'] = array();
$each                  = 'Each person gets it in the language they chose, where there is a translation. Somebody with no account gets it in the site\'s language.';
$site                  = 'Everybody gets it in the site\'s language.';
$yours                 = 'Once you change the original words, their translations stop: everybody gets your text as you wrote it, whatever language they read.';

new_administrator();

ck( 'an email nobody edited says in which language each person gets it', has( words_of( page( array( 'wpcpm_emails_one' => 'invite-student' ) ) ), $each ), true );
ck( 'one that is edited does not', has( words_of( page( array( 'wpcpm_emails_one' => ONE ) ) ), 'in the language they chose' ), false );
ck( 'one to applicants, who have no account, says the site\'s language', array( has( words_of( page( array( 'wpcpm_emails_one' => 'mentor-declined' ) ) ), $site ), has( words_of( page( array( 'wpcpm_emails_one' => 'mentor-declined' ) ) ), $each ) ), array( true, false ) );
ck( 'and so does an invitation to join an institution, which goes to an address', has( words_of( page( array( 'wpcpm_emails_one' => 'institution-invite' ) ) ), $site ), true );
ck( 'the signature and footer says it as an email does', has( words_of( page( array( 'wpcpm_emails' => 'footer' ) ) ), $each ), true );
ck( 'the boxes say, over Save, that the translations stop and everybody gets the words as they are written', has( words_of( forms_of( page( array( 'wpcpm_emails_one' => 'invite-student', 'wpcpm_emails_do' => 'edit' ) ) )[ WPCPM_Emails::ACTION_SAVE ] ), $yours ), true );
ck( 'the footer\'s too', has( words_of( forms_of( page( array( 'wpcpm_emails' => 'footer', 'wpcpm_emails_do' => 'edit' ) ) )[ WPCPM_Emails::ACTION_SAVE ] ), $yours ), true );

finish();
