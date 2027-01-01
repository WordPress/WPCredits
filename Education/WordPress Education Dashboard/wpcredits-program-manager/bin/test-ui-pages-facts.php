<?php
/**
 * WPCPM_UI::pages() and WPCPM_UI::facts(): the row of links to the pages one record is split into, and the facts of a
 * record side by side (short pages, 1.123.143).
 *
 * What each block pins, and why:
 *
 * - **The pages are links in a named nav**: a list of links, each to an address of its own, so a page can be opened in a
 *   new tab, sent, printed and gone back to. Only the page shown carries `aria-current="page"`. A page that holds a list
 *   shows how many, 0 too; one that does not shows nothing.
 * - **The facts are a description list**: a name and its value in a group each, in the order given. A value that is not
 *   there is said in words, never left blank, so nobody reads a gap as a fault of the page.
 * - **A link to a part of another page goes there**: emails sent before a page was split name the view and the part, never
 *   the page. The row names the parts each page holds, and dashboard-open.js moves to the right one (run in node).
 * - **Everything printed is escaped**: only a fact's `html` is printed as given, which its caller escaped.
 * - **The sheet**: both parts between their own marker comments, on the parts' own colors; the page shown is told by its
 *   underline and its ink, not by a color alone; a link is 44px high, for a thumb; two facts stand side by side on a
 *   phone.
 *
 * Run: php bin/test-ui-pages-facts.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['admin'] = false;

function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return esc_html( $s ); }
// WordPress's own: a text area's value is escaped whole, a typed-out entity included, where esc_html() leaves an
// entity as it is and the box would show the character instead of what was typed. Recorded, so a check can ask
// which one a box's value went through.
function esc_textarea( $s ) { $GLOBALS['esc_textarea'][] = (string) $s; return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) {
	$url = str_replace( ' ', '%20', ltrim( (string) $url ) );
	$url = (string) preg_replace( '|[^a-z0-9-~+_.?#=!&;,/:%@$\|*\'()\[\]\\x80-\\xff]|i', '', $url );
	return str_replace( array( '&', "'" ), array( '&#038;', '&#039;' ), $url );
}
function is_admin() { return $GLOBALS['admin']; }
function __( $s ) { return $s; }
function esc_html__( $s ) { return esc_html( $s ); }
// WordPress formats a count for the site's language; the stand-in is the English one, a comma between thousands.
function number_format_i18n( $number, $decimals = 0 ) { return number_format( (float) $number, (int) $decimals ); }

require_once __DIR__ . '/../includes/class-wpcpm-icons.php';
require_once __DIR__ . '/../includes/class-wpcpm-form-errors.php';
require_once __DIR__ . '/../includes/class-wpcpm-ui.php';

$fail   = 0;
$checks = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $checks;
	++$checks;
	$ok = $actual === $expected;
	if ( ! $ok ) {
		$fail++;
	}
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		echo '     expected: ' . var_export( $expected, true ) . "\n     actual:   " . var_export( $actual, true ) . "\n";
	}
}

/** A part's markup, or '' while the method is not there, so every check below reads as a failure rather than a stop. */
function part( $method, array $args ) {
	return method_exists( 'WPCPM_UI', $method ) ? WPCPM_UI::$method( $args ) : '';
}

// ------------------------------------------------------------------ the pages
echo "--- pages(): links in a named nav, the one shown marked\n";
$pages = array(
	'label' => 'Harbor <b>Example</b> Hosting',
	'items' => array(
		array( 'label' => 'Overview', 'href' => 'https://example.org/?a=1&b=2', 'current' => true ),
		array( 'label' => 'Accounts & people', 'href' => 'https://example.org/?p=accounts', 'count' => 0 ),
		array( 'label' => 'Offers', 'href' => 'https://example.org/?p=offers', 'count' => 1250 ),
	),
);
ck(
	'the whole row, as printed',
	part( 'pages', $pages ),
	'<nav class="wpcpm-ui-pages" aria-label="Harbor &lt;b&gt;Example&lt;/b&gt; Hosting"><ul role="list">'
	. '<li><a href="https://example.org/?a=1&#038;b=2" aria-current="page">Overview</a></li>'
	. '<li><a href="https://example.org/?p=accounts">Accounts &amp; people <span class="wpcpm-ui-count">0</span></a></li>'
	. '<li><a href="https://example.org/?p=offers">Offers <span class="wpcpm-ui-count">1,250</span></a></li>'
	. '</ul></nav>'
);
$none = $pages;
unset( $none['items'][0]['current'] );
ck( 'with no page marked as shown, none is', array( '' !== part( 'pages', $none ), substr_count( part( 'pages', $none ), 'aria-current' ) ), array( true, 0 ) );
$held                          = $pages;
$held['items'][1]['anchors'] = array( 'wpcpm-people', 'wpcpm-"x' );
ck( 'a link names the parts its page holds, for a link to one of them that names no page', false !== strpos( part( 'pages', $held ), '<a href="https://example.org/?p=accounts" data-wpcpm-anchors="wpcpm-people wpcpm-&quot;x">' ), true );
ck( 'one page alone needs no row', part( 'pages', array( 'label' => 'X', 'items' => array( $pages['items'][0] ) ) ), '' );

// ------------------------------------------------------------------ a link to a part of another page
echo "--- a link to a part that stands on another page (bin/js/pages-anchors.js)\n";
$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );
if ( '' === $node ) {
	echo "skip the script was not run: node is not on the path\n";
} else {
	exec( escapeshellarg( $node ) . ' ' . escapeshellarg( __DIR__ . '/js/pages-anchors.js' ) . ' ' . escapeshellarg( __DIR__ . '/../assets/js/dashboard-open.js' ) . ' 2>&1', $said, $ended );
	echo implode( "\n", $said ) . "\n";
	ck( 'every scenario of the script holds', array( $ended, count( preg_grep( '/^ok   /', $said ) ) ), array( 0, 7 ) );
}

// ------------------------------------------------------------------ the facts
echo "--- facts(): a description list, in the order given\n";
$facts = array(
	array( 'label' => 'Contact <i>person</i>', 'value' => 'Jo & Example' ),
	array( 'label' => 'Term ends', 'value' => '  ' ),
	array( 'label' => 'Last day', 'value' => '', 'none' => 'No last day' ),
	array( 'label' => 'Link', 'html' => '<a href="https://harbor.example.org">harbor</a>' ),
	array( 'label' => 'Notes', 'value' => 'Two lines', 'wide' => true ),
	array( 'label' => 'Codes left', 'value' => '0' ),
);
ck(
	'the whole list, as printed: names and values escaped, a missing one said in words, 0 a value like any other',
	part( 'facts', $facts ),
	'<dl class="wpcpm-ui-facts">'
	. '<div><dt>Contact &lt;i&gt;person&lt;/i&gt;</dt><dd>Jo &amp; Example</dd></div>'
	. '<div><dt>Term ends</dt><dd class="wpcpm-ui-facts__none">Not recorded</dd></div>'
	. '<div><dt>Last day</dt><dd class="wpcpm-ui-facts__none">No last day</dd></div>'
	. '<div><dt>Link</dt><dd><a href="https://harbor.example.org">harbor</a></dd></div>'
	. '<div class="wpcpm-ui-facts__wide"><dt>Notes</dt><dd>Two lines</dd></div>'
	. '<div><dt>Codes left</dt><dd>0</dd></div>'
	. '</dl>'
);
ck( 'a typed line break stays one', false !== strpos( part( 'facts', array( array( 'label' => 'Notes', 'value' => "One\nTwo" ) ) ), "One<br />\nTwo" ), true );
ck( 'no fact, no list', part( 'facts', array() ), '' );

// ------------------------------------------------------------------ the sheet
echo "--- parts.css\n";
$css  = (string) file_get_contents( __DIR__ . '/../assets/css/parts.css' );
$find = static function ( $name ) use ( $css ) {
	$open  = '/* ---------- ' . $name . ': from here ---------- */';
	$close = '/* ---------- ' . $name . ': to here ---------- */';
	$from  = strpos( $css, $open );
	$to    = strpos( $css, $close );
	return 1 === substr_count( $css, $open ) && 1 === substr_count( $css, $close ) && $from < $to ? (string) preg_replace( '#/\*.*?\*/#s', '', substr( $css, $from + strlen( $open ), $to - $from - strlen( $open ) ) ) : '';
};
$rule = static function ( $bare, $selector ) {
	return preg_match( '/(?:^|[{}])\s*' . preg_quote( $selector, '/' ) . '\s*\{([^}]*)\}/', $bare, $m ) ? (string) preg_replace( '/\s+/', ' ', trim( $m[1] ) ) : '';
};
foreach ( array( 'pages' => 'The pages of one record (short pages)', 'facts' => 'The facts of a record, side by side (short pages)' ) as $part => $name ) {
	$bare = $find( $name );
	preg_match_all( '/([^{}]+)\{/', $bare, $m );
	$strays = array_values( array_filter( array_map( 'trim', $m[1] ), static function ( $head ) use ( $part ) { return 0 !== strpos( $head, chr( 64 ) ) && 1 !== preg_match( '/^(\.wpcpm-wrap )?\.wpcpm-ui-' . $part . '/', $head ); } ) );
	ck( "$part: its rules stand between its two markers, style its own classes, on the parts' colors, with no !important", array( '' !== $bare, $strays, preg_match( '/#[0-9a-f]{3}/i', $bare ), false === strpos( $bare, '!important' ) ), array( true, array(), 0, true ) );
}
$bare = $find( 'The pages of one record (short pages)' );
// Phones and looks, point 9: where a row of tabs needs more lines they are shared out evenly, so no tab stands alone on
// the last, and each line has the row's hairline under it, so the shown tab's own line never floats over another line of
// tabs. Two or three tabs stay on one line, their words breaking in the tab. bin/test-ui-layout.php draws them on a phone.
ck( 'the row wraps, so no page is ever out of view, and its lines are balanced', array( false === strpos( $bare, 'flex-wrap: nowrap' ), 1 === preg_match( '/text-wrap: balance;/', $rule( $bare, '.wpcpm-ui-pages > ul' ) ) ), array( true, true ) );
ck( '  two or three tabs stand on one line as long as their longest words fit side by side', array( $rule( $bare, '.wpcpm-ui-pages > ul:not( :has( > :nth-child( 4 ) ) )' ), $rule( $bare, '.wpcpm-ui-pages > ul:not( :has( > :nth-child( 4 ) ) ) > li' ) ), array( 'display: flex; flex-wrap: wrap; column-gap: min( var( --wpcpm-f-apart ), 6% );', 'flex: 1 1 auto; max-width: max-content; width: min-content;' ) );
ck( '  every line of tabs has its hairline, on the last pixel of the 44 a line is high, and 8px under it', array( 1 === preg_match( '/background: repeating-linear-gradient\( to bottom, transparent 0 43px, var\( --wpcpm-f-line \) 43px 44px, transparent 44px 52px \);/', $rule( $bare, '.wpcpm-ui-pages > ul' ) ), false === strpos( $rule( $bare, '.wpcpm-ui-pages' ), 'border-bottom' ) ), array( true, true ) );
ck( 'a link is 44px high, 8px over the next line of links', array( false !== strpos( $rule( $bare, '.wpcpm-ui-pages a' ), 'min-height: 44px;' ), false !== strpos( $rule( $bare, '.wpcpm-ui-pages a' ), 'margin-bottom: 8px;' ), false !== strpos( $rule( $bare, '.wpcpm-ui-pages > ul' ), 'margin: 0 0 -8px;' ) ), array( true, true, true ) );
$shown = $rule( $bare, '.wpcpm-ui-pages a[aria-current="page"]' );
ck( 'the page shown has an underline of its own, not a color alone', array( false !== strpos( $shown, 'border-bottom-color: var( --wpcpm-f-ink );' ), false !== strpos( $shown, 'color: var( --wpcpm-f-ink );' ) ), array( true, true ) );
ck( 'a link has the focus ring', false !== strpos( $rule( $bare, '.wpcpm-ui-pages a:focus-visible' ), 'outline: 2px solid var( --wpcpm-f-brand );' ), true );
$bare = $find( 'The facts of a record, side by side (short pages)' );
ck( 'as many facts side by side as fit, four at most, two on a phone of 375px, never wider than the page, and no query', array( false !== strpos( $rule( $bare, '.wpcpm-ui-facts' ), 'grid-template-columns: repeat( auto-fill, minmax( min( max( 150px, 22% ), 100% ), 1fr ) );' ), false === strpos( $bare, '@' ) ), array( true, true ) );
ck( 'a long address breaks in its column instead of widening it', array( false !== strpos( $rule( $bare, '.wpcpm-ui-facts dd' ), 'overflow-wrap: break-word;' ), false !== strpos( $rule( $bare, '.wpcpm-ui-facts > div' ), 'min-width: 0;' ) ), array( true, true ) );
ck( 'a long one takes the whole line', false !== strpos( $rule( $bare, '.wpcpm-ui-facts > .wpcpm-ui-facts__wide' ), 'grid-column: 1 / -1;' ), true );

if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'Pages of one record', part( 'pages', $pages ), 'administrator' );
	// The rows of tabs of the Track Builder, of a sponsor's record, of Settings and of Emails, each with its second page shown.
	foreach ( array(
		'Five pages'  => array( 'Track', 'Questions', 'Preview', 'Publish', 'History' ),
		'Six pages'   => array( 'Overview', 'Record', 'Accounts', 'Agreement', 'Reports', 'Offers' ),
		'Nine pages'  => array( 'Public forms', 'Who is emailed', 'Students', 'Mentors', 'Institutions', 'Areas', 'Sponsors', 'Need help? and AI Mentor', 'Site checks' ),
		'Three pages' => array( 'Email texts', 'Email log', 'Signature and footer' ),
	) as $kept => $names ) {
		wpcpm_layout_keep( $kept, part( 'pages', array( 'label' => $kept, 'items' => array_map( static function ( $name, $at ) { return array( 'label' => $name, 'href' => '#', 'current' => 1 === $at, 'count' => in_array( $name, array( 'Questions', 'Accounts', 'Reports', 'Offers' ), true ) ? 12 : null ); }, $names, array_keys( $names ) ) ) ), 'administrator' );
	}
	wpcpm_layout_keep( 'Facts side by side', part( 'facts', $facts ), 'administrator' );
}

echo "\n" . ( $fail ? "$fail of $checks checks failed" : "all $checks checks passed" ) . "\n";
exit( $fail ? 1 : 0 );
