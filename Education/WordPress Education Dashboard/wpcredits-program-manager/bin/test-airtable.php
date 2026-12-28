<?php
/**
 * Does the Airtable client stay under Airtable's rate limit, and stay away once told off?
 *
 * Airtable allows five requests per second per base and answers the sixth with a 429 that
 * locks the whole base for thirty seconds - for every client, not only the one that
 * overstepped. Two live-read paths on this site can be reached by Subscriber-based
 * accounts, so a browser can take the base offline for the syncs, the mentors and the
 * managers at once. This suite pins the three things that stop that: the pacing that keeps
 * one process under five a second, the backoff a 429 records where every other process
 * sees it, and the split between a cron tick that may sleep a few seconds out and a page
 * render that must not. It also pins the case-insensitive formula the institution report
 * relies on, and that the client's older answers did not move.
 *
 * Nothing here touches the network or really sleeps: the transport is a queue of canned
 * responses, and the clock, the sleeper and the "may this process block" check are
 * stand-ins the suite drives by hand. The last one is why the check is injectable at all:
 * this script runs under the CLI, which the real check counts as able to wait.
 *
 * Run from the plugin root:  php bin/test-airtable.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['opts']  = array();
$GLOBALS['now']   = 1700000000.0;
$GLOBALS['mode']  = 'web';
$GLOBALS['queue'] = array();
$GLOBALS['sent']  = array();
$GLOBALS['slept'] = array();

class WP_Error {
	private $code, $message, $data;
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, (int) $d ); }
function trailingslashit( $s ) { return rtrim( (string) $s, '/' ) . '/'; }
function add_query_arg( $args, $url ) { return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['wpcpm_test_actions'][] = array( $hook, $callback, $priority ); return true; }
function get_transient( $k ) { return array_key_exists( $k, $GLOBALS['transients'] ) ? $GLOBALS['transients'][ $k ] : false; }
function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['transients'][ $k ] = $v; $GLOBALS['ttl'][ $k ] = $ttl; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ], $GLOBALS['ttl'][ $k ] ); return true; }
function wp_doing_cron() { return ! empty( $GLOBALS['doing_cron'] ); }

/**
 * The transport: hands out canned responses in order and remembers what was sent.
 *
 * An empty queue is a mistake in the test, not in the code, so it throws rather than
 * inventing a response an assertion might then pass on.
 */
function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['sent'][] = array( 'url' => $url, 'args' => $args );

	if ( empty( $GLOBALS['queue'] ) ) {
		throw new Exception( 'wp_remote_request() called with nothing queued: ' . $url );
	}

	return array_shift( $GLOBALS['queue'] );
}
function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) ? ( $r['response']['code'] ?? 200 ) : 0; }
function wp_remote_retrieve_body( $r ) { return is_array( $r ) ? ( $r['body'] ?? '' ) : ''; }
/**
 * Case-insensitive, as the real one is: it reads through Requests' header dictionary,
 * and Airtable spells the header `Retry-After` while the code asks for `retry-after`.
 */
function wp_remote_retrieve_header( $r, $h ) {
	foreach ( ( is_array( $r ) && isset( $r['headers'] ) ) ? $r['headers'] : array() as $name => $value ) {
		if ( strtolower( $name ) === strtolower( $h ) ) {
			return $value;
		}
	}

	return '';
}

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';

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

/* ---- the stand-ins ------------------------------------------------------- */

// The clock is a number the suite moves by hand. The sleeper records what it was asked
// for and moves the clock by that much, which is what a real sleep does to a real clock,
// so the code's own "read the time again after pausing" logic sees time pass.
$GLOBALS['clock']    = static function () { return $GLOBALS['now']; };
$GLOBALS['sleeper']  = static function ( $seconds ) { $GLOBALS['slept'][] = $seconds; $GLOBALS['now'] += $seconds; };
$GLOBALS['can_wait'] = static function () { return 'cron' === $GLOBALS['mode']; };

/**
 * A fresh scenario: no recorded backoff, no recent requests, nothing queued or sent.
 *
 * @param string $mode 'web' for a page render, 'cron' for a process that may sleep.
 */
function fresh( $mode = 'web' ) {
	WPCPM_Airtable::for_tests( $GLOBALS['clock'], $GLOBALS['sleeper'], $GLOBALS['can_wait'] );
	$GLOBALS['mode']  = $mode;
	$GLOBALS['now']   = 1700000000.0;
	$GLOBALS['opts']  = array();
	$GLOBALS['transients'] = array();
	$GLOBALS['ttl']   = array();
	$GLOBALS['queue'] = array();
	$GLOBALS['sent']  = array();
	$GLOBALS['slept'] = array();
}

/**
 * A canned HTTP API response in the shape wp_remote_request() returns.
 */
function response( $code, $body = array( 'records' => array() ), $headers = array() ) {
	return array(
		'response' => array( 'code' => $code ),
		'headers'  => $headers,
		'body'     => is_string( $body ) ? $body : json_encode( $body ),
	);
}
function queue( $response ) { $GLOBALS['queue'][] = $response; }
function sent() { return count( $GLOBALS['sent'] ); }
function error_shape( $e ) {
	if ( ! is_wp_error( $e ) ) {
		return array( 'not an error', $e );
	}
	$data = (array) $e->get_error_data();
	return array( $e->get_error_code(), $data['status'] ?? null, $data['retry_after'] ?? null );
}

$airtable = new WPCPM_Airtable( array( 'api_token' => 'patTEST', 'base_id' => 'appTEST' ) );
$ok_page  = response( 200, array( 'records' => array( array( 'id' => 'rec1', 'fields' => array() ) ) ) );

/* ---- formula_in() -------------------------------------------------------- */

echo "=== formula_in() ===\n";

ck( 'one value is a bare equality',
	$airtable->formula_in( 'Status', array( 'Active' ) ),
	"{Status} = 'Active'" );

ck( 'two values are an OR()',
	$airtable->formula_in( 'Status', array( 'Active', 'Paused' ) ),
	"OR({Status} = 'Active',{Status} = 'Paused')" );

ck( 'nothing to filter on is an empty formula',
	$airtable->formula_in( 'Status', array( '', null ) ),
	'' );

ck( 'an explicit false is the two-argument form, byte for byte',
	$airtable->formula_in( 'Status', array( 'Active', 'Paused' ), false ),
	$airtable->formula_in( 'Status', array( 'Active', 'Paused' ) ) );

// The field side is Airtable's LOWER(); the needle is lowercased here, and the quote
// in the address is still escaped after it.
ck( 'lower wraps the field in LOWER() and lowercases the needle, still escaping a quote',
	$airtable->formula_in( 'Email', array( "Ann.O'Neil@Example.ORG" ), true ),
	"LOWER({Email}) = 'ann.o\\'neil@example.org'" );

// The first domain is upper case on purpose: the needle is lowercased whole, and two lower-case
// placeholder domains would have left that half of the assertion comparing a value with itself.
ck( 'lower with two values wraps each test',
	$airtable->formula_in( 'Email', array( 'A@INSTITUTION.example', 'B@institution-2.example' ), true ),
	"OR(LOWER({Email}) = 'a@institution.example',LOWER({Email}) = 'b@institution-2.example')" );

ck( 'lower still escapes the field name',
	$airtable->formula_in( 'Odd}Name', array( 'x' ), true ),
	"LOWER({Odd\\}Name}) = 'x'" );

// The needle goes through mb_strtolower(), which folds the L with a stroke that
// strtolower() would have left standing. This pins the mechanism only: the docblock
// says why the flag is still not for names.
ck( 'the needle is folded with mb_strtolower(), not strtolower()',
	$airtable->formula_in( 'Name', array( 'Łódź' ), true ),
	"LOWER({Name}) = 'łódź'" );

// The fourth argument (the final fix wave, item 4): the column's surrounding spaces trimmed by
// Airtable's TRIM(), outside LOWER() when both are asked, and the value trimmed here, so the
// duplicate finder's re-read asks for an address the way the scan grouped it without building a
// formula of its own.
ck( 'trim wraps the lowered field in TRIM(), trims and lowercases the needle, and still escapes a quote',
	$airtable->formula_in( 'Email', array( " Ann.O'Neil@Example.ORG " ), true, true ),
	"TRIM(LOWER({Email})) = 'ann.o\\'neil@example.org'" );

ck( 'trim with two values wraps each test',
	$airtable->formula_in( 'Email', array( 'A@INSTITUTION.example', 'b@institution-2.example ' ), true, true ),
	"OR(TRIM(LOWER({Email})) = 'a@institution.example',TRIM(LOWER({Email})) = 'b@institution-2.example')" );

ck( 'trim still escapes the field name, and works without lower',
	array( $airtable->formula_in( 'Odd}Name', array( 'x' ), true, true ), $airtable->formula_in( 'Name', array( ' Ann ' ), false, true ) ),
	array( "TRIM(LOWER({Odd\\}Name})) = 'x'", "TRIM({Name}) = 'Ann'" ) );

ck( 'a value that is only spaces is nothing to filter on once trimmed, not a test for an empty cell',
	$airtable->formula_in( 'Email', array( '   ', '' ), true, true ),
	'' );

ck( 'an explicit false is the three-argument form, byte for byte',
	$airtable->formula_in( 'Email', array( ' A@X.example ' ), true, false ),
	$airtable->formula_in( 'Email', array( ' A@X.example ' ), true ) );

/* ---- formula_contains() -------------------------------------------------- */

echo "\n=== formula_contains() ===\n";

// For the profile columns, where the base holds a URL and the thing being looked for is a
// handle: equality would miss every row.
ck( 'one needle is a bare FIND against the lowered column',
	$airtable->formula_contains( 'WP Profile', array( 'student-one' ) ),
	"FIND('student-one', LOWER({WP Profile})) > 0" );

ck( 'two needles are an OR()',
	$airtable->formula_contains( 'WP Profile', array( 'student-one', 'student-two' ) ),
	"OR(FIND('student-one', LOWER({WP Profile})) > 0,FIND('student-two', LOWER({WP Profile})) > 0)" );

ck( 'nothing to look for is an empty formula',
	$airtable->formula_contains( 'WP Profile', array( '', null ) ),
	'' );

// The needle comes out of a CSV somebody outside the program uploaded, which is exactly why
// the quoting lives in this class rather than in the module that builds the query.
ck( 'a quote in the needle is escaped',
	$airtable->formula_contains( 'WP Profile', array( "o'neil" ) ),
	"FIND('o\\'neil', LOWER({WP Profile})) > 0" );

ck( 'and so is the field name',
	$airtable->formula_contains( 'Odd}Name', array( 'x' ) ),
	"FIND('x', LOWER({Odd\\}Name})) > 0" );

ck( 'the needle is lowered with the column',
	$airtable->formula_contains( 'WP Profile', array( 'Student-One' ) ),
	"FIND('student-one', LOWER({WP Profile})) > 0" );

ck( 'and lowering can be turned off, column and needle together',
	$airtable->formula_contains( 'WP Profile', array( 'Student-One' ), false ),
	"FIND('Student-One', {WP Profile}) > 0" );

/* ---- a 429 is honored --------------------------------------------------- */

echo "\n=== A 429 records a backoff that every later request honours ===\n";

fresh( 'web' );

queue( response( 429, array( 'error' => array( 'type' => 'RATE_LIMIT_REACHED' ) ), array( 'Retry-After' => '7' ) ) );

$r = $airtable->fetch_page( 'tblX' );

ck( 'a forced 429 with Retry-After 7 is the rate-limited error, status 429, retry_after 7',
	error_shape( $r ), array( 'wpcpm_airtable_rate_limited', 429, 7 ) );
ck( 'and says so in words',
	$r->get_error_message(), 'Airtable asked us to wait 7 seconds before sending more requests.' );
ck( 'the option records when the wait ends',
	$GLOBALS['opts']['wpcpm_airtable_backoff'] ?? null, 1700000007 );
ck( 'backoff_remaining() reads it back',
	WPCPM_Airtable::backoff_remaining(), 7 );
ck( 'one request was sent', sent(), 1 );

$r = $airtable->fetch_page( 'tblX' );

ck( 'the next request inside the window, on a page render, is the same error',
	error_shape( $r ), array( 'wpcpm_airtable_rate_limited', 429, 7 ) );
ck( 'without calling wp_remote_request() at all', sent(), 1 );
ck( 'and without sleeping', $GLOBALS['slept'], array() );

$GLOBALS['mode'] = 'cron';

$r = $airtable->fetch_page( 'tblX' );

ck( 'cron with seven seconds left is refused too - a tick spent asleep did no work',
	error_shape( $r ), array( 'wpcpm_airtable_rate_limited', 429, 7 ) );
ck( 'and sends nothing', sent(), 1 );

$GLOBALS['now'] += 4;
$GLOBALS['mode'] = 'web';

$r = $airtable->fetch_page( 'tblX' );

ck( 'a page render with three seconds left is still refused, and told three',
	error_shape( $r ), array( 'wpcpm_airtable_rate_limited', 429, 3 ) );
ck( 'and still sends nothing', sent(), 1 );

$GLOBALS['mode'] = 'cron';
queue( $ok_page );

$r = $airtable->fetch_page( 'tblX' );

ck( 'cron with three seconds left sleeps them out', $GLOBALS['slept'], array( 3 ) );
ck( 'and then calls', sent(), 2 );

echo "\n=== A later refusal recorded by another process outranks this one's memory ===\n";

fresh( 'web' );
queue( response( 429, array( 'error' => array( 'type' => 'RATE_LIMIT_REACHED', 'message' => 'slow down' ) ), array( 'Retry-After' => '7' ) ) );

$r = $airtable->fetch_page( 'tblX' );

ck( 'this process was refused for seven seconds', error_shape( $r ), array( 'wpcpm_airtable_rate_limited', 429, 7 ) );

// Another process is refused thirteen seconds later and records a window ending twenty
// seconds from now; this process's own window ends in seven.
$GLOBALS['opts']['wpcpm_airtable_backoff'] = $GLOBALS['now'] + 20;
$GLOBALS['now'] += 8;

$r = $airtable->fetch_page( 'tblX' );

ck( 'once its own window has passed, a page render still honours the later record',
	error_shape( $r ), array( 'wpcpm_airtable_rate_limited', 429, 12 ) );
ck( 'sends nothing', sent(), 1 );
ck( 'and leaves the other process\'s record standing', $GLOBALS['opts']['wpcpm_airtable_backoff'] ?? null, $GLOBALS['now'] + 12 );
ck( 'backoff_remaining() reports the later one', WPCPM_Airtable::backoff_remaining(), 12 );

$GLOBALS['now'] += 9;
$GLOBALS['mode'] = 'cron';
queue( $ok_page );

$r = $airtable->fetch_page( 'tblX' );

ck( 'cron sleeps out the three seconds the later record has left', $GLOBALS['slept'], array( 3 ) );
ck( 'then sends', sent(), 2 );
ck( 'and the record is cleared once nobody is waiting', array_key_exists( 'wpcpm_airtable_backoff', $GLOBALS['opts'] ), false );
ck( 'and gets its page', is_array( $r ) ? count( $r['records'] ) : $r, 1 );
ck( 'the request that went through deleted the option',
	array_key_exists( 'wpcpm_airtable_backoff', $GLOBALS['opts'] ), false );
ck( 'and cleared the in-process record', WPCPM_Airtable::backoff_remaining(), 0 );

echo "\n=== The clock passing the window is enough on its own ===\n";

fresh( 'web' );

queue( response( 429, array( 'error' => 'rate limited' ) ) );

$r = $airtable->fetch_page( 'tblX' );

ck( 'a 429 with no Retry-After header waits the thirty seconds Airtable means',
	error_shape( $r ), array( 'wpcpm_airtable_rate_limited', 429, 30 ) );
ck( 'and records now plus thirty', $GLOBALS['opts']['wpcpm_airtable_backoff'], 1700000030 );

$GLOBALS['now'] += 31;
queue( $ok_page );

$r = $airtable->fetch_page( 'tblX' );

ck( 'once the clock passes the window a page render goes through', sent(), 2 );
ck( 'without sleeping', $GLOBALS['slept'], array() );
ck( 'and the option is deleted', array_key_exists( 'wpcpm_airtable_backoff', $GLOBALS['opts'] ), false );
ck( 'and a request that went through recorded nothing new', WPCPM_Airtable::backoff_remaining(), 0 );

fresh( 'web' );
queue( response( 429, array(), array( 'Retry-After' => 'soon' ) ) );

ck( 'an unparsable Retry-After also falls back to thirty',
	error_shape( $airtable->fetch_page( 'tblX' ) ), array( 'wpcpm_airtable_rate_limited', 429, 30 ) );

fresh( 'web' );
queue( response( 429, array(), array( 'retry-after' => array( '12', '40' ) ) ) );

ck( 'a header sent twice is read from its first copy, whatever its case',
	error_shape( $airtable->fetch_page( 'tblX' ) ), array( 'wpcpm_airtable_rate_limited', 429, 12 ) );

echo "\n=== The option is how other processes learn about it ===\n";

// The static is empty: this process never saw a 429. The option was written by another
// one, and that is enough.
fresh( 'web' );
$GLOBALS['opts']['wpcpm_airtable_backoff'] = 1700000000 + 20;

ck( 'a backoff another process recorded is refused before anything is sent',
	error_shape( $airtable->fetch_page( 'tblX' ) ), array( 'wpcpm_airtable_rate_limited', 429, 20 ) );
ck( 'nothing was sent', sent(), 0 );

$GLOBALS['mode'] = 'cron';
$GLOBALS['now'] += 18;
queue( $ok_page );

$airtable->fetch_page( 'tblX' );

ck( 'cron sleeps out the two seconds another process left', $GLOBALS['slept'], array( 2 ) );
ck( 'and sends', sent(), 1 );
ck( 'and deletes the option for everybody', array_key_exists( 'wpcpm_airtable_backoff', $GLOBALS['opts'] ), false );

fresh( 'web' );
$GLOBALS['opts']['wpcpm_airtable_backoff'] = (int) $GLOBALS['now'] - 5;
queue( $ok_page );

$airtable->fetch_page( 'tblX' );

ck( 'a stale option from another process is cleared on the way through', sent(), 1 );
ck( 'and deleted', array_key_exists( 'wpcpm_airtable_backoff', $GLOBALS['opts'] ), false );

// With the real check in place this script is a CLI process, which counts as able to
// wait: the same clause that lets a WP-CLI sync sleep a few seconds out.
WPCPM_Airtable::for_tests( $GLOBALS['clock'], $GLOBALS['sleeper'], null );
$GLOBALS['opts']  = array( 'wpcpm_airtable_backoff' => (int) $GLOBALS['now'] + 2 );
$GLOBALS['queue'] = array( $ok_page );
$GLOBALS['sent']  = array();
$GLOBALS['slept'] = array();

$airtable->fetch_page( 'tblX' );

ck( 'the real check counts a CLI process as able to sleep two seconds out', $GLOBALS['slept'], array( 2 ) );
ck( 'and it sends', sent(), 1 );

/* ---- pacing -------------------------------------------------------------- */

echo "\n=== Pacing keeps one process under five a second ===\n";

fresh( 'web' );

for ( $i = 0; $i < 6; $i++ ) {
	queue( $ok_page );
	$airtable->fetch_page( 'tblX' );
}

ck( 'six back-to-back requests all went out', sent(), 6 );
ck( 'and triggered exactly one pacing sleep', count( $GLOBALS['slept'] ), 1 );
ck( 'of the rest of the second',
	abs( $GLOBALS['slept'][0] - 1 ) < 0.0001, true );

queue( $ok_page );
$airtable->fetch_page( 'tblX' );

ck( 'the seventh, in the fresh second the sleep opened, does not sleep', count( $GLOBALS['slept'] ), 1 );

$GLOBALS['now'] += 1;

for ( $i = 0; $i < 5; $i++ ) {
	queue( $ok_page );
	$airtable->fetch_page( 'tblX' );
}

ck( 'five more a second later do not sleep either', count( $GLOBALS['slept'] ), 1 );
ck( 'twelve requests in all', sent(), 12 );

/* ---- the error travels ---------------------------------------------------- */

echo "\n=== fetch_all() hands the error back unchanged ===\n";

fresh( 'web' );
queue( response( 429, array(), array( 'Retry-After' => '9' ) ) );

$r = $airtable->fetch_all( 'tblX' );

ck( 'fetch_all() returns the rate-limited error as it is',
	error_shape( $r ), array( 'wpcpm_airtable_rate_limited', 429, 9 ) );
ck( 'and stops after the one page', sent(), 1 );

/* ---- nothing older moved ------------------------------------------------- */

echo "\n=== The older answers did not move ===\n";

fresh( 'web' );
queue( response( 403, array( 'error' => array( 'type' => 'INVALID_PERMISSIONS_OR_MODEL_NOT_FOUND' ) ) ) );

$r = $airtable->update_records( 'tblX', array( array( 'id' => 'rec1', 'fields' => array( 'Status' => 'Active' ) ) ) );

ck( 'a 403 on a write is the ordinary error with the write-scope hint, word for word',
	array( $r->get_error_code(), $r->get_error_message(), $r->get_error_data() ),
	array(
		'wpcpm_airtable_error',
		'Airtable request failed (HTTP 403): INVALID_PERMISSIONS_OR_MODEL_NOT_FOUND This was a write, so the token most likely lacks the "data.records:write" scope. Add it at airtable.com/create/tokens, or use report-only mode.',
		array( 'status' => 403, 'error_type' => 'INVALID_PERMISSIONS_OR_MODEL_NOT_FOUND' ),
	) );
ck( 'and it was sent as a PATCH', $GLOBALS['sent'][0]['args']['method'], 'PATCH' );
ck( 'a 403 sets no backoff', WPCPM_Airtable::backoff_remaining(), 0 );

queue( response( 403, '' ) );

ck( 'a 403 on a read carries the read-scope hint and "no further detail"',
	$airtable->fetch_page( 'tblX' )->get_error_message(),
	'Airtable request failed (HTTP 403): no further detail Check that the token has the "data.records:read" scope and access to this base.' );

queue( response( 401, array( 'error' => 'unauthorized' ) ) );

ck( 'a 401 on the schema names the schema scope',
	$airtable->fetch_schema()->get_error_message(),
	'Airtable request failed (HTTP 401): unauthorized This was a schema read, so the token most likely lacks the "schema.bases:read" scope.' );

queue( response( 200, 'not json' ) );

ck( 'a 200 that is not JSON is still the bad-response error',
	$airtable->fetch_page( 'tblX' )->get_error_code(), 'wpcpm_airtable_bad_response' );

ck( 'none of which recorded a backoff',
	array( WPCPM_Airtable::backoff_remaining(), array_key_exists( 'wpcpm_airtable_backoff', $GLOBALS['opts'] ) ),
	array( 0, false ) );

echo "\n=== The formula travels percent-encoded, and the record-ID check lives here ===\n";

// add_query_arg() does not encode the values it is handed and the HTTP layer leaves + & = as
// they are, so a formula built from a plus-addressed email reached Airtable with the plus
// decoded as a space and matched nobody: the roster refused a real student, the report withheld
// them, the import created a duplicate, all silently.
$GLOBALS['sent']  = array();
$GLOBALS['queue'] = array( array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => json_encode( array( 'records' => array() ) ) ) );
$client = new WPCPM_Airtable( array( 'api_token' => 'pat-test', 'base_id' => 'appTest' ) );
$client->fetch_page( 'tblX', array( 'formula' => $client->formula_in( 'Email', array( 'anna+wp@example.org', 'b&c@example.org' ), true ), 'fields' => array( 'Email' ) ) );
$url = (string) ( $GLOBALS['sent'][0]['url'] ?? '' );
parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );
ck( 'the plus sign survives the trip as itself', false !== strpos( (string) ( $query['filterByFormula'] ?? '' ), 'anna+wp@example.org' ), true );
ck( 'and so does the ampersand, inside one parameter rather than starting another', false !== strpos( (string) ( $query['filterByFormula'] ?? '' ), "'b&c@example.org'" ), true );
ck( 'because the value is RFC 3986 encoded on the wire', false !== strpos( $url, 'anna%2Bwp%40example.org' ) && false !== strpos( $url, 'b%26c%40example.org' ), true );
ck( 'the fields are still repeated the way Airtable reads them', false !== strpos( $url, 'fields%5B%5D=Email' ), true );

// The record-ID shape is a fact about Airtable, so the client owns it; the Mentors sync keeps an
// alias for one release and the policy no longer depends on that module for its one check.
ck( 'the client declares the record-ID pattern', WPCPM_Airtable::RECORD_ID_PATTERN, '/^rec[A-Za-z0-9]{14}$/' );
ck( 'and tests a value against it', array( WPCPM_Airtable::is_record_id( 'recABCDEFGHIJKLMN' ), WPCPM_Airtable::is_record_id( ' recABCDEFGHIJKLMN ' ), WPCPM_Airtable::is_record_id( 'recABC' ), WPCPM_Airtable::is_record_id( array( 'recABCDEFGHIJKLMN' ) ) ), array( true, true, false, false ) );
$mentors_src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php' );
ck( 'the Mentors sync aliases it rather than keeping its own copy', false !== strpos( $mentors_src, 'return WPCPM_Airtable::is_record_id( $value );' ), true );

echo "\n=== Fields by ID, for a read pinned to field IDs (1.122.24) ===\n";

/**
 * The address one page read is sent to.
 *
 * @param array $args What fetch_page() is asked.
 * @return string
 */
function page_url( array $args ) {
	$GLOBALS['sent']  = array();
	$GLOBALS['queue'] = array( response( 200 ) );

	$client = new WPCPM_Airtable( array( 'api_token' => 'pat-test', 'base_id' => 'appTest' ) );
	$client->fetch_page( 'tblX', $args );

	return (string) ( $GLOBALS['sent'][0]['url'] ?? '' );
}

fresh( 'web' );

$by_name = array(
	'formula' => "{Status} = 'Graduate'",
	'fields'  => array( 'Name', 'Status' ),
	'offset'  => 'itrNEXT/recPAGE0000000001',
);

ck( 'without the argument a page is asked for exactly as before, nothing added',
	page_url( $by_name ),
	'https://api.airtable.com/v0/appTest/tblX?pageSize=100&filterByFormula=%7BStatus%7D%20%3D%20%27Graduate%27&offset=itrNEXT%2FrecPAGE0000000001&fields%5B%5D=Name&fields%5B%5D=Status' );

ck( 'and by_id false is the same address, byte for byte',
	page_url( array_merge( $by_name, array( 'by_id' => false ) ) ), page_url( $by_name ) );

$by_id = page_url(
	array(
		'formula' => "{Status} = 'Graduate'",
		'fields'  => array( 'fldyXVlkChJaO9Q47', 'fldCMdqqJGAUQ9nbV' ),
		'by_id'   => true,
	)
);

parse_str( (string) parse_url( $by_id, PHP_URL_QUERY ), $by_id_query );

ck( 'by_id sends returnFieldsByFieldId=true beside the formula, and the field IDs go as fields[] as names do',
	array( $by_id_query['returnFieldsByFieldId'] ?? null, $by_id_query['filterByFormula'] ?? null, $by_id_query['fields'] ?? null, $by_id_query['pageSize'] ?? null ),
	array( 'true', "{Status} = 'Graduate'", array( 'fldyXVlkChJaO9Q47', 'fldCMdqqJGAUQ9nbV' ), '100' ) );

ck( 'and the records come back as Airtable keys them, untouched',
	( function () {
		fresh( 'web' );
		queue( response( 200, array( 'records' => array( array( 'id' => 'recPAGE0000000002', 'fields' => array( 'fldCMdqqJGAUQ9nbV' => 'Graduate' ) ) ), 'offset' => 'itrMORE' ) ) );

		return ( new WPCPM_Airtable( array( 'api_token' => 'pat-test', 'base_id' => 'appTest' ) ) )->fetch_page( 'tblX', array( 'by_id' => true ) );
	} )(),
	array(
		'records' => array( array( 'id' => 'recPAGE0000000002', 'fields' => array( 'fldCMdqqJGAUQ9nbV' => 'Graduate' ) ) ),
		'offset'  => 'itrMORE',
	) );

echo "\n=== delete_records(): ten at a time, only what Airtable confirms, and a stop says how far it got ===\n";

// Twelve record IDs that say what they are: two batches, the second short.
$del = array();
for ( $i = 1; $i <= 12; $i++ ) {
	$del[] = 'recDELETE' . str_pad( (string) $i, 8, '0', STR_PAD_LEFT );
}

/**
 * Airtable's answer to a DELETE: every ID it deleted, flagged.
 *
 * @param string[] $ids Record IDs.
 * @return array
 */
function deleted_answer( array $ids ) {
	return response( 200, array( 'records' => array_map( static function ( $id ) { return array( 'id' => $id, 'deleted' => true ); }, $ids ) ) );
}

/**
 * The record IDs one sent request named, in order.
 *
 * @param int $i Which request.
 * @return string[]
 */
function sent_records( $i ) {
	parse_str( (string) parse_url( (string) $GLOBALS['sent'][ $i ]['url'], PHP_URL_QUERY ), $query );
	return isset( $query['records'] ) ? (array) $query['records'] : array();
}

fresh( 'web' );
queue( deleted_answer( array_slice( $del, 0, 10 ) ) );
queue( deleted_answer( array_slice( $del, 10 ) ) );
$r = $airtable->delete_records( 'tblX', array_merge( $del, array( 'not-a-record', $del[0] ) ) );

ck( 'twelve IDs go as two DELETEs, ten and then two', array( sent(), $GLOBALS['sent'][0]['args']['method'], $GLOBALS['sent'][1]['args']['method'], count( sent_records( 0 ) ), count( sent_records( 1 ) ) ), array( 2, 'DELETE', 'DELETE', 10, 2 ) );
ck( 'as repeated records[] parameters, and never a value that is not a record ID, nor a repeat', array_merge( sent_records( 0 ), sent_records( 1 ) ), $del );
ck( 'a DELETE carries no body', array_key_exists( 'body', $GLOBALS['sent'][0]['args'] ), false );
ck( 'the answer maps every deleted ID to true', $r, array_fill_keys( $del, true ) );

fresh( 'web' );
queue( response( 200, array( 'records' => array( array( 'id' => $del[0], 'deleted' => true ), array( 'id' => 'recSOMEONEELSE000', 'deleted' => true ) ) ) ) );
ck( 'only a row Airtable confirms, and only one that was asked for, is reported deleted', $airtable->delete_records( 'tblX', array( $del[0], $del[1] ) ), array( $del[0] => true ) );

fresh( 'web' );
queue( deleted_answer( array_slice( $del, 0, 10 ) ) );
queue( response( 422, array( 'error' => array( 'type' => 'INVALID_REQUEST_UNKNOWN' ) ) ) );
$r = $airtable->delete_records( 'tblX', $del );
ck( 'a refused second batch is the error, carrying the ten already deleted', array( $r->get_error_code(), $r->get_error_data()['status'], $r->get_error_data()['deleted'] ), array( 'wpcpm_airtable_error', 422, array_slice( $del, 0, 10 ) ) );

fresh( 'web' );
queue( response( 429, array( 'errors' => array() ), array( 'Retry-After' => '30' ) ) );
$r = $airtable->delete_records( 'tblX', array( $del[0] ) );
ck( 'a rate limit on the first batch is that error, with nothing deleted', array( $r->get_error_code(), $r->get_error_data()['deleted'] ), array( 'wpcpm_airtable_rate_limited', array() ) );

fresh( 'web' );
ck( 'nothing to delete sends nothing', array( $airtable->delete_records( 'tblX', array( 'nope', '' ) ), sent() ), array( array(), 0 ) );

$no_token = new WPCPM_Airtable( array( 'api_token' => '', 'base_id' => 'appTEST' ) );
ck( 'and without a token it refuses before sending', array( $no_token->delete_records( 'tblX', array( $del[0] ) )->get_error_code(), sent() ), array( 'wpcpm_no_token', 0 ) );

echo "\n=== create_records(): a stop says which records it had already created (LOG-13, 1.123.58) ===\n";

/**
 * Airtable's answer to a POST of records: each created, with the ID given.
 *
 * @param string[] $ids Record IDs.
 * @return array
 */
function created_answer( array $ids ) {
	return response( 200, array( 'records' => array_map( static function ( $id ) { return array( 'id' => $id, 'fields' => array() ); }, $ids ) ) );
}

$make = array();
$made = array();
for ( $i = 1; $i <= 12; $i++ ) {
	$make[] = array( 'fields' => array( 'Name' => 'Student ' . $i ) );
	$made[] = 'recCREATED' . str_pad( (string) $i, 7, '0', STR_PAD_LEFT );
}

fresh( 'web' );
queue( created_answer( array_slice( $made, 0, 10 ) ) );
queue( response( 422, array( 'error' => array( 'type' => 'INVALID_VALUE_FOR_COLUMN' ) ) ) );
$r = $airtable->create_records( 'tblX', $make );
ck( 'a create that fails on its second request answers the ids the first created',
	array( sent(), is_wp_error( $r ) ? $r->get_error_code() : $r, is_wp_error( $r ) ? $r->get_error_data()['status'] : null, is_wp_error( $r ) ? ( $r->get_error_data()['created'] ?? null ) : null ),
	array( 2, 'wpcpm_airtable_error', 422, array_slice( $made, 0, 10 ) ) );

fresh( 'web' );
queue( response( 500, array( 'error' => array( 'type' => 'SERVER_ERROR' ) ) ) );
$r = $airtable->create_records( 'tblX', $make );
ck( 'and one that fails on its first answers none, the status as it was', array( $r->get_error_data()['status'], $r->get_error_data()['created'] ), array( 500, array() ) );

fresh( 'web' );
queue( created_answer( array_slice( $made, 0, 10 ) ) );
queue( created_answer( array_slice( $made, 10 ) ) );
ck( 'a create that goes through answers every id, in order', $airtable->create_records( 'tblX', $make ), $made );

echo "\n=== fetch_all() past 100 pages answers capped, not a part of the table (LOG-23, 1.123.58) ===\n";

fresh( 'cron' );
for ( $i = 1; $i <= 100; $i++ ) {
	queue( response( 200, array( 'records' => array( array( 'id' => 'rec' . $i, 'fields' => array() ) ), 'offset' => 'itr' . $i ) ) );
}
$r = $airtable->fetch_all( 'tblX' );
ck( 'fetch_all() past 100 pages answers capped, not a part of the table',
	array( sent(), is_wp_error( $r ) ? $r->get_error_code() : count( $r ), is_wp_error( $r ) ? $r->get_error_message() : '' ),
	array( 100, 'wpcpm_airtable_capped', 'Airtable has more than 10,000 rows to give for this read, and one read stops at that many, so nothing was counted.' ) );

fresh( 'cron' );
for ( $i = 1; $i <= 100; $i++ ) {
	queue( response( 200, array( 'records' => array( array( 'id' => 'rec' . $i, 'fields' => array() ) ) ) + ( $i < 100 ? array( 'offset' => 'itr' . $i ) : array() ) ) );
}
$r = $airtable->fetch_all( 'tblX' );
ck( 'and a table that ends on its hundredth page is read whole', array( sent(), is_wp_error( $r ) ? $r->get_error_code() : count( $r ) ), array( 100, 100 ) );

echo "\n=== Creating a column, the one call that uses the schema token ===\n";

// The everyday token stays at records plus schema read, so the syncs that run every three hours
// never hold the right to change the base's structure (the design's 7.2).
$schema_client = new WPCPM_Airtable( array( 'api_token' => 'pat-everyday', 'schema_token' => 'pat-schema', 'base_id' => 'appTEST' ) );

fresh( 'web' );
queue( response( 200, array( 'id' => 'fldNEW', 'name' => 'What you did', 'type' => 'multilineText' ) ) );
$made = $schema_client->create_field( 'tblX', array( 'name' => 'What you did', 'type' => 'multilineText' ) );

ck( 'the created column comes back as Airtable describes it',
	$made, array( 'id' => 'fldNEW', 'name' => 'What you did', 'type' => 'multilineText' ) );

$call = $GLOBALS['sent'][0];

ck( 'it is a POST to the base metadata endpoint for that table',
	array( $call['args']['method'], $call['url'] ),
	array( 'POST', 'https://api.airtable.com/v0/meta/bases/appTEST/tables/tblX/fields' ) );

ck( 'carrying the schema token and not the everyday one',
	$call['args']['headers']['Authorization'], 'Bearer pat-schema' );

ck( 'and the field as the body', json_decode( $call['args']['body'], true ), array( 'name' => 'What you did', 'type' => 'multilineText' ) );

fresh( 'web' );
$no_schema = new WPCPM_Airtable( array( 'api_token' => 'pat-everyday', 'base_id' => 'appTEST' ) );
$refused   = $no_schema->create_field( 'tblX', array( 'name' => 'X', 'type' => 'singleLineText' ) );

ck( 'with no schema token it refuses before sending, in its own words',
	array( $refused->get_error_code(), sent() ), array( 'wpcpm_no_schema_token', 0 ) );

fresh( 'web' );
queue( response( 403, array( 'error' => array( 'type' => 'INVALID_PERMISSIONS_OR_MODEL_NOT_FOUND' ) ) ) );
$forbidden = $schema_client->create_field( 'tblX', array( 'name' => 'X', 'type' => 'singleLineText' ) );

ck( 'a 403 names both things it could be, since neither is visible from here',
	array( $forbidden->get_error_code(), false !== strpos( $forbidden->get_error_message(), 'schema.bases:write' ), false !== strpos( $forbidden->get_error_message(), 'base creator' ) ),
	array( 'wpcpm_airtable_error', true, true ) );

fresh( 'web' );
queue( response( 422, array( 'error' => array( 'type' => 'DUPLICATE_OR_EMPTY_FIELD_NAME' ) ) ) );
$taken = $schema_client->create_field( 'tblX', array( 'name' => 'Hours', 'type' => 'number' ) );

ck( 'a name already taken is its own code, because publishing reads that column again rather than stopping',
	$taken->get_error_code(), 'wpcpm_airtable_field_exists' );

fresh( 'web' );
queue( response( 422, array( 'error' => array( 'type' => 'INVALID_FIELD_TYPE', 'message' => 'The field type multilineText cannot have options.' ) ) ) );
$bad_type = $schema_client->create_field( 'tblX', array( 'name' => 'Invalid', 'type' => 'multilineText', 'options' => array() ) );

ck( 'a 422 with a different error type is not reported as field-exists',
	$bad_type->get_error_code(), 'wpcpm_airtable_error' );

echo "\n=== No public method deletes or changes a column (PUBLISH-LEARN-7) ===\n";

// Deleting or renaming anything in Airtable is out of the Track Builder's scope (the design's
// section 14 and decision 18): a column holds every answer given to it. Every public method of
// the client is called, including any added later, with enough for it to send its request, and
// what each sent is sorted by method and by records or schema endpoint.

/**
 * An argument for one parameter of a client method, enough for the method to send its request.
 *
 * @param ReflectionParameter $param The parameter.
 * @return mixed
 */
function argument_for( ReflectionParameter $param ) {
	$known = array(
		'table'     => 'tblX',
		'record_id' => 'recABCDEFGHIJKLMN',
		'records'   => array( array( 'id' => 'recABCDEFGHIJKLMN', 'fields' => array( 'Name' => 'X' ) ) ),
		'ids'       => array( 'recABCDEFGHIJKLMN' ),
	);

	if ( isset( $known[ $param->getName() ] ) ) {
		return $known[ $param->getName() ];
	}

	$type = $param->getType();

	// by_hand() runs what it is given and sends nothing of its own.
	if ( $type instanceof ReflectionNamedType && 'callable' === $type->getName() ) {
		return static function () {};
	}

	return $type instanceof ReflectionNamedType && 'array' === $type->getName() ? array( 'name' => 'X', 'type' => 'singleLineText' ) : 'X';
}

$anything = response( 200, array( 'records' => array(), 'tables' => array( array( 'id' => 'tblX', 'fields' => array() ) ), 'id' => 'fldX' ) );
$reached  = array();

foreach ( ( new ReflectionClass( 'WPCPM_Airtable' ) )->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
	// The constructor makes the client, and for_tests() would put the real clock and sleeper back.
	if ( in_array( $method->getName(), array( '__construct', 'for_tests' ), true ) ) {
		continue;
	}

	fresh( 'web' );
	$GLOBALS['queue'] = array_fill( 0, 3, $anything );
	$args             = array();

	foreach ( $method->getParameters() as $param ) {
		if ( $param->isOptional() ) {
			break;
		}

		$args[] = argument_for( $param );
	}

	$method->invokeArgs( $method->isStatic() ? null : $schema_client, $args );

	foreach ( $GLOBALS['sent'] as $call ) {
		$reached[] = strtoupper( $call['args']['method'] ) . ( false !== strpos( $call['url'], '/meta/' ) ? ' schema' : ' records' );
	}
}

$reached = array_values( array_unique( $reached ) );
sort( $reached );

ck( 'between them the public methods read, create, change and delete records, and read the schema and add a column to it',
	$reached, array( 'DELETE records', 'GET records', 'GET schema', 'PATCH records', 'POST records', 'POST schema' ) );

ck( 'and none sends a DELETE or a PATCH to a schema endpoint',
	array_values( array_intersect( $reached, array( 'DELETE schema', 'PATCH schema' ) ) ), array() );

echo "\n=== The schema read carries each column's type, beside the descriptions ===\n";

fresh( 'web' );
queue(
	response(
		200,
		array(
			'tables' => array(
				array(
					'id'              => 'tblX',
					'name'            => 'Students Reports',
					'primaryFieldId'  => 'fld1',
					'fields'          => array(
						array( 'id' => 'fld1', 'name' => 'Name', 'type' => 'singleLineText', 'description' => 'Their name' ),
						array( 'id' => 'fld2', 'name' => 'Tool used', 'type' => 'singleSelect', 'options' => array( 'choices' => array( array( 'name' => 'MAAMP' ) ) ) ),
					),
				),
			),
		)
	)
);
$schema = $airtable->fetch_schema();

// `fields` keeps its old shape, name to description: the mentors sync stores it that way and
// reads it back as the descriptions shown on the mentor page.
ck( 'the descriptions are where they always were',
	$schema['tblX']['fields'], array( 'Name' => 'Their name', 'Tool used' => '' ) );

ck( 'and the types arrive beside them, with a select carrying its choices',
	$schema['tblX']['columns'],
	array(
		'Name'      => array( 'type' => 'singleLineText', 'options' => array() ),
		'Tool used' => array( 'type' => 'singleSelect', 'options' => array( 'choices' => array( array( 'name' => 'MAAMP' ) ) ) ),
	) );

ck( 'and each field\'s name by its ID, so a read pinned to field IDs can say what the base calls each one (1.122.24)',
	$schema['tblX']['ids'], array( 'fld1' => 'Name', 'fld2' => 'Tool used' ) );

ck( 'the four keys every table entry held before are as they were, the new one last',
	array_keys( $schema['tblX'] ), array( 'name', 'primary', 'fields', 'columns', 'ids' ) );

echo "\n=== The last schema read is kept for the track editor ===\n";

// The read above filled the transient: the copy is the schema, held for fifteen minutes.
ck( 'a successful read is kept, schema and all, for fifteen minutes',
	array( $GLOBALS['transients'][ WPCPM_Airtable::SCHEMA_TRANSIENT ]['schema'] === $schema, $GLOBALS['ttl'][ WPCPM_Airtable::SCHEMA_TRANSIENT ] ),
	array( true, 900 ) );

$held = $airtable->cached_schema();

ck( 'the editor reads the held copy and no request is made',
	array( $held['schema'] === $schema, $held['age'] < 5, sent() ),
	array( true, true, 1 ) );

$GLOBALS['transients'][ WPCPM_Airtable::SCHEMA_TRANSIENT ]['read'] = time() - 300;

ck( 'and says how old it is',
	$airtable->cached_schema()['age'] >= 300, true );

$GLOBALS['transients'] = array();
queue( response( 200, array( 'tables' => array( array( 'id' => 'tblY', 'name' => 'Other', 'fields' => array() ) ) ) ) );
$fresh_read = $airtable->cached_schema();

ck( 'with nothing held it reads the base, and that read is age zero',
	array( array_keys( $fresh_read['schema'] ), $fresh_read['age'], sent() ),
	array( array( 'tblY' ), 0, 2 ) );

$GLOBALS['transients'] = array();
queue( response( 500, array( 'error' => 'boom' ) ) );

ck( 'with nothing held and the base unreadable, the error comes back and nothing is kept',
	array( is_wp_error( $airtable->cached_schema() ), $GLOBALS['transients'] ),
	array( true, array() ) );

// The held copy is seeded first: fresh() empties the store, so a check run straight after it only
// proved an empty store stays empty (the whole-branch review).
fresh( 'web' );
$GLOBALS['transients'][ WPCPM_Airtable::SCHEMA_TRANSIENT ] = array( 'read' => time() - 100, 'schema' => array( 'tblZ' => array() ) );
queue( response( 500, array( 'error' => 'boom' ) ) );
$airtable->fetch_schema();

ck( 'a failed read leaves the held copy alone',
	$GLOBALS['transients'][ WPCPM_Airtable::SCHEMA_TRANSIENT ]['schema'], array( 'tblZ' => array() ) );

// A field the metadata gives no ID, or an empty one, is named by its name as ever and by ID not at
// all (1.122.24): `ids` holds only the IDs the base gave.
fresh( 'web' );
queue(
	response(
		200,
		array(
			'tables' => array(
				array(
					'id'     => 'tblY',
					'name'   => 'Feedback',
					'fields' => array(
						array( 'id' => 'fld3', 'name' => 'Answer', 'type' => 'singleSelect' ),
						array( 'name' => 'Notes', 'type' => 'multilineText' ),
						array( 'id' => '', 'name' => 'Draft', 'type' => 'singleLineText' ),
					),
				),
			),
		)
	)
);

$schema_warnings = array();

set_error_handler( static function ( $number, $message ) use ( &$schema_warnings ) { $schema_warnings[] = $message; return true; } );
$without_ids = $airtable->fetch_schema();
restore_error_handler();

ck( 'a field with no ID, or an empty one, has no name by ID and still its name and type, and no warning comes of it',
	array( $without_ids['tblY']['ids'], array_keys( $without_ids['tblY']['fields'] ), array_keys( $without_ids['tblY']['columns'] ), $schema_warnings ),
	array( array( 'fld3' => 'Answer' ), array( 'Answer', 'Notes', 'Draft' ), array( 'Answer', 'Notes', 'Draft' ), array() ) );

echo "\n=== A column created drops the held copy, so the editor reads the base afresh (PUBLISH-LEARN-5) ===\n";

// The requests of a publish that creates two columns, in its order: the preflight's schema read,
// which refills the copy, then one create per column. The track page's line read that copy for
// fifteen minutes afterward and said publishing would create the two columns just created, "Read
// from Airtable just now".
fresh( 'web' );
queue( response( 200, array( 'tables' => array( array( 'id' => 'tblX', 'name' => 'Students Reports', 'fields' => array( array( 'id' => 'fld1', 'name' => 'Name', 'type' => 'singleLineText' ) ) ) ) ) ) );
$schema_client->fetch_schema();
queue( response( 200, array( 'id' => 'fld2', 'name' => 'Brand new', 'type' => 'singleLineText' ) ) );
queue( response( 200, array( 'id' => 'fld3', 'name' => 'Also new', 'type' => 'number' ) ) );
$schema_client->create_field( 'tblX', array( 'name' => 'Brand new', 'type' => 'singleLineText' ) );
$schema_client->create_field( 'tblX', array( 'name' => 'Also new', 'type' => 'number', 'options' => array( 'precision' => 0 ) ) );

ck( 'a column created drops the copy the preflight\'s read left',
	array_key_exists( WPCPM_Airtable::SCHEMA_TRANSIENT, $GLOBALS['transients'] ), false );

queue( response( 200, array( 'tables' => array( array( 'id' => 'tblX', 'name' => 'Students Reports', 'fields' => array( array( 'id' => 'fld1', 'name' => 'Name', 'type' => 'singleLineText' ), array( 'id' => 'fld2', 'name' => 'Brand new', 'type' => 'singleLineText' ), array( 'id' => 'fld3', 'name' => 'Also new', 'type' => 'number' ) ) ) ) ) ) );
$line = $schema_client->cached_schema();

ck( 'so the editor\'s next read goes to the base and finds the columns just created',
	array( sent(), is_array( $line ) ? array_keys( $line['schema']['tblX']['columns'] ) : $line, is_array( $line ) ? $line['age'] : null ),
	array( 4, array( 'Name', 'Brand new', 'Also new' ), 0 ) );

// A create Airtable refuses changed nothing in the base, so the held reading is still right, and
// after a 429 or a 5xx it is what draws the editor's line while a fresh read would be refused by
// the backoff. Only a column that landed drops it.
fresh( 'web' );
$GLOBALS['transients'][ WPCPM_Airtable::SCHEMA_TRANSIENT ] = array( 'read' => time() - 60, 'schema' => array( 'tblX' => array() ) );
queue( response( 422, array( 'error' => array( 'type' => 'INVALID_FIELD_TYPE', 'message' => 'The field type multilineText cannot have options.' ) ) ) );
$refused_create = $schema_client->create_field( 'tblX', array( 'name' => 'Invalid', 'type' => 'multilineText', 'options' => array() ) );

ck( 'a create Airtable refuses keeps the held reading',
	array( is_wp_error( $refused_create ) ? $refused_create->get_error_code() : $refused_create, $GLOBALS['transients'][ WPCPM_Airtable::SCHEMA_TRANSIENT ]['schema'] ?? null ),
	array( 'wpcpm_airtable_error', array( 'tblX' => array() ) ) );

echo "\n=== fetch_comments(): every comment of a record, paged by offset (Institutions off Airtable, R2, Task 18) ===\n";

fresh( 'cron' );
queue(
	response(
		200,
		array(
			'comments' => array(
				array( 'id' => 'comEXA00000000001', 'text' => 'First word.', 'createdTime' => '2026-10-01T09:30:00.000Z', 'author' => array( 'id' => 'usrEXA00000000001', 'name' => 'Ana Admin', 'email' => 'ana@example.test' ) ),
				array( 'id' => 'comEXA00000000002', 'text' => 'Second word.', 'createdTime' => '2026-10-02T10:00:00.000Z', 'author' => array( 'id' => 'usrEXA00000000002', 'name' => '', 'email' => 'bo@example.test' ) ),
			),
			'offset'   => 'comEXA00000000002',
		)
	)
);
queue(
	response(
		200,
		array(
			'comments' => array(
				array( 'id' => 'comEXA00000000003', 'text' => 'Third word.', 'createdTime' => '2026-10-03T11:00:00.000Z' ),
			),
		)
	)
);

$comments = method_exists( $airtable, 'fetch_comments' ) ? $airtable->fetch_comments( 'tblInstitutions', 'recEXA00000000001' ) : null;

ck( 'every comment over two pages, each with its id, text, time and author',
	$comments,
	array(
		array( 'id' => 'comEXA00000000001', 'text' => 'First word.', 'created' => '2026-10-01T09:30:00.000Z', 'author_name' => 'Ana Admin', 'author_email' => 'ana@example.test' ),
		array( 'id' => 'comEXA00000000002', 'text' => 'Second word.', 'created' => '2026-10-02T10:00:00.000Z', 'author_name' => '', 'author_email' => 'bo@example.test' ),
		array( 'id' => 'comEXA00000000003', 'text' => 'Third word.', 'created' => '2026-10-03T11:00:00.000Z', 'author_name' => '', 'author_email' => '' ),
	) );
ck( 'two requests to the record\'s comments, the second with the offset the first gave',
	array_map( static function ( $s ) { return array( $s['url'], $s['args']['method'] ); }, $GLOBALS['sent'] ),
	array(
		array( 'https://api.airtable.com/v0/appTEST/tblInstitutions/recEXA00000000001/comments?pageSize=100', 'GET' ),
		array( 'https://api.airtable.com/v0/appTEST/tblInstitutions/recEXA00000000001/comments?pageSize=100&offset=comEXA00000000002', 'GET' ),
	) );

fresh( 'cron' );
queue( response( 403, array( 'error' => array( 'type' => 'INVALID_PERMISSIONS_OR_MODEL_NOT_FOUND', 'message' => 'Invalid permissions' ) ) ) );
$refused = $airtable->fetch_comments( 'tblInstitutions', 'recEXA00000000001' );
ck( 'a token without the comments scope is the error, with its status, after one request',
	array( error_shape( $refused ), sent() ),
	array( array( 'wpcpm_airtable_error', 403, null ), 1 ) );

fresh( 'cron' );
$bad = $airtable->fetch_comments( 'tblInstitutions', 'not a record' );
ck( 'a record ID that is not one is refused before any request', array( is_wp_error( $bad ) ? $bad->get_error_code() : $bad, sent() ), array( 'wpcpm_airtable_record', 0 ) );

echo "\n=== The errors, once the site keeps the students' and mentors' record ===\n";

/** The one test of the mode, as these last checks set it. Every check above ran without the class. */
if ( ! class_exists( 'WPCPM_People' ) ) {
	class WPCPM_People {
		public static $on = false;

		public static function on_site() {
			return self::$on;
		}
	}
}

/**
 * The code, the sentence and the data of each error a read of the old base can end in, in the mode given.
 *
 * @param bool $on Whether the site keeps the record.
 * @return array[] By case: the code, the sentence, the data.
 */
function mode_errors( $on ) {
	WPCPM_People::$on = $on;
	$client           = new WPCPM_Airtable( array( 'api_token' => 'pat-test', 'base_id' => 'appTEST' ) );
	$said             = array();
	$cases            = array(
		'no answer'    => array( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ) ),
		'refused'      => array( response( 422, array( 'error' => array( 'type' => 'INVALID_REQUEST', 'message' => 'Unknown field name' ) ) ) ),
		'no scope'     => array( response( 403, array( 'error' => array( 'type' => 'INVALID_PERMISSIONS_OR_MODEL_NOT_FOUND', 'message' => 'Invalid permissions' ) ) ) ),
		'not readable' => array( array( 'response' => array( 'code' => 200 ), 'body' => 'not json', 'headers' => array() ) ),
		'busy'         => array_fill( 0, 8, response( 429, array( 'errors' => array( array( 'error' => 'RATE_LIMIT_REACHED' ) ) ) ) ),
	);

	foreach ( $cases as $case => $answers ) {
		fresh();
		array_map( 'queue', $answers );
		$error         = $client->fetch_page( 'tblStudents' );
		$said[ $case ] = is_wp_error( $error ) ? array( $error->get_error_code(), $error->get_error_message() ) : array( 'no error', '' );
	}

	fresh();
	$error            = $client->fetch_page( '' );
	$said['no table'] = is_wp_error( $error ) ? array( $error->get_error_code(), $error->get_error_message() ) : array( 'no error', '' );

	fresh();
	$error                 = ( new WPCPM_Airtable( array( 'api_token' => '', 'base_id' => 'appTEST' ) ) )->fetch_page( 'tblStudents' );
	$said['not connected'] = is_wp_error( $error ) ? array( $error->get_error_code(), $error->get_error_message() ) : array( 'no error', '' );
	WPCPM_People::$on      = false;

	return $said;
}

$errors_off = mode_errors( false );
$errors_on  = mode_errors( true );
ck( 'before the switch every one of them names Airtable but a dead connection, which is told in WordPress\'s own words',
	array_keys( array_filter( $errors_off, static function ( $said ) { return false === strpos( $said[1], 'Airtable' ); } ) ),
	array( 'no answer' ) );
ck( 'once the site keeps the record none does, and each keeps its code',
	array( array_keys( array_filter( $errors_on, static function ( $said ) { return false !== strpos( $said[1], 'Airtable' ); } ) ), array_map( static function ( $said ) { return $said[0]; }, $errors_on ) ),
	array( array(), array_map( static function ( $said ) { return $said[0]; }, $errors_off ) ) );
ck( 'and each says what happened and what to do, in the words of the old base',
	array_map( static function ( $said ) { return $said[1]; }, $errors_on ),
	array(
		'no answer'     => 'The old base did not answer. If it still does not answer in a few minutes, tell the person who maintains the site.',
		'refused'       => 'The old base refused the request (HTTP 422: Unknown field name). If it still refuses in a few minutes, tell the person who maintains the site.',
		'no scope'      => 'The old base refused the request (HTTP 403: Invalid permissions). If it still refuses in a few minutes, tell the person who maintains the site.',
		'not readable'  => 'The old base did not answer as expected. If it still does not in a few minutes, tell the person who maintains the site.',
		'busy'          => 'The old base is busy. Try again in a few minutes.',
		'no table'      => 'No table of the old base is set for this. Tell the person who maintains the site.',
		'not connected' => 'The connection to the old base is not set up, so nothing was sent to it. Tell the person who maintains the site.',
	) );

/* ---- the site keeps both records: no request leaves ------------------------ */

echo "\n=== The site keeps both records: no request leaves ===\n";

if ( ! class_exists( 'WPCPM_Institutions_Index' ) ) {
	/** The institutions' record, as far as the client asks: whether the site keeps it. */
	class WPCPM_Institutions_Index {
		public static $on = false;

		public static function on_site() {
			return self::$on;
		}
	}
}

/**
 * Every way the client sends, once each: its error's code, or 'sent' when the request left, and how many left.
 *
 * The transport answers every request the same way, so a call that gets through counts as sent whatever it makes of
 * the answer.
 *
 * @param bool  $people       Whether the site keeps the record of students and mentors.
 * @param bool  $institutions Whether it keeps the institutions' record.
 * @param bool  $by_hand      Whether each call is made through `by_hand()`.
 * @param array $settings     Connection settings over the usual ones.
 * @return array[] By way: the error's code or 'sent', and the number of requests.
 */
function every_way( $people, $institutions, $by_hand = false, array $settings = array() ) {
	WPCPM_People::$on             = $people;
	WPCPM_Institutions_Index::$on = $institutions;
	$client                       = new WPCPM_Airtable( array_merge( array( 'api_token' => 'pat-test', 'base_id' => 'appTEST', 'schema_token' => 'pat-schema' ), $settings ) );
	$row                          = 'recAAAAAAAAAAAAAA';
	$ways                         = array(
		'read page'       => static function () use ( $client ) { return $client->fetch_page( 'tblStudents' ); },
		'read table'      => static function () use ( $client ) { return $client->fetch_all( 'tblStudents' ); },
		'get record'      => static function () use ( $client, $row ) { return $client->get_record( 'tblStudents', $row ); },
		'read comments'   => static function () use ( $client, $row ) { return $client->fetch_comments( 'tblStudents', $row ); },
		'create'          => static function () use ( $client ) { return $client->create_records( 'tblStudents', array( array( 'fields' => array( 'Name' => 'Example' ) ) ) ); },
		'update'          => static function () use ( $client, $row ) { return $client->update_records( 'tblStudents', array( array( 'id' => $row, 'fields' => array( 'Name' => 'Example' ) ) ) ); },
		'delete'          => static function () use ( $client, $row ) { return $client->delete_records( 'tblStudents', array( $row ) ); },
		'schema'          => static function () use ( $client ) { return $client->fetch_schema(); },
		'schema copy'     => static function () use ( $client ) { return $client->cached_schema(); },
		'bases'           => static function () use ( $client ) { return $client->read_bases(); },
		'create column'   => static function () use ( $client ) { return $client->create_field( 'tblStudents', array( 'name' => 'Example', 'type' => 'singleLineText' ) ); },
		'test connection' => static function () use ( $client ) { return $client->test_connection( 'tblStudents' ); },
	);
	$said                         = array();

	foreach ( $ways as $way => $call ) {
		fresh();
		queue( response( 200, array( 'records' => array(), 'comments' => array(), 'bases' => array(), 'tables' => array( array( 'id' => 'tblStudents', 'name' => 'Students' ) ) ) ) );
		$answer       = $by_hand ? WPCPM_Airtable::by_hand( $call ) : $call();
		$said[ $way ] = array( sent() ? 'sent' : ( is_wp_error( $answer ) ? $answer->get_error_code() : 'answered' ), sent() );
	}

	WPCPM_People::$on             = false;
	WPCPM_Institutions_Index::$on = false;

	return $said;
}

$ways       = array( 'read page', 'read table', 'get record', 'read comments', 'create', 'update', 'delete', 'schema', 'schema copy', 'bases', 'create column', 'test connection' );
$all_sent   = array_fill_keys( $ways, array( 'sent', 1 ) );
$all_closed = array_fill_keys( $ways, array( 'wpcpm_airtable_closed', 0 ) );

ck( 'while the site keeps neither record, or only one of the two, every way of the client sends as before',
	array( every_way( false, false ), every_way( true, false ), every_way( false, true ) ),
	array( $all_sent, $all_sent, $all_sent ) );
ck( 'once it keeps both, no way sends: each answers the closed error, with a token and a base saved', every_way( true, true ), $all_closed );
ck( 'and the same with none saved, so no screen is told to add one',
	every_way( true, true, false, array( 'api_token' => '', 'base_id' => '', 'schema_token' => '' ) ),
	$all_closed );
ck( 'outside WP-CLI by_hand() opens nothing', array( defined( 'WP_CLI' ), every_way( true, true, true ) ), array( false, $all_closed ) );

define( 'WP_CLI', true );

ck( 'being in WP-CLI alone opens nothing either: a command asks for it', every_way( true, true ), $all_closed );
ck( 'a command run by hand that asks through by_hand() still sends, every way', every_way( true, true, true ), $all_sent );

WPCPM_People::$on             = true;
WPCPM_Institutions_Index::$on = true;
$during                       = array();
$answer                       = WPCPM_Airtable::by_hand( static function () use ( &$during ) {
	$during[] = WPCPM_Airtable::is_closed();
	WPCPM_Airtable::by_hand( static function () {} );
	$during[] = WPCPM_Airtable::is_closed();

	return 'its answer';
} );
$after                        = WPCPM_Airtable::is_closed();

try {
	WPCPM_Airtable::by_hand( static function () { throw new RuntimeException( 'the command stopped' ); } );
	$stopped = 'not stopped';
} catch ( RuntimeException $e ) {
	$stopped = $e->getMessage();
}

ck( 'by_hand() answers what the command answers, holds through a call inside it, and is over with the command, one that stops part way included',
	array( $answer, $during, $after, $stopped, WPCPM_Airtable::is_closed() ),
	array( 'its answer', array( false, false ), true, 'the command stopped', true ) );

// The outside review of 28 Dec 2026: a command that ends in `exit` inside by_hand() never reaches its `finally`. The
// base is closed first of everything that runs at shutdown.
$at_shutdown = array();
WPCPM_Airtable::by_hand( static function () use ( &$at_shutdown ) {
	$at_shutdown[] = WPCPM_Airtable::is_closed();
	WPCPM_Airtable::close_at_shutdown();
	$at_shutdown[] = WPCPM_Airtable::is_closed();
} );
ck( 'by_hand() asks once to be closed first at shutdown, and that closes a base a command left open',
	array( $at_shutdown, array_values( array_filter( $GLOBALS['wpcpm_test_actions'] ?? array(), static function ( $action ) { return 'shutdown' === $action[0]; } ) ) ),
	array( array( false, true ), array( array( 'shutdown', array( 'WPCPM_Airtable', 'close_at_shutdown' ), PHP_INT_MIN ) ) ) );

fresh();
$closed_error = ( new WPCPM_Airtable( array( 'api_token' => '', 'base_id' => '' ) ) )->fetch_page( 'tblStudents' );
ck( 'the closed error names neither Airtable nor a connection to set up', array( $closed_error->get_error_message() ), array( 'The site works from its own records, so nothing is read from the old base or sent to it.' ) );
WPCPM_People::$on             = false;
WPCPM_Institutions_Index::$on = false;

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );

exit( $fail ? 1 : 0 );
