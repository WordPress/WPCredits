<?php
/**
 * A site with tracks on it, for the suites of the Administrator Dashboard's Track Builder: WordPress as far as the pages and
 * the handlers behind them reach it, the plugin's own store, definition, publish, invites and request classes, and one
 * request at a time: a page opened at its address (`open()`), and a form pressed as a browser posts it (`press()`). What the
 * other person does at the same time stands in `$GLOBALS['meanwhile']`: it runs once, while Learn is read or in the moment a
 * press takes the track's turn, whichever comes first.
 *
 * What it models with care, since the pages stand on it: the request arrives with slashes on every value, as WordPress hands
 * it over; the post array and every meta value lose theirs on the way in; a revision is taken from inside
 * `wp_update_post()`; an address is read and written as core's `add_query_arg()` does, which never encodes what it is given;
 * and the cleaners are core's (bin/stubs/cleaners.php), octets taken out and spaces folded.
 *
 * Stood in for: the dashboard's page, the settings, the sponsors who can be partners, how many students hold a status, the
 * emails' registry, and Learn, which answers what a check gives it and is otherwise not reached.
 *
 * Loaded with `require_once __DIR__ . '/stubs/tracks-world.php';` from a suite's header.
 *
 * @package WPCreditsProgramManager
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__, 2 ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/plugin/' );
define( 'WPCPM_VERSION', 'test' );

/** The dashboard's page on this site, and the plugin's wp-admin address of the old screen. */
const DASH = 'https://example.test/administrator-dashboard/';
const OLD  = 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder';

require_once __DIR__ . '/cleaners.php';
require_once __DIR__ . '/link-cleaners.php';
require_once __DIR__ . '/caps.php';
require_once __DIR__ . '/options-lock-wpdb.php';
require_once __DIR__ . '/browser-post.php';

/* ---- WordPress ------------------------------------------------------------ */

class WP_Error {
	private $code, $message, $data;
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_Post {
	public $ID = 0, $post_type = 'post', $post_status = 'draft', $post_title = '', $post_name = '', $post_parent = 0, $post_author = 0, $post_date_gmt = '', $post_date = '', $post_modified = '';
}
class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $roles = array();
	public function __construct( $id, $name ) { $this->ID = $id; $this->display_name = $name; $this->user_email = 'user' . $id . '@example.test'; }
	public function exists() { return true; }
}
class RedirectSignal extends Exception {}
class DieSignal extends Exception {}
class JsonSignal extends Exception {}

function __( $s, $d = null ) { return $s; }
function _x( $s, $c, $d = null ) { return $s; }
function _n( $one, $many, $n, $d = null ) { return 1 === (int) $n ? $one : $many; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8', false ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8', false ); }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_attr( $s ); }
function esc_html_e( $s, $d = null ) { echo esc_html( $s ); }
function esc_url( $url ) { return str_replace( array( '&amp;', '&', "'" ), array( '&', '&#038;', '&#039;' ), esc_url_raw( $url ) ); }
function wp_specialchars_decode( $s, $q = ENT_NOQUOTES ) { return htmlspecialchars_decode( (string) $s, $q ); }
function wp_kses( $s, $a = array() ) { return (string) $s; }
function wp_kses_post( $s ) { return (string) $s; }
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function wp_json_encode( $v, $o = 0 ) { return json_encode( $v, $o ); }
function wp_slash( $v ) { return is_array( $v ) ? array_map( 'wp_slash', $v ) : ( is_string( $v ) ? addslashes( $v ) : $v ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function absint( $n ) { return abs( (int) $n ); }
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function sanitize_html_class( $c, $f = '' ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
function sanitize_title( $t ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $t ) ), '-' ); }
/** Core's, for the letters a check types. */
function remove_accents( $text, $locale = '' ) { return strtr( (string) $text, array( 'Ż' => 'Z', 'ż' => 'z', 'Ł' => 'L', 'ł' => 'l', 'ó' => 'o', 'Ó' => 'O', 'ś' => 's', 'Ś' => 'S', 'ź' => 'z', 'ą' => 'a', 'ę' => 'e', 'ć' => 'c', 'ń' => 'n', 'é' => 'e', 'É' => 'E', 'ñ' => 'n' ) ); }
function wp_parse_args( $args, $defaults = array() ) { return array_merge( $defaults, (array) $args ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( (string) $url, $component ); }
function wp_parse_str( $input, &$result ) { parse_str( (string) $input, $result ); }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, $d ); }
function wp_date( $format, $time = null, $zone = null ) { return gmdate( $format, null === $time ? time() : (int) $time ); }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function wp_generate_uuid4() { static $n = 0; return 'uuid-' . ++$n; }
function wp_unique_id( $prefix = '' ) { static $n = 0; return $prefix . ++$n; }
function wp_generate_password( $length = 12, $special = true, $extra = false ) { static $n = 0; return str_pad( 'w' . ++$n, (int) $length, 'x' ); }
function checked( $a, $b = true, $echo = true ) { $out = (string) $a === (string) $b ? ' checked=\'checked\'' : ''; if ( $echo ) { echo $out; } return $out; }
function selected( $a, $b = true, $echo = true ) { $out = (string) $a === (string) $b ? ' selected=\'selected\'' : ''; if ( $echo ) { echo $out; } return $out; }
function disabled( $a, $b = true, $echo = true ) { $out = (string) $a === (string) $b ? ' disabled=\'disabled\'' : ''; if ( $echo ) { echo $out; } return $out; }

function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['hooks'][ $hook ][] = $callback; return true; }
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { return true; }
/** What `$GLOBALS['filters']` holds for a hook answers, in its order; the value goes through as it is for every other hook. */
function apply_filters( $hook, $value, ...$rest ) {
	foreach ( $GLOBALS['filters'][ $hook ] ?? array() as $callback ) { $value = $callback( $value, ...$rest ); }
	return $value;
}
function do_action( $hook, ...$args ) {
	foreach ( $GLOBALS['hooks'][ $hook ] ?? array() as $callback ) { call_user_func_array( $callback, $args ); }
}
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $autoload = null ) {
	if ( array_key_exists( $k, $GLOBALS['opts'] ) && $GLOBALS['opts'][ $k ] === $v ) { return false; }
	$GLOBALS['opts'][ $k ] = $v;
	return true;
}
function add_option( $k, $v = '', $deprecated = '', $autoload = null ) {
	if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; }
	$GLOBALS['opts'][ $k ] = $v;
	return true;
}
function delete_option( $k ) { $had = array_key_exists( $k, $GLOBALS['opts'] ); unset( $GLOBALS['opts'][ $k ] ); return $had; }
/** The events booked, by hook: when each runs. A check runs one with do_action(). */
function wp_next_scheduled( $hook, $args = array() ) { return $GLOBALS['events_booked'][ $hook ] ?? false; }
function wp_schedule_single_event( $time, $hook, $args = array(), $wp_error = false ) { $GLOBALS['events_booked'][ $hook ] = (int) $time; return true; }
function get_transient( $k ) { return $GLOBALS['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function wp_hash( $data, $scheme = 'auth' ) { return hash_hmac( 'md5', (string) $data, 'invented-salt-' . $scheme ); }
function wp_cache_get( $key, $group = '' ) { return false; }
function wp_cache_set( $key, $value, $group = '' ) { $GLOBALS['cached'][] = array( $key, $value, $group ); return true; }
function wp_cache_delete( $key, $group = '' ) { $GLOBALS['forgot'][ $group . ':' . $key ] = true; return true; }

function get_current_user_id() { return (int) $GLOBALS['uid']; }
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }
function get_userdata( $id ) { return $GLOBALS['users'][ (int) $id ] ?? false; }
function wp_get_current_user() { return $GLOBALS['users'][ (int) $GLOBALS['uid'] ]; }
function get_user_meta( $id, $key = '', $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $key ] ?? ( $single ? '' : array() ); }
function update_user_meta( $id, $key, $value ) { $GLOBALS['umeta'][ (int) $id ][ $key ] = wp_unslash( $value ); return true; }
function delete_user_meta( $id, $key ) { unset( $GLOBALS['umeta'][ (int) $id ][ $key ] ); return true; }

function get_post_stati() { return array( 'publish' => 'publish', 'draft' => 'draft', 'pending' => 'pending', 'private' => 'private', 'trash' => 'trash', 'auto-draft' => 'auto-draft' ); }
function register_post_type( $type, $args ) { $GLOBALS['types'][ $type ] = $args; }
function post_type_supports( $type, $feature ) { return in_array( $feature, $GLOBALS['types'][ $type ]['supports'] ?? array(), true ); }
function register_post_meta( $type, $key, $args ) {
	if ( ! empty( $args['revisions_enabled'] ) && post_type_supports( $type, 'revisions' ) ) { $GLOBALS['revisioned'][ $type ][ $key ] = true; }
	return true;
}
function wp_insert_post( $postarr, $wp_error = false ) {
	$postarr = wp_unslash( $postarr );
	$post    = new WP_Post();
	$post->ID          = ++$GLOBALS['next_id'];
	$post->post_type   = $postarr['post_type'] ?? 'post';
	$post->post_status = $postarr['post_status'] ?? 'draft';
	$post->post_title  = $postarr['post_title'] ?? '';
	$GLOBALS['posts'][ $post->ID ] = $post;
	return $post->ID;
}
function wp_update_post( $postarr, $wp_error = false ) {
	$postarr = wp_unslash( $postarr );
	$id      = (int) ( $postarr['ID'] ?? 0 );
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) { return $wp_error ? new WP_Error( 'invalid_post' ) : 0; }
	foreach ( array( 'post_title', 'post_status' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) { $GLOBALS['posts'][ $id ]->$field = $postarr[ $field ]; }
	}
	$type = $GLOBALS['posts'][ $id ]->post_type;
	if ( post_type_supports( $type, 'revisions' ) ) {
		$copy = array();
		foreach ( array_keys( $GLOBALS['revisioned'][ $type ] ?? array() ) as $key ) { $copy[ $key ] = $GLOBALS['pmeta'][ $id ][ $key ] ?? null; }
		$rev                = new WP_Post();
		$rev->ID            = 100000 + ++$GLOBALS['next_rev'];
		$rev->post_type     = 'revision';
		$rev->post_parent   = $id;
		$rev->post_author   = get_current_user_id();
		$rev->post_date_gmt = gmdate( 'Y-m-d H:i:s', 1790000000 + 60 * $GLOBALS['next_rev'] );
		$GLOBALS['posts'][ $rev->ID ] = $rev;
		$GLOBALS['pmeta'][ $rev->ID ] = $copy;
	}
	return $id;
}
function wp_get_post_revisions( $post_id, $args = array() ) {
	$found = array_filter( $GLOBALS['posts'], static function ( $post ) use ( $post_id ) { return 'revision' === $post->post_type && (int) $post->post_parent === (int) $post_id; } );
	usort( $found, static function ( $a, $b ) { return $b->ID - $a->ID; } );
	$limit = (int) ( $args['posts_per_page'] ?? -1 );
	return $limit > 0 ? array_slice( $found, 0, $limit ) : $found;
}
function wp_revisions_to_keep( $post ) { return -1; }
function get_post( $id ) { return $GLOBALS['posts'][ (int) $id ] ?? null; }
function get_post_status( $id ) { return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ]->post_status : false; }
function get_posts( $args = array() ) {
	$out = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) || ! in_array( $post->post_status, (array) ( $args['post_status'] ?? 'publish' ), true ) ) { continue; }
		$out[] = 'ids' === ( $args['fields'] ?? '' ) ? $post->ID : $post;
	}
	return $out;
}
function wp_delete_post( $id, $force = false ) { $post = $GLOBALS['posts'][ (int) $id ] ?? false; unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ] ); return $post; }
function get_post_meta( $id, $key = '', $single = false ) { return $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? ''; }
function update_post_meta( $id, $key, $value, $prev = '' ) {
	if ( '' !== $prev && ( $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? '' ) !== $prev ) { return false; }
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = wp_unslash( $value );
	return true;
}
function delete_post_meta( $id, $key ) { unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ); return true; }

function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function home_url( $path = '' ) { return 'https://example.test' . $path; }
function is_admin() { return ! empty( $GLOBALS['in_admin'] ); }
/** Core's: what the address holds is read and encoded again; what is added goes in as it is given. */
function add_query_arg( ...$args ) {
	$new  = is_array( $args[0] ) ? $args[0] : array( $args[0] => $args[1] );
	$uri  = (string) ( is_array( $args[0] ) ? ( $args[1] ?? $_SERVER['REQUEST_URI'] ) : ( $args[2] ?? $_SERVER['REQUEST_URI'] ) );
	$frag = (string) strstr( $uri, '#' );
	$uri  = '' !== $frag ? substr( $uri, 0, -strlen( $frag ) ) : $uri;
	list( $base, $query ) = array_pad( explode( '?', $uri, 2 ), 2, '' );
	parse_str( $query, $have );
	array_walk_recursive( $have, static function ( &$value ) { $value = urlencode( $value ); } );
	$pairs = array();
	foreach ( array_merge( $have, $new ) as $name => $value ) {
		if ( false !== $value && null !== $value ) { $pairs[] = $name . ( '' === (string) $value ? '' : '=' . $value ); }
	}
	return $base . ( $pairs ? '?' . implode( '&', $pairs ) : '' ) . $frag;
}
function remove_query_arg( $keys, $uri = false ) { return add_query_arg( array_fill_keys( (array) $keys, false ), false === $uri ? $_SERVER['REQUEST_URI'] : $uri ); }
/** Core's: letters of another alphabet are encoded, a character an address cannot hold is taken out, and so is an encoded line break. */
function wp_sanitize_redirect( $location ) {
	$location = preg_replace_callback( '/[\x80-\xff]/', static function ( $m ) { return rawurlencode( $m[0] ); }, str_replace( ' ', '%20', (string) $location ) );
	return str_ireplace( array( '%0d', '%0a' ), '', preg_replace( '|[^a-z0-9-~+_.?#=&;,/:%!*\[\]()@]|i', '', $location ) );
}
function wp_safe_redirect( $location, $status = 302 ) { throw new RedirectSignal( wp_sanitize_redirect( $location ) ); }
function wp_get_referer() { return $GLOBALS['referer'] ?? false; }
function wp_create_nonce( $action = -1 ) { return substr( md5( 'nonce|' . $action . '|' . $GLOBALS['uid'] ), 0, 10 ); }
function wp_verify_nonce( $nonce, $action = -1 ) { return (string) $nonce === wp_create_nonce( $action ) ? 1 : false; }
/** Core's: the address the form is drawn on. */
function wp_referer_field( $display = true ) {
	$field = '<input type="hidden" name="_wp_http_referer" value="' . esc_attr( $_SERVER['REQUEST_URI'] ) . '" />';
	if ( $display ) { echo $field; }
	return $field;
}
function wp_nonce_ays( $action ) { wp_die( 'The link you followed has expired.' ); }
function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $display = true ) {
	$field = '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '" />';
	if ( $display ) { echo $field; }
	return $field;
}
function check_admin_referer( $action = -1, $name = '_wpnonce' ) {
	if ( ! wp_verify_nonce( $_REQUEST[ $name ] ?? '', $action ) ) { throw new DieSignal( 'The link you followed has expired.' ); }
	return 1;
}
function wp_die( $message = '', $title = '', $args = array() ) { throw new DieSignal( is_string( $message ) ? $message : '' ); }
function wp_send_json_success( $data = null ) { throw new JsonSignal( json_encode( array( 'success' => true, 'data' => $data ) ) ); }
function wp_send_json_error( $data = null, $status = null ) { throw new JsonSignal( json_encode( array( 'success' => false, 'data' => $data ) ) ); }
function submit_button( $text = '', $type = 'primary', $name = 'submit', $wrap = true, $attrs = array() ) { echo '<button type="submit" name="' . esc_attr( $name ) . '">' . esc_html( $text ) . '</button>'; }

function wp_register_style( $handle, ...$rest ) { $GLOBALS['registered'][ $handle ] = $rest[0] ?? ''; return true; }
function wp_register_script( $handle, ...$rest ) { $GLOBALS['registered'][ $handle ] = $rest[0] ?? ''; return true; }
function wp_enqueue_style( $handle, ...$rest ) { $GLOBALS['enqueued'][ $handle ] = $rest[0] ?? ( $GLOBALS['registered'][ $handle ] ?? '' ); }
function wp_enqueue_script( $handle, ...$rest ) { $GLOBALS['enqueued'][ $handle ] = $rest[0] ?? ( $GLOBALS['registered'][ $handle ] ?? '' ); }
function wp_style_is( $handle, $list = 'enqueued' ) { return isset( $GLOBALS[ 'registered' === $list ? 'registered' : 'enqueued' ][ $handle ] ); }
function wp_script_is( $handle, $list = 'enqueued' ) { return wp_style_is( $handle, $list ); }
function wp_localize_script( ...$args ) { return true; }
function wp_add_inline_script( ...$args ) { return true; }

/** Nothing here may write to anybody: every email is noted, for the checks that none was sent. */
function wp_mail( $to, $subject = '', $message = '', $headers = '', $attachments = array() ) { $GLOBALS['mails'][] = $to; return true; }

/* ---- Learn, as the real client reads it ----------------------------------- */

/** The other person's part, once. */
function meanwhile( $when = 'meanwhile' ) {
	$run = $GLOBALS[ $when ] ?? null;
	$GLOBALS[ $when ] = null;
	if ( is_callable( $run ) ) { $run(); }
}
/** The tracks whose turn somebody holds now. */
function turns() { return array_values( preg_grep( '/^wpcpm_track_turn_/', array_keys( $GLOBALS['opts'] ) ) ); }
/** The locks' table, on which the other person acts in the moment before a turn is taken (`meanwhile`), before the lock of what is live is (`meanwhile_live`), before the invitation links' lock is (`meanwhile_link`), or before the certificate codes' lock is (`meanwhile_code`). */
class Tracks_Wpdb extends WPCPM_Test_Options_Wpdb {
	public function query( $sql ) {
		if ( 1 === preg_match( "/^INSERT IGNORE .*'wpcpm_track_turn_/", (string) $sql ) ) { meanwhile(); }
		if ( 1 === preg_match( "/^INSERT IGNORE .*'wpcpm_tracks_live_lock'/", (string) $sql ) ) { meanwhile( 'meanwhile_live' ); }
		if ( 1 === preg_match( "/^INSERT IGNORE .*'wpcpm_track_invites_lock'/", (string) $sql ) ) { meanwhile( 'meanwhile_link' ); }
		if ( 1 === preg_match( "/^INSERT IGNORE .*'wpcpm_certificate_codes_lock'/", (string) $sql ) ) { meanwhile( 'meanwhile_code' ); }
		return parent::query( $sql );
	}
}
$GLOBALS['wpdb'] = new Tracks_Wpdb();
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['learn_asked'][] = turns();
	meanwhile();
	return $GLOBALS['http'][ $url ] ?? new WP_Error( 'http_request_failed', 'cURL error 28: Connection timed out' );
}
function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) ? ( $r['response']['code'] ?? 200 ) : 0; }
function wp_remote_retrieve_body( $r ) { return is_array( $r ) ? ( $r['body'] ?? '' ) : ''; }
/** Let Learn answer one course by its slug, and its lessons: module title => list of [ id, title ]. */
function learn_has( $slug, $id, $title, array $modules = array() ) {
	$base    = 'https://learn.wordpress.org/wp-json/';
	$entries = array();
	foreach ( $modules as $module => $lessons ) {
		$entries[] = array(
			'type'    => 'module',
			'id'      => 100 + count( $entries ),
			'title'   => $module,
			'lessons' => array_map( static function ( $l ) { return array( 'type' => 'lesson', 'id' => $l[0], 'title' => $l[1], 'draft' => false ); }, $lessons ),
		);
	}
	$GLOBALS['http'][ $base . 'wp/v2/courses?slug=' . $slug . '&_fields=id,slug,status,link,title' ] = array( 'body' => json_encode( array( array( 'id' => $id, 'slug' => $slug, 'title' => array( 'rendered' => $title ) ) ) ) );
	$GLOBALS['http'][ $base . 'sensei-internal/v1/course-structure/' . (int) $id ] = array( 'body' => json_encode( $entries ) );
}

/* ---- the plugin's other pieces, stood in for by their contracts ----------- */

class WPCPM_Settings {
	const OPT_NAME = 'wpcpm_settings';
	public static function get() { return $GLOBALS['settings'] + array( 'student_statuses' => array(), 'past_statuses' => array( 'Graduate', 'Dropped out' ) ); }
	public static function get_value( $key, $fallback = null ) { return self::get()[ $key ] ?? $fallback; }
	public static function has_schema_token() { return false; }
	public static function add_student_status( $status ) {
		if ( ! in_array( $status, self::get()['student_statuses'], true ) ) { $GLOBALS['settings']['student_statuses'][] = $status; }
		return true;
	}
}
class WPCPM_Settings_View {
	public static function url( $anchor = '' ) { return DASH . '?wpcpm_view=settings#wpcpm-' . $anchor; }
	public static function link( $anchor, $text = '' ) { return '<a href="' . esc_url( self::url( $anchor ) ) . '">' . esc_html( $text ) . '</a>'; }
}
class WPCPM_Mentors_Sync {
	public static function lookups() { return array( 'teams' => array( 'recEXAMPLETEAM001' => 'Example Team' ) ); }
	public static function is_record_id( $id ) { return 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', (string) $id ); }
	public static function fields() { return array( 'report_name' => 'Name', 'report_email' => 'Email', 'report_status' => 'Status', 'report_mentor' => 'Mentor' ); }
}
/** The page the views belong to: published while `$GLOBALS['page']` is set. */
class WPCPM_Administrators_Dashboard {
	const VIEW_ARG       = 'wpcpm_view';
	const VIEW_TRACKS    = 'tracks';
	const VIEW_STUDENTS  = 'students';
	const ARG_ENROLLMENT = 'wpcpm_enrollment';
	public static function page_url() { return empty( $GLOBALS['page'] ) ? '' : DASH; }
	public static function view_url( $view = 'overview' ) { return (string) add_query_arg( self::VIEW_ARG, rawurlencode( $view ), DASH ); }
	public static function is_view( $view ) { return 'tracks' === $view && WPCPM_Tracks_View::shown(); }
}
/** The sponsors who can be a track's partners, by key: `eligible` today, and the others the store knows. */
class WPCPM_Track_Partners {
	const FIELD = 'wpcpm_sponsors';
	public static function eligible( $today = '' ) { return $GLOBALS['eligible']; }
	public static function choices( array $stored, $today = '' ) {
		$choices = array_map( static function ( $name ) { return array( 'label' => $name, 'note' => '' ); }, self::eligible() );
		foreach ( $stored as $key ) {
			if ( ! isset( $choices[ $key ] ) ) { $choices[ $key ] = array( 'label' => $GLOBALS['lapsed'][ $key ] ?? $key, 'note' => isset( $GLOBALS['lapsed'][ $key ] ) ? 'no longer a Partner' : 'unknown sponsor' ); }
		}
		return $choices;
	}
	public static function render_line( $key, $today = '', $keys = null ) { return array() === (array) $keys ? '' : '<div class="wpcpm-student__partners">' . esc_html( implode( ' ', (array) $keys ) ) . '</div>'; }
}
/** Counts by the status words, for the site whose record is Airtable's: with the site's own record nothing asks it. */
class WPCPM_Students_Sync {
	public static function count_on_status( $status ) { return 1000000; }
}
/** Whose record a student's page is drawn from: one record, for `students_page()`. */
class WPCPM_Mentor_Calls {
	const RECORD = 'recEXAMPLEREPORT1';
	public static function student_record( $user_id ) { return self::RECORD; }
}
/** The record's enrollments, as `on_track()` puts them. */
class WPCPM_People_Views {
	public static function batch( callable $work ) { return $work(); }
	public static function list_view() { return array( 'enrollments' => array_merge( array(), ...array_values( $GLOBALS['on_track'] ) ), 'mentors' => array() ); }
}
/** The enrollments themselves: those of `on_track()`, and those of `$GLOBALS['unlisted']`, which the list does not hold yet. A suite whose checks need a whole enrollment declares its own before it loads this file. */
if ( ! class_exists( 'WPCPM_Enrollments', false ) ) {
	class WPCPM_Enrollments {
		const META_STATE       = '_wpcpm_enr_state';
		const META_CLOSED_FROM = '_wpcpm_enr_closed_from';
		public static function on_track( $track ) {
			$ids = array();
			foreach ( array_merge( $GLOBALS['on_track'][ $track ] ?? array(), $GLOBALS['unlisted'][ $track ] ?? array() ) as $at => $row ) {
				$ids[]                          = 90000 + $at;
				$GLOBALS['pmeta'][ 90000 + $at ] = array( self::META_STATE => $row['state'] );
			}
			return $ids;
		}
		public static function get( $id ) { return array( 'key' => 'enrEXAMPLE' . $id, 'name' => 'Student Example ' . $id ); }
	}
}
/** Put students on a track, by its key: so many whose program is not over, all of them waiting for graduation, whose status words name no track; so many past ones; and so many who wait for a decision. */
function on_track( $key, $now, $past = 0, $waiting = 0 ) {
	$GLOBALS['on_track'][ $key ] = array_merge(
		$now > 0 ? array_fill( 0, $now, array( 'state' => 'pending', 'track' => $key, 'user_id' => 9 ) ) : array(),
		$past > 0 ? array_fill( 0, $past, array( 'state' => 'graduated', 'track' => $key, 'user_id' => 9 ) ) : array(),
		$waiting > 0 ? array_fill( 0, $waiting, array( 'state' => 'registered', 'track' => $key, 'user_id' => 9 ) ) : array()
	);
}
/** The two pages whose sheets dress the form of the Student Report Card; the button is the page's own. */
class WPCPM_Students_Dashboard {
	const STYLE = 'wpcpm-student-dashboard';
	/** Whether nothing comes next for a student: nobody in this world has finished or left. */
	public static function over( array $program ): bool { return false; }
	public static function render_course_button( $course ) { printf( '<p class="wpcpm-student__actions"><a class="wpcpm-button" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a></p>', esc_url( $course ), 'Open your course' ); }
}
class WPCPM_Call_Calendar {
	const STYLE = 'wpcpm-call-calendar';
	public static function register_assets() { wp_register_style( self::STYLE, WPCPM_PLUGIN_URL . 'assets/css/calendar.css' ); }
}
class WPCPM_Mail_Templates {
	public static function flush() {}
	public static function text_of( $id ) { return isset( $GLOBALS['mail_text'][ $id ] ) ? array( 'body' => $GLOBALS['mail_text'][ $id ] ) : null; }
	/** When an email was last saved on its page; 0 when it never was. */
	public static function saved_at( $id ) { return (int) ( $GLOBALS['mail_saved'][ $id ] ?? 0 ); }
}
/** The certificate codes: which tracks have one. The code itself is never answered. A suite that sets REAL_CODES has the plugin's own class and its seal. */
if ( defined( 'REAL_CODES' ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-secret.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-certificate-codes.php';
} else {
	class WPCPM_Certificate_Codes {
		public static function has( $key ): bool { return in_array( $key, $GLOBALS['has_code'] ?? array(), true ); }
		public static function mark( $key ): string { return md5( $key . ( self::has( $key ) ? 'set' : '' ) ); }
		public static function readers( $key ): int { return 0; }
		public static function waiting( $key ): array { return $GLOBALS['code_waits'][ $key ] ?? array(); }
	}
}
/** The Emails pages: where an email's own page is, while the site has the tool. */
class WPCPM_Emails_View {
	public static function shown() { return empty( $GLOBALS['no_emails_tool'] ); }
	public static function url( $page = '', $id = '' ) { return 'https://example.test/administrator-dashboard/?wpcpm_view=emails&wpcpm_emails_one=' . $id; }
}
class WPCPM_Tools {
	public static function get( $id ) { return null; }
}
/** The links to the guide's tasks: bin/test-guide-jobs.php holds that each names a task the guide has. */
class WPCPM_Guide_Jobs {
	public static function link( $key, $about = '', $words = '' ) { return '<a class="wpcpm-job-link" href="https://example.test/administrator-guide/#' . $key . '">How to do this<span class="screen-reader-text">: ' . esc_html( $about ) . '</span></a>'; }
}
/** The tasks of the guide a page links to, in the order it draws them. */
function guide_links( $html ) { return preg_match_all( '~/administrator-guide/#([a-z-]+)"~', (string) $html, $found ) ? $found[1] : array(); }

foreach ( array(
	'includes/class-wpcpm-roles.php', 'includes/class-wpcpm-icons.php', 'includes/class-wpcpm-ui.php', 'includes/class-wpcpm-form-errors.php', 'includes/class-wpcpm-request.php', 'includes/class-wpcpm-typed-text.php', 'includes/class-wpcpm-flash.php', 'includes/class-wpcpm-return.php',
	'includes/class-wpcpm-lock.php', 'includes/class-wpcpm-dates.php', 'includes/class-wpcpm-dashboard-card.php', 'includes/class-wpcpm-list-state.php', 'includes/class-wpcpm-learn.php', 'includes/class-wpcpm-program.php', 'includes/class-wpcpm-cohort.php', 'includes/modules/class-wpcpm-enrollment-states.php', 'includes/modules/class-wpcpm-people.php', 'includes/modules/class-wpcpm-people-fill.php',
	'includes/class-wpcpm-field-value.php', 'includes/class-wpcpm-image-upload.php', 'includes/class-wpcpm-contribution-teams.php', 'includes/modules/class-wpcpm-student-report-form.php',
	'includes/tracks/class-wpcpm-track-palette.php', 'includes/tracks/class-wpcpm-track-definition.php', 'includes/tracks/class-wpcpm-track-diff.php', 'includes/tracks/class-wpcpm-track-headings.php', 'includes/tracks/class-wpcpm-track-changes.php', 'includes/tracks/class-wpcpm-track-place.php', 'includes/tracks/class-wpcpm-track-columns.php', 'includes/tracks/class-wpcpm-track-questions.php',
	'includes/tracks/class-wpcpm-track-invites.php', 'includes/tracks/class-wpcpm-track-choice.php', 'includes/tracks/class-wpcpm-tracks.php', 'includes/tracks/class-wpcpm-track-publish.php', 'includes/tracks/class-wpcpm-track-live.php', 'includes/tracks/class-wpcpm-track-store.php',
	'includes/tools/class-wpcpm-tool.php', 'includes/tools/class-wpcpm-track-drawn.php', 'includes/tools/class-wpcpm-track-turn.php', 'includes/tools/class-wpcpm-track-names.php', 'includes/tools/class-wpcpm-track-editor.php', 'includes/tools/class-wpcpm-track-editor-screen.php', 'includes/tools/class-wpcpm-track-builder-screen.php', 'includes/tools/class-wpcpm-track-history-screen.php',
	'includes/tools/class-wpcpm-track-certificate.php', 'includes/tools/class-wpcpm-track-certificate-press.php', 'includes/tools/class-wpcpm-track-builder.php', 'includes/class-wpcpm-admin-redirects.php',
	'includes/modules/class-wpcpm-tracks-view.php', 'includes/modules/class-wpcpm-track-view.php', 'includes/modules/class-wpcpm-track-question-form.php', 'includes/modules/class-wpcpm-track-questions-view.php', 'includes/modules/class-wpcpm-track-publish-view.php',
	'includes/modules/class-wpcpm-track-certificate-view.php',
) as $file ) {
	if ( is_file( WPCPM_PLUGIN_DIR . $file ) ) { require_once WPCPM_PLUGIN_DIR . $file; }
}

/* ---- the site a check starts from ----------------------------------------- */

/** A site that keeps the record, with the dashboard's page published, two Administrators and the four original tracks as the plugin's own seeding leaves them; or none. */
function fresh_site( $seeded = true ) {
	foreach ( array( 'posts', 'pmeta', 'opts', 'transients', 'http', 'umeta', 'hooks', 'enqueued', 'registered', 'mails', 'on_track', 'unlisted', 'mail_text', 'eligible', 'lapsed', 'types', 'revisioned', 'grants', 'forgot', 'learn_asked' ) as $kept ) { $GLOBALS[ $kept ] = array(); }
	$GLOBALS['next_id']  = 100;
	$GLOBALS['next_rev'] = 0;
	$GLOBALS['uid']      = 5;
	$GLOBALS['manage']   = array( 5, 6 );
	$GLOBALS['users']    = array( 5 => new WP_User( 5, 'Ana Example' ), 6 => new WP_User( 6, 'Piotr Example' ), 9 => new WP_User( 9, 'Reader Example' ) );
	$GLOBALS['settings'] = array( 'people_on_site' => true, 'student_statuses' => array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Designer Track' ) );
	$GLOBALS['page']     = true;
	$GLOBALS['meanwhile'] = $GLOBALS['meanwhile_live'] = $GLOBALS['meanwhile_link'] = $GLOBALS['meanwhile_code'] = null;
	$GLOBALS['events_booked'] = array();
	$_SERVER['REQUEST_URI'] = '/administrator-dashboard/';
	$_GET = $_POST = $_REQUEST = array();
	WPCPM_Track_Store::register_post_type();
	WPCPM_Track_Store::register_meta();
	if ( $seeded ) { WPCPM_Track_Store::maybe_seed(); }
	( new WPCPM_Track_Builder() )->boot();
	another_request();
}

/** What one request kept of the site, forgotten: the next one reads it anew. */
function another_request() {
	WPCPM_Tracks::flush();
	WPCPM_Dashboard_Card::forget();
	$taken = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) { $taken->setAccessible( true ); }
	$taken->setValue( null, array() );
	$GLOBALS['enqueued'] = array();
}

/** The arguments of an address, as PHP reads them. */
function args_of( $address ) {
	parse_str( (string) parse_url( strtok( (string) $address, '#' ), PHP_URL_QUERY ), $query );
	return $query;
}

/** A page opened at its address, as one request draws it: the dashboard's view, or the old screen in wp-admin. */
function open( $address, $uid = 5 ) {
	$GLOBALS['uid'] = (int) $uid;
	$query          = args_of( $address );
	$_GET           = $_REQUEST = wp_slash( $query );
	$_POST          = array();
	another_request();
	ob_start();
	try {
		if ( 0 === strpos( $address, DASH ) ) {
			WPCPM_UI::enter( 'administrator' );
			WPCPM_Tracks_View::render( array( 'page_name' => '<h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1>', 'messages' => static function () {} ) );
			WPCPM_UI::leave();
		} else {
			$GLOBALS['in_admin'] = true;
			( new WPCPM_Track_Builder() )->render_admin_page();
			$GLOBALS['in_admin'] = false;
		}
	} catch ( DieSignal $e ) {
		echo 'die:' . $e->getMessage();
	}
	$html  = (string) ob_get_clean();
	$_GET  = $_REQUEST = array();
	return $html;
}

/** A form's fields as PHP reads them: `a[b]` is the entry `b` of the list `a`. */
function nested( array $fields ) {
	foreach ( $fields as $name => $value ) {
		if ( preg_match( '/^([^\[]+)\[([^\]]+)\]$/', (string) $name, $part ) ) {
			unset( $fields[ $name ] );
			$fields[ $part[1] ][ $part[2] ] = $value;
		}
	}

	return $fields;
}
/** A form posted to admin-post.php: the address it answers with, or "die:" and what it said. */
function press( array $fields, $uid = 5 ) {
	$GLOBALS['uid'] = (int) $uid;
	$_GET           = array();
	$_POST          = $_REQUEST = wp_slash( nested( $fields ) );
	another_request();
	$answer = 'nothing answered ' . ( $fields['action'] ?? 'a form with no action' );
	try {
		do_action( 'admin_post_' . ( $fields['action'] ?? '' ) );
	} catch ( RedirectSignal $e ) {
		$answer = $e->getMessage();
	} catch ( DieSignal $e ) {
		$answer = 'die:' . $e->getMessage();
	} catch ( JsonSignal $e ) {
		$answer = 'json:' . $e->getMessage();
	}
	$_POST = $_REQUEST = array();
	return $answer;
}

/** The forms of some markup that post one action, each as the browser would send it untouched. */
function forms_of( $html, $action ) {
	preg_match_all( '#<form\b[^>]*>(.*?)</form>#s', (string) $html, $forms );
	return array_values( array_filter( array_map( 'browser_post', $forms[1] ), static function ( $fields ) use ( $action ) { return ( $fields['action'] ?? '' ) === $action; } ) );
}
/** The first of them, or no fields. */
function form_of( $html, $action ) { return forms_of( $html, $action )[0] ?? array(); }

/* ---- reading a drawing ---------------------------------------------------- */

$total = 0;
$fails = 0;
function ck( $label, $actual, $expected ) {
	global $total, $fails;
	++$total;
	if ( $actual === $expected ) { echo "  ok   {$label}\n"; return; }
	++$fails;
	echo "  FAIL {$label}\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}
function has( $haystack, $needle ) { return false !== strpos( (string) $haystack, (string) $needle ); }
/** The words of some markup, in the order read. */
function plain( $html ) { return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( str_replace( array( '<wbr>', '<' ), array( '', ' <' ), (string) $html ) ), ENT_QUOTES ) ) ); }
/** The rows of a table, each as its words. */
function rows_in( $html ) {
	preg_match_all( '#<tr role="row"[^>]*>(.*?)</tr>#s', (string) preg_replace( '#<thead.*?</thead>#s', '', (string) $html ), $found );
	return array_map( 'plain', $found[1] );
}
/** The items of a list, each as its words, with the list an item holds in them. */
function items_in( $html ) {
	preg_match_all( '#<li\b[^>]*>((?:[^<]++|<(?!/?li\b)|(?R))*+)</li>#', (string) $html, $found );
	return array_map( 'plain', $found[1] );
}
/** The element that opens with some markup, to its own closing tag, byte for byte; '' when the page has none. */
function element( $html, $opens ) {
	$at = strpos( $html, $opens );
	if ( false === $at ) { return ''; }
	$tag   = substr( $opens, 1, strcspn( $opens, " >", 1 ) );
	$depth = 0;
	preg_match_all( '#<(/?)' . $tag . '\b[^>]*>#', $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE, $at );
	foreach ( $tags as $found ) {
		$depth += '/' === $found[1][0] ? -1 : 1;
		if ( 0 === $depth ) { return substr( $html, $at, $found[0][1] + strlen( $found[0][0] ) - $at ); }
	}
	return '';
}
/** The words of some markup as they stand on the page, with no space where only a tag is. */
function sentence( $html ) { return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( (string) $html ), ENT_QUOTES ) ) ); }
/** What the last press left says, on the page it ended on. */
function said_on( $html ) { return element( $html, '<p class="wpcpm-dashboard__message' ); }
/** A draft of a track, as Duplicate and New track make one. */
function a_draft( $label, $status, $key, array $more = array() ) {
	return (int) WPCPM_Track_Store::create( $more + array( 'label' => $label, 'status' => $status, 'key' => $key, 'questions' => array() ) );
}
/** The odd column names of the plan's section 9, each on a question of its own, and two that break markup. */
const ODD_COLUMNS = array( 'Company ', 'Ads & posts', 'A+B tests', 'Talk #2', '100% done', '50%20 off', 'Slack/GitHub notes', 'Café notes', 'CAPITALS and small', 'It\'s "quoted"', 'back\\slash', 'a &amp; b typed' );
/**
 * A live track that holds every property a track and a question can have, in an order no form writes them in, on columns an
 * address or a form could change on the way.
 */
function every_property() {
	$GLOBALS['eligible']['spoEXAMPLE0000001'] = 'Example Hosting';
	$GLOBALS['lapsed']['spoEXAMPLE0000002']   = 'Example Lapsed & Co';
	$texts = static function ( $n ) {
		return array( 'why' => "Why {$n}: \"quoted\" & kept", 'note' => 'It\'s a note', 'help' => 'Help with a back\\slash &amp; an entity', 'lead' => 'Heading ' . $n, 'subgroup' => 'Under ' . $n );
	};
	$controls = array(
		array( 'type' => 'text', 'maxlength' => 80, 'read_only' => true ),
		array( 'mono' => true, 'type' => 'textarea' ),
		array( 'type' => 'richtext', 'optional' => true ),
		array( 'type' => 'url', 'required' => true ),
		array( 'type' => 'email', 'learn_lesson_id' => 902 ),
		array( 'step' => '0.5', 'max' => 10, 'min' => 0, 'type' => 'number' ),
		array( 'type' => 'checkbox', 'hide_from_institution' => true ),
		array( 'options' => array( 'One & two', 'It\'s "three"', '50%20' ), 'type' => 'select' ),
		array( 'type' => 'image' ),
		array( 'step' => 1, 'max' => 5, 'min' => 1, 'type' => 'number', 'airtable_type' => 'number' ),
		array( 'type' => 'text', 'airtable_type' => 'multilineText' ),
		array( 'type' => 'text', 'learn_lesson_id' => 901 ),
	);
	$questions = array( 'Hours' => array( 'step' => '1', 'group' => 'hours', 'label' => 'Hours', 'type' => 'number', 'min' => 0, 'max' => 300 ) );
	foreach ( ODD_COLUMNS as $n => $column ) {
		$questions[ $column ] = $texts( $n ) + array( 'stack' => true, 'one_answer' => true, 'row' => 'row-' . intdiv( $n, 2 ) ) + $controls[ $n ] + array( 'group' => WPCPM_Track_Definition::GROUPS[ 1 + $n % 3 ], 'label' => "Question {$n}: what's \"this\" & that?" );
	}
	$id = (int) WPCPM_Track_Store::create( array(
		'questions'          => $questions,
		'partners_narrative' => "First line, \"quoted\" & kept.\n\n  A second, with a back\\slash\nand &amp; typed.",
		'sponsors'           => array( 'spoEXAMPLE0000002', 'spoEXAMPLE0000001' ),
		'hue'                => 'cyan',
		'hours_target'       => 0,
		'learn_course_id'    => 900,
		'course_url'         => 'https://learn.wordpress.org/course/example-course/',
		'label'              => 'Every "property" & more',
		'key'                => 'every',
		'status'             => 'Every Status',
	) );
	$refused = WPCPM_Track_Store::check( $id, WPCPM_Track_Store::get( $id ) );
	if ( $refused ) { exit( 'the track with every property is refused: ' . print_r( $refused, true ) ); }
	WPCPM_Track_Store::publish( $id );
	return $id;
}
/** A private join link, and whether some text holds it, whole or in part, as it is or encoded. */
const JOIN = 'https://learn.wordpress.org/course/example-join/?invite=EXAMPLE-SECRET-77';
function leaks( $text ) { return has( $text, 'EXAMPLE-SECRET' ) || has( $text, 'example-join' ); }
/** Every address of the Track Builder on the dashboard for one track, by a name for each. */
function every_page( $id ) {
	$at    = array( 'wpcpm_track' => $id );
	$pages = array( 'the list' => array(), 'new' => array( 'wpcpm_new' => 1 ), 'copy' => array( 'wpcpm_duplicate' => $id ), 'track' => $at );
	foreach ( array( 'details', 'preview', 'publish', 'history' ) as $page ) { $pages[ $page ] = $at + array( 'wpcpm_track_page' => $page ); }
	foreach ( WPCPM_Track_Definition::GROUPS as $group ) { $pages[ 'questions ' . $group ] = $at + array( 'wpcpm_track_page' => 'questions', 'wpcpm_group' => $group ); }
	foreach ( array_keys( WPCPM_Track_Store::get( $id )['questions'] ) as $column ) { $pages[ 'question ' . $column ] = $at + array( 'wpcpm_question' => (string) $column ); }
	return array_map( array( 'WPCPM_Tracks_View', 'url' ), $pages );
}
/** All a site stores, for the checks that nothing of it changed. */
function stored() { return serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'], $GLOBALS['opts'] ) ); }
/** A track as it is stored: its text letter for letter, its state, and the copy students have. */
function kept( $id ) { return array( $GLOBALS['pmeta'][ $id ][ WPCPM_Track_Store::META_DEFINITION ], WPCPM_Track_Store::state( $id ), WPCPM_Track_Store::published( $id ) ); }
/** Let Learn answer for the four original tracks and for `every_property()`. */
function learn_answers() {
	foreach ( array( '150h' => 'wordpress-credits', '50h' => '50-hours-wordpress-credits', 'dev' => 'wordpress-credits-developer-track', 'design' => 'wordpress-credits-designer-track' ) as $key => $slug ) {
		$track   = WPCPM_Track_Store::get( track( $key ) );
		$lessons = array();
		foreach ( $track['questions'] as $spec ) { if ( isset( $spec['learn_lesson_id'] ) ) { $lessons[ $spec['learn_lesson_id'] ] = array( $spec['learn_lesson_id'], 'Lesson ' . $spec['learn_lesson_id'] ); } }
		learn_has( $slug, $track['learn_course_id'], 'Course of ' . $track['label'], array( 'Onboarding' => array_values( $lessons ) ) );
	}
	learn_has( 'example-course', 900, 'Example course', array( 'Onboarding' => array( array( 901, 'First steps' ), array( 902, 'Heading 4' ), array( 903, 'Never asked about' ) ), 'Project' => array( array( 904, 'Your project' ) ) ) );
}
/** The track of a key. */
function track( $key ) {
	foreach ( WPCPM_Track_Store::all_ids() as $id ) { if ( $key === WPCPM_Track_Store::get( $id )['key'] ) { return (int) $id; } }
	return 0;
}
/** A tree a browser would make of some markup: tag, attributes, children. */
function tree( $html ) {
	$document = new DOMDocument();
	libxml_use_internal_errors( true );
	$document->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
	$walk = static function ( $node ) use ( &$walk ) {
		$attrs = array();
		foreach ( $node->attributes as $name => $attr ) { $attrs[ $name ] = $attr->value; }
		$kids = array();
		foreach ( $node->childNodes as $child ) { if ( XML_ELEMENT_NODE === $child->nodeType ) { $kids[] = $walk( $child ); } }
		return array( 'tag' => $node->nodeName, 'attrs' => $attrs, 'text' => trim( $node->textContent ), 'children' => $kids );
	};
	return $walk( $document->getElementsByTagName( 'body' )->item( 0 ) );
}
/** The nodes of a tree that carry a class. */
function classed( array $node, $class ) {
	$found = in_array( $class, explode( ' ', $node['attrs']['class'] ?? '' ), true ) ? array( $node ) : array();
	foreach ( $node['children'] as $child ) { $found = array_merge( $found, classed( $child, $class ) ); }
	return $found;
}
/**
 * The Report form of the Student Report Card, for a student who has answered nothing, as the student's own page draws it:
 * the page's one call, on the page's own surface, with the questions the live site has for a track, or the ones given.
 */
function students_page( $key, ?array $fields = null ) {
	$was = $GLOBALS['settings'];
	$GLOBALS['settings']['people_on_site']          = false;
	$GLOBALS['filters']['wpcpm_report_form_fields'] = array( static function () use ( $key, $fields ) { return null === $fields ? WPCPM_Tracks::filter_fields( array(), $key ) : $fields; } );
	set_transient( WPCPM_Student_Report_Form::CACHE_PREFIX . md5( WPCPM_Mentor_Calls::RECORD ), array( 'Hours' => '' ) );
	$reader         = $GLOBALS['uid'];
	$GLOBALS['uid'] = 9;
	WPCPM_UI::enter( 'report-cards' );
	ob_start();
	WPCPM_Student_Report_Form::render( $GLOBALS['users'][9], array( 'program' => 'Example', 'record_id' => WPCPM_Mentor_Calls::RECORD ), '', true );
	$html = (string) ob_get_clean();
	WPCPM_UI::leave();
	$GLOBALS['uid']      = $reader;
	$GLOBALS['settings'] = $was;
	unset( $GLOBALS['filters'] );
	delete_transient( WPCPM_Student_Report_Form::CACHE_PREFIX . md5( WPCPM_Mentor_Calls::RECORD ) );
	return $html;
}
/** A live track with one question of each kind a question can have, and no more. */
function every_kind() {
	$more      = array( 'number' => array( 'step' => 1, 'min' => 0, 'max' => 10 ), 'select' => array( 'options' => array( 'One', 'Two' ) ) );
	$questions = array( 'Hours' => array( 'type' => 'number', 'label' => 'Example hours', 'group' => 'hours', 'step' => 1, 'min' => 0, 'max' => 300 ) );
	foreach ( WPCPM_Track_Definition::TYPES as $n => $type ) {
		$column               = 'team' === $type ? 'Main Contribution Team' : 'Example ' . $type;
		$questions[ $column ] = array( 'type' => $type, 'label' => 'Your example ' . $type, 'group' => WPCPM_Track_Definition::GROUPS[ 1 + $n % 3 ] ) + ( $more[ $type ] ?? array() );
	}
	$id      = a_draft( 'Example of each kind', 'Example Kinds Track', 'exkinds', array( 'hue' => 'blue', 'questions' => $questions ) );
	$refused = WPCPM_Track_Store::check( $id, WPCPM_Track_Store::get( $id ) );
	if ( $refused ) { exit( 'the track with a question of each kind is refused: ' . print_r( $refused, true ) ); }
	WPCPM_Track_Store::publish( $id );
	return $id;
}
/** The links of some markup: each one's words => its address, letter for letter. */
function links_in( $html ) {
	preg_match_all( '#<a\b[^>]*href="([^"]*)"[^>]*>(.*?)</a>#s', (string) $html, $found, PREG_SET_ORDER );
	$links = array();
	foreach ( $found as $link ) { $links[ plain( $link[2] ) ] = html_entity_decode( $link[1], ENT_QUOTES ); }
	return $links;
}
