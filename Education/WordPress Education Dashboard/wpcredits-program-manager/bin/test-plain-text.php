<?php
/**
 * What people type stays text on the plugin's pages: no short code in it runs, and a text box holds the words as they
 * were saved.
 *
 * A block's output runs through the rest of `the_content` after `do_blocks()`, with every saved word in it: a block of the
 * plugin, or one of the program's theme, which prints the plugin's figures. So does what a short code of the plugin drew in
 * a synced pattern. The suite runs WordPress's own functions over them, from the copy the Docker kit has on this machine;
 * without that copy it checks the plugin's part alone.
 *
 * Run from the plugin root:  php bin/test-plain-text.php
 *
 * @package WPCreditsProgramManager
 */

define( 'ABSPATH', __DIR__ . '/' );

$core = getenv( 'HOME' ) . '/Projects/wpcredits-docker/site/wp-includes/';
$core = is_readable( $core . 'shortcodes.php' ) ? $core : '';

if ( '' !== $core ) {
	define( 'WPINC', 'wp-includes' );
	require $core . 'plugin.php';
	require $core . 'formatting.php';
	require $core . 'kses.php';
	require $core . 'shortcodes.php';

	// What those files ask of the rest of WordPress when a short code runs in an attribute: such a run is then a check that
	// fails, and no error.
	function get_option( $name, $default = false ) { return 'blog_charset' === $name ? 'UTF-8' : $default; }
	function is_utf8_charset( $charset = null ) { return true; }
	function _canonical_charset( $charset ) { return 'UTF-8'; }
	function wp_allowed_protocols() { return array( 'http', 'https' ); }

	if ( is_readable( $core . 'utf8.php' ) ) {
		require $core . 'utf8.php';
	}
} else {
	$GLOBALS['hooks'] = array();

	function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
		$GLOBALS['hooks'][ $hook ][] = array( $callback, $priority, $args );
	}

	function has_filter( $hook, $callback = false ) {
		foreach ( $GLOBALS['hooks'][ $hook ] ?? array() as $one ) {
			if ( $callback === $one[0] ) {
				return $one[1];
			}
		}

		return false;
	}
}

if ( ! function_exists( '_x' ) ) {
	function _x( $text, $context, $domain = 'default' ) {
		return $text;
	}
}

$file = dirname( __DIR__ ) . '/includes/class-wpcpm-plain-text.php';

if ( ! is_readable( $file ) ) {
	echo "FAIL includes/class-wpcpm-plain-text.php is there\n\n1 check(s), 1 failure(s)\n";
	exit( 1 );
}

require $file;

$checks = 0;
$failed = 0;

function ck( $what, $got, $want ) {
	++$GLOBALS['checks'];

	if ( $got === $want ) {
		echo 'ok   ' . $what . "\n";
		return;
	}

	++$GLOBALS['failed'];
	echo 'FAIL ' . $what . "\n     got:  " . var_export( $got, true ) . "\n     want: " . var_export( $want, true ) . "\n";
}

/** The words a reader sees in an element's source: its character references read, as a browser reads them. */
function seen( $html ) {
	return html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

echo "=== A block's output has no bracket a short code can begin with ===\n";

WPCPM_Plain_Text::init();

$block = static function ( $html, $name = 'wpcpm/student-dashboard' ) {
	return WPCPM_Plain_Text::in_block( $html, array( 'blockName' => $name ) );
};
$typed = 'I read [audio src=https://example.org/a.mp3] and a[0] and [gallery].';

ck( 'the filter stands on render_block, after the block has drawn', false !== has_filter( 'render_block', array( 'WPCPM_Plain_Text', 'in_block' ) ), true );
ck( 'no opening bracket is left in the text', strpos( $block( '<p>' . $typed . '</p>' ), '[' ), false );
ck( 'and a reader sees what was typed', seen( $block( '<p>' . $typed . '</p>' ) ), '<p>' . $typed . '</p>' );
ck( 'nor in an attribute, where a browser reads it back', $block( '<input name="roles[]" value="[gallery]" />' ), '<input name="roles&#091;]" value="&#091;gallery]" />' );
ck( 'the output without a bracket is the same string', $block( '<p>Plain "words" - and more...</p>' ), '<p>Plain "words" - and more...</p>' );

$script = '<script type="application/json" class="wpcpm-anchor-views">{"a":["b","c"]}</script>';
$style  = '<style>a[href]{color:red}</style>';
ck( 'a script and a style keep theirs, since a browser reads those as they stand', $block( '<p>[gallery]</p>' . $script . $style . '<p>[audio]</p>' ), '<p>&#091;gallery]</p>' . $script . $style . '<p>&#091;audio]</p>' );
ck( 'a script typed as text is no script', $block( '<p>&lt;script&gt;[gallery]&lt;/script&gt;</p>' ), '<p>&lt;script&gt;&#091;gallery]&lt;/script&gt;</p>' );
ck( 'a second time changes nothing', $block( $block( '<p>[gallery]</p>' . $script ) ), $block( '<p>[gallery]</p>' . $script ) );
ck( 'a block of the program\'s theme is written as the plugin\'s own are: it prints schools, places and areas from the plugin', $block( '<p>[gallery]</p>', 'wpcredits/stats-section' ), '<p>&#091;gallery]</p>' );
ck( 'a block of somebody else is left alone', $block( '<p>[gallery]</p>', 'core/shortcode' ), '<p>[gallery]</p>' );
ck( 'and so is what has no name', array( $block( '<p>[gallery]</p>', null ), WPCPM_Plain_Text::in_block( '<p>[gallery]</p>', null ) ), array( '<p>[gallery]</p>', '<p>[gallery]</p>' ) );
ck( 'what is no string is given back', WPCPM_Plain_Text::in_block( null, array( 'blockName' => 'wpcpm/sponsors' ) ), null );

ck( 'what the plugin adds to a page outside a block is written the same way, by the function a block\'s output goes through', array( WPCPM_Plain_Text::text( '<p>[gallery]</p>' . $script ), WPCPM_Plain_Text::text( '<p>Plain</p>' ) ), array( $block( '<p>[gallery]</p>' . $script ), '<p>Plain</p>' ) );

$code = static function ( $html, $tag ) {
	return WPCPM_Plain_Text::in_short_code( $html, $tag );
};
ck( 'the filter stands on do_shortcode_tag, after the short code has drawn', false !== has_filter( 'do_shortcode_tag', array( 'WPCPM_Plain_Text', 'in_short_code' ) ), true );
ck( 'what a short code of the plugin drew is written the same way; another\'s, and what is no string, is left alone', array( $code( '<p>[gallery]</p>' . $script, 'wpcpm_student_dashboard' ), $code( '<p>[gallery]</p>', 'gallery' ), $code( null, 'wpcpm_student_dashboard' ) ), array( '<p>&#091;gallery]</p>' . $script, '<p>[gallery]</p>', null ) );

$long = str_repeat( '<p>One more answer, a[1], with some words in it.</p>', 40000 );
ck( 'a page of two megabytes is read whole', strpos( $block( $long . $script ), 'a[' ), false );

echo "\n=== A text box is not texturized ===\n";

ck( 'textarea joins the elements WordPress leaves alone, once', array( WPCPM_Plain_Text::text_boxes( array( 'pre', 'code' ) ), WPCPM_Plain_Text::text_boxes( array( 'textarea' ) ) ), array( array( 'pre', 'code', 'textarea' ), array( 'textarea' ) ) );
ck( 'what is no list becomes one', WPCPM_Plain_Text::text_boxes( null ), array( 'textarea' ) );

if ( '' === $core ) {
	echo "skip WordPress's own functions were not run: no copy at ~/Projects/wpcredits-docker/site\n";
} else {
	echo "\n=== The same through WordPress's own functions ===\n";

	$GLOBALS['wp_cockneyreplace'] = array();
	$ran                          = 0;
	add_shortcode(
		'audio',
		static function () use ( &$ran ) {
			++$ran;

			return '<audio></audio>';
		}
	);

	/** What `the_content` does to a block's output after `do_blocks()`, in its order. */
	$page  = static function ( $html ) {
		return do_shortcode( shortcode_unautop( wptexturize( $html ) ) );
	};
	$words = 'He said "yes" - it\'s 5 -- 6, 9x9... [audio src=https://example.org/a.mp3] [no-code]';
	$box   = '<textarea name="answer">' . $words . '</textarea>';
	$html  = '<p>' . $words . '</p>' . $box . '<input value="[audio]" />' . $script;

	remove_filter( 'no_texturize_tags', array( 'WPCPM_Plain_Text', 'text_boxes' ) );
	$before = $page( '<p>' . $words . '</p>' . $box );
	ck( 'without the plugin\'s part the short code runs, in the text and in the box, and the box\'s words change: the checks can fail', array( $ran >= 2, false === strpos( $before, $box ) ), array( true, true ) );

	add_filter( 'no_texturize_tags', array( 'WPCPM_Plain_Text', 'text_boxes' ) );
	$ran   = 0;
	$after = $page( apply_filters( 'render_block', $html, array( 'blockName' => 'wpcpm/student-dashboard' ) ) );
	ck( 'with it none runs', $ran, 0 );
	ck( 'the box holds what was saved, letter by letter', false !== strpos( seen( $after ), $box ), true );
	ck( 'the text shows the short code as it was typed', false !== strpos( seen( $after ), '[audio src=https://example.org/a.mp3] [no-code]</p>' ), true );
	ck( 'the field and the script keep theirs', array( false !== strpos( seen( $after ), '<input value="[audio]" />' ), false !== strpos( $after, $script ) ), array( true, true ) );

	// The map of the public page of figures, as the theme's block prints it: its places in an attribute, as JSON.
	$places = array(
		array(
			'city'         => 'Example [audio]',
			'country'      => 'Exampleland',
			'lat'          => 50.5,
			'institutions' => array( 'Example "A" & [audio src=https://example.org/a.mp3] College' ),
		),
	);
	$map    = '<div class="wpc-stats" data-section="map" data-markers="' . esc_attr( json_encode( $places, JSON_HEX_AMP ) ) . '"><p>' . esc_html( $places[0]['institutions'][0] ) . '</p></div>';
	$ran    = 0;
	$after  = $page( apply_filters( 'render_block', $map, array( 'blockName' => 'wpcredits/stats-section' ) ) );
	ck( 'a school\'s name with a short code in it runs none on the page of figures, in the text or on the map', $ran, 0 );
	ck( 'the map reads its places back as they were typed', preg_match( '#data-markers="([^"]*)"#', $after, $found ) ? json_decode( seen( $found[1] ), true ) : null, $places );
	ck( 'and a reader sees the name', false !== strpos( seen( $after ), '<p>' . $places[0]['institutions'][0] . '</p>' ), true );

	/** What a synced pattern does to its text, and `the_content` to the page it stands on after it. */
	$pattern = static function ( $html ) use ( $page ) {
		return $page( wptexturize( do_shortcode( shortcode_unautop( $html ) ) ) );
	};
	add_shortcode(
		'wpcpm_example',
		static function () use ( $html ) {
			return $html;
		}
	);
	$ran   = 0;
	$after = $pattern( '[wpcpm_example]' );
	ck( 'a page of the plugin put in a synced pattern by its short code runs none of the short codes typed in it, though WordPress reads the pattern twice', $ran, 0 );
	ck( 'and holds the words, the box, the field and the script as they were', array( false !== strpos( seen( $after ), '[audio src=https://example.org/a.mp3] [no-code]</p>' ), false !== strpos( seen( $after ), $box ), false !== strpos( seen( $after ), '<input value="[audio]" />' ), false !== strpos( $after, $script ) ), array( true, true, true, true ) );

	$ran = 0;
	ck( 'markup made to be pasted into another page, which goes through text(), runs none there either', array( seen( $page( WPCPM_Plain_Text::text( '<li><strong>Example [audio] Company</strong></li>' ) ) ), $ran ), array( '<li><strong>Example [audio] Company</strong></li>', 0 ) );

	$ran = 0;
	ck( 'a short code somebody put on another page still runs', array( $page( apply_filters( 'render_block', '[audio]', array( 'blockName' => 'core/shortcode' ) ) ), $ran ), array( '<audio></audio>', 1 ) );
}

echo "\n=== The plugin loads it ===\n";

$main = (string) file_get_contents( dirname( __DIR__ ) . '/wpcredits-program-manager.php' );
ck( 'the main file loads the class and starts it', array( 1 === substr_count( $main, "'includes/class-wpcpm-plain-text.php'" ), 1 === substr_count( $main, 'WPCPM_Plain_Text::init();' ) ), array( true, true ) );

echo "\n" . $checks . ' check(s), ' . $failed . " failure(s)\n";
exit( $failed > 0 ? 1 : 0 );
