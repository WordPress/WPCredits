<?php
/**
 * WPCPM_UI::filter() and WPCPM_UI::search(): the filter with counts, the search field, and the bar the two sit in
 * (parts design 2.9, 3.3).
 *
 * What each block pins, and why:
 *
 * - **The filter is a named group of links**: one `div.wpcpm-ui-filter` with `role="group"` and the group's name for a
 *   screen reader ("Show" when the caller gives none); its items in the order given, each a link with its address
 *   escaped, its key as `data-wpcpm-filter`, its words, then its count chip with the count as WordPress formats a
 *   number. Only the current item carries the current class and `aria-current="page"`, and with none current no
 *   item does.
 * - **No pipes**: the items are set apart by room, never by a separator character.
 * - **An item with no address** is a `span` with the same classes, its words and its chip.
 * - **Everything printed is escaped**: markup in a label and a quote in an address come out as entities; a name in
 *   another script comes out byte for byte.
 * - **The in-place filter is not built**: `in_place` is not read, so the same items draw the same links with it.
 * - **The sheet**: every rule the filter and the bar add sits between their two marker comments in parts.css, styles
 *   only the filter's, the count chip's and the bar's own classes (the wp-admin side scoped under `.wpcpm-wrap`, as
 *   every part's is), sets no `!important`, and leaves the fold head's count, which shares the chip's class, as it was.
 * - **The search is the field part and a secondary submit**: one `div.wpcpm-ui-search` holding exactly what
 *   WPCPM_UI::field() draws for a search box (so its label over the box, the label's `for` and the box's id, its
 *   escaping and its states are the field's own), then, only where the caller names a button, exactly what
 *   WPCPM_UI::button() draws for a secondary submit with those words. It prints no form: the caller's form holds it.
 * - **The search's sheet**: its rules sit between their own two marker comments, style only the search's wrapper and
 *   what it holds, set no `!important`, and leave the box's look (its border, its 40px, its hover and its focus ring)
 *   to the field's rules: the box 320px, the button 12px after it, bottoms aligned; on a phone, and while the main
 *   area is under 800px, the box fills the line beside its button.
 * - **The layout harness** keeps the Students view's seven items as a filter alone, the seven inside a bar beside the
 *   search with its button, two items beside the search, and a long label and a long button ("Bar: long words"), on
 *   the Administrator Dashboard (bin/test-ui-layout.php draws them at every width and measures where the search's
 *   label, box and button sit).
 *
 * Run: php bin/test-ui-filter-search.php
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

/** The filter's markup, or '' while the method is not there, so every check below reads as a failure rather than a stop. */
function filter_html( array $args ) {
	return method_exists( 'WPCPM_UI', 'filter' ) ? WPCPM_UI::filter( $args ) : '';
}

/** Every match of a pattern in the markup, the first group of each. */
function all_of( $pattern, $html ) {
	return preg_match_all( $pattern, (string) $html, $m ) ? $m[1] : array();
}

// ------------------------------------------------------------------ three items, the second current
echo "--- three links, the second current\n";
$three = array(
	'label' => 'Show',
	'items' => array(
		array( 'key' => 'current', 'label' => 'Current', 'count' => 3, 'href' => 'https://example.org/admin/?view=students&state=current' ),
		array( 'key' => 'paused', 'label' => 'Paused', 'count' => 1250, 'href' => 'https://example.org/admin/?view=students&state=paused', 'current' => true ),
		array( 'key' => 'left', 'label' => 'Left', 'count' => 0, 'href' => 'https://example.org/admin/?view=students&state=left' ),
	),
);
$h = filter_html( $three );
ck( 'one group, named Show for a screen reader', substr_count( $h, '<div class="wpcpm-ui-filter" role="group" aria-label="Show">' ), 1 );
ck( 'and it closes once, at the end', array( substr_count( $h, '</div>' ), substr( $h, -6 ) ), array( 1, '</div>' ) );
ck( 'three links, in the order given', all_of( '/<a [^>]*data-wpcpm-filter="([^"]*)"/', $h ), array( 'current', 'paused', 'left' ) );
ck( 'each address escaped', all_of( '/<a [^>]*href="([^"]*)"/', $h ), array( 'https://example.org/admin/?view=students&#038;state=current', 'https://example.org/admin/?view=students&#038;state=paused', 'https://example.org/admin/?view=students&#038;state=left' ) );
ck( 'only the second carries the current class', all_of( '/<a class="([^"]*)"/', $h ), array( 'wpcpm-ui-filter__item', 'wpcpm-ui-filter__item wpcpm-ui-filter__item--current', 'wpcpm-ui-filter__item' ) );
ck( 'and aria-current="page", once', array( substr_count( $h, 'aria-current' ), 1 === preg_match( '/<a [^>]*aria-current="page"[^>]*data-wpcpm-filter="paused"/', $h ) ), array( 1, true ) );
ck( 'the chips read 3, 1,250 and 0', all_of( '/<span class="wpcpm-ui-count">([^<]*)<\/span>/', $h ), array( '3', '1,250', '0' ) );
ck( 'each link holds its words in their own span, a space, then its chip', all_of( '/<a [^>]*><span class="wpcpm-ui-filter__label">([^<]*)<\/span> <span class="wpcpm-ui-count">/', $h ), array( 'Current', 'Paused', 'Left' ) );
ck(
	'the whole markup',
	$h,
	'<div class="wpcpm-ui-filter" role="group" aria-label="Show">'
	. '<a class="wpcpm-ui-filter__item" href="https://example.org/admin/?view=students&#038;state=current" data-wpcpm-filter="current"><span class="wpcpm-ui-filter__label">Current</span> <span class="wpcpm-ui-count">3</span></a>'
	. '<a class="wpcpm-ui-filter__item wpcpm-ui-filter__item--current" href="https://example.org/admin/?view=students&#038;state=paused" aria-current="page" data-wpcpm-filter="paused"><span class="wpcpm-ui-filter__label">Paused</span> <span class="wpcpm-ui-count">1,250</span></a>'
	. '<a class="wpcpm-ui-filter__item" href="https://example.org/admin/?view=students&#038;state=left" data-wpcpm-filter="left"><span class="wpcpm-ui-filter__label">Left</span> <span class="wpcpm-ui-count">0</span></a>'
	. '</div>'
);
ck( 'with no label the group is named Show', 1 === preg_match( '/^<div class="wpcpm-ui-filter" role="group" aria-label="Show">/', filter_html( array( 'items' => $three['items'] ) ) ), true );

// ------------------------------------------------------------------ no pipes
echo "--- no separator between the items\n";
ck( 'no | anywhere in the markup', array( '' !== $h, false === strpos( $h, '|' ) ), array( true, true ) );

// ------------------------------------------------------------------ an item with no address
echo "--- an item with no address\n";
$plain = filter_html( array( 'items' => array( array( 'key' => 'all', 'label' => 'All', 'count' => 12 ) ) ) );
ck( 'is a span with the item\'s class, its words and its chip', $plain, '<div class="wpcpm-ui-filter" role="group" aria-label="Show"><span class="wpcpm-ui-filter__item" data-wpcpm-filter="all"><span class="wpcpm-ui-filter__label">All</span> <span class="wpcpm-ui-count">12</span></span></div>' );
ck( 'and no link', array( '' !== $plain, false === strpos( $plain, '<a ' ) ), array( true, true ) );
$plain_current = filter_html( array( 'items' => array( array( 'key' => 'all', 'label' => 'All', 'count' => 12, 'current' => true ) ) ) );
ck( 'a current one keeps the same classes and mark', 1 === preg_match( '/^<div[^>]*><span class="wpcpm-ui-filter__item wpcpm-ui-filter__item--current" aria-current="page" data-wpcpm-filter="all"><span class="wpcpm-ui-filter__label">All<\/span> /', $plain_current ), true );

// ------------------------------------------------------------------ escaping
echo "--- everything printed is escaped\n";
$esc = filter_html(
	array(
		'label' => 'Show "these"',
		'items' => array(
			array( 'key' => 'k"<x>', 'label' => '<b>', 'count' => 2, 'href' => 'https://example.org/?q="x"' ),
			array( 'key' => 'polish', 'label' => 'Źdźbło Łąkowe', 'count' => 4, 'href' => 'https://example.org/?s=1' ),
			array( 'key' => 'arabic', 'label' => 'الواحة الخضراء', 'count' => 5, 'href' => 'https://example.org/?s=2' ),
		),
	)
);
ck( 'markup in a label comes out as entities', array( false !== strpos( $esc, '><span class="wpcpm-ui-filter__label">&lt;b&gt;</span> <span class="wpcpm-ui-count">' ), false === strpos( $esc, '<b>' ) ), array( true, true ) );
ck( 'a quote in an address does not end the attribute', array( 1 === preg_match( '/href="[^"]*"/', $esc ), false === strpos( $esc, '?q="x"' ) ), array( true, true ) );
ck( 'the key and the group\'s name are escaped', array( false !== strpos( $esc, 'data-wpcpm-filter="k&quot;&lt;x&gt;"' ), false !== strpos( $esc, 'aria-label="Show &quot;these&quot;"' ) ), array( true, true ) );
ck( 'a Polish name byte for byte inside its link', false !== strpos( $esc, 'data-wpcpm-filter="polish"><span class="wpcpm-ui-filter__label">Źdźbło Łąkowe</span> <span class="wpcpm-ui-count">4</span></a>' ), true );
ck( 'an Arabic name byte for byte inside its link', false !== strpos( $esc, 'data-wpcpm-filter="arabic"><span class="wpcpm-ui-filter__label">الواحة الخضراء</span> <span class="wpcpm-ui-count">5</span></a>' ), true );

// ------------------------------------------------------------------ none current
echo "--- no item current\n";
$none = $three;
unset( $none['items'][1]['current'] );
$none_html = filter_html( $none );
ck( 'no aria-current anywhere, and no current class', array( '' !== $none_html, false === strpos( $none_html, 'aria-current' ), false === strpos( $none_html, '--current' ) ), array( true, true, true ) );

// ------------------------------------------------------------------ in_place is not read
echo "--- the in-place filter is not built\n";
ck( 'in_place true draws the same links as without it', array( '' !== $h, filter_html( $three + array( 'in_place' => true ) ) === $h ), array( true, true ) );

// ------------------------------------------------------------------ the sheet
echo "--- parts.css\n";
$css   = (string) file_get_contents( __DIR__ . '/../assets/css/parts.css' );
$open  = '/* ---------- The filter with counts, and the bar it sits in (design 2.9): from here ---------- */';
$close = '/* ---------- The filter with counts, and the bar it sits in: to here ---------- */';
$from  = strpos( $css, $open );
$to    = strpos( $css, $close );
ck( 'the filter\'s and the bar\'s rules sit between their two marker comments, once each', array( substr_count( $css, $open ), substr_count( $css, $close ), false !== $from && false !== $to && $from < $to ), array( 1, 1, true ) );
$block = false !== $from && false !== $to ? substr( $css, $from + strlen( $open ), $to - $from - strlen( $open ) ) : '';
// The block without its comments, its at-rules' heads kept apart from the rules they hold.
$bare      = (string) preg_replace( '#/\*.*?\*/#s', '', $block );
$selectors = array();
if ( preg_match_all( '/([^{}]+)\{/', $bare, $sm ) ) {
	foreach ( $sm[1] as $head ) {
		$head = trim( $head );
		// An at-rule's head (the media queries), not a selector.
		if ( 0 === strpos( $head, chr( 64 ) ) ) {
			continue;
		}
		foreach ( explode( ',', $head ) as $sel ) {
			$selectors[] = trim( (string) preg_replace( '/\s+/', ' ', $sel ) );
		}
	}
}
ck( 'the block holds rules', count( $selectors ) > 10, true );
$strays = array_values(
	array_filter(
		$selectors,
		static function ( $sel ) {
			// The wp-admin side of a part is scoped under .wpcpm-wrap, as every part's is (design 3.1).
			$own = (string) preg_replace( '/^\.wpcpm-wrap /', '', $sel );
			return 1 !== preg_match( '/^\.wpcpm-ui-(filter|count|bar)(?![a-z0-9-])|^\.wpcpm-ui-filter__/', $own );
		}
	)
);
ck( 'every selector starts with .wpcpm-ui-filter, .wpcpm-ui-count or .wpcpm-ui-bar', array( count( $selectors ) > 10, $strays ), array( true, array() ) );
ck( 'none sets !important', array( '' !== $block, false === strpos( $block, '!important' ) ), array( true, true ) );
ck( 'the chip is styled inside the filter only: the fold head\'s count, which shares its class, is left as it was', array( count( $selectors ) > 10, array_values( array_filter( $selectors, static function ( $sel ) { return 1 === preg_match( '/^(\.wpcpm-wrap )?\.wpcpm-ui-count/', $sel ); } ) ) ), array( true, array() ) );
$rule = static function ( $selector ) use ( $bare ) {
	// The rule whose selector list holds the selector, alone or among others.
	return preg_match( '/(?:^|\}|,)\s*' . preg_quote( $selector, '/' ) . '\s*(?:,[^{}]*)?\{([^}]*)\}/', $bare, $m ) ? (string) preg_replace( '/\s+/', ' ', trim( $m[1] ) ) : '';
};
ck( 'the items stand 4px apart, left-aligned', array( false !== strpos( $rule( '.wpcpm-ui-filter' ), 'gap: 4px;' ), false !== strpos( $rule( '.wpcpm-ui-filter' ), 'justify-content: flex-start;' ) ), array( true, true ) );
$item = $rule( '.wpcpm-ui-filter__item' );
ck( 'an item: 500 13px/20px Blueberry, 32px high, padding 5px 10px, a transparent 1px border, 2px corners, no underline at rest', array( false !== strpos( $item, 'font: 500 13px/20px var( --wpcpm-f-sans );' ), false !== strpos( $item, 'color: var( --wpcpm-f-brand );' ), false !== strpos( $item, 'min-height: 32px;' ), false !== strpos( $item, 'padding: 5px 10px;' ), false !== strpos( $item, 'border: 1px solid transparent;' ), false !== strpos( $item, 'border-radius: 2px;' ), false !== strpos( $item, 'text-decoration: none;' ) ), array_fill( 0, 7, true ) );
$hover = $rule( '.wpcpm-ui-filter__item:hover' );
ck( 'on hover the item turns the quiet button\'s hover color and sets no underline of its own, so the count is never underlined', array( false !== strpos( $hover, 'color: var( --wpcpm-f-primary-hover );' ), false !== strpos( $hover, 'text-decoration: none;' ), false === strpos( $hover, 'underline' ) ), array( true, true, true ) );
$label_hover = $rule( '.wpcpm-ui-filter__item:hover .wpcpm-ui-filter__label' );
ck( 'the words alone are underlined on hover, 3px under them as every underline of the parts is', array( false !== strpos( $label_hover, 'text-decoration: underline;' ), false !== strpos( $label_hover, 'text-underline-offset: 3px;' ) ), array( true, true ) );
ck( 'the current one stays ink on hover', false !== strpos( $rule( '.wpcpm-ui-filter__item--current:hover' ), 'color: var( --wpcpm-f-ink );' ), true );
$focus = $rule( '.wpcpm-ui-filter__item:focus-visible' );
ck( 'the focus ring: a 2px solid Blueberry outline, 2px off the box', array( false !== strpos( $focus, 'outline: 2px solid var( --wpcpm-f-brand );' ), false !== strpos( $focus, 'outline-offset: 2px;' ) ), array( true, true ) );
$cur = $rule( '.wpcpm-ui-filter__item--current' );
ck( 'the current one: the Blueberry tint, its border, ink words, 600', array( false !== strpos( $cur, 'background: var( --wpcpm-f-brand-tint );' ), false !== strpos( $cur, 'border-color: var( --wpcpm-f-brand-border );' ), false !== strpos( $cur, 'color: var( --wpcpm-f-ink );' ), false !== strpos( $cur, 'font-weight: 600;' ) ), array( true, true, true, true ) );
$chip = $rule( '.wpcpm-ui-filter .wpcpm-ui-count' );
ck( 'the chip: #f6f6f6, a 1px #e6e6e6 border, fully round, 12px 500, 20px high, at least 20px wide, padding 0 6px, 8px after its words', array( false !== strpos( $chip, 'background: var( --wpcpm-f-neutral );' ), false !== strpos( $chip, 'border: 1px solid var( --wpcpm-f-line );' ), false !== strpos( $chip, 'border-radius: 999px;' ), false !== strpos( $chip, 'font: 500 12px/18px var( --wpcpm-f-sans );' ), false !== strpos( $chip, 'height: 20px;' ), false !== strpos( $chip, 'min-width: 20px;' ), false !== strpos( $chip, 'padding: 0 6px;' ), false !== strpos( $chip, 'margin-inline-start: 8px;' ) ), array_fill( 0, 8, true ) );
ck( 'in wp-admin the filter takes WordPress\'s face', array( false !== strpos( $rule( '.wpcpm-wrap .wpcpm-ui-filter__item' ), 'font-family: inherit;' ), false !== strpos( $rule( '.wpcpm-wrap .wpcpm-ui-filter .wpcpm-ui-count' ), 'font-family: inherit;' ) ), array( true, true ) );
$bar = $rule( '.wpcpm-ui-bar' );
ck( 'the bar: lines that wrap, the rhythm\'s gap between them, a block above and a gap under, and no rule that would set the search at the right or align it to the filter\'s bottom', array( false !== strpos( $bar, 'display: flex;' ), false !== strpos( $bar, 'flex-wrap: wrap;' ), false === strpos( $bar, 'align-items' ), false === strpos( $bar, 'justify-content' ), false !== strpos( $bar, 'gap: var( --wpcpm-f-gap ) var( --wpcpm-f-apart );' ), false !== strpos( $bar, 'margin: var( --wpcpm-f-block ) 0 var( --wpcpm-f-gap );' ) ), array_fill( 0, 6, true ) );
// The three tokens are set once in the whole sheet, on the front end's roots and on wp-admin's alike, to 12px, 24px and
// 16px: so the bar stands 12px and 24px apart, 16px above and 12px under, on both faces.
$tokens = array();
foreach ( array( 'gap', 'apart', 'block' ) as $token ) {
	$tokens[ $token ] = preg_match_all( '/--wpcpm-f-' . $token . ':\s*([^;]+);/', $css, $tm ) ? $tm[1] : array();
}
$token_root = preg_match( '/:where\( \.wpcpm-frame, \.wpcpm-dashboard, \.wpcpm-wrap \) \{[^}]*--wpcpm-f-block: 16px;[^}]*--wpcpm-f-apart: 24px;[^}]*--wpcpm-f-gap: 12px;[^}]*\}/', $css );
ck( 'and the tokens are 12px, 24px and 16px, set once, on the front end\'s roots and wp-admin\'s', array( $tokens, $token_root ), array( array( 'gap' => array( '12px' ), 'apart' => array( '24px' ), 'block' => array( '16px' ) ), 1 ) );
ck( 'a filter in the bar takes a line of its own however short it is, so the search goes under it in every view, and wraps on its own lines when it is wider than the bar', array( false !== strpos( $rule( '.wpcpm-ui-bar > .wpcpm-ui-filter' ), 'flex: 1 0 100%;' ), false !== strpos( $rule( '.wpcpm-ui-bar > .wpcpm-ui-filter' ), 'max-width: 100%;' ) ), array( true, true ) );
ck( 'the search goes under it at full width at 600px and under on the front end, at 782px and under in wp-admin', array( 1 === preg_match( '/\x40media \(max-width: 600px\) \{\s*\.wpcpm-ui-bar > \.wpcpm-ui-search \{[^}]*flex: 1 1 100%;/', $bare ), 1 === preg_match( '/\x40media \(max-width: 782px\) \{\s*\.wpcpm-wrap \.wpcpm-ui-bar > \.wpcpm-ui-search \{[^}]*flex: 1 1 100%;/', $bare ) ), array( true, true ) );

// ------------------------------------------------------------------ the search field
echo "--- the search field\n";

/** The search's markup, or '' while the method is not there, so every check below reads as a failure rather than a stop. */
function search_html( array $args ) {
	return method_exists( 'WPCPM_UI', 'search' ) ? WPCPM_UI::search( $args ) : '';
}

$find_args = array( 'id' => 's-1', 'name' => 'q', 'label' => 'Find a student', 'value' => 'Pădure', 'button' => 'Find' );
$find      = search_html( $find_args );
$find_box  = WPCPM_UI::field( array( 'id' => 's-1', 'name' => 'q', 'label' => 'Find a student', 'type' => 'search', 'value' => 'Pădure' ) );
$find_btn  = WPCPM_UI::button( array( 'label' => 'Find', 'kind' => 'secondary', 'type' => 'submit' ) );
ck( 'one wrapper holding exactly the field part\'s search box, then the secondary submit', $find, '<div class="wpcpm-ui-search">' . $find_box . $find_btn . '</div>' );
ck( 'the box is a search box, the button a secondary submit with its words', array( 1 === preg_match( '/<input type="search" class="wpcpm-ui-field__control" id="s-1" name="q"[^>]* value="Pădure">/', $find ), substr_count( $find, '<button type="submit" class="wpcpm-btn wpcpm-btn--secondary">Find</button>' ) ), array( true, 1 ) );
$GLOBALS['admin'] = true;
ck( 'in wp-admin the button is WordPress\'s secondary, as button() draws it there', search_html( $find_args ), '<div class="wpcpm-ui-search">' . $find_box . WPCPM_UI::button( array( 'label' => 'Find', 'kind' => 'secondary', 'type' => 'submit' ) ) . '</div>' );
$GLOBALS['admin'] = false;

$no_button = search_html( array( 'button' => '' ) + $find_args );
ck( 'with button \'\' no button is printed, and the box stands alone in the wrapper', array( false === strpos( $no_button, '<button' ), $no_button ), array( true, '<div class="wpcpm-ui-search">' . $find_box . '</div>' ) );
ck( 'with no button given, none either', array( '' !== $find, false === strpos( search_html( array( 'id' => 's-1', 'name' => 'q', 'label' => 'Find a student' ) ), '<button' ) ), array( true, true ) );

$for_id = array(
	preg_match( '/<label class="wpcpm-ui-field__label" for="([^"]*)">([^<]*)<\/label>/', $find, $lm ) ? array( $lm[1], $lm[2] ) : array(),
	preg_match( '/<input [^>]*id="([^"]*)"/', $find, $im ) ? $im[1] : '',
);
ck( 'the label\'s for is the box\'s id, s-1, and its words are Find a student', $for_id, array( array( 's-1', 'Find a student' ), 's-1' ) );
ck( 'the label sits over the box: it comes first in the wrapper', 1 === preg_match( '/^<div class="wpcpm-ui-search"><div class="wpcpm-ui-field"><label [^>]*>Find a student<\/label><input /', $find ), true );

$hostile = search_html( array( 'value' => '"><script>alert(1)</script>', 'label' => '<b>Find</b>', 'button' => 'Find "now"' ) + $find_args );
ck( 'a value holding "><script> comes out as entities, inside its attribute', array( false !== strpos( $hostile, 'value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"' ), false === strpos( $hostile, '<script' ), false === strpos( $hostile, '<b>' ) ), array( true, true, true ) );
ck( 'the label\'s and the button\'s words are escaped too', array( false !== strpos( $hostile, '>&lt;b&gt;Find&lt;/b&gt;</label>' ), false !== strpos( $hostile, '>Find &quot;now&quot;</button>' ) ), array( true, true ) );
$cjk = search_html( array( 'value' => '架空 花子', 'label' => 'الواحة الخضراء' ) + $find_args );
ck( 'a name in another script byte for byte, in the value and in the label', array( false !== strpos( $cjk, ' value="架空 花子">' ), false !== strpos( $cjk, '>الواحة الخضراء</label>' ) ), array( true, true ) );

ck( 'no form in the markup: the caller\'s form holds the search', array( '' !== $find, false === stripos( $find, '<form' ), false === stripos( $no_button, '<form' ) ), array( true, true, true ) );
ck( 'in_place is not read: the same markup with it', array( '' !== $find, search_html( $find_args + array( 'in_place' => true ) ) === $find ), array( true, true ) );

// The hint: given, field() draws it as every hint is drawn and ties it to the box; the search lifts it out of the field and
// sets it after the button, so the button stays level with the box and the hint stands under both.
$hint_words = 'A name, an email address or a WordPress.org username.';
$hinted     = search_html( array( 'hint' => $hint_words ) + $find_args );
$hint_box   = WPCPM_UI::field( array( 'id' => 's-1', 'name' => 'q', 'label' => 'Find a student', 'type' => 'search', 'value' => 'Pădure', 'hint' => $hint_words ) );
$hint_para  = '<p class="wpcpm-ui-field__hint" id="s-1-hint">' . $hint_words . '</p>';
ck( 'a hint is printed once, as field() prints it, with its id', array( substr_count( $hinted, $hint_para ), substr_count( $hinted, 'id="s-1-hint"' ) ), array( 1, 1 ) );
ck( 'the box is tied to it by aria-describedby', 1 === preg_match( '/<input type="search" [^>]*id="s-1"[^>]* aria-describedby="s-1-hint"/', $hinted ), true );
ck( 'the box and the label are the field\'s own with the hint', str_replace( $hint_para, '', $hint_box ), substr( $hinted, strlen( '<div class="wpcpm-ui-search">' ), strlen( str_replace( $hint_para, '', $hint_box ) ) ) );
ck( 'the hint comes last in the wrapper, after the button, outside the field', 1 === preg_match( '/<\/div>' . preg_quote( $find_btn, '/' ) . preg_quote( $hint_para, '/' ) . '<\/div>$/', $hinted ), true );
ck( 'with no hint, or an empty one, the markup is what it was', array( $find, search_html( array( 'hint' => '' ) + $find_args ), search_html( array( 'hint' => '', 'button' => '' ) + $find_args ) ), array( $find, $find, '<div class="wpcpm-ui-search">' . $find_box . '</div>' ) );
$hint_only = search_html( array( 'hint' => $hint_words, 'button' => '' ) + $find_args );
ck( 'a hint with no button is still under the box, in the wrapper', 1 === preg_match( '/<\/div>' . preg_quote( $hint_para, '/' ) . '<\/div>$/', $hint_only ), true );
$hostile_hint = search_html( array( 'hint' => '<b>"x"</b>' ) + $find_args );
ck( 'a hint is escaped', array( false !== strpos( $hostile_hint, '>&lt;b&gt;&quot;x&quot;&lt;/b&gt;</p>' ), false === strpos( $hostile_hint, '<b>' ) ), array( true, true ) );

// The search's sheet.
$s_open  = '/* ---------- The search field of the bar (design 2.9): from here ---------- */';
$s_close = '/* ---------- The search field of the bar: to here ---------- */';
$s_from  = strpos( $css, $s_open );
$s_to    = strpos( $css, $s_close );
ck( 'the search\'s rules sit between their own two marker comments, once each', array( substr_count( $css, $s_open ), substr_count( $css, $s_close ), false !== $s_from && false !== $s_to && $s_from < $s_to ), array( 1, 1, true ) );
$s_block = false !== $s_from && false !== $s_to ? substr( $css, $s_from + strlen( $s_open ), $s_to - $s_from - strlen( $s_open ) ) : '';
$s_bare  = (string) preg_replace( '#/\*.*?\*/#s', '', $s_block );
$s_sels  = array();
if ( preg_match_all( '/([^{}]+)\{/', $s_bare, $ssm ) ) {
	foreach ( $ssm[1] as $head ) {
		$head = trim( $head );
		if ( 0 === strpos( $head, chr( 64 ) ) ) {
			continue;
		}
		foreach ( explode( ',', $head ) as $sel ) {
			$s_sels[] = trim( (string) preg_replace( '/\s+/', ' ', $sel ) );
		}
	}
}
ck( 'the block holds rules, each of the search\'s own (the wp-admin side under .wpcpm-wrap)', array( count( $s_sels ) >= 4, array_values( array_filter( $s_sels, static function ( $sel ) { return 1 !== preg_match( '/^(\.wpcpm-wrap )?\.wpcpm-ui-search(?![a-z0-9_-])/', $sel ); } ) ) ), array( true, array() ) );
ck( 'none sets !important', array( '' !== $s_block, false === strpos( $s_block, '!important' ) ), array( true, true ) );
ck( 'the box\'s look is the field\'s own: the block sets no border, outline, color, font, height or padding', array( '' !== $s_bare, 0 === preg_match( '/(?<![a-z-])(border|outline|color|background|font|line-height|height|min-height|padding)(-[a-z-]+)?\s*:/', $s_bare ) ), array( true, true ) );
$s_rule = static function ( $selector, $within = null ) use ( $s_bare ) {
	$src = null === $within ? $s_bare : $within;
	return preg_match( '/(?:^|\}|,|\{)\s*' . preg_quote( $selector, '/' ) . '\s*(?:,[^{}]*)?\{([^}]*)\}/', $src, $m ) ? (string) preg_replace( '/\s+/', ' ', trim( $m[1] ) ) : '';
};
$s_wrap = $s_rule( '.wpcpm-ui-search' );
ck( 'the wrapper: the box and its button on one row, bottoms aligned, 12px apart (the rhythm\'s gap)', array( false !== strpos( $s_wrap, 'display: flex;' ), false !== strpos( $s_wrap, 'align-items: flex-end;' ), false !== strpos( $s_wrap, 'gap: var( --wpcpm-f-gap );' ), false !== strpos( $s_wrap, 'min-width: 0;' ) ), array_fill( 0, 4, true ) );
$s_field = $s_rule( '.wpcpm-ui-search > .wpcpm-ui-field' );
// A width, not a flex basis alone: the bar sizes the search by what it holds, and a basis is not what a field holds, so
// with a basis alone the bar drew the box at the browser's own width of a search box (192px at main 960).
ck( 'the field: 320px wide, shrinking where the bar is narrower, never growing past it on a wide screen', array( false !== strpos( $s_field, 'flex: 0 1 auto;' ), false !== strpos( $s_field, 'width: 320px;' ) ), array( true, true ) );
// A long button (a translation's) must not crush the box: the box keeps 200px, the parts' narrowest box (a date, a
// number, a select's least), or the whole line where that is less, and the button goes under it rather than shrink it.
// 200px and not more, so that "Find" stays beside the box in a window of 320px (main 288: the box 213px).
ck( 'a long button goes under the box rather than crush it: the wrapper wraps, the field keeps at least 200px or the whole line', array( false !== strpos( $s_wrap, 'flex-wrap: wrap;' ), false !== strpos( $s_field, 'min-width: min( 200px, 100% );' ), false === strpos( $s_field, 'min-width: 0;' ) ), array( true, true, true ) );
ck( 'the button never shrinks, so its words stay on one line', false !== strpos( $s_rule( '.wpcpm-ui-search > :not( .wpcpm-ui-field )' ), 'flex: none;' ), true );
// The phone's block and its copy for a main area under 800px (bin/test-parts-css.php compares the two), and wp-admin's.
$s_phone = preg_match( '/\x40media \(max-width: 600px\) \{(.*?)\n\}/s', $s_bare, $spm ) ? $spm[1] : '';
$s_cq    = preg_match( '/\x40container wpcpm-main \( max-width: 799\.98px \) \{(.*?)\n\}/s', $s_bare, $scm ) ? $scm[1] : '';
$s_admin = preg_match( '/\x40media \(max-width: 782px\) \{(.*?)\n\}/s', $s_bare, $sam ) ? $sam[1] : '';
// A basis of 200px, not the 320px width: the browser breaks the line by the basis, so with 320px "Find" would go under
// the box at main 358 though box and button fit side by side; from 200px the box grows to fill what the button leaves.
ck( 'on a phone the box fills the line beside its button, from a basis of 200px', array( false !== strpos( $s_rule( '.wpcpm-ui-search > .wpcpm-ui-field', $s_phone ), 'flex: 1 1 200px;' ), false !== strpos( $s_rule( '.wpcpm-ui-search .wpcpm-ui-field__control', $s_phone ), 'max-width: none;' ) ), array( true, true ) );
ck( 'and the same while the main area is under 800px, rule for rule', array( '' !== $s_phone, $s_cq ), array( true, $s_phone ) );
ck( 'in wp-admin at 782px and under, the same', array( false !== strpos( $s_rule( '.wpcpm-wrap .wpcpm-ui-search > .wpcpm-ui-field', $s_admin ), 'flex: 1 1 200px;' ), false !== strpos( $s_rule( '.wpcpm-wrap .wpcpm-ui-search .wpcpm-ui-field__control', $s_admin ), 'max-width: none;' ) ), array( true, true ) );
// The hint's one rule: after the box and its button, a whole line of its own at the search's width that adds nothing to
// the width the bar gives the search, 6px under the box (the row gap less the line's own).
$s_hint = $s_rule( '.wpcpm-ui-search > .wpcpm-ui-field__hint' );
ck( 'the hint\'s rule: a line of its own, no width of its own, 6px under the box', array( false !== strpos( $s_hint, 'flex: 0 0 100%;' ), false !== strpos( $s_hint, 'min-width: 100%;' ), false !== strpos( $s_hint, 'width: 0;' ), false !== strpos( $s_hint, 'margin-top: calc( var( --wpcpm-f-tie ) - var( --wpcpm-f-gap ) );' ) ), array_fill( 0, 4, true ) );
ck( 'it comes after the rule that stops the search\'s other children growing, which it overrides', array( false !== strpos( $s_bare, '.wpcpm-ui-search > :not( .wpcpm-ui-field ) {' ), strpos( $s_bare, '.wpcpm-ui-search > .wpcpm-ui-field__hint {' ) > strpos( $s_bare, '.wpcpm-ui-search > :not( .wpcpm-ui-field ) {' ) ), array( true, true ) );
// The box's states are the field part's, which the search's box carries by its classes: its 40px, its border and hover,
// and the focus ring, a 2px Blueberry outline 2px off the box.
$f_rule = static function ( $selector ) use ( $css ) {
	return preg_match( '/(?:^|\}|,)\s*' . preg_quote( $selector, '/' ) . '\s*(?:,[^{}]*)?\{([^}]*)\}/', (string) preg_replace( '#/\*.*?\*/#s', '', $css ), $m ) ? (string) preg_replace( '/\s+/', ' ', trim( $m[1] ) ) : '';
};
$f_box   = $f_rule( '.wpcpm-ui-field .wpcpm-ui-field__control' );
$f_focus = $f_rule( '.wpcpm-ui-field .wpcpm-ui-field__control:focus' );
ck( 'the box is the field\'s: 40px, the control border, 2px corners, 14px/20px', array( 1 === preg_match( '/<div class="wpcpm-ui-field"><label [^>]*>[^<]*<\/label><input [^>]*class="wpcpm-ui-field__control"/', $find ), false !== strpos( $f_box, 'min-height: 40px;' ), false !== strpos( $f_box, 'border: 1px solid var( --wpcpm-f-control );' ), false !== strpos( $f_box, 'border-radius: 2px;' ), false !== strpos( $f_box, 'line-height: 20px;' ) ), array_fill( 0, 5, true ) );
ck( 'and its focus ring the parts\' own: a Blueberry border, a 2px solid Blueberry outline, 2px off the box', array( false !== strpos( $f_focus, 'border-color: var( --wpcpm-f-brand );' ), false !== strpos( $f_focus, 'outline: 2px solid var( --wpcpm-f-brand );' ), false !== strpos( $f_focus, 'outline-offset: 2px;' ) ), array( true, true, true ) );

// ------------------------------------------------------------------ the layout harness's cases
echo "--- the layout harness's cases\n";
$seven_words = array(
	'current'  => array( 'Current', 1250 ),
	'waiting'  => array( 'Waiting for a decision', 14 ),
	'paused'   => array( 'Paused', 3 ),
	'pending'  => array( 'Pending graduation', 7 ),
	'graduated' => array( 'Graduated', 210 ),
	'left'     => array( 'Left', 96 ),
	'all'      => array( 'All', 1580 ),
);
$seven = array();
foreach ( $seven_words as $key => $pair ) {
	$seven[] = array( 'key' => $key, 'label' => $pair[0], 'count' => $pair[1], 'href' => 'https://example.org/administrator-dashboard/?wpcpm_view=students&state=' . $key, 'current' => 'current' === $key );
}
$seven_html = filter_html( array( 'items' => $seven ) );
ck( 'the seven items of the Students view, their counts formatted', all_of( '/<span class="wpcpm-ui-count">([^<]*)<\/span>/', $seven_html ), array( '1,250', '14', '3', '7', '210', '96', '1,580' ) );
// The search the bar holds at its right, with its button.
$bar_search = search_html( array( 'id' => 'layout-search', 'name' => 'q', 'label' => 'Find a student', 'value' => '', 'button' => 'Find' ) );
$bar_html   = '<div class="wpcpm-ui-bar">' . $seven_html . $bar_search . '</div>';
$two_html   = '<div class="wpcpm-ui-bar">' . filter_html(
	array(
		'items' => array(
			array( 'key' => 'active', 'label' => 'Active', 'count' => 42, 'href' => 'https://example.org/administrator-dashboard/?wpcpm_view=mentors&state=active', 'current' => true ),
			array( 'key' => 'all', 'label' => 'All', 'count' => 57, 'href' => 'https://example.org/administrator-dashboard/?wpcpm_view=mentors&state=all' ),
		),
	)
) . $bar_search . '</div>';
// Long words, as a translation draws them: a label that wraps over a 320px box and a button wider than "Find" by far.
$long_html = '<div class="wpcpm-ui-bar">' . filter_html(
	array(
		'items' => array(
			array( 'key' => 'active', 'label' => 'Aktiv', 'count' => 42, 'href' => 'https://example.org/administrator-dashboard/?wpcpm_view=students&state=active', 'current' => true ),
			array( 'key' => 'all', 'label' => 'Alle', 'count' => 57, 'href' => 'https://example.org/administrator-dashboard/?wpcpm_view=students&state=all' ),
		),
	)
) . search_html( array( 'id' => 'layout-search-long', 'name' => 'q', 'label' => 'Nach Studierenden, Mentorinnen und Mentoren aller Hochschulen suchen', 'value' => '', 'button' => 'Studierende durchsuchen' ) ) . '</div>';
ck( 'the bars the harness draws hold the real search, with its button', array( substr_count( $bar_html, '<div class="wpcpm-ui-search">' ), substr_count( $two_html, '<div class="wpcpm-ui-search">' ), substr_count( $bar_html . $two_html, '>Find</button>' ), substr_count( $long_html, '>Studierende durchsuchen</button>' ) ), array( 1, 1, 2, 1 ) );
// The search with its hint, as the Mentors view draws it: the hint under the box and its button.
$hint_bar = '<div class="wpcpm-ui-bar">' . filter_html( array( 'items' => array_slice( $seven, 0, 3 ) ) ) . search_html( array( 'id' => 'layout-search-hint', 'name' => 'q', 'label' => 'Find a mentor', 'value' => '', 'button' => 'Find', 'hint' => $hint_words ) ) . '</div>';
ck( 'the bar with a hint holds the real search, its button and its hint once', array( substr_count( $hint_bar, '<div class="wpcpm-ui-search">' ), substr_count( $hint_bar, '>Find</button>' ), substr_count( $hint_bar, 'id="layout-search-hint-hint"' ) ), array( 1, 1, 1 ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'Filter: seven items', $seven_html, 'administrator' );
	wpcpm_layout_keep( 'Bar: filter and search', $bar_html, 'administrator' );
	wpcpm_layout_keep( 'Bar: two items and search', $two_html, 'administrator' );
	wpcpm_layout_keep( 'Bar: long words', $long_html, 'administrator' );
	wpcpm_layout_keep( 'Bar: with a hint', $hint_bar, 'administrator' );
}

echo "\n" . ( $fail ? "$fail of $checks checks failed" : "all $checks checks passed" ) . "\n";
exit( $fail ? 1 : 0 );
