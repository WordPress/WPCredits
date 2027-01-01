<?php
/**
 * Program updates on the Administrator Dashboard: its two pages, Updates and Notices, and one notice's own page.
 *
 * What is pinned here and why:
 *
 * - **A row for each notice, and one for a group with none**, each saying whether it shows, until when, or when it ended,
 *   its first words as plain text, and Edit, or Write where there is no notice yet.
 * - **A last day ends a notice by itself**, at the end of that day on the site's clock, in a page that was drawn before it
 *   too; the notice stays in the list until somebody removes it or writes it anew.
 * - **Two notices stand for one group, the newer first, and no third.** What an older version of the plugin stored is read
 *   as it is, and what this one stores an older one reads and writes: the plugin and the theme go live minutes apart.
 * - **What people see now comes first** on a notice's page, then the editor, then what a Save does, then the buttons.
 * - **One editor on one page.** The editor and the media window load on a notice's own page and on no other page of the
 *   dashboard. They would slow every one of them, and an upload must not be filed under the dashboard's page.
 * - **The words come back as they were stored.** The dashboard is page content, and WordPress turns the quotes, dashes and
 *   shortcodes of page content into others. In the editor's box that would change every link of a notice on its next Save.
 * - **A Save writes one audience and never over somebody else's change**, one made at the very moment of the press too, by a
 *   person or by the scheduled task that ends a notice; Remove this notice asks once, with scripts or without, and empties
 *   the notice the person was looking at and no newer one.
 * - **The people a notice is for see the same markup as before**, byte for byte: recorded from 1.123.148, before the move.
 * - **The old address opens Notices**, and while the dashboard has no page the screen in wp-admin draws as it did.
 *
 * The notices, their store, the tool with its handler, the shared parts, the flashes and the redirects are the real ones.
 * The dashboard and the list of updates are stood in for.
 *
 * Run from the plugin root:  php bin/test-notices-view.php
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
define( 'PAGE', 'https://example.test/administrator-dashboard/' );
define( 'UPDATES', PAGE . '?wpcpm_view=updates' );
define( 'NOTICES', UPDATES . '&wpcpm_updates=notices' );
define( 'OLD', 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-header-notices' );

$GLOBALS['opts']      = array();
$GLOBALS['cached']    = array();
$GLOBALS['umeta']     = array();
$GLOBALS['filters']   = array();
$GLOBALS['styles']    = array();
$GLOBALS['editors']   = array();
$GLOBALS['media']     = array();
$GLOBALS['written']   = array();
$GLOBALS['uid']       = 1;
$GLOBALS['caps']      = array( 'wpcpm_manage_program', 'upload_files' );
$GLOBALS['dashboard'] = PAGE;
$GLOBALS['updates']   = array();
$GLOBALS['audiences'] = array( 'admin' );
$GLOBALS['zone']      = 'Europe/Warsaw';
$GLOBALS['scripts']   = array();

class WP_Error {}
class WP_User {
	public $ID = 0;
	public function __construct( $id = 0 ) { $this->ID = $id; }
	public function exists() { return $this->ID > 0; }
}
class WP_Post {
	public $ID = 0, $post_title = '', $post_name = '', $words = '';
	public function __construct( $id = 0, $title = '', $name = '', $words = '' ) { $this->ID = $id; $this->post_title = $title; $this->post_name = $name; $this->words = $words; }
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8', false ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return str_replace( '&', '&#038;', (string) $s ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_html_class( $s ) { return preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $s ); }
function wp_unslash( $v ) { return $v; }
function wp_slash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function number_format_i18n( $n ) { return (string) $n; }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
/** Core's: the tags off, the words counted, the ending only when some are left out. */
function wp_trim_words( $text, $num = 55, $more = '&hellip;' ) {
	$words = preg_split( '/[\n\r\t ]+/', wp_strip_all_tags( $text ), -1, PREG_SPLIT_NO_EMPTY );
	return count( $words ) > $num ? implode( ' ', array_slice( $words, 0, $num ) ) . $more : implode( ' ', $words );
}
function wp_kses_post( $s ) { return strip_tags( (string) $s, '<a><strong><p><h3><ul><li><img><br><em><div>' ); }
function wpautop( $s ) { return 0 === strpos( $s, '<p>' ) ? $s . "\n" : '<p>' . str_replace( "\n\n", "</p>\n<p>", $s ) . "</p>\n"; } // Words that are paragraphs already stay as they are.
/** Core's, as far as the notices go: a closing tag that opens nothing goes, one that is missing is added, a tag with no end gets its slash. */
function force_balance_tags( $html ) {
	$open = array();
	$out  = '';
	foreach ( preg_split( '/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE ) as $part ) {
		if ( 1 !== preg_match( '#^<(/?)([a-z0-9]+)#i', $part, $m ) ) { $out .= $part; continue; }
		if ( in_array( $m[2], array( 'img', 'br' ), true ) ) { $out .= preg_replace( '#\s*/?>$#', ' />', $part ); continue; }
		if ( '' === $m[1] ) { $open[] = $m[2]; $out .= $part; continue; }
		if ( ! in_array( $m[2], $open, true ) ) { continue; }
		while ( ( $last = array_pop( $open ) ) !== $m[2] ) { $out .= '</' . $last . '>'; }
		$out .= $part;
	}
	while ( $open ) { $out .= '</' . array_pop( $open ) . '>'; }
	return $out;
}
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function is_admin() { return ! empty( $GLOBALS['admin_side'] ); }
function get_permalink( $post = 0 ) { return $post instanceof WP_Post ? 'https://example.test/' . $post->post_name . '/' : PAGE; }
function get_the_date( $format, $post ) { return $post->words; }
function get_post_time( $format, $gmt, $post ) { return '2026-12-01T09:00:00+00:00'; }
function wp_style_is( $h, $l = 'enqueued' ) { return false; }
function wp_register_style( ...$more ) { return true; }
function wp_enqueue_style( $h, ...$more ) { $GLOBALS['styles'][] = $h; }
function wp_script_is( $h, $l = 'enqueued' ) { return 'enqueued' === $l ? ! empty( $GLOBALS['scripts'][ $h ]['on'] ) : isset( $GLOBALS['scripts'][ $h ] ); }
function wp_register_script( $h, $src, $deps = array(), $v = false, $args = false ) { $GLOBALS['scripts'][ $h ] = array( 'src' => $src, 'deps' => $deps, 'footer' => true === $args || ! empty( $args['in_footer'] ) ); return true; }
function wp_enqueue_script( $h, ...$more ) { $GLOBALS['scripts'][ $h ]['on'] = true; }
function wp_timezone() { return new DateTimeZone( $GLOBALS['zone'] ); }
function wp_date( $format, $time = null ) { return ( new DateTimeImmutable( '@' . (int) $time ) )->setTimezone( wp_timezone() )->format( $format ); }
function date_i18n( $format, $time = false ) { return gmdate( $format, (int) $time ); }
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }
function get_current_user_id() { return $GLOBALS['uid']; }
function wp_get_current_user() { return new WP_User( $GLOBALS['uid'] ); }
function current_user_can( $cap, ...$more ) { return in_array( $cap, $GLOBALS['caps'], true ); }
function user_can( $user, $cap ) { return in_array( 'admin', $GLOBALS['audiences'], true ); }
function get_user_meta( $id, $k, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; return true; }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }
/** An option as a request sees it: from the copy WordPress keeps of the options loaded at the start, when a check planted one, or the table's. */
function get_option( $k, $d = false ) { $held = array_key_exists( $k, $GLOBALS['cached'] ) ? $GLOBALS['cached'] : $GLOBALS['opts']; return array_key_exists( $k, $held ) ? $held[ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['wpdb']->play(); $GLOBALS['opts'][ $k ] = $v; $GLOBALS['cached'] = array(); $GLOBALS['written'][] = $k; return true; }
function wp_cache_get( $k, $group = '' ) { return 'options' === $group && 'alloptions' === $k ? $GLOBALS['cached'] : false; }
function wp_cache_delete( $k, $group = '' ) { if ( 'options' === $group && 'alloptions' === $k ) { $GLOBALS['cached'] = array(); } return true; }

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['filters'][ $hook ][ $priority ][] = array( $callback, $args ); return true; }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { return add_filter( $hook, $callback, $priority, $args ); }
function remove_filter( $hook, $callback, $priority = 10 ) {
	foreach ( $GLOBALS['filters'][ $hook ][ $priority ] ?? array() as $at => $held ) {
		if ( $held[0] === $callback ) { unset( $GLOBALS['filters'][ $hook ][ $priority ][ $at ] ); return true; }
	}
	return false;
}
function apply_filters( $hook, $value, ...$more ) {
	$held = $GLOBALS['filters'][ $hook ] ?? array();
	ksort( $held );
	foreach ( $held as $callbacks ) {
		foreach ( $callbacks as $callback ) { $value = call_user_func_array( $callback[0], array_slice( array_merge( array( $value ), $more ), 0, $callback[1] ) ); }
	}
	return $value;
}

function wp_nonce_field( $a = -1, $n = '_wpnonce', $r = true, $e = true ) { echo '<input type="hidden" name="' . esc_attr( $n ) . '" value="nonce-' . esc_attr( $a ) . '" />'; }
function wp_create_nonce( $a = -1 ) { return 'nonce-' . $a; }
function wp_referer_field( $e = true ) { return ''; }
function wp_verify_nonce( $n, $a = -1 ) { return 'nonce-' . $a === $n; }
function wp_get_referer() { return false; }
class Stopped extends Exception {}
function check_admin_referer( $a = -1, $q = '_wpnonce' ) { if ( ! wp_verify_nonce( $_REQUEST[ $q ] ?? '', $a ) ) { throw new Stopped( 'nonce refused' ); } return 1; }
function wp_nonce_ays( $a ) { throw new Stopped( 'nonce refused' ); }
function wp_die( $m = '', $title = '', $args = array() ) { throw new Stopped( 'die ' . ( is_int( $title ) ? $title : ( $args['response'] ?? 0 ) ) . ' ' . $m ); }
function wp_safe_redirect( $to ) { throw new Stopped( 'to ' . $to ); }
function submit_button( $text = null, $type = 'primary', $name = 'submit', $wrap = true, $other = null ) { echo '<button type="submit">' . esc_html( $text ) . '</button>'; }

/** The media window, by the post its uploads are filed under. Core loads it once a request: the first call stands. */
function wp_enqueue_media( $args = array() ) { $GLOBALS['media'][] = $args['post'] ?? null; }

/** Core's editor as far as the box goes: what `the_editor_content` answers, in a textarea, under the settings given. */
function wp_editor( $content, $id, $settings = array() ) {
	$GLOBALS['editors'][ $id ] = $settings;
	$plain = static function ( $text ) { return htmlspecialchars( $text, ENT_NOQUOTES ); };
	add_filter( 'the_editor_content', $plain );
	$content = apply_filters( 'the_editor_content', $content, 'tinymce' );
	remove_filter( 'the_editor_content', $plain );
	printf( '<div id="wp-%1$s-wrap"><textarea class="wp-editor-area" name="%2$s" id="%1$s">%3$s</textarea></div>', esc_attr( $id ), esc_attr( $settings['textarea_name'] ), $content );
}

/**
 * What WordPress does to the text of a page's content after the dashboard has drawn it (`wptexturize()`, `do_shortcode()`,
 * `capital_P_dangit()`), a textarea's text included: core leaves out `pre`, `code` and a few more, and no textarea.
 */
function as_page_content( $html ) {
	return implode( '', array_map(
		static function ( $part ) {
			if ( '' !== $part && '<' === $part[0] ) {
				return $part;
			}
			$part = preg_replace( array( '/\[[a-z]+[^\]]*\]/', '/(\d)x(\d)/', '/"([^"]*)"/', "/(\w)'(\w)/" ), array( '', '$1&#215;$2', '&#8220;$1&#8221;', '$1&#8217;$2' ), $part );
			return str_replace( array( '...', ' -- ', ' - ', ' Wordpress' ), array( '&#8230;', ' &#8212; ', ' &#8211; ', ' WordPress' ), $part );
		},
		preg_split( '/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE )
	) );
}

require_once __DIR__ . '/stubs/add-query-arg.php';
require_once __DIR__ . '/stubs/notices-table.php';
$GLOBALS['wpdb'] = new WPCPM_Test_Notices_Table();

class WPCPM_Roles {
	const CAP_MANAGE   = 'wpcpm_manage_program';
	const ROLE_SPONSOR = 'wpcpm_sponsor';
	public static function resolve_user( $user ) { return new WP_User( $GLOBALS['uid'] ); }
	public static function user_has_role( $user, $role ) { return in_array( 'sponsor', $GLOBALS['audiences'], true ); }
}
class WPCPM_Students_Dashboard { public static function card_gate( $gate, $user = null ) { return in_array( 'student', $GLOBALS['audiences'], true ); } }
class WPCPM_Mentors_Dashboard { public static function mentor_gate( $gate, $user = null ) { return in_array( 'mentor', $GLOBALS['audiences'], true ); } }
class WPCPM_Institution_Members { public static function is_member( $user = null ) { return in_array( 'institution', $GLOBALS['audiences'], true ); } }
class WPCPM_Administrators_Dashboard {
	public static function page_url() { return (string) $GLOBALS['dashboard']; }
	public static function view_url( $view = 'overview' ) { return PAGE . '?wpcpm_view=' . $view; }
}
class WPCPM_Updates {
	public static function posts( $max, $audience ) { return array_slice( 'administrator' === $audience ? $GLOBALS['updates'] : array(), 0, $max ); }
}

foreach ( array(
	'class-wpcpm-request.php',
	'class-wpcpm-settings.php',
	'class-wpcpm-flash.php',
	'class-wpcpm-form-errors.php',
	'class-wpcpm-dates.php',
	'class-wpcpm-icons.php',
	'class-wpcpm-ui.php',
	'class-wpcpm-dashboard-card.php',
	'class-wpcpm-notices.php',
	'tools/class-wpcpm-tool.php',
	'tools/class-wpcpm-header-notices.php',
	'modules/class-wpcpm-notices-view.php',
	'class-wpcpm-admin-redirects.php',
	'class-wpcpm-settings-screen.php',
) as $file ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/' . $file;
}

/** Five notices as people write them: bare lines, a link with two arguments, a list, a picture, straight quotes. */
$five = array(
	'student'     => "Reports are due <strong>Friday</strong>.\n\nAsk your mentor.",
	'mentor'      => 'Confirm your <a href="https://example.org/hours/?a=1&amp;b=2">hours</a>.',
	'institution' => '<h3>Agreements</h3><ul><li>Renew in March</li></ul>',
	'sponsor'     => '<img src="https://example.org/tier-1200x800.png" alt="Example tier">',
	'admin'       => 'The "import" ran.',
);
$none = array_fill_keys( array_keys( $five ), '' );

/** The option as the plugin stores it. */
function store( array $bodies ) { $GLOBALS['opts'][ WPCPM_Notices::OPT_NAME ] = $bodies; }

/*
 * One reader's page, in a process of its own: `current()` remembers its answer for the request.
 */
if ( isset( $argv[1] ) && 0 === strpos( $argv[1], '--as=' ) ) {
	$given = isset( $argv[2] ) ? maybe_unserialize( base64_decode( $argv[2] ) ) : $five;
	store( is_array( $given ) ? $given : array( 'student' => $given ) );
	$GLOBALS['audiences'] = explode( ',', substr( $argv[1], 5 ) );
	if ( isset( $argv[3] ) ) {
		// The theme's filter, as far as it goes: it reads a list of notices, each its own HTML, and leaves one out.
		add_filter( 'wpcpm_current_notices', static function ( $notices ) use ( $argv ) { return array_filter( $notices, static function ( $html ) use ( $argv ) { return false === strpos( $html, base64_decode( $argv[3] ) ); } ); } );
	}
	WPCPM_Notices::enqueue();
	echo WPCPM_Notices::markup();
	echo wp_script_is( 'wpcpm-notices' ) ? '[script]' : '';
	exit( 0 );
}

$fail  = 0;
$total = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $total;
	++$total;
	$ok = $actual === $expected;
	if ( ! $ok ) { ++$fail; }
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		echo '       expected: ' . var_export( $expected, true ) . "\n";
		echo '       actual:   ' . var_export( $actual, true ) . "\n";
	}
}

/** The same person's next request: what the last one read is forgotten, what it left is kept. */
function next_request() {
	$taken = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) { $taken->setAccessible( true ); }
	$taken->setValue( null, array() );
	list( $_GET, $_POST, $_REQUEST ) = array( array(), array(), array() );
	list( $GLOBALS['editors'], $GLOBALS['media'], $GLOBALS['styles'], $GLOBALS['written'] ) = array( array(), array(), array(), array() );
}

/** Open one page of Program updates, by its address. */
function open_page( $url ) {
	next_request();
	parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $_GET );
	ob_start();
	WPCPM_UI::enter( 'administrator' );
	WPCPM_Notices_View::render( array( 'page_name' => '<h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1>', 'messages' => static function () { echo '[messages]'; } ) );
	WPCPM_UI::leave();
	return (string) ob_get_clean();
}

/** Post the first form of the page as the browser does, with the button pressed. Answers where it led or how it stopped. */
function press( $page, array $change = array(), array $button = array() ) {
	next_request();
	require_once __DIR__ . '/stubs/browser-post.php';
	$_POST    = array_merge( browser_post( (string) strstr( (string) strstr( $page, '<form' ), '</form>', true ) ), $change, $button );
	$_REQUEST = $_POST;
	try {
		( new WPCPM_Header_Notices() )->handle_save();
	} catch ( Stopped $stop ) {
		return $stop->getMessage();
	}
	return 'went on';
}

/** The text of the elements a pattern finds. */
function texts( $pattern, $html ) { preg_match_all( $pattern, $html, $m ); return array_map( static function ( $s ) { return html_entity_decode( trim( strip_tags( $s ) ), ENT_QUOTES, 'UTF-8' ); }, $m[1] ); }
/** What the page says a press did: its tone and its words. */
function said( $html ) { return 1 === preg_match( '#<p class="wpcpm-dashboard__message wpcpm-dashboard__message--([a-z]+)[^>]*>(.*?)</p>#s', $html, $m ) ? array( $m[1], html_entity_decode( strip_tags( $m[2] ), ENT_QUOTES, 'UTF-8' ) ) : array(); }
/** What the browser holds in the editor's box, after WordPress has been over the page. */
function in_box( $html ) { return 1 === preg_match( '#<textarea[^>]*>(.*?)</textarea>#s', as_page_content( $html ), $m ) ? html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : null; }
/** Markup with every character that stands as its number read back, as the browser reads it. */
function by_character( $html ) { return preg_replace_callback( '/&#(\d+);/', static function ( $m ) { return $m[1] < 128 ? chr( (int) $m[1] ) : $m[0]; }, $html ); }
/** The saved notice on its page as the browser gets it, after WordPress has been over the page. */
function strip_of( $page ) { return by_character( (string) strstr( (string) strstr( as_page_content( $page ), '<div class="wpcpm-notices"' ), '</article>', true ) ); }
/** Whether each piece stands on the page, one after the other in the order given. */
function in_order( $html, array $pieces ) {
	$at = 0;
	foreach ( $pieces as $piece ) {
		$at = strpos( $html, $piece, $at );
		if ( false === $at ) { return 'missing or out of place: ' . $piece; }
		$at += strlen( $piece );
	}
	return true;
}
function edit( $audience ) { return NOTICES . '&wpcpm_notice_for=' . $audience; }

$stop = array( 'wpcpm_notice_do' => 'stop' );
$yes  = $stop + array( 'wpcpm_confirmed' => '1' );

echo "=== The addresses and the two links ===\n";

ck( 'Notices and one notice each have an address of their own on the dashboard', array( WPCPM_Notices_View::url(), WPCPM_Notices_View::edit_url( 'mentor' ) ), array( NOTICES, edit( 'mentor' ) ) );
store( $none );
$page = open_page( NOTICES );
ck( 'under the title Program updates stand two links, Updates and Notices, the page shown marked', array(
	texts( '#<p class="wpcpm-head__title">(.*?)</p>#s', $page ),
	texts( '#<li><a href=[^>]*>(.*?)</a></li>#s', $page ),
	texts( '#<li><a href=[^>]* aria-current="page"[^>]*>(.*?)</a></li>#s', $page ),
	strpos( $page, 'wpcpm-head__title' ) < strpos( $page, 'wpcpm-ui-pages' ),
), array( array( 'Program updates' ), array( 'Updates', 'Notices' ), array( 'Notices' ), true ) );
ck( 'with no update published, Updates opens the dashboard\'s own page, which says there is none and where one is written', array(
	false !== strpos( $page, '<li><a href="' . esc_url( UPDATES ) . '">Updates</a></li>' ),
	texts( '#<p class="wpcpm-ui-list__empty">(.*?)</p>#s', $bare = open_page( UPDATES ) ),
	texts( '#<li><a href=[^>]* aria-current="page"[^>]*>(.*?)</a></li>#s', $bare ),
), array( true, array( 'No program update is published yet. Write one as a post in the Updates category.' ), array( 'Updates' ) ) );
$GLOBALS['updates'] = array( new WP_Post( 9, 'Site update <two>', 'site-update-2', 'December 1, 2026' ), new WP_Post( 8, '', 'site-update-1', 'November 1, 2026' ) );
$page = open_page( NOTICES );
$bare = open_page( UPDATES );
ck( 'with one published, Updates opens the newest, the page the menu opens', false !== strpos( $page, '<li><a href="https://example.test/site-update-2/">Updates</a></li>' ), true );
ck( 'and the dashboard\'s own page lists them, the newest first, each with its day', array( texts( '#wpcpm-ui-list__name">(.*?)</span>#s', $bare ), texts( '#wpcpm-ui-item__fact">(.*?)</span>#s', $bare ), false !== strpos( $bare, 'href="https://example.test/site-update-1/"' ) ), array( array( 'Site update <two>', 'Program update' ), array( 'December 1, 2026', 'November 1, 2026' ), true ) );

echo "\n=== The list ===\n";

/** The rows of the list: name, tag, first words, and where Edit leads. */
function rows( $page ) {
	$out = array();
	foreach ( array_slice( explode( '<li class="wpcpm-ui-list__row', $page ), 1 ) as $row ) {
		$out[] = array( texts( '#wpcpm-ui-list__name">(.*?)</span>#s', $row )[0] ?? null, texts( '#<span class="wpcpm-status[^>]*>(.*?)</span>#s', $row )[0] ?? null, texts( '#wpcpm-ui-item__fact">(.*?)</span>#s', $row )[0] ?? '', html_entity_decode( (string) ( preg_match( '#wpcpm-ui-list__act"><a [^>]*href="([^"]*)"#', $row, $m ) ? $m[1] : '' ) ) );
	}
	return $out;
}
$names = array( 'student' => 'Students', 'mentor' => 'Mentors', 'institution' => 'Institutions', 'sponsor' => 'Sponsors', 'admin' => 'Administrators' );

store( $none );
$page = open_page( NOTICES );
ck( 'with no notice there are five rows, each Not showing, with no words', rows( $page ), array_map( static function ( $slug, $name ) { return array( $name, 'Not showing', '', edit( $slug ) ); }, array_keys( $names ), $names ) );
ck( 'and the line over them says none shows', texts( '#<p class="wpcpm-ui-intro[^>]*>(.*?)</p>#s', $page ), array( 'No notices are showing.' ) );
store( array_merge( $none, array( 'mentor' => $five['mentor'] ) ) );
$page = open_page( NOTICES );
ck( 'with one, its row says Showing and its words, and the four others stay', array( array_column( rows( $page ), 1 ), rows( $page )[1][2], texts( '#<p class="wpcpm-ui-intro[^>]*>(.*?)</p>#s', $page ) ), array( array( 'Not showing', 'Showing', 'Not showing', 'Not showing', 'Not showing' ), 'Confirm your hours.', array( '1 notice is showing.' ) ) );
store( $five );
$page = open_page( NOTICES );
ck( 'with five, every row says Showing, its words plain, two blocks with a space between them, a picture named as one', array( array_unique( array_column( rows( $page ), 1 ) ), array_column( rows( $page ), 2 ), texts( '#<p class="wpcpm-ui-intro[^>]*>(.*?)</p>#s', $page ) ), array( array( 'Showing' ), array( 'Reports are due Friday. Ask your mentor.', 'Confirm your hours.', 'Agreements Renew in March', 'A picture, with no words.', 'The "import" ran.' ), array( '5 notices are showing.' ) ) );
ck( 'a row can be linked to, by the id its editor has on its own page', substr_count( $page, 'id="wpcpm_notice_' ), 5 );
ck( 'a screen reader hears whose notice each Edit is, and for whom another one is written', texts( '#<a class="wpcpm-btn[^>]*>(.*?)</a>#s', $page ), array_merge( ...array_values( array_map( static function ( $name ) { return array( 'Edit the notice for ' . $name, 'Write another notice for ' . $name ); }, $names ) ) ) );
store( array_merge( $five, array( 'student' => '', 'sponsor' => '' ) ) );
$page = open_page( NOTICES );
ck( 'an empty notice is one to write, a showing one is one to edit, each with its group named', array( texts( '#<a class="wpcpm-btn[^>]*>(.*?)</a>#s', $page ), texts( '#<a class="wpcpm-btn[^>]*>(.*?)<span#s', $page ) ), array( array( 'Write the notice for Students', 'Edit the notice for Mentors', 'Write another notice for Mentors', 'Edit the notice for Institutions', 'Write another notice for Institutions', 'Write the notice for Sponsors', 'Edit the notice for Administrators', 'Write another notice for Administrators' ), array( 'Write', 'Edit', 'Write another', 'Edit', 'Write another', 'Write', 'Edit', 'Write another' ) ) );
ck( 'the page says who sees a notice, how many there is room for, and who sees more', texts( '#<p class="wpcpm-head__lede">(.*?)</p>#s', $page ), array( 'Each group sees its notices at the top of its pages, the newer first. There is room for two. A person in two groups sees the notices of both.' ) );
store( array_merge( $none, array( 'student' => str_repeat( 'word ', 40 ), 'admin' => 'R&amp;D &lt;b&gt;bold&lt;/b&gt;' ) ) );
$page = open_page( NOTICES );
ck( 'a long notice is cut to its first words, and what was typed as text stays text', array( rows( $page )[0][2], false !== strpos( $page, 'R&amp;D &lt;b&gt;bold&lt;/b&gt;' ) ), array( trim( str_repeat( 'word ', 14 ) ) . "\u{2026}", true ) );
ck( 'nothing is open on the list: no form, no editor, no media window', array( strpos( $page, '<form' ), $GLOBALS['editors'], $GLOBALS['media'] ), array( false, array(), array() ) );

echo "\n=== One notice's own page ===\n";

store( $five );
$seen = array();
foreach ( $names as $slug => $name ) {
	$page          = open_page( edit( $slug ) );
	$seen[ $slug ] = array(
		texts( '#<p class="wpcpm-head__title">(.*?)</p>#s', $page ),
		texts( '#<span class="wpcpm-status[^>]*>(.*?)</span>#s', $page ),
		false !== strpos( $page, '</h1>' . WPCPM_UI::way_back( 'Notices', NOTICES ) . '<p class="wpcpm-head__title">' ),
		array_keys( $GLOBALS['editors'] ),
		in_box( $page ),
		texts( '#<button[^>]*>(.*?)</button>#s', $page ),
		false !== strpos( $page, 'name="wpcpm_drawn_body" value="' . WPCPM_Settings::fingerprint( $five[ $slug ] ) . '"' ),
		false !== strpos( $page, 'name="wpcpm_save_notices_' . $slug . '" value="nonce-wpcpm_notice_' . $slug . '"' ),
		substr_count( $page, '<form' ),
	);
}
ck( 'each audience has a page: whose it is, whether it shows, the way back, one editor with its own words, Save this notice and Remove this notice under it, and its own nonce', $seen, array_combine( array_keys( $names ), array_map( static function ( $slug, $name ) use ( $five ) { return array( array( 'Notice for ' . $name ), array( 'Showing' ), true, array( 'wpcpm_notice_' . $slug ), $five[ $slug ], array( 'Save this notice', 'Remove this notice' ), true, true, 1 ); }, array_keys( $names ), $names ) ) );

$tricky = "<a href=\"https://example.org/a-b/?x=1&amp;y=2\">It's 9x9</a> -- see \"the plan\"... [caption]one[/caption]\n\n&lt;/textarea&gt; & Wordpress <img src=\"https://example.org/p-1200x800.png\" alt=\"\"> za\u{17C}\u{F3}\u{142}\u{107}";
store( array_merge( $five, array( 'mentor' => $tricky ) ) );
$page = open_page( edit( 'mentor' ) );
ck( 'the box holds the words as they are stored, whatever WordPress does to the page\'s text after it', in_box( $page ), $tricky );
ck( 'and the way it is done is taken off after the one editor', array_filter( $GLOBALS['filters']['the_editor_content'] ?? array() ), array() );
press( $page );
ck( 'so a Save with nothing changed writes nothing', array( $GLOBALS['written'], WPCPM_Notices::body( 'mentor' ) ), array( array(), $tricky ) );

ck( 'the editor is the one in use before the move, bare lines kept as paragraphs', ( static function () { open_page( edit( 'admin' ) ); return $GLOBALS['editors']['wpcpm_notice_admin']; } )(), array( 'textarea_name' => 'wpcpm_notice_body', 'textarea_rows' => 6, 'media_buttons' => true, 'teeny' => false, 'quicktags' => true, 'tinymce' => true, 'wpautop' => true ) );
ck( 'the media window is there for a person who may upload, and an upload belongs to no page', $GLOBALS['media'], array( null ) );
$GLOBALS['caps'] = array( 'wpcpm_manage_program' );
open_page( edit( 'admin' ) );
ck( 'and not for one who may not', array( $GLOBALS['media'], count( $GLOBALS['editors'] ) ), array( array(), 1 ) );
$GLOBALS['caps'] = array( 'wpcpm_manage_program', 'upload_files' );

$calls = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( 'php' !== $file->getExtension() ) { continue; }
	foreach ( token_get_all( (string) file_get_contents( $file->getPathname() ) ) as $token ) {
		if ( is_array( $token ) && T_STRING === $token[0] && in_array( $token[1], array( 'wp_editor', 'wp_enqueue_editor', 'wp_enqueue_media' ), true ) ) { $calls[] = $file->getBasename() . ': ' . $token[1]; }
	}
}
sort( $calls );
ck( 'no other page of the plugin loads an editor or the media window', $calls, array( 'class-wpcpm-header-notices.php: wp_editor', 'class-wpcpm-notices-view.php: wp_enqueue_media' ) );

store( $five );
$page = open_page( edit( 'mentor' ) );
ck( 'first stands what its people see now, then the editor under its own heading, then what a Save does, then the buttons', in_order( $page, array( '</header>', '>What Mentors see now</h2>', '<div class="wpcpm-notices"', '</article>', '<h2', '<label for="wpcpm_notice_mentor">Edit the notice</label></h2>', '<form', '</textarea>', '>Show until ', 'type="date"', '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">Saving shows it at once. Nobody gets an email.</p>', 'Save this notice</button>', 'Remove this notice</button>', '</form>' ) ), true );
ck( 'the saved notice is in the markup its audience gets, dressed by the notices\' own sheet, and needs no sentence of its own', array( strip_of( $page ), in_array( 'wpcpm-notices', $GLOBALS['styles'], true ), strpos( $page, 'This is the saved notice' ), substr_count( $page, 'wpcpm-ui-consequence' ) ), array( '<div class="wpcpm-notices" role="region" aria-label="Program notices"><div class="wpcpm-notices__item wpcpm-notices__item--mentor">' . wp_kses_post( wpautop( $five['mentor'] ) ) . '</div></div>', true, false, 0 ) );
store( $none );
$page = open_page( edit( 'mentor' ) );
ck( 'an empty notice says that nothing shows, and has an editor to write in and nothing to remove', array( texts( '#<button[^>]*>(.*?)</button>#s', $page ), texts( '#<span class="wpcpm-status[^>]*>(.*?)</span>#s', $page ), strpos( $page, 'wpcpm-notices__item' ), in_order( $page, array( '>What Mentors see now</h2>', '>Nothing shows now.</p>', '</article>', '<label for="wpcpm_notice_mentor">Write the notice</label></h2>', '<form', '>Show until ', 'Saving shows it at once. Nobody gets an email.', 'Save this notice</button>' ) ) ), array( array( 'Save this notice' ), array( 'Not showing' ), false, true ) );
$page = open_page( edit( 'ghost' ) );
ck( 'an audience that does not exist opens the list, with a sentence that says so', array( said( $page ), count( rows( $page ) ), $GLOBALS['editors'] ), array( array( 'warning', 'That link names no group with a notice. Choose one of the five here.' ), 5, array() ) );
$GLOBALS['caps'] = array();
ck( 'nobody without the right reads any of it', array( open_page( UPDATES ), open_page( NOTICES ), open_page( edit( 'mentor' ) ), $GLOBALS['editors'] ), array( '', '', '', array() ) );
$GLOBALS['caps'] = array( 'wpcpm_manage_program', 'upload_files' );

echo "\n=== Save this notice ===\n";

store( $five );
$page = open_page( edit( 'student' ) );
$to   = press( $page, array( 'wpcpm_notice_body' => 'New <strong>words</strong>.' ) );
$back = open_page( edit( 'student' ) );
ck( 'a Save writes that audience alone, comes back to the same page and says so once', array( $to, WPCPM_Notices::bodies(), said( $back ), said( open_page( edit( 'student' ) ) ) ), array( 'to ' . edit( 'student' ), array_merge( $five, array( 'student' => 'New <strong>words</strong>.' ) ), array( 'success', 'The notice for Students is saved.' ), array() ) );

store( $five );
$to = press( open_page( edit( 'student' ) ) );
ck( 'a Save with nothing changed writes nothing and says the notice is saved', array( $to, $GLOBALS['written'], WPCPM_Notices::bodies(), said( open_page( edit( 'student' ) ) ) ), array( 'to ' . edit( 'student' ), array(), $five, array( 'success', 'The notice for Students is saved.' ) ) );

$to = press( open_page( edit( 'student' ) ), array( 'wpcpm_notice_body' => '  ' ) );
ck( 'a Save of an empty box removes the notice, comes back to the list and says so', array( $to, WPCPM_Notices::body( 'student' ), said( open_page( NOTICES ) ) ), array( 'to ' . NOTICES, '', array( 'success', 'The notice for Students is saved empty, so it is removed.' ) ) );

store( $five );
$page = open_page( edit( 'student' ) );
store( array_merge( $five, array( 'student' => 'Somebody else wrote this.' ) ) );
$to   = press( $page, array( 'wpcpm_notice_body' => 'My "own" words - typed.' ) );
$kept = array( $to, $GLOBALS['written'], WPCPM_Notices::body( 'student' ) );
$back = open_page( edit( 'student' ) );
ck( 'after somebody else\'s change a Save writes nothing, says so, and keeps the typing in the box over the notice as it is now', array( $kept, said( $back ), in_box( $back ), false !== strpos( $back, '<p>Somebody else wrote this.</p>' ) ), array( array( 'to ' . edit( 'student' ), array(), 'Somebody else wrote this.' ), array( 'error', 'The notice for Students was not saved: it was changed elsewhere after this page was opened. Your text is still in the box: check it against the notice as it is now, and save again.' ), 'My "own" words - typed.', true ) );
press( $back );
ck( 'and the next Save, made after reading it, goes through', WPCPM_Notices::body( 'student' ), 'My "own" words - typed.' );

store( $five );
$page = open_page( edit( 'student' ) );
ck( 'an audience that does not exist is refused', array( press( $page, array( 'wpcpm_audience' => 'ghost' ) ), $GLOBALS['written'] ), array( 'die 400 That is not an audience with a notice.', array() ) );
ck( 'so are a wrong nonce, and one of another audience, for Save and for Remove this notice', array( press( $page, array( 'wpcpm_save_notices_student' => 'x' ) ), press( $page, array( 'wpcpm_audience' => 'mentor', 'wpcpm_save_notices_mentor' => 'nonce-wpcpm_notice_student' ) ), press( $page, array( 'wpcpm_save_notices_student' => 'x' ), $yes ), WPCPM_Notices::bodies() ), array( 'nonce refused', 'nonce refused', 'nonce refused', $five ) );
$GLOBALS['caps'] = array( 'upload_files' );
ck( 'and a person without the right, whatever they post', array( press( $page, array( 'wpcpm_notice_body' => 'x' ) ), press( $page, array(), $yes ), WPCPM_Notices::bodies() ), array( 'die 403 You do not have permission to manage the program.', 'die 403 You do not have permission to manage the program.', $five ) );
$GLOBALS['caps'] = array( 'wpcpm_manage_program', 'upload_files' );

echo "\n=== Remove this notice ===\n";

$question = 'Remove the notice for Students? Its words are deleted.';
$page     = open_page( edit( 'student' ) );
ck( 'the button carries the question, and Save asks none', array( texts( '#data-wpcpm-confirm="([^"]*)"#', $page ), 1 === preg_match( '#<button type="submit"[^>]*name="wpcpm_notice_do" value="stop"[^>]*data-wpcpm-confirm=#', $page ) ), array( array( $question ), true ) );
$asked = press( $page, array( 'wpcpm_notice_body' => 'Half typed' ), $stop );
ck( 'without scripts the site asks on a page of its own, and nothing is done', array( 0 === strpos( $asked, 'die 200 ' ), false !== strpos( $asked, esc_html( $question ) ), false !== strpos( $asked, 'href="' . esc_url( edit( 'student' ) ) . '"' ), $GLOBALS['written'] ), array( true, true, true, array() ) );
ck( 'and the way back from it finds what was typed', in_box( open_page( edit( 'student' ) ) ), 'Half typed' );
$to   = press( $page, array(), $yes );
$back = open_page( NOTICES );
ck( 'a yes removes that notice alone, leads to the list and says so', array( $to, WPCPM_Notices::bodies(), said( $back ), rows( $back )[0] ), array( 'to ' . NOTICES, array_merge( $five, array( 'student' => '' ) ), array( 'success', 'The notice for Students is removed.' ), array( 'Students', 'Not showing', '', edit( 'student' ) ) ) );

store( $five );
$page = open_page( edit( 'student' ) );
store( array_merge( $five, array( 'student' => 'Somebody else wrote this.' ) ) );
press( $page, array(), $yes );
$back = open_page( edit( 'student' ) );
ck( 'a notice changed elsewhere since is not emptied unread', array( WPCPM_Notices::body( 'student' ), said( $back ), in_box( $back ) ), array( 'Somebody else wrote this.', array( 'error', 'The notice for Students was not removed: it was changed elsewhere after this page was opened. Read it as it is now, and remove it again if you still want to.' ), 'Somebody else wrote this.' ) );
store( $five );
$page = open_page( edit( 'student' ) );
store( $none );
press( $page, array(), $yes );
ck( 'one that has ended meanwhile is said to be removed, and nothing is written', array( $GLOBALS['written'], said( open_page( edit( 'student' ) ) ) ), array( array(), array( 'success', 'The notice for Students is removed.' ) ) );

echo "\n=== Two people at once, and the scheduled task ===\n";

/** One press while other requests write between its read and its write. Answers the stored notices, what the page says after, its box, and how many of the others never came to their turn. */
function meanwhile( $audience, array $before, array $others, array $change = array(), array $button = array() ) {
	store( $before );
	$page                       = open_page( edit( $audience ) );
	$GLOBALS['wpdb']->meanwhile = $others;
	press( $page, $change, $button );
	$left                       = count( $GLOBALS['wpdb']->meanwhile );
	$GLOBALS['wpdb']->meanwhile = array();
	$back                       = open_page( edit( $audience ) );
	return array( WPCPM_Notices::bodies(), said( $back ), in_box( $back ), $left );
}
/** Another request that stores these notices. */
function writes( array $bodies ) { return static function () use ( $bodies ) { store( $bodies ); }; }
$refused = array(
	'save' => array( 'error', 'The notice for Students was not saved: it was changed elsewhere after this page was opened. Your text is still in the box: check it against the notice as it is now, and save again.' ),
	'stop' => array( 'error', 'The notice for Students was not removed: it was changed elsewhere after this page was opened. Read it as it is now, and remove it again if you still want to.' ),
	'busy' => array( 'error', 'The notice for Students was not saved: the site could not write it just now. Your text is still in the box, so press Save this notice again.' ),
	'on'   => array( 'error', 'The notice for Students was not removed: the site could not write it just now. Press Remove this notice again.' ),
);
$newer   = array_merge( $five, array( 'student' => 'A newer notice.' ) );
$ended   = array_merge( $five, array( 'mentor' => '' ) );
$mine    = array( 'wpcpm_notice_body' => 'My words.' );
ck( 'a notice somebody replaces at the very moment of a press is neither emptied nor written over', array(
	meanwhile( 'student', $five, array( writes( $newer ) ), array(), $yes ),
	meanwhile( 'student', $five, array( writes( $newer ) ), $mine ),
), array( array( $newer, $refused['stop'], 'A newer notice.', 0 ), array( $newer, $refused['save'], 'My words.', 0 ) ) );
ck( 'one changed by a capital letter alone is a changed one', meanwhile( 'student', $five, array( writes( array_merge( $five, array( 'student' => str_replace( 'Reports', 'reports', $five['student'] ) ) ) ) ), array(), $yes )[1], $refused['stop'] );
ck( 'another audience\'s notice that ends at that moment stays ended, and the press goes through', array(
	array_slice( meanwhile( 'student', $five, array( writes( $ended ) ), $mine ), 0, 2 ),
	array_slice( meanwhile( 'student', $five, array( writes( $ended ) ), array(), $yes ), 0, 2 ),
), array( array( array_merge( $ended, array( 'student' => 'My words.' ) ), array( 'success', 'The notice for Students is saved.' ) ), array( array_merge( $ended, array( 'student' => '' ) ), array( 'success', 'The notice for Students is removed.' ) ) ) );
$often = array_map( static function ( $n ) use ( $five ) { return writes( array_merge( $five, array( 'mentor' => 'Change ' . $n ) ) ); }, range( 1, 40 ) );
$tried = array( meanwhile( 'student', $five, $often, $mine ), meanwhile( 'student', $five, $often, array(), $yes ) );
ck( 'when the notices change at every try, the press gives up, writes nothing and says so, the typing kept', array( $tried[0][0]['student'], $tried[0][1], $tried[0][2], $tried[1][0]['student'], $tried[1][1], $tried[0][3] > 0 ), array( $five['student'], $refused['busy'], 'My words.', $five['student'], $refused['on'], true ) );

store( $five );
$page              = open_page( edit( 'student' ) );
$GLOBALS['cached'] = array( WPCPM_Notices::OPT_NAME => $five );
store( $ended );
press( $page, $mine );
ck( 'a press reads the table and not the copy WordPress keeps of it, so a notice that ended before it stays ended', WPCPM_Notices::bodies(), array_merge( $ended, array( 'student' => 'My words.' ) ) );
$GLOBALS['cached'] = array();
store( $five );
$page              = open_page( edit( 'student' ) );
$GLOBALS['cached'] = array( WPCPM_Notices::OPT_NAME => $five );
store( $newer );
press( $page, $mine );
$back              = open_page( edit( 'student' ) );
$GLOBALS['cached'] = array();
ck( 'and after a refusal the page shows the notice as the table has it', array( said( $back ), false !== strpos( $back, '<p>A newer notice.</p>' ) ), array( $refused['save'], true ) );

unset( $GLOBALS['opts'][ WPCPM_Notices::OPT_NAME ] );
$page  = open_page( edit( 'student' ) );
$first = array( press( $page, $mine ), WPCPM_Notices::body( 'student' ) );
$first[0] = str_replace( '&wpcpm_notice_id=' . ( WPCPM_Notices::one( 'student' )['id'] ?? '?' ), '', $first[0] );
unset( $GLOBALS['opts'][ WPCPM_Notices::OPT_NAME ] );
$page                       = open_page( edit( 'student' ) );
$GLOBALS['wpdb']->meanwhile = array( writes( array( 'mentor' => 'First of all.' ) ) );
press( $page, $mine );
ck( 'the first notice of a site is written, and beside one written at that moment', array( $first, array_filter( WPCPM_Notices::bodies() ) ), array( array( 'to ' . edit( 'student' ), 'My words.' ), array( 'student' => 'My words.', 'mentor' => 'First of all.' ) ) );
store( $five );
$page                  = open_page( edit( 'student' ) );
$GLOBALS['wpdb']->down = true;
press( $page, $mine );
$GLOBALS['wpdb']->down = false;
$back                  = open_page( edit( 'student' ) );
ck( 'a site that cannot read its notices writes none and says so', array( WPCPM_Notices::bodies(), said( $back ), in_box( $back ) ), array( $five, $refused['busy'], 'My words.' ) );

echo "\n=== Line endings ===\n";

/** Press Save with the box as the browser sends it: every line ends in two characters, whatever stood there. */
function save_untouched( $stored ) {
	store( array( 'student' => $stored ) );
	$page = open_page( edit( 'student' ) );
	press( $page, array( 'wpcpm_notice_body' => preg_replace( '/\r\n|\r|\n/', "\r\n", in_box( $page ) ) ) );
	return array( $GLOBALS['written'], $GLOBALS['opts'][ WPCPM_Notices::OPT_NAME ]['student'], said( open_page( edit( 'student' ) ) )[0] ?? null );
}
$lines = array( "One.\n\nTwo.", "One.\r\n\r\nTwo.", "One.\r\rTwo.", "One.\r\n\nTwo." );
ck( 'a Save with nothing changed writes nothing, however the stored lines end', array_map( 'save_untouched', $lines ), array_map( static function ( $stored ) { return array( array(), $stored, 'success' ); }, $lines ) );

/** Press Save as WordPress's visual editor does it: it hands the words over without the paragraphs' tags. */
function save_visual( $stored, $posted ) {
	store( array( 'student' => $stored ) );
	press( open_page( edit( 'student' ) ), array( 'wpcpm_notice_body' => $posted ) );
	return array( $GLOBALS['written'], $GLOBALS['opts'][ WPCPM_Notices::OPT_NAME ]['student'], said( open_page( edit( 'student' ) ) )[0] ?? null );
}
$tagged = "<p>Reports are due Friday.</p>\n<p>Ask your mentor.</p>";
ck( 'nor from the visual editor, which drops the paragraphs\' tags its people get back anyway', save_visual( $tagged, "Reports are due Friday.\r\n\r\nAsk your mentor." ), array( array(), $tagged, 'success' ) );
ck( 'a word changed there is written', save_visual( $tagged, "Reports are due Monday.\r\n\r\nAsk your mentor." )[1], "Reports are due Monday.\n\nAsk your mentor." );
store( array( 'student' => 'One.' ) );
press( open_page( edit( 'student' ) ), array( 'wpcpm_notice_body' => "One.\r\n\r\nThree." ) );
ck( 'and what is written ends its lines in one way', WPCPM_Notices::body( 'student' ), "One.\n\nThree." );
store( $five );
$page = open_page( edit( 'student' ) );
press( $page, $mine );
press( $page, $mine );
ck( 'the same words saved twice from one page are saved, and written once', array( $GLOBALS['written'], said( open_page( edit( 'student' ) ) ) ), array( array(), array( 'success', 'The notice for Students is saved.' ) ) );

echo "\n=== The saved notice on its page ===\n";

/** How many of a tag are opened and closed. */
function pairs( $html, $tag ) { return array( preg_match_all( '#<' . $tag . '\b#', $html ), preg_match_all( '#</' . $tag . '>#', $html ) ); }
$broken = 'Read <strong>this</div></div></div> <div>and that.';
store( array( 'student' => $broken ) );
$strip = strip_of( open_page( edit( 'student' ) ) );
ck( 'a notice whose tags do not match closes nothing of the page around it, and leaves nothing open', array( pairs( $strip, 'div' ), pairs( $strip, 'strong' ), substr( $strip, -12 ), trim( strip_tags( $strip ) ) ), array( array( 3, 3 ), array( 1, 1 ), '</div></div>', 'Read this and that.' ) );
ck( 'its people get it as it is stored', as_reader( 'student', $broken ), '<div class="wpcpm-notices" role="region" aria-label="Program notices"><div class="wpcpm-notices__item wpcpm-notices__item--student">' . wp_kses_post( wpautop( $broken ) ) . '</div></div>' );
$typed = 'See [gallery ids=1,2] and <a href="https://example.org/?a[]=1&amp;b=2" title="[audio]">[here]</a>.';
store( array( 'student' => $typed ) );
ck( 'a shortcode in it stays the text its people read, in a link too', strip_of( open_page( edit( 'student' ) ) ), as_reader( 'student', $typed ) );
ck( 'and in the list', false !== strpos( by_character( as_page_content( open_page( NOTICES ) ) ), 'See [gallery ids=1,2] and [here].' ), true );

echo "\n=== The people a notice is for ===\n";

/** What one reader gets, in a request of their own; with the students' notice given, that one. */
function as_reader( $audiences, $student = null ) { return (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( '--as=' . $audiences ) . ( null === $student ? '' : ' ' . escapeshellarg( base64_encode( $student ) ) ) ); }
$open = '<div class="wpcpm-notices" role="region" aria-label="Program notices">';
ck( 'students, mentors, institutions, sponsors and Administrators see the markup of 1.123.148, byte for byte; a person in two groups both; anybody else nothing', array_map( 'as_reader', array( 'student', 'mentor', 'institution', 'sponsor', 'admin', 'mentor,admin', 'nobody' ) ), array(
	$open . "<div class=\"wpcpm-notices__item wpcpm-notices__item--student\"><p>Reports are due <strong>Friday</strong>.</p>\n<p>Ask your mentor.</p>\n</div></div>",
	$open . "<div class=\"wpcpm-notices__item wpcpm-notices__item--mentor\"><p>Confirm your <a href=\"https://example.org/hours/?a=1&amp;b=2\">hours</a>.</p>\n</div></div>",
	$open . "<div class=\"wpcpm-notices__item wpcpm-notices__item--institution\"><p><h3>Agreements</h3><ul><li>Renew in March</li></ul></p>\n</div></div>",
	$open . "<div class=\"wpcpm-notices__item wpcpm-notices__item--sponsor\"><p><img src=\"https://example.org/tier-1200x800.png\" alt=\"Example tier\"></p>\n</div></div>",
	$open . "<div class=\"wpcpm-notices__item wpcpm-notices__item--admin\"><p>The \"import\" ran.</p>\n</div></div>",
	$open . "<div class=\"wpcpm-notices__item wpcpm-notices__item--mentor\"><p>Confirm your <a href=\"https://example.org/hours/?a=1&amp;b=2\">hours</a>.</p>\n</div><div class=\"wpcpm-notices__item wpcpm-notices__item--admin\"><p>The \"import\" ran.</p>\n</div></div>",
	'',
) );
store( $five );
ck( 'and what the Administrator sees on the notice\'s page is that markup, a picture\'s tag closed', array_map( static function ( $slug ) { return str_replace( ' />', '>', WPCPM_Notices::preview( $slug ) ); }, array_keys( $five ) ), array_map( 'as_reader', array_keys( $five ) ) );

echo "\n=== A last day ===\n";

/** A day so many days from today, on the site's clock, and as a page prints one. */
function day( $away ) { return ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( sprintf( '%+d days', $away ) )->format( 'Y-m-d' ); }
function printed( $day ) { return gmdate( 'F j, Y', strtotime( $day . ' UTC' ) ); }
/**
 * One group's notices, the newest first, beside the others, as the option holds them: in the group's own place, where an
 * older version of the plugin reads and writes it, the words of the oldest that shows; the rest under a key of their own.
 */
function with_notices( array $store, $slug, array $notices ) {
	$own = null;
	foreach ( $notices as $at => $one ) { $own = '' === $one[2] || $one[2] >= day( 0 ) ? $at : $own; }
	$more = array();
	if ( null !== $own ) {
		$more['own'] = array( 'of' => WPCPM_Settings::fingerprint( $notices[ $own ][1] ), 'id' => $notices[ $own ][0], 'until' => $notices[ $own ][2] );
	}
	foreach ( $notices as $at => $one ) {
		if ( $at !== $own ) { $more['rest'][] = array( 'id' => $one[0], 'body' => $one[1], 'until' => $one[2] ); }
	}
	$store[ $slug ]         = null === $own ? '' : $notices[ $own ][1];
	$store['more'][ $slug ] = $more;
	return $store;
}
/** The address of one notice of a group, by its number, or of the page a new one is written on. */
function one( $audience, $id ) { return edit( $audience ) . ( 0 === $id ? '' : '&wpcpm_notice_id=' . $id ); }
/** The notices of a group as the store reads them: number, words, last day. */
function held( $audience ) { return array_values( array_map( 'array_values', WPCPM_Notices::all( $audience ) ) ); }
/** One element of a page by its name, as the browser posts it. */
function field( $page, $name ) { return preg_match( '#<input[^>]* name="' . $name . '"[^>]*>#', $page, $m ) ? html_entity_decode( preg_match( '# value="([^"]*)"#', $m[0], $v ) ? $v[1] : '' ) : null; }
function at( $when ) { return ( new DateTimeImmutable( $when ) )->getTimestamp(); }

$ends = array();
foreach ( array( array( 'Europe/Warsaw', '2027-01-31' ), array( 'Europe/Warsaw', '2027-03-28' ), array( 'Europe/Warsaw', '2027-10-31' ), array( 'Africa/Cairo', '2027-04-29' ), array( 'Africa/Cairo', '2027-04-30' ), array( '-05:00', '2027-12-31' ) ) as $when ) {
	$GLOBALS['zone'] = $when[0];
	$ends[]          = WPCPM_Notices::ends( $when[1] );
}
$GLOBALS['zone'] = 'Europe/Warsaw';
ck( 'a notice ends with its last day on the site\'s clock: in winter, on the two days the clocks change, and where that night has no midnight', $ends, array( at( '2027-01-31T23:00:00Z' ), at( '2027-03-28T22:00:00Z' ), at( '2027-10-31T23:00:00Z' ), at( '2027-04-29T22:00:00Z' ), at( '2027-04-30T21:00:00Z' ), at( '2028-01-01T05:00:00Z' ) ) );

/** What one reader gets with these notices stored; with words given, the theme leaves out the notice that holds them. */
function as_reader_of( $audiences, array $store, $without = null ) { return (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( '--as=' . $audiences ) . ' ' . escapeshellarg( base64_encode( serialize( $store ) ) ) . ( null === $without ? '' : ' ' . escapeshellarg( base64_encode( $without ) ) ) ); }
function item( $slug, $words, $until = '' ) { return '<div class="wpcpm-notices__item wpcpm-notices__item--' . $slug . '"' . ( '' === $until ? '' : ' data-wpcpm-ends="' . WPCPM_Notices::ends( $until ) . '"' ) . '><p>' . $words . "</p>\n</div>"; }

ck( 'through its last day a notice shows, and carries the moment it ends with the script that takes it off an open page', as_reader_of( 'mentor', with_notices( $none, 'mentor', array( array( 700, 'Book now.', day( 0 ) ) ) ) ), $open . item( 'mentor', 'Book now.', day( 0 ) ) . '</div>[script]' );
ck( 'the day after it shows to nobody, and no strip stands empty', as_reader_of( 'mentor', with_notices( $none, 'mentor', array( array( 700, 'Book now.', day( -1 ) ) ) ) ), '' );
ck( 'a notice with no last day shows as it did, and brings no script', as_reader_of( 'mentor', with_notices( $none, 'mentor', array( array( 700, 'Book now.', '' ) ) ) ), $open . item( 'mentor', 'Book now.' ) . '</div>' );

store( array_merge( $none, array( 'mentor' => 'Old words.' ) ) );
$page = open_page( edit( 'mentor' ) );
ck( 'the page of a notice has a field for its last day, empty here, that may stay empty and says what it does', array( field( $page, 'wpcpm_notice_until' ), 1 === preg_match( '#<input type="date"[^>]* name="wpcpm_notice_until"[^>]*>#', $page ), texts( '#<label class="wpcpm-ui-field__label"[^>]*>(.*?)</label>#s', $page ), texts( '#<p class="wpcpm-ui-field__hint"[^>]*>(.*?)</p>#s', $page ), strpos( $page, ' min="' ) ), array( '', true, array( 'Show until Optional' ), array( 'The last day it shows, to the end of that day on the site\'s clock. Leave it empty to show it until you remove it.' ), false ) );
$to   = press( $page, array( 'wpcpm_notice_until' => day( 30 ) ) );
$back = open_page( edit( 'mentor' ) );
ck( 'a day alone is saved: the words stay, the page says which day is the last, and the field holds it', array( $to, held( 'mentor' ), said( $back ), field( $back, 'wpcpm_notice_until' ), texts( '#<span class="wpcpm-status[^>]*>(.*?)</span>#s', $back ) ), array( 'to ' . edit( 'mentor' ), array( array( 0, 'Old words.', day( 30 ) ) ), array( 'success', 'The notice for Mentors is saved. ' . printed( day( 30 ) ) . ' is the last day it shows.' ), day( 30 ), array( 'Until ' . printed( day( 30 ) ) ) ) );
ck( 'the list says until when', rows( open_page( NOTICES ) )[1], array( 'Mentors', 'Until ' . printed( day( 30 ) ), 'Old words.', edit( 'mentor' ) ) );
press( $back );
ck( 'the same day pressed again writes nothing', array( $GLOBALS['written'], said( open_page( edit( 'mentor' ) ) )[0] ), array( array(), 'success' ) );
press( open_page( edit( 'mentor' ) ), array( 'wpcpm_notice_until' => '' ) );
ck( 'and a day taken away leaves the notice as it was before it had one, in the store too', array( held( 'mentor' ), $GLOBALS['opts'][ WPCPM_Notices::OPT_NAME ] ), array( array( array( 0, 'Old words.', '' ) ), array_merge( $none, array( 'mentor' => 'Old words.' ) ) ) );

$refusals = array();
foreach ( array( 'a day that has passed' => day( -1 ), 'a day there is not' => '2027-02-30', 'no day at all' => 'next week' ) as $what => $typed_day ) {
	store( array_merge( $none, array( 'mentor' => 'Old words.' ) ) );
	$to                = press( open_page( edit( 'mentor' ) ), array( 'wpcpm_notice_body' => 'New words.', 'wpcpm_notice_until' => $typed_day ) );
	$wrote             = $GLOBALS['written'];
	$back              = open_page( edit( 'mentor' ) );
	$refusals[ $what ] = array( $to, $wrote, said( $back ), in_box( $back ), field( $back, 'wpcpm_notice_until' ), texts( '#<p class="wpcpm-field__problem"[^>]*>(.*?)</p>#s', $back ) );
}
$passed = array( 'error', 'The notice for Mentors was not saved: the last day has already passed. Your text is still in the box: choose today or a later day, or leave the day empty.' );
$no_day = array( 'error', 'The notice for Mentors was not saved: the last day is not a date. Your text is still in the box: write the day like ' . day( 0 ) . ', or leave it empty.' );
ck( 'a day that has passed, or is none, is refused at its field, and what was typed stays', $refusals, array(
	'a day that has passed' => array( 'to ' . edit( 'mentor' ), array(), $passed, 'New words.', day( -1 ), array( 'This day has passed. Choose today or a later day, or leave it empty.' ) ),
	'a day there is not'    => array( 'to ' . edit( 'mentor' ), array(), $no_day, 'New words.', '2027-02-30', array( 'Write the day like ' . day( 0 ) . ', or leave it empty.' ) ),
	'no day at all'         => array( 'to ' . edit( 'mentor' ), array(), $no_day, 'New words.', 'next week', array( 'Write the day like ' . day( 0 ) . ', or leave it empty.' ) ),
) );

$past = with_notices( $none, 'mentor', array( array( 700, 'New look.', day( -3 ) ) ) );
store( $past );
$page = open_page( NOTICES );
ck( 'an ended notice stays in the list, says which day it ended, and is not counted as showing', array( rows( $page )[1], texts( '#<p class="wpcpm-ui-intro[^>]*>(.*?)</p>#s', $page ), count( rows( $page ) ), ( new WPCPM_Header_Notices() )->status_line() ), array( array( 'Mentors', 'Ended ' . printed( day( -3 ) ), 'New look.', one( 'mentor', 700 ) ), array( 'No notices are showing.' ), 5, 'No notices are showing.' ) );
$page = open_page( one( 'mentor', 700 ) );
ck( 'its page says that nobody sees it, how to show it again, and lets it go', array( texts( '#<p class="wpcpm-head__lede">(.*?)</p>#s', $page ), texts( '#<span class="wpcpm-status[^>]*>(.*?)</span>#s', $page ), texts( '#<p class="wpcpm-ui-intro[^>]*>(.*?)</p>#s', $page ), in_box( $page ), field( $page, 'wpcpm_notice_until' ), texts( '#<button[^>]*>(.*?)</button>#s', $page ) ), array( array( 'Mentors no longer see this notice: its last day was ' . printed( day( -3 ) ) . '.' ), array( 'Ended ' . printed( day( -3 ) ) ), array( 'Nothing shows now.', 'Choose today or a later day, or leave the day empty, and it shows again. Nobody gets an email.' ), 'New look.', day( -3 ), array( 'Save this notice', 'Remove this notice' ) ) );
press( $page, array( 'wpcpm_notice_body' => 'New look, corrected.' ) );
ck( 'its words can be put right with the day left as it is, and the page does not say that it shows', array( held( 'mentor' ), said( open_page( one( 'mentor', 700 ) ) ) ), array( array( array( 700, 'New look, corrected.', day( -3 ) ) ), array( 'success', 'The notice for Mentors is saved. It does not show: its last day was ' . printed( day( -3 ) ) . '.' ) ) );
store( $past );
$to  = press( open_page( one( 'mentor', 700 ) ), array( 'wpcpm_notice_until' => day( 5 ) ) );
$new = WPCPM_Notices::one( 'mentor' )['id'] ?? 0;
ck( 'written anew with a later day it shows again, as the newest', array( $to, held( 'mentor' ), $new > 700, WPCPM_Notices::body( 'mentor' ) ), array( 'to ' . one( 'mentor', $new ), array( array( $new, 'New look.', day( 5 ) ) ), true, 'New look.' ) );
store( $past );
press( open_page( one( 'mentor', 700 ) ), array(), $yes );
ck( 'and removed it is gone from the list', array( held( 'mentor' ), rows( open_page( NOTICES ) )[1] ), array( array(), array( 'Mentors', 'Not showing', '', edit( 'mentor' ) ) ) );

echo "\n=== A second notice ===\n";

store( array_merge( $none, array( 'mentor' => 'New look.' ) ) );
$list = open_page( NOTICES );
ck( 'a group with a notice has a way to write another', false !== strpos( $list, 'href="' . esc_url( one( 'mentor', 'new' ) ) . '">Write another' ), true );
$page = open_page( one( 'mentor', 'new' ) );
ck( 'its page is empty to write in, says what shows now and where the new one stands, and has nothing to remove', array( in_box( $page ), texts( '#<h2[^>]*>(.*?)</h2>#s', $page ), texts( '#<p class="wpcpm-head__lede">(.*?)</p>#s', $page ), false !== strpos( $page, '<p>New look.</p>' ), texts( '#<button[^>]*>(.*?)</button>#s', $page ), texts( '#<span class="wpcpm-status[^>]*>(.*?)</span>#s', $page ), 1 === preg_match( '#name="wpcpm_notice_until"[^>]* min="' . day( 0 ) . '"#', $page ) ), array( '', array( 'What Mentors see now', 'Write another notice' ), array( 'Mentors see this notice at the top of their pages, above the one that shows now.' ), true, array( 'Save this notice' ), array(), true ) );
$to     = press( $page, array( 'wpcpm_notice_body' => 'Group sessions.', 'wpcpm_notice_until' => day( 30 ) ) );
$second = held( 'mentor' )[0][0] ?? 0;
ck( 'a Save adds it over the first, which stays as it was, and comes back to its own page', array( $to, held( 'mentor' ), said( $back = open_page( one( 'mentor', $second ) ) ), in_box( $back ) ), array( 'to ' . one( 'mentor', $second ), array( array( $second, 'Group sessions.', day( 30 ) ), array( 0, 'New look.', '' ) ), array( 'success', 'The notice for Mentors is saved. ' . printed( day( 30 ) ) . ' is the last day it shows.' ), 'Group sessions.' ) );
$two = $GLOBALS['opts'][ WPCPM_Notices::OPT_NAME ];
press( $page, array( 'wpcpm_notice_body' => 'Group sessions.', 'wpcpm_notice_until' => day( 30 ) ) );
ck( 'pressed twice it is one notice, and no error is said', array( $GLOBALS['opts'][ WPCPM_Notices::OPT_NAME ], said( open_page( NOTICES ) )[0] ?? null ), array( $two, 'success' ) );
ck( 'its people see both in the one strip, the newer first', as_reader_of( 'mentor', $two ), $open . item( 'mentor', 'Group sessions.', day( 30 ) ) . item( 'mentor', 'New look.' ) . '</div>[script]' );
ck( 'a person in two groups sees the notices of both', as_reader_of( 'mentor,admin', array_merge( $two, array( 'admin' => 'The import ran.' ) ) ), $open . item( 'mentor', 'Group sessions.', day( 30 ) ) . item( 'mentor', 'New look.' ) . item( 'admin', 'The import ran.' ) . '</div>[script]' );
ck( 'a theme that leaves one of the two out, on the page it links to, leaves the other', array( as_reader_of( 'mentor', $two, 'Group sessions.' ), as_reader_of( 'mentor', $two, 'New look.' ) ), array( $open . item( 'mentor', 'New look.' ) . '</div>', $open . item( 'mentor', 'Group sessions.', day( 30 ) ) . '</div>[script]' ) );
store( $two );
$page = open_page( NOTICES );
ck( 'the list has a row for each, the newer first, and counts both', array( array_slice( rows( $page ), 1, 2 ), count( rows( $page ) ), texts( '#<p class="wpcpm-ui-intro[^>]*>(.*?)</p>#s', $page ), substr_count( $page, 'id="wpcpm_notice_mentor"' ), substr_count( $page, '>Write another<' ) ), array( array( array( 'Mentors', 'Until ' . printed( day( 30 ) ), 'Group sessions.', one( 'mentor', $second ) ), array( 'Mentors', 'Showing', 'New look.', edit( 'mentor' ) ) ), 6, array( '2 notices are showing.' ), 1, 1 ) );
ck( 'a screen reader hears which of the two each Edit is for', array_slice( texts( '#<a class="wpcpm-btn[^>]*>(.*?)</a>#s', $page ), 1, 3 ), array( 'Edit the notice for Mentors: Group sessions.', 'Write another notice for Mentors', 'Edit the notice for Mentors: New look.' ) );
$page = open_page( edit( 'mentor' ) );
ck( 'an address from before opens the notice it opened, and the page shows both as their people see them', array( in_box( $page ), strip_of( $page ) ), array( 'New look.', $open . item( 'mentor', 'Group sessions.' ) . item( 'mentor', 'New look.' ) . '</div>' ) );
press( $page, array( 'wpcpm_notice_body' => 'New look, still here.' ) );
ck( 'the older one edited stays the older one', held( 'mentor' ), array( array( $second, 'Group sessions.', day( 30 ) ), array( 0, 'New look, still here.', '' ) ) );

store( $two );
$page = open_page( one( 'mentor', 'new' ) );
ck( 'with two there the page says so, and offers the two to edit or remove, with no box to write in', array( texts( '#<p class="wpcpm-head__lede">(.*?)</p>#s', $page ), texts( '#<h2[^>]*>(.*?)</h2>#s', $page ), texts( '#<p class="wpcpm-ui-intro[^>]*>(.*?)</p>#s', $page ), rows( $page ), texts( '#<button[^>]*>(.*?)</button>#s', $page ), $GLOBALS['editors'] ), array( array( 'Mentors see their notices at the top of their pages, the newer first.' ), array( 'There is room for two notices' ), array( 'Two notices show for Mentors now. Edit one of them, or remove one to write another.' ), array( array( 'Mentors', 'Until ' . printed( day( 30 ) ), 'Group sessions.', one( 'mentor', $second ) ), array( 'Mentors', 'Showing', 'New look.', edit( 'mentor' ) ) ), array( 'Remove the notice for Mentors: Group sessions.', 'Remove the notice for Mentors: New look.' ), array() ) );
preg_match_all( '/ id="([^"]+)"/', $page, $ids );
ck( 'its forms repeat no id', count( $ids[1] ), count( array_unique( $ids[1] ) ) );
ck( 'each Remove asks first, and names the notice by its words', texts( '#data-wpcpm-confirm="([^"]*)"#', $page ), array( 'Remove the notice for Mentors that starts "Group sessions."? Its words are deleted.', 'Remove the notice for Mentors that starts "New look."? Its words are deleted.' ) );
$asked = press( $page, array(), $stop );
ck( 'without scripts on a page of its own, whose way back leads here', array( 0 === strpos( $asked, 'die 200 ' ), false !== strpos( $asked, 'href="' . esc_url( one( 'mentor', 'new' ) ) . '"' ), false !== strpos( $asked, esc_html( 'that starts "Group sessions."?' ) ), $GLOBALS['written'] ), array( true, true, true, array() ) );
$to   = press( $page, array(), $yes );
$back = open_page( one( 'mentor', 'new' ) );
ck( 'removed there, the other one stays and there is a box to write in', array( $to, held( 'mentor' ), said( $back ), in_box( $back ) ), array( 'to ' . one( 'mentor', 'new' ), array( array( 0, 'New look.', '' ) ), array( 'success', 'The notice for Mentors is removed.' ), '' ) );

store( array_merge( $none, array( 'mentor' => 'New look.' ) ) );
$page = open_page( one( 'mentor', 'new' ) );
store( $two );
$to   = press( $page, array( 'wpcpm_notice_body' => 'A third.' ) );
$at   = $GLOBALS['written'];
$back = open_page( one( 'mentor', 'new' ) );
ck( 'a third written while the second came from elsewhere is refused and says so; the typing is there, beside the two', array( $to, $at, held( 'mentor' ), said( $back ), in_box( $back ), count( rows( $back ) ) ), array( 'to ' . one( 'mentor', 'new' ), array(), array( array( $second, 'Group sessions.', day( 30 ) ), array( 0, 'New look.', '' ) ), array( 'error', 'The notice for Mentors was not saved: two show already, and there is room for two. Your text is still in the box: remove one of the two, then save again.' ), 'A third.', 2 ) );
press( $back, array(), $yes );
$back = open_page( one( 'mentor', 'new' ) );
ck( 'with one of them removed the typing is still there', array( said( $back )[1] ?? null, in_box( $back ) ), array( 'The notice for Mentors is removed.', 'A third.' ) );
press( $back );
ck( 'and is saved', array_column( held( 'mentor' ), 1 ), array( 'A third.', 'New look.' ) );

store( with_notices( $none, 'mentor', array( array( 900, 'Second.', '' ), array( 800, 'Ended one.', day( -2 ) ), array( 700, 'First.', '' ) ) ) );
ck( 'an ended one stands after the two that show, and its group has one row with Write another', array( array_slice( array_map( static function ( $row ) { return array_slice( $row, 1, 2 ); }, rows( $page = open_page( NOTICES ) ) ), 1, 3 ), substr_count( $page, '>Write another<' ) ), array( array( array( 'Showing', 'Second.' ), array( 'Showing', 'First.' ), array( 'Ended ' . printed( day( -2 ) ), 'Ended one.' ) ), 1 ) );
$page = open_page( one( 'mentor', 800 ) );
ck( 'with no room its page says what has to go first', array( texts( '#<p class="wpcpm-ui-intro[^>]*>(.*?)</p>#s', $page ), count( rows( $page ) ), in_box( $page ) ), array( array( 'Two notices show for Mentors now. To show this one again, remove one of them first.', 'Nobody gets an email.' ), 2, 'Ended one.' ) );
$form = (string) substr( $page, (int) strrpos( $page, '<form' ) );
press( $form, array( 'wpcpm_notice_until' => day( 3 ) ) );
ck( 'and a later day is refused, the day kept in its field', array( $GLOBALS['written'], said( $back = open_page( one( 'mentor', 800 ) ) ), field( $back, 'wpcpm_notice_until' ) ), array( array(), array( 'error', 'The notice for Mentors was not saved: two show already, and there is room for two. Your text is still in the box: remove one of the two, then save again.' ), day( 3 ) ) );
$GLOBALS['umeta'] = array();

$page = open_page( one( 'mentor', 800 ) );
$idle = $GLOBALS['umeta'][ $GLOBALS['uid'] ] ?? array();
$form = (string) substr( $page, (int) strrpos( $page, '<form' ) );
press( $form, array( 'wpcpm_notice_body' => 'Ended one, put right.', 'wpcpm_notice_until' => day( 3 ) ) );
$to   = press( open_page( one( 'mentor', 800 ) ), array(), $yes );
$back = open_page( one( 'mentor', 800 ) );
ck( 'with one of the two removed the words and the day typed for the ended one are still there, and a page with nothing typed keeps nothing', array( $to, said( $back )[1] ?? null, in_box( $back ), field( $back, 'wpcpm_notice_until' ), $idle ), array( 'to ' . one( 'mentor', 800 ), 'The notice for Mentors is removed.', 'Ended one, put right.', day( 3 ), array() ) );
press( $back );
ck( 'and it is saved, and shows again', array_map( static function ( $one ) { return array_slice( $one, 1 ); }, held( 'mentor' ) ), array( array( 'Ended one, put right.', day( 3 ) ), array( 'First.', '' ) ) );
store( with_notices( $none, 'mentor', array( array( 800, 'Ended one.', day( -2 ) ), array( 700, 'First.', '' ) ) ) );
press( open_page( one( 'mentor', 'new' ) ), array( 'wpcpm_notice_body' => 'Second.' ) );
ck( 'an ended one does not count as one of the two', array_column( held( 'mentor' ), 1 ), array( 'Second.', 'Ended one.', 'First.' ) );

store( array_merge( $none, array( 'mentor' => 'New look.' ) ) );
$page = open_page( one( 'mentor', 'new' ) );
$to   = press( $page, array( 'wpcpm_notice_body' => ' ' ) );
ck( 'a new one with no words is not saved, and that is said', array( $to, $GLOBALS['written'], said( open_page( one( 'mentor', 'new' ) ) ) ), array( 'to ' . one( 'mentor', 'new' ), array(), array( 'error', 'Nothing was saved for Mentors: there are no words in the box.' ) ) );
store( array_merge( $none, array( 'mentor' => 'Changed meanwhile.' ) ) );
press( $page, array( 'wpcpm_notice_body' => 'Second.' ) );
$back = open_page( one( 'mentor', 'new' ) );
ck( 'when the other notice of the group changed meanwhile a new one waits for a look at it', array( $GLOBALS['written'], held( 'mentor' ), said( $back ), in_box( $back ) ), array( array(), array( array( 0, 'Changed meanwhile.', '' ) ), array( 'error', 'The notice for Mentors was not saved: the group\'s other notices were changed elsewhere after this page was opened. Your text is still in the box: look at what shows now, and save again.' ), 'Second.' ) );
store( $two );
$page = open_page( one( 'mentor', $second ) );
store( array_merge( $none, array( 'mentor' => 'New look.' ) ) );
$to   = press( $page, array( 'wpcpm_notice_body' => 'Group sessions, moved.' ) );
$back = open_page( one( 'mentor', 'new' ) );
ck( 'a notice removed elsewhere is said to be, and the typing waits where it can be saved again', array( $to, $GLOBALS['written'], said( $back ), in_box( $back ) ), array( 'to ' . one( 'mentor', 'new' ), array(), array( 'error', 'The notice for Mentors was not saved: it was removed elsewhere after this page was opened. Your text is still in the box: save it again if it is to show.' ), 'Group sessions, moved.' ) );
store( $two );
$page = open_page( one( 'mentor', $second ) );
store( array_merge( $none, array( 'mentor' => 'New look.' ) ) );
press( $page, array( 'wpcpm_notice_body' => 'Typed.', 'wpcpm_notice_until' => day( -1 ) ) );
ck( 'with a day that has passed too, its typing waits at the same place', array( said( $back = open_page( one( 'mentor', 'new' ) ) ), in_box( $back ) ), array( $passed, 'Typed.' ) );

$ended = with_notices( $none, 'mentor', array( array( 800, 'Ended one.', day( -2 ) ) ) );
/** What a page drawn before gets, after somebody else gave the ended notice a later day: it shows again, under a new number. */
$moved = static function ( array $change, array $button ) use ( $ended ) {
	store( $ended );
	$page = open_page( one( 'mentor', 800 ) );
	press( $page, array( 'wpcpm_notice_until' => day( 5 ) ) );
	$GLOBALS['umeta'] = array();

	$now  = held( 'mentor' );
	$to   = press( $page, $change, $button );
	$at   = $GLOBALS['written'];
	$back = open_page( one( 'mentor', $now[0][0] ) );
	return array( $to === 'to ' . one( 'mentor', $now[0][0] ), $at, held( 'mentor' ) === $now, $now[0][0] > 800, said( $back ), in_box( $back ), field( $back, 'wpcpm_notice_until' ) );
};
ck( 'an ended notice that somebody else shows again is not said to be removed: it stays, on its own page, with why', $moved( array(), $yes ), array( true, array(), true, true, array( 'error', 'The notice for Mentors was not removed: it was changed elsewhere after this page was opened. Read it as it is now, and remove it again if you still want to.' ), 'Ended one.', day( 5 ) ) );
ck( 'nor is it when new words are saved over it: they wait over the notice as it is now', $moved( array( 'wpcpm_notice_body' => 'Typed.', 'wpcpm_notice_until' => day( 6 ) ), array() ), array( true, array(), true, true, array( 'error', 'The notice for Mentors was not saved: it was changed elsewhere after this page was opened. Your text is still in the box: check it against the notice as it is now, and save again.' ), 'Typed.', day( 6 ) ) );
ck( 'nor is it when its box is saved empty', $moved( array( 'wpcpm_notice_body' => '' ), array() ), array( true, array(), true, true, array( 'error', 'The notice for Mentors was not saved: it was changed elsewhere after this page was opened. Your text is still in the box: check it against the notice as it is now, and save again.' ), '', day( -2 ) ) );
ck( 'and with a day that has passed they wait there too', $moved( array( 'wpcpm_notice_body' => 'Typed.', 'wpcpm_notice_until' => day( -1 ) ), array() ), array( true, array(), true, true, $passed, 'Typed.', day( -1 ) ) );

$answers = array();
foreach ( array(
	'the same words, shown again' => array( array( 900, 'Ended one.', day( 5 ) ) ),
	'other words'                 => array( array( 900, 'Another.', '' ) ),
	'an older one with its words' => array( array( 700, 'Ended one.', '' ) ),
	'none'                        => array(),
) as $what => $left ) {
	store( $left ? with_notices( $none, 'mentor', $left ) : $none );
	$answers[ $what ] = array( WPCPM_Notices::remove( 'mentor', 800, WPCPM_Notices::mark( 'Ended one.', day( -2 ) ), WPCPM_Notices::fingerprint( 'Ended one.' ) ), held( 'mentor' ) === $left );
}
ck( 'a number that is gone is a notice removed, but where its words stand under a later number', $answers, array( 'the same words, shown again' => array( 'changed', true ), 'other words' => array( 'stored', true ), 'an older one with its words' => array( 'stored', true ), 'none' => array( 'stored', true ) ) );

store( array_merge( $none, array( 'mentor' => 'New look.' ) ) );
$page = open_page( one( 'mentor', $second ) );
ck( 'an address of a notice that is gone opens the list and says so', array( said( $page ), count( rows( $page ) ), $GLOBALS['editors'] ), array( array( 'warning', 'That notice is not there any more. Choose one of these.' ), 5, array() ) );

echo "\n=== The plugin before this one, and the task of 11 January ===\n";

/** The plugin before this one: what it reads, and what it writes when a notice is saved, the rest of the option left as it is. */
function before_reads( $audience ) { return trim( (string) ( $GLOBALS['opts'][ WPCPM_Notices::OPT_NAME ][ $audience ] ?? '' ) ); }
function before_writes( $audience, $words ) { $GLOBALS['opts'][ WPCPM_Notices::OPT_NAME ][ $audience ] = $words; }

store( array_merge( $none, array( 'mentor' => 'New look.' ) ) );
press( open_page( edit( 'mentor' ) ), array( 'wpcpm_notice_until' => day( 9 ) ) );
press( open_page( one( 'mentor', 'new' ) ), array( 'wpcpm_notice_body' => 'Group sessions.' ) );
$second = held( 'mentor' )[0][0];
ck( 'what this version writes the one before reads: the notice it knew, in its place', before_reads( 'mentor' ), 'New look.' );
before_writes( 'mentor', 'Written by the version before.' );
ck( 'words it writes do not take over the last day of the words they replace, and the second notice stays', held( 'mentor' ), array( array( $second, 'Group sessions.', '' ), array( 0, 'Written by the version before.', '' ) ) );
before_writes( 'mentor', '' );
ck( 'and a notice it ends is gone, the other left alone', held( 'mentor' ), array( array( $second, 'Group sessions.', '' ) ) );

/** What the scheduled task does for one group: it reads the notice, and when it is the one it is to end, replaces it with nothing. */
function end_new_look( $audience ) {
	$now = WPCPM_Notices::body( $audience );
	return trim( strip_tags( $now ) ) === 'New look.' ? WPCPM_Notices::replace( $audience, '', WPCPM_Notices::fingerprint( WPCPM_Notices::body( $audience ) ) ) : 'left';
}
$jobs = array();
foreach ( array(
	'one'                       => array_merge( $none, array( 'mentor' => '<p>New look.</p>' ) ),
	'beside a newer one'        => with_notices( $none, 'mentor', array( array( 900, 'Group sessions.', '' ), array( 0, 'New look.', '' ) ) ),
	'with a last day to come'   => with_notices( $none, 'mentor', array( array( 0, 'New look.', day( 1 ) ) ) ),
	'other words, and an ended' => with_notices( $none, 'mentor', array( array( 900, 'Group sessions.', '' ), array( 0, 'New look.', day( -1 ) ) ) ),
) as $what => $stored ) {
	store( $stored );
	$jobs[ $what ] = array( end_new_look( 'mentor' ), WPCPM_Notices::body( 'mentor' ), array_column( held( 'mentor' ), 1 ) );
}
ck( 'the task ends the notice it is for, alone or beside a newer one, and no other', $jobs, array(
	'one'                       => array( 'stored', '', array() ),
	'beside a newer one'        => array( 'stored', 'Group sessions.', array( 'Group sessions.' ) ),
	'with a last day to come'   => array( 'stored', '', array() ),
	'other words, and an ended' => array( 'left', 'Group sessions.', array( 'Group sessions.', 'New look.' ) ),
) );
store( array_merge( $none, array( 'mentor' => 'New look.' ) ) );
ck( 'replace() keeps its three answers', array( WPCPM_Notices::replace( 'mentor', 'New look.', 'anything' ), WPCPM_Notices::replace( 'mentor', 'Other.', WPCPM_Notices::fingerprint( 'Not this.' ) ), WPCPM_Notices::replace( 'nobody', 'Other.', '' ), WPCPM_Notices::replace( 'mentor', 'Other.', WPCPM_Notices::fingerprint( 'New look.' ) ), WPCPM_Notices::replace( 'student', 'First.', WPCPM_Notices::fingerprint( '' ) ), WPCPM_Notices::body( 'mentor' ), WPCPM_Notices::body( 'student' ) ), array( 'stored', 'changed', 'busy', 'stored', 'stored', 'Other.', 'First.' ) );

store( array_merge( $none, array( 'mentor' => 'New look.' ) ) );
$page = preg_replace( '#<input[^>]* name="wpcpm_notice_(?:id|until)"[^>]*>#', '', open_page( edit( 'mentor' ) ) );
press( $page, array( 'wpcpm_notice_body' => 'Saved from a page of the version before.' ) );
ck( 'a page the version before drew still saves', array( held( 'mentor' ), said( open_page( edit( 'mentor' ) ) ) ), array( array( array( 0, 'Saved from a page of the version before.', '' ) ), array( 'success', 'The notice for Mentors is saved.' ) ) );
store( array_merge( $none, array( 'mentor' => 'New look.' ) ) );
press( $page, array( 'wpcpm_drawn_body' => WPCPM_Notices::fingerprint( 'Older.' ), 'wpcpm_notice_body' => 'Typed.' ) );
ck( 'or is refused with its typing kept', array( held( 'mentor' ), said( $back = open_page( edit( 'mentor' ) ) )[0] ?? null, in_box( $back ) ), array( array( array( 0, 'New look.', '' ) ), 'error', 'Typed.' ) );

echo "\n=== The script that takes an ended notice off an open page, in node ===\n";

$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );
if ( '' === $node ) {
	echo "skip notices.js was not run: node is not on the path\n";
} else {
	$out    = array();
	$status = 0;
	exec( escapeshellarg( $node ) . ' ' . escapeshellarg( __DIR__ . '/js/notices.js' ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'assets/js/notices.js' ) . ' 2>&1', $out, $status );
	echo implode( "\n", $out ) . "\n";
	$shown = count( preg_grep( '/^(ok   |FAIL )/', $out ) );
	ck( 'every scenario of bin/js/notices.js ran, and none differs', array( $status, (string) end( $out ), $shown > 0 ), array( 0, $shown . ' scenarios, 0 differ', true ) );
}

echo "\n=== The old address and the screen in wp-admin ===\n";

/** The old address, as WordPress refuses it. */
function old_address( $page = 'wpcpm-tool-header-notices' ) {
	next_request();
	$_GET                   = array( 'page' => $page );
	$GLOBALS['plugin_page'] = $page;
	try {
		WPCPM_Admin_Redirects::handle_denied_page();
	} catch ( Stopped $stop ) {
		return $stop->getMessage();
	}
	return 'refused';
}
/** The screen in wp-admin, as it draws. */
function old_screen() {
	next_request();
	$GLOBALS['admin_side'] = true;
	ob_start();
	( new WPCPM_Header_Notices() )->render_admin_page();
	$GLOBALS['admin_side'] = false;
	return (string) ob_get_clean();
}
$tool = new WPCPM_Header_Notices();
ck( 'the tool has left the menu and the Tools screen, and its address opens Notices', array( $tool->listed(), old_address(), old_address( 'wpcpm-tool-nope' ) ), array( false, 'to ' . NOTICES, 'refused' ) );
$GLOBALS['caps'] = array();
ck( 'for an Administrator alone', old_address(), 'refused' );
$GLOBALS['caps']      = array( 'wpcpm_manage_program', 'upload_files' );
$GLOBALS['dashboard'] = '';
$screen               = old_screen();
ck( 'while the dashboard has no page the tool is listed and its address leads nowhere else', array( $tool->listed(), old_address() ), array( true, 'refused' ) );
ck( 'its screen draws the five editors with their Saves', array( count( texts( '#<form\b(.*?)</form>#s', $screen ) ), substr_count( $screen, '>Save this notice</button>' ) ), array( 5, 5 ) );
ck( 'and a Save comes back to it and is said there', array( press( $screen, array( 'wpcpm_notice_body' => 'From wp-admin' ) ), WPCPM_Notices::body( 'student' ), false !== strpos( old_screen(), '<div class="notice notice-success is-dismissible"><p>The notice for Students is saved.</p></div>' ) ), array( 'to ' . OLD, 'From wp-admin', true ) );
$GLOBALS['dashboard'] = PAGE;

// How it looks, as far as a file can say it; the pages were looked at in a browser.
store( $five );
$page = open_page( edit( 'mentor' ) );
$css  = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/administrator.css' );
/** Whether the page's sheet holds a rule, whatever its spaces and line breaks. */
function has_rule( $rule ) { return false !== strpos( (string) preg_replace( '/\s+/', '', $GLOBALS['css'] ), (string) preg_replace( '/\s+/', '', $rule ) ); }
ck( 'the editor\'s buttons keep the typeface their icons are in, which the theme\'s typeface for the dashboard takes from them', preg_match( '/\.wpcpm-frame \.wpcpm-administrator \.mce-ico \{\s*font-family: dashicons, tinymce, sans-serif !important;\s*\}/', $css ), 1 );
ck( 'the last day stands beside the editor where there is room, and under it where there is not', array( has_rule( '.wpcpm-frame .wpcpm-notice-fields { display: grid; gap: 16px 24px; grid-template-columns: minmax( 0, 1fr );' ), has_rule( '@container wpcpm-main ( min-width: 800px ) { .wpcpm-frame .wpcpm-notice-fields { grid-template-columns: minmax( 0, 1fr ) 240px; } }' ) ), array( true, true ) );
ck( 'on a phone the last day is 44px high, as the fields of the public forms are', has_rule( '@container wpcpm-main ( max-width: 799.98px ) { .wpcpm-frame .wpcpm-notice-fields .wpcpm-ui-field__control--date { height: 44px; } }' ), true );
ck( 'the saved notice stands a block under its heading', preg_match( '/\.wpcpm-frame \.wpcpm-sponsor-part > \.wpcpm-notices \{\s*margin-top: 16px;\s*\}/', $css ), 1 );
$ledes = array();
foreach ( array( $five, $none ) as $held ) {
	store( $held );
	foreach ( array_keys( $names ) as $slug ) { $ledes[] = texts( '#<p class="wpcpm-head__lede">(.*?)</p>#s', open_page( edit( $slug ) ) )[0] ?? null; }
}
$sees = array_map( static function ( $name ) { return $name . ' see this notice at the top of their pages.'; }, array_values( $names ) );
ck( 'each notice\'s page says who sees it and where, a notice still to be written too', $ledes, array_merge( $sees, $sees ) );
store( $five );
ck( 'on Notices the count and its list are one block', preg_match( '#<div class="wpcpm-notices-list"><p class="wpcpm-ui-intro">5 notices are showing\.</p><ul#', open_page( NOTICES ) ), 1 );

ck( 'every statement sent to the table was one the suite knows', $GLOBALS['wpdb']->unmodeled, array() );

echo "\n" . ( $fail ? "$fail of $total FAILED\n" : "ALL PASS ($total checks)\n" );
exit( $fail ? 1 : 0 );
