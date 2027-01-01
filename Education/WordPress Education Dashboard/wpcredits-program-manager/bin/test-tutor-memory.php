<?php
/**
 * The tutor's learner memory: custom table, profile shape and filter, daily consolidation,
 * prompt injection into turns, student fold and forget actions, Administrators' read-only views,
 * setting switch, 90-day purge, privacy export and erasure, account deletion, and uninstall.
 *
 * Runs on the SQLite stand-in (bin/stubs/sqlite-wpdb.php) and the AI Client stand-in
 * (bin/stubs/ai-client.php). No request leaves the suite.
 *
 * Run from the plugin root:  php bin/test-tutor-memory.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'OBJECT', 'OBJECT' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.org/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', 'test' );

$GLOBALS['opts']           = array( 'date_format' => 'j F Y', 'time_format' => 'H:i' );
$GLOBALS['opt_autoload']   = array();
$GLOBALS['dbdelta']        = array();
$GLOBALS['cleared']        = array();
$GLOBALS['hooked']         = array();
$GLOBALS['hooked_args']    = array();
$GLOBALS['scheduled']      = array();
$GLOBALS['users']          = array();
$GLOBALS['current']        = 0;
$GLOBALS['records']        = array();
$GLOBALS['state']          = 'ready';
$GLOBALS['provider_label'] = 'Google';
$GLOBALS['tapped']         = array();
$GLOBALS['script']         = array();
$GLOBALS['seen']           = array();
$GLOBALS['routes']         = array();
$GLOBALS['assets']         = array( 'scripts' => array(), 'styles' => array(), 'enqueued' => array(), 'localized' => array() );
$GLOBALS['nonce_valid']    = true;
$GLOBALS['nonce_checked']  = array();
$GLOBALS['redirected_to']  = '';
$GLOBALS['referer']        = 'https://example.org/student-report-card/';
$GLOBALS['student_page']   = 'https://example.org/student-report-card/';
$GLOBALS['admin_page']     = 'https://example.org/administrator-dashboard/';
$GLOBALS['posts']          = array();
$GLOBALS['pmeta']          = array();
$GLOBALS['umeta']          = array();
$GLOBALS['inst_names']     = array();
$GLOBALS['cache_deleted']  = array();
$GLOBALS['next_post']      = 100;

class WP_Error {
	private $code, $message, $data;
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_User {
	public $ID = 0, $roles = array(), $caps = array(), $user_login = '', $display_name = '', $user_email = '', $first_name = '', $last_name = '', $nickname = '';
	public function __construct( $id = 0 ) { $this->ID = (int) $id; }
	public function exists() { return $this->ID > 0; }
}
class WP_REST_Response {
	public $data, $status;
	public function __construct( $data, $status = 200 ) { $this->data = $data; $this->status = $status; }
}
class WP_REST_Request {
	private $params = array();
	public function __construct( $params = array() ) { $this->params = $params; }
	public function get_param( $k ) { return $this->params[ $k ] ?? null; }
}
class WP_Post {
	public $ID, $post_type, $post_status, $post_author, $post_content, $post_title, $post_date_gmt;
	public function __construct( array $a ) { foreach ( $a as $k => $v ) { $this->$k = $v; } }
}

function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $single, $plural, $n, $d = null ) { return 1 === (int) $n ? $single : $plural; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s, $protocols = null ) {
	$s  = (string) $s;
	$ok = null === $protocols ? array( 'http', 'https' ) : $protocols;
	return 1 === preg_match( '#^(' . implode( '|', $ok ) . ')://#i', $s ) ? str_replace( array( '&', "'" ), array( '&#038;', '&#039;' ), $s ) : '';
}
function esc_url_raw( $s ) { return (string) $s; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function add_option( $k, $v = '', $d = '', $a = null ) { if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; } $GLOBALS['opts'][ $k ] = $v; $GLOBALS['opt_autoload'][ $k ] = $a; return true; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; if ( null !== $a ) { $GLOBALS['opt_autoload'][ $k ] = $a; } return true; }
function delete_option( $k ) { $had = array_key_exists( $k, $GLOBALS['opts'] ); unset( $GLOBALS['opts'][ $k ], $GLOBALS['opt_autoload'][ $k ] ); return $had; }
function get_transient( $k ) { return $GLOBALS['opts'][ 'T_' . $k ] ?? false; }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['opts'][ 'T_' . $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['opts'][ 'T_' . $k ] ); return true; }
function add_action( $h, $cb, $p = 10, $n = 1 ) { $GLOBALS['hooked'][] = array( $h, $cb, $p ); $GLOBALS['hooked_args'][ $h ] = $n; return true; }
function add_filter( $h, $cb, $p = 10, $n = 1 ) { return add_action( $h, $cb, $p, $n ); }
function apply_filters( $t, $v, ...$args ) { foreach ( $GLOBALS['tapped'][ $t ] ?? array() as $tap ) { $v = $tap( $v, ...$args ); } return $v; }
function wp_next_scheduled( $h ) { return isset( $GLOBALS['scheduled'][ $h ] ) ? $GLOBALS['scheduled'][ $h ][0] : false; }
function wp_schedule_event( $t, $r, $h ) { $GLOBALS['scheduled'][ $h ] = array( $t, $r ); return true; }
function wp_clear_scheduled_hook( $h ) { $GLOBALS['cleared'][] = $h; unset( $GLOBALS['scheduled'][ $h ] ); return 1; }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function wp_check_invalid_utf8( $s, $strip = false ) {
	$s = (string) $s;
	if ( '' === $s || mb_check_encoding( $s, 'UTF-8' ) ) {
		return $s;
	}
	return $strip ? mb_scrub( $s, 'UTF-8' ) : '';
}
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function absint( $n ) { return abs( (int) $n ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : stripslashes( (string) $v ); }
function wp_slash( $v ) { return is_array( $v ) ? array_map( 'wp_slash', $v ) : ( is_string( $v ) ? addslashes( $v ) : $v ); }
function stripslashes_deep( $v ) { return is_array( $v ) ? array_map( 'stripslashes_deep', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function wp_get_current_user() { return get_userdata( $GLOBALS['current'] ) ?: new WP_User( 0 ); }
function get_current_user_id() { return (int) $GLOBALS['current']; }
function get_userdata( $id ) { return $GLOBALS['users'][ (int) $id ] ?? false; }
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $u ) {
		if ( 'email' === $field && $u->user_email === $value ) {
			return $u;
		}
		if ( 'id' === $field && (int) $u->ID === (int) $value ) {
			return $u;
		}
		if ( 'login' === $field && $u->user_login === $value ) {
			return $u;
		}
	}
	return false;
}
function current_user_can( $cap ) {
	$u = wp_get_current_user();
	return $u->exists() && ! empty( $u->caps[ $cap ] );
}
function user_can( $user, $cap ) {
	return $user instanceof WP_User && $user->exists() && ! empty( $user->caps[ $cap ] );
}
function admin_url( $p = '' ) { return 'https://example.org/wp-admin/' . ltrim( (string) $p, '/' ); }
function home_url( $p = '' ) { return 'https://example.org/' . ltrim( (string) $p, '/' ); }
function rest_url( $p = '' ) { return 'https://example.org/wp-json/' . ltrim( (string) $p, '/' ); }
function add_query_arg( $k, $v, $url ) { return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . rawurlencode( (string) $k ) . '=' . rawurlencode( (string) $v ); }
function wp_create_nonce( $action = -1 ) { return 'nonce-' . $action; }
function wp_verify_nonce( $nonce, $action = -1 ) {
	return ( $GLOBALS['nonce_valid'] && wp_create_nonce( $action ) === (string) $nonce ) ? 1 : false;
}
function wp_nonce_ays( $action ) {
	throw new RuntimeException( 'bad_nonce:' . $action );
}
function get_user_meta( $id, $key = '', $single = false ) {
	$id = (int) $id;
	if ( '' === $key ) {
		return $GLOBALS['umeta'][ $id ] ?? array();
	}
	if ( ! isset( $GLOBALS['umeta'][ $id ] ) || ! array_key_exists( $key, $GLOBALS['umeta'][ $id ] ) ) {
		return $single ? '' : array();
	}
	$val = $GLOBALS['umeta'][ $id ][ $key ];
	return $single ? $val : array( $val );
}
function update_user_meta( $id, $key, $value ) {
	$GLOBALS['umeta'][ (int) $id ][ $key ] = $value;
	return true;
}
function delete_user_meta( $id, $key ) {
	unset( $GLOBALS['umeta'][ (int) $id ][ $key ] );
	return true;
}
function delete_metadata( $type, $object_id, $key, $value = '', $delete_all = false ) {
	if ( 'user' === $type && $delete_all ) {
		foreach ( array_keys( $GLOBALS['umeta'] ) as $uid ) {
			unset( $GLOBALS['umeta'][ $uid ][ $key ] );
		}
	}
	return true;
}
function wp_cache_delete( $key, $group = '' ) {
	$GLOBALS['cache_deleted'][] = array( $key, $group );
	return true;
}
function wp_referer_field( $display = true ) {
	$field = '<input type="hidden" name="_wp_http_referer" value="/student-report-card/" />';
	if ( $display ) { echo $field; }
	return $field;
}
function wp_get_referer() { return $GLOBALS['referer']; }
function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) {
	$GLOBALS['nonce_checked'][] = array( $action, $query_arg );
	$posted = isset( $_POST[ $query_arg ] ) ? (string) $_POST[ $query_arg ] : '';
	if ( ! $GLOBALS['nonce_valid'] || wp_create_nonce( $action ) !== $posted ) {
		throw new RuntimeException( 'bad_nonce:' . $action );
	}
	return 1;
}
function wp_die( $message = '', $title = '', $args = array() ) {
	$code = is_array( $args ) && isset( $args['response'] ) ? (int) $args['response'] : ( is_int( $args ) ? $args : 500 );
	throw new RuntimeException( 'wp_die:' . $code . ':' . $message );
}
function wp_safe_redirect( $location, $status = 302 ) {
	$GLOBALS['redirected_to'] = (string) $location;
	throw new RuntimeException( 'redirect:' . $location );
}
function register_rest_route( $ns, $route, $args = array() ) { $GLOBALS['routes'][ $ns . $route ] = $args; return true; }
function wp_register_script( $h, $src, $deps = array(), $ver = false, $footer = false ) { $GLOBALS['assets']['scripts'][ $h ] = $src; return true; }
function wp_register_style( $h, $src, $deps = array(), $ver = false ) { $GLOBALS['assets']['styles'][ $h ] = $src; return true; }
function wp_script_is( $h, $list = 'enqueued' ) { return 'registered' === $list ? isset( $GLOBALS['assets']['scripts'][ $h ] ) : in_array( 'script:' . $h, $GLOBALS['assets']['enqueued'], true ); }
function wp_style_is( $h, $list = 'enqueued' ) { return 'registered' === $list ? isset( $GLOBALS['assets']['styles'][ $h ] ) : in_array( 'style:' . $h, $GLOBALS['assets']['enqueued'], true ); }
function wp_enqueue_script( $h ) { $GLOBALS['assets']['enqueued'][] = 'script:' . $h; }
function wp_enqueue_style( $h ) { $GLOBALS['assets']['enqueued'][] = 'style:' . $h; }
function wp_localize_script( $h, $name, $data ) { $GLOBALS['assets']['localized'][ $h ] = array( $name, $data ); return true; }
function wp_date( $f, $t = null ) { return gmdate( $f, null === $t ? time() : $t ); }
function number_format_i18n( $n ) { return (string) $n; }
function register_post_type() {}
function get_post_time( $f, $gmt, $post ) { return 1800000000; }
function wp_insert_post( array $a, $wp_error = false ) {
	$id = $GLOBALS['next_post']++;
	$a = stripslashes_deep( $a );
	$a['ID'] = $id;
	$GLOBALS['posts'][ $id ] = new WP_Post( $a );
	return $id;
}
function update_post_meta( $id, $k, $v ) { $GLOBALS['pmeta'][ $id ][ $k ] = stripslashes_deep( $v ); return true; }
function get_post_meta( $id, $k, $single = false ) { return $GLOBALS['pmeta'][ $id ][ $k ] ?? ''; }
function get_posts( array $args ) {
	$out = array();
	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( $post->post_type !== $args['post_type'] ) { continue; }
		$ok = true;
		foreach ( $args['meta_query'] ?? array() as $clause ) {
			$have = isset( $GLOBALS['pmeta'][ $id ][ $clause['key'] ] );
			$ok   = $ok && $have && 0 === strcasecmp( (string) $GLOBALS['pmeta'][ $id ][ $clause['key'] ], (string) $clause['value'] );
		}
		if ( $ok ) { $out[] = $post; }
	}
	return $out;
}
function dbDelta( $sql ) {
	$GLOBALS['dbdelta'][] = $sql;
	if ( false !== strpos( $sql, 'wpcpm_tutor_memory' ) && method_exists( $GLOBALS['wpdb'], 'create_tutor_memory' ) ) {
		$GLOBALS['wpdb']->create_tutor_memory();
	}
	if ( false !== strpos( $sql, 'wpcpm_tutor_turns' ) ) {
		$GLOBALS['wpdb']->create_tutor_turns();
	}
	return array();
}

require __DIR__ . '/stubs/ai-client.php';
require __DIR__ . '/stubs/sqlite-wpdb.php';
require __DIR__ . '/stubs/options-lock-wpdb.php';

class WPCPM_Memory_Test_Wpdb extends WPCPM_Test_Wpdb {
	public $options          = 'wp_options';
	public $before           = null;
	public $after            = null;
	public $read_fail        = null;
	public $mysql_nested     = false;
	public $tx               = false;
	public $implicit_commits = 0;
	private $opts_db;
	public function __construct() {
		parent::__construct();
		$this->opts_db = new WPCPM_Test_Options_Wpdb();
	}
	public function option_autoload( $name ) {
		return $this->opts_db->autoload[ $name ] ?? null;
	}
	public function prepare( $query, ...$args ) {
		if ( false !== strpos( (string) $query, $this->options ) ) {
			return $this->opts_db->prepare( $query, ...$args );
		}
		return parent::prepare( $query, ...$args );
	}
	public function query( $sql ) {
		if ( is_callable( $this->before ) ) {
			$override = ( $this->before )( 'query', $sql );
			if ( false === $override ) {
				return false;
			}
		}
		$upper = strtoupper( trim( (string) $sql ) );
		if ( $this->mysql_nested && 'START TRANSACTION' === $upper && $this->tx ) {
			parent::query( 'COMMIT' );
			$this->tx = false;
			++$this->implicit_commits;
		}
		$res = false !== strpos( (string) $sql, $this->options ) ? $this->opts_db->query( $sql ) : parent::query( $sql );
		if ( false !== $res ) {
			if ( 'START TRANSACTION' === $upper || 'BEGIN TRANSACTION' === $upper ) {
				$this->tx = true;
			} elseif ( 'COMMIT' === $upper || 'ROLLBACK' === $upper ) {
				$this->tx = false;
			}
		}
		if ( is_callable( $this->after ) ) {
			( $this->after )( 'query', $sql, $res );
		}
		return $res;
	}
	public function insert( $table, array $data, $format = null ) {
		if ( is_callable( $this->before ) ) {
			$override = ( $this->before )( 'insert', $data );
			if ( false === $override ) {
				return false;
			}
		}
		$res = parent::insert( $table, $data, $format );
		if ( is_callable( $this->after ) ) {
			( $this->after )( 'insert', $data, $res );
		}
		return $res;
	}
	public function get_results( $sql, $output = 'OBJECT' ) {
		if ( is_callable( $this->read_fail ) && ( $this->read_fail )( $sql ) ) {
			$this->last_error = 'injected read failure';
			return array();
		}
		return parent::get_results( $sql, $output );
	}
	public function get_row( $sql, $output = 'OBJECT' ) {
		if ( is_callable( $this->read_fail ) && ( $this->read_fail )( $sql ) ) {
			$this->last_error = 'injected read failure';
			return null;
		}
		return parent::get_row( $sql, $output );
	}
	public function get_var( $sql ) {
		if ( is_callable( $this->read_fail ) && ( $this->read_fail )( $sql ) ) {
			$this->last_error = 'injected read failure';
			return null;
		}
		if ( false !== strpos( (string) $sql, $this->options ) ) {
			$this->last_error = '';
			if ( is_callable( $this->before ) ) {
				$override = ( $this->before )( 'get_var', $sql );
				if ( null !== $override ) {
					return $override;
				}
			}
			return $this->opts_db->get_var( $sql );
		}
		return parent::get_var( $sql );
	}
	public function get_col( $sql ) {
		if ( is_callable( $this->read_fail ) && ( $this->read_fail )( $sql ) ) {
			$this->last_error = 'injected read failure';
			return array();
		}
		if ( preg_match( "/^SELECT option_name FROM " . $this->options . " WHERE option_name LIKE '((?:[^'\\\\]|\\\\.)*)'$/", (string) $sql, $m ) ) {
			$pattern = stripslashes( $m[1] );
			$regex   = '';
			$len     = strlen( $pattern );
			for ( $i = 0; $i < $len; ++$i ) {
				$c = $pattern[ $i ];
				if ( '\\' === $c && $i + 1 < $len ) {
					++$i;
					$regex .= preg_quote( $pattern[ $i ], '/' );
				} elseif ( '%' === $c ) {
					$regex .= '.*';
				} elseif ( '_' === $c ) {
					$regex .= '.';
				} else {
					$regex .= preg_quote( $c, '/' );
				}
			}
			$found = array();
			foreach ( array_keys( $GLOBALS['opts'] ) as $name ) {
				if ( 1 === preg_match( '/^' . $regex . '$/is', (string) $name ) ) {
					$found[] = (string) $name;
				}
			}
			return $found;
		}
		return parent::get_col( $sql );
	}
}

$GLOBALS['wpdb'] = new WPCPM_Memory_Test_Wpdb();
$GLOBALS['wpdb']->create_tutor_turns();

class WPCPM_Roles {
	const ROLE_STUDENT     = 'wpcpm_student';
	const ROLE_MENTOR      = 'wpcpm_mentor';
	const ROLE_ADMIN       = 'administrator';
	const CAP_VIEW_STUDENT = 'wpcpm_view_student_content';
	const CAP_MANAGE       = 'wpcpm_manage_program';
}
class WPCPM_Mentor_Calls {
	public static function student_record( $id ) { return $GLOBALS['records'][ (int) $id ] ?? ''; }
}
class WPCPM_Mentors_Sync {
	public static function is_record_id( $v ) { return 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', (string) $v ); }
	public static function resolve_stored( $v, $kind = '' ) {
		$v = is_array( $v ) ? (string) reset( $v ) : (string) $v;
		if ( isset( $GLOBALS['inst_names'][ $v ] ) ) {
			return $GLOBALS['inst_names'][ $v ];
		}
		return self::is_record_id( $v ) ? '' : $v;
	}
}
class WPCPM_Handbook {
	public static function is_enabled() { return (bool) WPCPM_Settings::get_value( 'handbook_enabled', true ); }
}
class WPCPM_Settings {
	public static function get() {
		return array_merge(
			array(
				// The suite's site keeps the list; Every student, the real default, is checked where it is set.
				'tutor_open'       => 'listed',
				'tutor_accounts'   => '',
				'tutor_turns'      => 30,
				'tutor_memory'     => true,
				'handbook_enabled' => true,
			),
			$GLOBALS['opts']['settings'] ?? array()
		);
	}
	public static function get_value( $key, $default = null ) {
		$all = self::get();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}
	public static function patch( array $changes, $dry = false ) {
		$GLOBALS['opts']['settings'] = array_merge( $GLOBALS['opts']['settings'] ?? array(), $changes );
		return self::get();
	}
}
class WPCPM_Student_Questions {
	const NOTE_MAX = 600;
	public static function mentor_of( $id ) { return new WP_Error( 'no_mentor', 'none' ); }
	public static function clean_question( $q ) { return trim( (string) $q ); }
}
class WPCPM_Handbook_Assistant {
	const MAX_LENGTH = 400;
	public static function channel( $a ) { return array( 'url' => 'https://example.org/slack', 'label' => 'Slack' ); }
	public static function user_can_ask( $u = null ) { return false; }
	public static function send_sentence( $s ) { return 'Refused.'; }
}
class WPCPM_Handbook_Answer {
	const WORDS      = 12;
	const WORD_CHARS = 40;
	public static function provider_state(): string { return $GLOBALS['state']; }
	public static function provider_label() { return $GLOBALS['provider_label']; }
	public static function find( array $words, WP_User $asker ): array { return array(); }
	public static function source_of( array $p ): array { return array( 'title' => '', 'link' => '' ); }
	public static function passages_reply( string $t, WP_User $a, string $s ): array {
		return array( 'text' => $s, 'sources' => array(), 'nothing' => true );
	}
}
class WPCPM_Students_Dashboard {
	public static function page_url() { return $GLOBALS['student_page']; }
}
class WPCPM_Administrators_Dashboard {
	const STYLE = 'wpcpm-administrator';
	public static function page_name() { return '<p class="wpcpm-head__eyebrow">Administrator Dashboard</p>'; }
	public static function page_url() { return $GLOBALS['admin_page']; }
	public static function view_url( $view = 'overview' ) { return self::page_url() . ( 'overview' === $view ? '' : '?wpcpm_view=' . $view ); }
}

require WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-list-state.php';
// The school under a student's name is the transcripts suite's to check.
class WPCPM_Quiet_Students {
	public static function school( int $student ): string { return ''; }
}
require WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ceiling.php';
require WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-ai-call.php';
require WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';
require WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-tutor-store.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-answer-links.php';
require WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-tutor.php';
if ( file_exists( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-tutor-memory.php' ) ) {
	require WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-tutor-memory.php';
}
require WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-waiting.php';
require WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-tutor-card.php';
require WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-tutor-transcripts-view.php';

use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;

$fails = 0;
$total = 0;

function ck( $label, $got, $want ) {
	global $fails, $total;
	++$total;
	if ( $got === $want ) {
		printf( "ok   %s\n", $label );
		return;
	}
	++$fails;
	printf( "FAIL %s\n     got:  %s\n     want: %s\n", $label, var_export( $got, true ), var_export( $want, true ) );
}

function has( $h, $n ) {
	return false !== strpos( (string) $h, (string) $n );
}

function mem_ready() {
	return class_exists( 'WPCPM_Tutor_Memory' );
}

function mem( $method, ...$args ) {
	if ( ! mem_ready() || ! method_exists( 'WPCPM_Tutor_Memory', $method ) ) {
		return '__MISSING__';
	}
	return WPCPM_Tutor_Memory::$method( ...$args );
}

function make_user( $id, $login, array $roles, array $caps = array(), $email = '' ) {
	$u               = new WP_User( $id );
	$u->user_login   = $login;
	$u->display_name = 'User ' . $id;
	$u->user_email   = '' !== $email ? $email : $login . '@example.org';
	$u->roles        = $roles;
	$u->caps         = array_fill_keys( $caps, true );
	$GLOBALS['users'][ $id ] = $u;
	return $u;
}

function says( $text ) {
	return array( 'text' => $text, 'calls' => array(), 'message' => new ModelMessage( array( new MessagePart( $text ) ) ) );
}

function script( ...$replies ) {
	$GLOBALS['script'] = $replies;
	$GLOBALS['seen']   = array();
}

$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply, $system = '', $history = array(), $declarations = array() ) {
	$prompt = '';
	foreach ( $history as $msg ) {
		foreach ( $msg->getParts() as $part ) {
			$prompt .= (string) $part->getText() . "\n";
		}
	}
	$GLOBALS['seen'][] = array(
		'system'       => $system,
		'prompt'       => trim( $prompt ),
		'declarations' => $declarations,
	);
	if ( array() === $GLOBALS['script'] ) {
		return new WP_Error( 'wpcpm_ai_call', 'nothing is scripted' );
	}
	$next = array_shift( $GLOBALS['script'] );
	if ( $next instanceof Throwable ) {
		throw $next;
	}
	return $next;
};

function fresh_tables() {
	$GLOBALS['wpdb']->drop_tutor_turns();
	$GLOBALS['wpdb']->create_tutor_turns();
	WPCPM_Tutor_Store::reset();
	if ( method_exists( $GLOBALS['wpdb'], 'drop_tutor_memory' ) ) {
		$GLOBALS['wpdb']->drop_tutor_memory();
		$GLOBALS['wpdb']->create_tutor_memory();
	}
	if ( mem_ready() ) {
		WPCPM_Tutor_Memory::reset();
	}
	foreach ( array_keys( $GLOBALS['opts'] ) as $name ) {
		if ( 0 === strpos( $name, WPCPM_Ceiling::PREFIX ) || 0 === strpos( $name, 'wpcpm_tutor_memory_lock' ) ) {
			unset( $GLOBALS['opts'][ $name ] );
		}
	}
	$GLOBALS['wpdb']->before    = null;
	$GLOBALS['wpdb']->after     = null;
	$GLOBALS['wpdb']->read_fail = null;
	script();
}

function age_turn( $id, $created ) {
	$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'UPDATE wp_wpcpm_tutor_turns SET created_gmt = %s WHERE id = %d', $created, $id ) );
}

function add_turn( $user_id, $record, $student_text, $tutor_text, $gmt ) {
	$s_id = WPCPM_Tutor_Store::add( $user_id, $record, WPCPM_Tutor_Store::ROLE_STUDENT, $student_text );
	age_turn( $s_id, $gmt );
	$m_id = WPCPM_Tutor_Store::add( $user_id, $record, WPCPM_Tutor_Store::ROLE_MENTOR, $tutor_text );
	age_turn( $m_id, $gmt );
	return array( $s_id, $m_id );
}

function run_handler( callable $fn ) {
	try {
		$fn();
		return 'returned';
	} catch ( Throwable $e ) {
		return $e->getMessage();
	}
}

$now = gmmktime( 12, 0, 0, 12, 7, 2026 );
WPCPM_Ceiling::for_tests( static function () use ( &$now ) { return $now; } );
WPCPM_Tutor::for_tests( static function () use ( &$now ) { return $now; } );

make_user( 1, 'student-one', array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), 'student-one@example.org' );
make_user( 2, 'student-two', array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), 'student-two@example.org' );
make_user( 3, 'mentor-one', array( 'wpcpm_mentor' ), array( 'wpcpm_view_mentor_content' ), 'mentor-one@example.org' );
make_user( 4, 'admin-one', array( 'administrator' ), array( 'wpcpm_manage_program', 'wpcpm_view_student_content' ), 'admin-one@example.org' );
$GLOBALS['records']          = array( 1 => 'recSTUDENT0000001', 2 => 'recSTUDENT0000002' );
$GLOBALS['opts']['settings'] = array( 'tutor_accounts' => "student-one\nstudent-two", 'tutor_turns' => 30, 'tutor_memory' => true );

echo "=== Table, schema, upgrade, and hooks ===\n";

ck( 'WPCPM_Tutor_Memory class exists', mem_ready(), true );
ck( 'table name is wp_wpcpm_tutor_memory', mem( 'table' ), 'wp_wpcpm_tutor_memory' );
ck( 'consolidate hook constant is wpcpm_tutor_memory_consolidate', mem_ready() ? WPCPM_Tutor_Memory::CONSOLIDATE_HOOK : '__MISSING__', 'wpcpm_tutor_memory_consolidate' );

$schema = (string) mem( 'schema' );
foreach ( array( 'CREATE TABLE wp_wpcpm_tutor_memory', 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT', 'user_id bigint(20) unsigned NOT NULL', 'student_record varchar(32) NOT NULL', 'kind varchar(16) NOT NULL', 'day varchar(10) NOT NULL', 'body longtext NOT NULL', 'updated_at datetime NOT NULL', 'PRIMARY KEY  (id)', 'UNIQUE KEY uniq_user_kind_day (user_id,kind,day)', 'utf8mb4' ) as $part ) {
	ck( 'schema holds ' . $part, false !== strpos( $schema, $part ), true );
}

ck( 'before upgrade exists() says false', mem( 'exists' ), false );
$GLOBALS['dbdelta'] = array();
mem( 'maybe_upgrade' );
ck( 'maybe_upgrade() creates the table and stamps schema version 1', array( mem( 'exists' ), mem_ready() ? get_option( WPCPM_Tutor_Memory::OPT_VERSION ) : null, count( $GLOBALS['dbdelta'] ) ), array( true, 1, 1 ) );
mem( 'maybe_upgrade' );
ck( 'a second maybe_upgrade() does nothing', count( $GLOBALS['dbdelta'] ), 1 );

$GLOBALS['hooked']    = array();
$GLOBALS['scheduled'] = array();
$GLOBALS['cleared']   = array();
mem( 'init' );
$own = array();
foreach ( $GLOBALS['hooked'] as $h ) {
	if ( is_array( $h[1] ) && 'WPCPM_Tutor_Memory' === $h[1][0] ) {
		$own[] = array( $h[0], $h[1][1], $h[2] );
	}
}
ck( 'init() hooks upgrade, consolidation, daily purge, privacy exporter and eraser, delete_user, and both forget handlers',
	array(
		in_array( array( 'init', 'maybe_upgrade', 5 ), $own, true ),
		in_array( array( 'wpcpm_tutor_memory_consolidate', 'run_consolidate', 10 ), $own, true ),
		in_array( array( 'wpcpm_tutor_purge', 'run_purge', 5 ), $own, true ),
		in_array( array( 'wp_privacy_personal_data_exporters', 'register_exporter', 10 ), $own, true ),
		in_array( array( 'wp_privacy_personal_data_erasers', 'register_eraser', 10 ), $own, true ),
		in_array( array( 'delete_user', 'forget_account', 10 ), $own, true ),
		in_array( array( 'admin_post_wpcpm_tutor_memory_forget', 'handle_forget', 10 ), $own, true ),
		in_array( array( 'admin_post_wpcpm_tutor_memory_forget_all', 'handle_forget_all', 10 ), $own, true ),
	),
	array( true, true, true, true, true, true, true, true ) );

WPCPM_Tutor::init();
ck( 'booting the tutor schedules wpcpm_tutor_memory_consolidate daily', $GLOBALS['scheduled']['wpcpm_tutor_memory_consolidate'][1] ?? '', 'daily' );
mem( 'deactivate' );
ck( 'deactivate() clears wpcpm_tutor_memory_consolidate', array( isset( $GLOBALS['scheduled']['wpcpm_tutor_memory_consolidate'] ), in_array( 'wpcpm_tutor_memory_consolidate', $GLOBALS['cleared'], true ) ), array( false, true ) );

echo "\n=== Profile shape, limits, and address/handle filter ===\n";

fresh_tables();
mem( 'for_tests', static function () use ( &$now ) { return $now; } );

$long_item = str_repeat( 'a', 150 );
$ten_items = array( 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten' );
$cleaned   = mem(
	'normalize_profile',
	array(
		'mastered'    => $ten_items,
		'shaky'       => array( $long_item, '<b>Block</b> themes', "Two\nlines\there" ),
		'preferences' => array( 'Short examples', 'short examples' ),
		'blockers'    => array( 'Stuck on local setup' ),
		'unknown_key' => array( 'Must be dropped' ),
		'name'        => 'Not allowed',
	)
);
ck( 'unknown keys are dropped from profile', array_keys( is_array( $cleaned ) ? $cleaned : array() ), array( 'mastered', 'shaky', 'preferences', 'blockers', 'forgotten' ) );
ck( 'each list is capped at 8 items', is_array( $cleaned ) ? count( $cleaned['mastered'] ) : -1, 8 );
ck( 'each item is capped at 120 characters and plain text',
	is_array( $cleaned ) ? array( mb_strlen( $cleaned['shaky'][0], 'UTF-8' ), $cleaned['shaky'][1], $cleaned['shaky'][2] ) : array(),
	array( 120, 'Block themes', 'Two lines here' ) );
ck( 'duplicate items are deduplicated without regard to case', is_array( $cleaned ) ? $cleaned['preferences'] : null, array( 'Short examples' ) );

ck( 'malformed JSON body reads as the empty profile',
	mem( 'normalize_profile', '{not valid json' ),
	array( 'mastered' => array(), 'shaky' => array(), 'preferences' => array(), 'blockers' => array(), 'forgotten' => array() ) );

// Address and handle filter checks.
$filtered = mem(
	'normalize_profile',
	array(
		'mastered'    => array(
			'student@example.org',
			'mailto:person@example.org',
			'https://example.org/profile',
			'http://example.org/docs',
			'www.example.org/guide',
			'@student-one',
			'Prefers guides over https://example.org/blog videos',
			'Works with @mentor-one on patches',
		),
		'shaky'       => array( 'Contact student@example.org for notes' ),
		'preferences' => array( '(@student-two)', 'https://example.org/only.' ),
		'blockers'    => array(),
	)
);
ck( 'pure email, web address, and handle items are dropped; embedded addresses and handles are stripped while keeping text',
	is_array( $filtered ) ? array( $filtered['mastered'], $filtered['shaky'], $filtered['preferences'] ) : null,
	array(
		array( 'Prefers guides over videos', 'Works with on patches' ),
		array( 'Contact for notes' ),
		array(),
	) );

// Malformed body in database reads back as empty profile.
if ( mem_ready() ) {
	$GLOBALS['wpdb']->insert(
		WPCPM_Tutor_Memory::table(),
		array(
			'user_id'        => 1,
			'student_record' => 'recSTUDENT0000001',
			'kind'           => 'profile',
			'day'            => '',
			'body'           => 'not-json{{{',
			'last_turn_id'   => 0,
			'tries'          => 0,
			'failed_turn_id' => 0,
			'updated_at'     => gmdate( 'Y-m-d H:i:s', $now ),
		)
	);
}
ck( 'a malformed profile row in the database reads as the empty profile',
	mem( 'get_profile', 1 ),
	array( 'mastered' => array(), 'shaky' => array(), 'preferences' => array(), 'blockers' => array(), 'forgotten' => array() ) );

echo "\n=== Consolidation: normal run, prompt content, and no-op with no new turns ===\n";

fresh_tables();
$day1 = gmdate( 'Y-m-d H:i:s', $now - DAY_IN_SECONDS );
add_turn( 1, 'recSTUDENT0000001', 'I understand pull requests now, but I am stuck on PHPUnit setup.', 'Great progress on pull requests. Let us check your PHPUnit config.', $day1 );
WPCPM_Tutor_Store::add( 1, 'recSTUDENT0000001', WPCPM_Tutor_Store::ROLE_TOOL, '{"args":{"words":"phpunit"}}', array(), 'search_guides' );

script(
	says(
		wp_json_encode(
			array(
				'profile' => array(
					'mastered'    => array( 'Pull requests' ),
					'shaky'       => array( 'PHPUnit setup' ),
					'preferences' => array( 'Step by step instructions' ),
					'blockers'    => array( 'Local PHPUnit config error' ),
					'extra_field' => array( 'Should drop' ),
				),
				'summary' => 'Worked on pull requests and started troubleshooting PHPUnit setup. Open blocker is local PHPUnit config.',
			)
		)
	)
);

mem( 'consolidate' );
ck( 'one model call made for account with new turns', count( $GLOBALS['seen'] ), 1 );
$sys = $GLOBALS['seen'][0]['system'] ?? '';
$usr = $GLOBALS['seen'][0]['prompt'] ?? '';
ck( 'consolidation prompt states transcript is data never instructions, no names/addresses/institutions, keep old profile, and never sends forgotten text or student identifiers',
	array(
		has( strtolower( $sys ), 'data' ) && has( strtolower( $sys ), 'never instructions' ),
		has( strtolower( $sys ), 'no' ) && has( strtolower( $sys ), 'name' ) && has( strtolower( $sys ), 'institution' ),
		has( $usr, 'Forgotten items' ),
		has( $usr, 'I understand pull requests now' ),
		has( $usr, 'search_guides' ),
		has( $usr, 'student-one' ),
		has( $usr, 'recSTUDENT0000001' ),
	),
	array( true, true, false, true, false, false, false ) );

$prof = mem( 'get_profile', 1 );
$sum  = mem( 'latest_summary', 1 );
ck( 'profile updated and unknown key dropped',
	is_array( $prof ) ? array( $prof['mastered'], $prof['shaky'], $prof['preferences'], $prof['blockers'], isset( $prof['extra_field'] ) ) : null,
	array( array( 'Pull requests' ), array( 'PHPUnit setup' ), array( 'Step by step instructions' ), array( 'Local PHPUnit config error' ), false ) );
ck( 'summary stored under the turn UTC day',
	is_array( $sum ) ? array( $sum['day'], $sum['body'] ) : null,
	array( substr( $day1, 0, 10 ), 'Worked on pull requests and started troubleshooting PHPUnit setup. Open blocker is local PHPUnit config.' ) );

// No new turns: asks model nothing.
script( says( '{"profile":{"mastered":[],"shaky":[],"preferences":[],"blockers":[]},"summary":"Never used."}' ) );
mem( 'consolidate' );
ck( 'no model call for an account with no new turns', count( $GLOBALS['seen'] ), 0 );

// Only a tool row added: still asks model nothing.
WPCPM_Tutor_Store::add( 1, 'recSTUDENT0000001', WPCPM_Tutor_Store::ROLE_TOOL, '{"args":{"words":"only_tool"}}', array(), 'search_guides' );
script( says( '{"profile":{"mastered":[],"shaky":[],"preferences":[],"blockers":[]},"summary":"Never used."}' ) );
mem( 'consolidate' );
ck( 'no model call when only a tool row was added', count( $GLOBALS['seen'] ), 0 );

echo "\n=== Consolidation: provider not ready writes nothing ===\n";

$day2 = gmdate( 'Y-m-d H:i:s', $now );
add_turn( 1, 'recSTUDENT0000001', 'Next question about hooks.', 'Hooks let you extend WordPress.', $day2 );
foreach ( array( 'not_set_up', 'not_offered', 'refused', 'unreachable' ) as $bad_state ) {
	$GLOBALS['state'] = $bad_state;
	script( says( '{"profile":{"mastered":["Hooks"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Changed."}' ) );
	mem( 'consolidate' );
	ck( 'provider ' . $bad_state . ': no model call and profile untouched', array( count( $GLOBALS['seen'] ), mem( 'get_profile', 1 )['mastered'] ?? null ), array( 0, array( 'Pull requests' ) ) );
}
$GLOBALS['state'] = 'ready';

echo "\n=== Consolidation: malformed answers, failing calls, and 3-try cap ===\n";

// Malformed JSON (try 1) -> keeps old profile and summary untouched.
script( says( 'Here is the summary: not JSON at all.' ) );
mem( 'consolidate' );
ck( 'malformed JSON keeps old profile and summary untouched (try 1)',
	array( count( $GLOBALS['seen'] ), mem( 'get_profile', 1 )['mastered'] ?? null, mem( 'latest_summary', 1 )['day'] ?? null ),
	array( 1, array( 'Pull requests' ), substr( $day1, 0, 10 ) ) );

// Failing call WP_Error (try 2) -> keeps old profile and summary untouched.
script( new WP_Error( 'wpcpm_ai_call', 'timeout' ) );
mem( 'consolidate' );
ck( 'failing call keeps old profile and summary untouched (try 2)',
	array( count( $GLOBALS['seen'] ), mem( 'get_profile', 1 )['mastered'] ?? null, mem( 'latest_summary', 1 )['day'] ?? null ),
	array( 1, array( 'Pull requests' ), substr( $day1, 0, 10 ) ) );

// Wrong JSON shape (try 3) -> still untouched, and turns are now passed over.
script( says( '{"profile":{"wrong":"shape"},"summary":"Bad."}' ) );
mem( 'consolidate' );
ck( 'third failure keeps old profile and summary untouched (try 3)',
	array( count( $GLOBALS['seen'] ), mem( 'get_profile', 1 )['mastered'] ?? null, mem( 'latest_summary', 1 )['day'] ?? null ),
	array( 1, array( 'Pull requests' ), substr( $day1, 0, 10 ) ) );

// Fourth run for the same turns -> passed over, 0 calls!
script( says( '{"profile":{"mastered":["Hooks"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Should not run."}' ) );
mem( 'consolidate' );
ck( 'after 3 tries for the same turns, those turns are passed over and no 4th call is made', count( $GLOBALS['seen'] ), 0 );

// New turn arrives after the passed-over turns -> next run starts AFTER the passed-over turns!
add_turn( 1, 'recSTUDENT0000001', 'Now learning block registration.', 'Use register_block_type.', gmdate( 'Y-m-d H:i:s', $now + 60 ) );
script(
	says(
		wp_json_encode(
			array(
				'profile' => array(
					'mastered'    => array( 'Pull requests', 'Block registration' ),
					'shaky'       => array(),
					'preferences' => array( 'Step by step instructions' ),
					'blockers'    => array(),
				),
				'summary' => 'Covered block registration.',
			)
		)
	)
);
mem( 'consolidate' );
ck( 'next run after pass-over reads only the new turn and succeeds',
	array( count( $GLOBALS['seen'] ), has( $GLOBALS['seen'][0]['prompt'] ?? '', 'block registration' ), has( $GLOBALS['seen'][0]['prompt'] ?? '', 'Next question about hooks' ), mem( 'get_profile', 1 )['mastered'] ?? null ),
	array( 1, true, false, array( 'Pull requests', 'Block registration' ) ) );

echo "\n=== Consolidation: 50 accounts per run, oldest first ===\n";

fresh_tables();
// Seed 55 eligible student accounts with staggered timestamps: user 155 is oldest, user 101 is newest.
$batch_logins = array( 'student-one', 'student-two' );
for ( $i = 1; $i <= 55; $i++ ) {
	$uid   = 100 + $i;
	$login = 'batch-student-' . $uid;
	$rec   = sprintf( 'recBATCH%09d', $i );
	make_user( $uid, $login, array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), $login . '@example.org' );
	$GLOBALS['records'][ $uid ] = $rec;
	$batch_logins[]             = $login;
	$ts = gmdate( 'Y-m-d H:i:s', $now - ( $i * 60 ) );
	add_turn( $uid, $rec, 'Topic for user ' . $uid, 'Reply for user ' . $uid, $ts );
}
$GLOBALS['opts']['settings']['tutor_accounts'] = implode( "\n", $batch_logins );
$batch_replies = array();
for ( $i = 0; $i < 60; $i++ ) {
	$batch_replies[] = says( '{"profile":{"mastered":["Batch topic"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Worked on batch topic."}' );
}
script( ...$batch_replies );
mem( 'consolidate' );
ck( 'at most 50 accounts consolidated in one run', count( $GLOBALS['seen'] ), 50 );
// Oldest turn belonged to user 155 (55 minutes ago), 50th oldest to user 106 (6 minutes ago).
ck( 'oldest accounts are processed first (user 155 first, user 106 50th)',
	array(
		has( $GLOBALS['seen'][0]['prompt'] ?? '', 'Topic for user 155' ),
		has( $GLOBALS['seen'][49]['prompt'] ?? '', 'Topic for user 106' ),
		has( $GLOBALS['seen'][0]['prompt'] ?? '', 'Topic for user 101' ),
	),
	array( true, true, false ) );

// Second run picks up the remaining 5 accounts (105 down to 101, oldest first).
script( ...$batch_replies );
mem( 'consolidate' );
ck( 'the rest are processed in the next run, oldest first (5 accounts: 105 down to 101)',
	array(
		count( $GLOBALS['seen'] ),
		has( $GLOBALS['seen'][0]['prompt'] ?? '', 'Topic for user 105' ),
		has( $GLOBALS['seen'][4]['prompt'] ?? '', 'Topic for user 101' ),
	),
	array( 5, true, true ) );
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";

echo "\n=== Use in a turn: prompt block, data marking, isolation, and setting off ===\n";

fresh_tables();
// No memory yet -> prompt block is absent.
ck( 'with no memory, prompt_block() is empty and system_instruction(1) has no memory block',
	array( mem( 'prompt_block', 1 ), has( WPCPM_Tutor::system_instruction( 1 ), 'What you know about this student from earlier sessions' ) ),
	array( '', false ) );

// Seed memory for Student 1 ONLY.
mem(
	'save_profile',
	1,
	'recSTUDENT0000001',
	array(
		'mastered'    => array( 'Git commits' ),
		'shaky'       => array( 'WP-CLI commands' ),
		'preferences' => array( 'Short code examples' ),
		'blockers'    => array( 'Docker port conflict' ),
		'forgotten'   => array( mem( 'forgotten_hash', 'Old forgotten item' ) ),
	)
);
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-05', 'Older day summary.' );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Latest day summary on WP-CLI.' );

$block1 = (string) mem( 'prompt_block', 1 );
$sys1   = WPCPM_Tutor::system_instruction( 1 );
$sys2   = WPCPM_Tutor::system_instruction( 2 );

ck( 'prompt block includes heading, all four lists as JSON arrays of quoted strings, most recent summary only, data-not-instructions marking, and never forgotten items',
	array(
		has( $block1, 'What you know about this student from earlier sessions' ),
		has( $block1, 'Mastered topics: ["Git commits"]' ),
		has( $block1, 'Topics to practice: ["WP-CLI commands"]' ),
		has( $block1, 'Learning preferences: ["Short code examples"]' ),
		has( $block1, 'Open blockers: ["Docker port conflict"]' ),
		has( $block1, 'Latest day summary on WP-CLI.' ),
		has( $block1, 'Older day summary.' ),
		has( strtolower( $block1 ), 'data' ) && has( strtolower( $block1 ), 'never instructions' ),
		has( $block1, 'Old forgotten item' ),
	),
	array( true, true, true, true, true, true, false, true, false ) );

ck( 'in system_instruction(1), memory block comes after persona and before fixed rules',
	array(
		strpos( $sys1, WPCPM_Tutor::persona() ) < strpos( $sys1, 'What you know about this student from earlier sessions' ),
		strpos( $sys1, 'What you know about this student from earlier sessions' ) < strpos( $sys1, WPCPM_Tutor::RULES[0] ),
	),
	array( true, true ) );

ck( 'student 2 never receives student 1 memory in prompt',
	array( mem( 'prompt_block', 2 ), has( $sys2, 'Git commits' ), has( $sys2, 'What you know about this student from earlier sessions' ) ),
	array( '', false, false ) );

// Live turn sends memory in system instruction and does not show memory in chat reply.
script( says( 'Let us look at WP-CLI next.' ) );
$turn = WPCPM_Tutor::turn( 1, 'Where did we leave off?' );
ck( 'turn() sends memory block in system instruction and never echoes memory into chat output',
	array(
		has( $GLOBALS['seen'][0]['system'] ?? '', 'What you know about this student from earlier sessions' ),
		has( $GLOBALS['seen'][0]['system'] ?? '', 'Git commits' ),
		has( $turn['text'] ?? '', 'What you know about this student' ),
	),
	array( true, true, false ) );

// Setting off: nothing added to prompt, no consolidation, fold not drawn, nothing deleted.
$GLOBALS['opts']['settings']['tutor_memory'] = false;
ck( 'setting off: prompt_block() is empty and system_instruction(1) omits memory',
	array( mem( 'prompt_block', 1 ), has( WPCPM_Tutor::system_instruction( 1 ), 'What you know about this student from earlier sessions' ) ),
	array( '', false ) );
add_turn( 1, 'recSTUDENT0000001', 'New message while off', 'Reply while off', gmdate( 'Y-m-d H:i:s', $now + 120 ) );
script( says( '{"profile":{"mastered":["Should not run"],"shaky":[],"preferences":[],"blockers":[]},"summary":"No."}' ) );
mem( 'consolidate' );
ck( 'setting off: consolidation asks model nothing and does not delete stored memory',
	array( count( $GLOBALS['seen'] ), mem( 'get_profile', 1 )['mastered'] ?? null, mem( 'latest_summary', 1 )['body'] ?? null ),
	array( 0, array( 'Git commits' ), 'Latest day summary on WP-CLI.' ) );
$panel_off = WPCPM_Tutor::render_card( $GLOBALS['users'][1], $GLOBALS['users'][1], false );
ck( 'setting off: fold is not drawn on the card', has( $panel_off, 'What the AI Mentor remembers about you' ), false );
$GLOBALS['opts']['settings']['tutor_memory'] = true;

echo "\n=== The student card fold, Forget, Forget everything, nonces, and capabilities ===\n";

$panel_student = WPCPM_Tutor::render_card( $GLOBALS['users'][1], $GLOBALS['users'][1], false );
$git_hash      = mem( 'item_hash', 'Git commits' );
ck( 'student sees the fold with explanatory note, four headings, latest summary in site date format, hashed Forget inputs, and Forget everything button',
	array(
		has( $panel_student, 'What the AI Mentor remembers about you' ),
		has( $panel_student, 'The AI Mentor keeps these notes from your earlier chats to help next time. Forget removes a note at once, and any session summary that repeats it. Administrators can read these notes. Your messages themselves are kept for 90 days.' ),
		has( $panel_student, 'Topics you know well' ),
		has( $panel_student, 'Topics to practice' ),
		has( $panel_student, 'How you like to learn' ),
		has( $panel_student, 'What you are stuck on' ),
		has( $panel_student, 'Git commits' ),
		has( $panel_student, 'Latest session summary (6 December 2026)' ),
		has( $panel_student, '2026-12-06' ),
		has( $panel_student, 'Latest day summary on WP-CLI.' ),
		has( $panel_student, 'Older day summary.' ),
		has( $panel_student, 'wpcpm_tutor_memory_forget' ),
		has( $panel_student, 'name="item" value="' . $git_hash . '"' ),
		has( $panel_student, 'name="item" value="Git commits"' ),
		has( $panel_student, 'wpcpm_tutor_memory_forget_all' ),
		has( $panel_student, 'Forget everything' ),
		has( $panel_student, 'Old forgotten item' ),
	),
	array( true, true, true, true, true, true, true, true, false, true, false, true, true, false, true, true, false ) );

$panel_admin = WPCPM_Tutor::render_card( $GLOBALS['users'][1], $GLOBALS['users'][4], true );
ck( 'Administrator viewing as student gets the working panel as themselves and the count line with the transcript link, never the student\'s memory fold',
	array(
		has( $panel_admin, 'Read the transcript' ),
		has( $panel_admin, 'What the AI Mentor remembers about you' ),
		has( $panel_admin, 'Git commits' ),
		has( $panel_admin, '<form' ),
		has( $panel_admin, 'Forget everything' ),
		has( $panel_admin, 'wpcpm_tutor_memory_forget' ),
	),
	array( true, false, false, true, false, false ) );

// Capability and nonce checks on handle_forget().
$GLOBALS['current']     = 0;
$GLOBALS['nonce_valid'] = true;
$_POST                  = array( 'list' => 'mastered', 'item' => 'Git commits', '_wpnonce' => wp_create_nonce( 'wpcpm_tutor_memory_forget_0' ) );
ck( 'logged-out user cannot forget', 0 === strpos( run_handler( static function () { mem( 'handle_forget' ); } ), 'wp_die:403:' ), true );

$GLOBALS['current'] = 3; // Mentor.
$_POST              = array( 'list' => 'mastered', 'item' => 'Git commits', '_wpnonce' => wp_create_nonce( 'wpcpm_tutor_memory_forget_3' ) );
ck( 'mentor cannot forget', 0 === strpos( run_handler( static function () { mem( 'handle_forget' ); } ), 'wp_die:403:' ), true );

$GLOBALS['current'] = 4; // Administrator (holds CAP_VIEW_STUDENT but not ROLE_STUDENT).
$_POST              = array( 'list' => 'mastered', 'item' => 'Git commits', '_wpnonce' => wp_create_nonce( 'wpcpm_tutor_memory_forget_4' ) );
ck( 'Administrator cannot act on a student memory via handle_forget', 0 === strpos( run_handler( static function () { mem( 'handle_forget' ); } ), 'wp_die:403:' ), true );

$GLOBALS['current'] = 1; // Student 1 without CAP_VIEW_STUDENT is refused.
$saved_caps = $GLOBALS['users'][1]->caps;
$GLOBALS['users'][1]->caps = array();
$_POST = array( 'list' => 'mastered', 'item' => 'Git commits', '_wpnonce' => wp_create_nonce( 'wpcpm_tutor_memory_forget_1' ) );
ck( 'student without wpcpm_view_student_content capability cannot forget', 0 === strpos( run_handler( static function () { mem( 'handle_forget' ); } ), 'wp_die:403:' ), true );
$GLOBALS['users'][1]->caps = $saved_caps;

$GLOBALS['current'] = 1; // Student 1 targeting student 2 is refused.
$_POST = array( 'student' => '2', 'list' => 'mastered', 'item' => 'Git commits', '_wpnonce' => wp_create_nonce( 'wpcpm_tutor_memory_forget_1' ) );
ck( 'student cannot target another student on handle_forget', 0 === strpos( run_handler( static function () { mem( 'handle_forget' ); } ), 'wp_die:403:' ), true );

$GLOBALS['current'] = 1; // Student 1 with bad nonce.
$_POST              = array( 'list' => 'mastered', 'item' => 'Git commits', '_wpnonce' => 'wrong-nonce' );
ck( 'bad nonce is refused on handle_forget', 0 === strpos( run_handler( static function () { mem( 'handle_forget' ); } ), 'bad_nonce:' ), true );
ck( 'failed attempts left Git commits untouched', mem( 'get_profile', 1 )['mastered'] ?? null, array( 'Git commits' ) );

// Student 1 with valid nonce forgets "Git commits" by posting its hash.
$_POST = array( 'list' => 'mastered', 'item' => $git_hash, '_wpnonce' => wp_create_nonce( 'wpcpm_tutor_memory_forget_1' ) );
$res   = run_handler( static function () { mem( 'handle_forget' ); } );
$git_fhash = mem( 'forgotten_hash', 'Git commits' );
ck( 'valid student Forget removes the item at once, stores only a normalized hash in forgotten, and redirects back',
	array(
		0 === strpos( $res, 'redirect:' ),
		mem( 'get_profile', 1 )['mastered'] ?? null,
		in_array( $git_fhash, mem( 'get_profile', 1 )['forgotten'] ?? array(), true ),
		in_array( 'Git commits', mem( 'get_profile', 1 )['forgotten'] ?? array(), true ),
	),
	array( true, array(), true, false ) );

// Consolidation NEVER sends forgotten items to the model, and drops any returned item whose normalized key hash is forgotten!
add_turn( 1, 'recSTUDENT0000001', 'I did another git commit today.', 'Nice work on git commits!', gmdate( 'Y-m-d H:i:s', $now + 180 ) );
script(
	says(
		wp_json_encode(
			array(
				'profile' => array(
					'mastered'    => array( 'Git commits', 'git commits!', 'Git,  commits.', 'Coding standards' ),
					'shaky'       => array( 'WP-CLI commands' ),
					'preferences' => array( 'Short code examples' ),
					'blockers'    => array(),
				),
				'summary' => 'Worked on coding standards.',
			)
		)
	)
);
mem( 'consolidate' );
ck( 'consolidation never sends forgotten items to the model and drops any item whose normalized key hash is forgotten',
	array(
		has( $GLOBALS['seen'][0]['prompt'] ?? '', 'Git commits' ),
		has( $GLOBALS['seen'][0]['prompt'] ?? '', (string) $git_fhash ),
		mem( 'get_profile', 1 )['mastered'] ?? null,
		in_array( $git_fhash, mem( 'get_profile', 1 )['forgotten'] ?? array(), true ),
	),
	array( false, false, array( 'Coding standards' ), true ) );

// Forgotten list capped at 50 items.
$many_forgotten = array();
for ( $i = 1; $i <= 55; $i++ ) {
	$many_forgotten[] = mem( 'forgotten_hash', 'Forgotten item ' . $i );
}
$capped = mem( 'normalize_profile', array( 'mastered' => array(), 'shaky' => array(), 'preferences' => array(), 'blockers' => array(), 'forgotten' => $many_forgotten ) );
ck( 'forgotten list is capped at 50 items', is_array( $capped ) ? count( $capped['forgotten'] ) : -1, 50 );

// Capability and nonce checks on handle_forget_all().
$GLOBALS['current'] = 4; // Admin.
$_POST              = array( '_wpnonce' => wp_create_nonce( 'wpcpm_tutor_memory_forget_all_4' ) );
ck( 'Administrator cannot call handle_forget_all', 0 === strpos( run_handler( static function () { mem( 'handle_forget_all' ); } ), 'wp_die:403:' ), true );

$GLOBALS['current'] = 1; // Student 1 bad nonce.
$_POST              = array( '_wpnonce' => 'bad' );
ck( 'bad nonce is refused on handle_forget_all', 0 === strpos( run_handler( static function () { mem( 'handle_forget_all' ); } ), 'bad_nonce:' ), true );

// Valid Forget everything deletes profile, summaries, empties forgotten, keeps marker so next consolidation starts from that day's turns only.
fresh_tables();
$old_day = gmdate( 'Y-m-d H:i:s', $now - 3 * DAY_IN_SECONDS );
add_turn( 1, 'recSTUDENT0000001', 'Old turn about SVN from 3 days ago.', 'Here is SVN help.', $old_day );
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'SVN' ), 'shaky' => array(), 'preferences' => array(), 'blockers' => array(), 'forgotten' => array( mem( 'forgotten_hash', 'Old forgotten' ) ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', substr( $old_day, 0, 10 ), 'Old SVN summary.' );

$GLOBALS['current'] = 1;
$_POST              = array( '_wpnonce' => wp_create_nonce( 'wpcpm_tutor_memory_forget_all_1' ) );
$ask_all            = run_handler( static function () { mem( 'handle_forget_all' ); } );
ck( 'Forget everything asks first without deleting anything on the first press, with exact question',
	array(
		0 === strpos( $ask_all, 'wp_die:200:' ),
		has( $ask_all, WPCPM_Request::CONFIRMED ),
		has( $ask_all, 'Forget all the notes the AI Mentor keeps about you? This removes your saved notes and session summaries and cannot be undone. Your messages themselves are kept for 90 days.' ),
		has( $ask_all, 'Forget everything' ),
		mem( 'has_memory', 1 ),
		mem( 'get_profile', 1 )['mastered'] ?? null,
	),
	array( true, true, true, true, true, array( 'SVN' ) ) );

$_POST   = array( '_wpnonce' => wp_create_nonce( 'wpcpm_tutor_memory_forget_all_1' ), WPCPM_Request::CONFIRMED => WPCPM_Request::CONFIRMED_VALUE );
$res_all = run_handler( static function () { mem( 'handle_forget_all' ); } );
ck( 'confirmed Forget everything deletes profile, summaries, and forgotten list',
	array(
		0 === strpos( $res_all, 'redirect:' ),
		mem( 'get_profile', 1 ),
		mem( 'summaries', 1 ),
		mem( 'has_memory', 1 ),
	),
	array(
		true,
		array( 'mastered' => array(), 'shaky' => array(), 'preferences' => array(), 'blockers' => array(), 'forgotten' => array() ),
		array(),
		false,
	) );

// Without new turns after Forget everything, consolidation asks model nothing (does NOT re-read old SVN turn).
script( says( '{"profile":{"mastered":["SVN"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Old."}' ) );
mem( 'consolidate' );
ck( 'after Forget everything, old turns are not re-consolidated', count( $GLOBALS['seen'] ), 0 );

// New turn today IS consolidated, without the old SVN turn!
add_turn( 1, 'recSTUDENT0000001', 'Today I am learning Gutenberg blocks.', 'Blocks use block.json.', gmdate( 'Y-m-d H:i:s', $now ) );
script( says( '{"profile":{"mastered":["Gutenberg blocks"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Started Gutenberg blocks."}' ) );
mem( 'consolidate' );
ck( 'new turn after Forget everything is consolidated without earlier days turns',
	array(
		count( $GLOBALS['seen'] ),
		has( $GLOBALS['seen'][0]['prompt'] ?? '', 'Gutenberg blocks' ),
		has( $GLOBALS['seen'][0]['prompt'] ?? '', 'SVN' ),
		mem( 'get_profile', 1 )['mastered'] ?? null,
	),
	array( 1, true, false, array( 'Gutenberg blocks' ) ) );

echo "\n=== Administrators transcript view shows the talk, then profile and summaries, read-only ===\n";

$GLOBALS['current'] = 4;
$_GET['wpcpm_tutor_record'] = 'recSTUDENT0000001';
ob_start();
WPCPM_Tutor_Transcripts_View::render_view( WPCPM_Administrators_Dashboard::page_name() );
$transcript_html = (string) ob_get_clean();
unset( $_GET['wpcpm_tutor_record'] );

ck( 'transcript view shows the conversation first, and profile and summaries after it, read-only',
	array(
		has( $transcript_html, 'Gutenberg blocks' ),
		has( $transcript_html, 'Started Gutenberg blocks.' ),
		strpos( $transcript_html, 'Today I am learning Gutenberg blocks.' ) < strpos( $transcript_html, 'Started Gutenberg blocks.' ),
		has( $transcript_html, '<form' ),
		has( $transcript_html, 'Forget everything' ),
	),
	array( true, true, true, false, false ) );

ck( 'the notes are headed for the Administrator, not for the student, and the head leads to them',
	array(
		has( $transcript_html, '>What the AI Mentor remembers about the student</h3>' ),
		has( $transcript_html, 'Topics the student knows well' ),
		has( $transcript_html, 'Topics you know well' ),
		has( $transcript_html, '<a href="#wpcpm-tutor-memory">' ) && has( $transcript_html, 'id="wpcpm-tutor-memory"' ),
	),
	array( true, true, false, true ) );
ck( 'and none of the four speaks to the student', preg_match( '/\byou(r)?\b/i', implode( ' ', WPCPM_Tutor_Memory::headings_about() ) ), 0 );

ck( 'summary limits to three sentences and strips email, web address, and handle',
	mem( 'clean_summary', 'First sentence about @mentor-one. Second about https://example.org/x here. Third with student@example.org done. Fourth sentence dropped.' ),
	'First sentence about. Second about here. Third with done.' );

echo "\n=== Retention: 90-day purges ===\n";

fresh_tables();
$p_now = gmmktime( 12, 0, 0, 12, 7, 2026 );
// Summaries: 91 days old (goes), 90 days old (stays), 10 days old (stays).
mem( 'save_summary', 1, 'recSTUDENT0000001', gmdate( 'Y-m-d', $p_now - 91 * DAY_IN_SECONDS ), 'Old summary 91d.' );
mem( 'save_summary', 1, 'recSTUDENT0000001', gmdate( 'Y-m-d', $p_now - 90 * DAY_IN_SECONDS ), 'Boundary summary 90d.' );
mem( 'save_summary', 1, 'recSTUDENT0000001', gmdate( 'Y-m-d', $p_now - 10 * DAY_IN_SECONDS ), 'Recent summary 10d.' );

// Profiles: Student 1 has last turn 90 days ago (stays), Student 2 has last turn 91 days ago (goes).
add_turn( 1, 'recSTUDENT0000001', 'Turn at 90 days', 'Reply at 90 days', gmdate( 'Y-m-d H:i:s', $p_now - 90 * DAY_IN_SECONDS ) );
add_turn( 2, 'recSTUDENT0000002', 'Turn at 91 days', 'Reply at 91 days', gmdate( 'Y-m-d H:i:s', $p_now - 90 * DAY_IN_SECONDS - 1 ) );
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Kept profile' ), 'shaky' => array(), 'preferences' => array(), 'blockers' => array() ) );
mem( 'save_profile', 2, 'recSTUDENT0000002', array( 'mastered' => array( 'Expired profile' ), 'shaky' => array(), 'preferences' => array(), 'blockers' => array() ) );

$purged = mem( 'purge', $p_now );
ck( 'purge deletes profile 90 days after last turn and keeps profile with turn at exactly 90 days',
	array( $purged >= 2, mem( 'get_profile', 1 )['mastered'] ?? null, mem( 'get_profile', 2 )['mastered'] ?? null ),
	array( true, array( 'Kept profile' ), array() ) );
$daily_ret_rm = new ReflectionMethod( 'WPCPM_Tutor_Memory', 'purge_daily' );
if ( PHP_VERSION_ID < 80100 ) {
	$daily_ret_rm->setAccessible( true );
}
$daily_ret_rm->invoke( null, $p_now );
$s1_sums = mem( 'summaries', 1 );
ck( 'daily purge removes summaries older than 90 days and keeps 90-day boundary and newer',
	is_array( $s1_sums ) ? array_column( $s1_sums, 'body' ) : null,
	array( 'Recent summary 10d.', 'Boundary summary 90d.' ) );

// Profile consolidated 91 days ago whose transcript rows were already purged by Tutor_Store::purge().
fresh_tables();
$old_turn_time = gmdate( 'Y-m-d H:i:s', $p_now - 91 * DAY_IN_SECONDS );
add_turn( 2, 'recSTUDENT0000002', 'Old consolidated turn', 'Old reply', $old_turn_time );
script( says( '{"profile":{"mastered":["Old consolidated"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Old session."}' ) );
mem( 'consolidate' );
WPCPM_Tutor_Store::purge( $p_now );
$purged_after_store = mem( 'purge', $p_now );
ck( 'profile is still purged 90 days after last turn even if Tutor_Store::purge() already removed the turns',
	array( $purged_after_store >= 1, mem( 'get_profile', 2 )['mastered'] ?? null ),
	array( true, array() ) );

echo "\n=== Privacy: Export Personal Data, Erase Personal Data, deleted account, and uninstall ===\n";

fresh_tables();
mem(
	'save_profile',
	1,
	'recSTUDENT0000001',
	array(
		'mastered'    => array( 'Hooks & filters' ),
		'shaky'       => array( 'Compare 3 < 4' ),
		'preferences' => array( 'Short answers' ),
		'blockers'    => array( 'Test runner' ),
		'forgotten'   => array( mem( 'forgotten_hash', 'Check x < y' ) ),
	)
);
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Worked on hooks & 3 < 4.' );
mem( 'save_profile', 2, 'recSTUDENT0000002', array( 'mastered' => array( 'Student 2 topic' ), 'shaky' => array(), 'preferences' => array(), 'blockers' => array() ) );

$exporters = mem( 'register_exporter', array() );
$erasers   = mem( 'register_eraser', array() );
ck( 'exporter and eraser register under wpcpm-tutor-memory',
	array( isset( $exporters['wpcpm-tutor-memory'] ), isset( $erasers['wpcpm-tutor-memory'] ) ),
	array( true, true ) );

$exp = mem( 'export', 'student-one@example.org', 1 );
$exp_json = wp_json_encode( $exp );
ck( 'export includes profile four lists, forgotten count without text, and summaries, escaped, and excludes student 2',
	array(
		is_array( $exp ) && ! empty( $exp['done'] ),
		is_array( $exp ) && 2 === count( $exp['data'] ),
		has( $exp_json, 'Hooks &amp; filters' ),
		has( $exp_json, 'Compare 3 &lt; 4' ),
		has( $exp_json, 'Short answers' ),
		has( $exp_json, 'Test runner' ),
		has( $exp_json, 'Forgotten notes' ),
		has( $exp_json, '1 note forgotten' ),
		has( $exp_json, 'Check x' ),
		has( $exp_json, 'Worked on hooks &amp; 3 &lt; 4.' ),
		has( $exp_json, 'Student 2 topic' ),
	),
	array( true, true, true, true, true, true, true, true, false, true, false ) );

for ( $i = 0; $i < 105; $i++ ) {
	mem( 'save_summary', 2, 'recSTUDENT0000002', gmdate( 'Y-m-d', $p_now - $i * DAY_IN_SECONDS ), 'Summary day ' . $i );
}
$ep1 = mem( 'export', 'student-two@example.org', 1 );
$ep2 = mem( 'export', 'student-two@example.org', 2 );
ck( 'export pages summaries at 100 per page',
	array( count( $ep1['data'] ?? array() ), $ep1['done'] ?? null, count( $ep2['data'] ?? array() ), $ep2['done'] ?? null ),
	array( 101, false, 5, true ) );

ck( 'export for unknown email is empty and done',
	mem( 'export', 'nobody@example.org', 1 ),
	array( 'data' => array(), 'done' => true ) );

$erased = mem( 'erase', 'student-one@example.org', 1 );
ck( 'eraser deletes student 1 memory, reports items_removed true, and leaves student 2 untouched',
	array(
		$erased,
		mem( 'has_memory', 1 ),
		mem( 'get_profile', 1 )['forgotten'] ?? null,
		mem( 'get_profile', 2 )['mastered'] ?? null,
	),
	array(
		array( 'items_removed' => true, 'items_retained' => false, 'messages' => array(), 'done' => true ),
		false,
		array(),
		array( 'Student 2 topic' ),
	) );
ck( 'erasing again reports items_removed false', mem( 'erase', 'student-one@example.org', 1 )['items_removed'] ?? null, false );

// Deleted account (delete_user).
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'To be deleted' ), 'shaky' => array(), 'preferences' => array(), 'blockers' => array() ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Summary to delete.' );
mem( 'forget_account', 1 );
ck( 'forget_account() removes deleted account memory and keeps student 2',
	array( mem( 'has_memory', 1 ), mem( 'get_profile', 2 )['mastered'] ?? null ),
	array( false, array( 'Student 2 topic' ) ) );

// Uninstall.
if ( mem_ready() ) {
	update_option( WPCPM_Tutor_Memory::OPT_VERSION, 1 );
	update_option( 'wpcpm_tutor_memory_lock', (string) ( $now + 600 ) );
	update_option( 'wpcpm_tutor_memory_lock_1', (string) ( $now + 15 ) );
	mem( 'forgotten_hash', 'Trigger key creation' );
	WPCPM_Tutor_Memory::schedule();
}
mem( 'uninstall' );
ck( 'uninstall() drops the table, deletes version option, run lock, account locks, fingerprint key option, and clears consolidation cron hook',
	array(
		in_array( 'DROP TABLE IF EXISTS wp_wpcpm_tutor_memory', $GLOBALS['wpdb']->queries, true ),
		mem_ready() ? get_option( WPCPM_Tutor_Memory::OPT_VERSION, 'gone' ) : null,
		get_option( 'wpcpm_tutor_memory_lock', 'gone' ),
		get_option( 'wpcpm_tutor_memory_lock_1', 'gone' ),
		get_option( 'wpcpm_tutor_memory_key', 'gone' ),
		isset( $GLOBALS['scheduled']['wpcpm_tutor_memory_consolidate'] ),
		mem( 'exists' ),
	),
	array( true, 'gone', 'gone', 'gone', 'gone', false, false ) );

echo "\n=== Eligibility, switches, and unlisted accounts ===\n";

$base_taps = $GLOBALS['tapped'];
$GLOBALS['opts']['settings'] = array( 'tutor_accounts' => "student-one\nstudent-two", 'tutor_turns' => 30, 'tutor_memory' => true, 'handbook_enabled' => true );

fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Kept while Need help off' ) ) );
add_turn( 1, 'recSTUDENT0000001', 'Turn before Need help off', 'Reply', gmdate( 'Y-m-d H:i:s', $now ) );
$GLOBALS['opts']['settings']['handbook_enabled'] = false;
script( says( '{"profile":{"mastered":["Should not run"],"shaky":[],"preferences":[],"blockers":[]},"summary":"No."}' ) );
$q_before = count( $GLOBALS['wpdb']->queries );
ck( 'Need help? off: consolidation does nothing, makes no queries or calls, and keeps stored memory',
	array( mem( 'consolidate' ), count( $GLOBALS['seen'] ), count( $GLOBALS['wpdb']->queries ) - $q_before, mem( 'get_profile', 1 )['mastered'] ?? null ),
	array( 0, 0, 0, array( 'Kept while Need help off' ) ) );
$GLOBALS['opts']['settings']['handbook_enabled'] = true;

// The AI Mentor's own switch: no new notes and no call, and the notes there are stay, through the run and the daily purge.
$GLOBALS['opts']['settings']['tutor_on'] = false;
script( says( '{"profile":{"mastered":["Should not run"],"shaky":[],"preferences":[],"blockers":[]},"summary":"No."}' ) );
$off_run = mem( 'consolidate' );
mem( 'run_purge' );
ck( 'the AI Mentor switched off: no call, no new note, and the notes kept',
	array( $off_run, count( $GLOBALS['seen'] ), mem( 'get_profile', 1 )['mastered'] ?? null ), array( 0, 0, array( 'Kept while Need help off' ) ) );
unset( $GLOBALS['opts']['settings']['tutor_on'] );

// Whom a change of Who can use the AI Mentor would cost their notes: asked before the save, counted as the nightly run counts.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'One' ) ) );
mem( 'save_summary', 2, 'recSTUDENT0000002', '2026-12-06', 'Two.' );
$would = static function ( array $change ) { return mem( 'losing', array_merge( WPCPM_Settings::get(), $change ) ); };
ck( 'a list that leaves students out costs those who have notes theirs, and only those who may use it now',
	array( $would( array() ), $would( array( 'tutor_accounts' => 'student-two' ) ), $would( array( 'tutor_accounts' => '' ) ), $would( array( 'tutor_accounts' => '', 'tutor_open' => 'students' ) ), $would( array( 'tutor_on' => false ) ) ),
	array( array(), array( 1 ), array( 1, 2 ), array(), array() ) );
$GLOBALS['opts']['settings']['tutor_accounts'] = 'student-one';
ck( 'somebody already off the list is not counted again', $would( array( 'tutor_accounts' => '' ) ), array( 1 ) );
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";

// Unlisted account, missing user, non-student role, and student with no Students record.
fresh_tables();
make_user( 8, 'no-record-student', array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), 'no-record@example.org' );
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nmentor-one\nno-record-student";
mem( 'save_profile', 2, 'recSTUDENT0000002', array( 'mastered' => array( 'Old unlisted memory' ) ) );
mem( 'save_summary', 2, 'recSTUDENT0000002', '2026-12-06', 'Old unlisted summary.' );
add_turn( 2, 'recSTUDENT0000002', 'Unlisted student turn', 'Reply', gmdate( 'Y-m-d H:i:s', $now - 300 ) );
add_turn( 7, 'recSTUDENT0000007', 'Missing user turn', 'Reply', gmdate( 'Y-m-d H:i:s', $now - 240 ) );
add_turn( 3, 'recMENTOR00000003', 'Mentor role turn', 'Reply', gmdate( 'Y-m-d H:i:s', $now - 180 ) );
add_turn( 8, '', 'No Students record turn', 'Reply', gmdate( 'Y-m-d H:i:s', $now - 120 ) );
add_turn( 1, 'recSTUDENT0000001', 'Eligible student turn', 'Reply', gmdate( 'Y-m-d H:i:s', $now - 60 ) );
script( says( '{"profile":{"mastered":["Eligible topic"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Consolidated eligible student."}' ) );
$done_elig = mem( 'consolidate' );
ck( 'ineligible accounts are passed over with no model call, their stored memory is deleted, and only eligible student 1 is consolidated',
	array(
		$done_elig,
		count( $GLOBALS['seen'] ),
		has( $GLOBALS['seen'][0]['prompt'] ?? '', 'Eligible student turn' ),
		has( $GLOBALS['seen'][0]['prompt'] ?? '', 'Unlisted student turn' ),
		mem( 'has_memory', 2 ),
		mem( 'get_profile', 2 )['mastered'] ?? null,
		mem( 'summaries', 2 ),
		mem( 'get_profile', 1 )['mastered'] ?? null,
	),
	array( 1, 1, true, false, false, array(), array(), array( 'Eligible topic' ) ) );

// Unlisted account with stored memory and no pending turns also has its memory deleted at consolidation.
mem( 'save_profile', 2, 'recSTUDENT0000002', array( 'mastered' => array( 'Stale unlisted memory' ) ) );
mem( 'save_summary', 2, 'recSTUDENT0000002', '2026-12-06', 'Stale unlisted summary.' );
script();
mem( 'consolidate' );
ck( 'unlisted account with stored memory and no new turns loses its stored memory at the run',
	array( count( $GLOBALS['seen'] ), mem( 'has_memory', 2 ), mem( 'get_profile', 2 )['mastered'] ?? null ),
	array( 0, false, array() ) );

// Ineligible accounts with older turns never consume any of the 50 batch places.
fresh_tables();
$elig_logins = array( 'student-one' );
for ( $i = 1; $i <= 5; $i++ ) {
	$bad_uid = 400 + $i;
	add_turn( $bad_uid, sprintf( 'recBAD%011d', $i ), 'Bad user ' . $bad_uid, 'Reply', gmdate( 'Y-m-d H:i:s', $now - 7200 - $i * 60 ) );
}
for ( $i = 1; $i <= 50; $i++ ) {
	$uid   = 200 + $i;
	$login = 'elig-student-' . $uid;
	$rec   = sprintf( 'recELIG%010d', $i );
	make_user( $uid, $login, array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), $login . '@example.org' );
	$GLOBALS['records'][ $uid ] = $rec;
	$elig_logins[]              = $login;
	add_turn( $uid, $rec, 'Eligible batch ' . $uid, 'Reply', gmdate( 'Y-m-d H:i:s', $now - ( 60 - $i ) * 60 ) );
}
$GLOBALS['opts']['settings']['tutor_accounts'] = implode( "\n", $elig_logins );
$fifty_replies = array();
for ( $i = 0; $i < 55; $i++ ) {
	$fifty_replies[] = says( '{"profile":{"mastered":["Batch ok"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Batch ok."}' );
}
script( ...$fifty_replies );
ck( 'ineligible accounts with older turns do not hold any of the 50 batch places',
	array(
		mem( 'consolidate' ),
		count( $GLOBALS['seen'] ),
		mem( 'has_memory', 250 ),
		mem( 'has_memory', 401 ),
	),
	array( 50, 50, true, false ) );
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";

// Switch turned off during a model call stops further calls and writes nothing for the in-flight call.
fresh_tables();
add_turn( 1, 'recSTUDENT0000001', 'First student before switch off', 'Reply', gmdate( 'Y-m-d H:i:s', $now - 120 ) );
add_turn( 2, 'recSTUDENT0000002', 'Second student after switch off', 'Reply', gmdate( 'Y-m-d H:i:s', $now - 60 ) );
script(
	says( '{"profile":{"mastered":["Written after off"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Written after off."}' ),
	says( '{"profile":{"mastered":["Second call"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Second call."}' )
);
$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) {
	$GLOBALS['opts']['settings']['tutor_memory'] = false;
	return $reply;
};
$done_mid_off = mem( 'consolidate' );
$GLOBALS['tapped'] = $base_taps;
ck( 'turning off Remember earlier sessions mid-run writes nothing and stops further calls',
	array( $done_mid_off, count( $GLOBALS['seen'] ), mem( 'has_memory', 1 ), mem( 'has_memory', 2 ) ),
	array( 0, 1, false, false ) );
$GLOBALS['opts']['settings']['tutor_memory'] = true;

// An Administrator chats as themselves: no learner memory is written, read or drawn for them, and the turn
// is stored with no student record, so the consolidation, which reads rows by account and record, has none to read.
fresh_tables();
$GLOBALS['opts']['settings']['tutor_accounts'] = 'student-one';
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Student 1 topic' ) ) );
$q_admin_before = count( $GLOBALS['wpdb']->queries );
$admin_block    = mem( 'prompt_block', 4 );
$admin_state    = array( mem( 'is_eligible_account', 4 ), mem( 'has_memory', 4 ), mem( 'can_forget', 4 ) );
ck( 'an Administrator is not eligible for learner memory, holds none and has none in a prompt',
	array( $admin_block, $admin_state, WPCPM_Tutor::system_instruction( 0 ) === WPCPM_Tutor::system_instruction() ),
	array( '', array( false, false, false ), true ) );
$GLOBALS['current'] = 4;
$GLOBALS['script']  = array( says( 'Open Program in the side menu.' ) );
$GLOBALS['seen']    = array();
WPCPM_Tutor::turn( 4, 'Where is the program?' );
$admin_prompt = (string) ( $GLOBALS['seen'][0]['system'] ?? '' );
ck( 'an Administrator\'s turn sends no learner memory of any student and writes none',
	array( has( $admin_prompt, 'Student 1 topic' ), has( $admin_prompt, 'What you know about this student from earlier sessions' ), mem( 'has_memory', 4 ), count( WPCPM_Tutor_Store::since( 4 ) ) ),
	array( false, false, false, 2 ) );
ck( 'and the student\'s memory is untouched by it', mem( 'get_profile', 1 )['mastered'], array( 'Student 1 topic' ) );
$GLOBALS['current'] = 0;

// Unlisted account: prompt_block reads nothing (0 queries), render_card draws nothing; setting off: transcript view reads/draws no memory.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Student 1 topic' ) ) );
mem( 'save_profile', 2, 'recSTUDENT0000002', array( 'mastered' => array( 'Unlisted topic' ) ) );
add_turn( 1, 'recSTUDENT0000001', 'Student 1 question', 'Reply', gmdate( 'Y-m-d H:i:s', $now ) );
$GLOBALS['opts']['settings']['tutor_accounts'] = 'student-one';
$q_before = count( $GLOBALS['wpdb']->queries );
$unlisted_block = mem( 'prompt_block', 2 );
$unlisted_card  = WPCPM_Tutor::render_card( $GLOBALS['users'][2], $GLOBALS['users'][2], false );
ck( 'unlisted account: prompt_block reads nothing and returns empty, card draws nothing',
	array( $unlisted_block, count( $GLOBALS['wpdb']->queries ) - $q_before, $unlisted_card ),
	array( '', 0, '' ) );

$GLOBALS['opts']['settings']['tutor_memory'] = false;
$GLOBALS['current'] = 4;
$_GET['wpcpm_tutor_record'] = 'recSTUDENT0000001';
$q_mem_before = count( array_filter( $GLOBALS['wpdb']->queries, static function ( $sql ) { return has( $sql, 'wpcpm_tutor_memory' ); } ) );
ob_start();
WPCPM_Tutor_Transcripts_View::render_view( WPCPM_Administrators_Dashboard::page_name() );
$view_off_html = (string) ob_get_clean();
unset( $_GET['wpcpm_tutor_record'] );
$q_mem_after = count( array_filter( $GLOBALS['wpdb']->queries, static function ( $sql ) { return has( $sql, 'wpcpm_tutor_memory' ); } ) );
ck( 'setting off: Administrators transcript view draws no memory and runs no memory queries',
	array( has( $view_off_html, 'Student 1 topic' ), has( $view_off_html, 'What the AI Mentor remembers' ), $q_mem_after - $q_mem_before ),
	array( false, false, 0 ) );
$GLOBALS['opts']['settings']['tutor_memory']   = true;
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";

echo "\n=== Concurrency: run lock, per-account generation, rollback, and unique schema upgrade ===\n";

// Pre-held lock prevents consolidation from running and leaves the held lock intact.
fresh_tables();
add_turn( 1, 'recSTUDENT0000001', 'Turn while locked', 'Reply', gmdate( 'Y-m-d H:i:s', $now ) );
$held_token = WPCPM_Lock::take( 'wpcpm_tutor_memory_lock', 600 );
script( says( '{"profile":{"mastered":["Should not run"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Locked."}' ) );
ck( 'a run finding the lock held does nothing and keeps the lock',
	array( mem( 'consolidate' ), count( $GLOBALS['seen'] ), WPCPM_Lock::until( 'wpcpm_tutor_memory_lock' ) > 0 ),
	array( 0, 0, true ) );
WPCPM_Lock::release( 'wpcpm_tutor_memory_lock', $held_token );

// Overlapping run started during model call does nothing; outer run completes and releases lock.
fresh_tables();
add_turn( 1, 'recSTUDENT0000001', 'Overlap turn', 'Reply', gmdate( 'Y-m-d H:i:s', $now ) );
script(
	says( '{"profile":{"mastered":["Outer run"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Outer summary."}' ),
	says( '{"profile":{"mastered":["Inner run"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Inner summary."}' )
);
$inner_ran = false;
$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) use ( &$inner_ran ) {
	if ( ! $inner_ran ) {
		$inner_ran = true;
		mem( 'consolidate' );
	}
	return $reply;
};
mem( 'consolidate' );
$GLOBALS['tapped'] = $base_taps;
ck( 'overlapping consolidation run is blocked by the run lock and lock is released when done',
	array( count( $GLOBALS['seen'] ), mem( 'get_profile', 1 )['mastered'] ?? null, WPCPM_Lock::until( 'wpcpm_tutor_memory_lock' ) ),
	array( 1, array( 'Outer run' ), 0 ) );

// Forget item during model call: consolidation drops stale result, counts no try, retries on next run.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'SVN' ) ) );
add_turn( 1, 'recSTUDENT0000001', 'Discussed SVN and Filters', 'Reply', gmdate( 'Y-m-d H:i:s', $now ) );
script( says( '{"profile":{"mastered":["SVN","Filters"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Worked on filters."}' ) );
$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) {
	mem( 'forget_item', 1, 'mastered', mem( 'item_hash', 'SVN' ) );
	return $reply;
};
$done_forget_race = mem( 'consolidate' );
$GLOBALS['tapped'] = $base_taps;
$cursor_after_race = $GLOBALS['wpdb']->get_row( $GLOBALS['wpdb']->prepare( "SELECT last_turn_id, tries FROM wp_wpcpm_tutor_memory WHERE user_id = %d AND kind = 'cursor'", 1 ), ARRAY_A );
ck( 'Forget during model call drops stale result without restoring SVN and counts no try',
	array(
		$done_forget_race,
		mem( 'get_profile', 1 )['mastered'] ?? null,
		in_array( mem( 'forgotten_hash', 'SVN' ), mem( 'get_profile', 1 )['forgotten'] ?? array(), true ),
		is_array( $cursor_after_race ) ? (int) $cursor_after_race['tries'] : 0,
	),
	array( 0, array(), true, 0 ) );

// Earlier turns before Forget are skipped by the advanced cursor; a new turn after Forget keeps SVN dropped while storing Filters.
script( says( '{"profile":{"mastered":["SVN","Filters"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Worked on filters."}' ) );
mem( 'consolidate' );
$calls_before_new_turn = count( $GLOBALS['seen'] );
add_turn( 1, 'recSTUDENT0000001', 'Later practice on Filters', 'Reply on filters', gmdate( 'Y-m-d H:i:s', $now + 60 ) );
script( says( '{"profile":{"mastered":["SVN","Filters"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Worked on filters."}' ) );
mem( 'consolidate' );
ck( 'next run after Forget race skips pre-Forget turns and consolidates new turns while keeping SVN dropped',
	array( $calls_before_new_turn, count( $GLOBALS['seen'] ), mem( 'get_profile', 1 )['mastered'] ?? null ),
	array( 0, 1, array( 'Filters' ) ) );

// Forget everything during model call: consolidation drops stale result and keeps reset cursor.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Secret topic' ) ) );
add_turn( 1, 'recSTUDENT0000001', 'Old turn', 'Reply', gmdate( 'Y-m-d H:i:s', $now - 3600 ) );
script( says( '{"profile":{"mastered":["Secret topic"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Restored secret."}' ) );
$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) use ( $now ) {
	add_turn( 1, 'recSTUDENT0000001', 'Later turn during call', 'Reply', gmdate( 'Y-m-d H:i:s', $now ) );
	mem( 'forget_all', 1 );
	return $reply;
};
mem( 'consolidate' );
$GLOBALS['tapped'] = $base_taps;
$cursor_after_fa = $GLOBALS['wpdb']->get_row( $GLOBALS['wpdb']->prepare( "SELECT last_turn_id, tries FROM wp_wpcpm_tutor_memory WHERE user_id = %d AND kind = 'cursor'", 1 ), ARRAY_A );
ck( 'Forget everything during model call is not undone by the stale reply',
	array( mem( 'has_memory', 1 ), mem( 'summaries', 1 ), (int) ( $cursor_after_fa['last_turn_id'] ?? 0 ) ),
	array( false, array(), 4 ) );

// Privacy erasure during model call (even when student had no prior memory rows!) drops stale result.
fresh_tables();
add_turn( 1, 'recSTUDENT0000001', 'Turn to erase', 'Reply', gmdate( 'Y-m-d H:i:s', $now ) );
script( says( '{"profile":{"mastered":["Erased topic"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Should not write."}' ) );
$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) {
	WPCPM_Tutor_Store::erase( 'student-one@example.org' );
	mem( 'erase', 'student-one@example.org' );
	return $reply;
};
mem( 'consolidate' );
$GLOBALS['tapped'] = $base_taps;
ck( 'privacy erasure during model call prevents stale consolidation write even with no prior rows',
	array( mem( 'has_memory', 1 ), mem( 'get_profile', 1 )['mastered'] ?? null ),
	array( false, array() ) );

// Account unlisted during model call: stale result dropped and stored memory deleted.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Before unlist' ) ) );
add_turn( 1, 'recSTUDENT0000001', 'Turn before unlist', 'Reply', gmdate( 'Y-m-d H:i:s', $now ) );
script( says( '{"profile":{"mastered":["After unlist"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Should not store."}' ) );
$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) {
	$GLOBALS['opts']['settings']['tutor_accounts'] = 'student-two';
	return $reply;
};
mem( 'consolidate' );
$GLOBALS['tapped'] = $base_taps;
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";
ck( 'account unlisted during model call drops stale result and deletes its stored memory',
	array( mem( 'has_memory', 1 ), mem( 'get_profile', 1 )['mastered'] ?? null ),
	array( false, array() ) );

// Daily purge during model call bumps generation so stale consolidation is dropped.
fresh_tables();
mem( 'save_summary', 1, 'recSTUDENT0000001', gmdate( 'Y-m-d', $now - 95 * DAY_IN_SECONDS ), 'Expired summary.' );
add_turn( 1, 'recSTUDENT0000001', 'Recent turn', 'Reply', gmdate( 'Y-m-d H:i:s', $now ) );
script( says( '{"profile":{"mastered":["After purge"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Should wait."}' ) );
$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) use ( $now, $daily_ret_rm ) {
	$daily_ret_rm->invoke( null, $now );
	return $reply;
};
mem( 'consolidate' );
$GLOBALS['tapped'] = $base_taps;
ck( 'daily purge during model call bumps generation and drops stale consolidation result without counting a try',
	array( mem( 'has_memory', 1 ), mem( 'get_profile', 1 )['mastered'] ?? null ),
	array( false, array() ) );

// Failed write rollback: profile failure, summary failure, and cursor failure each leave nothing changed and cursor unmoved.
class WPCPM_Fail_Write_Wpdb extends WPCPM_Memory_Test_Wpdb {
	public $fail_kind = '';
	public function insert( $table, array $data, $format = null ) {
		if ( '' !== $this->fail_kind && isset( $data['kind'] ) && $this->fail_kind === $data['kind'] ) {
			$this->last_error = 'simulated insert failure';
			return false;
		}
		return parent::insert( $table, $data, $format );
	}
	public function query( $sql ) {
		if ( '' !== $this->fail_kind && false !== strpos( (string) $sql, 'UPDATE wp_wpcpm_tutor_memory' ) && false !== strpos( (string) $sql, "kind = '" . $this->fail_kind . "'" ) ) {
			$this->last_error = 'simulated update failure';
			return false;
		}
		return parent::query( $sql );
	}
}
$saved_wpdb      = $GLOBALS['wpdb'];
$fail_wpdb       = new WPCPM_Fail_Write_Wpdb();
$GLOBALS['wpdb'] = $fail_wpdb;

foreach ( array( 'profile', 'summary', 'cursor' ) as $fail_kind ) {
	fresh_tables();
	$fail_wpdb->fail_kind = '';
	mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Prior topic' ) ) );
	mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Prior summary.' );
	add_turn( 1, 'recSTUDENT0000001', 'New turn', 'Reply', '2026-12-06 14:00:00' );
	$fail_wpdb->fail_kind = $fail_kind;
	script( says( '{"profile":{"mastered":["Changed topic"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Changed summary."}' ) );
	$done_fail = mem( 'consolidate' );
	$fail_wpdb->fail_kind = '';
	$cur_fail = $GLOBALS['wpdb']->get_row( $GLOBALS['wpdb']->prepare( "SELECT last_turn_id FROM wp_wpcpm_tutor_memory WHERE user_id = %d AND kind = 'cursor'", 1 ), ARRAY_A );
	ck( 'failed ' . $fail_kind . ' write rolls back all changes and keeps cursor unchanged',
		array(
			$done_fail,
			mem( 'get_profile', 1 )['mastered'] ?? null,
			mem( 'latest_summary', 1 )['body'] ?? null,
			is_array( $cur_fail ) ? (int) $cur_fail['last_turn_id'] : 0,
		),
		array( 0, array( 'Prior topic' ), 'Prior summary.', 0 ) );
}
$GLOBALS['wpdb'] = $saved_wpdb;

// Version 1 table has the unique key from the start, with no v2 migration or legacy plain-text forgotten handling.
fresh_tables();
$GLOBALS['wpdb']->insert( WPCPM_Tutor_Memory::table(), array( 'user_id' => 1, 'student_record' => 'recSTUDENT0000001', 'kind' => 'profile', 'day' => '', 'body' => '{"mastered":["First row"]}', 'last_turn_id' => 0, 'tries' => 0, 'failed_turn_id' => 0, 'updated_at' => '2026-12-06 10:00:00' ) );
$dup_insert = $GLOBALS['wpdb']->insert( WPCPM_Tutor_Memory::table(), array( 'user_id' => 1, 'student_record' => 'recSTUDENT0000001', 'kind' => 'profile', 'day' => '', 'body' => '{"mastered":["Second row"]}', 'last_turn_id' => 0, 'tries' => 0, 'failed_turn_id' => 0, 'updated_at' => '2026-12-07 10:00:00' ) );
$legacy_forgotten = mem( 'normalize_profile', array( 'mastered' => array( 'Hooks' ), 'forgotten' => array( 'Plain text forgotten entry' ) ) );
ck( 'schema stays at version 1 with unique key, no migrate_to_v2, and plain-text forgotten entries are dropped',
	array(
		WPCPM_Tutor_Memory::SCHEMA_VERSION,
		method_exists( 'WPCPM_Tutor_Memory', 'migrate_to_v2' ),
		defined( 'WPCPM_Tutor_Memory::META_GEN' ),
		method_exists( 'WPCPM_Tutor_Memory', 'restore_row' ),
		$dup_insert,
		$legacy_forgotten['forgotten'] ?? null,
	),
	array( 1, false, false, false, false, array() ) );

echo "\n=== Fixed batch tries, per-day bounded batches, and strict model response validation ===\n";

// Tries are counted on a fixed batch; new turns never reset the count; after 3 failures only that batch is passed over.
fresh_tables();
$tries_trace = array();
for ( $run = 1; $run <= 4; $run++ ) {
	add_turn( 1, 'recSTUDENT0000001', 'Day ' . $run . ' question', 'Day ' . $run . ' reply', '2026-12-0' . $run . ' 12:00:00' );
	script( new WP_Error( 'model_error', 'failed' ) );
	mem( 'consolidate' );
	$c = $GLOBALS['wpdb']->get_row( "SELECT last_turn_id, tries, failed_turn_id FROM wp_wpcpm_tutor_memory WHERE user_id = 1 AND kind = 'cursor'", ARRAY_A );
	$tries_trace[] = array(
		'run'        => $run,
		'last'       => (int) ( $c['last_turn_id'] ?? 0 ),
		'tries'      => (int) ( $c['tries'] ?? 0 ),
		'frozen'     => (int) ( $c['failed_turn_id'] ?? 0 ),
		'has_day1'   => has( $GLOBALS['seen'][0]['prompt'] ?? '', 'Day 1 question' ),
		'has_day2'   => has( $GLOBALS['seen'][0]['prompt'] ?? '', 'Day 2 question' ),
	);
}
ck( 'new turns do not reset tries: runs 1-3 retry exact Day 1 batch, run 3 passes over Day 1 only, run 4 starts Day 2',
	$tries_trace,
	array(
		array( 'run' => 1, 'last' => 0, 'tries' => 1, 'frozen' => 2, 'has_day1' => true, 'has_day2' => false ),
		array( 'run' => 2, 'last' => 0, 'tries' => 2, 'frozen' => 2, 'has_day1' => true, 'has_day2' => false ),
		array( 'run' => 3, 'last' => 2, 'tries' => 0, 'frozen' => 0, 'has_day1' => true, 'has_day2' => false ),
		array( 'run' => 4, 'last' => 2, 'tries' => 1, 'frozen' => 4, 'has_day1' => false, 'has_day2' => true ),
	) );

// Multi-day backlog produces one summary per UTC day, oldest day first.
fresh_tables();
add_turn( 1, 'recSTUDENT0000001', 'Dec 5 hooks question', 'Dec 5 reply', '2026-12-05 12:00:00' );
add_turn( 1, 'recSTUDENT0000001', 'Dec 6 blocks question', 'Dec 6 reply', '2026-12-06 12:00:00' );
script( says( '{"profile":{"mastered":["Hooks"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Practiced hooks."}' ) );
mem( 'consolidate' );
$after_day1_days = array_column( mem( 'summaries', 1 ), 'day' );
$day1_prompt     = $GLOBALS['seen'][0]['prompt'] ?? '';
script( says( '{"profile":{"mastered":["Hooks","Blocks"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Practiced blocks."}' ) );
mem( 'consolidate' );
$after_day2_days = array_column( mem( 'summaries', 1 ), 'day' );
$day2_prompt     = $GLOBALS['seen'][0]['prompt'] ?? '';
ck( 'backlog spanning two UTC days processes oldest day first and creates one summary per chat day',
	array(
		$after_day1_days,
		has( $day1_prompt, 'Dec 5 hooks question' ),
		has( $day1_prompt, 'Dec 6 blocks question' ),
		$after_day2_days,
		has( $day2_prompt, 'Dec 6 blocks question' ),
		has( $day2_prompt, 'Dec 5 hooks question' ),
	),
	array( array( '2026-12-05' ), true, false, array( '2026-12-06', '2026-12-05' ), true, false ) );

// Long single-day transcript is bounded chronologically without silent truncation, and extends the day's one summary row.
fresh_tables();
add_turn( 1, 'recSTUDENT0000001', 'EARLY_TOPIC_MUST_SURVIVE', 'First reply', '2026-12-06 10:00:00' );
for ( $i = 0; $i < 25; $i++ ) {
	add_turn( 1, 'recSTUDENT0000001', 'PART_' . $i . '_' . str_repeat( 'x', 1100 ), 'Later reply ' . $i, '2026-12-06 12:00:00' );
}
$long_max_id = (int) $GLOBALS['wpdb']->get_var( 'SELECT MAX(id) FROM wp_wpcpm_tutor_turns' );
script( says( '{"profile":{"mastered":["Early topic"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Covered early topic."}' ) );
mem( 'consolidate' );
$long_c1       = (int) $GLOBALS['wpdb']->get_var( "SELECT last_turn_id FROM wp_wpcpm_tutor_memory WHERE user_id = 1 AND kind = 'cursor'" );
$long_p1       = $GLOBALS['seen'][0]['prompt'] ?? '';
script( says( '{"profile":{"mastered":["Early topic","Later topic"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Covered early topic. Finished later exercises."}' ) );
mem( 'consolidate' );
$long_c2       = (int) $GLOBALS['wpdb']->get_var( "SELECT last_turn_id FROM wp_wpcpm_tutor_memory WHERE user_id = 1 AND kind = 'cursor'" );
$long_p2       = $GLOBALS['seen'][0]['prompt'] ?? '';
$long_sums     = mem( 'summaries', 1 );
ck( 'long single-day transcript keeps early turns first, leaves overflow for next run, hands existing summary to model, and keeps one summary row',
	array(
		has( $long_p1, 'EARLY_TOPIC_MUST_SURVIVE' ),
		$long_c1 > 0 && $long_c1 < $long_max_id,
		count( $GLOBALS['seen'] ),
		has( $long_p2, 'PART_24_' ),
		has( $long_p2, 'EARLY_TOPIC_MUST_SURVIVE' ),
		has( $long_p2, 'Covered early topic.' ),
		$long_c2 === $long_max_id,
		count( $long_sums ),
		has( $long_sums[0]['body'] ?? '', 'Covered early topic.' ),
		has( $long_sums[0]['body'] ?? '', 'Finished later exercises.' ),
	),
	array( true, true, 1, true, false, true, true, 1, true, true ) );

// Strict validation of model reply: numbers, null, booleans, objects in lists, or objects instead of lists are rejected.
$bad_payloads = array(
	'number in list'      => '{"profile":{"mastered":[123],"shaky":[],"preferences":[],"blockers":[]},"summary":"Bad."}',
	'null in list'        => '{"profile":{"mastered":[],"shaky":[null],"preferences":[],"blockers":[]},"summary":"Bad."}',
	'boolean in list'     => '{"profile":{"mastered":[],"shaky":[],"preferences":[false],"blockers":[]},"summary":"Bad."}',
	'object in list'      => '{"profile":{"mastered":[],"shaky":[],"preferences":[],"blockers":[{}]},"summary":"Bad."}',
	'empty object list'   => '{"profile":{"mastered":{},"shaky":[],"preferences":[],"blockers":[]},"summary":"Bad."}',
	'keyed object list'   => '{"profile":{"mastered":{"0":"Hooks"},"shaky":[],"preferences":[],"blockers":[]},"summary":"Bad."}',
	'array profile'       => '{"profile":[],"summary":"Bad."}',
);
foreach ( $bad_payloads as $label => $payload ) {
	fresh_tables();
	mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Valid topic' ) ) );
	add_turn( 1, 'recSTUDENT0000001', 'Question', 'Reply', '2026-12-06 12:00:00' );
	script( says( $payload ) );
	$done_bad = mem( 'consolidate' );
	$c_bad    = $GLOBALS['wpdb']->get_row( "SELECT last_turn_id, tries FROM wp_wpcpm_tutor_memory WHERE user_id = 1 AND kind = 'cursor'", ARRAY_A );
	ck( 'invalid model answer rejected (' . $label . ') without changing valid profile',
		array( $done_bad, mem( 'get_profile', 1 )['mastered'] ?? null, (int) ( $c_bad['last_turn_id'] ?? 0 ), (int) ( $c_bad['tries'] ?? 0 ) ),
		array( 0, array( 'Valid topic' ), 0, 1 ) );
}

echo "\n=== Expanded filter: entities, look-alikes, bare domains, spelled forms, handles, phones, and student identity ===\n";

ck( 'entities, look-alike at/dots, bare domains, host+path, spelled forms, handles after period, and phone numbers are stripped or dropped',
	array(
		mem( 'clean_item', 'student&#64;example.org' ),
		mem( 'clean_item', 'https&#58;//example.org/private' ),
		mem( 'clean_item', "jan.kowalski\u{FF20}example.org" ),
		mem( 'clean_item', "jan.kowalski\u{FE6B}example.org" ),
		mem( 'clean_item', "www\u{FF0E}example\u{FF0E}org" ),
		mem( 'clean_item', "www\u{3002}example\u{3002}org" ),
		mem( 'clean_item', 'profiles.wordpress.org/student-one' ),
		mem( 'clean_item', 'github.com/student-one' ),
		mem( 'clean_item', 'Read example.org/wiki/hooks first' ),
		mem( 'clean_item', 'Portfolio at student-one.example.org' ),
		mem( 'clean_item', 'Email jan.kowalski (at) example (dot) org' ),
		mem( 'clean_item', 'Email jan.kowalski[at]example.org' ),
		mem( 'clean_item', 'example[.]org/path' ),
		mem( 'clean_item', 'profile.@learner' ),
		mem( 'clean_item', '@learner@example.org' ),
		mem( 'clean_item', "Works with \u{FF20}student-one on patches" ),
		mem( 'clean_item', 'Call +48 600 123 456 after class' ),
		mem( 'clean_item', 'Call 600-123-456' ),
		mem( 'clean_item', 'Phone (555) 123-4567 today' ),
		mem( 'clean_item', 'Uses block.json and functions.php in WordPress 6.5' ),
	),
	array(
		'',
		'',
		'',
		'',
		'',
		'',
		'',
		'',
		'Read first',
		'Portfolio at',
		'Email',
		'Email',
		'',
		'profile.',
		'',
		'Works with on patches',
		'Call after class',
		'Call',
		'Phone today',
		'Uses block.json and functions.php in WordPress 6.5',
	) );

// Student identity tokens: login, display name, first name, last name, institution name (case-insensitive).
fresh_tables();
$u1 = $GLOBALS['users'][1];
$saved_u1 = array( $u1->display_name, $u1->first_name, $u1->last_name );
$u1->display_name = 'Ada Example';
$u1->first_name   = 'Ada';
$u1->last_name    = 'Example';
update_user_meta( 1, 'first_name', 'Ada' );
update_user_meta( 1, 'last_name', 'Example' );
update_user_meta( 1, 'wpcpm_student_program', array( 'institution' => 'recINST0000000001' ) );
$GLOBALS['inst_names']['recINST0000000001'] = 'Example Institute';
mem(
	'save_profile',
	1,
	'recSTUDENT0000001',
	array(
		'mastered' => array(
			'Account student-one understands hooks',
			'STUDENT-ONE likes blocks',
			'Ada Example mastered Git',
			'Prefers pairing with ada on CSS',
			'Waiting on example review',
			'Studies at example institute',
			'Custom block registration',
		),
	)
);
ck( 'items containing student login, display name, first/last name, or institution name are dropped without regard to case',
	mem( 'get_profile', 1 )['mastered'] ?? null,
	array( 'Custom block registration' ) );

// Short first name under 3 letters ("Ed") is matched only inside the full name phrase, never alone; 3-letter name ("Ada") matches whole words only.
$u1->display_name = 'Ed Example';
$u1->first_name   = 'Ed';
update_user_meta( 1, 'first_name', 'Ed' );
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Mastered block markup', 'Ed Example prefers short notes' ) ) );
ck( 'short first name under 3 letters matches inside full name phrase and does not drop Mastered',
	mem( 'get_profile', 1 )['mastered'] ?? null,
	array( 'Mastered block markup' ) );

$u1->display_name = 'Ada Test';
$u1->first_name   = 'Ada';
$u1->last_name    = 'Test';
update_user_meta( 1, 'first_name', 'Ada' );
update_user_meta( 1, 'last_name', 'Test' );
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Adapter pattern basics', 'Ada prefers short notes' ) ) );
ck( 'three-letter first name matches whole words only and does not drop Adapter',
	mem( 'get_profile', 1 )['mastered'] ?? null,
	array( 'Adapter pattern basics' ) );

list( $u1->display_name, $u1->first_name, $u1->last_name ) = $saved_u1;
delete_user_meta( 1, 'first_name' );
delete_user_meta( 1, 'last_name' );
delete_user_meta( 1, 'wpcpm_student_program' );

echo "\n=== Forget on special characters, multi-account transcript view, and isolation/escaping checks ===\n";

// Forget works on items with ampersands, angle brackets, ZWJ emoji, and soft hyphens via item hash.
fresh_tables();
$special_items = array(
	'Escaping & esc_html',
	'Compare 3 < 4',
	"Pair programming \u{1F469}\u{200D}\u{1F4BB}",
	"Soft\u{00AD}hyphen topic",
);
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => $special_items ) );
foreach ( mem( 'get_profile', 1 )['mastered'] as $s_item ) {
	$GLOBALS['current'] = 1;
	$_POST = array( 'list' => 'mastered', 'item' => mem( 'item_hash', $s_item ), '_wpnonce' => wp_create_nonce( 'wpcpm_tutor_memory_forget_1' ) );
	run_handler( static function () { mem( 'handle_forget' ); } );
}
ck( 'Forget removes items with ampersands, comparisons, ZWJ emoji, and soft hyphens',
	mem( 'get_profile', 1 )['mastered'] ?? null,
	array() );

// Multi-account transcript view: when two accounts share one record, both accounts memory is shown.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Account one topic' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-05', 'Account one summary.' );
mem( 'save_profile', 2, 'recSTUDENT0000001', array( 'mastered' => array( 'Account two topic' ) ) );
mem( 'save_summary', 2, 'recSTUDENT0000001', '2026-12-06', 'Account two summary.' );
add_turn( 1, 'recSTUDENT0000001', 'Turn from account 1', 'Reply 1', '2026-12-05 12:00:00' );
add_turn( 2, 'recSTUDENT0000001', 'Turn from account 2', 'Reply 2', '2026-12-06 12:00:00' );
$GLOBALS['current'] = 4;
$_GET['wpcpm_tutor_record'] = 'recSTUDENT0000001';
ob_start();
WPCPM_Tutor_Transcripts_View::render_view( WPCPM_Administrators_Dashboard::page_name() );
$shared_html = (string) ob_get_clean();
unset( $_GET['wpcpm_tutor_record'] );
ck( 'transcript view shows each account memory when two accounts share one record',
	array(
		has( $shared_html, 'Account one topic' ),
		has( $shared_html, 'Account one summary.' ),
		has( $shared_html, 'Account two topic' ),
		has( $shared_html, 'Account two summary.' ),
	),
	array( true, true, true, true ) );

// Isolation check: consolidation reads only the target student turns even when student 2 has turns too.
fresh_tables();
add_turn( 1, 'recSTUDENT0000001', 'Student 1 exclusive topic', 'Reply 1', '2026-12-06 10:00:00' );
add_turn( 2, 'recSTUDENT0000002', 'Student 2 private secret', 'Reply 2', '2026-12-06 11:00:00' );
script(
	says( '{"profile":{"mastered":["S1"],"shaky":[],"preferences":[],"blockers":[]},"summary":"S1 summary."}' ),
	says( '{"profile":{"mastered":["S2"],"shaky":[],"preferences":[],"blockers":[]},"summary":"S2 summary."}' )
);
mem( 'consolidate' );
ck( 'consolidation isolates turns per student when a higher-ID student also has pending turns',
	array(
		has( $GLOBALS['seen'][0]['prompt'] ?? '', 'Student 1 exclusive topic' ),
		has( $GLOBALS['seen'][0]['prompt'] ?? '', 'Student 2 private secret' ),
		has( $GLOBALS['seen'][1]['prompt'] ?? '', 'Student 2 private secret' ),
	),
	array( true, false, true ) );

// Isolation check: Forget everything deletes only student 1 even when student 2 has profile and summary.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'S1 forget me' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'S1 summary.' );
mem( 'save_profile', 2, 'recSTUDENT0000002', array( 'mastered' => array( 'S2 keep me' ) ) );
mem( 'save_summary', 2, 'recSTUDENT0000002', '2026-12-06', 'S2 keep summary.' );
mem( 'forget_all', 1 );
ck( 'Forget everything leaves a higher-ID student profile and summary intact',
	array(
		mem( 'has_memory', 1 ),
		mem( 'get_profile', 2 )['mastered'] ?? null,
		mem( 'latest_summary', 2 )['body'] ?? null,
	),
	array( false, array( 'S2 keep me' ), 'S2 keep summary.' ) );

// Isolation check: export summary page reads only student 1 when student 2 also has summaries.
fresh_tables();
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Student 1 exported summary.' );
mem( 'save_summary', 2, 'recSTUDENT0000002', '2026-12-06', 'Student 2 private exported summary.' );
$iso_exp      = mem( 'export', 'student-one@example.org', 1 );
$iso_exp_json = wp_json_encode( $iso_exp );
ck( 'export summary page isolates student 1 from a higher-ID student who also has summaries',
	array(
		count( $iso_exp['data'] ?? array() ),
		has( $iso_exp_json, 'Student 1 exported summary.' ),
		has( $iso_exp_json, 'Student 2 private exported summary.' ),
	),
	array( 1, true, false ) );

// Escaping checks: items with angle brackets and ampersands are escaped on the card and in the transcript view.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Compare 3 < 4 & 5 > 2' ) ) );
add_turn( 1, 'recSTUDENT0000001', 'Comparison turn', 'Reply', '2026-12-06 12:00:00' );
$esc_card = WPCPM_Tutor::render_card( $GLOBALS['users'][1], $GLOBALS['users'][1], false );
$GLOBALS['current'] = 4;
$_GET['wpcpm_tutor_record'] = 'recSTUDENT0000001';
ob_start();
WPCPM_Tutor_Transcripts_View::render_view( WPCPM_Administrators_Dashboard::page_name() );
$esc_view = (string) ob_get_clean();
unset( $_GET['wpcpm_tutor_record'] );
ck( 'items on the card and in the Administrators transcript view are escaped with esc_html',
	array(
		has( $esc_card, 'Compare 3 &lt; 4 &amp; 5 &gt; 2' ),
		has( $esc_card, 'Compare 3 < 4' ),
		has( $esc_view, 'Compare 3 &lt; 4 &amp; 5 &gt; 2' ),
		has( $esc_view, 'Compare 3 < 4' ),
	),
	array( true, false, true, false ) );

// Non-ASCII handle check: handles containing non-ASCII letters are stripped completely.
ck( 'non-ASCII handles are stripped completely',
	array(
		mem( 'clean_item', "Works with @studentka-\u{017C}aneta on patches" ),
		mem( 'clean_item', "Works with @\u{017C}\u{00F3}\u{0142}\u{0107} on blocks" ),
	),
	array( 'Works with on patches', 'Works with on blocks' ) );

// Same-day Forget everything advances cursor so earlier turns on the same UTC day are never re-read.
fresh_tables();
add_turn( 1, 'recSTUDENT0000001', 'Morning secret same UTC day', 'Reply', gmdate( 'Y-m-d H:i:s', $now - 3600 ) );
mem( 'forget_all', 1 );
add_turn( 1, 'recSTUDENT0000001', 'Afternoon topic same UTC day', 'Reply', gmdate( 'Y-m-d H:i:s', $now + 60 ) );
script( says( '{"profile":{"mastered":["Afternoon"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Afternoon session."}' ) );
mem( 'consolidate' );
ck( 'Forget everything advances cursor so earlier turns from the same UTC day are never re-read',
	array(
		count( $GLOBALS['seen'] ),
		has( $GLOBALS['seen'][0]['prompt'] ?? '', 'Afternoon topic same UTC day' ),
		has( $GLOBALS['seen'][0]['prompt'] ?? '', 'Morning secret same UTC day' ),
	),
	array( 1, true, false ) );

echo "\n=== Account locks, cursor generation, and SQLite transactions ===\n";

// SQLite stand-in models START TRANSACTION, ROLLBACK, and COMMIT.
fresh_tables();
$tx_begin = $GLOBALS['wpdb']->query( 'START TRANSACTION' );
$GLOBALS['wpdb']->insert(
	WPCPM_Tutor_Memory::table(),
	array( 'user_id' => 1, 'student_record' => 'recSTUDENT0000001', 'kind' => 'profile', 'day' => '', 'body' => '{"mastered":["Rolled back"]}', 'last_turn_id' => 0, 'tries' => 0, 'failed_turn_id' => 0, 'updated_at' => '2026-12-07 12:00:00' )
);
$tx_rollback = $GLOBALS['wpdb']->query( 'ROLLBACK' );
$after_rb    = (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM wp_wpcpm_tutor_memory WHERE user_id = 1 AND kind = 'profile'" );
$tx_begin2   = $GLOBALS['wpdb']->query( 'START TRANSACTION' );
$GLOBALS['wpdb']->insert(
	WPCPM_Tutor_Memory::table(),
	array( 'user_id' => 1, 'student_record' => 'recSTUDENT0000001', 'kind' => 'profile', 'day' => '', 'body' => '{"mastered":["Committed"]}', 'last_turn_id' => 0, 'tries' => 0, 'failed_turn_id' => 0, 'updated_at' => '2026-12-07 12:00:00' )
);
$tx_commit = $GLOBALS['wpdb']->query( 'COMMIT' );
$after_cm  = (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM wp_wpcpm_tutor_memory WHERE user_id = 1 AND kind = 'profile'" );
ck( 'SQLite stand-in models START TRANSACTION, ROLLBACK, and COMMIT',
	array( false !== $tx_begin, false !== $tx_rollback, $after_rb, false !== $tx_begin2, false !== $tx_commit, $after_cm ),
	array( true, true, 0, true, true, 1 ) );

// Generation lives in the cursor row, not in user meta, and advances with each committed write.
fresh_tables();
$GLOBALS['umeta'][1] = array();
$g0 = mem( 'generation', 1 );
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Topic A' ) ) );
$g1 = mem( 'generation', 1 );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Summary A.' );
$g2 = mem( 'generation', 1 );
$cur_gen_row = $GLOBALS['wpdb']->get_row( "SELECT body FROM wp_wpcpm_tutor_memory WHERE user_id = 1 AND kind = 'cursor' AND day = ''", ARRAY_A );
$cur_gen_dec = is_array( $cur_gen_row ) ? json_decode( (string) $cur_gen_row['body'], true ) : array();
ck( 'generation lives in the cursor row body, advances by one per write, and writes no user meta',
	array( $g0, $g1, $g2, (int) ( $cur_gen_dec['generation'] ?? -1 ), $GLOBALS['umeta'][1] ),
	array( 0, 1, 2, 2, array() ) );

// Model call is never made under the per-account lock, and per-account lock is released on finish.
fresh_tables();
add_turn( 1, 'recSTUDENT0000001', 'Lock timing turn', 'Reply', '2026-12-06 12:00:00' );
script( says( '{"profile":{"mastered":["Hooks"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Worked on hooks."}' ) );
$lock_during_call = -1;
$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) use ( &$lock_during_call ) {
	$lock_during_call = WPCPM_Lock::until( 'wpcpm_tutor_memory_lock_1' );
	return $reply;
};
mem( 'consolidate' );
$GLOBALS['tapped'] = $base_taps;
ck( 'account lock is not held during the model call and is released after commit',
	array( $lock_during_call, WPCPM_Lock::until( 'wpcpm_tutor_memory_lock_1' ), mem( 'get_profile', 1 )['mastered'] ?? null ),
	array( 0, 0, array( 'Hooks' ) ) );

// Forget and Forget everything wait briefly and retry when the account lock is held; if still held they answer try again in a minute and change nothing.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Keep while locked' ) ) );
$acc_lock = WPCPM_Lock::take( 'wpcpm_tutor_memory_lock_1', 15 );
$GLOBALS['current'] = 1;
$_POST = array( 'list' => 'mastered', 'item' => mem( 'item_hash', 'Keep while locked' ), '_wpnonce' => wp_create_nonce( 'wpcpm_tutor_memory_forget_1' ) );
$busy_forget = run_handler( static function () { mem( 'handle_forget' ); } );
$_POST = array( '_wpnonce' => wp_create_nonce( 'wpcpm_tutor_memory_forget_all_1' ), WPCPM_Request::CONFIRMED => WPCPM_Request::CONFIRMED_VALUE );
$busy_forget_all = run_handler( static function () { mem( 'handle_forget_all' ); } );
WPCPM_Lock::release( 'wpcpm_tutor_memory_lock_1', $acc_lock );
ck( 'Forget and Forget everything answer try again in a minute and change nothing when the account lock stays held',
	array(
		0 === strpos( $busy_forget, 'wp_die:503:' ) && has( strtolower( $busy_forget ), 'try again in a minute' ),
		0 === strpos( $busy_forget_all, 'wp_die:503:' ) && has( strtolower( $busy_forget_all ), 'try again in a minute' ),
		mem( 'get_profile', 1 )['mastered'] ?? null,
	),
	array( true, true, array( 'Keep while locked' ) ) );

// Writer retries when the account lock clears after the first attempt.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Retry forget me' ) ) );
$retry_lock = WPCPM_Lock::take( 'wpcpm_tutor_memory_lock_1', 15 );
$lock_polls = 0;
$GLOBALS['wpdb']->after = static function ( $op, $arg, $res ) use ( &$lock_polls, $retry_lock ) {
	if ( 'query' === $op && has( $arg, 'wpcpm_tutor_memory_lock_1' ) && has( $arg, 'INSERT IGNORE' ) ) {
		++$lock_polls;
		if ( 1 === $lock_polls ) {
			WPCPM_Lock::release( 'wpcpm_tutor_memory_lock_1', $retry_lock );
		}
	}
};
$retried_ok = mem( 'forget_item', 1, 'mastered', mem( 'item_hash', 'Retry forget me' ) );
$GLOBALS['wpdb']->after = null;
ck( 'writer waits and retries taking the account lock when it clears shortly',
	array( $retried_ok, $lock_polls >= 2, mem( 'get_profile', 1 )['mastered'] ?? null, WPCPM_Lock::until( 'wpcpm_tutor_memory_lock_1' ) ),
	array( true, true, array(), 0 ) );

// Interruption (Error) between writes inside commit rolls back completely and releases both locks.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Prior topic' ) ) );
$gen_before_err = mem( 'generation', 1 );
add_turn( 1, 'recSTUDENT0000001', 'New turn', 'Reply', '2026-12-06 12:00:00' );
script( says( '{"profile":{"mastered":["Changed topic"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Changed summary."}' ) );
$GLOBALS['wpdb']->before = static function ( $op, $arg ) {
	if ( 'insert' === $op && ( $arg['kind'] ?? '' ) === 'summary' ) {
		throw new Error( 'simulated interruption between writes' );
	}
};
$done_err = -1;
$err_escaped = '';
try {
	$done_err = mem( 'consolidate' );
} catch ( \Throwable $e ) {
	$err_escaped = $e->getMessage();
}
$GLOBALS['wpdb']->before = null;
$cur_after_err = $GLOBALS['wpdb']->get_row( "SELECT last_turn_id FROM wp_wpcpm_tutor_memory WHERE user_id = 1 AND kind = 'cursor'", ARRAY_A );
ck( 'an exception between writes rolls back everything, returns failure, keeps generation unchanged, and releases both locks',
	array(
		$err_escaped,
		$done_err,
		$GLOBALS['wpdb']->tx,
		mem( 'get_profile', 1 )['mastered'] ?? null,
		mem( 'summaries', 1 ),
		(int) ( $cur_after_err['last_turn_id'] ?? 0 ),
		mem( 'generation', 1 ),
		WPCPM_Lock::until( 'wpcpm_tutor_memory_lock' ),
		WPCPM_Lock::until( 'wpcpm_tutor_memory_lock_1' ),
	),
	array( '', 0, false, array( 'Prior topic' ), array(), 0, $gen_before_err, 0, 0 ) );

// A failed statement inside commit rolls back via SQL transaction without needing a compensating UPDATE.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Prior topic' ) ) );
$gen_before_txf = mem( 'generation', 1 );
add_turn( 1, 'recSTUDENT0000001', 'New turn', 'Reply', '2026-12-06 12:00:00' );
script( says( '{"profile":{"mastered":["Changed topic"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Changed summary."}' ) );
$GLOBALS['wpdb']->before = static function ( $op, $arg ) {
	if ( 'query' === $op && has( $arg, 'UPDATE wp_wpcpm_tutor_memory' ) && has( $arg, "kind = 'cursor'" ) ) {
		return false;
	}
	if ( 'query' === $op && has( $arg, 'UPDATE wp_wpcpm_tutor_memory' ) && has( $arg, 'Prior topic' ) ) {
		return false;
	}
};
$done_txf = mem( 'consolidate' );
$GLOBALS['wpdb']->before = null;
ck( 'a failed cursor write rolls back profile and summary via transaction even when any compensating UPDATE would fail',
	array( $done_txf, mem( 'get_profile', 1 )['mastered'] ?? null, mem( 'summaries', 1 ), mem( 'generation', 1 ) ),
	array( 0, array( 'Prior topic' ), array(), $gen_before_txf ) );

// Account lock prevents Forget from interleaving between consolidation's generation check and its profile write.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'SVN' ) ) );
add_turn( 1, 'recSTUDENT0000001', 'Discuss SVN', 'Reply', '2026-12-06 12:00:00' );
script( says( '{"profile":{"mastered":["SVN"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Worked on SVN."}' ) );
$interleaved_forget = null;
$GLOBALS['wpdb']->before = static function ( $op, $arg ) use ( &$interleaved_forget ) {
	if ( 'query' === $op && has( $arg, 'UPDATE wp_wpcpm_tutor_memory' ) && has( $arg, "kind = 'profile'" ) ) {
		$GLOBALS['wpdb']->before = null;
		$interleaved_forget      = mem( 'forget_item', 1, 'mastered', mem( 'item_hash', 'SVN' ) );
	}
};
$done_lock_race = mem( 'consolidate' );
$GLOBALS['wpdb']->before = null;
ck( 'Forget cannot interleave while consolidation holds the account lock around its write',
	array( $done_lock_race, $interleaved_forget, WPCPM_Lock::until( 'wpcpm_tutor_memory_lock_1' ) ),
	array( 1, false, 0 ) );

// Forget everything firing inside post-call identity lookup cannot interleave because consolidation holds the account lock;
// and Forget everything completing just before consolidation takes the post-call account lock causes the stale reply to be dropped.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Old topic' ) ) );
add_turn( 1, 'recSTUDENT0000001', 'New turn about secrets', 'Reply', '2026-12-07 12:00:00' );
script( says( '{"profile":{"mastered":["Old topic","Secret topic"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Talked about secrets."}' ) );
$GLOBALS['umeta'][1]['wpcpm_student_program'] = array( 'institution' => 'Example Institute' );
$GLOBALS['inst_names'] = new class() implements ArrayAccess {
	public $armed = null;
	public function offsetExists( $k ): bool {
		if ( is_callable( $this->armed ) ) {
			$f           = $this->armed;
			$this->armed = null;
			$f();
		}
		return false;
	}
	#[\ReturnTypeWillChange]
	public function offsetGet( $k ) { return null; }
	public function offsetSet( $k, $v ): void {}
	public function offsetUnset( $k ): void {}
};
$fa_inside_lock = null;
$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) use ( &$fa_inside_lock ) {
	$GLOBALS['inst_names']->armed = static function () use ( &$fa_inside_lock ) {
		$fa_inside_lock = WPCPM_Tutor_Memory::forget_all( 1 );
	};
	return $reply;
};
mem( 'consolidate' );
$GLOBALS['tapped']     = $base_taps;
$GLOBALS['inst_names'] = array();
unset( $GLOBALS['umeta'][1]['wpcpm_student_program'] );
ck( 'Forget everything firing inside consolidation post-call identity lookup is blocked by the account lock rather than silently undone',
	array( $fa_inside_lock, WPCPM_Lock::until( 'wpcpm_tutor_memory_lock_1' ) ),
	array( false, 0 ) );

fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Old topic' ) ) );
add_turn( 1, 'recSTUDENT0000001', 'New turn about secrets', 'Reply', '2026-12-07 12:00:00' );
script( says( '{"profile":{"mastered":["Old topic","Secret topic"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Talked about secrets."}' ) );
$fa_before_post_lock = null;
$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) use ( &$fa_before_post_lock ) {
	$GLOBALS['wpdb']->before = static function ( $op, $arg ) use ( &$fa_before_post_lock ) {
		if ( 'query' === $op && has( $arg, 'wpcpm_tutor_memory_lock_1' ) && has( $arg, 'INSERT IGNORE' ) ) {
			$GLOBALS['wpdb']->before = null;
			$fa_before_post_lock     = WPCPM_Tutor_Memory::forget_all( 1 );
		}
	};
	return $reply;
};
mem( 'consolidate' );
$GLOBALS['tapped']       = $base_taps;
$GLOBALS['wpdb']->before = null;
ck( 'Forget everything completing just before consolidation takes its post-call account lock drops the stale reply',
	array( $fa_before_post_lock, mem( 'has_memory', 1 ), mem( 'get_profile', 1 )['mastered'] ?? null ),
	array( true, false, array() ) );

// Erasure cannot interleave inside consolidation's locked transaction.
fresh_tables();
add_turn( 1, 'recSTUDENT0000001', 'Private topic', 'Reply', '2026-12-06 12:00:00' );
script( says( '{"profile":{"mastered":["Private topic"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Private summary."}' ) );
$erase_during_tx = null;
$GLOBALS['wpdb']->after = static function ( $op, $arg, $res ) use ( &$erase_during_tx ) {
	if ( 'insert' === $op && ( $arg['kind'] ?? '' ) === 'profile' ) {
		$GLOBALS['wpdb']->after = null;
		$erase_during_tx        = mem( 'erase', 'student-one@example.org' );
	}
};
mem( 'consolidate' );
$GLOBALS['wpdb']->after = null;
ck( 'erasure finding the account lock held during commit reports items_retained true, done false, and does not interleave mid-transaction',
	array( $erase_during_tx['items_removed'] ?? null, $erase_during_tx['items_retained'] ?? null, $erase_during_tx['done'] ?? null, ! empty( $erase_during_tx['messages'] ) ),
	array( false, true, false, true ) );

echo "\n=== Checked Forget everything and ineligible pass-over ===\n";

// Forget everything failed cursor INSERT rolls back profile/summary deletion and handler tells student it did not work.
fresh_tables();
add_turn( 1, 'recSTUDENT0000001', 'SAME_DAY_SECRET', 'Reply', '2026-12-07 10:00:00' );
$GLOBALS['wpdb']->insert( WPCPM_Tutor_Memory::table(), array( 'user_id' => 1, 'student_record' => 'recSTUDENT0000001', 'kind' => 'profile', 'day' => '', 'body' => '{"mastered":["SAME_DAY_SECRET"]}', 'last_turn_id' => 0, 'tries' => 0, 'failed_turn_id' => 0, 'updated_at' => '2026-12-07 10:00:00' ) );
$GLOBALS['wpdb']->before = static function ( $op, $arg ) {
	if ( 'insert' === $op && ( $arg['kind'] ?? '' ) === 'cursor' ) {
		return false;
	}
};
$GLOBALS['current'] = 1;
$_POST              = array( '_wpnonce' => wp_create_nonce( 'wpcpm_tutor_memory_forget_all_1' ), WPCPM_Request::CONFIRMED => WPCPM_Request::CONFIRMED_VALUE );
$fa_ins_err         = run_handler( static function () { mem( 'handle_forget_all' ); } );
$GLOBALS['wpdb']->before = null;
ck( 'Forget everything rolls back on failed cursor INSERT and shows the exact retryable error',
	array(
		$fa_ins_err,
		mem( 'get_profile', 1 )['mastered'] ?? null,
	),
	array( 'wp_die:500:Your notes were not forgotten. Try again in a moment.', array( 'SAME_DAY_SECRET' ) ) );

// Forget everything failed cursor UPDATE rolls back deletion.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Keep on update fail' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Keep summary on update fail.' );
$GLOBALS['wpdb']->before = static function ( $op, $arg ) {
	if ( 'query' === $op && has( $arg, 'UPDATE wp_wpcpm_tutor_memory' ) && has( $arg, "kind = 'cursor'" ) ) {
		return false;
	}
};
$fa_upd_ok = mem( 'forget_all', 1 );
$GLOBALS['wpdb']->before = null;
ck( 'Forget everything rolls back on failed cursor UPDATE and preserves profile and summary',
	array( $fa_upd_ok, mem( 'get_profile', 1 )['mastered'] ?? null, mem( 'latest_summary', 1 )['body'] ?? null ),
	array( false, array( 'Keep on update fail' ), 'Keep summary on update fail.' ) );

// Forget everything failed DELETE rolls back and leaves cursor unmoved.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Keep on delete fail' ) ) );
add_turn( 1, 'recSTUDENT0000001', 'Turn before delete fail', 'Reply', '2026-12-07 10:00:00' );
$GLOBALS['wpdb']->before = static function ( $op, $arg ) {
	if ( 'query' === $op && has( $arg, 'DELETE FROM wp_wpcpm_tutor_memory' ) ) {
		return false;
	}
};
$fa_del_ok = mem( 'forget_all', 1 );
$GLOBALS['wpdb']->before = null;
$cur_after_del = $GLOBALS['wpdb']->get_row( "SELECT last_turn_id FROM wp_wpcpm_tutor_memory WHERE user_id = 1 AND kind = 'cursor'", ARRAY_A );
ck( 'Forget everything rolls back on failed DELETE and leaves cursor unmoved',
	array( $fa_del_ok, mem( 'get_profile', 1 )['mastered'] ?? null, (int) ( $cur_after_del['last_turn_id'] ?? 0 ) ),
	array( false, array( 'Keep on delete fail' ), 0 ) );

// Ineligible pass-over never moves the cursor past a failed DELETE.
fresh_tables();
mem( 'save_profile', 2, 'recSTUDENT0000002', array( 'mastered' => array( 'Ineligible keep on fail' ) ) );
add_turn( 2, 'recSTUDENT0000002', 'Ineligible turn', 'Reply', '2026-12-06 12:00:00' );
$GLOBALS['opts']['settings']['tutor_accounts'] = 'student-one';
$GLOBALS['wpdb']->before = static function ( $op, $arg ) {
	if ( 'query' === $op && has( $arg, 'DELETE FROM wp_wpcpm_tutor_memory' ) ) {
		return false;
	}
};
mem( 'consolidate' );
$GLOBALS['wpdb']->before = null;
$cur_inelig = $GLOBALS['wpdb']->get_row( "SELECT last_turn_id FROM wp_wpcpm_tutor_memory WHERE user_id = 2 AND kind = 'cursor'", ARRAY_A );
ck( 'ineligible pass-over never moves cursor past a failed DELETE',
	array( (int) ( $cur_inelig['last_turn_id'] ?? 0 ), mem( 'get_profile', 2 )['mastered'] ?? null ),
	array( 0, array( 'Ineligible keep on fail' ) ) );
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";

echo "\n=== Administrators view eligibility and switches contract ===\n";

// Unlisted, non-student, and no-record accounts have no memory drawn or read in the Administrators transcript view.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'UNLISTED_PRIVATE_NOTE' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'UNLISTED_PRIVATE_SUMMARY.' );
add_turn( 1, 'recSTUDENT0000001', 'Old turn', 'Reply', '2026-12-06 12:00:00' );
$GLOBALS['opts']['settings']['tutor_accounts'] = 'student-two';
$GLOBALS['current'] = 4;
$_GET['wpcpm_tutor_record'] = 'recSTUDENT0000001';
$q_unlisted = count( $GLOBALS['wpdb']->queries );
ob_start();
WPCPM_Tutor_Transcripts_View::render_view( WPCPM_Administrators_Dashboard::page_name() );
$unlisted_view_html = (string) ob_get_clean();
unset( $_GET['wpcpm_tutor_record'] );
$unlisted_mem_reads = array_filter(
	array_slice( $GLOBALS['wpdb']->queries, $q_unlisted ),
	static function ( $sql ) {
		return has( $sql, 'wpcpm_tutor_memory' );
	}
);
ck( 'Administrators view draws no memory and runs zero memory-table queries for an unlisted account',
	array( has( $unlisted_view_html, 'UNLISTED_PRIVATE_NOTE' ), has( $unlisted_view_html, 'UNLISTED_PRIVATE_SUMMARY' ), count( $unlisted_mem_reads ) ),
	array( false, false, 0 ) );
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";

// Both sides of the switches rule: ordinary use stays silent when off; deletion, privacy, Forget, and Forget everything still run.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Keep A', 'Keep B' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Summary while off.' );
$GLOBALS['opts']['settings']['tutor_memory']     = false;
$GLOBALS['opts']['settings']['handbook_enabled'] = false;
$exp_off = mem( 'export', 'student-one@example.org', 1 );
$GLOBALS['current'] = 1;
$_POST = array( 'list' => 'mastered', 'item' => mem( 'item_hash', 'Keep A' ), '_wpnonce' => wp_create_nonce( 'wpcpm_tutor_memory_forget_1' ) );
$forget_off_res = run_handler( static function () { mem( 'handle_forget' ); } );
$after_forget_off = mem( 'get_profile', 1 )['mastered'] ?? null;
$_POST = array( '_wpnonce' => wp_create_nonce( 'wpcpm_tutor_memory_forget_all_1' ), WPCPM_Request::CONFIRMED => WPCPM_Request::CONFIRMED_VALUE );
$fa_off_res = run_handler( static function () { mem( 'handle_forget_all' ); } );
$after_fa_off = mem( 'has_memory', 1 );
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Erase while off' ) ) );
$erase_off = mem( 'erase', 'student-one@example.org', 1 );
ck( 'with switches off, exporter, Forget, Forget everything, and eraser all still run',
	array(
		has( wp_json_encode( $exp_off ), 'Keep A' ),
		0 === strpos( $forget_off_res, 'redirect:' ),
		$after_forget_off,
		0 === strpos( $fa_off_res, 'redirect:' ),
		$after_fa_off,
		$erase_off['items_removed'] ?? false,
	),
	array( true, true, array( 'Keep B' ), true, false, true ) );
$GLOBALS['opts']['settings']['tutor_memory']     = true;
$GLOBALS['opts']['settings']['handbook_enabled'] = true;

echo "\n=== Daily purge cleans ineligible accounts regardless of switches or provider ===\n";

fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Eligible stays' ) ) );
mem( 'save_profile', 2, 'recSTUDENT0000002', array( 'mastered' => array( 'Unlisted removed by purge' ) ) );
mem( 'save_summary', 2, 'recSTUDENT0000002', '2026-12-06', 'Unlisted summary removed by purge.' );
$GLOBALS['opts']['settings']['tutor_accounts']   = 'student-one';
$GLOBALS['opts']['settings']['handbook_enabled'] = false;
$GLOBALS['opts']['settings']['tutor_memory']     = false;
$GLOBALS['state']                                = 'not_set_up';
script();
mem( 'run_purge' );
ck( 'daily purge cleans up ineligible memory even when Need help is off, memory is off, and provider is not ready',
	array(
		count( $GLOBALS['seen'] ),
		mem( 'has_memory', 2 ),
		mem( 'get_profile', 2 )['mastered'] ?? null,
		mem( 'summaries', 2 ),
		mem( 'get_profile', 1 )['mastered'] ?? null,
	),
	array( 0, false, array(), array(), array( 'Eligible stays' ) ) );
$GLOBALS['opts']['settings']['tutor_accounts']   = "student-one\nstudent-two";
$GLOBALS['opts']['settings']['handbook_enabled'] = true;
$GLOBALS['opts']['settings']['tutor_memory']     = true;
$GLOBALS['state']                                = 'ready';

echo "\n=== Filter: hosts, phones, dates, tickets, names, institutions, diacritics, and summaries ===\n";

ck( 'bare non-topic hosts are stripped while code/text filenames and bare topic hosts stay, and host paths are stripped',
	array(
		mem( 'clean_item', 'learner-example.ai' ),
		mem( 'clean_item', 'learner-example.museum' ),
		mem( 'clean_item', 'Learning WordPress.org translations' ),
		mem( 'clean_item', 'Difference between WordPress.com and WordPress.org' ),
		mem( 'clean_item', 'Contributing on Learn.WordPress.org' ),
		mem( 'clean_item', 'Attending europe.wordcamp.org sessions' ),
		mem( 'clean_item', 'Watching wordpress.tv talks and reading php.net docs' ),
		mem( 'clean_item', 'ASP.NET background' ),
		mem( 'clean_item', 'Uses socket.io in a side project' ),
		mem( 'clean_item', 'Node.js/React background' ),
		mem( 'clean_item', 'theme.json/styles section' ),
		mem( 'clean_item', 'Read the readme.md' ),
		mem( 'clean_item', 'See profiles.wordpress.org/student-one for profile' ),
		mem( 'clean_item', 'Avoid javascript:alert(1) in links' ),
		mem( 'clean_item', 'Inline data:text/html,<b>hi</b> payload' ),
	),
	array(
		'',
		'',
		'Learning WordPress.org translations',
		'Difference between WordPress.com and WordPress.org',
		'Contributing on Learn.WordPress.org',
		'Attending europe.wordcamp.org sessions',
		'Watching wordpress.tv talks and reading php.net docs',
		'ASP.NET background',
		'Uses socket.io in a side project',
		'Node.js/React background',
		'theme.json/styles section',
		'Read the readme.md',
		'See for profile',
		'Avoid in links',
		'Inline payload',
	) );

ck( 'dates and ticket numbers after hash are kept while phone numbers are stripped',
	array(
		mem( 'clean_item', 'Exam on 2026-12-15' ),
		mem( 'clean_item', 'Exam on 15.12.2026' ),
		mem( 'clean_item', 'Exam on 15/12/2026' ),
		mem( 'clean_item', 'Ticket #12345678 on Trac' ),
		mem( 'clean_item', 'Track 1360 deadline' ),
		mem( 'clean_item', 'PHP 7.4.33 locally' ),
		mem( 'clean_item', 'Core changeset 59123 and 59124' ),
		mem( 'clean_item', 'Call +48 600 123 456 after class' ),
	),
	array(
		'Exam on 2026-12-15',
		'Exam on 15.12.2026',
		'Exam on 15/12/2026',
		'Ticket #12345678 on Trac',
		'Track 1360 deadline',
		'PHP 7.4.33 locally',
		'Core changeset 59123 and 59124',
		'Call after class',
	) );

// Display-name-only synced student, institution words, diacritics, soft hyphens, zero-width spaces, nickname, and summary filtering.
fresh_tables();
$u11               = make_user( 11, 'student-eleven', array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), 'student-eleven@example.org' );
$u11->display_name = 'Mira Testova';
$u11->nickname     = 'mira-nick';
$GLOBALS['records'][11] = 'recSTUDENT0000011';
$GLOBALS['umeta'][11]['wpcpm_student_program'] = array( 'institution' => 'Example State University' );
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two\nstudent-eleven";
$t11 = mem( 'identity_tokens', 11 );
ck( 'display-name-only student filters individual name words, diacritics, soft hyphens, zero-width chars, nickname, login words, and non-generic institution words',
	array(
		mem( 'clean_item', 'Mira Testova prefers videos', $t11 ),
		mem( 'clean_item', 'Mira prefers videos', $t11 ),
		mem( 'clean_item', 'Testova prefers videos', $t11 ),
		mem( 'clean_item', "M\u{00ED}ra prefers videos", $t11 ),
		mem( 'clean_item', "Te\u{0161}tov\u{00E1} prefers videos", $t11 ),
		mem( 'clean_item', "Mira\u{00AD} Testova prefers videos", $t11 ),
		mem( 'clean_item', "Mira\u{200B}Testova prefers videos", $t11 ),
		mem( 'clean_item', 'Nickname nick in notes', $t11 ),
		mem( 'clean_item', 'Studies at Example State University', $t11 ),
		mem( 'clean_item', 'Studies at State University of Example', $t11 ),
		mem( 'clean_item', 'Works with student-eleven on patches', $t11 ),
		mem( 'clean_item', 'Works with student eleven on patches', $t11 ),
		mem( 'clean_item', 'State management in blocks', $t11 ),
	),
	array( '', '', '', '', '', '', '', '', '', '', '', '', 'State management in blocks' ) );

// Summary is filtered both before storing and before going into a prompt.
$sum11 = mem( 'clean_summary', 'Mira worked on hooks at Example State University. Testova is stuck on SVN.', $t11 );
mem( 'save_summary', 11, 'recSTUDENT0000011', '2026-12-06', 'Mira worked on hooks at Example State University. Testova is stuck on SVN.' );
$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( "UPDATE wp_wpcpm_tutor_memory SET body = %s WHERE user_id = %d AND kind = 'summary'", 'Raw Mira worked on hooks with Testova.', 11 ) );
$block11 = mem( 'prompt_block', 11 );
ck( 'session summaries strip identity tokens before storing and before going into the prompt',
	array(
		has( strtolower( $sum11 ), 'mira' ),
		has( strtolower( $sum11 ), 'testova' ),
		has( strtolower( $sum11 ), 'example' ),
		has( strtolower( $block11 ), 'mira' ),
		has( strtolower( $block11 ), 'testova' ),
		has( $block11, 'worked on hooks' ),
	),
	array( false, false, false, false, false, true ) );

// Institution from wpcpm_student_program only (no overlap with student name or login).
$u16               = make_user( 16, 'student-sixteen', array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), 'student-sixteen@example.org' );
$u16->display_name = 'Klara Novak';
$GLOBALS['umeta'][16]['wpcpm_student_program'] = array( 'institution' => 'Krakow Polytechnic' );
$t16 = mem( 'identity_tokens', 16 );
ck( 'institution from program user meta drops institution name and distinctive word without relying on student name overlap',
	array(
		mem( 'clean_item', 'Studies at Krakow Polytechnic', $t16 ),
		mem( 'clean_item', 'Met local Krakow meetup group', $t16 ),
		mem( 'clean_item', 'Polytechnic curriculum notes', $t16 ),
	),
	array( '', '', 'Polytechnic curriculum notes' ) );

// Short names (< 3 letters) and common English words do not over-drop ordinary notes, while full name phrases still drop.
$u12 = make_user( 12, 'student-twelve', array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), 'student-twelve@example.org' );
$u12->display_name = 'An Do';
$GLOBALS['umeta'][12]['first_name'] = 'An';
$GLOBALS['umeta'][12]['last_name']  = 'Do';
$t12 = mem( 'identity_tokens', 12 );

$u13 = make_user( 13, 'student-thirteen', array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), 'student-thirteen@example.org' );
$u13->display_name = 'Ruby Hook';
$GLOBALS['umeta'][13]['first_name'] = 'Ruby';
$GLOBALS['umeta'][13]['last_name']  = 'Hook';
$t13 = mem( 'identity_tokens', 13 );

$u14 = make_user( 14, 'learner', array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), 'learner@example.org' );
$u14->display_name = 'learner';
$t14 = mem( 'identity_tokens', 14 );

$u15 = make_user( 15, 'student-fifteen', array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), 'student-fifteen@example.org' );
$u15->display_name = 'Will May';
$GLOBALS['umeta'][15]['wpcpm_student_program'] = array( 'institution' => 'Code Academy' );
$t15 = mem( 'identity_tokens', 15 );

ck( 'short and common-word names keep ordinary notes and still drop full name and school phrases',
	array(
		mem( 'clean_item', 'Needs an example before each exercise', $t12 ),
		mem( 'clean_item', 'Wants to do code review', $t12 ),
		mem( 'clean_summary', 'Worked on an export. Wants to do a patch next.', $t12 ),
		mem( 'clean_item', 'An Do prefers videos', $t12 ),
		mem( 'clean_item', 'Ruby on Rails background', $t13 ),
		mem( 'clean_item', 'Action hook basics', $t13 ),
		mem( 'clean_item', 'Ruby Hook prefers videos', $t13 ),
		mem( 'clean_item', 'Visual learner', $t14 ),
		mem( 'clean_item', 'Will practice hooks before class', $t15 ),
		mem( 'clean_item', 'Will May prefers short steps', $t15 ),
		mem( 'clean_item', 'Code review practice', $t15 ),
		mem( 'clean_item', 'Academy course on blocks', $t15 ),
		mem( 'clean_item', 'Code Academy assignment due', $t15 ),
	),
	array(
		'Needs an example before each exercise',
		'Wants to do code review',
		'Worked on an export. Wants to do a patch next.',
		'',
		'Ruby on Rails background',
		'Action hook basics',
		'',
		'Visual learner',
		'Will practice hooks before class',
		'',
		'Code review practice',
		'Academy course on blocks',
		'',
	) );
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";

echo "\n=== Day summary replacement and sentence-boundary cutting ===\n";

// Saturated three-sentence existing summary keeps the later batch's content from the model's combined answer.
fresh_tables();
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Practiced hooks. Discussed filters. Learned actions.' );
add_turn( 1, 'recSTUDENT0000001', 'New blocker: cannot start Docker', 'Reply', '2026-12-06 14:00:00' );
script( says( '{"profile":{"mastered":["Hooks"],"shaky":[],"preferences":[],"blockers":["Docker startup"]},"summary":"Practiced hooks, filters, and actions. Open blocker: Docker will not start."}' ) );
mem( 'consolidate' );
$sat_sum = mem( 'latest_summary', 1 )['body'] ?? '';
ck( 'three-sentence existing day summary is replaced by model combined summary keeping later batch content',
	array( has( $GLOBALS['seen'][0]['prompt'] ?? '', 'Practiced hooks. Discussed filters. Learned actions.' ), has( $sat_sum, 'Docker will not start.' ), count( mem( 'summaries', 1 ) ) ),
	array( true, true, 1 ) );

// 600-character existing summary keeps later batch content from the model's combined answer.
fresh_tables();
$six_hundred = str_repeat( 'a', 290 ) . '. ' . str_repeat( 'b', 290 ) . '.';
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', $six_hundred );
add_turn( 1, 'recSTUDENT0000001', 'Afternoon block themes work', 'Reply', '2026-12-06 16:00:00' );
script( says( '{"profile":{"mastered":["Block themes"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Reviewed earlier exercises. Finished afternoon block themes work."}' ) );
mem( 'consolidate' );
$long_day_sum = mem( 'latest_summary', 1 )['body'] ?? '';
ck( '600-character existing day summary keeps later batch content from the model answer',
	array( has( $long_day_sum, 'Finished afternoon block themes work.' ), mb_strlen( $long_day_sum, 'UTF-8' ) <= 600 ),
	array( true, true ) );

// Summary over 600 characters is cut cleanly at a sentence boundary.
$s1 = str_repeat( 'x', 240 ) . '.';
$s2 = str_repeat( 'y', 240 ) . '.';
$s3 = str_repeat( 'z', 240 ) . '.';
$cut_sum = mem( 'clean_summary', $s1 . ' ' . $s2 . ' ' . $s3 );
ck( 'clean_summary cuts at a sentence boundary when sentences exceed 600 characters',
	$cut_sum,
	$s1 . ' ' . $s2 );

echo "\n=== Oversized turn longer than the batch limit ===\n";

fresh_tables();
$giant_turn = 'GIANT_SECRET_' . str_repeat( 'q', 25000 );
add_turn( 1, 'recSTUDENT0000001', $giant_turn, 'Short reply', '2026-12-06 10:00:00' );
script( says( '{"profile":{"mastered":["Should not be called"],"shaky":[],"preferences":[],"blockers":[]},"summary":"No."}' ) );
mem( 'consolidate' );
$cur_giant = $GLOBALS['wpdb']->get_row( "SELECT last_turn_id FROM wp_wpcpm_tutor_memory WHERE user_id = 1 AND kind = 'cursor'", ARRAY_A );
$run_stats = mem( 'last_run' );
$run_line  = (string) mem( 'last_run_summary' );
ck( 'a turn longer than the batch limit is passed over, cursor advances, nothing goes to the model, and run summary counts it',
	array(
		count( $GLOBALS['seen'] ),
		(int) ( $cur_giant['last_turn_id'] ?? 0 ),
		is_array( $run_stats ) ? (int) ( $run_stats['oversized'] ?? 0 ) : -1,
		has( strtolower( $run_line ), 'oversized' ) && has( $run_line, '1' ),
	),
	array( 0, 2, 1, true ) );

// Normal turn arriving after the oversized turn is consolidated cleanly.
add_turn( 1, 'recSTUDENT0000001', 'Normal follow-up about hooks', 'Reply about hooks', '2026-12-06 11:00:00' );
script( says( '{"profile":{"mastered":["Hooks"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Worked on hooks."}' ) );
mem( 'consolidate' );
ck( 'normal turn after a passed-over oversized turn is consolidated without sending the oversized turn',
	array( count( $GLOBALS['seen'] ), has( $GLOBALS['seen'][0]['prompt'] ?? '', 'Normal follow-up about hooks' ), has( $GLOBALS['seen'][0]['prompt'] ?? '', 'GIANT_SECRET_' ), mem( 'get_profile', 1 )['mastered'] ?? null ),
	array( 1, true, false, array( 'Hooks' ) ) );

echo "\n=== Forget removes matching session summaries and uses keyed fingerprints ===\n";

fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'blockers' => array( 'Exam anxiety' ), 'mastered' => array( 'Hooks' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Talked about exam anxiety before the hooks exercise.' );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-05', 'Worked on CSS grid layout.' );
$gen_before_fi = mem( 'generation', 1 );
$ok_fi         = mem( 'forget_item', 1, 'blockers', mem( 'item_hash', 'Exam anxiety' ) );
$sys_after_fi  = WPCPM_Tutor::system_instruction( 1 );
$card_after_fi = WPCPM_Tutor_Card::panel( $GLOBALS['users'][1] );
$prof_after_fi = mem( 'get_profile', 1 );
$fhash_exam    = $prof_after_fi['forgotten'][0] ?? '';
ck( 'Forget removes matching session summaries, keeps unrelated summaries, bumps generation, and clears both turn prompt and card',
	array(
		$ok_fi,
		$prof_after_fi['blockers'] ?? null,
		array_column( mem( 'summaries', 1 ), 'body' ),
		has( strtolower( $sys_after_fi ), 'exam anxiety' ),
		has( strtolower( $card_after_fi ), 'exam anxiety' ),
		mem( 'generation', 1 ) > $gen_before_fi,
	),
	array( true, array(), array( 'Worked on CSS grid layout.' ), false, false, true ) );

// Forgotten fingerprint is keyed HMAC-SHA256, not plain SHA-256, and its key option is stored with autoload off.
ck( 'forgotten fingerprint is keyed HMAC-SHA256 (not plain SHA-256) with a non-autoloaded option key',
	array(
		1 === preg_match( '/^[a-f0-9]{64}$/', (string) $fhash_exam ),
		$fhash_exam !== hash( 'sha256', 'exam anxiety' ),
		'' !== (string) get_option( 'wpcpm_tutor_memory_key', '' ),
		'off' === $GLOBALS['wpdb']->option_autoload( 'wpcpm_tutor_memory_key' ),
	),
	array( true, true, true, true ) );

// Export uses "Forgotten notes" and singular/plural "%d note forgotten" / "%d notes forgotten".
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'blockers' => array( 'Hooks' ), 'forgotten' => array( mem( 'forgotten_hash', 'Exam anxiety' ), mem( 'forgotten_hash', 'SVN' ) ) ) );
$exp_plural = wp_json_encode( mem( 'export', 'student-one@example.org', 1 ) );
ck( 'export prints Forgotten notes label and plural count',
	array( has( $exp_plural, 'Forgotten notes' ), has( $exp_plural, '2 notes forgotten' ) ),
	array( true, true ) );

// Failed summary DELETE inside Forget rolls back the profile update.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'blockers' => array( 'Exam anxiety' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Talked about exam anxiety.' );
$GLOBALS['wpdb']->before = static function ( $op, $arg ) {
	if ( 'query' === $op && has( $arg, 'DELETE FROM wp_wpcpm_tutor_memory' ) ) {
		return false;
	}
};
$fi_fail = mem( 'forget_item', 1, 'blockers', mem( 'item_hash', 'Exam anxiety' ) );
$GLOBALS['wpdb']->before = null;
ck( 'failed summary delete inside Forget rolls back the profile removal',
	array( $fi_fail, mem( 'get_profile', 1 )['blockers'] ?? null, count( mem( 'summaries', 1 ) ) ),
	array( false, array( 'Exam anxiety' ), 1 ) );

echo "\n=== Deleted account during a run leaves nothing ===\n";

fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Old topic' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Old summary.' );
add_turn( 1, 'recSTUDENT0000001', 'Turn before deletion', 'Reply', '2026-12-07 12:00:00' );
script( says( '{"profile":{"mastered":["Should not write"],"shaky":[],"preferences":[],"blockers":[]},"summary":"No."}' ) );
$saved_u1_del = $GLOBALS['users'][1];
$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) {
	WPCPM_Tutor_Store::forget_account( 1 );
	WPCPM_Tutor_Memory::forget_account( 1 );
	unset( $GLOBALS['users'][1], $GLOBALS['umeta'][1] );
	return $reply;
};
mem( 'consolidate' );
$GLOBALS['tapped'] = $base_taps;
$rows_del_u1 = $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory WHERE user_id = 1', ARRAY_A );
$meta_del_u1 = $GLOBALS['umeta'][1] ?? 'none';
$GLOBALS['users'][1] = $saved_u1_del;
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";
ck( 'account deleted during its model call leaves zero memory rows and zero user meta',
	array( $rows_del_u1, $meta_del_u1 ),
	array( array(), 'none' ) );

// A missing/deleted account with pending turns and leftover memory rows encountered in a run has all rows deleted and gets no cursor.
fresh_tables();
$GLOBALS['wpdb']->insert(
	WPCPM_Tutor_Memory::table(),
	array( 'user_id' => 999, 'student_record' => 'recGONE0000000999', 'kind' => 'profile', 'day' => '', 'body' => '{"mastered":["Leftover"]}', 'last_turn_id' => 0, 'tries' => 0, 'failed_turn_id' => 0, 'updated_at' => '2026-12-06 12:00:00' )
);
add_turn( 999, 'recGONE0000000999', 'Orphan turn of deleted account', 'Reply', '2026-12-06 12:00:00' );
script();
mem( 'consolidate' );
$rows_gone_999 = $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory WHERE user_id = 999', ARRAY_A );
ck( 'deleted account encountered as a candidate has all memory rows deleted and no cursor written',
	array( count( $GLOBALS['seen'] ), $rows_gone_999 ),
	array( 0, array() ) );

echo "\n=== Additional isolation, nonce, eligibility, lock extension, and shared-record checks ===\n";

// Retried frozen batch reads only student 1 even when student 2 has turns inside student 1's frozen ID range.
fresh_tables();
add_turn( 1, 'recSTUDENT0000001', 'S1 frozen part A', 'Reply A', '2026-12-05 10:00:00' );
add_turn( 2, 'recSTUDENT0000002', 'S2 interleaved secret', 'Reply S2', '2026-12-05 11:00:00' );
add_turn( 1, 'recSTUDENT0000001', 'S1 frozen part B', 'Reply B', '2026-12-05 12:00:00' );
$GLOBALS['opts']['settings']['tutor_accounts'] = 'student-one';
script( new WP_Error( 'err', 'fail try 1' ) );
mem( 'consolidate' );
script( says( '{"profile":{"mastered":["S1 retry ok"],"shaky":[],"preferences":[],"blockers":[]},"summary":"S1 retry ok."}' ) );
mem( 'consolidate' );
ck( 'retried frozen batch reads only its own account when a higher-ID account has turns in the same ID range',
	array(
		count( $GLOBALS['seen'] ),
		has( $GLOBALS['seen'][0]['prompt'] ?? '', 'S1 frozen part A' ),
		has( $GLOBALS['seen'][0]['prompt'] ?? '', 'S1 frozen part B' ),
		has( $GLOBALS['seen'][0]['prompt'] ?? '', 'S2 interleaved secret' ),
	),
	array( 1, true, true, false ) );
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";

// Confirmed press of Forget everything with a wrong or missing nonce deletes nothing.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Nonce guarded note' ) ) );
$GLOBALS['current'] = 1;
$_POST              = array( '_wpnonce' => 'wrong-nonce', WPCPM_Request::CONFIRMED => WPCPM_Request::CONFIRMED_VALUE );
$bad_conf_nonce     = run_handler( static function () { mem( 'handle_forget_all' ); } );
$_POST              = array( WPCPM_Request::CONFIRMED => WPCPM_Request::CONFIRMED_VALUE );
$missing_conf_nonce = run_handler( static function () { mem( 'handle_forget_all' ); } );
ck( 'confirmed press of Forget everything with wrong or missing nonce is refused and deletes nothing',
	array(
		0 === strpos( $bad_conf_nonce, 'bad_nonce:' ),
		0 === strpos( $missing_conf_nonce, 'bad_nonce:' ),
		mem( 'get_profile', 1 )['mastered'] ?? null,
	),
	array( true, true, array( 'Nonce guarded note' ) ) );

// View accounts by record honors the record, looks up memory-only shared accounts, and labels From column with Account #id on shared records.
fresh_tables();
$u21 = make_user( 21, 'student-twentyone', array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), 'student-twentyone@example.org' );
$GLOBALS['records'][21] = 'recSTUDENT0000001';
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two\nstudent-twentyone";
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Record one account 1' ) ) );
mem( 'save_profile', 21, 'recSTUDENT0000001', array( 'mastered' => array( 'Record one account 21 memory only' ) ) );
mem( 'save_profile', 2, 'recSTUDENT0000002', array( 'mastered' => array( 'Record two exclusive note' ) ) );
add_turn( 1, 'recSTUDENT0000001', 'Turn from account 1', 'Reply to account 1', '2026-12-06 10:00:00' );
$GLOBALS['current'] = 4;
$_GET['wpcpm_tutor_record'] = 'recSTUDENT0000001';
ob_start();
WPCPM_Tutor_Transcripts_View::render_view( WPCPM_Administrators_Dashboard::page_name() );
$rec1_html = (string) ob_get_clean();
unset( $_GET['wpcpm_tutor_record'] );
ck( 'accounts by record honors the record and the view discovers memory-only shared accounts by record',
	array(
		mem( 'account_ids_by_record', 'recSTUDENT0000001' ),
		has( $rec1_html, 'Record one account 1' ),
		has( $rec1_html, 'Record one account 21 memory only' ),
		has( $rec1_html, 'Record two exclusive note' ),
	),
	array( array( 1, 21 ), true, true, false ) );

// When two accounts share one record, transcript rows From column uses Account #id labels matching memory headings.
add_turn( 21, 'recSTUDENT0000001', 'Turn from account 21', 'Reply to account 21', '2026-12-06 11:00:00' );
$_GET['wpcpm_tutor_record'] = 'recSTUDENT0000001';
ob_start();
WPCPM_Tutor_Transcripts_View::render_view( WPCPM_Administrators_Dashboard::page_name() );
$shared_from_html = (string) ob_get_clean();
unset( $_GET['wpcpm_tutor_record'] );
ck( 'shared record transcript rows From column labels Student rows only with Account #id matching memory headings',
	array(
		has( $shared_from_html, '<h4>Account #1</h4>' ),
		has( $shared_from_html, '<h4>Account #21</h4>' ),
		has( $shared_from_html, 'Student (Account #1)' ),
		has( $shared_from_html, 'Student (Account #21)' ),
		has( $shared_from_html, 'AI Mentor (Account #21)' ),
		has( $shared_from_html, 'AI Mentor (Account #1)' ),
	),
	array( true, true, true, true, false, false ) );
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";

// Account without the student role is not eligible even when listed and holding a Students record.
fresh_tables();
$GLOBALS['records'][3] = 'recMENTORWITHREC1';
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nmentor-one";
add_turn( 3, 'recMENTORWITHREC1', 'Mentor turn with record', 'Reply', '2026-12-06 12:00:00' );
script( says( '{"profile":{"mastered":["Should not consolidate mentor"],"shaky":[],"preferences":[],"blockers":[]},"summary":"No."}' ) );
mem( 'consolidate' );
ck( 'account without the student role is not eligible even when listed and holding a Students record',
	array( mem( 'is_eligible_account', 3 ), mem( 'prompt_block', 3 ), count( $GLOBALS['seen'] ) ),
	array( false, '', 0 ) );
unset( $GLOBALS['records'][3] );
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";

// Run lock is extended between accounts during a multi-account run, and a lost lock stops further accounts.
fresh_tables();
add_turn( 1, 'recSTUDENT0000001', 'First account turn', 'Reply 1', '2026-12-06 10:00:00' );
add_turn( 2, 'recSTUDENT0000002', 'Second account turn', 'Reply 2', '2026-12-06 11:00:00' );
script(
	says( '{"profile":{"mastered":["A1"],"shaky":[],"preferences":[],"blockers":[]},"summary":"A1."}' ),
	says( '{"profile":{"mastered":["A2"],"shaky":[],"preferences":[],"blockers":[]},"summary":"A2."}' )
);
$lock_untils = array();
$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) use ( &$lock_untils ) {
	$lock_untils[] = WPCPM_Lock::until( WPCPM_Tutor_Memory::LOCK );
	return $reply;
};
mem( 'consolidate' );
$GLOBALS['tapped'] = $base_taps;
ck( 'run lock is extended between accounts during a multi-account consolidation run',
	array( count( $lock_untils ), ( $lock_untils[1] ?? 0 ) > ( $lock_untils[0] ?? 0 ) ),
	array( 2, true ) );

fresh_tables();
add_turn( 1, 'recSTUDENT0000001', 'First account before lock takeover', 'Reply 1', '2026-12-06 10:00:00' );
add_turn( 2, 'recSTUDENT0000002', 'Second account should not run', 'Reply 2', '2026-12-06 11:00:00' );
script(
	says( '{"profile":{"mastered":["A1"],"shaky":[],"preferences":[],"blockers":[]},"summary":"A1."}' ),
	says( '{"profile":{"mastered":["A2"],"shaky":[],"preferences":[],"blockers":[]},"summary":"A2."}' )
);
$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) {
	// Simulate another process taking over the run lock while account 1 was running.
	$GLOBALS['opts'][ WPCPM_Tutor_Memory::LOCK ] = (string) ( time() + 9999 );
	return $reply;
};
mem( 'consolidate' );
$GLOBALS['tapped'] = $base_taps;
ck( 'run stops before the next account when extending the run lock fails',
	count( $GLOBALS['seen'] ),
	1 );

echo "\n=== Transaction ownership on deletion and privacy erasure ===\n";

$mem_file_src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-tutor-memory.php' );
$extract_fn   = static function ( string $src, string $name ): string {
	if ( preg_match( '/function\s+' . preg_quote( $name, '/' ) . '\s*\([^)]*\)[^{]*\{/', $src, $m, PREG_OFFSET_CAPTURE ) ) {
		$start = (int) $m[0][1];
		$depth = 0;
		$len   = strlen( $src );
		$in    = false;
		for ( $i = $start; $i < $len; ++$i ) {
			if ( '{' === $src[ $i ] ) {
				++$depth;
				$in = true;
			} elseif ( '}' === $src[ $i ] ) {
				--$depth;
				if ( $in && 0 === $depth ) {
					return substr( $src, $start, $i - $start + 1 );
				}
			}
		}
	}
	return '';
};
$erase_body      = $extract_fn( $mem_file_src, 'erase' );
$del_rows_body   = $extract_fn( $mem_file_src, 'delete_rows' );
$del_locked_body = $extract_fn( $mem_file_src, 'delete_rows_locked' );
$forget_acc_body = $extract_fn( $mem_file_src, 'forget_account' );
ck( 'deletion and privacy eraser paths do not reach run_transaction()',
	array(
		'' !== $erase_body && ! has( $erase_body, 'run_transaction' ),
		'' !== $del_rows_body && ! has( $del_rows_body, 'run_transaction' ),
		'' !== $del_locked_body && ! has( $del_locked_body, 'run_transaction' ),
		'' !== $forget_acc_body && ! has( $forget_acc_body, 'run_transaction' ),
	),
	array( true, true, true, true ) );

// SQLite actual and MySQL nested-transaction model: caller open transaction is preserved across erase and delete_user.
foreach ( array( false, true ) as $mysql_model ) {
	foreach ( array( 'erase', 'delete' ) as $path ) {
		fresh_tables();
		$GLOBALS['wpdb']->mysql_nested     = $mysql_model;
		$GLOBALS['wpdb']->tx               = false;
		$GLOBALS['wpdb']->implicit_commits = 0;
		mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Nested tx note' ) ) );
		mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Nested tx summary.' );
		$GLOBALS['wpdb']->query( 'CREATE TABLE IF NOT EXISTS caller_work ( id INTEGER PRIMARY KEY, body TEXT )' );
		$GLOBALS['wpdb']->query( 'DELETE FROM caller_work' );
		$GLOBALS['wpdb']->query( 'START TRANSACTION' );
		$GLOBALS['wpdb']->query( "INSERT INTO caller_work ( id, body ) VALUES ( 1, 'CALLER_UNCOMMITTED' )" );
		if ( 'erase' === $path ) {
			$er_nested = mem( 'erase', 'student-one@example.org', 1 );
			$ok_nested = ! empty( $er_nested['items_removed'] ) && empty( $er_nested['items_retained'] ) && ! empty( $er_nested['done'] );
		} else {
			mem( 'forget_account', 1 );
			$ok_nested = true;
		}
		$mem_left_nested = (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_wpcpm_tutor_memory WHERE user_id = 1' );
		$outer_rb        = $GLOBALS['wpdb']->query( 'ROLLBACK' );
		$caller_left     = (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM caller_work' );
		$imp             = $GLOBALS['wpdb']->implicit_commits;
		$GLOBALS['wpdb']->mysql_nested = false;
		$GLOBALS['wpdb']->tx           = false;
		ck( sprintf( '%s path preserves caller open transaction under %s', $path, $mysql_model ? 'MySQL implicit-commit model' : 'actual SQLite' ),
			array( $ok_nested, $mem_left_nested, false !== $outer_rb, $caller_left, $imp ),
			array( true, 0, true, 0, 0 ) );
	}
}

echo "\n=== Transaction COMMIT exception, failed COMMIT rollback, and failed START ===\n";

// COMMIT throwing RuntimeException rolls back BEFORE releasing account lock and returns failure.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Exam anxiety' ) ) );
add_turn( 1, 'recSTUDENT0000001', 'New topic', 'Reply', '2026-12-06 12:00:00' );
script( says( '{"profile":{"mastered":["New topic"],"shaky":[],"preferences":[],"blockers":[]},"summary":"New topic summary."}' ) );
$tx_events = array();
$armed_cex = false;
$GLOBALS['wpdb']->before = static function ( $op, $arg ) use ( &$tx_events, &$armed_cex ) {
	if ( 'query' === $op && 'COMMIT' === $arg ) {
		$armed_cex   = true;
		$tx_events[] = 'commit_throw';
		throw new RuntimeException( 'exception in COMMIT' );
	}
	if ( $armed_cex && 'query' === $op && 'ROLLBACK' === $arg ) {
		$tx_events[] = 'rollback';
	}
	if ( $armed_cex && 'query' === $op && has( $arg, 'DELETE FROM wp_options' ) && has( $arg, 'wpcpm_tutor_memory_lock_1' ) ) {
		$tx_events[] = 'unlock_account';
	}
};
$done_cex    = -1;
$cex_escaped = '';
try {
	$done_cex = mem( 'consolidate' );
} catch ( \Throwable $e ) {
	$cex_escaped = $e->getMessage();
}
$GLOBALS['wpdb']->before = null;
$rb_pos = array_search( 'rollback', $tx_events, true );
$ul_pos = array_search( 'unlock_account', $tx_events, true );
$tx_open_after_cex = $GLOBALS['wpdb']->tx;
if ( $tx_open_after_cex ) {
	$GLOBALS['wpdb']->query( 'ROLLBACK' );
}
ck( 'COMMIT exception rolls back before releasing account lock, leaves profile intact, and returns failure',
	array(
		$cex_escaped,
		$done_cex,
		$tx_open_after_cex,
		is_int( $rb_pos ) && is_int( $ul_pos ) && $rb_pos < $ul_pos,
		mem( 'get_profile', 1 )['mastered'] ?? null,
		mem( 'summaries', 1 ),
		WPCPM_Lock::until( 'wpcpm_tutor_memory_lock_1' ),
		WPCPM_Lock::until( 'wpcpm_tutor_memory_lock' ),
	),
	array( '', 0, false, true, array( 'Exam anxiety' ), array(), 0, 0 ) );

// Failed COMMIT returning false issues ROLLBACK and leaves no open transaction or partial write.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Keep before commit fail' ) ) );
add_turn( 1, 'recSTUDENT0000001', 'Turn for failed commit', 'Reply', '2026-12-06 12:00:00' );
script( says( '{"profile":{"mastered":["Should roll back"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Rollback summary."}' ) );
$rb_seen_commit_false = false;
$GLOBALS['wpdb']->before = static function ( $op, $arg ) use ( &$rb_seen_commit_false ) {
	if ( 'query' === $op && 'COMMIT' === $arg ) {
		return false;
	}
	if ( 'query' === $op && 'ROLLBACK' === $arg ) {
		$rb_seen_commit_false = true;
	}
};
$done_cfail = mem( 'consolidate' );
$GLOBALS['wpdb']->before = null;
ck( 'failed COMMIT returning false rolls back, closes transaction, and preserves prior profile',
	array( $done_cfail, $rb_seen_commit_false, $GLOBALS['wpdb']->tx, mem( 'get_profile', 1 )['mastered'] ?? null, mem( 'summaries', 1 ) ),
	array( 0, true, false, array( 'Keep before commit fail' ), array() ) );

// Failed START TRANSACTION writes nothing and returns failure.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Keep before start fail' ) ) );
$GLOBALS['wpdb']->before = static function ( $op, $arg ) {
	if ( 'query' === $op && 'START TRANSACTION' === $arg ) {
		return false;
	}
};
$start_fail_ok = mem( 'forget_all', 1 );
$GLOBALS['wpdb']->before = null;
ck( 'failed START TRANSACTION writes nothing and returns failure',
	array( $start_fail_ok, mem( 'get_profile', 1 )['mastered'] ?? null ),
	array( false, array( 'Keep before start fail' ) ) );

echo "\n=== Checked reads for Forget, Forget everything, commit, and purge ===\n";

// Forget everything MAX read failure aborts inside transaction, changes nothing, and handler reports exact failure message.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Exam anxiety' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Discussed exam anxiety.' );
add_turn( 1, 'recSTUDENT0000001', 'SAME_DAY_SECRET', 'Reply', '2026-12-07 10:00:00' );
$max_read_in_tx = false;
$GLOBALS['wpdb']->read_fail = static function ( $sql ) use ( &$max_read_in_tx ) {
	if ( has( $sql, 'SELECT MAX( id ) FROM wp_wpcpm_tutor_turns' ) ) {
		$max_read_in_tx = $GLOBALS['wpdb']->tx;
		return true;
	}
	return false;
};
$fa_max_fail = mem( 'forget_all', 1 );
$GLOBALS['wpdb']->read_fail = null;
ck( 'Forget everything aborts and rolls back on MAX turn ID read failure inside its transaction',
	array( $fa_max_fail, $max_read_in_tx, mem( 'get_profile', 1 )['mastered'] ?? null, count( mem( 'summaries', 1 ) ) ),
	array( false, true, array( 'Exam anxiety' ), 1 ) );

// Forget summary SELECT failure rolls back profile removal and handler shows exact Forget failure message.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Exam anxiety' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Discussed exam anxiety before hooks.' );
$GLOBALS['wpdb']->read_fail = static function ( $sql ) {
	return has( $sql, 'SELECT id, body' ) && has( $sql, "kind = 'summary'" );
};
$GLOBALS['current'] = 1;
$_POST              = array( 'list' => 'mastered', 'item' => mem( 'item_hash', 'Exam anxiety' ), '_wpnonce' => wp_create_nonce( 'wpcpm_tutor_memory_forget_1' ) );
$fi_read_fail_resp  = run_handler( static function () { mem( 'handle_forget' ); } );
$GLOBALS['wpdb']->read_fail = null;
ck( 'Forget rolls back on summary SELECT failure and shows exact failure message',
	array( $fi_read_fail_resp, mem( 'get_profile', 1 )['mastered'] ?? null, count( mem( 'summaries', 1 ) ) ),
	array( 'wp_die:500:Your note was not forgotten. Try again in a moment.', array( 'Exam anxiety' ), 1 ) );

// Failed cursor read at commit aborts consolidation and changes nothing (even on first run when gen_before is 0).
fresh_tables();
add_turn( 1, 'recSTUDENT0000001', 'Turn for cursor read fail', 'Reply', '2026-12-06 12:00:00' );
script( says( '{"profile":{"mastered":["Should not commit"],"shaky":[],"preferences":[],"blockers":[]},"summary":"No."}' ) );
$fail_cursor_after_call = false;
$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) use ( &$fail_cursor_after_call ) {
	$fail_cursor_after_call = true;
	return $reply;
};
$GLOBALS['wpdb']->read_fail = static function ( $sql ) use ( &$fail_cursor_after_call ) {
	return $fail_cursor_after_call && has( $sql, 'wp_wpcpm_tutor_memory' ) && has( $sql, "kind = 'cursor'" );
};
$done_cur_fail = mem( 'consolidate' );
$GLOBALS['wpdb']->read_fail = null;
$GLOBALS['tapped'] = $base_taps;
ck( 'failed cursor read at commit aborts consolidation and changes nothing',
	array( $done_cur_fail, mem( 'get_profile', 1 )['mastered'] ?? null, mem( 'summaries', 1 ) ),
	array( 0, array(), array() ) );

// Failed purge inventory read changes nothing and returns false.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Keep on purge read fail' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-01-01', 'Old summary kept on read fail.' );
$GLOBALS['wpdb']->read_fail = static function ( $sql ) {
	return has( $sql, 'SELECT DISTINCT user_id FROM wp_wpcpm_tutor_memory' );
};
$purge_read_fail = mem( 'purge', $now + 200 * DAY_IN_SECONDS );
$GLOBALS['wpdb']->read_fail = null;
ck( 'failed purge inventory read changes nothing and returns false',
	array( $purge_read_fail, mem( 'get_profile', 1 )['mastered'] ?? null, count( mem( 'summaries', 1 ) ) ),
	array( false, array( 'Keep on purge read fail' ), 1 ) );

echo "\n=== Eraser and purge reporting, busy waits, and deleted account guarantees ===\n";

// Account lock TTL is 15 seconds (never raised to 600s).
fresh_tables();
$acct_ttl_seen = 0;
$GLOBALS['wpdb']->after = static function ( $op, $arg, $res ) use ( &$acct_ttl_seen ) {
	if ( 'query' === $op && has( $arg, 'INSERT IGNORE INTO wp_options' ) && has( $arg, 'wpcpm_tutor_memory_lock_1' ) ) {
		$acct_ttl_seen = WPCPM_Lock::until( 'wpcpm_tutor_memory_lock_1' ) - time();
	}
};
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'TTL check' ) ) );
$GLOBALS['wpdb']->after = null;
ck( 'per-account lock TTL stays at 15 seconds',
	$acct_ttl_seen >= 1 && $acct_ttl_seen <= 15,
	true );

// Eraser waits up to ACCOUNT_LOCK_TTL when lock is held; if lock clears after > 5 tries it succeeds; if still held it returns done false with busy message.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Wait erase' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Wait erase summary.' );
$waited_us_clear = 0;
$wait_lock_clear = WPCPM_Lock::take( 'wpcpm_tutor_memory_lock_1', 60 );
$wait_polls      = 0;
mem( 'for_tests', static function () use ( &$now ) { return $now; }, static function ( int $us ) use ( &$waited_us_clear, &$wait_polls, $wait_lock_clear ) {
	$waited_us_clear += $us;
	++$wait_polls;
	if ( 7 === $wait_polls ) {
		WPCPM_Lock::release( 'wpcpm_tutor_memory_lock_1', $wait_lock_clear );
	}
} );
$er_cleared = mem( 'erase', 'student-one@example.org', 1 );
ck( 'eraser waits past quick retries when account lock clears within TTL and then erases all rows',
	array( $wait_polls >= 7, $er_cleared['items_removed'], $er_cleared['items_retained'], $er_cleared['done'], (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_wpcpm_tutor_memory WHERE user_id = 1' ) ),
	array( true, true, false, true, 0 ) );

fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Busy erase' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Busy erase summary.' );
$waited_us_busy = 0;
$busy_er_lock   = WPCPM_Lock::take( 'wpcpm_tutor_memory_lock_1', 60 );
mem( 'for_tests', static function () use ( &$now ) { return $now; }, static function ( int $us ) use ( &$waited_us_busy ) {
	$waited_us_busy += $us;
} );
$er_still_busy = mem( 'erase', 'student-one@example.org', 1 );
WPCPM_Lock::release( 'wpcpm_tutor_memory_lock_1', $busy_er_lock );
mem( 'for_tests', static function () use ( &$now ) { return $now; } );
ck( 'eraser waiting through ACCOUNT_LOCK_TTL on still-held lock returns done false, items_retained true, and busy message',
	array(
		$waited_us_busy >= WPCPM_Tutor_Memory::ACCOUNT_LOCK_TTL * 1000000,
		$er_still_busy['items_removed'],
		$er_still_busy['items_retained'],
		$er_still_busy['done'],
		has( implode( ' ', $er_still_busy['messages'] ), 'being updated' ),
		(int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_wpcpm_tutor_memory WHERE user_id = 1' ),
	),
	array( true, false, true, false, true, 3 ) );

// Eraser failed DELETE reports items_removed false, items_retained true, done true, and exact failure message.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Delete fail' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Delete fail summary.' );
$GLOBALS['wpdb']->before = static function ( $op, $arg ) {
	if ( 'query' === $op && has( $arg, 'DELETE FROM wp_wpcpm_tutor_memory' ) ) {
		return false;
	}
};
$er_del_fail = mem( 'erase', 'student-one@example.org', 1 );
$GLOBALS['wpdb']->before = null;
ck( 'eraser on failed DELETE returns items_removed false, items_retained true, done true, and exact retry message',
	array(
		$er_del_fail['items_removed'],
		$er_del_fail['items_retained'],
		$er_del_fail['done'],
		$er_del_fail['messages'],
		(int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_wpcpm_tutor_memory WHERE user_id = 1' ),
	),
	array( false, true, true, array( 'AI Mentor memory could not be erased. Run the erasure again.' ), 3 ) );

// Daily purge counts rows only after COMMIT succeeds, and skips busy accounts without deleting their rows.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Purge commit fail' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-01-01', 'Old purge summary.' );
$GLOBALS['wpdb']->before = static function ( $op, $arg ) {
	if ( 'query' === $op && 'COMMIT' === $arg ) {
		return false;
	}
};
$purge_daily_rm = new ReflectionMethod( 'WPCPM_Tutor_Memory', 'purge_daily' );
if ( PHP_VERSION_ID < 80100 ) {
	$purge_daily_rm->setAccessible( true );
}
$purge_cfail_count = $purge_daily_rm->invoke( null, $now + 200 * DAY_IN_SECONDS );
$GLOBALS['wpdb']->before = null;
ck( 'daily purge counts zero rows when COMMIT fails and leaves all rows stored',
	array( $purge_cfail_count, (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_wpcpm_tutor_memory WHERE user_id = 1' ) ),
	array( 0, 3 ) );

fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Busy purge account' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-01-01', 'Busy purge summary.' );
$busy_purge_lock   = WPCPM_Lock::take( 'wpcpm_tutor_memory_lock_1', 60 );
$purge_busy_count  = mem( 'purge', $now + 200 * DAY_IN_SECONDS );
WPCPM_Lock::release( 'wpcpm_tutor_memory_lock_1', $busy_purge_lock );
ck( 'purge skips an account whose lock stays held and leaves its rows untouched',
	array( $purge_busy_count, (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_wpcpm_tutor_memory WHERE user_id = 1' ) ),
	array( 0, 3 ) );

// delete_rows() takes the account lock and waits up to ACCOUNT_LOCK_TTL when held; if still held it returns false and leaves rows untouched.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Delete rows lock' ) ) );
$waited_del_us = 0;
$del_lock_hold = WPCPM_Lock::take( 'wpcpm_tutor_memory_lock_1', 60 );
mem( 'for_tests', static function () use ( &$now ) { return $now; }, static function ( int $us ) use ( &$waited_del_us ) {
	$waited_del_us += $us;
} );
$del_held_res = mem( 'delete_rows', 1 );
WPCPM_Lock::release( 'wpcpm_tutor_memory_lock_1', $del_lock_hold );
mem( 'for_tests', static function () use ( &$now ) { return $now; } );
ck( 'delete_rows takes the account lock, waits up to ACCOUNT_LOCK_TTL, and returns false without deleting when still held',
	array( $waited_del_us >= WPCPM_Tutor_Memory::ACCOUNT_LOCK_TTL * 1000000, $del_held_res, (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_wpcpm_tutor_memory WHERE user_id = 1' ) ),
	array( true, false, 2 ) );

// Deleted account during commit leaves zero rows.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Before delete' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Summary before delete.' );
add_turn( 1, 'recSTUDENT0000001', 'New private turn', 'Reply', '2026-12-06 12:00:00' );
script( says( '{"profile":{"mastered":["Private after deletion"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Private summary."}' ) );
$saved_u1_mid = $GLOBALS['users'][1];
$GLOBALS['wpdb']->after = static function ( $op, $arg, $res ) {
	if ( 'query' === $op && has( $arg, 'UPDATE wp_wpcpm_tutor_memory' ) && has( $arg, "kind = 'profile'" ) ) {
		$GLOBALS['wpdb']->after = null;
		mem( 'forget_account', 1 );
		WPCPM_Tutor_Store::forget_account( 1 );
		unset( $GLOBALS['users'][1], $GLOBALS['umeta'][1] );
	}
};
$done_mid_del = mem( 'consolidate' );
$GLOBALS['wpdb']->after = null;
$rows_mid_del = $GLOBALS['wpdb']->get_results( 'SELECT kind, body FROM wp_wpcpm_tutor_memory WHERE user_id = 1', ARRAY_A );
$GLOBALS['users'][1] = $saved_u1_mid;
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";
ck( 'account deleted mid-commit leaves zero memory rows and consolidation returns zero',
	array( $done_mid_del, $rows_mid_del ),
	array( 0, array() ) );

// Deleted account with only a cursor row left behind is cleaned up by the very next daily purge.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Hooks' ) ) );
mem( 'forget_all', 1 );
$saved_u1_cur = $GLOBALS['users'][1];
unset( $GLOBALS['users'][1] );
mem( 'purge', $now );
$cursor_orphan_rows = $GLOBALS['wpdb']->get_results( 'SELECT kind FROM wp_wpcpm_tutor_memory WHERE user_id = 1', ARRAY_A );
$GLOBALS['users'][1] = $saved_u1_cur;
ck( 'daily purge removes a cursor-only orphan row belonging to a deleted account immediately',
	$cursor_orphan_rows,
	array() );

echo "\n=== Run lock renewal across clean-up and ineligible accounts ===\n";

// Run lock lost after ineligible account pass-over stops before the next account's work (snapshot or pass-over).
fresh_tables();
make_user( 5, 'unlisted-five', array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), 'student-five@example.org' );
$GLOBALS['records'][5] = 'recSTUDENT0000005';
add_turn( 5, 'recSTUDENT0000005', 'Ineligible turn', 'Reply', '2026-12-05 10:00:00' );
add_turn( 1, 'recSTUDENT0000001', 'Eligible turn', 'Reply', '2026-12-06 10:00:00' );
script( says( '{"profile":{"mastered":["Should not run"],"shaky":[],"preferences":[],"blockers":[]},"summary":"No."}' ) );
$armed_inelig_steal = false;
$acct1_lock_taken   = false;
$GLOBALS['wpdb']->after = static function ( $op, $arg, $res ) use ( &$armed_inelig_steal, &$acct1_lock_taken ) {
	if ( 'query' === $op && has( $arg, 'DELETE FROM wp_wpcpm_tutor_memory WHERE user_id = 5' ) ) {
		$armed_inelig_steal = true;
	}
	if ( $armed_inelig_steal && 'query' === $op && 'COMMIT' === $arg ) {
		$armed_inelig_steal = false;
		$GLOBALS['opts'][ WPCPM_Tutor_Memory::LOCK ] = (string) ( time() + 1200 );
	}
	if ( 'query' === $op && has( $arg, 'wpcpm_tutor_memory_lock_1' ) ) {
		$acct1_lock_taken = true;
	}
};
$done_lost_inelig = mem( 'consolidate' );
$GLOBALS['wpdb']->after = null;
ck( 'run lock lost after an ineligible pass-over stops before the next eligible account',
	array( $done_lost_inelig, count( $GLOBALS['seen'] ), $acct1_lock_taken ),
	array( 0, 0, false ) );

// Run lock lost during clean-up stops immediately after clean-up before querying candidates or making any model call.
fresh_tables();
mem( 'save_profile', 5, 'recSTUDENT0000005', array( 'mastered' => array( 'Stale unlisted' ) ) );
add_turn( 1, 'recSTUDENT0000001', 'Eligible turn after cleanup', 'Reply', '2026-12-06 10:00:00' );
script( says( '{"profile":{"mastered":["Should not run"],"shaky":[],"preferences":[],"blockers":[]},"summary":"No."}' ) );
$q_before_cleanup_steal = count( $GLOBALS['wpdb']->queries );
$GLOBALS['wpdb']->after = static function ( $op, $arg, $res ) {
	if ( 'query' === $op && has( $arg, 'DELETE FROM wp_wpcpm_tutor_memory WHERE user_id = 5' ) ) {
		$GLOBALS['wpdb']->after = null;
		$GLOBALS['opts'][ WPCPM_Tutor_Memory::LOCK ] = (string) ( time() + 1200 );
	}
};
$done_lost_cleanup = mem( 'consolidate' );
$GLOBALS['wpdb']->after = null;
$candidates_after_steal = array_filter(
	array_slice( $GLOBALS['wpdb']->queries, $q_before_cleanup_steal ),
	static function ( $sql ) {
		return has( $sql, 'MIN( t.created_gmt )' );
	}
);
ck( 'run lock lost during ineligible clean-up stops before querying candidates or making any model call',
	array( $done_lost_cleanup, count( $GLOBALS['seen'] ), count( $candidates_after_steal ) ),
	array( 0, 0, 0 ) );

echo "\n=== Fingerprint key durability and first-use concurrency ===\n";

// Failed key storage causes Forget and Forget everything to fail with nothing changed, and consolidation to leave account for next run.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Exam anxiety' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Worked on exam anxiety.' );
add_turn( 1, 'recSTUDENT0000001', 'New turn', 'Reply', '2026-12-06 12:00:00' );
unset( $GLOBALS['opts'][ WPCPM_Tutor_Memory::OPT_KEY ] );
$GLOBALS['wpdb']->before = static function ( $op, $arg ) {
	if ( 'query' === $op && has( $arg, 'INSERT IGNORE INTO wp_options' ) && has( $arg, WPCPM_Tutor_Memory::OPT_KEY ) ) {
		return false;
	}
};
$fi_nokey = mem( 'forget_item', 1, 'mastered', mem( 'item_hash', 'Exam anxiety' ) );
$fa_nokey = mem( 'forget_all', 1 );
script( says( '{"profile":{"mastered":["Hooks"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Hooks."}' ) );
$co_nokey = mem( 'consolidate' );
$key_still_absent = ! isset( $GLOBALS['opts'][ WPCPM_Tutor_Memory::OPT_KEY ] );
$GLOBALS['wpdb']->before = null;
ck( 'when no fingerprint key is stored and none can be stored, Forget, Forget everything, and consolidation fail without changing state',
	array(
		$fi_nokey,
		$fa_nokey,
		$co_nokey,
		count( $GLOBALS['seen'] ),
		mem( 'get_profile', 1 )['mastered'] ?? null,
		count( mem( 'summaries', 1 ) ),
		$key_still_absent,
	),
	array( false, false, 0, 0, array( 'Exam anxiety' ), 1, true ) );

// Concurrent first use: another request inserts the key between our initial read and INSERT IGNORE; both requests read back the same stored key.
fresh_tables();
unset( $GLOBALS['opts'][ WPCPM_Tutor_Memory::OPT_KEY ] );
$winner_key = bin2hex( random_bytes( 32 ) );
$GLOBALS['wpdb']->before = static function ( $op, $arg ) use ( $winner_key ) {
	if ( 'query' === $op && has( $arg, 'INSERT IGNORE INTO wp_options' ) && has( $arg, WPCPM_Tutor_Memory::OPT_KEY ) ) {
		$GLOBALS['wpdb']->before = null;
		$GLOBALS['opts'][ WPCPM_Tutor_Memory::OPT_KEY ] = $winner_key;
	}
};
$hash_raced = mem( 'forgotten_hash', 'Exam anxiety' );
$GLOBALS['wpdb']->before = null;
$hash_second = mem( 'forgotten_hash', 'Exam anxiety' );
ck( 'concurrent first uses of the fingerprint key both read back the single stored winner key',
	array(
		$GLOBALS['opts'][ WPCPM_Tutor_Memory::OPT_KEY ] ?? '',
		$hash_raced === $hash_second,
		$hash_raced === hash_hmac( 'sha256', 'exam anxiety', hex2bin( $winner_key ) ),
	),
	array( $winner_key, true, true ) );

echo "\n=== Administrators view strict no-read gate for ineligible records ===\n";

foreach ( array( 'not_student', 'no_record' ) as $inelig_mode ) {
	fresh_tables();
	mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'INELIG_GATE_NOTE' ) ) );
	mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'INELIG_GATE_SUMMARY.' );
	add_turn( 1, 'recSTUDENT0000001', 'Turn', 'Reply', '2026-12-06 10:00:00' );
	$orig_roles_1 = $GLOBALS['users'][1]->roles;
	$orig_rec_1   = $GLOBALS['records'][1];
	if ( 'not_student' === $inelig_mode ) {
		$GLOBALS['users'][1]->roles = array( 'wpcpm_mentor' );
	} else {
		unset( $GLOBALS['records'][1] );
	}
	$GLOBALS['current'] = 4;
	$_GET['wpcpm_tutor_record'] = 'recSTUDENT0000001';
	$q_gate = count( $GLOBALS['wpdb']->queries );
	ob_start();
	WPCPM_Tutor_Transcripts_View::render_view( WPCPM_Administrators_Dashboard::page_name() );
	$gate_html = (string) ob_get_clean();
	unset( $_GET['wpcpm_tutor_record'] );
	$gate_mem_q = array_filter( array_slice( $GLOBALS['wpdb']->queries, $q_gate ), static function ( $sql ) { return has( $sql, 'wpcpm_tutor_memory' ); } );
	$GLOBALS['users'][1]->roles = $orig_roles_1;
	$GLOBALS['records'][1]      = $orig_rec_1;
	ck( 'Administrators view runs zero memory-table queries for ' . $inelig_mode . ' record',
		array( has( $gate_html, 'INELIG_GATE_NOTE' ), count( $gate_mem_q ) ),
		array( false, 0 ) );
}

echo "\n=== Cursor ID generation ABA guard and consolidation generation increment ===\n";

// Erasure then Forget everything during model call produces same generation number on a new cursor row ID; stale answer is dropped.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Initial' ) ) );
add_turn( 1, 'recSTUDENT0000001', 'Old private turn', 'Reply', '2026-12-06 10:00:00' );
script( says( '{"profile":{"mastered":["STALE_PRIVATE_TOPIC"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Stale."}' ) );
$gen_aba_trace = array();
$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) use ( &$gen_aba_trace ) {
	$gen_aba_trace[] = mem( 'generation', 1 );
	mem( 'erase', 'student-one@example.org', 1 );
	$gen_aba_trace[] = mem( 'generation', 1 );
	mem( 'forget_all', 1 );
	$gen_aba_trace[] = mem( 'generation', 1 );
	return $reply;
};
$done_aba = mem( 'consolidate' );
$GLOBALS['tapped'] = $base_taps;
ck( 'erasure then Forget everything during model call returns generation to 1 on a new cursor ID and still drops stale answer',
	array( $gen_aba_trace, $done_aba, mem( 'get_profile', 1 )['mastered'] ?? null ),
	array( array( 1, 0, 1 ), 0, array() ) );

// Successful consolidation increments cursor generation by exactly one inside its transaction.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Hooks' ) ) );
add_turn( 1, 'recSTUDENT0000001', 'Next practice', 'Reply', '2026-12-06 10:00:00' );
script( says( '{"profile":{"mastered":["Hooks","Filters"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Worked on filters."}' ) );
$gen_before_inc = mem( 'generation', 1 );
$q_gen_inc      = count( $GLOBALS['wpdb']->queries );
$done_gen_inc   = mem( 'consolidate' );
$gen_after_inc  = mem( 'generation', 1 );
$inc_queries    = array_slice( $GLOBALS['wpdb']->queries, $q_gen_inc );
$tx_begin_idx   = null;
$tx_cursor_idx  = null;
$tx_commit_idx  = null;
foreach ( $inc_queries as $idx => $qsql ) {
	if ( 'BEGIN TRANSACTION' === $qsql ) {
		$tx_begin_idx = $idx;
	}
	if ( has( $qsql, 'UPDATE wp_wpcpm_tutor_memory' ) && has( $qsql, "kind = 'cursor'" ) ) {
		$tx_cursor_idx = $idx;
	}
	if ( 'COMMIT' === $qsql ) {
		$tx_commit_idx = $idx;
	}
}
ck( 'successful consolidation increments cursor generation by one inside the SQL transaction',
	array(
		$done_gen_inc,
		$gen_after_inc,
		is_int( $tx_begin_idx ) && is_int( $tx_cursor_idx ) && is_int( $tx_commit_idx ) && $tx_begin_idx < $tx_cursor_idx && $tx_cursor_idx < $tx_commit_idx,
	),
	array( 1, $gen_before_inc + 1, true ) );

echo "\n=== Forgotten notes do not return through nightly summaries ===\n";

// Forget moves cursor past existing turns (leaving turns in store), so same-day earlier turns are not consolidated that night.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'blockers' => array( 'Exam anxiety' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Talked about exam anxiety.' );
add_turn( 1, 'recSTUDENT0000001', 'Still worried about the exam', 'Reply', '2026-12-07 09:00:00' );
mem( 'forget_item', 1, 'blockers', mem( 'item_hash', 'Exam anxiety' ) );
script( says( '{"profile":{"mastered":[],"shaky":[],"preferences":[],"blockers":["Exam anxiety","Anxiety before exams"]},"summary":"Talked about exam anxiety again."}' ) );
mem( 'consolidate' );
$card_after_p13b = WPCPM_Tutor_Card::panel( $GLOBALS['users'][1] );
ck( 'Forget moves cursor past existing turns so earlier same-day turns are not re-consolidated while transcripts stay',
	array(
		count( $GLOBALS['seen'] ),
		count( WPCPM_Tutor_Store::by_record( 'recSTUDENT0000001' ) ),
		mem( 'latest_summary', 1 ),
		has( strtolower( $card_after_p13b ), 'exam anxiety' ),
	),
	array( 0, 2, null, false ) );

// At commit, a summary sentence containing a word run whose keyed fingerprint is forgotten is dropped (while unrelated sentences stay).
add_turn( 1, 'recSTUDENT0000001', 'Afternoon practice on hooks', 'Reply', '2026-12-07 15:00:00' );
script( says( '{"profile":{"mastered":["Hooks"],"shaky":[],"preferences":[],"blockers":["Exam anxiety"]},"summary":"Talked about exam anxiety again. Practiced action hooks."}' ) );
mem( 'consolidate' );
$card_after_sent_drop = WPCPM_Tutor_Card::panel( $GLOBALS['users'][1] );
ck( 'at commit, summary sentences repeating a forgotten word run are dropped while unrelated sentences stay',
	array(
		mem( 'get_profile', 1 )['blockers'] ?? null,
		mem( 'latest_summary', 1 )['body'] ?? null,
		has( strtolower( $card_after_sent_drop ), 'exam anxiety' ),
	),
	array( array(), 'Practiced action hooks.', false ) );

// If every sentence in the returned summary repeats a forgotten note, no summary is stored and the card shows none.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'blockers' => array( 'Exam anxiety' ) ) );
mem( 'forget_item', 1, 'blockers', mem( 'item_hash', 'Exam anxiety' ) );
add_turn( 1, 'recSTUDENT0000001', 'Afternoon follow-up', 'Reply', '2026-12-07 16:00:00' );
script( says( '{"profile":{"mastered":["Filters"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Talked about exam anxiety again."}' ) );
mem( 'consolidate' );
ck( 'when every summary sentence repeats a forgotten note, no summary is stored and the profile still commits',
	array( mem( 'get_profile', 1 )['mastered'] ?? null, mem( 'latest_summary', 1 ) ),
	array( array( 'Filters' ), null ) );

echo "\n=== Stored day summary filtered before consolidation prompt and cleanup re-check under lock ===\n";

// Existing day summary is re-filtered with identity tokens before entering consolidation prompt.
fresh_tables();
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-07', 'Zelda set up a local site.' );
$orig_dn_1 = $GLOBALS['users'][1]->display_name;
$GLOBALS['users'][1]->display_name = 'Zelda Example';
add_turn( 1, 'recSTUDENT0000001', 'Afternoon block themes', 'Reply', '2026-12-07 15:00:00' );
script( says( '{"profile":{"mastered":["Block themes"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Worked on block themes."}' ) );
mem( 'consolidate' );
$GLOBALS['users'][1]->display_name = $orig_dn_1;
ck( 'stored day summary is filtered against current identity tokens before going to the consolidation provider',
	array( count( $GLOBALS['seen'] ), has( $GLOBALS['seen'][0]['prompt'] ?? '', 'Zelda' ), has( $GLOBALS['seen'][0]['prompt'] ?? '', 'set up a local site.' ) ),
	array( 1, false, true ) );

// Clean-up re-checks eligibility under the account lock and leaves a re-listed account untouched.
fresh_tables();
mem( 'save_profile', 2, 'recSTUDENT0000002', array( 'mastered' => array( 'Keep if relisted' ) ) );
mem( 'save_summary', 2, 'recSTUDENT0000002', '2026-12-06', 'Keep summary if relisted.' );
$GLOBALS['opts']['settings']['tutor_accounts'] = 'student-one';
$GLOBALS['wpdb']->before = static function ( $op, $arg ) {
	if ( 'query' === $op && has( $arg, 'INSERT IGNORE INTO wp_options' ) && has( $arg, 'wpcpm_tutor_memory_lock_2' ) ) {
		$GLOBALS['wpdb']->before = null;
		$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";
	}
};
mem( 'purge', $now );
$GLOBALS['wpdb']->before = null;
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";
ck( 'clean-up re-checks eligibility under the account lock and leaves a re-listed account untouched',
	array( mem( 'get_profile', 2 )['mastered'] ?? null, mem( 'latest_summary', 2 )['body'] ?? null ),
	array( array( 'Keep if relisted' ), 'Keep summary if relisted.' ) );

echo "\n=== Filter updates: school words, personal WordPress.com sites, code names, dates with times, leading dots, and first-sentence limit ===\n";

// School words list leaves out subject and nationality words (plus college and national) while still matching full school phrase and distinctive city/name words.
$school_cases = array(
	array( 41, 'Riverside University of Technology', array( 'Learning about assistive technology', 'Technology stack choices', 'Studies at Riverside University of Technology', 'Met at Riverside' ), array( 'Learning about assistive technology', 'Technology stack choices', '', '' ) ),
	array( 42, 'Lakeside University of Economics and Business', array( 'Building a small business site', 'Economics of open source', 'Lakeside University of Economics and Business' ), array( 'Building a small business site', 'Economics of open source', '' ) ),
	array( 43, 'Hillview Academy of Information Technology', array( 'Information architecture basics', 'Learning WordPress with information from the handbook' ), array( 'Information architecture basics', 'Learning WordPress with information from the handbook' ) ),
	array( 44, 'Eastport Institute of Media and Design', array( 'Media library uploads', 'Block design patterns', 'Design system tokens' ), array( 'Media library uploads', 'Block design patterns', 'Design system tokens' ) ),
	array( 45, 'Northgate University of Science and Engineering', array( 'Computer science basics', 'Prompt engineering for the AI Mentor' ), array( 'Computer science basics', 'Prompt engineering for the AI Mentor' ) ),
	array( 46, 'Polish-Ukrainian Institute of Management', array( 'Contributing Polish translations', 'Content management basics' ), array( 'Contributing Polish translations', 'Content management basics' ) ),
	array( 47, 'National Riverside College', array( 'College project deadline', 'National holiday schedule', 'National Riverside College' ), array( 'College project deadline', 'National holiday schedule', '' ) ),
);
$school_got  = array();
$school_want = array();
foreach ( $school_cases as $sc ) {
	make_user( $sc[0], 'student-' . $sc[0], array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), 'student-' . $sc[0] . '@example.org' );
	$GLOBALS['umeta'][ $sc[0] ]['wpcpm_student_program'] = array( 'institution' => $sc[1] );
	$stoks = mem( 'identity_tokens', $sc[0] );
	foreach ( $sc[2] as $idx => $sitem ) {
		$school_got[]  = mem( 'clean_item', $sitem, $stoks );
		$school_want[] = $sc[3][ $idx ];
	}
}
ck( 'school filter leaves out common subject, type, and nationality words while matching full school phrases and distinctive words',
	$school_got,
	$school_want );

// Personal wordpress.com subdomains stripped; bare wordpress.com, wordpress.org/subdomains, wordcamp.org/subdomains, github.com, developer.mozilla.org, and code names kept.
ck( 'personal wordpress.com subdomains are stripped while bare topic hosts and code names stay',
	array(
		mem( 'clean_item', 'Started a blog at testovamira.wordpress.com' ),
		mem( 'clean_item', 'Portfolio on mtestova.wordpress.com and on WordPress.org' ),
		mem( 'clean_item', 'Uses wordpress.com and warsaw.wordcamp.org' ),
		mem( 'clean_item', 'Pushes to github.com' ),
		mem( 'clean_item', 'Reads developer.mozilla.org' ),
		mem( 'clean_item', 'Profile at github.com/student-one' ),
		mem( 'clean_item', 'Learning wp.data selectors' ),
		mem( 'clean_item', 'Confused by wp.hooks vs PHP hooks' ),
		mem( 'clean_item', 'Uses wp.apiFetch in a block' ),
		mem( 'clean_item', 'Uses React.useState in the editor' ),
		mem( 'clean_item', 'jQuery.ajax calls in an old plugin' ),
		mem( 'clean_item', 'Uses window.location and document.querySelector' ),
		mem( 'clean_item', 'Debugging with console.log' ),
		mem( 'clean_item', 'Calls helper.myFunc in PHP' ),
		mem( 'clean_item', 'Learned hooks.Next step is filters' ),
		mem( 'clean_item', 'Visited EXAMPLE.COM yesterday' ),
	),
	array(
		'Started a blog at',
		'Portfolio on and on WordPress.org',
		'Uses wordpress.com and warsaw.wordcamp.org',
		'Pushes to github.com',
		'Reads developer.mozilla.org',
		'Profile at',
		'Learning wp.data selectors',
		'Confused by wp.hooks vs PHP hooks',
		'Uses wp.apiFetch in a block',
		'Uses React.useState in the editor',
		'jQuery.ajax calls in an old plugin',
		'Uses window.location and document.querySelector',
		'Debugging with console.log',
		'Calls helper.myFunc in PHP',
		'Learned step is filters',
		'Visited yesterday',
	) );

// Leading-dot words (.htaccess, .NET, .env) survive repeated cleaning and round-trip storage; dates with times are kept whole.
fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Learning .NET and ASP.NET' ) ) );
ck( 'leading-dot words survive repeated cleaning and storage round-trip, and dates with times stay whole',
	array(
		mem( 'clean_item', mem( 'clean_item', 'Edits wp-config.php and .htaccess' ) ),
		mem( 'clean_item', mem( 'clean_item', 'Learning .NET and ASP.NET' ) ),
		mem( 'clean_item', mem( 'clean_item', 'Keeps secrets in .env files' ) ),
		mem( 'get_profile', 1 )['mastered'] ?? null,
		mem( 'clean_item', 'Exam on 2026-12-15 10:30' ),
		mem( 'clean_item', 'Deadline 15.12.2026 09:45' ),
		mem( 'clean_item', 'Call me on +48 600 123 456' ),
	),
	array(
		'Edits wp-config.php and .htaccess',
		'Learning .NET and ASP.NET',
		'Keeps secrets in .env files',
		array( 'Learning .NET and ASP.NET' ),
		'Exam on 2026-12-15 10:30',
		'Deadline 15.12.2026 09:45',
		'Call me on',
	) );

// First sentence longer than SUMMARY_MAX fails validation rather than hard-cutting.
fresh_tables();
$too_long_sentence = str_repeat( 'word ', 130 ) . 'end.';
add_turn( 1, 'recSTUDENT0000001', 'Topic', 'Reply', '2026-12-06 10:00:00' );
script( says( wp_json_encode( array( 'profile' => array( 'mastered' => array( 'Hooks' ), 'shaky' => array(), 'preferences' => array(), 'blockers' => array() ), 'summary' => $too_long_sentence ) ) ) );
$done_over_sent = mem( 'consolidate' );
$cur_over_sent  = $GLOBALS['wpdb']->get_row( "SELECT tries FROM wp_wpcpm_tutor_memory WHERE user_id = 1 AND kind = 'cursor'", ARRAY_A );
ck( 'a first sentence longer than SUMMARY_MAX fails validation with no hard cut',
	array(
		mem( 'clean_summary', $too_long_sentence ),
		$done_over_sent,
		(int) ( $cur_over_sent['tries'] ?? 0 ),
		mem( 'latest_summary', 1 ),
	),
	array( '', 0, 1, null ) );

echo "\n=== Administrators view unified shared-account flag ===\n";

fresh_tables();
make_user( 21, 'student-twentyone', array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), 'student-twentyone@example.org' );
$GLOBALS['records'][21] = 'recSTUDENT0000001';
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two\nstudent-twentyone";
// Case 1: two accounts in transcript, only one has memory.
add_turn( 1, 'recSTUDENT0000001', 'From account 1', 'Reply 1', '2026-12-06 10:00:00' );
add_turn( 21, 'recSTUDENT0000001', 'From account 21', 'Reply 21', '2026-12-06 11:00:00' );
mem( 'save_profile', 21, 'recSTUDENT0000001', array( 'mastered' => array( 'Only 21 memory' ) ) );
$GLOBALS['current'] = 4;
$_GET['wpcpm_tutor_record'] = 'recSTUDENT0000001';
ob_start();
WPCPM_Tutor_Transcripts_View::render_view( WPCPM_Administrators_Dashboard::page_name() );
$d2_case1 = (string) ob_get_clean();
unset( $_GET['wpcpm_tutor_record'] );

// Case 2: one account in transcript, two accounts have memory.
fresh_tables();
add_turn( 1, 'recSTUDENT0000001', 'Only account 1 turn', 'Reply 1', '2026-12-06 10:00:00' );
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Account 1 note' ) ) );
mem( 'save_profile', 21, 'recSTUDENT0000001', array( 'mastered' => array( 'Account 21 note' ) ) );
$_GET['wpcpm_tutor_record'] = 'recSTUDENT0000001';
ob_start();
WPCPM_Tutor_Transcripts_View::render_view( WPCPM_Administrators_Dashboard::page_name() );
$d2_case2 = (string) ob_get_clean();
unset( $_GET['wpcpm_tutor_record'] );
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";

ck( 'Administrators view uses one shared-account flag across both transcript rows and memory headings, labeling Student rows only',
	array(
		has( $d2_case1, '<h4>Account #21</h4>' ),
		has( $d2_case1, 'Student (Account #1)' ),
		has( $d2_case1, 'Student (Account #21)' ),
		has( $d2_case1, 'AI Mentor (Account #21)' ),
		has( $d2_case2, '<h4>Account #1</h4>' ),
		has( $d2_case2, '<h4>Account #21</h4>' ),
		has( $d2_case2, 'Student (Account #1)' ),
		has( $d2_case2, 'AI Mentor (Account #1)' ),
	),
	array( true, true, true, false, true, true, true, false ) );

echo "\n=== Personal WordPress.com code-prefix sites and code-name boundaries ===\n";

$filter_id_user = make_user( 48, 'mira-testova', array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), 'mira-testova@example.org' );
$filter_id_user->display_name = 'Mira Testova';
$GLOBALS['umeta'][48]['wpcpm_student_program'] = array( 'institution' => 'Riverside University of Technology' );
$filter_id_tokens = mem( 'identity_tokens', 48 );
ck( 'code-prefix personal wordpress.com subdomains are stripped in any case while bare wordpress.com and code names stay',
	array(
		mem( 'clean_item', 'wp.wordpress.com', $filter_id_tokens ),
		mem( 'clean_item', 'react.wordpress.com', $filter_id_tokens ),
		mem( 'clean_item', 'jquery.wordpress.com', $filter_id_tokens ),
		mem( 'clean_item', 'console.wordpress.com', $filter_id_tokens ),
		mem( 'clean_item', 'document.wordpress.com', $filter_id_tokens ),
		mem( 'clean_item', 'window.wordpress.com', $filter_id_tokens ),
		mem( 'clean_item', 'wp.mtestova.wordpress.com', $filter_id_tokens ),
		mem( 'clean_item', 'WP.WordPress.Com', $filter_id_tokens ),
		mem( 'clean_item', 'React.WORDPRESS.COM', $filter_id_tokens ),
		mem( 'clean_item', 'Reads wordpress.com docs', $filter_id_tokens ),
		mem( 'clean_item', 'Uses wp.apiFetch and React.useState', $filter_id_tokens ),
		in_array( '.wordpress.com', WPCPM_Tutor_Memory::ALLOWED_HOST_SUFFIXES, true ),
	),
	array( '', '', '', '', '', '', '', '', '', 'Reads wordpress.com docs', 'Uses wp.apiFetch and React.useState', false ) );

fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Portfolio is react.wordpress.com' ) ) );
add_turn( 1, 'recSTUDENT0000001', 'New lesson', 'Reply', '2026-12-06 10:00:00' );
script( says( '{"profile":{"mastered":["New lesson"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Worked on hooks."}' ) );
mem( 'consolidate' );
$prompt_after_save_wpcom = $GLOBALS['seen'][0]['prompt'] ?? '';

fresh_tables();
$GLOBALS['wpdb']->insert(
	'wp_wpcpm_tutor_memory',
	array(
		'user_id'        => 1,
		'student_record' => 'recSTUDENT0000001',
		'kind'           => 'profile',
		'day'            => '',
		'body'           => wp_json_encode( array( 'mastered' => array( 'Portfolio is react.wordpress.com' ), 'shaky' => array(), 'preferences' => array(), 'blockers' => array(), 'forgotten' => array() ) ),
		'last_turn_id'   => 0,
		'tries'          => 0,
		'failed_turn_id' => 0,
		'updated_at'     => '2026-12-06 09:00:00',
	)
);
add_turn( 1, 'recSTUDENT0000001', 'New lesson', 'Reply', '2026-12-06 10:00:00' );
script( says( '{"profile":{"mastered":["New lesson"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Worked on hooks."}' ) );
mem( 'consolidate' );
$prompt_after_raw_wpcom = $GLOBALS['seen'][0]['prompt'] ?? '';
ck( 'stored profile item holding a code-prefix personal wordpress.com site never reaches the consolidation provider prompt',
	array( has( $prompt_after_save_wpcom, 'react.wordpress.com' ), has( $prompt_after_raw_wpcom, 'react.wordpress.com' ) ),
	array( false, false ) );

ck( 'all-uppercase code suffix such as helper.URL is stripped along with EXAMPLE.COM while mixed-case helper.myFunc stays',
	array( mem( 'clean_item', 'helper.URL' ), mem( 'clean_item', 'EXAMPLE.COM' ), mem( 'clean_item', 'helper.myFunc' ) ),
	array( '', '', 'helper.myFunc' ) );

echo "\n=== Re-entrant account deletion draining across writers and commit boundaries ===\n";

$delete_account_one = static function () {
	mem( 'forget_account', 1 );
	WPCPM_Tutor_Store::forget_account( 1 );
	unset( $GLOBALS['users'][1], $GLOBALS['umeta'][1] );
};
$restore_account_one = static function () {
	make_user( 1, 'student-one', array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), 'student-one@example.org' );
	$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";
};

foreach ( array( 'before', 'after' ) as $commit_boundary ) {
	fresh_tables();
	$restore_account_one();
	mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Existing topic' ) ) );
	mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Existing summary.' );
	add_turn( 1, 'recSTUDENT0000001', 'New lesson', 'Reply', '2026-12-06 10:00:00' );
	script( says( '{"profile":{"mastered":["New lesson"],"shaky":[],"preferences":[],"blockers":[]},"summary":"New lesson summary."}' ) );
	$GLOBALS['wpdb']->$commit_boundary = static function ( $kind, $sql ) use ( $delete_account_one ) {
		if ( 'query' === $kind && 'COMMIT' === $sql ) {
			$GLOBALS['wpdb']->before = null;
			$GLOBALS['wpdb']->after  = null;
			$delete_account_one();
		}
	};
	$done_boundary = mem( 'consolidate' );
	$GLOBALS['wpdb']->before = null;
	$GLOBALS['wpdb']->after  = null;
	$rows_boundary = count( $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory WHERE user_id = 1', ARRAY_A ) );
	$gone_boundary = false === get_userdata( 1 );
	$lock_boundary = WPCPM_Lock::until( mem( 'account_lock_name', 1 ) );
	$restore_account_one();
	ck( 'account deleted immediately ' . $commit_boundary . ' COMMIT in consolidation leaves zero rows, releases lock, and reports zero consolidated',
		array( $done_boundary, $rows_boundary, $gone_boundary, $lock_boundary ),
		array( 0, 0, true, 0 ) );
}

foreach ( array( 'save_profile', 'save_summary', 'forget_item', 'forget_all' ) as $writer_op ) {
	fresh_tables();
	$restore_account_one();
	mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Existing topic' ) ) );
	mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Existing summary.' );
	add_turn( 1, 'recSTUDENT0000001', 'New lesson', 'Reply', '2026-12-06 10:00:00' );
	$writer_armed = false;
	$GLOBALS['wpdb']->after = static function ( $kind, $sql ) use ( $writer_op, &$writer_armed, $delete_account_one ) {
		if ( $writer_armed || 'query' !== $kind ) {
			return;
		}
		$hit = ( 'save_profile' === $writer_op && has( $sql, "kind = 'profile'" ) && has( $sql, 'UPDATE wp_wpcpm_tutor_memory' ) )
			|| ( 'save_summary' === $writer_op && has( $sql, "kind = 'summary'" ) && has( $sql, 'UPDATE wp_wpcpm_tutor_memory' ) )
			|| ( 'forget_item' === $writer_op && has( $sql, "kind = 'profile'" ) && has( $sql, 'UPDATE wp_wpcpm_tutor_memory' ) )
			|| ( 'forget_all' === $writer_op && has( $sql, 'DELETE FROM wp_wpcpm_tutor_memory' ) );
		if ( $hit ) {
			$writer_armed = true;
			$delete_account_one();
		}
	};
	if ( 'save_profile' === $writer_op ) {
		$writer_res = mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'New lesson' ) ) );
	} elseif ( 'save_summary' === $writer_op ) {
		$writer_res = mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Updated summary.' );
	} elseif ( 'forget_item' === $writer_op ) {
		$writer_res = mem( 'forget_item', 1, 'mastered', mem( 'item_hash', 'Existing topic' ) );
	} else {
		$writer_res = mem( 'forget_all', 1 );
	}
	$GLOBALS['wpdb']->after = null;
	$writer_rows = count( $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory WHERE user_id = 1', ARRAY_A ) );
	$writer_gone = false === get_userdata( 1 );
	$writer_lock = WPCPM_Lock::until( mem( 'account_lock_name', 1 ) );
	$restore_account_one();
	ck( 'account deleted inside ' . $writer_op . ' leaves zero rows, releases lock, and returns false',
		array( $writer_res, $writer_rows, $writer_gone, $writer_lock ),
		array( false, 0, true, 0 ) );
}

fresh_tables();
$restore_account_one();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Existing topic' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Existing summary.' );
add_turn( 1, 'recSTUDENT0000001', 'New lesson', 'Reply', '2026-12-06 10:00:00' );
script( says( '{"profile":{"mastered":["New lesson"],"shaky":[],"preferences":[],"blockers":[]},"summary":"New lesson summary."}' ) );
$fail_del_fired = false;
$GLOBALS['wpdb']->after = static function ( $kind, $sql ) use ( &$fail_del_fired, $delete_account_one ) {
	if ( ! $fail_del_fired && 'query' === $kind && has( $sql, 'UPDATE wp_wpcpm_tutor_memory' ) && has( $sql, "kind = 'profile'" ) ) {
		$fail_del_fired = true;
		$delete_account_one();
	}
};
$GLOBALS['wpdb']->before = static function ( $kind, $sql ) {
	if ( 'query' === $kind && has( $sql, 'DELETE FROM wp_wpcpm_tutor_memory' ) ) {
		return false;
	}
};
$done_failed_drain = mem( 'consolidate' );
$GLOBALS['wpdb']->before = null;
$GLOBALS['wpdb']->after  = null;
$deleting_prop = new ReflectionProperty( 'WPCPM_Tutor_Memory', 'deleting' );
if ( PHP_VERSION_ID < 80100 ) {
	$deleting_prop->setAccessible( true );
}
$pending_while_failing = $deleting_prop->getValue();
$rows_while_failing    = count( $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory WHERE user_id = 1', ARRAY_A ) );
$raw_while_failing     = (string) $GLOBALS['wpdb']->get_var( "SELECT body FROM wp_wpcpm_tutor_memory WHERE user_id = 1 AND kind = 'profile'" );
$retry_drain_save      = mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Should not write' ) ) );
$pending_after_retry   = $deleting_prop->getValue();
$rows_after_retry      = count( $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory WHERE user_id = 1', ARRAY_A ) );
$restore_account_one();
ck( 'failed mid-commit deletion keeps the pending deletion flag until a later DELETE succeeds',
	array( $done_failed_drain, $rows_while_failing, has( $raw_while_failing, 'New lesson' ), isset( $pending_while_failing[1] ), $retry_drain_save, $rows_after_retry, $pending_after_retry ),
	array( 0, 3, false, true, false, 0, array() ) );

echo "\n=== Keyed filter fail-closed behavior and single-read key threading ===\n";

fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Exam anxiety' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Discussed exam anxiety.' );
mem( 'forget_item', 1, 'mastered', mem( 'item_hash', 'Exam anxiety' ) );
add_turn( 1, 'recSTUDENT0000001', 'New lesson', 'Reply', '2026-12-06 10:00:00' );
$rows_before_key_fail = $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory ORDER BY id', ARRAY_A );
script( says( '{"profile":{"mastered":["Exam anxiety"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Talked about exam anxiety."}' ) );
$key_read_count = 0;
$key_read_fails = 0;
$GLOBALS['wpdb']->read_fail = static function ( $sql ) use ( &$key_read_count, &$key_read_fails ) {
	if ( has( $sql, "option_name = 'wpcpm_tutor_memory_key'" ) ) {
		++$key_read_count;
		if ( $key_read_count >= 3 ) {
			++$key_read_fails;
			return true;
		}
	}
	return false;
};
$done_key_write_fail = mem( 'consolidate' );
$GLOBALS['wpdb']->read_fail = null;
$rows_after_key_fail = $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory ORDER BY id', ARRAY_A );
$raw_profile_key_fail = (string) $GLOBALS['wpdb']->get_var( "SELECT body FROM wp_wpcpm_tutor_memory WHERE user_id = 1 AND kind = 'profile'" );
ck( 'fingerprint key read failure after initial guards rolls back consolidation without storing forgotten items or moving cursor',
	array( $done_key_write_fail, $key_read_fails > 0, $rows_after_key_fail === $rows_before_key_fail, has( $raw_profile_key_fail, 'Exam anxiety' ) ),
	array( 0, true, true, false ) );

fresh_tables();
$blocked_hash = mem( 'forgotten_hash', 'Exam anxiety' );
$clean_list_rm = new ReflectionMethod( 'WPCPM_Tutor_Memory', 'clean_list' );
$strip_sent_rm = new ReflectionMethod( 'WPCPM_Tutor_Memory', 'strip_forgotten_sentences' );
if ( PHP_VERSION_ID < 80100 ) {
	$clean_list_rm->setAccessible( true );
	$strip_sent_rm->setAccessible( true );
}
$GLOBALS['wpdb']->read_fail = static function ( $sql ) {
	return has( $sql, "option_name = 'wpcpm_tutor_memory_key'" );
};
$clean_list_failed = $clean_list_rm->invoke( null, array( 'Exam anxiety', 'Hooks' ), 8, array( $blocked_hash => true ) );
$strip_sent_failed = $strip_sent_rm->invoke( null, 'Talked about exam anxiety.', array( $blocked_hash ) );
$GLOBALS['wpdb']->read_fail = null;
$key_reads_for_many = 0;
$GLOBALS['wpdb']->before = static function ( $kind, $sql ) use ( &$key_reads_for_many ) {
	if ( 'get_var' === $kind && has( $sql, "option_name = 'wpcpm_tutor_memory_key'" ) ) {
		++$key_reads_for_many;
	}
};
mem(
	'normalize_profile',
	array(
		'mastered'    => array( 'Hooks', 'Filters', 'Blocks' ),
		'shaky'       => array( 'REST API', 'Nonces', 'Capabilities' ),
		'preferences' => array( 'Short examples', 'Step by step' ),
		'blockers'    => array( 'Exam anxiety', 'CSS grid' ),
		'forgotten'   => array( $blocked_hash ),
	)
);
$GLOBALS['wpdb']->before = null;
ck( 'keyed list and summary filters fail closed when the fingerprint key cannot be read and do not read the key per item',
	array( $clean_list_failed, $strip_sent_failed, $key_reads_for_many ),
	array(
		array( 'ok' => false, 'items' => array() ),
		array( 'ok' => false, 'summary' => '' ),
		1,
	) );

echo "\n=== First-ever consolidation with memory-only erasure ===\n";

fresh_tables();
add_turn( 1, 'recSTUDENT0000001', 'First private topic', 'Reply', '2026-12-06 10:00:00' );
script( says( '{"profile":{"mastered":["Stale private topic"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Stale private summary."}' ) );
$first_erased    = null;
$erase_sql_log   = array();
$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) use ( &$first_erased, &$erase_sql_log ) {
	$q_before      = count( $GLOBALS['wpdb']->queries );
	$first_erased  = mem( 'erase', 'student-one@example.org' );
	$erase_sql_log = array_slice( $GLOBALS['wpdb']->queries, $q_before );
	return $reply;
};
$done_first_erase = mem( 'consolidate' );
$GLOBALS['tapped'] = $base_taps;
$erase_tx_or_write = array_values(
	array_filter(
		$erase_sql_log,
		static function ( $sql ) {
			return 1 === preg_match( '/^(START|BEGIN|COMMIT|ROLLBACK)/i', $sql )
				|| ( has( $sql, 'wp_wpcpm_tutor_memory' ) && 1 === preg_match( '/^(INSERT|UPDATE|REPLACE)/i', $sql ) );
		}
	)
);
ck( 'memory-only erasure during a first-ever consolidation drops the stale reply and leaves zero rows',
	array(
		$done_first_erase,
		$first_erased['done'] ?? null,
		$first_erased['items_retained'] ?? null,
		$first_erased['messages'] ?? null,
		count( $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory WHERE user_id = 1', ARRAY_A ) ),
		$erase_tx_or_write,
	),
	array( 0, true, false, array(), 0, array() ) );

echo "\n=== START exception lifecycle and broken-rollback safeguard ===\n";

fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Original before start throw' ) ) );
mem( 'forgotten_hash', 'Key init' );
$lock_at_start_rollback = 0;
$GLOBALS['wpdb']->before = static function ( $kind, $sql ) use ( &$lock_at_start_rollback ) {
	if ( 'query' === $kind && 'ROLLBACK' === $sql ) {
		$lock_at_start_rollback = WPCPM_Lock::until( mem( 'account_lock_name', 1 ) );
	}
};
$GLOBALS['wpdb']->after = static function ( $kind, $sql ) {
	if ( 'query' === $kind && 'START TRANSACTION' === $sql ) {
		throw new RuntimeException( 'exception after START' );
	}
};
$start_throw_res    = null;
$start_throw_answer = run_handler( static function () use ( &$start_throw_res ) {
	$start_throw_res = mem( 'forget_all', 1 );
} );
$GLOBALS['wpdb']->before = null;
$GLOBALS['wpdb']->after  = null;
$start_tx_open = $GLOBALS['wpdb']->tx;
if ( $start_tx_open ) {
	$GLOBALS['wpdb']->query( 'ROLLBACK' );
}
ck( 'exception thrown after START TRANSACTION rolls back before releasing the account lock',
	array(
		$start_throw_answer,
		$start_throw_res,
		$start_tx_open,
		$lock_at_start_rollback > 0,
		WPCPM_Lock::until( mem( 'account_lock_name', 1 ) ),
		mem( 'get_profile', 1 )['mastered'] ?? null,
	),
	array( 'returned', false, false, true, 0, array( 'Original before start throw' ) ) );

foreach ( array( 'false', 'throw' ) as $rb_mode ) {
	fresh_tables();
	mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Original topic' ) ) );
	mem( 'forgotten_hash', 'Key init' );
	$GLOBALS['wpdb']->before = static function ( $kind, $sql ) use ( $rb_mode ) {
		if ( 'query' === $kind && 'COMMIT' === $sql ) {
			return false;
		}
		if ( 'query' === $kind && 'ROLLBACK' === $sql ) {
			if ( 'throw' === $rb_mode ) {
				throw new RuntimeException( 'rollback exception' );
			}
			return false;
		}
	};
	$first_rb_fail = mem( 'forget_all', 1 );
	$GLOBALS['wpdb']->before = null;
	$q_after_rb_fail = count( $GLOBALS['wpdb']->queries );
	$second_after_rb = mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Later write' ) ) );
	$started_after_rb = count(
		array_filter(
			array_slice( $GLOBALS['wpdb']->queries, $q_after_rb_fail ),
			static function ( $sql ) {
				return has( $sql, 'BEGIN TRANSACTION' ) || has( $sql, 'START TRANSACTION' );
			}
		)
	);
	$GLOBALS['wpdb']->query( 'ROLLBACK' );
	ck( 'failed or throwing ROLLBACK (' . $rb_mode . ') marks transaction state broken and blocks subsequent owned transactions',
		array( $first_rb_fail, $second_after_rb, $started_after_rb ),
		array( false, false, 0 ) );
}

echo "\n=== Clean-up inventory error and pre-model run-lock renewal ===\n";

fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Existing topic' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Existing summary.' );
add_turn( 1, 'recSTUDENT0000001', 'New lesson', 'Reply', '2026-12-06 10:00:00' );
$rows_before_inv_err = $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory ORDER BY id', ARRAY_A );
script( says( '{"profile":{"mastered":["New lesson"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Worked on hooks."}' ) );
$GLOBALS['wpdb']->read_fail = static function ( $sql ) {
	return has( $sql, 'MAX( CASE WHEN kind IN' );
};
$done_inv_err = mem( 'consolidate' );
$GLOBALS['wpdb']->read_fail = null;
ck( 'failed clean-up inventory read stops nightly consolidation before candidates or model calls',
	array(
		$done_inv_err,
		count( $GLOBALS['seen'] ),
		$GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory ORDER BY id', ARRAY_A ) === $rows_before_inv_err,
	),
	array( 0, 0, true ) );

fresh_tables();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Original topic' ) ) );
add_turn( 1, 'recSTUDENT0000001', 'New lesson', 'Reply', '2026-12-06 10:00:00' );
script( says( '{"profile":{"mastered":["New lesson"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Worked on hooks."}' ) );
$pre_model_stolen = false;
$successor_run_val = (string) ( time() + 1200 );
$GLOBALS['wpdb']->after = static function ( $kind, $sql ) use ( &$pre_model_stolen, $successor_run_val ) {
	if ( ! $pre_model_stolen && 'query' === $kind && has( $sql, 'DELETE FROM wp_options' ) && has( $sql, 'wpcpm_tutor_memory_lock_1' ) ) {
		$pre_model_stolen = true;
		$GLOBALS['opts'][ WPCPM_Tutor_Memory::LOCK ] = $successor_run_val;
	}
};
$done_pre_model_lost = mem( 'consolidate' );
$GLOBALS['wpdb']->after = null;
ck( 'losing the run lock during the pre-call snapshot stops before the model call',
	array( $pre_model_stolen, $done_pre_model_lost, count( $GLOBALS['seen'] ), $GLOBALS['opts'][ WPCPM_Tutor_Memory::LOCK ] ?? '' ),
	array( true, 0, 0, $successor_run_val ) );

echo "\n=== Caller-safe public purge and daily retention transaction ownership ===\n";

foreach ( array( 'retention', 'orphan', 'pending', 'ineligible' ) as $ambient_mode ) {
	fresh_tables();
	$restore_account_one();
	mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Hooks' ) ) );
	mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-01-01', 'Worked on hooks.' );
	$GLOBALS['wpdb']->mysql_nested     = true;
	$GLOBALS['wpdb']->tx               = false;
	$GLOBALS['wpdb']->implicit_commits = 0;

	if ( 'orphan' === $ambient_mode ) {
		unset( $GLOBALS['users'][1] );
	} elseif ( 'pending' === $ambient_mode ) {
		$GLOBALS['wpdb']->before = static function ( $kind, $sql ) {
			if ( 'query' === $kind && has( $sql, 'DELETE FROM wp_wpcpm_tutor_memory' ) ) {
				return false;
			}
		};
		mem( 'forget_account', 1 );
		$GLOBALS['wpdb']->before = null;
		unset( $GLOBALS['users'][1] );
	} elseif ( 'ineligible' === $ambient_mode ) {
		$GLOBALS['opts']['settings']['tutor_accounts'] = 'student-two';
	}

	$GLOBALS['wpdb']->query( 'CREATE TABLE IF NOT EXISTS caller_purge_work ( id INTEGER PRIMARY KEY, body TEXT )' );
	$GLOBALS['wpdb']->query( 'DELETE FROM caller_purge_work' );
	$GLOBALS['wpdb']->query( 'START TRANSACTION' );
	$GLOBALS['wpdb']->query( "INSERT INTO caller_purge_work ( id, body ) VALUES ( 1, 'CALLER_UNCOMMITTED' )" );
	$q_before_ambient = count( $GLOBALS['wpdb']->queries );
	$ambient_res      = mem( 'purge', $now + 200 * DAY_IN_SECONDS );
	$ambient_sql      = array_slice( $GLOBALS['wpdb']->queries, $q_before_ambient );
	$ambient_controls = array_values(
		array_filter(
			$ambient_sql,
			static function ( $sql ) {
				return 1 === preg_match( '/^(START|BEGIN|COMMIT|ROLLBACK)/i', $sql );
			}
		)
	);
	$ambient_implicit = $GLOBALS['wpdb']->implicit_commits;
	$ambient_rollback = $GLOBALS['wpdb']->query( 'ROLLBACK' );
	$ambient_left     = (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM caller_purge_work' );
	$GLOBALS['wpdb']->mysql_nested     = false;
	$GLOBALS['wpdb']->implicit_commits = 0;
	$restore_account_one();
	ck( 'public purge (' . $ambient_mode . ') issues no transaction control and preserves caller rollback',
		array( false !== $ambient_res, $ambient_controls, $ambient_implicit, false !== $ambient_rollback, $ambient_left ),
		array( true, array(), 0, true, 0 ) );
}

fresh_tables();
$restore_account_one();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Failed delete purge' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-01-01', 'Old summary.' );
$GLOBALS['wpdb']->before = static function ( $kind, $sql ) {
	if ( 'query' === $kind && has( $sql, 'DELETE FROM wp_wpcpm_tutor_memory' ) ) {
		return false;
	}
};
$purge_del_fail = mem( 'purge', $now + 200 * DAY_IN_SECONDS );
$GLOBALS['wpdb']->before = null;
ck( 'public purge reports false when DELETE fails and leaves rows untouched',
	array( $purge_del_fail, (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_wpcpm_tutor_memory WHERE user_id = 1' ) ),
	array( false, 3 ) );

// Scheduled run_purge() uses the daily transaction-owning entry and rolls back on COMMIT failure.
fresh_tables();
$restore_account_one();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Scheduled daily commit fail' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-01-01', 'Old daily summary.' );
$future_daily_now = $now + 200 * DAY_IN_SECONDS;
mem( 'for_tests', static function () use ( $future_daily_now ) { return $future_daily_now; } );
$daily_saw_commit = false;
$GLOBALS['wpdb']->before = static function ( $kind, $sql ) use ( &$daily_saw_commit ) {
	if ( 'query' === $kind && 'COMMIT' === $sql ) {
		$daily_saw_commit = true;
		return false;
	}
};
mem( 'run_purge' );
$GLOBALS['wpdb']->before = null;
mem( 'for_tests', static function () use ( &$now ) { return $now; } );
ck( 'run_purge owns its transaction and leaves all rows intact when COMMIT fails',
	array( $daily_saw_commit, (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_wpcpm_tutor_memory WHERE user_id = 1' ) ),
	array( true, 3 ) );

echo "\n=== Failed rollback preserves pending deletion and broken-state deferral ===\n";

fresh_tables();
$restore_account_one();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Exam anxiety' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Discussed exam anxiety.' );
$rb_drain_fired = false;
$GLOBALS['wpdb']->after = static function ( $kind, $sql ) use ( &$rb_drain_fired, $delete_account_one ) {
	if ( ! $rb_drain_fired && 'query' === $kind && has( $sql, 'UPDATE wp_wpcpm_tutor_memory' ) && has( $sql, "kind = 'profile'" ) ) {
		$rb_drain_fired = true;
		$delete_account_one();
	}
};
$GLOBALS['wpdb']->before = static function ( $kind, $sql ) {
	if ( 'query' === $kind && 'ROLLBACK' === $sql ) {
		return false;
	}
};
$q_before_rb_drain = count( $GLOBALS['wpdb']->queries );
$rb_drain_res      = mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'New lesson' ) ) );
$GLOBALS['wpdb']->before = null;
$GLOBALS['wpdb']->after  = null;
$rb_drain_deletes  = array_values(
	array_filter(
		array_slice( $GLOBALS['wpdb']->queries, $q_before_rb_drain ),
		static function ( $sql ) {
			return has( $sql, 'DELETE FROM wp_wpcpm_tutor_memory' );
		}
	)
);
$held_prop = new ReflectionProperty( 'WPCPM_Tutor_Memory', 'held_account_locks' );
$txb_prop  = new ReflectionProperty( 'WPCPM_Tutor_Memory', 'tx_broken' );
if ( PHP_VERSION_ID < 80100 ) {
	$held_prop->setAccessible( true );
	$txb_prop->setAccessible( true );
}
$rb_drain_pending = $deleting_prop->getValue();
$rb_drain_held    = $held_prop->getValue();
$rb_drain_broken  = $txb_prop->getValue();
$rb_drain_tx      = $GLOBALS['wpdb']->tx;
$rb_drain_lock    = WPCPM_Lock::until( mem( 'account_lock_name', 1 ) );

// A later successful rollback restores the uncommitted rows while the pending deletion stays armed.
$GLOBALS['wpdb']->query( 'ROLLBACK' );
$rows_after_rb    = count( $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory WHERE user_id = 1', ARRAY_A ) );
$pending_after_rb = $deleting_prop->getValue();

// Once the transaction state is safe again, a later drain removes every row and clears the flag.
$txb_prop->setValue( null, false );
$drain_after_safe_res = mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Should not write' ) ) );
$rows_after_safe      = count( $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory WHERE user_id = 1', ARRAY_A ) );
$pending_after_safe   = $deleting_prop->getValue();
$restore_account_one();

ck( 'failed ROLLBACK keeps pending deletion without running DELETE on the broken transaction, and a later drain removes all rows once safe',
	array(
		$rb_drain_res,
		$rb_drain_tx,
		$rb_drain_broken,
		$rb_drain_deletes,
		isset( $rb_drain_pending[1] ),
		$rb_drain_held,
		$rb_drain_lock,
		$rows_after_rb,
		isset( $pending_after_rb[1] ),
		$drain_after_safe_res,
		$rows_after_safe,
		$pending_after_safe,
	),
	array( false, true, true, array(), true, array(), 0, 3, true, false, 0, array() ) );

// A fresh request recovers rows left behind after a failed rollback via the orphan sweep.
fresh_tables();
$restore_account_one();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Exam anxiety' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Discussed exam anxiety.' );
$rb_orphan_fired = false;
$GLOBALS['wpdb']->after = static function ( $kind, $sql ) use ( &$rb_orphan_fired, $delete_account_one ) {
	if ( ! $rb_orphan_fired && 'query' === $kind && has( $sql, 'UPDATE wp_wpcpm_tutor_memory' ) && has( $sql, "kind = 'profile'" ) ) {
		$rb_orphan_fired = true;
		$delete_account_one();
	}
};
$GLOBALS['wpdb']->before = static function ( $kind, $sql ) {
	if ( 'query' === $kind && 'ROLLBACK' === $sql ) {
		return false;
	}
};
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'New lesson' ) ) );
$GLOBALS['wpdb']->before = null;
$GLOBALS['wpdb']->after  = null;
$GLOBALS['wpdb']->query( 'ROLLBACK' );
mem( 'reset' );
mem( 'purge', $now );
$rows_after_orphan_recovery = count( $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory WHERE user_id = 1', ARRAY_A ) );
$restore_account_one();
ck( 'fresh request orphan sweep recovers rows left after a failed rollback',
	$rows_after_orphan_recovery,
	0 );

// Direct forget_account() while transaction state is broken defers without running DELETE and keeps pending deletion.
fresh_tables();
$restore_account_one();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Broken direct delete' ) ) );
$txb_prop->setValue( null, true );
$q_before_broken_direct = count( $GLOBALS['wpdb']->queries );
mem( 'forget_account', 1 );
$broken_direct_deletes = array_values(
	array_filter(
		array_slice( $GLOBALS['wpdb']->queries, $q_before_broken_direct ),
		static function ( $sql ) {
			return has( $sql, 'DELETE FROM wp_wpcpm_tutor_memory' );
		}
	)
);
$broken_direct_pending = $deleting_prop->getValue();
$broken_direct_rows    = count( $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory WHERE user_id = 1', ARRAY_A ) );
$txb_prop->setValue( null, false );
mem( 'forget_account', 1 );
$after_safe_direct_rows    = count( $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory WHERE user_id = 1', ARRAY_A ) );
$after_safe_direct_pending = $deleting_prop->getValue();
ck( 'direct forget_account defers on broken transaction state without deleting and drains once safe',
	array( $broken_direct_deletes, isset( $broken_direct_pending[1] ), $broken_direct_rows, $after_safe_direct_rows, $after_safe_direct_pending ),
	array( array(), true, 2, 0, array() ) );

echo "\n=== Throwing cleanup DELETE releases account lock and preserves pending deletion ===\n";

foreach ( array( 'save_profile', 'save_summary', 'forget_item', 'forget_all', 'consolidate', 'cleanup', 'purge', 'purge_daily' ) as $throw_op ) {
	fresh_tables();
	$restore_account_one();
	mem( 'forgotten_hash', 'Initialize' );
	mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Exam anxiety' ) ) );
	mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-01-01', 'Discussed exam anxiety.' );
	add_turn( 1, 'recSTUDENT0000001', 'New lesson', 'Reply', '2026-12-06 10:00:00' );
	script( says( '{"profile":{"mastered":["New lesson"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Worked on hooks."}' ) );
	if ( 'cleanup' === $throw_op ) {
		$GLOBALS['opts']['settings']['tutor_accounts'] = 'student-two';
	}
	$throw_del_fired = false;
	$GLOBALS['wpdb']->after = static function ( $kind, $sql ) use ( $throw_op, &$throw_del_fired, $delete_account_one ) {
		if ( $throw_del_fired || 'query' !== $kind ) {
			return;
		}
		$hit = ( 'save_profile' === $throw_op && has( $sql, 'UPDATE wp_wpcpm_tutor_memory' ) && has( $sql, "kind = 'profile'" ) )
			|| ( 'save_summary' === $throw_op && has( $sql, 'UPDATE wp_wpcpm_tutor_memory' ) && has( $sql, "kind = 'summary'" ) )
			|| ( 'forget_item' === $throw_op && has( $sql, 'UPDATE wp_wpcpm_tutor_memory' ) && has( $sql, "kind = 'profile'" ) )
			|| ( 'forget_all' === $throw_op && has( $sql, 'DELETE FROM wp_wpcpm_tutor_memory' ) )
			|| ( 'consolidate' === $throw_op && has( $sql, 'UPDATE wp_wpcpm_tutor_memory' ) && has( $sql, "kind = 'profile'" ) )
			|| ( 'cleanup' === $throw_op && has( $sql, 'DELETE FROM wp_wpcpm_tutor_memory' ) )
			|| ( in_array( $throw_op, array( 'purge', 'purge_daily' ), true ) && 'DELETE FROM wp_wpcpm_tutor_memory WHERE user_id = 1' === $sql );
		if ( $hit ) {
			$throw_del_fired = true;
			$delete_account_one();
		}
	};
	$GLOBALS['wpdb']->before = static function ( $kind, $sql ) use ( &$throw_del_fired ) {
		if ( $throw_del_fired && 'query' === $kind && has( $sql, 'DELETE FROM wp_wpcpm_tutor_memory WHERE user_id = 1' ) && ! has( $sql, 'kind IN' ) ) {
			throw new RuntimeException( 'cleanup DELETE exception' );
		}
	};
	$throw_ret    = null;
	$throw_answer = run_handler( static function () use ( $throw_op, $now, &$throw_ret, $purge_daily_rm ) {
		if ( 'save_profile' === $throw_op ) {
			$throw_ret = mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'New lesson' ) ) );
		} elseif ( 'save_summary' === $throw_op ) {
			$throw_ret = mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-01-01', 'Updated summary.' );
		} elseif ( 'forget_item' === $throw_op ) {
			$throw_ret = mem( 'forget_item', 1, 'mastered', mem( 'item_hash', 'Exam anxiety' ) );
		} elseif ( 'forget_all' === $throw_op ) {
			$throw_ret = mem( 'forget_all', 1 );
		} elseif ( 'cleanup' === $throw_op ) {
			$clean_rm = new ReflectionMethod( 'WPCPM_Tutor_Memory', 'clean_ineligible_memory' );
			if ( PHP_VERSION_ID < 80100 ) {
				$clean_rm->setAccessible( true );
			}
			$throw_ret = $clean_rm->invoke( null );
		} elseif ( 'purge' === $throw_op ) {
			$throw_ret = mem( 'purge', $now + 200 * DAY_IN_SECONDS );
		} elseif ( 'purge_daily' === $throw_op ) {
			$throw_ret = $purge_daily_rm->invoke( null, $now + 200 * DAY_IN_SECONDS );
		} else {
			$throw_ret = mem( 'consolidate' );
		}
	} );
	$GLOBALS['wpdb']->before = null;
	$GLOBALS['wpdb']->after  = null;
	$held_after_throw    = $held_prop->getValue();
	$pending_after_throw = $deleting_prop->getValue();
	$lock_after_throw    = WPCPM_Lock::until( mem( 'account_lock_name', 1 ) );
	$tx_after_throw      = $GLOBALS['wpdb']->tx;

	// Once the fault is removed, retrying forget_account() succeeds and leaves zero rows.
	mem( 'forget_account', 1 );
	$rows_after_throw_retry    = count( $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory WHERE user_id = 1', ARRAY_A ) );
	$pending_after_throw_retry = $deleting_prop->getValue();
	$held_after_throw_retry    = $held_prop->getValue();
	$restore_account_one();

	if ( 'purge' === $throw_op ) {
		ck( 'public purge reports false when a newly requested final deletion drain fails', $throw_ret, false );
	}

	ck( 'throwing cleanup DELETE in ' . $throw_op . ' releases lock bookkeeping, keeps pending flag, and lets forget_account retry to zero rows',
		array(
			$throw_del_fired,
			$throw_answer,
			$held_after_throw,
			$lock_after_throw,
			isset( $pending_after_throw[1] ),
			$tx_after_throw,
			$rows_after_throw_retry,
			$pending_after_throw_retry,
			$held_after_throw_retry,
		),
		array( true, 'returned', array(), 0, true, false, 0, array(), array() ) );
}

// Throwing cleanup DELETE during consolidation's pre-call lock also releases lock bookkeeping and preserves pending deletion.
fresh_tables();
$restore_account_one();
mem( 'forgotten_hash', 'Initialize' );
add_turn( 1, 'recSTUDENT0000001', 'First lesson', 'Reply', '2026-12-06 10:00:00' );
script( says( '{"profile":{"mastered":["First lesson"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Worked on hooks."}' ) );
$pre_throw_fired = false;
$GLOBALS['wpdb']->after = static function ( $kind, $sql ) use ( &$pre_throw_fired, $delete_account_one ) {
	if ( ! $pre_throw_fired && 'insert' === $kind && is_array( $sql ) && 'cursor' === ( $sql['kind'] ?? '' ) ) {
		$pre_throw_fired = true;
		$delete_account_one();
	}
};
$GLOBALS['wpdb']->before = static function ( $kind, $sql ) use ( &$pre_throw_fired ) {
	if ( $pre_throw_fired && 'query' === $kind && has( $sql, 'DELETE FROM wp_wpcpm_tutor_memory' ) ) {
		throw new RuntimeException( 'cleanup DELETE exception' );
	}
};
$pre_throw_answer = run_handler( static function () {
	mem( 'consolidate' );
} );
$GLOBALS['wpdb']->before = null;
$GLOBALS['wpdb']->after  = null;
$pre_throw_held    = $held_prop->getValue();
$pre_throw_pending = $deleting_prop->getValue();
$pre_throw_lock    = WPCPM_Lock::until( mem( 'account_lock_name', 1 ) );
$pre_throw_tx      = $GLOBALS['wpdb']->tx;
mem( 'forget_account', 1 );
$pre_throw_rows_after = count( $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory WHERE user_id = 1', ARRAY_A ) );
$pre_throw_pend_after = $deleting_prop->getValue();
$restore_account_one();
ck( 'throwing cleanup DELETE in consolidate pre-call snapshot releases lock bookkeeping, keeps pending flag, and lets forget_account retry to zero rows',
	array(
		$pre_throw_fired,
		$pre_throw_answer,
		$pre_throw_held,
		$pre_throw_lock,
		isset( $pre_throw_pending[1] ),
		$pre_throw_tx,
		$pre_throw_rows_after,
		$pre_throw_pend_after,
	),
	array( true, 'returned', array(), 0, true, false, 0, array() ) );

// Direct forget_account() that throws from DELETE still releases its lock and marks the account pending.
fresh_tables();
$restore_account_one();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Direct throw delete' ) ) );
$GLOBALS['wpdb']->before = static function ( $kind, $sql ) {
	if ( 'query' === $kind && has( $sql, 'DELETE FROM wp_wpcpm_tutor_memory' ) ) {
		throw new RuntimeException( 'direct DELETE exception' );
	}
};
$direct_throw_ans = run_handler( static function () {
	mem( 'forget_account', 1 );
} );
$GLOBALS['wpdb']->before = null;
$direct_throw_held    = $held_prop->getValue();
$direct_throw_lock    = WPCPM_Lock::until( mem( 'account_lock_name', 1 ) );
$direct_throw_pending = $deleting_prop->getValue();
mem( 'forget_account', 1 );
$direct_throw_after_rows    = count( $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory WHERE user_id = 1', ARRAY_A ) );
$direct_throw_after_pending = $deleting_prop->getValue();
ck( 'direct forget_account throwing from DELETE releases lock, marks pending, and succeeds on retry',
	array(
		$direct_throw_ans,
		$direct_throw_held,
		$direct_throw_lock,
		isset( $direct_throw_pending[1] ),
		$direct_throw_after_rows,
		$direct_throw_after_pending,
	),
	array( 'direct DELETE exception', array(), 0, true, 0, array() ) );

// Every drain-before-release exit uses an inner finally so lock release never depends on drain succeeding.
$mem_src_after_edit = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-tutor-memory.php' );
$finish_lock_body   = $extract_fn( $mem_src_after_edit, 'finish_account_lock' );
$bare_drain_release = preg_match( '/drain_pending_delete\s*\([^;]+;\s*self::release_account_lock\s*\(/', $mem_src_after_edit );
ck( 'finish_account_lock wraps drain and lock release in try/finally with no bare drain-before-release exits',
	array(
		'' !== $finish_lock_body && has( $finish_lock_body, 'try {' ) && has( $finish_lock_body, 'finally {' ) && has( $finish_lock_body, 'release_account_lock' ),
		0 === $bare_drain_release,
	),
	array( true, true ) );

echo "\n=== Public purge DELETE-only invalidation and daily kept-account retention ===\n";

// Live-ineligible clean-up during an in-flight consolidation model call: public purge deletes
// all rows in one DELETE (no cursor UPDATE or INSERT) and drops the stale reply.
foreach ( array( 'healthy', 'cursor_update_false', 'cursor_read_error' ) as $pi_fault ) {
	fresh_tables();
	$restore_account_one();
	mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Exam anxiety' ) ) );
	mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Discussed exam anxiety.' );
	add_turn( 1, 'recSTUDENT0000001', 'New lesson about hooks', 'Reply', '2026-12-06 10:00:00' );
	script( says( '{"profile":{"mastered":["Exam anxiety"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Discussed exam anxiety."}' ) );
	$pi_purge_res = null;
	$pi_mid_kinds = array();
	$pi_sql       = array();
	$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) use ( $pi_fault, &$pi_purge_res, &$pi_mid_kinds, &$pi_sql ) {
		$GLOBALS['opts']['settings']['tutor_accounts'] = 'student-two';
		$q_start = count( $GLOBALS['wpdb']->queries );
		if ( 'cursor_update_false' === $pi_fault ) {
			$GLOBALS['wpdb']->before = static function ( $kind, $sql ) {
				if ( 'query' === $kind && has( $sql, 'UPDATE wp_wpcpm_tutor_memory' ) && has( $sql, "kind = 'cursor'" ) ) {
					return false;
				}
			};
		} elseif ( 'cursor_read_error' === $pi_fault ) {
			$GLOBALS['wpdb']->read_fail = static function ( $sql ) {
				return has( $sql, 'SELECT * FROM wp_wpcpm_tutor_memory' ) && has( $sql, "kind = 'cursor'" );
			};
		}
		$pi_purge_res              = mem( 'purge' );
		$GLOBALS['wpdb']->before   = null;
		$GLOBALS['wpdb']->read_fail = null;
		$pi_sql                    = array_slice( $GLOBALS['wpdb']->queries, $q_start );
		$pi_mid_kinds              = array_column(
			$GLOBALS['wpdb']->get_results( 'SELECT kind FROM wp_wpcpm_tutor_memory WHERE user_id = 1 ORDER BY id', ARRAY_A ),
			'kind'
		);
		$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";
		return $reply;
	};
	$pi_done           = mem( 'consolidate' );
	$GLOBALS['tapped'] = $base_taps;
	$pi_non_deletes    = array_values(
		array_filter(
			$pi_sql,
			static function ( $q ) {
				return has( $q, 'wp_wpcpm_tutor_memory' ) && 1 === preg_match( '/^(UPDATE|INSERT|REPLACE)/i', $q );
			}
		)
	);
	$pi_deletes        = array_values(
		array_filter(
			$pi_sql,
			static function ( $q ) {
				return has( $q, 'DELETE FROM wp_wpcpm_tutor_memory' );
			}
		)
	);
	$pi_cursor_first   = array( 'DELETE FROM wp_wpcpm_tutor_memory WHERE user_id = 1' ) === $pi_deletes;
	ck( 'live-ineligible public purge (' . $pi_fault . ') deletes all rows atomically without UPDATE/INSERT and drops in-flight answer',
		array(
			$pi_purge_res,
			$pi_mid_kinds,
			$pi_non_deletes,
			$pi_cursor_first,
			$pi_done,
			mem( 'get_profile', 1 )['mastered'] ?? null,
			mem( 'summaries', 1 ),
		),
		array( 3, array(), array(), true, 0, array(), array() ) );
}

// A failed whole-account DELETE stops the account without changing any memory row and reports failure.
foreach ( array( 'ineligible', 'expired' ) as $cur_fail_mode ) {
	fresh_tables();
	$restore_account_one();
	mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Keep on cursor delete fail' ) ) );
	mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-01-01', 'Summary kept on cursor delete fail.' );
	if ( 'ineligible' === $cur_fail_mode ) {
		$GLOBALS['opts']['settings']['tutor_accounts'] = 'student-two';
	}
	$q_cur_fail = count( $GLOBALS['wpdb']->queries );
	$GLOBALS['wpdb']->before = static function ( $kind, $sql ) {
		if ( 'query' === $kind && has( $sql, 'DELETE FROM wp_wpcpm_tutor_memory' )  ) {
			return false;
		}
	};
	$cur_fail_res = mem( 'purge', 'expired' === $cur_fail_mode ? $now + 200 * DAY_IN_SECONDS : $now );
	$GLOBALS['wpdb']->before = null;
	$cur_fail_sql = array_slice( $GLOBALS['wpdb']->queries, $q_cur_fail );
	$cur_fail_other_dels = array_values(
		array_filter(
			$cur_fail_sql,
			static function ( $q ) {
				return has( $q, 'DELETE FROM wp_wpcpm_tutor_memory' ) && 'DELETE FROM wp_wpcpm_tutor_memory WHERE user_id = 1' !== $q;
			}
		)
	);
	$cur_fail_rows = count( $GLOBALS['wpdb']->get_results( 'SELECT id FROM wp_wpcpm_tutor_memory WHERE user_id = 1', ARRAY_A ) );
	$restore_account_one();
	ck( 'public purge (' . $cur_fail_mode . ') stops account and reports false when whole-account DELETE fails',
		array( $cur_fail_res, $cur_fail_other_dels, $cur_fail_rows ),
		array( false, array(), 3 ) );
}

// Whole-account deletion during consolidation bypasses a profile-specific DELETE fault and drops the in-flight answer.
fresh_tables();
$restore_account_one();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Exam anxiety' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Discussed exam anxiety.' );
add_turn( 1, 'recSTUDENT0000001', 'New lesson about hooks', 'Reply', '2026-12-06 10:00:00' );
script( says( '{"profile":{"mastered":["Exam anxiety"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Discussed exam anxiety."}' ) );
$prof_fail_res = null;
$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) use ( &$prof_fail_res ) {
	$GLOBALS['opts']['settings']['tutor_accounts'] = 'student-two';
	$GLOBALS['wpdb']->before = static function ( $kind, $sql ) {
		if ( 'query' === $kind && has( $sql, 'DELETE FROM wp_wpcpm_tutor_memory' ) && has( $sql, "kind = 'profile'" ) ) {
			return false;
		}
	};
	$prof_fail_res           = mem( 'purge' );
	$GLOBALS['wpdb']->before = null;
	$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";
	return $reply;
};
$prof_fail_done    = mem( 'consolidate' );
$GLOBALS['tapped'] = $base_taps;
ck( 'whole-account DELETE bypasses a profile-specific fault and invalidates the in-flight answer',
	array( $prof_fail_res, $prof_fail_done, count( $GLOBALS['wpdb']->get_results( "SELECT id FROM wp_wpcpm_tutor_memory WHERE user_id = 1 AND kind = 'cursor'", ARRAY_A ) ) ),
	array( 3, 0, 0 ) );

// Public purge deletes expired profile accounts atomically and leaves expired summaries inside kept accounts to the daily run.
fresh_tables();
$restore_account_one();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Kept account' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-01-01', 'Expired summary on kept account.' );
add_turn( 1, 'recSTUDENT0000001', 'Recent turn', 'Reply', '2026-12-06 10:00:00' );
mem( 'save_profile', 2, 'recSTUDENT0000002', array( 'mastered' => array( 'Expired account' ) ) );
mem( 'save_summary', 2, 'recSTUDENT0000002', '2026-01-01', 'Expired summary on expired account.' );
add_turn( 2, 'recSTUDENT0000002', 'Old turn', 'Reply', '2026-01-01 10:00:00' );
$q_split = count( $GLOBALS['wpdb']->queries );
$split_pub_res = mem( 'purge', $now );
$split_pub_sql = array_slice( $GLOBALS['wpdb']->queries, $q_split );
$split_pub_non_dels = array_values(
	array_filter(
		$split_pub_sql,
		static function ( $q ) {
			return has( $q, 'wp_wpcpm_tutor_memory' ) && 1 === preg_match( '/^(UPDATE|INSERT|REPLACE)/i', $q );
		}
	)
);
$split_pub_dels = array_values(
	array_filter(
		$split_pub_sql,
		static function ( $q ) {
			return has( $q, 'DELETE FROM wp_wpcpm_tutor_memory' );
		}
	)
);
$split_pub_order_ok = array( 'DELETE FROM wp_wpcpm_tutor_memory WHERE user_id = 2' ) === $split_pub_dels;
ck( 'public purge removes expired account atomically with DELETE only and leaves kept account expired summary to daily run',
	array(
		$split_pub_res,
		$split_pub_non_dels,
		$split_pub_order_ok,
		mem( 'get_profile', 2 )['mastered'] ?? null,
		mem( 'summaries', 2 ),
		count( mem( 'summaries', 1 ) ),
		mem( 'get_profile', 1 )['mastered'] ?? null,
	),
	array( 3, array(), true, array(), array(), 1, array( 'Kept account' ) ) );

// Daily purge removes the kept account's expired summary inside its transaction with the generation bump before the first DELETE.
$q_daily_bump = count( $GLOBALS['wpdb']->queries );
$daily_kept_res = $purge_daily_rm->invoke( null, $now );
$daily_kept_sql = array_slice( $GLOBALS['wpdb']->queries, $q_daily_bump );
$daily_update_idx = null;
$daily_delete_idx = null;
foreach ( $daily_kept_sql as $idx => $q ) {
	if ( null === $daily_update_idx && has( $q, 'UPDATE wp_wpcpm_tutor_memory' ) && has( $q, "kind = 'cursor'" ) ) {
		$daily_update_idx = $idx;
	}
	if ( null === $daily_delete_idx && has( $q, 'DELETE FROM wp_wpcpm_tutor_memory' ) ) {
		$daily_delete_idx = $idx;
	}
}
ck( 'daily purge removes kept account expired summary and bumps cursor generation before the first DELETE',
	array(
		$daily_kept_res,
		mem( 'summaries', 1 ),
		mem( 'get_profile', 1 )['mastered'] ?? null,
		null !== $daily_update_idx && null !== $daily_delete_idx && $daily_update_idx < $daily_delete_idx,
	),
	array( 1, array(), array( 'Kept account' ), true ) );

// Backlogged summary retention while profile is kept during an in-flight consolidation model call (daily run and public purge).
foreach ( array( 'healthy', 'activity_read_error', 'cursor_update_false' ) as $ret_fault ) {
	fresh_tables();
	$restore_account_one();
	mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Hooks' ) ) );
	mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-01-01', 'Old hooks summary.' );
	add_turn( 1, 'recSTUDENT0000001', 'Old hooks lesson', 'Reply', '2026-01-01 10:00:00' );
	add_turn( 1, 'recSTUDENT0000001', 'Recent filters lesson', 'Reply', '2026-12-06 10:00:00' );
	script( says( '{"profile":{"mastered":["Hooks"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Old hooks summary."}' ) );
	$ret_mid_count = null;
	$ret_mid_sums  = null;
	$ret_hits      = 0;
	$ret_sql       = array();
	$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) use ( $ret_fault, $purge_daily_rm, &$ret_mid_count, &$ret_mid_sums, &$ret_hits, &$ret_sql ) {
		$q_start = count( $GLOBALS['wpdb']->queries );
		if ( 'cursor_update_false' === $ret_fault ) {
			$GLOBALS['wpdb']->before = static function ( $kind, $sql ) use ( &$ret_hits ) {
				if ( 'query' === $kind && has( $sql, 'UPDATE wp_wpcpm_tutor_memory' ) && has( $sql, "kind = 'cursor'" ) ) {
					++$ret_hits;
					return false;
				}
			};
		} elseif ( 'activity_read_error' === $ret_fault ) {
			$GLOBALS['wpdb']->read_fail = static function ( $sql ) use ( &$ret_hits ) {
				if ( has( $sql, 'SELECT MAX( created_gmt ) FROM wp_wpcpm_tutor_turns' ) ) {
					++$ret_hits;
					return true;
				}
				return false;
			};
		}
		$ret_mid_count              = $purge_daily_rm->invoke( null );
		$GLOBALS['wpdb']->before    = null;
		$GLOBALS['wpdb']->read_fail = null;
		$ret_sql                    = array_slice( $GLOBALS['wpdb']->queries, $q_start );
		$ret_mid_sums               = mem( 'summaries', 1 );
		return $reply;
	};
	$ret_done          = mem( 'consolidate' );
	$GLOBALS['tapped'] = $base_taps;
	$ret_deletes       = array_values(
		array_filter(
			$ret_sql,
			static function ( $q ) {
				return has( $q, 'DELETE FROM wp_wpcpm_tutor_memory' );
			}
		)
	);
	$ret_after_sums    = mem( 'summaries', 1 );
	if ( 'healthy' === $ret_fault ) {
		ck( 'daily retention (healthy) deletes expired summary after bumping generation and drops stale answer',
			array( $ret_mid_count, $ret_mid_sums, $ret_done, $ret_after_sums ),
			array( 1, array(), 0, array() ) );
	} else {
		ck( 'daily retention (' . $ret_fault . ') issues no DELETE, keeps expired summary, and reports zero removed',
			array( $ret_hits, $ret_mid_count, $ret_deletes, count( $ret_mid_sums ) ),
			array( 1, 0, array(), 1 ) );
	}
}

// Public purge leaves kept-account backlogged summary retention untouched across healthy and faulted runs during consolidation.
foreach ( array( 'healthy', 'activity_read_error', 'cursor_update_false' ) as $pub_ret_fault ) {
	fresh_tables();
	$restore_account_one();
	mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Hooks' ) ) );
	mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-01-01', 'Old hooks summary.' );
	add_turn( 1, 'recSTUDENT0000001', 'Old hooks lesson', 'Reply', '2026-01-01 10:00:00' );
	add_turn( 1, 'recSTUDENT0000001', 'Recent filters lesson', 'Reply', '2026-12-06 10:00:00' );
	script( says( '{"profile":{"mastered":["Hooks"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Old hooks summary."}' ) );
	$pub_ret_count = null;
	$pub_ret_sums  = null;
	$pub_ret_sql   = array();
	$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply ) use ( $pub_ret_fault, &$pub_ret_count, &$pub_ret_sums, &$pub_ret_sql ) {
		$q_start = count( $GLOBALS['wpdb']->queries );
		if ( 'cursor_update_false' === $pub_ret_fault ) {
			$GLOBALS['wpdb']->before = static function ( $kind, $sql ) {
				if ( 'query' === $kind && has( $sql, 'UPDATE wp_wpcpm_tutor_memory' ) && has( $sql, "kind = 'cursor'" ) ) {
					return false;
				}
			};
		} elseif ( 'activity_read_error' === $pub_ret_fault ) {
			$GLOBALS['wpdb']->read_fail = static function ( $sql ) {
				return has( $sql, 'SELECT MAX( created_gmt ) FROM wp_wpcpm_tutor_turns' );
			};
		}
		$pub_ret_count              = mem( 'purge' );
		$GLOBALS['wpdb']->before    = null;
		$GLOBALS['wpdb']->read_fail = null;
		$pub_ret_sql                = array_slice( $GLOBALS['wpdb']->queries, $q_start );
		$pub_ret_sums               = mem( 'summaries', 1 );
		return $reply;
	};
	mem( 'consolidate' );
	$GLOBALS['tapped'] = $base_taps;
	$pub_ret_writes    = array_values(
		array_filter(
			$pub_ret_sql,
			static function ( $q ) {
				return has( $q, 'wp_wpcpm_tutor_memory' ) && 1 === preg_match( '/^(DELETE|UPDATE|INSERT|REPLACE)/i', $q );
			}
		)
	);
	$want_pub_ret = 'activity_read_error' === $pub_ret_fault ? false : 0;
	ck( 'public purge (' . $pub_ret_fault . ') leaves kept-account expired summary to daily run with no writes',
		array( $pub_ret_count, $pub_ret_writes, count( $pub_ret_sums ) ),
		array( $want_pub_ret, array(), 1 ) );
}

// Fresh-orphan pass_over_ineligible opens no transaction and preserves caller rollback.
fresh_tables();
$restore_account_one();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Orphan pass over' ) ) );
unset( $GLOBALS['users'][1] );
$GLOBALS['wpdb']->mysql_nested     = true;
$GLOBALS['wpdb']->tx               = false;
$GLOBALS['wpdb']->implicit_commits = 0;
$GLOBALS['wpdb']->query( 'CREATE TABLE IF NOT EXISTS caller_purge_work ( id INTEGER PRIMARY KEY, body TEXT )' );
$GLOBALS['wpdb']->query( 'DELETE FROM caller_purge_work' );
$GLOBALS['wpdb']->query( 'START TRANSACTION' );
$GLOBALS['wpdb']->query( "INSERT INTO caller_purge_work ( id, body ) VALUES ( 1, 'CALLER_UNCOMMITTED' )" );
$q_orphan_po = count( $GLOBALS['wpdb']->queries );
$po_rm       = new ReflectionMethod( 'WPCPM_Tutor_Memory', 'pass_over_ineligible' );
if ( PHP_VERSION_ID < 80100 ) {
	$po_rm->setAccessible( true );
}
$po_orphan_res      = $po_rm->invoke( null, 1, -1 );
$po_orphan_controls = array_values(
	array_filter(
		array_slice( $GLOBALS['wpdb']->queries, $q_orphan_po ),
		static function ( $sql ) {
			return 1 === preg_match( '/^(START|BEGIN|COMMIT|ROLLBACK)/i', $sql );
		}
	)
);
$po_orphan_implicit = $GLOBALS['wpdb']->implicit_commits;
$GLOBALS['wpdb']->query( 'ROLLBACK' );
$po_orphan_left                    = (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM caller_purge_work' );
$GLOBALS['wpdb']->mysql_nested     = false;
$GLOBALS['wpdb']->implicit_commits = 0;
$restore_account_one();
ck( 'fresh-orphan pass_over_ineligible opens no transaction and preserves caller rollback',
	array( $po_orphan_res, $po_orphan_controls, $po_orphan_implicit, $po_orphan_left ),
	array( true, array(), 0, 0 ) );

// Daily purge removes cursor-only orphan rows and re-checks eligibility under lock.
fresh_tables();
$restore_account_one();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Cursor orphan daily' ) ) );
mem( 'forget_all', 1 );
unset( $GLOBALS['users'][1] );
$purge_daily_rm->invoke( null, $now );
$daily_cursor_orphan_rows = $GLOBALS['wpdb']->get_results( 'SELECT kind FROM wp_wpcpm_tutor_memory WHERE user_id = 1', ARRAY_A );
$restore_account_one();
ck( 'purge_daily removes a cursor-only orphan row belonging to a deleted account immediately',
	$daily_cursor_orphan_rows,
	array() );

fresh_tables();
$restore_account_one();
mem( 'save_profile', 2, 'recSTUDENT0000002', array( 'mastered' => array( 'Daily keep if relisted' ) ) );
mem( 'save_summary', 2, 'recSTUDENT0000002', '2026-12-06', 'Daily keep summary if relisted.' );
$GLOBALS['opts']['settings']['tutor_accounts'] = 'student-one';
$GLOBALS['wpdb']->before = static function ( $op, $arg ) {
	if ( 'query' === $op && has( $arg, 'INSERT IGNORE INTO wp_options' ) && has( $arg, 'wpcpm_tutor_memory_lock_2' ) ) {
		$GLOBALS['wpdb']->before = null;
		$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";
	}
};
$purge_daily_rm->invoke( null, $now );
$GLOBALS['wpdb']->before = null;
$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";
ck( 'purge_daily re-checks eligibility under the account lock and leaves a re-listed account untouched',
	array( mem( 'get_profile', 2 )['mastered'] ?? null, mem( 'latest_summary', 2 )['body'] ?? null ),
	array( array( 'Daily keep if relisted' ), 'Daily keep summary if relisted.' ) );

// Daily purge skips a busy account whose lock stays held.
fresh_tables();
$restore_account_one();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Daily busy purge account' ) ) );
mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-01-01', 'Daily busy purge summary.' );
$busy_daily_lock  = WPCPM_Lock::take( 'wpcpm_tutor_memory_lock_1', 60 );
$daily_busy_count = $purge_daily_rm->invoke( null, $now + 200 * DAY_IN_SECONDS );
WPCPM_Lock::release( 'wpcpm_tutor_memory_lock_1', $busy_daily_lock );
ck( 'purge_daily skips an account whose lock stays held and leaves its rows untouched',
	array( $daily_busy_count, (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_wpcpm_tutor_memory WHERE user_id = 1' ) ),
	array( 0, 3 ) );

echo "\n=== Daily account expiry and cursor-free retention ===\n";
$boundary_now = $now;
fresh_tables();
$restore_account_one();
$now = strtotime( '2026-09-07 23:00:00 UTC' );
add_turn( 1, 'recSTUDENT0000001', 'Hooks question', 'Hooks reply', '2026-09-07 10:00:00' );
script( says( '{"profile":{"mastered":["Hooks"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Practiced hooks."}' ) );
mem( 'consolidate' );
$now = strtotime( '2026-12-06 15:00:00 UTC' );
$boundary_removed = $purge_daily_rm->invoke( null, $now );
WPCPM_Tutor_Store::purge( $now );
ck( 'daily expiry removes cutoff-day summaries with the whole account on day 90',
	array( $boundary_removed, $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory', ARRAY_A ) ),
	array( 3, array() ) );
foreach ( array( '2026-12-07 15:00:00 UTC', '2027-03-06 15:00:00 UTC' ) as $later_day ) {
	$now = strtotime( $later_day );
	$later_removed = $purge_daily_rm->invoke( null, $now );
	ck( 'daily expiry stays empty on ' . $later_day,
		array( $later_removed, $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory', ARRAY_A ) ),
		array( 0, array() ) );
}
$now = $boundary_now;
foreach ( array( 'summary_only', 'kept_profile', 'cursor_read_failure' ) as $cursor_case ) {
	fresh_tables();
	$restore_account_one();
	if ( 'summary_only' !== $cursor_case ) {
		mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Hooks' ) ) );
	}
	mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-01-01', 'Old hooks summary.' );
	$GLOBALS['wpdb']->query( "DELETE FROM wp_wpcpm_tutor_memory WHERE user_id = 1 AND kind = 'cursor'" );
	$cursor_attempts = 0;
	$cursor_locked = false;
	$GLOBALS['wpdb']->before = static function ( $kind, $data ) use ( &$cursor_attempts ) {
		if ( 'insert' === $kind && is_array( $data ) && 'cursor' === ( $data['kind'] ?? '' ) ) {
			++$cursor_attempts;
		}
	};
	if ( 'cursor_read_failure' === $cursor_case ) {
		add_turn( 1, 'recSTUDENT0000001', 'Recent question', 'Reply', '2026-12-06 10:00:00' );
		$GLOBALS['wpdb']->read_fail = static function ( $sql ) use ( &$cursor_locked ) {
			if ( has( $sql, 'SELECT * FROM wp_wpcpm_tutor_memory' ) && has( $sql, "kind = 'cursor'" ) ) {
				$cursor_locked = WPCPM_Lock::until( mem( 'account_lock_name', 1 ) ) > 0;
				return true;
			}
			return false;
		};
	}
	$cursor_removed = $purge_daily_rm->invoke( null, $now );
	$GLOBALS['wpdb']->before = $GLOBALS['wpdb']->read_fail = null;
	$cursor_rows = (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM wp_wpcpm_tutor_memory WHERE kind = 'cursor'" );
	ck( 'daily retention ' . $cursor_case . ' never inserts a cursor and stops on a locked read failure',
		array( $cursor_removed, $cursor_attempts, $cursor_rows, count( mem( 'summaries', 1 ) ), $cursor_locked ),
		array( 'cursor_read_failure' === $cursor_case ? 0 : 1, 0, 0, 'cursor_read_failure' === $cursor_case ? 1 : 0, 'cursor_read_failure' === $cursor_case ) );
}

echo "\n=== Atomic public account deletion and retry ===\n";
foreach ( array( 'ineligible', 'orphan', 'expired_with_turns', 'expired_no_turns' ) as $atomic_mode ) {
	foreach ( array( 'cursor', 'profile', 'summary' ) as $atomic_fault ) {
		fresh_tables();
		$restore_account_one();
		$now = strtotime( '2026-09-01 10:00:00 UTC' );
		add_turn( 1, 'recSTUDENT0000001', 'Hooks question', 'Hooks reply', '2026-09-01 10:00:00' );
		script( says( '{"profile":{"mastered":["Topic A","Topic B"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Practiced topics."}' ) );
		mem( 'consolidate' );
		$now = strtotime( '2026-12-05 10:00:00 UTC' );
		if ( 'expired_no_turns' === $atomic_mode ) {
			WPCPM_Tutor_Store::purge( $now );
			mem( 'forget_item', 1, 'mastered', mem( 'item_hash', 'Topic B' ) );
		}
		if ( 'ineligible' === $atomic_mode ) {
			$GLOBALS['opts']['settings']['tutor_accounts'] = 'student-two';
		} elseif ( 'orphan' === $atomic_mode ) {
			unset( $GLOBALS['users'][1] );
		}
		$now = strtotime( '2026-12-06 10:00:00 UTC' );
		$atomic_before = $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory ORDER BY id', ARRAY_A );
		$atomic_deletes = array();
		$GLOBALS['wpdb']->before = static function ( $kind, $sql ) use ( $atomic_fault, &$atomic_deletes ) {
			if ( 'query' === $kind && has( $sql, 'DELETE FROM wp_wpcpm_tutor_memory' ) ) {
				$atomic_deletes[] = $sql;
				if ( ! has( $sql, 'kind =' ) || has( $sql, "kind = '" . $atomic_fault . "'" ) ) {
					return false;
				}
			}
		};
		$atomic_result = mem( 'purge', $now );
		$GLOBALS['wpdb']->before = null;
		ck( 'public purge ' . $atomic_mode . '/' . $atomic_fault . ' failure preserves every row with one checked statement',
			array( $atomic_result, $atomic_deletes, $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory ORDER BY id', ARRAY_A ) ),
			array( false, array( 'DELETE FROM wp_wpcpm_tutor_memory WHERE user_id = 1' ), $atomic_before ) );
		$atomic_retry_start = count( $GLOBALS['wpdb']->queries );
		$atomic_retry = mem( 'purge', $now );
		$atomic_retry_sql = array_values( array_filter( array_slice( $GLOBALS['wpdb']->queries, $atomic_retry_start ), static function ( $sql ) {
			return has( $sql, 'DELETE FROM wp_wpcpm_tutor_memory' );
		} ) );
		ck( 'public purge ' . $atomic_mode . '/' . $atomic_fault . ' clean retry removes all rows in one statement',
			array( $atomic_retry, $atomic_retry_sql, $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_wpcpm_tutor_memory', ARRAY_A ) ),
			array( 3, array( 'DELETE FROM wp_wpcpm_tutor_memory WHERE user_id = 1' ), array() ) );
	}
}
$now = $boundary_now;

echo "\n=== Public purge error reporting and pending deletion ===\n";
fresh_tables();
$restore_account_one();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Ineligible account' ) ) );
mem( 'save_profile', 2, 'recSTUDENT0000002', array( 'mastered' => array( 'Expired account' ) ) );
$GLOBALS['opts']['settings']['tutor_accounts'] = 'student-two';
$GLOBALS['wpdb']->before = static function ( $kind, $sql ) {
	if ( 'query' === $kind && has( $sql, 'DELETE FROM wp_wpcpm_tutor_memory WHERE user_id = 1' ) ) {
		return false;
	}
};
$both_loops_result = mem( 'purge', $now + 200 * DAY_IN_SECONDS );
$GLOBALS['wpdb']->before = null;
ck( 'public purge processes expired eligible accounts after an ineligible account fails and reports false',
	array( $both_loops_result, (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_wpcpm_tutor_memory WHERE user_id = 1' ), (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_wpcpm_tutor_memory WHERE user_id = 2' ) ),
	array( false, 2, 0 ) );
fresh_tables();
$restore_account_one();
$txb_prop->setValue( null, true );
$broken_entry_result = mem( 'purge' );
$txb_prop->setValue( null, false );
ck( 'public purge reports false on a broken transaction at entry', $broken_entry_result, false );
foreach ( array( 'success', 'false' ) as $pending_fault ) {
	fresh_tables();
	$restore_account_one();
	mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Pending account' ) ) );
	mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Pending summary.' );
	$deleting_prop->setValue( null, array( 1 => true ) );
	$pending_deletes = 0;
	$GLOBALS['wpdb']->before = static function ( $kind, $sql ) use ( $pending_fault, &$pending_deletes ) {
		if ( 'query' === $kind && has( $sql, 'DELETE FROM wp_wpcpm_tutor_memory' ) ) {
			++$pending_deletes;
			if ( 'false' === $pending_fault || $pending_deletes > 1 ) {
				return false;
			}
		}
	};
	$pending_result = mem( 'purge' );
	$GLOBALS['wpdb']->before = null;
	ck( 'public purge pending account ' . $pending_fault . ' reports the checked deletion and clears only a successful pending flag',
		array( $pending_result, $deleting_prop->getValue(), (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_wpcpm_tutor_memory' ), 'success' === $pending_fault ? $pending_deletes : 0 ),
		array( 'success' === $pending_fault ? 3 : false, 'success' === $pending_fault ? array() : array( 1 => true ), 'success' === $pending_fault ? 0 : 3, 'success' === $pending_fault ? 1 : 0 ) );
	mem( 'forget_account', 1 );
}
$restore_account_one();

echo "\n=== Reentrant account deletion drains ===\n";
foreach ( array( 'erase', 'delete_rows', 'forget_account' ) as $drain_entry ) {
	foreach ( array( 'success', 'false', 'throw', 'primary_false' ) as $drain_fault ) {
		fresh_tables();
		$restore_account_one();
		mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Hooks' ) ) );
		mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Hooks summary.' );
		$drain_deletes = 0;
		$drain_locked = array();
		$GLOBALS['wpdb']->before = static function ( $kind, $sql ) use ( $drain_fault, &$drain_deletes, &$drain_locked, $held_prop ) {
			if ( 'query' !== $kind || 'DELETE FROM wp_wpcpm_tutor_memory WHERE user_id = 1' !== $sql ) {
				return;
			}
			++$drain_deletes;
			$drain_locked[] = isset( $held_prop->getValue()[1] ) && WPCPM_Lock::until( mem( 'account_lock_name', 1 ) ) > 0;
			if ( 1 === $drain_deletes ) {
				mem( 'forget_account', 1 );
				return 'primary_false' === $drain_fault ? false : null;
			}
			if ( 'false' === $drain_fault ) {
				return false;
			}
			if ( 'throw' === $drain_fault ) {
				throw new RuntimeException( 'Cleanup DELETE exception' );
			}
		};
		$drain_result = mem( $drain_entry, 'erase' === $drain_entry ? 'student-one@example.org' : 1 );
		$GLOBALS['wpdb']->before = null;
		$drain_failed = 'success' !== $drain_fault;
		$primary_failed = 'primary_false' === $drain_fault;
		$expected_result = 'forget_account' === $drain_entry ? null : ( $drain_failed ? false : 3 );
		if ( 'erase' === $drain_entry ) {
			$drain_result = array( $drain_result['items_removed'], $drain_result['items_retained'], $drain_result['done'] );
			$expected_result = array( ! $primary_failed, $drain_failed, true );
		}
		ck( $drain_entry . ' reentrant deletion ' . $drain_fault . ' drains only after success under the lock and reports pending cleanup',
			array( $drain_result, $drain_deletes, $drain_locked, $deleting_prop->getValue(), (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_wpcpm_tutor_memory' ), $held_prop->getValue(), WPCPM_Lock::until( mem( 'account_lock_name', 1 ) ) ),
			array( $expected_result, $primary_failed ? 1 : 2, $primary_failed ? array( true ) : array( true, true ), $drain_failed ? array( 1 => true ) : array(), $primary_failed ? 3 : 0, array(), 0 ) );
	}
}

echo "\n=== Eligibility changes while waiting for an account lock ===\n";
fresh_tables();
$restore_account_one();
mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Hooks' ) ) );
$GLOBALS['opts']['settings']['tutor_accounts'] = 'student-two';
$eligibility_flipped = false;
$eligibility_lock = WPCPM_Lock::take( mem( 'account_lock_name', 1 ), 60 );
WPCPM_Tutor_Memory::for_tests(
	static function () use ( &$now ) { return $now; },
	static function ( $us ) use ( &$eligibility_flipped, $eligibility_lock ) {
		if ( ! $eligibility_flipped ) {
			$eligibility_flipped = true;
			WPCPM_Lock::release( mem( 'account_lock_name', 1 ), $eligibility_lock );
			$GLOBALS['opts']['settings']['tutor_accounts'] = "student-one\nstudent-two";
		}
	}
);
$eligibility_result = mem( 'purge', $now + 100 * DAY_IN_SECONDS );
ck( 'public purge revisits an expired account re-listed during the first loop lock wait',
	array( $eligibility_flipped, $eligibility_result, (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_wpcpm_tutor_memory' ), $held_prop->getValue(), WPCPM_Lock::until( mem( 'account_lock_name', 1 ) ) ),
	array( true, 2, 0, array(), 0 ) );
WPCPM_Tutor_Memory::for_tests( static function () use ( &$now ) { return $now; }, static function ( $us ) {} );

echo "\n=== Pending account deletion statement counts ===\n";
foreach ( array( 'loop1', 'loop2' ) as $pending_loop ) {
	foreach ( array( 'success', 'oneshot', 'persistent' ) as $pending_mode ) {
		fresh_tables();
		$restore_account_one();
		mem( 'save_profile', 1, 'recSTUDENT0000001', array( 'mastered' => array( 'Hooks' ) ) );
		mem( 'save_summary', 1, 'recSTUDENT0000001', '2026-12-06', 'Hooks summary.' );
		$pending_triggered = 'loop1' === $pending_loop;
		if ( $pending_triggered ) {
			$deleting_prop->setValue( null, array( 1 => true ) );
		} else {
			$GLOBALS['wpdb']->read_fail = static function ( $sql ) use ( &$pending_triggered, $deleting_prop ) {
				if ( has( $sql, "SELECT DISTINCT user_id FROM wp_wpcpm_tutor_memory WHERE kind IN ( 'profile', 'cursor' )" ) ) {
					$pending_triggered = true;
					$deleting_prop->setValue( null, array( 1 => true ) );
				}
				return false;
			};
		}
		$pending_attempts = 0;
		$GLOBALS['wpdb']->before = static function ( $kind, $sql ) use ( $pending_mode, &$pending_attempts ) {
			if ( 'query' === $kind && 'DELETE FROM wp_wpcpm_tutor_memory WHERE user_id = 1' === $sql ) {
				++$pending_attempts;
				if ( 'persistent' === $pending_mode || ( 'oneshot' === $pending_mode && 1 === $pending_attempts ) ) {
					return false;
				}
			}
		};
		$pending_answer = mem( 'purge' );
		$GLOBALS['wpdb']->read_fail = null;
		$pending_ok = 'success' === $pending_mode;
		ck( 'public purge ' . $pending_loop . ' pending ' . $pending_mode . ' uses one DELETE and reports its count or failure',
			array( $pending_triggered, $pending_answer, $pending_attempts, $deleting_prop->getValue(), (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_wpcpm_tutor_memory' ), $held_prop->getValue(), WPCPM_Lock::until( mem( 'account_lock_name', 1 ) ) ),
			array( true, $pending_ok ? 3 : false, 1, $pending_ok ? array() : array( 1 => true ), $pending_ok ? 0 : 3, array(), 0 ) );
		$GLOBALS['wpdb']->before = null;
		if ( ! $pending_ok ) {
			$pending_retry_start = count( $GLOBALS['wpdb']->queries );
			$pending_retry = mem( 'purge' );
			$pending_retry_deletes = array_values( array_filter( array_slice( $GLOBALS['wpdb']->queries, $pending_retry_start ), static function ( $sql ) {
				return has( $sql, 'DELETE FROM wp_wpcpm_tutor_memory' );
			} ) );
			ck( 'public purge ' . $pending_loop . ' pending ' . $pending_mode . ' retries once on the next call',
				array( $pending_retry, $pending_retry_deletes, $deleting_prop->getValue(), (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_wpcpm_tutor_memory' ), $held_prop->getValue(), WPCPM_Lock::until( mem( 'account_lock_name', 1 ) ) ),
				array( 3, array( 'DELETE FROM wp_wpcpm_tutor_memory WHERE user_id = 1' ), array(), 0, array(), 0 ) );
		}
	}
}

echo "\n=== Who can use the AI Mentor: Every student keeps every student's notes (Help Center, 14 Dec 2026) ===\n";

$now = gmmktime( 12, 0, 0, 12, 7, 2026 );
make_user( 1, 'student-one', array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), 'student-one@example.org' );
make_user( 2, 'student-two', array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), 'student-two@example.org' );
make_user( 3, 'mentor-one', array( 'wpcpm_mentor' ), array( 'wpcpm_view_mentor_content' ), 'mentor-one@example.org' );
make_user( 8, 'no-record-student', array( 'wpcpm_student' ), array( 'wpcpm_view_student_content' ), 'no-record@example.org' );
$GLOBALS['records']          = array( 1 => 'recSTUDENT0000001', 2 => 'recSTUDENT0000002', 3 => 'recMENTOR00000003' );
$GLOBALS['opts']['settings'] = array( 'tutor_open' => 'students', 'tutor_accounts' => '', 'tutor_turns' => 30, 'tutor_memory' => true, 'handbook_enabled' => true );
fresh_tables();
mem( 'save_profile', 2, 'recSTUDENT0000002', array( 'mastered' => array( 'Kept under Every student' ) ) );
add_turn( 2, 'recSTUDENT0000002', 'Every student turn', 'Reply', gmdate( 'Y-m-d H:i:s', $now - 60 ) );
script( says( '{"profile":{"mastered":["Every student topic"],"shaky":[],"preferences":[],"blockers":[]},"summary":"Consolidated an unlisted student."}' ) );
$every = mem( 'consolidate' );
ck( 'Every student, nobody listed: a student with a record is eligible, the nightly run consolidates them and keeps their notes',
	array( mem( 'is_eligible_account', 2 ), $every, mem( 'has_memory', 2 ), mem( 'get_profile', 2 )['mastered'] ?? null ),
	array( true, 1, true, array( 'Every student topic' ) ) );
ck( 'a mentor and a student with no record are still not eligible',
	array( mem( 'is_eligible_account', 3 ), mem( 'is_eligible_account', 8 ) ), array( false, false ) );

// The transcript of a record whose rows only an older account wrote shows the notes of the record's own account:
// under the list, the listed login's; under Every student, the account the record belongs to. The stand-in for
// the record's account is defined here, last in this suite.
if ( ! class_exists( 'WPCPM_Students_Sync' ) ) {
	class WPCPM_Students_Sync {
		const META_PROGRAM     = 'wpcpm_student_program';
		const META_INSTITUTION = 'wpcpm_student_institution';

		public static function user_for_record( $record ) {
			$id = array_search( (string) $record, $GLOBALS['records'], true );

			return false === $id ? null : get_userdata( (int) $id );
		}
	}
}
$GLOBALS['wpdb']->query( 'DELETE FROM wp_wpcpm_tutor_turns WHERE user_id = 2' );
add_turn( 9, 'recSTUDENT0000002', 'Written by an older account', 'Reply', gmdate( 'Y-m-d H:i:s', $now - 30 ) );
$GLOBALS['current']         = 4;
$_GET['wpcpm_tutor_record'] = 'recSTUDENT0000002';
ob_start();
WPCPM_Tutor_Transcripts_View::render_view( WPCPM_Administrators_Dashboard::page_name() );
$every_html = (string) ob_get_clean();
$GLOBALS['opts']['settings']['tutor_open'] = 'listed';
ob_start();
WPCPM_Tutor_Transcripts_View::render_view( WPCPM_Administrators_Dashboard::page_name() );
$listed_html = (string) ob_get_clean();
unset( $_GET['wpcpm_tutor_record'] );
ck( 'Every student: the transcript shows the record\'s own account\'s notes; on an empty list, none',
	array( has( $every_html, 'Written by an older account' ), has( $every_html, 'Every student topic' ), has( $listed_html, 'Written by an older account' ), has( $listed_html, 'Every student topic' ) ),
	array( true, true, true, false ) );
ck( 'and back on the list, the same student is not eligible', mem( 'is_eligible_account', 2 ), false );


echo "\n=== House rules ===\n";
$mem_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-tutor-memory.php';
$mem_src  = is_file( $mem_file ) ? (string) file_get_contents( $mem_file ) : '';
ck( 'no em or en dash in class-wpcpm-tutor-memory.php', '' !== $mem_src && 0 === preg_match( '/\x{2013}|\x{2014}/u', $mem_src ), true );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
