<?php
/**
 * Runs the stats page's script (assets/js/stats.js) in node, on the growth and map sections as the
 * theme draws them.
 *
 * Run from the theme root:  php bin/test-stats-js.php
 *
 * The pages are what the block prints for a made-up answer (every school and city is invented or a
 * plain place name). They are handed to bin/js/stats-harness.js on stdin, which runs the script with
 * stand-ins for Chart.js and Leaflet and prints what each was given as JSON, checked here.
 *
 * The script of the table under a growth chart (assets/js/stats-figures.js) is run the same way, by
 * bin/js/stats-figures-harness.js, on the table the theme prints.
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
	echo "skip the stats page's script was not run: node is not on the path\n";
	exit( 0 );
}

if ( ! function_exists( 'wp_register_script' ) ) {
	function wp_register_script( $handle, $src, $deps = array(), $ver = false, $args = array() ) { return true; }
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

add_filter( 'wpcpm_program_stats', static function () { return $GLOBALS['stats_answer']; } );

$stats = array(
	'source' => 'record', 'built' => gmmktime( 9, 0, 0, 12, 23, 2026 ),
	'scale'  => array( 'in_program' => 765, 'joined' => 1203, 'countries' => 3 ),
	'growth' => array( 'months' => array( '2026-10', '2026-11', '2026-12' ), 'joined' => array( 2, 6, 1 ), 'graduated' => array( 0, 1, 0 ), 'cumulative' => array( 2, 8, 9 ) ),
	'map'    => array(
		'markers' => array(
			array( 'city' => 'Madrid', 'country' => 'Spain', 'lat' => 40.4168, 'lng' => -3.7038, 'institutions' => array( 'Example University', 'Sample College' ) ),
			array( 'city' => 'Lyon', 'country' => 'France', 'lat' => 45.764, 'lng' => 4.8357, 'institutions' => array( 'School <script>alert(1)</script> & Co' ) ),
		),
		'skipped' => array(),
	),
	'field_of_study' => array(),
	'produce'  => array( 'first_contributions' => 0, 'sites' => 0, 'teams' => 0 ),
	'outcomes' => array( 'graduates' => 0, 'graduated_pct' => null, 'impact' => null, 'recommend_pct' => null, 'keep_pct' => null, 'repeat_pct' => null, 'repeat_total' => 0 ),
);

function wpcredits_test_sections( array $answer ) {
	$GLOBALS['stats_answer'] = $answer;

	return wpcredits_test_block( 'wpcredits/stats-section', array( 'section' => 'growth' ) )
		. wpcredits_test_block( 'wpcredits/stats-section', array( 'section' => 'map' ) );
}

$whole  = wpcredits_test_sections( $stats );
$quiet  = wpcredits_test_sections( array( 'growth' => array( 'months' => array(), 'joined' => array(), 'graduated' => array(), 'cumulative' => array() ) ) + $stats );
$inside = '<canvas class="wpct-growth"></canvas></div><div class="wpc-stats" data-markers="%2$s"><div class="wpct-map"></div></div>';
$odd    = '<div class="wpc-stats" data-growth="%1$s">' . $inside;

// One city and country with markup and a quote character in them.
$hostile                              = $stats;
$hostile['map']['markers']            = array( array( 'city' => 'Made <b>"Up"</b>', 'country' => 'No<i>where</i> & "Co"' ) + $stats['map']['markers'][0] );
$good   = array( 'city' => 'Lyon', 'country' => 'France', 'lat' => 45.764, 'lng' => 4.8357, 'institutions' => array( 'Sample College' ) );
$json   = static function ( $part ) { return esc_attr( json_encode( $part ) ); };
$growth = $json( $stats['growth'] );
$pages  = array(
	'whole'     => $whole,
	'bare'      => $quiet,
	'broken'    => sprintf( $odd, '{not json', '{not json' ),
	'nolibs'    => $whole,
	'still'     => $whole,
	'shapeless' => sprintf( $odd, 'null', '{}' ),
	'hostile'   => wpcredits_test_sections( $hostile ),
	'oddmarker' => sprintf( $odd, $growth, $json( array( null, array( 'city' => 'X' ), array( 'institutions' => 'X' ) + $good, array( 'lat' => '45' ) + $good, array( 'lng' => null ) + $good, $good ) ) ),
	'badmap'    => sprintf( $odd, $growth, $json( array( null, 7, 'X' ) ) ),
	'badchart'  => $whole,
	// The lists with no words beside them, as a page printed before the words travelled hands them over.
	'wordless'  => sprintf( $odd, $growth, $json( array() ) ),
);

// A page in another language: the words the server looked up, with what a translation may hold.
$GLOBALS['translated'] = array( 'Joined' => 'Rejoint "ici" & l\'an <b>', 'Graduated' => 'Diplômés', 'Cumulative joined' => 'Total &amp; cumul', 'the title of a chart\'s axis: a count for each month' . "\4" . 'per month' => 'par mois', 'the title of a chart\'s axis: the running total' . "\4" . 'cumulative' => 'cumul' );
$pages['spoken']       = wpcredits_test_sections( $stats );
$GLOBALS['translated'] = array();

$pipes   = array();
$process = proc_open(
	escapeshellarg( wpcredits_node() ) . ' ' . escapeshellarg( __DIR__ . '/js/stats-harness.js' ) . ' ' . escapeshellarg( WPCREDITS_THEME_DIR ),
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
	echo "FAIL the harness did not run\n" . $errors;
	exit( 1 );
}

$got    = $ran['whole'];
$bare   = $ran['bare'];
$broken = $ran['broken'];

ck( 'one chart on the growth canvas', count( $got['charts'] ), 1 );
ck( 'its labels and three series', array( $got['charts'][0]['data']['labels'], array_column( $got['charts'][0]['data']['datasets'], 'label' ), array_column( $got['charts'][0]['data']['datasets'], 'data' ) ), array( array( '2026-10', '2026-11', '2026-12' ), array( 'Joined', 'Graduated', 'Cumulative joined' ), array( array( 2, 6, 1 ), array( 0, 1, 0 ), array( 2, 8, 9 ) ) ) );
ck( 'the brand, the ink and the muted color', array_column( $got['charts'][0]['data']['datasets'], 'backgroundColor' ), array( '#3858e9', '#1e1e1e', '#656a71' ) );
ck( 'bars by the month, a line for the total, each on its own axis', array( $got['charts'][0]['canvas'], array_column( $got['charts'][0]['data']['datasets'], 'type' ), array_column( $got['charts'][0]['data']['datasets'], 'yAxisID' ), $got['charts'][0]['options']['scales']['y']['title']['text'], $got['charts'][0]['options']['scales']['y1']['title']['text'] ), array( 'wpct-growth', array( 'bar', 'bar', 'line' ), array( 'y', 'y', 'y1' ), 'per month', 'cumulative' ) );
// A series with a lower order is drawn later: the line and its points lie over the bars where they meet.
ck( 'the line is drawn over the bars', array_map( static function ( $set ) { return $set['order'] ?? null; }, $got['charts'][0]['data']['datasets'] ), array( 1, 1, 0 ) );
// The words a reader meets on the canvas, the series' names in a tooltip and the two axes' titles, are
// the page's own, handed over with the lists.
$spoken = $ran['spoken']['charts'][0] ?? array( 'data' => array( 'datasets' => array() ), 'options' => array( 'scales' => array( 'y' => array( 'title' => array() ), 'y1' => array( 'title' => array() ) ) ) );
ck( 'a page in another language: the series\' names and the axes\' titles are its words, whole', array( array_column( $spoken['data']['datasets'], 'label' ), $spoken['options']['scales']['y']['title'], $spoken['options']['scales']['y1']['title'] ), array( array( 'Rejoint "ici" & l\'an <b>', 'Diplômés', 'Total &amp; cumul' ), array( 'display' => true, 'text' => 'par mois', 'color' => '#656a71', 'font' => array( 'family' => 'Inter, -apple-system, system-ui, "Segoe UI", Roboto, "Helvetica Neue", sans-serif', 'size' => 12 ) ), array( 'display' => true, 'text' => 'cumul', 'color' => '#656a71', 'font' => array( 'family' => 'Inter, -apple-system, system-ui, "Segoe UI", Roboto, "Helvetica Neue", sans-serif', 'size' => 12 ) ) ) );
$script = (string) file_get_contents( WPCREDITS_THEME_DIR . 'assets/js/stats.js' );
ck( 'the script holds none of the chart\'s words', preg_match( '/[\'"](?:per month|cumulative|Joined|Graduated|Cumulative(?: joined)?)[\'"]/', $script ), 0 );
$wordless = $ran['wordless']['charts'][0] ?? array( 'data' => array( 'datasets' => array( array( 'label' => 'not run' ) ) ), 'options' => array( 'scales' => array( 'y' => array( 'title' => array() ), 'y1' => array( 'title' => array() ) ) ) );
ck( 'lists with no words beside them: the chart is drawn, no series named, no title on an axis, no error', array( count( $ran['wordless']['charts'] ?? array() ), array_column( $wordless['data']['datasets'], 'label' ), $wordless['options']['scales']['y']['title']['display'] ?? null, $wordless['options']['scales']['y1']['title']['display'] ?? null, isset( $ran['wordless'] ) ? $ran['wordless']['error'] : 'not run' ), array( 1, array(), false, false, null ) );
ck( 'the chart fills its box, with the page\'s own legend and Inter', array( $got['charts'][0]['options']['maintainAspectRatio'], $got['charts'][0]['options']['plugins']['legend']['display'], $got['charts'][0]['options']['scales']['x']['ticks']['font'] ), array( false, false, array( 'family' => 'Inter, -apple-system, system-ui, "Segoe UI", Roboto, "Helvetica Neue", sans-serif', 'size' => 12 ) ) );
ck( 'less motion asked for: the chart does not animate', array( array_key_exists( 'animation', $got['charts'][0]['options'] ), $ran['still']['charts'][0]['options']['animation'] ?? null ), array( false, false ) );

ck( 'one map, on OpenStreetMap\'s tiles', array( count( $got['maps'] ), $got['tiles'][0]['url'] ), array( 1, 'https://tile.openstreetmap.org/{z}/{x}/{y}.png' ) );
ck( 'the map\'s view, its attribution and its zoom', array( $got['maps'][0], $got['tiles'][0]['options'] ), array( array( 'element' => 'wpct-map', 'options' => array( 'scrollWheelZoom' => false, 'zoomControl' => true ), 'center' => array( 30, 10 ), 'zoom' => 2 ), array( 'attribution' => '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors', 'maxZoom' => 19 ) ) );
ck( 'a marker a city, numbered when it holds more than one school', array( $got['markers'][0]['latlng'], $got['markers'][0]['html'] ), array( array( 40.4168, -3.7038 ), '<div class="wpct-marker">2</div>' ) );
ck( 'the two icons\' sizes and anchors', array_map( static function ( $m ) { return array( $m['className'], $m['html'], $m['iconSize'], $m['iconAnchor'], $m['popupAnchor'] ); }, $got['markers'] ), array( array( 'wp-marker', '<div class="wpct-marker">2</div>', array( 32, 32 ), array( 16, 16 ), array( 0, -18 ) ), array( 'wp-marker', '<div class="wpct-marker"></div>', array( 28, 28 ), array( 14, 14 ), array( 0, -16 ) ) ) );
ck( 'a school\'s name is text in the popup', $got['popups'][1], '<h4>Lyon, France</h4><ul><li>School &lt;script&gt;alert(1)&lt;/script&gt; &amp; Co</li></ul>' );
ck( 'popups 280 wide, and the map measured again after 200ms', array( $got['maxWidths'], $got['delays'], $got['resized'], $got['error'] ), array( array( 280, 280 ), array( 200 ), 1, null ) );

ck( 'no growth data: no chart, no error', array( $bare['charts'], $bare['error'] ), array( array(), null ) );
ck( 'and the map is drawn all the same', count( $bare['maps'] ), 1 );
ck( 'data that is not JSON: no chart, no map, no error', array( $broken['charts'], $broken['maps'], $broken['error'] ), array( array(), array(), null ) );
ck( 'neither library: no chart, no map, no error', array( $ran['nolibs']['charts'], $ran['nolibs']['maps'], $ran['nolibs']['error'] ), array( array(), array(), null ) );
ck( 'data of another shape: no chart, no map, no error', array( $ran['shapeless']['charts'], $ran['shapeless']['maps'], $ran['shapeless']['error'] ), array( array(), array(), null ) );
ck( 'a city and a country are text in the popup', $ran['hostile']['popups'], array( '<h4>Made &lt;b&gt;"Up"&lt;/b&gt;, No&lt;i&gt;where&lt;/i&gt; &amp; "Co"</h4><ul><li>Example University</li><li>Sample College</li></ul>' ) );
ck( 'markers that are none are passed over, the good one is drawn, no error', array( array_column( $ran['oddmarker']['markers'], 'latlng' ), count( $ran['oddmarker']['popups'] ), $ran['oddmarker']['resized'], $ran['oddmarker']['error'], $ran['oddmarker']['logged'] ), array( array( array( 45.764, 4.8357 ) ), 1, 1, null, array() ) );
ck( 'the map\'s data unusable: the growth chart is drawn all the same, no error', array( count( $ran['badmap']['charts'] ), $ran['badmap']['markers'], $ran['badmap']['error'], $ran['badmap']['logged'] ), array( 1, array(), null, array() ) );
ck( 'a chart that fails: the map after it is drawn, and the console says what failed', array( count( $ran['badchart']['maps'] ), count( $ran['badchart']['markers'] ), $ran['badchart']['error'], $ran['badchart']['logged'] ), array( 1, 2, null, array( 'the chart failed' ) ) );

/* ---- the table's own script ---- */

/**
 * Run a harness of bin/js/ on the pages.
 *
 * @param string $harness The harness's file name.
 * @param array  $pages   Name => markup.
 * @return array What the harness recorded for each page; empty when it did not run, after saying why.
 */
function wpcredits_test_run( $harness, array $pages ) {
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

// The frame of the table under a chart (assets/js/stats-figures.js). Where the table is wider than its
// frame the script marks the frame, and the stylesheet draws each month as a block (assets/css/stats.css):
// nothing is cut off at the frame's edge and nothing moves sideways. The server prints the frame as a
// stop of the keyboard, for a reader without the script, whose table moves sideways. With the script
// the stop is left only where something is still wider than the frame: a stop that moves nothing only
// draws a ring. The frames' widths are the harness's, by each page's name
// (bin/js/stats-figures-harness.js).
$table   = wpcredits_stats_figures_html( 'Students joining, month by month', array( '2026-05' ), array( array( 'Joined', array( 3 ) ) ) );
$stories = array_fill_keys( array( 'fits', 'wide', 'onepixel', 'folded', 'resized', 'tablegrows', 'stillwide', 'latefont', 'quietfont', 'eagerfont', 'focused', 'noobserver' ), $table ) + array( 'two' => $table . $table, 'none' => '<div class="wpc-stats"></div>' );
$told    = wpcredits_test_run( 'stats-figures-harness.js', $stories );
$at      = static function ( $page, $key = 'after' ) use ( $told ) {
	return isset( $told[ $page ] ) && array_key_exists( $key, $told[ $page ] ) ? $told[ $page ][ $key ] : 'not run';
};

ck( 'the server prints the frame as a stop of the keyboard, for a reader without the script', $at( 'fits', 'printed' ), array( '0' ) );
ck( 'the whole table fits in its frame: it stays a table, and the frame is no stop of the keyboard', array( $at( 'fits', 'blocks' ), $at( 'fits' ) ), array( array( array( false ) ), array( array( null ) ) ) );
ck( 'the table is wider than its frame: each month is drawn as a block, and with nothing left to move the frame is no stop', array( $at( 'wide', 'blocks' ), $at( 'wide' ) ), array( array( array( true ) ), array( array( null ) ) ) );
ck( 'one pixel over is a table that does not fit: blocks, and no stop', array( $at( 'onepixel', 'blocks' ), $at( 'onepixel' ) ), array( array( array( true ) ), array( array( null ) ) ) );
ck( 'folded, there is nothing to measure; opened on a narrow screen, the months are blocks; folded again, the mark is gone', array( $at( 'folded', 'blocks' ), $at( 'folded' ) ), array( array( array( false ), array( true ), array( false ) ), array( array( null ), array( null ), array( null ) ) ) );
ck( 'a fold is watched by its open attribute and nothing else of it, so an opened fold is measured before it is first drawn: the toggle event comes a task later, after a table cut off at its frame may have been drawn', $at( 'folded', 'fold' ), array( array( 'attributes' => true, 'attributeFilter' => array( 'open' ) ) ) );
ck( 'a window made wider and narrower again: the table comes back and goes, measured each time as a table', array( $at( 'resized', 'blocks' ), $at( 'resized' ) ), array( array( array( true ), array( false ), array( true ) ), array( array( null ), array( null ), array( null ) ) ) );
ck( 'a change of size is answered at the browser\'s next frame, not inside the observer\'s own call, which would be reported as a loop', $at( 'resized', 'inside' ), array( array( true ), array( false ) ) );
ck( 'a table that grows in a frame that keeps its width: blocks, because the table is watched too', array( $at( 'tablegrows', 'blocks' ), $at( 'tablegrows', 'observed' ) ), array( array( array( false ), array( true ) ), array( 'frame', 'table' ) ) );
ck( 'blocks that are still wider than the frame: the stop stays, so they can be moved', array( $at( 'stillwide', 'blocks' ), $at( 'stillwide' ) ), array( array( array( true ) ), array( array( '0' ) ) ) );
ck( 'a typeface that arrives late and narrower: the months were blocks, the table now fits and comes back, though no watched size changed', array( $at( 'latefont', 'blocks' ), $at( 'latefont' ) ), array( array( array( true ), array( false ) ), array( array( null ), array( null ) ) ) );
ck( 'a browser that tells of a late typeface by no event: each typeface the page names is asked once for its own word that it has arrived, and told what to do if it fails, however often the table is measured; when they arrive together the table is measured once, at the browser\'s next frame', array( $at( 'quietfont', 'blocks' ), $at( 'quietfont', 'waits' ), $at( 'quietfont', 'asks' ), $at( 'quietfont', 'excused' ), $at( 'quietfont', 'frames' ), $at( 'quietfont', 'inside' ) ), array( array( array( true ), array( true ), array( false ), array( false ) ), array( 2, 2, 0, 0 ), 2, 2, array( 1 ), array( array( true ) ) ) );
ck( 'typefaces that have arrived already and say so at once are asked once each and no more: nothing that measures the table asks again, so the script cannot keep itself busy', array( $at( 'eagerfont', 'asks' ), $at( 'eagerfont', 'blocks' ), $at( 'eagerfont', 'error' ) ), array( 2, array( array( true ), array( true ) ), null ) );
ck( 'the stop is not taken from under the keyboard: it goes when the keyboard leaves the frame', array( $at( 'focused' ), $at( 'focused', 'blocks' ) ), array( array( array( '0' ), array( '0' ), array( null ) ), array( array( true ), array( false ), array( false ) ) ) );
ck( 'a browser that cannot watch a size: the table and its frame stay as the server printed them, no error', array( $at( 'noobserver' ), $at( 'noobserver', 'blocks' ), $at( 'noobserver', 'error' ) ), array( array( array( '0' ) ), array( array( false ) ), null ) );
ck( 'two tables on one page: each by its own widths', array( $at( 'two', 'blocks' ), $at( 'two' ) ), array( array( array( false, true ) ), array( array( null, null ) ) ) );
ck( 'a page with no table: nothing is done, no error', array( $at( 'none' ), $at( 'none', 'error' ) ), array( array( array() ), null ) );
ck( 'no story ends in an error, in a browser that tells of its typefaces and in one that does not', $told ? array_filter( array_column( $told, 'error' ) ) : 'not run', array() );
$figures = is_file( WPCREDITS_THEME_DIR . 'assets/js/stats-figures.js' ) ? (string) file_get_contents( WPCREDITS_THEME_DIR . 'assets/js/stats-figures.js' ) : '';
ck( 'the script names the frame by its class, once, and holds no dash that is not a hyphen', array( substr_count( $figures, '\'.chart-figures-scroll\'' ), preg_match( '/[\x{2013}\x{2014}]/u', $figures ) ), array( 1, 0 ) );
ck( 'the script holds none of the table\'s words: a count\'s name comes from its cell', preg_match( '/[\'"](?:Month|Joined|Graduated|Cumulative(?: joined)?)[\'"]/', $figures ), 0 );

echo "\n" . ( $total - $fail ) . '/' . $total . " checks passed\n";

exit( $fail ? 1 : 0 );
