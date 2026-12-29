<?php
/**
 * Does the pipeline index hold what the base holds, in the order the pipeline runs?
 *
 * Seeded from bin/fixtures/institutions-index-seed.json, the Institutions table as read on
 * 2026-09-02 with every personal column removed, and pinned to the counts that fixture
 * records. The assertions here are the ones a manager screen would silently get wrong:
 * a stage the base has that the grouping does not know, a name whose trailing space was
 * trimmed on one side of a comparison and not the other, a version bump that left an old
 * shape readable, an insert that reset the read time of a 105-row index because one row
 * was added by hand.
 *
 * The other pieces of the module are stood in for at their contracts: `is_record_id()`
 * from the mentors sync, and the two stage lists from the agreement class.
 *
 * Run from the plugin root:  php bin/test-institutions-index.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opts'] = array();

class WP_Error {
	public $code = '';
	public $message = '';
	public function __construct( $c = '', $m = '' ) { $this->code = $c; $this->message = $m; }
	public function get_error_message() { return $this->message; }
	public function get_error_code() { return $this->code; }
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function apply_filters( $t, $v ) { return $v; }
function add_action() {} function add_filter() {}
// This request's cached copy of an option while `$GLOBALS['option_cache']` is on (the second review, F), as WordPress
// keeps one: an option read once is read from the copy until the cache is told to drop it, and this request's own
// writes land in it. Off, as every check before runs, each read is the table's.
function get_option( $k, $d = false ) {
	if ( 'wpcpm_institutions_index' === $k && is_array( $GLOBALS['events'] ) ) { $GLOBALS['events'][] = 'read index'; }
	if ( ! empty( $GLOBALS['option_cache'] ) ) {
		// WordPress asks two lists before an option's own copy: the options loaded at the start, then the names it
		// knows absent (`$GLOBALS['lists']`).
		if ( isset( $GLOBALS['lists']['alloptions'][ $k ] ) ) { return $GLOBALS['lists']['alloptions'][ $k ]; }
		if ( isset( $GLOBALS['lists']['notoptions'][ $k ] ) ) { return $d; }
		if ( ! array_key_exists( $k, $GLOBALS['ocache'] ?? array() ) ) {
			if ( ! array_key_exists( $k, $GLOBALS['opts'] ) ) { return $d; }
			$GLOBALS['ocache'][ $k ] = $GLOBALS['opts'][ $k ];
		}
		return $GLOBALS['ocache'][ $k ];
	}
	return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d;
}
function update_option( $k, $v, $a = null ) {
	// Another request a check plants, played once in the moment before the index is written.
	if ( 'wpcpm_institutions_index' === $k && is_callable( $GLOBALS['before_index_write'] ) ) { call_user_func( $GLOBALS['before_index_write'] ); }
	if ( 'wpcpm_institutions_index' === $k && is_array( $GLOBALS['events'] ) ) { $GLOBALS['events'][] = 'write index'; }
	// A write the database does not keep (`option_dropped`): answered false, nothing stored.
	if ( ! empty( $GLOBALS['option_dropped'] ) ) { return false; }
	if ( ! empty( $GLOBALS['option_cache'] ) ) { $GLOBALS['ocache'][ $k ] = $v; }
	// A write the database drops without saying (`option_dropped_silently`): answered true, this request's cached copy
	// changed, the table not.
	if ( ! empty( $GLOBALS['option_dropped_silently'] ) ) { return true; }
	// What the table hands back, while a check asks for it: an array through its serialized text, as WordPress keeps
	// one (`option_from_table`), and the same value with its keys in the opposite order at every depth
	// (`option_keys_reversed`).
	if ( ! empty( $GLOBALS['option_from_table'] ) && is_array( $v ) ) { $v = unserialize( serialize( $v ) ); }
	if ( ! empty( $GLOBALS['option_keys_reversed'] ) ) { $v = keys_reversed( $v ); }
	$GLOBALS['opts'][ $k ] = $v;
	$GLOBALS['autoload'][ $k ] = $a;
	// Another request a check plants, played once in the moment after the index is written.
	if ( 'wpcpm_institutions_index' === $k && is_callable( $GLOBALS['after_index_write'] ?? null ) ) {
		$then                         = $GLOBALS['after_index_write'];
		$GLOBALS['after_index_write'] = null;
		$then();
	}
	// WordPress answers false for a write that changed nothing, though the value is held (`option_says_false`).
	return empty( $GLOBALS['option_says_false'] );
}
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ], $GLOBALS['ocache'][ $k ] ); return true; }
/** A value with its keys in the opposite order, at every depth: the same value to anything that reads it by key. */
function keys_reversed( $v ) { return is_array( $v ) ? array_map( 'keys_reversed', array_reverse( $v, true ) ) : $v; }
/** The options cache this request holds: a drop of the index's copy is what a read under a lock needs first. */
function wp_cache_delete( $key, $group = '' ) {
	if ( is_array( $GLOBALS['events'] ) ) { $GLOBALS['events'][] = 'forget ' . $group . ':' . $key; }
	if ( 'options' === $group ) { unset( $GLOBALS['ocache'][ $key ], $GLOBALS['lists'][ $key ] ); }
	return true;
}
/** The two lists WordPress keeps in the options cache, the names known absent and the options loaded at the start. */
function wp_cache_get( $key, $group = '' ) {
	$found = 'options' === $group && isset( $GLOBALS['lists'][ $key ] ) ? $GLOBALS['lists'][ $key ] : false;
	// Another request a check plants, played once in the moment after this list is read (`after_list_read`).
	if ( isset( $GLOBALS['after_list_read'][ $key ] ) ) {
		$then = $GLOBALS['after_list_read'][ $key ];
		unset( $GLOBALS['after_list_read'][ $key ] );
		$then();
	}
	return $found;
}
// Every write is kept in `cache_sets`, for the checks that no list is ever written back.
function wp_cache_set( $key, $value, $group = '' ) {
	$GLOBALS['cache_sets'][] = $group . ':' . $key;
	if ( 'options' === $group && in_array( $key, array( 'notoptions', 'alloptions' ), true ) ) { $GLOBALS['lists'][ $key ] = $value; }
	return true;
}
/** The cron events scheduled, each its hook, its arguments and its time. */
function wp_next_scheduled( $hook, $args = array() ) {
	foreach ( $GLOBALS['scheduled'] as $event ) {
		if ( $hook === $event['hook'] && $args === $event['args'] ) { return $event['at']; }
	}
	return false;
}
function wp_schedule_single_event( $at, $hook, $args = array(), $wp_error = false ) {
	$GLOBALS['scheduled'][] = array( 'at' => (int) $at, 'hook' => $hook, 'args' => $args );
	return true;
}

$GLOBALS['events']             = null;
$GLOBALS['before_index_write'] = null;
$GLOBALS['scheduled']          = array();

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

/* ---- stand-ins for the other pieces, at their contracts -------------------- */

if ( ! class_exists( 'WPCPM_Mentors_Sync' ) ) {
	class WPCPM_Mentors_Sync {
		public static function is_record_id( $value ) {
			return (bool) preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) );
		}
	}
}

if ( ! class_exists( 'WPCPM_Institution_Agreement' ) ) {
	class WPCPM_Institution_Agreement {
		const STAGE_ORDER     = array( 'First Contact Made', 'Call Scheduled', 'Info Sent', 'Waiting on Reply', 'Under Review', 'Agreement Sent', 'Confirmed', 'Student' );
		const TERMINAL_STAGES = array( 'Not Moving Forward', 'SPAM', 'Revisit Later' );
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-index.php';
// The lock a patch holds over the options table this suite keeps in `$GLOBALS['opts']`, and the sync whose
// lock a patch looks at.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once __DIR__ . '/stubs/options-lock-wpdb.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-sync.php';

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
 * The seed fixture, decoded, or an empty array when it is missing or not JSON.
 *
 * @return array
 */
function seed() {
	$path = WPCPM_PLUGIN_DIR . 'bin/fixtures/institutions-index-seed.json';
	$data = file_exists( $path ) ? json_decode( (string) file_get_contents( $path ), true ) : null;

	return is_array( $data ) ? $data : array();
}

/**
 * Map one fixture institution to a contract row.
 *
 * The fixture carries no contact columns (they are personal), so those stay ''. The
 * country name is looked up from the fixture's own countries list, the way the sync
 * looks it up from WPCPM_Countries.
 *
 * @param array $inst      Fixture institution.
 * @param array $countries Country ID => name.
 * @return array
 */
function seed_row( array $inst, array $countries ) {
	$country = ( ! empty( $inst['country'] ) && is_array( $inst['country'] ) ) ? (string) $inst['country'][0] : '';

	return array(
		'record_id'      => $inst['id'],
		'name'           => $inst['name'],
		'stage'          => $inst['stage'],
		'country'        => $country,
		'country_name'   => ( '' !== $country && isset( $countries[ $country ] ) ) ? $countries[ $country ] : '',
		'city'           => $inst['city'],
		'website'        => $inst['website'],
		'contact_person' => '',
		'contact_email'  => '',
		'created'        => substr( (string) $inst['createdTime'], 0, 10 ),
		'consent'        => ! empty( $inst['consent'] ),
		'confirmed_on'   => $inst['confirmed_on'],
		'agreement'      => array(
			'status'           => $inst['agreement']['status'],
			'kind'             => $inst['agreement']['kind'],
			'accepted_on'      => $inst['agreement']['accepted_on'],
			'signed_on'        => $inst['agreement']['signed_on'],
			'accepted_by'      => $inst['agreement']['accepted_by'],
			'submitted_on'     => $inst['agreement']['submitted_on'],
			'template_version' => $inst['agreement']['template_version'],
			'has_document'     => ! empty( $inst['agreement']['has_document'] ),
		),
	);
}

$seed      = seed();
$countries = array();

foreach ( isset( $seed['countries'] ) ? $seed['countries'] : array() as $c ) {
	$countries[ $c['id'] ] = $c['name'];
}

$rows = array();

foreach ( isset( $seed['institutions'] ) ? $seed['institutions'] : array() as $inst ) {
	$rows[ $inst['id'] ] = seed_row( $inst, $countries );
}

/* ---- the empty index ---------------------------------------------------- */

echo "=== Nothing stored ===\n";

ck( 'the fixture loaded', array( count( $rows ) > 0 ), array( true ) );

ck( 'read() is the empty shape', WPCPM_Institutions_Index::read(), array( 'v' => 1, 'read' => 0, 'rows' => array() ) );
ck( 'rows() is empty', WPCPM_Institutions_Index::rows(), array() );
ck( 'row() is null', WPCPM_Institutions_Index::row( 'recSEED0000000008' ), null );
ck( 'has() is false', WPCPM_Institutions_Index::has( 'recSEED0000000008' ), false );
ck( 'by_stage() is empty', WPCPM_Institutions_Index::by_stage(), array() );
ck( 'OPTION and VERSION are the contract', array( WPCPM_Institutions_Index::OPT_NAME, WPCPM_Institutions_Index::VERSION ), array( 'wpcpm_institutions_index', 1 ) );

/* ---- seeded from the fixture ------------------------------------------- */

echo "\n=== Seeded from the fixture ===\n";

$read_at = 1756800000;
WPCPM_Institutions_Index::write( $rows, $read_at );

$stored = get_option( WPCPM_Institutions_Index::OPT_NAME );
ck( 'written with autoload off', $GLOBALS['autoload'][ WPCPM_Institutions_Index::OPT_NAME ], false );
ck( 'the envelope carries the version and the read time', array( $stored['v'], $stored['read'] ), array( 1, $read_at ) );
ck( 'read() hands the envelope back', WPCPM_Institutions_Index::read()['read'], $read_at );

ck( 'every fixture row is in the index', count( WPCPM_Institutions_Index::rows() ), $seed['counts']['institutions'] );
$SEEDED = count( $seed['institutions'] );
ck( 'and that is what the fixture holds', count( WPCPM_Institutions_Index::rows() ), $SEEDED );

$groups = array();
foreach ( WPCPM_Institutions_Index::by_stage() as $stage => $group ) {
	$groups[ $stage ] = count( $group );
}
$want = $seed['counts']['by_stage'];
ksort( $groups, SORT_STRING );
ksort( $want, SORT_STRING );
ck( 'by_stage() groups the rows by the fixture\'s stage counts', $groups, $want );

ck( 'no record has an empty stage in this fixture', isset( $groups[''] ), false );

// Pipeline order: STAGE_ORDER, then the terminal stages. Every one of the eleven is present
// in the fixture, so the key order is the whole list.
ck( 'by_stage() runs the pipeline in order, terminal stages last',
	array_keys( WPCPM_Institutions_Index::by_stage() ),
	array( 'First Contact Made', 'Call Scheduled', 'Info Sent', 'Waiting on Reply', 'Under Review', 'Agreement Sent', 'Confirmed', 'Student', 'Not Moving Forward', 'SPAM', 'Revisit Later' ) );

// A screen counts a stage's group; a second method counting them for it had no caller.
ck( 'stage_counts() is gone: by_stage() is what a screen counts', method_exists( 'WPCPM_Institutions_Index', 'stage_counts' ), false );

/* ---- single rows --------------------------------------------------------- */

echo "\n=== One row at a time ===\n";

$confirmed = WPCPM_Institutions_Index::row( 'recSEED0000000008' );
ck( 'row() finds the row it is asked for, whole', array( $confirmed['name'], $confirmed['stage'], $confirmed['city'], $confirmed['confirmed_on'] ), array( 'Institution 4', 'Confirmed', 'City 4', '2025-06-26' ) );
ck( 'and resolves its country through the map', array( $confirmed['country'], $confirmed['country_name'] ), array( 'recSEED0000000009', 'Italy' ) );
ck( 'created is the day of createdTime', $confirmed['created'], '2025-07-17' );
ck( 'has() agrees', WPCPM_Institutions_Index::has( 'recSEED0000000008' ), true );

$test = WPCPM_Institutions_Index::row( 'recSEED0000000001' );
ck( 'the TEST record is in the index with no country', array( $test['stage'], $test['country'], $test['country_name'] ), array( 'Under Review', '', '' ) );

// Ten names end in a space in the base. The index keeps them: a comparison that trims one
// side and not the other is the fence bug this module keeps meeting, so the base and the
// index must agree byte for byte and renderers trim.
$trailing = 0;
foreach ( WPCPM_Institutions_Index::rows() as $row ) {
	if ( '' !== $row['name'] && rtrim( $row['name'] ) !== $row['name'] ) {
		++$trailing;
	}
}
ck( 'trailing spaces on names survive', $trailing, $seed['counts']['trailing_space_names'] );

// The index stores a name as the base holds it and repairs nothing: trimming here would make
// the site and the grid disagree about what an institution is called, and the screen is where
// the tidying belongs. Ten records ended in a space and two had no name at all on 2 September;
// a program manager cleaned all twelve the same day, so both shapes are made here rather than
// waited for.
$before_awkward = WPCPM_Institutions_Index::read();

$awkward = array(
	'recSPACE0000000AA' => 'Institution 11 ',
	'recBLANK0000000BB' => '',
);
foreach ( $awkward as $id => $name ) {
	WPCPM_Institutions_Index::insert( array( 'record_id' => $id, 'name' => $name, 'stage' => 'Confirmed' ) );
}

ck( 'a trailing space on a name survives the round trip', WPCPM_Institutions_Index::row( 'recSPACE0000000AA' )['name'], 'Institution 11 ' );
ck( 'and is not quietly trimmed on the way in', WPCPM_Institutions_Index::row( 'recSPACE0000000AA' )['name'] !== 'Institution 11', true );
ck( 'a record with no name is kept, under its own ID', array( WPCPM_Institutions_Index::has( 'recBLANK0000000BB' ), WPCPM_Institutions_Index::row( 'recBLANK0000000BB' )['name'] ), array( true, '' ) );

$trailing_now = 0;
$nameless_now = 0;
foreach ( WPCPM_Institutions_Index::rows() as $row ) {
	if ( '' === $row['name'] ) {
		++$nameless_now;
	} elseif ( rtrim( $row['name'] ) !== $row['name'] ) {
		++$trailing_now;
	}
}
ck( 'the seed itself is clean, so these two are the only awkward rows', array( $trailing_now, $nameless_now ), array( (int) $seed['counts']['trailing_space_names'] + 1, (int) $seed['counts']['nameless'] + 1 ) );

// Put the index back, so the counts the rest of this suite pins are the fixture's.
WPCPM_Institutions_Index::write( $before_awkward['rows'], $before_awkward['read'] );

ck( 'an unknown record is null', WPCPM_Institutions_Index::row( 'recNOPE0000000000' ), null );
ck( 'a malformed ID is null, not a lookup of the empty key', WPCPM_Institutions_Index::row( '' ), null );
ck( 'and not a lookup of a near miss', WPCPM_Institutions_Index::row( 'rec1ZgEtczDKjRNP' ), null );
ck( 'has() on a malformed ID is false', WPCPM_Institutions_Index::has( ' ' ), false );

/* ---- the row shape ------------------------------------------------------- */

echo "\n=== The row shape ===\n";

$contract  = array( 'record_id', 'name', 'stage', 'country', 'country_name', 'city', 'website', 'contact_person', 'contact_email', 'created', 'consent', 'confirmed_on', 'part_of', 'agreement' );
$agreement = array( 'status', 'kind', 'accepted_on', 'signed_on', 'accepted_by', 'submitted_on', 'template_version', 'has_document' );
$off_shape = 0;

foreach ( WPCPM_Institutions_Index::rows() as $id => $row ) {
	$keys = array_keys( $row );
	$sub  = array_keys( $row['agreement'] );
	sort( $keys );
	sort( $sub );
	$want_keys = $contract;
	$want_sub  = $agreement;
	sort( $want_keys );
	sort( $want_sub );

	if ( $keys !== $want_keys || $sub !== $want_sub || 0 !== strcmp( (string) $id, (string) $row['record_id'] ) || ! is_bool( $row['consent'] ) || ! is_bool( $row['agreement']['has_document'] ) ) {
		++$off_shape;
	}
}
ck( 'every row carries exactly the contract keys, keyed by its own ID', $off_shape, 0 );

// The consent report reads these three numbers from the index; the fixture pins them.
$pre = 0;
$pre_confirmed = 0;
$pre_consent = 0;
foreach ( WPCPM_Institutions_Index::rows() as $row ) {
	if ( $row['created'] < '2026-07-20' ) {
		++$pre;
		if ( 'Confirmed' === $row['stage'] ) {
			++$pre_confirmed;
		}
		if ( $row['consent'] ) {
			++$pre_consent;
		}
	}
}
ck( 'the consent report can count records created before the question existed',
	array( $pre, $pre_confirmed, $pre_consent ),
	array( $seed['counts']['created_before_consent_question'], $seed['counts']['created_before_consent_question_confirmed'], $seed['counts']['created_before_consent_question_with_consent'] ) );

// A caller that hands over more than the contract does not get it stored.
WPCPM_Institutions_Index::write(
	array(
		'recSMUGGLE0000001' => array(
			'record_id'  => 'recSMUGGLE0000001',
			'name'       => 'Smuggler',
			'stage'      => 'Confirmed',
			'department' => 'Computer Science',
			'why'        => 'A paragraph of prose',
			'drive_url'  => 'https://drive.google.com/x',
			'agreement'  => array( 'status' => 'On file', 'document' => 'https://drive.google.com/x', 'has_document' => 'yes' ),
		),
		'not a record id'   => array( 'name' => 'Dropped' ),
		'recBADID'          => array( 'record_id' => 'recBADID', 'name' => 'Dropped too' ),
	),
	5
);
$row = WPCPM_Institutions_Index::row( 'recSMUGGLE0000001' );
ck( 'keys outside the contract are dropped on write', array( isset( $row['department'] ), isset( $row['why'] ), isset( $row['drive_url'] ), isset( $row['agreement']['document'] ) ), array( false, false, false, false ) );
ck( 'the agreement block is completed and typed', $row['agreement'], array( 'status' => 'On file', 'kind' => '', 'accepted_on' => '', 'signed_on' => '', 'accepted_by' => '', 'submitted_on' => '', 'template_version' => '', 'has_document' => true ) );
ck( 'missing keys are filled with their empty value', array( $row['country'], $row['contact_email'], $row['consent'] ), array( '', '', false ) );
ck( 'rows without a well-formed ID are not written', count( WPCPM_Institutions_Index::rows() ), 1 );

/* ---- insert -------------------------------------------------------------- */

echo "\n=== insert() ===\n";

WPCPM_Institutions_Index::write( $rows, $read_at );

WPCPM_Institutions_Index::insert(
	array(
		'record_id' => 'recNEWAPPROVED001',
		'name'      => 'Universidad Example',
		'stage'     => 'First Contact Made',
		'country'   => 'recSEED0000000009',
	)
);

ck( 'the new row is there', WPCPM_Institutions_Index::has( 'recNEWAPPROVED001' ), true );
ck( 'the index grew by one', count( WPCPM_Institutions_Index::rows() ), $SEEDED + 1 );
ck( 'and the read time is the table\'s, not the row\'s', WPCPM_Institutions_Index::read()['read'], $read_at );
ck( 'the inserted row has the full shape', array_keys( WPCPM_Institutions_Index::row( 'recNEWAPPROVED001' ) ), $contract );

WPCPM_Institutions_Index::insert( array_merge( $rows['recSEED0000000008'], array( 'stage' => 'Student' ) ) );
ck( 'inserting an existing ID replaces the row', WPCPM_Institutions_Index::row( 'recSEED0000000008' )['stage'], 'Student' );
ck( 'without growing the index', count( WPCPM_Institutions_Index::rows() ), $SEEDED + 1 );

WPCPM_Institutions_Index::insert( array( 'record_id' => 'nonsense', 'name' => 'Nope' ) );
ck( 'a malformed ID is not inserted', count( WPCPM_Institutions_Index::rows() ), $SEEDED + 1 );

/* ---- patch --------------------------------------------------------------- */

echo "\n=== patch() ===\n";

// A school's details are corrected on the site (Institutions release 2): the row is changed in place,
// the keys given and no others, and the table's read time stays the table's.
WPCPM_Institutions_Index::write( $rows, $read_at );

$kept_row   = WPCPM_Institutions_Index::row( 'recSEED0000000008' );
$kept_other = WPCPM_Institutions_Index::row( 'recSEED0000000001' );

ck( 'patch() says true for a row the index holds', WPCPM_Institutions_Index::patch( 'recSEED0000000008', array( 'city' => 'Heredia', 'contact_person' => 'Eva Example' ) ), true );

$patched = WPCPM_Institutions_Index::row( 'recSEED0000000008' );

ck( 'the keys named are changed', array( $patched['city'], $patched['contact_person'] ), array( 'Heredia', 'Eva Example' ) );
ck( 'and every other key of the row is as it was', array_diff_key( $patched, array( 'city' => 1, 'contact_person' => 1 ) ), array_diff_key( $kept_row, array( 'city' => 1, 'contact_person' => 1 ) ) );
ck( 'no other row moved', WPCPM_Institutions_Index::row( 'recSEED0000000001' ), $kept_other );
ck( 'the index holds the rows it held', count( WPCPM_Institutions_Index::rows() ), $SEEDED );
ck( 'the read time is the table\'s, not the patch\'s', WPCPM_Institutions_Index::read()['read'], $read_at );
ck( 'the row keeps the full shape, in the contract\'s order', array_keys( $patched ), $contract );
ck( 'and is stored with autoload off, as every write of the index is', $GLOBALS['autoload'][ WPCPM_Institutions_Index::OPT_NAME ], false );

WPCPM_Institutions_Index::patch( 'recSEED0000000008', array( 'country' => 'recSEED0000000010', 'country_name' => 'Spain', 'consent' => 1, 'name' => 'Renamed ' ) );
$patched = WPCPM_Institutions_Index::row( 'recSEED0000000008' );

ck( 'a country and its name go together, a name is kept as given, and a flag is typed', array( $patched['country'], $patched['country_name'], $patched['name'], $patched['consent'] ), array( 'recSEED0000000010', 'Spain', 'Renamed ', true ) );

WPCPM_Institutions_Index::patch( 'recSEED0000000008', array( 'record_id' => 'recSEED0000000001', 'department' => 'Computer Science', 'city' => 'Alajuela' ) );
$patched = WPCPM_Institutions_Index::row( 'recSEED0000000008' );

ck( 'a row cannot be given another record ID by a patch, and a key outside the contract is dropped', array( $patched['record_id'], isset( $patched['department'] ), $patched['city'], WPCPM_Institutions_Index::row( 'recSEED0000000001' ) ), array( 'recSEED0000000008', false, 'Alajuela', $kept_other ) );

$stored_before = get_option( WPCPM_Institutions_Index::OPT_NAME );

ck( 'a record the index does not hold is false', WPCPM_Institutions_Index::patch( 'recNOPE0000000000', array( 'city' => 'Nowhere' ) ), false );
ck( 'a malformed ID is false', WPCPM_Institutions_Index::patch( 'nonsense', array( 'city' => 'Nowhere' ) ), false );
ck( 'an empty ID is false', WPCPM_Institutions_Index::patch( '', array( 'city' => 'Nowhere' ) ), false );
ck( 'and none of them wrote anything, nor made a row', array( get_option( WPCPM_Institutions_Index::OPT_NAME ) === $stored_before, WPCPM_Institutions_Index::has( 'recNOPE0000000000' ) ), array( true, false ) );
ck( 'a patch with nothing to change leaves the row as it is', array( WPCPM_Institutions_Index::patch( 'recSEED0000000008', array() ), WPCPM_Institutions_Index::row( 'recSEED0000000008' ) ), array( true, $patched ) );
ck( 'an ID with space around it is the record', WPCPM_Institutions_Index::patch( ' recSEED0000000008 ', array( 'city' => 'Cartago' ) ), true );
ck( 'and was patched', WPCPM_Institutions_Index::row( 'recSEED0000000008' )['city'], 'Cartago' );

$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['v'] = 99;
$stale = get_option( WPCPM_Institutions_Index::OPT_NAME );

ck( 'on an index of another version a patch is false, and writes nothing rather than graft a row onto a shape it does not know', array( WPCPM_Institutions_Index::patch( 'recSEED0000000008', array( 'city' => 'Heredia' ) ), get_option( WPCPM_Institutions_Index::OPT_NAME ) === $stale ), array( false, true ) );

WPCPM_Institutions_Index::write( $rows, $read_at );

// patch_by() (R2, Task 13): the keys worked out from the row as the table holds it, under the same lock.
$handed = null;
ck( 'patch_by() hands the change the row as the table holds it, shaped, and writes the keys it answers',
	array(
		WPCPM_Institutions_Index::patch_by( 'recSEED0000000008', static function ( array $row ) use ( &$handed ) { $handed = $row; return array( 'city' => $row['city'] . ' Norte', 'department' => 'x' ); } ),
		array( $handed['record_id'], $handed['city'], array_keys( $handed ) ),
		WPCPM_Institutions_Index::row( 'recSEED0000000008' )['city'],
		isset( WPCPM_Institutions_Index::row( 'recSEED0000000008' )['department'] ),
	),
	array( true, array( 'recSEED0000000008', $kept_row['city'], $contract ), $kept_row['city'] . ' Norte', false ) );
$asked = false;
ck( 'and for a row the index does not hold is false without asking the change',
	array( WPCPM_Institutions_Index::patch_by( 'recNOPE0000000000', static function () use ( &$asked ) { $asked = true; return array( 'city' => 'Nowhere' ); } ), $asked ),
	array( false, false ) );

WPCPM_Institutions_Index::write( $rows, $read_at );

/* ---- patch() under a lock of its own ------------------------------------- */

// What a school is part of (`WPCPM_Institution_Groups`) is one string on its row.
ck( 'the row shape holds what a record is part of, nothing by default', WPCPM_Institutions_Index::empty_row()['part_of'] ?? null, '' );
WPCPM_Institutions_Index::patch( 'recSEED0000000008', array( 'part_of' => 'recSEED0000000001' ) );
ck( 'what a record is part of is patched and read back', WPCPM_Institutions_Index::row( 'recSEED0000000008' )['part_of'] ?? null, 'recSEED0000000001' );
WPCPM_Institutions_Index::patch( 'recSEED0000000008', array( 'part_of' => 'name:Example City College' ) );
ck( 'a kept name is patched and read back as given', WPCPM_Institutions_Index::row( 'recSEED0000000008' )['part_of'] ?? null, 'name:Example City College' );
WPCPM_Institutions_Index::patch( 'recSEED0000000008', array( 'city' => 'Cartago' ) );
ck( 'and a patch of another key leaves it', WPCPM_Institutions_Index::row( 'recSEED0000000008' )['part_of'] ?? null, 'name:Example City College' );
WPCPM_Institutions_Index::patch( 'recSEED0000000008', array( 'part_of' => array( 'x' ) ) );
ck( 'what is no string is stored as nothing', WPCPM_Institutions_Index::row( 'recSEED0000000008' )['part_of'] ?? null, '' );

echo "\n=== patch(): two at once, and a sync reading meanwhile ===\n";

// The option a patch's lock is kept under, as the uninstaller and the data table in the guide name it.
const INDEX_LOCK = 'wpcpm_institutions_index_lock';

/** A constant of the index, or null before it is declared, so a missing one fails a check and not the run. */
function index_const( $name ) { return defined( 'WPCPM_Institutions_Index::' . $name ) ? constant( 'WPCPM_Institutions_Index::' . $name ) : null; }
/** Whether every needle is in the list and they come in the order given. */
function in_order( array $list, array $needles ) {
	$at = -1;
	foreach ( $needles as $needle ) {
		$found = false;
		foreach ( $list as $i => $item ) {
			if ( $i > $at && $needle === $item ) { $at = $i; $found = true; break; }
		}
		if ( ! $found ) { return false; }
	}
	return true;
}
/**
 * Plant another request: a patch of another school that is between its read of the index and its write when
 * the patch under test starts. Played once, at the first of two moments: just before the patch under test
 * takes the index's lock over from its holder, which is where it waits for the other to finish; or, should it
 * take no lock, just before it writes the index, which is where the other's write lands between its read and
 * its own.
 */
function other_patch( callable $finish ) {
	$played = false;
	$play   = static function () use ( &$played, $finish ) {
		if ( $played ) { return; }
		$played                           = true;
		$GLOBALS['before_index_write']    = null;
		$GLOBALS['wpdb']->before_takeover = null;
		$finish();
	};
	$GLOBALS['before_index_write']    = $play;
	$GLOBALS['wpdb']->before_takeover = $play;
}

ck( 'the lock is an option of the index\'s own', index_const( 'OPT_LOCK' ), INDEX_LOCK );

WPCPM_Institutions_Index::write( $rows, $read_at );
$GLOBALS['events'] = array();
$read_by_other     = WPCPM_Institutions_Index::read();
// The other patch took the index's lock and read the index; it has not written yet.
$GLOBALS['opts'][ INDEX_LOCK ] = (string) ( time() + 10 );
other_patch(
	static function () use ( $read_by_other ) {
		$read_by_other['rows']['recSEED0000000008']['city'] = 'Heredia';
		update_option( WPCPM_Institutions_Index::OPT_NAME, $read_by_other, false );
		unset( $GLOBALS['opts'][ INDEX_LOCK ] );
	}
);
$patched_both = WPCPM_Institutions_Index::patch( 'recSEED0000000001', array( 'city' => 'Lima' ) );
ck( 'two patches of different schools at once both survive', array( $patched_both, WPCPM_Institutions_Index::row( 'recSEED0000000008' )['city'], WPCPM_Institutions_Index::row( 'recSEED0000000001' )['city'] ), array( true, 'Heredia', 'Lima' ) );
ck( 'the second waited for the first: it read the index under its lock, from the table and not from the copy it had, and let the lock go after its write', in_order( $GLOBALS['events'], array( 'lock insert', 'lock insert', 'forget options:wpcpm_institutions_index', 'read index', 'write index', 'lock delete' ) ), true );
ck( 'and no lock is left behind', array_key_exists( INDEX_LOCK, $GLOBALS['opts'] ), false );
ck( 'the read time is still the table\'s', WPCPM_Institutions_Index::read()['read'], $read_at );

// A lock its holder never lets go: a request that died holding it, until its time runs out.
WPCPM_Institutions_Index::write( $rows, $read_at );
$GLOBALS['events']             = array();
$held_until                    = (string) ( time() + 10 );
$GLOBALS['opts'][ INDEX_LOCK ] = $held_until;
$stored_before                 = get_option( WPCPM_Institutions_Index::OPT_NAME );
$GLOBALS['events']             = array();
$started                       = microtime( true );
$given_up                      = WPCPM_Institutions_Index::patch( 'recSEED0000000008', array( 'city' => 'Heredia' ) );
$waited                        = microtime( true ) - $started;
$asked                         = count( array_keys( $GLOBALS['events'], 'lock insert', true ) );
ck( 'a patch that cannot take the lock after a short wait says false, as for a row the index does not hold, and writes nothing', array( $given_up, get_option( WPCPM_Institutions_Index::OPT_NAME ) === $stored_before, in_array( 'write index', $GLOBALS['events'], true ) ), array( false, true, false ) );
ck( 'it asked again a few times, a short while apart, then gave up within a second or two', array( $asked, index_const( 'LOCK_TRIES' ), $waited > 0.5, $waited < 3 ), array( index_const( 'LOCK_TRIES' ), 10, true, true ) );
ck( 'and the lock it never took is left to its holder', $GLOBALS['opts'][ INDEX_LOCK ] ?? null, $held_until );
unset( $GLOBALS['opts'][ INDEX_LOCK ] );

echo "\n=== insert() under the same lock (release 2, Task 14's fix round) ===\n";

// A patch of another school between its read and its write when an insert starts: the insert waits for it,
// reads the table afresh, and both survive.
WPCPM_Institutions_Index::write( $rows, $read_at );
$GLOBALS['events'] = array();
$read_by_other     = WPCPM_Institutions_Index::read();
$GLOBALS['opts'][ INDEX_LOCK ] = (string) ( time() + 10 );
other_patch(
	static function () use ( $read_by_other ) {
		$read_by_other['rows']['recSEED0000000008']['city'] = 'Heredia';
		update_option( WPCPM_Institutions_Index::OPT_NAME, $read_by_other, false );
		unset( $GLOBALS['opts'][ INDEX_LOCK ] );
	}
);
$inserted = WPCPM_Institutions_Index::insert( array( 'record_id' => 'recNEWLEAD0000001', 'name' => 'Example Promoted School', 'stage' => 'First Contact Made' ) );
ck( 'insert_keeps_a_patch_made_meanwhile: a patch landing during an insert is kept, and the insert says true', array( $inserted, WPCPM_Institutions_Index::row( 'recSEED0000000008' )['city'], WPCPM_Institutions_Index::row( 'recNEWLEAD0000001' )['name'] ?? null ), array( true, 'Heredia', 'Example Promoted School' ) );
ck( 'it read the index under the lock, from the table, and let the lock go', array( in_order( $GLOBALS['events'], array( 'lock insert', 'forget options:wpcpm_institutions_index', 'read index', 'write index', 'lock delete' ) ), array_key_exists( INDEX_LOCK, $GLOBALS['opts'] ) ), array( true, false ) );

// The lock held for good: the insert says false and writes nothing, unless its caller asks for the write it
// always made (the approval), which is then made and said true.
$GLOBALS['opts'][ INDEX_LOCK ] = (string) ( time() + 10 );
$stored_before                 = get_option( WPCPM_Institutions_Index::OPT_NAME );
ck( 'insert_refused_by_the_lock_says_false: and writes nothing', array( WPCPM_Institutions_Index::insert( array( 'record_id' => 'recNEWLEAD0000002', 'name' => 'Example Waiting School' ) ), get_option( WPCPM_Institutions_Index::OPT_NAME ) === $stored_before ), array( false, true ) );
$log_file = tempnam( sys_get_temp_dir(), 'wpcpm-index-log-' );
$was_log  = ini_set( 'error_log', $log_file );
$GLOBALS['events'] = array();
$fallback = WPCPM_Institutions_Index::insert( array( 'record_id' => 'recNEWLEAD0000002', 'name' => 'Example Waiting School' ), true );
$fallback_events   = $GLOBALS['events'];
ini_set( 'error_log', (string) $was_log );
$logged = (string) file_get_contents( $log_file );
unlink( $log_file );
ck( 'and with the unlocked write asked for, it is made, said true, and the record ID logged with no name', array( $fallback, WPCPM_Institutions_Index::has( 'recNEWLEAD0000002' ), false !== strpos( $logged, 'recNEWLEAD0000002' ), false !== strpos( $logged, 'Example Waiting School' ) ), array( true, true, true, false ) );
ck( 'insert_unlocked_reads_fresh: the unlocked write too reads the index past this request\'s cache', in_order( $fallback_events, array( 'forget options:wpcpm_institutions_index', 'read index', 'write index' ) ), true );
unset( $GLOBALS['opts'][ INDEX_LOCK ] );
ck( 'a malformed ID is not inserted, and insert says false', WPCPM_Institutions_Index::insert( array( 'record_id' => 'nonsense', 'name' => 'Nope' ) ), false );

// The sync reads the Institutions table and writes the whole index once it has read the last page. A patch
// made while a tick holds the sync's lock can be written over by values read before it, so the patch asks for
// one more run, a few minutes later, and the site heals in minutes rather than at the next three-hour run.
WPCPM_Institutions_Index::write( $rows, $read_at );
$GLOBALS['events']    = null;
$recurring            = array( 'at' => time() + 7200, 'hook' => WPCPM_Institutions_Sync::CRON_DAILY, 'args' => array() );
$GLOBALS['scheduled'] = array( $recurring );
// The sync's lock row holds the time it runs to (1.123.58, `WPCPM_Lock`): one a tick took just now.
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LOCK ] = (string) ( time() + WPCPM_Institutions_Sync::LOCK_TIMEOUT );
WPCPM_Institutions_Index::patch( 'recSEED0000000008', array( 'city' => 'Heredia' ) );
$again = array_values( array_filter( $GLOBALS['scheduled'], static function ( $event ) use ( $recurring ) { return $event !== $recurring; } ) );
ck( 'a patch while the sync holds its lock asks for one run of the sync, on its run hook, a few minutes later', array(
	count( $again ),
	isset( $again[0] ) ? $again[0]['hook'] : null,
	isset( $again[0] ) && $again[0]['at'] >= time() + 4 * MINUTE_IN_SECONDS && $again[0]['at'] <= time() + 6 * MINUTE_IN_SECONDS,
), array( 1, WPCPM_Institutions_Sync::CRON_DAILY, true ) );
ck( 'told apart from the recurring run, which it leaves as it was', array( isset( $again[0] ) && array() !== $again[0]['args'], in_array( $recurring, $GLOBALS['scheduled'], true ) ), array( true, true ) );
WPCPM_Institutions_Index::patch( 'recSEED0000000001', array( 'city' => 'Lima' ) );
ck( 'a second patch meanwhile asks for no second run', count( $GLOBALS['scheduled'] ), 2 );
ck( 'the patches are made all the same', array( WPCPM_Institutions_Index::row( 'recSEED0000000008' )['city'], WPCPM_Institutions_Index::row( 'recSEED0000000001' )['city'] ), array( 'Heredia', 'Lima' ) );

$GLOBALS['scheduled'] = array( $recurring );
unset( $GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LOCK ] );
WPCPM_Institutions_Index::patch( 'recSEED0000000008', array( 'city' => 'Cartago' ) );
$no_sync = $GLOBALS['scheduled'];
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LOCK ] = time() - WPCPM_Institutions_Sync::LOCK_TIMEOUT - 5;
WPCPM_Institutions_Index::patch( 'recSEED0000000008', array( 'city' => 'Alajuela' ) );
$stale_sync = $GLOBALS['scheduled'];
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LOCK ] = (string) ( time() + WPCPM_Institutions_Sync::LOCK_TIMEOUT );
WPCPM_Institutions_Index::patch( 'recNOPE0000000000', array( 'city' => 'Nowhere' ) );
ck( 'no run is asked for when no tick holds the lock, when its lock has run out, or when nothing was patched', array( $no_sync, $stale_sync, $GLOBALS['scheduled'] ), array( array( $recurring ), array( $recurring ), array( $recurring ) ) );
unset( $GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LOCK ] );
$GLOBALS['scheduled'] = array();

WPCPM_Institutions_Index::write( $rows, $read_at );

/* ---- stages the lists do not name ---------------------------------------- */

echo "\n=== Stages outside the lists ===\n";

WPCPM_Institutions_Index::insert( array( 'record_id' => 'recNOSTAGE0000001', 'name' => 'No stage yet', 'stage' => '' ) );
WPCPM_Institutions_Index::insert( array( 'record_id' => 'recNEWSTAGE000001', 'name' => 'Base grew a stage', 'stage' => 'Brand New Stage' ) );
WPCPM_Institutions_Index::insert( array( 'record_id' => 'recNEWSTAGE000002', 'name' => 'Base grew another', 'stage' => 'Another New Stage' ) );

$order = array_keys( WPCPM_Institutions_Index::by_stage() );
ck( 'the empty stage is last', end( $order ), '' );
ck( 'unknown stages sit after the terminal ones, sorted, before the empty group',
	array_slice( $order, -4 ),
	array( 'Revisit Later', 'Another New Stage', 'Brand New Stage', '' ) );
ck( 'by_stage() names the empty stage as \'\'', count( WPCPM_Institutions_Index::by_stage()[''] ), 1 );

/* ---- versioning ---------------------------------------------------------- */

echo "\n=== Versioning ===\n";

$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['v'] = 99;
ck( 'a version mismatch reads as empty', WPCPM_Institutions_Index::read(), array( 'v' => 1, 'read' => 0, 'rows' => array() ) );
ck( 'so rows() is empty', WPCPM_Institutions_Index::rows(), array() );
ck( 'and has() is false', WPCPM_Institutions_Index::has( 'recSEED0000000008' ), false );

$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ] = 'a string somebody stored';
ck( 'a malformed option reads as empty', WPCPM_Institutions_Index::rows(), array() );

$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ] = array( 'v' => 1, 'read' => 7, 'rows' => 'not rows' );
ck( 'a malformed rows member reads as empty', WPCPM_Institutions_Index::read(), array( 'v' => 1, 'read' => 7, 'rows' => array() ) );

// insert() on a stale version starts a fresh index rather than grafting a new row onto
// an old shape.
WPCPM_Institutions_Index::write( $rows, $read_at );
$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['v'] = 0;
WPCPM_Institutions_Index::insert( $rows['recSEED0000000008'] );
ck( 'insert() over a stale version writes a fresh index', array( WPCPM_Institutions_Index::read()['v'], count( WPCPM_Institutions_Index::rows() ) ), array( 1, 1 ) );

// The outside review of 28 Dec 2026 (F4): the site keeps the record, so insert() and patch() answer from the table
// read back, not from the write's own answer.
WPCPM_Institutions_Index::write( $rows, $read_at );
$before_drop               = serialize( $GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ] );
$GLOBALS['option_dropped'] = true;
ck( 'insert() says false for a row the table did not keep, and patch() for a change it did not keep; the index is as it was',
	array(
		WPCPM_Institutions_Index::insert( array( 'record_id' => 'recDROPPED0000001', 'name' => 'Example Dropped School', 'stage' => 'Info Sent' ) ),
		WPCPM_Institutions_Index::insert( array( 'record_id' => 'recDROPPED0000001', 'name' => 'Example Dropped School', 'stage' => 'Info Sent' ), true ),
		WPCPM_Institutions_Index::patch( 'recSEED0000000008', array( 'city' => 'A City Not Kept' ) ),
		serialize( $GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ] ) === $before_drop,
	),
	array( false, false, false, true ) );
$GLOBALS['option_dropped']    = false;
$GLOBALS['option_says_false'] = true;
ck( 'a write answered false that the table does hold counts as held: an insert, and a patch that changes nothing',
	array(
		WPCPM_Institutions_Index::insert( array( 'record_id' => 'recDROPPED0000001', 'name' => 'Example Dropped School', 'stage' => 'Info Sent' ) ),
		WPCPM_Institutions_Index::has( 'recDROPPED0000001' ),
		WPCPM_Institutions_Index::patch( 'recDROPPED0000001', array( 'stage' => 'Info Sent' ) ),
	),
	array( true, true, true ) );
$GLOBALS['option_says_false'] = false;

// The second review of 28 Dec 2026 (F): the same with a write the database dropped without saying, and this request's
// cached copy of the index kept as WordPress keeps one. Only a read back that drops the copy first is the table's.
WPCPM_Institutions_Index::write( $rows, $read_at );
$before_drop                        = serialize( $GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ] );
$GLOBALS['option_cache']            = true;
$GLOBALS['ocache']                  = array();
$GLOBALS['option_dropped_silently'] = true;
ck( 'F: insert() says false for a row the database dropped without saying, and patch() for a change it dropped; the index in the table is as it was',
	array(
		WPCPM_Institutions_Index::insert( array( 'record_id' => 'recDROPPED0000002', 'name' => 'Example Silent School', 'stage' => 'Info Sent' ) ),
		WPCPM_Institutions_Index::insert( array( 'record_id' => 'recDROPPED0000002', 'name' => 'Example Silent School', 'stage' => 'Info Sent' ), true ),
		WPCPM_Institutions_Index::patch( 'recSEED0000000008', array( 'city' => 'A City Not Kept' ) ),
		serialize( $GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ] ) === $before_drop,
	),
	array( false, false, false, true ) );
$GLOBALS['option_dropped_silently'] = false;
ck( 'F: and with the copy kept a healthy insert and a healthy patch are held: both in the table',
	array(
		WPCPM_Institutions_Index::insert( array( 'record_id' => 'recDROPPED0000002', 'name' => 'Example Silent School', 'stage' => 'Info Sent' ) ),
		WPCPM_Institutions_Index::patch( 'recSEED0000000008', array( 'city' => 'A City Kept' ) ),
		isset( $GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows']['recDROPPED0000002'] ),
		$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows']['recSEED0000000008']['city'] ?? null,
	),
	array( true, true, true, 'A City Kept' ) );
$GLOBALS['option_cache'] = false;
$GLOBALS['ocache']       = array();

// The outside review of the first fixes (ruling 1): the read back compares by value and by type. Two strings that read
// as one number are two values, so a refused change from one to the other is a change not kept.
WPCPM_Institutions_Index::write( $rows, $read_at );
$strict = array( 'record_id' => 'recSTRICT00000001', 'name' => 'Example Strict School', 'city' => '01', 'consent' => true, 'agreement' => array( 'status' => 'Not started', 'template_version' => '1000' ) );
WPCPM_Institutions_Index::insert( $strict );
$GLOBALS['option_dropped'] = true;
ck( 'Ruling 1: a refused change between two strings that read as one number is a change not kept: a cell, a cell of the agreement block and a whole row',
	array(
		WPCPM_Institutions_Index::patch( 'recSTRICT00000001', array( 'city' => '1' ) ),
		WPCPM_Institutions_Index::patch( 'recSTRICT00000001', array( 'agreement' => array( 'status' => 'Not started', 'template_version' => '1e3' ) ) ),
		WPCPM_Institutions_Index::insert( array_merge( $strict, array( 'city' => '1.0' ) ) ),
		WPCPM_Institutions_Index::row( 'recSTRICT00000001' )['city'],
		WPCPM_Institutions_Index::row( 'recSTRICT00000001' )['agreement']['template_version'],
	),
	array( false, false, false, '01', '1000' ) );
$GLOBALS['option_dropped'] = false;

// And it never refuses a healthy write. The table hands an array back through its serialized text, which keeps every
// type; and a row is shaped before it is stored, so what is compared is what was stored.
$typed = array( 'v' => 1, 'read' => 1767000000, 'on' => true, 'off' => false, 'none' => null, 'half' => 0.5, 'texts' => array( '01', '1', '1e3', '1000', ' 7', '' ), 'rows' => array( 'recSTRICT00000001' => array( 'agreement' => array( 'status' => '42', 'has_document' => false ) ) ) );
ck( 'Ruling 1: an array comes back from its serialized text with every type as it was: whole numbers, true and false, strings that read as numbers, arrays inside arrays', unserialize( serialize( $typed ) ) === $typed, true );
$GLOBALS['option_from_table'] = true;
ck( 'Ruling 1: a healthy write is held with the table handing the index back from its serialized text: an insert, the same insert again, two patches, and a row given a whole number, a word and a number where the index keeps a string, true or false, and a string',
	array(
		WPCPM_Institutions_Index::insert( array_merge( $strict, array( 'record_id' => 'recSTRICT00000002' ) ) ),
		WPCPM_Institutions_Index::insert( array_merge( $strict, array( 'record_id' => 'recSTRICT00000002' ) ) ),
		WPCPM_Institutions_Index::patch( 'recSTRICT00000002', array( 'city' => '1' ) ),
		WPCPM_Institutions_Index::patch( 'recSTRICT00000002', array( 'agreement' => array( 'status' => 'Not started', 'template_version' => '1e3' ) ) ),
		WPCPM_Institutions_Index::insert( array( 'record_id' => 'recSTRICT00000003', 'name' => 'Example Shaped School', 'city' => 12, 'consent' => 'yes', 'agreement' => array( 'status' => 42 ) ) ),
		WPCPM_Institutions_Index::row( 'recSTRICT00000002' )['city'],
		WPCPM_Institutions_Index::row( 'recSTRICT00000002' )['agreement']['template_version'],
		WPCPM_Institutions_Index::row( 'recSTRICT00000003' )['city'],
		WPCPM_Institutions_Index::row( 'recSTRICT00000003' )['consent'],
		WPCPM_Institutions_Index::row( 'recSTRICT00000003' )['agreement']['status'],
	),
	array( true, true, true, true, true, '1', '1e3', '12', true, '42' ) );
$GLOBALS['option_from_table']    = false;
$GLOBALS['option_keys_reversed'] = true;
ck( 'Ruling 1: and the order of keys is no difference at any depth: a row the table hands back with its keys in another order is the row written, for an insert and for a patch',
	array(
		WPCPM_Institutions_Index::insert( array_merge( $strict, array( 'record_id' => 'recSTRICT00000004' ) ) ),
		WPCPM_Institutions_Index::patch( 'recSTRICT00000004', array( 'agreement' => array( 'status' => 'Accepted', 'template_version' => '01' ) ) ),
		array_keys( WPCPM_Institutions_Index::row( 'recSTRICT00000004' ) )[0],
		WPCPM_Institutions_Index::row( 'recSTRICT00000004' )['agreement']['template_version'],
	),
	array( true, true, 'agreement', '01' ) );
$GLOBALS['option_keys_reversed'] = false;

// The outside review of the first fixes (ruling 2): WordPress asks two lists before an option's own cached copy, the
// names it knows absent and the options loaded at the start. Another request that read the index while there was none,
// or holds an older one, can publish its list a moment after this request's write. The read back passes those lists.
WPCPM_Institutions_Index::write( $rows, $read_at );
$index_name              = WPCPM_Institutions_Index::OPT_NAME;
$older                   = $GLOBALS['opts'][ $index_name ];
$GLOBALS['option_cache'] = true;
$GLOBALS['ocache']       = array();
$GLOBALS['lists']        = array();
$listed                  = static function ( $list, $value ) use ( $index_name ) {
	return static function () use ( $list, $value, $index_name ) { $GLOBALS['lists'][ $list ][ $index_name ] = $value; };
};

$GLOBALS['after_index_write'] = $listed( 'notoptions', true );
$inserted                     = WPCPM_Institutions_Index::insert( array( 'record_id' => 'recSTALE000000001', 'name' => 'Example Stale School', 'stage' => 'Info Sent' ) );
$GLOBALS['after_index_write'] = $listed( 'notoptions', true );
$patched                      = WPCPM_Institutions_Index::patch( 'recSTALE000000001', array( 'city' => 'A City Kept' ) );
ck( 'Ruling 2: an insert and a patch are held though another request lists the index as absent a moment after each write: the read back drops that list',
	array( $inserted, $patched, $GLOBALS['opts'][ $index_name ]['rows']['recSTALE000000001']['city'] ?? null, isset( $GLOBALS['lists']['notoptions'][ $index_name ] ) ),
	array( true, true, 'A City Kept', false ) );

$GLOBALS['after_index_write'] = $listed( 'alloptions', $older );
$inserted                     = WPCPM_Institutions_Index::insert( array( 'record_id' => 'recSTALE000000002', 'name' => 'Example Older School', 'stage' => 'Info Sent' ) );
ck( 'Ruling 2: and though another request publishes an older index among the options loaded at the start',
	array( $inserted, isset( $GLOBALS['opts'][ $index_name ]['rows']['recSTALE000000002'] ), isset( $GLOBALS['lists']['alloptions'][ $index_name ] ) ),
	array( true, true, false ) );

// A list that names the index is dropped whole, and one that does not is left alone. Neither is ever written back.
$absent                = array( 'another_option' => true );
$loaded                = array( 'blogname' => 'Example' );
$GLOBALS['cache_sets'] = array();
$dropped               = array();
foreach ( array( 'both' => array( true, true ), 'absent only' => array( true, false ), 'loaded only' => array( false, true ), 'neither' => array( false, false ) ) as $case => $names ) {
	$GLOBALS['lists'] = array(
		'notoptions' => $names[0] ? array_merge( $absent, array( $index_name => true ) ) : $absent,
		'alloptions' => $names[1] ? array_merge( $loaded, array( $index_name => $older ) ) : $loaded,
	);
	WPCPM_Institutions_Index::forget_cached();
	$dropped[ $case ] = array( $GLOBALS['lists'], WPCPM_Institutions_Index::has( 'recSTALE000000002' ) );
}
ck( 'Ruling 2: the drop deletes each list that names the index, and leaves a list that does not as it was',
	$dropped,
	array(
		'both'        => array( array(), true ),
		'absent only' => array( array( 'alloptions' => $loaded ), true ),
		'loaded only' => array( array( 'notoptions' => $absent ), true ),
		'neither'     => array( array( 'notoptions' => $absent, 'alloptions' => $loaded ), true ),
	) );
ck( 'Ruling 2: and the drop writes neither list back', $GLOBALS['cache_sets'], array() );

// The next outside review: another request changes one option and creates another, and publishes both lists, in the
// moment after the drop has read them. The older lists are not put back over the newer ones.
$GLOBALS['opts']['blogname']       = 'Example, newer';
$GLOBALS['opts']['another_option'] = 'just created';
$GLOBALS['lists']                  = array( 'notoptions' => array_merge( $absent, array( $index_name => true ) ), 'alloptions' => array_merge( $loaded, array( $index_name => $older ) ) );
$GLOBALS['after_list_read']        = array(
	'notoptions' => static function () use ( $index_name ) { $GLOBALS['lists']['notoptions'] = array( $index_name => true ); },
	'alloptions' => static function () use ( $index_name, $older ) { $GLOBALS['lists']['alloptions'] = array( $index_name => $older, 'blogname' => 'Example, newer' ); },
);
WPCPM_Institutions_Index::forget_cached();
ck( 'Ruling 2: lists another request publishes after the drop has read them are not replaced by the older ones: the changed option reads its newer value and the option just created is there',
	array( $GLOBALS['after_list_read'], get_option( 'blogname' ), get_option( 'another_option' ), $GLOBALS['lists'] ),
	array( array(), 'Example, newer', 'just created', array() ) );
unset( $GLOBALS['opts']['blogname'], $GLOBALS['opts']['another_option'] );
$GLOBALS['option_cache'] = false;
$GLOBALS['ocache']       = array();
$GLOBALS['lists']        = array();

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
