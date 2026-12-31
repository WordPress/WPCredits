<?php
/**
 * Whether a student has to answer a question of a track is one choice on the question's page, kept in the two properties
 * it always was (bin/stubs/tracks-world.php).
 *
 * Run from the plugin root:  php bin/test-track-answer.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/temp-dir.php';
require_once __DIR__ . '/stubs/tracks-world.php';

/** A question's page, its form, and a Save of it with what is typed over its boxes. */
function question_of( $id, $column ) { return DASH . '?wpcpm_view=tracks&wpcpm_track=' . $id . '&wpcpm_question=' . rawurlencode( $column ); }
function drawn( $id, $column ) { return form_of( open( question_of( $id, $column ) ), WPCPM_Track_Editor::ACTION_SAVE ); }
function save( $id, $column, array $typed ) { return press( $typed + drawn( $id, $column ) ); }
/** The two properties of a question as they are stored: `required`, `optional`, both or none. */
function owed( $id, $column ) { return array_keys( array_filter( array_intersect_key( WPCPM_Track_Store::get( $id )['questions'][ $column ] ?? array(), array( 'required' => 1, 'optional' => 1 ) ) ) ); }
/** The choice as a page draws it: the words of the ones there are, and the one that is chosen. */
function choice( $markup ) {
	preg_match_all( '#<input type="radio"[^>]*id="(wpcpm_must-\w+)"[^>]*value="(\w+)"( checked)?[^>]*><span class="wpcpm-ui-choice__text"><span[^>]*>(.*?)</span>#s', $markup, $found );
	return array( array_combine( $found[2], array_map( 'plain', $found[4] ) ), array_values( array_intersect_key( $found[2], array_filter( $found[3] ) ) ) );
}

$asks  = array(
	'Plain'  => array( 'type' => 'text', 'label' => 'Plain', 'group' => 'project' ),
	'Marked' => array( 'type' => 'text', 'label' => 'Marked', 'group' => 'project', 'required' => true ),
	'Free'   => array( 'type' => 'text', 'label' => 'Free', 'group' => 'project', 'optional' => true ),
	'Tick'   => array( 'type' => 'checkbox', 'label' => 'Tick', 'group' => 'project' ),
	'Must'   => array( 'type' => 'checkbox', 'label' => 'Must', 'group' => 'project', 'required' => true ),
	'Loose'  => array( 'type' => 'checkbox', 'label' => 'Loose', 'group' => 'project', 'optional' => true ),
	WPCPM_Student_Report_Form::ALUMNI_EMAIL => array( 'type' => 'email', 'label' => 'Your own email', 'group' => 'wrapup', 'hide_from_institution' => true ),
);
$draft = static function ( array $questions, $key = 'example-key' ) { return a_draft( 'Example ' . $key, 'Status ' . $key, $key, array( 'hue' => 'blue', 'questions' => $questions ) ); };

echo "\n=== One choice ===\n";

fresh_site();
$id    = $draft( $asks );
$page  = open( question_of( $id, 'Plain' ) );
$three = array( 'yes' => 'Yes', 'required' => 'Yes, and "Required" stands beside it', 'optional' => 'No, it may stay empty' );
$two   = array( 'required' => 'Yes, and "Required" stands beside it', 'optional' => 'No, it may stay unticked' );
ck( 'the page asks once, in three answers, with what each means for the student under it', array( choice( $page ), has( plain( $page ), 'Does the student have to answer it? Nobody is stopped from saving. The row stays To do until it is answered.' ) ), array( array( $three, array( 'yes' ) ), true ) );
ck( 'the two ticks that could contradict each other are gone', array_intersect( array( 'wpcpm_required', 'wpcpm_optional' ), array_keys( drawn( $id, 'Marked' ) ) ), array() );
ck( 'each question shows the choice that is stored', array( choice( open( question_of( $id, 'Marked' ) ) )[1], choice( open( question_of( $id, 'Free' ) ) )[1] ), array( array( 'required' ), array( 'optional' ) ) );

$page = open( question_of( $id, 'Tick' ) );
ck( 'a tick box, which holds nothing back unless it is marked, has two', array( choice( $page ), choice( open( question_of( $id, 'Must' ) ) )[1], choice( open( question_of( $id, 'Loose' ) ) )[1] ), array( array( $two, array( 'optional' ) ), array( 'required' ), array( 'optional' ) ) );
$says = array(
	'Tick'  => 'Does the student have to tick it? Nobody is stopped from saving. With "Yes", the row stays To do until the box is ticked; with "No", only when the row holds nothing but tick boxes with "No".',
	'Loose' => 'Does the student have to tick it? Nobody is stopped from saving. With "Yes", the row stays To do until the box is ticked; with "No", the row does not wait for it and may read Optional.',
);
ck( 'and one sentence for each that is true for it', array( has( plain( $page ), $says['Tick'] ), has( plain( open( question_of( $id, 'Must' ) ) ), $says['Tick'] ), has( plain( open( question_of( $id, 'Loose' ) ) ), $says['Loose'] ) ), array( true, true, true ) );
$fields = WPCPM_Track_Store::get( $id )['questions'];
$state  = static function ( array $names, array $values, array $over = array() ) use ( $fields ) { return WPCPM_Student_Report_Form::proof_state( $names, array_replace_recursive( $fields, $over ), $values, array() ); };
$plain  = array( 'Plain' => 'x' );
ck( 'with "Yes" the student\'s form waits for it, whatever else is answered', array( $state( array( 'Plain', 'Must' ), $plain ), $state( array( 'Must' ), array() ), $state( array( 'Tick', 'Must' ), array( 'Tick' => true ) ), $state( array( 'Plain', 'Must' ), $plain + array( 'Must' => true ) ) ), array( 'todo', 'todo', 'todo', 'done' ) );
ck( 'with "No" it waits only in a row of such boxes alone', array( $state( array( 'Plain', 'Tick' ), $plain ), $state( array( 'Free', 'Tick' ), array() ), $state( array( 'Tick' ), array() ), $state( array( 'Tick' ), array( 'Tick' => true ) ) ), array( 'done', 'optional', 'todo', 'done' ) );
ck( 'and one that a track said may stay empty never holds a row back', array( $state( array( 'Plain', 'Loose' ), $plain ), $state( array( 'Loose' ), array() ), $state( array( 'Tick', 'Loose' ), array() ) ), array( 'done', 'optional', 'optional' ) );
ck( 'any other question holds its row until it is answered', $state( array( 'Plain' ), array() ), 'todo' );
ck( 'the alumni email, which holds nothing back either, has the same two answers', choice( open( question_of( $id, WPCPM_Student_Report_Form::ALUMNI_EMAIL ) ) ), array( array_diff_key( $three, array( 'yes' => 1 ) ), array( 'optional' ) ) );

echo "\n=== Kept in the same two properties ===\n";

$held = kept( $id );
$same = array();
foreach ( array_keys( $asks ) as $column ) { save( $id, $column, array() ); if ( kept( $id ) !== $held ) { $same[] = $column; } }
ck( 'a Save that changes nothing changes nothing, whatever is stored', $same, array() );
// "None" is stored as no lesson or as the number 0, and the box is a list, a number while Learn is down, or not there for a track with no course.
$zero  = array( 'None' => array( 'type' => 'text', 'learn_lesson_id' => 0, 'label' => 'None', 'group' => 'project' ) );
$none  = array( 'no course' => $draft( $zero, 'no-course' ) );
$on    = array( 'hue' => 'blue', 'learn_course_id' => 950, 'questions' => $zero );
$none += array( 'the lessons' => a_draft( 'Example read', 'Status read', 'example-read', $on ), 'Learn down' => a_draft( 'Example down', 'Status down', 'example-down', array( 'learn_course_id' => 951 ) + $on ) );
learn_has( 'example-read', 950, 'Example course', array( 'Practice' => array( array( 952, 'Say it' ) ) ) );
$left  = array();
$boxes = array();
foreach ( $none as $what => $one ) {
	$was            = kept( $one );
	$boxes[ $what ] = drawn( $one, 'None' )['wpcpm_learn_lesson_id'] ?? 'no box';
	save( $one, 'None', array() );
	$left[ $what ] = kept( $one ) === $was;
}
ck( 'nor does it take away a lesson that is stored as the number 0', array( $boxes, $left ), array( array( 'no course' => 'no box', 'the lessons' => '0', 'Learn down' => '' ), array_fill_keys( array_keys( $none ), true ) ) );
save( $none['the lessons'], 'None', array( 'wpcpm_learn_lesson_id' => '952' ) );
ck( 'a lesson that is chosen there is kept', WPCPM_Track_Store::get( $none['the lessons'] )['questions']['None']['learn_lesson_id'] ?? null, 952 );
$to = array();
foreach ( array( 'Plain', 'Marked', 'Free' ) as $column ) { foreach ( array( 'required', 'optional', 'yes' ) as $must ) { save( $id, $column, array( 'wpcpm_must' => $must ) ); $to[ $column ][ $must ] = owed( $id, $column ); } }
ck( 'each answer is kept as the property it always was', $to, array_fill_keys( array( 'Plain', 'Marked', 'Free' ), array( 'required' => array( 'required' ), 'optional' => array( 'optional' ), 'yes' => array() ) ) );
save( $id, 'Tick', array( 'wpcpm_must' => 'required' ) );
$on = owed( $id, 'Tick' );
save( $id, 'Tick', array( 'wpcpm_must' => 'optional' ) );
ck( 'a tick box is marked, or has neither', array( $on, owed( $id, 'Tick' ) ), array( array( 'required' ), array() ) );
save( $id, 'Tick', array( 'wpcpm_type' => 'text' ) );
ck( 'made into another kind of question, it may still stay empty, as the page said', owed( $id, 'Tick' ), array( 'optional' ) );

echo "\n=== Two people ===\n";

$id   = $draft( array( 'Plain' => $asks['Plain'] ), 'example-two' );
$mine = drawn( $id, 'Plain' );
save( $id, 'Plain', array( 'wpcpm_must' => 'required' ) );
$back = open( press( array( 'wpcpm_must' => 'optional' ) + $mine ) );
ck( 'two answers at once are one difference, and the form holds the second person\'s', array( choice( $back )[1], has( plain( $back ), 'You both changed Does the student have to answer it?: the form holds your words there.' ) ), array( array( 'optional' ), true ) );
press( form_of( $back, WPCPM_Track_Editor::ACTION_SAVE ) );
ck( 'which the next Save keeps', owed( $id, 'Plain' ), array( 'optional' ) );
$mine = drawn( $id, 'Plain' );
save( $id, 'Plain', array( 'wpcpm_must' => 'required' ) );
$back = open( press( array( 'wpcpm_help' => 'More words' ) + $mine ) );
ck( 'an answer only the first person changed stays theirs', array( choice( $back )[1], has( plain( $back ), 'You both changed' ) ), array( array( 'required' ), false ) );
$back = open( save( $id, 'Plain', array( 'wpcpm_must' => 'optional', 'wpcpm_row' => 'Not A Row!' ) ) );
ck( 'a refused Save comes back with the answer that was chosen', array( choice( $back )[1], owed( $id, 'Plain' ) ), array( array( 'optional' ), array( 'required' ) ) );


$id   = $draft( array( 'Loose' => $asks['Loose'], 'Tick' => $asks['Tick'] ), 'example-loose' );
$mine = drawn( $id, 'Loose' );
save( $id, 'Loose', array( 'wpcpm_must' => 'required' ) );
$back = open( press( array( 'wpcpm_help' => 'More words' ) + $mine ) );
ck( 'nor is a tick box\'s answer undone by one nobody touched, though it is kept in the other property', array( choice( $back )[1], has( plain( $back ), 'You both changed' ) ), array( array( 'required' ), false ) );
press( form_of( $back, WPCPM_Track_Editor::ACTION_SAVE ) );
ck( 'and the next Save keeps both people\'s', array( owed( $id, 'Loose' ), WPCPM_Track_Store::get( $id )['questions']['Loose']['help'] ?? '' ), array( array( 'required' ), 'More words' ) );
$mine = drawn( $id, 'Tick' );
save( $id, 'Tick', array( 'wpcpm_help' => 'Their words' ) );
$back = open( press( array( 'wpcpm_type' => 'text' ) + $mine ) );
ck( 'one made into another kind of question may still stay empty, as its page said', array( choice( $back )[1], has( plain( $back ), 'You both changed' ) ), array( array( 'optional' ), false ) );

$id = $draft( array( 'Loose' => $asks['Loose'], 'Plain' => $asks['Plain'] ), 'example-whole' );
WPCPM_Track_Store::publish( $id );
$mine = drawn( $id, 'Loose' );
press( array( 'wpcpm_confirmed' => '1' ) + form_of( open( question_of( $id, 'Loose' ) ), WPCPM_Track_Editor::ACTION_REMOVE ) );
press( form_of( open( press( $mine ) ), WPCPM_Track_Editor::ACTION_ADD ) );
ck( 'a tick box put back from an old page keeps what it was published with', array( owed( $id, 'Loose' ), WPCPM_Track_Store::state( $id ) ), array( array( 'optional' ), 'published' ) );

echo "\n=== One answer is enough ===\n";

$one   = 'One answer is enough for the questions under this heading';
$id    = $draft( array( 'First' => array( 'lead' => 'Complete one of these' ) + $asks['Plain'], 'Second' => $asks['Plain'], 'Under' => array( 'subgroup' => 'A subheading' ) + $asks['Plain'] ), 'example-one' );
$draws = static function ( $column ) use ( &$id, $one ) { return has( plain( open( question_of( $id, $column ) ) ), $one ); };
ck( 'only a question with a heading or a subheading over it is asked that', array( $draws( 'First' ), $draws( 'Second' ), $draws( 'Under' ) ), array( true, false, true ) );
save( $id, 'First', array( 'wpcpm_one_answer' => '1' ) );
$under = 'Nobody is stopped from saving. One answer is enough for the questions under "Complete one of these", so the row stays To do until one of them is answered.';
ck( 'the questions under such a heading say what is true for them', array( has( plain( open( question_of( $id, 'First' ) ) ), $under ), has( plain( open( question_of( $id, 'Second' ) ) ), $under ), has( plain( open( question_of( $id, 'Under' ) ) ), $under ) ), array( true, true, false ) );
$back = open( save( $id, 'First', array( 'wpcpm_lead' => '' ) ) );
ck( 'a heading taken away under it is refused at the tick, which is still there to be cleared', array( links_in( $back )[ $one ] ?? '', has( $back, 'id="wpcpm_one_answer"' ) ), array( '#wpcpm_one_answer', true ) );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
