<?php
/**
 * Checks for the stats page's sections drawn on the server (inc/stats.php), run with
 * `php bin/test-stats.php` on the WordPress of bin/stubs/hub-wp.php.
 *
 * Each section must be the markup the WPCredits-Tracker's script prints for the same figures: the
 * fixtures bin/fixtures/stats-<section>.html hold what it printed for bin/fixtures/stats-tracker-input.json,
 * and `$stats` below is that input in the shape of the plugin's answer. Every school, city and quote
 * in the input is made up.
 *
 * @package WPCredits_Theme
 */

// phpcs:ignoreFile -- a command-line check, not theme code.

require_once __DIR__ . '/stubs/hub-wp.php';

// Core's two text sanitizers, as far as the quotes' cleaning reaches: tags out, the ends trimmed, and
// on one line unless line breaks are kept.
if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( $text ) { return trim( strip_tags( (string) $text ) ); }
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $text ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $text ) ) ); }
}

// A script registered but not asked for, kept apart from the ones asked for, `$GLOBALS['scripts']`.
if ( ! function_exists( 'wp_register_script' ) ) {
	function wp_register_script( $handle, $src, $deps = array(), $ver = false, $args = array() ) { $GLOBALS['registered_scripts'][ $handle ] = array( $src, $deps, $ver, $args ); return true; }
}

require_once WPCREDITS_THEME_DIR . 'inc/stats.php';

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

// Same markup: entities decoded, white space between tags dropped, the donut's lengths rounded to one decimal.
function same_markup( $html ) {
	$html = html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$html = preg_replace_callback( '/stroke-dash(array|offset)="([^"]*)"/', static function ( $m ) {
		return 'stroke-dash' . $m[1] . '="' . implode( ' ', array_map( static function ( $n ) { return (string) ( round( (float) $n, 1 ) + 0 ); }, explode( ' ', $m[2] ) ) ) . '"';
	}, $html );
	return trim( preg_replace( '/>\s+</', '><', $html ) );
}

$stats = array(
	'source' => 'record', 'built' => gmmktime( 9, 0, 0, 12, 23, 2026 ),
	'scale'  => array( 'in_program' => 765, 'joined' => 1203, 'countries' => 3 ),
	'growth' => array( 'months' => array( '2026-10', '2026-11', '2026-12' ), 'joined' => array( 2, 6, 1 ), 'graduated' => array( 0, 1, 0 ), 'cumulative' => array( 2, 8, 9 ) ),
	'map'    => array( 'markers' => array( array( 'city' => 'Madrid', 'country' => 'Spain', 'lat' => 40.4168, 'lng' => -3.7038, 'institutions' => array( 'Example University', 'Sample College' ) ) ), 'skipped' => array( 'Nowhere, Japan' ) ),
	'field_of_study' => array(
		array( 'name' => 'Technology & Engineering', 'in_program' => 9, 'graduated' => 2 ),
		array( 'name' => 'Unspecified', 'in_program' => 8, 'graduated' => 1 ),
		array( 'name' => 'Arts <b>& Crafts</b>', 'in_program' => 6, 'graduated' => 0 ),
	),
	'produce'  => array( 'first_contributions' => 1234, 'sites' => 809, 'teams' => 3 ),
	'outcomes' => array( 'graduates' => 444, 'graduated_pct' => 78, 'impact' => 4.6, 'recommend_pct' => null, 'keep_pct' => 82, 'repeat_pct' => 53, 'repeat_total' => 30 ),
);

/* ---- the shipped quotes, with no callback on their filter ---- */

$shipped = wpcredits_stats_voices();
ck( 'the six shipped quotes', count( $shipped ), 6 );
ck( 'each with its five parts', array_values( array_unique( array_map( static function ( $row ) { return implode( ' ', array_keys( $row ) ); }, $shipped ) ) ), array( 'q who country cc lang' ) );

add_filter( 'wpcredits_stats_voices', static function () { return $GLOBALS['stats_voices']; } );
add_filter( 'wpcpm_program_stats', static function () { return $GLOBALS['stats_answer']; } );

/* ---- the sections ---- */

ck( 'the nine sections, in page order', WPCREDITS_STATS_SECTIONS, array( 'updated', 'scale', 'growth', 'map', 'field-of-study', 'outcomes', 'produce', 'skills', 'voices' ) );

/** The words of a piece of markup, a space where a tag was. */
function wp_strip_all_tags_of( $html ) {
	return html_entity_decode( preg_replace( '/<[^>]+>/', ' ', $html ), ENT_QUOTES );
}

$GLOBALS['stats_voices'] = json_decode( file_get_contents( __DIR__ . '/fixtures/stats-tracker-input.json' ), true )['voices'];
foreach ( array( 'scale', 'growth', 'map', 'field-of-study', 'skills', 'produce', 'outcomes', 'voices' ) as $key ) {
	ck( $key . ': what the tracker prints for the same figures', same_markup( wpcredits_stats_section_html( $key, $stats ) ), same_markup( file_get_contents( __DIR__ . '/fixtures/stats-' . $key . '.html' ) ) );
}
ck( 'updated: the day the figures were counted', wpcredits_stats_section_html( 'updated', $stats ), '<p class="wpc-stats-updated">Figures last updated on <time datetime="2026-12-23">December 23, 2026</time>.</p>' );
ck( 'a key that is no section', wpcredits_stats_section_html( 'hours', $stats ), '' );

// Review focus 4: text from a form is escaped.
// The ring's total is itself a <b>, so the check looks for the tag as the name has it.
ck( 'a field of study is text, not markup', strpos( wpcredits_stats_section_html( 'field-of-study', $stats ), 'Arts <b>' ), false );

$shuffled                   = $stats;
$shuffled['field_of_study'] = array_reverse( $stats['field_of_study'] );
ck( 'the fields of study are drawn largest first', wpcredits_stats_section_html( 'field-of-study', $shuffled ), wpcredits_stats_section_html( 'field-of-study', $stats ) );

// The number of a field's students, where the answer holds it: more than the two parts when some have left, fewer
// when a graduate is on a new track. The largest is then the one with the most students.
$counted = array( array( 'name' => 'Made-up Field A', 'students' => 6, 'in_program' => 5, 'graduated' => 2 ), array( 'name' => 'Made-up Field B', 'students' => 14, 'in_program' => 3, 'graduated' => 1 ) );
$drawn   = preg_replace( '/\s+/', ' ', wp_strip_all_tags_of( wpcredits_stats_section_html( 'field-of-study', array( 'field_of_study' => $counted ) + $stats ) ) );
ck( 'the ring counts a field\'s students, and its share is of them all', array( strpos( $drawn, '20 Students' ) !== false, strpos( $drawn, 'Made-up Field B 14 (70%) (1 graduated)' ) !== false, strpos( $drawn, 'Made-up Field A 6 (30%) (2 graduated)' ) !== false, strpos( $drawn, 'Field B' ) < strpos( $drawn, 'Field A' ) ), array( true, true, true, true ) );

// A tie is broken by the name: PHP 7.4's sort does not keep the order the rows came in.
$tied   = array( array( 'name' => 'Made-up Field B', 'in_program' => 2, 'graduated' => 1 ), array( 'name' => 'Made-up Field A', 'in_program' => 3, 'graduated' => 0 ) );
$orders = array();
foreach ( array( $tied, array_reverse( $tied ) ) as $rows ) {
	preg_match_all( '/<span class="fos-name">([^<]*)</', wpcredits_stats_section_html( 'field-of-study', array( 'field_of_study' => $rows ) + $stats ), $names );
	$orders[] = $names[1];
}
ck( 'two fields of one size come out by name, whichever came first', $orders, array( array( 'Made-up Field A', 'Made-up Field B' ), array( 'Made-up Field A', 'Made-up Field B' ) ) );

// Before PHP 8.0 a float turned into a string follows LC_NUMERIC. From PHP 8.0 on it never does, so this
// check can only fail on PHP 7.4.
$numeric = setlocale( LC_NUMERIC, '0' );
$pointed = array( wpcredits_stats_section_html( 'field-of-study', $stats ), wpcredits_stats_section_html( 'outcomes', $stats ) );
// A C library with no locale data takes any locale's name and keeps the point: that machine has no such locale either.
if ( false === setlocale( LC_NUMERIC, 'de_DE.UTF-8', 'pl_PL.UTF-8', 'fr_FR.UTF-8', 'de_DE', 'pl_PL', 'fr_FR' ) || ',' !== localeconv()['decimal_point'] ) {
	setlocale( LC_NUMERIC, $numeric );
	echo "skip the donut and the rating under a decimal comma: this machine has no such locale\n";
} else {
	$comma = array( localeconv()['decimal_point'], wpcredits_stats_section_html( 'field-of-study', $stats ), wpcredits_stats_section_html( 'outcomes', $stats ) );
	setlocale( LC_NUMERIC, $numeric );
	ck( 'under a decimal comma the donut and the rating are written as they are without one', $comma, array_merge( array( ',' ), $pointed ) );
	ck( 'with a point in each', array( preg_match( '/stroke-dasharray="\d+\.\d+ \d+\.\d+"/', $comma[1] ), preg_match( '/stroke-dashoffset="-\d+\.\d+"/', $comma[1] ), substr_count( $comma[2], '<div class="num">4.6<span' ) ), array( 1, 1, 1 ) );
}

// The line under the share of schools that came back.
$schools = array();
foreach ( array( 1, 30 ) as $count ) {
	$counted                             = $stats;
	$counted['outcomes']['repeat_total'] = $count;
	preg_match( '/<div class="act-sub">([^<]*)</', wpcredits_stats_section_html( 'outcomes', $counted ), $line );
	$schools[] = $line[1];
}
ck( 'one school is a school, thirty are schools', $schools, array( 'of the 1 school with us long enough to return', 'of the 30 schools with us long enough to return' ) );

// Review focus 1 and 3: nothing published, nobody in the record.
$bare = array( 'scale' => array( 'in_program' => 0, 'joined' => 0, 'countries' => 0 ), 'growth' => array( 'months' => array(), 'joined' => array(), 'graduated' => array(), 'cumulative' => array() ), 'map' => array( 'markers' => array(), 'skipped' => array() ), 'field_of_study' => array(), 'produce' => array( 'first_contributions' => 0, 'sites' => 0, 'teams' => 0 ), 'outcomes' => array( 'graduates' => 0, 'graduated_pct' => null, 'impact' => null, 'recommend_pct' => null, 'keep_pct' => null, 'repeat_pct' => null, 'repeat_total' => 0 ) ) + $stats;
ck( 'nothing published: five cards read "-"', substr_count( wpcredits_stats_section_html( 'outcomes', $bare ), '<div class="num">-</div>' ), 5 );
ck( 'nobody yet: the donut draws no ring and divides nothing', substr_count( wpcredits_stats_section_html( 'field-of-study', $bare ), '<circle' ), 0 );

/* ---- the quotes' cleaning ---- */

$GLOBALS['stats_voices'] = array(
	'not a row',
	array( 'q' => '  ', 'who' => 'Nobody' ),
	array( 'q' => ' <b>Made up.</b> ', 'who' => 'A student', 'country' => 7, 'cc' => 'es', 'lang' => 'ES' ),
	array( 'q' => 'Also made up.', 'cc' => 'ESP', 'lang' => 'not a tag' ),
);
ck(
	'a row without a quote is dropped, a code or tag that is none is emptied',
	wpcredits_stats_voices(),
	array(
		array( 'q' => 'Made up.', 'who' => 'A student', 'country' => '', 'cc' => 'ES', 'lang' => 'es' ),
		array( 'q' => 'Also made up.', 'who' => '', 'country' => '', 'cc' => '', 'lang' => '' ),
	)
);
$GLOBALS['stats_voices'] = array_fill( 0, 13, array( 'q' => 'Made up.' ) );
ck( 'at most twelve quotes', count( wpcredits_stats_voices() ), 12 );
$GLOBALS['stats_voices'] = 'none';
ck( 'no quotes: no section', wpcredits_stats_section_html( 'voices', $stats ), '' );

// The cleaning takes tags out, so the quote is handed straight to what prints it: each field is escaped there too.
$quote = wpcredits_stats_voices_html( array( array( 'q' => 'Made <i>up</i> & "so"', 'who' => 'A <b>student</b>', 'country' => 'No<u>where</u>', 'cc' => 'ES', 'lang' => 'es"><s>' ) ) );
foreach ( array(
	'the quote'       => array( '<i>', '“Made &lt;i&gt;up&lt;/i&gt; &amp; &quot;so&quot;”' ),
	'who said it'     => array( '<b>', '<span>A &lt;b&gt;student&lt;/b&gt;</span>' ),
	'the country'     => array( '<u>', 'No&lt;u&gt;where&lt;/u&gt;</span>' ),
	'the language'    => array( '<s>', ' lang="es&quot;&gt;&lt;s&gt;"' ),
) as $label => $forms ) {
	ck( 'a quote is text, not markup: ' . $label, array( strpos( $quote, $forms[0] ), substr_count( $quote, $forms[1] ) ), array( false, 1 ) );
}

/* ---- the plugin's answer ---- */

// Review focus 2: what the plugin hands over is checked.
foreach ( array( 'no plugin' => null, 'the copies' => array( 'source' => 'copies' ), 'the record not read' => array( 'source' => 'unavailable' ), 'not the contract' => array( 'source' => 'record', 'scale' => 'many' ), 'a negative count' => array( 'scale' => array( 'in_program' => -1, 'joined' => 0, 'countries' => 0 ) ) + $stats ) as $label => $handed ) {
	$GLOBALS['stats_answer'] = $handed;
	ck( 'no answer to draw: ' . $label, wpcredits_program_stats(), array() );
}

// One thing wrong at a time: the part, the key in it, the value it is given.
foreach ( array(
	'a count that is a string'       => array( 'produce', 'sites', '809' ),
	'growth lists of two lengths'    => array( 'growth', 'joined', array( 2, 6 ) ),
	'a month that is no string'      => array( 'growth', 'months', array( 1, 2, 3 ) ),
	'a share above 100'              => array( 'outcomes', 'keep_pct', 101 ),
	'a share that is no whole number' => array( 'outcomes', 'graduated_pct', 77.5 ),
	'an impact above 5'              => array( 'outcomes', 'impact', 5.1 ),
	'a marker with no place'         => array( 'map', 'markers', array( array( 'city' => 'Madrid' ) ) ),
	'a marker whose latitude is not a number' => array( 'map', 'markers', array( array( 'lat' => NAN ) + $stats['map']['markers'][0] ) ),
	'a marker whose longitude is infinite'    => array( 'map', 'markers', array( array( 'lng' => INF ) + $stats['map']['markers'][0] ) ),
	'a skipped place that is no text' => array( 'map', 'skipped', array( 1 ) ),
	'a field of study with no name'  => array( 'field_of_study', 0, array( 'in_program' => 1, 'graduated' => 0 ) ),
) as $label => $wrong ) {
	$handed                             = $stats;
	$handed[ $wrong[0] ][ $wrong[1] ] = $wrong[2];
	$GLOBALS['stats_answer']            = $handed;
	ck( 'no answer to draw: ' . $label, wpcredits_program_stats(), array() );
}

foreach ( array( 'built', 'map', 'outcomes' ) as $part ) {
	$GLOBALS['stats_answer'] = array_diff_key( $stats, array( $part => true ) );
	ck( 'no answer to draw: no ' . $part, wpcredits_program_stats(), array() );
}

// Every list is a list, keys 0 up in order: a script reads them as JSON arrays. Then a part or a row that
// is not an array. Each is a part and the value the whole part is given.
$marker = $stats['map']['markers'][0];
$field  = $stats['field_of_study'][0];
$lists  = array();
foreach ( array( 'months', 'joined', 'graduated', 'cumulative' ) as $key ) {
	$lists[ 'growth ' . $key . ' with a string key' ] = array( 'growth', array( $key => array( 'a' => $stats['growth'][ $key ][0], 'b' => $stats['growth'][ $key ][1], 'c' => $stats['growth'][ $key ][2] ) ) + $stats['growth'] );
}
$lists += array(
	'markers with a string key'         => array( 'map', array( 'markers' => array( 'a' => $marker ) ) + $stats['map'] ),
	'institutions with a string key'    => array( 'map', array( 'markers' => array( array( 'institutions' => array( 'a' => 'Example University' ) ) + $marker ) ) + $stats['map'] ),
	'skipped places with a string key'  => array( 'map', array( 'skipped' => array( 'a' => 'Nowhere, Japan' ) ) + $stats['map'] ),
	'a field of study with no usable number of students' => array( 'field_of_study', array( array( 'students' => 'many' ) + $field ) ),
	'fields of study with a string key' => array( 'field_of_study', array( 'a' => $field ) ),
	'fields of study with a gap'        => array( 'field_of_study', array( 1 => $field ) ),
);
$shapes = array();
foreach ( array( 'an object' => new stdClass(), 'a string' => 'many', 'a number' => 7, 'null' => null ) as $shape => $value ) {
	foreach ( array( 'scale', 'growth', 'map', 'field_of_study', 'produce', 'outcomes' ) as $part ) {
		$shapes[ $part . ' is ' . $shape ] = array( $part, $value );
	}
	$shapes[ 'a marker that is ' . $shape ]         = array( 'map', array( 'markers' => array( $value ) ) + $stats['map'] );
	$shapes[ 'a field of study that is ' . $shape ] = array( 'field_of_study', array( $value ) );
}
foreach ( $lists + $shapes as $label => $wrong ) {
	$GLOBALS['stats_answer'] = array( $wrong[0] => $wrong[1] ) + $stats;
	ck( 'no answer to draw: ' . $label, wpcredits_program_stats(), array() );
}

$GLOBALS['stats_answer'] = $stats;
ck( 'the contract is taken as it is', wpcredits_program_stats(), $stats );
$GLOBALS['stats_answer'] = $bare;
ck( 'nobody in the record is still an answer', wpcredits_program_stats(), $bare );

// Why no figures are drawn: an Administrator's line, and nobody else's.
$refused                       = $stats;
$refused['outcomes']['impact'] = 6.3;
$unread_line                   = 'Program figures are not drawn: the WPCredits Program Manager could not read the record just now.';
$refused_line                  = 'Program figures are not drawn: the WPCredits Program Manager answered figures this theme cannot read.';
foreach ( array(
	'nobody answers'       => array( null, '' ),
	'the copies'           => array( array( 'source' => 'copies' ), '' ),
	'the record not read'  => array( array( 'source' => 'unavailable' ), $unread_line ),
	'an answer refused'    => array( $refused, $refused_line ),
	'an answer drawn'      => array( $stats, '' ),
	'an answer of no kind' => array( 'many', '' ),
) as $label => $told ) {
	ck( 'why no figures, for an Administrator and a visitor: ' . $label, array( wpcredits_stats_why_not_drawn( $told[0], true ), wpcredits_stats_why_not_drawn( $told[0], false ) ), array( $told[1], '' ) );
}

/* ---- the block ---- */

function render( array $attributes ) { return wpcredits_test_block( 'wpcredits/stats-section', $attributes ); }

$GLOBALS['stats_answer'] = $stats;
ck( 'a section: the block wrapper with its section class, then the stats scope', preg_match( '/^<div class="[^"]*\bwpc-stats-block wpc-stats-block--produce\b[^"]*"><div class="wpc-stats wpc-stats--section" data-section="produce">.*<\/div><\/div>$/s', render( array( 'section' => 'produce' ) ) ), 1 );
ck( 'the section inside is what wpcredits_stats_section_html() answers', substr_count( render( array( 'section' => 'produce' ) ), 'data-section="produce">' . wpcredits_stats_section_html( 'produce', $stats ) . '</div></div>' ), 1 );
ck( 'the updated line in its wrapper', preg_match( '/^<div class="[^"]*\bwpc-stats-block--updated\b[^"]*"><p class="wpc-stats-updated">.*<\/p><\/div>$/s', render( array( 'section' => 'updated' ) ) ), 1 );
ck( 'no section given: the scale', substr_count( render( array() ), 'data-section="scale"' ), 1 );
ck( 'a section the block does not know prints nothing', render( array( 'section' => 'hours' ) ), '' );
ck( 'handed a section that is no string, as only this suite\'s stub does (WordPress swaps a wrongly typed attribute for the default before render.php runs), it prints nothing', render( array( 'section' => array( 'scale' ) ) ), '' );
$GLOBALS['stats_answer'] = array( 'source' => 'copies' );
ck( 'while the site runs on the copies, nothing is printed', render( array( 'section' => 'scale' ) ), '' );
$GLOBALS['stats_answer'] = null;
ck( 'with no plugin, nothing is printed', render( array( 'section' => 'updated' ) ), '' );

// The line that says why no figures are drawn, once a page.
$GLOBALS['stats_answer'] = array( 'source' => 'unavailable' );
$GLOBALS['enqueued']     = array();
$GLOBALS['scripts']      = array();
ck( 'the record not read: a visitor sees nothing, and nothing is asked for', array( render( array( 'section' => 'map' ) ), $GLOBALS['enqueued'], $GLOBALS['scripts'] ), array( '', array(), array() ) );
$GLOBALS['caps'] = array( 'manage_options' );
foreach ( array( 'copies' => array( 'source' => 'copies' ), 'no plugin' => null ) as $label => $handed ) {
	$GLOBALS['stats_answer'] = $handed;
	ck( $label . ': an Administrator sees nothing either', render( array( 'section' => 'map' ) ), '' );
}
$GLOBALS['stats_answer'] = $stats;
ck( 'figures drawn: no such line', strpos( render( array( 'section' => 'scale' ) ), 'wpc-stats-skipped' ), false );
$GLOBALS['stats_answer'] = $refused;
$GLOBALS['enqueued']     = array();
$GLOBALS['scripts']      = array();
$GLOBALS['marked']       = true;
$first                   = render( array( 'section' => 'map' ) );
$asked                   = array( $GLOBALS['enqueued'], $GLOBALS['scripts'] );
$second                  = render( array( 'section' => 'scale' ) );
$GLOBALS['marked']       = false;
ck( 'an answer refused: an Administrator is told in the first block\'s wrapper, in a translatable line', preg_match( '/^<div class="[^"]*\bwpc-stats-block wpc-stats-block--map\b[^"]*"><p class="wpc-stats-skipped">\[' . preg_quote( $refused_line, '/' ) . '\]<\/p><\/div>$/', $first ), 1 );
ck( 'with the stats sheet and no script', $asked, array( array( 'wpcredits-stats' ), array() ) );
ck( 'and not again in the next block', $second, '' );
$GLOBALS['caps'] = array();

// The quotes gone: the figures are there, and the voices block has nothing to print.
$GLOBALS['stats_answer'] = $stats;
$GLOBALS['enqueued']     = array();
$GLOBALS['scripts']      = array();
ck( 'no quotes: no wrapper, and nothing is asked for', array( render( array( 'section' => 'voices' ) ), $GLOBALS['enqueued'], $GLOBALS['scripts'] ), array( '', array(), array() ) );

// The map's line for an Administrator.
$GLOBALS['stats_answer'] = $stats;
$GLOBALS['caps']         = array();
ck( 'a visitor is not told which cities are missing', strpos( render( array( 'section' => 'map' ) ), 'Nowhere' ), false );
$GLOBALS['caps'] = array( 'manage_options' );
ck( 'an Administrator is', substr_count( render( array( 'section' => 'map' ) ), '<p class="wpc-stats-skipped">Not on the map yet: Nowhere, Japan.</p></div></div>' ), 1 );
ck( 'the line is the map\'s alone', strpos( render( array( 'section' => 'scale' ) ), 'Nowhere' ), false );
$GLOBALS['marked'] = true;
ck( 'the line is translatable', substr_count( render( array( 'section' => 'map' ) ), '<p class="wpc-stats-skipped">[Not on the map yet: Nowhere, Japan.]</p>' ), 1 );
$GLOBALS['marked']                  = false;
$skipping                           = $stats;
$skipping['map']['skipped']         = array( 'Nowhere, Japan', 'Made <up> & Co, Spain' );
$GLOBALS['stats_answer']            = $skipping;
ck( 'several places are joined by "; ", each escaped', substr_count( render( array( 'section' => 'map' ) ), '<p class="wpc-stats-skipped">Not on the map yet: Nowhere, Japan; Made &lt;up&gt; &amp; Co, Spain.</p></div></div>' ), 1 );
$skipping['map']['skipped'] = array();
$GLOBALS['stats_answer']    = $skipping;
ck( 'nothing skipped: no line', strpos( render( array( 'section' => 'map' ) ), 'wpc-stats-skipped' ), false );
$GLOBALS['caps'] = array();

/* ---- the chart's and the map's data and scripts ---- */

// The raw value of an attribute of the first element that has it, or null.
function attr( $html, $name ) {
	return preg_match( '/<[^>]*\s' . preg_quote( $name, '/' ) . '="([^"]*)"/', $html, $found ) ? $found[1] : null;
}

$GLOBALS['stats_answer'] = $stats;
ck( 'growth: its own series and nothing else', json_decode( html_entity_decode( (string) attr( render( array( 'section' => 'growth' ) ), 'data-growth' ) ), true ), $stats['growth'] );
ck( 'map: its own markers and nothing else', json_decode( html_entity_decode( (string) attr( render( array( 'section' => 'map' ) ), 'data-markers' ) ), true ), $stats['map']['markers'] );
$more                                  = $stats;
$more['growth']['later']               = array( 'not for the page' );
$more['map']['markers'][0]['later']    = 'not for the page';
$GLOBALS['stats_answer']               = $more;
ck( 'a key the plugin adds later is not printed', array( strpos( render( array( 'section' => 'growth' ) ), 'later' ), strpos( render( array( 'section' => 'map' ) ), 'later' ) ), array( false, false ) );
$GLOBALS['stats_answer'] = $stats;
ck( 'each on the stats scope, and on no other section', array( preg_match( '/<div class="wpc-stats wpc-stats--section" data-section="growth" data-growth="/', render( array( 'section' => 'growth' ) ) ), preg_match( '/<div class="wpc-stats wpc-stats--section" data-section="map" data-markers="/', render( array( 'section' => 'map' ) ) ), preg_match( '/data-(growth|markers)=/', render( array( 'section' => 'scale' ) ) ) ), array( 1, 1, 0 ) );
// WordPress's esc_attr() leaves an entity a name already spells, which the browser would then decode
// inside the JSON: no "&" of a name may reach the attribute as one.
$spelled = $stats;
$spelled['map']['markers'][0]['institutions'] = array( 'The &quot;Sample&quot; School' );
$GLOBALS['stats_answer'] = $spelled;
$raw = (string) attr( render( array( 'section' => 'map' ) ), 'data-markers' );
ck( 'a name that spells an entity stays as it is written', array( strpos( $raw, '&amp;' ), json_decode( html_entity_decode( $raw ), true ) ), array( false, $spelled['map']['markers'] ) );
$GLOBALS['stats_answer'] = $bare;
ck( 'no months: no data attribute', strpos( render( array( 'section' => 'growth' ) ), 'data-growth' ), false );
$GLOBALS['stats_answer'] = $stats;
foreach ( array( 'growth' => array( 'wpcredits-stats' ), 'map' => array( 'wpcredits-stats' ), 'scale' => array() ) as $section => $wanted ) {
	$GLOBALS['scripts'] = array();
	render( array( 'section' => $section ) );
	ck( $section . ': the scripts it asks for', array_keys( $GLOBALS['scripts'] ), $wanted );
}
$GLOBALS['enqueued'] = array();
render( array( 'section' => 'map' ) );
ck( 'map: Leaflet\'s sheet with the page\'s own', $GLOBALS['enqueued'], array( 'wpcredits-stats-leaflet', 'wpcredits-stats' ) );

/* ---- the stylesheet ---- */

$css   = (string) file_get_contents( WPCREDITS_THEME_DIR . 'assets/css/stats.css' );
$plain = preg_replace( '#/\*.*?\*/#s', '', $css );
ck( 'no rule of the tracker\'s own scope is left', preg_match( '/\.wpct-dashboard|\.wpct-updated|wp-block-wpcredits-tracker|@font-face/', $plain ), 0 );
ck( 'the Administrator\'s line has the page\'s color and type outside a section too', preg_match( '/\.wpc-stats-skipped\s*\{\s*--wpct-brand:/', $plain ), 1 );
ck( 'no em dash or en dash', preg_match( '/[\x{2013}\x{2014}]/u', $css ), 0 );
ck( 'a section that opens a group stands off the one before it, two classes deep', preg_match_all( '/\.wpc-stats-block \+ \.wpc-stats-block--(produce|skills|outcomes|scale|voices)\b/', $plain ), 5 );

// Every class the sheet dresses is one the theme prints. A section's own class is put together when the
// block is drawn, so it passes when its stem and its section are both in the source.
preg_match_all( '/\.(-?[_a-zA-Z][\w-]*)/', preg_replace( '/url\([^)]*\)|\d\.\d/', '', $plain ), $m );
$printed = '';
foreach ( array( 'inc/stats.php', 'blocks/stats-section/render.php', 'assets/js/stats.js' ) as $file ) {
	$printed .= is_readable( WPCREDITS_THEME_DIR . $file ) ? file_get_contents( WPCREDITS_THEME_DIR . $file ) : '';
}
$missing = array();
foreach ( array_unique( $m[1] ) as $class ) {
	$whole = (bool) preg_match( '/(?<![\w-])' . preg_quote( $class, '/' ) . '(?![\w-])/', $printed );
	$built = 0 === strpos( $class, 'wpc-stats-block--' ) && false !== strpos( $printed, 'wpc-stats-block--' ) && in_array( substr( $class, 17 ), WPCREDITS_STATS_SECTIONS, true );
	if ( 0 !== strpos( $class, 'leaflet-' ) && ! $whole && ! $built ) {
		$missing[] = $class;
	}
}
ck( 'every class the sheet dresses is printed by the theme', $missing, array() );

// The two faces it names are the ones the hub's sheet declares.
$hub = (string) file_get_contents( WPCREDITS_THEME_DIR . 'assets/css/hub.css' );
foreach ( array( 'EB Garamond', 'Inter' ) as $face ) {
	ck( $face . ' is declared by the hub\'s sheet', preg_match( '/@font-face\s*\{[^}]*font-family:\s*"?' . preg_quote( $face, '/' ) . '"?\s*;/', $hub ), 1 );
}

wpcredits_stats_register_style();
if ( function_exists( 'wpcredits_stats_register_scripts' ) ) {
	wpcredits_stats_register_scripts();
}
ck( 'the sheet is registered after the hub\'s', $GLOBALS['styles']['wpcredits-stats'][1], array( 'wpcredits-hub' ) );
ck( 'the theme\'s own file at the theme\'s version, registered on init', array( $GLOBALS['styles']['wpcredits-stats'][0], $GLOBALS['styles']['wpcredits-stats'][2], in_array( 'wpcredits_stats_register_style', array_column( $GLOBALS['hooks']['init'], 0 ), true ) ), array( get_theme_file_uri( 'assets/css/stats.css' ), WPCREDITS_VERSION, true ) );
$theme_uri = get_theme_file_uri( '' );
ck(
	'the libraries bundled, at their own versions, in the footer; the page\'s script after both of them, in the footer and deferred',
	array( $GLOBALS['registered_scripts'] ?? null, $GLOBALS['styles']['wpcredits-stats-leaflet'] ?? null ),
	array(
		array(
			'wpcredits-stats-chart'   => array( $theme_uri . 'assets/lib/chart.umd.min.js', array(), '4.4.1', true ),
			'wpcredits-stats-leaflet' => array( $theme_uri . 'assets/lib/leaflet/leaflet.js', array(), '1.9.4', true ),
			'wpcredits-stats'         => array( $theme_uri . 'assets/js/stats.js', array( 'wpcredits-stats-chart', 'wpcredits-stats-leaflet' ), WPCREDITS_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) ),
		),
		array( $theme_uri . 'assets/lib/leaflet/leaflet.css', array(), '1.9.4' ),
	)
);
ck( 'every bundled file is there, the sheet\'s images with it', count( array_filter( array( 'chart.umd.min.js', 'leaflet/leaflet.js', 'leaflet/leaflet.css', 'leaflet/images/layers.png', 'leaflet/images/layers-2x.png', 'leaflet/images/marker-icon.png', 'leaflet/images/marker-icon-2x.png', 'leaflet/images/marker-shadow.png' ), static function ( $file ) { return is_file( WPCREDITS_THEME_DIR . 'assets/lib/' . $file ); } ) ), 8 );
$copyright = (string) strstr( (string) strstr( (string) file_get_contents( WPCREDITS_THEME_DIR . 'readme.txt' ), '== Copyright ==' ), '== Changelog ==', true );
ck( 'the readme credits both, each with its version, its license and where it is', array( substr_count( $copyright, '* Chart.js 4.4.1 (MIT), in `assets/lib/chart.umd.min.js`' ), substr_count( $copyright, '* Leaflet 1.9.4 (BSD-2-Clause), in `assets/lib/leaflet/`' ) ), array( 1, 1 ) );

// Each license asks that its text and its copyright lines travel with the copies. The lines are read from the
// license itself, so the readme cannot name another holder than the license does.
$licenses = array(
	'Chart.js' => array( 'assets/lib/chart.umd.min.js.LICENSE.txt', 'The MIT License (MIT)', 'Permission is hereby granted, free of charge', 'OTHER DEALINGS IN THE SOFTWARE.' ),
	'Leaflet'  => array( 'assets/lib/leaflet/LICENSE.txt', 'BSD 2-Clause License', 'Redistribution and use in source and binary forms', 'EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.' ),
);
foreach ( $licenses as $library => $license ) {
	$text = is_readable( WPCREDITS_THEME_DIR . $license[0] ) ? (string) file_get_contents( WPCREDITS_THEME_DIR . $license[0] ) : '';
	preg_match_all( '/^Copyright \(c\) [^\r\n]+$/m', $text, $holders );
	$named = 0;
	foreach ( $holders[0] as $line ) {
		$named += (int) ( false !== strpos( $copyright, $line ) );
	}
	ck( $library . ': its license is beside it, from its first line to its last', array( 0 === strpos( $text, $license[1] ), false !== strpos( $text, $license[2] ), substr( rtrim( $text ), -strlen( $license[3] ) ) ), array( true, true, $license[3] ) );
	ck( $library . ': the readme names its license file once and every copyright line the license has', array( substr_count( $copyright, '`' . $license[0] . '`' ), count( $holders[0] ) > 0, $named ), array( 1, true, count( $holders[0] ) ) );
}
$GLOBALS['enqueued'] = array();
render( array( 'section' => 'scale' ) );
ck( 'rendering a section asks for the sheet', in_array( 'wpcredits-stats', $GLOBALS['enqueued'], true ), true );
$GLOBALS['stats_answer'] = array( 'source' => 'copies' );
$GLOBALS['enqueued']     = array();
render( array( 'section' => 'scale' ) );
ck( 'a section that prints nothing asks for no sheet', $GLOBALS['enqueued'], array() );
$GLOBALS['stats_answer'] = $stats;

$json = json_decode( file_get_contents( WPCREDITS_THEME_DIR . 'blocks/stats-section/block.json' ), true );
ck( 'block.json: the name, the attribute, the supports', array( $json['name'], $json['attributes']['section']['default'], $json['supports']['align'], $json['supports']['html'] ), array( 'wpcredits/stats-section', 'scale', array( 'wide', 'full' ), false ) );
ck( 'block.json: a margin, server-rendered, with its editor script', array( $json['supports']['spacing'], $json['render'], $json['editorScript'] ), array( array( 'margin' => true ), 'file:./render.php', 'file:./index.js' ) );
ck( 'the editor script names a variation for each section', preg_match_all( '/section:\s*\'(' . implode( '|', array_map( 'preg_quote', WPCREDITS_STATS_SECTIONS ) ) . ')\'/', (string) file_get_contents( WPCREDITS_THEME_DIR . 'blocks/stats-section/index.js' ) ), 9 );
ck( 'the theme registers the block', substr_count( file_get_contents( WPCREDITS_THEME_DIR . 'functions.php' ), "register_block_type( get_theme_file_path( 'blocks/stats-section' ) );" ), 1 );

$pot = (string) file_get_contents( WPCREDITS_THEME_DIR . 'languages/wpcredits-theme.pot' );
ck( 'the translation template carries the note for translators above the line that dates the figures', preg_match( '/^#\. translators: %s: the date the figures were counted\.\n#: inc\/stats\.php:\d+\n#, php-format\nmsgid "Figures last updated on %s\."$/m', $pot ), 1 );

echo "\n" . ( $total - $fail ) . '/' . $total . " checks passed\n";

exit( $fail ? 1 : 0 );
