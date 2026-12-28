<?php
/**
 * Runs the mentor impact page's script (assets/js/mentor-impact.js) in node, on the growth section as
 * the theme draws it.
 *
 * Run from the theme root:  php bin/test-mentor-impact-js.php
 *
 * The pages are what the block prints for a made-up answer: counts and the names of contribution
 * areas, and nobody's name. They are handed to bin/js/mentor-impact-harness.js on stdin, which runs the
 * script with a stand-in for Chart.js and prints what it was given as JSON, checked here.
 *
 * A machine without node on the path gets one `skip` line and an exit of 0.
 *
 * @package WPCredits_Theme
 */

// phpcs:ignoreFile -- a command-line check, not theme code.

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/hub-wp.php';
require_once __DIR__ . '/stubs/node-suite.php';

if ( '' === wpcredits_node() ) {
	echo "skip the mentor impact page's script was not run: node is not on the path\n";
	exit( 0 );
}

if ( ! function_exists( 'wp_register_script' ) ) {
	function wp_register_script( $handle, $src, $deps = array(), $ver = false, $args = array() ) { return true; }
}

require_once WPCREDITS_THEME_DIR . 'inc/stats.php';
require_once WPCREDITS_THEME_DIR . 'inc/mentor-impact.php';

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

/**
 * Run a harness of bin/js/ on the pages.
 *
 * @param string $harness The harness's file name.
 * @param array  $pages   Name => markup.
 * @return array What the harness recorded for each page; empty when it did not run, after saying why.
 */
function wpcredits_test_harness( $harness, array $pages ) {
	$pipes   = array();
	$process = proc_open(
		escapeshellarg( wpcredits_node() ) . ' ' . escapeshellarg( __DIR__ . '/js/' . $harness ) . ' ' . escapeshellarg( WPCREDITS_THEME_DIR ),
		array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		),
		$pipes
	);

	fwrite( $pipes[0], (string) json_encode( $pages ) );
	fclose( $pipes[0] );

	$out    = stream_get_contents( $pipes[1] );
	$errors = stream_get_contents( $pipes[2] );

	fclose( $pipes[1] );
	fclose( $pipes[2] );

	$status = proc_close( $process );
	$ran    = json_decode( $out, true );

	if ( 0 !== $status || ! is_array( $ran ) ) {
		echo 'FAIL the harness did not run: ' . $harness . "\n" . $errors;

		return array();
	}

	return $ran;
}

add_filter( 'wpcpm_mentor_impact', static function () { return $GLOBALS['impact_answer']; } );

$impact = array(
	'source' => 'record', 'built' => gmmktime( 9, 0, 0, 12, 23, 2026 ),
	'mentors'   => array( 'active' => 119, 'countries' => 31, 'languages' => 21 ),
	'mentoring' => array( 'mentored' => 1167, 'now' => 739, 'graduates' => 437 ),
	'growth'    => array( 'months' => array( '2026-10', '2026-11', '2026-12' ), 'joined' => array( 7, 4, 6 ), 'cumulative' => array( 109, 113, 119 ) ),
	'teams'     => array( array( 'name' => 'Community', 'mentors' => 62 ), array( 'name' => 'R&D <b>"lab"</b>', 'mentors' => 5 ) ),
);

$GLOBALS['impact_answer'] = $impact;

$whole = wpcredits_test_block( 'wpcredits/mentor-impact-section', array( 'section' => 'growth' ) );
$odd   = '<div class="wpc-stats" data-mentor-growth="%s"><canvas class="wpc-mentor-growth"></canvas></div>';
$pages = array(
	'whole' => $whole, 'nolibs' => $whole, 'still' => $whole, 'badchart' => $whole . $whole,
	'bare'   => ( static function () use ( $impact ) { $GLOBALS['impact_answer'] = array( 'growth' => array( 'months' => array(), 'joined' => array(), 'cumulative' => array() ) ) + $impact; return wpcredits_test_block( 'wpcredits/mentor-impact-section', array( 'section' => 'growth' ) ); } )(),
	'broken' => sprintf( $odd, '{not json' ), 'shapeless' => sprintf( $odd, 'null' ), 'nomonths' => sprintf( $odd, esc_attr( '{"months":[],"joined":[],"cumulative":[]}' ) ),
	'stats'  => '<div class="wpc-stats" data-growth="' . esc_attr( '{"months":["2026-12"],"joined":[1],"graduated":[0],"cumulative":[1],"words":{"joined":"Joined","graduated":"Graduated","cumulative":"Cumulative joined","perMonth":"per month","runningTotal":"cumulative"}}' ) . '"><canvas class="wpct-growth"></canvas></div>',
	// The lists with no words beside them, as a page printed before the words travelled hands them over.
	'wordless' => sprintf( $odd, esc_attr( '{"months":["2026-12"],"joined":[1],"cumulative":[1]}' ) ),
);

// A page in another language: the words the server looked up, with what a translation may hold.
$GLOBALS['impact_answer'] = $impact;
$GLOBALS['translated']    = array( 'Joined' => 'Rejoint "ici" & l\'an <b>', 'Cumulative' => 'Total &amp; cumul', 'the title of a chart\'s axis: a count for each month' . "\4" . 'per month' => 'par mois', 'the title of a chart\'s axis: the running total' . "\4" . 'cumulative' => 'cumul' );
$pages['spoken']          = wpcredits_test_block( 'wpcredits/mentor-impact-section', array( 'section' => 'growth' ) );
$GLOBALS['translated']    = array();

// Not in the plan's list: a page that holds the stats page's chart and this one.
$pages['both'] = $pages['stats'] . $whole;

$ran = wpcredits_test_harness( 'mentor-impact-harness.js', $pages );

if ( ! $ran ) {
	exit( 1 );
}

$got = $ran['whole'];
ck( 'one chart, on the mentor growth canvas', array( count( $got['charts'] ), $got['charts'][0]['canvas'] ), array( 1, 'wpc-mentor-growth' ) );
ck( 'its labels and two series: bars for Joined, a line for the running total, each on its own axis', array( $got['charts'][0]['data']['labels'], array_column( $got['charts'][0]['data']['datasets'], 'label' ), array_column( $got['charts'][0]['data']['datasets'], 'data' ), array_column( $got['charts'][0]['data']['datasets'], 'type' ), array_column( $got['charts'][0]['data']['datasets'], 'yAxisID' ) ), array( array( '2026-10', '2026-11', '2026-12' ), array( 'Joined', 'Cumulative' ), array( array( 7, 4, 6 ), array( 109, 113, 119 ) ), array( 'bar', 'line' ), array( 'y', 'y1' ) ) );
ck( 'the brand and the muted color, the page\'s own legend, Inter, the chart filling its box', array( array_column( $got['charts'][0]['data']['datasets'], 'backgroundColor' ), $got['charts'][0]['options']['plugins']['legend']['display'], 0 === strpos( $got['charts'][0]['options']['scales']['x']['ticks']['font']['family'], 'Inter' ), $got['charts'][0]['options']['maintainAspectRatio'] ), array( array( '#3858e9', '#656a71' ), false, true, false ) );
ck( 'less motion asked for: the chart does not animate', array( array_key_exists( 'animation', $got['charts'][0]['options'] ), $ran['still']['charts'][0]['options']['animation'] ?? null ), array( false, false ) );
foreach ( array( 'bare' => 'no growth section', 'broken' => 'data that is not JSON', 'nolibs' => 'no library', 'shapeless' => 'data of another shape', 'nomonths' => 'no month', 'stats' => 'the stats page\'s own chart' ) as $page => $label ) {
	ck( $label . ': no chart, no error', array( $ran[ $page ]['charts'], $ran[ $page ]['error'] ), array( array(), null ) );
}
ck( 'a chart that fails does not stop the page, and the console says what failed', array( $ran['badchart']['error'], count( $ran['badchart']['logged'] ) ), array( null, 2 ) );

// Not in the plan's list: the rest of what the stats page's chart is given, the two scripts on one
// page, and the script's own text.
ck( 'the stats chart\'s axes and their words, its hairline and its type', array( $got['charts'][0]['options']['scales']['y']['title']['text'], $got['charts'][0]['options']['scales']['y1']['title']['text'], $got['charts'][0]['options']['scales']['y1']['position'], $got['charts'][0]['options']['scales']['y']['grid']['color'], $got['charts'][0]['options']['scales']['x']['ticks']['font'] ), array( 'per month', 'cumulative', 'right', '#ededed', array( 'family' => 'Inter, -apple-system, system-ui, "Segoe UI", Roboto, "Helvetica Neue", sans-serif', 'size' => 12 ) ) );
ck( 'a page with both charts: this script draws its own, once', array_column( $ran['both']['charts'], 'canvas' ), array( 'wpc-mentor-growth' ) );
$theirs = wpcredits_test_harness( 'stats-harness.js', array( 'whole' => $whole, 'both' => $pages['both'] ) );
ck( 'and the stats page\'s script draws its own, once, and nothing on this section alone', array( array_column( $theirs['both']['charts'] ?? array( array() ), 'canvas' ), $theirs['whole']['charts'] ?? null, $theirs['whole']['maps'] ?? null, isset( $theirs['whole'] ) ? $theirs['whole']['error'] : 'not run' ), array( array( 'wpct-growth' ), array(), array(), null ) );
// The two charts stay one chart: what this one is given is what the stats page's script gives its own,
// but for the series each draws.
$stats_chart = $theirs['both']['charts'][0] ?? array( 'options' => 'not run', 'data' => array( 'datasets' => array( array(), array(), array() ) ) );
$unnamed     = static function ( array $set ) { return array_diff_key( $set, array( 'label' => 1, 'data' => 1 ) ); };
ck( 'the stats chart\'s options, whole, and its bars and its line as it draws them', array( $got['charts'][0]['options'] === $stats_chart['options'], $unnamed( $got['charts'][0]['data']['datasets'][0] ) === $unnamed( $stats_chart['data']['datasets'][0] ), $unnamed( $got['charts'][0]['data']['datasets'][1] ) === $unnamed( $stats_chart['data']['datasets'][2] ) ), array( true, true, true ) );
// A series with a lower order is drawn later: the line and its points lie over the bars where they meet.
ck( 'the line is drawn over the bars', array_map( static function ( $set ) { return $set['order'] ?? null; }, $got['charts'][0]['data']['datasets'] ), array( 1, 0 ) );
$spoken = $ran['spoken']['charts'][0] ?? array( 'data' => array( 'datasets' => array() ), 'options' => array( 'scales' => array( 'y' => array( 'title' => array() ), 'y1' => array( 'title' => array() ) ) ) );
ck( 'a page in another language: the series\' names and the axes\' titles are its words, whole', array( array_column( $spoken['data']['datasets'], 'label' ), $spoken['options']['scales']['y']['title']['text'] ?? null, $spoken['options']['scales']['y1']['title']['text'] ?? null, $spoken['options']['scales']['y']['title']['display'] ?? null ), array( array( 'Rejoint "ici" & l\'an <b>', 'Total &amp; cumul' ), 'par mois', 'cumul', true ) );
$wordless = $ran['wordless']['charts'][0] ?? array( 'data' => array( 'datasets' => array( array( 'label' => 'not run' ) ) ), 'options' => array( 'scales' => array( 'y' => array( 'title' => array() ), 'y1' => array( 'title' => array() ) ) ) );
ck( 'lists with no words beside them: the chart is drawn, no series named, no title on an axis, no error', array( count( $ran['wordless']['charts'] ?? array() ), array_column( $wordless['data']['datasets'], 'label' ), $wordless['options']['scales']['y']['title']['display'] ?? null, $wordless['options']['scales']['y1']['title']['display'] ?? null, isset( $ran['wordless'] ) ? $ran['wordless']['error'] : 'not run' ), array( 1, array(), false, false, null ) );
$script = (string) file_get_contents( WPCREDITS_THEME_DIR . 'assets/js/mentor-impact.js' );
ck( 'the script holds none of the chart\'s words', preg_match( '/[\'"](?:per month|cumulative|Joined|Graduated|Cumulative(?: joined)?)[\'"]/', $script ), 0 );
ck( 'the script names its own attribute and canvas, never the stats page\'s, and holds no dash that is not a hyphen', array( substr_count( $script, '\'data-mentor-growth\'' ), substr_count( $script, '\'.wpc-mentor-growth\'' ), strpos( $script, 'data-growth' ), strpos( $script, 'wpct-growth' ), preg_match( '/[\x{2013}\x{2014}]/u', $script ) ), array( 1, 1, false, false, 0 ) );

echo "\n" . ( $total - $fail ) . '/' . $total . " checks passed\n";

exit( $fail ? 1 : 0 );
