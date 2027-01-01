<?php
/**
 * WPCPM_List_State: what a list of records is sorted by, which way, which page it shows and how many rows a page.
 *
 * What each block pins, and why:
 *
 * - **The list as it opens**: an address that names nothing gives the list's own sort and direction, page 1 and 50
 *   rows.
 * - **What the address asks**: a sort the list allows, either direction, a page and one of the three sizes are taken.
 * - **A wrong value is the default, never a notice**: a sort the list does not have, a direction that is no direction,
 *   a page that is no whole number above zero, a size that is not offered, and a list where a word is expected.
 * - **The direction left out** is the list's own for its own sort and ascending for any other.
 * - **The person's rows per page are kept**: a size asked in the address is kept for the person and the list, and an
 *   address without one reads it back; another list and another person have their own; a wrong kept value is 20. A size
 *   beside a page is no choice: it comes with a press on Next or a link somebody sent, so it is shown and not kept.
 * - **The address arguments** leave out what the list opens with, put the page back to 1 when the sort, the direction
 *   or the size changes, always write a size that was chosen, and write the size beside a page so a link sent on
 *   shows the same rows to a person who keeps another size.
 * - **The order**: by words, by numbers, both ways; a row with nothing recorded comes last both ways; rows that are
 *   equal keep the order they came in, both ways; a sort without a rule leaves the rows as they came.
 * - **The page**: the rows of the page, its number among the pages, and the first and the last row's number; a page
 *   past the end is the last page; no rows is one empty page.
 * - **The heading's direction**: a press asks for ascending, and for descending only on the column the list is sorted
 *   by ascending.
 * - **The address**: every value is encoded, so words with "&", "+", "#", a space or letters of any script come back from
 *   the address as they went in, whatever is added after them; an empty value is left out.
 * - **The links that select rows**: the page's, and those of every page while the list has more than one and not
 *   everything is selected; with rows of other pages selected the page's link says that it leaves the others out.
 *
 * Run: php bin/test-list-state.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['meta']   = array();
$GLOBALS['writes'] = 0;
function get_user_meta( $user_id, $key = '', $single = false ) {
	return $GLOBALS['meta'][ (int) $user_id ][ $key ] ?? '';
}
function update_user_meta( $user_id, $key, $value ) {
	++$GLOBALS['writes'];
	$GLOBALS['meta'][ (int) $user_id ][ $key ] = $value;
	return true;
}

function __( $s, $d = null ) { return $s; }
function number_format_i18n( $n ) { return number_format( $n ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : stripslashes( (string) $v ); }
function wp_slash( $v ) { return is_array( $v ) ? array_map( 'wp_slash', $v ) : addslashes( (string) $v ); }
function sanitize_text_field( $s ) { return trim( (string) preg_replace( '/\s+/', ' ', strip_tags( (string) $s ) ) ); }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
function wp_parse_str( $query, &$out ) { parse_str( (string) $query, $out ); }
function wp_get_referer() { return $GLOBALS['referer'] ?? false; }

require_once __DIR__ . '/stubs/add-query-arg.php';

$file = __DIR__ . '/../includes/class-wpcpm-list-state.php';
if ( is_readable( $file ) ) {
	require_once $file;
}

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

if ( ! class_exists( 'WPCPM_List_State' ) ) {
	ck( 'the class is there', false, true );
	echo "\n1 of 1 checks failed\n";
	exit( 1 );
}

$sorts = array( 'student', 'track', 'started', 'hours' );

/** The four values a state holds, of the request given. */
function state_of( array $request, int $user = 0, string $sort = 'student', string $dir = 'asc' ) {
	global $sorts;
	$state = WPCPM_List_State::read( 'wpcpm_students', $sorts, $sort, $dir, $request, $user );
	return array( $state['sort'], $state['dir'], $state['page'], $state['size'] );
}

// ------------------------------------------------------------------ the list as it opens
echo "--- the list as it opens\n";
ck( 'an address that names nothing: the list\'s own sort and direction, page 1, 20 rows', state_of( array() ), array( 'student', 'asc', 1, 20 ) );
ck( 'the sizes offered', WPCPM_List_State::SIZES, array( 20, 50, 100 ) );
ck( 'a list that opens newest first keeps its own direction', state_of( array(), 0, 'started', 'desc' ), array( 'started', 'desc', 1, 20 ) );

// ------------------------------------------------------------------ what the address asks
echo "--- what the address asks\n";
ck(
	'a sort, a direction, a page and a size are taken',
	state_of( array( 'wpcpm_students_sort' => 'hours', 'wpcpm_students_dir' => 'desc', 'wpcpm_students_page' => '3', 'wpcpm_students_rows' => '100' ) ),
	array( 'hours', 'desc', 3, 100 )
);
ck( 'another list\'s arguments are not read', state_of( array( 'wpcpm_mentors_sort' => 'hours', 'wpcpm_mentors_page' => '4' ) ), array( 'student', 'asc', 1, 20 ) );
ck( 'another sort with no direction is ascending, whatever the list\'s own direction', state_of( array( 'wpcpm_students_sort' => 'track' ), 0, 'started', 'desc' ), array( 'track', 'asc', 1, 20 ) );
ck( 'the list\'s own sort named with no direction keeps the list\'s own direction', state_of( array( 'wpcpm_students_sort' => 'started' ), 0, 'started', 'desc' ), array( 'started', 'desc', 1, 20 ) );
ck( 'Sort by asks for a column and its way in one word', array( state_of( array( 'wpcpm_students_sort' => 'started-desc' ) ), state_of( array( 'wpcpm_students_sort' => 'track-asc' ), 0, 'started', 'desc' ), state_of( array( 'wpcpm_students_sort' => 'started-asc' ), 0, 'started', 'desc' ) ), array( array( 'started', 'desc', 1, 20 ), array( 'track', 'asc', 1, 20 ), array( 'started', 'asc', 1, 20 ) ) );
ck( 'and one that names no column, or no way, is the list as it opens', array( state_of( array( 'wpcpm_students_sort' => 'nothing-desc' ) ), state_of( array( 'wpcpm_students_sort' => 'started-sideways' ) ), state_of( array( 'wpcpm_students_sort' => '-desc' ) ) ), array_fill( 0, 3, array( 'student', 'asc', 1, 20 ) ) );
ck( 'the list\'s own sort the other way', state_of( array( 'wpcpm_students_dir' => 'asc' ), 0, 'started', 'desc' ), array( 'started', 'asc', 1, 20 ) );

// ------------------------------------------------------------------ a wrong value is the default
echo "--- a wrong value is the default\n";
foreach ( array(
	'a sort the list does not have'       => array( 'wpcpm_students_sort' => 'email' ),
	'a sort in capitals'                  => array( 'wpcpm_students_sort' => 'HOURS' ),
	'a direction that is no direction'    => array( 'wpcpm_students_dir' => 'sideways' ),
	'a page of zero'                      => array( 'wpcpm_students_page' => '0' ),
	'a page below zero'                   => array( 'wpcpm_students_page' => '-2' ),
	'a page that is no number'            => array( 'wpcpm_students_page' => 'two' ),
	'a page with a fraction'              => array( 'wpcpm_students_page' => '2.5' ),
	'a size that is not offered'          => array( 'wpcpm_students_rows' => '75' ),
	'a size of zero'                      => array( 'wpcpm_students_rows' => '0' ),
	'a list where a word is expected'     => array( 'wpcpm_students_sort' => array( 'hours' ), 'wpcpm_students_dir' => array( 'desc' ), 'wpcpm_students_page' => array( '2' ), 'wpcpm_students_rows' => array( '100' ) ),
	'nothing but spaces'                  => array( 'wpcpm_students_sort' => '  ', 'wpcpm_students_page' => ' ', 'wpcpm_students_rows' => ' ' ),
) as $label => $request ) {
	ck( $label, state_of( $request ), array( 'student', 'asc', 1, 20 ) );
}
ck( 'a page far past any list is kept as a number, for the slice to bring back', state_of( array( 'wpcpm_students_page' => '99999999999999999999' ) )[2] >= 1, true );
ck( 'spaces around a right value do not spoil it', state_of( array( 'wpcpm_students_sort' => ' hours ', 'wpcpm_students_page' => ' 2 ' ) ), array( 'hours', 'asc', 2, 20 ) );

// ------------------------------------------------------------------ the person's rows per page are kept
echo "--- the person's rows per page are kept\n";
$GLOBALS['meta']   = array();
$GLOBALS['writes'] = 0;
ck( 'a size asked is taken', state_of( array( 'wpcpm_students_rows' => '100' ), 7 )[3], 100 );
ck( 'and kept for the person, under the list', $GLOBALS['meta'][7][ WPCPM_List_State::META ] ?? null, array( 'wpcpm_students' => 100 ) );
ck( 'an address without a size reads it back', state_of( array(), 7 )[3], 100 );
state_of( array( 'wpcpm_students_rows' => '50', 'wpcpm_students_page' => '1' ), 7 );
ck( 'a size chosen by a link that names the first page, as on the cards of Overview, is kept too', $GLOBALS['meta'][7][ WPCPM_List_State::META ], array( 'wpcpm_students' => 50 ) );
state_of( array( 'wpcpm_students_rows' => '100' ), 7 );
ck( 'another person opens at 20', state_of( array(), 8 )[3], 20 );
$other = WPCPM_List_State::read( 'wpcpm_mentors', array( 'mentor' ), 'mentor', 'asc', array(), 7 );
ck( 'another list of the same person opens at 20', $other['size'], 20 );
$opens = static function ( array $request, $user_id ) { return WPCPM_List_State::read( 'wpcpm_opens', array( 'newest' ), 'newest', 'desc', $request, $user_id )['size']; };
ck( 'a list opens with twenty, until a person chooses others, which are the ones they keep', array( $opens( array(), 91 ), $opens( array( 'wpcpm_opens_rows' => '100' ), 91 ), $opens( array(), 91 ), $opens( array(), 92 ), $opens( array( 'wpcpm_opens_rows' => '7' ), 92 ) ), array( 20, 100, 100, 20, 20 ) );
$before = $GLOBALS['writes'];
state_of( array( 'wpcpm_students_rows' => '100' ), 7 );
ck( 'the same size asked again writes nothing', $GLOBALS['writes'], $before );
state_of( array( 'wpcpm_students_rows' => '75' ), 7 );
ck( 'a size that is not offered writes nothing and leaves the kept one', array( $GLOBALS['writes'], state_of( array(), 7 )[3] ), array( $before, 100 ) );
WPCPM_List_State::read( 'wpcpm_mentors', array( 'mentor' ), 'mentor', 'asc', array( 'wpcpm_mentors_rows' => '20' ), 7 );
ck( 'a second list is kept beside the first', $GLOBALS['meta'][7][ WPCPM_List_State::META ], array( 'wpcpm_students' => 100, 'wpcpm_mentors' => 20 ) );
state_of( array( 'wpcpm_students_rows' => '20' ) );
ck( 'nobody signed in: nothing is kept', $GLOBALS['meta'][0] ?? null, null );
ck( 'a size beside a page is shown and not kept: it came with Next, or with a link somebody sent', array( state_of( array( 'wpcpm_students_page' => '2', 'wpcpm_students_rows' => '50' ), 12 )[3], $GLOBALS['meta'][12] ?? null, state_of( array(), 12 )[3] ), array( 50, null, 20 ) );
ck( 'nor does it replace the size a person chose', array( state_of( array( 'wpcpm_students_page' => '2', 'wpcpm_students_rows' => '20' ), 7 )[3], state_of( array(), 7 )[3] ), array( 20, 100 ) );
$GLOBALS['meta'][9][ WPCPM_List_State::META ] = array( 'wpcpm_students' => 75 );
ck( 'a kept size that is not offered is 20', state_of( array(), 9 )[3], 20 );
$GLOBALS['meta'][9][ WPCPM_List_State::META ] = 'broken';
ck( 'a kept value that is no list is 20', state_of( array(), 9 )[3], 20 );
ck( 'and a size asked then replaces it', array( state_of( array( 'wpcpm_students_rows' => '20' ), 9 )[3], $GLOBALS['meta'][9][ WPCPM_List_State::META ] ), array( 20, array( 'wpcpm_students' => 20 ) ) );
// Short pages, 1.123.143: the lists open at 20 rows since then, and at 50 before.
$GLOBALS['meta'][10][ WPCPM_List_State::META ] = array( 'wpcpm_students' => 50 );
ck( 'whoever chose 50 or 100 keeps the choice, and whoever chose nothing opens at 20', array( state_of( array(), 10 )[3], state_of( array(), 7 )[3], state_of( array(), 11 )[3] ), array( 50, 100, 20 ) );
ck( 'a link that names 50 rows shows 50, to a person who chose nothing and to nobody signed in', array( state_of( array( 'wpcpm_students_rows' => '50', 'wpcpm_students_page' => '2' ), 11 ), state_of( array( 'wpcpm_students_rows' => '50', 'wpcpm_students_page' => '2' ) ) ), array_fill( 0, 2, array( 'student', 'asc', 2, 50 ) ) );

// ------------------------------------------------------------------ the address arguments
echo "--- the address arguments\n";
$GLOBALS['meta'] = array();
$open            = WPCPM_List_State::read( 'wpcpm_students', $sorts, 'student', 'asc', array() );
ck( 'the list as it opens needs no argument', WPCPM_List_State::args( $open ), array() );
$asked = WPCPM_List_State::read( 'wpcpm_students', $sorts, 'student', 'asc', array( 'wpcpm_students_sort' => 'hours', 'wpcpm_students_dir' => 'desc', 'wpcpm_students_page' => '3', 'wpcpm_students_rows' => '100' ) );
ck(
	'every value that differs is written, under the list\'s prefix',
	WPCPM_List_State::args( $asked ),
	array( 'wpcpm_students_sort' => 'hours', 'wpcpm_students_dir' => 'desc', 'wpcpm_students_page' => 3, 'wpcpm_students_rows' => 100 )
);
ck( 'another sort ascending writes no direction', WPCPM_List_State::args( $open, array( 'sort' => 'track' ) ), array( 'wpcpm_students_sort' => 'track' ) );
ck( 'the list\'s own sort descending writes the direction alone', WPCPM_List_State::args( $open, array( 'dir' => 'desc' ) ), array( 'wpcpm_students_dir' => 'desc' ) );
ck( 'a change of sort puts the page back to 1', WPCPM_List_State::args( $asked, array( 'sort' => 'track', 'dir' => 'asc' ) ), array( 'wpcpm_students_sort' => 'track', 'wpcpm_students_rows' => 100 ) );
ck( 'a change of direction puts the page back to 1', WPCPM_List_State::args( $asked, array( 'dir' => 'asc' ) ), array( 'wpcpm_students_sort' => 'hours', 'wpcpm_students_rows' => 100 ) );
ck( 'a change of size puts the page back to 1 and writes the size', WPCPM_List_State::args( $asked, array( 'size' => 50 ) ), array( 'wpcpm_students_sort' => 'hours', 'wpcpm_students_dir' => 'desc', 'wpcpm_students_rows' => 50 ) );
ck( 'a size that was chosen is written even when it is the one lists open with, so it is kept', WPCPM_List_State::args( $asked, array( 'size' => WPCPM_List_State::DEFAULT_SIZE ) ), array( 'wpcpm_students_sort' => 'hours', 'wpcpm_students_dir' => 'desc', 'wpcpm_students_rows' => 20 ) );
ck( 'another page keeps the rest, and names the size beside the page', WPCPM_List_State::args( $open, array( 'page' => 2 ) ), array( 'wpcpm_students_page' => 2, 'wpcpm_students_rows' => 20 ) );
ck( 'page 1 is not written', WPCPM_List_State::args( $asked, array( 'page' => 1 ) ), array( 'wpcpm_students_sort' => 'hours', 'wpcpm_students_dir' => 'desc', 'wpcpm_students_rows' => 100 ) );
$newest = WPCPM_List_State::read( 'wpcpm_students', $sorts, 'started', 'desc', array() );
ck( 'a list that opens newest first: its own sort ascending writes the direction', WPCPM_List_State::args( $newest, array( 'dir' => 'asc' ) ), array( 'wpcpm_students_dir' => 'asc' ) );
ck( 'and another sort descending writes both', WPCPM_List_State::args( $newest, array( 'sort' => 'hours', 'dir' => 'desc' ) ), array( 'wpcpm_students_sort' => 'hours', 'wpcpm_students_dir' => 'desc' ) );
ck(
	'the arguments read back give the same list',
	state_of( array_map( 'strval', WPCPM_List_State::args( $asked ) ) ),
	array( 'hours', 'desc', 3, 100 )
);

// ------------------------------------------------------------------ the order
echo "--- the order\n";
$rows = array(
	array( 'key' => 'a', 'name' => 'ada example', 'hours' => 12.5, 'started' => '2026-03-01' ),
	array( 'key' => 'b', 'name' => 'ben example', 'hours' => null, 'started' => '' ),
	array( 'key' => 'c', 'name' => 'cy example', 'hours' => 3, 'started' => '2026-01-15' ),
	array( 'key' => 'd', 'name' => 'di example', 'hours' => 12.5, 'started' => '2026-03-01' ),
	array( 'key' => 'e', 'name' => 'ed example', 'hours' => 100, 'started' => '2025-11-30' ),
);
$values = array(
	'student' => static function ( array $row ) { return $row['name']; },
	'hours'   => static function ( array $row ) { return $row['hours']; },
	'started' => static function ( array $row ) { return '' === $row['started'] ? null : $row['started']; },
);
/** The keys of the rows in the order a state gives. */
function keys_by( array $rows, array $values, string $sort, string $dir ) {
	global $sorts;
	$state = WPCPM_List_State::read( 'wpcpm_students', $sorts, 'student', 'asc', array( 'wpcpm_students_sort' => $sort, 'wpcpm_students_dir' => $dir ) );
	return implode( '', array_column( WPCPM_List_State::order( $rows, $state, $values ), 'key' ) );
}
ck( 'by words, A to Z', keys_by( array_reverse( $rows ), $values, 'student', 'asc' ), 'abcde' );
ck( 'by words, Z to A', keys_by( $rows, $values, 'student', 'desc' ), 'edcba' );
ck( 'by numbers, low to high: 3, 12.5, 12.5, 100, then nothing recorded; equal rows as they came', keys_by( $rows, $values, 'hours', 'asc' ), 'cadeb' );
ck( 'by numbers, high to low: nothing recorded still last, equal rows still as they came', keys_by( $rows, $values, 'hours', 'desc' ), 'eadcb' );
ck( 'numbers compare as numbers: 100 is above 12.5', strpos( keys_by( $rows, $values, 'hours', 'asc' ), 'e' ) > strpos( keys_by( $rows, $values, 'hours', 'asc' ), 'a' ), true );
ck( 'by days, oldest first, no day last', keys_by( $rows, $values, 'started', 'asc' ), 'ecadb' );
ck( 'by days, newest first, no day last', keys_by( $rows, $values, 'started', 'desc' ), 'adceb' );
ck( 'a sort with no rule leaves the rows as they came', keys_by( $rows, $values, 'track', 'desc' ), 'abcde' );
ck( 'no rows: no rows', WPCPM_List_State::order( array(), $open, $values ), array() );
ck( 'the rows come back as a list, their own keys gone', array_keys( WPCPM_List_State::order( array( 'x' => $rows[1], 'y' => $rows[0] ), $open, $values ) ), array( 0, 1 ) );

// ------------------------------------------------------------------ the page
echo "--- the page\n";
/** A page's numbers for a count of rows and a request. */
function page_of( int $count, array $request ) {
	global $sorts;
	$rows  = $count > 0 ? range( 1, $count ) : array();
	$state = WPCPM_List_State::read( 'wpcpm_students', $sorts, 'student', 'asc', $request );
	$page  = WPCPM_List_State::slice( $rows, $state );
	return array( count( $page['rows'] ), $page['page'], $page['pages'], $page['total'], $page['from'], $page['to'] );
}
ck( 'no rows: one empty page', page_of( 0, array() ), array( 0, 1, 1, 0, 0, 0 ) );
ck( 'one row', page_of( 1, array() ), array( 1, 1, 1, 1, 1, 1 ) );
ck( '20 rows fill one page', page_of( 20, array() ), array( 20, 1, 1, 20, 1, 20 ) );
ck( '21 rows: the first page holds 20', page_of( 21, array() ), array( 20, 1, 2, 21, 1, 20 ) );
ck( '21 rows: the second page holds the last one', page_of( 21, array( 'wpcpm_students_page' => '2' ) ), array( 1, 2, 2, 21, 21, 21 ) );
ck( 'a page past the end is the last page', page_of( 21, array( 'wpcpm_students_page' => '9' ) ), array( 1, 2, 2, 21, 21, 21 ) );
ck( 'a page far past the end is the last page', page_of( 21, array( 'wpcpm_students_page' => '99999999999999999999' ) ), array( 1, 2, 2, 21, 21, 21 ) );
ck( '120 rows at 20: page 3 is rows 41 to 60', page_of( 120, array( 'wpcpm_students_page' => '3', 'wpcpm_students_rows' => '20' ) ), array( 20, 3, 6, 120, 41, 60 ) );
ck( '120 rows at 100: page 2 is rows 101 to 120', page_of( 120, array( 'wpcpm_students_page' => '2', 'wpcpm_students_rows' => '100' ) ), array( 20, 2, 2, 120, 101, 120 ) );
$state = WPCPM_List_State::read( 'wpcpm_students', $sorts, 'student', 'asc', array( 'wpcpm_students_page' => '2', 'wpcpm_students_rows' => '20' ) );
ck( 'the page holds the right rows, as a list', WPCPM_List_State::slice( range( 1, 45 ), $state )['rows'], range( 21, 40 ) );

// ------------------------------------------------------------------ the heading's direction
echo "--- the heading's direction\n";
ck( 'the sorted column, ascending now: a press asks for descending', WPCPM_List_State::heading_dir( $open, 'student' ), 'desc' );
ck( 'another column: a press asks for ascending', WPCPM_List_State::heading_dir( $open, 'hours' ), 'asc' );
ck( 'the sorted column, descending now: a press asks for ascending', WPCPM_List_State::heading_dir( $asked, 'hours' ), 'asc' );

// ------------------------------------------------------------------ the address
echo "--- the address\n";
$base  = 'https://example.org/administrator-dashboard/?wpcpm_view=mentors';
$words = array(
	'wpcpm_mentors_find'    => 'R&D + C#',
	'wpcpm_mentors_country' => 'Trinidad & Tobago',
	'wpcpm_mentors_show'    => '',
	'wpcpm_mentors_lang'    => "\u{0141}\u{00F3}d\u{017A} = 100%",
	'wpcpm_mentors_page'    => 2,
);
$made  = method_exists( 'WPCPM_List_State', 'address' ) ? WPCPM_List_State::address( $base, $words ) : '';
parse_str( (string) parse_url( $made, PHP_URL_QUERY ), $came );
ck( 'every value comes back from the address as it went in, and an empty one is left out', $came, array( 'wpcpm_view' => 'mentors', 'wpcpm_mentors_find' => 'R&D + C#', 'wpcpm_mentors_country' => 'Trinidad & Tobago', 'wpcpm_mentors_lang' => "\u{0141}\u{00F3}d\u{017A} = 100%", 'wpcpm_mentors_page' => '2' ) );
ck( 'the address holds no space, no bare "&" of a value and no fragment', array( false === strpos( $made, ' ' ), substr_count( $made, '&' ), false === strpos( $made, '#' ) ), array( true, 4, true ) );
$more = method_exists( 'WPCPM_List_State', 'address' ) ? add_query_arg( 'wpcpm_mentors_rows', 20, $made ) : '';
parse_str( (string) parse_url( $more, PHP_URL_QUERY ), $later );
ck( 'and still does when one more argument is added after them', array( $later['wpcpm_mentors_country'] ?? null, $later['wpcpm_mentors_find'] ?? null, $later['wpcpm_mentors_rows'] ?? null ), array( 'Trinidad & Tobago', 'R&D + C#', '20' ) );
ck( 'nothing to add: the address as it was', method_exists( 'WPCPM_List_State', 'address' ) ? array( WPCPM_List_State::address( $base, array() ), WPCPM_List_State::address( $base, array( 'wpcpm_mentors_find' => '' ) ) ) : null, array( $base, $base ) );

// ------------------------------------------------------------------ a page opened from the list
echo "--- a page opened from the list\n";
$asked = array( 'wpcpm_view' => 'mentors', 'wpcpm_mentor' => 'KEY', 'wpcpm_mentors_find' => ' R&D <b>x</b> ', 'wpcpm_mentors_page' => '2', 'wpcpm_mentors_show' => '', 'wpcpm_mentors_language' => array( 'x' ), 'wpcpm_mentorsx_find' => 'no', 'wpcpm_students_find' => 'no' );
$kept  = method_exists( 'WPCPM_List_State', 'carried' ) ? WPCPM_List_State::carried( 'wpcpm_mentors', $asked ) : null;
ck( 'the list\'s own choices and nothing else, each cleaned; a list and an empty one are left out', $kept, array( 'wpcpm_mentors_find' => 'R&D x', 'wpcpm_mentors_page' => '2' ) );
$_GET = array( 'wpcpm_mentors_sort' => 'since' );
ck( 'with none handed over the request\'s own are read', method_exists( 'WPCPM_List_State', 'carried' ) ? WPCPM_List_State::carried( 'wpcpm_mentors' ) : null, array( 'wpcpm_mentors_sort' => 'since' ) );
$_GET = array();
$GLOBALS['referer'] = $made . '&wpcpm_mentor=KEY';
ck( 'after a press the choices come from the page it was made on, by name', method_exists( 'WPCPM_List_State', 'pressed_on' ) ? WPCPM_List_State::carried( 'wpcpm_mentors', WPCPM_List_State::pressed_on() ) : null, array( 'wpcpm_mentors_find' => 'R&D + C#', 'wpcpm_mentors_country' => 'Trinidad & Tobago', 'wpcpm_mentors_lang' => "\u{0141}\u{00F3}d\u{017A} = 100%", 'wpcpm_mentors_page' => '2' ) );
$GLOBALS['referer'] = false;
ck( 'and a browser that names no page brings none', method_exists( 'WPCPM_List_State', 'pressed_on' ) ? WPCPM_List_State::pressed_on() : null, array() );

// ------------------------------------------------------------------ the links that select rows
echo "--- the links that select rows\n";
$links = static function ( array $counts ) use ( $base ) { return method_exists( 'WPCPM_List_State', 'pick_links' ) ? WPCPM_List_State::pick_links( $base, 'x_all', 'x-bar', $counts ) : array(); };
$one   = $links( array( 'page' => 12, 'on' => 0, 'rest' => 0, 'whole' => 12, 'pages' => 1 ) );
ck( 'one page: its rows, and no second link', array( $one['all_label'] ?? null, $one['all'] ?? null, $one['every'] ?? null, $one['none'] ?? null, $one['total'] ?? null ), array( 'Select all 12 on this page', $base . '&x_all=1#x-bar', '', $base . '#x-bar', 12 ) );
$two = $links( array( 'page' => 50, 'on' => 0, 'rest' => 0, 'whole' => 1234, 'pages' => 25 ) );
ck( 'more pages: the rows of every one of them too', array( $two['all_label'] ?? null, $two['every_label'] ?? null, $two['every'] ?? null ), array( 'Select all 50 on this page', 'Select all 1,234 on all 25 pages', $base . '&x_all=every#x-bar' ) );
$whole = $links( array( 'page' => 50, 'on' => 50, 'rest' => 1184, 'whole' => 1234, 'pages' => 25 ) );
ck( 'everything selected: nothing more to select, and the page\'s link says that the other pages\' rows are left out', array( $whole['all_label'] ?? null, $whole['every'] ?? null, $whole['on'] ?? null, $whole['rest'] ?? null ), array( 'Select only the 50 on this page', '', 50, 1184 ) );
$part = $links( array( 'page' => 50, 'on' => 49, 'rest' => 1184, 'whole' => 1234, 'pages' => 25 ) );
ck( 'all but one: the rest of them can be selected again', $part['every'] ?? null, $base . '&x_all=every#x-bar' );
$here = $links( array( 'page' => 1, 'on' => 0, 'rest' => 0, 'whole' => 1, 'pages' => 2 ) );
ck( 'every row that can be selected is on this page: one link is enough', array( $here['all_label'] ?? null, $here['every'] ?? null ), array( 'Select all 1 on this page', '' ) );
$bare = $links( array( 'page' => 0, 'on' => 0, 'rest' => 0, 'whole' => 7, 'pages' => 2 ) );
ck( 'a page with no row to select has no link for its own, and the one for every page', array( $bare['all_label'] ?? null, $bare['every_label'] ?? null ), array( '', 'Select all 7 on all 2 pages' ) );

// ------------------------------------------------------------------ uninstall
echo "--- uninstall\n";
$uninstall = (string) file_get_contents( __DIR__ . '/../uninstall.php' );
ck( 'deleting the plugin deletes each person\'s kept rows a page', substr_count( $uninstall, "delete_metadata( 'user', 0, WPCPM_List_State::META, '', true );" ), 1 );

echo "\n" . ( $fail ? "$fail of $checks checks failed" : "all $checks checks passed" ) . "\n";
exit( $fail ? 1 : 0 );
