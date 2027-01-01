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
// The growth chart's frame is the tracker's. Under its canvas the theme folds the chart's figures as a
// table, which the tracker never printed: the frame is compared without it, and the table has its own
// checks below.
$unfolded = static function ( $html ) { return (string) preg_replace( '#<details class="chart-figures">.*?</details>#s', '', $html ); };
foreach ( array( 'scale', 'growth', 'map', 'field-of-study', 'skills', 'produce', 'outcomes', 'voices' ) as $key ) {
	ck( $key . ': what the tracker prints for the same figures', same_markup( $unfolded( wpcredits_stats_section_html( $key, $stats ) ) ), same_markup( file_get_contents( __DIR__ . '/fixtures/stats-' . $key . '.html' ) ) );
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

/* ---- the growth chart's figures as a table ---- */

// What the chart draws is on a canvas, which says nothing to a screen reader and gives its numbers only
// to a pointer. The same lists are printed as a table under it, folded until a reader opens it.
$grown = wpcredits_stats_section_html( 'growth', $stats );
ck(
	'growth: the figures as a table: folded, in a frame of its own that the keyboard reaches and a screen reader names, a caption, a column a series, a row a month in words, with a short form for a phone that a screen reader is not read, and each count with its column\'s name',
	preg_match( '#<details.*</details>#s', $grown, $fold ) ? $fold[0] : '',
	'<details class="chart-figures"><summary>Figures as a table</summary><div class="chart-figures-scroll" role="region" aria-label="Students joining and graduating, month by month" tabindex="0"><table role="table"><caption class="screen-reader-text">Students joining and graduating, month by month</caption>'
		. '<thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">Month</th><th scope="col" role="columnheader">Joined</th><th scope="col" role="columnheader">Graduated</th><th scope="col" role="columnheader">Cumulative joined</th></tr></thead>'
		. '<tbody role="rowgroup"><tr role="row"><th scope="row" role="rowheader"><span class="chart-figures-month">October 2026</span><span class="chart-figures-month-short" aria-hidden="true">Oct 2026</span></th><td role="cell"><span class="chart-figures-label">Joined</span> 2</td><td role="cell"><span class="chart-figures-label">Graduated</span> 0</td><td role="cell"><span class="chart-figures-label">Cumulative joined</span> 2</td></tr><tr role="row"><th scope="row" role="rowheader"><span class="chart-figures-month">November 2026</span><span class="chart-figures-month-short" aria-hidden="true">Nov 2026</span></th><td role="cell"><span class="chart-figures-label">Joined</span> 6</td><td role="cell"><span class="chart-figures-label">Graduated</span> 1</td><td role="cell"><span class="chart-figures-label">Cumulative joined</span> 8</td></tr><tr role="row"><th scope="row" role="rowheader"><span class="chart-figures-month">December 2026</span><span class="chart-figures-month-short" aria-hidden="true">Dec 2026</span></th><td role="cell"><span class="chart-figures-label">Joined</span> 1</td><td role="cell"><span class="chart-figures-label">Graduated</span> 0</td><td role="cell"><span class="chart-figures-label">Cumulative joined</span> 9</td></tr></tbody></table></div></details>'
);
ck( 'it follows the canvas and closes the card', array( substr_count( $grown, '</canvas></div><details class="chart-figures">' ), substr( $grown, -16 ) ), array( 1, '</details></div>' ) );
$long = wpcredits_stats_section_html( 'growth', array( 'growth' => array( 'months' => array( '2027-01', '<b>soon</b>' ), 'joined' => array( 1234, 1 ), 'graduated' => array( 0, 0 ), 'cumulative' => array( 12345, 12346 ) ) ) + $stats );
ck( 'a thousand with its comma, and a month of another form as it is written, as text', array( substr_count( $long, '<tr role="row"><th scope="row" role="rowheader"><span class="chart-figures-month">January 2027</span><span class="chart-figures-month-short" aria-hidden="true">Jan 2027</span></th><td role="cell"><span class="chart-figures-label">Joined</span> 1,234</td><td role="cell"><span class="chart-figures-label">Graduated</span> 0</td><td role="cell"><span class="chart-figures-label">Cumulative joined</span> 12,345</td></tr>' ), substr_count( $long, '<th scope="row" role="rowheader">&lt;b&gt;soon&lt;/b&gt;</th>' ), strpos( $long, '<b>soon' ) ), array( 1, 1, false ) );
ck( 'no month yet: the frame, with no table under it', array( strpos( wpcredits_stats_section_html( 'growth', $bare ), '<details' ), substr_count( wpcredits_stats_section_html( 'growth', $bare ), '<canvas class="wpct-growth"' ) ), array( false, 1 ) );
// The two pages hand the table lists their own checks have passed (wpcredits_stats_is_growth(),
// wpcredits_mentor_impact_is_growth()). The table checks them itself too. A count that is missing would
// be printed as a 0 the chart does not draw, and a month that is no text would stop the page, so a
// table whose lists do not match is not printed at all.
$table_of = static function ( array $months, array $counts ) {
	try {
		return wpcredits_stats_figures_html( 'A caption', $months, array( array( 'Joined', $counts ) ) );
	} catch ( Throwable $thrown ) {
		return get_class( $thrown );
	}
};
ck(
	'lists that do not match print no table: a count short, a count too many, a count that is no number, a count below zero, counts under other keys, a month that is no text',
	array( $table_of( array( '2026-10', '2026-11' ), array( 4 ) ), $table_of( array( '2026-10' ), array( 4, 5 ) ), $table_of( array( '2026-10' ), array( 'many' ) ), $table_of( array( '2026-10' ), array( -1 ) ), $table_of( array( '2026-10' ), array( 2 => 4 ) ), $table_of( array( null ), array( 4 ) ), $table_of( array( '2026-10', 202611 ), array( 4, 5 ) ) ),
	array( '', '', '', '', '', '', '' )
);
ck( 'lists that match print the table, a row a month', substr_count( $table_of( array( '2026-10', '2026-11' ), array( 4, 5 ) ), '<tr role="row"><th scope="row" role="rowheader">' ), 2 );
// The series themselves are checked too, and a PHP warning counts as a fault here: a table is printed
// from whole series only. Each is a pair, a name that is text and a list of counts, and there is at
// least one. The months are a plain list, numbered from zero as the counts are, so a count can never
// be printed beside a month it does not belong to.
$table_with = static function ( array $months, array $series ) {
	set_error_handler(
		static function ( $level, $message ) {
			throw new ErrorException( $message, 0, $level );
		}
	);
	try {
		return wpcredits_stats_figures_html( 'A caption', $months, $series );
	} catch ( Throwable $thrown ) {
		return get_class( $thrown );
	} finally {
		restore_error_handler();
	}
};
ck(
	'a table with no whole series is not printed, and nothing is warned of: no series at all, a series with no counts, a series that is no pair, a series whose name is no text',
	array( $table_with( array( '2026-10' ), array() ), $table_with( array( '2026-10' ), array( array( 'Joined' ) ) ), $table_with( array( '2026-10' ), array( new stdClass() ) ), $table_with( array( '2026-10' ), array( array( 7, array( 4 ) ) ) ) ),
	array( '', '', '', '' )
);
ck( 'months that are no plain list print no table: a month under a key the counts do not have', $table_with( array( 2 => '2026-10' ), array( array( 'Joined', array( 4 ) ) ) ), '' );
ck( 'whole series and a plain list of months still print the table, with nothing warned of', substr_count( $table_with( array( '2026-10', '2026-11' ), array( array( 'Joined', array( 4, 5 ) ), array( 'Graduated', array( 0, 1 ) ) ) ), '<td role="cell"><span class="chart-figures-label">' ), 4 );
$roles = $table_with( array( '2026-10', '2026-11' ), array( array( 'Joined', array( 4, 5 ) ), array( 'Graduated', array( 0, 1 ) ) ) );
ck( 'the table says what its parts are in the markup itself, for a browser that no longer tells a screen reader that a table drawn as blocks is a table: the table, its two groups of rows, each row, each column\'s heading, each month as its row\'s heading and each count as a cell, and no part is left without its role', array( substr_count( $roles, '<table role="table">' ), substr_count( $roles, ' role="rowgroup">' ), substr_count( $roles, '<tr role="row">' ), substr_count( $roles, '<th scope="col" role="columnheader">' ), substr_count( $roles, '<th scope="row" role="rowheader">' ), substr_count( $roles, '<td role="cell">' ), preg_match_all( '#<(?:table|thead|tbody|tr|th|td)(?![^>]* role=")[^>]*>#', $roles ) ), array( 1, 2, 3, 3, 2, 4, 0 ) );
ck( 'each count carries its column\'s name as text of its own, before the count, for the block view of a frame the table does not fit in; no attribute holds it', array( substr_count( $table_with( array( '2026-10' ), array( array( 'A "b" <c> & d', array( 7 ) ) ) ), '<td role="cell"><span class="chart-figures-label">A &quot;b&quot; &lt;c&gt; &amp; d</span> 7</td>' ), substr_count( $table_with( array( '2026-10' ), array( array( 'A "b" <c> & d', array( 7 ) ) ) ), '<c>' ), substr_count( $table_with( array( '2026-10' ), array( array( 'Joined', array( 7 ) ) ) ), 'data-label' ) ), array( 1, 0, 0 ) );
$zones = array();
foreach ( array( 'Pacific/Kiritimati', 'Pacific/Pago_Pago' ) as $zone ) {
	$GLOBALS['opts']['timezone'] = $zone;
	$zones[]                     = function_exists( 'wpcredits_stats_month_name' ) ? wpcredits_stats_month_name( '2026-10' ) : 'no such function';
}
unset( $GLOBALS['opts']['timezone'] );
ck( 'a month keeps its name wherever the site keeps its clock', $zones, array( 'October 2026', 'October 2026' ) );
// A phone has no room for a long month beside three counts, so a month has a short form too. A month
// whose short form is its name (May) is written once, and so is what is no month of a chart.
$short_of = static function ( $month ) {
	return function_exists( 'wpcredits_stats_month_name' ) && 2 === ( new ReflectionFunction( 'wpcredits_stats_month_name' ) )->getNumberOfParameters() ? wpcredits_stats_month_name( $month, true ) : 'no short form';
};
ck( 'a month has a short form, and what is no month of a chart has none', array_map( $short_of, array( '2026-10', '2026-05', '2026-13', '' ) ), array( 'Oct 2026', 'May 2026', '2026-13', '' ) );
$may = wpcredits_stats_section_html( 'growth', array( 'growth' => array( 'months' => array( '2026-05' ), 'joined' => array( 3 ), 'graduated' => array( 0 ), 'cumulative' => array( 3 ) ) ) + $stats );
ck( 'a month whose short form is its name is written once', array( substr_count( $may, '<tr role="row"><th scope="row" role="rowheader">May 2026</th><td role="cell"><span class="chart-figures-label">Joined</span> 3</td>' ), substr_count( $may, 'chart-figures-month' ) ), array( 1, 0 ) );
// A year PHP's date functions would read as another one (26 as 2026), a thirteenth month and a month of
// one digit are no month of a chart: each is printed as it is written, never as a month it does not say.
ck( 'what is no month of a chart is not given a month\'s name', function_exists( 'wpcredits_stats_month_name' ) ? array_map( 'wpcredits_stats_month_name', array( '0026-10', '2026-13', '2026-1', '2026-10-01', '' ) ) : array(), array( '0026-10', '2026-13', '2026-1', '2026-10-01', '' ) );
$GLOBALS['marked'] = true;
$bracketed         = wpcredits_stats_section_html( 'growth', $stats );
$GLOBALS['marked'] = false;
ck( 'every word of the table is looked up as a translation: the summary, the frame\'s name, which is the chart\'s own caption and not the fold\'s words again, the caption, the headings, each month and its short form', array( substr_count( $bracketed, '<summary>[Figures as a table]</summary>' ), substr_count( $bracketed, ' aria-label="[Students joining and graduating, month by month]" ' ), substr_count( $bracketed, '<caption class="screen-reader-text">[Students joining and graduating, month by month]</caption>' ), substr_count( $bracketed, '<th scope="col" role="columnheader">[' ), substr_count( $bracketed, '<span class="chart-figures-month">[' ), substr_count( $bracketed, '<span class="chart-figures-month-short" aria-hidden="true">[' ), substr_count( $bracketed, '[Figures as a table]' ) ), array( 1, 1, 1, 4, 3, 3, 1 ) );
$GLOBALS['translated'] = array( 'F Y' => 'm/Y', 'M Y' => 'm/y' );
ck( 'a language writes a month its own way, in both forms', substr_count( wpcredits_stats_section_html( 'growth', $stats ), '<th scope="row" role="rowheader"><span class="chart-figures-month">10/2026</span><span class="chart-figures-month-short" aria-hidden="true">10/26</span></th>' ), 1 );
$GLOBALS['translated'] = array( 'F Y' => 'm/Y', 'M Y' => 'm/Y' );
ck( 'a language that writes both forms the same way has the month once', array( substr_count( wpcredits_stats_section_html( 'growth', $stats ), '<th scope="row" role="rowheader">10/2026</th>' ), substr_count( wpcredits_stats_section_html( 'growth', $stats ), 'chart-figures-month' ) ), array( 1, 0 ) );
$GLOBALS['translated'] = array();

$GLOBALS['stats_answer'] = $stats;
// The series' names in a tooltip and the two axes' titles are the page's words, so they travel with the
// lists: the script holds no word of its own.
$words = array( 'joined' => 'Joined', 'graduated' => 'Graduated', 'cumulative' => 'Cumulative joined', 'perMonth' => 'per month', 'runningTotal' => 'cumulative' );
ck( 'growth: its own series, the chart\'s words, and nothing else', json_decode( html_entity_decode( (string) attr( render( array( 'section' => 'growth' ) ), 'data-growth' ), ENT_QUOTES ), true ), $stats['growth'] + array( 'words' => $words ) );
$GLOBALS['translated'] = array( 'Joined' => 'Rejoint "ici" & l\'an <b>', 'Cumulative joined' => 'Total &amp; cumul', 'the title of a chart\'s axis: a count for each month' . "\4" . 'per month' => 'par mois', 'the title of a chart\'s axis: the running total' . "\4" . 'cumulative' => 'cumul' );
$spoken                = render( array( 'section' => 'growth' ) );
$GLOBALS['translated'] = array();
ck( 'the words are the page\'s language, whole whatever a translation holds, and the legend\'s own', array( json_decode( html_entity_decode( (string) attr( $spoken, 'data-growth' ), ENT_QUOTES ), true )['words'] ?? null, substr_count( $spoken, '<i class="is-joined"></i>' . esc_html( 'Rejoint "ici" & l\'an <b>' ) . '</span>' ) ), array( array( 'joined' => 'Rejoint "ici" & l\'an <b>', 'graduated' => 'Graduated', 'cumulative' => 'Total &amp; cumul', 'perMonth' => 'par mois', 'runningTotal' => 'cumul' ), 1 ) );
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
// The growth chart prints the table under it, so it also asks for the table's own script.
foreach ( array( 'growth' => array( 'wpcredits-stats', 'wpcredits-stats-figures' ), 'map' => array( 'wpcredits-stats' ), 'scale' => array() ) as $section => $wanted ) {
	$GLOBALS['scripts'] = array();
	render( array( 'section' => $section ) );
	ck( $section . ': the scripts it asks for', array_keys( $GLOBALS['scripts'] ), $wanted );
}
$GLOBALS['enqueued'] = array();
render( array( 'section' => 'map' ) );
ck( 'map: Leaflet\'s sheet with the page\'s own', $GLOBALS['enqueued'], array( 'wpcredits-stats-leaflet', 'wpcredits-stats' ) );

/* ---- the editor ---- */

// The block's preview in the editor is the server's markup, which arrives without the page's sheet:
// the sheet is an editor style, as the hub's is, and after it, since it names the hub's typefaces.
$GLOBALS['editor_styles'] = array();
if ( function_exists( 'wpcredits_stats_editor_style' ) ) {
	wpcredits_stats_editor_style();
}
$setup = array_column( $GLOBALS['hooks']['after_setup_theme'] ?? array(), 1, 0 );
ck( 'the sheet is an editor style too, added after the hub\'s (11), so the editor draws a section as the page does', array( $GLOBALS['editor_styles'], $setup['wpcredits_stats_editor_style'] ?? null ), array( array( 'assets/css/stats.css' ), 14 ) );

/* ---- the stylesheet ---- */

$css   = (string) file_get_contents( WPCREDITS_THEME_DIR . 'assets/css/stats.css' );
$plain = preg_replace( '#/\*.*?\*/#s', '', $css );
ck( 'no rule of the tracker\'s own scope is left', preg_match( '/\.wpct-dashboard|\.wpct-updated|wp-block-wpcredits-tracker|@font-face/', $plain ), 0 );
ck( 'the Administrator\'s line has the page\'s color and type outside a section too', preg_match( '/\.wpc-stats-skipped\s*\{\s*--wpct-brand:/', $plain ), 1 );
ck( 'no em dash or en dash', preg_match( '/[\x{2013}\x{2014}]/u', $css ), 0 );
// The fold-out under a chart (DESIGN.md): the theme's one focus ring, the theme's chevron for the
// browser's triangle, and nothing of its own to look at but type and a hairline.
ck(
	'the fold-out: the focus ring on its summary, the browser\'s triangle hidden, a chevron that turns over when open',
	array(
		preg_match( '/\.wpc-stats \.chart-figures > summary:focus-visible\s*\{\s*outline: 2px solid var\( --wpct-brand \);\s*outline-offset: 2px;\s*\}/', $plain ),
		preg_match( '/\.wpc-stats \.chart-figures > summary::-webkit-details-marker\s*\{\s*display: none;\s*\}/', $plain ),
		preg_match( '/\.wpc-stats \.chart-figures\[open\] > summary::after\s*\{\s*transform: rotate\( 180deg \);\s*\}/', $plain ),
	),
	array( 1, 1, 1 )
);
// The fold-out is a row of the card, and the site has one way to draw a row that opens: a question of
// the FAQ page (faq.css). A rule's declarations, by its selector; what a rule says of some properties.
$faq  = (string) preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( WPCREDITS_THEME_DIR . 'assets/css/faq.css' ) );
$rule = static function ( $sheet, $selector ) {
	return preg_match( '/(?:^|\})\s*' . preg_quote( $selector, '/' ) . '\s*\{([^{}]*)\}/', $sheet, $found ) ? $found[1] : '';
};
$says = static function ( $body, array $properties ) {
	$said_of = array();
	foreach ( $properties as $property ) {
		$said_of[ $property ] = preg_match( '/(?:^|;)\s*' . preg_quote( $property, '/' ) . ':\s*([^;]+);/', $body, $found ) ? trim( $found[1] ) : null;
	}
	return $said_of;
};
$row_of  = array( 'align-items', 'cursor', 'display', 'gap', 'justify-content', 'list-style', 'min-block-size', 'padding-block' );
$mark_of = array( 'background-color', 'block-size', 'content', 'flex', 'inline-size', 'mask', '-webkit-mask' );
ck(
	'the fold-out is a row the width of the card, at least 48px tall, its words at the start and its chevron at the end',
	$says( $rule( $plain, '.wpc-stats .chart-figures > summary' ), array( 'display', 'justify-content', 'min-block-size', 'padding-block' ) ),
	array( 'display' => 'flex', 'justify-content' => 'space-between', 'min-block-size' => '48px', 'padding-block' => '12px' )
);
ck(
	'the row and its chevron are laid out, sized and spaced as a question of the FAQ page is: one row that opens, site-wide',
	array( $says( $rule( $plain, '.wpc-stats .chart-figures > summary' ), $row_of ), $says( $rule( $plain, '.wpc-stats .chart-figures > summary::after' ), $mark_of ) ),
	array( $says( $rule( $faq, '.wpc-faq__list > .wp-block-details > summary' ), $row_of ), $says( $rule( $faq, '.wpc-faq__list > .wp-block-details > summary::after' ), $mark_of ) )
);
ck(
	'a hairline the width of the card stands over the row, 16px under the chart, and the row closes the card: half of its own padding is the card\'s',
	$says( $rule( $plain, '.wpc-stats .chart-figures' ), array( 'border-block-start', 'margin-block' ) ),
	array( 'border-block-start' => '1px solid var( --wpct-line )', 'margin-block' => '16px -12px' )
);
ck(
	'the row\'s words are ink at a control\'s size, and take the brand color under a pointer, as a question does',
	array( $says( $rule( $plain, '.wpc-stats .chart-figures > summary' ), array( 'color', 'font-size', 'font-weight' ) ), $says( $rule( $plain, '.wpc-stats .chart-figures > summary:hover' ), array( 'color' ) ) ),
	array( array( 'color' => 'var( --wpct-ink )', 'font-size' => '14px', 'font-weight' => '600' ), array( 'color' => 'var( --wpct-brand )' ) )
);
ck(
	'open, the table follows the row at once in a frame of its own, which ends 24px over the card\'s edge with the last row\'s 8px',
	$says( $rule( $plain, '.wpc-stats .chart-figures-scroll' ), array( 'margin-block-end' ) ),
	array( 'margin-block-end' => '4px' )
);
// A phone narrower than the table can be, or a language of longer words: the table moves sideways in its
// frame, and the card and the page stay as wide as they are.
ck( 'a table wider than the card moves sideways inside its frame, never out of the card', $says( $rule( $plain, '.wpc-stats .chart-figures-scroll' ), array( 'overflow-x' ) ), array( 'overflow-x' => 'auto' ) );
// The frame is a stop of the keyboard (inc/stats.php), in every browser: Safari gives the keyboard no way
// into a frame that moves unless the page makes the frame a stop. The ring around it is the theme's.
ck(
	'the ring around the table\'s frame, which the keyboard reaches, is the theme\'s',
	$says( $rule( $plain, '.wpc-stats .chart-figures-scroll:focus-visible' ), array( 'outline', 'outline-offset' ) ),
	array( 'outline' => '2px solid var( --wpct-brand )', 'outline-offset' => '2px' )
);
// While the table is folded its frame is out of the keyboard's way. Safari 16 let the keyboard stop on a
// frame inside a folded details element, where nothing shows (WebKit bug 260523). The frame is hidden
// by visibility, and the table inside it is not, on purpose: display none would also hide the table's
// words from the browser's page search, which finds a folded table and opens it.
ck(
	'while the table is folded its frame is no stop of the keyboard, and the table\'s words stay findable',
	array( $says( $rule( $plain, '.wpc-stats .chart-figures:not([open]) .chart-figures-scroll' ), array( 'visibility', 'display' ) ), $says( $rule( $plain, '.wpc-stats .chart-figures:not([open]) .chart-figures-scroll > table' ), array( 'visibility' ) ) ),
	array( array( 'visibility' => 'hidden', 'display' => null ), array( 'visibility' => 'visible' ) )
);
// Above a phone the columns are of one width, so the counts stand in a regular grid across the card and
// not at its far end; a word too long for its column is broken there, never written over the next one.
ck(
	'the columns are of one width, and a heading keeps to its own',
	array( $says( $rule( $plain, '.wpc-stats .chart-figures table' ), array( 'table-layout', 'width' ) ), $says( $rule( $plain, '.wpc-stats .chart-figures th' ), array( 'overflow-wrap' ) ), $says( $rule( $plain, '.wpc-stats .chart-figures thead th' ), array( 'white-space' ) ) ),
	array( array( 'table-layout' => 'fixed', 'width' => '100%' ), array( 'overflow-wrap' => 'anywhere' ), array( 'white-space' => null ) )
);
preg_match_all( '/[^{}]*\.chart-figures[^{}]*\{[^{}]*\}/', $plain, $fold_rules );
ck( 'the fold-out names no color, no shadow and no corner of its own', array( count( $fold_rules[0] ) > 0, preg_match( '/#[0-9a-f]{3,8}\b|rgba?\(|box-shadow|border-radius/i', implode( '', $fold_rules[0] ) ) ), array( true, 0 ) );
// A phone: the month takes the room the counts leave, whole words only, the columns 8px apart and the
// headings 12px, so a month and three counts fit the card of a phone 360px wide.
$phone = preg_match( '/@media \( max-width: 600px \) \{((?:[^{}]*\{[^{}]*\})*[^{}]*\.chart-figures(?:[^{}]*\{[^{}]*\})*)\s*\}/', $plain, $found ) ? '}' . $found[1] : '';
ck(
	'under 600px the month takes the room the counts leave, whole words only, the columns 8px apart and the headings 12px',
	array(
		$says( $rule( $phone, '.wpc-stats .chart-figures table' ), array( 'table-layout' ) ),
		$says( $rule( $phone, ".wpc-stats .chart-figures th,\n\t.wpc-stats .chart-figures td" ), array( 'padding-inline-start' ) ),
		$says( $rule( $phone, '.wpc-stats .chart-figures th' ), array( 'overflow-wrap' ) ),
		$says( $rule( $phone, '.wpc-stats .chart-figures th:first-child' ), array( 'width' ) ),
		$says( $rule( $phone, '.wpc-stats .chart-figures thead th' ), array( 'font-size' ) ),
	),
	array( array( 'table-layout' => 'auto' ), array( 'padding-inline-start' => '8px' ), array( 'overflow-wrap' => 'normal' ), array( 'width' => '100%' ), array( 'font-size' => '12px' ) )
);
// A month's two forms. Above a phone the full name is seen and the short one is not there at all. On a
// phone the short one is seen, and the full name is kept off the screen in a box of one pixel, where a
// screen reader still finds it: the short form itself is never read out (aria-hidden, inc/stats.php).
ck(
	'a month\'s short form is shown on a phone only, where the full name is kept for a screen reader, and a row\'s heading keeps to one line there, whichever form the month has',
	array(
		$says( $rule( $plain, '.wpc-stats .chart-figures-month-short' ), array( 'display' ) ),
		$says( $rule( $phone, '.wpc-stats .chart-figures-month-short' ), array( 'display' ) ),
		$says( $rule( $phone, '.wpc-stats .chart-figures tbody th' ), array( 'white-space' ) ),
		$says( $rule( $phone, '.wpc-stats .chart-figures-month' ), array( 'block-size', 'clip-path', 'display', 'inline-size', 'overflow', 'position', 'white-space' ) ),
	),
	array(
		array( 'display' => 'none' ),
		array( 'display' => 'inline' ),
		array( 'white-space' => 'nowrap' ),
		array( 'block-size' => '1px', 'clip-path' => 'inset( 50% )', 'display' => null, 'inline-size' => '1px', 'overflow' => 'hidden', 'position' => 'absolute', 'white-space' => 'nowrap' ),
	)
);
// The block view (DESIGN.md's phone check asks for no sideways scroll). Where the table is wider than its
// frame, the table's script marks the frame (assets/js/stats-figures.js) and each month is drawn as a
// block: its name, then each count on a line of its own, the column's name at the line's start and the
// count at its end. The column's name is text of its own in the cell (inc/stats.php), not text the
// stylesheet writes, which some screen readers pass over: it is not there at all while the table is a
// table, and the heading row is taken out for the eye and for a screen reader while the months are
// blocks, so every count is said with its column's name once.
$blocks = '.wpc-stats .chart-figures-scroll.is-blocks';
ck(
	'a count\'s own copy of its column\'s name is not there at all while the table is a table',
	$says( $rule( $plain, '.wpc-stats .chart-figures-label' ), array( 'display' ) ),
	array( 'display' => 'none' )
);
ck(
	'the block view: the table\'s parts are blocks, and the heading row is taken out, not kept beside names that say the same',
	array(
		$says( $rule( $plain, "$blocks table,\n$blocks tbody,\n$blocks tr,\n$blocks th" ), array( 'display' ) ),
		$says( $rule( $plain, "$blocks thead" ), array( 'display' ) ),
	),
	array( array( 'display' => 'block' ), array( 'display' => 'none' ) )
);
ck(
	'the block view: a count\'s line holds its column\'s name at the start and the count at the end; a long name goes to a second line, and each of its lines starts at the block\'s edge as the short names do, not at the count as a table cell\'s words do',
	array(
		$says( $rule( $plain, "$blocks td" ), array( 'display', 'gap', 'justify-content' ) ),
		$says( $rule( $plain, "$blocks .chart-figures-label" ), array( 'color', 'display', 'min-inline-size', 'overflow-wrap', 'text-align', 'white-space' ) ),
	),
	array(
		array( 'display' => 'flex', 'gap' => '16px', 'justify-content' => 'space-between' ),
		array( 'color' => 'var( --wpct-ink-muted )', 'display' => 'block', 'min-inline-size' => '0', 'overflow-wrap' => 'anywhere', 'text-align' => 'start', 'white-space' => 'normal' ),
	)
);
ck(
	'the block view: 8px over and under a month, a hairline under every month but the last, and no cell\'s own line or padding inside it',
	array(
		$says( $rule( $plain, "$blocks tbody tr" ), array( 'border-bottom', 'padding-block' ) ),
		$says( $rule( $plain, "$blocks tbody tr:last-child" ), array( 'border-bottom' ) ),
		$says( $rule( $plain, "$blocks th,\n$blocks td" ), array( 'border-bottom', 'padding' ) ),
	),
	array(
		array( 'border-bottom' => '1px solid var( --wpct-line )', 'padding-block' => '8px' ),
		array( 'border-bottom' => '0' ),
		array( 'border-bottom' => '0', 'padding' => '0' ),
	)
);
ck( 'the block view is drawn where the script marks the frame and by no width of the screen', preg_match( '/@(?:media|container)[^{]*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\.is-blocks/', $plain ), 0 );
ck( 'the stylesheet writes no word of the table: no name comes from an attribute', preg_match( '/attr\(|data-label/', $plain ), 0 );
ck( 'a section that opens a group stands off the one before it, two classes deep', preg_match_all( '/\.wpc-stats-block \+ \.wpc-stats-block--(produce|skills|outcomes|scale|voices)\b/', $plain ), 5 );

// Every class the sheet dresses is one the theme prints. A section's own class is put together when the
// block is drawn, so it passes when its stem and its section are both in the source. The table's script
// puts one class on the table's frame, so its source is read too.
preg_match_all( '/\.(-?[_a-zA-Z][\w-]*)/', preg_replace( '/url\([^)]*\)|\d\.\d/', '', $plain ), $m );
$printed = '';
foreach ( array( 'inc/stats.php', 'blocks/stats-section/render.php', 'assets/js/stats.js', 'assets/js/stats-figures.js' ) as $file ) {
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

// The two faces it names are the ones the typefaces' sheet declares, which the hub's comes after.
$faces = (string) file_get_contents( WPCREDITS_THEME_DIR . 'assets/css/faces.css' );
foreach ( array( 'EB Garamond', 'Inter' ) as $face ) {
	ck( $face . ' is declared by the typefaces\' sheet', preg_match( '/@font-face\s*\{[^}]*font-family:\s*"?' . preg_quote( $face, '/' ) . '"?\s*;/', $faces ), 1 );
}

wpcredits_stats_register_style();
if ( function_exists( 'wpcredits_stats_register_scripts' ) ) {
	wpcredits_stats_register_scripts();
}
ck( 'the sheet is registered after the hub\'s', $GLOBALS['styles']['wpcredits-stats'][1], array( 'wpcredits-hub' ) );
ck( 'the theme\'s own file at the theme\'s version, registered on init', array( $GLOBALS['styles']['wpcredits-stats'][0], $GLOBALS['styles']['wpcredits-stats'][2], in_array( 'wpcredits_stats_register_style', array_column( $GLOBALS['hooks']['init'], 0 ), true ) ), array( get_theme_file_uri( 'assets/css/stats.css' ), WPCREDITS_VERSION, true ) );
$theme_uri = get_theme_file_uri( '' );
ck(
	'the libraries bundled, at their own versions, in the footer; the page\'s script after both of them, in the footer and deferred; the table\'s own script after nothing, in the footer and deferred',
	array( $GLOBALS['registered_scripts'] ?? null, $GLOBALS['styles']['wpcredits-stats-leaflet'] ?? null ),
	array(
		array(
			'wpcredits-stats-chart'   => array( $theme_uri . 'assets/lib/chart.umd.min.js', array(), '4.4.1', true ),
			'wpcredits-stats-leaflet' => array( $theme_uri . 'assets/lib/leaflet/leaflet.js', array(), '1.9.4', true ),
			'wpcredits-stats'         => array( $theme_uri . 'assets/js/stats.js', array( 'wpcredits-stats-chart', 'wpcredits-stats-leaflet' ), WPCREDITS_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) ),
			'wpcredits-stats-figures' => array( $theme_uri . 'assets/js/stats-figures.js', array(), WPCREDITS_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) ),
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
