<?php
/**
 * The Track Builder on the Administrator Dashboard: its addresses, its list, a track's pages, and what a press on each of
 * them does to the stored track, on the plugin's own store, handlers and request classes (bin/stubs/tracks-world.php).
 *
 * Three things are held here before anything about how a page looks, because students fill in the forms these pages change:
 * a question's column reaches its page and its Save letter for letter, whatever the name holds; opening a page, or saving
 * it as it was drawn, changes nothing of the stored track; and the private course invitation link is in no page, address,
 * message or record of a page.
 *
 * Run from the plugin root:  php bin/test-tracks-view.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/tracks-world.php';

// A copy of the plugin without the view fails here and ends: everything below stands on it.
if ( ! class_exists( 'WPCPM_Tracks_View' ) ) {
	ck( 'the Track Builder\'s view is built', false, true );
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}

fresh_site();

const T = DASH . '?wpcpm_view=tracks';

/** Column names an address, a form or a cleaner could change on the way (the plan's section 9), and two that break markup. */
const ODD = array( 'Company ', 'Ads & posts', 'A+B tests', 'Talk #2', '100% done', '50%20 off', 'Slack/GitHub notes', 'Café notes', 'CAPITALS and small', 'It\'s "quoted"', 'back\\slash' );

echo "\n=== The addresses ===\n";

$arrives = static function ( $column ) {
	$_GET = wp_slash( args_of( wp_sanitize_redirect( WPCPM_Tracks_View::url( array( 'wpcpm_track' => 13, 'wpcpm_question' => $column ) ) ) ) );
	$read = array( WPCPM_Request::id( 'wpcpm_track' ), WPCPM_Request::exact( 'wpcpm_question' ) );
	$_GET = array();
	return $read;
};
ck( 'a question\'s column arrives letter for letter, through the address and the redirect that carries it', array_map( $arrives, ODD ), array_map( static function ( $column ) { return array( 13, $column ); }, ODD ) );
$GLOBALS['page'] = false;
ck( 'and in the old screen\'s address while the dashboard\'s page is missing', array_map( $arrives, ODD ), array_map( static function ( $column ) { return array( 13, $column ); }, ODD ) );
$GLOBALS['page'] = true;

$places = array(
	'the list'               => array(),
	'a new track'            => array( 'wpcpm_new' => 1 ),
	'a copy'                 => array( 'wpcpm_duplicate' => 13 ),
	'a track'                => array( 'wpcpm_track' => 13 ),
	'its details'            => array( 'wpcpm_track' => 13, 'wpcpm_track_page' => 'details' ),
	'its questions'          => array( 'wpcpm_track' => 13, 'wpcpm_track_page' => 'questions', 'wpcpm_group' => 'project' ),
	'one question'           => array( 'wpcpm_track' => 13, 'wpcpm_question' => 'Your blog' ),
	'a lesson'               => array( 'wpcpm_track' => 13, 'wpcpm_lesson' => 77 ),
	'a lesson of its group'  => array( 'wpcpm_track' => 13, 'wpcpm_lesson' => 77, 'wpcpm_group' => 'project' ),
	'preview'                => array( 'wpcpm_preview' => 13 ),
	'publish'                => array( 'wpcpm_publish' => 13 ),
	'history'                => array( 'wpcpm_history' => 13 ),
	'a page nobody knows'    => array( 'wpcpm_track' => 13, 'wpcpm_track_page' => 'secrets', 'wpcpm_group' => 'none' ),
	'a question\'s own row'  => array( 'wpcpm_track' => 13, 'wpcpm_track_page' => 'questions', 'wpcpm_group' => 'wrapup', '#' => 'wpcpm-question-x' ),
);
ck( 'one function writes each page\'s address on the dashboard', array_map( array( 'WPCPM_Tracks_View', 'url' ), $places ), array(
	'the list'               => T,
	'a new track'            => T . '&wpcpm_new=1',
	'a copy'                 => T . '&wpcpm_duplicate=13',
	'a track'                => T . '&wpcpm_track=13',
	'its details'            => T . '&wpcpm_track=13&wpcpm_track_page=details',
	'its questions'          => T . '&wpcpm_track=13&wpcpm_track_page=questions&wpcpm_group=project',
	'one question'           => T . '&wpcpm_track=13&wpcpm_question=Your%20blog',
	'a lesson'               => T . '&wpcpm_track=13&wpcpm_track_page=questions&wpcpm_group=onboarding&wpcpm_lesson=77',
	'a lesson of its group'  => T . '&wpcpm_track=13&wpcpm_track_page=questions&wpcpm_group=project&wpcpm_lesson=77',
	'preview'                => T . '&wpcpm_track=13&wpcpm_track_page=preview',
	'publish'                => T . '&wpcpm_track=13&wpcpm_track_page=publish',
	'history'                => T . '&wpcpm_track=13&wpcpm_track_page=history',
	'a page nobody knows'    => T . '&wpcpm_track=13',
	'a question\'s own row'  => T . '&wpcpm_track=13&wpcpm_track_page=questions&wpcpm_group=wrapup#wpcpm-question-x',
) );
$in_admin = array(
	'the list'               => OLD,
	'a new track'            => OLD . '&wpcpm_new=1',
	'a copy'                 => OLD . '&wpcpm_duplicate=13',
	'a track'                => OLD . '&wpcpm_track=13',
	'its details'            => OLD . '&wpcpm_track=13',
	'its questions'          => OLD . '&wpcpm_track=13',
	'one question'           => OLD . '&wpcpm_track=13&wpcpm_question=Your%20blog',
	'a lesson'               => OLD . '&wpcpm_track=13&wpcpm_lesson=77',
	'a lesson of its group'  => OLD . '&wpcpm_track=13&wpcpm_lesson=77',
	'preview'                => OLD . '&wpcpm_preview=13',
	'publish'                => OLD . '&wpcpm_publish=13',
	'history'                => OLD . '&wpcpm_history=13',
	'a page nobody knows'    => OLD . '&wpcpm_track=13',
	'a question\'s own row'  => OLD . '&wpcpm_track=13',
);
$GLOBALS['page'] = false;
ck( 'and the old screen\'s own, as they are today, while the dashboard\'s page is missing', array_map( array( 'WPCPM_Tracks_View', 'url' ), $places ), $in_admin );
$GLOBALS['page']                       = true;
$GLOBALS['settings']['people_on_site'] = false;
ck( 'and while Airtable keeps the record', array_map( array( 'WPCPM_Tracks_View', 'url' ), $places ), $in_admin );
$GLOBALS['settings']['people_on_site'] = true;

echo "\n=== Where the tool is ===\n";

$tool = new WPCPM_Track_Builder();
$said = array();
foreach ( array( 'moved' => array( true, true ), 'the page is missing' => array( false, true ), 'Airtable keeps the record' => array( true, false ) ) as $case => $state ) {
	list( $GLOBALS['page'], $GLOBALS['settings']['people_on_site'] ) = $state;
	$screen        = open( OLD );
	$said[ $case ] = array( $tool->listed(), WPCPM_Admin_Redirects::tracks_moved(), WPCPM_Tracks_View::shown(), has( $screen, '<div class="wrap wpcpm-wrap"><h1>Track Builder</h1>' ), WPCPM_Track_Builder::track_url( 13 ) );
}
ck( 'the tool leaves wp-admin\'s menu once the site keeps the record and the dashboard\'s page is there; until then it is in wp-admin alone: the old screen is listed and draws, a link to a track leads to it, and the dashboard has no such view', $said, array(
	'moved'                     => array( false, true, true, true, T . '&wpcpm_track=13' ),
	'the page is missing'       => array( true, false, false, true, OLD . '&wpcpm_track=13' ),
	'Airtable keeps the record' => array( true, false, false, true, OLD . '&wpcpm_track=13' ),
) );
list( $GLOBALS['page'], $GLOBALS['settings']['people_on_site'] ) = array( true, true );
ck( 'the view draws the head the other views draw, with its name', array( has( open( T ), '<h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1>' ), has( open( T ), '<p class="wpcpm-head__title">Track Builder</p>' ) ), array( true, true ) );

echo "\n=== The list ===\n";

fresh_site();
$GLOBALS['eligible']  = array( 'spoEXAMPLE0000001' => 'Example Hosting' );
on_track( '150h', 1 );
on_track( 'dev', 1234, 7 );
$draft                = a_draft( 'Example <Track> & more', 'Example Status', 'example-key', array( 'sponsors' => array( 'spoEXAMPLE0000001' ) ) );
WPCPM_Track_Invites::save( track( '150h' ), JOIN );
$edited          = WPCPM_Track_Store::get( track( '50h' ) );
$edited['label'] = 'WordPress Credits Program 50 hours';
WPCPM_Track_Store::save( track( '50h' ), $edited );
$list = open( T );
$date = wp_date( 'F j, Y', WPCPM_Track_Builder::rows()[0]['published_at'] );
ck( 'each track is a row, in the order they were made: its name, its status where that is another word, its partners, its state, the students on it, and the day it was published last, as the site writes a date', rows_in( $list ), array(
	'WordPress Credits Program 150h In Sensei Published 1 ' . $date . ' by the site itself',
	'WordPress Credits Program 50 hours In Sensei 50h Unpublished changes 0 ' . $date . ' by the site itself',
	'Developer Track Published 1,234 ' . $date . ' by the site itself',
	'Designer Track Published 0 ' . $date . ' by the site itself',
	'Example <Track> & more Example Status Partners: Example Hosting Draft 0 Never',
) );
$links = links_in( $list );
ck( 'the head counts them, and has the page\'s one filled button', array( has( $list, '<p class="wpcpm-head__lede">5 tracks, 4 published. <a class="wpcpm-job-link"' ), has( $list, '<a class="wpcpm-btn" href="' . esc_url( T . '&wpcpm_new=1' ) . '">New track</a>' ), preg_match_all( '/class="wpcpm-btn"/', $list ) ), array( true, true, 1 ) );
ck( 'each name opens its track', array( $links['WordPress Credits Program 150h'], $links['Example <Track> & more'] ), array( T . '&wpcpm_track=' . track( '150h' ), T . '&wpcpm_track=' . $draft ) );
ck( 'no row has a button, no form of the page writes, and the private course invitation link is not in it', array( substr_count( $list, '<button' ), preg_match_all( '/<form(?! method="get")/', $list ), has( $list, 'EXAMPLE-SECRET' ), has( $list, 'example-join' ) ), array( 1, 0, false, false ) );

$found = static function ( array $asked ) {
	$names = array();
	foreach ( rows_in( open( add_query_arg( array_map( 'rawurlencode', $asked ), T ) ) ) as $row ) { $names[] = strtok( $row, ' ' ) . ' ' . strtok( ' ' ); }
	return $names;
};
ck( 'Find a track reads the name, the status, the key and the partners, in any letter case', array(
	$found( array( 'wpcpm_tracks_find' => 'designer' ) ),
	$found( array( 'wpcpm_tracks_find' => 'sensei 50' ) ),
	$found( array( 'wpcpm_tracks_find' => 'EXAMPLE-KEY' ) ),
	$found( array( 'wpcpm_tracks_find' => 'hosting' ) ),
	$found( array( 'wpcpm_tracks_find' => '& more' ) ),
), array( array( 'Designer Track' ), array( 'WordPress Credits' ), array( 'Example <Track>' ), array( 'Example <Track>' ), array( 'Example <Track>' ) ) );
ck( 'State keeps the tracks in one state, and both work together', array(
	count( $found( array( 'wpcpm_tracks_state' => 'published' ) ) ),
	$found( array( 'wpcpm_tracks_state' => 'draft' ) ),
	$found( array( 'wpcpm_tracks_state' => 'changed' ) ),
	$found( array( 'wpcpm_tracks_state' => 'published', 'wpcpm_tracks_find' => 'track' ) ),
	count( $found( array( 'wpcpm_tracks_state' => 'nonsense' ) ) ),
), array( 3, array( 'Example <Track>' ), array( 'WordPress Credits' ), array( 'Developer Track', 'Designer Track' ), 5 ) );
$narrowed = open( T . '&wpcpm_tracks_find=nothing%20here&wpcpm_tracks_state=draft' );
ck( 'the two fields stand in view with what was typed in them, on a page that finds nothing too, and there is a way back to all', array( has( $narrowed, 'name="wpcpm_tracks_find" ' ), has( $narrowed, 'value="nothing here"' ), has( $narrowed, '<option value="draft" selected>Draft</option>' ), has( $narrowed, 'No track matches. Searched for &quot;nothing here&quot; with State: Draft.' ), in_array( T, links_in( $narrowed ), true ), has( $narrowed, '<details' ) ), array( true, true, true, true, true, false ) );

update_option( WPCPM_Track_Store::OPT_SKIPPED, array( track( 'design' ) => array( 'an example rule' ) ) );
$GLOBALS['settings']['student_statuses'] = array( 'In Sensei', 'In Sensei 50h', 'Designer Track' );
$warned = open( T );
$rows   = rows_in( $warned );
ck( 'the two warnings are on their own row, in the old screen\'s words, the second with its link', array(
	array_keys( array_filter( $rows, static function ( $row ) { return has( $row, 'Left out of the live site by the last compile: an example rule.' ); } ) ),
	array_keys( array_filter( $rows, static function ( $row ) { return has( $row, 'Its status, "Developer Track", is not in "Currently mentoring" in Settings' ); } ) ),
	links_in( $warned )['Open Students on the program'],
), array( array( 3 ), array( 2 ), DASH . '?wpcpm_view=settings#wpcpm-students-on-program' ) );

for ( $n = 1; $n <= 18; $n++ ) { a_draft( 'Example ' . $n, 'Example Status ' . $n, 'example-' . $n ); }
$first  = open( T );
$second = open( T . '&wpcpm_tracks_page=2&wpcpm_tracks_rows=20' );
ck( '20 rows a page, the rest on the next, with the choices kept on the way', array( count( rows_in( $first ) ), count( rows_in( $second ) ), has( $first, '1 to 20 of 23' ), links_in( open( T . '&wpcpm_tracks_find=a' ) )['Next'] ?? null, links_in( $first )['Next'] ), array( 20, 3, true, T . '&wpcpm_tracks_find=a&wpcpm_tracks_page=2&wpcpm_tracks_rows=20', T . '&wpcpm_tracks_page=2&wpcpm_tracks_rows=20' ) );

ck( 'an ID that is no track shows the list, and says so', array( count( rows_in( open( T . '&wpcpm_track=99999' ) ) ), has( open( T . '&wpcpm_track=99999' ), 'That track does not exist.' ), has( open( T . '&wpcpm_duplicate=99999' ), 'That track does not exist.' ), has( open( T ), 'That track does not exist.' ) ), array( 20, true, true, false ) );
fresh_site( false );
$none = open( T );
ck( 'with no track at all, the old screen\'s sentence and New track, and no field to search in', array( has( $none, 'No tracks yet. The four the program runs today appear here the next time this site loads a page.' ), links_in( $none )['New track'] ?? '', has( $none, '<form' ) ), array( true, T . '&wpcpm_new=1', false ) );
ck( 'the list leads to the guide on making a track, with tracks in it and with none', array( guide_links( $first ), guide_links( $none ) ), array( array( 'track-new' ), array( 'track-new' ) ) );
ck( 'an account that is no Administrator sees nothing of it', open( T, 9 ), '' );

printf( "\n%s (%d checks)\n", $fails ? $fails . ' FAILED' : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
