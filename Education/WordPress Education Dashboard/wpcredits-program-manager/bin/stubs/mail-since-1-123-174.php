<?php
/**
 * What 1.123.174 changes on purpose in the emails a suite recorded before it, for the suites that hold a recording to
 * its bytes and pin its hash, so the recording itself is never edited.
 *
 * One change: the acknowledgement of an application to mentor said that nothing happens until the address is confirmed.
 * An Administrator can approve an applicant before that, so it says only that somebody else can ignore the message. An
 * institution's acknowledgement keeps the sentence: no institution is approved before its address is confirmed.
 *
 * Loaded with `require_once __DIR__ . '/stubs/mail-since-1-123-174.php';` from a suite's header.
 *
 * @package WPCreditsProgramManager
 */

$GLOBALS['wpcpm_since_1_123_174'] = array(
	'ignore_it' => 0,
);

/**
 * An email recorded before 1.123.174, as 1.123.174 sends it.
 *
 * @param array $mail The email as the recording holds it: `body` is read.
 * @return array
 */
function wpcpm_mail_since_1_123_174( array $mail ) {
	$mail['body'] = (string) preg_replace( '/(was given on the mentor application form at [^\r\n]*?\. If it was not you, you can ignore it): nothing happens until the address is confirmed\./', '$1.', (string) ( $mail['body'] ?? '' ), -1, $count );

	$GLOBALS['wpcpm_since_1_123_174']['ignore_it'] += $count;

	return $mail;
}

/**
 * Every email of a recording, keyed by case, as 1.123.174 sends it.
 *
 * @param array $cases Case name => the emails the recording holds for it.
 * @return array
 */
function wpcpm_mails_since_1_123_174( array $cases ) {
	foreach ( $cases as $name => $mails ) {
		$cases[ $name ] = array_map( 'wpcpm_mail_since_1_123_174', (array) $mails );
	}

	return $cases;
}
