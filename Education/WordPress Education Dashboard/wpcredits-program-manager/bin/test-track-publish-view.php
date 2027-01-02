<?php
/**
 * A track's Preview, Publish and History on the Administrator Dashboard's Track Builder, on the plugin's own store,
 * handlers, request and report form classes (bin/stubs/tracks-world.php).
 *
 * Preview is the form a student sees: its rows must be the ones the student's own page draws, byte for byte, for a
 * student who has answered nothing. Publish is the one press students see at once: it says what it does before it is
 * pressed, asks once more while students are on the track, and never publishes a copy its reader has not read.
 *
 * Run from the plugin root:  php bin/test-track-publish-view.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/tracks-world.php';

const T = DASH . '?wpcpm_view=tracks';

/** The address of one page of a track. */
function page_of( $id, $page ) { return T . '&wpcpm_track=' . $id . '&wpcpm_track_page=' . $page; }
/** The four original tracks and the one with every property, on a site of their own, by key. */
function five_tracks() {
	fresh_site();
	$ids = array();
	foreach ( array( '150h', '50h', 'dev', 'design' ) as $key ) { $ids[ $key ] = track( $key ); }
	return $ids + array( 'every' => every_property() );
}
/** The classes of every element of some markup, one list for each. */
function classes_of( $html ) {
	preg_match_all( '/\bclass="([^"]*)"/', $html, $found );
	return array_map( static function ( $names ) { return preg_split( '/\s+/', trim( $names ) ); }, $found[1] );
}
/** The selectors of a sheet that could meet an element of some markup: every class of the selector is on the page, and those of its last part are on one element. */
function selectors_that_meet( $file, $html, array $around ) {
	$css = preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/' . $file ) );
	preg_match_all( '/([^{}]+)\{/', $css, $rules );
	$elements = classes_of( $html );
	$there    = array_merge( $around, ...$elements );
	$meet     = array();
	foreach ( $rules[1] as $selectors ) {
		if ( false !== strpos( $selectors, '@' ) ) { continue; }
		foreach ( explode( ',', preg_replace( '/:(not|is|where|has)\([^)]*\)/', '', $selectors ) ) as $selector ) {
			preg_match_all( '/\.([\w-]+)/', $selector, $all );
			if ( array() === $all[1] || array() !== array_diff( $all[1], $there ) ) { continue; }
			$parts = preg_split( '/\s*[>+~]\s*|\s+/', trim( $selector ) );
			preg_match_all( '/\.([\w-]+)/', (string) end( $parts ), $last );
			foreach ( $elements as $names ) {
				if ( array() !== $last[1] && array() === array_diff( $last[1], $names ) ) { $meet[] = trim( $selector ); break; }
			}
			if ( array() === $last[1] ) { $meet[] = trim( $selector ); }
		}
	}
	return array_values( array_unique( $meet ) );
}

echo "== Preview: the rows of the student's own page, for a student who has answered nothing\n";

/** The rows of the Report form in some markup, with the count over them, byte for byte. */
function rows_of( $html ) { return element( $html, '<div class="wpcpm-proofs__head">' ) . element( $html, '<div class="wpcpm-proofs">' ); }
/** The student's rows without the Save inside each, which Preview has none of: nothing typed there is kept. */
function unsaved( $html ) { return preg_replace( '#<div class="wpcpm-ui-actions[^>]*>\s*<button[^>]*>\s*Save my report\s*</button>\s*</div>#', '', $html ); }
/** Each row's title, its part of the form and its state, as they read; and whether it is open. */
function row_words( $html ) {
	preg_match_all( '#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner"(?: id="[^"]*")?( open)?>.*?fold__title">(.*?)</span>.*?fold__second">(.*?)</span>.*?<span class="wpcpm-status[^>]*>(.*?)</span>#s', (string) $html, $found, PREG_SET_ORDER );
	return array_map( static function ( $row ) { return implode( ' | ', array_map( 'plain', array( $row[2], $row[3], $row[4] ) ) ) . ( '' === $row[1] ? '' : ' | open' ); }, $found );
}
/** What Preview says of the copy it draws, with the links of that line. */
$over = static function ( $id, $more = '' ) { $html = open( page_of( $id, 'preview' ) . $more ); $line = element( $html, '<p class="wpcpm-ui-intro' ); return array( sentence( $line ), links_in( $line ) ); };

$ids          = five_tracks();
$ids['kinds'] = every_kind();
$keys         = array( '150h' => '150h', '50h' => '50h', 'dev' => 'dev', 'design' => 'design', 'every' => 'every', 'kinds' => 'exkinds' );
$theirs       = array();
$ours         = array();
foreach ( $ids as $key => $id ) {
	$theirs[ $key ] = unsaved( rows_of( students_page( $keys[ $key ] ) ) );
	$ours[ $key ]   = rows_of( open( page_of( $id, 'preview' ) ) );
}
ck( 'the student\'s own page has rows for each of the six tracks: the four original ones, one with every property and one with a question of each kind', array_map( static function ( $html ) { return count( row_words( $html ) ); }, $theirs ), array( '150h' => 12, '50h' => 8, 'dev' => 11, 'design' => 20, 'every' => 12, 'kinds' => 10 ) );
ck( 'and Preview draws the same rows, byte for byte: their titles, their states, the count, and every question under them', array_map( 'md5', $ours ), array_map( 'md5', $theirs ) );
ck( 'every row is closed, the first one the student owes says NEXT, the others TO DO, and one that may stay empty OPTIONAL', array( row_words( $ours['50h'] )[0], row_words( $ours['50h'] )[1], preg_grep( '/\| open$/', array_merge( ...array_values( array_map( 'row_words', $ours ) ) ) ), array_values( preg_grep( '/optional$/', row_words( $ours['150h'] ) ) ) ), array( 'Your WordPress.org profile | Onboarding | next', 'Your Slack name | Onboarding | to do', array(), array( 'Optional courses | Onboarding | optional' ) ) );
ck( 'the count starts at none, and leaves out the rows that may stay empty, a tick box in a row of its own among them, and the one the program fills in', array_map( static function ( $html ) { return plain( element( $html, '<p class="wpcpm-proofs__count">' ) ); }, $ours ), array( '150h' => '0 of 11 done', '50h' => '0 of 8 done', 'dev' => '0 of 10 done', 'design' => '0 of 19 done', 'every' => '0 of 10 done', 'kinds' => '0 of 9 done' ) );

$html = open( page_of( $ids['every'], 'preview' ) );
$text = plain( $html );
ck( 'one sentence says what makes a row done', substr_count( $text, 'A row is done once its questions are answered. One that says Optional can stay empty.' ), 1 );
ck( 'where one answer is enough, that is said with the heading\'s words, and nowhere else', array( has( plain( open( page_of( $ids['150h'], 'preview' ) ) ), 'One answer is enough under "Complete one of the following courses".' ), has( plain( open( page_of( $ids['50h'], 'preview' ) ) ), 'One answer is enough' ) ), array( true, false ) );
ck( 'there is no form on the page, no key of one, no address to send to, no Save and nothing that sends', array( substr_count( $html, '<form' ), has( $html, 'nonce' ), has( $html, 'admin-post.php' ), has( $text, 'Save' ), substr_count( $html, 'type="submit"' ), preg_match( '#<button(?! type="button")#', $html ) ), array( 0, false, false, false, 0, 0 ) );
ck( 'the page is the track\'s, with its links and Preview as the one that is open', array( substr_count( $html, '<h1' ), substr_count( $html, 'aria-current="page"' ), 1 === preg_match( '#<a[^>]*aria-current="page"[^>]*>\s*Preview#', $html ) ), array( 1, 1, true ) );
preg_match_all( '/\bid="([^"]*)"/', $html, $found );
ck( 'no id stands twice on the page', array_keys( array_filter( array_count_values( $found[1] ), static function ( $n ) { return $n > 1; } ) ), array() );

echo "== Preview: the hours box stands apart, as on My programs\n";

/** One card of a page, by its id. */
function card( $html, $id ) {
	return 1 === preg_match( '#<section class="[^"]*" id="' . preg_quote( $id, '#' ) . '"[^>]*>.*?</section>#s', $html, $found ) ? $found[0] : '';
}
$form = card( $html, 'wpcpm-track-form' );
$mine = card( $html, 'wpcpm-track-program' );
ck( 'the rows are in the card Report form, and the hours box is in the card My programs, not among the rows', array( rows_of( $form ) === $ours['every'], has( $form, 'inputmode="numeric" value="">' ) && has( $form, '>Hours<' ), 1 === preg_match( '#<label[^>]*>Hours</label><input type="number"#', $mine ), plain( element( $form, '<h3 class="wpcpm-ui-fold__title"' ) ), plain( element( $mine, '<h3 class="wpcpm-ui-fold__title"' ) ) ), array( true, false, true, 'Report form', 'My programs' ) );
ck( 'its card says where a student logs the hours', has( plain( $mine ), 'Students log their hours on My programs, not on the Report form.' ), true );
ck( 'the way to the course and the partners stand with it, as they do for the student', array( links_in( $mine ), has( $mine, '<div class="wpcpm-student__partners">' ) ), array( array( 'Open your course' => 'https://learn.wordpress.org/course/example-course/' ), true ) );
$none = a_draft( 'Example hourless', 'Example Hourless Track', 'exhourless', array( 'hue' => 'blue', 'questions' => array( 'Notes' => array( 'type' => 'textarea', 'label' => 'Notes', 'group' => 'project' ) ) ) );
$only = a_draft( 'Example hours only', 'Example Hours Track', 'exhours', array( 'hue' => 'blue', 'questions' => array( 'Hours' => array( 'type' => 'number', 'label' => 'Hours', 'group' => 'hours', 'step' => 1, 'min' => 0, 'max' => 300 ) ) ) );
$mine = plain( card( open( page_of( $none, 'preview' ) ), 'wpcpm-track-program' ) );
ck( 'a track with no hours box says so', array( has( $mine, 'This track has no hours box, so its students log no hours.' ), has( $mine, 'Students log their hours' ) ), array( true, false ) );
$html = open( page_of( $only, 'preview' ) );
ck( 'one with the hours box alone says that its form has no rows yet', array( plain( card( $html, 'wpcpm-track-form' ) ), has( $html, 'wpcpm-proofs' ), has( card( $html, 'wpcpm-track-program' ), '<label' ) ), array( 'Report form This form has no questions yet, so students see no rows.', false, true ) );

echo "== Preview: the draft first, and what students see now\n";

$draft = a_draft( 'Example draft', 'Example Draft Track', 'exdraft', array( 'hue' => 'blue', 'questions' => array( 'Notes' => array( 'type' => 'textarea', 'label' => 'Notes', 'group' => 'project' ) ) ) );
$bare  = a_draft( 'Example bare', 'Example Bare Track', 'exbare' );
$live  = $ids['dev'];
ck( 'a draft says that it is the draft and that students do not see it, with the way to Publish', $over( $draft ), array( 'This is the draft. Students do not see it until the track is published. Go to Publish.', array( 'Publish' => page_of( $draft, 'publish' ) ) ) );
ck( 'a published track says that this is the form students have', $over( $live ), array( 'This is the form on the live site, the one students on this track have. Go to Publish.', array( 'Publish' => page_of( $live, 'publish' ) ) ) );
$switch = static function ( $html ) { return element( $html, '<div class="wpcpm-ui-filter"' ); };
ck( 'and neither has two forms to choose from', array( $switch( open( page_of( $draft, 'preview' ) ) ), $switch( open( page_of( $live, 'preview' ) ) ), $switch( open( page_of( $ids['every'], 'preview' ) ) ) ), array( '', '', '' ) );
$changed          = WPCPM_Track_Store::get( $live );
$changed['label'] = 'Developer track, renamed';
$changed['questions']['Slack Name']['hide_from_institution'] = true;
WPCPM_Track_Store::save( $live, $changed );
ck( 'a change no student sees, of the name or of what an institution reads, leaves one form, and the page says that it is the same', array( $switch( open( page_of( $live, 'preview' ) ) ), $over( $live )[0] ), array( '', 'The draft has changes that are not on the live site yet, but the form is the same in both. Go to Publish.' ) );
$changed['questions']['Slack Name']['label'] = 'Your name on Slack';
WPCPM_Track_Store::save( $live, $changed );
$first = open( page_of( $live, 'preview' ) );
$two   = links_in( $switch( $first ) );
$count = WPCPM_Track_Store::get( $live )['questions'];
$other = page_of( $live, 'preview' ) . '&wpcpm_track_form=live';
ck( 'one with a change students would see has both: The draft, which is open, and What students see now', array( $two, substr_count( $switch( $first ), 'aria-current' ), plain( element( $switch( $first ), '<a class="wpcpm-ui-filter__item wpcpm-ui-filter__item--current"' ) ) ), array( array( 'The draft ' . count( $count ) => page_of( $live, 'preview' ), 'What students see now ' . count( $count ) => $other ), 1, 'The draft ' . count( $count ) ) );
ck( 'the draft\'s page says so', $over( $live ), array( 'This is the draft, with changes that are not on the live site yet. Students on this track still have the form as it was last published. Go to Publish.', array( 'Publish' => page_of( $live, 'publish' ) ) ) );
$now = open( $other );
ck( 'each is drawn alone, with its own words', array( has( $first, 'Your name on Slack' ), has( $first, 'Your Slack name' ), has( $now, 'Your name on Slack' ), has( $now, 'Your Slack name' ) ), array( true, false, false, true ) );
ck( 'what students see now is the student\'s page as it stands, and the draft what it would be', array( rows_of( $now ) === unsaved( rows_of( students_page( 'dev' ) ) ), rows_of( $first ) === unsaved( rows_of( students_page( 'dev', WPCPM_Track_Definition::compile_fields( WPCPM_Track_Store::get( $live ) ) ) ) ), rows_of( $first ) === rows_of( $now ) ), array( true, true, false ) );
ck( 'and says that it is the live one', array( $over( $live, '&wpcpm_track_form=live' ), plain( element( $switch( $now ), '<a class="wpcpm-ui-filter__item wpcpm-ui-filter__item--current"' ) ) ), array( array( 'This is the form students on this track have now, as it was last published. The draft has changes that are not on the live site yet. Go to Publish.', array( 'Publish' => page_of( $live, 'publish' ) ) ), 'What students see now ' . count( $count ) ) );
ck( 'asked for on a track with one form, or by another word, it draws the draft', array( $over( $draft, '&wpcpm_track_form=live' )[0], rows_of( open( page_of( $live, 'preview' ) . '&wpcpm_track_form=other' ) ) === rows_of( $first ) ), array( 'This is the draft. Students do not see it until the track is published. Go to Publish.', true ) );
$html = open( page_of( $bare, 'preview' ) );
ck( 'a track with no questions says so, and draws no card', array( has( plain( $html ), 'This track has no questions yet, so there is nothing to draw.' ), has( $html, 'wpcpm-tracks-preview' ), has( $html, 'wpcpm-ui-card' ) ), array( true, false, false ) );

echo "== The old screen in wp-admin draws the form as it did\n";

$GLOBALS['page'] = false;
$old             = element( open( OLD . '&wpcpm_preview=' . $ids['150h'] ), '<div class="wpcpm-report__body wpcpm-report__body--preview">' );
$GLOBALS['page'] = true;
ck( 'the whole form open, with the hours over it and Optional at the heading of a row that may stay empty', array( has( $old, 'wpcpm-proofs' ), substr_count( $old, '<fieldset class="wpcpm-report__group' ), strpos( $old, 'wpcpm-hours' ) < strpos( $old, '<fieldset' ), has( $old, 'Optional courses <span class="wpcpm-field__required">Optional</span>' ) ), array( false, 3, true, true ) );

echo "== The two sheets of the Student Report Card are on Preview alone, and dress nothing outside its frame\n";

$with = array();
foreach ( every_page( $ids['every'] ) as $name => $address ) {
	open( $address );
	if ( wp_style_is( 'wpcpm-student-dashboard' ) || wp_style_is( 'wpcpm-report-form' ) ) { $with[] = $name; }
}
open( page_of( $ids['every'], 'preview' ) );
ck( 'Preview asks for both, and no other page for either', array( $with, wp_style_is( 'wpcpm-student-dashboard' ), wp_style_is( 'wpcpm-report-form' ) ), array( array( 'preview' ), true, true ) );
$html    = open( page_of( $ids['every'], 'preview' ) );
$outside = $html;
foreach ( array( 1, 2 ) as $one_frame ) { $outside = str_replace( element( $outside, '<div class="wpcpm-tracks-preview' ), '', $outside ); }
ck( 'the rows and the hours box each stand in a frame of the student\'s page', array( substr_count( $html, 'wpcpm-tracks-preview' ), has( $outside, 'wpcpm-tracks-preview' ), has( $outside, 'wpcpm-proofs' ), has( $outside, 'wpcpm-hours' ) ), array( 2, false, false, false ) );
$around  = array( 'wpcpm-frame', 'wpcpm-dashboard', 'wpcpm-administrator', 'wpcpm-administrator--tracks', 'wpcpm-ui-on' );
ck( 'no rule of theirs meets what stands around the frame', array( 'student.css' => selectors_that_meet( 'student.css', $outside, $around ), 'report-form.css' => selectors_that_meet( 'report-form.css', $outside, $around ) ), array( 'student.css' => array(), 'report-form.css' => array() ) );

$before = stored();
foreach ( $ids as $id ) { open( page_of( $id, 'preview' ) ); }
ck( 'opening Preview stores nothing', stored() === $before, true );

echo "== Publish: what would change, the sentence before the press, and one filled button\n";

/** The words of a list's lines, wherever it is drawn. */
function lines_of( $html ) { return items_in( $html ); }
/** The filled buttons of a page, by their words. */
function filled( $html ) {
	preg_match_all( '#<button[^>]*class="wpcpm-btn"[^>]*>(.*?)</button>#s', $html, $found );
	return array_map( 'plain', $found[1] );
}
/** A track's state and the copy students have. */
function live_copy( $id ) { return array( WPCPM_Track_Store::state( $id ), WPCPM_Track_Store::published( $id ), array_column( WPCPM_Track_Store::log_entries( $id ), 'did' ) ); }

fresh_site();
learn_answers();
$question = array( 'type' => 'textarea', 'label' => 'Notes', 'group' => 'project', 'airtable_type' => 'multilineText' );
$draft    = a_draft( 'Example draft', 'Example Draft Track', 'exdraft', array( 'hue' => 'blue', 'questions' => array( 'Notes' => $question ) ) );
$html     = open( page_of( $draft, 'publish' ) );
$text     = plain( $html );
$form     = form_of( $html, WPCPM_Track_Builder::ACTION_PUBLISH );
$says     = 'Publishing makes this track live at once: students can be put on it. No email is sent. From then on, its students count as current students.';
ck( 'a draft: nothing to compare it with, what the press does, and one filled button after it', array( has( $text, 'This track has never been published, so there is no published copy to compare the draft with.' ), has( $text, $says ), filled( $html ), false !== strpos( $text, $says ) && strpos( $text, $says ) < strpos( $text, 'Publish this track' ) ), array( true, true, array( 'Publish this track' ), true ) );
ck( 'the form carries the copy its reader has read, and asks nothing while nobody is on the track', array( $form['wpcpm_track_revision'] ?? null, $form['track'] ?? null, has( $html, 'data-wpcpm-confirm' ) ), array( WPCPM_Track_Store::revision( $draft ), (string) $draft, false ) );
$GLOBALS['settings']['student_statuses'][] = 'Example Draft Track';
ck( 'a status that is in Currently mentoring already is not said to be added', has( plain( open( page_of( $draft, 'publish' ) ) ), 'its students count as current students' ), false );
array_pop( $GLOBALS['settings']['student_statuses'] );
$to   = press( $form );
$html = open( $to );
ck( 'the press publishes, lands on the same page and says it in one sentence', array( $to, WPCPM_Track_Store::state( $draft ), substr_count( plain( $html ), 'The track is live.' ), in_array( 'Example Draft Track', $GLOBALS['settings']['student_statuses'], true ) ), array( page_of( $draft, 'publish' ), 'published', 1, true ) );
ck( 'and then there is nothing to publish and no button for it', array( has( plain( $html ), 'The published copy is the same as the draft: publishing would change nothing.' ), filled( $html ), form_of( $html, WPCPM_Track_Builder::ACTION_PUBLISH ) ), array( true, array(), array() ) );
$was = live_copy( $draft );
$to  = press( array( 'wpcpm_track_revision' => WPCPM_Track_Store::revision( $draft ) ) + $form );
ck( 'a second press from an old tab writes nothing and adds no line to the log', array( live_copy( $draft ) === $was, has( plain( open( $to ) ), 'publishing would change nothing' ) ), array( true, true ) );

$changed                                 = WPCPM_Track_Store::get( $draft );
$changed['label']                        = 'Example draft, renamed';
$changed['questions']['Notes']['help']   = 'One line is enough.';
$changed['questions']['Ads & posts']     = array( 'type' => 'text', 'label' => 'Your posts', 'group' => 'project', 'airtable_type' => 'singleLineText' );
WPCPM_Track_Store::save( $draft, $changed );
$html = open( page_of( $draft, 'publish' ) );
$list = array( 'The track Name Before: "Example draft" After: "Example draft, renamed"', 'Added: "Your posts"', '"Notes" Help under the box Added: "One line is enough."' );
ck( 'with changes it lists them: each question by its own words, with the old and the new text', array( lines_of( card( $html, 'wpcpm-track-pending' ) ), has( $html, 'Ads &amp; posts' ) ), array( $list, false ) );
$GLOBALS['page'] = false;
$old             = plain( strstr( strstr( open( OLD . '&wpcpm_history=' . $draft ), 'What publishing would change' ), '<h3>Saves</h3>', true ) );
$GLOBALS['page'] = true;
ck( 'the old screen in wp-admin has the lines it had', $old, 'What publishing would change Track: Name Added: Ads & posts Notes : Help under the box' );
ck( 'beside the title of what would change is the way to Preview', links_in( element( card( $html, 'wpcpm-track-pending' ), '<span class="wpcpm-ui-fold__end' ) )['Preview'] ?? '', page_of( $draft, 'preview' ) );
ck( 'with nobody on the track it says so, and does not ask', array( has( plain( $html ), 'No student is on this track now.' ), filled( $html ), has( card( $html, 'wpcpm-track-pending' ), 'data-wpcpm-confirm' ) ), array( true, array( 'Publish the changes' ), false ) );

echo "== Publish asks once more while students are on the track, with the script or without it\n";

on_track( 'exdraft', 3 );
$html = open( page_of( $draft, 'publish' ) );
$says = '3 students are on this track. They and their mentors see the changes on the Student Report Card at once. Saved answers stay on their records. No email is sent.';
$form = form_of( $html, WPCPM_Track_Builder::ACTION_PUBLISH );
ck( 'the sentence counts them, and the button asks in the browser with the same words', array( has( plain( $html ), $says ), 1 === preg_match( '/data-wpcpm-confirm="([^"]*)"/', $html, $asks ) && has( plain( $asks[1] ), $says ) ), array( true, true ) );
$was   = live_copy( $draft );
$asked = press( $form );
ck( 'without the script the press asks on a page of its own, and publishes nothing', array( has( $asked, 'die:<h1>Check before you go on</h1>' ), has( plain( $asked ), $says ), live_copy( $draft ) === $was ), array( true, true, true ) );
$yes = form_of( $asked, WPCPM_Track_Builder::ACTION_PUBLISH );
ck( 'the page that asks carries the copy that was read', $yes['wpcpm_track_revision'] ?? null, $form['wpcpm_track_revision'] ?? '' );
$later          = WPCPM_Track_Store::get( $draft );
$later['label'] = 'Example draft, renamed again';
WPCPM_Track_Store::save( $draft, $later );
$stale = 'Nothing was published: this track was saved after you opened this page. Read what would change, then publish.';
$to    = press( $yes );
ck( 'a yes to a copy that somebody changed meanwhile publishes nothing, and says why', array( live_copy( $draft ) === $was, $to, has( plain( open( $to ) ), $stale ) ), array( true, page_of( $draft, 'publish' ), true ) );
$to = press( $form );
ck( 'and so does a press from a page opened before that save', array( live_copy( $draft ) === $was, has( plain( open( $to ) ), $stale ) ), array( true, true ) );
$yes = form_of( press( form_of( open( page_of( $draft, 'publish' ) ), WPCPM_Track_Builder::ACTION_PUBLISH ) ), WPCPM_Track_Builder::ACTION_PUBLISH );
$to  = press( $yes );
ck( 'a yes to the copy as it stands publishes it', array( WPCPM_Track_Store::state( $draft ), WPCPM_Track_Store::published( $draft )['label'], has( plain( open( $to ) ), 'The track is live.' ) ), array( 'published', 'Example draft, renamed again', true ) );
$one = a_draft( 'Example one', 'Example One Track', 'exone', array( 'hue' => 'blue', 'questions' => array( 'Notes' => $question ) ) );
on_track( 'exone', 1 );
$html = open( page_of( $one, 'publish' ) );
ck( 'a draft that a student is on already says so, and asks', array( has( plain( $html ), '1 student is on it now and sees it on their Student Report Card at once.' ), substr( press( form_of( $html, WPCPM_Track_Builder::ACTION_PUBLISH ) ), 0, 4 ), WPCPM_Track_Store::state( $one ) ), array( true, 'die:', 'draft' ) );
ck( 'an account that is no Administrator publishes nothing', array( substr( press( form_of( $html, WPCPM_Track_Builder::ACTION_PUBLISH ), 9 ), 0, 4 ), WPCPM_Track_Store::state( $one ), open( page_of( $one, 'publish' ), 9 ) ), array( 'die:', 'draft', '' ) );
ck( 'and no press of this suite sent an email', $GLOBALS['mails'], array() );

echo "== A track the last compile left out is published again, though nothing in it changed\n";

$was                                 = $GLOBALS['settings'];
$GLOBALS['settings']['past_statuses'] = array( 'Graduate', 'Example Draft Track' );
WPCPM_Track_Store::compile();
$html = open( page_of( $draft, 'publish' ) );
$left = 'This track is not on the live site: the site left it out, and its students see the 150-hour form.';
ck( 'while something stops it the page says it is not on the live site, and why, with no button', array( WPCPM_Track_Store::state( $draft ), has( plain( $html ), $left ), has( plain( $html ), 'This track cannot be published yet:' ), has( plain( $html ), 'publishing would change nothing' ), filled( $html ) ), array( 'published', true, true, false, array() ) );
$GLOBALS['settings'] = $was;
$html                = open( page_of( $draft, 'publish' ) );
$form                = form_of( $html, WPCPM_Track_Builder::ACTION_PUBLISH );
ck( 'and Preview says that its students see another form', $over( $draft )[0], 'This is the draft. The site left this track out, so its students see the 150-hour form. Go to Publish.' );
ck( 'once nothing does, it can be published again', array( has( plain( $html ), $left ), has( plain( $html ), 'publishing would change nothing' ), filled( $html ) ), array( true, false, array( 'Publish this track' ) ) );
$to   = press( form_of( press( $form ), WPCPM_Track_Builder::ACTION_PUBLISH ) );
$html = open( $to );
ck( 'and the press, asked once more with students on it, puts it back on the live site', array( isset( WPCPM_Tracks::live()['Example Draft Track'] ), has( plain( $html ), 'The track is live.' ), has( plain( $html ), $left ), filled( $html ) ), array( true, true, false, array() ) );

echo "== What stops it stands in the page with a way to mend it, and the button is not there\n";

$id    = every_property();
$sound = WPCPM_Track_Store::get( $id );
$bent  = array();
foreach ( ODD_COLUMNS as $column ) {
	$broken = $sound;
	$broken['questions'][ $column ]['label'] = '';
	update_post_meta( $id, WPCPM_Track_Store::META_DEFINITION, wp_slash( WPCPM_Track_Definition::encode( $broken ) ) );
	$html  = open( page_of( $id, 'publish' ) );
	$links = array_map( static function ( $href ) { return args_of( html_entity_decode( $href ) )['wpcpm_question'] ?? ''; }, array_values( links_in( element( $html, '<div class="wpcpm-tracks-stop' ) ) ) );
	if ( array( $column ) !== $links || ! has( plain( $html ), 'The question needs the words a student reads.' ) || array() !== filled( $html ) ) { $bent[] = $column; }
}
ck( 'a question that stops it is linked, whatever its column holds, and nothing can be pressed', $bent, array() );
$broken = $sound;
$broken['questions']['Talk #2']['label']     = '';
$broken['questions']['A+B tests']['options'] = 'none';
update_post_meta( $id, WPCPM_Track_Store::META_DEFINITION, wp_slash( WPCPM_Track_Definition::encode( $broken ) ) );
ck( 'the link says the question\'s words, and the name its answers are kept under only when it has none', array_keys( links_in( element( open( page_of( $id, 'publish' ) ), '<div class="wpcpm-tracks-stop' ) ) ), array( 'Open the question "Question 2: what\'s "this" & that?"', 'Open the question "Talk #2" (no words yet)' ) );
$broken        = $sound;
$broken['hue'] = 'beige';
update_post_meta( $id, WPCPM_Track_Store::META_DEFINITION, wp_slash( WPCPM_Track_Definition::encode( $broken ) ) );
$html = open( page_of( $id, 'publish' ) );
ck( 'a detail that stops it leads to the details', array( has( plain( element( $html, '<div class="wpcpm-tracks-stop' ) ), 'This track cannot be published yet:' ), array_values( links_in( element( $html, '<div class="wpcpm-tracks-stop' ) ) ), filled( $html ) ), array( true, array( page_of( $id, 'details' ) ), array() ) );
$was = live_copy( $id );
$to  = press( array( 'action' => WPCPM_Track_Builder::ACTION_PUBLISH, 'track' => $id, '_wpnonce' => wp_create_nonce( WPCPM_Track_Builder::ACTION_PUBLISH ) ) );
ck( 'and a press made anyway is refused with the reason', array( live_copy( $id ) === $was, has( plain( open( $to ) ), 'Its tag has one of these colors: ' ) ), array( true, true ) );
update_post_meta( $id, WPCPM_Track_Store::META_DEFINITION, wp_slash( WPCPM_Track_Definition::encode( $sound ) ) );

$far = a_draft( 'Example far', 'Example Far Track', 'exfar', array( 'hue' => 'blue', 'course_url' => 'https://learn.wordpress.org/course/example-gone/', 'questions' => array( 'Notes' => $question ) ) );
$GLOBALS['http']['https://learn.wordpress.org/wp-json/wp/v2/courses?slug=example-gone&_fields=id,slug,status,link,title'] = array( 'body' => '[]' );
$html = open( page_of( $far, 'publish' ) );
$know = element( $html, '<div class="wpcpm-tracks-know' );
ck( 'what is only worth knowing is said with its link, and does not stop it', array( has( plain( $know ), 'Worth knowing before you publish:' ), has( plain( $know ), 'The course page could not be read: ' ), array_values( links_in( $know ) ), filled( $html ) ), array( true, true, array( page_of( $far, 'details' ) ), array( 'Publish this track' ) ) );

echo "== What a new track still needs, and taking a track off the live site\n";

/** The rows of the card, each as its words: the thing, its state, what is said of it, and its link. */
function needs_of( $id ) {
	$rows = explode( '<li class="wpcpm-ui-list__row', card( open( page_of( $id, 'publish' ) ), 'wpcpm-track-needs' ) );
	return array_map( static function ( $row ) { return plain( '<li class="' . explode( '<details', $row )[0] ); }, array_slice( $rows, 1 ) );
}
$say_none = 'Certificate Optional Set the certificate once the track is live.';
$say_read = 'Welcome email To do Read "Track welcome: %s, to the student" and save it. Open the email\'s text';
$course   = array( 'course_url' => 'https://learn.wordpress.org/course/example-course/' );
$box      = array( 'Hours' => array( 'type' => 'number', 'label' => 'Hours', 'group' => 'hours', 'step' => 1, 'min' => 0, 'max' => 300 ) );
$secret   = 'https://learn.wordpress.org/?example-group=example-invite';

$GLOBALS['on_track'] = array();
$ask   = static function ( $words ) { return array( 'type' => 'text', 'label' => $words, 'group' => 'project' ); };
$empty = a_draft( 'Example empty', 'Example Empty Track', 'exempty' );
$needs = card( open( page_of( $empty, 'publish' ) ), 'wpcpm-track-needs' );
ck( 'a draft with nothing yet: each thing has its state, and no link is asked for without a course', array( needs_of( $empty ), has( $needs, '<details class="wpcpm-ui-fold">' ), has( plain( $needs ), 'What this track still needs' ) ), array( array( 'Questions To do None yet. Add questions', 'Hours box Optional None. Its students log no hours. Add an hours box', 'Welcome email To do Once the track is live, read "Track welcome: Example empty, to the student" and save it.', $say_none ), false, true ) );
ck( 'what is to do has the way to it', array_slice( links_in( $needs ), 0, 2 ), array( 'Add questions' => page_of( $empty, 'questions' ) . '&wpcpm_group=onboarding', 'Add an hours box' => page_of( $empty, 'questions' ) . '&wpcpm_group=hours' ) );
ck( 'the certificate has no link while the track is a draft, and no command and no fold stand on the card', array( substr_count( $needs, '#wpcpm-track-certificate' ), has( $needs, '<code>' ), has( plain( $needs ), 'command' ), has( $needs, '<details' ) ), array( 0, false, false, false ) );

$full = a_draft( 'Example full', 'Example Full Track', 'exfull', array( 'hue' => 'green', 'questions' => $box + array( 'A' => $ask( 'A' ), 'B' => $ask( 'B' ) ) ) + $course );
$said = needs_of( $full );
ck( 'with questions, an hours box and a course: the first two are done, and the course\'s invitation link is the next to do', array_slice( $said, 0, 3 ), array( 'Questions Done 2 on the Report form.', 'Hours box Done Students log their hours on My programs.', 'Course invitation link To do Not set. Students join this track\'s course group on Learn WordPress with it. Set the link' ) );
ck( 'its link leads to the box on the track\'s page', links_in( card( open( page_of( $full, 'publish' ) ), 'wpcpm-track-needs' ) )['Set the link'], T . '&wpcpm_track=' . $full . '#wpcpm-track-invite' );
WPCPM_Track_Invites::save( $full, $secret );
$html = open( page_of( $full, 'publish' ) );
ck( 'once it is set the page says so, and never prints it', array( needs_of( $full )[2], has( $html, 'example-invite' ) ), array( 'Course invitation link Done Set.', false ) );

WPCPM_Track_Store::publish( $full );
$needs = card( open( page_of( $full, 'publish' ) ), 'wpcpm-track-needs' );
ck( 'a live track: the card stands under the changes, closed, and says how much is to do; the welcome email has its link', array( strpos( $html, 'id="wpcpm-track-pending"' ) < strpos( $html, 'id="wpcpm-track-needs"' ), has( $needs, '<details class="wpcpm-ui-fold"><summary' ), has( plain( $needs ), 'What this track still needs 1 to do' ), needs_of( $full )[3], links_in( $needs )['Open the email\'s text'] ), array( true, true, true, sprintf( $say_read, 'Example full' ), 'https://example.test/administrator-dashboard/?wpcpm_view=emails&wpcpm_emails_one=enrollment-welcome-exfull' ) );

$last = static function () use ( $full ) { $rows = needs_of( $full ); return array_slice( $rows, -2 ); };
$GLOBALS['has_code']   = array( 'exfull' );
$steps                 = array( $last() );
$GLOBALS['has_code']   = array();
WPCPM_Track_Store::write_certificate( 'exfull', array( 'questions' => array( 'A' ) ) );
$steps[]               = $last();
$GLOBALS['mail_saved'] = array( 'enrollment-welcome-exfull' => 1700000000 );
$steps[]               = $last();
$html                  = open( page_of( $full, 'publish' ) );
$GLOBALS['has_code']   = array( 'exfull' );
$steps[]               = $last();
$read  = sprintf( $say_read, 'Example full' );
$saved = 'Welcome email Done Read and saved.';
$place = 'The form has no place for the code yet. Set the certificate';
$rule  = 'Certificate To do The code is not set. ' . $place;
ck( 'a certificate that lacks something says what, and stays to do after the welcome email is done', $steps, array( array( $read, 'Certificate To do The code is kept, but no more students get it until you choose what they have to do. ' . $place ), array( $read, $rule ), array( $saved, $rule ), array( $saved, 'Certificate To do ' . $place ) ) );
ck( 'its link leads to the certificate on the track\'s own page', links_in( card( open( page_of( $full, 'publish' ) ), 'wpcpm-track-needs' ) )['Set the certificate'], T . '&wpcpm_track=' . $full . '#wpcpm-track-certificate' );
WPCPM_Track_Store::remove_certificate( 'exfull' );
$GLOBALS['has_code'] = array();
ck( 'a track that gives no certificate, and has the rest, has no card', $last(), array() );
$GLOBALS['mail_saved'] = array();
ck( 'while something else is to do, the certificate it does not give is optional, with the way to give one', $last(), array( $read, 'Certificate Optional This track gives no certificate. Set the certificate' ) );
WPCPM_Track_Store::write_certificate( 'exfull', array( 'questions' => array( 'A' ) ) );
$GLOBALS['has_code'] = array( 'exfull' );
$shown               = WPCPM_Track_Store::get( $full );
$shown['questions']['Certificate code (Example full)'] = array( 'type' => 'text', 'label' => 'Certificate code', 'group' => 'wrapup', 'read_only' => true, 'hide_from_institution' => true );
WPCPM_Track_Store::save( $full, $shown );
$html = open( page_of( $full, 'publish' ) );
ck( 'with its question saved and not live, what is left is done on this page: the link leads to the changes above', array( $last(), links_in( card( $html, 'wpcpm-track-needs' ) )['Publish the changes'] ?? '', has( $html, 'id="wpcpm-track-pending"' ), has( $html, '#wpcpm-track-certificate"' ) ), array( array( $read, 'Certificate To do The question "Certificate code" is saved, but it is not live yet. Publish the changes' ), page_of( $full, 'publish' ) . '#wpcpm-track-pending', true, false ) );
WPCPM_Track_Store::publish( $full );
$needs = card( open( page_of( $full, 'publish' ) ), 'wpcpm-track-needs' );
ck( 'with the question live it is done, with no link, and no command stands anywhere on the card', array( $last(), has( $needs, '#wpcpm-track-certificate' ), has( $needs, 'track_certificate' ) || has( $needs, 'certificate_code' ) || has( $needs, '<code>' ) ), array( array( $read, 'Certificate Done Set.' ), false, false ) );
$GLOBALS['mail_saved'] = array( 'enrollment-welcome-exfull' => 1700000000 );
$GLOBALS['code_waits'] = array( 'exfull' => array( 7001, 7002 ) );
$needs                 = card( open( page_of( $full, 'publish' ) ), 'wpcpm-track-needs' );
ck( 'with students who wait for the code it is to do, says how many, and leads to where they are shown it', array( $last(), has( plain( $needs ), 'What this track still needs 1 to do' ), links_in( $needs )['Show them the code'] ?? '' ), array( array( $saved, 'Certificate To do 2 students have done what the certificate asks and do not see the code yet. Show them the code' ), true, T . '&wpcpm_track=' . $full . '#wpcpm-track-certificate' ) );
unset( $GLOBALS['mail_saved'], $GLOBALS['has_code'], $GLOBALS['code_waits'] );

$four = array();
foreach ( array( '150h', '50h', 'dev', 'design' ) as $key ) { $four[ $key ] = card( open( page_of( track( $key ), 'publish' ) ), 'wpcpm-track-needs' ); }
ck( 'the four original tracks are not new: none has the card', $four, array_fill_keys( array_keys( $four ), '' ) );
on_track( 'exdraft', 3 );
ck( 'a draft has nothing to take off', has( open( page_of( $far, 'publish' ) ), 'Take it off the live site' ), false );
$html = open( page_of( $draft, 'publish' ) );
ck( 'with students on the track it says to move them first, and has no button', array( has( plain( $html ), '3 students are on this track now. Move them to another track first.' ), form_of( $html, WPCPM_Track_Builder::ACTION_UNPUBLISH ) ), array( true, array() ) );
$original = plain( open( page_of( track( '150h' ), 'publish' ) ) );
ck( 'one of the four original tracks says why it always runs, and has no button', array( has( $original, 'The program\'s original tracks always run: edit the track and publish the change instead.' ), has( $original, 'Take it off the live site' ) ), array( true, false ) );
$asked_off = array( 'action' => WPCPM_Track_Builder::ACTION_UNPUBLISH, 'track' => $draft, '_wpnonce' => wp_create_nonce( WPCPM_Track_Builder::ACTION_UNPUBLISH ) );
$stays     = array();
foreach ( array(
	'2 students are on this track now. 5 past students finished or left this track. Their answers are read with its questions, so it stays on the live site.' => array( 2, 5 ),
	'1 past student finished or left this track. Their answers are read with its questions, so it stays on the live site.'                                       => array( 0, 1 ),
) as $why => $students ) {
	on_track( 'exdraft', $students[0], $students[1] );
	$html    = open( page_of( $draft, 'publish' ) );
	$stays[] = array( has( plain( card( $html, 'wpcpm-track-off' ) ), $why ), form_of( $html, WPCPM_Track_Builder::ACTION_UNPUBLISH ), substr_count( plain( open( press( $asked_off ) ) ), $why ), WPCPM_Track_Store::state( $draft ) );
}
ck( 'a track that past students were on stays too, since their answers are read with its questions; the page says how many, and so does the answer to a press made anyway', $stays, array_fill( 0, 2, array( true, array(), 2, 'published' ) ) );
$waits = array();
foreach ( array( 1, 2 ) as $many ) {
	on_track( 'exdraft', 0, 0, $many );
	$off     = card( open( page_of( $draft, 'publish' ) ), 'wpcpm-track-off' );
	$waits[] = array( plain( $off ), html_entity_decode( preg_match( '/data-wpcpm-confirm="([^"]*)"/', $off, $asks ) ? $asks[1] : '', ENT_QUOTES ), plain( press( form_of( $off, WPCPM_Track_Builder::ACTION_UNPUBLISH ) ) ) );
}
$wait_words = array(
	'1 student who waits for a decision asked for this track, or their school chose it. An Administrator picks another track when they enroll them.',
	'2 students who wait for a decision asked for this track, or their school chose it. An Administrator picks another track when they enroll them.',
);
ck( 'who waits for a decision is not on the track and does not keep it: the page, the question in the browser and the page that asks each say how many asked for it', array( has( $waits[0][0], $wait_words[0] ), has( $waits[0][1], $wait_words[0] ), has( $waits[0][2], $wait_words[0] ), has( $waits[1][0], $wait_words[1] ), has( $waits[0][0], 'on this track now' ), has( plain( open( page_of( $draft, 'publish' ) ) ), 'student is on this track' ), WPCPM_Track_Store::state( $draft ) ), array( true, true, true, true, false, false, 'published' ) );
on_track( 'exdraft', 1, 0, 2 );
ck( 'with one on it too, the page says to move that one, and counts nobody else as on it', array( has( plain( card( open( page_of( $draft, 'publish' ) ), 'wpcpm-track-off' ) ), '1 student is on this track now. Move them to another track first.' ), WPCPM_Track_Publish_View::students( $draft ) ), array( true, 1 ) );
$GLOBALS['on_track'] = array();
$html = open( page_of( $draft, 'publish' ) );
$off  = card( $html, 'wpcpm-track-off' );
$form = form_of( $off, WPCPM_Track_Builder::ACTION_UNPUBLISH );
$says = 'Nobody can be put on this track until you publish it again. Its questions and history stay.';
ck( 'with nobody on it, a closed fold holds the sentence and the button', array( 1 === preg_match( '#<details class="wpcpm-ui-fold">#', $off ), has( plain( $off ), $says ), $form['track'] ?? '', has( $off, 'data-wpcpm-confirm="' ) ), array( true, true, (string) $draft, true ) );
$asked = press( $form );
ck( 'it asks first without the script too, and takes nothing off', array( has( $asked, 'die:<h1>Check before you go on</h1>' ), has( plain( $asked ), $says ), WPCPM_Track_Store::state( $draft ) ), array( true, true, 'published' ) );
$to   = press( form_of( $asked, WPCPM_Track_Builder::ACTION_UNPUBLISH ) );
$html = open( $to );
ck( 'the yes takes it off, and the page says so', array( $to, WPCPM_Track_Store::state( $draft ), has( plain( $html ), 'The track is a draft again, and its status is still in "Currently mentoring".' ) ), array( page_of( $draft, 'publish' ), 'draft', true ) );
ck( 'the draft it left is not called live: publishing puts the same copy back', array( has( plain( $html ), 'Nothing has changed since this track was last live.' ), has( plain( $html ), 'publishing would change nothing' ), filled( $html ) ), array( true, false, array( 'Publish this track' ) ) );
$refused = open( press( $form ) );
ck( 'a press on a track that is a draft already does not ask, and is refused', has( plain( $refused ), 'That track is not published.' ), true );
on_track( 'dev', 2 );
$refused = open( press( array( 'track' => track( 'dev' ) ) + $form ) );
ck( 'nor does one on an original track', array( has( plain( $refused ), 'The program\'s original tracks always run' ), WPCPM_Track_Store::state( track( 'dev' ) ) ), array( true, 'published' ) );
$airtable = '';
foreach ( array( $draft, $far, track( 'dev' ) ) as $one_track ) { $airtable .= open( page_of( $one_track, 'publish' ) ) . open( page_of( $one_track, 'history' ) ); }
ck( 'no page names Airtable, and none draws its three presses', array( has( $airtable, 'Airtable' ), has( $airtable, WPCPM_Track_Builder::ACTION_VERIFY ), has( $airtable, WPCPM_Track_Builder::ACTION_TICK ), has( $airtable, WPCPM_Track_Builder::ACTION_UNTICK ) ), array( false, false, false, false ) );

echo "== History: the saves and the publish log\n";

fresh_site();
$id = every_property();
for ( $i = 1; $i <= 24; $i++ ) {
	$next          = WPCPM_Track_Store::get( $id );
	$next['label'] = 'Every property ' . $i;
	if ( 0 === $i % 5 ) { $next['questions'] = array_reverse( $next['questions'], true ); }
	if ( 17 === $i ) { unset( $next['questions']['Talk #2'] ); }
	$GLOBALS['uid'] = 0 === $i % 2 ? 5 : 6;
	WPCPM_Track_Store::save( $id, $next );
	WPCPM_Track_Store::publish( $id, 5 );
}
$GLOBALS['page'] = false;
$old             = open( OLD . '&wpcpm_history=' . $id );
$GLOBALS['page'] = true;
$html            = open( page_of( $id, 'history' ) );
$saves           = card( $html, 'wpcpm-track-saves' );
$log             = card( $html, 'wpcpm-track-log' );
preg_match_all( '#<li class="wpcpm-history__revision">(.*?)</li>(?=<li class="wpcpm-history__revision">|</ol>)#s', $old, $was );
// The old screen writes a moment as a database does; here it is in the site's formats, the time with it.
$as_here = static function ( string $words ): string {
	return (string) preg_replace_callback( '/\d{4}-\d\d-\d\d \d\d:\d\d/', static function ( array $at ): string { return gmdate( 'F j, Y g:i a', (int) strtotime( $at[0] . ' UTC' ) ); }, $words );
};
$GLOBALS['opts']['time_format'] = 'H:i';
ck( 'when is in the site\'s date and time formats', preg_replace( '/^[A-Z][a-z]+ \d+, \d{4} \d\d:\d\d (by|at) .*/s', '$1', rows_in( card( open( page_of( $id, 'history' ) ), 'wpcpm-track-saves' ) )[0] ), 'by' );
unset( $GLOBALS['opts']['time_format'] );
$rows = rows_in( $saves );
$when = static function ( string $row ): string { return (string) preg_replace( '/^(.*? by \w+ Example) .*/s', '$1', $row ); };
ck( 'the last twenty saves are rows, each with when and who as the old screen has them', array( count( $was[1] ), array_map( $when, $rows ) ), array( 20, array_map( $when, array_map( $as_here, array_map( 'plain', $was[1] ) ) ) ) );
$fifth = array_values( array_filter( $rows, static function ( $row ) { return has( $row, 'Moved:' ); } ) );
$gone  = array_values( array_filter( $rows, static function ( $row ) { return has( $row, 'Removed:' ); } ) );
// The whole list was turned round, so in each group all the questions but one moved.
$asked  = WPCPM_Track_Store::get( $id )['questions'];
$turned = count( $asked ) - count( array_unique( array_column( $asked, 'group' ) ) );
ck( 'what changed is short lines that name a question by its words, never by the name its answers are kept under', array( substr( $rows[0], strlen( $when( $rows[0] ) ) ), count( $fifth ), substr_count( $fifth[0], '"Question ' ), array_map( static function ( $row ) use ( $when ) { return substr( $row, strlen( $when( $row ) ) ); }, $gone ), array_filter( ODD_COLUMNS, static function ( $column ) use ( $saves ) { return has( plain( $saves ), trim( $column ) ); } ) ), array( ' Nothing in the definition changed.', 2, $turned, array( ' The track: Name Removed: "Question 3: what\'s "this" & that?"' ), array() ) );
ck( 'and that older ones exist', has( plain( $saves ), 'Older saves exist; the last 20 are shown.' ), true );
$was = lines_of( strstr( $old, '<ul class="wpcpm-history__log">' ) );
$got = rows_in( $log );
ck( 'the publish log is twenty rows a page, the newest first', array( count( $was ) > 20, count( $got ), $got[0] ), array( true, 20, $as_here( substr( $was[0], strlen( 'Published, ' ) ) ) . ' Published' ) );
$kept = $GLOBALS['pmeta'][ $id ][ WPCPM_Track_Store::META_LOG ];
$GLOBALS['pmeta'][ $id ][ WPCPM_Track_Store::META_LOG ] = array( array( 'at' => 1700000000, 'by' => 5, 'did' => 'published' ), array( 'at' => 1700090000, 'by' => 5, 'did' => 'unpublished' ), array( 'at' => 1700180000, 'by' => 6, 'did' => 'published' ) );
ck( 'by the time it happened, too', array_map( static function ( $row ) { return strstr( $row, ' by ', true ); }, rows_in( card( open( page_of( $id, 'history' ) ), 'wpcpm-track-log' ) ) ), array( gmdate( 'F j, Y g:i a', 1700180000 ), gmdate( 'F j, Y g:i a', 1700090000 ), gmdate( 'F j, Y g:i a', 1700000000 ) ) );
$GLOBALS['pmeta'][ $id ][ WPCPM_Track_Store::META_LOG ] = $kept;
$next = html_entity_decode( links_in( $log )['Next'] ?? '' );
$more = rows_in( card( open( $next ), 'wpcpm-track-log' ) );
ck( 'its second page has the rest, and comes back to the log', array( count( $got ) + count( $more ), substr( $next, -16 ) ), array( count( $was ), '#wpcpm-track-log' ) );
ck( 'nothing can be pressed, and there is no link that lets somebody join', array( substr_count( $html, '<form' ), leaks( $html ) ), array( 0, false ) );
fresh_site();
$bare = a_draft( 'Example bare', 'Example Bare Track', 'exbare' );
$text = plain( open( page_of( $bare, 'history' ) ) );
ck( 'a new draft has its first save, and a log that has not started', array( has( $text, 'Created, with 0 questions.' ), has( $text, 'Nothing yet: the log starts when the track is first published.' ) ), array( true, true ) );

echo "== The guide's tasks\n";

$ids              = five_tracks();
learn_answers();
$changed          = WPCPM_Track_Store::get( $ids['dev'] );
$changed['label'] = 'Developer track, renamed';
WPCPM_Track_Store::save( $ids['dev'], $changed );
$ready = a_draft( 'Example ready', 'Example Ready Track', 'exready', array( 'hue' => 'blue', 'questions' => array( 'Notes' => array( 'type' => 'textarea', 'label' => 'Notes', 'group' => 'project' ) ) ) );
ck( 'Publish leads to the guide on what can be pressed: making a track, on a draft; changing a live one, while a change waits; taking one off, on a track that is not one of the first four; and nothing where there is no press',
	array( guide_links( open( page_of( $ready, 'publish' ) ) ), guide_links( open( page_of( $ids['dev'], 'publish' ) ) ), guide_links( open( page_of( $ids['every'], 'publish' ) ) ), guide_links( open( page_of( $ids['design'], 'publish' ) ) ) ),
	array( array( 'track-new' ), array( 'track-change' ), array( 'track-off' ), array() ) );

echo "== Opening Publish and History stores nothing, and the old screen presses as today while the dashboard's page is missing\n";

$ids = five_tracks();
learn_answers();
$before = stored();
foreach ( $ids as $id ) { foreach ( array( 'publish', 'history' ) as $page ) { open( page_of( $id, $page ) ); } }
ck( 'opening them stores nothing', stored() === $before, true );
$id               = $ids['dev'];
$changed          = WPCPM_Track_Store::get( $id );
$changed['label'] = 'Developer track, renamed';
WPCPM_Track_Store::save( $id, $changed );
on_track( 'dev', 4 );
$GLOBALS['page'] = false;
$form = form_of( open( OLD . '&wpcpm_publish=' . $id ), WPCPM_Track_Builder::ACTION_PUBLISH );
$to   = press( $form );
ck( 'the old screen\'s Publish carries no copy and does not ask: it publishes', array( isset( $form['wpcpm_track_revision'] ), $to, WPCPM_Track_Store::published( $id )['label'] ), array( false, OLD . '&wpcpm_publish=' . $id, 'Developer track, renamed' ) );
$GLOBALS['page'] = true;

printf( "\n%s (%d checks)\n", 0 === $fails ? 'ALL PASS' : $fails . ' FAILED', $total );
exit( 0 === $fails ? 0 : 1 );
