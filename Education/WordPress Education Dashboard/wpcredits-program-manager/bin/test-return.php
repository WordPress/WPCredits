<?php
/**
 * Where a decision goes back to.
 *
 * What this pins: a posted URL is never followed; only `dashboard` reaches the Administrator
 * Dashboard, and only while that page exists; an anchor outside the known list is dropped;
 * `field()` prints nothing for the wp-admin default, so a form the queue draws is unchanged.
 * The way from a wp-admin screen into the dashboard, "Open on the Administrator Dashboard", is
 * one printer here, beside the card ids it reads: to a card, or to one item of it, and nothing
 * for a card the dashboard does not have or while its page is missing.
 *
 * Run from the plugin root:  php bin/test-return.php
 */
if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function __( $s, $d = null ) { return $s; }
function esc_html__( $s, $d = null ) { return esc_html( __( $s, $d ) ); }
// Escaped the way an attribute is, so a check can see that the address went through it.
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function sanitize_html_class( $c ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_unslash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/' ); }
function is_multisite() { return false; }

// The flash, as a plain bag: the real one remembers what it took for the rest of a request.
class WPCPM_Flash {
	public static function set( $c, $v, $u = 0 ) { $GLOBALS['flash'][ $c ] = $v; }
	public static function take( $c, $u = 0 ) { $v = isset( $GLOBALS['flash'][ $c ] ) ? $GLOBALS['flash'][ $c ] : ''; unset( $GLOBALS['flash'][ $c ] ); return $v; }
}

class WPCPM_Administrators_Dashboard {
	public static function card_url( $card, $item = '' ) { require_once __DIR__ . '/stubs/card-url.php'; return wpcpm_test_card_url( self::page_url(), $card, $item ); }
	const VIEW_ARG = 'wpcpm_view';
	const ARG_INSTITUTION = 'wpcpm_institution';
	const ARG_SPONSOR = 'wpcpm_sponsor';
	public static function page_url() { return (string) $GLOBALS['admin_page']; }
	public static function is_view( $view ) { return in_array( (string) $view, $GLOBALS['views_drawn'], true ); }
	public static function view_url( $view = 'overview' ) { return self::page_url() . '?wpcpm_view=' . rawurlencode( (string) $view ); }
	public static function show_arg( $view ) { return array( 'institution-accounts' => 'wpcpm_accounts_show', 'sponsors' => 'wpcpm_sponsors_show' )[ $view ] ?? ''; }
}
class WPCPM_Mentors_Sync {
	public static function is_record_id( $v ) { return 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', (string) $v ); }
}
function add_query_arg( $a, $b, $c = null ) {
	$args = is_array( $a ) ? $a : array( $a => $b );
	$url  = is_array( $a ) ? $b : $c;
	foreach ( $args as $k => $v ) { $url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . $k . '=' . $v; }
	return $url;
}
class WPCPM_Sponsors_Index { public static function is_key( $v ) { return is_string( $v ) && 1 === preg_match( '/^(rec|spo)[A-Za-z0-9]{14}\z/', $v ); } }
$GLOBALS['views_drawn'] = array( 'talks', 'institution-accounts', 'sponsors' );

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-return.php';

$fail  = 0;
$total = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $total;
	$total++;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) { echo '       exp: ' . var_export( $expected, true ) . '  got: ' . var_export( $actual, true ) . "\n"; }
}
function printed( $where, $anchor = '', $item = 0 ) { ob_start(); WPCPM_Return::field( $where, $anchor, $item ); return (string) ob_get_clean(); }
function link_printed( $card, $item = '', $class = '', $context = null ) {
	if ( ! method_exists( 'WPCPM_Return', 'render_dashboard_link' ) ) {
		return '(no printer)';
	}
	ob_start();
	if ( null === $context ) {
		WPCPM_Return::render_dashboard_link( $card, $item, $class );
	} else {
		WPCPM_Return::render_dashboard_link( $card, $item, $class, $context );
	}
	return (string) ob_get_clean();
}

$default = 'https://example.test/wp-admin/admin.php?page=wpcpm-institutions';
$GLOBALS['admin_page'] = 'https://example.test/administrator-dashboard/';

$_POST = array();
ck( 'nothing posted is the default', WPCPM_Return::url( $default ), $default );
$_POST = array( 'wpcpm_return' => 'admin' );
ck( 'admin is the default', WPCPM_Return::url( $default ), $default );
$_POST = array( 'wpcpm_return' => 'https://evil.example/' );
ck( 'a URL is not a place', WPCPM_Return::url( $default ), $default );
$_POST = array( 'wpcpm_return' => 'dashboard' );
ck( 'dashboard is the Administrator Dashboard', WPCPM_Return::url( $default ), 'https://example.test/administrator-dashboard/' );
$_POST = array( 'wpcpm_return' => 'dashboard', 'wpcpm_return_to' => 'agreements' );
ck( 'a known anchor travels', WPCPM_Return::url( $default ), 'https://example.test/administrator-dashboard/#wpcpm-agreements' );
$_POST = array( 'wpcpm_return' => 'dashboard', 'wpcpm_return_to' => 'evil' );
ck( 'an unknown anchor is dropped', WPCPM_Return::url( $default ), 'https://example.test/administrator-dashboard/' );
// The Sponsor reports card's Draft now (1.115.0): a refusal lands back on the card it was pressed on.
$_POST = array( 'wpcpm_return' => 'dashboard', 'wpcpm_return_to' => 'sponsor-reports' );
ck( 'the Sponsor reports card\'s anchor travels, so a refused Draft now lands back on that card', WPCPM_Return::url( 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors#wpcpm-sponsor-reports' ), 'https://example.test/administrator-dashboard/#wpcpm-sponsor-reports' );
// The Events card's three decisions (1.117.0): each lands back on the card it was pressed on.
$_POST = array( 'wpcpm_return' => 'dashboard', 'wpcpm_return_to' => 'sponsor-events' );
ck( 'the Events card\'s anchor travels, so an approval, a return or a cancel lands back on that card', WPCPM_Return::url( 'https://example.test/' ), 'https://example.test/administrator-dashboard/#wpcpm-sponsor-events' );
// The outcome is printed inside the card the decision came from (SDB-02, 1.123.58).
$_POST = array( 'wpcpm_return' => 'dashboard', 'wpcpm_return_to' => 'reports' );
WPCPM_Return::url( $default );
ck( 'url() names the card for the outcome when it goes back to the dashboard with an anchor, and names none otherwise', WPCPM_Flash::take( WPCPM_Dashboard_Card::TARGET ), 'wpcpm-reports' );
$_POST = array( 'wpcpm_return' => 'dashboard' );
WPCPM_Return::url( $default );
$none = WPCPM_Flash::take( WPCPM_Dashboard_Card::TARGET );
$_POST = array( 'wpcpm_return' => 'dashboard', 'wpcpm_return_to' => 'evil' );
WPCPM_Return::url( $default );
$_POST = array( 'wpcpm_return' => 'admin', 'wpcpm_return_to' => 'reports' );
WPCPM_Return::url( $default );
ck( 'a dashboard return with no anchor, an unknown one, or a return to the handler\'s own screen names no card', array( $none, WPCPM_Flash::take( WPCPM_Dashboard_Card::TARGET ) ), array( '', '' ) );
// The item the press was made on travels beside its card (1.123.145), so its line is open when the page comes back.
ck( 'a form names its item beside its card: a number, on a card, on the dashboard alone', array(
	printed( 'dashboard', 'requests', 41 ),
	printed( 'dashboard', 'requests' ),
	printed( 'dashboard', 'evil', 41 ),
	printed( 'admin', 'requests', 41 ),
), array(
	'<input type="hidden" name="wpcpm_return" value="dashboard" /><input type="hidden" name="wpcpm_return_to" value="requests" /><input type="hidden" name="wpcpm_return_item" value="41" />',
	'<input type="hidden" name="wpcpm_return" value="dashboard" /><input type="hidden" name="wpcpm_return_to" value="requests" />',
	'<input type="hidden" name="wpcpm_return" value="dashboard" />',
	'',
) );
$item_of = static function ( array $posted ) use ( $default ) {
	unset( $GLOBALS['flash']['card-item'] );
	$_POST = array( 'wpcpm_return' => 'dashboard', 'wpcpm_return_to' => 'requests' ) + $posted;
	$url   = WPCPM_Return::url( $default );
	return array( $url, $GLOBALS['flash']['card-item'] ?? null );
};
ck( 'the press comes back to the card as before, and leaves the item for the page; what is no item leaves none', array( $item_of( array( 'wpcpm_return_item' => '41' ) ), $item_of( array() ), $item_of( array( 'wpcpm_return_item' => 'x' ) ), $item_of( array( 'wpcpm_return_item' => array( '41' ) ) ) ), array(
	array( 'https://example.test/administrator-dashboard/#wpcpm-requests', 41 ),
	array( 'https://example.test/administrator-dashboard/#wpcpm-requests', null ),
	array( 'https://example.test/administrator-dashboard/#wpcpm-requests', null ),
	array( 'https://example.test/administrator-dashboard/#wpcpm-requests', null ),
) );
WPCPM_Flash::take( WPCPM_Dashboard_Card::TARGET );
$GLOBALS['admin_page'] = '';
$_POST = array( 'wpcpm_return' => 'dashboard' );
ck( 'no page is the default', WPCPM_Return::url( $default ), $default );
$_POST = array();

// A press made on a view of its own comes back to that view, and to the one school it was made for (1.123.139).
$GLOBALS['admin_page'] = 'https://example.test/administrator-dashboard/';
$school = 'recEXAMPLE0000001';
$to     = static function ( array $posted ) use ( $default ) {
	$_POST = array( 'wpcpm_return' => 'dashboard' ) + $posted;
	return WPCPM_Return::url( $default );
};
ck( 'a view the dashboard draws is where the press goes back to',
	$to( array( 'wpcpm_return_view' => 'institution-accounts' ) ),
	'https://example.test/administrator-dashboard/?wpcpm_view=institution-accounts' );
ck( 'and with a school\'s record, that school\'s page in it, its case kept',
	$to( array( 'wpcpm_return_view' => 'institution-accounts', 'wpcpm_return_record' => $school ) ),
	'https://example.test/administrator-dashboard/?wpcpm_view=institution-accounts&wpcpm_institution=' . $school );
ck( 'a value that is no record names no school',
	$to( array( 'wpcpm_return_view' => 'institution-accounts', 'wpcpm_return_record' => 'https://evil.example/' ) ),
	'https://example.test/administrator-dashboard/?wpcpm_view=institution-accounts' );
ck( 'and with the list it was made on, that list; a view with one list alone, and a value that is no list, name none',
	array(
		$to( array( 'wpcpm_return_view' => 'institution-accounts', 'wpcpm_return_show' => 'locked' ) ),
		$to( array( 'wpcpm_return_view' => 'talks', 'wpcpm_return_show' => 'locked' ) ),
		$to( array( 'wpcpm_return_view' => 'institution-accounts', 'wpcpm_return_show' => '&/?' ) ),
	),
	array(
		'https://example.test/administrator-dashboard/?wpcpm_view=institution-accounts&wpcpm_accounts_show=locked',
		'https://example.test/administrator-dashboard/?wpcpm_view=talks',
		'https://example.test/administrator-dashboard/?wpcpm_view=institution-accounts',
	) );
ck( 'and what that list was narrowed to, sorted by and its page: the list\'s own arguments alone, one value each',
	array(
		$to( array( 'wpcpm_return_view' => 'institution-accounts', 'wpcpm_return_show' => 'locked', 'wpcpm_return_list' => array( 'wpcpm_accounts_country' => 'Côte & co', 'wpcpm_accounts_page' => '2', 'wpcpm_accounts_show' => 'x', 'wpcpm_accounts_find' => array( 'a' ), 'wpcpm_view' => 'sponsors', 'wpcpm_accounts_x"y' => '1', 'wpcpm_accounts_admin' => '' ) ) ),
		$to( array( 'wpcpm_return_view' => 'talks', 'wpcpm_return_list' => array( 'wpcpm_accounts_country' => 'Polska' ) ) ),
		$to( array( 'wpcpm_return_view' => 'institution-accounts', 'wpcpm_return_list' => 'wpcpm_accounts_page' ) ),
	),
	array(
		'https://example.test/administrator-dashboard/?wpcpm_view=institution-accounts&wpcpm_accounts_show=locked&wpcpm_accounts_country=C%C3%B4te%20%26%20co&wpcpm_accounts_page=2',
		'https://example.test/administrator-dashboard/?wpcpm_view=talks',
		'https://example.test/administrator-dashboard/?wpcpm_view=institution-accounts',
	) );
ck( 'a view the dashboard does not draw, and an address in its place, are the dashboard itself',
	array( $to( array( 'wpcpm_return_view' => 'nope' ) ), $to( array( 'wpcpm_return_view' => 'https://evil.example/' ) ) ),
	array( 'https://example.test/administrator-dashboard/', 'https://example.test/administrator-dashboard/' ) );
$_POST = array( 'wpcpm_return_view' => 'institution-accounts' );
ck( 'a view without the dashboard named is the handler\'s own screen', WPCPM_Return::url( $default ), $default );
WPCPM_Flash::take( WPCPM_Dashboard_Card::TARGET );
$to( array( 'wpcpm_return_view' => 'institution-accounts', 'wpcpm_return_to' => 'reports' ) );
ck( 'a press that goes back to a view names no card for its outcome', WPCPM_Flash::take( WPCPM_Dashboard_Card::TARGET ), '' );
$_POST = array();

function view_printed( $view, $record = '' ) { ob_start(); WPCPM_Return::view_field( $view, $record ); return (string) ob_get_clean(); }
ck( 'the fields of a view name the dashboard, the view and the school',
	view_printed( 'institution-accounts', $school ),
	'<input type="hidden" name="wpcpm_return" value="dashboard" /><input type="hidden" name="wpcpm_return_view" value="institution-accounts" /><input type="hidden" name="wpcpm_return_record" value="' . $school . '" />' );
ck( 'no school, or a value that is no record, prints no school',
	array( view_printed( 'talks' ), view_printed( 'talks', 'x' ) ),
	array_fill( 0, 2, '<input type="hidden" name="wpcpm_return" value="dashboard" /><input type="hidden" name="wpcpm_return_view" value="talks" />' ) );
ck( 'and a view the dashboard does not draw prints nothing', view_printed( 'nope', $school ), '' );
// The Sponsors view (1.123.143): a company is its key, whose shape a school's record can have too, so the view says which it is.
$minted = 'spoEXAMPLE0000001';
ck( 'a press on a company\'s page comes back to it, its capitals kept, whichever kind of key it has',
	array( $to( array( 'wpcpm_return_view' => 'sponsors', 'wpcpm_return_record' => $minted ) ), $to( array( 'wpcpm_return_view' => 'sponsors', 'wpcpm_return_record' => $school, 'wpcpm_return_show' => 'all' ) ), $to( array( 'wpcpm_return_view' => 'sponsors', 'wpcpm_return_record' => 'spo"><b' ) ) ),
	array( 'https://example.test/administrator-dashboard/?wpcpm_view=sponsors&wpcpm_sponsor=' . $minted, 'https://example.test/administrator-dashboard/?wpcpm_view=sponsors&wpcpm_sponsor=' . $school . '&wpcpm_sponsors_show=all', 'https://example.test/administrator-dashboard/?wpcpm_view=sponsors' ) );
ck( 'a company\'s key is no school\'s, and its field is printed on its own view alone',
	array( $to( array( 'wpcpm_return_view' => 'institution-accounts', 'wpcpm_return_record' => $minted ) ), false !== strpos( view_printed( 'sponsors', $minted ), 'value="' . $minted . '"' ), false !== strpos( view_printed( 'institution-accounts', $minted ), $minted ) ),
	array( 'https://example.test/administrator-dashboard/?wpcpm_view=institution-accounts', true, false ) );
ck( 'the list a press was made on is one more field', ( static function () { ob_start(); WPCPM_Return::view_field( 'institution-accounts', '', 'locked' ); return (string) ob_get_clean(); } )(),
	'<input type="hidden" name="wpcpm_return" value="dashboard" /><input type="hidden" name="wpcpm_return_view" value="institution-accounts" /><input type="hidden" name="wpcpm_return_show" value="locked" />' );
ck( 'and each choice made in that list, escaped; one not made is not printed', ( static function () { ob_start(); WPCPM_Return::view_field( 'institution-accounts', '', 'locked', array( 'wpcpm_accounts_country' => 'Côte "d', 'wpcpm_accounts_find' => '' ) ); return (string) strstr( (string) ob_get_clean(), '<input type="hidden" name="wpcpm_return_list' ); } )(),
	'<input type="hidden" name="wpcpm_return_list[wpcpm_accounts_country]" value="Côte &quot;d" />' );
$GLOBALS['admin_page'] = '';

ck( 'the field prints nothing for the wp-admin default', printed( 'admin' ), '' );
ck( 'and nothing for an empty target', printed( '' ), '' );
$html = printed( 'dashboard', 'requests' );
ck( 'and both inputs for the dashboard', false !== strpos( $html, 'name="wpcpm_return" value="dashboard"' ) && false !== strpos( $html, 'name="wpcpm_return_to" value="requests"' ), true );
ck( 'an unknown anchor is not printed', false !== strpos( printed( 'dashboard', 'evil' ), 'wpcpm_return_to' ), false );
ck( 'and the Sponsor reports card\'s is', false !== strpos( printed( 'dashboard', 'sponsor-reports' ), 'name="wpcpm_return_to" value="sponsor-reports"' ), true );
ck( 'and the Students waiting for a decision card\'s', false !== strpos( printed( 'dashboard', 'enrollments' ), 'name="wpcpm_return_to" value="enrollments"' ), true );
ck( 'and the Events card\'s', false !== strpos( printed( 'dashboard', 'sponsor-events' ), 'name="wpcpm_return_to" value="sponsor-events"' ), true );
ck( 'the anchors are the twenty-four cards and the strip, the Registrations to check card, the Interest from students card after the students waiting to graduate (1.123.140), the Mentor applications card after it (1.123.141) and the Students waiting for a decision card right after the requests from institutions, the Students waiting to graduate card right after it (1.123.93), the Sponsor reports card right after the terms ending, the Sponsor offers to review card right after the sponsor posts, the Events card right after it and the Mentor engagement card right after Programs running, the Mentor impact card right after it, and the Students gone quiet card last', WPCPM_Return::ANCHORS, array( 'attention', 'applications', 'agreements', 'reports', 'requests', 'registrations', 'enrollments', 'graduation', 'student-interests', 'mentor-applications', 'sponsor-applications', 'sponsor-posts', 'sponsor-offers-review', 'sponsor-events', 'sponsor-agreements', 'offers-low', 'duplicates', 'interests', 'sponsors', 'tiers-ending', 'sponsor-reports', 'programs', 'mentor-engagement', 'mentor-impact', 'health', 'quiet-students' ) );

// Read from the cards rather than from a copy of the list: each card's key, which its call to the
// shell names first and the page prints as its anchor, `wpcpm-<key>`, is one of these. Three of
// the twelve ids once were not - offers-low, interests and sponsors - so a decision posted from one
// of those cards would have come back to the top of the page with the anchor silently dropped by
// field() (deep check FADMN-6).
$ids = array();
foreach ( array_slice( explode( 'WPCPM_Dashboard_Card::open(', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-administrators-cards.php' ) ), 1 ) as $call ) {
	if ( preg_match( "/'key'\s*=>\s*'([a-z-]+)'/", $call, $key ) ) {
		$ids[] = $key[1];
	}
}
$ids = array_values( array_unique( $ids ) );
ck( 'and every card on the Administrator Dashboard uses one of them', array( count( $ids ) > 0, array_values( array_diff( $ids, WPCPM_Return::ANCHORS ) ) ), array( true, array() ) );

// One printer for every wp-admin screen that links into the dashboard: to the card at its id, the
// one `card_open()` gives it, or to one item of the card when the caller names the item's element
// id; nothing for a card the dashboard does not have, and nothing while the page is missing, which
// the caller says in its own place.
$GLOBALS['admin_page'] = 'https://example.test/administrator-dashboard/';
ck( 'the way to a card is one paragraph, Open on the Administrator Dashboard, to the page at the card\'s id',
	link_printed( 'sponsor-posts' ),
	'<p><a href="https://example.test/administrator-dashboard/#wpcpm-sponsor-posts">Open on the Administrator Dashboard</a></p>' );
ck( 'and the way to one item of the card is the same paragraph at the item\'s own id',
	link_printed( 'sponsor-posts', 'wpcpm-sponsor-post-905' ),
	'<p><a href="https://example.test/administrator-dashboard/#wpcpm-sponsor-post-905">Open on the Administrator Dashboard</a></p>' );
ck( 'nothing for a card the dashboard does not have, with an item or without',
	array( link_printed( 'evil' ), link_printed( 'evil', 'wpcpm-sponsor-post-905' ), link_printed( '' ) ),
	array( '', '', '' ) );
ck( 'the address is escaped where it is printed',
	false !== strpos( link_printed( 'sponsor-posts', 'x" onclick="y' ), 'href="https://example.test/administrator-dashboard/#x&quot; onclick=&quot;y"' ),
	true );
// A block that ends in a line of its own markup, as a review block does, names the paragraph's class.
ck( 'given a class, the paragraph carries it, and only a class name gets through',
	array(
		link_printed( 'agreements', 'wpcpm-review-12', 'wpcpm-review__open' ),
		link_printed( 'sponsor-posts', '', 'x" onclick="y' ),
		link_printed( 'sponsor-posts', '', '"' ),
	),
	array(
		'<p class="wpcpm-review__open"><a href="https://example.test/administrator-dashboard/#wpcpm-review-12">Open on the Administrator Dashboard</a></p>',
		'<p class="xonclicky"><a href="https://example.test/administrator-dashboard/#wpcpm-sponsor-posts">Open on the Administrator Dashboard</a></p>',
		'<p><a href="https://example.test/administrator-dashboard/#wpcpm-sponsor-posts">Open on the Administrator Dashboard</a></p>',
	) );
// Scan release 2 (SPA-19): a list repeats the link on every row, so its caller may name the row's item for a screen
// reader; with no name the link prints as before.
ck( 'given the item\'s name, the link carries it for a screen reader, escaped; given none, it prints as before',
	array(
		link_printed( 'sponsor-posts', 'wpcpm-sponsor-post-905', '', 'Ten <b>tips</b>' ),
		link_printed( 'sponsor-posts', 'wpcpm-sponsor-post-905', '', '' ),
		link_printed( 'sponsor-posts', 'wpcpm-sponsor-post-905', '', '  ' ),
	),
	array(
		'<p><a href="https://example.test/administrator-dashboard/#wpcpm-sponsor-post-905">Open on the Administrator Dashboard<span class="screen-reader-text"> Ten &lt;b&gt;tips&lt;/b&gt;</span></a></p>',
		'<p><a href="https://example.test/administrator-dashboard/#wpcpm-sponsor-post-905">Open on the Administrator Dashboard</a></p>',
		'<p><a href="https://example.test/administrator-dashboard/#wpcpm-sponsor-post-905">Open on the Administrator Dashboard</a></p>',
	) );
$GLOBALS['admin_page'] = '';
ck( 'and nothing at all while the page is missing, to a card or to an item',
	array( link_printed( 'sponsor-posts' ), link_printed( 'sponsor-posts', 'wpcpm-sponsor-post-905' ), link_printed( 'agreements', 'wpcpm-review-12', 'wpcpm-review__open' ) ),
	array( '', '', '' ) );

// The line is written once, here, so every screen and every block that links into the dashboard
// prints it through this method and none keeps a copy of its own.
$written = array();
foreach ( array_merge( glob( WPCPM_PLUGIN_DIR . 'includes/*.php' ), glob( WPCPM_PLUGIN_DIR . 'includes/*/*.php' ) ) as $file ) {
	$times = substr_count( (string) file_get_contents( $file ), "'Open on the Administrator Dashboard'" );
	if ( $times > 0 ) {
		$written[ basename( $file ) ] = $times;
	}
}
ck( 'and the line is written once in the plugin, in this method', $written, array( 'class-wpcpm-return.php' => 1 ) );

printf( "\n%s (%d checks)\n", $fail ? sprintf( '%d FAILED', $fail ) : 'ALL PASS', $total );
exit( $fail ? 1 : 0 );
