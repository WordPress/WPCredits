<?php
/**
 * What the Mentor Report Card and the Student Report Card draw alike in the frame (WPCPM_Report_Card_Frame), the
 * account menu's place for markup a page hands the frame, and the print rules of the two frames.
 *
 * - The badge's words, the page's name while the theme owns the page, the head, the figures, the two Overview
 *   groups, the choice state and the language picker's markup.
 * - `WPCPM_Dashboard_Frame::open()` with no `account` prints the account menu byte for byte as before; with one it
 *   holds that markup before Log out.
 * - The print block names only the two Report Card frames.
 * - Three drawings go to the layout harness, on the surfaces `mentor` and `student`.
 *
 * Run: php bin/test-report-card-frame.php
 *
 * @package WPCreditsProgramManager
 */

// phpcs:disable

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', 'test' );

$GLOBALS['support'] = array();
$GLOBALS['user']    = null;

function __( $s, $d = null ) { return $s; }
function esc_html__( $s, $d = null ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr__( $s, $d = null ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function number_format_i18n( $n ) { return number_format( (float) $n, 0, '.', ',' ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return (string) $s; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function get_theme_support( $f ) {
	if ( 'wpcpm-site-header' === $f ) { return ! empty( $GLOBALS['site_header'] ); }
	return 'wpcpm-dashboard-frame' === $f && array() !== $GLOBALS['support'] ? array( $GLOBALS['support'] ) : false;
}
function home_url( $p = '/' ) { return 'https://example.test' . $p; }
function wp_logout_url( $to = '' ) { return 'https://example.test/wp-login.php?action=logout'; }
function get_avatar( $id, $size = 96, $d = '', $alt = '', $args = array() ) { return '<img class="wpcpm-frame__avatar" alt="" src="https://example.test/avatar.png">'; }
function wp_get_current_user() { return $GLOBALS['user'] ?: new WP_User( 0 ); }
function get_user_meta( $id, $k = '', $single = false ) { return 'first_name' === $k ? 'Example' : ''; }
function wp_register_style( $h, $s = '', $d = array(), $v = false ) {}
function wp_register_script( $h, $s = '', $d = array(), $v = false, $f = false ) {}
function wp_enqueue_style( $h ) { $GLOBALS['queued'][] = 'style ' . $h; }
function wp_enqueue_script( $h ) { $GLOBALS['queued'][] = 'script ' . $h; }
function wp_style_is( $h, $l = 'enqueued' ) { return false; }
function wp_script_is( $h, $l = 'enqueued' ) { return false; }
function add_action( ...$a ) {}
function apply_filters( $hook, $value, ...$args ) { return $value; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_date( $f, $t = null, $z = null ) { $d = new DateTime( "@" . (int) $t ); if ( $z ) { $d->setTimezone( $z ); } return $d->format( $f ); }

class WP_User {
	public $ID;
	public $display_name = 'Example Person';
	public $admin        = false;
	public function __construct( $id = 0, $admin = false ) {
		$this->ID    = (int) $id;
		$this->admin = $admin;
	}
	public function exists() { return $this->ID > 0; }
}

/** The picker's stand-in: it prints nothing for an Administrator, as the real one does. */
class WPCPM_Language {
	public static function picker( $user = null, $modifier = '' ) {
		$user = null === $user ? wp_get_current_user() : $user;
		if ( $user instanceof WP_User && ! $user->admin ) {
			echo "\n" . '<details class="wpcpm-language' . ( '' !== $modifier ? ' ' . $modifier : '' ) . '"><summary>English</summary></details>' . "\n";
		}
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-report-card-frame.php';

/** The sentence's stand-in: whose clock it was asked for. The sentence itself is checked in test-calendar-pieces.php. */
class WPCPM_Mentor_Availability {
	public static function zone_sentence( $id, $whose = 'own' ) { return 'Times of ' . (int) $id . ', for ' . $whose . '.'; }
}

$checks = 0;
$fail   = 0;
function ck( $label, $actual, $expected = true ) {
	global $checks, $fail;
	++$checks;
	if ( $actual === $expected ) {
		echo "ok   $label\n";
		return;
	}
	++$fail;
	echo "FAIL $label\n       exp: " . var_export( $expected, true ) . "\n       got: " . var_export( $actual, true ) . "\n";
}
function has( $html, $needle ) { return false !== strpos( (string) $html, $needle ); }
function keep( $name, $html, $surface ) {
	if ( function_exists( 'wpcpm_layout_keep' ) ) {
		wpcpm_layout_keep( $name, $html, $surface );
	}
}

$F = 'WPCPM_Report_Card_Frame';

echo "--- the badge\n";
ck( 'no badge for nothing', $F::badge( 0 ), '' );
ck( 'no badge for less', $F::badge( -2 ), '' );
ck( 'one waits', $F::badge( 1 ), '1 pending' );
ck( 'three wait', $F::badge( 3 ), '3 pending' );
ck( 'a thousand are written as the site writes numbers', $F::badge( 1200 ), '1,200 pending' );

echo "--- the page's name\n";
$GLOBALS['support'] = array( 'mentor' );
ck( 'the page name when the theme owns the page', $F::page_name( 'mentor', 'Mentor Report Card' ), '<h1 class="wpcpm-head__eyebrow">Mentor Report Card</h1>' );
ck( 'no page name otherwise', $F::page_name( 'student', 'Student Report Card' ), '' );
ck( 'the title is escaped', $F::page_name( 'mentor', 'A & B' ), '<h1 class="wpcpm-head__eyebrow">A &amp; B</h1>' );

echo "--- the groups\n";
$empty = $F::groups( 'mentor', array() );
ck( 'nothing waits', has( $empty, '<p class="wpcpm-overview__quiet">Nothing waits for you.</p>' ), true );
ck( 'no Good to know with nothing in it', has( $empty, 'Good to know' ), false );
ck( 'the waiting section names its heading', has( $empty, '<section class="wpcpm-report-card__waiting" aria-labelledby="wpcpm-mentor-overview-waiting"><h2 class="wpcpm-ui-h" id="wpcpm-mentor-overview-waiting">Waiting for you</h2>' ), true );

$item = function ( $key, $kind, $tag, array $over = array() ) {
	return array_merge(
		array(
			'key'    => $key,
			'href'   => 'https://example.test/' . $key,
			'title'  => 'Title ' . $key,
			'why'    => 'Why ' . $key,
			'action' => 'Act ' . $key,
			'kind'   => $kind,
			'tag'    => $tag,
			'count'  => 1,
			'markup' => '',
		),
		$over
	);
};

$mixed = $F::groups(
	'student',
	array(
		$item( 'plain1', $F::KIND_NEUTRAL, '' ),
		$item( 'news1', $F::KIND_NEWS, 'New' ),
		$item( 'wait1', $F::KIND_WAITS, 'Waits' ),
		$item( 'tagged1', $F::KIND_NEUTRAL, 'With the mentor' ),
		$item( 'plain2', $F::KIND_NEUTRAL, '' ),
		$item( 'news2', $F::KIND_NEWS, 'New' ),
		$item( 'tagged2', $F::KIND_NEUTRAL, 'With the mentor' ),
	)
);
$at = function ( $key ) use ( $mixed ) { return strpos( $mixed, 'Title ' . $key . '<' ) !== false ? strpos( $mixed, 'Title ' . $key . '<' ) : strpos( $mixed, 'Title ' . $key ); };
ck( 'Good to know goes tagged neutral, news, then untagged neutral, each in the order given, whatever the input order', array_keys( array_filter( array( 'tagged1' => $at( 'tagged1' ), 'tagged2' => $at( 'tagged2' ), 'news1' => $at( 'news1' ), 'news2' => $at( 'news2' ), 'plain1' => $at( 'plain1' ), 'plain2' => $at( 'plain2' ) ) ) ) === array( 'tagged1', 'tagged2', 'news1', 'news2', 'plain1', 'plain2' ) && $at( 'tagged1' ) < $at( 'tagged2' ) && $at( 'tagged2' ) < $at( 'news1' ) && $at( 'news1' ) < $at( 'news2' ) && $at( 'news2' ) < $at( 'plain1' ) && $at( 'plain1' ) < $at( 'plain2' ), true );
ck( 'the waits row sits under Waiting for you, before Good to know', $at( 'wait1' ) > strpos( $mixed, 'Waiting for you' ) && $at( 'wait1' ) < strpos( $mixed, 'Good to know' ), true );
ck( 'the known section names its heading by the frame page', has( $mixed, '<section class="wpcpm-report-card__known" aria-labelledby="wpcpm-student-overview-known">' ), true );
ck( 'no quiet line when a row waits', has( $mixed, 'Nothing waits for you.' ), false );
ck( 'a waits row carries the tag Waits with the red tone', has( $F::groups( 'mentor', array( $item( 'w', $F::KIND_WAITS, 'Waits' ) ) ), 'wpcpm-status--red' ) && has( $F::groups( 'mentor', array( $item( 'w', $F::KIND_WAITS, 'Waits' ) ) ), 'Waits' ), true );
$neutral = $F::groups( 'mentor', array( $item( 'n', $F::KIND_NEUTRAL, 'With the mentor' ) ) );
ck( 'a neutral row carries its tag and no red', has( $neutral, 'With the mentor' ) && ! has( $neutral, 'wpcpm-status--red' ), true );
$untagged = $F::groups( 'mentor', array( $item( 'u', $F::KIND_NEUTRAL, '' ) ) );
ck( 'a row with no tag prints no tag', has( $untagged, 'wpcpm-status' ), false );
ck( 'a row says why and has its button to its address', has( $untagged, 'Why u' ) && has( $untagged, '<a class="wpcpm-btn wpcpm-btn--secondary" href="https://example.test/u">Act u</a>' ), true );
$marked = $F::groups( 'mentor', array( $item( 'm', $F::KIND_WAITS, 'Waits', array( 'markup' => '<form class="x"><button>Press</button></form>' ) ) ) );
ck( 'a row with markup prints the markup and no button', has( $marked, '<form class="x"><button>Press</button></form>' ) && ! has( $marked, 'wpcpm-btn' ), true );
$bare = $F::groups( 'mentor', array( $item( 'b', $F::KIND_WAITS, 'Waits', array( 'href' => '', 'action' => '' ) ) ) );
ck( 'a row with no address and no markup has no action', has( $bare, 'wpcpm-ui-list__act' ), false );
$long = $F::groups( 'mentor', array( $item( 'l', $F::KIND_NEUTRAL, '', array( 'title' => 'Examplementorwithaveryveryverylongnamexy' ) ) ) );
ck( 'a 40-character name prints through breakable()', has( $long, WPCPM_UI::breakable( 'Examplementorwithaveryveryverylongnamexy' ) ) && WPCPM_UI::breakable( 'Examplementorwithaveryveryverylongnamexy' ) !== 'Examplementorwithaveryveryverylongnamexy', true );
$led = $F::groups( 'mentor', array(), array( 'waiting' => '<p class="lead-w">Said</p>', 'known' => '<p class="lead-k">Known</p>' ) );
ck( 'a lead stands in for the quiet line and opens Good to know', has( $led, '<p class="lead-w">Said</p>' ) && has( $led, '<p class="lead-k">Known</p>' ) && ! has( $led, 'Nothing waits for you.' ) && has( $led, 'Good to know' ), true );
ck( 'a lead with no row prints no list', has( $led, 'wpcpm-ui-list' ), false );
ck( 'an item that is not a list is skipped', $F::groups( 'mentor', array( 'x', 7, $item( 'w', $F::KIND_WAITS, 'Waits' ) ) ), $F::groups( 'mentor', array( $item( 'w', $F::KIND_WAITS, 'Waits' ) ) ) );
ck( 'the lead comes before the rows', strpos( $F::groups( 'mentor', array( $item( 'w', $F::KIND_WAITS, 'Waits' ) ), array( 'waiting' => '<p class="lead-w">Said</p>' ) ), 'lead-w' ) < strpos( $F::groups( 'mentor', array( $item( 'w', $F::KIND_WAITS, 'Waits' ) ), array( 'waiting' => '<p class="lead-w">Said</p>' ) ), '<ul' ), true );

echo "--- a call names its month and its clock (Find it faster, 1 January 2027)\n";
$utc = new DateTimeZone( 'UTC' );
ck( 'the tile names the month under the day when it is asked to, and not before', array( $F::date_tile( 1801040400, $utc, true ), $F::date_tile( 1801040400, $utc ) ), array(
	'<time class="wpcpm-date-tile" datetime="2027-01-27"><span class="wpcpm-date-tile__day">Wed</span><span class="wpcpm-date-tile__num">27</span><span class="wpcpm-date-tile__day">Jan</span></time>',
	'<time class="wpcpm-date-tile" datetime="2027-01-27"><span class="wpcpm-date-tile__day">Wed</span><span class="wpcpm-date-tile__num">27</span></time>',
) );
$clock = static function ( $key ) use ( $F, $item ) { return $F::times_line( array( $item( 'hours', $F::KIND_NEUTRAL, '' ), $item( $key, $F::KIND_NEUTRAL, '' ) ), 7, 'own' ); };
ck( 'a row for a call, a session, a session to join or an event brings the line that names the clock', array( $clock( 'next-call' ), $clock( 'call-12' ), $clock( 'session-3' ), $clock( 'join-4' ), $clock( 'event-5' ) ), array_fill( 0, 5, '<p class="wpcpm-ui-intro">Times of 7, for own.</p>' ) );
ck( 'a row that gives no time brings none, whatever its key starts with', array( $clock( 'calls' ), $clock( 'call-recEXAMPLE00000001' ), $clock( 'events' ), $F::times_line( array(), 7, 'own' ) ), array( '', '', '', '' ) );

echo "--- the head\n";
$head = $F::head(
	array(
		'frame_page' => 'mentor',
		'page_title' => 'Mentor Report Card',
		'title_html' => WPCPM_UI::breakable( 'Examplementorwithaveryveryverylongnamexy' ),
		'lede'       => 'One sentence.',
		'facts'      => array( 'Three students currently assigned.', 'Last updated 2 hours ago.' ),
		'actions'    => array( '<a class="wpcpm-btn" href="#add">Add a note</a>' ),
		'media'      => '<img class="wpcpm-head__avatar" alt="" src="https://example.test/a.png" width="80" height="80">',
	)
);
ck( 'a head with media carries wpcpm-head--logo', has( $head, '<header class="wpcpm-head wpcpm-head--logo"><img' ), true );
ck( 'the head holds the page name, the title, the lede, the facts and the actions in their order', strpos( $head, 'wpcpm-head__eyebrow' ) < strpos( $head, 'wpcpm-head__title' ) && strpos( $head, 'wpcpm-head__title' ) < strpos( $head, 'wpcpm-head__lede' ) && strpos( $head, 'wpcpm-head__lede' ) < strpos( $head, 'wpcpm-head__facts' ) && strpos( $head, 'wpcpm-head__facts' ) < strpos( $head, 'wpcpm-head__actions' ), true );
ck( 'the actions sit in their wrapper', has( $head, '<div class="wpcpm-head__actions"><a class="wpcpm-btn" href="#add">Add a note</a></div></div></header>' ), true );
ck( 'the facts print through facts_line()', has( $head, WPCPM_UI::facts_line( array( 'Three students currently assigned.', 'Last updated 2 hours ago.' ), 'wpcpm-head__facts' ) ), true );
$plain_head = $F::head( array( 'frame_page' => 'student', 'page_title' => 'Student Report Card', 'title_html' => 'Example Student', 'lede' => '' ) );
ck( 'a head with no media has no logo class', has( $plain_head, '<header class="wpcpm-head"><div class="wpcpm-head__copy">' ), true );
ck( 'with an empty lede there is no wpcpm-head__lede', has( $plain_head, 'wpcpm-head__lede' ), false );
ck( 'with no facts and no actions there is neither', has( $plain_head, 'wpcpm-head__facts' ) || has( $plain_head, 'wpcpm-head__actions' ), false );
ck( 'the H1 is not printed when the theme does not own the page', has( $plain_head, '<h1' ), false );
$spaced = $F::head( array( 'frame_page' => 'student', 'page_title' => 'Student Report Card', 'title_html' => 'Example Student', 'facts' => array( 'Track one.', '  ' ) ) );
ck( 'a fact of spaces alone prints nothing', $spaced, $F::head( array( 'frame_page' => 'student', 'page_title' => 'Student Report Card', 'title_html' => 'Example Student', 'facts' => array( 'Track one.' ) ) ) );
ck( 'and facts of spaces alone print no facts line', has( $F::head( array( 'frame_page' => 'student', 'page_title' => 'Student Report Card', 'title_html' => 'Example Student', 'facts' => array( ' ', '' ) ) ), 'wpcpm-head__facts' ), false );

echo "--- the figures\n";
$fig = $F::figures( array( array( 'value' => 3, 'label' => 'need a call' ), array( 'value' => 12, 'label' => 'are doing well' ) ), 'Students by what they need' );
ck( 'the figures band', $fig, '<section class="wpcpm-figures wpcpm-figures--2" aria-label="Students by what they need"><div class="wpcpm-figure"><p class="wpcpm-figure__value">3</p><p class="wpcpm-figure__label">need a call</p></div><div class="wpcpm-figure"><p class="wpcpm-figure__value">12</p><p class="wpcpm-figure__label">are doing well</p></div></section>' );
ck( 'no figure, no band', $F::figures( array(), 'x' ), '' );
// Mentor impact's Figures (1.123.145): a figure under a title of its own, with what else is counted of the same people
// under it, a line each; a line whose list the site has links to it, and one with no words is none.
// 1.123.145: two figures stand side by side on a phone too, 16px each side of the line between them; more of them, and
// figures with a title and lines of their own, stand under each other as before.
$fig_css    = (string) preg_replace( array( '~/\*.*?\*/~s', '~\s+~' ), array( '', ' ' ), (string) file_get_contents( __DIR__ . '/../assets/css/dashboard-frame.css' ) );
$fig_narrow = 1 === preg_match( '~@container wpcpm-main \( max-width: 760px \) \{ (?:[^{}]*\{[^{}]*\} )*?[^{}]*\.wpcpm-figures--5 \{.*?\} \}~', $fig_css, $fig_m ) ? $fig_m[0] : '';
ck( 'on a phone two figures stand side by side, any other number under each other', array(
	str_contains( $fig_narrow, '.wpcpm-figures, .wpcpm-figures--2.wpcpm-figures--parts, .wpcpm-figures--3, .wpcpm-figures--5 { grid-template-columns: minmax( 0, 1fr ); }' ),
	str_contains( $fig_narrow, '.wpcpm-figures--2 { grid-template-columns: repeat( 2, minmax( 0, 1fr ) ); }' ),
	str_contains( $fig_narrow, '.wpcpm-figures--2:not( .wpcpm-figures--parts ) > .wpcpm-figure:first-child { padding-inline-end: 16px; }' ),
	str_contains( $fig_narrow, '.wpcpm-figures--2:not( .wpcpm-figures--parts ) > .wpcpm-figure + .wpcpm-figure { padding-inline-start: 16px; }' ),
), array( true, true, true, true ) );
ck( 'a figure with a title and lines under it', $F::figures( array( array( 'title' => 'Mentors & more', 'value' => 2, 'of' => 4, 'label' => 'have students now', 'rows' => array( array( 'label' => 'Without a <b>student', 'value' => 1234, 'href' => 'https://example.org/?a=1' ), array( 'label' => 'On a typical list', 'value' => '4.5' ), array( 'label' => ' ', 'value' => 3 ), 'x' ) ) ), 'Mentor impact' ), '<section class="wpcpm-figures wpcpm-figures--1 wpcpm-figures--parts" aria-label="Mentor impact"><div class="wpcpm-figure"><h3 class="wpcpm-ui-h">Mentors &amp; more</h3><p class="wpcpm-figure__value">2<small> / 4</small></p><p class="wpcpm-figure__label">have students now</p><p class="wpcpm-figure__bar" aria-hidden="true"><span style="width: 50%"></span></p><dl class="wpcpm-figure__rows"><div><dt><a href="https://example.org/?a=1">Without a &lt;b&gt;student</a></dt><dd>1,234</dd></div><div><dt>On a typical list</dt><dd>4.5</dd></div></dl></div></section>' );
$warned = false;
set_error_handler( function () use ( &$warned ) { $warned = true; return true; } );
$odd_figures = $F::figures( array( 'x', array( 'label' => 'need a call' ) ), 'Students by what they need' );
restore_error_handler();
ck( 'a figure with no value is read without a warning', $warned, false );
ck( 'a figure that is not a list is skipped, and one with no value counts 0', $odd_figures, '<section class="wpcpm-figures wpcpm-figures--1" aria-label="Students by what they need"><div class="wpcpm-figure"><p class="wpcpm-figure__value">0</p><p class="wpcpm-figure__label">need a call</p></div></section>' );
ck( 'a list of figures none of which is a list has no band', $F::figures( array( 'x', 3 ), 'x' ), '' );

echo "--- the choice state\n";
$choice = $F::choice( 'mentor', 'Mentor Report Card', 'Choose a mentor', 'Pick the mentor whose page you want to see.', '<form class="wpcpm-ui-viewing"><select></select></form>' );
ck( 'the choice holds one title and the switcher', substr_count( $choice, 'wpcpm-head__title' ) . '|' . ( has( $choice, '<div class="wpcpm-report-card__choice"><form class="wpcpm-ui-viewing"><select></select></form></div>' ) ? 'switcher' : 'none' ), '1|switcher' );
ck( 'and the title and the lede', has( $choice, '<h2 class="wpcpm-head__title">Choose a mentor</h2>' ) && has( $choice, '<p class="wpcpm-head__lede">Pick the mentor whose page you want to see.</p>' ), true );

echo "--- the frame's top bar\n";
$GLOBALS['support'] = array( 'mentor' );
$frame_args         = array( 'page' => 'mentor', 'label' => 'Mentor Report Card', 'groups' => array(), 'help' => array() );
$bar_of             = function ( $user ) use ( $frame_args ) {
	$GLOBALS['user'] = $user;
	ob_start();
	WPCPM_Dashboard_Frame::open( $frame_args );
	$html = ob_get_clean();
	return preg_match( '#<div class="wpcpm-frame__nav">(.*?)</div></details></div>#s', $html, $m ) ? $m[1] . '</div></details>' : '';
};
$before = sprintf(
	'<details class="wpcpm-frame__account"><summary>%1$s<span class="wpcpm-frame__account-name">%2$s</span>%3$s<span class="screen-reader-text"> %4$s</span></summary><div class="wpcpm-frame__account-menu"><a href="%5$s">%6$s</a></div></details>',
	get_avatar( 7, 28, '', '', array( 'class' => 'wpcpm-frame__avatar' ) ),
	'Example',
	WPCPM_Icons::svg( 'chevron-down', 16 ),
	'Your account',
	'https://example.test/wp-login.php?action=logout',
	'Log out'
);
$home = '<a class="wpcpm-frame__home" href="https://example.test/">Homepage</a>';
$menu = "\n" . '<details class="wpcpm-language wpcpm-language--menu"><summary>English</summary></details>' . "\n";
ck( 'Homepage, the reader\'s language, then the account, whose menu holds Log out alone', $bar_of( new WP_User( 7 ) ), $home . $menu . $before );
ck( 'an Administrator has no language menu', $bar_of( new WP_User( 7, true ) ), $home . $before );

// The theme draws the site's own header on the dashboards too (theme 1.32.42; the owner, 29 December 2026: the same
// menu for everyone, on every page). The frame then keeps the phone's Menu button alone.
$GLOBALS['site_header'] = true;
$GLOBALS['user']        = new WP_User( 7 );
ob_start();
WPCPM_Dashboard_Frame::open( $frame_args );
WPCPM_Dashboard_Frame::close();
$under_header = (string) ob_get_clean();
ck( 'under the site\'s own header the frame prints the slim bar, with the Menu button, which names its menu, and nothing of the site\'s',
	array( has( $under_header, 'wpcpm-frame__bar--slim' ), has( $under_header, 'wpcpm-frame__menu-button' ), has( $under_header, 'wpcpm-frame__brand' ), has( $under_header, 'wpcpm-frame__home' ), has( $under_header, 'wpcpm-frame__account' ), has( $under_header, 'wpcpm-language' ), has( $under_header, '<span>Menu</span><span class="wpcpm-frame__menu-of"> ' ) ),
	array( true, true, false, false, false, false, true )
);
$GLOBALS['site_header'] = false;
$GLOBALS['support'] = array();
$GLOBALS['user']    = new WP_User( 7 );
ob_start();
WPCPM_Dashboard_Frame::open( $frame_args );
$not_owned = ob_get_clean();
ck( 'a page the theme does not leave to the frame gets no language menu from it: the theme\'s header has it', has( $not_owned, 'wpcpm-language' ), false );

echo "--- the print block\n";
$css = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/dashboard-frame.css' );

// Gate B, 17 Dec retake (Codex, rvgb1 finding 2): a status tag (22px) in a one-row inner head stretched it to 46px; in
// the two Report Cards only, the end group gives 1px back above and below, so the head is 44px like one without a tag.
$tag_sel = ".wpcpm-frame--mentor .wpcpm-ui-fold--inner > .wpcpm-ui-fold__head > .wpcpm-ui-fold__end,\n.wpcpm-frame--student .wpcpm-ui-fold--inner > .wpcpm-ui-fold__head > .wpcpm-ui-fold__end {";
$tag_at  = strpos( $css, $tag_sel );
ck( 'in the two Report Cards a tag gives an inner head back its 44px: the end group 1px back above and below, and nowhere else', array(
	false !== $tag_at,
	false === $tag_at ? '' : trim( substr( $css, $tag_at + strlen( $tag_sel ), strpos( $css, '}', $tag_at ) - $tag_at - strlen( $tag_sel ) ) ),
	substr_count( $css, 'margin-block: -1px;' ),
	false !== strpos( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/parts.css' ), 'margin-block: -1px' ),
), array( true, 'margin-block: -1px;', 1, false ) );

// Gate B, 18 Dec (fix round 3): in Tools a row's action holds the claim form, whose old margin (dashboard.css, 0.25em
// above: 3.5px) made the row's action line 43.5px and stretched More information beside it to 43.5px. In a row's
// action on the two Report Cards the form keeps no margin of its own: both buttons are 40px.
$form_sel = ".wpcpm-frame--mentor .wpcpm-ui-list__act > .wpcpm-tools__form,\n.wpcpm-frame--student .wpcpm-ui-list__act > .wpcpm-tools__form {";
$form_at  = strpos( $css, $form_sel );
ck( 'in Tools a row\'s claim form keeps no margin of its own, so its button and More information are both 40px', array(
	false !== $form_at,
	false === $form_at ? '' : trim( substr( $css, $form_at + strlen( $form_sel ), strpos( $css, '}', $form_at ) - $form_at - strlen( $form_sel ) ) ),
	false !== $form_at && $form_at < (int) strrpos( $css, '@media print' ),
), array( true, 'margin: 0;', true ) );

// Gate B, 18 Dec (fix round 3): Waiting for you heads its quiet line 8px over it, as an in-card heading heads its block
// (design 2.11): the theme prints administrator.css on every frame page, whose 12px above the quiet line goes there.
$quiet_sel = ".wpcpm-frame--mentor .wpcpm-report-card__waiting > .wpcpm-ui-h + .wpcpm-overview__quiet,\n.wpcpm-frame--student .wpcpm-report-card__waiting > .wpcpm-ui-h + .wpcpm-overview__quiet {";
$quiet_at  = strpos( $css, $quiet_sel );
ck( 'under Waiting for you the quiet line keeps no margin above, so the heading stands 8px over it', array(
	false !== $quiet_at,
	false === $quiet_at ? '' : trim( substr( $css, $quiet_at + strlen( $quiet_sel ), strpos( $css, '}', $quiet_at ) - $quiet_at - strlen( $quiet_sel ) ) ),
	false !== $quiet_at && $quiet_at < (int) strrpos( $css, '@media print' ),
), array( true, 'margin-block-start: 0;', true ) );
$at  = strrpos( $css, '@media print' );
ck( 'the sheet has a print block', false !== $at, true );
$block = false === $at ? '' : substr( $css, $at );
ck( 'and one only', substr_count( $css, '@media print' ), 1 );
ck( 'the menu stays hidden in print against the phone rules that open it, and so does the open menu\'s shade', has( $block, '.wpcpm-frame--mentor.wpcpm-frame .wpcpm-frame__menu' ) && has( $block, '.wpcpm-frame--student.wpcpm-frame .wpcpm-frame__menu' ) && has( $block, '.wpcpm-frame--mentor.is-open::after' ) && has( $block, '.wpcpm-frame--student.is-open::after' ), true );
$selectors = array();
if ( preg_match_all( '/([^{}]+)\{[^{}]*\}/', (string) preg_replace( '/^@media print\s*\{/', '', $block ), $m ) ) {
	foreach ( $m[1] as $list ) {
		foreach ( explode( ',', $list ) as $sel ) {
			$selectors[] = trim( $sel );
		}
	}
}
ck( 'the block holds rules', count( $selectors ) > 0, true );
ck( 'every selector in it starts with .wpcpm-frame--mentor or .wpcpm-frame--student', count( array_filter( $selectors, function ( $s ) { return 0 !== strpos( $s, '.wpcpm-frame--mentor' ) && 0 !== strpos( $s, '.wpcpm-frame--student' ); } ) ), 0 );
ck( 'it hides the bar and the menu, makes the body a block and gives the main area the page\'s width with no margin', preg_match( '/__bar,[^{]*__menu[^{]*\{\s*display:\s*none/', $block ) && preg_match( '/__body[^{]*\{\s*display:\s*block/', $block ) && preg_match( '/__main[^{]*\{[^}]*margin:\s*0[^}]*width:\s*100%/', $block ), true );
ck( 'the block is the last thing in the sheet', preg_match( '/@media print\s*\{(?:[^{}]*\{[^{}]*\})+\s*\}\s*\z/', substr( $css, $at ) ), 1 );

echo "--- drawings for the layout harness\n";
$long_name = 'Examplementorwithaveryveryverylongnamexy';
$avatar    = '<img class="wpcpm-head__avatar" alt="" src="data:image/gif;base64,R0lGODlhAQABAAAAACw=" width="80" height="80" style="height:auto;max-width:100%">';
$long_head = $F::head(
	array(
		'frame_page' => 'mentor',
		'page_title' => 'Mentor Report Card',
		'title_html' => WPCPM_UI::breakable( $long_name ),
		'lede'       => 'Current and past students, with the notes on each.',
		'facts'      => array( '13 students currently assigned.', 'Last updated averyveryveryverylongmailboxname1234@example.org ago.' ),
		'actions'    => array( WPCPM_UI::button( array( 'kind' => 'secondary', 'href' => '#add', 'label' => 'Add a note', 'side' => 'front' ) ) ),
		'media'      => $avatar,
	)
) . $F::figures( array( array( 'value' => 4, 'label' => 'need a call' ), array( 'value' => 2, 'label' => 'are quiet' ), array( 'value' => 7, 'label' => 'are doing well' ) ), 'Students by what they need' );
ck( 'the long head is drawn', has( $long_head, 'wpcpm-head--logo' ), true );
keep( 'Report Card head: a long name and an avatar', $long_head, 'mentor' );

$every = $F::groups(
	'student',
	array(
		$item( 'w1', $F::KIND_WAITS, 'Waits', array( 'title' => 'Examplestudentwithaveryveryverylongnamex', 'why' => 'Last note 40 days ago.' ) ),
		$item( 'w2', $F::KIND_WAITS, 'Waits', array( 'markup' => '<form method="post"><button type="submit" class="wpcpm-btn wpcpm-btn--secondary">We\'ve already talked</button></form>' ) ),
		$item( 'n1', $F::KIND_NEUTRAL, 'With the student' ),
		$item( 'n2', $F::KIND_NEWS, 'New', array( 'why' => 'averyveryveryverylongmailboxname1234@example.org' ) ),
		$item( 'n3', $F::KIND_NEUTRAL, '', array( 'action' => '', 'href' => '' ) ),
	),
	array( 'waiting' => '<p class="wpcpm-ui-intro">Said once.</p>' )
);
ck( 'the groups with every kind of row are drawn', has( $every, 'Good to know' ) && has( $every, 'wpcpm-status--red' ), true );
keep( 'Report Card groups: every kind of row', $every, 'student' );

$choose = $F::choice( 'student', 'Student Report Card', 'Choose a student', 'Pick the student whose page you want to see. Only Administrators see this.', '<form class="wpcpm-ui-viewing" method="get"><label class="wpcpm-ui-viewing__label" for="rc-pick">Viewing as student</label> <select class="wpcpm-ui-viewing__box" id="rc-pick" name="wpcpm_student_view"><option value="">Choose a student</option><option value="1">Examplestudentwithaveryveryverylongnamex</option></select></form>' );
ck( 'the choice state is drawn', has( $choose, 'wpcpm-report-card__choice' ), true );
keep( 'Report Card choice state', $choose, 'student' );

echo "--- the layout harness names the two cards' suites\n";
echo "\n=== The two cards' head and what follows it ===\n";
// A rule's declarations, by its first selector, in the sheet or in the block that starts with $within.
function rc_rule( $css, $selector, $within = '' ) {
	if ( '' !== $within ) {
		$at = strpos( $css, $within );
		if ( false === $at ) {
			return '';
		}
		$css = substr( $css, $at );
		$end = strpos( $css, "\n}" );
		$css = false === $end ? $css : substr( $css, 0, $end );
	}
	$at = strpos( $css, $selector );
	if ( false === $at ) {
		return '';
	}
	$open  = strpos( $css, '{', $at );
	$close = false === $open ? false : strpos( $css, '}', $open );
	return false === $close ? '' : substr( $css, $open + 1, $close - $open - 1 );
}
$narrow = '@container wpcpm-main ( max-width: 799.98px ) {' . "\n\t.wpcpm-frame--mentor .wpcpm-head__facts";
ck( 'in the narrow form the facts line takes its 16px gutter back, so the facts start under the name, as on the Institution Dashboard', array( has( rc_rule( $css, '.wpcpm-frame--mentor .wpcpm-head__facts,', $narrow ), 'margin-inline-start: -16px' ), has( substr( $css, (int) strpos( $css, $narrow ), 200 ), '.wpcpm-frame--student .wpcpm-head__facts' ) ), array( true, true ) );
$follows = rc_rule( $css, '.wpcpm-frame--mentor .wpcpm-mentor > .wpcpm-head + *,' );
ck( 'what follows the head, and each Overview block, stands 28px below, as the Institution Dashboard\'s do', array( has( $follows, 'margin-block-start: 28px' ), has( $css, '.wpcpm-frame--student .wpcpm-student > .wpcpm-head + *,' ), has( $css, '.wpcpm-frame--mentor .wpcpm-mentor > .wpcpm-report-card__known,' ), has( $css, '.wpcpm-frame--student .wpcpm-student > .wpcpm-report-card__known' ) ), array( true, true, true, true ) );
ck( 'and 24px in a window of 782px or less', has( rc_rule( $css, '.wpcpm-frame--mentor .wpcpm-mentor > .wpcpm-head + *,', '@media ( max-width: 782px ) {' . "\n\t.wpcpm-frame--mentor .wpcpm-mentor > .wpcpm-head + *" ), 'margin-block-start: 24px' ), true );
// A graduate's offer to mentor (1.123.184) is the Overview's last block. On the trial it stood on the line above it: nothing gave it the room.
$offer = ".wpcpm-frame--student .wpcpm-student--overview > .wpcpm-ui-block {";
ck( 'a graduate\'s offer to mentor stands as far under what is over it, in both', array( has( rc_rule( $css, $offer ), 'margin-block-start: 28px' ), has( rc_rule( $css, $offer, '@media ( max-width: 782px ) {' . "\n\t.wpcpm-frame--mentor .wpcpm-mentor > .wpcpm-head + *" ), 'margin-block-start: 24px' ) ), array( true, true ) );
ck( 'the enrollment link over a student\'s head starts at the top of the main area, 16px above the head', has( rc_rule( $css, '.wpcpm-frame--student .wpcpm-student > .wpcpm-student__note:first-child' ), 'margin-block: 0 16px' ), true );

echo "\n=== Programs and profile blocks in their view ===\n";
// The programs and profile blocks use the theme's two-column grid; in the frame each takes the whole row,
// and its top line runs the main area's width at every width, as every other view's first block does.
$lone = rc_rule( $css, '.wpcpm-frame.wpcpm-frame--student .wpcpm-student .wpcpm-student__grid > .wpcpm-student__section' );
ck( 'the profile\'s grid is one column in the frame', has( rc_rule( $css, '.wpcpm-frame.wpcpm-frame--student .wpcpm-student .wpcpm-student__grid {' ), 'grid-template-columns: minmax( 0, 1fr )' ), true );
ck( 'each grid block spans the row and keeps its top line at every width', array( has( $lone, 'grid-column: 1 / -1' ), has( $lone, 'border-top: 1px solid var( --wpcpm-f-line-soft )' ) ), array( true, true ) );
ck( 'each grid section is a block with its own heading and content', array( has( $lone, 'display: block' ), has( $lone, 'grid-row: auto' ), has( $lone, 'grid-template-rows: none' ) ), array( true, true, true ) );
$stack = '@media ( max-width: 600px ) {' . "\n\t.wpcpm-frame--student .wpcpm-student .wpcpm-student__table tbody th";
$cells = rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__table tbody th,', $stack );
ck( 'on a phone a profile row is its label over its value: no line or width left on the label', array( has( $cells, 'border-bottom: 0' ), has( $cells, 'padding: 0' ), has( $cells, 'width: auto' ) ), array( true, true, true ) );
$row = rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__row {', $stack );
ck( 'one line under each stacked row, its words on the heading\'s edge as the wide rows are, none under the last', array( has( $row, 'border-bottom: 1px solid var( --wpcpm-f-line-soft )' ), has( $row, 'padding: 9px 0;' ), has( rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__row:last-child', $stack ), 'border-bottom: 0' ) ), array( true, true, true ) );

$program_row = rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__program {' );
$program_name = rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__program-name {' );
$program_dates = rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__program-dates {' );
ck( 'My programs rows use the profile soft line and 16px values with muted 14px dates',
	array( has( $program_row, 'border-bottom: 1px solid var( --wpcpm-f-line-soft )' ), has( $program_name, 'font-size: 16px' ), has( $program_dates, 'font-size: 14px' ), has( $program_dates, 'color: var( --wpcpm-f-muted )' ) ), array( true, true, true, true ) );
$student_sheet = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/student.css' );
$programs_grid = rc_rule( $student_sheet, '.wpcpm-student__programs {' );
$program_grid = rc_rule( $student_sheet, '.wpcpm-student__program {' );
ck( 'My programs shared columns: the sketch\'s four (name, state, dates, Open), list grid and 16px gap, rows span it with subgrid after the fallback',
	array( has( $programs_grid, 'display: grid;' ), has( $programs_grid, 'column-gap: 16px;' ), has( $programs_grid, 'grid-template-columns: fit-content( 40% ) max-content minmax( 0, 1fr ) max-content;' ), has( $program_grid, 'grid-column: 1 / -1;' ), 1 === preg_match( '/grid-template-columns: fit-content\( 40% \) max-content minmax\( 0, 1fr \) max-content;\s*grid-template-columns: subgrid;/', $program_grid ), has( $program_grid, 'gap: 8px 16px;' ), has( $program_grid, 'padding: 12px 0;' ) ),
	array( true, true, true, true, true, true, true ) );
// Each cell names its column, so a row with no tag or no dates leaves its cell empty instead of moving the next one
// left; the title's box steps aside so the name and its tag are cells of the row.
ck( 'My programs cells: the title steps aside, the name, tag, dates and Open each name their column',
	array( has( rc_rule( $student_sheet, '.wpcpm-student__program-title {' ), 'display: contents;' ), has( rc_rule( $student_sheet, '.wpcpm-student__program-name {' ), 'grid-column: 1;' ), has( rc_rule( $student_sheet, '.wpcpm-student__program-title > .wpcpm-status {' ), 'grid-column: 2;' ), has( rc_rule( $student_sheet, '.wpcpm-student__program-dates {' ), 'grid-column: 3;' ), has( rc_rule( $student_sheet, '.wpcpm-student__program > a {' ), 'grid-column: 4;' ) ),
	array( true, true, true, true, true ) );
ck( 'My course in the program view keeps no margin of its own between the two grids',
	has( rc_rule( $css, '.wpcpm-frame--student .wpcpm-student--program > .wpcpm-module {' ), 'margin-block: 0;' ), true );
// In the frame the name column ends 16px short of the profile's 200px label column, so the tags start on the profile
// values' edge; only above a phone, where the four columns stand.
$wide_programs = '@media not all and ( max-width: 600px ) {' . "\n\t.wpcpm-frame--student .wpcpm-student .wpcpm-student__programs";
ck( 'My programs in the frame: a 184px name column above a phone (the phone query\'s exact complement), list and rows, so the tags meet the profile values\' edge',
	array( false !== strpos( $css, $wide_programs ), has( rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__programs {', $wide_programs ), 'grid-template-columns: 184px max-content minmax( 0, 1fr ) max-content;' ), 1 === preg_match( '/grid-template-columns: 184px max-content minmax\( 0, 1fr \) max-content;\s*grid-template-columns: subgrid;/', rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__program {', $wide_programs ) ) ),
	array( true, true, true ) );
ck( 'My programs phone columns: shared two columns, row fallback then subgrid, the title a line of its own across both',
	array( has( rc_rule( $student_sheet, '.wpcpm-student__programs {', '@media ( max-width: 600px )' ), 'grid-template-columns: minmax( 0, 1fr ) max-content;' ), 1 === preg_match( '/grid-template-columns: minmax\( 0, 1fr \) max-content;\s*grid-template-columns: subgrid;/', rc_rule( $student_sheet, '.wpcpm-student__program {', '@media ( max-width: 600px )' ) ), has( rc_rule( $student_sheet, '.wpcpm-student__program-title {', '@media ( max-width: 600px )' ), 'grid-column: 1 / -1;' ), has( rc_rule( $student_sheet, '.wpcpm-student__program-title {', '@media ( max-width: 600px )' ), 'display: flex;' ) ),
	array( true, true, true, true ) );
ck( 'My programs styles replace every earlier selector and wrap name with tag above dates and Open on phones',
	array( strpos( $student_sheet . $css, '.wpcpm-student__earlier' ), has( rc_rule( $student_sheet, '.wpcpm-student__program-title {', '@media ( max-width: 600px )' ), 'grid-column: 1 / -1' ), has( rc_rule( $student_sheet, '.wpcpm-student__program > a {' ), 'justify-self: end' ) ), array( false, true, true ) );

echo "\n=== My programs: the programs, profile and My course ===\n";
// Five of the eight labels carry a contact-kind icon and three do not, which started those three 23px left of the rest in
// one column; the concept's key and value list is words only, so in the frame the label column has one edge.
ck( 'the profile labels show no icon in the frame, so every label starts on one edge', has( rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__label > *' ), 'display: none' ), true );
// The profile as a key and value list: the label column muted 14px, the value 16px, one soft line between rows, a
// muted Not set. The phone rules above come later in the sheet, so the one-line-per-row form is untouched.
$kv_cell = rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__table tbody th,' );
$kv_th   = rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__table tbody th {' );
$kv_td   = rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__table .wpcpm-student__value {' );
$kv_miss = rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__missing {' );
ck( 'the profile list: a soft line under each row, the label column muted at 14px, the value at 16px',
	array( has( $kv_cell, 'border-bottom: 1px solid var( --wpcpm-f-line-soft )' ), has( $kv_th, 'color: var( --wpcpm-f-muted )' ), has( $kv_th, 'font-size: 14px' ), has( $kv_td, 'font-size: 16px' ) ),
	array( true, true, true, true ) );
ck( 'an empty row says Not set in the muted ink, not slanted or faded',
	array( has( $kv_miss, 'color: var( --wpcpm-f-muted )' ) && has( $kv_miss, 'font-style: normal' ) && has( rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__row.is-empty {' ), 'background: none' ) && has( rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__table {' ), 'border: 0' ), has( rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__row.is-empty td {' ), 'font-style: normal' ), has( rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__row.is-empty td {' ), 'opacity: 1' ) ),
	array( true, true, true ) );
ck( 'the list rules come before the phone rules, so a phone keeps one line per row',
	false !== strpos( $css, '.wpcpm-student__table tbody th {' ) && strpos( $css, '.wpcpm-student__table tbody th {' ) < strpos( $css, $stack ),
	true );
$cols_open = '@container wpcpm-main ( min-width: 800px ) {' . "\n\t.wpcpm-frame--student .wpcpm-student .wpcpm-student__course-cols";
ck( 'My course: the button over the hours box, and side by side from 800px of main area, the box on the profile values\' edge',
	array( has( rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__course-cols {' ), 'grid-template-columns: minmax( 0, 1fr )' ), has( rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__course-cols {', $cols_open ), 'grid-template-columns: minmax( 184px, max-content ) minmax( 0, 1fr )' ) ),
	array( true, true ) );
ck( 'My course: the button drops level with the box only while the hours box is there with nothing over its label',
	array(
		has( rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__course-cols:has( > .wpcpm-hours ):not( :has( .wpcpm-hours__message ) ) > .wpcpm-student__actions {', '@container wpcpm-main ( min-width: 800px ) {' ), 'margin-block-start: 26px' ),
		preg_match( '/\.wpcpm-student__course-cols > \.wpcpm-student__actions \{[^}]*margin-block-start/', $css ),
	),
	array( true, 0 ) );
$frame_css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/dashboard-frame.css' );
$lang_css  = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/language.css' );
ck( 'the language menu stands in the bar, one class heavier than the theme\'s rule that lifts it into a card\'s title row', array( has( rc_rule( $frame_css, '.wpcpm-frame .wpcpm-frame__nav .wpcpm-language--menu {' ), 'inset: auto' ), has( rc_rule( $frame_css, '.wpcpm-frame .wpcpm-frame__nav .wpcpm-language--menu {' ), 'position: relative' ) ), array( true, true ) );
$lang_opens = rc_rule( $lang_css, '.wpcpm-language--menu .wpcpm-language__form {' );
ck( 'what opens takes the room the window has and scrolls in itself, the link after the last language with it, so every language can be reached in a low one, and stops in the middle of a row, so that it is seen to go on; the list has no height or scroll of its own',
	array( has( $lang_opens, 'max-height: calc( 100vh - 140px )' ), has( $lang_opens, 'max-height: max( 132px, round( down, 100svh - 152px, 36px ) + 24px )' ), has( $lang_opens, 'overflow-y: auto' ), has( rc_rule( $lang_css, '.wpcpm-language__choice {' ), 'min-height: 36px' ), 1 === preg_match( '/\.wpcpm-language--menu \.wpcpm-language__list \{[^}]*(max-height|overflow)/', $lang_css ) ),
	array( true, true, true, true, false ) );
ck( 'on a phone a button longer than its line breaks into two, after the rule that keeps it on one',
	preg_match( '/@media \(max-width: 480px\) \{\s*\.wpcpm-ui-on \.wpcpm-btn \{\s*white-space: normal;\s*\}\s*\}(?!.*\n\.wpcpm-ui-on \.wpcpm-btn \{)/s', (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/parts.css' ) ),
	1 );
ck( 'on a phone the bar holds the flag alone, and the list opens under the whole bar', array( 1 === preg_match( '#@media \( max-width: 600px \) \{\s*\.wpcpm-language--menu \{\s*position: static;#', $lang_css ), 1 === preg_match( '#\.wpcpm-language__flag \+ \.wpcpm-language__name \{\s*clip-path: inset\( 50% \);#', $lang_css ) ), array( true, true ) );
ck( 'the profile list\'s cells: 12px above and below, 16px before the next column', array( has( rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__table tbody td {' ), 'padding: 12px 0' ), has( rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__table tbody td {' ), 'padding-inline-end: 16px' ) ), array( true, true ) );
$box = rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-hours input[type="number"],' );
ck( 'the hours box in the parts\' field look: a 40px box with the control border, 2px corners, the label 14px bold, the hint muted',
	array( has( $box, 'border: 1px solid var( --wpcpm-f-control )' ), has( $box, 'border-radius: 2px' ), has( $box, 'min-height: 40px' ), has( rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-hours__label {' ), 'font: 600 14px/20px var( --wpcpm-f-sans )' ), has( rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-hours .wpcpm-field__hint {' ), 'color: var( --wpcpm-f-muted )' ) ),
	array( true, true, true, true, true ) );
// The theme sizes these two at its own weight and later: the course button 17px with 15px by 32px of padding, Save
// hours 6px by 12px, so My program showed a large primary beside a small one, neither the Overview's. In the frame the
// course button is the parts' primary and Save hours the parts' secondary, 40px like the box beside it.
$course_btn = rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__actions .wpcpm-button {' );
$save_btn   = rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-hours__entry .wpcpm-button {' );
$btn_size   = array( 'border-radius: 2px', 'font: 600 14px/20px var( --wpcpm-f-sans )', 'padding: 9px 16px', 'border: 1px solid var( --wpcpm-f-brand )' );
ck( 'My course: Open your course is the parts\' primary, as on the Overview', array_map( static function ( $d ) use ( $course_btn ) { return has( $course_btn, $d ); }, array_merge( $btn_size, array( 'background: var( --wpcpm-f-brand )', 'color: #ffffff' ) ) ), array_fill( 0, 6, true ) );
ck( 'My course: Save hours is the parts\' secondary, as tall as the box beside it', array_map( static function ( $d ) use ( $save_btn ) { return has( $save_btn, $d ); }, array_merge( $btn_size, array( 'background: var( --wpcpm-f-surface )', 'color: var( --wpcpm-f-brand )' ) ) ), array_fill( 0, 6, true ) );
ck( 'My course: on a phone the course button keeps its own width, as on the Overview', has( rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__actions .wpcpm-button {', '@media ( max-width: 600px ) {' . "\n\t.wpcpm-frame--student .wpcpm-student .wpcpm-student__actions .wpcpm-button" ), 'flex: 0 0 auto' ), true );
// The theme sizes Save my report as it sizes the course button (17px, 15px by 32px), and the plugin's report-form.css
// centers its row: in the frame the report's and the feedback forms' save is the parts' primary at the row's start.
$submit_row = rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-report__submit {' );
$submit_btn = rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-report__submit .wpcpm-button {' );
ck( 'Report form: Save my report is the parts\' primary at the start of its row, as every frame form\'s action',
	array_merge( array( has( $submit_row, 'text-align: start' ) ), array_map( static function ( $d ) use ( $submit_btn ) { return has( $submit_btn, $d ); }, array_merge( $btn_size, array( 'background: var( --wpcpm-f-brand )', 'color: #ffffff' ) ) ) ),
	array_fill( 0, 7, true ) );
ck( 'the identity block: the face and the name side by side, the name 18px', array( has( rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__card {' ), 'align-items: center' ), has( rc_rule( $css, '.wpcpm-frame--student .wpcpm-student .wpcpm-student__name {' ), 'font-size: 18px' ) ), array( true, true ) );


echo "\n=== The concepts' pieces ===\n";
// A figure with a target prints the target small after the value and a bar under the label, its sub line muted;
// the line under the band names where the figures come from.
$band = $F::figures(
	array(
		array( 'value' => 96, 'of' => 150, 'label' => 'hours contributed', 'sub' => '54 to go on this 150-hour track' ),
		array( 'value' => 0, 'label' => 'calls this month' ),
		array( 'value' => 200, 'of' => 150, 'label' => 'over the target' ),
	),
	'At a glance',
	'As of 13 December 2026.'
);
ck( 'a target is printed small after the value', has( $band, '<p class="wpcpm-figure__value">96<small> / 150</small></p>' ), true );
ck( 'the bar under the label is filled to the share, and hidden from a screen reader (the value says it)', has( $band, '<p class="wpcpm-figure__label">hours contributed</p><p class="wpcpm-figure__bar" aria-hidden="true"><span style="width: 64%"></span></p>' ), true );
ck( 'the sub line follows the bar', has( $band, '<span style="width: 64%"></span></p><p class="wpcpm-figure__base">54 to go on this 150-hour track</p>' ), true );
ck( 'a figure with no target has no bar and no small part, and a zero shows', has( $band, '<div class="wpcpm-figure"><p class="wpcpm-figure__value">0</p><p class="wpcpm-figure__label">calls this month</p></div>' ), true );
$led = $F::figures( array( array( 'value' => 2, 'of' => 5, 'label' => 'rows & more', 'sub' => 'Next: Example <b>row</b>', 'sub_href' => 'https://example.test/?a=1#row' ), array( 'value' => 4, 'label' => 'in the program', 'href' => 'https://example.test/students/' ) ), 'Example figures' );
ck( 'a figure\'s words lead to the list it counts, and the line under it where it says, each only with an address',
	array( has( $led, '<p class="wpcpm-figure__label">rows &amp; more</p>' ), has( $led, '<p class="wpcpm-figure__base"><a href="https://example.test/?a=1#row">Next: Example &lt;b&gt;row&lt;/b&gt;</a></p>' ), has( $led, '<p class="wpcpm-figure__label"><a href="https://example.test/students/">in the program</a></p>' ), has( $band, '<a ' ) ), array( true, true, true, false ) );
ck( 'a bar never runs past its track', has( $band, '<span style="width: 100%"></span>' ), true );
ck( 'the source line closes the band, on a line of its own', has( $band, '<p class="wpcpm-figures__source">As of 13 December 2026.</p></section>' ), true );
ck( 'the band counts its figures, not its source line', has( $band, '<section class="wpcpm-figures wpcpm-figures--3" aria-label="At a glance">' ), true );
ck( 'with no source the band is as before', has( $F::figures( array( array( 'value' => 3, 'label' => 'need a call' ) ), 'Students' ), '<section class="wpcpm-figures wpcpm-figures--1" aria-label="Students"><div class="wpcpm-figure"><p class="wpcpm-figure__value">3</p><p class="wpcpm-figure__label">need a call</p></div></section>' ), true );

$bar = $F::bar( 30, 120 );
ck( 'the small bar shows the share and the numbers beside it', $bar, '<span class="wpcpm-bar"><span class="wpcpm-bar__track" aria-hidden="true"><span style="width: 25%"></span></span><span class="wpcpm-bar__num">30<small> / 120</small></span></span>' );
ck( 'no target, no bar', $F::bar( 30, 0 ), '<span class="wpcpm-bar"><span class="wpcpm-bar__num">30</span></span>' );

$face = $F::face( 'Example Mentor', 'https://wordpress.org/grav-redirect.php?user=example&s=96&d=mm', 56 );
ck( 'a face is the initials under the photo, round, the photo blank where the person has none', $face, '<span class="wpcpm-face wpcpm-face--56" aria-hidden="true"><span class="wpcpm-face__initials">E</span><img src="https://wordpress.org/grav-redirect.php?user=example&amp;s=96&amp;d=blank" alt="" width="56" height="56" loading="lazy" decoding="async"></span>' );
ck( 'with no photo address the initials alone', $F::face( 'Calla Example', '', 28 ), '<span class="wpcpm-face wpcpm-face--28" aria-hidden="true"><span class="wpcpm-face__initials">C</span></span>' );
ck( 'with no name and no photo there is no face', $F::face( '', '', 32 ), '' );

$zone = new DateTimeZone( 'UTC' );
ck( 'a date tile is the weekday over the day of the month, with the date for the machine', $F::date_tile( 1797552000, $zone ), '<time class="wpcpm-date-tile" datetime="2026-12-18"><span class="wpcpm-date-tile__day">Fri</span><span class="wpcpm-date-tile__num">18</span></time>' );
ck( 'a callout holds the markup it is given', $F::callout( 'Your next call: <b>Thursday</b>.' ), '<div class="wpcpm-callout">Your next call: <b>Thursday</b>.</div>' );

$photo_head = $F::head( array( 'frame_page' => 'student', 'page_title' => 'Student Report Card', 'title_html' => 'Calla', 'photo' => '<span class="wpcpm-face wpcpm-face--96"></span>', 'lede' => 'You are on the track.' ) );
ck( 'a head with a person\'s photo takes the photo column', has( $photo_head, '<header class="wpcpm-head wpcpm-head--photo"><span class="wpcpm-face wpcpm-face--96"></span><div class="wpcpm-head__copy">' ), true );
ck( 'the lede follows the name', has( $photo_head, '<h2 class="wpcpm-head__title">Calla</h2><p class="wpcpm-head__lede">You are on the track.</p>' ), true );

$face_css = rc_rule( $css, '.wpcpm-face {' );
ck( 'a face is round, on the brand tint, the photo laid over the initials', array( has( $face_css, 'border-radius: 999px' ), has( $face_css, 'background: var( --wpcpm-f-brand-tint )' ), has( rc_rule( $css, '.wpcpm-face img {' ), 'position: absolute' ) ), array( true, true, true ) );
ck( 'the four faces: 28, 40, 56 and 96px', array( has( rc_rule( $css, '.wpcpm-face--28 {' ), 'width: 28px' ), has( rc_rule( $css, '.wpcpm-face--40 {' ), 'width: 40px' ), has( rc_rule( $css, '.wpcpm-face--56 {' ), 'width: 56px' ), has( rc_rule( $css, '.wpcpm-face--96 {' ), 'width: 96px' ) ), array( true, true, true, true ) );
// The steps, as the concepts draw them: the student's climb in the head, and the mentor's row of dots. The names come
// from the report form's groups; the frame draws what it is given and escapes it.
$names = array( 'Onboarding', 'Project', 'Wrap-up', 'Graduate' );
$climb = $F::climb( $names, 1, 'Next: Example <b>contribution</b>' );
ck( 'the climb\'s line leads where it says when it has an address', has( $F::climb( $names, 1, 'Next: <b>', 'https://example.test/#row' ), '<span class="wpcpm-climb__line"><a href="https://example.test/#row">Next: &lt;b&gt;</a></span>' ), true );
ck( 'on a phone such words are 44px high to press', 1 === preg_match( '/@container wpcpm-main \( max-width: 760px \) \{(?:(?!@container).)*\.wpcpm-figure__label > a,\s*\.wpcpm-figure__base > a,\s*\.wpcpm-climb__line > a \{[^}]*min-height: 44px;/s', (string) file_get_contents( __DIR__ . '/../assets/css/dashboard-frame.css' ) ), true );
ck( 'the climb is the path for the eye and the step card for everyone, the card after the path',
	array( has( $climb, '<div class="wpcpm-climb" data-wp-interactive="wpcpm/cheer" data-wp-on--click="actions.tap"><svg class="wpcpm-climb__path" viewBox="0 0 380 240" aria-hidden="true" focusable="false">' ), has( $climb, 'decoding="async"></span><p class="wpcpm-climb__card"><span class="wpcpm-climb__small">Step 2 of 4</span><span class="wpcpm-climb__name">Project</span><span class="wpcpm-climb__line">Next: Example &lt;b&gt;contribution&lt;/b&gt;</span></p></div>' ) ),
	array( true, true ) );
ck( 'the line runs solid to the current step and dashed after it',
	array( substr_count( $climb, '<path class="wpcpm-climb__done" d="M28 214 ' ), substr_count( $climb, '<path class="wpcpm-climb__ahead" d="M152 170 ' ) ), array( 1, 1 ) );
ck( 'one node each: done with its tick, current ringed, the rest open, Graduate under its flag',
	array( has( $climb, '<g class="wpcpm-climb__node wpcpm-climb__node--done"><circle cx="28" cy="214" r="9"/><path d="M23.5 214 l3 3 l6 -6.5"/></g>' ), has( $climb, '<g class="wpcpm-climb__node wpcpm-climb__node--current"><circle class="wpcpm-climb__pulse" cx="152" cy="170" r="10"/><circle cx="152" cy="170" r="10"/><circle class="wpcpm-climb__core" cx="152" cy="170" r="4"/><circle class="wpcpm-climb__hit" cx="152" cy="170" r="18"/></g>' ), has( $climb, '<g class="wpcpm-climb__node"><circle cx="262" cy="118" r="7"/></g>' ), has( $climb, '<g class="wpcpm-climb__node wpcpm-climb__goal"><rect class="wpcpm-climb__hit" x="326" y="14" width="44" height="56"/><line x1="338" y1="62" x2="338" y2="20"/><path class="wpcpm-climb__flag" d="M338 20 L364 27 L338 34 Z"/><circle cx="338" cy="62" r="5"/></g>' ) ),
	array( true, true, true, true ) );
ck( 'each step is named beside its node, the current one in the strong label',
	array( has( $climb, '<text class="wpcpm-climb__label" x="16" y="236">Onboarding</text>' ), has( $climb, '<text class="wpcpm-climb__label wpcpm-climb__label--current" x="166" y="193">Project</text>' ), has( $climb, '<text class="wpcpm-climb__label" x="328" y="32" text-anchor="end">Graduate</text>' ) ),
	array( true, true, true ) );
ck( 'on the first step nothing is solid; on the last nothing is dashed',
	array( has( $F::climb( $names, 0, 'x' ), 'wpcpm-climb__done' ), has( $F::climb( $names, 3, 'x' ), 'wpcpm-climb__ahead' ), has( $F::climb( $names, 3, 'x' ), '<g class="wpcpm-climb__node wpcpm-climb__node--current wpcpm-climb__goal"><rect class="wpcpm-climb__hit" x="326" y="14" width="44" height="56"/><line x1="338"' ) ),
	array( false, false, true ) );
ck( 'the current step\'s dot pulses, a halo behind it, and stops when the reader asks for less motion',
	array( has( rc_rule( $css, '.wpcpm-climb__node--current .wpcpm-climb__pulse {' ), 'animation: wpcpm-climb-pulse 2.4s' ), has( rc_rule( $css, '.wpcpm-climb__node--current .wpcpm-climb__pulse {' ), 'transform-box: fill-box' ), has( $css, '@keyframes wpcpm-climb-pulse' ), has( rc_rule( $css, '.wpcpm-climb__node--current .wpcpm-climb__pulse,', '@media ( prefers-reduced-motion: reduce ) {' ), 'animation: none' ) ),
	array( true, true, true, true ) );
ck( 'the flag and the current dot are pointer targets only: a pointer over them, an invisible hit area, nothing a keyboard or a screen reader meets',
	array( has( rc_rule( $css, '.wpcpm-climb__goal,' ), 'cursor: pointer' ), has( rc_rule( $css, '.wpcpm-climb__node .wpcpm-climb__hit {' ), 'pointer-events: all' ), has( rc_rule( $css, '.wpcpm-climb__node .wpcpm-climb__hit {' ), 'fill: transparent' ), has( $climb, 'tabindex' ) ),
	array( true, true, true, false ) );
$cheer = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/js/cheer.js' );
ck( 'the confetti is one Interactivity API store: the flag\'s burst and the graduation\'s, both skipped for less motion, in WordPress.org\'s illustration colours',
	array( has( $cheer, "import { store } from '@wordpress/interactivity';" ), has( $cheer, "store( 'wpcpm/cheer'" ), has( $cheer, 'tap(' ), has( $cheer, 'graduated(' ), has( $cheer, '(prefers-reduced-motion: reduce)' ), has( $cheer, "'#3858e9'" ), has( $cheer, "'#e26f56'" ), has( $cheer, "'#33f078'" ), has( $cheer, 'pointerEvents' ) ),
	array( true, true, true, true, true, true, true, true, true ) );
ck( 'the current dot shows the wapuu: hidden, for the eye only, with no speech bubble (owner, 14 Dec 2026) and no loading="lazy", after the drawing',
	array( has( $climb, '</svg><span class="wpcpm-climb__wapuu" aria-hidden="true" hidden><img src="https://example.test/wp-content/plugins/wpcredits-program-manager/assets/images/wapuu-climbing.webp" alt="" width="56" height="59" decoding="async"></span><p class="wpcpm-climb__card">' ), has( $climb, 'loading="lazy"' ), has( $climb, 'climb__bubble' ), file_exists( WPCPM_PLUGIN_DIR . 'assets/images/wapuu-climbing.webp' ) ),
	array( true, false, false, true ) );
ck( 'the wapuu is 56px, standing on the dot with the W above it, and nothing of the bubble is left in the styles or the script',
	array( has( rc_rule( $css, '.wpcpm-climb__wapuu {' ), 'top: calc( var( --wpcpm-wapuu-y, 0px ) - 38px )' ), has( rc_rule( $css, '.wpcpm-climb__wapuu img {' ), 'width: 56px' ), has( rc_rule( $css, '.wpcpm-climb__wapuu img {' ), 'left: -29.8px' ), has( rc_rule( $css, '.wpcpm-climb__wapuu img {' ), 'top: -31.6px' ), has( $css, 'climb__bubble' ), has( $css, 'climb__balloon' ), has( $cheer, 'bubble' ) ),
	array( true, true, true, true, false, false, false ) );
ck( 'on the last step the dot is the flag\'s: no wapuu and no hit area on the dot, the flag\'s confetti has the click',
	array( has( $F::climb( $names, 3, 'x' ), 'wpcpm-climb__wapuu' ), substr_count( $F::climb( $names, 3, 'x' ), 'wpcpm-climb__hit' ) ), array( false, 1 ) );
ck( 'the wapuu stands on the dot over everything for its three seconds, comes and goes without moving for less motion',
	array( has( rc_rule( $css, '.wpcpm-climb__wapuu {' ), 'pointer-events: none' ), has( rc_rule( $css, '.wpcpm-climb__wapuu {' ), 'z-index: 2' ), has( $cheer, 'const WAPUU_STAYS = 3000;' ), has( rc_rule( $css, '.wpcpm-climb__wapuu--out {', '@media ( prefers-reduced-motion: reduce ) {' ), 'animation: none' ) ),
	array( true, true, true, true ) );
ck( 'three steps spread over the same path', has( $F::climb( array( 'Onboarding', 'Project', 'Graduate' ), 1, 'x' ), '<circle cx="183" cy="146" r="10"/>' ), true );
ck( 'one step alone, or a current step outside the list, draws nothing', array( $F::climb( array( 'Graduate' ), 0, 'x' ), $F::climb( $names, 4, 'x' ) ), array( '', '' ) );
ck( 'the mentor\'s dots: one per step, the label for the eye, the step in words for a screen reader',
	$F::steps( $names, 1 ),
	'<span class="wpcpm-steps"><span class="wpcpm-steps__dots" aria-hidden="true"><i class="wpcpm-steps__dot wpcpm-steps__dot--done"></i><i class="wpcpm-steps__dot wpcpm-steps__dot--current"></i><i class="wpcpm-steps__dot"></i><i class="wpcpm-steps__dot"></i></span><span class="wpcpm-steps__label" aria-hidden="true">Project</span><span class="screen-reader-text">Project, step 2 of 4</span></span>' );
ck( 'no steps, no dots', $F::steps( array(), 0 ), '' );
$climb_head = $F::head( array( 'frame_page' => 'student', 'page_title' => 'Student Report Card', 'title_html' => 'Lu Example', 'photo' => $F::face( 'Lu Example', '', 96 ), 'climb' => $climb ) );
ck( 'a head with a climb takes a third column, the climb after the copy', array( has( $climb_head, '<header class="wpcpm-head wpcpm-head--photo wpcpm-head--climb">' ), has( $climb_head, '</div>' . $climb . '</header>' ) ), array( true, true ) );
ck( 'the head\'s third column holds the climb at 260px to 340px', has( rc_rule( $css, '.wpcpm-head--climb {' ), 'grid-template-columns: 96px minmax( 0, 1fr ) minmax( 260px, 340px )' ), true );
$card = rc_rule( $css, '.wpcpm-climb__card {' );
ck( 'the step card is the homepage\'s: boxed in the ink line on the surface, over the path\'s top corner, its name in Inter',
	array( has( $card, 'border: 1px solid var( --wpcpm-f-ink )' ), has( $card, 'position: absolute' ), has( rc_rule( $css, '.wpcpm-climb__name {' ), 'font: 600 18px/24px var( --wpcpm-f-sans )' ), has( rc_rule( $css, '.wpcpm-climb__small {' ), 'text-transform: uppercase' ) ),
	array( true, true, true, true ) );
ck( 'the path is the brand, solid then dashed, the open nodes in the control line',
	array( has( rc_rule( $css, '.wpcpm-climb__done {' ), 'stroke: var( --wpcpm-f-brand )' ), has( rc_rule( $css, '.wpcpm-climb__ahead {' ), 'stroke-dasharray: 4 5' ), has( rc_rule( $css, '.wpcpm-climb__node circle {' ), 'stroke: var( --wpcpm-f-control )' ) ),
	array( true, true, true ) );
ck( 'with under 900px of main area the climb drops under the head as its card alone',
	array( has( rc_rule( $css, '.wpcpm-head--climb .wpcpm-climb {', '@container wpcpm-main ( max-width: 899.98px ) {' ), 'grid-column: 1 / -1' ), has( rc_rule( $css, '.wpcpm-climb__path {', '@container wpcpm-main ( max-width: 899.98px ) {' ), 'display: none' ), has( rc_rule( $css, '.wpcpm-climb__card {', '@container wpcpm-main ( max-width: 899.98px ) {' ), 'position: static' ) ),
	array( true, true, true ) );
$dot = rc_rule( $css, '.wpcpm-steps__dot {' );
ck( 'a dot is 9px, round, in the control line; done and current are filled, current ringed in the tint',
	array( has( $dot, 'height: 9px' ), has( $dot, 'border: 1.5px solid var( --wpcpm-f-control )' ), has( $dot, 'border-radius: 999px' ), has( rc_rule( $css, '.wpcpm-steps__dot--done,' ), 'background: var( --wpcpm-f-brand )' ), has( $css, "}\n\n.wpcpm-steps__dot--current {\n\tbox-shadow: 0 0 0 3px var( --wpcpm-f-brand-tint );" ) ),
	array( true, true, true, true, true ) );
ck( 'the dots are joined: dashed ahead, solid out of a done step', array( has( rc_rule( $css, '.wpcpm-steps__dot + .wpcpm-steps__dot::before {' ), 'border-top: 1.5px dashed var( --wpcpm-f-control )' ), has( rc_rule( $css, '.wpcpm-steps__dot--done + .wpcpm-steps__dot::before {' ), 'border-top-style: solid' ) ), array( true, true ) );
ck( 'the figure\'s bar is 4px of the soft line, filled with the brand', array( has( rc_rule( $css, '.wpcpm-figure__bar {' ), 'height: 4px' ), has( rc_rule( $css, '.wpcpm-figure__bar span {' ), 'background: var( --wpcpm-f-brand )' ) ), array( true, true ) );
ck( 'the small bar\'s track is 64px wide', has( rc_rule( $css, '.wpcpm-bar__track {' ), 'width: 64px' ), true );
ck( 'the date tile is boxed in the line, corners 2px, its day number in the serif', array( has( rc_rule( $css, '.wpcpm-date-tile {' ), 'border-radius: 2px' ), has( rc_rule( $css, '.wpcpm-date-tile__num {' ), 'font-family: var( --wpcpm-f-serif )' ) ), array( true, true ) );
ck( 'the callout is the brand tint, corners 2px, no edge', array( has( rc_rule( $css, '.wpcpm-callout {' ), 'background: var( --wpcpm-f-brand-tint )' ), has( rc_rule( $css, '.wpcpm-callout {' ), 'border-radius: 2px' ), has( rc_rule( $css, '.wpcpm-callout {' ), 'border-inline-start' ) ), array( true, true, false ) );
ck( 'in the narrow form a head\'s photo is 64px', has( $css, ".wpcpm-head--photo .wpcpm-face--96 {\n\t\theight: 64px;\n\t\twidth: 64px;" ), true );

// The Student Report Card's Log hours form is .wpcpm-hours in the same frame: the Mentor Report Card's hours card has a
// class of its own, so a frame rule meant for the card never reaches the form.
ck( 'no frame rule for all frames names .wpcpm-hours, the student\'s Log hours form', preg_match( '/(^|[\s,}])\.wpcpm-frame \.wpcpm-hours(?![a-z])/m', $css ), 0 );
ck( 'the Mentor Report Card\'s hours card has its own class', false !== strpos( $css, '.wpcpm-frame .wpcpm-hourscard {' ), true );
// Every block starts on the head's left edge (the concepts): the theme's 32px inset of a section and of the old Calls
// section is dropped inside the frame, by rules that outrank the theme's two classes.
ck( 'a Student Report Card section keeps no inline inset in the frame, by three classes', has( rc_rule( $css, '.wpcpm-frame.wpcpm-frame--student .wpcpm-student__section {' ), 'padding-inline: 0' ), true );
// The Mentor Report Card's Tools view is the sponsors' section, a .wpcpm-student__section: without its own rule the
// theme's 32px inset put its offers 32px right of the head and of every other view (owner's demo copy, 14 Dec 2026).
ck( 'a section on the Mentor Report Card keeps no inline inset in the frame either, in the same rule', false !== strpos( $css, ".wpcpm-frame.wpcpm-frame--mentor .wpcpm-student__section,\n.wpcpm-frame.wpcpm-frame--student .wpcpm-student__section {\n\tpadding-inline: 0;" ), true );
ck( 'the Calls agenda stands under the head with no hairline and no inset, by three classes', array( has( rc_rule( $css, '.wpcpm-frame .wpcpm-calls.wpcpm-calls--frame {' ), 'border-top: 0' ), has( rc_rule( $css, '.wpcpm-frame .wpcpm-calls.wpcpm-calls--frame {' ), 'padding: 0' ) ), array( true, true ) );
ck( 'under the hours card the editor\'s fold drops its schedule line, which the card already says', has( rc_rule( $css, '.wpcpm-frame .wpcpm-mentor--availability:has( .wpcpm-hourscard ) .wpcpm-availability__state {' ), 'display: none' ), true );
require_once dirname( __DIR__ ) . '/bin/ui/layout/dump.php';
ck( 'a Mentor Report Card suite is drawn on mentor and a Student Report Card suite on student', wpcpm_layout_suite_surface( 'bin/test-mentor-report-frame.php' ) . '|' . wpcpm_layout_suite_surface( 'bin/test-student-report-views.php' ) . '|' . wpcpm_layout_suite_surface( 'bin/test-report-card-frame.php' ), 'mentor|student|' );

echo "\n=== The head's Viewing as row and its narrow form ===\n";
$frame_css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/dashboard-frame.css' );
$hidden    = rc_rule( $frame_css, '.wpcpm-head__eyebrow {' );
ck( 'the page\'s name over the title is for a screen reader alone: out of the flow, clipped, never display: none', array( has( $hidden, 'position: absolute' ), has( $hidden, 'clip-path: inset( 50% )' ), has( $hidden, 'display: none' ) ), array( true, true, false ) );
$viewing_form = '<form class="wpcpm-ui-viewing" method="get" data-wpcpm-pick-submits><label class="wpcpm-ui-viewing__label" for="rc-sw">Viewing as mentor</label></form>';
$GLOBALS['support'] = array( 'mentor' );
$owned_viewing_head = $F::head(
	array(
		'frame_page' => 'mentor',
		'page_title' => 'Mentor Report Card',
		'title_html' => 'Example Mentor',
		'lede'       => 'Current and past students, with the notes on each.',
		'viewing'    => $viewing_form,
	)
);
ck(
	'head with viewing while the theme owns the page has the H1, then the title and the control in wpcpm-ui-head-row',
	has( $owned_viewing_head, '<div class="wpcpm-head__copy"><h1 class="wpcpm-head__eyebrow">Mentor Report Card</h1><div class="wpcpm-ui-head-row"><h2 class="wpcpm-head__title">Example Mentor</h2>' . $viewing_form . '</div><p class="wpcpm-head__lede">' ),
	true
);
$GLOBALS['support'] = array();
$bare_viewing_head  = $F::head(
	array(
		'frame_page' => 'mentor',
		'page_title' => 'Mentor Report Card',
		'title_html' => 'Example Mentor',
		'viewing'    => $viewing_form,
	)
);
ck(
	'head with viewing while the theme does not own the page has the title and the control in wpcpm-ui-head-row with no H1',
	array( substr_count( $bare_viewing_head, '<h1' ), has( $bare_viewing_head, '<div class="wpcpm-head__copy"><div class="wpcpm-ui-head-row"><h2 class="wpcpm-head__title">Example Mentor</h2>' . $viewing_form . '</div>' ) ),
	array( 0, true )
);
$GLOBALS['support'] = array( 'mentor' );
$empty_viewing_head = $F::head(
	array(
		'frame_page' => 'mentor',
		'page_title' => 'Mentor Report Card',
		'title_html' => 'Example Mentor',
		'viewing'    => '',
	)
);
ck(
	'head with empty viewing prints no wpcpm-ui-head-row',
	array( has( $empty_viewing_head, 'wpcpm-ui-head-row' ), has( $empty_viewing_head, '<div class="wpcpm-head__copy"><h1 class="wpcpm-head__eyebrow">Mentor Report Card</h1><h2 class="wpcpm-head__title">Example Mentor</h2>' ) ),
	array( false, true )
);
$parts_css          = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/parts.css' );
$narrow_frame_block = '@container wpcpm-main ( max-width: 799.98px ) {' . "\n\t.wpcpm-head__copy > .wpcpm-ui-head-row";
$narrow_parts_block = '@container wpcpm-main ( max-width: 799.98px ) {' . "\n\t.wpcpm-ui-head-row";
ck(
	'below 800px of main area the frame head-row rules put wpcpm-ui-viewing on its own full-width line after the title text and before the actions',
	array(
		has( rc_rule( $css, '.wpcpm-head__copy > .wpcpm-ui-head-row,', $narrow_frame_block ), 'display: contents' ),
		has( rc_rule( $css, '.wpcpm-head__copy > .wpcpm-ui-head-row .wpcpm-ui-viewing {', $narrow_frame_block ), 'order: 1' ),
		has( rc_rule( $css, '.wpcpm-head__copy > .wpcpm-ui-head-row ~ .wpcpm-head__actions {', $narrow_frame_block ), 'order: 2' ),
		has( rc_rule( $parts_css, '.wpcpm-ui-viewing,', $narrow_parts_block ), 'width: 100%' ),
	),
	array( true, true, true, true )
);

// A page with nothing to show for this account: the sentence under the frame's own top bar, never on a bare page.
$sentence           = '<div class="wpcpm-dashboard wpcpm-dashboard--notice"><p>Nothing here for this account.</p></div>';
$GLOBALS['support'] = array( 'student' );
$GLOBALS['user']    = new WP_User( 7 );
$GLOBALS['queued']  = array();
$notice             = WPCPM_Dashboard_Frame::notice( 'student', 'Student Report Card', $sentence );

ck( 'a notice in the frame asks for the frame\'s sheet and its script', array( in_array( 'style ' . WPCPM_Dashboard_Frame::STYLE, $GLOBALS['queued'], true ), in_array( 'script ' . WPCPM_Dashboard_Frame::SCRIPT, $GLOBALS['queued'], true ) ), array( true, true ) );
ck( 'a notice on a page the theme leaves to the frame holds the site\'s name, the Homepage link, Log out once, the page\'s one H1 and the sentence unchanged',
	array( has( $notice, 'wpcpm-frame__brand' ), has( $notice, 'wpcpm-frame__home' ), substr_count( $notice, 'action=logout' ), substr_count( $notice, '<h1' ), has( $notice, '<h1 class="wpcpm-head__title">Student Report Card</h1>' ), substr_count( $notice, $sentence ) ),
	array( true, true, 1, 1, true, 1 )
);
ck( 'the site\'s name is the same in every language: no word of it goes to a translator',
	array( has( $notice, '"><b>Education</b> Directory</a>' ), preg_match( "/__\\( '(Education|Directory)'/", (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-wpcpm-dashboard-frame.php' ) ) ),
	array( true, 0 )
);
ck( 'and no menu, no Menu button, no Ask box, nothing that names a menu that is not there',
	array( has( $notice, 'wpcpm-frame__menu' ), has( $notice, 'aria-controls' ), has( $notice, 'wpcpm-frame__ask' ), has( $notice, '<script' ) ),
	array( false, false, false, false )
);
ck( 'its root is the frame\'s, with the one-column class, and every element it opens is closed',
	array( has( $notice, 'class="wpcpm-frame wpcpm-frame--student wpcpm-frame--bare' ), substr_count( $notice, '<div' ) === substr_count( $notice, '</div>' ) ),
	array( true, true )
);
$GLOBALS['site_header'] = true;
$under_header           = WPCPM_Dashboard_Frame::notice( 'student', 'Student Report Card', $sentence );
$GLOBALS['site_header'] = false;
ck( 'under the site\'s own header a notice has no bar of its own, and keeps the one H1 and the sentence',
	array( has( $under_header, 'wpcpm-frame__bar' ), has( $under_header, 'action=logout' ), substr_count( $under_header, '<h1' ), substr_count( $under_header, $sentence ), substr_count( $under_header, '<div' ) === substr_count( $under_header, '</div>' ) ),
	array( false, false, 1, 1, true )
);
$GLOBALS['user'] = null;
$notice          = WPCPM_Dashboard_Frame::notice( 'student', 'Student Report Card', $sentence );
ck( 'signed out: the bar without an account menu', array( has( $notice, 'wpcpm-frame__brand' ), has( $notice, 'wpcpm-frame__account' ), has( $notice, 'action=logout' ) ), array( true, false, false ) );
$GLOBALS['support'] = array( 'administrator' );
$GLOBALS['queued']  = array();
ck( 'on a page the theme draws a header for, the notice is the caller\'s own markup, byte for byte, and nothing is asked for', array( WPCPM_Dashboard_Frame::notice( 'student', 'Student Report Card', $sentence ), $GLOBALS['queued'] ), array( $sentence, array() ) );
$GLOBALS['support'] = array();

$frame_css = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/dashboard-frame.css' );
ck( 'the one-column class gives the main area the whole width', 1 === preg_match( '/\.wpcpm-frame--bare \.wpcpm-frame__body \{\s*grid-template-columns: minmax\( 0, 1fr \);\s*\}/', $frame_css ) );

// Each dashboard's own suite draws its notices for real (stubs/frame-notice.php); here, that each has one way out.
foreach ( array( 'students' => 'student', 'mentors' => 'mentor', 'institutions' => 'institution', 'sponsors' => 'sponsor', 'administrators' => 'administrator' ) as $board => $own ) {
	$source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-' . $board . '-dashboard.php' );
	$body   = preg_match( '/private static function notice\( .*?\n\t\}\n/s', $source, $m ) ? $m[0] : '';
	$named  = 1 === preg_match( '/return WPCPM_Dashboard_Frame::notice\( (self::FRAME_PAGE|\'[a-z]+\'), self::title\(\), \$html \. \'<\/div>\' \);/', $body, $m ) ? $m[1] : '';
	$named  = 'self::FRAME_PAGE' === $named ? ( 1 === preg_match( '/const FRAME_PAGE\s*= (\'[a-z]+\');/', $source, $m ) ? $m[1] : '' ) : $named;
	ck( 'the ' . $board . ' page\'s notice goes through the frame, under that page\'s own name', array( substr_count( $body, 'return ' ), $named ), array( 1, '\'' . $own . '\'' ) );
}

echo "\n" . ( $fail ? "$fail of $checks checks failed" : "all $checks checks passed" ) . "\n";
exit( $fail ? 1 : 0 );
