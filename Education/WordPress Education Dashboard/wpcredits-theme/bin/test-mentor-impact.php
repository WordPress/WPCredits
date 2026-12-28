<?php
/**
 * Checks for the mentor impact page's sections drawn on the server (inc/mentor-impact.php), run with
 * `php bin/test-mentor-impact.php` on the WordPress of bin/stubs/hub-wp.php.
 *
 * `$impact` below is a made-up answer in the shape the WPCredits Program Manager gives on its filter
 * `wpcpm_mentor_impact`: counts and the names of contribution areas, and nobody's name.
 *
 * @package WPCredits_Theme
 */

// phpcs:ignoreFile -- a command-line check, not theme code.

require_once __DIR__ . '/stubs/hub-wp.php';

// A script registered but not asked for, kept apart from the ones asked for, `$GLOBALS['scripts']`.
if ( ! function_exists( 'wp_register_script' ) ) {
	function wp_register_script( $handle, $src, $deps = array(), $ver = false, $args = array() ) { $GLOBALS['registered_scripts'][ $handle ] = array( $src, $deps, $ver, $args ); return true; }
}

require_once WPCREDITS_THEME_DIR . 'inc/stats.php';
require_once WPCREDITS_THEME_DIR . 'inc/mentor-impact.php';
// The pattern's second button asks this file where the mentor application is.
require_once WPCREDITS_THEME_DIR . 'inc/hub-content.php';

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

add_filter( 'wpcpm_mentor_impact', static function () { return $GLOBALS['impact_answer']; } );

$impact = array(
	'source' => 'record', 'built' => gmmktime( 9, 0, 0, 12, 23, 2026 ),
	'mentors'   => array( 'active' => 119, 'countries' => 31, 'languages' => 21 ),
	'mentoring' => array( 'mentored' => 1167, 'now' => 739, 'graduates' => 437 ),
	'growth'    => array( 'months' => array( '2026-10', '2026-11', '2026-12' ), 'joined' => array( 7, 4, 6 ), 'cumulative' => array( 109, 113, 119 ) ),
	'teams'     => array( array( 'name' => 'Community', 'mentors' => 62 ), array( 'name' => 'R&D <b>"lab"</b>', 'mentors' => 5 ) ),
);

/* ---- the sections ---- */

ck( 'the five sections, in page order', WPCREDITS_MENTOR_IMPACT_SECTIONS, array( 'updated', 'mentors', 'mentoring', 'growth', 'teams' ) );
ck( 'updated: the stats page\'s own line', wpcredits_mentor_impact_section_html( 'updated', $impact ), '<p class="wpc-stats-updated">Figures last updated on <time datetime="2026-12-23">December 23, 2026</time>.</p>' );
ck( 'mentors: the label and three cards', wpcredits_mentor_impact_section_html( 'mentors', $impact ), '<div class="act-label">The mentors</div><div class="cards"><div class="card"><div class="num">119</div><div class="lbl">Active mentors</div></div><div class="card"><div class="num">31</div><div class="lbl">Countries they mentor from</div></div><div class="card"><div class="num">21</div><div class="lbl">Languages they mentor in</div></div></div>' );
ck( 'mentoring: the label and three cards, a thousand with its comma', wpcredits_mentor_impact_section_html( 'mentoring', $impact ), '<div class="act-label">The mentoring</div><div class="cards"><div class="card"><div class="num">1,167</div><div class="lbl">Students mentored to date</div></div><div class="card"><div class="num">739</div><div class="lbl">Students with a mentor now</div></div><div class="card"><div class="num">437</div><div class="lbl">Graduates who had a mentor</div></div></div>' );
$growth = wpcredits_mentor_impact_section_html( 'growth', $impact );
// The feed's word for a mentor joining is spelled here in two halves, so that a search of the theme for
// it finds nothing: the legend says Joined.
ck( 'growth: the stats chart\'s frame, a canvas of its own, a legend of two that never uses the feed\'s word for joining', array( 0 === strpos( $growth, '<div class="chart-container"><h3>How the mentor community has grown</h3>' ), substr_count( $growth, '<canvas class="wpc-mentor-growth" role="img" aria-label="' ), substr_count( $growth, '<i class="is-joined"></i>Joined' ), substr_count( $growth, '<i class="is-line is-cumulative"></i>Cumulative' ), stripos( $growth, 'activ' . 'ated' ), strpos( $growth, 'wpct-growth' ) ), array( true, 1, 1, 1, false, false ) );
// The stats chart's table (inc/stats.php), with this chart's two series: what the canvas draws, as text.
$fold = '<details class="chart-figures"><summary>Figures as a table</summary><div class="chart-figures-scroll" role="region" aria-label="Today&#039;s active mentors by the month they joined" tabindex="0"><table role="table"><caption class="screen-reader-text">Today&#039;s active mentors by the month they joined</caption>'
	. '<thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">Month</th><th scope="col" role="columnheader">Joined</th><th scope="col" role="columnheader">Cumulative</th></tr></thead>'
	. '<tbody role="rowgroup"><tr role="row"><th scope="row" role="rowheader"><span class="chart-figures-month">October 2026</span><span class="chart-figures-month-short" aria-hidden="true">Oct 2026</span></th><td role="cell"><span class="chart-figures-label">Joined</span> 7</td><td role="cell"><span class="chart-figures-label">Cumulative</span> 109</td></tr><tr role="row"><th scope="row" role="rowheader"><span class="chart-figures-month">November 2026</span><span class="chart-figures-month-short" aria-hidden="true">Nov 2026</span></th><td role="cell"><span class="chart-figures-label">Joined</span> 4</td><td role="cell"><span class="chart-figures-label">Cumulative</span> 113</td></tr><tr role="row"><th scope="row" role="rowheader"><span class="chart-figures-month">December 2026</span><span class="chart-figures-month-short" aria-hidden="true">Dec 2026</span></th><td role="cell"><span class="chart-figures-label">Joined</span> 6</td><td role="cell"><span class="chart-figures-label">Cumulative</span> 119</td></tr></tbody></table></div></details>';
ck( 'growth: the figures as a table, folded under the canvas and closing the card', array( preg_match( '#<details.*</details>#s', $growth, $found ) ? $found[0] : '', substr_count( $growth, '</canvas></div><details class="chart-figures">' ), substr( $growth, -16 ) ), array( $fold, 1, '</details></div>' ) );
ck( 'it is the stats chart\'s table, built by the one function both charts call', array( function_exists( 'wpcredits_stats_figures_html' ) ? wpcredits_stats_figures_html( 'Today\'s active mentors by the month they joined', $impact['growth']['months'], array( array( 'Joined', $impact['growth']['joined'] ), array( 'Cumulative', $impact['growth']['cumulative'] ) ) ) : 'no such function', substr_count( (string) file_get_contents( WPCREDITS_THEME_DIR . 'inc/mentor-impact.php' ), '<details' ) ), array( $fold, 0 ) );
$teams = wpcredits_mentor_impact_section_html( 'teams', $impact );
ck( 'teams: a chip an area with its mentors, in the order answered', array( substr_count( $teams, '<span class="skill">' ), substr_count( $teams, '<span class="skill">Community <b class="wpc-mentor-impact__n">62</b></span>' ) ), array( 2, 1 ) );
ck( 'an area\'s name is text, not markup', array( strpos( $teams, '<b>"lab"' ), substr_count( $teams, 'R&amp;D &lt;b&gt;&quot;lab&quot;&lt;/b&gt;' ) ), array( false, 1 ) );
ck( 'no area at least five mentors name: the section is nothing', wpcredits_mentor_impact_section_html( 'teams', array( 'teams' => array() ) + $impact ), '' );

// From the release review of 1.32.36: the page's own line promises areas at least five mentors name, and a smaller
// area could point at its mentors. The WPCredits Program Manager leaves such areas out of its answer; the page
// leaves them out itself, whatever it is handed.
$mixed = wpcredits_mentor_impact_section_html( 'teams', array( 'teams' => array( array( 'name' => 'Community', 'mentors' => 62 ), array( 'name' => 'Small area', 'mentors' => 4 ), array( 'name' => 'Just enough', 'mentors' => 5 ) ) ) + $impact );
ck( 'an area fewer than five mentors name is left out, and the others stay in their order', array( substr_count( $mixed, '<span class="skill">' ), false === strpos( $mixed, 'Small area' ), false !== strpos( $mixed, 'Community' ) && strpos( $mixed, 'Community' ) < strpos( $mixed, 'Just enough' ) ), array( 2, true, true ) );
ck( 'only areas fewer than five mentors name: the section is nothing', wpcredits_mentor_impact_section_html( 'teams', array( 'teams' => array( array( 'name' => 'Small area', 'mentors' => 4 ), array( 'name' => 'Smaller', 'mentors' => 0 ) ) ) + $impact ), '' );
ck( 'the limit is five, the number the page\'s own line names', array( defined( 'WPCREDITS_MENTOR_IMPACT_SMALL_AREA' ) ? constant( 'WPCREDITS_MENTOR_IMPACT_SMALL_AREA' ) : null, substr_count( $teams, 'at least five mentors name' ) ), array( 5, 1 ) );
ck( 'a key that is no section', wpcredits_mentor_impact_section_html( 'hours', $impact ), '' );

// Not in the plan's list: the words of each section, and of the Administrator's line, are looked up as
// translations, the names of the areas are not.
$GLOBALS['marked'] = true;
// The growth section: its heading, its line, the legend's two, the canvas's description, and the table's
// summary, caption, three headings and three months, each in its two forms. Each count carries its
// column's name too, as text of its own for the block view of a narrow frame: two columns in three
// months, six more, and each is the heading's own translation.
ck( 'every visible word is translatable: the labels, the cards, the chart\'s words, its description, its table and the name of the table\'s frame, which is the chart\'s own description, the Administrator\'s line', array( array_map( static function ( $section ) use ( $impact ) { return substr_count( wpcredits_mentor_impact_section_html( $section, $impact ), '[' ); }, array( 'mentors', 'mentoring', 'growth', 'teams' ) ), substr_count( wpcredits_mentor_impact_section_html( 'growth', $impact ), '[Figures as a table]' ), wpcredits_mentor_impact_why_not_drawn( array( 'source' => 'unavailable' ), true ) ), array( array( 4, 4, 23, 2 ), 1, '[Mentor impact figures are not drawn: the WPCredits Program Manager could not read the record just now.]' ) );
$GLOBALS['marked'] = false;

/* ---- the chart's data ---- */

// The series' names in a tooltip and the two axes' titles travel with the lists, as the stats chart's do.
ck( 'the chart is handed the three lists, its words, and nothing else', wpcredits_mentor_impact_data_attribute( 'growth', array( 'growth' => $impact['growth'] + array( 'names' => array( 'x' ) ) ) + $impact ), ' data-mentor-growth="' . esc_attr( '{"months":["2026-10","2026-11","2026-12"],"joined":[7,4,6],"cumulative":[109,113,119],"words":{"joined":"Joined","cumulative":"Cumulative","perMonth":"per month","runningTotal":"cumulative"}}' ) . '"' );
$GLOBALS['translated'] = array( 'Cumulative' => 'Cumul "total" & <b>', 'the title of a chart\'s axis: a count for each month' . "\4" . 'per month' => 'par mois', 'the title of a chart\'s axis: the running total' . "\4" . 'cumulative' => 'cumul' );
$spoken                = wpcredits_mentor_impact_data_attribute( 'growth', $impact );
$GLOBALS['translated'] = array();
ck( 'the words are the page\'s language, whole whatever a translation holds, and the two axes\' are the stats chart\'s own strings', json_decode( html_entity_decode( (string) substr( $spoken, 21, -1 ), ENT_QUOTES ), true )['words'] ?? null, array( 'joined' => 'Joined', 'cumulative' => 'Cumul "total" & <b>', 'perMonth' => 'par mois', 'runningTotal' => 'cumul' ) );
ck( 'no month yet, or another section: no attribute', array( wpcredits_mentor_impact_data_attribute( 'growth', array( 'growth' => array( 'months' => array(), 'joined' => array(), 'cumulative' => array() ) ) + $impact ), wpcredits_mentor_impact_data_attribute( 'mentors', $impact ) ), array( '', '' ) );
// Not in the plan's list: a chart with no month has nothing to draw, so the section prints nothing, as the contribution
// areas do when there is none, and a visitor never meets a heading over an empty frame.
ck( 'no month yet: the growth section prints nothing', wpcredits_mentor_impact_section_html( 'growth', array( 'growth' => array( 'months' => array(), 'joined' => array(), 'cumulative' => array() ) ) + $impact ), '' );

/* ---- the plugin's answer ---- */

// Review focus 1: what the plugin hands over is checked whole.
ck( 'the contract is an answer', wpcredits_mentor_impact_is_answer( $impact ), true );
$not = array(
	'no plugin' => null, 'the copies' => array( 'source' => 'copies' ), 'not read' => array( 'source' => 'unavailable' ),
	'no built' => array_diff_key( $impact, array( 'built' => 1 ) ), 'a part missing' => array_diff_key( $impact, array( 'mentoring' => 1 ) ), 'a part that is no array' => array( 'teams' => 'many' ) + $impact,
	'a negative count' => array( 'mentors' => array( 'active' => -1 ) + $impact['mentors'] ) + $impact, 'a count as text' => array( 'mentoring' => array( 'now' => '739' ) + $impact['mentoring'] ) + $impact,
	'lists of two lengths' => array( 'growth' => array( 'joined' => array( 7, 4 ) ) + $impact['growth'] ) + $impact, 'months out of order' => array( 'growth' => array( 'months' => array( '2026-11', '2026-10', '2026-12' ) ) + $impact['growth'] ) + $impact,
	'a month that is none' => array( 'growth' => array( 'months' => array( '2026-10', 'soon', '2026-12' ) ) + $impact['growth'] ) + $impact, 'a keyed list' => array( 'growth' => array( 'joined' => array( 'a' => 7, 'b' => 4, 'c' => 6 ) ) + $impact['growth'] ) + $impact,
	'a team with no count' => array( 'teams' => array( array( 'name' => 'Core' ) ) ) + $impact, 'a team whose name is no text' => array( 'teams' => array( array( 'name' => array( 'x' ), 'mentors' => 5 ) ) ) + $impact, 'a team with an empty name' => array( 'teams' => array( array( 'name' => ' ', 'mentors' => 5 ) ) ) + $impact,
);
foreach ( $not as $label => $handed ) {
	ck( 'no answer to draw: ' . $label, wpcredits_mentor_impact_is_answer( $handed ), false );
}
ck( 'a record with nobody in it is an answer', wpcredits_mentor_impact_is_answer( array( 'mentors' => array( 'active' => 0, 'countries' => 0, 'languages' => 0 ), 'mentoring' => array( 'mentored' => 0, 'now' => 0, 'graduates' => 0 ), 'growth' => array( 'months' => array(), 'joined' => array(), 'cumulative' => array() ), 'teams' => array() ) + $impact ), true );
ck( 'a visitor is told nothing; an Administrator why, and nothing where no figures are expected', array( wpcredits_mentor_impact_why_not_drawn( $not['not read'], false ), wpcredits_mentor_impact_why_not_drawn( $not['not read'], true ), wpcredits_mentor_impact_why_not_drawn( $not['a part missing'], true ), wpcredits_mentor_impact_why_not_drawn( null, true ), wpcredits_mentor_impact_why_not_drawn( $not['the copies'], true ), wpcredits_mentor_impact_why_not_drawn( $impact, true ) ), array( '', 'Mentor impact figures are not drawn: the WPCredits Program Manager could not read the record just now.', 'Mentor impact figures are not drawn: the WPCredits Program Manager answered figures this theme cannot read.', '', '', '' ) );

// Not in the plan's list: the file is loaded, right after the stats page's, whose functions it calls.
ck( 'the theme loads the file after the stats page\'s', substr_count( (string) file_get_contents( WPCREDITS_THEME_DIR . 'functions.php' ), "require_once get_theme_file_path( 'inc/stats.php' );\nrequire_once get_theme_file_path( 'inc/mentor-impact.php' );" ), 1 );

/* ---- the block ---- */

function render( array $attributes ) { return wpcredits_test_block( 'wpcredits/mentor-impact-section', $attributes ); }

$GLOBALS['impact_answer'] = $impact;
ck( 'a section: the wrapper with the stats block\'s class and its own, then the stats scope', 1, preg_match( '/^<div class="[^"]*\bwpc-stats-block wpc-mentor-impact-block wpc-mentor-impact-block--mentoring\b[^"]*"><div class="wpc-stats wpc-stats--section" data-section="mentoring">.*<\/div><\/div>$/s', render( array( 'section' => 'mentoring' ) ) ) );
ck( 'the updated line in its wrapper, with no scope', 1, preg_match( '/^<div class="[^"]*\bwpc-mentor-impact-block--updated\b[^"]*"><p class="wpc-stats-updated">.*<\/p><\/div>$/s', render( array( 'section' => 'updated' ) ) ) );
ck( 'the growth section carries its lists', 1, substr_count( render( array( 'section' => 'growth' ) ), '<div class="wpc-stats wpc-stats--section" data-section="growth" data-mentor-growth="' ) );
ck( 'no section given: the mentors', 1, substr_count( render( array() ), 'data-section="mentors"' ) );
ck( 'a section the block does not know, and a teams section with no team, print nothing', array( render( array( 'section' => 'hours' ) ), ( static function () use ( $impact ) { $GLOBALS['impact_answer'] = array( 'teams' => array() ) + $impact; return render( array( 'section' => 'teams' ) ); } )() ), array( '', '' ) );

foreach ( array( 'the copies' => array( 'source' => 'copies' ), 'no plugin' => null ) as $label => $handed ) {
	$GLOBALS['impact_answer'] = $handed;
	$GLOBALS['caps']          = array( 'manage_options' );
	ck( $label . ': nothing is printed, to an Administrator too', render( array( 'section' => 'mentors' ) ), '' );
}
$GLOBALS['impact_answer'] = array( 'source' => 'unavailable' );
$GLOBALS['caps']          = array();
$GLOBALS['enqueued']      = array();
$GLOBALS['scripts']       = array();
ck( 'the record not read: a visitor sees nothing, and nothing is asked for', array( render( array( 'section' => 'growth' ) ), $GLOBALS['enqueued'], $GLOBALS['scripts'] ), array( '', array(), array() ) );
$GLOBALS['caps'] = array( 'manage_options' );
$first           = render( array( 'section' => 'mentors' ) );
ck( 'an Administrator is told once a page, in the stats page\'s own line', array( substr_count( $first, '<p class="wpc-stats-skipped">Mentor impact figures are not drawn: the WPCredits Program Manager could not read the record just now.</p>' ), render( array( 'section' => 'mentoring' ) ) ), array( 1, '' ) );
// Not in the plan's list: the line's sheet is the stats page's, which dresses `wpc-stats-skipped`.
ck( 'the line takes the stats page\'s sheet, and no script', array( $GLOBALS['enqueued'], $GLOBALS['scripts'] ), array( array( 'wpcredits-stats' ), array() ) );
$GLOBALS['caps'] = array();

$json = json_decode( file_get_contents( WPCREDITS_THEME_DIR . 'blocks/mentor-impact-section/block.json' ), true );
ck( 'block.json: the name, the attribute, the supports', array( $json['name'], $json['attributes']['section']['default'], $json['supports']['align'], $json['supports']['html'] ), array( 'wpcredits/mentor-impact-section', 'mentors', array( 'wide', 'full' ), false ) );
ck( 'the editor script names a variation for each section', 5, preg_match_all( '/section:\s*\'(' . implode( '|', WPCREDITS_MENTOR_IMPACT_SECTIONS ) . ')\'/', (string) file_get_contents( WPCREDITS_THEME_DIR . 'blocks/mentor-impact-section/index.js' ) ) );

// Not in the plan's list: the rest of block.json as the stats block has it, and the registration.
ck( 'block.json: a margin, server-rendered, with its editor script, its title', array( $json['supports']['spacing'], $json['render'], $json['editorScript'], $json['title'] ), array( array( 'margin' => true ), 'file:./render.php', 'file:./index.js', 'Mentor impact section' ) );
ck( 'the editor script\'s dependencies are the stats block\'s', ( include WPCREDITS_THEME_DIR . 'blocks/mentor-impact-section/index.asset.php' ), ( include WPCREDITS_THEME_DIR . 'blocks/stats-section/index.asset.php' ) );
ck( 'the theme registers the block, after the stats block', substr_count( (string) file_get_contents( WPCREDITS_THEME_DIR . 'functions.php' ), "register_block_type( get_theme_file_path( 'blocks/stats-section' ) );\n\tregister_block_type( get_theme_file_path( 'blocks/mentor-impact-section' ) );" ), 1 );

/* ---- the sheet and the script ---- */

$GLOBALS['impact_answer'] = $impact;
// The growth chart prints the table under it, so it also asks for the table's own script, which the
// stats page registers (inc/stats.php).
foreach ( array( 'updated' => array(), 'mentors' => array(), 'mentoring' => array(), 'growth' => array( 'wpcredits-mentor-impact', 'wpcredits-stats-figures' ), 'teams' => array() ) as $section => $wanted ) {
	$GLOBALS['enqueued'] = array();
	$GLOBALS['scripts']  = array();
	render( array( 'section' => $section ) );
	ck( $section . ': the stylesheets and the script it asks for', array( $GLOBALS['enqueued'], array_keys( $GLOBALS['scripts'] ) ), array( array( 'wpcredits-stats', 'wpcredits-mentor-impact' ), $wanted ) );
}
if ( function_exists( 'wpcredits_mentor_impact_register_assets' ) ) {
	wpcredits_mentor_impact_register_assets();
}
ck( 'the sheet after the stats page\'s, the script after Chart.js alone, deferred in the footer, both at the theme\'s version', array( $GLOBALS['styles']['wpcredits-mentor-impact'][1], $GLOBALS['registered_scripts']['wpcredits-mentor-impact'][1], $GLOBALS['registered_scripts']['wpcredits-mentor-impact'][3], $GLOBALS['styles']['wpcredits-mentor-impact'][2], $GLOBALS['registered_scripts']['wpcredits-mentor-impact'][2] ), array( array( 'wpcredits-stats' ), array( 'wpcredits-stats-chart' ), array( 'strategy' => 'defer', 'in_footer' => true ), WPCREDITS_VERSION, WPCREDITS_VERSION ) );
$sheet = (string) file_get_contents( WPCREDITS_THEME_DIR . 'assets/css/mentor-impact.css' );
ck( 'the sheet: no color of its own, no shadow, no dash that is not a hyphen', array( preg_match( '/#[0-9a-f]{3,8}\b|rgba?\(|box-shadow/i', $sheet ), preg_match( '/[\x{2013}\x{2014}]/u', $sheet ) ), array( 0, 0 ) );

// Not in the plan's list: the theme's own two files, registered on init; what the sheet is for; and
// that it reads only what the stats page's sheet declares.
ck( 'the theme\'s own files, registered on init', array( $GLOBALS['styles']['wpcredits-mentor-impact'][0] ?? null, $GLOBALS['registered_scripts']['wpcredits-mentor-impact'][0] ?? null, in_array( 'wpcredits_mentor_impact_register_assets', array_column( $GLOBALS['hooks']['init'], 0 ), true ) ), array( get_theme_file_uri( 'assets/css/mentor-impact.css' ), get_theme_file_uri( 'assets/js/mentor-impact.js' ), true ) );
preg_match_all( '/var\(\s*(--[\w-]+)/', $sheet, $read );
$declared = (string) file_get_contents( WPCREDITS_THEME_DIR . 'assets/css/stats.css' );
ck(
	'the sheet: the gap above a block that follows another, none above the updated line, the count in a chip, no radius of its own, only custom properties the stats page\'s sheet declares',
	array(
		substr_count( $sheet, '.wpc-mentor-impact-block + .wpc-mentor-impact-block:not( .wpc-mentor-impact-block--updated )' ),
		substr_count( $sheet, '.wpc-stats .skill .wpc-mentor-impact__n' ),
		preg_match( '/border-radius/i', $sheet ),
		count( $read[1] ) > 0,
		array_values( array_filter( array_unique( $read[1] ), static function ( $name ) use ( $declared ) { return ! preg_match( '/^\s*' . preg_quote( $name, '/' ) . ':/m', $declared ); } ) ),
	),
	array( 1, 1, 0, true, array() )
);

// The block's preview in the editor is the server's markup, which arrives without the page's sheets:
// both are editor styles, this one after the stats page's, whose custom properties it reads.
$GLOBALS['editor_styles'] = array();
foreach ( array( 'wpcredits_stats_editor_style', 'wpcredits_mentor_impact_editor_style' ) as $adds ) {
	if ( function_exists( $adds ) ) {
		$adds();
	}
}
$setup = array_column( $GLOBALS['hooks']['after_setup_theme'] ?? array(), 1, 0 );
ck( 'the sheet is an editor style too, added after the stats page\'s', array( $GLOBALS['editor_styles'], $setup['wpcredits_stats_editor_style'] ?? null, $setup['wpcredits_mentor_impact_editor_style'] ?? null ), array( array( 'assets/css/stats.css', 'assets/css/mentor-impact.css' ), 14, 15 ) );

/* ---- the page's pattern ---- */

$pattern = (string) file_get_contents( WPCREDITS_THEME_DIR . 'patterns/mentor-impact-page.php' );
ck( 'the pattern: its slug, and each section once, in page order', array( substr_count( $pattern, 'Slug: wpcredits/mentor-impact-page' ), preg_match_all( '/<!-- wp:wpcredits\/mentor-impact-section \{"section":"([a-z]+)"\} \/-->/', $pattern, $m ) ? $m[1] : array() ), array( 1, array( 'updated', 'mentors', 'growth', 'mentoring', 'teams' ) ) );
ck( 'it says nobody is named, and holds no figure of its own', array( substr_count( $pattern, 'Nobody is named on this page.' ), preg_match( '/>\s*[\d,]{2,}\s*</', $pattern ) ), array( 1, 0 ) );
// From the final review: the two buttons lead where the rest of the theme leads, the mentors' page under the site's
// own address and the mentor application wherever its form page is published, and no address is written out by hand.
ck( 'its two links are asked for, the mentors\' page from the site\'s address and the application from the theme\'s helper', array( substr_count( $pattern, "href=\"<?php echo esc_url( home_url( '/mentors/' ) ); ?>\"" ), substr_count( $pattern, 'href="<?php echo esc_url( wpcredits_mentor_application_url() ); ?>"' ), preg_match( '/href="\//', $pattern ) ), array( 1, 1, 0 ) );
ck( 'no dash that is not a hyphen, and every visible word translated', array( preg_match( '/[\x{2013}\x{2014}]/u', $pattern ), preg_match( '/<(p|h1|h2|a)[^>]*>[A-Z][a-z]/', $pattern ) ), array( 0, 0 ) );

// Not in the plan's list: the pattern's header and picture, the page as it is printed, and its blocks.
ck( 'its title and its category, and the mentors\' mountain in the picture column', array( preg_match( '/^ \* Title: Mentor impact page$/m', $pattern ), preg_match( '/^ \* Categories: wpcredits$/m', $pattern ), substr_count( $pattern, '<!-- wp:pattern {"slug":"wpcredits/mentors-mountain"} /-->' ) ), array( 1, 1, 1 ) );

$print = static function () {
	ob_start();
	include WPCREDITS_THEME_DIR . 'patterns/mentor-impact-page.php';

	return (string) ob_get_clean();
};
$page  = is_file( WPCREDITS_THEME_DIR . 'patterns/mentor-impact-page.php' ) ? $print() : '';
ck(
	'the page\'s words: the pill, the title with its brush stroke, the two lines, the two bands and the two links',
	array(
		substr_count( $page, '<p class="wpc-pill" style="margin-top:0;margin-bottom:20px">The mentors&#039; figures</p>' ),
		substr_count( $page, '<h1 class="wp-block-heading wpc-hero__title has-display-font-size" style="margin-top:0;margin-bottom:18px">Mentor impact <em>in <span class="wpc-hub-brush">numbers.</span></em></h1>' ),
		substr_count( $page, '<p class="wpc-hub-lede has-ink-70-color has-text-color" style="margin-top:0;margin-bottom:26px">Mentors from the WordPress community guide WordPress Credits students to their first contribution. These are the program&#039;s own figures: who mentors, and what the mentoring adds up to.</p>' ),
		substr_count( $page, '<p class="has-ink-70-color has-text-color">Every figure is an anonymous total, counted from the program&#039;s records. Nobody is named on this page.</p>' ),
		preg_match_all( '/<p class="is-style-eyebrow">([^<]*)<\/p>\s*<!-- \/wp:paragraph -->\s*<!-- wp:heading -->\s*<h2 class="wp-block-heading">([^<]*)<\/h2>/', $page, $heads ) ? array( $heads[1], $heads[2] ) : array(),
		preg_match_all( '/<div class="wp-block-button( is-style-outline)? wpc-button--large"><a class="wp-block-button__link wp-element-button" href="([^"]*)">([^<]*)<\/a><\/div>/', $page, $links ) ? array( $links[1], $links[2], $links[3] ) : array(),
	),
	array( 1, 1, 1, 1, array( array( 'Mentors', 'Mentoring' ), array( 'The mentor community', 'What the mentoring adds up to' ) ), array( array( '', ' is-style-outline' ), array( 'https://site.example/mentors/', 'https://site.example/become-a-mentor/' ), array( 'Meet the mentors', 'Become a mentor' ) ) )
);

// The owner's word of 28 December 2026: the two buttons belong in the hero, under the line that says nobody is
// named. So they stand in the copy column as the home page's hero writes its buttons, before the line that says
// when the figures were counted, and the page ends on the contribution areas.
ck(
	'the two buttons are in the hero, right under the line that says nobody is named, and the page ends on the contribution areas',
	array(
		preg_match( '/Nobody is named on this page\.<\/p>\s*<!-- \/wp:paragraph -->\s*<!-- wp:buttons \{"className":"wpc-hero__actions","style":\{"spacing":\{"blockGap":"12px"\}\}\} -->\s*<div class="wp-block-buttons wpc-hero__actions">/', $page ),
		substr_count( $page, '<!-- wp:buttons' ),
		preg_match( '/<!-- \/wp:buttons -->\s*<!-- wp:wpcredits\/mentor-impact-section \{"section":"updated"\} \/--><\/div>\s*<!-- \/wp:column -->/', $page ),
		preg_match( '/<!-- wp:wpcredits\/mentor-impact-section \{"section":"teams"\} \/--><\/div>\s*<!-- \/wp:group -->\s*$/', $page ),
	),
	array( 1, 1, 1, 1 )
);

// The plugin's form page, published somewhere else: the second button follows it, as every other link to the form does.
if ( ! class_exists( 'WPCPM_Mentor_Application_Form' ) ) {
	class WPCPM_Mentor_Application_Form {
		public static function page_url() {
			return 'https://site.example/apply/mentor/';
		}
	}
}
ck( 'with the form page published elsewhere, Become a mentor leads there', preg_match_all( '/<a class="wp-block-button__link wp-element-button" href="([^"]*)">/', $print(), $moved ) ? $moved[1] : array(), array( 'https://site.example/mentors/', 'https://site.example/apply/mentor/' ) );

// `$GLOBALS['marked']` is this scope's `$marked`, so the page read with it on goes by another name.
$GLOBALS['marked'] = true;
$bracketed         = is_file( WPCREDITS_THEME_DIR . 'patterns/mentor-impact-page.php' ) ? $print() : 'no pattern';
$GLOBALS['marked'] = false;
ck( 'every word the page prints is looked up as a translation', array( trim( (string) preg_replace( '/\[[^\]]*\]/', '', strip_tags( $bracketed ) ) ), substr_count( $bracketed, '[' ) ), array( '', 10 ) );

preg_match_all( '/<!-- (\/?)wp:([a-z0-9\/-]+) (?:(\{.*?\}) )?(\/?)-->/', $page, $comments, PREG_SET_ORDER );
$open  = array();
$sound = true;
foreach ( $comments as $comment ) {
	if ( '' !== $comment[3] && ! is_array( json_decode( $comment[3], true ) ) ) {
		$sound = false;
	}

	if ( '/' === $comment[4] ) {
		continue;
	}

	if ( '/' === $comment[1] ) {
		$sound = array_pop( $open ) === $comment[2] && $sound;
		continue;
	}

	$open[] = $comment[2];
}
ck( 'every block of the page closes the block it opened, and its attributes are JSON', array( $sound, $open, count( $comments ), substr_count( $page, '<!--' ) ), array( true, array(), 44, 44 ) );

echo "\n" . ( $total - $fail ) . '/' . $total . " checks passed\n";

exit( $fail ? 1 : 0 );
