<?php
/**
 * The per-institution roster index: the envelope, the writer, and the sweep.
 *
 * `WPCPM_Roster_Index` is the only thing between the students sync and what an
 * institution reads about its students, so what it must never hold is asserted here as
 * firmly as what it holds: a row handed over with an accessibility disclosure loses it on
 * the way in, an envelope written by another version is discarded rather than read, every
 * write goes down with autoload off, and the uninstall sweep finds every prefixed option
 * through `$wpdb` with the underscores escaped, plus the two named ones by name.
 *
 * The `hours` key is pinned here as a string and never as a number: the live column is
 * fractional for some students, so a row that arrived as 6.2 has to read back as "6.2", and a
 * row that arrived as 0 has to read back as "0" rather than as the "" a student nobody has
 * logged for gets.
 *
 * Run from the plugin root:  php bin/test-roster-index.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opts']     = array();
$GLOBALS['autoload'] = array();
$GLOBALS['queries']  = array();

function __( $s, $d = null ) { return $s; }
function apply_filters( $t, $v ) { return $v; }
function add_action() {} function add_filter() {}
function wp_json_encode( $v ) { return json_encode( $v ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; $GLOBALS['autoload'][] = $a; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }

/**
 * Just enough `$wpdb` for the sweep's one query, with real LIKE semantics.
 *
 * `esc_like()` escapes `_` and `%`, and `get_col()` honors the escapes: an unescaped
 * `wpcpm_roster_%` would also match `wpcpm-roster-…`, since `_` is a one-character
 * wildcard, and a sweep that deleted by an unescaped prefix would take a neighbor's
 * option with it. The decoy below exists to catch exactly that.
 */
class WPCPM_Fake_WPDB {
	public $options = 'wp_options';
	public function esc_like( $s ) { return addcslashes( (string) $s, '_%\\' ); }
	public function prepare( $sql, ...$args ) { return array( 'sql' => $sql, 'args' => $args ); }
	public function get_col( $query ) {
		$GLOBALS['queries'][] = $query;

		$pattern = (string) ( $query['args'][0] ?? '' );
		$regex   = '';

		for ( $i = 0, $n = strlen( $pattern ); $i < $n; $i++ ) {
			$c = $pattern[ $i ];

			if ( '\\' === $c && $i + 1 < $n ) {
				$regex .= preg_quote( $pattern[ ++$i ], '/' );
			} elseif ( '%' === $c ) {
				$regex .= '.*';
			} elseif ( '_' === $c ) {
				$regex .= '.';
			} else {
				$regex .= preg_quote( $c, '/' );
			}
		}

		return array_values( array_filter( array_keys( $GLOBALS['opts'] ), static function ( $name ) use ( $regex ) {
			return (bool) preg_match( '/^' . $regex . '$/', (string) $name );
		} ) );
	}
}
$GLOBALS['wpdb'] = new WPCPM_Fake_WPDB();

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

// The record-ID check the Mentors sync aliases lives on the Airtable client now.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';

// A Students row key is tested by `WPCPM_People_Keys` when it is loaded, and by the same
// pattern written into the index when it is not (the suites that load the index alone). The
// suite runs both ways: loaded by default, and once more at the end without it, in a child
// run given `--without-keys`.
$without_keys = in_array( '--without-keys', isset( $argv ) ? (array) $argv : array(), true );
if ( ! $without_keys ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
}
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php';

$fail  = 0;
$total = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $total;
	++$total;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? "ok   " : "FAIL " ) . $label . "\n";
	if ( ! $ok ) {
		echo "       expected: " . var_export( $expected, true ) . "\n";
		echo "       actual:   " . var_export( $actual, true ) . "\n";
	}
}

$inst_a = 'recINSTAAA0000001';
$inst_b = 'recINSTBBB0000001';
$empty  = array( 'v' => WPCPM_Roster_Index::VERSION, 'read' => 0, 'rows' => array() );

/**
 * A row as the sync hands it over, with two keys the index must drop.
 *
 * @param string $record_id Students record ID.
 * @param string $email     Address.
 * @param array  $extra     Overrides.
 * @return array
 */
function row( $record_id, $email, array $extra = array() ) {
	return array_merge(
		array(
			'record_id'      => $record_id,
			'name'           => ' Ada Example ',
			'email'          => $email,
			'email_key'      => strtolower( trim( $email ) ),
			'status'         => 'In Sensei',
			'institution'    => 'recINSTAAA0000001',
			'start'          => '2026-02-16',
			'end'            => '2026-06-30',
			'has_mentor'     => 1,
			'username'       => 'adaexample',
			'field_of_study' => 'Technology & Engineering',
			'tutor'          => 'Tutor Example',
			// A float, as Airtable sends a Number column, and a fractional one: the index
			// stores what it is given as a string and must not round it on the way past.
			'hours'          => 135.5,
			'import_key'     => 'batch-1:1',
			'reports'        => array( 'recREPORT00000001', 'not-a-record', 'recREPORT00000001' ),
			'user_id'        => '42',
			// What the Students table also carries and the index must never hold.
			'accessibility'  => 'Screen reader user',
			'notes'          => 'Free text a manager typed',
		),
		$extra
	);
}

echo "=== The envelope ===\n";

ck( 'an institution never written reads as the empty shape', WPCPM_Roster_Index::read( $inst_a ), $empty );
ck( 'and has no rows', WPCPM_Roster_Index::rows( $inst_a ), array() );
ck( 'a string that is not a record ID reads as the empty shape too', WPCPM_Roster_Index::read( 'krakow' ), $empty );
ck( 'the unlinked list starts empty', WPCPM_Roster_Index::unlinked(), array() );
ck( 'and so do the counts, in their own shape',
	WPCPM_Roster_Index::counts(),
	array( 'v' => WPCPM_Roster_Index::VERSION, 'read' => 0, 'institutions' => array(), 'reconciliation' => array() ) );
ck( 'the option name is the prefix and the record', WPCPM_Roster_Index::option_name( $inst_a ), 'wpcpm_roster_' . $inst_a );

echo "\n=== Another version's envelope is discarded ===\n";

// Any version but this one, so a bump does not turn this assertion red and invite somebody to
// edit the number rather than think about what the bump means. A stored roster written under a
// different shape is thrown away and the next sync writes it again, which is the whole point:
// the keys a row carries changed, and half-shaped rows would render as missing data.
$GLOBALS['opts'][ 'wpcpm_roster_' . $inst_a ] = array( 'v' => WPCPM_Roster_Index::VERSION + 1, 'read' => 5, 'rows' => array( 'recSTUDENT0000001' => array( 'record_id' => 'recSTUDENT0000001' ) ) );

ck( 'a roster written by another version reads as empty', WPCPM_Roster_Index::read( $inst_a ), $empty );

// Version 3 is the shape this index had before `hours` joined `KEYS`, so its rows carry no
// such key. Read rather than discarded, every student on the roster would show an empty hours
// cell until the next sync finished - and an empty hours cell reads as "has done nothing",
// which is a different and worse sentence than "not read yet".
$GLOBALS['opts'][ 'wpcpm_roster_' . $inst_a ] = array( 'v' => 3, 'read' => 5, 'rows' => array( 'recSTUDENT0000001' => array( 'record_id' => 'recSTUDENT0000001', 'name' => 'Ada Example' ) ) );

ck( 'a roster written before hours joined the row is discarded too', WPCPM_Roster_Index::read( $inst_a ), $empty );

$GLOBALS['opts'][ 'wpcpm_roster_' . $inst_a ] = 'garbage';

ck( 'and so does a value that is not an array', WPCPM_Roster_Index::read( $inst_a ), $empty );

$GLOBALS['opts'][ WPCPM_Roster_Index::OPT_COUNTS ] = array( 'v' => 0, 'read' => 5, 'institutions' => array( $inst_a => array() ) );

ck( 'counts from another version are discarded', WPCPM_Roster_Index::counts()['institutions'], array() );

$GLOBALS['opts'][ WPCPM_Roster_Index::OPT_UNLINKED ] = array( 'v' => WPCPM_Roster_Index::VERSION, 'read' => 5, 'rows' => array( 'recSTUDENT0000009' => array( 'record_id' => 'recSTUDENT0000009' ) ) );

ck( 'this version\'s unlinked rows read back',
	array_keys( WPCPM_Roster_Index::unlinked() ), array( 'recSTUDENT0000009' ) );

echo "\n=== write_all() writes every option ===\n";

$GLOBALS['opts']     = array();
$GLOBALS['autoload'] = array();

// Counts name every institution that has rows, which is how `finish()` builds them, and
// how the next run learns which rosters it has to empty.
$counts = array(
	$inst_a => array( '2026-H1' => array( 'signed_up' => 2, 'graduated' => 0, 'pending' => 0, 'active' => 2, 'withdrawn' => 0, 'not_started' => 0, 'other' => 0 ) ),
	$inst_b => array( '2026-H1' => array( 'signed_up' => 1, 'graduated' => 0, 'pending' => 0, 'active' => 1, 'withdrawn' => 0, 'not_started' => 0, 'other' => 0 ) ),
);
$recon  = array( 'students_without_reports' => array( 'Graduate' => 6 ), 'no_institution' => 1 );

WPCPM_Roster_Index::write_all(
	array(
		$inst_a  => array(
			// Keyed by anything on the way in; keyed by record ID on the way out.
			0 => row( 'recSTUDENT0000001', 'Ada@Example.test' ),
			1 => row( 'recSTUDENT0000002', 'bo@example.test', array( 'email_key' => '', 'has_mentor' => 0, 'user_id' => 0, 'reports' => array() ) ),
			2 => row( 'bogus', 'nobody@example.test' ),
		),
		$inst_b  => array( row( 'recSTUDENT0000003', 'cy@example.test', array( 'institution' => $inst_b ) ) ),
		'krakow' => array( row( 'recSTUDENT0000004', 'di@example.test' ) ),
	),
	array( row( 'recSTUDENT0000005', 'ed@example.test', array( 'institution' => '' ) ) ),
	$counts,
	$recon,
	1700000000
);

$a = get_option( 'wpcpm_roster_' . $inst_a );

ck( 'institution A got its option', is_array( $a ), true );
ck( 'stamped with the version and the read time', array( $a['v'], $a['read'] ), array( WPCPM_Roster_Index::VERSION, 1700000000 ) );
ck( 'rows keyed by Students record ID, the bogus one dropped',
	array_keys( $a['rows'] ), array( 'recSTUDENT0000001', 'recSTUDENT0000002' ) );

$row = $a['rows']['recSTUDENT0000001'];

ck( 'a row holds exactly the index keys, in order', array_keys( $row ), WPCPM_Roster_Index::KEYS );
ck( 'the accessibility disclosure did not make it in', isset( $row['accessibility'] ), false );
ck( 'nor the free text', isset( $row['notes'] ), false );
ck( 'and the disclosure is nowhere in the option at all',
	false !== strpos( wp_json_encode( $a ), 'Screen reader' ), false );
ck( 'the name is trimmed', $row['name'], 'Ada Example' );
ck( 'has_mentor is a boolean', $row['has_mentor'], true );
ck( 'user_id is an integer', $row['user_id'], 42 );
ck( 'reports keeps only record IDs, once each', $row['reports'], array( 'recREPORT00000001' ) );

// **Hours are a string, and every digit of it survives.** The column is fractional on the live
// base (6.2, 135.5); an `intval()` or an `(int)` cast anywhere on this path would store 135
// and rewrite half an hour of somebody's term out of the record.
ck( 'a fractional hours value is stored whole, as a string', $row['hours'], '135.5' );
// It sits with the other three Students Reports columns rather than on the end of the list,
// because that is what it is: a value the reports row lends, not a Students column.
ck( 'and its key is beside the other lent columns',
	array_slice( WPCPM_Roster_Index::KEYS, (int) array_search( 'mentor_name', WPCPM_Roster_Index::KEYS, true ), 4 ),
	array( 'mentor_name', 'team', 'website', 'hours' ) );
ck( 'the email key is lowercased', $row['email_key'], 'ada@example.test' );
ck( 'a row sent without an email key gets one from its address',
	$a['rows']['recSTUDENT0000002']['email_key'], 'bo@example.test' );
ck( 'and its falsy values keep their types',
	array( $a['rows']['recSTUDENT0000002']['has_mentor'], $a['rows']['recSTUDENT0000002']['user_id'], $a['rows']['recSTUDENT0000002']['reports'] ),
	array( false, 0, array() ) );

ck( 'institution B got its option', array_keys( WPCPM_Roster_Index::rows( $inst_b ) ), array( 'recSTUDENT0000003' ) );
ck( 'a key that is not a record ID is not an option', isset( $GLOBALS['opts']['wpcpm_roster_krakow'] ), false );
ck( 'the unlinked rows are written', array_keys( WPCPM_Roster_Index::unlinked() ), array( 'recSTUDENT0000005' ) );
ck( 'with the same read time', get_option( WPCPM_Roster_Index::OPT_UNLINKED )['read'], 1700000000 );
ck( 'the counts are written whole',
	WPCPM_Roster_Index::counts(),
	array( 'v' => WPCPM_Roster_Index::VERSION, 'read' => 1700000000, 'institutions' => $counts, 'reconciliation' => $recon ) );
ck( 'four options, every one with autoload off',
	array( count( $GLOBALS['autoload'] ), array_values( array_unique( $GLOBALS['autoload'] ) ) ),
	array( 4, array( false ) ) );

// **A logged zero and an unfilled cell are different facts and must not clean to one value.**
// The first is a student who has done nothing yet, the second a student nobody has logged for,
// and the roster prints "0 of 150" for one and "Not recorded" for the other.
WPCPM_Roster_Index::insert( $inst_a, row( 'recSTUDENT0000030', 'zero@example.test', array( 'hours' => 0 ) ) );
WPCPM_Roster_Index::insert( $inst_a, row( 'recSTUDENT0000031', 'none@example.test', array( 'hours' => null ) ) );

ck( 'a logged zero cleans to "0"', WPCPM_Roster_Index::rows( $inst_a )['recSTUDENT0000030']['hours'], '0' );
ck( 'and a row with no hours at all cleans to ""', WPCPM_Roster_Index::rows( $inst_a )['recSTUDENT0000031']['hours'], '' );
// Padding is trimmed like every other scalar here, so a cell somebody typed a space into joins
// the numbers rather than becoming a value nothing can parse.
WPCPM_Roster_Index::insert( $inst_a, row( 'recSTUDENT0000032', 'pad@example.test', array( 'hours' => ' 6.2 ' ) ) );

ck( 'and padding around a value is trimmed off', WPCPM_Roster_Index::rows( $inst_a )['recSTUDENT0000032']['hours'], '6.2' );

echo "\n=== An institution that lost every row is emptied, not left stale ===\n";

// The three hours rows above were inserted a moment ago, which is years after a run dated
// 1700000100 read the table, so that run would keep them (the `touched` section below is
// about exactly that). This run is dated after the inserts, so the sweep is what is tested.
$second_read = time() + 5;

WPCPM_Roster_Index::write_all(
	array( $inst_a => array( row( 'recSTUDENT0000001', 'ada@example.test' ) ) ),
	array(),
	array( $inst_a => array() ),
	array(),
	$second_read
);

ck( 'B, known from last run\'s counts, is rewritten empty',
	WPCPM_Roster_Index::read( $inst_b ), array( 'v' => WPCPM_Roster_Index::VERSION, 'read' => $second_read, 'rows' => array() ) );
ck( 'A keeps its row', array_keys( WPCPM_Roster_Index::rows( $inst_a ) ), array( 'recSTUDENT0000001' ) );
ck( 'the unlinked list is now empty', WPCPM_Roster_Index::unlinked(), array() );

echo "\n=== insert() ===\n";

$before = get_option( 'wpcpm_roster_' . $inst_a )['read'];

WPCPM_Roster_Index::insert( $inst_a, row( 'recSTUDENT0000006', 'fi@example.test', array( 'user_id' => 7 ) ) );

ck( 'a new row is added', array_keys( WPCPM_Roster_Index::rows( $inst_a ) ), array( 'recSTUDENT0000001', 'recSTUDENT0000006' ) );
ck( 'the read time is kept, because the rest of the roster is still that old',
	get_option( 'wpcpm_roster_' . $inst_a )['read'], $before );
ck( 'the inserted row is cleaned like any other',
	array( array_keys( WPCPM_Roster_Index::rows( $inst_a )['recSTUDENT0000006'] ) === WPCPM_Roster_Index::KEYS, WPCPM_Roster_Index::rows( $inst_a )['recSTUDENT0000006']['user_id'] ),
	array( true, 7 ) );

WPCPM_Roster_Index::insert( $inst_a, row( 'recSTUDENT0000006', 'fi@example.test', array( 'status' => 'Graduate' ) ) );

ck( 'the same record again replaces rather than duplicates',
	array( count( WPCPM_Roster_Index::rows( $inst_a ) ), WPCPM_Roster_Index::rows( $inst_a )['recSTUDENT0000006']['status'] ),
	array( 2, 'Graduate' ) );

$snapshot = $GLOBALS['opts'];

WPCPM_Roster_Index::insert( 'krakow', row( 'recSTUDENT0000007', 'gu@example.test' ) );
WPCPM_Roster_Index::insert( $inst_a, row( 'bogus', 'hu@example.test' ) );

ck( 'a bad institution or a bad record ID writes nothing', $GLOBALS['opts'], $snapshot );

WPCPM_Roster_Index::insert( $inst_b, row( 'recSTUDENT0000008', 'ia@example.test', array( 'institution' => $inst_b ) ) );

ck( 'inserting into an emptied roster works and keeps its read time',
	array( array_keys( WPCPM_Roster_Index::rows( $inst_b ) ), WPCPM_Roster_Index::read( $inst_b )['read'] ),
	array( array( 'recSTUDENT0000008' ), $second_read ) );

$GLOBALS['opts'] = array();

WPCPM_Roster_Index::insert( 'recINSTCCC0000001', row( 'recSTUDENT0000009', 'jo@example.test' ) );

ck( 'inserting where nothing was written yet creates the envelope with no read time',
	WPCPM_Roster_Index::read( 'recINSTCCC0000001' )['read'], 0 );
ck( 'and registers the institution in the counts, with no participation to report yet',
	WPCPM_Roster_Index::counts()['institutions'], array( 'recINSTCCC0000001' => array() ) );

echo "\n=== touched: what was written here since the read survives the sync's rewrite ===\n";

// The students run reads the Students table minutes before it finishes, and a graduate press
// or an import slice that lands in between has already changed Airtable and the roster. The
// run's copy of that row is the older of the two, and used to win.
$GLOBALS['opts'] = array();
$first_read      = 1700000000;
$rec_1           = 'recSTUDENT0000001';
$rec_2           = 'recSTUDENT0000002';
$rec_3           = 'recSTUDENT0000003';

WPCPM_Roster_Index::write_all(
	array( $inst_a => array( row( $rec_1, 'ada@example.test' ), row( $rec_2, 'bo@example.test', array( 'touched' => 1700000001 ) ) ) ),
	array(),
	array( $inst_a => array( '2026-H1' => array() ) ),
	array(),
	$first_read
);

ck( 'the sync\'s own rows carry no stamp', WPCPM_Roster_Index::rows( $inst_a )[ $rec_1 ]['touched'], 0 );
ck( 'even when the caller handed one over: the sync\'s copy is not a write made here', WPCPM_Roster_Index::rows( $inst_a )[ $rec_2 ]['touched'], 0 );

$now = time();

ck( 'update() stamps the row it changed with the time of the write',
	array( WPCPM_Roster_Index::update( $inst_a, $rec_1, array( 'status' => 'Graduate' ) ), WPCPM_Roster_Index::rows( $inst_a )[ $rec_1 ]['touched'] >= $now ),
	array( true, true ) );
ck( 'and leaves the row it did not change unstamped', WPCPM_Roster_Index::rows( $inst_a )[ $rec_2 ]['touched'], 0 );
ck( 'a caller cannot date the stamp itself: that is not a change', WPCPM_Roster_Index::update( $inst_a, $rec_2, array( 'touched' => 5 ) ), false );
ck( 'nor smuggle a date in beside a real change',
	array( WPCPM_Roster_Index::update( $inst_a, $rec_2, array( 'end' => '2026-07-01', 'touched' => 5 ) ), WPCPM_Roster_Index::rows( $inst_a )[ $rec_2 ]['touched'] >= $now ),
	array( true, true ) );

WPCPM_Roster_Index::insert( $inst_b, row( $rec_3, 'cy@example.test', array( 'institution' => $inst_b, 'touched' => 5 ) ) );

ck( 'insert() stamps the row whatever the caller sent under the key', WPCPM_Roster_Index::rows( $inst_b )[ $rec_3 ]['touched'] >= $now, true );

// A run that began a second before those writes: its copy of the first row still says In
// Sensei, its copy of the second has last term's end date, and it found no rows for B at all.
WPCPM_Roster_Index::write_all(
	array( $inst_a => array( row( $rec_1, 'ada@example.test' ), row( $rec_2, 'bo@example.test' ) ) ),
	array(),
	array( $inst_a => array( '2026-H1' => array() ) ),
	array(),
	$now - 1
);

ck( 'a row edited since the run began keeps the edit over the run\'s copy', WPCPM_Roster_Index::rows( $inst_a )[ $rec_1 ]['status'], 'Graduate' );
ck( 'and keeps its stamp, so the run after this one can tell as well', WPCPM_Roster_Index::rows( $inst_a )[ $rec_1 ]['touched'] >= $now, true );
ck( 'the second edited row too', WPCPM_Roster_Index::rows( $inst_a )[ $rec_2 ]['end'], '2026-07-01' );
ck( 'a row inserted on a roster the run would have emptied stays on it', array_keys( WPCPM_Roster_Index::rows( $inst_b ) ), array( $rec_3 ) );
ck( 'and that institution stays in the counts, with nothing to report', WPCPM_Roster_Index::counts()['institutions'][ $inst_b ], array() );
ck( 'the read time is the run\'s, because the rest of the roster is the run\'s', WPCPM_Roster_Index::read( $inst_a )['read'], $now - 1 );

// A row edited in the same second the run began is kept as well: the run read the table
// some minutes after it began, so the edit was after the read whichever way the second fell.
$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $inst_a ) ]['rows'][ $rec_2 ]['touched'] = $now;
WPCPM_Roster_Index::write_all(
	array( $inst_a => array( row( $rec_1, 'ada@example.test' ), row( $rec_2, 'bo@example.test' ) ) ),
	array(),
	array( $inst_a => array( '2026-H1' => array() ) ),
	array(),
	$now
);
ck( 'a row stamped in the very second the run began is kept', WPCPM_Roster_Index::rows( $inst_a )[ $rec_2 ]['end'], '2026-07-01' );

// The run after that began after the edits, read the table with them in it, and its copy wins.
WPCPM_Roster_Index::write_all(
	array( $inst_a => array( row( $rec_1, 'ada@example.test', array( 'status' => 'Graduate' ) ), row( $rec_2, 'bo@example.test' ) ) ),
	array(),
	array( $inst_a => array( '2026-H1' => array() ) ),
	array(),
	$now + 5
);

ck( 'a run that read the table after the edits replaces the kept rows with its own copies, which carry no stamp',
	array( WPCPM_Roster_Index::rows( $inst_a )[ $rec_1 ]['touched'], WPCPM_Roster_Index::rows( $inst_a )[ $rec_2 ]['touched'] ), array( 0, 0 ) );
ck( 'and say what the table says', array( WPCPM_Roster_Index::rows( $inst_a )[ $rec_1 ]['status'], WPCPM_Roster_Index::rows( $inst_a )[ $rec_2 ]['end'] ), array( 'Graduate', '2026-06-30' ) );
ck( 'the roster the run found no rows for is emptied now', WPCPM_Roster_Index::rows( $inst_b ), array() );
ck( 'and leaves the counts', array_keys( WPCPM_Roster_Index::counts()['institutions'] ), array( $inst_a ) );

// A row stored before the key existed has no `touched` at all, and reads as never written here.
unset( $GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $inst_a ) ]['rows'][ $rec_1 ]['touched'] );
$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $inst_a ) ]['rows'][ $rec_1 ]['status'] = 'Paused';
WPCPM_Roster_Index::write_all(
	array( $inst_a => array( row( $rec_1, 'ada@example.test', array( 'status' => 'Graduate' ) ) ) ),
	array(),
	array( $inst_a => array() ),
	array(),
	$now + 6
);
ck( 'a stored row from before the key existed is replaced like an unstamped one', WPCPM_Roster_Index::rows( $inst_a )[ $rec_1 ]['status'], 'Graduate' );
ck( 'rubbish under the key cleans to 0', WPCPM_Roster_Index::rows( $inst_a )[ $rec_1 ]['touched'], 0 );

echo "\n=== touched, on the rows that name no institution too (1.123.95) ===\n";

// The status a finished Feedback form 3 sets is put on the student's roster row at once, the unlinked rows included
// (`update_unlinked()`). A students run that read the table before that write must not put the old status back.
$GLOBALS['opts'] = array();
$rec_u           = 'recSTUDENT0000009';
$rec_v           = 'recSTUDENT0000010';
$un_row          = static function ( $record, $email, array $extra = array() ) { return row( $record, $email, array_merge( array( 'institution' => '' ), $extra ) ); };

WPCPM_Roster_Index::write_all( array(), array( $un_row( $rec_u, 'una@example.test' ), $un_row( $rec_v, 'val@example.test', array( 'touched' => 1700000001 ) ) ), array(), array(), $first_read );
ck( 'the sync\'s own unlinked rows carry no stamp, whatever the caller sent', array( WPCPM_Roster_Index::unlinked()[ $rec_u ]['touched'], WPCPM_Roster_Index::unlinked()[ $rec_v ]['touched'] ), array( 0, 0 ) );

$now_u = time();
ck( 'update_unlinked() writes a status on an unlinked row and stamps it', array(
	WPCPM_Roster_Index::update_unlinked( $rec_u, array( 'status' => 'Pending graduation' ) ),
	WPCPM_Roster_Index::unlinked()[ $rec_u ]['status'],
	WPCPM_Roster_Index::unlinked()[ $rec_u ]['touched'] >= $now_u,
	WPCPM_Roster_Index::update_unlinked( 'recNOSUCHROW00001', array( 'status' => 'Pending graduation' ) ),
	WPCPM_Roster_Index::update_unlinked( $rec_u, array( 'institution' => $inst_a ) ),
), array( true, 'Pending graduation', true, false, false ) );

WPCPM_Roster_Index::write_all( array(), array( $un_row( $rec_u, 'una@example.test' ), $un_row( $rec_v, 'val@example.test' ) ), array(), array(), $now_u - 1 );
ck( 'I5 unlinked_in_flight: a run that began before the write keeps the unlinked row as written here', array(
	WPCPM_Roster_Index::unlinked()[ $rec_u ]['status'],
	WPCPM_Roster_Index::unlinked()[ $rec_u ]['touched'] >= $now_u,
	WPCPM_Roster_Index::unlinked()[ $rec_v ]['status'],
), array( 'Pending graduation', true, 'In Sensei' ) );

WPCPM_Roster_Index::write_all( array(), array( $un_row( $rec_u, 'una@example.test' ) ), array(), array(), $now_u + 5 );
ck( 'and the run after it, which read the table after the write, replaces it with its own copy', array(
	WPCPM_Roster_Index::unlinked()[ $rec_u ]['status'],
	WPCPM_Roster_Index::unlinked()[ $rec_u ]['touched'],
	array_keys( WPCPM_Roster_Index::unlinked() ),
), array( 'In Sensei', 0, array( $rec_u ) ) );

// N6: a run that read the row linked to an institution now puts it on that roster: a touched copy left in the unlinked
// list would list the student twice, so it is not kept.
WPCPM_Roster_Index::update_unlinked( $rec_u, array( 'status' => 'Pending graduation' ) );
WPCPM_Roster_Index::write_all( array( $inst_a => array( row( $rec_u, 'una@example.test' ) ) ), array(), array( $inst_a => array() ), array(), time() - 1 );
ck( 'N6 moved_row: a touched unlinked row the run put on a roster is not kept in the unlinked list', array(
	array_keys( WPCPM_Roster_Index::unlinked() ),
	array_keys( WPCPM_Roster_Index::rows( $inst_a ) ),
), array( array(), array( $rec_u ) ) );

// The same rule on an institution's roster, for the status write (it was there before this release).
WPCPM_Roster_Index::write_all( array( $inst_a => array( row( $rec_1, 'ada@example.test' ) ) ), array(), array( $inst_a => array() ), array(), $first_read );
WPCPM_Roster_Index::update( $inst_a, $rec_1, array( 'status' => 'Pending graduation' ) );
WPCPM_Roster_Index::write_all( array( $inst_a => array( row( $rec_1, 'ada@example.test' ) ) ), array(), array( $inst_a => array() ), array(), $now_u - 1 );
ck( 'I5 institution_in_flight: and on an institution\'s roster a run that began before the write keeps it too', WPCPM_Roster_Index::rows( $inst_a )[ $rec_1 ]['status'], 'Pending graduation' );

echo "\n=== delete_all() sweeps by prefix and by name ===\n";

$GLOBALS['opts'] = array(
	'wpcpm_roster_' . $inst_a               => array( 'v' => 1 ),
	'wpcpm_roster_' . $inst_b               => array( 'v' => 1 ),
	WPCPM_Roster_Index::OPT_UNLINKED     => array( 'v' => 1 ),
	WPCPM_Roster_Index::OPT_COUNTS       => array( 'v' => 1 ),
	// A neighbor an unescaped LIKE would match, since `_` matches any one character.
	'wpcpm-roster-' . $inst_a               => 'decoy',
	'wpcpm_settings'                        => array( 'api_token' => 'keep' ),
	'wpcpm_students_state'                  => array( 'phase' => 'reports' ),
);
$GLOBALS['queries'] = array();

WPCPM_Roster_Index::delete_all();

ck( 'every prefixed option is gone, and both named ones',
	array_keys( $GLOBALS['opts'] ),
	array( 'wpcpm-roster-' . $inst_a, 'wpcpm_settings', 'wpcpm_students_state' ) );
ck( 'the names came through one prepared LIKE query', count( $GLOBALS['queries'] ), 1 );
ck( 'with the prefix escaped', $GLOBALS['queries'][0]['args'][0], 'wpcpm\\_roster\\_%' );
ck( 'against the options table', false !== strpos( $GLOBALS['queries'][0]['sql'], 'wp_options' ), true );

echo "\n=== is_waiting(): either signal is a mentor (WPCredits#222) ===\n";

ck( 'the predicate is the index\'s, so groups() and the Administrators count read one rule', method_exists( 'WPCPM_Roster_Index', 'is_waiting' ), true );
ck( 'neither a mentor nor a report record is waiting', WPCPM_Roster_Index::is_waiting( array( 'has_mentor' => false, 'reports' => array() ) ), true );
ck( 'a mentor on the Students row is not, though the join found no report', WPCPM_Roster_Index::is_waiting( array( 'has_mentor' => true, 'reports' => array() ) ), false );
ck( 'a joined report record is not, though the Students row names no mentor', WPCPM_Roster_Index::is_waiting( array( 'has_mentor' => false, 'reports' => array( 'recR000000000001' ) ) ), false );
ck( 'a row from before the key existed falls back to the report alone', WPCPM_Roster_Index::is_waiting( array( 'reports' => array() ) ), true );

echo "\n=== A site key for a student: enr and 14, beside a rec key (A12b) ===\n";

// A Students row's key is `rec` and 14 (Airtable's) or `enr` and 14 (the site's own, from
// release 2). An institution's key is still Airtable's alone. A value is trimmed before it is
// tested, as `is_record_id()` trims it, so a padded rec key answers exactly as it did before.
ck( 'this run ' . ( $without_keys ? 'has no WPCPM_People_Keys (the fallback)' : 'has WPCPM_People_Keys loaded' ), class_exists( 'WPCPM_People_Keys', false ), ! $without_keys );
$roster_code = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php' );
ck( 'the fallback is the keys class\'s own enrollment pattern, written once', substr_count( $roster_code, "'/^(rec|enr)[A-Za-z0-9]{14}\\z/'" ), 1 );
if ( ! $without_keys ) {
	ck( 'and that is WPCPM_People_Keys::ENROLLMENT_PATTERN', false !== strpos( $roster_code, "'" . WPCPM_People_Keys::ENROLLMENT_PATTERN . "'" ), true );
}

$errors = array();
set_error_handler(
	static function ( $no, $str ) use ( &$errors ) {
		$errors[] = $str;
		return true;
	}
);

$GLOBALS['opts'] = array();
$enr_1           = 'enrSTUDENTA000001';
$enr_2           = 'enrSTUDENTB000001';
$enr_3           = 'enrSTUDENTC000001';
$enr_r           = 'enrREPORTA0000001';
$enr_inst        = 'enrSCHOOLA0000001';
$rec_w           = 'recSTUDENT0000020';
$malformed       = array( 'enrSTUDENTA00001', 'mntSTUDENTA000001', 'ENRSTUDENTA000001', 'enrSTUDENTA00000!', "enrSTUDENTA000001x" );
$sa              = static function ( $record, array $extra = array() ) use ( $inst_a ) {
	return row( $record, 'student-a@example.test', array_merge( array( 'name' => 'Student A', 'institution' => $inst_a ), $extra ) );
};

$roster_rows = array( $sa( $enr_1 ), $sa( $rec_1 ) );
foreach ( $malformed as $bad ) {
	$roster_rows[] = $sa( $bad );
}

WPCPM_Roster_Index::write_all(
	array(
		$inst_a   => $roster_rows,
		$enr_inst => array( $sa( $enr_3, array( 'institution' => $enr_inst ) ) ),
	),
	array( $sa( $enr_2, array( 'institution' => '' ) ), $sa( $rec_w, array( 'institution' => '' ) ), $sa( 'enrSTUDENTB00001', array( 'institution' => '' ) ) ),
	array( $inst_a => array() ),
	array(),
	1700000000
);

ck( 'write_all() keeps a row keyed enr and 14 beside a rec row (through clean_rows())', array_keys( WPCPM_Roster_Index::rows( $inst_a ) ), array( $enr_1, $rec_1 ) );
ck( 'and drops a malformed key as before: 13 characters, a mentor key, a capital prefix, a stray character, 15 characters', count( WPCPM_Roster_Index::rows( $inst_a ) ), 2 );
ck( 'write_all() keeps an enr row on the rows that name no institution too', array_keys( WPCPM_Roster_Index::unlinked() ), array( $enr_2, $rec_w ) );
ck( 'an enr institution is still refused: no option is written for it', isset( $GLOBALS['opts'][ 'wpcpm_roster_' . $enr_inst ] ), false );
ck( 'and reads as the empty shape', WPCPM_Roster_Index::read( $enr_inst ), $empty );
ck( 'and unlinked_for() answers nothing for it', WPCPM_Roster_Index::unlinked_for( $enr_inst ), array() );

// clean(): the report record IDs a row carries, by the same test.
WPCPM_Roster_Index::insert(
	$inst_a,
	$sa( $enr_3, array( 'reports' => array( $enr_r, 'recREPORT00000001', ' recREPORT00000002 ', "recREPORT00000003\n", 'enrREPORTA000000', 12345, array( 'x' ), null, true, $enr_r ) ) )
);
ck( 'insert() keeps a row keyed enr and 14', array_keys( WPCPM_Roster_Index::rows( $inst_a ) ), array( $enr_1, $rec_1, $enr_3 ) );
ck( 'clean() keeps an enr report ID beside rec ones, padded rec ones trimmed as before, the rest dropped, once each',
	WPCPM_Roster_Index::rows( $inst_a )[ $enr_3 ]['reports'],
	array( $enr_r, 'recREPORT00000001', 'recREPORT00000002', 'recREPORT00000003' ) );

WPCPM_Roster_Index::insert( $inst_a, $sa( ' recSTUDENT0000040 ' ) );
WPCPM_Roster_Index::insert( $inst_a, $sa( "recSTUDENT0000041\n" ) );
WPCPM_Roster_Index::insert( $inst_a, $sa( " enrSTUDENTD000001\n" ) );
ck( 'insert() takes a padded rec key, and a padded enr key, under the trimmed key, as before',
	array_slice( array_keys( WPCPM_Roster_Index::rows( $inst_a ) ), 3 ),
	array( 'recSTUDENT0000040', 'recSTUDENT0000041', 'enrSTUDENTD000001' ) );

$snapshot = $GLOBALS['opts'];
foreach ( $malformed as $bad ) {
	WPCPM_Roster_Index::insert( $inst_a, $sa( $bad ) );
}
WPCPM_Roster_Index::insert( $enr_inst, $sa( $enr_2, array( 'institution' => $enr_inst ) ) );
WPCPM_Roster_Index::insert( ' ' . $enr_inst, $sa( $enr_2 ) );
ck( 'insert() writes nothing for a malformed key, or into an enr institution', $GLOBALS['opts'], $snapshot );

ck( 'update() changes an enr row', array( WPCPM_Roster_Index::update( $inst_a, $enr_1, array( 'status' => 'Graduate' ) ), WPCPM_Roster_Index::rows( $inst_a )[ $enr_1 ]['status'] ), array( true, 'Graduate' ) );
ck( 'update() takes a padded enr key and a padded rec key, as before', array(
	WPCPM_Roster_Index::update( $inst_a, " $enr_1\n", array( 'end' => '2026-07-01' ) ),
	WPCPM_Roster_Index::update( $inst_a, " $rec_1\n", array( 'end' => '2026-07-02' ) ),
	WPCPM_Roster_Index::rows( $inst_a )[ $enr_1 ]['end'],
	WPCPM_Roster_Index::rows( $inst_a )[ $rec_1 ]['end'],
), array( true, true, '2026-07-01', '2026-07-02' ) );
ck( 'update() refuses a malformed key, a key that is not a string, an enr institution, and a row it does not hold', array(
	WPCPM_Roster_Index::update( $inst_a, 'enrSTUDENTA00001', array( 'status' => 'Paused' ) ),
	WPCPM_Roster_Index::update( $inst_a, 'mntSTUDENTA000001', array( 'status' => 'Paused' ) ),
	WPCPM_Roster_Index::update( $inst_a, 12345678901234567, array( 'status' => 'Paused' ) ),
	WPCPM_Roster_Index::update( $enr_inst, $enr_1, array( 'status' => 'Paused' ) ),
	WPCPM_Roster_Index::update( $inst_a, 'enrSTUDENTZ000001', array( 'status' => 'Paused' ) ),
	WPCPM_Roster_Index::rows( $inst_a )[ $enr_1 ]['status'],
), array( false, false, false, false, false, 'Graduate' ) );

ck( 'update_unlinked() changes an enr row', array( WPCPM_Roster_Index::update_unlinked( $enr_2, array( 'status' => 'Pending graduation' ) ), WPCPM_Roster_Index::unlinked()[ $enr_2 ]['status'] ), array( true, 'Pending graduation' ) );
ck( 'update_unlinked() takes a padded enr key and a padded rec key, as before', array(
	WPCPM_Roster_Index::update_unlinked( " $enr_2\n", array( 'end' => '2026-07-01' ) ),
	WPCPM_Roster_Index::update_unlinked( " $rec_w\n", array( 'end' => '2026-07-02' ) ),
), array( true, true ) );
ck( 'update_unlinked() refuses a malformed key and a key that is not a string', array(
	WPCPM_Roster_Index::update_unlinked( 'enrSTUDENTB00001', array( 'status' => 'Paused' ) ),
	WPCPM_Roster_Index::update_unlinked( 'mntSTUDENTB000001', array( 'status' => 'Paused' ) ),
	WPCPM_Roster_Index::update_unlinked( 12345678901234567, array( 'status' => 'Paused' ) ),
	WPCPM_Roster_Index::unlinked()[ $enr_2 ]['status'],
), array( false, false, false, 'Pending graduation' ) );

// write_all() holds no Students key test of its own (plan 11, item 2): an enr row reaches it
// through clean_rows() above, and a touched enr row is kept by keep_touched(), as a rec row is.
WPCPM_Roster_Index::write_all( array( $inst_a => array( $sa( $rec_1 ) ) ), array(), array( $inst_a => array() ), array(), time() - 1 );
ck( 'write_all() keeps an enr row written here since the run began, as it keeps a rec one',
	array_keys( WPCPM_Roster_Index::rows( $inst_a ) ),
	array( $rec_1, $enr_1, $enr_3, 'recSTUDENT0000040', 'recSTUDENT0000041', 'enrSTUDENTD000001' ) );

// unlinked_for(): a student the sync placed from the reports side, whose report record ID is
// the site's own key. Stand-ins for the accounts it walks: only the names it reads.
if ( ! class_exists( 'WP_User', false ) ) {
	class WP_User {
		public $ID;
		public $display_name;
		public $user_email;
		public function __construct( $id, $name, $email ) {
			$this->ID           = $id;
			$this->display_name = $name;
			$this->user_email   = $email;
		}
		public function exists() { return $this->ID > 0; }
	}
}
if ( ! class_exists( 'WPCPM_Students_Sync', false ) ) {
	class WPCPM_Students_Sync {
		const META_PROGRAM     = 'wpcpm_student_program';
		const META_MENTOR      = 'wpcpm_student_mentor';
		const META_INSTITUTION = 'wpcpm_student_institution';
	}
}
$GLOBALS['umeta'] = array();
$GLOBALS['users'] = array();
function get_user_meta( $id, $key, $single = false ) { return isset( $GLOBALS['umeta'][ $id ][ $key ] ) ? $GLOBALS['umeta'][ $id ][ $key ] : ''; }
function get_users( $args ) {
	return array_values( array_filter( $GLOBALS['users'], static function ( $user ) use ( $args ) {
		return strtolower( (string) get_user_meta( $user->ID, $args['meta_key'], true ) ) === strtolower( (string) $args['meta_value'] );
	} ) );
}
foreach ( array( 7 => array( 'Student A', $enr_1 ), 8 => array( 'Student B', 'recREPORT00000009' ), 9 => array( 'Student C', 'enrREPORTA000000' ), 10 => array( 'Student D', " recREPORT00000010\n" ) ) as $id => $user ) {
	$GLOBALS['users'][]  = new WP_User( $id, $user[0], 'student-' . $id . '@example.test' );
	$GLOBALS['umeta'][ $id ] = array(
		WPCPM_Students_Sync::META_INSTITUTION => $inst_a,
		WPCPM_Students_Sync::META_PROGRAM     => array( 'institution_source' => 'reports', 'record_id' => $user[1], 'name' => $user[0] ),
	);
}
$found = WPCPM_Roster_Index::unlinked_for( $inst_a );
ck( 'unlinked_for() leaves out an enrollment made on this site, keeps a rec report ID, drops a malformed one, and trims a padded one as before', array(
	isset( $found[7] ),
	$found[8]['reports'],
	$found[9]['reports'],
	$found[10]['reports'],
), array( false, array( 'recREPORT00000009' ), array(), array( 'recREPORT00000010' ) ) );
WPCPM_Roster_Index::insert( $inst_a, row( 'recREPORT00000009', 'student-8@example.test', array( 'institution' => $inst_a ) ) );
ck( 'unlinked_for() leaves out one whose own row is on the roster, under the key its account holds', array_keys( WPCPM_Roster_Index::unlinked_for( $inst_a ) ), array( 9, 10 ) );
ck( 'and its rows carry no Students record ID, as before', array_values( array_unique( array_column( $found, 'record_id' ) ) ), array( '' ) );

// The roster's own row is why the student is left out here, not the key's first letters: a roster whose write was lost
// must not leave a student of the school on no list.
$roster_kept = get_option( WPCPM_Roster_Index::option_name( $inst_a ) );
$roster_lost = $roster_kept;
unset( $roster_lost['rows'][ $enr_1 ] );
update_option( WPCPM_Roster_Index::option_name( $inst_a ), $roster_lost, false );
$found = WPCPM_Roster_Index::unlinked_for( $inst_a );
ck( 'an enrollment made on this site whose row is not on the school\'s roster stays listed here, so the student is on one list', array( isset( $found[7] ), $found[7]['name'] ?? '' ), array( true, 'Student A' ) );
$GLOBALS['umeta'][7][ WPCPM_Students_Sync::META_PROGRAM ]['program'] = 'SPAM';
ck( 'one no school is ever shown is on neither', isset( WPCPM_Roster_Index::unlinked_for( $inst_a )[7] ), false );
unset( $GLOBALS['umeta'][7][ WPCPM_Students_Sync::META_PROGRAM ]['program'] );
update_option( WPCPM_Roster_Index::option_name( $inst_a ), $roster_kept, false );

restore_error_handler();
ck( 'no warning on any of it: a report ID that is not a scalar is refused, never cast', $errors, array() );

echo "\n=== write_one(): one school's rows written whole, from the site's record ===\n";

// The counts entry is each cohort's participation, as the views' rosters() and the students sync count it.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cohort.php';

/**
 * A reflected type as PHP 8 writes it, '' for none. Its own string form is deprecated on PHP 7.4,
 * where it also leaves out the "?" of a type that takes null.
 */
function type_text( $type ) {
	if ( null === $type ) {
		return '';
	}
	$name = $type->getName();
	return ( $type->allowsNull() && 'null' !== $name && 'mixed' !== $name ? '?' : '' ) . $name;
}

ck( 'write_one() is public and static, and takes the school and the rows', ( static function () {
	$method = new ReflectionMethod( 'WPCPM_Roster_Index', 'write_one' );
	$names  = array();
	foreach ( $method->getParameters() as $param ) {
		$names[] = ( $param->getType() ? type_text( $param->getType() ) . ' ' : '' ) . '$' . $param->getName();
	}
	return array( $method->isPublic(), $method->isStatic(), $names, type_text( $method->getReturnType() ) );
} )(), array( true, true, array( '$institution', 'array $rows' ), 'bool' ) );

$GLOBALS['opts']     = array();
$GLOBALS['autoload'] = array();
$one_read            = 1700000000;
$one_recon           = array( 'students_without_reports' => array( 'Graduate' => 2 ), 'no_institution' => 1 );
$one_a1              = 'recSTUDENT0000051';
$one_a2              = 'recSTUDENT0000052';
$one_a3              = 'recSTUDENT0000053';
$one_b1              = 'recSTUDENT0000061';
$one_u1              = 'recSTUDENT0000071';
$one_enr             = 'enrABCDEFGHIJKLMN';
$one_row             = static function ( $record, $institution, array $extra = array() ) {
	return row( $record, strtolower( $record ) . '@example.edu', array_merge( array( 'institution' => $institution, 'start' => '2026-09-01', 'status' => 'Developer Track' ), $extra ) );
};

WPCPM_Roster_Index::write_all(
	array(
		$inst_a => array( $one_row( $one_a1, $inst_a ), $one_row( $one_a2, $inst_a ) ),
		$inst_b => array( $one_row( $one_b1, $inst_b ) ),
	),
	array( $one_row( $one_u1, '' ) ),
	array(
		$inst_a => array( '2026-H2' => array( 'signed_up' => 2 ) ),
		$inst_b => array( '2026-H2' => array( 'signed_up' => 1 ) ),
	),
	$one_recon,
	$one_read
);
// A row a school's edit touched since that read, which the sync's write_all() would keep over its own copy.
WPCPM_Roster_Index::update( $inst_a, $one_a2, array( 'status' => 'Paused' ) );
ck( 'the row of School A is marked touched by the edit', WPCPM_Roster_Index::rows( $inst_a )[ $one_a2 ]['touched'] > 0, true );

$one_b_before       = get_option( WPCPM_Roster_Index::option_name( $inst_b ) );
$one_unlinked       = get_option( WPCPM_Roster_Index::OPT_UNLINKED );
$one_counts         = WPCPM_Roster_Index::counts();
$GLOBALS['autoload'] = array();
$one_given          = array(
	$one_row( $one_a1, $inst_a, array( 'status' => 'Paused' ) ),
	$one_row( $one_a3, $inst_a, array( 'start' => '2027-02-15' ) ),
	$one_row( $one_enr, $inst_a, array( 'reports' => array() ) ),
	$one_row( 'bogus', $inst_a ),
);
$one_now            = time();
$one_answer         = WPCPM_Roster_Index::write_one( $inst_a, $one_given );
$one_a              = get_option( WPCPM_Roster_Index::option_name( $inst_a ) );

ck( 'write_one() of School A answers true', $one_answer, true );
ck( 'School A\'s rows are the rows given, cleaned and keyed by record ID, and nothing else: the touched row the rows leave out is dropped', array_keys( $one_a['rows'] ), array( $one_a1, $one_a3, $one_enr ) );
$one_cleaned = $one_a['rows'][ $one_a1 ];
ck( 'each row is cleaned as every row of the index is: trimmed, typed, its reports kept once, the stamp it came with', array( $one_cleaned['name'], $one_cleaned['email_key'], $one_cleaned['hours'], $one_cleaned['has_mentor'], $one_cleaned['user_id'], $one_cleaned['reports'], $one_cleaned['touched'], $one_a['rows'][ $one_enr ]['reports'] ), array( 'Ada Example', strtolower( $one_a1 ) . '@example.edu', '135.5', true, 42, array( 'recREPORT00000001' ), 0, array() ) );
ck( 'the row holds the index keys in order, the disclosure and the free text left out', array( array_keys( $one_a['rows'][ $one_a1 ] ) === WPCPM_Roster_Index::KEYS, isset( $one_a['rows'][ $one_a1 ]['accessibility'] ), isset( $one_a['rows'][ $one_a1 ]['notes'] ), $one_a['rows'][ $one_a1 ]['status'] ), array( true, false, false, 'Paused' ) );
ck( 'its read time is the time of the write, and the option is written with autoload off', array( $one_a['v'], $one_a['read'] >= $one_now ), array( WPCPM_Roster_Index::VERSION, true ) );
ck( 'a site key with no Students row survives clean_rows() and is found by read() of School A', array( isset( WPCPM_Roster_Index::read( $inst_a )['rows'][ $one_enr ] ), WPCPM_Roster_Index::read( $inst_a )['rows'][ $one_enr ]['record_id'] ), array( true, $one_enr ) );

$one_counts_after = WPCPM_Roster_Index::counts();
$one_want         = array();
foreach ( array( '2026-H2', '2027-H1' ) as $cohort ) {
	$one_want[ $cohort ] = WPCPM_Cohort::participation( $one_a['rows'], $cohort );
}
ck( 'School A\'s counts entry is each cohort\'s participation of the rows written, in cohort order', $one_counts_after['institutions'][ $inst_a ], $one_want );
ck( 'School A\'s cohorts are the two its rows start in', array_keys( $one_counts_after['institutions'][ $inst_a ] ), array( '2026-H2', '2027-H1' ) );
ck( 'School B\'s counts entry and the reconciliation are left byte for byte', array( $one_counts_after['institutions'][ $inst_b ], $one_counts_after['reconciliation'] ), array( $one_counts['institutions'][ $inst_b ], $one_recon ) );
ck( 'and the counts\' read time moves to the time of the write, the time the rosters were read from the record', $one_counts_after['read'] >= $one_now, true );
ck( 'School B\'s option and the rows that name no school are left byte for byte', array( get_option( WPCPM_Roster_Index::option_name( $inst_b ) ), get_option( WPCPM_Roster_Index::OPT_UNLINKED ) ), array( $one_b_before, $one_unlinked ) );
ck( 'two options written (the school\'s and the counts), each with autoload off', $GLOBALS['autoload'], array( false, false ) );

// A row of another school handed over is not this school's to hold: the fence `update()` keeps on `institution`.
$GLOBALS['autoload'] = array();
WPCPM_Roster_Index::write_one( $inst_a, array( $one_row( $one_a1, $inst_a ), $one_row( $one_b1, $inst_b ), $one_row( $one_u1, '' ) ) );
ck( 'a row that names another school, or none, is not written onto School A', array_keys( WPCPM_Roster_Index::rows( $inst_a ) ), array( $one_a1 ) );

// The rows that name no school.
$one_a_before       = get_option( WPCPM_Roster_Index::option_name( $inst_a ) );
$one_counts         = WPCPM_Roster_Index::counts();
$GLOBALS['autoload'] = array();
$one_now            = time();
$one_answer         = WPCPM_Roster_Index::write_one( '', array( $one_row( 'recSTUDENT0000072', '' ), $one_row( $one_enr, '', array( 'reports' => array() ) ), $one_row( $one_a1, $inst_a ) ) );
ck( 'write_one( \'\' ) answers true and rewrites the rows of no school whole', array( $one_answer, array_keys( WPCPM_Roster_Index::unlinked() ), get_option( WPCPM_Roster_Index::OPT_UNLINKED )['read'] >= $one_now ), array( true, array( 'recSTUDENT0000072', $one_enr ), true ) );
ck( 'and writes no school\'s option and no counts', array( get_option( WPCPM_Roster_Index::option_name( $inst_a ) ), get_option( WPCPM_Roster_Index::option_name( $inst_b ) ), WPCPM_Roster_Index::counts(), $GLOBALS['autoload'] ), array( $one_a_before, $one_b_before, $one_counts, array( false ) ) );

// A school whose last student left: its roster written empty and its counts entry taken out, as the views' rosters()
// leave it out and the sync's write_all() empties a stale roster.
$one_answer = WPCPM_Roster_Index::write_one( $inst_a, array() );
ck( 'write_one() of a school with no rows writes it empty and takes its counts entry out', array( $one_answer, WPCPM_Roster_Index::rows( $inst_a ), array_key_exists( $inst_a, WPCPM_Roster_Index::counts()['institutions'] ), array_key_exists( $inst_b, WPCPM_Roster_Index::counts()['institutions'] ) ), array( true, array(), false, true ) );

$one_snapshot = $GLOBALS['opts'];
ck( 'a value that is no school\'s record ID writes nothing and answers false', array( WPCPM_Roster_Index::write_one( 'krakow', array( $one_row( $one_a1, $inst_a ) ) ), WPCPM_Roster_Index::write_one( 'enrSCHOOLA0000001', array() ), WPCPM_Roster_Index::write_one( array( $inst_a ), array() ), $GLOBALS['opts'] ), array( false, false, false, $one_snapshot ) );

echo "\n=== groups(): a student who waits for a decision has a group of their own (1.123.162) ===\n";

/** The one test of who keeps the record, from the suite's own switch: off unless a check turns it on. */
class WPCPM_People {
	public static function on_site() { return ! empty( $GLOBALS['on_site'] ); }
}

/** The two lists of statuses the settings keep, which the groups are made of. */
class WPCPM_Settings {
	public static function get() { return array( 'student_statuses' => array( 'In Sensei' ), 'past_statuses' => array( 'Graduate' ) ); }
}

$waits_kept = $GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $inst_a ) ] ?? null;
$waits_row  = static function ( $id, $status, array $extra = array() ) {
	return row( $id, strtolower( $id ) . '@example.org', $extra + array( 'status' => $status, 'reports' => array(), 'has_mentor' => 0, 'user_id' => 0, 'start' => '2026-10-01' ) );
};
WPCPM_Roster_Index::write_one(
	$inst_a,
	array(
		$waits_row( 'recWAITS000000001', '' ),
		$waits_row( 'recWAITS000000002', '', array( 'start' => '2027-02-01' ) ),
		$waits_row( 'recWAITS000000003', '', array( 'enrolled' => 1 ) ),
		$waits_row( 'recWAITS000000004', 'Interested' ),
		$waits_row( 'recWAITS000000005', 'Not moving forward' ),
		$waits_row( 'recWAITS000000006', 'In Sensei' ),
		$waits_row( 'recWAITS000000007', 'Graduate' ),
		$waits_row( 'recWAITS000000008', 'SPAM' ),
	)
);
$waits_ids = static function ( $cohort = '' ) use ( $inst_a ) { return array_map( 'array_keys', WPCPM_Roster_Index::groups( $inst_a, $cohort ) ); };

$GLOBALS['on_site'] = false;
ck( 'while the copies are in charge an empty status is a gap in the copy: the group is there and holds nobody', $waits_ids(), array(
	'registered'  => array(),
	'current'     => array(),
	'waiting'     => array( 'recWAITS000000003', 'recWAITS000000006' ),
	'finished'    => array( 'recWAITS000000007' ),
	'not_started' => array( 'recWAITS000000001', 'recWAITS000000002', 'recWAITS000000004', 'recWAITS000000005' ),
) );
$waits_before = WPCPM_Roster_Index::current_count( $inst_a );

$GLOBALS['on_site'] = true;
ck( 'once the site keeps the record, those with no status wait for a decision and come first; who came back with no track, a lead by its own word and who stopped stay where they were', $waits_ids(), array(
	'registered'  => array( 'recWAITS000000001', 'recWAITS000000002' ),
	'current'     => array(),
	'waiting'     => array( 'recWAITS000000003', 'recWAITS000000006' ),
	'finished'    => array( 'recWAITS000000007' ),
	'not_started' => array( 'recWAITS000000004', 'recWAITS000000005' ),
) );
ck( 'a cohort narrows the group as it narrows the others', array( $waits_ids( '2026-H2' )['registered'], $waits_ids( '2027-H1' )['registered'], $waits_ids( '2026-H1' )['registered'] ), array( array( 'recWAITS000000001' ), array( 'recWAITS000000002' ), array() ) );
ck( 'nobody who waits for a decision is counted as on the program: the count of current students is the one it was', array( WPCPM_Roster_Index::current_count( $inst_a ), $waits_before ), array( 2, 2 ) );
ck( 'a value that is no school\'s record gives the five groups, empty', WPCPM_Roster_Index::groups( 'krakow' ), array( 'registered' => array(), 'current' => array(), 'waiting' => array(), 'finished' => array(), 'not_started' => array() ) );

$GLOBALS['on_site'] = false;
if ( null === $waits_kept ) {
	unset( $GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $inst_a ) ] );
} else {
	$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $inst_a ) ] = $waits_kept;
}

// The same suite without the keys class: every check above, on the fallback pattern.
if ( ! $without_keys ) {
	$child = array();
	$code  = 1;
	exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --without-keys 2>&1', $child, $code );
	$last = (string) end( $child );
	echo '       without the keys class: ' . $last . "\n";
	foreach ( $child as $line ) {
		if ( 0 === strpos( $line, 'FAIL' ) ) {
			echo '       ' . $line . "\n";
		}
	}
	ck( 'the whole suite passes without WPCPM_People_Keys loaded too (the fallback)', array( $code, 0 === strpos( $last, 'ALL PASS' ) ), array( 0, true ) );
}

printf( "\n%s (%d checks)\n", $fail ? sprintf( '%d FAILURE(S)', $fail ) : 'ALL PASS', $total );
exit( $fail ? 1 : 0 );
