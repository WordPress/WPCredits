<?php
/**
 * Unit tests for WPCPM_ICS: calendar envelopes, UIDs, escaping, UTF-8 folding, and temp files.
 *
 * What each block pins, and why it matters:
 *
 * - **Booking and cancellation share one UID while advancing SEQUENCE.** `METHOD_REQUEST` emits
 *   `STATUS:CONFIRMED` with default `SEQUENCE:0` and `METHOD_CANCEL` emits `STATUS:CANCELLED`
 *   with default `SEQUENCE:1`, while both keep `wpcpm-call-<id>@<host>` so calendars update or
 *   remove the existing event instead of creating a duplicate.
 * - **Unrecognized methods fall back to `REQUEST` and negative revisions clamp to `0`.** A bad
 *   method string never emits an invalid `METHOD:` header, and explicit sequence overrides work
 *   in both single and series calendars.
 * - **Optional properties are omitted rather than printed blank.** Empty or whitespace-only
 *   locations drop `LOCATION:`, and missing or non-`WP_User` participants omit `ORGANIZER` and
 *   `ATTENDEE` lines.
 * - **`TEXT` and `CN` parameter escaping follow RFC 5545.** HTML entities decode before backslash,
 *   semicolon, comma, and newline escaping; double quotes in `CN` become apostrophes, and
 *   control characters plus Unicode line separators (`U+2028`, `U+2029`, `U+0085`) become
 *   spaces so injected newlines cannot forge properties.
 * - **Line folding stays within 75 octets on UTF-8 boundaries.** Long ASCII and multi-byte
 *   strings never split inside a multi-byte character, unfold losslessly, and fall back to byte
 *   splitting without failing if input contains invalid UTF-8 bytes.
 * - **`build_many()` and filters preserve per-session overrides.** Each entry keeps its own UID,
 *   `description`, and `sequence`, and `wpcpm_call_ics` / `wpcpm_series_ics` filters run.
 * - **`tempfile()` and `cleanup()` isolate scratch files and guard `rmdir()`.** Temp files land
 *   under unique `wpcpm-*` directories inside `get_temp_dir()`, fail cleanly when `get_temp_dir()`
 *   is missing or not writable, and `cleanup()` never removes non-`wpcpm-` parent directories.
 *
 * Run from the plugin root:  php bin/test-ics.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

date_default_timezone_set( 'UTC' );

require_once __DIR__ . '/stubs/temp-dir.php';

$GLOBALS['home_url']          = 'https://credits.example.test/program';
$GLOBALS['temp_dir_override'] = null;
$GLOBALS['filters']           = array();

/**
 * Minimal WP_User stand-in carrying the fields WPCPM_ICS reads.
 */
class WP_User {

	/**
	 * User email address.
	 *
	 * @var string
	 */
	public $user_email = '';

	/**
	 * User display name.
	 *
	 * @var string
	 */
	public $display_name = '';

	/**
	 * Constructor.
	 *
	 * @param string $email        User email address.
	 * @param string $display_name Display name.
	 */
	public function __construct( $email = '', $display_name = '' ) {
		$this->user_email   = (string) $email;
		$this->display_name = (string) $display_name;
	}
}

/** Return the configured test home URL. */
function home_url() {
	return $GLOBALS['home_url'];
}

/** Parse a URL or URL component as WordPress core's wp_parse_url() does. */
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( (string) $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
}

/** Decode HTML entities including quotes as WordPress core's wp_specialchars_decode() does. */
function wp_specialchars_decode( $text, $quote_style = ENT_NOQUOTES ) {
	return htmlspecialchars_decode( (string) $text, $quote_style );
}

/** Register a filter callback for testing hooks. */
function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['filters'][ $hook ][ (int) $priority ][] = array(
		'callback'      => $callback,
		'accepted_args' => (int) $accepted_args,
	);
	return true;
}

/** Apply registered test filter callbacks and return the filtered value. */
function apply_filters( $hook, $value ) {
	$args = func_get_args();
	if ( empty( $GLOBALS['filters'][ $hook ] ) ) {
		return $value;
	}
	ksort( $GLOBALS['filters'][ $hook ] );
	foreach ( $GLOBALS['filters'][ $hook ] as $callbacks ) {
		foreach ( $callbacks as $entry ) {
			$pass  = array_slice( $args, 1, $entry['accepted_args'] );
			$value = call_user_func_array( $entry['callback'], $pass );
			$args[1] = $value;
		}
	}
	return $value;
}

/** Return the run's isolated temp directory unless overridden by a test case. */
function get_temp_dir() {
	if ( null !== $GLOBALS['temp_dir_override'] ) {
		return $GLOBALS['temp_dir_override'];
	}
	return wpcpm_test_temp_dir();
}

/** Generate a deterministic-length alphanumeric string for temp directories. */
function wp_generate_password( $length = 12, $special_chars = true, $extra_special_chars = false ) {
	static $counter = 0;
	++$counter;
	$alphabet = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
	$out      = '';
	for ( $i = 0; $i < (int) $length; $i++ ) {
		$out .= $alphabet[ ( $counter * 7 + $i * 13 ) % strlen( $alphabet ) ];
	}
	return $out;
}

/** Recursively create a directory when it does not already exist. */
function wp_mkdir_p( $target ) {
	if ( is_dir( $target ) ) {
		return true;
	}
	return @mkdir( $target, 0777, true );
}

/** Sanitize a filename to a safe single-segment basename. */
function sanitize_file_name( $filename ) {
	$filename = str_replace( '\\', '/', (string) $filename );
	$filename = basename( $filename );
	$filename = preg_replace( '/\s+/', '-', $filename );
	$filename = preg_replace( '/[^a-zA-Z0-9._-]/', '', $filename );
	return trim( (string) $filename, '.-' );
}

/** Delete a file when it exists. */
function wp_delete_file( $file ) {
	if ( is_string( $file ) && '' !== $file && file_exists( $file ) ) {
		unlink( $file );
	}
}

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ics.php';

$fail = 0;

/**
 * Assert strict equality and report the outcome.
 *
 * @param string $label    Check description.
 * @param mixed  $actual   Actual value.
 * @param mixed  $expected Expected value.
 */
function ck( $label, $actual, $expected ) {
	global $fail;
	$ok = ( $actual === $expected );
	if ( ! $ok ) {
		++$fail;
	}
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		echo '       expected: ' . var_export( $expected, true ) . "\n";
		echo '       actual:   ' . var_export( $actual, true ) . "\n";
	}
}

/**
 * Unfold RFC 5545 folded lines into logical content lines.
 *
 * @param string $ics Raw ICS payload.
 * @return string[]
 */
function unfold_lines( $ics ) {
	$unfolded = str_replace( "\r\n ", '', (string) $ics );
	return explode( "\r\n", rtrim( $unfolded, "\r\n" ) );
}

/**
 * Find the first unfolded line starting with the given prefix.
 *
 * @param string[] $lines  Unfolded lines.
 * @param string   $prefix Prefix such as `SUMMARY:`.
 * @return string|null
 */
function find_line( array $lines, $prefix ) {
	foreach ( $lines as $line ) {
		if ( 0 === strpos( $line, $prefix ) ) {
			return $line;
		}
	}
	return null;
}

$mentor  = new WP_User( 'mentor@example.test', 'Jane Mentor' );
$student = new WP_User( 'student@example.test', 'Alex Student' );
$start   = gmmktime( 14, 30, 0, 9, 15, 2026 );
$end     = gmmktime( 15, 0, 0, 9, 15, 2026 );
$facts   = array(
	'id'    => 101,
	'start' => $start,
	'end'   => $end,
);

echo "=== uid() builds stable host-scoped identifiers ===\n";

$GLOBALS['home_url'] = 'https://credits.example.test/program';
ck( 'uid() formats integer call ID and host', WPCPM_ICS::uid( 101 ), 'wpcpm-call-101@credits.example.test' );
ck( 'uid() casts numeric string IDs to integer', WPCPM_ICS::uid( '42' ), 'wpcpm-call-42@credits.example.test' );

$GLOBALS['home_url'] = '/relative-only';
ck( 'uid() falls back to localhost when home_url() has no host', WPCPM_ICS::uid( 7 ), 'wpcpm-call-7@localhost' );

$GLOBALS['home_url'] = 'https://credits.example.test/program';

echo "\n=== build() envelopes, methods, timestamps, and SEQUENCE defaults ===\n";

$request_ics   = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $mentor, $student, 'Call Title', 'Call notes', 'https://meet.example.test/room' );
$request_lines = unfold_lines( $request_ics );

ck( 'build() ends with CRLF', substr( $request_ics, -2 ), "\r\n" );
ck( 'no bare LF outside CRLF line endings', preg_match( '/(?<!\r)\n/', $request_ics ), 0 );
ck( 'starts with BEGIN:VCALENDAR and ends with END:VCALENDAR', array( $request_lines[0], end( $request_lines ) ), array( 'BEGIN:VCALENDAR', 'END:VCALENDAR' ) );
ck( 'VERSION and CALSCALE are set', array( in_array( 'VERSION:2.0', $request_lines, true ), in_array( 'CALSCALE:GREGORIAN', $request_lines, true ) ), array( true, true ) );
ck( 'PRODID identifies WPCredits Program Manager', in_array( 'PRODID:-//WordPress Credits Program//WPCredits Program Manager//EN', $request_lines, true ), true );
ck( 'REQUEST method sets METHOD, STATUS, TRANSP, and SEQUENCE:0', array(
	find_line( $request_lines, 'METHOD:' ),
	find_line( $request_lines, 'STATUS:' ),
	find_line( $request_lines, 'TRANSP:' ),
	find_line( $request_lines, 'SEQUENCE:' ),
), array( 'METHOD:REQUEST', 'STATUS:CONFIRMED', 'TRANSP:OPAQUE', 'SEQUENCE:0' ) );
ck( 'DTSTART and DTEND are UTC stamps', array(
	find_line( $request_lines, 'DTSTART:' ),
	find_line( $request_lines, 'DTEND:' ),
), array( 'DTSTART:20260915T143000Z', 'DTEND:20260915T150000Z' ) );
ck( 'DTSTAMP matches UTC timestamp pattern', 1 === preg_match( '/^DTSTAMP:\d{8}T\d{6}Z$/', (string) find_line( $request_lines, 'DTSTAMP:' ) ), true );

$cancel_ics   = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_CANCEL, $mentor, $student, 'Call Title', 'Call notes' );
$cancel_lines = unfold_lines( $cancel_ics );

ck( 'CANCEL shares the exact UID of REQUEST', find_line( $cancel_lines, 'UID:' ), find_line( $request_lines, 'UID:' ) );
ck( 'CANCEL sets METHOD:CANCEL, STATUS:CANCELLED, and SEQUENCE:1', array(
	find_line( $cancel_lines, 'METHOD:' ),
	find_line( $cancel_lines, 'STATUS:' ),
	find_line( $cancel_lines, 'SEQUENCE:' ),
), array( 'METHOD:CANCEL', 'STATUS:CANCELLED', 'SEQUENCE:1' ) );

$fallback_lines = unfold_lines( WPCPM_ICS::build( $facts, 'PUBLISH', $mentor, $student, 'Call Title', 'Call notes' ) );
ck( 'unrecognized method falls back to METHOD:REQUEST and SEQUENCE:0', array(
	find_line( $fallback_lines, 'METHOD:' ),
	find_line( $fallback_lines, 'STATUS:' ),
	find_line( $fallback_lines, 'SEQUENCE:' ),
), array( 'METHOD:REQUEST', 'STATUS:CONFIRMED', 'SEQUENCE:0' ) );

$seq_high_lines = unfold_lines( WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $mentor, $student, 'Title', 'Body', '', 4 ) );
$seq_zero_lines = unfold_lines( WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_CANCEL, $mentor, $student, 'Title', 'Body', '', 0 ) );
$seq_neg_lines  = unfold_lines( WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_CANCEL, $mentor, $student, 'Title', 'Body', '', -3 ) );
ck( 'explicit positive sequence overrides default', find_line( $seq_high_lines, 'SEQUENCE:' ), 'SEQUENCE:4' );
ck( 'explicit 0 sequence overrides CANCEL default of 1', find_line( $seq_zero_lines, 'SEQUENCE:' ), 'SEQUENCE:0' );
ck( 'negative sequence clamps to 0', find_line( $seq_neg_lines, 'SEQUENCE:' ), 'SEQUENCE:0' );

echo "\n=== Optional LOCATION, ORGANIZER, and ATTENDEE lines ===\n";

$blank_loc_lines = unfold_lines( WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $mentor, $student, 'Title', 'Body', "  \t\n " ) );
ck( 'whitespace-only where omits LOCATION', find_line( $blank_loc_lines, 'LOCATION:' ), null );
ck( 'non-empty where emits LOCATION', find_line( $request_lines, 'LOCATION:' ), 'LOCATION:https://meet.example.test/room' );

$no_people_lines = unfold_lines( WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, null, new WP_User( '', 'No Email' ), 'Title', 'Body' ) );
ck( 'null mentor and empty-email student omit ORGANIZER and ATTENDEE', array(
	find_line( $no_people_lines, 'ORGANIZER' ),
	find_line( $no_people_lines, 'ATTENDEE' ),
), array( null, null ) );

$fake_user       = new stdClass();
$fake_user->user_email   = 'fake@example.test';
$fake_user->display_name = 'Fake';
$std_user_lines  = unfold_lines( WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $fake_user, $student, 'Title', 'Body' ) );
ck( 'non-WP_User mentor omits ORGANIZER while keeping WP_User student ATTENDEE', array(
	find_line( $std_user_lines, 'ORGANIZER' ),
	find_line( $std_user_lines, 'ATTENDEE' ),
), array(
	null,
	'ATTENDEE;CN="Alex Student";ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:student@example.test',
) );
ck( 'valid mentor and student emit ORGANIZER and two ATTENDEE lines', array(
	find_line( $request_lines, 'ORGANIZER' ),
	count( array_values( array_filter( $request_lines, static function ( $line ) { return 0 === strpos( $line, 'ATTENDEE' ); } ) ) ),
), array(
	'ORGANIZER;CN="Jane Mentor":mailto:mentor@example.test',
	2,
) );

echo "\n=== TEXT escaping, HTML decoding, and CN parameter sanitizing ===\n";

$tricky_mentor  = new WP_User( 'tricky@example.test', "O&#039;Brien, \"Alex\"; Lead:\nLine\r\nBreak\xE2\x80\xA8Two\xE2\x80\xA9Three\xC2\x85Four\t\x00\x7FEnd &amp; Co" );
$escaped_lines  = unfold_lines(
	WPCPM_ICS::build(
		$facts,
		WPCPM_ICS::METHOD_REQUEST,
		$tricky_mentor,
		null,
		'Review: A &amp; B; C, D \ E',
		"Line 1\r\nLine 2\rLine 3\nSemi;Comma,Back\\Slash &quot;Q&quot;",
		'Room; A, B\\C'
	)
);

ck( 'SUMMARY decodes entities and escapes backslash, semicolon, comma', find_line( $escaped_lines, 'SUMMARY:' ), 'SUMMARY:Review: A & B\; C\, D \\\\ E' );
ck( 'DESCRIPTION normalizes CRLF, CR, and LF to literal \\n without double-escaping', find_line( $escaped_lines, 'DESCRIPTION:' ), 'DESCRIPTION:Line 1\nLine 2\nLine 3\nSemi\;Comma\,Back\\\\Slash "Q"' );
ck( 'LOCATION escapes semicolon, comma, and backslash', find_line( $escaped_lines, 'LOCATION:' ), 'LOCATION:Room\; A\, B\\\\C' );
ck(
	'CN parameter decodes entities, replaces quotes with apostrophes, strips separators and control chars, keeps , ; :',
	find_line( $escaped_lines, 'ORGANIZER' ),
	'ORGANIZER;CN="O\'Brien, \'Alex\'; Lead: Line Break Two Three Four End & Co":mailto:tricky@example.test'
);

echo "\n=== RFC 5545 75-octet folding and UTF-8 boundary safety ===\n";

$short_ics   = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, null, null, 'Short', 'Brief note' );
$short_lines = explode( "\r\n", rtrim( $short_ics, "\r\n" ) );
ck( 'lines at or under 75 octets are not folded', count( array_filter( $short_lines, static function ( $line ) { return 0 === strpos( $line, ' ' ); } ) ), 0 );

$long_ascii_body  = str_repeat( 'abcdefghij', 20 );
$long_ascii_ics   = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, null, null, 'ASCII Fold', $long_ascii_body );
$long_ascii_phys  = explode( "\r\n", rtrim( $long_ascii_ics, "\r\n" ) );
$max_ascii_octets = max( array_map( 'strlen', $long_ascii_phys ) );

ck( 'every physical line stays within 75 octets for long ASCII', $max_ascii_octets <= 75, true );
ck( 'unfolding restores the exact 200-char ASCII description', find_line( unfold_lines( $long_ascii_ics ), 'DESCRIPTION:' ), 'DESCRIPTION:' . $long_ascii_body );

// Place 3-byte Bengali characters and 4-byte emoji across both the 75-octet and 74-octet boundaries.
$utf8_body    = str_repeat( 'a', 60 ) . str_repeat( "\xE0\xA6\x85", 25 ) . str_repeat( "\xF0\x9F\x98\x80", 12 );
$utf8_ics     = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, null, null, 'UTF8', $utf8_body );
$utf8_phys    = explode( "\r\n", rtrim( $utf8_ics, "\r\n" ) );
$utf8_valid   = true;
$utf8_max_len = 0;

foreach ( $utf8_phys as $phys_line ) {
	if ( strlen( $phys_line ) > $utf8_max_len ) {
		$utf8_max_len = strlen( $phys_line );
	}
	if ( 1 !== preg_match( '//u', $phys_line ) ) {
		$utf8_valid = false;
	}
}

ck( 'every folded multi-byte physical line stays within 75 octets', $utf8_max_len <= 75, true );
ck( 'every folded physical line remains valid UTF-8 (no split codepoints)', $utf8_valid, true );
ck( 'unfolding restores the exact multi-byte description', find_line( unfold_lines( $utf8_ics ), 'DESCRIPTION:' ), 'DESCRIPTION:' . $utf8_body );

$invalid_utf8_body = "prefix-\xFF\xFE-" . str_repeat( 'z', 90 );
$invalid_utf8_ics  = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, null, null, 'Fallback', $invalid_utf8_body );
$invalid_phys      = explode( "\r\n", rtrim( $invalid_utf8_ics, "\r\n" ) );
ck( 'invalid UTF-8 falls back cleanly and stays within 75 octets', max( array_map( 'strlen', $invalid_phys ) ) <= 75, true );
ck( 'unfolding restores invalid UTF-8 byte fallback payload intact', find_line( unfold_lines( $invalid_utf8_ics ), 'DESCRIPTION:' ), 'DESCRIPTION:' . $invalid_utf8_body );

echo "\n=== build_many() series events and filters ===\n";

$series_list = array(
	array(
		'id'          => 201,
		'start'       => $start,
		'end'         => $end,
		'description' => 'Session 1 custom note',
		'sequence'    => 3,
	),
	array(
		'id'    => 202,
		'start' => $start + 86400,
		'end'   => $end + 86400,
	),
);

$series_ics   = WPCPM_ICS::build_many( $series_list, WPCPM_ICS::METHOD_REQUEST, $mentor, $student, 'Group Call', 'Shared series note', 'https://meet.example.test/series' );
$series_lines = unfold_lines( $series_ics );

ck( 'build_many() wraps two VEVENT blocks in one VCALENDAR', array(
	count( array_keys( $series_lines, 'BEGIN:VCALENDAR', true ) ),
	count( array_keys( $series_lines, 'BEGIN:VEVENT', true ) ),
	count( array_keys( $series_lines, 'END:VEVENT', true ) ),
), array( 1, 2, 2 ) );
ck( 'series events carry distinct UIDs matching uid()', array(
	in_array( 'UID:wpcpm-call-201@credits.example.test', $series_lines, true ),
	in_array( 'UID:wpcpm-call-202@credits.example.test', $series_lines, true ),
), array( true, true ) );
ck( 'series events preserve per-item description and shared fallback', array(
	in_array( 'DESCRIPTION:Session 1 custom note', $series_lines, true ),
	in_array( 'DESCRIPTION:Shared series note', $series_lines, true ),
), array( true, true ) );
ck( 'series events preserve per-item sequence and method-default fallback', array(
	in_array( 'SEQUENCE:3', $series_lines, true ),
	in_array( 'SEQUENCE:0', $series_lines, true ),
), array( true, true ) );

$empty_series = unfold_lines( WPCPM_ICS::build_many( array(), WPCPM_ICS::METHOD_CANCEL, $mentor, $student, 'Empty', 'None' ) );
ck( 'empty build_many() still emits a valid VCALENDAR envelope', array(
	$empty_series[0],
	find_line( $empty_series, 'METHOD:' ),
	find_line( $empty_series, 'BEGIN:VEVENT' ),
	end( $empty_series ),
), array( 'BEGIN:VCALENDAR', 'METHOD:CANCEL', null, 'END:VCALENDAR' ) );

$GLOBALS['filters'] = array();
$call_filter_args   = null;
$series_filter_args = null;
add_filter(
	'wpcpm_call_ics',
	static function ( $ics, $seen_facts, $seen_method ) use ( &$call_filter_args ) {
		$call_filter_args = array( $seen_facts['id'], $seen_method );
		return $ics . "X-CALL-FILTER:yes\r\n";
	},
	10,
	3
);
add_filter(
	'wpcpm_series_ics',
	static function ( $ics, $seen_list, $seen_method ) use ( &$series_filter_args ) {
		$series_filter_args = array( count( $seen_list ), $seen_method );
		return $ics . "X-SERIES-FILTER:yes\r\n";
	},
	10,
	3
);

$filtered_call   = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_CANCEL, $mentor, $student, 'T', 'B' );
$filtered_series = WPCPM_ICS::build_many( $series_list, WPCPM_ICS::METHOD_REQUEST, $mentor, $student, 'T', 'B' );

ck( 'wpcpm_call_ics filter receives facts and method and modifies output', array(
	$call_filter_args,
	false !== strpos( $filtered_call, 'X-CALL-FILTER:yes' ),
), array( array( 101, WPCPM_ICS::METHOD_CANCEL ), true ) );
ck( 'wpcpm_series_ics filter receives facts_list and method and modifies output', array(
	$series_filter_args,
	false !== strpos( $filtered_series, 'X-SERIES-FILTER:yes' ),
), array( array( 2, WPCPM_ICS::METHOD_REQUEST ), true ) );

$GLOBALS['filters'] = array();

echo "\n=== tempfile() and cleanup() lifecycle ===\n";

$GLOBALS['temp_dir_override'] = '';
ck( 'tempfile() returns empty string when get_temp_dir() is empty', WPCPM_ICS::tempfile( $request_ics ), '' );

$GLOBALS['temp_dir_override'] = wpcpm_test_temp_dir() . 'missing-parent/sub/';
ck( 'tempfile() returns empty string when temp dir is not writable', WPCPM_ICS::tempfile( $request_ics ), '' );

$GLOBALS['temp_dir_override'] = null;

$path_a = WPCPM_ICS::tempfile( $request_ics, '../escaped/my call.ics' );
$path_b = WPCPM_ICS::tempfile( $cancel_ics, 'my call.ics' );

ck( 'tempfile() creates an existing file inside a wpcpm- directory', '' !== $path_a && file_exists( $path_a ), true );
ck( 'tempfile() writes the exact ICS payload', file_get_contents( $path_a ), $request_ics );
ck( 'tempfile() sanitizes filename without traversal', basename( $path_a ), 'my-call.ics' );
ck( 'consecutive tempfile() calls produce distinct directories', dirname( $path_a ) !== dirname( $path_b ), true );

WPCPM_ICS::cleanup( $path_a );
WPCPM_ICS::cleanup( $path_b );
ck( 'cleanup() deletes created temporary files', array( file_exists( $path_a ), file_exists( $path_b ) ), array( false, false ) );

if ( '/' === DIRECTORY_SEPARATOR ) {
	ck( 'cleanup() removes empty wpcpm- directories on POSIX filesystems', array( is_dir( dirname( $path_a ) ), is_dir( dirname( $path_b ) ) ), array( false, false ) );
}

// Guard check: cleanup() removes the file inside a non-wpcpm- directory without deleting that directory.
$keep_dir  = wpcpm_test_temp_dir() . 'keep-me';
$keep_file = $keep_dir . '/note.ics';
wp_mkdir_p( $keep_dir );
file_put_contents( $keep_file, 'test' );
WPCPM_ICS::cleanup( $keep_file );
ck( 'cleanup() deletes file but preserves non-wpcpm- parent directory', array( file_exists( $keep_file ), is_dir( $keep_dir ) ), array( false, true ) );

// No-op safety on empty and missing paths.
WPCPM_ICS::cleanup( '' );
WPCPM_ICS::cleanup( wpcpm_test_temp_dir() . 'does-not-exist.ics' );
ck( 'cleanup() ignores empty and nonexistent paths cleanly', true, true );

echo "\n=== Loader and uninstaller wiring ===\n";

$loader    = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' );
$uninstall = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'uninstall.php' );

ck( 'main plugin file loads class-wpcpm-ics.php', false !== strpos( $loader, "require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ics.php';" ), true );
ck( 'uninstall.php loads class-wpcpm-ics.php', false !== strpos( $uninstall, "require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-ics.php';" ), true );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
