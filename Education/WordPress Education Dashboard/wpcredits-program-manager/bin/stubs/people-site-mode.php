<?php
/**
 * Site mode: registered screens, handlers, scheduled jobs and commands with a recording transport.
 * Only the Institutions copy may send its table's writes.
 *
 * Run: php bin/test-people-site-mode.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

// Keep the shared WordPress model; let the real loader define the plugin constants.
$stub = file_get_contents( __DIR__ . '/mentor-applications.php' );
$stub = preg_replace( "/^define\( 'WPCPM_[^\n]+\n/m", '', $stub );
$stub = str_replace( '__DIR__', var_export( __DIR__, true ), $stub );
// The site readers query several post statuses and the post author.
$stub = str_replace( "$" . "post->post_status !== $" . "args['post_status']", "! in_array( $" . "post->post_status, (array) $" . "args['post_status'], true )", $stub );
$stub = str_replace( 'function get_permalink( $id )', 'function get_permalink( $id = 0 )', $stub );
$stub = str_replace( array( 'function apply_filters(', 'function do_action(', 'function check_admin_referer(' ), array( 'function site_shared_apply_filters(', 'function site_shared_do_action(', 'function site_shared_check_admin_referer(' ), $stub );
eval( '?>' . $stub );
unset( $stub );
require_once __DIR__ . '/options-lock-wpdb.php';
require_once __DIR__ . '/class-wp-list-table.php';
require_once __DIR__ . '/wp-cli-utils.php';

define( 'OBJECT', 'OBJECT' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'ARRAY_N', 'ARRAY_N' );

// Custom tables are empty; options and posts use the shared in-memory WordPress model.
class WPCPM_Site_Wpdb extends WPCPM_Test_Options_Wpdb {
	public $posts = 'wp_posts', $postmeta = 'wp_postmeta', $users = 'wp_users', $usermeta = 'wp_usermeta';
	public function get_results( $sql, $output = OBJECT ) { return array(); }
	public function get_col( $sql, $column = 0 ) { return array(); }
	public function get_row( $sql, $output = OBJECT ) { return null; }
	public function esc_like( $text ) { return addcslashes( $text, '_%\\' ); }
	public function delete( $table, $where, $format = null ) { return 0; }
}
$GLOBALS['wpdb'] = new WPCPM_Site_Wpdb();

function submit_button( $text = '', $type = 'primary', $name = 'submit', $wrap = true, $attrs = array() ) {
	echo '<button type="submit" name="' . esc_attr( $name ) . '">' . esc_html( $text ) . '</button>';
}
function is_user_logged_in() { return get_current_user_id() > 0; }
function _n_noop( $single, $plural, $domain = null ) { return array( 'singular' => $single, 'plural' => $plural ); }
function translate_nooped_plural( $text, $number, $domain = null ) { return 1 === (int) $number ? $text['singular'] : $text['plural']; }
function get_user_option( $key, $id = 0 ) { return get_user_meta( $id ?: get_current_user_id(), $key, true ); }
function get_role( $role ) { return null; }
function add_role( $role, $label, $caps = array() ) { return null; }
function get_post_stati( $args = array(), $output = 'names' ) { return array( 'publish', 'private', 'draft', 'pending', 'trash', 'wpcpm_removed' ); }
function get_post_status_object( $status ) { return (object) array( 'label' => $status, 'exclude_from_search' => false ); }
function wp_editor( $content, $id, $settings = array() ) { echo '<textarea id="' . esc_attr( $id ) . '">' . esc_textarea( $content ) . '</textarea>'; }
function is_plugin_active( $plugin ) { return false; }
function get_plugins() { return array(); }
function check_ajax_referer( $action = -1, $arg = false, $stop = true ) { return check_admin_referer( $action, $arg ?: '_ajax_nonce' ); }
function wp_send_json_success( $data = null ) { throw new WPCPM_Test_Stop( 'json success' ); }
function wp_send_json_error( $data = null ) { throw new WPCPM_Test_Stop( 'json error' ); }
function wp_remote_retrieve_body( $response ) { return $response['body'] ?? ''; }
function wp_remote_retrieve_response_code( $response ) { return $response['response']['code'] ?? 0; }
function wp_remote_retrieve_header( $response, $header ) { return $response['headers'][ $header ] ?? ''; }

define( 'WP_CLI', true );
class WP_CLI {
	public static $lines = array();
	public static $commands = array();
	public static function add_command( $name, $class ) { self::$commands[ $name ] = $class; }
	public static function log( $line ) {}
	public static function line( $line ) {}
	public static function success( $line ) {}
	public static function warning( $line ) {}
	public static function error( $line ) { throw new WPCPM_Test_Stop( 'cli:' . $line ); }
	public static function halt( $status ) { throw new WPCPM_Test_Stop( 'halt:' . $status ); }
	public static function confirm( $line, $args = array() ) {}

	public static function get_config( $key = null ) {
		return false;
	}
}

function plugin_dir_path( $file ) { return dirname( $file ) . '/'; }
function plugin_dir_url( $file ) { return 'https://example.test/plugin/'; }
function plugin_basename( $file ) { return basename( $file ); }
function register_activation_hook() {}
function register_deactivation_hook() {}
function get_plugin_page_hookname( $slug, $parent ) { return 'wpcpm_page_' . $slug; }
function is_admin() { return true; }
function wp_doing_cron() { return false; }
function wp_doing_ajax() { return false; }
function wp_get_scheduled_event( $hook ) { return false; }
function wp_schedule_single_event( $time, $hook, $args = array() ) { $GLOBALS['cron'][ $hook ] = array( 'at' => $time, 'args' => $args ); return true; }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function register_post_status() {}
function get_locale() { return 'en_US'; }
function get_user_locale() { return 'en_US'; }
function add_menu_page( $title, $label, $cap, $slug, $callback, $icon = '', $position = null ) {
	$GLOBALS['site_screens'][ $slug ] = $callback;
	return 'toplevel_page_' . $slug;
}
function add_submenu_page( $parent, $title, $label, $cap, $slug, $callback = '' ) {
	$GLOBALS['site_screens'][ $slug ] = $callback;
	return 'wpcpm_page_' . $slug;
}

class WPCPM_Site_Request extends RuntimeException {}
$GLOBALS['site_requests'] = array();
$GLOBALS['copy_requests'] = array();
$GLOBALS['site_http'] = array();

// Every client, including one made inside a handler, reaches this transport. Nothing reaches the network.
function wp_remote_request( $url, $args = array() ) {
	$trace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS );
	$from = '';
	foreach ( $trace as $frame ) {
		if ( isset( $frame['file'] ) && false !== strpos( $frame['file'], '/includes/' ) && basename( $frame['file'] ) !== 'class-wpcpm-airtable.php' ) {
			$from = str_replace( WPCPM_PLUGIN_DIR, '', $frame['file'] ) . ':' . $frame['line'];
			break;
		}
	}
	if ( 0 !== strpos( $url, 'https://api.airtable.com/' ) ) {
		return new WP_Error( 'offline_fixture', 'Offline fixture.' );
	}
	$request = array( $args['method'] ?? 'GET', $url, $from );
	$GLOBALS['site_requests'][] = $request;
	$GLOBALS['site_http'][] = array( 'url' => $url, 'args' => $args );
	$copy = false;
	foreach ( $trace as $frame ) {
		if ( 'WPCPM_Institution_Copy' === ( $frame['class'] ?? '' ) ) { $copy = true; }
	}
	$settings = WPCPM_Settings::get();
	$copy_url = 'https://api.airtable.com/v0/' . rawurlencode( $settings['base_id'] ) . '/' . rawurlencode( $settings['institutions_table'] );
	if ( $copy && $url === $copy_url && in_array( $request[0], array( 'POST', 'PATCH' ), true ) ) {
		$GLOBALS['copy_requests'][] = $request;
		$body = json_decode( $args['body'] ?? '{}', true );
		return array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => json_encode( array( 'records' => $body['records'] ?? array() ) ) );
	}
	if ( ! empty( $GLOBALS['connection_pin'] ) ) {
		$fixture_tables = array();
		foreach ( array( 'Mentors', 'Students Reports', 'Students', 'Institutions', 'Contribution areas', 'Tutors', 'Feedback', 'Countries' ) as $number => $table_name ) {
			$fixture_tables[] = array( 'id' => 'tbl' . str_pad( (string) $number, 14, '0', STR_PAD_LEFT ), 'name' => $table_name, 'primaryFieldId' => 'fldNAME0000000001', 'fields' => array( array( 'id' => 'fldNAME0000000001', 'name' => 'Name', 'type' => 'singleLineText' ) ) );
		}
		$body = '/v0/meta/bases' === parse_url( $url, PHP_URL_PATH )
			? array( 'bases' => array( array( 'id' => 'appSITEFIXTURE0001', 'name' => 'Program' ) ) )
			: array( 'tables' => $fixture_tables );
		return array( 'response' => array( 'code' => 200 ), 'body' => json_encode( $body ), 'headers' => array() );
	}
	throw new WPCPM_Site_Request( implode( ' ', $request ) );
}
function wp_remote_get( $url, $args = array() ) { return wp_remote_request( $url, $args ); }
function wp_remote_post( $url, $args = array() ) { $args['method'] = 'POST'; return wp_remote_request( $url, $args ); }
function wp_safe_remote_get( $url, $args = array() ) { return wp_remote_request( $url, $args ); }
function wp_safe_remote_post( $url, $args = array() ) { return wp_remote_post( $url, $args ); }
function wp_safe_remote_request( $url, $args = array() ) { return wp_remote_request( $url, $args ); }


function _prime_post_caches( $ids, $terms = true, $meta = true ) {}
function update_meta_cache( $type, $ids ) {}
function clean_post_cache( $id ) {}
function wp_cache_get_last_changed( $group ) { return '1'; }
function get_the_title( $post ) { $post = is_object( $post ) ? $post : get_post( $post ); return $post ? $post->post_title : ''; }

function shortcode_atts( $pairs, $atts, $shortcode = '' ) { return array_merge( $pairs, is_array( $atts ) ? array_intersect_key( $atts, $pairs ) : array() ); }
function get_queried_object_id() { return 0; }
function wp_generate_uuid4() { return '00000000-0000-4000-8000-000000000001'; }
function get_edit_user_link( $id = 0 ) { return admin_url( 'user-edit.php?user_id=' . (int) $id ); }
function esc_html_e( $text, $domain = null ) { echo esc_html( $text ); }
function esc_attr_e( $text, $domain = null ) { echo esc_attr( $text ); }
function wp_get_referer() { return ''; }
function get_avatar_url( $id, $args = array() ) { return 'https://example.test/avatar.png'; }
function wp_allowed_protocols() { return array( 'https', 'http', 'mailto' ); }

function apply_filters( $hook, $value, ...$args ) {
	foreach ( $GLOBALS['hooks'][ $hook ] ?? array() as $callback ) { $value = call_user_func( $callback, $value, ...$args ); }
	return $value;
}
function do_action( $hook, ...$args ) {
	foreach ( $GLOBALS['hooks'][ $hook ] ?? array() as $callback ) { call_user_func_array( $callback, $args ); }
}
// Signed fixture requests use the same generator and validator as the shared site model.
function check_admin_referer( $action = -1, $arg = '_wpnonce' ) {
	if ( ! isset( $_REQUEST[ $arg ] ) ) { $_REQUEST[ $arg ] = wp_create_nonce( $action ); }
	return site_shared_check_admin_referer( $action, $arg );
}
function get_term_by( $field, $value, $taxonomy, $output = OBJECT, $filter = 'raw' ) { return false; }
function wp_nonce_url( $url, $action = -1, $name = '_wpnonce' ) { return add_query_arg( $name, wp_create_nonce( $action ), $url ); }
function disabled( $one, $two = true, $echo = true ) { $result = (string) $one === (string) $two ? ' disabled="disabled"' : ''; if ( $echo ) { echo $result; } return $result; }

function remove_query_arg( $keys, $url = '' ) {
	foreach ( (array) $keys as $key ) { $url = preg_replace( '/([?&])' . preg_quote( $key, '/' ) . '=[^&]*(&?)/', '$1', $url ); }
	return rtrim( $url, '?&' );
}
function wp_upload_dir( $time = null, $create = true ) { return array( 'basedir' => dirname( __DIR__, 2 ) . '/codex-notes/uploads', 'baseurl' => 'https://example.test/uploads', 'error' => false ); }
function wp_mkdir_p( $directory ) { return false; }
function wp_timezone_string() { return 'UTC'; }
function delete_post_meta_by_key( $key ) { foreach ( $GLOBALS['pmeta'] as &$meta ) { unset( $meta[ $key ] ); } return true; }
function get_theme_support( $feature ) { return false; }
function wp_referer_field( $echo = true ) { return ''; }
function wp_check_invalid_utf8( $text, $strip = false ) { return (string) $text; }
function wp_sprintf( $pattern, ...$args ) {
	if ( '%l' === $pattern ) {
		$list = array_values( (array) $args[0] );
		if ( count( $list ) < 2 ) { return implode( '', $list ); }
		$last = array_pop( $list );
		return implode( ', ', $list ) . ( count( $list ) > 1 ? ', and ' : ' and ' ) . $last;
	}
	return vsprintf( $pattern, $args );
}
function get_bloginfo( $show = '' ) { return 'name' === $show ? 'Fixture Program' : ( 'version' === $show ? '7.1' : 'https://example.test' ); }
function wp_style_is( $handle, $status = 'enqueued' ) { return false; }
function wp_script_is( $handle, $status = 'enqueued' ) { return false; }
function wp_register_style() {}
function wp_enqueue_style() {}
function wp_register_script() {}
function wp_enqueue_script() {}
function wp_localize_script() {}
function wp_add_inline_script() {}
function wp_set_script_translations() {}
function _nx( $single, $plural, $number, $context, $domain = null ) { return _n( $single, $plural, $number, $domain ); }
function wp_update_post( $args, $wp_error = false ) {
	$id = (int) $args['ID'];
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) { return 0; }
	foreach ( $args as $key => $value ) { $GLOBALS['posts'][ $id ]->$key = $value; }
	return $id;
}
class WP_User_Query {
	private $args;
	public function __construct( $args = array() ) { $this->args = $args; }
	public function get_results() { return get_users( $this->args ); }
	public function get_total() { return count( $this->get_results() ); }
}
require_once dirname( __DIR__, 2 ) . '/wpcredits-program-manager.php';
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array(
	'people_on_site' => true,
	'institutions_on_site' => true,
	'api_token' => 'patSITEFIXTURE',
	'base_id' => 'appSITEFIXTURE0001',
	'students_table' => 'Students',
	'reports_table' => 'Students Reports',
	'mentors_table' => 'Mentors',
	'feedback_table' => 'Feedback',
	'institutions_table' => 'Institutions',
);
$GLOBALS['uid'] = 1;
$GLOBALS['manage'] = array( 1 );
an_account( 1, 'Program Manager', 'manager@example.test', array( 'administrator' ) );
wpcpm_bootstrap();
wpcpm_load_accounts_tables();
foreach ( $GLOBALS['hooks']['admin_menu'] as $callback ) {
	call_user_func( $callback );
}


foreach ( $GLOBALS['hooks']['init'] as $callback ) {
	if ( ! is_array( $callback ) ) { continue; }
	$method = new ReflectionMethod( $callback[0], $callback[1] );
	$lines = file( $method->getFileName() );
	$body = implode( '', array_slice( $lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1 ) );
	if ( preg_match( '/register_block_type\s*\(|add_shortcode\s*\(/', $body ) ) {
		call_user_func( $callback );
	}
}

class WP_REST_Server {
	const READABLE = 'GET', CREATABLE = 'POST', EDITABLE = 'POST, PUT, PATCH', DELETABLE = 'DELETE';
}
class WP_REST_Request extends ArrayObject {
	public function get_param( $name ) { return $this[$name] ?? null; }
	public function get_params() { return $this->getArrayCopy(); }
	public function get_json_params() { return $this->getArrayCopy(); }
	public function get_header( $name ) { return ''; }
	public function get_route() { return '/wpcpm/v1/fixture'; }
}
class WP_REST_Response {
	public function header( $name, $value, $replace = true ) {}
	public function __construct( $data = null, $status = 200, $headers = array() ) {}
}
function register_rest_route( $namespace, $route, $args, $override = false ) {
	if ( isset( $args['callback'] ) ) { $args = array( $args ); }
	foreach ( $args as $endpoint ) {
		if ( isset( $endpoint['callback'] ) ) {
			$GLOBALS['site_routes'][ $namespace . $route . ' ' . ( $endpoint['methods'] ?? 'GET' ) ] = $endpoint['callback'];
		}
	}
}
function rest_ensure_response( $data ) { return $data; }
foreach ( $GLOBALS['hooks']['rest_api_init'] ?? array() as $callback ) {
	call_user_func( $callback );
}

/** A current student with a site's enrollment, not only the old account copies. */
function site_student_fixture() {
	$GLOBALS['next_id'] = 700;
	WPCPM_Track_Store::seed();
	an_account( 2, 'Student Fixture', 'student@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
	$post = new WP_Post();
	$post->ID = 501;
	$post->post_type = WPCPM_Enrollments::POST_TYPE;
	$post->post_status = 'private';
	$post->post_author = 2;
	$post->post_title = 'enrSITE0000000001';
	$GLOBALS['posts'][501] = $post;
	$fields = array( 'key' => $post->post_title, 'name' => 'Student Fixture', 'email' => 'student@example.test', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-10-01', 'hours' => '3' );
	foreach ( $fields as $key => $value ) {
		$GLOBALS['pmeta'][501][ WPCPM_Enrollments::FIELDS[ $key ] ] = array( $value );
	}
}

/** Every scheduling call in product PHP, with comments excluded and arguments kept intact. */
function site_schedule_sites() {
	$sites = array();
	$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) );
	foreach ( $files as $file ) {
		if ( 'php' !== $file->getExtension() ) { continue; }
		$tokens = token_get_all( file_get_contents( $file->getPathname() ) );
		$owner = '';
		for ( $i = 0, $count = count( $tokens ); $i < $count; ++$i ) {
			$token = $tokens[$i];
			if ( is_array( $token ) && T_CLASS === $token[0] ) {
				for ( $j = $i + 1; $j < $count; ++$j ) {
					if ( is_array( $tokens[$j] ) && T_STRING === $tokens[$j][0] ) { $owner = $tokens[$j][1]; break; }
				}
			}
			if ( ! is_array( $token ) || T_STRING !== $token[0] || ! in_array( $token[1], array( 'wp_schedule_event', 'wp_schedule_single_event' ), true ) ) { continue; }
			$args = array( '' );
			$depth = 0;
			$started = false;
			for ( $j = $i + 1; $j < $count; ++$j ) {
				$part = $tokens[$j];
				if ( is_array( $part ) && in_array( $part[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) { continue; }
				$text = is_array( $part ) ? $part[1] : $part;
				if ( ! $started ) {
					if ( '(' === $text ) { $started = true; }
					continue;
				}
				if ( in_array( $text, array( '(', '[' ), true ) ) { ++$depth; }
				if ( ')' === $text && 0 === $depth ) { break; }
				if ( in_array( $text, array( ')', ']' ), true ) ) { --$depth; }
				if ( ',' === $text && 0 === $depth ) { $args[] = ''; continue; }
				$args[count( $args ) - 1] .= $text;
			}
			$expression = trim( $args[ 'wp_schedule_event' === $token[1] ? 2 : 1 ] );
			$sites[] = array( 'file' => substr( $file->getPathname(), strlen( WPCPM_PLUGIN_DIR ) ), 'line' => $token[2], 'owner' => $owner, 'hook' => $expression );
		}
	}
	return $sites;
}
