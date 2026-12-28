<?php
/**
 * WPCPM_People_Move_Card: the Watch view's card "Students and mentors move" (People R1, task A20; design 9.4, 6.2,
 * 6.3 and 8.2).
 *
 * What each block pins, and why:
 *
 * - **The phrase is two counted parts**, each with its own singular and plural, joined by a comma and a space; before
 *   any fill it says no fill has run yet.
 * - **The blocking rows are a table of four columns** (Case, Who, Airtable rows, What to do), drawn first; the rows that
 *   do not block are the same table inside a closed inner fold "Good to know". The "What to do" cell is the row's own
 *   note when the fill wrote one, else the card's words for the case. A case the card does not know is "Something else"
 *   with the row's note: no case code is ever printed.
 * - **The counts and the last fill's facts** follow: students, enrollments by state (each state's one words), mentors
 *   by state, files listed and stored; when the last fill finished, in UTC as design 8.2 writes a time, whether it was
 *   complete, and its error or that it was skipped.
 * - **With nothing blocking**, the card says so with the time of the last fill, and draws no table of blocking rows.
 * - **Nothing links**: no `airtable.com`, no link at all; every value the report holds is escaped.
 * - **The markup is the shared parts' only**: every class it prints is dressed by `assets/css/parts.css`, but for the
 *   section's own page class, which the shell takes from the Administrator Dashboard's other cards.
 * - **The words follow the copy rules**: no sentence starts with "Please", the role is named "Administrators" or not at
 *   all, plain hyphens.
 *
 * The suite hands `render()` arrays: it needs no `WPCPM_People_Parity`.
 *
 * Run: php bin/test-people-move-card.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', 'test' );

$GLOBALS['domains'] = array();

function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $url ) {
	$url = str_replace( ' ', '%20', ltrim( (string) $url ) );
	$url = (string) preg_replace( '|[^a-z0-9-~+_.?#=!&;,/:%@$\|*\'()\[\]\\x80-\\xff]|i', '', $url );
	return str_replace( array( '&', "'" ), array( '&#038;', '&#039;' ), $url );
}
function sanitize_html_class( $c ) { return (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, (int) $d ); }
function is_admin() { return false; }
// Every translated string records its domain, so a string without the plugin's shows.
function __( $s, $d = null ) { $GLOBALS['domains'][] = $d; return $s; }
function esc_html__( $s, $d = null ) { return esc_html( __( $s, $d ) ); }
function _n( $single, $plural, $n, $d = null ) { $GLOBALS['domains'][] = $d; return 1 === (int) $n ? $single : $plural; }
// Core's wp_sprintf() for its list, '%l', in English: "A and B", "A, B, and C".
function wp_sprintf( $pattern, ...$args ) {
	if ( '%l' !== $pattern ) {
		return vsprintf( $pattern, $args );
	}
	$list = array_values( (array) $args[0] );
	if ( count( $list ) < 3 ) {
		return implode( ' and ', $list );
	}
	$last = array_pop( $list );
	return implode( ', ', $list ) . ', and ' . $last;
}
// Core's wp_date() in English: the format on the zone given.
function wp_date( $format, $time = null, $zone = null ) {
	$date = new DateTime( '@' . (int) $time );
	$date->setTimezone( $zone instanceof DateTimeZone ? $zone : new DateTimeZone( 'Europe/Warsaw' ) );
	return $date->format( (string) $format );
}

require_once __DIR__ . '/../includes/class-wpcpm-icons.php';
require_once __DIR__ . '/../includes/class-wpcpm-ui.php';
require_once __DIR__ . '/../includes/class-wpcpm-dashboard-card.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-administrators-cards.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-enrollment-states.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-fill.php';

// Loaded only when it is there, so that before the class exists its checks fail as checks.
$card_file = __DIR__ . '/../includes/modules/class-wpcpm-people-move-card.php';
if ( file_exists( $card_file ) ) {
	require_once $card_file;
}

if ( ! class_exists( 'WPCPM_People' ) ) {
	class WPCPM_People {
		public static $on = false;
		public static function on_site() { return self::$on; }
	}
}
if ( ! class_exists( 'WPCPM_Enrollment_Emails' ) ) {
	class WPCPM_Enrollment_Emails {
		public static $doubtful = array();
		public static $unsent = array();
		public static $reads = 0;
		public static $doubtful_reads = 0;
		public static $unsent_reads = 0;
		public static function doubtful() { ++self::$reads; ++self::$doubtful_reads; return self::$doubtful; }
		public static function unsent() { ++self::$reads; ++self::$unsent_reads; return self::$unsent; }
	}
}
if ( ! class_exists( 'WPCPM_Enrollments' ) ) {
	class WPCPM_Enrollments {
		public static $rows = array();
		public static $gets = 0;
		public static function find_by_key( $key ) { ++self::$gets; return $key; }
		public static function get( $id ) { ++self::$gets; return self::$rows[ $id ] ?? null; }
	}
}
if ( ! class_exists( 'WPCPM_Mail_Catalog' ) ) {
	class WPCPM_Mail_Catalog {
		public static function get( $id ) { return array( 'label' => 'enrollment-certificate' === $id ? 'Certificate, to the student' : 'Withdrawal, to the student' ); }
	}
}

$fail   = 0;
$checks = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $checks;
	++$checks;
	$ok = $actual === $expected;
	if ( ! $ok ) {
		$fail++;
	}
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		echo '     expected: ' . var_export( $expected, true ) . "\n     actual:   " . var_export( $actual, true ) . "\n";
	}
}
function has( $html, $needle ) { return false !== strpos( (string) $html, (string) $needle ); }
function before_in( $html, $a, $b ) {
	$at = strpos( (string) $html, (string) $a );
	$bt = strpos( (string) $html, (string) $b );
	return false !== $at && false !== $bt && $at < $bt;
}

$loaded = class_exists( 'WPCPM_People_Move_Card' );
ck( 'the class is there, with its card key people-move', array( $loaded, $loaded ? WPCPM_People_Move_Card::CARD : null ), array( true, 'people-move' ) );

if ( ! $loaded ) {
	echo "\n$fail of $checks checks FAILED\n";
	exit( 1 );
}

/**
 * The card as the Watch view draws it: on the shared parts (the Administrator Dashboard's surface), folded as every
 * Watch card is.
 *
 * @param array $report The report.
 * @param bool  $parts  Whether the surface is on the parts.
 * @return string
 */
function card( array $report, $parts = true ) {
	WPCPM_Dashboard_Card::forget();
	WPCPM_UI::enter( $parts ? 'administrator' : 'nowhere' );
	WPCPM_Dashboard_Card::fold( true );
	ob_start();
	WPCPM_People_Move_Card::render( $report );
	$html = (string) ob_get_clean();
	WPCPM_Dashboard_Card::fold( false );
	WPCPM_UI::leave();
	return $html;
}

// A sentence as the card prints it: the plugin's commands in <code>, where WordPress's wptexturize leaves them alone.
function as_code( $escaped ) {
	return str_replace( 'wp wpcredits people_fill --remove=&lt;key&gt;', '<code class="wpcpm-ui-command">wp wpcredits people_fill --remove=&lt;key&gt;</code>', $escaped );
}

function problem( $case, $blocks, $who, array $records, $note = '' ) {
	return array(
		'case'    => $case,
		'blocks'  => $blocks,
		'who'     => $who,
		'records' => $records,
		'note'    => $note,
	);
}

// Friday 27 November 2026, 14:03 UTC: 15:03 on the site's clock in Warsaw, so a time on the site's zone shows. The hour
// and "UTC" are held together by a no-break space, so "UTC." never falls alone on a line.
$utc      = "Friday 27 November, 14:03\u{00A0}UTC";
$finished = gmmktime( 14, 3, 0, 11, 27, 2026 );
$fill     = array(
	'started'   => $finished - 600,
	'finished'  => $finished,
	'groups'    => array( 'students', 'mentors' ),
	'complete'  => true,
	'short'     => array(),
	'written'   => 40,
	'unchanged' => 2,
	'error'     => '',
	'skipped'   => false,
);
$counts   = array(
	'persons'          => 12,
	'by_state'         => array(
		'graduated' => 4,
		'enrolled'  => 7,
		'pending'   => 1,
	),
	'mentors_by_state' => array(
		'inactive' => 1,
		'active'   => 3,
	),
);
$files    = array(
	'Screenshot 1' => array(
		'listed' => 5,
		'stored' => 4,
		'failed' => array( 'att1' => 'timeout' ),
	),
	'Screenshot 2' => array(
		'listed' => 2,
		'stored' => 2,
		'failed' => array(),
	),
);
$report   = static function ( array $problems, array $fill_over = array() ) use ( $fill, $counts, $files ) {
	return array(
		'built'    => $fill['finished'] + 5,
		'fill'     => array_merge( $fill, $fill_over ),
		'problems' => $problems,
		'answers'  => array(),
		'files'    => $files,
		'counts'   => $counts,
	);
};

$one_two = $report(
	array(
		problem( 'cannot_pair', true, 'student-a@example.org', array( 'recAAAAAAAAAAAAA1', 'recAAAAAAAAAAAAA2' ) ),
		problem( 'past_take', false, 'student-b@example.org', array( 'recBBBBBBBBBBBBB1' ) ),
		problem( 'two_usernames', false, 'student-c@example.org', array( 'recCCCCCCCCCCCCC1' ), 'The rows name two usernames, <b>one</b> and two.' ),
	)
);
$two_one = $report(
	array(
		problem( 'two_current', true, 'student-d@example.org', array( 'recDDDDDDDDDDDDD1', 'recDDDDDDDDDDDDD2' ) ),
		problem( 'adoption_blocked', true, 'student-e@example.org', array( 'recEEEEEEEEEEEEE1' ) ),
		problem( 'gone', false, '', array( 'recFFFFFFFFFFFFF1' ) ),
	)
);
$none    = $report(
	array(
		problem( 'broken_link', false, 'student-g@example.org', array( 'recGGGGGGGGGGGGG1' ) ),
	)
);

echo "=== The phrase ===\n";
ck( 'one blocking row and two good to know: "1 row blocks the move, 2 are good to know."', WPCPM_People_Move_Card::phrase( $one_two ), '1 row blocks the move, 2 are good to know.' );
ck( 'two and one: "2 rows block the move, 1 is good to know."', WPCPM_People_Move_Card::phrase( $two_one ), '2 rows block the move, 1 is good to know.' );
ck( 'before any fill: "No fill has run yet."', WPCPM_People_Move_Card::phrase( array() ), 'No fill has run yet.' );

echo "\n=== The card, with one row blocking and two good to know ===\n";
$out = card( $one_two );
ck( 'the card is the parts\' card fold, its anchor on its section as the other Watch cards have it, folded, its title and phrase in the head', array(
	has( $out, '<section class="wpcpm-administrator__card wpcpm-ui-fold-card" id="wpcpm-people-move"><details class="wpcpm-ui-fold">' ),
	has( $out, '<h3 class="wpcpm-ui-fold__title" id="wpcpm-people-move-title">Students and mentors move</h3><span class="wpcpm-ui-fold__phrase">1 row blocks the move, 2 are good to know.</span>' ),
	substr( $out, -strlen( '</div></details></section>' ) ) === '</div></details></section>',
), array( true, true, true ) );
// Case 17%, Who 25%, Airtable rows 27%, What to do 31%: at a main area of 800px a 17-character record ID and its comma
// fit the Airtable rows column on one line, so no comma falls alone on a line.
$family_cols = '<colgroup><col style="width:17%"><col style="width:25%"><col style="width:27%"><col style="width:31%"></colgroup>';
$cols        = '<thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader" class="wpcpm-ui-cell--text">Case</th><th scope="col" role="columnheader" class="wpcpm-ui-cell--token">Who</th><th scope="col" role="columnheader" class="wpcpm-ui-cell--token">Airtable rows</th><th scope="col" role="columnheader" class="wpcpm-ui-cell--text">What to do</th></tr></thead>';
ck( 'the blocking rows are a table of the four columns, named by the card\'s title, and the good to know rows the same table', array(
	substr_count( $out, $cols ),
	has( $out, '<table class="wpcpm-ui-table wpcpm-ui-table--fixed wpcpm-ui-table--pairs-3" role="table" aria-labelledby="wpcpm-people-move-title">' . $family_cols ),
), array( 2, true ) );
// The two tables are a family (design 2.7): fixed, with the same four widths, so their columns start at the same places.
preg_match_all( '#<table class="wpcpm-ui-table wpcpm-ui-table--fixed wpcpm-ui-table--pairs-3"[^>]*>(?:<caption[^>]*>[^<]*</caption>)?(<colgroup>.*?</colgroup>)#', $out, $fm );
ck( 'the blocking table and the Good to know table are one family: both fixed, with the same four column widths', array( count( $fm[1] ), array_values( array_unique( $fm[1] ) ) ), array( 2, array( $family_cols ) ) );
ck( 'each table has a name of its own: the blocking one the card\'s title, the Good to know one its caption (hidden, the fold\'s title already shows it), the counts the card\'s title and their heading', array(
	substr_count( $out, 'role="table" aria-labelledby="wpcpm-people-move-title">' ),
	has( $out, '<table class="wpcpm-ui-table wpcpm-ui-table--fixed wpcpm-ui-table--pairs-3" role="table"><caption class="screen-reader-text">Good to know</caption>' ),
	has( $out, '<table class="wpcpm-ui-table wpcpm-ui-table--keyvalue" role="table" aria-labelledby="wpcpm-people-move-title wpcpm-people-move-counts">' ),
), array( 1, true, true ) );
ck( 'the blocking row: the case in words as the row\'s header, the address as text, the record IDs comma separated, the card\'s words for what to do', has( $out,
	'<tr role="row"><th scope="row" role="rowheader" class="wpcpm-ui-cell--text wpcpm-ui-cell--rowhead">Rows that cannot be paired</th>'
	. '<td class="wpcpm-ui-cell--token" role="cell" data-label="Who">student-a@example.org</td>'
	. '<td class="wpcpm-ui-cell--token" role="cell" data-label="Airtable rows">recAAAAAAAAAAAAA1, recAAAAAAAAAAAAA2</td>'
	. '<td class="wpcpm-ui-cell--text" role="cell" data-label="What to do">' . esc_html( 'Fill in the Students row\'s Students Reports link, or correct the status or start date of the wrong row.' ) . '</td></tr>' ), true );
$fold_at = strpos( $out, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner">' );
$fold    = false === $fold_at ? '' : substr( $out, $fold_at, strpos( $out, '</div></details>', $fold_at ) - $fold_at );
ck( 'a closed inner fold "Good to know" holds the two rows that do not block, and the blocking row is not in it', array(
	false !== $fold_at,
	has( $fold, '<span class="wpcpm-ui-fold__title">Good to know</span>' ),
	has( $fold, '>A past take of the same track</th>' ) && has( $fold, '>Kept as a past take.</td>' ),
	has( $fold, '>Two WordPress.org usernames</th>' ),
	has( $fold, 'Rows that cannot be paired' ),
	has( $out, 'wpcpm-ui-fold--inner" open' ),
), array( true, true, true, true, false, false ) );
ck( 'a row with a note of its own shows the note in What to do, escaped, in place of the case\'s words', array(
	has( $fold, '<td class="wpcpm-ui-cell--text" role="cell" data-label="What to do">The rows name two usernames, &lt;b&gt;one&lt;/b&gt; and two.</td>' ),
	has( $out, 'Placed by the address.' ),
), array( true, false ) );
ck( 'the counts: students, enrollments by state in each state\'s one words and in the states\' order, mentors by state, files listed and stored', array(
	has( $out, '>Students</th><td class="wpcpm-ui-cell--text" role="cell">12</td>' ),
	has( $out, '>Enrollments</th><td class="wpcpm-ui-cell--text" role="cell">Enrolled: 7, Pending graduation: 1, Graduated: 4</td>' ),
	has( $out, '>Mentors</th><td class="wpcpm-ui-cell--text" role="cell">Active: 3, Inactive: 1</td>' ),
	has( $out, '>Files</th><td class="wpcpm-ui-cell--text" role="cell">7 files listed, 6 stored.</td>' ),
	has( $out, 'Screenshot 1' ) || has( $out, 'att1' ),
), array( true, true, true, true, false ) );
ck( 'the counts are a key and value table under the heading Counts, which names it', array(
	has( $out, '<h4 class="wpcpm-ui-h" id="wpcpm-people-move-counts">Counts</h4><table class="wpcpm-ui-table wpcpm-ui-table--keyvalue" role="table" aria-labelledby="wpcpm-people-move-title wpcpm-people-move-counts">' ),
), array( true ) );
ck( 'the last fill\'s facts: when it finished, written as design 8.2 writes a time (weekday, date, hour, UTC), and that it was complete', array(
	has( $out, '<p class="wpcpm-ui-intro">The last fill finished ' . $utc . '.</p>' ),
	has( $out, '<p class="wpcpm-ui-intro">The last fill was complete: every row of Students, Students Reports, Feedback, and Mentors was read.</p>' ),
	has( $out, '15:03' ),
), array( true, true, false ) );
ck( 'in the task\'s order: the blocking table, the Good to know fold, the counts, the last fill\'s facts', array(
	before_in( $out, 'Rows that cannot be paired', 'wpcpm-ui-fold--inner' ),
	before_in( $out, 'wpcpm-ui-fold--inner', '>Counts</h4>' ),
	before_in( $out, '>Counts</h4>', 'The last fill finished' ),
), array( true, true, true ) );

echo "\n=== Two blocking, one good to know ===\n";
$out2 = card( $two_one );
ck( 'two blocking rows in the first table, in the report\'s order, with the card\'s words; the row gone from Airtable in the fold, its empty Who blank', array(
	before_in( $out2, '>Two current enrollments</th>', '>The account belongs to someone else</th>' ),
	has( $out2, '>Close one of them in Airtable, or correct its status.</td>' ),
	has( $out2, '>' . esc_html( 'Give the student\'s rows an address of their own.' ) . '</td>' ),
	before_in( $out2, 'wpcpm-ui-fold--inner', '>Gone from Airtable</th>' ),
	has( $out2, '<td class="wpcpm-ui-cell--token wpcpm-ui-cell--blank" role="cell" data-label="Who"></td>' ),
	has( $out2, '>It stays on the site.</td>' ),
), array( true, true, true, true, true, true ) );

echo "\n=== Nothing blocking ===\n";
$out3 = card( $none );
ck( 'with nothing blocking: "Nothing blocks the move. The last fill finished" and the time in UTC, no blocking table, the one good to know row in its fold', array(
	has( $out3, '<p class="wpcpm-ui-intro">Nothing blocks the move. The last fill finished ' . $utc . '.</p>' ),
	substr_count( $out3, '<table class="wpcpm-ui-table wpcpm-ui-table--fixed wpcpm-ui-table--pairs-3"' ),
	before_in( $out3, 'wpcpm-ui-fold--inner', '>A link to a row that is gone</th>' ),
	has( $out3, '>The field is left empty.</td>' ),
	substr_count( $out3, 'The last fill finished' ),
	has( $out3, '<span class="wpcpm-ui-fold__phrase">Nothing blocks the move; one row is good to know.</span>' ),
), array( true, 1, true, true, 1, true ) );
$out4 = card( $report( array() ) );
ck( 'with no row at all: the sentence, no table of rows and no Good to know fold', array(
	has( $out4, 'Nothing blocks the move. The last fill finished ' . $utc . '.' ),
	has( $out4, 'wpcpm-ui-table--pairs-3' ),
	has( $out4, 'wpcpm-ui-fold--inner' ),
	has( $out4, '<span class="wpcpm-ui-fold__phrase">Nothing blocks the move.</span>' ),
	has( $out3 . $out4, 'rows block the move' ),
), array( true, false, false, true, false ) );
$nb_phrases = array(
	WPCPM_People_Move_Card::phrase( $report( array() ) ),
	WPCPM_People_Move_Card::phrase( $none ),
	WPCPM_People_Move_Card::phrase( $report( array( problem( 'gone', false, '', array() ), problem( 'gone', false, '', array() ) ) ) ),
);
ck( 'the head when nothing blocks says no number, so the 0 beside the title is the only one: none, one and some rows good to know', array(
	$nb_phrases,
	preg_match( '/[0-9]/', implode( ' ', $nb_phrases ) ),
	has( card( $report( array() ), false ), '<span class="wpcpm-group__count">0</span>' ),
	has( card( $none, false ), '<span class="wpcpm-group__count">0</span>' ),
), array( array( 'Nothing blocks the move.', 'Nothing blocks the move; one row is good to know.', 'Nothing blocks the move; some rows are good to know.' ), 0, true, true ) );

echo "\n=== The last fill that was not complete, failed or was skipped ===\n";
$short = card( $report( array(), array( 'complete' => false, 'short' => array( 'reports', 'feedback' ) ) ) );
$error = card( $report( array(), array( 'complete' => false, 'error' => 'Airtable answered <b>429</b>.' ) ) );
$skip  = card( $report( array(), array( 'complete' => false, 'skipped' => true ) ) );
ck( 'a fill that read tables short names them, one that failed shows its error escaped, one skipped says so', array(
	has( $short, '<p class="wpcpm-ui-intro">The last fill was not complete: not every row of Students Reports and Feedback was read.</p>' ),
	has( $error, '<p class="wpcpm-ui-intro">The last fill was not complete.</p>' ) && has( $error, '<p class="wpcpm-ui-intro">The last fill ended with an error: Airtable answered &lt;b&gt;429&lt;/b&gt;.</p>' ),
	has( $skip, '<p class="wpcpm-ui-intro">The last fill was skipped: a fill was already running.</p>' ),
	has( $short . $error . $skip, 'was complete' ),
	has( $short . $error . $skip, '<p class="wpcpm-ui-intro">It ' ),
), array( true, true, true, false, false ) );
$out_of_order = card( $report( array(), array( 'complete' => false, 'short' => array( 'mentors', 'feedback', 'students' ) ) ) );
ck( 'the tables a fill read short are named in the tables\' own order, whatever order the report gives them', has( $out_of_order, '<p class="wpcpm-ui-intro">The last fill was not complete: not every row of Students, Feedback, and Mentors was read.</p>' ), true );
$mentors_only = card( $report( array(), array( 'groups' => array( 'mentors' ) ) ) );
ck( 'a complete fill names the tables of its own groups: a fill of the mentors group read Mentors only', has( $mentors_only, '<p class="wpcpm-ui-intro">The last fill was complete: every row of Mentors was read.</p>' ), true );
$tables_of = new ReflectionClass( 'WPCPM_People_Move_Card' );
ck( 'the card\'s map from a group to its tables is the fill\'s own groups, WPCPM_People_Fill::GROUPS', $tables_of->hasConstant( 'GROUP_TABLES' ) ? $tables_of->getConstant( 'GROUP_TABLES' ) : null, WPCPM_People_Fill::GROUPS );

$web = card( $report( array(), array( 'complete' => false, 'error' => 'Airtable refused https://api.airtable.com/v0/appX/tblY?offset=1 with 422.' ) ) );
ck( 'an error that holds a web address is printed with the address taken out, so no Airtable address is ever printed', array(
	has( $web, 'airtable.com' ),
	has( $web, 'https://' ),
	has( $web, '<p class="wpcpm-ui-intro">The last fill ended with an error: Airtable refused with 422.</p>' ),
), array( false, false, true ) );
$curl    = card( $report( array(), array( 'complete' => false, 'error' => 'cURL error 6: Could not resolve host: api.AIRTABLE.com' ) ) );
$bracket = card( $report( array(), array( 'complete' => false, 'error' => 'Refused (see https://example.org/help) and www.airtable.com/support and //airtable.com/x.' ) ) );
$noted   = card(
	$report(
		array(
			problem( 'cannot_pair', true, array( 'student-a@example.org', 'https://airtable.com/tblX', 'x@mail.Airtable.com.example' ), array( 'recAAAAAAAAAAAAA1' ), 'Fix the link at https://airtable.com/appX/tblY/recZ first.' ),
		)
	)
);
ck( 'no Airtable address prints from a report\'s text: an error without a scheme, a bracketed address that keeps its bracket, a note with an address, a who that holds one', array(
	has( $curl, '<p class="wpcpm-ui-intro">The last fill ended with an error: cURL error 6: Could not resolve host</p>' ),
	has( $bracket, '<p class="wpcpm-ui-intro">The last fill ended with an error: Refused (see) and and.</p>' ),
	has( $noted, '>Fix the link at first.</td>' ),
	has( $noted, '<td class="wpcpm-ui-cell--token" role="cell" data-label="Who">student-a@example.org</td>' ),
	1 === preg_match( '/airtable\.com|https?:|www\./i', $curl . $bracket . $noted ),
), array( true, true, true, true, false ) );
$twice = card( $report( array( problem( 'same_person', false, 'a@example.org', array( 'recAAAAAAAAAAAAA1' ), 'Possibly the same person' ) ) ) );
ck( 'a row never says the same thing twice: a note that is the case\'s own words gives way to the card\'s sentence', array(
	substr_count( $twice, 'Possibly the same person' ),
	has( $twice, '>Each account stays held by its own address.</td>' ),
), array( 1, true ) );
// The same words with one final full stop, in another letter case or with spaces around them say the case again too; a
// note that says more is kept.
$repeats = array();
foreach ( array( 'Possibly the same person.', '  possibly THE same person.  ', 'Possibly the same person. Check both rows.' ) as $said ) {
	$html      = card( $report( array( problem( 'same_person', false, 'a@example.org', array( 'recAAAAAAAAAAAAA1' ), $said ) ) ) );
	$repeats[] = has( $html, '>Each account stays held by its own address.</td>' );
}
ck( 'a note that is the case\'s words with a final full stop or spaces around them gives way to the card\'s sentence too; one that says more stays', $repeats, array( true, true, false ) );

// The cleaner every text of the report goes through before it is printed (a row's note, the fill's error).
$clean_of = new ReflectionMethod( 'WPCPM_People_Move_Card', 'clean' );
if ( PHP_VERSION_ID < 80100 ) {
	$clean_of->setAccessible( true );
}
$cleaned  = static function ( array $texts ) use ( $clean_of ) {
	$out = array();
	foreach ( $texts as $text ) {
		$out[ $text ] = $clean_of->invoke( null, $text );
	}
	return $out;
};
ck( 'the cleaner takes out another site\'s address with a path and no scheme, a www. address, empty marks left behind, a colon left hanging, and an address hidden by an invisible or look-alike character', $cleaned( array(
	'See wordpress.org/support/ for help',
	'Read example.com/path now',
	'see www.example.org/help',
	'see www.example.org now',
	'Failed (https://airtable.com/appX) and [https://airtable.com/z].',
	'Failed <https://example.org/x> and "https://example.org/y" and \'//example.org/z\'.',
	'Could not resolve host: https://api.example.org',
	"Open air\u{200B}table.com/x now",
	"Open airtable\u{FF0E}com now",
	"Open example\u{FF0E}org/help now",
) ), array(
	'See wordpress.org/support/ for help'                                       => 'See for help',
	'Read example.com/path now'                                                 => 'Read now',
	'see www.example.org/help'                                                  => 'see',
	'see www.example.org now'                                                   => 'see now',
	'Failed (https://airtable.com/appX) and [https://airtable.com/z].'          => 'Failed and.',
	'Failed <https://example.org/x> and "https://example.org/y" and \'//example.org/z\'.' => 'Failed and and.',
	'Could not resolve host: https://api.example.org'                           => 'Could not resolve host',
	"Open air\u{200B}table.com/x now"                                           => 'Open now',
	"Open airtable\u{FF0E}com now"                                              => 'Open now',
	"Open example\u{FF0E}org/help now"                                          => 'Open now',
) );
$plain = array(
	'wordpress.org',
	'See wordpress.org for help.',
	'e.g.',
	'Screenshot 1.png is missing.',
	'At 14:03 UTC the read stopped.',
	'student-a@example.org cannot be paired.',
	'Ratio 3/4',
	'Ratio 3/4 and path a//b ok',
	'Error: HTTP 429 (Too Many Requests).',
	'Correct the row in Airtable; the next fill compares again.',
);
ck( 'the cleaner keeps a text with no address as it is: a host alone, an abbreviation, a file name, a time, an address of mail, a ratio, a double slash inside a word, an error in brackets', $cleaned( $plain ), array_combine( $plain, $plain ) );

echo "\n=== Before any fill ===\n";
$empty = card( array() );
ck( 'before any fill: the phrase, then the sentence that says how a fill runs, and no table', array(
	has( $empty, '<span class="wpcpm-ui-fold__phrase">No fill has run yet.</span>' ),
	has( $empty, '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">' . esc_html( 'Tick Fill the site\'s record from Airtable at each sync on Settings > Advanced and the site fills its record at each sync. To run a fill now, use wp wpcredits people_fill.' ) . '</p>' ),
	substr_count( $empty, 'No fill has run yet' ),
	has( $empty, '<table' ),
), array( true, true, 1, false ) );

echo "\n=== Every case in words, never its code ===\n";
$words = array(
	'cannot_pair'         => array( 'Rows that cannot be paired', 'Fill in the Students row\'s Students Reports link, or correct the status or start date of the wrong row.' ),
	'two_current'         => array( 'Two current enrollments', 'Close one of them in Airtable, or correct its status.' ),
	'adoption_blocked'    => array( 'The account belongs to someone else', 'Give the student\'s rows an address of their own.' ),
	'unknown_status'      => array( 'A status the site does not know', 'Give the row a status the site knows.' ),
	'status_disagree'     => array( 'The two tables disagree', 'Make the two tables agree on the status.' ),
	'link_disagrees'      => array( 'The link and the address disagree', 'Check the Students Reports link: it names another row than the address does.' ),
	'answers_differ'      => array( 'The site and the record differ', 'Correct the row in Airtable; the next fill compares again.' ),
	'same_person'         => array( 'Possibly the same person', 'Each account stays held by its own address.' ),
	'two_usernames'       => array( 'Two WordPress.org usernames', 'Placed by the address.' ),
	'past_take'           => array( 'A past take of the same track', 'Kept as a past take.' ),
	'feedback_no_course'  => array( 'Feedback with no course', 'Placed on the earliest enrollment.' ),
	'feedback_no_student' => array( 'Feedback with no student', 'Kept in the archive.' ),
	'broken_link'         => array( 'A link to a row that is gone', 'The field is left empty.' ),
	'gone'                => array( 'Gone from Airtable', 'It stays on the site.' ),
	'application_exists'  => array( 'An application already on the site', 'The application on the site is left as it is.' ),
	'no_track'            => array( 'No track recorded', 'Recorded as Not recorded.' ),
	'several_rows'        => array( 'Several rows of one address', 'Each row is its own enrollment.' ),
	'no_address'          => array( 'No address and no account', 'Add the student\'s address in Airtable.' ),
	'two_codes'           => array( 'Two certificate codes', 'Clear one of the two in Airtable.' ),
	'several_mentors'     => array( 'More than one mentor', 'Leave one mentor on the report row in Airtable.' ),
	'no_account'          => array( 'No account yet', 'Held by the address until the student has an account.' ),
	'duplicated'          => array( 'Marked as duplicated', 'Left out of the record.' ),
	'code_differs'        => array( 'A certificate code that differs', 'Kept as it was recorded.' ),
	// The report of differences' own cases and the fill's later ones (A19's first fix round, point 11).
	'not_compared'          => array( 'Not compared yet', 'A complete fill of the same group compares it.' ),
	'fill_incomplete'       => array( 'The last fill was not complete', 'A complete fill of the same group reads the rows again.' ),
	'mentor_link_disagrees' => array( 'The two tables disagree on the mentor', 'Make the two rows agree in Airtable.' ),
	'no_enrollment'         => array( 'An account with no enrollment in the record', 'Check that the student\'s rows in Airtable carry the account\'s address.' ),
	'several_feedback'      => array( 'Two feedback rows on one enrollment', 'Leave one Feedback row in Airtable.' ),
	'pending_not_shown'     => array( 'Waiting for graduation in Airtable only', 'After the move the site follows the Airtable row.' ),
	'two_posts'             => array( 'Two records for one enrollment', 'Remove the stale one with wp wpcredits people_fill --remove=<key>.' ),
	'not_written'           => array( 'Not written to the record', 'The next fill tries again.' ),
	// The fill's two cases of the whole-branch review (items 162, 163 and 168).
	'link_other_address'    => array( 'A link to a row with another address', 'Make the two addresses the same in Airtable, or correct the link.' ),
	'duplicated_recorded'   => array( 'A record whose rows are marked duplicated', 'Remove the record with wp wpcredits people_fill --remove=<key>.' ),
	// Two rows, two schools (section 11, item 179).
	'institution_disagree'  => array( 'The two tables disagree on the school', 'Make the two rows agree in Airtable.' ),
	// A second enrollment of one Students row, which the report of differences names as good to know.
	'second_enrollment'     => array( 'A second enrollment of one Students row', 'Nothing needs correcting.' ),
);
$drawn = array();
$codes = array();
$kept  = array();
foreach ( $words as $case => $pair ) {
	$html           = card( $report( array( problem( $case, true, 'x@example.org', array( 'recXXXXXXXXXXXXX1' ) ) ) ) );
	$drawn[ $case ] = array( has( $html, '>' . esc_html( $pair[0] ) . '</th>' ), has( $html, '>' . as_code( esc_html( $pair[1] ) ) . '</td>' ) );
	$kept[] = $html;
}
// The card's own words taken out of the markup, what is left holds no case code anywhere: in a cell, an attribute or
// a sentence ("duplicated" is also a word of its own case's words, "gone" of two).
$left = implode( '', $kept );
foreach ( array_merge( ...array_values( $words ) ) as $said ) {
	$left = str_replace( esc_html( $said ), '', $left );
}
foreach ( array_keys( $words ) as $case ) {
	if ( preg_match( '/(?<![a-z_])' . preg_quote( $case, '/' ) . '(?![a-z_])/i', $left ) ) {
		$codes[] = $case;
	}
}
ck( 'each case the card knows prints its words in Case and its sentence in What to do', $drawn, array_fill_keys( array_keys( $words ), array( true, true ) ) );
ck( 'and no case code is printed', $codes, array() );

// WordPress's wptexturize runs over the page after the card and turns a double hyphen into a dash, so a command printed
// as plain text would show a dash in place of "--remove" and fail when pasted. Inside <code> it is left alone.
$command_rows = card( $report( array(
	problem( 'two_posts', true, 'x@example.org', array( 'recXXXXXXXXXXXXX1' ) ),
	problem( 'not_written', true, 'y@example.org', array( 'recYYYYYYYYYYYYY1' ), 'Two records on the site hold these rows, so neither was written. Remove the stale one with wp wpcredits people_fill --remove=<key>.' ),
) ) );
ck( 'a command in What to do, from the card\'s words or a row\'s note, sits in <code> with its full stop outside', array(
	has( $command_rows, '>Remove the stale one with <code class="wpcpm-ui-command">wp wpcredits people_fill --remove=&lt;key&gt;</code>.</td>' ),
	has( $command_rows, 'so neither was written. Remove the stale one with <code class="wpcpm-ui-command">wp wpcredits people_fill --remove=&lt;key&gt;</code>.</td>' ),
	substr_count( $command_rows, '--remove' ) === substr_count( $command_rows, '<code class="wpcpm-ui-command">wp wpcredits people_fill --remove' ),
), array( true, true, true ) );
$odd = card( $report( array( problem( 'something_new', true, 'x@example.org', array( 'recXXXXXXXXXXXXX1' ), 'The fill wrote this sentence.' ), problem( 'other_<b>', false, '', array(), '' ) ) ) );
ck( 'a case the card does not know is "Something else", with the row\'s note, and its code is never printed', array(
	has( $odd, '>Something else</th>' ),
	has( $odd, '>The fill wrote this sentence.</td>' ),
	has( $odd, 'something_new' ),
	has( $odd, 'other_' ),
	substr_count( $odd, '>Something else</th>' ),
), array( true, true, false, false, 2 ) );
$second_note = 'This Students row has a second enrollment at this school on the site, so the roster shows one more row than Airtable. Nothing needs correcting.';
$second      = card( $report( array( problem( 'second_enrollment', false, '', array( 'recSCHOOLC0000001', 'recSTUDENTE000001', 'recREPORTE0000002' ), $second_note ) ) ) );
ck( 'a second enrollment row as the report of differences writes it, good to know with its own sentence: the card names its case in its own words, not "Something else"', array(
	has( $second, '>A second enrollment of one Students row</th>' ),
	has( $second, '>' . esc_html( $second_note ) . '</td>' ),
	has( $second, '>Something else</th>' ),
	has( $second, 'second_enrollment' ),
), array( true, true, false, false ) );

// The report keeps a first sighting of a difference in its answers, counted seen_once, with no row: the card's head
// counts rows only, so a first sighting is in no count of rows (A19's first fix round, point 2).
$sighted = $report( array( problem( 'past_take', false, 'student-b@example.org', array( 'recBBBBBBBBBBBBB1' ) ) ) );
$sighted['answers'] = array( array( 'subject' => 'student:15', 'field' => 'start', 'copies' => '2026-09-01', 'record' => '2026-09-15', 'first_seen' => $finished - 600 ) );
$sighted['counts']  = array_merge( $sighted['counts'], array( 'seen_once' => 1, 'answers_differ' => 0 ) );
$sighted_html       = card( $sighted );
ck( 'the card\'s head counts follow the report\'s rows: a first sighting, in answers alone, blocks nothing and is in no count', array( WPCPM_People_Move_Card::phrase( $sighted ), has( $sighted_html, '2026-09-15' ) ), array( 'Nothing blocks the move; one row is good to know.', false ) );

echo "\n=== Fifty rows a table, and how many more the command lists (item 168) ===\n";
/**
 * Rows of one case, numbered, each with an address and a record ID of its own.
 *
 * @param int  $count  How many.
 * @param bool $blocks Whether they block.
 * @return array[]
 */
function numbered_rows( $count, $blocks ) {
	$rows = array();
	for ( $n = 1; $n <= $count; $n++ ) {
		$rows[] = problem( 'answers_differ', $blocks, sprintf( 'student-%03d@example.org', $n ), array( sprintf( 'recNUMBERED%06d', $n ) ) );
	}
	return $rows;
}
/** How many rows of the given table a card's markup holds: each row's address is its own. */
function rows_drawn( $html ) {
	return preg_match_all( '/student-\d{3}@example\.org/', (string) $html );
}
$fifty_one = card( $report( numbered_rows( 51, true ) ) );
ck( 'with 51 blocking rows: the first 50 are drawn, in the report\'s order, and one sentence says the one left', array(
	rows_drawn( $fifty_one ),
	has( $fifty_one, 'student-050@example.org' ),
	has( $fifty_one, 'student-051@example.org' ),
	before_in( $fifty_one, 'student-001@example.org', 'student-050@example.org' ),
	has( $fifty_one, '<p class="wpcpm-ui-intro">1 more row: wp wpcredits people_parity lists them all.</p>' ),
	before_in( $fifty_one, '</table>', '1 more row: wp wpcredits people_parity lists them all.' ),
), array( 50, true, false, true, true, true ) );
$many = $report( array_merge( numbered_rows( 120, true ), array_map( static function ( $row ) { $row['who'] = str_replace( 'student-', 'mentor-', $row['who'] ); return $row; }, numbered_rows( 51, false ) ) ) );
$many_html = card( $many );
ck( 'with 120 blocking rows and 51 good to know: 50 of each table, each table with its own sentence', array(
	rows_drawn( $many_html ),
	preg_match_all( '/mentor-\d{3}@example\.org/', $many_html ),
	has( $many_html, '>70 more rows: wp wpcredits people_parity lists them all.</p>' ),
	has( $many_html, '>1 more row: wp wpcredits people_parity lists them all.</p>' ),
	before_in( $many_html, '70 more rows', 'Good to know' ),
), array( 50, 50, true, true, true ) );
ck( 'the head\'s counts stay the report\'s whole counts', array( WPCPM_People_Move_Card::phrase( $many ), has( $many_html, '120 rows block the move, 51 are good to know.' ) ), array( '120 rows block the move, 51 are good to know.', true ) );
$fifty = card( $report( numbered_rows( 50, true ) ) );
ck( 'with 50 rows, every row is drawn and no sentence of more', array( rows_drawn( $fifty ), has( $fifty, 'more row' ) ), array( 50, false ) );

echo "\n=== Nothing links, everything is escaped ===\n";
$hostile = card(
	$report(
		array(
			problem( 'cannot_pair', true, array( 'a<b>x@example.org', 'b@example.org' ), array( 'rec<i>1', 'https://airtable.com/tblX/rec2' ) ),
		)
	)
);
ck( 'no airtable.com, no link of any kind, the record IDs as plain text, a name with <b> printed as text', array(
	has( $out . $out2 . $out3 . $empty . $short . $error . $skip, 'airtable.com' ),
	has( $out . $out2 . $out3 . $empty . $short . $error . $skip . $hostile, '<a ' ) || has( $out . $out2 . $out3 . $empty . $hostile, '<a>' ),
	has( $out, '<td class="wpcpm-ui-cell--token" role="cell" data-label="Airtable rows">recAAAAAAAAAAAAA1, recAAAAAAAAAAAAA2</td>' ),
	has( $hostile, '>a&lt;b&gt;x@example.org, b@example.org</td>' ),
	has( $hostile, 'rec&lt;i&gt;1' ),
	has( $hostile, '<b>' ) || has( $hostile, '<i>' ),
), array( false, false, true, true, true, false ) );
ck( 'a record ID that is an address of Airtable\'s is left out, so the card never prints one', has( $hostile, 'airtable.com' ), false );

echo "\n=== The shared parts only ===\n";
/**
 * Whether a stylesheet dresses a class: a modifier is dressed by its base.
 *
 * @param string $css  The stylesheet.
 * @param string $name The class name.
 * @return bool
 */
function dressed( $css, $name ) {
	$at   = strpos( $name, '--' );
	$base = false === $at ? $name : substr( $name, 0, $at );
	foreach ( array( $name, $base ) as $one ) {
		if ( preg_match( '/\.' . preg_quote( $one, '/' ) . '(?![\w-])/', $css ) ) {
			return true;
		}
	}
	return false;
}
$parts_css = (string) file_get_contents( __DIR__ . '/../assets/css/parts.css' );
$all       = $out . $out2 . $out3 . $out4 . $empty . $short . $error . $skip . $odd . $hostile;
preg_match_all( '/class="([^"]*)"/', $all, $m );
$names = array();
foreach ( $m[1] as $list ) {
	foreach ( preg_split( '/\s+/', trim( $list ) ) as $name ) {
		$names[ $name ] = true;
	}
}
$names = array_keys( $names );
sort( $names );
// The section's own page class is the Administrator Dashboard's, which every card of the page wears (the shell's
// `section_class`); the screen reader's text is WordPress's own; `wpcpm-ui-cell--text` is the table part's default
// kind, which WPCPM_UI::cell() prints on every text cell and which needs no rule of its own.
$undressed = array_values( array_filter( $names, static function ( $name ) use ( $parts_css ) {
	return ! in_array( $name, array( 'wpcpm-administrator__card', 'screen-reader-text', 'wpcpm-ui-cell--text' ), true ) && ! dressed( $parts_css, $name );
} ) );
ck( 'every class the card prints is dressed by parts.css, but the section\'s page class and the screen reader\'s', $undressed, array() );
$src = (string) file_get_contents( $card_file );
ck( 'the card writes no class, style or markup of its own: no class="", no style, no CSS file', array(
	preg_match_all( '/class=|style=|<(?:div|span|p|table|section|details|a)\b/', $src ),
	has( $src, '.css' ),
), array( 0, false ) );
$off = card( $one_two, false );
ck( 'off the parts, the card still draws, in today\'s shell, with its table and fold', array(
	has( $off, '<section class="wpcpm-administrator__card" id="wpcpm-people-move"><details class="wpcpm-administrator__disclosure wpcpm-group wpcpm-group__disclosure">' ),
	has( $off, 'Rows that cannot be paired' ),
	has( $off, 'Good to know' ),
), array( true, true, true ) );

echo "\n=== The freeze and the switch's steps (People release 2) ===\n";
// The card reads the freeze's option and the switch's steps' option, each through its own class: both are loaded here,
// on an options table of the suite's own.
$GLOBALS['opts'] = array();
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
}
foreach ( array( 'people-switch', 'people-freeze' ) as $people_file ) {
	if ( file_exists( __DIR__ . '/../includes/modules/class-wpcpm-' . $people_file . '.php' ) ) {
		require_once __DIR__ . '/../includes/modules/class-wpcpm-' . $people_file . '.php';
	}
}
// Each drawing the suite makes, with neither option there, is the drawing of the card before release 2, byte for byte:
// the md5 of each was taken on the code before the freeze's lines were added.
$neither = array(
	'before any fill'                         => md5( card( array() ) ),
	'one row blocks and two are good to know' => md5( card( $one_two ) ),
	'two block and one is good to know'       => md5( card( $two_one ) ),
	'nothing blocks and one is good to know'  => md5( card( $none ) ),
	'nothing at all'                          => md5( card( $report( array() ) ) ),
	'more rows than the card prints'          => md5( card( $many ) ),
	'off the parts'                           => md5( card( $one_two, false ) ),
);
ck( 'with neither option, each drawing is the card\'s drawing before release 2, byte for byte', $neither, array(
	'before any fill'                         => 'c927962418203bc473df317afe8976e5',
	'one row blocks and two are good to know' => '41644ee5bd670ce74a4d637b82eb4377',
	'two block and one is good to know'       => 'cef2e29898ddedc6cf4b77a9fc92040c',
	'nothing blocks and one is good to know'  => '8c3380552d3e52405efbb1c5a266f562',
	'nothing at all'                          => '11da7bfa91ee6a4ea1c8d6a6b317b2eb',
	'more rows than the card prints'          => '6118986d88616ea788cf80eaa9efae14',
	'off the parts'                           => '4aef3303bde14154bfd64e200dcf18da',
) );

$frozen_line = 'The record is frozen for the move since Monday 28 December, 00:05' . "\u{00A0}" . 'UTC, until Monday 28 December, 02:00' . "\u{00A0}" . 'UTC.';
$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
$frozen_card = card( $one_two );
$frozen_none = card( array() );
ck( 'frozen since 00:05 until 02:00: the line, in the card\'s intro, before the first table of the body', array(
	substr_count( $frozen_card, '<p class="wpcpm-ui-intro">' . $frozen_line . '</p>' ),
	before_in( $frozen_card, $frozen_line, '<table' ),
	before_in( $frozen_card, '<span class="wpcpm-ui-fold__phrase">', $frozen_line ),
), array( 1, true, true ) );
ck( 'and before the first sentence of a body with no table: the sentence of how a fill runs', array(
	substr_count( $frozen_none, $frozen_line ),
	before_in( $frozen_none, $frozen_line, 'To run a fill now' ),
), array( 1, true ) );
ck( 'the rest of the card is as it was: the drawing less the line and the head\'s tag is the drawing with no freeze', str_replace( array( '<p class="wpcpm-ui-intro">' . $frozen_line . '</p>', '<span class="wpcpm-status wpcpm-status--amber">Frozen</span>' ), '', $frozen_card ), ( function () use ( $one_two ) { $kept = $GLOBALS['opts']; $GLOBALS['opts'] = array(); $html = card( $one_two ); $GLOBALS['opts'] = $kept; return $html; } )() );
// Folded, the head still says the record is frozen: the tag part, in amber (what waits and is no fault, as the Watch
// menu's count and the state Waiting for a decision are), in the head's end place before the help slot.
$frozen_tag = '<span class="wpcpm-ui-fold__end"><span class="wpcpm-status wpcpm-status--amber">Frozen</span><span class="wpcpm-ui-fold__help-slot" aria-hidden="true"></span></span>';
$head_of    = static function ( $html ) { return 1 === preg_match( '#<summary class="wpcpm-ui-fold__head">.*?</summary>#s', $html, $m ) ? $m[0] : ''; };
ck( 'frozen, the folded head holds the tag "Frozen" once, in the tag part\'s markup, in the head\'s end place; the body does not', array(
	substr_count( $head_of( $frozen_card ), $frozen_tag ),
	substr_count( $frozen_card, '>Frozen<' ),
	substr_count( $head_of( $frozen_none ), $frozen_tag ),
	has( $frozen_card, '<details class="wpcpm-ui-fold">' ),
), array( 1, 1, 1, true ) );
ck( 'not frozen, no tag: the head as before', ( function () use ( $one_two ) { $kept = $GLOBALS['opts']; $GLOBALS['opts'] = array(); $html = card( $one_two ); $GLOBALS['opts'] = $kept; return has( $html, 'Frozen' ); } )(), false );
$GLOBALS['opts']['wpcpm_people_freeze']['moved'] = 1;
ck( 'with the time moved once, the line ends " The time was moved once."', has( card( $one_two ), '<p class="wpcpm-ui-intro">' . substr( $frozen_line, 0, -1 ) . '. The time was moved once.</p>' ), true );

$GLOBALS['opts']['wpcpm_people_switch_steps'] = array(
	2      => array( 'at' => 1798419480, 'by' => 3, 'facts' => array() ),
	1      => array( 'at' => 1798419120, 'by' => 3, 'facts' => array() ),
	3      => array( 'at' => 1798419540, 'by' => 3, 'facts' => array( 'stamped' => 4 ) ),
	'kept' => array( 'checker_skip_airtable' => false, 'scan' => 1798420000 ),
);
$steps_card = card( $one_two );
$step_lines = array(
	'Step 1, comparing with Airtable: done Monday 28 December, 00:52' . "\u{00A0}" . 'UTC.',
	'Step 2, the registrations of the freeze: done Monday 28 December, 00:58' . "\u{00A0}" . 'UTC.',
	'Step 3, the emails marked as sent: done Monday 28 December, 00:59' . "\u{00A0}" . 'UTC.',
);
preg_match_all( '#<p class="wpcpm-ui-intro">(Step [^<]*)</p>#', $steps_card, $drawn_steps );
ck( 'steps 1 to 3 stamped: three lines, in step order, and none for 4 to 8', $drawn_steps[1], $step_lines );
ck( 'the steps follow the freeze\'s line and come before the first table', array( before_in( $steps_card, 'The time was moved once.', $step_lines[0] ), before_in( $steps_card, $step_lines[2], '<table' ) ), array( true, true ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
$all_steps = array();
foreach ( range( 1, 8 ) as $n ) {
	$all_steps[ $n ] = array( 'at' => 1798419120 + $n * 60, 'by' => 3, 'facts' => array() );
}
$GLOBALS['opts']['wpcpm_people_switch_steps'] = $all_steps;
$eight = card( array() );
preg_match_all( '#<p class="wpcpm-ui-intro">Step (\d), ([^:]*): done#', $eight, $eight_steps );
ck( 'every step stamped and no freeze: no freeze line, and the eight steps with their words, in order', array( has( $eight, 'frozen for the move' ), $eight_steps[1], array_map( static function ( $words ) { return html_entity_decode( $words, ENT_QUOTES ); }, $eight_steps[2] ) ), array(
	false,
	array( '1', '2', '3', '4', '5', '6', '7', '8' ),
	array( 'comparing with Airtable', 'the registrations of the freeze', 'the emails marked as sent', 'the views rebuilt', 'the accounts\' keys', 'the Airtable tools retired', 'the setting turned on', 'the freeze lifted' ),
) );
$GLOBALS['opts']['wpcpm_people_switch_steps'] = array( 'kept' => array( 'checker_skip_airtable' => true ), 4 => array( 'at' => 0 ) );
ck( 'a steps option with no stamped step draws nothing: the card as with neither option', md5( card( $one_two ) ), $neither['one row blocks and two are good to know'] );
$GLOBALS['opts'] = array();

echo "\n=== The words ===\n";
$strings = array();
preg_match_all( "/(?:__|_n|esc_html__)\(\s*'((?:[^'\\\\]|\\\\.)*)'/", $src, $sm );
$strings = $sm[1];
preg_match_all( "/_n\(\s*'(?:[^'\\\\]|\\\\.)*',\s*'((?:[^'\\\\]|\\\\.)*)'/", $src, $pm );
$strings = array_merge( $strings, $pm[1] );
ck( 'no sentence the card prints starts with "Please"', array_values( array_filter( $strings, static function ( $s ) { return 1 === preg_match( '/(?:^|[.!?]\s+)Please\b/', $s ); } ) ), array() );
ck( 'the role has one name, Administrators: the class never writes "program manager" or "manager" (the text domain aside)', preg_match_all( '/(?<!program-)\bmanagers?\b/i', $src ), 0 );
ck( 'plain hyphens: no em dash and no en dash in the class', preg_match( '/\x{2014}|\x{2013}/u', $src ), 0 );
$GLOBALS['domains'] = array();
card( $one_two );
card( $report( array( problem( 'x', true, '', array() ) ) ) );
card( array() );
WPCPM_People_Move_Card::phrase( $two_one );
ck( 'every string the card translates names the plugin\'s text domain', array_values( array_unique( $GLOBALS['domains'] ) ), array( 'wpcredits-program-manager' ) );
ck( 'every count has its singular and plural: the phrase\'s two parts, the files\' line and the rows left out go through _n()', substr_count( $src, '_n(' ), 6 );
// The head's words when nothing blocks say no number, so they are two plain strings chosen by 1 === $count: through _n()
// a language whose first plural form also covers 21 would read "one row" for 21 rows.
ck( 'the head\'s two phrases when nothing blocks are each a plain __() string, never _n()', array(
	has( $src, "__( 'Nothing blocks the move; one row is good to know.', 'wpcredits-program-manager' )" ),
	has( $src, "__( 'Nothing blocks the move; some rows are good to know.', 'wpcredits-program-manager' )" ),
), array( true, true ) );

// The layout harness's cases (bin/ui/layout/, bin/ui/README.md items 7 to 11): the card as the Watch view draws it, each
// state closed and open, and with its Good to know fold open where it has one. The harness opens panels, not
// disclosures, so the open states are the drawn markup with `open` added to the card's fold and to the inner fold's
// opening tag, here in the suite; what the card prints is not touched. Drawn only when the harness's dump.php is loaded.
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	$lk_card  = '<details class="wpcpm-ui-fold">';
	$lk_inner = '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner">';
	$lk_long  = $report(
		array(
			problem( 'cannot_pair', true, array( 'a-very-long-student-address-for-the-layout@example.org', 'another-equally-long-address-of-the-same-person@example.test' ), array( 'recAAAAAAAAAAAAA1', 'recAAAAAAAAAAAAA2', 'recAAAAAAAAAAAAA3', 'recAAAAAAAAAAAAA4' ), 'The Students row names a Students Reports row that belongs to another address, and the two other rows of this address have the same track and start date, so none of the four can be paired until one of them is corrected.' ),
			problem( 'status_disagree', false, 'a-very-long-student-address-for-the-layout@example.org', array( 'recBBBBBBBBBBBBB1', 'recBBBBBBBBBBBBB2' ), 'The Students row still says Pending graduation, but the report row has moved on. The report row\'s status was used.' ),
		),
		array(
			'complete' => false,
			'short'    => array( 'reports', 'feedback' ),
			'error'    => 'cURL error 28: Operation timed out after 30001 milliseconds with 0 bytes received',
		)
	);
	$lk_states = array(
		'before any fill'                           => array(),
		'one row blocks and two are good to know'   => $one_two,
		'nothing blocks and one is good to know'    => $none,
		'nothing at all'                            => $report( array() ),
		'long rows, a fill not complete'            => $lk_long,
		'a row of each case of the report'          => $report(
			array(
				problem( 'not_compared', true, '', array(), 'The site was not compared with the record for the mentors: no complete fill has compared them yet. The next complete fill of the mentors compares them.' ),
				problem( 'fill_incomplete', true, '', array(), 'The last fill of the students did not finish: it ended with an error, or did not read every row of Students Reports. The next complete fill of the students compares them again.' ),
				problem( 'link_other_address', true, array( 'student-n@example.org', 'student-o@example.org' ), array( 'recNNNNNNNNNNNNN1', 'recOOOOOOOOOOOOO1' ) ),
				problem( 'duplicated_recorded', true, 'student-p@example.org', array( 'recPPPPPPPPPPPPP1', 'recPPPPPPPPPPPPP2' ) ),
				problem( 'institution_disagree', true, 'student-q@example.org', array( 'recQQQQQQQQQQQQQ1', 'recQQQQQQQQQQQQQ2' ), 'The Students row and the Students Reports row name different schools. The record follows the Students row; make the two rows agree in Airtable.' ),
				problem( 'two_posts', true, 'student-h@example.org', array( 'recHHHHHHHHHHHHH1', 'recHHHHHHHHHHHHH2' ) ),
				problem( 'not_written', true, 'student-i@example.org', array( 'recIIIIIIIIIIIII1' ) ),
				problem( 'mentor_link_disagrees', false, 'student-j@example.org', array( 'recJJJJJJJJJJJJJ1', 'recJJJJJJJJJJJJJ2' ), 'The Students row\'s Mentor link and the Students Reports row disagree on whether a mentor is assigned. The record follows the Students Reports row; make the two rows agree in Airtable.' ),
				problem( 'no_enrollment', false, 'student-k@example.org', array( 'recKKKKKKKKKKKKK1' ) ),
				problem( 'several_feedback', false, 'student-l@example.org', array( 'recLLLLLLLLLLLLL1', 'recLLLLLLLLLLLLL2' ) ),
				problem( 'pending_not_shown', false, 'student-m@example.org', array( 'recMMMMMMMMMMMMM1', 'recMMMMMMMMMMMMM2' ), 'Airtable says this student waits for graduation and the site does not show it yet. After the move the site follows the Airtable row.' ),
			)
		),
		// Section 11, item 168: 120 blocking rows and 51 good to know, so each table prints fifty and its sentence.
		'more rows than the card prints'            => $many,
	);
	foreach ( $lk_states as $lk_name => $lk_report ) {
		$lk_html = card( $lk_report );
		$lk_open = str_replace( $lk_card, '<details class="wpcpm-ui-fold" open>', $lk_html );
		wpcpm_layout_keep( 'Students and mentors move, ' . $lk_name . ': closed', $lk_html, 'administrator/watch' );
		wpcpm_layout_keep( 'Students and mentors move, ' . $lk_name . ': open', $lk_open, 'administrator/watch' );
		if ( has( $lk_html, $lk_inner ) ) {
			wpcpm_layout_keep( 'Students and mentors move, ' . $lk_name . ': open, Good to know open', str_replace( $lk_inner, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open>', $lk_open ), 'administrator/watch' );
		}
	}
	// Once the site keeps the record: the empty drawing, and one with both lists filled (names of the longest kinds, the
	// longest email's label).
	WPCPM_People::$on = true;
	foreach ( array( 'site mode, both lists empty' => array( array(), array() ), 'site mode, both lists filled' => array( array( 'enrSITE0000000001' => array( 'name' => '架空 花子' ), 'enrSITE0000000002' => array( 'name' => 'الواحة الخضراء' ), 'enrSITE0000000003' => array( 'name' => 'Źdźbło Łąkowe-Przybyszewska-Nowakowska-Wiśniewska' ) ), array( 'enrSITE0000000004' => array( 'name' => 'Pădure Înaltă', 'email' => 'enrollment-certificate' ), 'enrSITE0000000005' => array( 'name' => 'Student A', 'email' => 'enrollment-withdrawn' ) ) ) ) as $lk_name => $lk_lists ) {
		WPCPM_Enrollment_Emails::$doubtful = $lk_lists[0];
		WPCPM_Enrollment_Emails::$unsent   = $lk_lists[1];
		$lk_html = card( $one_two );
		$lk_open = str_replace( $lk_card, '<details class="wpcpm-ui-fold" open>', $lk_html );
		wpcpm_layout_keep( 'Students and mentors move, ' . $lk_name . ': closed', $lk_html, 'administrator/watch' );
		wpcpm_layout_keep( 'Students and mentors move, ' . $lk_name . ': open', $lk_open, 'administrator/watch' );
		wpcpm_layout_keep( 'Students and mentors move, ' . $lk_name . ': open, Good to know open', str_replace( $lk_inner, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open>', $lk_open ), 'administrator/watch' );
	}
	WPCPM_Enrollment_Emails::$doubtful = array();
	WPCPM_Enrollment_Emails::$unsent   = array();
	WPCPM_People::$on                  = false;
	// During the sitting (People release 2): frozen, the time moved once, and the switch's first three steps done; then
	// every step done and the freeze lifted.
	$lk_steps = array();
	foreach ( range( 1, 8 ) as $lk_n ) {
		$lk_steps[ $lk_n ] = array( 'at' => 1798419120 + $lk_n * 60, 'by' => 3, 'facts' => array() );
	}
	$lk_sitting = array(
		'frozen, moved once, three steps done' => array(
			'wpcpm_people_freeze'       => array( 'since' => 1798416300, 'until' => 1798425000, 'by' => 3, 'moved' => 1 ),
			'wpcpm_people_switch_steps' => array_slice( $lk_steps, 0, 3, true ),
		),
		'every step done'                      => array( 'wpcpm_people_switch_steps' => $lk_steps ),
	);
	foreach ( $lk_sitting as $lk_name => $lk_opts ) {
		$GLOBALS['opts'] = $lk_opts;
		foreach ( array( 'one row blocks and two are good to know' => $one_two, 'before any fill' => array() ) as $lk_what => $lk_report ) {
			$lk_html = card( $lk_report );
			// Folded as the Watch view draws it, so the head's tag "Frozen" is measured beside the title and the phrase.
			wpcpm_layout_keep( 'Students and mentors move, ' . $lk_name . ', ' . $lk_what . ': closed', $lk_html, 'administrator/watch' );
			wpcpm_layout_keep( 'Students and mentors move, ' . $lk_name . ', ' . $lk_what . ': open', str_replace( $lk_card, '<details class="wpcpm-ui-fold" open>', $lk_html ), 'administrator/watch' );
		}
	}
	$GLOBALS['opts'] = array();
}

// The empty drawing was recorded before adding either list.
$off_picture = card( $report( array() ) );
$off_one_two = card( $one_two );
ck( 'the off drawing keeps its recorded bytes', md5( $off_picture ), '11da7bfa91ee6a4ea1c8d6a6b317b2eb' );
WPCPM_People::$on = true;
ck( 'site mode without owed rows: with no row the off drawing; with rows the same card, its table saying Records and what to check on the site, and no Airtable', array( card( $report( array() ) ), substr_count( $off_one_two, 'Airtable' ) > 0, substr_count( card( $one_two ), 'Airtable' ), substr_count( card( $one_two ), 'data-label="Records"' ), has( card( $one_two ), 'Check on the Students view that the student has the right enrollment.' ) ), array( $off_picture, true, 0, 3, true ) );

// Every case the card has words for, then one it does not know, each with a note that asks for a change in the old base,
// and a sitting with every step stamped: off, the words they were; on, none of them says Airtable.
$every_case = array( 'cannot_pair', 'two_current', 'adoption_blocked', 'unknown_status', 'status_disagree', 'link_disagrees', 'answers_differ', 'same_person', 'two_usernames', 'past_take', 'feedback_no_course', 'feedback_no_student', 'broken_link', 'gone', 'application_exists', 'no_track', 'several_rows', 'no_address', 'two_codes', 'several_mentors', 'no_account', 'duplicated', 'code_differs', 'not_compared', 'fill_incomplete', 'mentor_link_disagrees', 'no_enrollment', 'several_feedback', 'pending_not_shown', 'two_posts', 'not_written', 'link_other_address', 'duplicated_recorded', 'institution_disagree', 'second_enrollment', 'a_case_of_later' );
$every_rows = array();
$every_bare = array();

foreach ( $every_case as $every_at => $every_code ) {
	$every_row    = array( 'case' => $every_code, 'blocks' => 0 === $every_at % 2, 'who' => 'student-a@example.org', 'records' => array( 'recAAAAAAAAAAAAA1' ), 'note' => 'Correct the row in Airtable; the next fill compares again.' );
	$every_rows[] = $every_row;
	$every_bare[] = array_merge( $every_row, array( 'note' => '' ) );
}

$every_steps = array();

foreach ( range( 1, 8 ) as $every_step ) {
	$every_steps[ $every_step ] = array( 'at' => 1798416300 + 60 * $every_step, 'by' => 3, 'facts' => array() );
}

$every_fill            = $report( $every_rows );
$every_fill['fill']    = array_merge( $every_fill['fill'], array( 'error' => 'Airtable request failed (HTTP 500): no further detail' ) );
$every_drawn           = array();
$GLOBALS['opts']['wpcpm_people_switch_steps'] = $every_steps;

foreach ( array( 'off' => false, 'on' => true ) as $every_mode => $every_on ) {
	WPCPM_People::$on           = $every_on;
	$every_drawn[ $every_mode ] = card( $every_fill ) . card( $report( $every_bare ) ) . card( array() );
}

unset( $GLOBALS['opts']['wpcpm_people_switch_steps'] );
WPCPM_People::$on = true;
ck( 'off, every case, step and fill line keeps its words about Airtable', array(
	has( $every_drawn['off'], 'Step 1, comparing with Airtable: done' ),
	has( $every_drawn['off'], 'Step 6, the Airtable tools retired: done' ),
	has( $every_drawn['off'], 'Correct the row in Airtable; the next fill compares again.' ),
	has( $every_drawn['off'], '>Gone from Airtable<' ),
	has( $every_drawn['off'], 'Leave one mentor on the report row in Airtable.' ),
	has( $every_drawn['off'], 'The last fill ended with an error: Airtable request failed (HTTP 500): no further detail' ),
	has( $every_drawn['off'], 'Tick Fill the site&#039;s record from Airtable at each sync' ),
), array( true, true, true, true, true, true, true ) );
ck( 'once the site keeps the record, the card with every case, step and fill line says Airtable nowhere, and asks for no fill', array( substr_count( $every_drawn['on'], 'Airtable' ), has( $every_drawn['on'], 'people_fill' ), has( $every_drawn['on'], 'next fill' ) ), array( 0, false, false ) );
ck( 'and says what holds and where to check it', array(
	has( $every_drawn['on'], 'Step 1, comparing with the old records: done' ),
	has( $every_drawn['on'], 'Step 6, the old tools retired: done' ),
	has( $every_drawn['on'], 'The site shows what its own record holds. Check the details on the person&#039;s card.' ),
	has( $every_drawn['on'], '>Not in the old records<' ),
	has( $every_drawn['on'], 'The record keeps the first. Check the mentor on the student&#039;s card.' ),
	has( $every_drawn['on'], 'The last fill ended with an error.' ),
	has( $every_drawn['on'], 'No report of the move is kept, so there is nothing to show here.' ),
), array( true, true, true, true, true, true, true ) );
$welcome_intro = 'Enrolled before the move with no mentor: no welcome was sent. Send it from the card if it is still owed.';
$unsent_intro = 'Left or graduated on the site, and the email that says so is not recorded as sent. Check the Log in Tools > Emails first. If it is not there, nothing on the site sends it again: write to the student yourself, with the words in Tools > Emails, and copy the people the email copies.';
// The lists hand back each row's name, and the unsent list the email's id, as the sender read them.
WPCPM_Enrollment_Emails::$doubtful = array( 'enrSITE0000000001' => array( 'name' => '架空 花子' ), 'enrSITE0000000002' => array( 'name' => 'الواحة الخضراء' ) );
WPCPM_Enrollments::$gets = 0;
WPCPM_Enrollment_Emails::$doubtful_reads = 0; WPCPM_Enrollment_Emails::$unsent_reads = 0;
$owed_html = card( $one_two );
$render_reads = array( WPCPM_Enrollment_Emails::$doubtful_reads, WPCPM_Enrollment_Emails::$unsent_reads );
ck( 'owed welcomes follow the report table within Good to know with both names and columns', array( before_in( $owed_html, 'The rows name two usernames', $welcome_intro ), has( $owed_html, esc_html( $welcome_intro ) ), has( $owed_html, '架空 花子' ), has( $owed_html, 'الواحة الخضراء' ), has( $owed_html, 'enrSITE0000000001' ), has( $owed_html, 'enrSITE0000000002' ), has( $owed_html, 'Student' ), has( $owed_html, 'Reference' ), has( $owed_html, '<a ' ) ), array( true, true, true, true, true, true, true, true, false ) );
ck( 'owed welcomes count in the phrase and render reads each list once', array( WPCPM_People_Move_Card::phrase( $one_two ), has( $owed_html, '1 row blocks the move, 4 are good to know.' ), $render_reads ), array( '1 row blocks the move, 4 are good to know.', true, array( 1, 1 ) ) );
ck( 'the owed welcome drawing is recorded', md5( $owed_html ), 'b83b57a12e4f7f19359173a267dc3d8f' );
ck( 'the welcome list has its own caption for screen readers, and Good to know keeps its own', array( has( $owed_html, '<caption class="screen-reader-text">Welcomes that may be owed</caption>' ), substr_count( $owed_html, '<caption class="screen-reader-text">Good to know</caption>' ), has( $owed_html, 'Student</th>' ) ), array( true, 1, true ) );
ck( 'drawing two owed rows reads no enrollment', WPCPM_Enrollments::$gets, 0 );
WPCPM_Enrollment_Emails::$doubtful = array();
foreach ( range( 1, 50 ) as $i ) {
	$key = sprintf( 'enrSITE%010d', $i );
	WPCPM_Enrollment_Emails::$doubtful[ $key ] = array( 'name' => 'Źdźbło Łąkowe <b>' . $i . '</b>' );
}
$fifty_owed = card( $report( array() ) );
ck( 'fifty owed rows print all fifty with no remainder line', array( substr_count( $fifty_owed, 'Źdźbło Łąkowe' ), has( $fifty_owed, 'more enrollment' ) ), array( 50, false ) );
WPCPM_Enrollment_Emails::$doubtful['enrSITE0000000051'] = array( 'name' => 'Źdźbło Łąkowe <b>51</b>' );
$many_owed = card( $report( array() ) );
ck( 'fifty-one owed rows are escaped and the singular remainder is exact', array( substr_count( $many_owed, 'Źdźbło Łąkowe' ), has( $many_owed, '1 more enrollment is on this list.' ), has( $many_owed, '&lt;b&gt;1&lt;/b&gt;' ), has( $many_owed, 'enrSITE0000000051' ) ), array( 50, true, true, false ) );
WPCPM_Enrollment_Emails::$doubtful['enrSITE0000000052'] = array( 'name' => 'Źdźbło Łąkowe <b>52</b>' );
ck( 'fifty-two owed rows use the plural remainder', has( card( $report( array() ) ), '2 more enrollments are on this list.' ), true );
WPCPM_Enrollment_Emails::$doubtful = array();
WPCPM_Enrollment_Emails::$unsent = array( 'enrSITE0000000052' => array( 'name' => 'Pădure Înaltă', 'email' => 'enrollment-certificate' ) );
$unsent_html = card( $report( array() ) );
ck( 'an unsent certificate opens Good to know with its exact sentence name reference and catalog label', array( has( $unsent_html, esc_html( $unsent_intro ) ), has( $unsent_html, 'Good to know' ), has( $unsent_html, 'Pădure Înaltă' ), has( $unsent_html, 'enrSITE0000000052' ), has( $unsent_html, 'Certificate, to the student' ), has( $unsent_html, 'Email' ), has( $unsent_html, '<a ' ) ), array( true, true, true, true, true, true, false ) );
ck( 'the unsent certificate counts in the phrase', WPCPM_People_Move_Card::phrase( $report( array() ) ), 'Nothing blocks the move; one row is good to know.' );
ck( 'the unsent drawing is recorded', md5( $unsent_html ), '89615e0d760fcec23d77aa06660d1645' );
ck( 'the unsent list has its own caption for screen readers, and the sentence does not tell of a send that was refused', array( has( $unsent_html, '<caption class="screen-reader-text">Emails not recorded as sent</caption>' ), has( $unsent_html, 'Good to know</caption>' ), has( $unsent_html, 'was not sent' ) ), array( true, false, false ) );
WPCPM_Enrollment_Emails::$unsent = array();
foreach ( range( 1, 51 ) as $i ) {
	$key = sprintf( 'enrSITE%010d', $i );
	WPCPM_Enrollment_Emails::$unsent[ $key ] = array( 'name' => 'Pădure Înaltă <i>' . $i . '</i>', 'email' => 'enrollment-certificate' );
}
$many_unsent = card( $report( array() ) );
ck( 'fifty-one unsent rows are escaped and the singular remainder is exact', array( substr_count( $many_unsent, 'Pădure Înaltă' ), has( $many_unsent, '1 more enrollment is on this list.' ), has( $many_unsent, '&lt;i&gt;1&lt;/i&gt;' ), has( $many_unsent, 'enrSITE0000000051' ) ), array( 50, true, true, false ) );
WPCPM_Enrollment_Emails::$unsent['enrSITE0000000052'] = array( 'name' => 'Pădure Înaltă <i>52</i>', 'email' => 'enrollment-withdrawn' );
ck( 'fifty-two unsent rows use the plural remainder', has( card( $report( array() ) ), '2 more enrollments are on this list.' ), true );
// Fifty rows in each list: the card draws them from what the lists handed back and reads no enrollment again.
WPCPM_Enrollment_Emails::$doubtful = array();
foreach ( range( 1, 50 ) as $i ) {
	WPCPM_Enrollment_Emails::$doubtful[ sprintf( 'enrSITE%010d', $i ) ] = array( 'name' => 'Źdźbło Łąkowe ' . $i );
}
WPCPM_Enrollments::$gets = 0;
$fifty_each = card( $report( array() ) );
ck( 'drawing fifty owed and fifty unsent rows reads no enrollment again', array( WPCPM_Enrollments::$gets, substr_count( $fifty_each, 'Źdźbło Łąkowe' ), substr_count( $fifty_each, 'Certificate, to the student' ) ), array( 0, 50, 50 ) );
WPCPM_Enrollment_Emails::$unsent = array( 'enrSITE0000000052' => array( 'name' => 'Pădure Înaltă', 'email' => 'enrollment-certificate' ) );
WPCPM_Enrollment_Emails::$doubtful = array( 'enrSITE0000000001' => array( 'name' => 'Ada A' ) );
$both_html = card( $one_two );
preg_match_all( '/class="([^"]*)"/', $both_html, $bm );
$both_classes = array();
foreach ( $bm[1] as $list ) {
	foreach ( preg_split( '/\s+/', trim( $list ) ) as $name ) {
		$both_classes[ $name ] = true;
	}
}
$both_undressed = array_values( array_filter( array_keys( $both_classes ), static function ( $name ) use ( $parts_css ) {
	return ! in_array( $name, array( 'wpcpm-administrator__card', 'screen-reader-text', 'wpcpm-ui-cell--text' ), true ) && ! dressed( $parts_css, $name );
} ) );
ck( 'the unsent list follows the welcome list both count and every printed class is dressed by parts.css', array( before_in( $both_html, $welcome_intro, esc_html( $unsent_intro ) ), WPCPM_People_Move_Card::phrase( $one_two ), $both_undressed ), array( true, '1 row blocks the move, 4 are good to know.', array() ) );
WPCPM_Enrollment_Emails::$reads = 0;
card( array() );
WPCPM_People_Move_Card::phrase( array() );
ck( 'before any fill in site mode the card does not ask the lists', WPCPM_Enrollment_Emails::$reads, 0 );
WPCPM_People::$on = false; WPCPM_Enrollment_Emails::$reads = 0;
ck( 'off with both lists populated keeps its exact drawing and phrase without asking the lists', array( card( $report( array() ) ), WPCPM_People_Move_Card::phrase( $one_two ), WPCPM_Enrollment_Emails::$reads ), array( $off_picture, '1 row blocks the move, 2 are good to know.', 0 ) );
WPCPM_Enrollment_Emails::$doubtful = array(); WPCPM_Enrollment_Emails::$unsent = array();

echo "\n=== The imported codes that differ, once the site keeps the record ===\n";
// The class that answers the rows is stood in whole, answering a list and counting its calls; this suite does not load
// it. The people list view, the tracks and the program's names are stood in the same way. Writes are recorded: the
// card draws from reads and writes nothing.
$GLOBALS['writes'] = array();
foreach ( array( 'update_option', 'add_option', 'delete_option', 'update_post_meta', 'add_post_meta', 'delete_post_meta', 'wp_insert_post', 'wp_update_post', 'wp_delete_post', 'set_transient' ) as $writer ) {
	if ( ! function_exists( $writer ) ) {
		eval( 'function ' . $writer . '() { $GLOBALS["writes"][] = __FUNCTION__; return true; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- A recorder of the writes, in a suite.
	}
}
if ( ! class_exists( 'WPCPM_Certificate_Codes' ) ) {
	class WPCPM_Certificate_Codes {
		public static $rows = array();
		public static $compare_calls = 0;
		public static $settle_calls = 0;
		public static function compare_imported() { ++self::$compare_calls; return self::$rows; }
		public static function settle_imported() { ++self::$settle_calls; return array( 'dropped' => 0, 'differs' => 0, 'left' => 0 ); }
	}
}
if ( ! class_exists( 'WPCPM_People_Views' ) ) {
	class WPCPM_People_Views {
		public static $enrollments = array();
		public static $reads = 0;
		public static function list_view() { ++self::$reads; return array( 'enrollments' => self::$enrollments, 'mentors' => array() ); }

		public static function account_keys_for( $user_id, $profiles = true ) {
			return array();
		}
	}
}
if ( ! class_exists( 'WPCPM_Tracks' ) ) {
	class WPCPM_Tracks {
		public static $live = array();
		public static function live() { return self::$live; }
	}
}
if ( ! class_exists( 'WPCPM_Program' ) ) {
	class WPCPM_Program {
		public static $labels = array();
		public static function labels() { return self::$labels; }
	}
}
$differs_key = 'recREP0000000081C';
$differs_row = array( 'key' => $differs_key, 'track' => 'track-a' );
$set_codes   = static function ( array $rows ) {
	WPCPM_Certificate_Codes::$rows          = $rows;
	WPCPM_Certificate_Codes::$compare_calls = 0;
	WPCPM_Certificate_Codes::$settle_calls  = 0;
	WPCPM_People_Views::$reads              = 0;
	$GLOBALS['writes']                      = array();
};
$track_live                        = array(
	'Track B status' => array( 'key' => 'track-b', 'label' => 'Track B (row)' ),
	'Track A status' => array( 'key' => 'track-a', 'label' => 'Track A (row)' ),
);
$track_names                       = array( 'Track B status' => 'Track B', 'Track A status' => 'Track A' );
WPCPM_Tracks::$live                = $track_live;
WPCPM_Program::$labels             = $track_names;
WPCPM_People_Views::$enrollments   = array( $differs_key => array( 'email' => 'zdzblo@example.org', 'name' => 'Student A' ) );

// Off: the drawing is the drawing taken on the unchanged code, and the class is not asked.
WPCPM_People::$on = false;
$set_codes( array( $differs_row, array( 'key' => 'recREP0000000082C', 'track' => 'track-a' ) ) );
ck( 'off, with two rows answerable: the drawings are the card\'s drawings of before, byte for byte, and compare_imported() is called 0 times', array(
	md5( card( $none ) ),
	md5( card( $one_two ) ),
	md5( card( $report( array() ) ) ),
	WPCPM_Certificate_Codes::$compare_calls,
	WPCPM_People_Views::$reads,
	$GLOBALS['writes'],
), array( $neither['nothing blocks and one is good to know'], $neither['one row blocks and two are good to know'], $neither['nothing at all'], 0, 0, array() ) );

// Site mode, a filled report with one good-to-know row and one imported code that differs.
WPCPM_People::$on = true;
$set_codes( array( $differs_row ) );
$code_html = card( $none );
$code_fold_at = strpos( $code_html, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner">' );
$code_fold    = false === $code_fold_at ? '' : substr( $code_html, $code_fold_at, strpos( $code_html, '</div></details>', $code_fold_at ) - $code_fold_at );
$code_note    = 'Its own code differs from the one kept for Track A, and stays the one shown on the Student Report Card.';
$code_tr      = '<tr role="row"><th scope="row" role="rowheader" class="wpcpm-ui-cell--text wpcpm-ui-cell--rowhead">A certificate code that differs</th>'
	. '<td class="wpcpm-ui-cell--token" role="cell" data-label="Who">zdzblo@example.org</td>'
	. '<td class="wpcpm-ui-cell--token" role="cell" data-label="Records">' . $differs_key . '</td>'
	. '<td class="wpcpm-ui-cell--text" role="cell" data-label="What to do">' . esc_html( $code_note ) . '</td></tr>';
$fold_rows = array();
preg_match_all( '#<tr role="row"><th scope="row".*?</tr>#', $code_fold, $fold_rows );
ck( 'site mode: the Good to know fold holds two rows, the first the fill\'s, the second the differing code, with the address, the key and the note', array(
	count( $fold_rows[0] ),
	has( $fold_rows[0][0] ?? '', 'A link to a row that is gone' ),
	has( $fold_rows[0][1] ?? '', $code_tr ),
	before_in( $code_fold, '>A link to a row that is gone</th>', '>A certificate code that differs</th>' ),
), array( 2, true, true, true ) );
ck( 'site mode: the head says "Nothing blocks the move; some rows are good to know.", and the body that nothing blocks', array(
	has( $code_html, '<span class="wpcpm-ui-fold__phrase">Nothing blocks the move; some rows are good to know.</span>' ),
	has( $code_html, '<p class="wpcpm-ui-intro">Nothing blocks the move. The last fill finished ' . $utc . '.</p>' ),
	substr_count( $code_html, 'role="table" aria-labelledby="wpcpm-people-move-title">' ),
), array( true, true, 0 ) );
ck( 'site mode: compare_imported() was asked once for the drawing, the list view once, nothing written, no settle', array(
	WPCPM_Certificate_Codes::$compare_calls,
	WPCPM_People_Views::$reads,
	$GLOBALS['writes'],
	WPCPM_Certificate_Codes::$settle_calls,
), array( 1, 1, array(), 0 ) );
ck( 'the drawing of a differing code is pinned as a picture', md5( $code_html ), 'ef50a3243bf715992a4d1df27c920527' );
// The track's name: the program's name of the live row, else that row's label, else the key.
WPCPM_Program::$labels = array( 'Track B status' => 'Track B' );
$set_codes( array( $differs_row ) );
ck( 'the track\'s name with no program name: the live row\'s label', has( card( $none ), 'kept for Track A (row), and stays' ), true );
WPCPM_Tracks::$live = array();
$set_codes( array( $differs_row ) );
ck( 'the track\'s name with no live row: the track\'s key', has( card( $none ), 'kept for track-a, and stays' ), true );
WPCPM_Tracks::$live    = $track_live;
WPCPM_Program::$labels = $track_names;
$set_codes( array( array( 'key' => $differs_key, 'track' => 'track-b' ) ) );
ck( 'the note names the track the row differs from: the second track\'s name, not the first live row\'s', array( has( card( $none ), 'kept for Track B, and stays' ), has( card( $none ), 'kept for Track A' ) ), array( true, false ) );

// No address on the list view: the cell is blank. No row at all in the list view: the same.
WPCPM_People_Views::$enrollments = array();
$set_codes( array( $differs_row ) );
ck( 'an enrollment the list view does not hold: the address is blank, the row is drawn', array(
	has( card( $none ), '<td class="wpcpm-ui-cell--token wpcpm-ui-cell--blank" role="cell" data-label="Who"></td><td class="wpcpm-ui-cell--token" role="cell" data-label="Records">' . $differs_key . '</td>' ),
), array( true ) );
WPCPM_People_Views::$enrollments = array( $differs_key => array( 'email' => 'zdzblo@example.org', 'name' => 'Student A' ) );

// An empty answer: the drawing is the site-mode drawing with no such row.
$set_codes( array() );
$plain_site = array( card( $none ), card( $report( array() ) ) );
ck( 'an empty answer: the drawings equal the off drawings, but for the heading over the records, and the class was asked once for each', array(
	md5( str_replace( array( '>Records<', 'data-label="Records"' ), array( '>Airtable rows<', 'data-label="Airtable rows"' ), $plain_site[0] ) ),
	md5( $plain_site[1] ),
	WPCPM_Certificate_Codes::$compare_calls,
	WPCPM_People_Views::$reads,
), array( $neither['nothing blocks and one is good to know'], $neither['nothing at all'], 2, 0 ) );
$set_codes( array( $differs_row ) );
ck( 'with the row, the drawing is not the empty one', card( $none ) !== $plain_site[0], true );

// Before any fill, nothing is read.
$set_codes( array( $differs_row ) );
card( array() );
$site_unfilled   = card( array() );
WPCPM_People::$on = false;
$off_unfilled    = card( array() );
WPCPM_People::$on = true;
ck( 'before any fill in site mode: the card of before but for its one sentence, which asks for no fill, and compare_imported() not asked', array(
	WPCPM_Certificate_Codes::$compare_calls,
	md5( $off_unfilled ),
	has( $site_unfilled, 'No report of the move is kept, so there is nothing to show here.' ),
	substr_count( $site_unfilled, 'Airtable' ),
), array( 0, $neither['before any fill'], true, 0 ) );

// Fifty rows a table, and the card's own sentence for the rest.
$many_codes = array();
$many_views = array();
for ( $n = 1; $n <= 51; $n++ ) {
	$many_key              = sprintf( 'recREPMANY%07dC', $n );
	$many_codes[]          = array( 'key' => $many_key, 'track' => 'track-a' );
	$many_views[ $many_key ] = array( 'email' => sprintf( 'student-%03d@example.org', $n ), 'name' => 'Student A' );
}
WPCPM_People_Views::$enrollments = $many_views;
$set_codes( $many_codes );
$fifty_one_codes = card( $report( array() ) );
ck( 'with 51 rows: 50 are drawn, in the answer\'s order, and the card\'s own sentence says the one left', array(
	rows_drawn( $fifty_one_codes ),
	has( $fifty_one_codes, 'student-050@example.org' ),
	has( $fifty_one_codes, 'student-051@example.org' ),
	before_in( $fifty_one_codes, 'student-001@example.org', 'student-050@example.org' ),
	has( $fifty_one_codes, '<p class="wpcpm-ui-intro">1 more row: wp wpcredits people_parity lists them all.</p>' ),
	WPCPM_Certificate_Codes::$compare_calls,
	has( $fifty_one_codes, 'Nothing blocks the move; some rows are good to know.' ),
), array( 50, true, false, true, true, 1, true ) );
$set_codes( array_slice( $many_codes, 0, 50 ) );
ck( 'with 50 rows, every row is drawn and no sentence of more', array( rows_drawn( card( $report( array() ) ) ), has( card( $report( array() ) ), 'more row' ) ), array( 50, false ) );

// The record frozen for the move, in site mode: the card is drawn from reads, so the code row is still drawn, the
// head says "Frozen", the class is asked once and nothing is written.
$kept_opts = $GLOBALS['opts'];
$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
WPCPM_People_Views::$enrollments = array( $differs_key => array( 'email' => 'zdzblo@example.org', 'name' => 'Student A' ) );
$set_codes( array( $differs_row ) );
$held_html = card( $none );
ck( 'frozen, in site mode: the code row is drawn, the "Frozen" tag is there, compare_imported() was asked once and nothing was written', array(
	has( $held_html, '>A certificate code that differs</th>' ),
	has( $held_html, '<span class="wpcpm-status wpcpm-status--amber">Frozen</span>' ),
	WPCPM_Certificate_Codes::$compare_calls,
	WPCPM_Certificate_Codes::$settle_calls,
	$GLOBALS['writes'],
), array( true, true, 1, 0, array() ) );
$GLOBALS['opts'] = $kept_opts;

// A malformed row in the answer: skipped, with no warning or notice, and the good row is drawn.
$raised = array();
set_error_handler( static function ( $no, $str ) use ( &$raised ) { $raised[] = $no . ': ' . $str; return true; } ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Catches a warning, in a suite.
$set_codes( array( 'x', array( 'key' => $differs_key ), $differs_row ) );
$malformed_html = card( $none );
restore_error_handler();
ck( 'a malformed row in the answer: exactly one code row is drawn and no warning or notice is raised', array(
	substr_count( $malformed_html, '>A certificate code that differs</th>' ),
	$raised,
	WPCPM_Certificate_Codes::$compare_calls,
), array( 1, array(), 1 ) );

// The report is not changed by the card's reading: the rows the fill wrote stay first.
WPCPM_People_Views::$enrollments = array( $differs_key => array( 'email' => 'zdzblo@example.org', 'name' => 'Student A' ) );
$set_codes( array( $differs_row ) );
$mixed = card( $one_two );
ck( 'the fill\'s own rows stay first, the differing code after them, and the head counts it: "1 row blocks the move, 3 are good to know."', array(
	before_in( $mixed, '>Two WordPress.org usernames</th>', '>A certificate code that differs</th>' ),
	before_in( $mixed, '>A past take of the same track</th>', '>Two WordPress.org usernames</th>' ),
	has( $mixed, '1 row blocks the move, 3 are good to know.' ),
), array( true, true, true ) );

// Nothing a person reads holds a code, a part of one or a 64-character hex string.
WPCPM_Certificate_Codes::$rows = array( array( 'key' => $differs_key, 'track' => 'track-a', 'code' => 'CODE-MARKER-Z', 'hash' => str_repeat( 'ab', 32 ) ) );
WPCPM_People_Views::$enrollments[ $differs_key ]['code'] = 'CODE-MARKER-Y';
$clear = card( $none ) . card( $report( array() ) ) . card( $one_two );
ck( 'no row, attribute or text of the drawing holds a code or a 64-character hex string', array(
	has( $clear, 'CODE-MARKER' ),
	preg_match( '/[0-9a-f]{64}/i', $clear ),
	has( $clear, str_repeat( 'ab', 8 ) ),
	substr_count( $clear, 'A certificate code that differs' ),
), array( false, 0, false, 3 ) );
WPCPM_Certificate_Codes::$rows = array();

// The card asks for the imported codes and nothing else of the class.
preg_match_all( "/WPCPM_Certificate_Codes(?:::(\\w+)|'\\s*,\\s*'(\\w+)')/", $src, $named_calls );
ck( 'the card names compare_imported() alone of WPCPM_Certificate_Codes: no settle_imported(), no other method', array(
	array_values( array_unique( array_filter( array_merge( $named_calls[1], $named_calls[2] ) ) ) ),
	has( $src, 'settle_imported' ),
), array( array( 'compare_imported' ), false ) );

// The layout harness: the card once the site keeps the record, one differing code among the others, with its Good to
// know fold open, so the note's words are read where they are drawn.
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	$set_codes( array( $differs_row ) );
	$lk_code_html = card( $one_two );
	$lk_code_open = str_replace( '<details class="wpcpm-ui-fold">', '<details class="wpcpm-ui-fold" open>', $lk_code_html );
	wpcpm_layout_keep( 'Students and mentors move, site mode, a differing code: closed', $lk_code_html, 'administrator/watch' );
	wpcpm_layout_keep( 'Students and mentors move, site mode, a differing code: open', $lk_code_open, 'administrator/watch' );
	wpcpm_layout_keep( 'Students and mentors move, site mode, a differing code: open, Good to know open', str_replace( '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner">', '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open>', $lk_code_open ), 'administrator/watch' );
}
WPCPM_Certificate_Codes::$rows = array();
WPCPM_People::$on              = false;

echo "\n=== Once the comparison was deleted 30 days after the switch (owner, 16 Dec 2026) ===\n";
// The switch's record holds the deletion, and the Watch view hands the card an empty report, as `read()` answers once
// the option is gone. The deletion's class is loaded when it is there, so the checks fail, and none dies, without it.
if ( file_exists( __DIR__ . '/../includes/modules/class-wpcpm-people-parity-retention.php' ) ) {
	require_once __DIR__ . '/../includes/modules/class-wpcpm-people-parity-retention.php';
}
$deleted_sentence = 'The report of the move was deleted, as planned. There is nothing to do.';
$deleted_steps    = array();
foreach ( range( 1, 8 ) as $n ) {
	$deleted_steps[ $n ] = array( 'at' => 1798419120 + $n * 60, 'by' => 3, 'facts' => array() );
}
$deleted_steps['parity']    = array( 'deleted' => 1798419120 + 31 * 86400, 'built' => 1798419000, 'counts' => array( 'persons' => 12 ) );
$GLOBALS['opts']            = array( 'wpcpm_people_switch_steps' => $deleted_steps );
WPCPM_People::$on           = true;
$deleted_card               = card( array() );
preg_match_all( '#<p class="wpcpm-ui-intro">Step (\d), #', $deleted_card, $deleted_lines );
ck( 'item 5: the head says the comparison was deleted after the switch, not that no fill has run', array(
	has( $deleted_card, '<span class="wpcpm-ui-fold__phrase">' . $deleted_sentence . '</span>' ),
	has( $deleted_card, 'No fill has run yet.' ),
	WPCPM_People_Move_Card::phrase( array() ),
), array( true, false, $deleted_sentence ) );
ck( 'item 5: the body holds the eight steps\' lines and no sentence asking for a fill', array(
	$deleted_lines[1],
	has( $deleted_card, 'Tick Fill' ),
	has( $deleted_card, 'people_fill' ),
	substr( $deleted_card, -strlen( '</div></details></section>' ) ) === '</div></details></section>',
), array( array( '1', '2', '3', '4', '5', '6', '7', '8' ), false, false, true ) );
ck( 'item 5: the sentence says no number, so the 0 beside the title is the only one; no dash; the plugin\'s text domain', array(
	preg_match( '/[0-9]/', $deleted_sentence ),
	preg_match( '/\x{2014}|\x{2013}|-/u', $deleted_sentence ),
	has( $src, "__( '" . $deleted_sentence . "', 'wpcredits-program-manager' )" ),
), array( 0, 0, true ) );
ck( 'item 5: a report still there, as when a run was killed between the counts and the delete, is drawn as before', WPCPM_People_Move_Card::phrase( $one_two ), '1 row blocks the move, 2 are good to know.' );
// Fix 1 of the look: the site's own lists (the emails not recorded as sent, the welcomes that may be owed, the codes
// that differ) need no comparison, so they are drawn and counted after the deletion as before it. Invented people only.
WPCPM_Enrollment_Emails::$unsent   = array( 'enrFIXONEUNSENT01' => array( 'name' => 'Invented Leaver Onefix', 'email' => 'enrollment-certificate' ) );
WPCPM_Enrollment_Emails::$doubtful = array( 'enrFIXONEWELCOME1' => array( 'name' => 'Invented Welcomee Onefix' ) );
WPCPM_Certificate_Codes::$rows     = array( array( 'key' => 'enrFIXONECODE0001', 'track' => 'track-fixone' ) );
$lists_kept    = card( $one_two );
$lists_deleted = card( array() );
$lists_head    = $head_of( $lists_deleted );
ck( 'fix 1: after the deletion the card still lists the email not recorded as sent, the welcome that may be owed and the code that differs, in its closed Good to know fold', array(
	has( $lists_deleted, 'Emails not recorded as sent' ),
	has( $lists_deleted, 'Invented Leaver Onefix' ),
	has( $lists_deleted, 'Welcomes that may be owed' ),
	has( $lists_deleted, 'Invented Welcomee Onefix' ),
	has( $lists_deleted, 'enrFIXONECODE0001' ),
	has( $lists_deleted, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner">' ),
), array( true, true, true, true, true, true ) );
ck( 'fix 1: and the head counts them as when the comparison is kept: nothing blocks, some rows are good to know; phrase() the same', array(
	has( $lists_head, '<span class="wpcpm-ui-fold__phrase">Nothing blocks the move; some rows are good to know.</span>' ),
	has( $lists_head, $deleted_sentence ),
	WPCPM_People_Move_Card::phrase( array() ),
), array( true, false, 'Nothing blocks the move; some rows are good to know.' ) );
ck( 'fix 1: the body says first that the comparison was deleted, after the steps\' lines and before the fold, and asks for no fill', array(
	substr_count( $lists_deleted, '<p class="wpcpm-ui-intro">' . $deleted_sentence . '</p>' ),
	before_in( $lists_deleted, 'Step 8, ', $deleted_sentence ),
	before_in( $lists_deleted, $deleted_sentence, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner">' ),
	has( $lists_deleted, 'Tick Fill' ),
), array( 1, true, true, false ) );
ck( 'fix 1: the lists are the same parts as with the comparison kept: the fold\'s markup, from its opening to its close, is the same', ( static function ( $html ) { return 1 === preg_match( '#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner">.*?Emails not recorded as sent.*?</details>#s', $html, $m ) ? $m[0] : ''; } )( $lists_deleted ) === ( static function ( $html ) { return 1 === preg_match( '#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner">.*?Emails not recorded as sent.*?</details>#s', $html, $m ) ? $m[0] : ''; } )( card( array( 'fill' => $fill, 'problems' => array() ) ) ), true );
WPCPM_Enrollment_Emails::$doubtful = array();
WPCPM_Certificate_Codes::$rows     = array();
ck( 'fix 1: one row waiting: the head\'s singular', $head_of( card( array() ) ) !== '' && has( $head_of( card( array() ) ), 'Nothing blocks the move; one row is good to know.' ), true );
WPCPM_Enrollment_Emails::$unsent = array();
ck( 'fix 1: none waiting: the deleted sentence is the head again, and the body holds the steps\' lines alone', array( WPCPM_People_Move_Card::phrase( array() ), has( card( array() ), '<p class="wpcpm-ui-intro">' . $deleted_sentence . '</p>' ) ), array( $deleted_sentence, false ) );
unset( $lists_kept );
// Fix 3 of the look: with the setting off and the sitting not yet set aside (a way back cut short, or the setting turned
// off outside the switch), the site reads Airtable again: the card reads as for a site on Airtable.
WPCPM_People::$on = false;
foreach ( array(
	'a way back cut short, its marker kept'  => $deleted_steps + array( 'back' => array( 'at' => 1798419120 + 32 * 86400, 'by' => 3, 'kept' => 0 ) ),
	'no way back begun'     => $deleted_steps,
) as $cut_label => $cut_record ) {
	$GLOBALS['opts'] = array( 'wpcpm_people_switch_steps' => $cut_record );
	$cut_card        = card( array() );
	ck( 'fix 3: ' . $cut_label . ', the setting off: no fill has run yet, the body says how one runs, and nothing says the comparison was deleted', array(
		WPCPM_People_Move_Card::phrase( array() ),
		has( $head_of( $cut_card ), 'No fill has run yet.' ),
		has( $cut_card, 'Tick Fill' ),
		has( $cut_card, $deleted_sentence ),
	), array( 'No fill has run yet.', true, true, false ) );
}
WPCPM_People::$on = true;
ck( 'fix 3: on again in that sitting, the card says again that the comparison was deleted', WPCPM_People_Move_Card::phrase( array() ), $deleted_sentence );
$GLOBALS['opts'] = array( 'wpcpm_people_switch_steps' => array( 'earlier' => array( array( 'at' => 1798419120 + 40 * 86400, 'by' => 3, 'back' => array(), 'steps' => $deleted_steps ) ) ) );
WPCPM_People::$on = false;
ck( 'item 5: after a way back set the sitting aside, a site with no report is before any fill again', array( WPCPM_People_Move_Card::phrase( array() ), has( card( array() ), 'Tick Fill' ) ), array( 'No fill has run yet.', true ) );
$GLOBALS['opts'] = array();

echo "\n" . ( 0 === $fail ? "ALL PASS ($checks checks)" : "$fail of $checks checks FAILED" ) . "\n";
exit( 0 === $fail ? 0 : 1 );
