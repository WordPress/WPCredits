<?php
/**
 * Two people on one track of the Administrator Dashboard's Track Builder at the same moment: one track's turn for every press
 * that writes its draft or publishes it, and nothing of anybody's lost, on the plugin's own store, handlers and lock
 * (bin/stubs/tracks-world.php, `$GLOBALS['meanwhile']`).
 *
 * Run from the plugin root:  php bin/test-track-two-people.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/temp-dir.php';
require_once __DIR__ . '/stubs/tracks-world.php';

/** The pages of a track, and one question's. */
function page_of( $id, $page, $group = '' ) { return DASH . '?wpcpm_view=tracks&wpcpm_track=' . $id . '&wpcpm_track_page=' . $page . ( '' === $group ? '' : '&wpcpm_group=' . $group ); }
function question_of( $id, $column ) { return DASH . '?wpcpm_view=tracks&wpcpm_track=' . $id . '&wpcpm_question=' . rawurlencode( $column ); }
/** The first form of an action on a page, as it is drawn now. */
function drawn( $address, $action ) { return form_of( open( $address ), $action ); }
/** What the store keeps of a track's draft. */
function draft_of( $id ) { return WPCPM_Track_Store::get( $id ); }
/** The other person saves the track with some properties of one question set, or of the track itself when no question is named. */
function theirs( $id, array $set, $column = '' ) {
	return static function () use ( $id, $set, $column ) {
		$uid            = $GLOBALS['uid'];
		$GLOBALS['uid'] = 6;
		$track          = WPCPM_Track_Store::get( $id );
		if ( '' === $column ) { $track = $set + $track; } else { $track['questions'][ $column ] = $set + $track['questions'][ $column ]; }
		WPCPM_Track_Store::save( $id, $track );
		$GLOBALS['uid'] = $uid;
	};
}
/** A press that asks first, with the yes given in the browser. */
const YES = array( 'wpcpm_confirmed' => '1' );
/** A site with a live track that holds every property, and Learn answering. */
function a_site() {
	fresh_site();
	$id = every_property();
	learn_answers();
	return $id;
}

echo "\n=== The details, while Learn is read ===\n";

$id   = a_site();
$form = drawn( page_of( $id, 'details' ), WPCPM_Track_Builder::ACTION_SAVE );
$GLOBALS['transients'] = array();
$GLOBALS['meanwhile']  = theirs( $id, array( 'help' => 'By somebody else' ), 'Talk #2' );
$to   = press( array( 'wpcpm_course_url' => 'https://learn.wordpress.org/course/wordpress-credits/', 'wpcpm_label' => 'My name for it' ) + $form );
$back = open( $to );
$now  = draft_of( $id );
ck( 'a question somebody saves while the course is read is not written over: the Save is refused, and says who saved', array( $now['questions']['Talk #2']['help'], $now['label'], has( plain( $back ), 'Nothing was saved: Piotr Example saved this track at' ) ), array( 'By somebody else', 'Every "property" & more', true ) );
$again = form_of( $back, WPCPM_Track_Builder::ACTION_SAVE );
press( $again );
ck( 'the typing is in the form, and the next Save keeps both', array( $again['wpcpm_label'] ?? '', draft_of( $id )['label'], draft_of( $id )['questions']['Talk #2']['help'] ), array( 'My name for it', 'My name for it', 'By somebody else' ) );

echo "\n=== Every press that writes, when somebody saves in the moment before it ===\n";

$id = a_site();
$form = drawn( page_of( $id, 'details' ), WPCPM_Track_Builder::ACTION_SAVE );
$GLOBALS['meanwhile'] = theirs( $id, array( 'hue' => 'green' ) );
$back = open( press( array( 'wpcpm_label' => 'My name for it' ) + $form ) );
ck( 'the details are refused, with the other person\'s color in the form and this person\'s name', array( draft_of( $id )['hue'], draft_of( $id )['label'], form_of( $back, WPCPM_Track_Builder::ACTION_SAVE )['wpcpm_hue'] ?? '', form_of( $back, WPCPM_Track_Builder::ACTION_SAVE )['wpcpm_label'] ?? '' ), array( 'green', 'Every "property" & more', 'green', 'My name for it' ) );

$form = drawn( question_of( $id, 'Company ' ), WPCPM_Track_Editor::ACTION_SAVE );
$GLOBALS['meanwhile'] = theirs( $id, array( 'help' => 'Theirs' ), 'Talk #2' );
press( array( 'wpcpm_help' => 'Mine' ) + $form );
ck( 'a question saved keeps the change to another question', array( draft_of( $id )['questions']['Company ']['help'], draft_of( $id )['questions']['Talk #2']['help'] ), array( 'Mine', 'Theirs' ) );

$form = drawn( question_of( $id, 'Company ' ), WPCPM_Track_Editor::ACTION_SAVE );
$GLOBALS['meanwhile'] = theirs( $id, array( 'note' => 'Theirs too' ), 'Company ' );
$back = open( press( array( 'wpcpm_help' => 'Mine again' ) + $form ) );
$form = form_of( $back, WPCPM_Track_Editor::ACTION_SAVE );
ck( 'and is refused when the change was to the same one, with both in the form', array( draft_of( $id )['questions']['Company ']['help'], $form['wpcpm_help'] ?? '', $form['wpcpm_note'] ?? '' ), array( 'Mine', 'Mine again', 'Theirs too' ) );

$form = drawn( page_of( $id, 'questions', 'project' ), WPCPM_Track_Editor::ACTION_ADD );
$GLOBALS['meanwhile'] = theirs( $id, array( 'help' => 'Theirs, at Add' ), 'Talk #2' );
press( array( 'wpcpm_column' => 'New one', 'wpcpm_label' => 'A new one', 'wpcpm_type' => 'text' ) + $form );
ck( 'a question added keeps it too', array( isset( draft_of( $id )['questions']['New one'] ), draft_of( $id )['questions']['Talk #2']['help'] ), array( true, 'Theirs, at Add' ) );

$form  = array( 'wpcpm_direction' => 'down' ) + drawn( page_of( $id, 'questions', 'project' ), WPCPM_Track_Editor::ACTION_MOVE );
$order = array_keys( draft_of( $id )['questions'] );
$GLOBALS['meanwhile'] = theirs( $id, array( 'help' => 'Theirs, at an arrow' ), 'Talk #2' );
$back = open( press( $form ) );
ck( 'an arrow moves nothing on an order that somebody just saved', array( array_keys( draft_of( $id )['questions'] ), draft_of( $id )['questions']['Talk #2']['help'], has( plain( $back ), 'Nothing was moved: this track was saved after you opened the page.' ) ), array( $order, 'Theirs, at an arrow', true ) );

$form = YES + drawn( question_of( $id, 'New one' ), WPCPM_Track_Editor::ACTION_REMOVE );
$GLOBALS['meanwhile'] = theirs( $id, array( 'help' => 'Theirs, at Remove' ), 'Talk #2' );
press( $form );
ck( 'a question removed keeps the change to another one', array( isset( draft_of( $id )['questions']['New one'] ), draft_of( $id )['questions']['Talk #2']['help'] ), array( false, 'Theirs, at Remove' ) );

$form = YES + drawn( page_of( $id, 'publish' ), WPCPM_Track_Builder::ACTION_PUBLISH );
$was  = WPCPM_Track_Store::published( $id );
$GLOBALS['meanwhile'] = theirs( $id, array( 'help' => 'Nobody read this' ), 'Talk #2' );
$back = open( press( $form ) );
ck( 'Publish does not put live what its reader has not read', array( WPCPM_Track_Store::published( $id ) === $was, has( plain( $back ), 'Nothing was published: this track was saved after you opened this page.' ) ), array( true, true ) );

$form = YES + drawn( page_of( $id, 'publish' ), WPCPM_Track_Builder::ACTION_UNPUBLISH );
$GLOBALS['meanwhile'] = theirs( $id, array( 'help' => 'Theirs, at Take it off' ), 'Talk #2' );
press( $form );
ck( 'and taking the track off keeps their save', array( WPCPM_Track_Store::state( $id ), draft_of( $id )['questions']['Talk #2']['help'] ), array( 'draft', 'Theirs, at Take it off' ) );

// Codex's review of 31 December 2026: a page opened before the track was taken off and published again took the new copy off.
$off = static function () use ( $id ) { return YES + drawn( page_of( $id, 'publish' ), WPCPM_Track_Builder::ACTION_UNPUBLISH ); };
$new = 'Nothing was changed: this track was published after you opened this page. Read what is live now, then take it off.';
WPCPM_Track_Store::publish( $id );
$old = $off();
WPCPM_Track_Store::unpublish( $id );
WPCPM_Track_Store::publish( $id );
$back = open( press( $old ) );
ck( 'a page from before the track was published again does not take it off', array( WPCPM_Track_Store::state( $id ), has( plain( $back ), $new ) ), array( 'published', true ) );
ck( 'nor asks whether it is to', has( press( array_diff_key( $old, YES ) ), 'die:' ), false );
$form = $off();
$GLOBALS['meanwhile'] = static function () use ( $id ) { WPCPM_Track_Store::unpublish( $id ); WPCPM_Track_Store::publish( $id ); };
$back = open( press( $form ) );
ck( 'what is live is compared once more in the track\'s turn', array( WPCPM_Track_Store::state( $id ), has( plain( $back ), $new ) ), array( 'published', true ) );
$back = open( press( array_diff_key( $old, array( WPCPM_Track_Builder::FIELD_LIVE => 1 ) ) ) );
ck( 'and one from before the site was updated takes nothing off', array( WPCPM_Track_Store::state( $id ), has( plain( $back ), 'the site was updated while the page was open' ) ), array( 'published', true ) );
$form = $off();
theirs( $id, array( 'help' => 'Only the draft' ), 'Talk #2' )();
press( $form );
ck( 'a save of the draft is no reason to wait', WPCPM_Track_Store::state( $id ), 'draft' );
$back = open( press( $form ) );
ck( 'pressed twice, the second says that the track is not published', array( WPCPM_Track_Store::state( $id ), has( plain( $back ), 'That track is not published.' ) ), array( 'draft', true ) );
ck( 'each took the track\'s turn and gave it back', turns(), array() );

echo "\n=== While somebody holds the track's turn ===\n";

$id    = a_site();
$new   = a_draft( 'Example draft', 'Example Status', 'example-key', array( 'hue' => 'blue' ) );
$other = drawn( page_of( $new, 'details' ), WPCPM_Track_Builder::ACTION_SAVE );
WPCPM_Track_Store::save( $id, array( 'label' => 'To publish' ) + draft_of( $id ) );
$forms = array(
	'the details'     => array( 'wpcpm_label' => 'Mine' ) + drawn( page_of( $id, 'details' ), WPCPM_Track_Builder::ACTION_SAVE ),
	'a question'      => array( 'wpcpm_help' => 'Mine' ) + drawn( question_of( $id, 'Talk #2' ), WPCPM_Track_Editor::ACTION_SAVE ),
	'Add'             => array( 'wpcpm_column' => 'New one', 'wpcpm_label' => 'Mine', 'wpcpm_type' => 'text' ) + drawn( page_of( $id, 'questions', 'project' ), WPCPM_Track_Editor::ACTION_ADD ),
	'an arrow'        => array( 'wpcpm_direction' => 'down' ) + drawn( page_of( $id, 'questions', 'project' ), WPCPM_Track_Editor::ACTION_MOVE ),
	'Remove'          => YES + drawn( question_of( $id, 'Talk #2' ), WPCPM_Track_Editor::ACTION_REMOVE ),
	'Publish'         => YES + drawn( page_of( $id, 'publish' ), WPCPM_Track_Builder::ACTION_PUBLISH ),
	'Take it off'     => YES + drawn( page_of( $id, 'publish' ), WPCPM_Track_Builder::ACTION_UNPUBLISH ),
);
$delete = YES + drawn( DASH . '?wpcpm_view=tracks&wpcpm_track=' . $new, WPCPM_Track_Editor::ACTION_DELETE );
foreach ( array( $id, $new ) as $held ) { $GLOBALS['opts'][ 'wpcpm_track_turn_' . $held ] = (string) ( time() + 600 ); }
$before = array( kept( $id ), kept( $new ) );
$busy   = 'Nothing was changed: somebody else is saving this track right now. Press the button again.';
$said   = array();
$typed  = array();
foreach ( $forms + array( 'Delete' => $delete ) as $name => $form ) {
	$to            = press( $form );
	$page          = open( $to );
	$said[ $name ] = has( plain( $page ), $busy );
	foreach ( array( 'the details' => array( WPCPM_Track_Builder::ACTION_SAVE, 'wpcpm_label' ), 'a question' => array( WPCPM_Track_Editor::ACTION_SAVE, 'wpcpm_help' ), 'Add' => array( WPCPM_Track_Editor::ACTION_ADD, 'wpcpm_label' ) ) as $which => $box ) {
		if ( $which === $name ) { $typed[ $name ] = form_of( $page, $box[0] )[ $box[1] ] ?? ''; }
	}
}
ck( 'every press says so and changes nothing', array( $said, array( kept( $id ), kept( $new ) ) === $before ), array( array_fill_keys( array_keys( $said ), true ), true ) );
ck( 'with the typing kept', $typed, array( 'the details' => 'Mine', 'a question' => 'Mine', 'Add' => 'Mine' ) );
$json = json_decode( substr( press( $forms['an arrow'] + array( 'wpcpm_async' => '1' ) ), 5 ), true );
ck( 'and the script that moves a question is told why, to put it back', array( $json['success'] ?? null, $json['data']['message'] ?? '', isset( $json['data']['reload'] ) ), array( false, $busy, false ) );
ck( 'nobody gives back a turn that is not theirs', count( turns() ), 2 );
unset( $GLOBALS['opts'][ 'wpcpm_track_turn_' . $new ] );
press( array( 'wpcpm_label' => 'Renamed' ) + $other );
ck( 'and another track is not held by it', draft_of( $new )['label'], 'Renamed' );
unset( $GLOBALS['opts'][ 'wpcpm_track_turn_' . $id ] );

echo "\n=== What is read in the turn ===\n";

$id = a_site();
$GLOBALS['transients']  = array();
$forms = array(
	array( 'wpcpm_course_url' => 'https://learn.wordpress.org/course/wordpress-credits/' ) + drawn( page_of( $id, 'details' ), WPCPM_Track_Builder::ACTION_SAVE ),
	array( 'wpcpm_column' => 'New one', 'wpcpm_label' => 'Under a lesson', 'wpcpm_type' => 'text', 'wpcpm_lesson' => '903' ) + drawn( page_of( $id, 'questions', 'onboarding' ), WPCPM_Track_Editor::ACTION_ADD ),
);
$GLOBALS['learn_asked'] = array();
foreach ( $forms as $form ) {
	$GLOBALS['transients'] = array();
	press( $form );
}
$GLOBALS['transients'] = array();
press( YES + drawn( page_of( $id, 'publish' ), WPCPM_Track_Builder::ACTION_PUBLISH ) );
ck( 'Learn is asked before the turn is taken, never while others wait', array( count( $GLOBALS['learn_asked'] ) > 2, array_filter( $GLOBALS['learn_asked'] ) ), array( true, array() ) );
$form = drawn( question_of( $id, 'Company ' ), WPCPM_Track_Editor::ACTION_SAVE );
$GLOBALS['forgot'] = array();
press( array( 'wpcpm_help' => 'Mine' ) + $form );
ck( 'the track is read past what this request, or the site\'s cache, holds of it', array( isset( $GLOBALS['forgot'][ 'posts:' . $id ] ), isset( $GLOBALS['forgot'][ 'post_meta:' . $id ] ) ), array( true, true ) );

echo "\n=== A page from before the site was updated ===\n";

/** A form of the old screen in wp-admin, opened while the dashboard had no Track Builder yet. */
$before_it = static function ( $address, $action ) {
	$GLOBALS['page'] = false;
	$form            = form_of( open( $address ), $action );
	$GLOBALS['page'] = true;
	return $form;
};
$without = static function ( array $form, array $fields ) {
	return array_filter( $form, static function ( $name ) use ( $fields ) { return ! in_array( strtok( $name, '[' ), $fields, true ); }, ARRAY_FILTER_USE_KEY );
};

$id  = a_site();
WPCPM_Track_Store::save( $id, array( 'label' => 'To publish' ) + draft_of( $id ) );
$was = kept( $id );
$to  = press( $without( YES + drawn( page_of( $id, 'publish' ), WPCPM_Track_Builder::ACTION_PUBLISH ), array( WPCPM_Track_Builder::FIELD_REVISION ) ) );
ck( 'its Publish publishes nothing and leads to what the page says now', array( kept( $id ) === $was, $to, has( plain( open( $to ) ), 'Nothing was published: the site was updated while the page was open. Read what would change, then publish.' ) ), array( true, page_of( $id, 'publish' ), true ) );

$updated = 'Nothing was saved: the site was updated while the page was open. What you typed is in the form: check it and save again.';
$back    = open( press( array( 'wpcpm_label' => 'Typed before' ) + $without( drawn( page_of( $id, 'details' ), WPCPM_Track_Builder::ACTION_SAVE ), array( WPCPM_Track_Builder::FIELD_REVISION, 'wpcpm_drawn' ) ) ) );
$form    = form_of( $back, WPCPM_Track_Builder::ACTION_SAVE );
ck( 'its details are not saved, and the typing is in the form', array( kept( $id ) === $was, has( plain( $back ), $updated ), $form['wpcpm_label'] ?? '' ), array( true, true, 'Typed before' ) );
press( $form );
ck( 'whose next Save saves it', draft_of( $id )['label'], 'Typed before' );

$was   = kept( $id );
$arrow = $without( array( 'wpcpm_direction' => 'down' ) + drawn( page_of( $id, 'questions', 'project' ), WPCPM_Track_Editor::ACTION_MOVE ), array( WPCPM_Track_Builder::FIELD_REVISION ) );
$moves = 'Nothing was moved: the site was updated while the page was open. Move the question again.';
$back  = open( press( $arrow ) );
$json  = json_decode( substr( press( array( 'wpcpm_async' => '1' ) + $arrow ), 5 ), true );
ck( 'its arrows move nothing, and the script loads the page anew', array( kept( $id ) === $was, has( plain( $back ), $moves ), $json['success'] ?? null, $json['data'] ?? array() ), array( true, true, false, array( 'message' => $moves, 'reload' => true ) ) );

$old  = $before_it( OLD . '&wpcpm_track=' . $id . '&wpcpm_question=' . rawurlencode( 'Talk #2' ), WPCPM_Track_Editor::ACTION_SAVE );
$back = open( press( array( 'wpcpm_help' => 'Typed before' ) + $old ) );
$form = form_of( $back, WPCPM_Track_Editor::ACTION_SAVE );
ck( 'its question is not saved, and the typing is in the form', array( $old['wpcpm_question'] ?? '', kept( $id ) === $was, has( plain( $back ), $updated ), $form['wpcpm_help'] ?? '' ), array( 'Talk #2', true, true, 'Typed before' ) );
press( $form );
ck( 'whose next Save saves that too', draft_of( $id )['questions']['Talk #2']['help'], 'Typed before' );

$was = kept( $id );
$to  = press( $without( YES + drawn( question_of( $id, 'Talk #2' ), WPCPM_Track_Editor::ACTION_REMOVE ), array( 'wpcpm_question_print', 'wpcpm_track_live' ) ) );
ck( 'and its Remove removes nothing and leads to the question', array( kept( $id ) === $was, $to, has( plain( open( $to ) ), 'Nothing was removed: the site was updated while the page was open. Read what removing this question means, then press the button again.' ) ), array( true, question_of( $id, 'Talk #2' ), true ) );

echo "\n=== A Save of a question that is gone ===\n";

/** The other person takes a question off the draft, or gives it another name. */
$gone = static function ( $id, $column, $name = '' ) {
	return static function () use ( $id, $column, $name ) {
		$track = WPCPM_Track_Store::get( $id );
		$track['questions'] = '' === $name ? WPCPM_Track_Questions::remove( $track['questions'], $column ) : WPCPM_Track_Questions::rename( $track['questions'], $column, $name );
		WPCPM_Track_Store::save( $id, $track );
	};
};
/** The address of a group's form that adds a question. */
$adds = static function ( $id, $group ) { return page_of( $id, 'questions', $group ) . '#wpcpm-questions-add-' . $group; };
$says = 'Nothing was saved: this question is no longer on the track under the name "%s". Somebody removed it, or gave it another name, after you opened it. What you typed is in the form below: add it as a new question, or leave it if the question is in the list under another name.';
$live = 'Nothing was saved: somebody took this question off the draft after you opened it. What you typed is in the form below. The question has been published, so under the name "%s" it keeps its kind of answer and its choices. To change those, empty that name: the site makes a new question.';

$id    = a_site();
$all   = draft_of( $id )['questions'];
$typed = array( 'wpcpm_label' => 'My words', 'wpcpm_help' => 'My help', 'wpcpm_why' => "One\r\ntwo" );
$bent  = array();
foreach ( ODD_COLUMNS as $column ) {
	$form = $typed + drawn( question_of( $id, $column ), WPCPM_Track_Editor::ACTION_SAVE );
	$gone( $id, $column )();
	$was  = kept( $id );
	$to   = press( $form );
	$back = open( $to );
	$add  = form_of( $back, WPCPM_Track_Editor::ACTION_ADD );
	$ok   = array( kept( $id ) === $was, $to === $adds( $id, $all[ $column ]['group'] ), has( plain( $back ), sprintf( $live, trim( $column ) === $column ? $column : trim( $column ) . ' ' ) ), press( $add ) === question_of( $id, $column ) );
	$now  = draft_of( $id )['questions'][ $column ] ?? array();
	$want = array( 'label' => 'My words', 'help' => 'My help', 'why' => 'One two' ) + $all[ $column ];
	ksort( $now );
	ksort( $want );
	if ( array( true, true, true, true ) !== $ok || $now !== $want ) { $bent[ $column ] = array( $ok, array_diff_assoc( array_map( 'json_encode', $now ), array_map( 'json_encode', $want ) ), array_diff_assoc( array_map( 'json_encode', $want ), array_map( 'json_encode', $now ) ) ); }
}
ck( 'each kind of question that somebody removed comes back in Add a question with everything typed, says what happened, and is added with all of it', $bent, array() );

$form = $typed + drawn( question_of( $id, 'Company ' ), WPCPM_Track_Editor::ACTION_SAVE );
$GLOBALS['meanwhile'] = $gone( $id, 'Company ', 'Employer' );
$to   = press( $form );
$back = open( $to );
$add  = form_of( $back, WPCPM_Track_Editor::ACTION_ADD );
ck( 'so does one that got another name in the moment before the Save, which stays in the list under it', array( $to, isset( draft_of( $id )['questions']['Employer'], $add['wpcpm_help'] ), isset( draft_of( $id )['questions']['Company '] ), $add['wpcpm_column'] ?? '', substr_count( $back, 'data-wpcpm-card-message' ) ), array( $adds( $id, $all['Company ']['group'] ), true, false, 'Company ', 1 ) );
$back = open( press( array( 'wpcpm_row' => 'My Row!', 'wpcpm_note' => 'A longer note' ) + $add ) );
$more = form_of( $back, WPCPM_Track_Editor::ACTION_ADD );
ck( 'a refusal there leads to its box and keeps the rest too', array( links_in( $back )['Row'] ?? '', $more['wpcpm_row'] ?? '', $more['wpcpm_note'] ?? '', $more['wpcpm_help'] ?? '', isset( draft_of( $id )['questions']['Company '] ) ), array( '#wpcpm_row', 'My Row!', 'A longer note', 'My help', false ) );
$back = open( press( array( 'wpcpm_row' => '', 'wpcpm_stack' => '', 'wpcpm_column' => 'Employer' ) + $more ) );
ck( 'and a name that the track has already is refused there as well', array( links_in( $back )['Answers are kept under'] ?? '', form_of( $back, WPCPM_Track_Editor::ACTION_ADD )['wpcpm_help'] ?? '' ), array( '#wpcpm_column', 'My help' ) );
press( array( 'wpcpm_type' => 'number' ) + array( 'wpcpm_column' => 'A new number' ) + form_of( $back, WPCPM_Track_Editor::ACTION_ADD ) );
$new = draft_of( $id )['questions']['A new number'] ?? array();
ck( 'another kind of answer chosen there starts with what it needs', array( $new['min'] ?? null, $new['max'] ?? null, $new['step'] ?? null, $new['help'] ?? null ), array( 0, 100, 1, 'My help' ) );

$form = array( 'wpcpm_help' => 'About hours' ) + drawn( question_of( $id, 'Hours' ), WPCPM_Track_Editor::ACTION_SAVE );
$gone( $id, 'Hours' )();
$to   = press( $form );
$add  = drawn( $to, WPCPM_Track_Editor::ACTION_ADD );
press( $add );
ck( 'the Hours question comes back in Total hours', array( $to, $add['wpcpm_help'] ?? '', draft_of( $id )['questions']['Hours']['help'] ?? '' ), array( $adds( $id, 'hours' ), 'About hours', 'About hours' ) );
$dev  = track( 'dev' );
$also = array_values( array_intersect( array_keys( draft_of( $dev )['questions'] ), array_keys( draft_of( track( 'design' ) )['questions'] ) ) )[1];
$form = drawn( question_of( $dev, $also ), WPCPM_Track_Editor::ACTION_SAVE );
$seen = has( plain( open( question_of( $dev, $also ) ) ), 'Other tracks ask this question too.' );
$gone( $dev, $also )();
ck( 'one that other tracks ask too promises there no name of its own, which only a Save gives', array( $seen, has( plain( open( press( $form ) ) ), 'Other tracks ask this question too.' ) ), array( true, false ) );
ck( 'and an Add that nothing was typed for asks its few boxes, as before', array_diff( array_keys( drawn( page_of( $id, 'questions', 'onboarding' ), WPCPM_Track_Editor::ACTION_ADD ) ), array( '_wpnonce', '_wp_http_referer', 'action', 'track' ) ), array( 4 => 'wpcpm_group', 5 => 'wpcpm_label', 6 => 'wpcpm_type', 7 => 'wpcpm_place', 8 => 'wpcpm_place_drawn', 9 => 'wpcpm_lesson', 10 => 'wpcpm_column' ) );

/** A live track that asks this under City, the page of that question from when it was a draft, and what somebody made of it since. */
$city = array( 'type' => 'select', 'label' => 'Your city', 'group' => 'project', 'options' => array( 'One', 'Two' ), 'airtable_type' => 'singleLineText' );
$then = static function ( $key, array $over = array() ) use ( $city, $gone ) {
	$id   = a_draft( 'Example ' . $key, 'Status ' . $key, $key, array( 'hue' => 'blue', 'questions' => array( 'City' => $city, 'Stays' => array( 'type' => 'text', 'label' => 'Stays', 'group' => 'project' ) ) ) );
	$page = drawn( question_of( $id, 'City' ), WPCPM_Track_Editor::ACTION_SAVE );
	WPCPM_Track_Store::save( $id, array_replace_recursive( WPCPM_Track_Store::get( $id ), array( 'questions' => array( 'City' => $over ) ) ) );
	WPCPM_Track_Store::publish( $id );
	$gone( $id, 'City' )();
	return array( $id, $page );
};
/** The form that comes back after a press, and the page. */
$offer = static function ( array $form ) { $page = open( press( $form ) ); return array( form_of( $page, WPCPM_Track_Editor::ACTION_ADD ), $page ); };

list( $id, $form ) = $then( 'example-choices' );
list( $add, $page ) = $offer( array( 'wpcpm_options' => "Three\r\nFour", 'wpcpm_help' => 'My help' ) + $form );
ck( 'choices changed on a page from before the track was published come back in the form, which says that they are fixed', array( $add['wpcpm_options'] ?? '', has( plain( $page ), sprintf( $live, 'City' ) ) ), array( "Three\nFour", true ) );
$was = kept( $id );
list( $more, $page ) = $offer( $add );
ck( 'under the name students answer it by they are refused, in words that name the published ones, and stay in the form', array( kept( $id ) === $was, links_in( $page )['Choices, one a line'] ?? '', has( plain( $page ), 'This question has been published, so its choices are fixed: "One", "Two". Students\' answers are kept that way. To ask with other choices, empty "Answers are kept under": the site makes a new question.' ), $more['wpcpm_options'] ?? '' ), array( true, '#wpcpm_options', true, "Three\nFour" ) );
press( array( 'wpcpm_column' => '' ) + $more );
$now = draft_of( $id )['questions'];
ck( 'with the name emptied they are those of a new question', array( isset( $now['City'] ), array_column( $now, 'options', 'help' ) ), array( false, array( 'My help' => array( 'Three', 'Four' ) ) ) );

list( $id, $form )  = $then( 'example-untouched', array( 'options' => array( 'One', 'Two', 'Three' ) ) );
list( $add, $page ) = $offer( array( 'wpcpm_help' => 'My help' ) + $form );
$to  = press( $add );
$now = draft_of( $id )['questions']['City'] ?? array();
ck( 'choices nobody touched on the old page are the published ones, whatever that page showed', array( $add['wpcpm_options'] ?? '', $now['options'] ?? array(), $now['help'] ?? '', $now['airtable_type'] ?? '' ), array( "One\nTwo\nThree", array( 'One', 'Two', 'Three' ), 'My help', 'singleLineText' ) );
ck( 'and the page says what stayed', has( plain( open( $to ) ), 'The question is back on the draft. It keeps the kind of answer and the choices it was published with.' ), true );

$id   = a_draft( 'Example kind', 'Status example-kind', 'example-kind', array( 'hue' => 'blue', 'questions' => array( 'Age' => array( 'type' => 'text', 'label' => 'Your age', 'group' => 'project' ), 'Stays' => array( 'type' => 'text', 'label' => 'Stays', 'group' => 'project' ) ) ) );
$form = drawn( question_of( $id, 'Age' ), WPCPM_Track_Editor::ACTION_SAVE );
WPCPM_Track_Store::save( $id, array_replace_recursive( WPCPM_Track_Store::get( $id ), array( 'questions' => array( 'Age' => array( 'type' => 'number', 'min' => 1, 'max' => 99, 'step' => 1 ) ) ) ) );
WPCPM_Track_Store::publish( $id );
$gone( $id, 'Age' )();
list( $add ) = $offer( array( 'wpcpm_help' => 'My help' ) + $form );
press( $add );
$now = draft_of( $id )['questions']['Age'] ?? array();
ck( 'so is a kind of answer nobody touched, with its limits', array( $add['wpcpm_type'] ?? '', $now['type'] ?? '', $now['min'] ?? '', $now['max'] ?? '', $now['help'] ?? '' ), array( 'number', 'number', 1, 99, 'My help' ) );
$gone( $id, 'Age' )();
list( , $page ) = $offer( array( 'wpcpm_type' => 'textarea' ) + $add );
ck( 'and one that somebody changed is refused at its kind', array( isset( draft_of( $id )['questions']['Age'] ), links_in( $page )['Kind of answer'] ?? '' ), array( false, '#wpcpm_type' ) );

$id   = a_draft( 'Example draft only', 'Status example-only', 'example-only', array( 'hue' => 'blue', 'questions' => array( 'City' => $city ) ) );
$form = array( 'wpcpm_options' => "Three\r\nFour" ) + drawn( question_of( $id, 'City' ), WPCPM_Track_Editor::ACTION_SAVE );
$gone( $id, 'City' )();
list( $add, $page ) = $offer( $form );
press( $add );
ck( 'one that was never published comes back with everything typed, its choices too', array( has( plain( $page ), sprintf( $says, 'City' ) ), draft_of( $id )['questions']['City']['options'] ?? array() ), array( true, array( 'Three', 'Four' ) ) );

echo "\n=== Remove, of a question that is not what the page showed ===\n";

$id   = a_site();
$form = drawn( question_of( $id, 'Talk #2' ), WPCPM_Track_Editor::ACTION_REMOVE );
theirs( $id, array( 'help' => 'Theirs' ), 'Talk #2' )();
$was  = kept( $id );
$to   = press( $form );
$back = open( $to );
$says = 'Nothing was removed: somebody changed this question after you opened it. Read it as it is now, then press the button again.';
ck( 'one that somebody changed stays, and the page says why without asking anything', array( kept( $id ) === $was, $to, has( plain( $back ), $says ) ), array( true, question_of( $id, 'Talk #2' ), true ) );
$ask  = form_of( press( form_of( $back, WPCPM_Track_Editor::ACTION_REMOVE ) ), WPCPM_Track_Editor::ACTION_REMOVE );
theirs( $id, array( 'help' => 'Theirs, again' ), 'Talk #2' )();
ck( 'nor is it removed when that happens while the page asks', array( has( plain( open( press( $ask ) ) ), $says ), isset( draft_of( $id )['questions']['Talk #2'] ) ), array( true, true ) );
$form = YES + drawn( question_of( $id, 'Talk #2' ), WPCPM_Track_Editor::ACTION_REMOVE );
$GLOBALS['meanwhile'] = theirs( $id, array( 'help' => 'Theirs, at the last moment' ), 'Talk #2' );
ck( 'or in the moment before it', array( has( plain( open( press( $form ) ) ), $says ), isset( draft_of( $id )['questions']['Talk #2'] ) ), array( true, true ) );

$new  = a_draft( 'Example draft', 'Example Status', 'example-key', array( 'hue' => 'blue', 'questions' => array( 'One' => array( 'type' => 'text', 'label' => 'One', 'group' => 'project' ), 'Two' => array( 'type' => 'text', 'label' => 'Two', 'group' => 'project' ) ) ) );
$form = YES + drawn( question_of( $new, 'One' ), WPCPM_Track_Editor::ACTION_REMOVE );
WPCPM_Track_Store::publish( $new );
$back = open( press( $form ) );
ck( 'one that was published meanwhile stays, and the page says what removing it means now', array( isset( draft_of( $new )['questions']['One'] ), has( plain( $back ), 'Nothing was removed: the track was published, or taken off the live site, after you opened this page. Read what removing this question means now, then press the button again.' ), has( plain( $back ), 'Students stop seeing it when you next publish.' ) ), array( true, true, true ) );
press( YES + form_of( $back, WPCPM_Track_Editor::ACTION_REMOVE ) );
ck( 'and the next press removes it', array_keys( draft_of( $new )['questions'] ), array( 'Two' ) );

echo "\n=== The choices of a question that went live while its form was open ===\n";

fresh_site();
$id     = a_draft( 'Example choices', 'Example choices', 'example-choices', array( 'hue' => 'blue', 'questions' => array( 'Pick' => array( 'type' => 'select', 'label' => 'Pick one', 'group' => 'project', 'options' => array( 'One', 'Two' ) ) ) ) );
$form   = drawn( question_of( $id, 'Pick' ), WPCPM_Track_Editor::ACTION_SAVE );
WPCPM_Track_Store::publish( $id, 6 );
$back   = open( press( array( 'wpcpm_options' => "One\nThree", 'wpcpm_help' => 'Typed help', 'wpcpm_label' => 'Pick one of them' ) + $form ) );
$form   = form_of( $back, WPCPM_Track_Editor::ACTION_SAVE );
ck( 'the change is refused, and the box that nobody can type in holds the stored choices, with the rest of the typing kept', array( draft_of( $id )['questions']['Pick']['options'], has( plain( $back ), 'its kind of answer and its choices are fixed' ), $form['wpcpm_options'], $form['wpcpm_help'], $form['wpcpm_label'] ), array( array( 'One', 'Two' ), true, "One\nTwo", 'Typed help', 'Pick one of them' ) );
$back   = open( press( $form ) );
ck( 'so the next Save goes through', array( draft_of( $id )['questions']['Pick'] ), array( array( 'type' => 'select', 'label' => 'Pick one of them', 'group' => 'project', 'options' => array( 'One', 'Two' ), 'help' => 'Typed help' ) ) );

echo "\n=== What is typed in Add a question, when a move is refused ===\n";

$id    = a_site();
$add   = drawn( page_of( $id, 'questions', 'project' ), WPCPM_Track_Editor::ACTION_ADD );
$typed = array( 'wpcpm_label' => 'Typed "words" & a \\ sign', 'wpcpm_type' => 'number', 'wpcpm_column' => 'Typed name ' );
$arrow = array( 'wpcpm_direction' => 'down', 'wpcpm_async' => '1' ) + drawn( page_of( $id, 'questions', 'project' ), WPCPM_Track_Editor::ACTION_MOVE );
theirs( $id, array( 'help' => 'Theirs' ), 'Talk #2' )();
$json  = json_decode( substr( press( $arrow + $typed ), 5 ), true );
$html  = open( page_of( $id, 'questions', 'project' ) );
$form  = form_of( $html, WPCPM_Track_Editor::ACTION_ADD );
$late  = 'Nothing was moved: this track was saved after you opened the page.';
ck( 'the page loaded anew has it in the form, and why the move was refused on top, once', array( $json['data']['reload'] ?? null, array_intersect_key( $form, $typed ), substr_count( plain( $html ), $late ), strpos( $html, 'Nothing was moved' ) < strpos( $html, 'id="wpcpm-questions-add-project"' ), has( $html, 'aria-invalid="true"' ) ), array( true, $typed, 1, true, false ) );
$to    = press( $form );
ck( 'and from there it is added', array( draft_of( $id )['questions']['Typed name ']['label'] ?? '', draft_of( $id )['questions']['Typed name ']['type'] ?? '' ), array( 'Typed "words" & a \\ sign', 'number' ) );
ck( 'at the next visit the form is empty again', array_intersect_key( drawn( page_of( $id, 'questions', 'project' ), WPCPM_Track_Editor::ACTION_ADD ), $typed ), array( 'wpcpm_label' => '', 'wpcpm_type' => $add['wpcpm_type'], 'wpcpm_column' => '' ) );
$form  = drawn( question_of( $id, 'Company ' ), WPCPM_Track_Editor::ACTION_SAVE );
$there = draft_of( $id );
unset( $there['questions']['Company '] );
WPCPM_Track_Store::save( $id, $there );
$whole = drawn( press( array( 'wpcpm_help' => 'Typed help' ) + $form ), WPCPM_Track_Editor::ACTION_ADD );
$arrow = array( 'wpcpm_direction' => 'down', 'wpcpm_async' => '1' ) + drawn( page_of( $id, 'questions', 'project' ), WPCPM_Track_Editor::ACTION_MOVE );
theirs( $id, array( 'help' => 'Theirs again' ), 'Talk #2' )();
press( $arrow + array( 'wpcpm_help' => 'Typed help, and more', 'wpcpm_add_group' => 'wrapup' ) + $whole );
$again = drawn( page_of( $id, 'questions', 'project' ), WPCPM_Track_Editor::ACTION_ADD );
$whole = array( 'wpcpm_help' => 'Typed help, and more', 'wpcpm_group' => 'wrapup' ) + $whole;
unset( $again['_wpnonce'], $whole['_wpnonce'] );
ksort( $again );
ksort( $whole );
ck( 'the form with every box, after a Save whose question was gone, is there whole, on the page it was on', $again, $whole );

echo "\n=== What a refused Save gives back, and the other tabs ===\n";

$id      = a_site();
$other   = a_draft( 'Example other', 'Example other', 'example-other', array( 'hue' => 'blue' ) );
$says    = 'after you opened it.';
$first   = drawn( question_of( $id, 'Company ' ), WPCPM_Track_Editor::ACTION_SAVE );
$talk    = drawn( question_of( $id, 'Talk #2' ), WPCPM_Track_Editor::ACTION_SAVE );
$stored  = $talk;
$GLOBALS['meanwhile'] = theirs( $id, array( 'note' => 'Theirs' ), 'Company ' );
$to      = press( array( 'wpcpm_help' => 'Typed for the first' ) + $first );
$seen    = array();
foreach ( array( question_of( $id, 'Talk #2' ), page_of( $id, 'questions', 'project' ), page_of( $id, 'details' ), page_of( $other, 'details' ), DASH . '?wpcpm_view=tracks&wpcpm_track=' . $id, DASH . '?wpcpm_view=tracks', DASH . '?wpcpm_view=tracks&wpcpm_new=1' ) as $address ) {
	$html = open( $address );
	if ( has( $html, 'Typed for the first' ) || has( plain( $html ), $says ) ) { $seen[] = $address; }
}
$form = drawn( question_of( $id, 'Talk #2' ), WPCPM_Track_Editor::ACTION_SAVE );
ck( 'no page opened in another tab before it shows it: not another question, not the lists, not the details of this track or of another one', array( $seen, $form['wpcpm_label'], $form['wpcpm_help'] ?? '' ), array( array(), $stored['wpcpm_label'], $stored['wpcpm_help'] ?? '' ) );
$back = open( $to );
ck( 'and its own page still has it, once', array( form_of( $back, WPCPM_Track_Editor::ACTION_SAVE )['wpcpm_help'] ?? '', has( plain( $back ), $says ), has( open( $to ), 'Typed for the first' ) ), array( 'Typed for the first', true, false ) );
$first = drawn( question_of( $id, 'Company ' ), WPCPM_Track_Editor::ACTION_SAVE );
$talk  = drawn( question_of( $id, 'Talk #2' ), WPCPM_Track_Editor::ACTION_SAVE );
$GLOBALS['meanwhile'] = theirs( $id, array( 'note' => 'Theirs again' ), 'Company ' );
$to1   = press( array( 'wpcpm_help' => 'Typed for the first' ) + $first );
$GLOBALS['meanwhile'] = theirs( $id, array( 'note' => 'Theirs here too' ), 'Talk #2' );
$to2   = press( array( 'wpcpm_help' => 'Typed for the second' ) + $talk );
ck( 'two Saves refused in two tabs each give their own typing back', array( form_of( open( $to1 ), WPCPM_Track_Editor::ACTION_SAVE )['wpcpm_help'] ?? '', form_of( open( $to2 ), WPCPM_Track_Editor::ACTION_SAVE )['wpcpm_help'] ?? '' ), array( 'Typed for the first', 'Typed for the second' ) );
$form = drawn( page_of( $id, 'details' ), WPCPM_Track_Builder::ACTION_SAVE );
$GLOBALS['meanwhile'] = theirs( $id, array( 'hue' => 'green' ) );
$to   = press( array( 'wpcpm_label' => 'My name for it' ) + $form );
$else = drawn( page_of( $other, 'details' ), WPCPM_Track_Builder::ACTION_SAVE );
ck( 'the details of one track do not land in the form of another', array( $else['wpcpm_label'], form_of( open( $to ), WPCPM_Track_Builder::ACTION_SAVE )['wpcpm_label'] ), array( 'Example other', 'My name for it' ) );
$to  = press( array( 'wpcpm_column' => 'Talk #2', 'wpcpm_label' => 'Typed to add', 'wpcpm_type' => 'text' ) + drawn( page_of( $id, 'questions', 'project' ), WPCPM_Track_Editor::ACTION_ADD ) );
$elsewhere = drawn( page_of( $id, 'questions', 'wrapup' ), WPCPM_Track_Editor::ACTION_ADD );
ck( 'nor what was typed in one group\'s Add a question in another\'s', array( $elsewhere['wpcpm_label'], form_of( open( $to ), WPCPM_Track_Editor::ACTION_ADD )['wpcpm_label'] ), array( '', 'Typed to add' ) );
$form = drawn( question_of( $id, 'Company ' ), WPCPM_Track_Editor::ACTION_SAVE );
$GLOBALS['meanwhile'] = theirs( $id, array( 'note' => 'Theirs once more' ), 'Company ' );
$to   = press( array( 'wpcpm_help' => 'Typed long ago' ) + $form );
$aged = false;
foreach ( $GLOBALS['umeta'][5][ WPCPM_Flash::META ] as $channel => $kept ) {
	if ( is_array( $kept ) && isset( $kept['at'] ) ) { $GLOBALS['umeta'][5][ WPCPM_Flash::META ][ $channel ]['at'] -= 601; $aged = true; }
}
ck( 'and what a page never came for is not shown at a visit much later', array( $aged, has( open( $to ), 'Typed long ago' ) ), array( true, false ) );

echo "\n=== The course invitation link ===\n";

const OTHER_JOIN = 'https://learn.wordpress.org/example-join/?x=EXAMPLE-SECRET-88';
/** The forms of a track's link as they are drawn now: the box, then Remove when there is a link. */
function link_forms( $id ) { return forms_of( open( DASH . '?wpcpm_view=tracks&wpcpm_track=' . $id ), WPCPM_Track_Builder::ACTION_INVITE ); }
/** What a press leaves: the link kept, and which of the sentences its page says. */
function link_after( $id, $to ) {
	$says  = plain( open( $to ) );
	$words = array(
		'another'  => 'Nothing was changed: another course invitation link was saved for this track after you opened the page. That one is kept.',
		'gone'     => 'Nothing was changed: this track\'s course invitation link was removed after you opened the page. Paste the link again if the track needs one.',
		'updated'  => 'Nothing was changed: the site was updated while the page was open. Try again.',
		'removed'  => 'The course invitation link is removed.',
		'saved'    => 'The course invitation link is saved.',
	);
	return array( WPCPM_Track_Invites::for_post( $id ), array_keys( array_filter( $words, static function ( $sentence ) use ( $says ) { return has( $says, $sentence ); } ) ) );
}
$box   = WPCPM_Track_Invites::FIELD;
$mark  = 'wpcpm_invite_mark';
$id    = a_site();
$other = a_draft( 'Example other', 'Example Other', 'example-other' );
$none  = link_forms( $id );
WPCPM_Track_Invites::save( $id, JOIN );
WPCPM_Track_Invites::save( $other, JOIN );
$forms = link_forms( $id );
$marks = array( $none[0][ $mark ] ?? '', $forms[0][ $mark ] ?? '', link_forms( $other )[0][ $mark ] ?? '' );
ck( 'each form says which link it was drawn from, by a keyed mark that is no part of it and another one for each track', array( count( $none ), array_column( $forms, $mark ) === array( $marks[1], $marks[1] ), count( array_unique( $marks ) ), in_array( '', $marks, true ), in_array( $marks[1], array( md5( JOIN ), sha1( JOIN ), hash( 'sha256', JOIN ) ), true ), has( JOIN, $marks[1] ) ), array( 1, true, 3, false, false, false ) );

$asked = press( $forms[1] );
WPCPM_Track_Invites::save( $id, OTHER_JOIN );
ck( 'a link replaced while Remove was asking its question is not removed by the yes', link_after( $id, press( form_of( $asked, WPCPM_Track_Builder::ACTION_INVITE ) ) ), array( OTHER_JOIN, array( 'another' ) ) );
ck( 'and Remove from an older page does not even ask', link_after( $id, press( $forms[1] ) ), array( OTHER_JOIN, array( 'another' ) ) );
ck( 'nor is it replaced from one', link_after( $id, press( array( $box => JOIN ) + $forms[0] ) ), array( OTHER_JOIN, array( 'another' ) ) );
ck( 'nor from a page that was drawn before there was one', link_after( $id, press( array( $box => JOIN ) + $none[0] ) ), array( OTHER_JOIN, array( 'another' ) ) );
$forms = link_forms( $id );
WPCPM_Track_Invites::save( $id, '' );
ck( 'a link somebody removed is not put back from an older page', link_after( $id, press( array( $box => JOIN ) + $forms[0] ) ), array( '', array( 'gone' ) ) );
ck( 'and a second Remove says that it is gone', link_after( $id, press( YES + $forms[1] ) ), array( '', array( 'gone' ) ) );

WPCPM_Track_Invites::save( $id, JOIN );
$forms = link_forms( $id );
$GLOBALS['meanwhile_link'] = static function () use ( $id ) { update_option( WPCPM_Track_Invites::OPTION, array( $id => OTHER_JOIN ) ); };
ck( 'the mark is compared under the link\'s own lock: one saved in the moment before it stays', link_after( $id, press( YES + $forms[1] ) ), array( OTHER_JOIN, array( 'another' ) ) );

$forms = link_forms( $id );
WPCPM_Track_Invites::save( $other, '' );
ck( 'another track\'s link is no change of this one, and the page as it is now replaces it', link_after( $id, press( array( $box => JOIN ) + $forms[0] ) ), array( JOIN, array( 'saved' ) ) );
ck( 'and removes it', link_after( $id, press( YES + link_forms( $id )[1] ) ), array( '', array( 'removed' ) ) );

WPCPM_Track_Invites::save( $id, JOIN );
$old = array_map( static function ( $form ) use ( $mark ) { unset( $form[ $mark ] ); return $form; }, link_forms( $id ) );
ck( 'a form from before the update changes nothing: not Remove', link_after( $id, press( YES + $old[1] ) ), array( JOIN, array( 'updated' ) ) );
ck( 'not a link in its box', link_after( $id, press( array( $box => OTHER_JOIN ) + $old[0] ) ), array( JOIN, array( 'updated' ) ) );
unset( $old[0]['wpcpm_invite_front'] );
ck( 'and not a box that held the link and was emptied', link_after( $id, press( $old[0] ) ), array( JOIN, array( 'updated' ) ) );

echo "\n=== Who can choose the track ===\n";

/** The form of the choice as it is drawn now, and what a press leaves: the choice kept and what its page says. */
function choice_form( $id ) { return drawn( DASH . '?wpcpm_view=tracks&wpcpm_track=' . $id, WPCPM_Track_Builder::ACTION_CHOICE ); }
function choice_after( $id, array $form ) {
	$to = press( $form );
	return array( WPCPM_Track_Choice::of( $id ), sentence( said_on( open( $to ) ) ) );
}
$id    = a_site();
$other = a_draft( 'Example other', 'Example Other', 'example-other' );
$older = 'Nothing was changed: another Administrator changed this after you opened the page. Check it and save again.';
$form  = choice_form( $id );
press( array( WPCPM_Track_Choice::FIELD => 'ticked' ) + form_of( open( DASH . '?wpcpm_view=tracks&wpcpm_track=' . $id, 6 ), WPCPM_Track_Builder::ACTION_CHOICE ), 6 );
ck( 'a Save from a page drawn before somebody else\'s choice does not take theirs back', choice_after( $id, $form ), array( 'ticked', $older ) );
ck( 'the same choice made twice is saved once, with one line of History', array( choice_after( $id, array( WPCPM_Track_Choice::FIELD => 'ticked' ) + $form ), count( array_keys( array_column( WPCPM_Track_Store::log_entries( $id ), 'did' ), 'choice_ticked', true ) ) ), array( array( 'ticked', 'Nothing was changed: this is saved already.' ), 1 ) );
$form = choice_form( $id );
$GLOBALS['meanwhile'] = static function () use ( $other ) { update_option( WPCPM_Track_Choice::OPTION, array_merge( (array) get_option( WPCPM_Track_Choice::OPTION, array() ), array( $other ) ) ); };
ck( 'and one for another track, saved at the same moment, stays', array( choice_after( $id, array( WPCPM_Track_Choice::FIELD => 'every' ) + $form )[0], WPCPM_Track_Choice::of( $other ) ), array( 'every', 'ticked' ) );
$form = array( WPCPM_Track_Choice::FIELD => 'ticked' ) + choice_form( $id );
$lock = WPCPM_Lock::take( WPCPM_Track_Choice::LOCK, 15 );
ck( 'while another track\'s choice is being written, the Save changes nothing and says to try again', choice_after( $id, $form ), array( 'every', 'Nothing was changed: another Administrator is saving a choice right now. Press the button again.' ) );
WPCPM_Lock::release( WPCPM_Track_Choice::LOCK, $lock );
$lock = WPCPM_Lock::take( WPCPM_Track_Turn::PREFIX . $id, 60 );
ck( 'nor does it while somebody else is saving the track', choice_after( $id, $form ), array( 'every', WPCPM_Track_Turn::busy() ) );
WPCPM_Lock::release( WPCPM_Track_Turn::PREFIX . $id, $lock );
ck( 'and both locks are given back after a Save', array( choice_after( $id, $form )[0], isset( $GLOBALS['opts'][ WPCPM_Track_Choice::LOCK ] ), isset( $GLOBALS['opts'][ WPCPM_Track_Turn::PREFIX . $id ] ) ), array( 'ticked', false, false ) );

printf( "\n%s (%d checks)\n", 0 === $fails ? 'ALL PASS' : $fails . ' FAILED', $total );
exit( 0 === $fails ? 0 : 1 );
