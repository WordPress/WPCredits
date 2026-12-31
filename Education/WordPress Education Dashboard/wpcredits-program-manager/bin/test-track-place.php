<?php
/**
 * A question of a track goes where it belongs at once: one list of places on the form that adds one and on the question's
 * page, and the way to add several in a row (bin/stubs/tracks-world.php).
 *
 * Run from the plugin root:  php bin/test-track-place.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/temp-dir.php';
require_once __DIR__ . '/stubs/tracks-world.php';

/** The pages, their forms, and a press on one with what is typed over its boxes. */
function group_of( $id, $group, $more = '' ) { return DASH . '?wpcpm_view=tracks&wpcpm_track=' . $id . '&wpcpm_track_page=questions&wpcpm_group=' . $group . $more; }
function question_of( $id, $column ) { return DASH . '?wpcpm_view=tracks&wpcpm_track=' . $id . '&wpcpm_question=' . rawurlencode( $column ); }
function adding( $id, $group, $more = '' ) { return form_of( open( group_of( $id, $group, $more ) ), WPCPM_Track_Editor::ACTION_ADD ); }
function saving( $id, $column ) { return form_of( open( question_of( $id, $column ) ), WPCPM_Track_Editor::ACTION_SAVE ); }
/** The order of a group's questions as they are stored. */
function order( $id, $group ) { return array_map( 'strval', array_keys( array_filter( WPCPM_Track_Store::get( $id )['questions'], static function ( $spec ) use ( $group ) { return $group === $spec['group']; } ) ) ); }
/** The list of places a page draws: group => the words of its places, and the words of the one chosen. */
function places( $markup ) {
	if ( 1 !== preg_match( '#<select[^>]* name="wpcpm_place"[^>]*>(.*?)</select>#s', (string) $markup, $list ) ) { return array( array(), '' ); }
	$groups = array();
	$chosen = '';
	preg_match_all( '#<optgroup label="([^"]*)">(.*?)</optgroup>#s', $list[1], $found, PREG_SET_ORDER );
	foreach ( $found as $group ) {
		preg_match_all( '#<option value="([^"]*)"( selected)?>(.*?)</option>#s', $group[2], $options, PREG_SET_ORDER );
		foreach ( $options as $option ) {
			$words = html_entity_decode( $option[3], ENT_QUOTES );
			$groups[ html_entity_decode( $group[1], ENT_QUOTES ) ][] = $words;
			$chosen .= '' === $option[2] ? '' : html_entity_decode( $group[1], ENT_QUOTES ) . ': ' . $words;
		}
	}
	return array( $groups, $chosen );
}
function start( $group ) { return 'start-' . $group; }
function after( $column, $group = 'project' ) { return 'after-' . md5( $column ) . '-' . $group; }

$ask   = static function ( $words, $group = 'project', array $more = array() ) { return $more + array( 'type' => 'text', 'label' => $words, 'group' => $group ); };
$asks  = array(
	'One'   => $ask( 'First words', 'project', array( 'lead' => 'Exercise 1' ) ),
	'Two'   => $ask( 'Your notes' ),
	'Three' => $ask( 'Third words', 'project', array( 'lead' => 'Exercise 2' ) ),
	'Four'  => $ask( 'Your notes' ),
	'Intro' => $ask( 'Your introduction', 'onboarding' ),
);
$draft = static function ( array $questions, $key = 'example-key', array $more = array() ) { return a_draft( 'Example ' . $key, 'Status ' . $key, $key, $more + array( 'hue' => 'blue', 'questions' => $questions ) ); };

echo "\n=== The list on a question's page ===\n";

fresh_site();
$id   = $draft( $asks );
$page = open( question_of( $id, 'Two' ) );
$all  = array(
	'Onboarding' => array( 'At the start', 'After Your introduction' ),
	'Project'    => array( 'At the start', 'After First words', 'After Third words', 'After Exercise 2 - Your notes' ),
	'Wrap-up'    => array( 'At the start' ),
);
ck( 'it has every place by group, without the question itself, and the present one is chosen', places( $page ), array( $all, 'Project: After First words' ) );
ck( 'a question at the start of its group says so', places( open( question_of( $id, 'One' ) ) )[1], 'Project: At the start' );
ck( 'words that repeat have their heading before them', places( open( question_of( $id, 'One' ) ) )[0]['Project'], array( 'At the start', 'After Exercise 1 - Your notes', 'After Third words', 'After Exercise 2 - Your notes' ) );
ck( 'the box for the group is gone: the place says it', array( 1 === preg_match( '#<select[^>]* name="wpcpm_group"#', $page ), saving( $id, 'Two' )['wpcpm_group'] ?? '' ), array( false, 'project' ) );
$long = str_repeat( 'Long words ', 20 );
$id   = $draft( array( 'A' => $ask( 'Same' ), 'B' => $ask( 'Same' ), 'C' => $ask( $long ), 'D' => $ask( 'Last & "odd" <b>' ) ), 'example-odd' );
$here = places( open( question_of( $id, 'D' ) ) )[0]['Project'];
ck( 'words that repeat without a heading have the name their answers are kept under, and long ones are cut', array( array_slice( $here, 0, 3 ), mb_strlen( $here[3] ) <= 100, substr( $here[3], -3 ) ), array( array( 'At the start', 'After Same (A)', 'After Same (B)' ), true, '...' ) );
ck( 'and odd ones are words', places( open( question_of( $id, 'A' ) ) )[0]['Project'][3], 'After Last & "odd" <b>' );

/** What is said of a place that is not there. */
const GONE = 'The question it was to come after is not there any more: somebody moved or removed it. Choose its place again.';

echo "\n=== A question goes there at once ===\n";

$id   = $draft( $asks, 'example-go' );
$was  = WPCPM_Track_Store::get( $id );
$to   = press( array( 'wpcpm_place' => after( 'Three' ) ) + saving( $id, 'One' ) );
$now  = WPCPM_Track_Store::get( $id );
ksort( $was['questions'] );
$same = $now;
ksort( $same['questions'] );
ck( 'one Save puts it between two others, and changes nothing else', array( order( $id, 'project' ), $same === $was, $to ), array( array( 'Two', 'Three', 'One', 'Four' ), true, group_of( $id, 'project' ) . '#' . WPCPM_Tracks_View::row_id( 'One' ) ) );
press( array( 'wpcpm_place' => start( 'project' ) ) + saving( $id, 'Four' ) );
ck( 'or at the start', order( $id, 'project' ), array( 'Four', 'Two', 'Three', 'One' ) );
$to = press( array( 'wpcpm_place' => after( 'Intro', 'onboarding' ), 'wpcpm_label' => 'Other words' ) + saving( $id, 'Two' ) );
ck( 'or in another group, with what else was changed, and the person lands on it there', array( order( $id, 'project' ), order( $id, 'onboarding' ), WPCPM_Track_Store::get( $id )['questions']['Two'], $to ), array( array( 'Four', 'Three', 'One' ), array( 'Intro', 'Two' ), array( 'type' => 'text', 'label' => 'Other words', 'group' => 'onboarding' ), group_of( $id, 'onboarding' ) . '#' . WPCPM_Tracks_View::row_id( 'Two' ) ) );
press( array( 'wpcpm_place' => start( 'wrapup' ) ) + saving( $id, 'Two' ) );
ck( 'or in a group that has none yet', array( order( $id, 'onboarding' ), order( $id, 'wrapup' ) ), array( array( 'Intro' ), array( 'Two' ) ) );
press( array( 'wpcpm_place' => after( 'Three' ), 'wpcpm_column' => 'New name' ) + saving( $id, 'Four' ) );
ck( 'and with another name at the same time', order( $id, 'project' ), array( 'Three', 'New name', 'One' ) );

$held  = kept( $id );
$form  = saving( $id, 'New name' );
press( array( 'wpcpm_place' => start( 'wrapup' ) ) + saving( $id, 'Three' ) );
$moved = kept( $id );
press( $form );
ck( 'a Save that leaves the place alone moves nothing, though somebody moved another question meanwhile', array( $moved !== $held, kept( $id ) === $moved ), array( true, true ) );

$form = array( 'wpcpm_place' => after( 'One' ), 'wpcpm_help' => 'Typed help' ) + saving( $id, 'New name' );
WPCPM_Track_Store::save( $id, array( 'questions' => array_diff_key( WPCPM_Track_Store::get( $id )['questions'], array( 'One' => 1 ) ) ) + WPCPM_Track_Store::get( $id ) );
$held = kept( $id );
$back = open( press( $form ) );
ck( 'a place whose question is gone is refused at the list, which has the present place, and what was typed stays', array( kept( $id ) === $held, links_in( $back )['Place'] ?? '', has( plain( $back ), GONE ), places( $back )[1], saving_of( $back )['wpcpm_help'] ?? '' ), array( true, '#wpcpm_place', true, 'Project: At the start', 'Typed help' ) );
/** The Save form of a page that is drawn. */
function saving_of( $markup ) { return form_of( $markup, WPCPM_Track_Editor::ACTION_SAVE ); }
$back = open( press( array( 'wpcpm_place' => after( 'Three', 'wrapup' ), 'wpcpm_row' => 'Not A Row!' ) + saving( $id, 'New name' ) ) );
ck( 'a Save refused for something else comes back with the place that was chosen, and the next one takes it', array( places( $back )[1], array( press( array( 'wpcpm_row' => '' ) + saving_of( $back ) ), order( $id, 'wrapup' ) )[1] ), array( 'Wrap-up: After Third words', array( 'Three', 'New name', 'Two' ) ) );

echo "\n=== Two people ===\n";

$id   = $draft( $asks, 'example-two' );
$mine = saving( $id, 'Two' );
press( array( 'wpcpm_place' => after( 'Intro', 'onboarding' ) ) + saving( $id, 'Two' ) );
$back = open( press( array( 'wpcpm_place' => start( 'wrapup' ) ) + $mine ) );
ck( 'two places in two groups are one difference, and the list holds the second person\'s', array( places( $back )[1], has( plain( $back ), 'You both changed Place: the form holds your words there.' ), order( $id, 'onboarding' ) ), array( 'Wrap-up: At the start', true, array( 'Intro', 'Two' ) ) );
press( saving_of( $back ) );
ck( 'which the next Save keeps', order( $id, 'wrapup' ), array( 'Two' ) );
$mine = saving( $id, 'Two' );
press( array( 'wpcpm_place' => after( 'Intro', 'onboarding' ) ) + saving( $id, 'Two' ) );
$back = open( press( array( 'wpcpm_help' => 'More words' ) + $mine ) );
ck( 'a place only the first person changed stays theirs', array( places( $back )[1], has( plain( $back ), 'You both changed' ) ), array( 'Onboarding: After Your introduction', false ) );

/** Another person's change of a question's words. */
function save_words( $id, $column, $words ) { return press( array( 'wpcpm_label' => $words ) + saving( $id, $column ) ); }
$id   = $draft( $asks, 'example-away' );
$mine = array( 'wpcpm_place' => after( 'Three' ), 'wpcpm_help' => 'Typed help' ) + saving( $id, 'One' );
$add  = array( 'wpcpm_label' => 'Typed words', 'wpcpm_type' => 'text', 'wpcpm_place' => after( 'Three' ) ) + adding( $id, 'project' );
press( array( 'wpcpm_place' => start( 'wrapup' ) ) + saving( $id, 'Three' ) );
$held = kept( $id );
$back = open( press( $mine ) );
ck( 'a place that somebody took to another group meanwhile is gone: the question does not follow it, and what was typed stays', array( kept( $id ) === $held, links_in( $back )['Place'] ?? '', has( plain( $back ), GONE ), places( $back )[1], saving_of( $back )['wpcpm_help'] ?? '' ), array( true, '#wpcpm_place', true, 'Project: At the start', 'Typed help' ) );
$back = open( press( $add ) );
$form = form_of( $back, WPCPM_Track_Editor::ACTION_ADD );
ck( 'nor does a new one', array( kept( $id ) === $held, has( plain( $back ), GONE ), $form['wpcpm_label'] ?? '', $form['wpcpm_group'] ?? '' ), array( true, true, 'Typed words', 'project' ) );
$mine = array( 'wpcpm_place' => after( 'Three', 'wrapup' ) ) + saving( $id, 'One' );
press( array( 'wpcpm_place' => start( 'project' ) ) + saving( $id, 'Three' ) );
save_words( $id, 'One', 'Their words' );
$back = open( press( $mine ) );
ck( 'and when somebody changed the question too, the page that shows both says that the place is gone', array( has( plain( $back ), 'The form now holds their changes and yours' ), has( plain( $back ), GONE ), places( $back )[1] ), array( true, true, 'Project: After Third words' ) );

echo "\n=== The hours box ===\n";

$hours = array( 'type' => 'number', 'label' => 'Hours contributed', 'group' => 'hours', 'min' => 0, 'max' => 10000, 'step' => 1 );
$id    = $draft( array( 'Hours' => $hours ) + $asks, 'example-hours' );
$page  = open( question_of( $id, 'Hours' ) );
ck( 'the hours box has one place, which is said and not asked', array( places( $page ), has( plain( $page ), 'Place Total hours' ), saving( $id, 'Hours' )['wpcpm_group'] ?? '' ), array( array( array(), '' ), true, 'hours' ) );
ck( 'and no other question is offered that one', array_keys( places( open( question_of( $id, 'One' ) ) )[0] ), array( 'Onboarding', 'Project', 'Wrap-up' ) );
$old = $draft( array( 'Hours' => array( 'group' => 'project' ) + $hours, 'Lost' => $ask( 'Lost', 'hours' ) ), 'example-old' );
ck( 'an old draft\'s question in Total hours is shown where it is, and can be put right', array( places( open( question_of( $old, 'Lost' ) ) ), array( press( array( 'wpcpm_place' => start( 'wrapup' ) ) + saving( $old, 'Lost' ) ), order( $old, 'wrapup' ) )[1] ), array( array( array( 'Total hours' => array( 'Where it is now' ), 'Onboarding' => array( 'At the start' ), 'Project' => array( 'At the start', 'After Hours contributed' ), 'Wrap-up' => array( 'At the start' ) ), 'Total hours: Where it is now' ), array( 'Lost' ) ) );
ck( 'and so can the hours box that is not there', array( places( open( question_of( $old, 'Hours' ) ) ), array( press( array( 'wpcpm_place' => start( 'hours' ) ) + saving( $old, 'Hours' ) ), order( $old, 'hours' ) )[1] ), array( array( array( 'Project' => array( 'Where it is now' ), 'Total hours' => array( 'At the start' ) ), 'Project: Where it is now' ), array( 'Hours' ) ) );

echo "\n=== The form that adds ===\n";

$id   = $draft( $asks, 'example-add' );
$page = open( group_of( $id, 'project' ) );
ck( 'it has the same list, with the end of the group that is open chosen', array( places( $page ), has( plain( $page ), 'Its place in the form' ) ), array( array( array( 'Onboarding' => array( 'At the start', 'After Your introduction' ), 'Project' => array( 'At the start', 'After First words', 'After Exercise 1 - Your notes', 'After Third words', 'After Exercise 2 - Your notes' ), 'Wrap-up' => array( 'At the start' ) ), 'Project: After Exercise 2 - Your notes' ), true ) );
ck( 'the start of a group without a question', places( open( group_of( $id, 'wrapup' ) ) )[1], 'Wrap-up: At the start' );
$new = array( 'wpcpm_label' => 'New words', 'wpcpm_type' => 'text' );
press( array( 'wpcpm_label' => 'End' ) + $new + adding( $id, 'project' ) );
press( array( 'wpcpm_label' => 'Middle', 'wpcpm_place' => after( 'Two' ) ) + $new + adding( $id, 'project' ) );
press( array( 'wpcpm_label' => 'Top', 'wpcpm_place' => start( 'project' ) ) + $new + adding( $id, 'project' ) );
press( array( 'wpcpm_label' => 'Elsewhere', 'wpcpm_place' => after( 'Intro', 'onboarding' ) ) + $new + adding( $id, 'project' ) );
ck( 'the question goes where the list says', array( order( $id, 'project' ), order( $id, 'onboarding' ), WPCPM_Track_Store::get( $id )['questions']['Elsewhere']['group'] ?? '' ), array( array( 'Top', 'One', 'Two', 'Middle', 'Three', 'Four', 'End' ), array( 'Intro', 'Elsewhere' ), 'onboarding' ) );
ck( 'an address may choose the place', places( open( group_of( $id, 'project', '&wpcpm_place=' . after( 'Two' ) ) ) )[1], 'Project: After Exercise 1 - Your notes' );
ck( 'one that names a question that is gone, or nothing there is, chooses the end', array( places( open( group_of( $id, 'project', '&wpcpm_place=' . after( 'Gone' ) ) ) )[1], places( open( group_of( $id, 'project', '&wpcpm_place=nothing' ) ) )[1] ), array( 'Project: After End', 'Project: After End' ) );
$to   = press( array( 'wpcpm_place' => after( 'Intro', 'onboarding' ), 'wpcpm_label' => '' ) + $new + adding( $id, 'project' ) );
$back = open( $to );
ck( 'a refused one comes back to the page it was pressed on, with the place that was chosen', array( $to, places( $back )[1] ), array( group_of( $id, 'project' ) . '#wpcpm-questions-add-project', 'Onboarding: After Your introduction' ) );
$form = array( 'wpcpm_place' => after( 'End' ) ) + $new + adding( $id, 'project' );
WPCPM_Track_Store::save( $id, array( 'questions' => array_diff_key( WPCPM_Track_Store::get( $id )['questions'], array( 'End' => 1 ) ) ) + WPCPM_Track_Store::get( $id ) );
$form['wpcpm_place_drawn'] = '';
$back = open( press( $form ) );
ck( 'so does one whose place is gone, which says so at the list', array( links_in( $back )['Its place in the form'] ?? '', places( $back )[1], isset( WPCPM_Track_Store::get( $id )['questions']['New words'] ) ), array( '#wpcpm_add_place', 'Project: After Exercise 2 - Your notes', false ) );
$form['wpcpm_place_drawn'] = after( 'End' );
press( $form );
ck( 'but the end that was only left alone is still the end', array_slice( order( $id, 'project' ), -2 ), array( 'Four', 'New words' ) );

learn_has( 'example-course', 900, 'Example course', array( 'Project' => array( array( 903, 'Lesson three' ), array( 904, 'Lesson four' ) ) ) );
$id   = $draft( array( 'Asked' => $ask( 'Asked', 'project', array( 'learn_lesson_id' => 903, 'lead' => 'Lesson three' ) ), 'Later' => $ask( 'Later' ), 'Last' => $ask( 'Last' ) ), 'example-learn', array( 'learn_course_id' => 900 ) );
$rule = 'Under a lesson that has a question already, it goes after the last of them, unless you choose another place.';
ck( 'a lesson that has questions has a rule of its own, which the page says', has( plain( open( group_of( $id, 'project' ) ) ), $rule ), true );
press( array( 'wpcpm_label' => 'Beside', 'wpcpm_lesson' => '903' ) + $new + adding( $id, 'project' ) );
press( array( 'wpcpm_label' => 'Chosen', 'wpcpm_lesson' => '903', 'wpcpm_place' => after( 'Later' ) ) + $new + adding( $id, 'project' ) );
ck( 'left alone it goes after the lesson\'s last question, and a place that is chosen is kept', order( $id, 'project' ), array( 'Asked', 'Beside', 'Later', 'Chosen', 'Last' ) );

echo "\n=== Several in a row ===\n";

$id   = $draft( $asks, 'example-row' );
$page = open( press( array( 'wpcpm_label' => 'Row words', 'wpcpm_place' => after( 'One' ) ) + $new + adding( $id, 'project' ) ) );
$form = saving_of( $page );
$both = static function ( $markup ) { preg_match_all( '#<button type="submit" class="([^"]*)"[^>]*?(?: name="(\w+)" value="(\w+)")?[^>]*>(Save[^<]*)<#', $markup, $found, PREG_SET_ORDER ); return array_map( static function ( $button ) { return array( $button[4], $button[1], $button[2], $button[3] ); }, $found ); };
ck( 'the page of a question that was just added has a second button, and Save stays the filled one', $both( $page ), array( array( 'Save the question', 'wpcpm-btn', '', '' ), array( 'Save and add another', 'wpcpm-btn wpcpm-btn--secondary', 'wpcpm_next', 'add' ) ) );
ck( 'the page of any other question has none', $both( open( question_of( $id, 'Row words' ) ) ), array( array( 'Save the question', 'wpcpm-btn', '', '' ) ) );
$to   = press( array( 'wpcpm_help' => 'Typed help', 'wpcpm_next' => 'add' ) + $form );
$back = open( $to );
$card = element( $back, '<section class="wpcpm-ui-fold-card wpcpm-ui-card" id="wpcpm-questions-add-project"' );
ck( 'it saves, and opens the form that adds in the same group, with the place right after this question', array( WPCPM_Track_Store::get( $id )['questions']['Row words']['help'] ?? '', $to, places( $back )[1] ), array( 'Typed help', group_of( $id, 'project', '&wpcpm_place=' . after( 'Row words' ) ) . '#wpcpm-questions-add-project', 'Project: After Row words' ) );
ck( 'which says there that the question was saved, once on the page', array( has( plain( $card ), 'The question was saved.' ), substr_count( plain( $back ), 'The question was saved.' ) ), array( true, 1 ) );
press( array( 'wpcpm_label' => 'The next', 'wpcpm_type' => 'text' ) + form_of( $back, WPCPM_Track_Editor::ACTION_ADD ) );
ck( 'so the next one stands behind it', order( $id, 'project' ), array( 'One', 'Row words', 'The next', 'Two', 'Three', 'Four' ) );
$form = saving_of( open( press( array( 'wpcpm_label' => 'Once more', 'wpcpm_type' => 'text' ) + adding( $id, 'project' ) ) ) );
$back = open( press( array( 'wpcpm_next' => 'add', 'wpcpm_row' => 'Not A Row!' ) + $form ) );
ck( 'a refused Save keeps the button', count( $both( $back ) ), 2 );
$to   = press( array( 'wpcpm_next' => 'add', 'wpcpm_row' => '', 'wpcpm_place' => after( 'Intro', 'onboarding' ) ) + saving_of( $back ) );
ck( 'and a question that was put in another group takes the form along', $to, group_of( $id, 'onboarding', '&wpcpm_place=' . after( 'Once more', 'onboarding' ) ) . '#wpcpm-questions-add-onboarding' );

echo "\n=== The program's own tracks ===\n";

fresh_site();
$bad = array();
foreach ( array( '50h', '150h', 'dev', 'design' ) as $key ) {
	$id     = track( $key );
	$before = kept( $id );
	foreach ( WPCPM_Track_Store::get( $id )['questions'] as $column => $spec ) {
		$column = (string) $column;
		$page   = open( question_of( $id, $column ) );
		if ( 'hours' !== $spec['group'] ) {
			$drawn = places( $page );
			$words = array_merge( ...array_values( $drawn[0] ) );
			if ( '' === $drawn[1] || count( array_unique( $drawn[0]['Project'] ?? array() ) ) !== count( $drawn[0]['Project'] ?? array() ) || max( array_map( 'mb_strlen', $words ) ) > 180 ) { $bad[] = "$key $column drawn"; }
		}
		press( saving_of( $page ) );
		if ( kept( $id ) !== $before ) { $bad[] = "$key $column saved"; $before = kept( $id ); }
	}
}
ck( 'each question of each track has its place chosen, no two places read the same, and a Save that changes nothing changes nothing', $bad, array() );

echo "\n=== The old screen ===\n";

$GLOBALS['page'] = false;
$old = open( 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_track=' . track( 'design' ) . '&wpcpm_question=Hours' );
ck( 'while the dashboard has no page, the old screen asks for the group, as before', array( has( $old, 'name="wpcpm_group"' ), has( $old, 'wpcpm_place' ) ), array( true, false ) );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
