<?php
/**
 * WPCPM_Emails_Codes_Card: the card Emails and codes to check on the page Site checks of Settings (1.123.148). It took
 * three lists over from the card "Students and mentors move", which is gone once the site keeps the record.
 *
 * - The three lists are read only once the site keeps the record, each source asked once.
 * - Overview reads how many each held when it was last counted, and asks a source again only after a change that can move
 *   its number, or after an hour. That count is the one thing written.
 * - A list with nothing in it is not drawn, and with three such lists neither is the card.
 * - Each list has its name, what to do about it, and twenty rows a page with their own pages; a student's name opens the
 *   student on the Students page.
 * - No code, and nothing made of one, is ever in the markup.
 *
 * Run from the plugin root:  php bin/test-emails-codes-card.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.org/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', 'test' );

function __( $s, $d = null ) { return $s; }
function _n( $one, $many, $n, $d = null ) { return 1 === (int) $n ? $one : $many; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return str_replace( '&', '&#038;', (string) $s ); }
function sanitize_html_class( $c ) { return (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
function sanitize_key( $k ) { return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function wp_unslash( $v ) { return $v; }
function number_format_i18n( $n ) { return number_format( (float) $n ); }
function is_admin() { return false; }
function get_current_user_id() { return 7; }
function get_user_meta( $user, $key, $single = false ) { return ''; }
function add_query_arg( ...$args ) {
	$pairs = is_array( $args[0] ) ? $args[0] : array( $args[0] => $args[1] );
	$url   = is_array( $args[0] ) ? $args[1] : $args[2];
	foreach ( $pairs as $name => $value ) {
		$url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . $name . '=' . $value;
	}
	return $url;
}

// Everything that would write is counted: the card is drawn from reads.
$GLOBALS['writes'] = array();
foreach ( array( 'add_option', 'delete_option', 'update_post_meta', 'add_post_meta', 'delete_post_meta', 'wp_insert_post', 'wp_update_post', 'wp_delete_post', 'set_transient', 'update_user_meta', 'wp_mail' ) as $writer ) {
	eval( 'function ' . $writer . '() { $GLOBALS["writes"][] = __FUNCTION__; return true; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- A recorder of the writes, in a suite.
}

$GLOBALS['opts'] = array();
// This request's cached copies of the options, and the options it knows are not there, as WordPress keeps both: `opts` is
// the table, which another request writes too. Null while a check needs none of it, and then each read is the table's.
$GLOBALS['cached'] = null;
function get_option( $key, $default = false ) {
	if ( null === $GLOBALS['cached'] ) { return $GLOBALS['opts'][ $key ] ?? $default; }
	if ( isset( $GLOBALS['cached']['notoptions'][ $key ] ) ) { return $default; }
	if ( ! isset( $GLOBALS['cached'][ $key ] ) ) {
		if ( ! isset( $GLOBALS['opts'][ $key ] ) ) { $GLOBALS['cached']['notoptions'][ $key ] = true; return $default; }
		$GLOBALS['cached'][ $key ] = $GLOBALS['opts'][ $key ];
	}
	return $GLOBALS['cached'][ $key ];
}
function wp_cache_delete( $key, $group = '' ) { unset( $GLOBALS['cached'][ $key ] ); return true; }
function wp_cache_get( $key, $group = '', $force = false ) { return $GLOBALS['cached'][ $key ] ?? false; }
function wp_cache_set( $key, $value, $group = '' ) { $GLOBALS['cached'][ $key ] = $value; return true; }
function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['writes'][]    = 'update_option ' . $key . ( false === $autoload ? '' : ', autoloaded' );
	$GLOBALS['opts'][ $key ] = $value;
	if ( null !== $GLOBALS['cached'] ) {
		$GLOBALS['cached'][ $key ] = $value;
		unset( $GLOBALS['cached']['notoptions'][ $key ] );
	}
	return true;
}
$GLOBALS['hooks'] = array();
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['hooks'][ $hook ] = array( $callback, $args ); }
/** What the store fires, as WordPress hands it on: no more arguments than the listener asked for. */
function fire( $hook, ...$args ) {
	if ( isset( $GLOBALS['hooks'][ $hook ] ) ) {
		call_user_func_array( $GLOBALS['hooks'][ $hook ][0], array_slice( $args, 0, $GLOBALS['hooks'][ $hook ][1] ) );
	}
}
class WPCPM_Enrollment_States {
	public static function is_current( $state ) { return in_array( $state, array( 'registered', 'pending', 'enrolled', 'paused' ), true ); }
}

$GLOBALS['asked'] = array();
class WPCPM_People {
	public static $on = true;
	public static function on_site() { return self::$on; }
}
class WPCPM_Enrollment_Emails {
	const WELCOME         = 'enrollment-welcome';
	const REGISTERED      = 'enrollment-registered';
	public static $owed   = array();
	public static $unsent = array();
	/** Called while the welcomes are read: what another request does in that time. */
	public static $meanwhile = null;
	public static function doubtful() {
		$GLOBALS['asked'][] = 'doubtful';
		if ( null !== self::$meanwhile ) { call_user_func( self::$meanwhile ); }
		return self::$owed;
	}
	public static function unsent() { $GLOBALS['asked'][] = 'unsent'; return self::$unsent; }
}
class WPCPM_Certificate_Codes {
	const OPT = 'wpcpm_certificate_codes';
	public static $rows = array();
	public static function compare_imported() { $GLOBALS['asked'][] = 'compare_imported'; return self::$rows; }
	public static function settle_imported() { $GLOBALS['asked'][] = 'settle_imported'; return array(); }
}
class WPCPM_People_Views {
	public static $people = array();
	public static function list_view() { $GLOBALS['asked'][] = 'list_view'; return array( 'enrollments' => self::$people, 'mentors' => array() ); }
}
class WPCPM_Tracks {
	public static $live = array();
	public static function live() { return self::$live; }
}
class WPCPM_Program {
	public static $labels = array();
	public static function labels() { return self::$labels; }
}
class WPCPM_Mail_Catalog {
	public static function get( $id ) { return array( 'enrollment-certificate' => array( 'label' => 'Certificate, to the student' ), 'enrollment-withdrawn' => array( 'label' => 'Withdrawal, to the student' ) )[ $id ] ?? null; }
}
// The Emails tool, whose Log the card links to: not in the registry, else at the address it gives.
class WPCPM_Tools {
	public static $emails = null;
	public static function get( $id ) { return 'emails' === $id ? self::$emails : null; }
}
function admin_url( $path = '' ) { return 'https://example.org/wp-admin/' . $path; }
class WPCPM_Guide_Jobs {
	public static function link( $key, $about = '', $words = '' ) { return '<a class="wpcpm-job-link" href="https://example.org/guide/#' . $key . '">How to do this</a>'; }
}
class WPCPM_Administrators_Dashboard {
	const ARG_ENROLLMENT = 'wpcpm_enrollment';
	const VIEW_STUDENTS  = 'students';
	public static $has_page = true;
	public static function view_url( $view ) { return self::$has_page ? 'https://example.org/admin/?wpcpm_view=' . $view : ''; }
}
// The request, as the addresses of a list's pages ask for it.
class WPCPM_Request {
	public static $get = array();
	public static function key( $name ) { return sanitize_key( self::$get[ $name ] ?? '' ); }
	public static function id( $name ) { return max( 0, (int) ( self::$get[ $name ] ?? 0 ) ); }
	public static function text( $name ) { return (string) ( self::$get[ $name ] ?? '' ); }
}

require_once __DIR__ . '/../includes/class-wpcpm-icons.php';
require_once __DIR__ . '/../includes/class-wpcpm-ui.php';
require_once __DIR__ . '/../includes/class-wpcpm-dashboard-card.php';
require_once __DIR__ . '/../includes/class-wpcpm-list-state.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-administrators-cards.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-emails-codes-card.php';

$fail = 0;
$done = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $done;
	++$done;
	$ok = $actual === $expected;
	$fail += $ok ? 0 : 1;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		echo '     expected: ' . var_export( $expected, true ) . "\n     actual:   " . var_export( $actual, true ) . "\n";
	}
}
function has( $html, $needle ) { return false !== strpos( (string) $html, (string) $needle ); }
function before_in( $html, $a, $b ) { return has( $html, $a ) && has( $html, $b ) && strpos( $html, $a ) < strpos( $html, $b ); }

/** The card as the page Site checks draws it. */
function card( array $lists ) {
	WPCPM_UI::set_live( array( 'administrator' ) );
	WPCPM_Dashboard_Card::forget();
	$html = WPCPM_Dashboard_Card::view(
		static function () use ( $lists ) {
			WPCPM_Emails_Codes_Card::render( $lists, 'https://example.org/admin/?wpcpm_view=settings&wpcpm_settings=checks' );
		}
	);
	WPCPM_UI::set_live( array() );
	return $html;
}
/** A list's own part of the card: from its heading to the next one's. */
function part( $html, $list ) {
	$at = strpos( $html, 'id="wpcpm-emails-codes-' . $list . '"' );
	if ( false === $at ) {
		return '';
	}
	$end = strpos( $html, '<h4', $at );
	return false === $end ? substr( $html, $at ) : substr( $html, $at, $end - $at );
}
function rows_of( $part ) { return substr_count( $part, 'scope="row"' ); }

$track_live  = array(
	'Track B status' => array( 'key' => 'track-b', 'label' => 'Track B (row)' ),
	'Track A status' => array( 'key' => 'track-a', 'label' => 'Track A (row)' ),
);
$track_names = array( 'Track B status' => 'Track B', 'Track A status' => 'Track A' );

WPCPM_Tracks::$live              = $track_live;
WPCPM_Program::$labels           = $track_names;
WPCPM_Enrollment_Emails::$owed   = array( 'enrSITE0000000001' => array( 'name' => '架空 Example' ), 'enrSITE0000000002' => array( 'name' => 'Źdźbło <b>Example</b>' ) );
WPCPM_Enrollment_Emails::$unsent = array( 'enrSITE0000000052' => array( 'name' => 'Pădure Example', 'email' => 'enrollment-certificate' ) );
WPCPM_Certificate_Codes::$rows   = array( array( 'key' => 'recREP0000000081C', 'track' => 'track-a', 'code' => 'CODE-MARKER-Z', 'hash' => str_repeat( 'ab', 32 ) ) );
WPCPM_People_Views::$people      = array( 'recREP0000000081C' => array( 'name' => 'Coded Example', 'email' => 'coded@example.org', 'code' => 'CODE-MARKER-Y' ) );

echo "=== What the lists hold ===\n";
WPCPM_People::$on = false;
ck( 'while the site does not keep the record: three empty lists, and no source is asked', array( WPCPM_Emails_Codes_Card::read(), $GLOBALS['asked'] ), array( array( 'owed' => array(), 'unsent' => array(), 'codes' => array() ), array() ) );
WPCPM_People::$on = true;
$lists = WPCPM_Emails_Codes_Card::read();
ck( 'once it does: each source is asked once, the names of the codes\' rows with them, and settle_imported() never', $GLOBALS['asked'], array( 'doubtful', 'unsent', 'compare_imported', 'list_view' ) );
ck( 'a welcome that may be owed: the enrollment and the name', $lists['owed'][0], array( 'key' => 'enrSITE0000000001', 'name' => '架空 Example', 'email' => '' ) );
ck( 'an email not recorded as sent: its name in Tools > Emails too', $lists['unsent'], array( array( 'key' => 'enrSITE0000000052', 'name' => 'Pădure Example', 'email' => 'Certificate, to the student' ) ) );
ck( 'a code that differs: whose, and on which track, and neither code', $lists['codes'], array( array( 'key' => 'recREP0000000081C', 'name' => 'Coded Example', 'track' => 'Track A' ) ) );
ck( 'counted together', WPCPM_Emails_Codes_Card::count( $lists ), 4 );
ck( 'and said in a sentence each, in the lists\' order, one and more', array(
	WPCPM_Emails_Codes_Card::words( array( 'owed' => 2, 'unsent' => 1, 'codes' => 1 ) ),
	WPCPM_Emails_Codes_Card::words( array( 'owed' => 1, 'unsent' => 2, 'codes' => 3 ) ),
	WPCPM_Emails_Codes_Card::words( array() ),
), array(
	'2 welcome emails may still be owed. 1 email is not recorded as sent. 1 certificate code differs from the one kept.',
	'1 welcome email may still be owed. 2 emails are not recorded as sent. 3 certificate codes differ from the ones kept.',
	'',
) );

// The name of a track: the program's name of the live row, else that row's label, else the key.
$track = static function ( $key = 'track-a' ) {
	WPCPM_Certificate_Codes::$rows = array( array( 'key' => 'recREP0000000081C', 'track' => $key ) );
	return WPCPM_Emails_Codes_Card::read()['codes'][0]['track'];
};
$names                 = array( $track( 'track-b' ) );
WPCPM_Program::$labels = array( 'Track B status' => 'Track B' );
$names[]               = $track();
WPCPM_Tracks::$live    = array();
$names[]               = $track();
ck( 'a track\'s name: the program\'s, not the first live row\'s; else the row\'s label; else the key', $names, array( 'Track B', 'Track A (row)', 'track-a' ) );
WPCPM_Tracks::$live    = $track_live;
WPCPM_Program::$labels = $track_names;

// A malformed row in the answer is left out, with no warning; one the list view does not hold keeps its row.
$raised = array();
set_error_handler( static function ( $no, $str ) use ( &$raised ) { $raised[] = $str; return true; } ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Catches a warning, in a suite.
WPCPM_Certificate_Codes::$rows = array( 'x', array( 'key' => 'recREP0000000081C' ), array( 'key' => 'recREP0000000082C', 'track' => 'track-a' ) );
$odd = WPCPM_Emails_Codes_Card::read()['codes'];
restore_error_handler();
ck( 'a malformed row is left out, an enrollment the site has no name for keeps its row, and nothing is raised', array( $odd, $raised ), array( array( array( 'key' => 'recREP0000000082C', 'name' => '', 'track' => 'Track A' ) ), array() ) );

echo "\n=== The card ===\n";
$html = card( $lists );
ck( 'nothing in the three lists: no card', array( card( array() ), card( array( 'owed' => array(), 'unsent' => array(), 'codes' => array() ) ) ), array( '', '' ) );
ck( 'the card has its anchor, its name and the way to its task in the guide', array( has( $html, 'id="wpcpm-emails-codes"' ), has( $html, 'Emails and codes to check' ), has( $html, '/guide/#emails-codes"' ) ), array( true, true, true ) );
ck( 'the three lists, each under its own name, in the order of what they ask', array(
	before_in( $html, '>Welcome emails that may still be owed</h4>', '>Emails not recorded as sent</h4>' ),
	before_in( $html, '>Emails not recorded as sent</h4>', '>Certificate codes that differ</h4>' ),
	array_map( static function ( $list ) use ( $html ) { return rows_of( part( $html, $list ) ); }, array( 'owed', 'unsent', 'codes' ) ),
	substr_count( $html, 'aria-labelledby="wpcpm-emails-codes-' ),
), array( true, true, array( 2, 1, 1 ), 3 ) );
ck( 'each list says what to do: how a welcome goes out, where to look for an email, and which code holds', array(
	has( part( $html, 'owed' ), 'It goes out by itself when a student gets a mentor.' ),
	has( part( $html, 'owed' ), 'press Send the welcome email.' ),
	has( strip_tags( part( $html, 'unsent' ) ), 'Look in the Log in Tools &gt; Emails first.' ),
	has( part( $html, 'unsent' ), 'nothing on the site sends it again: write to the student yourself' ),
	has( part( $html, 'codes' ), 'stays the one shown on the Student Report Card.' ),
), array( true, true, true, true, true ) );
WPCPM_Tools::$emails = new class() { public function admin_url() { return 'https://example.org/wp-admin/admin.php?page=moved-emails'; } };
$moved_log           = card( WPCPM_Emails_Codes_Card::read() );
WPCPM_Tools::$emails = null;
ck( 'the place to look in is a link to it, at the address the health card gives the Log, so the two move together', array(
	has( part( $html, 'unsent' ), 'Look in <a href="https://example.org/wp-admin/admin.php?page=wpcpm-tool-emails&#038;tab=log">the Log in Tools &gt; Emails</a> first.' ),
	has( part( $moved_log, 'unsent' ), 'Look in <a href="https://example.org/wp-admin/admin.php?page=moved-emails&#038;tab=log">the Log in Tools &gt; Emails</a> first.' ),
	WPCPM_Administrators_Cards::email_log_url(),
), array( true, true, 'https://example.org/wp-admin/admin.php?page=wpcpm-tool-emails&tab=log' ) );
ck( 'a name opens the student on the Students page, and is escaped', array(
	has( part( $html, 'owed' ), 'href="https://example.org/admin/?wpcpm_view=students&#038;wpcpm_enrollment=enrSITE0000000001"' ),
	has( $html, 'Źdźbło &lt;b&gt;Example&lt;/b&gt;' ),
	has( $html, '<b>Example' ),
	has( part( $html, 'codes' ), 'wpcpm_enrollment=recREP0000000081C"' ),
), array( true, true, false, true ) );
ck( 'the enrollment\'s reference, the email\'s name and the track stand in their columns', array( has( part( $html, 'owed' ), 'data-label="Reference">enrSITE0000000001<' ), has( part( $html, 'unsent' ), 'data-label="Email">Certificate, to the student<' ), has( part( $html, 'codes' ), 'data-label="Track">Track A<' ), has( part( $html, 'owed' ), 'data-label="Email"' ) ), array( true, true, true, false ) );
$nameless = card( array( 'codes' => $odd ) );
ck( 'a student the site has no name for is linked by the reference, and a list with no row is not named', array( has( $nameless, '>recREP0000000082C' ), has( $nameless, 'Welcome emails that may' ), has( $nameless, 'Emails not recorded' ) ), array( true, false, false ) );
ck( 'no code, no part of one and no long string made of one is in the card', array( has( $html, 'CODE-MARKER' ), preg_match( '/[0-9a-f]{32}/i', $html ), has( $html, 'coded@example.org' ) ), array( false, 0, false ) );

echo "\n=== Twenty rows a page ===\n";
$many = array();
for ( $i = 1; $i <= 45; $i++ ) {
	$many[] = array( 'key' => sprintf( 'enrSITE%010d', $i ), 'name' => 'Student Example ' . $i, 'email' => 'Certificate, to the student' );
}
$first = card( array( 'owed' => $many, 'unsent' => $many, 'codes' => array() ) );
ck( 'a list of 45 shows 20, says so, and links its next page on this page of Settings', array(
	rows_of( part( $first, 'owed' ) ),
	has( part( $first, 'owed' ), 'Student Example 20<' ),
	has( part( $first, 'owed' ), 'Student Example 21<' ),
	has( part( $first, 'owed' ), 'wpcpm_view=settings&#038;wpcpm_settings=checks&#038;wpcpm_check_owed_page=2&#038;wpcpm_check_owed_rows=20#wpcpm-emails-codes"' ),
), array( 20, true, false, true ) );
$_GET['wpcpm_check_owed_page'] = '3';
WPCPM_Request::$get['wpcpm_check_owed_page'] = '3';
$third = card( array( 'owed' => $many, 'unsent' => $many, 'codes' => array() ) );
ck( 'the third page of one list holds its last five, and the other list stays on its first', array( rows_of( part( $third, 'owed' ) ), has( part( $third, 'owed' ), 'Student Example 45<' ), rows_of( part( $third, 'unsent' ) ), has( part( $third, 'unsent' ), 'Student Example 1<' ) ), array( 5, true, 20, true ) );
$_GET = array();
WPCPM_Request::$get = array();
WPCPM_Administrators_Dashboard::$has_page = false;
$no_page = card( $lists );
WPCPM_Administrators_Dashboard::$has_page = true;
ck( 'where the dashboard has no page of its own a student\'s name is text: no link that is a query alone', array( has( $no_page, 'Coded Example' ), has( $no_page, 'href="?' ), substr_count( part( $no_page, 'codes' ), '<a ' ) ), array( true, false, 0 ) );
ck( 'nothing was written but the count of what was read, and nobody was emailed', array_values( array_unique( $GLOBALS['writes'] ) ), array( 'update_option wpcpm_emails_codes_count' ) );

echo "\n=== The count Overview reads ===\n";
$option = 'wpcpm_emails_codes_count';
$count  = static function () {
	$GLOBALS['asked'] = array();
	return array( WPCPM_Emails_Codes_Card::counts(), $GLOBALS['asked'] );
};
$GLOBALS['opts']   = array();
$GLOBALS['writes'] = array();
$said   = array( 'owed' => 2, 'unsent' => 1, 'codes' => 1 );
WPCPM_Certificate_Codes::$rows = array( array( 'key' => 'recREP0000000081C', 'track' => 'track-a' ) );
WPCPM_Emails_Codes_Card::init();

WPCPM_People::$on = false;
ck( 'while the site does not keep the record nothing is counted, asked or kept', array( $count(), $GLOBALS['opts'], $GLOBALS['writes'] ), array( array( array( 'owed' => 0, 'unsent' => 0, 'codes' => 0 ), array() ), array(), array() ) );
WPCPM_People::$on = true;
ck( 'the first Overview asks each source once', $count(), array( $said, array( 'doubtful', 'unsent', 'compare_imported', 'list_view' ) ) );
ck( 'and keeps the numbers alone, in one small option that is not read on every page: no name, no reference, no code', array( $GLOBALS['writes'], array_map( 'array_keys', $GLOBALS['opts'][ $option ] ) ), array( array( 'update_option ' . $option ), array( 'owed' => array( 'n', 'at' ), 'unsent' => array( 'n', 'at' ), 'codes' => array( 'n', 'at' ) ) ) );
$GLOBALS['writes'] = array();
ck( 'the next Overview asks none and writes nothing', array( $count(), $GLOBALS['writes'] ), array( array( $said, array() ), array() ) );

// Site checks: what somebody has just put right is gone from Overview after they looked.
WPCPM_Enrollment_Emails::$owed = array();
WPCPM_Emails_Codes_Card::read();
ck( 'Site checks writes the count of the lists it has just read, so Overview says what they hold, and asks nothing', $count(), array( array( 'owed' => 0, 'unsent' => 1, 'codes' => 1 ), array() ) );

// A change makes old only what it can move.
$moves = array(
	'an email recorded on an enrollment'         => array( 'wpcpm_enrollment_changed', array( 'k', array( 'mailed' => array() ), 7 ), array( 'doubtful', 'unsent' ) ),
	'a reason for leaving put right'             => array( 'wpcpm_enrollment_changed', array( 'k', array( 'reason' => array() ), 7 ), array( 'unsent' ) ),
	'a student\'s data erased, the code with it, of which the store says nothing' => array( 'wpcpm_enrollment_changed', array( 'k', array( 'name' => array(), 'email' => array() ), 7 ), array( 'doubtful', 'unsent', 'compare_imported', 'list_view' ) ),
	'the same of an enrollment whose name reads Erased already' => array( 'wpcpm_enrollment_changed', array( 'k', array( 'email' => array(), 'username' => array() ), 7 ), array( 'doubtful', 'unsent', 'compare_imported', 'list_view' ) ),
	'another address, which may be such an erasure' => array( 'wpcpm_enrollment_changed', array( 'k', array( 'email' => array() ), 7 ), array( 'doubtful', 'unsent', 'compare_imported', 'list_view' ) ),
	'another username, which may be one too'     => array( 'wpcpm_enrollment_changed', array( 'k', array( 'username' => array() ), 7 ), array( 'doubtful', 'unsent', 'compare_imported', 'list_view' ) ),
	'a welcome recorded as sent'                 => array( 'wpcpm_enrollment_mailed', array( 'k', array( 'enrollment-welcome' ) ), array( 'doubtful' ) ),
	'a certificate email recorded as sent'       => array( 'wpcpm_enrollment_mailed', array( 'k', array( 'enrollment-certificate' ) ), array( 'unsent' ) ),
	'the emails of leaving taken off at a Reopen' => array( 'wpcpm_enrollment_mailed', array( 'k', array( 'enrollment-dropped-out', 'enrollment-withdrawn' ) ), array( 'unsent' ) ),
	'the notice of a new registration, which is in no list' => array( 'wpcpm_enrollment_mailed', array( 'k', array( 'enrollment-registered' ) ), array() ),
	'an enrollment removed'                      => array( 'wpcpm_enrollment_removed', array( 'k' ), array( 'doubtful', 'unsent', 'compare_imported', 'list_view' ) ),
	'a graduation, which holds the code'         => array( 'wpcpm_enrollment_changed', array( 'k', array( 'graduation' => array() ), 7 ), array( 'compare_imported', 'list_view' ) ),
	'another track'                              => array( 'wpcpm_enrollment_changed', array( 'k', array( 'track' => array() ), 7 ), array( 'compare_imported', 'list_view' ) ),
	'a report saved, which moves no number'      => array( 'wpcpm_enrollment_changed', array( 'k', array( 'answers' => array(), 'hours' => array(), 'feedback' => array() ), 7 ), array() ),
	'a move to another state'                    => array( 'wpcpm_enrollment_moved', array( 'k', 'enrolled', 'graduated', 7 ), array( 'doubtful', 'unsent' ) ),
	'a new registration, which is in no list'    => array( 'wpcpm_enrollment_made', array( 'k', 'registered', 7, 'registration' ), array() ),
	'an enrollment made closed, as an import can' => array( 'wpcpm_enrollment_made', array( 'k', 'graduated', 7, 'import' ), array( 'unsent' ) ),
	'a certificate code kept for a track'        => array( 'update_option_wpcpm_certificate_codes', array( array(), array() ), array( 'compare_imported', 'list_view' ) ),
	'the first code ever kept'                   => array( 'add_option_wpcpm_certificate_codes', array( 'wpcpm_certificate_codes', array() ), array( 'compare_imported', 'list_view' ) ),
	'the kept codes gone'                        => array( 'delete_option_wpcpm_certificate_codes', array( 'wpcpm_certificate_codes' ), array( 'compare_imported', 'list_view' ) ),
);
foreach ( $moves as $what => $move ) {
	WPCPM_Emails_Codes_Card::read();
	fire( $move[0], ...$move[1] );
	ck( $what . ': Overview asks ' . ( array() === $move[2] ? 'nothing' : 'only the lists it can change' ), $count(), array( array( 'owed' => 0, 'unsent' => 1, 'codes' => 1 ), $move[2] ) );
}
WPCPM_Emails_Codes_Card::read();
fire( 'wpcpm_enrollment_mailed', 'k', array( 'enrollment-welcome' ) );
$GLOBALS['writes'] = array();
fire( 'wpcpm_enrollment_mailed', 'k', array( 'enrollment-welcome' ) );
ck( 'the second email of many sent at once writes nothing: the count is old already', $GLOBALS['writes'], array() );
$GLOBALS['opts'] = array();
fire( 'wpcpm_enrollment_changed', 'k', array( 'mailed' => array() ), 7 );
ck( 'and before the first count there is nothing to make old', array( $GLOBALS['opts'], $GLOBALS['writes'] ), array( array(), array() ) );

// What no action says, as a row changed in the database by hand: an hour at most.
WPCPM_Emails_Codes_Card::read();
foreach ( array( 3590 => array(), 3610 => array( 'doubtful', 'unsent', 'compare_imported', 'list_view' ) ) as $age => $asks ) {
	foreach ( array( 'owed', 'unsent', 'codes' ) as $list ) {
		$GLOBALS['opts'][ $option ][ $list ]['at'] = time() - $age;
	}
	ck( 'a count of ' . $age . ' seconds is ' . ( array() === $asks ? 'read' : 'made again' ), $count()[1], $asks );
}
$GLOBALS['opts'][ $option ] = 'broken';
ck( 'a count that is no count is made again', $count(), array( array( 'owed' => 0, 'unsent' => 1, 'codes' => 1 ), array( 'doubtful', 'unsent', 'compare_imported', 'list_view' ) ) );

// Two requests at once: `opts` is the table, `cached` what this request holds of it.
$owed_only = array( 'owed' => 0, 'unsent' => 1, 'codes' => 1 );
$at        = static function () { return array_map( static function ( $one ) { return $one['at']; }, $GLOBALS['opts'][ 'wpcpm_emails_codes_count' ] ); };
$start     = static function ( array $times ) use ( $option ) {
	$GLOBALS['opts'][ $option ] = array();
	foreach ( $times as $list => $time ) {
		$GLOBALS['opts'][ $option ][ $list ] = array( 'n' => 'owed' === $list ? 0 : 1, 'at' => $time );
	}
	$GLOBALS['cached'] = array();
	$GLOBALS['writes'] = array();
};
$t = time() - 100;

$start( array( 'owed' => 0, 'unsent' => $t, 'codes' => $t ) );
WPCPM_Enrollment_Emails::$meanwhile = static function () use ( $option ) { $GLOBALS['opts'][ $option ]['codes']['at'] = 0; };
$got   = $count();
$after = $at();
ck( 'while Overview counts one list, another request makes another list old: it stays old, and the one counted is kept', array( $got[0], $after['owed'] > $t, $after['unsent'], $after['codes'] ), array( $owed_only, true, $t, 0 ) );

$start( array( 'owed' => $t, 'unsent' => $t, 'codes' => $t ) );
WPCPM_Enrollment_Emails::$meanwhile = static function () use ( $option ) { $GLOBALS['opts'][ $option ]['owed']['at'] = 0; };
WPCPM_Emails_Codes_Card::read();
$after = $at();
ck( 'a change of a list while it is being read: the number just counted is not kept as today\'s, so the next Overview counts it again', array( $after['owed'], $after['unsent'] > $t, $after['codes'] > $t ), array( 0, true, true ) );

$start( array() );
unset( $GLOBALS['opts'][ $option ] );
WPCPM_Enrollment_Emails::$meanwhile = static function () use ( $option, $t ) { $GLOBALS['opts'][ $option ] = array( 'codes' => array( 'n' => 5, 'at' => $t ) ); };
$got = $count();
ck( 'the first count of two requests at once: the one that ends last keeps the other\'s number, though it knew the option as not there, and says what it counted itself', array( $got[0], $GLOBALS['opts'][ $option ]['codes'], array_keys( $GLOBALS['opts'][ $option ] ) ), array( $owed_only, array( 'n' => 5, 'at' => $t ), array( 'codes', 'owed', 'unsent' ) ) );
WPCPM_Enrollment_Emails::$meanwhile = null;

$start( array( 'owed' => $t, 'unsent' => $t, 'codes' => $t ) );
get_option( $option );
$GLOBALS['opts'][ $option ]['codes']['at'] = 0;
fire( 'wpcpm_enrollment_mailed', 'k', array( 'enrollment-welcome' ) );
ck( 'an email sent by a request that read the count before another made the codes old: both are old after it', $at(), array( 'owed' => 0, 'unsent' => $t, 'codes' => 0 ) );
$GLOBALS['opts'][ $option ]['owed'] = array( 'n' => 0, 'at' => $t );
fire( 'wpcpm_enrollment_mailed', 'k', array( 'enrollment-welcome' ) );
ck( 'and the next one of the same many: Overview counted between the two, so the number is made old again', $at()['owed'], 0 );
$GLOBALS['writes'] = array();
fire( 'wpcpm_enrollment_mailed', 'k', array( 'enrollment-welcome' ) );
ck( 'while with nothing counted between them nothing is written', $GLOBALS['writes'], array() );
$GLOBALS['cached'] = null;

ck( 'the option goes with the plugin', has( (string) file_get_contents( __DIR__ . '/../uninstall.php' ), 'delete_option( WPCPM_Emails_Codes_Card::OPT_COUNT );' ), true );
ck( 'the listeners are hooked where the plugin starts', has( (string) file_get_contents( __DIR__ . '/../wpcredits-program-manager.php' ), 'WPCPM_Emails_Codes_Card::init();' ), true );
$GLOBALS['opts'] = array();

echo "\n=== The words and the looks ===\n";
$src = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-emails-codes-card.php' );
$css = '';
foreach ( array( 'dashboard', 'dashboard-frame', 'parts', 'administrator' ) as $sheet ) {
	$css .= (string) file_get_contents( __DIR__ . '/../assets/css/' . $sheet . '.css' );
}
preg_match_all( '/class="([^"]*)"/', $first . $html, $found );
$undressed = array();
foreach ( array_unique( preg_split( '/\s+/', implode( ' ', $found[1] ) ) ) as $name ) {
	if ( '' !== $name && ! in_array( $name, array( 'screen-reader-text', 'wpcpm-ui-cell--text' ), true ) && 1 !== preg_match( '/\.' . preg_quote( $name, '/' ) . '(?![\w-])/', $css ) ) {
		$undressed[] = $name;
	}
}
ck( 'every class it prints is dressed by the shared sheets', $undressed, array() );
ck( 'plain hyphens, one name for the role, no "Please", and the class asks compare_imported() alone for the codes', array( preg_match( '/\x{2014}|\x{2013}/u', $src ), preg_match( '/(?<!program-)\bmanagers?\b/i', $src ), has( $src, 'Please' ), has( $src, 'settle_imported' ) ), array( 0, 0, false, false ) );

// The layout harness's cases (bin/ui/README.md): the card as Site checks draws it, short and long.
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	$long = array( array( 'key' => 'enrSITE0000000003', 'name' => 'Źdźbło Łąkowe-Przybyszewska-Nowakowska-Wiśniewska Example', 'email' => 'Certificate, to the student', 'track' => 'WordPress Credits Track With a Very Long Name' ) );
	wpcpm_layout_keep( 'Site checks: Emails and codes to check, a row or two in each list', $html, 'administrator/settings' );
	wpcpm_layout_keep( 'Site checks: Emails and codes to check, two lists of 45', $first, 'administrator/settings' );
	wpcpm_layout_keep( 'Site checks: Emails and codes to check, long names', card( array( 'owed' => $long, 'unsent' => $long, 'codes' => $long ) ), 'administrator/settings' );
}

echo "\n" . ( 0 === $fail ? "ALL PASS ($done checks)" : "$fail of $done checks FAILED" ) . "\n";
exit( 0 === $fail ? 0 : 1 );
