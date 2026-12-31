<?php
/**
 * Unit tests for WPCPM_Mentor_Checker_Profile: username normalization, HTTP 404 handling,
 * history row matching, AJAX timeline pagination, caching, and cache flushing.
 *
 * What each block pins, and why it matters:
 *
 * - **Username normalization reduces messy Airtable inputs to a handle.** Profile URLs with
 *   queries or fragments, scheme-less domain paths, BuddyPress sub-paths, misspelled domains,
 *   and `@handles` all collapse to a lower-cased username while host-only paths return `''`.
 * - **Empty inputs exit early and HTTP 404 maps to `not_found` and caches.** Unparseable
 *   profiles yield `no_username` with zero HTTP requests or transient writes. When WordPress.org
 *   returns HTTP 404, `scan_profile()` reads `$body->get_error_data()` as an array containing
 *   `'status'`, returning `not_found` (cached for `profile_cache_ttl`), whereas HTTP 500 or
 *   `WP_Error` transport failures return `error` and skip caching so outages are retried.
 * - **Row matching requires phrase and course in the same `wp-p2-tlrow` entry.** A completion
 *   phrase and course link split across two rows do not match, slug matching rejects longer
 *   prefix slugs such as `wp-credits-mentors-extra`, and fallback title matching decodes HTML
 *   entities and curly apostrophes.
 * - **AJAX pagination follows `data-tl-pager` until match, exhaustion, or `max_pages`.**
 *   Matches on subsequent `wporg_p2_timeline` pages report accurate page counts and timestamps,
 *   exhausted histories settle as `not_completed` and cache, and exceeding `max_pages` or
 *   malformed AJAX payloads report `error` without caching.
 * - **`flush_cache()` deletes only `wpcpm_checker_profile_` transients and timeouts.** Escaped
 *   `LIKE` patterns preserve unrelated transients while clearing profile cache rows.
 *
 * Run from the plugin root:  php bin/test-mentor-checker-profile.php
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
$GLOBALS['http_queue']     = array();

/**
 * Minimal WordPress.org-compatible WP_Error stand-in carrying per-code error data.
 */
class WP_Error {

	/**
	 * Error messages keyed by code.
	 *
	 * @var array<string, string[]>
	 */
	public $errors = array();

	/**
	 * Error data keyed by code.
	 *
	 * @var array<string, mixed>
	 */
	public $error_data = array();

	/**
	 * Constructor.
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param mixed  $data    Optional error data.
	 */
	public function __construct( $code = '', $message = '', $data = '' ) {
		if ( empty( $code ) ) {
			return;
		}
		$this->errors[ $code ][] = (string) $message;
		if ( ! empty( $data ) ) {
			$this->error_data[ $code ] = $data;
		}
	}

	/**
	 * Return the first error code.
	 *
	 * @return string
	 */
	public function get_error_code() {
		$codes = array_keys( $this->errors );
		return empty( $codes ) ? '' : $codes[0];
	}

	/**
	 * Return the first error message for a code.
	 *
	 * @param string $code Optional error code.
	 * @return string
	 */
	public function get_error_message( $code = '' ) {
		if ( empty( $code ) ) {
			$code = $this->get_error_code();
		}
		if ( isset( $this->errors[ $code ][0] ) ) {
			return $this->errors[ $code ][0];
		}
		return '';
	}

	/**
	 * Return error data for an error code, matching WordPress core WP_Error::get_error_data().
	 *
	 * @param string $code Optional error code.
	 * @return mixed
	 */
	public function get_error_data( $code = '' ) {
		if ( empty( $code ) ) {
			$code = $this->get_error_code();
		}
		return isset( $this->error_data[ $code ] ) ? $this->error_data[ $code ] : null;
	}
}

/**
 * Minimal in-memory wpdb stand-in recording esc_like(), prepare(), and query() calls.
 */
class WPCPM_Test_Checker_Profile_WPDB {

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
	 * @param string $query   Query template.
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
				$raw       = stripslashes( $like_pattern );
				$escaped   = preg_quote( $raw, '/' );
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

/**
 * Minimal WPCPM_Mentor_Checker stand-in providing default config() for no-arg constructor tests.
 */
class WPCPM_Mentor_Checker {

	/**
	 * Return default checker settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function config() {
		return default_checker_settings();
	}
}

$wpdb = new WPCPM_Test_Checker_Profile_WPDB();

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

/** Strip HTML tags including script and style contents, matching WordPress core. */
function wp_strip_all_tags( $text, $remove_breaks = false ) {
	$text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text );
	$text = strip_tags( $text );
	if ( $remove_breaks ) {
		$text = preg_replace( '/[\r\n\t ]+/', ' ', $text );
	}
	return trim( $text );
}

/** Append query arguments to a URL in unit tests. */
function add_query_arg( $args, $url ) {
	$separator = ( false === strpos( $url, '?' ) ) ? '?' : '&';
	return $url . $separator . http_build_query( $args );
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

/** Capture outgoing wp_remote_get() requests and pop the next queued mock response. */
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['http_requests'][] = array(
		'url'  => $url,
		'args' => $args,
	);
	if ( ! empty( $GLOBALS['http_queue'] ) ) {
		return array_shift( $GLOBALS['http_queue'] );
	}
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => '',
	);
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

require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-mentor-checker-profile.php';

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
 * Default checker settings for unit tests, with zero artificial delay.
 *
 * @return array<string, mixed>
 */
function default_checker_settings() {
	return array(
		'course_slug'       => 'wp-credits-mentors',
		'course_title'      => "WordPress Credits Mentor's Course",
		'completion_phrase' => 'Completed the course',
		'timeline_filter'   => 'meta',
		'max_pages'         => 5,
		'request_delay'     => 0,
		'profile_cache_ttl' => 6 * HOUR_IN_SECONDS,
	);
}

/**
 * Reset transient and HTTP state between test cases.
 */
function reset_checker_profile_state() {
	$GLOBALS['transients']     = array();
	$GLOBALS['transient_sets'] = array();
	$GLOBALS['http_requests']  = array();
	$GLOBALS['http_queue']     = array();
}

echo "=== Constants and username normalization ===\n";

ck( 'PROFILE_BASE points to profiles.wordpress.org', WPCPM_Mentor_Checker_Profile::PROFILE_BASE, 'https://profiles.wordpress.org/' );
ck( 'AJAX_ENDPOINT points to profiles admin-ajax.php', WPCPM_Mentor_Checker_Profile::AJAX_ENDPOINT, 'https://profiles.wordpress.org/wp-admin/admin-ajax.php' );
ck( 'AJAX_ACTION matches wporg_p2_timeline', WPCPM_Mentor_Checker_Profile::AJAX_ACTION, 'wporg_p2_timeline' );
ck( 'CACHE_PREFIX matches wpcpm_checker_profile_', WPCPM_Mentor_Checker_Profile::CACHE_PREFIX, 'wpcpm_checker_profile_' );

ck( 'empty string normalizes to empty', WPCPM_Mentor_Checker_Profile::normalize_username( '' ), '' );
ck( 'whitespace normalizes to empty', WPCPM_Mentor_Checker_Profile::normalize_username( "  \t\n " ), '' );
ck( 'bare handle is lower-cased', WPCPM_Mentor_Checker_Profile::normalize_username( 'Mentor-One' ), 'mentor-one' );
ck( 'angle-bracketed @handle strips markers', WPCPM_Mentor_Checker_Profile::normalize_username( '<@Mentor-Two>' ), 'mentor-two' );
ck( 'full profile URL strips scheme, query, and fragment', WPCPM_Mentor_Checker_Profile::normalize_username( 'https://profiles.wordpress.org/Mentor-One/?tab=activity#top' ), 'mentor-one' );
ck( 'scheme-less URL strips host and trailing /profile/', WPCPM_Mentor_Checker_Profile::normalize_username( 'profiles.wordpress.org/Mentor-Two/profile/' ), 'mentor-two' );
ck( 'BuddyPress sub-paths strip activity and badges segments', WPCPM_Mentor_Checker_Profile::normalize_username( 'https://profiles.wordpress.org/student-one/activity/badges/' ), 'student-one' );
// 43 students pasted the address of the page where they edit their profile, and were kept as the user "1".
ck(
	'the address of a profile\'s edit page, and of its other pages, gives the username',
	array(
		WPCPM_Mentor_Checker_Profile::normalize_username( 'https://profiles.wordpress.org/student-one/profile/edit/group/1/' ),
		WPCPM_Mentor_Checker_Profile::normalize_username( 'profiles.wordpress.org/Student-One/profile/edit/group/3/?screen=home' ),
		WPCPM_Mentor_Checker_Profile::normalize_username( 'https://profiles.wordpress.org/student-one/settings/notifications/' ),
		WPCPM_Mentor_Checker_Profile::normalize_username( 'https://wordpress.org/profiles/student-one' ),
		WPCPM_Mentor_Checker_Profile::normalize_username( 'https://profiles.wordpress.org' . '/profile/edit/group/1/' ),
	),
	array( 'student-one', 'student-one', 'student-one', 'student-one', '' )
);
ck( 'misspelled host still isolates username segment', WPCPM_Mentor_Checker_Profile::normalize_username( 'https://profile.wordpres.org/mentor-three/notifications/' ), 'mentor-three' );
ck( 'host without path segment yields empty', WPCPM_Mentor_Checker_Profile::normalize_username( 'https://profiles.wordpress.org/' ), '' );
ck( 'host with only BuddyPress path segment yields empty', WPCPM_Mentor_Checker_Profile::normalize_username( 'https://example.test/profile/' ), '' );
ck( 'disallowed characters are stripped while dots and underscores stay', WPCPM_Mentor_Checker_Profile::normalize_username( 'mentor.one_two!#$' ), 'mentor.one_two' );

echo "\n=== Empty username, HTTP 404, and transient error handling ===\n";

reset_checker_profile_state();
$profile    = new WPCPM_Mentor_Checker_Profile();
$no_user    = $profile->check( '   ' );
ck( 'empty profile returns no_username without HTTP or cache writes', array(
	$no_user['completed'],
	$no_user['state'],
	$no_user['username'],
	$no_user['pages'],
	$no_user['cached'],
	count( $GLOBALS['http_requests'] ),
	count( $GLOBALS['transient_sets'] ),
), array( false, 'no_username', '', 0, false, 0, 0 ) );

reset_checker_profile_state();
$GLOBALS['http_queue'] = array(
	array(
		'response' => array( 'code' => 404 ),
		'body'     => 'Not Found',
	),
);
$not_found = $profile->check( 'https://profiles.wordpress.org/missing-example/' );
ck( 'HTTP 404 from profile page returns not_found with profile-missing message and caches result', array(
	$not_found['completed'],
	$not_found['state'],
	$not_found['username'],
	$not_found['message'],
	$not_found['cached'],
	count( $GLOBALS['http_requests'] ),
	count( $GLOBALS['transient_sets'] ),
	isset( $GLOBALS['transient_sets'][0]['expiration'] ) ? $GLOBALS['transient_sets'][0]['expiration'] : null,
), array(
	false,
	'not_found',
	'missing-example',
	'No WordPress.org profile exists at profiles.wordpress.org/missing-example.',
	false,
	1,
	1,
	6 * HOUR_IN_SECONDS,
) );

$not_found_cached = $profile->check( 'missing-example' );
ck( 'subsequent check for cached 404 profile hits cache without HTTP request', array(
	$not_found_cached['state'],
	$not_found_cached['cached'],
	count( $GLOBALS['http_requests'] ),
), array( 'not_found', true, 1 ) );

reset_checker_profile_state();
$GLOBALS['http_queue'] = array(
	array(
		'response' => array( 'code' => 500 ),
		'body'     => 'Server Error',
	),
);
$http_500 = $profile->check( 'mentor-one' );
ck( 'HTTP 500 returns error state and is never cached', array(
	$http_500['completed'],
	$http_500['state'],
	$http_500['message'],
	count( $GLOBALS['transient_sets'] ),
), array( false, 'error', 'WordPress.org returned HTTP 500.', 0 ) );

reset_checker_profile_state();
$GLOBALS['http_queue'] = array(
	new WP_Error( 'http_request_failed', 'cURL timed out' ),
);
$wp_err = $profile->check( 'mentor-one' );
ck( 'WP_Error transport failure returns error state and skips cache', array(
	$wp_err['completed'],
	$wp_err['state'],
	$wp_err['message'],
	count( $GLOBALS['transient_sets'] ),
), array( false, 'error', 'cURL timed out', 0 ) );

echo "\n=== Page 1 row matching, slug boundaries, and curly-quote fallback ===\n";

reset_checker_profile_state();
$GLOBALS['http_queue'] = array(
	array(
		'response' => array( 'code' => 200 ),
		'body'     => '<div class="wp-p2-tlrow" data-ts="1760000123">'
			. 'Completed the course <a href="https://learn.WordPress.org/course/wp-credits-mentors/">Mentors</a>'
			. '</div>',
	),
);
$hit_slug = $profile->check( 'https://profiles.wordpress.org/mentor-one/' );
ck( 'page 1 match by course slug returns completed with timestamp, pages=1, and caches', array(
	$hit_slug['completed'],
	$hit_slug['state'],
	$hit_slug['username'],
	$hit_slug['timestamp'],
	$hit_slug['pages'],
	$hit_slug['cached'],
	$GLOBALS['http_requests'][0]['url'],
	$GLOBALS['http_requests'][0]['args']['user-agent'],
	count( $GLOBALS['transient_sets'] ),
), array(
	true,
	'completed',
	'mentor-one',
	1760000123,
	1,
	false,
	'https://profiles.wordpress.org/mentor-one/',
	'WPCreditsProgramManager/1.123.111; https://credits.example.test/program/',
	1,
) );

reset_checker_profile_state();
$GLOBALS['http_queue'] = array(
	array(
		'response' => array( 'code' => 200 ),
		'body'     => '<div class="wp-p2-tlrow">Completed the course <a href="https://learn.wordpress.org/course/wp-credits-mentors">Course</a></div>',
	),
);
$hit_no_ts = $profile->check( 'mentor-two' );
ck( 'matching row without data-ts still marks completed with timestamp=0', array(
	$hit_no_ts['completed'],
	$hit_no_ts['state'],
	$hit_no_ts['timestamp'],
), array( true, 'completed', 0 ) );

reset_checker_profile_state();
$GLOBALS['http_queue'] = array(
	array(
		'response' => array( 'code' => 200 ),
		'body'     => '<div class="wp-p2-tlrow" data-ts="100">Completed the course <a href="https://learn.wordpress.org/course/wp-credits-mentors-extra/">Other</a></div>'
			. '<div class="wp-p2-tlrow" data-ts="200">Completed the course <a href="https://learn.wordpress.org/course/unrelated/">Unrelated</a></div>'
			. '<div class="wp-p2-tlrow" data-ts="300">Wrote a post about <a href="https://learn.wordpress.org/course/wp-credits-mentors/">the course</a></div>',
	),
);
$split_miss = $profile->check( 'mentor-three' );
ck( 'prefix slug mismatch and phrase/course split across rows do not match', array(
	$split_miss['completed'],
	$split_miss['state'],
	$split_miss['pages'],
), array( false, 'not_completed', 1 ) );

reset_checker_profile_state();
$GLOBALS['http_queue'] = array(
	array(
		'response' => array( 'code' => 200 ),
		'body'     => '<div class="wp-p2-tlrow" data-ts="1760000456">'
			. 'Completed the course: <strong>WordPress Credits Mentor&#8217;s Course</strong>'
			. '</div>',
	),
);
$title_fallback = $profile->check( 'student-one' );
ck( 'fallback title match decodes &#8217; entity to straight apostrophe', array(
	$title_fallback['completed'],
	$title_fallback['state'],
	$title_fallback['timestamp'],
), array( true, 'completed', 1760000456 ) );

reset_checker_profile_state();
$GLOBALS['http_queue'] = array(
	array(
		'response' => array( 'code' => 200 ),
		'body'     => '<div class="wp-p2-tlrow" data-ts="1760000789">'
			. "Completed the course \xE2\x80\x9CWordPress Credits Mentor\xE2\x80\x99s Course\xE2\x80\x9D"
			. '</div>',
	),
);
$curly_match = $profile->check( 'student-two' );
ck( 'fallback title match folds UTF-8 curly quotes to straight quotes', array(
	$curly_match['completed'],
	$curly_match['timestamp'],
), array( true, 1760000789 ) );

echo "\n=== AJAX timeline pagination, page cap, and malformed payloads ===\n";

reset_checker_profile_state();
$all_settings                   = default_checker_settings();
$all_settings['timeline_filter'] = 'all';
$all_profile                    = new WPCPM_Mentor_Checker_Profile( $all_settings );
$GLOBALS['http_queue']          = array(
	array(
		'response' => array( 'code' => 200 ),
		'body'     => '<div class="wp-p2-tlrow" data-ts="10">Earlier note</div>'
			. '<nav data-tl-pager data-user="42" data-nonce="abc123XYZ"></nav>',
	),
	array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode(
			array(
				'success' => true,
				'data'    => array(
					'html'     => '<div class="wp-p2-tlrow" data-ts="1760000999">Completed the course <a href="https://learn.wordpress.org/course/wp-credits-mentors/">Link</a></div>',
					'has_next' => true,
				),
			)
		),
	),
);
$paged_hit = $all_profile->check( 'paged-example' );
ck( 'AJAX page 1 match returns completed with pages=2 and sends expected query args and header', array(
	$paged_hit['completed'],
	$paged_hit['state'],
	$paged_hit['timestamp'],
	$paged_hit['pages'],
	$GLOBALS['http_requests'][1]['url'],
	$GLOBALS['http_requests'][1]['args']['headers']['X-Requested-With'],
), array(
	true,
	'completed',
	1760000999,
	2,
	'https://profiles.wordpress.org/wp-admin/admin-ajax.php?action=wporg_p2_timeline&user_id=42&filter=all&page=1&nonce=abc123XYZ',
	'XMLHttpRequest',
) );

reset_checker_profile_state();
$GLOBALS['http_queue'] = array(
	array(
		'response' => array( 'code' => 200 ),
		'body'     => '<div class="wp-p2-tlrow">Row 1</div><nav data-tl-pager data-user="7" data-nonce="n1"></nav>',
	),
	array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array( 'success' => true, 'data' => array( 'html' => '<div class="wp-p2-tlrow">Row 2</div>', 'has_next' => true ) ) ),
	),
	array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array( 'success' => true, 'data' => array( 'html' => '<div class="wp-p2-tlrow">Row 3</div>', 'has_next' => false ) ) ),
	),
);
$exhausted = $profile->check( 'mentor-four' );
ck( 'exhausted pagination settles as not_completed with pages=3 and caches', array(
	$exhausted['completed'],
	$exhausted['state'],
	$exhausted['pages'],
	count( $GLOBALS['transient_sets'] ),
), array( false, 'not_completed', 3, 1 ) );

reset_checker_profile_state();
$cap_settings              = default_checker_settings();
$cap_settings['max_pages'] = 1;
$cap_profile               = new WPCPM_Mentor_Checker_Profile( $cap_settings );
$GLOBALS['http_queue']     = array(
	array(
		'response' => array( 'code' => 200 ),
		'body'     => '<div class="wp-p2-tlrow">Row 1</div><nav data-tl-pager data-user="9" data-nonce="cap9"></nav>',
	),
	array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array( 'success' => true, 'data' => array( 'html' => '<div class="wp-p2-tlrow">Row 2</div>', 'has_next' => true ) ) ),
	),
);
$capped = $cap_profile->check( 'long-example' );
ck( 'reaching max_pages with has_next=true returns error without caching', array(
	$capped['completed'],
	$capped['state'],
	$capped['pages'],
	false !== strpos( $capped['message'], '1-page limit' ),
	count( $GLOBALS['transient_sets'] ),
), array( false, 'error', 2, true, 0 ) );

reset_checker_profile_state();
$GLOBALS['http_queue'] = array(
	array(
		'response' => array( 'code' => 200 ),
		'body'     => '<nav data-tl-pager data-user="11" data-nonce="bad1"></nav>',
	),
	array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array( 'success' => false ) ),
	),
);
$bad_json = $profile->check( 'mentor-five' );
ck( 'AJAX success=false returns error state and skips cache', array(
	$bad_json['completed'],
	$bad_json['state'],
	$bad_json['pages'],
	count( $GLOBALS['transient_sets'] ),
), array( false, 'error', 1, 0 ) );

echo "\n=== Cache bypass, TTL=0, and course-scoped keys ===\n";

reset_checker_profile_state();
$GLOBALS['http_queue'] = array(
	array(
		'response' => array( 'code' => 200 ),
		'body'     => '<div class="wp-p2-tlrow">No course</div>',
	),
	array(
		'response' => array( 'code' => 200 ),
		'body'     => '<div class="wp-p2-tlrow" data-ts="555">Completed the course <a href="https://learn.wordpress.org/course/wp-credits-mentors/">Now</a></div>',
	),
);
$first_miss   = $profile->check( 'stale-example' );
$bypass_hit   = $profile->check( 'stale-example', false );
ck( 'use_cache=false bypasses cached not_completed and updates cache on fresh hit', array(
	$first_miss['state'],
	$bypass_hit['state'],
	$bypass_hit['cached'],
	$bypass_hit['timestamp'],
	count( $GLOBALS['http_requests'] ),
), array( 'not_completed', 'completed', false, 555, 2 ) );

// A check a person starts: what the site kept is used only when it says the course is completed.
reset_checker_profile_state();
$miss = array(
	'response' => array( 'code' => 200 ),
	'body'     => '<div class="wp-p2-tlrow">No course</div>',
);
$hit  = array(
	'response' => array( 'code' => 200 ),
	'body'     => '<div class="wp-p2-tlrow" data-ts="777">Completed the course <a href="https://learn.wordpress.org/course/wp-credits-mentors/">Now</a></div>',
);
$gone = array(
	'response' => array( 'code' => 404 ),
	'body'     => '',
);
$GLOBALS['http_queue'] = array( $miss, $hit, $gone, $miss );
$only                  = WPCPM_Mentor_Checker_Profile::KEPT_COMPLETED;
$profile->check( 'finished-example' );
$daily = $profile->check( 'finished-example' );
$fresh = $profile->check( 'finished-example', $only );
$again = $profile->check( 'finished-example', $only );
ck( 'somebody who has just finished the course: the daily check goes by the answer kept, and a check a person starts reads the profile anew', array( $daily['state'], $daily['cached'], $fresh['state'], $fresh['cached'] ), array( 'not_completed', true, 'completed', false ) );
ck( '  whoever has completed it is not read again', array( $again['state'], $again['timestamp'], $again['cached'], count( $GLOBALS['http_requests'] ) ), array( 'completed', 777, true, 2 ) );
$profile->check( 'renamed-example' );
ck( '  a profile that was not there is looked for again, and the daily check goes by what was read last', array( $profile->check( 'renamed-example', $only )['state'], $profile->check( 'renamed-example' )['state'], count( $GLOBALS['http_requests'] ) ), array( 'not_completed', 'not_completed', 4 ) );

reset_checker_profile_state();
$other_course                = default_checker_settings();
$other_course['course_slug'] = 'other-course';
$other_profile               = new WPCPM_Mentor_Checker_Profile( $other_course );
$GLOBALS['http_queue']       = array(
	array(
		'response' => array( 'code' => 200 ),
		'body'     => '<div class="wp-p2-tlrow" data-ts="111">Completed the course <a href="https://learn.wordpress.org/course/wp-credits-mentors/">C1</a></div>',
	),
	array(
		'response' => array( 'code' => 200 ),
		'body'     => '<div class="wp-p2-tlrow">Only C1 here</div>',
	),
);
$c1_res = $profile->check( 'mentor-six' );
$c2_res = $other_profile->check( 'mentor-six' );
ck( 'cache keys are scoped per course setting so different courses do not collide', array(
	$c1_res['state'],
	$c2_res['state'],
	$c2_res['cached'],
	count( $GLOBALS['http_requests'] ),
), array( 'completed', 'not_completed', false, 2 ) );

reset_checker_profile_state();
$no_ttl_settings                      = default_checker_settings();
$no_ttl_settings['profile_cache_ttl'] = 0;
$no_ttl_profile                       = new WPCPM_Mentor_Checker_Profile( $no_ttl_settings );
$GLOBALS['http_queue']                = array(
	array(
		'response' => array( 'code' => 200 ),
		'body'     => '<div class="wp-p2-tlrow">No match</div>',
	),
);
$no_ttl_res = $no_ttl_profile->check( 'mentor-seven' );
ck( 'profile_cache_ttl=0 skips reading and writing transients', array(
	$no_ttl_res['state'],
	count( $GLOBALS['transient_sets'] ),
), array( 'not_completed', 0 ) );

echo "\n=== flush_cache() removes only wpcpm_checker_profile_ transients ===\n";

$wpdb->esc_likes = array();
$wpdb->prepared  = array();
$wpdb->queries   = array();
$wpdb->rows      = array(
	'_transient_wpcpm_checker_profile_' . md5( 'a' )         => array( 'state' => 'completed' ),
	'_transient_timeout_wpcpm_checker_profile_' . md5( 'a' ) => 1700000000,
	'_transient_wpcpm_wporg_' . md5( 'a' )                   => 'keep-wporg',
	'_transient_other_plugin'                                => 'keep-other',
);

WPCPM_Mentor_Checker_Profile::flush_cache();

ck( 'flush_cache() calls esc_like() on checker profile transient and timeout prefixes', $wpdb->esc_likes, array(
	'_transient_wpcpm_checker_profile_',
	'_transient_timeout_wpcpm_checker_profile_',
) );
ck( 'flush_cache() prepares escaped LIKE arguments', $wpdb->prepared[0]['args'], array(
	'\_transient\_wpcpm\_checker\_profile\_%',
	'\_transient\_timeout\_wpcpm\_checker\_profile\_%',
) );
ck( 'flush_cache() deletes checker profile rows while preserving unrelated transients', array_keys( $wpdb->rows ), array(
	'_transient_wpcpm_wporg_' . md5( 'a' ),
	'_transient_other_plugin',
) );

echo "\n=== Loader and uninstaller wiring ===\n";

$loader    = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' );
$uninstall = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'uninstall.php' );

ck( 'main plugin file loads class-wpcpm-mentor-checker-profile.php', false !== strpos( $loader, "require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-mentor-checker-profile.php';" ), true );
ck( 'uninstall.php loads class-wpcpm-mentor-checker-profile.php', false !== strpos( $uninstall, "require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-mentor-checker-profile.php';" ), true );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
