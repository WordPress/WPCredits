<?php
/**
 * How many students a mentor can take: the card on the Mentor Report Card where a mentor says it (1.123.183).
 *
 * What is pinned here and why:
 *
 * - **What is an answer:** a whole number from 0 to 20, and nothing at all, which takes an answer back; 21, -1, 2.5 and
 *   words are refused in words, and what was typed stays in the field.
 * - **Who says it:** the mentor alone and about themselves; another account's number under a nonce, and a request with a
 *   wrong nonce or none, write nothing. A record that takes no answer, an inactive, an erased or a removed one, has no card.
 * - **Where it is kept:** on the mentor's record, on the mentor's own ground, with a history line that holds the value
 *   before and after. While the site does not keep the records, no card is drawn and nothing is written.
 *
 * Nobody is emailed by any of it. The record, its history, the lock and the form's parts are the plugin's own.
 *
 * Run from the plugin root:  php bin/test-mentor-places.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/stubs/mentor-hours-world.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-hours.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-cohort-timeline.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-places.php';

class_alias( 'WPCPM_Mentor_Places', 'Places' );

/** The card one person draws of a mentor's page. */
function card( $mentor, $viewer = 0 ) {
	request( $viewer > 0 ? $viewer : $mentor );
	return Places::render( $GLOBALS['users'][ $mentor ] );
}

/** A press of Save: what came of it, the address or the refusal. */
function save( $mentor, $typed, array $over = array() ) {
	request( $over['uid'] ?? $mentor );
	$_POST    = array_filter( array( 'mentor' => (string) $mentor, 'places' => $typed, '_wpnonce' => array_key_exists( 'nonce', $over ) ? $over['nonce'] : wp_create_nonce( 'wpcpm_mentor_places_' . $mentor ) ), 'is_string' );
	$_REQUEST = $_POST;
	try {
		Places::handle();
	} catch ( Went $went ) {
		return str_replace( 'https://example.test', '', $went->getMessage() );
	} catch ( Died $died ) {
		return $died->getCode() . ' ' . $died->getMessage();
	}
	return 'nothing came of it';
}

/** What a record holds; the number of history lines. */
function held( $post ) { return get_post_meta( $post, '_wpcpm_mrec_places', true ); }
function lines() { return array_values( array_filter( $GLOBALS['posts'], static function ( $post ) { return WPCPM_Institution_Audit::POST_TYPE === $post->post_type; } ) ); }

/** The value the field starts at, or "no field"; its type; whether a text stands in a drawing. */
function field( $html ) { return preg_match( '#<input type="(?:number|text)"[^>]* name="places"[^>]* value="([^"]*)"#', $html, $m ) ? $m[1] : 'no field'; }
function kind( $html ) { return preg_match( '#<input type="([a-z]+)"[^>]* name="places"#', $html, $m ) ? $m[1] : 'no field'; }
function says( $html, $text ) { return false !== strpos( plain( $html ), $text ); }

fresh();
$GLOBALS['settings']['students_per_mentor'] = 4;
$ada = mentor( 21, 'Ada Example' );
$ben = mentor( 22, 'Ben Example' );

// ---------------------------------------------------------------- what is an answer
ck( 'a whole number from 0 to 20 is an answer, and so is nothing at all', array_map( array( 'WPCPM_Mentor_Places', 'read' ), array( '0', '5', '05', ' 20 ', '', '  ' ) ), array( 0, 5, 5, 20, '', '' ) );
ck( 'more than 20, less than 0, a part of one and words are none', array_map( array( 'WPCPM_Mentor_Places', 'read' ), array( '21', '100', '-1', '2.5', '2,5', '1e1', '+5', 'five', '5 students', "5\n6" ) ), array_fill( 0, 10, null ) );

// ---------------------------------------------------------------- the card
$html = card( 21 );
ck( 'the card asks one question, in words that say what it is for and that no student is taken away', array( substr_count( $html, '<section class="wpcpm-mentor-places" id="wpcpm-mentor-places">' ), plain( $html ) ), array( 1, 'Students you can take This is for planning. A smaller number takes no student away from you. How many students can you mentor at the same time? Optional Count the students you have now too. From 0 to 20; 0 means none for now. While it is empty, the program plans with 4. Save' ) );
ck( 'one number field from 0 to 20, empty while nothing is said, and one button', array( field( $html ), substr_count( $html, '<input type="number"' ), 1 === preg_match( '#<input type="number"[^>]* min="0" max="20" step="1" inputmode="numeric"#', $html ), substr_count( $html, '<button' ) ), array( '', 1, true, 1 ) );
$GLOBALS['settings']['students_per_mentor'] = 1;
ck( 'the number an empty field counts as is the setting\'s', says( card( 21 ), 'the program plans with 1.' ), true );
$GLOBALS['settings']['students_per_mentor'] = 4;

// ---------------------------------------------------------------- saving, changing, 0 and empty
ck( 'a number is saved, and the press goes back to the card', array( save( 21, '5' ), held( $ada ), held( $ben ) ), array( '/mentor/#wpcpm-mentor-places', '5', '' ) );
$html = card( 21 );
ck( 'the card says so and holds the number', array( says( $html, 'Saved. You can take 5 students at the same time.' ), field( $html ), says( card( 21 ), 'Saved.' ) ), array( true, '5', false ) );
$last = lines()[0];
ck( 'the record\'s history has one line, by the mentor, on their own ground, with the value before and after', array( count( lines() ), $last->post_content, (int) $last->post_author, get_post_meta( $last->ID, WPCPM_Institution_Audit::META_GROUND, true ) ), array( 1, 'Number of students the mentor can take changed from not said to 5.', 21, WPCPM_Institution_Audit::GROUND_MENTOR ) );
save( 21, ' 1 ' );
ck( 'it can be changed, with a space typed beside it, and one student is one', array( held( $ada ), says( card( 21 ), 'Saved. You can take 1 student at the same time.' ), lines()[1]->post_content ), array( '1', true, 'Number of students the mentor can take changed from 5 to 1.' ) );
save( 21, '0' );
$html = card( 21 );
ck( '0 is none for now, and stays a 0 in the field', array( held( $ada ), says( $html, 'Saved. You can take no students for now.' ), field( $html ) ), array( '0', true, '0' ) );
save( 21, '' );
$html = card( 21 );
ck( 'and it can be emptied again', array( held( $ada ), says( $html, 'Saved. You have not said a number.' ), field( $html ), lines()[3]->post_content ), array( '', true, '', 'Number of students the mentor can take changed from 0 to not said.' ) );
save( 21, '' );
ck( 'the same again writes no second line', count( lines() ), 4 );

// ---------------------------------------------------------------- what is refused
save( 21, '5' );
// A browser draws a number field with words in it empty, so words come back in a field of text.
foreach ( array( '21' => 'number', '-1' => 'number', '2.5' => 'number', 'many' => 'text', '2,5' => 'text' ) as $typed => $kind ) {
	$typed = (string) $typed;
	$went = save( 21, $typed );
	$html = card( 21 );
	ck( $typed . ' is refused in words at the field and over the form, and stays typed', array( $went, held( $ada ), says( $html, 'Nothing was saved. One answer needs a change.' ), 2 === substr_count( plain( $html ), 'Write a whole number from 0 to 20, or leave it empty.' ), field( $html ), kind( $html ), 1 === preg_match( '#<input type="' . $kind . '"[^>]* aria-invalid="true"#', $html ), 'text' === $kind && false !== strpos( $html, ' max="' ) ), array( '/mentor/#wpcpm-mentor-places', '5', true, true, $typed, $kind, true, false ) );
}
$html = card( 21 );
ck( 'the next visit shows what the record holds, in a number field', array( field( $html ), kind( $html ) ), array( '5', 'number' ) );
save( 21, '21' );
save( 21, '6' );
ck( 'a good answer after a refused one leaves nothing of it', array( field( card( 21 ) ), held( $ada ) ), array( '6', '6' ) );
$count = count( lines() );
ck( 'another mentor\'s number cannot be saved, by a mentor or an Administrator', array( save( 22, '9', array( 'uid' => 21 ) ), held( $ben ) ), array( '403 You can only save your own number.', '' ) );
ck( 'nor anything with a nonce of something else, or with none', array( save( 21, '9', array( 'nonce' => 'wrong' ) ), save( 21, '9', array( 'nonce' => null ) ), held( $ada ) ), array( '403 The link has expired.', '403 The link has expired.', '6' ) );
save( 21, null );
ck( 'a request without the field is no wish to empty it', array( held( $ada ), says( card( 21 ), 'Write a whole number from 0 to 20' ) ), array( '6', true ) );
ck( 'and none of it is in the history', count( lines() ), $count );

// ---------------------------------------------------------------- who has the card
$GLOBALS['users'][7] = new WP_User( 7, 'Olga Example', array( 'administrator' ) );
ck( 'an Administrator who reads a mentor\'s page has no card: they change the number on All mentors', card( 21, 7 ), '' );
$olga = mentor( 7, 'Olga Example' );
$GLOBALS['users'][7] = new WP_User( 7, 'Olga Example', array( 'administrator' ) );
ck( 'an Administrator who is a mentor has it on their own page', array( field( card( 7 ) ), save( 7, '3' ), held( $olga ) ), array( '', '/mentor/#wpcpm-mentor-places', '3' ) );
$GLOBALS['users'][31] = new WP_User( 31, 'Nobody Example' );
$gone                 = mentor( 23, 'Cleo Example', array( 'state' => 'inactive' ) );
$erased               = mentor( 24, 'Dana Example' );
erase( $erased );
ck( 'somebody with no record, an inactive mentor and an erased record have none, and nothing is saved for them', array( card( 31 ), card( 23 ), card( 24 ), save( 31, '3' ), save( 23, '3' ), save( 24, '3' ), held( $gone ), held( $erased ) ), array( '', '', '', '/mentor/#wpcpm-mentor-places', '/mentor/#wpcpm-mentor-places', '/mentor/#wpcpm-mentor-places', '', '' ) );

$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => now(), 'until' => now() + 3600, 'by' => 7 );
save( 21, '8' );
$html = card( 21 );
ck( 'while changes to people are held, nothing is saved, the card says why, and the number stays typed', array( held( $ada ), says( $html, WPCPM_People_Freeze::sentence() ), field( $html ), field( card( 21 ) ) ), array( '6', true, '8', '8' ) );
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
save( 21, '6' );
$GLOBALS['refuse_writes'] = true;
save( 21, '9' );
unset( $GLOBALS['refuse_writes'] );
$html = card( 21 );
ck( 'when the write fails the card says so and keeps what was typed', array( held( $ada ), says( $html, 'Your number could not be saved. What you typed is still here: press Save again.' ), field( $html ) ), array( '6', true, '9' ) );

$GLOBALS['settings']['people_on_site'] = 0;
ck( 'while the site does not keep the records, no card is drawn and nothing is written', array( card( 21 ), save( 21, '9' ), held( $ada ) ), array( '', '/mentor/#wpcpm-mentor-places', '6' ) );
ck( 'nobody was emailed', $GLOBALS['mails'], array() );

Places::init();
ck( 'the form\'s handler is registered', $GLOBALS['actions']['admin_post_wpcpm_mentor_places'] ?? null, array( array( 'WPCPM_Mentor_Places', 'handle' ) ) );

finish();
