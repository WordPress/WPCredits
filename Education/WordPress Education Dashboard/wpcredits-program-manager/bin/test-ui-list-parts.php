<?php
/**
 * The shared parts of a list of records: the heading that sorts, the paging line and the Clear all link.
 *
 * What each block pins, and why:
 *
 * - **A heading that sorts** (`WPCPM_UI::table_open()`, a column with `sort`): the column's name is a link to the
 *   address the caller gives, escaped. The link's name for a screen reader is the column and the order a press asks
 *   for, in one sentence a translator sees whole. The column the list is sorted by says so twice, never by color
 *   alone: `aria-sort` on the heading cell and an arrow of its own class on the link.
 * - **A heading that does not sort** is drawn byte for byte as before, in the same table.
 * - **Where the table stacks its rows** the headings are not drawn: they stay, clipped, for a screen reader. A link
 *   there would take the keyboard's focus where nobody sees it, so the heading holds its name a second time as plain
 *   words, and the sheet shows the link or the words, never both. The fields that narrow then offer **Sort by** and **Order**
 *   (`WPCPM_UI::sort_by()`), one select that the sheet shows only at those widths, and that carries the sort through
 *   the form at every width.
 * - **The fields that narrow** (`WPCPM_UI::narrow()`): always in view, the search first, side by side, one Show for all.
 * - **What is chosen** (`WPCPM_UI::chosen()`): each choice in words, a link that takes that one off, then Clear all.
 * - **The line over the list** (`WPCPM_UI::list_head()`): how many rows, and at its end the file.
 * - **Whose rows** (`WPCPM_UI::viewing_switch()`): the words and one link that shows the others.
 * - **The head of one record's page** (`WPCPM_UI::record_head()`): whose page it is, as the page's heading, and over it
 *   the way back to the list (`WPCPM_UI::way_back()`), named as the list is named.
 * - **The paging line** (`WPCPM_UI::paging()`): a named navigation with the rows shown and the total, as the site's
 *   language writes numbers; First, Previous, Next and Last, each a link where there is a page to go to and a
 *   disabled word where there is none; the page among the pages; and the rows per page as links, the current one
 *   marked. No rows print nothing. One page prints no steps. A list no longer than the smallest size offers no sizes.
 * - **Clear all** (`WPCPM_UI::clear_link()`): the quiet button, a link to the address given.
 * - **Everything printed is escaped.**
 * - **The sheet**: the parts' rules sit between their two marker comments, style only their own classes, and set no
 *   `!important`.
 *
 * Run: php bin/test-ui-list-parts.php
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
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) {
	$url = str_replace( ' ', '%20', ltrim( (string) $url ) );
	$url = (string) preg_replace( '|[^a-z0-9-~+_.?#=!&;,/:%@$\|*\'()\[\]\\x80-\\xff]|i', '', $url );
	return str_replace( array( '&', "'" ), array( '&#038;', '&#039;' ), $url );
}
function is_admin() { return $GLOBALS['admin']; }
// PHP 7.4, the oldest the plugin runs on, has no str_contains(); WordPress brings its own there.
if ( ! function_exists( 'str_contains' ) ) {
	function str_contains( $h, $n ) { return '' === $n || false !== strpos( $h, $n ); }
}
function __( $s ) { return $s; }
function esc_html__( $s ) { return esc_html( $s ); }
function esc_attr__( $s ) { return esc_attr( $s ); }
function wp_style_is() { return true; }
function wp_script_is() { return true; }
function wp_enqueue_script( $handle ) { $GLOBALS['scripts'][] = $handle; }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
function wp_parse_str( $query, &$out ) { parse_str( (string) $query, $out ); }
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

/** The first group of a pattern's first match, or null. */
function one_of( $pattern, $html ) {
	return preg_match( $pattern, (string) $html, $m ) ? $m[1] : null;
}

/** Every match of a pattern, the first group of each. */
function all_of( $pattern, $html ) {
	return preg_match_all( $pattern, (string) $html, $m ) ? $m[1] : array();
}

/** A part's markup, or '' while the method is not there, so its checks read as failures rather than a stop. */
function part( string $method, ...$args ) {
	return method_exists( 'WPCPM_UI', $method ) ? WPCPM_UI::$method( ...$args ) : '';
}

// ------------------------------------------------------------------ a heading that sorts
echo "--- a heading that sorts\n";
$plain   = array(
	array( 'key' => 'student', 'label' => 'Student', 'kind' => 'text', 'header' => 'row' ),
	array( 'key' => 'hours', 'label' => 'Hours', 'kind' => 'num' ),
	array( 'key' => 'state', 'label' => 'State', 'kind' => 'short' ),
);
$before  = WPCPM_UI::table_open( $plain, array( 'caption' => 'Students' ) );
$sorting = $plain;
$sorting[0]['sort'] = array( 'href' => 'https://example.org/admin/?view=students&wpcpm_students_dir=desc', 'now' => 'asc' );
$sorting[1]['sort'] = array( 'href' => 'https://example.org/admin/?view=students&wpcpm_students_sort=hours', 'now' => '' );
$table   = WPCPM_UI::table_open( $sorting, array( 'caption' => 'Students' ) );
$heads   = all_of( '~(<th\b.*?</th>)~s', $table );
ck( 'three headings', count( $heads ), 3 );
ck( 'the sorted column says so on its cell', one_of( '~<th\b[^>]*\baria-sort="([^"]*)"~', $heads[0] ?? '' ), 'ascending' );
ck( 'a column that sorts but is not the sorted one carries no aria-sort', strpos( $heads[1] ?? '', 'aria-sort' ), false );
ck( 'its name is a link to the address given, escaped', one_of( '~<a class="wpcpm-ui-sort[^"]*" href="([^"]*)"~', $heads[1] ?? '' ), 'https://example.org/admin/?view=students&#038;wpcpm_students_sort=hours' );
ck( 'the sorted column\'s link carries the arrow\'s class for its direction', one_of( '~<a class="([^"]*)"~', $heads[0] ?? '' ), 'wpcpm-ui-sort wpcpm-ui-sort--asc' );
ck( 'the other one carries the link\'s class alone', one_of( '~<a class="([^"]*)"~', $heads[1] ?? '' ), 'wpcpm-ui-sort' );
ck( 'sorted ascending: a press asks for descending, and the link says so in one sentence', one_of( '~<a [^>]*aria-label="([^"]*)"~', $heads[0] ?? '' ), 'Student, sort descending' );
ck( 'not sorted: a press asks for ascending', one_of( '~<a [^>]*aria-label="([^"]*)"~', $heads[1] ?? '' ), 'Hours, sort ascending' );
ck( 'the link shows the column\'s name and an arrow hidden from a screen reader', one_of( '~<a [^>]*>(.*)</a>~s', $heads[0] ?? '' ), '<span class="wpcpm-ui-sort__label">Student</span><span class="wpcpm-ui-sort__arrow" aria-hidden="true"></span>' );
ck( 'after the link the heading holds its name as plain words, for the stacked table', array( one_of( '~</a><span class="wpcpm-ui-sort__plain">(.*?)</span></th>$~', $heads[0] ?? '' ), one_of( '~</a><span class="wpcpm-ui-sort__plain">(.*?)</span></th>$~', $heads[1] ?? '' ) ), array( 'Student', 'Hours' ) );
ck( 'the heading that does not sort is drawn as before', $heads[2] ?? null, all_of( '~(<th\b.*?</th>)~s', $before )[2] );
ck( 'a table with no heading that sorts is byte for byte as before', WPCPM_UI::table_open( $plain, array( 'caption' => 'Students' ) ), $before );
$down               = $plain;
$down[1]['sort']    = array( 'href' => 'https://example.org/admin/?a=1', 'now' => 'desc' );
$down_head          = all_of( '~(<th\b.*?</th>)~s', WPCPM_UI::table_open( $down ) )[1] ?? '';
ck( 'sorted descending: the cell, the class and the next press', array( one_of( '~aria-sort="([^"]*)"~', $down_head ), one_of( '~<a class="([^"]*)"~', $down_head ), one_of( '~aria-label="([^"]*)"~', $down_head ) ), array( 'descending', 'wpcpm-ui-sort wpcpm-ui-sort--desc', 'Hours, sort ascending' ) );
$odd                = $plain;
$odd[0]['label']    = 'A <b>name</b> & "more"';
$odd[0]['sort']     = array( 'href' => 'javascript:alert(1)//"><i>', 'now' => 'sideways' );
$odd_head           = all_of( '~(<th\b.*?</th>)~s', WPCPM_UI::table_open( $odd ) )[0] ?? '';
ck( 'markup in a name and in an address comes out escaped, and a direction that is none is not sorted', array( strpos( $odd_head, '<b>' ), strpos( $odd_head, '<i>' ), strpos( $odd_head, 'aria-sort' ), one_of( '~<a class="([^"]*)"~', $odd_head ) ), array( false, false, false, 'wpcpm-ui-sort' ) );
$empty              = $plain;
$empty[1]['sort']   = array( 'href' => '', 'now' => 'asc' );
ck( 'a sort with no address draws the heading as one that does not sort', all_of( '~(<th\b.*?</th>)~s', WPCPM_UI::table_open( $empty ) )[1] ?? null, all_of( '~(<th\b.*?</th>)~s', $before )[1] );

// ------------------------------------------------------------------ the paging line
echo "--- the paging line\n";
$sizes = static function ( int $current ) {
	$out = array();
	foreach ( array( 20, 50, 100 ) as $size ) {
		$out[] = array( 'size' => $size, 'href' => 'https://example.org/admin/?view=students&wpcpm_students_rows=' . $size, 'current' => $size === $current );
	}
	return $out;
};
$middle = part(
	'paging',
	array(
		'label' => 'Students, pages',
		'from'  => 1051,
		'to'    => 1100,
		'total' => 1234,
		'page'  => 22,
		'pages' => 25,
		'hrefs' => array( 'first' => 'https://example.org/admin/?p=1&x=1', 'prev' => 'https://example.org/admin/?p=21', 'next' => 'https://example.org/admin/?p=23', 'last' => 'https://example.org/admin/?p=25' ),
		'sizes' => $sizes( 50 ),
	)
);
ck( 'a named navigation', one_of( '~^<nav class="wpcpm-ui-paging" aria-label="([^"]*)">~', $middle ), 'Students, pages' );
ck( 'the rows shown and the total, as the site writes numbers', one_of( '~<p class="wpcpm-ui-paging__line">(.*?)</p>~', $middle ), '1,051 to 1,100 of 1,234' );
ck( 'four steps, each a link, in order', all_of( '~<a class="wpcpm-ui-paging__step" href="[^"]*">(.*?)</a>~', $middle ), array( 'First', 'Previous', 'Next', 'Last' ) );
ck( 'their addresses, escaped', all_of( '~<a class="wpcpm-ui-paging__step" href="([^"]*)">~', $middle ), array( 'https://example.org/admin/?p=1&#038;x=1', 'https://example.org/admin/?p=21', 'https://example.org/admin/?p=23', 'https://example.org/admin/?p=25' ) );
ck( 'the page among the pages, between Previous and Next', one_of( '~Previous</a>\s*<span class="wpcpm-ui-paging__now">(.*?)</span>\s*<a class="wpcpm-ui-paging__step" href="[^"]*">Next~', $middle ), 'Page 22 of 25' );
ck( 'the rows per page: a named group', one_of( '~<div class="wpcpm-ui-paging__sizes" role="group" aria-label="([^"]*)">~', $middle ), 'Rows per page' );
ck( 'its words, then the three sizes', array( one_of( '~<span class="wpcpm-ui-paging__label">(.*?)</span>~', $middle ), all_of( '~<a class="wpcpm-ui-paging__size[^"]*" href="[^"]*"[^>]*>(.*?)</a>~', $middle ) ), array( 'Rows per page', array( '20', '50', '100' ) ) );
ck( 'only the current size is marked, by class and for a screen reader', all_of( '~<a class="(wpcpm-ui-paging__size[^"]*)" href="[^"]*"( aria-current="true")?~', $middle ), array( 'wpcpm-ui-paging__size', 'wpcpm-ui-paging__size wpcpm-ui-paging__size--current', 'wpcpm-ui-paging__size' ) );
ck( 'and the mark for a screen reader is on that one alone', substr_count( $middle, 'aria-current="true"' ), 1 );
ck( 'the navigation closes', substr( $middle, -6 ), '</nav>' );

$first = part( 'paging', array( 'label' => 'Students, pages', 'from' => 1, 'to' => 50, 'total' => 120, 'page' => 1, 'pages' => 3, 'hrefs' => array( 'first' => '', 'prev' => '', 'next' => 'https://example.org/admin/?p=2', 'last' => 'https://example.org/admin/?p=3' ), 'sizes' => $sizes( 50 ) ) );
ck( 'on the first page First and Previous are words, not links, and say they are off', all_of( '~<span class="wpcpm-ui-paging__step wpcpm-ui-paging__step--off" aria-disabled="true">(.*?)</span>~', $first ), array( 'First', 'Previous' ) );
ck( 'and Next and Last are links', all_of( '~<a class="wpcpm-ui-paging__step" href="[^"]*">(.*?)</a>~', $first ), array( 'Next', 'Last' ) );
$last = part( 'paging', array( 'label' => 'Students, pages', 'from' => 101, 'to' => 120, 'total' => 120, 'page' => 3, 'pages' => 3, 'hrefs' => array( 'first' => 'https://example.org/admin/?p=1', 'prev' => 'https://example.org/admin/?p=2', 'next' => '', 'last' => '' ), 'sizes' => $sizes( 50 ) ) );
ck( 'on the last page Next and Last are words', all_of( '~<span class="wpcpm-ui-paging__step wpcpm-ui-paging__step--off" aria-disabled="true">(.*?)</span>~', $last ), array( 'Next', 'Last' ) );
$one = part( 'paging', array( 'label' => 'Students, pages', 'from' => 1, 'to' => 34, 'total' => 34, 'page' => 1, 'pages' => 1, 'hrefs' => array(), 'sizes' => $sizes( 50 ) ) );
ck( 'one page: the line and the sizes, no steps and no page number', array( one_of( '~<p class="wpcpm-ui-paging__line">(.*?)</p>~', $one ), substr_count( $one, 'wpcpm-ui-paging__step' ), substr_count( $one, 'wpcpm-ui-paging__now' ), count( all_of( '~(<a class="wpcpm-ui-paging__size)~', $one ) ) ), array( '1 to 34 of 34', 0, 0, 3 ) );
$short = part( 'paging', array( 'label' => 'Students, pages', 'from' => 1, 'to' => 20, 'total' => 20, 'page' => 1, 'pages' => 1, 'hrefs' => array(), 'sizes' => $sizes( 50 ) ) );
ck( 'a list no longer than the smallest size offers no sizes', array( one_of( '~<p class="wpcpm-ui-paging__line">(.*?)</p>~', $short ), substr_count( $short, 'wpcpm-ui-paging__sizes' ) ), array( '1 to 20 of 20', 0 ) );
ck( 'one row', one_of( '~<p class="wpcpm-ui-paging__line">(.*?)</p>~', part( 'paging', array( 'label' => 'x', 'from' => 1, 'to' => 1, 'total' => 1, 'page' => 1, 'pages' => 1, 'hrefs' => array(), 'sizes' => $sizes( 50 ) ) ) ), '1 to 1 of 1' );
ck( 'no rows print nothing', part( 'paging', array( 'label' => 'Students, pages', 'from' => 0, 'to' => 0, 'total' => 0, 'page' => 1, 'pages' => 1, 'hrefs' => array(), 'sizes' => $sizes( 50 ) ) ), '' );
ck( 'no arguments print nothing', part( 'paging', array() ), '' );
$nasty = part( 'paging', array( 'label' => 'A "list" <b>', 'from' => 1, 'to' => 50, 'total' => 60, 'page' => 1, 'pages' => 2, 'hrefs' => array( 'next' => 'https://example.org/?a="><i>' ), 'sizes' => array( array( 'size' => '20<i>', 'href' => 'https://example.org/?s="><i>', 'current' => false ) ) ) );
ck( 'a label, an address and a size are escaped', array( strpos( $nasty, '<b>' ), strpos( $nasty, '<i>' ) ), array( false, false ) );

// ------------------------------------------------------------------ Clear all
echo "--- Clear all\n";
$clear = part( 'clear_link', 'https://example.org/admin/?view=students&x=1' );
ck( 'the quiet button as a link, with its words', $clear, method_exists( 'WPCPM_UI', 'clear_link' ) ? WPCPM_UI::button( array( 'label' => 'Clear all', 'kind' => 'quiet', 'href' => 'https://example.org/admin/?view=students&x=1' ) ) : null );
ck( 'it is a link to the address, escaped', one_of( '~<a [^>]*href="([^"]*)"~', $clear ), 'https://example.org/admin/?view=students&#038;x=1' );
ck( 'no address prints nothing', part( 'clear_link', '' ), '' );

// ------------------------------------------------------------------ Sort by, for the stacked table
echo "--- Sort by\n";
$sort_by = part(
	'sort_by',
	array(
		'id'      => 'wpcpm-students-sort',
		'name'    => 'wpcpm_students_sort',
		'options' => array( 'student' => array( 'Student', 'text' ), 'started' => array( 'Started', 'date' ), 'hours' => array( 'Hours', 'number' ) ),
		'value'   => 'started',
		'dir'     => 'desc',
	)
);
$ways = array( 'student-asc' => 'Student, A to Z', 'student-desc' => 'Student, Z to A', 'started-asc' => 'Started, oldest first', 'started-desc' => 'Started, newest first', 'hours-asc' => 'Hours, fewest first', 'hours-desc' => 'Hours, most first' );
ck( 'one select of the field part: a column and its way in one choice, in words that fit the column', $sort_by, '<div class="wpcpm-ui-sort-by">' . WPCPM_UI::field( array( 'id' => 'wpcpm-students-sort', 'name' => 'wpcpm_students_sort', 'label' => 'Sort by', 'type' => 'select', 'options' => $ways, 'value' => 'started-desc' ) ) . '</div>' );
ck( 'it holds what the list is sorted by', one_of( '~<option value="([^"]*)" selected>~', $sort_by ), 'started-desc' );
ck( 'a direction that is none is ascending', one_of( '~<option value="([^"]*)" selected>~', part( 'sort_by', array( 'id' => 'x', 'name' => 'x_sort', 'options' => array( 'a' => array( 'A', 'text' ) ), 'value' => 'a', 'dir' => 'sideways' ) ) ), 'a-asc' );
ck( 'a list that never draws headings has the same field in view at every width', part( 'sort_field', array( 'id' => 'x', 'name' => 'x_sort', 'options' => array( 'a' => array( 'A', 'date' ) ), 'value' => 'a', 'dir' => 'desc' ) ), (string) preg_replace( '~^<div class="wpcpm-ui-sort-by">(.*)</div>$~s', '$1', part( 'sort_by', array( 'id' => 'x', 'name' => 'x_sort', 'options' => array( 'a' => array( 'A', 'date' ) ), 'value' => 'a', 'dir' => 'desc' ) ) ) );
$wide_sorts = array_map( static function ( $wide ) { return one_of( '~^<div class="([^"]*)">~', part( 'sort_by', array( 'id' => 'x', 'name' => 'x_sort', 'options' => array( 'a' => array( 'A', 'text' ) ), 'value' => 'a', 'dir' => 'asc', 'wide' => $wide ) ) ); }, array( false, true, 936 ) );
ck( 'Sort by says how wide its table is, as the table does, so the sheet shows it from the width the table stacks at', $wide_sorts, array( 'wpcpm-ui-sort-by', 'wpcpm-ui-sort-by wpcpm-ui-sort-by--wide', 'wpcpm-ui-sort-by wpcpm-ui-sort-by--wide wpcpm-ui-sort-by--wide-936' ) );
ck( 'Sort by takes two columns of the fields, so its longest choice is read whole on a phone; and a row with no search has its fields alike', array(
	1 === preg_match( '~\.wpcpm-ui-sort-by > \.wpcpm-ui-field \{\s*grid-column: span 2;\s*\}~', $sheet_lists = (string) file_get_contents( __DIR__ . '/../assets/css/parts.css' ) ),
	1 === preg_match( '~\.wpcpm-ui-narrow--even > \.wpcpm-ui-field:first-child \{\s*grid-column: auto;\s*\}~', $sheet_lists ),
	str_contains( WPCPM_UI::narrow( array( array( 'id' => 'a', 'name' => 'a', 'label' => 'A', 'type' => 'text' ) ) ), 'wpcpm-ui-narrow--even' ),
	str_contains( WPCPM_UI::narrow( array( array( 'id' => 'a', 'name' => 'a', 'label' => 'A', 'type' => 'search' ) ) ), 'wpcpm-ui-narrow--even' ),
), array( true, true, true, false ) );
ck( 'a school\'s four fields fit one line of a 960px page: 12px apart, the search taking the room the others leave', array(
	1 === preg_match( '~\n\.wpcpm-ui-fields \{[^}]*\n\tgap: var\( --wpcpm-f-gap \);~', $sheet_lists ),
	1 === preg_match( '~\n\.wpcpm-ui-fields > \.wpcpm-ui-field:has\( > \[type="search"\] \) \{\s*flex: 1 1 160px;\s*\}~', $sheet_lists ),
	1 === preg_match( '~\n\.wpcpm-ui-fields \.wpcpm-ui-field__control\[type="search"\] \{\s*max-width: none;\s*width: 100%;\s*\}~', $sheet_lists ),
), array( true, true, true ) );
ck( 'on a phone Page 1 of 2 has a line of its own over the four steps, so none of them drops to another line', preg_match_all( '~\t(?:\.wpcpm-wrap )?\.wpcpm-ui-paging__now \{\s*flex-basis: 100%;\s*order: -1;\s*padding-inline-start: 11px;\s*\}~', $sheet_lists ), 3 );
$sort_alone = part( 'sort_alone', array( 'id' => 'x', 'name' => 'x_sort', 'options' => array( 'a' => array( 'A', 'text' ) ), 'value' => 'a', 'dir' => 'desc', 'wide' => 936 ), array( 'wpcpm_view' => 'reference' ), 'https://example.org/page/#wpcpm-x' );
ck( 'a list with no other form has Sort by as a form of its own, with its Show, shown and hidden as one', array(
	one_of( '~^<form ([^>]*)>~', $sort_alone ),
	substr_count( $sort_alone, '<input type="hidden" name="wpcpm_view" value="reference" />' ),
	substr_count( $sort_alone, 'type="submit"' ),
	one_of( '~<option value="([^"]*)" selected>~', $sort_alone ),
), array( 'method="get" action="https://example.org/page/#wpcpm-x" class="wpcpm-ui-sort-by wpcpm-ui-sort-by--wide wpcpm-ui-sort-by--wide-936"', 1, 1, 'a-desc' ) );
ck( 'on a site with plain addresses the page\'s own argument travels with the form, since a form sent by GET drops its address\'s query', array(
	substr_count( part( 'sort_alone', array( 'id' => 'x', 'name' => 'x_sort', 'options' => array( 'a' => array( 'A', 'text' ) ), 'value' => 'a', 'dir' => 'desc' ), array( 'wpcpm_view' => 'reference' ), 'https://example.org/?page_id=42&wpcpm_view=other#wpcpm-x' ), 'type="hidden"' ),
	WPCPM_UI::hidden_fields( 'https://example.org/?page_id=42&wpcpm_view=other#wpcpm-x', array( 'wpcpm_view' => 'reference' ) ),
	WPCPM_UI::hidden_fields( 'https://example.org/page/', array() ),
), array( 2, '<input type="hidden" name="page_id" value="42" /><input type="hidden" name="wpcpm_view" value="reference" />', '' ) );
ck( 'no options print nothing', part( 'sort_by', array( 'id' => 'x', 'name' => 'x_sort', 'options' => array(), 'value' => '', 'dir' => 'asc' ) ), '' );

// ------------------------------------------------------------------ the rows that are selected
echo "--- the box that selects a row, and the bar over the list\n";
$pick = part( 'pick', array( 'form' => 'x-bar', 'name' => 'x', 'value' => 'a"b', 'label' => 'Select A & B', 'on' => true ) );
ck( 'the box: its form, its list, its value and what it is for, ticked', $pick, '<label class="wpcpm-ui-pick"><input type="checkbox" class="wpcpm-ui-pick__box" form="x-bar" name="x[]" value="a&quot;b" checked><span class="screen-reader-text">Select A &amp; B</span></label>' );
ck( 'one that cannot be selected takes no press, ticked or not', array( str_contains( part( 'pick', array( 'off' => true, 'on' => true ) ), ' disabled>' ), str_contains( part( 'pick', array( 'off' => true, 'on' => true ) ), 'checked' ) ), array( true, false ) );
$picked_row = part( 'row', array( 'name' => 'A', 'pick' => $pick ) );
ck( 'a row prints it first, and one with none prints as before', array( 1 === preg_match( '~^<li class="wpcpm-ui-list__row wpcpm-ui-list__row--pick"><label~', $picked_row ), str_contains( part( 'row', array( 'name' => 'A' ) ), 'pick' ) ), array( true, false ) );
$GLOBALS['scripts'] = array();
$pick_bar           = part( 'pick_bar', array( 'id' => 'x-bar', 'action' => 'https://example.org/post', 'hidden' => '<input type="hidden" name="h" value="1" />', 'label' => 'Change several', 'hint' => 'Tick them.', 'next' => 'Now choose.', 'on' => 1234, 'total' => 2000, 'most' => 100, 'all' => 'https://example.org/?all=1&b=2', 'none' => 'https://example.org/', 'all_label' => 'Select the first 100 of 2,000', 'fields' => array( array( 'id' => 'x-f', 'name' => 'f', 'label' => 'F', 'data' => array( 'wpcpm-carry' => 'x_f' ) ) ), 'button' => 'Review' ) );
ck( 'the bar: a form with its name, the numbers its script reads, how many are selected, two links, the fields and one press', array(
	str_contains( $pick_bar, 'id="x-bar" class="wpcpm-ui-pick-bar wpcpm-ui-pick-bar--on" aria-label="Change several" data-wpcpm-picks="2000" data-wpcpm-picks-most="100"' ),
	str_contains( $pick_bar, '<div class="wpcpm-ui-pick-bar__say" role="status"><p class="wpcpm-ui-pick-bar__words" data-wpcpm-picked="%s selected" data-wpcpm-unpicked="Change several">1,234 selected</p><p class="wpcpm-ui-pick-bar__hint" data-wpcpm-picked="Now choose." data-wpcpm-unpicked="Tick them.">Now choose.</p></div>' ),
	str_contains( $pick_bar, 'href="https://example.org/?all=1&#038;b=2" data-wpcpm-pick-all>Select the first 100 of 2,000</a>' ),
	str_contains( $pick_bar, 'data-wpcpm-pick-none>Clear selection</a>' ),
	str_contains( $pick_bar, 'data-wpcpm-carry="x_f"' ),
	substr_count( $pick_bar, 'type="submit"' ),
), array( true, true, true, true, true, 1 ) );
$pick_none = part( 'pick_bar', array( 'id' => 'x-bar', 'label' => 'Change several', 'hint' => 'Tick them.', 'next' => 'Now choose.', 'on' => 0, 'total' => 3, 'button' => 'Review' ) );
ck( 'with none selected the bar says what it is for and what to do first, is not drawn as holding a selection, and has nothing to clear', array( str_contains( $pick_none, '>Change several</p>' ), str_contains( $pick_none, '>Tick them.</p>' ), str_contains( $pick_none, 'pick-bar--on' ), 1 === preg_match( '~data-wpcpm-pick-none hidden>Clear selection</a>~', $pick_none ) ), array( true, true, false, true ) );
$pick_says = static function ( $on, array $more = array( 'button_on' => 'Send %s "invites"', 'button_one' => 'Send 1 invite' ) ) { return preg_match( '~<button type="submit"[^>]*>[^<]*</button>~', part( 'pick_bar', $more + array( 'id' => 'x-bar', 'label' => 'Change several', 'on' => $on, 'total' => 3, 'button' => 'Send invites' ) ), $m ) ? $m[0] : ''; };
$pick_data = 'data-wpcpm-picked="Send %s &quot;invites&quot;" data-wpcpm-picked-one="Send 1 invite" data-wpcpm-unpicked="Send invites"';
ck( 'the press of a bar can name how many rows it is for, one in its own words, with all three for the script; a bar without them has one name', array(
	array_map( static function ( $on ) use ( $pick_says ) { return strip_tags( $pick_says( $on ) ); }, array( 0, 1, 1200 ) ),
	str_contains( $pick_says( 1 ), $pick_data ),
	array( strip_tags( $pick_says( 2, array() ) ), str_contains( $pick_says( 2, array() ), 'data-wpcpm' ) ),
), array( array( 'Send invites', 'Send 1 invite', 'Send 1,200 &quot;invites&quot;' ), true, array( 'Send invites', false ) ) );
$pick_rest = part( 'pick_bar', array( 'id' => 'x-bar', 'label' => 'Change several', 'on' => 20, 'rest' => 1025, 'total' => 20, 'all' => 'https://example.org/?all=1', 'all_label' => 'Select only the 20 on this page', 'every' => 'https://example.org/?all=every', 'every_label' => 'Select all 1,050 on all 3 pages', 'none' => 'https://example.org/', 'button' => 'Review' ) );
ck( 'with rows of other pages selected it counts them too and says where they are, as the question of a press does', array( str_contains( $pick_rest, '>1,045 selected, 1,025 of them on other pages</p>' ), str_contains( $pick_rest, 'data-wpcpm-rest="1025"' ), method_exists( 'WPCPM_UI', 'picked' ) ? array( WPCPM_UI::picked( 1045, 1025 ), WPCPM_UI::picked( 3 ) ) : null ), array( true, true, array( '1,045 selected, 1,025 of them on other pages', '3 selected' ) ) );
$pick_bare = part( 'pick_bar', array( 'id' => 'x-bar', 'label' => 'Change several', 'on' => 0, 'total' => 0, 'all' => 'https://example.org/?all=1', 'all_label' => '', 'every' => 'https://example.org/?all=every', 'every_label' => 'Select all 7 on all 2 pages', 'none' => 'https://example.org/', 'button' => 'Review' ) );
ck( 'a page with no row to select: its own link is not drawn, the one for every page is', array( 1 === preg_match( '~data-wpcpm-pick-all hidden></a>~', $pick_bare ), str_contains( $pick_bare, '>Select all 7 on all 2 pages</a>' ), str_contains( $pick_rest, 'data-wpcpm-pick-all hidden' ) ), array( true, true, false ) );
// Short pages, 1.123.143: under 800px the bar is one closed line, a fold with nothing in it, whose opening shows what follows it.
$pick_acts = static function ( array $more = array() ) { return part( 'pick_bar', $more + array( 'id' => 'x-bar', 'label' => 'What you can do with several', 'hint' => 'Tick them.', 'on' => 0, 'total' => 3, 'acts_name' => 'x_do', 'acts' => array( array( 'label' => 'Account', 'buttons' => array( array( 'value' => 'create', 'label' => 'Create <account>', 'kind' => 'secondary' ) ) ), array( 'label' => 'Email', 'buttons' => array( array( 'value' => 'invite', 'label' => 'Send invites', 'kind' => 'secondary' ), array( 'value' => 'resend', 'label' => 'Resend invites', 'kind' => 'secondary' ) ) ) ) ) ); };
$pick_line = static function ( $names, $open = '' ) { return '<details class="wpcpm-ui-pick-bar__fold"' . $open . '><summary class="wpcpm-ui-pick-bar__opener"><span class="wpcpm-ui-pick-bar__title">What you can do with several</span>' . $names . '<span class="wpcpm-ui-pick-bar__chev" aria-hidden="true">' . WPCPM_Icons::ui( 'chevron', 20 ) . '</span></summary></details><div class="wpcpm-ui-pick-bar__count">'; };
$pick_said = ' <span class="wpcpm-ui-pick-bar__names">Create &lt;account&gt;, Send invites, Resend invites</span>';
ck( 'the bar starts with its one line for a phone: what it is for, the names of every act, no heading, closed, before all it opens', array( str_contains( $pick_acts(), $pick_line( $pick_said ) ), substr_count( $pick_acts(), '<details' ), preg_match( '~<h[1-6]~', $pick_acts() ) ), array( true, 1, 0 ) );
ck( 'it is open when the bar has something to say about a press, the words before it', 1 === preg_match( '~<div class="wpcpm-ui-pick-bar__message"><p>No\.</p></div>' . preg_quote( $pick_line( $pick_said, ' open' ), '~' ) . '~', $pick_acts( array( 'message' => '<p>No.</p>' ) ) ), true );
ck( 'a bar with one press says what it is for, which is what the press does', array( substr_count( $pick_none, '<details class="wpcpm-ui-pick-bar__fold">' ), str_contains( $pick_none, 'wpcpm-ui-pick-bar__names' ) ), array( 1, false ) );
ck( 'the way back to the bar on a phone: hidden until the script shows it, how many are selected, a link to the bar', part( 'pick_jump', array( 'id' => 'x-bar', 'label' => 'Change them' ) ), '<div class="wpcpm-ui-pick-jump" data-wpcpm-pick-jump="x-bar" hidden><p class="wpcpm-ui-pick-bar__words" data-wpcpm-picked="%s selected"></p><a class="wpcpm-btn wpcpm-btn--primary" href="#x-bar">Change them</a></div>' );
// 1.123.145: how many are selected stands beside the press too, and in the heading of a folded group of the rows. Both are the script's: the server prints them empty, so nothing is drawn without it.
$beside = '<p class="wpcpm-ui-pick-bar__beside" data-wpcpm-picked="%s selected" aria-hidden="true"></p>';
ck( 'beside the press of a bar the number of rows selected has its place, empty as printed, whatever the bar holds; a bar with several acts has none, its number stands over them', array( 1 === preg_match( '~<div class="wpcpm-ui-pick-bar__send"><button[^>]*>.*?</button>' . preg_quote( $beside, '~' ) . '</div>~s', $pick_bar ), str_contains( $pick_none, $beside ), str_contains( $pick_rest, $beside ), str_contains( $pick_acts(), 'beside' ) ), array( true, true, true, false ) );
ck( 'the head of a folded group whose rows are selected has the place for how many, empty as printed; a head without it prints as before', array( part( 'fold_head', array( 'title' => 'Lead', 'phrase' => '2 schools', 'picks' => true ) ), part( 'fold_head', array( 'title' => 'Lead', 'phrase' => '2 schools', 'picks' => false ) ) ), array( str_replace( '<span class="wpcpm-ui-fold__end">', '<span class="wpcpm-ui-fold__end"><span class="wpcpm-ui-fold__picked" data-wpcpm-picked-here="%s selected"></span>', part( 'fold_head', array( 'title' => 'Lead', 'phrase' => '2 schools' ) ) ), part( 'fold_head', array( 'title' => 'Lead', 'phrase' => '2 schools' ) ) ) );
ck( 'what a press did and the button that takes it back are one block', part( 'outcome', '<p>Done.</p>', '<form></form>' ), '<div class="wpcpm-ui-outcome"><p>Done.</p><form></form></div>' );
ck( 'it loads the script that counts and ticks', in_array( WPCPM_UI::SCRIPT, $GLOBALS['scripts'], true ), true );

// ------------------------------------------------------------------ the fields that narrow
echo "--- the fields that narrow a list, and what is chosen\n";
$find_field  = array( 'key' => 'find', 'id' => 'x-find', 'name' => 'x_find', 'label' => 'Find a student', 'type' => 'search', 'value' => 'a & b', 'attrs' => array( 'placeholder' => 'Name' ) );
$track_field = array( 'key' => 'track', 'id' => 'x-track', 'name' => 'x_track', 'label' => 'Track', 'type' => 'select', 'options' => array( '' => 'All', 't1' => 'Track <1>' ), 'value' => 't1' );
$day_field   = array( 'key' => 'from', 'id' => 'x-from', 'name' => 'x_from', 'label' => 'Started on or after', 'type' => 'date', 'value' => '2026-01-05', 'words' => 'January 5, 2026' );
$all_field   = array( 'key' => 'mentor', 'id' => 'x-mentor', 'name' => 'x_mentor', 'label' => 'Mentor', 'type' => 'select', 'options' => array( '' => 'All' ), 'value' => '' );
$old_field   = array( 'key' => 'school', 'id' => 'x-school', 'name' => 'x_school', 'label' => 'School', 'type' => 'select', 'options' => array( '' => 'All' ), 'value' => 'gone' );
$list_fields = array( $find_field, $track_field, $day_field, $all_field, $old_field );
$send        = '<div class="wpcpm-ui-narrow__send"><button type="submit" class="wpcpm-btn wpcpm-btn--secondary">Show</button></div></div>';
ck( 'a group named Narrow the list, always in view: each field in turn, what the caller adds, and one secondary Show at its end', part( 'narrow', array( $find_field, $track_field ), '<p>sort</p>' ), '<div class="wpcpm-ui-narrow" role="group" aria-label="Narrow the list">' . WPCPM_UI::field( $find_field ) . WPCPM_UI::field( $track_field ) . '<p>sort</p>' . $send );
ck( 'no fields print nothing', part( 'narrow', array(), '' ), '' );
$without = static function ( $key ) { return 'https://example.org/list/?without=' . $key . '&x=1'; };
$chosen  = part( 'chosen', $list_fields, $without, 'https://example.org/list/' );
preg_match_all( '~<li><a class="wpcpm-ui-chosen__item" href="([^"]*)" aria-label="([^"]*)"><span class="wpcpm-ui-chosen__words">([^<]*)</span><svg .*?</svg></a></li>~s', $chosen, $said, PREG_SET_ORDER );
ck( 'what is chosen: each field with a value, in the fields\' order, its name and its choice in words, and a link that takes that one off', array_map( static function ( $m ) { return array( $m[1], $m[2], $m[3] ); }, $said ), array(
	array( 'https://example.org/list/?without=find&#038;x=1', 'Remove Find a student: a &amp; b', 'Find a student: a &amp; b' ),
	array( 'https://example.org/list/?without=track&#038;x=1', 'Remove Track: Track &lt;1&gt;', 'Track: Track &lt;1&gt;' ),
	array( 'https://example.org/list/?without=from&#038;x=1', 'Remove Started on or after: January 5, 2026', 'Started on or after: January 5, 2026' ),
	array( 'https://example.org/list/?without=school&#038;x=1', 'Remove School: gone', 'School: gone' ),
) );
ck( 'the line is a list named What is chosen, and Clear all ends it', 1 === preg_match( '~^<div class="wpcpm-ui-chosen"><ul class="wpcpm-ui-chosen__items" aria-label="What is chosen">.*</ul>' . preg_quote( part( 'clear_link', 'https://example.org/list/' ), '~' ) . '</div>$~s', $chosen ), true );
$looked = static function ( array $fields, $tab = '', array $where = array() ) { return preg_replace( '~^<p class="wpcpm-ui-list__empty">(.*)</p>$~s', '$1', part( 'none_found', 'No student matches.', $fields, $tab, $where ) ); };
ck( 'a search with no result says where it looked: the words, the tab and each filter as the chips have it', array(
	$looked( $list_fields, 'Left' ),
	$looked( array( $find_field, $all_field ), 'Left' ),
	$looked( array( $find_field, $track_field ) ),
	$looked( array( $find_field ) ),
), array(
	'No student matches. Searched for &quot;a &amp; b&quot; under Left, with Track: Track &lt;1&gt;, Started on or after: January 5, 2026, School: gone.',
	'No student matches. Searched for &quot;a &amp; b&quot; under Left.',
	'No student matches. Searched for &quot;a &amp; b&quot; with Track: Track &lt;1&gt;.',
	'No student matches. Searched for &quot;a &amp; b&quot; in the whole list.',
) );
ck( 'with filters and no search it says under which tab it looked; with neither, or with no tab to name, the one sentence is enough', array( $looked( array( $all_field, $track_field ), 'Left' ), $looked( array( $track_field ) ), $looked( array( $all_field ), 'Left' ) ), array( 'No student matches. Looked under Left, with Track: Track &lt;1&gt;.', 'No student matches.', 'No student matches.' ) );
ck( 'with nothing chosen an empty tab is no search: no way to a wider one', $looked( array( $all_field ), 'Left', part( 'wider', 1200, 'All', 'https://example.org/?all=1' ) ), 'No student matches.' );
ck( 'what a wider tab finds: how many, as a link there; none is said, and is no link', array( $looked( array( $find_field ), 'Left', part( 'wider', 1200, 'All', 'https://example.org/?all=1&b=2' ) ), $looked( array( $find_field ), 'Left', part( 'wider', 0, 'All', 'https://example.org/?all=1' ) ) ), array(
	'No student matches. Searched for &quot;a &amp; b&quot; under Left. <a href="https://example.org/?all=1&#038;b=2">Show 1,200 under All</a>',
	'No student matches. Searched for &quot;a &amp; b&quot; under Left. None under All either.',
) );
ck( 'nothing chosen prints nothing', part( 'chosen', array( $all_field ), $without, 'https://example.org/list/' ), '' );
ck( 'the list\'s head: how many rows, and at its end what the caller gives', array( part( 'list_head', '34 <enrollments>', '<form>file</form>' ), part( 'list_head', '1 mentor', '' ) ), array( '<div class="wpcpm-ui-list-head"><p class="wpcpm-ui-list-head__count">34 &lt;enrollments&gt;</p><form>file</form></div>', '<div class="wpcpm-ui-list-head"><p class="wpcpm-ui-list-head__count">1 mentor</p></div>' ) );
ck( 'a link before the file keeps to it, so the two take a new line together', part( 'list_head', '1 school', '<form>file</form>', '', '<a>older</a>' ), '<div class="wpcpm-ui-list-head"><p class="wpcpm-ui-list-head__count">1 school</p><div class="wpcpm-ui-list-head__end"><a>older</a><form>file</form></div></div>' );
ck( 'whose rows are shown: the label, and one quiet link that shows the others', part( 'viewing_switch', 'Showing <all>', 'Show yours', 'https://example.org/list/?a=1&b=2' ), '<div class="wpcpm-ui-viewing"><span class="wpcpm-ui-viewing__label">Showing &lt;all&gt;</span>' . WPCPM_UI::button( array( 'label' => 'Show yours', 'kind' => 'quiet', 'href' => 'https://example.org/list/?a=1&b=2', 'side' => 'front' ) ) . '</div>' );

// ------------------------------------------------------------------ the head of one record's page
echo "--- the head of one record's page\n";
$back = part( 'way_back', 'All <people>', 'https://example.org/admin/?wpcpm_view=students&find=a%26b' );
ck( 'the way back: the list\'s own name as a link, its drawing for the eye only, and "Back to" before the name for a screen reader', $back, '<p class="wpcpm-ui-back"><a href="https://example.org/admin/?wpcpm_view=students&#038;find=a%26b" aria-label="Back to All &lt;people&gt;">' . WPCPM_Icons::svg( 'chevron-down', 16 ) . 'All &lt;people&gt;</a></p>' );
ck( 'with no address there is no way back', part( 'way_back', 'All people', '' ), '' );
$head = part( 'record_head', array(
	'page_name' => '<h1>Example page</h1>',
	'back'      => array( 'label' => 'All <people>', 'href' => 'https://example.org/admin/?wpcpm_view=students&find=a%26b' ),
	'name'      => 'Ada <Example>',
	'id'        => 'x-title',
	'tag'       => array( 'words' => 'On the program', 'tone' => 'green' ),
	'facts'     => array( 'A & B', array( 'html' => '<a href="#x">C</a>' ) ),
) );
ck( 'the head: the page\'s name, the way back, the name as the heading, then the tag and the facts', $head, '<header class="wpcpm-head"><div class="wpcpm-head__copy">' . WPCPM_UI::head_row( '<h1>Example page</h1>' ) . $back . '<h2 class="wpcpm-head__title" id="x-title">Ada &lt;Example&gt;</h2><p class="wpcpm-ui-item__facts">' . WPCPM_UI::tag( 'On the program', 'green' ) . '<span class="wpcpm-ui-item__run">' . one_of( '~<span class="wpcpm-ui-item__run">(.*)</span></p>~s', WPCPM_UI::facts_line( array( 'A & B', array( 'html' => '<a href="#x">C</a>' ) ) ) ) . '</span></p></div></header>' );
ck( 'with a sentence and nothing else: no id, no line of facts', part( 'record_head', array( 'page_name' => '', 'name' => 'Students', 'lede' => 'Not <here>.' ) ), '<header class="wpcpm-head"><div class="wpcpm-head__copy">' . WPCPM_UI::head_row( '' ) . '<h2 class="wpcpm-head__title">Students</h2><p class="wpcpm-head__lede">Not &lt;here&gt;.</p></div></header>' );
ck( 'a name of one long run may break', false !== strpos( part( 'record_head', array( 'name' => str_repeat( 'x', 40 ) ) ), '<wbr>' ), true );

// ------------------------------------------------------------------ the sheet
echo "--- the sheet\n";
$sheet = (string) file_get_contents( __DIR__ . '/../assets/css/parts.css' );
$from  = strpos( $sheet, '/* ---------- The heading that sorts, the paging line (lists): from here ---------- */' );
$to    = strpos( $sheet, '/* ---------- The heading that sorts, the paging line (lists): to here ---------- */' );
ck( 'the parts\' rules sit between their two marker comments, each once', array( false !== $from, false !== $to && $to > $from, substr_count( $sheet, 'The heading that sorts, the paging line (lists)' ) ), array( true, true, 2 ) );
$block = false !== $from && false !== $to ? substr( $sheet, $from, $to - $from ) : '';
$own   = true;
foreach ( all_of( '~(?:^|})\s*(?:/\*.*?\*/\s*)*([^{}/@]+)\{~s', $block ) as $selectors ) {
	foreach ( explode( ',', $selectors ) as $selector ) {
		$own = $own && 1 === preg_match( '~\.wpcpm-ui-(sort|paging|narrow|chosen|list-head)(?![a-z0-9])~', $selector );
	}
}
ck( 'every rule there styles the parts\' own classes', array( '' !== $block, $own ), array( true, true ) );
// Where the table stacks its rows: the phone, a narrow main area, and wp-admin's phone. In each, the link gives way to
// the plain words and the Sort by fields show.
$stacked = array();
foreach ( array( '@media (max-width: 600px)' => '', '@container wpcpm-main ( max-width: 799.98px )' => '', '@media (max-width: 782px)' => '.wpcpm-wrap ' ) as $query => $pre ) {
	$at    = strpos( $block, $query . ' {' );
	$rules = false === $at ? '' : (string) preg_replace( '~\s+~', ' ', substr( $block, $at, (int) strpos( $block, "\n}\n", $at ) - $at ) );
	$stacked[ $query ] = array(
		false !== strpos( $rules, $pre . '.wpcpm-ui-sort { display: none; }' ),
		false !== strpos( $rules, $pre . '.wpcpm-ui-sort__plain { display: inline; }' ),
		false !== strpos( $rules, $pre . '.wpcpm-ui-sort-by { display: contents; }' ),
	);
}
ck( 'stacked, at each of the three widths: no link, the plain words, the Sort by fields', $stacked, array_fill_keys( array_keys( $stacked ), array( true, true, true ) ) );
$wide = (string) preg_replace( '~\s+~', ' ', (string) preg_replace( '~@(media|container)[^{]*\{.*?\n\}\n~s', '', $block ) );
ck( 'at every other width: the link, no plain words, no Sort by fields', array( false !== strpos( $wide, '.wpcpm-ui-sort__plain { display: none; }' ), false !== strpos( $wide, '.wpcpm-ui-sort-by { display: none; }' ) ), array( true, true ) );
ck( 'and sets no !important', substr_count( $block, '!important' ), 0 );
$flat = (string) preg_replace( '~\s+~', ' ', $sheet );
ck( 'the way back: high enough for a finger on a phone and in a narrow main area, a ring around it for the keyboard, and its arrow turned by the way the language is read', array(
	1 === preg_match( '~@media \(max-width: 600px\) \{ \.wpcpm-ui-back a \{[^}]*min-height: 44px;~', $flat ),
	1 === preg_match( '~@container wpcpm-main \( max-width: 799\.98px \) \{ \.wpcpm-ui-back a \{[^}]*min-height: 44px;~', $flat ),
	1 === preg_match( '~\.wpcpm-ui-back a:focus-visible \{ outline: 2px solid~', $flat ),
	false !== strpos( $flat, '.wpcpm-ui-back svg { ' ) && false !== strpos( $flat, '[dir="rtl"] .wpcpm-ui-back svg { ' ),
), array( true, true, true, true ) );
// The fields that narrow: a grid across the page's width, so they stand side by side, two to a line at the least. The two
// Sort by fields are drawn as the grid's own (display: contents), so they stand as far from the field before them as any.
ck( 'the fields that narrow: side by side over the whole width, as many to a line as fit from 150px and never fewer than two, the search as wide as two, Show level with the boxes', array( false !== strpos( $wide, '.wpcpm-ui-narrow { align-items: end; display: grid; gap: var( --wpcpm-f-field ) var( --wpcpm-f-gap ); grid-template-columns: repeat( auto-fit, minmax( min( 150px, calc( 50% - 6px ) ), 1fr ) );' ), 1 === preg_match( '~\.wpcpm-ui-narrow > \.wpcpm-ui-field:first-child \{[^}]*grid-column: span 2;~', $wide ), 1 === preg_match( '~\.wpcpm-ui-narrow \.wpcpm-ui-field \{[^}]*margin-top: 0;~', $wide ), 1 === preg_match( '~\.wpcpm-ui-narrow \.wpcpm-ui-field__control[^{]*\{[^}]*max-width: none; min-width: 0; width: 100%;~', $wide ) ), array( true, true, true, true ) );
ck( 'inside an item the rows stand 12px under the line over them, as the page keeps them in a view', false !== strpos( $wide, '.wpcpm-ui-item > .wpcpm-ui-list-head + .wpcpm-ui-table { margin-top: var( --wpcpm-f-gap ); }' ), true );
// Short pages, 1.123.143: a phone's fields, under 480px of main area.
$phone_at    = strpos( $block, '@container wpcpm-main ( max-width: 479.98px ) {' );
$phone_rules = false === $phone_at ? '' : (string) preg_replace( '~\s+~', ' ', substr( $block, $phone_at, (int) strpos( $block, "\n}\n", $phone_at ) - $phone_at ) );
ck( 'on a phone: two fields to a line, the search alone on its own, Sort by and Show on one, each label inside its box over the value, and none of them hidden', array(
	str_contains( $phone_rules, '.wpcpm-ui-narrow > .wpcpm-ui-field { flex: 1 1 calc( 50% - 4px ); }' ),
	str_contains( $phone_rules, '.wpcpm-ui-narrow > .wpcpm-ui-field:has( > [type="search"] ) { flex-basis: 100%; }' ),
	str_contains( $phone_rules, '.wpcpm-ui-narrow .wpcpm-ui-sort-by > .wpcpm-ui-field { flex: 1 1 200px; }' ),
	1 === preg_match( '~\.wpcpm-ui-narrow \.wpcpm-ui-field__label \{[^}]*position: absolute;~', $phone_rules ),
	1 === preg_match( '~\.wpcpm-ui-narrow \.wpcpm-ui-field \.wpcpm-ui-field__control \{ height: (4[4-9])px;~', $phone_rules ),
	str_contains( $phone_rules, 'none; }' ),
), array( true, true, true, true, true, false ) );
// 1.123.145: the Overview's Administrator and Country filled a line, so Show stood on one of its own under them. A row with
// no search and an even number of fields gives its first the whole line, so the last always has Show beside it.
ck( 'with no search and an even number of fields the first takes the line, so Show stands beside the last filter', str_contains( $phone_rules, '.wpcpm-ui-narrow--even > .wpcpm-ui-field:first-child:nth-last-child( odd ) { flex-basis: 100%; }' ), true );
ck( 'and the number of rows and the list\'s file on one line, the note under them', array( str_contains( $phone_rules, '.wpcpm-ui-list-head__count { margin-inline-end: auto; }' ), 1 === preg_match( '~\.wpcpm-ui-list-head__note \{ flex-basis: 100%;[^}]*order: 1; \}~', $phone_rules ) ), array( true, true ) );
// The pages of a list with boxes stand inside its form, whose gap is 12px here: 4px more is the 16px every list has (1.123.145).
$view_css = (string) preg_replace( array( '~/\*.*?\*/~s', '~\s+~' ), array( '', ' ' ), (string) file_get_contents( __DIR__ . '/../assets/css/administrator.css' ) );
ck( 'and in the Administrator Dashboard\'s views what stands over a list stands closer together there, so the rows start nearer the top', 1 === preg_match( '~@container wpcpm-main \( max-width: 479\.98px \) \{ \.wpcpm-frame \.wpcpm-administrator > form > \.wpcpm-ui-bar \{ margin-top: -8px; \} \.wpcpm-frame \.wpcpm-administrator > \.wpcpm-ui-picks \{ gap: 12px; \} \.wpcpm-frame \.wpcpm-administrator > \.wpcpm-ui-picks > \.wpcpm-ui-paging \{ margin-top: 4px; \} \.wpcpm-frame \.wpcpm-administrator \.wpcpm-ui-head-row > \.wpcpm-ui-viewing \{ column-gap: 8px; margin-block: -8px; \} [^{}]*\.wpcpm-ui-viewing__label, [^{}]*\.wpcpm-ui-viewing \.wpcpm-btn--quiet \{ font-size: 13px; \} \}~', $view_css ), true );
$edges = array();
foreach ( array( '@media (max-width: 600px)' => '', '@container wpcpm-main ( max-width: 799.98px )' => '', '@media (max-width: 782px)' => '.wpcpm-wrap ' ) as $query => $pre ) {
	$at              = strpos( $block, $query . ' {' );
	$rules           = false === $at ? '' : (string) preg_replace( '~\s+~', ' ', substr( $block, $at, (int) strpos( $block, "\n}\n", $at ) - $at ) );
	$edges[ $query ] = array( false !== strpos( $rules, $pre . '.wpcpm-ui-paging__steps { margin-inline-start: -11px; }' ), false !== strpos( $rules, $pre . '.wpcpm-ui-paging__label { padding-inline-start: 0; }' ) );
}
ck( 'where the paging line wraps, First and Rows per page start at the line\'s own edge', $edges, array_fill_keys( array_keys( $edges ), array( true, true ) ) );
// But the one rule for what a finger presses, which names every control of every page (phones and looks, point 1).
$finger = (string) strstr( $sheet, '/* ---------- What a finger presses: from here' );
ck( 'no rule outside the block names the parts, but the one for what a finger presses', array( '' !== $finger, preg_match( '~\.wpcpm-ui-(sort|paging|narrow|chosen|list-head)(?![a-z0-9])~', str_replace( array( $block, $finger ), '', $sheet ) ) ), array( true, 0 ) );
ck( 'the arrow is drawn for both directions and the focus ring is the parts\' own', array( false !== strpos( $block, '.wpcpm-ui-sort--asc .wpcpm-ui-sort__arrow' ), false !== strpos( $block, '.wpcpm-ui-sort--desc .wpcpm-ui-sort__arrow' ), false !== strpos( $block, '.wpcpm-ui-sort:focus-visible' ) ), array( true, true, true ) );

echo "\n" . ( $fail ? "$fail of $checks checks failed" : "all $checks checks passed" ) . "\n";
exit( $fail ? 1 : 0 );
