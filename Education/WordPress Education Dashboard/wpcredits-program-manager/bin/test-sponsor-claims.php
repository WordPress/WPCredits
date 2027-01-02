<?php
/**
 * A claim under the pool's lock: the guard that stops the ordinary double submit.
 *
 * What is pinned here and why:
 *
 * - WPCPM_Sponsor_Claims::claim() looks the person's claims up twice, once before the lock and
 *   once under it. The second lookup is the only thing between a double-clicked "Get my code"
 *   and one person holding two codes from one offer, and every other suite reaches the first
 *   lookup alone: the guard could be deleted and all eighty-one suites stayed green (deep check
 *   FOFFR-6). The user meta below is cached per request as core's is, loaded once and answered
 *   from the request's copy, which is what a second request that read before the first one wrote
 *   actually sees: every lookup of it, the one under the lock too unless the claim drops that copy
 *   first (1.123.23).
 * - The guard refuses only the second press of the same person: somebody else still gets the
 *   next code.
 * - A claim problem names the student and carries their address to reply to, so it goes to the
 *   sponsor's assigned contact only while that account holds the program capability, and to the
 *   program's fallback once it does not, through the real store and `mail_manager()`; the mail
 *   layer and the managers' notice are stood in.
 *
 * Run from the plugin root:  php bin/test-sponsor-claims.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opts']      = array();
$GLOBALS['autoload']  = array();
$GLOBALS['umeta']     = array();
$GLOBALS['users']     = array();
$GLOBALS['posts']     = array();
$GLOBALS['pmeta']     = array();
$GLOBALS['next_post'] = 900;
$GLOBALS['flash']     = array();
$GLOBALS['settings']  = array();
$GLOBALS['program']   = array();

class WP_Error {
	private $c, $m, $d;
	public function __construct( $c = '', $m = '', $d = null ) { $this->c = $c; $this->m = $m; $this->d = $d; }
	public function get_error_message() { return $this->m; }
	public function get_error_code() { return $this->c; }
	public function get_error_data() { return $this->d; }
}
class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $user_login = '', $roles = array();
	public function __construct( $id = 0, array $roles = array(), $name = '', $email = '' ) {
		$this->ID = (int) $id; $this->roles = $roles; $this->display_name = $name; $this->user_email = $email;
		$this->user_login = strtolower( str_replace( ' ', '', $name ) );
	}
	public function exists() { return $this->ID > 0; }
}
class WP_Post {
	public $ID = 0, $post_type = '', $post_title = '', $post_name = '', $post_status = 'private', $post_author = 0;
	public function __construct( array $a ) { foreach ( $a as $k => $v ) { $this->$k = $v; } }
}
class WPCPM_Test_Die extends Exception {}
class WPCPM_Test_Redirect extends Exception {}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $url, $protocols = null ) { return preg_match( '#^https?://#i', (string) $url ) ? $url : ''; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( (string) $url, $component ); }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
// Core's two cleaners as 7.1.2 writes them, every `%XX` removed among the rest, from the
// one copy the sponsor suites share (bin/stubs/cleaners.php). The Offers and interests classes this
// suite loads ask `WPCPM_Typed_Text::cleaner_loses()` of a typing, and a stand-in on `strip_tags()`
// would make it refuse what core keeps, "We <3 WordPress" among them.
require_once __DIR__ . '/stubs/cleaners.php';
function wp_check_invalid_utf8( $s, $strip = false ) { return (string) $s; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_delete_file_stub( $f ) { if ( is_file( $f ) ) { unlink( $f ); } }
function sanitize_file_name( $s ) { return preg_replace( '/[^A-Za-z0-9._-]/', '-', (string) $s ); }
function sanitize_title( $s ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $s ) ), '-' ); }
function sanitize_email( $e ) { return trim( (string) $e ); }
function is_email( $e ) { return (bool) filter_var( (string) $e, FILTER_VALIDATE_EMAIL ); }
function wp_unslash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function add_action( $h, $c, $p = 10, $n = 1 ) { $GLOBALS['actions'][] = $h; }
function register_post_type( $type, $args ) { $GLOBALS['post_types'][ $type ] = $args; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
// The autoload argument is recorded, not ignored: only the add_option() branch of
// WPCPM_Sponsor_Codes::write() used to prove the pool is not autoloaded, so a later write that
// dropped the argument would have gone unseen (queued item C). No third argument means "leave
// it as it is", which is what core does.
function update_option( $k, $v, $a = null ) {
	// A save the host refuses: the option keeps what it held.
	if ( isset( $GLOBALS['opts_refused'] ) && 0 === strpos( (string) $k, $GLOBALS['opts_refused'] ) ) { return false; }
	$changed               = ! array_key_exists( $k, $GLOBALS['opts'] ) || $GLOBALS['opts'][ $k ] !== $v;
	$GLOBALS['opts'][ $k ] = $v;
	if ( 3 <= func_num_args() ) { $GLOBALS['autoload'][ $k ] = ( 'yes' === $a || true === $a ); }
	return $changed;
}
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ], $GLOBALS['autoload'][ $k ] ); return true; }
function add_option( $k, $v, $deprecated = '', $autoload = 'yes' ) {
	// Another request's step, run once just before this one adds that option: `array( option name, step )`.
	if ( isset( $GLOBALS['before_add'] ) && $k === $GLOBALS['before_add'][0] ) { $step = $GLOBALS['before_add'][1]; unset( $GLOBALS['before_add'] ); $step(); }
	if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; }
	$GLOBALS['opts'][ $k ] = $v; $GLOBALS['autoload'][ $k ] = ( 'yes' === $autoload || true === $autoload ); return true;
}
// User meta as core reads it (1.123.23): $GLOBALS['umeta'] is the table, and a request loads a
// person's meta once, at its first read, into $GLOBALS['umeta_cache'], and answers from that copy
// until a write of its own or wp_cache_delete( $id, 'user_meta' ) drops it, as core's meta cache
// does. Another request's write reaches the table alone (`in_another_request()`). So request B,
// which read the person's claims before request A wrote one, sees nothing at the top of claim() and
// in may_claim_reason()'s has_claimed(), and only a lookup under the lock that reads the table
// stops it.
$GLOBALS['umeta_cache'] = array();
function get_user_meta( $id, $k, $single = false ) {
	if ( ! array_key_exists( (int) $id, $GLOBALS['umeta_cache'] ) ) { $GLOBALS['umeta_cache'][ (int) $id ] = $GLOBALS['umeta'][ (int) $id ] ?? array(); }
	return $GLOBALS['umeta_cache'][ (int) $id ][ $k ] ?? '';
}
function update_user_meta( $id, $k, $v ) { if ( ( $GLOBALS['umeta_refused'] ?? '' ) === $k ) { return false; } $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; unset( $GLOBALS['umeta_cache'][ (int) $id ] ); return true; }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ], $GLOBALS['umeta_cache'][ (int) $id ] ); return true; }
function delete_metadata( $type, $id, $k, $v = '', $all = false ) { foreach ( $GLOBALS['umeta'] as $uid => $m ) { unset( $GLOBALS['umeta'][ $uid ][ $k ] ); } $GLOBALS['umeta_cache'] = array(); return true; }
/** Run a step as another request: with a user meta cache of its own, so its writes reach the table and this request's copies stay as they were. */
function in_another_request( callable $step ) {
	$mine                    = $GLOBALS['umeta_cache'];
	$GLOBALS['umeta_cache']  = array();
	$out                     = $step();
	$GLOBALS['umeta_cache']  = $mine;
	return $out;
}
function cache_users( $ids ) {}
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( 'email' === $field && strtolower( $user->user_email ) === strtolower( (string) $value ) ) { return $user; }
		if ( 'id' === $field && $user->ID === (int) $value ) { return $user; }
	}
	return false;
}
function get_users( $args = array() ) {
	$out = array();
	foreach ( $GLOBALS['users'] as $id => $user ) {
		if ( ! isset( $args['meta_key'] ) ) { $out[] = $user; continue; }
		$value = $GLOBALS['umeta'][ (int) $id ][ $args['meta_key'] ] ?? null;
		if ( null !== $value && 0 === strcasecmp( (string) $value, (string) ( $args['meta_value'] ?? '' ) ) ) { $out[] = $user; }
	}
	return $out;
}
function get_current_user_id() { return $GLOBALS['uid']; }
function wp_get_current_user() { return $GLOBALS['users'][ $GLOBALS['uid'] ] ?? new WP_User( 0 ); }
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }
function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) { if ( ! $GLOBALS['nonce_ok'] ) { wp_die( 'The link you followed has expired.' ); } $GLOBALS['nonce_checked'][] = $action; return true; }
function wp_die( $message = '', $code = 0 ) { throw new WPCPM_Test_Die( (string) $message . ( $code ? ' [' . (int) $code . ']' : '' ) ); }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function add_query_arg( $key, $value, $url ) { return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . $key . '=' . rawurlencode( (string) $value ); }
function wp_nonce_field( $a = '', $n = '', $r = true, $e = true ) { echo '<input type="hidden" name="_wpnonce" value="nonce-' . esc_attr( $a ) . '" />'; }
function selected( $a, $b = true, $echo = true ) { $r = ( (string) $a === (string) $b ) ? ' selected="selected"' : ''; if ( $echo ) { echo $r; } return $r; }
function checked( $a, $b = true, $echo = true ) { $r = ( (string) $a === (string) $b ) ? ' checked="checked"' : ''; if ( $echo ) { echo $r; } return $r; }
function number_format_i18n( $n, $d = 0 ) { return (string) $n; }
function wp_date( $format, $ts = null, $zone = null ) { return gmdate( $format, null === $ts ? ( $GLOBALS['now'] ?? time() ) : (int) $ts ); }
function wp_safe_redirect( $url, $status = 302 ) { $GLOBALS['redirected'] = $url; throw new WPCPM_Test_Redirect( $url ); }
function wp_get_referer() { return $GLOBALS['referer'] ?? false; }
function nocache_headers() {}
function wp_get_attachment_image_url( $id, $size = 'thumbnail' ) { return 'https://example.test/logo-' . (int) $id . '.png'; }

// The post store: enough of posts, meta and get_posts() for the offers to live in.
function wp_insert_post( array $args, $wp_error = false ) {
	$id = $GLOBALS['next_post']++;
	$GLOBALS['posts'][ $id ] = new WP_Post( array( 'ID' => $id, 'post_type' => $args['post_type'] ?? 'post', 'post_title' => $args['post_title'] ?? '', 'post_name' => $args['post_name'] ?? '', 'post_status' => $args['post_status'] ?? 'publish', 'post_author' => $args['post_author'] ?? 0 ) );
	return $id;
}
function wp_update_post( array $args ) { $id = (int) $args['ID']; if ( isset( $GLOBALS['posts'][ $id ] ) ) { foreach ( array( 'post_title', 'post_name', 'post_status' ) as $field ) { if ( isset( $args[ $field ] ) ) { $GLOBALS['posts'][ $id ]->$field = $args[ $field ]; } } } return $id; }
function wp_delete_post( $id, $force = false ) { unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ] ); return true; }
function get_post( $id ) { return $GLOBALS['posts'][ (int) $id ] ?? null; }
function get_post_meta( $id, $k, $single = false ) { return $GLOBALS['pmeta'][ (int) $id ][ $k ] ?? ''; }
function update_post_meta( $id, $k, $v ) { $GLOBALS['pmeta'][ (int) $id ][ $k ] = $v; return true; }
// Post meta here keeps what it is handed, so the slash is the identity (bin/test-sponsor-offers.php
// holds the offers' writes to core's, whose meta unslashes).
function wp_slash( $v ) { return $v; }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['pmeta'][ (int) $id ][ $k ] ); return true; }
function get_posts( array $args ) {
	$out = array();
	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) { continue; }
		// A list of statuses as core takes one: the store finds a sponsor's post under every status
		// (WPCPM_Sponsors_Index::POST_STATUSES), so without it patch() would find no post to write.
		if ( isset( $args['post_status'] ) && 'any' !== $args['post_status'] && ! in_array( $post->post_status, (array) $args['post_status'], true ) ) { continue; }
		$ok = true;
		foreach ( (array) ( $args['meta_query'] ?? array() ) as $clause ) {
			if ( ! is_array( $clause ) || ! isset( $clause['key'] ) ) { continue; }
			$have = array_key_exists( $clause['key'], $GLOBALS['pmeta'][ $id ] ?? array() );
			if ( isset( $clause['compare'] ) && 'EXISTS' === $clause['compare'] ) { if ( ! $have ) { $ok = false; } continue; }
			if ( ! $have || (string) $GLOBALS['pmeta'][ $id ][ $clause['key'] ] !== (string) $clause['value'] ) { $ok = false; }
		}
		// The store (1.111.0) asks a bare meta_key/meta_value pair, not meta_query.
		if ( $ok && isset( $args['meta_key'] ) && array_key_exists( 'meta_value', $args ) ) {
			$have = get_post_meta( $id, $args['meta_key'], true );
			if ( (string) $have !== (string) $args['meta_value'] ) { $ok = false; }
		}
		if ( $ok ) { $out[] = $post; }
	}
	usort( $out, static function ( $a, $b ) { return $a->ID - $b->ID; } );
	if ( isset( $args['numberposts'] ) && (int) $args['numberposts'] > 0 ) { $out = array_slice( $out, 0, (int) $args['numberposts'] ); }
	if ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) { return array_map( static function ( $p ) { return $p->ID; }, $out ); }
	return $out;
}

// Enough of $wpdb for the pool lock's conditional takeover (FOFFR-3): an UPDATE that changes the
// row only while its value is still the one the caller read. $GLOBALS['db_race'] is the other
// request's write landing first, which is the case the WHERE exists for.
class WPCPM_Test_DB {
	public $options = 'wp_options';
	public function update( $table, array $data, array $where ) {
		$name = (string) $where['option_name'];
		if ( isset( $GLOBALS['db_race'] ) ) { $GLOBALS['opts'][ $name ] = $GLOBALS['db_race']; unset( $GLOBALS['db_race'] ); }
		if ( ! array_key_exists( $name, $GLOBALS['opts'] ) || (string) $GLOBALS['opts'][ $name ] !== (string) $where['option_value'] ) { return 0; }
		$GLOBALS['opts'][ $name ] = $data['option_value'];
		return 1;
	}
}
$wpdb = new WPCPM_Test_DB();
function wp_cache_delete( $key, $group = '' ) { if ( 'user_meta' === $group ) { unset( $GLOBALS['umeta_cache'][ (int) $key ] ); } return true; }

class WPCPM_Airtable {
	public function update_records( $table, array $records ) { $GLOBALS['patched'][] = array( $table, $records ); return isset( $GLOBALS['airtable_fail'] ) ? new WP_Error( 'x', 'Airtable said no' ) : array( $records[0]['id'] => true ); }
}
class WPCPM_Roles {
	const ROLE_STUDENT = 'wpcpm_student'; const ROLE_MENTOR = 'wpcpm_mentor'; const ROLE_INSTITUTION = 'wpcpm_institution'; const ROLE_SPONSOR = 'wpcpm_sponsor'; const ROLE_ADMIN = 'administrator'; const CAP_MANAGE = 'wpcpm_manage_program';
	public static function user_has_role( $user, $role ) { return $user instanceof WP_User && in_array( $role, $user->roles, true ); }
	public static function resolve_user( $user = null ) { if ( null === $user ) { return wp_get_current_user(); } return $user instanceof WP_User ? $user : get_user_by( 'id', $user ); }
}
class WPCPM_Institution_Audit {
	const GROUND_MANAGER = 'manager'; const GROUND_MEMBER = 'member'; const GROUND_SYSTEM = 'system'; const EVIDENCE_INDEX = 'index'; const EVIDENCE_CACHE = 'cache';
	public static function record_sponsor( array $e ) { $GLOBALS['audit'][] = $e; return count( $GLOBALS['audit'] ); }
}
class WPCPM_Request {
	public static function posted_text( $n, $f = '' ) { return isset( $_POST[ $n ] ) && is_scalar( $_POST[ $n ] ) ? trim( sanitize_text_field( $_POST[ $n ] ) ) : $f; }
	public static function posted_key( $n, $f = '' ) { return isset( $_POST[ $n ] ) ? sanitize_key( $_POST[ $n ] ) : $f; }
	public static function posted_id( $n ) { return isset( $_POST[ $n ] ) && is_scalar( $_POST[ $n ] ) ? absint( $_POST[ $n ] ) : 0; }
	public static function posted_lines( $n, $f = '' ) { return isset( $_POST[ $n ] ) && is_scalar( $_POST[ $n ] ) ? trim( sanitize_textarea_field( $_POST[ $n ] ) ) : $f; }
	public static function posted_verbatim( $n, $f = '' ) { return isset( $_POST[ $n ] ) && is_scalar( $_POST[ $n ] ) ? trim( (string) $_POST[ $n ] ) : $f; }
	public static function posted_verbatim_lines( $n, $f = '' ) {
		$v = self::posted_verbatim( $n, $f );
		if ( $v === $f ) { return $f; }
		$lines = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $v ) as $line ) { $line = trim( $line ); if ( '' !== $line ) { $lines[] = $line; } }
		return implode( "\n", $lines );
	}
}
class WPCPM_Settings { public static function get_value( $k, $d = null ) { return isset( $GLOBALS['settings'][ $k ] ) ? $GLOBALS['settings'][ $k ] : $d; } }
class WPCPM_Ceiling {
	public static function claim( $key, $limit, $window, $amount = 1 ) { $n = $GLOBALS['buckets'][ $key ] ?? 0; if ( $n + $amount > $limit ) { return false; } $GLOBALS['buckets'][ $key ] = $n + $amount; return true; }
	public static function count( $key, $window ) { return $GLOBALS['buckets'][ $key ] ?? 0; }
	public static function key( ...$p ) { return implode( ':', $p ); }
}
class WPCPM_Mail {
	public static function send( $user, $context, $build ) { $GLOBALS['sent'][] = array( 'user', $user->ID, $context, call_user_func( $build, $user ) ); return true; }
	public static function send_to( $email, $context, $build, $locale = '' ) { $GLOBALS['sent'][] = array( 'to', $email, $context, call_user_func( $build, null ) ); return true; }
	public static function site_name() { return 'WP Credits'; }
	public static function reply_to( $person ) { return $person instanceof WP_User ? array( 'Reply-To: ' . $person->user_email ) : array(); }
}
class WPCPM_Institutions { public static function notify_managers( $context, $build, $key = 'agreement_notify' ) { $GLOBALS['sent'][] = array( 'managers', $key, $context, call_user_func( $build, null ) ); return 1; } }
class WPCPM_Mentors_Sync {
	public static function is_record_id( $v ) { return 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', (string) $v ); }
	public static function sponsorship() { return array(); }
}
class WPCPM_Mentors_Dashboard { public static function get_mentees( $user_id ) { return array(); } }
class WPCPM_Students_Sync { public static function get_program( $user_id ) { return $GLOBALS['program'][ (int) $user_id ] ?? array(); } }
class WPCPM_Students_Dashboard { public static function page_url() { return 'https://example.test/student-report-card/'; } }
/** The record: who is, or was, a student of the program, as `has_card()` answers it. */
class WPCPM_People { public static function on_site() { return false; } public static function has_card( $user ) { return in_array( $user->ID, $GLOBALS['has_card'] ?? array(), true ); } }
require_once __DIR__ . '/stubs/sponsor-card-url.php';
class WPCPM_Sponsors_Dashboard {
	const VIEW_ARG         = 'wpcpm_view';
	const VIEW_OFFERS      = 'offers';
	const VIEW_SPONSORSHIP = 'sponsorship';
	public static function card_url( $card, $record = '', $item = '' ) { return wpcpm_test_sponsor_card_url( self::page_url(), $card, $record, $item ); }
	const FLASH = 'sponsor_dashboard';
	public static function page_url() { return 'https://example.test/sponsor-dashboard/'; }
	public static function leave( $status, $card, $record = '', $detail = '' ) { $GLOBALS['left'] = array( $status, $card, $record, $detail ); throw new WPCPM_Test_Redirect( $status ); }
}
class WPCPM_Flash {
	public static function set( $channel, $value, $user_id = 0 ) { $GLOBALS['flash'][ $channel ][ $user_id ?: $GLOBALS['uid'] ] = $value; }
	public static function take( $channel, $user_id = 0 ) { $uid = $user_id ?: $GLOBALS['uid']; $v = $GLOBALS['flash'][ $channel ][ $uid ] ?? ''; unset( $GLOBALS['flash'][ $channel ][ $uid ] ); return $v; }
}
/** The real writer's contract: a BOM, one line per row, cells joined by commas, a leading formula character neutralized. */
class WPCPM_Institution_Export {
	public static function cell( $value ) { $text = is_scalar( $value ) ? (string) $value : ''; $lead = ltrim( $text ); return ( '' !== $lead && in_array( substr( $lead, 0, 1 ), array( '=', '+', '-', '@' ), true ) ) ? "'" . $text : $text; }
	public static function csv( array $matrix ) { $out = "\xEF\xBB\xBF"; foreach ( $matrix as $row ) { $out .= implode( ',', array_map( array( __CLASS__, 'cell' ), $row ) ) . "\r\n"; } return $out; }
}
require_once __DIR__ . '/stubs/caps.php';
require_once __DIR__ . '/stubs/posts.php';
require_once __DIR__ . '/../includes/class-wpcpm-admin-redirects.php';
require_once __DIR__ . '/../includes/class-wpcpm-secret.php';
require_once __DIR__ . '/../includes/class-wpcpm-refusal-meter.php';
// The template registry, which every email's builder fills its words from since 1.122.22.
require_once __DIR__ . '/../includes/mail/class-wpcpm-mail-catalog.php';
require_once __DIR__ . '/../includes/mail/class-wpcpm-mail-templates.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-sponsor-members.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-sponsor-policy.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-sponsor-roster.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-sponsors-index.php';
require_once __DIR__ . '/../includes/class-wpcpm-field-value.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-sponsor-codes.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-sponsor-tiers.php';
require_once __DIR__ . '/stubs/specialchars.php';
require_once __DIR__ . '/../includes/class-wpcpm-typed-text.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-sponsor-offers.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-sponsor-interests.php';
require_once __DIR__ . '/../includes/class-wpcpm-language.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-sponsor-claims.php';
require_once __DIR__ . '/../includes/class-wpcpm-tools-page.php';
require_once __DIR__ . '/../includes/class-wpcpm-playground-page.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-sponsor-tools.php';

// The fixture: one Approved sponsor, its member, a manager and two students.
$G = 'recSPONSOR0000007'; $T = 'recTEAM0000000001';
WPCPM_Sponsors_Index::write( array(
	$G => array( 'name' => 'Gizmo', 'status' => 'Approved', 'website' => 'https://gizmo.example/', 'contact_person' => 'Rep', 'contact_email' => 'administrator@example.test', 'product_type' => 'Plugin', 'offer' => 'A year of the plugin', 'instructions' => 'Enter the code at checkout.', 'more_info' => '', 'coupon_link' => '', 'manager' => $T, 'mentors' => array() ),
), time() );
$GLOBALS['settings'] = array( 'offer_low_stock' => 0, 'student_statuses' => array( 'In Sensei' ), 'past_statuses' => array( 'Graduate' ), 'tools_students' => true, 'tools_mentors' => false );
$GLOBALS['users'] = array(
	1  => new WP_User( 1, array( 'administrator' ), 'Manager', 'administrator@example.test' ),
	5  => new WP_User( 5, array( 'wpcpm_sponsor' ), 'Rep One', 'administrator@example.test' ),
	20 => new WP_User( 20, array( 'wpcpm_student' ), 'Student One', 'administrator@example.test' ),
	23 => new WP_User( 23, array( 'wpcpm_student' ), 'Student Two', 'administrator@example.test' ),
);
$GLOBALS['manage'] = array( 1 );
$GLOBALS['umeta'][5] = array( WPCPM_Sponsor_Members::META_RECORD_ID => $G, WPCPM_Sponsor_Members::META_ACTIVE => 1 );
// The shape the students sync writes: the status under `program`, with `is_past` beside it.
$GLOBALS['program'] = array( 20 => array( 'program' => 'In Sensei', 'is_past' => false ), 23 => array( 'program' => 'In Sensei', 'is_past' => false ) );
$GLOBALS['uid'] = 5; $GLOBALS['nonce_ok'] = true; $GLOBALS['patched'] = array(); $GLOBALS['sent'] = array(); $GLOBALS['audit'] = array(); $GLOBALS['buckets'] = array(); $GLOBALS['now'] = gmmktime( 12, 0, 0, 9, 5, 2026 );

$fail = 0; $checks = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $checks;
	$checks++;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? "ok   " : "FAIL " ) . $label . "\n";
	if ( ! $ok ) {
		echo "       expected: " . var_export( $expected, true ) . "\n";
		echo "       actual:   " . var_export( $actual, true ) . "\n";
	}
}

$GLOBALS['uid'] = 0;

$g1 = WPCPM_Sponsor_Offers::create( $G, array( 'title' => 'A year of the plugin', 'kind' => 'codes', 'text' => '', 'instructions' => '', 'url' => '', 'audience' => array(), 'low' => 0, 'expires' => '' ) );
WPCPM_Sponsor_Offers::add_codes( $g1, "G-1\nG-2" );
WPCPM_Sponsor_Offers::set_state( $g1, 'live' );

echo "=== A claim the host refuses to save ===\n";
$g0 = WPCPM_Sponsor_Offers::create( $G, array( 'title' => 'One shared code', 'kind' => 'shared', 'text' => '', 'instructions' => '', 'url' => '', 'audience' => array(), 'low' => 0, 'expires' => '' ) );
WPCPM_Sponsor_Codes::set_shared( $g0, 'G-SHARED' );
WPCPM_Sponsor_Offers::set_state( $g0, 'live' );
$g_pools = array( WPCPM_Sponsor_Codes::read( $g1 ), WPCPM_Sponsor_Codes::read( $g0 ) );
$GLOBALS['opts_refused'] = WPCPM_Sponsor_Codes::OPT_PREFIX;
$g_said = array();
foreach ( array( $g1, $g0 ) as $g_id ) {
	$g_claim  = WPCPM_Sponsor_Claims::claim( $g_id, $GLOBALS['users'][20] );
	$g_said[] = is_wp_error( $g_claim ) ? $g_claim->get_error_code() : $g_claim;
}
unset( $GLOBALS['opts_refused'] );
ck( 'a one-time code and a shared one whose claim could not be saved are given to nobody: told to try again, nothing on the person, the pools as they were and their locks let go', array( $g_said, WPCPM_Sponsor_Claims::claims_of( 20 ), array( WPCPM_Sponsor_Codes::read( $g1 ), WPCPM_Sponsor_Codes::read( $g0 ) ), isset( $GLOBALS['opts'][ WPCPM_Sponsor_Codes::LOCK_PREFIX . $g1 ] ), isset( $GLOBALS['opts'][ WPCPM_Sponsor_Codes::LOCK_PREFIX . $g0 ] ) ), array( array( 'wpcpm_claim_busy', 'wpcpm_claim_busy' ), array(), $g_pools, false, false ) );

echo "\n=== One press ===\n";
$first = WPCPM_Sponsor_Claims::claim( $g1, $GLOBALS['users'][20] );
ck( 'the first press takes the first code and records it on the person', array( $first['new'], $first['code'], $first['index'], WPCPM_Sponsor_Claims::claims_of( 20 )[ $g1 ]['i'] ), array( true, 'G-1', 0, 0 ) );

echo "\n=== The ordinary double submit (FOFFR-6) ===\n";
// Request B is already in flight: it read the person's claims before request A wrote one, so
// both its lookup at the top of claim() and may_claim_reason()'s has_claimed() see nothing and
// it reaches the lock. Only the lookup taken under the lock, read from the table, stands between
// it and a second code.
$GLOBALS['umeta_cache'][20] = array();
$second = WPCPM_Sponsor_Claims::claim( $g1, $GLOBALS['users'][20] );
ck( 'the second press takes nothing and hands back the code the first one took', array( $second['new'], $second['code'], $second['index'] ), array( false, 'G-1', 0 ) );
ck( 'the pool and its ledger are where the first press left them', array( WPCPM_Sponsor_Codes::counts( $g1 ), count( WPCPM_Sponsor_Codes::claims( $g1 ) ) ), array( array( 'available' => 1, 'claimed' => 1, 'void' => 0, 'total' => 2 ), 1 ) );
ck( 'the person still holds exactly the one claim, at the index the first press wrote', array( array_keys( WPCPM_Sponsor_Claims::claims_of( 20 ) ), WPCPM_Sponsor_Claims::claims_of( 20 )[ $g1 ]['i'] ), array( array( $g1 ), 0 ) );
ck( 'and the lock the second press took is released', isset( $GLOBALS['opts'][ WPCPM_Sponsor_Codes::LOCK_PREFIX . $g1 ] ), false );
ck( 'the guard refuses that person and nobody else: the next claimant gets the next code', array_map( static function ( $v ) { return is_array( $v ) ? array( $v['new'], $v['code'] ) : $v; }, array( WPCPM_Sponsor_Claims::claim( $g1, $GLOBALS['users'][23] ) ) ), array( array( true, 'G-2' ) ) );

echo "\n=== Two presses of one person in overlapping requests (1.123.23) ===\n";
// The second press's request loads the person's meta, finding no claim, and the first press's
// request then claims and writes it: the second, reaching the lock after the first let go, must
// read the person's claims from the table there, not its own copy, or it takes a second code and
// writes the person's record over with it, the first code lost to them and still claimed.
$GLOBALS['users'][24]   = new WP_User( 24, array( 'wpcpm_student' ), 'Student Three', 'administrator@example.test' );
$GLOBALS['program'][24] = array( 'program' => 'In Sensei', 'is_past' => false );
$pp = WPCPM_Sponsor_Offers::create( $G, array( 'title' => 'Two presses', 'kind' => 'codes', 'text' => '', 'instructions' => '', 'url' => '', 'audience' => array(), 'low' => 0, 'expires' => '' ) );
WPCPM_Sponsor_Offers::add_codes( $pp, "PP-1\nPP-2" );
WPCPM_Sponsor_Offers::set_state( $pp, 'live' );
$pp_before = WPCPM_Sponsor_Claims::claims_of( 24 );
$pp_first  = in_another_request( static function () use ( $pp ) { return WPCPM_Sponsor_Claims::claim( $pp, $GLOBALS['users'][24] ); } );
$pp_second = WPCPM_Sponsor_Claims::claim( $pp, $GLOBALS['users'][24] );
ck( 'one person pressing twice in overlapping requests gets one code: the second press takes nothing and hands back the first one\'s, one ledger row, and the person\'s record names that code', array(
	$pp_before,
	array( $pp_first['new'], $pp_first['code'] ),
	is_array( $pp_second ) ? array( $pp_second['new'], $pp_second['code'] ) : $pp_second,
	count( WPCPM_Sponsor_Codes::claims( $pp ) ),
	WPCPM_Sponsor_Codes::counts( $pp ),
	$GLOBALS['umeta'][24][ WPCPM_Sponsor_Claims::META_CLAIMS ][ $pp ]['i'],
), array( array(), array( true, 'PP-1' ), array( false, 'PP-1' ), 1, array( 'available' => 1, 'claimed' => 1, 'void' => 0, 'total' => 2 ), 0 ) );

echo "\n=== A program contact who is no longer a program manager ===\n";
// The sponsor's contact is the program manager assigned on the Sponsors screen, a site account. A
// manager who leaves the team and keeps the account, as a mentor say, must stop receiving what a
// contact is sent: this mail names the student and carries their address to reply to. It goes to
// the program's own fallback instead, the one a sponsor with nobody assigned already has.
$GLOBALS['users'][77] = new WP_User( 77, array( 'wpcpm_mentor' ), 'Former Manager', 'administrator+former@example.test' );
WPCPM_Sponsors_Index::patch( $G, array( 'manager' => '77' ) );

/** Report Student One's code once and say who was mailed: the kind of send, its recipient and context. */
function problem_mailed_to() {
	global $g1;

	$GLOBALS['sent'] = array();
	WPCPM_Sponsor_Claims::report_problem( $g1, $GLOBALS['users'][20] );

	return array_map( static function ( $send ) { return array( $send[0], $send[1], $send[2] ); }, $GLOBALS['sent'] );
}

$GLOBALS['manage'] = array( 1, 77 );
$while_manager     = problem_mailed_to();
$GLOBALS['manage'] = array( 1 );
$once_demoted      = problem_mailed_to();
ck( 'a claim problem goes to the assigned contact while they hold the program capability, and once they lose it to the program\'s fallback, never to them', array( WPCPM_Sponsors_Index::row( $G )['manager'], $while_manager, $once_demoted ), array(
	'77',
	array( array( 'user', 77, 'claim-problem' ) ),
	array( array( 'managers', 'sponsor_notify', 'claim-problem' ) ),
) );
WPCPM_Sponsors_Index::patch( $G, array( 'manager' => $T ) );

echo "\n=== The offer's title in a mail reads as typed ===\n";
// A member typed "Q&A: save <3 on <b>hosting</b> > plans". The cleaner wrote the "<" that opens no
// tag as `&lt;` and took the tags; for a member, insert_text() wrote the ">" as `&gt;` before the
// post write, and kses wrote the "&" as `&amp;`: this is the title WordPress keeps. A mail is plain
// text and its subject goes through the mail layer's cleaner, so both carry it read back, and the
// subject is marked plain text.
$q_stored = 'Q&amp;A: save &lt;3 on hosting &gt; plans';
$q_typed  = 'Q&A: save <3 on hosting > plans';
// The program contact is a site account on this line: the Manager, user 1, who holds the program
// capability, so the manager's copy goes to them.
WPCPM_Sponsors_Index::patch( $G, array( 'manager' => '1' ) );
$GLOBALS['uid'] = 5;
$g2 = WPCPM_Sponsor_Offers::create( $G, array( 'title' => 'Q&A: save &lt;3 on hosting > plans', 'kind' => 'codes', 'text' => '', 'instructions' => '', 'url' => '', 'audience' => array(), 'low' => 5, 'expires' => '' ) );
// kses, which this suite's post store does not run, writes the "&" of a member's title as `&amp;`.
$GLOBALS['posts'][ $g2 ]->post_title = str_replace( 'Q&A', 'Q&amp;A', $GLOBALS['posts'][ $g2 ]->post_title );
WPCPM_Sponsor_Offers::add_codes( $g2, "Q-1\nQ-2" );
WPCPM_Sponsor_Offers::set_state( $g2, 'live' );
ck( 'the title is stored as a member\'s post holds it', WPCPM_Sponsor_Offers::read( $g2 )['title'], $q_stored );
$GLOBALS['sent'] = array(); $GLOBALS['audit'] = array();
WPCPM_Sponsor_Claims::claim( $g2, $GLOBALS['users'][20] );
$low = array_map( static function ( $row ) { return array( $row[1], $row[3]['subject'], $row[3]['plain_subject'] ?? null, false !== strpos( $row[3]['body'], 'The offer "' . $GLOBALS['q_typed'] . '" has 1 code left' ) ); }, $GLOBALS['sent'] );
ck( 'below the threshold the member and the manager are mailed the title as typed, the subject marked plain text, and one code left is "1 code left"', $low, array( array( 5, '[WP Credits] ' . $q_typed . ': 1 code left', true, true ), array( 1, '[WP Credits] ' . $q_typed . ': 1 code left', true, true ) ) );
$GLOBALS['sent'] = array();
$problem = WPCPM_Sponsor_Claims::report_problem( $g2, $GLOBALS['users'][20] );
$p_mail  = isset( $GLOBALS['sent'][0][3] ) ? $GLOBALS['sent'][0][3] : array();
ck( 'a reported problem is mailed with the title as typed, the subject marked plain text', array( $problem, $p_mail['subject'] ?? null, $p_mail['plain_subject'] ?? null, isset( $p_mail['body'] ) && 0 === strpos( $p_mail['body'], 'Student One reports that their code for "' . $q_typed . '" (ending Q-1) did not work.' ) ), array( array( 'mailed' => 1 ), '[WP Credits] A code from ' . $q_typed . ' did not work', true, true ) );
// The audit row is not a mail. Its writer cleans the message as a text area and stores it as a
// post, where "<3 on hosting >" read back would be taken for a tag: it keeps the stored form, which
// every screen that prints it escapes as it is.
ck( 'the audit row keeps the title as stored', end( $GLOBALS['audit'] )['message'], 'A claimant reported a problem with their code for "' . $q_stored . '" (ending Q-1); 1 mail sent.' );
WPCPM_Sponsors_Index::patch( $G, array( 'manager' => $T ) );

echo "\n=== The usage CSV reads as typed ===\n";
// A CSV is plain text too: a spreadsheet shows `&lt;` as four characters. The writer it goes through
// already puts an apostrophe before a cell that starts like a formula (WPCPM_Institution_Export::cell(),
// pinned with "=SUM(1)" in bin/test-sponsor-offers.php), and no entity read back is a formula's first
// character.
$q_csv = WPCPM_Sponsor_Claims::csv( WPCPM_Sponsor_Claims::stats( $G ) );
ck( 'the offer\'s title is written as typed, with no entity in the file', array( false !== strpos( $q_csv, $q_typed . ',' ), preg_match( '/&(?:lt|gt|amp|quot|#0?39);/', $q_csv ) ), array( true, 0 ) );

echo "\n=== A claim whose second half could not be saved ===\n";
// The pool's ledger has the claim, the person's own copy does not: the code is theirs, and the next press gives it again.
$kept_said = array();
foreach ( array( 'codes' => 'ONLY-ONE', 'shared' => 'FOR-ALL' ) as $kept_kind => $kept_code ) {
	$kept = WPCPM_Sponsor_Offers::create( $G, array( 'title' => 'Half saved ' . $kept_kind, 'kind' => $kept_kind, 'text' => '', 'instructions' => '', 'url' => '', 'audience' => array(), 'low' => 0, 'expires' => '' ) );
	'codes' === $kept_kind ? WPCPM_Sponsor_Offers::add_codes( $kept, $kept_code ) : WPCPM_Sponsor_Codes::set_shared( $kept, $kept_code );
	WPCPM_Sponsor_Offers::set_state( $kept, 'live' );
	$GLOBALS['umeta_refused'] = WPCPM_Sponsor_Claims::META_CLAIMS;
	$kept_first = WPCPM_Sponsor_Claims::claim( $kept, $GLOBALS['users'][20] );
	unset( $GLOBALS['umeta_refused'] );
	$kept_mine  = isset( WPCPM_Sponsor_Claims::claims_of( 20 )[ $kept ] );
	$kept_again = WPCPM_Sponsor_Claims::claim( $kept, $GLOBALS['users'][20] );
	$kept_other = WPCPM_Sponsor_Claims::claim( $kept, $GLOBALS['users'][23] );
	$kept_said[ $kept_kind ] = array( $kept_first['code'], $kept_mine, is_wp_error( $kept_again ) ? $kept_again->get_error_code() : array( $kept_again['code'], $kept_again['new'] ), isset( WPCPM_Sponsor_Claims::claims_of( 20 )[ $kept ] ), count( array_filter( WPCPM_Sponsor_Codes::claims( $kept ), static function ( $row ) { return 20 === (int) $row['u']; } ) ), is_wp_error( $kept_other ) ? $kept_other->get_error_code() : $kept_other['code'] );
}
ck( 'the next press gives the same code again, writes it on the person and claims no second one; somebody else gets their own answer', $kept_said, array(
	'codes'  => array( 'ONLY-ONE', false, array( 'ONLY-ONE', false ), true, 1, 'wpcpm_claim_empty' ),
	'shared' => array( 'FOR-ALL', false, array( 'FOR-ALL', false ), true, 1, 'FOR-ALL' ),
) );
// An Administrator takes a half-saved claim back: it is on their list, so Void works on it as on a whole one.
$kept_void = array();
foreach ( array( 'codes', 'shared' ) as $kept_kind ) {
	$half = WPCPM_Sponsor_Offers::create( $G, array( 'title' => 'Half voided ' . $kept_kind, 'kind' => $kept_kind, 'text' => '', 'instructions' => '', 'url' => '', 'audience' => array(), 'low' => 0, 'expires' => '' ) );
	'codes' === $kept_kind ? WPCPM_Sponsor_Offers::add_codes( $half, "HALF-1\nHALF-2" ) : WPCPM_Sponsor_Codes::set_shared( $half, 'HALF' );
	WPCPM_Sponsor_Offers::set_state( $half, 'live' );
	$GLOBALS['umeta_refused'] = WPCPM_Sponsor_Claims::META_CLAIMS;
	WPCPM_Sponsor_Claims::claim( $half, $GLOBALS['users'][20] );
	unset( $GLOBALS['umeta_refused'] );
	$half_rows = count( $GLOBALS['audit'] );
	$half_done = WPCPM_Sponsor_Claims::void_claim( $half, 20, 1 );
	$half_next = WPCPM_Sponsor_Claims::claim( $half, $GLOBALS['users'][20] );
	$kept_void[ $kept_kind ] = array( $half_done, count( $GLOBALS['audit'] ) - $half_rows, $half_next['code'], $half_next['new'], WPCPM_Sponsor_Claims::void_claim( $half, 23, 1 ) );
}
ck( 'a half-saved claim is voided like any other, the log says so and the person claims anew; somebody with no claim has none to void', $kept_void, array( 'codes' => array( true, 1, 'HALF-2', true, false ), 'shared' => array( true, 1, 'HALF', true, false ) ) );
$kept_freed = WPCPM_Sponsor_Claims::void_claim( $kept, 20, 1 );
$kept_new   = WPCPM_Sponsor_Claims::claim( $kept, $GLOBALS['users'][20] );
ck( 'a claim taken back is not given again: the person claims anew', array( $kept_freed, $kept_new['new'], count( WPCPM_Sponsor_Codes::claims( $kept ) ) ), array( true, true, 3 ) );

// Two presses of one person at once, the first one's half saved: the second waits for the lock and finds its code.
$kept_two = array();
foreach ( array( 'codes', 'shared' ) as $kept_kind ) {
	$kept = WPCPM_Sponsor_Offers::create( $G, array( 'title' => 'Two presses ' . $kept_kind, 'kind' => $kept_kind, 'text' => '', 'instructions' => '', 'url' => '', 'audience' => array(), 'low' => 0, 'expires' => '' ) );
	'codes' === $kept_kind ? WPCPM_Sponsor_Offers::add_codes( $kept, "TWO-1\nTWO-2" ) : WPCPM_Sponsor_Codes::set_shared( $kept, 'TWO' );
	WPCPM_Sponsor_Offers::set_state( $kept, 'live' );
	$GLOBALS['before_add'] = array( WPCPM_Sponsor_Codes::LOCK_PREFIX . $kept, static function () use ( $kept ) {
		$GLOBALS['umeta_refused'] = WPCPM_Sponsor_Claims::META_CLAIMS;
		$GLOBALS['kept_inner']    = in_another_request( static function () use ( $kept ) { return WPCPM_Sponsor_Claims::claim( $kept, $GLOBALS['users'][20] ); } );
		unset( $GLOBALS['umeta_refused'] );
	} );
	$kept_outer = WPCPM_Sponsor_Claims::claim( $kept, $GLOBALS['users'][20] );
	$kept_two[ $kept_kind ] = array( $kept_outer['code'] === $GLOBALS['kept_inner']['code'], $kept_outer['new'], count( WPCPM_Sponsor_Codes::claims( $kept ) ), isset( WPCPM_Sponsor_Claims::claims_of( 20 )[ $kept ] ) );
}
ck( 'two presses at once, the first one half saved: one code and one claim', $kept_two, array( 'codes' => array( true, false, 1, true ), 'shared' => array( true, false, 1, true ) ) );
// The half-saved claim is taken back just before the next press takes the lock: the press gives nothing that was taken back.
$kept = WPCPM_Sponsor_Offers::create( $G, array( 'title' => 'Taken back', 'kind' => 'codes', 'text' => '', 'instructions' => '', 'url' => '', 'audience' => array(), 'low' => 0, 'expires' => '' ) );
WPCPM_Sponsor_Offers::add_codes( $kept, "BACK-1\nBACK-2" );
WPCPM_Sponsor_Offers::set_state( $kept, 'live' );
$GLOBALS['umeta_refused'] = WPCPM_Sponsor_Claims::META_CLAIMS;
WPCPM_Sponsor_Claims::claim( $kept, $GLOBALS['users'][20] );
unset( $GLOBALS['umeta_refused'] );
$GLOBALS['before_add'] = array( WPCPM_Sponsor_Codes::LOCK_PREFIX . $kept, static function () use ( $kept ) { WPCPM_Sponsor_Codes::void_index( $kept, 0 ); } );
$kept_back = WPCPM_Sponsor_Claims::claim( $kept, $GLOBALS['users'][20] );
$kept_next = WPCPM_Sponsor_Claims::claim( $kept, $GLOBALS['users'][20] );
ck( 'a half-saved claim taken back meanwhile is not given: the press is told to try again, and the next one claims anew', array( is_wp_error( $kept_back ) ? $kept_back->get_error_code() : $kept_back, $kept_next['code'], $kept_next['new'] ), array( 'wpcpm_claim_busy', 'BACK-2', true ) );

echo "\n=== How many people, and how many of them students ===\n";
// Mentors and the program team can claim too, so a page that counts claimants says how many of them are students.
$R = 'recSPONSOR0000019';
$GLOBALS['users'] += array(
	81 => new WP_User( 81, array( 'wpcpm_student' ), 'Example Student One', 'one@example.org' ),
	82 => new WP_User( 82, array( 'wpcpm_student' ), 'Example Student Two', 'two@example.org' ),
	83 => new WP_User( 83, array( 'subscriber' ), 'Example Graduate', 'graduate@example.org' ),
	84 => new WP_User( 84, array( 'wpcpm_mentor' ), 'Example Mentor', 'mentor@example.org' ),
	85 => new WP_User( 85, array( 'subscriber' ), 'Example Former Mentor', 'former@example.org' ),
	86 => new WP_User( 86, array( 'wpcpm_mentor' ), 'Example Mentor Who Studied', 'studied@example.org' ),
	87 => new WP_User( 87, array( 'wpcpm_student' ), 'Example Student Voided', 'voided@example.org' ),
);
$GLOBALS['program'] += array_fill_keys( array( 81, 82, 87 ), array( 'program' => 'In Sensei', 'is_past' => false ) );
$GLOBALS['has_card'] = array( 1, 81, 82, 83, 86, 87 );
/** An offer of $R whose ledger holds these claims: the person, the year of the claim, and whether it was taken back. */
function reached_offer( $title, array $claims ) {
	global $R;

	$offer = WPCPM_Sponsor_Offers::create( $R, array( 'title' => $title, 'kind' => 'shared', 'text' => '', 'instructions' => '', 'url' => '', 'audience' => array( 'mentors', 'managers' ), 'low' => 0, 'expires' => '' ) );
	$pool  = WPCPM_Sponsor_Codes::read( $offer );

	foreach ( $claims as $claim ) {
		$pool['claims'][] = array( 'u' => $claim[0], 'i' => WPCPM_Sponsor_Codes::SHARED_INDEX, 'at' => gmmktime( 12, 0, 0, 3, 5, $claim[1] ), 'v' => $claim[2] ?? 0 );
	}

	WPCPM_Sponsor_Codes::write( $offer, $pool );
}
$none_yet = WPCPM_Sponsor_Claims::reach( $R );
reached_offer( 'Example hosting', array( array( 81, 2026 ), array( 82, 2025 ), array( 84, 2026 ), array( 1, 2026 ), array( 87, 2026, 1 ) ) );
reached_offer( 'Example course', array( array( 81, 2026 ), array( 82, 2025 ), array( 83, 2025 ), array( 84, 2025 ), array( 85, 2025 ), array( 86, 2026 ), array( 404, 2025 ) ) );
ck( 'each person is counted once, however many offers they claimed; the students of the program, a graduate too, are counted among them, and a mentor, the program team and an account that is gone are people only; a claim taken back counts nobody', array( $none_yet, WPCPM_Sponsor_Claims::reach( $R ) ), array( array( 'people' => 0, 'students' => 0 ), array( 'people' => 8, 'students' => 3 ) ) );
ck( 'for one year, the same people as the Overview\'s figure counts', array( WPCPM_Sponsor_Claims::reach( $R, 2026 ), WPCPM_Sponsor_Claims::people_reached( $R ), WPCPM_Sponsor_Claims::reach( $R, 2025 ), WPCPM_Sponsor_Claims::people_reached( $R, 2025 ) ), array( array( 'people' => 4, 'students' => 1 ), 4, array( 'people' => 5, 'students' => 2 ), 5 ) );

echo "\n=== House rules ===\n";
$claims_src = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-sponsor-claims.php' );
ck( 'no em or en dash in the claims class', preg_match( '/\x{2013}|\x{2014}/u', $claims_src ), 0 );
ck( 'the second lookup is taken after the lock, not before it', strpos( $claims_src, 'WPCPM_Sponsor_Codes::lock( $offer[' ) < strrpos( $claims_src, "\$claims = self::claims_of( \$user->ID );" ), true );

printf( "\n%s (%d checks)\n", $fail ? "$fail FAILED" : 'ALL PASS', $checks );
exit( $fail ? 1 : 0 );
