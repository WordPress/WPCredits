<?php
/**
 * The countries an Administrator adds: does one stand on every form and in its region, and does one that is taken
 * off keep its name on the records that hold it?
 *
 * The list the site was given is frozen, so a missing country is added beside it, in an option of its own. What can go
 * wrong without a word: a second spelling of a country that is listed (two entries, the schools split over both); a
 * country with no region, which nobody gets; and one taken off that leaves a school without a country.
 *
 * Run from the plugin root:  php bin/test-countries-added.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['opts']     = array();
$GLOBALS['autoload'] = array();
$GLOBALS['settings'] = array();
$GLOBALS['saves']    = true;

function __( $s, $d = null ) { return $s; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { if ( ! $GLOBALS['saves'] ) { return false; } $GLOBALS['opts'][ $k ] = $v; $GLOBALS['autoload'][ $k ] = $a; return true; }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $s ) ) ); }
/** Enough of core's for the letters below. */
function remove_accents( $s ) { return strtr( (string) $s, array( 'é' => 'e', 'É' => 'E', 'ã' => 'a', 'ô' => 'o', 'ç' => 'c', 'Å' => 'A', 'å' => 'a', 'ü' => 'u', 'í' => 'i', 'Ç' => 'C' ) ); }

class WPCPM_Mentors_Sync { public static function is_record_id( $value ) { return (bool) preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) ); } }
class WPCPM_Dashboards { public static function compare_names( $a, $b ) { return strcasecmp( remove_accents( $a ), remove_accents( $b ) ); } }
class WPCPM_Settings {
	public static function get_value( $k, $d = null ) { return $GLOBALS['settings'][ $k ] ?? $d; }
	public static function get() { return $GLOBALS['settings']; }
	/** As the real one saves this one setting: through the areas' own rule. */
	public static function patch( array $changes ) { $GLOBALS['settings']['institution_regions'] = WPCPM_Institution_Areas::clean_regions( $changes['institution_regions'], $GLOBALS['settings']['institution_regions'] ?? array() ); return $GLOBALS['settings']; }
}

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries-added.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-areas.php';

$fail = 0;
function ck( $label, $actual, $expected ) {
	global $fail;
	$ok = $actual === $expected;
	echo ( $ok ? 'ok   ' : 'FAIL ' ), $label, "\n";
	if ( ! $ok ) {
		$fail++;
		echo '       expected: ', var_export( $expected, true ), "\n       actual:   ", var_export( $actual, true ), "\n";
	}
}

/** The list the site was given, as it is stored. */
function given() {
	$row = static function ( $name ) { return array( 'name' => $name, 'manager' => '', 'email' => '', 'calendly' => '' ); };
	$GLOBALS['opts'] = array( WPCPM_Countries::OPT_NAME => array( 'v' => 1, 'read' => 1, 'rows' => array( 'recPORTUGAL000001' => $row( 'Portugal' ), 'recSAOTOME0000002' => $row( 'Sao Tome and Principe' ), 'recBOSNIA00000003' => $row( 'Bosnia and Herzegovina' ) ) ) );
}
/** The key of a name on the forms. */
function key_of( $name ) { return (string) array_search( $name, WPCPM_Countries::options(), true ); }

echo "=== Adding one ===\n";
given();
ck( 'a site with none added offers what it was given', array( WPCPM_Countries_Added::listed(), array_values( WPCPM_Countries::options() ) ), array( array(), array( 'Bosnia and Herzegovina', 'Portugal', 'Sao Tome and Principe' ) ) );
ck( 'a missing one joins the list, in its place', array( WPCPM_Countries_Added::add( 'Djibouti', 'africa' ), array_values( WPCPM_Countries::options() ) ), array( 'added', array( 'Bosnia and Herzegovina', 'Djibouti', 'Portugal', 'Sao Tome and Principe' ) ) );
$key = key_of( 'Djibouti' );
ck( 'under a key of the site\'s own, which every test of a country\'s key takes', array( 1 === preg_match( '/\ArecSite[A-Za-z0-9]{10}\z/', $key ), WPCPM_Mentors_Sync::is_record_id( $key ) ), array( true, true ) );
ck( 'its name reads back from the key', WPCPM_Countries::name_of( $key ), 'Djibouti' );
ck( 'it is in the region it was given', array( WPCPM_Institution_Areas::region_of( $key ), in_array( 'Djibouti', WPCPM_Institution_Areas::countries_by_region()['africa'], true ) ), array( 'africa', true ) );
$GLOBALS['settings']['institution_regions'] = array( $key => 'middle-east' );
ck( 'until an Administrator moves it to another, as any country', WPCPM_Institution_Areas::region_of( $key ), 'middle-east' );
ck( 'moving it back to the region it was added with leaves no move behind', array( WPCPM_Institution_Areas::clean_regions( array( 'move_country' => $key, 'move_region' => 'africa' ), array( $key => 'middle-east' ) ), WPCPM_Institution_Areas::clean_regions( array( 'move_country' => $key, 'move_region' => 'europe' ), array() ) ), array( array(), array( $key => 'europe' ) ) );
$GLOBALS['settings'] = array();
ck( 'the list the site was given is not touched, and what is added is not loaded on every page', array( count( $GLOBALS['opts'][ WPCPM_Countries::OPT_NAME ]['rows'] ), $GLOBALS['autoload'][ WPCPM_Countries_Added::OPTION ] ), array( 3, false ) );
ck( 'nobody is its contact', array( WPCPM_Countries::routing( $key ), WPCPM_Countries::contact_of( $key ) ), array( null, '' ) );

echo "=== One that is there already ===\n";
foreach ( array( 'Djibouti', 'djibouti', ' DJIBOUTI ', 'portugal', 'São Tomé & Príncipe', 'Bosnia & Herzegovina', 'Bosnia-Herzegovina' ) as $again ) {
	ck( 'is not added twice: ' . $again, array( WPCPM_Countries_Added::add( $again, 'africa' ), count( WPCPM_Countries::options() ) ), array( 'listed', 4 ) );
}
ck( 'and the list\'s own name of it can be told', array( WPCPM_Countries_Added::known( 'São Tomé & Príncipe' ), WPCPM_Countries_Added::known( 'Greenland' ) ), array( 'Sao Tome and Principe', '' ) );

echo "=== What is refused ===\n";
ck( 'no name, no letters, too long, markup', array( WPCPM_Countries_Added::add( '  ', 'africa' ), WPCPM_Countries_Added::add( '12345', 'africa' ), WPCPM_Countries_Added::add( str_repeat( 'Example', 12 ), 'africa' ), WPCPM_Countries_Added::add( 'Example <b>Land', 'africa' ) ), array( 'no-name', 'letters', 'long', 'letters' ) );
ck( 'no region, or one that is none: nobody would get what comes from there', array( WPCPM_Countries_Added::add( 'Greenland', '' ), WPCPM_Countries_Added::add( 'Greenland', 'arctic' ) ), array( 'no-region', 'no-region' ) );
ck( 'nothing of that was kept', count( WPCPM_Countries::options() ), 4 );
ck( 'a name is written as the list\'s are', array( WPCPM_Countries_Added::add( 'FAROE ISLANDS', 'europe' ), '' !== key_of( 'Faroe Islands' ), WPCPM_Countries_Added::add( 'isle of example', 'europe' ), '' !== key_of( 'Isle of Example' ), WPCPM_Countries_Added::add( 'Curaçao', 'latin-america' ), '' !== key_of( 'Curaçao' ) ), array( 'added', true, 'added', true, 'added', true ) );

echo "=== Taking one off ===\n";
ck( 'the added ones are listed A to Z, with their region', array_map( static function ( $row ) { return array( $row['name'], $row['region'] ); }, array_values( WPCPM_Countries_Added::listed() ) ), array( array( 'Curaçao', 'latin-america' ), array( 'Djibouti', 'africa' ), array( 'Faroe Islands', 'europe' ), array( 'Isle of Example', 'europe' ) ) );
ck( 'one press takes it off every form', array( WPCPM_Countries_Added::remove( $key ), key_of( 'Djibouti' ), array_key_exists( $key, WPCPM_Countries_Added::listed() ), array_key_exists( $key, WPCPM_Countries::all() ) ), array( 'removed', '', false, false ) );
ck( 'a record that holds it still has its name and its region', array( WPCPM_Countries::name_of( $key ), WPCPM_Institution_Areas::region_of( $key ) ), array( 'Djibouti', 'africa' ) );
ck( 'a second press says it is not there, and so does one for a country the site was given', array( WPCPM_Countries_Added::remove( $key ), WPCPM_Countries_Added::remove( 'recPORTUGAL000001' ), WPCPM_Countries_Added::remove( '' ), key_of( 'Portugal' ) ), array( 'unknown', 'unknown', 'unknown', 'recPORTUGAL000001' ) );
ck( 'added again it is the same one, under the same key, in the region given now', array( WPCPM_Countries_Added::add( 'Djibouti', 'middle-east' ), key_of( 'Djibouti' ), WPCPM_Institution_Areas::region_of( $key ) ), array( 'added', $key, 'middle-east' ) );

WPCPM_Countries_Added::remove( $key );
ck( 'the record that holds it is still offered it, and no other', array( WPCPM_Countries::options( $key )[ $key ] ?? '', isset( WPCPM_Countries::options()[ $key ] ), isset( WPCPM_Countries::options( 'recPORTUGAL000001' )[ $key ] ) ), array( 'Djibouti', false, false ) );
ck( 'in its place in the list', array_search( $key, array_keys( WPCPM_Countries::options( $key ) ), true ), array_search( 'Djibouti', array_values( WPCPM_Countries::options( $key ) ), true ) );
ck( 'what is no country adds nothing', array( count( WPCPM_Countries::options( 'recNOTHING0000001' ) ), count( WPCPM_Countries::options( 'x' ) ) ), array( count( WPCPM_Countries::options() ), count( WPCPM_Countries::options() ) ) );
$GLOBALS['settings']['institution_regions'] = array( $key => 'asia', 'recPORTUGAL000001' => 'africa' );
ck( 'added again, the region chosen now counts, not one it was moved to before; other countries\' moves stay', array( WPCPM_Countries_Added::add( 'Djibouti', 'africa' ), WPCPM_Institution_Areas::region_of( $key ), $GLOBALS['settings']['institution_regions'] ), array( 'added', 'africa', array( 'recPORTUGAL000001' => 'africa' ) ) );
$GLOBALS['settings'] = array();

echo "=== Other names of one that is there ===\n";
given();
foreach ( array( "Ivory Coast (Côte d\u{2019}Ivoire)", 'United States', 'United Kingdom', 'United Arab Emirates', 'Democratic Republic of the Congo', 'Republic of the Congo', 'Myanmar (Burma)', 'Turkey' ) as $n => $name ) {
	$GLOBALS['opts'][ WPCPM_Countries::OPT_NAME ]['rows'][ sprintf( 'recOTHERNAME%05d', $n ) ] = array( 'name' => $name, 'manager' => '', 'email' => '', 'calendly' => '' );
}
foreach ( array( 'Ivory Coast' => 'Ivory Coast', "Côte d'Ivoire" => 'Ivory Coast', 'Burma' => 'Myanmar', 'USA' => 'United States', 'U.S.A.' => 'United States', 'usa' => 'United States', 'United States of America' => 'United States', 'UK' => 'United Kingdom', 'UAE' => 'United Arab Emirates', 'DRC' => 'Democratic Republic of the Congo', 'Türkiye' => 'Turkey', 'TURKIYE' => 'Turkey' ) as $typed => $starts ) {
	ck( 'is not added beside the one the list has: ' . $typed, array( WPCPM_Countries_Added::add( $typed, 'africa' ), strpos( WPCPM_Countries_Added::known( $typed ), $starts ) ), array( 'listed', 0 ) );
}
WPCPM_Countries_Added::add( 'Exampleland (Examplia)', 'asia' );
$two = key_of( 'Exampleland (Examplia)' );
WPCPM_Countries_Added::remove( $two );
ck( 'one with two names that was taken off comes back under its key when one of the two is typed', array( WPCPM_Countries_Added::add( 'Examplia', 'asia' ), count( WPCPM_Countries_Added::every() ), key_of( 'Exampleland (Examplia)' ) ), array( 'added', 1, $two ) );
given();
WPCPM_Countries_Added::add( "T\u{fc}rkiye", 'europe' );
ck( 'an added country is known by its other name whichever of the two was added', array( WPCPM_Countries_Added::add( 'Turkey', 'europe' ), WPCPM_Countries_Added::known( 'Turkey' ), count( WPCPM_Countries_Added::every() ) ), array( 'listed', "T\u{fc}rkiye", 1 ) );
WPCPM_Countries_Added::remove( key_of( "T\u{fc}rkiye" ) );
WPCPM_Countries_Added::add( 'Turkey', 'asia' );
ck( 'and one that comes back under its other name keeps the name its records have', array_column( WPCPM_Countries_Added::every(), 'name' ), array( "T\u{fc}rkiye" ) );
given();
WPCPM_Countries_Added::add( 'Turkiye', 'asia' );
WPCPM_Countries_Added::remove( key_of( 'Turkiye' ) );
WPCPM_Countries_Added::add( "T\u{fc}rkiye", 'asia' );
ck( 'while the same name typed again, now with its accent, corrects it', array_column( WPCPM_Countries_Added::every(), 'name' ), array( "T\u{fc}rkiye" ) );
given();
foreach ( array( 'UK' => 'United Kingdom', 'u.k.' => 'United Kingdom', 'USA' => 'United States', 'us' => 'United States', 'UAE' => 'United Arab Emirates', 'DRC' => 'Democratic Republic of the Congo' ) as $typed => $full ) {
	ck( 'a country typed by its short name goes on the forms by its full one: ' . $typed, array( WPCPM_Countries_Added::add( $typed, 'europe' ), in_array( $full, WPCPM_Countries::options(), true ), in_array( WPCPM_Countries_Added::known( $typed ), array( $full ), true ) ), array( in_array( $typed, array( 'u.k.', 'us' ), true ) ? 'listed' : 'added', true, true ) );
}
given();
$GLOBALS['opts'][ WPCPM_Countries_Added::OPTION ] = array( 'recSITE0000000001' => array( 'name' => 'Uk', 'region' => 'europe', 'off' => true ) );
ck( 'one that an earlier version stored by its short name takes the full one when it comes back', array( WPCPM_Countries_Added::add( 'United Kingdom', 'europe' ), key_of( 'United Kingdom' ), count( WPCPM_Countries_Added::every() ) ), array( 'added', 'recSITE0000000001', 1 ) );
given();
foreach ( array( 'Turkey', 'Czech Republic', 'Congo (DRC)', 'China', 'Korea (South)' ) as $name ) {
	WPCPM_Countries_Added::add( $name, 'asia' );
}
ck( 'a second name typed in brackets is read too, and so is the one the list has in them', array_map( array( 'WPCPM_Countries_Added', 'known' ), array( "Turkey (T\u{fc}rkiye)", "T\u{fc}rkiye (Turkey)", 'Czechia (Czech Republic)', 'Democratic Republic of the Congo', 'DRC', 'Congo (Kinshasa)' ) ), array( 'Turkey', 'Turkey', 'Czech Republic', 'Congo (DRC)', 'Congo (DRC)', 'Congo (DRC)' ) );
given();
foreach ( array( "Ivory Coast (C\u{f4}te d'Ivoire)", 'Eswatini (Swaziland)', 'United Arab Emirates', 'United Kingdom', 'Democratic Republic of the Congo', 'Republic of the Congo' ) as $name ) {
	WPCPM_Countries_Added::add( $name, 'africa' );
}
ck( 'and so are two names that stand the other way round, a short one with its points, and a name that is turned over', array_map( array( 'WPCPM_Countries_Added', 'known' ), array( "Cote d'Ivoire (Ivory Coast)", 'Swaziland (Eswatini)', 'U.A.E.', 'GB', 'D.R.C.', 'D.R. Congo', 'Congo, Republic of the', 'Congo, Democratic Republic of the', 'Congo' ) ), array( "Ivory Coast (C\u{f4}te d'Ivoire)", 'Eswatini (Swaziland)', 'United Arab Emirates', 'United Kingdom', 'Democratic Republic of the Congo', 'Democratic Republic of the Congo', 'Republic of the Congo', 'Democratic Republic of the Congo', '' ) );
given();
foreach ( array( 'Turkey', 'Czech Republic', 'Congo (DRC)', 'China', 'Korea (South)' ) as $name ) {
	WPCPM_Countries_Added::add( $name, 'asia' );
}
ck( 'while brackets that tell one place from another, or say what it belongs to, make no two places one', array_map( array( 'WPCPM_Countries_Added', 'known' ), array( 'Congo', 'Congo (Brazzaville)', 'Republic of the Congo', 'Hong Kong (China)', 'Korea (North)' ) ), array( '', '', '', '', '' ) );
given();
foreach ( array( 'Democratic Republic of the Congo', 'Republic of the Congo' ) as $name ) {
	WPCPM_Countries_Added::add( $name, 'africa' );
}
ck( 'the Democratic Republic of the Congo is known by the short ways to write it, and Congo alone is neither of the two', array_map( array( 'WPCPM_Countries_Added', 'known' ), array( 'Congo (Democratic Republic)', 'Congo, Dem. Rep.', 'Congo (DR)', 'Congo' ) ), array( 'Democratic Republic of the Congo', 'Democratic Republic of the Congo', 'Democratic Republic of the Congo', '' ) );
given();
ck( 'a country whose name only begins like another is its own', array( WPCPM_Countries_Added::known( 'Congo Example' ), WPCPM_Countries_Added::known( 'United' ) ), array( '', '' ) );
given();
WPCPM_Countries_Added::add( 'Djibouti', 'africa' );
$key = key_of( 'Djibouti' );

echo "=== What is stored wrong, or not saved ===\n";
$GLOBALS['saves'] = false;
ck( 'a save that fails is said', array( WPCPM_Countries_Added::add( 'Greenland', 'north-america' ), WPCPM_Countries_Added::remove( $key ) ), array( 'failed', 'failed' ) );
$GLOBALS['saves'] = true;
foreach ( array( 'nonsense', array( 'x' => 'y' ), array( 'recSITE0000000001' => array( 'name' => '' ) ), array( 'not a key' => array( 'name' => 'Example Land', 'region' => 'africa' ) ), array( 'recSITE0000000001' => array( 'name' => array( 'x' ), 'region' => 'africa' ) ) ) as $stored ) {
	$GLOBALS['opts'][ WPCPM_Countries_Added::OPTION ] = $stored;
	ck( 'a malformed value adds nothing and breaks nothing', array( WPCPM_Countries_Added::listed(), count( WPCPM_Countries::options() ) ), array( array(), 3 ) );
}
given();
WPCPM_Countries_Added::add( 'Djibouti', 'africa' );
$GLOBALS['opts'][ WPCPM_Countries::OPT_NAME ]['rows']['recDJIBOUTI000004'] = array( 'name' => 'Djibouti', 'manager' => '', 'email' => '', 'calendly' => '' );
ck( 'one that the site\'s own list has too is offered once, as the site\'s own', array_keys( WPCPM_Countries::options(), 'Djibouti', true ), array( 'recDJIBOUTI000004' ) );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
