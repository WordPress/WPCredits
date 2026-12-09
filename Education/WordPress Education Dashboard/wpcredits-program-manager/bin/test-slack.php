<?php
/**
 * Unit tests for WPCPM_Slack: webhook validation, escaping, payload shaping, and outcomes.
 *
 * What each block pins, and why it matters:
 *
 * - **`is_webhook()` only accepts Slack incoming webhooks.** Any other host, plain HTTP, a
 *   Workflow Builder `/triggers/` URL (which expects a different payload shape), query strings,
 *   trailing newlines, or non-string values must be rejected so program notices are never sent
 *   to the wrong endpoint.
 * - **`webhook()` re-checks the stored setting on read.** A corrupted or manually altered option
 *   never slips past validation, and an unset option yields `''`.
 * - **`escape()` neutralizes `<...>` links and `<!channel>` mentions without double-escaping.**
 *   Untrusted institution names come from public forms, so `&`, `<`, and `>` are escaped while
 *   intended Slack formatting (`*bold*`, `:tada:`) stays intact.
 * - **`send()` builds the non-unfurling JSON POST.** `timeout` stays `WPCPM_Slack::TIMEOUT`,
 *   `redirection` stays `0`, `Content-Type` stays `application/json; charset=utf-8`, and both
 *   `unfurl_links` and `unfurl_media` stay `false`.
 * - **`outcome()` distinguishes unreachable hosts from refused payloads.** A `WP_Error` returns
 *   `wpcpm_slack_unreachable`, HTTP `200` with trimmed `ok` returns `true`, and any other status
 *   or body returns `wpcpm_slack_refused` with the response body capped at 100 bytes.
 *
 * Run from the plugin root:  php bin/test-slack.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MONTH_IN_SECONDS', 2592000 );

$GLOBALS['opts']       = array();
$GLOBALS['posts']      = array();
$GLOBALS['next_reply'] = array(
	'response' => array( 'code' => 200 ),
	'body'     => 'ok',
);

/**
 * Minimal WP_Error stand-in carrying error code and message.
 */
class WP_Error {

	/**
	 * Error code.
	 *
	 * @var string
	 */
	private $code;

	/**
	 * Error message.
	 *
	 * @var string
	 */
	private $message;

	/**
	 * Constructor.
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 */
	public function __construct( $code = '', $message = '' ) {
		$this->code    = (string) $code;
		$this->message = (string) $message;
	}

	/**
	 * Return the error code.
	 *
	 * @return string
	 */
	public function get_error_code() {
		return $this->code;
	}

	/**
	 * Return the error message.
	 *
	 * @return string
	 */
	public function get_error_message() {
		return $this->message;
	}
}

/** Whether a value is a WP_Error instance. */
function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function __( $s, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function absint( $v ) { return abs( (int) $v ); }
function apply_filters( $t, $v ) { return $v; }
function add_action() {}
function add_filter() {}
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function wp_json_encode( $data ) { return json_encode( $data ); }

/** Capture outgoing wp_remote_post() calls and return the configured reply. */
function wp_remote_post( $url, $args = array() ) {
	$GLOBALS['posts'][] = array(
		'url'  => $url,
		'args' => $args,
	);
	return $GLOBALS['next_reply'];
}

/** Extract the numeric HTTP response code as WordPress core does. */
function wp_remote_retrieve_response_code( $response ) {
	if ( ! is_array( $response ) || ! isset( $response['response']['code'] ) ) {
		return '';
	}
	return $response['response']['code'];
}

/** Extract the HTTP response body as WordPress core does. */
function wp_remote_retrieve_body( $response ) {
	if ( ! is_array( $response ) || ! isset( $response['body'] ) ) {
		return '';
	}
	return $response['body'];
}

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-slack.php';

// Built from parts so secret scanners do not mistake the test fixture for a live webhook.
define( 'TEST_WEBHOOK', 'https://hooks.slack.com/services/' . 'T00000000/B00000000/' . str_repeat( 'x', 24 ) );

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

echo "=== is_webhook() accepts only Slack incoming webhook URLs ===\n";

ck( 'accepts a standard Slack incoming webhook URL', WPCPM_Slack::is_webhook( TEST_WEBHOOK ), true );
ck( 'accepts uppercase, digits, underscores, hyphens, and slashes in path', WPCPM_Slack::is_webhook( 'https://hooks.slack.com/services/' . 'T123_AB/B456-CD/token_99' ), true );
ck( 'rejects plain HTTP webhook URL', WPCPM_Slack::is_webhook( str_replace( 'https://', 'http://', TEST_WEBHOOK ) ), false );
ck( 'rejects non-Slack host', WPCPM_Slack::is_webhook( 'https://example.test/services/T00000000/B00000000/xxxx' ), false );
ck( 'rejects lookalike host suffix', WPCPM_Slack::is_webhook( 'https://hooks.slack.com.example.test/services/T00/B00/xx' ), false );
ck( 'rejects Workflow Builder /triggers/ URL', WPCPM_Slack::is_webhook( 'https://hooks.slack.com/triggers/' . 'T00000000/B00000000/' . str_repeat( 'x', 24 ) ), false );
ck( 'rejects /services/ with empty token path', WPCPM_Slack::is_webhook( 'https://hooks.slack.com/services/' ), false );
ck( 'rejects /services without trailing segment', WPCPM_Slack::is_webhook( 'https://hooks.slack.com/services' ), false );
ck( 'rejects query parameters', WPCPM_Slack::is_webhook( TEST_WEBHOOK . '?channel=general' ), false );
ck( 'rejects fragment identifier', WPCPM_Slack::is_webhook( TEST_WEBHOOK . '#section' ), false );
ck( 'rejects trailing newline (enforces \z anchor)', WPCPM_Slack::is_webhook( TEST_WEBHOOK . "\n" ), false );
ck( 'rejects leading space', WPCPM_Slack::is_webhook( ' ' . TEST_WEBHOOK ), false );
ck( 'rejects trailing space', WPCPM_Slack::is_webhook( TEST_WEBHOOK . ' ' ), false );
ck( 'rejects empty string', WPCPM_Slack::is_webhook( '' ), false );
ck( 'rejects null', WPCPM_Slack::is_webhook( null ), false );
ck( 'rejects integer', WPCPM_Slack::is_webhook( 123 ), false );
ck( 'rejects array', WPCPM_Slack::is_webhook( array( TEST_WEBHOOK ) ), false );

echo "\n=== webhook() reads and re-validates settings ===\n";

$GLOBALS['opts'] = array();
ck( 'returns empty string when settings are unset', WPCPM_Slack::webhook(), '' );

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = 'not-an-array';
ck( 'returns empty string when stored settings option is not an array', WPCPM_Slack::webhook(), '' );

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array( 'checker_slack_webhook' => 'https://hooks.slack.com/triggers/' . 'T0/B0/x' );
ck( 'returns empty string when stored webhook is a /triggers/ URL', WPCPM_Slack::webhook(), '' );

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array( 'checker_slack_webhook' => array( 'bad' ) );
ck( 'returns empty string when stored webhook is not a string', WPCPM_Slack::webhook(), '' );

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array( 'checker_slack_webhook' => TEST_WEBHOOK );
ck( 'returns the configured webhook when valid', WPCPM_Slack::webhook(), TEST_WEBHOOK );

echo "\n=== escape() neutralizes Slack mentions and links without over-escaping ===\n";

ck( 'escapes ampersands, angle brackets, and channel mentions', WPCPM_Slack::escape( 'A & B <!channel> <https://example.test|click>' ), 'A &amp; B &lt;!channel&gt; &lt;https://example.test|click&gt;' );
ck( 'does not double-escape < or > after escaping &', WPCPM_Slack::escape( '<&>' ), '&lt;&amp;&gt;' );
ck( 'leaves Slack formatting markers and quotes untouched', WPCPM_Slack::escape( '*Bold* _italic_ `code` :tada: "quoted"' ), '*Bold* _italic_ `code` :tada: "quoted"' );
ck( 'coerces null to empty string and integers to strings', array( WPCPM_Slack::escape( null ), WPCPM_Slack::escape( 42 ) ), array( '', '42' ) );

echo "\n=== send() shapes the request and dispatches via wp_remote_post() ===\n";

$GLOBALS['posts']      = array();
$GLOBALS['next_reply'] = array(
	'response' => array( 'code' => 200 ),
	'body'     => 'ok',
);
$sent = WPCPM_Slack::send( TEST_WEBHOOK, '*Hello* &amp; welcome' );

ck( 'send() returns true when Slack replies 200 ok', $sent, true );
ck( 'exactly one HTTP POST was dispatched', count( $GLOBALS['posts'] ), 1 );
ck( 'posted to the given webhook URL', $GLOBALS['posts'][0]['url'], TEST_WEBHOOK );
ck( 'timeout matches WPCPM_Slack::TIMEOUT', $GLOBALS['posts'][0]['args']['timeout'], WPCPM_Slack::TIMEOUT );
ck( 'redirects are disabled (redirection => 0)', $GLOBALS['posts'][0]['args']['redirection'], 0 );
ck( 'Content-Type header is UTF-8 JSON', $GLOBALS['posts'][0]['args']['headers'], array( 'Content-Type' => 'application/json; charset=utf-8' ) );
ck(
	'JSON body carries text with unfurl_links and unfurl_media disabled',
	json_decode( $GLOBALS['posts'][0]['args']['body'], true ),
	array(
		'text'         => '*Hello* &amp; welcome',
		'unfurl_links' => false,
		'unfurl_media' => false,
	)
);

echo "\n=== outcome() classifies transport errors, ok replies, and refusals ===\n";

ck(
	'HTTP 200 with whitespace-padded ok returns true',
	WPCPM_Slack::outcome(
		array(
			'response' => array( 'code' => 200 ),
			'body'     => " ok \n",
		)
	),
	true
);

$unreachable = WPCPM_Slack::outcome( new WP_Error( 'http_request_failed', 'cURL error 28: timed out' ) );
ck( 'WP_Error response yields wpcpm_slack_unreachable', $unreachable instanceof WP_Error ? array( $unreachable->get_error_code(), $unreachable->get_error_message() ) : null, array( 'wpcpm_slack_unreachable', 'cURL error 28: timed out' ) );

$bad_status = WPCPM_Slack::outcome(
	array(
		'response' => array( 'code' => 404 ),
		'body'     => 'no_service',
	)
);
ck( 'HTTP 404 yields wpcpm_slack_refused with status and body', $bad_status instanceof WP_Error ? array( $bad_status->get_error_code(), $bad_status->get_error_message() ) : null, array( 'wpcpm_slack_refused', 'HTTP 404: no_service' ) );

$bad_body = WPCPM_Slack::outcome(
	array(
		'response' => array( 'code' => 200 ),
		'body'     => 'invalid_payload',
	)
);
ck( 'HTTP 200 with non-ok body yields wpcpm_slack_refused', $bad_body instanceof WP_Error ? array( $bad_body->get_error_code(), $bad_body->get_error_message() ) : null, array( 'wpcpm_slack_refused', 'HTTP 200: invalid_payload' ) );

$empty_body = WPCPM_Slack::outcome(
	array(
		'response' => array( 'code' => 200 ),
		'body'     => '',
	)
);
ck( 'HTTP 200 with empty body yields wpcpm_slack_refused', $empty_body instanceof WP_Error ? array( $empty_body->get_error_code(), $empty_body->get_error_message() ) : null, array( 'wpcpm_slack_refused', 'HTTP 200: ' ) );

$non_array = WPCPM_Slack::outcome( false );
ck( 'non-array response yields wpcpm_slack_refused with HTTP 0', $non_array instanceof WP_Error ? array( $non_array->get_error_code(), $non_array->get_error_message() ) : null, array( 'wpcpm_slack_refused', 'HTTP 0: ' ) );

$long_body = WPCPM_Slack::outcome(
	array(
		'response' => array( 'code' => 502 ),
		'body'     => str_repeat( 'a', 150 ),
	)
);
ck( 'refusal message truncates body at 100 bytes', $long_body instanceof WP_Error ? array( $long_body->get_error_code(), $long_body->get_error_message() ) : null, array( 'wpcpm_slack_refused', 'HTTP 502: ' . str_repeat( 'a', 100 ) ) );

$GLOBALS['next_reply'] = new WP_Error( 'http_request_failed', 'dns failure' );
$send_err              = WPCPM_Slack::send( TEST_WEBHOOK, 'test' );
ck( 'send() returns wpcpm_slack_unreachable on transport WP_Error', $send_err instanceof WP_Error ? array( $send_err->get_error_code(), $send_err->get_error_message() ) : null, array( 'wpcpm_slack_unreachable', 'dns failure' ) );

$GLOBALS['next_reply'] = array(
	'response' => array( 'code' => 400 ),
	'body'     => 'invalid_payload',
);
$send_refused = WPCPM_Slack::send( TEST_WEBHOOK, 'test' );
ck( 'send() returns wpcpm_slack_refused on HTTP 400', $send_refused instanceof WP_Error ? array( $send_refused->get_error_code(), $send_refused->get_error_message() ) : null, array( 'wpcpm_slack_refused', 'HTTP 400: invalid_payload' ) );

echo "\n=== Loader and uninstaller wiring ===\n";

$loader    = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' );
$uninstall = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'uninstall.php' );

ck( 'main plugin file loads class-wpcpm-slack.php', false !== strpos( $loader, "require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-slack.php';" ), true );
ck( 'uninstall.php loads class-wpcpm-slack.php', false !== strpos( $uninstall, "require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-slack.php';" ), true );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
