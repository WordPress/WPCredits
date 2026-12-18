<?php
/**
 * Minimal assertion harness for the Contributor Team Matcher quiz data.
 *
 * Run with: php tests/run-tests.php
 *
 * No PHPUnit and no WordPress: get_option(), the only WordPress function the
 * quiz data code calls, is stubbed below so the suite runs from a clean
 * checkout.
 *
 * @package Find_Your_Team
 */

$GLOBALS['conttema_t_results'] = array(
	'pass'  => 0,
	'fail'  => 0,
	'fails' => array(),
);
$GLOBALS['conttema_t_options'] = array();

defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/fake-wp/' );

if ( ! function_exists( 'get_option' ) ) {
	/**
	 * Read a value from the in-memory option store.
	 *
	 * @param string $option        Option name.
	 * @param mixed  $default_value Value to return when the option is not set.
	 * @return mixed
	 */
	function get_option( $option, $default_value = false ) { // phpcs:ignore
		return array_key_exists( $option, $GLOBALS['conttema_t_options'] )
			? $GLOBALS['conttema_t_options'][ $option ]
			: $default_value;
	}
}

/**
 * Assert a condition is truthy.
 *
 * @param bool   $cond  Condition.
 * @param string $label Assertion label.
 */
function conttema_t_ok( $cond, $label ) {
	if ( $cond ) {
		++$GLOBALS['conttema_t_results']['pass'];
		return;
	}
	++$GLOBALS['conttema_t_results']['fail'];
	$GLOBALS['conttema_t_results']['fails'][] = $label;
}

/**
 * Render a value for a failure message, summarizing arrays.
 *
 * @param mixed $value Value to render.
 * @return string
 */
function conttema_t_export( $value ) {
	if ( is_array( $value ) ) {
		$all_scalar = true;
		foreach ( $value as $item ) {
			if ( ! is_scalar( $item ) && null !== $item ) {
				$all_scalar = false;
				break;
			}
		}
		if ( $all_scalar && 10 >= count( $value ) ) {
			$parts = array();
			foreach ( $value as $item ) {
				$parts[] = conttema_t_export( $item );
			}
			return '[' . implode( ', ', $parts ) . ']';
		}
		return 'array(' . count( $value ) . ' items)';
	}
	return var_export( $value, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
}

/**
 * Assert strict equality.
 *
 * @param mixed  $actual   Actual value.
 * @param mixed  $expected Expected value.
 * @param string $label    Assertion label.
 */
function conttema_t_eq( $actual, $expected, $label ) {
	$ok = $actual === $expected;
	if ( ! $ok ) {
		$label .= sprintf(
			' (expected %s, got %s)',
			conttema_t_export( $expected ),
			conttema_t_export( $actual )
		);
	}
	conttema_t_ok( $ok, $label );
}

/**
 * Clear the in-memory option store between tests.
 */
function conttema_t_reset_options() {
	$GLOBALS['conttema_t_options'] = array();
}

/**
 * Print test results and exit with a status code.
 */
function conttema_t_report() {
	$results = $GLOBALS['conttema_t_results'];
	foreach ( $results['fails'] as $failure ) {
		echo 'FAIL  ' . $failure . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI test output.
	}
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI test output.
	printf( "\n%d passed, %d failed\n", $results['pass'], $results['fail'] );
	exit( 0 === $results['fail'] ? 0 : 1 );
}
