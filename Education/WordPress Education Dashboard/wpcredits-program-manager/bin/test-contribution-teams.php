<?php
/**
 * Unit tests for WPCPM_Contribution_Teams: team URL map, Dashicons, links rendering, and picker options.
 *
 * What each block pins, and why it matters:
 *
 * - **Bundled fallback map excludes unlinked teams.** When the Contributor Team Matcher plugin
 *   is absent or yields no usable rows, `map()` returns the 21 bundled teams and omits
 *   Airtable-only teams such as BuddyPress or GlotPress so `url()` never invents 404 links.
 * - **Lookup normalization and `links()` rendering stay strict and escaped.** `url()` trims and
 *   collapses whitespace case-insensitively, while `links()` renders linked teams with
 *   `target="_blank" rel="noopener noreferrer"`, leaves unlinked names as escaped plain text,
 *   and returns `''` for blank or comma-only inputs.
 * - **`label_icon()` distinguishes unset, mapped, and unknown teams.** Empty values render the
 *   `editor-help` unset icon, comma-joined lists pick the first recognized team icon, and
 *   chosen-but-unmapped names render the neutral `groups` icon instead of `editor-help`.
 * - **Matcher plugin data and filters override the fallback list.** Once `CONTTEMA_Quiz_Data`
 *   provides valid teams, `map()` uses that list exclusively (dropping incomplete rows and
 *   falling back if all rows are incomplete) and applies `wpcpm_contribution_team_links` and
 *   `wpcpm_contribution_team_icons`.
 * - **`options()` honors `LOOKUPS_VERSION` and Airtable record IDs.** Stale lookup payloads are
 *   discarded, invalid record IDs and blank names are filtered out, names are trimmed, and
 *   remaining entries are sorted naturally and case-insensitively.
 *
 * Run from the plugin root:  php bin/test-contribution-teams.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['options'] = array();
$GLOBALS['filters'] = array();

/**
 * Apply a registered test filter callback if present.
 *
 * @param string $tag   Filter hook name.
 * @param mixed  $value Value to filter.
 * @return mixed
 */
function apply_filters( $tag, $value ) {
	if ( isset( $GLOBALS['filters'][ $tag ] ) && is_callable( $GLOBALS['filters'][ $tag ] ) ) {
		return call_user_func( $GLOBALS['filters'][ $tag ], $value );
	}
	return $value;
}

/**
 * Read a simulated WordPress option.
 *
 * @param string $key     Option name.
 * @param mixed  $default Default value when absent.
 * @return mixed
 */
function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['options'] ) ? $GLOBALS['options'][ $key ] : $default;
}

/**
 * Escape HTML attributes for unit tests.
 *
 * @param string $text Raw attribute text.
 * @return string
 */
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * Escape HTML body text for unit tests.
 *
 * @param string $text Raw text.
 * @return string
 */
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * Sanitize and escape a URL for unit tests, rejecting unsafe schemes.
 *
 * @param string $url Raw URL.
 * @return string
 */
function esc_url( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return '';
	}
	if ( preg_match( '/^\s*([a-zA-Z][a-zA-Z0-9+.\-]*):/', $url, $matches ) ) {
		$scheme = strtolower( $matches[1] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}
	}
	return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-contribution-teams.php';

$fail = 0;

/**
 * Assert strict equality and print the test result.
 *
 * @param string $label    Assertion description.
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
 * Reset simulated options and filters between test blocks.
 */
function reset_team_state() {
	$GLOBALS['options'] = array();
	$GLOBALS['filters'] = array();
}

// 1. Bundled fallback map when CONTTEMA_Quiz_Data is absent.
reset_team_state();
$fallback_map = WPCPM_Contribution_Teams::map();
ck( 'fallback map count matches bundled 21 teams', count( $fallback_map ), 21 );
ck( 'fallback map includes core URL', $fallback_map['core'], 'https://make.wordpress.org/core/' );
ck( 'fallback map maps documentation to docs site', $fallback_map['documentation'], 'https://make.wordpress.org/docs/' );
ck( 'fallback map includes multi-word core performance URL', $fallback_map['core performance'], 'https://make.wordpress.org/performance/' );
ck( 'fallback map includes core ai URL', $fallback_map['core ai'], 'https://make.wordpress.org/ai/' );
ck( 'fallback map includes core program URL', $fallback_map['core program'], 'https://make.wordpress.org/program/' );
ck( 'fallback map omits unlinked BuddyPress team', isset( $fallback_map['buddypress'] ), false );
ck( 'fallback map omits unlinked GlotPress team', isset( $fallback_map['glotpress'] ), false );
ck( 'fallback map omits unlinked Mobile team', isset( $fallback_map['mobile'] ), false );

// 2. url() normalization and links() rendering.
ck( 'url() normalizes mixed case and extra whitespace', WPCPM_Contribution_Teams::url( "  Core \t  Performance  " ), 'https://make.wordpress.org/performance/' );
ck( 'url() resolves uppercase CORE AI', WPCPM_Contribution_Teams::url( 'CORE AI' ), 'https://make.wordpress.org/ai/' );
ck( 'url() returns empty string for unlinked team', WPCPM_Contribution_Teams::url( 'BuddyPress' ), '' );
ck( 'url() returns empty string for empty input', WPCPM_Contribution_Teams::url( '   ' ), '' );

ck( 'links() returns empty string for empty input', WPCPM_Contribution_Teams::links( '' ), '' );
ck( 'links() returns empty string for whitespace input', WPCPM_Contribution_Teams::links( '   ' ), '' );
ck( 'links() returns empty string for comma-only input', WPCPM_Contribution_Teams::links( ' ,  , ' ), '' );
ck(
	'links() renders mixed known, unlinked, and HTML-escaped unknown teams',
	WPCPM_Contribution_Teams::links( 'Core, BuddyPress,  Core   Performance , <script>alert(1)</script>' ),
	'<a href="https://make.wordpress.org/core/" target="_blank" rel="noopener noreferrer">Core</a>, '
	. 'BuddyPress, '
	. '<a href="https://make.wordpress.org/performance/" target="_blank" rel="noopener noreferrer">Core   Performance</a>, '
	. '&lt;script&gt;alert(1)&lt;/script&gt;'
);

// 3. icons() and label_icon() coverage.
$icons = WPCPM_Contribution_Teams::icons();
ck( 'icons() includes 26 mapped Dashicons', count( $icons ), 26 );
ck( 'icons() maps core to wordpress', $icons['core'], 'wordpress' );
ck( 'icons() maps glotpress to translation', $icons['glotpress'], 'translation' );
ck( 'icons() maps mobile to smartphone', $icons['mobile'], 'smartphone' );
ck( 'icons() maps tide to chart-line', $icons['tide'], 'chart-line' );

ck(
	'label_icon() returns unset editor-help icon for empty value',
	WPCPM_Contribution_Teams::label_icon( '' ),
	'<span class="dashicons dashicons-editor-help wpcpm-team__icon wpcpm-team__icon--unset" aria-hidden="true"></span>'
);
ck(
	'label_icon() returns unset editor-help icon for whitespace and commas',
	WPCPM_Contribution_Teams::label_icon( ' ,  ' ),
	'<span class="dashicons dashicons-editor-help wpcpm-team__icon wpcpm-team__icon--unset" aria-hidden="true"></span>'
);
ck(
	'label_icon() normalizes case and spaces for mapped team',
	WPCPM_Contribution_Teams::label_icon( '  Core   Performance ' ),
	'<span class="dashicons dashicons-performance wpcpm-team__icon" aria-hidden="true"></span>'
);
ck(
	'label_icon() selects first recognized icon from comma-joined list',
	WPCPM_Contribution_Teams::label_icon( 'Unknown Team, Design, Core' ),
	'<span class="dashicons dashicons-art wpcpm-team__icon" aria-hidden="true"></span>'
);
ck(
	'label_icon() falls back to neutral groups icon when chosen teams are unmapped',
	WPCPM_Contribution_Teams::label_icon( 'Custom Team, Another Team' ),
	'<span class="dashicons dashicons-groups wpcpm-team__icon" aria-hidden="true"></span>'
);

$GLOBALS['filters']['wpcpm_contribution_team_icons'] = static function ( $filtered ) {
	$filtered['custom team']  = 'star-filled';
	$filtered['escaped icon'] = 'bad"icon';
	return $filtered;
};
ck(
	'label_icon() respects wpcpm_contribution_team_icons filter and escapes slug',
	WPCPM_Contribution_Teams::label_icon( 'Custom Team' ),
	'<span class="dashicons dashicons-star-filled wpcpm-team__icon" aria-hidden="true"></span>'
);
ck(
	'label_icon() escapes attribute quotes in filtered Dashicon slug',
	WPCPM_Contribution_Teams::label_icon( 'Escaped Icon' ),
	'<span class="dashicons dashicons-bad&quot;icon wpcpm-team__icon" aria-hidden="true"></span>'
);

// 4. CONTTEMA_Quiz_Data preference, incomplete-row handling, and links filter.
reset_team_state();

/**
 * Minimal Contributor Team Matcher stand-in for testing matcher-source precedence.
 */
class CONTTEMA_Quiz_Data {

	/**
	 * Configured team definitions returned by get_teams().
	 *
	 * @var array<int, array<string, string>>
	 */
	public static $teams = array();

	/**
	 * Return the configured matcher teams.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function get_teams() {
		return self::$teams;
	}
}

CONTTEMA_Quiz_Data::$teams = array(
	array(
		'name' => 'Core',
		'url'  => '   ',
	),
	array(
		'name' => '  ',
		'url'  => 'https://make.wordpress.org/core/',
	),
);
ck( 'map() falls back to bundled teams when matcher returns only incomplete rows', count( WPCPM_Contribution_Teams::map() ), 21 );

CONTTEMA_Quiz_Data::$teams = array(
	array(
		'name' => "  Core \n  Performance ",
		'url'  => ' https://matcher.example.test/perf/ ',
	),
	array(
		'name' => 'Data Liberation',
		'url'  => 'https://matcher.example.test/data-liberation/',
	),
	array(
		'name' => 'Missing URL',
		'url'  => '',
	),
);
$matcher_map = WPCPM_Contribution_Teams::map();
ck(
	'map() uses matcher entries exclusively and skips incomplete rows',
	$matcher_map,
	array(
		'core performance' => 'https://matcher.example.test/perf/',
		'data liberation'  => 'https://matcher.example.test/data-liberation/',
	)
);
ck( 'url() resolves matcher-supplied team URL', WPCPM_Contribution_Teams::url( 'data liberation' ), 'https://matcher.example.test/data-liberation/' );
ck( 'url() drops fallback-only team when matcher supplies non-empty list', WPCPM_Contribution_Teams::url( 'Core' ), '' );

$GLOBALS['filters']['wpcpm_contribution_team_links'] = static function ( $filtered ) {
	$filtered['escaped']    = 'https://matcher.example.test/"onmouseover="alert(1)';
	$filtered['javascript'] = 'javascript:alert(1)';
	return $filtered;
};
ck(
	'links() applies wpcpm_contribution_team_links filter and escapes URL attributes',
	WPCPM_Contribution_Teams::links( 'Escaped' ),
	'<a href="https://matcher.example.test/&quot;onmouseover=&quot;alert(1)" target="_blank" rel="noopener noreferrer">Escaped</a>'
);
ck(
	'links() passes filtered URLs through esc_url() to strip unsafe schemes',
	WPCPM_Contribution_Teams::links( 'JavaScript' ),
	'<a href="" target="_blank" rel="noopener noreferrer">JavaScript</a>'
);

CONTTEMA_Quiz_Data::$teams = array();

// 5. options() reading WPCPM_Mentors_Sync::lookups() and validating Airtable record IDs.
reset_team_state();
ck( 'options() returns empty array when lookups option is absent', WPCPM_Contribution_Teams::options(), array() );

$GLOBALS['options'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ] = array(
	'v'            => WPCPM_Mentors_Sync::LOOKUPS_VERSION - 1,
	'institutions' => array(),
	'teams'        => array(
		'rec00000000000001' => 'Core',
	),
);
ck( 'options() discards lookups from an older LOOKUPS_VERSION', WPCPM_Contribution_Teams::options(), array() );

$GLOBALS['options'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ] = array(
	'v'            => WPCPM_Mentors_Sync::LOOKUPS_VERSION,
	'institutions' => array(),
	'teams'        => array(
		'rec00000000000001' => '  design  ',
		'recAbCdEf12345678' => 'Core',
		'recZyXwVu98765432' => 'accessibility',
		'not-a-record-id'   => 'Polyglots',
		'recShort'          => 'Support',
		'rec11111111111111' => '   ',
	),
);
$options = WPCPM_Contribution_Teams::options();
ck(
	'options() filters invalid IDs/blank names, trims values, and natcasesorts',
	array(
		'keys'   => array_keys( $options ),
		'values' => array_values( $options ),
	),
	array(
		'keys'   => array( 'recZyXwVu98765432', 'recAbCdEf12345678', 'rec00000000000001' ),
		'values' => array( 'accessibility', 'Core', 'design' ),
	)
);

echo "\n" . ( 0 === $fail ? 'ALL PASS' : $fail . ' FAILED' ) . "\n";
exit( 0 === $fail ? 0 : 1 );
