<?php
/**
 * Minimal assertion harness. Run with: php tests/run-tests.php
 *
 * No PHPUnit and no WordPress: the handful of WP functions the code under test
 * touches are stubbed below, which keeps this runnable from a clean checkout.
 *
 * @package Education_Programs_Map
 */

$GLOBALS['epm_t'] = array(
	'pass'  => 0,
	'fail'  => 0,
	'fails' => array(),
);

/**
 * Record the outcome of a single assertion.
 *
 * @param bool   $cond  Condition that had to hold.
 * @param string $label Description shown if it did not.
 */
function t_ok( $cond, $label ) {
	if ( $cond ) {
		++$GLOBALS['epm_t']['pass'];
		return;
	}
	++$GLOBALS['epm_t']['fail'];
	$GLOBALS['epm_t']['fails'][] = $label;
}

/**
 * Record an assertion that two values are identical.
 *
 * @param mixed  $actual   Value produced by the code under test.
 * @param mixed  $expected Value it was expected to be.
 * @param string $label    Description shown if they differ.
 */
function t_eq( $actual, $expected, $label ) {
	$ok = $actual === $expected;
	if ( ! $ok ) {
		$label .= sprintf( ' (expected %s, got %s)', var_export( $expected, true ), var_export( $actual, true ) );
	}
	t_ok( $ok, $label );
}

/**
 * Print the failures and the totals, then exit with the test result as status.
 */
function t_report() {
	$t = $GLOBALS['epm_t'];
	foreach ( $t['fails'] as $f ) {
		echo 'FAIL  ' . $f . "\n";
	}
	printf( "\n%d passed, %d failed\n", $t['pass'], $t['fail'] );
	exit( $t['fail'] > 0 ? 1 : 0 );
}

// The class guards on ABSPATH, as a WordPress file should.
defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/fake-wp/' );

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $s ) { // phpcs:ignore
		return trim( preg_replace( '/[\r\n\t]+/', ' ', strip_tags( (string) $s ) ) );
	}
}

if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $u ) { // phpcs:ignore
		return (string) $u;
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = null ) { // phpcs:ignore
		return $text;
	}
}
