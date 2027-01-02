<?php
/**
 * The invented world the suites of a school's partnership share: a few schools, a lead, their agreement and accounts, and
 * WordPress stood in for as far as those suites ask of it. `fresh()` puts it back.
 *
 * @package WPCreditsProgramManager
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__, 2 ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['posts']   = array();
$GLOBALS['pmeta']   = array();
$GLOBALS['opts']    = array();
$GLOBALS['umeta']   = array();
$GLOBALS['next']    = 100;
$GLOBALS['mails']   = array();
$GLOBALS['held']    = array();
$GLOBALS['users']   = array();
$GLOBALS['manage']  = array( 7, 11, 12 );
$GLOBALS['uid']     = 0;
$GLOBALS['members'] = array();
$GLOBALS['detach']  = array();
$GLOBALS['remote']  = array();

class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_Post {
	public $ID;
	public $post_type;
	public $post_status;
	public $post_author;
	public $post_content  = '';
	public $post_title    = '';
	public $post_modified_gmt = '';
	public $post_date_gmt = '';
	public $post_date     = '';
	public $post_name     = '';
	public function __construct( array $a ) { foreach ( $a as $k => $v ) { $this->$k = $v; } }
}
class WP_User {
	public $ID;
	public $display_name;
	public $user_email;
	public $user_login;
	public $roles = array();
	public function __construct( $id = 0, $name = '', $email = '' ) {
		$this->ID           = (int) $id;
		$this->display_name = $name;
		$this->user_email   = $email;
		$this->user_login   = strtolower( str_replace( ' ', '', $name ) );
	}
	public function exists() { return $this->ID > 0; }
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $one, $many, $n, $d = null ) { return 1 === (int) $n ? $one : $many; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url_raw( $s ) { return (string) $s; }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function selected( $a, $b = true, $echo = true ) { $out = (string) $a === (string) $b ? ' selected="selected"' : ''; if ( $echo ) { echo $out; } return $out; }
function wp_kses( $s, $allowed ) { return (string) $s; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
// As core's, percent-encoded characters taken out too.
function sanitize_text_field( $s ) { return trim( preg_replace( array( '/%[a-f0-9]{2}/i', '/[\r\n\t ]+/' ), array( '', ' ' ), strip_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_html_class( $c, $f = '' ) { $c = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); return '' === $c ? (string) $f : $c; }
function wp_check_invalid_utf8( $s ) { return mb_check_encoding( (string) $s, 'UTF-8' ) ? (string) $s : ''; }
function absint( $n ) { return abs( (int) $n ); }
function is_email( $e ) { return false !== filter_var( (string) $e, FILTER_VALIDATE_EMAIL ) ? $e : false; }
function number_format_i18n( $n, $d = 0 ) { return (string) $n; }
function wp_date( $f, $t = null ) { return gmdate( $f, null === $t ? time() : (int) $t ); }
function date_i18n( $f, $t = null ) { return gmdate( $f, null === $t ? time() : (int) $t ); }
function current_time( $type, $gmt = false ) { return gmdate( 'Y-m-d H:i:s' ); }
function get_date_from_gmt( $date, $format = 'Y-m-d H:i:s' ) { return $date; }
function get_post_time( $format, $gmt, $post, $translate = false ) { return 1763546400 + (int) $post->ID; }
function get_post_modified_time( $format, $gmt, $post, $translate = false ) { return strtotime( (string) ( $post->post_modified_gmt ?? '' ) . ' UTC' ); }
function update_meta_cache( $type, $ids ) {}
// Each hook's callbacks, noted (the outside review, O10: `wp_untrash_post()` below runs `untrashed_post`'s).
function add_action( $hook, $cb = null, $p = 10, $n = 1 ) { $GLOBALS['actions'][ $hook ][] = $cb; }
function add_filter() {}
function register_post_type( $type, $args = array() ) {}
// What another request finished just before this read: a check plants it by the option's name, for one read.
function get_option( $k, $d = false ) {
	if ( isset( $GLOBALS['on_read'][ $k ] ) && is_callable( $GLOBALS['on_read'][ $k ] ) ) { $planted = $GLOBALS['on_read'][ $k ]; unset( $GLOBALS['on_read'][ $k ] ); $planted(); }
	return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d;
}
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function add_option( $k, $v = '', $dep = '', $a = null ) { if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; } $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { $had = array_key_exists( $k, $GLOBALS['opts'] ); unset( $GLOBALS['opts'][ $k ] ); return $had; }
function wp_cache_delete( $k, $g = '' ) { $GLOBALS['cache_dropped'][] = array( $k, $g ); if ( 'post_meta' === $g ) { unset( $GLOBALS['mcache'][ (int) $k ] ); } if ( 'posts' === $g ) { unset( $GLOBALS['pcache'][ (int) $k ] ); } return true; }
function wp_cache_get( $k, $g = '' ) { return false; }
function wp_prime_option_caches( $names ) { $GLOBALS['primed'][] = $names; }
function wp_cache_set( $k, $v, $g = '' ) { return true; }
function wp_next_scheduled( $hook, $args = array() ) { return false; }
function wp_schedule_single_event( $ts, $hook, $args = array() ) { return true; }
function wp_slash( $v ) { if ( is_array( $v ) ) { return array_map( 'wp_slash', $v ); } return is_string( $v ) ? addslashes( $v ) : $v; }
function wp_generate_password( $length = 12, $special = true ) { return substr( str_repeat( bin2hex( random_bytes( 16 ) ), 4 ), 0, $length ); }
function wp_list_pluck( $list, $field ) { return array_map( static function ( $one ) use ( $field ) { return is_object( $one ) ? $one->$field : $one[ $field ]; }, $list ); }
// An account's meta, as core keeps it: unslashed on the way in, and a delete that finds nothing is false.
function get_user_meta( $id, $key, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $key ] ?? ''; }
function update_user_meta( $id, $key, $value ) { $GLOBALS['umeta'][ (int) $id ][ $key ] = wp_unslash( $value ); return true; }
function delete_user_meta( $id, $key ) { $had = isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ); unset( $GLOBALS['umeta'][ (int) $id ][ $key ] ); return $had; }
function wp_parse_str( $query, &$out ) { parse_str( (string) $query, $out ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function stripslashes_deep( $v ) { return is_array( $v ) ? array_map( 'stripslashes_deep', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function get_userdata( $id ) { return $GLOBALS['users'][ (int) $id ] ?? false; }
function get_user_by( $field, $value ) { return 'id' === $field ? get_userdata( (int) $value ) : false; }
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function wp_get_current_user() { return $GLOBALS['users'][ (int) $GLOBALS['uid'] ] ?? new WP_User( 0 ); }
require_once __DIR__ . '/caps.php';
require_once __DIR__ . '/plain-address.php';
require_once __DIR__ . '/specialchars.php';
function wp_insert_post( $a, $wp_error = false ) {
	$id            = $GLOBALS['next']++;
	$a             = stripslashes_deep( $a );
	$a['ID']       = $id;
	$a['post_date_gmt'] = isset( $a['post_date_gmt'] ) ? $a['post_date_gmt'] : gmdate( 'Y-m-d H:i:s' );
	$GLOBALS['posts'][ $id ] = new WP_Post( $a );
	return $id;
}
// This request's cache of posts and their meta, as WordPress keeps one, while `$GLOBALS['post_cache']` is on (the outside
// review, O3): a post or a meta row read once is read from the cache after that, until `wp_cache_delete()` drops it, and
// this request's own writes land in it. Another request's write is a write to `$GLOBALS['posts']` or `$GLOBALS['pmeta']`
// alone, which the cache never sees. Off, as every check before O3 runs, both read the table.
function get_post( $id ) {
	$id = (int) $id;
	if ( ! empty( $GLOBALS['post_cache'] ) ) {
		if ( ! array_key_exists( $id, $GLOBALS['pcache'] ?? array() ) ) { $GLOBALS['pcache'][ $id ] = isset( $GLOBALS['posts'][ $id ] ) ? clone $GLOBALS['posts'][ $id ] : null; }
		return $GLOBALS['pcache'][ $id ];
	}
	return $GLOBALS['posts'][ $id ] ?? null;
}
// The commit of a note or a lead (Task 18 fix round 1): the one update that moves it from its unfinished draft.
function wp_update_post( $a, $wp_error = false ) { $id = (int) $a['ID']; if ( ! isset( $GLOBALS['posts'][ $id ] ) ) { return 0; } foreach ( stripslashes_deep( $a ) as $k => $v ) { $GLOBALS['posts'][ $id ]->$k = $v; } unset( $GLOBALS['pcache'][ $id ] ); return $id; }
function get_post_meta( $id, $key = '', $single = false ) {
	if ( ! empty( $GLOBALS['post_cache'] ) ) {
		if ( ! isset( $GLOBALS['mcache'][ (int) $id ] ) ) { $GLOBALS['mcache'][ (int) $id ] = $GLOBALS['pmeta'][ (int) $id ] ?? array(); }
		return $GLOBALS['mcache'][ (int) $id ][ $key ] ?? '';
	}
	return $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? '';
}
// A check that makes one meta key's write fail names it in `meta_fails` (the record's answers, for L1).
// One that must see a write before it lands, or cut the request there, is `on_meta`.
function update_post_meta( $id, $key, $value ) { if ( isset( $GLOBALS['on_meta'] ) ) { ( $GLOBALS['on_meta'] )( (int) $id, $key, $value ); } if ( ( $GLOBALS['meta_fails'] ?? '' ) === $key ) { return false; } $GLOBALS['pmeta'][ (int) $id ][ $key ] = stripslashes_deep( $value ); if ( isset( $GLOBALS['mcache'][ (int) $id ] ) ) { $GLOBALS['mcache'][ (int) $id ][ $key ] = stripslashes_deep( $value ); } return true; }
function wp_sprintf_l( $pattern, $args ) { $args = array_values( (array) $args ); if ( count( $args ) < 2 ) { return implode( '', $args ); } $last = array_pop( $args ); return implode( ', ', $args ) . ( count( $args ) > 1 ? ', and ' : ' and ' ) . $last; }
function add_post_meta( $id, $key, $value, $unique = false ) { $GLOBALS['pmeta'][ (int) $id ][ $key ][] = stripslashes_deep( $value ); return true; }
function delete_post_meta( $id, $key ) { unset( $GLOBALS['pmeta'][ (int) $id ][ $key ], $GLOBALS['mcache'][ (int) $id ][ $key ] ); return true; }
// `wp_untrash_post()` as core runs it since 5.6 (the outside review, O10): the status the filter answers (the leads'
// `untrash_status()`) from the one kept, else a draft; the kept status removed; then the `untrashed_post` callbacks.
function wp_untrash_post( $id ) {
	$p = $GLOBALS['posts'][ (int) $id ] ?? null;
	if ( ! $p || 'trash' !== $p->post_status ) { return false; }
	$previous       = (string) ( $GLOBALS['pmeta'][ (int) $id ]['_wp_trash_meta_status'] ?? '' );
	$p->post_status = WPCPM_Institution_Leads::untrash_status( 'draft', (int) $id, $previous );
	unset( $GLOBALS['pmeta'][ (int) $id ]['_wp_trash_meta_status'] );
	foreach ( $GLOBALS['actions']['untrashed_post'] ?? array() as $cb ) { call_user_func( $cb, (int) $id, $previous ); }
	return $p;
}
// WordPress's Trash, as core keeps it: the status the post had, then `trash` (the owner's wave, X4).
function wp_trash_post( $id ) { $p = $GLOBALS['posts'][ (int) $id ] ?? null; if ( ! empty( $GLOBALS['trash_fails'] ) || ! $p || 'trash' === $p->post_status ) { return false; } $GLOBALS['pmeta'][ (int) $id ]['_wp_trash_meta_status'] = $p->post_status; $p->post_status = 'trash'; unset( $GLOBALS['pcache'][ (int) $id ], $GLOBALS['mcache'][ (int) $id ] ); return $p; }
function wp_delete_post( $id, $force = false ) { $p = $GLOBALS['posts'][ (int) $id ] ?? false; unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ], $GLOBALS['pcache'][ (int) $id ], $GLOBALS['mcache'][ (int) $id ] ); return $p; }
// The leads suite's: the type, the statuses, one meta key and value, a meta query of key and value or EXISTS clauses,
// newest first by date, then by ID, a date query on `post_date_gmt` (after or before, inclusive), offset, numberposts and
// `ids`.
function get_posts( $args = array() ) {
	$ids = array_keys( $GLOBALS['posts'] );
	sort( $ids );
	if ( isset( $args['orderby']['date'] ) ) { $ids = array_reverse( $ids ); }
	$out  = array();
	$skip = (int) ( $args['offset'] ?? 0 );
	foreach ( $ids as $id ) {
		$post = $GLOBALS['posts'][ $id ];
		foreach ( $args['date_query'] ?? array() as $clause ) {
			// WordPress reads a moment given in words in the site's time zone, and one given in parts as it stands.
			foreach ( array( 'after', 'before' ) as $side ) {
				if ( isset( $clause[ $side ] ) && is_array( $clause[ $side ] ) ) { $clause[ $side ] = vsprintf( '%04d-%02d-%02d %02d:%02d:%02d', array_values( $clause[ $side ] ) ); } elseif ( isset( $clause[ $side ] ) ) { $GLOBALS['dates_in_words'] = true; }
			}
			if ( isset( $clause['after'] ) && strcmp( $post->post_date_gmt, $clause['after'] ) < 0 ) { continue 2; }
			if ( isset( $clause['before'] ) && strcmp( $post->post_date_gmt, $clause['before'] ) >= 0 ) { continue 2; }
		}
		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) { continue; }
		if ( isset( $args['post_status'] ) ) {
			if ( 'any' === $args['post_status'] ) {
				if ( in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) { continue; }
			} elseif ( ! in_array( $post->post_status, (array) $args['post_status'], true ) ) { continue; }
		}
		if ( isset( $args['meta_key'] ) ) {
			$have = get_post_meta( $id, $args['meta_key'], true );
			if ( '' === $have || (string) $have !== (string) ( $args['meta_value'] ?? '' ) ) { continue; }
		}
		$ok = true;
		foreach ( $args['meta_query'] ?? array() as $clause ) {
			if ( ! is_array( $clause ) || ! isset( $clause['key'] ) ) { continue; }
			$have = isset( $GLOBALS['pmeta'][ $id ][ $clause['key'] ] );
			if ( isset( $clause['compare'] ) && 'EXISTS' === $clause['compare'] ) { $ok = $ok && $have; continue; }
			$ok = $ok && $have && 0 === strcasecmp( (string) $GLOBALS['pmeta'][ $id ][ $clause['key'] ], (string) $clause['value'] );
		}
		if ( ! $ok ) { continue; }
		if ( $skip > 0 ) { --$skip; continue; }
		$out[] = ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) ? $id : $post;
		if ( isset( $args['numberposts'] ) && (int) $args['numberposts'] > 0 && count( $out ) >= (int) $args['numberposts'] ) { break; }
	}
	return $out;
}
function wp_remote_request( $url, $args = array() ) { $GLOBALS['remote'][] = $url; return new WP_Error( 'blocked', 'No request leaves a suite.' ); }
function wp_remote_get( $url, $args = array() ) { return wp_remote_request( $url, $args ); }
function wp_remote_post( $url, $args = array() ) { return wp_remote_request( $url, $args ); }
function check_admin_referer( $action = -1, $name = '_wpnonce' ) {
	$GLOBALS['nonces'][] = array( $action, $name );
	if ( ( $_POST[ $name ] ?? '' ) !== 'nonce-' . $action ) { throw new Exception( 'nonce:' . $action ); }
	return true;
}
function wp_create_nonce( $a = -1 ) { return 'nonce-' . $a; }
function wp_referer_field( $display = true ) { $f = '<input type="hidden" name="_wp_http_referer" value="/institution-dashboard/">'; if ( $display ) { echo $f; } return $f; }
function wp_get_referer() { return false; }
function is_admin() { return false; }
function wp_script_is( $h, $l = 'enqueued' ) { return false; }
function wp_style_is( $h, $l = 'enqueued' ) { return true; }
function wp_register_script( $h, $src = '', $deps = array(), $ver = false, $footer = false ) {}
function wp_enqueue_script( $h = '' ) {}
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function home_url( $p = '/' ) { return 'https://example.test' . $p; }
require_once __DIR__ . '/add-query-arg.php';
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_safe_redirect( $to ) { throw new Exception( 'redirect:' . $to ); }
function wp_die( $m = '', $c = 0 ) { throw new Exception( 'wp_die:' . $m ); }

/** The flash as the real one reads and writes it, without its memory of what a request took: many requests are played here. */
class WPCPM_Flash {
	const META = 'wpcpm_flash';
	private static function pending( $uid ) { return is_array( $GLOBALS['umeta'][ $uid ][ self::META ] ?? null ) ? $GLOBALS['umeta'][ $uid ][ self::META ] : array(); }
	public static function set( $channel, $value, $uid = 0 ) {
		$uid = $uid ? (int) $uid : get_current_user_id();
		if ( ! $uid ) { return; }
		$p                                    = self::pending( $uid );
		$p[ (string) $channel ]               = $value;
		$GLOBALS['umeta'][ $uid ][ self::META ] = $p;
	}
	// A form kept for its next drawing, as long as nobody lets it go: how long it waits is bin/test-flash.php's.
	public static function keep( $form, array $values, array $problems = array(), $lifetime = 0 ) { self::set( 'kept:' . $form, array( 'values' => $values, 'problems' => $problems ) ); }
	public static function peek_kept( $form ) { return ( self::pending( get_current_user_id() )[ 'kept:' . $form ] ?? array( 'values' => array(), 'problems' => array() ) ) + array( 'lasting' => true ); }
	public static function forget( $form ) { self::take( 'kept:' . $form ); }
	// Read and left, as the real one's: the Partnership card asks whose outcome waits before it takes it (1.123.145).
	public static function peek( $channel, $uid = 0 ) { return self::pending( $uid ? (int) $uid : get_current_user_id() )[ (string) $channel ] ?? ''; }
	public static function take( $channel, $uid = 0 ) {
		$uid = $uid ? (int) $uid : get_current_user_id();
		$p   = self::pending( $uid );
		if ( ! array_key_exists( (string) $channel, $p ) ) { return ''; }
		$v = $p[ (string) $channel ];
		unset( $p[ (string) $channel ] );
		$GLOBALS['umeta'][ $uid ][ self::META ] = $p;
		return $v;
	}
	public static function sweep( callable $stale, $uid = 0 ) {}
}
/** The kept answers that count institutions (`WPCPM_Institution_Groups::drop_kept_figures()`): each class at its one constant, and the table. */
class WPCPM_Program_Stats { const TRANSIENT = 'wpcpm_program_stats_2'; }
class WPCPM_Program_Figures_Feed { const TRANSIENT = 'wpcpm_program_figures_feed_3'; }
class WPCPM_Partner_Places_Feed { const TRANSIENT = 'wpcpm_partner_places_feed'; }
class WPCPM_Mentor_Impact { const TRANSIENT = 'wpcpm_mentor_impact'; }
$GLOBALS['transients'] = array();
function get_transient( $k ) { return array_key_exists( $k, $GLOBALS['transients'] ) ? $GLOBALS['transients'][ $k ] : false; }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function remove_accents( $s ) { return strtr( (string) $s, array( 'ó' => 'o', 'é' => 'e' ) ); }
class WPCPM_Mentors_Sync {
	public static function is_record_id( $v ) { return is_scalar( $v ) && 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $v ) ); }
	public static function typed_username( $v ) { return strtolower( ltrim( trim( (string) $v ), '@' ) ); }
	public static function wporg_username( $v ) { return strtolower( basename( rtrim( (string) $v, '/' ) ) ); }
	public static function send_invite( $id ) { $GLOBALS['mentors_invited'][] = (int) $id; return $GLOBALS['send_answer'] ?? true; }
}
class WPCPM_Test_Institutions {
	const MARK_DASHBOARD = 'wpcpm-badge wpcpm-badge--test';
	// None, but for a check that names some in `$GLOBALS['tests']`: a record ID => its name.
	public static function is_test( $r ) { return in_array( (string) $r, $GLOBALS['tests'] ?? array(), true ) || isset( $GLOBALS['tests'][ (string) $r ] ); }
	public static function test_ids() { return array_keys( $GLOBALS['tests'] ?? array() ); }
	public static function label( $n, $f ) { return $f; }
	public static function labeled( $n ) { return $n . ' (Test)'; }
	public static function mark( $r, $classes = '' ) { return self::is_test( $r ) ? ' <span class="' . $classes . '">Test</span>' : ''; }
}
class WPCPM_Roster_Index {
	public static function prime( array $record_ids ): void {}
	// None, but for a check that says how many: `$GLOBALS['students_now']`, a record ID => its students now.
	public static function current_counts( array $ids ) { return array_intersect_key( ( $GLOBALS['students_now'] ?? array() ) + array_fill_keys( $ids, 0 ), array_flip( $ids ) ); }
	public static function current_count( $id ) { return (int) ( $GLOBALS['students_now'][ (string) $id ] ?? 0 ); }
	public static function rows( $id ) { return $GLOBALS['roster'][ (string) $id ] ?? array(); }
}
class WPCPM_Institution_Areas {
	const ANCHOR = 'wpcpm-areas';
	public static function administrator_for( $country ) { return 0; }
}
class WPCPM_Settings {
	public static $values = array();
	public static function get() { return self::$values; }
	public static function get_value( $key, $default = null ) {
		return array_key_exists( $key, self::$values ) ? self::$values[ $key ] : $default;
	}
}
const PL = 'recCTY0000000PL01';
const JP = 'recCTY0000000JP01';
const RO = 'recCTY0000000RO01';
class WPCPM_Countries {
	private static function every() { return array( JP => '日本', PL => 'Polska', RO => 'România' ); }
	/** `$GLOBALS['off_the_forms']`: countries taken off, which only the record that holds one is still offered. */
	public static function options( $held = '' ) { return array_diff_key( self::every(), array_diff_key( array_flip( $GLOBALS['off_the_forms'] ?? array() ), array( $held => 1 ) ) ); }
	public static function name_of( $id ) { return self::every()[ (string) $id ] ?? ''; }
}
/** The maker of a school's ID, told what to answer; its own suite is bin/test-people-keys.php. */
class WPCPM_People_Keys {
	// The invented students' keys are words: none has a history here.
	public static function is_enrollment_key( $value ) { return is_string( $value ) && 1 === preg_match( '/^(rec|enr)[A-Za-z0-9]{14}\z/', $value ); }

	public static function mint_institution() { $GLOBALS['created'][] = 'made'; return (string) ( $GLOBALS['answer'] ?? 'recNEW00000000001' ); }
}
/** The lock, by name: one a check holds (`held`) is refused; every one taken is noted. */
class WPCPM_Lock {
	public static function take( $name, $ttl ) {
		$GLOBALS['taken'][] = $name;
		if ( ! empty( $GLOBALS['held'][ $name ] ) || ! empty( $GLOBALS['holding'][ $name ] ) ) { return ''; }
		$GLOBALS['holding'][ $name ] = true;
		// What another request finished just before this one got the lock: a check plants it by the lock's name.
		if ( isset( $GLOBALS['on_take'][ $name ] ) && is_callable( $GLOBALS['on_take'][ $name ] ) ) { $planted = $GLOBALS['on_take'][ $name ]; unset( $GLOBALS['on_take'][ $name ] ); $planted(); }
		return 'token';
	}
	public static function release( $name, $token ) { unset( $GLOBALS['holding'][ $name ] ); $GLOBALS['released'][] = $name; return true; }
	public static function until( $name ) { return 0; }
}
class WPCPM_Mail {
	const INVITE_GAP = 900;
	public static function site_name() { return 'Education Directory'; }
	public static function send( $user_id, $id, $build ) {
		// The moment a check plants inside the save's locks: the assignee's email is sent under them.
		if ( isset( $GLOBALS['during_mail'] ) && is_callable( $GLOBALS['during_mail'] ) ) { call_user_func( $GLOBALS['during_mail'] ); }
		$GLOBALS['mails'][] = array( (int) $user_id, $id, $build() );
		return true;
	}
	// The invitations, as far as the Accounts view asks of them (1.123.139): the stamps, the hold, the outcomes and the run.
	const STAMPS         = array( 'wpcpm_institution' => 'wpcpm_inst_invited', 'wpcpm_mentor' => 'wpcpm_mentor_invited', 'wpcpm_student' => 'wpcpm_student_invited' );
	public static function everyone( $role ) { return get_users( array( 'role' => $role, 'fields' => 'ID' ) ); }
	const ACTION_STOP    = 'wpcpm_stop_invites';
	const ACTION_DISMISS = 'wpcpm_dismiss_invite_run';
	const FLASH_FIELD    = 'wpcpm_flash';
	public static function is_held( $user_id ) { return in_array( (int) $user_id, $GLOBALS['invite_held'] ?? array(), true ); }
	public static function invite_outcome( $result ) { return is_wp_error( $result ) ? $result->get_error_code() : 'invited'; }
	public static function invited_sentence( $name = '' ) { return 'Invitation email sent to ' . $name . '.'; }
	public static function invite_failed_message() { return 'The invitation could not be sent.'; }
	public static function invite_notices() { return array( 'invited' => array( 'success', self::invited_sentence() ), 'invite-too-soon' => array( 'warning', 'Nothing was sent: this person was sent an invitation a moment ago.' ), 'invite-mail-refused' => array( 'error', 'The mail host refused it.' ) ); }
	public static function run() { return $GLOBALS['invite_run'] ?? array(); }
	public static function queue() { return $GLOBALS['invite_queue'] ?? array(); }
	public static function send_invite_now( $user ) { $GLOBALS['sent'][] = (int) $user->ID; return $GLOBALS['send_answer'] ?? true; }
	public static function invite_progress() { return ( $GLOBALS['invite_progress'] ?? array() ) + array( 'running' => false, 'sent' => 0, 'total' => 0, 'waiting' => 0, 'count' => '', 'detail' => '' ); }
}
class WPCPM_Mail_Templates {
	public static function mail( $id, array $args ) { return $args; }
}
class WPCPM_Manager_Booking {
	public static function url_for( $id ) { return ''; }
}
class WPCPM_Settings_Choices {
	public static function manager_accounts() { $o = array(); foreach ( $GLOBALS['manage'] as $id ) { $o[ $id ] = $GLOBALS['users'][ $id ]->display_name; } asort( $o ); return $o; }
}
/** The members of each school (`$GLOBALS['members']`, user ID => record ID), and every detach. */
class WPCPM_Institution_Members {
	const LEVEL_TUTOR = 'tutor';
	const META_RECORD_ID     = 'wpcpm_institution_record_id';
	const META_RECORD_ID_WAS = 'wpcpm_institution_record_id_was';
	const META_ACTIVE        = 'wpcpm_institution_active';
	const META_MEMBERSHIP    = 'wpcpm_institution_membership';
	public static function memberships_of( $user = null ) { $id = is_object( $user ) ? (int) $user->ID : (int) $user; return isset( $GLOBALS['members'][ $id ] ) ? array( $GLOBALS['members'][ $id ] ) : array(); }
	public static function institution_of( $user = null ) { $m = self::memberships_of( $user ); return $m ? $m[0] : ''; }
	public static function level_of( $user = null ) { return $GLOBALS['levels'][ is_object( $user ) ? (int) $user->ID : (int) $user ] ?? 'representative'; }
	public static function members_of( $record ) { $out = array(); foreach ( $GLOBALS['members'] as $id => $r ) { if ( $r === $record ) { $out[] = new WP_User( $id ); } } return $out; }
	const REASON_REVOKED = 'revoked';
	// As the real detach, the history row that keeps why the membership ended (T4 reads it).
	public static function detach( $user_id, $reason, $actor ) { $GLOBALS['detach'][] = array( (int) $user_id, $reason, (int) $actor ); if ( isset( $GLOBALS['members'][ (int) $user_id ] ) ) { $record = $GLOBALS['members'][ (int) $user_id ]; $GLOBALS['former'][ $record ][ (int) $user_id ] = true; WPCPM_Institution_Audit::record( array( 'kind' => WPCPM_Institution_Audit::KIND_MEMBER_REMOVED, 'institution' => $record, 'subject' => (string) (int) $user_id, 'actor' => (int) $actor, 'ground' => WPCPM_Institution_Audit::GROUND_MANAGER, 'evidence' => WPCPM_Institution_Audit::EVIDENCE_INDEX, 'message' => 'Removed.', 'data' => array( 'user' => (int) $user_id, 'reason' => (string) $reason ) ) ); } unset( $GLOBALS['members'][ (int) $user_id ] ); return true; }
	public static function former_members_of( $record ) { $out = array(); foreach ( array_keys( $GLOBALS['former'][ $record ] ?? array() ) as $id ) { if ( ( $GLOBALS['members'][ $id ] ?? '' ) !== $record ) { $out[] = new WP_User( $id ); } } return $out; }
}
require_once __DIR__ . '/institution-card-url.php';
class WPCPM_Institutions_Dashboard {
	const PAGE_PARTNERSHIP = 'partnership';
	const PAGE_NOTES       = 'notes';
	const PAGE_APPLICATION = 'application';
	const PAGE_HISTORY     = 'history';
	public static $page = 'https://example.test/institution-dashboard/';
	public static function page_url() { return self::$page; }
	public static function card_url( string $card, string $record = '', string $item = '', array $args = array() ): string { return wpcpm_test_institution_card_url( self::$page, $card, $record, $item, $args ); }
}
class WPCPM_Administrators_Dashboard {
	const VIEW_ARG        = 'wpcpm_view';
	const ARG_INSTITUTION = 'wpcpm_institution';
	public static function view_url( $view = 'overview' ) { return wpcpm_test_view_address( 'https://example.test/administrator-dashboard/?wpcpm_view=' . $view, (string) $view ); }
	public static function is_view( $view ) { return in_array( $view, $GLOBALS['views'] ?? array(), true ); }
	public static function show_arg( $view ) { return array( 'institution-reports' => 'wpcpm_reports_show', 'institution-accounts' => 'wpcpm_accounts_show' )[ $view ] ?? ''; }
	public static function card_url( $card, $item = '' ) { return 'https://example.test/administrator-dashboard/#' . ( '' !== $item ? $item : 'wpcpm-' . $card ); }
	public static function page_url() { return 'https://example.test/administrator-dashboard/'; }
}
class WPCPM_Institution_Request {
	const LOCK_TTL    = 300;
	const LOCK_PREFIX = 'wpcpm_req_lock_';
	public static function school_lock_name( $institution ) { return 'wpcpm_req_lock_details_' . trim( (string) $institution ); }
}
class WPCPM_Institution_Details_Card {
	public static function hidden_html( array $fields ) {
		$out = '';
		foreach ( $fields as $name => $value ) { $out .= sprintf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( (string) $name ), esc_attr( (string) $value ) ); }
		return $out;
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-typed-text.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-agreement.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-record.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-assignment.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-groups.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-policy.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-talk-notes.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-talks.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-leads.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php';
// The website fields' check, which a school's help desk link takes (round 2, Part IV).
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-field-value.php';
// The Partnership card's How to do this (1.123.104, G5): no guide page unless a check sets one.
require_once __DIR__ . '/guide-jobs.php';

$total = 0;
$fails = 0;
function ck( $label, $actual, $expected ) {
	global $total, $fails;
	++$total;
	if ( $actual === $expected ) { echo "  ok   {$label}\n"; return; }
	++$fails;
	echo "  FAIL {$label}\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}
function has( $haystack, $needle ) { return false !== strpos( (string) $haystack, $needle ); }
function plain( $html ) { return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( str_replace( array( '<wbr>', '<' ), array( '', ' <' ), (string) $html ) ), ENT_QUOTES ) ) ); }

if ( ! method_exists( 'WPCPM_Institution_Talks', 'render' ) || ! method_exists( 'WPCPM_Institution_Talks', 'save' ) ) {
	ck( 'the Partnership card is built', false, true );
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}

/* ---- the world ---------------------------------------------------------- */

const S    = 'recEXA00000000001'; // Waiting on Reply, two members.
const LONG = 'recEXA00000000002'; // A 60-character name with a 40-character word, Info Sent.
const DONE = 'recEXA00000000003'; // Confirmed.

$GLOBALS['long_name'] = 'Universitatea Câmpiei Rîușițeni ' . str_repeat( 'Ș', 40 ) . ' X';

foreach ( array( 7 => 'Ana Admin', 11 => 'Piotr Admin', 12 => 'Mei Admin', 13 => 'Administratorka ' . str_repeat( 'Ż', 40 ) . ' Długa', 30 => 'Not Staff', 40 => 'Member One', 41 => 'Member Two', 42 => 'Member Three', 43 => 'Member Four' ) as $id => $name ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, $name, strtolower( str_replace( ' ', '.', $name ) ) . '@example.test' );
}

/** An index row, shaped as the index keeps one. */
function row( $id, $name, $stage, array $more = array() ) {
	return array_merge( WPCPM_Institutions_Index::empty_row(), array( 'record_id' => $id, 'name' => $name, 'stage' => $stage ), $more );
}

/** Start every scenario clean. */
function fresh() {
	$GLOBALS['posts']        = array();
	$GLOBALS['pmeta']        = array();
	$GLOBALS['umeta']        = array();
	$GLOBALS['mails']        = array();
		$GLOBALS['held']         = array();
	$GLOBALS['taken']        = array();
	$GLOBALS['on_take']      = array();
	$GLOBALS['on_read']      = array();
	$GLOBALS['released']     = array();
	$GLOBALS['detach']       = array();
	$GLOBALS['former']       = array();
	$GLOBALS['nonces']       = array();
	$GLOBALS['created']      = array();
	$GLOBALS['during_mail']  = null;
	$GLOBALS['meta_fails']   = '';
	$GLOBALS['post_cache']   = false;
	$GLOBALS['pcache']       = array();
	$GLOBALS['mcache']       = array();
	$GLOBALS['manage']       = array( 7, 11, 12 );
	$GLOBALS['members']      = array( 40 => S, 41 => S );
	$GLOBALS['uid']          = 7;
	$GLOBALS['tests']        = array();
	$_POST                   = array();
	WPCPM_Settings::$values  = array(
		'institution_active_stages' => array( 'First Contact Made', 'Info Sent', 'Waiting on Reply', 'Under Review', 'Call Scheduled', 'Agreement Sent', 'Confirmed', 'Student' ),
		'institution_on_inactive'   => 'revoke',
	);
	$GLOBALS['opts'] = array(
		'date_format'                         => 'j F Y',
		'time_format'                         => 'H:i',
		WPCPM_Institutions_Index::OPT_NAME    => array(
			'v'    => WPCPM_Institutions_Index::VERSION,
			'read' => 1763546400,
			'rows' => array(
				S    => row( S, 'Wyższa Szkoła Górnołąćka', 'Confirmed', array( 'country' => PL, 'country_name' => 'Polska', 'contact_person' => 'Kontakt Jeden', 'contact_email' => 'kontakt@example.test', 'agreement' => array_merge( WPCPM_Institutions_Index::empty_row()['agreement'], array( 'status' => 'Accepted', 'kind' => 'Template', 'accepted_on' => '2026-10-01' ) ) ) ),
				LONG => row( LONG, $GLOBALS['long_name'], 'Info Sent', array( 'country' => RO, 'country_name' => 'România' ) ),
				DONE => row( DONE, 'جامعة الواحة الخضراء المتخيلة', 'Confirmed', array( 'country' => JP, 'country_name' => '日本' ) ),
			),
		),
	);
	WPCPM_Institutions_Index::forget_cached();
	// The school's agreement stands, accepted on the site and in its row: its gate is open.
	$agreement = wp_insert_post( array( 'post_type' => WPCPM_Institution_Agreement::POST_TYPE, 'post_status' => WPCPM_Institution_Agreement::POST_STATUS ) );
	update_post_meta( $agreement, WPCPM_Institution_Agreement::META_INSTITUTION, S );
	update_post_meta( $agreement, WPCPM_Institution_Agreement::META_STATE, WPCPM_Institution_Agreement::STATE_ACCEPTED );
	update_post_meta( $agreement, WPCPM_Institution_Agreement::META_KIND, 'template' );
	update_post_meta( $agreement, WPCPM_Institution_Agreement::META_DECIDED_AT, '2026-10-01' );
	WPCPM_Institution_Record::set( S, array( WPCPM_Institution_Agreement::RECORD_DOCUMENT => 'https://drive.google.com/file/d/TALKSDOC001/view', 'next_step' => 'Send the brochure', 'follow_up' => '2026-11-01', 'estimated_students' => '40', 'assigned' => 11 ) );
	WPCPM_Institution_Agreement::rebuild( S, WPCPM_Institutions_Index::rebuild_block( WPCPM_Institutions_Index::row( S ), WPCPM_Institution_Agreement::record_document( S ) ) );
		$GLOBALS['taken'] = array();
}

/** The card, drawn for one reader, on the parts. */
function draw( $uid, $key = S ) {
	$GLOBALS['uid'] = (int) $uid;
	WPCPM_UI::enter( 'institution' );
	ob_start();
	WPCPM_Institution_Talks::render( $key, array( 'can_manage' => in_array( (int) $uid, $GLOBALS['manage'], true ) ) );
	$html = (string) ob_get_clean();
	WPCPM_UI::leave();
	return $html;
}

/** What the drawn form posts, every field as drawn, with edits over it. */
function as_drawn( $html ) {
	$out = array();
	if ( preg_match( '#<form[^>]*>(.*?)</form>#s', $html, $form ) ) {
		preg_match_all( '#<input type="hidden" name="([^"]+)" value="([^"]*)"#', $form[1], $hidden, PREG_SET_ORDER );
		foreach ( $hidden as $h ) { $out[ $h[1] ] = html_entity_decode( $h[2], ENT_QUOTES ); }
		preg_match_all( '#<input type="(?:text|email|date|number)"[^>]*name="([^"]+)"[^>]*value="([^"]*)"#', $form[1], $boxes, PREG_SET_ORDER );
		foreach ( $boxes as $b ) { $out[ $b[1] ] = html_entity_decode( $b[2], ENT_QUOTES ); }
		preg_match_all( '#<select[^>]*name="([^"]+)"[^>]*>(.*?)</select>#s', $form[1], $selects, PREG_SET_ORDER );
		foreach ( $selects as $sel ) {
			$out[ $sel[1] ] = preg_match( '#<option value="([^"]*)"[^>]*selected#', $sel[2], $o ) ? html_entity_decode( $o[1], ENT_QUOTES ) : '';
		}
	}
	return $out;
}

/** Post one of the card's handlers as one account: how it ended (a redirect, a wp_die, a refused nonce). */
function post_as( $uid, $method, array $post ) {
	$GLOBALS['uid'] = (int) $uid;
	$_POST          = $post;
	try {
		call_user_func( array( 'WPCPM_Institution_Talks', $method ) );
	} catch ( Exception $e ) {
		return $e->getMessage();
	}
	return '';
}
/** The fields form as drawn for 7, edited, posted. */
function save_as( $uid, array $edits, $key = S ) {
	$drawn = as_drawn( draw( 7, $key ) );
	return post_as( $uid, 'handle_save', array_merge( $drawn, $edits ) );
}
/** A drawn textarea's text, as the browser reads it (the first line break after the tag is not the text's). */
function as_drawn_text( $html, $name ) {
	return preg_match( '#<textarea[^>]*name="' . $name . '"[^>]*>\n(.*?)</textarea>#s', $html, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : '';
}
function rows_of( $key, $kind ) { return array_values( array_filter( WPCPM_Institution_Audit::entries_for( $key, 0 ), static function ( $r ) use ( $kind ) { return $kind === $r['kind']; } ) ); }
/** The forms whose typing a refusal kept for this account, by name (1.123.102, Part C2). */
function kept_forms_of( $uid ) {
	return array_values( array_map( static function ( $channel ) { return substr( (string) $channel, strlen( WPCPM_Typed_Text::KEPT_CHANNEL ) ); }, array_filter( array_keys( (array) ( $GLOBALS['umeta'][ (int) $uid ]['wpcpm_flash'] ?? array() ) ), static function ( $channel ) { return 0 === strpos( (string) $channel, WPCPM_Typed_Text::KEPT_CHANNEL ); } ) ) );
}
function flash_of( $uid ) { return $GLOBALS['umeta'][ (int) $uid ]['wpcpm_flash']['institution_talks'] ?? null; }
function back( $key = S, $anchor = 'wpcpm-talks' ) { return 'redirect:https://example.test/institution-dashboard/?wpcpm_view=administrators&wpcpm_page=' . ( 'wpcpm-talks-note' === $anchor ? 'notes' : 'partnership' ) . '&wpcpm_institution_view=' . $key . '#' . $anchor; }
function stage_of( $key ) { WPCPM_Institutions_Index::forget_cached(); return WPCPM_Institutions_Index::row( $key )['stage']; }
