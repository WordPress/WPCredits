<?php
/**
 * One track on the Administrator Dashboard's Track Builder: its page, its details, New track, Duplicate, Delete, and the
 * course invitation link, on the plugin's own store, handlers and request classes (bin/stubs/tracks-world.php).
 *
 * The first section stands before any drawing: opening a page, and saving a form as it was drawn, changes nothing of what is
 * stored, for the four original tracks and for one that holds every property a track can have.
 *
 * Run from the plugin root:  php bin/test-track-view.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/tracks-world.php';

const T = DASH . '?wpcpm_view=tracks';

/** The address of one page of a track. */
function page( $id, $page = '' ) { return T . '&wpcpm_track=' . $id . ( '' === $page ? '' : '&wpcpm_track_page=' . $page ); }
/** What a change did to a track: the parts of its diff that hold anything. */
function changed( $before, $id ) { return array_filter( WPCPM_Track_Diff::between( $before, WPCPM_Track_Store::get( $id ) ) ); }
/** The four original tracks and the one with every property, on a site of their own, by key. */
function five_tracks() {
	fresh_site();
	$ids = array();
	foreach ( array( '150h', '50h', 'dev', 'design' ) as $key ) { $ids[ $key ] = track( $key ); }
	return $ids + array( 'every' => every_property() );
}

echo "\n=== A page that is opened, and a Save that changes nothing ===\n";

foreach ( array( 'Learn answers' => true, 'Learn is down' => false ) as $learn => $answers ) {
	$ids = five_tracks();
	if ( $answers ) { learn_answers(); }
	$before = stored();
	foreach ( $ids as $id ) { open( page( $id ) ); open( page( $id, 'details' ) ); open( T . '&wpcpm_duplicate=' . $id ); }
	open( T . '&wpcpm_new=1' );
	ck( "opening a track's pages stores nothing, when $learn", stored() === $before, true );

	$drawn = array();
	$said  = array();
	foreach ( $ids as $key => $id ) {
		$was           = array( kept( $id ), WPCPM_Track_Store::revision( $id ), count( WPCPM_Track_Store::revisions( $id, 500 ) ) );
		$form          = form_of( open( page( $id, 'details' ) ), WPCPM_Track_Builder::ACTION_SAVE );
		$drawn[ $key ] = array_values( preg_grep( '/^wpcpm_drawn/', array_keys( $form ), PREG_GREP_INVERT ) );
		$to            = press( $form );
		$said[ $key ]  = array( $to === page( $id ), array( kept( $id ), WPCPM_Track_Store::revision( $id ), count( WPCPM_Track_Store::revisions( $id, 500 ) ) ) === $was, 1 === preg_match( '/^The track was saved\.(?! Students)(?!.*Publish)/', sentence( said_on( open( $to ) ) ) ) );
	}
	ck( "the details of each track, saved as drawn: the same text is stored, letter for letter, its state stays Published, History gets no line, and the person is on the track's page, when $learn", $said, array_fill_keys( array_keys( $ids ), array( true, true, true ) ) );
	ck( "and the form posts every field, whatever the track holds, when $learn", array_values( array_unique( $drawn, SORT_REGULAR ) ), array( array( '_wpnonce', '_wp_http_referer', 'action', 'track', WPCPM_Track_Builder::FIELD_REVISION, 'wpcpm_label', 'wpcpm_course_url', 'wpcpm_hours_target', 'wpcpm_status', 'wpcpm_key', WPCPM_Track_Partners::FIELD, 'wpcpm_partners_narrative', 'wpcpm_hue' ) ) );
}

echo "\n=== A track with no hours target ===\n";

$ids   = five_tracks();
$hours = static function ( $id, array $typed = array() ) {
	$form = form_of( open( page( $id, 'details' ) ), WPCPM_Track_Builder::ACTION_SAVE );
	press( $typed + $form );
	return array( $form['wpcpm_hours_target'], WPCPM_Track_Store::get( $id )['hours_target'] ?? 'none' );
};
ck( 'the box is empty for a stored 0, and a Save that leaves it so keeps the 0, whatever else it changes', array( $hours( $ids['every'] ), $hours( $ids['every'], array( 'wpcpm_label' => 'Another name' ) ) ), array( array( '', 0 ), array( '', 0 ) ) );
ck( 'a number typed is saved, an emptied box takes it away, and a 0 typed is kept', array( $hours( $ids['every'], array( 'wpcpm_hours_target' => '40' ) ), $hours( $ids['every'], array( 'wpcpm_hours_target' => '' ) ), $hours( $ids['every'], array( 'wpcpm_hours_target' => '0' ) ), $hours( $ids['every'] ) ), array( array( '', 40 ), array( '40', 'none' ), array( '', 0 ), array( '', 0 ) ) );
$refused = open( press( array( 'wpcpm_label' => '', 'wpcpm_hours_target' => '0' ) + form_of( open( page( $ids['every'], 'details' ) ), WPCPM_Track_Builder::ACTION_SAVE ) ) );
ck( 'a refused Save draws what was typed, a 0 too', form_of( $refused, WPCPM_Track_Builder::ACTION_SAVE )['wpcpm_hours_target'] ?? null, '0' );

echo "\n=== Change the details ===\n";

$ids  = five_tracks();
learn_answers();
$id   = $ids['every'];
$was  = WPCPM_Track_Store::get( $id );
$form = form_of( open( page( $id, 'details' ) ), WPCPM_Track_Builder::ACTION_SAVE );
$to   = press( array( 'wpcpm_label' => 'Another name' ) + $form );
ck( 'a Save that changes only the name names the name and nothing else', array( changed( $was, $id ), WPCPM_Track_Store::get( $id ) === array_merge( $was, array( 'label' => 'Another name' ) ) ), array( array( 'track' => array( 'label' ) ), true ) );
$said = said_on( open( $to ) );
ck( 'and the track is live as it was, with changes not published yet', array( WPCPM_Track_Store::state( $id ), WPCPM_Track_Store::published( $id ) === $was, sentence( $said ) ), array( 'changed', true, 'The track was saved. Students see it after the next publish. Go to Publish.' ) );
ck( 'and the way to Publish is in that sentence', links_in( $said ), array( 'Publish' => page( $id, 'publish' ) ) );

$typed_in = static function ( $html, $name ) { return preg_match( '#<(?:input(?![^>]*type="hidden")|textarea|select)[^>]*name="' . $name . '"#', $html ); };
$draft    = a_draft( 'Example draft', 'Example Status', 'example-key', array( 'hue' => 'green' ) );
$live     = open( page( $id, 'details' ) );
$free     = open( page( $draft, 'details' ) );
ck( 'Status and Key cannot be typed once the track was published: they are read, and posted as they are', array( $typed_in( $live, 'wpcpm_status' ), $typed_in( $live, 'wpcpm_key' ), has( plain( $live ), 'Student status Every Status' ), has( plain( $live ), 'Key every' ), form_of( $live, WPCPM_Track_Builder::ACTION_SAVE )['wpcpm_status'] ?? '', form_of( $live, WPCPM_Track_Builder::ACTION_SAVE )['wpcpm_key'] ?? '' ), array( 0, 0, true, true, 'Every Status', 'every' ) );
ck( 'and they can be on a draft', array( $typed_in( $free, 'wpcpm_status' ), $typed_in( $free, 'wpcpm_key' ) ), array( 1, 1 ) );
press( array( 'wpcpm_status' => 'Another Status', 'wpcpm_key' => 'another-key', 'wpcpm_hours_target' => '', 'wpcpm_hue' => 'red' ) + form_of( $free, WPCPM_Track_Builder::ACTION_SAVE ) );
$now = WPCPM_Track_Store::get( $draft );
ck( 'which saves what was typed', array( $now['status'], $now['key'], $now['hue'], isset( $now['hours_target'] ) ), array( 'Another Status', 'another-key', 'red', false ) );
ck( 'the page has one form, one filled button, and the color in a closed fold that names the one it has', array( substr_count( $free, '<form' ), preg_match_all( '#class="wpcpm-btn"#', $free ), has( plain( $free ), 'Save the track' ), preg_match( '#<details[^>]*id="wpcpm-track-color"(?![^>]* open)[^>]*>#', $free ), has( plain( $free ), 'Color of its tag Green' ) ), array( 1, 1, true, 1, true ) );

$was  = kept( $draft );
$typed = array( 'wpcpm_label' => '', 'wpcpm_status' => 'Typed "status" & kept', 'wpcpm_key' => 'NOT A KEY', 'wpcpm_course_url' => 'https://example.org/a%20b', 'wpcpm_hours_target' => '77', 'wpcpm_partners_narrative' => "Typed\nwords" );
$to   = press( $typed + form_of( open( page( $draft, 'details' ) ), WPCPM_Track_Builder::ACTION_SAVE ) );
$back = open( $to );
$kept = form_of( $back, WPCPM_Track_Builder::ACTION_SAVE );
ck( 'a refusal comes back to the details, changes nothing, and keeps everything typed', array( $to, kept( $draft ) === $was, array_intersect_key( $kept, $typed ) == $typed ), array( page( $draft, 'details' ), true, true ) );
ck( 'with the summary on top, each problem a link to its box', array( strpos( $back, 'wpcpm-errors__title' ) < strpos( $back, '<form' ), has( $back, 'href="#wpcpm_label"' ), has( $back, 'href="#wpcpm_key"' ), has( $back, 'href="#wpcpm_course_url"' ), preg_match_all( '#aria-invalid="true"#', $back ) ), array( true, true, true, true, 3 ) );
WPCPM_Tracks_View::leave( array( 'status' => 'error', 'message' => 'x', 'problems' => array( 'hue' => 'Its tag has one of these colors.' ), 'values' => array( 'hue' => 'mauve' ) ), array( 'wpcpm_track' => $draft, 'wpcpm_track_page' => 'details' ) );
$back = open( page( $draft, 'details' ) );
ck( 'a problem with the color opens its fold', preg_match( '#<details[^>]*(?:id="wpcpm-track-color"[^>]* open| open[^>]*id="wpcpm-track-color")#', $back ), 1 );

$form = form_of( open( page( $draft, 'details' ) ), WPCPM_Track_Builder::ACTION_SAVE );
WPCPM_Track_Store::save( $draft, array( 'label' => 'Saved by somebody else' ) + WPCPM_Track_Store::get( $draft ) );
$was  = kept( $draft );
$to   = press( array( 'wpcpm_label' => 'Mine' ) + $form );
$back = open( $to );
ck( 'a track somebody saved after the form was opened is not overwritten, and the typing is kept', array( $to, kept( $draft ) === $was, form_of( $back, WPCPM_Track_Builder::ACTION_SAVE )['wpcpm_label'] ?? '', has( plain( $back ), 'You both changed Name: the form holds your words there.' ) ), array( page( $draft, 'details' ), true, 'Mine', true ) );
$form = form_of( open( page( $draft, 'details' ) ), WPCPM_Track_Builder::ACTION_SAVE );
WPCPM_Track_Store::save( $draft, array( 'hours_target' => 77, 'hue' => 'pink', 'partners_narrative' => "Their\nwords" ) + WPCPM_Track_Store::get( $draft ) );
$back  = open( press( array( 'wpcpm_label' => 'Mine again' ) + $form ) );
$again = form_of( $back, WPCPM_Track_Builder::ACTION_SAVE );
press( $again );
$now = WPCPM_Track_Store::get( $draft );
ck( 'the form then holds what they saved where this person changed nothing, so the next Save keeps both', array( has( plain( $back ), 'The form now holds their changes and yours: check it and save again.' ), has( plain( $back ), 'You both changed' ), $again['wpcpm_hours_target'] ?? '', $now['label'], $now['hours_target'], $now['hue'], $now['partners_narrative'] ), array( true, false, '77', 'Mine again', 77, 'pink', "Their\nwords" ) );

$save = static function ( array $typed ) use ( $draft ) { return press( $typed + form_of( open( page( $draft, 'details' ) ), WPCPM_Track_Builder::ACTION_SAVE ) ); };
$odd  = array( 'wpcpm_label' => 'We <3 "this" & that', 'wpcpm_partners_narrative' => "Ages 8 < 12,\nand [gallery] & more", 'wpcpm_course_url' => 'https://learn.wordpress.org/course/a%20b/' );
$save( array_diff_key( $odd, array( 'wpcpm_course_url' => 1 ) ) );
$was = kept( $draft );
$got = form_of( open( page( $draft, 'details' ) ), WPCPM_Track_Builder::ACTION_SAVE );
$save( array() );
ck( 'what a box takes is what is kept: a "<" that opens no tag comes back as typed, and a Save of that changes nothing', array( $got['wpcpm_label'], $got['wpcpm_partners_narrative'], kept( $draft ) === $was ), array( $odd['wpcpm_label'], $odd['wpcpm_partners_narrative'], true ) );
$back = open( $save( array( 'wpcpm_label' => 'A <new> name', 'wpcpm_partners_narrative' => 'It is 10%fast', 'wpcpm_hours_target' => 'fifty' ) ) );
$kept = form_of( $back, WPCPM_Track_Builder::ACTION_SAVE );
ck( 'words WordPress would take out are refused at each box, with the typing kept', array( kept( $draft ) === $was, links_in( $back )['Name'] ?? '', links_in( $back )['Partners\' narrative'] ?? '', $kept['wpcpm_label'], $kept['wpcpm_partners_narrative'], $kept['wpcpm_hours_target'] ), array( true, '#wpcpm_label', '#wpcpm_partners_narrative', 'A <new> name', 'It is 10%fast', 'fifty' ) );
$back = open( $save( array( 'wpcpm_hours_target' => 'fifty' ) ) );
ck( 'hours that are no number are refused, not kept as 0', array( kept( $draft ) === $was, links_in( $back )['Hours target'] ?? '', form_of( $back, WPCPM_Track_Builder::ACTION_SAVE )['wpcpm_hours_target'] ), array( true, '#wpcpm_hours_target', 'fifty' ) );

$to  = press( array( 'wpcpm_course_url' => 'https://learn.wordpress.org/course/a-new-course/' ) + form_of( open( page( $id, 'details' ) ), WPCPM_Track_Builder::ACTION_SAVE ) );
$back = open( $to );
ck( 'a new course link Learn did not answer for is not taken, and comes back in its box for another Save', array( $to, WPCPM_Track_Store::get( $id )['course_url'], has( plain( $back ), 'The new course page was not taken: ' ), form_of( $back, WPCPM_Track_Builder::ACTION_SAVE )['wpcpm_course_url'] ?? '' ), array( page( $id, 'details' ), 'https://learn.wordpress.org/course/example-course/', true, 'https://learn.wordpress.org/course/a-new-course/' ) );

$draft = a_draft( 'Type &lt;b&gt; & more', 'Example &amp; Status', 'example-key', array( 'partners_narrative' => 'Written &lt;so&gt;' ) );
$was   = kept( $draft );
press( form_of( open( page( $draft, 'details' ) ), WPCPM_Track_Builder::ACTION_SAVE ) );
ck( 'an entity somebody typed stays the letters they typed', kept( $draft ) === $was, true );

echo "\n=== The track's page ===\n";

$ids = five_tracks();
learn_answers();
$id                   = $ids['every'];
on_track( 'every', 1234, 7 );
$html                 = open( page( $id ) );
// The certificate says its own three in a part of its own (bin/test-track-certificate.php).
preg_match_all( '#<dt>(.*?)</dt><dd[^>]*>(.*?)</dd>#s', element( $html, '<dl class="wpcpm-ui-facts"' ), $facts );
$facts = array_combine( array_map( 'plain', $facts[1] ), array_map( 'plain', $facts[2] ) );
ck( 'its facts, in order, the narrative last and at full width: a target of 0 hours is none, and the day is as the site writes one', array( $facts, preg_match( '#<div class="wpcpm-ui-facts__wide"><dt>Partners&\#039; narrative</dt>#', $html ) ), array( array(
	'Student status'       => 'Every Status',
	'Key'                  => 'every',
	'Course page on Learn WordPress' => 'https://learn.wordpress.org/course/example-course/',
	'Hours target'         => 'None',
	'Partners'             => 'Example Lapsed & Co (no longer a Partner), Example Hosting',
	'Color of its tag'     => 'Cyan',
	'Students on it'       => '1,234',
	'Last published'       => wp_date( 'F j, Y', array_column( WPCPM_Track_Builder::rows(), 'published_at', 'id' )[ $id ] ) . ' by Ana Example',
	'Partners\' narrative' => 'First line, "quoted" & kept. A second, with a back\slash and & typed.',
), 1 ) );
$links = links_in( $html );
ck( 'the way back, its name and its state, and the links to its pages with the number of its questions', array( $links['Back to All tracks'] ?? '', has( $html, '<p class="wpcpm-head__title">Every &quot;property&quot; &amp; more</p>' ), has( plain( $html ), 'Published' ), array_intersect_key( $links, array_flip( array( 'Track', 'Questions 13', 'Preview', 'Publish', 'History' ) ) ), preg_match( '#aria-current="page"[^>]*>Track<#', $html ) ), array( T, true, true, array(
	'Track'        => page( $id ),
	'Questions 13' => page( $id, 'questions' ) . '&wpcpm_group=onboarding',
	'Preview'      => page( $id, 'preview' ),
	'Publish'      => page( $id, 'publish' ),
	'History'      => page( $id, 'history' ),
), 1 ) );
ck( 'an old address\'s anchor of the add forms leads to Questions', has( $html, 'data-wpcpm-anchors="wpcpm-questions-add-hours wpcpm-questions-add-onboarding wpcpm-questions-add-project wpcpm-questions-add-wrapup"' ), true );
ck( 'and its links to change the details and to copy it', array( $links['Change the details'] ?? '', $links['Duplicate this track'] ?? '' ), array( page( $id, 'details' ), T . '&wpcpm_duplicate=' . $id ) );

$again = form_of( $html, WPCPM_Track_Builder::ACTION_COURSE );
$GLOBALS['http'] = array();
$to    = press( $again );
$down  = open( $to );
ck( 'the course\'s title, and Read the course again, which comes back to the track and says why when it cannot be read', array( has( plain( $html ), 'Example course' ), $to, has( plain( $down ), 'The course is read again from Learn on this page.' ), has( plain( $down ), 'cURL error 28' ), has( plain( $down ), 'which the track keeps' ) ), array( true, page( $id ), true, true, true ) );
$draft = a_draft( 'Example draft', 'Example Status', 'example-key' );
$plain = plain( open( page( $draft ) ) );
ck( 'a long course address breaks after a slash and nowhere inside a word', 1 === preg_match( '#<a href="https://learn.wordpress.org/course/example-course/">(.*?)</a>#', open( page( $ids['every'] ) ), $address ) ? $address[1] : '', 'https://<wbr>learn.wordpress.org/<wbr>course/<wbr>example-course/' );
ck( 'a track with no course has neither, and says None where a fact is not there', array( form_of( open( page( $draft ) ), WPCPM_Track_Builder::ACTION_COURSE ), has( $plain, 'Course page on Learn WordPress None' ), has( $plain, 'Hours target None' ), has( $plain, 'Partners None' ), has( $plain, 'Last published Never' ) ), array( array(), true, true, true, true ) );

ck( 'a track with nothing to publish has no line about it', array( has( $html, 'not live yet' ), has( $plain, 'not live yet' ) ), array( false, false ) );
WPCPM_Track_Store::save( $id, array( 'label' => 'Another name' ) + WPCPM_Track_Store::get( $id ) );
$html = open( page( $id ) );
ck( 'one with changes says so, with the way to read them', array( has( plain( $html ), 'Your saved changes are not live yet.' ), links_in( $html )['Read what would change'] ?? '' ), array( true, page( $id, 'publish' ) ) );
update_option( WPCPM_Track_Store::OPT_SKIPPED, array( $id => array( 'an example rule' ) ) );
$GLOBALS['settings']['student_statuses'] = array();
$html = open( page( $id ) );
ck( 'the two warnings of the list are on it', array( has( plain( $html ), 'Left out of the live site by the last compile: an example rule.' ), has( plain( $html ), 'is not in "Currently mentoring" in Settings' ), links_in( $html )['Open Students on the program'] ?? '' ), array( true, true, DASH . '?wpcpm_view=settings#wpcpm-students-on-program' ) );

echo "\n=== New track, Duplicate, Delete ===\n";

$ids  = five_tracks();
$html = open( T . '&wpcpm_new=1' );
$form = form_of( $html, WPCPM_Track_Builder::ACTION_NEW );
ck( 'New track says how to start from a track there is', has( plain( $html ), 'To start from a track you have, open it and press Duplicate this track.' ), true );
ck( 'New track asks for four things in one form, which is sent once', array( array_keys( $form ), has( $html, 'data-wpcpm-once' ), links_in( $html )['Back to All tracks'] ?? '' ), array( array( '_wpnonce', '_wp_http_referer', 'action', 'wpcpm_label', 'wpcpm_status', 'wpcpm_key', 'wpcpm_course_url' ), true, T ) );
ck( 'no box says that it is required, since a course gives a name and a name the rest', preg_match_all( '/for="wpcpm_(\w+)">[^<]*<span class="wpcpm-ui-field__need">Required/', $html, $need ) ? $need[1] : array(), array() );
ck( 'the name may stay empty, and its box says when', array( has( plain( $html ), 'Name Needed unless you give a course page: the track then takes the name of the course.' ), preg_match( '#<input[^>]*id="wpcpm_label"[^>]*required#', $html ) ), array( true, 0 ) );
learn_answers();
$to = press( array( 'wpcpm_label' => '', 'wpcpm_status' => 'Course Status', 'wpcpm_key' => 'course-key', 'wpcpm_course_url' => 'https://learn.wordpress.org/course/example-course/' ) + $form );
ck( 'which it then does', WPCPM_Track_Store::get( track( 'course-key' ) )['label'] ?? '', 'Example course' );
$GLOBALS['http'] = array();
$back = open( press( array( 'wpcpm_label' => '', 'wpcpm_status' => 'Unread Status', 'wpcpm_key' => 'unread-key', 'wpcpm_course_url' => 'https://learn.wordpress.org/course/unread-course/' ) + $form ) );
ck( 'and when the course cannot be read the page says that, at the course\'s box', array( track( 'unread-key' ), has( plain( $back ), 'The course page could not be read: ' ), has( $back, 'href="#wpcpm_course_url"' ), has( $back, 'href="#wpcpm_label"' ) ), array( 0, true, true, true ) );
$back = open( press( array( 'wpcpm_label' => 'A <new> name', 'wpcpm_status' => 'Lost Status', 'wpcpm_key' => 'lost-key' ) + $form ) );
ck( 'a name WordPress would take a part of is refused at its box, as typed', array( track( 'lost-key' ), has( $back, 'href="#wpcpm_label"' ), form_of( $back, WPCPM_Track_Builder::ACTION_NEW )['wpcpm_label'] ), array( 0, true, 'A <new> name' ) );
$count = count( WPCPM_Track_Store::all_ids() );
$lock  = WPCPM_Lock::take( 'wpcpm_track_create', 15 );
$back  = open( press( array( 'wpcpm_label' => 'Second press', 'wpcpm_status' => 'Second Status', 'wpcpm_key' => 'second-key' ) + $form ) );
$copy  = form_of( open( T . '&wpcpm_duplicate=' . $ids['every'] ), WPCPM_Track_Builder::ACTION_DUPLICATE );
$also  = open( press( array( 'wpcpm_status' => 'Second Status', 'wpcpm_key' => 'second-key' ) + $copy ) );
$busy  = 'Another track is being made right now, so nothing was made. Press the button again.';
ck( 'while one press makes a track, a second makes none, new or a copy, and keeps the typing', array( count( WPCPM_Track_Store::all_ids() ) - $count, has( plain( $back ), $busy ), form_of( $back, WPCPM_Track_Builder::ACTION_NEW )['wpcpm_label'] ?? '', has( plain( $also ), $busy ), form_of( $also, WPCPM_Track_Builder::ACTION_DUPLICATE )['wpcpm_key'] ?? '' ), array( 0, true, 'Second press', true, 'second-key' ) );
WPCPM_Lock::release( 'wpcpm_track_create', $lock );
$to = press( array( 'wpcpm_label' => 'Example new', 'wpcpm_status' => 'New Status', 'wpcpm_key' => 'new-key' ) + $form );
$id = track( 'new-key' );
ck( 'and opens the draft it made', array( $to, WPCPM_Track_Store::state( $id ), has( plain( open( $to ) ), 'The track was created, as a draft with no questions yet. Add them on its Questions page. Nothing reaches students until it is published.' ) ), array( page( $id ), 'draft', true ) );
$count = count( WPCPM_Track_Store::all_ids() );
$to    = press( array( 'wpcpm_label' => 'Typed name', 'wpcpm_status' => 'In Sensei', 'wpcpm_key' => 'typed-key', 'wpcpm_course_url' => 'https://example.org/a%20b' ) + $form );
$back  = open( $to );
$typed = form_of( $back, WPCPM_Track_Builder::ACTION_NEW );
ck( 'a refused one makes nothing, and keeps what was typed', array( $to, count( WPCPM_Track_Store::all_ids() ) === $count, has( $back, 'href="#wpcpm_status"' ), $typed['wpcpm_label'] ?? '', $typed['wpcpm_status'] ?? '', $typed['wpcpm_course_url'] ?? '' ), array( T . '&wpcpm_new=1', true, true, 'Typed name', 'In Sensei', 'https://example.org/a%20b' ) );

$html = open( T . '&wpcpm_duplicate=' . $ids['every'] );
$form = form_of( $html, WPCPM_Track_Builder::ACTION_DUPLICATE );
ck( 'Duplicate says what comes with the copy and what does not', array( has( plain( $html ), 'Copying Every "property" & more. Its questions come along. The course page, the hours target, the partners and their narrative do not, nor do the course invitation link, who can choose it, the certificate and the students. The copy gets a color of its own. Give it a name of its own.' ), array_keys( $form ), has( $html, 'data-wpcpm-once' ) ), array( true, array( '_wpnonce', '_wp_http_referer', 'action', 'track', 'wpcpm_label', 'wpcpm_status', 'wpcpm_key' ), true ) );
WPCPM_Track_Invites::save( $ids['every'], JOIN );
$was  = kept( $ids['every'] );
$to   = press( array( 'wpcpm_status' => 'Copy Status', 'wpcpm_key' => 'copy-key' ) + $form );
$copy = track( 'copy-key' );
ck( 'the turn is given back after a track, a copy and a refusal', isset( $GLOBALS['opts']['wpcpm_track_create'] ), false );
ck( 'the copy holds every question, and the track it came from is as it was', array( $to, WPCPM_Track_Store::get( $copy )['questions'] === WPCPM_Track_Store::get( $ids['every'] )['questions'], kept( $ids['every'] ) === $was ), array( page( $copy ), true, true ) );
ck( 'and what the page said does not come along is not there', array( array_intersect( array( 'course_url', 'learn_course_id', 'hours_target', 'sponsors', 'partners_narrative', 'certificate' ), array_keys( WPCPM_Track_Store::get( $copy ) ) ), WPCPM_Track_Invites::for_post( $copy ), WPCPM_Track_Publish_View::students( $copy ) ), array( array(), '', 0 ) );
$hues = array_map( static function ( $id ) { return WPCPM_Track_Store::get( $id )['hue'] ?? ''; }, array( $ids['every'], $copy ) );
ck( 'the copy has a color of its own, and no page or guide says that the color comes along', array( in_array( '', $hues, true ), $hues[0] === $hues[1], preg_grep( '/questions and (its |the same )?color/i', array_merge( file( WPCPM_PLUGIN_DIR . 'docs/sections/32-admin-tools.md' ), file( WPCPM_PLUGIN_DIR . 'docs/sections/65-admin-steps-site.md' ), array( plain( $html ), plain( open( page( $ids['every'] ) ) ) ) ) ) ), array( false, false, array() ) );
ck( 'Duplicate this track says so before the press too', has( plain( open( page( $ids['every'] ) ) ), 'A copy starts as a draft with the same questions and a color of its own. The other details, the course invitation link, who can choose it, the certificate and the students do not come along. This track stays as it is. Duplicate this track' ), true );
$to = press( array( 'wpcpm_status' => 'Every Status', 'wpcpm_key' => 'third-key', 'wpcpm_label' => 'Typed name' ) + $form );
ck( 'a refused one comes back with what was typed', array( $to, form_of( open( $to ), WPCPM_Track_Builder::ACTION_DUPLICATE )['wpcpm_label'] ?? '' ), array( T . '&wpcpm_duplicate=' . $ids['every'], 'Typed name' ) );

$delete = form_of( open( page( $copy ) ), WPCPM_Track_Editor::ACTION_DELETE );
$words  = plain( open( page( $copy ) ) );
ck( 'only a track that was never published can be deleted, and its sentence stands before the button', array( form_of( open( page( $ids['every'] ) ), WPCPM_Track_Editor::ACTION_DELETE ), strpos( $words, 'It was never published, so no student is on it. This cannot be undone.' ) < strpos( $words, 'Delete this track' ), has( open( page( $copy ) ), 'data-wpcpm-confirm="' ) ), array( array(), true, true ) );
$asked = press( $delete );
ck( 'without a yes it asks on a page of its own, and deletes nothing', array( has( $asked, 'die:<h1>Check before you go on</h1>' ), has( $asked, 'This cannot be undone.' ), is_array( WPCPM_Track_Store::get( $copy ) ) ), array( true, true, true ) );
$to = press( form_of( $asked, WPCPM_Track_Editor::ACTION_DELETE ) );
ck( 'and the yes of that page deletes it and shows the list', array( $to, WPCPM_Track_Store::get( $copy ), has( plain( open( $to ) ), 'was deleted. It was never published' ) ), array( T, null, true ) );
$GLOBALS['page'] = false;
$to              = press( array( 'track' => $id ) + $delete );
ck( 'the old screen in wp-admin deletes at once, as it does today', array( $to, WPCPM_Track_Store::get( $id ) ), array( OLD, null ) );
$GLOBALS['page'] = true;
ck( 'an account that is no Administrator sees no page of a track, and presses nothing', array( open( page( $ids['every'] ), 9 ), open( page( $ids['every'], 'details' ), 9 ), substr( press( $form, 9 ), 0, 4 ) ), array( '', '', 'die:' ) );

echo "\n=== The course invitation link ===\n";

/** The pages of a track that hold its link, by name; none is right. */
$leaking = static function ( $id ) { return array_keys( array_filter( array_map( static function ( $address ) { return leaks( $address ) || leaks( open( $address ) ); }, every_page( $id ) ) ) ); };
/** What the last press left for the person, as it is stored for the next page. */
$flashed = static function () { return serialize( array( $GLOBALS['umeta'], $GLOBALS['transients'] ) ); };
/** The site's store without the one option the link is kept in. */
$elsewhere = static function () { $all = $GLOBALS['opts']; unset( $all[ WPCPM_Track_Invites::OPTION ] ); return serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'], $all, $GLOBALS['umeta'], $GLOBALS['transients'] ) ); };
$invites   = static function ( $id ) { return forms_of( open( page( $id ) ), WPCPM_Track_Builder::ACTION_INVITE ); };

$ids   = five_tracks();
$id    = $ids['every'];
$html  = open( page( $id ) );
$words = plain( $html );
$forms = $invites( $id );
$once = 'New students on this track get it in their welcome email. It is not shown again after you save it. An email already sent keeps the old link.';
ck( 'with no link: the tag Not set, what it is for, an empty box and Save the link, its sentence before it', array( has( $words, 'Course invitation link Not set' ), has( $words, $once ), count( $forms ), $forms[0][ WPCPM_Track_Invites::FIELD ] ?? null, $forms[0]['wpcpm_invite_front'] ?? null, strpos( $words, $once ) < strpos( $words, 'Save the link' ), has( $words, 'Remove the link' ) ), array( true, true, 1, '', '1', true, false ) );
$to = press( array( WPCPM_Track_Invites::FIELD => JOIN ) + ( $forms[0] ?? array() ) );
ck( 'a link is saved with no further question, and neither the address nor what is kept for the next page holds it', array( $to, WPCPM_Track_Invites::for_post( $id ) === JOIN, leaks( $to ), leaks( $flashed() ), has( plain( open( $to ) ), 'The course invitation link is saved.' ) ), array( page( $id ), true, false, false, true ) );
ck( 'no page of the track, and no address of one, holds the link', array( count( every_page( $id ) ), $leaking( $id ) ), array( 25, array() ) );
ck( 'nor does anything stored but its own option: no history, no log, no email', array( leaks( $elsewhere() ), leaks( serialize( $GLOBALS['mails'] ) ) ), array( false, false ) );

$html  = open( page( $id ) );
$words = plain( $html );
$forms = $invites( $id );
ck( 'with one: the tag Set, a closed fold with an empty box, and Remove the link as a form of its own with no box', array( has( $words, 'Course invitation link Set' ), preg_match( '#<details(?![^>]* open)[^>]*id="wpcpm-track-invite-new"#', $html ), has( $words, 'Replace the link' ), has( $words, 'Save the new link' ), count( $forms ), $forms[0][ WPCPM_Track_Invites::FIELD ] ?? null, $forms[1]['wpcpm_invite_remove'] ?? null, isset( $forms[1][ WPCPM_Track_Invites::FIELD ] ), strpos( $words, 'New students on this track get no join link in their emails.' ) < strpos( $words, 'Remove the link' ) ), array( true, 1, true, true, 2, '', '1', false, true ) );
$to = press( $forms[0] ?? array() );
ck( 'an empty box is refused, and changes nothing', array( $to, WPCPM_Track_Invites::for_post( $id ) === JOIN, has( plain( open( $to ) ), 'Paste the link first. Nothing was changed.' ) ), array( page( $id ), true, true ) );
$to   = press( array( WPCPM_Track_Invites::FIELD => 'https://example.org/example-join/?x=EXAMPLE-SECRET-78' ) + ( $forms[0] ?? array() ) );
$held = $flashed();
$back = open( $to );
ck( 'a refused link is in no address, message or box, its fold is open, and the one stored stays', array( leaks( $to ), leaks( $held ), leaks( $back ), has( plain( $back ), 'must be an https address on learn.wordpress.org' ), preg_match( '#<details[^>]* open[^>]*id="wpcpm-track-invite-new"#', $back ), WPCPM_Track_Invites::for_post( $id ) === JOIN ), array( false, false, false, true, 1, true ) );
$asked = press( $forms[1] ?? array() );
ck( 'Remove the link asks first, on a page that does not hold it either', array( has( $asked, 'die:<h1>Check before you go on</h1>' ), has( $asked, 'the site does not keep a copy' ), leaks( $asked ), WPCPM_Track_Invites::for_post( $id ) === JOIN ), array( true, true, false, true ) );
$to = press( form_of( $asked, WPCPM_Track_Builder::ACTION_INVITE ) );
ck( 'and the yes removes it', array( $to, WPCPM_Track_Invites::for_post( $id ), has( plain( open( $to ) ), 'The course invitation link is removed.' ) ), array( page( $id ), '', true ) );

WPCPM_Track_Invites::save( $id, JOIN );
$GLOBALS['mail_text'] = array( 'enrollment-welcome-every' => 'Welcome, as edited.' );
$html = open( page( $id ) );
ck( 'an email whose text does not print the link is named, with the way to its text, and is not promised', array( has( plain( $html ), 'This track\'s welcome email is sent with an edited text that does not hold {course_invite_link}' ), links_in( $html )['Open the email\'s text'] ?? '', has( plain( $html ), 'New students on this track get it in their welcome email.' ), leaks( $html ) ), array( true, 'https://example.test/administrator-dashboard/?wpcpm_view=emails&wpcpm_emails_one=enrollment-welcome-every', false, false ) );
ck( 'and the card leads to the guide on the link, and the certificate\'s card to the guide on the certificate', guide_links( $html ), array( 'track-invite', 'track-certificate' ) );
$GLOBALS['mail_text'] = array();

/** Save the track's details with another course, and what the pages say of the link then: the tag, the sentence on Track, the row on Publish. */
$other  = 'The link was saved for another course. Replace it.';
$course = static function ( $id, $slug ) { return press( array( 'wpcpm_course_url' => '' === $slug ? '' : 'https://learn.wordpress.org/course/' . $slug . '/' ) + form_of( open( page( $id, 'details' ) ), WPCPM_Track_Builder::ACTION_SAVE ) ); };
$says   = static function ( $id ) use ( $other ) {
	$track   = open( page( $id ) );
	$publish = plain( open( page( $id, 'publish' ) ) );
	return array( has( plain( $track ), 'Course invitation link Set' ), has( plain( $track ), 'Course invitation link To do' ) && has( plain( $track ), $other ), has( $publish, 'Course invitation link To do ' . $other . ' Replace the link' ), preg_match( '#<details[^>]* open[^>]*id="wpcpm-track-invite-new"#', $track ), leaks( $track ) );
};
$right  = array( true, false, false, 0, false );
$wrong  = array( false, true, true, 1, false );
learn_answers();
learn_has( 'example-later', 910, 'Example later', array( 'Project' => array( array( 911, 'Your project' ) ) ) );
$saved  = static function ( $id ) use ( $invites ) { return press( array( WPCPM_Track_Invites::FIELD => JOIN ) + $invites( $id )[0] ); };
$new    = a_draft( 'Example two courses', 'Example Two Status', 'two-courses', array( 'hue' => 'blue', 'course_url' => 'https://learn.wordpress.org/course/example-course/', 'learn_course_id' => 900 ) );
$saved( $new );
ck( 'a link counts for the course the track had when it was saved', $says( $new ), $right );
$to = $course( $new, 'example-later' );
ck( 'with another course the save says that the link was for the one before', array( WPCPM_Track_Store::get( $new )['learn_course_id'], has( plain( open( $to ) ), 'The course invitation link was saved for another course. Replace it.' ) ), array( 910, true ) );
ck( 'and so do Track and Publish, with To do and the box to replace it open', $says( $new ), $wrong );
ck( 'the link stays as it was: nothing takes it out of an email', WPCPM_Track_Invites::for_post( $new ) === JOIN, true );
$to = $course( $new, 'example-later' );
ck( 'a save that leaves the course alone does not say it again', has( sentence( said_on( open( $to ) ) ), 'another course' ), false );
$course( $new, 'example-course' );
ck( 'with the first course back the link is right again', $says( $new ), $right );
$course( $new, 'example-later' );
$saved( $new );
ck( 'and one that is pasted for the new course is right for it, the same one too', $says( $new ), $right );
$course( $new, '' );
ck( 'a track without a course has none that is another', array( $says( $new )[0], $says( $new )[1] ), array( true, false ) );
WPCPM_Track_Invites::save( $new, '' );
ck( 'removed, the link takes its course along', isset( get_option( WPCPM_Track_Invites::OPTION_COURSES, array() )[ $new ] ), false );

$old_link = a_draft( 'Example older link', 'Example Older Status', 'older-link', array( 'hue' => 'blue', 'course_url' => 'https://learn.wordpress.org/course/example-course/', 'learn_course_id' => 900 ) );
update_option( WPCPM_Track_Invites::OPTION, WPCPM_Track_Invites::all() + array( $old_link => JOIN ) );
ck( 'a link from before courses were kept with it counts as right', $says( $old_link ), $right );
$to = $course( $old_link, 'example-later' );
ck( 'until the course it stood for is changed', array( has( plain( open( $to ) ), 'The course invitation link was saved for another course. Replace it.' ), $says( $old_link ) ), array( true, $wrong ) );
$first = track( '50h' );
$saved( $first );
ck( 'one of the program\'s first tracks has nothing to do on Publish', has( open( page( $first, 'publish' ) ), 'id="wpcpm-track-needs"' ), false );
$course( $first, 'example-later' );
ck( 'but that', array( $says( $first ), substr_count( element( open( page( $first, 'publish' ) ), '<section class="wpcpm-ui-fold-card wpcpm-ui-card" id="wpcpm-track-needs"' ), 'class="wpcpm-ui-list__row' ) ), array( $wrong, 1 ) );
$draft = a_draft( 'Example draft', 'Example Status', 'example-key' );
ck( 'on a draft the sentence says when the link starts to count', has( plain( open( page( $draft ) ) ), 'New students on this track get it in their welcome email once the track is live. It is not shown again after you save it.' ), true );

$GLOBALS['page'] = false;
$drawn           = open( OLD . '&wpcpm_track=' . $id );
$old             = forms_of( $drawn, WPCPM_Track_Builder::ACTION_INVITE );
ck( 'while the old screen is the tool\'s it does not print the link either: it says that there is one, draws its box empty, and removes it with a press of its own', array( leaks( $drawn ), has( plain( $drawn ), 'There is a link. It is not shown here.' ), count( $old ), $old[0][ WPCPM_Track_Invites::FIELD ] ?? null, isset( $old[1][ WPCPM_Track_Invites::FIELD ] ), 1 === preg_match( '#<form[^>]*data-wpcpm-confirm="Remove the course invitation link\?#', $drawn ) ), array( false, true, 2, '', false, true ) );
$to = press( $old[0] ?? array() );
ck( 'its empty box changes nothing', array( $to, WPCPM_Track_Invites::for_post( $id ) === JOIN ), array( OLD . '&wpcpm_track=' . $id, true ) );
$to    = press( $old[1] ?? array() );
$drawn = open( OLD . '&wpcpm_track=' . $id );
ck( 'and the press removes it', array( $to, WPCPM_Track_Invites::for_post( $id ), count( forms_of( $drawn, WPCPM_Track_Builder::ACTION_INVITE ) ), has( plain( $drawn ), 'There is a link.' ) ), array( OLD . '&wpcpm_track=' . $id, '', 1, false ) );
$GLOBALS['page'] = true;

echo "\n=== Who can choose this track ===\n";

/** The form of the choice, as it is drawn now, and what a press of it with one of the two leaves: the address, the choice kept and what the page says. */
$choice = static function ( $id, $uid = 5 ) { return form_of( open( page( $id ), $uid ), WPCPM_Track_Builder::ACTION_CHOICE ); };
$choose = static function ( $id, $pick, $uid = 5 ) use ( $choice ) {
	$to = press( array( WPCPM_Track_Choice::FIELD => $pick ) + $choice( $id, $uid ), $uid );
	return array( $to, WPCPM_Track_Choice::of( $id ), sentence( said_on( open( $to, $uid ) ) ) );
};
/** The part of the page, and all a site stores but the choice and the track's log. */
$part   = static function ( $id ) { return element( open( page( $id ) ), '<section class="wpcpm-ui-fold-card wpcpm-ui-card" id="wpcpm-track-choice"' ); };
$others = static function () {
	$opts  = $GLOBALS['opts'];
	$pmeta = $GLOBALS['pmeta'];
	unset( $opts[ WPCPM_Track_Choice::OPTION ] );
	foreach ( array_keys( $pmeta ) as $post ) { unset( $pmeta[ $post ][ WPCPM_Track_Store::META_LOG ] ); }
	return serialize( array( $GLOBALS['posts'], $pmeta, $opts ) );
};
$says_only  = 'Saved. Students can choose this track only at schools that have it ticked under Tracks offered.';
$says_every = 'Saved. Students at every school can choose this track, except where the school has a list of its own and this track is not on it.';

$ids   = five_tracks();
$id    = $ids['every'];
$draft = a_draft( 'Example draft', 'Example Status', 'example-key' );
$words = 'Who can choose this track Shown to This decides what the registration form shows. A school that has said which tracks it offers shows its students only those. Schools and Administrators can still enroll a student on any track. Students at every school Only students at schools that have it ticked Save';
ck( 'every track has the part, live or a draft, with its two radios, its help and a Save', array( array_unique( array_map( static function ( $id ) use ( $part ) { return plain( $part( $id ) ); }, array_merge( array_values( $ids ), array( $draft ) ) ) ), substr_count( $part( $id ), 'type="radio"' ), substr_count( $part( $id ), '<fieldset' ) ), array( array( $words ), 2, 1 ) );
ck( 'and starts with every school, with nothing stored', array( $choice( $id )[ WPCPM_Track_Choice::FIELD ] ?? '', $choice( $draft )[ WPCPM_Track_Choice::FIELD ] ?? '', isset( $GLOBALS['opts'][ WPCPM_Track_Choice::OPTION ] ), WPCPM_Track_Choice::ticked_only() ), array( 'every', 'every', false, array() ) );
$before = stored();
ck( 'a Save that changes nothing says so and stores nothing, not even a line of History', array( $choose( $id, 'every' ), stored() === $before ), array( array( page( $id ), 'every', 'Nothing was changed: this is saved already.' ), true ) );

$was   = kept( $id );
$else  = $others();
ck( 'the other choice is saved at once, and the track, its questions, its state and the copy students have stay as they are', array( $choose( $id, 'ticked' ), kept( $id ) === $was, $others() === $else ), array( array( page( $id ), 'ticked', $says_only ), true, true ) );
ck( 'the form is drawn with it, for this track alone', array( $choice( $id )[ WPCPM_Track_Choice::FIELD ] ?? '', $choice( $ids['dev'] )[ WPCPM_Track_Choice::FIELD ] ?? '', WPCPM_Track_Choice::ticked_only() ), array( 'ticked', 'every', array( 'Every Status' => true ) ) );
$lines = static function ( $id ) { return array_column( array_slice( WPCPM_Track_Store::log_entries( $id ), -2 ), 'by', 'did' ); };
ck( 'and back again, each with a line of History that names who did it', array( $choose( $id, 'every', 6 ), isset( $GLOBALS['opts'][ WPCPM_Track_Choice::OPTION ] ), $lines( $id ) ), array( array( page( $id ), 'every', $says_every ), false, array( 'choice_ticked' => 5, 'choice_every' => 6 ) ) );
$history = plain( open( page( $id, 'history' ) ) );
ck( 'in words', array( has( $history, 'Changed who can choose this track: only students at schools that have it ticked' ), has( $history, 'Changed who can choose this track: students at every school' ) ), array( true, true ) );

ck( 'a draft keeps the choice too, and it counts once the track is live', array( $choose( $draft, 'ticked' ), WPCPM_Track_Choice::ticked_only() ), array( array( page( $draft ), 'ticked', $says_only ), array() ) );
$choose( $id, 'ticked' );
$listed = array( WPCPM_Track_Choice::ticked_only() );
WPCPM_Track_Store::unpublish( $id );
another_request();
$listed[] = WPCPM_Track_Choice::ticked_only();
$held     = $choice( $id )[ WPCPM_Track_Choice::FIELD ] ?? '';
WPCPM_Track_Store::publish( $id );
another_request();
$listed[] = WPCPM_Track_Choice::ticked_only();
ck( 'a track taken off the site keeps it for when it comes back', array( $listed, $held ), array( array( array( 'Every Status' => true ), array(), array( 'Every Status' => true ) ), 'ticked' ) );

press( array( 'wpcpm_status' => 'Copy Status', 'wpcpm_key' => 'copy-key' ) + form_of( open( T . '&wpcpm_duplicate=' . $id ), WPCPM_Track_Builder::ACTION_DUPLICATE ) );
$copy = track( 'copy-key' );
ck( 'a copy starts with every school, and the track it came from keeps its own', array( $copy > 0, WPCPM_Track_Choice::of( $copy ), WPCPM_Track_Choice::of( $id ) ), array( true, 'every', 'ticked' ) );

$form   = $choice( $id );
$before = stored();
$none   = array( WPCPM_Track_Choice::FIELD => null );
$no     = 'Nothing was changed: pick one of the two and save again.';
ck( 'a post with neither, or with something else, is refused and changes nothing', array( sentence( said_on( open( press( array_diff_key( $form, $none ) ) ) ) ), sentence( said_on( open( press( array( WPCPM_Track_Choice::FIELD => 'nobody' ) + $form ) ) ) ), stored() === $before ), array( $no, $no, true ) );
ck( 'so is one for a track that is not there', array( $to = press( array( 'track' => 99999, WPCPM_Track_Choice::FIELD => 'every' ) + $form ), sentence( said_on( open( $to ) ) ), stored() === $before ), array( T, 'That track does not exist.', true ) );
ck( 'an account that is no Administrator, and a post without its nonce, change nothing', array( substr( press( array( WPCPM_Track_Choice::FIELD => 'every' ) + $form, 9 ), 0, 4 ), substr( press( array( '_wpnonce' => '', WPCPM_Track_Choice::FIELD => 'every' ) + $form ), 0, 4 ), stored() === $before ), array( 'die:', 'die:', true ) );

// How many schools have it ticked: the count is the registration form's own, held by bin/test-student-registration.php, and here a check gives it.
$ids   = five_tracks();
$id    = $ids['every'];
$draft = a_draft( 'Example draft', 'Example Status', 'example-key' );
$choose( $id, 'ticked' );
ck( 'with no institutions on the site the part says nothing about schools', plain( $part( $id ) ), $words );
if ( ! class_exists( 'WPCPM_Institution_Tracks' ) ) {
	class WPCPM_Institution_Tracks {}
	class WPCPM_Student_Registration_Form {
		public static function ticked_at( $status ) {
			$GLOBALS['counted'][] = $status;
			return $GLOBALS['schools'];
		}
	}
}
$GLOBALS['counted'] = array();
$GLOBALS['schools'] = 0;
$line = static function ( $id ) use ( $part ) { return preg_match_all( '#</fieldset>\s*<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">([^<]*)</p>\s*<div class="wpcpm-ui-actions#', $part( $id ), $found ) ? array_map( 'plain', $found[1] ) : array(); };
$nobody = 'No school has it ticked, so no student sees it. Tick it under Tracks offered on a school\'s details.';
ck( 'a live track for ticked schools only, ticked nowhere, says under its radios that no student sees it, and what to do', array( $line( $id ), $GLOBALS['counted'] ), array( array( $nobody ), array( 'Every Status' ) ) );
$said = array();
foreach ( array( 1, 3 ) as $GLOBALS['schools'] ) { $said[] = $line( $id ); }
ck( 'ticked somewhere, it says at how many schools', $said, array( array( 'Ticked at 1 school.' ), array( 'Ticked at 3 schools.' ) ) );
$GLOBALS['counted'] = array();
$choose( $draft, 'ticked' );
ck( 'a draft for ticked schools only, and a track for every school, say nothing of it, and nothing is counted for them', array( plain( $part( $draft ) ), plain( $part( $ids['dev'] ) ), $GLOBALS['counted'] ), array( $words, $words, array() ) );
WPCPM_Track_Store::unpublish( $id );
another_request();
ck( 'nor does a track taken off the site', array( plain( $part( $id ) ), $GLOBALS['counted'] ), array( $words, array() ) );

printf( "\n%s (%d checks)\n", $fails ? $fails . ' FAILED' : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
