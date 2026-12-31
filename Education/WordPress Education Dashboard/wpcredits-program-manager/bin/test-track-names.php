<?php
/**
 * Nobody has to guess a name on the Track Builder: the hours box and the contribution team, which have one name each, the
 * name a question's answers are kept under, and a new track's status and key (bin/stubs/tracks-world.php).
 *
 * Run from the plugin root:  php bin/test-track-names.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/temp-dir.php';
require_once __DIR__ . '/stubs/tracks-world.php';

/** A group of a track's questions, and one question's page. */
function group_of( $id, $group ) { return DASH . '?wpcpm_view=tracks&wpcpm_track=' . $id . '&wpcpm_track_page=questions&wpcpm_group=' . $group; }
function question_of( $id, $column ) { return DASH . '?wpcpm_view=tracks&wpcpm_track=' . $id . '&wpcpm_question=' . rawurlencode( $column ); }
/** A draft with these questions, on a status and a key of its own. */
function draft( $key, array $questions = array() ) { return a_draft( 'Example ' . $key, 'Status ' . $key, $key, array( 'hue' => 'blue', 'questions' => $questions ) ); }
/** A track's draft questions, and one of them; null when there is none. */
function asks_of( $id ) { return WPCPM_Track_Store::get( $id )['questions']; }
function asked( $id, $column ) { return asks_of( $id )[ $column ] ?? null; }
/** Add a question with the form of a group, with what is typed over its boxes. */
function add( $id, array $typed, $group = 'project' ) { return press( $typed + form_of( open( group_of( $id, $group ) ), WPCPM_Track_Editor::ACTION_ADD ) ); }
/** Save a question's page with what is typed over its boxes. */
function save( $id, $column, array $typed ) { return press( $typed + form_of( open( question_of( $id, $column ) ), WPCPM_Track_Editor::ACTION_SAVE ) ); }
/** The names of the boxes somebody can type or choose in. */
function boxes_in( $markup ) { return preg_match_all( '#<(?:input(?![^>]*type="hidden")|textarea|select)[^>]* name="([^"]+)"#', (string) $markup, $found ) ? $found[1] : array(); }

echo "\n=== The hours box ===\n";

fresh_site();
$id   = draft( 'example-key' );
$page = open( group_of( $id, 'hours' ) );
$card = element( $page, '<section class="wpcpm-ui-fold-card wpcpm-ui-card" id="wpcpm-questions-add-hours"' );
$form = form_of( $page, WPCPM_Track_Editor::ACTION_ADD );
ck( 'a track without it has one sentence and the button, and nothing to type or to know', array( plain( $card ), boxes_in( $card ), has( plain( $page ), 'No questions in this group.' ), has( plain( $page ), 'Add a question' ) ), array( 'The hours box This track has no hours box yet: the box where a student writes how many hours they have logged so far. Add the hours box', array(), false, false ) );
$to = press( $form );
ck( 'the button adds it with the name, the kind, the words and the limits the live tracks have', asked( $id, 'Hours' ), array( 'type' => 'number', 'label' => 'Hours contributed', 'group' => 'hours', 'help' => 'The total you have logged so far.', 'min' => 0, 'max' => 10000, 'step' => 1, 'airtable_type' => 'number' ) );
$live = asked( track( '150h' ), 'Hours' );
ck( 'which are those of the four original tracks', array_intersect_key( asked( $id, 'Hours' ), $live ) == $live, true );
$page = open( $to );
ck( 'and shows it in Total hours, where the button is gone', array( $to, sentence( said_on( $page ) ), forms_of( $page, WPCPM_Track_Editor::ACTION_ADD ), 1 === substr_count( $page, 'data-wpcpm-column="Hours"' ) ), array( group_of( $id, 'hours' ) . '#wpcpm-question-' . md5( 'Hours' ), 'The hours box was added. Students see it once the track is published. Go to Publish.', array(), true ) );
$held = kept( $id );
$back = open( press( $form ) );
ck( 'pressed again on a page from before, it says that the track has it, and nothing changes', array( kept( $id ) === $held, sentence( said_on( $back ) ) ), array( true, 'This track has its hours box already.' ) );
WPCPM_Track_Store::publish( $id );
ck( 'the track can be published with it, and the student\'s 150 hours fit', array( WPCPM_Track_Store::state( $id ), has( open( DASH . '?wpcpm_view=tracks&wpcpm_track=' . $id . '&wpcpm_track_page=preview' ), 'max="10000"' ) ), array( 'published', true ) );
$secret                        = WPCPM_Track_Store::get( $id );
$secret['questions']['Hours'] += array( 'hide_from_institution' => true );
$secret['questions']['Stays']  = array( 'type' => 'text', 'label' => 'Stays', 'group' => 'project' );
WPCPM_Track_Store::save( $id, $secret );
WPCPM_Track_Store::publish( $id );
press( form_of( open( question_of( $id, 'Hours' ) ), WPCPM_Track_Editor::ACTION_REMOVE ) + array( 'wpcpm_confirmed' => '1' ) );
press( form_of( open( group_of( $id, 'hours' ) ), WPCPM_Track_Editor::ACTION_ADD ) );
ck( 'hours that institutions were not to read stay kept from them when the box comes back', asked( $id, 'Hours' )['hide_from_institution'] ?? false, true );
$own = draft( 'example-own', array( 'Hours' => array( 'type' => 'number', 'label' => 'Hours so far', 'group' => 'hours', 'help' => 'Count them all.', 'min' => 1, 'max' => 300, 'step' => '0.5', 'hide_from_institution' => true ), 'Stays' => array( 'type' => 'text', 'label' => 'Stays', 'group' => 'project' ) ) );
WPCPM_Track_Store::publish( $own );
press( form_of( open( question_of( $own, 'Hours' ) ), WPCPM_Track_Editor::ACTION_REMOVE ) + array( 'wpcpm_confirmed' => '1' ) );
$to = press( form_of( open( group_of( $own, 'hours' ) ), WPCPM_Track_Editor::ACTION_ADD ) );
ck( 'a box that was published comes back as it was, its words and limits too, and the page says so', array( asked( $own, 'Hours' ), sentence( said_on( open( $to ) ) ) ), array( WPCPM_Track_Store::published( $own )['questions']['Hours'], 'The hours box is back on the draft, with the words and limits it was published with.' ) );
ck( 'and it leaves nothing to publish, though it is alone in its group', array( WPCPM_Track_Store::state( $own ), array_keys( asks_of( $own ) ) ), array( 'published', array( 'Hours', 'Stays' ) ) );
$odd = draft( 'example-odd', array( 'Lab hours' => array( 'type' => 'text', 'label' => 'Lab hours', 'group' => 'hours' ) ) );
$page = open( group_of( $odd, 'hours' ) );
ck( 'an older draft that keeps another question there still lists it, with the button under it', array( has( $page, 'data-wpcpm-column="Lab hours"' ), count( forms_of( $page, WPCPM_Track_Editor::ACTION_ADD ) ) ), array( true, 1 ) );
press( form_of( $page, WPCPM_Track_Editor::ACTION_ADD ) );
ck( 'and gets its box all the same', array_keys( asks_of( $odd ) ), array( 'Lab hours', 'Hours' ) );
$GLOBALS['page'] = false;
$old = draft( 'example-old' );
press( array( 'wpcpm_column' => 'Hours', 'wpcpm_label' => 'Hours', 'wpcpm_type' => 'number' ) + forms_of( open( OLD . '&wpcpm_track=' . $old ), WPCPM_Track_Editor::ACTION_ADD )[0] );
ck( 'the old screen in wp-admin adds it as it always did', array( asked( $old, 'Hours' )['max'], asked( $old, 'Hours' )['label'] ), array( 100, 'Hours' ) );
$GLOBALS['page'] = true;

echo "\n=== The contribution team ===\n";

$id   = draft( 'example-teams' );
$to   = add( $id, array( 'wpcpm_label' => 'Your team', 'wpcpm_type' => 'team', 'wpcpm_column' => 'Whatever stands here' ) );
ck( 'it gets its name by itself, whatever stands in the box', array( array_keys( asks_of( $id ) ), $to ), array( array( 'Main Contribution Team' ), question_of( $id, 'Main Contribution Team' ) ) );
$page = open( $to );
$sets = form_of( $page, WPCPM_Track_Editor::ACTION_SAVE );
ck( 'on its page the name is a fact and no box, as the hours box\'s is, and goes with the form', array( has( plain( $page ), 'Answers are kept under Main Contribution Team' ), in_array( 'wpcpm_column', boxes_in( $page ), true ), $sets['wpcpm_column'] ?? '', in_array( 'wpcpm_column', boxes_in( open( question_of( $odd, 'Hours' ) ) ), true ) ), array( true, false, 'Main Contribution Team', false ) );
save( $id, 'Main Contribution Team', array( 'wpcpm_type' => 'text' ) );
ck( 'made into another kind of question, it leaves the name to the tracks that ask for the team', array_keys( asks_of( $id ) ), array( 'Main Contribution Team - example-teams' ) );
$id = draft( 'example-twice' );
add( $id, array( 'wpcpm_label' => 'Your team', 'wpcpm_type' => 'team' ) );
$back = open( add( $id, array( 'wpcpm_label' => 'Another team', 'wpcpm_type' => 'team', 'wpcpm_column' => '' ) ) );
$says = 'This track asks for the contribution team already, in "Your team". A track asks for it once.';
ck( 'a second one is refused at its kind, in words that say so', array( count( asks_of( $id ) ), has( plain( $back ), $says ), links_in( $back )['Kind of answer'] ?? '' ), array( 1, true, '#wpcpm_add_type' ) );
add( $id, array( 'wpcpm_label' => 'Your city', 'wpcpm_type' => 'text', 'wpcpm_column' => 'City' ) );
$back = open( save( $id, 'City', array( 'wpcpm_type' => 'team' ) ) );
ck( 'and so it is when another question is made into one on its page', array( asked( $id, 'City' )['type'], has( plain( $back ), $says ), links_in( $back )['Kind of answer'] ?? '' ), array( 'text', true, '#wpcpm_type' ) );
$id = draft( 'example-city', array( 'City' => array( 'type' => 'text', 'label' => 'Your city', 'group' => 'project' ) ) );
save( $id, 'City', array( 'wpcpm_type' => 'team' ) );
ck( 'the first one made so takes the name too', array( array_keys( asks_of( $id ) ), asks_of( $id )['Main Contribution Team']['type'] ?? '' ), array( array( 'Main Contribution Team' ), 'team' ) );
$taken = draft( 'example-taken', array( 'Main Contribution Team' => array( 'type' => 'text', 'label' => 'Which team is it?', 'group' => 'project' ) ) );
$back  = open( add( $taken, array( 'wpcpm_label' => 'Your team', 'wpcpm_type' => 'team', 'wpcpm_column' => 'X' ) ) );
ck( 'another question on that name is named, so that it can give the name up', array( count( asks_of( $taken ) ), has( plain( $back ), 'The contribution team is kept under a name that another question of this track has: "Which team is it?". Give that question another name, or remove it.' ) ), array( 1, true ) );
$GLOBALS['page'] = false;
$old = draft( 'example-older' );
press( array( 'wpcpm_column' => 'Team', 'wpcpm_label' => 'Your team', 'wpcpm_type' => 'team' ) + forms_of( open( OLD . '&wpcpm_track=' . $old ), WPCPM_Track_Editor::ACTION_ADD )[1] );
ck( 'the old screen in wp-admin refuses another name as it always did', asks_of( $old ), array() );
$GLOBALS['page'] = true;

echo "\n=== The name a question's answers are kept under ===\n";

$id   = draft( 'example-names' );
$page = open( group_of( $id, 'project' ) );
$add  = form_of( $page, WPCPM_Track_Editor::ACTION_ADD );
$more = element( $page, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" id="wpcpm-questions-add-more"' );
$hint = 'Leave it empty and the site makes the name from the question\'s words. It is fixed once the track is published.';
ck( 'the form that adds a question asks for it under More settings, closed, and it may stay empty', array( boxes_in( $more ), has( plain( $more ), 'Answers are kept under ' . $hint ), has( $more, 'required' ), $add['wpcpm_column'] ?? 'none' ), array( array( 'wpcpm_column' ), true, false, '' ) );
$to = add( $id, array( 'wpcpm_label' => 'What is your  dog\'s name? "Rex" & <3' ) );
ck( 'left empty, it is made from the question\'s words', array( array_keys( asks_of( $id ) ), $to ), array( array( 'What is your dog\'s name? "Rex" & <3' ), question_of( $id, 'What is your dog\'s name? "Rex" & <3' ) ) );
/** The name the site makes for these words, on this track or on a new draft of its own. */
$made = static function ( $words, $track = 0 ) { static $n = 0; $track = $track ?: draft( 'made-' . ++$n ); $had = array_keys( asks_of( $track ) ); add( $track, array( 'wpcpm_label' => $words ) ); return array_values( array_map( 'strval', array_diff( array_keys( asks_of( $track ) ), $had ) ) ); };
$long = str_repeat( 'Żółw i jeż ', 40 );
$name = $made( $long )[0] ?? '';
ck( 'cut to the length a name may have, in letters', array( mb_strlen( $name ), '' !== $name && 0 === strpos( $long, $name ) ), array( 255, true ) );
ck( 'the same words a second time on this track get its key, then a number', array( $made( 'What is your dog\'s name? "Rex" & <3', $id ), $made( 'WHAT IS YOUR dog\'s name? "Rex" & <3', $id ) ), array( array( 'What is your dog\'s name? "Rex" & <3 - example-names' ), array( 'WHAT IS YOUR dog\'s name? "Rex" & <3 - example-names 2' ) ) );
$first = $made( $long )[0] ?? '';
ck( 'and a long one with a key at its end is no longer than a name may be', array( mb_strlen( $first ) <= 255, 1 === preg_match( '/ - made-\d+$/', $first ) ), array( true, true ) );
draft( 'example-drafts', array( 'Your city' => array( 'type' => 'text', 'label' => 'X', 'group' => 'project' ) ) );
$live = (string) array_keys( asks_of( track( '150h' ) ) )[3];
ck( 'words another track has as a name get this track\'s key, whether it is live or a draft', array( $made( $live, $id ), $made( 'Your city', $id ) ), array( array( $live . ' - example-names' ), array( 'Your city - example-names' ) ) );
$left = draft( 'example-left', array( 'Your pet' => array( 'type' => 'text', 'label' => 'Pet', 'group' => 'project' ), 'Stays' => array( 'type' => 'text', 'label' => 'Stays', 'group' => 'project' ) ) );
WPCPM_Track_Store::publish( $left );
press( form_of( open( question_of( $left, 'Your pet' ) ), WPCPM_Track_Editor::ACTION_REMOVE ) + array( 'wpcpm_confirmed' => '1' ) );
WPCPM_Track_Store::publish( $left );
ck( 'so do words under which students answered a question that is gone, here or on another track', array( $made( 'Your pet', $left ), $made( 'Your pet', $id ) ), array( array( 'Your pet - example-left' ), array( 'Your pet - example-names' ) ) );
ck( 'and words that are a number, or a name the program keeps for itself', array( $made( '2024', $id ), $made( 'Status', $id ) ), array( array( '2024 - example-names' ), array( 'Status - example-names' ) ) );
$to = add( $id, array( 'wpcpm_label' => "Who codes? \u{1F469}\u{200D}\u{1F4BB}\u{2060} You" ) );
ck( 'a character nobody sees is not in it, as in a joined emoji, so the question can be opened', array( isset( asks_of( $id )["Who codes? \u{1F469}\u{1F4BB} You"] ), form_of( open( $to ), WPCPM_Track_Editor::ACTION_SAVE )['wpcpm_label'] ?? '' ), array( true, "Who codes? \u{1F469}\u{200D}\u{1F4BB}\u{2060} You" ) );
$back = open( add( $id, array( 'wpcpm_label' => "\u{200D}\u{2060}" ) ) );
ck( 'and words that hold nothing else are no words', array( links_in( $back )['Question'] ?? '', isset( asks_of( $id )[''] ) ), array( '#wpcpm_add_label', false ) );
ck( 'words that read as a certificate code\'s name, or as one the alumni program has, are said to be a question', array( $made( 'Certificate code (Example University)?' ), $made( ' certificate CODE (any)' ), $made( 'Alumni Program: mentoring opt-in' ), $made( 'Permanent contact email' ), $made( 'Alumni program: personal email, or none' ) ), array( array( 'Question: Certificate code (Example University)?' ), array( 'Question: certificate CODE (any)' ), array( 'Question: Alumni Program: mentoring opt-in' ), array( 'Question: Permanent contact email' ), array( 'Alumni program: personal email, or none' ) ) );
add( $id, array( 'wpcpm_label' => 'Your code', 'wpcpm_column' => 'Certificate code (Example University)' ) );
ck( 'typed, such a name stays as it is, for a certificate', isset( asks_of( $id )['Certificate code (Example University)'] ), true );
$held = asks_of( $id );
$back = open( add( $id, array( 'wpcpm_label' => 'Which team?', 'wpcpm_type' => 'text', 'wpcpm_column' => 'Main Contribution Team' ) ) );
$says = 'The name "Main Contribution Team" is for the question that asks for the contribution team. Type another name, or leave the box empty and the site makes one.';
ck( 'the contribution team\'s name typed for another kind of answer is refused at its box', array( asks_of( $id ) === $held, has( plain( $back ), $says ), links_in( $back )['Answers are kept under'] ?? '' ), array( true, true, '#wpcpm_add_column' ) );
$back = open( save( $id, 'Status - example-names', array( 'wpcpm_column' => 'Main Contribution Team' ) ) );
ck( 'on a question\'s page too', array( asks_of( $id ) === $held, has( plain( $back ), $says ), links_in( $back )['Answers are kept under'] ?? '' ), array( true, true, '#wpcpm_column' ) );
ck( 'no two of them share a name with another track', array_values( array_filter( array_keys( asks_of( $id ) ), static function ( $column ) use ( $id ) { return array() !== WPCPM_Track_Questions::owners( $column, WPCPM_Track_Store::others( $id ) ); } ) ), array() );
$back = open( add( $id, array( 'wpcpm_label' => ' ' ) ) );
ck( 'without words there is no name, and the words are asked for', array( links_in( $back )['Question'] ?? '', substr_count( $back, 'aria-invalid="true"' ) ), array( '#wpcpm_add_label', 1 ) );
save( $id, 'Your pet - example-names', array( 'wpcpm_column' => ' ', 'wpcpm_label' => 'Your first pet' ) );
ck( 'emptied on a draft question\'s page, it is made again, from the words of that Save', array( isset( asks_of( $id )['Your first pet'] ), isset( asks_of( $id )['Your pet - example-names'] ) ), array( true, false ) );
save( $id, 'Your first pet', array( 'wpcpm_column' => '' ) );
ck( 'and its own name is no other question\'s', isset( asks_of( $id )['Your first pet'] ), true );

echo "\n=== A name other tracks use ===\n";

$tells = static function ( $n ) { return ( 1 === $n ? '1 other track keeps' : $n . ' other tracks keep' ) . ' answers under this name, so a student who changes tracks keeps the answer. To share the name, press the button again. For a name of its own, leave the box empty.'; };
$id    = draft( 'example-shares' );
$many  = count( WPCPM_Track_Questions::owners( $live, WPCPM_Track_Store::others( $id ) ) );
$to    = add( $id, array( 'wpcpm_label' => 'Asked here too', 'wpcpm_column' => $live ) );
$back  = open( $to );
$form  = form_of( $back, WPCPM_Track_Editor::ACTION_ADD );
ck( 'somebody who types one is told before it is kept, at the box, in the open fold', array( $many > 1, asks_of( $id ), has( plain( $back ), $tells( $many ) ), links_in( $back )['Answers are kept under'] ?? '', 1 === preg_match( '#<details(?=[^>]* id="wpcpm-questions-add-more")(?=[^>]* open)#', $back ), $form['wpcpm_column'] ?? '' ), array( true, array(), true, '#wpcpm_add_column', true, $live ) );
press( $form );
ck( 'the same press again keeps it', array_keys( asks_of( $id ) ), array( $live ) );
draft( 'example-solo', array( 'Only here' => array( 'type' => 'text', 'label' => 'Only here', 'group' => 'project' ) ) );
$told = form_of( open( add( $id, array( 'wpcpm_label' => 'And this', 'wpcpm_column' => (string) array_keys( asks_of( track( '150h' ) ) )[4] ) ) ), WPCPM_Track_Editor::ACTION_ADD );
$back = open( press( array( 'wpcpm_column' => 'Only here' ) + $told ) );
ck( 'another such name typed on the way is told about too', array( count( asks_of( $id ) ), has( plain( $back ), $tells( 1 ) ) ), array( 1, true ) );
add( $id, array( 'wpcpm_label' => 'Mine', 'wpcpm_column' => 'Mine alone' ) );
$back = open( save( $id, 'Mine alone', array( 'wpcpm_column' => 'Only here' ) ) );
ck( 'so is one typed on a question\'s page', array( isset( asks_of( $id )['Mine alone'] ), has( plain( $back ), $tells( 1 ) ), links_in( $back )['Answers are kept under'] ?? '' ), array( true, true, '#wpcpm_column' ) );
press( form_of( $back, WPCPM_Track_Editor::ACTION_SAVE ) );
ck( 'which keeps it at the second press', array( isset( asks_of( $id )['Mine alone'] ), asks_of( $id )['Only here']['label'] ?? '' ), array( false, 'Mine' ) );
$had = kept( $id );
$to  = save( $id, 'Only here', array() );
ck( 'a question that shares its name already is saved without a word of it', array( kept( $id ) === $had, sentence( said_on( open( $to ) ) ) ), array( true, 'The question was saved. Students see it once the track is published. Go to Publish.' ) );
$back = open( add( $id, array( 'wpcpm_label' => 'Again', 'wpcpm_column' => 'Only here' ) ) );
ck( 'and a name this track has itself is refused, as before', array( count( asks_of( $id ) ), has( plain( $back ), 'This track already has a question saved under that name. Choose another name.' ) ), array( 2, true ) );
$GLOBALS['page'] = false;
$old  = draft( 'example-asked' );
$form = forms_of( open( OLD . '&wpcpm_track=' . $old ), WPCPM_Track_Editor::ACTION_ADD )[1];
press( array( 'wpcpm_column' => '', 'wpcpm_label' => 'No name' ) + $form );
press( array( 'wpcpm_column' => 'Only here', 'wpcpm_label' => 'Shared at once' ) + $form );
ck( 'the old screen in wp-admin asks for a name, and says who shares it on the question\'s page alone', array( array_keys( asks_of( $old ) ), has( plain( open( OLD . '&wpcpm_track=' . $old ) ), 'Saved under' ) ), array( array( 'Only here' ), true ) );
$GLOBALS['page'] = true;

echo "\n=== A shared question that gets a name of its own ===\n";
$pick  = array( 'type' => 'select', 'label' => 'Pick one', 'group' => 'project', 'options' => array( 'Example One' ) );
$wide  = str_repeat( 'w', 250 );
$other = array( 'wpcpm_options' => "Example One\r\nExample Two" );
draft( 'example-lends', array( 'A choice ' => $pick, $wide => $pick, 'Certificate code (Example)' => $pick ) );
$id = draft( 'example-forks', array( 'A choice ' => $pick, $wide => $pick, 'Certificate code (Example)' => $pick, 'Other' => array( 'type' => 'text', 'label' => 'Other', 'group' => 'project' ) ) );
save( $id, 'A choice ', $other );
save( $id, $wide, $other );
save( $id, 'Certificate code (Example)', $other );
ck( 'with other choices it takes the track\'s key at its end, within the length a name may have', array_map( 'strval', array_keys( asks_of( $id ) ) ), array( 'A choice  - example-forks', str_repeat( 'w', 239 ) . ' - example-forks', 'Question: Certificate code (Example) - example-forks', 'Other' ) );
$id = draft( 'example-fork-two', array( 'A choice ' => $pick, 'a choice  - example-fork-two' => array( 'type' => 'text', 'label' => 'Other', 'group' => 'project' ) ) );
save( $id, 'A choice ', $other );
ck( 'and a number when that name is taken', array_keys( asks_of( $id ) ), array( 'A choice  - example-fork-two 2', 'a choice  - example-fork-two' ) );

echo "\n=== A question that is off the draft and still on the live site ===\n";
$city  = array( 'type' => 'select', 'label' => 'Your city', 'help' => 'Where you study.', 'lead' => 'Example heading', 'one_answer' => true, 'options' => array( 'Example One', 'Example Two' ), 'group' => 'project', 'hide_from_institution' => true );
$text  = array( 'type' => 'text', 'label' => 'Your pet', 'group' => 'project' );
$first = array( 'type' => 'text', 'label' => 'Your name', 'lead' => 'About you', 'group' => 'project' );
$lives = array( 'First name' => $first, 'Home town of mine' => $city, 'Pet' => $text, 'Song' => array( 'label' => 'Your song' ) + $text );
/** A live track of these questions, off which this one is taken; what else the draft changes goes over it. */
$gone  = static function ( $key, $column, array $over = array() ) use ( $lives ) {
	$id = draft( $key, $lives );
	WPCPM_Track_Store::publish( $id );
	press( form_of( open( question_of( $id, $column ) ), WPCPM_Track_Editor::ACTION_REMOVE ) + array( 'wpcpm_confirmed' => '1' ) );
	WPCPM_Track_Store::save( $id, array_replace( WPCPM_Track_Store::get( $id ), array( 'questions' => array_replace( asks_of( $id ), $over ) ) ) );
	return $id;
};
$again   = array( 'wpcpm_label' => 'Your town', 'wpcpm_type' => 'select', 'wpcpm_column' => 'Home town of mine', WPCPM_Track_Names::FIELD_TOLD => 'Home town of mine' );
$back_on = $gone( 'example-back', 'Home town of mine' );
$to      = add( $back_on, $again );
$here    = asked( $back_on, 'Home town of mine' );
ck( 'added again under its name, it is back with the choices and settings students have now, in the words typed', array( $here['options'] ?? array(), $here['help'] ?? '', $here['hide_from_institution'] ?? false, $here['label'] ?? '' ), array( array( 'Example One', 'Example Two' ), 'Where you study.', true, 'Your town' ) );
ck( 'its heading comes back with it, and "one answer is enough", so that the questions after it stand under them again', array( $here['lead'] ?? '', $here['one_answer'] ?? false, WPCPM_Track_Headings::between( WPCPM_Track_Store::published( $back_on ), WPCPM_Track_Store::get( $back_on ) ) ), array( 'Example heading', true, array() ) );
ck( 'and it stands where it stands on the live site', array_keys( asks_of( $back_on ) ), array_keys( $lives ) );
ck( 'and the page says what came back', sentence( said_on( open( $to ) ) ), 'The question is back on the draft, with the choices and settings it has on the live site.' );
$name = $gone( 'example-first', 'First name' );
add( $name, array( 'wpcpm_label' => 'Your name', 'wpcpm_type' => 'text', 'wpcpm_column' => 'First name', WPCPM_Track_Names::FIELD_TOLD => 'First name' ) );
ck( 'the first question of the group is the first again', array_keys( asks_of( $name ) ), array_keys( $lives ) );
ck( 'and in the same words, the draft is what students see, with nothing to publish', WPCPM_Track_Store::state( $name ), 'published' );
$form = form_of( open( group_of( $gone( 'example-place', 'Home town of mine' ), 'project' ) ), WPCPM_Track_Editor::ACTION_ADD );
press( $again + array( 'wpcpm_place' => WPCPM_Track_Place::after( 'Pet', 'project' ) ) + $form );
ck( 'a place that is chosen is where it goes', array_keys( asks_of( (int) $form['track'] ) ), array( 'First name', 'Pet', 'Home town of mine', 'Song' ) );
$other = $gone( 'example-moved', 'Home town of mine', array( 'First name' => array( 'group' => 'wrapup' ) + $first ) );
add( $other, $again );
$off = $gone( 'example-off', 'Home town of mine' );
WPCPM_Track_Store::save( $off, array( 'questions' => array_diff_key( asks_of( $off ), array( 'First name' => 1 ) ) ) + WPCPM_Track_Store::get( $off ) );
add( $off, $again );
ck( 'with the question before it in another group, or off the draft too, it goes to the end', array( array_keys( asks_of( $other ) ), array_keys( asks_of( $off ) ) ), array( array( 'First name', 'Pet', 'Song', 'Home town of mine' ), array( 'Pet', 'Song', 'Home town of mine' ) ) );
$hand = $gone( 'example-hand', 'Home town of mine', array( 'Pet' => $text + array( 'subgroup' => 'Example heading' ) ) );
add( $hand, $again );
$here = asked( $hand, 'Home town of mine' );
ck( 'a heading somebody gave to another question meanwhile is not there twice', array( isset( $here['lead'] ), isset( $here['one_answer'] ), $here['help'] ?? '', asked( $hand, 'Pet' )['subgroup'] ), array( false, false, 'Where you study.', 'Example heading' ) );
WPCPM_Track_Store::save( $back_on, array( 'questions' => array( 'Pet' => $text ) ) + WPCPM_Track_Store::get( $back_on ) );
$page = open( add( $back_on, array( 'wpcpm_type' => 'text' ) + $again ) );
ck( 'as another kind of question it is refused at its kind, as before', array( array_keys( asks_of( $back_on ) ), has( plain( $page ), 'Choose that kind of answer, or another name.' ), links_in( $page )['Kind of answer'] ?? '' ), array( array( 'Pet' ), true, '#wpcpm_add_type' ) );

echo "\n=== A new track and a copy ===\n";

/** Press Create the track, or Make the copy, with what is typed. */
$new  = static function ( array $typed ) { return press( $typed + form_of( open( DASH . '?wpcpm_view=tracks&wpcpm_new=1' ), WPCPM_Track_Builder::ACTION_NEW ) ); };
$copy = static function ( $from, array $typed ) { return press( $typed + form_of( open( DASH . '?wpcpm_view=tracks&wpcpm_duplicate=' . $from ), WPCPM_Track_Builder::ACTION_DUPLICATE ) ); };
/** The track a press made: its name, status and key; null when it made none. */
$is   = static function ( $to ) { $made = preg_match( '/wpcpm_track=(\d+)/', $to, $at ) ? WPCPM_Track_Store::get( (int) $at[1] ) : null; return $made ? array( $made['label'], $made['status'], $made['key'] ) : null; };

ck( 'a name is all a new track needs', $is( $new( array( 'wpcpm_label' => 'Example Track of Żółty Łoś' ) ) ), array( 'Example Track of Żółty Łoś', 'Example Track of Żółty Łoś', 'example-track-of-zol' ) );
ck( 'what somebody types is kept as typed', $is( $new( array( 'wpcpm_label' => 'Example two', 'wpcpm_status' => 'Example Two Status', 'wpcpm_key' => 'ex-2' ) ) ), array( 'Example two', 'Example Two Status', 'ex-2' ) );
ck( 'a key that is taken gets a number, within its length', array( $is( $new( array( 'wpcpm_label' => 'Example Track of Zolta' ) ) )[2] ?? '', $is( $new( array( 'wpcpm_label' => 'Ex 2' ) ) )[2] ?? '' ), array( 'example-track-of-z-2', 'ex-2-2' ) );
ck( 'so does one that the site keeps for one of its own tracks', $is( $new( array( 'wpcpm_label' => 'Dev' ) ) )[2] ?? '', 'dev-2' );
ck( 'and a name without a letter the key can hold gets one all the same', array( $is( $new( array( 'wpcpm_label' => '日本語' ) ) )[2] ?? '', $is( $new( array( 'wpcpm_label' => 'Q' ) ) )[2] ?? '' ), array( 'track', 'track-q' ) );
ck( 'a name that is a word the program keeps as a status gets a status of its own', array( $is( $new( array( 'wpcpm_label' => 'Paused' ) ) ), $is( $new( array( 'wpcpm_label' => 'interested' ) ) ) ), array( array( 'Paused', 'Paused track', 'paused-2' ), array( 'interested', 'interested track', 'interested' ) ) );
$new( array( 'wpcpm_label' => 'Example graduate', 'wpcpm_status' => 'Graduate track', 'wpcpm_key' => 'graduate-track' ) );
ck( 'with a number when that is taken too', $is( $new( array( 'wpcpm_label' => 'Graduate' ) ) )[1] ?? '', 'Graduate track 2' );
$long = str_repeat( 'Example long name ', 6 );
$made = array( $is( $new( array( 'wpcpm_label' => $long . 'one' ) ) ), $is( $new( array( 'wpcpm_label' => $long . 'two' ) ) ), $is( $new( array( 'wpcpm_label' => $long . 'six' ) ) ) );
ck( 'and so do names that share the first hundred characters, within the length', array( array_column( $made, 0 ), array_column( $made, 1 ), max( array_map( 'mb_strlen', array_column( $made, 1 ) ) ) <= WPCPM_Track_Definition::MAX_STATUS ), array( array( $long . 'one', $long . 'two', $long . 'six' ), array( rtrim( mb_substr( $long, 0, 100 ) ), rtrim( mb_substr( $long, 0, 94 ) ) . ' track', rtrim( mb_substr( $long, 0, 92 ) ) . ' track 2' ), true ) );
$back = open( $new( array( 'wpcpm_label' => 'Example waiting', 'wpcpm_status' => 'Interested' ) ) );
ck( 'typed, such a status is refused at its box', array( links_in( $back )['Student status'] ?? '', has( plain( $back ), 'This status already means something else to the program' ) ), array( '#wpcpm_status', true ) );
$back = open( $new( array() ) );
ck( 'with no name and no course the name is asked for, and nothing else', array( links_in( $back ), substr_count( $back, 'aria-invalid="true"' ) ), array( array( 'Back to All tracks' => DASH . '?wpcpm_view=tracks', 'Name' => '#wpcpm_label' ), 1 ) );
$back = open( $new( array( 'wpcpm_label' => 'Example two' ) ) );
ck( 'a name another track has is refused at the name, with the other boxes left empty', array( links_in( $back )['Name'] ?? '', substr_count( $back, 'aria-invalid="true"' ), form_of( $back, WPCPM_Track_Builder::ACTION_NEW )['wpcpm_status'] ?? '-', form_of( $back, WPCPM_Track_Builder::ACTION_NEW )['wpcpm_key'] ?? '-' ), array( '#wpcpm_label', 1, '', '' ) );
$page = plain( open( DASH . '?wpcpm_view=tracks&wpcpm_new=1' ) );
$says = array( 'Name Needed unless you give a course page: the track then takes the name of the course.', 'Student status What the record of each student on the track says. Leave it empty to use the name. It is fixed once the track is published.', 'Key A short name for the site: 2 to 20 lowercase letters, digits or hyphens. Leave it empty and the site makes it from the name. It is fixed once the track is published.' );
ck( 'the boxes say what each needs', array_values( array_filter( $says, static function ( $words ) use ( $page ) { return ! has( $page, $words ); } ) ), array() );
$from = track( '50h' );
ck( 'a copy needs a name, no more', $is( $copy( $from, array( 'wpcpm_label' => 'Example Copy' ) ) ), array( 'Example Copy', 'Example Copy', 'example-copy' ) );
$back = open( $copy( $from, array( 'wpcpm_label' => '' ) ) );
ck( 'and says so of its name alone, which no course gives', array( links_in( $back ), has( plain( $back ), 'Name Required' ), has( plain( $back ), 'takes the name of the course' ) ), array( array( 'Back to All tracks' => DASH . '?wpcpm_view=tracks', 'Name' => '#wpcpm_label' ), true, false ) );
$GLOBALS['page'] = false;
$form = form_of( open( OLD . '&wpcpm_new=1' ), WPCPM_Track_Builder::ACTION_NEW );
ck( 'the old screen in wp-admin asks for all three, as it always did', array( $is( press( array( 'wpcpm_label' => 'Example Old' ) + $form ) ), $is( press( array( 'wpcpm_label' => 'Example Old', 'wpcpm_status' => 'Example Old', 'wpcpm_key' => 'example-old-2' ) + $form ) )[2] ?? '' ), array( null, 'example-old-2' ) );
$GLOBALS['page'] = true;

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
