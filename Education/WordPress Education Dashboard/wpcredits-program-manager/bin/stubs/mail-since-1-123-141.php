<?php
/**
 * What 1.123.141 changes on purpose in the emails a suite recorded before it, for the suites that hold a recording to
 * its bytes and pin its hash, so the recording itself is never edited.
 *
 * One change: the email that tells the Administrators of a new application to mentor led to the queue it waits in, on
 * the Mentors screen's Waiting for review tab, and said "It is on the queue here:". It leads to the application it is
 * about now, by the application's reference, and says what can be done there.
 *
 * A suite runs each recorded email through `wpcpm_mail_since_1_123_141()` where it compares, or a whole recording
 * through `wpcpm_mails_since_1_123_141()`, and reads `$GLOBALS['wpcpm_since_1_123_141']` after, to say the change was
 * made in the emails it belongs to and in no other.
 *
 * Loaded with `require_once __DIR__ . '/stubs/mail-since-1-123-141.php';` from a suite's header.
 *
 * @package WPCreditsProgramManager
 */

/** The notice's way to the application, as every recording before 1.123.141 holds it. */
const WPCPM_MENTOR_QUEUE_BEFORE = "It is on the queue here:\n\nhttps://example.test/wp-admin/admin.php?page=wpcpm-mentors&tab=queue\n";

/** And as 1.123.141 sends it, %s being the application's reference. */
const WPCPM_MENTOR_QUEUE_SINCE = "Read it and decide here:\n\nhttps://example.test/wp-admin/admin.php?page=wpcpm-mentors&tab=queue&mapp_ref=%s\n";

$GLOBALS['wpcpm_since_1_123_141'] = array(
	'application_link' => 0,
);

/**
 * An email recorded before 1.123.141, as 1.123.141 sends it. The reference is the one its subject names.
 *
 * @param array $mail The email as the recording holds it: `subject` and `body` are read.
 * @return array
 */
function wpcpm_mail_since_1_123_141( array $mail ) {
	$reference = preg_match( '/MAPP-\d{4}-\d{4}/', (string) ( $mail['subject'] ?? '' ), $found ) ? $found[0] : '';

	$mail['body'] = str_replace( WPCPM_MENTOR_QUEUE_BEFORE, sprintf( WPCPM_MENTOR_QUEUE_SINCE, $reference ), (string) ( $mail['body'] ?? '' ), $count );

	$GLOBALS['wpcpm_since_1_123_141']['application_link'] += $count;

	return $mail;
}

/**
 * Every email of a recording, keyed by case, as 1.123.141 sends it.
 *
 * @param array $cases Case name => the emails the recording holds for it.
 * @return array
 */
function wpcpm_mails_since_1_123_141( array $cases ) {
	foreach ( $cases as $name => $mails ) {
		$cases[ $name ] = array_map( 'wpcpm_mail_since_1_123_141', (array) $mails );
	}

	return $cases;
}
