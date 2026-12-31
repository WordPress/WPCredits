<?php
/**
 * Changing several schools of Partnerships at once, on the screen: the boxes, the bar, the review page, what a press
 * says, Undo and the list of changes. What is saved is bin/test-institution-talks-bulk.php's.
 *
 * Run: php bin/test-institution-talks-bulk-view.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/stubs/talks-world.php';
require_once __DIR__ . '/stubs/settings-link.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-list-state.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-export.php';
if ( ! class_exists( 'WPCPM_Program' ) ) {
	class WPCPM_Program { public static function labels() { return array( 'In Sensei' => 'WordPress Credits Program 150h' ); } }
}
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-tracks.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-talks-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-talks-bulk.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-talks-bulk-view.php';

class_alias( 'WPCPM_Institution_Talks_Bulk', 'Bulk' );
const PUPIL = 'recEXA00000000009'; // A school at the stage Student, assigned to 11.

/** The view for one reader, as a request of its own. */
function page( array $get = array( 'wpcpm_talks_who' => 'all' ), $uid = 7 ) {
	$GLOBALS['uid'] = (int) $uid;
	$_GET           = $get;
	WPCPM_Institution_Talks_View::forget();
	WPCPM_UI::enter( 'administrator' );
	ob_start();
	WPCPM_Institution_Talks_View::render( $GLOBALS['users'][ (int) $uid ], array( 'page_name' => '<h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1>' ) );
	$html = (string) ob_get_clean();
	WPCPM_UI::leave();
	$_GET = array();
	return $html;
}
/** A press of one of the view's forms, as drawn, with edits over it: how it ended. */
function press( $html, $action, array $edits = array(), $uid = 7 ) {
	$GLOBALS['uid'] = (int) $uid;
	$form           = '';
	foreach ( explode( '<form ', $html ) as $piece ) {
		if ( has( $piece, 'value="' . $action . '"' ) ) { $form = '<form ' . strstr( $piece, '</form>', true ) . '</form>'; break; }
	}
	if ( '' === $form ) { return 'no such form'; }
	$_POST = array_merge( as_drawn( $form ), $edits );
	if ( Bulk_View::ACTION_REVIEW === $action && ! isset( $_POST[ Bulk_View::FIELD ] ) ) { $_POST[ Bulk_View::FIELD ] = ticked( $html ); }
	$method = array( Bulk_View::ACTION_REVIEW => 'handle_review', Bulk_View::ACTION_APPLY => 'handle_apply', Bulk_View::ACTION_UNDO => 'handle_undo' )[ $action ];
	try {
		call_user_func( array( 'WPCPM_Institution_Talks_Bulk_View', $method ) );
	} catch ( Exception $e ) {
		$_POST = array();
		return $e->getMessage();
	}
	$_POST = array();
	return 'no end';
}
/** The boxes drawn: key => whether it is ticked, null for one that cannot be. */
function boxes( $html ) {
	preg_match_all( '#<input type="checkbox"([^>]*)>#', $html, $m );
	$out = array();
	foreach ( $m[1] as $attrs ) {
		if ( preg_match( '#name="' . preg_quote( Bulk_View::FIELD, '#' ) . '\[\]" value="([^"]*)"#', $attrs, $v ) ) { $out[ $v[1] ] = has( $attrs, ' disabled' ) ? null : has( $attrs, ' checked' ); }
	}
	return $out;
}
function ticked( $html ) { return array_keys( array_filter( boxes( $html ) ) ); }
/** Follow a redirect of the view: the page it lands on. */
function land( $end, $uid = 7 ) {
	if ( 0 !== strpos( $end, 'redirect:' ) ) { return $end; }
	parse_str( (string) parse_url( substr( $end, 9 ), PHP_URL_QUERY ), $get );
	return page( $get, $uid );
}
function bar_of( $html ) { return preg_match( '#<form [^>]*id="wpcpm-talks-bulk".*?</form>#s', $html, $m ) ? $m[0] : ''; }
/** The world with a school at Student and one lead of 7's. */
function here() {
	fresh();
	$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows'][ PUPIL ] = row( PUPIL, 'Szkoła Studencka', 'Student', array( 'country' => PL, 'country_name' => 'Polska' ) );
	WPCPM_Institutions_Index::forget_cached();
	WPCPM_Institution_Record::set( PUPIL, array( 'assigned' => 11 ) );
	return WPCPM_Institution_Leads::add( array( 'name' => 'Example & Sons College', 'country' => PL, 'assigned' => 7, 'source' => 'test' ), 7, false );
}

class_alias( 'WPCPM_Institution_Talks_Bulk_View', 'Bulk_View' );

echo "=== The boxes and the bar ===\n";

$lead = here();
$html = page();
$bar  = bar_of( $html );
ck( 'each school of the list has a box, none ticked, that belongs to the bar\'s form', array( count( boxes( $html ) ), ticked( $html ), substr_count( $html, 'form="wpcpm-talks-bulk"' ), isset( boxes( $html )[ $lead ], boxes( $html )[ S ] ) ), array( 5, array(), 5, true ) );
ck( 'a box says whose it is', has( $html, 'Select Example &amp; Sons College' ), true );
ck( 'the bar: how many are selected, all of them at a press, the two fields and the review', array( has( plain( $bar ), 'Change several schools at once' ) && has( plain( $bar ), 'Select them in the list below.' ), has( plain( $bar ), 'Select all 5 found' ), 1 === preg_match( '#<label[^>]*>New Administrator</label><select[^>]*name="assigned"[^>]*><option value="" selected>Keep as it is</option><option value="7">You</option>.*<option value="0">Nobody</option></select>#s', $bar ), 1 === preg_match( '#<label[^>]*>New follow-up date</label><input type="date"[^>]*name="follow_up"#', $bar ), has( $bar, '>Change selected schools</button>' ) ), array( true, true, true, true, true ) );
ck( 'and it carries the list\'s own choices', has( bar_of( page( array( 'wpcpm_talks_who' => 'all', 'wpcpm_talks_admin' => '11', 'wpcpm_talks_find' => 'szko' ) ) ), 'name="wpcpm_talks_admin" value="11"' ), true );
WPCPM_Institution_Leads::close( $lead, 7 );
ck( 'a closed lead that Find finds has a box that cannot be ticked', boxes( page( array( 'wpcpm_talks_who' => 'all', 'wpcpm_talks_find' => 'sons' ) ) ), array( $lead => null ) );
ck( 'with nothing but that, and on an empty list, there is no bar', array( bar_of( page( array( 'wpcpm_talks_who' => 'all', 'wpcpm_talks_find' => 'sons' ) ) ), bar_of( page( array( 'wpcpm_talks_who' => 'all', 'wpcpm_talks_find' => 'nothing has this name' ) ) ) ), array( '', '' ) );

echo "\n=== A share handed over is whole: the schools at Student too ===\n";

here();
ck( 'the whole list holds them too, as every list does (1.123.139)', isset( boxes( page( array( 'wpcpm_talks_who' => 'all' ) ) )[ PUPIL ] ), true );
$html = page( array( 'wpcpm_talks_admin' => '11' ) );
ck( 'one Administrator\'s list ends with them, their stage open as every stage of a filtered list is', array( isset( boxes( $html )[ PUPIL ] ), 1 === preg_match( '#<section class="wpcpm-ui-fold-card" id="wpcpm-talks-stage-student"><details class="wpcpm-ui-fold" open>#', $html ) ), array( true, true ) );
ck( 'and they count in Select all', has( plain( bar_of( $html ) ), 'Select all ' . count( boxes( $html ) ) . ' found' ), true );

echo "\n=== The schools of a closed stage (1.123.145) ===\n";

/** The boxes that stand in stages drawn closed: school => ticked. */
function closed_boxes( $html ) {
	preg_match_all( '#<section class="wpcpm-ui-fold-card" id="wpcpm-talks-stage-[a-z0-9-]+"><details class="wpcpm-ui-fold">.*?</details></section>#s', $html, $m );
	return boxes( implode( '', $m[0] ) );
}
$lead = here();
WPCPM_Institution_Leads::update( $lead, array( 'follow_up' => '2020-01-06' ), 7, false );
$html = page( array( 'wpcpm_talks_who' => 'all' ) );
$shut = closed_boxes( $html );
ck( 'the list holds closed stages with schools in them; the stage with a follow-up due is open', array( count( $shut ) > 0, isset( $shut[ $lead ] ), isset( boxes( $html )[ $lead ] ) ), array( true, false, true ) );
ck( 'the box that changes several stands over the stages, in none of them, and its count is of every school, the closed stages\' too', array( strpos( $html, 'id="wpcpm-talks-bulk"' ) < strpos( $html, 'id="wpcpm-talks-stage-' ), has( plain( bar_of( $html ) ), 'Select all ' . count( boxes( $html ) ) . ' found' ) ), array( true, true ) );
$picked = array_keys( $shut );
$end    = press( $html, Bulk_View::ACTION_REVIEW, array( Bulk_View::FIELD => $picked, 'follow_up' => '2026-12-15' ) );
ck( 'the schools of a closed stage are changed as any other', has( land( $end ), 1 === count( $picked ) ? '>Change 1 school?</p>' : '>Change ' . count( $picked ) . ' schools?</p>' ), true );
preg_match( '#<a [^>]*href="([^"]*)"[^>]*>Go back</a>#', land( $end ), $go );
parse_str( (string) parse_url( html_entity_decode( $go[1] ?? '' ), PHP_URL_QUERY ), $get );
$back = page( $get );
ck( 'gone back from, the stage that holds one stands open, its box still ticked', array( ticked( $back ), array_intersect( $picked, array_keys( closed_boxes( $back ) ) ) ), array( $picked, array() ) );
$end  = press( $html, Bulk_View::ACTION_REVIEW, array( Bulk_View::FIELD => $picked ) );
$back = land( $end );
ck( 'refused (no change was chosen), the bar says why and the stage that holds a school of it stands open, its box still ticked', array( has( bar_of( $back ), 'wpcpm-talks__message' ), ticked( $back ), array_intersect( $picked, array_keys( closed_boxes( $back ) ) ) ), array( true, $picked, array() ) );

echo "\n=== Select all, without the script ===\n";

here();
$all = page( array( 'wpcpm_talks_admin' => '11', 'wpcpm_talks_all' => '1' ) );
ck( 'every school the list found is ticked, the stage that holds one is open, and the bar says how many', array( count( ticked( $all ) ) === count( boxes( $all ) ), has( $all, 'id="wpcpm-talks-stage-student"><details class="wpcpm-ui-fold" open>' ), has( plain( bar_of( $all ) ), count( boxes( $all ) ) . ' selected' ) ), array( true, true, true ) );
for ( $i = 1; $i <= 134; $i++ ) { WPCPM_Institution_Leads::add( array( 'name' => sprintf( 'Example College %03d', $i ), 'country' => JP, 'assigned' => 12, 'source' => 'test' ), 7, false ); }
$html = page( array( 'wpcpm_talks_admin' => '12' ) );
ck( 'a stage draws its first 20 and the link says how many it found, the ones not drawn too; the list has no pages, so there is no second link', array( count( boxes( $html ) ), has( plain( bar_of( $html ) ), 'Select all 134 found' ), substr_count( bar_of( $html ), '<a ' ) ), array( 20, true, 2 ) );
$many = page( array( 'wpcpm_talks_admin' => '12', 'wpcpm_talks_all' => '1' ) );
ck( 'and ticks every one, the group that holds them drawn whole', array( count( ticked( $many ) ), count( boxes( $many ) ) ), array( 134, 134 ) );
$out = ticked( $many )[7];
$end = press( $many, Bulk_View::ACTION_REVIEW, array( Bulk_View::FIELD => array_values( array_diff( ticked( $many ), array( $out ) ) ), 'follow_up' => '2026-12-15' ) );
preg_match( '#<a [^>]*href="([^"]*)"[^>]*>Go back</a>#', land( $end ), $go );
parse_str( (string) parse_url( html_entity_decode( $go[1] ?? '' ), PHP_URL_QUERY ), $get );
ck( 'one of them cleared is not changed, and going back keeps the rest', array( has( land( $end ), '>Change 133 schools?</p>' ), count( ticked( page( $get ) ) ), in_array( $out, ticked( page( $get ) ), true ) ), array( true, 133, false ) );
for ( $i = 135; $i <= 501; $i++ ) { WPCPM_Institution_Leads::add( array( 'name' => sprintf( 'Example College %03d', $i ), 'country' => JP, 'assigned' => 12, 'source' => 'test' ), 7, false ); }
$many = page( array( 'wpcpm_talks_admin' => '12', 'wpcpm_talks_all' => '1' ) );
ck( 'past the most one change takes, the link says so and ticks as many', array( has( plain( bar_of( $many ) ), 'Select the first 500 of 501' ), count( ticked( $many ) ), ticked( $many ) === array_slice( array_keys( boxes( $many ) ), 0, 500 ) ), array( true, 500, true ) );
$back = land( press( $many, Bulk_View::ACTION_REVIEW, array( Bulk_View::FIELD => array_keys( boxes( $many ) ), 'follow_up' => '2026-12-15' ) ) );
ck( 'one more ticked by hand is refused in words at the bar, not left out; the ticks and what was typed stay', array( has( plain( bar_of( $back ) ), 'You selected more than 500 schools, the most one change takes. Select fewer, for example one country at a time.' ), count( ticked( $back ) ), has( bar_of( $back ), 'value="2026-12-15"' ) ), array( true, 501, true ) );

echo "\n=== The page to confirm on ===\n";

$lead = here();
$html = page( array( 'wpcpm_talks_who' => 'all', 'wpcpm_talks_country' => 'Polska' ) );
ck( 'without its nonce, for a member, and outside site mode: refused', array(
	press( $html, Bulk_View::ACTION_REVIEW, array( '_wpnonce' => 'x' ) ),
	0 === strpos( press( $html, Bulk_View::ACTION_REVIEW, array(), 40 ), 'wp_die:' ),
), array( 'nonce:' . Bulk_View::ACTION_REVIEW, true ) );
$GLOBALS['on_site'] = false;
$off                = press( $html, Bulk_View::ACTION_REVIEW );
$GLOBALS['on_site'] = true;
ck( 'the site not keeping the record: refused too', 0 === strpos( $off, 'wp_die:' ), true );
$end  = press( $html, Bulk_View::ACTION_REVIEW, array( 'assigned' => '12', 'follow_up' => '2026-12-15' ) );
$back = land( $end );
ck( 'no school ticked: back at the bar, the list as it was, the two choices kept', array( has( $end, 'wpcpm_talks_country=Polska' ), has( $end, '#wpcpm-talks-bulk' ), has( plain( bar_of( $back ) ), 'Select at least one school.' ), has( bar_of( $back ), '<option value="12" selected>' ), has( bar_of( $back ), 'value="2026-12-15"' ) ), array( true, true, true, true, true ) );
$end_tracks = press( page( array( 'wpcpm_talks_who' => 'all', 'wpcpm_talks_tracks' => 'none' ) ), Bulk_View::ACTION_REVIEW );
ck( 'a list narrowed by the tracks offered is kept as well (1.123.165)', has( $end_tracks, 'wpcpm_talks_tracks=none' ), true );
land( $end_tracks );
$back = land( press( $html, Bulk_View::ACTION_REVIEW, array( Bulk_View::FIELD => array( S, $lead ) ) ) );
ck( 'nothing chosen for them: said, and the ticks kept', array( has( plain( bar_of( $back ) ), 'Choose a new Administrator, a new follow-up date, or both.' ), ticked( $back ) ), array( true, array( $lead, S ) ) );
ck( 'said once', has( page(), 'Choose a new Administrator, a new follow-up date, or both.' ), false );

$end    = press( $html, Bulk_View::ACTION_REVIEW, array( Bulk_View::FIELD => array( S, $lead ), 'assigned' => '11', 'follow_up' => '2026-12-15' ) );
$review = land( $end );
$words  = plain( $review );
ck( 'the page to confirm on: how many it asks about, what they will have, each school with what it has now, and that nothing is saved yet', array(
	has( $review, '>Change 2 schools?</p>' ), has( $words, 'New Administrator: Piotr Admin' ), has( $words, 'New follow-up date: 15 December 2026' ), has( $words, 'Nothing is saved yet' ),
	1 === preg_match( '#Wyższa Szkoła Górnołąćka.*?Piotr Admin.*?1 November 2026.*?Piotr Admin.*?15 December 2026#u', $words ),
	1 === preg_match( '#Example & Sons College.*?You.*?No follow-up date.*?Piotr Admin.*?15 December 2026#u', $words ),
	has( $review, '>Save the change</button>' ), bar_of( $review ), follow_up_of( S ),
), array( true, true, true, true, true, true, true, '', '2026-11-01' ) );
preg_match( '#<a [^>]*href="([^"]*)"[^>]*>Go back</a>#', $review, $go );
parse_str( (string) parse_url( html_entity_decode( $go[1] ?? '' ), PHP_URL_QUERY ), $get );
$list = page( $get );
ck( 'Go back: the same list, the schools still ticked and the choices still made', array( $get['wpcpm_talks_country'] ?? '', ticked( $list ), has( bar_of( $list ), '<option value="11" selected>' ), has( bar_of( $list ), 'value="2026-12-15"' ) ), array( 'Polska', array( $lead, S ), true, true ) );
$review = land( press( $html, Bulk_View::ACTION_REVIEW, array( Bulk_View::FIELD => array( S, $lead ), 'assigned' => '11' ) ) );
ck( 'a school that has it already is named over the table, before anybody counts its rows, and is no row of it', array( has( plain( $review ), '1 of the 2 schools you selected has this already, so nothing changes for it: Wyższa Szkoła Górnołąćka.' ), strpos( $review, 'has this already' ) < strpos( $review, '<table' ), has( $review, '>Change 1 school?</p>' ) ), array( true, true, true ) );
ck( 'the schools\' names are words, not links that lead away from what is not saved', 1 === preg_match( '#<table.*?</table>#s', $review, $in ) && ! has( $in[0], '<a ' ), true );
$review = land( press( $html, Bulk_View::ACTION_REVIEW, array( Bulk_View::FIELD => array( S ), 'assigned' => '11' ) ) );
here();
$some = array();
for ( $i = 1; $i <= 7; $i++ ) { $some[] = WPCPM_Institution_Leads::add( array( 'name' => 'Example College ' . $i, 'country' => PL, 'assigned' => 7 === $i ? 7 : 11, 'source' => 'test' ), 7, false ); }
$six = land( press( page( array( 'wpcpm_talks_who' => 'all' ) ), Bulk_View::ACTION_REVIEW, array( Bulk_View::FIELD => $some, 'assigned' => '11' ) ) );
ck( 'more than five have it already: five by name, how many more, and every one in a fold', array( has( plain( $six ), '6 of the 7 schools you selected have this already, so nothing changes for them: Example College 1, Example College 2, Example College 3, Example College 4, Example College 5 and 1 more.' ), 1 === preg_match( '#<details.*?The 6 schools that have this already.*?</details>#s', $six, $in ), has( plain( $in[0] ?? '' ), 'Example College 5, Example College 6' ), has( plain( $in[0] ?? '' ), 'Example College 7' ) ), array( true, true, true, false ) );
foreach ( array( 10 => 1, 11 => 2 ) as $many => $times ) {
	here();
	$some = array();
	for ( $i = 1; $i <= $many; $i++ ) { $some[] = WPCPM_Institution_Leads::add( array( 'name' => 'Example College ' . $i, 'country' => PL, 'assigned' => 7, 'source' => 'test' ), 7, false ); }
	$long = land( press( page( array( 'wpcpm_talks_who' => 'all' ) ), Bulk_View::ACTION_REVIEW, array( Bulk_View::FIELD => $some, 'assigned' => '11' ) ) );
	ck( $many . ' schools: Save the change stands ' . ( 1 === $times ? 'under them' : 'over and under them' ), array( substr_count( $long, '>Save the change</button>' ), substr_count( $long, '>Go back</a>' ), substr_count( $long, '<form method="post"' ) ), array( $times, $times, 1 ) );
}
here();
$html = page( array( 'wpcpm_talks_who' => 'all' ) );
$review = land( press( $html, Bulk_View::ACTION_REVIEW, array( Bulk_View::FIELD => array( S ), 'assigned' => '11' ) ) );
ck( 'when all of them have it there is nothing to press but the way back', array( has( $review, '>Nothing to change</p>' ) && has( plain( $review ), 'Every school you selected has this already.' ), has( $review, Bulk_View::ACTION_APPLY ), has( $review, '>Go back</a>' ) ), array( true, false, true ) );
ck( 'another Administrator\'s review, or one that is gone, is the list with a sentence', array( has( plain( page( array( 'wpcpm_talks_who' => 'all', 'wpcpm_talks_review' => 'nosuchreview' ) ) ), 'This change was saved already, or is not there any more. Select the schools again.' ), '' !== bar_of( page( array( 'wpcpm_talks_who' => 'all', 'wpcpm_talks_review' => 'nosuchreview' ) ) ) ), array( true, true ) );

echo "\n=== The press, and what it says ===\n";

$lead   = here();
$html   = page( array( 'wpcpm_talks_who' => 'all' ) );
$review = land( press( $html, Bulk_View::ACTION_REVIEW, array( Bulk_View::FIELD => array( S, LONG, $lead ), 'assigned' => '12' ) ) );
WPCPM_Institution_Talks::save( S, array( 'next_step' => 'Call them', 'drawn' => WPCPM_Institution_Talks::drawn_for( WPCPM_Institution_Talks::facts( S ) ) ), 11, false );
ck( 'a press with another review\'s nonce, and a member\'s: refused', array( 0 === strpos( press( $review, Bulk_View::ACTION_APPLY, array( '_wpnonce' => 'x' ) ), 'nonce:' ), 0 === strpos( press( $review, Bulk_View::ACTION_APPLY, array(), 40 ), 'wp_die:' ), Bulk::count() ), array( true, true, 0 ) );
$end  = press( $review, Bulk_View::ACTION_APPLY );
$done = land( $end );
ck( 'how many were changed, which were not and why, and Undo beside it, on the same list', array( has( $end, 'wpcpm_talks_who=all' ), has( plain( $done ), '2 schools changed.' ), has( plain( $done ), 'Not changed, because somebody else changed it in the meantime: Wyższa Szkoła Górnołąćka.' ), has( strstr( $done, 'id="wpcpm-talks-changes"', true ), Bulk_View::ACTION_UNDO ) ), array( true, true, true, true ) );
ck( 'said once', has( plain( page() ), '2 schools changed.' ), false );
ck( 'the press sent again changes nothing and says so', array( has( plain( land( press( $review, Bulk_View::ACTION_APPLY ) ) ), 'This change was saved already' ), Bulk::count() ), array( true, 1 ) );

/** A press or an Undo that ran out of time, answered: how it ended. */
function answered( $method, array $answer, array $more = array() ) {
	$say   = new ReflectionMethod( 'WPCPM_Institution_Talks_Bulk_View', $method );
	$_POST = array( 'wpcpm_talks_who' => 'all' );
	if ( PHP_VERSION_ID < 80100 ) { $say->setAccessible( true ); }
	try { $say->invoke( null, $answer, ...$more ); } catch ( Exception $e ) { $_POST = array(); return $e->getMessage(); }
	$_POST = array();
	return 'no end';
}
$lead = array( $lead, WPCPM_Institution_Leads::add( array( 'name' => 'Example Late College', 'country' => PL, 'assigned' => 7, 'source' => 'test' ), 7, false ) );
if ( method_exists( 'WPCPM_Institution_Talks_Bulk_View', 'say_applied' ) ) {
	$draft = Bulk::draft( array( S, DONE, $lead[1] ), array( 'follow_up' => '2026-12-24' ), 7 );
	$end   = answered( 'say_applied', Bulk::apply( $draft['id'], 7, 0.000001 ) );
	$rest  = land( $end );
	ck( 'a press that ran out of time opens the page of the rest: what was done with its Undo, how many are to do, and the button that goes on', array(
		has( $end, 'wpcpm_talks_review=' ), has( plain( $rest ), '1 school changed. 2 schools are still to do. Press Save the change to go on.' ), has( $rest, '>Undo</button>' ), has( $rest, '>Change 2 schools?</p>' ), has( plain( $rest ), 'These are not saved yet, and nobody gets an email about them.' ), has( plain( $rest ), 'is not there any more' ), has( $rest, '>Save the change</button>' ),
	), array( true, true, true, true, true, false, true ) );
	$done = land( press( $rest, Bulk_View::ACTION_APPLY ) );
	ck( 'which finishes it, back on the list, and says that the schools before them have an Undo of their own', array( has( plain( $done ), '2 schools changed. The schools changed before them have an Undo of their own, under Changes to several schools.' ), has( plain( $done ), 'still to do' ), '' !== bar_of( $done ) ), array( true, false, true ) );
	$id   = Bulk::changes( 1 )[0]['id'];
	$over = land( answered( 'say_undone', Bulk::undo( $id, 7, 0.000001 ), array( $id ) ) );
	ck( 'an Undo that ran out of time says how many are left, with Undo beside it', array( has( plain( $over ), 'Undone: 1 school has its old value back. 1 school is still to do. Press Undo to go on.' ), has( strstr( $over, 'id="wpcpm-talks-changes"', true ), Bulk_View::ACTION_UNDO ) ), array( true, true ) );
	Bulk::undo( $id, 7 );
	foreach ( Bulk::changes( 1 ) as $one ) { if ( '2026-12-24' === ( $one['to']['follow_up'] ?? '' ) ) { wp_delete_post( $one['id'], true ); } }
} else {
	ck( 'a press that ran out of time opens the page of the rest', false, true );
}
$lead = $lead[0];

echo "\n=== Changes to several schools ===\n";

$html = page();
$fold = (string) strstr( $html, 'id="wpcpm-talks-changes"' );
ck( 'the list at the foot: folded, how many, and each with what, how many schools, who and Undo', array( 1 === preg_match( '#^id="wpcpm-talks-changes"><details class="wpcpm-ui-fold">#', $fold ), has( plain( $fold ), '1 change in the last 30 days' ), has( plain( $fold ), '2 schools: Administrator Mei Admin' ), has( plain( $fold ), 'By you' ), has( $fold, '>Undo</button>' ) ), array( true, true, true, true, true ) );
ck( 'each names its schools, so nobody undoes the wrong one', array( has( plain( $fold ), 'Example & Sons College' ), has( plain( $fold ), $GLOBALS['long_name'] ) ), array( true, true ) );
ck( 'the line over the list leads there', 1 === preg_match( '~<div class="wpcpm-ui-list-head">.*?<a [^>]*href="#wpcpm-talks-changes"[^>]*>Undo an earlier change</a>~s', $html ), true );
ck( 'the bar keeps to the schools: their block ends before the changes, so the bar never covers one', ( static function () use ( $html ) {
	$dom = new DOMDocument();
	@$dom->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- HTML5 tags.
	$at = new DOMXPath( $dom );
	return array( $at->query( '//div[@class="wpcpm-ui-picks"]//form[@id="' . Bulk_View::FORM . '"]' )->length, $at->query( '//div[@class="wpcpm-ui-picks"]//input[@name="' . Bulk_View::FIELD . '[]"]' )->length > 0, $at->query( '//div[@class="wpcpm-ui-picks"]//*[@id="wpcpm-talks-changes"]' )->length );
} )(), array( 1, true, 0 ) );
ck( 'another Administrator reads whose it is', has( plain( (string) strstr( page( array( 'wpcpm_talks_who' => 'all' ), 11 ), 'id="wpcpm-talks-changes"' ) ), 'By Ana Admin' ), true );
ck( 'a member\'s press of Undo is refused', 0 === strpos( press( $html, Bulk_View::ACTION_UNDO, array(), 40 ), 'wp_die:' ), true );
WPCPM_Institution_Talks::save( $lead, array( 'assigned' => '11', 'drawn' => WPCPM_Institution_Talks::drawn_for( WPCPM_Institution_Talks::facts( $lead ) ) ), 12, false );
$undone = land( press( $html, Bulk_View::ACTION_UNDO ) );
ck( 'Undo: how many have their old values back, which were changed since, and by whom it was undone', array( has( plain( $undone ), 'Undone: 1 school has its old value back.' ), has( plain( $undone ), 'Left as it is, because somebody changed it since: Example & Sons College.' ), has( plain( (string) strstr( $undone, 'id="wpcpm-talks-changes"' ) ), 'Undone by you' ), has( (string) strstr( $undone, 'id="wpcpm-talks-changes"' ), '>Undo</button>' ) ), array( true, true, true, false ) );
ck( 'with no change made there is no such list', (static function () { here(); return has( page(), 'wpcpm-talks-changes' ); } )(), false );
$many = array(); foreach ( range( 1, 7 ) as $i ) { $many[ 'k' . $i ] = array( 'name' => 'School ' . $i ); }
$named = Bulk_View::schools( $many );
ck( 'more than five: the first five and how many more, and all of them in a fold', array( has( plain( $named ), 'School 1, School 2, School 3, School 4, School 5 and 2 more' ), has( plain( $named ), 'All 7 schools' ), substr_count( $named, 'School 7' ), Bulk_View::schools( array_slice( $many, 0, 5 ) ) ), array( true, true, 1, WPCPM_UI::note( 'School 1, School 2, School 3, School 4, School 5' ) ) );
here();
for ( $i = 1; $i <= 21; $i++ ) { $d = Bulk::draft( array( S ), array( 'follow_up' => sprintf( '2026-12-%02d', $i ) ), 7 ); Bulk::apply( $d['id'], 7 ); }
$one = (string) strstr( page(), 'id="wpcpm-talks-changes"' );
$two = (string) strstr( page( array( 'wpcpm_talks_who' => 'all', 'wpcpm_talks_changes' => '2' ) ), 'id="wpcpm-talks-changes"' );
ck( '21 changes: 20 and then one, each with Undo, and the second page is open', array( substr_count( $one, '>Undo</button>' ), substr_count( $two, '>Undo</button>' ), has( plain( $one ), '1 to 20 of 21' ), has( $two, '<details class="wpcpm-ui-fold" open>' ) ), array( 20, 1, true, true ) );

function follow_up_of( $key ) { return (string) WPCPM_Institution_Talks::facts( $key )['follow_up']; }

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
