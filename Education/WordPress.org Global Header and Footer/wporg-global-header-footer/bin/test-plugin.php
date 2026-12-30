<?php
/**
 * The plugin's own code, checked without WordPress: `php bin/test-plugin.php`. Exits 1 when a check fails.
 */

namespace {
	define( 'ABSPATH', __DIR__ );
	$GLOBALS['hooks'] = array();
	function add_filter( $hook, $callback ) { $GLOBALS['hooks'][ $hook ][] = $callback; }
	function add_action( $hook, $callback ) { $GLOBALS['hooks'][ $hook ][] = $callback; }
	function plugins_url( $path = '' ) { return 'https://example.org/wp-content/plugins/wporg-global-header-footer/' . ltrim( $path, '/' ); }
	function esc_url_raw( $url ) { return $url; }
	function wp_add_inline_style( $handle, $css ) { $GLOBALS['css'][ $handle ] = $css; }

	// The functions alone: the file loads the vendored blocks, which need WordPress.
	$source = file_get_contents( dirname( __DIR__ ) . '/wporg-global-header-footer.php' );
	preg_match( '/^namespace\s+([^;]+);/m', $source, $ns );
	$code = '';
	foreach ( array( 'arrows_as_text', 'off_network_styles' ) as $name ) {
		preg_match( '/^function ' . $name . '\(.*?^}\n/ms', $source, $found );
		$code .= $found[0];
	}
	file_put_contents( $tmp = tempnam( sys_get_temp_dir(), 'ghf' ), "<?php\nnamespace {$ns[1]};\n" . str_replace( '__FILE__', "'x'", $code ) );
	require $tmp;
	unlink( $tmp );

	$arrows = $ns[1] . '\arrows_as_text';
	$styles = $ns[1] . '\off_network_styles';
	$failed = 0;
	$check  = static function ( $what, $got, $want ) use ( &$failed ) {
		$ok = $got === $want;
		$failed += $ok ? 0 : 1;
		echo $ok ? 'ok   ' : 'FAIL ', $what, "\n";
	};

	$span = static function ( $arrow ) { return '<a href="https://ma.tt/">Matt <span aria-hidden="true" class="wp-exclude-emoji">' . $arrow . '</span></a>'; };
	$check( 'an arrow after an outside link gets the text form', $arrows( $span( '↗' ) ), $span( "↗\u{FE0E}" ) );
	$check( 'an arrow that has the text form is left alone', $arrows( $span( "↗\u{FE0E}" ) ), $span( "↗\u{FE0E}" ) );
	$check( 'an arrow that asks for the emoji form gets no second mark', $arrows( $span( "↗\u{FE0F}" ) ), $span( "↗\u{FE0F}" ) );
	$check( 'an arrow anywhere else is left alone: an address, a label, running text', $arrows( '<a href="/?s=↗" aria-label="Open ↗">a ↗ b</a>' ), '<a href="/?s=↗" aria-label="Open ↗">a ↗ b</a>' );
	$check( 'markup that is not valid UTF-8 comes back as it was', $arrows( "\xC3\x28 " . $span( '↗' ) ), "\xC3\x28 " . $span( '↗' ) );
	$check( 'empty markup stays empty', $arrows( '' ), '' );

	$styles();
	$css = $GLOBALS['css']['wporg-global-header-footer'] ?? '';
	preg_match( '#plugins/wporg-global-header-footer/([^"]+\.woff2)#', $css, $font );
	$check( 'the arrows\' font is in the plugin, where the style looks for it', is_file( dirname( __DIR__ ) . '/' . ( $font[1] ?? 'none' ) ), true );
	$vendor = file_get_contents( dirname( __DIR__ ) . '/vendor/global-header-footer/blocks.php' );
	$check( 'WordPress.org still puts its arrows in the element the filter and the style look for', false !== strpos( $vendor, '<span aria-hidden="true" class="wp-exclude-emoji">' ) && false !== strpos( $css, '.wp-exclude-emoji' ), true );

	echo $failed ? "$failed FAILED\n" : "all pass\n";
	exit( $failed ? 1 : 0 );
}
