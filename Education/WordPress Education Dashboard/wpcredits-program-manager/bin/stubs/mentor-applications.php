<?php
/**
 * The small WordPress the mentor application suites run in (1.122.31).
 *
 * bin/test-mentor-application.php, bin/test-mentor-application-form.php,
 * bin/test-mentor-application-queue.php and bin/test-mentor-application-feed.php share it: posts and
 * their meta, options and transients, accounts and their meta, the hooks a class adds, the cron a
 * class books, nonces, redirects and `wp_die()` as exceptions, and the site's clock. What each
 * suite needs beyond it (the mail layer, the settings, a screen) the suite stands in itself, so a
 * check can read what was sent and to whom.
 *
 * **The clock.** `$GLOBALS['now']` is the moment in UTC, and `$GLOBALS['site_offset']` how far the
 * site's clock is ahead of UTC: `wp_date()` formats on the site's clock, as core's does, and a post
 * is dated on it (`post_date`) and in UTC (`post_date_gmt`). The plugin's own code reads `time()`,
 * PHP's real clock, where it stamps an event; a check that needs an event in the past writes it
 * there itself.
 *
 * Every address is example.test's, and every name an invented one.
 *
 * Loaded with `require_once __DIR__ . '/stubs/mentor-applications.php';` from a suite's header.
 */

require_once __DIR__ . '/all-post-meta.php';

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'MONTH_IN_SECONDS', 2592000 );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__, 2 ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', 'test' );

$GLOBALS['opts']        = array();
$GLOBALS['transients']  = array();
$GLOBALS['posts']       = array();
$GLOBALS['pmeta']       = array();
$GLOBALS['users']       = array();
$GLOBALS['umeta']       = array();
$GLOBALS['hooks']       = array();
$GLOBALS['cron']        = array();
$GLOBALS['post_types']  = array();
$GLOBALS['slugs']       = array();
$GLOBALS['uid']         = 0;
$GLOBALS['manage']      = array();
$GLOBALS['next_id']     = 500;
$GLOBALS['now']         = gmmktime( 10, 0, 0, 10, 16, 2026 );
$GLOBALS['site_offset'] = 2 * HOUR_IN_SECONDS;
$GLOBALS['insert_fails'] = false;
$GLOBALS['insert_error'] = null;
$GLOBALS['next_user']    = 1000;

class WP_Error {
	public $code    = '';
	public $message = '';
	public $data    = null;
	public function __construct( $code = '', $message = '', $data = null ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	public function get_error_code() {
		return $this->code;
	}
	public function get_error_message() {
		return $this->message;
	}
	public function get_error_data() {
		return $this->data;
	}
}

class WP_Post {
	public $ID = 0, $post_type = 'post', $post_status = 'publish', $post_author = 0, $post_title = '', $post_name = '', $post_date = '', $post_date_gmt = '', $post_content = '', $post_modified_gmt = '';
}

class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $user_login = '', $user_url = '', $roles = array();
	public function __construct( $id = 0, $name = '', $email = '', array $roles = array() ) {
		// `new WP_User( $id )`, as core's revoke steps build one: the account the site keeps, its roles
		// the same list, so a role taken here is taken there.
		if ( 1 === func_num_args() && isset( $GLOBALS['users'][ (int) $id ] ) ) {
			$kept               = $GLOBALS['users'][ (int) $id ];
			$this->ID           = $kept->ID;
			$this->display_name = $kept->display_name;
			$this->user_email   = $kept->user_email;
			$this->user_login   = $kept->user_login;
			$this->user_url     = $kept->user_url;
			$this->roles        = &$kept->roles;

			return;
		}

		$this->ID           = (int) $id;
		$this->display_name = $name;
		$this->user_email   = $email;
		$this->user_login   = strtolower( preg_replace( '/[^A-Za-z]/', '', $name ) );
		$this->roles        = $roles;
	}
	public function exists() {
		return $this->ID > 0;
	}
	// The account is the object `$GLOBALS['users']` keeps, so its roles are written where they are read.
	public function add_role( $role ) {
		if ( ! in_array( $role, $this->roles, true ) ) {
			$this->roles[] = $role;
		}
	}
	public function remove_role( $role ) {
		$this->roles = array_values( array_diff( $this->roles, array( $role ) ) );
	}
	public function set_role( $role ) {
		$this->roles = array( $role );
	}
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

/** What a redirect, `wp_die()` or a refused nonce ends a request with, caught by `run()`. */
class WPCPM_Test_Stop extends Exception {}

require_once __DIR__ . '/caps.php';
require_once __DIR__ . '/cleaners.php';
require_once __DIR__ . '/specialchars.php';

/* ---- words and escaping -------------------------------------------------------------------- */

function __( $text, $domain = null ) {
	return $text;
}
function _n( $single, $plural, $number, $domain = null ) {
	return 1 === (int) $number ? $single : $plural;
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_html__( $text, $domain = null ) {
	return esc_html( $text );
}
/** WordPress's own leaves an entity it finds as it is; a suite that checks typed entities asks for that. */
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', empty( $GLOBALS['escapes_as_core'] ) );
}
function esc_attr__( $text, $domain = null ) {
	return esc_attr( $text );
}
function esc_textarea( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_url( $url ) {
	return str_replace( '&', '&#038;', (string) $url );
}
function esc_url_raw( $url, $protocols = null ) {
	return preg_match( '#^https?://[^\s<>"]+$#i', (string) $url ) ? (string) $url : '';
}
function wp_kses( $html, $allowed = array() ) {
	return strip_tags( (string) $html, '<a>' );
}
function wp_strip_all_tags( $text ) {
	return trim( strip_tags( (string) $text ) );
}
function number_format_i18n( $number, $decimals = 0 ) {
	return number_format( (float) $number, (int) $decimals );
}
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function sanitize_email( $email ) {
	return trim( (string) $email );
}
function is_email( $email ) {
	return (bool) preg_match( '/^[^@\s]+@[^@\s.]+\.[^@\s]+$/', (string) $email );
}
function sanitize_html_class( $class ) {
	return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $class );
}
function wp_unslash( $value ) {
	return is_array( $value ) ? array_map( 'wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value );
}
function wp_slash( $value ) {
	return is_array( $value ) ? array_map( 'wp_slash', $value ) : ( is_string( $value ) ? addslashes( $value ) : $value );
}
function stripslashes_deep( $value ) {
	return is_array( $value ) ? array_map( 'stripslashes_deep', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value );
}
function absint( $value ) {
	return abs( (int) $value );
}
function checked( $one, $two = true, $echo = true ) {
	return (string) $one === (string) $two ? ' checked="checked"' : '';
}
function selected( $one, $two = true, $echo = true ) {
	return (string) $one === (string) $two ? " selected='selected'" : '';
}
function remove_accents( $text, $locale = '' ) {
	return (string) $text;
}
function wp_json_encode( $data, $flags = 0 ) {
	return json_encode( $data, $flags );
}

/* ---- the clock ------------------------------------------------------------------------------ */

if ( ! function_exists( 'date_i18n' ) ) {
	function date_i18n( $format, $timestamp = false ) { return gmdate( $format, false === $timestamp ? time() : (int) $timestamp ); }
}
function wp_date( $format, $timestamp = null, $timezone = null ) {
	// A zone that changes its clocks, where a suite names one; else the same hours from UTC all year.
	if ( ! empty( $GLOBALS['site_zone'] ) ) {
		return ( new DateTimeImmutable( '@' . ( null === $timestamp ? (int) $GLOBALS['now'] : (int) $timestamp ) ) )->setTimezone( new DateTimeZone( $GLOBALS['site_zone'] ) )->format( $format );
	}

	return gmdate( $format, ( null === $timestamp ? (int) $GLOBALS['now'] : (int) $timestamp ) + (int) $GLOBALS['site_offset'] );
}
function current_time( $type, $gmt = false ) {
	return 'timestamp' === $type || 'U' === $type ? (int) $GLOBALS['now'] : gmdate( 'Y-m-d H:i:s', (int) $GLOBALS['now'] + ( $gmt ? 0 : (int) $GLOBALS['site_offset'] ) );
}
function human_time_diff( $from, $to = 0 ) {
	return '2 hours';
}

/* ---- addresses ------------------------------------------------------------------------------ */

function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' );
}
function home_url( $path = '/' ) {
	return 'https://example.test' . $path;
}
function rest_url( $path = '' ) {
	return 'https://example.test/wp-json/' . ltrim( (string) $path, '/' );
}
function wp_login_url( $redirect = '' ) {
	return 'https://example.test/wp-login.php';
}
function get_privacy_policy_url() {
	return isset( $GLOBALS['policy'] ) ? (string) $GLOBALS['policy'] : 'https://example.test/privacy/';
}
if ( ! function_exists( 'wp_parse_str' ) ) {
	function wp_parse_str( $query, &$out ) { parse_str( (string) $query, $out ); }
}
function wp_parse_url( $url, $component = -1 ) {
	return -1 === $component ? parse_url( (string) $url ) : parse_url( (string) $url, $component );
}
function wp_parse_args( $args, $defaults = array() ) {
	return array_merge( (array) $defaults, (array) $args );
}
function trailingslashit( $text ) {
	return rtrim( (string) $text, '/' ) . '/';
}
function add_query_arg( ...$args ) {
	$pairs = is_array( $args[0] ) ? $args[0] : array( $args[0] => $args[1] );
	$url   = is_array( $args[0] ) ? ( isset( $args[1] ) ? $args[1] : '' ) : ( isset( $args[2] ) ? $args[2] : '' );
	foreach ( $pairs as $key => $value ) {
		$url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . $key . '=' . rawurlencode( (string) $value );
	}
	return $url;
}

/* ---- hooks, blocks, cron -------------------------------------------------------------------- */

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][ $hook ][] = $callback;
}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][ $hook ][] = $callback;
}
function remove_filter( $hook, $callback, $priority = 10 ) {
	return true;
}
function apply_filters( $hook, $value, ...$args ) {
	// A suite stands a filter in by naming a callback for it (`$GLOBALS['filtered']`), as the
	// sponsor suite does; with none the value is unfiltered.
	return isset( $GLOBALS['filtered'][ $hook ] ) ? call_user_func( $GLOBALS['filtered'][ $hook ], $value, ...$args ) : $value;
}
function do_action( $hook, ...$args ) {}
function add_shortcode( $tag, $callback ) {
	$GLOBALS['hooks'][ 'shortcode:' . $tag ][] = $callback;
}
function register_post_type( $type, $args = array() ) {
	$GLOBALS['post_types'][ $type ] = $args;
	return (object) $args;
}
function register_block_type( $dir, $args = array() ) {
	$GLOBALS['hooks'][ 'block:' . basename( (string) $dir ) ][] = $args;
	return true;
}
function wp_next_scheduled( $hook ) {
	return isset( $GLOBALS['cron'][ $hook ] ) ? $GLOBALS['cron'][ $hook ]['at'] : false;
}
function wp_schedule_event( $time, $recurrence, $hook, $args = array() ) {
	$GLOBALS['cron'][ $hook ] = array(
		'at'    => (int) $time,
		'every' => $recurrence,
	);
	return true;
}
function wp_clear_scheduled_hook( $hook ) {
	unset( $GLOBALS['cron'][ $hook ] );
	return 1;
}

/* ---- nonces, redirects, the end of a request ------------------------------------------------ */

function wp_create_nonce( $action = -1 ) {
	return 'nonce-' . $action;
}
function wp_verify_nonce( $nonce, $action = -1 ) {
	return 'nonce-' . $action === (string) $nonce ? 1 : false;
}
function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $echo = true ) {
	$field = '<input type="hidden" name="' . $name . '" value="' . wp_create_nonce( $action ) . '" />';
	if ( $echo ) {
		echo $field; // phpcs:ignore -- a stand-in.
	}
	return $field;
}
function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) {
	$nonce = isset( $_REQUEST[ $query_arg ] ) ? (string) $_REQUEST[ $query_arg ] : '';
	if ( ! wp_verify_nonce( $nonce, $action ) ) {
		throw new WPCPM_Test_Stop( 'nonce refused: ' . $action );
	}
	return 1;
}
function wp_safe_redirect( $location, $status = 302 ) {
	throw new WPCPM_Test_Stop( 'redirect: ' . $location );
}
function wp_die( $message = '', $title = '', $args = array() ) {
	$GLOBALS['died_with'] = is_int( $title ) ? $title : (int) ( $args['response'] ?? 500 );
	throw new WPCPM_Test_Stop( 'wp_die: ' . ( is_scalar( $message ) ? $message : '' ) );
}
function nocache_headers() {
	$GLOBALS['nocache'] = isset( $GLOBALS['nocache'] ) ? $GLOBALS['nocache'] + 1 : 1;
}
function wp_hash( $data, $scheme = 'auth' ) {
	return md5( 'test-salt|' . (string) $data );
}
function wp_generate_password( $length = 12, $special = true, $extra = false ) {
	$GLOBALS['password'] = isset( $GLOBALS['password'] ) ? $GLOBALS['password'] + 1 : 1;
	return substr( str_repeat( 'AbCdEf0123456789', 4 ), 0, (int) $length - 4 ) . sprintf( '%04d', $GLOBALS['password'] );
}

/**
 * Run one request step and say how it ended: its output, and the redirect or the stop it ended with.
 *
 * @param callable $step The step.
 * @return array{html: string, stop: string}
 */
function run( callable $step ) {
	ob_start();
	$stop = '';
	try {
		call_user_func( $step );
	} catch ( WPCPM_Test_Stop $e ) {
		$stop = $e->getMessage();
	}
	return array(
		'html' => (string) ob_get_clean(),
		'stop' => $stop,
	);
}

/* ---- options and transients ----------------------------------------------------------------- */

function get_option( $key, $default = false ) {
	// A suite may count the reads of an option by setting `$GLOBALS['option_reads']` to an array.
	if ( isset( $GLOBALS['option_reads'] ) && is_array( $GLOBALS['option_reads'] ) ) {
		$GLOBALS['option_reads'][ $key ] = ( isset( $GLOBALS['option_reads'][ $key ] ) ? $GLOBALS['option_reads'][ $key ] : 0 ) + 1;
	}

	// With `$GLOBALS['request_copies']` on, the request keeps a copy of each option it read, as WordPress keeps one:
	// an option once read, present or absent, is answered from the copy until this request writes it, so what another
	// request writes straight into the table (`$GLOBALS['opts']`) meanwhile is not seen here.
	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		if ( ! isset( $GLOBALS['copies'] ) || ! array_key_exists( $key, $GLOBALS['copies'] ) ) {
			$GLOBALS['copies'][ $key ] = array_key_exists( $key, $GLOBALS['opts'] ) ? array( $GLOBALS['opts'][ $key ] ) : array();
		}

		return $GLOBALS['copies'][ $key ] ? $GLOBALS['copies'][ $key ][0] : $default;
	}

	return array_key_exists( $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $key ] : $default;
}
function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['option_autoload'][ $key ] = $autoload;
	// A write the database refuses, as a check plants it for one option.
	if ( ! empty( $GLOBALS['refuse_option'][ $key ] ) ) {
		return false;
	}

	unset( $GLOBALS['copies'][ $key ] );
	$GLOBALS['opts'][ $key ] = $value;

	// What another request does the moment after this write, as a check plants it: fired once, and
	// forgotten (1.123.58).
	if ( isset( $GLOBALS['after_write'][ $key ] ) && is_callable( $GLOBALS['after_write'][ $key ] ) ) {
		$then = $GLOBALS['after_write'][ $key ];
		unset( $GLOBALS['after_write'][ $key ] );
		$then();
	}

	return true;
}
function add_option( $key, $value, $deprecated = '', $autoload = null ) {
	if ( array_key_exists( $key, $GLOBALS['opts'] ) ) {
		return false;
	}
	unset( $GLOBALS['copies'][ $key ] );
	$GLOBALS['opts'][ $key ] = $value;
	return true;
}
function delete_option( $key ) {
	unset( $GLOBALS['copies'][ $key ], $GLOBALS['opts'][ $key ] );
	return true;
}
/**
 * `wp_cache_delete()`: this request's copy of a row dropped, so the next read comes from the table.
 * The stand-in keeps no copy, so each call is only kept (`$GLOBALS['cache_deleted']`), and among the
 * lock's statements when a check records them (`$GLOBALS['events']`, when it is an array), so a check
 * can read that a read under a lock was made fresh (1.122.33).
 *
 * @param int|string $key   The row.
 * @param string     $group The cache group.
 * @return bool
 */
function wp_cache_delete( $key, $group = '' ) {
	$GLOBALS['cache_deleted'][] = array( $key, $group );
	if ( isset( $GLOBALS['events'] ) && is_array( $GLOBALS['events'] ) ) {
		$GLOBALS['events'][] = 'drop ' . $group . ' ' . $key;
	}
	// Where a suite keeps what another request wrote apart from this request's copy, the copy is renewed here alone.
	if ( isset( $GLOBALS['copy_dropped'] ) ) {
		call_user_func( $GLOBALS['copy_dropped'], $key, $group );
	}
	return true;
}

// The queue's lock forgets core's mark that the queue option is missing (1.123.58). This file keeps
// no cache, so it holds no mark and keeps none; bin/test-mail.php models the mark.
if ( ! function_exists( 'wp_cache_get' ) ) {
	function wp_cache_get( $key, $group = '' ) {
		return 'alloptions' === $key && isset( $GLOBALS['loaded_options'] ) ? $GLOBALS['loaded_options'] : false;
	}
}
if ( ! function_exists( 'wp_cache_set' ) ) {
	function wp_cache_set( $key, $value, $group = '' ) {
		return true;
	}
}
function wp_using_ext_object_cache() {
	return false;
}
function get_transient( $key ) {
	return array_key_exists( $key, $GLOBALS['transients'] ) ? $GLOBALS['transients'][ $key ] : false;
}
function set_transient( $key, $value, $expiration = 0 ) {
	$GLOBALS['transients'][ $key ] = $value;
	return true;
}
function delete_transient( $key ) {
	unset( $GLOBALS['transients'][ $key ] );
	return true;
}

/* ---- posts and their meta ------------------------------------------------------------------- */

function wp_insert_post( $args, $wp_error = false ) {
	if ( $GLOBALS['insert_fails'] ) {
		return $wp_error ? new WP_Error( 'wpcpm_test_insert', 'refused' ) : 0;
	}
	$post                = new WP_Post();
	$post->ID            = $GLOBALS['next_id']++;
	$post->post_type     = isset( $args['post_type'] ) ? $args['post_type'] : 'post';
	$post->post_status   = isset( $args['post_status'] ) ? $args['post_status'] : 'publish';
	$post->post_author   = isset( $args['post_author'] ) ? (int) $args['post_author'] : 0;
	// Unslashed, as core's insert unslashes what it is handed, and a bare "&" written as kses writes it.
	$post->post_title    = str_replace( '&', '&amp;', stripslashes( isset( $args['post_title'] ) ? (string) $args['post_title'] : '' ) );
	$post->post_name     = isset( $args['post_name'] ) ? (string) $args['post_name'] : '';
	$post->post_content  = isset( $args['post_content'] ) ? (string) $args['post_content'] : '';
	$post->post_date     = gmdate( 'Y-m-d H:i:s', (int) $GLOBALS['now'] + (int) $GLOBALS['site_offset'] );
	$post->post_date_gmt = gmdate( 'Y-m-d H:i:s', (int) $GLOBALS['now'] );
	$GLOBALS['posts'][ $post->ID ] = $post;
	if ( '' !== $post->post_name ) {
		$GLOBALS['slugs'][ $post->ID ] = $post->post_name;
	}
	return $post->ID;
}
function get_post( $id ) {
	return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null;
}
function get_post_status( $id ) {
	$post = get_post( $id );
	return $post ? $post->post_status : false;
}
function get_post_time( $format = 'U', $gmt = false, $post = null ) {
	if ( ! $post instanceof WP_Post ) {
		return false;
	}
	$time = (int) strtotime( $post->post_date_gmt . ' UTC' );
	return 'U' === $format ? ( $gmt ? $time : $time + (int) $GLOBALS['site_offset'] ) : gmdate( $format, $gmt ? $time : $time + (int) $GLOBALS['site_offset'] );
}
function get_permalink( $id ) {
	// Core takes a post as well as an ID: the Administrator guide's help link asks it for the page it found.
	$id = is_object( $id ) ? $id->ID : $id;

	return 'https://example.test/' . ( isset( $GLOBALS['slugs'][ (int) $id ] ) ? $GLOBALS['slugs'][ (int) $id ] . '/' : '?p=' . (int) $id );
}
function get_page_by_path( $path ) {
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( 'page' === $post->post_type && 'trash' !== $post->post_status && isset( $GLOBALS['slugs'][ $post->ID ] ) && $path === $GLOBALS['slugs'][ $post->ID ] ) {
			return $post;
		}
	}
	return null;
}
function is_page( $id = 0 ) {
	return isset( $GLOBALS['on_page'] ) && (int) $id === (int) $GLOBALS['on_page'];
}
function wp_delete_post( $id, $force = false ) {
	if ( ! isset( $GLOBALS['posts'][ (int) $id ] ) ) {
		return false;
	}
	$pre = apply_filters( 'pre_delete_post', null, $GLOBALS['posts'][ (int) $id ], $force );
	if ( null !== $pre ) {
		return $pre;
	}
	// A deletion WordPress refuses (a `pre_delete_post` filter, say), as a check plants it.
	if ( isset( $GLOBALS['undeletable'] ) && in_array( (int) $id, (array) $GLOBALS['undeletable'], true ) ) {
		return false;
	}
	$post = $GLOBALS['posts'][ (int) $id ];
	unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ] );
	return $post;
}
function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	$rows  = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();
	$value = $single ? ( $rows ? $rows[0] : '' ) : $rows;
	if ( $single && isset( $GLOBALS['meta_snapshot'] ) && is_callable( $GLOBALS['meta_snapshot'] ) ) {
		call_user_func( $GLOBALS['meta_snapshot'], (int) $id, (string) $key, $value );
	}
	return $value;
}
// As core's: what is written is unslashed first, at any depth.
function add_post_meta( $id, $key, $value, $unique = false ) {
	$GLOBALS['pmeta'][ (int) $id ][ $key ][] = stripslashes_deep( $value );
	return true;
}
// While `$GLOBALS['write_log']` is an array, each key written is appended to it, with the user meta
// `update_user_meta()` writes, so a check can read the order of the writes; and while
// `$GLOBALS['throw_on_write']` names a key, a write of that key throws, as a request that fails part
// way does, so a check can read what is let go after it (1.122.33).
function update_post_meta( $id, $key, $value ) {
	if ( isset( $GLOBALS['throw_on_write'] ) && $key === $GLOBALS['throw_on_write'] ) {
		throw new RuntimeException( 'write refused: ' . $key );
	}
	if ( isset( $GLOBALS['write_log'] ) && is_array( $GLOBALS['write_log'] ) ) {
		$GLOBALS['write_log'][] = $key;
	}
	// A write WordPress refuses, as a check plants it: nothing is written and the answer is false.
	if ( isset( $GLOBALS['write_refused'] ) && in_array( $key, (array) $GLOBALS['write_refused'], true ) ) {
		return false;
	}
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( stripslashes_deep( $value ) );
	return true;
}
function delete_post_meta( $id, $key, $value = '' ) {
	// As core's: given a value, the rows that hold it, unslashed first; given none, every row of the key.
	if ( '' !== $value && null !== $value && false !== $value ) {
		$value = stripslashes_deep( $value );
		$rows  = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();
		$left  = array_values( array_filter( $rows, static function ( $row ) use ( $value ) { return serialize( $row ) !== serialize( $value ); } ) );
		if ( count( $left ) === count( $rows ) ) { return false; }
		$GLOBALS['pmeta'][ (int) $id ][ $key ] = $left;
		return true;
	}
	unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	return true;
}

/** A modeled UTC date bound, as a string or six date parts; false for an unsupported value. */
function wpcpm_test_date_bound( $value ) {
	if ( is_string( $value ) ) {
		return strtotime( $value . ' UTC' );
	}
	$parts = array( 'year', 'month', 'day', 'hour', 'minute', 'second' );
	if ( ! is_array( $value ) || array_diff( $parts, array_keys( $value ) ) || array_diff( array_keys( $value ), $parts ) ) {
		return false;
	}
	foreach ( $parts as $part ) {
		if ( ! is_int( $value[ $part ] ) ) {
			return false;
		}
	}
	if ( ! checkdate( $value['month'], $value['day'], $value['year'] ) || $value['hour'] < 0 || $value['hour'] > 23 || $value['minute'] < 0 || $value['minute'] > 59 || $value['second'] < 0 || $value['second'] > 59 ) {
		return false;
	}
	return gmmktime( $value['hour'], $value['minute'], $value['second'], $value['month'], $value['day'], $value['year'] );
}

/**
 * `get_posts()` as the mentor application classes ask it: one type, a status, a state's IN clause
 * (and a `LIKE` or `NOT LIKE` clause, read as core reads one: the value as the table holds it, a
 * list serialized, holding the text anywhere and in any case, on a post that has the key at all,
 * since core joins on it), the order asked for, a ceiling, IDs or posts. The order is `orderby`
 * (`date`, which is `post_date` on the site's clock, `ID`, or `meta_value_num`, which reads the
 * number in the post meta `meta_key` names; an array names the direction of each field) with
 * `order` (ASC or DESC) for a string, and core's own default when none is given: the newest
 * first. A `meta_key` is an inner join, as core's is: a post without that key is not found at all;
 * a `meta_value` beside it is the value, or the values, the key must hold. `author__in` names accounts.
 * A tie falls to the ID, in the direction of the first field. Anything else it is asked, and an
 * IN clause with an empty list (what core answers to that depends on the version), is recorded in
 * `$GLOBALS['unmodeled']`, which a suite checks is empty at its end.
 *
 * @param array $args The query.
 * @return array
 */
function get_posts( $args = array() ) {
	// While `$GLOBALS['posts_asked']` is an array, each query is appended to it, so a check can read
	// what was asked for (1.123.64).
	if ( isset( $GLOBALS['posts_asked'] ) && is_array( $GLOBALS['posts_asked'] ) ) {
		$GLOBALS['posts_asked'][] = (array) $args;
	}
	$known = array( 'post_type', 'post_status', 'numberposts', 'posts_per_page', 'offset', 'orderby', 'order', 'fields', 'meta_query', 'meta_key', 'meta_value', 'meta_compare', 'author__in', 'date_query', 'suppress_filters', 'no_found_rows' );
	foreach ( array_keys( (array) $args ) as $key ) {
		if ( ! in_array( $key, $known, true ) ) {
			$GLOBALS['unmodeled'][] = 'get_posts: ' . $key;
		}
	}
	$date_clauses = isset( $args['date_query'] ) ? (array) $args['date_query'] : array();
	foreach ( $date_clauses as $date_key => $date_clause ) {
		if ( 'relation' === $date_key ) {
			if ( 'AND' !== strtoupper( (string) $date_clause ) ) {
				$GLOBALS['unmodeled'][] = 'get_posts: date_query relation ' . (string) $date_clause;
			}
			continue;
		}
		if ( ! is_array( $date_clause ) ) {
			$GLOBALS['unmodeled'][] = 'get_posts: date_query clause';
			continue;
		}
		foreach ( array_keys( $date_clause ) as $clause_key ) {
			if ( ! in_array( $clause_key, array( 'column', 'after', 'before', 'inclusive' ), true ) ) {
				$GLOBALS['unmodeled'][] = 'get_posts: date_query ' . $clause_key;
			}
		}
		if ( 'post_date_gmt' !== ( isset( $date_clause['column'] ) ? (string) $date_clause['column'] : '' ) ) {
			$GLOBALS['unmodeled'][] = 'get_posts: date_query column ' . ( isset( $date_clause['column'] ) ? (string) $date_clause['column'] : '' );
		}
		foreach ( array( 'after', 'before' ) as $bound ) {
			if ( isset( $date_clause[ $bound ] ) && false === wpcpm_test_date_bound( $date_clause[ $bound ] ) ) {
				$GLOBALS['unmodeled'][] = 'get_posts: date_query ' . $bound;
			}
		}
	}
	$meta_key = isset( $args['meta_key'] ) ? (string) $args['meta_key'] : '';
	$clauses  = isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array();
	foreach ( $clauses as $clause ) {
		if ( is_array( $clause ) && isset( $clause['key'], $clause['compare'] ) && 'IN' === $clause['compare'] && array() === ( isset( $clause['value'] ) ? (array) $clause['value'] : array() ) ) {
			$GLOBALS['unmodeled'][] = 'get_posts: a meta_query IN clause with an empty list, on ' . $clause['key'];
			return array();
		}
	}
	// The order, as pairs of a field and a direction (1 up, -1 down).
	$orderby = empty( $args['orderby'] ) ? 'date' : $args['orderby'];
	$way     = isset( $args['order'] ) && 'ASC' === strtoupper( (string) $args['order'] ) ? 1 : -1;
	$asked   = array();
	if ( is_array( $orderby ) ) {
		foreach ( $orderby as $field => $order ) {
			$asked[] = array( (string) $field, 'ASC' === strtoupper( (string) $order ) ? 1 : -1 );
		}
	} else {
		foreach ( explode( ' ', (string) $orderby ) as $field ) {
			$asked[] = array( $field, $way );
		}
	}
	$sort = array();
	foreach ( $asked as $pair ) {
		if ( in_array( $pair[0], array( 'date', 'post_date' ), true ) ) {
			$sort[] = array( 'post_date', $pair[1] );
		} elseif ( 'ID' === $pair[0] ) {
			$sort[] = array( 'ID', $pair[1] );
		} elseif ( 'meta_value_num' === $pair[0] && '' !== $meta_key ) {
			$sort[] = array( 'meta_value_num', $pair[1] );
		} else {
			$GLOBALS['unmodeled'][] = 'get_posts: orderby ' . $pair[0];
		}
	}
	if ( ! $sort ) {
		$sort[] = array( 'post_date', $way );
	}
	$sort[] = array( 'ID', $sort[0][1] );
	$out    = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) {
			continue;
		}
		if ( isset( $args['post_status'] ) && 'any' !== $args['post_status'] && ! in_array( $post->post_status, (array) $args['post_status'], true ) ) {
			continue;
		}
		if ( isset( $args['author__in'] ) && ! in_array( (int) $post->post_author, array_map( 'intval', (array) $args['author__in'] ), true ) ) {
			continue;
		}
		if ( '' !== $meta_key && ! isset( $GLOBALS['pmeta'][ (int) $post->ID ][ $meta_key ] ) ) {
			continue;
		}
		// The database compares a meta value without regard to letter case.
		if ( '' !== $meta_key && isset( $args['meta_value'] ) && ! in_array( strtolower( (string) get_post_meta( $post->ID, $meta_key, true ) ), array_map( 'strtolower', array_map( 'strval', (array) $args['meta_value'] ) ), true ) ) {
			continue;
		}
		foreach ( $date_clauses as $date_clause ) {
			if ( ! is_array( $date_clause ) ) {
				continue;
			}
			$column    = $date_clause['column'] ?? 'post_date';
			$post_date = isset( $post->$column ) ? (string) $post->$column : '';
			$post_ts   = '' !== $post_date ? strtotime( $post_date . ' UTC' ) : false;
			if ( false === $post_ts ) {
				continue 2;
			}
			$inclusive = ! empty( $date_clause['inclusive'] );
			if ( isset( $date_clause['after'] ) ) {
				$after_ts = wpcpm_test_date_bound( $date_clause['after'] );
				if ( false === $after_ts || ( $inclusive ? $post_ts < $after_ts : $post_ts <= $after_ts ) ) {
					continue 2;
				}
			}
			if ( isset( $date_clause['before'] ) ) {
				$before_ts = wpcpm_test_date_bound( $date_clause['before'] );
				if ( false === $before_ts || ( $inclusive ? $post_ts > $before_ts : $post_ts >= $before_ts ) ) {
					continue 2;
				}
			}
		}
		foreach ( $clauses as $clause ) {
			// A group of clauses joined by OR, as core reads one: the post meets it when it meets any of them. A
			// clause of a group is a key that is not there (`NOT EXISTS`), or one holding the value (`=`).
			if ( is_array( $clause ) && ! isset( $clause['key'] ) && isset( $clause['relation'] ) ) {
				if ( 'OR' !== strtoupper( (string) $clause['relation'] ) ) {
					$GLOBALS['unmodeled'][] = 'get_posts: a meta_query group with the relation ' . (string) $clause['relation'];
				}
				$met = false;
				foreach ( $clause as $name => $inner ) {
					if ( 'relation' === $name ) {
						continue;
					}
					$inner_compare = is_array( $inner ) && isset( $inner['compare'] ) ? $inner['compare'] : '=';
					if ( ! is_array( $inner ) || ! isset( $inner['key'] ) || ! in_array( $inner_compare, array( 'NOT EXISTS', '=' ), true ) ) {
						$GLOBALS['unmodeled'][] = 'get_posts: a meta_query group holding a clause that is no NOT EXISTS or =';
						continue;
					}
					$there = isset( $GLOBALS['pmeta'][ (int) $post->ID ][ $inner['key'] ] );
					if ( 'NOT EXISTS' === $inner_compare ? ! $there : ( $there && get_post_meta( $post->ID, $inner['key'], true ) === $inner['value'] ) ) {
						$met = true;
					}
				}
				if ( ! $met ) {
					continue 2;
				}
				continue;
			}
			if ( ! is_array( $clause ) || ! isset( $clause['key'] ) ) {
				continue;
			}
			$have    = get_post_meta( $post->ID, $clause['key'], true );
			$compare = isset( $clause['compare'] ) ? $clause['compare'] : '=';
			if ( 'LIKE' === $compare || 'NOT LIKE' === $compare ) {
				$stored = is_array( $have ) || is_object( $have ) ? serialize( $have ) : (string) $have;
				$found  = false !== stripos( $stored, (string) $clause['value'] );
				if ( ! isset( $GLOBALS['pmeta'][ (int) $post->ID ][ $clause['key'] ] ) || ( 'LIKE' === $compare ) !== $found ) {
					continue 2;
				}
				continue;
			}
			if ( 'IN' === $compare ? ! in_array( $have, (array) $clause['value'], true ) : $have !== $clause['value'] ) {
				continue 2;
			}
		}
		$out[] = $post;
	}
	usort(
		$out,
		function ( $a, $b ) use ( $sort, $meta_key ) {
			foreach ( $sort as $by ) {
				if ( 'ID' === $by[0] ) {
					$compared = $a->ID - $b->ID;
				} elseif ( 'meta_value_num' === $by[0] ) {
					$compared = (float) get_post_meta( $a->ID, $meta_key, true ) <=> (float) get_post_meta( $b->ID, $meta_key, true );
				} else {
					$compared = strcmp( $a->post_date, $b->post_date );
				}
				if ( 0 !== $compared ) {
					return $by[1] * ( $compared < 0 ? -1 : 1 );
				}
			}
			return 0;
		}
	);
	$limit = isset( $args['numberposts'] ) ? (int) $args['numberposts'] : ( isset( $args['posts_per_page'] ) ? (int) $args['posts_per_page'] : 5 );
	// The rows skipped before the first one answered; WordPress reads it only with a limit, as here.
	if ( $limit > 0 ) {
		$out = array_slice( $out, isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0, $limit );
	}
	if ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) {
		return array_map(
			function ( $post ) {
				return $post->ID;
			},
			$out
		);
	}
	return apply_filters( 'get_posts_result', $out, $args );
}

/* ---- accounts ------------------------------------------------------------------------------- */

/**
 * Add an account to the site.
 *
 * @param int    $id    Its ID.
 * @param string $name  Its name.
 * @param string $email Its address.
 * @param array  $roles Its roles.
 * @param array  $meta  Its meta.
 * @return WP_User
 */
function an_account( $id, $name, $email, array $roles = array(), array $meta = array() ) {
	$GLOBALS['users'][ (int) $id ] = new WP_User( $id, $name, $email, $roles );
	foreach ( $meta as $key => $value ) {
		$GLOBALS['umeta'][ (int) $id ][ $key ] = $value;
	}
	return $GLOBALS['users'][ (int) $id ];
}
function get_userdata( $id ) {
	return isset( $GLOBALS['users'][ (int) $id ] ) ? $GLOBALS['users'][ (int) $id ] : false;
}
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( ( 'email' === $field && strtolower( $user->user_email ) === strtolower( (string) $value ) ) || ( 'id' === $field && $user->ID === (int) $value ) || ( 'login' === $field && $user->user_login === (string) $value ) ) {
			return $user;
		}
	}
	return false;
}
function get_current_user_id() {
	return (int) $GLOBALS['uid'];
}
function wp_get_current_user() {
	return isset( $GLOBALS['users'][ (int) $GLOBALS['uid'] ] ) ? $GLOBALS['users'][ (int) $GLOBALS['uid'] ] : new WP_User();
}
function get_user_meta( $id, $key = '', $single = false ) {
	$value = isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ) ? $GLOBALS['umeta'][ (int) $id ][ $key ] : '';
	return $single ? $value : ( '' === $value ? array() : array( $value ) );
}
function update_user_meta( $id, $key, $value ) {
	if ( isset( $GLOBALS['throw_on_write'] ) && $key === $GLOBALS['throw_on_write'] ) {
		throw new RuntimeException( 'write refused: ' . $key );
	}
	if ( isset( $GLOBALS['write_log'] ) && is_array( $GLOBALS['write_log'] ) ) {
		$GLOBALS['write_log'][] = $key;
	}
	$GLOBALS['umeta'][ (int) $id ][ $key ] = $value;
	return true;
}
function delete_user_meta( $id, $key, $value = '' ) {
	unset( $GLOBALS['umeta'][ (int) $id ][ $key ] );
	return true;
}
// Whether an account's key is there at all, whatever it holds, as core's `metadata_exists()` answers:
// the mail layer reads a held invitation by it. Asked of anything but an account, it is recorded in
// `$GLOBALS['unmodeled']`.
function metadata_exists( $type, $id, $key ) {
	if ( 'user' !== $type ) {
		$GLOBALS['unmodeled'][] = 'metadata_exists ' . $type;
		return false;
	}
	return isset( $GLOBALS['umeta'][ (int) $id ] ) && array_key_exists( $key, $GLOBALS['umeta'][ (int) $id ] );
}

/**
 * `get_users()` as the duplicate check and the account step ask it: the accounts holding a role, or
 * a meta key (and, with `meta_value`, that value exactly), or a `meta_query` of `EXISTS` clauses
 * (the key is there, whatever it holds), or either (`relation` OR across a role and a meta key is
 * asked as two calls by the plugin), with `fields` all or ID. A clause of any other kind is
 * recorded in `$GLOBALS['unmodeled']`, which a suite checks is empty at its end.
 *
 * @param array $args The query.
 * @return array
 */
function get_users( $args = array() ) {
	$out = array();
	foreach ( $GLOBALS['users'] as $user ) {
		if ( isset( $args['role__in'] ) && ! array_intersect( (array) $args['role__in'], $user->roles ) ) {
			continue;
		}
		if ( isset( $args['meta_key'] ) && '' === (string) get_user_meta( $user->ID, $args['meta_key'], true ) ) {
			continue;
		}
		if ( isset( $args['meta_key'], $args['meta_value'] ) && (string) $args['meta_value'] !== (string) get_user_meta( $user->ID, $args['meta_key'], true ) ) {
			continue;
		}
		foreach ( isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array() as $clause ) {
			if ( ! is_array( $clause ) || ! isset( $clause['key'], $clause['compare'] ) || 'EXISTS' !== $clause['compare'] ) {
				$GLOBALS['unmodeled'][] = 'get_users: a meta_query clause that is not an EXISTS';
				continue;
			}
			if ( ! isset( $GLOBALS['umeta'][ $user->ID ] ) || ! array_key_exists( $clause['key'], $GLOBALS['umeta'][ $user->ID ] ) ) {
				continue 2;
			}
		}
		if ( isset( $args['capability'] ) && ! user_can( $user, $args['capability'] ) ) {
			continue;
		}
		$out[] = $user;
	}
	if ( isset( $args['fields'] ) && 'ID' === $args['fields'] ) {
		return array_map(
			function ( $user ) {
				return (string) $user->ID;
			},
			$out
		);
	}
	return $out;
}

/**
 * `wp_insert_user()` as core answers it for a new account: what it is handed is slashed, so it is
 * unslashed here; a login or an address another account holds is refused with core's own words, and
 * so is whatever `$GLOBALS['insert_error']` holds, for a check that needs WordPress to say no. The
 * account answers with its ID, and holds the one role it was given.
 *
 * @param array $userdata The account, slashed.
 * @return int|WP_Error
 */
function wp_insert_user( $userdata ) {
	$data = wp_unslash( (array) $userdata );
	if ( $GLOBALS['insert_error'] instanceof WP_Error ) {
		return $GLOBALS['insert_error'];
	}
	$login = isset( $data['user_login'] ) ? (string) $data['user_login'] : '';
	$email = isset( $data['user_email'] ) ? (string) $data['user_email'] : '';
	if ( '' === $login ) {
		return new WP_Error( 'empty_user_login', 'Cannot create a user with an empty login name.' );
	}
	if ( get_user_by( 'login', $login ) ) {
		return new WP_Error( 'existing_user_login', 'Sorry, that username already exists!' );
	}
	if ( '' !== $email && get_user_by( 'email', $email ) ) {
		return new WP_Error( 'existing_user_email', 'Sorry, that email address is already used!' );
	}
	$id               = $GLOBALS['next_user']++;
	$user             = new WP_User( $id, isset( $data['display_name'] ) ? (string) $data['display_name'] : '', $email, empty( $data['role'] ) ? array() : array( (string) $data['role'] ) );
	$user->user_login = $login;
	$user->user_url   = isset( $data['user_url'] ) ? (string) $data['user_url'] : '';

	$GLOBALS['users'][ $id ] = $user;

	return $id;
}

/**
 * `wp_update_user()` as far as the account step reaches it: the address, the display name and the
 * website of an account that exists, from slashed data.
 *
 * @param array $userdata The changes, with the account's ID, slashed.
 * @return int|WP_Error
 */
function wp_update_user( $userdata ) {
	$data = wp_unslash( (array) $userdata );
	$user = get_userdata( isset( $data['ID'] ) ? (int) $data['ID'] : 0 );
	if ( ! $user ) {
		return new WP_Error( 'invalid_user_id', 'Invalid user ID.' );
	}
	foreach ( array( 'user_url', 'user_email', 'display_name' ) as $field ) {
		if ( isset( $data[ $field ] ) ) {
			$user->$field = (string) $data[ $field ];
		}
	}
	return $user->ID;
}
