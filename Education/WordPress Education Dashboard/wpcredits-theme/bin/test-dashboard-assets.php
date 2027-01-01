<?php
/**
 * A dashboard loads the stylesheets it uses, and no other dashboard's.
 *
 * A block theme draws the page's content before `wp_head`, so by `wp_enqueue_scripts` the plugin has asked for the sheets
 * of the dashboard it drew. The theme's sheet comes after those, and asks for none itself.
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
$asked = array();
$known = array();
$page  = array( 'dashboard' => true, 'frame' => true );

function add_action() {}
function add_filter() {}
function wpcredits_is_dashboard_page() { return $GLOBALS['page']['dashboard']; }
function wpcredits_is_student_page() { return $GLOBALS['page']['frame']; }
function get_theme_support( $feature ) { return 'wpcpm-dashboard-frame' === $feature ? array( array( 'student' ) ) : false; }
function is_page() { return false; }
function is_singular() { return false; }
function is_single() { return false; }
function get_theme_file_uri( $file ) { return 'https://site.example/theme/' . $file; }
function wp_style_is( $handle, $list = 'enqueued' ) { return 'registered' === $list ? in_array( $handle, $GLOBALS['known'], true ) : in_array( $handle, $GLOBALS['asked'], true ); }
function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false, $media = 'all' ) { $GLOBALS['styles'][ $handle ] = array( $src, $deps, $media ); }
class WPCPM_Mentors_Dashboard { const STYLE = 'wpcpm-mentor-dashboard'; const TRIAGE_STYLE = 'wpcpm-triage'; }
class WPCPM_Students_Dashboard { const STYLE = 'wpcpm-student-dashboard'; }
class WPCPM_Institutions_Dashboard { const STYLE = 'wpcpm-institution-dashboard'; }
class WPCPM_Administrators_Dashboard { const STYLE = 'wpcpm-administrator-dashboard'; }
class WPCPM_Sponsors_Dashboard { const STYLE = 'wpcpm-sponsor-dashboard'; }
class WPCPM_Call_Calendar { const STYLE = 'wpcpm-call-calendar'; }

function ck( $label, $got, $want ) {
	$ok = $got === $want;
	$GLOBALS['fails'] += $ok ? 0 : 1;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n" . ( $ok ? '' : '     got:  ' . json_encode( $got ) . "\n     want: " . json_encode( $want ) . "\n" );
}

require $dir . 'inc/dashboard.php';

/** The sheets the theme asks for on a page the plugin asked `$drawn` for: handle => what it comes after. */
function on_page( array $drawn, array $at = array() ) {
	$GLOBALS['known']  = array( 'wpcpm-mentor-dashboard', 'wpcpm-triage', 'wpcpm-student-dashboard', 'wpcpm-institution-dashboard', 'wpcpm-administrator-dashboard', 'wpcpm-sponsor-dashboard', 'wpcpm-call-calendar' );
	$GLOBALS['asked']  = $drawn;
	$GLOBALS['styles'] = array();
	$GLOBALS['page']   = $at + array( 'dashboard' => true, 'frame' => true );
	wpcredits_dashboard_assets();

	return array_map( static function ( $style ) { return $style[1]; }, $GLOBALS['styles'] );
}

foreach ( array(
	'a student\'s'       => array( 'wpcpm-mentor-dashboard', 'wpcpm-student-dashboard' ),
	'a mentor\'s'        => array( 'wpcpm-mentor-dashboard', 'wpcpm-triage', 'wpcpm-call-calendar' ),
	'an institution\'s'  => array( 'wpcpm-mentor-dashboard', 'wpcpm-institution-dashboard' ),
	'an Administrator\'s' => array( 'wpcpm-mentor-dashboard', 'wpcpm-administrator-dashboard' ),
	'a sponsor\'s'       => array( 'wpcpm-mentor-dashboard', 'wpcpm-sponsor-dashboard' ),
) as $whose => $drawn ) {
	$after = on_page( $drawn )['wpcredits-dashboard'];
	sort( $after );
	$want = array_merge( $drawn, array( 'wpcredits-style' ) );
	sort( $want );
	ck( $whose . ' dashboard: the theme\'s sheet comes after the sheets the page asked for, and brings no other', $after, $want );
}

ck( 'a page that asked for none gets none', on_page( array() )['wpcredits-dashboard'], array( 'wpcredits-style' ) );
ck( 'a page in the frame gets the two typefaces alone, not the homepage\'s sheet', array_keys( on_page( array(), array( 'dashboard' => false ) ) ), array( 'wpcredits-dashboard', 'wpcredits-faces', 'wpcredits-dashboard-print' ) );
ck( 'one outside the frame does not', array_keys( on_page( array(), array( 'frame' => false ) ) ), array( 'wpcredits-dashboard', 'wpcredits-dashboard-print' ) );
ck( 'the paper sheet is for paper', $GLOBALS['styles']['wpcredits-dashboard-print'][2], 'print' );
ck( 'any other page gets nothing', on_page( array(), array( 'dashboard' => false, 'frame' => false ) ), array() );

$faces = (string) @file_get_contents( $dir . 'assets/css/faces.css' );
$hub   = (string) file_get_contents( $dir . 'assets/css/hub.css' );
ck( 'the faces\' sheet holds the two typefaces and their names, and no rule for a page', array( substr_count( $faces, '@font-face {' ), substr_count( $faces, '--wpc-hub-serif:' ), substr_count( $faces, '--wpc-hub-sans:' ), substr_count( preg_replace( '#/\*.*?\*/#s', '', $faces ), '{' ) ), array( 4, 1, 1, 5 ) );
ck( 'and the homepage\'s sheet does not repeat them', array( substr_count( $hub, '@font-face' ), substr_count( $hub, '--wpc-hub-serif:' ) ), array( 0, 0 ) );

echo "\n" . ( $fails ? "$fails FAILURE(S)\n" : "ALL PASS\n" );
exit( $fails ? 1 : 0 );
