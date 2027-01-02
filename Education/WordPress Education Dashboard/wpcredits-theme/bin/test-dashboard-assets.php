<?php
/**
 * A dashboard loads the stylesheets it uses, and no other dashboard's.
 *
 * The theme's sheets come after every sheet of the plugin, on every page and whichever was asked for first, and the
 * theme asks for none of the plugin's itself.
 *
 * Run from the theme's folder:  php bin/test-dashboard-assets.php
 *
 * @package WPCredits_Theme
 */

if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCREDITS_VERSION', '9.9.9' );
$dir   = dirname( __DIR__ ) . '/';
$fails = 0;
$page  = array( 'dashboard' => true, 'frame' => true );

$hooks = array();
function add_action( $hook, $callback, $priority = 10 ) { $GLOBALS['hooks'][] = array( $hook, $callback, $priority ); }
function add_filter() {}
function wpcredits_is_dashboard_page() { return $GLOBALS['page']['dashboard']; }
function wpcredits_is_student_page() { return $GLOBALS['page']['frame']; }
function get_theme_support( $feature ) { return 'wpcpm-dashboard-frame' === $feature ? array( array( 'student' ) ) : false; }
function is_page() { return false; }
function is_singular() { return false; }
function is_single() { return false; }
function get_theme_file_uri( $file ) { return 'https://site.example/theme/' . $file; }
function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false, $media = 'all' ) { $GLOBALS['styles'][ $handle ] = array( $src, $deps, $media ); }

/** WordPress's list of sheets, as far as the order goes. */
class Sheets {
	public $registered = array();
	public $queue      = array();
	public function query( $handle ) { return $this->registered[ $handle ] ?? false; }
	/** Ask for a sheet that stands on `$deps`. */
	public function ask( $handle, array $deps = array() ) { $this->registered[ $handle ] = (object) array( 'deps' => $deps ); $this->queue[] = $handle; }
	/** The order they print in: each after what it stands on, and none that stands on a sheet nobody registered. */
	public function printed() { $out = array(); foreach ( $this->queue as $handle ) { $this->one( $handle, $out ); } return $out; }
	private function one( $handle, array &$out ) {
		if ( in_array( $handle, $out, true ) ) { return true; }
		if ( ! isset( $this->registered[ $handle ] ) || array_diff( $this->registered[ $handle ]->deps, array_keys( $this->registered ) ) ) { return false; }
		foreach ( $this->registered[ $handle ]->deps as $needed ) { if ( ! $this->one( $needed, $out ) ) { return false; } }
		$out[] = $handle;
		return true;
	}
}
function wp_styles() { return $GLOBALS['sheets']; }

function ck( $label, $got, $want ) {
	$ok = $got === $want;
	$GLOBALS['fails'] += $ok ? 0 : 1;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n" . ( $ok ? '' : '     got:  ' . json_encode( $got ) . "\n     want: " . json_encode( $want ) . "\n" );
}

require $dir . 'inc/dashboard.php';

/** The sheets the theme asks for on a page: handle => what it stands on. */
function on_page( array $at = array() ) {
	$GLOBALS['styles'] = array();
	$GLOBALS['page']   = $at + array( 'dashboard' => true, 'frame' => true );
	wpcredits_dashboard_assets();

	return array_map( static function ( $style ) { return $style[1]; }, $GLOBALS['styles'] );
}

/** What a page prints: the plugin's sheets asked for, `$late` of them only after the theme's own. */
function prints( array $drawn, array $late = array(), array $nobody = array() ) {
	$GLOBALS['sheets'] = new Sheets();
	foreach ( $drawn as $handle => $deps ) { $GLOBALS['sheets']->ask( $handle, $deps ); }
	$GLOBALS['sheets']->ask( 'wpcredits-style' );
	foreach ( on_page() as $handle => $deps ) { $GLOBALS['sheets']->ask( $handle, $deps ); }
	foreach ( $late as $handle => $deps ) { $GLOBALS['sheets']->ask( $handle, $deps ); }
	foreach ( $nobody as $handle ) { unset( $GLOBALS['sheets']->registered[ $handle ] ); }
	wpcredits_style_after_plugin();

	return $GLOBALS['sheets']->printed();
}

ck( 'the order is settled last of all, when nobody asks for a sheet or takes one away any more', in_array( array( 'wp_print_styles', 'wpcredits_style_after_plugin', PHP_INT_MAX ), $hooks, true ), true );

$shared = array( 'wpcpm-mentor-dashboard' => array() );
$own    = array( 'wpcredits-style', 'wpcredits-dashboard', 'wpcredits-faces', 'wpcredits-dashboard-print' );
foreach ( array(
	'a student\'s'        => array( 'wpcpm-student-dashboard', 'wpcpm-report-form' ),
	'a mentor\'s'         => array( 'wpcpm-triage', 'wpcpm-call-calendar' ),
	'an institution\'s'   => array( 'wpcpm-institution-dashboard' ),
	'an Administrator\'s' => array( 'wpcpm-administrator-dashboard', 'wpcpm-tracks' ),
	'a sponsor\'s'        => array( 'wpcpm-sponsor-dashboard' ),
) as $whose => $drawn ) {
	$drawn = array_fill_keys( $drawn, array( 'wpcpm-mentor-dashboard' ) );
	ck( $whose . ' dashboard: the theme\'s sheets come after the sheets the page asked for, and bring no other', prints( $shared + $drawn ), array_merge( array_keys( $shared + $drawn ), $own ) );
	ck( '  and do when the plugin asks last', prints( array(), $shared + $drawn ), array_merge( array_keys( $shared + $drawn ), $own ) );
}
ck( 'a sheet that is not the plugin\'s stays where it was', prints( array( 'global-styles' => array() ), array( 'wpcpm-waiting' => array(), 'another' => array() ) ), array_merge( array( 'global-styles', 'wpcpm-waiting' ), $own, array( 'another' ) ) );
ck( 'the Help Center\'s is not brought to the front where the theme\'s own come early: it wins over WordPress\'s by its place', prints( array(), array( 'global-styles' => array(), 'wpcpm-waiting' => array(), 'wpcpm-help-center' => array( 'wpcpm-waiting' ) ) ), array_merge( array( 'wpcpm-waiting' ), $own, array( 'global-styles', 'wpcpm-help-center' ) ) );
ck( '  and comes before them where it was asked for first', prints( array( 'global-styles' => array(), 'wpcpm-help-center' => array() ) ), array_merge( array( 'global-styles', 'wpcpm-help-center' ), $own ) );
ck( 'a sheet of the plugin that WordPress cannot print does not take the theme\'s down with it', prints( array( 'wpcpm-a' => array( 'wpcpm-gone' ), 'wpcpm-b' => array() ), array(), array() ), array_merge( array( 'wpcpm-b' ), $own ) );
ck( 'nor does one that was asked for and never registered', prints( array( 'wpcpm-a' => array(), 'wpcpm-b' => array() ), array(), array( 'wpcpm-a' ) ), array_merge( array( 'wpcpm-b' ), $own ) );
$sheets = new Sheets();
wpcredits_style_after_plugin();
ck( 'where the theme\'s own sheet is not loaded, nothing happens', $sheets->registered, array() );

ck( 'the dashboards\' sheet stands on the theme\'s own alone', on_page()['wpcredits-dashboard'], array( 'wpcredits-style' ) );
ck( 'a page in the frame gets the two typefaces alone, not the homepage\'s sheet', array_keys( on_page( array( 'dashboard' => false ) ) ), array( 'wpcredits-dashboard', 'wpcredits-faces', 'wpcredits-dashboard-print' ) );
ck( 'one outside the frame does not', array_keys( on_page( array( 'frame' => false ) ) ), array( 'wpcredits-dashboard', 'wpcredits-dashboard-print' ) );
ck( 'the paper sheet is for paper', $GLOBALS['styles']['wpcredits-dashboard-print'][2], 'print' );
ck( 'any other page gets nothing', on_page( array( 'dashboard' => false, 'frame' => false ) ), array() );

$faces = (string) @file_get_contents( $dir . 'assets/css/faces.css' );
$hub   = (string) file_get_contents( $dir . 'assets/css/hub.css' );
ck( 'the faces\' sheet holds the two typefaces and their names, and no rule for a page', array( substr_count( $faces, '@font-face {' ), substr_count( $faces, '--wpc-hub-serif:' ), substr_count( $faces, '--wpc-hub-sans:' ), substr_count( preg_replace( '#/\*.*?\*/#s', '', $faces ), '{' ) ), array( 4, 1, 1, 5 ) );
ck( 'and the homepage\'s sheet does not repeat them', array( substr_count( $hub, '@font-face' ), substr_count( $hub, '--wpc-hub-serif:' ) ), array( 0, 0 ) );

echo "\n" . ( $fails ? "$fails FAILURE(S)\n" : "ALL PASS\n" );
exit( $fails ? 1 : 0 );
