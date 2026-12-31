<?php
/**
 * What changed in a track, in the words its questions have: `WPCPM_Track_Changes`, which the pages Publish and History of
 * the Administrator Dashboard's Track Builder say it by.
 *
 * Run from the plugin root:  php bin/test-track-changes.php
 *
 * No WordPress, no network. Exit status 1 on any failure.
 *
 * @package WPCredits_Program_Manager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/temp-dir.php';
require_once __DIR__ . '/stubs/tracks-world.php';

fresh_site( false );

/** A copy of a track with these questions. */
function copy_of( array $questions, array $more = array() ) { return $more + array( 'label' => 'Example track', 'status' => 'Example Track', 'key' => 'example', 'hue' => 'blue', 'questions' => $questions ); }
/** A question of the group Project. */
function asks( $label, array $more = array() ) { return $more + array( 'type' => 'text', 'label' => $label, 'group' => 'project' ); }
/** What Publish says of two copies, line by line, as words. */
function said( array $was, array $is ) { return array_map( 'plain', WPCPM_Track_Changes::lines( $was, $is ) ); }
/** What History says of them. */
function short( array $was, array $is ) { return array_map( 'plain', WPCPM_Track_Changes::short_lines( $was, $is ) ); }

echo "== A question's name is its own words\n";

$one = copy_of( array( 'Slack Name' => asks( 'Your Slack name' ), 'Notes' => asks( 'Notes' ) ) );
ck( 'in quotes, without the name its answers are kept under', WPCPM_Track_Changes::names( $one ), array( 'Slack Name' => '"Your Slack name"', 'Notes' => '"Notes"' ) );
$notes = copy_of( array(
	'A notes' => asks( 'Your notes', array( 'lead' => 'First course' ) ),
	'A grade' => asks( 'Your grade' ),
	'B grade' => asks( 'Another grade', array( 'lead' => 'Second course' ) ),
	'B notes' => asks( 'Your notes' ),
) );
ck( 'with its heading, when several have the same words', WPCPM_Track_Changes::names( $notes ), array( 'A notes' => '"Your notes" under "First course"', 'A grade' => '"Your grade"', 'B grade' => '"Another grade"', 'B notes' => '"Your notes" under "Second course"' ) );
$plain = copy_of( array( 'x' => asks( 'Your notes', array( 'group' => 'onboarding' ) ), 'y' => asks( 'Your notes' ) ) );
ck( 'with its part of the form, where no heading stands over it', WPCPM_Track_Changes::names( $plain ), array( 'x' => '"Your notes" in Onboarding', 'y' => '"Your notes" in Project' ) );
$twins = copy_of( array( 'x' => asks( 'Your notes', array( 'lead' => 'A course' ) ), 'y' => asks( 'Your notes' ), 'z' => asks( 'Your notes', array( 'group' => 'wrapup' ) ) ) );
ck( 'and counted, where that is the same too', WPCPM_Track_Changes::names( $twins ), array( 'x' => '"Your notes" under "A course" (1 of 2)', 'y' => '"Your notes" under "A course" (2 of 2)', 'z' => '"Your notes" in Wrap-up' ) );
ck( 'one with no words has the name its answers are kept under, and says that it has none', WPCPM_Track_Changes::names( copy_of( array( 'Slack Name' => asks( ' ' ), 'Other' => array( 'type' => 'text' ) ) ) ), array( 'Slack Name' => '"Slack Name" (no words yet)', 'Other' => '"Other" (no words yet)' ) );
$design = WPCPM_Track_Changes::names( json_decode( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/tracks/seeds/design.json' ), true ) );
ck( 'the designer track\'s three questions with the words "Your notes" are three names', array( count( $design ), count( array_unique( $design ) ), array_values( preg_grep( '/^"Your notes"/', $design ) ) ), array( 49, 49, array( '"Your notes" under "Practical: Change Your Site\'s Global Styles"', '"Your notes" under "Practical: Customize with the Style Book"', '"Your notes" under "Practical: Apply Custom CSS in the Site Editor"' ) ) );

echo "== Publish: what a student reads, before and after\n";

$was = copy_of( array( 'q' => asks( 'Old words', array( 'help' => 'Old help', 'note' => 'Old note', 'lead' => 'Old heading', 'subgroup' => 'Old subheading' ) ) ) );
$is  = copy_of( array( 'q' => asks( 'New words', array( 'help' => 'New help', 'note' => 'New note', 'lead' => 'New heading', 'subgroup' => 'New subheading' ) ) ) );
ck( 'the question, its help, its note, its heading and its subheading: the old text and the new one', said( $was, $is )[0], '"New words" Question Before: "Old words" After: "New words" Help under the box Before: "Old help" After: "New help" Note after it Before: "Old note" After: "New note" Heading above it Before: "Old heading" After: "New heading" Subheading above it Before: "Old subheading" After: "New subheading"' );
$pair = static function ( array $before, array $after ) { return said( copy_of( array( 'q' => asks( 'Q', $before ) ) ), copy_of( array( 'q' => asks( 'Q', $after ) ) ) ); };
ck( 'a text that was not there is added, and one that is gone removed', array( $pair( array(), array( 'help' => 'New help' ) ), $pair( array( 'help' => 'Old help' ), array() ) ), array( array( '"Q" Help under the box Added: "New help"' ), array( '"Q" Help under the box Removed: "Old help"' ) ) );
ck( 'the choices, each in quotes', $pair( array( 'type' => 'select', 'options' => array( 'One', 'Two, or more' ) ), array( 'type' => 'select', 'options' => array( 'One', 'Three' ) ) ), array( '"Q" Choices Before: "One", "Two, or more" After: "One", "Three"' ) );

echo "== Publish: the rest in words\n";

$flags = array(
	'optional'              => array( 'No longer has to be answered.', 'Has to be answered now.' ),
	'required'              => array( 'Marked as required now.', 'No longer marked as required.' ),
	'hide_from_institution' => array( 'Hidden from institutions now.', 'Institutions can read it now.' ),
	'read_only'             => array( 'The program fills it in now: students see it and cannot change it.', 'Students fill it in themselves now.' ),
	'mono'                  => array( 'Its box is set for code now.', 'Its box is no longer set for code.' ),
);
$says  = array();
foreach ( array_keys( $flags ) as $flag ) { $says[ $flag ] = array_merge( $pair( array(), array( $flag => true ) ), $pair( array( $flag => true ), array() ) ); }
ck( 'each mark, given and taken away', $says, array_map( static function ( $two ) { return array_map( static function ( $line ) { return '"Q" ' . $line; }, $two ); }, $flags ) );
ck( 'one answer is enough: on the question the heading stands on, then on each question it counts for', array( $pair( array( 'lead' => 'Courses' ), array( 'lead' => 'Courses', 'one_answer' => true ) ), $pair( array( 'lead' => 'Courses', 'one_answer' => true ), array( 'lead' => 'Courses' ) ) ), array( array( '"Q" One answer is enough now for the questions under its heading.', 'Counts where one answer is enough, under "Courses": "Q"' ), array( '"Q" One answer is no longer enough for the questions under its heading.', 'No longer counts where one answer is enough, under "Courses": "Q"' ) ) );
ck( 'its limits, with what they were', $pair( array( 'type' => 'number', 'min' => 0, 'max' => 10 ), array( 'type' => 'number', 'max' => 20, 'step' => '0.5' ) ), array( '"Q" Lowest value: none, was 0 Highest value: 20, was 10 Step: 0.5, was none' ) );
ck( 'the length of an answer', $pair( array(), array( 'maxlength' => 80 ) ), array( '"Q" Length limit: 80, was none' ) );
ck( 'the kind of answer and the part of the form by their names on the screens', $pair( array(), array( 'type' => 'url', 'group' => 'wrapup' ) ), array( '"Q" Moved to the start of Wrap-up. Kind of answer: Web address, was Text, one line Group: Wrap-up, was Project' ) );
ck( 'its place on a row is one line, whatever holds it', $pair( array( 'row' => 'a' ), array( 'row' => 'b', 'stack' => true ) ), array( '"Q" Its place beside other questions changed.' ) );
ck( 'what no student reads says so', $pair( array( 'why' => 'Example' ), array( 'why' => 'Example two', 'airtable_type' => 'multilineText', 'learn_lesson_id' => 902 ) ), array( '"Q" Learn lesson: 902, was none Its developer note changed. No student reads it. How its answers are kept changed.' ) );
ck( 'and nothing the site does not know is printed by its own name', $pair( array(), array( 'odd_thing' => 'x' ) ), array( '"Q" Something else about it changed.' ) );
$all = array_diff( WPCPM_Track_Definition::QUESTION_PROPERTIES, array( 'label' ) );
ck( 'every property a question can have has words of its own', array_values( array_filter( $all, static function ( $property ) use ( $pair ) { return 'options' === $property ? false : has( implode( ' ', $pair( array(), array( $property => in_array( $property, WPCPM_Track_Definition::FLAGS, true ) ? true : 'x' ) ) ), 'Something else' ); } ) ), array() );

echo "== Publish: added, removed and moved\n";

$q = array( 'a' => asks( 'A' ), 'b' => asks( 'B' ), 'c' => asks( 'C' ), 'd' => asks( 'D', array( 'group' => 'wrapup' ) ) );
ck( 'added and removed, by their words: the new one\'s and the one\'s that was live', said( copy_of( $q ), copy_of( array_diff_key( $q, array( 'b' => 1 ) ) + array( 'e' => asks( 'E' ), 'f' => asks( 'F' ) ) ) ), array( 'Added: "E", "F"', 'Removed: "B"' ) );
ck( 'moved: after which question, or to the start of its part of the form', array( said( copy_of( $q ), copy_of( array( 'b' => $q['b'], 'c' => $q['c'], 'a' => $q['a'], 'd' => $q['d'] ) ) ), said( copy_of( $q ), copy_of( array( 'c' => $q['c'], 'a' => $q['a'], 'b' => $q['b'], 'd' => $q['d'] ) ) ) ), array( array( '"A" Moved after "C".' ), array( '"C" Moved to the start of Project.' ) ) );
ck( 'moved and changed is one line of the list', said( copy_of( $q ), copy_of( array( 'b' => $q['b'], 'a' => asks( 'A, new' ), 'c' => $q['c'], 'd' => $q['d'] ) ) ), array( '"A, new" Moved after "B". Question Before: "A" After: "A, new"' ) );
$years = array( '2025' => asks( 'A' ), '2026' => asks( 'B' ) );
$away = array( 'a' => asks( 'A', array( 'group' => 'onboarding' ) ), 'b' => asks( 'B', array( 'group' => 'onboarding' ) ) ) + $q;
ck( 'one that went to another part of the form says after which question it stands there, though its place in the list is the same', said( copy_of( $away ), copy_of( array_replace( $away, array( 'b' => $q['b'] ) ) ) ), array( '"B" Moved to the start of Project. Group: Project, was Onboarding' ) );
ck( 'and behind which one', said( copy_of( array( 'x' => asks( 'X', array( 'group' => 'wrapup' ) ), 'y' => asks( 'Y' ) ) ), copy_of( array( 'x' => asks( 'X', array( 'group' => 'wrapup' ) ), 'y' => asks( 'Y', array( 'group' => 'wrapup' ) ) ) ) ), array( '"Y" Moved after "X". Group: Wrap-up, was Project' ) );
$three = array( 'a' => $away['a'], 'b' => $q['b'], 'c' => $q['c'] );
$taken = copy_of( array( 'a' => $away['a'], 'c' => asks( 'C', array( 'group' => 'onboarding' ) ), 'b' => $q['b'] ) );
ck( 'and no question that stayed where it was is said to have moved, on History neither', array( said( copy_of( $three ), $taken ), short( copy_of( $three ), $taken ) ), array( array( '"C" Moved after "A". Group: Onboarding, was Project' ), array( '"C": Group' ) ) );
$other = copy_of( array( 'b' => $q['b'], 'c' => $q['c'], 'a' => $away['a'] ) );
$same  = 'The questions are stored in another order. Students see the same form.';
ck( 'an order that changes no part of the form is said as such', array( said( copy_of( $three ), $other ), short( copy_of( $three ), $other ) ), array( array( $same ), array( $same ) ) );
$anew = static function ( array $new, array $gone = array( 'b' => 1 ) ) use ( $q ) { return said( copy_of( $q ), copy_of( array_diff_key( $q, $gone ) + $new ) ); };
$says = ' is a new question, though its words are those of one that is removed: earlier answers do not show in it.';
ck( 'one that was removed and added in the same words is a new question, and the page says what that means', $anew( array( 'b2' => asks( ' B ' ) ) ), array( 'Added: "B"', 'Removed: "B"', '"B"' . $says ) );
ck( 'each of several, by its name', $anew( array( 'b2' => asks( 'B', array( 'lead' => 'New' ) ), 'b3' => asks( 'B', array( 'group' => 'wrapup' ) ), 'e' => asks( 'E' ) ) ), array( 'Added: "B" under "New", "B" in Wrap-up, "E"', 'Removed: "B"', '"B" under "New"' . $says, '"B" in Wrap-up' . $says ) );
ck( 'one in the words of a question that stays, or in no words, is no such thing', array( $anew( array( 'e' => asks( 'A' ) ) ), said( copy_of( array( 'a' => asks( 'A' ), 'm' => asks( '' ) ) ), copy_of( array( 'a' => asks( 'A' ), 'n' => asks( '' ) ) ) ) ), array( array( 'Added: "A" in Project (2 of 2)', 'Removed: "B"' ), array( 'Added: "n" (no words yet)', 'Removed: "m" (no words yet)' ) ) );
ck( 'a name that is a number is a name like any other', array( said( copy_of( $years ), copy_of( array_reverse( $years, true ) ) ), short( copy_of( $years ), copy_of( array( '2026' => asks( 'B2' ) ) ) ) ), array( array( '"A" Moved after "B".' ), array( 'Removed: "A"', '"B2": Question' ) ) );
ck( 'the changes stand in the order of the form', array_map( static function ( $line ) { return strtok( $line, ' ' ); }, said( copy_of( $q ), copy_of( array( 'd' => asks( 'D2', array( 'group' => 'wrapup' ) ), 'b' => asks( 'B2' ), 'a' => asks( 'A2' ), 'c' => $q['c'] ) ) ) ), array( '"B2"', '"A2"', '"D2"' ) );
ck( 'questions that would stand under another heading are named by their words too', said( copy_of( array( 'a' => asks( 'A', array( 'lead' => 'Courses' ) ), 'b' => asks( 'B' ) ) ), copy_of( array( 'b' => asks( 'B' ), 'a' => asks( 'A', array( 'lead' => 'Courses' ) ) ) ) ), array( '"A" Moved after "B".', 'Under no heading instead of "Courses": "B"' ) );

echo "== Publish: the track itself\n";

$old = copy_of( $q, array( 'hours_target' => 100, 'course_url' => 'https://learn.wordpress.org/course/example-one/', 'learn_course_id' => 900 ) );
$new = copy_of( $q, array( 'label' => 'Example track two', 'hue' => 'cyan', 'learn_course_id' => 901, 'course_url' => 'https://learn.wordpress.org/course/example-two/', 'sponsors' => array( 'spoEXAMPLE0000001' ), 'partners_narrative' => 'Example words.' ) );
ck( 'its name before and after, the short ones with what they were, and the rest as changed', said( $old, $new ), array( 'The track Name Before: "Example track" After: "Example track two" Course page on Learn WordPress: https://learn.wordpress.org/course/example-two/, was https://learn.wordpress.org/course/example-one/ Learn course ID: 901, was 900 Hours target: none, was 100 Color of its tag changed. Partners changed. Partners\' narrative changed.' ) );
ck( 'no partner\'s key is printed', has( implode( ' ', said( $old, $new ) ), 'spoEXAMPLE' ), false );
ck( 'a certificate rule is no change that is listed', said( $old, array( 'certificate' => array( 'questions' => array( 'a' ), 'hours' => 77 ) ) + $old ), array() );

echo "== History: short lines, the questions named the same way\n";

ck( 'the track, added, removed, moved, and each question with what changed of it', short( copy_of( $q, array( 'hours_target' => 100 ) ), copy_of( array( 'c' => $q['c'], 'a' => asks( 'A, new', array( 'help' => 'Help', 'row' => 'x', 'stack' => true ) ), 'd' => $q['d'], 'e' => asks( 'E' ) ), array( 'label' => 'New name' ) ) ), array( 'The track: Name, Hours target', 'Added: "E"', 'Removed: "B"', 'Moved: "A, new"', '"A, new": Question, Help under the box, Its place beside other questions' ) );
ck( 'two copies that are the same say nothing on either page', array( said( $old, $old ), short( $old, $old ) ), array( array(), array() ) );

echo "== The words are read as text\n";

$bad  = '<b>bold</b> & "more"';
$line = implode( '', WPCPM_Track_Changes::lines( copy_of( array( 'a' => asks( 'A' ), 'b' => asks( 'B' ) ) ), copy_of( array( 'a' => asks( $bad, array( 'lead' => $bad, 'help' => $bad, 'type' => 'select', 'options' => array( $bad ) ) ), 'c<i>' => asks( '' ) ), array( 'label' => $bad ) ) ) );
$tiny = implode( '', WPCPM_Track_Changes::short_lines( copy_of( array( 'a' => asks( 'A' ) ) ), copy_of( array( 'a' => asks( $bad ), 'c<i>' => asks( '' ) ) ) ) );
ck( 'markup in a question, a heading, a help text, a choice, the track\'s name or a name kept for answers stays text', array( has( $line . $tiny, '<b>' ), has( $line . $tiny, '<i>' ), substr_count( $line, '&lt;b&gt;bold&lt;/b&gt; &amp; &quot;more&quot;' ) >= 6, has( $tiny, '&quot;c&lt;i&gt;&quot; (no words yet)' ) ), array( false, false, true, true ) );

echo "== The program's four tracks: no question is named by the name its answers are kept under\n";

$leaked = array();
foreach ( array( '150h', '50h', 'dev', 'design' ) as $key ) {
	$seed = json_decode( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/tracks/seeds/' . $key . '.json' ), true );
	$next = $seed;
	foreach ( $next['questions'] as $column => $spec ) { $next['questions'][ $column ]['help'] = 'Example help.'; }
	$next['questions'] = array_reverse( $next['questions'], true );
	$short             = short( $seed, $next );
	$long              = said( $seed, $next );
	$empty             = short( $seed, array( 'questions' => array() ) + $seed );
	$names             = WPCPM_Track_Changes::names( $seed );
	if ( count( array_unique( $names ) ) !== count( $seed['questions'] ) ) { $leaked[] = $key . ': two questions have one name'; }
	foreach ( $seed['questions'] as $column => $spec ) {
		$column = trim( $column );
		if ( has( implode( ' ', $names ), $column ) ) { continue; }
		if ( has( implode( ' ', array_merge( $short, $long, $empty ) ), $column ) ) { $leaked[] = $key . ': ' . $column; }
	}
	if ( array( '"' ) !== array_values( array_unique( array_map( static function ( $line ) { return $line[0]; }, preg_grep( '/^(Added|Removed|Moved|Under|Counts|No longer counts)/', $long, PREG_GREP_INVERT ) ) ) ) ) { $leaked[] = $key . ': a line without a name'; }
}
ck( 'whatever changes in them', $leaked, array() );

printf( "\n%s (%d checks)\n", 0 === $fails ? 'ALL PASS' : $fails . ' FAILED', $total );
exit( 0 === $fails ? 0 : 1 );
