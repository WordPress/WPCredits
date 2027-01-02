<?php
/**
 * "Tools from our sponsors": who may claim, on whose card the section is drawn, and what it
 * shows to whom (Phase S2, spec section 6.5 and the five clauses of 6.3).
 *
 * What is pinned here and why:
 *
 * - may_claim() clause by clause: a Graduate is refused, a Paused student allowed, a mentor only
 *   when the offer opens to mentors, a manager only when it opens to managers, a second claim
 *   refused, an empty pool refused, an expired or paused offer refused, a shared offer with
 *   nothing to share refused, and while the tiers' switch is on a student on a track with a
 *   partner refused any other sponsor's offer, before the pool is asked (1.114.0).
 * - The section is drawn on the person's own card and never on somebody else's view of it: the
 *   caller passes the viewer.
 * - The switches, the sort (sponsor name, then title), the empty-pool rule per viewer, "Your
 *   codes" listing a claim from an ended offer, and the claim form appearing only when
 *   may_claim() says yes.
 * - Where things sit on a card (1.116.4): a claimable offer's More information link and its
 *   button share one row; a claimed offer's card keeps its title and says the day it was claimed,
 *   nothing more of the offer's own, because the code and its Report a problem button sit
 *   together under Your codes, one row per code.
 * - The handlers flash on the viewer's own channel and send them back where they came from.
 * - A track's partners (1.114.0): while the tiers' switch is on, a student on a track with a
 *   partner that qualifies is offered that partner's live offers alone; a code claimed from anybody
 *   else before the link stays in "Your codes"; with the switch off, on a track with no partner, and
 *   on the mentors' list, every offer is offered as before.
 *
 * Run from the plugin root:  php bin/test-sponsor-tools.php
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
// Track key => the sponsor keys of its partners that qualify today; no track names one until the
// partners' checks do.
$GLOBALS['track_partners'] = array();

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
function sanitize_html_class( $c ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
// WordPress's own list separator (6.0 and later; the plugin requires 6.5): core's translatable ", ", counted, so a check
// can tell the plugin asked WordPress for it.
function wp_get_list_item_separator() { $GLOBALS['list_separator_asked'] = ( $GLOBALS['list_separator_asked'] ?? 0 ) + 1; return ', '; }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $url, $protocols = null ) { return preg_match( '#^https?://#i', (string) $url ) ? $url : ''; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( (string) $url, $component ); }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
// Core's two cleaners as 7.1.2 writes them, from the one copy the sponsor suites share
// (bin/stubs/cleaners.php). The Offers and interests classes this suite loads ask
// `WPCPM_Typed_Text::cleaner_loses()` of a typing, and a stand-in on `strip_tags()` would make it
// refuse what core keeps, "We <3 WordPress" among them.
require_once __DIR__ . '/stubs/cleaners.php';
require_once __DIR__ . '/stubs/parts-inventory.php';
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_title( $s ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $s ) ), '-' ); }
function sanitize_email( $e ) { return trim( (string) $e ); }
function is_email( $e ) { return (bool) filter_var( (string) $e, FILTER_VALIDATE_EMAIL ); }
function wp_unslash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function add_action( $h, $c, $p = 10, $n = 1 ) { $GLOBALS['actions'][] = $h; }
define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', 'test' );
function wp_script_is( $h, $l = 'enqueued' ) { return false; }
function wp_register_script( $h, $src, $deps = array(), $ver = false, $footer = false ) {}
function wp_enqueue_script( $h ) { $GLOBALS['enqueued'][] = $h; }
function register_post_type( $type, $args ) { $GLOBALS['post_types'][ $type ] = $args; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $changed = ! array_key_exists( $k, $GLOBALS['opts'] ) || $GLOBALS['opts'][ $k ] !== $v; $GLOBALS['opts'][ $k ] = $v; return $changed; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ], $GLOBALS['autoload'][ $k ] ); return true; }
function add_option( $k, $v, $deprecated = '', $autoload = 'yes' ) {
	if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; }
	$GLOBALS['opts'][ $k ] = $v; $GLOBALS['autoload'][ $k ] = ( 'yes' === $autoload || true === $autoload ); return true;
}
function get_user_meta( $id, $k, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; return true; }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }
function delete_metadata( $type, $id, $k, $v = '', $all = false ) { foreach ( $GLOBALS['umeta'] as $uid => $m ) { unset( $GLOBALS['umeta'][ $uid ][ $k ] ); } return true; }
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
// With `$GLOBALS['faithful_nonces']` set, as WordPress prints them: the nonce field with the id core gives it and the
// referer beside it, so a form drawn through `WPCPM_UI::nonce()` (the same name and value, no id) can be compared with
// today's field by field (UI shared parts, Task 16, the seam the Administrator Dashboard's suite has since Task 11).
function wp_nonce_field( $a = '', $n = '', $r = true, $e = true ) {
	if ( empty( $GLOBALS['faithful_nonces'] ) ) {
		echo '<input type="hidden" name="_wpnonce" value="nonce-' . esc_attr( $a ) . '" />';
		return;
	}
	echo '<input type="hidden" id="_wpnonce" name="_wpnonce" value="nonce-' . esc_attr( $a ) . '" />';
	if ( $r ) {
		wp_referer_field();
	}
}
function wp_referer_field( $display = true ) { $field = '<input type="hidden" name="_wp_http_referer" value="/student-report-card/" />'; if ( $display ) { echo $field; } return $field; }
function wp_create_nonce( $action = -1 ) { return 'nonce-' . $action; }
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
		if ( isset( $args['post_status'] ) && 'any' !== $args['post_status'] && $post->post_status !== $args['post_status'] ) { continue; }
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
// row only while its value is still the one the caller read.
class WPCPM_Test_DB {
	public $options = 'wp_options';
	public function update( $table, array $data, array $where ) {
		$name = (string) $where['option_name'];
		if ( ! array_key_exists( $name, $GLOBALS['opts'] ) || (string) $GLOBALS['opts'][ $name ] !== (string) $where['option_value'] ) { return 0; }
		$GLOBALS['opts'][ $name ] = $data['option_value'];
		return 1;
	}
}
$wpdb = new WPCPM_Test_DB();
function wp_cache_delete( $key, $group = '' ) { return true; }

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
/**
 * The track a status is on, as WPCPM_Program::track() maps the fixture's statuses; the rest are on
 * none. `course_status()` keeps the real contract in miniature: a track's status is its own course,
 * and a Pending graduation student's course is the one their account keeps, when it is a track's.
 */
class WPCPM_Program {
	public static function track( $status ) { return array( 'In Sensei' => '150h', 'In Sensei 50h' => '50h', 'Developer Track' => 'dev' )[ trim( (string) $status ) ] ?? ''; }
	public static function course_status( $status, $user_id = 0 ) {
		$status = trim( (string) $status );
		if ( '' !== self::track( $status ) ) { return $status; }
		if ( 'Pending graduation' !== $status || (int) $user_id < 1 ) { return ''; }
		$kept = trim( (string) get_user_meta( (int) $user_id, 'wpcpm_student_course', true ) );
		return '' !== self::track( $kept ) ? $kept : '';
	}
}
/**
 * A track's partners that qualify today, as WPCPM_Track_Partners::for_track() answers them, over
 * $GLOBALS['track_partners']. Which partners qualify, and on which day, is bin/test-track-partners.php's
 * to pin; the Tools section reads each one's record and nothing else.
 */
class WPCPM_Track_Partners {
	public static function for_track( $key, $today = '' ) {
		$out = array();
		foreach ( $GLOBALS['track_partners'][ (string) $key ] ?? array() as $record ) { $out[] = array( 'record' => $record, 'name' => 'A partner', 'website' => '', 'logo' => '' ); }
		return $out;
	}
}
class WPCPM_Students_Dashboard { public static function page_url() { return 'https://example.test/student-report-card/'; } }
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

/**
 * A stub: records each call and prints the marker render_offer() looks for, so this suite
 * proves the call site without loading the real class and dragging in its own dependencies (S3).
 */
class WPCPM_Sponsor_Posts {
	public static $calls = array();
	public static function render_tools( $record, $viewer, $name ) { self::$calls[] = array( $record, $name ); echo '<div class="wpcpm-tools__posts"></div>'; }
	// The guides the real class lists under a sponsor's first offer, as data: the shared parts draw them as the row's
	// facts (UI shared parts, Task 16). Recorded as render_tools() records its calls.
	public static function tools_posts( $record, $viewer ) { self::$calls[] = array( $record, 'tools_posts' ); return $GLOBALS['tools_posts'][ (string) $record ] ?? array(); }
}
// The shell every outcome is printed through, toned, announced and focused (1.123.58, SPA-16).
require_once __DIR__ . '/../includes/class-wpcpm-dashboard-card.php';
// The surface switch and the shared parts the Administrator Dashboard draws the section with (UI shared parts, Task 16).
require_once __DIR__ . '/../includes/class-wpcpm-ui.php';
require_once __DIR__ . '/../includes/class-wpcpm-tools-page.php';
require_once __DIR__ . '/../includes/class-wpcpm-playground-page.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-sponsor-tools.php';

// Nobody is signed in while the fixture is written: the index stamps each write with the current user's id, read
// before any check sets one (Task 16 fix round 1: it was read undefined, and PHP warned twice at load).
$GLOBALS['uid'] = 0;
// The fixture: two Approved sponsors, a manager, a member of each, and the people who claim.
// 1.111.0: the manager is a site user id now, not a Team Members record.
$A = 'recSPONSOR0000001'; $B = 'recSPONSOR0000002';
WPCPM_Sponsors_Index::write( array(
	$A => array( 'name' => 'Mango Example', 'status' => 'Approved', 'website' => 'https://plugins.mango-example.com/', 'contact_person' => 'Rep One', 'contact_email' => 'administrator@example.test', 'product_type' => 'Plugin', 'offer' => 'One year of the premium plugin', 'instructions' => 'Enter the code at checkout.', 'more_info' => 'https://plugins.mango-example.com/wpcredits', 'coupon_link' => 'https://docs.google.com/spreadsheets/d/abc/edit', 'manager' => '1', 'mentors' => array() ),
	$B => array( 'name' => 'Cirrus Example', 'status' => 'Approved', 'website' => 'https://cirrus-example.example/', 'contact_person' => 'Rep Two', 'contact_email' => 'administrator@example.test', 'product_type' => 'Hosting', 'offer' => 'A year of hosting', 'instructions' => 'Use the link.', 'more_info' => '', 'coupon_link' => 'https://cirrus-example.example/checkout?code=WPCREDITS', 'manager' => '', 'mentors' => array() ),
), time() );
$GLOBALS['settings'] = array( 'offer_low_stock' => 10, 'student_statuses' => array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Paused', 'Pending graduation' ), 'past_statuses' => array( 'Graduate', 'Dropped out' ), 'tools_students' => true, 'tools_mentors' => false );
$GLOBALS['users'] = array(
	1  => new WP_User( 1, array( 'administrator' ), 'Manager', 'administrator@example.test' ),
	5  => new WP_User( 5, array( 'wpcpm_sponsor' ), 'Rep One', 'administrator@example.test' ),
	6  => new WP_User( 6, array( 'wpcpm_sponsor' ), 'Rep Two', 'administrator@example.test' ),
	20 => new WP_User( 20, array( 'wpcpm_student' ), 'Student Current', 'administrator@example.test' ),
	21 => new WP_User( 21, array( 'wpcpm_student' ), 'Student Graduate', 'administrator@example.test' ),
	22 => new WP_User( 22, array( 'wpcpm_student' ), 'Student Paused', 'administrator@example.test' ),
	23 => new WP_User( 23, array( 'wpcpm_student' ), 'Student Second', 'administrator@example.test' ),
	30 => new WP_User( 30, array( 'wpcpm_mentor' ), 'Mentor One', 'administrator@example.test' ),
	31 => new WP_User( 31, array( 'wpcpm_student' ), 'Student Unsynced', 'administrator@example.test' ),
);
$GLOBALS['manage'] = array( 1 );
$GLOBALS['umeta'][5] = array( WPCPM_Sponsor_Members::META_RECORD_ID => $A, WPCPM_Sponsor_Members::META_ACTIVE => 1 );
$GLOBALS['umeta'][6] = array( WPCPM_Sponsor_Members::META_RECORD_ID => $B, WPCPM_Sponsor_Members::META_ACTIVE => 1 );
// The shape the students sync writes (`WPCPM_Students_Sync`, the `students` rows): the status under
// `program`, with `is_past` beside it. There is no `status` key in that cache, and a stand-in that
// carried one hid that the gate read a key the sync never writes (25 September 2026).
$GLOBALS['program'] = array( 20 => array( 'program' => 'In Sensei', 'is_past' => false ), 21 => array( 'program' => 'Graduate', 'is_past' => true ), 22 => array( 'program' => 'Paused', 'is_past' => false ), 23 => array( 'program' => 'Developer Track', 'is_past' => false ) );
$GLOBALS['uid'] = 5; $GLOBALS['nonce_ok'] = true; $GLOBALS['patched'] = array(); $GLOBALS['sent'] = array(); $GLOBALS['audit'] = array(); $GLOBALS['buckets'] = array(); $GLOBALS['now'] = gmmktime( 12, 0, 0, 9, 5, 2026 );

function post( array $fields, $action ) { $_POST = $fields; $GLOBALS['left'] = null; $GLOBALS['redirected'] = null; try { call_user_func( $action ); } catch ( WPCPM_Test_Redirect $e ) { return $GLOBALS['left'] ?? array( 'redirect', $GLOBALS['redirected'] ); } catch ( WPCPM_Test_Die $e ) { return array( 'die', $e->getMessage() ); } return array( 'fell-through' ); }
function card( $class, $record, $context ) { ob_start(); call_user_func( array( $class, 'render' ), $record, $context ); return ob_get_clean(); }
/** Every string and key of a nested array, flattened, for the privacy walks. */
function walk( $value, &$out, $key = '' ) { if ( is_array( $value ) ) { foreach ( $value as $k => $v ) { $out['keys'][] = (string) $k; walk( $v, $out, $k ); } } elseif ( is_string( $value ) ) { $out['values'][] = $value; } }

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

// The offers: A is a pool for students, B a shared link for students, C a pool open to mentors
// too, D an ended pool user 20 claimed from, E a pool whose last day has passed, F open to
// managers. All live except D and E.
$GLOBALS['uid'] = 5;
// A's offer is seeded with the text, the instructions and the More information link its sponsor
// carried before the record moved onto the site, handed to seed() as its legacy fields:
// the card checks below read all three.
$a1 = WPCPM_Sponsor_Offers::seed( $A, array( 'offer' => 'One year of the premium plugin', 'instructions' => 'Enter the code at checkout.', 'more_info' => 'https://plugins.mango-example.com/wpcredits' ) );
WPCPM_Sponsor_Offers::add_codes( $a1, "A-1\nA-2\nA-3" );
WPCPM_Sponsor_Offers::set_state( $a1, 'live' );
$b1 = WPCPM_Sponsor_Offers::seed( $B );
// 1.111.0: coupon_link left the row's shape the instant it is stored, so seed() can no longer
// read a link back from the store to decide "shared" for a sponsor coming through it (it always
// seeds a pool now, same as A's). A manager turning B's offer into a shared one from the Offers
// card is simulated directly, the way the rest of this suite's shared-offer coverage needs it.
update_post_meta( $b1, WPCPM_Sponsor_Offers::META_KIND, WPCPM_Sponsor_Offers::KIND_SHARED );
WPCPM_Sponsor_Codes::set_shared( $b1, 'https://cirrus-example.example/checkout?code=WPCREDITS' );
WPCPM_Sponsor_Offers::set_state( $b1, 'live' );
$mk = static function ( $record, $title, array $audience, $codes, $state, $expires = '' ) {
	$id = WPCPM_Sponsor_Offers::create( $record, array( 'title' => $title, 'kind' => 'codes', 'text' => 'What you get', 'instructions' => 'How', 'url' => '', 'audience' => $audience, 'low' => 10, 'expires' => $expires ) );
	WPCPM_Sponsor_Offers::add_codes( $id, $codes );
	if ( 'draft' !== $state ) { WPCPM_Sponsor_Offers::set_state( $id, 'live' ); }
	if ( 'ended' === $state ) { WPCPM_Sponsor_Offers::set_state( $id, 'ended' ); }
	return $id;
};
$c1 = $mk( $A, 'For mentors too', array( 'mentors' ), "C-1\nC-2", 'live' );
$d1 = $mk( $A, 'Old offer', array(), 'D-1', 'live' );
WPCPM_Sponsor_Claims::claim( $d1, $GLOBALS['users'][20] );
WPCPM_Sponsor_Offers::set_state( $d1, 'ended' );
$e1 = $mk( $A, 'Expired', array(), 'E-1', 'live', '2020-01-01' );
$f1 = $mk( $B, 'For the program team', array( 'managers' ), 'F-1', 'live' );
$offer = static function ( $id ) { return WPCPM_Sponsor_Offers::read( $id ); };

echo "=== Who is who ===\n";
ck( 'a manager is a manager whatever else the account holds', WPCPM_Sponsor_Tools::kind_of( $GLOBALS['users'][1] ), 'managers' );
ck( 'a student whose status is current is a student', WPCPM_Sponsor_Tools::kind_of( $GLOBALS['users'][20] ), 'students' );
ck( 'a Paused student is current', WPCPM_Sponsor_Tools::is_current_student( $GLOBALS['users'][22] ), true );
ck( 'a Graduate is not', WPCPM_Sponsor_Tools::is_current_student( $GLOBALS['users'][21] ), false );
ck( 'and neither is a student the sync has not reached', WPCPM_Sponsor_Tools::is_current_student( $GLOBALS['users'][31] ), false );
ck( 'a mentor is a mentor', WPCPM_Sponsor_Tools::kind_of( $GLOBALS['users'][30] ), 'mentors' );
ck( 'a graduate is nobody here', WPCPM_Sponsor_Tools::kind_of( $GLOBALS['users'][21] ), '' );
// The reader and the writer agree on the key: the sync stores a student's status under `program`
// (`'program' => $status` in its students rows), and this class reads that key and no `status` one.
$tools_src = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-sponsor-tools.php' );
$sync_src  = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-students-sync.php' );
ck( 'the gate reads the status under the key the students sync writes it to', array( false !== strpos( $sync_src, "'program'        => \$status," ), false !== strpos( $tools_src, "\$program['program']" ), strpos( $tools_src, "\$program['status']" ) ), array( true, true, false ) );

echo "\n=== may_claim(), clause by clause ===\n";
ck( '1. a current student may claim a live offer', WPCPM_Sponsor_Tools::may_claim( $GLOBALS['users'][20], $offer( $a1 ) ), true );
ck( '2. a Graduate may not', WPCPM_Sponsor_Tools::may_claim( $GLOBALS['users'][21], $offer( $a1 ) ), false );
ck( '2. a Paused student may', WPCPM_Sponsor_Tools::may_claim( $GLOBALS['users'][22], $offer( $a1 ) ), true );
ck( '2. a mentor may not claim an offer for students only', WPCPM_Sponsor_Tools::may_claim( $GLOBALS['users'][30], $offer( $a1 ) ), false );
// Clause 3 is the section's own switch, and this fixture starts with the mentors one off, so a
// mentor is refused whatever the offer's audience says until it is on (FOFFR-2).
$GLOBALS['settings']['tools_mentors'] = true;
ck( '2. but may when the offer opens to mentors', WPCPM_Sponsor_Tools::may_claim( $GLOBALS['users'][30], $offer( $c1 ) ), true );
$GLOBALS['settings']['tools_mentors'] = false;
ck( '2. a manager may not claim an offer for students', WPCPM_Sponsor_Tools::may_claim( $GLOBALS['users'][1], $offer( $a1 ) ), false );
ck( '2. but may when the offer opens to managers', WPCPM_Sponsor_Tools::may_claim( $GLOBALS['users'][1], $offer( $f1 ) ), true );
ck( '1. an offer past its last day is closed', WPCPM_Sponsor_Tools::may_claim( $GLOBALS['users'][20], $offer( $e1 ) ), false );
$paused = $offer( $a1 );
$paused['state'] = 'paused';
ck( '1. and so is a paused one', WPCPM_Sponsor_Tools::may_claim( $GLOBALS['users'][20], $paused ), false );
ck( '3. a second claim is refused', WPCPM_Sponsor_Tools::may_claim( $GLOBALS['users'][20], $offer( $d1 ) ), false );
$empty = $mk( $A, 'Empty', array(), 'X-1', 'live' );
WPCPM_Sponsor_Claims::claim( $empty, $GLOBALS['users'][23] );
ck( '4. an empty pool is refused', WPCPM_Sponsor_Tools::may_claim( $GLOBALS['users'][20], $offer( $empty ) ), false );
WPCPM_Sponsor_Codes::set_shared( $b1, '' );
ck( '5. a shared offer with nothing to share is refused', WPCPM_Sponsor_Tools::may_claim( $GLOBALS['users'][20], $offer( $b1 ) ), false );
WPCPM_Sponsor_Codes::set_shared( $b1, 'https://cirrus-example.example/checkout?code=WPCREDITS' );
ck( 'and nobody at all may claim', WPCPM_Sponsor_Tools::may_claim( new WP_User( 0 ), $offer( $a1 ) ), false );

echo "\n=== may_claim_reason(): which clause said no ===\n";
ck( 'a current student on the live pool has nothing against them', WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][20], $offer( $a1 ) ), '' );
ck( 'an offer past its last day is closed', WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][20], $offer( $e1 ) ), 'closed' );
// The ended offer user 20 holds fails clause 1 before clause 3 is reached, so it reads as
// closed, not claimed: the clauses answer in may_claim()'s own order.
ck( 'and so is the ended one, before the claim on it is even looked at', WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][20], $offer( $d1 ) ), 'closed' );
ck( 'a Graduate is the wrong kind of account', WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][21], $offer( $a1 ) ), 'kind' );
ck( 'a live offer the person already holds is claimed', WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][23], $offer( $empty ) ), 'claimed' );
ck( 'a pool with nothing left is empty, which is not about them', WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][20], $offer( $empty ) ), 'empty' );
WPCPM_Sponsor_Codes::set_shared( $b1, '' );
ck( 'and a shared offer with nothing to show is unshared', WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][20], $offer( $b1 ) ), 'unshared' );
WPCPM_Sponsor_Codes::set_shared( $b1, 'https://cirrus-example.example/checkout?code=WPCREDITS' );

echo "\n=== The section on a student's own card ===\n";
function has_line( $html, $line ) { return false !== strpos( (string) $html, $line ); }
function section( $audience, $uid ) { $GLOBALS['uid'] = $uid; ob_start(); WPCPM_Sponsor_Tools::render( $audience, $GLOBALS['users'][ $uid ] ); return ob_get_clean(); }
/** One offer's card out of a section, found by its title: from its `<li>` to the `</div></li>` that closes it; '' when no card has that title. */
function offer_card( $html, $title ) {
	foreach ( array_slice( explode( '<li class="wpcpm-tools__offer">', $html ), 1 ) as $chunk ) {
		if ( false !== strpos( $chunk, '<h4 class="wpcpm-tools__title">' . $title . '</h4>' ) ) { return '<li class="wpcpm-tools__offer">' . substr( $chunk, 0, strpos( $chunk, '</div></li>' ) + strlen( '</div></li>' ) ); }
	}
	return '';
}
/** The Your codes list, item by item (what is between its `<li>` and `</li>`), keyed by the code each item holds. */
function code_items( $html ) {
	$items = array();
	$start = strpos( $html, '<ul class="wpcpm-tools__codes">' );
	if ( false === $start ) { return $items; }
	foreach ( array_slice( explode( '<li>', substr( $html, $start, strpos( $html, '</ul>', $start ) - $start ) ), 1 ) as $item ) {
		$item = substr( $item, 0, (int) strpos( $item, '</li>' ) );
		$items[ preg_match( '/class="wpcpm-tools__code"[^>]*>([^<]*)</', $item, $m ) ? $m[1] : '' ] = $item;
	}
	return $items;
}
$html = section( 'students', 20 );
ck( 'it is a student section with the anchor and the heading', array( false !== strpos( $html, '<section class="wpcpm-student__section wpcpm-tools" id="wpcpm-tools">' ), false !== strpos( $html, 'Tools from our sponsors' ) ), array( true, true ) );
$pos = static function ( $id ) use ( $html ) { return strpos( $html, 'name="wpcpm_offer" value="' . $id . '"' ); };
ck( 'the live offers open to students are listed, sorted by sponsor name then title', false !== $pos( $b1 ) && $pos( $b1 ) < $pos( $f1 ) && $pos( $f1 ) < $pos( $c1 ) && $pos( $c1 ) < $pos( $a1 ), true );
ck( 'an offer that also opens to mentors, or to the program team, is still open to students', array( false !== $pos( $c1 ), false !== $pos( $f1 ) ), array( true, true ) );
// Looked for as cards, by title: the ended offer's code is listed under Your codes, and since
// 1.116.4 its row carries a problem form naming that offer, which is not a card for it.
ck( 'nor an expired one, nor the ended one, nor the empty one', array( strpos( $html, 'Expired' ), offer_card( $html, 'Old offer' ), offer_card( $html, 'Empty' ), strpos( $html, 'name="wpcpm_offer" value="' . $empty . '"' ) ), array( false, '', '', false ) );
// The offer's fifth state, dormant, the program's (1.112.0): a program-made move, not a
// sponsor's, but Tools must still treat it the way it treats ended or expired - offered to
// nobody - while a claim already standing on it is untouched. User 23 claims it: 20 is the
// count checks' own fixture further down, and this must not move what they count. Nothing puts an
// offer to dormant since no tier caps live offers (1.123.23 took the move out), so it is parked
// here as the daily run parked one before 1.123.18.
$dorm_t = $mk( $A, 'Dormant test offer', array(), 'DORM-1', 'live' );
WPCPM_Sponsor_Claims::claim( $dorm_t, $GLOBALS['users'][23] );
update_post_meta( $dorm_t, WPCPM_Sponsor_Offers::META_STATE, WPCPM_Sponsor_Offers::STATE_DORMANT );
$dorm_html = section( 'students', 23 );
// Looked for as a card and a claim form, as the ended offer above is: the one form that names it is
// the problem form in its code's row under Your codes, since 1.116.4.
$dorm_items = code_items( $dorm_html );
ck( 'a dormant offer is offered to nobody, no card and no claim form, and a claim already made on it keeps its code under Your codes, whose problem form is the one form naming the offer',
	array( offer_card( $dorm_html, 'Dormant test offer' ), strpos( $dorm_html, 'nonce-' . WPCPM_Sponsor_Tools::ACTION_CLAIM . '_' . $dorm_t ), false !== strpos( $dorm_html, 'Your codes' ), false !== strpos( $dorm_html, '>DORM-1<' ), substr_count( $dorm_html, 'name="wpcpm_offer" value="' . $dorm_t . '"' ), isset( $dorm_items['DORM-1'] ) ? substr_count( $dorm_items['DORM-1'], 'name="wpcpm_offer" value="' . $dorm_t . '"' ) : 0 ),
	array( '', false, true, true, 1, 1 ) );
$GLOBALS['uid'] = 20; // section() left the acting user at 23; everything below expects 20, as section( 'students', 20 ) above left it.
ck( 'each open offer carries a claim form with its nonce, and no code', array( substr_count( $html, 'name="action" value="' . WPCPM_Sponsor_Tools::ACTION_CLAIM . '"' ), false !== strpos( $html, 'nonce-' . WPCPM_Sponsor_Tools::ACTION_CLAIM . '_' . $a1 ), strpos( $html, 'A-1' ) ), array( 4, true, false ) );
ck( 'the sponsor logo, name and website are drawn', array( false !== strpos( $html, 'wpcpm-tools__logo' ), false !== strpos( $html, 'https://plugins.mango-example.com/' ) ), array( true, true ) );
ck( '"Your codes" lists the claim from the ended offer, with the code', array( false !== strpos( $html, 'Your codes' ), false !== strpos( $html, 'Old offer' ), false !== strpos( $html, '>D-1<' ) ), array( true, true, true ) );
// Get my code sits beside More information: one row, the link first and the button after it,
// in the place the link has always had, under the instructions and above the sponsor's guides.
// The link's paragraph and the form are the markup they were, inside the row.
$mango  = offer_card( $html, 'Mango Example' );
$cirrus = offer_card( $html, 'Cirrus Example' );
$guided = offer_card( $html, 'For mentors too' );
ck( 'a claimable offer with a link prints one row: the More information link, then its claim form', array( false !== strpos( $mango, '<div class="wpcpm-tools__actions"><p class="wpcpm-tools__more"><a href="https://plugins.mango-example.com/wpcredits" rel="external noopener">More information</a></p><form method="post" action="https://example.test/wp-admin/admin-post.php" class="wpcpm-tools__form" data-wpcpm-once data-wpcpm-busy="Getting your code">' ), false !== strpos( $mango, '>Get my code</button></form></div>' ), substr_count( $mango, 'wpcpm-tools__more' ), substr_count( $mango, '<form ' ) ), array( true, true, 1, 1 ) );
ck( 'one with no link prints the row with its form alone', array( false !== strpos( $cirrus, '<div class="wpcpm-tools__actions"><form method="post"' ), false !== strpos( $cirrus, '>Show me the code</button></form></div>' ), strpos( $cirrus, 'wpcpm-tools__more' ) ), array( true, true, false ) );
ck( 'and the row sits under the instructions and above the sponsor\'s guides', array( strpos( $guided, '<p class="wpcpm-tools__instructions">How</p><div class="wpcpm-tools__actions">' ) > 0, strpos( $guided, '</form></div><div class="wpcpm-tools__posts"></div>' ) > 0 ), array( true, true ) );

// S3: Mango Example already has two live offers open to students (a1, c1). Cirrus Example's two are
// paused for this one render only, so the student sees a single sponsor with two offers,
// proving "once per sponsor", not "once per offer"; resumed right after, since the mentors
// and managers checks below expect both sponsors' offers live again.
WPCPM_Sponsor_Offers::set_state( $b1, 'paused' );
WPCPM_Sponsor_Offers::set_state( $f1, 'paused' );
WPCPM_Sponsor_Posts::$calls = array();
ob_start(); WPCPM_Sponsor_Tools::render( WPCPM_Sponsor_Tools::AUDIENCE_STUDENTS, $GLOBALS['users'][20] ); $tools_html = ob_get_clean();
ck( 'guides are listed once per sponsor, inside its first offer', array( count( WPCPM_Sponsor_Posts::$calls ), substr_count( $tools_html, '<div class="wpcpm-tools__posts"></div>' ), strpos( $tools_html, '<div class="wpcpm-tools__posts"></div>' ) < strpos( $tools_html, '<li class="wpcpm-tools__offer">', strpos( $tools_html, '<li class="wpcpm-tools__offer">' ) + 1 ) ), array( 1, 1, true ) );
ck( 'the call names the company the offer printed', WPCPM_Sponsor_Posts::$calls[0][1], 'Mango Example' );
WPCPM_Sponsor_Offers::set_state( $b1, 'live' );
WPCPM_Sponsor_Offers::set_state( $f1, 'live' );

$_POST = array( 'wpcpm_offer' => $a1 );
$GLOBALS['referer'] = 'https://example.test/student-report-card/';
$r = post( $_POST, array( 'WPCPM_Sponsor_Tools', 'handle_claim' ) );
ck( 'claiming flashes on the viewer\'s own channel and returns them to the page they were on, at the section', array( $r, WPCPM_Flash::take( WPCPM_Sponsor_Tools::FLASH, 20 ) ), array( array( 'redirect', 'https://example.test/student-report-card/#wpcpm-tools' ), array( 'status' => 'claimed' ) ) );
WPCPM_Flash::set( WPCPM_Sponsor_Tools::FLASH, array( 'status' => 'claimed' ), 20 );
$html = section( 'students', 20 );
// The code claimed is shown once, under Your codes, and no longer on the offer's card as well.
$mine = code_items( $html );
ck( 'the flash prints once with its tone, and the code claimed shows under Your codes, selectable, with the date and a problem form', array( false !== strpos( $html, 'wpcpm-dashboard__message--success' ), 1 === preg_match( '#<button type="button" class="wpcpm-tools__code" data-wpcpm-select id="wpcpm-tools-code-' . $a1 . '" aria-describedby="wpcpm-tools-code-hint">A-1</button> <button type="button" class="[^"]*" data-wpcpm-copy="\#wpcpm-tools-code-' . $a1 . '"(?:(?!</button>).)*</button> <span class="wpcpm-copy__status" role="status" aria-live="polite"></span> <span class="wpcpm-tools__when">' . gmdate( 'F j, Y', (int) WPCPM_Sponsor_Claims::claims_of( 20 )[ $a1 ]['at'] ) . '</span>#', $mine['A-1'] ?? '' ), false !== strpos( $mine['A-1'] ?? '', 'name="action" value="' . WPCPM_Sponsor_Tools::ACTION_PROBLEM . '"' ), substr_count( $html, 'name="action" value="' . WPCPM_Sponsor_Tools::ACTION_CLAIM . '"' ) ), array( true, true, true, 3 ) );
// FFRNT-6: a focusable block with no role and no name was announced as ordinary text, and the
// Enter and Space behavior forms.js gives it was undiscoverable. Every code the section prints
// is a button that names itself and points at the one hint that says what pressing it does. Its
// own visible text, the code, is the accessible name:
// an aria-label of "Select your code" would replace that name outright and fail WCAG 2.5.3, so
// the button carries no aria-label at all, only the aria-describedby that adds the hint. Each code
// prints once, under Your codes (1.116.4), so there is one button for each of the two codes held.
ck( 'every code is a button that names itself and points at the section\'s one hint', array( count( $mine ), substr_count( $html, '<button type="button" class="wpcpm-tools__code"' ), substr_count( $html, 'aria-label=' ), substr_count( $html, 'aria-describedby="wpcpm-tools-code-hint"' ), substr_count( $html, 'id="wpcpm-tools-code-hint"' ), strpos( $html, 'tabindex="0"' ) ), array( 2, 2, 0, 2, 1, false ) );
// Review suggestion 4: the hint is about pressing a button, so a viewer whose only claim is a
// checkout link, which renders as an anchor, must not be told to press one. The Paused student
// has claimed nothing yet; giving them only the shared (link) offer proves the negative case,
// and user 20 above, whose claims are all plain codes, already proves the positive one.
WPCPM_Sponsor_Claims::claim( $b1, $GLOBALS['users'][22] );
$link_only = section( 'students', 22 );
ck( 'a viewer whose only claim is a checkout link gets no hint about pressing a button', array( false !== strpos( $link_only, 'wpcpm-tools-code-hint' ), false !== strpos( $link_only, '<a class="wpcpm-tools__code"' ) ), array( false, true ) );
ck( 'and the flash is gone the second time', strpos( section( 'students', 20 ), 'wpcpm-dashboard__message' ), false );
$r = post( array( 'wpcpm_offer' => $a1 ), array( 'WPCPM_Sponsor_Tools', 'handle_claim' ) );
ck( 'claiming again is told so, not given another code', array( WPCPM_Flash::take( WPCPM_Sponsor_Tools::FLASH, 20 )['status'], WPCPM_Sponsor_Codes::counts( $a1 )['claimed'] ), array( 'claimed-again', 1 ) );
$GLOBALS['uid'] = 21;
$r = post( array( 'wpcpm_offer' => $a1 ), array( 'WPCPM_Sponsor_Tools', 'handle_claim' ) );
ck( 'a Graduate pressing by hand is refused, with nothing taken', array( WPCPM_Flash::take( WPCPM_Sponsor_Tools::FLASH, 21 )['status'], WPCPM_Sponsor_Codes::counts( $a1 )['claimed'] ), array( 'claim-refused', 1 ) );
$GLOBALS['uid'] = 0;
ck( 'a logged-out press is refused', post( array( 'wpcpm_offer' => $a1 ), array( 'WPCPM_Sponsor_Tools', 'handle_claim' ) )[0], 'redirect' );
$GLOBALS['nonce_ok'] = false;
ck( 'a bad nonce dies', post( array( 'wpcpm_offer' => $a1 ), array( 'WPCPM_Sponsor_Tools', 'handle_claim' ) )[0], 'die' );
$GLOBALS['nonce_ok'] = true;
$GLOBALS['uid'] = 20;
$GLOBALS['sent'] = array();
post( array( 'wpcpm_offer' => $a1 ), array( 'WPCPM_Sponsor_Tools', 'handle_problem' ) );
ck( 'reporting a problem thanks the person and mails the manager', array( WPCPM_Flash::take( WPCPM_Sponsor_Tools::FLASH, 20 )['status'], $GLOBALS['sent'][0][2] ), array( 'problem-sent', 'claim-problem' ) );
post( array( 'wpcpm_offer' => $a1 ), array( 'WPCPM_Sponsor_Tools', 'handle_problem' ) );
post( array( 'wpcpm_offer' => $a1 ), array( 'WPCPM_Sponsor_Tools', 'handle_problem' ) );
post( array( 'wpcpm_offer' => $a1 ), array( 'WPCPM_Sponsor_Tools', 'handle_problem' ) );
ck( 'three reports a day, and the fourth press is told the limit', WPCPM_Flash::take( WPCPM_Sponsor_Tools::FLASH, 20 )['status'], 'problem-limit' );
post( array( 'wpcpm_offer' => $empty ), array( 'WPCPM_Sponsor_Tools', 'handle_claim' ) );
ck( 'a pool that emptied since the page was drawn says so, not "not open to your account"', WPCPM_Flash::take( WPCPM_Sponsor_Tools::FLASH, 20 )['status'], 'tool-empty' );
$GLOBALS['referer'] = false;
$r = post( array( 'wpcpm_offer' => $c1 ), array( 'WPCPM_Sponsor_Tools', 'handle_claim' ) );
ck( 'without a referer the person lands on the site front page, at the section', $r, array( 'redirect', 'https://example.test/#wpcpm-tools' ) );

echo "\n=== A claimed offer's card, and each code's row under Your codes ===\n";
// User 20 now holds three codes: D-1 from the ended offer, A-1, and C-1 from the press above. A-1's
// claim is dated a day that is not the fixture's today, so the card is seen to print the claim's
// own day and not the day it is drawn.
$held = WPCPM_Sponsor_Claims::claims_of( 20 );
$held[ $a1 ]['at'] = gmmktime( 9, 30, 0, 9, 25, 2026 );
update_user_meta( 20, WPCPM_Sponsor_Claims::META_CLAIMS, $held );
$html  = section( 'students', 20 );
$mango = offer_card( $html, 'Mango Example' );
$first = offer_card( $html, 'For mentors too' );
ck( 'a claimed offer\'s card holds its title and the day it was claimed, and none of the offer\'s text, instructions, link, code or problem form', array( false !== strpos( $mango, '<h4 class="wpcpm-tools__title">Mango Example</h4>' ), false !== strpos( $mango, '<p class="wpcpm-tools__claimed">Claimed September 25, 2026. Your code is below, under Your codes.</p></div></li>' ), strpos( $mango, 'wpcpm-tools__text' ), strpos( $mango, 'wpcpm-tools__instructions' ), strpos( $mango, 'wpcpm-tools__more' ), strpos( $mango, 'wpcpm-tools__code' ), strpos( $mango, 'wpcpm-tools__form--problem' ) ), array( true, true, false, false, false, false, false ) );
// Guides are the sponsor's, not the offer's: C-1's offer leads its sponsor in this list, so it
// carries them, claimed or not, above the line that says when.
ck( 'while the sponsor\'s guides still print on a claimed card that leads its sponsor, above that line', array( substr_count( $first, '<div class="wpcpm-tools__posts"></div>' ), strpos( $first, '<div class="wpcpm-tools__posts"></div><p class="wpcpm-tools__claimed">Claimed ' ) > 0, strpos( $first, 'wpcpm-tools__text' ) ), array( 1, true, false ) );
ck( 'a claimed offer prints no row and no form: nothing on its card is left to press', array( strpos( $mango, 'wpcpm-tools__actions' ), strpos( $first, 'wpcpm-tools__actions' ), strpos( $mango, '<form' ), strpos( $first, '<form' ) ), array( false, false, false, false ) );
// The code and its problem button belong together, so each row under Your codes carries the form
// for its own offer, the ended offer's too, whose card is gone from the list above.
$items = code_items( $html );
$rows  = array();
foreach ( array( 'A-1' => $a1, 'C-1' => $c1, 'D-1' => $d1 ) as $code => $id ) {
	$item          = $items[ $code ] ?? '';
	$when          = '<span class="wpcpm-tools__when">' . gmdate( 'F j, Y', (int) WPCPM_Sponsor_Claims::claims_of( 20 )[ $id ]['at'] ) . '</span>';
	$rows[ $code ] = array( strpos( $item, '>' . $code . '</button>' ) < strpos( $item, $when ) && strpos( $item, $when ) < strpos( $item, '<form method="post" action="https://example.test/wp-admin/admin-post.php" class="wpcpm-tools__form wpcpm-tools__form--problem"' ), false !== strpos( $item, '<input type="hidden" name="_wpnonce" value="nonce-' . WPCPM_Sponsor_Tools::ACTION_PROBLEM . '_' . $id . '" />' ), false !== strpos( $item, '<input type="hidden" name="wpcpm_offer" value="' . $id . '" />' ), substr_count( $item, '<form ' ), false !== strpos( $item, '>Report a problem with this code</button></form>' ) );
}
ksort( $items );
ck( 'under Your codes each row holds the code, its day, then a problem form whose nonce and offer name that offer', array( array_keys( $items ), $rows ), array( array( 'A-1', 'C-1', 'D-1' ), array( 'A-1' => array( true, true, true, 1, true ), 'C-1' => array( true, true, true, 1, true ), 'D-1' => array( true, true, true, 1, true ) ) ) );
// Posted the way a browser posts it, every hidden field the form carries, by the Paused student
// whose one code is a checkout link: that row carries the form too, and the handler reads the
// action, the nonce and the offer the form was drawn with.
$link_row = code_items( section( 'students', 22 ) )['https://cirrus-example.example/checkout?code=WPCREDITS'] ?? '';
preg_match_all( '/<input type="hidden" name="([^"]+)" value="([^"]*)" \/>/', $link_row, $hidden, PREG_SET_ORDER );
$fields = array();
foreach ( $hidden as $field ) { $fields[ $field[1] ] = html_entity_decode( $field[2], ENT_QUOTES ); }
$GLOBALS['nonce_checked'] = array(); $GLOBALS['sent'] = array(); $GLOBALS['referer'] = 'https://example.test/student-report-card/';
$r = post( $fields, array( 'WPCPM_Sponsor_Tools', 'handle_problem' ) );
ck( 'and the problem handler takes that form as drawn: its action is the handler\'s, its nonce the one checked, and the report goes', array( $fields['action'] ?? '', 'nonce-' . ( $GLOBALS['nonce_checked'][0] ?? '' ), $r, WPCPM_Flash::take( WPCPM_Sponsor_Tools::FLASH, 22 ), $GLOBALS['sent'][0][2] ?? '' ), array( WPCPM_Sponsor_Tools::ACTION_PROBLEM, $fields['_wpnonce'] ?? 'no nonce drawn', array( 'redirect', 'https://example.test/student-report-card/#wpcpm-tools' ), array( 'status' => 'problem-sent' ), 'claim-problem' ) );
$GLOBALS['referer'] = false; $GLOBALS['uid'] = 20;

echo "\n=== Not on somebody else's card ===\n";
$GLOBALS['settings']['tools_students'] = false;
// The codes a person already holds stay theirs when the program switches the offers off (1.123.149): the page Tools and
// resources stands without them, so the switch closes the offers and hides no code.
$off = section( 'students', 20 );
ck( 'the switch off lists no offer and no claim form, and keeps the codes already claimed, each with its problem form', array( substr_count( $off, '<li class="wpcpm-tools__offer">' ), substr_count( $off, 'value="' . WPCPM_Sponsor_Tools::ACTION_CLAIM . '"' ), array_keys( code_items( $off ) ), substr_count( $off, 'value="' . WPCPM_Sponsor_Tools::ACTION_PROBLEM . '"' ), has_line( $off, 'No offer is open to you right now. What you already claimed is below.' ) ), array( 0, 0, array( 'D-1', 'A-1', 'C-1' ), 3, true ) );
ck( 'and draws nothing for somebody who holds none', section( 'students', 21 ), '' );
$GLOBALS['settings']['tools_students'] = true;
ck( 'a person with nothing open and nothing claimed gets no section at all', section( 'students', 21 ), '' );

echo "\n=== Mentors and managers ===\n";
ck( 'mentors see nothing until the program switches them on', section( 'mentors', 30 ), '' );
$GLOBALS['settings']['tools_mentors'] = true;
$html = section( 'mentors', 30 );
ck( 'then the offers open to mentors, and only those', array( false !== strpos( $html, 'For mentors too' ), strpos( $html, 'name="wpcpm_offer" value="' . $a1 . '"' ), strpos( $html, 'Cirrus Example' ) ), array( true, false, false ) );
$html = section( 'managers', 1 );
ck( 'a manager sees every live offer, labelled with its audience', array( false !== strpos( $html, 'For the program team' ), false !== strpos( $html, 'Mango Example' ), false !== strpos( $html, 'Open to: students, mentors' ) ), array( true, true, true ) );
ck( 'with a claim form only where the offer opens to managers, whose audience reads as the settings name them', array( substr_count( $html, 'name="action" value="' . WPCPM_Sponsor_Tools::ACTION_CLAIM . '"' ), false !== strpos( $html, 'name="wpcpm_offer" value="' . $f1 . '"' ), false !== strpos( $html, 'Open to: students, the program team' ) ), array( 1, true, true ) );
ck( 'and the empty pool with a warning where a student who holds nothing from it sees nothing', array( false !== strpos( $html, 'No codes left' ), strpos( section( 'students', 22 ), 'Empty' ) ), array( true, false ) );
ck( 'the expired offer is shown to nobody', strpos( $html, 'Expired' ), false );
// An offer the viewer may not claim and does not hold has nothing to put beside its link: on the
// manager's view of an offer for students only, the link keeps a paragraph of its own, as it always had.
$mango = offer_card( $html, 'Mango Example' );
$empty_card = offer_card( $html, 'Empty' );
ck( 'an offer that is neither claimable nor claimed prints its More information paragraph and no row', array( false !== strpos( $mango, '<p class="wpcpm-tools__instructions">Enter the code at checkout.</p><p class="wpcpm-tools__more"><a href="https://plugins.mango-example.com/wpcredits" rel="external noopener">More information</a></p>' ), strpos( $mango, 'wpcpm-tools__actions' ), strpos( $mango, '<form' ) ), array( true, false, false ) );
ck( 'and the empty pool\'s warning is still its card\'s last line, after the audience, with no row', array( false !== strpos( $empty_card, '<p class="wpcpm-tools__audience wpcpm-student__note">Open to: students</p><p class="wpcpm-tools__warning">No codes left. The sponsor has been told.</p></div></li>' ), strpos( $empty_card, 'wpcpm-tools__actions' ) ), array( true, false ) );

echo "\n=== A form drawn before the switch flipped (FOFFR-2) ===\n";
// A form drawn while the switch was on is refused once it is off: no code is taken from an offer the
// program has closed.
ck( 'a manager has no switch of their own, so a manager is never refused for one', array( WPCPM_Sponsor_Tools::enabled( WPCPM_Sponsor_Tools::AUDIENCE_MANAGERS ), WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][1], $offer( $f1 ) ) ), array( true, '' ) );
$GLOBALS['settings']['tools_mentors'] = false;
ck( 'the section switched off for mentors is a refusal of its own', WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][30], $offer( $c1 ) ), 'off' );
$pool_before   = WPCPM_Sponsor_Codes::counts( $c1 );
$ledger_before = count( WPCPM_Sponsor_Codes::claims( $c1 ) );
$GLOBALS['uid'] = 30;
post( array( 'wpcpm_offer' => $c1 ), array( 'WPCPM_Sponsor_Tools', 'handle_claim' ) );
ck( 'so a claim posted from that stale form burns no code and takes no ledger row', array( WPCPM_Flash::take( WPCPM_Sponsor_Tools::FLASH, 30 )['status'], WPCPM_Sponsor_Codes::counts( $c1 ), count( WPCPM_Sponsor_Codes::claims( $c1 ) ), WPCPM_Sponsor_Claims::has_claimed( 30, $c1 ) ), array( 'tool-off', $pool_before, $ledger_before, false ) );
$GLOBALS['settings']['tools_students'] = false;
ck( 'and a student is refused the same way when theirs is switched off', WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][22], $offer( $a1 ) ), 'off' );
$GLOBALS['settings']['tools_students'] = true;
$GLOBALS['settings']['tools_mentors']  = true;

echo "\n=== A track's partners: their offers alone (1.114.0) ===\n";
// The rule (the sponsor tiers design, section 9): while the tiers' switch is on, the students of a
// track with a partner that qualifies are offered that partner's live offers alone, and a code they
// claimed from anybody else before the link stays theirs in "Your codes". Everything here is set
// up with the switch off, as the site is before launch: a live offer's cap is only asked while it
// is on. Student 24 is on the 50-hour track and holds B's shared link from before the track named
// A; Cirrus Example (B) gets an offer open to mentors, so the mentors' list has a B offer to lose.
$g1 = $mk( $B, 'Hosting for mentors', array( 'mentors' ), "G-1\nG-2", 'live' );
$GLOBALS['users'][24]   = new WP_User( 24, array( 'wpcpm_student' ), 'Student Partnered', 'administrator@example.test' );
$GLOBALS['program'][24] = array( 'program' => 'In Sensei 50h', 'is_past' => false );
$GLOBALS['uid']         = 24;
$claimed_b              = WPCPM_Sponsor_Claims::claim( $b1, $GLOBALS['users'][24] );
$ids                    = static function ( $audience, $uid ) { return array_map( 'intval', array_column( WPCPM_Sponsor_Tools::offers_for( $audience, $GLOBALS['users'][ $uid ] ), 'id' ) ); };
$every                  = $ids( 'students', 24 );
ck( 'before the link, the student holds B\'s link and is offered every live offer open to students, B\'s and A\'s', array( is_array( $claimed_b ), $every ), array( true, array( $b1, $f1, $g1, $c1, $a1 ) ) );
$other_track  = $ids( 'students', 20 );
$mentors_list = $ids( 'mentors', 30 );
ck( 'and the mentor is offered the two offers open to mentors, B\'s and A\'s', $mentors_list, array( $g1, $c1 ) );

$GLOBALS['track_partners'] = array( '50h' => array( $A ) );
ck( 'with the tiers\' switch off, the track naming A as its partner changes nothing', $ids( 'students', 24 ), $every );

$GLOBALS['settings']['sponsor_tiers_live'] = true;
ck( 'with it on, A\'s live offers are the only ones the student is offered: B\'s are gone', $ids( 'students', 24 ), array( $c1, $a1 ) );
$partnered = section( 'students', 24 );
// B's offer looked for as a card and a claim form, as the ended offer is above: since 1.116.4 the
// row of B's link under "Your codes" carries the problem form naming B's offer, the one form that
// names it.
$partnered_codes = code_items( $partnered );
ck( 'and the section draws A\'s two offers to claim, no card of B\'s, and B\'s link still in "Your codes"', array(
	substr_count( $partnered, 'name="action" value="' . WPCPM_Sponsor_Tools::ACTION_CLAIM . '"' ),
	false !== strpos( $partnered, 'name="wpcpm_offer" value="' . $c1 . '"' ) && false !== strpos( $partnered, 'name="wpcpm_offer" value="' . $a1 . '"' ),
	offer_card( $partnered, 'Cirrus Example' ),
	strpos( $partnered, 'nonce-' . WPCPM_Sponsor_Tools::ACTION_CLAIM . '_' . $b1 ),
	substr_count( $partnered, 'name="wpcpm_offer" value="' . $b1 . '"' ),
	isset( $partnered_codes['https://cirrus-example.example/checkout?code=WPCREDITS'] ) ? substr_count( $partnered_codes['https://cirrus-example.example/checkout?code=WPCREDITS'], 'name="wpcpm_offer" value="' . $b1 . '"' ) : 0,
	strpos( $partnered, 'name="wpcpm_offer" value="' . $f1 . '"' ),
	strpos( $partnered, 'Hosting for mentors' ),
	false !== strpos( $partnered, '<h4 class="wpcpm-tools__subheading">Your codes</h4>' ),
	false !== strpos( $partnered, '<span class="wpcpm-tools__codes-offer">Cirrus Example: Cirrus Example</span> <a class="wpcpm-tools__code" href="https://cirrus-example.example/checkout?code=WPCREDITS"' ),
), array( 2, true, '', false, 1, 1, false, false, true, true ) );
ck( 'a student on a track that names no partner is offered every live offer, as before', $ids( 'students', 20 ), $other_track );
// A mentor's account can still carry the program a student's once did, on the partnered track here:
// the rule is the students' list's alone, so even that account loses nothing from the mentors' list.
$GLOBALS['program'][30] = array( 'program' => 'In Sensei 50h', 'is_past' => false );
ck( 'the mentors\' list is no track\'s: B\'s offer open to mentors stays beside A\'s', $ids( 'mentors', 30 ), $mentors_list );
unset( $GLOBALS['program'][30] );

$GLOBALS['settings']['sponsor_tiers_live'] = false;
ck( 'and with the switch off again the student is offered every live offer once more', $ids( 'students', 24 ), $every );
$GLOBALS['track_partners'] = array();

echo "\n=== A form drawn before the track named its partners (1.114.0) ===\n";
// The list stops offering B's offers to the partnered track's students, but a claim form drawn
// before the track named A, or before the switch was turned on, still posts: the rule has to hold
// where the code is taken as well as where the offer is shown, as FOFFR-2 above holds the section's
// own switch. Student 23, on the Developer Track, which names no partner, first takes the one code
// of B's pool for the program team, with the switch off, so a stale form for a pool that has since
// run out shows which clause is asked first.
$GLOBALS['uid'] = 23;
$emptied_f      = WPCPM_Sponsor_Claims::claim( $f1, $GLOBALS['users'][23] );

$GLOBALS['track_partners']                 = array( '50h' => array( $A ) );
$GLOBALS['settings']['sponsor_tiers_live'] = true;
ck( 'a partnered track\'s student is refused B\'s offer with a reason of its own, while A\'s stays open to them', array( WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][24], $offer( $g1 ) ), WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][24], $offer( $a1 ) ) ), array( 'partners', '' ) );
// claim() hands back a code the person holds before it asks anything, so this reason is never
// what they are told; it pins the clauses' order, as the ended offer does above.
ck( 'and so is B\'s link the student already holds, before the claim on it is even looked at', WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][24], $offer( $b1 ) ), 'partners' );
$pool_before   = WPCPM_Sponsor_Codes::counts( $g1 );
$ledger_before = count( WPCPM_Sponsor_Codes::claims( $g1 ) );
$GLOBALS['uid'] = 24;
post( array( 'wpcpm_offer' => $g1 ), array( 'WPCPM_Sponsor_Tools', 'handle_claim' ) );
ck( 'so a claim posted from a form drawn before the link burns no code and takes no ledger row', array( WPCPM_Flash::take( WPCPM_Sponsor_Tools::FLASH, 24 )['status'], WPCPM_Sponsor_Codes::counts( $g1 ), count( WPCPM_Sponsor_Codes::claims( $g1 ) ), WPCPM_Sponsor_Claims::has_claimed( 24, $g1 ) ), array( 'tool-partners', $pool_before, $ledger_before, false ) );
post( array( 'wpcpm_offer' => $f1 ), array( 'WPCPM_Sponsor_Tools', 'handle_claim' ) );
ck( 'and a form for B\'s pool that has since run out is refused too, not told the pool ran out: the rule is asked before the pool', array( is_array( $emptied_f ), WPCPM_Sponsor_Codes::counts( $f1 )['available'], WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][24], $offer( $f1 ) ), WPCPM_Flash::take( WPCPM_Sponsor_Tools::FLASH, 24 )['status'] ), array( true, 0, 'partners', 'tool-partners' ) );

$GLOBALS['settings']['sponsor_tiers_live'] = false;
ck( 'with the switch off the same offer of B\'s is claimable', WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][24], $offer( $g1 ) ), '' );
$GLOBALS['track_partners'] = array();

echo "\n=== A student waiting to graduate ===\n";
// Pending graduation is a state on no track, and the students sync keeps the course the student took
// on their account (`WPCPM_Program::course_status()`). The partners of that course's track are the
// ones the Student Report Card names (bin/test-student-modules.php), so they bind the Tools section
// too; a pending student whose account keeps no course is on no track, and nothing binds them.
$GLOBALS['users'][25]   = new WP_User( 25, array( 'wpcpm_student' ), 'Student Waiting', 'administrator@example.test' );
$GLOBALS['program'][25] = array( 'program' => 'Pending graduation', 'is_past' => false );
$GLOBALS['umeta'][25]   = array( 'wpcpm_student_course' => 'In Sensei 50h' );
$GLOBALS['users'][26]   = new WP_User( 26, array( 'wpcpm_student' ), 'Student Waiting Unknown', 'administrator@example.test' );
$GLOBALS['program'][26] = array( 'program' => 'Pending graduation', 'is_past' => false );

$GLOBALS['track_partners']                 = array( '50h' => array( $A ) );
$GLOBALS['settings']['sponsor_tiers_live'] = true;
ck( 'a Pending graduation student whose account keeps the 50-hour course is offered the track partner A\'s live offers alone, and refused B\'s with the partners\' reason',
	array( WPCPM_Sponsor_Tools::kind_of( $GLOBALS['users'][25] ), $ids( 'students', 25 ), WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][25], $offer( $g1 ) ), WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][25], $offer( $a1 ) ) ),
	array( 'students', array( $c1, $a1 ), 'partners', '' ) );
ck( 'one whose account keeps no course is on no track: offered what a student on a track that names no partner is, B\'s offer claimable',
	array( WPCPM_Sponsor_Tools::kind_of( $GLOBALS['users'][26] ), $ids( 'students', 26 ) === $ids( 'students', 20 ), WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][26], $offer( $g1 ) ) ),
	array( 'students', true, '' ) );
$GLOBALS['umeta'][25]['wpcpm_student_course'] = 'Graduate';
ck( 'and so is one whose account keeps a status that is no track\'s', array( $ids( 'students', 25 ) === $ids( 'students', 20 ), WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][25], $offer( $g1 ) ) ), array( true, '' ) );
$GLOBALS['umeta'][25]['wpcpm_student_course'] = 'In Sensei 50h';

$GLOBALS['settings']['sponsor_tiers_live'] = false;
$GLOBALS['track_partners']                 = array();

echo "\n=== The call sites ===\n";
$students = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-students-dashboard.php' );
$own      = strpos( $students, "WPCPM_Sponsor_Tools::render( WPCPM_Sponsor_Tools::AUDIENCE_STUDENTS, \$viewer )" );
ck( 'the Student Report Card draws the section as a module of its own (1.95.12)', $own > strpos( $students, 'case self::MODULE_TOOLS:' ) && $own < strpos( $students, 'private static function render_switcher(' ), true );
ck( 'on the student\'s own card only', false !== strpos( $students, '$viewer->ID === $student->ID' ), true );
$tools = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-sponsor-tools.php' );
ck( 'the Student Report Card\'s partnership line and this section read a student\'s track by one rule, the course a student waiting to graduate took, so the two name the same partners, and neither reads it of the status alone',
	array(
		substr_count( $students, 'WPCPM_Program::track( WPCPM_Program::course_status( $status, $student->ID ) )' ),
		substr_count( $tools, 'WPCPM_Program::track( WPCPM_Program::course_status( self::status_of( $user->ID ), $user->ID ) )' ),
		substr_count( $students, 'WPCPM_Program::track( $status )' ) + substr_count( $tools, 'WPCPM_Program::track( self::status_of(' ),
	),
	array( 1, 1, 0 ) );
$mentors = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-mentors-dashboard.php' );
$call    = strpos( $mentors, "WPCPM_Sponsor_Tools::render( WPCPM_Sponsor_Tools::AUDIENCE_MENTORS, \$viewer )" );
ck( 'the Mentor Report Card draws it on its Tools from our sponsors view, for the mentor themself', $call > strpos( $mentors, 'case self::VIEW_TOOLS:' ) && $call < strpos( $mentors, 'private static function render_students(' ) && false !== strpos( $mentors, '$viewer->ID === $mentor->ID' ), true );
$admin = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-administrators-dashboard.php' );
$acall = strpos( $admin, "WPCPM_Sponsor_Tools::render( WPCPM_Sponsor_Tools::AUDIENCE_MANAGERS, \$viewer )" );
$agroups = strpos( $admin, "'id'    => 'reference'," );
ck( 'the Administrator Dashboard draws it on its Reference view, after that view\'s cards in their group', false !== $agroups && $acall > $agroups, true );
ck( 'every call site is guarded by class_exists(), so a dashboard renders without the Sponsors module', array( substr_count( $students, "class_exists( 'WPCPM_Sponsor_Tools' )" ) >= 1, substr_count( $mentors, "class_exists( 'WPCPM_Sponsor_Tools' )" ) >= 1, substr_count( $admin, "class_exists( 'WPCPM_Sponsor_Tools' )" ) >= 1 ), array( true, true, true ) );

echo "\n=== House rules ===\n";
$src = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-sponsor-tools.php' );
ck( 'no em or en dash in the class', preg_match( '/\x{2013}|\x{2014}/u', $src ), 0 );
ck( 'the claim form is drawn only after may_claim() said yes', strpos( $src, 'self::may_claim( $viewer, $offer )' ) < strpos( $src, 'self::render_claim_form(' ), true );
ck( 'the section never asks the sponsor policy: a claimant is not a member', strpos( $src, 'WPCPM_Sponsor_Policy' ), false );
ck( 'nothing here writes to Airtable', preg_match( '/WPCPM_Airtable|update_records/', $src ), 0 );
ck( 'a track\'s partners are asked of WPCPM_Track_Partners behind class_exists(), never of the Track Builder\'s store, which the live site does not read',
	array( false !== strpos( $src, "class_exists( 'WPCPM_Track_Partners' )" ), false !== strpos( $src, 'WPCPM_Track_Partners::for_track(' ), strpos( $src, 'WPCPM_Track_Store' ) ),
	array( true, true, false ) );
$js = (string) file_get_contents( __DIR__ . '/../assets/js/forms.js' );
ck( 'forms.js selects a code on click without the clipboard API', array( false !== strpos( $js, 'data-wpcpm-select' ), false !== strpos( $js, 'selectNodeContents' ), strpos( $js, 'navigator.clipboard' ) ), array( true, true, false ) );
ck( 'and by keyboard too, through the one selection routine both listeners call', array( false !== strpos( $js, "'keydown'" ), false !== strpos( $js, 'selectContents' ) ), array( true, true ) );
$css = (string) file_get_contents( __DIR__ . '/../assets/css/dashboard.css' );
ck( 'the section has a base look in the stylesheet every dashboard loads', array( false !== strpos( $css, '.wpcpm-tools__list' ), false !== strpos( $css, '.wpcpm-tools__code' ) ), array( true, true ) );
ck( 'and resets the button so a code still looks like a code (FFRNT-6)', false !== strpos( $css, 'button.wpcpm-tools__code' ), true );
// The two rows are the stylesheet's to make: without them the button drops back under the link and
// each problem button under its code, whatever the markup says.
$rule = static function ( $selector ) use ( $css ) { return preg_match( '/\n' . preg_quote( $selector, '/' ) . ' \{([^}]*)\}/', $css, $m ) ? $m[1] : ''; };
ck( 'the stylesheet lays the link and its button out as one row, and each code with its problem button as another, with the forms\' own margins taken off inside them', array( false !== strpos( $rule( '.wpcpm-tools__actions' ), 'display: flex;' ), false !== strpos( $rule( '.wpcpm-tools__codes li' ), 'display: flex;' ), false !== strpos( $rule( ".wpcpm-tools__actions .wpcpm-tools__more,\n.wpcpm-tools__actions .wpcpm-tools__form" ), 'margin: 0;' ), false !== strpos( $rule( '.wpcpm-tools__codes .wpcpm-tools__form' ), 'margin: 0;' ) ), array( true, true, true, true ) );

// A claimed code can be a long link, which is one long word: it breaks where its card ends rather
// than running out of it on a phone. The rule is on the class both forms carry, the checkout link
// and the button, and the button's own rule leaves the wrapping alone, so the one line decides it.
// Selecting is not affected: forms.js selects the element's contents (`selectNodeContents`), and
// `user-select: all` takes the code as one unit however many lines it is drawn on.
$code_source = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-sponsor-tools.php' );
ck( 'a claimed code is drawn as a link or as a button, both under the one class', array( 1 === preg_match( '/<a class="wpcpm-tools__code" href=/', $code_source ), 1 === preg_match( '/<button type="button" class="wpcpm-tools__code" data-wpcpm-select /', $code_source ) ), array( true, true ) );
ck( 'and that class breaks a long code at its card\'s edge, as a link and as the button', array( false !== strpos( $rule( '.wpcpm-tools__code' ), 'overflow-wrap: anywhere;' ), false === strpos( $rule( '.wpcpm-tools__code' ), 'white-space' ), false === strpos( $rule( 'button.wpcpm-tools__code' ), 'overflow-wrap' ), false === strpos( $rule( 'button.wpcpm-tools__code' ), 'white-space' ) ), array( true, true, true, true ) );
ck( 'with the code still selected as one unit on a click', array( false !== strpos( $rule( '.wpcpm-tools__code' ), 'user-select: all;' ), false !== strpos( $js, 'range.selectNodeContents( target );' ) ), array( true, true ) );

echo "\n=== A test sponsor's offers (1.123.18) ===\n";
// A test sponsor is never listed publicly, and what students and mentors are shown is a listing:
// its offers, and the guides under them, are shown to neither and claimed by neither, a form drawn
// before the flag was set included. The program team still sees them on the Administrator Dashboard.
/** Set a sponsor's test flag in the stand-in store, whose get_posts() reads one status at a time, so patch()'s every-status lookup finds nothing here. */
function tools_set_test( $record, $flag ) {
	foreach ( $GLOBALS['pmeta'] as $id => $meta ) {
		if ( isset( $meta[ WPCPM_Sponsors_Index::META_KEY ] ) && $record === $meta[ WPCPM_Sponsors_Index::META_KEY ] ) {
			$GLOBALS['pmeta'][ $id ][ WPCPM_Sponsors_Index::META_ROW ]['test'] = $flag;
		}
	}
	WPCPM_Sponsors_Index::forget();
}
tools_set_test( $B, true );
$t_of = static function ( $audience, $uid ) use ( $B ) { return array_values( array_filter( array_map( static function ( $o ) { return (string) $o['sponsor']; }, WPCPM_Sponsor_Tools::offers_for( $audience, $GLOBALS['users'][ $uid ] ) ), static function ( $s ) use ( $B ) { return $s === $B; } ) ); };
$t_mentor_b = $mk( $B, 'Test sponsor, for mentors', array( 'mentors' ), 'TM-1', 'live' );
$t_team_b   = $mk( $B, 'Test sponsor, for the team', array( 'managers' ), 'TT-1', 'live' );
ck( 'a test sponsor\'s live offers are listed for no student and no mentor, and still for the program team', array( $t_of( 'students', 20 ), $t_of( 'mentors', 30 ), count( $t_of( 'managers', 1 ) ) > 0 ), array( array(), array(), true ) );
ck( 'and neither may claim one: the refusal names the test sponsor', array( WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][20], $offer( $b1 ) ), WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][30], $offer( $t_mentor_b ) ), WPCPM_Sponsor_Tools::may_claim_reason( $GLOBALS['users'][1], $offer( $t_team_b ) ) ), array( 'test', 'test', '' ) );
$t_section = section( 'students', 20 );
ck( 'the student\'s section prints none of its offers, nor its name', array( strpos( $t_section, 'name="wpcpm_offer" value="' . $b1 . '"' ), strpos( $t_section, 'Cirrus Example' ), false !== strpos( $t_section, 'name="wpcpm_offer" value="' . $a1 . '"' ) ), array( false, false, true ) );
tools_set_test( $B, false );
WPCPM_Sponsor_Offers::set_state( $t_mentor_b, 'ended' );
WPCPM_Sponsor_Offers::set_state( $t_team_b, 'ended' );
ck( 'cleared, its offers are listed again', in_array( (string) $b1, array_map( static function ( $o ) { return (string) $o['id']; }, WPCPM_Sponsor_Tools::offers_for( 'students', $GLOBALS['users'][20] ) ), true ), true );

echo "\n=== A refusal says its own reason, and the result is announced (1.123.58, SPA-16) ===\n";
$tool_words = array(
	'closed'   => 'That offer is closed, so its code cannot be shown.',
	'off'      => 'That offer is switched off for now.',
	'test'     => 'That offer is a test, so only the sponsor and Administrators see it.',
	'partners' => 'That offer is for partners of the program only.',
	'claimed'  => 'You have already claimed this offer: your code is below.',
	'empty'    => 'That offer has run out of codes.',
	'unshared' => 'That offer has no code set yet.',
);
$tool_said = array();
foreach ( array_keys( $tool_words ) as $reason ) {
	$tool_said[ $reason ] = WPCPM_Sponsor_Tools::messages()[ 'tool-' . $reason ][1] ?? null;
}
ck( 'each of the seven reasons is its own sentence', $tool_said, $tool_words );
ck( 'and the two answers that are about the person stay the one refusal', WPCPM_Sponsor_Tools::messages()['claim-refused'], array( 'error', 'That offer is not open to your account.' ) );
$GLOBALS['uid'] = 20;
post( array( 'wpcpm_offer' => $e1 ), array( 'WPCPM_Sponsor_Tools', 'handle_claim' ) );
$tool_closed = WPCPM_Flash::take( WPCPM_Sponsor_Tools::FLASH, 20 )['status'];
WPCPM_Sponsor_Codes::set_shared( $b1, '' );
post( array( 'wpcpm_offer' => $b1 ), array( 'WPCPM_Sponsor_Tools', 'handle_claim' ) );
$tool_unshared = WPCPM_Flash::take( WPCPM_Sponsor_Tools::FLASH, 20 )['status'];
WPCPM_Sponsor_Codes::set_shared( $b1, 'https://cirrus-example.example/checkout?code=WPCREDITS' );
$GLOBALS['uid'] = 21;
post( array( 'wpcpm_offer' => $a1 ), array( 'WPCPM_Sponsor_Tools', 'handle_claim' ) );
$tool_kind = WPCPM_Flash::take( WPCPM_Sponsor_Tools::FLASH, 21 )['status'];
ck( 'a refused claim leaves with the reason that refused it: closed and unshared each their own, and a Graduate\'s the one refusal', array( $tool_closed, $tool_unshared, $tool_kind ), array( 'tool-closed', 'tool-unshared', 'claim-refused' ) );
WPCPM_Flash::set( WPCPM_Sponsor_Tools::FLASH, array( 'status' => 'claimed' ), 20 );
$tool_shown = section( 'students', 20 );
WPCPM_Flash::set( WPCPM_Sponsor_Tools::FLASH, array( 'status' => 'tool-empty' ), 20 );
$tool_alert = section( 'students', 20 );
WPCPM_Flash::set( WPCPM_Sponsor_Tools::FLASH, array( 'status' => 'claimed-again' ), 20 );
$tool_info = section( 'students', 20 );
ck( 'the result is a status, a refusal an alert, focusable', array(
	1 === substr_count( $tool_shown, '<p class="wpcpm-dashboard__message wpcpm-dashboard__message--success is-success" role="status" tabindex="-1" data-wpcpm-card-message>Your code is below.' ),
	1 === substr_count( $tool_alert, '<p class="wpcpm-dashboard__message wpcpm-dashboard__message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>That offer has run out of codes.</p>' ),
	1 === substr_count( $tool_info, 'role="status" tabindex="-1" data-wpcpm-card-message>You already have a code for that offer.' ),
	false === strpos( $tool_shown . $tool_alert . $tool_info, '<p class="wpcpm-dashboard__message wpcpm-dashboard__message--success">' ),
), array( true, true, true, true ) );
$GLOBALS['uid'] = 20;

echo "\n=== On the Administrator Dashboard's shared parts; the Report Cards unchanged (UI shared parts, Task 16) ===\n";
// The section is drawn by three pages. On the Administrator Dashboard with its switch on it is drawn on the shared
// parts: each offer a list row (its title, then its sponsor, its links, its audiences as topic chips, what it says of a
// claim or an empty pool, a sponsor's guides as facts; its own words as the row's note; the claim form as the row's
// quiet action), "Your codes" the heading part over a list of rows, each code exactly as today. Both Report Cards name
// the surface `report-cards`, off for this whole build: there it is today's markup, byte for byte (Review Focus 5).

/** Whether any element carries a part's class outside the switch's root; and how many carry one. */
function tools_parts_outside( $html ) {
	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>' );
	libxml_clear_errors();
	$outside = array();
	$all     = 0;
	foreach ( ( new DOMXPath( $doc ) )->query( '//*[@class]' ) as $node ) {
		$part = array_filter( preg_split( '/\s+/', trim( (string) $node->getAttribute( 'class' ) ) ), static function ( $c ) { return 'wpcpm-ui-on' !== $c && 1 === preg_match( '/^wpcpm-(ui-|btn$|btn--|status$|status--)/', $c ); } );
		if ( empty( $part ) ) {
			continue;
		}
		++$all;
		$inside = false;
		for ( $up = $node->parentNode; $up instanceof DOMElement; $up = $up->parentNode ) {
			if ( in_array( 'wpcpm-ui-on', preg_split( '/\s+/', (string) $up->getAttribute( 'class' ) ), true ) ) {
				$inside = true;
				break;
			}
		}
		if ( ! $inside ) {
			$outside[] = $node->nodeName . '.' . implode( '.', $part );
		}
	}
	return array( array_values( array_unique( $outside ) ), $all );
}
/** Whether the text holds the needle. */
function tools_has( $h, $n ) { return false !== strpos( (string) $h, (string) $n ); }
/** A render read as a document. */
function tools_doc( $html ) {
	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>' );
	libxml_clear_errors();
	return new DOMXPath( $doc );
}
/** Every form, as it posts: method, address, busy words, the once guard, the hidden name=value pairs in order, and each submit's words. */
function tools_posts( $html ) {
	$x   = tools_doc( $html );
	$out = array();
	foreach ( $x->query( '//form' ) as $form ) {
		$hidden = array();
		foreach ( $x->query( './/input[@type="hidden"]', $form ) as $in ) {
			$hidden[] = $in->getAttribute( 'name' ) . '=' . $in->getAttribute( 'value' );
		}
		$press = array();
		foreach ( $x->query( './/button[@type="submit"]', $form ) as $b ) {
			$press[] = array( $b->getAttribute( 'name' ), $b->getAttribute( 'value' ), $b->getAttribute( 'data-wpcpm-confirm' ), trim( preg_replace( '/\s+/', ' ', $b->textContent ) ) );
		}
		$out[] = array( $form->getAttribute( 'method' ), $form->getAttribute( 'action' ), $form->getAttribute( 'data-wpcpm-busy' ), $form->hasAttribute( 'data-wpcpm-once' ), $hidden, $press );
	}
	return $out;
}

// An offer open to the program team with codes to claim, and a guide of Mango Example's, so the Administrators' list
// has a claim to make, then a code to show, and a sponsor with guides.
$GLOBALS['uid'] = 5;
$tm = $mk( $A, 'Team toolkit', array( 'managers' ), "M-1\nM-2", 'live' );
$GLOBALS['tools_posts'] = array( $A => array( array( 'url' => 'https://example.test/guide-one/', 'title' => 'Guide <one>', 'date' => '2026-09-01' ), array( 'url' => 'https://example.test/guide-two/', 'title' => 'Guide two', 'date' => '2026-08-20' ) ) );
$GLOBALS['settings']['tools_mentors'] = true;
$t16_today = gmdate( 'Y-m-d' );
// Since 1.123.160 the day of a claim is written in words, as the rest of the site writes a day. The recorded drawings hold it as numbers.
$t16_days  = static function ( $html ) {
	return preg_replace_callback( '/\b(?:January|February|March|April|May|June|July|August|September|October|November|December) \d{1,2}, \d{4}\b/', static function ( $day ) { return gmdate( 'Y-m-d', strtotime( $day[0] . ' UTC' ) ); }, $html );
};
// Each audience, each state the fixtures have, drawn raw. A flash is set before the draw that takes it.
$t16_draw = static function () use ( $tm ) {
	$out = array();
	foreach ( array( 'students 20' => array( 'students', 20 ), 'students 22' => array( 'students', 22 ), 'students 23' => array( 'students', 23 ), 'students 24' => array( 'students', 24 ), 'students 21' => array( 'students', 21 ), 'mentors 30' => array( 'mentors', 30 ), 'managers 1' => array( 'managers', 1 ) ) as $key => $who ) {
		$out[ $key ] = section( $who[0], $who[1] );
	}
	WPCPM_Flash::set( WPCPM_Sponsor_Tools::FLASH, array( 'status' => 'claimed' ), 20 );
	$out['students 20 flash'] = section( 'students', 20 );
	WPCPM_Flash::set( WPCPM_Sponsor_Tools::FLASH, array( 'status' => 'tool-empty' ), 30 );
	$out['mentors 30 flash'] = section( 'mentors', 30 );
	WPCPM_Flash::set( WPCPM_Sponsor_Tools::FLASH, array( 'status' => 'problem-sent' ), 1 );
	$out['managers 1 flash'] = section( 'managers', 1 );
	$GLOBALS['settings']['tools_mentors'] = false;
	$out['mentors 30 off'] = section( 'mentors', 30 );
	$GLOBALS['settings']['tools_mentors'] = true;
	return $out;
};
// The same draws, each through every way a surface can be named: nothing named, the Administrator Dashboard's switch
// on but no surface named, and both Report Cards' surface with the Administrator Dashboard's switch on.
$t16_ways = static function () use ( $t16_draw ) {
	$ways        = array();
	$ways['off'] = $t16_draw();
	WPCPM_UI::set_live( array( 'administrator' ) );
	$ways['unnamed'] = $t16_draw();
	WPCPM_UI::enter( 'report-cards' );
	$ways['report-cards'] = $t16_draw();
	WPCPM_UI::leave();
	WPCPM_UI::enter( 'administrator' );
	$ways['on'] = $t16_draw();
	parts_inventory_add( $ways['on'] );
	WPCPM_UI::leave();
	WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
	return $ways;
};
$t16_before = $t16_ways();
// What each form posts, old against new, as WordPress prints the nonce (with its id and the referer), drawn now and
// again once the team's code is claimed.
$t16_faithful = static function () {
	$GLOBALS['faithful_nonces'] = true;
	$old = section( 'managers', 1 );
	WPCPM_UI::set_live( array( 'administrator' ) );
	WPCPM_UI::enter( 'administrator' );
	$new = section( 'managers', 1 );
	WPCPM_UI::leave();
	WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
	unset( $GLOBALS['faithful_nonces'] );
	return array( tools_posts( $new ) === tools_posts( $old ), tools_posts( $new ), strpos( $new, 'id="_wpnonce"' ) );
};
$t16_posts_before = $t16_faithful();
// The Administrators claim the team's offer: from here the managers' list holds a code too.
$GLOBALS['uid'] = 1;
WPCPM_Sponsor_Claims::claim( $tm, $GLOBALS['users'][1] );
$t16_after = $t16_ways();
$t16_posts_after = $t16_faithful();
$t16_blank = static function ( array $draws ) use ( $t16_today, $t16_days ) {
	return array_map( static function ( $html ) use ( $t16_today, $t16_days ) { return str_replace( $t16_today, 'TODAY', $t16_days( $html ) ); }, $draws );
};
// What 1.123.160 adds to a row under Your codes, taken out again, so the drawing around it is held to the one pinned below:
// the code's id, its Copy button with the words said beside it, and the offer's text, instructions and link.
$t16_bare_codes = static function ( $html ) {
	$at = strpos( (string) $html, 'Your codes</h4>' );
	if ( false === $at ) {
		return $html;
	}
	$codes = preg_replace(
		array( '# id="wpcpm-tools-code-\d+"#', '# <button type="button" class="wpcpm-button wpcpm-button--secondary" data-wpcpm-copy="[^>]*>Copy<span class="screen-reader-text">[^<]*</span></button> <span class="wpcpm-copy__status" role="status" aria-live="polite"></span>#', '#</form>(?:<p class="wpcpm-tools__(?:text|instructions|more)">(?:(?!</p>).)*</p>)+</li>#s' ),
		array( '', '', '</form></li>' ),
		substr( $html, $at )
	);
	return substr( $html, 0, $at ) . $codes;
};
$t16_off_all = $t16_blank( $t16_before['off'] ) + array_combine( array_map( static function ( $k ) { return $k . ', the team\'s code claimed'; }, array_keys( $t16_after['off'] ) ), $t16_blank( $t16_after['off'] ) );

// The digests are of the section as it was drawn at 29b5424d, before Task 16: these same fixtures run on that commit's
// code. The one moment of the run printed is the day a code claimed during the run was claimed (`time()` when claimed),
// blanked to TODAY; every other date is fixed.
ck( 'off, the section is the one drawn before Task 16, byte for byte, for every audience and in every state', array_map( 'md5', array_map( $t16_bare_codes, $t16_off_all ) ), array(
	'students 20'                                  => '96e6b081a960499a2bbf9f1c0d437df3',
	'students 22'                                  => '540954fed92c22eccadcc8bdc3328a42',
	'students 23'                                  => 'c17d925390960d7d36cb552ef10eeddf',
	'students 24'                                  => '540954fed92c22eccadcc8bdc3328a42',
	'students 21'                                  => 'd41d8cd98f00b204e9800998ecf8427e',
	'mentors 30'                                   => 'a284278fd28f2f3a0156fb852f90b226',
	'managers 1'                                   => '5e95dec207af144f56f5961ab6635a86',
	'students 20 flash'                            => '1b0802fb1883ca6735ba22f9ce902415',
	'mentors 30 flash'                             => '07d958c8e0597d717aff68833674d29c',
	'managers 1 flash'                             => '74e57fd13bc3c3d75972c0fcc4af3dd8',
	'mentors 30 off'                               => 'd41d8cd98f00b204e9800998ecf8427e',
	'students 20, the team\'s code claimed'       => '96e6b081a960499a2bbf9f1c0d437df3',
	'students 22, the team\'s code claimed'       => '540954fed92c22eccadcc8bdc3328a42',
	'students 23, the team\'s code claimed'       => 'c17d925390960d7d36cb552ef10eeddf',
	'students 24, the team\'s code claimed'       => '540954fed92c22eccadcc8bdc3328a42',
	'students 21, the team\'s code claimed'       => 'd41d8cd98f00b204e9800998ecf8427e',
	'mentors 30, the team\'s code claimed'        => 'a284278fd28f2f3a0156fb852f90b226',
	'managers 1, the team\'s code claimed'        => 'd7abf8b3c32f8ed8d757e5c5bdbf1de5',
	'students 20 flash, the team\'s code claimed' => '1b0802fb1883ca6735ba22f9ce902415',
	'mentors 30 flash, the team\'s code claimed'  => '07d958c8e0597d717aff68833674d29c',
	'managers 1 flash, the team\'s code claimed'  => '2d4d35f517b043dfdfe96989e0f735a3',
	'mentors 30 off, the team\'s code claimed'    => 'd41d8cd98f00b204e9800998ecf8427e',
) );
ck( 'and on both Report Cards (`report-cards`, off for this whole build), with the Administrator Dashboard\'s switch on, it is exactly what it is with everything off, for every audience and in every state; so it is with the switch on and no surface named (Review Focus 5)', array(
	$t16_before['report-cards'] === $t16_before['off'],
	$t16_after['report-cards'] === $t16_after['off'],
	$t16_before['unnamed'] === $t16_before['off'],
	$t16_after['unnamed'] === $t16_after['off'],
	strpos( implode( '', $t16_before['report-cards'] ) . implode( '', $t16_after['report-cards'] ), 'wpcpm-ui-' ),
	count( array_filter( $t16_before['off'], static function ( $html ) { return '' !== $html; } ) ),
), array( true, true, true, true, false, 9 ) );
ck( 'a student or a mentor drawn while the Administrator Dashboard names itself gets the parts too, as any caller would: the branch asks the surface, never the audience', array(
	tools_has( $t16_before['on']['students 20'], '<section class="wpcpm-tools" id="wpcpm-tools">' ),
	tools_has( $t16_before['on']['mentors 30'], '<section class="wpcpm-tools" id="wpcpm-tools">' ),
), array( true, true ) );

$t16_on     = $t16_before['on']['managers 1'];
$t16_mine   = $t16_after['on']['managers 1'];
$t16_mx     = tools_doc( $t16_mine );
$t16_offers = WPCPM_Sponsor_Tools::offers_for( 'managers', $GLOBALS['users'][1] );
// Task V1, ruling 5: on the Administrator Dashboard the section is today's offers under the view's group title (the
// view prints it, bin/test-administrators-dashboard.php), with one change: every button is the button part, posting
// what it posts. So the section drawn on the parts is today's, byte for byte, once three things are read as today's:
// its frame (no inset of its own, no heading of its own: the group's title is the heading), each button's class (the
// claim the primary, the problem the secondary, as today's), and the nonce printed with no id (`WPCPM_UI::nonce()`,
// two forms never repeat an id), whose posted fields the checks below compare. Every state, every audience, before
// and after the team's code is claimed.
$t16_as_today = static function ( $html ) {
	$html = str_replace( '<section class="wpcpm-student__section wpcpm-tools" id="wpcpm-tools"><h3 class="wpcpm-student__heading">Tools from our sponsors</h3>', '<section class="wpcpm-tools" id="wpcpm-tools">', (string) $html );
	$html = str_replace( array( '<button type="submit" class="wpcpm-button wpcpm-button--secondary">', '<button type="submit" class="wpcpm-button">', '<button type="button" class="wpcpm-button wpcpm-button--secondary" data-wpcpm-copy=' ), array( '<button type="submit" class="wpcpm-btn wpcpm-btn--secondary">', '<button type="submit" class="wpcpm-btn">', '<button type="button" class="wpcpm-btn wpcpm-btn--secondary" data-wpcpm-copy=' ), $html );
	return (string) preg_replace( '#<input type="hidden"(?: id="_wpnonce")? name="_wpnonce" value="[^"]*" ?/?>(?:<input type="hidden" name="_wp_http_referer" value="[^"]*" ?/?>)?#', 'NONCE', $html );
};
$t16_same = array();
foreach ( array( 'before' => $t16_before, 'after' => $t16_after ) as $t16_when => $t16_ways_drawn ) {
	foreach ( $t16_ways_drawn['off'] as $t16_state => $t16_html ) {
		$t16_same[ $t16_when . ' ' . $t16_state ] = $t16_as_today( $t16_html ) === $t16_as_today( $t16_ways_drawn['on'][ $t16_state ] );
	}
}
ck( 'V1: on, the section is today\'s offers, byte for byte, but its frame (no inset, no heading of its own), its buttons (the button part) and its nonces (no id), in every state, for every audience', $t16_same, array_fill_keys( array_keys( $t16_same ), true ) );
ck( 'V1: on, for the Administrators: the section keeps its anchor and no frame or heading of its own; the grid of offers is today\'s; the claim is the primary button part, the problem the secondary, in today\'s words; no row of the list part, no old button class', array(
	0 === strpos( $t16_on, '<section class="wpcpm-tools" id="wpcpm-tools"><ul class="wpcpm-tools__list">' ),
	substr_count( $t16_on, '<li class="wpcpm-tools__offer">' ),
	1 === preg_match( '#<div class="wpcpm-tools__actions"><p class="wpcpm-tools__more"><a href="[^"]*" rel="external noopener">More information</a></p><form method="post" action="https://example.test/wp-admin/admin-post.php" class="wpcpm-tools__form" data-wpcpm-once data-wpcpm-busy="Getting your code">(?:(?!</form>).)*<button type="submit" class="wpcpm-btn">(?:Get my code|Show me the code)</button></form></div>#s', $t16_on . $t16_mine ) || 1 === preg_match( '#<form method="post" action="https://example.test/wp-admin/admin-post.php" class="wpcpm-tools__form" data-wpcpm-once data-wpcpm-busy="Getting your code">(?:(?!</form>).)*<button type="submit" class="wpcpm-btn">Get my code</button></form>#s', $t16_on ),
	tools_has( $t16_mine, '<button type="submit" class="wpcpm-btn wpcpm-btn--secondary">Report a problem with this code</button></form>' ),
	tools_has( $t16_mine, '<h4 class="wpcpm-tools__subheading">Your codes</h4><ul class="wpcpm-tools__codes">' ),
	strpos( $t16_on . $t16_mine, 'wpcpm-ui-list' ),
	strpos( $t16_on . $t16_mine, 'wpcpm-button' ),
	strpos( $t16_on . $t16_mine, 'wpcpm-student__section' ),
	strpos( $t16_on . $t16_mine, '<h3' ),
), array( true, count( $t16_offers ), true, true, true, false, false, false, false ) );
ck( 'the claim form posts exactly what today\'s posts, nonce and referer included, its button the button part in today\'s words; its nonce prints no id to repeat on the page', array( $t16_posts_before[0], $t16_posts_before[2] ), array( true, false ) );
ck( 'the problem form posts exactly what today\'s posts, and is then the one form on the section that reports', array( $t16_posts_after[0], $t16_posts_after[2] ), array( true, false ) );

$GLOBALS['uid'] = 5;
$t16_two = array( $mk( $A, 'Team kit two', array( 'managers' ), "T2-1\nT2-2", 'live' ), $mk( $B, 'Team kit three', array( 'managers' ), "T3-1\nT3-2", 'live' ) );
WPCPM_UI::set_live( array( 'administrator' ) );
WPCPM_UI::enter( 'administrator' );
$t16_both = section( 'managers', 1 );
WPCPM_UI::leave();
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
$t16_bx  = tools_doc( $t16_both );
$t16_bid = array_map( static function ( $n ) { return $n->getAttribute( 'id' ); }, iterator_to_array( $t16_bx->query( '//*[@id]' ) ) );
$t16_claims = array();
foreach ( tools_posts( $t16_both ) as $t16_form ) {
	if ( in_array( 'action=' . WPCPM_Sponsor_Tools::ACTION_CLAIM, $t16_form[4], true ) ) {
		$t16_claims[] = $t16_form[4];
	}
}
ck( 'two claimable offers at once: no id repeats on the section, and each claim form posts its own offer under a nonce keyed to it', array(
	count( $t16_bid ) === count( array_unique( $t16_bid ) ),
	$t16_claims,
), array( true, array_map( static function ( $id ) { return array( '_wpnonce=nonce-' . WPCPM_Sponsor_Tools::ACTION_CLAIM . '_' . $id, '_wp_http_referer=/student-report-card/', 'action=' . WPCPM_Sponsor_Tools::ACTION_CLAIM, 'wpcpm_offer=' . $id ); }, array( $t16_two[1], $t16_two[0] ) ) ) );
foreach ( $t16_two as $t16_id ) {
	WPCPM_Sponsor_Offers::set_state( $t16_id, 'ended' );
}

list( $t16_out, $t16_parts ) = tools_parts_outside( '<div class="wpcpm-dashboard wpcpm-ui-on">' . $t16_on . $t16_mine . '</div>' );
list( $t16_bare ) = tools_parts_outside( $t16_on . $t16_mine );
$t16_ids = array_map( static function ( $n ) { return $n->getAttribute( 'id' ); }, iterator_to_array( $t16_mx->query( '//*[@id]' ) ) );
ck( 'every part sits inside the switch\'s root and none is drawn but inside one; no id repeats, and the code\'s description resolves', array( $t16_parts > 0, $t16_out, count( $t16_bare ) > 0, count( $t16_ids ) === count( array_unique( $t16_ids ) ), in_array( 'wpcpm-tools-code-hint', $t16_ids, true ) ), array( true, array(), true, true, true ) );

// The inventory (UI shared parts, Task 17b; bin/stubs/parts-inventory.php): every old class this suite's drawings on
// the Administrator Dashboard's parts print inside the switch's root is one the inventory names, and no other.
ck( 'the inventory: the old classes printed inside the parts are exactly the ones named in bin/stubs/parts-inventory.php', parts_inventory_found(), parts_inventory_pinned( 'sponsor-tools' ) );
/* ---- Report Card tools on the shared parts ---- */

/** Draw one person's tools with an explicit surface and switch. */
function rc_tools_draw( $audience, $uid, $live, $surface = 'report-cards' ) {
	WPCPM_UI::set_live( $live ? array( 'administrator', 'institution', 'report-cards' ) : array( 'administrator', 'institution' ) );
	WPCPM_UI::enter( $surface );
	try {
		return section( $audience, $uid );
	} finally {
		WPCPM_UI::leave();
		WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
	}
}

$rc_tools_old = array();
foreach ( array( 'students' => 20, 'mentors' => 30 ) as $rc_audience => $rc_uid ) {
	$rc_tools_old[ $rc_audience ] = rc_tools_draw( $rc_audience, $rc_uid, false );
}
// Only the date of a claim made during this run varies.
$rc_tools_hashes = array_map( static function ( $html ) use ( $t16_today, $t16_bare_codes, $t16_days ) { return md5( $t16_bare_codes( str_replace( $t16_today, 'TODAY', $t16_days( $html ) ) ) ); }, $rc_tools_old );
ck( 'Report Card tools with their surface off keep the base output md5', $rc_tools_hashes, array( 'students' => '96e6b081a960499a2bbf9f1c0d437df3', 'mentors' => 'a284278fd28f2f3a0156fb852f90b226' ) );
foreach ( array( 'students' => 20, 'mentors' => 30 ) as $rc_audience => $rc_uid ) {
	$rc_old = $rc_tools_old[ $rc_audience ];
	$rc_new = rc_tools_draw( $rc_audience, $rc_uid, true );
	ck( $rc_audience . ' tools are a shelf of the store only on the enabled Report Cards surface: no frame and no heading of their own, the page has both', array(
		substr_count( $rc_new, '<ul class="wpcpm-shelf">' ),
		tools_has( $rc_new, '<li class="wpcpm-shelf__tool wpcpm-shelf__tool--offer">' ),
		tools_has( $rc_old, 'wpcpm-shelf' ),
		preg_match( '#<section|<h[2-6]|wpcpm-tools__offer|wpcpm-ui-list|Your codes#', $rc_new ),
		substr_count( $rc_new, 'id="' . WPCPM_Sponsor_Tools::ANCHOR . '"' ),
	), array( 1, true, false, 0, 0 ) );
	$GLOBALS['faithful_nonces'] = true;
	// The shelf prints a claimed offer's form in the offer's place, so the two orders differ and the forms do not.
	$rc_posts = array( tools_posts( rc_tools_draw( $rc_audience, $rc_uid, true ) ), tools_posts( rc_tools_draw( $rc_audience, $rc_uid, false ) ) );
	sort( $rc_posts[0] );
	sort( $rc_posts[1] );
	ck( $rc_audience . ' tools post identical claim and problem forms on both branches', $rc_posts[0], $rc_posts[1] );
	unset( $GLOBALS['faithful_nonces'] );
	$rc_x = tools_doc( $rc_new );
	$rc_ids = array_map( static function ( $node ) { return $node->getAttribute( 'id' ); }, iterator_to_array( $rc_x->query( '//*[@id]' ) ) );
	ck( $rc_audience . ' tools keep ids unique and codes described by one hint', array( count( $rc_ids ) === count( array_unique( $rc_ids ) ), $rc_x->query( '//*[@data-wpcpm-select and @aria-describedby="wpcpm-tools-code-hint"]' )->length > 0, substr_count( $rc_new, 'id="wpcpm-tools-code-hint"' ) ), array( true, tools_doc( $rc_old )->query( '//*[@data-wpcpm-select]' )->length > 0, substr_count( $rc_old, 'id="wpcpm-tools-code-hint"' ) ) );
	$rc_mine = array_map( static function ( $id ) use ( $rc_uid, $offer ) { return WPCPM_Sponsor_Claims::code_for( $rc_uid, $offer( $id ) ); }, array_keys( WPCPM_Sponsor_Claims::claims_of( $rc_uid ) ) );
	$rc_shown = array();
	foreach ( array_slice( explode( '<li class="wpcpm-shelf__tool', $rc_new ), 1 ) as $rc_row ) {
		preg_match_all( '#class="wpcpm-tools__code"[^>]*>([^<]*)<#', $rc_row, $rc_found );
		$rc_shown = array_merge( $rc_shown, $rc_found[1] );
		if ( (bool) $rc_found[1] !== tools_has( $rc_row, '>Yours</span>' ) || ( $rc_found[1] && tools_has( $rc_row, '="' . WPCPM_Sponsor_Tools::ACTION_CLAIM . '"' ) ) ) {
			$rc_shown[] = 'a row whose tag or button does not fit its code';
		}
	}
	sort( $rc_mine );
	sort( $rc_shown );
	ck( $rc_audience . ' tools show each of their codes once, in its own offer\'s row, which is marked Yours and offers no second claim', array( $rc_shown, count( $rc_mine ) > 0 ), array( $rc_mine, 'students' === $rc_audience ) ); // The mentor claims one below.
	WPCPM_Flash::set( WPCPM_Sponsor_Tools::FLASH, array( 'status' => 'claimed' ), $rc_uid );
	$rc_flash = rc_tools_draw( $rc_audience, $rc_uid, true );
	ck( $rc_audience . ' tools keep the shell outcome once', substr_count( $rc_flash, WPCPM_Dashboard_Card::message( WPCPM_Sponsor_Tools::messages()['claimed'][0], WPCPM_Sponsor_Tools::messages()['claimed'][1] ) ), 1 );
	if ( function_exists( 'wpcpm_layout_keep' ) ) {
		wpcpm_layout_keep( ucfirst( $rc_audience ) . ' Tools: offers and codes', $rc_new, 'students' === $rc_audience ? 'student' : 'mentor' );
		wpcpm_layout_keep( ucfirst( $rc_audience ) . ' Tools: claimed outcome', $rc_flash, 'students' === $rc_audience ? 'student' : 'mentor' );
	}
}

$rc_long_id = $mk( $A, 'Exampletoolwithaveryveryverylongnamexy', array( 'mentors' ), "Examplelongcode1234567890123456789012345678901234567890", 'live' );
$GLOBALS['uid'] = 30;
WPCPM_Sponsor_Claims::claim( $rc_long_id, $GLOBALS['users'][30] );
$rc_long_html = rc_tools_draw( 'mentors', 30, true );
ck( 'a mentor\'s long code stands in its offer\'s row with its whole date and its problem form', array( tools_has( $rc_long_html, 'Examplelongcode1234567890123456789012345678901234567890' ), tools_has( $rc_long_html, 'wpcpm-ui-whole' ), tools_has( $rc_long_html, 'Report a problem with this code' ), tools_doc( $rc_long_html )->query( '//*[@data-wpcpm-select and @aria-describedby="wpcpm-tools-code-hint"]' )->length ), array( true, true, true, 1 ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'Mentor Tools: long claimed code', $rc_long_html, 'mentor' );
}
// How to select a code is said once, to a screen reader: everybody else sees the button Copy beside it.
foreach ( array( 'students' => 20, 'mentors' => 30 ) as $rc_audience => $rc_uid ) {
	ck( $rc_audience . ' tools say once how to select a code, after the shelf, to a screen reader alone', 1 === preg_match( '#</ul><p class="screen-reader-text" id="wpcpm-tools-code-hint">Press a code, or press Enter or Space on it, to select the whole code\.</p>$#', rc_tools_draw( $rc_audience, $rc_uid, true ) ), true );
}
ck( 'the list of links and this section name one address', (bool) preg_match( "#const OFFERS = '" . WPCPM_Sponsor_Tools::ANCHOR . "';#", (string) file_get_contents( __DIR__ . '/../includes/class-wpcpm-resources.php' ) ), true );
// Drawn with nonces as WordPress prints them: under How to use it, closed, the day and the parts' problem form with the
// quiet button (no core nonce id), and every claim is the bordered button of a store's row.
$GLOBALS['faithful_nonces'] = true;
$rc_page = rc_tools_draw( 'mentors', 30, true );
unset( $GLOBALS['faithful_nonces'] );
$rc_codes = '';
$rc_open  = '';
foreach ( array_slice( explode( '<li class="wpcpm-shelf__tool', $rc_page ), 1 ) as $rc_row ) {
	if ( tools_has( $rc_row, '>Yours</span>' ) ) { $rc_codes .= $rc_row; } else { $rc_open .= $rc_row; }
}
ck( 'a claimed offer holds its day and the problem form under How to use it, which is closed', array(
	substr_count( $rc_codes, '<form ' ) > 0,
	substr_count( $rc_page, 'id="_wpnonce"' ),
	substr_count( $rc_codes, '<button type="submit" class="wpcpm-btn wpcpm-btn--quiet">Report a problem with this code</button>' ) === substr_count( $rc_codes, '<form ' ),
	preg_match_all( '#<details class="wpcpm-shelf__how"><summary>How to use it</summary>(?:(?!</details>).)*Claimed <span class="wpcpm-ui-whole">(?:(?!</details>).)*Report a problem with this code</button></form></details>#s', $rc_codes ) === substr_count( $rc_codes, '<form ' ),
	tools_has( $rc_page, 'wpcpm-button' ),
	tools_has( $rc_page, '<details class="wpcpm-shelf__how" open' ),
), array( true, 0, true, true, false, false ) );
ck( 'an offer to claim has the bordered button at its end, and the shelf holds no filled one: Open Playground is the page\'s', array(
	preg_match_all( '#<button type="submit" class="wpcpm-btn wpcpm-btn--secondary">(?:Show me the code|Get my code)</button>#', $rc_open ) >= 1,
	preg_match_all( '#class="wpcpm-btn"#', $rc_page . rc_tools_draw( 'students', 20, true ) ),
), array( true, 0 ) );
ck( 'each offer has the sponsor\'s logo, or the first letter of its name, and the sponsor\'s name under its own', array( substr_count( $rc_page, 'wpcpm-shelf__media--logo' ) === substr_count( $rc_page, '<li class="wpcpm-shelf__tool' ), substr_count( $rc_page, '<span class="wpcpm-shelf__maker">' ) === substr_count( $rc_page, '<li class="wpcpm-shelf__tool' ), tools_has( $rc_page, '<span aria-hidden="true">M</span>' ) ), array( true, true, true ) );
foreach ( WPCPM_Sponsor_Tools::messages() as $rc_status => $rc_message ) {
	WPCPM_Flash::set( WPCPM_Sponsor_Tools::FLASH, array( 'status' => $rc_status ), 30 );
	ck( 'Report Card tools outcome ' . $rc_status . ' uses the shell once', substr_count( rc_tools_draw( 'mentors', 30, true ), WPCPM_Dashboard_Card::message( $rc_message[0], $rc_message[1] ) ), 1 );
}
ck( 'Report Card tools retain the sponsor guides lead once across multiple offers', substr_count( rc_tools_draw( 'mentors', 30, true ), 'Guides from Mango Example' ), 1 );
ck( 'Report Card claimed offers keep the claim date whole within the existing sentence', tools_has( rc_tools_draw( 'mentors', 30, true ), 'Claimed <span class="wpcpm-ui-whole">' ), true );
ck( 'an enabled Administrator surface retains its existing Tools drawing', rc_tools_draw( 'students', 20, true, 'administrator' ), rc_tools_draw( 'students', 20, false, 'administrator' ) );
$rc_sponsor_rows = WPCPM_Sponsors_Index::rows();
$rc_blank_rows = $rc_sponsor_rows;
$rc_blank_rows[ $A ]['name'] = '';
WPCPM_Sponsors_Index::write( $rc_blank_rows, time() );
$rc_blank_sponsor = rc_tools_draw( 'mentors', 30, true );
ck( 'a Report Card offer with a blank sponsor name keeps the existing fallback', tools_has( $rc_blank_sponsor, 'A sponsor' ), true );
WPCPM_Sponsors_Index::write( $rc_sponsor_rows, time() );

echo "\n=== What a claimed offer says stays with its code (1.123.160) ===\n";
// The text, the instructions and More information are how a person uses the code, so they stand under it once it is
// claimed, printed as the offer's card printed them. An offer that is over keeps the row it had: the code and its day.
$kept_id = WPCPM_Sponsor_Offers::create( $A, array( 'title' => 'Example kept offer', 'kind' => 'codes', 'text' => 'Save 10% & <b>more</b>', 'instructions' => "Open the page.\nPaste the <i>code</i>.", 'url' => 'https://example.org/how?a=1&b=2', 'audience' => array( 'mentors', 'managers' ), 'low' => 1, 'expires' => '' ) );
WPCPM_Sponsor_Offers::add_codes( $kept_id, "KEPT-1\nKEPT-2\nKEPT-3\nKEPT-4" );
WPCPM_Sponsor_Offers::set_state( $kept_id, 'live' );
$GLOBALS['settings']['tools_mentors'] = true;
/** The offer's own words as they are printed in a piece of the page: its text, its instructions and its link. */
$kept_says = static function ( $html ) {
	preg_match_all( '#<p class="(?:wpcpm-tools__(?:text|instructions|more)|wpcpm-shelf__(?:about|steps))">.*?</p>|<a [^>]*href="https://example\.org/how[^>]*>More information</a>#s', (string) $html, $m );
	return $m[0];
};
/** One row of the Report Cards' shelf, found by its code. */
$kept_row = static function ( $html, $code ) {
	foreach ( explode( '<li class="wpcpm-shelf__tool', (string) $html ) as $row ) {
		if ( false !== strpos( $row, '>' . $code . '<' ) ) { return $row; }
	}
	return '';
};
$kept_draw = static function ( $audience, $uid, $surface ) {
	WPCPM_UI::set_live( '' === $surface ? array() : array( $surface ) );
	WPCPM_UI::enter( $surface );
	$html = section( $audience, $uid );
	WPCPM_UI::leave();
	WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
	return $html;
};
$kept_card = $kept_says( offer_card( section( 'mentors', 30 ), 'Example kept offer' ) );
ck( 'before the claim the card prints the three, escaped', array( count( $kept_card ), $kept_card[0] ?? '', $kept_card[1] ?? '' ), array( 3, '<p class="wpcpm-tools__text">Save 10% &amp; &lt;b&gt;more&lt;/b&gt;</p>', "<p class=\"wpcpm-tools__instructions\">Open the page.<br />\nPaste the &lt;i&gt;code&lt;/i&gt;.</p>" ) );
$kept_who = array( 'students' => 20, 'mentors' => 30, 'managers' => 1 );
$kept_got = array();
foreach ( $kept_who as $kept_audience => $kept_uid ) {
	WPCPM_Sponsor_Claims::claim( $kept_id, $GLOBALS['users'][ $kept_uid ] );
	$kept_got[ $kept_audience ] = WPCPM_Sponsor_Claims::code_for( $kept_uid, $offer( $kept_id ) );
}
$GLOBALS['enqueued'] = array();
$kept_rows = array();
foreach ( $kept_who as $kept_audience => $kept_uid ) {
	$kept_rows[ $kept_audience ] = $kept_says( code_items( section( $kept_audience, $kept_uid ) )[ $kept_got[ $kept_audience ] ] ?? '' );
}
ck( 'claimed, its row under Your codes prints the same three, for a student, a mentor and the program team alike', $kept_rows, array_fill_keys( array_keys( $kept_who ), $kept_card ) );
ck( 'and so it does on the Administrator Dashboard', $kept_says( code_items( $kept_draw( 'managers', 1, 'administrator' ) )[ $kept_got['managers'] ] ?? '' ), $kept_card );
$kept_parts = array();
foreach ( array( 'students' => 20, 'mentors' => 30 ) as $kept_audience => $kept_uid ) {
	$kept_parts[ $kept_audience ] = $kept_row( $kept_draw( $kept_audience, $kept_uid, 'report-cards' ), $kept_got[ $kept_audience ] );
}
$kept_notes = array( '<p class="wpcpm-shelf__about">Save 10% &amp; &lt;b&gt;more&lt;/b&gt;</p>', "<p class=\"wpcpm-shelf__steps\">Open the page.<br />\nPaste the &lt;i&gt;code&lt;/i&gt;.</p>", '<a href="https://example.org/how?a=1&b=2" rel="external noopener">More information</a>' );
ck( 'on both Report Cards the row holds the text, the instructions and the link, escaped', array_map( $kept_says, $kept_parts ), array( 'students' => $kept_notes, 'mentors' => $kept_notes ) );

// Copy, as the site's other Copy buttons are made: it names the code by its id and carries the words copy.js says in the
// status beside it. Every code has one, a link among them, and the script is on the page.
$kept_copy = static function ( $html ) {
	$x   = new DOMXPath( ( static function () use ( $html ) { $d = new DOMDocument(); libxml_use_internal_errors( true ); $d->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>' ); libxml_clear_errors(); return $d; } )() );
	$out = array();
	foreach ( $x->query( '//*[contains(concat(" ", @class, " ")," wpcpm-tools__code ")]' ) as $code ) {
		$b     = $x->query( '//button[@type="button" and @data-wpcpm-copy="#' . $code->getAttribute( 'id' ) . '"]' );
		$out[] = array( trim( $code->textContent ), $b->length, $b->length ? array( $b->item( 0 )->firstChild->textContent, $b->item( 0 )->getAttribute( 'data-wpcpm-copied' ), $b->item( 0 )->getAttribute( 'data-wpcpm-select-hint' ), $x->query( './*[@class="wpcpm-copy__status" and @role="status" and @aria-live="polite"]', $b->item( 0 )->parentNode )->length, $x->query( './*[@id="' . $code->getAttribute( 'id' ) . '"]', $b->item( 0 )->parentNode )->length ) : null );
	}
	sort( $out );
	return $out;
};
$kept_words = array( 'Copy', 'Copied.', 'Selected. Copy it with your keyboard.', 1, 1 );
$kept_want  = static function ( $uid ) use ( $kept_words, $offer ) {
	$out = array_map( static function ( $id ) use ( $uid, $offer, $kept_words ) { return array( WPCPM_Sponsor_Claims::code_for( $uid, $offer( $id ) ), 1, $kept_words ); }, array_keys( WPCPM_Sponsor_Claims::claims_of( $uid ) ) );
	sort( $out );
	return $out;
};
ck( 'each code has its own Copy button beside it, which names that code and says how it went', $kept_copy( section( 'students', 20 ) ), $kept_want( 20 ) );

// The script itself, run by node on a stand-in for the page: until 1.123.190 a code drawn as a button was copied as an
// empty text, because a button has a value too, and "Copied." was said over it.
$copy_node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );
if ( '' === $copy_node ) {
	echo "skip the script was not run: node is not on the path\n";
} else {
	$copy_ran = json_decode( (string) shell_exec( escapeshellarg( $copy_node ) . ' ' . escapeshellarg( __DIR__ . '/js/copy.js' ) . ' ' . escapeshellarg( dirname( __DIR__ ) . '/assets/js/copy.js' ) . ' 2>&1' ), true );
	ck( 'Copy takes the code itself, as a button and as a link, and of a field what stands in it now', $copy_ran['copied'] ?? $copy_ran, array( '#button' => 'CODE-EXAMPLE-1', '#link' => 'https://example.org/claim', '#textarea' => '<a>typed</a>', '#input' => 'typed' ) );
	ck( '  and says so', $copy_ran['said'] ?? null, array( '#button' => 'Copied.', '#link' => 'Copied.', '#textarea' => 'Copied.', '#input' => 'Copied.' ) );
}
ck( 'on the Report Cards and on the Administrator Dashboard too', array( $kept_copy( $kept_draw( 'students', 20, 'report-cards' ) ), $kept_copy( $kept_draw( 'managers', 1, 'administrator' ) ) ), array( $kept_want( 20 ), $kept_want( 1 ) ) );
ck( 'a code that is a link has one as well', $kept_copy( section( 'students', 22 ) ), array( array( 'https://cirrus-example.example/checkout?code=WPCREDITS', 1, $kept_words ) ) );
ck( 'and the copy script is on the page, which it is not for somebody who holds no code', array( in_array( 'wpcpm-copy', $GLOBALS['enqueued'], true ), ( static function () { $GLOBALS['enqueued'] = array(); section( 'students', 21 ); return $GLOBALS['enqueued']; } )() ), array( true, array() ) );

// An offer that is over: what it shows today stays the rule.
$kept_over = array( 'ended, live before' => $kept_says( code_items( section( 'students', 20 ) )['D-1'] ?? 'no row' ) );
foreach ( array( 'paused' => array( 'paused', '' ), 'past its last day' => array( 'live', '2020-01-01' ), 'ended' => array( 'ended', '' ) ) as $kept_label => $kept_state ) {
	update_post_meta( $kept_id, WPCPM_Sponsor_Offers::META_STATE, $kept_state[0] );
	update_post_meta( $kept_id, WPCPM_Sponsor_Offers::META_EXPIRES, $kept_state[1] );
	$kept_item = code_items( section( 'students', 20 ) )[ $kept_got['students'] ] ?? '';
	$kept_over[ $kept_label ] = array( $kept_says( $kept_item ), $kept_says( $kept_row( $kept_draw( 'students', 20, 'report-cards' ), $kept_got['students'] ) ), false !== strpos( $kept_item, 'Report a problem with this code' ) );
}
ck( 'an offer that is paused, past its last day or ended keeps the code, its day and its problem form, and none of the three', $kept_over, array( 'ended, live before' => array(), 'paused' => array( array(), array(), true ), 'past its last day' => array( array(), array(), true ), 'ended' => array( array(), array(), true ) ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	update_post_meta( $kept_id, WPCPM_Sponsor_Offers::META_STATE, 'live' );
	update_post_meta( $kept_id, WPCPM_Sponsor_Offers::META_EXPIRES, '' );
	wpcpm_layout_keep( 'Student Tools: a claimed offer with its text', $kept_draw( 'students', 20, 'report-cards' ), 'student' );
}

printf( "\n%s (%d checks)\n", $fail ? "$fail FAILED" : 'ALL PASS', $checks );
exit( $fail ? 1 : 0 );
