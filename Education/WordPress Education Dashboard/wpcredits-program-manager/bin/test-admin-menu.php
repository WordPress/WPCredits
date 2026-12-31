<?php
/**
 * The WPCredits Program menu, and what the two screens the plugin draws of its own parts say.
 *
 * One top-level entry, WPCredits Program, and under it every screen titled with its own name:
 * Overview, a screen per audience, Tools and a screen per tool, then Settings. The Overview and the
 * Tools screen call the program's parts what the Settings screen and the Administrator guide call
 * them, audiences and tools. Never modules: the word named the audiences on the Overview and the
 * tools in the menu, one word for two things a screen apart. Never "program manager" either: the
 * people who run the program are the Administrators in every string, guide and block description a
 * person reads. Drawn through the real admin class, the real audiences and the real tools, so the
 * words checked are the ones an Administrator reads.
 * What the Overview shows and how it lays it out is bin/test-overview.php's; here it is drawn on a
 * new site, through the menu's own entry, for its title and its words, and for what its Tools card
 * says beside the Tools screen.
 *
 * The same words beyond the screens: the plugin's description, its readme and the blocks that draw
 * the two Report Cards; a menu path written one way, with ">"; and the tools the Settings screen
 * names as keeping their settings on their own screens, which are the registry's.
 *
 * Run from the plugin root:  php bin/test-admin-menu.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'MONTH_IN_SECONDS', 2592000 );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

$GLOBALS['opts']    = array();
$GLOBALS['filters'] = array();
$GLOBALS['menu']    = array();
$GLOBALS['submenu'] = array();
$GLOBALS['caps']    = true; // The menu and both screens are a manager's.

class WP_Error {
	private $code, $data;
	// The code and the data too: Need help?'s status line asks why its provider is not ready.
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->data = $d; }
	public function get_error_message() { return ''; }
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
// The plural with a context, which the cards' paired tiles ask for: chosen by the number as _n() chooses.
function _nx( $single, $plural, $number, $context, $domain = 'default' ) { return _n( $single, $plural, $number, $domain ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
// A filter a check hooks answers through its callback; any other value passes through.
function apply_filters( $tag, $value, ...$args ) { return isset( $GLOBALS['filters'][ $tag ] ) ? call_user_func( $GLOBALS['filters'][ $tag ], $value, ...$args ) : $value; }
function add_action( $hook, $callback = null ) { $GLOBALS['hooked'][ $hook ][] = $callback; } function add_filter() {}
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
// The Sponsors entry counts what waits for a manager and keeps the count a minute; nothing is kept here.
function get_transient( $k ) { return false; }
function set_transient( $k, $v, $e = 0 ) { return true; }
function delete_transient( $k ) { return true; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function number_format_i18n( $n, $d = 0 ) { return (string) $n; }
function human_time_diff( $from, $to = 0 ) { return '2 hours'; }
function absint( $v ) { return abs( (int) $v ); }
function esc_url_raw( $u ) { return (string) $u; }
function current_time( $type, $gmt = 0 ) { return 'mysql' === $type ? gmdate( 'Y-m-d H:i:s' ) : time(); }
function wp_date( $format, $timestamp = null ) { return gmdate( $format, (int) $timestamp ); }
// The Overview's syncs on a new site: at Greenwich, with nothing scheduled.
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function wp_next_scheduled( $hook ) { return false; }
function wp_die( $m = '' ) { throw new Exception( 'wp_die: ' . $m ); }
function get_current_user_id() { return 1; }
require_once __DIR__ . '/stubs/caps.php';
require_once __DIR__ . '/stubs/settings-link.php';
// The AI Client's stand-in: Need help?'s status line names the provider Connectors has set up, which
// is none until a check sets one.
require __DIR__ . '/stubs/ai-client.php';

/**
 * WordPress's two menu functions, keeping what each entry is called and where it points, in the order
 * the plugin adds them.
 */
function add_menu_page( $page_title, $menu_title, $capability, $slug, $callback = '', $icon = '', $position = null ) {
	$GLOBALS['menu'][] = array( $page_title, $menu_title, $slug, $capability );

	return 'toplevel_page_' . $slug;
}

function add_submenu_page( $parent, $page_title, $menu_title, $capability, $slug, $callback = '' ) {
	$GLOBALS['submenu'][] = array( $page_title, $menu_title, $slug, $capability, $parent );

	return $parent . '_page_' . $slug;
}

/*
 * What the tools' own lines read, stood in for the one answer each gives here: the checker's last
 * run, the tracks and the notices. Each answers "nothing yet", so every line is the one a new site
 * shows. What the Overview reads of the program, through the Administrator Dashboard's cards, is
 * bin/stubs/overview-reads.php's, which the Overview's own suite shares, and there too a new site
 * holds nothing: its stand-ins also give the mentors sync's column names beside the Mentor Status
 * Checker's settings, the last duplicates scan, and the queues the Institutions and Sponsors
 * entries count for their bubbles. The sponsors' reports are not stood in: the real Sponsors module
 * loaded below calls into the report classes wherever they exist, so they are left out, and the
 * cards leave the Sponsor reports tile out with them, as a new site has no report to count.
 */

class WPCPM_Mentor_Checker_Runner {
	public static function get_last_run() {
		return array();
	}
}

class WPCPM_Track_Store {
	public static function all_ids() {
		return array();
	}
}

class WPCPM_Notices {
	public static function bodies() {
		return array();
	}
}

require_once __DIR__ . '/stubs/overview-reads.php';

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin-redirects.php';
/** The schools' own page, as far as `WPCPM_Admin_Redirects::institutions_moved()` asks: published. */
class WPCPM_Institutions_Dashboard { public static function page_url() { return 'https://example.test/institution-dashboard/'; } }
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin.php';
// The Settings screen the menu's last entry opens, which the admin class holds.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings-screen.php';
// The Overview the menu's first entry opens, and what it reads: the Administrator Dashboard's cards,
// its page, the semesters the cards count in, and the dashboards' sentence for nothing waiting.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-overview.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cohort.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-presence.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-administrators-cards.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-administrators-dashboard.php';
// The five audiences and their registry, as the plugin's loader requires them.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-module.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sync-module.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/trait-wpcpm-accounts-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-administrators.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-modules.php';
// The six tools and their registry, the same way.
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-tool.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-header-notices.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-emails.php';
// The guide index, as the plugin loads it, over the SQLite stand-in of the database: the tool's screen
// reads what it holds.
require_once __DIR__ . '/stubs/sqlite-wpdb.php';
$GLOBALS['wpdb'] = new WPCPM_Test_Wpdb();
$GLOBALS['wpdb']->create_guide_tables();
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-guide-text.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-guide-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-guide-search.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-guide-sources.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-ai-call.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-handbook-answer.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-handbook.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-mentor-checker.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-checker-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-duplicate-finder.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-track-builder.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-tools.php';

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
 * One of the admin class's screens, as a manager opening it sees it.
 *
 * @param string $screen `render_overview` or `render_tools`.
 * @return string The screen's markup.
 */
function draw( $screen ) {
	ob_start();
	( new WPCPM_Admin() )->$screen();

	return (string) ob_get_clean();
}

/**
 * The words some markup says, as a person reads them: each tag a space, the entities decoded, a run
 * of spaces one. A tag taken out without a space would join the heading "Modules" to the sentence
 * under it, and the word would hide inside "ModulesParts".
 *
 * @param string $html The markup.
 * @return string
 */
function words_of( $html ) {
	return trim( preg_replace( '/\s+/', ' ', html_entity_decode( preg_replace( '/<[^>]*>/', ' ', (string) $html ), ENT_QUOTES ) ) );
}

/**
 * Every "module" or "modules" some words hold, whatever their case.
 *
 * @param string $words The words.
 * @return string[]
 */
function modules_in( $words ) {
	preg_match_all( '/\bmodules?\b/i', (string) $words, $found );

	return $found[0];
}

/**
 * Every "program manager" or "program managers" some words hold, whatever their case. The people who
 * run the program are the Administrators in every sentence, screen and email a person reads; the
 * plugin's own name, WPCredits Program Manager, is a product name and stays, and nothing else does:
 * the three sentences of the student registration emails (1.123.54) that said "a program manager",
 * as the design of 5 November 2026 wrote them, say "an Administrator" since the owner's word of
 * 4 December 2026.
 *
 * @param string $words The words.
 * @return string[]
 */
function program_managers_in( $words ) {
	preg_match_all( '/\bprogram[\s\x{00A0}]+managers?\b/iu', str_ireplace( 'WPCredits Program Manager', '', (string) $words ), $found );

	return $found[0];
}

/**
 * The Tools screen's registry forgets the tools it read, so the next screen reads them again, through
 * the filter a check may be hooking.
 */
function forget_tools() {
	$cache = new ReflectionProperty( 'WPCPM_Tools', 'tools' );

	if ( PHP_VERSION_ID < 80100 ) {
		$cache->setAccessible( true );
	}

	$cache->setValue( null, null );
}

echo "=== The menu ===\n";

( new WPCPM_Admin() )->register_menu();

$top = array();

foreach ( $GLOBALS['menu'] as $entry ) {
	$top[] = array( $entry[0], $entry[1], $entry[2] );
}

ck( 'the one top-level entry is the plugin, called WPCredits Program, and it opens the Overview',
    $top,
    array( array( 'WPCredits Program', 'WPCredits Program', 'wpcpm' ) ) );

$under = array();

foreach ( $GLOBALS['submenu'] as $entry ) {
	$under[] = array( $entry[0], $entry[1], $entry[2] );
}

// Each page's title, then the menu's line for it, then its address. A page's title is what the
// browser's tab and the screen's heading say, so it is the screen's own name and nothing else.
ck( 'under it, in order: the Overview, the five audiences, Tools with each tool indented under it, then Settings, each page titled with its own name',
    $under,
    array(
        array( 'Overview', 'Overview', 'wpcpm' ),
        array( 'Students', 'Students', 'wpcpm-students' ),
        array( 'Mentors', 'Mentors', 'wpcpm-mentors' ),
        array( 'Institutions', 'Institutions', 'wpcpm-institutions' ),
        array( 'Sponsors', 'Sponsors', 'wpcpm-sponsors' ),
        array( 'Administrators', 'Administrators', 'wpcpm-administrators' ),
        array( 'Tools', 'Tools', 'wpcpm-tools' ),
        array( 'Header notices', "-\u{2009}Header notices", 'wpcpm-tool-header-notices' ),
        array( 'Emails', "-\u{2009}Emails", 'wpcpm-tool-emails' ),
        array( 'Need help?', "-\u{2009}Need help?", 'wpcpm-tool-handbook' ),
        array( 'Mentor Status Checker', "-\u{2009}Mentor Status Checker", 'wpcpm-tool-mentor-status-checker' ),
        array( 'Student Duplicate Finder', "-\u{2009}Student Duplicate Finder", 'wpcpm-tool-duplicate-finder' ),
        array( 'Track Builder', "-\u{2009}Track Builder", 'wpcpm-tool-track-builder' ),
        array( 'Settings', 'Settings', 'wpcpm-settings' ),
    ) );

// An address of a tab whose settings are on the Administrator Dashboard now is met before the page prints anything.
ck( 'the Settings page asks, as it loads, whether its address has a new place',
    $GLOBALS['hooked']['load-wpcpm_page_wpcpm-settings'] ?? null,
    array( array( 'WPCPM_Admin_Redirects', 'handle_settings_page' ) ) );

// Core passes a menu title through wptexturize(), which turns a hyphen with a space or an edge on
// both sides into an en dash; the house rule is plain hyphens, so no title may hold one. The
// pattern is core's own (its spaces: an ordinary space, a tab, a line break, a non-breaking
// space), asked of each run of text between tags. The tools' marker is a hyphen followed by a thin
// space, which is none of those.
ck( 'no menu line holds a hyphen that WordPress would print as an en dash: the tools\' marker is a hyphen and a thin space',
    array_values( array_filter( array_merge( array_column( $GLOBALS['menu'], 1 ), array_column( $GLOBALS['submenu'], 1 ) ), static function ( $title ) {
        foreach ( preg_split( '/<[^>]*>/', (string) $title ) as $text ) {
            if ( 1 === preg_match( '/(?<=^|[\r\n\t ]|\xC2\xA0|&nbsp;)-(?=$|[\r\n\t ]|\xC2\xA0|&nbsp;)/', $text ) ) {
                return true;
            }
        }

        return false;
    } ) ),
    array() );

ck( 'and every entry is a program manager\'s, under the plugin\'s own entry',
    array_values( array_unique( array_merge( array_column( $GLOBALS['menu'], 3 ), array_column( $GLOBALS['submenu'], 3 ), array_column( $GLOBALS['submenu'], 4 ) ) ) ),
    array( 'wpcpm_manage_program', 'wpcpm' ) );

echo "\n=== The Overview ===\n";

$overview = draw( 'render_overview' );
$titles   = array();

foreach ( $GLOBALS['submenu'] as $entry ) {
	$titles[ $entry[2] ] = $entry[0];
}

preg_match_all( '#<h1>(.*?)</h1>#s', $overview, $h1 );

ck( 'the Overview\'s heading is its name, as the menu titles the page',
    array( array_map( 'words_of', $h1[1] ), $titles['wpcpm'] ),
    array( array( 'Overview' ), 'Overview' ) );

// Every word on the page: the Overview's own, the audiences' syncs, and each tool's name and line.
ck( 'and nothing on the Overview says module, the audiences\' syncs and the tools\' names and status lines included',
    modules_in( words_of( $overview ) ),
    array() );

echo "\n=== The Tools screen ===\n";

$tools_screen = draw( 'render_tools' );

preg_match_all( '#<h1>(.*?)</h1>#s', $tools_screen, $h1 );
preg_match_all( '#<p class="wpcpm-lede">(.*?)</p>#s', $tools_screen, $ledes );
preg_match_all( '#<div class="wpcpm-module-card"><h2><a href="([^"]*)">(.*?)</a></h2>#s', $tools_screen, $tools );
preg_match_all( '#<a class="button" href="([^"]*)">(.*?)</a>#s', $tools_screen, $opens );

ck( 'the Tools screen\'s heading is its name, as the menu titles the page, and it says what a tool is',
    array( array_map( 'words_of', $h1[1] ), $titles['wpcpm-tools'], array_map( 'words_of', $ledes[1] ) ),
    array( array( 'Tools' ), 'Tools', array( 'Parts of the program that can be switched on, run and configured on their own.' ) ) );

ck( 'a card for each tool, each opening the tool\'s screen',
    array( array_map( 'words_of', $tools[2] ), $opens[1], array_values( array_unique( array_map( 'words_of', $opens[2] ) ) ) ),
    array(
        array( 'Header notices', 'Emails', 'Need help?', 'Mentor Status Checker', 'Student Duplicate Finder', 'Track Builder' ),
        $tools[1],
        array( 'Open tool' ),
    ) );

ck( 'and nothing on the Tools screen says module', modules_in( words_of( $tools_screen ) ), array() );

/**
 * The lines each tool's card on the Tools screen says under its description: its status line, with
 * its class, whether its words are the warning a tool that cannot run gives, and the words.
 *
 * @param string $html The Tools screen.
 * @return array<string, array[]> The tool's name => its lines, each its class, whether it warns, and
 *                                its words.
 */
function card_lines( $html ) {
	preg_match_all( '#<div class="wpcpm-module-card"><h2><a href="[^"]*">(.*?)</a></h2>(.*?)</div>#s', $html, $cards, PREG_SET_ORDER );

	$lines = array();

	foreach ( $cards as $card ) {
		preg_match_all( '#<p class="(wpcpm-tool-status|wpcpm-warning)">(.*?)</p>#s', $card[2], $found, PREG_SET_ORDER );

		$lines[ words_of( $card[1] ) ] = array();

		foreach ( $found as $line ) {
			$lines[ words_of( $card[1] ) ][] = array( $line[1], 1 === preg_match( '#^<span class="wpcpm-warning">[^<]*</span>$#', $line[2] ), words_of( $line[2] ) );
		}
	}

	return $lines;
}

/**
 * What the Overview's Tools card says of each tool, in the card's table: whether its words are the
 * warning a tool that cannot run gives, and the words.
 *
 * @param string $html The Overview.
 * @return array<string, array> The tool's name => whether it warns, and its words.
 */
function overview_lines( $html ) {
	$card = preg_match( '#<div class="wpcpm-card"><h2>Tools</h2>(.*?)</div>#s', $html, $found ) ? $found[1] : '';

	preg_match_all( '#<tr><th scope="row"><a href="[^"]*">(.*?)</a></th><td>(.*?)</td></tr>#s', $card, $rows, PREG_SET_ORDER );

	$lines = array();

	foreach ( $rows as $row ) {
		$lines[ words_of( $row[1] ) ] = array( 1 === preg_match( '#^<span class="wpcpm-warning">[^<]*</span>$#', $row[2] ), words_of( $row[2] ) );
	}

	return $lines;
}

// A tool that cannot run says why on its card, as a warning, in its own words: the Student Duplicate
// Finder needs Airtable, and Need help? needs its switch and a provider and no Airtable at all. The
// Mentor Status Checker needs no Airtable since 1.122.33 (the applications selected on this site are
// checked without it), so it is ready, and its line says what it does not check, as words and not as a
// warning. Emails needs nothing, and counts what its log holds, which on a new site is nothing. On a
// new site nothing is connected and no provider is set. The line is the card's status line either way,
// with its rule above it, and its words the warning for a tool that cannot run.
// The Overview's Tools card says the same of each tool, the same warning included, in a row of its
// own: both screens print a tool's line the one way (`WPCPM_Admin::render_tool_status()`).
$airtable_missing = 'Airtable is not connected yet, so this tool cannot run.';
$new_site_lines   = array(
	'Header notices'           => array( array( 'wpcpm-tool-status', false, 'No notices are showing.' ) ),
	'Emails'                   => array( array( 'wpcpm-tool-status', false, '0 emails in the last 30 days.' ) ),
	'Need help?'               => array( array( 'wpcpm-tool-status', true, 'No index yet: the guides have not been read.' ) ),
	'Mentor Status Checker'    => array( array( 'wpcpm-tool-status', false, 'Airtable is not connected: the applications selected on this site are checked, and Airtable\'s mentors are not.' ) ),
	'Student Duplicate Finder' => array( array( 'wpcpm-tool-status', true, $airtable_missing ) ),
	'Track Builder'            => array( array( 'wpcpm-tool-status', false, '0 tracks, 0 published.' ) ),
);
$new_site_rows    = array();

foreach ( $new_site_lines as $tool_name => $tool_lines ) {
	$new_site_rows[ $tool_name ] = array( $tool_lines[0][1], $tool_lines[0][2] );
}

ck( 'on a new site, a tool that cannot run says why on its card, its status line holding the warning in its own words, and a tool that can run its status line; and the Overview\'s Tools card says the same of every tool, row for row',
    array( card_lines( $tools_screen ), overview_lines( $overview ) ),
    array( $new_site_lines, $new_site_rows ) );

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array( 'handbook_enabled' => false );
$switched_off                                = card_lines( draw( 'render_tools' ) );

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array(
	'api_token' => 'patPROBE0000000001',
	'base_id'   => 'appPROBE0000000001',
);
// A provider set up in Settings > Connectors, its key pasted there, that offers the model the setting names.
$GLOBALS['opts']['connectors_ai_google_api_key'] = 'test-key-value';
$GLOBALS['ai_providers'] = array( 'google' => array( 'models' => array( WPCPM_Settings::defaults()['handbook_model'] ) ) );
$GLOBALS['connectors']   = array(
	'google' => array(
		'name'           => 'Google',
		'type'           => 'ai_provider',
		'authentication' => array( 'method' => 'api_key', 'setting_name' => 'connectors_ai_google_api_key' ),
	),
);
// And an index that holds a passage, which is what Need help? answers from.
WPCPM_Guide_Index::write( 'page:1', array( 'kind' => 'guide', 'audience' => 'mentor', 'post_id' => 1, 'title' => 'Mentor guide', 'url' => 'https://example.test/mentor-guide/', 'modified' => '2026-11-19 00:00:00' ), array( array( 'heading' => 'Calls', 'anchor' => 'calls', 'body' => 'Book a call with your mentor once a week.' ) ) );
$all_ready               = card_lines( draw( 'render_tools' ) );

$GLOBALS['opts']         = array();
$GLOBALS['ai_providers'] = array();
$GLOBALS['connectors']   = array();

ck( 'Need help? switched off says so as its warning, and with Airtable connected and a provider set every card says its status line and none a warning',
    array( $switched_off['Need help?'], $all_ready ),
    array(
        array( array( 'wpcpm-tool-status', true, 'Switched off.' ) ),
        array(
            'Header notices'           => array( array( 'wpcpm-tool-status', false, 'No notices are showing.' ) ),
            'Emails'                   => array( array( 'wpcpm-tool-status', false, '0 emails in the last 30 days.' ) ),
            'Need help?'               => array( array( 'wpcpm-tool-status', false, 'Answering through Google with ' . WPCPM_Settings::defaults()['handbook_model'] . '.' ) ),
            'Mentor Status Checker'    => array( array( 'wpcpm-tool-status', false, 'Never run.' ) ),
            'Student Duplicate Finder' => array( array( 'wpcpm-tool-status', false, 'No scan has run yet.' ) ),
            'Track Builder'            => array( array( 'wpcpm-tool-status', false, '0 tracks, 0 published.' ) ),
        ),
    ) );

// A site whose filter takes every tool away still gets a screen that says so, in the screen's word.
$GLOBALS['filters']['wpcpm_tools'] = function () {
	return array();
};
forget_tools();

$no_tools = draw( 'render_tools' );

unset( $GLOBALS['filters']['wpcpm_tools'] );
forget_tools();

ck( 'with no tool registered, the Tools screen says there are none, in its own word',
    array( words_of( preg_match( '#<div class="wpcpm-card"><p>(.*?)</p></div>#s', $no_tools, $none ) ? $none[1] : '' ), modules_in( words_of( $no_tools ) ) ),
    array( 'No tools are registered.', array() ) );

echo "\n=== The plugin's screens say audiences and tools ===\n";

/**
 * Every string a file hands a translation function, as a translator is given it: the text, and for
 * a singular and plural pair both.
 *
 * @param string $source The file.
 * @return string[]
 */
function translated_in( $source ) {
	preg_match_all(
		"/(?<![\\w>:$])(_n_noop|_nx_noop|_nx|_n|__|_e|_x|_ex|esc_html__|esc_html_e|esc_html_x|esc_attr__|esc_attr_e|esc_attr_x)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'(?:\\s*,\\s*'((?:[^'\\\\]|\\\\.)*)')?/",
		$source,
		$found,
		PREG_SET_ORDER
	);

	$strings = array();

	foreach ( $found as $call ) {
		$strings[] = stripslashes( $call[2] );

		// The second argument is the plural of `_n()` and its kin; of every other it is the domain.
		if ( 0 === strpos( $call[1], '_n' ) && isset( $call[3] ) ) {
			$strings[] = stripslashes( $call[3] );
		}
	}

	return $strings;
}

// Every file under includes/, not the admin class alone: the tools keep their settings on their own
// screens, so a tool's name, a card's heading or a pill is printed by the tool's own class, and a
// screen drawn by any other class is held to the same words.
$plugin_says = array();
$files_read  = 0;

foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( 'php' !== $file->getExtension() ) {
		continue;
	}

	++$files_read;
	$plugin_says = array_merge( $plugin_says, translated_in( (string) file_get_contents( $file->getPathname() ) ) );
}

$old_words = array();

foreach ( $plugin_says as $string ) {
	if ( array() !== modules_in( $string ) || false !== strpos( $string, 'Tool:' ) || 'Tool' === $string ) {
		$old_words[] = $string;
	}
}

// The strings are read from the files, so a sentence on a screen no check draws is held too.
ck( 'every file under includes/ is read, and together they hand the translators a meaningful number of strings',
    array( $files_read > 100, count( $plugin_says ) > 2000 ), array( true, true ) );
ck( 'and none of them says module, calls a tool "Tool:" or is the word "Tool" on its own, a tool\'s pill',
    $old_words, array() );

// The owner's vocabulary rule of 10 October 2026: the people who run the program are the
// Administrators wherever a person reads of them, the screens and the emails alike, never "program
// manager". Only the plugin's name, WPCredits Program Manager, keeps the words.
$old_title = array();

foreach ( $plugin_says as $string ) {
	if ( array() !== program_managers_in( $string ) ) {
		$old_title[] = $string;
	}
}

ck( 'and none of them says program manager, the Administrators\' old name: only the plugin\'s own name keeps the words',
    array_values( array_unique( $old_title ) ), array() );

// The translation template hands the translators the strings and, above each, the note written for
// them, and a note ships though no screen shows it. The template says program manager only in the
// plugin's own name: the header's project line, the plugin's name and the uninstall notice that names
// the plugin. A string or a note broken over lines is read whole, as a translator reads it.
$template = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'languages/wpcredits-program-manager.pot' );
$template = preg_replace( array( '/"\n"/', '/\n#\.\s*/' ), array( '', ' ' ), $template );
$old_name = array();

foreach ( explode( "\n", $template ) as $line ) {
	if ( array() !== program_managers_in( $line ) ) {
		$old_name[] = substr( $line, 0, 120 );
	}
}

ck( 'and the translation template, its strings and the notes written for the translators alike, says program manager only in the plugin\'s own name',
    array( substr_count( $template, "\nmsgid " ) > 4000, $old_name ), array( true, array() ) );

// Every audience draws its own screen, so none falls back to a panel of the audience base's saying
// the audience is not built yet: the base declares the screen without drawing one, and holds no
// notion of an audience that is not built.
$audience_base = new ReflectionClass( 'WPCPM_Module' );

ck( 'and no audience\'s screen falls back to a panel of the audience base\'s: the base leaves each screen to its audience, and knows no audience that is not built yet',
    array( $audience_base->getMethod( 'render_admin_page' )->isAbstract(), $audience_base->hasMethod( 'render_placeholder' ), $audience_base->hasMethod( 'is_implemented' ) ),
    array( true, false, false ) );

echo "\n=== The Administrator guide uses the same words ===\n";

$sections = glob( WPCPM_PLUGIN_DIR . 'docs/sections/*.md' );
$texts    = array();
$menu_way = array();

foreach ( $sections as $path ) {
	$texts[ basename( $path ) ] = (string) file_get_contents( $path );
}

// The readme up to its changelog: an entry says what a release did in the words of its day.
$readme              = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'readme.txt' );
$changelog           = strpos( $readme, '== Changelog ==' );
$texts['readme.txt'] = false === $changelog ? $readme : substr( $readme, 0, $changelog );

foreach ( $texts as $file => $text ) {
	// "Modules" with its capital is the old name of the Tools menu item and screen; a Learn course's
	// modules and the Student Report Card's movable modules are other things, and lowercase.
	if ( preg_match_all( '/\bModules\b|Tool:/', $text, $found ) ) {
		$menu_way[ $file ] = array_values( array_unique( $found[0] ) );
	}
}

ck( 'no guide section, and nothing the readme says before its changelog, calls the Tools menu item Modules or a tool "Tool:"',
    array( count( $sections ) > 10, false !== $changelog, $menu_way ), array( true, true, array() ) );

$guide_30 = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'docs/sections/30-admin-wpadmin.md' );

ck( 'the guide\'s part on the plugin in wp-admin says audience and tool wherever it once said module',
    modules_in( $guide_30 ), array() );

// The people who run the program are the Administrators, the audience's name, in every guide and in
// what the readme says before its changelog, and managing the program is their job: "Program
// Administrator" was an older name for them.
$retired_name = array();

foreach ( $texts as $file => $text ) {
	if ( preg_match( '/\bProgram Administrators?\b/i', $text ) ) {
		$retired_name[] = $file;
	}
}

ck( 'and no guide section, nor the readme before its changelog, calls the program managers Program Administrators',
    $retired_name, array() );

// And never program managers: the owner's rule of 10 October 2026 holds in the guides and in what
// the readme says before its changelog as it does in the plugin's strings. The guide's address,
// /administrator-guide/ (and /program-manager-guide/ before it), is a path and not these words, and the
// plugin's name keeps its own.
$old_title_in = array();

foreach ( $texts as $file => $text ) {
	if ( array() !== program_managers_in( $text ) ) {
		$old_title_in[ $file ] = array_values( array_unique( program_managers_in( $text ) ) );
	}
}

ck( 'and no guide section, nor the readme before its changelog, says program manager: the people who run the program are the Administrators there too',
    $old_title_in, array() );

$table = preg_match( '/^### The words the screens use\n(.*?)(?=^#{2,3} |\z)/ms', $guide_30, $part ) ? $part[1] : '';

preg_match_all( '/^\|(.*)\|$/m', $table, $lines );

$rows = array();

foreach ( array_slice( $lines[1], 2 ) as $line ) {
	$cells  = array_map( 'trim', explode( '|', $line ) );
	$rows[] = array( str_replace( '**', '', $cells[0] ), implode( ' | ', $cells ) );
}

ck( 'and it has a table of the words the screens use, a row for each: the three words of the talks, the pipeline, the three states a record waits in and the landing page',
    array_column( $rows, 0 ),
    array( 'Lead', 'Stage', 'Due', 'Pipeline', 'Held', 'Lapsed', 'Test', 'Landing page' ) );

echo "\n=== The Institution guide says what the dashboard says and promises nothing it does not ===\n";

// The fifth guide is written for the people of a school (Institutions release 2), and the owner's rules
// for its words are tests like any other. Read as the three sections and as the two files built from
// them, because a rule that held for the sections and not for the build would be a rule about the
// wrong file.
require_once __DIR__ . '/refused-strings.php';

$institution_parts = array( '50-institution-dashboard', '51-institution-students', '52-institution-details' );
$institution_said  = array();

foreach ( $institution_parts as $institution_part ) {
	$institution_said[ 'sections/' . $institution_part . '.md' ] = is_file( WPCPM_PLUGIN_DIR . 'docs/sections/' . $institution_part . '.md' ) ? (string) file_get_contents( WPCPM_PLUGIN_DIR . 'docs/sections/' . $institution_part . '.md' ) : '';
}

$institution_said['institutions.md']            = is_file( WPCPM_PLUGIN_DIR . 'docs/institutions.md' ) ? (string) file_get_contents( WPCPM_PLUGIN_DIR . 'docs/institutions.md' ) : '';
$institution_said['build/institutions.html']    = is_file( WPCPM_PLUGIN_DIR . 'docs/build/institutions.html' ) ? (string) file_get_contents( WPCPM_PLUGIN_DIR . 'docs/build/institutions.html' ) : '';
$institution_guide                              = implode( "\n", array_slice( $institution_said, 0, 3 ) );

ck( 'the guide is three sections of some length, built to a Markdown file and a block markup file',
    array_map( static function ( $text ) { return strlen( $text ) > 1000; }, $institution_said ),
    array_fill_keys( array_keys( $institution_said ), true ) );

$names_a_person = array();

foreach ( $institution_said as $file => $text ) {
	if ( array() !== wpcpm_refused_found( $text ) || preg_match( '/@/', $text ) ) {
		$names_a_person[] = $file;
	}
}

ck( 'it names no person, and holds no address or handle: roles only', $names_a_person, array() );

$dashes = array();

foreach ( $institution_said as $file => $text ) {
	if ( preg_match( '/\x{2013}|\x{2014}|&mdash;|&ndash;|&#821[12];/u', $text ) ) {
		$dashes[] = $file;
	}
}

ck( 'it holds no em or en dash', $dashes, array() );

// Sentences, so a rule about a mentor is read where the word is said: split after a full stop, a
// question mark or a colon, and at a line.
$institution_sentences = preg_split( '/(?<=[.?!:])\s+|\n+/', strip_tags( $institution_guide ), -1, PREG_SPLIT_NO_EMPTY );
$mentor_sentences      = array_values( array_filter( $institution_sentences, static function ( $sentence ) { return false !== stripos( $sentence, 'mentor' ); } ) );

// The program may move away from mentors, students working alone or with an AI mentor: it is
// undecided, so a school is never told a student will be given one, or to ask for one. What the page
// shows ("Waiting for a mentor", "No mentor yet") is described as the page shows it and nothing more.
$mentor_promises = array(
	'a future'            => '/\b(?:will|shall|going to|soon|eventually|shortly|in time|by the end)\b/i',
	'a giving'            => '/\b(?:is|are|be|been|gets?|getting|receives?|receiving)\b[^.]{0,24}\b(?:given|assigned|matched|paired|allocated|found)\b/i',
	'a getting'           => '/\b(?:gets?|getting|receives?|receiving|given)\b[^.]{0,20}\bmentor\b/i',
	'an asking'           => '/\b(?:ask(?:s|ed|ing)?|request(?:s|ed|ing)?|apply(?:ing)?|need(?:s|ed)?|want(?:s|ed)?)\b[^.]{0,30}\bmentor\b/i',
	'every student'       => '/\b(?:every|each|all|any)\s+(?:of your\s+)?students?\b/i',
	'what a mentor does'  => '/\bmentors?\s+(?:guides?|helps?|supports?|works?|answers?|reviews?)\b/i',
);
$promised        = array();

foreach ( $mentor_sentences as $sentence ) {
	foreach ( $mentor_promises as $kind => $pattern ) {
		if ( preg_match( $pattern, $sentence ) ) {
			$promised[] = $kind . ': ' . substr( $sentence, 0, 100 );
		}
	}
}

ck( 'it never says a student will be given a mentor, never tells a school to ask for one, and says nothing of what a mentor does',
    array( count( $mentor_sentences ) >= 1, $promised ), array( true, array() ) );

// What the page prints for a student with no mentor.
$roster_src   = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-roster-view.php' );
$waiting_note = 'Signed up, with no mentor assigned and no progress record yet.';

ck( 'the roster\'s Waiting for a mentor group prints its sentence under it, and the mentor cell and the card\'s Mentor row print theirs',
    array(
		false !== strpos( $roster_src, "'" . $waiting_note . "'" ),
		false !== strpos( $roster_src, "'Waiting for a mentor'" ),
		false !== strpos( $roster_src, "'No mentor yet.'" ),
		false !== strpos( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-student-view.php' ), "'No mentor yet'" )
	),
    array( true, true, true, true ) );

// What the guide says of the records and of the program: a school is never told about Airtable or the
// tables behind its page, and the people who run the program are the Administrators.
$base_named = array();

foreach ( $institution_said as $file => $text ) {
	if ( preg_match( '/airtable|\bthe base\b|\b(?:Students|Institutions|Reports|Countries) table\b/i', $text ) ) {
		$base_named[] = $file;
	}
}

ck( 'it never names Airtable, the base or a table to a school: the program\'s records are what it says', $base_named, array() );

$bare = array();

foreach ( $institution_said as $file => $text ) {
	if ( preg_match( '/(?<!Student )(?<!Mentor )\bReport Cards?\b/', $text ) || preg_match( '/Education Hub/', $text ) ) {
		$bare[] = $file;
	}
}

ck( 'it says Student Report Card and Mentor Report Card in full, never a bare Report Card, and never calls the site the Education Hub, which is the hub homepage\'s design and not the site\'s name', $bare, array() );

// The two features this release retired are not in the guide, and neither is their history.
$retired_named = array();

foreach ( $institution_said as $file => $text ) {
	if ( preg_match( '/ask(?:ing)? for a mentor|notes? card|institution\'s notes|notes? (?:about|on) (?:a|your) students?|your notes/i', $text ) ) {
		$retired_named[] = $file;
	}
}

ck( 'it says nothing of the notes card or of asking for a mentor, which this release retired, nor of what they were', $retired_named, array() );

// Every word the guide sets in bold is a word the page prints, a button, a link, a heading or a row's
// label, spelled as the code spells it. Read from the quoted string literals of the shipped source and
// from nothing else (the tokenizer's constant strings, unquoted the way PHP reads them), so a label
// that survives only in a comment or a docblock does not count: a control renamed in the code fails
// here, a name the guide misspells fails here, and a short word like Name or Leave is found only where
// something prints it.
$shipped = '';

foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $source_file ) {
	if ( 'php' !== $source_file->getExtension() ) {
		continue;
	}

	foreach ( token_get_all( (string) file_get_contents( $source_file->getPathname() ) ) as $token ) {
		if ( ! is_array( $token ) || T_CONSTANT_ENCAPSED_STRING !== $token[0] ) {
			continue;
		}

		$literal  = (string) $token[1];
		$body     = substr( $literal, 1, -1 );
		$shipped .= ( "'" === $literal[0] ? str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), $body ) : stripcslashes( $body ) ) . "\n";
	}
}

$bold_names  = array();
$not_printed = array();

if ( preg_match_all( '/\*\*([^*]+)\*\*/', $institution_guide, $found ) ) {
	$bold_names = array_values( array_unique( $found[1] ) );
}

// "If it goes wrong:" is the guide's own label over a job's last lines, not a name a screen prints.
foreach ( array_diff( $bold_names, array( 'If it goes wrong:' ) ) as $bold ) {
	if ( false === strpos( $shipped, $bold ) ) {
		$not_printed[] = $bold;
	}
}

ck( 'every name the guide sets in bold is printed by the plugin exactly as the guide spells it, and there are plenty of them',
    array( count( $bold_names ) >= 20, $not_printed ), array( true, array() ) );

// Cases that hold only sometimes, each held against the code that makes the exception.
$dashboard_src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-dashboard.php' );
$details_src   = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-details.php' );
$resend_src    = str_replace( "\\'", "'", (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-resend.php' ) );

ck( 'a student\'s name opens their card only when the student has an account on the site',
    false !== strpos( $roster_src, "\$title = \$user_id > 0\n\t\t\t? '<a href=\"' . esc_url( add_query_arg( self::ARG_STUDENT, \$user_id, \$here ) ) . '\">' . esc_html( \$name ) . '</a>'\n\t\t\t: esc_html( \$name );" ),
    true );

ck( 'the program contact\'s links are conditional: a link to write to them when there is an address, Book a call when there is a booking link',
    array(
		false !== strpos( $dashboard_src, "if ( '' !== \$email ) {" ),
		false !== strpos( $dashboard_src, "if ( '' !== \$calendly ) {" ),
	),
    array( true, true ) );

ck( 'the first group\'s details are kept in two places: the contact person in the program\'s records and the role on this site, with a sentence when the site cannot keep them',
    array(
		1 === preg_match( "/'contact_person'\\s*=> array\\(\\s*'group'\\s*=> self::GROUP_NOW,\\s*'label'\\s*=> __\\( 'Contact person'.*?'source'\\s*=> 'airtable'/s", $details_src ),
		1 === preg_match( "/'contact_role'\\s*=> array\\(\\s*'group'\\s*=> self::GROUP_NOW,\\s*'label'\\s*=> __\\( 'Their role'.*?'source'\\s*=> 'record'/s", $details_src ),
		false !== strpos( $details_src, "The details could not be kept on the site, so nothing was saved. Try again in a while." ),
	),
    array( true, true, true ) );

ck( 'a student whose invitation is held has a line and no button',
    false !== strpos( $resend_src, 'The program\'s Administrators send this invitation once they have confirmed the account belongs to this student.' ),
    true );

$operations = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'docs/sections/34-admin-operations.md' );

$handbook_src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-handbook-assistant.php' );

ck( 'the Institution Dashboard\'s guide button and the Sponsor Dashboard\'s follow a published page at institution-guide and at sponsor-guide',
    array(
		false !== strpos( $handbook_src, "const INSTITUTION_GUIDE_PATH = 'institution-guide';" ),
		false !== strpos( $handbook_src, "const SPONSOR_GUIDE_PATH = 'sponsor-guide';" ),
	),
    array( true, true ) );

$built_admin_md   = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'docs/administrators.md' );
$built_admin_html = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'docs/build/administrators.html' );
$republished      = 'Do not edit the guide pages by hand. Each release writes them again.';
$pages_section    = substr( $operations, (int) strpos( $operations, '### Pages the plugin owns' ), (int) strpos( $operations, '### Uninstall' ) - (int) strpos( $operations, '### Pages the plugin owns' ) );

ck( 'and the Administrator guide says, with the pages the plugin owns and in both built files, that each release writes the guide pages again',
	array( false !== strpos( $pages_section, $republished ), false !== strpos( $built_admin_md, $republished ), false !== strpos( $built_admin_html, $republished ) ),
	array( true, true, true ) );
// The paragraph labeled 1.98.0 went with the release history when the reference was rewritten (1.123.88):
// no paragraph is labeled with a release, and nothing says the button once opened the handbook.
ck( 'and no paragraph labeled with a release is left to make a reader think the button still opens the handbook',
	array( preg_match( '/\(1\.\d+\.\d+\)/', $operations ), false !== strpos( $operations, 'guide button pointed at it' ) ), array( 0, false ) );
// The sentence on a withdrawn request ran into the next one once; the rewrite (1.123.88) keeps neither.
ck( 'and the run-on sentence on a withdrawn request is not back', false !== strpos( $operations, 'when an Administrator took it back) Each decision' ), false );

echo "\n=== The plugin's description, its readme and its blocks use the same words ===\n";

// The description wp-admin's Plugins screen prints under the plugin's name, read from the main file's
// header, which the translation template carries too.
$main_file   = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' );
$description = preg_match( '/^ \* Description:\s*(.+)$/m', $main_file, $found ) ? trim( $found[1] ) : '';
$audiences   = 'Students, Mentors, Institutions, Sponsors and Administrators';

ck( 'the description the Plugins screen prints names the five audiences as the screens do, and says module nowhere',
    array( '' !== $description, false !== strpos( $description, $audiences ), modules_in( $description ) ),
    array( true, true, array() ) );

// The readme's short description, the line after its header that wordpress.org prints under the
// plugin's name, and everything the readme says before its changelog.
$short = preg_match( '/\A=== [^\n]* ===\n(?:[^\n]+\n)+\n([^\n]+)\n/', $readme, $found ) ? $found[1] : '';

ck( 'the readme\'s short description names the five audiences as the screens do, and nothing the readme says before its changelog says module',
    array( false !== strpos( $short, $audiences ), modules_in( $texts['readme.txt'] ) ),
    array( true, array() ) );

// The titles the two Report Cards' pages had before, which each dashboard renames on sight
// (`OLD_TITLES`), read from the two classes, so a title retired later is held here too.
$retired = array();

foreach ( array( 'class-wpcpm-students-dashboard.php', 'class-wpcpm-mentors-dashboard.php' ) as $dashboard ) {
	if ( preg_match( '/const OLD_TITLES = array\(([^)]*)\);/', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/' . $dashboard ), $list ) ) {
		preg_match_all( "/'([^']+)'/", $list[1], $titles );
		$retired = array_merge( $retired, $titles[1] );
	}
}

// The blocks that draw the two Report Cards: the title the inserter lists, the placeholder the editor
// shows in the block's place, and the version the editor script is fetched under, which is the asset
// file's (WordPress prefers it to block.json's), so an editor that has the old script cached is sent
// the new words.
$blocks = array();
$said   = $texts;

foreach ( array( 'student-dashboard', 'mentor-dashboard' ) as $block_dir ) {
	$block  = json_decode( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'blocks/' . $block_dir . '/block.json' ), true );
	$script = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'blocks/' . $block_dir . '/editor.js' );
	$asset  = include WPCPM_PLUGIN_DIR . 'blocks/' . $block_dir . '/editor.asset.php';

	preg_match( "/components\\.Placeholder,\\s*\\{ label: __\\( '([^']*)'/", $script, $placeholder );

	$blocks[ $block_dir ]           = array( $block['title'], isset( $placeholder[1] ) ? $placeholder[1] : null, $asset['version'] === $block['version'] );
	$said[ 'blocks/' . $block_dir ] = $block['title'] . "\n" . $block['description'] . "\n" . $script;
}

ck( 'the two blocks that draw the Report Cards are called by their pages\' names, in the inserter and in the editor\'s placeholder, and each editor script is fetched under its block\'s version',
    $blocks,
    array(
        'student-dashboard' => array( 'Student Report Card', 'Student Report Card', true ),
        'mentor-dashboard'  => array( 'Mentor Report Card', 'Mentor Report Card', true ),
    ) );

// Every block's title and description, the words the inserter prints, are held to the same rule: the
// Administrator Dashboard's block once told the inserter it "shows program managers every queue".
$block_words = array();

foreach ( glob( WPCPM_PLUGIN_DIR . 'blocks/*/block.json' ) as $block_file ) {
	$meta = json_decode( (string) file_get_contents( $block_file ), true );

	if ( ! is_array( $meta ) || array() !== program_managers_in( ( isset( $meta['title'] ) ? $meta['title'] : '' ) . "\n" . ( isset( $meta['description'] ) ? $meta['description'] : '' ) ) ) {
		$block_words[] = basename( dirname( $block_file ) );
	}
}

ck( 'and no block\'s title or description, the words the inserter prints, says program manager',
    $block_words, array() );

$still = array();

foreach ( $said as $where => $text ) {
	foreach ( $retired as $title ) {
		if ( preg_match( '/(?<![\w-])' . preg_quote( $title, '/' ) . '(?![\w-])/', $text ) ) {
			$still[ $where ][] = $title;
		}
	}
}

ck( 'and no guide section, nothing the readme says before its changelog, and neither block calls either page by a title it no longer has',
    array( count( $retired ) >= 4, $still ), array( true, array() ) );

echo "\n=== A menu path is written one way ===\n";

// Each step of a menu path follows "WPCredits Program" after ">", a plain character any encoding
// carries, in the plugin's strings, the guides and the readme before its changelog alike. The arrow
// stays in two of the readme's own lines, which are no menu path. A released changelog entry keeps
// the words of its day.
$separators = array();
$paths      = 0;

foreach ( array_merge( array_values( $texts ), $plugin_says ) as $text ) {
	if ( preg_match_all( '/WPCredits Program\s*(→|->|»|&gt;|>)\s*\S/u', $text, $found ) ) {
		$paths     += count( $found[1] );
		$separators = array_merge( $separators, $found[1] );
	}
}

$arrows = array();

foreach ( $texts as $file => $text ) {
	if ( 'readme.txt' !== $file && false !== strpos( $text, '→' ) ) {
		$arrows[] = $file;
	}
}

ck( 'every menu path the plugin\'s strings, the guides and the readme write steps from WPCredits Program with ">"',
    array( $paths > 10, array_values( array_unique( $separators ) ) ), array( true, array( '>' ) ) );

// And a path through WordPress's own Settings menu is written the same way: "Settings > Privacy", not
// with a comma.
$core_separators = array();

foreach ( array_merge( array_values( $texts ), $plugin_says ) as $text ) {
	if ( preg_match_all( '/\bSettings\s*(,|→|->|»|&gt;|>)\s*(?:General|Writing|Reading|Discussion|Media|Permalinks|Privacy)\b/u', $text, $found ) ) {
		$core_separators = array_merge( $core_separators, $found[1] );
	}
}

ck( 'and every path through WordPress\'s own Settings menu the plugin\'s strings, the guides and the readme write steps with ">" too',
    array_values( array_diff( $core_separators, array( '>' ) ) ), array() );
ck( 'no guide section and none of the plugin\'s strings holds the arrow',
    array( $arrows, array_values( array_filter( $plugin_says, function ( $string ) { return false !== strpos( $string, '→' ); } ) ) ),
    array( array(), array() ) );

echo "\n=== The Settings screen names the tools that keep their own settings ===\n";

// The Connection tab's first line names the tools that keep settings on their own screens, each a
// link to its Settings section there: the tools the registry holds that keep settings, every one.
$keeping_own = array();

foreach ( WPCPM_Tools::all() as $tool ) {
	if ( array() !== $tool->settings_keys() ) {
		$keeping_own[] = $tool->id();
	}
}

$named_there = defined( 'WPCPM_Settings_Screen::TOOLS_WITH_SETTINGS' ) ? WPCPM_Settings_Screen::TOOLS_WITH_SETTINGS : array();

sort( $keeping_own );
sort( $named_there );

ck( 'the tools the Connection tab names as keeping their settings on their own screens are the registry\'s tools that keep settings, all three of them',
    array( $named_there, count( $keeping_own ) ), array( $keeping_own, 3 ) );

echo "\n=== The Student Duplicate Finder is out of sight once the site keeps the students' and mentors' record ===\n";

/**
 * The reader of the setting and the list view the cards read once it is on, stood in for this section alone: every
 * check above ran without them, which is the plugin with the setting off. The switch is the one the shared stand-ins'
 * institutions index reads, `$GLOBALS['people_on_site']`.
 */
class WPCPM_People {
	public static function on_site() {
		return ! empty( $GLOBALS['people_on_site'] );
	}
}
class WPCPM_People_Views {
	public static function list_view() {
		return array( 'enrollments' => array(), 'mentors' => array() );
	}

	public static function account_keys_for( $user_id, $profiles = true ) {
		return array();
	}
}

/** The Administrator Dashboard's page, which the Overview's map asks for once the setting is on: this site has none. */
function get_permalink( $post = 0 ) {
	return ! empty( $GLOBALS['moved_page'] ) && (int) $post === (int) $GLOBALS['moved_page'] ? 'https://example.test/administrator-dashboard/' : false;
}

// What a press on a form of the finder's left, which the Tools screen reads while the finder is out of sight: nothing here
// (bin/test-duplicate-finder.php presses each one).
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-flash.php';

function get_user_meta( $id, $k, $single = false ) {
	return '';
}

$finder_slug = 'wpcpm-tool-duplicate-finder';
$tools_there = array();
$named_there = array();
$held_there  = array();

foreach ( array( 'off' => false, 'on' => true ) as $state => $on ) {
	$GLOBALS['people_on_site'] = $on;
	$GLOBALS['menu']           = array();
	$GLOBALS['submenu']        = array();

	( new WPCPM_Admin() )->register_menu();

	$pages     = array_column( $GLOBALS['submenu'], 2 );
	$tools_now = draw( 'render_tools' );
	$over_now  = draw( 'render_overview' );

	$tools_there[ $state ] = array(
		'menu'     => array_values( array_filter( $pages, static function ( $page ) { return 0 === strpos( $page, 'wpcpm-tool-' ); } ) ),
		'cards'    => array_keys( card_lines( $tools_now ) ),
		'overview' => array_keys( overview_lines( $over_now ) ),
	);
	// The finder's name and its address anywhere on the two screens, and whether the menu holds a page at its address,
	// beside an address no tool has.
	$named_there[ $state ] = array(
		false !== strpos( $tools_now . $over_now, 'Student Duplicate Finder' ),
		false !== strpos( $tools_now . $over_now, $finder_slug ),
		in_array( $finder_slug, $pages, true ),
		in_array( 'wpcpm-tool-nope', $pages, true ),
	);
	$held_there[ $state ]  = array( array_keys( WPCPM_Tools::all() ), WPCPM_Tools::get( 'duplicate-finder' ) instanceof WPCPM_Duplicate_Finder );
}

$GLOBALS['people_on_site'] = false;
$GLOBALS['menu']           = array();
$GLOBALS['submenu']        = array();
( new WPCPM_Admin() )->register_menu();

// Once the Institutions screen (1.123.139) and the Students screen (1.123.140) have moved to the Administrator Dashboard
// the menu has no line for them, and no other line moves. WordPress then has no page at its address, which `WPCPM_Admin_Redirects` answers.
if ( ! function_exists( 'get_post_status' ) ) { eval( 'function get_post_status( $id ) { return (int) $id === (int) ( $GLOBALS["moved_page"] ?? 0 ) ? "publish" : false; }' ); }
$moved_kept  = array( $GLOBALS['menu'], $GLOBALS['submenu'], $GLOBALS['opts'], $GLOBALS['people_on_site'] );
$moved_pages = static function () {
	$GLOBALS['submenu'] = array();
	( new WPCPM_Admin() )->register_menu();
	return array_column( $GLOBALS['submenu'], 2 );
};
// The Mentor Status Checker's line goes with the dashboard's page alone, whoever keeps the record; it is still booted.
$GLOBALS['people_on_site'] = false;
$checker_was               = $moved_pages();
$GLOBALS['moved_page']     = 77;
$GLOBALS['opts'][ WPCPM_Administrators_Dashboard::OPT_PAGE ] = 77;
$checker_now               = $moved_pages();
$checker_screens           = array( draw( 'render_tools' ), draw( 'render_overview' ), array_key_exists( 'mentor-status-checker', WPCPM_Tools::all() ) );
$GLOBALS['moved_page']     = 0;
unset( $GLOBALS['opts'][ WPCPM_Administrators_Dashboard::OPT_PAGE ] );
$GLOBALS['people_on_site'] = true;
$moved_was                 = $moved_pages();
$GLOBALS['moved_page']     = 77;
$GLOBALS['opts'][ WPCPM_Administrators_Dashboard::OPT_PAGE ]                 = 77;
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site']         = 1;
$moved_now = $moved_pages();
// The sponsors' screen follows its own record, not the students': with the move onto the site complete it goes too.
if ( ! class_exists( 'WPCPM_Sponsors_Migration' ) ) {
	class WPCPM_Sponsors_Migration { public static function report() { return array( 'complete' => ! empty( $GLOBALS['sponsors_here'] ) ); } }
}
$GLOBALS['sponsors_here'] = true;
$moved_sponsors           = $moved_pages();
$GLOBALS['sponsors_here'] = false;
$GLOBALS['moved_page'] = 0;
$moved_no_page = $moved_pages();
list( $GLOBALS['menu'], $GLOBALS['submenu'], $GLOBALS['opts'], $GLOBALS['people_on_site'] ) = $moved_kept;
$moved_three = array( 'wpcpm-institutions', 'wpcpm-students', 'wpcpm-mentors' );
$checker_page = 'wpcpm-tool-mentor-status-checker';
ck( 'the Mentor Status Checker\'s line is there while the dashboard has no page and is gone once it has one, no other line moving; the Tools screen and the Overview name it no more, and it stays registered', array( in_array( $checker_page, $checker_was, true ), $checker_now, array_map( static function ( $html ) { return false !== strpos( $html, 'Mentor Status Checker' ); }, array_slice( $checker_screens, 0, 2 ) ), $checker_screens[2] ), array( true, array_values( array_diff( $checker_was, array( $checker_page ) ) ), array( false, false ), true ) );
ck( 'the Sponsors screen\'s line stays while its record is not wholly on the site, and is gone once it is, no other line moving', array( in_array( 'wpcpm-sponsors', $moved_now, true ), $moved_sponsors ), array( true, array_values( array_diff( $moved_now, array( 'wpcpm-sponsors' ) ) ) ) );
ck( 'once the Institutions, the Students and the Mentors screens have moved their lines are gone, with the Mentor Status Checker\'s, and the others stay as they were; while the dashboard has no page all of them are there', array( array_values( array_diff( $moved_three, $moved_was ) ), $moved_now, $moved_no_page ), array( array(), array_values( array_diff( $moved_was, $moved_three, array( $checker_page ) ) ), $moved_was ) );

$six_tools  = array( 'wpcpm-tool-header-notices', 'wpcpm-tool-emails', 'wpcpm-tool-handbook', 'wpcpm-tool-mentor-status-checker', $finder_slug, 'wpcpm-tool-track-builder' );
$six_names  = array( 'Header notices', 'Emails', 'Need help?', 'Mentor Status Checker', 'Student Duplicate Finder', 'Track Builder' );
$five_tools = array_values( array_diff( $six_tools, array( $finder_slug ) ) );
$five_names = array_values( array_diff( $six_names, array( 'Student Duplicate Finder' ) ) );

ck( 'the menu, the Tools screen and the Overview\'s Tools card list the six tools until the site keeps the record, and the five others then, in the same order',
    $tools_there,
    array(
        'off' => array( 'menu' => $six_tools, 'cards' => $six_names, 'overview' => $six_names ),
        'on'  => array( 'menu' => $five_tools, 'cards' => $five_names, 'overview' => $five_names ),
    ) );
ck( 'then neither screen names the finder or holds its address, and the menu has no page at its address, as it has none at an address no tool has; before, both name it and the menu holds its page',
    $named_there,
    array( 'off' => array( true, true, true, false ), 'on' => array( false, false, false, false ) ) );
ck( 'the address the finder\'s presses go back to then is the Tools screen\'s, a page the menu holds, under Tools',
    array( WPCPM_Admin::tools_url(), array_values( array_filter( $GLOBALS['submenu'], static function ( $entry ) { return WPCPM_Admin::tools_url() === admin_url( 'admin.php?page=' . $entry[2] ); } ) )[0][0] ),
    array( 'https://example.test/wp-admin/admin.php?page=wpcpm-tools', 'Tools' ) );
ck( 'and the registry holds the finder in either state, so its boot, its schedules and its stored copies are as they were',
    $held_there,
    array(
        'off' => array( array( 'header-notices', 'emails', 'handbook', 'mentor-status-checker', 'duplicate-finder', 'track-builder' ), true ),
        'on'  => array( array( 'header-notices', 'emails', 'handbook', 'mentor-status-checker', 'duplicate-finder', 'track-builder' ), true ),
    ) );

/**
 * Two tools that count their boots: one listed, as every tool is unless it says otherwise, and one that says it is not.
 */
class WPCPM_Test_Listed_Tool extends WPCPM_Tool {
	public static $booted = array();
	public function id() { return 'probe-listed'; }
	public function label() { return 'Listed probe'; }
	public function description() { return 'A tool for the suite.'; }
	public function boot() { self::$booted[] = $this->id(); }
	public function render_admin_page() {}
}
class WPCPM_Test_Unlisted_Tool extends WPCPM_Test_Listed_Tool {
	public function id() { return 'probe-unlisted'; }
	public function label() { return 'Unlisted probe'; }
	public function listed() { return false; }
}

$GLOBALS['filters']['wpcpm_tools'] = function () {
	return array( new WPCPM_Test_Listed_Tool(), new WPCPM_Test_Unlisted_Tool() );
};
forget_tools();

$GLOBALS['menu']    = array();
$GLOBALS['submenu'] = array();
( new WPCPM_Admin() )->register_menu();
WPCPM_Tools::boot();

$probe_pages = array_values( array_filter( array_column( $GLOBALS['submenu'], 2 ), static function ( $page ) { return 0 === strpos( $page, 'wpcpm-tool-' ); } ) );
$probe_cards = array_keys( card_lines( draw( 'render_tools' ) ) );
$probe_rows  = array_keys( overview_lines( draw( 'render_overview' ) ) );
$probe_held  = array( array_keys( WPCPM_Tools::all() ), method_exists( 'WPCPM_Tools', 'listed' ) ? array_keys( WPCPM_Tools::listed() ) : 'no such method' );

// And with every tool the registry holds out of sight, the Tools screen and the Overview's card say what they say of an empty registry.
$GLOBALS['filters']['wpcpm_tools'] = function () {
	return array( new WPCPM_Test_Unlisted_Tool() );
};
forget_tools();

$none_listed = array(
	words_of( preg_match( '#<div class="wpcpm-card"><p>(.*?)</p></div>#s', draw( 'render_tools' ), $none ) ? $none[1] : '' ),
	words_of( preg_match( '#<div class="wpcpm-card"><h2>Tools</h2><p>(.*?)</p></div>#s', draw( 'render_overview' ), $none ) ? $none[1] : '' ),
);

unset( $GLOBALS['filters']['wpcpm_tools'] );
forget_tools();
$GLOBALS['menu']    = array();
$GLOBALS['submenu'] = array();
( new WPCPM_Admin() )->register_menu();

ck( 'a tool that says it is not listed is booted with the rest and held by the registry, and has no page in the menu, no card on the Tools screen and no row on the Overview',
    array( WPCPM_Test_Listed_Tool::$booted, $probe_held, $probe_pages, $probe_cards, $probe_rows ),
    array( array( 'probe-listed', 'probe-unlisted' ), array( array( 'probe-listed', 'probe-unlisted' ), array( 'probe-listed' ) ), array( 'wpcpm-tool-probe-listed' ), array( 'Listed probe' ), array( 'Listed probe' ) ) );
ck( 'with no tool listed, the Tools screen and the Overview\'s card say there are none, as with none registered',
    $none_listed,
    array( 'No tools are registered.', 'No tools are registered.' ) );

// Header notices is written on the Administrator Dashboard (`WPCPM_Notices_View`): its line, its card and its row go once the
// dashboard's page is there, no other tool's moves, and all three are back while the page is missing.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-notices-view.php';
$notices_lists = static function () {
	$GLOBALS['submenu'] = array();
	( new WPCPM_Admin() )->register_menu();
	return array(
		array_values( array_filter( array_column( $GLOBALS['submenu'], 2 ), static function ( $slug ) { return 0 === strpos( $slug, 'wpcpm-tool-' ); } ) ),
		array_keys( card_lines( draw( 'render_tools' ) ) ),
		array_keys( overview_lines( draw( 'render_overview' ) ) ),
	);
};
$notices_out = $notices_lists();
$GLOBALS['moved_page'] = 77;
$GLOBALS['opts'][ WPCPM_Administrators_Dashboard::OPT_PAGE ] = 77;
$notices_moved = $notices_lists();
$GLOBALS['moved_page'] = 0;
// The Mentor Status Checker's line goes with the same page.
$without = static function ( array $list, array $gone ) { return array_values( array_diff( $list, $gone ) ); };
ck( 'Header notices and the Mentor Status Checker leave the menu, the Tools screen and the Overview once the dashboard\'s page holds them, and no other tool does; while the page is missing both are in all three',
    array( $notices_out, $notices_moved, array_key_exists( 'header-notices', WPCPM_Tools::all() ) ),
    array( array( $six_tools, $six_names, $six_names ), array( $without( $six_tools, array( 'wpcpm-tool-header-notices', $checker_page ) ), $without( $six_names, array( 'Header notices', 'Mentor Status Checker' ) ), $without( $six_names, array( 'Header notices', 'Mentor Status Checker' ) ) ), true ) );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );

exit( $fail ? 1 : 0 );
