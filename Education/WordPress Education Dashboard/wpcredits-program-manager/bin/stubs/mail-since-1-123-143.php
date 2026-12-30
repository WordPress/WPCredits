<?php
/**
 * What 1.123.143 changes on purpose in the sponsors' emails a suite recorded before it, for the suites that hold a
 * recording to its bytes and pin its hash, so the recording itself is never edited.
 *
 * Four emails to Administrators named the Sponsors screen, which leaves wp-admin. Each names no screen now, so one text
 * is true before the screen has moved and after:
 *
 * - a signed agreement received: read it at the link, then decide it on the Administrator Dashboard;
 * - what a sponsor said on its dashboard: the history is in the company's record;
 * - a code that did not work: the link opens the offer itself, by its ID;
 * - a term that ends or has ended: the day is moved in the company's record.
 *
 * A suite runs each recorded email through `wpcpm_mail_since_1_123_143()` where it compares, and reads
 * `$GLOBALS['wpcpm_since_1_123_143']` after, to say each change was made in the emails it belongs to and in no other.
 *
 * Loaded with `require_once __DIR__ . '/stubs/mail-since-1-123-143.php';` from a suite's header.
 *
 * @package WPCreditsProgramManager
 */

/** Each email's sentence as every recording before 1.123.143 holds it, and as 1.123.143 sends it. %d is the offer. */
const WPCPM_SPONSOR_MAILS_1_123_143 = array(
	'agreement' => array(
		'Accept or return it on the Administrator Dashboard. Read it first on the Sponsors screen:',
		'Read it here, then accept or return it on the Administrator Dashboard:',
	),
	'interest'  => array(
		'The full history is on the Sponsors screen.',
		"The full history is in the company's record.",
	),
	'problem'   => array(
		"The sponsor's offers and the people who claimed from them are on the Sponsors screen: https://example.test/wp-admin/admin.php?page=wpcpm-sponsors&tab=offers",
		'See the offer and who claimed a code: https://example.test/wp-admin/admin.php?page=wpcpm-sponsors&tab=offers&wpcpm_sponsor_offers_one=%d',
	),
	'term'      => array(
		'Renewal is moving the day on the Sponsors screen:',
		"To renew it, move the day in the company's record:",
	),
);

$GLOBALS['wpcpm_since_1_123_143'] = array_fill_keys( array_keys( WPCPM_SPONSOR_MAILS_1_123_143 ), 0 );

/**
 * An email recorded before 1.123.143, as 1.123.143 sends it.
 *
 * @param array $mail  The email as the recording holds it: `body` is read.
 * @param int   $offer The offer a problem was reported with, for that email alone.
 * @return array
 */
function wpcpm_mail_since_1_123_143( array $mail, $offer = 0 ) {
	foreach ( WPCPM_SPONSOR_MAILS_1_123_143 as $about => $texts ) {
		$mail['body'] = str_replace( $texts[0], str_replace( '%d', (string) $offer, $texts[1] ), (string) ( $mail['body'] ?? '' ), $count );

		$GLOBALS['wpcpm_since_1_123_143'][ $about ] += $count;
	}

	return $mail;
}
