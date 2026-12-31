<?php
/**
 * The list of a track's questions shows the rows a student gets: each heading on a line of its own with its questions under
 * it, and what a question that other tracks ask too means (bin/stubs/tracks-world.php).
 *
 * Run from the plugin root:  php bin/test-track-rows.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/temp-dir.php';
require_once __DIR__ . '/stubs/tracks-world.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-semester-report.php';

/** The pages, their forms, and the place a page's list has chosen. */
function group_of( $id, $group, $more = '' ) { return DASH . '?wpcpm_view=tracks&wpcpm_track=' . $id . '&wpcpm_track_page=questions&wpcpm_group=' . $group . $more; }
function question_of( $id, $column ) { return DASH . '?wpcpm_view=tracks&wpcpm_track=' . $id . '&wpcpm_question=' . rawurlencode( $column ); }
/** The lines of a page's list in order: a heading as `= its words`, a question as its column. */
function lines_of( $markup ) {
	preg_match_all( '#<tr role="row" id="[^"]*" class="(wpcpm-question|wpcpm-questions__heading)"([^>]*)>(.*?)</tr>#s', (string) $markup, $found, PREG_SET_ORDER );
	$lines = array();
	foreach ( $found as $line ) {
		if ( 'wpcpm-question' === $line[1] ) { $lines[] = 1 === preg_match( '#data-wpcpm-column="([^"]*)"#', $line[2], $column ) ? html_entity_decode( $column[1], ENT_QUOTES ) : ''; continue; }
		$words   = 1 === preg_match( '#<th[^>]*>(.*?)</th>#s', $line[3], $cell ) ? plain( $cell[1] ) : '';
		$lines[] = ( has( $line[2], ' hidden' ) ? '- ' : '= ' ) . $words . ( has( plain( $line[3] ), 'One row' ) ? '' : ' (no row)' );
	}
	return $lines;
}
/** The addresses of "Add a question here", by the heading each stands beside. */
function here_of( $markup ) {
	preg_match_all( '#<tr role="row" id="[^"]*" class="wpcpm-questions__heading"[^>]*><th[^>]*>(.*?)</th>.*?<a [^>]*href="([^"]*)"[^>]*>(.*?)</a>#s', (string) $markup, $found, PREG_SET_ORDER );
	$out = array();
	foreach ( $found as $one ) { $out[ plain( $one[1] ) ] = array( html_entity_decode( $one[2], ENT_QUOTES ), plain( $one[3] ) ); }
	return $out;
}

$ask   = static function ( $words, array $more = array() ) { return $more + array( 'type' => 'text', 'label' => $words, 'group' => 'project' ); };
$draft = static function ( array $questions, $key ) { return a_draft( 'Example ' . $key, 'Status ' . $key, $key, array( 'hue' => 'blue', 'questions' => $questions ) ); };
$asks  = array(
	'Alone'  => $ask( 'Alone' ),
	'One'    => $ask( 'One', array( 'lead' => 'Exercise & "one"' ) ),
	'Two'    => $ask( 'Two' ),
	'Three'  => $ask( 'Three', array( 'subgroup' => 'A subheading' ) ),
	'Four'   => $ask( 'Four', array( 'subgroup' => 'A subheading' ) ),
	'Five'   => $ask( 'Five', array( 'subgroup' => 'A subheading', 'lead' => 'Exercise two' ) ),
);
$rows  = 'Each heading is one row of the student\'s form.';
$alone = 'A question with no heading above it is a row of its own.';

echo "\n=== The list shows the student's rows ===\n";

fresh_site();
$id   = $draft( $asks, 'example-rows' );
$page = open( group_of( $id, 'project' ) );
ck( 'a heading is a line of its own over its questions, and says One row', array_values( preg_grep( '/^- /', lines_of( $page ), PREG_GREP_INVERT ) ), array( 'Alone', '= Exercise & "one"', 'One', 'Two', '= A subheading', 'Three', 'Four', '= Exercise two', 'Five' ) );
ck( 'the heading is not said a second time in its question\'s row', substr_count( plain( $page ), 'Exercise & "one"' ) - substr_count( plain( element( $page, '<select' ) ), 'Exercise & "one"' ), 2 );
ck( 'one sentence over the list says what a heading is, and one what a question without one is', array( substr_count( plain( $page ), $rows ), substr_count( plain( $page ), $alone ), strpos( $page, 'Each heading' ) < strpos( $page, 'class="wpcpm-questions"' ) ), array( 1, 1, true ) );
$bare = $draft( array( 'Alone' => $asks['Alone'] ), 'example-bare' );
$full = $draft( array( 'One' => $asks['One'] ), 'example-full' );
ck( 'each where it is so', array( has( plain( open( group_of( $bare, 'project' ) ) ), $rows ), has( plain( open( group_of( $bare, 'project' ) ) ), $alone ), has( plain( open( group_of( $full, 'project' ) ) ), $alone ), has( plain( open( group_of( $full, 'wrapup' ) ) ), $rows ) ), array( false, true, false, false ) );

$node = trim( (string) shell_exec( 'command -v node' ) );
if ( '' === $node ) {
	echo "  skipped: there is no node here, so the script is not run on the page\n";
} else {
	$file = wpcpm_test_tempnam( 'rows', 'json' );
	file_put_contents( $file, json_encode( tree( $page ) ) );
	exec( escapeshellarg( $node ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'bin/js/track-editor-move.js' ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'assets/js/track-editor.js' ) . ' ' . escapeshellarg( $file ) . ' rows 2>&1', $said, $code );
	ck( 'the script keeps each heading with its question, and chooses a heading\'s place in the form', array( $code, preg_grep( '/^FAIL|exp:|Error/', $said ), count( preg_grep( '/^ok /', $said ) ) ), array( 0, array(), 5 ) );
}

$bad = array();
foreach ( array( '50h', '150h', 'dev', 'design' ) as $key ) {
	$track = track( $key );
	$under = WPCPM_Track_Headings::under( WPCPM_Track_Store::get( $track ) );
	foreach ( array( 'onboarding', 'project', 'wrapup' ) as $group ) {
		$want = array();
		foreach ( WPCPM_Track_Store::get( $track )['questions'] as $column => $spec ) {
			if ( $group !== $spec['group'] ) { continue; }
			if ( (string) $column === $under[ $column ]['first'] && '' !== $under[ $column ]['words'] ) { $want[] = '= ' . preg_replace( '/\s+/', ' ', trim( $under[ $column ]['words'] ) ); }
			$want[] = (string) $column;
		}
		if ( array_values( preg_grep( '/^- /', lines_of( open( group_of( $track, $group ) ) ), PREG_GREP_INVERT ) ) !== $want ) { $bad[] = "$key $group"; }
	}
}
ck( 'the lines of the program\'s own tracks are the rows of their students\' forms', $bad, array() );

echo "\n=== Add a question here ===\n";

$here = here_of( $page );
ck( 'each heading has the way to add one under it, which says where to a screen reader', array( array_keys( $here ), $here['Exercise two'][1] ?? '' ), array( array( 'Exercise & "one"', 'A subheading', 'Exercise two' ), 'Add a question here under Exercise two' ) );
/** The words of the place a page's list has chosen. */
$chosen = static function ( $markup ) { return 1 === preg_match( '#<select[^>]* name="wpcpm_place".*?<option value="[^"]*" selected>(.*?)</option>#s', $markup, $found ) ? html_entity_decode( $found[1], ENT_QUOTES ) : ''; };
$to     = $here['Exercise & "one"'][0] ?? group_of( $id, 'project' );
ck( 'it opens the form that adds, with the place behind the heading\'s last question', array( has( $to, '#wpcpm-questions-add-project' ), $chosen( open( $to ) ), $chosen( open( $here['Exercise two'][0] ?? '' ) ) ), array( true, 'After Two', 'After Five' ) );
press( array( 'wpcpm_label' => 'Another', 'wpcpm_type' => 'text' ) + form_of( open( $to ), WPCPM_Track_Editor::ACTION_ADD ) );
ck( 'so the question stands there at once', array_slice( lines_of( open( group_of( $id, 'project' ) ) ), 1, 4 ), array( '= Exercise & "one"', 'One', 'Two', 'Another' ) );
ck( 'and the same address leads behind that one next', $chosen( open( $to ) ), 'After Another' );

echo "\n=== A question that other tracks ask too ===\n";

$says   = 'other tracks ask this question too. A change here changes this track only.';
$report = 'One exception: the Semester Report names the links to students\' posts in one track\'s words, whatever the student\'s track.';
$other  = $draft( array( 'One' => $asks['One'] ), 'example-other' );
$page   = plain( open( group_of( $id, 'project' ) ) );
ck( 'the sentence over the list says whether a change reaches them', array( substr_count( $page, 'Shared: ' . $says ), has( $page, 'Semester Report' ) ), array( 1, false ) );
ck( 'and so does the question\'s page, with the tracks, and what other choices do', has( plain( open( question_of( $id, 'One' ) ) ), 'O' . substr( $says, 1 ) . ' With another kind of answer or other choices it gets a name of its own. The other tracks: Example example-full (a draft), Example example-other (a draft).' ), true );
$live = plain( open( question_of( track( 'dev' ), 'Main Contribution Team' ) ) );
ck( 'on a live question the kind of answer is fixed, so nothing is said of it', array( has( $live, 'O' . substr( $says, 1 ) . ' The other tracks: ' ), has( $live, 'With another kind of answer' ) ), array( true, false ) );
ck( 'a question no other track asks says nothing of it', has( plain( open( question_of( $id, 'Alone' ) ) ), $says ), false );

$holds = static function ( array $questions ) use ( $draft ) { static $n = 0; return $draft( $questions, 'example-hold-' . ++$n ); };
$bad   = array();
$whole = array( 'type' => 'select', 'label' => 'Words', 'group' => 'project', 'options' => array( 'Red', 'Blue' ), 'help' => 'Help', 'lead' => 'Lead' );
$mine  = $holds( array( 'Same' => $whole ) );
$their = $holds( array( 'Same' => $whole ) );
$was   = kept( $their );
foreach ( array( 'wpcpm_label' => 'Other words', 'wpcpm_help' => 'Other help', 'wpcpm_lead' => 'Other lead', 'wpcpm_must' => 'required', 'wpcpm_hide_from_institution' => '1', 'wpcpm_place' => 'start-wrapup', 'wpcpm_options' => "Red\nGreen" ) as $box => $value ) {
	$now  = array_map( 'strval', array_keys( WPCPM_Track_Store::get( $mine )['questions'] ) )[0];
	$held = kept( $mine );
	press( array( $box => $value ) + form_of( open( question_of( $mine, $now ) ), WPCPM_Track_Editor::ACTION_SAVE ) );
	if ( kept( $mine ) === $held ) { $bad[] = "$box not kept"; }
	if ( kept( $their ) !== $was ) { $bad[] = "$box reached the other track"; }
}
ck( 'which is so: whatever is changed on one track, the other stays as it is', $bad, array() );

$first = array_values( array_intersect( WPCPM_Semester_Report::LINK_FIELDS, array_keys( WPCPM_Track_Store::get( track( '150h' ) )['questions'] ) ) )[0];
$from  = WPCPM_Track_Store::get( track( '150h' ) );
ck( 'the one thing that is not: the Semester Report has one list of words for the links of all tracks, whose words differ', array( ( new ReflectionMethod( 'WPCPM_Semester_Report', 'link_labels' ) )->getNumberOfParameters(), $from['questions'][ $first ]['label'] === WPCPM_Track_Store::get( track( 'design' ) )['questions'][ $first ]['label'] ), array( 0, false ) );
ck( 'which the page of such a question says, and the list where one is in it', array( has( plain( open( question_of( track( 'design' ), $first ) ) ), $report ), has( plain( open( group_of( track( 'design' ), $from['questions'][ $first ]['group'] ) ) ), $report ), has( $live, 'Semester Report' ), has( plain( open( group_of( track( '50h' ), 'onboarding' ) ) ), 'Semester Report' ) ), array( true, true, false, false ) );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
