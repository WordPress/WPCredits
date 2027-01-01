<?php
/**
 * Typing that is not saved is asked about before it is left behind (assets/js/unsaved.js), on the Report form view of the
 * Student Report Card: the report and the feedback forms are a tab each, and a tab is a page of its own.
 *
 * The script is run in node (bin/js/unsaved.js). The markup it reads is checked where it is drawn: the report in
 * bin/test-report-form.php, the feedback forms in bin/test-feedback.php, the page in bin/test-student-report-frame.php.
 * Here the script and the two forms are held to one set of names.
 *
 * Run: php bin/test-unsaved.php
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

$file = __DIR__ . '/../assets/js/unsaved.js';
$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );
if ( '' === $node ) {
	echo "skip the script was not run: node is not on the path\n";
} else {
	exec( escapeshellarg( $node ) . ' ' . escapeshellarg( __DIR__ . '/js/unsaved.js' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $said, $ended );
	foreach ( $said as $line ) {
		echo '  ' . $line . "\n";
	}
	ck( 'the script does what its scenarios say', array( $ended, count( $said ) >= 13 ), array( 0, true ) );
}

$script = (string) @file_get_contents( $file );
$report = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-student-report-form.php' );
$survey = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-student-feedback.php' );
ck( 'what the script looks for is what the forms print', array_values( array_filter( array( 'data-wpcpm-leave', 'data-wpcpm-unsaved-now' ), static function ( $name ) use ( $script, $report ) { return false === strpos( $script, $name ) || false === strpos( $report, $name ); } ) ), array() );
ck( 'and the report and the feedback forms print it in one place', array( substr_count( $report, 'self::leave_attrs(' ), substr_count( $survey, 'WPCPM_Student_Report_Form::leave_attrs(' ) ), array( 1, 1 ) );

echo "\n" . ( $fail ? "$fail of $checks checks failed" : "all $checks checks passed" ) . "\n";
exit( $fail ? 1 : 0 );
