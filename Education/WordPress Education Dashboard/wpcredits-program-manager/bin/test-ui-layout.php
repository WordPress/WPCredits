<?php
/**
 * The layout harness's page carries what WordPress prints from the theme's theme.json (bin/ui/layout/).
 *
 * Run from the plugin root:  php bin/test-ui-layout.php
 *
 * What each block pins, and why:
 *
 * - **The fixture is there and is WordPress's**: global-styles.css, block-library.css and global-styles.json
 *   sit beside the harness, written by refresh-global-styles.mjs; the global styles hold the presets as
 *   variables on :root, the body's element styles and the theme's button and link looks; the record names a
 *   theme.json's sha256, WordPress's version and the refresh command.
 * - **The refresh only reads the copy**: global-styles.php stops on any query that is not a read and refuses a
 *   persistent object cache, and refresh-global-styles.mjs pipes it to `eval-file -` with the copy's theme left
 *   out, so the copy's own theme.json is never the one printed.
 * - **The page, for a theme folder it is given** (a stand-in theme in this run's temporary directory, with
 *   the committed fixture's sheets and a record made for its theme.json): the fixture's sheets are linked
 *   after the plugin's render sheets and before the theme's style.css, hub.css last; the body carries the
 *   Institution Dashboard page's classes and the cases sit in the template's wrappers.
 * - **A stale or missing fixture stops the page** with the refresh command in its words.
 * - **In Chrome**, a theme button in a drawing computes to theme.json's button look as the fixture prints it
 *   (background, text color, corners, padding, weight, no underline) and a link to its link color. A machine
 *   without node, Playwright or Chrome gets one `skip` line for that part.
 * - **The head beside a school's site icon** (1.123.97), on `render_head()`'s own markup as the dashboard suite keeps
 *   it, at main 960 and 358: the icon drawn (the icon in the first column, the copy in the second), the icon refused
 *   (it takes itself off the page, and the copy, alone in a head that keeps the logo's two columns, is as wide as the
 *   head) and no icon at all. The check answers the icon's address itself.
 * - **The search field of the bar**, on the filter suite's kept bars, measured at main 960, 800, 358 and 288: the button
 *   beside the box with their bottoms level and 12px between them, or 12px under it at its own width where the words
 *   are long; the label 6px over the box; the box 320px from main 800 up and filling its line under it.
 * - **No control in a fold's head** (WCAG 4.1.2), on every page a suite keeps: a `<summary>` is a button itself, so a
 *   link, a button or a field in it is one control in another, and a screen reader may never say the inner one. What
 *   belongs to the row stands beside the summary: a student's name and a mentor's Add a note, drawn where the head keeps
 *   their room, each a target of 24px (WCAG 2.5.8).
 *
 * Nothing here touches a site, Docker or the network.
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/temp-dir.php';

$root   = dirname( __DIR__ );
$layout = $root . '/bin/ui/layout';

$fail = 0;
function ck( $l, $a, $e = true ) {
	global $fail;
	$ok = $a === $e;
	if ( ! $ok ) {
		$fail++;
	}
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $l . "\n";
	if ( ! $ok ) {
		echo '       exp: ' . var_export( $e, true ) . '  got: ' . var_export( $a, true ) . "\n";
	}
}

function read_layout( $path ) {
	return is_file( $path ) ? (string) file_get_contents( $path ) : '';
}

/** What a reader can press or type in inside a page's `<summary>`s, each as its tag, its class and its words. */
function controls_in_summaries( $html ) {
	$found = array();
	preg_match_all( '#<summary\b[^>]*>(.*?)</summary>#s', (string) $html, $heads );
	foreach ( $heads[1] as $head ) {
		preg_match_all( '#<(a(?=[^>]*\shref)|button|select|textarea|input(?![^>]*\stype="hidden")|[a-z0-9]+(?=[^>]*\s(?:tabindex="\d|contenteditable|role="(?:button|link|checkbox|switch|tab)")))\b([^>]*)>([^<]*)#', $head, $controls, PREG_SET_ORDER );
		foreach ( $controls as $control ) {
			$class   = preg_match( '/\sclass="([^"]*)"/', $control[2], $m ) ? '.' . implode( '.', preg_split( '/\s+/', trim( $m[1] ) ) ) : '';
			$found[] = $control[1] . $class . ' "' . trim( $control[3] ) . '"';
		}
	}
	return array_values( array_unique( $found ) );
}

/** A #rrggbb color as Chrome computes it, rgb(r, g, b). */
function rgb_of( $hex ) {
	$hex = ltrim( trim( (string) $hex ), '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	return 6 === strlen( $hex ) ? sprintf( 'rgb(%d, %d, %d)', hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) ) : '';
}

// The environment override is local to the report-card drawing.
$node_options = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );
if ( '' !== $node_options ) {
	$option_script = wpcpm_test_temp_dir() . 'live-options.mjs';
	file_put_contents( $option_script, "import { reportCardLive } from " . json_encode( $layout . '/run.mjs' ) . ";\nconsole.log(JSON.stringify(['mentor','student','mentor/students','administrator','sponsor'].map(s => reportCardLive(s, {WPCPM_LAYOUT_LIVE:'1'}))));\nconsole.log(JSON.stringify(['mentor','student'].map(s => reportCardLive(s, {}))));\nconsole.log(JSON.stringify(['mentor','student'].map(s => reportCardLive(s, {WPCPM_LAYOUT_LIVE:'true'}))));" );
	$option_lines = array();
	exec( escapeshellarg( $node_options ) . ' ' . escapeshellarg( $option_script ) . ' 2>&1', $option_lines, $option_status );
	ck( 'the live override selects only the two report-card surfaces and requires 1', array( $option_status, $option_lines ), array( 0, array( '[true,true,true,false,false]', '[false,false]', '[false,false]' ) ) );
}

// The reader of summaries finds each kind of control in one, and nothing beside one.
ck( 'what can be pressed or typed in inside a <summary> is found, and only that', array(
	controls_in_summaries( '<summary class="h"><a class="x y" href="/">Ada Example</a> 2026</summary><p><a href="/">Beside</a></p>' ),
	controls_in_summaries( '<summary>A <button type="button">Go</button><input type="text"><select><option>1</option></select><textarea></textarea><span tabindex="0">B</span></summary>' ),
	controls_in_summaries( '<a href="/">Ada Example</a><details><summary><span>Ada Example</span><abbr>A</abbr><input type="hidden" name="n"><a id="anchor"></a></summary><a href="/">In the body</a></details>' ),
), array(
	array( 'a.x.y "Ada Example"' ),
	array( 'button "Go"', 'input ""', 'select ""', 'textarea ""', 'span "B"' ),
	array(),
) );

// ------------------------------------------------------------------ the fixture
echo "--- the fixture\n";
$gs     = read_layout( "$layout/global-styles.css" );
$lib    = read_layout( "$layout/block-library.css" );
$source = json_decode( read_layout( "$layout/global-styles.json" ), true );
ck( 'global-styles.css, block-library.css and global-styles.json are there', array( '' !== $gs, '' !== $lib, is_array( $source ) ), array( true, true, true ) );
$source = is_array( $source ) ? $source : array();
ck( 'the record names a theme.json sha256', 1 === preg_match( '/^[0-9a-f]{64}$/', (string) ( $source['theme_json_sha256'] ?? '' ) ) );
ck( 'and the WordPress version it was printed by', 1 === preg_match( '/^\d+\.\d+/', (string) ( $source['wordpress'] ?? '' ) ) );
ck( 'and the command that refreshes it', (string) ( $source['made_by'] ?? '' ), 'WPCPM_THEME_DIR=<theme folder> node bin/ui/layout/refresh-global-styles.mjs' );
ck( 'and the core blocks the page renders: the template parts, the main group, the post content', (array) ( $source['blocks'] ?? array() ), array( 'core/template-part', 'core/group', 'core/post-content' ) );
$var = static function ( $name ) use ( $gs ) {
	return preg_match( '/--wp--preset--' . preg_quote( $name, '/' ) . ':\s*([^;]+);/', $gs, $m ) ? trim( $m[1] ) : '';
};
$preset_color = static function ( $value ) use ( $var ) {
	return preg_match( '/^var\(--wp--preset--color--([a-z0-9-]+)\)$/', trim( (string) $value ), $m ) ? $var( 'color--' . $m[1] ) : (string) $value;
};
ck( 'the global styles put the presets on :root as variables', 1 === preg_match( '/:root\{--wp--preset--/', $gs ) && '' !== $var( 'color--brand' ) && '' !== $var( 'font-family--system' ) );
ck( 'the body\'s element styles are there: its font, color and background from presets', 1 === preg_match( '/body\{[^}]*background-color: var\(--wp--preset--color--[a-z-]+\);[^}]*color: var\(--wp--preset--color--[a-z-]+\);[^}]*font-family: var\(--wp--preset--font-family--[a-z-]+\);/', $gs ) );
$button = preg_match( '/:root :where\(\.wp-element-button, \.wp-block-button__link\)\{([^}]*)\}/', $gs, $bm ) ? $bm[1] : '';
$decl   = static function ( $rule, $prop ) {
	return preg_match( '/(?:^|;)' . preg_quote( $prop, '/' ) . ':\s*([^;]+)/', $rule, $m ) ? trim( $m[1] ) : '';
};
ck( 'the theme\'s button look is there, on .wp-element-button and .wp-block-button__link', '' !== $button && '' !== $decl( $button, 'background-color' ) );
$link = preg_match( '/(?:^|\})a:where\(:not\(\.wp-element-button\)\)\{color: ([^;]+);\}/', $gs, $lm ) ? $lm[1] : '';
ck( 'and the link color', '' !== $link );
ck( 'the block library\'s shared sheet is there, as a page loading block assets separately prints it (common.css)', 1 === preg_match( '#/\* wp-block-library: [^*]*/common(\.min)?\.css \*/#', $lib ) );
ck( 'neither sheet is edited by hand: each names its writer', array( 0 === strpos( $gs, '/* Written by bin/ui/layout/refresh-global-styles.mjs' ), 0 === strpos( $lib, '/* Written by bin/ui/layout/refresh-global-styles.mjs' ) ), array( true, true ) );

// ------------------------------------------------------------------ the refresh only reads
echo "--- the refresh only reads the copy\n";
$php     = read_layout( "$layout/global-styles.php" );
$refresh = read_layout( "$layout/refresh-global-styles.mjs" );
ck( 'global-styles.php stops on any query that is not a read', false !== strpos( $php, "preg_match( '/^\\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\\b/i', (string) \$query )" ) && false !== strpos( $php, 'exit( 3 );' ) );
ck( 'and refuses a persistent object cache', false !== strpos( $php, 'if ( wp_using_ext_object_cache() ) {' ) );
// Its code without its comments, which name the functions it does not call.
$php_code = '';
foreach ( token_get_all( $php ) as $tok ) {
	// Below PHP 8.0 a line comment's token holds its line's end: keep it, so no two lines join.
	$php_code .= is_array( $tok ) ? ( in_array( $tok[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ? ( "\n" === substr( $tok[1], -1 ) ? "\n" : '' ) : $tok[1] ) : $tok;
}
ck( 'and its code sets no transient, theme mod or option, writes no post and opens no file for writing', 0 === preg_match( '/\b(set_transient|set_site_transient|set_theme_mod|update_option|add_option|wp_insert_post|wp_update_post|file_put_contents|fopen|gutenberg_add_global_styles_for_blocks|wp_get_custom_css_post|wp_get_custom_css)\s*\(/', $php_code ) );
ck( 'refresh-global-styles.mjs pipes it to eval-file - with the copy\'s theme and every plugin but Gutenberg left out', false !== strpos( $refresh, "['eval-file', '-', '--skip-themes', '--skip-plugins=' + plugins.join(',')]" ) && false !== strpos( $refresh, "n !== 'gutenberg'" ) );
ck( 'and finds the copy\'s WP-CLI through WPCPM_DOCKER, with the home folder\'s default', false !== strpos( $refresh, "process.env.WPCPM_DOCKER || join(homedir(), 'Projects/wpcredits-docker')" ) );
ck( 'and stops on a theme with style variation partials, which it does not cover', false !== strpos( $refresh, "existsSync(join(themeDir, 'styles'))" ) );

// ------------------------------------------------------------------ every kept case names its surface
echo "--- every kept case names its surface\n";
$keep_dir = wpcpm_test_temp_dir() . 'keep/';
mkdir( $keep_dir, 0700, true );
$keep_code = "<?php\nwpcpm_layout_keep( 'plain', '<p>x</p>' );\nwpcpm_layout_keep( 'named', '<p>y</p>', 'administrator' );\n";
$kept      = array();
foreach ( array( 'test-institution-standin.php', 'test-other-standin.php' ) as $keep_file ) {
	file_put_contents( $keep_dir . $keep_file, $keep_code );
	$keep_out = $keep_dir . $keep_file . '.json';
	exec( 'WPCPM_LAYOUT_OUT=' . escapeshellarg( $keep_out ) . ' ' . escapeshellarg( PHP_BINARY ) . ' -d auto_prepend_file=' . escapeshellarg( $layout . '/dump.php' ) . ' ' . escapeshellarg( $keep_dir . $keep_file ) . ' 2>&1' );
	$kept[ $keep_file ] = json_decode( read_layout( $keep_out ), true );
}
ck( 'a case kept with a surface keeps it', $kept['test-other-standin.php']['named'] ?? null, array( 'html' => '<p>y</p>', 'surface' => 'administrator' ) );
ck( 'one kept without, by a suite whose every drawing is the Institution Dashboard\'s, is the Institution Dashboard\'s', $kept['test-institution-standin.php']['plain']['surface'] ?? null, 'institution' );
ck( 'and by any other suite, keeps none', $kept['test-other-standin.php']['plain']['surface'] ?? null, '' );
$suite_line = <<<'PHPLINE'
		if ( preg_match( '/^test-institutions?-[a-z0-9-]+\.php$/', $file ) || in_array( $file, array( 'test-semester-report.php', 'test-sponsor-event-list.php', 'test-parts-file.php' ), true ) ) {
PHPLINE;
ck( 'the suites dump.php names are the Institution Dashboard\'s own, the Semester reports card, its Events view and the agreement\'s file box', false !== strpos( read_layout( $layout . '/dump.php' ), $suite_line ) );
$node_bin = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );
if ( '' !== $node_bin ) {
	$legacy = $keep_dir . 'legacy.json';
	file_put_contents( $legacy, json_encode( array( 'old' => '<p>x</p>', 'none' => array( 'html' => '<p>y</p>', 'surface' => '' ) ) ) );
	$run_out = array();
	$run_st  = 0;
	exec( escapeshellarg( $node_bin ) . ' ' . escapeshellarg( $layout . '/run.mjs' ) . ' --in ' . escapeshellarg( $legacy ) . ' 2>&1', $run_out, $run_st );
	ck( 'run.mjs refuses a case that names no surface, before it draws anything, and says how to name one', array( $run_st, false !== strpos( implode( "\n", $run_out ), 'names no surface: keep it with wpcpm_layout_keep( $name, $html, $surface )' ) ), array( 2, true ) );
}

// ------------------------------------------------------------------ the page, in node and Chrome
echo "--- the page for a theme folder it is given\n";
$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );
if ( '' === $node ) {
	echo "skip the page was not drawn: node is not on the path\n";
} else {
	// A stand-in theme: its own theme.json, the sheets the page links, and the committed fixture's two sheets in a
	// fixture folder whose record names this theme.json; a second fixture folder names another theme.json.
	$tmp   = wpcpm_test_temp_dir();
	$theme = $tmp . 'theme';
	mkdir( $theme . '/assets/css', 0700, true );
	file_put_contents( $theme . '/style.css', "/*\nTheme Name: Stand-in\nVersion: 9.9.9\nText Domain: stand-in-theme\n*/\n" );
	file_put_contents( $theme . '/theme.json', '{"version":3,"settings":{},"styles":{}}' );
	// An inset and a line on the page's root, as the theme once gave the root outside the frame: institution.css takes them off
	// the root inside the frame's main area, which only the real nesting reaches.
	// And the old page's closing line, a hairline and a 32px inset, as the theme still draws the read line on the page
	// (Gate B, B6): institution.css draws a view's read line in the parts' look inside the frame.
	file_put_contents( $theme . '/assets/css/dashboard.css', '.wpcpm-dashboard.wpcpm-institution{border-top:1px solid #000;padding:22px 0}.wpc-institution-page .wpcpm-dashboard__updated{border-top:1px solid #e6e6e6;margin:22px 0 0;padding:14px 32px 18px}' );
	file_put_contents( $theme . '/assets/css/hub.css', '' );
	$sha = hash_file( 'sha256', $theme . '/theme.json' );
	foreach ( array( 'fresh' => $sha, 'stale' => str_repeat( '0', 64 ) ) as $dir => $named ) {
		mkdir( $tmp . $dir, 0700 );
		file_put_contents( $tmp . $dir . '/global-styles.css', $gs );
		file_put_contents( $tmp . $dir . '/block-library.css', $lib );
		file_put_contents( $tmp . $dir . '/global-styles.json', json_encode( array_merge( $source, array( 'theme_json_sha256' => $named, 'theme_version' => '9.9.9' ) ) ) );
	}
	mkdir( $tmp . 'missing', 0700 );

	// Task 28 fix round 2, X1: the part's own markup of a run of inner folds as a list, two closed students, drawn by
	// WPCPM_UI in a PHP of its own (this suite loads no plugin class).
	$folds_php = $tmp . 'folds.php';
	file_put_contents(
		$folds_php,
		"<?php\ndefine( 'ABSPATH', '/' );\nfunction esc_html( \$s ) { return htmlspecialchars( (string) \$s, ENT_QUOTES ); }\nfunction esc_attr( \$s ) { return esc_html( \$s ); }\nfunction __( \$s ) { return \$s; }\nfunction esc_html__( \$s ) { return esc_html( \$s ); }\n"
		. "require '" . $root . "/includes/class-wpcpm-icons.php';\nrequire '" . $root . "/includes/class-wpcpm-form-errors.php';\nrequire '" . $root . "/includes/class-wpcpm-ui.php';\n"
		. "\$f = static function ( \$n, \$id ) { return WPCPM_UI::inner_item() . str_replace( '<details class=', '<details id=\"' . \$id . '\" class=', WPCPM_UI::inner_open( array( 'title' => \$n, 'initials' => 'A' ) ) ) . '<p>x</p>' . WPCPM_UI::inner_close() . WPCPM_UI::inner_item_close(); };\n"
		. "echo WPCPM_UI::inner_list() . \$f( 'Ada Example', 'x1-a' ) . \$f( 'Bo Example', 'x1-b' ) . WPCPM_UI::inner_list_close();\n"
	);
	$folds_markup = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $folds_php ) . ' 2>&1' );

	// The gap under a Decide area: an area (one primary, one danger opener with its panel) drawn by WPCPM_UI in a PHP of its
	// own, with what can follow it, and a table with a bare inner fold after it, for the room that stays 16px.
	$decide_php = $tmp . 'decide.php';
	$decide_src = <<<'DECIDE'
<?php
define( 'ABSPATH', '/' );
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function __( $s ) { return $s; }
function esc_html__( $s ) { return esc_html( $s ); }
function esc_attr__( $s ) { return esc_html( $s ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function is_admin() { return false; }
function wp_enqueue_script() {}
function wp_style_is() { return true; }
function wp_script_is() { return true; }
function wp_register_script() {}
function wp_register_style() {}
function wp_enqueue_style() {}
require 'ROOT/includes/class-wpcpm-icons.php';
require 'ROOT/includes/class-wpcpm-form-errors.php';
require 'ROOT/includes/class-wpcpm-ui.php';
$area = static function ( $id ) {
	return WPCPM_UI::decide(
		array(
			'id'        => $id,
			'decisions' => array(
				array( 'key' => 'save', 'label' => 'Save it', 'kind' => 'primary', 'form_attrs' => array( 'method' => 'post', 'action' => '#' ) ),
				array( 'key' => 'remove', 'label' => 'Remove it', 'kind' => 'danger', 'fields' => '<p class="wpcpm-ui-intro">Say why.</p>', 'form_attrs' => array( 'method' => 'post', 'action' => '#' ) ),
			),
		)
	);
};
$fold = static function ( $name, $id ) {
	return str_replace( '<details class=', '<details id="' . $id . '" class=', WPCPM_UI::inner_open( array( 'title' => $name ) ) ) . '<p>x</p>' . WPCPM_UI::inner_close();
};
$item = static function ( $name, $id ) use ( $fold ) {
	return WPCPM_UI::inner_item() . $fold( $name, $id ) . WPCPM_UI::inner_item_close();
};
echo json_encode(
	array(
		'list'  => $area( 'g1' ) . WPCPM_UI::inner_list() . $item( 'Ada Example', 'g1-a' ) . $item( 'Bo Example', 'g1-b' ) . WPCPM_UI::inner_list_close(),
		'bare'  => $area( 'g2' ) . $fold( 'Ada Example', 'g2-a' ),
		'run'   => $fold( 'Ada Example', 'g3-a' ) . $fold( 'Bo Example', 'g3-b' ),
		'table' => '<table class="wpcpm-ui-table" id="g4-table"><tbody><tr><th scope="row">Name</th><td>Ada</td></tr></tbody></table>' . $fold( 'Ada Example', 'g4-a' ),
	)
);
DECIDE;
	file_put_contents( $decide_php, str_replace( 'ROOT', $root, $decide_src ) );
	$decide_markup = json_decode( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $decide_php ) . ' 2>&1' ), true );

	// Task 28 fix round 2, X10: a field's label, a choice group's legend, a tick and a file box, each with "Required" and
	// without it, as WPCPM_UI prints them, for a short label and for one whose need word wraps at main 358.
	$needs_php = $tmp . 'needs.php';
	$needs_src = <<<'NEEDS'
<?php
define( 'ABSPATH', '/' );
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function __( $s ) { return $s; }
function esc_html__( $s ) { return esc_html( $s ); }
function esc_attr__( $s ) { return esc_html( $s ); }
function wp_enqueue_script() {}
function wp_style_is() { return true; }
function wp_script_is() { return true; }
function wp_register_script() {}
function wp_register_style() {}
function wp_enqueue_style() {}
require 'ROOT/includes/class-wpcpm-icons.php';
require 'ROOT/includes/class-wpcpm-form-errors.php';
require 'ROOT/includes/class-wpcpm-ui.php';
$out = array();
foreach ( array( 'short' => 'Start date', 'long' => 'The day your students start their placement at' ) as $size => $label ) {
	foreach ( array( 'with' => 'required', 'without' => '' ) as $k => $need ) {
		$out[ $size ][ $k ] = array(
			'field'  => WPCPM_UI::field( array( 'id' => "n1$size$k", 'name' => 'n1', 'label' => $label, 'need' => $need ) ),
			'legend' => WPCPM_UI::choices( array( 'id' => "n2$size$k", 'name' => 'n2', 'legend' => $label, 'type' => 'radio', 'options' => array( 'a' => 'One', 'b' => 'Two' ), 'need' => $need ) ),
			'tick'   => WPCPM_UI::choices( array( 'id' => "n3$size$k", 'name' => 'n3', 'options' => array( '1' => $label ), 'need' => $need ) ),
			'file'   => WPCPM_UI::file( array( 'id' => "n4$size$k", 'name' => 'n4', 'label' => $label, 'need' => $need ) ),
		);
	}
}
echo json_encode( $out );
NEEDS;
	file_put_contents( $needs_php, str_replace( 'ROOT', $root, $needs_src ) );
	$needs_markup = json_decode( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $needs_php ) . ' 2>&1' ), true );

	// 25 Dec 2026: the kit's table with a cell on its row header's line (a state tag), as WPCPM_UI prints it, for one
	// pair, three, a wide table's six and a 936 table's seven: its first row's name a hundred made-up letters with no
	// break, as a view prints a name a person typed (breakable()), its second row's a short one.
	$joins_php = $tmp . 'joins.php';
	$joins_src = <<<'JOINS'
<?php
define( 'ABSPATH', '/' );
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function __( $s ) { return $s; }
function esc_html__( $s ) { return esc_html( $s ); }
function esc_attr__( $s ) { return esc_html( $s ); }
function wp_enqueue_script() {}
function wp_style_is() { return true; }
function wp_script_is() { return true; }
function wp_register_script() {}
function wp_register_style() {}
function wp_enqueue_style() {}
require 'ROOT/includes/class-wpcpm-icons.php';
require 'ROOT/includes/class-wpcpm-form-errors.php';
require 'ROOT/includes/class-wpcpm-ui.php';
$table = static function ( $pairs, array $args ) {
	$columns = array( array( 'key' => 'name', 'label' => 'Name', 'header' => 'row' ) );
	for ( $i = 1; $i <= $pairs; $i++ ) {
		$columns[] = array( 'key' => "c$i", 'label' => "Column $i" );
	}
	$columns[] = array( 'key' => 'state', 'label' => 'State', 'kind' => 'short', 'joins' => true );
	$out       = WPCPM_UI::table_open( $columns, $args + array( 'caption' => 'People' ) );
	foreach ( array( str_repeat( 'Abcdefghij', 10 ), 'Ada' ) as $name ) {
		$out .= WPCPM_UI::row_open();
		foreach ( $columns as $n => $column ) {
			$out .= WPCPM_UI::cell( $column, 0 === $n ? WPCPM_UI::breakable( $name ) : ( ! empty( $column['joins'] ) ? WPCPM_UI::tag( 'Graduated', 'green' ) : 'Value ' . $n ) );
		}
		$out .= WPCPM_UI::row_close();
	}
	return '<section class="wpcpm-ui-block">' . $out . WPCPM_UI::table_close() . '</section>';
};
echo json_encode( array( 'one' => $table( 1, array() ), 'three' => $table( 3, array() ), 'wide' => $table( 6, array( 'wide' => true ) ), 'wide936' => $table( 7, array( 'wide' => 936 ) ) ) );
JOINS;
	file_put_contents( $joins_php, str_replace( 'ROOT', $root, $joins_src ) );
	$joins_markup = json_decode( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $joins_php ) . ' 2>&1' ), true );

	$expect = array(
		'needs'      => $needs_markup,
		'joins'      => $joins_markup,
		'folds'      => $folds_markup,
		'decide'     => $decide_markup,
		'background' => rgb_of( $preset_color( $decl( $button, 'background-color' ) ) ),
		'color'      => rgb_of( $preset_color( $decl( $button, 'color' ) ) ),
		'radius'     => $decl( $button, 'border-radius' ),
		'padding'    => array( $decl( $button, 'padding-top' ), $decl( $button, 'padding-right' ), $decl( $button, 'padding-bottom' ), $decl( $button, 'padding-left' ) ),
		'weight'     => $decl( $button, 'font-weight' ),
		'link'       => rgb_of( $preset_color( $link ) ),
	);
	$script = <<<'JS'
import { pathToFileURL } from 'node:url';
import { writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { homedir } from 'node:os';
const [plugin, tmp, expectJson] = process.argv.slice(2);
const expect = JSON.parse(expectJson);
const out = (ok, label, got) => console.log((ok ? 'ok   ' : 'FAIL ') + label + (ok ? '' : '\n       got: ' + JSON.stringify(got)));
const mod = await import(pathToFileURL(join(plugin, 'bin/ui/layout/page.mjs')).href);
const theme = join(tmp, 'theme');
const drawing = { name: 'Theme button', html: '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="#apply">Apply</a></div><p><a class="h-link" href="#read">Read the record</a></p>' };
let html = '';
try { html = mod.page([drawing], [800], { pluginDir: plugin, themeDir: theme, fixtureDir: join(tmp, 'fresh') }); } catch (e) { html = ''; out(false, 'the page is drawn with a fresh fixture', String(e.message || e)); }
const t = pathToFileURL(theme).href;
const order = ['/report-print.css"', '/block-library.css"', '/global-styles.css"', t + '/style.css"', t + '/assets/css/dashboard.css"', t + '/assets/css/hub.css"'].map(f => html.indexOf(f));
out(order.every(i => i > 0), 'the page links both sheets of the fixture', order);
out(order.every((v, i) => i === 0 || v > order[i - 1]), 'in the site\'s order: the plugin\'s render sheets, the block library, the global styles, the theme\'s style.css, its dashboard.css, the typefaces last, which a theme without faces.css has in hub.css', order);
out(!/\/(sponsor|student|administrator)\.css"/.test(html), 'and no other dashboard\'s sheet: the page asked for none (theme 1.32.52)', html.match(/[a-z-]+\.css"/g));
out(html.includes('<body class="page-template-page-institution-dashboard page wp-singular logged-in wp-embed-responsive wp-theme-stand-in-theme wpc-dashboard-page wpc-institution-page wpc-signed-in">'), 'the body carries the Institution Dashboard page\'s classes, the theme slug from its Text Domain', (html.match(/<body[^>]*>/) || [''])[0]);
out(/<div class="wp-site-blocks"><main id="wp--skip-link--target" class="wp-block-group wpc-main wpc-main--app wpc-main--institution [^"]*"><div class="entry-content wp-block-post-content wpc-app__content [^"]*"><div class="h-case"/.test(html), 'the cases sit in the template\'s wrappers: .wp-site-blocks, the main group, the post content', html.slice(html.indexOf('<body'), html.indexOf('<body') + 400));
let stale = '';
try { mod.page([drawing], [800], { pluginDir: plugin, themeDir: theme, fixtureDir: join(tmp, 'stale') }); } catch (e) { stale = String(e.message || e); }
out(stale.includes('stale') && stale.includes('WPCPM_THEME_DIR=<theme folder> node bin/ui/layout/refresh-global-styles.mjs'), 'a fixture made from another theme.json stops the page, with the refresh command in its words', stale);
let missing = '';
try { mod.page([drawing], [800], { pluginDir: plugin, themeDir: theme, fixtureDir: join(tmp, 'missing') }); } catch (e) { missing = String(e.message || e); }
out(missing.includes('missing') && missing.includes('refresh-global-styles.mjs'), 'and so does a missing fixture', missing);
// The real nesting: the frame, its body, the main area, the page's root, as open() and render() print them.
const fresh = { pluginDir: plugin, themeDir: theme, fixtureDir: join(tmp, 'fresh') };
const nest = (h, frame, root) => h.includes(`<div class="wpcpm-frame ${frame}" data-wpcpm-frame><div class="wpcpm-frame__body"><div class="wpcpm-frame__main" style="box-sizing:content-box;width:800px;grid-column:-2/-1;container:wpcpm-main/inline-size"><div class="${root}">`);
out(nest(html, 'wpcpm-frame--institution wpcpm-ui-on', 'wpcpm-dashboard wpcpm-institution wpcpm-ui-on'), 'a case sits in the page\'s root, inside the main area, inside the frame\'s body, inside the frame, in the site\'s order', html.slice(html.indexOf('<div class="h-case"'), html.indexOf('<div class="h-case"') + 360));
const ownRoot = '<div class="wpcpm-dashboard wpcpm-institution wpcpm-ui-on"><p>Drawn whole</p></div>';
let whole = '';
try { whole = mod.page([{ name: 'whole', html: ownRoot }], [800], fresh); } catch (e) { whole = String(e.message || e); }
out(1 === (whole.match(/class="wpcpm-dashboard /g) || []).length && whole.includes('container:wpcpm-main/inline-size">' + ownRoot), 'a case that is the page\'s root (a suite\'s main_html()) is that root, not wrapped in a second one', whole.slice(whole.indexOf('<div class="h-case"'), whole.indexOf('<div class="h-case"') + 360));
let admin = '';
try { admin = mod.page([{ name: 'card', html: '<p>A card</p>', surface: 'administrator' }], [800], fresh); } catch (e) { admin = String(e.message || e); }
const adminBody = (admin.match(/<body[^>]*>/) || [''])[0];
out(adminBody === '<body class="page-template-page-administrator-dashboard page wp-singular logged-in wp-embed-responsive wp-theme-stand-in-theme wpc-dashboard-page wpc-administrator-page wpc-signed-in">', 'an Administrator Dashboard case carries that page\'s body classes', adminBody);
out(admin.includes('class="wp-block-group wpc-main wpc-main--app wpc-main--administrator ') && nest(admin, 'wpcpm-frame--administrator wpcpm-ui-on', 'wpcpm-dashboard wpcpm-administrator wpcpm-administrator--overview wpcpm-ui-on'), 'and its main group, its frame and its root, on the Overview', admin.slice(admin.indexOf('<body'), admin.indexOf('<body') + 700));
out(!/institution/.test(admin.slice(admin.indexOf('<body'))), 'and not one of the Institution Dashboard\'s classes', (admin.slice(admin.indexOf('<body')).match(/[a-z-]*institution[a-z-]*/g) || []));
const aOrder = ['/administrator.css"', '/dashboard-frame.css"', '/cohort-timeline.css"', '/global-styles.css"', t + '/style.css"', t + '/assets/css/dashboard.css"'].map(f => admin.indexOf(f));
out(aOrder.every((v, i) => v > 0 && (i === 0 || v > aOrder[i - 1])) && !admin.includes('/report-print.css"') && !admin.includes('/institution.css"'), 'and that page\'s sheets in its order: administrator.css before the frame\'s and cohort-timeline.css after it, no institution.css and no report-print.css', aOrder);
let settings = '';
try { settings = mod.page([{ name: 'w', html: '<p>x</p>', surface: 'administrator/settings' }], [800], fresh); } catch (e) { settings = String(e.message || e); }
out(settings.includes('<div class="wpcpm-dashboard wpcpm-administrator wpcpm-administrator--settings wpcpm-ui-on">'), 'a surface can name the view its root names: administrator/settings', settings.slice(0, 200));
let sponsor = '';
try { sponsor = mod.page([{ name: 's', html: '<p>x</p>', surface: 'sponsor' }], [800], fresh); } catch (e) { sponsor = String(e.message || e); }
out(nest(sponsor, 'wpcpm-frame--sponsor', 'wpcpm-dashboard wpcpm-sponsor wpcpm-sponsor--overview') && sponsor.includes('wpc-sponsor-page'), 'a Sponsor Dashboard case is drawn without the switch\'s class, which is off there (WPCPM_UI::LIVE)', sponsor.slice(sponsor.indexOf('<div class="h-case"'), sponsor.indexOf('<div class="h-case"') + 300));
const refused = (cases, label, words) => { let e = ''; try { mod.page(cases, [800], fresh); } catch (x) { e = String(x.message || x); } out(e.includes(words), label, e); };
refused([{ name: 'r', html: '<div class="wpcpm-dashboard wpcpm-institution"><p>x</p></div>', surface: 'administrator' }], 'an Institution Dashboard root drawn on the Administrator Dashboard stops the page', 'name its surface');
refused([{ name: 'a', html: '<p>x</p>', surface: 'administrator' }, { name: 'b', html: '<p>x</p>' }], 'and so do cases of two surfaces on one page', 'one page draws one surface');
const reportCard = (key, label, root) => { let h = ''; try { h = mod.page([{ name: 'rc', html: '<p>x</p>', surface: key }], [800], fresh); } catch (e) { h = String(e.message || e); } out(nest(h, 'wpcpm-frame--' + key + ' wpcpm-ui-on', root) && h.includes(label === '' ? 'x' : 'wpc-' + key + '-page'), 'and the ' + label + ' is drawn in its own frame and root, with the switch\'s class, which is on there (WPCPM_UI::LIVE)', h.slice(h.indexOf('<div class="h-case"'), h.indexOf('<div class="h-case"') + 300)); };
reportCard('mentor', 'Mentor Report Card', 'wpcpm-dashboard wpcpm-mentor wpcpm-mentor--overview wpcpm-ui-on');
reportCard('student', 'Student Report Card', 'wpcpm-dashboard wpcpm-student wpcpm-student--overview wpcpm-ui-on');
// Chrome: the theme button computes to theme.json's look.
let chromium = null;
try { ({ chromium } = await import(pathToFileURL(process.env.WPCPM_PLAYWRIGHT || join(homedir(), 'Projects/wpcredits-release/a11y/node_modules/playwright-core/index.mjs')).href)); } catch (e) { chromium = null; }
let browser = null;
if (chromium && html) { try { browser = await chromium.launch({ channel: 'chrome', headless: true, args: ['--allow-file-access-from-files'] }); } catch (e) { browser = null; } }
// No page of this script asks the network for anything (run.mjs, refuseNetwork()).
if (browser) (await import(pathToFileURL(join(plugin, 'bin/ui/layout/run.mjs')).href)).refuseNetwork(browser);
if (!browser) {
	console.log('skip the theme button was not drawn: Playwright or Chrome is not there');
} else {
	try {
		const file = join(tmp, 'page.html');
		writeFileSync(file, html);
		const tab = await browser.newPage({ viewport: { width: 928, height: 600 } });
		await tab.goto(pathToFileURL(file).href, { waitUntil: 'load' });
		const got = await tab.evaluate(() => {
			const b = getComputedStyle(document.querySelector('.wp-element-button'));
			const a = getComputedStyle(document.querySelector('.h-link'));
			return { brand: getComputedStyle(document.documentElement).getPropertyValue('--wp--preset--color--brand').trim(), background: b.backgroundColor, color: b.color, radius: b.borderTopLeftRadius, padding: [b.paddingTop, b.paddingRight, b.paddingBottom, b.paddingLeft], weight: b.fontWeight, decoration: b.textDecorationLine, link: a.color };
		});
		out('' !== got.brand, 'the page carries the presets: --wp--preset--color--brand is set on the root', got.brand);
		out(got.background === expect.background && got.color === expect.color, 'a theme button computes to theme.json\'s button background and text color', [got.background, got.color, expect.background, expect.color]);
		out(got.radius === expect.radius && JSON.stringify(got.padding) === JSON.stringify(expect.padding), 'and its corners and padding', [got.radius, got.padding, expect.radius, expect.padding]);
		out(got.weight === expect.weight && 'none' === got.decoration, 'and its weight, with no underline', [got.weight, got.decoration, expect.weight]);
		out(got.link === expect.link, 'a link computes to theme.json\'s link color', [got.link, expect.link]);
		const tree = await tab.evaluate(() => {
			const root = document.querySelector('.h-case .wpcpm-dashboard');
			const main = root.parentElement;
			return { chain: [main, main.parentElement, main.parentElement.parentElement].map(e => e.className.split(' ')[0]), container: getComputedStyle(main).containerName, rootPadding: getComputedStyle(root).paddingTop, rootLine: getComputedStyle(root).borderTopWidth };
		});
		out(JSON.stringify(tree.chain) === JSON.stringify(['wpcpm-frame__main', 'wpcpm-frame__body', 'wpcpm-frame']) && 'wpcpm-main' === tree.container, 'in Chrome the root\'s parents are the main area, the frame\'s body and the frame, and the main area is the container wpcpm-main', tree);
		out('0px' === tree.rootPadding && '0px' === tree.rootLine, 'and institution.css\'s rule for the root in the frame\'s main area reaches it: the stand-in theme\'s inset and line are taken off', tree);
		// The rhythm of an in-card heading (parts design 2.11; Gate B, B2): 24px under the block above it, an inner fold
		// among them, and 8px over the block it heads, a document or an item among them; the first in a card takes no
		// room above. The Overview's Waiting for you heads its quiet line 8px over it. At three main-area widths, each in
		// the window a reader has.
		const fold = '<section class="wpcpm-ui-fold-card"><details class="wpcpm-ui-fold" open><summary class="wpcpm-ui-fold__head"><h3 class="wpcpm-ui-fold__title">Card</h3></summary><div class="wpcpm-ui-fold__body">';
		const inner = id => `<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" id="${id}"><summary class="wpcpm-ui-fold__head"><span class="wpcpm-ui-fold__lead"><span class="wpcpm-ui-fold__title">Correct these</span></span></summary><div class="wpcpm-ui-fold__body"><p class="wpcpm-ui-intro">x</p></div></details>`;
		const table = '<table class="wpcpm-ui-table wpcpm-ui-table--keyvalue" role="table"><tbody role="rowgroup"><tr role="row"><th scope="row" role="rowheader" class="wpcpm-ui-cell--text">Name</th><td class="wpcpm-ui-cell--text" role="cell">Example</td></tr></tbody></table>';
		const rhythm = [
			{ name: 'after a fold', html: fold + '<h4 class="wpcpm-ui-h" id="h-first">Contact and agreement</h4>' + table + inner('f1') + '<h4 class="wpcpm-ui-h" id="h-after-fold">Name and address</h4>' + table + '</div></details></section>' },
			{ name: 'over a document', html: fold + '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">x</p>' + inner('f2') + '<h3 class="wpcpm-ui-h" id="h-doc">The report as it prints</h3><div class="wpcpm-ui-doc"><article class="wpcpm-report-doc"><h2 class="wpcpm-report-doc__title">Report</h2></article></div></div></details></section>' },
			{ name: 'over an item', html: fold + '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">x</p><h3 class="wpcpm-ui-h" id="h-item">The quotes your students released</h3><article class="wpcpm-ui-item"><input type="hidden" name="q" value="1"><blockquote class="wpcpm-ui-note">A quote.</blockquote></article><article class="wpcpm-ui-item"><input type="hidden" name="r" value="1"><blockquote class="wpcpm-ui-note">Another.</blockquote></article></div></details></section>' },
			{ name: 'waiting', html: '<div class="wpcpm-dashboard wpcpm-institution wpcpm-ui-on"><section class="wpcpm-institution__waiting"><h2 class="wpcpm-ui-h" id="h-waiting">Waiting for you</h2><p class="wpcpm-overview__quiet">Nothing waits for you.</p></section></div>' },
		];
		const gaps = {};
		for (const w of [960, 800, 358]) {
			const f = join(tmp, `rhythm-${w}.html`);
			writeFileSync(f, mod.page(rhythm, [w], fresh));
			const r = await browser.newPage({ viewport: { width: w < 800 ? w + 32 : w + 300, height: 900 } });
			await r.goto(pathToFileURL(f).href, { waitUntil: 'load' });
			gaps[w] = await r.evaluate(() => {
				const box = e => e.getBoundingClientRect();
				const inside = e => box(e).top + e.clientTop + parseFloat(getComputedStyle(e).paddingTop);
				const above = id => { const h = document.getElementById(id); return Math.round(box(h).top - (h.previousElementSibling ? box(h.previousElementSibling).bottom : inside(h.parentElement))); };
				const below = id => { const h = document.getElementById(id); let n = h.nextElementSibling; let t = box(n).top; const v = n.querySelector('blockquote'); if (v) { t = box(v).top; } return Math.round(t - box(h).bottom); };
				const item2 = document.querySelectorAll('.wpcpm-ui-item')[1];
				return { first: above('h-first'), afterFold: [above('h-after-fold'), below('h-after-fold')], doc: [above('h-doc'), below('h-doc')], item: below('h-item'), nextItem: Math.round(box(item2.querySelector('blockquote')).top - box(item2).top - item2.clientTop), waiting: below('h-waiting') };
			});
			await r.close();
		}
		// A view's head and what follows it (Gate B, B4): every view's first block stands off the head as the Overview's
		// blocks do and as the frame's main area spaces its rows, 28px, and 24px in a window of 782px or less.
		const head = '<header class="wpcpm-head"><div class="wpcpm-head__copy"><p class="wpcpm-head__eyebrow">Institution Dashboard</p><h2 class="wpcpm-head__title">Students</h2><p class="wpcpm-head__lede">Your students on the program.</p></div></header>';
		const views = [
			{ name: 'a view', html: '<div class="wpcpm-dashboard wpcpm-institution wpcpm-ui-on">' + head + '<div class="wpcpm-institution__card" data-card="roster"><section class="wpcpm-ui-block" id="v-first"><p class="wpcpm-ui-intro">Cohort</p></section></div></div>' },
			{ name: 'a view of cards', html: '<div class="wpcpm-dashboard wpcpm-institution wpcpm-ui-on">' + head + '<div class="wpcpm-institution__card" data-card="details"><section class="wpcpm-ui-fold-card" id="v-card"><details class="wpcpm-ui-fold" open><summary class="wpcpm-ui-fold__head"><h3 class="wpcpm-ui-fold__title">Card</h3></summary><div class="wpcpm-ui-fold__body"><p class="wpcpm-ui-intro">x</p></div></details></section></div></div>' },
			{ name: 'the Overview', html: '<div class="wpcpm-dashboard wpcpm-institution wpcpm-ui-on">' + head + '<section class="wpcpm-institution__waiting" id="v-overview"><h2 class="wpcpm-ui-h">Waiting for you</h2><p class="wpcpm-overview__quiet">Nothing waits for you.</p></section></div>' },
		];
		const leads = {};
		for (const w of [960, 800, 358]) {
			const f = join(tmp, `views-${w}.html`);
			writeFileSync(f, mod.page(views, [w], fresh));
			const r = await browser.newPage({ viewport: { width: w < 800 ? w + 32 : w + 300, height: 900 } });
			await r.goto(pathToFileURL(f).href, { waitUntil: 'load' });
			leads[w] = await r.evaluate(() => ['v-first', 'v-card', 'v-overview'].map(id => { const e = document.getElementById(id); const h = e.closest('.wpcpm-institution').querySelector('.wpcpm-head'); return Math.round(e.getBoundingClientRect().top - h.getBoundingClientRect().bottom); }));
			await r.close();
		}
		out(JSON.stringify(leads) === JSON.stringify({ 358: [24, 24, 24], 800: [28, 28, 28], 960: [28, 28, 28] }), 'every view\'s first block, a card or a block, stands off the head as the Overview\'s does: 28px, 24px in a phone\'s window', leads);
		// Viewing as institution in the head (design 7; Gate B, B5; round 2, F4 and F11, ruled). In the narrow form (main
		// area under 800px, every case here) the control's line comes after the title and its text (the facts on the
		// Overview, the lede on a view) and before the head's button, at full width, 16px under the text and 16px over the
		// button; the title is on top, the page's name being a screen reader's alone. The name decides the wrap: the box is
		// beside the label while the name fits there, under it at full width otherwise, and never cut while the line has
		// room for it. With switcher.js, at windows of 390, 601, 700, 782 and 783 (the menu beside it, folded and open), on
		// the Overview and on a view, with a name of 41 characters and one of 63.
		const viewHead = (name, overview) => `<header class="wpcpm-head"><div class="wpcpm-head__copy"><h1 class="wpcpm-head__eyebrow">Institution Dashboard</h1><div class="wpcpm-ui-head-row"><h2 class="wpcpm-head__title">${ overview ? name : 'Students' }</h2><form class="wpcpm-ui-viewing" method="get" data-wpcpm-pick-submits><label class="wpcpm-ui-viewing__label" id="sw-label" for="sw">Viewing as institution</label> <select class="wpcpm-ui-viewing__box" name="wpcpm_institution_view" id="sw" autocomplete="off"><option value="recEXA00000000001" selected="selected">${ name }</option><option value="recEXA00000000002">Example College</option></select> <div class="wpcpm-dashboard__switcher-combo" hidden><input type="text" id="sw-input" class="wpcpm-dashboard__switcher-input wpcpm-ui-viewing__box" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="sw-list" autocomplete="off" spellcheck="false" placeholder="Find an institution" /><ul id="sw-list" class="wpcpm-dashboard__switcher-list" role="listbox" aria-labelledby="sw-label" hidden></ul><span class="wpcpm-dashboard__switcher-status" role="status" data-wpcpm-count="Names in the list: %s" data-wpcpm-none="No institutions match that search."></span></div> <span class="wpcpm-ui-viewing__show" data-wpcpm-noscript><button type="submit" class="wpcpm-btn wpcpm-btn--secondary">Show</button></span></form></div>${ overview ? '<p class="wpcpm-ui-item__facts wpcpm-head__facts"><span class="wpcpm-ui-item__run"><span class="wpcpm-ui-item__fact">Example City, Poland</span></span></p><div class="wpcpm-head__actions"><a class="wpcpm-btn wpcpm-btn--secondary" href="#e">Enroll students</a></div>' : '<p class="wpcpm-head__lede">Your students on the program, by cohort.</p>' }</div></header>`;
		const viewing = {};
		const names = { 41: 'Example School of Design and Applied Arts', 63: 'Example Institute of Applied Design, Engineering and Media Arts' };
		for (const [main, win] of [[358, 390], [569, 601], [668, 700], [750, 782], [655, 783], [463, 783]]) {
			for (const [len, name] of Object.entries(names)) {
				for (const overview of [true, false]) {
					const f = join(tmp, `viewing-${main}-${win}-${len}-${overview ? 'o' : 'v'}.html`);
					// The script as the page prints it, in the footer: it wires its fields on DOMContentLoaded.
					writeFileSync(f, mod.page([{ name: 'viewing', html: '<div class="wpcpm-dashboard wpcpm-institution wpcpm-ui-on">' + viewHead(name, overview) + '</div>' }], [main], fresh).replace('</body>', `<script src="${pathToFileURL(join(plugin, 'assets/js/switcher.js')).href}"></script></body>`));
					const r = await browser.newPage({ viewport: { width: win, height: 900 } });
					await r.goto(pathToFileURL(f).href, { waitUntil: 'load' });
					await r.waitForTimeout(150);
					viewing[`${main} in ${win}, ${len}, ${overview ? 'Overview' : 'a view'}`] = await r.evaluate(() => {
						const box = e => e.getBoundingClientRect();
						const form = document.querySelector('.wpcpm-ui-viewing');
						const copy = document.querySelector('.wpcpm-head__copy');
						const field = document.getElementById('sw-input');
						const shown = field.getClientRects().length ? field : document.getElementById('sw');
						const st = getComputedStyle(shown);
						const ctx = document.createElement('canvas').getContext('2d');
						ctx.font = `${st.fontWeight} ${st.fontSize} ${st.fontFamily}`;
						const needs = ctx.measureText(document.getElementById('sw').options[0].text).width + parseFloat(st.paddingLeft) + parseFloat(st.paddingRight) + parseFloat(st.borderLeftWidth) + parseFloat(st.borderRightWidth);
						const label = box(document.getElementById('sw-label'));
						const eyebrow = box(document.querySelector('.wpcpm-head__eyebrow'));
						const title = box(document.querySelector('.wpcpm-head__title'));
						const text = box(document.querySelector('.wpcpm-head__facts, .wpcpm-head__lede'));
						const actions = document.querySelector('.wpcpm-head__actions');
						const beside = label.right <= box(shown).left + 0.5;
						const room = box(copy).width - (beside ? label.width + 12 : 0);
						return {
							script: shown === field,
							titleOnTop: Math.round(title.top - box(copy).top),
							nameHidden: eyebrow.width <= 1 && eyebrow.height <= 1,
							underText: Math.round(box(form).top - text.bottom),
							overButton: actions ? Math.round(box(actions).top - box(form).bottom) : 16,
							fullWidth: Math.round(box(form).width) === Math.round(box(copy).width),
							nameWhole: box(shown).width + 0.5 >= Math.min(needs, box(copy).width),
							wrapsOnlyIfNeeded: beside || needs > box(copy).width - label.width - 12,
							labelClear: label.bottom <= box(shown).top + 0.5 || label.right <= box(shown).left + 0.5,
						};
					});
					await r.close();
				}
			}
		}
		const viewingOff = Object.entries(viewing).filter(([, v]) => !(v.script && v.titleOnTop === 0 && v.nameHidden && v.underText === 16 && v.overButton === 16 && v.fullWidth && v.nameWhole && v.wrapsOnlyIfNeeded && v.labelClear));
		out(0 === viewingOff.length, 'Viewing as institution in the narrow form: its own line after the title and its text and before the head\'s button, 16px from each, at full width, the title on top with the page\'s name hidden; beside its label while the name fits, under it otherwise, the name whole, at windows of 390, 601, 700, 782 and 783, on the Overview and a view, with a 41- and a 63-character name', viewingOff);
		// With no script, Show stands 12px beside the select it sends, or 16px under it as a button under a field does (Task 28
		// fix round 2, X11), and the label keeps its 6px.
		const noScript = {};
		for (const [main, win] of [[358, 390], [569, 601], [668, 700]]) {
			const f = join(tmp, `viewing-noscript-${main}.html`);
			writeFileSync(f, mod.page([{ name: 'viewing', html: '<div class="wpcpm-dashboard wpcpm-institution wpcpm-ui-on">' + viewHead(names[41], true) + '</div>' }], [main], fresh));
			const r = await browser.newPage({ viewport: { width: win, height: 900 } });
			await r.goto(pathToFileURL(f).href, { waitUntil: 'load' });
			noScript[`${main} in ${win}`] = await r.evaluate(() => {
				const box = e => e.getBoundingClientRect();
				const sel = box(document.getElementById('sw'));
				const show = box(document.querySelector('.wpcpm-ui-viewing__show .wpcpm-btn'));
				const label = box(document.getElementById('sw-label'));
				const under = show.top >= sel.bottom - 0.5;
				const labelOver = label.bottom <= sel.top + 0.5;
				return { under, show: Math.round(under ? show.top - sel.bottom : show.left - sel.right), label: labelOver ? Math.round(sel.top - label.bottom) : Math.round(sel.left - label.right) };
			});
			await r.close();
		}
		out(Object.values(noScript).every(v => (v.under ? 16 : 12) === v.show && [6, 12].includes(v.label)), 'with no script Show stands 12px beside the select or 16px under it, and the label 6px over the select (12px beside it)', noScript);
		// The Students view's read line, at the roster's foot and on one student's card alike (Gate B, B6): the parts' muted
		// line at the content's left edge, 24px under the card above it, with no hairline and no inset of its own.
		const foot = mod.page([{ name: 'foot', html: '<div class="wpcpm-dashboard wpcpm-institution wpcpm-ui-on">' + head + '<div class="wpcpm-institution__card" data-card="roster"><section class="wpcpm-ui-fold-card" id="v-roster"><details class="wpcpm-ui-fold" open><summary class="wpcpm-ui-fold__head"><h3 class="wpcpm-ui-fold__title">Current</h3></summary><div class="wpcpm-ui-fold__body"><p class="wpcpm-ui-intro">x</p></div></details></section></div><p class="wpcpm-dashboard__updated" id="v-read">This student has not been read from the program records yet.</p></div>' }], [800], fresh);
		writeFileSync(join(tmp, 'foot.html'), foot);
		const ft = await browser.newPage({ viewport: { width: 1120, height: 900 } });
		await ft.goto(pathToFileURL(join(tmp, 'foot.html')).href, { waitUntil: 'load' });
		const read = await ft.evaluate(() => { const p = document.getElementById('v-read'); const s = getComputedStyle(p); const root = p.parentElement.getBoundingClientRect(); return { inset: Math.round(p.getBoundingClientRect().left - root.left) + Math.round(parseFloat(s.paddingLeft)), line: s.borderTopWidth, above: Math.round(p.getBoundingClientRect().top - document.getElementById('v-roster').getBoundingClientRect().bottom), size: s.fontSize, color: s.color, opacity: s.opacity }; });
		await ft.close();
		out(JSON.stringify(read) === JSON.stringify({ inset: 0, line: '0px', above: 24, size: '14px', color: 'rgb(101, 106, 113)', opacity: '1' }), 'the Students view\'s read line is the parts\' muted line at the content\'s edge, 24px under the card, no hairline and no inset', read);
		// A fold head that holds a photo (Gate B, B3, ruled): the photo and the head's own padding, the same above and below
		// what it holds, with or without a status tag, at 960, 800, 569 and 358; 68px where its words fit beside the photo.
		const chev = '<span class="wpcpm-ui-fold__chev" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 20 20"></svg></span>';
		const portrait = (tag, id) => `<details class="wpcpm-ui-fold wpcpm-ui-fold--inner wpcpm-ui-fold--portrait" id="${id}"><summary class="wpcpm-ui-fold__head"><span class="wpcpm-ui-fold__portrait"><span class="wpcpm-ui-fold__initials" aria-hidden="true">S</span></span><span class="wpcpm-ui-fold__lead"><span class="wpcpm-ui-fold__title">Sky Example</span><span class="wpcpm-ui-fold__second"><span class="wpcpm-ui-whole">2026-02-16</span> to <span class="wpcpm-ui-whole">2026-09-30</span></span></span>${ tag ? '<span class="wpcpm-ui-fold__end"><span class="wpcpm-status wpcpm-status--green">Program</span></span>' : '' }${ chev }</summary><div class="wpcpm-ui-fold__body"><p class="wpcpm-ui-intro">x</p></div></details>`;
		const photos = {};
		for (const [w, win] of [[960, 1280], [800, 1120], [569, 601], [358, 390]]) {
			const f = join(tmp, `photo-${w}.html`);
			writeFileSync(f, mod.page([{ name: 'photo', html: fold + portrait(true, 'p-tag') + portrait(false, 'p-plain') + '</div></details></section>' }], [w], fresh));
			const r = await browser.newPage({ viewport: { width: win, height: 900 } });
			await r.goto(pathToFileURL(f).href, { waitUntil: 'load' });
			photos[w] = await r.evaluate(() => ['p-tag', 'p-plain'].map(id => {
				const s = document.querySelector(`#${id} > summary`);
				const sb = s.getBoundingClientRect();
				const rs = [...s.querySelectorAll('.wpcpm-ui-fold__portrait, .wpcpm-ui-fold__title, .wpcpm-ui-fold__second, .wpcpm-status, .wpcpm-ui-fold__chev')].filter(e => e.getClientRects().length).map(e => e.getBoundingClientRect());
				return [Math.round(Math.min(...rs.map(x => x.top)) - sb.top), Math.round(sb.bottom - Math.max(...rs.map(x => x.bottom)))];
			}));
			await r.close();
		}
		out(Object.values(photos).every(p => p.every(([a, b]) => a === 12 && b === 12)), 'a fold head that holds a photo has the head\'s 12px above and below what it holds, with a status tag or without, at 960, 800, 569 and 358', photos);
		// An inner fold's second piece (Gate B round 2, F1, ruled): in the one-row form on the title's line, 12px after it
		// (the gap token, the item header's name to its reference), the head 44px; in the stacked form under the title,
		// 2px apart, 66px; a head with a photo unchanged. At windows of 1280 and 928 (main areas 960 and 800) and 390.
		const second = id => `<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" id="${id}"><summary class="wpcpm-ui-fold__head"><span class="wpcpm-ui-fold__lead"><span class="wpcpm-ui-fold__title">Correct these</span><span class="wpcpm-ui-fold__second">(saved at once)</span></span>${ chev }</summary><div class="wpcpm-ui-fold__body"><p class="wpcpm-ui-intro">x</p></div></details>`;
		const heads = {};
		for (const [w, win] of [[960, 1280], [800, 928], [358, 390]]) {
			const f = join(tmp, `second-${w}.html`);
			writeFileSync(f, mod.page([{ name: 'second', html: fold + second('s-one') + portrait(true, 's-photo') + '</div></details></section>' }], [w], fresh));
			const r = await browser.newPage({ viewport: { width: win, height: 900 } });
			await r.goto(pathToFileURL(f).href, { waitUntil: 'load' });
			heads[w] = await r.evaluate(() => {
				const s = document.querySelector('#s-one > summary');
				const t = s.querySelector('.wpcpm-ui-fold__title').getBoundingClientRect();
				const n = s.querySelector('.wpcpm-ui-fold__second').getBoundingClientRect();
				const under = n.top >= t.bottom - 1;
				return { head: Math.round(s.getBoundingClientRect().height), gap: under ? Math.round(n.top - t.bottom) : Math.round(n.left - t.right), under, photo: Math.round(document.querySelector('#s-photo > summary').getBoundingClientRect().height) };
			});
			await r.close();
		}
		out(JSON.stringify(heads) === JSON.stringify({ 358: { head: 66, gap: 2, under: true, photo: heads[358].photo }, 800: { head: 44, gap: 12, under: false, photo: 68 }, 960: { head: 44, gap: 12, under: false, photo: 68 } }) && heads[358].photo >= 68, 'an inner fold\'s second piece is on the title\'s line 12px after it in the one-row form (44px), under it 2px apart in the stacked form (66px), and a head with a photo is unchanged', heads);
		// A set's legend and a choice group's legend start where the fields under them start (Gate B round 2, F9): 0px.
		const sets = fold + '<form><fieldset class="wpcpm-ui-choices wpcpm-ui-choices--set" id="set-a"><legend class="wpcpm-ui-h">One student</legend><div class="wpcpm-ui-field"><label class="wpcpm-ui-field__label" for="f1">Full name</label><input type="text" class="wpcpm-ui-field__control" id="f1"></div></fieldset>'
			+ '<fieldset class="wpcpm-ui-choices wpcpm-ui-field" id="set-b"><legend class="wpcpm-ui-choices__legend">Level</legend><div class="wpcpm-ui-choices__options"><label class="wpcpm-ui-choice"><input type="radio" name="l"> <span class="wpcpm-ui-choice__words">Representative</span></label></div></fieldset></form></div></details></section>';
		const legends = {};
		for (const [w, win] of [[960, 1280], [358, 390]]) {
			const f = join(tmp, `legend-${w}.html`);
			writeFileSync(f, mod.page([{ name: 'legend', html: sets }], [w], fresh));
			const r = await browser.newPage({ viewport: { width: win, height: 900 } });
			await r.goto(pathToFileURL(f).href, { waitUntil: 'load' });
			legends[w] = await r.evaluate(() => ['set-a', 'set-b'].map(id => {
				const set = document.getElementById(id);
				const range = document.createRange();
				range.selectNodeContents(set.querySelector('legend'));
				const first = set.querySelector('label');
				return Math.round(range.getBoundingClientRect().left - first.getBoundingClientRect().left);
			}));
			await r.close();
		}
		out(JSON.stringify(legends) === JSON.stringify({ 358: [0, 0], 960: [0, 0] }), 'a set\'s legend and a choice group\'s legend start where the labels under them start, at 960 and 358', legends);
		// Fields side by side (short pages, 1.123.145): the fields of a line share their top edge and their width, three to a
		// line where asked and two otherwise, one under another where there is no room; a tick 14px under them, as under any field, and the button 16px. In
		// main areas of 960, 700 and 358.
		const col = (id, hint) => `<div class="wpcpm-ui-field" id="${ id }"><label class="wpcpm-ui-field__label" for="${ id }-f">${ id }</label><input type="date" class="wpcpm-ui-field__control wpcpm-ui-field__control--date" id="${ id }-f">${ hint ? '<p class="wpcpm-ui-field__hint">A hint that takes two lines of a narrow column, since it goes on for quite some time.</p>' : '' }</div>`;
		const colsHtml = '<div class="wpcpm-dashboard wpcpm-institution wpcpm-ui-on"><section class="wpcpm-ui-block" id="c-host"><p class="wpcpm-ui-intro">x</p><form><div class="wpcpm-ui-cols wpcpm-ui-cols--3">' + col('c1', false) + col('c2', true) + col('c3', true) + '</div>'
			+ '<div class="wpcpm-ui-choices wpcpm-ui-choices--alone" id="c-tick"><label class="wpcpm-ui-choice"><input type="checkbox" class="wpcpm-ui-choice__input"><span class="wpcpm-ui-choice__text">Told</span></label></div>'
			+ '<div class="wpcpm-ui-cols">' + col('d1', true) + col('d2', false) + '</div><div class="wpcpm-ui-actions" id="c-act"><button type="submit" class="wpcpm-btn">Check</button></div></form></section></div>';
		const cols = {};
		for (const [w, win] of [[960, 1280], [700, 828], [358, 390]]) {
			const f = join(tmp, `cols-${w}.html`);
			writeFileSync(f, mod.page([{ name: 'cols', html: colsHtml }], [w], fresh));
			const r = await browser.newPage({ viewport: { width: win, height: 900 } });
			await r.goto(pathToFileURL(f).href, { waitUntil: 'load' });
			cols[w] = await r.evaluate(() => {
				const b = id => document.getElementById(id).getBoundingClientRect();
				const lines = ids => new Set(ids.map(id => Math.round(b(id).top))).size;
				const low = ids => Math.max(...ids.map(id => b(id).bottom));
				const whole = document.querySelector('.wpcpm-ui-cols').getBoundingClientRect().width;
				return {
					three: lines(['c1', 'c2', 'c3']),
					two: lines(['d1', 'd2']),
					filled: ['c1', 'd1'].every(id => Math.abs(document.getElementById(id + '-f').getBoundingClientRect().width - b(id).width) < 1) && b('c3').right <= document.querySelector('.wpcpm-ui-cols').getBoundingClientRect().left + whole + 1,
					under: Math.round(b('c-tick').top - low(['c1', 'c2', 'c3'])),
					button: Math.round(b('c-act').top - low(['d1', 'd2'])),
				};
			});
			await r.close();
		}
		out(JSON.stringify(cols) === JSON.stringify({ 358: { three: 3, two: 2, filled: true, under: 14, button: 16 }, 700: { three: 2, two: 2, filled: true, under: 14, button: 16 }, 960: { three: 1, two: 1, filled: true, under: 14, button: 16 } }), 'fields side by side share their top edge and fill their columns: three to a line and two to a line at 960, one under another at 358, a tick 14px and a button 16px under them', cols);
		// The Agreement view's upload form and its kind (Gate B round 2, F10): a block under an action row 16px under it; a
		// form's intro 8px over its first field (design 2.5), a muted one too (the report editor's sections); a field after
		// a choice group 14px under it, a hidden field between them or not. On the Institution Dashboard's root.
		const f10 = '<div class="wpcpm-dashboard wpcpm-institution wpcpm-ui-on"><section class="wpcpm-ui-block" id="wpcpm-agreement"><p class="wpcpm-ui-intro">Signed and accepted through this site.</p><div class="wpcpm-ui-actions" id="t-actions"><a class="wpcpm-btn wpcpm-btn--secondary" href="#d">Download the accepted agreement</a></div>'
			+ '<form><input type="hidden" name="a" value="1"><p class="wpcpm-ui-intro" id="t-replace">Replace it by uploading a newer signed copy.</p><fieldset class="wpcpm-ui-choices wpcpm-ui-field" id="t-kind"><legend class="wpcpm-ui-choices__legend">Which agreement is this?</legend><div class="wpcpm-ui-choices__options"><label class="wpcpm-ui-choice"><input type="radio" class="wpcpm-ui-choice__input" name="k"><span class="wpcpm-ui-choice__text"><span class="wpcpm-ui-choice__words">An agreement of our own, signed</span><span class="wpcpm-ui-choice__hint">An Administrator reads this one in full.</span></span></label></div></fieldset><input type="hidden" name="s" value="0"><div class="wpcpm-ui-choices wpcpm-ui-choices--alone" id="t-tick"><label class="wpcpm-ui-choice"><input type="checkbox" class="wpcpm-ui-choice__input" name="s" value="1"><span class="wpcpm-ui-choice__text"><span class="wpcpm-ui-choice__words">This document is signed.</span></span></label></div></form>'
			+ '<h3 class="wpcpm-ui-h">What the students did</h3><p class="wpcpm-ui-intro wpcpm-ui-intro--muted" id="t-read">This section is read from the program records.</p><div class="wpcpm-ui-field"><label class="wpcpm-ui-field__label" id="t-say" for="t-ta">What you want to say here</label><textarea class="wpcpm-ui-field__control" id="t-ta"></textarea></div>'
			+ '<p class="wpcpm-ui-intro" id="t-enroll">Nothing is created until you have seen what the list was understood to say.</p><form><input type="hidden" name="b" value="1"><div class="wpcpm-ui-field"><label class="wpcpm-ui-field__label" id="t-program" for="t-p">Program</label><select class="wpcpm-ui-field__control" id="t-p"></select></div></form></section></div>';
		const rhythm10 = {};
		for (const [w, win] of [[960, 1280], [358, 390]]) {
			const f = join(tmp, `f10-${w}.html`);
			writeFileSync(f, mod.page([{ name: 'f10', html: f10 }], [w], fresh));
			const r = await browser.newPage({ viewport: { width: win, height: 900 } });
			await r.goto(pathToFileURL(f).href, { waitUntil: 'load' });
			rhythm10[w] = await r.evaluate(() => {
				const b = id => document.getElementById(id).getBoundingClientRect();
				const legend = document.querySelector('#t-kind legend').getBoundingClientRect();
				return { buttonToIntro: Math.round(b('t-replace').top - b('t-actions').bottom), introToField: Math.round(legend.top - b('t-replace').bottom), choicesToTick: Math.round(b('t-tick').top - b('t-kind').bottom), mutedToLabel: Math.round(b('t-say').top - b('t-read').bottom), enrollToLabel: Math.round(b('t-program').top - b('t-enroll').bottom) };
			});
			await r.close();
		}
		out(JSON.stringify(rhythm10) === JSON.stringify({ 358: { buttonToIntro: 16, introToField: 8, choicesToTick: 14, mutedToLabel: 8, enrollToLabel: 8 }, 960: { buttonToIntro: 16, introToField: 8, choicesToTick: 14, mutedToLabel: 8, enrollToLabel: 8 } }), 'a block under an action row is 16px under it, an intro (muted or not) 8px over its first field, and a field 14px under a choice group, a hidden field between or not, at 960 and 358', rhythm10);
		// "Required" after a label's words (Gate B round 2, F12, ruled): on the Institution Dashboard a need word that wraps
		// onto a line of its own starts at the lines' edge; beside the words its gap is today's, within 0.5px (today's is
		// drawn on the Administrator Dashboard's page, whose sheets are the same parts with no rule of this page's); a label
		// that wraps elsewhere keeps the word on its last line at today's gap. The parts' markup as WPCPM_UI prints it.
		const needAfter = ' <span class="wpcpm-ui-field__need">Required</span>';
		const needCard = () => fold
			+ `<div class="wpcpm-ui-field"><label class="wpcpm-ui-field__label" id="q-field" for="q1">Name of the person we should contact${ needAfter }</label><input type="text" class="wpcpm-ui-field__control" id="q1"></div>`
			+ `<fieldset class="wpcpm-ui-choices wpcpm-ui-field"><legend class="wpcpm-ui-choices__legend" id="q-group">In which languages do your students study?${ needAfter }</legend><div class="wpcpm-ui-choices__options"><label class="wpcpm-ui-choice"><input type="checkbox" class="wpcpm-ui-choice__input"><span class="wpcpm-ui-choice__text"><span class="wpcpm-ui-choice__words">English</span></span></label></div></fieldset>`
			+ `<div class="wpcpm-ui-choices wpcpm-ui-choices--alone"><label class="wpcpm-ui-choice"><input type="checkbox" class="wpcpm-ui-choice__input"><span class="wpcpm-ui-choice__text"><span class="wpcpm-ui-choice__words" id="q-tick">These students have been notified that their name and email address are shared with the WordPress Foundation for the WordPress Credits Program.${ needAfter }</span></span></label></div>`
			+ `<div class="wpcpm-ui-field wpcpm-ui-file"><label class="wpcpm-ui-field__label" id="q-file" for="q2">The signed agreement, as a PDF of up to 10 MB${ needAfter }</label><input type="file" id="q2"></div>`
			// A need word of two words, as a translation may have (round 3, R5): its own width is today's.
			+ '<div class="wpcpm-ui-field"><label class="wpcpm-ui-field__label" id="q-two" for="q4">Email <span class="wpcpm-ui-field__need">Pole wymagane</span></label><input type="text" class="wpcpm-ui-field__control" id="q4"></div>'
			+ `<div class="wpcpm-ui-field"><label class="wpcpm-ui-field__label" id="q-else" for="q3">Page about WordPress Credits on your institution's website${ needAfter }</label><input type="text" class="wpcpm-ui-field__control" id="q3"></div>`
			+ '</div></details></section>';
		// `tight`: each box made as wide as its words on one line, so the need word wraps alone (as the four labels do at
		// 390 on the site); the last label made 60% as wide as its words, so it wraps there and keeps the word beside.
		const needOf = async (html, surface, w, win, tight) => {
			const f = join(tmp, `need-${surface}-${w}-${tight ? 't' : 'n'}.html`);
			writeFileSync(f, mod.page([{ name: 'need', html, surface }], [w], fresh));
			const r = await browser.newPage({ viewport: { width: win, height: 1200 } });
			await r.goto(pathToFileURL(f).href, { waitUntil: 'load' });
			await r.evaluate(t => ['q-field', 'q-group', 'q-tick', 'q-file', 'q-else'].forEach(id => {
				const host = document.getElementById(id);
				const box = host.closest('.wpcpm-ui-field, .wpcpm-ui-choices');
				const span = document.createElement('span');
				span.style.whiteSpace = 'nowrap';
				span.style.font = getComputedStyle(host).font;
				span.textContent = host.firstChild.textContent.trimEnd();
				document.body.appendChild(span);
				const one = span.getBoundingClientRect().width;
				span.remove();
				const lead = host.getBoundingClientRect().left - box.getBoundingClientRect().left;
				box.style.width = 'q-else' === id ? Math.round(one * 0.6) + 'px' : t ? Math.ceil(one + lead + 2) + 'px' : '';
			}), tight);
			const got = await r.evaluate(() => Object.fromEntries(['q-field', 'q-group', 'q-tick', 'q-file', 'q-else', 'q-two'].map(id => {
				const host = document.getElementById(id);
				const words = host.firstChild;
				const word = document.createRange();
				word.selectNodeContents(host.querySelector('.wpcpm-ui-field__need').firstChild);
				const at = word.getClientRects()[0];
				const lines = document.createRange();
				lines.setStart(words, 0);
				lines.setEnd(words, words.textContent.trimEnd().length);
				const rects = [...lines.getClientRects()];
				const last = rects[rects.length - 1];
				const width = Math.round(word.getBoundingClientRect().width * 100) / 100;
				return [id, at.top > last.bottom - 1 ? { own: Math.round((at.left - rects[0].left) * 100) / 100, width } : { gap: Math.round((at.left - last.right) * 100) / 100, lines: new Set(rects.map(x => Math.round(x.top))).size, width }];
			})));
			await r.close();
			return got;
		};
		const today = await needOf('<div class="wpcpm-dashboard wpcpm-administrator wpcpm-administrator--overview wpcpm-ui-on">' + needCard() + '</div>', 'administrator', 960, 1280, false);
		const wide = await needOf('<div class="wpcpm-dashboard wpcpm-institution wpcpm-ui-on">' + needCard() + '</div>', 'institution', 960, 1280, false);
		const phone = await needOf('<div class="wpcpm-dashboard wpcpm-institution wpcpm-ui-on">' + needCard() + '</div>', 'institution', 358, 390, true);
		const sameGap = [ 'q-field', 'q-group', 'q-tick', 'q-file', 'q-else' ].every(id => today[id].gap !== undefined && wide[id].gap !== undefined && Math.abs(today[id].gap - wide[id].gap) <= 0.5);
		const wrapped = [ 'q-field', 'q-group', 'q-tick', 'q-file' ].every(id => phone[id].own !== undefined && Math.abs(phone[id].own) <= 0.5);
		const elsewhere = wide['q-else'].lines > 1 && Math.abs(wide['q-else'].gap - today['q-else'].gap) <= 0.5;
		const twoWords = Math.abs(wide['q-two'].width - today['q-two'].width) <= 0.5 && Math.abs(wide['q-two'].gap - today['q-two'].gap) <= 0.5;
		out(sameGap && wrapped && elsewhere && twoWords, '"Required" beside the words keeps today\'s gap within 0.5px at 1280 (a field, a choice group, a tick, a file box), starts at the lines\' edge when it wraps alone at 390 under the four labels, stays on the last line of a label that wraps elsewhere, and a need word of two words keeps its own width', { today, wide, phone });
		// The census on the parts' markup (Task 27b): a set's and a group's legends, as WPCPM_UI prints them, draw no GAP
		// and no EDGE fault through the harness's own run, at 960 and 358 (every real case of the suites is drawn by the
		// block after this one); and on the Agreement view's upload form the census reads the rhythm the checks above read
		// with their own hands. (That drawing joins pieces of three screens, so its own last pairs are not a screen's.)
		const runMod = await import(pathToFileURL(join(plugin, 'bin/ui/layout/run.mjs')).href);
		const real = await runMod.measureCases([{ name: 'f10', html: f10 }, { name: 'sets', html: sets }], [960, 358], { pluginDir: plugin, themeDir: theme, fixtureDir: join(tmp, 'fresh') });
		const spacing = real.results.filter(r => 'sets' === r.name).flatMap(r => r.faults.filter(f => /^(GAP|EDGE) /.test(f)).map(f => r.w + ' ' + f));
		out(0 === spacing.length && 3 === real.results.filter(r => 'sets' === r.name).length, 'a set\'s and a group\'s legends over their fields draw no GAP and no EDGE fault in the harness\'s run, at 960 (folded and open) and 358', spacing);
		const pair = (name, u, l) => real.results.filter(r => r.name === name).map(r => (r.census.gaps.find(g => g.u === u && g.l === l) || {}).gap);
		const reads = { introToGroup: pair('f10', 'paragraph', 'choice group'), groupToTick: pair('f10', 'choice group', 'tick'), rowToIntro: pair('f10', 'action row', 'paragraph'), mutedToField: pair('f10', 'muted line', 'field'), legendToOption: pair('sets', 'legend', 'options') };
		out(JSON.stringify(reads) === JSON.stringify({ introToGroup: [8, 8, 8], groupToTick: [14, 14, 14], rowToIntro: [16, 16, 16], mutedToField: [8, 8, 8], legendToOption: [6, 6, 6] }), 'and its census reads them as the checks above do: an intro 8px over its group, a tick 14px under it, a sentence 16px under an action row, a muted intro 8px over a field, a legend 6px over its option, at each window', reads);
		const legendEdges = real.results.flatMap(r => r.census.edges.filter(e => 'legend' === e.k));
		out(0 === legendEdges.length && real.results.every(r => r.census.zeroEdges > 0), 'and every legend there starts at its fields\' edge: no legend edge off, the edges on counted', legendEdges);
		// 20 Nov 2026: what is hidden on purpose does not widen its cell (the cohort timeline's month tooltips). A 40px cell
		// whose wide child is visibility hidden is no CELL; the same cell with the child shown is one, at 358.
		const cell = vis => `<section class="wpcpm-ui-block"><div style="overflow:hidden;position:relative;width:40px"><span>Jan</span><span style="left:0;position:absolute;top:0;white-space:nowrap;visibility:${ vis }">A tooltip far wider than its month cell</span></div></section>`;
		// 1.123.104, round 6 (the outside review): a hidden wrapper whose child sets visibility visible again is seen, so the
		// text it holds, cut by the box, is a CELL.
		const shownInsideHidden = '<section class="wpcpm-ui-block"><div style="height:20px;overflow:hidden;position:relative;width:40px"><span style="left:0;position:absolute;top:0;visibility:hidden"><span style="visibility:visible;white-space:nowrap">A long text that its box cuts</span></span></div></section>';
		const tips = await runMod.measureCases([{ name: 'tip hidden', html: cell('hidden') }, { name: 'tip shown', html: cell('visible') }, { name: 'shown inside a hidden wrapper', html: shownInsideHidden }], [358], { pluginDir: plugin, themeDir: theme, fixtureDir: join(tmp, 'fresh') });
		const cellsOf = name => tips.results.filter(r => r.name === name).flatMap(r => r.faults.filter(f => /^CELL /.test(f)));
		// 20 Nov 2026: a row link whose word stays for assistive technology and whose hit area is its ::after (the Overview's
		// Mentor applications row, the parts at a main area of 358) is not a CELL; a 1px box with overflow hidden and words
		// in it but no stretched ::after still is one.
		const rowLinkCase = '<div class="wpcpm-dashboard wpcpm-administrator wpcpm-administrator--overview"><section class="wpcpm-administrator__card wpcpm-ui-fold-card"><div class="wpcpm-ui-fold wpcpm-ui-fold--row"><div class="wpcpm-ui-fold__head"><h3 class="wpcpm-ui-fold__title">Mentor applications</h3><span class="wpcpm-ui-fold__phrase">4 waiting</span><span class="wpcpm-ui-fold__end"><span class="wpcpm-ui-fold__help-slot" aria-hidden="true"></span></span><span class="wpcpm-ui-fold__ext" aria-hidden="true"></span><a class="wpcpm-btn wpcpm-btn--secondary" href="#review">Review<span class="screen-reader-text"> on the Mentors screen</span></a></div></div></section></div>';
		const squeezed = '<section class="wpcpm-ui-block"><div style="height:1px;overflow:hidden;width:1px">Review the applications</div></section>';
		// Round 5: a row that lost its positioning would let the ::after stretch over a larger ancestor while its insets still
		// read 0px, so the parts' row link in a row of position static is still a CELL.
		const staticRow = '<style>.h-static-row{position:static!important}</style>' + rowLinkCase.replace('wpcpm-ui-fold wpcpm-ui-fold--row"', 'wpcpm-ui-fold wpcpm-ui-fold--row h-static-row"');
		// 1.123.104, round 6 (the outside review): a row link that is itself positioned lays its ::after out against its own
		// 1px box, though its insets still read 0px, so it is still a CELL.
		const positionedLink = '<style>.h-rel-link{position:relative!important}</style>' + rowLinkCase.replace('<a class="wpcpm-btn wpcpm-btn--secondary"', '<a class="wpcpm-btn wpcpm-btn--secondary h-rel-link"');
		const links = await runMod.measureCases([{ name: 'row link', html: rowLinkCase, surface: 'administrator' }, { name: 'squeezed box', html: squeezed }, { name: 'row link, static row', html: staticRow, surface: 'administrator' }, { name: 'row link, positioned link', html: positionedLink, surface: 'administrator' }], [358], { pluginDir: plugin, themeDir: theme, fixtureDir: join(tmp, 'fresh') });
		const linkCells = name => links.results.filter(r => r.name === name).flatMap(r => r.faults.filter(f => /^CELL /.test(f)));
		// Round 4 of 20 Nov 2026: the two rules stay blind to nothing real. A 100px flex box with its overflow hidden holding a
		// 60px visibility hidden placeholder in the flow and a 70px label is a CELL (the placeholder holds its room); a box
		// squeezed to 1px with its overflow hidden and a small absolutely placed ::after icon, not the parts' row link, is one.
		const stays = await runMod.measureCases([
			{ name: 'placeholder in the flow', html: '<section class="wpcpm-ui-block"><div style="display:flex;overflow:hidden;width:100px"><span style="flex:none;visibility:hidden;width:60px">Kept room</span><span style="flex:none;white-space:nowrap">Cut label</span></div></section>' },
			{ name: 'squeezed icon box', html: '<style>.h-icon-box{display:block;height:1px;overflow:hidden;position:relative;width:1px}.h-icon-box::after{content:"";height:8px;left:0;position:absolute;top:0;width:8px}</style><section class="wpcpm-ui-block"><a class="h-icon-box" href="#open">Open the yearly report</a></section>' },
		], [358], { pluginDir: plugin, themeDir: theme, fixtureDir: join(tmp, 'fresh') });
		const staysCells = name => stays.results.filter(r => r.name === name).flatMap(r => r.faults.filter(f => /^CELL /.test(f)));
		out(1 === staysCells('placeholder in the flow').length && 1 === staysCells('squeezed icon box').length, 'a visibility hidden placeholder that holds room in the flow does not hide the cut label beside it, and a box squeezed to 1px with a small absolute ::after icon that is not the parts\' row link is still a CELL', { placeholder: staysCells('placeholder in the flow'), icon: staysCells('squeezed icon box') });
		// Round 4 of 20 Nov 2026: the Usage chart's month row at main 358 with month names of five letters, as a language with
		// longer short names prints them: each name shown is centered on its month, and nothing is a CELL or an OVERFLOW.
		const fiveMonths = ['Decem', 'Janua', 'Febru', 'March', 'April', 'Mayyy', 'Junee', 'Julyy', 'Augus', 'Septe', 'Octob', 'Novem'];
		const usageChart = '<div class="wpcpm-sponsor__cards"><section class="wpcpm-sponsor__card"><details id="wpcpm-sponsor-usage" class="wpcpm-group wpcpm-group__disclosure" open><summary class="wpcpm-group__summary"><h3 class="wpcpm-group__title">Usage</h3></summary><div class="wpcpm-group__body"><div class="wpcpm-chart wpcpm-usage__chart"><div class="wpcpm-chart__frame"><div class="wpcpm-chart__scale" aria-hidden="true"><span class="wpcpm-chart__tick" style="bottom:0%">0</span><span class="wpcpm-chart__tick" style="bottom:100%">4</span></div><div class="wpcpm-chart__plot" role="img" aria-label="Claims">' + fiveMonths.map(() => '<div class="wpcpm-chart__month"><span class="wpcpm-chart__bar wpcpm-chart__bar--1" style="height:50%"></span></div>').join('') + '</div><ol class="wpcpm-chart__months" aria-hidden="true">' + fiveMonths.map(m => '<li>' + m + '</li>').join('') + '</ol></div></div></div></details></section></div>';
		const five = await runMod.measureCases([{ name: 'five-letter months', html: usageChart, surface: 'sponsor/reached' }], [358], { pluginDir: plugin, themeDir: theme, fixtureDir: join(tmp, 'fresh') });
		const fiveFaults = five.results.flatMap(r => r.faults.filter(f => /^(CELL|OVERFLOW|H-SCROLL) /.test(f)));
		out(0 === fiveFaults.length && 1 === five.results.length, 'the Usage chart\'s month row at main 358 with month names of five letters draws no CELL, OVERFLOW or H-SCROLL', fiveFaults);
		// 25 Dec 2026: the kit's table with a cell on its row header's line keeps the name clear of it. Each table at every
		// width of its own stacked range (a plain table under 800px of the main area, a wide one under 880px, a 936 one
		// under 936px), the edges of the single column and of the lines (479, 480) among them: stacked at each, and no
		// OVERLAP of the name and the tag, nor any OVERFLOW, CELL or H-SCROLL.
		const joinsWidths = { one: [358, 479, 480, 569, 736, 799], three: [358, 479, 480, 569, 736, 799], wide: [358, 479, 480, 569, 736, 799, 879], wide936: [358, 479, 480, 569, 736, 799, 879, 935] };
		const joinsFaults = [];
		let joinsDrawn = 0;
		for (const k of Object.keys(joinsWidths)) {
			const res = await runMod.measureCases([{ name: k, html: (expect.joins || {})[k] || '', surface: 'administrator' }], joinsWidths[k], { pluginDir: plugin, themeDir: theme, fixtureDir: join(tmp, 'fresh') });
			joinsDrawn += res.results.length;
			res.results.forEach(r => {
				if (1 !== r.tables.length || 'table' === r.tables[0]) { joinsFaults.push(k + ' ' + r.w + ' is not one stacked table: ' + JSON.stringify(r.tables)); }
				r.faults.filter(f => /^(OVERLAP|OVERFLOW|CELL|H-SCROLL) /.test(f)).forEach(f => joinsFaults.push(k + ' ' + r.w + ' ' + f.slice(0, 80)));
			});
		}
		out(0 === joinsFaults.length && 30 === joinsDrawn, 'the kit\'s table with a cell on its row header\'s line (one pair, three, a wide table\'s six, a 936 table\'s seven) keeps a hundred-letter name clear of the tag at every width of its stacked range: no OVERLAP, OVERFLOW, CELL or H-SCROLL in 30 drawings (from 800px of the main area a width is drawn with the menu folded and with it open)', { drawn: joinsDrawn, faults: joinsFaults });
		out(1 === linkCells('row link, static row').length, 'the parts\' row link in a row that is not positioned is still a CELL: its ::after would stretch over a larger ancestor', linkCells('row link, static row'));
		out(0 === linkCells('row link').length && 1 === linkCells('squeezed box').length, 'a row link whose word stays for assistive technology and whose hit area is its ::after is not a CELL at main 358; a 1px box with overflow hidden and words but no stretched ::after still is one', { rowLink: linkCells('row link'), squeezed: linkCells('squeezed box') });
		out(0 === cellsOf('tip hidden').length && 1 === cellsOf('tip shown').length && /^CELL JanA tooltip/.test(cellsOf('tip shown')[0] || ''), 'a cell whose wide child is hidden on purpose (visibility hidden) is not a CELL; the same cell with the child shown is one', { hidden: cellsOf('tip hidden'), shown: cellsOf('tip shown') });
		out(1 === cellsOf('shown inside a hidden wrapper').length, 'a hidden wrapper out of the flow whose child sets visibility visible again does not hide the cut text: it is a CELL', cellsOf('shown inside a hidden wrapper'));
		out(1 === linkCells('row link, positioned link').length, 'the parts\' row link that is itself positioned is still a CELL: its ::after covers the 1px link, not the row', linkCells('row link, positioned link'));
		// Gate B round 3, R4: F1's one-row second piece is the fold's own head's: a portrait fold drawn inside a plain inner
		// fold keeps its second piece under its name, at 960.
		const nestedF = join(tmp, 'nested-portrait.html');
		writeFileSync(nestedF, mod.page([{ name: 'nested', html: fold + `<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open><summary class="wpcpm-ui-fold__head"><span class="wpcpm-ui-fold__lead"><span class="wpcpm-ui-fold__title">Students</span><span class="wpcpm-ui-fold__second">(two)</span></span>${ chev }</summary><div class="wpcpm-ui-fold__body">` + portrait(false, 'r4-photo') + '</div></details></div></details></section>' }], [960], fresh));
		const nr = await browser.newPage({ viewport: { width: 1280, height: 900 } });
		await nr.goto(pathToFileURL(nestedF).href, { waitUntil: 'load' });
		const nested = await nr.evaluate(() => { const s = document.querySelector('#r4-photo > summary'); const t = s.querySelector('.wpcpm-ui-fold__title').getBoundingClientRect(); const n = s.querySelector('.wpcpm-ui-fold__second').getBoundingClientRect(); return { lead: getComputedStyle(s.querySelector('.wpcpm-ui-fold__lead')).display, under: n.top >= t.bottom - 1 }; });
		await nr.close();
		out('block' === nested.lead && nested.under, 'a portrait fold inside a plain inner fold keeps its second piece under its name (F1\'s rule reaches only the fold\'s own head)', nested);
		// Task 28 fix round 2, X14: Tracks offered with none listed: "None listed yet." stands 16px over the sentence that
		// follows it, word to word (the empty line's own 12px under its words is for a heading after it, which keeps 24px).
		const x14f = join(tmp, 'x14.html');
		writeFileSync(x14f, mod.page([{ name: 'x14', html: fold + '<h4 class="wpcpm-ui-h">Tracks offered</h4><p class="wpcpm-ui-list__empty" id="x14-empty">None listed yet.</p><p class="wpcpm-ui-intro wpcpm-ui-intro--muted" id="x14-note">The program sets the tracks your institution offers.</p><p class="wpcpm-ui-list__empty" id="x14-empty2">None listed yet.</p><h4 class="wpcpm-ui-h" id="x14-h">Next</h4><p class="wpcpm-ui-intro">x</p></div></details></section>' }], [960], fresh));
		const x14t = await browser.newPage({ viewport: { width: 1280, height: 900 } });
		await x14t.goto(pathToFileURL(x14f).href, { waitUntil: 'load' });
		const x14 = await x14t.evaluate(() => { const words = id => { const e = document.getElementById(id); const c = getComputedStyle(e); const r = e.getBoundingClientRect(); return { top: r.top + parseFloat(c.paddingTop) + parseFloat(c.borderTopWidth), bottom: r.bottom - parseFloat(c.paddingBottom) - parseFloat(c.borderBottomWidth) }; }; return { note: Math.round(words('x14-note').top - words('x14-empty').bottom), heading: Math.round(words('x14-h').top - words('x14-empty2').bottom) }; });
		await x14t.close();
		out(16 === x14.note && 24 === x14.heading, 'None listed yet. stands 16px over the sentence after it, word to word, and 24px over a heading', x14);
		// Task 28 fix round 2, X12; the parts' own since 1.123.145: in a list of names at main 358, a name that fits the row on
		// one line keeps it and its tag goes under it (the tag at the row's start, 8px under the name); a 60-character name is
		// longer than the row and breaks, its tag under it too; the facts and the action keep their lines. The same in a row
		// with a note, whose action stands under it, and in a list in four columns whose rows are selected; a short tag that
		// leaves the name whole stays beside it, at the line's end.
		const x12row = (id, name) => `<li class="wpcpm-ui-list__row" id="${ id }"><div class="wpcpm-ui-list__line"><span class="wpcpm-ui-list__name">${ name }</span><span class="wpcpm-status" title="The program writes to this address about the institution.">the institution&#039;s contact</span><span class="wpcpm-ui-list__facts"><span class="wpcpm-ui-item__fact">person@example.org</span><span class="wpcpm-ui-item__fact">Representative</span></span><div class="wpcpm-ui-list__act"><button type="button" class="wpcpm-btn wpcpm-btn--quiet">Remove</button></div></div></li>`;
		const x12note = x12row('x12-note', 'Robin Example').replace('wpcpm-ui-list__row"', 'wpcpm-ui-list__row wpcpm-ui-list__row--note"').replace('</div></div></li>', '</div></div><p class="wpcpm-ui-list__note">Not signed in yet.</p></li>');
		const x12pick = x12row('x12-pick', 'Westgate Example University').replace('wpcpm-ui-list__row"', 'wpcpm-ui-list__row wpcpm-ui-list__row--pick"').replace('><div class="wpcpm-ui-list__line">', '><label class="wpcpm-ui-pick"><input type="checkbox" class="wpcpm-ui-pick__box"></label><div class="wpcpm-ui-list__line">').replace('the institution&#039;s contact', 'Not assigned');
		const x12beside = x12row('x12-beside', 'Quinn Example').replace('the institution&#039;s contact', 'Held');
		const x12f = join(tmp, 'x12.html');
		writeFileSync(x12f, mod.page([{ name: 'x12', html: fold + '<ul class="wpcpm-ui-list wpcpm-ui-list--under">' + x12row('x12-short', 'Quinn Example') + x12row('x12-long', 'Exampleinstitutionmemberwithaverylongname Example Personname') + x12note + x12beside + '</ul><ul class="wpcpm-ui-list wpcpm-ui-list--names">' + x12pick + '</ul></div></details></section><section class="wpcpm-institution__waiting"><h2 class="wpcpm-ui-h">Waiting for you</h2><ul class="wpcpm-ui-list">' + x12row('x12-sentence', 'Your semester report for January to June 2026 is ready') + '</ul></section>' }], [358], fresh));
		const x12t = await browser.newPage({ viewport: { width: 390, height: 900 } });
		await x12t.goto(pathToFileURL(x12f).href, { waitUntil: 'load' });
		const x12 = await x12t.evaluate(() => { const o = {}; for (const id of ['x12-short', 'x12-long', 'x12-note', 'x12-beside', 'x12-pick', 'x12-sentence']) { const row = document.getElementById(id); const b = s => row.querySelector(s).getBoundingClientRect(); const n = b('.wpcpm-ui-list__name'), t = b('.wpcpm-status'), f = b('.wpcpm-ui-list__facts'), a = b('.wpcpm-ui-list__act .wpcpm-btn'), m = row.querySelector('.wpcpm-ui-list__note'); o[id] = { actUnderNote: ! m || (m.getBoundingClientRect().top >= f.bottom - 0.5 && a.top >= m.getBoundingClientRect().bottom - 0.5), nameLines: Math.round(n.height / 20), tagUnder: Math.round(t.top - n.bottom) >= 0, tagAtStart: Math.round(t.left - n.left), factsUnder: f.top >= t.bottom - 0.5, actUnder: a.top >= f.bottom - 0.5, tagAtEnd: Math.round(row.getBoundingClientRect().right - t.right) }; } return o; });
		await x12t.close();
		// Fix round 2's ruling on X12: a row whose title is a sentence, an Overview row, keeps the parts' grid, its tag beside
		// the title at the line's end.
		out(x12['x12-short'].nameLines === 1 && x12['x12-short'].tagUnder && 0 === x12['x12-short'].tagAtStart && x12['x12-long'].nameLines === 2 && x12['x12-long'].tagUnder && 0 === x12['x12-long'].tagAtStart && ['x12-note', 'x12-pick'].every(k => x12[k].nameLines === 1 && x12[k].tagUnder && 0 === x12[k].tagAtStart) && x12['x12-beside'].nameLines === 1 && !x12['x12-beside'].tagUnder && 0 === x12['x12-beside'].tagAtEnd && ['x12-short', 'x12-long', 'x12-note', 'x12-beside', 'x12-pick'].every(k => x12[k].factsUnder && x12[k].actUnder && x12[k].actUnderNote) && !x12['x12-sentence'].tagUnder && 0 === x12['x12-sentence'].tagAtEnd, 'in a list of names a name that fits the row keeps its line and a tag that would break it goes under it at main 358, in a row with a note and in one that is selected too, a short tag stays beside it, a 60-character name breaks with its tag under it; an Overview row keeps its tag beside its sentence at the line\'s end', x12);
		// Task 28 fix round 2, X10: a label that carries a need word is as tall as its words: a one-line label with "Required"
		// is 20px, the same label without it 20px, at 1280 (main 960); a label whose need word wraps is 40px, its two lines
		// 20px apart, at 390 (main 358): a field, a choice group's legend, a tick and a file box.
		const x10 = {};
		for (const [w, size] of [[960, 'short'], [358, 'long']]) {
			const nf = join(tmp, 'x10-' + w + '.html');
			const pieces = Object.entries(expect.needs[size]).map(([k, v]) => Object.entries(v).map(([kind, h]) => `<div id="x10-${ k }-${ kind }">${ h }</div>`).join('')).join('');
			writeFileSync(nf, mod.page([{ name: 'x10', html: fold + pieces + '</div></details></section>' }], [w], fresh));
			const nt = await browser.newPage({ viewport: { width: w < 800 ? w + 32 : w + 320, height: 900 } });
			await nt.goto(pathToFileURL(nf).href, { waitUntil: 'load' });
			x10[w] = await nt.evaluate(() => { const o = {}; for (const kind of ['field', 'legend', 'tick', 'file']) { const need = document.querySelector('#x10-with-' + kind + ' .wpcpm-ui-field__need'); const L = need.parentElement; const bare = document.querySelector('#x10-without-' + kind + ' ' + L.tagName.toLowerCase() + '.' + L.classList[0]); const top = L.getBoundingClientRect().top; const r = document.createRange(); r.selectNodeContents(L); o[kind] = { with: Math.round(L.getBoundingClientRect().height), without: Math.round(bare.getBoundingClientRect().height), lines: [...new Set([...r.getClientRects()].filter(x => x.width > 0).map(x => Math.round(x.top - top)))].sort((a, b) => a - b) }; } return o; });
			await nt.close();
		}
		const x10ok = ['field', 'legend', 'tick', 'file'].every(k => x10[960][k].with === 20 && x10[960][k].without === 20 && x10[358][k].with === 40 && 2 === x10[358][k].lines.length && 20 === x10[358][k].lines[1] - x10[358][k].lines[0]);
		out(x10ok, 'a label with "Required" is as tall as its words: 20px on one line as without it at 1280, 40px with its two lines 20px apart where the word wraps at 390 (a field, a legend, a tick, a file box)', x10);
		// Task 28 fix round 2, X1: a run of inner folds as a list, on the part's own markup, at 960 and 358: the second fold
		// starts where the first ends with one line between them (the first's bottom hairline, the second's top none), no
		// bullet and no inset (the items and the folds at the intro's left edge), and the list 16px under the intro by its
		// own margin: in a block whose text is 10px too, where a list's default margin would be 10px.
		const x1 = {};
		for (const w of [960, 358]) {
			const xf = join(tmp, 'x1-' + w + '.html');
			writeFileSync(xf, mod.page([{ name: 'x1', html: fold + '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted" id="x1-intro">On the program now.</p>' + expect.folds + '</div></details></section><section class="wpcpm-ui-block" style="font-size:10px"><p class="wpcpm-ui-intro" id="x1-intro2">In a block.</p>' + expect.folds.replace(/x1-a/g, 'x1-c').replace(/x1-b/g, 'x1-d') + '</section>' }], [w], fresh));
			const xt = await browser.newPage({ viewport: { width: w < 800 ? w + 32 : w + 300, height: 900 } });
			await xt.goto(pathToFileURL(xf).href, { waitUntil: 'load' });
			x1[w] = await xt.evaluate(() => { const r = id => document.getElementById(id).getBoundingClientRect(); const a = document.getElementById('x1-a'), b = document.getElementById('x1-b'), ul = a.closest('.wpcpm-ui-folds'), li = a.parentElement, i = r('x1-intro'); return { list: !!ul && li.matches('.wpcpm-ui-folds__item'), meet: Math.round(r('x1-b').top - r('x1-a').bottom), lines: [getComputedStyle(a).borderBottomWidth, getComputedStyle(b).borderTopWidth], bullet: getComputedStyle(li).listStyleType, inset: [Math.round(li.getBoundingClientRect().left - i.left), Math.round(r('x1-a').left - i.left), Math.round(r('x1-b').left - i.left)], under: Math.round(ul.getBoundingClientRect().top - i.bottom), firstUnder: Math.round(r('x1-a').top - i.bottom), margins: [getComputedStyle(ul).marginTop, getComputedStyle(ul).marginBottom, getComputedStyle(ul).paddingLeft], inBlock: [Math.round(document.getElementById('x1-c').closest('.wpcpm-ui-folds').getBoundingClientRect().top - r('x1-intro2').bottom), getComputedStyle(document.getElementById('x1-c').closest('.wpcpm-ui-folds')).marginTop] }; });
			await xt.close();
		}
		const x1want = { list: true, meet: 0, lines: ['1px', '0px'], bullet: 'none', inset: [0, 0, 0], under: 16, firstUnder: 16, margins: ['16px', '0px', '0px'], inBlock: [16, '16px'] };
		out([960, 358].every(w => JSON.stringify(x1[w]) === JSON.stringify(x1want)), 'a run of inner folds as a list (WPCPM_UI::inner_list()): the second fold starts where the first ends with one line between them, no bullet and no inset, the list 16px under the intro by its own margin, in a fold\'s body and in a block, and none below it, at 960 and 358', x1);
		// The folds of a card under its Decide area start 24px below it, whether they come as a list or as one bare fold, at 1280
		// and 390; the room under a table stays 16px and two folds of a run keep none between them. Measured from the
		// area's last box to the first fold's top hairline (the fold's own top edge).
		const gap = {};
		for (const w of [1280, 390]) {
			const gf = join(tmp, 'gap-' + w + '.html');
			writeFileSync(gf, mod.page([{ name: 'gap', html: '<div class="wpcpm-dashboard wpcpm-institution wpcpm-ui-on">' + expect.decide.list + '</div><div class="wpcpm-dashboard wpcpm-institution wpcpm-ui-on">' + expect.decide.bare + '</div><div class="wpcpm-dashboard wpcpm-institution wpcpm-ui-on">' + expect.decide.run + '</div><div class="wpcpm-dashboard wpcpm-institution wpcpm-ui-on">' + expect.decide.table + '</div>' }], [w], fresh));
			const gt = await browser.newPage({ viewport: { width: w < 800 ? w + 32 : w + 300, height: 900 } });
			await gt.goto(pathToFileURL(gf).href, { waitUntil: 'load' });
			gap[w] = await gt.evaluate(() => {
				const r = el => el.getBoundingClientRect();
				const area = id => document.getElementById(id);
				return {
					list: Math.round(r(document.getElementById('g1-a')).top - r(area('g1')).bottom),
					bare: Math.round(r(document.getElementById('g2-a')).top - r(area('g2')).bottom),
					between: Math.round(r(document.getElementById('g3-b')).top - r(document.getElementById('g3-a')).bottom),
					afterTable: Math.round(r(document.getElementById('g4-a')).top - r(document.getElementById('g4-table')).bottom),
					listFolds: document.querySelectorAll('#g1 + .wpcpm-ui-folds .wpcpm-ui-fold--inner').length,
				};
			});
			await gt.close();
		}
		const gapWant = { list: 24, bare: 24, between: 0, afterTable: 16, listFolds: 2 };
		out([1280, 390].every(w => JSON.stringify(gap[w]) === JSON.stringify(gapWant)), 'the folds under a Decide area stand 24px below it, as a list and as one bare fold, and the room under a table stays 16px with none between two folds of a run, at 1280 and 390', gap);
		// Task 28, W8: printing the Semester reports view prints the report. With the report's document on the page the
		// frame's bar, its side menu and the view's head have no box in print media, and the document has; on a page with
		// no document (the reports' index, any other view) the frame prints as before.
		// The account prompt is drawn inside the root above the head (WPCPM_Two_Factor::prompt(); Task 28 fix round 2, X4).
		const w8Head = '<aside class="wpcpm-2fa"><h2 class="wpcpm-2fa__title">Add a second step to your sign-in</h2><p class="wpcpm-2fa__body">A code too.</p></aside><header class="wpcpm-head"><div class="wpcpm-head__copy"><h2 class="wpcpm-head__title">Semester reports</h2></div></header>';
		const reportView = '<section class="wpcpm-ui-block" id="wpcpm-report"><h2 class="wpcpm-ui-item__title">January to June 2026</h2><div class="wpcpm-ui-doc"><article class="wpcpm-report-doc"><h2 class="wpcpm-report-doc__title">Semester report</h2><p>Body.</p></article></div></section>';
		const reportIndex = '<section class="wpcpm-ui-block" id="wpcpm-report"><ul class="wpcpm-ui-list"><li class="wpcpm-ui-list__row">January to June 2026</li></ul></section>';
		const printed = {};
		for (const [k, body] of [['report', reportView], ['index', reportIndex]]) {
			const pf = join(tmp, 'w8-' + k + '.html');
			writeFileSync(pf, mod.page([{ name: 'w8', html: w8Head + body }], [960], fresh));
			const pt = await browser.newPage({ viewport: { width: 1280, height: 900 } });
			await pt.goto(pathToFileURL(pf).href, { waitUntil: 'load' });
			await pt.evaluate(() => { const f = document.querySelector('.wpcpm-frame'); const b = f.querySelector('.wpcpm-frame__body'); const bar = document.createElement('div'); bar.className = 'wpcpm-frame__bar'; bar.textContent = 'WordPress Credits'; f.insertBefore(bar, b); const nav = document.createElement('nav'); nav.className = 'wpcpm-frame__menu'; nav.textContent = 'Overview'; b.insertBefore(nav, b.firstChild); });
			await pt.emulateMedia({ media: 'print' });
			printed[k] = await pt.evaluate(() => { const has = s => { const e = document.querySelector(s); return !!e && e.getClientRects().length > 0; }; return { bar: has('.wpcpm-frame__bar'), menu: has('.wpcpm-frame__menu'), head: has('.wpcpm-institution > .wpcpm-head'), prompt: has('.wpcpm-institution > .wpcpm-2fa'), doc: has('.wpcpm-report-doc'), list: has('#wpcpm-report .wpcpm-ui-list'), mainAtStart: 0 === Math.round(document.querySelector('.wpcpm-frame__main').getBoundingClientRect().left - document.querySelector('.wpcpm-frame__body').getBoundingClientRect().left) }; });
			await pt.close();
		}
		out(JSON.stringify(printed) === JSON.stringify({ report: { bar: false, menu: false, head: false, prompt: false, doc: true, list: false, mainAtStart: true }, index: { bar: true, menu: true, head: true, prompt: true, doc: false, list: true, mainAtStart: false } }), 'printing the Semester reports view with a report open prints the document without the frame\'s bar, its menu, the view\'s head or the account prompt, the main area across the page where the menu stood; a page with no document prints them as before', printed);
		const want = { first: 0, afterFold: [24, 8], doc: [24, 8], item: 8, nextItem: 24, waiting: 8 };
		out([960, 800, 358].every(w => JSON.stringify(gaps[w]) === JSON.stringify(want)), 'an in-card heading is 24px under the block above it (an inner fold too) and 8px over what it heads (a document, an item, the Overview\'s quiet line), the first none above, and an item\'s first block starts at its own top, at 960, 800 and 358', gaps);
	} finally {
		await browser.close();
	}
}
JS;
	$file = $tmp . 'page-check.mjs';
	file_put_contents( $file, $script );
	$lines  = array();
	$status = 0;
	exec( escapeshellarg( $node ) . ' ' . escapeshellarg( $file ) . ' ' . escapeshellarg( $root ) . ' ' . escapeshellarg( rtrim( $tmp, '/' ) ) . ' ' . escapeshellarg( (string) json_encode( $expect ) ) . ' 2>&1', $lines, $status );
	$ran = 0;
	foreach ( $lines as $line ) {
		echo $line . "\n";
		if ( 0 === strpos( $line, 'FAIL ' ) ) {
			++$fail;
			++$ran;
		} elseif ( 0 === strpos( $line, 'ok   ' ) ) {
			++$ran;
		}
	}
	ck( 'node ran the page\'s checks', $ran >= 6 );
	ck( 'and ended with a status of 0', $status, 0 );
}

// ------------------------------------------------------------------ GAP and EDGE on every suite that keeps cases
// Task 27b. The harness's normal run fails on a gap under 6px between words and a control or a button, or off the
// rhythm, on the Institution Dashboard (GAP), and on a legend off its fields' edge on any surface (EDGE): run.mjs,
// spacingFaults(). The findings the census found on 17 Nov 2026 are held here, and only here, as expected failures:
// the fix round removes each from this list as it fixes it. Each is its suite, its case, its fault (with the words
// of the two blocks) and the widths it fires at ('all': every width and window the harness draws).
// The run needs node, Playwright, Chrome and the theme folder the global styles fixture was made from
// (WPCPM_THEME_DIR); without one of them it gets one `skip` line.
echo "--- GAP and EDGE on every suite that keeps cases: the known findings, no more and no fewer\n";
$known = array(
);
$suites = array();
foreach ( glob( $root . '/bin/test-*.php' ) as $suite_file ) {
	if ( 'test-ui-layout.php' !== basename( $suite_file ) && false !== strpos( (string) file_get_contents( $suite_file ), 'wpcpm_layout_keep(' ) ) {
		$suites[] = $suite_file;
	}
}
ck( 'sixty-four suites keep cases for the harness: main\'s sixteen, since the census of 19 Nov 2026 ten more of the Administrator and Sponsor Dashboards, Site checks\' Students and mentors move, the shared filter and its bar, the enrollment card, the Students view, the Mentors view, the mentor card, the Report Cards\' shared frame drawing, the Mentor Report Card\'s calendar pieces, the Student Report Card\'s waiting rows, the Mentor Report Card in the frame, the Mentor Report Card\'s Overview, the Student Report Card in the frame, the Student Report Card\'s Overview, the Student Report Card\'s feedback forms, the Student Report Card\'s My mentor card, the Student Report Card\'s report form with My program and the report form as a proof list, the Report Card frame pages, the Mentor Report Card news rows, the mentor session forms, the Report Cards tools, the Student Report Card\'s AI Mentor card and first-week checklist and the Mentor Report Card roster and the student quiet notice, the Mentor impact view, the Mentor Status Checker\'s page, the pages and the facts of one record, Site checks\' Emails and codes to check, Tools and resources with All links, the track of a student who waits, the Student Report Card\'s Student Impact box, the mentors\' hours with Mentor activity, an added language on a mentor\'s application and in Settings, a school\'s quiet students, and a graduate who can become a mentor', count( $suites ), 64 );
$node_run = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );
if ( '' === $node_run ) {
	echo "skip the suites were not drawn: node is not on the path\n";
} else {
	// Every suite's cases in one file, each named `<suite> | <case>`, drawn in one run.
	$all_cases = array();
	$census_dir = wpcpm_test_temp_dir() . 'census/';
	mkdir( $census_dir, 0700, true );
	foreach ( $suites as $suite_file ) {
		$suite_name = preg_replace( '/^test-|\.php$/', '', basename( $suite_file ) );
		$suite_out  = $census_dir . $suite_name . '.json';
		exec( 'cd ' . escapeshellarg( $root ) . ' && WPCPM_LAYOUT_OUT=' . escapeshellarg( $suite_out ) . ' ' . escapeshellarg( PHP_BINARY ) . ' -d auto_prepend_file=' . escapeshellarg( $layout . '/dump.php' ) . ' ' . escapeshellarg( $suite_file ) . ' > /dev/null 2>&1' );
		foreach ( (array) json_decode( read_layout( $suite_out ), true ) as $case_name => $case ) {
			$all_cases[ $suite_name . ' | ' . $case_name ] = $case;
		}
	}
	file_put_contents( $census_dir . 'all.json', json_encode( (object) $all_cases ) );
	// 1 January 2027: a student's name was a link in its row's summary on the Institution Dashboard, and Add a note a link
	// in the one on My students. Each page that breaks the rule is named with what stands in its heads.
	$in_heads = array();
	foreach ( $all_cases as $case_name => $case ) {
		$controls = controls_in_summaries( $case['html'] );
		if ( array() !== $controls ) {
			$in_heads[ $case_name ] = $controls;
		}
	}
	ck( 'no link, button or field stands in a <summary>, on any page a suite keeps', $in_heads, array() );
	// And what was taken out of a head is drawn where it was, on every kept page that has it, its rows closed, at main 960,
	// 700 and 358. The name's link lies on the head's own copy of the name, line for line; Add a note lies on the box that
	// keeps its room in the facts, and with the sheet read as an older browser reads it, on a line under them, over nothing
	// of the row. Both take a press over 24px, and a press on the rest of the row is the head's. An opened row
	// keeps its Add a note in the same place; only an older browser, where it would stand under the whole card, drops it.
	$beside_cases = array_filter( $all_cases, static function ( $case ) { return false !== strpos( (string) $case['html'], 'wpcpm-ui-fold-named' ) || false !== strpos( (string) $case['html'], 'wpcpm-roster__room' ); } );
	file_put_contents( $census_dir . 'beside.json', json_encode( (object) $beside_cases ) );
	$beside_js = <<<'JS'
import { pathToFileURL } from 'node:url';
import { readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { homedir } from 'node:os';
const [plugin, dir] = process.argv.slice(2);
const mod = await import(pathToFileURL(join(plugin, 'bin/ui/layout/page.mjs')).href);
const { chromium } = await import(pathToFileURL(process.env.WPCPM_PLAYWRIGHT || join(homedir(), 'Projects/wpcredits-release/a11y/node_modules/playwright-core/index.mjs')).href);
const all = Object.entries(JSON.parse(readFileSync(join(dir, 'beside.json'), 'utf8'))).map(([name, c]) => ({ name, html: c.html, surface: c.surface || 'institution' }));
const browser = await chromium.launch({ channel: 'chrome', headless: true, args: ['--allow-file-access-from-files'] });
(await import(pathToFileURL(join(plugin, 'bin/ui/layout/run.mjs')).href)).refuseNetwork(browser);
const got = { names: 0, notes: 0, laid: false, faults: {} };
for (const surface of [...new Set(all.map(c => c.surface))]) {
	for (const [w, win] of [[960, 1280], [700, 760], [358, 390]]) {
		const f = join(dir, `beside-${surface.replace(/[^a-z]/g, '-')}-${w}.html`);
		writeFileSync(f, mod.page(all.filter(c => c.surface === surface), [w], { pluginDir: plugin, surface }));
		const r = await browser.newPage({ viewport: { width: win, height: 1000 } });
		await r.goto(pathToFileURL(f).href, { waitUntil: 'load' });
		await r.evaluate(() => document.fonts.ready);
		const seen = await r.evaluate(() => {
			const out = { names: 0, notes: 0, laid: CSS.supports('anchor-scope: --wpcpm-note'), old: false, faults: [] };
			document.querySelectorAll('details').forEach(d => { d.open = !d.matches('.wpcpm-ui-fold--portrait'); });
			const near = (a, b) => ['left', 'top', 'right', 'bottom'].every(k => Math.abs(a[k] - b[k]) <= 1.01);
			const box = e => e.getBoundingClientRect();
			const lines = e => { const g = document.createRange(); g.selectNodeContents(e); return [...g.getClientRects()].filter(q => q.width > 0); };
			const drawn = e => e.getClientRects().length > 0;
			const hit = (e, x, y) => { const at = document.elementFromPoint(x, y); return !!at && (at === e || e.contains(at)); };
			const fault = (kind, e) => out.faults.push(`${kind}: ${e.closest('.h-case').dataset.name}, ${e.textContent.trim().slice(0, 30)}`);
			const pressed = (kind, e) => {
				e.scrollIntoView({ block: 'center' });
				const q = box(e), x = q.left + q.width / 2, y = q.top + q.height / 2;
				if (q.width < 24 || q.height < 24 || ![-11.5, 0, 11.5].every(d => hit(e, x, y + d))) { fault(kind + ' takes no press of 24px', e); }
			};
			for (const row of document.querySelectorAll('.wpcpm-ui-fold-named')) {
				if (!drawn(row)) { continue; }
				const a = row.querySelector(':scope > .wpcpm-ui-fold__name > a'), head = row.querySelector(':scope > details > summary');
				const said = lines(head.querySelector('.wpcpm-ui-fold__title')), link = lines(a);
				out.names++;
				if (said.length !== link.length || !said.every((q, i) => near(q, link[i]))) { fault('name off its place', a); }
				pressed('name', a);
				const h = box(head), q = box(a);
				for (const [x, y] of [[h.left + 4, h.top + 4], [h.left + 22, h.top + h.height / 2], [h.right - 10, h.top + 22], [q.left + 4, h.bottom - 4], [q.left + 4, h.top + 4]]) {
					if (!hit(head, x, y)) { fault('head covered', a); break; }
				}
			}
			const actions = [...document.querySelectorAll('article > .wpcpm-roster__action')].filter(drawn);
			const notes = kind => {
				for (const act of actions) {
					const a = act.firstElementChild, row = act.parentElement, q = box(a), h = box(row);
					pressed('note' + kind, a);
					const over = [...row.querySelectorAll('.wpcpm-ui-fold__portrait, .wpcpm-ui-fold__title, .wpcpm-ui-fold__chev, .wpcpm-roster__cell, .wpcpm-roster__school, .wpcpm-question-tag')].filter(drawn).some(e => { const now = box(a); return lines(e).concat(e.matches('.wpcpm-ui-fold__portrait, .wpcpm-ui-fold__chev') ? [box(e)] : []).some(b => b.left < now.right - 1 && b.right > now.left + 1 && b.top < now.top + 29 && b.bottom > now.top + 11); });
					if (over) { fault('note' + kind + ' over the facts', a); }
					if (q.left < h.left || q.right > h.right || q.top < h.top || q.bottom > h.bottom + 1) { fault('note' + kind + ' outside its row', a); }
				}
			};
			out.notes = actions.length;
			const roomy = kind => {
				for (const act of out.laid ? actions : []) {
					if (!near(box(act), box(act.parentElement.querySelector('.wpcpm-roster__room')))) { fault('note off its room' + kind, act); }
				}
			};
			const rows = open => document.querySelectorAll('.wpcpm-mentee > details').forEach(d => { d.open = open; });
			roomy('');
			notes('');
			// Under the name on a phone, from the side the language starts at, and where the facts end elsewhere.
			const under = kind => {
				for (const act of actions) {
					const rtl = document.documentElement.dir === 'rtl', start = e => { const l = lines(e); return rtl ? Math.max(...l.map(q => q.right)) : Math.min(...l.map(q => q.left)); };
					if (!(Math.abs(start(act.firstElementChild) - start(act.parentElement.querySelector('.wpcpm-ui-fold__title'))) <= 2.5)) { fault('note not under the name' + kind, act); }
				}
			};
			if (out.laid) {
				if (innerWidth < 600) { under(''); }
				rows(true);
				roomy(' on an opened row');
				notes(' on an opened row');
				rows(false);
				document.documentElement.dir = 'rtl';
				roomy(' right to left');
				notes(' right to left');
				if (innerWidth < 600) { under(' right to left'); }
				for (const row of document.querySelectorAll('.wpcpm-ui-fold-named')) {
					if (!drawn(row)) { continue; }
					const a = row.querySelector(':scope > .wpcpm-ui-fold__name > a'), said = lines(row.querySelector(':scope > details > summary .wpcpm-ui-fold__title')), link = lines(a);
					if (said.length !== link.length || !said.every((q, i) => near(q, link[i]))) { fault('name off its place right to left', a); }
				}
				document.documentElement.dir = '';
			}
			for (const sheet of document.styleSheets) {
				for (let i = sheet.cssRules.length - 1; i >= 0; i--) {
					const rule = sheet.cssRules[i];
					if (rule.conditionText && rule.conditionText.includes('anchor-scope')) { [...rule.cssRules].reverse().forEach(own => sheet.insertRule(own.cssText, i + 1)); out.old = true; }
				}
			}
			if (!out.old && actions.length) { out.faults.push('no rules for an older browser'); }
			notes(' in an older browser');
			// Between the two the photo may stand on a line of its own, by the length of the facts, and the name then starts further out.
			if (innerWidth !== 760) { under(' in an older browser'); }
			rows(true);
			actions.filter(drawn).forEach(act => fault('note under an opened card in an older browser', act));
			return out;
		});
		got.names += seen.names;
		got.notes += seen.notes;
		got.laid = seen.laid;
		if (seen.faults.length) { got.faults[`${surface} ${w}`] = [...new Set(seen.faults)].slice(0, 12); }
		await r.close();
	}
}
await browser.close();
console.log(JSON.stringify(got));
JS;
	file_put_contents( $census_dir . 'beside.mjs', $beside_js );
	$beside_out = trim( (string) shell_exec( 'cd ' . escapeshellarg( $root ) . ' && ' . escapeshellarg( $node_run ) . ' ' . escapeshellarg( $census_dir . 'beside.mjs' ) . ' ' . escapeshellarg( $root ) . ' ' . escapeshellarg( rtrim( $census_dir, '/' ) ) . ' 2>&1' ) );
	$beside_got = json_decode( $beside_out, true );
	if ( ! is_array( $beside_got ) ) {
		ck( 'the rows with a control beside their head were drawn: ' . $beside_out, false, true );
	} else {
		ck( 'a name that is a link and Add a note, both beside their row\'s head, are drawn where the head keeps their room and take a press of 24px, the rest of the row is the head\'s, at 960, 700 and 358 (' . $beside_got['names'] . ' names, ' . $beside_got['notes'] . ' notes)', array( $beside_got['names'] > 0, $beside_got['notes'] > 0, $beside_got['faults'] ), array( true, true, array() ) );
	}
	// Gate B round 3, R2: F10's tick rule on the real markup. The signer's tick in the Agreement's upload form, as the
	// panel's own renderer draws it (the panel suite's kept cases). Since 1.123.145 it opens the second of two columns: its
	// top is level with the kind's choice group at main 960, and it stands 14px under that group at 358.
	// And the numbered steps (the census does not read a list's items): the next step's number stands 8px or more under
	// the last thing of the step before it, and every number is 28px square, in every kept panel case that draws them.
	$tick_cases = array();
	foreach ( $all_cases as $case_name => $case ) {
		if ( 0 === strpos( $case_name, 'institution-panel | ' ) && ( false !== strpos( (string) $case['html'], 'wpcpm-ui-choices--alone' ) || false !== strpos( (string) $case['html'], 'wpcpm-ui-steps__item' ) ) ) {
			$tick_cases[ $case_name ] = $case;
		}
	}
	file_put_contents( $census_dir . 'ticks.json', json_encode( (object) $tick_cases ) );
	$tick_js = <<<'JS'
import { pathToFileURL } from 'node:url';
import { readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { homedir } from 'node:os';
const [plugin, dir] = process.argv.slice(2);
const mod = await import(pathToFileURL(join(plugin, 'bin/ui/layout/page.mjs')).href);
const { chromium } = await import(pathToFileURL(process.env.WPCPM_PLAYWRIGHT || join(homedir(), 'Projects/wpcredits-release/a11y/node_modules/playwright-core/index.mjs')).href);
const cases = Object.entries(JSON.parse(readFileSync(join(dir, 'ticks.json'), 'utf8'))).map(([name, c]) => ({ name, html: c.html, surface: c.surface || 'institution' }));
const browser = await chromium.launch({ channel: 'chrome', headless: true, args: ['--allow-file-access-from-files'] });
(await import(pathToFileURL(join(plugin, 'bin/ui/layout/run.mjs')).href)).refuseNetwork(browser);
const gaps = {};
for (const [w, win] of [[960, 1280], [358, 390]]) {
	const f = join(dir, `ticks-${w}.html`);
	writeFileSync(f, mod.page(cases, [w], { pluginDir: plugin }));
	const r = await browser.newPage({ viewport: { width: win, height: 1000 } });
	await r.goto(pathToFileURL(f).href, { waitUntil: 'load' });
	const got = await r.evaluate(() => [...document.querySelectorAll('.wpcpm-ui-pair__item > .wpcpm-ui-choices--alone')].filter(t => t.getClientRects().length).map(t => {
		const kind = t.closest('.wpcpm-ui-pair').querySelector('.wpcpm-ui-choices:not(.wpcpm-ui-choices--alone)');
		if (!kind) { return 'no kind'; }
		const a = kind.getBoundingClientRect(), b = t.getBoundingClientRect();
		return b.left > a.right ? 'beside, ' + Math.round(b.top - a.top) : 'under, ' + Math.round(b.top - a.bottom);
	}));
	for (const g of got) { gaps[`tick at ${w}: ${g}`] = (gaps[`tick at ${w}: ${g}`] || 0) + 1; }
	const steps = await r.evaluate(() => [...document.querySelectorAll('.wpcpm-ui-steps__item')].filter(li => li.getClientRects().length).map(li => {
		const mark = li.querySelector('.wpcpm-ui-steps__mark').getBoundingClientRect(), prev = li.previousElementSibling;
		if (28 !== Math.round(mark.width) || 28 !== Math.round(mark.height)) { return `number ${mark.width} by ${mark.height}`; }
		if (!prev) { return 'right'; }
		const last = Math.max(...[...prev.querySelectorAll('*')].filter(e => e.getClientRects().length && (!e.closest('details:not([open])') || e.closest('summary'))).map(e => { const s = getComputedStyle(e); return e.getBoundingClientRect().bottom - parseFloat(s.paddingBottom); }));
		return mark.top - last >= 8 ? 'right' : 'close ' + Math.round(mark.top - last);
	}));
	for (const g of steps) { gaps['step ' + g] = (gaps['step ' + g] || 0) + 1; }
	await r.close();
}
await browser.close();
console.log(JSON.stringify(gaps));
JS;
	file_put_contents( $census_dir . 'ticks.mjs', $tick_js );
	$tick_out = trim( (string) shell_exec( 'cd ' . escapeshellarg( $root ) . ' && ' . escapeshellarg( $node_run ) . ' ' . escapeshellarg( $census_dir . 'ticks.mjs' ) . ' ' . escapeshellarg( $root ) . ' ' . escapeshellarg( rtrim( $census_dir, '/' ) ) . ' 2>&1' ) );
	$tick_gaps = json_decode( $tick_out, true );
	if ( ! is_array( $tick_gaps ) ) {
		echo 'skip the panel\'s ticks were not drawn: ' . $tick_out . "\n";
	} else {
		$tick_said = array_keys( $tick_gaps );
		sort( $tick_said );
		ck( 'the Agreement\'s signer tick, drawn by the panel, is level with the kind\'s choice group beside it at 960 and 14px under it at 358, and every step keeps its number square and clear of the step before (' . count( $tick_cases ) . ' cases)', $tick_said, array( 'step right', 'tick at 358: under, 14', 'tick at 960: beside, 0' ) );
	}
	// 1.123.104, round 5: Open the help desk link reads as its field's hint line, on the Partnership card's own markup as the
	// card suite keeps it (a school with a long address, a lead's page): the link's first letter on the box's start
	// edge, and its distance under the box a hint's distance on the same card (Program details' hint under its box), at
	// main 960 and 358.
	$desk_cases = array();
	foreach ( $all_cases as $case_name => $case ) {
		if ( false !== strpos( (string) $case['html'], 'Open the help desk link' ) ) {
			$desk_cases[ $case_name ] = $case;
		}
	}
	file_put_contents( $census_dir . 'desk.json', json_encode( (object) $desk_cases ) );
	$desk_js = <<<'JS'
import { pathToFileURL } from 'node:url';
import { readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { homedir } from 'node:os';
const [plugin, dir] = process.argv.slice(2);
const mod = await import(pathToFileURL(join(plugin, 'bin/ui/layout/page.mjs')).href);
const { chromium } = await import(pathToFileURL(process.env.WPCPM_PLAYWRIGHT || join(homedir(), 'Projects/wpcredits-release/a11y/node_modules/playwright-core/index.mjs')).href);
const all = Object.entries(JSON.parse(readFileSync(join(dir, 'desk.json'), 'utf8'))).map(([name, c]) => ({ name, html: c.html, surface: c.surface || 'institution' }));
const browser = await chromium.launch({ channel: 'chrome', headless: true, args: ['--allow-file-access-from-files'] });
(await import(pathToFileURL(join(plugin, 'bin/ui/layout/run.mjs')).href)).refuseNetwork(browser);
const seen = [];
for (const surface of [...new Set(all.map(c => c.surface))]) {
	const cases = all.filter(c => c.surface === surface);
	for (const [w, win] of [[960, 1280], [358, 390]]) {
		const f = join(dir, `desk-${surface.replace(/[^a-z]/g, '-')}-${w}.html`);
		writeFileSync(f, mod.page(cases, [w], { pluginDir: plugin, surface }));
		const r = await browser.newPage({ viewport: { width: win, height: 1000 } });
		await r.goto(pathToFileURL(f).href, { waitUntil: 'load' });
		seen.push(...await r.evaluate(w => [...document.querySelectorAll('#wpcpm-talks-help-desk')].map(box => {
			const a = box.parentElement.querySelector('p.wpcpm-ui-field__hint a');
			const ta = box.closest('form').querySelector('#wpcpm-talks-program-details');
			const hint = box.closest('form').querySelector('#wpcpm-talks-program-details-hint');
			if (!a || !ta || !hint) { return 'missing at ' + w; }
			// Each line's words as drawn, not their boxes: a button's padding would hide inside its box.
			const textOf = el => { const g = document.createRange(); g.selectNodeContents(el); return g.getClientRects()[0]; };
			const edge = Math.round(textOf(a).left - box.getBoundingClientRect().left);
			const gap = Math.round(textOf(a).top - box.getBoundingClientRect().bottom);
			const hintGap = Math.round(textOf(hint).top - ta.getBoundingClientRect().bottom);
			return `edge ${edge} gap ${gap - hintGap}`;
		}), w));
		await r.close();
	}
}
await browser.close();
console.log(JSON.stringify({ count: seen.length, kinds: [...new Set(seen)] }));
JS;
	file_put_contents( $census_dir . 'desk.mjs', $desk_js );
	$desk_out = json_decode( trim( (string) shell_exec( 'cd ' . escapeshellarg( $root ) . ' && ' . escapeshellarg( $node_run ) . ' ' . escapeshellarg( $census_dir . 'desk.mjs' ) . ' ' . escapeshellarg( $root ) . ' ' . escapeshellarg( rtrim( $census_dir, '/' ) ) . ' 2>&1' ) ), true );
	ck( 'Open the help desk link starts on its box\'s edge and stands a hint\'s distance under it, a school\'s and a lead\'s, at 960 and 358 (' . count( $desk_cases ) . ' cases)', array( count( $desk_cases ) >= 2, is_array( $desk_out ) ? $desk_out['kinds'] : $desk_out ), array( true, array( 'edge 0 gap 0' ) ) );
	// 1.123.148: the distances of the one-page Overview and of the pages its lines open, on the Administrator Dashboard
	// suite's own drawings, at main 960, 700 and 358.
	$room_cases = array();
	foreach ( $all_cases as $case_name => $case ) {
		if ( 1 === preg_match( '/^administrators-dashboard \| Administrator Dashboard(, the fixture: Overview|: (Students gone quiet|the folds under All sponsors))$/', $case_name ) ) {
			$room_cases[ $case_name ] = $case;
		}
	}
	file_put_contents( $census_dir . 'room.json', json_encode( (object) $room_cases ) );
	$room_js = <<<'JS'
import { pathToFileURL } from 'node:url';
import { readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { homedir } from 'node:os';
const [plugin, dir] = process.argv.slice(2);
const mod = await import(pathToFileURL(join(plugin, 'bin/ui/layout/page.mjs')).href);
const { chromium } = await import(pathToFileURL(process.env.WPCPM_PLAYWRIGHT || join(homedir(), 'Projects/wpcredits-release/a11y/node_modules/playwright-core/index.mjs')).href);
const all = Object.entries(JSON.parse(readFileSync(join(dir, 'room.json'), 'utf8'))).map(([name, c]) => ({ name, html: c.html, surface: c.surface }));
const browser = await chromium.launch({ channel: 'chrome', headless: true, args: ['--allow-file-access-from-files'] });
(await import(pathToFileURL(join(plugin, 'bin/ui/layout/run.mjs')).href)).refuseNetwork(browser);
const got = {};
const add = (key, value) => { (got[key] = got[key] || new Set()).add(value); };
for (const c of all) {
	for (const [w, win] of [[960, 1280], [700, 900], [358, 390]]) {
		const f = join(dir, 'room.html');
		writeFileSync(f, mod.page([c], [w], { pluginDir: plugin, surface: c.surface }));
		const r = await browser.newPage({ viewport: { width: win, height: 1000 } });
		await r.goto(pathToFileURL(f).href, { waitUntil: 'load' });
		await r.evaluate(() => document.fonts.ready);
		for (const [key, value] of await r.evaluate(() => {
			const R = e => e.getBoundingClientRect(), n = v => Math.round(v), out = [];
			for (const row of document.querySelectorAll('.wpcpm-administrator__group--eye .wpcpm-ui-list__row')) {
				const name = R(row.querySelector('.wpcpm-ui-list__name')), tag = row.querySelector('.wpcpm-status'), link = R(row.querySelector('a'));
				const over = Math.max(name.bottom, tag ? R(tag).bottom : 0);
				out.push(['link', link.top < name.bottom ? `on the line, ${n(link.height)} high` : `${n(link.top - over)} under, ${n(link.height)} high`]);
			}
			for (const card of document.querySelectorAll('.wpcpm-dashboard.wpcpm-administrator > .wpcpm-administrator__card + .wpcpm-administrator__card')) {
				out.push(['folds', `${n(R(card).top - R(card.previousElementSibling).bottom)} apart`]);
			}
			const first = document.querySelector('.wpcpm-administrator--sponsors > .wpcpm-administrator__card');
			if (first) { out.push(['first fold', R(first).top - R(first.previousElementSibling).bottom >= 28 ? 'the view\'s own distance' : 'close']); }
			const head = document.querySelector('.wpcpm-ui-list-head');
			if (head) { out.push(['list', `${n(R(head.nextElementSibling).top - R(head).bottom)} under its sentence`]); }
			return out;
		})) { add(`${key} at ${w}`, value); }
		await r.close();
	}
}
await browser.close();
console.log(JSON.stringify(Object.fromEntries(Object.entries(got).map(([k, v]) => [k, [...v].join('; ')]))));
JS;
	file_put_contents( $census_dir . 'room.mjs', $room_js );
	$room_out = trim( (string) shell_exec( 'cd ' . escapeshellarg( $root ) . ' && ' . escapeshellarg( $node_run ) . ' ' . escapeshellarg( $census_dir . 'room.mjs' ) . ' ' . escapeshellarg( $root ) . ' ' . escapeshellarg( rtrim( $census_dir, '/' ) ) . ' 2>&1' ) );
	$room_got = json_decode( $room_out, true );
	$room_want = array();
	foreach ( array( 960, 700, 358 ) as $room_w ) {
		$room_want[ 'first fold at ' . $room_w ] = 'the view\'s own distance';
		$room_want[ 'folds at ' . $room_w ]      = '10 apart';
		$room_want[ 'link at ' . $room_w ]       = 960 === $room_w ? 'on the line, 40 high' : '0 under, 40 high';
		$room_want[ 'list at ' . $room_w ]       = '12 under its sentence';
	}
	if ( is_array( $room_got ) ) {
		ksort( $room_got );
	}
	ksort( $room_want );
	ck( 'as measured at main 960, 700 and 358 (' . count( $room_cases ) . ' cases): a link under Keep an eye on is 40px high, on its sentence\'s line, and where the row is stacked right under its sentence or its tag; the folds under All sponsors\' list stand 10px apart, with the view\'s own distance over the first; and the rows of Students gone quiet begin 12px under the sentence over them, as in every other list', is_array( $room_got ) ? $room_got : $room_out, $room_want );
	// The search field of the bar (WPCPM_UI::search(), parts design 2.9), on the filter suite's kept bars, measured where it
	// sits rather than read from the sheet: at main 960 and 800 (windows 1280 and 928, the menu folded), 358 (window 390)
	// and 288 (a window of 320). Beside its box, the button's bottom is the box's bottom and its left 12px after the box's
	// right; the label stands 6px over the box; the box is 320px from main 800 up and fills its line, less the button and
	// the gap, under 800, never under 200px beside its button. A button too long to stand beside a 200px box goes under it, 12px under, on the box's left
	// edge, at its own width, the box filling the line.
	$search_cases = array();
	foreach ( $all_cases as $case_name => $case ) {
		if ( 0 === strpos( $case_name, 'ui-filter-search | ' ) && false !== strpos( (string) $case['html'], '<div class="wpcpm-ui-search">' ) ) {
			$search_cases[ $case_name ] = $case;
		}
	}
	file_put_contents( $census_dir . 'search.json', json_encode( (object) $search_cases ) );
	$search_js = <<<'JS'
import { pathToFileURL } from 'node:url';
import { readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { homedir } from 'node:os';
const [plugin, dir] = process.argv.slice(2);
const mod = await import(pathToFileURL(join(plugin, 'bin/ui/layout/page.mjs')).href);
const { chromium } = await import(pathToFileURL(process.env.WPCPM_PLAYWRIGHT || join(homedir(), 'Projects/wpcredits-release/a11y/node_modules/playwright-core/index.mjs')).href);
const cases = Object.entries(JSON.parse(readFileSync(join(dir, 'search.json'), 'utf8'))).map(([name, c]) => ({ name, html: c.html, surface: c.surface || 'administrator' }));
const browser = await chromium.launch({ channel: 'chrome', headless: true, args: ['--allow-file-access-from-files'] });
(await import(pathToFileURL(join(plugin, 'bin/ui/layout/run.mjs')).href)).refuseNetwork(browser);
const got = {};
for (const [w, win] of [[960, 1280], [800, 928], [358, 390], [288, 320]]) {
	const f = join(dir, `search-${w}.html`);
	writeFileSync(f, mod.page(cases, [w], { pluginDir: plugin, surface: 'administrator' }));
	const r = await browser.newPage({ viewport: { width: win, height: 1000 } });
	await r.goto(pathToFileURL(f).href, { waitUntil: 'load' });
	await r.evaluate(() => document.fonts.ready);
	Object.assign(got, await r.evaluate(w => Object.fromEntries([...document.querySelectorAll('.h-case')].map(h => {
		const s = h.querySelector('.wpcpm-ui-search');
		const label = s.querySelector('label'), box = s.querySelector('input'), btn = s.querySelector('button');
		const R = e => e.getBoundingClientRect(), n = v => Math.round(v);
		const [S, L, B, U] = [R(s), R(label), R(box), R(btn)];
		// The button's own width: what it draws at max-content, taken with the sheet's rules as they are.
		const own = (() => { const c = btn.cloneNode(true); c.style.width = 'max-content'; c.style.position = 'absolute'; s.appendChild(c); const v = R(c).width; c.remove(); return v; })();
		const beside = U.left > B.right;
		const width = w >= 800 ? `box ${n(B.width)}` : (beside ? (n(B.left - S.left) === 0 && n(S.right - U.right) === 0 && n(B.width) >= 200 ? 'box fills its line' : `box ${n(B.width)} in ${n(S.width)}`) : (n(B.width) === n(S.width) ? 'box fills its line' : `box ${n(B.width)} in ${n(S.width)}`));
		const where = beside
			? `beside: bottoms ${n(U.bottom - B.bottom)}, apart ${n(U.left - B.right)}`
			: `under: ${n(U.top - B.bottom)} under, edge ${n(U.left - B.left)}, ${n(U.width) === n(own) ? 'its own width' : `width ${n(U.width)} of ${n(own)}`}`;
		// A hint stands under the box and its button, 6px under the box, at the search's own width and from its left edge.
		const hint = s.querySelector('.wpcpm-ui-field__hint');
		const H = hint ? R(hint) : null;
		const under = hint ? `, hint ${n(H.top - B.bottom)} under, ${n(H.left - S.left) === 0 && n(H.width) === n(S.width) ? "at the search's width" : `at ${n(H.left - S.left)} width ${n(H.width)} of ${n(S.width)}`}` : '';
		// The search against the filter in the bar: on a line of its own under it, at the bar's start, however short the filter.
		const F = h.querySelector('.wpcpm-ui-bar > .wpcpm-ui-filter');
		const bar = F ? `; in the bar ${n(S.top - R(F).bottom)} under the filter, edge ${n(S.left - R(F.parentElement).left)}` : '; no bar';
		return [`${h.dataset.name} @ ${w}`, `${where}, label ${n(B.top - L.bottom)}, ${width}${under}${bar}`];
	})), w));
	await r.close();
}
await browser.close();
console.log(JSON.stringify(got));
JS;
	file_put_contents( $census_dir . 'search.mjs', $search_js );
	$search_out = trim( (string) shell_exec( 'cd ' . escapeshellarg( $root ) . ' && ' . escapeshellarg( $node_run ) . ' ' . escapeshellarg( $census_dir . 'search.mjs' ) . ' ' . escapeshellarg( $root ) . ' ' . escapeshellarg( rtrim( $census_dir, '/' ) ) . ' 2>&1' ) );
	$search_got = json_decode( $search_out, true );
	$search_want = array();
	foreach ( array( 'Bar: filter and search', 'Bar: two items and search', 'Bar: long words', 'Bar: with a hint' ) as $search_name ) {
		foreach ( array( 960, 800, 358, 288 ) as $search_w ) {
			$search_under = 'Bar: long words' === $search_name && $search_w < 800;
			$search_want[ 'ui-filter-search | ' . $search_name . ' @ ' . $search_w ] = ( $search_under ? 'under: 12 under, edge 0, its own width' : 'beside: bottoms 0, apart 12' ) . ', label 6, ' . ( $search_w >= 800 ? 'box 320' : 'box fills its line' ) . ( 'Bar: with a hint' === $search_name ? ", hint 6 under, at the search's width" : '' ) . '; in the bar 12 under the filter, edge 0';
		}
	}
	if ( is_array( $search_got ) ) {
		ksort( $search_got );
	}
	ksort( $search_want );
	ck( 'the search sits as measured at main 960, 800, 358 and 288: its button beside the box, bottoms level and 12px apart, or 12px under it at its own width when too long; the label 6px over the box, a hint 6px under it at the search\'s width; the box 320px from 800 up, filling its line under it; the search 12px under the filter at the bar\'s start, however few the filter\'s items (' . count( $search_cases ) . ' cases)', is_array( $search_got ) ? $search_got : $search_out, $search_want );
	// 1.123.97: the head beside a school's site icon. The markup is `render_head()`'s own, kept by the dashboard suite
	// for a school with a short name: once with its site icon and once with none (the same school, its site cached as
	// offering no icon). The first is drawn twice: with the icon's address answered by a picture, and with it answered
	// 404, when the icon takes itself off the page (its own `onerror`) and leaves the copy the head's only child, in a
	// head that still carries the two columns of `wpcpm-head--logo`. Before the hotfix the copy then fell into the
	// logo's column (88px, and 64px in the narrow form) and the title broke word by word. At main 960 and 358, in
	// windows of 1280 and 390. The icon's address is the only one the page asks for that is not a file of this
	// machine, and the check answers it itself; any other is refused and listed, so nothing reaches the network.
	$head_keys  = array(
		'icon'  => 'institutions-dashboard | Institution Dashboard Overview, representative: short name, site icon',
		'plain' => 'institutions-dashboard | Institution Dashboard Overview, representative: short name, no site icon',
	);
	$head_cases = array();
	foreach ( $head_keys as $head_key => $head_name ) {
		$head_cases[ $head_key ] = isset( $all_cases[ $head_name ] ) ? $all_cases[ $head_name ] : array( 'html' => '', 'surface' => '' );
	}
	$head_open = static function ( $html ) {
		return preg_match( '#<header class="wpcpm-head[^>]*>.*?<div class="wpcpm-head__copy">#s', (string) $html, $m ) ? $m[0] : '';
	};
	$icon_tag  = '<img class="wpcpm-institution__icon" src="https://www.example.org/icon.png" alt="" width="48" height="48" loading="lazy" decoding="async" onerror="this.remove()" />';
	ck( 'the dashboard suite keeps the head beside a site icon as render_head() prints it: the logo class, the icon that takes itself off when it does not load, then the copy', $head_open( $head_cases['icon']['html'] ), '<header class="wpcpm-head wpcpm-head--logo">' . $icon_tag . '<div class="wpcpm-head__copy">' );
	ck( 'and the same school with no site icon: no class and no picture', $head_open( $head_cases['plain']['html'] ), '<header class="wpcpm-head"><div class="wpcpm-head__copy">' );
	ck( 'the two pages differ in the icon and the class, and in nothing else', '' !== $head_cases['plain']['html'] && str_replace( array( ' wpcpm-head--logo', $icon_tag ), '', (string) $head_cases['icon']['html'] ) === (string) $head_cases['plain']['html'] );
	file_put_contents( $census_dir . 'heads.json', json_encode( (object) $head_cases ) );
	$head_js = <<<'JS'
import { pathToFileURL } from 'node:url';
import { readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { homedir } from 'node:os';
const [plugin, dir] = process.argv.slice(2);
const mod = await import(pathToFileURL(join(plugin, 'bin/ui/layout/page.mjs')).href);
const { chromium } = await import(pathToFileURL(process.env.WPCPM_PLAYWRIGHT || join(homedir(), 'Projects/wpcredits-release/a11y/node_modules/playwright-core/index.mjs')).href);
const kept = JSON.parse(readFileSync(join(dir, 'heads.json'), 'utf8'));
const ICON = 'https://www.example.org/icon.png';
// The picture the icon's address is answered with: a plain square, drawn here.
const PICTURE = '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96"><rect width="96" height="96" fill="#3858e9"/></svg>';
const got = { answered: {}, refused: {}, none: {}, iconAsked: { answered: 0, refused: 0, none: 0 }, asked: [] };
const browser = await chromium.launch({ channel: 'chrome', headless: true, args: ['--allow-file-access-from-files'] });
(await import(pathToFileURL(join(plugin, 'bin/ui/layout/run.mjs')).href)).refuseNetwork(browser);
try {
	for (const [w, win] of [[960, 1280], [358, 390]]) {
		for (const [state, which] of [['answered', 'icon'], ['refused', 'icon'], ['none', 'plain']]) {
			const f = join(dir, `head-${state}-${w}.html`);
			writeFileSync(f, mod.page([{ name: state, html: kept[which].html, surface: kept[which].surface || 'institution' }], [w], { pluginDir: plugin }));
			const r = await browser.newPage({ viewport: { width: win, height: 900 } });
			// Every address that is not a file of this machine stops here: the icon's is answered as the state says,
			// any other is refused and listed.
			await r.route(u => 'file:' !== u.protocol, route => {
				const url = route.request().url();
				if (url !== ICON) { got.asked.push(url); return route.abort(); }
				got.iconAsked[state]++;
				return 'answered' === state ? route.fulfill({ status: 200, contentType: 'image/svg+xml', body: PICTURE }) : route.fulfill({ status: 404, contentType: 'text/html', body: '<!doctype html><title>Not found</title>' });
			});
			await r.goto(pathToFileURL(f).href, { waitUntil: 'load' });
			await r.evaluate(() => document.fonts.ready);
			// The icon is lazy: the browser asks for it once the head is laid out in view. Answered, it is drawn; refused,
			// its own onerror takes it off the page. The check waits for either, and says so when neither came.
			let settled = true;
			if ('none' !== state) {
				try { await r.waitForFunction(drawn => { const i = document.querySelector('.wpcpm-institution__icon'); return drawn ? !!i && i.complete && i.naturalWidth > 0 : !i; }, 'answered' === state, { timeout: 5000 }); } catch (e) { settled = false; }
			}
			got[state][w] = await r.evaluate(ok => {
				const round = v => Math.round(v * 100) / 100;
				const head = document.querySelector('.wpcpm-institution > .wpcpm-head');
				const h = head.getBoundingClientRect();
				const at = e => { const b = e.getBoundingClientRect(); return [round(b.left - h.left), round(b.top - h.top), round(b.width), round(b.height)]; };
				const icon = head.querySelector(':scope > .wpcpm-institution__icon');
				const copy = head.querySelector(':scope > .wpcpm-head__copy');
				const range = document.createRange();
				range.selectNodeContents(head.querySelector('.wpcpm-head__title'));
				return {
					settled: ok,
					logo: head.classList.contains('wpcpm-head--logo'),
					children: [...head.children].map(e => e.className.split(' ')[0]),
					head: round(h.width),
					icon: icon ? [at(icon)[0], at(icon)[2]] : null,
					copy: [at(copy)[0], at(copy)[2]],
					titleLines: new Set([...range.getClientRects()].filter(x => x.width > 0).map(x => Math.round(x.top))).size,
					boxes: { head: round(h.height), ...Object.fromEntries(['eyebrow', 'title', 'facts', 'actions'].map(k => [k, head.querySelector('.wpcpm-head__' + k) ? at(head.querySelector('.wpcpm-head__' + k)) : null])) },
				};
			}, settled);
			await r.close();
		}
	}
} finally {
	await browser.close();
}
console.log(JSON.stringify(got));
JS;
	file_put_contents( $census_dir . 'heads.mjs', $head_js );
	$head_out = trim( (string) shell_exec( 'cd ' . escapeshellarg( $root ) . ' && ' . escapeshellarg( $node_run ) . ' ' . escapeshellarg( $census_dir . 'heads.mjs' ) . ' ' . escapeshellarg( $root ) . ' ' . escapeshellarg( rtrim( $census_dir, '/' ) ) . ' 2>&1' ) );
	$head_got = json_decode( $head_out, true );
	if ( ! is_array( $head_got ) ) {
		echo 'skip the head beside a site icon was not drawn: ' . $head_out . "\n";
	} else {
		// What one state measured at each width, without the boxes: whether the icon settled, the head's class and
		// children, the icon's and the copy's left edge and width inside the head, and the lines the title takes.
		$head_at = static function ( $state ) use ( $head_got ) {
			$out = array();
			foreach ( array( 960, 358 ) as $w ) {
				$v         = isset( $head_got[ $state ][ $w ] ) && is_array( $head_got[ $state ][ $w ] ) ? $head_got[ $state ][ $w ] : array();
				$out[ $w ] = array_intersect_key( $v, array_flip( array( 'settled', 'logo', 'children', 'head', 'icon', 'copy', 'titleLines' ) ) );
			}
			return $out;
		};
		// The head's two columns beside a school's site icon: the icon's own 48px (institution.css, since 1.123.98; the
		// frame's logo column is 88px, and 64px in a main area of 760px or less, which left the copy 112px and 84px in)
		// and the frame's gap, 24px, and 20px in the narrow form.
		$head_want = static function ( $logo, array $children, $icon, array $copy ) {
			$out = array();
			foreach ( array( 960, 358 ) as $w ) {
				$out[ $w ] = array( 'settled' => true, 'logo' => $logo, 'children' => $children, 'head' => $w, 'icon' => $icon, 'copy' => array( $copy[ $w ], $w - $copy[ $w ] ), 'titleLines' => 1 );
			}
			return $out;
		};
		ck( 'the icon drawn: it stands in the first column and the copy in the second, 72px in at main 960 and 68px in at 358 (the icon\'s 48px and the gap, 1.123.98), the short name on one line', $head_at( 'answered' ), $head_want( true, array( 'wpcpm-institution__icon', 'wpcpm-head__copy' ), array( 0, 48 ), array( 960 => 72, 358 => 68 ) ) );
		ck( 'the icon refused: the browser takes it off the page, and the copy, the only child of a head that keeps the logo class, is as wide as the head, the short name on one line (1.123.97)', $head_at( 'refused' ), $head_want( true, array( 'wpcpm-head__copy' ), null, array( 960 => 0, 358 => 0 ) ) );
		ck( 'no icon at all: no logo class, the copy as wide as the head, as before', $head_at( 'none' ), $head_want( false, array( 'wpcpm-head__copy' ), null, array( 960 => 0, 358 => 0 ) ) );
		$head_boxes = static function ( $state ) use ( $head_got ) {
			return array_map(
				static function ( $v ) {
					return isset( $v['boxes'] ) ? $v['boxes'] : null;
				},
				isset( $head_got[ $state ] ) && is_array( $head_got[ $state ] ) ? $head_got[ $state ] : array()
			);
		};
		ck( 'a head whose icon is gone is drawn as the head that never had one: the head\'s height and the eyebrow, the title, the facts and the button, box for box, at both widths', array( $head_boxes( 'refused' ) === $head_boxes( 'none' ), count( $head_boxes( 'none' ) ), in_array( null, $head_boxes( 'none' ), true ) ), array( true, 2, false ) );
		ck( 'the icon\'s address was asked for once a drawing, and answered by the check', $head_got['iconAsked'] ?? null, array( 'answered' => 2, 'refused' => 2, 'none' => 0 ) );
		ck( 'and the pages asked for nothing else that is not a file of this machine', $head_got['asked'] ?? null, array() );
	}
	// The harness asks nothing of the network (11 Dec 2026). A kept case is a dashboard's own markup, and that markup
	// names addresses that are not files of this machine: a school's site icon, a logo, a picture. Every Chrome the
	// harness opens (run.mjs, launch()) and every Chrome this suite opens stops a request for such an address before it
	// is sent (run.mjs, refuseNetwork()), and a run says which it stopped in a note. The network's stand-in here is a
	// server of this machine on a free port that counts what reaches it: nothing may. The run's case holds a picture
	// from the server and one the page carries in itself (a data address, which is no request and is not refused); the
	// suite's own Chrome also asks for a lazy picture and a background, in a tab of the browser and in a tab of a
	// context of the browser, the two ways a script opens a page.
	$net_js = <<<'JS'
import { createServer } from 'node:http';
import { pathToFileURL } from 'node:url';
import { join } from 'node:path';
import { homedir } from 'node:os';
const [plugin] = process.argv.slice(2);
const run = await import(pathToFileURL(join(plugin, 'bin/ui/layout/run.mjs')).href);
const PICTURE = '<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48"><rect width="48" height="48" fill="#3858e9"/></svg>';
const reached = [];
const server = createServer((req, res) => { reached.push(req.url); res.writeHead(200, { 'Content-Type': 'image/svg+xml' }); res.end(PICTURE); });
// A connection opened and never used counts too.
server.on('connection', () => reached.push('a connection'));
await new Promise(done => server.listen(0, '127.0.0.1', done));
const at = 'http://127.0.0.1:' + server.address().port;
const named = v => String(v).split(at).join('http://server');
const own = '<img src="data:image/svg+xml,' + encodeURIComponent(PICTURE) + '" alt="" width="48" height="48" />';
const got = { reached };
// The run, as a suite's cases are measured: one case at one width, in its two windows.
try {
	const ran = await run.measureCases([{ name: 'network', html: `<div class="wpcpm-card"><p>A picture from an address that is not a file.</p><img src="${at}/run/picture.svg" alt="" width="48" height="48" />${own}</div>`, surface: 'institution' }], [960], { pluginDir: plugin });
	got.run = { drawn: ran.results.map(r => r.w), refused: Array.isArray(ran.refused) ? ran.refused.map(named).sort() : null, note: ran.notes.filter(n => n.includes('/run/')).map(named) };
} catch (e) {
	got.run = { error: String(e && e.message || e) };
}
// A Chrome of this suite's own.
try {
	const { chromium } = await import(pathToFileURL(process.env.WPCPM_PLAYWRIGHT || join(homedir(), 'Projects/wpcredits-release/a11y/node_modules/playwright-core/index.mjs')).href);
	const browser = await chromium.launch({ channel: 'chrome', headless: true, args: ['--allow-file-access-from-files'] });
	try {
		const refused = run.refuseNetwork(browser);
		const markup = part => `<!doctype html><title>network</title><img src="${at}/${part}/picture.svg" alt="" width="48" height="48" /><img src="${at}/${part}/lazy.svg" alt="" width="48" height="48" loading="lazy" /><p style="background-image:url(${at}/${part}/background.svg)">A background.</p>${own}`;
		const drawn = () => [...document.images].map(i => i.complete && i.naturalWidth > 0);
		const all = async part => { const until = Date.now() + 5000; while (refused.filter(u => u.includes(`/${part}/`)).length < 3 && Date.now() < until) await new Promise(wait => setTimeout(wait, 50)); };
		const tab = await browser.newPage({ viewport: { width: 1280, height: 900 } });
		await tab.setContent(markup('tab'), { waitUntil: 'load' });
		await all('tab');
		const context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
		const other = await context.newPage();
		await other.setContent(markup('context'), { waitUntil: 'load' });
		await all('context');
		got.own = { refused: refused.map(named).sort(), pictures: { tab: await tab.evaluate(drawn), context: await other.evaluate(drawn) } };
	} finally {
		await browser.close();
	}
} catch (e) {
	got.own = { error: String(e && e.message || e) };
}
await new Promise(wait => setTimeout(wait, 200));
server.close();
console.log(JSON.stringify(got));
JS;
	file_put_contents( $census_dir . 'network.mjs', $net_js );
	$net_out = trim( (string) shell_exec( 'cd ' . escapeshellarg( $root ) . ' && ' . escapeshellarg( $node_run ) . ' ' . escapeshellarg( $census_dir . 'network.mjs' ) . ' ' . escapeshellarg( $root ) . ' 2>&1' ) );
	$net_got = json_decode( $net_out, true );
	if ( ! is_array( $net_got ) || isset( $net_got['run']['error'] ) && false !== strpos( (string) $net_got['run']['error'], 'playwright' ) ) {
		echo 'skip the network\'s stand-in was not asked: ' . $net_out . "\n";
	} else {
		ck( 'a run refuses a picture from an address that is not a file, draws the case in both its windows, and lists the address', $net_got['run'] ?? null, array( 'drawn' => array( '960 folded', '960 open' ), 'refused' => array( 'http://server/run/picture.svg' ), 'note' => array( '1 address that is not a file was refused, not asked of the network: http://server/run/picture.svg' ) ) );
		$net_parts = static function ( $part ) {
			return array( "http://server/$part/background.svg", "http://server/$part/lazy.svg", "http://server/$part/picture.svg" );
		};
		ck( 'a Chrome of this suite refuses a picture, a lazy picture and a background, in a tab of the browser and in a tab of a context; the picture the page carries in itself is the only one drawn', $net_got['own'] ?? null, array( 'refused' => array_merge( $net_parts( 'context' ), $net_parts( 'tab' ) ), 'pictures' => array( 'tab' => array( false, false, true ), 'context' => array( false, false, true ) ) ) );
		ck( 'and nothing reached the server, not a request and not a connection', $net_got['reached'] ?? null, array() );
	}
	// Every Chrome this suite's scripts open is told to refuse, before the next one opens. The two needles are joined
	// here so that this check's own lines hold neither.
	$net_launch = explode( 'chromium.' . 'launch(', (string) file_get_contents( __FILE__ ) );
	array_shift( $net_launch );
	$net_refuse = '.refuse' . 'Network(browser)';
	ck( 'each of this suite\'s scripts that opens Chrome tells it to refuse the network (eight scripts)', array( count( $net_launch ), count( array_filter( $net_launch, static function ( $after ) use ( $net_refuse ) { return false === strpos( $after, $net_refuse ); } ) ) ), array( 8, 0 ) );
	// Phones and looks: every kept case on a phone of 375 and of 320px (phone.mjs, phone.js).
	$phone_got = json_decode( (string) shell_exec( 'cd ' . escapeshellarg( $root ) . ' && ' . escapeshellarg( $node_run ) . ' ' . escapeshellarg( $layout . '/phone.mjs' ) . ' --in ' . escapeshellarg( $census_dir . 'all.json' ) . ' 2>/dev/null' ), true );
	if ( ! is_array( $phone_got ) ) {
		echo "skip the suites were not drawn on a phone\n";
	} else {
		$phone_faults = static function ( $kind ) use ( $phone_got ) {
			return array_filter( $phone_got['faults'], static function ( $fault ) use ( $kind ) { return 0 === strpos( (string) $fault, $kind . ' ' ); }, ARRAY_FILTER_USE_KEY );
		};
		ck( 'on a phone every kept case was drawn', $phone_got['drawn'], count( $all_cases ) );
		ck( 'on a phone no tab stands alone on a line of its row', $phone_faults( 'ALONE' ), array() );
		ck( 'on a phone the five stars stand on one line, the words for one and for five under their stars, not faded', $phone_faults( 'STARS' ), array() );
		ck( 'a refused control has a red edge and the sentence under it is red, in every kept case', $phone_faults( 'REFUSED' ), array() );
		ck( 'on a phone a mentor\'s row of a student holds the name, the call and Add a note, and the opened card the rest', $phone_faults( 'ROW' ), array() );
		ck( 'on a phone of 375 and of 320px nothing stands past the right edge of its page', $phone_faults( 'OUT' ), array() );
		ck( 'every text stands out from its ground by 4.5 to 1 at least', $phone_faults( 'PALE' ), array() );
		ck( 'the edge of every control stands out by 3 to 1 at least, a star to choose too', $phone_faults( 'FAINT' ), array() );
		ck( 'on a phone a chart or a table that goes on to the right fades at its edge, and no longer does at its end', $phone_faults( 'MORE' ), array() );
		ck( 'on a phone what is pressed answers at 44px of height at least', $phone_faults( 'TARGET' ), array() );
		ck( 'on a phone two things to press are 8px apart at least', $phone_faults( 'NEAR' ), array() );
	}
	$run_lines  = array();
	$run_status = 0;
	exec( 'cd ' . escapeshellarg( $root ) . ' && ' . escapeshellarg( $node_run ) . ' ' . escapeshellarg( $layout . '/run.mjs' ) . ' --in ' . escapeshellarg( $census_dir . 'all.json' ) . ' --out ' . escapeshellarg( $census_dir . 'result.json' ) . ' --census ' . escapeshellarg( $census_dir . 'census.json' ) . ' 2>&1', $run_lines, $run_status );
	// What the run refused, when a case that came into view named an address that is not a file: told, not failed.
	foreach ( preg_grep( '/^\d+ address(es)? that (is|are) not (a file|files) (was|were) refused, not asked of the network: /', $run_lines ) as $run_refused ) {
		echo '     ' . $run_refused . "\n";
	}
	$result = json_decode( read_layout( $census_dir . 'result.json' ), true );
	if ( 2 === $run_status || ! is_array( $result ) ) {
		echo 'skip the suites were not drawn: ' . implode( ' ', array_slice( $run_lines, -1 ) ) . "\n";
	} else {
		ck( 'every kept case was drawn (' . count( $all_cases ) . ')', count( array_unique( array_column( $result, 'name' ) ) ), count( $all_cases ) );
		$all_widths = array_values( array_unique( array_map( static function ( $r ) { return preg_replace( '/ panels open$/', '', $r['w'] ); }, $result ) ) );
		$found      = array();
		$other      = array();
		foreach ( $result as $r ) {
			foreach ( $r['faults'] as $f ) {
				if ( 1 !== preg_match( '/^(GAP|EDGE) /', $f ) ) {
					$other[] = $r['name'] . ' ' . $r['w'] . ' ' . $f;
					continue;
				}
				list( $suite_name, $case_name ) = explode( ' | ', $r['name'], 2 );
				$found[ $suite_name . "\n" . $case_name . "\n" . $f ][] = $r['w'];
			}
		}
		$got = array();
		foreach ( $found as $key => $widths ) {
			list( $suite_name, $case_name, $f ) = explode( "\n", $key, 3 );
			$got[] = array( $suite_name, $case_name, $f, $widths === $all_widths ? 'all' : implode( ', ', $widths ) );
		}
		$line = static function ( $e ) {
			return 'array( ' . implode( ', ', array_map( static function ( $v ) { return var_export( $v, true ); }, $e ) ) . ' ),';
		};
		$want_lines = array_map( $line, $known );
		$got_lines  = array_map( $line, $got );
		$new        = array_values( array_diff( $got_lines, $want_lines ) );
		$gone       = array_values( array_diff( $want_lines, $got_lines ) );
		// Gate B round 3: the ruled pairs the census reads on the rhythm but cannot fail when they go back (0px is on it), each
		// held to its value at every width and window: suite, the pair's kinds, words in either block, the value.
		// Every row of the census is read as a PHP array: with the Administrator and Sponsor Dashboards' cases (19 Nov
		// 2026) the rows outgrow the default 128MB.
		ini_set( 'memory_limit', '1024M' );
		$census = json_decode( read_layout( $census_dir . 'census.json' ), true );
		$ruled  = array(
			array( 'institution-panel', 'note', 'paragraph', '/agreement is not settled/', 8 ),
			array( 'institution-panel', 'muted line', 'paragraph', '/^Upload (the corrected|a new signed) agreement/', 8 ),
			// The numbered steps (1.123.145): each step's sentence over its form, or over the refusal said in that form.
			array( 'institution-panel', 'paragraph', 'message', '/^Generate the program/', 8 ),
			array( 'institution-panel', 'paragraph', 'field', '/^Generate the program/', 8 ),
			array( 'institution-panel', 'paragraph', 'choice group', '/^An Administrator reviews it/', 14 ),
			array( 'institution-panel', 'list', 'inner fold', '/^Record an agreement/', 24 ),
			// Under a returned or a revoked agreement the form over this line ends in what generating does (1.123.160); it ended
			// in its button until then. The room is the same.
			array( 'institution-panel', 'muted line', 'paragraph', '/^Your program contact/', 16 ),
			array( 'institution-import-form', 'muted line', 'table', '/^Columns this import does not read/', 8 ),
			array( 'institution-import-form', 'file box', 'paragraph', '/^Download a sample list/', 6 ),
			array( 'institution-import-form', 'error summary', 'field', '/need(s)? a change/', 16 ),
			array( 'institution-student-view', 'error summary', 'field', '/need(s)? a change/', 16 ),
			array( 'institution-student-view', 'paragraph', 'field', '/^These five details/', 8 ),
			array( 'institution-roster-view', 'card fold', 'muted line', '/^Read from the program records/', 24 ),
			array( 'institution-roster-view', 'muted line', 'muted line', '/^No students in this group/', 16 ),
			array( 'institution-people', 'list', 'muted line', '/^Nobody can act for this institution/', 16 ),
			// The spacing fixes of 20 Nov 2026 (the census of the Administrator and Sponsor Dashboards, 19 Nov), whose
			// surfaces the GAP check does not fail yet: "Decide" 12px over its panel with the script off (it stood 28px),
			// a refused form's summary 16px over the field under it on the Sponsor Dashboard as on the Institution
			// Dashboard (21px), a group's note the last option's 6px under it (5.4px), an empty view's line and a member's
			// Overview's "Nothing waits for you." at the root's 28px under the head or the figures' source line (40px), and
			// the mentor tiles' photo, name and counts 8px apart (7px).
			// Since 1.123.175 the tag **Needs you** stands beside that heading, and is the last thing over the panel.
			array( 'institution-request', 'block <span.wpcpm-status>', 'panel', '/^Needs you$/', 12 ),
			array( 'sponsor-event-queue', 'in-card heading', 'panel', '/^Decide$/', 12 ),
			array( 'administrators-dashboard', 'in-card heading', 'panel', '/^Decide$/', 12 ),
			array( 'sponsor-cards', 'error summary', 'paragraph', '/need(s)? a change/', 16 ),
			array( 'sponsor-offers', 'error summary', 'paragraph', '/need(s)? a change/', 16 ),
			array( 'sponsor-offers', 'block <label>', 'line of text', '/^Current students are always in/', 6 ),
			array( 'sponsors-dashboard', 'view head', 'muted line', '/^Nothing to show here yet/', 28 ),
			array( 'sponsors-dashboard', 'view head', 'muted line', '/^Nothing waits for you\./', 28 ),
			array( 'sponsors-dashboard', 'paragraph', 'muted line', '/^Nothing waits for you\./', 28 ),
			array( 'sponsor-cards', 'image', 'heading', '/wpcpm-mentor-tile__photo/', 8 ),
			array( 'sponsor-cards', 'heading', 'paragraph', '/students now/', 8 ),
			array( 'sponsor-cards', 'paragraph', 'paragraph', '/students now/', 8 ),
		);
		$ruled_got = array();
		foreach ( $ruled as $rule ) {
			list( $suite_name, $upper, $lower, $words, $value ) = $rule;
			$seen = array();
			foreach ( (array) $census as $row ) {
				if ( 'gap' === ( $row['type'] ?? '' ) && 0 === strpos( (string) $row['case'], $suite_name . ' | ' ) && $upper === $row['u'] && $lower === $row['l'] && ( 1 === preg_match( $words, (string) $row['a'] ) || 1 === preg_match( $words, (string) $row['b'] ) ) ) {
					$seen[ (string) $row['gap'] ] = true;
				}
			}
			$ruled_got[] = $suite_name . ' ' . $upper . ' to ' . $lower . ' ' . $words . ': ' . ( $seen ? implode( ', ', array_keys( $seen ) ) : 'none drawn' );
		}
		ck( 'the ruled pairs of round 3 hold their values in every case and window that draws them', $ruled_got, array_map( static function ( $rule ) { return $rule[0] . ' ' . $rule[1] . ' to ' . $rule[2] . ' ' . $rule[3] . ': ' . $rule[4]; }, $ruled ) );
		// The CELL findings still to fix, held here with the discipline of $known: each is its suite, the words of the
		// cell its line names and the main-area width it fires under, and the run fails on a CELL line that is no entry's and on an entry that no longer fires.
		// OVERFLOW, OVERLAP and H-SCROLL have no such list.
		// None left: the last, the cohort timeline's half-year band label cut with an ellipsis ("July to Dec..."), was
		// fixed on 13 December 2026 (a band of one or two months shows its year, the name on hover).
		$known_cells = array();
		$cell_hits = array_fill( 0, count( $known_cells ), 0 );
		$unlisted  = array();
		foreach ( $other as $other_line ) {
			$held = false;
			if ( 1 === preg_match( '/^([^|]+) \| .*? (\d+)(?: folded| open)?(?: panels open)? (CELL .*)$/', $other_line, $m ) ) {
				foreach ( $known_cells as $i => $cell_entry ) {
					if ( trim( $m[1] ) === $cell_entry[0] && (int) $m[2] < $cell_entry[2] && 1 === preg_match( $cell_entry[1], $m[3] ) ) {
						++$cell_hits[ $i ];
						$held = true;
						break;
					}
				}
			}
			if ( ! $held ) {
				$unlisted[] = $other_line;
			}
		}
		ck( 'no OVERFLOW, CELL, OVERLAP or H-SCROLL on any suite that is not a known CELL finding', $unlisted, array() );
		ck( 'and every known CELL finding still fires (one that no longer does is removed from the list)', array_keys( array_filter( $cell_hits, static function ( $n ) { return 0 === $n; } ) ), array() );
		echo '     ' . count( $known_cells ) . ' known CELL finding' . ( 1 === count( $known_cells ) ? '' : 's' ) . ', ' . array_sum( $cell_hits ) . " lines\n";
		ck( 'no GAP or EDGE fault that is not a known finding', $new, array() );
		ck( 'and every known finding still fires (one that no longer does is removed from the list)', $gone, array() );
		echo '     ' . count( $known ) . ' known findings, ' . count( $got ) . " found\n";
	}
}

echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
