<?php
/**
 * The page a semester report is written on (Write, 1.123.145): assets/js/report-editor.js.
 *
 * It asks before the page is left with words, a section left out or a choice about a quote that is not saved: by a link,
 * by another press of the page, or by the browser. Save the report and Approve this report carry the words, so they ask
 * nothing. And the closed line of a section's fold follows its box. The script is run in node (bin/js/report-editor.js);
 * the markup it reads is checked in bin/test-semester-report.php, and here the two are held to one number and to one set
 * of names.
 *
 * Run: php bin/test-report-editor.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$fail   = 0;
$checks = 0;
function ck( $label, $got, $want ) {
	global $fail, $checks;
	++$checks;
	if ( $got === $want ) {
		echo "  ok   $label\n";
		return;
	}
	++$fail;
	echo "  FAIL $label\n       expected: " . var_export( $want, true ) . "\n       actual:   " . var_export( $got, true ) . "\n";
}

$file = __DIR__ . '/../assets/js/report-editor.js';
$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );
if ( '' === $node ) {
	echo "skip the script was not run: node is not on the path\n";
} else {
	exec( escapeshellarg( $node ) . ' ' . escapeshellarg( __DIR__ . '/js/report-editor.js' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $said, $ended );
	foreach ( $said as $line ) {
		echo '  ' . $line . "\n";
	}
	ck( 'the script does what its scenarios say', array( $ended, count( $said ) >= 17 ), array( 0, true ) );
}

$script = (string) @file_get_contents( $file );
$screen = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-semester-report-screen.php' );
ck( 'the closed line is cut at the same number of letters by the page and by the script', array( preg_match( '/const FIRST_WORDS = (\d+);/', $screen, $a ), preg_match( '/var FIRST_WORDS = (\d+);/', $script, $b ), $a[1] ?? null ), array( 1, 1, $b[1] ?? null ) );
$names = array( 'data-wpcpm-leave', 'data-wpcpm-unsaved-now', 'wpcpm-nothing', 'wpcpm-quoted', 'quote_include_', 'wpcpm-report-left-out' );
ck( 'and what the script looks for is what the page prints', array_values( array_filter( $names, static function ( $name ) use ( $script, $screen ) { return false === strpos( $script, $name ) || false === strpos( $screen, $name ); } ) ), array() );

echo "\n" . ( $fail ? "$fail of $checks checks failed" : "all $checks checks passed" ) . "\n";
exit( $fail ? 1 : 0 );
