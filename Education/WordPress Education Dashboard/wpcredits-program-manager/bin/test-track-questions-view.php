<?php
/**
 * A track's questions on the Administrator Dashboard's Track Builder: the four groups, a group's rows, the arrows, Add a
 * question, and one question's page, on the plugin's own store, handlers and request classes (bin/stubs/tracks-world.php).
 *
 * The first section stands before any drawing: every question of the four original tracks, and of a track that holds every
 * property on columns with odd names, is found on its group's page and by its own address, and saving it as it was drawn
 * changes nothing of what is stored.
 *
 * Run from the plugin root:  php bin/test-track-questions-view.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/temp-dir.php';
require_once __DIR__ . '/stubs/tracks-world.php';

const T = DASH . '?wpcpm_view=tracks';

/** The address of a group of a track's questions, and of one question. */
function group_page( $id, $group ) { return T . '&wpcpm_track=' . $id . '&wpcpm_track_page=questions&wpcpm_group=' . $group; }
function question_page( $id, $column ) { return T . '&wpcpm_track=' . $id . '&wpcpm_question=' . rawurlencode( $column ); }
/** The four original tracks and the one with every property, on a site of their own, by key. */
function five_tracks() {
	fresh_site();
	$ids = array();
	foreach ( array( '150h', '50h', 'dev', 'design' ) as $key ) { $ids[ $key ] = track( $key ); }
	return $ids + array( 'every' => every_property() );
}
/** A track's questions of one group, as they are stored. */
function of_group( $id, $group ) { return array_filter( WPCPM_Track_Store::get( $id )['questions'], static function ( $spec ) use ( $group ) { return $group === $spec['group']; } ); }
/** The columns of a page's rows, in the order drawn. */
function columns_on( $html ) { return array_map( static function ( $row ) { return $row['attrs']['data-wpcpm-column'] ?? ''; }, classed( tree( $html ), 'wpcpm-question' ) ); }
/** The row of one column, as its words. */
function row_words( $html, $column ) {
	foreach ( classed( tree( $html ), 'wpcpm-question' ) as $row ) { if ( $column === ( $row['attrs']['data-wpcpm-column'] ?? '' ) ) { return trim( preg_replace( '/\s+/u', ' ', implode( ' ', array_column( $row['children'], 'text' ) ) ) ); } }
	return '';
}

echo "\n=== Every question is on its group's page ===\n";

$ids = five_tracks();
learn_answers();
$before = stored();
$wrong  = array();
$lost   = array();
foreach ( $ids as $key => $id ) {
	foreach ( WPCPM_Track_Definition::GROUPS as $group ) {
		$html = open( group_page( $id, $group ) );
		if ( columns_on( $html ) !== array_map( 'strval', array_keys( of_group( $id, $group ) ) ) ) { $wrong[] = "$key $group"; }
		foreach ( classed( tree( $html ), 'wpcpm-question' ) as $row ) {
			$column = $row['attrs']['data-wpcpm-column'];
			$edit   = '';
			foreach ( classed( $row, 'wpcpm-btn--quiet' ) as $button ) { $edit = $button['attrs']['href'] ?? $edit; }
			if ( html_entity_decode( $edit ) !== question_page( $id, $column ) || 'wpcpm-question-' . md5( $column ) !== ( $row['attrs']['id'] ?? '' ) || $group !== ( $row['attrs']['data-wpcpm-group'] ?? '' ) ) { $lost[] = $column; }
		}
	}
}
ck( 'each group of each track shows its own questions, all of them, in the order they are kept in', $wrong, array() );
ck( 'each row carries the id, the column and the group the script reads, and Edit leads to that question, letter for letter', $lost, array() );
ck( 'and opening them stores nothing', stored() === $before, true );

echo "\n=== A group ===\n";

$id    = $ids['every'];
$html  = open( group_page( $id, 'onboarding' ) );
$items = array();
foreach ( classed( tree( $html ), 'wpcpm-ui-filter__item' ) as $item ) { $items[] = array( preg_replace( '/\s+/', ' ', $item['text'] ), $item['attrs']['href'] ?? '', isset( $item['attrs']['aria-current'] ) ); }
ck( 'the four groups are links with their counts, the one shown marked', $items, array( array( 'Total hours 1', group_page( $id, 'hours' ), false ), array( 'Onboarding 4', group_page( $id, 'onboarding' ), true ), array( 'Project 4', group_page( $id, 'project' ), false ), array( 'Wrap-up 4', group_page( $id, 'wrapup' ), false ) ) );
ck( 'an address that names no group, or none there is, opens Onboarding', array( columns_on( open( T . '&wpcpm_track=' . $id . '&wpcpm_track_page=questions' ) ), columns_on( open( group_page( $id, 'nothing' ) ) ) ), array( columns_on( $html ), columns_on( $html ) ) );
ck( 'a row reads the question\'s words, its control and its tags, then the arrows and Edit', row_words( $html, 'Talk #2' ), 'Question 3: what\'s "this" & that? Web address Required ↑ ↓ Edit Question 3: what\'s "this" & that?' );
ck( 'Shared stands where another track asks on the same column, and names it to who points at it', array( has( row_words( open( group_page( $ids['150h'], 'onboarding' ) ), array_keys( of_group( $ids['150h'], 'onboarding' ) )[0] ), 'Shared' ), 1 === preg_match( '#title="Shared with [^"]*50#', open( group_page( $ids['150h'], 'onboarding' ) ) ) ), array( true, true ) );
$sharing = array();
foreach ( array( '150h', 'design', 'every' ) as $key ) {
	foreach ( WPCPM_Track_Definition::GROUPS as $group ) {
		$page = open( group_page( $ids[ $key ], $group ) );
		$tags = substr_count( $page, '>Shared</span>' );
		if ( ( $tags > 0 ? 1 : 0 ) !== substr_count( plain( $page ), 'Shared: other tracks ask this question too.' ) || has( plain( $page ), 'Fixed' ) ) { $sharing[] = "$key $group"; }
	}
}
ck( 'one sentence over the rows says what Shared means, where a row has it, and no row says Fixed', $sharing, array() );
$draft = a_draft( 'Example draft', 'Example Status', 'example-key' );
ck( 'a group with no question says so, and has the form that adds one', array( has( plain( open( group_page( $draft, 'project' ) ) ), 'No questions in this group.' ), count( forms_of( open( group_page( $draft, 'project' ) ), WPCPM_Track_Editor::ACTION_ADD ) ) ), array( true, 1 ) );
$to_form = static function ( $markup ) { return array( 1 === preg_match( '#class="wpcpm-ui-list-head__count">([^<]*)<#', $markup, $count ) ? $count[1] : '', links_in( $markup )['Add a question'] ?? '' ); };
ck( 'over the rows stands how many the group has, with the link to the form that adds one; none where there is no form', array( $to_form( $html ), $to_form( open( group_page( $draft, 'project' ) ) ), $to_form( open( group_page( $id, 'hours' ) ) ) ), array( array( '4 questions', '#wpcpm-questions-add-onboarding' ), array( '0 questions', '#wpcpm-questions-add-project' ), array( '1 question', '' ) ) );
ck( 'the Questions link is the current one of the track\'s pages', 1 === preg_match( '#<a href="[^"]*wpcpm_track_page=questions[^"]*" aria-current="page"#', $html ), true );

echo "\n=== The arrows ===\n";

$columns = columns_on( $html );
$movers  = forms_of( $html, WPCPM_Track_Editor::ACTION_MOVE );
$was     = WPCPM_Track_Store::get( $id );
$to      = press( ( $movers[1] ?? array() ) + array( 'wpcpm_direction' => 'up' ) );
$now     = open( $to );
ck( 'without the script an arrow moves the question and comes back to its row', array( $to, columns_on( $now ), has( plain( $now ), 'The question was moved.' ), has( $now, 'id="wpcpm-question-' . md5( $columns[1] ) . '"' ) ), array( group_page( $id, 'onboarding' ) . '#wpcpm-question-' . md5( $columns[1] ), array( $columns[1], $columns[0], $columns[2], $columns[3] ), true, true ) );
ck( 'and changes nothing else of the track', array_filter( WPCPM_Track_Diff::between( $was, WPCPM_Track_Store::get( $id ) ) ), array( 'moved' => WPCPM_Track_Diff::between( $was, WPCPM_Track_Store::get( $id ) )['moved'] ) );
$off = static function ( $markup ) {
	$out = array();
	foreach ( classed( tree( $markup ), 'wpcpm-question__move' ) as $arrow ) { $out[] = isset( $arrow['attrs']['disabled'] ) ? 0 : 1; }
	return $out;
};
ck( 'the first question has no way up and the last none down', $off( $now ), array( 0, 1, 1, 1, 1, 1, 1, 0 ) );
$named = array();
foreach ( classed( tree( $html ), 'wpcpm-question__move' ) as $arrow ) { $named[] = $arrow['attrs']['aria-label'] ?? ''; }
$asks = array_map( static function ( $spec ) { return $spec['label']; }, of_group( $id, 'onboarding' ) );
ck( 'each arrow says which question it moves, and which way', array( count( $named ), array_slice( $named, 2, 2 ), in_array( 'Move Question 3: what\'s "this" & that? up', $named, true ) ), array( 2 * count( $asks ), array( 'Move ' . $asks[ $columns[1] ] . ' up', 'Move ' . $asks[ $columns[1] ] . ' down' ), true ) );
/** What the view's own sheet says of a selector, outside of any width. */
$rule = static function ( $selector ) { return 1 === preg_match( '#(?:^|\n)' . preg_quote( $selector, '#' ) . ' \{\n(.*?)\n\}#s', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/tracks.css' ), $found ) ? preg_split( '/\n\t/', trim( $found[1] ) ) : array(); };
ck( 'an arrow with nowhere to go is not drawn, and leaves its place to the other', $rule( '.wpcpm-question__move:disabled' ), array( 'visibility: hidden;' ) );
ck( 'an arrow is at least 32 px each way', array_merge( $rule( '.wpcpm-ui-on .wpcpm-ui-table:not( .wpcpm-ui-table--keyvalue ) td.wpcpm-ui-cell--action .wpcpm-btn.wpcpm-question__move' ), preg_grep( '/width/', $rule( '.wpcpm-question__move' ) ) ), array( 'min-height: 40px;', 'min-width: 40px;' ) );
ck( 'a sentence under a row of buttons has the room of a new block', $rule( '.wpcpm-administrator--tracks .wpcpm-ui-actions + .wpcpm-ui-intro' ), array( 'margin-top: var( --wpcpm-f-apart );' ) );
// A box, a tick and a row of boxes are fields: one stands as far under the sentence before it as under another field.
$after = '.wpcpm-administrator--tracks form > .wpcpm-ui-intro + .wpcpm-ui-';
$group = '.wpcpm-administrator--tracks form > #wpcpm-sponsors-group + .wpcpm-ui-field';
ck( 'a field stands under a sentence, and under the sponsors, as it does under a field, a tick too', $rule( $after . "field,\n" . $after . "choices,\n" . $after . "cols,\n" . $group ), array( 'margin-top: var( --wpcpm-f-field );' ) );
ck( 'and the box after the sponsors is right under their group', 1 === preg_match( '#<div id="wpcpm-sponsors-group"(?:(?!</fieldset>).)*</fieldset></div><div class="wpcpm-ui-field#s', open( WPCPM_Tracks_View::url( array( 'wpcpm_track' => $id, 'wpcpm_track_page' => 'details' ) ) ) ), true );
ck( 'and nothing in the view\'s own sheet gives a row of boxes under a box another distance than the shared parts do', preg_match( '/form > [^,{]*\.wpcpm-ui-(field|choices|cols) \+ \.wpcpm-ui-(field|choices|cols)/', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/tracks.css' ) ), 0 );
ck( 'on a phone the word Preview is not cut into pieces beside the title of Publish\'s first card', 1 === preg_match( '/@media \( max-width: 600px \) \{\n[^@]*#wpcpm-track-pending > \.wpcpm-ui-fold > \.wpcpm-ui-fold__head \{\n\t\tgrid-template-columns: minmax\( 0, 1fr \) auto;/', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/tracks.css' ) ), true );
$heads = static function ( $opens ) { return preg_match( '/' . preg_quote( $opens, '/' ) . ' \{\n(\t#wpcpm-track-invite.*?)\n\}\n/s', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/tracks.css' ), $found ) ? $found[1] : $opens; };
ck( 'and those two heads are drawn the same in a main area under 800px, where the shared head takes its phone form too', $heads( '@container wpcpm-main ( max-width: 799.98px )' ), $heads( '@media ( max-width: 600px )' ) );
ck( 'the group shown has the line of the page shown', array_intersect( array( 'background: none;', 'border-bottom: 2px solid var( --wpcpm-f-ink );' ), $rule( '.wpcpm-administrator--tracks .wpcpm-ui-filter__item--current' ) ), array( 'background: none;', 'border-bottom: 2px solid var( --wpcpm-f-ink );' ) );
$movers = forms_of( open( group_page( $id, 'onboarding' ) ), WPCPM_Track_Editor::ACTION_MOVE );
$old    = $movers[1] ?? array();
WPCPM_Track_Store::save( $id, array( 'label' => 'Saved by somebody else' ) + WPCPM_Track_Store::get( $id ) );
$held   = kept( $id );
$to     = press( $old + array( 'wpcpm_direction' => 'up' ) );
$lately = 'Nothing was moved: this track was saved after you opened the page. The questions are now in the order last saved. Move the question again.';
ck( 'an arrow pressed on an older page moves nothing, and the person is on the group with the order as saved', array( kept( $id ) === $held, $to, has( plain( open( $to ) ), $lately ) ), array( true, group_page( $id, 'onboarding' ), true ) );
$json = json_decode( substr( press( $old + array( 'wpcpm_direction' => 'up', 'wpcpm_async' => '1' ) ), 5 ), true );
ck( 'and the script is told to load the page anew, which says why', array( kept( $id ) === $held, $json['success'] ?? null, $json['data']['reload'] ?? null, has( plain( open( group_page( $id, 'onboarding' ) ) ), $lately ) ), array( true, false, true, true ) );
$movers = forms_of( open( group_page( $id, 'onboarding' ) ), WPCPM_Track_Editor::ACTION_MOVE );
$json = press( ( $movers[1] ?? array() ) + array( 'wpcpm_direction' => 'down', 'wpcpm_async' => '1' ) );
ck( 'a press the script sends is answered with the order kept', json_decode( substr( $json, 5 ), true )['data']['order'] ?? null, array_map( 'strval', array_keys( WPCPM_Track_Store::get( $id )['questions'] ) ) );

$node = trim( (string) shell_exec( 'command -v node' ) );
if ( '' === $node ) {
	echo "  skipped: there is no node here, so the script is not run on the page\n";
} else {
	$file = wpcpm_test_tempnam( 'questions', 'json' );
	file_put_contents( $file, json_encode( tree( $html ) ) );
	exec( escapeshellarg( $node ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'bin/js/track-editor-move.js' ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'assets/js/track-editor.js' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $said, $code );
	ck( 'the script moves the rows of this page, puts a refused one back, and says it in the dashboard\'s own message', array( $code, preg_grep( '/^FAIL|exp:|Error/', $said ), count( preg_grep( '/^ok .*page as drawn/', $said ) ) ), array( 0, array(), 8 ) );
}
$scripted = static function ( $address ) { open( $address ); return isset( $GLOBALS['enqueued']['wpcpm-track-editor'] ); };
ck( 'the script is asked for on this page, and on no other of the track', array_keys( array_filter( array_map( $scripted, every_page( $id ) ) ) ), array( 'questions hours', 'questions onboarding', 'questions project', 'questions wrapup' ) );

echo "\n=== Add a question ===\n";

$html = open( group_page( $id, 'project' ) );
$form = form_of( $html, WPCPM_Track_Editor::ACTION_ADD );
ck( 'the form asks for the words first, then the kind of answer, the place, the lesson and the name, and is sent once', array( array_keys( $form ), $form['wpcpm_group'] ?? '', has( $html, 'data-wpcpm-once' ), has( $html, 'id="wpcpm-questions-add-project"' ) ), array( array( '_wpnonce', '_wp_http_referer', 'action', 'track', 'wpcpm_group', 'wpcpm_label', 'wpcpm_type', 'wpcpm_place', 'wpcpm_place_drawn', 'wpcpm_lesson', 'wpcpm_column' ), 'project', true, true ) );
$to = press( array( 'wpcpm_column' => 'New & odd + 50%20 ', 'wpcpm_label' => 'A new question', 'wpcpm_type' => 'select' ) + $form );
ck( 'it opens the new question\'s page, on the column as it was typed', array( $to, WPCPM_Track_Store::get( $id )['questions']['New & odd + 50%20 ']['group'] ?? '' ), array( question_page( $id, 'New & odd + 50%20 ' ), 'project' ) );
$to   = press( array( 'wpcpm_column' => 'Talk #2', 'wpcpm_label' => 'Twice "asked" &amp; typed', 'wpcpm_type' => 'number' ) + $form );
$back = form_of( open( $to ), WPCPM_Track_Editor::ACTION_ADD );
ck( 'a refused one comes back to the form with what was typed', array( $to, $back['wpcpm_column'] ?? '', $back['wpcpm_label'] ?? '', $back['wpcpm_type'] ?? '' ), array( group_page( $id, 'project' ) . '#wpcpm-questions-add-project', 'Talk #2', 'Twice "asked" &amp; typed', 'number' ) );
ck( 'and says why at the box, in the form\'s own card, once on the page', array( links_in( open( press( array( 'wpcpm_column' => 'Talk #2', 'wpcpm_label' => 'Twice', 'wpcpm_type' => 'number' ) + $form ) ) )['Answers are kept under'] ?? '', substr_count( open( press( array( 'wpcpm_column' => 'Talk #2', 'wpcpm_label' => 'Twice', 'wpcpm_type' => 'number' ) + $form ) ), 'aria-invalid="true"' ) ), array( '#wpcpm_add_column', 1 ) );
$refused = static function ( array $problems ) use ( $id ) {
	WPCPM_Tracks_View::leave( array( 'status' => 'error', 'message' => 'No.', 'problems' => $problems, 'question_values' => array( 'column' => 'X', 'group' => 'project' ) ), WPCPM_Tracks_View::group_at( $id, 'project' ) );
	$drawn = open( group_page( $id, 'project' ) );
	return array( links_in( $drawn )[ isset( $problems['type'] ) ? 'Kind of answer' : 'Under lesson' ] ?? '', preg_match_all( '#<select[^>]*aria-invalid="true"[^>]*#', $drawn, $marked ), $marked[0][0] ?? '' );
};
$control = $refused( array( 'type' => 'No.' ) );
$lesson  = $refused( array( 'learn_lesson_id' => 'No.' ) );
ck( 'a refusal of the kind of answer, or of the lesson, leads to its box and marks it', array( $control[0], $control[1], has( $control[2], 'id="wpcpm_add_type"' ), $lesson[0], $lesson[1], has( $lesson[2], 'id="wpcpm_add_lesson"' ) ), array( '#wpcpm_add_type', 1, true, '#wpcpm_add_lesson', 1, true ) );
ck( 'Total hours holds the Hours question alone: the form is there only while a track has none', array( count( forms_of( open( group_page( $id, 'hours' ) ), WPCPM_Track_Editor::ACTION_ADD ) ), count( forms_of( open( group_page( $draft, 'hours' ) ), WPCPM_Track_Editor::ACTION_ADD ) ) ), array( 0, 1 ) );
ck( 'a track with no course asks for no lesson', isset( form_of( open( group_page( $draft, 'project' ) ), WPCPM_Track_Editor::ACTION_ADD )['wpcpm_lesson'] ), false );

$html = open( group_page( $id, 'onboarding' ) );
ck( 'the lessons nobody asks about are in a closed fold, each with the way to ask', array( preg_match( '#<details(?![^>]* open)[^>]*id="wpcpm-questions-lessons"#', $html ), has( plain( $html ), 'Lessons with no question yet 1' ), has( plain( $html ), 'Lessons on Learn: 2 of 3 have questions.' ), has( plain( $html ), 'Never asked about' ), links_in( $html )['Add a question about Never asked about'] ?? '' ), array( 1, true, true, true, group_page( $id, 'onboarding' ) . '&wpcpm_lesson=903#wpcpm-questions-add-onboarding' ) );
ck( 'which opens the form with the lesson chosen', array( form_of( open( group_page( $id, 'onboarding' ) . '&wpcpm_lesson=903' ), WPCPM_Track_Editor::ACTION_ADD )['wpcpm_lesson'] ?? '', form_of( $html, WPCPM_Track_Editor::ACTION_ADD )['wpcpm_lesson'] ?? '' ), array( '903', '0' ) );
learn_has( 'example-social', 950, 'Example social', array( 'Onboarding and practice' => array( array( 951, 'Asked in Onboarding' ), array( 952, 'Practice' ) ), 'Nonprofit project' => array( array( 953, 'Find a nonprofit' ) ), 'Good to have' => array( array( 954, 'Say it in public' ), array( 955, 'Asked elsewhere' ) ) ) );
$social = a_draft( 'Example social', 'Example Social', 'example-social', array( 'hue' => 'blue', 'learn_course_id' => 950, 'questions' => array( 'First' => array( 'type' => 'text', 'label' => 'First', 'group' => 'onboarding', 'learn_lesson_id' => 951 ), 'Else' => array( 'type' => 'text', 'label' => 'Else', 'group' => 'onboarding', 'learn_lesson_id' => 955 ), 'Work' => array( 'type' => 'text', 'label' => 'Work', 'group' => 'project' ) ) ) );
/** The lessons a page's list offers, those under a label with it before them, and the ones its fold names. */
$offered = static function ( $markup ) {
	preg_match( '#<select[^>]* name="wpcpm_lesson".*?</select>#s', $markup, $list );
	preg_match_all( '#<optgroup label="([^"]*)"|<option value="(\d+)"#', $list[0] ?? '', $found, PREG_SET_ORDER );
	preg_match_all( '#Add a question about ([^\n]*)#', implode( "\n", array_keys( links_in( $markup ) ) ), $asked );
	return array( array_map( static function ( $one ) { return $one[2] ?? $one[1]; }, $found ), $asked[1] );
};
$other = 'Other lessons of the course';
ck( 'a module whose name begins or ends with the group\'s is the group\'s, and the lessons of any other stand under words of their own in each group', array( $offered( open( group_page( $social, 'onboarding' ) ) ), $offered( open( group_page( $social, 'project' ) ) ), $offered( open( group_page( $social, 'wrapup' ) ) ) ), array( array( array( '0', '951', '952', $other, '954', '955' ), array( 'Practice', 'Say it in public' ) ), array( array( '0', '953', $other, '954', '955' ), array( 'Find a nonprofit', 'Say it in public' ) ), array( array( '0', $other, '954', '955' ), array( 'Say it in public' ) ) ) );
preg_match( '#<select[^>]* name="wpcpm_learn_lesson_id".*?</select>#s', open( question_page( $social, 'Work' ) ), $box );
preg_match_all( '#<optgroup label="([^"]*)"|<option value="(\d+)"#', $box[0] ?? '', $found, PREG_SET_ORDER );
ck( 'the box on a question\'s page has the modules by their names, and the same words over the others', array_map( static function ( $one ) { return $one[2] ?? $one[1]; }, $found ), array( '0', 'Onboarding and practice', '951', '952', 'Nonprofit project', '953', $other, '954', '955' ) );
$html = plain( open( group_page( $social, 'project' ) ) );
ck( 'the fold counts them all, and says which are the others', array( has( $html, 'Lessons with no question yet 2 lessons' ), has( $html, 'Lessons on Learn: 1 of 3 have questions.' ), has( substr( $html, (int) strpos( $html, 'Lessons on Learn' ) ), $other . ' Say it in public' ), has( $html, 'it goes after the last of them' ) ), array( true, true, true, false ) );
press( array( 'wpcpm_label' => 'Here too', 'wpcpm_type' => 'text', 'wpcpm_lesson' => '955' ) + form_of( open( group_page( $social, 'project' ) ), WPCPM_Track_Editor::ACTION_ADD ) );
ck( 'a lesson that only another group asks about starts its own heading here, at the end of the group', array( array_map( 'strval', array_keys( WPCPM_Track_Store::get( $social )['questions'] ) ), WPCPM_Track_Store::get( $social )['questions']['Here too']['lead'] ?? '' ), array( array( 'First', 'Else', 'Work', 'Here too' ), 'Asked elsewhere' ) );

$GLOBALS['http'] = array();
$GLOBALS['transients'] = array();
$html = open( group_page( $id, 'onboarding' ) );
ck( 'when Learn is down the page says so and the questions are still there', array( has( plain( $html ), 'The lessons of the course could not be read from Learn:' ), count( columns_on( $html ) ) ), array( true, 4 ) );
ck( 'somebody who is no Administrator sees nothing of it', array( open( group_page( $id, 'onboarding' ), 9 ), has( press( $movers[1] ?? array(), 9 ), 'die:You do not have permission' ) ), array( '', true ) );

echo "\n=== One question: opened and saved as it was drawn ===\n";

/** What the store keeps of a track's saves: how many there are, and the stamp of the last. */
$saves = static function ( $id ) { return array( count( WPCPM_Track_Store::revisions( $id, 500 ) ), WPCPM_Track_Store::revision( $id ) ); };
$save  = static function ( $id, $column, array $typed = array() ) { return press( $typed + form_of( open( question_page( $id, $column ) ), WPCPM_Track_Editor::ACTION_SAVE ) ); };

foreach ( array( 'Learn answers' => true, 'Learn is down' => false ) as $learn => $answers ) {
	$ids = five_tracks();
	if ( $answers ) { learn_answers(); }
	// The same questions on a draft, where the column and the control are boxes too.
	$ids['draft'] = a_draft( 'Example draft', 'Example Status', 'example-key', array_diff_key( WPCPM_Track_Store::get( $ids['every'] ), array( 'label' => 1, 'status' => 1, 'key' => 1 ) ) );
	$before  = stored();
	$missing = array();
	foreach ( $ids as $key => $id ) {
		foreach ( array_keys( WPCPM_Track_Store::get( $id )['questions'] ) as $column ) {
			$form = form_of( open( question_page( $id, $column ) ), WPCPM_Track_Editor::ACTION_SAVE );
			if ( ( $form['wpcpm_question'] ?? null ) !== (string) $column || ( $form['wpcpm_column'] ?? null ) !== (string) $column ) { $missing[] = "$key: $column"; }
		}
	}
	ck( "every question of every track opens at its address, its column letter for letter in its form, when $learn", $missing, array() );
	ck( "and opening them stores nothing, when $learn", stored() === $before, true );

	$changed = array();
	$astray  = array();
	foreach ( $ids as $key => $id ) {
		$was  = kept( $id );
		$had  = $saves( $id );
		$then = WPCPM_Track_Store::get( $id );
		foreach ( $then['questions'] as $column => $spec ) {
			$to = $save( $id, $column );
			if ( $to !== group_page( $id, $spec['group'] ) . '#wpcpm-question-' . md5( $column ) ) { $astray[ "$key: $column" ] = $to; }
			if ( kept( $id ) !== $was || $saves( $id ) !== $had ) {
				$changed[ "$key: $column" ] = array( $spec, WPCPM_Track_Store::get( $id )['questions'][ $column ] ?? 'gone', $saves( $id ) );
				$was = kept( $id );
				$had = $saves( $id );
			}
		}
		if ( ! WPCPM_Track_Diff::between( $then, WPCPM_Track_Store::get( $id ) )['same'] ) { $changed[ $key ] = 'differs'; }
	}
	ck( "every question saved as it was drawn: the track stays letter for letter as it was, its state too, and History gets no line, when $learn", $changed, array() );
	ck( "and each Save comes back to that question's row, when $learn", $astray, array() );
}

echo "\n=== One question: what the page holds ===\n";

$ids  = five_tracks();
learn_answers();
$id   = $ids['every'];
$html = open( question_page( $id, 'Talk #2' ) );
$text = plain( $html );
$heads = static function ( $markup ) { preg_match_all( '#<h4[^>]*>(.*?)</h4>#s', $markup, $found ); return array_map( 'plain', $found[1] ); };
ck( 'the way back, the question\'s words, its group and its marks, and why a published question\'s name, kind of answer and choices are fixed', array( links_in( $html )['Back to Questions'] ?? '', has( $text, 'Question 3: what\'s "this" & that?' ), has( $text, 'A question of Every "property" & more, in Onboarding.' ), has( $text, 'Required' ) && ! has( $text, 'Fixed' ), has( $text, 'You can change the words at any time. Its kind of answer, its choices and the name it is saved under are fixed, because students\' answers are kept that way. To change those, remove the question and add a new one.' ) ), array( group_page( $id, 'onboarding' ) . '#wpcpm-question-' . md5( 'Talk #2' ), true, true, true, true ) );
ck( 'three parts and a fold for the other settings, one form with one filled button', array( $heads( $html ), 1 === preg_match( '#<details[^>]* id="wpcpm-question-more".*?>\s*More settings\s*<#s', $html ), count( forms_of( $html, WPCPM_Track_Editor::ACTION_SAVE ) ), substr_count( $html, 'class="wpcpm-btn"' ), has( $text, 'Save the question' ), has( $text, 'Nothing reaches students until it is published.' ) ), array( array( 'What the student sees', 'Its place in the form', 'The answer' ), true, 1, 1, true, true ) );
ck( 'the boxes are called what they are, and the heading says what it does', array( has( $text, 'Heading above it It starts a new row of the student\'s form.' ), has( $text, 'Subheading above it' ), has( $text, 'Hidden from institutions' ), array_filter( array( 'What the student reads', 'before it', 'Kept off' ), static function ( $old ) use ( $text ) { return has( $text, $old ); } ) ), array( true, true, true, array() ) );
$GLOBALS['page'] = false;
another_request();
$old = WPCPM_Track_Editor_Screen::property_labels();
ck( 'the old screen in wp-admin keeps its words', array( $old['label'], $old['lead'], $old['subgroup'], $old['hide_from_institution'] ), array( 'What the student reads', 'Heading before it', 'Subheading before it', 'Kept off everything an institution reads' ) );
$GLOBALS['page'] = true;
another_request();
$typed_in = static function ( $markup, $name ) { return preg_match( '#<(?:input(?![^>]*type="hidden")|textarea|select)[^>]*name="' . $name . '"#', $markup ); };
$draft    = a_draft( 'Example draft', 'Example Status', 'example-key', array( 'hue' => 'blue', 'questions' => array( 'Plain' => array( 'type' => 'text', 'label' => 'A plain one', 'group' => 'project' ), 'Pick' => array( 'type' => 'select', 'label' => 'A choice', 'group' => 'project', 'options' => array( 'A', 'B' ), 'note' => 'A note' ) ) ) );
$plain    = open( question_page( $draft, 'Plain' ) );
ck( 'its column and control are text once it is published, and boxes before', array( $typed_in( $html, 'wpcpm_column' ), $typed_in( $html, 'wpcpm_type' ), $typed_in( $plain, 'wpcpm_column' ), $typed_in( $plain, 'wpcpm_type' ) ), array( 0, 0, 1, 1 ) );
$owned = static function ( $markup ) use ( $typed_in ) { return array_values( array_filter( array( 'wpcpm_min', 'wpcpm_max', 'wpcpm_step', 'wpcpm_maxlength', 'wpcpm_mono', 'wpcpm_options', 'wpcpm_read_only' ), static function ( $name ) use ( $markup, $typed_in ) { return $typed_in( $markup, $name ); } ) ); };
ck( 'each control brings its own boxes and no other\'s', array( $owned( $plain ), $owned( open( question_page( $draft, 'Pick' ) ) ), $owned( open( question_page( $id, 'Ads & posts' ) ) ), $owned( open( question_page( $id, '50%20 off' ) ) ), $owned( open( question_page( $id, ODD_COLUMNS[8] ) ) ), $owned( open( question_page( $id, 'Hours' ) ) ) ), array( array( 'wpcpm_maxlength', 'wpcpm_read_only' ), array( 'wpcpm_options', 'wpcpm_read_only' ), array( 'wpcpm_mono', 'wpcpm_read_only' ), array( 'wpcpm_min', 'wpcpm_max', 'wpcpm_step', 'wpcpm_read_only' ), array(), array( 'wpcpm_min', 'wpcpm_max', 'wpcpm_step' ) ) );
$fold = static function ( $markup ) { return preg_match( '#<details[^>]* open[^>]* id="wpcpm-question-more"#', $markup ); };
ck( 'the fold is closed while it holds nothing, and open when a value in it is set', array( $fold( $plain ), $fold( open( question_page( $draft, 'Pick' ) ) ) ), array( 0, 1 ) );
ck( 'an address of a question the track does not have shows the Questions page and says so', array( has( plain( open( question_page( $id, 'Gone' ) ) ), 'That question is no longer on this track.' ), count( columns_on( open( question_page( $id, 'Gone' ) ) ) ) ), array( true, 4 ) );

// The words a person reads for a question's kind, its name and its track, on every page of a draft and of a published track.
$old_words = array();
foreach ( array( $id, $draft ) as $one_track ) {
	foreach ( every_page( $one_track ) as $name => $address ) {
		$read = plain( preg_replace( '#<option.*?</option>|<code>.*?</code>|<dd.*?</dd>#s', ' ', open( $address ) ) );
		if ( preg_match( '/\b(?:control|chip color|learn course|column|rarely needed)\b/i', str_replace( 'Shares one column of its row', '', $read ), $found ) ) { $old_words[ $name ] = $found[0]; }
	}
}
ck( 'no page of a track says control, column, chip color or Learn course for what it calls Kind of answer, Answers are kept under, Color of its tag and Course page on Learn WordPress', $old_words, array() );
$plain_words = plain( $plain );
ck( 'a draft\'s boxes are Kind of answer and Answers are kept under, with when the name is fixed', array( 1 === preg_match( '#<label[^>]*for="wpcpm_type"[^>]*>\s*Kind of answer#', $plain ) && has( $plain_words, 'When another kind of answer needs boxes of its own, such as choices or limits, they come after you save.' ), has( $plain_words, 'Answers are kept under Leave it empty and the site makes the name from the question\'s words. It is fixed once the track is published.' ) ), array( true, true ) );

echo "\n=== One question: a Save ===\n";

$was = WPCPM_Track_Store::get( $id );
$to  = $save( $id, 'Talk #2', array( 'wpcpm_help' => 'Another help' ) );
$now = WPCPM_Track_Store::get( $id );
$one = $was;
$one['questions']['Talk #2']['help'] = 'Another help';
ck( 'a Save that changes one thing changes that and nothing else, in the order it was kept in', array( $now === $one, $to, has( plain( open( $to ) ), 'The question was saved.' ) ), array( true, group_page( $id, 'onboarding' ) . '#wpcpm-question-' . md5( 'Talk #2' ), true ) );
$said = static function ( $markup, $column ) { foreach ( classed( tree( $markup ), 'wpcpm-question' ) as $row ) { if ( $column === $row['attrs']['data-wpcpm-column'] ) { return count( classed( $row, 'wpcpm-dashboard__message' ) ); } } return 0; };
$save( $id, 'Talk #2', array( 'wpcpm_help' => 'Another help, again' ) );
$page = open( $to );
ck( 'it says when students see it, with the way to Publish', array( sentence( said_on( $page ) ), links_in( said_on( $page ) ) ), array( 'The question was saved. Students see it after the next publish. Go to Publish.', array( 'Publish' => WPCPM_Tracks_View::page( $id, 'publish' ) ) ) );
ck( 'what it says stands in that row, where the person lands, and once', array( $said( $page, 'Talk #2' ), substr_count( $page, 'data-wpcpm-card-message' ) ), array( 1, 1 ) );
$to = $save( $id, 'Talk #2', array( 'wpcpm_help' => $was['questions']['Talk #2']['help'] ) );
$page = open( $to );
ck( 'and saved back as it was, the track is as published again, and there is nothing to publish', array( WPCPM_Track_Store::get( $id ) === $was, WPCPM_Track_Store::state( $id ), sentence( said_on( $page ) ) ), array( true, 'published', 'The question was saved.' ) );
$to = $save( $draft, 'Plain', array( 'wpcpm_column' => 'Plain & new ' ) );
ck( 'on a draft it says that students see it once the track is published, and a new name is no other track\'s doing', sentence( said_on( open( $to ) ) ), 'The question was saved. Students see it once the track is published. Go to Publish.' );
ck( 'a new column name is taken as it was typed, and the person lands on its row', array( array_keys( WPCPM_Track_Store::get( $draft )['questions'] ), $to ), array( array( 'Plain & new ', 'Pick' ), group_page( $draft, 'project' ) . '#wpcpm-question-' . md5( 'Plain & new ' ) ) );

$to   = $save( $draft, 'Pick', array( 'wpcpm_row' => '-', 'wpcpm_note' => '', 'wpcpm_stack' => '1', 'wpcpm_label' => 'Typed &amp; kept', 'wpcpm_row' => '' ) );
$back = open( $to );
$form = form_of( $back, WPCPM_Track_Editor::ACTION_SAVE );
ck( 'a refusal comes back to the question with everything typed, says where it is, and opens the fold that holds it', array( $to, $form['wpcpm_label'] ?? '', $form['wpcpm_stack'] ?? '', links_in( $back )['Shares one column of its row'] ?? '', $fold( $back ), substr_count( $back, 'aria-invalid="true"' ), WPCPM_Track_Store::get( $draft )['questions']['Pick']['label'] ), array( question_page( $draft, 'Pick' ), 'Typed &amp; kept', '1', '#wpcpm_stack', 1, 1, 'A choice' ) );
$to = $save( $draft, 'Pick', array( 'wpcpm_type' => 'number' ) );
ck( 'another control asks for its own boxes on the way back', $owned( open( $to ) ), array( 'wpcpm_min', 'wpcpm_max', 'wpcpm_step', 'wpcpm_read_only' ) );

$form = form_of( open( question_page( $id, 'Company ' ) ), WPCPM_Track_Editor::ACTION_SAVE );
$save( $id, 'Talk #2', array( 'wpcpm_note' => 'By somebody else' ) );
press( array( 'wpcpm_help' => 'Mine' ) + $form );
ck( 'somebody else\'s change to another question does not stop a Save', array( WPCPM_Track_Store::get( $id )['questions']['Company ']['help'], WPCPM_Track_Store::get( $id )['questions']['Talk #2']['note'] ), array( 'Mine', 'By somebody else' ) );
$form = form_of( open( question_page( $id, 'Company ' ) ), WPCPM_Track_Editor::ACTION_SAVE );
$save( $id, 'Company ', array( 'wpcpm_note' => 'By somebody else' ) );
$held = kept( $id );
$to   = press( array( 'wpcpm_help' => 'Mine, again' ) + $form );
$back = open( $to );
ck( 'their change to the same one does: nothing is saved, the typing stays, and History is a link', array( kept( $id ) === $held, $to, has( plain( $back ), 'Nothing was saved: somebody changed this question after you opened it. The form now holds their changes and yours: check it and save again.' ), form_of( $back, WPCPM_Track_Editor::ACTION_SAVE )['wpcpm_help'] ?? '', preg_match( '#data-wpcpm-card-message>[^<]*<a href="[^"]*wpcpm_track_page=history"#', $back ) ), array( true, question_page( $id, 'Company ' ), true, 'Mine, again', 1 ) );
$again = form_of( $back, WPCPM_Track_Editor::ACTION_SAVE );
press( $again );
$now = WPCPM_Track_Store::get( $id )['questions']['Company '];
ck( 'the form then holds their words where this person changed nothing, so the next Save keeps both', array( $again['wpcpm_note'] ?? '', $now['note'], $now['help'] ), array( 'By somebody else', 'By somebody else', 'Mine, again' ) );
$form = form_of( open( question_page( $id, 'Company ' ) ), WPCPM_Track_Editor::ACTION_SAVE );
$save( $id, 'Company ', array( 'wpcpm_help' => 'Theirs', 'wpcpm_lead' => 'Their heading' ) );
$back = open( press( array( 'wpcpm_help' => 'Mine, third' ) + $form ) );
ck( 'what both changed is named, and the box holds this person\'s words', array( has( plain( $back ), 'You both changed Help under the box: the form holds your words there.' ), form_of( $back, WPCPM_Track_Editor::ACTION_SAVE )['wpcpm_help'] ?? '', form_of( $back, WPCPM_Track_Editor::ACTION_SAVE )['wpcpm_lead'] ?? '' ), array( true, 'Mine, third', 'Their heading' ) );
$other = ODD_COLUMNS[10];
$form  = form_of( open( question_page( $id, $other ) ), WPCPM_Track_Editor::ACTION_SAVE );
$save( $id, $other, array( 'wpcpm_note' => 'By somebody else' ) );
$GLOBALS['page'] = false;
press( array_diff_key( array( 'wpcpm_help' => 'From the old form' ) + $form, array( WPCPM_Track_Editor::FIELD_PRINT => 1 ) ) );
$GLOBALS['page'] = true;
ck( 'while the dashboard\'s page is missing a form that does not carry the mark, as the old screen\'s, saves as it always did', WPCPM_Track_Store::get( $id )['questions'][ $other ]['help'], 'From the old form' );

echo "\n=== One question: what a box takes is what is kept ===\n";

$words = a_draft( 'Example words', 'Example Words', 'example-words', array( 'hue' => 'green', 'questions' => array( 'Take one' => array( 'type' => 'select', 'label' => 'Do you?', 'group' => 'project', 'options' => array( 'Yes', 'No' ) ) ) ) );
$asked = static function () use ( $words ) { return WPCPM_Track_Store::get( $words )['questions']['Take one']; };
$boxed = static function ( $address, $name ) { return form_of( open( $address ), WPCPM_Track_Editor::ACTION_SAVE )[ $name ] ?? null; };
$save( $words, 'Take one', array( 'wpcpm_options' => 'YesNo' ) );
ck( 'two choices made into one by taking the line break out are one choice', $asked()['options'], array( 'YesNo' ) );
$save( $words, 'Take one', array( 'wpcpm_label' => "A first line\r\nand a second", 'wpcpm_help' => "One\r\n\r\nTwo", 'wpcpm_note' => "Three\nfour", 'wpcpm_why' => "Five\r\nsix" ) );
ck( 'a line break in the question, its help or its note is a space, since the student\'s form shows none, and one in the developer note too', array( $asked()['label'], $asked()['help'], $asked()['note'], $asked()['why'], $boxed( question_page( $words, 'Take one' ), 'wpcpm_label' ) ), array( 'A first line and a second', 'One Two', 'Three four', 'Five six', 'A first line and a second' ) );
ck( 'and each box is as high as it was', preg_match_all( '#<textarea[^>]*name="wpcpm_(?:label|help|note|why)"[^>]*rows="2"|<textarea[^>]*rows="2"[^>]*name="wpcpm_(?:label|help|note|why)"#', open( question_page( $words, 'Take one' ) ) ), 4 );
$lined = WPCPM_Track_Store::get( $words );
$lined['questions']['Take one']['label'] = "Stored line\nand another";
$lined['questions']['Take one']['help']  = "Stored\n\nhelp";
WPCPM_Track_Store::save( $words, $lined );
$save( $words, 'Take one', array( 'wpcpm_help' => "Stored\r\n\r\nhelp, longer" ) );
ck( 'a text stored with line breaks stays as it is until somebody changes it', array( $asked()['label'], $asked()['help'] ), array( "Stored line\nand another", 'Stored help, longer' ) );
$save( $words, 'Take one', array( 'wpcpm_label' => 'Stored lineand another', 'wpcpm_note' => '', 'wpcpm_why' => '' ) );
ck( 'and taking the line break out is a change', $asked()['label'], 'Stored lineand another' );
$odd = array( 'wpcpm_label' => 'Is 1 < 2 & "quoted", and do you <3 it?', 'wpcpm_lead' => 'We <3 & "you"', 'wpcpm_help' => '[gallery ids="1"] and [[caption]] and [wpcpm_partners]' );
$save( $words, 'Take one', $odd );
$was   = $asked();
$drawn = array_intersect_key( form_of( open( question_page( $words, 'Take one' ) ), WPCPM_Track_Editor::ACTION_SAVE ), $odd );
$had   = $saves( $words );
$save( $words, 'Take one' );
ck( 'a "<" that opens no tag, and square brackets, come back in their boxes as typed, and a Save of that changes nothing', array( $drawn == $odd, $asked() === $was, $saves( $words ) === $had ), array( true, true, true ) );
$lost = 'Nothing was saved, because WordPress would remove part of what you typed in "%s".';
foreach ( array( 'wpcpm_help' => array( 'Help under the box', 'See https://example.org/a%20page' ), 'wpcpm_label' => array( 'Question', 'Write <your name> here' ), 'wpcpm_note' => array( 'Note after the run', 'Between <b>tags</b>' ) ) as $name => $about ) {
	$to   = $save( $words, 'Take one', array( $name => $about[1] ) );
	$back = open( $to );
	ck( 'words WordPress would take out are refused at ' . $about[0] . ', with the typing kept', array( $asked() === $was, has( plain( $back ), sprintf( $lost, $about[0] ) ), links_in( $back )[ $about[0] ] ?? '', form_of( $back, WPCPM_Track_Editor::ACTION_SAVE )[ $name ] ?? '' ), array( true, true, '#' . $name, $about[1] ) );
}
$back = open( $save( $words, 'Take one', array( 'wpcpm_row' => 'My Row!' ) ) );
ck( 'a row name that does not fit is refused, not made into another', array( $asked() === $was, links_in( $back )['Row'] ?? '', form_of( $back, WPCPM_Track_Editor::ACTION_SAVE )['wpcpm_row'] ?? '' ), array( true, '#wpcpm_row', 'My Row!' ) );
$add  = form_of( open( group_page( $words, 'project' ) ), WPCPM_Track_Editor::ACTION_ADD );
$back = open( press( array( 'wpcpm_column' => 'Another', 'wpcpm_label' => 'Your <name>', 'wpcpm_type' => 'text' ) + $add ) );
ck( 'and Add a question refuses the same way', array( count( WPCPM_Track_Store::get( $words )['questions'] ), links_in( $back )['Question'] ?? '', form_of( $back, WPCPM_Track_Editor::ACTION_ADD )['wpcpm_label'] ?? '' ), array( 1, '#wpcpm_add_label', 'Your <name>' ) );
$picks   = a_draft( 'Example choices', 'Example Choices', 'example-choices', array( 'hue' => 'blue', 'questions' => array( 'Colors' => array( 'type' => 'select', 'label' => 'A choice', 'group' => 'project', 'options' => array( 'A', 'B' ) ) ) ) );
$choices = static function () use ( $picks ) { return WPCPM_Track_Store::get( $picks )['questions']['Colors']['options']; };
$save( $picks, 'Colors', array( 'wpcpm_options' => "A\r\n\r\n  \r\nC\r\n" ) );
ck( 'an empty line among the choices is left out', $choices(), array( 'A', 'C' ) );
$refused = array();
foreach ( array( 'twice' => "A\nB\nA", 'none' => " \n" ) as $which => $lines ) { $refused[ $which ] = plain( open( $save( $picks, 'Colors', array( 'wpcpm_options' => $lines ) ) ) ); }
ck( 'a choice written twice is refused in plain words, as none at all is', array( array_map( static function ( $page ) { return has( $page, 'Write each choice on a line of its own, and none of them twice.' ); }, $refused ), $choices() ), array( array( 'twice' => true, 'none' => true ), array( 'A', 'C' ) ) );

echo "\n=== A question that is no longer an email address ===\n";

$mail  = a_draft( 'Example mail', 'Example Mail', 'example-mail', array( 'hue' => 'green', 'questions' => array( 'Address' => array( 'type' => 'email', 'label' => 'Your address', 'group' => 'project' ), 'Private' => array( 'type' => 'text', 'label' => 'Something private', 'group' => 'project', 'hide_from_institution' => true ) ) ) );
$hides = static function ( $column ) use ( $mail ) { return ! empty( WPCPM_Track_Store::get( $mail )['questions'][ $column ]['hide_from_institution'] ); };
$tells = 'The question was saved. It is no longer an email address, so institutions will read its answers. To keep them hidden, tick "Hidden from institutions" on its page.';
$to    = $save( $mail, 'Address', array( 'wpcpm_type' => 'text' ) );
ck( 'the tick that an email address forced goes with it, and the page says what a school sees', array( WPCPM_Track_Store::get( $mail )['questions']['Address']['type'], $hides( 'Address' ), has( plain( open( $to ) ), $tells ) ), array( 'text', false, true ) );
$save( $mail, 'Address', array( 'wpcpm_hide_from_institution' => '1' ) );
$to = $save( $mail, 'Address', array( 'wpcpm_help' => 'More' ) );
ck( 'one ticked by hand stays, and nothing more is said', array( $hides( 'Address' ), has( plain( open( $to ) ), 'It is no longer an email address' ) ), array( true, false ) );
$save( $mail, 'Private', array( 'wpcpm_type' => 'email' ) );
$to = $save( $mail, 'Private', array( 'wpcpm_type' => 'url' ) );
ck( 'nor does the one go that was there before the question became an email address', array( WPCPM_Track_Store::get( $mail )['questions']['Private']['type'], $hides( 'Private' ), has( plain( open( $to ) ), 'It is no longer an email address' ) ), array( 'url', true, false ) );
$save( $mail, 'Address', array( 'wpcpm_hide_from_institution' => '' ) );
$save( $mail, 'Address', array( 'wpcpm_type' => 'email' ) );
$back  = open( $save( $mail, 'Address', array( 'wpcpm_type' => 'number' ) ) );
$form  = form_of( $back, WPCPM_Track_Editor::ACTION_SAVE );
$to    = press( array( 'wpcpm_min' => '0', 'wpcpm_max' => '5', 'wpcpm_step' => '1' ) + $form );
ck( 'after a refusal the box is empty too, so the Save that follows does not hide it', array( isset( $form['wpcpm_hide_from_institution'] ), WPCPM_Track_Store::get( $mail )['questions']['Address']['type'], $hides( 'Address' ), has( plain( open( $to ) ), $tells ) ), array( false, 'number', false, true ) );
$save( $mail, 'Address', array( 'wpcpm_type' => 'email' ) );
$form = form_of( open( question_page( $mail, 'Address' ) ), WPCPM_Track_Editor::ACTION_SAVE );
$save( $mail, 'Address', array( 'wpcpm_help' => 'By somebody else' ) );
$form = form_of( open( press( array( 'wpcpm_type' => 'text' ) + $form ) ), WPCPM_Track_Editor::ACTION_SAVE );
press( $form );
ck( 'and so it is when somebody else saved the question meanwhile', array( $form['wpcpm_type'] ?? '', $form['wpcpm_help'] ?? '', $hides( 'Address' ) ), array( 'text', 'By somebody else', false ) );

echo "\n=== A name that held students' answers before ===\n";

$old = a_draft( 'Example answered', 'Example Answered', 'example-answered', array( 'hue' => 'green' ) );
$def = WPCPM_Track_Store::get( $old );
$def['questions']['Stays'] = array( 'type' => 'url', 'label' => 'Your site', 'group' => 'project' );
$def['questions']['Kept']  = array( 'type' => 'text', 'label' => 'What the student wrote on', 'group' => 'project' );
WPCPM_Track_Store::save( $old, $def );
WPCPM_Track_Store::publish( $old );
unset( $def['questions']['Kept'] );
WPCPM_Track_Store::save( $old, $def );
WPCPM_Track_Store::publish( $old );
$says  = 'An earlier question of this track was saved under this name. What students answered then shows here once this question is published.';
$form  = form_of( open( group_page( $old, 'project' ) ), WPCPM_Track_Editor::ACTION_ADD );
$to    = press( array( 'wpcpm_column' => 'Kept', 'wpcpm_label' => 'Something else', 'wpcpm_type' => 'number' ) + $form );
$back  = open( $to );
$other = 'Students\' answers to an earlier question of this track are kept under this name, as "Text, one line". Choose that kind of answer, or another name.';
ck( 'a new question on it with another control is refused at that box, with the control it needs', array( isset( WPCPM_Track_Store::get( $old )['questions']['Kept'] ), has( plain( $back ), $other ) ? links_in( $back )['Kind of answer'] ?? '' : '', form_of( $back, WPCPM_Track_Editor::ACTION_ADD )['wpcpm_column'] ?? '' ), array( false, '#wpcpm_add_type', 'Kept' ) );
$to    = press( array( 'wpcpm_column' => 'Kept', 'wpcpm_label' => 'Something else', 'wpcpm_type' => 'text' ) + $form );
$page  = open( $to );
ck( 'with the same one it is added, and its page says that the earlier answers are in it', array( $to, has( plain( $page ), $says ), has( plain( open( question_page( $old, 'Stays' ) ) ), $says ) ), array( question_page( $old, 'Kept' ), true, false ) );
$to    = press( array( 'wpcpm_type' => 'checkbox' ) + form_of( $page, WPCPM_Track_Editor::ACTION_SAVE ) );
ck( 'nor does a Save change its control', array( WPCPM_Track_Store::get( $old )['questions']['Kept']['type'], links_in( open( $to ) )['Kind of answer'] ?? '' ), array( 'text', '#wpcpm_type' ) );
press( array( 'wpcpm_column' => 'Elsewhere', 'wpcpm_type' => 'url' ) + form_of( open( question_page( $old, 'Kept' ) ), WPCPM_Track_Editor::ACTION_SAVE ) );
$to    = press( array( 'wpcpm_column' => 'Kept' ) + form_of( open( question_page( $old, 'Elsewhere' ) ), WPCPM_Track_Editor::ACTION_SAVE ) );
ck( 'it may take another name, and a question of another control may not take this one', array( array_keys( WPCPM_Track_Store::get( $old )['questions'] ), links_in( open( $to ) )['Kind of answer'] ?? '' ), array( array( 'Stays', 'Elsewhere' ), '#wpcpm_type' ) );

echo "\n=== Remove this question ===\n";

$html  = open( question_page( $id, 'Talk #2' ) );
$text  = plain( $html );
$form  = form_of( $html, WPCPM_Track_Editor::ACTION_REMOVE );
$says  = 'Students stop seeing it when you next publish. What they wrote in it stays on their records.';
ck( 'it stands apart, its sentence before its button', array( array_keys( $form ), $form['wpcpm_question'] ?? '', false !== strpos( $text, $says ) && strpos( $text, $says ) < strrpos( $text, 'Remove this question' ), has( $html, 'data-wpcpm-confirm' ) ), array( array( '_wpnonce', '_wp_http_referer', 'action', 'track', 'wpcpm_question', WPCPM_Track_Editor::FIELD_PRINT, 'wpcpm_track_live' ), 'Talk #2', true, true ) );
ck( 'on a track never published it says that no student has seen it', has( plain( open( question_page( $draft, 'Pick' ) ) ), 'No student has seen this question.' ), true );
$asked = press( $form );
ck( 'it asks first, and names the question', array( has( $asked, 'die:<h1>Check before you go on</h1>' ), has( plain( $asked ), 'Question 3: what\'s "this" & that?' ), has( plain( $asked ), $says ), isset( WPCPM_Track_Store::get( $id )['questions']['Talk #2'] ) ), array( true, true, true, true ) );
$bent = array();
foreach ( ODD_COLUMNS as $column ) {
	$ask = form_of( press( form_of( open( question_page( $id, $column ) ), WPCPM_Track_Editor::ACTION_REMOVE ) ), WPCPM_Track_Editor::ACTION_REMOVE );
	if ( ( $ask['wpcpm_question'] ?? null ) !== $column ) { $bent[] = $column; }
}
ck( 'the page that asks carries every odd column letter for letter', $bent, array() );
$to = press( form_of( $asked, WPCPM_Track_Editor::ACTION_REMOVE ) );
ck( 'and the yes takes it out of the draft, not of the copy students have, and lands on its group', array( isset( WPCPM_Track_Store::get( $id )['questions']['Talk #2'] ), isset( WPCPM_Track_Store::published( $id )['questions']['Talk #2'] ), $to ), array( false, true, group_page( $id, 'onboarding' ) ) );

$GLOBALS['page'] = false;
$old = form_of( open( OLD . '&wpcpm_track=' . $draft ), WPCPM_Track_Editor::ACTION_REMOVE );
$to  = press( $old );
ck( 'while the dashboard\'s page is missing the old screen\'s Remove asks in the browser alone, as today', array( $to, count( WPCPM_Track_Store::get( $draft )['questions'] ) ), array( OLD . '&wpcpm_track=' . $draft, 1 ) );
$GLOBALS['page'] = true;

echo "\n=== The guide names what the pages say ===\n";

fresh_site();
learn_answers();
$fresh = a_draft( 'Example guide', 'Example Guide', 'example-guide', array( 'hue' => 'blue', 'learn_course_id' => 900, 'questions' => array( 'Pick' => array( 'type' => 'select', 'label' => 'Which one', 'group' => 'project', 'lead' => 'A heading', 'options' => array( 'A', 'B' ) ) ) ) );
$drawn = '';
foreach ( array_merge( array_values( every_page( $fresh ) ), array_values( every_page( track( 'design' ) ) ) ) as $address ) { $drawn .= ' ' . plain( open( $address ) ); }
$drawn .= ' ' . plain( open( press( array( 'wpcpm_label' => 'One more', 'wpcpm_type' => 'text' ) + form_of( open( group_page( $fresh, 'project' ) ), WPCPM_Track_Editor::ACTION_ADD ) ) ) );
WPCPM_Track_Invites::save( track( 'design' ), JOIN );
WPCPM_Track_Store::publish( $fresh );
$reworded = WPCPM_Track_Store::get( $fresh )['questions'];
$reworded[ array_key_first( $reworded ) ]['label'] = 'Which one now';
WPCPM_Track_Store::save( $fresh, array( 'hours_target' => 100, 'questions' => $reworded ) + WPCPM_Track_Store::get( $fresh ) );
foreach ( array_merge( array( T . '&wpcpm_track=' . track( 'design' ) ), array_values( every_page( $fresh ) ) ) as $address ) { $drawn .= ' ' . plain( open( $address ) ); }
// Its certificate: a rule and no place for the code, then all three in place and a student who waits for the code.
$certified = a_draft( 'Example code', 'Example Code', 'example-code', array( 'hue' => 'blue', 'questions' => array( 'Notes' => array( 'type' => 'text', 'label' => 'Your notes', 'group' => 'project' ) ) ) );
WPCPM_Track_Store::publish( $certified );
WPCPM_Track_Store::write_certificate( 'example-code', array( 'questions' => array( 'Notes' ) ) );
$drawn .= ' ' . plain( open( T . '&wpcpm_track=' . $certified ) );
$to = $save( $certified, 'Notes', array( 'wpcpm_read_only' => '1' ) );
$at = plain( open( $to ) );
ck( 'a question the certificate asks for cannot be handed to the program: refused at its box, and the draft keeps it', array( substr_count( $at, 'The certificate asks for this question, so a student has to be able to answer it: Notes.' ) >= 1, array_key_exists( 'read_only', WPCPM_Track_Store::get( $certified )['questions']['Notes'] ) ), array( true, false ) );
$placed = WPCPM_Track_Store::get( $certified );
$placed['questions']['Certificate code (Example code)'] = array( 'type' => 'text', 'label' => 'Certificate code', 'group' => 'wrapup', 'read_only' => true, 'hide_from_institution' => true );
WPCPM_Track_Store::save( $certified, $placed );
WPCPM_Track_Store::publish( $certified );
$GLOBALS['has_code']   = array( 'example-code' );
$GLOBALS['code_waits'] = array( 'example-code' => array( 7001 ) );
$drawn .= ' ' . plain( open( T . '&wpcpm_track=' . $certified ) );
unset( $GLOBALS['has_code'], $GLOBALS['code_waits'] );
$told  = '';
foreach ( array( '32-admin-tools' => array( 'Track Builder' ), '65-admin-steps-site' => array( 'Build and publish a new track', 'Change a track that is live', 'Replace or remove a track\'s course invitation link', 'Set a track\'s certificate', 'Change or remove a track\'s certificate', 'Take a track off the live site' ) ) as $file => $parts ) {
	foreach ( $parts as $part ) { $told .= preg_match( '/^### ' . preg_quote( $part, '/' ) . '$.*?(?=^### |\z)/ms', file_get_contents( dirname( __DIR__ ) . '/docs/sections/' . $file . '.md' ), $words ) ? $words[0] : " **$part**"; }
}
preg_match_all( '/\*\*(.+?)\*\*/', $told, $named );
// A heading of the guide itself, and names of the menu and of the email's page, which are not this tool's.
ck( 'the guide says what to press when the form or the draft has no place for the code', has( $told, 'If the page says that the form or the draft has no place for the code, press **Add the question to the form**.' ), true );
ck( 'the guide says of the page, and not of the site, that it does not show the certificate code: an Administrator reads it on a student\'s card', array( substr_count( $told, 'The page does not show it' ), has( $told, 'type the code and press **Set the code**. The page does not show it again.' ), has( str_replace( 'The site does not show a saved link', '', $told ), 'The site does not show' ) ), array( 2, true, false ) );
$ours = array_diff( array_unique( $named[1] ), array( 'If it goes wrong:', 'Track Builder', 'Emails' ) );
ck( 'every name in bold in its parts of the guide stands on a page of the Track Builder', array( count( $ours ) > 30, array_values( array_filter( $ours, static function ( $name ) use ( $drawn ) { return ! has( $drawn, $name ); } ) ) ), array( true, array() ) );

printf( "\n%s (%d checks)\n", 0 === $fails ? 'ALL PASS' : $fails . ' FAILED', $total );
exit( 0 === $fails ? 0 : 1 );
