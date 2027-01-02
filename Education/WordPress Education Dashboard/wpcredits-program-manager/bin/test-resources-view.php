<?php
/**
 * Tools and resources on the Administrator Dashboard (1.123.149): the page as Administrators have it, and All links, where
 * they hide a built-in row, add rows of their own, change, move and remove them.
 *
 * - **All links is one table**: every built-in row that is there now and every added one, each with who sees it and whether
 *   it is shown. **Who** narrows it to one role.
 * - **Every press works without a script** and comes back to the list as it was narrowed.
 * - **A refused row says why at each field**, keeps what was typed, and saves nothing.
 * - **Only Administrators** read or change it, each form by a nonce of its own.
 *
 * The rows, their store, the lock, the forms' helpers and the shared parts are the plugin's own; the dashboard's addresses
 * and the classes that know the guides, the start pages and the updates are stand-ins.
 *
 * Run: php bin/test-resources-view.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/mentor-applications.php';
require_once __DIR__ . '/stubs/options-lock-wpdb.php';
require_once __DIR__ . '/stubs/plain-address.php';
require_once __DIR__ . '/stubs/join-slack.php';

function is_admin() { return false; }
$GLOBALS['escapes_as_core'] = true;
/** The page a press was made on, false for a request that names none. */
function wp_get_referer() { return $GLOBALS['came_from'] ?? 'https://example.test/administrator-dashboard/'; }
function remove_query_arg( $key, $url = '' ) { return rtrim( (string) preg_replace( '#(?<=[?&])' . preg_quote( $key, '#' ) . '=[^&]*&?#', '', $url ), '?&' ); }
function wp_referer_field( $echo = true ) { return '<input type="hidden" name="_wp_http_referer" value="/administrator-dashboard/" />'; }
function _x( $text, $context, $domain = null ) { return $text; }
function wp_register_style( ...$args ) { return true; }
function wp_enqueue_style( ...$args ) { return true; }
function wp_register_script( ...$args ) { return true; }
function wp_enqueue_script( ...$args ) { return true; }
function wp_style_is( ...$args ) { return true; }
function wp_script_is( ...$args ) { return true; }
function wp_nonce_ays( $action ) { wp_die( 'expired' ); }
function wp_check_invalid_utf8( $text, $strip = false ) { return mb_check_encoding( (string) $text, 'UTF-8' ) ? (string) $text : ''; }

class WPCPM_Mentors_Sync { public static function is_record_id( $value ) { return false; } }
/** The five guides, each with the program's channel, the mentors' with their own. */
class WPCPM_Handbook_Assistant {
	public static function guides() {
		$out = array();
		if ( ! empty( $GLOBALS['no_guides'] ) ) { return $out; }
		foreach ( array( 'student' => 'Student guide', 'mentor' => 'Mentor guide', 'institution' => 'Institution guide', 'sponsor' => 'Sponsor guide', 'administrator' => 'WordPress Credits handbook' ) as $role => $label ) {
			$out[ $role ] = array( 'label' => $label, 'url' => 'https://example.test/' . $role . '-guide/', 'slack' => 'mentor' === $role ? 'https://example.net/mentors' : 'https://example.net/program', 'chat' => 'mentor' === $role ? 'Ask in the mentors Slack channel' : 'Ask in the WordPress Credits Slack channel' );
		}
		return $out;
	}
}
/** The dashboard's addresses: with no page of its own, those of the page it is drawn on, which a press does not know. */
class WPCPM_Administrators_Dashboard {
	const VIEW_ARG        = 'wpcpm_view';
	const VIEW_TOOLS      = 'tools';
	const ARG_SPONSOR     = 'wpcpm_sponsor';
	const ARG_INSTITUTION = 'wpcpm_institution';
	public static function page_url() { return empty( $GLOBALS['no_page'] ) ? 'https://example.test/administrator-dashboard/' : ''; }
	public static function is_view( $view ) { return 'tools' === $view; }
	public static function view_url( $view ) {
		$page = '' !== self::page_url() ? self::page_url() : (string) ( $GLOBALS['drawn_on'] ?? '' );
		return '' === $page ? '' : wpcpm_test_view_address( $page . '?wpcpm_view=' . $view, (string) $view );
	}
	public static function show_arg( $view ) { return 'tools' === $view ? WPCPM_Resources_View::ARG_SHOW : ''; }
}

foreach ( array( 'lock', 'roles', 'request', 'flash', 'field-value', 'typed-text', 'form-errors', 'dates', 'icons', 'dashboards', 'ui', 'dashboard-frame', 'dashboard-card', 'list-state', 'return', 'resources-store', 'resources', 'tools-page', 'playground-page' ) as $file ) {
	require_once dirname( __DIR__ ) . '/includes/class-wpcpm-' . $file . '.php';
}
require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-resources-view.php';
require_once __DIR__ . '/stubs/list-helpers.php';

class_alias( 'WPCPM_Resources_View', 'View' );
class_alias( 'WPCPM_Resources_Store', 'Store' );

const HERE = 'https://example.test/administrator-dashboard/?wpcpm_view=tools';
const SHOW = 'wpcpm_resources_show';
const WHO  = 'wpcpm_resources_who';
const ROW  = 'wpcpm_row';

$fails = 0;
$total = 0;

/** One check. */
function ck( $what, $got, $want ) {
	global $fails, $total;
	++$total;
	if ( $got === $want ) { echo "ok   $what\n"; return; }
	++$fails;
	echo "FAIL $what\n       got  " . json_encode( $got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n       want " . json_encode( $want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
}
function has( $haystack, $needle ) { return false !== strpos( (string) $haystack, (string) $needle ); }
function plain( $html ) { return trim( (string) preg_replace( array( '/\s+/', '/ (?=[.,:])/' ), array( ' ', '' ), html_entity_decode( strip_tags( str_replace( array( '<wbr>', '<' ), array( '', ' <' ), (string) $html ) ), ENT_QUOTES ) ) ); }
/** The fields a form posts, as a browser names and fills them. */
function as_drawn( $html ) {
	$out = array();
	preg_match_all( '#<input type="hidden"[^>]*name="([^"]+)" value="([^"]*)"#', $html, $m, PREG_SET_ORDER );
	foreach ( $m as $one ) { $out[ html_entity_decode( $one[1], ENT_QUOTES ) ] = html_entity_decode( $one[2], ENT_QUOTES ); }
	return $out;
}
/** The world as it starts: an Administrator, a mentor, nothing hidden and nothing added. */
function here() {
	foreach ( array( 'posts', 'pmeta', 'umeta', 'users' ) as $empty ) { $GLOBALS[ $empty ] = array(); }
	$GLOBALS['opts']   = array( 'date_format' => 'F j, Y' );
	$GLOBALS['uid']    = 9;
	$GLOBALS['manage'] = array( 9 );
	an_account( 9, 'Example Ida', 'ida@example.test', array( 'administrator' ) );
	an_account( 22, 'Example Zoe', 'zoe@example.org', array( 'wpcpm_mentor' ) );
}
/** A row added as the store adds one; its name in the store. */
function added( $name, $group = 'guides', array $roles = array( 'student' ), $shown = true ) {
	$GLOBALS['uid'] = 9;
	Store::save( '', array( 'name' => $name, 'about' => 'What it is for.', 'url' => 'https://example.net/' . md5( $name ), 'group' => $group, 'roles' => $roles ) );
	$ids = array_keys( Store::rows() );
	$id  = (string) end( $ids );
	if ( ! $shown ) { Store::show( $id, false ); }
	return $id;
}
/** The view, as its address asks for it: what the last request took from the outcomes is not remembered. */
function page( array $get = array(), $uid = 9 ) {
	$GLOBALS['uid'] = (int) $uid;
	$_POST          = array();
	$_GET           = $get;
	$_REQUEST       = $get;
	$taken          = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) { $taken->setAccessible( true ); }
	$taken->setValue( null, array() );
	WPCPM_UI::enter( 'administrator' );
	ob_start();
	View::render( array( 'page_name' => '<h1>Administrator Dashboard</h1>', 'messages' => static function () { echo '<p>the page says</p>'; } ) );
	$html = (string) ob_get_clean();
	WPCPM_UI::leave();
	$_GET = array();
	return $html;
}
function all_rows( array $more = array() ) { return page( array( SHOW => 'all' ) + $more ); }
/** One request with fields as a browser posts them, by an account; where it went, or what stopped it. */
function sent( array $fields, $uid = 9, $yes = true ) {
	$GLOBALS['uid'] = (int) $uid;
	$_GET           = array();
	parse_str( http_build_query( $fields + ( $yes ? array( WPCPM_Request::CONFIRMED => WPCPM_Request::CONFIRMED_VALUE ) : array() ) ), $_POST );
	foreach ( $fields as $name => $value ) { if ( has( $name, '[' ) ) { parse_str( rawurlencode( $name ) . '=' . rawurlencode( $value ), $one ); unset( $_POST[ $name ] ); $_POST = array_replace_recursive( $_POST, $one ); } }
	$_REQUEST = $_POST;
	$action   = (string) ( $_POST['action'] ?? '' );
	$stop     = run( $GLOBALS['wpcpm_handlers'][ $action ] ?? static function () { wp_die( 'no handler' ); } )['stop'];
	$_POST    = array();
	return str_replace( 'redirect: ', 'redirect:', $stop );
}
/** The markup of the row that holds some words. */
function row_with( $html, $words ) {
	foreach ( explode( '<tr', (string) strstr( $html, '<tbody' ) ) as $piece ) {
		if ( has( plain( '<tr' . $piece ), $words ) ) { return (string) strstr( $piece . '</tr>', '</tr>', true ); }
	}
	return '';
}
/** What a press of a row's button posts. */
function press_of( $html, $row, $button ) {
	$piece = row_with( $html, $row );
	preg_match_all( '#<button type="submit"[^>]* name="([^"]*)" value="([^"]*)"[^>]*>(.*?)</button>#s', $piece, $m, PREG_SET_ORDER );
	foreach ( $m as $one ) { if ( 0 === strpos( plain( $one[3] ), $button . ' ' ) ) { return array( $one[1] => $one[2] ) + as_drawn( $piece ); } }
	return array( 'action' => 'no such button' );
}
/** The buttons of a row, by the word a reader sees. */
function buttons_of( $html, $row ) {
	preg_match_all( '#<button [^>]*>([^<]*)#', row_with( $html, $row ), $m );
	return $m[1];
}
/** The buttons in the head's own line, each its words, its address and whether it is a quiet one; nothing without the line. */
function actions_in( $html ) {
	$head = (string) strstr( (string) strstr( (string) $html, '<header class="wpcpm-head"' ), '</header>', true );
	preg_match_all( '#<a class="([^"]*)" href="([^"]*)"[^>]*>(.*?)</a>#s', (string) strstr( $head, '<div class="wpcpm-head__actions">' ), $m, PREG_SET_ORDER );
	return array_map( static function ( $one ) { return array( plain( $one[3] ), html_entity_decode( $one[2] ), in_array( 'wpcpm-btn--quiet', explode( ' ', $one[1] ), true ) ); }, $m );
}
/** The names in the table, in its order. */
function names( $html ) { return array_column( rows_in( $html ), 0 ); }
/** What the row's form posts with some of its fields typed anew. */
function form_of( $html, array $typed = array() ) {
	list( $fields ) = form_with( $html, 'Address' );
	return $typed + (array) $fields;
}
/** What a form holds: its boxes, its chosen group and its ticked roles. */
function held_in( $html ) {
	$out = array();
	preg_match_all( '#<input type="text"[^>]* name="(wpcpm_[a-z]+)"[^>]* value="([^"]*)"#', $html, $m, PREG_SET_ORDER );
	foreach ( $m as $one ) { $out[ $one[1] ] = html_entity_decode( $one[2], ENT_QUOTES ); }
	preg_match_all( '#<input type="(?:radio|checkbox)"[^>]* name="([^"]*)" value="([^"]*)" checked#', $html, $m, PREG_SET_ORDER );
	foreach ( $m as $one ) { $out[ $one[1] ][] = $one[2]; }
	return $out;
}
/** What a refused form says at the top, and at each field. */
function refused_in( $html ) {
	preg_match( '#<div class="wpcpm-errors.*?</div>#s', $html, $top );
	preg_match_all( '#<li>(.*?)</li>#s', $top[0] ?? '', $items );
	return array_map( 'plain', $items[1] );
}
/** The two pages: each its words, its address, and whether it is the one shown. */
function pages_in( $html ) {
	preg_match_all( '#<li><a href="([^"]*)"( aria-current="page")?>(.*?)</a></li>#s', (string) strstr( (string) strstr( $html, '<nav class="wpcpm-ui-pages"' ), '</nav>', true ), $m, PREG_SET_ORDER );
	return array_map( static function ( $one ) { return array( plain( $one[3] ), html_entity_decode( $one[1], ENT_QUOTES ), '' !== $one[2] ); }, $m );
}
/** A drawing kept for the layout harness (bin/ui/layout/dump.php). */
function kept( $name, $html ) { if ( function_exists( 'wpcpm_layout_keep' ) ) { wpcpm_layout_keep( 'Tools and resources: ' . $name, $html, 'administrator/tools' ); } }
/** The address that opens All links with some choices. */
function list_url( $more = '' ) { return HERE . '&' . SHOW . '=all' . $more; }

/** Every handler the class adds, by its action. */
$GLOBALS['wpcpm_handlers'] = array();
foreach ( array( View::ACTION_SAVE => 'handle_save', View::ACTION_CHANGE => 'handle_change', View::ACTION_REMOVE => 'handle_remove' ) as $action => $method ) {
	$GLOBALS['wpcpm_handlers'][ $action ] = array( 'WPCPM_Resources_View', $method );
}

echo "=== The page Administrators have ===\n";

here();
$own = page();
ck( 'the title and its sentence are the page\'s on every dashboard, then what the page has to say', array( title_in( $own ), ledes_in( $own ), has( $own, '<p>the page says</p>' ) ), array( 'Tools and resources', array( 'Pick a tool and start making something.' ), true ) );
ck( 'two pages under it, the Administrators\' own first', pages_in( $own ), array( array( 'For Administrators', HERE, true ), array( 'All links', list_url(), false ) ) );
ck( 'it holds an Administrator\'s rows, as WPCPM_Resources draws them', has( $own, WPCPM_Resources::page( 'administrator', $GLOBALS['users'][9], true, null, null, '', HERE ) ), true );
ck( 'and nothing to change', array( has( $own, '<form' ), has( $own, '<table' ) ), array( false, false ) );

echo "\n=== All links ===\n";

$list = all_rows();
ck( 'the same head, the other page', array( title_in( $list ), array_column( pages_in( $list ), 2 ) ), array( 'Tools and resources', array( false, true ) ) );
ck( 'one table: the name, the group, who sees it, its state, and what can be done', array( substr_count( $list, '<table' ), heads_in( $list ) ), array( 1, array( 'Name', 'Group', 'Who sees it', 'State', 'Action' ) ) );
ck( 'every built-in row that is there, by group', array_map( static function ( $row ) { return array_slice( $row, 0, 4 ); }, rows_in( $list ) ), array(
	array( 'Join the WordPress Slack Built in', 'Slack', 'Everybody', 'Shown' ),
	array( 'Ask in the WordPress Credits Slack channel Built in', 'Slack', 'Students, Institutions, Sponsors, Administrators', 'Shown' ),
	array( 'Ask in the mentors Slack channel Built in', 'Slack', 'Mentors', 'Shown' ),
	array( 'Student guide Built in', 'Guides and answers', 'Students', 'Shown' ),
	array( 'Frequently asked questions Built in', 'Guides and answers', 'Everybody', 'Shown' ),
	array( 'Mentor guide Built in', 'Guides and answers', 'Mentors', 'Shown' ),
	array( 'Institution guide Built in', 'Guides and answers', 'Institutions', 'Shown' ),
	array( 'Sponsor guide Built in', 'Guides and answers', 'Sponsors', 'Shown' ),
	array( 'WordPress Credits handbook Built in', 'Guides and answers', 'Administrators', 'Shown' ),
	array( 'WordPress Playground Built in', 'Tools', 'Everybody', 'Shown' ),
	array( 'Block Pattern Directory Built in', 'Tools', 'Everybody', 'Shown' ),
	array( 'WordPress Photo Directory Built in', 'Tools', 'Everybody', 'Shown' ),
	array( 'Openverse Built in', 'Tools', 'Everybody', 'Shown' ),
	array( 'Translate WordPress Built in', 'Tools', 'Everybody', 'Shown' ),
	array( 'Create Block Theme Built in', 'Tools', 'Everybody', 'Shown' ),
	array( 'Plugin Check Built in', 'Tools', 'Everybody', 'Shown' ),
) );
ck( 'a built-in row can be hidden, and nothing else', array( buttons_of( $list, 'Student guide' ), has( row_with( $list, 'Student guide' ), '<a ' ) ), array( array( 'Hide' ), false ) );
ck( 'the state is the plugin\'s own tag', array( has( row_with( $list, 'Student guide' ), WPCPM_UI::tag( 'Shown', 'green' ) ) ), array( true ) );
ck( 'over it Who, always in view, and Add a link', array( preg_match( '#<select [^>]*name="' . WHO . '"#', $list ), has( $list, 'href="' . esc_url( list_url( '&' . ROW . '=new' ) ) . '"' ) ), array( 1, true ) );
preg_match( '#<select [^>]*name="' . WHO . '".*?</select>#s', $list, $who );
ck( 'Who holds All and the five roles', plain( $who[0] ), 'All Students Mentors Institutions Sponsors Administrators' );
ck( 'how many links there are, and what can be done with one', array( has( plain( $list ), '16 links' ), has( plain( $list ), 'Press the name of a link you added to change or remove it. A link made for everybody is in every audience\'s list. Built-in links can be hidden, not changed or moved.' ) ), array( true, true ) );
ck( 'with nothing more than one page holds, no paging steps', has( $list, 'rel="next"' ), false );

$a = added( 'First example' );
$b = added( 'Second example', 'guides', array( 'student', 'mentor' ) );
$c = added( 'Third example', 'guides', array( 'mentor' ) );
$t = added( 'Example tool', 'tools', array( 'student', 'mentor', 'institution', 'sponsor', 'administrator' ), false );
$list = all_rows();
kept( 'All links', $list );
ck( 'an added row stands after the built-in ones of its group, in the order they were added', array_slice( names( $list ), 8 ), array( 'WordPress Credits handbook Built in', 'First example', 'Second example', 'Third example', 'WordPress Playground Built in', 'Block Pattern Directory Built in', 'WordPress Photo Directory Built in', 'Openverse Built in', 'Translate WordPress Built in', 'Create Block Theme Built in', 'Plugin Check Built in', 'Example tool' ) );
ck( 'a hidden one says so', array_slice( rows_in( $list )[19], 0, 4 ), array( 'Example tool', 'Tools', 'Everybody', 'Hidden' ) );
ck( 'its name opens its own page, with the way back to this list', has( row_with( $list, 'First example' ), 'href="' . esc_url( list_url( '&' . ROW . '=' . $a ) ) . '"' ), true );
ck( 'the first of a group goes down, the last up, one between both ways, and one alone nowhere', array( buttons_of( $list, 'First example' ), buttons_of( $list, 'Second example' ), buttons_of( $list, 'Third example' ), buttons_of( $list, 'Example tool' ) ), array( array( 'Move down', 'Hide' ), array( 'Move up', 'Move down', 'Hide' ), array( 'Move up', 'Hide' ), array( 'Show again' ) ) );
preg_match_all( '#<button [^>]*>\s*Show\s*(?:<span[^>]*>[^<]*</span>)?\s*</button>#', $list, $narrows );
ck( 'one button of the page is called Show, the one beside Who: the one that brings a hidden row back says Show again', array( count( $narrows[0] ), has( (string) strstr( $list, '<table' ), (string) ( $narrows[0][0] ?? '-' ) ), substr_count( $list, 'Show again' ) ), array( 1, false, 1 ) );
ck( 'and so does the hidden row\'s own page; a shown row\'s does not name it', array( has( plain( page( array( SHOW => 'all', ROW => $t ) ) ), 'The link stays hidden until you press "Show again" on the list.' ), has( page( array( SHOW => 'all', ROW => $a ) ), 'Show again' ) ), array( true, false ) );
ck( 'a screen reader hears which row a button is of', has( plain( row_with( $list, 'First example' ) ), 'Move down First example Hide First example' ), true );

echo "\n=== Who ===\n";

$mentors = all_rows( array( WHO => 'mentor' ) );
ck( 'it narrows the list to what one role has, the hidden rows too', names( $mentors ), array( 'Join the WordPress Slack Built in', 'Ask in the mentors Slack channel Built in', 'Frequently asked questions Built in', 'Mentor guide Built in', 'Second example', 'Third example', 'WordPress Playground Built in', 'Block Pattern Directory Built in', 'WordPress Photo Directory Built in', 'Openverse Built in', 'Translate WordPress Built in', 'Create Block Theme Built in', 'Plugin Check Built in', 'Example tool' ) );
ck( 'and says so, with the way to take it off', array( has( $mentors, 'wpcpm-ui-chosen' ), has( $mentors, 'aria-label="Remove Who: Mentors"' ), has( all_rows(), 'wpcpm-ui-chosen' ) ), array( true, true, false ) );
ck( 'Institutions has the links made for everybody too, as the line over the list says', array_intersect( array( 'Example tool', 'Frequently asked questions Built in', 'Second example' ), names( all_rows( array( WHO => 'institution' ) ) ) ), array( 'Example tool', 'Frequently asked questions Built in' ) );
ck( 'a role there is none of is everybody', names( all_rows( array( WHO => 'manager' ) ) ), names( all_rows() ) );
ck( 'the form that narrows opens the same page', wpcpm_test_search_fields( $mentors ), array( 'wpcpm_view' => 'tools', SHOW => 'all' ) );
ck( 'on a site with plain addresses too', wpcpm_test_on_plain_addresses( static function () { return wpcpm_test_search_fields( all_rows() ); } ), array( 'page_id' => '42', 'wpcpm_view' => 'tools', SHOW => 'all' ) );
ck( 'its pages, its names and Add a link keep the choice', array( has( $mentors, esc_url( list_url( '&' . WHO . '=mentor&' . ROW . '=' . $c ) ) ), has( $mentors, esc_url( list_url( '&' . WHO . '=mentor&' . ROW . '=new' ) ) ) ), array( true, true ) );

echo "\n=== Hide, show and move ===\n";

$went = sent( press_of( $mentors, 'Frequently asked questions', 'Hide' ) );
ck( 'a built-in row is hidden, and the press comes back to the list as it was narrowed', array( $went, Store::hidden() ), array( 'redirect:' . list_url( '&' . WHO . '=mentor' ), array( 'faq' ) ) );
$mentors = all_rows( array( WHO => 'mentor' ) );
ck( 'the page says so, once', array( told_in( $mentors ), told_in( all_rows() ) ), array( array( 'success: The link is hidden. Nobody sees it now.' ), array() ) );
ck( 'the row is still on the list, Hidden, and can be shown', array( array_slice( rows_in( $mentors )[2], 0, 4 ), buttons_of( $mentors, 'Frequently asked questions' ) ), array( array( 'Frequently asked questions Built in', 'Guides and answers', 'Everybody', 'Hidden' ), array( 'Show again' ) ) );
sent( press_of( $mentors, 'Frequently asked questions', 'Show again' ) );
ck( 'and is shown again', array( Store::hidden(), told_in( all_rows() ) ), array( array(), array( 'success: The link is shown again.' ) ) );
sent( press_of( all_rows(), 'Example tool', 'Show again' ) );
ck( 'an added row the same way', Store::rows()[ $t ]['shown'], true );

$went = sent( press_of( all_rows( array( WHO => 'mentor' ) ), 'Third example', 'Move up' ) );
ck( 'a row moves past the one that stands before it on the list as it is narrowed', array( $went, array_column( Store::rows(), 'name' ), told_in( all_rows() ) ), array( 'redirect:' . list_url( '&' . WHO . '=mentor' ), array( 'First example', 'Third example', 'Second example', 'Example tool' ), array( 'success: The link is moved.' ) ) );
sent( press_of( all_rows(), 'First example', 'Move down' ) );
ck( 'and down past the next', array_column( Store::rows(), 'name' ), array( 'Third example', 'First example', 'Second example', 'Example tool' ) );
$old = all_rows();
Store::remove( $a );
sent( press_of( $old, 'First example', 'Hide' ) );
ck( 'a press on a row that is gone says so and changes nothing', array( told_in( all_rows() ), array_column( Store::rows(), 'name' ) ), array( array( 'warning: That link is no longer on the list.' ), array( 'Third example', 'Second example', 'Example tool' ) ) );
sent( array( 'wpcpm_move' => 'before:faq' ) + press_of( all_rows(), 'Second example', 'Move up' ) );
ck( 'a row moves past an added row only', array( told_in( all_rows() ), array_column( Store::rows(), 'name' ) ), array( array( 'warning: That link is no longer on the list.' ), array( 'Third example', 'Second example', 'Example tool' ) ) );

echo "\n=== Add a link ===\n";

$new = page( array( SHOW => 'all', WHO => 'mentor', ROW => 'new' ) );
kept( 'For Administrators', page() );
kept( 'All links, narrowed', all_rows( array( WHO => 'mentor' ) ) );
kept( 'Add a link', $new );
ck( 'a page of its own: what it is, and in one sentence what does not belong here', array( title_in( $new ), ledes_in( $new ), pages_in( $new ) ), array( 'Add a link', array( 'Anybody who has the address can open it, so do not add a link that must stay private.' ), array() ) );
ck( 'the way back to the list as it was stands in the head\'s line of its own, as on a sponsor\'s page', actions_in( $new ), array( array( 'Back to All links', list_url( '&' . WHO . '=mentor' ), true ) ) );
ck( 'the list itself has none', actions_in( $list ), array() );
ck( 'the hint of the address says both kinds', has( plain( $new ), 'An https address, or a page of this site, such as /faq/.' ), true );
preg_match_all( '#<(?:label class="wpcpm-ui-field__label"[^>]*|legend[^>]*)>(.*?)</(?:label|legend)>#s', $new, $labels );
ck( 'its fields: the name, the sentence, the address, the group, who sees it', array_map( 'plain', $labels[1] ), array( 'Name Required', 'What it is for Required', 'Address Required', 'Group Required', 'Who sees it Required' ) );
ck( 'empty, no group chosen, no role ticked, and nothing to remove', array( held_in( $new ), has( $new, 'Remove' ) ), array( array( 'wpcpm_name' => '', 'wpcpm_about' => '', 'wpcpm_url' => '' ), false ) );
ck( 'beside the button it says when the link is there', array( has( plain( $new ), 'Add the link The link is on their page at once.' ), has( plain( page( array( SHOW => 'all', ROW => $b ) ) ), 'Save The link is on their page at once.' ) ), array( true, true ) );
ck( 'the boxes hold no more than a row does', array( preg_match( '#name="wpcpm_name"[^>]* maxlength="80"#', $new ), preg_match( '#name="wpcpm_about"[^>]* maxlength="160"#', $new ) ), array( 1, 1 ) );

$typed = array( 'wpcpm_name' => 'Design handbook', 'wpcpm_about' => 'How the Design team works.', 'wpcpm_url' => 'https://make.wordpress.org/design/handbook/', 'wpcpm_group' => 'guides', 'wpcpm_roles' => array( 'student', 'mentor' ) );
$went  = sent( form_of( $new, $typed ) );
$rows  = Store::rows();
ck( 'saved, it is the last of its group, shown to those chosen', array( $went, end( $rows ) ), array( 'redirect:' . list_url( '&' . WHO . '=mentor' ), array( 'name' => 'Design handbook', 'about' => 'How the Design team works.', 'url' => 'https://make.wordpress.org/design/handbook/', 'group' => 'guides', 'roles' => array( 'student', 'mentor' ), 'shown' => true ) ) );
ck( 'and the list says so, with who sees it', told_in( all_rows() ), array( 'success: The link is added, at the end of its group. Who sees it: Students, Mentors.' ) );
$d = (string) array_key_last( $rows );

$before = Store::rows();
$went   = sent( form_of( $new, array( 'wpcpm_name' => ' ', 'wpcpm_about' => str_repeat( 'a', 161 ), 'wpcpm_url' => 'http://example.net/' ) ) );
ck( 'a refused one comes back to its page, and nothing is saved', array( $went, Store::rows() === $before ), array( 'redirect:' . list_url( '&' . WHO . '=mentor&' . ROW . '=new' ), true ) );
$again = page( array( SHOW => 'all', WHO => 'mentor', ROW => 'new' ) );
ck( 'it says what to change, each a link to its field', array( refused_in( $again ), preg_match_all( '#<div class="wpcpm-errors.*?</div>#s', $again ), array_diff( array_map( static function ( $id ) { return substr( $id, 1 ); }, ( preg_match_all( '#<li><a href="(\#[^"]+)"#', (string) strstr( $again, '<div class="wpcpm-errors' ), $m ) ? $m[1] : array() ) ), ( preg_match_all( '# id="([^"]+)"#', $again, $m ) ? $m[1] : array() ) ) ), array(
	array(
		'Name: Give the link a name.',
		'What it is for: The sentence is longer than 160 characters. Shorten it.',
		'Address: The address starts with http. Only https addresses are taken here: check whether the page has one.',
		'Group: Choose the group the link stands in.',
		'Who sees it: Choose who sees the link.',
	),
	1,
	array(),
) );
kept( 'A refused link', $again );
ck( 'and keeps what was typed', array( held_in( $again )['wpcpm_url'], strlen( held_in( $again )['wpcpm_about'] ) ), array( 'http://example.net/', 161 ) );
ck( 'once: opened again it is empty', array( held_in( page( array( SHOW => 'all', ROW => 'new' ) ) )['wpcpm_url'], refused_in( page( array( SHOW => 'all', ROW => 'new' ) ) ) ), array( '', array() ) );

sent( form_of( $new, array( 'wpcpm_name' => 'Q&amp;A & more', 'wpcpm_about' => 'The &lt;code&gt; words.', 'wpcpm_url' => 'http://example.net/?a=1&amp;b=2' ) + $typed ) );
$again = held_in( page( array( SHOW => 'all', ROW => 'new' ) ) );
ck( 'an entity typed out comes back as it was typed', array( $again['wpcpm_name'], $again['wpcpm_about'], $again['wpcpm_url'] ), array( 'Q&amp;A & more', 'The &lt;code&gt; words.', 'http://example.net/?a=1&amp;b=2' ) );

$why = array();
foreach ( array( '', 'http://example.net/', 'example.net/page', 'https://name:secret@example.net/', 'https://example.test/wp-admin/', 'https://airtable.com/shr1', 'https://example.net/' . str_repeat( 'a', 2048 ) ) as $url ) {
	sent( form_of( $new, array( 'wpcpm_url' => $url ) + $typed ) );
	$why[] = refused_in( page( array( SHOW => 'all', ROW => 'new' ) ) );
}
ck( 'each refused address says why in a sentence of its own', $why, array(
	array( 'Address: Type the address the link leads to.' ),
	array( 'Address: The address starts with http. Only https addresses are taken here: check whether the page has one.' ),
	array( 'Address: That is not a web address. Type all of it, as https://example.org/page/, or its path, as /faq/, for a page of this site.' ),
	array( 'Address: The address holds a name or a password. Take it out, or link to a page everybody can open.' ),
	array( 'Address: That is a page of wp-admin or the sign-in page, which most people who see this list cannot use. Link to a page of the site.' ),
	array( 'Address: The program does not link to that service. Choose a page of this site, or another page everybody can open.' ),
	array( 'Address: The address is longer than 2,048 characters. Use a shorter one.' ),
) );
ck( 'and saves nothing', Store::rows() === $before, true );
sent( form_of( $new, array( 'wpcpm_name' => 'Kids <12 free> guide' ) + $typed ) );
ck( 'words the site would drop are said, not dropped', array( refused_in( page( array( SHOW => 'all', ROW => 'new' ) ) ), Store::rows() === $before ), array( array( 'Name: The site cannot keep all of this text: words after < or a code such as %20 would be lost. Write it another way.' ), true ) );
sent( form_of( $new, array( 'wpcpm_url' => '/faq/', 'wpcpm_name' => 'Questions "and" answers' ) + $typed ) );
ck( 'a page of this site can be typed as its path', array( array_column( Store::rows(), 'url', 'name' )['Questions "and" answers'] ), array( 'https://example.test/faq/' ) );

echo "\n=== Change a link ===\n";

$edit = page( array( SHOW => 'all', WHO => 'mentor', ROW => $d ) );
kept( 'One link', $edit );
ck( 'one link\'s page has the same line and the same way back', array( ledes_in( $edit ), actions_in( $edit ) ), array( ledes_in( $new ), actions_in( $new ) ) );
ck( 'its page holds what it is now', array( title_in( $edit ), held_in( $edit ) ), array( 'Design handbook', array( 'wpcpm_name' => 'Design handbook', 'wpcpm_about' => 'How the Design team works.', 'wpcpm_url' => 'https://make.wordpress.org/design/handbook/', 'wpcpm_group' => array( 'guides' ), 'wpcpm_roles[]' => array( 'student', 'mentor' ) ) ) );
$went = sent( form_of( $edit, array( 'wpcpm_name' => 'The Design handbook', 'wpcpm_roles' => array( 'sponsor' ) ) + $typed ) );
ck( 'saved, the list says so', array( $went, Store::rows()[ $d ]['name'], Store::rows()[ $d ]['roles'], told_in( all_rows() ) ), array( 'redirect:' . list_url( '&' . WHO . '=mentor' ), 'The Design handbook', array( 'sponsor' ), array( 'success: The link is saved. Who sees it: Sponsors.' ) ) );
sent( form_of( page( array( SHOW => 'all', ROW => $d ) ), array( 'wpcpm_name' => 'The Design handbook', 'wpcpm_roles' => WPCPM_Resources::ROLES ) + $typed ) );
ck( 'one for all five says Everybody, as the list does', told_in( all_rows() ), array( 'success: The link is saved. Who sees it: Everybody.' ) );
Store::show( $d, false );
sent( form_of( page( array( SHOW => 'all', ROW => $d ) ), array( 'wpcpm_name' => 'The Design handbook', 'wpcpm_roles' => array( 'sponsor' ) ) + $typed ) );
ck( 'a hidden one is saved and stays hidden, and nobody is named', array( told_in( all_rows() ), Store::rows()[ $d ]['shown'] ), array( array( 'success: The link is saved. It stays hidden.' ), false ) );
Store::show( $d, true );
$went = sent( form_of( $edit, array( 'wpcpm_name' => 'From an old page' ) + $typed ) );
$again = page( array( SHOW => 'all', ROW => $d ) );
ck( 'saved from a page opened before somebody else\'s save, it comes back with a word about it and what was typed, and theirs stays', array( $went, Store::rows()[ $d ]['name'], told_in( $again ), title_in( $again ), held_in( $again )['wpcpm_name'] ), array( 'redirect:' . list_url( '&' . WHO . '=mentor&' . ROW . '=' . $d ), 'The Design handbook', array( 'error: Another Administrator changed this link while you were editing it. The boxes hold what you typed: Save puts it in place of theirs.' ), 'The Design handbook', 'From an old page' ) );
sent( form_of( $again, array( 'wpcpm_name' => 'Mine after all' ) + $typed ) );
ck( 'and the next Save, which knows, is taken', Store::rows()[ $d ]['name'], 'Mine after all' );
ck( 'a row that is not there opens the list, which says so', array( title_in( page( array( SHOW => 'all', ROW => 'row-00000000' ) ) ), told_in( page( array( SHOW => 'all', ROW => 'row-00000000' ) ) ), told_in( page( array( SHOW => 'all', ROW => 'faq' ) ) ) ), array( 'Tools and resources', array( 'warning: That link is no longer on the list.' ), array( 'warning: That link is no longer on the list.' ) ) );

$GLOBALS['opts'][ Store::LOCK ] = (string) ( time() + 60 );
sent( form_of( $new, array( 'wpcpm_name' => 'While somebody saves' ) + $typed ) );
$again = page( array( SHOW => 'all', ROW => 'new' ) );
ck( 'while another save holds the lock: said, and what was typed is kept', array( told_in( $again ), held_in( $again )['wpcpm_name'] ), array( array( 'warning: Another Administrator is saving right now. Try again in a moment.' ), 'While somebody saves' ) );
unset( $GLOBALS['opts'][ Store::LOCK ] );
$GLOBALS['refuse_option'][ Store::OPTION ] = true;
sent( form_of( $new, $typed ) );
ck( 'a write the database refuses is said too', told_in( page( array( SHOW => 'all', ROW => 'new' ) ) ), array( 'error: The change was not saved. Try again.' ) );
unset( $GLOBALS['refuse_option'] );

echo "\n=== Remove ===\n";

$edit = page( array( SHOW => 'all', WHO => 'mentor', ROW => $d ) );
list( $remove, $drawn ) = form_with( $edit, 'Remove the link' );
ck( 'the button asks first, by the row\'s name', has( $drawn, 'data-wpcpm-confirm="Remove Mine after all? It goes from the page and from More resources for everybody who sees it."' ), true );
$asked = sent( $remove, 9, false );
ck( 'without the browser\'s question the site asks its own, and nothing is removed', array( has( $asked, 'Remove Mine after all? It goes from the page and from More resources for everybody who sees it.' ), isset( Store::rows()[ $d ] ) ), array( true, true ) );
$went = sent( $remove );
ck( 'answered, it is gone, and the list as it was narrowed says so', array( $went, isset( Store::rows()[ $d ] ), told_in( all_rows() ) ), array( 'redirect:' . list_url( '&' . WHO . '=mentor' ), false, array( 'success: The link is removed.' ) ) );
sent( $remove, 9, false );
ck( 'pressed again it says the row is gone, and asks nothing', told_in( all_rows() ), array( 'warning: That link is no longer on the list.' ) );

echo "\n=== More than one page ===\n";

here();
for ( $i = 1; $i <= 15; $i++ ) { added( sprintf( 'Example %02d', $i ), 'tools' ); }
$one = all_rows();
$two = all_rows( array( 'wpcpm_resources_page' => '2' ) );
ck( 'twenty rows a page', array( count( names( $one ) ), names( $two ) ), array( 20, array_map( static function ( $n ) { return sprintf( 'Example %02d', $n ); }, range( 5, 15 ) ) ) );
ck( 'a row at the top of a page still moves up', buttons_of( $two, 'Example 05' ), array( 'Move up', 'Move down', 'Hide' ) );
$went = sent( press_of( $two, 'Example 14', 'Hide' ) );
ck( 'and a press comes back to its page', $went, 'redirect:' . list_url( '&wpcpm_resources_page=2&wpcpm_resources_rows=20' ) );

echo "\n=== Administrators only ===\n";

$save   = form_of( page( array( SHOW => 'all', ROW => 'new' ) ), $typed );
$hide   = press_of( all_rows(), 'Example 01', 'Hide' );
$id     = (string) key( Store::rows() );
$remove = form_with( page( array( SHOW => 'all', ROW => $id ) ), 'Remove the link' )[0];
$stored = $GLOBALS['opts'][ Store::OPTION ];
ck( 'a mentor is drawn nothing', array( page( array(), 22 ), page( array( SHOW => 'all' ), 22 ), page( array( SHOW => 'all', ROW => $id ), 22 ) ), array( '', '', '' ) );
ck( 'and each press of theirs is refused, right nonce or not', array( sent( $save, 22 ), sent( $hide, 22 ), sent( $remove, 22 ), $GLOBALS['opts'][ Store::OPTION ] === $stored ), array( 'wp_die: You do not have permission to manage the program.', 'wp_die: You do not have permission to manage the program.', 'wp_die: You do not have permission to manage the program.', true ) );
ck( 'an Administrator\'s press with a wrong nonce saves nothing', array( has( sent( array( '_wpnonce' => 'x' ) + $save ), 'nonce refused' ), has( sent( array( '_wpnonce' => 'x' ) + $hide ), 'nonce refused' ), has( sent( array( '_wpnonce' => 'x' ) + $remove ), 'nonce refused' ), $GLOBALS['opts'][ Store::OPTION ] === $stored ), array( true, true, true, true ) );
$others = array_keys( Store::rows() )[1];
ck( 'a nonce is one row\'s and one press\'s: it opens no other', array( has( sent( array( ROW => $others ) + $hide ), 'nonce refused' ), has( sent( array( ROW => $others ) + $remove ), 'nonce refused' ), has( sent( array( ROW => $others ) + $save ), 'nonce refused' ), has( sent( array( 'action' => View::ACTION_REMOVE ) + $hide ), 'nonce refused' ), $GLOBALS['opts'][ Store::OPTION ] === $stored ), array( true, true, true, true, true ) );
$GLOBALS['no_page'] = true;
$GLOBALS['came_from'] = false;
ck( 'with no dashboard page, and from a request that names no page, a press ends in wp-admin, never nowhere', sent( $hide ), 'redirect:' . admin_url() );
unset( $GLOBALS['no_page'], $GLOBALS['came_from'] );

echo "\n=== While the dashboard has no page of its own ===\n";

/** A page of the view drawn on a page of the site that is not the dashboard's own. */
function elsewhere( array $get ) {
	$GLOBALS['drawn_on'] = 'https://example.test/staff/';
	$html                = page( $get );
	unset( $GLOBALS['drawn_on'] );
	return $html;
}
/** A press made there, from the page with these choices. */
function sent_from( array $get, array $fields, $yes = true ) {
	$GLOBALS['came_from'] = 'https://example.test/staff/?' . http_build_query( array( 'wpcpm_view' => 'tools' ) + $get );
	$went                 = sent( $fields, 9, $yes );
	unset( $GLOBALS['came_from'] );
	return $went;
}
here();
$GLOBALS['no_page'] = true;
$staff = 'https://example.test/staff/?wpcpm_view=tools&' . SHOW . '=all&' . WHO . '=mentor';
$at    = array( SHOW => 'all', WHO => 'mentor' );
$went  = sent_from( $at + array( ROW => 'new' ), form_of( elsewhere( $at + array( ROW => 'new' ) ), array( 'wpcpm_url' => 'http://example.net/' ) + $typed ) );
$again = elsewhere( $at + array( ROW => 'new' ) );
ck( 'a refused save goes back to the page it came from, with why and what was typed', array( $went, refused_in( $again ), held_in( $again )['wpcpm_name'] ), array( 'redirect:' . $staff . '&' . ROW . '=new', array( 'Address: The address starts with http. Only https addresses are taken here: check whether the page has one.' ), 'Design handbook' ) );
$went = sent_from( $at + array( ROW => 'new' ), form_of( $again, $typed ) );
ck( 'a save that is taken goes back to the list there, which says so', array( $went, told_in( elsewhere( $at ) ) ), array( 'redirect:' . $staff, array( 'success: The link is added, at the end of its group. Who sees it: Students, Mentors.' ) ) );
$went = sent_from( $at, press_of( elsewhere( $at ), 'Design handbook', 'Hide' ) );
ck( 'so does a press on the list', array( $went, told_in( elsewhere( $at ) ) ), array( 'redirect:' . $staff, array( 'success: The link is hidden. Nobody sees it now.' ) ) );
$d      = (string) key( Store::rows() );
$remove = form_with( elsewhere( $at + array( ROW => $d ) ), 'Remove the link' )[0];
$asked  = sent_from( $at + array( ROW => $d ), $remove, false );
$went   = sent_from( $at + array( ROW => $d ), $remove );
ck( 'and Remove the link: its question leads back to the link, its answer to the list', array( has( $asked, 'Remove Design handbook?' ), $went, told_in( elsewhere( $at ) ) ), array( true, 'redirect:' . $staff, array( 'success: The link is removed.' ) ) );
$x     = added( 'Example without an address', 'tools' );
$bare  = page( array( SHOW => 'all' ) );
$alone = page( array( SHOW => 'all', ROW => 'new' ) );
ck( 'where the page has no address either: no button and no link without one, and the list is still there', array( has( $bare, 'Add a link' ), has( $alone, 'Back to All links' ), has( $bare . $alone, 'href=""' ), pages_in( $bare ), in_array( 'Example without an address', names( $bare ), true ) ), array( false, false, false, array(), true ) );
unset( $GLOBALS['no_page'] );

echo "\n=== A site without guides or answers ===\n";

here();
$GLOBALS['no_guides'] = true;
$GLOBALS['no_faq']    = true;
added( 'For students alone', 'tools' );
$found = array();
foreach ( array( 'student', 'mentor', 'institution', 'sponsor', 'administrator' ) as $who ) { $found[ $who ] = count( names( all_rows( array( WHO => $who ) ) ) ); }
ck( 'every audience still has the tools the plugin knows, so no choice under Who leaves an empty list', $found, array( 'student' => 8, 'mentor' => 7, 'institution' => 7, 'sponsor' => 7, 'administrator' => 7 ) );
unset( $GLOBALS['no_guides'], $GLOBALS['no_faq'] );

echo "\n=== The store cannot be read ===\n";

here();
$GLOBALS['opts'][ Store::OPTION ] = 'broken';
ck( 'All links holds the built-in ones, each shown', array( count( rows_in( all_rows() ) ), array_unique( array_column( rows_in( all_rows() ), 3 ) ) ), array( 16, array( 'Shown' ) ) );
$x = added( 'We &lt;3 our team &gt;' );
$edit = page( array( SHOW => 'all', ROW => $x ) );
sent( form_of( $edit, array( 'wpcpm_group' => 'guides', 'wpcpm_roles' => array( 'student' ) ) + array_intersect_key( held_in( $edit ), array( 'wpcpm_name' => 1, 'wpcpm_about' => 1, 'wpcpm_url' => 1 ) ) ) );
ck( 'a name with signs the cleaner would take for a tag can be saved again as its page opens it', array( told_in( all_rows() ), refused_in( page( array( SHOW => 'all', ROW => $x ) ) ) ), array( array( 'success: The link is saved. Who sees it: Students.' ), array() ) );
$x = added( 'A <b>bold</b> & "quoted" name' );
ck( 'what was typed is escaped wherever it stands', array( has( all_rows(), '<b>' ), has( page( array( SHOW => 'all', ROW => $x ) ), '<b>' ), has( page( array( SHOW => 'all', ROW => $x ) ), 'value="A bold &amp; &quot;quoted&quot; name"' ) ), array( false, false, true ) );

// Names and sentences as long as they may be, without a space to break at: for the layout harness.
here();
$long = str_repeat( 'Donaudampfschiff', 5 );
Store::save( '', array( 'name' => $long, 'about' => $long . $long, 'url' => 'https://example.net/' . $long, 'group' => 'tools', 'roles' => array( 'administrator', 'student' ) ) );
$id = (string) key( Store::rows() );
ck( 'the longest name and sentence are taken whole', array( Store::rows()[ $id ]['name'], strlen( Store::rows()[ $id ]['about'] ) ), array( $long, 160 ) );
kept( 'For Administrators, the longest words', page() );
kept( 'All links, the longest words', all_rows() );
kept( 'One link, the longest words', page( array( SHOW => 'all', ROW => $id ) ) );

echo "\n=== The file ===\n";

$source = (string) file_get_contents( dirname( __DIR__ ) . '/includes/modules/class-wpcpm-resources-view.php' );
$plugin = (string) file_get_contents( dirname( __DIR__ ) . '/wpcredits-program-manager.php' );
$list   = (string) file_get_contents( __DIR__ . '/translators-pot.php' );
View::init();
ck( 'the plugin loads it and starts it, and its three handlers are registered', array( substr_count( $plugin, "'includes/modules/class-wpcpm-resources-view.php'" ), substr_count( $plugin, 'WPCPM_Resources_View::init();' ), array_map( static function ( $action ) { return isset( $GLOBALS['actions'][ 'admin_post_' . $action ] ) || has( json_encode( $GLOBALS['hooks'] ?? array() ), 'admin_post_' . $action ); }, array( View::ACTION_SAVE, View::ACTION_CHANGE, View::ACTION_REMOVE ) ) ), array( 1, 1, array( true, true, true ) ) );
ck( 'its words are for Administrators alone, so translators are not asked for them; the list everybody reads is on theirs', array( has( $list, 'class-wpcpm-resources-view.php' ), has( $list, "'includes/class-wpcpm-resources.php'" ) ), array( false, true ) );
preg_match_all( '/_(?:_|n|x)\( ?\'(?:[^\'\\\\]|\\\\.)*\'(?:, \'(?:[^\'\\\\]|\\\\.)*\')*/', $source, $said );
ck( 'the screens say link, never row', array( count( $said[0] ) > 40, preg_grep( '/\brows?\b/i', $said[0] ) ), array( true, array() ) );
ck( 'no em or en dash', preg_match( '/[\x{2013}\x{2014}]/u', $source ), 0 );

echo "\n" . ( $fails ? "$fails FAILED ($total checks)" : "ALL PASS ($total checks)" ) . "\n";
exit( $fails ? 1 : 0 );
