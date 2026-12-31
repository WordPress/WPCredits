<?php
/**
 * A program track as data: the Track Builder's palette and definition (1.100.0).
 *
 * Every rule is a function of its arguments, so each is asked here directly: a definition every
 * rule accepts, then one thing broken at a time, each check expecting exactly the one code its
 * rule gives. What the rules must never refuse - the four original tracks' seeds and the forms
 * they compile to - is held in bin/test-track-definitions.php and bin/test-report-form.php.
 *
 * The partners' narrative is a property of its own: text, trimmed, each line break one character,
 * and gone when empty; measured by the save's rule alone, never by `validate()`, which every compile
 * runs; and never in the compiled row, which the autoloaded index holds.
 *
 * Run from the plugin root:  php bin/test-track-definition.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

function __( $s, $d = null ) { return $s; }
function _n( $single, $plural, $number, $d = null ) { return 1 === (int) $number ? $single : $plural; }
function wp_json_encode( $v, $o = 0 ) { return json_encode( $v, $o ); }
function wp_slash( $v ) { return is_array( $v ) ? array_map( 'wp_slash', $v ) : addslashes( (string) $v ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : stripslashes( (string) $v ); }

require_once __DIR__ . '/../includes/tracks/class-wpcpm-track-palette.php';
require_once __DIR__ . '/../includes/tracks/class-wpcpm-track-definition.php';
// For their constants alone: the four original tracks' statuses and keys are the plugin's rather
// than the site's, so `status_reserved` reads them from `WPCPM_Tracks::RESERVED_PAIRS`, which names
// the program map's status constants.
require_once __DIR__ . '/../includes/class-wpcpm-program.php';
require_once __DIR__ . '/../includes/tracks/class-wpcpm-tracks.php';

$fails = 0;
$total = 0;

function ck( $label, $got, $want ) {
	global $fails, $total;

	++$total;

	// A check may hand over a closure, so a method or a constant this version lacks fails that one
	// check rather than ending the run, as bin/test-sponsor-events.php's checks do.
	if ( $got instanceof Closure ) {
		try {
			$got = $got();
		} catch ( Throwable $e ) {
			$got = 'threw ' . get_class( $e ) . ': ' . $e->getMessage();
		}
	}

	if ( $got === $want ) {
		printf( "ok   %s\n", $label );
		return;
	}

	++$fails;
	printf( "FAIL %s\n     got:  %s\n     want: %s\n", $label, var_export( $got, true ), var_export( $want, true ) );
}

/** The codes of what `validate()` refused, in the order it found them. */
function codes( array $errors ) {
	return array_column( $errors, 'code' );
}

/** A definition every rule accepts. Each check below breaks one thing about a copy of it. */
function valid() {
	return array(
		'schema_version'  => 1,
		'status'          => 'Marketing Track',
		'key'             => 'marketing',
		'label'           => 'Marketing Track',
		'course_url'      => 'https://learn.wordpress.org/course/wordpress-credits-marketing-track/',
		'learn_course_id' => 500001,
		'hours_target'    => 120,
		'hue'             => 'cyan',
		'questions'       => array(
			'Hours'                               => array( 'label' => 'Hours contributed', 'type' => 'number', 'step' => '1', 'min' => 0, 'max' => 10000, 'group' => 'hours', 'airtable_type' => 'number' ),
			'Practical: Campaign Brief - Notes'   => array( 'lead' => 'Practical: Write a Campaign Brief', 'label' => 'Your notes', 'type' => 'textarea', 'group' => 'project', 'airtable_type' => 'multilineText', 'learn_lesson_id' => 500101, 'why' => 'The base shortens the lesson name.' ),
			'Practical: Campaign Brief - Link'    => array( 'label' => 'A link to your brief', 'type' => 'url', 'group' => 'project', 'row' => 'brief', 'airtable_type' => 'url' ),
			'Practical: Campaign Brief - Channel' => array( 'label' => 'The channel you chose', 'type' => 'select', 'group' => 'project', 'options' => array( 'Newsletter', 'Social', 'Blog' ), 'row' => 'brief', 'stack' => true, 'airtable_type' => 'singleSelect' ),
			'Main Contribution Team'              => array( 'label' => 'Your contribution team', 'type' => 'team', 'group' => 'project', 'airtable_type' => 'multipleRecordLinks' ),
			'Alumni program: personal email'      => array( 'label' => 'A personal email', 'type' => 'email', 'group' => 'project', 'hide_from_institution' => true, 'airtable_type' => 'email' ),
			'Company '                            => array( 'label' => 'Your company', 'type' => 'text', 'group' => 'wrapup', 'maxlength' => 100, 'required' => true, 'airtable_type' => 'singleLineText' ),
		),
	);
}

$context = array(
	'tracks'           => array( 'In Sensei' => '150h', 'In Sensei 50h' => '50h', 'Developer Track' => 'dev', 'Designer Track' => 'design' ),
	'refused_statuses' => array( 'Graduate', 'Dropped out', 'Paused', 'Pending graduation' ),
	'reserved_columns' => array( 'Name', 'Email', 'Status', 'Mentor', 'Educational institution', 'Internship Start Date', 'Internship End Date' ),
);

/** What `validate()` says about a copy of the valid definition with one change made to it. */
function refused( callable $change, array $context ) {
	$definition = valid();
	$change( $definition );

	return codes( WPCPM_Track_Definition::validate( $definition, $context ) );
}

/** A change that swaps the valid definition's questions for exactly these. */
function only( array $questions ) {
	return function ( &$d ) use ( $questions ) {
		$d['questions'] = $questions;
	};
}

echo "=== The palette ===\n";

ck( 'seven hues, the four original tracks\' among them', array_keys( WPCPM_Track_Palette::HUES ), array( 'blue', 'cyan', 'teal', 'green', 'red', 'pink', 'purple' ) );
ck( 'slate and amber are no hue: they paint the two states on no track', array( WPCPM_Track_Palette::is_hue( 'slate' ), WPCPM_Track_Palette::is_hue( 'amber' ), WPCPM_Track_Palette::is_hue( 5 ) ), array( false, false, false ) );
ck( 'the chip rule, in the shape dashboard.css gives its own chips', WPCPM_Track_Palette::badge_rule( 'marketing', 'cyan' ), '.wpcpm-badge--marketing{background:rgba(8,145,178,0.12);border-color:rgba(8,145,178,0.35);}' );
ck( 'no rule for a hue outside the palette', WPCPM_Track_Palette::badge_rule( 'marketing', '#ff0000' ), '' );
ck( 'one key pattern, which the definition\'s rule reads as well', array( WPCPM_Track_Palette::KEY_PATTERN, preg_match( WPCPM_Track_Palette::KEY_PATTERN, 'marketing' ), preg_match( WPCPM_Track_Palette::KEY_PATTERN, 'Marketing' ) ), array( '/^[a-z0-9-]{2,20}$/', 1, 0 ) );
ck( 'and none for a key that could carry anything into the stylesheet', array( WPCPM_Track_Palette::badge_rule( 'Marketing', 'cyan' ), WPCPM_Track_Palette::badge_rule( 'a}b{', 'cyan' ), WPCPM_Track_Palette::badge_rule( 'm', 'cyan' ) ), array( '', '', '' ) );

echo "\n=== A definition every rule accepts ===\n";

ck( 'the valid definition passes', WPCPM_Track_Definition::validate( valid(), $context ), array() );
ck( 'and passes with no context at all', WPCPM_Track_Definition::validate( valid() ), array() );

echo "\n=== The track's rules, one at a time ===\n";

ck( 'a property this version does not know', refused( function ( &$d ) { $d['colour'] = 'red'; }, $context ), array( 'unknown_property' ) );
// The partners are this version's own property, never the unknown one above, which would leave the
// track out of every compile: a list this version's rules accept passes, and normalize() keeps it.
ck( 'a sponsors property is one this version knows: a sponsor key there is kept and not refused', refused( function ( &$d ) { $d['sponsors'] = array( 'spoAAAA0000000001' ); }, $context ), array() );
ck( 'normalize() leaves that property as it was', WPCPM_Track_Definition::normalize( valid() + array( 'sponsors' => array( 'spoAAAA0000000001' ) ) )['sponsors'], array( 'spoAAAA0000000001' ) );
// So is the partners' narrative, and validate() asks nothing of it: its length is the save's rule
// alone (below), since a refusal here would leave a published track out of every compile.
ck( 'a partners_narrative property is one this version knows: text there is kept and not refused', refused( function ( &$d ) { $d['partners_narrative'] = 'Twelve students joined the track this term.'; }, $context ), array() );
ck( 'a schema version the site does not read', refused( function ( &$d ) { $d['schema_version'] = 2; }, $context ), array( 'schema_version' ) );
ck( 'no status', refused( function ( &$d ) { $d['status'] = ''; }, $context ), array( 'status_empty' ) );
ck( 'a status over 100 characters', refused( function ( &$d ) { $d['status'] = str_repeat( 'a', 101 ); }, $context ), array( 'status_shape' ) );
ck( 'lengths are counted in characters: sixty accented letters are a status', refused( function ( &$d ) { $d['status'] = str_repeat( "\u{00E9}", 60 ); }, $context ), array() );
ck( 'and a hundred and one of them are too many', refused( function ( &$d ) { $d['status'] = str_repeat( "\u{00E9}", 101 ); }, $context ), array( 'status_shape' ) );
ck( 'a status on two lines', refused( function ( &$d ) { $d['status'] = "Marketing\nTrack"; }, $context ), array( 'status_shape' ) );
ck( 'another track\'s status, whatever its case', refused( function ( &$d ) { $d['status'] = 'designer track'; }, $context ), array( 'status_taken' ) );
$curly                                    = $context;
$curly['tracks']["Writer\u{2019}s Track"] = 'writers';
ck( 'and whichever apostrophe it is typed with', refused( function ( &$d ) { $d['status'] = "writer's track"; }, $curly ), array( 'status_taken' ) );
$accented                                = $context;
$accented['tracks']["\u{00C9}cole Track"] = 'ecole';
ck( 'and in any alphabet: an accented capital folds like a plain one', refused( function ( &$d ) { $d['status'] = "\u{00E9}cole track"; }, $accented ), array( 'status_taken' ) );
ck( 'a status that already means a finished student', refused( function ( &$d ) { $d['status'] = 'Graduate'; }, $context ), array( 'status_refused' ) );
ck( 'or a paused one', refused( function ( &$d ) { $d['status'] = 'paused'; }, $context ), array( 'status_refused' ) );
$locked           = $context;
$locked['locked'] = array( 'status' => 'Marketing Track', 'key' => 'marketing' );
ck( 'a published track keeps its status', refused( function ( &$d ) { $d['status'] = 'Marketing Program'; }, $locked ), array( 'status_locked' ) );
ck( 'and its key', refused( function ( &$d ) { $d['key'] = 'marketing-2'; }, $locked ), array( 'key_locked' ) );
// A track of somebody's own, published, is locked to its own copy rather than to an original
// track's pair, so moved onto one of the four statuses under another key again it is told both.
ck( 'a published track moved onto an original track\'s status and another key still hears that a published track keeps its key; a status of theirs with no key at all is refused by name',
	array(
		refused( function ( &$d ) { $d['status'] = 'Designer Track'; $d['key'] = 'marketing-2'; }, $locked ),
		refused( function ( &$d ) { $d['status'] = 'In Sensei'; unset( $d['key'] ); }, array() ),
	),
	array( array( 'status_reserved', 'status_taken', 'status_locked', 'key_locked' ), array( 'status_reserved', 'key_shape' ) ) );
ck( 'a key with capitals', refused( function ( &$d ) { $d['key'] = 'Marketing'; }, $context ), array( 'key_shape' ) );
ck( 'a key of one character, or of twenty-one', array( refused( function ( &$d ) { $d['key'] = 'm'; }, $context ), refused( function ( &$d ) { $d['key'] = str_repeat( 'm', 21 ); }, $context ) ), array( array( 'key_shape' ), array( 'key_shape' ) ) );
ck( 'a key a chip already paints', refused( function ( &$d ) { $d['key'] = 'sensei'; }, $context ), array( 'key_reserved' ) );
ck( 'an original track\'s key, under a status of its own', refused( function ( &$d ) { $d['key'] = 'design'; }, $context ), array( 'key_reserved' ) );
$research                             = $context;
$research['tracks']['Research Track'] = 'research';
ck( 'another Track Builder track\'s key', refused( function ( &$d ) { $d['key'] = 'research'; }, $research ), array( 'key_taken' ) );
// An original track's status belongs with its key whatever the context holds (the design's
// decision 37): refused by name, before `status_taken`, which can only say what the other tracks
// hold.
$originals = array( 'In Sensei' => '150h', 'In Sensei 50h' => '50h', 'Developer Track' => 'dev', 'Designer Track' => 'design' );
$by_name   = array();
foreach ( $originals as $original => $original_key ) {
	$by_name[ $original ] = array(
		refused( function ( &$d ) use ( $original ) { $d['status'] = $original; }, array() ),
		refused( function ( &$d ) use ( $original_key ) { $d['key'] = $original_key; }, array() ),
	);
}
ck( 'an original track\'s status under a key of its own is refused by name, and its key under a status of its own as reserved, with no other track in the context', $by_name, array_fill_keys( array_keys( $originals ), array( array( 'status_reserved' ), array( 'key_reserved' ) ) ) );
ck( 'and with the other tracks there, by name before status_taken', refused( function ( &$d ) { $d['status'] = 'Designer Track'; }, $context ), array( 'status_reserved', 'status_taken' ) );
$said = WPCPM_Track_Definition::validate( array_merge( valid(), array( 'status' => 'In Sensei' ) ), array() );
ck( 'saying whose status it is, and the key that track keeps', $said[0]['message'], 'This status belongs to one of the program\'s four original tracks, which keeps the key 150h; a new track needs a status of its own.' );
// The store locks a definition holding one of the four statuses to that status's pair, published or
// not, so under that lock a key other than the pair's is the reserved status's refusal, whose
// sentence names the key the track keeps: "A published track keeps its key" would be untrue of a
// track never published, and the sentence is what a manager reads who typed another key on the
// original track's own page.
$kept  = array();
$moved = array();
$keeps = array();
foreach ( $originals as $original => $original_key ) {
	$lock = array(
		'tracks' => array_diff_key( $originals, array( $original => true ) ),
		'locked' => array( 'status' => $original, 'key' => $original_key ),
	);

	$moved_definition           = valid();
	$moved_definition['status'] = $original;
	$moved_errors               = WPCPM_Track_Definition::validate( $moved_definition, $lock );

	$kept[ $original ]  = refused( function ( &$d ) use ( $original, $original_key ) { $d['status'] = $original; $d['key'] = $original_key; }, $lock );
	$moved[ $original ] = array( codes( $moved_errors ), isset( $moved_errors[0]['message'] ) ? $moved_errors[0]['message'] : '' );
	$keeps[ $original ] = array( array( 'status_reserved' ), 'This status belongs to one of the program\'s four original tracks, which keeps the key ' . $original_key . '; a new track needs a status of its own.' );
}
ck( 'an original track\'s own definition keeps its status and reserved key under the lock the store gives it, and another key under that lock is refused by name, naming the key the track keeps, never as a published track\'s key',
	array( $kept, $moved ),
	array( array_fill_keys( array_keys( $originals ), array() ), $keeps ) );
ck( 'no name', refused( function ( &$d ) { $d['label'] = '  '; }, $context ), array( 'label_empty' ) );
$named           = $context;
$named['labels'] = array( 'In Sensei' => 'WordPress Credits Program 150h', 'Developer Track' => 'Developer Track' );
ck( 'a name another track already goes by, whatever its case', refused( function ( &$d ) { $d['label'] = 'wordpress credits program 150h'; }, $named ), array( 'label_taken' ) );
ck( 'or another track\'s status, which the institution import matches as well', refused( function ( &$d ) { $d['label'] = 'In Sensei 50h'; }, $named ), array( 'label_taken' ) );
ck( 'a name equal to the track\'s own status passes: the Developer Track is named so', refused( function ( &$d ) { $d['label'] = 'Marketing Track'; }, $named ), array() );
// The mirror of `label_taken` (the final review of T2a, its M1): one track's status may not be
// another's name either, so the refusal no longer depends on which of the two is published first.
ck( 'a status another track goes by as its name, whatever its case: the import would match one cell to both', array( refused( function ( &$d ) { $d['status'] = 'WordPress Credits Program 150h'; }, $named ), refused( function ( &$d ) { $d['status'] = 'wordpress credits program 150h'; }, $named ) ), array( array( 'status_named' ), array( 'status_named' ) ) );
ck( 'a course link that is not a Learn course', array( refused( function ( &$d ) { $d['course_url'] = 'http://learn.wordpress.org/course/marketing/'; }, $context ), refused( function ( &$d ) { $d['course_url'] = 'https://example.org/course/marketing/'; }, $context ) ), array( array( 'course_url' ), array( 'course_url' ) ) );
// The Track Builder hands the course link over as typed, percent octets and all, so a link that
// holds one reaches this rule whole and is refused here, by its sentence, rather than cleaned into
// another course's name on the way in.
ck( 'a course link holding a percent octet, as an accented letter is written in an address', refused( function ( &$d ) { $d['course_url'] = 'https://learn.wordpress.org/course/programaci%C3%B3n/'; }, $context ), array( 'course_url' ) );
ck( 'no course link at all is fine', refused( function ( &$d ) { $d['course_url'] = ''; unset( $d['learn_course_id'] ); }, $context ), array() );
// The slug is capped at 120 characters here and in `WPCPM_Learn::COURSE_LINK`, which are one rule
// in two files: an unbounded repeat on a link a person can type is the shape that backtracks (the
// final review of T3c). Learn's own longest slug is nowhere near it.
ck( 'a course link whose name runs past 120 characters', refused( function ( &$d ) { $d['course_url'] = 'https://learn.wordpress.org/course/' . str_repeat( 'a', 121 ) . '/'; }, $context ), array( 'course_url' ) );
ck( 'a course ID that is not a whole number', array( refused( function ( &$d ) { $d['learn_course_id'] = -1; }, $context ), refused( function ( &$d ) { $d['learn_course_id'] = '500001'; }, $context ) ), array( array( 'course_id' ), array( 'course_id' ) ) );
ck( 'an hours target that is not a whole number of hours', array( refused( function ( &$d ) { $d['hours_target'] = -5; }, $context ), refused( function ( &$d ) { $d['hours_target'] = '150'; }, $context ) ), array( array( 'hours_target' ), array( 'hours_target' ) ) );
ck( 'no hours target is a track that counts none, and 0 says the same', array( refused( function ( &$d ) { unset( $d['hours_target'] ); }, $context ), refused( function ( &$d ) { $d['hours_target'] = 0; }, $context ) ), array( array(), array() ) );
ck( 'a hue outside the palette, a reserved one included, or none', array( refused( function ( &$d ) { $d['hue'] = 'slate'; }, $context ), refused( function ( &$d ) { unset( $d['hue'] ); }, $context ) ), array( array( 'hue' ), array( 'hue' ) ) );
ck( 'a track\'s partners, each a sponsor key, the migrated and the minted shape both', refused( function ( &$d ) { $d['sponsors'] = array( 'spoAAAA0000000001', 'recSEED0000000001' ); }, $context ), array() );
ck( 'partners that are not a list at all', refused( function ( &$d ) { $d['sponsors'] = 'spoAAAA0000000001'; }, $context ), array( 'sponsors_shape' ) );
ck( 'a partner that is not a string', refused( function ( &$d ) { $d['sponsors'] = array( 'spoAAAA0000000001', 7 ); }, $context ), array( 'sponsors_shape' ) );
ck( 'a partner that is not a sponsor key', refused( function ( &$d ) { $d['sponsors'] = array( 'notakey' ); }, $context ), array( 'sponsors_key' ) );
ck( 'the same sponsor named twice, before normalize() dedupes it', refused( function ( &$d ) { $d['sponsors'] = array( 'spoAAAA0000000001', 'spoAAAA0000000001' ); }, $context ), array( 'sponsors_repeat' ) );
$deduped              = valid();
$deduped['sponsors']  = array( 'spoAAAA0000000001', 'spoAAAA0000000001' );
ck( 'and clean once normalize() dedupes it first', codes( WPCPM_Track_Definition::validate( WPCPM_Track_Definition::normalize( $deduped ), $context ) ), array() );
$eleven = array();
for ( $i = 1; $i <= 11; $i++ ) {
	$eleven[] = 'spoAAAA' . str_pad( (string) $i, 10, '0', STR_PAD_LEFT );
}
ck( 'more than ten partners: a track is a partnership, not a listing', refused( function ( &$d ) use ( $eleven ) { $d['sponsors'] = $eleven; }, $context ), array( 'sponsors_count' ) );
ck( 'questions that are not a list of questions', refused( function ( &$d ) { $d['questions'] = 'none'; }, $context ), array( 'questions_shape' ) );
ck( 'an empty form is a blank track, not an error', refused( function ( &$d ) { $d['questions'] = array(); }, $context ), array() );

echo "\n=== A question's rules, one at a time ===\n";

$note = array( 'label' => 'Your notes', 'type' => 'textarea', 'group' => 'project' );

ck( 'a column name of spaces', refused( only( array( '   ' => $note ) ), $context ), array( 'column_shape' ) );
ck( 'a column name over 255 characters', refused( only( array( str_repeat( 'c', 256 ) => $note ) ), $context ), array( 'column_shape' ) );
ck( 'a column name that is a number alone', refused( only( array( '2024' => $note ) ), $context ), array( 'column_numeric' ) );
ck( 'or a negative whole number, which PHP turns into an integer key as well', refused( only( array( '-1' => $note ) ), $context ), array( 'column_numeric' ) );
ck( 'while a number with a leading zero stays a string, and passes', refused( only( array( '007' => $note ) ), $context ), array() );
ck( 'a column the syncs own, which a student could then change', refused( only( array( 'Status' => $note ) ), $context ), array( 'column_reserved' ) );
ck( 'or one a capital or a space away from it', array( refused( only( array( 'status' => $note ) ), $context ), refused( only( array( 'STATUS' => $note ) ), $context ), refused( only( array( 'Status ' => $note ) ), $context ) ), array( array( 'column_reserved' ), array( 'column_reserved' ), array( 'column_reserved' ) ) );
ck( 'a column name ending in a space is taken as it is, like the base\'s own "Company "', refused( only( array( 'Company ' => $note ) ), $context ), array() );
ck( 'a question that is not a question', refused( only( array( 'Notes' => 'textarea' ) ), $context ), array( 'question_shape' ) );
ck( 'a property this version does not know', refused( only( array( 'Notes' => $note + array( 'colour' => 'red' ) ) ), $context ), array( 'unknown_property' ) );
ck( 'a control the form does not draw', refused( only( array( 'Notes' => array( 'type' => 'date' ) + $note ) ), $context ), array( 'type_unknown' ) );
ck( 'no words for the student', refused( only( array( 'Notes' => array( 'label' => '' ) + $note ) ), $context ), array( 'label_empty' ) );
ck( 'a group the form does not have', refused( only( array( 'Notes' => array( 'group' => 'extra' ) + $note ) ), $context ), array( 'group_unknown' ) );
ck( 'a hint that is not words', refused( only( array( 'Notes' => $note + array( 'help' => array( 'x' ) ) ) ), $context ), array( 'text_shape' ) );
ck( 'a flag that is not true', refused( only( array( 'Notes' => $note + array( 'required' => 1 ) ) ), $context ), array( 'flag_shape' ) );
ck( 'or a flag that is null, which isset() would not see', refused( only( array( 'Notes' => $note + array( 'required' => null ) ) ), $context ), array( 'flag_shape' ) );
ck( 'a row named like a sentence', refused( only( array( 'Notes' => $note + array( 'row' => 'Brief A' ) ) ), $context ), array( 'row_shape' ) );
ck( 'a stack outside a row', refused( only( array( 'Notes' => $note + array( 'stack' => true ) ) ), $context ), array( 'stack_without_row' ) );

// The owner, 30 December 2026: what the form calls optional holds no student back, so a question can say it.
ck( 'a question may say it can stay empty, but not beside required, which says the opposite',
	array(
		refused( only( array( 'Notes' => $note + array( 'optional' => true ) ) ), $context ),
		refused( only( array( 'Notes' => $note + array( 'optional' => true, 'required' => true ) ) ), $context ),
	),
	array( array(), array( 'optional_required' ) ) );
ck( 'one answer is enough only for the questions under a heading, so the question that starts one says it',
	array(
		refused( only( array( 'Notes' => $note + array( 'one_answer' => true, 'lead' => 'Complete one of these' ) ) ), $context ),
		refused( only( array( 'Notes' => $note + array( 'one_answer' => true, 'subgroup' => 'Complete one of these' ) ) ), $context ),
		refused( only( array( 'Notes' => $note + array( 'one_answer' => true ) ) ), $context ),
	),
	array( array(), array(), array( 'one_answer_heading' ) ) );

$course = array( 'type' => 'number', 'step' => '1', 'min' => 0, 'max' => 100, 'group' => 'onboarding' );
$text   = array( 'type' => 'textarea', 'group' => 'project' );
$worded = array(
	'Course A' => array( 'label' => 'Course A', 'lead' => 'Complete one of the following courses' ) + $course,
	'Notes'    => array( 'label' => 'Notes' ) + $text,
	'Course B' => array( 'label' => 'Course B' ) + $course,
	'Extra A'  => array( 'label' => 'Extra A', 'lead' => 'Optional courses' ) + $course,
	'Extra B'  => array( 'label' => 'Extra B' ) + $course,
	'Extra C'  => array( 'label' => 'Extra C', 'required' => true ) + $course,
	'Site'     => array( 'label' => 'Your website', 'subgroup' => 'Create your website', 'type' => 'url', 'group' => 'onboarding' ),
	'Modules'  => array( 'label' => 'Optional modules you took', 'help' => 'One per line. Leave empty if you took none.' ) + $text,
	'Second'   => array( 'label' => 'A second project, if you had one', 'help' => 'Optional. Leave empty if you worked on one project.' ) + $text,
	'Blog'     => array( 'label' => 'Your blog URL (optional)', 'type' => 'url', 'group' => 'wrapup' ),
	'Code'     => array( 'label' => 'Your code', 'help' => 'Leave empty if you see none.', 'type' => 'text', 'group' => 'wrapup', 'read_only' => true ),
);
$said   = WPCPM_Track_Definition::say_optional( array( 'questions' => $worded ) )['questions'];
$has    = static function ( $flag ) use ( $said ) { return array_keys( array_filter( $said, static function ( $spec ) use ( $flag ) { return ! empty( $spec[ $flag ] ); } ) ); };
ck( 'the update reads the form\'s own words: the row headed "Complete one of the following courses" needs one answer, across another group\'s question in between',
	$has( 'one_answer' ), array( 'Course A' ) );
ck( 'and what stands under "Optional", or says it is optional or may be left empty, may stay empty: never one marked required or filled in by the program, and never past the next heading',
	$has( 'optional' ), array( 'Extra A', 'Extra B', 'Modules', 'Second', 'Blog' ) );
$near = array(
	'Profile' => array( 'label' => 'Your profile', 'help' => 'Optional courses are listed below. Enter your profile URL here.', 'type' => 'url', 'group' => 'onboarding' ),
	'Report'  => array( 'label' => 'Your report', 'help' => 'Do not leave it empty if you took part.' ) + $text,
);
$plain = array();
foreach ( array( 'Optional: Add a link if you have one.', 'Optional. Your site.', 'optional, for your profile', '(Optional) Your site.', 'Optional' ) as $i => $help ) {
	$plain[ 'Q' . $i ] = array( 'label' => 'A link', 'help' => $help ) + $text;
}
ck( 'help that says it is optional in its first word does, whatever stands after the word',
	array_column( WPCPM_Track_Definition::say_optional( array( 'questions' => $plain ) )['questions'], 'optional' ), array_fill( 0, 5, true ) );
ck( 'words that only come near it change nothing: help about other optional things, or that says not to leave it empty',
	WPCPM_Track_Definition::say_optional( array( 'questions' => $near ) )['questions'], $near );
ck( 'nothing else changes: without the two flags every question is the one it was, and asked twice it answers the same',
	array(
		array_map( static function ( $spec ) { return array_diff_key( $spec, array( 'optional' => 1, 'one_answer' => 1 ) ); }, $said ) === $worded,
		WPCPM_Track_Definition::say_optional( array( 'questions' => $said ) )['questions'] === $said,
	),
	array( true, true ) );

$grade = array( 'label' => 'Final grade', 'type' => 'number', 'step' => '0.01', 'min' => 0, 'max' => 100, 'group' => 'onboarding' );
ck( 'a number with every bound passes', refused( only( array( 'Grade' => $grade ) ), $context ), array() );
ck( 'a number with no step', refused( only( array( 'Grade' => array_diff_key( $grade, array( 'step' => 1 ) ) ) ), $context ), array( 'number_bounds' ) );
ck( 'a number whose lowest value is above its highest', refused( only( array( 'Grade' => array( 'min' => 101 ) + $grade ) ), $context ), array( 'number_bounds' ) );
ck( 'a number with a step of zero', refused( only( array( 'Grade' => array( 'step' => '0' ) + $grade ) ), $context ), array( 'number_bounds' ) );
ck( 'a bound no JSON can hold', refused( only( array( 'Grade' => array( 'max' => INF ) + $grade ) ), $context ), array( 'number_bounds' ) );
ck( 'bounds on something that is not a number', refused( only( array( 'Notes' => $note + array( 'min' => 0 ) ) ), $context ), array( 'number_only' ) );

$pick = array( 'label' => 'Tool', 'type' => 'select', 'group' => 'project', 'options' => array( 'WordPress Studio', 'MAAMP', 'DevKinsta' ) );
ck( 'a select with its choices passes', refused( only( array( 'Tool' => $pick ) ), $context ), array() );
ck( 'a select with no choices', refused( only( array( 'Tool' => array_diff_key( $pick, array( 'options' => 1 ) ) ) ), $context ), array( 'options_shape' ) );
ck( 'a choice written twice', refused( only( array( 'Tool' => array( 'options' => array( 'A', 'A' ) ) + $pick ) ), $context ), array( 'options_shape' ) );
ck( 'an empty choice', refused( only( array( 'Tool' => array( 'options' => array( 'A', ' ' ) ) + $pick ) ), $context ), array( 'options_shape' ) );
ck( 'choices on something that is not a select', refused( only( array( 'Notes' => $note + array( 'options' => array( 'A' ) ) ) ), $context ), array( 'options_only' ) );
ck( 'a length limit on a link', refused( only( array( 'Link' => array( 'label' => 'Link', 'type' => 'url', 'group' => 'project', 'maxlength' => 100 ) ) ), $context ), array( 'maxlength_shape' ) );
ck( 'a length limit of nothing, or written as words', array( refused( only( array( 'Notes' => $note + array( 'maxlength' => 0 ) ) ), $context ), refused( only( array( 'Notes' => $note + array( 'maxlength' => '100' ) ) ), $context ) ), array( array( 'maxlength_shape' ), array( 'maxlength_shape' ) ) );
// Open item 7, settled 12 September 2026: text only. A textarea already draws maxlength="5000"
// and saves capped at the same figure, so a spec value would lower a limit rather than add one,
// and a browser maxlength on a prose box stops typing with no message.
ck( 'a length limit on a text box of many lines', refused( only( array( 'Notes' => $note + array( 'maxlength' => 200 ) ) ), $context ), array( 'maxlength_shape' ) );
ck( 'while one on a single-line box is accepted, which is where all four tracks use it', refused( only( array( 'Slack Name' => array( 'label' => 'Slack', 'type' => 'text', 'group' => 'project', 'maxlength' => 100 ) ) ), $context ), array() );

ck( 'monospace on a one-line box', refused( only( array( 'Name on the brief' => array( 'label' => 'Name', 'type' => 'text', 'group' => 'project', 'mono' => true ) ) ), $context ), array( 'mono_only' ) );

$team = array( 'label' => 'Your contribution team', 'type' => 'team', 'group' => 'project' );
ck( 'the team question writing any column but its own', refused( only( array( 'Second Team' => $team ) ), $context ), array( 'team_column' ) );
ck( 'the team asked twice', refused( only( array( 'Main Contribution Team' => $team, 'Second Team' => $team ) ), $context ), array( 'team_column', 'team_twice' ) );
ck( 'a computed Airtable column, which refuses every write', refused( only( array( 'Notes' => $note + array( 'airtable_type' => 'formula' ) ) ), $context ), array( 'airtable_type' ) );
ck( 'a linked-record column under anything but the team question', refused( only( array( 'Link' => array( 'label' => 'Link', 'type' => 'url', 'group' => 'project', 'airtable_type' => 'multipleRecordLinks' ) ) ), $context ), array( 'airtable_link' ) );
ck( 'and the team question under anything but a linked-record column', refused( only( array( 'Main Contribution Team' => $team + array( 'airtable_type' => 'singleLineText' ) ) ), $context ), array( 'airtable_link' ) );
ck( 'a Learn lesson ID that is not a whole number', refused( only( array( 'Notes' => $note + array( 'learn_lesson_id' => -3 ) ) ), $context ), array( 'lesson_shape' ) );

echo "\n=== normalize() ===\n";

$messy                    = valid();
$messy['status']          = '  Marketing Track ';
$messy['label']           = ' Marketing Track  ';
$messy['hours_target']    = '';
$messy['questions']['Company ']['required'] = false;
unset( $messy['schema_version'], $messy['questions']['Alumni program: personal email']['hide_from_institution'] );
$clean = WPCPM_Track_Definition::normalize( $messy );

ck( 'the status and the name are trimmed', array( $clean['status'], $clean['label'] ), array( 'Marketing Track', 'Marketing Track' ) );
ck( 'a column name is not: it is the key, verbatim', array_key_exists( 'Company ', $clean['questions'] ), true );
ck( 'an empty hours target is no target, and is stored as nothing', array_key_exists( 'hours_target', $clean ), false );
$null                 = valid();
$null['hours_target'] = null;
ck( 'so is a null one', array_key_exists( 'hours_target', WPCPM_Track_Definition::normalize( $null ) ), false );
ck( 'the schema version is filled in', $clean['schema_version'], 1 );
ck( 'an email question is kept off the institution\'s view whatever it said', $clean['questions']['Alumni program: personal email']['hide_from_institution'], true );
ck( 'a flag that is false is dropped, so two definitions that mean the same are the same bytes', array_key_exists( 'required', $clean['questions']['Company '] ), false );
$unset                                      = valid();
$unset['questions']['Company ']['required'] = null;
ck( 'and so is a flag that is null', array_key_exists( 'required', WPCPM_Track_Definition::normalize( $unset )['questions']['Company '] ), false );
ck( 'and the questions keep their order', array_keys( $clean['questions'] ), array_keys( valid()['questions'] ) );
ck( 'normalizing twice changes nothing', WPCPM_Track_Definition::normalize( $clean ), $clean );
$empty_sponsors             = valid();
$empty_sponsors['sponsors'] = array();
ck( 'an empty partner list is no partners, and is stored as nothing, the way an empty hours target is', array_key_exists( 'sponsors', WPCPM_Track_Definition::normalize( $empty_sponsors ) ), false );
$gappy             = valid();
$gappy['sponsors'] = array( 3 => 'spoAAAA0000000001' );
ck( 'and a partner list with holes is reindexed to the keys it holds', WPCPM_Track_Definition::normalize( $gappy )['sponsors'], array( 'spoAAAA0000000001' ) );
$told                       = valid();
$told['partners_narrative'] = "  First line.\r\nSecond line.\rThird line.\n\n";
ck( 'a partners\' narrative is trimmed and every line break kept as one newline, whichever the browser posted, and normalizing it again changes nothing',
	array( WPCPM_Track_Definition::normalize( $told )['partners_narrative'], WPCPM_Track_Definition::normalize( WPCPM_Track_Definition::normalize( $told ) ) === WPCPM_Track_Definition::normalize( $told ) ),
	array( "First line.\nSecond line.\nThird line.", true ) );
$kept_or_not = array();
foreach ( array( '', " \r\n\t ", null, array( 'Not', 'text' ) ) as $narrative ) {
	$given                       = valid();
	$given['partners_narrative'] = $narrative;
	$normalized                  = WPCPM_Track_Definition::normalize( $given );
	$kept_or_not[]               = array_key_exists( 'partners_narrative', $normalized ) ? $normalized['partners_narrative'] : 'none';
}
ck( 'an empty narrative, one of spaces and line breaks alone, or a null one is no narrative, stored as nothing the way an empty hours target is; one that is not text is left as it is, for the save\'s rule to refuse',
	$kept_or_not,
	array( 'none', 'none', 'none', array( 'Not', 'text' ) ) );

echo "\n=== Storage ===\n";

$tricky = valid();
$tricky['questions']['Practical: Campaign Brief - Notes']['label'] = 'Back\\slash, "quoted", the Site' . "\u{2019}" . 's own';
$json   = WPCPM_Track_Definition::encode( $tricky );

ck( 'a definition survives encoding byte for byte', WPCPM_Track_Definition::decode( $json ), $tricky );
ck( 'the typographic apostrophe is stored as the character it is', false !== strpos( $json, "Site\u{2019}s" ), true );
ck( 'and a course address reads as one', false !== strpos( $json, 'https://learn.wordpress.org/course/' ), true );
ck( 'slashed on its way into the meta store, it comes back whole', WPCPM_Track_Definition::decode( wp_unslash( wp_slash( $json ) ) ), $tricky );
ck( 'unslashed without the slashing, it would come back as nothing at all', WPCPM_Track_Definition::decode( wp_unslash( $json ) ), null );
ck( 'nothing that is not a stored definition decodes', array( WPCPM_Track_Definition::decode( '' ), WPCPM_Track_Definition::decode( 'not json' ), WPCPM_Track_Definition::decode( 5 ), WPCPM_Track_Definition::decode( '"text"' ) ), array( null, null, null, null ) );

echo "\n=== What the live site runs ===\n";

$fields = WPCPM_Track_Definition::compile_fields( valid() );
$left   = array();
foreach ( $fields as $spec ) {
	$left = array_merge( $left, array_values( array_intersect( array_keys( $spec ), WPCPM_Track_Definition::AUTHORING ) ) );
}

ck( 'the form has every question, in order', array_keys( $fields ), array_keys( valid()['questions'] ) );
ck( 'and none of the three properties the form never sees', $left, array() );
ck( 'the institution flag stays: the form reads it', $fields['Alumni program: personal email']['hide_from_institution'], true );
ck( 'everything else of a question comes through untouched', $fields['Practical: Campaign Brief - Channel'], array( 'label' => 'The channel you chose', 'type' => 'select', 'group' => 'project', 'options' => array( 'Newsletter', 'Social', 'Blog' ), 'row' => 'brief', 'stack' => true ) );

ck( 'the compiled row the program map reads, no partners named', WPCPM_Track_Definition::row( valid(), 42 ), array( 'key' => 'marketing', 'label' => 'Marketing Track', 'course_url' => 'https://learn.wordpress.org/course/wordpress-credits-marketing-track/', 'course_id' => 500001, 'hours' => 120, 'hue' => 'cyan', 'sponsors' => array(), 'automation' => false, 'post' => 42 ) );
$partnered             = valid();
$partnered['sponsors'] = array( 'spoAAAA0000000001', 'recSEED0000000001' );
ck( 'and carrying its partners when it has them', WPCPM_Track_Definition::row( $partnered, 42 )['sponsors'], array( 'spoAAAA0000000001', 'recSEED0000000001' ) );
$narrated                       = valid();
$narrated['partners_narrative'] = trim( str_repeat( 'Our partners funded the track\'s mentors this term. ', 90 ) );
ck( 'a track with a partners\' narrative is accepted, and compiles to the very row it would without one: the index holding the row is autoloaded, and the narrative never reaches it',
	array( codes( WPCPM_Track_Definition::validate( $narrated, $context ) ), WPCPM_Track_Definition::row( $narrated, 42 ) === WPCPM_Track_Definition::row( valid(), 42 ) ),
	array( array(), true ) );
$bare = valid();
unset( $bare['hours_target'], $bare['course_url'], $bare['learn_course_id'] );
$row = WPCPM_Track_Definition::row( $bare, '7', 1 );
ck( 'no hours target is null, not 0, so the map drops the row rather than printing a denominator', $row['hours'], null );
ck( 'no course is an empty link and ID 0', array( $row['course_url'], $row['course_id'] ), array( '', 0 ) );

// Every track runs from its definition, so a row no longer says where it runs from: `row()` takes the
// definition, its post and the automation tick, the third argument above, and writes no `source`.
ck( 'the row carries no source, and the automation tick and the post, typed', array( array_key_exists( 'source', $row ), $row['automation'], $row['post'] ), array( false, true, 7 ) );

// Kept on the definition, compiled into nothing: the index is autoloaded on every request and this
// property is free text, so a row that copied it would put the whole text into every page load.
// `row()` names each value it takes, and the form is built from the questions alone.
$narrated = valid() + array( 'partners_narrative' => "Two lines\nof text" );
ck( 'a partners_narrative property is compiled into neither the row nor the form', array( WPCPM_Track_Definition::row( $narrated, 42 ), WPCPM_Track_Definition::compile_fields( $narrated ) ), array( WPCPM_Track_Definition::row( valid(), 42 ), WPCPM_Track_Definition::compile_fields( valid() ) ) );

echo "\n=== The hours rule, which check() asks and compile() does not (TRACKS-3) ===\n";

// The Student Report Card draws Total hours one way: as the hours box, which holds the column
// named Hours and nothing else, whatever group that column is in. So another question there
// reaches no student, and Hours anywhere else is drawn twice.
$lab                                       = valid();
$lab['questions']['Hours in research lab'] = array( 'label' => 'Hours in the research lab', 'type' => 'number', 'step' => '1', 'min' => 0, 'max' => 1000, 'group' => 'hours' );
$elsewhere                                 = valid();
$elsewhere['questions']['Hours']['group']  = 'onboarding';

/** What the hours rule refused: each code with the column it names. */
function hours_refusals( array $definition ) {
	return array_map(
		function ( $error ) {
			return array( $error['code'], $error['where'] );
		},
		WPCPM_Track_Definition::check_hours( $definition )
	);
}

ck( 'the valid definition keeps it: Hours, alone in Total hours', hours_refusals( valid() ), array() );
ck( 'a question other than Hours in Total hours is refused, by its column', hours_refusals( $lab ), array( array( 'hours_only', 'Hours in research lab' ) ) );
ck( 'and Hours in another group', hours_refusals( $elsewhere ), array( array( 'hours_group', 'Hours' ) ) );
ck( 'a form with no Hours at all keeps it: a track may count no hours', hours_refusals( array( 'questions' => array( 'Notes' => $note ) ) ), array() );
ck( 'the rule reads the column verbatim, as the hours box does: hours in lower case is not Hours', hours_refusals( array( 'questions' => array( 'hours' => array( 'group' => 'hours' ) + $grade ) ) ), array( array( 'hours_only', 'hours' ) ) );
ck( 'and validate() does not ask it, since compile() runs validate() on every published track and would leave one out',
	array( refused( function ( &$d ) use ( $lab ) { $d = $lab; }, $context ), refused( function ( &$d ) use ( $elsewhere ) { $d = $elsewhere; }, $context ) ),
	array( array(), array() ) );

echo "\n=== The partners' narrative, which check() asks and compile() does not ===\n";

/** What the narrative rule refused, as codes, of a copy of the valid definition holding this narrative. */
function narrative_refusals( $narrative ) {
	$definition                       = valid();
	$definition['partners_narrative'] = $narrative;

	return codes( WPCPM_Track_Definition::check_narrative( $definition ) );
}

ck( 'a narrative holds at most five thousand characters, the sponsor report\'s own cap on a narrative', function () { return WPCPM_Track_Definition::MAX_NARRATIVE; }, 5000 );
ck( 'no narrative at all passes, and so do five thousand characters, counted as characters rather than bytes',
	function () { return array( codes( WPCPM_Track_Definition::check_narrative( valid() ) ), narrative_refusals( str_repeat( "\u{00E9}", 5000 ) ) ); },
	array( array(), array() ) );
ck( 'while one more is refused', function () { return narrative_refusals( str_repeat( 'a', 5001 ) ); }, array( 'narrative_shape' ) );
// The box stops at five thousand as the browser counts, a line break once, and posts each break as
// two characters: measured as posted, a text the box allowed would be refused.
ck( 'a line break counts once, as the box counts it, though the browser posts it as two characters: five thousand pass, one more does not',
	function () { return array( narrative_refusals( str_repeat( 'a', 4000 ) . str_repeat( "\r\n", 999 ) . 'b' ), narrative_refusals( str_repeat( 'a', 4001 ) . str_repeat( "\r\n", 999 ) . 'b' ) ); },
	array( array(), array( 'narrative_shape' ) ) );
ck( 'a narrative that is not text is refused too', function () { return narrative_refusals( array( 'A line.' ) ); }, array( 'narrative_shape' ) );
ck( 'saying what a narrative may be, in the words the track\'s page shows',
	function () { return WPCPM_Track_Definition::check_narrative( array( 'partners_narrative' => str_repeat( 'a', 5001 ) ) ); },
	array( array( 'code' => 'narrative_shape', 'where' => '', 'message' => 'The partners\' narrative must be text of at most 5000 characters.' ) ) );
ck( 'and validate() asks neither, since compile() runs validate() on every published track and would leave one out',
	array( refused( function ( &$d ) { $d['partners_narrative'] = str_repeat( 'a', 6000 ); }, $context ), refused( function ( &$d ) { $d['partners_narrative'] = array( 'Not text' ); }, $context ) ),
	array( array(), array() ) );
ck( 'narrative() reads a definition\'s text, and none from a definition without one, from no definition at all, or from a value that is not text',
	function () use ( $narrated ) {
		$listed                       = valid();
		$listed['partners_narrative'] = array( 'Not', 'text' );

		return array( WPCPM_Track_Definition::narrative( $narrated ), WPCPM_Track_Definition::narrative( valid() ), WPCPM_Track_Definition::narrative( null ), WPCPM_Track_Definition::narrative( $listed ) );
	},
	array( $narrated['partners_narrative'], '', '', '' ) );

echo "\n=== A question filled in by the program: read_only (1.123.46) ===\n";

// The certificate code question of three live tracks, as they ask it: a line of text an Airtable
// automation fills in, which the student copies into the course's last quiz. A save from the card
// sent it with whatever the page held, an empty box included, and so wiped it (the test of 28
// October 2026). The flag is what tells the card the column is the program's to write.
$code = array( 'label' => 'When visible, copy and paste this number in the course Final Lesson Quiz', 'type' => 'text', 'group' => 'wrapup', 'help' => 'Please, do not modify this field by yourself.', 'airtable_type' => 'singleLineText' );

ck( 'read_only is a property a question may have, and a flag: true or absent',
	array( in_array( 'read_only', WPCPM_Track_Definition::QUESTION_PROPERTIES, true ), in_array( 'read_only', WPCPM_Track_Definition::FLAGS, true ) ),
	array( true, true ) );
ck( 'the certificate code question, read_only, passes', refused( only( array( 'Certificate code (Foundations Track)' => $code + array( 'read_only' => true ) ) ), $context ), array() );

/** What validate() says of the code question holding this read_only value, after normalize(), as the store asks. */
function read_only_refusals( $flag ) {
	global $code, $context;

	$definition              = valid();
	$definition['questions'] = array( 'Certificate code (Foundations Track)' => $code + array( 'read_only' => $flag ) );

	return codes( WPCPM_Track_Definition::validate( WPCPM_Track_Definition::normalize( $definition ), $context ) );
}

ck( 'true or false is accepted, and nothing else: not a word, a number, a list or an empty string',
	array( read_only_refusals( true ), read_only_refusals( false ), read_only_refusals( 'yes' ), read_only_refusals( 1 ), read_only_refusals( array( true ) ), read_only_refusals( '' ) ),
	array( array(), array(), array( 'flag_shape' ), array( 'flag_shape' ), array( 'flag_shape' ), array( 'flag_shape' ) ) );

$unticked              = valid();
$unticked['questions'] = array( 'Certificate code (Foundations Track)' => $code + array( 'read_only' => false ) );
ck( 'and false is dropped like every other flag, so the question is stored as it was before the flag existed',
	WPCPM_Track_Definition::normalize( $unticked )['questions']['Certificate code (Foundations Track)'], $code );

ck( 'the eight controls the card can draw as a row of label and value may be filled in by the program',
	function () { return WPCPM_Track_Definition::READ_ONLY_TYPES; },
	array( 'text', 'textarea', 'richtext', 'url', 'email', 'number', 'checkbox', 'select' ) );
ck( 'and each of them passes, read_only',
	array_values( array_unique( array_map(
		function ( $spec ) use ( $context ) {
			return implode( ',', refused( only( array( 'Program value' => $spec + array( 'read_only' => true ) ) ), $context ) );
		},
		array( $code, $note, array( 'type' => 'richtext' ) + $note, array( 'label' => 'Link', 'type' => 'url', 'group' => 'project' ), array( 'label' => 'Address', 'type' => 'email', 'group' => 'project', 'hide_from_institution' => true ), $grade, array( 'label' => 'Done', 'type' => 'checkbox', 'group' => 'project' ), $pick )
	) ) ),
	array( '' ) );
ck( 'while a screenshot, the contribution team and the Hours box, each a control of its own on the card, are refused it',
	array(
		refused( only( array( 'Screenshot' => array( 'label' => 'A screenshot', 'type' => 'image', 'group' => 'project', 'read_only' => true ) ) ), $context ),
		refused( only( array( 'Main Contribution Team' => $team + array( 'read_only' => true ) ) ), $context ),
		refused( only( array( 'Hours' => array( 'label' => 'Hours contributed', 'type' => 'number', 'step' => '1', 'min' => 0, 'max' => 10000, 'group' => 'hours', 'read_only' => true ) ) ), $context ),
	),
	array( array( 'read_only_control' ), array( 'read_only_control' ), array( 'read_only_control' ) ) );

$flagged                                                    = valid();
$flagged['questions']['Certificate code (Foundations Track)'] = $code + array( 'read_only' => true );
ck( 'the flag survives storage, and compiling keeps it for the form, the authoring type alone taken off',
	array(
		WPCPM_Track_Definition::decode( WPCPM_Track_Definition::encode( $flagged ) ) === $flagged,
		WPCPM_Track_Definition::normalize( WPCPM_Track_Definition::decode( WPCPM_Track_Definition::encode( $flagged ) ) ) === WPCPM_Track_Definition::normalize( $flagged ),
		WPCPM_Track_Definition::compile_fields( $flagged )['Certificate code (Foundations Track)'],
	),
	array( true, true, array_diff_key( $code, array( 'airtable_type' => 1 ) ) + array( 'read_only' => true ) ) );

// A track's certificate rule: the questions a student must have answered and the hours reached
// before the track's code is shown. Every refusal is one of `validate()`'s, so a stored rule that
// breaks one would leave the track out of a compile: the command that writes a rule asks first.
echo "\n=== The certificate rule ===\n";

$certified                = valid();
$certified['hours_target'] = 100;
$certified['certificate']  = array(
	'questions' => array( 'Hours' ),
	'hours'     => 100,
);
ck( 'a rule naming one of the track\'s questions and hours, on a track with an hours target, passes', WPCPM_Track_Definition::validate( $certified, $context ), array() );

$no_target                = valid();
unset( $no_target['hours_target'] );
$no_target['certificate'] = array( 'hours' => 50 );
$no_target_errors         = WPCPM_Track_Definition::validate( $no_target, $context );
ck( 'hours on a track with no hours target are refused, alone, with the design\'s sentence',
	array( codes( $no_target_errors ), $no_target_errors[0]['message'] ?? null, $no_target_errors[0]['where'] ?? null ),
	array( array( 'certificate_hours' ), 'A track with no hours target has no hours condition for its certificate.', '' ) );
$zero_target                 = $no_target;
$zero_target['hours_target'] = 0;
ck( 'and so are they on a track whose hours target is 0', codes( WPCPM_Track_Definition::validate( $zero_target, $context ) ), array( 'certificate_hours' ) );
ck( 'while a rule with no hours passes on such a track', codes( WPCPM_Track_Definition::validate( array_merge( $no_target, array( 'certificate' => array( 'questions' => array( 'Hours' ) ) ) ), $context ) ), array() );

$shape = WPCPM_Track_Definition::validate( array_merge( valid(), array( 'certificate' => 'yes' ) ), $context );
ck( 'a rule that is not a list of properties cannot be read',
	array( codes( $shape ), $shape[0]['message'] ?? null ),
	array( array( 'certificate_shape' ), 'The certificate rule could not be read.' ) );
ck( 'nor can one holding a property other than questions and hours',
	refused( function ( &$d ) { $d['certificate'] = array( 'questions' => array( 'Hours' ), 'colour' => 'red' ); }, $context ),
	array( 'certificate_shape' ) );
ck( 'nor one whose questions are not a list of column names',
	array(
		refused( function ( &$d ) { $d['certificate'] = array( 'questions' => 'Hours' ); }, $context ),
		refused( function ( &$d ) { $d['certificate'] = array( 'questions' => array( 'Hours', 7 ) ); }, $context ),
	),
	array( array( 'certificate_shape' ), array( 'certificate_shape' ) ) );

$stranger = WPCPM_Track_Definition::validate( array_merge( valid(), array( 'certificate' => array( 'questions' => array( 'Hours', 'Not a column' ) ) ) ), $context );
ck( 'a question the track does not have is named, in the sentence and as where',
	array( codes( $stranger ), $stranger[0]['message'] ?? null, $stranger[0]['where'] ?? null ),
	array( array( 'certificate_question' ), 'The certificate asks for a question this track does not have: Not a column.', 'Not a column' ) );

// A question the program fills in is answered by no student, so nobody would meet a rule that asks for it.
$filled_in                                      = array_merge( valid(), array( 'certificate' => array( 'questions' => array( 'Company ' ), 'hours' => 10 ) ) );
$filled_in['questions']['Company ']['read_only'] = true;
unset( $filled_in['questions']['Company ']['required'] );
ck( 'a question the rule names and the program fills in is refused, by its name; one no rule names is not, nor one students answer',
	array(
		WPCPM_Track_Definition::check_certificate( $filled_in ),
		WPCPM_Track_Definition::check_certificate( array_merge( $filled_in, array( 'certificate' => array( 'hours' => 10, 'questions' => array() ) ) ) ),
		WPCPM_Track_Definition::check_certificate( array_diff_key( $filled_in, array( 'certificate' => 1 ) ) ),
		WPCPM_Track_Definition::check_certificate( array_merge( valid(), array( 'certificate' => array( 'questions' => array( 'Company ' ) ) ) ) ),
	),
	array( array( array( 'code' => 'certificate_filled', 'where' => 'Company ', 'message' => 'The certificate asks for this question, so a student has to be able to answer it: Company .' ) ), array(), array(), array() ) );
$by_default                                       = array_merge( valid(), array( 'certificate' => array() ) );
$by_default['questions']['Company ']['read_only'] = true;
ck( 'and so is one that a rule naming none asks because it is marked required', codes( WPCPM_Track_Definition::check_certificate( $by_default ) ), array( 'certificate_filled' ) );
$names_hours = array_merge( valid(), array( 'certificate' => array( 'questions' => array( 'Hours', 'Company ' ) ) ) );
ck( 'Hours named as a question is refused too, since a rule reads the hours from their own place; hours to reach are not',
	array( WPCPM_Track_Definition::check_certificate( $names_hours ), WPCPM_Track_Definition::check_certificate( array_merge( valid(), array( 'certificate' => array( 'questions' => array( 'Company ' ), 'hours' => 10 ) ) ) ) ),
	array( array( array( 'code' => 'certificate_hours_question', 'where' => 'Hours', 'message' => 'The certificate has a box of its own for the hours, so it cannot ask for the question "Hours" as well.' ) ), array() ) );
ck( 'but not by validate(), which every compile asks: a track that is live stays live', array( codes( WPCPM_Track_Definition::validate( $filled_in, $context ) ), codes( WPCPM_Track_Definition::validate( $names_hours, $context ) ) ), array( array(), array() ) );
ck( 'a rule and questions that cannot be read are left to validate()', array( WPCPM_Track_Definition::check_certificate( array( 'certificate' => 'yes' ) ), WPCPM_Track_Definition::check_certificate( array( 'certificate' => array( 'questions' => array( 'A' ) ), 'questions' => 'none' ) ) ), array( array(), array() ) );

$fraction = WPCPM_Track_Definition::validate( array_merge( valid(), array( 'certificate' => array( 'hours' => 12.5 ) ) ), $context );
ck( 'hours that are not a whole number are refused',
	array(
		codes( $fraction ),
		$fraction[0]['message'] ?? null,
		refused( function ( &$d ) { $d['certificate'] = array( 'hours' => 'many' ); }, $context ),
		refused( function ( &$d ) { $d['certificate'] = array( 'hours' => -1 ); }, $context ),
	),
	array( array( 'certificate_hours_number' ), 'The certificate\'s hours must be a whole number of hours, or empty for none.', array( 'certificate_hours_number' ), array( 'certificate_hours_number' ) ) );

ck( 'normalize() keeps a rule as questions and hours, and takes an emptied list or empty hours away, so the default applies',
	array(
		WPCPM_Track_Definition::normalize( array_merge( valid(), array( 'certificate' => array( 'questions' => array( 'Hours' ), 'hours' => 100 ) ) ) )['certificate'],
		WPCPM_Track_Definition::normalize( array_merge( valid(), array( 'certificate' => array( 'questions' => array(), 'hours' => null ) ) ) )['certificate'],
		WPCPM_Track_Definition::normalize( array_merge( valid(), array( 'certificate' => array( 'hours' => '' ) ) ) )['certificate'],
		WPCPM_Track_Definition::normalize( array_merge( valid(), array( 'certificate' => array( 'questions' => array( 'Hours', 'Company ', 'Hours' ) ) ) ) )['certificate'],
		WPCPM_Track_Definition::normalize( array_merge( valid(), array( 'certificate' => array( 'hours' => 100, 'questions' => array( 'Hours' ) ) ) ) )['certificate'],
	),
	array( array( 'questions' => array( 'Hours' ), 'hours' => 100 ), array(), array(), array( 'questions' => array( 'Hours', 'Company ' ) ), array( 'questions' => array( 'Hours' ), 'hours' => 100 ) ) );
ck( 'and a column given twice is kept once, in the order first given, with the keys in one order whatever order they came in',
	function () {
		$turned = WPCPM_Track_Definition::normalize( array_merge( valid(), array( 'certificate' => array( 'hours' => 100, 'questions' => array( 'Hours' ) ) ) ) )['certificate'];

		return array_keys( $turned );
	},
	array( 'questions', 'hours' ) );
ck( 'questions given as an object rather than a list cannot be read, and are not turned into one',
	array(
		refused( function ( &$d ) { $d['certificate'] = array( 'questions' => array( 'x' => 'Hours' ) ); }, $context ),
		refused( function ( &$d ) { $d['certificate'] = array( 'questions' => array( 3 => 'Hours' ) ); }, $context ),
		WPCPM_Track_Definition::normalize( array_merge( valid(), array( 'certificate' => array( 'questions' => array( 'x' => 'Hours' ) ) ) ) )['certificate'],
	),
	array( array( 'certificate_shape' ), array( 'certificate_shape' ), array( 'questions' => array( 'x' => 'Hours' ) ) ) );

// A rule that asks for nothing would be met by every enrollment, so every student would be given the
// code: a rule must resolve to one question or more, or give hours.
$none_required = valid();
unset( $none_required['questions']['Company ']['required'] );
$asks_nothing = array();
foreach ( array( array(), array( 'hours' => null ), array( 'questions' => array() ) ) as $empty_rule ) {
	$empty_errors   = WPCPM_Track_Definition::validate( WPCPM_Track_Definition::normalize( array_merge( $none_required, array( 'certificate' => $empty_rule ) ) ), $context );
	$asks_nothing[] = array( codes( $empty_errors ), $empty_errors[0]['message'] ?? null );
}
ck( 'a rule that asks for nothing, on a track that marks no question required, is refused',
	$asks_nothing,
	array_fill( 0, 3, array( array( 'certificate_empty' ), 'The certificate rule asks for nothing: give at least one question or the hours.' ) ) );
ck( 'while the same empty rule on a track that marks questions required is the default, and passes',
	array( codes( WPCPM_Track_Definition::validate( array_merge( valid(), array( 'certificate' => array() ) ), $context ) ), WPCPM_Track_Definition::certificate_questions( array_merge( valid(), array( 'certificate' => array() ) ) ) ),
	array( array(), array( 'Company ' ) ) );
ck( 'and hours alone, or one question named, ask for something',
	array(
		codes( WPCPM_Track_Definition::validate( array_merge( $none_required, array( 'certificate' => array( 'hours' => 10 ) ) ), $context ) ),
		codes( WPCPM_Track_Definition::validate( array_merge( $none_required, array( 'certificate' => array( 'questions' => array( 'Hours' ) ) ) ), $context ) ),
	),
	array( array(), array() ) );
$zero_hours = WPCPM_Track_Definition::validate( array_merge( $none_required, array( 'certificate' => array( 'hours' => 0 ) ) ), $context );
ck( 'hours of 0 and no question are no hours at all: on a track with a target and no required question the rule asks for nothing',
	array( codes( $zero_hours ), $zero_hours[0]['message'] ?? null ),
	array( array( 'certificate_empty' ), 'The certificate rule asks for nothing: give at least one question or the hours.' ) );
ck( 'while hours of 0 beside a question, named or marked required, ask for that question',
	array(
		codes( WPCPM_Track_Definition::validate( array_merge( $none_required, array( 'certificate' => array( 'questions' => array( 'Hours' ), 'hours' => 0 ) ) ), $context ) ),
		codes( WPCPM_Track_Definition::validate( array_merge( valid(), array( 'certificate' => array( 'hours' => 0 ) ) ), $context ) ),
	),
	array( array(), array() ) );
$unmarked = array_merge( valid(), array( 'certificate' => array() ) );
unset( $unmarked['questions']['Company ']['required'] );
ck( 'a ruled track relying on the default whose last required mark is taken away is refused, so the Track Builder will not save it', codes( WPCPM_Track_Definition::validate( $unmarked, $context ) ), array( 'certificate_empty' ) );

// Three stand-in questions, the first and the third marked required.
$three = array(
	'schema_version' => 1,
	'status'         => 'Pădure Înaltă',
	'key'            => 'track-a',
	'label'          => 'Pădure Înaltă',
	'hours_target'   => 40,
	'hue'            => 'teal',
	'questions'      => array(
		'First answer'  => array( 'label' => 'First', 'type' => 'text', 'group' => 'onboarding', 'required' => true ),
		'Second answer' => array( 'label' => 'Second', 'type' => 'text', 'group' => 'project' ),
		'Third answer'  => array( 'label' => 'Third', 'type' => 'textarea', 'group' => 'wrapup', 'required' => true ),
	),
);
ck( 'with no questions given, the rule asks for the questions the track marks required, in its order',
	function () use ( $three ) {
		return array(
			WPCPM_Track_Definition::certificate_questions( $three ),
			WPCPM_Track_Definition::certificate_questions( array_merge( $three, array( 'certificate' => array( 'hours' => 40 ) ) ) ),
		);
	},
	array( array( 'First answer', 'Third answer' ), array( 'First answer', 'Third answer' ) ) );
ck( 'and with questions given, those',
	function () use ( $three ) {
		return WPCPM_Track_Definition::certificate_questions( array_merge( $three, array( 'certificate' => array( 'questions' => array( 'Second answer' ) ) ) ) );
	},
	array( 'Second answer' ) );

$with_rule = array_merge( $three, array( 'certificate' => array( 'questions' => array( 'Second answer' ), 'hours' => 40 ) ) );
ck( 'the rule reaches no compiled form and no index row',
	array(
		WPCPM_Track_Definition::compile_fields( $with_rule ) === WPCPM_Track_Definition::compile_fields( $three ),
		WPCPM_Track_Definition::row( $with_rule, 31, true ) === WPCPM_Track_Definition::row( $three, 31, true ),
	),
	array( true, true ) );

echo "\n=== The three refusals about the base and the syncs, once the site keeps the record ===\n";

/** What a definition with no status, one with a column every write to is refused, and one with a reserved column are refused with. */
$said = static function () use ( $context, $note ) {
	$no_status           = valid();
	$no_status['status'] = '';
	$computed            = valid();
	only( array( 'Notes' => $note + array( 'airtable_type' => 'formula' ) ) )( $computed );
	$reserved            = valid();
	only( array( 'Status' => $note ) )( $reserved );

	return array(
		array_column( WPCPM_Track_Definition::validate( $no_status, $context ), 'message', 'code' )['status_empty'],
		array_column( WPCPM_Track_Definition::validate( $computed, $context ), 'message', 'code' )['airtable_type'],
		array_column( WPCPM_Track_Definition::validate( $reserved, $context ), 'message', 'code' )['column_reserved'],
	);
};
$said_off = $said();

// The reader stands in from here only: every check above ran without it, as the suite always did.
if ( ! class_exists( 'WPCPM_People' ) ) {
	final class WPCPM_People {
		public static function on_site() {
			return true;
		}
	}
}

ck( 'with the setting off a track with no status and a column a form cannot write are refused in Airtable\'s words',
	array_slice( $said_off, 0, 2 ), array( 'The track needs its Airtable status.', 'A form cannot write this kind of Airtable column.' ) );
ck( 'in site mode the same two are refused with no word of Airtable',
	array_slice( $said(), 0, 2 ),
	array( 'The track needs its status.', 'A form cannot save an answer in this kind of column.' ) );
ck( 'with the setting off a reserved column is refused as the syncs\' own',
	$said_off[2], 'This column belongs to the syncs. A question writing it would let a student change it.' );
ck( 'in site mode a reserved column is refused as data the program keeps itself, with no word of the syncs',
	$said()[2], 'The program keeps data of its own under this name. A question saved under it would let a student change that data.' );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
