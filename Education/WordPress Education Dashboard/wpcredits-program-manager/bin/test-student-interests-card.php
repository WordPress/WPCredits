<?php
/**
 * Interest from students, a card on the Administrator Dashboard's Overview (1.123.140): what the wp-admin Students
 * screen's Interests tab held.
 *
 * - **The card says what to do**: write to the person the student names, whose address stands on it, then say so.
 * - **The ones answered are kept in reach**, in a fold with pages, which an old address opens.
 * - **A press comes back to the card**, with its outcome.
 * - **Nothing is deleted without a question**, with scripts off too.
 *
 * The interests, their states and the handlers are the plugin's own.
 *
 * Run: php bin/test-student-interests-card.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/student-forms.php';
require_once __DIR__ . '/stubs/before-waits.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-interest.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-interests-tab.php';

if ( ! file_exists( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-interests-card.php' ) ) {
	ck( 'the card is built', false, true );
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-interests-card.php';

class_alias( 'WPCPM_Student_Interests_Card', 'Card' );
class_alias( 'WPCPM_Student_Interests_Tab', 'Tab' );
class_alias( 'WPCPM_Student_Interest', 'Interest' );

const CARD_AT = 'https://example.test/administrator-dashboard/?wpcpm_card=student-interests';

/** One interest, in a state, sent on a day. */
function wants( $name, $state, $day, array $signals = array(), array $more = array() ) {
	$id = Interest::store(
		array_merge(
			array(
				'name'           => 'Example ' . $name,
				'email'          => strtolower( $name ) . '@example.test',
				'institution'    => 'Example College',
				'country'        => 'recCOUNTRY0000002',
				'country_name'   => 'Portugal',
				'city'           => 'Porto',
				'website'        => 'https://college.example.test',
				'department'     => 'Computer Science',
				'representative' => 'Example Rep',
				'contact_email'  => 'rep+credits@example.test',
				'internships'    => array( 'Based on required hours', 'Optional' ),
				'anything'       => "First line\nSecond <b>line</b>",
			),
			$more
		),
		in_array( $state, array( 'held', 'spam' ), true ) ? $state : 'new',
		$signals,
		array( 'told' => 'I have told them.', 'sentence' => 'I agree.', 'at' => 1765000000, 'ip' => '203.0.113.0', 'agent' => 'Example browser' )
	);
	if ( in_array( $state, array( 'contacted', 'closed' ), true ) ) {
		Interest::set_state( $id, $state, 9 );
	}
	update_post_meta( $id, Interest::META_CREATED, strtotime( $day . ' 10:00:00 UTC' ) );
	$GLOBALS['posts'][ $id ]->post_date_gmt = $day . ' 10:00:00';
	$GLOBALS['posts'][ $id ]->post_date     = $day . ' 10:00:00';
	return $id;
}
/** Ana is new, Ben was held by the form's checks, Cas was answered, Dee is closed, Eli is spam. */
function here() {
	foreach ( array( 'posts', 'pmeta', 'umeta', 'users' ) as $store ) { $GLOBALS[ $store ] = array(); }
	$GLOBALS['opts']     = array( 'date_format' => 'F j, Y', 'time_format' => 'H:i' );
	$GLOBALS['next_id']  = 500;
	$GLOBALS['uid']      = 9;
	$GLOBALS['manage']   = array( 9 );
	$GLOBALS['settings'] = array( 'people_on_site' => true, 'application_spam_days' => 30, 'application_rejected_days' => 365 );
	an_account( 9, 'Example Admin', 'admin@example.test', array( 'administrator' ) );
	return array(
		'ana' => wants( 'Ana', 'new', '2026-12-05' ),
		'ben' => wants( 'Ben', 'held', '2026-12-03', array( 'links', 'site-ceiling' ) ),
		'cas' => wants( 'Cas', 'contacted', '2026-12-02' ),
		'dee' => wants( 'Dee', 'closed', '2026-12-04' ),
		'eli' => wants( 'Eli', 'spam', '2026-12-01' ),
	);
}
/** The card, as a request of its own, on a page that has read what the last press named. */
function card( array $get = array() ) {
	return drawn( static function () { WPCPM_Dashboard_Card::forget(); WPCPM_Dashboard_Card::targeted(); Card::render( Card::read() ); }, $get );
}
/** Whether the fold of answered ones stands open. */
function unfolded( $html ) {
	preg_match( '#<details[^>]*id="' . Card::ANCHOR . '"[^>]*>#', $html, $m );
	return 1 === preg_match( '#\sopen[\s>]#', $m[0] ?? '' );
}
/** What stands before the fold of answered ones, and the fold. */
function halves( $html ) {
	$at = strpos( $html, 'id="' . Card::ANCHOR . '"' );
	return false === $at ? array( $html, '' ) : array( substr( $html, 0, $at ), substr( $html, $at ) );
}
/** The students' lines on some markup, in its order: "open" or "closed" and the name, the second row, the state's tag. */
function lines_in( $html ) {
	preg_match_all( '#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner"( open)?><summary[^>]*>((?:(?!</summary>).)*)</summary><div class="wpcpm-ui-fold__body"><article id?#s', str_replace( '<article class="wpcpm-student-interest wpcpm-ui-item" id', '<article i', $html ), $m, PREG_SET_ORDER );
	return array_map( static function ( $line ) {
		$said = array_map( static function ( $class ) use ( $line ) { return preg_match( '#<span class="' . $class . '">(.*?)</span>(?=<|$)#s', $line[2], $one ) ? plain( $one[1] ) : ''; }, array( 'wpcpm-ui-fold__title', 'wpcpm-ui-fold__second', 'wpcpm-ui-fold__end' ) );
		return ( '' !== $line[1] ? 'open: ' : 'closed: ' ) . rtrim( implode( ' | ', $said ), ' |' );
	}, $m );
}
/** The students' names on some markup, in its order. */
function names_in( $html ) {
	return preg_replace( '#^\w+: Example (\w+).*$#', '$1', lines_in( $html ) );
}
/** One student's part of the card. */
function item( $html, $id ) {
	return (string) strstr( (string) strstr( $html, 'id="wpcpm-student-interest-' . $id . '"' ), '</article>', true );
}
/** The buttons of some markup, by their words. */
function buttons( $html ) {
	preg_match_all( '#<button[^>]*>(.*?)</button>#s', $html, $m );
	return array_map( 'plain', $m[1] );
}
/** A press on the card. */
function press( $html, $action, $id, array $more = array() ) {
	return pressed( $html, $action, Tab::FIELD_INTEREST, $id, array( 'WPCPM_Student_Interests_Tab', array( Tab::ACTION_CONTACTED => 'handle_contacted', Tab::ACTION_CLOSE => 'handle_close', Tab::ACTION_SPAM => 'handle_spam', Tab::ACTION_RESTORE => 'handle_restore', Tab::ACTION_DELETE => 'handle_delete' )[ $action ] ), $more );
}

echo "\n=== The card ===\n";

$ids = here();
$all = card();
list( $open, $answered ) = halves( $all );
ck( 'its name, how many wait, and it stands open', array( says( $all, 'Interest from students' ), says( $all, '2 waiting' ), false !== strpos( $all, 'id="wpcpm-student-interests"' ), 1 === preg_match( '#^.*?<details[^>]* open#s', $all ) ), array( true, true, true, true ) );
ck( 'the ones that wait, the one that waited longest first; the answered in the fold, the last answered first', array( names_in( $open ), names_in( $answered ) ), array( array( 'Ben', 'Ana' ), array( 'Dee', 'Cas', 'Eli' ) ) );
update_post_meta( $ids['cas'], Interest::META_CHANGED, time() + 60 );
ck( 'one just answered is the first there, whenever it was sent', names_in( halves( card() )[1] ), array( 'Cas', 'Dee', 'Eli' ) );
update_post_meta( $ids['cas'], Interest::META_CHANGED, get_post_meta( $ids['dee'], Interest::META_CHANGED, true ) );
ck( 'what to do, in a sentence', says( $open, 'Write to the person each student names, then press Mark as contacted. The student is sent nothing.' ), true );
ck( 'what Put back does, in the fold that offers it', says( $answered, 'Put back to New returns one to the students waiting. The student is sent nothing.' ), true );
ck( 'the fold says how many and is closed, with the way to it above', array( says( $answered, 'Contacted, closed or spam 3' ), unfolded( $all ), false !== strpos( $open, 'href="#' . Card::ANCHOR . '"' ) ), array( true, false, true ) );

echo "\n=== Each student is a line (1.123.145) ===\n";

// One printer for every card (`WPCPM_Dashboard_Card::waiting_item()`): the name, how long the student waits, the state.
$days  = static function ( $day ) { return WPCPM_Dashboard_Card::waited( strtotime( $day . ' 10:00:00 UTC' ) ); };
$lines = array( 'open: Example Ben | ' . $days( '2026-12-03' ) . ' | Held for you', 'closed: Example Ana | ' . $days( '2026-12-05' ) . ' | New' );
$today = WPCPM_Dates::day( time() );
$gone  = array( 'closed: Example Dee | Closed, ' . $today, 'closed: Example Cas | Contacted, ' . $today, 'closed: Example Eli | Spam, ' . WPCPM_Dates::day( strtotime( '2026-12-01 10:00:00 UTC' ) ) );
ck( 'the ones that wait: the name, how long, the state; the first is open', lines_in( $open ), $lines );
ck( 'the ones answered: the name, what became of it and the day, all closed', lines_in( $answered ), $gone );
/** The card as it comes back from a press on one student. */
$after = static function ( $id ) {
	WPCPM_Dashboard_Card::target( 'wpcpm-student-interests', $id );
	return card();
};
ck( 'the one the last press was made on is open too', lines_in( halves( $after( $ids['ana'] ) )[0] ), array( $lines[0], str_replace( 'closed: ', 'open: ', $lines[1] ) ) );
$back = $after( $ids['cas'] );
ck( 'an answered one is open in its fold, where it can be put back; the next page is as before', array( unfolded( $back ), lines_in( halves( $back )[1] )[1], lines_in( halves( card() )[1] ), unfolded( card() ) ), array( true, str_replace( 'closed: ', 'open: ', $gone[1] ), $gone, false ) );
ck( 'every press names its student, for the page it comes back to', array( substr_count( $all, 'name="wpcpm_return_item" value="' . $ids['ana'] . '"' ), substr_count( $all, 'name="wpcpm_return_item"' ) === substr_count( $all, 'name="wpcpm_return_to"' ) ), array( 3, true ) );

echo "\n=== One interest ===\n";

$ana = item( $all, $ids['ana'] );
ck( 'its reference, from where, since when; its line said who and the state', array( 1 === preg_match( '#<h4 class="wpcpm-ui-item__title">' . Interest::reference_of( get_post( $ids['ana'] ) ) . '</h4>#', $ana ), says( $ana, 'Example College' ), says( $ana, 'December 5, 2026' ), substr_count( before_waits( $ana ), 'wpcpm-status' ) ), array( true, true, true, 0 ) );
ck( 'the person to write to, as a link that opens an email to that mailbox alone', false !== strpos( $ana, '<a href="mailto:rep%2Bcredits@example.test">rep+credits@example.test</a>' ), true );
ck( 'and the rest of the answers, a stranger\'s markup as text', array( says( $ana, 'Porto, Portugal' ), false !== strpos( $ana, 'href="https://college.example.test"' ), says( $ana, 'Computer Science' ), says( $ana, 'Based on required hours, Optional' ), false !== strpos( $ana, 'Second &lt;b&gt;line&lt;/b&gt;' ), says( $ana, 'ana@example.test' ) ), array( true, true, true, true, true, true ) );
ck( 'what they agreed to, folded', says( $ana, 'Agreed to: I have told them. I agree.' ), true );
ck( 'its presses, the usual one first', buttons( $ana ), array( 'Mark as contacted Example Ana', 'Close Example Ana', 'Mark as spam Example Ana' ) );
$ben = item( $all, $ids['ben'] );
ck( 'a held one says why, and takes the same presses', array( says( $ben, 'It holds several links.' ), says( $ben, 'More than 40 arrived that day.' ), buttons( $ben ) ), array( true, true, array( 'Mark as contacted Example Ben', 'Close Example Ben', 'Mark as spam Example Ben' ) ) );
$cas = item( $all, $ids['cas'] );
ck( 'an answered one says who did and when, and can be put back', array( 1 === preg_match( '#Changed on .* by Example Admin\.#', plain( $cas ) ), buttons( $cas ) ), array( true, array( 'Close Example Cas' ) ) );
ck( 'each that waits is an orange notice, a held one too; an answered one, a closed one and a spam one are none', array_map( static function ( $who ) use ( $all, $ids ) { return substr_count( item( $all, $ids[ $who ] ), 'wpcpm-ui-decide--waits' ); }, array( 'ana', 'ben', 'cas', 'dee', 'eli' ) ), array( 1, 1, 0, 0, 0 ) );
ck( 'a closed one and a spam one: back, or away for good', array( buttons( item( $all, $ids['dee'] ) ), buttons( item( $all, $ids['eli'] ) ) ), array( array( 'Put back to New Example Dee', 'Delete for good Example Dee' ), array( 'Put back to New Example Eli', 'Delete for good Example Eli' ) ) );
$odd = wants( 'Odd', 'new', '2026-12-06', array(), array( 'website' => 'javascript:alert(1)', 'contact_email' => 'no address', 'department' => '', 'representative' => '' ) );
$odd = item( card(), $odd );
ck( 'a site that is no web address and an address that is none are text; an empty answer says so', array( substr_count( $odd, 'href="javascript' ), substr_count( $odd, 'mailto:no' ), says( $odd, 'no address' ), says( $odd, 'Not answered' ) ), array( 0, 0, true, true ) );

echo "\n=== The presses ===\n";

$ids  = here();
$all  = card();
$back = 'redirect: ' . CARD_AT;
ck( 'Mark as contacted comes back to the card', array( press( $all, Tab::ACTION_CONTACTED, $ids['ana'] ), Interest::state_of( get_post( $ids['ana'] ) ) ), array( array( 'sint-contacted', $back ), 'contacted' ) );
$flash = get_user_meta( 9, 'wpcpm_flash', true );
ck( 'and names it, for the page to say the outcome on it, and the student\'s line', array( $flash[ WPCPM_Dashboard_Card::TARGET ] ?? null, $flash[ WPCPM_Dashboard_Card::ITEM ] ?? null ), array( 'wpcpm-student-interests', $ids['ana'] ) );
ck( 'and whose it was', $flash[ Tab::FLASH_WHO ] ?? null, 'Example Ana' );
ck( 'the words name the button, and the student', array( Tab::messages()['sint-contacted'][1], Tab::messages( 'Example Ana' )['sint-contacted'][1], Tab::messages( 'Example Ana' )['sint-restored'][1] ), array( 'The interest is marked as contacted.', 'The interest of Example Ana is marked as contacted.', 'The interest of Example Ana is put back to New.' ) );
ck( 'the link above the fold names what is in it', says( $open, 'See the 3 contacted, closed or spam' ), true );
ck( 'deleting asks first in the browser, by name', 1 === preg_match( '#data-wpcpm-confirm="Delete the interest of Example Eli for good\? It cannot be brought back\."#', $all ), true );
$asked = press( $all, Tab::ACTION_DELETE, $ids['eli'] );
ck( 'and on a page of its own where the browser did not', array( 0 === strpos( (string) $asked[1], 'wp_die: ' ), null !== Interest::interest( $ids['eli'] ) ), array( true, true ) );
ck( 'answered, it deletes and comes back', array( press( $all, Tab::ACTION_DELETE, $ids['eli'], array( WPCPM_Request::CONFIRMED => WPCPM_Request::CONFIRMED_VALUE ) ), Interest::interest( $ids['eli'] ) ), array( array( 'sint-deleted', $back ), null ) );
ck( 'one that cannot be deleted is refused before the question', press( str_replace( 'value="' . $ids['dee'] . '"', 'value="' . $ids['ben'] . '"', str_replace( wp_create_nonce( Tab::ACTION_DELETE . '_' . $ids['dee'] ), wp_create_nonce( Tab::ACTION_DELETE . '_' . $ids['ben'] ), $all ) ), Tab::ACTION_DELETE, $ids['ben'] ), array( 'sint-state', $back ) );

echo "\n=== Few and many ===\n";

here();
foreach ( Interest::in_states( array( 'new', 'held' ) ) as $post ) { Interest::set_state( $post->ID, 'closed', 9 ); }
$none = card();
ck( 'with none waiting it says so, folded, the answered still in reach', array( says( $none, 'No student is waiting for an answer.' ), says( $none, '0 waiting' ), 1 === preg_match( '#^.*?<details[^>]* open#s', $none ), count( names_in( $none ) ) ), array( true, true, false, 5 ) );
$old = card( array( 'wpcpm_student_interests_page' => '1' ) );
ck( 'an address that asks for the answered opens the card and the fold', array( 1 === preg_match( '#^.*?<details[^>]* open#s', $old ), unfolded( $old ), Card::read()['answered_open'] ), array( true, true, false ) );
foreach ( range( 1, 24 ) as $n ) { wants( 'N' . $n, 'closed', '2026-11-' . sprintf( '%02d', $n ) ); }
$second = card( array( 'wpcpm_student_interests_page' => '2', 'wpcpm_student_interests_rows' => '20' ) );
ck( 'the answered come in pages', array( count( names_in( $second ) ), says( $second, 'Contacted, closed or spam 29' ), false !== strpos( $second, 'wpcpm_card=student-interests' ), false !== strpos( $second, 'wpcpm_student_interests_page=1' ) ), array( 9, true, true, true ) );
ck( 'a choice of whose work holds the ones it names', array_map( static function ( $post ) { return $post->post_title; }, Card::read( static function ( $id ) { return false !== strpos( get_post( $id )->post_title, 'N1' ); } )['answered'] ), array( 'Example N19', 'Example N18', 'Example N17', 'Example N16', 'Example N15', 'Example N14', 'Example N13', 'Example N12', 'Example N11', 'Example N10', 'Example N1' ) );
/** Whose work is shown, as far as the card asks. */
if ( ! class_exists( 'WPCPM_Work_Filter' ) ) { class WPCPM_Work_Filter {
	public static function holds_one( array $asked, int $assigned, string $country, string $name ): bool { return $asked === array( 'country' => $name ) && 0 === $assigned && 'recCOUNTRY0000002' === $country; }
	public static function shown() { return true; }
	public static function asked() { return array(); }
	public static function args( array $asked ) { return array( 'wpcpm_work_country' => 'Portugal' ); }
} }
$one = wants( 'Uma', 'new', '2026-12-09' );
ck( 'by its own country, with no Administrator; one deleted since is nobody\'s', array( Card::held_by( array( 'country' => 'Portugal' ), $one ), Card::held_by( array( 'country' => 'Italy' ), $one ), Card::held_by( array( 'country' => 'Portugal' ), 99999 ) ), array( true, false, false ) );
ck( 'and the pages keep the choice', false !== strpos( card( array( 'wpcpm_student_interests_page' => '2', 'wpcpm_student_interests_rows' => '20' ) ), 'wpcpm_work_country=Portugal' ), true );
$ids = here();
foreach ( range( 1, 60 ) as $n ) { wants( 'W' . $n, 'new', '2026-12-10' ); }
$read = Card::read();
ck( 'more than the card draws: the oldest, and how many more wait', array( count( $read['open'] ), $read['open_total'], says( card(), '12 more' ) ), array( 50, 62, true ) );

ck( 'nothing unmodeled was asked', array( $GLOBALS['sent'] ?? array(), $GLOBALS['mail'] ?? array() ), array( array(), array() ) );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
