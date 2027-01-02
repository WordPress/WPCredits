<?php
/**
 * The Settings page of the Administrator Dashboard (1.123.144): the head, the links to its groups, the twenty-four cards and
 * what a Save says on its own card.
 *
 * What is pinned here and why:
 *
 * - **The page is whole.** Each of the twenty-four cards is drawn once, open, with one Save of its own, under its group's
 *   heading, and each link at the top leads to a group that is there.
 * - **One address for each card.** `card_url()` and `group_url()` lead to the dashboard while its page is published and to
 *   the same cards in wp-admin while it is not, and a Save comes back to the card it was pressed on.
 * - **A card says what its own Save did**, and no other card does; a setting that somebody else changed meanwhile is kept
 *   and named with a link to it; what was typed and refused is there to correct.
 * - **Who is emailed keeps an address nobody recognizes** (the live site's five lists hold one each): one with no account,
 *   and one whose account is no Administrator, are both in view, and a Save that changes nothing keeps them.
 * - **The sponsor tiers never publish the Partners page** (the owner, 30 December 2026): turning them on, off and on, or
 *   saving their card, leaves a page held back by hand where it is. The box on the page's own card makes it public, and
 *   only while the tiers are in use; no other card's Save does, whatever it posts.
 * - **A head says what is stored**: a list whose Save was refused keeps the old addresses in its head and the typed ones in
 *   its box.
 * - **The script** asks before a Save that would lose what was changed on another card (bin/js/settings-page.js).
 *
 * The settings, the flashes, the cards, the shared parts, the save handler, the Partners page and the tiers are the real
 * ones. The dashboard is stood in for by its page's address.
 *
 * Run from the plugin root:  php bin/test-settings-view.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', 'test' );
define( 'MONTH_IN_SECONDS', 2592000 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'OBJECT', 'OBJECT' );
define( 'SUBPAGE', 'https://example.test/administrator-dashboard/?wpcpm_view=settings' );
define( 'WEBHOOK', 'https://hooks.slack' . '.com/services/T0EXAMPLE/B0EXAMPLE/notarealsecretqzxj' );
define( 'IN_WP_ADMIN', 'https://example.test/wp-admin/admin.php?page=wpcpm-settings&tab=program' );

$GLOBALS['opts']       = array();
$GLOBALS['umeta']      = array();
$GLOBALS['hooked']     = array();
$GLOBALS['styles']     = array();
$GLOBALS['scripts']    = array();
$GLOBALS['caps']       = true;
$GLOBALS['uid']        = 1;
$GLOBALS['admin_side'] = false;
$GLOBALS['dashboard']  = 'https://example.test/administrator-dashboard/';

class WP_Error {
	private $code;
	private $message;
	public function __construct( $code = '', $message = '', $data = null ) { $this->code = $code; $this->message = $message; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return null; }
}
class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $roles = array();
	public function __construct( $id = 0, $name = '', $email = '' ) { $this->ID = $id; $this->display_name = $name; $this->user_email = $email; }
	public function exists() { return $this->ID > 0; }
}

$GLOBALS['users']  = array( 1 => new WP_User( 1, 'Ana Example', 'ana@example.org' ), 2 => new WP_User( 2, 'Bo Example', 'bo@example.org' ), 3 => new WP_User( 3, 'Mel Example', 'mel@example.org' ) );
$GLOBALS['manage'] = array( 1, 2 );

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8', false ); }
function esc_attr__( $s, $d = null ) { return esc_attr( $s ); }
function esc_url( $s ) { return str_replace( '&', '&#038;', (string) $s ); }
function esc_url_raw( $s, $protocols = null ) { return (string) $s; }
function esc_textarea( $s ) { return esc_html( $s ); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( (string) $s ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_html_class( $s ) { return preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $s ); }
function sanitize_email( $s ) { return trim( (string) $s ); }
function is_email( $s ) { return false !== filter_var( (string) $s, FILTER_VALIDATE_EMAIL ) ? $s : false; }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
function remove_accents( $s ) { return (string) $s; }
function wp_kses( $s, $allowed = array() ) { return strip_tags( (string) $s, '<code>' ); }
function wp_unslash( $v ) { return $v; }
function wp_slash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( (string) $u, $c ); }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function trailingslashit( $s ) { return rtrim( (string) $s, '/' ) . '/'; }
function number_format_i18n( $n, $d = 0 ) { return (string) $n; }
function wp_date( $format, $at = null ) { return gmdate( $format, null === $at ? time() : $at ); }
function current_time( $type, $gmt = 0 ) { return gmdate( 'Y-m-d H:i:s' ); }
function wp_timezone_string() { return 'UTC'; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function is_admin() { return $GLOBALS['admin_side']; }
function checked( $a, $b = true, $display = true ) { $s = (string) $a === (string) $b ? ' checked=\'checked\'' : ''; if ( $display ) { echo $s; } return $s; }
function selected( $a, $b = true, $display = true ) { $s = (string) $a === (string) $b ? ' selected=\'selected\'' : ''; if ( $display ) { echo $s; } return $s; }
function wp_create_nonce( $a = -1 ) { return 'nonce-' . $a; }
function wp_nonce_field( $a = -1, $n = '_wpnonce', $r = true, $e = true ) { printf( '<input type="hidden" name="%s" value="%s" />', $n, esc_attr( wp_create_nonce( $a ) ) ); }
function wp_referer_field( $e = true ) { return ''; }
/** Core's: a press without the nonce of its own action stops here. */
function check_admin_referer( $a = -1, $q = '_wpnonce' ) { if ( wp_create_nonce( $a ) !== ( $_POST[ $q ] ?? '' ) ) { throw new Exception( 'The link you followed has expired.' ); } return 1; }
function wp_style_is( $h, $l = 'enqueued' ) { return in_array( $h, $GLOBALS['styles'], true ); }
function wp_script_is( $h, $l = 'enqueued' ) { return in_array( $h, $GLOBALS['scripts'], true ); }
function wp_register_style( $h, ...$more ) { return true; }
function wp_enqueue_style( $h, ...$more ) { $GLOBALS['styles'][] = $h; }
function wp_register_script( $h, ...$more ) { return true; }
function wp_enqueue_script( $h, ...$more ) { $GLOBALS['scripts'][] = $h; }
function wp_localize_script( ...$more ) { return true; }
function wp_safe_redirect( $to ) { throw new Exception( $to ); }
function wp_die( $m = '' ) { throw new Exception( 'wp_die: ' . $m ); }
function get_current_user_id() { return $GLOBALS['uid']; }
function wp_get_current_user() { return $GLOBALS['users'][ $GLOBALS['uid'] ] ?? new WP_User( $GLOBALS['uid'] ); }
function get_users( $args = array() ) {
	return array_values( array_filter( $GLOBALS['users'], static function ( $user ) use ( $args ) { return empty( $args['capability'] ) || in_array( $user->ID, $GLOBALS['manage'], true ); } ) );
}
function current_user_can( $cap, ...$more ) { return $GLOBALS['caps']; }
function user_can( $user, $cap ) { return in_array( is_object( $user ) ? $user->ID : (int) $user, $GLOBALS['manage'], true ); }
function get_user_meta( $id, $k, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; return true; }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }
function get_transient( $k ) { return false; }
function set_transient( $k, $v, $ttl = 0 ) { return true; }
function delete_transient( $k ) { return true; }
function wp_doing_cron() { return false; }
function apply_filters( $hook, $value, ...$more ) { return $value; }
function add_filter( ...$more ) { return true; }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['hooked'][ $hook ][] = $callback; return true; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }

/** Core's order: the value is written, then the option's update action runs with both values. */
function update_option( $k, $v, $autoload = null ) {
	$before = get_option( $k );

	if ( $before === $v ) {
		return false;
	}

	$GLOBALS['opts'][ $k ] = $v;

	foreach ( $GLOBALS['hooked'][ 'update_option_' . $k ] ?? array() as $callback ) {
		call_user_func( $callback, $before, $v );
	}

	return true;
}

/** Nothing here asks Airtable; a call would be the failure. */
function wp_remote_request( $url, $args = array() ) { throw new Exception( 'Airtable was asked' ); }

require_once __DIR__ . '/stubs/add-query-arg.php';
require_once __DIR__ . '/stubs/posts.php';
require_once __DIR__ . '/stubs/browser-post.php';

function get_post_status( $id = 0 ) { return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ]->post_status : false; }
function get_permalink( $post = 0 ) { return 'https://example.test/?page_id=' . (int) ( is_object( $post ) ? $post->ID : $post ); }
function get_preview_post_link( $id = 0 ) { return 'https://example.test/?page_id=' . (int) $id . '&preview=true'; }
function get_page_by_path( $slug, $output = 'OBJECT', $type = 'page' ) {
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( $slug === $post->post_name && $type === $post->post_type ) {
			return $post;
		}
	}

	return null;
}

/** The record: the site keeps it, and nobody is on it. */
class WPCPM_People {
	public static function on_site() { return ! empty( WPCPM_Settings::get()['people_on_site'] ); }
	public static function counts_by_status( $source = '' ) { return array(); }
}
/** Who manages the program: the accounts that hold the capability, which Mel's does not. */
class WPCPM_Institutions {
	public static function managers() { return get_users( array( 'capability' => WPCPM_Roles::CAP_MANAGE ) ); }
}
class WPCPM_Administrators_Dashboard {
	public static function page_url() { return $GLOBALS['dashboard']; }
	public static function view_url( $view = 'overview' ) { return $GLOBALS['dashboard'] . '?wpcpm_view=' . $view; }
}
class WPCPM_Dashboards {
	public static function register_assets() {}
	public static function compare_names( $a, $b ) { return strcasecmp( (string) $a, (string) $b ); }
	public static function render_combo( array $args ) { printf( '<span>[combo %s]</span>', esc_html( $args['label'] ?? '' ) ); }
}

foreach ( array(
	'class-wpcpm-roles.php', 'class-wpcpm-settings.php', 'class-wpcpm-airtable.php', 'class-wpcpm-settings-choices.php', 'class-wpcpm-request.php', 'class-wpcpm-flash.php', 'class-wpcpm-program.php',
	'tracks/class-wpcpm-tracks.php', 'tracks/class-wpcpm-track-definition.php', 'modules/class-wpcpm-people-keys.php', 'modules/class-wpcpm-countries-added.php', 'modules/class-wpcpm-countries.php', 'modules/class-wpcpm-institution-areas.php', 'modules/class-wpcpm-institution-agreement.php',
	'modules/class-wpcpm-institution-talks.php', 'modules/class-wpcpm-people-switch.php', 'modules/class-wpcpm-sponsor-tiers.php', 'modules/class-wpcpm-sponsors-page.php',
	'class-wpcpm-form-errors.php', 'class-wpcpm-guide-jobs.php', 'class-wpcpm-icons.php', 'class-wpcpm-ui.php', 'class-wpcpm-dashboard-card.php', 'class-wpcpm-settings-rows.php', 'class-wpcpm-settings-screen.php',
	'class-wpcpm-admin-redirects.php', 'class-wpcpm-slack.php', 'tools/class-wpcpm-mentor-checker-slack.php', 'modules/class-wpcpm-mentor-checker-cards.php', 'modules/class-wpcpm-settings-cards.php', 'modules/class-wpcpm-settings-view.php',
	'modules/class-wpcpm-community-events.php', 'modules/class-wpcpm-community-groups.php', 'modules/class-wpcpm-community-events-card.php',
) as $file ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/' . $file;
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-spoken-languages.php';
require_once __DIR__ . '/stubs/help-quiet.php';

/** The reminders of the mentors' course: the card prints their sentence, and bin/test-mentor-reminders.php checks it. */
final class WPCPM_Mentor_Reminders {
	const SETTING = 'mentor_course_reminders';
	public static function sentence() { return 'If this were on, 12 people would get an email in the next daily run, on January 2, 2027.'; }
}

WPCPM_Sponsors_Page::init();
WPCPM_UI::set_live( array( 'administrator' ) );
WPCPM_UI::enter( 'administrator' );

$pass = 0;
$fail = 0;

/** One check. */
function ck( $label, $actual, $expected ) {
	global $pass, $fail;

	if ( $actual === $expected ) {
		++$pass;
		echo "ok   $label\n";
		return;
	}

	++$fail;
	echo "FAIL $label\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}

/** The site's settings, put as given, and nobody told anything yet. */
function store( array $settings = array() ) {
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]    = array_merge( WPCPM_Settings::defaults(), array( 'people_on_site' => true ), $settings );
	$GLOBALS['opts'][ WPCPM_Settings::OPT_VERSION ] = WPCPM_Settings::SETTINGS_VERSION;
	$GLOBALS['umeta']                               = array();
}

/** A page of Settings as the next request draws it, by the address's argument: a flash is remembered for the length of a request, by person. */
function page( $group = '', array $frame = array() ) {
	static $next = 900;

	$_GET = '' === $group ? array() : array( WPCPM_Settings_View::ARG_PAGE => $group );

	$from = $GLOBALS['uid'];
	++$next;
	$GLOBALS['umeta'][ $next ] = $GLOBALS['umeta'][ $from ] ?? array();
	$GLOBALS['uid']            = $next;

	ob_start();
	WPCPM_Settings_View::render( $frame );
	$html = (string) ob_get_clean();

	$GLOBALS['umeta'][ $from ] = $GLOBALS['umeta'][ $next ] ?? array();
	$GLOBALS['uid']            = $from;
	$_GET                      = array();

	return $html;
}

/** The page a card is on. */
function page_of( $set ) {
	return page( WPCPM_Settings_Cards::group_of( $set ) );
}

/** One card's markup. */
function card( $html, $set ) {
	$at = strpos( $html, '<section class="wpcpm-ui-fold-card wpcpm-ui-card wpcpm-settings__card" id="' . WPCPM_Settings_Cards::anchor( $set ) . '"' );

	return false === $at ? '' : substr( $html, $at, strpos( $html, '</section>', $at ) - $at );
}

/** What a card says over its form: tone => words, in order. */
function said( $card ) {
	preg_match_all( '#<p class="wpcpm-dashboard__message wpcpm-dashboard__message--(\w+)[^>]*>(.*?)</p>#s', $card, $found, PREG_SET_ORDER );

	return array_map( static function ( $message ) { return array( $message[1], html_entity_decode( strip_tags( $message[2] ), ENT_QUOTES ) ); }, $found );
}

/** Press a card's Save as it is drawn, with some answers changed; null leaves one out. */
function press( $set, array $changes = array(), $html = null ) {
	// The card's own form is its first: How answers are made has another after it, which rebuilds the index.
	$flat = array_filter( array_merge( browser_post( (string) strstr( card( null === $html ? page_of( $set ) : $html, $set ), '</form>', true ) ), $changes ), static function ( $value ) { return null !== $value; } );

	// PHP reads a name such as wpcpm_drawn[mentor_home] into a list of lists; the reader above gives it as it is written.
	parse_str( http_build_query( $flat ), $_POST );
	$_SERVER['REQUEST_METHOD'] = 'POST';

	try {
		( new WPCPM_Settings_Screen() )->handle_card_save();
	} catch ( Exception $e ) {
		$_POST = array();

		return $e->getMessage();
	}

	return 'no outcome';
}

/** The links to the guide on a page, by card: where each goes and what a screen reader hears. */
function guide_links( $html ) {
	$links = array();

	foreach ( cards_on( $html ) as $set ) {
		preg_match_all( '#<p class="wpcpm-ui-intro">[^<]+ <a class="wpcpm-job-link" href="([^"]+)">(.*?)</a></p>#', card( $html, $set ), $found, PREG_SET_ORDER );
		$links[ $set ] = array_map( static function ( $link ) { return array( $link[1], html_entity_decode( strip_tags( $link[2] ), ENT_QUOTES ) ); }, $found );
	}

	return $links;
}

echo "=== The guide ===\n";
store();
$guide_url = new ReflectionProperty( 'WPCPM_Guide_Jobs', 'guide_url' );

if ( PHP_VERSION_ID < 80100 ) {
	$guide_url->setAccessible( true );
}

ck( 'a site with no guide has no link to it', substr_count( page(), 'wpcpm-job-link' ), 0 );
$guide_page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Administrator guide', 'post_name' => 'administrator-guide' ) );
$guide_url->setValue( null, false );
$wrong = array();
foreach ( WPCPM_Settings_Cards::GROUPS as $group => $cards ) {
	foreach ( guide_links( page( $group ) ) as $set => $links ) {
		$anchor = WPCPM_Guide_Jobs::JOBS[ 'settings-' . $group ]['anchor'] ?? 'none';

		if ( array( array( 'https://example.test/?page_id=' . $guide_page . '#' . $anchor, 'How to do this: ' . WPCPM_Settings_Cards::titles()[ $set ] ) ) !== $links ) {
			$wrong[ $set ] = $links;
		}
	}
}
ck( 'each card\'s first line ends in a link to its page\'s part of the guide, named after the card', $wrong, array() );
unset( $GLOBALS['posts'][ $guide_page ] );
$guide_url->setValue( null, false );

echo "=== The pages ===\n";
store();
$html = page( '', array( 'page_name' => '<h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1>', 'messages' => static function () { echo '[the page\'s outcomes]'; } ) );
// The site keeps the record, so the card of Airtable's mentors is on no page.
$sets = array_values( array_diff( array_keys( WPCPM_Settings_Cards::titles() ), array( 'mentor-check-airtable' ) ) );

/** The cards a page draws, by set, in its order. */
function cards_on( $html ) {
	preg_match_all( '#<section class="wpcpm-ui-fold-card wpcpm-ui-card wpcpm-settings__card" id="([^"]+)"#', $html, $found );
	$anchors = array_combine( array_map( array( 'WPCPM_Settings_Cards', 'anchor' ), array_keys( WPCPM_Settings_Cards::titles() ) ), array_keys( WPCPM_Settings_Cards::titles() ) );

	return array_map( static function ( $anchor ) use ( $anchors ) { return $anchors[ $anchor ] ?? $anchor; }, $found[1] );
}

/** The row of links under the title: name => array( address, whether it is the page shown ). */
function links_of( $html ) {
	if ( 1 !== preg_match( '#<nav class="wpcpm-ui-pages" aria-label="Settings"><ul role="list">((?:<li><a href="[^"]+"(?: aria-current="page")?>[^<]+</a></li>)+)</ul></nav>#', $html, $row ) ) {
		return array();
	}

	preg_match_all( '#<li><a href="([^"]+)"( aria-current="page")?>([^<]+)</a></li>#', $row[1], $found, PREG_SET_ORDER );

	return array_combine( array_column( $found, 3 ), array_map( static function ( $link ) { return array( html_entity_decode( $link[1], ENT_QUOTES ), '' !== $link[2] ); }, $found ) );
}

ck( 'the head is the page\'s name, Settings, and how the page works; the page\'s outcomes follow it, and the page after them begins with the row of links',
	preg_match( '#^<header class="wpcpm-head"><div class="wpcpm-head__copy"><h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1><p class="wpcpm-head__title">Settings</p><p class="wpcpm-head__lede">Each card has its own Save, which changes what is on that card and nothing else\.</p></div></header>\[the page\'s outcomes\]<div class="wpcpm-settings" [^>]*><nav class="wpcpm-ui-pages"#s', $html ), 1 );
ck( 'the row is the shared part, with no markup or style of its own here', array_map( static function ( $file ) { return substr_count( (string) file_get_contents( WPCPM_PLUGIN_DIR . $file ), 'wpcpm-ui-pages' ); }, array( 'includes/modules/class-wpcpm-settings-cards.php', 'includes/modules/class-wpcpm-settings-view.php', 'assets/css/settings.css' ) ), array( 0, 0, 0 ) );

$groups = WPCPM_Settings_Cards::GROUPS;
$pages  = array_combine( array_keys( $groups ), array_map( 'page', array_keys( $groups ) ) );
$at     = static function ( $group ) { return SUBPAGE . ( 'forms' === $group ? '' : '&wpcpm_settings=' . $group ); };

$groups['mentors'] = array_values( array_diff( $groups['mentors'], array( 'mentor-check-airtable' ) ) );
ck( 'each group is a page of its own, with its own cards and no other\'s', array_map( 'cards_on', $pages ), $groups );
ck( 'every card is on one page, in the order of their names', array_merge( ...array_values( $groups ) ), $sets );
ck( 'the bare address is the first page, and so is one that names a page there is not', array( cards_on( $html ), cards_on( page( 'no-such-page' ) ) ), array( array( 'public-forms' ), array( 'public-forms' ) ) );
ck( 'the row names every page, each at its own address, Site checks last, and marks the one shown and no other',
	array_map( 'links_of', $pages ),
	array_map(
		static function ( $shown ) use ( $at ) {
			$row = array();
			foreach ( array( 'Public forms' => 'forms', 'Who is emailed' => 'emails', 'Students' => 'students', 'Mentors' => 'mentors', 'Institutions' => 'institutions', 'Areas' => 'areas', 'Sponsors' => 'sponsors', 'Need help? and AI Mentor' => 'help' ) as $name => $group ) { $row[ $name ] = array( $at( $group ), $group === $shown ); }
			$row['Site checks'] = array( $at( 'checks' ), false );
			return $row;
		},
		array_combine( array_keys( $groups ), array_keys( $groups ) )
	) );
ck( 'each page has a heading of its own for a screen reader, over its cards\'', array_map( static function ( $page ) { return preg_match_all( '#<h2 class="screen-reader-text">([^<]+)</h2>#', $page, $found ) === 1 ? $found[1][0] : ''; }, array_values( $pages ) ), array( 'Public forms', 'Who is emailed', 'Students', 'Mentors', 'Institutions', 'Areas', 'Sponsors', 'Need help? and AI Mentor' ) );

// Site checks holds no setting: the dashboard hands it its cards (1.123.148), and it is there only on the dashboard.
$checks = page( 'checks', array( 'messages' => static function () { echo '[the page\'s outcomes]'; }, 'checks' => static function () { echo '<div>[the cards]</div>'; } ) );
ck( 'Site checks: the page\'s head says what it is, the outcomes follow, then the row with its name marked alone, its heading for a screen reader and the cards handed to it; no card of a setting, and no Save', array(
	1 === preg_match( '#<p class="wpcpm-head__title">Settings</p><p class="wpcpm-head__lede">What the site checks about itself\. Overview says when something here needs a look\.</p></div></header>\[the page\'s outcomes\]<div class="wpcpm-settings"><nav class="wpcpm-ui-pages"#', $checks ),
	array_keys( array_filter( links_of( $checks ), static function ( $link ) { return $link[1]; } ) ),
	1 === preg_match( '#</nav><h2 class="screen-reader-text">Site checks</h2><div>\[the cards\]</div></div>$#', $checks ),
	array( cards_on( $checks ), substr_count( $checks, '<form' ) ),
), array( true, array( 'Site checks' ), true, array( array(), 0 ) ) );
ck( 'it has its address on the dashboard alone; while nothing hands it cards the first page is drawn', array( WPCPM_Settings_View::checks_url(), cards_on( page( 'checks' ) ) ), array( SUBPAGE . '&wpcpm_settings=checks', array( 'public-forms' ) ) );
$kept_dashboard       = $GLOBALS['dashboard'];
$GLOBALS['dashboard'] = '';
ck( 'and while the dashboard has no page there is no such page: no address, no name in the row', array( WPCPM_Settings_View::checks_url(), array_key_exists( 'Site checks', links_of( page( 'areas' ) ) ), WPCPM_Settings_View::is_checks() ), array( '', false, false ) );
$GLOBALS['dashboard'] = $kept_dashboard;
// The Partners page's card has a form only while there is something to press: here the tiers are off, so nothing can publish it.
ck( 'each card has one form, one Save and the set it saves; How answers are made has Rebuild the index besides, Public forms the country to add',
	array_map( static function ( $set ) use ( $pages ) { $card = card( $pages[ WPCPM_Settings_Cards::group_of( $set ) ], $set ); return array( substr_count( $card, '<form ' ), substr_count( $card, 'type="submit"' ), substr_count( $card, 'name="wpcpm_tab" value="' . $set . '"' ) ); }, array_combine( $sets, $sets ) ),
	array_merge( array_fill_keys( $sets, array( 1, 1, 1 ) ), array( 'partners-page' => array( 0, 0, 0 ), 'answer-models' => array( 2, 2, 1 ), 'public-forms' => array( 2, 2, 1 ) ) ) );
ck( 'no two parts of a page share an ID', array_filter( array_map( static function ( $page ) { preg_match_all( '# id="([^"]+)"#', $page, $ids ); return array_keys( array_filter( array_count_values( $ids[1] ), static function ( $n ) { return $n > 1; } ) ); }, $pages ) ), array() );
ck( 'it brings its own style and script', array( in_array( WPCPM_Settings_Cards::STYLE, $GLOBALS['styles'], true ), in_array( WPCPM_Settings_Cards::STYLE, $GLOBALS['scripts'], true ) ), array( true, true ) );
ck( 'no em or en dash, and Airtable is not named', array( preg_match( '/\x{2013}|\x{2014}/u', implode( '', $pages ) ), substr_count( implode( '', $pages ), 'Airtable' ) ), array( 0, 0 ) );

$GLOBALS['caps'] = false;
ck( 'somebody who does not manage the program is drawn nothing', page(), '' );
$GLOBALS['caps'] = true;

echo "=== What is closed says what it holds ===\n";
/** Whether a card can be closed, and whether it is: array( can, open, the line in its head ). */
function closed( $card ) {
	return 1 === preg_match( '#^<section [^>]*><details class="wpcpm-ui-fold"( open)?><summary class="wpcpm-ui-fold__head"><h3 [^>]*>[^<]+</h3>(?:<span class="wpcpm-ui-fold__phrase">([^<]*)</span>)?#', $card, $found ) ? array( true, ' open' === ( $found[1] ?? '' ), html_entity_decode( $found[2] ?? '', ENT_QUOTES ) ) : array( false, true, '' );
}

/** The lists of a card, by name: array( open, the line in its head ). */
function lists_of( $card ) {
	preg_match_all( '#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner"( open)?[^>]*><summary[^>]*><span class="wpcpm-ui-fold__lead"><span class="wpcpm-ui-fold__title">([^<]+)</span>(?:<span class="wpcpm-ui-fold__second">([^<]*)</span>)?#', $card, $found, PREG_SET_ORDER );

	return array_combine( array_column( $found, 2 ), array_map( static function ( $list ) { return array( ' open' === $list[1], html_entity_decode( $list[3] ?? '', ENT_QUOTES ) ); }, $found ) );
}

ck( 'six cards are closed, on the four pages that are long with them open, and each says its values in its head',
	array_filter( array_combine( $sets, array_map( static function ( $set ) use ( $pages ) { $state = closed( card( $pages[ WPCPM_Settings_Cards::group_of( $set ) ], $set ) ); return $state[0] ? $state : null; }, $sets ) ) ),
	array( 'quiet-students' => array( true, false, 'Daily list: Off' ), 'mentor-check-profiles' => array( true, false, 'Course: ' . WPCPM_Settings::defaults()['checker_course_title'] ), 'sponsor-tools' => array( true, false, 'Shown on the Student Report Card' ), 'community-events' => array( true, false, 'Off' ), 'sponsor-tiers' => array( true, false, 'Not in use' ), 'answer-models' => array( true, false, 'Google, 2 passages' ) ) );

$heads = array();
foreach ( array( array( 'student_flags_mode' => 'preview', 'student_quiet_days' => 21, 'tools_students' => true, 'tools_mentors' => true, 'sponsor_tiers_live' => true, 'sponsor_tier_grace_until' => '2027-01-31' ), array( 'student_flags_mode' => 'on', 'student_quiet_days' => 7, 'tools_students' => false, 'tools_mentors' => true ), array( 'tools_students' => false, 'tools_mentors' => false ) ) as $kept ) {
	store( $kept );
	$heads[] = array( closed( card( page( 'students' ), 'quiet-students' ) )[2], closed( card( page( 'sponsors' ), 'sponsor-tools' ) )[2], closed( card( page( 'sponsors' ), 'sponsor-tiers' ) )[2] );
}
ck( 'the head follows the values', $heads, array(
	array( 'Daily list: Preview, after 21 days', 'Shown on the Student Report Card and the Mentor Report Card', 'In use, grace date ' . WPCPM_Sponsor_Tiers::format_day( '2027-01-31' ) ),
	array( 'Daily list: On, after 7 days', 'Shown on the Mentor Report Card', 'Not in use' ),
	array( 'Daily list: Off', 'Shown nowhere', 'Not in use' ),
) );

store();
press( 'quiet-students', array( 'student_quiet_days' => '21' ) );
ck( 'a closed card opens by itself to say what its Save did, once', array( closed( $card = card( page( 'students' ), 'quiet-students' ) )[1], said( $card ), closed( card( page( 'students' ), 'quiet-students' ) )[1] ), array( true, array( array( 'success', '"Quiet students" is saved. It counts from now on.' ) ), false ) );
$drawn_before = page( 'students' );
WPCPM_Settings::patch( array( 'student_quiet_days' => 30 ) );
press( 'quiet-students', array( 'student_quiet_days' => '10' ), $drawn_before );
ck( 'and when it holds an answer that was not saved', array( closed( $card = card( page( 'students' ), 'quiet-students' ) )[1], count( said( $card ) ) ), array( true, 2 ) );
press( 'mentors-on-program' );
ck( 'and stays closed for another card\'s Save', closed( card( page( 'students' ), 'quiet-students' ) )[1], false );

store( array( 'student_statuses' => array( 'In Sensei', 'On hold' ), 'past_statuses' => array() ) );
$lists = lists_of( card( page( 'students' ), 'students-on-program' ) );
ck( 'the two lists of statuses are closed, and name what is ticked', $lists, array( 'Currently mentoring' => array( false, 'In Sensei, On hold' ), 'Past students' => array( false, 'None ticked' ) ) );
ck( 'and so is the list of the institutions a student can choose', array_key_first( lists_of( card( page_of( 'public-forms' ), 'public-forms' ) ) ), 'Institutions a student can choose' );
press( 'students-on-program', array( 'student_statuses' => array( '' ), 'past_statuses' => array( '' ) ) );
ck( 'a list the Save could not leave as it was sent opens by itself, and the other stays closed', array_column( lists_of( card( page( 'students' ), 'students-on-program' ) ), 0 ), array( true, false ) );

echo "=== One address for each card ===\n";
ck( 'a card, a group and the page, on the dashboard', array( WPCPM_Settings_View::card_url( 'public-forms' ), WPCPM_Settings_View::card_url( 'quiet-students' ), WPCPM_Settings_View::card_url( 'areas' ), WPCPM_Settings_View::group_url( 'mentors' ), WPCPM_Settings_View::group_url( 'forms' ), WPCPM_Settings_View::card_url( 'no-such-card' ), WPCPM_Settings_View::group_url( 'no-such-group' ) ), array( SUBPAGE . '#wpcpm-settings-public-forms', SUBPAGE . '&wpcpm_settings=students#wpcpm-settings-quiet-students', SUBPAGE . '&wpcpm_settings=areas#wpcpm-areas', SUBPAGE . '&wpcpm_settings=mentors', SUBPAGE, SUBPAGE, SUBPAGE ) );
ck( 'every card\'s address opens the page that draws it', array_filter( $sets, static function ( $set ) {
	preg_match( '/wpcpm_settings=([a-z]+)/', WPCPM_Settings_View::card_url( $set ), $named );
	return ! in_array( $set, cards_on( page( $named[1] ?? '' ) ), true );
} ), array() );
$GLOBALS['dashboard'] = '';
ck( 'and while the dashboard has no page, in wp-admin, where the same pages are', array( WPCPM_Settings_View::card_url( 'quiet-students' ), WPCPM_Settings_View::url(), array_column( links_of( page( 'areas' ) ), 0 )[5] ?? '' ), array( IN_WP_ADMIN . '&wpcpm_settings=students#wpcpm-settings-quiet-students', IN_WP_ADMIN, IN_WP_ADMIN . '&wpcpm_settings=areas' ) );
$GLOBALS['dashboard'] = 'https://example.test/administrator-dashboard/';

// A server never sees an address's anchor, so the page tells its script where a card that is not on it is: an old link to
// the areas arrives at Institutions, whose tab held them.
preg_match( '#data-wpcpm-elsewhere="([^"]*)"#', $pages['institutions'], $elsewhere );
$elsewhere = json_decode( html_entity_decode( $elsewhere[1] ?? '', ENT_QUOTES ), true );
ck( 'a page knows where the cards it does not draw are, by the anchors old links name, and says nothing of its own',
	array( $elsewhere['wpcpm-areas'] ?? '', $elsewhere['cohort-planning'] ?? '', count( (array) $elsewhere ), array_key_exists( 'wpcpm-settings-school-accounts', (array) $elsewhere ) ),
	array( WPCPM_Settings_View::card_url( 'areas' ), WPCPM_Settings_View::card_url( 'mentors-on-program' ), 22, false ) );

echo "=== A Save, and what its card says ===\n";
store( array( 'students_per_mentor' => 3 ) );
$back = press( 'mentors-on-program', array( 'students_per_mentor' => '5' ) );
$html = page( 'mentors' );
ck( 'the Save writes, and comes back to its card', array( WPCPM_Settings::get()['students_per_mentor'], $back ), array( 5, SUBPAGE . '&wpcpm_settings=mentors#wpcpm-settings-mentors-on-program' ) );
ck( 'which says it is saved, and no other card says anything', array_filter( array_combine( $sets, array_map( static function ( $set ) use ( $html ) { return said( card( $html, $set ) ); }, $sets ) ) ), array( 'mentors-on-program' => array( array( 'success', '"Mentors on the program" is saved. It counts from now on.' ) ) ) );
ck( 'once', said( page( 'mentors' ) ), array() );

$drawn_before = page( 'mentors' );
WPCPM_Settings::patch( array( 'students_per_mentor' => 7 ) );
press( 'mentors-on-program', array( 'students_per_mentor' => '4', 'on_inactive' => 'keep' ), $drawn_before );
$card = card( page_of( 'mentors-on-program' ), 'mentors-on-program' );
ck( 'a setting another Administrator changed after the page was drawn keeps their value, and the rest is saved', array( WPCPM_Settings::get()['students_per_mentor'], WPCPM_Settings::get()['on_inactive'] ), array( 7, 'keep' ) );
ck( 'and the card says so, names the setting, links to it and shows the value there now',
	array( said( $card ), substr_count( $card, 'href="#wpcpm-setting-students_per_mentor"' ), preg_match( '#<input[^>]*name="students_per_mentor"[^>]*value="7"#', $card ) ),
	array( array( array( 'warning', 'Some of "Mentors on the program" was not saved, because it was changed elsewhere meanwhile. It is named here. The rest is saved.' ), array( 'warning', 'Students per mentor: Changed elsewhere after this page was opened, so the value saved then is shown and yours was not saved. Check it, and save again if yours should win.' ) ), 1, 1 ) );

store( array( 'mentor_course_link' => 'https://learn.example.org/invite' ) );
press( 'mentor-applications', array( 'mentor_course_link' => 'learn.example.org' ) );
$card = card( page_of( 'mentor-applications' ), 'mentor-applications' );
ck( 'an answer that cannot be saved is there to correct, with why, and the stored one stays', array( WPCPM_Settings::get()['mentor_course_link'], preg_match( '#<input[^>]*name="mentor_course_link"[^>]*value="learn\.example\.org"#', $card ), count( said( $card ) ), 1 === substr_count( $card, 'href="#wpcpm-setting-mentor_course_link"' ) ), array( 'https://learn.example.org/invite', 1, 2, true ) );
ck( 'and the card says first that some was not saved, what to do, and that the rest is saved', said( $card )[0] ?? array(), array( 'warning', 'Some of "Mentor applications" was not saved. Correct what is named here and save again. The rest is saved.' ) );

$_POST = array( WPCPM_Settings_Screen::SETTINGS_NONCE => wp_create_nonce( WPCPM_Settings_Screen::SETTINGS_NONCE ), 'wpcpm_tab' => 'institutions', 'report_autodraft_grace_days' => '9' );
store();
try {
	( new WPCPM_Settings_Screen() )->handle_settings_save();
	$back = 'no outcome';
} catch ( Exception $e ) {
	$back = $e->getMessage();
}
$_POST = array();
$html  = page( 'institutions' );
ck( 'a form of an old tab, pressed after the release, writes nothing and comes to the group its settings are in, which says so',
	array( WPCPM_Settings::get()['report_autodraft_grace_days'], $back, said( $html ) ),
	array( WPCPM_Settings::defaults()['report_autodraft_grace_days'], SUBPAGE . '&wpcpm_settings=institutions', array( array( 'error', 'Nothing was saved: that page was opened before its settings moved here. Make your change in the card below and press its Save.' ) ) ) );

echo "=== Areas: who follows a change ===\n";
$areas = card( page( 'areas' ), 'areas' );
$new   = 'A change counts for institutions that arrive from now on, and for those that have no Administrator yet. One that already has an Administrator keeps them';
ck( 'over the regions, before anything is changed: an institution that has an Administrator keeps them; while there is no Partnerships page, no way there', array(
	strpos( $areas, $new . '.</p>' ) > 0 && strpos( $areas, $new ) < strpos( $areas, '<form' ),
	substr_count( $areas, 'from now on' ),
	false !== strpos( $areas, 'wpcpm-ui-consequence' ),
), array( true, 1, false ) );
if ( true ) {
	/** Partnerships, as the card asks for it. */
	class WPCPM_Institution_Talks_View {
		const ARG_WHO = 'wpcpm_talks_who';
		const ALL     = 'all';
		public static function shown() {
			return true;
		}
	}
}
$areas = card( page( 'areas' ), 'areas' );
ck( 'and with Partnerships the way to change those, all of them listed', strpos( $areas, $new . ': change that in <a href="https://example.test/administrator-dashboard/?wpcpm_view=talks&#038;wpcpm_talks_who=all">Partnerships</a>.</p>' ) > 0, true );

echo "=== Who is emailed ===\n";
// Mel has an account and is no Administrator; nobody has the other address.
$lists = array( 'student_interest_notify' => 'office@example.org', 'mentor_notify' => 'mel@example.org', 'agreement_notify' => 'office@example.org', 'report_notify' => 'office@example.org', 'sponsor_notify' => 'bo@example.org' );
store( $lists );
$card = card( page_of( 'who-is-emailed' ), 'who-is-emailed' );
$post = browser_post( $card );
ck( 'an address with no account, and one whose account is no Administrator, are in view under Other addresses; an Administrator\'s is their box',
	array( $post['student_interest_notify'], $post['mentor_notify'], $post['sponsor_notify'], substr_count( $card, 'Other addresses</label>' ) ),
	array( array( 'office@example.org' ), array( 'mel@example.org' ), array( 'bo@example.org', '' ), 5 ) );
ck( 'each list is closed and says who is emailed: an address as it is, an Administrator by name', array_values( lists_of( $card ) ), array( array( false, 'office@example.org' ), array( false, 'mel@example.org' ), array( false, 'office@example.org' ), array( false, 'office@example.org' ), array( false, 'Bo Example' ) ) );
ck( 'each holds the box for every Administrator, a box for each of them, and the line for anybody else, and no fold of its own', array( substr_count( $card, '>Every Administrator</span>' ), substr_count( $card, '<details' ) ), array( 5, 5 ) );
ck( 'none of the five says it goes to every Administrator', array_intersect_key( $post, array_flip( array_map( static function ( $list ) { return $list . WPCPM_Settings::EVERYONE_SUFFIX; }, array_keys( $lists ) ) ) ), array() );
$before = WPCPM_Settings::get();
press( 'who-is-emailed' );
ck( 'and a Save that changes nothing keeps every one of them exactly, and everything else', WPCPM_Settings::get(), $before );
press( 'who-is-emailed', array( 'report_notify' => array( 'bo@example.org', '' ) ) );
ck( 'as does a Save that changes one of them', array_intersect_key( WPCPM_Settings::get(), $lists ), array_merge( array_intersect_key( WPCPM_Settings::defaults(), $lists ), $lists, array( 'report_notify' => 'bo@example.org' ) ) );

// A box is named by the person, and the address stands under the name, so the two are told apart at a glance and by ear.
preg_match_all( '#<label class="wpcpm-ui-choice" for="([^"]+)"><input ([^>]*)><span class="wpcpm-ui-choice__text"><span class="wpcpm-ui-choice__words" id="([^"]+)">([^<]*)</span><span class="wpcpm-ui-choice__hint wpcpm-ui-choice__address" id="([^"]+)">(.*?)</span></span></label>#', substr( $card, 0, strpos( $card, '</details>' ) ), $boxes, PREG_SET_ORDER );
ck( 'an Administrator\'s box is their name, and under it, on a line of its own, their address, which can break after the @ and after a dot and nowhere else',
	array_map( static function ( $box ) { return array( $box[4], $box[6], false !== strpos( $box[2], 'aria-labelledby="' . $box[3] . '"' ) && false !== strpos( $box[2], 'aria-describedby="' . $box[5] . '"' ), attrs( $box[2] )['value'] ); }, $boxes ),
	array( array( 'Ana Example', 'ana@<wbr>example.<wbr>org', true, 'ana@example.org' ), array( 'Bo Example', 'bo@<wbr>example.<wbr>org', true, 'bo@example.org' ) ) );
ck( 'the box for every Administrator says what then is not used, and the line how to write several', array( substr_count( $card, '>While this is ticked, the names and addresses under it are not used.</span>' ), substr_count( $card, '>Separate addresses with a comma.</p>' ) ), array( 5, 5 ) );

// Refused: the head is what is stored, and only the box holds what was typed.
store( array( 'report_notify' => 'bo@example.org' ) );
press( 'who-is-emailed', array( 'report_notify' => array( 'desk@example.org, typo@' ), 'sponsor_notify' . WPCPM_Settings::EVERYONE_SUFFIX => null, 'sponsor_notify' => array( 'wrong@' ) ) );
$card = card( page_of( 'who-is-emailed' ), 'who-is-emailed' );
$post = browser_post( $card );
ck( 'a refused list does not look saved: its head says who is emailed now, and its box holds what was typed',
	array( array( WPCPM_Settings::get()['report_notify'], WPCPM_Settings::get()['sponsor_notify'] ), array_values( lists_of( $card ) ), $post['report_notify'], $post['sponsor_notify'] ),
	array( array( 'bo@example.org', '' ), array( array( false, 'Every Administrator' ), array( false, 'Every Administrator' ), array( false, 'Every Administrator' ), array( true, 'Bo Example' ), array( true, 'Every Administrator' ) ), array( 'desk@example.org, typo@' ), array( 'wrong@' ) ) );
ck( 'and the card names each of the two', array_column( said( $card ), 0 ), array( 'warning', 'error', 'error' ) );

// The same for a list to tick: no list a person ticks is refused whole today, so the refusal is put there by hand.
store( array( 'student_statuses' => array( 'In Sensei' ), 'past_statuses' => array( 'On hold' ) ) );
WPCPM_Flash::keep( WPCPM_Settings_Screen::kept_form( 'students-on-program' ), array( 'past_statuses' => array( 'Typed status' ) ), array( 'past_statuses' => 'Not saved.' ) );
$card = card( page( 'students' ), 'students-on-program' );
ck( 'and so for a list to tick: the head names what is stored, the boxes hold what was ticked', array( lists_of( $card )['Past students'] ?? array(), array_values( array_filter( browser_post( $card )['past_statuses'] ) ) ), array( array( true, 'On hold' ), array( 'Typed status' ) ) );

echo "=== Emails to students and mentors ===\n";
store( $lists );
$html = page( 'emails' );
ck( 'the two emails have a card of their own, after the lists', array( cards_on( $html ), 1 === substr_count( $html, '>Emails to students and mentors<' ), array_keys( array_intersect_key( browser_post( card( $html, 'who-is-emailed' ) ), array_flip( array( 'send_welcome_email', 'mentor_assigned_email' ) ) ) ) ), array( array( 'who-is-emailed', 'student-mentor-emails', 'mail-contact' ), true, array() ) );
$before = WPCPM_Settings::get();
press( 'student-mentor-emails', array_merge( array( 'send_welcome_email' => '1', 'mentor_assigned_email' => null ), array_fill_keys( array_keys( $lists ), array( 'other@example.org' ) ) ) );
ck( 'its Save stores the two, and leaves the lists, though its request holds them', WPCPM_Settings::get(), array_merge( $before, array( 'send_welcome_email' => true, 'mentor_assigned_email' => false ) ) );
$before = WPCPM_Settings::get();
press( 'who-is-emailed', array( 'sponsor_notify' => array( 'ana@example.org', '' ), 'send_welcome_email' => null, 'mentor_assigned_email' => '1' ) );
ck( 'and the Save of the lists leaves the two', WPCPM_Settings::get(), array_merge( $before, array( 'sponsor_notify' => 'ana@example.org' ) ) );

echo "=== Contact address in emails ===\n";
store( array_merge( $lists, array( 'mail_contact' => 'programs@example.test' ) ) );
$card = card( page( 'emails' ), 'mail-contact' );
$posts = browser_post( $card );
ck( 'the contact address has a card of its own, third on the page, with the words it had and what its Save does', array(
	1 === substr_count( $card, '>Contact address in emails</h3>' ),
	false !== strpos( $card, 'The address every email names for questions, in its signature and footer.' ),
	false !== strpos( $card, 'A mailbox the Administrators read; left empty, the footer leaves out the sentence that names it.' ),
	false !== strpos( $card, 'It counts from the next email on. Saving sends nothing.' ),
	$posts['mail_contact'] ?? null,
	array_values( array_intersect( array_keys( $posts ), array_keys( WPCPM_Settings::defaults() ) ) ),
	WPCPM_Settings::scope_keys( 'mail-contact' ),
), array( true, true, true, true, 'programs@example.test', array( 'mail_contact' ), array( 'mail_contact' ) ) );
$before = WPCPM_Settings::get();
$back   = press( 'mail-contact', array_merge( array( 'mail_contact' => ' desk@example.test ', 'send_welcome_email' => '1' ), array_fill_keys( array_keys( $lists ), array( 'other@example.org' ) ) ) );
ck( 'its Save stores the address and no other setting, though its request holds more, and comes back to the card', array( WPCPM_Settings::get(), $back ), array( array_merge( $before, array( 'mail_contact' => 'desk@example.test' ) ), SUBPAGE . '&wpcpm_settings=emails#wpcpm-settings-mail-contact' ) );
press( 'mail-contact', array( 'mail_contact' => 'desk@' ) );
$card = card( page( 'emails' ), 'mail-contact' );
ck( 'one that is no address is there to correct, with why, and the stored one stays', array( WPCPM_Settings::get()['mail_contact'], browser_post( $card )['mail_contact'] ?? null, false !== strpos( $card, 'Enter one email address, such as program@example.org, or leave the box empty to name none. The address saved before was kept.' ) ), array( 'desk@example.test', 'desk@', true ) );
press( 'mail-contact', array( 'mail_contact' => '' ) );
ck( 'and an empty one names none', WPCPM_Settings::get()['mail_contact'], '' );

// The form the Emails tool's own screen drew, on a page opened before the release.
store( array( 'mail_contact' => 'programs@example.test' ) );
$before = WPCPM_Settings::get();
$_POST  = array( WPCPM_Settings_Screen::SETTINGS_NONCE => wp_create_nonce( WPCPM_Settings_Screen::SETTINGS_NONCE ), 'wpcpm_tab' => 'tool:emails', 'mail_contact' => 'typed@example.test' );
try {
	( new WPCPM_Settings_Screen() )->handle_settings_save();
	$back = 'no outcome';
} catch ( Exception $e ) {
	$back = $e->getMessage();
}
$_POST = array();
ck( 'the Emails tool\'s old form of it changes nothing, and comes to the page that has the card, which says so',
	array( WPCPM_Settings::get(), WPCPM_Settings::scope_keys( 'tool:emails' ), $back, said( page( 'emails' ) ) ),
	array( $before, null, SUBPAGE . '&wpcpm_settings=emails', array( array( 'error', 'Nothing was saved: that page was opened before its settings moved here. Make your change in the card below and press its Save.' ) ) ) );

echo "=== Every card's Save, pressed with nothing changed ===\n";
$moved = array();
foreach ( $sets as $set ) {
	store( array( 'sponsor_tiers_live' => true, 'send_welcome_email' => true, 'tools_mentors' => true, 'student_flags_mode' => 'on', 'mentor_course_link' => 'https://learn.example.org/invite', 'checker_cron_enabled' => true, 'checker_skip_airtable' => true, 'checker_slack_webhook' => WEBHOOK, 'checker_max_pages' => 7 ) );
	$before = WPCPM_Settings::get();
	$back   = press( $set );

	if ( WPCPM_Settings::get() !== $before || WPCPM_Settings_View::card_url( $set ) !== $back ) { $moved[ $set ] = $back; }
}
ck( 'each of the twenty-three leaves every setting as it was, and comes back to its card', array( count( $sets ), $moved ), array( 23, array() ) );

echo "=== The Mentor Status Checker's cards ===\n";
store();
$html = page( 'mentors' );
$own  = array( 'mentor-check', 'mentor-check-slack', 'mentor-check-profiles', 'mentor-check-airtable' );
$held = array();
foreach ( WPCPM_Settings::scopes() as $set => $keys ) {
	foreach ( preg_grep( '/^checker_/', $keys ) as $key ) { $held[ $key ][] = $set; }
}
ck( 'each of the fifteen settings of the checker is on one card and in no other set', array( count( $held ), array_values( array_unique( array_map( 'count', $held ) ) ), array_values( array_unique( array_merge( ...array_values( $held ) ) ) ) ), array( 15, array( 1 ), $own ) );
$on_the_card = array();
foreach ( array_diff( $own, array( 'mentor-check-airtable' ) ) as $set ) {
	$posted = array_intersect( array_keys( browser_post( preg_replace( '/ type="checkbox"/', ' type="hidden"', card( $html, $set ) ) ) ), array_keys( WPCPM_Settings::defaults() ) );
	sort( $posted );
	$keys = WPCPM_Settings::scope_keys( $set );
	sort( $keys );
	if ( $keys !== $posted ) { $on_the_card[ $set ] = $posted; }
}
ck( 'each card holds the control of each setting of its set, and of no other', $on_the_card, array() );
ck( 'where the site keeps the record nothing on the page speaks of mentors in Airtable, and the card that does is on no page', array( substr_count( $html, 'Airtable' ), in_array( 'mentor-check-airtable', cards_on( $html ), true ) ), array( 0, false ) );
store( array( 'people_on_site' => false ) );
ck( 'where Airtable keeps it, the card is on the page, after the other three', array_slice( cards_on( page( 'mentors' ) ), 2 ), $own );

// Each value is put, changed and saved through its own card, with every other setting of the checker left as it was.
$as_kept = array( 'checker_cron_enabled' => true, 'checker_cron_promotes' => true, 'checker_slack_webhook' => WEBHOOK, 'checker_slack_channel' => '#mentors', 'checker_course_title' => 'Course Example', 'checker_course_slug' => 'course-example', 'checker_completion_phrase' => 'has completed', 'checker_timeline_filter' => 'all', 'checker_max_pages' => 7, 'checker_batch_size' => 3, 'checker_request_delay' => 40, 'checker_cache_ttl' => 60, 'checker_source_status' => 'Vetted - positive', 'checker_target_status' => 'Active', 'checker_skip_airtable' => true );
$changed = array( 'checker_cron_enabled' => null, 'checker_cron_promotes' => null, 'checker_slack_webhook' => WEBHOOK . 'B', 'checker_slack_channel' => '#new', 'checker_course_title' => 'Another Example', 'checker_course_slug' => 'another-example', 'checker_completion_phrase' => 'finished', 'checker_timeline_filter' => 'meta', 'checker_max_pages' => '8', 'checker_batch_size' => '4', 'checker_request_delay' => '50', 'checker_cache_ttl' => '70', 'checker_source_status' => 'Vetted - other', 'checker_target_status' => 'Mentoring', 'checker_skip_airtable' => null );
$saved   = array();
$others  = array();
foreach ( $held as $key => $sets_of ) {
	store( array_merge( $as_kept, array( 'people_on_site' => false ) ) );
	$before = WPCPM_Settings::get();
	press( $sets_of[0], array( $key => $changed[ $key ] ) );
	$now           = WPCPM_Settings::get();
	$saved[ $key ] = $now[ $key ];
	unset( $before[ $key ], $now[ $key ] );
	if ( $before !== $now ) { $others[] = $key; }
}
ck( 'each of the fifteen is saved by its card', array_map( 'strval', $saved ), array_map( 'strval', array_replace( array_flip( array_keys( $held ) ), $changed ) ) );
ck( 'and a Save that changes one leaves every other setting of the plugin as it was, the switches of the other cards among them', $others, array() );

// The webhook is a secret: whether one is saved is said, and nothing of it is drawn.
store( array( 'checker_slack_webhook' => WEBHOOK ) );
$with = card( page( 'mentors' ), 'mentor-check-slack' );
store();
$without = card( page( 'mentors' ), 'mentor-check-slack' );
ck( 'the Slack card says whether a webhook is saved', array( 1 === preg_match( '#<span class="wpcpm-status[^"]*">Webhook saved</span>#', $with ), 1 === preg_match( '#<span class="wpcpm-status[^"]*">No webhook</span>#', $without ), substr_count( $without, 'Webhook saved' ) ), array( true, true, 0 ) );
ck( 'and holds no part of it: not the address, not its last letters, not a mask', array( strpos( $with, 'T0EXAMPLE' ), strpos( $with, substr( WEBHOOK, -4 ) ), strpos( $with, "\u{2022}" ), browser_post( $with )['checker_slack_webhook'] ), array( false, false, false, '' ) );
store( array( 'checker_slack_webhook' => WEBHOOK ) );
press( 'mentor-check-slack', array( 'checker_slack_webhook' => '' ) );
$blank = WPCPM_Settings::get()['checker_slack_webhook'];
press( 'mentor-check-slack', array( 'checker_slack_webhook' => 'https://example.org/hook' ) );
$wrong = WPCPM_Settings::get()['checker_slack_webhook'];
$card  = card( page( 'mentors' ), 'mentor-check-slack' );
press( 'mentor-check-slack', array( 'checker_slack_webhook' => 'remove' ) );
ck( 'left blank it stays, a wrong address is refused and not drawn back, and the word remove takes it away', array( $blank, $wrong, array_column( said( $card ), 0 ), strpos( $card, 'example.org/hook' ), WPCPM_Settings::get()['checker_slack_webhook'] ), array( WEBHOOK, WEBHOOK, array( 'warning', 'error' ), false, '' ) );

store();
$_POST = array( WPCPM_Settings_Screen::SETTINGS_NONCE => wp_create_nonce( WPCPM_Settings_Screen::SETTINGS_NONCE ), 'wpcpm_tab' => 'tool:mentor-status-checker', 'checker_course_title' => 'Typed before the move' );
try {
	( new WPCPM_Settings_Screen() )->handle_settings_save();
	$back = 'no outcome';
} catch ( Exception $e ) {
	$back = $e->getMessage();
}
$_POST = array();
ck( 'the form of the checker\'s old screen, pressed after the move, writes nothing and comes to the page Mentors, which says so',
	array( WPCPM_Settings::get()['checker_course_title'], $back, array_column( said( page( 'mentors' ) ), 0 ) ),
	array( WPCPM_Settings::defaults()['checker_course_title'], SUBPAGE . '&wpcpm_settings=mentors', array( 'error' ) ) );
// The old screen's address is no page any more, so WordPress refuses it before any handler of a form runs: the redirect answers.
$answers = array();
foreach ( preg_grep( '#^tool:#', array_keys( WPCPM_Settings_Screen::MOVED_TABS ) ) as $scope ) {
	$_POST                  = array( WPCPM_Settings_Screen::SETTINGS_NONCE => wp_create_nonce( WPCPM_Settings_Screen::SETTINGS_NONCE ), 'wpcpm_tab' => $scope, 'checker_course_title' => 'Typed before the move' );
	$_GET                   = array( 'page' => 'wpcpm-tool-' . substr( $scope, 5 ) );
	$GLOBALS['plugin_page'] = $_GET['page'];
	try {
		WPCPM_Admin_Redirects::handle_denied_page();
		$back = 'no outcome';
	} catch ( Exception $e ) {
		$back = $e->getMessage();
	}
	$_POST             = array();
	$_GET              = array();
	$answers[ $scope ] = array( $back, said( page( WPCPM_Settings_Screen::MOVED_TABS[ $scope ] ) )[0] ?? array() );
}
unset( $GLOBALS['plugin_page'] );
$why = array( 'error', 'Nothing was saved: that page was opened before its settings moved here. Make your change in the card below and press its Save.' );
ck( '  and so it is when it is posted to the old address, for every tool whose settings moved', array( $answers, WPCPM_Settings::get()['checker_course_title'] ), array( array( 'tool:emails' => array( SUBPAGE . '&wpcpm_settings=emails', $why ), 'tool:handbook' => array( SUBPAGE . '&wpcpm_settings=help', $why ), 'tool:mentor-status-checker' => array( SUBPAGE . '&wpcpm_settings=mentors', $why ) ), WPCPM_Settings::defaults()['checker_course_title'] ) );
ck( 'the first of the four leads to the checker\'s own page', substr_count( card( page( 'mentors' ), 'mentor-check' ), '<a href="' . esc_url( WPCPM_Mentor_Checker_Cards::page_url() ) . '">' ), 1 );
$way = preg_match( '#href="([^"]+)"#', WPCPM_Settings_View::link( WPCPM_Mentor_Checker_Cards::DAILY, 'Settings of the check' ), $m ) ? wp_parse_url( html_entity_decode( $m[1] ) ) : array();
parse_str( (string) ( $way['query'] ?? '' ), $asked );
ck( '  and the checker\'s link comes back to that card, open, on the page the link names', array( $asked[ WPCPM_Settings_View::ARG_PAGE ] ?? '', preg_match( '#<(?!details)[^>]* id="' . preg_quote( (string) ( $way['fragment'] ?? '-' ), '#' ) . '"#', page( 'mentors' ) ), 'wpcpm-settings-mentor-check' === ( $way['fragment'] ?? '' ) ), array( 'mentors', 1, true ) );

echo "=== The sponsor tiers and the Partners page ===\n";
/** Who may read a page, as its Program access box says: everybody, unless a check gives the page another level. */
class WPCPM_Content_Access {
	public static function get_level( $post ) {
		return $GLOBALS['access'][ $post instanceof WP_Post ? $post->ID : (int) $post ] ?? 'public';
	}
}

/** The Partners page, there with a status, or not there at all. */
function partners_page( $status ) {
	$GLOBALS['posts'] = array();
	unset( $GLOBALS['opts'][ WPCPM_Sponsors_Page::OPT_PAGE ] );

	if ( '' !== $status ) {
		$GLOBALS['opts'][ WPCPM_Sponsors_Page::OPT_PAGE ] = wp_insert_post( array( 'post_type' => 'page', 'post_status' => $status, 'post_title' => 'Partners', 'post_name' => 'partners' ) );
	}
}

/** Its status now, '' for no page. */
function partners_status() {
	return WPCPM_Sponsors_Page::page_id() > 0 ? (string) get_post_status( WPCPM_Sponsors_Page::page_id() ) : '';
}

const PUBLISH_NOW = WPCPM_Settings_Screen::PUBLISH_PARTNERS;

/** What the page's card holds: its state's tag and sentence, the words of its link, whether it has the box, whether it has a Save, and any other line. */
function partners_card( $card ) {
	preg_match( '#<p class="wpcpm-ui-intro wpcpm-settings__state"><span class="wpcpm-status[^"]*">([^<]+)</span> ([^<]+)</p>#', $card, $state );
	preg_match( '#<p class="wpcpm-settings__page"><a href="[^"]+">([^<]+)#', $card, $link );
	preg_match( '#<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">(.*?)</p>#', $card, $line );

	return array(
		'state' => html_entity_decode( $state[1] ?? '', ENT_QUOTES ),
		'says'  => html_entity_decode( $state[2] ?? '', ENT_QUOTES ),
		'link'  => html_entity_decode( $link[1] ?? '', ENT_QUOTES ),
		'box'   => preg_match( '#<input type="checkbox"[^>]*name="' . PUBLISH_NOW . '"[^>]*>#', $card, $box ) ? ( false === strpos( $box[0], 'checked' ) ? 'not ticked' : 'ticked' ) : '',
		'save'  => substr_count( $card, 'type="submit"' ),
		'line'  => html_entity_decode( strip_tags( $line[1] ?? '' ), ENT_QUOTES ),
	);
}

/** The Sponsors page's two last cards as they are now: what the tiers' says, what the page's says, and what the page's holds. */
function tiers_and_page() {
	$html = page( 'sponsors' );

	return array( said( card( $html, 'sponsor-tiers' ) ), said( card( $html, 'partners-page' ) ), partners_card( card( $html, 'partners-page' ) ) );
}

const TIERS_SAVED = array( 'success', '"Sponsor tiers" is saved. It counts from now on.' );
const NOT_PUBLIC  = 'Not public';
const NO_BOX      = array( 'box' => '', 'save' => 0 );
const A_BOX       = array( 'box' => 'not ticked', 'save' => 1, 'line' => '' );
const LOOK        = 'Look at it before you publish it';
const ONLY_WHILE  = 'It can be public only while "Use the sponsor tiers" is ticked, under Sponsor tiers.';

// As the live site is: the tiers in use, and the page held back by hand.
store( array( 'sponsor_tiers_live' => true, 'sponsor_tier_grace_until' => '2026-12-31' ) );
partners_page( 'pending' );
$before = WPCPM_Settings::get();
$html   = page( 'sponsors' );
$card   = card( $html, 'partners-page' );
ck( 'the Partners page has a card of its own, after the tiers\', whose card no longer speaks of publishing it', array( array_slice( cards_on( $html ), -2 ), substr_count( card( $html, 'sponsor-tiers' ), 'Publish' ) ), array( array( 'sponsor-tiers', 'partners-page' ), 0 ) );
ck( 'held back, it says it is not public, links to it and offers the box, not ticked, with a Save of its own', partners_card( $card ), array( 'state' => NOT_PUBLIC, 'says' => 'Visitors cannot read it. It is waiting for review.', 'link' => LOOK ) + A_BOX );
$order = array_map( static function ( $part ) use ( $card ) { return strpos( $card, $part ); }, array( 'wpcpm-settings__state', 'class="wpcpm-settings__page"', 'name="' . PUBLISH_NOW . '"', 'type="submit"' ) );
$sorted = $order;
sort( $sorted );
ck( 'in this order: the state, the link, the box, the Save', array( $order, in_array( false, $order, true ) ), array( $sorted, false ) );

// Nothing but the box on that card publishes it.
$public = array();
foreach ( array_diff( $sets, array( 'partners-page' ) ) as $set ) {
	press( $set, array( PUBLISH_NOW => '1' ) );
	if ( 'pending' !== partners_status() ) { $public[ $set ] = partners_status(); }
}
ck( 'no other card\'s Save publishes it, though its request asks for it', array( $public, WPCPM_Settings::get() ), array( array(), $before ) );
press( 'sponsor-tiers', array( 'sponsor_tier_grace_until' => '2027-01-31' ) );
ck( 'a Save that moves the tiers\' day leaves it held back', array( WPCPM_Settings::get()['sponsor_tier_grace_until'], partners_status() ), array( '2027-01-31', 'pending' ) );
press( 'sponsor-tiers', array( 'sponsor_tiers_live' => null ) );
$off = partners_status();
press( 'sponsor-tiers', array( 'sponsor_tiers_live' => '1' ) );
ck( 'and turning the tiers off and on again does too: the switch never publishes it', array( $off, WPCPM_Settings::get()['sponsor_tiers_live'], partners_status() ), array( 'pending', true, 'pending' ) );
ck( 'the tiers\' card says it is saved, and the page\'s card says nothing', array_slice( tiers_and_page(), 0, 2 ), array( array( TIERS_SAVED ), array() ) );

$before = WPCPM_Settings::get();
$back   = press( 'partners-page' );
ck( 'its own Save with the box not ticked changes nothing, and says so on its own card', array( partners_status(), WPCPM_Settings::get(), $back, array_slice( tiers_and_page(), 0, 2 ) ), array( 'pending', $before, WPCPM_Settings_View::card_url( 'partners-page' ), array( array(), array( array( 'info', 'Nothing changed: the box was not ticked, so the Partners page stays as it is.' ) ) ) ) );
$drawn_before = page( 'sponsors' );
press( 'partners-page', array( PUBLISH_NOW => '1' ) );
ck( 'with the box ticked it publishes the page and touches no setting', array( partners_status(), WPCPM_Settings::get() ), array( 'publish', $before ) );
ck( 'and its card says so; public, it has no box and no Save: the state, a link, and how to hide it', tiers_and_page(), array(
	array(),
	array( array( 'success', 'The Partners page is public now.' ) ),
	array( 'state' => 'Public', 'says' => 'Visitors can read it.', 'link' => 'See the page' ) + NO_BOX + array( 'line' => 'To hide it, set it to Draft in the WordPress editor, or turn off "Use the sponsor tiers" under Sponsor tiers, which hides the rest of the tiers too. The sponsor application then does not ask for a level.' ),
) );
$GLOBALS['access'] = array( WPCPM_Sponsors_Page::page_id() => 'administrator' );
ck( 'published, but limited by its Program access, it is not public, and the card says why and where to change it, with nothing to press', partners_card( card( page( 'sponsors' ), 'partners-page' ) ),
	array( 'state' => NOT_PUBLIC, 'says' => 'It is published, but not everybody can read it: it has a password, or its Program access is limited.', 'link' => '' ) + NO_BOX + array( 'line' => 'Change that in the WordPress editor. Until then the sponsor application does not ask for a level.' ) );
$limited = array();
foreach ( array( 'draft', 'pending', 'future' ) as $state ) {
	foreach ( array( 'password', 'access' ) as $how ) {
		partners_page( $state );
		$GLOBALS['access']                         = array();
		$before_it_was                             = page( 'sponsors' );
		$at                                        = WPCPM_Sponsors_Page::page_id();
		$GLOBALS['access']                         = 'access' === $how ? array( $at => 'administrator' ) : array();
		$GLOBALS['posts'][ $at ]->post_password    = 'password' === $how ? 'example' : '';
		$card                                      = partners_card( card( page( 'sponsors' ), 'partners-page' ) );
		press( 'partners-page', array( PUBLISH_NOW => '1' ), $before_it_was );
		$limited[ $state . ', ' . $how ]           = array( $card['says'] . ' ' . $card['line'], $card['box'], $card['save'], partners_status(), said( card( page( 'sponsors' ), 'partners-page' ) ) );
	}
}
ck( 'not published yet, and limited: no box, since publishing it would show it to nobody; a press of a page drawn before publishes nothing, and says why', array_unique( array_map( 'serialize', array_map( static function ( $one ) { unset( $one[3] ); return $one; }, $limited ) ) ), array( 'draft, password' => serialize( array( 0 => 'Visitors cannot read it, and could not if it were published: it has a password, or its Program access is limited. Change that in the WordPress editor, then publish the page here.', 1 => '', 2 => 0, 4 => array( array( 'warning', 'The Partners page was not made public: it has a password, or its Program access is limited, so visitors could not read it.' ) ) ) ) ) );
ck( '  and the page keeps the status it had', array_column( $limited, 3 ), array( 'draft', 'draft', 'pending', 'pending', 'future', 'future' ) );
partners_page( 'publish' );
$GLOBALS['access'] = array();
ck( 'the words WordPress editor lead there', substr_count( card( page( 'sponsors' ), 'partners-page' ), '<a href="https://example.test/wp-admin/post.php?post=' . WPCPM_Sponsors_Page::page_id() . '&#038;action=edit">WordPress editor</a>' ), 1 );
ck( 'and the words Sponsor tiers to that card, which is closed', substr_count( card( page( 'sponsors' ), 'partners-page' ), '<a href="' . esc_url( WPCPM_Settings_View::card_url( 'sponsor-tiers' ) ) . '">Sponsor tiers</a>' ), 1 );

press( 'sponsor-tiers', array( 'sponsor_tiers_live' => null ) );
ck( 'turning the tiers off hides a public page, as their card says; the page\'s card says why it cannot be public and offers nothing to press', array( partners_status(), tiers_and_page() ), array( 'draft', array(
	array( TIERS_SAVED, array( 'info', 'The Partners page is a draft again, so visitors cannot read it.' ) ),
	array(),
	array( 'state' => NOT_PUBLIC, 'says' => 'Visitors cannot read it. It is a draft.', 'link' => 'Look at it' ) + NO_BOX + array( 'line' => ONLY_WHILE ),
) ) );
press( 'partners-page', array( PUBLISH_NOW => '1' ), $drawn_before );
ck( 'the box ticked on a page opened before that publishes nothing, and the card says why', array( partners_status(), array_slice( tiers_and_page(), 0, 2 ) ), array( 'draft', array( array(), array( array( 'warning', 'The Partners page was not made public: it can be public only while "Use the sponsor tiers" is ticked.' ) ) ) ) );

// Each state it can be in, with the tiers in use.
$states = array();
foreach ( array( '', 'draft', 'pending', 'private', 'future', 'publish' ) as $status ) {
	store( array( 'sponsor_tiers_live' => true ) );
	partners_page( $status );
	$now               = tiers_and_page()[2];
	$states[ $status ] = array( $now['state'], $now['says'], $now['link'], $now['box'] );
}
ck( 'each state in words', $states, array(
	''        => array( NOT_PUBLIC, 'There is no Partners page yet. The site makes it when you publish it.', '', 'not ticked' ),
	'draft'   => array( NOT_PUBLIC, 'Visitors cannot read it. It is a draft.', LOOK, 'not ticked' ),
	'pending' => array( NOT_PUBLIC, 'Visitors cannot read it. It is waiting for review.', LOOK, 'not ticked' ),
	'private' => array( NOT_PUBLIC, 'Visitors cannot read it. It is private.', LOOK, 'not ticked' ),
	'future'  => array( NOT_PUBLIC, 'Visitors cannot read it yet. It is scheduled, and becomes public on the day it is set to.', LOOK, 'not ticked' ),
	'publish' => array( 'Public', 'Visitors can read it.', 'See the page', '' ),
) );

store( array( 'sponsor_tiers_live' => false ) );
partners_page( '' );
press( 'sponsor-tiers', array( 'sponsor_tiers_live' => '1' ) );
ck( 'with no page yet, turning the tiers on makes one, a draft', partners_status(), 'draft' );
ck( 'the tiers\' switch says first what turning it off hides, and the day what happens after it', array_map( static function ( $words ) { return substr_count( html_entity_decode( strip_tags( card( page( 'sponsors' ), 'sponsor-tiers' ) ), ENT_QUOTES ), $words ); }, array( 'Turning this off hides the Partners page, the Sponsors block, the badges, the sponsors\' events and each sponsor\'s "Your sponsorship" page. Nothing is deleted.', 'Until this day ends, every post from a sponsor stays on the site. After it, a sponsor with too many posts for its tier has the newest ones hidden, not deleted.' ) ), array( 1, 1 ) );

echo "=== Room for the words ===\n";
$sheet = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/settings.css' );
ck( 'the forms are three in a row at most, and the Administrators four', array( preg_match( '#\.wpcpm-settings__forms \{\s*grid-template-columns: repeat\( auto-fit, minmax\( max\( 220px, calc\( \( 100% - 2 \* var\( --wpcpm-f-apart \) \) / 3 \) \), 1fr \) \);#', $sheet ), preg_match( '#\.wpcpm-settings__people \.wpcpm-ui-choices__grid \{\s*grid-template-columns: repeat\( auto-fill, minmax\( max\( min\( 100%, 220px \), calc\( \( 100% - 3 \* var\( --wpcpm-f-apart \) \) / 4 \) \), 1fr \) \);#', $sheet ) ), array( 1, 1 ) );
store();
$card = card( page( 'forms' ), 'public-forms' );
ck( 'a form with no page says what to do, and that nobody can open the form until then', array( substr_count( $card, 'Its page is missing: re-activate the plugin to recreate it. Nobody can open the form until then.' ), substr_count( $card, 'The form is on no published page yet. Add the Student Interest Form block to a page and publish it. Nobody can open the form until then.' ) ), array( 4, 1 ) );
ck( 'the forms on the site change with the Save, which the card says beside it', substr_count( $card, 'The forms on the site change as soon as you save.' ), 1 );
ck( 'Ask mentors how many hours they gave is on the card of the other mentor settings, unticked, and says nobody is emailed and what stays', array( preg_match( '#<input type="checkbox"[^>]*name="mentor_hours_ask"[^>]*>#', card( page( 'mentors' ), 'mentors-on-program' ), $hours_box ), strpos( (string) ( $hours_box[0] ?? '' ), 'checked' ), substr_count( card( page( 'mentors' ), 'mentors-on-program' ), 'Ask mentors how many hours they gave' ), substr_count( card( page( 'mentors' ), 'mentors-on-program' ), 'Once a month, on their Mentor Report Card. Nobody is emailed. Turn it on only when the Privacy Notice says so. When it is off, the hours already given stay.' ) ), array( 1, false, 1, 1 ) );
$reminds = card( page( 'mentors' ), 'mentor-applications' );
ck( 'the days say when a selected application closes, and where it goes', array( substr_count( $reminds, '>Days before an approved application closes<' ), substr_count( $reminds, 'From 14 to 365. An applicant who has not completed the course by then moves to Closed, and can be approved again. Never before the day an email gave them.' ) ), array( 1, 1 ) );
ck( 'the reminder of the course is the last thing on the card of the applications, unticked, and says who gets what, when and how many a day', array( preg_match( '#<input type="checkbox"[^>]*name="mentor_course_reminders"[^>]*>#', $reminds, $reminds_box ), strpos( (string) ( $reminds_box[0] ?? '' ), 'checked' ), substr_count( $reminds, 'Email a reminder to approved applicants who have not completed the course' ), substr_count( $reminds, 'Two emails at most: one after 14 of the days set above, and one when 14 are left. If fewer than 42 are set, only the second. At most 20 go out in a day.' ), strpos( $reminds, 'name="mentor_lapse_days"' ) < strpos( $reminds, 'name="mentor_course_reminders"' ) ), array( 1, false, 1, 1, true ) );
ck( 'and under it how many would go in the next run, in the words of the code that sends', 1 === preg_match( '#name="mentor_course_reminders".*<p class="wpcpm-settings__page">If this were on, 12 people would get an email in the next daily run, on January 2, 2027\.</p>#s', $reminds ), true );
ck( 'a mentor can be given more students than the number says', substr_count( card( page( 'mentors' ), 'mentors-on-program' ), 'The cohort timeline counts this many places for a mentor who has not said how many students they can take. You can still assign more.' ), 1 );
ck( 'the first card of Institutions is about their accounts', WPCPM_Settings_Cards::titles()['school-accounts'], 'Institution accounts' );

echo "=== The languages an Administrator added ===\n";
/** The added languages as the card draws them: each row's words. */
function added_rows( $card ) {
	preg_match_all( '#<li class="wpcpm-ui-list__row">(.*?)</li>#s', (string) strstr( $card, '>Added languages</h4>' ), $found );

	return array_map( static function ( $row ) { return trim( preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( str_replace( '<', ' <', $row ) ), ENT_QUOTES ) ) ); }, $found[1] );
}
/** Press Take off the list at one of them, as the card draws it, with some answers changed. */
function take_off( $card, $name, array $changes = array() ) {
	$form = '';
	foreach ( explode( '<form', $card ) as $one ) {
		$form = false !== strpos( $one, 'name="wpcpm_language" value="' . esc_attr( $name ) . '"' ) ? '<form' . strstr( $one, '</form>', true ) : $form;
	}
	$_POST = array_merge( browser_post( $form ), $changes );
	try {
		( new WPCPM_Settings_Screen() )->handle_language_off();
	} catch ( Exception $e ) {
		$_POST = array();
		return $e->getMessage();
	}
	return 'no outcome';
}
store();
$GLOBALS['opts'][ WPCPM_Spoken_Languages::OPTION ] = array();
ck( 'with none added the card says nothing about them', substr_count( card( page( 'forms' ), 'public-forms' ), 'Added languages' ), 0 );
WPCPM_Spoken_Languages::add( 'Icelandic' );
WPCPM_Spoken_Languages::add( "K'iche'" );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	WPCPM_Spoken_Languages::add( 'Exampleish-Northern (Exampleish-Coastal)' );
	wpcpm_layout_keep( 'Settings, Public forms: the added languages, one as long as it can be', page( 'forms' ), 'administrator/settings' );
	WPCPM_Spoken_Languages::remove( 'Exampleish-Northern (Exampleish-Coastal)' );
}
$card = card( page( 'forms' ), 'public-forms' );
ck( 'the added ones alone stand under the public forms, A to Z, each with its press', added_rows( $card ), array( 'Icelandic Take off the list Icelandic', "K'iche' Take off the list K'iche'" ) );
ck( 'under what says where they come from, after the card\'s own form', array( substr_count( $card, 'An Administrator added these from an application. The forms for mentors and institutions offer them too.' ), strpos( $card, '</form>' ) < strpos( $card, 'Added languages' ) ), array( 1, true ) );
ck( 'the press asks first, and says what stays', substr_count( $card, esc_attr( "Take K'iche' off the list? The forms for mentors and institutions stop offering it. A record that has it keeps it." ) ), 1 );
ck( 'the card\'s own Save leaves them', array( press( 'public-forms' ), WPCPM_Spoken_Languages::added() ), array( SUBPAGE . '#' . WPCPM_Settings_Cards::anchor( 'public-forms' ), array( 'Icelandic', "K'iche'" ) ) );
ck( 'one press takes one off every form and comes back to the card', array( take_off( $card, "K'iche'" ), WPCPM_Spoken_Languages::added(), in_array( "K'iche'", WPCPM_Spoken_Languages::names(), true ) ), array( SUBPAGE . '#' . WPCPM_Settings_Cards::anchor( 'public-forms' ), array( 'Icelandic' ), false ) );
page( 'mentors' );
$GLOBALS['umeta'][1] = $GLOBALS['umeta'][1] ?? array();
$back = card( page( 'forms' ), 'public-forms' );
ck( 'which says so, once, and has the other still', array( array_slice( said( $back ), -1 ), added_rows( $back ), substr_count( card( page( 'forms' ), 'public-forms' ), 'is off the list' ) ), array( array( array( 'success', "K'iche' is off the list. The forms for mentors and institutions no longer offer it. A record that has it keeps it." ) ), array( 'Icelandic Take off the list Icelandic' ), 0 ) );
take_off( $card, "K'iche'" );
ck( 'the press of a page that is no longer true changes nothing, and says so', array( said( card( page( 'forms' ), 'public-forms' ) ), WPCPM_Spoken_Languages::added() ), array( array( array( 'warning', 'That language is not among the added ones, so nothing was changed.' ) ), array( 'Icelandic' ) ) );
take_off( $card, 'Icelandic', array( 'wpcpm_language' => 'Polish' ) );
ck( 'the plugin\'s own cannot be taken off', array( said( card( page( 'forms' ), 'public-forms' ) )[0][0], in_array( 'Polish', WPCPM_Spoken_Languages::names(), true ) ), array( 'warning', true ) );
ck( 'a press without the nonce of this press, or with another\'s, takes nothing off', array( take_off( $card, 'Icelandic', array( '_wpnonce' => '' ) ), take_off( $card, 'Icelandic', array( '_wpnonce' => wp_create_nonce( WPCPM_Settings_Screen::REFRESH_ACTION ) ) ), WPCPM_Spoken_Languages::added() ), array( 'The link you followed has expired.', 'The link you followed has expired.', array( 'Icelandic' ) ) );
$GLOBALS['caps'] = false;
ck( 'only who manages the program can press it', array( take_off( $card, 'Icelandic' ), WPCPM_Spoken_Languages::added() ), array( 'wp_die: You do not have permission to manage the program.', array( 'Icelandic' ) ) );
$GLOBALS['caps'] = true;
take_off( $card, 'Icelandic' );
ck( 'with the last one gone, the place is gone and nothing is kept', array( substr_count( card( page( 'forms' ), 'public-forms' ), 'Added languages' ), array_key_exists( WPCPM_Spoken_Languages::OPTION, $GLOBALS['opts'] ) ), array( 0, false ) );
ck( 'the press has its hook', count( $GLOBALS['hooked']['admin_post_wpcpm_language_off'] ?? array() ) > 0, true );

echo "=== The countries on the forms ===\n";
if ( ! class_exists( 'WPCPM_Mentors_Sync' ) ) {
	class WPCPM_Mentors_Sync { public static function is_record_id( $value ) { return (bool) preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) ); } }
}
/** One form of the card, by the action it posts and a value it holds. */
function country_form( $card, $action, $key = '' ) {
	foreach ( explode( '<form', $card ) as $one ) {
		if ( false !== strpos( $one, 'name="action" value="' . $action . '"' ) && ( '' === $key || false !== strpos( $one, 'value="' . $key . '"' ) ) ) {
			return '<form' . strstr( $one, '</form>', true );
		}
	}
	return '';
}
/** Press the button of one of them, with what a person typed. */
function press_country( $form, $handler, array $changes = array() ) {
	$_POST = array_merge( browser_post( $form ), $changes );
	try {
		( new WPCPM_Settings_Screen() )->$handler();
	} catch ( Exception $e ) {
		$_POST = array();
		return $e->getMessage();
	}
	return 'no outcome';
}
/** The card, its message once, and the added countries as it draws them. */
function countries_card() {
	return card( page( 'forms' ), 'public-forms' );
}
function country_rows( $card ) {
	preg_match_all( '#<li class="wpcpm-ui-list__row">(.*?)</li>#s', (string) strstr( $card, '>Countries on the forms</h4>' ), $found );

	return array_map( static function ( $row ) { return trim( preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( str_replace( '<', ' <', $row ) ), ENT_QUOTES ) ) ); }, $found[1] );
}
/** Whether the row of a country says it has an Administrator of its own, once one is set; the setting is put back. */
function with_own_administrator( $key, $id = 0 ) {
	$kept = $GLOBALS['opts'];
	$now  = (int) array_key_first( WPCPM_Settings_Choices::manager_accounts() );
	WPCPM_Settings::patch( array( 'institution_areas' => array( 'countries' => array( $key => (string) $now ), 'regions' => array() ) ) );
	if ( $id ) {
		$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institution_areas']['countries'][ $key ] = $id;
	}
	$says            = false !== strpos( country_rows( countries_card() )[0] ?? '', 'Has its own Administrator' );
	$GLOBALS['opts'] = $kept;
	return $says;
}
store();
unset( $GLOBALS['opts'][ WPCPM_Countries_Added::OPTION ] );
$to_card = SUBPAGE . '#' . WPCPM_Settings_Cards::anchor( 'public-forms' );
$offered = count( WPCPM_Countries::options() );
$card    = countries_card();
$add     = country_form( $card, 'wpcpm_country_add' );
ck( 'the card says how many countries the forms offer, and has the two fields that add one', array( substr_count( $card, 'The forms offer ' . $offered . ' countries, and you can add one that is missing.' ), substr_count( $add, 'name="wpcpm_country"' ), substr_count( $add, 'name="wpcpm_region"' ), country_rows( $card ) ), array( 1, 1, 1, array() ) );
ck( 'the region starts unchosen, and its choices are the regions of the areas', array( substr_count( $add, '<option value=""' ), substr_count( $add, '<option value="africa"' ), substr_count( $add, '<option ' ) ), array( 1, 1, 1 + count( WPCPM_Institution_Areas::regions() ) ) );
ck( 'one press puts a country on every form and comes back to the card', array( press_country( $add, 'handle_country_add', array( 'wpcpm_country' => ' exampleland ', 'wpcpm_region' => 'africa' ) ), in_array( 'Exampleland', WPCPM_Countries::options(), true ) ), array( $to_card, true ) );
$card = countries_card();
ck( 'which says so, once, and shows it with its region and its press', array( array_slice( said( $card ), -1 ), country_rows( $card ), substr_count( $card, 'The forms offer ' . ( $offered + 1 ) . ' countries' ), substr_count( countries_card(), 'is on the list' ) ), array( array( array( 'success', 'Exampleland is on the list. Every form that asks for a country offers it now.' ) ), array( 'Exampleland Africa Take off the list Exampleland' ), 1, 0 ) );
$add = country_form( $card, 'wpcpm_country_add' );
foreach ( array(
	array( array( 'wpcpm_country' => '', 'wpcpm_region' => 'asia' ), 'The country was not added: its name is missing.', 'Type its name.' ),
	array( array( 'wpcpm_country' => 'Ex4mple', 'wpcpm_region' => 'asia' ), 'The country was not added: its name holds a character a name cannot have.', 'Use letters, spaces, hyphens, apostrophes, periods, commas and brackets.' ),
	array( array( 'wpcpm_country' => str_repeat( 'Example ', 9 ), 'wpcpm_region' => 'asia' ), 'The country was not added: its name is too long.', 'Use up to 60 characters.' ),
	array( array( 'wpcpm_country' => 'Second Exampleland', 'wpcpm_region' => '' ), 'The country was not added: it has no region.', 'Choose its region.' ),
) as $case ) {
	press_country( $add, 'handle_country_add', $case[0] );
	$card = countries_card();
	ck( 'refused: ' . $case[2], array( array_slice( said( $card ), -1 )[0], substr_count( $card, $case[2] ), count( WPCPM_Countries_Added::listed() ) ), array( array( 'error', $case[1] ), 1, 1 ) );
}
ck( 'what was typed is in the field again, once', array( substr_count( country_form( $card, 'wpcpm_country_add' ), 'value="Second Exampleland"' ), substr_count( countries_card(), 'Second Exampleland' ) ), array( 1, 0 ) );
press_country( $add, 'handle_country_add', array( 'wpcpm_country' => 'EXAMPLELAND', 'wpcpm_region' => 'europe' ) );
ck( 'one the forms have is named as they spell it, and nothing changes', array( array_slice( said( countries_card() ), -1 ), count( WPCPM_Countries_Added::listed() ) ), array( array( array( 'warning', 'The forms already offer Exampleland, so nothing was changed.' ) ), 1 ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	WPCPM_Countries_Added::add( 'Exampleland and the Long Example Islands of the Far Example', 'latin-america' );
	wpcpm_layout_keep( 'Settings, Public forms: two added countries, one as long as it can be', page( 'forms' ), 'administrator/settings' );
	press_country( $add, 'handle_country_add', array( 'wpcpm_country' => 'Ex4mple', 'wpcpm_region' => 'asia' ) );
	wpcpm_layout_keep( 'Settings, Public forms: a country that was refused', page( 'forms' ), 'administrator/settings' );
	WPCPM_Countries_Added::remove( (string) array_keys( WPCPM_Countries_Added::listed() )[1] );
}
$card = countries_card();
$key  = (string) array_keys( WPCPM_Countries_Added::listed() )[0];
$off  = country_form( $card, 'wpcpm_country_off', $key );
$moved = $GLOBALS['opts']['wpcpm_settings'] ?? null;
WPCPM_Settings::patch( array( 'institution_regions' => array( 'move_country' => $key, 'move_region' => 'oceania' ) ) );
ck( 'its row names the region its applications go by, also after a move under Areas of responsibility', array( false !== strpos( country_rows( $card )[0] ?? '', 'Oceania' ), false !== strpos( country_rows( countries_card() )[0] ?? '', 'Oceania' ) ), array( false, true ) );
WPCPM_Settings::patch( array( 'institution_regions' => array( 'move_country' => $key, 'move_region' => '' ) ) );
ck( 'and says so when the country has an Administrator of its own, who gets them instead, and not when that account is no Administrator any more', array( false !== strpos( country_rows( countries_card() )[0] ?? '', 'Has its own Administrator' ), with_own_administrator( $key ), with_own_administrator( $key, 4040 ) ), array( false, true, false ) );
ck( 'taking it off asks first, and says what stays', substr_count( $card, esc_attr( 'Take Exampleland off the list? The forms stop offering it. A record that has it keeps it.' ) ), 1 );
ck( 'presses without their nonce change nothing', array( press_country( $add, 'handle_country_add', array( '_wpnonce' => '', 'wpcpm_country' => 'Third Exampleland', 'wpcpm_region' => 'asia' ) ), press_country( $off, 'handle_country_off', array( '_wpnonce' => '' ) ), count( WPCPM_Countries_Added::listed() ) ), array( 'The link you followed has expired.', 'The link you followed has expired.', 1 ) );
$GLOBALS['caps'] = false;
ck( 'only who manages the program can press them', array( press_country( $add, 'handle_country_add', array( 'wpcpm_country' => 'Third Exampleland', 'wpcpm_region' => 'asia' ) ), press_country( $off, 'handle_country_off' ), count( WPCPM_Countries_Added::listed() ) ), array( 'wp_die: You do not have permission to manage the program.', 'wp_die: You do not have permission to manage the program.', 1 ) );
$GLOBALS['caps'] = true;
ck( 'one press takes it off every form, and its name stays for what holds it', array( press_country( $off, 'handle_country_off' ), in_array( 'Exampleland', WPCPM_Countries::options(), true ), WPCPM_Countries_Added::row( $key )['name'] ), array( $to_card, false, 'Exampleland' ) );
$card = countries_card();
ck( 'the card says so, and no longer lists it', array( array_slice( said( $card ), -1 ), country_rows( $card ) ), array( array( array( 'success', 'Exampleland is off the list. The forms no longer offer it. A record that has it keeps it.' ) ), array() ) );
press_country( $off, 'handle_country_off' );
ck( 'the press of a page that is no longer true changes nothing, and says so', array_slice( said( countries_card() ), -1 ), array( array( 'warning', 'That country is not among the added ones, so nothing was changed.' ) ) );
ck( 'the two presses have their hooks', array( count( $GLOBALS['hooked']['admin_post_wpcpm_country_add'] ?? array() ) > 0, count( $GLOBALS['hooked']['admin_post_wpcpm_country_off'] ?? array() ) > 0 ), array( true, true ) );
unset( $GLOBALS['opts'][ WPCPM_Countries_Added::OPTION ] );

echo "=== Nothing leads to a tab that moved ===\n";
// Every string of the plugin, never a comment: the addresses it writes, and the words that name a tab or a row the
// old screen had. The Connection tab and the Security, Mail and Advanced tabs are in wp-admin still.
$read    = 0;
$address = array();
$stale   = array();
$old     = '/Students and mentors tab|(?:Institutions|Sponsors) tab of (?:WPCredits|Settings)|Settings, Students and mentors|"Applications from |"Registrations from students"|"Student interest form"|Institutions offered|"Students assigned to a mentor"|Create accounts automatically|Who is mailed|Who is emailed about|Who reviews reports|Who hears of a new interest|Mail section on Settings|(?:the|The) [Ss]ettings screen/';

foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( 'php' !== $file->getExtension() ) { continue; }
	++$read;
	foreach ( token_get_all( (string) file_get_contents( $file->getPathname() ) ) as $token ) {
		if ( ! is_array( $token ) || ! in_array( $token[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) ) { continue; }
		if ( 1 === preg_match( '/page=wpcpm-settings(?![\w-])/', $token[1] ) ) { $address[] = $file->getBasename() . ' ' . trim( $token[1], "'" ); }
		if ( 1 === preg_match( $old, $token[1] ) ) { $stale[] = $file->getBasename() . ':' . $token[2]; }
	}
}
ck( 'the whole plugin is read', $read > 200, true );
ck( 'one address of the old screen is written by hand, the menu\'s way to what stays in wp-admin', $address, array( 'class-wpcpm-administrators-dashboard.php admin.php?page=wpcpm-settings' ) );
ck( 'and no text names a tab or a row that is gone', $stale, array() );
ck( 'a link to a card is the card\'s address and its words, both escaped', WPCPM_Settings_View::link( 'agreements-reports', 'Days & reports' ), '<a href="' . esc_url( WPCPM_Settings_View::card_url( 'agreements-reports' ) ) . '">Days &amp; reports</a>' );

// A form that is switched off names the box that opens it. The names are the card's own.
$boxes = array();
foreach ( array( 'student-registration-form', 'student-interest-form', 'mentor-application-form', 'institution-application', 'sponsor-application' ) as $form ) {
	preg_match( '/is switched off\. [^\']*"([^"]+ is open)"/', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-' . $form . '.php' ), $found );
	$boxes[ $form ] = isset( $found[1] ) && false !== strpos( card( page_of( 'public-forms' ), 'public-forms' ), '>' . $found[1] . '</' );
}
ck( 'each public form that is switched off names its own box of the Public forms card', $boxes, array_fill_keys( array_keys( $boxes ), true ) );

echo "=== The script ===\n";
$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );

if ( '' === $node ) {
	echo "skip the script was not run: node is not on the path\n";
} else {
	$lines  = array();
	$status = 0;
	exec( escapeshellarg( $node ) . ' ' . escapeshellarg( __DIR__ . '/js/settings-page.js' ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'assets/js/settings.js' ) . ' 2>&1', $lines, $status );

	foreach ( $lines as $line ) {
		$pass += 0 === strpos( $line, 'ok   ' ) ? 1 : 0;
		$fail += 0 === strpos( $line, 'FAIL ' ) ? 1 : 0;
		echo $line . "\n";
	}

	ck( 'node ran its scenarios to the end', array( $status, count( preg_grep( '/^ok   /', $lines ) ) > 5 ), array( 0, true ) );
}

echo "\n" . ( $fail ? "$fail FAILED\n" : "All $pass checks passed.\n" );
exit( $fail ? 1 : 0 );
