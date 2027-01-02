<?php
/**
 * Minimal assertion harness. Run with: php tests/run-tests.php
 *
 * @package WPCC_Tracker
 */

$GLOBALS['wpcct_t'] = array( 'pass' => 0, 'fail' => 0, 'fails' => array() );

function t_ok( $cond, $label ) {
	if ( $cond ) {
		$GLOBALS['wpcct_t']['pass']++;
		return;
	}
	$GLOBALS['wpcct_t']['fail']++;
	$GLOBALS['wpcct_t']['fails'][] = $label;
}

function t_eq( $actual, $expected, $label ) {
	$ok = $actual === $expected;
	if ( ! $ok ) {
		$label .= sprintf(
			' (expected %s, got %s)',
			var_export( $expected, true ),
			var_export( $actual, true )
		);
	}
	t_ok( $ok, $label );
}

function t_report() {
	$t = $GLOBALS['wpcct_t'];
	foreach ( $t['fails'] as $f ) {
		echo "FAIL  " . $f . "\n";
	}
	printf( "\n%d passed, %d failed\n", $t['pass'], $t['fail'] );
	exit( $t['fail'] > 0 ? 1 : 0 );
}

/**
 * Load a frozen Campus Connect Details export.
 *
 * Two are kept, deliberately. The 2026-08-27 one is what the reconciliation
 * table in the design document was derived from, so its numbers are assertions
 * and must not be regenerated. The 2026-10-07 one is a second, later export of
 * the same report, kept so that upstream drift shows up as a failing test
 * rather than as tribal knowledge: between the two, the report gained 23
 * events and changed the spelling of one Status.
 *
 * @param string $name File name inside tests/fixtures.
 * @return array List of rows, each an associative array keyed by column header.
 */
function wpcct_load_fixture( $name = 'campus-connect-details-2026-08-27.tsv' ) {
	static $cache = array();

	if ( isset( $cache[ $name ] ) ) {
		return $cache[ $name ];
	}

	$path  = __DIR__ . '/fixtures/' . $name;
	$lines = file( $path, FILE_IGNORE_NEW_LINES );
	if ( ! $lines ) {
		fwrite( STDERR, "Fixture missing: $path\n" );
		exit( 1 );
	}

	$head = explode( "\t", array_shift( $lines ) );
	$rows = array();
	foreach ( $lines as $line ) {
		if ( '' === trim( $line ) ) {
			continue;
		}
		$cells = explode( "\t", $line );
		$cells = array_pad( $cells, count( $head ), '' );
		$rows[] = array_combine( $head, array_slice( $cells, 0, count( $head ) ) );
	}

	$cache[ $name ] = $rows;

	return $rows;
}

/**
 * A filter stub, so tests can pin values the plugin reads through
 * `WPCCT_Normalize::filter()`. Without it that helper falls through to its
 * default, which for `wpcct_current_year` is the wall clock, making any
 * assertion about a fixture's year fail once the year turns over.
 *
 * Returns the value unchanged unless a test has set an override, so every
 * other filtered value behaves exactly as it did before.
 */
$GLOBALS['wpcct_test_filters'] = array();

function apply_filters( $hook, $value ) {
	return array_key_exists( $hook, $GLOBALS['wpcct_test_filters'] )
		? $GLOBALS['wpcct_test_filters'][ $hook ]
		: $value;
}

/**
 * Pin one filtered value for the assertions that follow.
 */
function t_filter( $hook, $value ) {
	$GLOBALS['wpcct_test_filters'][ $hook ] = $value;
}

/**
 * The body of one method, braces counted, so an assertion about a method's
 * insides cannot be satisfied by a match somewhere else in the file.
 *
 * @param string $src  File contents.
 * @param string $name Method name.
 * @return string Body, or '' when the method is not there.
 */
function wpcct_method_body( $src, $name ) {
	if ( ! preg_match( '/function\s+' . preg_quote( $name, '/' ) . '\s*\([^)]*\)[^{]*\{/', $src, $m, PREG_OFFSET_CAPTURE ) ) {
		return '';
	}

	$i     = $m[0][1] + strlen( $m[0][0] );
	$depth = 1;
	$start = $i;

	for ( $n = strlen( $src ); $i < $n && $depth > 0; $i++ ) {
		if ( '{' === $src[ $i ] ) {
			++$depth;
		} elseif ( '}' === $src[ $i ] ) {
			--$depth;
		}
	}

	return substr( $src, $start, $i - $start - 1 );
}
