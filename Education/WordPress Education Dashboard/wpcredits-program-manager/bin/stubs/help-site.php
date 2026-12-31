<?php
/**
 * A site small enough for the suites of Need help? and the AI Mentor: WordPress's functions over arrays, three accounts to
 * be somebody with, the guides' tables in SQLite and an AI provider that answers what the suite tells it.
 *
 * `$GLOBALS['replies']` holds Need help?'s next answers, `$GLOBALS['sent']` what the model was sent, `$GLOBALS['http']` any
 * request that would have left the site. A redirect and a refusal are exceptions, `Help_Redirect` and `Help_Refused`.
 *
 * Used by bin/test-help-same-bytes.php and bin/test-help-settings.php.
 *
 * @package WPCreditsProgramManager
 */

$GLOBALS['opts']    = array();
$GLOBALS['umeta']   = array();
$GLOBALS['uid']     = 0;
$GLOBALS['assets']  = array();
$GLOBALS['routes']  = array();
$GLOBALS['istate']  = array();
$GLOBALS['blocks']  = array();
$GLOBALS['pages']   = array();
$GLOBALS['replies'] = array();
$GLOBALS['sent']    = array();

class WP_Error {
	private $code, $message, $data;
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_User {
	public $ID, $user_login, $display_name, $user_email = '', $roles;
	public function __construct( $id = 0, $login = '', array $roles = array() ) {
		$this->ID = (int) $id; $this->user_login = $login; $this->display_name = '' === $login ? '' : ucfirst( $login ) . ' Example'; $this->roles = $roles;
	}
	public function exists() { return $this->ID > 0; }
}
class WP_Post {
	public $ID, $post_status = 'publish', $post_password = '', $post_type = 'page', $post_title = '', $post_content = '', $post_modified_gmt = '2026-12-01 00:00:00';
	public function __construct( $id = 0 ) { $this->ID = (int) $id; }
}
class WP_REST_Response {
	public $data, $status;
	public function __construct( $data, $status = 200 ) { $this->data = $data; $this->status = $status; }
	public function get_data() { return $this->data; }
}
class WP_REST_Request {
	private $params;
	public function __construct( array $params = array() ) { $this->params = $params; }
	public function get_param( $k ) { return $this->params[ $k ] ?? null; }
}
class WP_Block_Type_Registry {
	public static function get_instance() { return new self(); }
	public function is_registered( $name ) { return isset( $GLOBALS['blocks'][ $name ] ); }
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _x( $s, $c, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_html_e( $s, $d = null ) { echo esc_html( $s ); }
function esc_attr_e( $s, $d = null ) { echo esc_html( $s ); }
function esc_url( $s ) { return str_replace( '&', '&#038;', (string) $s ); }
function esc_url_raw( $s ) { return (string) $s; }
function esc_textarea( $s ) { return esc_html( $s ); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_check_invalid_utf8( $s, $strip = false ) { return (string) $s; }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_kses_post( $s ) { return (string) $s; }
function wpautop( $s ) { return '<p>' . $s . '</p>'; }
function wp_unslash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( (string) $u, $c ); }
function wp_specialchars_decode( $s, $q = null ) { return htmlspecialchars_decode( (string) $s, ENT_QUOTES ); }
function wp_trim_words( $t, $n = 55, $more = '…' ) { $w = preg_split( '/\s+/', trim( (string) $t ) ); return count( $w ) <= $n ? (string) $t : implode( ' ', array_slice( $w, 0, $n ) ) . $more; }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/' ); }
function trailingslashit( $s ) { return rtrim( (string) $s, '/' ) . '/'; }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, $d ); }
function human_time_diff( $a, $b = 0 ) { return '2 hours'; }
function wp_date( $f, $t = null, $z = null ) { return gmdate( $f, null === $t ? 1795000000 : (int) $t ); }
function current_time( $type, $gmt = 0 ) { return 'mysql' === $type ? '2026-11-18 11:06:40' : 1795000000; }
/** The model's place: Need help?'s calls are answered from `$GLOBALS['replies']`, the AI Mentor's with one sentence, and what each was sent is kept. */
function apply_filters( $t, $v, ...$args ) {
	if ( 'wpcpm_handbook_model_reply' === $t && array() !== $GLOBALS['replies'] ) {
		$GLOBALS['sent'][] = $args;

		return array_shift( $GLOBALS['replies'] );
	}

	if ( 'wpcpm_ai_converse_reply' === $t ) {
		$GLOBALS['sent'][] = $args[0] ?? '';

		return array( 'text' => 'Send it on Friday.', 'calls' => array(), 'message' => new WordPress\AiClient\Messages\DTO\ModelMessage( array( new WordPress\AiClient\Messages\DTO\MessagePart( 'Send it on Friday.' ) ) ) );
	}

	return $v;
}
function do_action( ...$args ) {}
function add_action( $hook, $callback = null, ...$more ) { $GLOBALS['hooked'][ $hook ][] = $callback; return true; }
function add_filter( ...$args ) { return true; }
function add_shortcode( ...$args ) {}
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function add_option( $k, $v = '', $d = '', $a = null ) { if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; } $GLOBALS['opts'][ $k ] = $v; return true; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function get_transient( $k ) { return $GLOBALS['opts'][ 'T_' . $k ] ?? false; }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['opts'][ 'T_' . $k ] = $v; $GLOBALS['expires'][ $k ] = $e; return true; }
function delete_transient( $k ) { unset( $GLOBALS['opts'][ 'T_' . $k ] ); return true; }
function get_user_meta( $id, $k = '', $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; return true; }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }
function get_userdata( $id ) { return $GLOBALS['users'][ (int) $id ] ?? false; }
function get_user_by( $f, $v ) { return $GLOBALS['users'][ (int) $v ] ?? false; }
function get_current_user_id() { return $GLOBALS['uid']; }
function wp_get_current_user() { return $GLOBALS['users'][ $GLOBALS['uid'] ] ?? new WP_User( 0 ); }
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }
function user_can( $user, $cap ) { $id = $user instanceof WP_User ? $user->ID : (int) $user; return in_array( $id, $GLOBALS['managers'] ?? array( 3 ), true ); }
function current_user_can( $cap ) { return user_can( $GLOBALS['uid'], $cap ); }
function is_admin() { return ! empty( $GLOBALS['admin_side'] ); }
function is_login() { return false; }
function is_feed() { return false; }
function is_embed() { return false; }
function is_customize_preview() { return false; }
function wp_doing_ajax() { return false; }
function wp_is_serving_rest_request() { return false; }
function get_queried_object_id() { return 0; }
function is_singular() { return false; }
function get_bloginfo( $k = 'name' ) { return 'Example Site'; }
function home_url( $p = '' ) { return 'https://example.test/' . ltrim( (string) $p, '/' ); }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . ltrim( (string) $p, '/' ); }
function rest_url( $p = '' ) { return 'https://example.test/wp-json/' . ltrim( (string) $p, '/' ); }
function wp_create_nonce( $a = -1 ) { return 'nonce-' . $a; }
function wp_verify_nonce( $n, $a = -1 ) { return wp_create_nonce( $a ) === $n ? 1 : false; }
function wp_nonce_field( $a = -1, $n = '_wpnonce', $r = true, $echo = true ) { $html = '<input type="hidden" name="' . $n . '" value="' . wp_create_nonce( $a ) . '" />'; if ( $echo ) { echo $html; } return $html; }
function wp_referer_field( $echo = true ) { return '<input type="hidden" name="_wp_http_referer" value="/" />'; }
function wp_hash( $d, $s = 'auth' ) { return md5( 'suite|' . $s . '|' . $d ); }
function wp_register_script( $h, $src = '', $deps = array(), $v = false, $f = false ) { $GLOBALS['assets'][] = array( 'register', $h, $src ); return true; }
function wp_register_style( $h, $src = '', $deps = array(), $v = false ) { $GLOBALS['assets'][] = array( 'register', $h, $src ); return true; }
function wp_enqueue_script( $h, ...$rest ) { $GLOBALS['assets'][] = array( 'script', $h, $rest ); }
function wp_enqueue_style( $h, ...$rest ) { $GLOBALS['assets'][] = array( 'style', $h, $rest ); }
function wp_localize_script( $h, $n, $d ) { $GLOBALS['assets'][] = array( 'localize', $h, $n, $d ); return true; }
function wp_script_is( $h, $l = 'enqueued' ) { return false; }
function wp_style_is( $h, $l = 'enqueued' ) { return false; }
function wp_register_script_module( $id, $src = '', $deps = array(), $v = false ) { $GLOBALS['assets'][] = array( 'register', $id, $src ); }
function wp_enqueue_script_module( $id ) { $GLOBALS['assets'][] = array( 'module', $id ); }
function register_block_type( $name, $args = array() ) { $GLOBALS['blocks'][ $name ] = $args; }
function register_rest_route( $ns, $r, $a = array() ) { $GLOBALS['routes'][ $ns . $r ] = $a; }
function wp_interactivity_state( $ns, $state = array() ) { $GLOBALS['istate'][ $ns ] = $state; }
function get_page_by_path( $p ) { return $GLOBALS['pages'][ trim( (string) $p, '/' ) ] ?? null; }
function get_page_uri( $page ) { return (string) array_search( $page, $GLOBALS['pages'], true ); }
function get_post( $id ) { foreach ( $GLOBALS['pages'] as $page ) { if ( $page->ID === (int) ( $id instanceof WP_Post ? $id->ID : $id ) ) { return $page; } } return null; }
function get_posts( $a = array() ) { return array(); }
function get_post_status( $id ) { return get_post( $id ) ? 'publish' : false; }
function get_post_meta( $id, $k = '', $single = false ) { return ''; }
function get_permalink( $p ) { $id = $p instanceof WP_Post ? $p->ID : (int) $p; foreach ( $GLOBALS['pages'] as $path => $page ) { if ( $page->ID === $id ) { return home_url( $path . '/' ); } } return false; }
function wp_next_scheduled( $h, $a = array() ) { return false; }
function wp_schedule_event( ...$args ) { return true; }
/** What `$GLOBALS['handbook']` holds is the answer to any request, a list of pages; with none there is no network. */
function wp_remote_request( ...$args ) { $GLOBALS['http'][] = $args; return isset( $GLOBALS['handbook'] ) ? array( 'body' => json_encode( $GLOBALS['handbook'] ) ) : new WP_Error( 'http', 'the suite reaches no network' ); }
function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) ? 200 : ''; }
function wp_remote_retrieve_body( $r ) { return is_array( $r ) ? $r['body'] : ''; }
function wp_remote_retrieve_header( $r, $h ) { return ''; }
function wp_remote_get( ...$args ) { return wp_remote_request( ...$args ); }
function wp_remote_post( ...$args ) { return wp_remote_request( ...$args ); }

require_once __DIR__ . '/add-query-arg.php';
require_once __DIR__ . '/sqlite-wpdb.php';
require_once __DIR__ . '/ai-client.php';

/* ---- What a page of the dashboard and a form's handler ask besides ---- */

class Help_Redirect extends Exception {}
class Help_Refused extends Exception {}

function wp_safe_redirect( $to, $status = 302 ) { throw new Help_Redirect( $to ); }
function wp_die( $message = '', $title = '', $args = array() ) { throw new Help_Refused( (string) $message, is_int( $title ) ? $title : ( is_int( $args ) ? $args : 500 ) ); }
function check_admin_referer( $action = -1, $field = '_wpnonce' ) { if ( ! wp_verify_nonce( $_POST[ $field ] ?? '', $action ) ) { throw new Help_Refused( 'wrong nonce', 403 ); } return 1; }
function wp_kses( $s, $allowed = array() ) { return strip_tags( (string) $s, '<code>' ); }
function wp_slash( $v ) { return $v; }
function sanitize_html_class( $s ) { return preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $s ); }
function sanitize_email( $s ) { return trim( (string) $s ); }
function is_email( $s ) { return false !== filter_var( (string) $s, FILTER_VALIDATE_EMAIL ) ? $s : false; }
function checked( $a, $b = true, $echo = true ) { $s = (string) $a === (string) $b ? " checked='checked'" : ''; if ( $echo ) { echo $s; } return $s; }
function selected( $a, $b = true, $echo = true ) { $s = (string) $a === (string) $b ? " selected='selected'" : ''; if ( $echo ) { echo $s; } return $s; }
function submit_button( $text = '', ...$more ) { echo '<input type="submit" value="' . esc_attr( $text ) . '" />'; }
function get_users( $args = array() ) { return array(); }
function wp_doing_cron() { return false; }
function wp_timezone_string() { return 'UTC'; }
