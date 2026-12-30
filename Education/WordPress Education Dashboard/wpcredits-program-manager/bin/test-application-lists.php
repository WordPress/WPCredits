<?php
/**
 * The two lists of the Institution applications card: what is drawn, on which page, and which one an address opens.
 *
 * Contracts under test (1.123.139):
 *
 * - The open ones are the oldest fifty, and the total leaves a test school's out.
 * - The decided ones, approved, rejected and spam, are all listed, the last received first, a page at a time.
 * - An address that names an application opens it whatever its state: an open one past the fifty is drawn too, and a
 *   decided one is on the page shown, in a list drawn open.
 * - Only what is drawn is read as a post.
 * - The Sponsor applications card reads its lists the same way, from its own class, under its own names in the address, and
 *   its open ones come in pages (1.123.143).
 *
 * Run: php bin/test-application-lists.php
 *
 * @package WPCreditsProgramManager
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['states'] = array();
$GLOBALS['tests']  = array();
$GLOBALS['sapps']  = array();
$GLOBALS['read']   = array();
$GLOBALS['umeta']  = array();

function __( $text, $domain = 'default' ) { return $text; }
function _x( $text, $context, $domain = 'default' ) { return $text; }
function _n( $one, $many, $n, $domain = 'default' ) { return 1 === (int) $n ? $one : $many; }
function esc_html( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES ); }
function esc_attr( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES ); }
function esc_url( $v ) { return str_replace( '&', '&#038;', (string) $v ); }
function absint( $v ) { return abs( (int) $v ); }
function wp_unslash( $v ) { return $v; }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $v ) ); }
function number_format_i18n( $n ) { return number_format( (float) $n ); }
function get_current_user_id() { return 7; }
function get_user_meta( $id, $key, $single = false ) { return $GLOBALS['umeta'][ $id ][ $key ] ?? ''; }
function update_user_meta( $id, $key, $value ) { $GLOBALS['umeta'][ $id ][ $key ] = $value; return true; }
function _prime_post_caches( $ids, $terms = true, $meta = true ) { $GLOBALS['primed'][] = $ids; }
function update_meta_cache( $type, $ids ) { $GLOBALS['meta_primed'][] = $ids; return array(); }
function add_query_arg( array $args, $url ) {
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . implode( '&', array_map( static function ( $k, $v ) { return $k . '=' . $v; }, array_keys( $args ), $args ) );
}

class WP_Post {
	public $ID;
	public function __construct( $id ) { $this->ID = $id; }
}
function get_post( $id ) { $GLOBALS['read'][] = (int) $id; return isset( $GLOBALS['states'][ (int) $id ] ) || isset( $GLOBALS['sapps'][ (int) $id ] ) ? new WP_Post( (int) $id ) : null; }

final class WPCPM_Institution_Application {
	const STATE_REJECTED = 'rejected';
	const STATE_SPAM     = 'spam';
	const STATE_APPROVED = 'approved';
	const QUERY_QUEUE    = 'wpcpm_app_id';
	public static function application_ids( $states ) { return array_keys( array_filter( $GLOBALS['states'], static function ( $state ) use ( $states ) { return in_array( $state, $states, true ); } ) ); }
}
final class WPCPM_Sponsor_Application {
	const QUERY_QUEUE = 'wpcpm_sapp_id';
	public static function open_states() { return array( 'new', 'held', 'info' ); }
	public static function decided_states() { return array( 'spam', 'rejected', 'approved' ); }
	public static function application_ids( $states ) { return array_keys( array_filter( $GLOBALS['sapps'], static function ( $state ) use ( $states ) { return in_array( $state, $states, true ); } ) ); }
}
final class WPCPM_Institutions {
	public static function open_states() { return array( 'new', 'held', 'info' ); }
}
final class WPCPM_Test_Institutions {
	public static function real_application_ids( array $ids ) { return array_values( array_diff( $ids, $GLOBALS['tests'] ) ); }
}
final class WPCPM_Administrators_Cards {
	const LIMIT = 50;
}
final class WPCPM_Administrators_Dashboard {
	public static function view_url( $view = 'overview' ) { return 'https://example.test/administrator-dashboard/'; }
}
final class WPCPM_Icons {
	public static function ui( $name, $size = 20 ) { return '<svg></svg>'; }
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-list-state.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-application-lists.php';

$failures = 0;
function ck( $label, $actual, $expected ) {
	global $failures;
	if ( $actual === $expected ) { echo "ok   $label\n"; return; }
	++$failures;
	echo "FAIL $label\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}
$ids = static function ( array $posts ) { return array_map( static function ( $post ) { return $post->ID; }, $posts ); };

// Sixty open ones, 101 to 160, oldest first, two of them a test school's; then 45 decided ones, 201 to 245.
foreach ( range( 101, 160 ) as $id ) { $GLOBALS['states'][ $id ] = array( 'new', 'held', 'info' )[ $id % 3 ]; }
foreach ( range( 201, 245 ) as $id ) { $GLOBALS['states'][ $id ] = array( 'approved', 'rejected', 'spam' )[ $id % 3 ]; }
$GLOBALS['tests'] = array( 101, 245 );

$_GET = array();
$list = WPCPM_Application_Lists::read();
ck( 'the open ones are the oldest fifty', $ids( $list['open'] ), range( 101, 150 ) );
ck( 'and the total counts them all but a test school\'s', $list['open_total'], 59 );
ck( 'the decided ones hold every state, approved too, the last received first, twenty of them', $ids( $list['closed'] ), range( 245, 226 ) );
ck( 'and their total leaves a test school\'s out as well', $list['closed_total'], 44 );
ck( 'their list is closed until it is asked for', $list['closed_open'], false );
ck( 'the first page of three', array( $list['page']['page'], $list['page']['pages'], $list['page']['total'] ), array( 1, 3, 45 ) );

$GLOBALS['read']     = array();
$_GET                = array( 'wpcpm_applications_rows' => '20', 'wpcpm_applications_page' => '2' );
$list                = WPCPM_Application_Lists::read();
ck( 'twenty at a time: the second page, drawn open', array( $ids( $list['closed'] ), $list['closed_open'], $list['page']['page'], $list['page']['pages'] ), array( range( 225, 206 ), true, 2, 3 ) );
ck( 'and only what is drawn is read as a post', count( $GLOBALS['read'] ), 70 );

$html = WPCPM_Application_Lists::paging( $list, array( 'wpcpm_work_country' => 'Côte & co' ) );
ck( 'the paging names its list, the rows shown and every step, and lands on the list again', array(
	1 === preg_match( '#<nav class="wpcpm-ui-paging" aria-label="Decided applications, pages">#', $html ),
	false !== strpos( $html, '21 to 40 of 45' ),
	false !== strpos( $html, 'wpcpm_applications_page=3' ),
	substr_count( $html, '#wpcpm-applications-decided"' ) === substr_count( $html, ' href="' ),
), array( true, true, true, true ) );
ck( 'and keeps what the page is narrowed by, encoded', false !== strpos( $html, 'wpcpm_work_country=C%C3%B4te%20%26%20co' ), true );

preg_match_all( '# href="([^"]*)"#', $html, $steps );
ck( 'every step names its page, the first one and another number of rows too, so the list is still open there', count( array_filter( $steps[1], static function ( $href ) { return false === strpos( $href, 'wpcpm_applications_page=' ); } ) ), 0 );

$_GET = array( 'wpcpm_app_id' => '209' );
$list = WPCPM_Application_Lists::read();
ck( 'the rows a person chose last are kept, and an address that names a decided one shows its page, drawn open', array( in_array( 209, $ids( $list['closed'] ), true ), $list['page']['page'], $list['closed_open'] ), array( true, 2, true ) );
$_GET = array( 'wpcpm_app_id' => '157' );
$list = WPCPM_Application_Lists::read();
ck( 'one that names an open application past the fifty draws it after them', array( count( $list['open'] ), $ids( array_slice( $list['open'], -1 ) ), $list['closed_open'] ), array( 51, array( 157 ), false ) );
foreach ( array( '120' => 'one already drawn', '999' => 'one that is not an application', 'x' => 'a word' ) as $named => $what ) {
	$_GET = array( 'wpcpm_app_id' => (string) $named );
	$list = WPCPM_Application_Lists::read();
	ck( 'an address naming ' . $what . ' changes neither list', array( $ids( $list['open'] ), $list['page']['page'], $list['closed_open'] ), array( range( 101, 150 ), 1, false ) );
}

$_GET = array();
$GLOBALS['umeta'] = array();
$list = WPCPM_Application_Lists::read( static function ( $id ) { return 0 === $id % 10; } );
ck( 'a choice narrows both lists and both totals', array( $ids( $list['open'] ), $list['open_total'], $ids( $list['closed'] ), $list['closed_total'] ), array( array( 110, 120, 130, 140, 150, 160 ), 6, array( 240, 230, 220, 210 ), 4 ) );
ck( 'and a list no longer than the smallest page prints no paging', WPCPM_Application_Lists::paging( $list, array() ), '' );

$GLOBALS['states'] = array();
$list              = WPCPM_Application_Lists::read();
ck( 'with no application both lists are empty', array( $list['open'], $list['open_total'], $list['closed'], $list['closed_total'], $list['closed_open'] ), array( array(), 0, array(), 0, false ) );

// The sponsors' applications (1.123.143): 130 open ones, 1001 to 1130, and 45 decided ones, 1201 to 1245, beside sixty schools'.
foreach ( range( 101, 160 ) as $id ) { $GLOBALS['states'][ $id ] = 'new'; }
foreach ( range( 1001, 1130 ) as $id ) { $GLOBALS['sapps'][ $id ] = array( 'new', 'held', 'info' )[ $id % 3 ]; }
foreach ( range( 1201, 1245 ) as $id ) { $GLOBALS['sapps'][ $id ] = array( 'approved', 'rejected', 'spam' )[ $id % 3 ]; }
$GLOBALS['tests'] = array( 1001, 1245 );
$sponsors         = static function ( array $get = array() ) {
	$_GET             = $get;
	$GLOBALS['umeta'] = array();
	return WPCPM_Application_Lists::read( null, WPCPM_Sponsor_Application::class );
};

$list = $sponsors();
ck( 'the sponsors\' open ones: the oldest twenty of all, a test sponsor\'s counted as the card counts it', array( $ids( $list['open'] ), $list['open_total'], $list['closed_total'], $list['closed_open'] ), array( range( 1001, 1020 ), 130, 45, false ) );
ck( 'the decided ones hold every state, the last received first', $ids( $list['closed'] ), range( 1245, 1226 ) );
$html = WPCPM_Application_Lists::open_paging( $list, array( 'wpcpm_work_country' => 'Côte & co' ) );
ck( 'the open ones have pages of their own, which land on the card and keep what the page is narrowed by', array(
	1 === preg_match( '#<nav class="wpcpm-ui-paging" aria-label="Sponsor applications, pages">#', $html ),
	false !== strpos( $html, '1 to 20 of 130' ),
	false !== strpos( $html, 'wpcpm_sapps_open_page=7' ),
	false !== strpos( $html, 'wpcpm_work_country=C%C3%B4te%20%26%20co' ),
	substr_count( $html, '#wpcpm-sponsor-applications"' ) === substr_count( $html, ' href="' ),
), array( true, true, true, true, true ) );
$list = $sponsors( array( 'wpcpm_sapps_open_page' => '3' ) );
ck( 'the third page of the open ones, with the decided list as it was', array( $ids( $list['open'] ), $list['open_total'], $list['closed_open'] ), array( range( 1041, 1060 ), 130, false ) );
$list = $sponsors( array( 'wpcpm_sapp_id' => '1077' ) );
ck( 'an address that names an open one shows its page', array( in_array( 1077, $ids( $list['open'] ), true ), $list['open_page']['page'], $list['closed_open'] ), array( true, 4, false ) );
$list = $sponsors( array( 'wpcpm_sapp_id' => '1209', 'wpcpm_sapps_rows' => '20' ) );
ck( 'and one that names a decided one shows its page, drawn open', array( in_array( 1209, $ids( $list['closed'] ), true ), $list['page']['page'], $list['closed_open'], $list['open_page']['page'] ), array( true, 2, true, 1 ) );
$html = WPCPM_Application_Lists::paging( $list, array() );
ck( 'the decided ones\' pages are named as the sponsors\' and land on their own list', array(
	1 === preg_match( '#<nav class="wpcpm-ui-paging" aria-label="Decided sponsor applications, pages">#', $html ),
	false !== strpos( $html, 'wpcpm_sapps_page=3' ),
	substr_count( $html, '#wpcpm-sponsor-applications-decided"' ) === substr_count( $html, ' href="' ),
	false !== strpos( $html, 'wpcpm_applications' ),
), array( true, true, true, false ) );
$list = $sponsors( array( 'wpcpm_app_id' => '1209', 'wpcpm_applications_page' => '2' ) );
ck( 'an address about a school\'s application changes neither of the sponsors\' lists', array( $list['open_page']['page'], $list['page']['page'], $list['closed_open'] ), array( 1, 1, false ) );
$_GET   = array( 'wpcpm_sapp_id' => '157', 'wpcpm_sapps_page' => '2', 'wpcpm_sapps_open_page' => '2' );
$school = WPCPM_Application_Lists::read();
ck( 'nor one about a sponsor\'s the schools\', whose open ones still come without pages', array( $ids( $school['open'] ), $school['closed_open'], WPCPM_Application_Lists::open_paging( $school, array() ) ), array( range( 101, 150 ), false, '' ) );
$GLOBALS['sapps'] = array();
$list             = $sponsors();
ck( 'with no application both lists are empty, and there are no pages', array( $list['open'], $list['open_total'], $list['closed'], $list['closed_open'], WPCPM_Application_Lists::paging( $list, array() ) . WPCPM_Application_Lists::open_paging( $list, array() ) ), array( array(), 0, array(), false, '' ) );

echo $failures > 0 ? "\n$failures FAILURE(S)\n" : "\nALL PASS\n";
exit( $failures > 0 ? 1 : 0 );
