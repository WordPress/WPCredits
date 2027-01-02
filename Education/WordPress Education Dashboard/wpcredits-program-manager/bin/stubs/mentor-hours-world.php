<?php
/**
 * The invented mentors the suites of the hours share: WordPress as far as the mentors' records, their history and a
 * mentor's calls ask of it, kept in memory, on a clock and in a time zone of the suite's own. `fresh()` puts it back.
 *
 * The records, the history, the lock, the calls' query and the form's parts are the plugin's own classes.
 *
 * @package WPCreditsProgramManager
 */

require_once __DIR__ . '/all-post-meta.php';

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__, 2 ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );

$GLOBALS['opts']    = array();
$GLOBALS['posts']   = array();
$GLOBALS['pmeta']   = array();
$GLOBALS['umeta']   = array();
$GLOBALS['users']   = array();
$GLOBALS['manage']  = array( 7, 12 );
$GLOBALS['uid']     = 0;
$GLOBALS['zone']    = 'Europe/Warsaw';
$GLOBALS['queries'] = array();
$GLOBALS['primed']  = array();
$GLOBALS['mails']   = array();
$GLOBALS['said']    = array();
$GLOBALS['next']    = 1000;

class WP_Error {
	private $code, $message, $data;
	public function __construct( $code = '', $message = '', $data = '' ) { $this->code = $code; $this->message = $message; $this->data = $data; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_Post {
	public $ID = 0, $post_type = 'post', $post_status = 'draft', $post_title = '', $post_name = '', $post_content = '', $post_author = '0', $post_date_gmt = '';
}
class WP_User {
	public $ID, $display_name, $user_email, $user_login, $roles;
	public function __construct( $id = 0, $name = '', array $roles = array() ) {
		$this->ID           = (int) $id;
		$this->display_name = $name;
		$this->user_email   = 'person' . $id . '@example.org';
		$this->user_login   = 'person' . $id;
		$this->roles        = $roles;
	}
	public function exists() { return $this->ID > 0; }
}
/** Where a handler sent the person: the address, thrown because a handler ends there. */
class Went extends Exception {}
/** A handler that refused: what it said, its number the status. */
class Died extends Exception {}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _x( $s, $c = '', $d = null ) { return $s; }
function _n( $one, $many, $n, $d = null ) { return 1 === (int) $n ? $one : $many; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return esc_html( $s ); }
function esc_url_raw( $s ) { return (string) $s; }
function esc_textarea( $s ) { return esc_html( $s ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_html_class( $c, $f = '' ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
function wp_check_invalid_utf8( $s ) { return mb_check_encoding( (string) $s, 'UTF-8' ) ? (string) $s : ''; }
function absint( $n ) { return abs( (int) $n ); }
function is_email( $e ) { return false !== filter_var( (string) $e, FILTER_VALIDATE_EMAIL ) ? $e : false; }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, (int) $d ); }
function remove_accents( $s ) { return strtr( (string) $s, array( 'É' => 'E', 'é' => 'e' ) ); }
function is_admin() { return false; }
function wp_timezone() { return new DateTimeZone( $GLOBALS['zone'] ); }
function wp_date( $f, $t = null, $z = null ) { return ( new DateTimeImmutable( '@' . ( null === $t ? now() : (int) $t ) ) )->setTimezone( $z instanceof DateTimeZone ? $z : wp_timezone() )->format( $f ); }
function date_i18n( $f, $t = null ) { return wp_date( $f, $t ); }
function current_time( $type, $gmt = 0 ) { return 'mysql' === $type ? gmdate( 'Y-m-d H:i:s', now() ) : now(); }
function get_post_time( $f, $gmt, $post, $translate = false ) { return strtotime( $post->post_date_gmt . ' UTC' ); }
function human_time_diff( $from, $to = 0 ) { $days = (int) round( abs( $to - $from ) / DAY_IN_SECONDS ); return $days . ( 1 === $days ? ' day' : ' days' ); }
function add_action( $hook, $cb = null, $p = 10, $n = 1 ) { $GLOBALS['actions'][ $hook ][] = $cb; }
function add_filter() {}
function apply_filters( $hook, $value ) { return $value; }
function do_action( $hook, ...$args ) { $GLOBALS['said'][] = array( $hook, $args ); }
function register_post_type( $type, $args = array() ) {}
function register_post_status( $status, $args = array() ) {}
function home_url( $path = '' ) { return 'https://example.test' . $path; }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function wp_create_nonce( $action ) { return 'nonce-' . $GLOBALS['uid'] . '-' . $action; }
function wp_nonce_url( $url, $action ) { return add_query_arg( '_wpnonce', wp_create_nonce( $action ), $url ); }
function wp_referer_field( $echo = true ) { return ''; }
function check_admin_referer( $action, $name = '_wpnonce' ) { if ( wp_create_nonce( $action ) !== ( $_REQUEST[ $name ] ?? '' ) ) { throw new Died( 'The link has expired.', 403 ); } return 1; }
function wp_die( $message = '', $title = '', $args = array() ) { throw new Died( (string) $message, is_int( $title ) ? $title : (int) ( $args['response'] ?? 500 ) ); }
function wp_safe_redirect( $url ) { throw new Went( (string) $url ); }
function nocache_headers() {}
function wp_parse_url( $url, $part = -1 ) { return parse_url( (string) $url, $part ); }
function wp_parse_str( $input, &$result ) { parse_str( (string) $input, $result ); }
function add_query_arg( $args, $value = null, $url = null ) {
	$url  = is_array( $args ) ? (string) $value : (string) $url;
	$args = is_array( $args ) ? $args : array( $args => $value );
	$at   = explode( '#', $url, 2 );
	list( $base, $query ) = array_pad( explode( '?', $at[0], 2 ), 2, '' );
	parse_str( $query, $have );
	$have = array_filter( array_map( 'rawurldecode', array_map( 'strval', array_merge( $have, $args ) ) ), 'strlen' );
	return $base . ( array() === $have ? '' : '?' . http_build_query( $have ) ) . ( isset( $at[1] ) ? '#' . $at[1] : '' );
}
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function add_option( $k, $v = '', $dep = '', $a = null ) { if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; } $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function wp_cache_delete( $k, $g = '' ) { return true; }
function wp_cache_get( $k, $g = '' ) { return false; }
function wp_cache_set( $k, $v, $g = '' ) { return true; }
function maybe_unserialize( $v ) { return is_string( $v ) && false !== @unserialize( $v ) ? unserialize( $v ) : $v; }
function wp_slash( $v ) { return is_array( $v ) ? array_map( 'wp_slash', $v ) : ( is_string( $v ) ? addslashes( $v ) : $v ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_mail( $to, $subject, $message, $headers = '', $files = array() ) { $GLOBALS['mails'][] = $to; return true; }
function get_user_meta( $id, $key, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $key ] ?? ''; }
function update_user_meta( $id, $key, $value ) { $GLOBALS['umeta'][ (int) $id ][ $key ] = wp_unslash( $value ); return true; }
function delete_user_meta( $id, $key ) { unset( $GLOBALS['umeta'][ (int) $id ][ $key ] ); return true; }
function get_userdata( $id ) { return $GLOBALS['users'][ (int) $id ] ?? false; }
function get_user_by( $field, $value ) { return 'id' === $field ? get_userdata( $value ) : false; }
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function wp_get_current_user() { return get_userdata( $GLOBALS['uid'] ) ?: new WP_User( 0 ); }
function get_post( $id ) { return is_object( $id ) ? $id : ( $GLOBALS['posts'][ (int) $id ] ?? null ); }
function get_post_status( $id ) { $post = get_post( $id ); return $post ? $post->post_status : false; }
function update_meta_cache( $type, $ids ) { $GLOBALS['primed'][] = count( (array) $ids ); }
function _prime_post_caches( $ids, $terms = true, $meta = true ) { $GLOBALS['primed'][] = count( (array) $ids ); }
function clean_post_cache( $id ) {}

/** A value as post meta gives it back: a scalar as a string, a list with its own types. */
function as_meta( $v ) { return is_array( $v ) ? $v : ( is_bool( $v ) ? ( $v ? '1' : '' ) : (string) $v ); }
function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	$rows = $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? array();
	return $single ? ( $rows[0] ?? '' ) : $rows;
}
function update_post_meta( $id, $key, $value ) {
	// Another request, played once in the moment before this write.
	if ( isset( $GLOBALS['before_write'] ) ) { $other = $GLOBALS['before_write']; unset( $GLOBALS['before_write'] ); $other(); }
	if ( ! empty( $GLOBALS['refuse_writes'] ) ) { return false; }
	$value = as_meta( wp_unslash( $value ) );
	if ( isset( $GLOBALS['pmeta'][ (int) $id ][ $key ][0] ) && $GLOBALS['pmeta'][ (int) $id ][ $key ][0] === $value ) { return false; }
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value );
	return true;
}
function add_post_meta( $id, $key, $value, $unique = false ) { $GLOBALS['pmeta'][ (int) $id ][ $key ][] = as_meta( wp_unslash( $value ) ); return true; }
function delete_post_meta( $id, $key, $value = '' ) { unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ); return true; }
function wp_insert_post( $a, $wp_error = false ) {
	$post                = new WP_Post();
	$post->ID            = $GLOBALS['next']++;
	$post->post_date_gmt = gmdate( 'Y-m-d H:i:s', now() );
	foreach ( wp_unslash( $a ) as $field => $value ) { if ( property_exists( $post, $field ) ) { $post->$field = 'post_author' === $field ? (string) (int) $value : $value; } }
	$GLOBALS['posts'][ $post->ID ] = $post;
	return $post->ID;
}
function wp_update_post( $a, $wp_error = false ) {
	$a = wp_unslash( $a );
	foreach ( $a as $field => $value ) { if ( 'ID' !== $field ) { $GLOBALS['posts'][ (int) $a['ID'] ]->$field = $value; } }
	return (int) $a['ID'];
}
function wp_delete_post( $id, $force = false ) { unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ] ); return true; }
function wp_trash_post( $id ) { $GLOBALS['posts'][ (int) $id ]->post_status = 'trash'; return $GLOBALS['posts'][ (int) $id ]; }

/** The query: by type, status, author, one meta pair, and the first clause of a meta query on any row of its key. */
function get_posts( $args = array() ) {
	$GLOBALS['queries'][] = (string) ( $args['post_type'] ?? '' );
	$out                  = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		$pairs = isset( $args['meta_key'], $args['meta_value'] ) ? array( array( $args['meta_key'], $args['meta_value'] ) ) : array();
		if ( isset( $args['meta_query'][0]['key'], $args['meta_query'][0]['value'] ) ) { $pairs[] = array( $args['meta_query'][0]['key'], $args['meta_query'][0]['value'] ); }
		$held = array_filter( $pairs, static function ( $pair ) use ( $post ) { return in_array( (string) $pair[1], array_map( 'strval', get_post_meta( $post->ID, $pair[0] ) ), true ); } );
		if ( $post->post_type !== ( $args['post_type'] ?? 'post' ) || count( $held ) !== count( $pairs ) || ( isset( $args['author'] ) && (int) $post->post_author !== (int) $args['author'] ) || ! in_array( $post->post_status, (array) ( $args['post_status'] ?? 'publish' ), true ) ) { continue; }
		$out[] = 'ids' === ( $args['fields'] ?? '' ) ? $post->ID : $post;
	}
	return $out;
}

/** The settings the hours read. */
class WPCPM_Settings {
	const OPT_NAME = 'wpcpm_settings';
	public static function get_value( $key, $fallback = null ) { return $GLOBALS['settings'][ $key ] ?? $fallback; }
}
/** The Mentor Report Card, as far as the card asks where it stands. */
class WPCPM_Mentors_Dashboard {
	public static function view_card_url( $card, $mentor = 0, $item = '', $args = array() ) { return add_query_arg( $args, 'https://example.test/mentor/' ) . '#' . $item; }
}
/** The move's page, as far as the freeze's sentence asks it to write a time. */
class WPCPM_People_Move_Card {
	public static function utc( $time ) { return gmdate( 'l j F, H:i', (int) $time ) . ' UTC'; }
}
/** The site's own list of contribution areas. */
class WPCPM_Mentor_Application_Form {
	public static function teams() { return array( 'Community', 'Core', 'Documentation', 'Polyglots', 'Training' ); }
}

require_once __DIR__ . '/caps.php';
require_once __DIR__ . '/options-lock-wpdb.php';

foreach (
	array(
		'includes/class-wpcpm-roles',
		'includes/class-wpcpm-lock',
		'includes/class-wpcpm-cohort',
		'includes/class-wpcpm-icons',
		'includes/class-wpcpm-form-errors',
		'includes/class-wpcpm-ui',
		'includes/class-wpcpm-flash',
		'includes/class-wpcpm-request',
		'includes/class-wpcpm-dashboard-card',
		'includes/class-wpcpm-language',
		'includes/modules/class-wpcpm-people-keys',
		'includes/modules/class-wpcpm-people',
		'includes/modules/class-wpcpm-people-freeze',
		'includes/modules/class-wpcpm-institution-audit',
		'includes/modules/class-wpcpm-mentor-records',
		'includes/modules/class-wpcpm-mentor-calls',
		'includes/modules/class-wpcpm-mentor-impact',
	) as $file
) {
	require_once WPCPM_PLUGIN_DIR . $file . '.php';
}

/** The suite's clock. */
function now() { return (int) ( $GLOBALS['now'] ?? 1800000000 ); }

/** A moment in the site's time zone, as a Unix time. */
function at( $words, $zone = '' ) { return ( new DateTimeImmutable( $words, new DateTimeZone( '' === $zone ? $GLOBALS['zone'] : $zone ) ) )->getTimestamp(); }

/** The site as it starts: nobody, nothing answered, the question on, 4 January 2027. */
function fresh() {
	foreach ( array( 'opts', 'posts', 'pmeta', 'umeta', 'users', 'queries', 'primed', 'mails', 'said' ) as $name ) { $GLOBALS[ $name ] = array(); }
	unset( $GLOBALS['refuse_writes'], $GLOBALS['before_write'] );
	$GLOBALS['zone']     = 'Europe/Warsaw';
	$GLOBALS['settings'] = array( 'people_on_site' => 1, 'mentor_hours_ask' => 1 );
	$GLOBALS['now']      = at( '2027-01-04 10:00' );
	$GLOBALS['uid']      = 0;
	$GLOBALS['next']     = 1000;
	request();
}

/** Mentors were asked about these months: from one to another, or to now. With none of this, from the month just ended. */
function asking( $from, $to = '' ) { $GLOBALS['opts']['wpcpm_mentor_hours_asked']['on'][] = array( $from, $to ); }

/** The setting as an Administrator saves it at a moment, and what follows the save. */
function ask( $on, $when ) {
	$GLOBALS['now']                          = at( $when );
	$GLOBALS['settings']['mentor_hours_ask'] = $on ? 1 : 0;
	WPCPM_Mentor_Hours::follow();
}

/** Another request: what the last one remembered is gone. */
function request( $uid = 0, array $get = array() ) {
	$taken = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) { $taken->setAccessible( true ); }
	$taken->setValue( null, array() );
	$GLOBALS['uid'] = $uid;
	$_GET           = $get;
	$_POST          = array();
	$_REQUEST       = $get;
}

/** A mentor on record: an account and a record of theirs; the record's post ID. */
function mentor( $user, $name, array $more = array() ) {
	if ( $user > 0 ) { $GLOBALS['users'][ $user ] = new WP_User( $user, $name, array( 'wpcpm_mentor' ) ); }
	$key  = sprintf( 'recEXAMPLEMENT%03d', count( $GLOBALS['posts'] ) + 1 );
	$post = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Records::POST_TYPE, 'post_status' => 'private', 'post_title' => $key, 'post_author' => $user ) );
	$more = array_merge( array( 'key' => $key, 'name' => $name, 'state' => 'active', 'since' => at( '2025-03-01 09:00' ), 'expertise' => array( 'Core', 'Polyglots', 'Training', 'Community' ) ), $more );
	foreach ( $more as $field => $value ) { $GLOBALS['pmeta'][ $post ][ WPCPM_Mentor_Records::FIELDS[ $field ] ] = array( as_meta( $value ) ); }
	return $post;
}

/** A mentor's record as an erasure leaves it: each field of `ERASED` blank, the state and the account as they were. */
function erase( $post ) {
	foreach ( ( new ReflectionClass( 'WPCPM_Mentor_Records' ) )->getConstant( 'ERASED' ) as $field => $blank ) { $GLOBALS['pmeta'][ $post ][ WPCPM_Mentor_Records::FIELDS[ $field ] ] = array( as_meta( $blank ) ); }
}

/** A call or a session led by some mentors. */
function call( $mentors, $start, $minutes, $status = 'private' ) {
	$post = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Calls::POST_TYPE, 'post_status' => $status ) );
	foreach ( (array) $mentors as $one ) { add_post_meta( $post, WPCPM_Mentor_Calls::META_MENTOR, $one ); }
	add_post_meta( $post, WPCPM_Mentor_Calls::META_START, at( $start ) );
	add_post_meta( $post, WPCPM_Mentor_Calls::META_END, at( $start ) + 60 * $minutes );
	return $post;
}

/** A drawing as words. */
function plain( $html ) { return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( preg_replace( '#<(br|/p|/li|/h\d|/label|/legend|/option|/td|/th|/div|/dt|/dd|/a|/button|/span|/summary)[^>]*>#', ' $0', $html ) ), ENT_QUOTES ) ) ); }

/** The checks. */
$GLOBALS['checks'] = array( 0, 0 );
function ck( $label, $got, $want ) {
	++$GLOBALS['checks'][ $got === $want ? 0 : 1 ];
	if ( $got !== $want ) { echo 'FAIL: ' . $label . "\n  got:  " . var_export( $got, true ) . "\n  want: " . var_export( $want, true ) . "\n"; }
}
function finish() {
	printf( "%d passed, %d failed\n", $GLOBALS['checks'][0], $GLOBALS['checks'][1] );
	exit( $GLOBALS['checks'][1] > 0 ? 1 : 0 );
}
