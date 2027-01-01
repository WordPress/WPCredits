<?php
/**
 * Checks for the Partners page (templates/page-partners.html, its pattern, inc/partners.php, the
 * Partner levels, Partner level and Levels at a glance blocks and assets/css/partners.css), run with
 * `php bin/test-partners.php` on the WordPress of bin/stubs/hub-wp.php. The theme's own page, in the
 * Education Hub's look, has the page's title, the listing and the way to the sponsor application; what
 * the program says of its levels is the site's content, in the copy of the template saved there. Since
 * theme 1.32.1 the levels and their table are blocks Administrators edit in the Site Editor, and the
 * plugin's sponsor application reads the levels of the saved Partners template. Every level here is an
 * invented one (bin/stubs/example-partners.php); the checks on 1.31.11's markup read
 * bin/fixtures/saved-partners.html, a template as 1.31.11 saved it, its texts invented too.
 *
 * @package WPCredits_Theme
 */

// phpcs:ignoreFile -- a command-line check, not theme code.

require_once __DIR__ . '/stubs/hub-wp.php';
require_once WPCREDITS_THEME_DIR . 'inc/hub-content.php';

if ( ! function_exists( 'get_post_field' ) ) {
	function get_post_field( $field, $post = 0 ) { if ( 'post_parent' === $field ) { return $GLOBALS['parents'][ (int) $post ] ?? 0; } return isset( $GLOBALS['slugs'][ (int) $post ] ) ? $GLOBALS['slugs'][ (int) $post ] : ''; }
}

if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink( $post = 0 ) { return isset( $GLOBALS['permalinks'][ (int) $post ] ) ? $GLOBALS['permalinks'][ (int) $post ] : false; }
}

if ( ! function_exists( 'get_stylesheet' ) ) {
	function get_stylesheet() { return 'wpcredits-theme'; }
}

// Core's get_post(), for the synced patterns (wp_block posts) a template refers to: `$GLOBALS['synced']`,
// post ID => the post, as synced() puts it there. Like core's, a post with no ID is the global post, none here.
if ( ! function_exists( 'get_post' ) ) {
	function get_post( $post = null ) { return isset( $GLOBALS['synced'][ (int) $post ] ) ? $GLOBALS['synced'][ (int) $post ] : null; }
}

// Core's wp_is_serving_rest_request() (WordPress 6.5): true while `$GLOBALS['rest_request']` says a check stands
// in for a request to the REST API, as the Site Editor's are. Defined here, not in the stub, so a world of its own
// that loads the stub alone (rest_constant_world(), below) is a WordPress without it.
if ( ! function_exists( 'wp_is_serving_rest_request' ) ) {
	function wp_is_serving_rest_request() { return ! empty( $GLOBALS['rest_request'] ); }
}

$GLOBALS['rest_request'] = false;

/** Whether the page asks for a password the reader has not given: `$GLOBALS['pass_missing']`. */
function post_password_required( $post = null ) { return ! empty( $GLOBALS['pass_missing'] ); }
require_once WPCREDITS_THEME_DIR . 'inc/template-tags.php';
require_once WPCREDITS_THEME_DIR . 'inc/partners.php';
require_once __DIR__ . '/stubs/example-partners.php';

$fail  = 0;
$total = 0;

function ck( $label, $actual, $expected ) {
	global $fail, $total;

	++$total;

	$ok = $actual === $expected;

	if ( ! $ok ) {
		++$fail;
	}

	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";

	if ( ! $ok ) {
		echo '       expected: ' . var_export( $expected, true ) . "\n";
		echo '       actual:   ' . var_export( $actual, true ) . "\n";
	}
}

function dom_of( $html ) {
	$document = new DOMDocument();

	libxml_use_internal_errors( true );
	$document->loadHTML( '<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>' );
	libxml_clear_errors();

	return new DOMXPath( $document );
}

/**
 * A theme file's text, or '' for a file that is not there.
 *
 * @param string $path The file's path below the theme's root.
 * @return string
 */
function theme_file( $path ) {
	return is_file( WPCREDITS_THEME_DIR . $path ) ? (string) file_get_contents( WPCREDITS_THEME_DIR . $path ) : '';
}

/**
 * A theme function's answer, or null while the theme has no such function, so a check of one not
 * written yet fails rather than stopping the run.
 *
 * @param string $name    The function.
 * @param mixed  ...$args Its arguments.
 * @return mixed
 */
function theme_call( $name, ...$args ) {
	return function_exists( $name ) ? $name( ...$args ) : null;
}

function found( DOMXPath $xpath, $query, $attribute = '' ) {
	$said = array();

	foreach ( $xpath->query( $query ) as $node ) {
		$said[] = '' === $attribute ? trim( preg_replace( '/\s+/u', ' ', $node->textContent ) ) : (string) $node->getAttribute( $attribute );
	}

	return $said;
}

/** The plugin's sponsorship application, Partners page and launch switch, as the plugin answers them: an address, or '' while a page is not published. */
class WPCPM_Sponsor_Application {
	public static $url = 'https://site.example/sponsor-application/';
	public static function page_url() { return self::$url; }
}

class WPCPM_Institution_Application {
	public static $url = 'https://site.example/apply/';
	public static function page_url() { return self::$url; }
}

class WPCPM_Sponsors_Page {
	public static $url    = 'https://site.example/partners/';
	public static $public = false;
	public static function page_url() { return self::$url; }
	public static function is_public() { return self::$public; }
}

class WPCPM_Sponsor_Tiers {
	public static $live = false;
	public static function live() { return self::$live; }
}

/**
 * The plugin's mentors dashboard, which is how the theme tells the plugin is active (`wpcredits_plugin_active()`),
 * and the two dashboards whose membership tests say who acts for a sponsor or an institution now, as the
 * plugin answers them: `$GLOBALS['members']` lists what the current reader acts for (`sponsor`,
 * `institution`), and `$GLOBALS['asked']` records each question with the user it was asked about. The
 * plugin's roles answer `$GLOBALS['viewer_roles']`, so a check can tell the theme asks membership, never the role.
 */
class WPCPM_Mentors_Dashboard {}

class WPCPM_Sponsors_Dashboard {
	public static function is_member( $user = null ) {
		$GLOBALS['asked'][] = array( 'sponsor', $user );

		return in_array( 'sponsor', $GLOBALS['members'], true );
	}
}

class WPCPM_Institutions_Dashboard {
	public static function is_member( $user = null ) {
		$GLOBALS['asked'][] = array( 'institution', $user );

		return in_array( 'institution', $GLOBALS['members'], true );
	}
}

class WPCPM_Roles {
	const ROLE_INSTITUTION = 'wpcpm_institution';
	const ROLE_SPONSOR     = 'wpcpm_sponsor';
	public static function user_has_role( $user, $role ) { return in_array( $role, $GLOBALS['viewer_roles'], true ); }
}

$GLOBALS['members']      = array();
$GLOBALS['asked']        = array();
$GLOBALS['viewer_roles'] = array();

$template = (string) file_get_contents( WPCREDITS_THEME_DIR . 'templates/page-partners.html' );

/**
 * The Partners page as WordPress draws it from a template: every block rendered, the theme's own by their
 * render.php and core's as their saved markup (the template parts, the title and the page's own content,
 * which core draws, are left out).
 *
 * @param string|null $template The template's block markup, or null for the theme's file, its pattern in place.
 * @return string
 */
function partners_page( $template = null ) {
	// Drawn as the Partners page is: the request is for it, so the comparison table may be drawn (theme 1.32.51).
	$was                 = array( $GLOBALS['request'], $GLOBALS['slugs'] ?? null );
	$GLOBALS['slugs']    = array( 41 => 'partners' );
	$GLOBALS['request']  = array_merge( $GLOBALS['request'], array( 'singular' => 'page', 'id' => 41 ) );
	$drawn               = do_blocks( null === $template ? wpcredits_test_example_template( '' ) : $template );
	$GLOBALS['request']  = $was[0];
	$GLOBALS['slugs']    = $was[1];

	return $drawn;
}

echo "=== The template ===\n";

preg_match_all( '#<!-- wp:(pattern \{"slug":"wpcredits/([a-z-]+)"\}|post-content|template-part \{"slug":"([a-z-]+)")#', $template, $parts, PREG_SET_ORDER );

ck( 'the page is drawn by its slug\'s template, the hub\'s: the WordPress.org bar, the header, then a hub main of the page\'s own content, the listing, and the one pattern that closes it, then the footer',
	array_map( static function ( $part ) { return isset( $part[3] ) && '' !== $part[3] ? 'part:' . $part[3] : ( isset( $part[2] ) && '' !== $part[2] ? $part[2] : 'post-content' ); }, $parts ),
	array( 'part:wporg-header', 'part:header', 'post-content', 'partners-apply', 'part:wporg-footer' ) );

ck( 'its one h1 is the page\'s own title, in the hero\'s serif, so the theme\'s file says nothing of the program itself',
	array( substr_count( $template, '<!-- wp:post-title {"level":1,"className":"wpc-partners-hero__title"} /-->' ), substr_count( $template, '<h1' ), trim( (string) preg_replace( '/\s+/', ' ', strip_tags( (string) preg_replace( '/<!--.*?-->/s', '', $template ) ) ) ) ),
	array( 1, 0, '' ) );

ck( 'the main is a hub main, so the hub\'s type, heads, rhythm and buttons are the page\'s; the listing sits in a section of its own, anchored #partners',
	array( substr_count( $template, '<main class="wp-block-group wpc-main wpc-hub wpc-partners">' ), substr_count( $template, '<div id="partners" class="wp-block-group alignwide wpc-partners-listing wpc-hub-anchored" style="padding-top:48px;padding-bottom:48px"><!-- wp:post-content' ) ),
	array( 1, 1 ) );

$page = partners_page();
$px   = dom_of( $page );

echo "\n=== The words ===\n";

ck( 'the theme\'s own page has one section of words, the close: its heading, a line and one button to the sponsor application, read from the plugin; no address is on the page',
	array(
		found( $px, '//h1 | //h2 | //h3' ),
		found( $px, '//div[@id="apply"]//p' ),
		found( $px, '//a' ),
		found( $px, '//a', 'href' ),
		substr_count( $page, 'mailto:' ),
	),
	array( array( 'Become a sponsor' ), array( 'Tell us about your company in the sponsor application.' ), array( 'Open the sponsor application' ), array( 'https://site.example/sponsor-application/' ), 0 ) );

ck( 'it has no levels: no section, card, table, heading or empty box for them, and no link to where they would be',
	array_map( static function ( $sign ) use ( $page ) { return substr_count( $page, $sign ); }, array( 'wpc-partners-level', 'wpc-partners-glance', '<table', 'id="levels"', 'id="glance"', 'href="#', '<ul', 'wp:wpcredits/' ) ),
	array_fill( 0, 8, 0 ) );

// The levels are read once a request: read again for the marked strings, and again after them.
theme_call( 'wpcredits_partner_levels_reset' );
$GLOBALS['marked'] = true;
$marked_px         = dom_of( partners_page() );
$GLOBALS['marked'] = false;
theme_call( 'wpcredits_partner_levels_reset' );

$unmarked = array();

foreach ( $marked_px->query( '//body//text()[normalize-space()]' ) as $node ) {
	$text = trim( preg_replace( '/\s+/u', ' ', $node->textContent ) );

	// A sentence with a link in it is one string whose words the link splits: its first part opens the
	// brackets and its last closes them.
	if ( ! preg_match( '/^\[.*\]$|^\[|\]$/u', $text ) && ! in_array( $text, array( '→', '#wpcredits' ), true ) && 0 !== strpos( $text, '<!--' ) ) {
		$unmarked[] = $text;
	}
}

ck( 'every word on the page is a translated string, the Slack channel\'s name and the arrows apart',
	array_values( array_unique( $unmarked ) ), array() );

$words = $px->query( '//body' )->item( 0 )->textContent;

ck( 'US English and full product names: no "recognised" or "organisation" spelling of the source, and no "WP Credits"',
	preg_match( '/recognis|organis|WP Credits/u', $words ), 0 );

$sources = '';

foreach ( glob( WPCREDITS_THEME_DIR . 'patterns/partners-*.php' ) as $file ) {
	$sources .= file_get_contents( $file );
}

foreach ( glob( WPCREDITS_THEME_DIR . 'blocks/partner-*/*' ) as $file ) {
	$sources .= file_get_contents( $file );
}

$sources .= file_get_contents( WPCREDITS_THEME_DIR . 'inc/partners.php' ) . file_get_contents( WPCREDITS_THEME_DIR . 'assets/css/partners.css' ) . $template;

ck( 'no em or en dash in the page\'s files, its blocks\' among them', preg_match( '/[\x{2013}\x{2014}]/u', $sources ), 0 );

echo "\n=== The stylesheets ===\n";

$GLOBALS['styles'] = array();
wpcredits_partners_register_style();

$GLOBALS['request'] = array( 'singular' => 'page', 'id' => 41, 'templates' => array() );
$GLOBALS['slugs']   = array( 41 => 'partners', 42 => 'about' );
$GLOBALS['enqueued'] = array();
wpcredits_partners_assets();
$on_partners = $GLOBALS['enqueued'];

$GLOBALS['request']['id'] = 42;
$GLOBALS['enqueued']      = array();
wpcredits_partners_assets();
$on_other = $GLOBALS['enqueued'];

ck( 'the Partners page loads the hub\'s stylesheet and its own, after the hub\'s; another page neither',
	array( $GLOBALS['styles']['wpcredits-partners'][1], $on_partners, $on_other ),
	array( array( 'wpcredits-hub' ), array( 'wpcredits-hub', 'wpcredits-partners' ), array() ) );

echo "\n=== The menu's Partners link, and who is offered the Get involved rows (theme 1.32.12) ===\n";

$anchor = array( 'blockName' => 'core/navigation', 'attrs' => array() );

/**
 * Whether core's Navigation Link block marks an item current, the test of
 * `render_block_core_navigation_link()` in WordPress 7.1 (wp-includes/blocks/navigation-link.php): the
 * item has a page's ID, the page being viewed is that page, and the item's kind (a custom link's is
 * `custom`, a page's `post-type`) is a property the viewed object has. It matches no address: only a
 * post type archive's link is matched by its URL.
 *
 * @param array $attrs  The item's attributes.
 * @param int   $viewed The viewed object's ID.
 * @param array $object The viewed object's properties.
 * @return bool
 */
function core_marks_current( array $attrs, $viewed, array $object ) {
	$kind = empty( $attrs['kind'] ) ? 'post_type' : str_replace( '-', '_', $attrs['kind'] );

	return ! empty( $attrs['id'] ) && $viewed === (int) $attrs['id'] && ! empty( $object[ $kind ] );
}

/**
 * The hooked block types for a position, as core's `insert_hooked_blocks()` (wp-includes/blocks.php,
 * WordPress 7.1) asks for them: the `hooked_block_types` filter over an empty list. This suite loads
 * inc/partners.php alone, so these are the Partners link's; the Get involved block a visitor's menu ends
 * with is inc/get-involved.php's, checked in bin/test-get-involved.php.
 *
 * @param string $position Where: before, after, first_child or last_child.
 * @param string $anchor   The anchor block's type.
 * @return string[]
 */
function hooked_types( $position = 'last_child', $anchor = 'core/navigation' ) {
	return apply_filters( 'hooked_block_types', array(), $position, $anchor, null );
}

/**
 * The markup core's `insert_hooked_blocks()` writes for a position of an anchor, step for step as
 * 7.1 has it: each type the filter answers becomes a parsed block of that type with no attributes,
 * the `hooked_block` and `hooked_block_{type}` filters get it with the position and the anchor, a
 * null answer drops it, and one whose original type the anchor's metadata ignores is not written (a
 * menu saved in the Site Editor lists the types it was offered as ignored). The block the last
 * filter answers is serialized as it is, so it may be of another type than the one hooked.
 *
 * @param string[] $ignored The anchor's `ignoredHookedBlocks`.
 * @return array[] Each block written: its type and its attributes.
 */
function menu_items( array $ignored = array() ) {
	$anchor = array( 'blockName' => 'core/navigation', 'attrs' => $ignored ? array( 'metadata' => array( 'ignoredHookedBlocks' => $ignored ) ) : array() );
	$markup = '';

	foreach ( hooked_types() as $type ) {
		$block = array( 'blockName' => $type, 'attrs' => array(), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() );
		$block = apply_filters( 'hooked_block', $block, $type, 'last_child', $anchor, null );
		$block = apply_filters( "hooked_block_{$type}", $block, $type, 'last_child', $anchor, null );

		if ( null !== $block && ! in_array( $type, $ignored, true ) ) {
			$markup .= serialize_block( $block );
		}
	}

	return array_map(
		static function ( $block ) {
			return array( $block['blockName'], $block['attrs'] );
		},
		parse_blocks( $markup )
	);
}

$partners = array( 'label' => 'Partners', 'url' => 'https://site.example/partners/', 'kind' => 'custom' );

/**
 * The hooked types and the items written at the menu's end for one kind of request, the globals put back.
 *
 * @param string $kind      `front` for a page of the site, `rest` for a request to the REST API (how the
 *                          Site Editor reads and saves a menu), `admin` for one to wp-admin (where the Site
 *                          Editor's screen asks the REST API for the menu inside its own request).
 * @param bool   $logged_in Whether the reader is signed in.
 * @param bool   $live      Whether the partnership levels are public.
 * @return array The types, then the items as menu_items() writes them.
 */
function hooked_for( $kind, $logged_in, $live ) {
	$was = array( $GLOBALS['logged_in'], $GLOBALS['rest_request'], $GLOBALS['is_admin'], WPCPM_Sponsor_Tiers::$live );

	$GLOBALS['logged_in']      = $logged_in;
	$GLOBALS['rest_request']   = 'rest' === $kind;
	$GLOBALS['is_admin']       = 'admin' === $kind;
	WPCPM_Sponsor_Tiers::$live = $live;

	$found = array( hooked_types(), menu_items() );

	list( $GLOBALS['logged_in'], $GLOBALS['rest_request'], $GLOBALS['is_admin'], WPCPM_Sponsor_Tiers::$live ) = $was;

	return $found;
}

$link_only = array( array( 'wpcredits-theme/partners-link' ), array( array( 'core/navigation-link', $partners ) ) );

ck( 'the menu ends with a plain link, "Partners", to the Partners page while the partnership levels are public, written as core\'s navigation link, for every reader on every request: signed out or in, on the front end, over the REST API and in wp-admin; while they are not, nothing; the two buttons that followed it from 1.32.7 to 1.32.11 are hooked no more (they are rows of the Get involved menu, inc/get-involved.php), and nothing is hooked anywhere else',
	array(
		hooked_for( 'front', false, true ),
		hooked_for( 'front', true, true ),
		hooked_for( 'rest', true, true ),
		hooked_for( 'admin', true, true ),
		hooked_for( 'rest', false, true ),
		hooked_for( 'front', false, false ),
		hooked_for( 'front', true, false ),
		array( hooked_types( 'after', 'core/navigation' ), hooked_types( 'last_child', 'core/group' ), hooked_types( 'first_child', 'core/navigation' ) ),
	),
	array( $link_only, $link_only, $link_only, $link_only, $link_only, array( array(), array() ), array( array(), array() ), array( array(), array(), array() ) ) );

// Live on 5 November 2026: the levels' switch on, the Partners page pending, not published. The gate asks both, so
// the Partners link (and the Get involved menu's sponsor row and the homepage's Sponsors card, which ask the same
// gate) shows only while the page is published.
WPCPM_Sponsors_Page::$url = '';
$pending_page             = array( hooked_for( 'front', false, true ), hooked_for( 'front', true, true ), hooked_for( 'rest', true, true ), theme_call( 'wpcredits_partners_live' ) );
WPCPM_Sponsors_Page::$url = 'https://site.example/partners/';
WPCPM_Sponsor_Tiers::$live = true;
$gate_published            = theme_call( 'wpcredits_partners_live' );
WPCPM_Sponsor_Tiers::$live = false;
$gate_off                  = theme_call( 'wpcredits_partners_live' );

ck( 'with the levels live and the Partners page not published (pending, as live\'s is on 5 November 2026) there is no Partners link, for any reader on any request: the gate answers true only while the levels are live and the page is published, false with the levels off',
	array( $pending_page, $gate_published, $gate_off ),
	array( array( array( array(), array() ), array( array(), array() ), array( array(), array() ), false ), true, false ) );

/**
 * The gate in a world of its own: a fresh PHP run with the stub, inc/template-tags.php and inc/partners.php, and
 * of the plugin only the classes given.
 *
 * @param string $classes The classes' code.
 * @return mixed What `wpcredits_partners_live()` answers; null when the run did not print it.
 */
function gate_world( $classes ) {
	$code = 'require ' . var_export( __DIR__ . '/stubs/hub-wp.php', true ) . '; require ' . var_export( WPCREDITS_THEME_DIR . 'inc/template-tags.php', true ) . '; ' . $classes;

	$code .= ' require ' . var_export( WPCREDITS_THEME_DIR . 'inc/partners.php', true ) . ';';
	$code .= ' echo json_encode( wpcredits_partners_live() );';

	return json_decode( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) . ' 2>&1' ), true );
}

$tiers_on = 'class WPCPM_Sponsor_Tiers { public static function live() { return true; } }';

ck( 'every call of the gate into the plugin is guarded, so the theme works without it: no plugin, the switch on with no Partners page class, or one without `page_url()`, is false and throws nothing; the switch on and a published page is true',
	array(
		gate_world( '' ),
		gate_world( $tiers_on ),
		gate_world( $tiers_on . ' class WPCPM_Sponsors_Page {}' ),
		gate_world( $tiers_on . ' class WPCPM_Sponsors_Page { public static function page_url() { return ""; } }' ),
		gate_world( $tiers_on . ' class WPCPM_Sponsors_Page { public static function page_url() { return "https://site.example/partners/"; } }' ),
	),
	array( false, false, false, false, true ) );

/**
 * The comparison table placed anywhere but on the Partners page (theme 1.32.51): in a post or a draft's preview, for
 * one reader. True when it is drawn.
 *
 * @param bool     $public Whether every visitor can read the Partners page.
 * @param string[] $caps   The reader's capabilities.
 * @param array    $asked  The request: what is shown, and its id.
 * @return bool
 */
function table_elsewhere( $public, array $caps = array(), array $asked = array( 'singular' => 'post', 'id' => 42 ) ) {
	wpcredits_test_saved_template( 'page-partners', wpcredits_test_example_template(), 'publish' );
	theme_call( 'wpcredits_partner_levels_reset' );

	$was                         = array( $GLOBALS['request'], $GLOBALS['caps'] ?? array(), $GLOBALS['slugs'] ?? null );
	$GLOBALS['request']          = array_merge( $GLOBALS['request'], $asked );
	$GLOBALS['caps']             = $caps;
	$GLOBALS['slugs']            = array( 41 => 'partners', 42 => 'a-draft' );
	WPCPM_Sponsors_Page::$public = $public;
	$html                        = wpcredits_test_block( 'wpcredits/partner-glance' );
	WPCPM_Sponsors_Page::$public = false;

	list( $GLOBALS['request'], $GLOBALS['caps'], $GLOBALS['slugs'] ) = $was;
	unset( $GLOBALS['block_templates']['wpcredits-theme//page-partners'] );
	theme_call( 'wpcredits_partner_levels_reset' );

	return false !== strpos( $html, 'wpc-partners-glance__table' );
}

ck( 'the comparison table placed in a post draws nothing while the Partners page is not public, also for somebody who may write posts; it is drawn for somebody who may edit the template, and for everybody once the page is public',
	array( table_elsewhere( false ), table_elsewhere( false, array( 'edit_posts' ) ), table_elsewhere( false, array( 'edit_posts', 'edit_theme_options' ) ), table_elsewhere( true ) ),
	array( false, false, true, true ) );
ck( 'on the Partners page itself it is drawn whatever the page\'s status, for WordPress has decided who may open it',
	table_elsewhere( false, array(), array( 'singular' => 'page', 'id' => 41 ) ), true );
ck( 'and on a page that chose the Partners template, and not on one that did not',
	array( table_elsewhere( false, array(), array( 'singular' => 'page', 'id' => 43, 'templates' => array( 43 => 'page-partners' ) ) ), table_elsewhere( false, array(), array( 'singular' => 'page', 'id' => 43 ) ) ), array( true, false ) );

/**
 * Whether the table may be drawn outside the Partners page, with the plugin classes given and the page as it stands.
 *
 * @param string $classes The plugin classes' code.
 * @param string $page    The page `get_page_by_path()` finds, as code.
 * @return mixed
 */
function glance_world( $classes, $page ) {
	$code = 'require ' . var_export( __DIR__ . '/stubs/hub-wp.php', true ) . '; require ' . var_export( WPCREDITS_THEME_DIR . 'inc/template-tags.php', true ) . '; class WP_Post { public $post_status; public $post_password; public function __construct( $s, $p = "" ) { $this->post_status = $s; $this->post_password = $p; } } function get_page_by_path( $path ) { return "partners" === $path ? ' . $page . ' : null; } ' . $classes;

	$code .= ' require ' . var_export( WPCREDITS_THEME_DIR . 'inc/partners.php', true ) . '; echo json_encode( wpcredits_partner_glance_allowed() );';

	return json_decode( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) . ' 2>&1' ), true );
}

ck( 'without the plugin, or with one that cannot say whether the page is public, the page says so itself: published and with no password; pending, with a password, or no page at all, and the table stays on the Partners page',
	array(
		glance_world( '', 'new WP_Post( "publish" )' ),
		glance_world( 'class WPCPM_Sponsors_Page {}', 'new WP_Post( "publish" )' ),
		glance_world( '', 'new WP_Post( "pending" )' ),
		glance_world( '', 'new WP_Post( "publish", "word" )' ),
		glance_world( '', 'null' ),
		glance_world( 'class WPCPM_Sponsors_Page { public static function is_public() { return false; } }', 'new WP_Post( "publish" )' ),
	),
	array( true, true, false, false, false, false ) );

/**
 * The templates WordPress goes on to try for one request, as the theme leaves them.
 *
 * @param string   $type   The hierarchy: `single` or `page`.
 * @param string[] $tried  The candidates core lists.
 * @param array    $asked  The request: what is shown, and its id.
 * @param bool     $locked Whether the page's password was not given.
 * @return string[]
 */
function templates_left( $type, array $tried, array $asked, $locked = false ) {
	$was                     = array( $GLOBALS['request'], $GLOBALS['slugs'] ?? null );
	$GLOBALS['request']      = array_merge( $GLOBALS['request'], $asked );
	$GLOBALS['slugs']        = array( 41 => 'partners', 42 => 'a-draft', 43 => 'another-page' );
	$GLOBALS['pass_missing'] = $locked;
	$left                    = apply_filters( $type . '_template_hierarchy', $tried );
	$GLOBALS['pass_missing'] = false;

	list( $GLOBALS['request'], $GLOBALS['slugs'] ) = $was;

	return $left;
}

$post_tried = array( 'page-partners', 'Page-Partners', 'page partners', 'single-post-a-draft.php', 'single-post.php', 'single.php' );
$page_tried = array( 'page-partners', 'page-partners.php', 'page-41.php', 'page.php' );

ck( 'a post never uses the Partners template, whatever it says it uses, so nobody reads the template in a draft\'s preview; its other templates stay',
	array( templates_left( 'single', $post_tried, array( 'singular' => 'post', 'id' => 42, 'templates' => array( 42 => 'page-partners' ) ) ), templates_left( 'single', array( 'single-sponsor-update', 'single.php' ), array( 'singular' => 'post', 'id' => 42 ) ) ),
	array( array( 'single-post-a-draft.php', 'single-post.php', 'single.php' ), array( 'single-sponsor-update', 'single.php' ) ) );
ck( 'the Partners page uses it, and so does a page that chose it',
	array( templates_left( 'page', $page_tried, array( 'singular' => 'page', 'id' => 41 ) ), templates_left( 'page', array( 'page-partners', 'page.php' ), array( 'singular' => 'page', 'id' => 43, 'templates' => array( 43 => 'page-partners' ) ) ) ),
	array( $page_tried, array( 'page-partners', 'page.php' ) ) );
$GLOBALS['parents'] = array( 41 => 7 );
ck( 'a page under another one, with the address partners, is not the Partners page: its own text is drawn, and no table', array( templates_left( 'page', $page_tried, array( 'singular' => 'page', 'id' => 41 ) ), table_elsewhere( false, array(), array( 'singular' => 'page', 'id' => 41 ) ) ), array( array( 'page-41.php', 'page.php' ), false ) );
unset( $GLOBALS['parents'] );
ck( 'while its password is not given it does not: the plain page is drawn, with the password\'s form, and none of the template\'s words',
	templates_left( 'page', $page_tried, array( 'singular' => 'page', 'id' => 41 ), true ), array( 'page-41.php', 'page.php' ) );

/**
 * What a signed-in reader acts for, as `wpcredits_partners_acts_for()` answers it for the sign-in block's cards.
 *
 * @param string[] $members What the reader acts for now: `sponsor`, `institution`.
 * @param string[] $roles   The plugin's roles the account holds.
 * @return bool[] For an institution, then for a sponsor.
 */
function acting_for( array $members, array $roles = array() ) {
	$was = array( $GLOBALS['members'], $GLOBALS['viewer_roles'], $GLOBALS['asked'], $GLOBALS['logged_in'] );

	$GLOBALS['members']      = $members;
	$GLOBALS['viewer_roles'] = $roles;
	$GLOBALS['logged_in']    = true;

	$found = array( wpcredits_partners_acts_for( 'institution' ), wpcredits_partners_acts_for( 'sponsor' ) );

	list( $GLOBALS['members'], $GLOBALS['viewer_roles'], $GLOBALS['asked'], $GLOBALS['logged_in'] ) = $was;

	return $found;
}

ck( 'who a signed-in reader acts for is the plugin\'s membership test, never the role the account holds, and nothing else of the name exists any more: the Get involved rows ask it no more',
	array( acting_for( array( 'sponsor' ) ), acting_for( array( 'institution' ) ), acting_for( array(), array( 'wpcpm_sponsor', 'wpcpm_institution' ) ), function_exists( 'wpcredits_partners_offers' ) ),
	array( array( false, true ), array( true, false ), array( false, false ), false ) );

$hooks_of = static function ( $hook ) {
	return array_map(
		static function ( $hooked ) {
			return array( $hooked[0], $hooked[1], $hooked[2] );
		},
		isset( $GLOBALS['hooks'][ $hook ] ) ? $GLOBALS['hooks'][ $hook ] : array()
	);
};

ck( 'the two filters are hooked as core needs them, each at priority 10 with the arguments it takes: the types (the list, the position and the anchor\'s type) and the Partners link\'s block (the block, the type, the position and the anchor); the buttons\' filters, the type the sponsor button was hooked under, and the filter that left out a navigation of the buttons alone (1.32.10) are gone, so another plugin\'s navigation link hooked here is never touched',
	array(
		$hooks_of( 'hooked_block_types' ),
		$hooks_of( 'hooked_block_wpcredits-theme/partners-link' ),
		$hooks_of( 'hooked_block_core/navigation-link' ),
		$hooks_of( 'hooked_block_wpcredits-theme/sponsor-link' ),
		$hooks_of( 'render_block_core/navigation' ),
		defined( 'WPCREDITS_SPONSOR_LINK_HOOK' ),
		function_exists( 'wpcredits_partners_drop_empty_navigation' ) || function_exists( 'wpcredits_partners_button_class' ) || function_exists( 'wpcredits_partners_sponsor_block' ) || function_exists( 'wpcredits_partners_menu_item_block' ),
	),
	array(
		array( array( 'wpcredits_partners_menu_item', 10, 3 ) ),
		array( array( 'wpcredits_partners_link_block', 10, 4 ) ),
		array(),
		array(),
		array(),
		false,
		false,
	) );

$kept = theme_call( 'wpcredits_partners_link_block', array( 'blockName' => 'wpcredits-theme/partners-link', 'attrs' => array( 'label' => 'Kept' ) ), 'wpcredits-theme/partners-link', 'after', $anchor );
$gone = theme_call( 'wpcredits_partners_link_block', null, 'wpcredits-theme/partners-link', 'last_child', $anchor );

ck( 'a block another filter removed stays removed, and a block hooked anywhere but last in the navigation is left as it is',
	array( $kept['attrs'] ?? null, $gone ),
	array( array( 'label' => 'Kept' ), null ) );

WPCPM_Sponsor_Tiers::$live = true;
$link_url                  = array_column( array_column( menu_items(), 1 ), 'url' );
WPCPM_Sponsors_Page::$url  = '';
$link_unpublished          = array_column( array_column( menu_items(), 1 ), 'url' );
WPCPM_Sponsors_Page::$url  = 'https://site.example/partners/';

ck( 'the Partners link leads to the Partners page; while the page is not published there is no link at all, where until 1.32.12 it fell back to another page',
	array( $link_url, $link_unpublished ),
	array( array( 'https://site.example/partners/' ), array() ) );

// The navigation block marks a link current by a page's ID, not by an address, so the link says which page it is
// on the page it leads to, and nowhere else.
$GLOBALS['permalinks'] = array(
	41 => 'https://site.example/partners/',
	42 => 'https://site.example/about/',
);

function menu_items_on( array $request ) {
	$GLOBALS['request'] = $request;

	return array_column( menu_items(), 1 );
}

$page = static function ( $id ) {
	return array( 'singular' => 'page', 'id' => $id, 'templates' => array() );
};

$on_partners   = menu_items_on( $page( 41 ) );
$on_other_page = menu_items_on( $page( 42 ) );
$on_a_post     = menu_items_on( array( 'singular' => 'post', 'id' => 41, 'templates' => array() ) );

$marks = static function ( $item ) {
	return array( $item['kind'] ?? null, $item['type'] ?? null, $item['id'] ?? null );
};

ck( 'on the Partners page the Partners link carries the page\'s ID, as a link to a page does, so core marks it current there and nowhere else, keeping its label and address; on another page or a post it is the custom link it was',
	array(
		array_map( $marks, $on_partners ),
		array( $on_partners[0]['label'] ?? null, $on_partners[0]['url'] ?? null ),
		core_marks_current( $on_partners[0] ?? array(), 41, array( 'post_type' => 'page' ) ),
		core_marks_current( $on_other_page[0] ?? array(), 41, array( 'post_type' => 'page' ) ),
		array_map( $marks, array_merge( $on_other_page, $on_a_post ) ),
	),
	array(
		array( array( 'post-type', 'page', 41 ) ),
		array( 'Partners', 'https://site.example/partners/' ),
		true,
		false,
		array( array( 'custom', null, null ), array( 'custom', null, null ) ),
	) );

// A menu saved in the Site Editor holds the items it was shown as links of its own, and lists the types it was
// offered as ignored: a menu saved while the levels were public lists the Partners link, which is then not hooked
// again; one saved while they were not lists nothing, so the link is hooked into it once they are.
$GLOBALS['request']      = array( 'singular' => '', 'id' => 0, 'templates' => array() );
$GLOBALS['logged_in']    = true;
$GLOBALS['rest_request'] = true;
$offered_signed_in       = hooked_types();
$GLOBALS['rest_request'] = false;
$GLOBALS['logged_in']    = false;

ck( 'a menu saved in the Site Editor, signed in over the REST API, lists the Partners link as ignored and gets nothing hooked again; one saved while the levels were not public lists nothing, and is hooked the link',
	array( $offered_signed_in, menu_items( $offered_signed_in ), menu_items( array() ) ),
	array( array( 'wpcredits-theme/partners-link' ), array(), array( array( 'core/navigation-link', $partners ) ) ) );

$GLOBALS['request']        = array( 'singular' => '', 'id' => 0, 'templates' => array() );
$GLOBALS['logged_in']      = false;
WPCPM_Sponsor_Tiers::$live = false;

echo "\n=== The levels ===\n";

$examples = wpcredits_test_example_levels();

theme_call( 'wpcredits_partner_levels_reset' );

ck( 'with no copy of the Partners template saved, the theme\'s file is the template in use, and there are no levels: none is read, and the plugin\'s form is handed none, so it names the Partners page',
	array( theme_call( 'wpcredits_partner_levels' ), apply_filters( 'wpcpm_partner_levels', array( 'a left-over level' ) ) ),
	array( array(), array() ) );

// From here on a copy is saved, as on the site, the two example levels in it.
wpcredits_test_saved_template( 'page-partners', wpcredits_test_example_template() );
theme_call( 'wpcredits_partner_levels_reset' );

$levels   = (array) theme_call( 'wpcredits_partner_levels' );
$saved_px = dom_of( partners_page( wpcredits_test_example_template() ) );

ck( 'with a copy saved, its levels are the levels, in its order, each its name, amount, short amount, lead and items, and its tag when it has one',
	array( $levels === $examples, count( $levels ) ), array( true, 2 ) );

ck( 'the page draws from them: in the cards each level\'s name (and the tag beside the second\'s), amount, lead and items, and in the table\'s head its name and short amount; the level with a tag is a program\'s',
	array(
		found( $saved_px, '//li[contains(@class,"wpc-partners-level")]/h3' ),
		found( $saved_px, '//li[contains(@class,"wpc-partners-level")]/p[@class="wpc-partners-level__amount"]' ),
		found( $saved_px, '//li[contains(@class,"wpc-partners-level")]/p[@class="wpc-partners-level__lead"]' ),
		found( $saved_px, '//ul[@class="wpc-partners-level__items"]/li' ),
		found( $saved_px, '//table/thead/tr/th' ),
		found( $saved_px, '//li[contains(@class,"wpc-partners-level--program")]/h3/span[@class="wpc-partners-tag"]' ),
	),
	array(
		array( 'Example level one', 'Example level two Example tag' ),
		array( '123 a year', 'From 456 a year' ),
		array( 'The first example level.', 'Everything in Example level one, plus:' ),
		array_merge( array(), ...array_column( $examples, 'items' ) ),
		array( 'Recognition', 'Example level one 123', 'Example level two From 456' ),
		array( 'Example tag' ),
	) );

$columns = array();

foreach ( range( 2, 3 ) as $column ) {
	$columns[] = count( $saved_px->query( '//table[@class="wpc-partners-glance__table"]/tbody/tr/td[' . ( $column - 1 ) . '][@class="wpc-partners-glance__yes"]' ) );
}

ck( 'the table: a region named by its heading and a tab stop, ten rows, and Yes from each row\'s first level up, so the upper level has five more than the lower: 5 and 10',
	array(
		found( $saved_px, '//div[@class="wpc-partners-glance__scroll"]', 'role' ),
		found( $saved_px, '//div[@class="wpc-partners-glance__scroll"]', 'tabindex' ),
		found( $saved_px, '//div[@class="wpc-partners-glance__scroll"]', 'aria-labelledby' ) === found( $saved_px, '//div[@id="glance"]//h2', 'id' ),
		count( $saved_px->query( '//table/tbody/tr' ) ),
		$columns,
		count( $saved_px->query( '//table/tbody/tr/td' ) ),
	),
	array( array( 'region' ), array( '0' ), true, 10, array( 5, 10 ), 20 ) );

// The plugin asks while the levels are public; the answer does not depend on it.
WPCPM_Sponsor_Tiers::$live = false;
$closed = (array) apply_filters( 'wpcpm_partner_levels', array( 'a left-over level' ) );

WPCPM_Sponsor_Tiers::$live = true;
$open = (array) apply_filters( 'wpcpm_partner_levels', array() );

WPCPM_Sponsor_Tiers::$live = false;

ck( 'the plugin\'s form is given the levels through its filter: two, in order, each its name, amount, lead and items, and the second\'s also its tag, never the table\'s short amount; they replace what the filter received',
	array(
		array_column( $closed, 'name' ),
		array_map( 'array_keys', array_filter( $closed, 'is_array' ) ),
		array_column( $closed, 'tag' ),
		in_array( 'a left-over level', $closed, true ),
	),
	array(
		array( 'Example level one', 'Example level two' ),
		array( array( 'name', 'amount', 'lead', 'items' ), array( 'name', 'amount', 'lead', 'items', 'tag' ) ),
		array( 'Example tag' ),
		false,
	) );

ck( 'the filter\'s words are the page\'s: the same names, amounts, leads, items and tag, each item a string in a list; and the answer is the same while the levels are public or not',
	array(
		array_column( $open, 'name' ) === array_column( $examples, 'name' ),
		array_column( $open, 'amount' ) === array_column( $examples, 'amount' ),
		array_column( $open, 'lead' ) === array_column( $examples, 'lead' ),
		array_column( $open, 'items' ) === array_column( $examples, 'items' ),
		array_column( $open, 'tag' ) === array_column( $examples, 'tag' ),
		array_unique( array_map( static function ( $level ) { return array_keys( $level['items'] ) === range( 0, 4 ) && array() === array_filter( $level['items'], static function ( $item ) { return ! is_string( $item ); } ); }, $open ) ),
		$open === $closed,
		2 === count( $open ),
	),
	array( true, true, true, true, true, array( true ), true, true ) );

// The saved copy is taken away: each check below puts its own there.
$GLOBALS['block_templates'] = array();
theme_call( 'wpcredits_partner_levels_reset' );

ck( 'the theme hooks the filter once, at the default priority, with the one argument the plugin passes',
	array_map(
		static function ( $hook ) { return array( $hook[0], $hook[1], $hook[2] ); },
		isset( $GLOBALS['hooks']['wpcpm_partner_levels'] ) ? $GLOBALS['hooks']['wpcpm_partner_levels'] : array()
	),
	array( array( 'wpcredits_partners_levels_for_form', 10, 1 ) ) );

ck( 'the theme loads the Partners page\'s code',
	substr_count( (string) file_get_contents( WPCREDITS_THEME_DIR . 'functions.php' ), "require_once get_theme_file_path( 'inc/partners.php' );" ), 1 );

echo "\n=== The levels and the table as blocks (theme 1.32.1) ===\n";

// The design's D5, as ruling R1 has it: the cards are the Partner levels block, holding a Partner level
// block for each level, in the #levels section; the table is the Levels at a glance block, in the
// #glance section, drawn from the levels of the Partners template in use, so the two cannot disagree.
$attributes_of = static function ( $json ) {
	return array_map( static function ( $attribute ) { return $attribute['type'] . ' ' . json_encode( $attribute['default'] ?? null ); }, $json['attributes'] ?? array() );
};
$levels_json   = (array) json_decode( theme_file( 'blocks/partner-levels/block.json' ), true );
$level_json    = (array) json_decode( theme_file( 'blocks/partner-level/block.json' ), true );
$glance_json   = (array) json_decode( theme_file( 'blocks/partner-glance/block.json' ), true );

ck( 'block.json: wpcredits/partner-levels holds Partner levels and nothing else, once on a page, with no attribute of its own; wpcredits/partner-level sits in it only, with its name, amount, short amount, tag, lead and items; wpcredits/partner-glance with its head word and its two cell words; every text empty by default, so no English is stored where a translation would show; each server-rendered with its editor script and the theme\'s text domain, the two sections with the Partners page\'s stylesheet',
	array(
		array( $levels_json['name'] ?? null, $levels_json['allowedBlocks'] ?? null, $attributes_of( $levels_json ), $levels_json['supports']['multiple'] ?? null, $levels_json['supports']['html'] ?? null, $levels_json['render'] ?? null, $levels_json['editorScript'] ?? null, $levels_json['style'] ?? null, $levels_json['textdomain'] ?? null ),
		array( $level_json['name'] ?? null, $level_json['parent'] ?? null, $attributes_of( $level_json ), $level_json['supports']['html'] ?? null, $level_json['render'] ?? null, $level_json['editorScript'] ?? null, $level_json['textdomain'] ?? null ),
		array( $glance_json['name'] ?? null, $attributes_of( $glance_json ), $glance_json['supports']['html'] ?? null, $glance_json['render'] ?? null, $glance_json['editorScript'] ?? null, $glance_json['style'] ?? null, $glance_json['textdomain'] ?? null ),
	),
	array(
		array( 'wpcredits/partner-levels', array( 'wpcredits/partner-level' ), array(), false, false, 'file:./render.php', 'file:./index.js', 'wpcredits-partners', 'wpcredits-theme' ),
		array( 'wpcredits/partner-level', array( 'wpcredits/partner-levels' ), array( 'name' => 'string ""', 'amount' => 'string ""', 'short' => 'string ""', 'tag' => 'string ""', 'lead' => 'string ""', 'items' => 'array []' ), false, 'file:./render.php', 'file:./index.js', 'wpcredits-theme' ),
		array( 'wpcredits/partner-glance', array( 'label' => 'string ""', 'yes' => 'string ""', 'no' => 'string ""' ), false, 'file:./render.php', 'file:./index.js', 'wpcredits-partners', 'wpcredits-theme' ),
	) );

$asset_of = static function ( $block ) {
	return is_file( WPCREDITS_THEME_DIR . 'blocks/' . $block . '/index.asset.php' ) ? include WPCREDITS_THEME_DIR . 'blocks/' . $block . '/index.asset.php' : null;
};

ck( 'their editor scripts need the editor\'s packages, the table\'s the editor\'s data too, at the theme\'s version; the theme registers the three after the Field of study row, the levels with its inner blocks left to it',
	array(
		$asset_of( 'partner-levels' ),
		$asset_of( 'partner-level' ),
		$asset_of( 'partner-glance' ),
		false !== strpos( theme_file( 'functions.php' ), "register_block_type( get_theme_file_path( 'blocks/fit-row' ) );\n\tregister_block_type( get_theme_file_path( 'blocks/partner-levels' ), array( 'skip_inner_blocks' => true ) );\n\tregister_block_type( get_theme_file_path( 'blocks/partner-level' ) );\n\tregister_block_type( get_theme_file_path( 'blocks/partner-glance' ) );" ),
	),
	array(
		array( 'dependencies' => array( 'wp-blocks', 'wp-block-editor', 'wp-element' ), 'version' => '9.9.9' ),
		array( 'dependencies' => array( 'wp-blocks', 'wp-block-editor', 'wp-element', 'wp-components', 'wp-i18n' ), 'version' => '9.9.9' ),
		array( 'dependencies' => array( 'wp-blocks', 'wp-block-editor', 'wp-element', 'wp-components', 'wp-i18n', 'wp-data' ), 'version' => '9.9.9' ),
		true,
	) );

$levels_js = theme_file( 'blocks/partner-levels/index.js' );
$level_js  = theme_file( 'blocks/partner-level/index.js' );
$glance_js = theme_file( 'blocks/partner-glance/index.js' );

// A dynamic block saves nothing the editor checks against what a later release would save.
ck( 'in the editor the levels hold Partner levels only and start with one empty level; a level edits its name, tag, amount and lead inline, the lead alone with bold and italic, and its short amount and its items, one to a line, in the block\'s settings; the table is drawn from the editor\'s own Partner levels block; the levels save their levels alone, a level and the table nothing, and none is drawn by the server in the editor',
	array(
		(bool) preg_match( "/allowedBlocks: \[ 'wpcredits\/partner-level' \]/", $levels_js ),
		(bool) preg_match( "/template: \[ \[ 'wpcredits\/partner-level' \] \]/", $levels_js ),
		preg_match_all( '/el\( RichText, \{\s*tagName: \'([a-z0-9]+)\',\s*(?:className: \'[a-z_ -]+\',\s*)?value: attributes\.(name|tag|amount|lead),\s*onChange: [^\n]+\n\s*placeholder: [^\n]+\n\s*allowedFormats: (\[\]|FORMATS),/', $level_js, $level_rich, PREG_SET_ORDER ) ? array_map( static function ( $one ) { return $one[2] . ' ' . $one[1] . ' ' . $one[3]; }, $level_rich ) : array(),
		(bool) preg_match( '/el\( components\.TextControl, \{\s*label: __\( \'[^\']+\', \'wpcredits-theme\' \),\s*value: attributes\.short/', $level_js ),
		(bool) preg_match( '/el\( components\.TextareaControl, \{\s*label: __\( \'[^\']+\', \'wpcredits-theme\' \),\s*value: lines\( attributes\.items \)/', $level_js ),
		(bool) preg_match( "/getBlocksByName\( 'wpcredits\/partner-levels' \)/", $glance_js ) && false !== strpos( $glance_js, 'data.useSelect(' ),
		(bool) preg_match( '/save: function \(\) \{\s*return el\( blockEditor\.InnerBlocks\.Content \);\s*\}/', $levels_js ),
		(bool) preg_match( '/save: function \(\) \{\s*return null;\s*\}/', $level_js ),
		(bool) preg_match( '/save: function \(\) \{\s*return null;\s*\}/', $glance_js ),
		substr_count( $levels_js . $level_js . $glance_js, 'ServerSideRender' ),
	),
	array( true, true, array( 'name span []', 'tag span []', 'amount p []', 'lead p FORMATS' ), true, true, true, true, true, true, 0 ) );

// Ruling P1: no English text default in block.json; the table's three words fall back to the translated
// strings 1.31.11's pattern used, in render.php and in the editor. The final review of theme 1.32.1: in the
// editor each field's value is what is typed, '' while nothing is, and the translated string its
// placeholder, so deleting a field's last character leaves it empty rather than bringing the default back;
// the table's cells say the word the page draws.
ck( 'the table\'s head word and its two cell words are the strings 1.31.11\'s pattern translated, where the page draws them and as the editor\'s placeholders, each field\'s value what is typed',
	array(
		substr_count( $glance_js, "__( 'Recognition', 'wpcredits-theme' )" ),
		substr_count( $glance_js, "_x( 'Yes', 'a partnership level has this recognition', 'wpcredits-theme' )" ),
		substr_count( $glance_js, "_x( 'No', 'a partnership level does not have this recognition', 'wpcredits-theme' )" ),
		preg_match_all( '/value: typed\( attributes\.(label|yes|no) \),\s*placeholder: (labelWord|yesWord|noWord),/', $glance_js, $typed_fields, PREG_SET_ORDER ) ? array_map( static function ( $one ) { return $one[1] . ' ' . $one[2]; }, $typed_fields ) : array(),
		substr_count( theme_file( 'inc/partners.php' ), "__( 'Recognition', 'wpcredits-theme' )" ),
		substr_count( theme_file( 'inc/partners.php' ), "_x( 'Yes', 'a partnership level has this recognition', 'wpcredits-theme' )" ),
		substr_count( theme_file( 'inc/partners.php' ), "_x( 'No', 'a partnership level does not have this recognition', 'wpcredits-theme' )" ),
	),
	array( 1, 1, 1, array( 'label labelWord', 'yes yesWord', 'no noWord' ), 1, 1, 1 ) );

// The sections that hold the example levels, as the Site Editor saves them.
$sections        = wpcredits_test_example_sections();
$sections_levels = wpcredits_test_block_in( $sections, 'wpcredits/partner-levels' );
$sections_glance = wpcredits_test_block_in( $sections, 'wpcredits/partner-glance' );

ck( 'the levels written as blocks: the levels block, a level block for each level with the level as its attributes, and the table block with none; no Custom HTML is in it',
	array(
		$sections_levels ? array_map( static function ( $parsed ) { return array( $parsed['blockName'], $parsed['attrs'] ); }, $sections_levels['innerBlocks'] ) : null,
		$sections_levels ? trim( implode( '', array_filter( $sections_levels['innerContent'], 'is_string' ) ) ) : null,
		$sections_glance ? $sections_glance['attrs'] : null,
		substr_count( $sections, '<!-- wp:html' ),
	),
	array(
		array_map( static function ( $level ) { return array( 'wpcredits/partner-level', $level ); }, $examples ),
		'',
		array(),
		0,
	) );

ck( 'each sits in its own section, after the section\'s head: the levels in #levels, the table in #glance, named by its heading',
	array(
		count( $saved_px->query( '//div[@id="levels"]/ul[@class="wpc-partners-levels__grid"]' ) ),
		count( $saved_px->query( '//div[@id="glance"]/div[@class="wpc-partners-glance__scroll"]/table' ) ),
		found( $saved_px, '//div[@id="glance"]//h2', 'id' ),
	),
	array( 1, 1, array( 'wpc-partners-glance-title' ) ) );

// The proof a page looks as it did. bin/fixtures/saved-partners.html is a template as 1.31.11 saved it,
// whose cards and table 1.32.0 kept: its Custom HTML blocks hold five levels as 1.31.11 drew them.
$levels_131 = wpcredits_test_example_saved_levels();
$fixture    = theme_file( 'bin/fixtures/saved-partners.html' );

/**
 * The cards' list in some markup, from its opening tag to the closing tag at the start of a line.
 *
 * @param string $html Markup.
 * @return string
 */
function grid_of( $html ) {
	return preg_match( '#<ul class="wpc-partners-levels__grid">.*?\n</ul>#s', $html, $found ) ? $found[0] : '';
}

/**
 * The table's scroll region in some markup, the table in it.
 *
 * @param string $html Markup.
 * @return string
 */
function table_of( $html ) {
	return preg_match( '#<div class="wpc-partners-glance__scroll".*?</table>\n</div>#s', $html, $found ) ? $found[0] : '';
}

$drawn_levels = do_blocks( (string) theme_call( 'wpcredits_partner_levels_markup', $levels_131 ) );
$drawn_glance = table_of( with_saved( (string) theme_call( 'wpcredits_partner_levels_markup', $levels_131 ) . "\n\n" . (string) theme_call( 'wpcredits_partner_glance_markup' ) )['page'] );
$items        = array_merge( array(), ...array_column( $levels_131, 'items' ) );
$row_at       = 0;
$rows_now     = preg_replace_callback(
	'#<th scope="row">[^<]*</th>#',
	static function () use ( &$row_at, $items ) {
		return '<th scope="row">' . esc_html( $items[ $row_at++ ] ?? '' ) . '</th>';
	},
	table_of( $fixture )
);

ck( 'today\'s levels block, holding 1.31.11\'s five levels, draws the cards byte for byte as 1.31.11 drew them, between the new lines its Custom HTML block held them in, so the #levels section is what it was',
	array( '' !== grid_of( $fixture ), $drawn_levels === "\n" . grid_of( $fixture ) . "\n" ),
	array( true, true ) );

ck( 'today\'s table block, beside those five levels, draws 1.31.11\'s table byte for byte but for its fifteen rows\' words, now the levels\' items in their own words: the region and its name, the head, and the Yes and No of every cell as they were',
	array( 15 === $row_at, '' !== table_of( $fixture ), $drawn_glance === $rows_now ),
	array( true, true, true ) );

ck( 'the rows read as the items do, each level\'s in its order, the lowest level\'s first',
	array(
		found( dom_of( $drawn_glance ), '//tbody/tr/th' ),
		found( dom_of( table_of( $fixture ) ), '//tbody/tr/th' ),
	),
	array(
		$items,
		array_map( static function ( $row ) { return 'Example row ' . $row; }, range( 1, 15 ) ),
	) );

/**
 * A Partner level block, as block markup.
 *
 * @param array $attributes Its attributes.
 * @return string
 */
function level_block( array $attributes ) {
	return wpcredits_hub_block_markup( 'wpcredits/partner-level', $attributes );
}

/**
 * The Partner levels block holding a level for each of some levels' attributes, as block markup.
 *
 * @param array[] $levels Each level's attributes.
 * @return string
 */
function levels_block( array $levels ) {
	return wpcredits_hub_block_markup( 'wpcredits/partner-levels', array(), array_map( 'level_block', $levels ) );
}

$plain_level = array(
	'name'   => 'Example one',
	'amount' => '123 a year',
	'short'  => '123',
	'lead'   => 'For companies.',
	'items'  => array( 'Name on the page' ),
);

$no_tag     = do_blocks( levels_block( array( $plain_level + array( 'tag' => '' ), array_merge( $plain_level, array( 'name' => 'Spaced', 'tag' => " \u{00A0} " ) ) ) ) );
$tagged     = do_blocks( levels_block( array( $plain_level + array( 'tag' => 'Funds &amp; names' ) ) ) );
$bare       = do_blocks( levels_block( array( array( 'name' => 'Bare' ) ) ) );
$no_lead    = do_blocks( levels_block( array( array_merge( $plain_level, array( 'lead' => '', 'amount' => '  ', 'items' => array( '', '  ' ) ) ) ) ) );
$nameless   = do_blocks( levels_block( array( array_merge( $plain_level, array( 'name' => ' <strong></strong> ' ) ) ) ) );
$no_levels  = do_blocks( levels_block( array() ) );
$rich_level = do_blocks( levels_block( array( array_merge( $plain_level, array( 'name' => '<strong>Example one</strong> &amp; <a href="https://site.example/">co</a>', 'lead' => 'For <em>companies</em>.', 'items' => array( 'Logo <b>and</b> a & b' ) ) ) ) ) );

ck( 'nothing empty is printed: an empty tag no tag and no program class, an empty lead or amount no paragraph, no items no list; a level with no name is a draft and draws nothing, and the levels with no level to draw print nothing at all',
	array(
		array( substr_count( $no_tag, 'wpc-partners-tag' ), substr_count( $no_tag, 'wpc-partners-level--program' ), substr_count( $no_tag, '<li class="wpc-partners-level">' ) ),
		array( substr_count( $tagged, '<li class="wpc-partners-level wpc-partners-level--program">' ), substr_count( $tagged, '<h3 class="wpc-partners-level__name">Example one <span class="wpc-partners-tag">Funds &amp; names</span></h3>' ) ),
		$bare,
		array( substr_count( $no_lead, 'wpc-partners-level__lead' ), substr_count( $no_lead, 'wpc-partners-level__amount' ), substr_count( $no_lead, 'wpc-partners-level__items' ), substr_count( $no_lead, '<li>' ) ),
		$nameless,
		$no_levels,
	),
	array(
		array( 0, 0, 2 ),
		array( 1, 1 ),
		"\n<ul class=\"wpc-partners-levels__grid\">\n\t<li class=\"wpc-partners-level\">\n\t\t<h3 class=\"wpc-partners-level__name\">Bare</h3>\n\t</li>\n</ul>\n",
		array( 0, 0, 0, 0 ),
		'',
		'',
	) );

ck( 'the texts edited inline keep the editor\'s bold and italic and lose any other tag, their words kept; an item is text, printed as typed',
	array(
		substr_count( $rich_level, '<h3 class="wpc-partners-level__name"><strong>Example one</strong> &amp; co</h3>' ),
		substr_count( $rich_level, '<p class="wpc-partners-level__lead">For <em>companies</em>.</p>' ),
		substr_count( $rich_level, '<li>Logo &lt;b&gt;and&lt;/b&gt; a &amp; b</li>' ),
	),
	array( 1, 1, 1 ) );

echo "\n=== One source: the levels of the Partners template in use (D6, ruling R2) ===\n";

/**
 * The levels the theme reads, and the plugin's form is handed, with a copy of the Partners template
 * saved, or with none, each read afresh, as a new request reads them.
 *
 * @param string|null $content The saved copy's content, or null for none.
 * @param string      $status  The saved copy's status.
 * @return array{levels: array, form: array, page: string}
 */
function with_saved( $content, $status = 'publish' ) {
	// The template parts saved (theme 1.32.1) stay while a check reads: it puts them there, and takes them away.
	$GLOBALS['block_templates'] = array_filter( $GLOBALS['block_templates'], static function ( $key ) { return 0 === strpos( (string) $key, 'part:' ); }, ARRAY_FILTER_USE_KEY );

	if ( null !== $content ) {
		wpcredits_test_saved_template( 'page-partners', $content, $status );
	}

	theme_call( 'wpcredits_partner_levels_reset' );

	$read = array(
		'levels' => theme_call( 'wpcredits_partner_levels' ),
		'form'   => apply_filters( 'wpcpm_partner_levels', array() ),
		'page'   => null === $content ? partners_page() : partners_page( $content ),
	);

	$GLOBALS['block_templates'] = array_filter( $GLOBALS['block_templates'], static function ( $key ) { return 0 === strpos( (string) $key, 'part:' ); }, ARRAY_FILTER_USE_KEY );
	theme_call( 'wpcredits_partner_levels_reset' );

	return $read;
}

wpcredits_test_saved_template( 'page-partners', wpcredits_test_example_template() );
theme_call( 'wpcredits_partner_levels_reset' );
$GLOBALS['template_reads'] = 0;
$asked                     = array( theme_call( 'wpcredits_partner_levels' ), theme_call( 'wpcredits_partner_levels' ), apply_filters( 'wpcpm_partner_levels', array() ) );
$reads_once                = $GLOBALS['template_reads'];
theme_call( 'wpcredits_partner_levels_reset' );
theme_call( 'wpcredits_partner_levels' );
$reads_after_reset = $GLOBALS['template_reads'];

$GLOBALS['block_templates'] = array();
theme_call( 'wpcredits_partner_levels_reset' );

ck( 'the template is read once a request, however often the levels are asked for, and again after a reset',
	array( $asked[0] === $examples, $asked[1] === $asked[0], 2 === count( $asked[2] ), $reads_once, $reads_after_reset ),
	array( true, true, true, 1, 2 ) );

$edited_levels = $examples;

$edited_levels[0]['name']     = 'Example renamed level';
$edited_levels[0]['items'][4] = 'Example item E, reworded';
unset( $edited_levels[1]['tag'] );
$edited_levels[] = array(
	'name'   => 'Example level three',
	'amount' => 'From 789 a year',
	'short'  => 'From 789',
	'lead'   => 'Everything in Example level two, plus:',
	'items'  => array( 'Example item K' ),
);

$edited_markup = (string) theme_call( 'wpcredits_partner_levels_markup', $edited_levels );
$edited        = with_saved( wpcredits_test_example_template( wpcredits_test_example_sections( $edited_markup ) ) );
$edited_px     = dom_of( $edited['page'] );

ck( 'a saved copy with its levels edited in the Site Editor: its levels block\'s levels, found inside the sections that hold it, are the levels, the page\'s cards and table both follow them, and the plugin\'s form is handed them',
	array(
		$edited['levels'] === $edited_levels,
		array_column( $edited['form'], 'name' ),
		$edited['form'][0]['items'] ?? null,
		array_key_exists( 'tag', $edited['form'][1] ?? array( 'tag' => '' ) ),
		found( $edited_px, '//li[contains(@class,"wpc-partners-level")]/h3' ),
		found( $edited_px, '//table/thead/tr/th' ),
		count( $edited_px->query( '//table/tbody/tr' ) ),
		found( $edited_px, '//table/tbody/tr[last()]/*' ),
	),
	array(
		true,
		array( 'Example renamed level', 'Example level two', 'Example level three' ),
		array( 'Example item A', 'Example item B', 'Example item C', 'Example item D', 'Example item E, reworded' ),
		false,
		array( 'Example renamed level', 'Example level two', 'Example level three' ),
		array( 'Recognition', 'Example renamed level 123', 'Example level two From 456', 'Example level three From 789' ),
		11,
		array( 'Example item K', 'No', 'No', 'Yes' ),
	) );

$emptied = with_saved( wpcredits_test_example_template( wpcredits_test_example_sections( '<!-- wp:wpcredits/partner-levels /-->' ) ) );

ck( 'a saved copy whose levels block an Administrator emptied: no levels, so no cards and no table, and the plugin\'s form is handed none, so it names the Partners page instead',
	array( $emptied['levels'], $emptied['form'], grid_of( $emptied['page'] ), substr_count( $emptied['page'], '<table' ), substr_count( $emptied['page'], 'wpc-partners-glance__scroll' ) ),
	array( array(), array(), '', 0, 0 ) );

/**
 * A level of plain text as the plugin's form is handed it: no short amount, its tag last.
 *
 * @param array $level The level.
 * @return array
 */
function form_level( array $level ) {
	$tag = array_intersect_key( $level, array( 'tag' => '' ) );

	return array_diff_key( $level, array( 'short' => '', 'tag' => '' ) ) + $tag;
}

$from_31   = with_saved( $fixture );
$neither   = with_saved( (string) preg_replace( '#<!-- wp:html -->\s*<ul class="wpc-partners-levels__grid">.*?<!-- /wp:html -->#s', '', $fixture ) );
$glance_on_source = str_replace( '<!-- wp:html -->' . "\n" . table_of( $fixture ) . "\n" . '<!-- /wp:html -->', '<!-- wp:wpcredits/partner-glance /-->', (string) preg_replace( '#<!-- wp:html -->\s*<ul class="wpc-partners-levels__grid">.*?<!-- /wp:html -->#s', '', $fixture ) );
$glance_on        = with_saved( $glance_on_source );

ck( 'a saved copy with no levels block but 1.31\'s cards (live\'s, before its migration): the levels are read from those cards, and are its five; the form is handed what 1.31.11 handed it',
	array( $from_31['levels'] === $levels_131, $from_31['form'] === array_map( 'form_level', $levels_131 ) ),
	array( true, true ) );

ck( 'a saved copy with neither the levels block nor 1.31\'s cards: no levels, and the form is handed none; a table block there draws nothing',
	array( $neither['levels'], $neither['form'], substr_count( $glance_on_source, '<!-- wp:wpcredits/partner-glance /-->' ), substr_count( $glance_on_source, 'wpc-partners-levels__grid' ), $glance_on['levels'], substr_count( $glance_on['page'], 'wpc-partners-glance__scroll' ) ),
	array( array(), array(), 1, 0, array(), 0 ) );

// A pattern registered with the example levels in it, which the saved copy refers to.
$GLOBALS['test_patterns'] = array( 'wpcredits/example-levels' => wpcredits_test_example_sections() );

$by_pattern = with_saved( wpcredits_test_example_template( '<!-- wp:pattern {"slug":"wpcredits/example-levels"} /-->' ) );
$unknown    = with_saved( '<!-- wp:pattern {"slug":"wpcredits/no-such-pattern"} /-->' );
$trashed    = with_saved( wpcredits_test_example_template(), 'trash' );

$GLOBALS['test_patterns'] = array();

ck( 'a saved copy that refers to a pattern with levels in it is read through the pattern; a pattern the site does not have holds nothing; a saved copy in the trash is not the template in use, so the theme\'s file is, which has no levels',
	array( $by_pattern['levels'] === $examples, $unknown['levels'], $trashed['levels'] ),
	array( true, array(), array() ) );

// Theme 1.32.1: an Administrator can turn the #levels group into a synced pattern (a `wp_block` post, which
// the template then refers to with `core/block`) or into a template part (`core/template-part`), as the
// Site Editor offers for any group. The levels block is then in the post's or the part's content, and the
// reading follows the reference as WordPress draws it: a synced pattern only while it is published and has
// no password, a template part of this theme only, its saved copy only while published, else the theme's file.
// The stand-in renders no core block, so the checks are of the levels read, the table drawn from them (a
// block of this theme) and the form's list; the cards are the synced content's own to draw.

/**
 * A synced pattern, as core's get_post() answers for its ID.
 *
 * @param int    $id       The post's ID.
 * @param string $content  Its content, block markup.
 * @param string $status   Its status.
 * @param string $type     Its post type.
 * @param string $password Its password.
 */
function synced( $id, $content, $status = 'publish', $type = 'wp_block', $password = '' ) {
	$GLOBALS['synced'][ $id ] = (object) array(
		'ID'            => $id,
		'post_type'     => $type,
		'post_status'   => $status,
		'post_content'  => $content,
		'post_password' => $password,
	);
}

/**
 * The levels read from a Partners template, the form handed and the table drawn, with the table block
 * placed in the template after the levels group, however that group is held.
 *
 * @param string $content The template's content.
 * @return array{levels: array, form: array, table: int}
 */
function read_with_table( $content ) {
	$read = with_saved( $content );

	return array(
		'levels' => $read['levels'],
		'form'   => $read['form'],
		'table'  => count( dom_of( $read['page'] )->query( '//table' ) ),
	);
}

$levels_group_re = '#(<!-- wp:group \{"align":"wide","anchor":"levels".*?<!-- /wp:group -->)\s*(?=<!-- wp:group \{"align":"wide","anchor":"glance")#s';

preg_match( $levels_group_re, $sections, $levels_group );

$levels_group_markup = $levels_group[1] ?? '';
$in_template         = static function ( $held ) use ( $levels_group_re, $sections ) {
	return wpcredits_test_example_template( (string) preg_replace( $levels_group_re, $held . "\n\n", $sections ) );
};
$synced_ref          = '<!-- wp:block {"ref":501} /-->';
$part_ref            = '<!-- wp:template-part {"slug":"partners-levels-part","theme":"wpcredits-theme"} /-->';

$GLOBALS['synced'] = array();
synced( 501, $levels_group_markup );
synced( 502, '<!-- wp:block {"ref":502} /-->' );
synced( 503, '<!-- wp:paragraph --><p>Around.</p><!-- /wp:paragraph -->' . "\n" . '<!-- wp:block {"ref":501} /-->' );
synced( 504, str_replace( (string) theme_call( 'wpcredits_partner_levels_markup', $examples ), $edited_markup, $levels_group_markup ) );
synced( 505, $levels_group_markup, 'draft' );
synced( 506, $levels_group_markup, 'trash' );
synced( 507, $levels_group_markup, 'publish', 'wp_block', 'secret' );
synced( 508, $levels_group_markup, 'publish', 'page' );
synced( 509, '<!-- wp:block {"ref":510} /-->' );
synced( 510, '<!-- wp:block {"ref":509} /-->' . "\n" . $levels_group_markup );

$by_ref = static function ( $ref ) use ( $in_template ) {
	return read_with_table( $in_template( '<!-- wp:block {"ref":' . $ref . '} /-->' ) );
};

$synced_read  = read_with_table( $in_template( $synced_ref ) );
$synced_edit  = $by_ref( 504 );
$synced_deep  = $by_ref( 503 );
$synced_loop  = $by_ref( 509 );
$synced_gone  = array_map( $by_ref, array( 502, 505, 506, 507, 508, 999, 0 ) );

ck( 'a saved copy whose levels group an Administrator made a synced pattern refers to it with core/block: the levels are read from the pattern\'s content, so the table is drawn and the form is handed the two levels, as with the group in the template',
	array( $synced_read['levels'] === $examples, $synced_read['form'] === $open, $synced_read['table'] ),
	array( true, true, 1 ) );

ck( 'the synced pattern is the source: an edit of its levels is what the table and the form follow; a synced pattern inside another is followed, and two that refer to each other, or one to itself, are read once, not for ever',
	array(
		array_column( $synced_edit['levels'], 'name' ),
		array_column( $synced_edit['form'], 'name' ),
		$synced_edit['table'],
		$synced_deep['levels'] === $examples,
		$synced_loop['levels'] === $examples,
		$by_ref( 502 )['levels'],
	),
	array(
		array( 'Example renamed level', 'Example level two', 'Example level three' ),
		array( 'Example renamed level', 'Example level two', 'Example level three' ),
		1,
		true,
		true,
		array(),
	) );

ck( 'a synced pattern WordPress does not draw is not read, so the page shows no levels and the form names the page: one in draft or in the trash, one with a password, a post that is no synced pattern, an ID no post has and none',
	array_map( static function ( $read ) { return array( $read['levels'], $read['form'], $read['table'] ); }, $synced_gone ),
	array_fill( 0, 7, array( array(), array(), 0 ) ) );

// A template part of this theme holds the group: its saved copy, published.
$GLOBALS['part_reads'] = 0;
wpcredits_test_saved_template( 'partners-levels-part', $levels_group_markup, 'publish', 'wp_template_part' );

$part_read   = read_with_table( $in_template( $part_ref ) );
$part_no_say = read_with_table( $in_template( '<!-- wp:template-part {"slug":"partners-levels-part"} /-->' ) );
$part_reads  = $GLOBALS['part_reads'];
$part_other  = read_with_table( $in_template( '<!-- wp:template-part {"slug":"partners-levels-part","theme":"another-theme"} /-->' ) );
$part_none   = read_with_table( $in_template( '<!-- wp:template-part {"slug":"no-such-part","theme":"wpcredits-theme"} /-->' ) );

wpcredits_test_saved_template( 'partners-levels-part', $levels_group_markup, 'draft', 'wp_template_part' );

$part_draft = read_with_table( $in_template( $part_ref ) );

wpcredits_test_saved_template( 'header', $levels_group_markup, 'publish', 'wp_template_part' );

$part_over_file = read_with_table( $in_template( '<!-- wp:template-part {"slug":"header","theme":"wpcredits-theme"} /-->' ) );

$GLOBALS['block_templates'] = array();
$GLOBALS['synced']          = array();
theme_call( 'wpcredits_partner_levels_reset' );

ck( 'a saved copy whose levels group an Administrator made a template part is read through the part, found by its slug in this theme (a part with no theme named is this theme\'s, as core has it): the levels are read, the table drawn and the form handed them; the part is asked of WordPress, not of the theme\'s files alone',
	array( $part_read['levels'] === $examples, $part_read['form'] === $open, $part_read['table'], $part_no_say['levels'] === $examples, $part_reads > 0 ),
	array( true, true, 1, true, true ) );

ck( 'a part of another theme, a part that does not exist, and a saved copy of a part in draft, which WordPress does not draw (the theme\'s own file is, and holds no levels), are no source of levels; a saved copy of a part published takes the place of the theme\'s file of that name',
	array(
		array( $part_other['levels'], $part_other['table'] ),
		array( $part_none['levels'], $part_none['table'] ),
		array( $part_draft['levels'], $part_draft['table'] ),
		array( $part_over_file['levels'] === $examples, $part_over_file['table'] ),
	),
	array( array( array(), 0 ), array( array(), 0 ), array( array(), 0 ), array( true, 1 ) ) );

// Theme 1.32.1, the final review: the reading looks through the template's own blocks first, at every
// depth, and follows what they refer to (patterns, synced patterns, template parts) only when the levels
// block is not among them. The Partners template opens with two template parts, the WordPress.org bar and
// the header, which hold no levels: a saved copy whose levels block is in its own blocks reads neither.
// Where a copy holds a levels block in its own blocks and another in what it refers to, its own is read.
$GLOBALS['synced'] = array();
synced( 504, str_replace( (string) theme_call( 'wpcredits_partner_levels_markup', $examples ), $edited_markup, $levels_group_markup ) );

$GLOBALS['part_reads'] = 0;
$own_first             = with_saved( wpcredits_test_example_template() );
$own_first_reads       = $GLOBALS['part_reads'];
$own_and_ref           = read_with_table( str_replace( $levels_group_markup, '<!-- wp:block {"ref":504} /-->' . "\n\n" . $levels_group_markup, wpcredits_test_example_template() ) );
$GLOBALS['part_reads'] = 0;
$ref_only              = read_with_table( $in_template( '<!-- wp:block {"ref":504} /-->' ) );
$ref_only_reads        = $GLOBALS['part_reads'];

$GLOBALS['synced'] = array();
theme_call( 'wpcredits_partner_levels_reset' );

ck( 'a saved copy whose levels block is in its own blocks is read without a template part being read: the levels are found before the WordPress.org bar and the header are looked into; a copy with the levels only in a synced pattern still finds them there, the parts before it looked into first, in their order',
	array( $own_first['levels'] === $examples, $own_first_reads, array_column( $ref_only['levels'], 'name' ), $ref_only_reads ),
	array( true, 0, array( 'Example renamed level', 'Example level two', 'Example level three' ), 2 ) );

ck( 'a saved copy with a levels block in its own blocks and another in a synced pattern it refers to, the reference first in the markup: its own block is the source, of the levels, the table and the form',
	array( $own_and_ref['levels'] === $examples, array_column( $own_and_ref['form'], 'name' ), $own_and_ref['table'] ),
	array( true, array( 'Example level one', 'Example level two' ), 1 ) );

// Theme 1.32.1, the final review: core's block visibility (WordPress 7.0 and later). An Administrator can
// hide any block in the Site Editor, from the block's menu, which saves `"metadata":{"blockVisibility":false}`
// in its comment, and core then draws it as nothing (wp_render_block_visibility_support(), hooked here as
// wpcredits_test_block_visibility()): a hidden level has no card, and a hidden levels block, or a hidden
// block around it, draws no card at all. The table and the plugin's form follow the page: a hidden level
// is no level, and a levels block hidden, or under a hidden block, is a template that shows no levels, so
// none, never the 1.31 cards' reading. A block hidden at some window sizes only is still on the page,
// shown at the others, so its levels stay.
add_filter( 'render_block', 'wpcredits_test_block_visibility', 10, 2 );

/**
 * Some block markup with the first block that opens so given a `metadata` attribute, as the Site
 * Editor's block menu saves a block hidden. A check whose block is not there cannot be set up, so it
 * stops the run.
 *
 * @param string $markup  Block markup.
 * @param string $opening The block's opening comment, whole (`<!-- wp:html -->`) or up to the `{` of
 *                        its attributes (`<!-- wp:group {`), the first key after it if need be.
 * @param mixed  $visible The `blockVisibility` value: false, hidden everywhere, or a viewport setting.
 * @return string
 */
function hidden_in( $markup, $opening, $visible = false ) {
	$metadata = '"metadata":' . json_encode( array( 'blockVisibility' => $visible ) );
	$at       = strpos( $markup, $opening );

	if ( false === $at ) {
		throw new RuntimeException( 'hidden_in(): the markup has no ' . $opening );
	}

	$given = false !== strpos( $opening, '{' ) ? str_replace( '{', '{' . $metadata . ',', $opening ) : (string) preg_replace( '#\s*(/?-->)$#', ' {' . $metadata . '} $1', $opening );

	return substr_replace( $markup, $given, $at, strlen( $opening ) );
}

/**
 * What the cards, the table and the form say for a saved Partners template: the levels each names, in
 * its order, and the table's rows.
 *
 * @param string $content The template's content.
 * @return array{levels: string[], cards: string[], table: string[], form: string[], rows: string[], items: string[]}
 */
function what_each_says( $content ) {
	$read = with_saved( $content );
	$page = dom_of( $read['page'] );

	return array(
		'levels' => array_column( (array) $read['levels'], 'name' ),
		'cards'  => found( $page, '//li[contains(concat(" ", normalize-space(@class), " "), " wpc-partners-level ")]/h3/text()[1]' ),
		'table'  => found( $page, '//thead//span[@class="wpc-partners-glance__level"]' ),
		'form'   => array_column( (array) $read['form'], 'name' ),
		'rows'   => found( $page, '//tbody/tr/th' ),
		'items'  => array_merge( array(), ...array_column( (array) $read['form'], 'items' ) ),
	);
}

$levels_markup  = (string) theme_call( 'wpcredits_partner_levels_markup', $examples );
$hide_first = static function ( $visible ) use ( $levels_markup ) {
	return hidden_in( $levels_markup, '<!-- wp:wpcredits/partner-level {"name":"Example level one"', $visible );
};
$with_levels    = static function ( $markup ) {
	return wpcredits_test_example_template( wpcredits_test_example_sections( $markup ) );
};
$one            = array( 'Example level two' );
$both           = array_column( $examples, 'name' );

$hidden_level    = what_each_says( $with_levels( $hide_first( false ) ) );
$level_on_phones = what_each_says( $with_levels( $hide_first( array( 'viewport' => array( 'mobile' => false ) ) ) ) );
$phone_page      = with_saved( $with_levels( $hide_first( array( 'viewport' => array( 'mobile' => false ) ) ) ) )['page'];

ck( 'a level an Administrator hid is no level: the page draws the other card, the table its column and the rows of its items alone, and the plugin\'s form is handed it alone; a level hidden on phones only stays a level in all three, its card drawn with core\'s class that hides it at that size',
	array(
		array( $hidden_level['levels'], $hidden_level['cards'], $hidden_level['table'], $hidden_level['form'], $hidden_level['rows'] === $hidden_level['items'], count( $hidden_level['rows'] ) ),
		array( $level_on_phones['levels'], $level_on_phones['cards'], $level_on_phones['table'], $level_on_phones['form'], count( $level_on_phones['rows'] ) ),
		substr_count( $phone_page, '<li class="wpc-partners-level wp-block-hidden-mobile">' ),
	),
	array(
		array( $one, $one, $one, $one, true, 5 ),
		array( $both, $both, $both, $both, 10 ),
		1,
	) );

$none_said     = array( 'levels' => array(), 'cards' => array(), 'table' => array(), 'form' => array(), 'rows' => array(), 'items' => array() );
$levels_hidden = what_each_says( $with_levels( hidden_in( $levels_markup, '<!-- wp:wpcredits/partner-levels -->' ) ) );
$group_hidden  = what_each_says( hidden_in( wpcredits_test_example_template(), '<!-- wp:group {"align":"wide","anchor":"levels"', false ) );
$main_hidden   = what_each_says( hidden_in( wpcredits_test_example_template(), '<!-- wp:group {"tagName":"main"', false ) );
$with_31_cards = what_each_says( $with_levels( hidden_in( $levels_markup, '<!-- wp:wpcredits/partner-levels -->' ) . "\n\n" . hidden_in( '<!-- wp:html -->' . "\n" . grid_of( $fixture ) . "\n" . '<!-- /wp:html -->', '<!-- wp:html -->' ) ) );
$phones_markup = $with_levels( hidden_in( $levels_markup, '<!-- wp:wpcredits/partner-levels -->', array( 'viewport' => array( 'mobile' => false, 'tablet' => false ) ) ) );
$levels_phones = what_each_says( $phones_markup );
$phones_grid   = substr_count( with_saved( $phones_markup )['page'], '<ul class="wpc-partners-levels__grid wp-block-hidden-mobile wp-block-hidden-tablet">' );

ck( 'a levels block an Administrator hid, or the group around it, or the page\'s main around that: no card, no table, and the plugin\'s form is handed no level, so it names the Partners page; the same beside 1.31\'s cards in a hidden Custom HTML block, which the reading does not fall back to; a levels block hidden on phones and tablets only keeps its two levels',
	array( $levels_hidden, $group_hidden, $main_hidden, $with_31_cards, array( $levels_phones['levels'], $levels_phones['cards'], $levels_phones['table'], $levels_phones['form'], $phones_grid ) ),
	array( $none_said, $none_said, $none_said, $none_said, array( $both, $both, $both, $both, 1 ) ) );

$GLOBALS['synced'] = array();
synced( 501, $levels_group_markup );
synced( 504, str_replace( $levels_markup, $edited_markup, $levels_group_markup ) );
synced( 511, hidden_in( $levels_group_markup, '<!-- wp:group {"align":"wide","anchor":"levels"', false ) );

$ref_hidden    = read_with_table( $in_template( hidden_in( '<!-- wp:block {"ref":501} /-->', '<!-- wp:block {', false ) ) );
$in_ref_hidden = read_with_table( $in_template( '<!-- wp:block {"ref":511} /-->' ) );
$shown_after   = read_with_table( str_replace( $levels_group_markup, hidden_in( $levels_group_markup, '<!-- wp:group {"align":"wide","anchor":"levels"', false ) . "\n\n" . '<!-- wp:block {"ref":504} /-->', wpcredits_test_example_template() ) );

$GLOBALS['synced'] = array();
theme_call( 'wpcredits_partner_levels_reset' );

ck( 'a synced pattern holding the levels, hidden where the template refers to it, or with its group hidden inside it: no levels, no table, no form levels; a hidden levels group does not hide another levels block that is drawn, in a synced pattern after it: that one is the source',
	array(
		array( $ref_hidden['levels'], $ref_hidden['form'], $ref_hidden['table'] ),
		array( $in_ref_hidden['levels'], $in_ref_hidden['form'], $in_ref_hidden['table'] ),
		array( array_column( $shown_after['levels'], 'name' ), array_column( $shown_after['form'], 'name' ), $shown_after['table'] ),
	),
	array(
		array( array(), array(), 0 ),
		array( array(), array(), 0 ),
		array( array( 'Example renamed level', 'Example level two', 'Example level three' ), array( 'Example renamed level', 'Example level two', 'Example level three' ), 1 ),
	) );

remove_filter( 'render_block', 'wpcredits_test_block_visibility', 10 );

// Theme 1.32.1: WordPress draws a saved copy of the Partners template only while its post is published
// (get_block_templates() asks for `publish`), though get_block_template() answers with a copy in draft,
// auto-draft or the trash as well (wp-includes/block-template-utils.php): a copy in draft is not the
// template in use either.
$draft_copies = array();

foreach ( array( 'draft', 'auto-draft', 'trash' ) as $not_drawn ) {
	$draft_copies[ $not_drawn ] = with_saved( wpcredits_test_example_template(), $not_drawn )['levels'];
}

ck( 'a saved copy of the Partners template that WordPress does not draw is not the template in use, so the theme\'s file is, which has no levels: a copy in draft, auto-draft or the trash; only a published copy is',
	array( $draft_copies, with_saved( wpcredits_test_example_template(), 'publish' )['levels'] === $examples ),
	array( array_fill_keys( array( 'draft', 'auto-draft', 'trash' ), array() ), true ) );

// Theme 1.32.1: an item that is only a no-break space says nothing, though PHP's trim keeps it: the editor's
// own trim (tidy()) drops it from the list, so the page, the table and the form leave it out as well.
$nbsp = "\u{00A0}";
$nbsp_level = array_merge( $plain_level, array( 'items' => array( 'A', $nbsp, ' ' . $nbsp . ' ', 'B', "\u{2003}" . $nbsp ) ) );
$nbsp_read  = with_saved( levels_block( array( $nbsp_level, array( 'name' => 'Only blanks', 'items' => array( $nbsp, ' ' ) ) ) ) . wpcredits_partner_glance_markup() );
$nbsp_px    = dom_of( $nbsp_read['page'] );

ck( 'an item of only a no-break space (or any white space) is no item: the level the theme reads, the page\'s list, the table\'s rows and the plugin\'s form all hold the two real items, and a level with only such items has no list at all',
	array(
		array_column( $nbsp_read['levels'], 'items' ),
		found( $nbsp_px, '//ul[@class="wpc-partners-level__items"]/li' ),
		count( $nbsp_px->query( '//ul[@class="wpc-partners-level__items"]' ) ),
		found( $nbsp_px, '//tbody/tr/th' ),
		array_column( $nbsp_read['form'], 'items' ),
		count( $nbsp_px->query( '//li[not(normalize-space(translate(., "' . $nbsp . '", " ")))]' ) ),
	),
	array(
		array( array( 'A', 'B' ), array() ),
		array( 'A', 'B' ),
		1,
		array( 'A', 'B' ),
		array( array( 'A', 'B' ), array() ),
		0,
	) );

$rich = with_saved(
	levels_block(
		array(
			array(
				'name'   => '<strong>Example one</strong> &amp; co',
				'amount' => '123 a year, <em>paid</em> by card',
				'short'  => '123',
				'tag'    => 'Funds &amp; names',
				'lead'   => 'For companies,<br>large and small.',
				'items'  => array( 'Partners&#039; report', '<b>Bold</b> claim', '   ' ),
			),
			array(
				'name'  => '<em></em>',
				'items' => array( 'A draft level, with no name' ),
			),
			array(
				'name' => 'Example two',
				'tag'  => '<strong> </strong>',
			),
		)
	)
);

ck( 'what the plugin is handed is plain text, as it escapes what it prints: the rich texts\' tags taken out, a line break a space, entities read; an item, plain text already, as the page prints it, a tag in it a few characters; an item that is only spaces, a level with no name and a tag with no words left out; amount, lead and items there for every level',
	$rich['form'],
	array(
		array(
			'name'   => 'Example one & co',
			'amount' => '123 a year, paid by card',
			'lead'   => 'For companies, large and small.',
			'items'  => array( 'Partners\' report', '<b>Bold</b> claim' ),
			'tag'    => 'Funds & names',
		),
		array(
			'name'   => 'Example two',
			'amount' => '',
			'lead'   => '',
			'items'  => array(),
		),
	) );

ck( 'the levels the theme reads keep what the blocks hold, texts as rich text keeps them, for the page to draw',
	array_column( (array) $rich['levels'], 'name' ),
	array( '<strong>Example one</strong> &amp; co', 'Example two' ) );

// Theme 1.32.1, the final review: an item is plain text, typed in the level's settings and printed by the
// page and the table with esc_html(), so an angle bracket in it is a character. The form is handed it as
// the page shows it: its entities read and its white space run together, no tag taken out, which cut
// "Up to <5 students" to "Up to " and left "<3 mentors" out. Core's esc_html() leaves an entity as it is
// (it does not encode one again), so a browser shows "A &amp; B" as "A & B"; the stand-in's encodes it
// again, so what the page shows is worked out here as core prints it.
$angled_items = array( 'Up to <5 students', '<3 mentors', 'A &amp; B', 'Two   spaces' );
$angled       = with_saved( levels_block( array( array( 'name' => '<strong>Example one</strong>', 'items' => $angled_items ) ) ) . wpcredits_partner_glance_markup() );
$angled_px    = dom_of( $angled['page'] );
$as_core      = array_map( static function ( $item ) { return found( dom_of( '<li>' . htmlspecialchars( $item, ENT_QUOTES, 'UTF-8', false ) . '</li>' ), '//li' )[0]; }, $angled_items );

ck( 'an item reaches the plugin\'s form as the page shows it: "Up to <5 students" and "<3 mentors" whole, as the cards and the table print them, an entity read and white space run together; the name, rich text, still loses its tags',
	array(
		$angled['form'][0]['items'] ?? null,
		( $angled['form'][0]['items'] ?? null ) === $as_core,
		array_slice( found( $angled_px, '//ul[@class="wpc-partners-level__items"]/li' ), 0, 2 ),
		array_slice( found( $angled_px, '//tbody/tr/th' ), 0, 2 ),
		$angled['form'][0]['name'] ?? null,
	),
	array(
		array( 'Up to <5 students', '<3 mentors', 'A & B', 'Two spaces' ),
		true,
		array( 'Up to <5 students', '<3 mentors' ),
		array( 'Up to <5 students', '<3 mentors' ),
		'Example one',
	) );

echo "\n=== The table: its rows and its words ===\n";

/**
 * The table drawn on a page whose template holds some levels: the Partners template saved with those
 * levels, and the table block given some attributes.
 *
 * @param array[] $levels     Each level's attributes.
 * @param array   $attributes The table block's attributes.
 * @return string
 */
function glance_with( array $levels, array $attributes = array() ) {
	$GLOBALS['block_templates'] = array();
	wpcredits_test_saved_template( 'page-partners', levels_block( $levels ) );
	theme_call( 'wpcredits_partner_levels_reset' );

	$html = partners_page( wpcredits_hub_block_markup( 'wpcredits/partner-glance', $attributes ) );

	$GLOBALS['block_templates'] = array();
	theme_call( 'wpcredits_partner_levels_reset' );

	return $html;
}

/**
 * Each row of a table body: the words of its cells, the row's head first.
 *
 * @param DOMXPath $xpath The page.
 * @return string[][]
 */
function rows_of( DOMXPath $xpath ) {
	$rows = array();

	foreach ( $xpath->query( '//tbody/tr' ) as $row ) {
		$cells = array();

		foreach ( $xpath->query( './*', $row ) as $cell ) {
			$cells[] = trim( preg_replace( '/\s+/u', ' ', $cell->textContent ) );
		}

		$rows[] = $cells;
	}

	return $rows;
}

$two = array(
	array( 'name' => 'Low', 'short' => '1', 'items' => array( 'A', 'B' ) ),
	array( 'name' => 'High', 'short' => '', 'items' => array( 'C' ) ),
);
$two_px = dom_of( glance_with( $two ) );

ck( 'a row for every item of every level, the lowest level\'s first, Yes from the level that lists it upward; a level with no short amount has no amount in the head',
	array(
		found( $two_px, '//thead/tr/th' ),
		rows_of( $two_px ),
		count( $two_px->query( '//thead//span[@class="wpc-partners-glance__amount"]' ) ),
	),
	array(
		array( 'Recognition', 'Low 1', 'High' ),
		array( array( 'A', 'Yes', 'Yes' ), array( 'B', 'Yes', 'Yes' ), array( 'C', 'No', 'Yes' ) ),
		1,
	) );

ck( 'levels with no item compare nothing, and no levels at all: the table draws nothing, no empty table',
	array( glance_with( array( array( 'name' => 'Low' ), array( 'name' => 'High' ) ) ), glance_with( array() ) ),
	array( '', '' ) );

$worded = dom_of( glance_with( $two, array( 'label' => 'What it gives', 'yes' => 'Included', 'no' => 'Not included' ) ) );
$blank  = dom_of( glance_with( $two, array( 'label' => '  ', 'yes' => '', 'no' => ' ' ) ) );

$GLOBALS['translated'] = array(
	'Recognition'                                     => 'Reconnaissance & co',
	"a partnership level has this recognition\4Yes"   => 'Oui',
	"a partnership level does not have this recognition\4No" => 'Non',
);
$in_french      = dom_of( glance_with( $two ) );
$in_french_html = glance_with( $two );
$GLOBALS['translated'] = array();

ck( 'the head word and the two cell words: as typed in the block, and with none typed, or only spaces, the translated strings 1.31.11\'s pattern used, escaped where they are printed',
	array(
		array( found( $worded, '//thead/tr/th[1]' ), array_values( array_unique( found( $worded, '//tbody//td' ) ) ) ),
		array( found( $blank, '//thead/tr/th[1]' ), array_values( array_unique( found( $blank, '//tbody//td' ) ) ) ),
		array( found( $in_french, '//thead/tr/th[1]' ), array_values( array_unique( found( $in_french, '//tbody//td' ) ) ), substr_count( $in_french_html, '<th scope="col">Reconnaissance &amp; co</th>' ) ),
	),
	array(
		array( array( 'What it gives' ), array( 'Included', 'Not included' ) ),
		array( array( 'Recognition' ), array( 'Yes', 'No' ) ),
		array( array( 'Reconnaissance & co' ), array( 'Oui', 'Non' ), 1 ),
	) );

echo "\n=== Reading 1.31's cards, and writing the blocks ===\n";

ck( 'a template as 1.31.11 saved it reads as its five levels exactly: each its name, amount, tag, lead and items from the cards, and its short amount from the table\'s head, by column',
	theme_call( 'wpcredits_partner_levels_from_html', $fixture ) === $levels_131, true );

$cards_only = theme_call( 'wpcredits_partner_levels_from_html', grid_of( $fixture ) );
$edited_31  = theme_call( 'wpcredits_partner_levels_from_html', '<ul class="wpc-partners-levels__grid"><li class="wpc-partners-level"><h3 class="wpc-partners-level__name">Example one &amp; co <span class="wpc-partners-tag"> Example  tag </span></h3><p class="wpc-partners-level__lead">For <strong>companies</strong>.</p><ul class="wpc-partners-level__items"><li> One </li><li></li></ul></li><li class="wpc-partners-level"><h3 class="wpc-partners-level__name"> </h3></li></ul>' );

ck( 'cards with no table have no short amount; an Administrator\'s edit of the markup is read as plain text, spaces run together, an empty item and a level with no name left out; markup with no cards reads as no levels',
	array(
		is_array( $cards_only ) ? array_map( 'array_keys', $cards_only ) : null,
		$edited_31,
		theme_call( 'wpcredits_partner_levels_from_html', '' ),
		theme_call( 'wpcredits_partner_levels_from_html', '<p>No cards here.</p>' ),
	),
	array(
		array_merge( array_fill( 0, 4, array( 'name', 'amount', 'lead', 'items' ) ), array( array( 'name', 'amount', 'tag', 'lead', 'items' ) ) ),
		array( array( 'name' => 'Example one & co', 'amount' => '', 'tag' => 'Example tag', 'lead' => 'For companies.', 'items' => array( 'One' ) ) ),
		array(),
		array(),
	) );

$special = array(
	array(
		'name'   => 'Example one & <co>',
		'amount' => '123 a year',
		'short'  => '123',
		'tag'    => 'Funds "names"',
		'lead'   => 'Everything & more:',
		'items'  => array( 'A & B', 'C' ),
	),
	array(
		'name'   => 'Example two',
		'amount' => '',
		'lead'   => '',
		'tag'    => '',
		'items'  => array(),
	),
);
$special_block = wpcredits_test_block_in( (string) theme_call( 'wpcredits_partner_levels_markup', $special ), 'wpcredits/partner-levels' );

ck( 'the levels block as the Site Editor saves it: a level block for each level, its texts edited inline as rich text keeps them, escaped, its short amount and items as typed, an empty one not written, as the editor leaves out an attribute at its default; with no levels, the block alone; the table block with no attribute',
	array(
		$special_block ? array_map( static function ( $parsed ) { return $parsed['attrs']; }, $special_block['innerBlocks'] ) : null,
		theme_call( 'wpcredits_partner_levels_markup', array() ),
		theme_call( 'wpcredits_partner_glance_markup' ),
	),
	array(
		array(
			array( 'name' => 'Example one &amp; &lt;co&gt;', 'amount' => '123 a year', 'short' => '123', 'tag' => 'Funds &quot;names&quot;', 'lead' => 'Everything &amp; more:', 'items' => array( 'A & B', 'C' ) ),
			array( 'name' => 'Example two' ),
		),
		'<!-- wp:wpcredits/partner-levels /-->',
		'<!-- wp:wpcredits/partner-glance /-->',
	) );

ck( 'live\'s 1.31 cards, read and written as the levels block, draw byte for byte what they were',
	do_blocks( (string) theme_call( 'wpcredits_partner_levels_markup', (array) theme_call( 'wpcredits_partner_levels_from_html', $fixture ) ) ) === "\n" . grid_of( $fixture ) . "\n", true );

$GLOBALS['block_templates'] = array();
theme_call( 'wpcredits_partner_levels_reset' );

echo "\n=== What the menu's comments and the readme say (theme 1.32.9) ===\n";

$partners_php = theme_file( 'inc/partners.php' );
$file_header  = substr( $partners_php, 0, (int) strpos( $partners_php, '@package' ) );
$attrs_head   = substr( $partners_php, 0, (int) strpos( $partners_php, 'function wpcredits_partners_menu_attrs(' ) );
$attrs_doc    = substr( $attrs_head, (int) strrpos( $attrs_head, '/**' ) );
$item_head    = substr( $partners_php, 0, (int) strpos( $partners_php, 'function wpcredits_partners_menu_item(' ) );
$item_doc     = preg_replace( '/\s*\n\s*\*\s*/', ' ', substr( $item_head, (int) strrpos( $item_head, '/**' ) ) );
$readme       = theme_file( 'readme.txt' );

if ( preg_match( '/^3\. Build the header menu in the Site Editor\..*?(?=^4\. )/ms', $readme, $found ) ) {
	$step_3 = preg_replace( '/\s+/', ' ', $found[0] );
} else {
	$step_3 = '';
}

ck( 'inc/partners.php no longer speaks of the menu\'s two items: the menu has the Partners link and, for a visitor, two buttons',
	false === stripos( $partners_php, 'two items' ), true );

ck( 'the file header names the item the theme hooks, the Partners link while the levels are public, and that the Get involved menu\'s institution and sponsor rows ask it whom they are offered to; it says the two buttons of 1.32.7 to 1.32.11 are those rows now, and names the product owner',
	array(
		false !== strpos( $file_header, 'the "Partners" link' ),
		false !== strpos( preg_replace( '/\s*\n\s*\*\s*/', ' ', $file_header ), 'the Get involved menu\'s institution and sponsor rows' ),
		false !== strpos( preg_replace( '/\s*\n\s*\*\s*/', ' ', $file_header ), 'From 1.32.7 to 1.32.11 the menu ended with two buttons' ),
		false !== strpos( preg_replace( '/\s*\n\s*\*\s*/', ' ', $file_header ), 'the product owner, 5 November 2026' ),
	),
	array( true, true, true, true ) );

ck( 'the hook\'s docblock says the link is hooked while the levels are public, that the Get involved block follows it for a visitor in place of the two buttons, and why the link has a type of its own; it no longer speaks of the buttons\' class or of the Menu panel\'s buttons',
	array(
		false !== strpos( $item_doc, 'while the levels are public' ),
		false !== strpos( $item_doc, 'The Get involved block follows it for a visitor' ),
		false !== strpos( $item_doc, '`WPCREDITS_PARTNERS_LINK_HOOK`' ),
		false !== strpos( $item_doc, '`wpc-nav__panel-only`' ),
		false !== strpos( $item_doc, 'the product owner, 21 October 2026' ),
	),
	array( true, true, true, false, true ) );

ck( 'the attrs docblock no longer says a signed-in reader has no button unless a menu saved in the Site Editor holds one, nor names the retired Menu panel',
	array( false !== strpos( $attrs_doc, 'has no button unless' ), false !== strpos( preg_replace( '/\s*\n\s*\*\s*/', ' ', $attrs_doc ), 'Menu panel' ) ),
	array( false, false ) );

ck( 'setup step 3 of the readme says the theme adds Partners (while the levels are public) at the menu\'s end, then the Get involved menu, for everyone; that neither shows in the Site Editor, which is used signed in; and that the Partners link does show there while the levels are public',
	array(
		false !== strpos( $step_3, 'The theme itself adds, at the menu\'s end, Partners (while the partnership levels are public), then the Get involved menu, for everyone.' ),
		false !== strpos( $step_3, 'Neither shows in the Site Editor, which is used signed in' ),
		false !== strpos( $step_3, 'the Partners link does show there while the levels are public' ),
		false !== strpos( $step_3, 'Menu panel' ),
	),
	array( true, true, true, false ) );

$changelog_1_32_9 = preg_match( '/^= 1\.32\.9 =\s*(.*?)^= 1\.32\.8 =/ms', $readme, $found_log ) ? $found_log[1] : '';
$panel_bullet     = preg_match( '/^\* A signed-in reader\'s Menu panel.*$/m', $changelog_1_32_9, $found_bullet ) ? $found_bullet[0] : '';

ck( 'the 1.32.9 changelog\'s Menu panel bullet says a reader who acts for a sponsor or an institution is not offered its own button, as the product owner asked on 28 October 2026',
	array( false !== strpos( $panel_bullet, 'acts for a sponsor is not offered Become a sponsor' ), false !== strpos( $panel_bullet, 'acts for an institution is not offered Partner as an institution' ), false !== strpos( $panel_bullet, 'the product owner, 28 October 2026' ) ),
	array( true, true, true ) );

ck( 'inc/partners.php names one role for the person who decided: no "the site\'s owner" is left (theme 1.32.10), and the file header and the hook\'s docblock say "the product owner"',
	array(
		substr_count( $partners_php, 'the site\'s owner' ),
		false !== strpos( preg_replace( '/\s*\n\s*\*\s*/', ' ', $file_header ), 'and the product owner agreed,' ),
		false !== strpos( $item_doc, '(the product owner, 21 October 2026)' ),
	),
	array( 0, true, true ) );

printf( "\n%s (%d checks)\n", $fail ? sprintf( '%d FAILURE(S)', $fail ) : 'ALL PASS', $total );

exit( $fail ? 1 : 0 );
