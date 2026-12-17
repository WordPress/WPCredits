<?php
/**
 * Do the fixtures still describe the base, and do the settings defaults agree with them?
 *
 * Three fixtures pin the Institutions, Students and Feedback tables as the metadata API
 * reported them. They exist because a field name is just a string until Airtable sees it:
 * `create_records()` and `update_records()` send no `typecast`, so a choice or a column
 * spelled any other way is a 422 for the whole record, and nothing in the plugin can notice
 * before a program manager does. The eleven columns the Institutions module added on
 * 2026-09-02 are asserted byte for byte here, and so are the two strings that look like
 * typos and are not ('Tutor ' with its space, 'Site import key' beside it).
 *
 * The second half asks the settings to agree with the base. `student_statuses` and
 * `institution_active_stages` become Airtable formulas, and a status the base does not offer
 * is not an error there, it is a student nobody fetches. So every default is checked against
 * the choice list the fixture recorded, and every table ID against the fixture's.
 *
 * Run from the plugin root:  php bin/test-fixtures.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MONTH_IN_SECONDS', 2592000 );

$GLOBALS['opts'] = array();

function __( $s, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function absint( $v ) { return abs( (int) $v ); }
function apply_filters( $t, $v ) { return $v; }
function add_action() {} function add_filter() {}
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';

$fail = 0;
function ck( $label, $actual, $expected ) {
	global $fail;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? "ok   " : "FAIL " ) . $label . "\n";
	if ( ! $ok ) {
		echo "       expected: " . var_export( $expected, true ) . "\n";
		echo "       actual:   " . var_export( $actual, true ) . "\n";
	}
}

/**
 * A fixture, decoded, or an empty array when the file is missing or not JSON.
 *
 * An empty array rather than an exit, so a broken fixture fails every assertion that reads
 * it and the report says which file, instead of stopping at the first one.
 *
 * @param string $name Basename under bin/fixtures/.
 * @return array
 */
function fixture( $name ) {
	$path = __DIR__ . '/fixtures/' . $name;

	if ( ! is_file( $path ) ) {
		return array();
	}

	$data = json_decode( file_get_contents( $path ), true );

	return is_array( $data ) ? $data : array();
}

/**
 * Whether a list of names is unique and in byte order.
 *
 * The three fixtures sort their field lists with a plain byte comparison, so a refresh that
 * pastes the base's own order, or one that trims a trailing space and so creates a duplicate,
 * shows up as an ordering failure here rather than as a diff nobody reads.
 *
 * @param array $names The list as the fixture holds it.
 * @return bool
 */
function in_byte_order( $names ) {
	$sorted = array_values( array_unique( $names ) );
	sort( $sorted, SORT_STRING );

	return $sorted === array_values( $names );
}

/**
 * The entries of a list that a choice list does not offer.
 *
 * @param array $wanted  What the plugin names.
 * @param array $offered What the base offers.
 * @return array
 */
function not_offered( $wanted, $offered ) {
	return array_values( array_diff( (array) $wanted, (array) $offered ) );
}

/**
 * Whether a WordPress.org handle is one this repository invented rather than somebody's account.
 *
 * Nothing can tell an invented handle from a real one by asking the network, and a suite must
 * not ask, so the shape is the judge: lower-case words joined by hyphens that end in "example"
 * or in a number spelled out (`student-one`, `mentor-two`, `rio-example`), which is how every
 * handle this repository invents is written (the deep check of 1.109.1, SURFACES-8).
 *
 * @param string $handle The handle as a file spells it. Profiles ignore case, so it is lowered.
 * @return bool
 */
function synthetic_handle( $handle ) {
	$handle = strtolower( (string) $handle );

	return 1 === preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $handle )
		&& 1 === preg_match( '/(?:example|-(?:one|two|three|four|five|six|seven|eight|nine|ten))$/', $handle );
}

/**
 * The WordPress.org handles a body of text names in a spelling a walk can find.
 *
 * A profile address has its handle in the path. A suite also writes one as `@handle` inside
 * quotes or between the commas of a CSV line: a quote or a comma before the at sign, and a
 * quote, a comma or the backslash of a `\n` after the handle, which an address, a docblock tag
 * and a silenced call never have. A handle written bare has nothing around it to find it by.
 *
 * Passed over: `wp-admin`, the profiles host's own admin path that the mentor checker posts to,
 * which is not an account; `@page`, the CSS rule two suites look for in a printed document;
 * `@container`, the CSS rule the parts' sheet suite counts; and
 * a handle under three characters, which the import never looks up and which the suite proving
 * that has to write.
 *
 * @param string $body   The file's text.
 * @param bool   $at_too Whether to read the `@handle` spelling too, which only the suites write.
 * @return string[] The handles, as the file spells them.
 */
function handles_in( $body, $at_too ) {
	$handles = array();

	if ( preg_match_all( '#profiles\.wordpress\.org/([A-Za-z0-9_-]+)#i', (string) $body, $found ) ) {
		$handles = array_diff( $found[1], array( 'wp-admin' ) );
	}

	if ( $at_too && preg_match_all( '/(?<=[\'",])@([A-Za-z0-9_-]+)(?=[\'",\\\\])/', (string) $body, $found ) ) {
		$handles = array_merge( $handles, array_diff( $found[1], array( 'page', 'container' ) ) );
	}

	return array_values(
		array_filter(
			$handles,
			function ( $handle ) {
				return strlen( $handle ) >= 3;
			}
		)
	);
}

$institutions = fixture( 'institutions-table-fields.json' );
$students     = fixture( 'students-table-fields.json' );
$feedback     = fixture( 'feedback-table-fields.json' );

$inst_fields  = isset( $institutions['fields'] ) ? $institutions['fields'] : array();
$inst_choices = isset( $institutions['choices'] ) ? $institutions['choices'] : array();
$stud_fields  = isset( $students['fields'] ) ? $students['fields'] : array();
$stud_choices = isset( $students['choices'] ) ? $students['choices'] : array();
$feed_fields  = isset( $feedback['fields'] ) ? $feedback['fields'] : array();
$feed_choices = isset( $feedback['choices'] ) ? $feedback['choices'] : array();

/* ---- the institutions table --------------------------------------------- */

echo "=== Institutions ===\n";

ck( 'the fixture loaded', isset( $institutions['institutions_table'] ), true );
ck( 'and was read on a date', isset( $institutions['read'] ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $institutions['read'] ), true );
ck( 'the table has 45 fields', count( $inst_fields ), 45 );
ck( 'listed once each, in byte order', in_byte_order( $inst_fields ), true );

// The eight columns section 10 of the design spec added. Their names are the plugin's to
// write, so a rename in the grid must fail here before it fails a PATCH.
$agreement = array(
	'Agreement Status',
	'Agreement Kind',
	'Agreement Accepted On',
	'Agreement Signed On',
	'Agreement Accepted By',
	'Agreement Document',
	'Agreement Submitted On',
	'Agreement Template Version',
);

ck( 'the eight Agreement columns exist', not_offered( $agreement, $inst_fields ), array() );

ck( 'Agreement Status offers the seven document states, in order',
    isset( $inst_choices['Agreement Status'] ) ? $inst_choices['Agreement Status'] : null,
    array( 'Not started', 'Template generated', 'Awaiting review', 'Accepted', 'Returned', 'On file', 'Revoked' ) );
ck( 'Agreement Kind offers the three kinds, in order',
    isset( $inst_choices['Agreement Kind'] ) ? $inst_choices['Agreement Kind'] : null,
    array( 'Program template', 'Institution-specific', 'Legacy' ) );

// The two strings the base spells in a way that looks wrong. Pinned so a refresh that
// "fixes" them is a failure, not a cleanup.
ck( 'the stage is spelled "Not Moving Forward", capital M', in_array( 'Not Moving Forward', isset( $inst_choices['Current Stage'] ) ? $inst_choices['Current Stage'] : array(), true ), true );
ck( 'the U+2019 in "Anything else you’d like us to know?" survives', in_array( "Anything else you\xE2\x80\x99d like us to know?", $inst_fields, true ), true );
ck( 'and the leading space on the first internship choice',
    isset( $inst_choices['How do your internships or practices typically work?'][0] ) ? $inst_choices['How do your internships or practices typically work?'][0] : null,
    ' Based on required hours (e.g. 150 hours)' );

ck( 'the Countries table has 8 fields', isset( $institutions['countries_fields'] ) ? count( $institutions['countries_fields'] ) : 0, 8 );
ck( 'including the two lookups the areas\' seed reads',
    not_offered( array( 'Email (from Person of contact (Team))', 'Calendly link (from Person of contact (Team))' ), isset( $institutions['countries_fields'] ) ? $institutions['countries_fields'] : array() ),
    array() );

// The one-off seed (Institutions off Airtable, R1) reads three Institutions columns, the Team Members table
// 'Original program manager' links to, and the Tutors table. Their names are the seed's to send, so each is
// read here against what the base reported on 2026-11-11.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-seed.php';

$outreach = fixture( 'outreach-tracker-fields.json' );

ck( 'the seed\'s Institutions columns exist', not_offered( array( WPCPM_Institution_Seed::FIELD_NAME, WPCPM_Institution_Seed::FIELD_COUNTRY, WPCPM_Institution_Seed::FIELD_ORIGINAL ), $inst_fields ), array() );
ck( 'Original program manager is a link, to the Team Members table the seed reads', array( isset( $institutions['types']['Original program manager'] ) ? $institutions['types']['Original program manager'] : null, isset( $institutions['team_members_table'] ) ? $institutions['team_members_table'] : null ), array( 'multipleRecordLinks', WPCPM_Institution_Seed::TEAM_TABLE ) );
ck( 'the Team Members table has its four fields, in byte order', array( isset( $institutions['team_members_fields'] ) ? $institutions['team_members_fields'] : null, in_byte_order( isset( $institutions['team_members_fields'] ) ? $institutions['team_members_fields'] : array() ) ), array( array( 'Calendly link', 'Countries', 'Email', 'Name' ), true ) );
ck( 'the seed\'s Team Members columns exist', not_offered( array( WPCPM_Institution_Seed::TEAM_NAME, WPCPM_Institution_Seed::TEAM_EMAIL, WPCPM_Institution_Seed::TEAM_CALENDLY ), isset( $institutions['team_members_fields'] ) ? $institutions['team_members_fields'] : array() ), array() );
ck( 'the Institutions column the help desk was kept in is FreeScout now, and HelpScout is gone', array( in_array( 'FreeScout', $inst_fields, true ), in_array( 'HelpScout', $inst_fields, true ) ), array( true, false ) );
ck( 'the types read on 2026-11-11 are in the Institutions fixture', array_intersect_key( isset( $institutions['types'] ) ? $institutions['types'] : array(), array_flip( array( 'Comments', 'Follow-Up Date', 'FreeScout', 'Last Contact Date', 'Next Step', 'Notes', 'Original program manager', 'Your Email' ) ) ), array(
	'Comments'                 => 'multilineText',
	'Follow-Up Date'           => 'date',
	'FreeScout'                => 'multilineText',
	'Last Contact Date'        => 'date',
	'Next Step'                => 'singleLineText',
	'Notes'                    => 'multilineText',
	'Original program manager' => 'multipleRecordLinks',
	'Your Email'               => 'email',
) );
// The copy the site writes once it keeps the record (Institutions release 2): every column it sends is one
// the table has, since a column spelled any other way is a 422 for the whole record.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-copy.php';

ck( 'every column of the Airtable copy is a field of the Institutions fixture', not_offered( array_values( WPCPM_Institution_Copy::COLUMNS ), $inst_fields ), array() );
$copy_dates = array();

foreach ( WPCPM_Institution_Copy::DATE_KEYS as $copy_key ) {
	$copy_dates[ WPCPM_Institution_Copy::COLUMNS[ $copy_key ] ] = isset( $institutions['types'][ WPCPM_Institution_Copy::COLUMNS[ $copy_key ] ] ) ? $institutions['types'][ WPCPM_Institution_Copy::COLUMNS[ $copy_key ] ] : null;
}

ck( 'every column the copy sends as a date is a date column there, Confirmed on included', $copy_dates, array( 'Confirmed on' => 'date', 'Follow-Up Date' => 'date', 'Last Contact Date' => 'date' ) );
ck( 'every type names a field the table has', array_values( array_diff( array_keys( isset( $institutions['types'] ) ? $institutions['types'] : array() ), $inst_fields ) ), array() );
ck( 'the Outreach Tracker fixture was read on a date, and its table is the base\'s', array( isset( $outreach['read'] ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $outreach['read'] ), isset( $outreach['outreach_tracker_table'] ) ? $outreach['outreach_tracker_table'] : null ), array( true, 'tblQssm68GvGEfAEH' ) );
ck( 'its ten fields are listed once each, in byte order, and each has a type', array( count( isset( $outreach['fields'] ) ? $outreach['fields'] : array() ), in_byte_order( isset( $outreach['fields'] ) ? $outreach['fields'] : array() ), array_keys( isset( $outreach['types'] ) ? $outreach['types'] : array() ) === ( isset( $outreach['fields'] ) ? $outreach['fields'] : null ) ), array( 10, true, true ) );
ck( 'it has no contact people column: nothing there names a contact or an address', array_values( preg_grep( '/^contact|e-?mail|person/i', isset( $outreach['fields'] ) ? $outreach['fields'] : array() ) ), array( ) );
ck( 'Country there is text, and the primary column is the lead\'s name', array( isset( $outreach['types']['Country'] ) ? $outreach['types']['Country'] : null, isset( $outreach['types']['Ac'] ) ? $outreach['types']['Ac'] : null ), array( 'singleLineText', 'multilineText' ) );
ck( 'the Tutors table is the settings default, with the seed\'s three columns', array( isset( $outreach['tutors_table'] ) ? $outreach['tutors_table'] : null, isset( $outreach['tutors_fields'] ) ? $outreach['tutors_fields'] : null ), array( WPCPM_Settings::defaults()['tutors_table'], array( WPCPM_Institution_Seed::TUTOR_EMAIL, WPCPM_Institution_Seed::TUTOR_LINK, WPCPM_Institution_Seed::TUTOR_NAME ) ) );
ck( 'and types them: the link is a link', isset( $outreach['tutors_types']['Institutions Onboarding'] ) ? $outreach['tutors_types']['Institutions Onboarding'] : null, 'multipleRecordLinks' );

// The import of release 2 (Task 18) reads the Outreach Tracker and the Institutions columns the sync does not; each
// name it sends is one the base reported.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-move.php';

ck( 'the import\'s Outreach Tracker is the fixture\'s table', WPCPM_Institutions_Move::OUTREACH_TABLE, isset( $outreach['outreach_tracker_table'] ) ? $outreach['outreach_tracker_table'] : null );
ck( 'every Outreach Tracker column the import reads exists, and it reads no contact person', array( not_offered( array_values( WPCPM_Institutions_Move::OUTREACH_COLUMNS ), isset( $outreach['fields'] ) ? $outreach['fields'] : array() ), array_key_exists( 'contact_person', WPCPM_Institutions_Move::OUTREACH_COLUMNS ) ), array( array(), false ) );
ck( 'the Outreach columns are typed as the import reads them: text, a date, a checkbox', array_intersect_key( isset( $outreach['types'] ) ? $outreach['types'] : array(), array_flip( array( 'Date of last contact', 'Promoted to Institutions', 'Lead Owner' ) ) ), array( 'Date of last contact' => 'date', 'Lead Owner' => 'singleLineText', 'Promoted to Institutions' => 'checkbox' ) );
ck( 'every Institutions column the import reads exists, and Agreement Document is not among them', array( not_offered( array_values( WPCPM_Institutions_Move::INSTITUTION_COLUMNS ), $inst_fields ), in_array( 'Agreement Document', WPCPM_Institutions_Move::INSTITUTION_COLUMNS, true ) ), array( array(), false ) );

/* ---- the students table ------------------------------------------------- */

echo "\n=== Students ===\n";

ck( 'the fixture loaded', isset( $students['students_table'] ), true );
ck( 'and was read on a date', isset( $students['read'] ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $students['read'] ), true );
ck( 'the table has 33 fields', count( $stud_fields ), 33 );
ck( 'listed once each, in byte order', in_byte_order( $stud_fields ), true );

// Trailing spaces are real. Trimming the fixture would hide exactly the class of bug it
// exists to catch, so the trimmed spelling is asserted absent as well as the real one present.
ck( 'keeps the trailing space on "Tutor "', in_array( 'Tutor ', $stud_fields, true ), true );
ck( 'and does not also offer "Tutor" without it', in_array( 'Tutor', $stud_fields, true ), false );
ck( 'has the "Site import key" column the import writes', in_array( 'Site import key', $stud_fields, true ), true );

// The thirteen columns section 8.1 of the design spec has the sync request by name.
$sync_reads = array(
	'Full Name',
	'Email',
	'Status',
	'Educational Institutions',
	'Start Date',
	'End Date',
	'Mentor',
	'WP Profile',
	'Tutor ',
	'Tutors official',
	'Your field of study',
	'Accessibility needs',
	'Site import key',
);

ck( 'every column the Students-table pass reads exists', not_offered( $sync_reads, $stud_fields ), array() );

// And the sync's own map, not a copy of it: the fixture exists to catch the two drifting apart.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
$sync_student = array();
// Columns a release asks Airtable to add: created before the release, and this fixture is refreshed from the live base after.
$asked_not_read = array( 'student_requested_track' );
foreach ( WPCPM_Mentors_Sync::fields() as $key => $name ) {
	if ( 0 === strpos( $key, 'student_' ) && ! in_array( $key, $asked_not_read, true ) ) {
		$sync_student[] = $name;
	}
}
ck( 'WPCPM_Mentors_Sync::fields() names Students columns', count( $sync_student ) >= 5, true );
ck( 'and every one of them exists in the Students table', not_offered( $sync_student, $stud_fields ), array() );

$status_choices = isset( $stud_choices['Status'] ) ? $stud_choices['Status'] : array();
$study_choices  = isset( $stud_choices['Your field of study'] ) ? $stud_choices['Your field of study'] : array();

ck( 'Status offers 20 choices', count( $status_choices ), 20 );
ck( 'the status is spelled "Not moving forward", lower-case m', in_array( 'Not moving forward', $status_choices, true ), true );
// The Designer Track joins the run on 1.98.2. The Students table carries the choice as well as the
// Students Reports table does, and `student_statuses` is checked against both lists together
// further down - naming it here is what makes the Students half of that pair say so on its own.
ck( 'including the two decision 21 tracks, the Developer Track and the Designer Track',
    not_offered( array( 'Paused', 'Pending graduation', 'Developer Track', 'Designer Track' ), $status_choices ), array() );
ck( 'Your field of study offers 9 choices', count( $study_choices ), 9 );

// The row facts the design spec measured. They are quoted, not re-read, so a refresh of
// the field list must not touch them and a re-read of the rows must update all four.
$coverage = isset( $students['coverage'] ) ? $students['coverage'] : array();

ck( 'coverage: 800 rows', isset( $coverage['record_count'] ) ? $coverage['record_count'] : null, 800 );
ck( 'coverage: 797 linked to exactly one institution', isset( $coverage['linked_to_one_institution'] ) ? $coverage['linked_to_one_institution'] : null, 797 );
ck( 'coverage: none linked to several', isset( $coverage['linked_to_several_institutions'] ) ? $coverage['linked_to_several_institutions'] : null, 0 );
ck( 'coverage: Start Date on 793', isset( $coverage['with_start_date'] ) ? $coverage['with_start_date'] : null, 793 );
ck( 'coverage: the Students Reports link is empty on every row', isset( $coverage['linked_to_students_reports'] ) ? $coverage['linked_to_students_reports'] : null, 0 );

/* ---- the feedback table ------------------------------------------------- */

echo "\n=== Feedback ===\n";

ck( 'the fixture loaded', isset( $feedback['feedback_table'] ), true );
ck( 'and was read on a date', isset( $feedback['read'] ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $feedback['read'] ), true );
ck( 'the table has 64 fields', count( $feed_fields ), 64 );
ck( 'listed once each, in byte order', in_byte_order( $feed_fields ), true );

$list_field  = 'F3 - Report: my institution may list me in its semester report';
$quote_field = 'F3 - Report: my institution may quote my feedback in its semester report';

ck( 'the two report-permission columns exist', not_offered( array( $list_field, $quote_field ), $feed_fields ), array() );
ck( 'listing offers name, blog address or no, in order',
    isset( $feed_choices[ $list_field ] ) ? $feed_choices[ $list_field ] : null,
    array( 'Yes, with my name', 'Yes, by my blog address only', 'No' ) );
ck( 'quoting offers named, unnamed or no, in order',
    isset( $feed_choices[ $quote_field ] ) ? $feed_choices[ $quote_field ] : null,
    array( 'Yes, with my name', 'Yes, without my name', 'No' ) );

// The column the semester report quotes from, and the two the base spells oddly.
ck( 'the proud-of column the report quotes exists', in_array( 'F3 - One example of a contribution you are proud of', $feed_fields, true ), true );
ck( 'keeps the trailing space on the F50H follow-up', in_array( 'F50H- If yes or maybe: Which would interest you most? ', $feed_fields, true ), true );
ck( 'and the double space in the mentor-support question', in_array( 'Mentor support - What was most helpful  and what could be improved', $feed_fields, true ), true );

ck( 'Course names the nine programs', isset( $feed_choices['Course'] ) ? $feed_choices['Course'] : null, array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Designer Track', 'Translator Track', 'Foundations Track', 'Intro to Contribution', 'Institution track', 'Social Impact' ) );

/* ---- the Students Reports table ------------------------------------------ */

echo "\n=== Students Reports ===\n";

// The table the report form writes to. Its columns are the form's keys, so a name spelled any
// other way is a 422 for the whole PATCH and a student's answer that never lands.
$reports      = fixture( 'reports-table-fields.json' );
$rep_fields   = isset( $reports['fields'] ) ? (array) $reports['fields'] : array();
$rep_types    = isset( $reports['types'] ) ? (array) $reports['types'] : array();
$rep_choices  = isset( $reports['choices'] ) ? (array) $reports['choices'] : array();

ck( 'the fixture loaded', isset( $reports['table'] ) && 'tbljYkkVGbeoaWEtY' === $reports['table'], true );
ck( 'and was read on a date', isset( $reports['read'] ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $reports['read'] ), true );
ck( 'the table has 104 fields: the 52 it held, the 21 the Designer Track added, the 1 the quiet-student clock reads and the 30 the 2026-11-26 read found', count( $rep_fields ), 104 );
ck( 'listed once each, in byte order', in_byte_order( $rep_fields ), true );
ck( 'keeps the trailing space on "Company "', in_array( 'Company ', $rep_fields, true ), true );

// The twenty-one columns of the design spec of 2026-09-07, section 1. The form has to name them
// byte for byte, so they are pinned here, apart from the code that writes them.
$designer = array(
	'Practical: Duplicate & Explore WP Design Library - Reflection',
	'Practical: Duplicate & Explore WP Design Library - link',
	'Practical: Duplicate & Explore WP Design Library - image',
	'Practical: Local WordPress Environment for Design Testing - Tool used',
	'Practical: Local WordPress Environment for Design Testing - Screenshot',
	"Practical: Change Your Site\xE2\x80\x99s Global Styles - Notes",
	"Practical: Change Your Site\xE2\x80\x99s Global Styles - Before Screenshot",
	"Practical: Change Your Site\xE2\x80\x99s Global Styles - After Screenshot",
	'Practical: Style Book - Notes',
	'Practical: Style Book - Screenshot',
	'Practical: Landing Page with Layout Blocks - Note',
	'Practical: Landing Page with Layout Blocks - Screenshot',
	'Practical: Apply Custom CSS in the Site Editor - Notes',
	'Practical: Apply Custom CSS in the Site Editor - CSS',
	'Practical: Apply Custom CSS in the Site Editor - Screenshot',
	'Practical: Submit a Custom Block Pattern - Link',
	'Practical: Submit a Custom Block Pattern - Screenshot',
	'Practical: Test Your Site for Accessibility - Part 1 - Note',
	'Practical: Test Your Site for Accessibility - Part 1 - Screenshot',
	'Practical: Test Your Site for Accessibility - Part 2 - Note',
	'Practical: Test Your Site for Accessibility - Part 2 - Screenshot',
);

ck( 'the twenty-one Designer Track columns are twenty-one distinct names', count( array_unique( $designer ) ), 21 );
ck( 'and every one of them exists', not_offered( $designer, $rep_fields ), array() );

// The U+2019 is the base's. An ASCII apostrophe here would be a column Airtable does not have,
// and the failure would be silent: the API answers with the rows and without that field.
ck( 'the apostrophe in "Site\'s Global Styles" is U+2019, not an ASCII one',
    array(
        in_array( "Practical: Change Your Site\xE2\x80\x99s Global Styles - Notes", $rep_fields, true ),
        in_array( "Practical: Change Your Site's Global Styles - Notes", $rep_fields, true ),
    ),
    array( true, false ) );

// The two lower-case endings and the shortened lesson title, which look like slips and are not.
ck( 'the library lesson ends "- link" and "- image" in lower case',
    not_offered( array( 'Practical: Duplicate & Explore WP Design Library - link', 'Practical: Duplicate & Explore WP Design Library - image' ), $rep_fields ), array() );

// The types decide the control the form draws: five attachment columns become the image control,
// one single select becomes the select, and the rest are text.
ck( 'every typed field is a listed field', not_offered( array_keys( $rep_types ), $rep_fields ), array() );
ck( 'the twenty-one Designer Track columns are the typed ones', count( $rep_types ), 21 );
ck( 'ten of them are attachments, one per screenshot the form asks for', count( array_keys( $rep_types, 'multipleAttachments', true ) ), 10 );
ck( 'two are URLs', count( array_keys( $rep_types, 'url', true ) ), 2 );
ck( 'eight are long text', count( array_keys( $rep_types, 'multilineText', true ) ), 8 );
ck( 'and exactly one is a single select', array_keys( $rep_types, 'singleSelect', true ), array( 'Practical: Local WordPress Environment for Design Testing - Tool used' ) );

// The choice names are what a write has to send: no typecast goes with the PATCH, so 'MAMP'
// instead of the base's 'MAAMP' is a 422 for the whole record.
ck( 'the local-environment select offers the three tools, in the base\'s order and spelling',
    isset( $rep_choices['Practical: Local WordPress Environment for Design Testing - Tool used'] ) ? $rep_choices['Practical: Local WordPress Environment for Design Testing - Tool used'] : null,
    array( 'WordPress Studio', 'MAAMP', 'DevKinsta' ) );
ck( 'and every field with choices is a typed field', not_offered( array_keys( $rep_choices ), array_keys( $rep_types ) ), array() );

// The type of every field, which the Track Builder's seed definitions record (1.101.0).
$rep_all = isset( $reports['all_types'] ) ? (array) $reports['all_types'] : array();
ck( 'every listed field has its Airtable type in all_types, in the same order', array_keys( $rep_all ), $rep_fields );
ck( 'and all_types agrees with every typed Designer Track column', array_diff_assoc( $rep_types, $rep_all ), array() );
ck( 'read from the metadata API on a stated day', isset( $reports['all_types_read'] ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $reports['all_types_read'] ), true );

// The four Learn courses the seeds match their headings against.
foreach ( array( 297853, 322343, 402893, 403425 ) as $learn_id ) {
	$learn = fixture( 'learn-course-' . $learn_id . '.json' );
	ck( sprintf( 'the Learn course %d fixture names its course and holds the three modules the form has groups for', $learn_id ), array( isset( $learn['course_id'] ) ? $learn['course_id'] : null, array_column( isset( $learn['modules'] ) ? (array) $learn['modules'] : array(), 'title' ) ), array( $learn_id, array( 'Onboarding', 'Project', 'Wrap-up' ) ) );
}

/* ---- the fill's columns --------------------------------------------------- */

echo "\n=== The fill's columns ===\n";

// The shadow fill names every column it reads, and the columns it never reads in release 1, by
// constants of its own (plan task A13). Each is pinned byte for byte against the fixture of its
// table, so a column renamed in the base is a failure here before it is a read that asks for a
// column Airtable does not have.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-fill.php';

$fill_fixtures = array(
	'students' => $stud_fields,
	'reports'  => $rep_fields,
	'feedback' => $feed_fields,
	'mentors'  => (array) ( fixture( 'mentors-table-fields.json' )['fields'] ?? array() ),
	'lessons'  => (array) ( fixture( 'lessons-table-fields.json' )['fields'] ?? array() ),
);

foreach ( array( 'students', 'reports', 'feedback', 'mentors' ) as $fill_table ) {
	$fill_columns = isset( WPCPM_People_Fill::COLUMNS[ $fill_table ] ) ? array_values( WPCPM_People_Fill::COLUMNS[ $fill_table ] ) : array();
	ck( "the fill names $fill_table columns", count( $fill_columns ) > 0, true );
	ck( "and every one of them is in the $fill_table fixture, byte for byte", not_offered( $fill_columns, $fill_fixtures[ $fill_table ] ), array() );
	ck( 'each named once', count( array_unique( $fill_columns ) ), count( $fill_columns ) );
}

ck( 'the Students columns keep "Tutor " with its space and the base\'s "Prefered language"', array( in_array( 'Tutor ', WPCPM_People_Fill::COLUMNS['students'], true ), in_array( 'Prefered language', WPCPM_People_Fill::COLUMNS['students'], true ) ), array( true, true ) );

foreach ( WPCPM_People_Fill::HELD as $fill_table => $fill_held ) {
	ck( "every HELD column of $fill_table is in its fixture, byte for byte", not_offered( $fill_held, isset( $fill_fixtures[ $fill_table ] ) ? $fill_fixtures[ $fill_table ] : array() ), array() );
}

// The free text columns of a table: every long text and rich text column, in the fixture's order.
$fill_long = static function ( $name ) {
	$table = fixture( $name );
	$types = isset( $table['types'] ) ? (array) $table['types'] : array();

	return array_keys(
		array_filter(
			$types,
			static function ( $type ) {
				return in_array( $type, array( 'multilineText', 'richText' ), true );
			}
		)
	);
};

ck( 'HELD for Students is Accessibility needs and Notes', WPCPM_People_Fill::HELD['students'], array( 'Accessibility needs', 'Notes' ) );
ck( 'HELD for Feedback is every multilineText and richText column, in the fixture\'s order', WPCPM_People_Fill::HELD['feedback'], $fill_long( 'feedback-table-fields.json' ) );
ck( 'and the Feedback fixture has no single line text answer column besides the Name', array_keys( (array) $feedback['types'], 'singleLineText', true ), array( 'Name' ) );
ck( 'HELD for Mentors is the Notes', WPCPM_People_Fill::HELD['mentors'], array( 'Notes' ) );
ck( 'HELD for Lessons is every multilineText and richText column, in the fixture\'s order', WPCPM_People_Fill::HELD['lessons'], $fill_long( 'lessons-table-fields.json' ) );

// Feedback: the read names the address, the Course, each form's mentor and every choice, rating
// and consent answer (design 3.4), and never a free text column.
$fill_feed_types = (array) $feedback['types'];
$fill_feed_cols  = array_values( WPCPM_People_Fill::COLUMNS['feedback'] );
ck( 'no Feedback column the fill names is free text',
	array_values( array_filter( $fill_feed_cols, static function ( $name ) use ( $fill_feed_types ) { return in_array( $fill_feed_types[ $name ] ?? '', array( 'multilineText', 'richText', 'singleLineText' ), true ); } ) ),
	array() );
ck( 'and it names every choice, rating and consent column of the Feedback fixture',
	array_values( array_diff( array_keys( array_filter( $fill_feed_types, static function ( $type ) { return in_array( $type, array( 'singleSelect', 'rating', 'checkbox' ), true ); } ) ), $fill_feed_cols ) ),
	array() );
ck( 'with the address and each form\'s mentor', not_offered( array( 'Email', 'F1 - Mentor', 'F2 - Mentor', 'F3 - Mentor' ), $fill_feed_cols ), array() );
ck( 'the Mentors columns are design 3.5\'s seventeen, "Anything else" with its U+2019', array( count( WPCPM_People_Fill::COLUMNS['mentors'] ), in_array( "Anything else you\xE2\x80\x99d like us to know?", WPCPM_People_Fill::COLUMNS['mentors'], true ) ), array( 17, true ) );
ck( 'and the Mentors answer "Anything else" is read, not held', in_array( "Anything else you\xE2\x80\x99d like us to know?", WPCPM_People_Fill::HELD['mentors'], true ), false );

// The Feedback entries take the keys and the columns of the site's own forms (design 3.4, plan task
// A14b): every choice, rating and consent question of the four forms, and each form's mentor, is a
// column the fill reads, and the fill reads no other answer of those forms.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-feedback.php';

$fill_form_cols = array();
$fill_form_free = array();
foreach ( WPCPM_Student_Feedback::forms() as $fill_form ) {
	if ( isset( $fill_form['mentor'] ) ) {
		$fill_form_cols[] = $fill_form['mentor'];
	}
	foreach ( $fill_form['fields'] as $fill_name => $fill_spec ) {
		if ( in_array( $fill_spec['type'], array( 'rating', 'select', 'checkbox' ), true ) ) {
			$fill_form_cols[] = $fill_name;
		} else {
			$fill_form_free[] = $fill_name;
		}
	}
}
$fill_named_forms = array_values( array_filter( WPCPM_People_Fill::COLUMNS['feedback'], static function ( $field ) { return 1 === preg_match( '/^f[1-4]_/', $field ); }, ARRAY_FILTER_USE_KEY ) );
ck( 'every choice, rating and consent question of the four forms, and each form\'s mentor, is a Feedback column the fill names', not_offered( $fill_form_cols, $fill_feed_cols ), array() );
ck( 'and the fill names no other answer of the four forms', array_values( array_diff( $fill_named_forms, $fill_form_cols ) ), array() );
ck( 'every free text question of the four forms is HELD, and none is named', array( not_offered( $fill_form_free, WPCPM_People_Fill::HELD['feedback'] ), array_values( array_intersect( $fill_form_free, $fill_feed_cols ) ) ), array( array(), array() ) );
ck( 'the 50-hour and the older forms\' answers the fill names are choices and ratings', array_values( array_unique( array_map( static function ( $name ) use ( $fill_feed_types ) { return $fill_feed_types[ $name ] ?? ''; }, array_values( array_filter( WPCPM_People_Fill::COLUMNS['feedback'], static function ( $field ) { return 1 === preg_match( '/^(f50h|older)_/', $field ); }, ARRAY_FILTER_USE_KEY ) ) ) ) ), array( 'singleSelect', 'rating' ) );

// The allowed choices of the 50-hour and the older forms' selects (section 11 of the plan, the review of
// A14b): the fixture's own choices in its order, without the labels that stand for values typed into a
// select by mistake ("Address <n>", "Free text answer <n>", item 7).
$fill_typed   = static function ( $choice ) {
	return 1 === preg_match( '/^(Address|Free text answer) \d+$/', (string) $choice );
};
$fill_other   = ( new ReflectionClass( 'WPCPM_People_Fill' ) )->hasConstant( 'OTHER_CHOICES' ) ? ( new ReflectionClassConstant( 'WPCPM_People_Fill', 'OTHER_CHOICES' ) )->getValue() : array();
$fill_choices = (array) ( $feedback['choices'] ?? array() );
$fill_selects = array_values( array_filter( WPCPM_People_Fill::COLUMNS['feedback'], static function ( $field ) { return 1 === preg_match( '/^(f50h|older)_/', $field ); }, ARRAY_FILTER_USE_KEY ) );
$fill_selects = array_values( array_filter( $fill_selects, static function ( $name ) use ( $fill_feed_types ) { return 'singleSelect' === ( $fill_feed_types[ $name ] ?? '' ); } ) );
ck( 'the fill holds an allowed list for each select of the 50-hour and the older forms, and no other', array_keys( $fill_other ), $fill_selects );
$fill_want = array();
foreach ( $fill_selects as $fill_name ) {
	$fill_want[ $fill_name ] = array_values( array_filter( (array) ( $fill_choices[ $fill_name ] ?? array() ), static function ( $c ) use ( $fill_typed ) { return ! $fill_typed( $c ); } ) );
}
ck( 'each is the fixture\'s choices in its order, the typed labels left out', $fill_other, $fill_want );
ck( 'and no typed label is among them', array_values( array_filter( array_merge( array(), ...array_values( $fill_other ?: array( array() ) ) ), $fill_typed ) ), array() );
ck( 'the fixture marks three typed values, in "Interaction with mentor post-website" and the two F3 "How likely" questions', array_keys( array_filter( $fill_choices, static function ( $list ) use ( $fill_typed ) { return ! empty( array_filter( (array) $list, $fill_typed ) ); } ) ), array( 'Interaction with mentor post-website', 'F3 - How likely are you to recommend WP Credits to another student?', 'F3 - How likely are you to keep contributing to WordPress?' ) );
foreach ( WPCPM_Student_Feedback::forms() as $fill_form ) {
	foreach ( $fill_form['fields'] as $fill_name => $fill_spec ) {
		if ( 'select' === $fill_spec['type'] && ! empty( array_filter( $fill_spec['choices'], $fill_typed ) ) ) {
			ck( "a form's own choices hold no typed label: $fill_name", false, true );
		}
	}
}

// Mentors: Active and Inactive rows become mentor records (decision 13); the only free text answer the
// fill reads is "Anything else" (section 11, item 27).
$fill_ment_types = (array) ( fixture( 'mentors-table-fields.json' )['types'] ?? array() );
ck( 'the Mentors Status offers Active and Inactive, the two that make a mentor record', array_values( array_intersect( array( 'Active', 'Inactive' ), (array) ( fixture( 'mentors-table-fields.json' )['choices']['Status'] ?? array() ) ) ), array( 'Active', 'Inactive' ) );
ck( 'and the only long text Mentors column the fill names is "Anything else"', array_values( array_filter( WPCPM_People_Fill::COLUMNS['mentors'], static function ( $name ) use ( $fill_ment_types ) { return in_array( $fill_ment_types[ $name ] ?? '', array( 'multilineText', 'richText' ), true ); } ) ), array( "Anything else you\xE2\x80\x99d like us to know?" ) );

$fill_code_named = array();
foreach ( WPCPM_People_Fill::COLUMNS as $fill_columns ) {
	foreach ( $fill_columns as $fill_column ) {
		if ( 0 === stripos( $fill_column, WPCPM_People_Fill::CODE_PREFIX ) ) {
			$fill_code_named[] = $fill_column;
		}
	}
}

ck( 'no column of COLUMNS starts with CODE_PREFIX, in any case', $fill_code_named, array() );
ck( 'the reports fixture has exactly three columns that do, in the two spellings', count( array_filter( $rep_fields, static function ( $name ) { return 0 === stripos( $name, WPCPM_People_Fill::CODE_PREFIX ); } ) ), 3 );

/* ---- the settings defaults agree with the base -------------------------- */

echo "\n=== The settings defaults name what the base offers ===\n";

$defaults = WPCPM_Settings::defaults();
$stages   = isset( $inst_choices['Current Stage'] ) ? $inst_choices['Current Stage'] : array();

// A status the base does not offer is not an error in a formula, it is a student nobody
// fetches. So the lists are checked entry by entry, and the report names the stray.
//
// **Against both Status columns.** `student_statuses` becomes a formula over the *Students
// Reports* table (`WPCPM_Students_Sync` and `WPCPM_CLI` build it from `report_status`), not over
// the Students table this file used to check it against alone. The two tables carry the same
// vocabulary and the Students fixture is the fuller record of it; the reports fixture adds the
// choices a later read named on the column the formula actually filters. A typo is in neither
// list and still fails here.
$report_status_choices = isset( $reports['status_choices_confirmed'] ) ? (array) $reports['status_choices_confirmed'] : array();
$offered_statuses      = array_merge( $status_choices, $report_status_choices );

ck( 'every student_statuses entry is a Status choice one of the two fixtures names', not_offered( $defaults['student_statuses'], $offered_statuses ), array() );
ck( 'the Designer Track is one the Students Reports table itself offers', in_array( 'Designer Track', $report_status_choices, true ), true );
ck( 'every past_statuses entry is a Students Status choice', not_offered( $defaults['past_statuses'], $status_choices ), array() );
ck( 'the two lists do not overlap', array_values( array_intersect( $defaults['student_statuses'], $defaults['past_statuses'] ) ), array() );
ck( 'institution_new_stage is a Current Stage choice', in_array( $defaults['institution_new_stage'], $stages, true ), true );
ck( 'every institution_active_stages entry is a Current Stage choice', not_offered( $defaults['institution_active_stages'], $stages ), array() );
ck( 'and the new stage is one of the active ones', in_array( $defaults['institution_new_stage'], $defaults['institution_active_stages'], true ), true );

// The table IDs. The fixtures were read from these tables, so a default pointing anywhere
// else would be checked against the wrong schema.
ck( 'countries_table is the fixture\'s', $defaults['countries_table'], isset( $institutions['countries_table'] ) ? $institutions['countries_table'] : null );
ck( 'institutions_table is the fixture\'s', $defaults['institutions_table'], isset( $institutions['institutions_table'] ) ? $institutions['institutions_table'] : null );
ck( 'students_table is the fixture\'s', $defaults['students_table'], isset( $students['students_table'] ) ? $students['students_table'] : null );
ck( 'feedback_table is the fixture\'s', $defaults['feedback_table'], isset( $feedback['feedback_table'] ) ? $feedback['feedback_table'] : null );

/* ---- the mentors table ---------------------------------------------------- */

echo "\n=== Mentors table ===\n";

$mentors      = fixture( 'mentors-table-fields.json' );
$ment_fields  = isset( $mentors['fields'] ) ? (array) $mentors['fields'] : array();
$ment_choices = isset( $mentors['choices'] ) ? (array) $mentors['choices'] : array();

ck( 'the fixture loaded', isset( $mentors['mentors_table'] ) && 'tblJmEYgBWYxVuzUw' === $mentors['mentors_table'], true );
ck( 'the table has 32 fields', count( $ment_fields ), 32 );
ck( 'listed once each, in byte order', in_byte_order( $ment_fields ), true );
// The two sponsorship columns the mentors sync reads for the Sponsor Dashboard. The base's
// Sponsor Company Name link stays in the fixture, as it stays in the base, but nothing reads it
// since the sponsor record moved onto the site (1.111.0).
ck( 'the two sponsorship columns and the expertise column exist',
	not_offered( array( 'Sponsored', 'Wants to be in the looking for sponsors list', 'Contribution Area - Expertise' ), $ment_fields ), array() );
ck( 'Sponsored and the wants-a-sponsor flag are Yes or No',
	array( isset( $ment_choices['Sponsored'] ) ? $ment_choices['Sponsored'] : array(), isset( $ment_choices['Wants to be in the looking for sponsors list'] ) ? $ment_choices['Wants to be in the looking for sponsors list'] : array() ),
	array( array( 'Yes', 'No' ), array( 'Yes', 'No' ) ) );
ck( 'Active is a Status the base offers', in_array( 'Active', isset( $ment_choices['Status'] ) ? $ment_choices['Status'] : array(), true ), true );
ck( 'the U+2019 in the free-text question survives', in_array( "Anything else you\xE2\x80\x99d like us to know?", $ment_fields, true ), true );

// One 'Status' choice in the base is a real institution's name, so bin/anonymize-fixtures.php
// replaced it with a placeholder here. The comment has to say so: it is the sentence whoever
// refreshes this file acts on, and a refresh that skips the script puts the name back.
$students_comment = (string) ( isset( $students['_comment'] ) ? $students['_comment'] : '' );

ck( 'the Students fixture says its institution-named choice is a placeholder, and names the script', array(
	false !== strpos( $students_comment, 'bin/anonymize-fixtures.php' ),
	false !== strpos( $students_comment, 'Institution 84' ),
	in_array( 'Institution 84', isset( $stud_choices['Status'] ) ? $stud_choices['Status'] : array(), true ),
), array( true, true, true ) );

/* ---- the institutions seed carries no real record ------------------------- */

echo "\n=== The institutions seed is synthetic ===\n";

// bin/ never ships in the zip, but it is published on the public GitHub mirror, and this
// fixture is a dump of the live base: it published 300 live record IDs and 104 real
// organization names beside the stage the program had filed each of them under, three of them
// people who had typed their own name into the public application form (deep check of
// 7 September 2026, findings FSUIT-5 and FSUIT-13). bin/anonymize-fixtures.php replaces all of
// it; this section is what makes a raw dump fail here instead of reaching the mirror. Only
// counts are printed, never the offending value, because a failure means the file holds the
// real thing.
$seed      = fixture( 'institutions-index-seed.json' );
$seed_rows = isset( $seed['institutions'] ) ? (array) $seed['institutions'] : array();
$seed_lands = isset( $seed['countries'] ) ? (array) $seed['countries'] : array();

$off_id   = 0;
$off_name = 0;
$off_city = 0;
$off_site = 0;

foreach ( $seed_rows as $row ) {
	if ( 1 !== preg_match( '/^recSEED0[0-9]{9}$/', (string) $row['id'] ) ) {
		++$off_id;
	}

	foreach ( (array) $row['country'] as $link ) {
		if ( 1 !== preg_match( '/^recSEED0[0-9]{9}$/', (string) $link ) ) {
			++$off_id;
		}
	}

	if ( 1 !== preg_match( '/^(TEST - )?Institution [0-9]+$/', trim( (string) $row['name'] ) ) ) {
		++$off_name;
	}

	if ( '' !== trim( (string) $row['city'] ) && 1 !== preg_match( '/^City [0-9]+$/', trim( (string) $row['city'] ) ) ) {
		++$off_city;
	}

	if ( '' !== trim( (string) $row['website'] ) && 1 !== preg_match( '#^https://institution-[0-9]+\.example/$#', trim( (string) $row['website'] ) ) ) {
		++$off_site;
	}
}

foreach ( $seed_lands as $land ) {
	if ( 1 !== preg_match( '/^recSEED0[0-9]{9}$/', (string) $land['id'] ) ) {
		++$off_id;
	}
}

ck( 'the seed loaded', array( count( $seed_rows ) > 0, count( $seed_lands ) > 0 ), array( true, true ) );
ck( 'every record ID is a seed number, not a record in the base (run bin/anonymize-fixtures.php)', $off_id, 0 );
ck( 'every institution is "Institution N", so no row names an organization or a person', $off_name, 0 );
ck( 'every city is "City N" or empty', $off_city, 0 );
ck( 'every website is a reserved .example address', $off_site, 0 );

// The TEST record is found by its label, so the label has to survive anonymizing.
$labeled = 0;
foreach ( $seed_rows as $row ) {
	if ( 0 === strpos( (string) $row['name'], 'TEST' ) ) {
		++$labeled;
	}
}
ck( 'exactly one row is still labeled TEST, which is how the agreement suite finds it', $labeled, 1 );

// And nothing else under bin/ names a record either: five suites had a live ID typed into them
// by hand. "Real-looking" is the test bin/anonymize-fixtures.php uses and states its reasons
// for: every placeholder this repository invents is upper case, and the three mixed-case ones
// read as a word plus a run. A hit under bin/ is fixed by running that script, not by editing the
// suite, so that the seed and the suites keep one mapping between them. The script rewrites bin/
// and nothing else, so a hit under docs/ or includes/ or in the readme is edited by hand, and the
// two labels below say so rather than send a reader to a script that finishes clean and leaves
// the file failing (the deep check of 1.109.1, TESTS-DOCS-11).
//
// The shipped source and the readme are read too, as the refused-name walk below reads them: a
// docblock quoted a live ID as its example of a linked-record cell and shipped it in the zip,
// which is a wider publication than the mirror, while this walk read bin/ and docs/ alone (the
// deep check of 1.109.1, SURFACES-6).
$real = array();

$id_files = array( dirname( __DIR__ ) . '/readme.txt' );

foreach ( array( __DIR__, dirname( __DIR__ ) . '/docs', dirname( __DIR__ ) . '/includes' ) as $tree ) {
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $tree, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		if ( $file->isFile() ) {
			$id_files[] = $file->getPathname();
		}
	}
}

foreach ( $id_files as $path ) {
	$file = new SplFileInfo( $path );
	if ( ! preg_match_all( '/\brec[A-Za-z0-9]{14}\b/', (string) file_get_contents( $path ), $found ) ) {
		continue;
	}

	foreach ( $found[0] as $id ) {
		$body = substr( $id, 3 );

		if ( 1 === preg_match( '/^SEED0[0-9]{9}$/', $body ) || 1 !== preg_match( '/[a-z]/', $body ) ) {
			continue;
		}

		if ( 1 === preg_match( '/(.)\1{3}/', $body ) || 1 === preg_match( '/[0-9]{5}/', $body ) ) {
			continue;
		}

		$real[ substr( $path, strlen( dirname( __DIR__ ) ) + 1 ) ] = true;
	}
}

ck( 'no file under bin/, docs/ or includes/ and not the readme holds a record ID that reads as Airtable\'s (under bin/, run bin/anonymize-fixtures.php; anywhere else, edit it by hand)', array_keys( $real ), array() );

// The record IDs were not the only thing published. Suites used real people as sample display
// names, three of them with a WordPress.org profile address or a personal domain beside the
// name, which identifies somebody on its own, and both the suites and the specs named real
// organizations.
//
// bin/refused-strings.php holds the decision, as `sha1()` hashes and never as the strings, so
// that this walk and the sweep can be self-contained without the list itself becoming the
// publication it exists to prevent. No file is skipped now: the walk reads the whole of bin/
// and the whole of docs/, and it reads bin/refused-strings.php like any other file.
//
// The failure names the file and never the value, so a red suite is not a leak either.
require_once __DIR__ . '/refused-strings.php';

$refused = wpcpm_refused_all();
$shapes  = 0;

foreach ( array_keys( $refused ) as $hash ) {
	if ( 1 === preg_match( '/^[0-9a-f]{40}$/', $hash ) ) {
		++$shapes;
	}
}

ck( 'the refused list records what it refuses as a hash, never as the string', array( $shapes, count( $refused ) >= 20 ), array( count( $refused ), true ) );

// The walk is worth nothing if the tokenizer finds nothing, and a tokenizer that returned an
// empty array would make the assertion below pass on a tree full of names. So it is asked first
// for something it must find, against a list of one hash this check makes up: a two-word name
// inside a quoted array value, wrapped in exactly the punctuation a suite wraps one in.
$probe = wpcpm_refused_found(
	"\tarray( 'name' => 'Ada Example', 'id' => 1 ),\n",
	array( sha1( 'Ada Example' ) => 'found it' )
);
ck( 'and the walk really does cut a line into the candidates it hashes', $probe, array( 'Ada Example' => 'found it' ) );

$named = array();

// The shipped source and the readme too: a refused string in a comment ships in the zip, which
// is a wider publication than the mirror (the fix wave's re-review, 8 September 2026).
$refused_files = array( dirname( __DIR__ ) . '/readme.txt' );

foreach ( array( __DIR__, dirname( __DIR__ ) . '/docs', dirname( __DIR__ ) . '/includes' ) as $tree ) {
	if ( ! is_dir( $tree ) ) {
		continue;
	}

	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $tree, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		if ( $file->isFile() ) {
			$refused_files[] = $file->getPathname();
		}
	}
}

foreach ( $refused_files as $path ) {
	if ( is_file( $path ) && wpcpm_refused_found( (string) file_get_contents( $path ) ) ) {
		$named[ substr( $path, strlen( dirname( __DIR__ ) ) + 1 ) ] = true;
	}
}

ck( 'no file under bin/, docs/ or includes/ and not the readme carries a refused name, handle, profile address or organization (under bin/, run bin/anonymize-fixtures.php; anywhere else, edit it by hand)', array_keys( $named ), array() );

// WordPress.org handles. Six of the eight handles that suites, a docblock and the readme used as
// examples were real accounts (the deep check of 1.109.1, SURFACES-8), and the refused list could
// not see them: it holds what somebody judged real, and nobody had judged these. So a handle is
// judged by its shape, by `synthetic_handle()`, and never by asking the network. Profile
// addresses are read in every tree the walk above reads, and `@handle` values under bin/ alone,
// since only the suites write them. A handle written bare, as a formula's needle or a card's
// username, has nothing around it to find it by: that is this walk's known limit, and the reason
// a handle is replaced in every spelling and not only where this walk looks. The failure names
// the file, never the handle.
//
// No handle is exempt by name, the maintainer's own included, and none needs to be (the final
// fix wave, item 10): the readme names the maintainer's account on its Contributors line, a
// spelling this walk does not read, and no file writes it as a profile address or an @handle.
// An exemption would write a real handle into this file to allow nothing; one that is ever
// needed goes here, with its reason, the way bin/refused-strings.php records why the
// maintainer's name is not on its list.
$not_synthetic = array();

foreach ( $refused_files as $path ) {
	if ( ! is_file( $path ) ) {
		continue;
	}

	foreach ( handles_in( (string) file_get_contents( $path ), 0 === strpos( $path, __DIR__ . '/' ) ) as $handle ) {
		if ( ! synthetic_handle( $handle ) ) {
			$not_synthetic[ substr( $path, strlen( dirname( __DIR__ ) ) + 1 ) ] = true;
		}
	}
}

ck( 'no file names a WordPress.org handle that is not synthetic, in a profile address anywhere or as an @handle under bin/ (rename it by hand, as student-one or mentor-two: bin/anonymize-fixtures.php does not touch handles)', array_keys( $not_synthetic ), array() );

// And the walk's two halves, so a pattern that found nothing or a shape rule that let everything
// through cannot pass it on a tree full of real handles. The sample is synthetic on purpose: this
// file is one the walk reads.
ck( 'the walk finds a handle in a profile address, in quotes and in a CSV line, and passes over what is not one',
	handles_in( '\'https://profiles.wordpress.org/student-one/\', \'@mentor-two\', "A,@student-two\n", \'x@example.test\', \'https://profiles.wordpress.org/wp-admin/admin-ajax.php\', \'@page\', \'@an\'', true ),
	array( 'student-one', 'mentor-two', 'student-two' ) );
ck( 'the shape takes the invented handles and refuses the rest', array(
	synthetic_handle( 'student-one' ),
	synthetic_handle( 'Mentor-Two' ),
	synthetic_handle( 'rio-example' ),
	synthetic_handle( 'someone' ),
	synthetic_handle( 'some-one1' ),
	synthetic_handle( 'one' ),
), array( true, true, true, false, false, false ) );

// Every fixture, not the seed alone: the sweep rewrote a choice list in
// students-table-fields.json too, and a refresh of one file on its own must not put a real
// address back on the mirror with nothing to notice it. The refused-name walk above already
// reads bin/fixtures/ as part of bin/. Every file at any depth, a folder of fixtures such as
// guides/ among them, each named by its path under bin/fixtures/.
/**
 * The files under a folder, at any depth, that hold an address of any kind.
 *
 * @param string $root The folder.
 * @return string[] Each file's path under the folder, in byte order.
 */
function fixtures_with_address( $root ) {
	$found = array();

	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		if ( $file->isFile() && preg_match( '/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', (string) file_get_contents( $file->getPathname() ) ) ) {
			$found[] = substr( $file->getPathname(), strlen( rtrim( $root, '/' ) ) + 1 );
		}
	}

	sort( $found, SORT_STRING );

	return $found;
}

// A bare at-sign with a domain ("your username followed by @chat.example.test") names no one, so it is no
// address: the pattern asks for a local part, as the public repository's guard does, and is the one
// bin/test-handbook.php uses.
ck( 'no fixture holds an address, in a folder of fixtures too', fixtures_with_address( __DIR__ . '/fixtures' ), array() );

// The walk's rule, on a folder this run makes and removes, whatever the checks answer.
$address_probe = sys_get_temp_dir() . '/wpcpm-test-fixtures-addresses-' . getmypid();

/**
 * Remove a folder and everything in it.
 *
 * @param string $dir The folder.
 */
function fixtures_probe_remove( $dir ) {
	if ( ! is_dir( $dir ) ) {
		return;
	}

	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $file ) {
		$file->isDir() ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
	}

	rmdir( $dir );
}

fixtures_probe_remove( $address_probe );
register_shutdown_function( 'fixtures_probe_remove', $address_probe );
mkdir( $address_probe . '/empty', 0700, true );
ck( 'a folder with no file holds no address', fixtures_with_address( $address_probe . '/empty' ), array() );
mkdir( $address_probe . '/tree/one/two', 0700, true );
file_put_contents( $address_probe . '/tree/one/two/deep.json', '{"email": "ada@example.org"}' );
file_put_contents( $address_probe . '/tree/one/bare.json', '{"help": "your username followed by @chat.example.test"}' );
ck( 'a file two folders deep holding an address is found, named by its path under the folder', fixtures_with_address( $address_probe . '/tree' ), array( 'one/two/deep.json' ) );
unlink( $address_probe . '/tree/one/two/deep.json' );
ck( 'and an at-sign with a domain and no local part is not found', fixtures_with_address( $address_probe . '/tree' ), array() );
fixtures_probe_remove( $address_probe );

// Learn names the account that wrote each module of a course, as `teacherId` beside a `teacher`
// name field, and the Designer course's structure was captured whole and quoted whole in its
// plan: a real person's WordPress.org user ID, three times in each, that no suite reads (the deep
// check of 1.109.1, TESTS-DOCS-12). A capture keeps the keys the client reads, so a recapture
// that brings the teacher back fails here, under the trees the record-ID walk reads.
$with_teacher = array();

foreach ( $id_files as $path ) {
	if ( preg_match( '/"teacher(?:Id)?"\s*:/', (string) file_get_contents( $path ) ) ) {
		$with_teacher[] = substr( $path, strlen( dirname( __DIR__ ) ) + 1 );
	}
}

ck( 'no file under bin/, docs/ or includes/ and not the readme keeps a Learn course\'s teacher, by name or by account (trim the capture to the keys the client reads)', $with_teacher, array() );
ck( 'and it says what it is, and how to make it again', array(
	false !== strpos( (string) $seed['_comment'], 'synthetic' ),
	false !== strpos( (string) $seed['_comment'], 'bin/anonymize-fixtures.php' ),
	false !== strpos( (string) $seed['_comment'], 'no real record' ),
), array( true, true, true ) );

ck( 'without the privacy tools the held fields stay out of every read', WPCPM_People_Fill::held_on(), false );
foreach ( WPCPM_People_Fill::TABLES as $table => $setting ) {
	ck( 'without the privacy tools no held column is requested from ' . $table, array_values( array_intersect( WPCPM_People_Fill::read_fields( $table ), WPCPM_People_Fill::HELD[ $table ] ) ), array() );
}
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-privacy.php';
ck( 'loading the privacy tools enables held fields', WPCPM_People_Fill::held_on(), true );
foreach ( WPCPM_People_Fill::TABLES as $table => $setting ) {
	$extra = 'students' === $table ? array( 'Accessibility needs' ) : ( 'feedback' === $table ? WPCPM_People_Fill::HELD['feedback'] : array() );
	$fields = WPCPM_People_Fill::read_fields( $table );
	ck( 'with the privacy tools the permitted held columns are requested from ' . $table, array_values( array_intersect( $fields, WPCPM_People_Fill::HELD[ $table ] ) ), $extra );
	ck( 'every requested column exists in ' . $table, not_offered( $fields, $fill_fixtures[ $table ] ), array() );
	ck( 'every requested column is unique in ' . $table, count( $fields ), count( array_unique( $fields ) ) );
}

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
