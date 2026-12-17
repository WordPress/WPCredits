<?php
/**
 * Minimal assertion harness. Run with: php tests/run-tests.php
 *
 * No PHPUnit and no WordPress: the WordPress functions the plugin touches are
 * stubbed below so the suite runs directly from a clean checkout.
 *
 * @package CreditsProgramMentors
 */

$GLOBALS['credprme_t']       = array(
	'pass'  => 0,
	'fail'  => 0,
	'fails' => array(),
);
$GLOBALS['credprme_filters'] = array();
$GLOBALS['credprme_options'] = array();
$GLOBALS['credprme_styles']  = array();
$GLOBALS['credprme_scripts'] = array();

/**
 * Assert a condition is truthy.
 *
 * @param bool   $cond  Condition.
 * @param string $label Assertion label.
 */
function t_ok( $cond, $label ) {
	if ( $cond ) {
		++$GLOBALS['credprme_t']['pass'];
		return;
	}
	++$GLOBALS['credprme_t']['fail'];
	$GLOBALS['credprme_t']['fails'][] = $label;
}

/**
 * Assert strict equality.
 *
 * @param mixed  $actual   Actual value.
 * @param mixed  $expected Expected value.
 * @param string $label    Assertion label.
 */
function t_eq( $actual, $expected, $label ) {
	$ok = $actual === $expected;
	if ( ! $ok ) {
		$label .= sprintf( ' (expected %s, got %s)', var_export( $expected, true ), var_export( $actual, true ) );
	}
	t_ok( $ok, $label );
}

/**
 * Print test results and exit with status code.
 */
function t_report() {
	$t = $GLOBALS['credprme_t'];
	foreach ( $t['fails'] as $f ) {
		echo 'FAIL  ' . $f . "\n";
	}
	printf( "\n%d passed, %d failed\n", $t['pass'], $t['fail'] );
	exit( $t['fail'] > 0 ? 1 : 0 );
}

defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/fake-wp/' );
defined( 'HOUR_IN_SECONDS' ) || define( 'HOUR_IN_SECONDS', 3600 );
defined( 'CREDPRME_VERSION' ) || define( 'CREDPRME_VERSION', '1.7.3' );
defined( 'CREDPRME_PLUGIN_DIR' ) || define( 'CREDPRME_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
defined( 'CREDPRME_PLUGIN_URL' ) || define( 'CREDPRME_PLUGIN_URL', 'https://example.test/wp-content/plugins/credits-program-mentors/' );

if ( ! function_exists( 'add_shortcode' ) ) {
	function add_shortcode( $tag, $callback ) { // phpcs:ignore
		unset( $tag, $callback );
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( $hook_name, $callback, $priority = 10, $accepted_args = 1 ) { // phpcs:ignore
		unset( $hook_name, $callback, $priority, $accepted_args );
		return true;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook_name, $callback, $priority = 10, $accepted_args = 1 ) { // phpcs:ignore
		unset( $accepted_args );
		$GLOBALS['credprme_filters'][ $hook_name ][ $priority ][] = $callback;
		return true;
	}
}

if ( ! function_exists( 'remove_all_filters' ) ) {
	function remove_all_filters( $hook_name ) { // phpcs:ignore
		unset( $GLOBALS['credprme_filters'][ $hook_name ] );
		return true;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook_name, $value ) { // phpcs:ignore
		if ( empty( $GLOBALS['credprme_filters'][ $hook_name ] ) ) {
			return $value;
		}
		ksort( $GLOBALS['credprme_filters'][ $hook_name ] );
		$args = func_get_args();
		array_shift( $args );
		foreach ( $GLOBALS['credprme_filters'][ $hook_name ] as $callbacks ) {
			foreach ( $callbacks as $cb ) {
				$args[0] = call_user_func_array( $cb, $args );
			}
		}
		return $args[0];
	}
}

if ( ! function_exists( 'shortcode_atts' ) ) {
	function shortcode_atts( $pairs, $atts, $shortcode = '' ) { // phpcs:ignore
		unset( $shortcode );
		$atts = (array) $atts;
		$out  = array();
		foreach ( $pairs as $name => $default ) {
			$out[ $name ] = array_key_exists( $name, $atts ) ? $atts[ $name ] : $default;
		}
		return $out;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $option, $default_value = false ) { // phpcs:ignore
		return array_key_exists( $option, $GLOBALS['credprme_options'] ) ? $GLOBALS['credprme_options'][ $option ] : $default_value;
	}
}

if ( ! function_exists( 'wp_parse_args' ) ) {
	function wp_parse_args( $args, $defaults = array() ) { // phpcs:ignore
		return array_merge( $defaults, (array) $args );
	}
}

if ( ! function_exists( 'wp_style_is' ) ) {
	function wp_style_is( $handle, $list = 'enqueued' ) { // phpcs:ignore
		unset( $list );
		return isset( $GLOBALS['credprme_styles'][ $handle ] );
	}
}

if ( ! function_exists( 'wp_register_style' ) ) {
	function wp_register_style( $handle, $src, $deps = array(), $ver = false, $media = 'all' ) { // phpcs:ignore
		unset( $src, $deps, $ver, $media );
		$GLOBALS['credprme_styles'][ $handle ] = 'registered';
		return true;
	}
}

if ( ! function_exists( 'wp_enqueue_style' ) ) {
	function wp_enqueue_style( $handle ) { // phpcs:ignore
		$GLOBALS['credprme_styles'][ $handle ] = 'enqueued';
	}
}

if ( ! function_exists( 'wp_script_is' ) ) {
	function wp_script_is( $handle, $list = 'enqueued' ) { // phpcs:ignore
		unset( $list );
		return isset( $GLOBALS['credprme_scripts'][ $handle ] );
	}
}

if ( ! function_exists( 'wp_register_script' ) ) {
	function wp_register_script( $handle, $src, $deps = array(), $ver = false, $in_footer = false ) { // phpcs:ignore
		unset( $src, $deps, $ver, $in_footer );
		$GLOBALS['credprme_scripts'][ $handle ] = 'registered';
		return true;
	}
}

if ( ! function_exists( 'wp_enqueue_script' ) ) {
	function wp_enqueue_script( $handle ) { // phpcs:ignore
		$GLOBALS['credprme_scripts'][ $handle ] = 'enqueued';
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $s ) { // phpcs:ignore
		return trim( preg_replace( '/[\r\n\t]+/', ' ', strip_tags( (string) $s ) ) );
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) { // phpcs:ignore
		return false;
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data, $flags = 0, $depth = 512 ) { // phpcs:ignore
		return json_encode( $data, $flags, $depth );
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) { // phpcs:ignore
		return parse_url( $url, $component );
	}
}

if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( $key, $value = null, $url = null ) { // phpcs:ignore
		if ( is_array( $key ) ) {
			$args = $key;
			$url  = (string) $value;
		} else {
			$args = array( $key => $value );
			$url  = (string) $url;
		}
		$sep = false === strpos( $url, '?' ) ? '?' : '&';
		foreach ( $args as $k => $v ) {
			$url .= $sep . rawurlencode( (string) $k ) . '=' . rawurlencode( (string) $v );
			$sep  = '&';
		}
		return $url;
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = null ) { // phpcs:ignore
		unset( $domain );
		return $text;
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = null ) { // phpcs:ignore
		unset( $domain );
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( $text, $domain = null ) { // phpcs:ignore
		unset( $domain );
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) { // phpcs:ignore
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) { // phpcs:ignore
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) { // phpcs:ignore
		return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $capability ) { // phpcs:ignore
		unset( $capability );
		return false;
	}
}
