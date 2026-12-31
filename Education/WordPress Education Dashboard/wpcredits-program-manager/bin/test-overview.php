<?php
/**
 * The Overview, the page the WPCredits Program menu opens: what waits for a decision, when each
 * sync last ran and runs next, whether each tool can run, and the way to Settings.
 *
 * What each block pins, and why:
 *
 * - **Four cards, in the order a manager reads them**, Waiting for a decision, Syncs, Tools and
 *   Settings, under the heading the menu gives the page, and only for a manager.
 * - **The counts are the Administrator Dashboard's.** The cards class is the real one, its
 *   `collect()` and `counts()` reading stand-ins for the classes that own the data
 *   (bin/stubs/overview-reads.php, and the sponsors' reports below), so a number here is the
 *   attention strip's number there: the tiles with something in them, in the strip's order, and
 *   none at zero whatever the card is handed, each read as the strip reads it, its number and then
 *   its label, which says the second count of a tile that counts two, linking to where the queue
 *   is listed (`WPCPM_Overview::targets()`): a wp-admin screen for every tile, the sponsor
 *   posts among them, and for the syncs, which no one screen holds, the Syncs card on this page,
 *   whether or not the Administrator Dashboard's page is there. A tile added to the strip fails
 *   here once the busy world holds something for it, until it is given a place to link to, and a
 *   place no tile has fails until it goes. Each of the eleven tiles whose card on the
 *   Administrator Dashboard has a row action links where that action does, read out of the card
 *   the strip's tile opens, as the dashboard draws it; the syncs and the locked accounts, whose
 *   card has no row action, are left out.
 * - **Decisions have one home.** The card links to the Administrator Dashboard, or says its page
 *   is missing in the words the dashboard class keeps for it, which the Administrators screen
 *   prints too, and nothing on the screen posts anything.
 * - **Each sync's last and next run** in the site's date and time, as the Syncs and health card
 *   reads them, **each tool's readiness** as the Tools screen says it, and the connection in both
 *   of its states. The outcome figures' weekly read (1.122.24) is the Syncs card's fifth row, the
 *   real class reading the suite's options, its note on a line of its own under its last run.
 * - **Every printed value is escaped**: a translation, a number, a date and an address carrying a
 *   tag each arrive as text.
 *
 * Run from the plugin root:  php bin/test-overview.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'MONTH_IN_SECONDS', 2592000 );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://site.example/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', 'test' );

$GLOBALS['opts']    = array(); // Option => value.
$GLOBALS['posts']   = array(); // Post ID => WP_Post.
$GLOBALS['next']    = array(); // Cron hook => when it next runs.
$GLOBALS['l10n']    = array(); // Text => its translation.
$GLOBALS['hostile'] = false;   // Whether every translation, number, date and address carries a tag.
$GLOBALS['caps']    = true;    // Whether the person looking holds the program's capability.
$GLOBALS['tools']   = array(); // The tools the registry holds, by ID.

/* ---- WordPress, as far as the Overview reaches ------------------------------- */

class WP_Post {
	public $ID = 0, $post_title = '', $post_status = 'publish', $post_date_gmt = '';
}

function __( $text, $domain = null ) {
	$said = isset( $GLOBALS['l10n'][ $text ] ) ? $GLOBALS['l10n'][ $text ] : $text;

	return $GLOBALS['hostile'] ? $said . ' <x>' : $said;
}
function _n( $single, $plural, $number, $domain = null ) {
	return __( 1 === (int) $number ? $single : $plural );
}
// The plural with a context, which the cards' paired tiles ask for: chosen by the number as _n()
// chooses; the context only tells a translator which sense of the words is meant.
function _nx( $single, $plural, $number, $context, $domain = 'default' ) {
	return _n( $single, $plural, $number, $domain );
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false );
}
function esc_html__( $text, $domain = null ) {
	return esc_html( __( $text ) );
}
function esc_attr( $text ) {
	return esc_html( $text );
}
function esc_attr__( $text, $domain = null ) {
	return esc_attr( __( $text ) );
}
/**
 * Core's escaping for a URL on the page: what a URL cannot hold is dropped, `&` and `'` become
 * entities (bin/stubs/accounts-screen.php models it the same way).
 *
 * @param string $url URL.
 * @return string
 */
function esc_url( $url ) {
	$url = str_replace( ' ', '%20', ltrim( (string) $url ) );
	$url = preg_replace( '|[^a-z0-9-~+_.?#=!&;,/:%@$\|*\'()\[\]\\x80-\\xff]|i', '', $url );
	$url = str_replace( array( '&#038;', '&amp;' ), '&', $url );

	return str_replace( array( '&', "'" ), array( '&#038;', '&#039;' ), $url );
}
function admin_url( $path = '' ) {
	return 'https://site.example/wp-admin/' . $path . ( $GLOBALS['hostile'] ? '&x=<x>' : '' );
}
function add_query_arg( $key, $value, $url = null ) {
	if ( is_array( $key ) ) {
		foreach ( $key as $name => $one ) {
			$value = add_query_arg( $name, $one, $value );
		}
		return $value;
	}
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . $key . '=' . $value;
}
function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $key ] : $default;
}
function wp_timezone() {
	return new DateTimeZone( 'UTC' );
}
function wp_date( $format, $timestamp = null, $timezone = null ) {
	$at = new DateTimeImmutable( '@' . ( null === $timestamp ? time() : (int) $timestamp ) );

	return $at->setTimezone( wp_timezone() )->format( $format );
}
function wp_next_scheduled( $hook ) {
	return isset( $GLOBALS['next'][ $hook ] ) ? $GLOBALS['next'][ $hook ] : false;
}
function number_format_i18n( $number, $decimals = 0 ) {
	return (string) $number . ( $GLOBALS['hostile'] ? ' <x>' : '' );
}
function get_post( $id ) {
	return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null;
}
function get_post_time( $format = 'U', $gmt = false, $post = null, $translate = false ) {
	return $post instanceof WP_Post ? (int) strtotime( $post->post_date_gmt . ' UTC' ) : 0;
}
function get_post_meta( $id, $key = '', $single = false ) {
	return '';
}
function get_post_status( $id ) {
	$post = get_post( $id );

	return $post instanceof WP_Post ? $post->post_status : false;
}
function get_permalink( $id = 0 ) {
	$post = get_post( $id );

	return $post instanceof WP_Post ? 'https://site.example/administrator-dashboard/' . ( $GLOBALS['hostile'] ? '?x=<x>' : '' ) : false;
}
function add_action() {}
function add_filter() {}
function apply_filters( $tag, $value ) {
	return $value;
}
function wp_die( $message = '', $title = '', $args = array() ) {
	throw new Exception( 'wp_die: ' . $message );
}
require_once __DIR__ . '/stubs/caps.php';
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }

/* ---- the program, as the Overview reads it ----------------------------------- */

// Every class the cards read, answering from $GLOBALS['overview_reads'], but the sponsors' reports,
// stood in below.
require_once __DIR__ . '/stubs/overview-reads.php';

/** The Institutions module's open states, as the module lists them, which the applications' total is counted over. */
class WPCPM_Institutions {
	public static function open_states() {
		return array( WPCPM_Institution_Application::STATE_NEW, WPCPM_Institution_Application::STATE_HELD, WPCPM_Institution_Application::STATE_INFO );
	}
	public static function look_alikes( array $posts ) {
		return array();
	}
}

/**
 * The tool registry: whichever tools a check puts in it, every one of them in sight. The Overview draws the tools the
 * registry lists (`WPCPM_Tools::listed()`); bin/test-admin-menu.php holds a tool out of sight, on the real registry.
 */
class WPCPM_Tools {
	public static function all() {
		return $GLOBALS['tools'];
	}

	public static function listed() {
		return $GLOBALS['tools'];
	}
}

/*
 * The sponsors' annual reports, the store and its screen, which this suite alone stands in, from
 * the same world (`sponsor_drafts` and `sponsor_due`): bin/test-admin-menu.php loads the real Sponsors
 * module beside the shared stand-ins, and the module, wherever the two classes exist, calls members
 * of both that these do not have (bin/stubs/overview-reads.php says so too).
 */

/**
 * The sponsors' annual reports, through the report's store: the drafts, each read back with its
 * sponsor and its term's last day and no final stamp, and the terms owed a report. No report is
 * marked final: those are a record, which the tile does not count.
 */
class WPCPM_Sponsor_Report {
	/** The drafts the suite seeded, as posts. */
	public static function queue() {
		$drafts = array();

		foreach ( array_keys( (array) wpcpm_overview_holds( 'sponsor_drafts', array() ) ) as $post_id ) {
			$post = get_post( $post_id );

			if ( $post instanceof WP_Post ) {
				$drafts[] = $post;
			}
		}

		return $drafts;
	}

	public static function due( $today = '' ) {
		return (array) wpcpm_overview_holds( 'sponsor_due', array() );
	}

	public static function final_since( $timestamp ) {
		return array();
	}

	/** A draft carries no stamp. */
	public static function final_at( WP_Post $post ) {
		return array();
	}

	public static function sponsor_of( WP_Post $post ) {
		return self::fact( $post, 'sponsor' );
	}

	public static function until_of( WP_Post $post ) {
		return self::fact( $post, 'until' );
	}

	/**
	 * One fact the world holds of a draft, or '' for a fact it leaves out.
	 *
	 * @param WP_Post $post The draft.
	 * @param string  $key  `sponsor` or `until`.
	 * @return string
	 */
	private static function fact( WP_Post $post, $key ) {
		$drafts = (array) wpcpm_overview_holds( 'sponsor_drafts', array() );

		return isset( $drafts[ $post->ID ][ $key ] ) ? (string) $drafts[ $post->ID ][ $key ] : '';
	}
}

/** The Sponsors screen's reports: the address that opens a report's editor, as the real one builds it. */
class WPCPM_Sponsor_Report_Screen {
	public static function editor_url( $post_id ) {
		return admin_url( 'admin.php?page=wpcpm-sponsors&tab=reports&wpcpm_sreport=' . (int) $post_id );
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin-redirects.php';
/** The schools' own page, as far as `WPCPM_Admin_Redirects::institutions_moved()` asks: published. */
class WPCPM_Institutions_Dashboard { public static function page_url() { return 'https://example.test/institution-dashboard/'; } }
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once __DIR__ . '/stubs/guide-jobs.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cohort.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php';
// The dashboards' card shell, which draws the Administrator Dashboard's cards whose row actions a
// check reads.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-card.php';
// The shared parts, which the Administrator Dashboard's cards are drawn on alone since their old branches left
// (Task 18b), with what they ask of WordPress.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
if ( ! function_exists( 'is_admin' ) ) {
	function is_admin() { return false; }
}
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-settings-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-outcome-figures.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-tool.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-presence.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-administrators-cards.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-administrators-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin.php';
// The Sponsors screen's class, which the cards count the sponsor posts and agreements to and print
// those counts through, with what declaring it needs, as the plugin's loader requires them.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-module.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sync-module.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/trait-wpcpm-accounts-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors.php';

// Required when it is there, so a check against a screen that is missing fails as a check rather
// than ending the run.
if ( is_file( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-overview.php' ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-overview.php';
}

/**
 * A tool as the registry hands it over, saying whatever a check needs it to: whether it can run,
 * and its status line.
 */
class Overview_Probe_Tool extends WPCPM_Tool {
	private $slug, $name, $ready, $line;

	public function __construct( $slug, $name, $ready, $line ) {
		$this->slug  = $slug;
		$this->name  = $name;
		$this->ready = $ready;
		$this->line  = $line;
	}
	public function id() { return $this->slug; }
	public function label() { return $this->name; }
	public function description() { return 'A tool a check describes.'; }
	public function is_ready() { return $this->ready; }
	public function status_line() { return $this->line; }
	public function render_admin_page() {}
}

$fail  = 0;
$total = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $total;
	$total++;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		echo '       expected: ' . var_export( $expected, true ) . "\n";
		echo '       actual:   ' . var_export( $actual, true ) . "\n";
	}
}

/**
 * What a step returned, or what it threw when the code it reaches is not there.
 *
 * @param callable $step The step.
 * @return mixed
 */
function attempt( callable $step ) {
	try {
		return $step();
	} catch ( Throwable $thrown ) {
		return 'threw ' . get_class( $thrown ) . ': ' . $thrown->getMessage();
	}
}

/**
 * What a step printed, and what it threw, if it threw.
 *
 * @param callable $step The step.
 * @return array{html: string, threw: string}
 */
function capture( callable $step ) {
	ob_start();
	$threw = '';

	try {
		$step();
	} catch ( Throwable $thrown ) {
		$threw = get_class( $thrown ) . ': ' . $thrown->getMessage();
	}

	return array(
		'html'  => (string) ob_get_clean(),
		'threw' => $threw,
	);
}

/**
 * The Overview, as a manager opening it sees it, while the program holds what a check says.
 *
 * @param array $world What the program holds (bin/stubs/overview-reads.php).
 * @return string The screen's markup, or what drawing it threw.
 */
function draw( array $world = array() ) {
	$GLOBALS['overview_reads'] = $world;
	$drawn                     = capture(
		static function () {
			WPCPM_Overview::render();
		}
	);

	return '' === $drawn['threw'] ? $drawn['html'] : 'threw ' . $drawn['threw'];
}

/**
 * The words some markup says, as a person reads them: each tag a space, the entities decoded, a run
 * of spaces one.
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
 * The cards the screen draws, in order: each one's heading => what the card holds under it, whether
 * or not the card carries an id.
 *
 * @param string $html The screen.
 * @return array<string, string>
 */
function cards_of( $html ) {
	preg_match_all( '#<div class="wpcpm-card"(?: id="[^"]*")?><h2>(.*?)</h2>(.*?)</div>#s', (string) $html, $found, PREG_SET_ORDER );

	$cards = array();

	foreach ( $found as $card ) {
		$cards[ words_of( $card[1] ) ] = $card[2];
	}

	return $cards;
}

/**
 * One card's markup, by its heading, or '' when the screen has no such card.
 *
 * @param string $html    The screen.
 * @param string $heading The card's heading.
 * @return string
 */
function card( $html, $heading ) {
	$cards = cards_of( $html );

	return isset( $cards[ $heading ] ) ? $cards[ $heading ] : '';
}

/**
 * The waiting list's links, in order, each in the order it reads: where it goes, the count in front,
 * and the label after it.
 *
 * @param string $card The Waiting for a decision card.
 * @return array[]
 */
function waiting_of( $card ) {
	preg_match_all( '#<li><a href="([^"]*)"><span class="count">(.*?)</span> <span class="wpcpm-waiting__label">(.*?)</span></a></li>#s', (string) $card, $found, PREG_SET_ORDER );

	$links = array();

	foreach ( $found as $link ) {
		$links[] = array( $link[1], words_of( $link[2] ), words_of( $link[3] ) );
	}

	return $links;
}

/**
 * Every chip on the waiting list, in order, whether it links anywhere or not, each in the order it
 * reads: where it goes, or '' for a chip without a link, the count in front, and the label after it.
 *
 * @param string $card The Waiting for a decision card.
 * @return array[]
 */
function chips_of( $card ) {
	preg_match_all( '#<li>(?:<a href="([^"]*)">)?<span class="count">(.*?)</span> <span class="wpcpm-waiting__label">(.*?)</span>(?:</a>)?</li>#s', (string) $card, $found, PREG_SET_ORDER );

	$chips = array();

	foreach ( $found as $chip ) {
		$chips[] = array( $chip[1], words_of( $chip[2] ), words_of( $chip[3] ) );
	}

	return $chips;
}

/**
 * What each chip on the waiting list says, in order, as a person reads it, whatever its markup.
 *
 * @param string $card The Waiting for a decision card.
 * @return string[]
 */
function chip_words( $card ) {
	preg_match_all( '#<li>(.*?)</li>#s', (string) $card, $found );

	return array_map( 'words_of', $found[1] );
}

/**
 * The rows of a card's table, each row's header cell linked: its words, where it links, and the
 * words of each other cell; with the warning a cell's words are flagged, when a check asks.
 *
 * @param string $card The card.
 * @return array[] Each: the name, the address, then one entry per cell, the cell's words, or for
 *                 a cell that is nothing but a warning, `warning: ` and its words.
 */
function rows_of( $card ) {
	// A row's name is a link to its screen, or its name alone when it names no screen: the address is then empty.
	preg_match_all( '#<tr><th scope="row">(?:<a href="([^"]*)">)?(.*?)(?:</a>)?</th>((?:<td>.*?</td>)+)</tr>#s', (string) $card, $found, PREG_SET_ORDER );

	$rows = array();

	foreach ( $found as $row ) {
		preg_match_all( '#<td>(.*?)</td>#s', $row[3], $cells );

		$said = array( words_of( $row[2] ), $row[1] );

		foreach ( $cells[1] as $cell ) {
			$said[] = ( 1 === preg_match( '#^<span class="wpcpm-warning">[^<]*</span>$#', $cell ) ? 'warning: ' : '' ) . words_of( $cell );
		}

		$rows[] = $said;
	}

	return $rows;
}

/**
 * A table's column headings.
 *
 * @param string $card The card.
 * @return string[]
 */
function columns_of( $card ) {
	preg_match_all( '#<th scope="col">(.*?)</th>#s', (string) $card, $found );

	return array_map( 'words_of', $found[1] );
}

/**
 * The tiles `counts()` gives, as the Administrator Dashboard's old strip drew them (it left in Task 18b): each one's
 * number, or the words it carries for its number (`shown`), and its label.
 *
 * @param array $counts What `counts()` returned.
 * @return array[]
 */
function count_tiles( array $counts ) {
	$tiles = array();

	foreach ( $counts as $tile ) {
		$tiles[] = array( words_of( esc_html( isset( $tile['shown'] ) ? (string) $tile['shown'] : number_format_i18n( (int) $tile['n'] ) ) ), words_of( esc_html( (string) $tile['label'] ) ) );
	}

	return $tiles;
}

/**
 * The counts the Administrator Dashboard's strip reads, while the program holds what a check says.
 *
 * @param array $world What the program holds.
 * @return array
 */
function counts_for( array $world ) {
	$GLOBALS['overview_reads'] = $world;

	return WPCPM_Administrators_Cards::counts( WPCPM_Administrators_Cards::collect() );
}

/**
 * The address a tile's count links to, as the screen prints it.
 *
 * @param string $key The tile's key.
 * @return string
 */
function target_of( $key ) {
	$targets = attempt(
		static function () {
			return WPCPM_Overview::targets();
		}
	);

	return is_array( $targets ) && isset( $targets[ $key ] ) ? esc_url( $targets[ $key ] ) : '(no target)';
}

/**
 * A card of the Administrator Dashboard, read out of the card as its own renderer draws it on the
 * dashboard's surface: the id its section carries, the first thing drawn, which the strip's tile for
 * the card links to, and the address its way out carries: the foot inside its body, the last thing in the
 * body (nothing is printed after the fold since task V1, ruling 2).
 *
 * @param callable $draw What draws the card.
 * @return string[] The id as printed, or '(no id)', then the address as printed, or '(no action)'
 *                  for a card without one; or, in both places, what drawing it threw.
 */
function card_drawn( callable $draw ) {
	WPCPM_UI::set_live( array( 'administrator' ) );
	WPCPM_UI::enter( 'administrator' );
	$drawn = capture( $draw );
	WPCPM_UI::leave();
	WPCPM_UI::set_live( null );

	if ( '' !== $drawn['threw'] ) {
		return array( 'threw ' . $drawn['threw'], 'threw ' . $drawn['threw'] );
	}

	return array(
		1 === preg_match( '#^<section class="wpcpm-administrator__card wpcpm-ui-fold-card" id="([^"]*)">#', $drawn['html'], $id ) ? $id[1] : '(no id)',
		1 === preg_match( '#<p class="wpcpm-ui-fold__foot"><a href="([^"]*)">(?:(?!</a>).)*</a></p></div></details>(?:<p class="wpcpm-ui-fold__help">.*?</p>)?</section>$#s', $drawn['html'], $action ) ? $action[1] : '(no action)',
	);
}

function has( $haystack, $needle ) {
	return false !== strpos( (string) $haystack, (string) $needle );
}

/* ---- the fixtures ------------------------------------------------------------- */

$GLOBALS['opts']['date_format'] = 'j F Y';
$GLOBALS['opts']['time_format'] = 'H:i';

// Every sync finished a run an hour ago, inside the six hours the Syncs and health card allows, so no
// sync needs a look until a world says one failed, and a world that holds nothing has nothing
// waiting. The Syncs block below puts in place the runs its rows read.
foreach ( array( WPCPM_Students_Sync::OPT_LAST, WPCPM_Mentors_Sync::OPT_LAST, WPCPM_Institutions_Sync::OPT_LAST ) as $last_run ) {
	$GLOBALS['opts'][ $last_run ] = time() - HOUR_IN_SECONDS;
}

// The Administrator Dashboard's page, published: the page the decisions are made on, and the one
// place the sponsor posts waiting are listed, so the map is read with it there. A check that needs
// the page missing trashes it and puts it back.
$GLOBALS['opts'][ WPCPM_Administrators_Dashboard::OPT_PAGE ] = 42;
$page_post                                                  = new WP_Post();
$page_post->ID                                              = 42;
$GLOBALS['posts'][42]                                       = $page_post;

// Two agreements waiting for review, one of them well past the three days a review is given.
foreach ( array( 601 => gmdate( 'Y-m-d H:i:s', time() - 10 * DAY_IN_SECONDS ), 602 => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) as $post_id => $sent ) {
	$post                = new WP_Post();
	$post->ID            = $post_id;
	$post->post_status   = 'private';
	$post->post_date_gmt = $sent;

	$GLOBALS['posts'][ $post_id ] = $post;
}

// A sponsor's report drafted and not finished yet.
$report_draft              = new WP_Post();
$report_draft->ID          = 961;
$report_draft->post_status = 'private';
$GLOBALS['posts'][961]     = $report_draft;

// The Student Duplicate Finder's last scan, twelve duplicated students in it.
$scan = array(
	'v'      => 1,
	'read'   => 1757000000,
	'counts' => array(
		'addresses' => 12,
		'ready'     => 3,
		'decide'    => 9,
	),
);

// Three queues with something in them, one on each kind of screen: the institutions', the
// sponsors' and a tool's. The strip's order is not the alphabet's, which would put the duplicated
// students second.
$three = array(
	'applications'  => 2,
	'sponsor_posts' => array( array( 'id' => 905 ) ),
	'duplicates'    => $scan,
);

// Every tile with something in it: every queue, the Events card in use with an event waiting, a
// sponsor's report drafted and a term owed one, and a sync whose last run failed. It has to hold
// something for every tile `counts()` can build: `counts()` drops a tile at zero, so the checks of
// the map below see only the tiles this world feeds, and a tile the strip gains is checked once it
// is fed here.
$busy = array(
	'applications'         => 3,
	'agreements'           => array( 601, 602 ),
	'drafts'               => array( array( 'post_id' => 701 ) ),
	'due'                  => array( array( 'institution' => 'recINSTB000000002', 'cohort' => '2026-H1' ) ),
	'requests'             => array(
		801 => array(
			'id'          => 801,
			'institution' => 'recINSTB000000002',
			'overdue'     => true,
		),
		802 => array(
			'id'          => 802,
			'institution' => 'recINSTB000000002',
			'overdue'     => false,
		),
	),
	'locked'               => array( 21 ),
	'sponsor_posts'        => array( array( 'id' => 905 ) ),
	'sponsor_offers'       => array( array( 'id' => 931 ) ),
	'sponsor_agreements'   => array(
		913 => array(
			'post_id' => 913,
			'state'   => 'submitted',
		),
	),
	'sponsor_applications' => array( array( 'id' => 950 ) ),
	'events_shown'         => true,
	'sponsor_events'       => array( array( 'id' => 971 ) ),
	'sponsor_drafts'       => array(
		961 => array(
			'sponsor' => 'recSPN00000000002',
			'until'   => '2026-06-30',
		),
	),
	'sponsor_due'          => array(
		array(
			'sponsor' => 'recSPN00000000003',
			'name'    => 'Example Sponsor',
			'until'   => '2026-08-31',
		),
	),
	'progress'             => array(
		'mentors' => array(
			'running' => false,
			'phase'   => '',
			'label'   => '',
			'error'   => 'The last run stopped before it finished.',
		),
	),
	'mentor_applications'  => 2,
	// A student waiting to graduate (1.123.93), on no institution's roster.
	'unlinked'             => array(
		'recS0000000000090' => array(
			'record_id' => 'recS0000000000090',
			'name'      => 'Pending Student',
			'status'    => 'Pending graduation',
		),
	),
	'offers'               => array(
		941 => array(
			'id'      => 941,
			'title'   => 'Pro license',
			'sponsor' => 'recSPN00000000001',
			'kind'    => 'codes',
			'state'   => 'live',
			'low'     => 10,
			'expires' => '',
		),
	),
	'codes'                => array(
		941 => array(
			'available' => 3,
			'claimed'   => 7,
			'void'      => 0,
			'total'     => 10,
		),
	),
	'duplicates'           => $scan,
);

// A tool with nothing to report, one that reports, and one that cannot run.
$probes = array(
	'quiet'    => new Overview_Probe_Tool( 'quiet', 'Quiet tool', true, '' ),
	'counting' => new Overview_Probe_Tool( 'counting', 'Counting tool', true, '3 things counted.' ),
	'blocked'  => new Overview_Probe_Tool( 'blocked', 'Blocked tool', false, 'Airtable is not connected yet, so this tool cannot run.' ),
);

$GLOBALS['tools'] = $probes;

/* ---- the screen ----------------------------------------------------------------- */

echo "=== The screen ===\n";

$html = draw( $three );

preg_match_all( '#<h1>(.*?)</h1>#s', $html, $h1 );
preg_match_all( '#<p class="wpcpm-lede">(.*?)</p>#s', $html, $ledes );

ck( 'the heading is the page\'s name, as the menu titles it, and one sentence says what the screen holds',
	array( array_map( 'words_of', $h1[1] ), array_map( 'words_of', $ledes[1] ) ),
	array( array( 'Overview' ), array( 'What waits for a decision, when each sync last ran and runs next, whether each tool can run, and the way to Settings.' ) ) );

ck( 'then four cards, in the order a manager reads them: what waits, the syncs, the tools and the way to Settings',
	array_keys( cards_of( $html ) ),
	array( 'Waiting for a decision', 'Syncs', 'Tools', 'Settings' ) );

// The menu's callback: the capability first, and the screen after it.
$GLOBALS['caps'] = false;
$refused         = capture(
	static function () {
		( new WPCPM_Admin() )->render_overview();
	}
);

$GLOBALS['caps']           = true;
$GLOBALS['overview_reads'] = $three;
$through_menu              = capture(
	static function () {
		( new WPCPM_Admin() )->render_overview();
	}
);

ck( 'the menu\'s entry draws this screen for a manager, and for anybody else refuses before drawing anything',
	array( $through_menu['html'], $through_menu['threw'], $refused['html'], $refused['threw'] ),
	array( $html, '', '', 'Exception: wp_die: You do not have permission to manage the program.' ) );

echo "\n=== Waiting for a decision ===\n";

$counts  = counts_for( $three );
$waiting = card( draw( $three ), 'Waiting for a decision' );

ck( 'three queues with something in them are three links, in the strip\'s order, each its number and then the strip\'s label, to the screen that holds the queue',
	waiting_of( $waiting ),
	array(
		array( target_of( 'applications' ), '2', $counts['applications']['label'] ),
		array( target_of( 'sponsor_posts' ), '1', $counts['sponsor_posts']['label'] ),
		array( target_of( 'duplicates' ), '12', $counts['duplicates']['label'] ),
	) );

// The strip draws no tile at zero, so `counts()` returns none, and a queue with nothing in it has
// nothing to print here.
ck( 'and a queue with nothing in it has no chip: the strip counts the three queues that hold something and no other, and the list holds their three chips and nothing else',
	array( array_keys( $counts ), substr_count( $waiting, '<li>' ), count( chips_of( $waiting ) ) ),
	array( array( 'applications', 'sponsor_posts', 'duplicates' ), 3, 3 ) );

// The card keeps that rule itself as well, whatever it is handed. `counts()` hands it no tile at
// zero, so the card is handed one directly, alone and beside a tile above zero.
$at_zero     = array(
	'label' => 'Institution applications waiting',
	'n'     => 0,
	'card'  => 'applications',
);
$zero_alone  = capture(
	static function () use ( $at_zero ) {
		WPCPM_Overview::render_waiting( array( 'applications' => $at_zero ) );
	}
);
$zero_beside = capture(
	static function () use ( $at_zero ) {
		WPCPM_Overview::render_waiting(
			array(
				'applications' => $at_zero,
				'locked'       => array(
					'label' => 'Locked accounts',
					'n'     => 1,
					'card'  => 'health',
				),
			)
		);
	}
);

ck( 'and a tile at zero handed to the card has no chip either: alone, the card says nothing is waiting and lists nothing; beside a tile above zero, the list holds that tile\'s chip alone',
	array(
		$zero_alone['threw'],
		1 === preg_match( '#^<div class="wpcpm-card"><h2>Waiting for a decision</h2><p>Nothing is waiting for an Administrator right now\.</p>#', $zero_alone['html'] ),
		has( $zero_alone['html'], '<ul' ),
		$zero_beside['threw'],
		chips_of( $zero_beside['html'] ),
	),
	array( '', true, false, '', array( array( target_of( 'locked' ), '1', 'Locked accounts' ) ) ) );

$busy_counts = counts_for( $busy );
$busy_html   = draw( $busy );
$busy_links  = waiting_of( card( $busy_html, 'Waiting for a decision' ) );

ck( 'with every queue waiting, the list is the Administrator Dashboard\'s count of tiles, tile for tile: the same numbers, the same labels, the same order',
	array( count( $busy_links ), array_map( static function ( $link ) { return array( $link[1], $link[2] ); }, $busy_links ) ),
	// Sixteen since 1.123.93: the students waiting to graduate.
	array( 16, count_tiles( $busy_counts ) ) );

// The students waiting to graduate (1.123.93): their chip, right after the requests from institutions, counts them and
// opens the Students screen filtered by their status, as their card on the Administrator Dashboard does.
ck( 'the students waiting to graduate are a chip of their own, after the requests from institutions: one waits, and it opens the Students screen filtered by Pending graduation',
	array_values( array_filter( $busy_links, static function ( $link ) { return 'Students waiting to graduate' === $link[2]; } ) ),
	array( array( 'https://site.example/wp-admin/admin.php?page=wpcpm-students&#038;wpcpm_student_status=Pending%20graduation', '1', 'Students waiting to graduate' ) ) );

// A tile that counts two carries the first as its number and says the second in its label, so its
// chip says both only with the number in front, as the strip's tile reads.
$busy_read = chip_words( card( $busy_html, 'Waiting for a decision' ) );

ck( 'a tile that counts two reads as the strip reads it, both counts on the chip: its number, then the label that says the second',
	count( $busy_read ) === count( $busy_counts ) ? array_intersect_key( array_combine( array_keys( $busy_counts ), $busy_read ), array_flip( array( 'agreements', 'reports', 'requests' ) ) ) : $busy_read,
	array(
		'agreements' => '2 Collaboration Agreements to review, 1 overdue',
		'reports'    => '1 Semester reports to review, 1 due for drafting',
		'requests'   => '2 Requests from institutions open, 1 overdue',
	) );

$busy_targets = array();

foreach ( array_keys( $busy_counts ) as $key ) {
	$busy_targets[] = target_of( $key );
}

ck( 'and each tile links to its own screen',
	array_column( $busy_links, 0 ),
	$busy_targets );

// The sponsor posts waiting are listed on the Sponsors screen's Waiting for review tab, in a card
// of their own beside the applications and the signed agreements, so their count opens that card
// there, as the other two sponsor queues open theirs.
ck( 'and the sponsor posts open the Sponsors screen at their card on Waiting for review',
	array_values(
		array_filter(
			$busy_links,
			static function ( $link ) use ( $busy_counts ) {
				return $link[2] === $busy_counts['sponsor_posts']['label'];
			}
		)
	),
	array( array( esc_url( 'https://site.example/wp-admin/admin.php?page=wpcpm-sponsors&tab=queue#wpcpm-sponsor-posts' ), '1', 'Sponsor posts to review' ) ) );

// A sponsor queue counts everything waiting, and not the oldest fifty the Administrator Dashboard's
// card lists: the applications in full, as the Sponsors screen's applications card counts them, and
// the posts and the agreements up to that screen's ceiling, past which each reads as the screen's own
// printer prints it, the ceiling with a plus sign. The agreements and the applications hold as many
// as the posts unless a check gives them sizes of their own.
$sponsor_chips  = static function ( $posts, $agreements = null, $applications = null ) {
	$agreements   = null === $agreements ? $posts : $agreements;
	$applications = null === $applications ? $posts : $applications;
	$world        = array(
		'sponsor_posts'        => array_fill( 0, $posts, array( 'id' => 905 ) ),
		'sponsor_agreements'   => array_fill_keys( range( 3001, 3000 + $agreements ), array( 'post_id' => 3001, 'state' => 'submitted' ) ),
		'sponsor_applications' => array_fill( 0, $applications, array( 'id' => 950 ) ),
	);

	return chips_of( card( draw( $world ), 'Waiting for a decision' ) );
};
// The three sponsor chips as the list reads them, in the strip's order, the applications first: where
// each goes, its count in front, then the strip's name for its queue.
$sponsor_queues = static function ( $posts, $agreements, $applications ) {
	return array(
		array( target_of( 'sponsor_applications' ), $applications, 'Sponsor applications waiting' ),
		array( target_of( 'sponsor_posts' ), $posts, 'Sponsor posts to review' ),
		array( target_of( 'sponsor_agreements' ), $agreements, 'Sponsor Collaboration Agreements to review' ),
	);
};

ck( 'a sponsor queue longer than the dashboard\'s card lists counts every one waiting, and past the Sponsors screen\'s ceiling the posts and the agreements read the ceiling with a plus sign and the applications their number',
	array( $sponsor_chips( WPCPM_Administrators_Cards::LIMIT + 7 ), $sponsor_chips( WPCPM_Sponsors::COUNT_MAX + 50 ) ),
	array(
		$sponsor_queues( (string) ( WPCPM_Administrators_Cards::LIMIT + 7 ), (string) ( WPCPM_Administrators_Cards::LIMIT + 7 ), (string) ( WPCPM_Administrators_Cards::LIMIT + 7 ) ),
		$sponsor_queues( WPCPM_Sponsors::COUNT_MAX . '+', WPCPM_Sponsors::COUNT_MAX . '+', (string) ( WPCPM_Sponsors::COUNT_MAX + 50 ) ),
	) );

// Three sizes at once, so a count wired to another queue's chip cannot pass.
ck( 'with the three queues of three sizes, each chip counts its own queue',
	$sponsor_chips( WPCPM_Administrators_Cards::LIMIT + 7, WPCPM_Administrators_Cards::LIMIT + 1, 3 ),
	$sponsor_queues( (string) ( WPCPM_Administrators_Cards::LIMIT + 7 ), (string) ( WPCPM_Administrators_Cards::LIMIT + 1 ), '3' ) );

// The map is the class's, read as the class holds it: a place for each tile the strip can draw,
// keyed in the order `counts()` builds the tiles, which is the order the strip draws them in.
$targets = attempt(
	static function () {
		return WPCPM_Overview::targets();
	}
);
$tiles   = array( 'applications', 'agreements', 'reports', 'requests', 'graduation', 'mentor_applications', 'sponsor_applications', 'sponsor_posts', 'sponsor_offers', 'sponsor_events', 'sponsor_agreements', 'sponsor_reports', 'offers_low', 'duplicates', 'syncs', 'locked' );

ck( 'the map places the sixteen tiles the strip can draw, in the strip\'s order, and nothing else',
	is_array( $targets ) ? array_keys( $targets ) : $targets,
	$tiles );

// With every tile above zero the strip draws them all. `counts()` drops a tile at zero, so a tile the
// strip gains without a place here fails this check once the busy world holds something for it, until
// it is given one; a place left for a tile the strip lost fails it until it goes, whatever the busy
// world holds.
ck( 'every tile the strip counts has a place to link to, and every place on the map is a tile\'s: with every tile above zero, the strip\'s keys are the map\'s, in the same order',
	array_keys( $busy_counts ),
	is_array( $targets ) ? array_keys( $targets ) : $targets );

ck( 'today the institutions\' queues open the Institutions screen at the tab for each, the decisions on Waiting for review, the semester reports on Semester reports and the locked accounts on Accounts; the mentor applications the Mentors screen at Waiting for review; the sponsors\' the Sponsors screen at the tab for each, the applications, the posts and the signed agreements on Waiting for review, each at its own card there, the events on that tab at the id the Administrator Dashboard\'s Events card links to, the reports on Reports and the offers running low on Offers and codes; the duplicated students the Student Duplicate Finder; and the syncs this page\'s own Syncs card',
	$targets,
	array(
		'applications'         => 'https://site.example/wp-admin/admin.php?page=wpcpm-institutions&tab=queue',
		'agreements'           => 'https://site.example/wp-admin/admin.php?page=wpcpm-institutions&tab=queue',
		'reports'              => 'https://site.example/wp-admin/admin.php?page=wpcpm-institutions&tab=reports',
		'requests'             => 'https://site.example/wp-admin/admin.php?page=wpcpm-institutions&tab=queue',
		'graduation'           => 'https://site.example/wp-admin/admin.php?page=wpcpm-students&wpcpm_student_status=Pending%20graduation',
		'mentor_applications'  => 'https://site.example/wp-admin/admin.php?page=wpcpm-mentors&tab=queue',
		'sponsor_applications' => 'https://site.example/wp-admin/admin.php?page=wpcpm-sponsors&tab=queue#wpcpm-sponsor-applications',
		'sponsor_posts'        => 'https://site.example/wp-admin/admin.php?page=wpcpm-sponsors&tab=queue#wpcpm-sponsor-posts',
		'sponsor_offers'       => 'https://site.example/wp-admin/admin.php?page=wpcpm-sponsors&tab=queue#wpcpm-sponsor-offers-review',
		'sponsor_events'       => 'https://site.example/wp-admin/admin.php?page=wpcpm-sponsors&tab=queue#wpcpm-sponsor-events',
		'sponsor_agreements'   => 'https://site.example/wp-admin/admin.php?page=wpcpm-sponsors&tab=queue#wpcpm-sponsor-agreements',
		'sponsor_reports'      => 'https://site.example/wp-admin/admin.php?page=wpcpm-sponsors&tab=reports',
		'offers_low'           => 'https://site.example/wp-admin/admin.php?page=wpcpm-sponsors&tab=offers',
		'duplicates'           => 'https://site.example/wp-admin/admin.php?page=wpcpm-tool-duplicate-finder',
		'syncs'                => 'https://site.example/wp-admin/admin.php?page=wpcpm#wpcpm-syncs',
		'locked'               => 'https://site.example/wp-admin/admin.php?page=wpcpm-institutions&tab=accounts',
	) );

// No one screen holds the three syncs, so their count opens the Syncs card on this page: the page the
// menu's top entry opens, at the id the card carries, which nothing else on the page carries.
ck( 'and the syncs open the Syncs card on this page: the Overview\'s own address at the card\'s id, which the card alone carries',
	array(
		is_array( $targets ) && isset( $targets['syncs'] ) ? $targets['syncs'] : '(no target)',
		substr_count( $busy_html, 'id="wpcpm-syncs"' ),
		1 === preg_match( '#<div class="wpcpm-card" id="wpcpm-syncs"><h2>Syncs</h2>#', $busy_html ),
	),
	array( admin_url( 'admin.php?page=' . WPCPM_Admin::MENU_SLUG ) . '#wpcpm-syncs', 1, true ) );

// A tile opens from here the place its card on the Administrator Dashboard opens in wp-admin, so the
// two pages cannot send one queue to two places. Each card is drawn empty by its own renderer, the
// Duplicated students card from what its reader gives a site with no scan yet, which carries the
// finder's address, and the Events card while Sponsor tiers is on, which it waits for; its id and its
// row action are read out of it. The strip's tile has to open that card, so a tile pointed at another
// card fails here too. Twelve cards carry a row action (the students waiting to graduate since 1.123.93); the syncs and the locked accounts are left
// out, since their card, Syncs and health, has none. The offers running low have no card since 1.123.148: Offers and codes
// marks each one, and their address is held above and, with the screen moved, below.
$GLOBALS['overview_reads'] = array( 'events_shown' => true );
$cards_drawn               = array(
	'applications'         => card_drawn( static function () { WPCPM_Administrators_Cards::render_applications( array() ); } ),
	'agreements'           => card_drawn( static function () { WPCPM_Administrators_Cards::render_agreements( array() ); } ),
	'reports'              => card_drawn( static function () { WPCPM_Administrators_Cards::render_reports( array() ); } ),
	'requests'             => card_drawn( static function () { WPCPM_Administrators_Cards::render_requests( array() ); } ),
	'graduation'           => card_drawn( static function () { WPCPM_Administrators_Cards::render_graduation( array() ); } ),
	'sponsor_applications' => card_drawn( static function () { WPCPM_Administrators_Cards::render_sponsor_applications( array() ); } ),
	'sponsor_posts'        => card_drawn( static function () { WPCPM_Administrators_Cards::render_sponsor_posts( array() ); } ),
	'sponsor_offers'       => card_drawn( static function () { WPCPM_Administrators_Cards::render_sponsor_offers( array() ); } ),
	'sponsor_events'       => card_drawn( static function () { WPCPM_Administrators_Cards::render_sponsor_events( array() ); } ),
	'sponsor_agreements'   => card_drawn( static function () { WPCPM_Administrators_Cards::render_sponsor_agreements( array() ); } ),
	'sponsor_reports'      => card_drawn( static function () { WPCPM_Administrators_Cards::render_sponsor_reports( array() ); } ),
	'duplicates'           => card_drawn( static function () { WPCPM_Administrators_Cards::render_duplicates( WPCPM_Administrators_Cards::duplicates() ); } ),
);
$GLOBALS['overview_reads'] = array();
$tiles_open                = array();
$cards_open                = array();

// Each tile names the card it is the count of (`card`), the anchor the old strip's tile linked to (it left in Task 18b).
foreach ( $cards_drawn as $key => $drawn_card ) {
	$tiles_open[ $key ] = array( isset( $busy_counts[ $key ]['card'] ) ? '#wpcpm-' . $busy_counts[ $key ]['card'] : '(no tile)', target_of( $key ) );
	$cards_open[ $key ] = array( '#' . $drawn_card[0], $drawn_card[1] );
}

ck( 'each tile opens the place its card on the Administrator Dashboard opens: the tile names the card, and the chip here to the address the card\'s row action carries, for the twelve cards that carry one, the four institution cards, the Students waiting to graduate card, the sponsor cards and the Duplicated students card; the syncs and the locked accounts are left out, since their card, Syncs and health, has no row action',
	$tiles_open,
	$cards_open );

// A tile the map does not place yet is still counted, since what waits is the card's point, but it
// links nowhere rather than to an address nobody wrote.
$unplaced = capture(
	static function () {
		WPCPM_Overview::render_waiting(
			array(
				'events' => array(
					'label' => 'Events to review',
					'n'     => 4,
					'card'  => 'events',
				),
			)
		);
	}
);

ck( 'a tile without a screen on the map is still on the list, its count and label, unlinked',
	array( $unplaced['threw'], 1 === preg_match( '#<li><span class="count">4</span> <span class="wpcpm-waiting__label">Events to review</span></li>#', $unplaced['html'] ), has( $unplaced['html'], 'href=""' ) ),
	array( '', true, false ) );

$nothing = card( draw(), 'Waiting for a decision' );

ck( 'with nothing waiting, the card says so in the words the dashboards keep for a manager with nothing waiting, and lists nothing',
	array( 1 === preg_match( '#^<p>Nothing is waiting for an Administrator right now\.</p>#', $nothing ), has( $nothing, '<ul' ) ),
	array( true, false ) );

ck( 'and the sentence is the dashboards\' own, read from them rather than copied',
	array(
		attempt(
			static function () {
				return WPCPM_Dashboards::empty_sentence( 'administrators' );
			}
		),
		0 === strpos( WPCPM_Dashboards::nothing_to_show( 'administrators', true ), 'Nothing is waiting for an Administrator right now. <a ' ),
		is_file( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-overview.php' ) && ! has( file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-overview.php' ), 'Nothing is waiting' ),
		attempt(
			static function () {
				return WPCPM_Dashboards::empty_sentence( 'nonsense' );
			}
		),
	),
	array( 'Nothing is waiting for an Administrator right now.', true, true, '' ) );

// The page the decisions are made on, and the same card while that page is missing.
$with_page                         = card( draw( $three ), 'Waiting for a decision' );
$GLOBALS['posts'][42]->post_status = 'trash';
$page_gone                         = card( draw( $three ), 'Waiting for a decision' );
$busy_page_gone                    = card( draw( $busy ), 'Waiting for a decision' );
$targets_page_gone                 = attempt(
	static function () {
		return WPCPM_Overview::targets();
	}
);
$GLOBALS['posts'][42]->post_status = 'publish';

ck( 'under the list, one link opens the Administrator Dashboard, where the decisions are made',
	array( preg_match_all( '#<a class="button button-primary" href="([^"]*)">Decide on the Administrator Dashboard</a>#', $with_page, $decide ), $decide[1], has( $with_page, 'wpcpm-warning' ) ),
	array( 1, array( 'https://site.example/administrator-dashboard/' ), false ) );

// The sentence has one home, the class that owns the page, which the Administrators screen reads as
// well: the card prints what the class says, whatever it says, and the Overview never writes the
// words itself.
$missing_said = attempt(
	static function () {
		return WPCPM_Administrators_Dashboard::page_missing();
	}
);

ck( 'and while the page is missing, the card says so in the words the dashboard class keeps for it, with no link, and the Overview never writes them',
	array(
		has( $page_gone, 'Decide on the Administrator Dashboard' ),
		is_string( $missing_said ) && '' !== $missing_said && 0 !== strpos( $missing_said, 'threw ' ),
		has( $page_gone, '<p class="wpcpm-warning">' . esc_html( (string) $missing_said ) . '</p>' ),
		is_file( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-overview.php' ) && ! has( file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-overview.php' ), 'page is missing' ),
	),
	array( false, true, true, true ) );

// No count opens the dashboard's page any more, so none of them depends on it: without the page,
// every count, the sponsor posts' among them, still opens the wp-admin screen that lists its queue.
$chips_page_gone = array();

foreach ( array_keys( $busy_counts ) as $key ) {
	$chips_page_gone[] = array( target_of( $key ), (string) $busy_counts[ $key ]['n'], $busy_counts[ $key ]['label'] );
}

ck( 'and while the page is missing, every count still opens its screen, the sponsor posts\' their card on the Sponsors screen, at the same address the map gives with the page there',
	array( chips_of( $busy_page_gone ), $targets_page_gone, has( card( $busy_page_gone, 'Waiting for a decision' ), 'administrator-dashboard/#' ) ),
	array( $chips_page_gone, $targets, false ) );

echo "\n=== Syncs ===\n";

// Students never ran and have a next run booked; mentors ran and have none; institutions are
// running now, though their next run is booked. The sponsors have no sync: they are the site's own
// records.
unset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LAST ] );
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LAST ]        = 1756990000;
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LAST ]   = 1756980000;
$GLOBALS['next'][ WPCPM_Students_Sync::CRON_AUTO ]      = 1757100000;
$GLOBALS['next'][ WPCPM_Institutions_Sync::CRON_DAILY ] = 1757200000;

$syncs_world = array(
	'progress' => array(
		'institutions' => array(
			'running' => true,
			'phase'   => 'read',
			'label'   => 'Reading institutions',
			'error'   => '',
		),
	),
);

$syncs = card( draw( $syncs_world ), 'Syncs' );

ck( 'a table with a row for each audience\'s sync, in the dashboard\'s order, the students\', the mentors\' and the institutions\', none for the sponsors, who have no sync, and the outcome figures last, headed Sync, Last run and Next run',
	array( columns_of( $syncs ), array_column( rows_of( $syncs ), 0 ) ),
	array( array( 'Sync', 'Last run', 'Next run' ), array( 'Students', 'Mentors', 'Institutions', 'Outcome figures' ) ) );

ck( 'each audience\'s name opens the screen its sync is run from, at the tab that runs it; each run is the site\'s date and time, or Never, or Not scheduled; and a sync running now says so in place of its next run',
	rows_of( $syncs ),
	array(
		array( 'Students', esc_url( 'https://site.example/wp-admin/admin.php?page=wpcpm-students&tab=sync' ), 'Never', gmdate( 'j F Y H:i', 1757100000 ) ),
		array( 'Mentors', esc_url( 'https://site.example/wp-admin/admin.php?page=wpcpm-mentors&tab=sync' ), gmdate( 'j F Y H:i', 1756990000 ), 'Not scheduled' ),
		array( 'Institutions', esc_url( 'https://site.example/wp-admin/admin.php?page=wpcpm-institutions&tab=sync' ), gmdate( 'j F Y H:i', 1756980000 ), 'Running now' ),
		array( 'Outcome figures', esc_url( 'https://site.example/wp-admin/admin.php?page=wpcpm-settings&tab=connection' ), 'Never Not connected.', 'Not scheduled' ),
	) );

$syncs_retired = rows_of( (string) attempt( static function () {
	ob_start();
	WPCPM_Overview::render_syncs( array( array( 'label' => 'Students', 'progress' => array( 'running' => true ), 'last' => 1756990000, 'next' => 1757100000, 'screen' => 'https://site.example/', 'retired' => true ), array( 'label' => 'Institutions', 'progress' => array(), 'last' => 0, 'next' => 0, 'screen' => 'https://site.example/' ) ) );

	return ob_get_clean();
} ) );
ck( 'a sync the site no longer uses says so in place of its next run, and the others are drawn as before', array_column( $syncs_retired, 3 ), array( 'Not used: the site keeps the record', 'Not scheduled' ) );

ck( 'the outcome figures\' note sits on a line of its own under the last run, and no other row carries one, so the audiences\' rows are drawn as before',
	array( has( $syncs, '<td>Never<br /><span class="description">Not connected.</span></td>' ), substr_count( $syncs, '<br />' ), substr_count( $syncs, 'class="description"' ) ),
	array( true, 1, 1 ) );

// Connected, a set stored a week ago, the Monday run held, the next Monday booked.
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]           = array( 'api_token' => 'patTEST00000000001', 'base_id' => 'appTEST00000000001' );
$GLOBALS['opts'][ WPCPM_Outcome_Figures::OPTION ]     = array(
	'read'       => 1756710000,
	'graduation' => array( 'share' => 87, 'count' => 361, 'n' => 413 ),
	'recommend'  => array( 'share' => 88, 'count' => 277, 'n' => 315 ),
	'keep'       => array( 'share' => 79, 'count' => 245, 'n' => 310 ),
);
$GLOBALS['opts'][ WPCPM_Outcome_Figures::RUN_OPTION ] = array( 'time' => 1757314800, 'result' => 'held', 'reason' => 'fell', 'message' => 'Held: graduates fell from 361 to 324, by more than 10% <b>.', 'counts' => array(), 'monday' => '2026-09-08', 'tries' => 1 );
$GLOBALS['next'][ WPCPM_Outcome_Figures::HOOK ]       = 1757919600;

// The figures' clock an hour after the attempt recorded, Monday 8 September 2025 08:00 UTC, a week
// after the set was read: on the real clock the set is past the 29 days, and the row would say that too.
WPCPM_Outcome_Figures::for_tests( static function () { return 1757318400; } );

$held_syncs = card( draw( $syncs_world ), 'Syncs' );
$held_rows  = rows_of( $held_syncs );

ck( 'a held run: the last run is still when the stored set was read, the held run\'s sentence, escaped, under it, and the next Monday',
	array( end( $held_rows ), has( $held_syncs, '<span class="description">Held: graduates fell from 361 to 324, by more than 10% &lt;b&gt;.</span>' ) ),
	array( array( 'Outcome figures', esc_url( 'https://site.example/wp-admin/admin.php?page=wpcpm-settings&tab=connection' ), gmdate( 'j F Y H:i', 1756710000 ) . ' Held: graduates fell from 361 to 324, by more than 10% <b>.', gmdate( 'j F Y H:i', 1757919600 ) ), true ) );

unset( $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ], $GLOBALS['opts'][ WPCPM_Outcome_Figures::OPTION ], $GLOBALS['opts'][ WPCPM_Outcome_Figures::RUN_OPTION ], $GLOBALS['next'][ WPCPM_Outcome_Figures::HOOK ] );
WPCPM_Outcome_Figures::for_tests();

echo "\n=== Tools ===\n";

$tools_card = card( $html, 'Tools' );

ck( 'a row for each tool, its name opening its screen, then its status line: Ready when it has nothing to report, and the warning a tool that cannot run gives',
	array( columns_of( $tools_card ), rows_of( $tools_card ) ),
	array(
		array( 'Name', 'Status' ),
		array(
			array( 'Quiet tool', 'https://site.example/wp-admin/admin.php?page=wpcpm-tool-quiet', 'Ready' ),
			array( 'Counting tool', 'https://site.example/wp-admin/admin.php?page=wpcpm-tool-counting', '3 things counted.' ),
			array( 'Blocked tool', 'https://site.example/wp-admin/admin.php?page=wpcpm-tool-blocked', 'warning: Airtable is not connected yet, so this tool cannot run.' ),
		),
	) );

$GLOBALS['tools'] = array();
$no_tools         = card( draw( $three ), 'Tools' );
$GLOBALS['tools'] = $probes;

ck( 'with no tool registered, the card says so, as the Tools screen does',
	array( words_of( $no_tools ), has( $no_tools, '<table' ) ),
	array( 'No tools are registered.', false ) );

echo "\n=== Settings ===\n";

$not_connected = draw( $three );

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array(
	'api_token' => 'patTEST00000000001',
	'base_id'   => 'appTEST00000000001',
);
$connected                                   = draw( $three );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array();

/**
 * What the Settings card says, and where its one link goes.
 *
 * @param string $html The screen.
 * @return array
 */
function settings_said( $html ) {
	$settings = card( $html, 'Settings' );

	preg_match_all( '#<a class="button" href="([^"]*)">(.*?)</a>#s', $settings, $links, PREG_SET_ORDER );

	return array(
		preg_match( '#^<p>(.*?)</p>#s', $settings, $first ) ? words_of( $first[1] ) : '',
		array_map(
			static function ( $link ) {
				return array( $link[1], words_of( $link[2] ) );
			},
			$links
		),
	);
}

// The two ways: the program's settings, a page of the Administrator Dashboard, and what is left of them in wp-admin.
const TWO_WAYS = array(
	array( 'https://site.example/administrator-dashboard/?wpcpm_view=settings', 'Open Settings' ),
	array( 'https://site.example/wp-admin/admin.php?page=wpcpm-settings', 'Security, mail, advanced' ),
);
ck( 'the Settings card says whether Airtable is connected, then opens the Settings page and what stays in wp-admin, in both states',
	array( settings_said( $not_connected ), settings_said( $connected ) ),
	array( array( 'Airtable is not connected yet.', TWO_WAYS ), array( 'Airtable is connected.', TWO_WAYS ) ) );
$GLOBALS['posts'][42]->post_status = 'draft';
ck( 'and while the dashboard has no page, one button opens the one screen that holds them all', settings_said( draw( $three ) )[1], array( array( 'https://site.example/wp-admin/admin.php?page=wpcpm-settings', 'Open Settings' ) ) );
$GLOBALS['posts'][42]->post_status = 'publish';

ck( 'and while Airtable is not connected, the warning above the cards says so, as it did, with the way to the token',
	array(
		1 === preg_match( '#<div class="notice notice-warning"><p>Airtable is not connected yet\. <a href="https://site\.example/wp-admin/admin\.php\?page=wpcpm-settings">Add a Personal Access Token</a></p></div>#', $not_connected ),
		has( $connected, 'notice-warning' ),
		strpos( $not_connected, 'notice-warning' ) < strpos( $not_connected, '<div class="wpcpm-card">' ),
	),
	array( true, false, true ) );

echo "\n=== What the screen says, and what it does not do ===\n";

$everything = draw( array_merge( $busy, $syncs_world ) );

ck( 'nothing on the screen says module, with every queue waiting, every sync and every tool on it',
	array( count( waiting_of( card( $everything, 'Waiting for a decision' ) ) ), count( rows_of( card( $everything, 'Syncs' ) ) ), modules_in( words_of( $everything ) ) ),
	array( 16, 4, array() ) );

// Decisions have one home, the Administrator Dashboard: this screen links to it and to the queues,
// and posts nothing itself.
ck( 'and it posts nothing: its four cards hold no form, no button that sends, no nonce, no address a form posts to',
	array( count( cards_of( $everything ) ), has( $everything, '<form' ), has( $everything, 'type="submit"' ), has( $everything, '_wpnonce' ), has( $everything, 'admin-post.php' ) ),
	array( 4, false, false, false, false ) );

// Every translation, every number, every date and every address carrying a tag of its own, and
// every tool saying one in its name and its line: each has to arrive as text.
$GLOBALS['hostile']             = true;
$GLOBALS['opts']['time_format'] = 'H:i \<\x\>';
$GLOBALS['tools']               = array(
	'quiet'   => new Overview_Probe_Tool( 'quiet', 'Quiet <x>', true, '' ),
	'blocked' => new Overview_Probe_Tool( 'blocked', 'Blocked <x>', false, 'Cannot run <x>' ),
);

$tagged = draw( array_merge( $busy, $syncs_world ) );

$GLOBALS['hostile']             = false;
$GLOBALS['opts']['time_format'] = 'H:i';
$GLOBALS['tools']               = $probes;

ck( 'every printed value is escaped: not one tag arrives as a tag, and each arrives as text, the strip\'s labels, the numbers, the audiences, the dates, the tools and their lines, the page\'s own words and the addresses among them',
	array(
		substr_count( $tagged, '<x>' ),
		has( $tagged, 'Institution applications waiting &lt;x&gt;' ),
		has( $tagged, '<span class="count">3 &lt;x&gt;</span>' ),
		has( $tagged, '>Students &lt;x&gt;</a>' ),
		has( $tagged, gmdate( 'j F Y H:i', 1756990000 ) . ' &lt;x&gt;' ),
		has( $tagged, '>Quiet &lt;x&gt;</a>' ),
		has( $tagged, '<span class="wpcpm-warning">Cannot run &lt;x&gt;</span>' ),
		has( $tagged, '<h2>Syncs &lt;x&gt;</h2>' ),
		has( $tagged, 'page=wpcpm-institutions&#038;tab=queue&#038;x=x' ),
		has( $tagged, 'administrator-dashboard/?x=x' ),
	),
	array( 0, true, true, true, true, true, true, true, true, true ) );

echo "\n=== The stylesheet ===\n";

$css = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/admin.css' );

ck( 'the waiting list is a row of links without list markers, which wraps onto more lines as the screen narrows',
	array(
		1 === preg_match( '/\.wpcpm-waiting \{[^}]*display: flex;/s', $css ),
		1 === preg_match( '/\.wpcpm-waiting \{[^}]*flex-wrap: wrap;/s', $css ),
		1 === preg_match( '/\.wpcpm-waiting \{[^}]*list-style: none;/s', $css ),
	),
	array( true, true, true ) );

// A chip is one line: the count keeps its figures in columns at the label's own size, and no rule
// is left for the number the chip used to set apart above its label.
ck( 'and each chip reads as one line: the count in tabular figures at the label\'s size, and no rule left for a number set above its label',
	array(
		1 === preg_match( '/\.wpcpm-waiting \.count \{[^}]*font-variant-numeric: tabular-nums;/s', $css ),
		1 === preg_match( '/\.wpcpm-waiting \.count \{[^}]*font-size:/s', $css ),
		has( $css, 'wpcpm-waiting__n' ),
	),
	array( true, false, false ) );

echo "\n=== Once the site keeps the record ===\n";

// The record's door, and the list view the queue is read from, stood in as the cards read them: the mode is the stand-in's
// switch, the list is `$GLOBALS['opts']['wpcpm_people_list']`, and every read of it is counted.
class WPCPM_People {
	public static function on_site(): bool {
		return ! empty( $GLOBALS['people_on_site'] );
	}
}
class WPCPM_People_Views {
	public static function list_view(): array {
		$GLOBALS['list_reads'] = ( isset( $GLOBALS['list_reads'] ) ? $GLOBALS['list_reads'] : 0 ) + 1;

		return isset( $GLOBALS['opts']['wpcpm_people_list'] ) ? $GLOBALS['opts']['wpcpm_people_list'] : array( 'enrollments' => array(), 'mentors' => array() );
	}

	public static function account_keys_for( $user_id, $profiles = true ) {
		return array();
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $text ) {
		return trim( strip_tags( (string) $text ) );
	}
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}
if ( ! function_exists( '_prime_post_caches' ) ) {
	function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {
		$GLOBALS['primed'][] = array_values( (array) $ids );
	}
}

$GLOBALS['people_on_site'] = false;
$GLOBALS['list_reads']     = 0;
$off_pictures              = array(
	md5( preg_replace( '/\d{1,2}:\d{2}/', 'T', draw( $busy ) ) ),
	md5( json_encode( counts_for( $busy ) ) ),
	md5( json_encode( WPCPM_Overview::targets() ) ),
	md5( preg_replace( '/\d{1,2}:\d{2}/', 'T', draw( $three ) ) ),
);

ck( 'off: the wp-admin Overview with every queue waiting, its counts, its map and the same with three queues are byte for byte what they were, and no list view is read',
	array( $off_pictures, $GLOBALS['list_reads'] ),
	array( array( '60710a83a5189081fbf1734b517ac2e5', '795efeefd3d02f8ebe4fd20c6d60c613', '389a3359919fd84fb51e709a55eba31e', 'eedc26a47fc23f9c2528a700ff7a42af' ), 0 ) );

$GLOBALS['people_on_site'] = true;
$GLOBALS['opts']['wpcpm_people_list'] = array(
	'built'       => time(),
	'enrollments' => array(
		'enrAAAAAAAAAAAA02' => array( 'key' => 'enrAAAAAAAAAAAA02', 'post_id' => 702, 'name' => 'Pădure Înaltă', 'track' => 'track-a', 'state' => 'registered', 'institution' => 'recSCHOOLB0000001', 'mentor' => '', 'start' => '', 'hours' => '' ),
		'enrAAAAAAAAAAAA01' => array( 'key' => 'enrAAAAAAAAAAAA01', 'post_id' => 701, 'name' => 'الواحة الخضراء', 'track' => 'track-a', 'state' => 'registered', 'institution' => 'recSCHOOLA0000001', 'mentor' => '', 'start' => '', 'hours' => '' ),
		'enrAAAAAAAAAAAA03' => array( 'key' => 'enrAAAAAAAAAAAA03', 'post_id' => 703, 'name' => '架空 花子', 'track' => 'track-a', 'state' => 'enrolled', 'institution' => 'recSCHOOLA0000001', 'mentor' => '', 'start' => '', 'hours' => '' ),
	),
	'mentors'     => array(),
);
foreach ( array( 701 => 3, 702 => 1 ) as $enrollment_post => $days_ago ) {
	$GLOBALS['posts'][ $enrollment_post ]                = new WP_Post();
	$GLOBALS['posts'][ $enrollment_post ]->ID            = $enrollment_post;
	$GLOBALS['posts'][ $enrollment_post ]->post_date_gmt = gmdate( 'Y-m-d H:i:s', time() - $days_ago * DAY_IN_SECONDS - 120 );
}
$GLOBALS['list_reads'] = 0;
$site_counts           = counts_for( $busy );
$site_html             = draw( $busy );
$site_links            = waiting_of( card( $site_html, 'Waiting for a decision' ) );
$site_keys             = array_keys( $site_counts );
$site_targets          = WPCPM_Overview::targets();
$students_view         = 'https://site.example/administrator-dashboard/?wpcpm_view=students';

ck( 'site mode: the tile enrollments is "Students waiting for a decision" with the two registrations, between the requests and the students waiting to graduate, and the list view is read',
	array( $site_counts['enrollments'] ?? null, array_search( 'enrollments', $site_keys, true ) - array_search( 'requests', $site_keys, true ), array_search( 'graduation', $site_keys, true ) - array_search( 'enrollments', $site_keys, true ), $GLOBALS['list_reads'] > 0 ),
	array( array( 'label' => 'Students waiting for a decision', 'n' => 2, 'card' => 'enrollments' ), 1, 1, true ) );

// The Duplicated students tile is not counted once the site keeps the record (the Student Duplicate Finder is retired), and
// its place stays on the map: every tile counts() returns has a place, in the order the tiles come, and no other place is
// left over.
ck( 'site mode: every tile counts() can return has a place in the map, in the tiles\' order, and the one place left over is the retired Duplicate Finder\'s',
	array( array_values( array_intersect( array_keys( $site_targets ), $site_keys ) ), array_values( array_diff( array_keys( $site_targets ), $site_keys ) ) ),
	array( $site_keys, array( 'duplicates' ) ) );

// The two the Students view lists, and since 1.123.139 the institutions' counts, whose screen has moved to the dashboard.
$site_moved = array_fill_keys( array( 'enrollments', 'graduation', 'applications', 'agreements', 'reports', 'requests', 'locked' ), 1 );
$site_cards = array_intersect_key( $site_targets, array_flip( array( 'applications', 'agreements', 'reports', 'requests', 'locked' ) ) );
ck( 'site mode: each institutions count opens its own card on the Administrator Dashboard, the locked accounts the health card', $site_cards, array(
	'applications' => 'https://site.example/administrator-dashboard/#wpcpm-applications',
	'agreements'   => 'https://site.example/administrator-dashboard/#wpcpm-agreements',
	'reports'      => 'https://site.example/administrator-dashboard/#wpcpm-reports',
	'requests'     => 'https://site.example/administrator-dashboard/#wpcpm-requests',
	'locked'       => 'https://site.example/administrator-dashboard/?wpcpm_view=settings&wpcpm_settings=checks#wpcpm-health',
) );

// The sponsors' screen moves by itself, whoever keeps the students' record: once it has, each of its counts opens its
// card on the Administrator Dashboard, drawn even when nothing waits in it by then; the offers running low their page,
// Offers and codes, where that is loaded, and here, where it is not, their line on the Overview.
if ( ! class_exists( 'WPCPM_Sponsors_Migration' ) ) {
	class WPCPM_Sponsors_Migration { public static function report() { return array( 'complete' => ! empty( $GLOBALS['sponsors_here'] ) ); } }
}
$sponsor_keys             = array( 'sponsor_applications', 'sponsor_posts', 'sponsor_offers', 'sponsor_events', 'sponsor_agreements', 'sponsor_reports', 'offers_low' );
$GLOBALS['sponsors_here'] = true;
$sponsor_targets          = array_intersect_key( WPCPM_Overview::targets(), array_flip( $sponsor_keys ) );
$GLOBALS['sponsors_here'] = false;
ck( 'with the sponsors\' screen moved each of its counts opens its own card, and not before', array( $sponsor_targets, preg_grep( '#^https://site\.example/wp-admin/admin\.php\?page=wpcpm-sponsors&#', array_intersect_key( WPCPM_Overview::targets(), array_flip( $sponsor_keys ) ), PREG_GREP_INVERT ) ), array(
	array(
		'sponsor_applications' => 'https://site.example/administrator-dashboard/?wpcpm_card=sponsor-applications#wpcpm-sponsor-applications',
		'sponsor_posts'        => 'https://site.example/administrator-dashboard/?wpcpm_card=sponsor-posts#wpcpm-sponsor-posts',
		'sponsor_offers'       => 'https://site.example/administrator-dashboard/?wpcpm_card=sponsor-offers-review#wpcpm-sponsor-offers-review',
		'sponsor_events'       => 'https://site.example/administrator-dashboard/?wpcpm_card=sponsor-events#wpcpm-sponsor-events',
		'sponsor_agreements'   => 'https://site.example/administrator-dashboard/?wpcpm_card=sponsor-agreements#wpcpm-sponsor-agreements',
		'sponsor_reports'      => 'https://site.example/administrator-dashboard/?wpcpm_card=sponsor-reports#wpcpm-sponsor-reports',
		'offers_low'           => 'https://site.example/administrator-dashboard/?wpcpm_card=offers-low#wpcpm-offers-low',
	),
	array(),
) );

ck( 'site mode: the map sends the students waiting for a decision to the Students view filtered by Waiting for a decision, and the students waiting to graduate to it filtered by Pending graduation, and nothing else changes',
	array(
		$site_targets['enrollments'] ?? null,
		$site_targets['graduation'] ?? null,
		array_diff_assoc( $site_targets, WPCPM_Overview::targets() ),
		array_values( array_diff_key( $site_targets, $site_moved ) ) === array_values( array_diff_key( (function () { $GLOBALS['people_on_site'] = false; $off = WPCPM_Overview::targets(); $GLOBALS['people_on_site'] = true; return $off; })(), $site_moved ) ),
	),
	array( $students_view . '&wpcpm_students_show=registered', $students_view . '&wpcpm_students_show=pending', array(), true ) );

ck( 'site mode: the wp-admin Overview lists the queue as a chip of its own, after the requests and before the students waiting to graduate, counting the two and opening the Students view',
	array_values( array_filter( $site_links, static function ( $link ) { return in_array( $link[2], array( 'Students waiting for a decision', 'Students waiting to graduate' ), true ); } ) ),
	array(
		array( str_replace( '&', '&#038;', $students_view . '&wpcpm_students_show=registered' ), '2', 'Students waiting for a decision' ),
		array( str_replace( '&', '&#038;', $students_view . '&wpcpm_students_show=pending' ), '1', 'Students waiting to graduate' ),
	) );

$site_labels = array_column( $site_links, 2 );
ck( 'site mode: the chips keep the tiles\' order, the new one right after the requests',
	array( count( $site_links ), array_search( 'Students waiting for a decision', $site_labels, true ) - array_search( 'Requests from institutions open, 1 overdue', $site_labels, true ) ),
	array( 16, 1 ) );

$GLOBALS['posts'][42]->post_status = 'trash';
$site_gone                         = draw( $busy );
$site_gone_targets                 = WPCPM_Overview::targets();
$GLOBALS['posts'][42]->post_status = 'publish';

ck( 'site mode, with the dashboard\'s page missing: the queue\'s chip is drawn with no link, and the students waiting to graduate keep the screen they had',
	array(
		1 === preg_match( '#<li><span class="count">2</span> <span class="wpcpm-waiting__label">Students waiting for a decision</span></li>#', $site_gone ),
		$site_gone_targets['graduation'],
	),
	array( true, 'https://site.example/wp-admin/admin.php?page=wpcpm-students&wpcpm_student_status=Pending%20graduation' ) );

$GLOBALS['opts']['wpcpm_people_list']['enrollments'] = array();
$site_none = counts_for( $busy );
ck( 'site mode, none waiting for a decision: the tile is not counted and the chip is not drawn', array( isset( $site_none['enrollments'] ), has( draw( $busy ), 'Students waiting for a decision' ) ), array( false, false ) );

// With both records on the site (the stand-ins turn the institutions' switch with the students') the Overview's own
// words name no Airtable: the Settings card says whose records the site works from, and there is no warning, connected
// or not, since nothing needs the connection then.
$site_kept_settings = $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ];
$site_not_connected = draw( $three );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array( 'api_token' => 'patTEST00000000001', 'base_id' => 'appTEST00000000001' );
$site_connected                              = draw( $three );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = $site_kept_settings;
// Less the line the stand-in for a tool that cannot run gives in either mode: the Overview prints a tool's own words.
$site_words                                  = str_replace( 'Airtable is not connected yet, so this tool cannot run.', '', $site_not_connected . $site_connected );
$site_card                                   = array( 'The site works from its own records of students, mentors and institutions.', TWO_WAYS );
ck( 'site mode: the Settings card says the site works from its own records, connected or not; no warning in either, no word of a connection to set up, and no Airtable',
	array(
		settings_said( $site_not_connected ),
		settings_said( $site_connected ),
		has( $site_not_connected, 'notice-warning' ),
		has( $site_connected, 'notice-warning' ),
		substr_count( strtolower( $site_words ), 'not connected' ),
		substr_count( strtolower( $site_words ), 'old connection' ),
		substr_count( $site_words, 'Airtable' ),
	),
	array( $site_card, $site_card, false, false, 0, 0, 0 ) );

// The Syncs card once the site keeps the record: the students' and mentors' syncs never run again, so the card draws no
// row for either, nothing on the screen leads to the Sync tab neither screen lists then, and neither is counted among
// the syncs that need a look, whatever its last run left. Here both never ran and both left an error, the worst a sync
// can say; the institutions' ran a minute ago. With the setting off the card and the count are as they were.
$sight_kept_opts = $GLOBALS['opts'];
unset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_LAST ], $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LAST ] );
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LAST ] = time() - MINUTE_IN_SECONDS;

$sight_world = array(
	'progress' => array(
		'students' => array( 'running' => false, 'phase' => '', 'label' => '', 'error' => 'HTTP 401 from the old base' ),
		'mentors'  => array( 'running' => false, 'phase' => '', 'label' => '', 'error' => 'HTTP 429 from the old base' ),
	),
);
$sight_rows  = array();
$sight_said  = array();
$sight_count = array();
$sight_link  = array();

foreach ( array( 'off' => false, 'on' => true ) as $sight_state => $sight_on ) {
	$GLOBALS['people_on_site'] = $sight_on;
	$sight_html                = draw( $sight_world );
	$sight_tiles               = counts_for( $sight_world );

	$sight_rows[ $sight_state ]  = array_column( rows_of( card( $sight_html, $sight_on ? 'Scheduled tasks' : 'Syncs' ) ), 0 );
	$sight_link[ $sight_state ]  = array(
		array_column( rows_of( card( $sight_html, $sight_on ? 'Scheduled tasks' : 'Syncs' ) ), 1, 0 )['Outcome figures'] ?? null,
		has( $sight_html, 'tab=connection' ),
		has( $sight_html, '<th scope="row">Outcome figures</th>' ),
	);
	$sight_said[ $sight_state ]  = array(
		substr_count( $sight_html, 'Not used: the site keeps the record' ),
		has( $sight_html, 'page=wpcpm-students&#038;tab=sync' ) || has( $sight_html, 'page=wpcpm-students&tab=sync' ) || has( $sight_html, 'page=wpcpm-students&amp;tab=sync' ),
		has( $sight_html, 'page=wpcpm-mentors&#038;tab=sync' ) || has( $sight_html, 'page=wpcpm-mentors&tab=sync' ) || has( $sight_html, 'page=wpcpm-mentors&amp;tab=sync' ),
		has( $sight_html, 'page=wpcpm-institutions&#038;tab=sync' ) || has( $sight_html, 'page=wpcpm-institutions&tab=sync' ) || has( $sight_html, 'page=wpcpm-institutions&amp;tab=sync' ),
		// The card that runs the check, on the Administrator Dashboard (1.123.139).
		1 === preg_match( '/<a href="[^"]*#wpcpm-health">Institutions/', $sight_html ),
	);
	$sight_count[ $sight_state ] = isset( $sight_tiles['syncs'] ) ? array( $sight_tiles['syncs']['n'], $sight_tiles['syncs']['label'] ) : null;
}

$GLOBALS['people_on_site'] = true;
$GLOBALS['opts']           = $sight_kept_opts;

ck( 'the Syncs card draws a row for the students\' and the mentors\' sync until the site keeps the record, and then the institutions\' and the outcome figures\' alone',
	$sight_rows,
	array( 'off' => array( 'Students', 'Mentors', 'Institutions', 'Outcome figures' ), 'on' => array( 'Institutions check', 'Outcome figures' ) ) );
ck( 'then the screen says of no sync that it is not used and links neither Sync tab, and the institutions\' row leads to the dashboard card that runs the check; before, the three rows link the three tabs',
	$sight_said,
	array( 'off' => array( 0, true, true, true, false ), 'on' => array( 0, false, false, false, true ) ) );
ck( 'the outcome figures\' row opens the Connection tab until the site keeps the record; then it names no screen, its name is drawn alone, and nothing on the screen leads to that tab',
	$sight_link,
	array(
		'off' => array( esc_url( 'https://site.example/wp-admin/admin.php?page=wpcpm-settings&tab=connection' ), true, false ),
		'on'  => array( '', false, true ),
	) );
ck( 'two syncs that never ran and left an error are the two that need a look until the site keeps the record, and are not counted then: no tile is left',
	$sight_count,
	array( 'off' => array( 2, 'Syncs need a look' ), 'on' => null ) );

// The Institutions check (words only). Once the site keeps both records, the one run of an audience left on this
// screen syncs with nothing: the screen speaks of scheduled tasks and of the Institutions check, in its opening
// sentence, the card's heading and first column, the run's row and the waiting list. In each of the three other states
// every word is the one it had. Every run finished an hour ago and the institutions' left an error, so it is the one
// that needs a look in each state.
$task_kept_opts = $GLOBALS['opts'];

foreach ( array( WPCPM_Students_Sync::OPT_LAST, WPCPM_Mentors_Sync::OPT_LAST, WPCPM_Institutions_Sync::OPT_LAST ) as $task_last ) {
	$GLOBALS['opts'][ $task_last ] = time() - HOUR_IN_SECONDS;
}

$task_world = array( 'progress' => array( 'institutions' => array( 'running' => false, 'phase' => '', 'label' => '', 'error' => 'HTTP 503' ) ) );
$task_said  = array();
$task_clear = array();

foreach ( array( 'neither' => array( false, false ), 'people only' => array( true, false ), 'institutions only' => array( false, true ), 'both' => array( true, true ) ) as $task_state => $task_on ) {
	list( $GLOBALS['people_on_site'], $GLOBALS['institutions_on_site'] ) = $task_on;

	$task_html  = draw( $task_world );
	$task_card  = preg_match( '#<div class="wpcpm-card" id="wpcpm-syncs"><h2>(.*?)</h2>(.*?)</div>#s', $task_html, $task_found ) ? $task_found : array( '', '', '' );
	$task_tiles = counts_for( $task_world );

	$task_said[ $task_state ] = array(
		'lede'    => preg_match( '#<p class="wpcpm-lede">(.*?)</p>#s', $task_html, $task_found ) ? words_of( $task_found[1] ) : null,
		'cards'   => array_keys( cards_of( $task_html ) ),
		'heading' => words_of( $task_card[1] ),
		'column'  => preg_match( '#<thead><tr><th scope="col">(.*?)</th>#s', $task_card[2], $task_found ) ? words_of( $task_found[1] ) : null,
		'row'     => array_values( array_diff( array_column( rows_of( $task_card[2] ), 0 ), array( 'Students', 'Mentors', 'Outcome figures' ) ) ),
		'tile'    => isset( $task_tiles['syncs'] ) ? array( $task_tiles['syncs']['n'], $task_tiles['syncs']['label'] ) : null,
		'waiting' => array_values( array_filter( array_column( waiting_of( card( $task_html, 'Waiting for a decision' ) ), 2 ), static function ( $label ) { return 1 === preg_match( '/need/i', $label ); } ) ),
	);

	// Everything the screen draws, as a person reads it, searched for the word.
	$task_clear[ $task_state ] = 0 === preg_match( '/sync/i', words_of( $task_html ) );
}

unset( $GLOBALS['institutions_on_site'] );
$GLOBALS['people_on_site'] = true;
$GLOBALS['opts']           = $task_kept_opts;

$task_before = array(
	'lede'    => 'What waits for a decision, when each sync last ran and runs next, whether each tool can run, and the way to Settings.',
	'cards'   => array( 'Waiting for a decision', 'Syncs', 'Tools', 'Settings' ),
	'heading' => 'Syncs',
	'column'  => 'Sync',
	'row'     => array( 'Institutions' ),
	'tile'    => array( 1, 'Sync needs a look' ),
	'waiting' => array( 'Sync needs a look' ),
);

ck( 'the screen says sync, Syncs and Institutions until the site keeps both records; then its opening sentence says each scheduled task, the card is Scheduled tasks, its first column Task, the run\'s row Institutions check, and the waiting list counts a scheduled task that needs a look',
	$task_said,
	array(
		'neither'           => $task_before,
		'people only'       => $task_before,
		'institutions only' => $task_before,
		'both'              => array(
			'lede'    => 'What waits for a decision, when each scheduled task last ran and runs next, whether each tool can run, and the way to Settings.',
			'cards'   => array( 'Waiting for a decision', 'Scheduled tasks', 'Tools', 'Settings' ),
			'heading' => 'Scheduled tasks',
			'column'  => 'Task',
			'row'     => array( 'Institutions check' ),
			'tile'    => array( 1, 'Scheduled task needs a look' ),
			'waiting' => array( 'Scheduled task needs a look' ),
		),
	) );
ck( 'and once the site keeps both records nothing the screen draws says sync; in each other state it does',
	$task_clear,
	array( 'neither' => false, 'people only' => false, 'institutions only' => false, 'both' => true ) );

$GLOBALS['people_on_site'] = false;
unset( $GLOBALS['opts']['wpcpm_people_list'] );

$dashes = array();

foreach ( array( 'includes/class-wpcpm-overview.php', 'bin/test-overview.php', 'bin/stubs/overview-reads.php' ) as $relative ) {
	if ( ! is_file( WPCPM_PLUGIN_DIR . $relative ) || preg_match( '/\x{2013}|\x{2014}/u', (string) file_get_contents( WPCPM_PLUGIN_DIR . $relative ) ) ) {
		$dashes[] = $relative;
	}
}

ck( 'no dash but the plain hyphen in the screen, this suite or its stand-ins', $dashes, array() );

printf( "\n%s (%d checks)\n", $fail ? sprintf( '%d FAILED', $fail ) : 'ALL PASS', $total );
exit( $fail ? 1 : 0 );
