<?php
/**
 * What was live once, and what is live now, decide what the Track Builder's presses may do: a name whose answers were kept
 * from institutions, a track without a question, a live copy that cannot be read, a page drawn before somebody published or
 * took the track off, and what Publish says of a question that changes its heading (bin/stubs/tracks-world.php).
 *
 * Run from the plugin root:  php bin/test-track-once-live.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/temp-dir.php';
require_once __DIR__ . '/stubs/tracks-world.php';

/** A press that asks first, with the yes given in the browser. */
const YES = array( 'wpcpm_confirmed' => '1' );
/** The box that keeps a question from institutions. */
const HIDES = 'Hidden from institutions';

/** The pages of a track, and one question's. */
function page_of( $id, $page, $group = '' ) { return DASH . '?wpcpm_view=tracks&wpcpm_track=' . $id . '&wpcpm_track_page=' . $page . ( '' === $group ? '' : '&wpcpm_group=' . $group ); }
function question_of( $id, $column ) { return DASH . '?wpcpm_view=tracks&wpcpm_track=' . $id . '&wpcpm_question=' . rawurlencode( $column ); }
/** The first form of an action on a page, as it is drawn now. */
function drawn( $address, $action ) { return form_of( open( $address ), $action ); }
/** A question of one line, with what is said of it over that. */
function asks( $label, array $more = array() ) { return $more + array( 'type' => 'text', 'label' => $label, 'group' => 'project' ); }
/** A track of the site's own with these questions, live. */
function live_track( array $questions, $key = 'example-one' ) {
	$id = a_draft( 'Example ' . $key, 'Example ' . $key, $key, array( 'hue' => 'blue', 'questions' => $questions ) );
	WPCPM_Track_Store::publish( $id );
	return $id;
}
/** Save a track's draft with these questions, as presses on its pages would. */
function draft_with( $id, array $questions ) { WPCPM_Track_Store::save( $id, array( 'questions' => $questions ) + WPCPM_Track_Store::get( $id ) ); }
/** Add a question with the form of the page Questions, and what its boxes are then. */
function add( $id, $column, array $more = array() ) {
	return press( $more + array( 'wpcpm_label' => 'Asked again', 'wpcpm_type' => 'text', 'wpcpm_column' => $column ) + drawn( page_of( $id, 'questions', 'project' ), WPCPM_Track_Editor::ACTION_ADD ) );
}
/** A track's draft question; null when there is none. */
function asked( $id, $column ) { return WPCPM_Track_Store::get( $id )['questions'][ $column ] ?? null; }

const HIDDEN_ONCE = 'Answers students gave to an earlier question are kept under this name, and institutions are not to read them. Tick "Hidden from institutions", or choose another name.';

echo "\n=== A name whose answers were kept from institutions ===\n";

fresh_site();
$id = live_track( array( 'Plans' => asks( 'Your plans', array( 'hide_from_institution' => true ) ), 'Shown' => asks( 'Shown to all' ), 'Mail' => asks( 'An address', array( 'type' => 'email' ) ), 'Stays' => asks( 'Stays' ) ) );
draft_with( $id, array( 'Stays' => asks( 'Stays' ) ) );
$early = open( add( $id, 'Plans' ) );
ck( 'removed and not published yet: it comes back as the live site has it, hidden from institutions with nothing to tick', array( asked( $id, 'Plans' )['label'] ?? '', asked( $id, 'Plans' )['hide_from_institution'] ?? false, has( plain( $early ), HIDDEN_ONCE ) ), array( 'Asked again', true, false ) );
draft_with( $id, array( 'Stays' => asks( 'Stays' ) ) );
WPCPM_Track_Store::publish( $id );
$to   = add( $id, 'Plans' );
$back = open( $to );
$form = form_of( $back, WPCPM_Track_Editor::ACTION_ADD );
ck( 'once the track was published without it, the name is refused to a question institutions would read, and it says why', array( asked( $id, 'Plans' ), has( plain( $back ), HIDDEN_ONCE ) ), array( null, true ) );
ck( 'the form that comes back has the tick, with what was typed', array( $form['wpcpm_label'] ?? '', $form['wpcpm_column'] ?? '', isset( $form['wpcpm_hide_from_institution'] ), has( $back, 'name="wpcpm_hide_from_institution"' ) ), array( 'Asked again', 'Plans', false, true ) );
press( array( 'wpcpm_hide_from_institution' => '1' ) + $form );
ck( 'with the tick it is added', array( asked( $id, 'Plans' )['label'] ?? '', asked( $id, 'Plans' )['hide_from_institution'] ?? false ), array( 'Asked again', true ) );
$form = drawn( question_of( $id, 'Plans' ), WPCPM_Track_Editor::ACTION_SAVE );
unset( $form['wpcpm_hide_from_institution'] );
$back = open( press( $form ) );
ck( 'and the tick cannot be taken off again before it is live: the box says why', array( asked( $id, 'Plans' )['hide_from_institution'] ?? false, has( plain( $back ), HIDDEN_ONCE ) ), array( true, true ) );
draft_with( $id, array( 'Stays' => asks( 'Stays' ), 'Fresh' => asks( 'Fresh' ) ) );
$back = open( press( array( 'wpcpm_column' => 'Plans' ) + drawn( question_of( $id, 'Fresh' ), WPCPM_Track_Editor::ACTION_SAVE ) ) );
ck( 'a question that is not live is not renamed to it either', array( asked( $id, 'Plans' ), isset( WPCPM_Track_Store::get( $id )['questions']['Fresh'] ), has( plain( $back ), HIDDEN_ONCE ) ), array( null, true, true ) );
add( $id, 'Shown' );
ck( 'a name institutions could read is free for a question they read', asked( $id, 'Shown' )['label'] ?? '', 'Asked again' );
add( $id, 'Mail', array( 'wpcpm_type' => 'email' ) );
ck( 'and an email address, which institutions never read, for another one', asked( $id, 'Mail' )['type'] ?? '', 'email' );

fresh_site();
$id   = live_track( array( 'Plans' => asks( 'Your plans', array( 'hide_from_institution' => true ) ) ) );
$form = drawn( question_of( $id, 'Plans' ), WPCPM_Track_Editor::ACTION_SAVE );
unset( $form['wpcpm_hide_from_institution'] );
press( $form );
ck( 'a live question is still shown to institutions by taking its tick off, as before', asked( $id, 'Plans' )['hide_from_institution'] ?? false, false );

fresh_site();
$id = live_track( array( 'Plans' => asks( 'Your plans' ), 'It\'s "quoted"' => asks( 'Quoted' ), 'Stays' => asks( 'Stays' ) ) );
draft_with( $id, array( 'Stays' => asks( 'Stays' ) ) );
$GLOBALS['pmeta'][ $id ][ WPCPM_Track_Store::META_PUBLISHED ] = substr( $GLOBALS['pmeta'][ $id ][ WPCPM_Track_Store::META_PUBLISHED ], 0, -2 );
WPCPM_Tracks::flush();
$unread = WPCPM_Track_Store::published( $id );
add( $id, 'Plans' );
add( $id, 'It\'s "quoted"' );
add( $id, 'Never there' );
ck( 'when the live copy cannot be read, every name that stands in it is taken as one institutions are not to read', array( $unread, asked( $id, 'Plans' ), asked( $id, 'It\'s "quoted"' ), asked( $id, 'Never there' )['label'] ?? '' ), array( null, null, null, 'Asked again' ) );
WPCPM_Track_Store::publish( $id );
add( $id, 'Plans' );
ck( 'and still after a readable copy took its place', array( is_array( WPCPM_Track_Store::published( $id ) ), asked( $id, 'Plans' ) ), array( true, null ) );

echo "\n=== A track without a question, and a live copy that cannot be read ===\n";

fresh_site();
$id    = a_draft( 'Example empty', 'Example empty', 'example-empty', array( 'hue' => 'blue' ) );
$empty = open( page_of( $id, 'publish' ) );
$said  = 'This track has no question yet. Add one first.';
ck( 'a track without a question is not offered for publishing: the page says why, with the way to its questions', array( has( plain( $empty ), $said ), form_of( $empty, WPCPM_Track_Builder::ACTION_PUBLISH ), has( $empty, 'wpcpm_track_page=questions' ) ), array( true, array(), true ) );
$id = live_track( array( 'Stays' => asks( 'Stays' ) ), 'example-two' );
draft_with( $id, array( 'Stays' => asks( 'Now stays' ) ) );
$form = YES + drawn( page_of( $id, 'publish' ), WPCPM_Track_Builder::ACTION_PUBLISH );
draft_with( $id, array() );
$form[ WPCPM_Track_Builder::FIELD_REVISION ] = WPCPM_Track_Store::revision( $id );
$back = open( press( $form ) );
WPCPM_Track_Store::compile();
ck( 'a press for one is refused, and the track that is live stays as it is', array( has( plain( $back ), $said ), array_keys( WPCPM_Track_Store::published( $id )['questions'] ), isset( WPCPM_Tracks::rows()['Example example-two'] ), WPCPM_Track_Store::left_out( $id ) ), array( true, array( 'Stays' ), true, false ) );

fresh_site();
$id = live_track( array( 'Stays' => asks( 'Stays' ) ) );
$GLOBALS['pmeta'][ $id ][ WPCPM_Track_Store::META_PUBLISHED ] = '{"cut';
WPCPM_Track_Store::compile();
$pages = array();
foreach ( array( 'overview', 'details', 'questions', 'preview', 'publish', 'history' ) as $page ) {
	try { $pages[ $page ] = has( open( page_of( $id, $page ) ), '</html>' ) || has( open( page_of( $id, $page ) ), 'Example example-one' ); } catch ( Throwable $e ) { ob_get_length() && ob_end_clean(); $pages[ $page ] = $e->getMessage(); }
}
ck( 'every page of a track whose live copy cannot be read opens', array( WPCPM_Track_Store::left_out( $id ), $pages ), array( true, array_fill_keys( array( 'overview', 'details', 'questions', 'preview', 'publish', 'history' ), true ) ) );
$page = 'publish' === $page || true !== $pages['publish'] ? '' : open( page_of( $id, 'publish' ) );
ck( 'its page Publish says that it is not live and that no list of changes can be made, and has the button', array( has( plain( $page ), 'This track is not on the live site: the site left it out' ), has( plain( $page ), 'The copy that was live cannot be read, so what changed since cannot be listed.' ), has( plain( $page ), 'Track welcome: Example example-one, to the student' ) ), array( true, true, true ) );
press( YES + form_of( $page, WPCPM_Track_Builder::ACTION_PUBLISH ) );
ck( 'and the button puts it back', array( WPCPM_Track_Store::left_out( $id ), array_keys( (array) ( WPCPM_Track_Store::published( $id )['questions'] ?? array() ) ), isset( WPCPM_Tracks::rows()['Example example-one'] ) ), array( false, array( 'Stays' ), true ) );

echo "\n=== Published, or taken off, after the page was drawn ===\n";

/** Everything a press could change of a track. */
function kept_of( $id ) { return array( get_post_status( $id ), $GLOBALS['pmeta'][ $id ] ); }
/** A live track with a change waiting. */
function with_a_change() {
	fresh_site();
	$id = live_track( array( 'Stays' => asks( 'Stays' ), 'Goes' => asks( 'Goes' ) ) );
	draft_with( $id, array( 'Stays' => asks( 'Now stays' ), 'Goes' => asks( 'Goes' ) ) );
	return $id;
}
$off_since   = 'Nothing was published: this track was taken off the live site after you opened this page. Read what publishing it does now, then publish.';
$publish     = static function ( $id ) { return YES + drawn( page_of( $id, 'publish' ), WPCPM_Track_Builder::ACTION_PUBLISH ); };
$id          = with_a_change();
$form        = $publish( $id );
WPCPM_Track_Store::publish( $id, 6 );
WPCPM_Track_Store::unpublish( $id, 6 );
$before      = kept_of( $id );
$back        = open( press( $form ) );
ck( 'a track somebody published and took off since is not put back by a button from before: it says so, and the page shows it as it is now', array( kept_of( $id ) === $before, has( plain( $back ), $off_since ), has( plain( $back ), 'Nothing has changed since this track was last live.' ) ), array( true, true, true ) );
press( $publish( $id ) );
ck( 'and the button of that page publishes it', WPCPM_Track_Store::state( $id ), 'published' );
$id     = with_a_change();
$form   = $publish( $id );
WPCPM_Track_Store::publish( $id, 6 );
$before = kept_of( $id );
ck( 'one somebody published since, with the same draft, is live already: said so, and nothing is written', array( has( plain( open( press( $form ) ) ), 'The track is live.' ), kept_of( $id ) === $before ), array( true, true ) );
$id     = with_a_change();
$form   = $publish( $id );
$GLOBALS['meanwhile'] = static function () use ( $id ) { WPCPM_Track_Store::unpublish( $id, 6 ); };
$back   = open( press( $form ) );
ck( 'the same when it was taken off in the moment before the press got its turn', array( WPCPM_Track_Store::state( $id ), has( plain( $back ), $off_since ), turns() ), array( 'draft', true, array() ) );
$id     = with_a_change();
$form   = $publish( $id );
unset( $form[ WPCPM_Track_Builder::FIELD_LIVE ] );
$back   = open( press( $form ) );
ck( 'a page from before the update, which does not know what was live, is asked to read it again', array( WPCPM_Track_Store::state( $id ), has( plain( $back ), 'Nothing was published: the site was updated while the page was open.' ) ), array( 'changed', true ) );

$gone    = 'Nothing was removed: the track was published, or taken off the live site, after you opened this page.';
$remove  = static function ( $id ) { return YES + drawn( question_of( $id, 'Goes' ), WPCPM_Track_Editor::ACTION_REMOVE ); };
$id      = with_a_change();
$form    = $remove( $id );
$then    = plain( open( question_of( $id, 'Goes' ) ) );
WPCPM_Track_Store::unpublish( $id, 6 );
$back    = plain( open( press( $form ) ) );
ck( 'Remove from a page drawn while the track was live is refused once it is off, and the page says what is so now', array( null !== asked( $id, 'Goes' ), has( $back, $gone ), has( $then, 'Students stop seeing it when you next publish.' ), has( $back, 'Students stop seeing it when you next publish.' ), has( $back, 'This track is not on the live site, so no student sees it now.' ) ), array( true, true, true, false, true ) );
press( $remove( $id ) );
ck( 'and from that page it is removed', asked( $id, 'Goes' ), null );
$id      = with_a_change();
$form    = $remove( $id );
WPCPM_Track_Store::publish( $id, 6 );
ck( 'the same once it was published again', array( has( plain( open( press( $form ) ) ), $gone ), null !== asked( $id, 'Goes' ) ), array( true, true ) );

echo "\n=== The command line's certificate rule ===\n";

$rules_of = static function ( $id ) { return array( WPCPM_Track_Store::get( $id )['certificate'] ?? null, WPCPM_Track_Store::published( $id )['certificate'] ?? null ); };
$rule     = array( 'questions' => array( 'Stays' ) );
foreach ( array( 'write' => array( null, $rule ), 'remove' => array( $rule, null ) ) as $does => list( $had, $has ) ) {
	$id = with_a_change();
	if ( null !== $had ) {
		WPCPM_Track_Store::write_certificate( 'example-one', $had );
	}
	$run      = static function () use ( $does, $rule ) { return 'write' === $does ? WPCPM_Track_Store::write_certificate( 'example-one', $rule ) : WPCPM_Track_Store::remove_certificate( 'example-one' ); };
	$details  = drawn( page_of( $id, 'details' ), WPCPM_Track_Builder::ACTION_SAVE );
	$publish1 = $publish( $id );
	$question = drawn( question_of( $id, 'Goes' ), WPCPM_Track_Editor::ACTION_SAVE );
	$run();
	$before = kept_of( $id );
	$saved  = plain( open( press( $details ) ) );
	$live   = plain( open( press( $publish1 ) ) );
	ck( "a rule it has just ($does): a Save and a Publish drawn before it are refused and write no older one back", array( $rules_of( $id ), kept_of( $id ) === $before, has( $saved, 'saved this track at' ), has( $live, 'Nothing was published: this track was saved after you opened this page.' ) ), array( array( $has, $has ), true, true, true ) );
	press( array( 'wpcpm_label' => 'Goes on' ) + $question );
	ck( "and a Save of one question keeps it ($does)", array( $rules_of( $id ), asked( $id, 'Goes' )['label'] ), array( array( $has, $has ), 'Goes on' ) );
	$before = kept_of( $id );
	$WPCPM_dry = 'write' === $does ? WPCPM_Track_Store::write_certificate( 'example-one', array( 'questions' => array( 'Goes' ) ), true ) : WPCPM_Track_Store::remove_certificate( 'example-one', true );
	ck( "nothing written, no new revision: a dry run, and the same again ($does)", array( kept_of( $id ) === $before, $run()['outcome'], kept_of( $id ) === $before, turns() ), array( true, 'write' === $does ? 'same' : 'none', true, array() ) );
	'write' === $does ? WPCPM_Track_Store::remove_certificate( 'example-one' ) : WPCPM_Track_Store::write_certificate( 'example-one', $rule );
	$before = kept_of( $id );
	$token  = WPCPM_Lock::take( WPCPM_Track_Turn::PREFIX . $id, 60 );
	$said   = $run();
	WPCPM_Lock::release( WPCPM_Track_Turn::PREFIX . $id, (string) $token );
	ck( "while somebody saves the track it says so and writes nothing ($does)", array( is_wp_error( $said ) ? $said->get_error_message() : $said, kept_of( $id ) === $before ), array( 'Nothing was changed: somebody else is saving this track right now. Run the command again.', true ) );
}

echo "\n=== The first question under a heading, moved or removed ===\n";

/** The changes the page Publish lists, as plain words. */
function changes_of( $id ) { return items_in( element( element( open( page_of( $id, 'publish' ) ), '<section class="wpcpm-ui-fold-card wpcpm-ui-card" id="wpcpm-track-pending"' ), '<ul class="wpcpm-ui-checklist"' ) ); }
$courses = 'Complete one of the following courses';
$before  = 'Enter your final grade, 0 to 100';
$first   = 'Beginner WordPress User - final grade';
$second  = 'Intermediate WordPress User - final grade';
fresh_site();
$id     = track( 'dev' );
$proofs = WPCPM_Student_Report_Form::proof_runs( WPCPM_Track_Definition::compile_fields( WPCPM_Track_Store::get( $id ) ), true );
press( array( 'wpcpm_question' => $first, 'wpcpm_direction' => 'down' ) + drawn( page_of( $id, 'questions', 'onboarding' ), WPCPM_Track_Editor::ACTION_MOVE ) );
$rest = array_slice( array_keys( WPCPM_Track_Store::get( $id )['questions'] ), 0, 11 );
ck( 'an arrow moves it with its heading, as before', array( array_slice( $rest, -3 ), WPCPM_Track_Store::get( $id )['questions'][ $first ]['lead'] ), array( array( $second, $first, 'Advance WordPress User - final grade' ), $courses ) );
$second = '"Intermediate WordPress User"';
$others = $second . ', "Advanced WordPress User", "Developer Basics: modules you completed", "Developer Basics: optional modules you took"';
ck( 'and Publish names the question that would stand under the heading before, and no longer count where one answer is enough', changes_of( $id ), array( '"Beginner WordPress User" Moved after ' . $second . '.', 'Under "' . $before . '" instead of "' . $courses . '": ' . $second, 'No longer counts where one answer is enough, under "' . $courses . '": ' . $second ) );
press( YES + drawn( question_of( $id, $first ), WPCPM_Track_Editor::ACTION_REMOVE ) );
$lines = changes_of( $id );
ck( 'removed, it leaves every question it stood over to the heading before: each is named', array( $lines[0], array_slice( $lines, -2 ) ), array( 'Removed: "Beginner WordPress User"', array( 'Under "' . $before . '" instead of "' . $courses . '": ' . $others, 'No longer counts where one answer is enough, under "' . $courses . '": ' . $others ) ) );
ck( 'the student\'s form is what it was until then', WPCPM_Student_Report_Form::proof_runs( WPCPM_Track_Definition::compile_fields( WPCPM_Track_Store::published( $id ) ), true ), $proofs );

/** What Publish says of a live track of these questions once they are those. */
$says = static function ( array $was, array $is ) {
	fresh_site();
	$id = live_track( $was );
	draft_with( $id, $is );
	return changes_of( $id );
};
$a = asks( 'A', array( 'lead' => 'Courses', 'one_answer' => true ) );
$b = asks( 'B' );
$x = asks( 'X', array( 'subgroup' => 'Talks', 'one_answer' => true ) );
$y = asks( 'Y' );
ck( 'a question moved into a group of its own kind counts there now', $says( compact( 'a', 'b', 'x', 'y' ), compact( 'a', 'x', 'b', 'y' ) ), array( '"B" Moved after "X".', 'Under "Talks" instead of "Courses": "B"', 'Counts where one answer is enough, under "Talks": "B"', 'No longer counts where one answer is enough, under "Courses": "B"' ) );
ck( 'under no heading before, or after', array( $says( compact( 'y', 'a', 'b' ), compact( 'a', 'y', 'b' ) ), $says( compact( 'a', 'b' ), compact( 'b', 'a' ) ) ), array( array( '"Y" Moved after "A".', 'Under "Courses" instead of no heading: "Y"', 'Counts where one answer is enough, under "Courses": "Y"' ), array( '"A" Moved after "B".', 'Under no heading instead of "Courses": "B"', 'No longer counts where one answer is enough, under "Courses": "B"' ) ) );
ck( 'a heading in other words is one line for all of its questions, and the same rule', $says( compact( 'a', 'b' ), array( 'a' => array( 'lead' => 'Your courses' ) + $a, 'b' => $b ) ), array( '"A" Heading above it Before: "Courses" After: "Your courses"', 'Under "Your courses" instead of "Courses": "A", "B"' ) );
ck( 'the rule ticked or not on the heading\'s question is said of the questions under it', array( $says( compact( 'a', 'b' ), array( 'a' => array_diff_key( $a, array( 'one_answer' => 1 ) ), 'b' => $b ) )[1] ?? '', $says( array( 'a' => array_diff_key( $a, array( 'one_answer' => 1 ) ), 'b' => $b ), compact( 'a', 'b' ) )[1] ?? '' ), array( 'No longer counts where one answer is enough, under "Courses": "A", "B"', 'Counts where one answer is enough, under "Courses": "A", "B"' ) );
ck( 'two headings in the same words are still two', $says( array( 'a' => $a, 'b' => $b, 'x' => array( 'lead' => 'Courses' ) + $a, 'y' => $y ), array( 'a' => $a, 'x' => array( 'lead' => 'Courses' ) + $a, 'b' => $b, 'y' => $y ) ), array( '"B" Moved after "A" under "Courses" (2 of 2).', 'Under another "Courses": "B"' ) );
ck( 'a heading handed to the next question with its first one gone changes nothing for the others', $says( compact( 'a', 'b', 'y' ), array( 'b' => $a, 'y' => $y ) ), array( 'Removed: "A"', '"A" Question Before: "B" After: "A" Heading above it Added: "Courses" One answer is enough now for the questions under its heading.' ) );
ck( 'and a move that changes no heading says none', $says( compact( 'a', 'b', 'y' ), compact( 'a', 'y', 'b' ) ), array( '"B" Moved after "Y".' ) );
ck( 'a heading is read as text on the page', has( ( static function () use ( $a, $b ) { fresh_site(); $id = live_track( array( 'a' => $a, 'b' => $b ) ); draft_with( $id, array( 'a' => array( 'lead' => 'Your <b>courses</b> & "more"' ) + $a, 'b' => $b ) ); return open( page_of( $id, 'publish' ) ); } )(), 'Under &quot;Your &lt;b&gt;courses&lt;/b&gt; &amp; &quot;more&quot;&quot; instead of' ), true );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
