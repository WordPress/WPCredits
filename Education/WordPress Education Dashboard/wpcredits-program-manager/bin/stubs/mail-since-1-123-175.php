<?php
/**
 * What 1.123.175 changed in the emails, for the suites that compare the bytes sent with an older recording.
 *
 * One change: the acknowledgement of an application to mentor said that the application cannot go further until the link
 * is followed. An Administrator can approve an applicant before that, so it says what the link is for. An institution's
 * acknowledgement keeps the sentence: no institution is approved before its address is confirmed.
 *
 * Loaded with `require_once __DIR__ . '/stubs/mail-since-1-123-175.php';` from a suite's header, and read after
 * `wpcpm_mail_since_1_123_26()`, which puts the sentence of 1.123.26 into the recording.
 *
 * @package WPCreditsProgramManager
 */

$GLOBALS['wpcpm_since_1_123_175'] = array(
	'link' => 0,
);

/**
 * An email recorded before 1.123.175, as 1.123.175 sends it.
 *
 * @param array $mail The email as the recording holds it: `body` is read.
 * @return array
 */
function wpcpm_mail_since_1_123_175( array $mail ) {
	$body = (string) ( $mail['body'] ?? '' );

	if ( false !== strpos( $body, 'was given on the mentor application form at ' ) ) {
		$mail['body'] = str_replace( 'Please follow this link: we cannot take your application further until you do.', 'Please follow this link, so that we can write to you about your application.', $body, $count );

		$GLOBALS['wpcpm_since_1_123_175']['link'] += $count;
	}

	return $mail;
}

/**
 * Every email of a recording, keyed by case, as 1.123.175 sends it.
 *
 * @param array $cases Case name => the emails the recording holds for it.
 * @return array
 */
function wpcpm_mails_since_1_123_175( array $cases ) {
	foreach ( $cases as $name => $mails ) {
		$cases[ $name ] = array_map( 'wpcpm_mail_since_1_123_175', (array) $mails );
	}

	return $cases;
}
