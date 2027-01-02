<?php
/**
 * The options a page asks for many times are taken apart once (1.123.186), and a write in the same request is seen.
 *
 * What each block pins, and why it is worth pinning:
 *
 * - **Many questions, one reading.** A school's roster, the list of institutions, the countries, the settings and the two name
 *   lists a student's row is read through were unserialized on every question: six hundred times on a page of the
 *   Administrator Dashboard, forty thousand on a mentor's list of 85 students.
 * - **A write is seen at once.** The nightly jobs and WP-CLI write and read in one process, so each memory is asked again after
 *   `update_option()`, after `delete_option()`, after the cached copy is let go of, and on another site of a network.
 * - **Nothing is kept where it cannot be checked:** with a filter that answers for the option, and without an object cache.
 *
 * Run from the plugin root:  php bin/test-read-once.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

require __DIR__ . '/stubs/options-cached.php';

function __( $text, $domain = null ) { return $text; }
function add_action() {}
function add_filter() {}
function apply_filters( $hook, $value ) { return $value; }
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function remove_accents( $text ) { return $text; }

$root = dirname( __DIR__ ) . '/includes/';
require_once $root . 'class-wpcpm-settings.php';
require_once $root . 'class-wpcpm-cohort.php';
require_once $root . 'class-wpcpm-roster-index.php';
require_once $root . 'class-wpcpm-airtable.php';
require_once $root . 'modules/class-wpcpm-people-keys.php';
require_once $root . 'modules/class-wpcpm-countries.php';
require_once $root . 'modules/class-wpcpm-institutions-index.php';
require_once $root . 'modules/class-wpcpm-mentors-sync.php';

$fail = 0;
function ck( $what, $got, $want ) {
	global $fail;
	$ok    = $got === $want;
	$fail += $ok ? 0 : 1;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n" . ( $ok ? '' : '       got  ' . var_export( $got, true ) . "\n       want " . var_export( $want, true ) . "\n" );
}

const SCHOOL = 'rec1234567890SCHL';
const OTHER  = 'rec1234567890OTHR';

/** The rows of a school's roster as stored, by the names given. */
function roster( array $names ) {
	$rows = array();
	foreach ( $names as $at => $name ) {
		$rows[ 'recROW000000000' . sprintf( '%02d', $at ) ] = array( 'name' => $name );
	}
	return array( 'v' => WPCPM_Roster_Index::VERSION, 'read' => 5, 'rows' => $rows );
}
/** The list of institutions as stored. */
function schools( array $names ) {
	$rows = array();
	foreach ( $names as $record => $name ) {
		$rows[ $record ] = array( 'name' => $name );
	}
	return array( 'v' => WPCPM_Institutions_Index::VERSION, 'read' => 5, 'rows' => $rows );
}
/** Ask the same thing many times; what each answer was, once each. */
function asked( callable $question, $times = 50 ) {
	$answers = array();
	for ( $i = 0; $i < $times; $i++ ) {
		$answers[] = $question();
	}
	return array_values( array_unique( $answers, SORT_REGULAR ) );
}

echo "=== A school's roster ===\n";

$option  = WPCPM_Roster_Index::option_name( SCHOOL );
$names   = static function () { return array_column( WPCPM_Roster_Index::rows( SCHOOL ), 'name' ); };
update_option( $option, roster( array( 'One', 'Two' ) ), false );
$answers = array();
$times   = taken_apart_by( $option, static function () use ( $names, &$answers ) { $answers = asked( $names ); } );
ck( 'fifty questions about a roster take it apart once', array( $times, $answers ), array( 1, array( array( 'One', 'Two' ) ) ) );
update_option( $option, roster( array( 'One', 'Two', 'Three' ) ), false );
ck( 'a roster written in the same request is the one read next', $names(), array( 'One', 'Two', 'Three' ) );
delete_option( $option );
ck( 'and one deleted is empty', $names(), array() );
update_option( $option, roster( array( 'Four' ) ), false );
ck( 'and one written again after that is read', $names(), array( 'Four' ) );

// Another process wrote it: the site lets go of its copy and reads the table again, as `forget_cached()` does for the list of institutions.
$GLOBALS['table'][1][ $option ] = serialize( roster( array( 'Five' ) ) );
ck( 'what another process wrote is not seen while WordPress holds its own copy, as before', $names(), array( 'Four' ) );
wp_cache_delete( $option, 'options' );
ck( 'and is seen as soon as that copy is let go of', $names(), array( 'Five' ) );

$GLOBALS['site'] = 2;
ck( 'on another site of a network the roster is that site\'s', $names(), array() );
update_option( $option, roster( array( 'Six' ) ), false );
ck( 'with what that site holds', $names(), array( 'Six' ) );
$GLOBALS['site'] = 1;
ck( 'and back on the first one it is the first one\'s', $names(), array( 'Five' ) );

// The rosters of many schools, each an option of its own, fetched together before a list reads them.
$many = array( SCHOOL, OTHER, 'recSCHOOLNONE0001', 'not a record', '' );
foreach ( array( SCHOOL, OTHER ) as $school ) { $GLOBALS['table'][1][ WPCPM_Roster_Index::option_name( $school ) ] = serialize( roster( array( $school ) ) ); }
$GLOBALS['cache'][1]['options'] = array();
wp_load_alloptions();
$GLOBALS['option_queries'] = 0;
WPCPM_Roster_Index::prime( $many );
$each = array_map( static function ( $school ) { return array_column( WPCPM_Roster_Index::rows( $school ), 'name' ); }, $many );
ck( 'the rosters of many schools come in one query, the ones not written yet among them', array( $GLOBALS['option_queries'], $each ), array( 1, array( array( SCHOOL ), array( OTHER ), array(), array(), array() ) ) );
WPCPM_Roster_Index::prime( $many );
ck( 'and asked for again in none', $GLOBALS['option_queries'], 1 );
update_option( WPCPM_Roster_Index::option_name( OTHER ), roster( array( 'Written after' ) ), false );
ck( 'and one written after that is the one read', array_column( WPCPM_Roster_Index::rows( OTHER ), 'name' ), array( 'Written after' ) );

echo "\n=== The list of institutions ===\n";

$list  = WPCPM_Institutions_Index::OPT_NAME;
$names = static function () { return array_column( WPCPM_Institutions_Index::rows(), 'name' ); };
update_option( $list, schools( array( SCHOOL => 'A school' ) ), false );
$times = taken_apart_by( $list, static function () use ( $names, &$answers ) { $answers = asked( $names ); } );
ck( 'fifty questions take the list apart once', array( $times, $answers ), array( 1, array( array( 'A school' ) ) ) );
update_option( $list, schools( array( SCHOOL => 'A school', OTHER => 'Another' ) ), false );
ck( 'a school added in the same request is on it', $names(), array( 'A school', 'Another' ) );
$GLOBALS['table'][1][ $list ] = serialize( schools( array( OTHER => 'Renamed' ) ) );
WPCPM_Institutions_Index::forget_cached();
ck( 'and forget_cached() still means a fresh reading', $names(), array( 'Renamed' ) );

echo "\n=== The countries ===\n";

$list  = WPCPM_Countries::OPT_NAME;
$names = static function () { return array_column( WPCPM_Countries::read()['rows'], 'name' ); };
$rows  = static function ( $name ) { return array( 'v' => WPCPM_Countries::VERSION, 'read' => 5, 'rows' => array( SCHOOL => array( 'name' => $name ) ) ); };
update_option( $list, $rows( 'Poland' ), false );
$times = taken_apart_by( $list, static function () use ( $names, &$answers ) { $answers = asked( $names ); } );
ck( 'fifty questions take the countries apart once', array( $times, $answers ), array( 1, array( array( 'Poland' ) ) ) );
update_option( $list, $rows( 'Spain' ), false );
ck( 'and a country written in the same request is read', $names(), array( 'Spain' ) );

echo "\n=== The settings ===\n";

$GLOBALS['loaded'][ WPCPM_Settings::OPT_NAME ] = true;
ck( 'with nothing stored, the settings are the defaults', WPCPM_Settings::get(), WPCPM_Settings::defaults() );
update_option( WPCPM_Settings::OPT_NAME, array( 'tutor_turns' => 7 ) );
$turns = static function () { return array( WPCPM_Settings::get_value( 'tutor_turns' ), WPCPM_Settings::get_value( 'handbook_limit' ) ); };
$times = taken_apart_by( WPCPM_Settings::OPT_NAME, static function () use ( $turns, &$answers ) { $answers = asked( $turns ); } );
ck( 'a hundred questions about settings take them apart once, with the defaults under what is stored', array( $times, $answers ), array( 1, array( array( 7, 20 ) ) ) );
update_option( WPCPM_Settings::OPT_NAME, array( 'tutor_turns' => 9, 'handbook_limit' => 3 ) );
ck( 'and a setting saved in the same request is the one read next', $turns(), array( 9, 3 ) );

echo "\n=== The names a student's row is read through ===\n";

$index = WPCPM_Institutions_Index::OPT_NAME;
$names = static function () { return array( WPCPM_Mentors_Sync::resolve_stored( SCHOOL, 'institutions' ), WPCPM_Mentors_Sync::resolve_stored( OTHER, 'institutions' ) ); };
update_option( WPCPM_Mentors_Sync::OPT_LOOKUPS, array( 'v' => WPCPM_Mentors_Sync::LOOKUPS_VERSION, 'institutions' => array( SCHOOL => 'Stored name' ), 'teams' => array() ), false );
update_option( $index, schools( array( OTHER => 'On the site' ) ), false );
$lookups = 0;
$times   = taken_apart_by( $index, static function () use ( $names, &$answers, &$lookups ) {
	$lookups = taken_apart_by( WPCPM_Mentors_Sync::OPT_LOOKUPS, static function () use ( $names, &$answers ) { $answers = asked( $names ); } );
} );
ck( 'a hundred names take both lists apart once', array( $times, $lookups, $answers ), array( 1, 1, array( array( 'Stored name', 'On the site' ) ) ) );
update_option( $index, schools( array( SCHOOL => 'Renamed', OTHER => 'On the site' ) ), false );
ck( 'a school renamed on the site in the same request has its new name', $names(), array( 'Renamed', 'On the site' ) );
update_option( $index, schools( array() ), false );
update_option( WPCPM_Mentors_Sync::OPT_LOOKUPS, array( 'v' => WPCPM_Mentors_Sync::LOOKUPS_VERSION, 'institutions' => array( OTHER => 'Stored later' ), 'teams' => array() ), false );
ck( 'and stored names written in the same request are read', $names(), array( '', 'Stored later' ) );
delete_option( WPCPM_Mentors_Sync::OPT_LOOKUPS );
update_option( $index, schools( array( OTHER => 'On the site' ) ), false );
$times = taken_apart_by( $index, static function () use ( $names, &$answers ) { $answers = asked( $names ); } );
ck( 'with no stored names at all, which is a thing WordPress remembers too, the list is still taken apart once', array( $times, $answers ), array( 1, array( array( '', 'On the site' ) ) ) );

echo "\n=== What the posts say ===\n";

$GLOBALS['last_changed'] = '0.1 100';
$asked                   = 0;
$question                = static function ( $what ) use ( &$asked ) {
	return WPCPM_Read_Once::posts( $what, static function () use ( &$asked, $what ) { ++$asked; return $what . ' ' . $asked; } );
};
ck( 'two questions asked many times are each worked out once', array( asked( static function () use ( $question ) { return $question( 'one' ); } ), asked( static function () use ( $question ) { return $question( 'two' ); } ) ), array( array( 'one 1' ), array( 'two 2' ) ) );
$GLOBALS['last_changed'] = '0.2 100';
ck( 'after a write to any post, which moves that value, each is worked out again', array( $question( 'one' ), $question( 'two' ), $question( 'one' ) ), array( 'one 3', 'two 4', 'one 3' ) );
WPCPM_Read_Once::forget_posts();
ck( 'and after a writer let go of the copies', $question( 'one' ), 'one 5' );
$nothing = 0;
$none    = static function () use ( &$nothing ) { ++$nothing; return null; };
WPCPM_Read_Once::posts( 'none', $none );
WPCPM_Read_Once::posts( 'none', $none );
ck( 'an answer of nothing is an answer, kept as any other', $nothing, 1 );
ck( 'an answer a write was made under is not kept for the posts as they are after it', array(
	WPCPM_Read_Once::posts( 'writes', static function () use ( $question ) { $GLOBALS['last_changed'] = '0.3 100'; $question( 'one' ); return 'from before'; } ),
	WPCPM_Read_Once::posts( 'writes', static function () { return 'from after'; } ),
), array( 'from before', 'from after' ) );
$GLOBALS['last_changed'] = '0.4 100';
WPCPM_Read_Once::posts_found( array( 'found' => 'on the way', 'one' => 'on the way' ), '0.4 100' );
ck( 'answers found on the way by a reading of many posts are given with no question asked', array( $question( 'found' ), $question( 'one' ) ), array( 'on the way', 'on the way' ) );
WPCPM_Read_Once::posts_found( array( 'found' => 'later' ), '0.4 100' );
ck( 'an answer already there stays', $question( 'found' ), 'on the way' );
$GLOBALS['last_changed'] = '0.5 100';
WPCPM_Read_Once::posts_found( array( 'found' => 'from before the write' ), '0.4 100' );
$found_after = $question( 'found' );
ck( 'and none is taken from a reading a write came after', str_starts_with( $found_after, 'found ' ), true );
WPCPM_Read_Once::posts_found( array( 'one' => 'from before the write' ), '0.4 100' );
ck( 'and such a reading leaves the answers given since alone', $question( 'found' ), $found_after );
$asked                   = 6;
$GLOBALS['last_changed'] = '';
ck( 'and where WordPress does not say when a post was written, nothing is kept', array( $question( 'one' ), $question( 'one' ) ), array( 'one 7', 'one 8' ) );

echo "\n=== What other values make ===\n";

$asked = 0;
$made  = static function ( $what, array $from ) use ( &$asked ) {
	return WPCPM_Read_Once::made( $what, $from, static function () use ( &$asked, $from ) { ++$asked; return array_merge( ...$from ); } );
};
ck( 'a thing made of two lists is made once while they are the same', array( asked( static function () use ( $made ) { return $made( 'both', array( array( 1 ), array( 2 ) ) ); } ), $asked ), array( array( array( 1, 2 ) ), 1 ) );
ck( 'and made again when one of them is not', array( $made( 'both', array( array( 1 ), array( 3 ) ) ), $made( 'both', array( array( '1' ), array( 3 ) ) ), $asked ), array( array( 1, 3 ), array( '1', 3 ), 3 ) );

echo "\n=== Where nothing may be kept ===\n";

$asked = 0;
$GLOBALS['filters'][ 'pre_option_' . $index ] = static function () use ( &$asked ) { ++$asked; return schools( array( OTHER => 'From a filter ' . $asked ) ); };
ck( 'an option a filter answers for is asked for each time', array( WPCPM_Institutions_Index::rows()[ OTHER ]['name'], WPCPM_Institutions_Index::rows()[ OTHER ]['name'] ), array( 'From a filter 1', 'From a filter 2' ) );
$GLOBALS['filters'] = array();
ck( 'and once the filter is gone the stored list is back', $names(), array( '', 'On the site' ) );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );

exit( $fail ? 1 : 0 );
