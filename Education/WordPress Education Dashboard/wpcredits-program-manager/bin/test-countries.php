<?php
/**
 * Does the site's list of countries route an institution to the right program manager?
 *
 * The list is what the applicant acknowledgement embeds a booking link from, what the
 * pipeline prints a country's name from, and what every form that asks for a country offers.
 * Its readers are pinned here, and so is the seed fixture's arithmetic: 196 countries, 58 with
 * no contact, and every one an institution names resolving to a name.
 *
 * Nothing writes the list on the site, so the checks store it as it stands there. The manager
 * values are synthetic - the seed fixture carries none, on purpose.
 *
 * Run from the plugin root:  php bin/test-countries.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['opts']     = array();
$GLOBALS['autoload'] = array();
$GLOBALS['settings'] = array();
$GLOBALS['queue']    = array();
$GLOBALS['reads']    = array();

class WP_Error {
	private $code, $message;
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}

function get_user_by( $by, $value ) {
	if ( 'email' !== $by ) { return false; }
	$by_email = isset( $GLOBALS['accounts_by_email'] ) ? (array) $GLOBALS['accounts_by_email'] : array();
	if ( ! isset( $by_email[ $value ] ) ) { return false; }
	$u = new stdClass();
	$u->display_name = $by_email[ $value ];
	return $u;
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
/**
 * Strips what the real one strips, so a junk address does not become a valid-looking one
 * by accident here and get asserted as kept.
 */
function sanitize_email( $e ) {
	$e = (string) $e;

	if ( strlen( $e ) < 3 || false === strpos( $e, '@', 1 ) || substr_count( $e, '@' ) > 1 ) {
		return '';
	}

	list( $local, $domain ) = explode( '@', $e, 2 );

	$local  = preg_replace( '/[^a-zA-Z0-9!#$%&\'*+\/=?^_`{|}~\.\[\]-]/', '', $local );
	$domain = preg_replace( '/[^a-zA-Z0-9\.\-]/', '', $domain );

	return ( '' === $local || '' === $domain ) ? '' : $local . '@' . $domain;
}
function is_email( $e ) { return false !== filter_var( (string) $e, FILTER_VALIDATE_EMAIL ) ? $e : false; }
/**
 * Honors the protocol allowlist, as the real one does.
 *
 * A pass-through stub would make the "a javascript: booking link is refused" assertion
 * pass no matter what the class did.
 */
function esc_url_raw( $u, $protocols = null ) {
	$u = trim( (string) $u );

	if ( '' === $u ) {
		return '';
	}

	$scheme = strtolower( (string) parse_url( $u, PHP_URL_SCHEME ) );

	if ( null === $protocols ) {
		$protocols = array( 'http', 'https', 'mailto' );
	}

	return in_array( $scheme, (array) $protocols, true ) ? $u : '';
}
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; $GLOBALS['autoload'][ $k ] = $a; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }

/* ---- the other pieces, to their contracts ------------------------------- */

if ( ! class_exists( 'WPCPM_Settings' ) ) {
	class WPCPM_Settings {
		public static function get() { return $GLOBALS['settings']; }
	}
}

if ( ! class_exists( 'WPCPM_Mentors_Sync' ) ) {
	class WPCPM_Mentors_Sync {
		public static function is_record_id( $value ) {
			return (bool) preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) );
		}
	}
}

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries-added.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries.php';

/**
 * The real client with the one method that would reach the network replaced.
 *
 * Hands out canned answers in order and remembers what was asked for, so the suite can
 * assert the table and the exact field list. An empty queue is a mistake in the test,
 * not in the code, so it throws rather than inventing an answer.
 */
class WPCPM_Countries_Test_Airtable extends WPCPM_Airtable {
	public function fetch_all( $table, array $args = array() ) {
		$GLOBALS['reads'][] = array( 'table' => $table, 'args' => $args );

		if ( empty( $GLOBALS['queue'] ) ) {
			throw new Exception( 'fetch_all() called with nothing queued: ' . $table );
		}

		return array_shift( $GLOBALS['queue'] );
	}
}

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
 * One Airtable record, in the shape `fetch_all()` returns.
 *
 * @param string $id     Record ID.
 * @param array  $fields Cells, as the REST API would send them.
 * @return array
 */
function rec( $id, array $fields ) {
	return array( 'id' => $id, 'createdTime' => '2026-01-01T00:00:00.000Z', 'fields' => $fields );
}

$empty_shape = array( 'v' => 1, 'read' => 0, 'rows' => array() );

/* ---- the stored shape --------------------------------------------------- */

echo "=== The stored shape ===\n";

ck( 'the option name is the one the spec lists', WPCPM_Countries::OPT_NAME, 'wpcpm_countries' );
ck( 'and the shape is version 1', WPCPM_Countries::VERSION, 1 );

ck( 'read() is the empty shape when nothing is stored', WPCPM_Countries::read(), $empty_shape );
ck( 'all() is empty', WPCPM_Countries::all(), array() );
ck( 'name_of() is empty for any ID', WPCPM_Countries::name_of( 'recAAAAAAAAAAAAAA' ), '' );
ck( 'routing() is null', WPCPM_Countries::routing( 'recAAAAAAAAAAAAAA' ), null );
ck( 'contact_of() is empty', WPCPM_Countries::contact_of( 'recAAAAAAAAAAAAAA' ), '' );
ck( 'gaps() is empty, not an error', WPCPM_Countries::gaps(), array() );
ck( 'options() is empty', WPCPM_Countries::options(), array() );

$GLOBALS['opts']['wpcpm_countries'] = array( 'v' => 0, 'read' => 5, 'rows' => array( 'recAAAAAAAAAAAAAA' => array( 'name' => 'Old', 'manager' => '', 'email' => '', 'calendly' => '' ) ) );
ck( 'a map written by another version is discarded on read', WPCPM_Countries::read(), $empty_shape );
ck( 'so its rows are not shown', WPCPM_Countries::name_of( 'recAAAAAAAAAAAAAA' ), '' );

$GLOBALS['opts']['wpcpm_countries'] = 'not an array';
ck( 'and so is a stored value that is not an array', WPCPM_Countries::read(), $empty_shape );

$GLOBALS['opts']['wpcpm_countries'] = array( 'v' => 1 );
ck( 'a versioned option with no rows reads as no rows', WPCPM_Countries::read(), $empty_shape );

unset( $GLOBALS['opts']['wpcpm_countries'] );

/**
 * Keep a list of countries, in the shape the site's own holds.
 *
 * @param array $rows Record ID => name, contact, address and booking link.
 */
function keep_countries( array $rows ) {
	$kept = array();

	foreach ( $rows as $id => $row ) {
		$kept[ $id ] = array_combine( array( 'name', 'manager', 'email', 'calendly' ), $row );
	}

	$GLOBALS['opts']['wpcpm_countries'] = array( 'v' => 1, 'read' => 1000, 'rows' => $kept );
}

keep_countries(
	array(
		'recAAAAAAAAAAAAAA' => array( 'Turkey', 'recTEAM0000000001', 'manager.one@example.test', 'https://calendly.example.test/manager-one' ),
		// A name and nothing else: a routing gap.
		'recBBBBBBBBBBBBBB' => array( 'Singapore', '', '', '' ),
		// A contact with no address or link yet: a contact, not a gap.
		'recCCCCCCCCCCCCCC' => array( 'Chile', 'recTEAM0000000002', '', '' ),
		'recDDDDDDDDDDDDDD' => array( 'Denmark', 'recTEAM0000000003', '', '' ),
		'recEEEEEEEEEEEEEE' => array( 'Zimbabwe', '', '', '' ),
		// A contact held by name.
		'recFFFFFFFFFFFFFF' => array( 'Finland', 'Manager Two', 'two@example.test', 'https://calendly.example.test/manager-two' ),
		'recGGGGGGGGGGGGGG' => array( 'Ghana', 'recTEAM0000000004', 'four@example.test', 'https://calendly.example.test/manager-four' ),
	)
);

$kept = serialize( $GLOBALS['opts']['wpcpm_countries'] );

/* ---- the readers -------------------------------------------------------- */

echo "\n=== name_of(), routing(), contact_of(), gaps(), options() ===\n";

ck( 'name_of() resolves a country with a contact', WPCPM_Countries::name_of( 'recAAAAAAAAAAAAAA' ), 'Turkey' );
ck( 'and one without', WPCPM_Countries::name_of( 'recBBBBBBBBBBBBBB' ), 'Singapore' );
ck( 'and is empty for an unknown ID', WPCPM_Countries::name_of( 'recZZZZZZZZZZZZZZ' ), '' );
ck( 'and for a value that is not a record ID', WPCPM_Countries::name_of( 'Turkey' ), '' );
ck( 'and tolerates padding around the ID', WPCPM_Countries::name_of( ' recAAAAAAAAAAAAAA ' ), 'Turkey' );

ck( 'routing() hands back the row for a country with a contact',
    WPCPM_Countries::routing( 'recAAAAAAAAAAAAAA' ),
    array( 'name' => 'Turkey', 'manager' => 'recTEAM0000000001', 'email' => 'manager.one@example.test', 'calendly' => 'https://calendly.example.test/manager-one' ) );
ck( 'routing() is null for a country with nobody to route to', WPCPM_Countries::routing( 'recBBBBBBBBBBBBBB' ), null );
ck( 'even though name_of() still resolves it', WPCPM_Countries::name_of( 'recBBBBBBBBBBBBBB' ), 'Singapore' );
ck( 'routing() is null for an unknown ID', WPCPM_Countries::routing( 'recZZZZZZZZZZZZZZ' ), null );
ck( 'a contact with no address yet still routes', is_array( WPCPM_Countries::routing( 'recCCCCCCCCCCCCCC' ) ), true );

ck( 'contact_of() prints the address when the contact is a record ID', WPCPM_Countries::contact_of( 'recAAAAAAAAAAAAAA' ), 'manager.one@example.test' );
ck( 'and the name when the base supplied one', WPCPM_Countries::contact_of( 'recFFFFFFFFFFFFFF' ), 'Manager Two' );
ck( 'and nothing when there is neither', WPCPM_Countries::contact_of( 'recCCCCCCCCCCCCCC' ), '' );
ck( 'never a record ID', WPCPM_Mentors_Sync::is_record_id( WPCPM_Countries::contact_of( 'recAAAAAAAAAAAAAA' ) ), false );

echo "\n=== manager_name_of(): a person's name, never an address (WPCredits#282) ===\n";

// The accounts the addresses belong to. On the live site every country contact is an
// Administrator here, which is why the name can be read off the account at all.
$GLOBALS['accounts_by_email'] = array(
	'manager.one@example.test' => 'Manager One',
);

ck( 'an address resolves to the account\'s display name', WPCPM_Countries::manager_name_of( 'recAAAAAAAAAAAAAA' ), 'Manager One' );
ck( 'a name the base supplied needs no account', WPCPM_Countries::manager_name_of( 'recFFFFFFFFFFFFFF' ), 'Manager Two' );
ck( 'a country with no contact answers nothing', WPCPM_Countries::manager_name_of( 'recCCCCCCCCCCCCCC' ), '' );
ck( 'a country nothing holds answers nothing', WPCPM_Countries::manager_name_of( 'recZZZZZZZZZZZZZZ' ), '' );

$GLOBALS['accounts_by_email'] = array();
ck( 'an address with no account answers nothing rather than the address', WPCPM_Countries::manager_name_of( 'recAAAAAAAAAAAAAA' ), '' );

$GLOBALS['accounts_by_email'] = array( 'manager.one@example.test' => '   ' );
ck( 'an account with a blank display name answers nothing too', WPCPM_Countries::manager_name_of( 'recAAAAAAAAAAAAAA' ), '' );
$GLOBALS['accounts_by_email'] = array();

$GLOBALS['accounts_by_email'] = array();


ck( 'gaps() lists the two countries with no contact, keyed by record ID and in name order',
    array_keys( WPCPM_Countries::gaps() ),
    array( 'recBBBBBBBBBBBBBB', 'recEEEEEEEEEEEEEE' ) );
ck( 'options() lists every country by name, sorted',
    WPCPM_Countries::options(),
    array(
        'recCCCCCCCCCCCCCC' => 'Chile',
        'recDDDDDDDDDDDDDD' => 'Denmark',
        'recFFFFFFFFFFFFFF' => 'Finland',
        'recGGGGGGGGGGGGGG' => 'Ghana',
        'recBBBBBBBBBBBBBB' => 'Singapore',
        'recAAAAAAAAAAAAAA' => 'Turkey',
        'recEEEEEEEEEEEEEE' => 'Zimbabwe',
    ) );

ck( 'no reader writes the list', serialize( $GLOBALS['opts']['wpcpm_countries'] ) === $kept, true );

/* ---- the seed fixture --------------------------------------------------- */

echo "\n=== The seed fixture: 196 countries, 58 with no contact, every named one resolves ===\n";

$seed      = fixture( 'institutions-index-seed.json' );
$countries = isset( $seed['countries'] ) ? $seed['countries'] : array();
$counts    = isset( $seed['counts'] ) ? $seed['counts'] : array();

ck( 'the fixture loaded', count( $countries ) > 0, true );

// The fixture carries only whether a contact, an address and a link exist. The values
// are made up here, per country, and never resemble anyone's.
$rows = array();
$n    = 0;

foreach ( $countries as $country ) {
	$n++;
	$rows[ $country['id'] ] = array(
		$country['name'],
		empty( $country['has_contact'] ) ? '' : sprintf( 'recTEAM%010d', $n ),
		empty( $country['has_email'] ) ? '' : sprintf( 'manager-%d@example.test', $n ),
		empty( $country['has_calendly'] ) ? '' : sprintf( 'https://calendly.example.test/manager-%d', $n ),
	);
}

keep_countries( $rows );

ck( 'every country is in the map', count( WPCPM_Countries::all() ), count( $countries ) );
ck( 'which is the count the fixture records', count( WPCPM_Countries::all() ), isset( $counts['countries'] ) ? $counts['countries'] : null );
ck( 'the countries with no contact are the gaps', count( WPCPM_Countries::gaps() ), isset( $counts['countries_without_contact'] ) ? $counts['countries_without_contact'] : null );
ck( 'options() offers every one of them, gaps included', count( WPCPM_Countries::options() ), count( $countries ) );

$sorted = WPCPM_Countries::options();
natcasesort( $sorted );
ck( 'in name order', array_values( WPCPM_Countries::options() ), array_values( $sorted ) );

$gap_names = array_values( array_map( static function ( $row ) { return $row['name']; }, WPCPM_Countries::gaps() ) );
$expected  = $gap_names;
natcasesort( $expected );
ck( 'and gaps() is in name order too', $gap_names, array_values( $expected ) );

// Every country an institution names.
$used       = array();
$unresolved = array();
$unrouted   = array();

foreach ( isset( $seed['institutions'] ) ? $seed['institutions'] : array() as $institution ) {
	foreach ( (array) ( isset( $institution['country'] ) ? $institution['country'] : array() ) as $country_id ) {
		$used[ $country_id ] = true;

		if ( '' === WPCPM_Countries::name_of( $country_id ) ) {
			$unresolved[] = $country_id;
		} elseif ( null === WPCPM_Countries::routing( $country_id ) ) {
			$unrouted[ $country_id ] = WPCPM_Countries::name_of( $country_id );
		}
	}
}

$unrouted = array_values( array_unique( $unrouted ) );
sort( $unrouted );

ck( 'institutions name the number of countries the fixture counts', count( $used ), isset( $counts['countries_used_by_institutions'] ) ? $counts['countries_used_by_institutions'] : null );
ck( 'every one of them resolves to a name', $unresolved, array() );
ck( 'the ones with no contact are the three the spec names', $unrouted, array( 'Cambodia', 'Nigeria', 'Thailand' ) );
ck( 'which is the count the fixture records', count( $unrouted ), isset( $counts['countries_used_without_contact'] ) ? $counts['countries_used_without_contact'] : null );

// And the routed ones carry what the acknowledgement embeds.
$routed = 0;
$linked = 0;

foreach ( array_keys( $used ) as $country_id ) {
	$route = WPCPM_Countries::routing( $country_id );

	if ( null === $route ) {
		continue;
	}

	$routed++;

	if ( 0 === strpos( $route['calendly'], 'https://calendly.example.test/' ) && '' !== $route['email'] ) {
		$linked++;
	}
}

ck( 'every routed country carries a booking link and an address', $linked, $routed );
ck( 'and there are thirty of them', $routed, 30 );

// The option holds four short values per row and nothing else.
$keys_ok = true;
foreach ( WPCPM_Countries::all() as $row ) {
	if ( array( 'name', 'manager', 'email', 'calendly' ) !== array_keys( $row ) ) {
		$keys_ok = false;
	}
}

echo "\n=== Nothing reads the Countries table's contact any more (Institutions off Airtable, R1) ===\n";

/**
 * The calls a source tree makes to the three readers of the Countries table's person of contact, read off the
 * code itself and not off its comments: `WPCPM_Countries::routing(`, `::contact_of(` and `::manager_name_of(`.
 *
 * @param string $dir The plugin's includes folder.
 * @return array<string, string[]> File name => the methods it calls.
 */
function countries_contact_calls( $dir ) {
	$found = array();
	$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );

	// The tokens a class's name can be: since PHP 8.0 a name with a backslash is one token of its
	// own kind, which PHP 7.4 does not have (it reads the backslash and the name as two tokens).
	$names = array( T_STRING );
	foreach ( array( 'T_NAME_FULLY_QUALIFIED', 'T_NAME_QUALIFIED' ) as $kind ) {
		if ( defined( $kind ) ) {
			$names[] = constant( $kind );
		}
	}

	foreach ( $files as $file ) {
		if ( 'php' !== $file->getExtension() ) {
			continue;
		}

		$tokens = array_values( array_filter( token_get_all( (string) file_get_contents( $file->getPathname() ) ), function ( $t ) { return ! is_array( $t ) || ! in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ); } ) );

		foreach ( $tokens as $i => $token ) {
			if ( ! is_array( $token ) || ! in_array( $token[0], $names, true ) ) {
				continue;
			}

			if ( 'WPCPM_Countries' !== ltrim( $token[1], '\\' ) || ! isset( $tokens[ $i + 3 ] ) || T_DOUBLE_COLON !== $tokens[ $i + 1 ][0] ) {
				continue;
			}

			if ( in_array( $tokens[ $i + 2 ][1], array( 'routing', 'contact_of', 'manager_name_of' ), true ) && '(' === $tokens[ $i + 3 ] ) {
				$found[ $file->getFilename() ][] = $tokens[ $i + 2 ][1];
			}
		}
	}

	ksort( $found );

	return $found;
}

// While the areas hold no country and no region, `WPCPM_Institution_Application::store()` keeps snapshotting the
// contact, which is the one call.
$readers = countries_contact_calls( WPCPM_PLUGIN_DIR . 'includes' );
unset( $readers['class-wpcpm-countries.php'] );
ck( 'no file but the class reads it, but the one gated snapshot in the application\'s store()', $readers, array( 'class-wpcpm-institution-application.php' => array( 'routing' ) ) );

ck( 'the class asks nothing of Airtable: it names no client and writes no option', preg_match( '/WPCPM_Airtable|update_option\(/', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries.php' ) ), 0 );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
