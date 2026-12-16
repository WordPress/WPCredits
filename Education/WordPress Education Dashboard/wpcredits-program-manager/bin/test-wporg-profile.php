<?php
/**
 * Unit tests for WPCPM_WPorg_Profile: HTML hero parsing, caching, HTTP errors, and cache flushing.
 *
 * What each block pins, and why it matters:
 *
 * - **Parsing stays scoped to the `<header class="... wp-p2-hero ...">` container.** Matching
 *   classes elsewhere on the page never bleed into the profile, and a page without a profile
 *   hero returns `null` rather than partial fields.
 * - **Both double-quoted and single-quoted attributes parse cleanly.** Profile templates mix
 *   double-quoted markup with single-quoted attributes from WordPress helpers such as
 *   `get_avatar()`, and mismatched quotes are rejected.
 * - **Adjacent tags become spaces, entities decode, and UTF-8 NBSP normalizes.** Nested spans
 *   never run words together, entities such as `&amp;` and `&#038;` decode once, and NBSP runs
 *   collapse to single ASCII spaces.
 * - **Links, Teams chips, and Gravatar URLs follow their own selectors.** Empty or href-less
 *   anchors are ignored, the first `website-redirect` wins, `wp-p2-chip-label` and sibling chip
 *   rows such as `Languages` are excluded from `teams`, and non-Gravatar images yield `''`.
 * - **`get()` normalizes usernames, enforces cache hit/bypass rules, and avoids caching errors.**
 *   Empty usernames exit before HTTP or transient access, `array()` caches missing profiles as
 *   `null`, `$use_cache = false` refreshes cached entries, and `WP_Error` or non-200 responses
 *   never cache so transient outages are retried.
 * - **`flush_cache()` sweeps only `wpcpm_wporg_` transient and timeout rows.** Escaped `LIKE`
 *   patterns delete both `_transient_wpcpm_wporg_*` and `_transient_timeout_wpcpm_wporg_*` while
 *   leaving unrelated transients intact.
 *
 * Run from the plugin root:  php bin/test-wporg-profile.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'WPCPM_VERSION', '1.123.111' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['home_url']       = 'https://credits.example.test/program';
$GLOBALS['transients']     = array();
$GLOBALS['transient_sets'] = array();
$GLOBALS['http_requests']  = array();
$GLOBALS['next_http']      = array(
	'response' => array( 'code' => 200 ),
	'body'     => '',
);

/**
 * Minimal WP_Error stand-in carrying error code, message, and data.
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
	 * Error data.
	 *
	 * @var mixed
	 */
	private $data;

	/**
	 * Constructor.
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param mixed  $data    Optional error data.
	 */
	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = (string) $code;
		$this->message = (string) $message;
		$this->data    = $data;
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

	/**
	 * Return the error data.
	 *
	 * @return mixed
	 */
	public function get_error_data() {
		return $this->data;
	}
}

/**
 * Minimal in-memory wpdb stand-in recording esc_like(), prepare(), and query() calls.
 */
class WPCPM_Test_Profile_WPDB {

	/**
	 * Simulated options table name.
	 *
	 * @var string
	 */
	public $options = 'wp_options';

	/**
	 * Simulated option_name => option_value rows.
	 *
	 * @var array<string, mixed>
	 */
	public $rows = array();

	/**
	 * Recorded LIKE patterns passed to esc_like().
	 *
	 * @var string[]
	 */
	public $esc_likes = array();

	/**
	 * Recorded prepare() invocations.
	 *
	 * @var array<int, array{query: string, args: array<int, mixed>}>
	 */
	public $prepared = array();

	/**
	 * Recorded query() SQL strings.
	 *
	 * @var string[]
	 */
	public $queries = array();

	/**
	 * Escape SQL LIKE wildcards as WordPress wpdb::esc_like() does.
	 *
	 * @param string $text Raw prefix.
	 * @return string
	 */
	public function esc_like( $text ) {
		$this->esc_likes[] = (string) $text;
		return addcslashes( (string) $text, '_%\\' );
	}

	/**
	 * Format a SQL query with %s placeholders for test verification.
	 *
	 * @param string $query Query template.
	 * @param mixed  ...$args Replacement values.
	 * @return string
	 */
	public function prepare( $query, ...$args ) {
		$this->prepared[] = array(
			'query' => $query,
			'args'  => $args,
		);
		$index = 0;
		return (string) preg_replace_callback(
			'/%s/',
			static function () use ( $args, &$index ) {
				$val = isset( $args[ $index ] ) ? (string) $args[ $index ] : '';
				++$index;
				return "'" . str_replace( "'", "\\'", $val ) . "'";
			},
			$query
		);
	}

	/**
	 * Execute a DELETE ... LIKE query against the in-memory rows.
	 *
	 * @param string $sql SQL statement.
	 * @return int Number of deleted rows.
	 */
	public function query( $sql ) {
		$this->queries[] = (string) $sql;
		$deleted         = 0;

		if ( preg_match_all( "/LIKE\s+'([^']*)'/", (string) $sql, $matches ) ) {
			$regexes = array();
			foreach ( $matches[1] as $like_pattern ) {
				$raw     = stripslashes( $like_pattern );
				$escaped = preg_quote( $raw, '/' );
				// Unescaped % matches any sequence; escaped \% matches literal %.
				$pattern   = str_replace( array( '\\\\\\%', '\\\\%', '\\\\_' ), array( '\\%', '%', '_' ), $escaped );
				$pattern   = str_replace( '%', '.*', $pattern );
				$regexes[] = '/^' . $pattern . '$/';
			}

			foreach ( array_keys( $this->rows ) as $name ) {
				foreach ( $regexes as $regex ) {
					if ( 1 === preg_match( $regex, $name ) ) {
						unset( $this->rows[ $name ] );
						++$deleted;
						break;
					}
				}
			}
		}

		return $deleted;
	}
}

$wpdb = new WPCPM_Test_Profile_WPDB();

/** Whether a value is a WP_Error instance. */
function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

/** Return text unchanged in unit tests. */
function __( $text, $domain = null ) {
	return $text;
}

/** Return the configured test home URL. */
function home_url( $path = '' ) {
	return $GLOBALS['home_url'] . $path;
}

/** Return a cached transient value or false when absent. */
function get_transient( $transient ) {
	return array_key_exists( $transient, $GLOBALS['transients'] ) ? $GLOBALS['transients'][ $transient ] : false;
}

/** Store a transient value and record the expiration TTL. */
function set_transient( $transient, $value, $expiration = 0 ) {
	$GLOBALS['transients'][ $transient ] = $value;
	$GLOBALS['transient_sets'][]         = array(
		'key'        => $transient,
		'value'      => $value,
		'expiration' => (int) $expiration,
	);
	return true;
}

/** Capture outgoing wp_remote_get() requests and return the configured mock response. */
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['http_requests'][] = array(
		'url'  => $url,
		'args' => $args,
	);
	return $GLOBALS['next_http'];
}

/** Read HTTP status code from a mock wp_remote_get() response. */
function wp_remote_retrieve_response_code( $response ) {
	if ( is_wp_error( $response ) || ! is_array( $response ) ) {
		return '';
	}
	return isset( $response['response']['code'] ) ? $response['response']['code'] : '';
}

/** Read HTTP body from a mock wp_remote_get() response. */
function wp_remote_retrieve_body( $response ) {
	if ( is_wp_error( $response ) || ! is_array( $response ) ) {
		return '';
	}
	return isset( $response['body'] ) ? $response['body'] : '';
}

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-wporg-profile.php';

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
 * Reset transient and HTTP state between test cases.
 */
function reset_profile_state() {
	$GLOBALS['transients']     = array();
	$GLOBALS['transient_sets'] = array();
	$GLOBALS['http_requests']  = array();
	$GLOBALS['next_http']      = array(
		'response' => array( 'code' => 200 ),
		'body'     => '',
	);
}

echo "=== Constants and missing-hero handling ===\n";

ck( 'BASE constant targets profiles.wordpress.org', WPCPM_WPorg_Profile::BASE, 'https://profiles.wordpress.org/' );
ck( 'CACHE_PREFIX constant matches transient key prefix', WPCPM_WPorg_Profile::CACHE_PREFIX, 'wpcpm_wporg_' );
ck( 'CACHE_TTL constant is 12 hours in seconds', WPCPM_WPorg_Profile::CACHE_TTL, 12 * HOUR_IN_SECONDS );

$no_hero_html = '<html><body>'
	. '<div class="wp-p2-hero-name">Outside Name</div>'
	. '<span class="wp-p2-handle">@outside-example</span>'
	. '<div class="wp-p2-links"><a href="https://github.com/outside-example">GitHub</a></div>'
	. '<img src="https://secure.gravatar.com/avatar/outside" />'
	. '</body></html>';

ck( 'parse() returns null when no wp-p2-hero header exists', WPCPM_WPorg_Profile::parse( 'nobody-example', $no_hero_html ), null );
ck( 'parse() returns null on empty HTML', WPCPM_WPorg_Profile::parse( 'nobody-example', '' ), null );

echo "\n=== parse() isolates hero, handles tags, entities, links, chips, and avatar ===\n";

$rich_html = '<html><body>'
	. '<div class="wp-p2-hero-name">Decoy Name</div>'
	. '<div class="wp-p2-links"><a href="https://github.com/decoy">GitHub</a></div>'
	. '<header class="site-header clear wp-p2-hero">'
	. '  <div class="wp-p2-hero-avatar">'
	. '    <img alt="" src="https://secure.gravatar.com/avatar/abc123?s=224&#038;d=mm&#038;r=g" width="224" />'
	. '  </div>'
	. '  <div class="wp-p2-hero-identity">'
	. '    <h2 class="wp-p2-hero-name"><span>Alex</span><strong>O&#039;Example</strong></h2>'
	. '    <span class="wp-p2-handle">@student-one</span>'
	. "    <p class=\"wp-p2-jobline\">Lead\xC2\xA0<b>Developer</b>&nbsp;at&nbsp;Acme &amp; Co</p>"
	. '    <span class="wp-p2-loc">City One, &quot;EX&quot;</span>'
	. '    <span class="wp-p2-joined">joined Sep 2020</span>'
	. '  </div>'
	. '  <div class="wp-p2-links">'
	. '    <a class="wp-p2-link" href="">Slack: @empty-example</a>'
	. '    <a class="wp-p2-link">Slack: @nohref-example</a>'
	. '    <a class="wp-p2-link" href="https://make.wordpress.org/chat/">sLaCk:  student.slack  </a>'
	. '    <a class="wp-p2-link" href="https://GITHUB.COM/student-example">GitHub</a>'
	. '    <a class="wp-p2-link" href="https://wordpress.org/website-redirect/?url=https%3A%2F%2Ffirst.example.test&#038;v=1"><span>first</span><span>.example.test</span></a>'
	. '    <a class="wp-p2-link" href="https://wordpress.org/website-redirect/?url=https%3A%2F%2Fsecond.example.test">second.example.test</a>'
	. '  </div>'
	. '  <div class="wp-p2-chip-row">'
	. '    <span class="wp-p2-chip-label">Languages</span>'
	. '    <span class="wp-p2-chip">English</span>'
	. '  </div>'
	. '  <div class="wp-p2-chip-row">'
	. '    <span class="wp-p2-chip-label">teams</span>'
	. '    <span class="wp-p2-chip">Core</span>'
	. '    <span class="wp-p2-chip"><b>Core</b><strong>Performance</strong></span>'
	. '    <span class="wp-p2-chip">Design &amp; UX</span>'
	. "    <span class=\"wp-p2-chip\">  \xC2\xA0 </span>"
	. '  </div>'
	. '</header>'
	. '<div class="wp-p2-chip-row"><span class="wp-p2-chip-label">Teams</span><span class="wp-p2-chip">Outside Team</span></div>'
	. '<img src="https://secure.gravatar.com/avatar/footer" />'
	. '</body></html>';

$parsed = WPCPM_WPorg_Profile::parse( 'student-one example', $rich_html );

ck(
	'parse() extracts every profile field within the hero and ignores decoy markup outside it',
	$parsed,
	array(
		'username'      => 'student-one example',
		'url'           => 'https://profiles.wordpress.org/student-one%20example/',
		'name'          => "Alex O'Example",
		'handle'        => '@student-one',
		'jobline'       => 'Lead Developer at Acme & Co',
		'location'      => 'City One, "EX"',
		'joined'        => 'joined Sep 2020',
		'slack'         => 'student.slack',
		'website'       => 'https://wordpress.org/website-redirect/?url=https%3A%2F%2Ffirst.example.test&v=1',
		'website_label' => 'first .example.test',
		'github'        => 'https://GITHUB.COM/student-example',
		'teams'         => array( 'Core', 'Core Performance', 'Design & UX' ),
		'avatar'        => 'https://secure.gravatar.com/avatar/abc123?s=224&d=mm&r=g',
	)
);

echo "\n=== parse() single-quoted attributes, mismatched quotes, and non-Gravatar images ===\n";

$single_quote_html = "<header class='site-header wp-p2-hero'>"
	. "<h2 class='wp-p2-hero-name'>Single Quoted</h2>"
	. "<span class=\"wp-p2-handle'>Mismatched Quote</span>"
	. "<div class='wp-p2-links'><a href='https://github.com/single'>GitHub</a></div>"
	. "<img alt='' src='https://secure.gravatar.com/avatar/single999?s=224&#038;d=mm' class='avatar' />"
	. '</header>';

$single_parsed = WPCPM_WPorg_Profile::parse( 'single-user', $single_quote_html );

ck( 'single-quoted hero name is extracted', $single_parsed['name'], 'Single Quoted' );
ck( 'mismatched class quotes do not match', $single_parsed['handle'], '' );
ck( 'single-quoted GitHub href is extracted', $single_parsed['github'], 'https://github.com/single' );
ck( 'single-quoted Gravatar src is extracted and entity-decoded', $single_parsed['avatar'], 'https://secure.gravatar.com/avatar/single999?s=224&d=mm' );

$non_gravatar_html = '<header class="wp-p2-hero">'
	. '<h2 class="wp-p2-hero-name">No Gravatar</h2>'
	. '<img src="https://example.test/avatar.png" />'
	. '</header>';

$non_gravatar_parsed = WPCPM_WPorg_Profile::parse( 'no-gravatar', $non_gravatar_html );
ck( 'non-Gravatar img src yields empty avatar', $non_gravatar_parsed['avatar'], '' );
ck( 'missing links and chip rows yield empty defaults', array(
	$non_gravatar_parsed['slack'],
	$non_gravatar_parsed['website'],
	$non_gravatar_parsed['website_label'],
	$non_gravatar_parsed['github'],
	$non_gravatar_parsed['teams'],
), array( '', '', '', '', array() ) );

echo "\n=== get() username normalization, transient caching, bypass, and error handling ===\n";

reset_profile_state();
ck( 'empty raw username returns null without HTTP or transient activity', array(
	WPCPM_WPorg_Profile::get( '' ),
	WPCPM_WPorg_Profile::get( '   ' ),
	WPCPM_WPorg_Profile::get( '@@@' ),
	count( $GLOBALS['http_requests'] ),
	count( $GLOBALS['transient_sets'] ),
), array( null, null, null, 0, 0 ) );

reset_profile_state();
$cached_key = WPCPM_WPorg_Profile::CACHE_PREFIX . md5( 'mentor-one' );
$cached_val = array(
	'username' => 'mentor-one',
	'name'     => 'Cached Mentor',
);
$GLOBALS['transients'][ $cached_key ] = $cached_val;

ck( 'get() returns cached profile on transient hit without HTTP call', array(
	WPCPM_WPorg_Profile::get( 'https://profiles.wordpress.org/Mentor-One/profile/' ),
	count( $GLOBALS['http_requests'] ),
), array( $cached_val, 0 ) );

$GLOBALS['transients'][ $cached_key ] = array();
ck( 'get() treats cached empty array as negative no-profile hit returning null', array(
	WPCPM_WPorg_Profile::get( '@Mentor-One' ),
	count( $GLOBALS['http_requests'] ),
), array( null, 0 ) );

reset_profile_state();
$GLOBALS['next_http'] = new WP_Error( 'http_request_failed', 'Timed out' );
ck( 'get() returns null on WP_Error without caching failure', array(
	WPCPM_WPorg_Profile::get( 'timeout-user' ),
	count( $GLOBALS['http_requests'] ),
	count( $GLOBALS['transient_sets'] ),
), array( null, 1, 0 ) );

reset_profile_state();
$GLOBALS['next_http'] = array(
	'response' => array( 'code' => 404 ),
	'body'     => 'Not Found',
);
ck( 'get() returns null on HTTP 404 without caching failure', array(
	WPCPM_WPorg_Profile::get( 'missing-http' ),
	count( $GLOBALS['http_requests'] ),
	count( $GLOBALS['transient_sets'] ),
), array( null, 1, 0 ) );

reset_profile_state();
$GLOBALS['next_http'] = array(
	'response' => array( 'code' => 200 ),
	'body'     => '<html><body>No hero present</body></html>',
);
$no_hero_key = WPCPM_WPorg_Profile::CACHE_PREFIX . md5( 'no-hero-user' );
ck( 'get() returns null and caches empty array for HTTP 200 without hero', array(
	WPCPM_WPorg_Profile::get( 'no-hero-user' ),
	$GLOBALS['transients'][ $no_hero_key ],
	$GLOBALS['transient_sets'][0]['expiration'],
), array( null, array(), WPCPM_WPorg_Profile::CACHE_TTL ) );

reset_profile_state();
$GLOBALS['transients'][ $cached_key ] = array(
	'username' => 'mentor-one',
	'name'     => 'Stale Name',
);
$GLOBALS['next_http'] = array(
	'response' => array( 'code' => 200 ),
	'body'     => '<header class="wp-p2-hero"><h2 class="wp-p2-hero-name">Fresh Mentor</h2></header>',
);
$fresh = WPCPM_WPorg_Profile::get( 'https://profiles.wordpress.org/Mentor-One/profile/', false );

ck( 'get() with use_cache=false bypasses stale cache and fetches fresh profile', $fresh['name'], 'Fresh Mentor' );
ck( 'get() requests normalized profile URL with expected timeout, user-agent, and Accept header', array(
	$GLOBALS['http_requests'][0]['url'],
	$GLOBALS['http_requests'][0]['args']['timeout'],
	$GLOBALS['http_requests'][0]['args']['user-agent'],
	$GLOBALS['http_requests'][0]['args']['headers'],
), array(
	'https://profiles.wordpress.org/mentor-one/',
	15,
	'WPCreditsProgramManager/1.123.111; https://credits.example.test/program/',
	array( 'Accept' => 'text/html' ),
) );
ck( 'get() updates transient with fresh profile and CACHE_TTL', array(
	$GLOBALS['transients'][ $cached_key ]['name'],
	$GLOBALS['transient_sets'][0]['key'],
	$GLOBALS['transient_sets'][0]['expiration'],
), array( 'Fresh Mentor', $cached_key, WPCPM_WPorg_Profile::CACHE_TTL ) );

echo "\n=== flush_cache() removes only wpcpm_wporg_ transients and timeouts ===\n";

$wpdb->esc_likes = array();
$wpdb->prepared  = array();
$wpdb->queries   = array();
$wpdb->rows      = array(
	'_transient_wpcpm_wporg_' . md5( 'a' )         => 'cached-a',
	'_transient_timeout_wpcpm_wporg_' . md5( 'a' ) => 1700000000,
	'_transient_wpcpm_wporg_' . md5( 'b' )         => array(),
	'_transient_wpcpm_learn_course_1'              => 'keep-learn',
	'_transient_other_plugin'                      => 'keep-other',
);

WPCPM_WPorg_Profile::flush_cache();

ck( 'flush_cache() calls esc_like() on transient value and timeout prefixes', $wpdb->esc_likes, array(
	'_transient_wpcpm_wporg_',
	'_transient_timeout_wpcpm_wporg_',
) );
ck( 'flush_cache() prepares escaped LIKE arguments', $wpdb->prepared[0]['args'], array(
	'\_transient\_wpcpm\_wporg\_%',
	'\_transient\_timeout\_wpcpm\_wporg\_%',
) );
ck( 'flush_cache() deletes wpcpm_wporg_ transient and timeout rows while preserving unrelated transients', array_keys( $wpdb->rows ), array(
	'_transient_wpcpm_learn_course_1',
	'_transient_other_plugin',
) );

echo "\n=== Loader and uninstaller wiring ===\n";

$loader    = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' );
$uninstall = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'uninstall.php' );

ck( 'main plugin file loads class-wpcpm-wporg-profile.php', false !== strpos( $loader, "require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-wporg-profile.php';" ), true );
ck( 'uninstall.php loads class-wpcpm-wporg-profile.php', false !== strpos( $uninstall, "require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-wporg-profile.php';" ), true );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
