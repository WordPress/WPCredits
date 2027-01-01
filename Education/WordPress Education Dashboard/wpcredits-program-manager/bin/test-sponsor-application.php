<?php
/**
 * The sponsor application form: its guards, its questions, its two logos and its two mails.
 *
 * Design spec of 4 September 2026, section 9.2. What each block pins, and why:
 *
 * - **The base's spelling, pinned here.** The columns an application is stored under, and the
 *   three choices of `Sponsorship options`, are compared byte for byte against the words the
 *   Airtable form used, written out in this suite since the Sponsors table's fixture went with
 *   the sync (1.111.0): an application already on file keeps its answers under these exact
 *   strings. The apostrophe in "Anything else you'd like to share." is ASCII, unlike the
 *   institution table's U+2019, and the full stop is part of the name.
 * - **A label is the company's words and a key is the base's.** The name of the company, the
 *   person to contact and their address are asked in plain words (1.123.27) over the columns
 *   `Company Name`, `Contact Person Full Name` and `Contact Email`; the eight columns and the
 *   field name each posts under, hashed from the column, are pinned as they were, so only the
 *   label beside a field moved.
 * - **The support question is no longer asked** (1.123.12). "How would you like to support WP
 *   Credits?" and its note on tools are gone from the form, since the tiers cover them: nothing
 *   draws, requires or stores it, an application without it is taken, and a stale form that posts
 *   it anyway is taken with the answer left out. An application filed before keeps its answer, and
 *   the answers table shows it to an Administrator as an older answer; one filed since has no row
 *   for it at all. With the tiers not announced the support group asks nothing, so it is not drawn.
 * - **The tier question is asked only once the tiers are announced** (1.113.0). While the
 *   switch is off the form draws nothing about the tiers, and a tier posted anyway is dropped
 *   rather than refused, so the answer is stored empty; once it is on, the question is the
 *   support group's one question, six optional radios in the ladder's order, and its answer is a
 *   key the question offers or nothing. The manager's surfaces read it whatever the switch says:
 *   the answers table prints its label, never its key; the queue row says "Considering:" and the
 *   tier, or "Tier: not sure yet", branched on the key; and the queue's facts carry both.
 * - **The question says "level", and opens what each level includes** (1.123.24). A closed section
 *   after the radios holds the well-formed levels `wpcpm_partner_levels` hands over, in order and
 *   escaped, and a line comparing them on the Partners page in a new tab; with none, the hint links
 *   the page instead; while the page has no address, neither link is drawn.
 * - **The seven guards run in the institution form's order**, through `WPCPM_Form_Guard`, and
 *   each one is exercised at its boundary with real submissions rather than by calling the guard.
 * - **Consent is a precondition and nothing else will do.** Absent, `"0"`, `"yes"` and `""` each
 *   refuse the whole submission and store nothing; a refusal hands back every answer and never
 *   the tick.
 * - **The two logos go through the image handler, after both ceilings and before storage.** An
 *   SVG named `.png` is a problem on the logo question, nothing is stored, and the answers come
 *   back; a spam row stores no attachment, and neither does a row the day's degrade is holding
 *   (FANON-3); an accepted file lands in the Media Library with author 0 and the title the logo
 *   card uses.
 * - **A re-send straight after a bounce is held, not filed as spam.** The redrawn form carries a
 *   token minted at the redraw, so the applicant who fixes one answer and presses Send inside
 *   six seconds used to be answered "sent" while the row went where nobody looks (FANON-1).
 * - **Duplicates are two flags and no hold.** Another open application with the same address or
 *   name, and a sponsor already in the index with the same name or website host. Both rows stay
 *   new, both flags are read back by the queue.
 * - **Two mails, gated differently.** The applicant hears for every row that is not spam; the
 *   managers only for a `new` one, through the sponsors module's own setting.
 * - **An opened application is read on the Sponsors screen and decided on the Administrator
 *   Dashboard.** One the dashboard's card lists draws no decision and links to its own item there;
 *   one past the card's window, a rejected or spam one and an approved one keep here what the card
 *   cannot reach, under one heading that says why. The queue card says the same and links there.
 *
 * `WPCPM_Form_Guard`, `WPCPM_Ceiling`, `WPCPM_Request`, `WPCPM_Field_Value`, `WPCPM_Image_Upload`,
 * `WPCPM_Sponsors_Index`, `WPCPM_Sponsor_Tiers` and `WPCPM_Roles` are the real files; the tiers
 * read their switch through the `WPCPM_Settings` stand-in below, off until a check turns it on.
 * Real GD images and a real editor stand-in, as bin/test-image-upload.php uses.
 *
 * Run from the plugin root:  php bin/test-sponsor-application.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opts']        = array();
$GLOBALS['autoload']    = array();
$GLOBALS['posts']       = array();
$GLOBALS['pmeta']       = array();
$GLOBALS['transients']  = array();
$GLOBALS['mail']        = array();
$GLOBALS['managermail'] = array();
$GLOBALS['settings']    = array();
$GLOBALS['policy']      = 'https://example.test/privacy/';
$GLOBALS['caps']        = false;
$GLOBALS['uid']         = 0;
$GLOBALS['next_id']     = 500;
$GLOBALS['clock']       = 1788322400;
$GLOBALS['disallowed']  = false;
$GLOBALS['password']    = 0;
$GLOBALS['enqueued']    = array();
$GLOBALS['nocache']     = 0;
$GLOBALS['on_page']     = 0;
$GLOBALS['attachments'] = array();
$GLOBALS['store_fails'] = false;

class WP_Error {
	public $code = '';
	public $message = '';
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
/** Who may read a page, as its Program access box says: everybody, unless a check gives the page another level. */
class WPCPM_Content_Access {
	public static function get_level( $post ) {
		return $GLOBALS['access'][ $post instanceof WP_Post ? $post->ID : (int) $post ] ?? 'public';
	}
}

class WP_Post {
	public $ID = 0, $post_type = '', $post_status = '', $post_password = '', $post_author = 0, $post_title = '', $post_name = '', $post_date = '', $post_modified_gmt = '';
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function number_format_i18n( $n ) { return (string) $n; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr__( $s, $d = null ) { return esc_attr( $s ); }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
// The tags the call allows, and no others, with their attributes as written.
function wp_kses( $html, $allowed = array() ) { return strip_tags( (string) $html, array() === $allowed ? '' : '<' . implode( '><', array_keys( $allowed ) ) . '>' ); }
function esc_url( $u ) { return (string) $u; }
function esc_url_raw( $u, $protocols = null ) { return preg_match( '#^https?://[^\s<>"]+$#i', (string) $u ) ? (string) $u : ''; }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function sanitize_email( $s ) { return trim( (string) $s ); }
function is_email( $s ) { return (bool) preg_match( '/^[^@\s]+@[^@\s.]+\.[^@\s]+$/', (string) $s ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_html_class( $c ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
function sanitize_file_name( $s ) { return preg_replace( '/[^A-Za-z0-9_.-]/', '-', (string) $s ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : stripslashes( (string) $v ); }
function absint( $v ) { return abs( (int) $v ); }
function checked( $a, $b = true, $echo = true ) { return $a === $b ? ' checked="checked"' : ''; }
function shortcode_atts( $pairs, $atts, $shortcode = '' ) {
	$out = array();
	foreach ( $pairs as $name => $default ) {
		$out[ $name ] = array_key_exists( $name, (array) $atts ) ? $atts[ $name ] : $default;
	}
	return $out;
}
function add_action( $h, $c, $p = 10, $a = 1 ) { $GLOBALS['hooks'][] = $h; }
function add_filter( $h, $c, $p = 10, $a = 1 ) {}
function add_shortcode( $t, $c ) {}
function register_post_type( $t, $a = array() ) { $GLOBALS['post_types'][ $t ] = $a; return (object) $a; }
// A filter a check hooks is called with the value (1.123.24, for `wpcpm_partner_levels`); any other
// hands the value back.
function apply_filters( $hook, $value, ...$args ) { return isset( $GLOBALS['filtered'][ $hook ] ) ? call_user_func( $GLOBALS['filtered'][ $hook ], $value, ...$args ) : $value; }
function wp_check_comment_disallowed_list( $author, $email, $url, $comment, $ip, $agent ) { return (bool) $GLOBALS['disallowed']; }
function wp_style_is( $h, $l = 'enqueued' ) { return false; }
function wp_script_is( $h, $l = 'enqueued' ) { return false; }
function wp_register_style( $h, $s, $d = array(), $v = false ) {}
function wp_register_script( $h, $s, $d = array(), $v = false, $f = false ) {}
function wp_enqueue_style( $h ) { $GLOBALS['enqueued'][] = $h; }
function wp_enqueue_script( $h ) { $GLOBALS['enqueued'][] = $h; }
require_once __DIR__ . '/stubs/caps.php';
require_once __DIR__ . '/stubs/settings-link.php';
require_once __DIR__ . '/stubs/parts-inventory.php';
require_once __DIR__ . '/stubs/temp-dir.php';
require_once __DIR__ . '/stubs/cleaners.php';
require_once __DIR__ . '/stubs/specialchars.php';
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function home_url( $p = '/' ) { return 'https://example.test' . $p; }
function get_privacy_policy_url() { return (string) $GLOBALS['policy']; }
function nocache_headers() { ++$GLOBALS['nocache']; }
function wp_using_ext_object_cache() { return false; }
function wp_cache_delete( $k, $g = '' ) { return true; }
function is_page( $id = 0 ) { return (int) $id === (int) ( $GLOBALS['on_page'] ?? 0 ); }
function wp_date( $f, $t = null, $z = null ) { return gmdate( $f, null === $t ? time() : (int) $t ); }
function human_time_diff( $a, $b = 0 ) { return '2 hours'; }
function wp_parse_args( $a, $d ) { return array_merge( $d, (array) $a ); }
function wp_parse_url( $u, $c = -1 ) { return -1 === $c ? parse_url( (string) $u ) : parse_url( (string) $u, $c ); }
function trailingslashit( $s ) { return rtrim( (string) $s, '/' ) . '/'; }

/**
 * This run's own temporary directory, removed with what it holds when the run ends
 * (bin/stubs/temp-dir.php). The image handler writes its copies here, and three checks below
 * count them: in the system temp directory, which every suite running at the same time shares,
 * a sweep deleted another run's copies and the counts counted them (the final fix wave, item 1).
 * The fixtures and the uploads folder live in it too, so nothing this suite writes outlives it,
 * and a folder an earlier run under this process ID left behind is cleared before the first
 * use, so the counts count this run's copies and nobody else's.
 *
 * @return string With a trailing slash, as core's.
 */
function get_temp_dir() {
	return wpcpm_test_temp_dir();
}

function add_query_arg( ...$args ) {
	$pairs = is_array( $args[0] ) ? $args[0] : array( $args[0] => $args[1] );
	$url   = is_array( $args[0] ) ? $args[1] : $args[2];
	// Before the fragment, as WordPress puts them.
	$frag = (string) strstr( $url, '#' );
	$url  = '' !== $frag ? substr( $url, 0, -strlen( $frag ) ) : $url;
	foreach ( $pairs as $key => $value ) {
		$url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . $key . '=' . rawurlencode( (string) $value );
	}
	return $url . $frag;
}
function wp_safe_redirect( $to ) { throw new Exception( 'redirect: ' . $to ); }
function wp_die( $m = '', $c = 0 ) { throw new Exception( 'wp_die: ' . $m ); }
function wp_nonce_ays( $action ) { throw new Exception( 'wp_die: ays ' . $action ); }
function wp_get_referer() { return 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors&tab=queue'; }

function wp_hash( $data, $scheme = 'auth' ) { return md5( 'test-salt|' . (string) $data ); }
function wp_create_nonce( $action = -1 ) { return 'nonce-' . $action; }
function wp_verify_nonce( $nonce, $action = -1 ) { return 'nonce-' . $action === (string) $nonce ? 1 : false; }
function wp_generate_password( $length = 12, $special = true, $extra = false ) {
	return substr( str_repeat( 'AbCdEf0123456789', 4 ), 0, (int) $length - 4 ) . sprintf( '%04d', ++$GLOBALS['password'] );
}

function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; $GLOBALS['autoload'][ $k ] = $a; return true; }
function add_option( $k, $v, $x = '', $a = null ) {
	if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; }
	$GLOBALS['opts'][ $k ]     = $v;
	$GLOBALS['autoload'][ $k ] = $a;
	return true;
}
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function get_transient( $k ) { return array_key_exists( $k, $GLOBALS['transients'] ) ? $GLOBALS['transients'][ $k ] : false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }

function get_post_meta( $id, $key = '', $single = false ) {
	$rows = $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? array();
	if ( $single ) { return $rows ? $rows[0] : ''; }
	return $rows;
}
// As core's: what is written is unslashed first, at any depth, so words reach it as slashed copies.
function add_post_meta( $id, $key, $value, $unique = false ) { $GLOBALS['pmeta'][ (int) $id ][ $key ][] = stripslashes_deep( $value ); return true; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['pmeta'][ (int) $id ][ $key ] = array( stripslashes_deep( $value ) ); return true; }
function wp_slash( $v ) { if ( is_array( $v ) ) { return array_map( 'wp_slash', $v ); } return is_string( $v ) ? addslashes( $v ) : $v; }
function stripslashes_deep( $v ) { return is_array( $v ) ? array_map( 'stripslashes_deep', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function delete_post_meta( $id, $key ) { unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ); return true; }

function wp_insert_post( $a, $error = false ) {
	if ( ! empty( $GLOBALS['post_fails'] ) ) {
		return $error ? new WP_Error( 'wpcpm_test_insert', 'refused' ) : 0;
	}
	$post                          = new WP_Post();
	$post->ID                      = $GLOBALS['next_id']++;
	$post->post_type               = $a['post_type'] ?? 'post';
	$post->post_status             = $a['post_status'] ?? 'publish';
	$post->post_author             = (int) ( $a['post_author'] ?? 0 );
	// WordPress runs a title through kses on the way in for anybody without `unfiltered_html`,
	// which every applicant is, and kses normalizes a bare `&` to `&amp;`. Modeled here since
	// the S5 fix wave, because the duplicate and in-base comparisons used to read this field
	// and so missed every company with an ampersand in its name. Unslashed as core's insert
	// unslashes it, so a title handed over as it stands loses a backslash.
	$post->post_title              = str_replace( '&', '&amp;', stripslashes( (string) ( $a['post_title'] ?? '' ) ) );
	$post->post_name               = (string) ( $a['post_name'] ?? '' );
	$post->post_date               = gmdate( 'Y-m-d H:i:s', $GLOBALS['clock'] );
	$post->post_modified_gmt       = $post->post_date;
	$GLOBALS['clock']             += 60;
	$GLOBALS['posts'][ $post->ID ] = $post;
	return $post->ID;
}
function get_post( $id ) { return $GLOBALS['posts'][ (int) $id ] ?? null; }
function get_post_status( $id ) { $p = get_post( $id ); return $p ? $p->post_status : false; }
function get_post_time( $f = 'U', $gmt = false, $post = null, $translate = false ) { return $post instanceof WP_Post ? (int) strtotime( $post->post_date . ' UTC' ) : 0; }
function get_permalink( $id ) { return $GLOBALS['permalinks'][ (int) $id ] ?? 'https://example.test/sponsor-application/'; }
function get_page_by_path( $slug ) { foreach ( $GLOBALS['posts'] as $p ) { if ( 'page' === $p->post_type && $slug === ( $GLOBALS['slugs'][ $p->ID ] ?? '' ) ) { return $p; } } return null; }
function wp_delete_post( $id, $force = false ) { unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ] ); return true; }

/** `get_posts()` as this class uses it: one type, one status, one IN clause, oldest first by default, or newest-by-meta for `decided_posts()` (1.98.1). */
function get_posts( $a = array() ) {
	// Every query is kept, so a check can count what a read asked for (Scan release 2, Task 8).
	$GLOBALS['asked'][] = $a;
	$out = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $a['post_type'] ) && $post->post_type !== $a['post_type'] ) { continue; }
		if ( isset( $a['post_status'] ) && 'any' !== $a['post_status'] && $post->post_status !== $a['post_status'] ) { continue; }
		if ( ! empty( $a['meta_query'] ) ) {
			foreach ( $a['meta_query'] as $clause ) {
				if ( ! is_array( $clause ) || ! isset( $clause['key'] ) ) { continue; }
				$have = get_post_meta( $post->ID, $clause['key'], true );
				if ( isset( $clause['compare'] ) && 'IN' === $clause['compare'] ) {
					if ( ! in_array( $have, (array) $clause['value'], true ) ) { continue 2; }
				} elseif ( $have !== $clause['value'] ) {
					continue 2;
				}
			}
		}
		// The store (1.111.0) asks a bare meta_key/meta_value pair, not meta_query, and wants an
		// exact match: decided_posts() below also sets meta_key, but only to order by it, never
		// alongside a meta_value, so this leaves that call alone.
		if ( isset( $a['meta_key'] ) && array_key_exists( 'meta_value', $a ) && (string) get_post_meta( $post->ID, $a['meta_key'], true ) !== (string) $a['meta_value'] ) {
			continue;
		}
		$out[] = $post;
	}
	// decided_posts() (1.98.1) orders by a meta value instead of the post date; this is the
	// one other shape this class asks for, so it is the one other shape this stub answers.
	// Since 1.99.0 it names the tiebreak too - array( 'meta_value_num' => 'DESC', 'ID' =>
	// 'DESC' ) - and a stub that ignored the second key would let the suite pass on a bound
	// MySQL settles at random. A tie with no ID key keeps the order the rows came in, which is
	// as much as an ORDER BY on one column promises.
	$orderby = isset( $a['orderby'] ) ? $a['orderby'] : '';
	$by_meta = isset( $a['meta_key'] ) && ( 'meta_value_num' === $orderby || ( is_array( $orderby ) && isset( $orderby['meta_value_num'] ) ) );
	if ( $by_meta ) {
		$meta_key = $a['meta_key'];
		$desc     = is_array( $orderby ) ? 'DESC' === $orderby['meta_value_num'] : ( isset( $a['order'] ) && 'DESC' === $a['order'] );
		$by_id    = is_array( $orderby ) && isset( $orderby['ID'] ) ? ( 'DESC' === $orderby['ID'] ? -1 : 1 ) : 0;
		usort( $out, function ( $x, $y ) use ( $meta_key, $desc, $by_id ) {
			$cmp = (int) get_post_meta( $x->ID, $meta_key, true ) - (int) get_post_meta( $y->ID, $meta_key, true );
			if ( 0 !== $cmp ) { return $desc ? -$cmp : $cmp; }
			return $by_id * ( $x->ID - $y->ID );
		} );
	} else {
		// Oldest first, then by ID when the query names it. A tie the query does not settle keeps
		// the order the rows came in, as with the meta order above: a stub that settled it by ID
		// anyway would let the suite pass on an order MySQL leaves open.
		$tie = is_array( $orderby ) && isset( $orderby['ID'] ) ? ( 'DESC' === $orderby['ID'] ? -1 : 1 ) : 0;
		usort( $out, function ( $x, $y ) use ( $tie ) {
			$by_date = strcmp( $x->post_date, $y->post_date );
			return 0 !== $by_date ? $by_date : $tie * ( $x->ID - $y->ID );
		} );
	}
	if ( isset( $a['numberposts'] ) && (int) $a['numberposts'] > 0 ) {
		$out = array_slice( $out, 0, (int) $a['numberposts'] );
	}
	if ( isset( $a['fields'] ) && 'ids' === $a['fields'] ) {
		return array_map( function ( $p ) { return $p->ID; }, $out );
	}
	return $out;
}

// The Media Library, in miniature: the image handler's store() writes a real file into a
// temporary uploads directory and records the attachment here.
function wp_upload_dir() { $dir = wpcpm_test_temp_dir() . 'uploads'; if ( ! is_dir( $dir ) ) { mkdir( $dir ); } return array( 'path' => $dir, 'url' => 'https://example.test/uploads', 'error' => false ); }
function wp_unique_filename( $dir, $name ) { $i = 0; $try = $name; while ( file_exists( $dir . '/' . $try ) ) { $try = preg_replace( '/(\.[a-z]+)$/', '-' . ( ++$i ) . '$1', $name ); } return $try; }
function wp_insert_attachment( array $a, $file, $parent = 0, $wp_error = false ) {
	if ( ! empty( $GLOBALS['store_fails'] ) ) { return new WP_Error( 'wpcpm_test_attach', 'refused' ); }
	$id = 200 + count( $GLOBALS['attachments'] );
	// The arguments unslashed, as core's insert unslashes them; the file as it is handed over.
	$GLOBALS['attachments'][ $id ] = array_merge( stripslashes_deep( $a ), array( 'file' => $file ) );
	return $id;
}
function wp_generate_attachment_metadata( $id, $file ) { return array( 'file' => basename( $file ) ); }
function wp_update_attachment_metadata( $id, $data ) { return true; }
function wp_delete_file( $p ) { if ( file_exists( $p ) ) { unlink( $p ); } }
function wp_get_attachment_url( $id ) { return isset( $GLOBALS['attachments'][ $id ] ) ? 'https://example.test/uploads/' . basename( $GLOBALS['attachments'][ $id ]['file'] ) : false; }
class WPCPM_Test_Editor {
	private $path;
	public function __construct( $path ) { $this->path = $path; }
	public function save( $dest, $mime = null ) { copy( $this->path, $dest ); $size = getimagesize( $dest ); return array( 'path' => $dest, 'file' => basename( $dest ), 'width' => $size[0], 'height' => $size[1], 'mime-type' => $size['mime'] ); }
}
function wp_get_image_editor( $path ) { return new WPCPM_Test_Editor( $path ); }

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

/* ---- the other pieces, stubbed to their contracts ----------------------- */

class WPCPM_Mentors_Sync {
	public static function is_record_id( $value ) { return (bool) preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) ); }
}
class WPCPM_Settings {
	public static function get() { return $GLOBALS['settings']; }
	public static function get_value( $key, $fallback = null ) { return array_key_exists( $key, $GLOBALS['settings'] ) ? $GLOBALS['settings'][ $key ] : $fallback; }
}
class WPCPM_Mail {
	public static function send_to( $email, $context, $build, $locale = '' ) {
		if ( ! is_email( $email ) || ! is_callable( $build ) ) { return false; }
		if ( ! empty( $GLOBALS['mail_fails'] ) ) { return false; }
		$mail              = (array) call_user_func( $build, $email );
		$mail['to']        = $email;
		$mail['context']   = $context;
		$GLOBALS['mail'][] = $mail;
		return true;
	}
	public static function site_name() { return 'WordPress Education'; }
	// The manager's Reply-To, at its contract, for the question part 2 sends.
	public static function reply_to( $person ) { return is_object( $person ) && '' !== (string) $person->user_email ? array( 'Reply-To: ' . $person->user_email ) : array(); }
}
class WPCPM_Institutions {
	const FLASH = 'institutions';
	public static function notify_managers( $context, $build, $setting_key = 'agreement_notify' ) {
		if ( ! is_callable( $build ) ) { return 0; }
		$mail                     = (array) call_user_func( $build, null );
		$mail['context']          = $context;
		$mail['setting']          = $setting_key;
		$GLOBALS['managermail'][] = $mail;
		return 1;
	}
}

require_once __DIR__ . '/stubs/posts.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin-redirects.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-typed-text.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ceiling.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-field-value.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-guard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-image-upload.php';
// The template registry, which every email's builder fills its words from since 1.122.22.
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-catalog.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-templates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-index.php';
// The tier ladder, for the tier question's six choices and the switch that gates it (1.113.0).
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-tiers.php';
// The Partners page, whose address the level question links to its levels by (1.123.24).
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-page.php';
require_once __DIR__ . '/stubs/scroll-regions.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-application.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-form.php';
// The shared parts, which the Administrator Dashboard's decisions and details are drawn on alone since their old
// branch left (Task 18b), with what they ask of WordPress.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';
if ( ! function_exists( 'is_admin' ) ) {
	function is_admin() { return false; }
}
if ( ! function_exists( '_doing_it_wrong' ) ) {
	function _doing_it_wrong( $function, $message, $version ) { $GLOBALS['doing_it_wrong'][] = $message; }
}

$fail = 0; $checks = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $checks;
	++$checks;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? "ok   " : "FAIL " ) . $label . "\n";
	if ( ! $ok ) {
		echo "       expected: " . var_export( $expected, true ) . "\n";
		echo "       actual:   " . var_export( $actual, true ) . "\n";
	}
}

/**
 * The tiers announced, and the Partners page in a state: the level question is asked only while both say so.
 *
 * @param string|null $page     The page's status, or null for no page at all.
 * @param string      $password The page's password, or '' for none.
 * @param string      $access   Who may read it, as its Program access box says.
 */
function tiers_on( $page = 'publish', $password = '', $access = 'public' ) {
	$GLOBALS['settings']['sponsor_tiers_live'] = true;
	$GLOBALS['access']                         = array( 44 => $access );

	if ( null === $page ) {
		unset( $GLOBALS['posts'][44], $GLOBALS['permalinks'][44], $GLOBALS['opts'][ WPCPM_Sponsors_Page::OPT_PAGE ] );
		return;
	}

	$partners                = new WP_Post();
	$partners->ID            = 44;
	$partners->post_type     = 'page';
	$partners->post_status   = $page;
	$partners->post_title    = 'Partners';
	$partners->post_password = $password;

	$GLOBALS['posts'][44]      = $partners;
	$GLOBALS['permalinks'][44] = 'https://example.test/partners/';
	$GLOBALS['opts'][ WPCPM_Sponsors_Page::OPT_PAGE ] = 44;
}

/**
 * Forget every option, post, transient, attachment and message, and put the site back in a
 * state where the form renders: applications on, a published page, an index, and a privacy page of
 * the site's own, which the form no longer links (1.123.24) and which the suite checks it ignores.
 */
function reset_world() {
	$GLOBALS['opts']        = array();
	$GLOBALS['autoload']    = array();
	$GLOBALS['posts']       = array();
	$GLOBALS['pmeta']       = array();
	$GLOBALS['transients']  = array();
	$GLOBALS['mail']        = array();
	$GLOBALS['managermail'] = array();
	$GLOBALS['attachments'] = array();
	$GLOBALS['caps']        = false;
	$GLOBALS['uid']         = 0;
	$GLOBALS['policy']      = 'https://example.test/privacy/';
	$GLOBALS['disallowed']  = false;
	$GLOBALS['post_fails']  = false;
	$GLOBALS['store_fails'] = false;
	$GLOBALS['enqueued']    = array();
	$GLOBALS['nocache']     = 0;
	$GLOBALS['on_page']     = 0;
	$GLOBALS['slugs']       = array();
	$GLOBALS['filtered']    = array();
	$GLOBALS['permalinks']  = array();
	$GLOBALS['settings']    = array(
		'sponsor_applications_enabled' => true,
		'application_trusted_proxy'    => '',
		'logo_max_kb'                  => 1024,
	);

	$_POST                      = array();
	$_GET                       = array();
	$_FILES                     = array();
	$_SERVER['REMOTE_ADDR']     = '203.0.113.7';
	$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (test)';
	unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );

	$page              = new WP_Post();
	$page->ID          = 42;
	$page->post_type   = 'page';
	$page->post_status = 'publish';
	$page->post_title  = 'Sponsor the WordPress Credits Program';
	$page->post_date   = '2026-09-01 09:00:00';

	$GLOBALS['posts'][42] = $page;
	$GLOBALS['slugs'][42] = 'sponsor-application';
	$GLOBALS['opts'][ WPCPM_Sponsor_Application::OPT_PAGE ] = 42;

	$policy                    = new WP_Post();
	$policy->ID                = 43;
	$policy->post_type         = 'page';
	$policy->post_status       = 'publish';
	$policy->post_title        = 'Privacy';
	$policy->post_date         = '2026-08-01 09:00:00';
	$policy->post_modified_gmt = '2026-08-20 11:30:00';

	$GLOBALS['posts'][43]                          = $policy;
	$GLOBALS['opts']['wp_page_for_privacy_policy'] = 43;

	// An index of two sponsors, written through the real index class: one whose name is stored
	// with the trailing space the base keeps, one whose website carries www and a path.
	WPCPM_Sponsors_Index::write(
		array(
			'recSPN00000000001' => array( 'name' => 'Widgetry Ltd ', 'website' => 'https://www.widgetry.example/about', 'status' => 'Approved', 'contact_email' => 'administrator@example.test' ),
			'recSPN00000000002' => array( 'name' => 'Old Sponsor', 'website' => 'old-sponsor.example', 'status' => 'Paused', 'contact_email' => 'administrator@example.test' ),
		),
		1757000000
	);
}

/** A dwell token of a given age, signed the way the guard signs one for this form, or for another form when given its scope. */
function dwell_token( $age = 30, $scope = WPCPM_Sponsor_Application::DWELL_SCOPE ) {
	$issued = time() - (int) $age;
	$random = wp_generate_password( 12, false, false );

	return $issued . '.' . $random . '.' . substr( wp_hash( $scope . '|' . $issued . '|' . $random . '|' . wp_create_nonce( WPCPM_Sponsor_Application::ACTION_SUBMIT ) ), 0, 32 );
}

/** The answers a good application carries, keyed by form key. */
function answers( array $overrides = array() ) {
	$values = array(
		'Company Name'                      => 'Gadgetry Inc',
		'Website'                           => 'gadgetry.example',
		'Contact Person Full Name'          => 'Sam Sponsor',
		'Contact Email'                     => 'administrator@example.test',
		"Anything else you'd like to share." => 'We make gadgets and would like to help.',
		'Privacy Policy Compliance'         => '1',
	);

	foreach ( $overrides as $column => $value ) {
		if ( null === $value ) {
			unset( $values[ $column ] );
			continue;
		}

		$values[ $column ] = $value;
	}

	$posted = array();

	foreach ( $values as $column => $value ) {
		$posted[ WPCPM_Sponsor_Application::form_key( $column ) ] = $value;
	}

	return $posted;
}

/** A real PNG on disk. */
function png( $w, $h ) {
	$p  = wpcpm_test_tempnam( 'wpcpm-sapp-', 'png' );
	$im = imagecreatetruecolor( $w, $h );
	imagefill( $im, 0, 0, imagecolorallocate( $im, 30, 30, 200 ) );
	imagepng( $im, $p );

	return $p;
}

/** A file that claims to be a PNG and is an SVG. */
function fake_svg() {
	$p = wpcpm_test_tempnam( 'wpcpm-sapp-', 'png' );
	file_put_contents( $p, '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="300" height="100"><script>alert(1)</script></svg>' );

	return $p;
}

/**
 * Put one or both logo files in `$_FILES`, the way a browser would.
 *
 * @param string $color A path, or '' for no color file.
 * @param string $white A path, or '' for no white file.
 */
function post_logos( $color, $white = '' ) {
	$_FILES = array();

	if ( '' !== $color ) {
		$_FILES[ WPCPM_Sponsor_Application::FIELD_LOGO_COLOR ] = array( 'name' => 'logo.png', 'type' => 'image/png', 'tmp_name' => $color, 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize( $color ) );
	}

	if ( '' !== $white ) {
		$_FILES[ WPCPM_Sponsor_Application::FIELD_LOGO_WHITE ] = array( 'name' => 'logo-white.png', 'type' => 'image/png', 'tmp_name' => $white, 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize( $white ) );
	}
}

/**
 * Read a redirect the way the page behind it would.
 *
 * @param string $url Where the handler redirected to.
 * @return array `outcome`, `stash`, `url`, `id`.
 */
function landed( $url ) {
	$id    = '';
	$parts = array();

	if ( preg_match( '/[?&]' . WPCPM_Sponsor_Application::QUERY_STASH . '=([^&]+)/', $url, $parts ) ) {
		$id = $parts[1];
	}

	$stash = '' === $id ? array() : ( $GLOBALS['transients'][ WPCPM_Sponsor_Application::TRANSIENT_PREFIX . $id ] ?? array() );

	if ( '' === $id && preg_match( '/[?&]' . WPCPM_Sponsor_Application::QUERY_OUTCOME . '=([^&]+)/', $url, $parts ) ) {
		$stash = array( 'outcome' => $parts[1] );
	}

	return array(
		'outcome' => isset( $stash['outcome'] ) ? $stash['outcome'] : '',
		'stash'   => $stash,
		'url'     => $url,
		'id'      => $id,
	);
}

/** Put a redirect's query string into `$_GET`, which is what the applicant's browser does next. */
function follow( $url ) {
	$_GET  = array();
	$query = (string) parse_url( $url, PHP_URL_QUERY );

	if ( '' !== $query ) {
		parse_str( $query, $_GET );
	}
}

/**
 * Post the form once and answer with what came back.
 *
 * `$_FILES` is left as the caller set it through `post_logos()`, and cleared afterwards so no
 * later submission inherits a file.
 *
 * @param array $answers What to post, from `answers()`.
 * @param array $extra   `token`, `honeypot`, `nonce`, `ip`.
 * @return array `outcome`, `stash`, `url`, `id`.
 */
function submit( array $answers, array $extra = array() ) {
	$_POST = array(
		'action'                                   => WPCPM_Sponsor_Application::ACTION_SUBMIT,
		'_wpnonce'                                 => array_key_exists( 'nonce', $extra ) ? $extra['nonce'] : wp_create_nonce( WPCPM_Sponsor_Application::ACTION_SUBMIT ),
		WPCPM_Sponsor_Application::FIELD_ANSWERS   => $answers,
		WPCPM_Sponsor_Application::TOKEN_FIELD     => array_key_exists( 'token', $extra ) ? $extra['token'] : dwell_token( 30 + ( $GLOBALS['password'] % 600 ) ),
		WPCPM_Sponsor_Application::HONEYPOT        => isset( $extra['honeypot'] ) ? $extra['honeypot'] : '',
	);

	if ( isset( $extra['ip'] ) ) {
		$_SERVER['REMOTE_ADDR'] = $extra['ip'];
	}

	$url = '';

	try {
		WPCPM_Sponsor_Application::handle_submit();
	} catch ( Exception $e ) {
		$url = str_replace( 'redirect: ', '', $e->getMessage() );
	}

	$_FILES = array();

	return landed( $url );
}

/** One field of one message, or an empty string when that message was never sent. */
function mail_said( $index, $key ) {
	$index = (int) $index < 0 ? count( $GLOBALS['mail'] ) + (int) $index : (int) $index;

	return isset( $GLOBALS['mail'][ $index ][ $key ] ) ? (string) $GLOBALS['mail'][ $index ][ $key ] : '';
}

/** Every application row, newest last, as the queue would read them. */
function stored() {
	return WPCPM_Sponsor_Application::applications( WPCPM_Sponsor_Application::states() );
}

/** The one application row this test just made. */
function only_row() {
	$rows = stored();

	return count( $rows ) === 1 ? $rows[0] : null;
}

/** One method's body, for the assertions that read the source. */
function method_body( $src, $name ) {
	$body = substr( $src, (int) strpos( $src, 'function ' . $name . '(' ) );

	return substr( $body, 0, (int) strpos( $body, "\n\t}\n" ) );
}

$src = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-application.php' );

echo "\n-- the base's spelling, byte for byte --------------------------------\n";

ck( 'the eight questions, by name: the Airtable form\'s in its order less the support one (1.123.12), and the tier question where it stood', array_keys( WPCPM_Sponsor_Application::fields() ), array( 'Company Name', 'Website', 'Contact Person Full Name', 'Contact Email', 'Tier considered', 'Logo', "Anything else you'd like to share.", 'Privacy Policy Compliance' ) );
ck( 'the support question is not one of them, and nothing offers its choices to the form any more', array( array_key_exists( 'Sponsorship options', WPCPM_Sponsor_Application::fields() ), method_exists( 'WPCPM_Sponsor_Application', 'support_choices' ), preg_match( "/'choice' === \\\$type|'type' *=> 'choice'/", $src ) ), array( false, false, 0 ) );
ck( 'the column an older application holds its answer under is still spelled as stored, with the three answers it can hold, in order', array( WPCPM_Sponsor_Application::COL_OPTION, WPCPM_Sponsor_Application::OPTION_CHOICES ), array( 'Sponsorship options', array( 'Sponsor one or multiple mentors', 'Sponsor mentors + tools/services', 'Other (please specify)' ) ) );
ck( 'the "anything else" column ends with a full stop and carries an ASCII apostrophe', bin2hex( WPCPM_Sponsor_Application::COL_ANYTHING ), bin2hex( "Anything else you'd like to share." ) );
ck( 'the question\'s words and its note are gone from the form\'s source, kept once as the older answer\'s label', array( substr_count( $src, 'How would you like to support WP Credits?' ), substr_count( $src, 'two hours a week' ) ), array( 1, 0 ) );

$keys = array();

foreach ( array_keys( WPCPM_Sponsor_Application::fields() ) as $column ) {
	$keys[] = WPCPM_Sponsor_Application::form_key( $column );
}

ck( 'the eight form keys are distinct', count( array_unique( $keys ) ), 8 );
ck( 'the server holds two columns of its own', WPCPM_Sponsor_Application::server_held(), array( 'Logo', 'Privacy Policy Compliance' ) );
ck( 'the post type is seventeen characters, inside the limit', array( WPCPM_Sponsor_Application::POST_TYPE, strlen( WPCPM_Sponsor_Application::POST_TYPE ) <= 20 ), array( 'wpcpm_sponsor_app', true ) );
// FSUIT-1: every exposure flag on the type, pinned. These rows hold an anonymous applicant's
// name, address, free text, consent evidence and truncated IP, and each of the four exposing
// values could be set with the whole battery green: `public` and `publicly_queryable` true
// would give every stored application a front-end URL, `exclude_from_search` false would list
// them in site search, and `show_in_rest` true would hand them to wp/v2 callers.
WPCPM_Sponsor_Application::register_post_type();
$app_type = $GLOBALS['post_types'][ WPCPM_Sponsor_Application::POST_TYPE ];
ck(
	'and it is invisible everywhere: no URL, no query, out of search, out of REST, out of wp-admin',
	array( $app_type['public'], $app_type['publicly_queryable'], $app_type['exclude_from_search'], $app_type['show_in_rest'], $app_type['show_ui'], $app_type['query_var'], $app_type['rewrite'] ),
	array( false, false, true, false, false, false, false )
);
ck( 'every meta key carries the stem', count( preg_grep( '/^_wpcpm_sapp_/', array( WPCPM_Sponsor_Application::META_FIELDS, WPCPM_Sponsor_Application::META_STATE, WPCPM_Sponsor_Application::META_REFERENCE, WPCPM_Sponsor_Application::META_CONSENT, WPCPM_Sponsor_Application::META_SIGNALS, WPCPM_Sponsor_Application::META_EMAIL, WPCPM_Sponsor_Application::META_LOGOS, WPCPM_Sponsor_Application::META_RECORD, WPCPM_Sponsor_Application::META_USER, WPCPM_Sponsor_Application::META_EVENT ) ) ), 10 );

echo "\n-- one answer at a time ----------------------------------------------\n";

reset_world();
$clean = WPCPM_Sponsor_Application::clean( 'Company Name', '  Gadgetry Inc  ' );
ck( 'a name is trimmed and kept', array( $clean['ok'], $clean['value'] ), array( true, 'Gadgetry Inc' ) );
ck( 'and cut to the column\'s length rather than refused', mb_strlen( WPCPM_Sponsor_Application::clean( 'Company Name', str_repeat( 'a', 300 ) )['value'] ), 200 );
ck( 'an address that is not one is refused by name', WPCPM_Sponsor_Application::clean( 'Contact Email', 'sam at gadgetry' )['problem'], 'bad_email' );
ck( 'a scheme-less website gets the scheme rather than a telling-off', WPCPM_Sponsor_Application::clean( 'Website', 'gadgetry.example' )['value'], 'https://gadgetry.example' );
ck( 'a website of words, or with no dot in its host, is refused by name rather than emptied (1.123.59)', array( WPCPM_Sponsor_Application::clean( 'Website', 'not a site' )['problem'], WPCPM_Sponsor_Application::clean( 'Website', 'example' )['problem'] ), array( 'bad_url', 'bad_url' ) );
ck( 'a support answer is no answer clean() takes now, whatever it says: the form does not ask the question', array( WPCPM_Sponsor_Application::clean( 'Sponsorship options', 'Sponsor one or multiple mentors' )['problem'], WPCPM_Sponsor_Application::clean( 'Sponsorship options', '' )['problem'] ), array( 'unknown_field', 'unknown_field' ) );
ck( 'consent: "1" and "true" are ticks, "yes" and "0" are not', array( WPCPM_Sponsor_Application::clean( 'Privacy Policy Compliance', '1' )['value'], WPCPM_Sponsor_Application::clean( 'Privacy Policy Compliance', 'true' )['value'], WPCPM_Sponsor_Application::clean( 'Privacy Policy Compliance', 'yes' )['value'], WPCPM_Sponsor_Application::clean( 'Privacy Policy Compliance', '0' )['value'] ), array( true, true, false, false ) );
ck( 'the logo is not an answer clean() takes', WPCPM_Sponsor_Application::clean( 'Logo', 'anything' )['problem'], 'unknown_field' );
ck( 'a column nobody asked about is refused rather than stored', WPCPM_Sponsor_Application::clean( 'Notes', 'anything' )['problem'], 'unknown_field' );

echo "\n-- what is drawn, and when nothing is ---------------------------------\n";

// Since 1.123.24 the form links the WordPress.org privacy policy (the site's owner, 22 October
// 2026), so a site with no privacy page of its own draws it all the same, for the public and for
// an Administrator, with no sentence about a missing page.
reset_world();
$GLOBALS['policy'] = '';
unset( $GLOBALS['opts']['wp_page_for_privacy_policy'] );
$no_page = WPCPM_Sponsor_Application::render();
ck( 'with no privacy page on the site the public are shown the form, linking WordPress.org\'s policy', array( false !== strpos( $no_page, '<form' ), false !== strpos( $no_page, 'href="https://wordpress.org/about/privacy/" rel="noopener">here</a>' ) ), array( true, true ) );
$GLOBALS['caps'] = true;
$no_page = WPCPM_Sponsor_Application::render();
ck( 'and so is a manager, with no sentence about a privacy page', array( false !== strpos( $no_page, '<form' ), strpos( $no_page, 'wpcpm-application__notice' ), strpos( $no_page, 'no published privacy policy page' ) ), array( true, false, false ) );

reset_world();
$GLOBALS['settings']['sponsor_applications_enabled'] = false;
// Since 1.123.26 the one sentence the guide promises, in the form's place, for every visitor, as
// the institution form says its own: until then the page was empty for anybody who could not
// turn the switch on.
ck( 'with the form switched off every visitor is shown the one sentence saying applications are closed, and no form', WPCPM_Sponsor_Application::render(), '<div class="wpcpm-application"><p class="wpcpm-application__message is-info" role="status">The program is not taking sponsor applications through this form at the moment.</p></div>' );
$GLOBALS['caps'] = true;
ck( 'and a manager is told it is switched off, and where', false !== strpos( WPCPM_Sponsor_Application::render(), 'switched off' ), true );
ck( 'under the same sentence every visitor reads', substr_count( WPCPM_Sponsor_Application::render(), 'The program is not taking sponsor applications through this form at the moment.' ), 1 );
ck( 'the box by its name on the Public forms card, with the way there', false !== strpos( WPCPM_Sponsor_Application::render(), 'When the program is ready to take applications, tick &quot;Sponsor application is open&quot; in Settings on the Administrator Dashboard, under Public forms. <a href="https://example.test/administrator-dashboard/?view=settings#public-forms">Open Public forms</a></p>' ), true );

reset_world();
$form = WPCPM_Sponsor_Application::render();

ck( 'the form posts to admin-post.php, as multipart, guarded against a second press', array( false !== strpos( $form, 'action="https://example.test/wp-admin/admin-post.php"' ), false !== strpos( $form, 'enctype="multipart/form-data"' ), false !== strpos( $form, 'data-wpcpm-once' ) ), array( true, true, true ) );
ck( 'and names its action, a nonce, a dwell token and the honeypot', array( false !== strpos( $form, 'value="wpcpm_sponsor_apply"' ), false !== strpos( $form, 'name="_wpnonce" value="nonce-wpcpm_sponsor_apply"' ), false !== strpos( $form, 'name="wpcpm_sponsor_application_token"' ), false !== strpos( $form, 'name="wpcpm_confirm_site"' ), strpos( $form, 'type="hidden" id="wpcpm_confirm_site"' ) ), array( true, true, true, true, false ) );

$drawn = 0;

foreach ( array( 'Company Name', 'Website', 'Contact Person Full Name', 'Contact Email', "Anything else you'd like to share.", 'Privacy Policy Compliance' ) as $column ) {
	$drawn += substr_count( $form, 'wpcpm_sponsor_application[' . WPCPM_Sponsor_Application::form_key( $column ) . ']' ) > 0 ? 1 : 0;
}

ck( 'the six answered questions are drawn, and the logo as two file inputs', array( $drawn, false !== strpos( $form, 'type="file" id="wpcpm-sponsor-application-logo-color" name="wpcpm_sapp_logo_color"' ), false !== strpos( $form, 'type="file" id="wpcpm-sponsor-application-logo-white" name="wpcpm_sapp_logo_white"' ) ), array( 6, true, true ) );
ck( 'the file inputs say what they take', substr_count( $form, 'accept="image/png,image/jpeg,image/webp"' ), 2 );
// The support group's one question is the tier question, which the switch keeps off the form until
// launch: a group that asks nothing is not drawn, so no heading stands over an empty box.
ck( 'five groups are drawn as fieldsets while the tiers are not announced: the support group asks nothing then, so it is not drawn at all', array( substr_count( $form, '<fieldset' ), strpos( $form, 'How you would like to support the program' ) ), array( 5, false ) );
ck( 'the support question is not asked (1.123.12): no label, no radio, no choice, no note on tools, nothing posted under its key', array(
	strpos( $form, 'How would you like to support WP Credits?' ),
	substr_count( $form, 'type="radio"' ),
	preg_match( '/Sponsor one or multiple mentors|Sponsor mentors \+ tools\/services|Other \(please specify\)/', $form ),
	strpos( $form, 'two hours a week' ),
	strpos( $form, WPCPM_Sponsor_Application::form_key( 'Sponsorship options' ) ),
	strpos( $form, 'wpcpm-field--choice' ),
), array( false, 0, 0, false, false, false ) );

echo "\n-- required fields say so ----------------------------------------------\n";

// Five `required` attributes: the four text answers and the consent box. Five marks: one beside
// each of the four labels and one at the end of the consent sentence. The support question's three
// radios and its mark went with it (1.123.12).
ck( 'five rendered `required` attributes and five visible marks', array( substr_count( $form, ' required="required"' ), substr_count( $form, 'wpcpm-field__required' ) ), array( 5, 5 ) );
$name_key = WPCPM_Sponsor_Application::form_key( 'Company Name' );
ck( 'a required text field\'s label carries the mark', false !== strpos( $form, '<label for="wpcpm-sponsor-application-' . $name_key . '">Name of your company <span class="wpcpm-field__required">Required</span></label>' ), true );
ck( 'the consent label ends with the mark, after the whole sentence', false !== strpos( $form, 'under it. <span class="wpcpm-field__required">Required</span></label>' ), true );
ck( 'the logo question and the free text carry no mark', array( false !== strpos( $form, '<span class="wpcpm-field__label" id="wpcpm-sponsor-application-' . WPCPM_Sponsor_Application::form_key( 'Logo' ) . '">Company logo</span>' ), false !== strpos( $form, "Anything else you&#039;d like to share.</label>" ) ), array( true, true ) );
ck( 'the policy line links a word inside the sentence, WordPress.org\'s policy and not the page this site has set, opening where the form is', array( false !== strpos( $form, '<span class="wpcpm-field__hint">You can read the WordPress.org privacy policy <a href="https://wordpress.org/about/privacy/" rel="noopener">here</a>.</span>' ), strpos( $form, 'href="' . get_privacy_policy_url() . '"' ), substr_count( $form, 'target=' ) ), array( true, false, 0 ) );
ck( 'the consent box says which policy, in the words of 1.123.24', WPCPM_Sponsor_Application::fields()['Privacy Policy Compliance']['label'], 'I confirm I have read the WordPress.org privacy policy and that the company\'s details can be kept and shown under it.' );
ck( 'the consent box is not ticked when nothing was posted', strpos( $form, 'checked="checked"' ), false );
ck( 'the stylesheet and the submit guard are enqueued', $GLOBALS['enqueued'], array( 'wpcpm-sponsor-application', 'wpcpm-forms' ) );

echo "\n-- three labels in plain words, over the same columns -----------------\n";

// The label is what a company reads. The column beside it is what the record is written under and
// what the form's field name is hashed from (`form_key()`), so the label changes and the name does
// not. The eight names are pinned as they were before the three labels changed.
$posted_before = array(
	'Company Name'                      => 'fe7b47c58815a',
	'Website'                           => 'f15bbb9d0bbf2',
	'Contact Person Full Name'          => 'f2c53cd73c212',
	'Contact Email'                     => 'f3c2292f30e63',
	'Tier considered'                   => 'ffaaa581cc514',
	'Logo'                              => 'f8c2857a9ad1d',
	"Anything else you'd like to share." => 'fc85ee5a2b23c',
	'Privacy Policy Compliance'         => 'f62b991a00670',
);
$field_names   = array();
$labels        = array();

foreach ( WPCPM_Sponsor_Application::fields() as $column => $spec ) {
	$field_names[ $column ] = WPCPM_Sponsor_Application::form_key( $column );
	$labels[ $column ]      = $spec['label'];
}

ck( 'the eight columns are spelled as they were, in order, and each posts under the name it posted under before', $field_names, $posted_before );
ck(
	'the three labels that were the base\'s column names say who and what they ask for, and the three columns are the same bytes',
	array( $labels['Company Name'], $labels['Contact Person Full Name'], $labels['Contact Email'], bin2hex( WPCPM_Sponsor_Application::COL_NAME ), bin2hex( WPCPM_Sponsor_Application::COL_PERSON ), bin2hex( WPCPM_Sponsor_Application::COL_EMAIL ) ),
	array( 'Name of your company', 'Name of the person we should contact', 'Their email address', bin2hex( 'Company Name' ), bin2hex( 'Contact Person Full Name' ), bin2hex( 'Contact Email' ) )
);

reset_world();
$form = WPCPM_Sponsor_Application::render();
preg_match_all( '#name="wpcpm_sponsor_application\[(f[0-9a-f]{12})\]"#', $form, $posted );

ck( 'the form posts the text answers under those names and no others', array_values( array_unique( $posted[1] ) ), array( $posted_before['Company Name'], $posted_before['Website'], $posted_before['Contact Person Full Name'], $posted_before['Contact Email'], $posted_before["Anything else you'd like to share."], $posted_before['Privacy Policy Compliance'] ) );
ck(
	'and each of the three is asked in the new words, marked Required, with none of the column names left on the page',
	array(
		false !== strpos( $form, '<label for="wpcpm-sponsor-application-' . $posted_before['Company Name'] . '">Name of your company <span class="wpcpm-field__required">Required</span></label>' ),
		false !== strpos( $form, '<label for="wpcpm-sponsor-application-' . $posted_before['Contact Person Full Name'] . '">Name of the person we should contact <span class="wpcpm-field__required">Required</span></label>' ),
		false !== strpos( $form, '<label for="wpcpm-sponsor-application-' . $posted_before['Contact Email'] . '">Their email address <span class="wpcpm-field__required">Required</span></label>' ),
		strpos( $form, 'Company Name' ),
		strpos( $form, 'Contact Person Full Name' ),
		strpos( $form, 'Contact Email' ),
	),
	array( true, true, true, false, false, false )
);

echo "\n-- the tier question, asked once the tiers are announced (1.113.0) -----\n";

// Nothing about the tiers reaches the public before launch. While the switch is off the form
// draws nothing about them, and a tier posted anyway is dropped rather than refused: the form did
// not ask, so the answer must not fail the submission, and it is stored empty. Once the switch is
// on, the question is the support group's one question (the support choices went in 1.123.12), six
// radios, the ladder's five tiers lowest first and then "Not sure yet", none of them required and
// none of them ticked, under the group's heading, which still reads right over it.
$tier_key  = WPCPM_Sponsor_Application::form_key( 'Tier considered' );
$tier_name = 'wpcpm_sponsor_application[' . $tier_key . ']';
$tier_spec = isset( WPCPM_Sponsor_Application::fields()['Tier considered'] ) ? WPCPM_Sponsor_Application::fields()['Tier considered'] : array();

ck( 'the column is one constant, spelled as the answer is stored', defined( 'WPCPM_Sponsor_Application::COL_TIER' ) ? constant( 'WPCPM_Sponsor_Application::COL_TIER' ) : null, 'Tier considered' );
ck( 'the six choices: the ladder\'s five labels keyed by tier, lowest first, then not sure yet', method_exists( 'WPCPM_Sponsor_Application', 'tier_choices' ) ? WPCPM_Sponsor_Application::tier_choices() : null, array( 'mentor' => 'Friend', 'supporter' => 'Supporter', 'backer' => 'Backer', 'champion' => 'Champion', 'partner' => 'Partner', 'unsure' => 'Not sure yet' ) );
ck( 'the question is asked in the support group, is optional, and is one the switch gates', array( isset( $tier_spec['group'] ) ? $tier_spec['group'] : null, isset( $tier_spec['type'] ) ? $tier_spec['type'] : null, isset( $tier_spec['required'] ) ? $tier_spec['required'] : null, isset( $tier_spec['live'] ) ? $tier_spec['live'] : null ), array( 'support', 'tier', false, true ) );
// Since 1.123.24 the question says "level", the Partners page's word (the sponsor feedback of 22
// October 2026), and its hint is drawn by the question itself, ending with the one sentence the spec
// holds: see the checks on what each level includes, below.
ck( 'in the words of 1.123.24: the level, and the sentence its hint ends with', array( isset( $tier_spec['label'] ) ? $tier_spec['label'] : null, isset( $tier_spec['help'] ) ? $tier_spec['help'] : null ), array( 'Which level are you considering?', 'Not sure yet is a fine answer.' ) );

// Since 1.123.25 the logo's hint asks for its shape too, keeping the 300 pixel floor the upload
// enforces (an Administrator's feedback of 22 October 2026).
$logo_spec = WPCPM_Sponsor_Application::fields()[ WPCPM_Sponsor_Application::COL_LOGO ];
ck( 'the logo hint asks for a horizontal logo about twice as wide as it is tall, at least 300 pixels wide, 600 or more looking sharper', isset( $logo_spec['help'] ) ? $logo_spec['help'] : null, 'Two versions if you have them, in color and in white for a dark background: a horizontal logo about twice as wide as it is tall, PNG, JPEG or WebP, transparent where possible, at least 300 pixels wide (600 or more looks sharper).' );

reset_world();
$tier_off = WPCPM_Sponsor_Application::render();
tiers_on();
$tier_on  = WPCPM_Sponsor_Application::render();
ck( 'the question is drawn only once the switch is on: off, the form names no tier and draws nothing under its key', array(
	strpos( $tier_off, 'Which level are you considering?' ),
	strpos( $tier_off, $tier_name ),
	strpos( $tier_off, 'wpcpm-field--tier' ),
	preg_match( '/Friend|Supporter|Backer|Champion|Partner|Not sure yet/', $tier_off ),
	substr_count( $tier_off, 'type="radio"' ),
	false !== strpos( $tier_on, 'Which level are you considering?' ),
), array( false, false, false, 0, 0, true ) );

$support = substr( $tier_on, (int) strpos( $tier_on, '<legend>How you would like to support the program</legend>' ) );
$support = substr( $support, 0, (int) strpos( $support, '</fieldset>' ) );
preg_match_all( '/name="' . preg_quote( $tier_name, '/' ) . '" value="([^"]*)"([^>]*)\/> <span>([^<]*)<\/span>/', $support, $radios );
ck( 'on, the support group is drawn, under its heading, and asks the tier question alone, in a wrapper of its own', array(
	substr_count( $tier_on, '<fieldset' ),
	false !== strpos( $tier_on, '<fieldset class="wpcpm-application__group"><legend>How you would like to support the program</legend><div class="wpcpm-application__columns"><div class="wpcpm-field wpcpm-field--tier">' ),
	substr_count( $support, 'class="wpcpm-field ' ),
	strpos( $support, 'How would you like to support WP Credits?' ),
	strpos( $support, 'two hours a week' ),
), array( 6, true, 1, false, false ) );
ck( 'as six radios, the ladder\'s five tiers lowest first and then not sure yet, each posting its key under its label', array( $radios[1], $radios[3], substr_count( $tier_on, 'type="radio"' ) ), array( array( 'mentor', 'supporter', 'backer', 'champion', 'partner', 'unsure' ), array( 'Friend', 'Supporter', 'Backer', 'Champion', 'Partner', 'Not sure yet' ), 6 ) );
// The lowest tier is named Friend since 1.123.13: the form's first tier choice reads Friend and
// still posts the key 'mentor', which is what an application stores.
ck( 'the first tier choice reads Friend and posts the key \'mentor\', and the form names no "Mentor sponsor"', array( $radios[1][0], $radios[3][0], false !== strpos( $support, 'value="mentor"' ), preg_match( '/mentor sponsor/i', $tier_on ) ), array( 'mentor', 'Friend', true, 0 ) );
ck( 'none of them ticked or required, the label without a mark, and the form\'s own required count unchanged', array(
	count( $radios[2] ),
	array_values( array_filter( array_map( 'trim', $radios[2] ) ) ),
	false !== strpos( $support, '<span class="wpcpm-field__label" id="wpcpm-sponsor-application-' . $tier_key . '-label">Which level are you considering?</span>' ),
	substr_count( $tier_on, ' required="required"' ),
	substr_count( $tier_on, 'wpcpm-field__required' ),
), array( 6, array(), true, 5, 5 ) );
// Scan release 2 (FORM-03): the six radios are one group a screen reader names by the question, with its hint, and the
// summary's link to the question lands on the group.
ck( 'the level question names a radio group that holds the six radios, its hint tied to the group', array(
	1 === preg_match( '#<span class="wpcpm-field__label" id="wpcpm-sponsor-application-' . $tier_key . '-label">Which level are you considering\?</span><div role="radiogroup" id="wpcpm-sponsor-application-' . $tier_key . '" aria-labelledby="wpcpm-sponsor-application-' . $tier_key . '-label" aria-describedby="wpcpm-sponsor-application-' . $tier_key . '-help">((?:<label class="wpcpm-field__check">.*?</label>){6})</div>#', $support, $group ),
	isset( $group[1] ) ? substr_count( $group[1], 'type="radio"' ) : 0,
), array( true, 6 ) );
// Scan release 2 (FORM-14): the two file inputs are one group the logo question names.
$logo_id = 'wpcpm-sponsor-application-' . WPCPM_Sponsor_Application::form_key( 'Logo' );
ck( 'the logo question names a group that holds its two file inputs', array(
	1 === preg_match( '#<span class="wpcpm-field__label" id="' . $logo_id . '">Company logo</span><div role="group" aria-labelledby="' . $logo_id . '">(<p class="wpcpm-field__file">.*?</p><p class="wpcpm-field__file">.*?</p>)</div>#', $tier_on, $logo_group ),
	isset( $logo_group[1] ) ? substr_count( $logo_group[1], 'type="file"' ) : 0,
), array( true, 2 ) );
// This world hooks no levels, so the hint names the Partners page before its last sentence.
ck( 'with the help under the radios, where every other question prints its own', false !== strpos( $support, '<span class="wpcpm-field__hint" id="wpcpm-sponsor-application-' . $tier_key . '-help">What each level includes is on <a href="https://example.test/partners/#levels"' ) && false !== strpos( $support, '</a>. Not sure yet is a fine answer.</span>' ), true );

$GLOBALS['settings']['sponsor_tiers_live'] = false;
$dropped = WPCPM_Sponsor_Application::clean( 'Tier considered', 'backer' );
tiers_on();
$tier_cleaned = array();
foreach ( array( 'backer', 'unsure', 'gold', 'Backer', '' ) as $raw ) {
	$one                  = WPCPM_Sponsor_Application::clean( 'Tier considered', $raw );
	$tier_cleaned[ $raw ] = $one['ok'] ? array( 'kept', $one['value'] ) : array( 'refused', $one['problem'] );
}
ck( 'off, a tier posted anyway is dropped, not refused', array( $dropped['ok'], $dropped['value'], $dropped['problem'] ), array( true, '', '' ) );
ck( 'on, a tier or not sure yet is kept as its key, one the ladder does not have or a label in place of a key is refused, and no answer is an answer', $tier_cleaned, array( 'backer' => array( 'kept', 'backer' ), 'unsure' => array( 'kept', 'unsure' ), 'gold' => array( 'refused', 'bad_choice' ), 'Backer' => array( 'refused', 'bad_choice' ), '' => array( 'kept', '' ) ) );

$tier_seen = array();
foreach ( array( 'off, backer posted' => array( false, 'backer' ), 'on, backer posted' => array( true, 'backer' ), 'on, nothing posted' => array( true, null ) ) as $case => $given ) {
	reset_world();
	if ( $given[0] ) {
		tiers_on();
	}
	$outcome            = submit( answers( null === $given[1] ? array() : array( 'Tier considered' => $given[1] ) ) )['outcome'];
	$row_now            = only_row();
	$fields_now         = $row_now instanceof WP_Post ? (array) get_post_meta( $row_now->ID, WPCPM_Sponsor_Application::META_FIELDS, true ) : array();
	$tier_seen[ $case ] = array( $outcome, array_key_exists( 'Tier considered', $fields_now ) ? $fields_now['Tier considered'] : null );
}
ck( 'every submission goes through, the question being optional, and stores the answer: empty while the switch is off whatever was posted, the key once it is on, empty for no answer', $tier_seen, array( 'off, backer posted' => array( 'sent', '' ), 'on, backer posted' => array( 'sent', 'backer' ), 'on, nothing posted' => array( 'sent', '' ) ) );

reset_world();
tiers_on();
$gold = submit( answers( array( 'Tier considered' => 'gold' ) ) );
ck( 'on, a tier the question does not offer sends the form back with the problem on the question and stores nothing', array( $gold['outcome'], isset( $gold['stash']['problems']['Tier considered'] ) ? $gold['stash']['problems']['Tier considered'] : null, count( stored() ) ), array( 'again', 'bad_choice', 0 ) );
follow( $gold['url'] );
ck( 'and the question says to choose one of the options offered', false !== strpos( WPCPM_Sponsor_Application::render(), '<span class="wpcpm-field__problem" id="wpcpm-sponsor-application-' . $tier_key . '-problem">Choose one of the options offered.</span>' ), true );
reset_world();
tiers_on();
$tier_back = submit( answers( array( 'Company Name' => '', 'Tier considered' => 'champion' ) ) );
follow( $tier_back['url'] );
ck( 'a form sent back for another answer comes back with the tier still chosen', array( $tier_back['outcome'], false !== strpos( WPCPM_Sponsor_Application::render(), 'name="' . $tier_name . '" value="champion" checked="checked"' ) ), array( 'again', true ) );

echo "\n-- what each level includes, opened under the question (1.123.24) ------\n";

// A program contributor asked for a tooltip or a link; the site's owner chose a section that opens
// and closes. Its levels are the Partners page's own, which the theme (1.31.11) hands over through
// `wpcpm_partner_levels`, so the form and the page can never say a level differently: the plugin
// writes none of their words. Here they are five invented ones.

/** Five invented levels, lowest first, as the theme hands over the Partners page's own. */
function partner_levels() {
	return array(
		array( 'name' => 'Example level one', 'amount' => 'Nothing to pay', 'lead' => 'The first example level.', 'items' => array( 'Example item one of level one', 'Example item two of level one', 'Example item three of level one' ) ),
		array( 'name' => 'Example level two', 'amount' => '123 a year', 'lead' => 'Everything in Example level one, plus:', 'items' => array( 'Example item one of level two', 'Example item two of level two', 'Example item three of level two' ) ),
		array( 'name' => 'Example level three', 'amount' => '456 a year', 'lead' => 'Everything in Example level two, plus:', 'items' => array( 'Example item one of level three', 'Example item two of level three' ) ),
		array( 'name' => 'Example level four', 'amount' => '789 a year', 'lead' => 'Everything in Example level three, plus:', 'items' => array( 'Example item one of level four', 'Example item two of level four' ) ),
		array( 'name' => 'Example level five', 'amount' => 'From 1011 a year', 'tag' => 'Example tag', 'lead' => 'Everything in Example level four, plus:', 'items' => array( 'Example item one of level five', 'Example item two of level five' ) ),
	);
}

/**
 * The level question as the form draws it, the tiers announced: its wrapper and what it holds.
 *
 * @param mixed       $levels What `wpcpm_partner_levels` hands back, or null for nothing hooked.
 * @param string|null $page   The Partners page's status, or null for no page at all.
 * @return string
 */
function level_question( $levels, $page = 'publish' ) {
	reset_world();
	tiers_on( $page );

	if ( null !== $levels ) {
		$GLOBALS['filtered']['wpcpm_partner_levels'] = static function ( $value ) use ( $levels ) {
			return array() === $value ? $levels : 'the filter was handed something other than an empty list';
		};
	}

	$form  = WPCPM_Sponsor_Application::render();
	$start = strpos( $form, '<div class="wpcpm-field wpcpm-field--tier">' );

	// The question holds one div of its own, the radios' group (Scan release 2), so the second one closed after it opens
	// is its wrapper.
	$end = false === $start ? false : strpos( $form, '</div>', (int) strpos( $form, '</div>', $start ) + 6 );

	return false === $end ? '' : substr( $form, $start, $end + 6 - $start );
}

$tier_hint = '<span class="wpcpm-field__hint" id="wpcpm-sponsor-application-' . $tier_key . '-help">';
$new_tab   = ' target="_blank" rel="noopener noreferrer"';
$opens     = '<span class="screen-reader-text"> (opens in a new tab)</span>';
$levels_on = level_question( partner_levels() );
preg_match( '#<details class="wpcpm-field__levels">.*?</details>#s', $levels_on, $fold );
$fold = $fold[0] ?? '';
preg_match_all( '#<li class="wpcpm-field__level"><p class="wpcpm-field__level-name"><strong>([^<]*)</strong>#', $fold, $named );

ck( 'with the levels handed over, the question opens what each level includes: one section, closed, after the six radios and before the hint, its summary in the words of 1.123.24', array(
	substr_count( $levels_on, '<details' ),
	false !== strpos( $levels_on, '<details class="wpcpm-field__levels"><summary>What each level includes</summary>' ),
	strpos( $fold, ' open' ),
	strrpos( $levels_on, 'type="radio"' ) < strpos( $levels_on, '<details' ),
	strpos( $levels_on, '</details>' ) < strpos( $levels_on, $tier_hint ),
	substr_count( $levels_on, 'type="radio"' ),
), array( 1, true, false, true, true, 6 ) );
ck( 'each level in the order handed over, its name in bold', $named[1], array( 'Example level one', 'Example level two', 'Example level three', 'Example level four', 'Example level five' ) );
// The levels' list takes no bullets, and Safari with VoiceOver reads a list styled so as no list at
// all, so it says what it is (fix round 1 of 1.123.24).
ck( 'the levels are a list a screen reader reads as one, under the summary', false !== strpos( $fold, '<summary>What each level includes</summary><ul class="wpcpm-field__levels-list" role="list"><li class="wpcpm-field__level">' ), true );
ck( 'a level: its name, its amount, its lead line and its items as a list', false !== strpos( $fold, '<li class="wpcpm-field__level"><p class="wpcpm-field__level-name"><strong>Example level two</strong></p><p class="wpcpm-field__level-amount">123 a year</p><p class="wpcpm-field__level-lead">Everything in Example level one, plus:</p><ul class="wpcpm-field__level-items"><li>Example item one of level two</li><li>Example item two of level two</li><li>Example item three of level two</li></ul></li>' ), true );
ck( 'and a level with a tag shows it after the name, as the Partners page does, and no other level shows one', array( false !== strpos( $fold, '<strong>Example level five</strong> <span class="wpcpm-field__level-tag">Example tag</span></p>' ), substr_count( $fold, 'wpcpm-field__level-tag' ) ), array( true, 1 ) );
ck( 'its last line compares the levels on the Partners page, at its levels, in a new tab a screen reader is told of', array(
	false !== strpos( $fold, '</ul><p class="wpcpm-field__levels-compare">Compare <a href="https://example.test/partners/#levels"' . $new_tab . '>the levels on the Partners page' . $opens . '</a>.</p></details>' ),
	trim( preg_replace( '/\s+/', ' ', strip_tags( str_replace( $opens, '', substr( $fold, (int) strpos( $fold, '<p class="wpcpm-field__levels-compare">' ) ) ) ) ) ),
), array( true, 'Compare the levels on the Partners page.' ) );
ck( 'and the hint is its last sentence alone, with no link: the section holds the levels and the way to the page', array( false !== strpos( $levels_on, $tier_hint . 'Not sure yet is a fine answer.</span>' ), substr_count( $levels_on, '<a ' ) ), array( true, 1 ) );

// Anything the filter hands back that is not a level is left out, never drawn half: a level needs
// a name, an amount and a lead line that are text, and items that are a list of texts. A tag that is
// not text is no tag, and the level is drawn without it. Keys the form does not read are ignored.
$skipped = level_question( array(
	'not a level',
	array( 'name' => 'No amount', 'lead' => 'Lead.', 'items' => array( 'One' ) ),
	array( 'name' => 7, 'amount' => '1', 'lead' => 'Lead.', 'items' => array( 'One' ) ),
	array( 'name' => '   ', 'amount' => '1', 'lead' => 'Lead.', 'items' => array( 'One' ) ),
	array( 'name' => 'Lead not text', 'amount' => '1', 'lead' => array( 'Lead.' ), 'items' => array( 'One' ) ),
	array( 'name' => 'Items not a list', 'amount' => '1', 'lead' => 'Lead.', 'items' => 'One' ),
	array( 'name' => 'An item not text', 'amount' => '1', 'lead' => 'Lead.', 'items' => array( 'One', 2 ) ),
	array( 'name' => 'No items', 'amount' => '1', 'lead' => 'Lead.' ),
	array( 'name' => 'Kept', 'amount' => '2', 'lead' => 'Lead.', 'items' => array( 'One' ), 'short' => '2', 'tag' => array( 'not text' ) ),
	array( 'name' => 'Kept too', 'amount' => '3', 'lead' => 'Lead.', 'items' => array() ),
) );
preg_match_all( '#<p class="wpcpm-field__level-name"><strong>([^<]*)</strong>#', $skipped, $kept );
ck( 'an entry that is not a well-formed level is skipped, the well-formed ones drawn in their order; a tag that is not text, and a key the form does not read, are not drawn; a level with no items has no list', array(
	$kept[1],
	substr_count( $skipped, 'wpcpm-field__level-tag' ),
	strpos( $skipped, '2</p><p class="wpcpm-field__level-amount">' ),
	false !== strpos( $skipped, '<strong>Kept too</strong></p><p class="wpcpm-field__level-amount">3</p><p class="wpcpm-field__level-lead">Lead.</p></li>' ),
), array( array( 'Kept', 'Kept too' ), 0, false, true ) );

// Every word is the theme's, and still escaped: a level's text is never markup.
$hostile = level_question( array( array( 'name' => '<b>Gold</b> & "Co"', 'amount' => '<i>1</i>', 'tag' => '<script>alert(1)</script>', 'lead' => 'Lead <em>here</em>.', 'items' => array( '<a href="https://evil.example/">x</a>' ) ) ) );
ck( 'HTML in a level\'s text is printed as text, in its name, its amount, its tag, its lead and its items', array(
	false !== strpos( $hostile, '<strong>&lt;b&gt;Gold&lt;/b&gt; &amp; &quot;Co&quot;</strong> <span class="wpcpm-field__level-tag">&lt;script&gt;alert(1)&lt;/script&gt;</span>' ),
	false !== strpos( $hostile, '<p class="wpcpm-field__level-amount">&lt;i&gt;1&lt;/i&gt;</p><p class="wpcpm-field__level-lead">Lead &lt;em&gt;here&lt;/em&gt;.</p>' ),
	false !== strpos( $hostile, '<li>&lt;a href=&quot;https://evil.example/&quot;&gt;x&lt;/a&gt;</li>' ),
	preg_match( '#<b>|<i>|<em>|<script|evil\.example/">#', $hostile ),
), array( true, true, true, 0 ) );

// With no level to show, the theme not active or older than 1.31.11, there is nothing to open: the
// hint names the Partners page instead, at its levels, in a new tab.
$fallback = $tier_hint . 'What each level includes is on <a href="https://example.test/partners/#levels"' . $new_tab . '>the Partners page' . $opens . '</a>. Not sure yet is a fine answer.</span>';
$no_level = array();
foreach ( array( 'nothing hooked' => null, 'an empty list' => array(), 'something not a list' => 'levels', 'no well-formed level' => array( array( 'name' => 'Half' ) ) ) as $case => $given ) {
	$drawn             = level_question( $given );
	$no_level[ $case ] = array( strpos( $drawn, '<details' ), false !== strpos( $drawn, $fallback ) );
}
ck( 'with no well-formed level, there is no section, and the hint names the Partners page, at its levels, in a new tab a screen reader is told of', $no_level, array_fill_keys( array( 'nothing hooked', 'an empty list', 'something not a list', 'no well-formed level' ), array( false, true ) ) );
ck( 'and read without its markup the hint is the sentence of 1.123.24', trim( strip_tags( str_replace( $opens, '', substr( $fallback, strlen( $tier_hint ) ) ) ) ), 'What each level includes is on the Partners page. Not sure yet is a fine answer.' );

// Each link's words stay inside the sentence a translator reads, the tags passed in as arguments, as
// the consent box's policy line passes them (fix round 1 of 1.123.24): a translator moves the words
// with their sentence and never meets them alone. The hint's last sentence is the question's own
// help, translated once, so the two cannot drift.
$form_source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-application.php' );
ck( 'the levels\' two link sentences are whole strings, each under a translators comment, the link words alone in none, and the hint\'s last sentence translated once', array(
	1 === preg_match( '#/\* translators: [^*]+\*/\s*__\( \'What each level includes is on %1\$sthe Partners page%2\$s\. %3\$s\', \'wpcredits-program-manager\' \)#', $form_source ),
	1 === preg_match( '#/\* translators: [^*]+\*/\s*__\( \'Compare %1\$sthe levels on the Partners page%2\$s\.\', \'wpcredits-program-manager\' \)#', $form_source ),
	strpos( $form_source, "__( 'the Partners page', 'wpcredits-program-manager' )" ),
	strpos( $form_source, "__( 'the levels on the Partners page', 'wpcredits-program-manager' )" ),
	substr_count( $form_source, "'Not sure yet is a fine answer.'" ),
), array( true, true, false, false, 1 ) );

echo "\n-- nothing of the levels while the Partners page is not public (1.123.173) ------\n";

// What a level costs is the Partners page's to say. While nobody can read that page, the public form says nothing of it
// either: no question, no level, no amount, no link, not even in its source. Published, everything is back by itself.
$page_states = array(
	'published'               => array( 'publish', '' ),
	'waiting for review'      => array( 'pending', '' ),
	'a draft'                 => array( 'draft', '' ),
	'private'                 => array( 'private', '' ),
	'scheduled'               => array( 'future', '' ),
	'behind a password'       => array( 'publish', 'example' ),
	'for Administrators'      => array( 'publish', '', 'administrator' ),
	'for students and mentors' => array( 'publish', '', 'students_mentors' ),
	'in the trash'            => array( 'trash', '' ),
	'no page'                 => array( null, '' ),
	'published again'         => array( 'publish', '' ),
);
$says_of_levels = '/Which level are you considering|What each level includes|Not sure yet|Example level|Example item|a year|Nothing to pay|partners\/|#levels|' . preg_quote( $tier_name, '/' ) . '/';
$page_seen      = array();
$numbers        = array( $GLOBALS['next_id'] + 8, $GLOBALS['clock'] + 8 * 60, $GLOBALS['password'] + 4 );
$page_sent      = array();
$page_expect    = array();
$sent_expect    = array();
foreach ( $page_states as $case => $state ) {
	$public = 0 === strpos( $case, 'published' );
	reset_world();
	$GLOBALS['filtered']['wpcpm_partner_levels'] = static function () {
		return partner_levels();
	};
	tiers_on( $state[0], $state[1], $state[2] ?? 'public' );
	$form_now             = WPCPM_Sponsor_Application::render();
	$page_seen[ $case ]   = array( substr_count( $form_now, 'type="radio"' ), substr_count( $form_now, 'class="wpcpm-field__level"' ), substr_count( $form_now, '<fieldset' ), strpos( $form_now, 'How you would like to support the program' ) !== false, 1 === preg_match( $says_of_levels, $form_now ) );
	$page_expect[ $case ] = $public ? array( 6, 5, 6, true, true ) : array( 0, 0, 5, false, false );

	// A form opened while the page was public and sent after: taken, and the level it posts is not kept. One a mischievous
	// form makes up is no reason to refuse either, since the question is not on the form.
	foreach ( array( 'backer', 'gold', null ) as $posted ) {
		reset_world();
		tiers_on( $state[0], $state[1], $state[2] ?? 'public' );
		$outcome = submit( answers( null === $posted ? array() : array( 'Tier considered' => $posted ) ) )['outcome'];
		$row     = only_row();
		$kept    = $row instanceof WP_Post ? (array) get_post_meta( $row->ID, WPCPM_Sponsor_Application::META_FIELDS, true ) : null;
		$page_sent[ $case ][ (string) $posted ] = array( $outcome, null === $kept ? 'nothing stored' : ( $kept['Tier considered'] ?? 'no key' ) );
	}
	$good                 = $page_sent['published']['']['0'] ?? '';
	$sent_expect[ $case ] = $public ? array( 'backer' => array( $good, 'backer' ), 'gold' => array( $page_sent['published']['gold'][0], 'nothing stored' ), '' => array( $good, '' ) ) : array( 'backer' => array( $good, '' ), 'gold' => array( $good, '' ), '' => array( $good, '' ) );
}
ck( 'the form asks for a level, and says what the levels are, only while the Partners page is published for everybody', $page_seen, $page_expect );
ck( 'an application without the question is taken as not answered; a level posted by a form opened before is dropped, never a reason to refuse', $page_sent, $sent_expect );

// Sent back while the page was public, and drawn again once it is hidden: the error summary no longer names the question.
reset_world();
tiers_on();
$sent_back = submit( answers( array( 'Tier considered' => 'gold' ) ) );
follow( $sent_back['url'] );
$while_public = WPCPM_Sponsor_Application::render();
tiers_on( 'pending' );
follow( $sent_back['url'] );
ck( 'an answer refused while the page was public leaves no word of the question once the page is hidden', array( false !== strpos( $while_public, 'Which level are you considering' ), strpos( WPCPM_Sponsor_Application::render(), 'Which level are you considering' ) ), array( true, false ) );

// The drawings recorded further down hold record numbers and times: those go on as after the checks that stood here
// before, which made eight records, one a minute, and four random names.
list( $GLOBALS['next_id'], $GLOBALS['clock'], $GLOBALS['password'] ) = $numbers;

// The question, and so the section, is asked only while the tiers are announced, as before.
reset_world();
$GLOBALS['filtered']['wpcpm_partner_levels'] = static function () {
	return partner_levels();
};
$levels_off = WPCPM_Sponsor_Application::render();
ck( 'and with the tiers not announced the form draws neither the question nor its section, whatever the filter holds', array( strpos( $levels_off, 'Which level are you considering?' ), strpos( $levels_off, '<details' ), strpos( $levels_off, 'Example level' ) ), array( false, false, false ) );

// The section in the stylesheet the form already loads: a plain summary with the browser's own
// triangle, as the mentor's availability editor opens its form, with the ring the dashboards'
// summaries draw on a keyboard's focus; its levels in the form's own rhythm, a long word wrapping
// inside the field at a phone's width. The ring is weightless inside `:where()` (fix round 1), so a
// theme's own ring for a summary wins, the WPCredits theme's brand ring among them, at (0,1,0); with
// no such theme the plugin's own still shows. No rule gives the summary a ring with weight.
$application_css = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/application.css' );
// Read from right to left, a box moved off the left edge makes the page as wide as its distance.
ck( 'the box against robots is off the edge the page starts at, in both directions of reading', array(
	scroll_css_decls( $application_css, '.wpcpm-application__confirm' )['inset-inline-start'] ?? '',
	isset( scroll_css_decls( $application_css, '.wpcpm-application__confirm' )['left'] ),
), array( '-9999px', false ) );
ck( 'the arrow of the country and the institution has its room from right to left too', array(
	1 === preg_match( '/\.wpcpm-application \.wpcpm-field \.wpcpm-dashboard__switcher-input\.wpcpm-dashboard__switcher-input \{\s*padding-inline-end: 34px;\s*\}/', $application_css ),
	1 === preg_match( '/\[dir="rtl"\] \.wpcpm-application \.wpcpm-dashboard__switcher-input \{\s*background-position: left 8px center;\s*\}/', $application_css ),
), array( true, true ) );
ck( 'a file to choose is 44px high on a phone, as every other answer', 1 === preg_match( '/\.wpcpm-application \.wpcpm-field \[type="file"\] \{\s*box-sizing: border-box;\s*min-height: 44px;\s*padding-block: 11px;\s*\}/', $application_css ), true );
ck( 'a file that has to be chosen again has the line of a refused one, whatever the question around it says', 1 === preg_match( '/\.wpcpm-field \[type="file"\]\[aria-invalid="true"\]:not\( :focus-visible \) \{\s*outline: 1px solid var\( --wpcpm-refused \);\s*outline-offset: 3px;/', $application_css ), true );
// The review's fix pass: the group's wrapper (FORM-03) must not change how the six choices look. They were the
// field's own labels, drawn by `.wpcpm-field > label`, which outweighs `.wpcpm-field__check`; inside the group that
// rule no longer reaches them, so it names the group's labels too, with the same declarations and more weight still.
ck( 'the six choices keep the look they had as the field\'s own labels: the same rule names the labels of the group', array(
	scroll_css_decls( $application_css, '.wpcpm-field > [role="radiogroup"] > label' ),
	scroll_css_decls( $application_css, '.wpcpm-field > label' ),
	1 === preg_match( '#<div role="radiogroup"[^>]*>(?:<label class="wpcpm-field__check">.*?</label>){6}</div>#', $support ),
), array(
	array( 'display' => 'block', 'font-weight' => '600', 'margin-bottom' => '0.3em' ),
	array( 'display' => 'block', 'font-weight' => '600', 'margin-bottom' => '0.3em' ),
	true,
) );
ck( 'the section is styled in application.css: the summary something to press, with a visible focus ring; the levels spaced as the form spaces its lines; nothing wider than the field', array(
	scroll_css_decls( $application_css, '.wpcpm-field__levels' ),
	scroll_css_decls( $application_css, '.wpcpm-field__levels > summary' ),
	scroll_css_decls( $application_css, ':where( .wpcpm-field__levels > summary:focus-visible )' ),
	scroll_css_decls( $application_css, '.wpcpm-field__levels > summary:focus-visible' ),
	scroll_css_decls( $application_css, '.wpcpm-field__levels-list' ),
	scroll_css_decls( $application_css, '.wpcpm-field__level' ),
	scroll_css_decls( $application_css, '.wpcpm-field__level p' ),
	scroll_css_decls( $application_css, '.wpcpm-field__level-items' ),
	scroll_css_decls( $application_css, '.wpcpm-field__level-tag' ),
	scroll_css_decls( $application_css, '.wpcpm-application .screen-reader-text' ),
), array(
	array( 'margin' => '0.4em 0 0', 'max-width' => '100%', 'overflow-wrap' => 'break-word' ),
	array( 'cursor' => 'pointer', 'font-weight' => '600' ),
	array( 'outline' => '2px solid currentColor', 'outline-offset' => '2px' ),
	array(),
	array( 'list-style' => 'none', 'margin' => '0.6em 0 0', 'padding' => '0' ),
	array( 'margin' => '0 0 0.75em' ),
	array( 'margin' => '0 0 0.3em' ),
	array( 'margin' => '0 0 0.3em', 'padding-inline-start' => '1.2em' ),
	array( 'border' => '1px solid var( --wpcpm-border )', 'border-radius' => 'var( --wpcpm-radius )', 'display' => 'inline-block', 'font-size' => '0.85em', 'font-weight' => '400', 'padding' => '0 0.6em' ),
	array( 'clip-path' => 'inset( 50% )', 'height' => '1px', 'overflow' => 'hidden', 'position' => 'absolute', 'white-space' => 'nowrap', 'width' => '1px' ),
) );
// One gate for every `live` question, whatever its type: clean() drops it before any type branch
// and add_required() never requires it, both through is_asked(), the one reader of the switch. The
// tier question is the only `live` one and it is optional, and fields() is a fixed list this suite
// cannot add a question to (a subclass cannot either: the class reads it through self::), so no
// submission can show a required `live` question going unrequired; the gate is read off the source.
$clean_body    = method_body( $src, 'clean' );
$required_body = method_body( $src, 'add_required' );
ck( 'the gate reads one truth: clean() drops an unasked question before its first type branch, add_required() never requires one, and only is_asked() reads the switch', array(
	false !== strpos( $clean_body, "if ( ! self::is_asked( \$spec ) ) {\n\t\t\treturn self::accept( '' );" ),
	false !== strpos( $clean_body, 'self::is_asked( $spec )' ) && strpos( $clean_body, 'self::is_asked( $spec )' ) < strpos( $clean_body, "if ( 'tier' === \$type )" ),
	false !== strpos( $required_body, "empty( \$spec['required'] ) || ! self::is_asked( \$spec ) )" ),
	substr_count( $src, 'WPCPM_Sponsor_Tiers::live()' ),
), array( true, true, true, 1 ) );

echo "\n-- one good application, end to end -----------------------------------\n";

reset_world();
$sent = submit( answers() );
$row  = only_row();

ck( 'the sender is thanked', $sent['outcome'], 'sent' );
ck( 'one row was stored, private, authored by nobody, titled with the company', array( $row instanceof WP_Post, $row->post_status, $row->post_author, $row->post_title ), array( true, 'private', 0, 'Gadgetry Inc' ) );
ck( 'and filed as new, with no signals against it', array( get_post_meta( $row->ID, WPCPM_Sponsor_Application::META_STATE, true ), get_post_meta( $row->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ) ), array( 'new', array() ) );

$fields = get_post_meta( $row->ID, WPCPM_Sponsor_Application::META_FIELDS, true );

ck( 'six columns are stored: the eight less the logo and the consent, and no support answer among them (1.123.12)', array_keys( $fields ), array( 'Company Name', 'Website', 'Contact Person Full Name', 'Contact Email', 'Tier considered', "Anything else you'd like to share." ) );
ck( 'the website was normalized on the way in', $fields['Website'], 'https://gadgetry.example' );
ck( 'no logo was posted, so both halves are 0', WPCPM_Sponsor_Application::logos_of( $row->ID ), array( 'colour' => 0, 'white' => 0 ) );

$consent = get_post_meta( $row->ID, WPCPM_Sponsor_Application::META_CONSENT, true );

// The address agreed to, WordPress.org's, with no post and no modified time: the site's own page,
// set in this world as page 43, is not what the applicant read (1.123.24).
ck( 'the consent evidence names the policy agreed to, no page of this site, the sentence, the truncated address and the browser', array( $consent['url'], $consent['policy'], $consent['modified'], $consent['sentence'], $consent['ip'], $consent['agent'] ), array( 'https://wordpress.org/about/privacy/', 0, '', 'I confirm I have read the WordPress.org privacy policy and that the company\'s details can be kept and shown under it.', '203.0.113.0', 'Mozilla/5.0 (test)' ) );
ck( 'the address is stored only as a hash, for duplicate flagging', get_post_meta( $row->ID, WPCPM_Sponsor_Application::META_EMAIL, true ), wp_hash( 'administrator@example.test' ) );
$events = get_post_meta( $row->ID, WPCPM_Sponsor_Application::META_EVENT );
ck( 'one event row was written, saying what happened and by whom', array( count( $events ), $events[0]['event'], $events[0]['actor'] ), array( 1, 'submitted', 0 ) );
// The reference is SAPP-<year>-<the post's own ID> (reference(), L2364-2369): 1.111.0 seeds the
// duplicate-detection fixture above through the real store, which now spends two post IDs of
// its own on every reset_world(), so the row this section submits no longer lands on a literal
// number - it lands on whatever the shared ID counter reads by now. What the check is really
// for (the format, and the stored meta agreeing with what reference() computes) still holds
// against the row's actual ID.
$expected_reference = sprintf( 'SAPP-2026-%04d', $row->ID );
ck( 'the reference reads like one, and is stored on the row', array( WPCPM_Sponsor_Application::reference( $row->ID ), get_post_meta( $row->ID, WPCPM_Sponsor_Application::META_REFERENCE, true ) ), array( $expected_reference, $expected_reference ) );
ck( 'the redirect carries a random id and nothing else', preg_match( '#^https://example\.test/sponsor-application/\?wpcpm_sapp=[a-z0-9]+$#', $sent['url'] ), 1 );

$_GET[ WPCPM_Sponsor_Application::QUERY_STASH ] = $sent['id'];
$page = WPCPM_Sponsor_Application::render();
ck( 'the confirmation names the reference and draws no form', array( false !== strpos( $page, $expected_reference ), strpos( $page, '<form' ) ), array( true, false ) );
ck( 'and it speaks plainly: the reference sentence asks without Please, and no sentence on the page starts with it (1.123.59)', array( false !== strpos( $page, 'If you have a question about your application, write to <a href="mailto:education@wordpressfoundation.org">education@wordpressfoundation.org</a> and give this reference.</p>' ), substr_count( $page, 'Please' ) ), array( true, 0 ) );
ck( 'its wrapper says that the form is sent, so the stylesheet puts the page\'s instructions away', strpos( $page, '<div class="wpcpm-application is-sent">' ), 0 );
// Read, not taken since 1.123.58 (FORM-06): within its thirty minutes a reload draws it again.
ck( 'a reload of the thank-you within its 30 minutes draws the confirmation again, with the reference', array( WPCPM_Sponsor_Application::render() === $page, false !== strpos( $page, $expected_reference ) ), array( true, true ) );
$GLOBALS['transients'] = array();
$gone                  = WPCPM_Sponsor_Application::render();
ck( 'after the stash is gone, the page draws the empty form under the expired sentence, which says nothing was lost either way', array( false !== strpos( $gone, 'The answers kept for this page have expired, so the form is empty again. If you sent the form, nothing more is needed; if you did not, fill it in and send it again.' ), false !== strpos( $gone, '<form' ), strpos( $gone, 'SAPP-' ) ), array( true, true, false ) );

echo "\n-- the two mails ------------------------------------------------------\n";

ck( 'one message to the applicant, through the single exit, with its own context', array( count( $GLOBALS['mail'] ), $GLOBALS['mail'][0]['to'], $GLOBALS['mail'][0]['context'] ), array( 1, 'administrator@example.test', 'sponsor-applied' ) );
ck( 'the subject carries the site and the reference', $GLOBALS['mail'][0]['subject'], '[WordPress Education] We have your application: ' . $expected_reference );
ck( 'the body says what happens next and names the compliance check, and carries no link to confirm anything', array( false !== strpos( $GLOBALS['mail'][0]['body'], 'What happens next' ), false !== strpos( $GLOBALS['mail'][0]['body'], 'licensing and trademark' ), strpos( $GLOBALS['mail'][0]['body'], 'admin-post.php' ) ), array( true, true, false ) );
ck( 'one message to the managers, through the sponsors module\'s own setting', array( count( $GLOBALS['managermail'] ), $GLOBALS['managermail'][0]['context'], $GLOBALS['managermail'][0]['setting'] ), array( 1, 'sponsor-application', 'sponsor_notify' ) );
ck( 'naming the company in the subject and linking the queue row', array( $GLOBALS['managermail'][0]['subject'], false !== strpos( $GLOBALS['managermail'][0]['body'], 'page=wpcpm-sponsors&wpcpm_sapp_id=' . $row->ID ) ), array( '[WordPress Education] New sponsor application from Gadgetry Inc', true ) );
ck( 'the managers\' mail does not carry the applicant\'s own writing', strpos( $GLOBALS['managermail'][0]['body'], 'We make gadgets' ), false );
// The support question went in 1.123.12, and no email ever printed its answer: none of the five
// application emails in Emails offers a placeholder for it or names it, and the two sent for
// an application without it name it nowhere, so there is no label left with nothing after it.
$app_mail_marks = array();
foreach ( array( 'sponsor-applied', 'sponsor-applied-no-logo', 'sponsor-application', 'sponsor-information', 'sponsor-declined' ) as $mail_id ) {
	$entry                      = WPCPM_Mail_Templates::get( $mail_id );
	$app_mail_marks[ $mail_id ] = array(
		is_array( $entry ),
		array_values( preg_grep( '/option|support|sponsorship/i', array_keys( (array) ( is_array( $entry ) && isset( $entry['placeholders'] ) ? $entry['placeholders'] : array() ) ) ) ),
		preg_match( '/support WP Credits|Sponsorship option|two hours a week/i', is_array( $entry ) ? (string) $entry['subject'] . (string) $entry['body'] : '' ),
	);
}
ck( 'the five application emails offer no placeholder for the support answer and name it nowhere', $app_mail_marks, array_fill_keys( array( 'sponsor-applied', 'sponsor-applied-no-logo', 'sponsor-application', 'sponsor-information', 'sponsor-declined' ), array( true, array(), 0 ) ) );
ck( 'and the two mails sent for this application name neither the question nor an answer to it', preg_match( '/support WP Credits|Sponsorship|tools\/services|two hours a week/i', $GLOBALS['mail'][0]['subject'] . $GLOBALS['mail'][0]['body'] . $GLOBALS['managermail'][0]['subject'] . $GLOBALS['managermail'][0]['body'] ), 0 );

echo "\n-- consent is a precondition ------------------------------------------\n";

foreach ( array( 'absent' => null, 'zero' => '0', 'yes' => 'yes', 'empty' => '' ) as $label => $value ) {
	reset_world();
	$sent = submit( answers( array( 'Privacy Policy Compliance' => $value ) ) );

	ck( "consent $label: the submission is refused, marked at the box, nothing is stored, nobody is mailed", array( $sent['outcome'], $sent['stash']['problems'] ?? null, count( stored() ), count( $GLOBALS['mail'] ), count( $GLOBALS['managermail'] ) ), array( 'again', array( 'Privacy Policy Compliance' => 'consent' ), 0, 0, 0 ) );
}

reset_world();
submit( answers( array( 'Privacy Policy Compliance' => 'true' ) ) );
ck( 'consent "true": the application is taken', count( stored() ), 1 );

reset_world();
$sent = submit( answers( array( 'Privacy Policy Compliance' => '0' ) ) );
ck( 'a refusal hands back what was typed, and never the tick', array( $sent['stash']['values']['Company Name'], array_key_exists( 'Privacy Policy Compliance', $sent['stash']['values'] ) ), array( 'Gadgetry Inc', false ) );
follow( $sent['url'] );
$back = WPCPM_Sponsor_Application::render();
ck( 'the form comes back with the answers in it, the consent box unticked, and says what to do', array( false !== strpos( $back, 'value="Gadgetry Inc"' ), false !== strpos( $back, 'We make gadgets and would like to help.</textarea>' ), strpos( $back, 'value="1" checked="checked"' ), substr_count( $back, 'Tick this box to send the form.' ) ), array( true, true, false, 2 ) );

// The tick is the sender's own work, kept with the other answers (1.123.58, trial T2): a box drawn
// empty again is refused by the browser itself on the next Send, before anything is said.
reset_world();
$sent = submit( answers( array( 'Company Name' => '' ) ) );
follow( $sent['url'] );
$back = WPCPM_Sponsor_Application::render();
ck( 'a ticked consent box comes back ticked after a refusal for another answer', array( $sent['outcome'], $sent['stash']['problems'] ?? null, $sent['stash']['values']['Privacy Policy Compliance'] ?? null, 1 === preg_match( '#id="wpcpm-sponsor-application-' . WPCPM_Sponsor_Application::form_key( 'Privacy Policy Compliance' ) . '" name="[^"]+" value="1" checked="checked" required="required" />#', $back ), count( stored() ) ), array( 'again', array( 'Company Name' => 'required' ), true, true, 0 ) );

echo "\n-- the honeypot -------------------------------------------------------\n";

reset_world();
$sent = submit( answers(), array( 'honeypot' => 'https://example.com/' ) );
$row  = only_row();
ck( 'the sender is told exactly what a real applicant is told', $sent['outcome'], 'sent' );
ck( 'the row is kept, held as spam, saying why, and nothing is sent to anybody', array( $row instanceof WP_Post, get_post_meta( $row->ID, WPCPM_Sponsor_Application::META_STATE, true ), in_array( 'honeypot', get_post_meta( $row->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ), true ), count( $GLOBALS['mail'] ), count( $GLOBALS['managermail'] ) ), array( true, 'spam', true, 0, 0 ) );
reset_world();
submit( answers( array( 'Company Name' => '', 'Website' => '' ) ), array( 'honeypot' => 'x' ) );
ck( 'an incomplete spam row is still stored rather than argued with', count( stored() ), 1 );

echo "\n-- the dwell token ----------------------------------------------------\n";

reset_world();
$_POST['_wpnonce'] = wp_create_nonce( WPCPM_Sponsor_Application::ACTION_SUBMIT );
// FANON-1: a token this form signed and posted back inside six seconds is its own answer, and
// the handler holds the row on it rather than filing it as spam.
ck( 'a token minted this instant is too fast to be a person, and says so as itself', WPCPM_Sponsor_Application::check_token( WPCPM_Sponsor_Application::token() ), 'fast' );
reset_world();
$_POST['_wpnonce'] = wp_create_nonce( WPCPM_Sponsor_Application::ACTION_SUBMIT );
$token = dwell_token( 45 );
ck( 'the first use of a token is accepted and the second is not: it is used, and waits for the first press\'s row', array( WPCPM_Sponsor_Application::check_token( $token ), WPCPM_Sponsor_Application::check_token( $token ) ), array( 'ok', 'used' ) );
// Well shaped (three parts) and signed with this form's nonce, so the refusal is the scope's, not the shape's.
ck( 'a token minted for the institution form is a forgery here', WPCPM_Sponsor_Application::check_token( dwell_token( 40, 'wpcpm-application-dwell' ) ), 'spam' );
reset_world();
$harvested = dwell_token( 60 );
$first     = submit( answers(), array( 'token' => $harvested ) );
$second    = submit( answers( array( 'Company Name' => 'Second Co', 'Contact Email' => 'administrator@example.test' ) ), array( 'token' => $harvested ) );
$rows      = stored();
// Since 1.123.58 (FORM-04) the replay is a second press: it stores nothing and is answered with the
// first press's own confirmation, where it was a spam row whose reference the page then showed.
ck( 'a harvested token gets one application through and the replay stores nothing', array( get_post_meta( $rows[0]->ID, WPCPM_Sponsor_Application::META_STATE, true ), count( $rows ) ), array( 'new', 1 ) );
ck( 'the sender of the replay is answered with the first press\'s confirmation, and only the first was mailed about', array( $first['outcome'], $second['outcome'], $second['stash']['reference'] ?? null, count( $GLOBALS['mail'] ) ), array( 'sent', 'sent', $first['stash']['reference'] ?? 'none', 1 ) );
reset_world();
$stale = submit( answers(), array( 'token' => dwell_token( 13 * HOUR_IN_SECONDS ) ) );
ck( 'an overnight tab is asked to send again, nothing is stored, the writing is handed back', array( $stale['outcome'], count( stored() ), $stale['stash']['values']["Anything else you'd like to share."] ), array( 'stale', 0, 'We make gadgets and would like to help.' ) );
reset_world();
$expired = submit( answers(), array( 'nonce' => 'nonce-from-last-week' ) );
ck( 'an expired nonce is a message and not a death screen, and the writing comes back with the tick it was sent with', array( $expired['outcome'], count( stored() ), $expired['stash']['values']['Contact Person Full Name'], $expired['stash']['values']['Privacy Policy Compliance'] ?? null ), array( 'expired', 0, 'Sam Sponsor', true ) );

echo "\n-- a re-send straight after a bounce (FANON-1) -------------------------\n";

/** The dwell token the drawn page is carrying, exactly as a browser would post it back. */
function token_on_page( $html ) {
	return preg_match( '/name="' . preg_quote( WPCPM_Sponsor_Application::TOKEN_FIELD, '/' ) . '" value="([^"]+)"/', (string) $html, $found ) ? $found[1] : '';
}

// Every bounce redraws the form with a token minted at the redraw, and the two the applicant
// can reach with one click ("stale" and "expired") both tell them to send it again with every
// answer restored. Pressing Send inside six seconds used to file the application as spam
// behind the ordinary confirmation: no acknowledgement, no manager, nobody told.
reset_world();
$bounced = submit( answers(), array( 'token' => dwell_token( 13 * HOUR_IN_SECONDS ) ) );
follow( $bounced['url'] );
$redraw = WPCPM_Sponsor_Application::render();
$fresh  = token_on_page( $redraw );
ck( 'the bounce redraws the form with a token minted at the redraw', array( $bounced['outcome'], (int) explode( '.', $fresh )[0] === time() ), array( 'stale', true ) );
$resend = submit( answers(), array( 'token' => $fresh ) );
$row    = only_row();
ck( 'the re-send at age zero is held, not filed as spam', array( $resend['outcome'], get_post_meta( $row->ID, WPCPM_Sponsor_Application::META_STATE, true ), get_post_meta( $row->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ) ), array( 'sent', 'held', array( 'dwell-fast' ) ) );
ck( 'so it reaches the queue as one pending row', array( count( stored() ), WPCPM_Sponsor_Application::pending_count() ), array( 1, 1 ) );
ck( 'and gets the held-row mails: the applicant is acknowledged, the managers are spared', array( count( $GLOBALS['mail'] ), mail_said( -1, 'to' ), count( $GLOBALS['managermail'] ) ), array( 1, 'administrator@example.test', 0 ) );
ck( 'the queue has a sentence for why it is held', false !== strpos( WPCPM_Sponsor_Application::signal_labels()['dwell-fast'], 'again' ), true );

// The other half of what the spam path skipped: requiredness and the file check are asked on a
// held row, so a fast re-send with an answer missing is argued with rather than swallowed.
reset_world();
$bounced = submit( answers(), array( 'token' => dwell_token( 13 * HOUR_IN_SECONDS ) ) );
follow( $bounced['url'] );
$fresh = token_on_page( WPCPM_Sponsor_Application::render() );
$again = submit( answers( array( 'Contact Email' => '' ) ), array( 'token' => $fresh ) );
ck( 'a fast re-send missing a required answer is asked for it, not answered "sent"', array( $again['outcome'], $again['stash']['problems']['Contact Email'], count( stored() ) ), array( 'again', 'required', 0 ) );

// A token that is young and was never signed here is still spam: only the signature tells a
// re-sending applicant apart from a script posting a token it made up.
reset_world();
$forged = submit( answers(), array( 'token' => time() . '.AbCdEf012345.0123456789abcdef0123456789abcdef' ) );
ck( 'a young token nobody signed is spam, as it always was', array( $forged['outcome'], get_post_meta( only_row()->ID, WPCPM_Sponsor_Application::META_STATE, true ), get_post_meta( only_row()->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ) ), array( 'sent', 'spam', array( 'dwell' ) ) );

echo "\n-- the two ceilings, which do different things ------------------------\n";

reset_world();
// Each from an address of its own, so the address's three acknowledgements a day stay out of these counts.
for ( $i = 1; $i <= 5; $i++ ) {
	submit( answers( array( 'Company Name' => 'Company ' . $i, 'Contact Email' => 'company' . $i . '@example.org' ) ) );
}
ck( 'five in an hour from one source are taken', count( stored() ), 5 );
$sixth = submit( answers( array( 'Company Name' => 'Company 6' ) ) );
ck( 'the sixth is refused outright and stores nothing, its answers kept since its nonce holds (1.123.58)', array( $sixth['outcome'], count( stored() ), $sixth['stash']['values']['Company Name'] ?? null ), array( 'busy-kept', 5, 'Company 6' ) );
$seventh = submit( answers( array( 'Company Name' => 'Company 7' ) ), array( 'nonce' => 'nonce-stale' ) );
ck( 'and one with no valid nonce travels as itself and writes nothing', array( $seventh['url'], count( stored() ), count( preg_grep( '/^' . WPCPM_Sponsor_Application::TRANSIENT_PREFIX . '/', array_keys( $GLOBALS['transients'] ) ) ) ), array( 'https://example.test/sponsor-application/?wpcpm_sapp_said=busy', 5, 6 ) );
ck( 'and another source is untouched by it', submit( answers( array( 'Company Name' => 'Elsewhere', 'Contact Email' => 'elsewhere@example.org' ) ), array( 'ip' => '198.51.100.9' ) )['outcome'], 'sent' );
ck( 'the sponsor form counts under its own keys, not the institution form\'s', array( false !== strpos( $src, "const ACTOR_PREFIX = 'sponsor-apply';" ), false !== strpos( $src, "const SITE_KEY = 'sponsor-apply-site';" ), false !== strpos( $src, "const MAIL_KEY = 'sponsor-apply-mail';" ) ), array( true, true, true ) );

reset_world();
$made = 0;
for ( $source = 1; $source <= 8; $source++ ) {
	for ( $i = 1; $i <= 5; $i++ ) {
		++$made;
		submit( answers( array( 'Company Name' => 'Company ' . $made, 'Contact Email' => 'company' . $made . '@example.org' ) ), array( 'ip' => '198.51.100.' . $source ) );
	}
}
ck( 'forty applications from eight sources are all taken', count( stored() ), 40 );
$mails_so_far = count( $GLOBALS['mail'] );
$genuine      = submit( answers( array( 'Company Name' => 'Real Company' ) ), array( 'ip' => '198.51.100.42' ) );
$rows         = stored();
$last         = end( $rows );
ck( 'the form is still open to the next source afterwards, and its application is kept and held', array( $genuine['outcome'], count( $rows ), get_post_meta( $last->ID, WPCPM_Sponsor_Application::META_STATE, true ), in_array( 'site-ceiling', get_post_meta( $last->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ), true ) ), array( 'sent', 41, 'held', true ) );
ck( 'the applicant is written to all the same, and only the managers are spared', array( count( $GLOBALS['mail'] ), mail_said( -1, 'to' ), count( $GLOBALS['managermail'] ) ), array( $mails_so_far + 1, 'administrator@example.test', 40 ) );

// FANON-3: the degrade used to be claimed after the files were accepted, so every held row
// past the day's forty still re-encoded two images and wrote two attachments with their
// thumbnails. Forty a day is now the cap on what an anonymous path can put in the uploads
// directory as well as on what it can page a manager about.
$attachments_so_far = count( $GLOBALS['attachments'] );
$held_without_logo  = $last;
post_logos( png( 400, 120 ), png( 400, 120 ) );
$degraded  = submit( answers( array( 'Company Name' => 'Late Company', 'Contact Email' => 'late@gadgetry.example' ) ), array( 'ip' => '198.51.100.43' ) );
$rows      = stored();
$held_late = end( $rows );
ck( 'past the degrade the two logo files are not read, stored or re-encoded', array( $degraded['outcome'], count( $GLOBALS['attachments'] ) - $attachments_so_far, WPCPM_Sponsor_Application::logos_of( $held_late->ID ) ), array( 'sent', 0, array( 'colour' => 0, 'white' => 0 ) ) );
ck( 'and the row says which two checks did it', get_post_meta( $held_late->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ), array( 'site-ceiling', 'files-skipped' ) );
ck( 'the acknowledgement tells the company it can send the logo after approval', array( false !== strpos( mail_said( -1, 'body' ), 'logo' ), false !== strpos( mail_said( -1, 'body' ), 'were not kept' ) ), array( true, true ) );
ck( 'the queue has a sentence for the skipped files', false !== strpos( WPCPM_Sponsor_Application::signal_labels()['files-skipped'], 'logo' ), true );
ck( 'a held row that sent no logo is not told about files it never sent', in_array( 'files-skipped', (array) get_post_meta( $held_without_logo->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ), true ), false );
ck( 'no temporary copy outlived the skipped pair', count( glob( get_temp_dir() . 'wpcpm-image-*' ) ), 0 );

echo "\n-- nothing unauthenticated writes before the ceiling ------------------\n";

reset_world();
$opts_before = count( $GLOBALS['opts'] );
$rubbish     = array();
for ( $i = 0; $i < 100; $i++ ) {
	$rubbish = submit( array(), array( 'nonce' => 'not-a-nonce' ) );
}
ck( 'a hundred posts with a wrong nonce write no transient and nothing but the one ceiling row', array( count( $GLOBALS['transients'] ), count( $GLOBALS['opts'] ) - $opts_before, count( stored() ), $rubbish['outcome'] ), array( 0, 1, 0, 'busy' ) );
reset_world();
$empty = submit( array(), array( 'nonce' => 'not-a-nonce' ) );
ck( 'the first one is told the form had been open too long, as a slug and not a stash', array( $empty['outcome'], $empty['id'], count( $GLOBALS['transients'] ) ), array( 'expired', '', 0 ) );
$_GET = array( WPCPM_Sponsor_Application::QUERY_OUTCOME => 'approved' );
ck( 'an outcome nobody defined says nothing and draws the plain form', array( substr_count( WPCPM_Sponsor_Application::render(), 'wpcpm-application__message' ), false !== strpos( WPCPM_Sponsor_Application::render(), '<form' ) ), array( 0, true ) );

echo "\n-- requiredness, once, after cleaning ---------------------------------\n";

reset_world();
$missing = submit( answers( array( 'Company Name' => '', 'Website' => '   ' ) ) );
ck( 'a missing answer is a message naming each field, storing nothing', array( $missing['outcome'], $missing['stash']['problems']['Company Name'], $missing['stash']['problems']['Website'], count( stored() ) ), array( 'again', 'required', 'required', 0 ) );
reset_world();
ck( 'a refused answer keeps its own reason rather than being called missing', submit( answers( array( 'Contact Email' => 'sam at gadgetry' ) ) )['stash']['problems']['Contact Email'], 'bad_email' );
$words = submit( answers( array( 'Website' => 'not a site' ) ) );
follow( $words['url'] );
$words_back = WPCPM_Sponsor_Application::render();
ck( 'a website of words is sent back with its own reason, the typing kept and drawn back in its box under the sentence, nothing stored (1.123.59)', array( $words['outcome'], $words['stash']['problems']['Website'] ?? null, $words['stash']['typed']['Website'] ?? null, count( stored() ), false !== strpos( $words_back, 'Enter a web address such as example.com.' ), 1 === preg_match( '#name="wpcpm_sponsor_application\[[^"]+\]" value="not a site"#', $words_back ) ), array( 'again', 'bad_url', 'not a site', 0, true, true ) );
// The support question is no longer asked (1.123.12), so nothing can require it: the good
// application above carries no answer to it and is taken. A form drawn before the update and sent
// after it still posts the old radio under its key: that is taken too, and the answer is not kept,
// since the question a stranger answered is not one the form asks any more.
foreach ( array( 'with the tiers not announced' => false, 'with the tiers announced' => true ) as $case => $live ) {
	reset_world();
	if ( $live ) {
		tiers_on();
	}
	$without      = submit( answers() );
	$without_row  = only_row();
	$without_kept = $without_row instanceof WP_Post ? (array) get_post_meta( $without_row->ID, WPCPM_Sponsor_Application::META_FIELDS, true ) : array();
	$without_was  = $without_row instanceof WP_Post ? get_post_meta( $without_row->ID, WPCPM_Sponsor_Application::META_STATE, true ) : null;
	reset_world();
	if ( $live ) {
		tiers_on();
	}
	$stale      = submit( answers( array( 'Sponsorship options' => 'Sponsor mentors + tools/services' ) ) );
	$stale_row  = only_row();
	$stale_kept = $stale_row instanceof WP_Post ? (array) get_post_meta( $stale_row->ID, WPCPM_Sponsor_Application::META_FIELDS, true ) : array();
	ck( "$case, an application with no support answer is taken and stored new, and a stale form's answer is taken and left out", array(
		$without['outcome'],
		$without_was,
		isset( $without['stash']['problems'] ) ? $without['stash']['problems'] : array(),
		array_key_exists( 'Sponsorship options', $without_kept ),
		$stale['outcome'],
		array_key_exists( 'Sponsorship options', $stale_kept ),
		false !== strpos( implode( '|', array_map( 'strval', $stale_kept ) ), 'tools/services' ),
	), array( 'sent', 'new', array(), false, 'sent', false, false ) );
}
reset_world();
submit( answers( array( "Anything else you'd like to share." => '' ) ) );
ck( 'and the free text is genuinely optional', count( stored() ), 1 );

echo "\n-- the two logos ------------------------------------------------------\n";

reset_world();
post_logos( png( 400, 120 ) );
$with = submit( answers() );
$row  = only_row();
$ids  = WPCPM_Sponsor_Application::logos_of( $row->ID );
ck( 'a color logo is accepted, stored and recorded on the row', array( $with['outcome'], $ids['colour'] > 0, $ids['white'] ), array( 'sent', true, 0 ) );
ck( 'the attachment carries author 0 and the title the logo card uses', array( $GLOBALS['attachments'][ $ids['colour'] ]['post_author'], $GLOBALS['attachments'][ $ids['colour'] ]['post_title'] ), array( 0, 'Gadgetry Inc logo (color)' ) );
ck( 'and the stored bytes are a real PNG at the uploads path', array( is_file( $GLOBALS['attachments'][ $ids['colour'] ]['file'] ), getimagesize( $GLOBALS['attachments'][ $ids['colour'] ]['file'] )['mime'] ), array( true, 'image/png' ) );
// The S5 review's Finding 3: files a stranger uploaded through a public form were ordinary
// `inherit` attachments, served from /wp-content/uploads/ and listed by the unauthenticated
// media endpoint under the applicant's own title, before anybody had looked at them. The
// status takes the record out of that listing; the generated name takes the file out of reach
// of anybody guessing it off the company's name. Approval publishes both halves.
ck( 'the attachment is private until somebody approves it', $GLOBALS['attachments'][ $ids['colour'] ]['post_status'], 'private' );
ck( 'and its file name is generated, never the company\'s own', array(
	1 === preg_match( '/^sapp-[A-Za-z0-9]{24}\.(png|jpg|webp)$/', basename( (string) $GLOBALS['attachments'][ $ids['colour'] ]['file'] ) ),
	false !== stripos( basename( (string) $GLOBALS['attachments'][ $ids['colour'] ]['file'] ), 'gadgetry' ),
), array( true, false ) );

reset_world();
post_logos( png( 400, 120 ), png( 400, 120 ) );
submit( answers() );
$ids = WPCPM_Sponsor_Application::logos_of( only_row()->ID );
ck( 'both halves land, the white one titled as such', array( $ids['colour'] > 0, $ids['white'] > 0, $GLOBALS['attachments'][ $ids['white'] ]['post_title'] ), array( true, true, 'Gadgetry Inc logo (white)' ) );

reset_world();
post_logos( fake_svg() );
$bad = submit( answers() );
ck( 'an SVG named .png is a problem on the logo question: nothing stored, the answers handed back', array( $bad['outcome'], $bad['stash']['problems']['Logo'], count( stored() ), $GLOBALS['attachments'], $bad['stash']['values']['Company Name'] ), array( 'again', 'image_type', 0, array(), 'Gadgetry Inc' ) );
follow( $bad['url'] );
ck( 'and the page says what was wrong with the file and that the file has to be chosen again', array( false !== strpos( WPCPM_Sponsor_Application::render(), 'not a PNG, JPEG or WebP' ), false !== strpos( WPCPM_Sponsor_Application::render(), 'Choose the file again.' ) ), array( true, true ) );

reset_world();
post_logos( png( 199, 80 ) );
ck( 'a logo narrower than 200 pixels is refused by dimensions', submit( answers() )['stash']['problems']['Logo'], 'image_dimensions' );

// The help on the Logo question asks for 300 pixels, so 300 is what the form holds the files to,
// and the sentence the applicant reads says the width it wanted.
reset_world();
post_logos( png( 299, 80 ) );
$narrow = submit( answers() );
ck( 'a logo 299 pixels wide is refused by dimensions, the help having asked for 300', array( $narrow['stash']['problems']['Logo'], count( stored() ), $GLOBALS['attachments'] ), array( 'image_dimensions', 0, array() ) );
follow( $narrow['url'] );
$narrow_page = WPCPM_Sponsor_Application::render();
ck( 'and the page names the width needed, not the lower one', array( false !== strpos( $narrow_page, 'at least 300 pixels wide' ), false !== strpos( $narrow_page, 'at least 200 pixels wide' ) ), array( true, false ) );

reset_world();
post_logos( png( 300, 80 ) );
ck( 'a logo exactly 300 pixels wide is taken', array( isset( submit( answers() )['stash']['problems']['Logo'] ), count( stored() ) ), array( false, 1 ) );

reset_world();
post_logos( png( 400, 120 ), fake_svg() );
$pair = submit( answers() );
ck( 'one bad file of two refuses the pair, and neither half was stored', array( $pair['outcome'], count( stored() ), $GLOBALS['attachments'] ), array( 'again', 0, array() ) );
ck( 'and the accepted half\'s temporary copy was deleted', count( glob( get_temp_dir() . 'wpcpm-image-*' ) ), 0 );

reset_world();
post_logos( png( 400, 120 ) );
submit( answers(), array( 'honeypot' => 'x' ) );
ck( 'a spam row stores no attachment, whatever it sent', array( get_post_meta( only_row()->ID, WPCPM_Sponsor_Application::META_STATE, true ), $GLOBALS['attachments'] ), array( 'spam', array() ) );

// FANON-7: a request that posts the logo field in the multi-file shape delivers every member
// as an array. `(int)` on a non-empty array is 1, which is UPLOAD_ERR_INI_SIZE, so the host's
// log took two "Array to string conversion" warnings per request and the applicant was told
// the file was too large. A member that is not a scalar is no file at all.
reset_world();
$warnings = array();
set_error_handler(
	static function ( $number, $message ) use ( &$warnings ) {
		$warnings[] = $message;

		return true;
	}
);
$_FILES = array(
	WPCPM_Sponsor_Application::FIELD_LOGO_COLOR => array(
		'name'     => array( 'one.png', 'two.png' ),
		'type'     => array( 'image/png', 'image/png' ),
		'tmp_name' => array( '/tmp/one.png', '/tmp/two.png' ),
		'error'    => array( UPLOAD_ERR_OK, UPLOAD_ERR_OK ),
		'size'     => array( 10, 20 ),
	),
);
$shaped = submit( answers() );
restore_error_handler();
ck( 'an array-shaped file field is no file at all, and raises no warning on the way', array( $shaped['outcome'], $warnings, count( stored() ), WPCPM_Sponsor_Application::logos_of( only_row()->ID ) ), array( 'sent', array(), 1, array( 'colour' => 0, 'white' => 0 ) ) );

reset_world();
$GLOBALS['store_fails'] = true;
post_logos( png( 400, 120 ) );
$stored_anyway = submit( answers() );
$GLOBALS['store_fails'] = false;
ck( 'a Media Library that refuses does not lose the application: the row stands with a signal', array( $stored_anyway['outcome'], count( stored() ), in_array( 'logo-failed', get_post_meta( only_row()->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ), true ), WPCPM_Sponsor_Application::logos_of( only_row()->ID ) ), array( 'sent', 1, true, array( 'colour' => 0, 'white' => 0 ) ) );

echo "\n-- duplicates are flagged and never merged ----------------------------\n";

reset_world();
submit( answers() );
submit( answers( array( 'Company Name' => 'A Different Name' ) ) );
$rows = stored();
ck( 'both rows are kept; the second is flagged on the address and is still new', array( count( $rows ), get_post_meta( $rows[0]->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ), get_post_meta( $rows[1]->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ), get_post_meta( $rows[1]->ID, WPCPM_Sponsor_Application::META_STATE, true ) ), array( 2, array(), array( 'duplicate' ), 'new' ) );
ck( 'the managers hear about both', count( $GLOBALS['managermail'] ), 2 );
reset_world();
submit( answers() );
submit( answers( array( 'Contact Email' => 'someone.else@gadgetry.example' ) ) );
ck( 'the same name under another address is flagged too', get_post_meta( stored()[1]->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ), array( 'duplicate' ) );
reset_world();
submit( answers() );
update_post_meta( stored()[0]->ID, WPCPM_Sponsor_Application::META_STATE, WPCPM_Sponsor_Application::STATE_REJECTED );
submit( answers() );
ck( 'a settled application is not something a new one duplicates', get_post_meta( stored()[1]->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ), array() );

// Minor 4 of the S5 review: both comparisons read `post_title`, which WordPress entity-filters
// on the way in, so no company with an ampersand in its name ever matched anything.
reset_world();
submit( answers( array( 'Company Name' => 'Smith & Jones Ltd' ) ) );
submit( answers( array( 'Company Name' => 'Smith & Jones Ltd', 'Contact Email' => 'someone.else@smithjones.example' ) ) );
ck( 'a company with an ampersand in its name still duplicates itself', array( stored()[0]->post_title, get_post_meta( stored()[1]->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ) ), array( 'Smith &amp; Jones Ltd', array( 'duplicate' ) ) );

reset_world();
submit( answers( array( 'Company Name' => 'widgetry ltd', 'Website' => 'gadgetry.example' ) ) );
ck( 'a company already in the index by name is flagged in-base, trailing space and case aside, and stays new', array( get_post_meta( only_row()->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ), get_post_meta( only_row()->ID, WPCPM_Sponsor_Application::META_STATE, true ) ), array( array( 'in-base' ), 'new' ) );
reset_world();
submit( answers( array( 'Website' => 'WIDGETRY.example/pricing' ) ) );
ck( 'and by website host, www and path aside', get_post_meta( only_row()->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ), array( 'in-base' ) );
ck( 'the matches the screen shows are the index rows themselves', array_keys( WPCPM_Sponsor_Application::index_matches( 'Widgetry Ltd', 'https://nothing.example' ) ), array( 'recSPN00000000001' ) );
ck( 'a host is read off any spelling of a website', array( WPCPM_Sponsor_Application::host_of( 'https://www.Widgetry.example/about' ), WPCPM_Sponsor_Application::host_of( 'widgetry.example' ), WPCPM_Sponsor_Application::host_of( '' ) ), array( 'widgetry.example', 'widgetry.example', '' ) );

echo "\n-- content scoring holds and never refuses ----------------------------\n";

reset_world();
$GLOBALS['disallowed'] = true;
submit( answers() );
ck( 'a submission on the disallowed list is stored and held, saying why, the applicant acknowledged and the managers spared', array( get_post_meta( only_row()->ID, WPCPM_Sponsor_Application::META_STATE, true ), get_post_meta( only_row()->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ), count( $GLOBALS['mail'] ), count( $GLOBALS['managermail'] ) ), array( 'held', array( 'disallowed' ), 1, 0 ) );
reset_world();
submit( answers( array( "Anything else you'd like to share." => 'Visit https://one.example https://two.example https://three.example for more.' ) ) );
ck( 'a submission full of links is held', in_array( 'links', get_post_meta( only_row()->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ), true ), true );
reset_world();
submit( answers( array( 'Contact Person Full Name' => 'Gadgetry Inc' ) ) );
ck( 'a company named after its own contact is held', get_post_meta( only_row()->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ), array( 'name-is-contact' ) );

echo "\n-- when storage itself fails -----------------------------------------\n";

reset_world();
$GLOBALS['post_fails'] = true;
post_logos( png( 400, 120 ) );
$lost = submit( answers() );
$GLOBALS['post_fails'] = false;
ck( 'the sender is told nothing was saved, nothing was, nobody is mailed, the writing comes back', array( $lost['outcome'], count( stored() ), count( $GLOBALS['mail'] ), count( $GLOBALS['managermail'] ), $lost['stash']['values']['Company Name'] ), array( 'lost', 0, 0, 0, 'Gadgetry Inc' ) );
ck( 'and the accepted logo\'s temporary copy did not outlive the refusal', array( $GLOBALS['attachments'], count( glob( get_temp_dir() . 'wpcpm-image-*' ) ) ), array( array(), 0 ) );

// FANON-6: the handler is on `admin_post_` as well as `admin_post_nopriv_`, so a logged-in
// manager can post the form; core takes the author it is given, and the literal 0 is given for
// every row. The comment above it used to claim the opposite.
reset_world();
$GLOBALS['uid'] = 9;
submit( answers() );
ck( 'a submission from a logged-in manager is authored by nobody, like every other', only_row()->post_author, 0 );
$GLOBALS['uid'] = 0;

echo "\n-- the one page that is never cached ----------------------------------\n";

reset_world();
$GLOBALS['on_page'] = 99;
WPCPM_Sponsor_Application::no_cache();
// The headers alone: every draw of the form defines DONOTCACHEPAGE since 1.123.58, and earlier
// checks have drawn it.
ck( 'a page that is not the form is left alone', $GLOBALS['nocache'], 0 );
$GLOBALS['on_page'] = 42;
WPCPM_Sponsor_Application::no_cache();
ck( 'the form\'s own page sends the no-cache headers and says so by the name every page cache reads', array( $GLOBALS['nocache'], defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ), array( 1, true ) );
$GLOBALS['on_page'] = 0;

echo "\n-- the page ------------------------------------------------------------\n";

reset_world();
unset( $GLOBALS['opts'][ WPCPM_Sponsor_Application::OPT_PAGE ] );
ck( 'a lost option adopts the page by slug rather than making a second one', WPCPM_Sponsor_Application::ensure_page(), 42 );
$GLOBALS['posts'] = array();
$GLOBALS['slugs'] = array();
unset( $GLOBALS['opts'][ WPCPM_Sponsor_Application::OPT_PAGE ] );
$page_id = WPCPM_Sponsor_Application::ensure_page();
ck( 'a missing page is created, published, with the slug, the title and the block', array( $page_id > 0, $GLOBALS['posts'][ $page_id ]->post_title, (int) get_option( WPCPM_Sponsor_Application::OPT_PAGE ) ), array( true, 'Sponsor the WordPress Credits Program', $page_id ) );
ck( 'and is never gated: no access level is written on it', isset( $GLOBALS['pmeta'][ $page_id ] ), false );
ck( 'no option this class writes is autoloaded', array_values( array_filter( array_keys( $GLOBALS['autoload'] ), static function ( $name ) { return 0 === strpos( $name, 'wpcpm_' ) && false !== $GLOBALS['autoload'][ $name ]; } ) ), array() );

echo "\n-- the queue's readers -------------------------------------------------\n";

reset_world();
submit( answers( array( 'Company Name' => 'One' ) ) );
submit( answers( array( 'Company Name' => 'Two' ) ), array( 'honeypot' => 'x' ) );
submit( answers( array( 'Company Name' => 'Three' ) ) );
$rows = stored();
update_post_meta( $rows[2]->ID, WPCPM_Sponsor_Application::META_STATE, WPCPM_Sponsor_Application::STATE_INFO );
ck( 'the pending count is what is waiting for somebody', WPCPM_Sponsor_Application::pending_count(), 2 );
ck( 'spam is not waiting for anybody', count( WPCPM_Sponsor_Application::applications( array( WPCPM_Sponsor_Application::STATE_SPAM ) ) ), 1 );
$queue = WPCPM_Sponsor_Application::applications( array( WPCPM_Sponsor_Application::STATE_NEW, WPCPM_Sponsor_Application::STATE_INFO ) );
ck( 'the queue is oldest first', array( $queue[0]->post_title, $queue[1]->post_title ), array( 'One', 'Three' ) );
ck( 'a caller that asks for no states gets no rows, and a state nobody has heard of is dropped', array( WPCPM_Sponsor_Application::applications( array() ), WPCPM_Sponsor_Application::applications( array( 'wide-open' ) ) ), array( array(), array() ) );
ck( 'the queue link names the Sponsors screen and the row', WPCPM_Sponsor_Application::queue_url( 7 ), 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors&wpcpm_sapp_id=7' );

echo "\n-- read off the source ------------------------------------------------\n";

$submit  = method_body( $src, 'handle_submit' );
$offsets = array(
	'actor'      => strpos( $submit, 'WPCPM_Form_Guard::claim_actor(' ),
	'nonce'      => strpos( $submit, 'wp_verify_nonce(' ),
	'closed'     => strpos( $submit, 'self::is_open()' ),
	'honeypot'   => strpos( $submit, 'WPCPM_Form_Guard::honeypot_filled(' ),
	'dwell'      => strpos( $submit, 'self::check_token(' ),
	'fields'     => strpos( $submit, '$cleaned  = self::clean_all(' ),
	'required'   => strpos( $submit, 'self::add_required(' ),
	'consent'    => strpos( $submit, 'self::COL_CONSENT' ),
	// A refused send's files are checked in the same pass as its answers (1.123.58, FORM-13), and
	// never read for a send that is going to be filed until the site-wide degrade has answered.
	'refused'    => strpos( $submit, '$checked = self::accept_logos(' ),
	// The site-wide degrade before the files, not after them (FANON-3): no byte of a
	// stranger's image is re-encoded for a row the day's ceiling is about to hold.
	'site'       => strpos( $submit, 'WPCPM_Form_Guard::claim_site(' ),
	'logos'      => strpos( $submit, '$accepted = self::accept_logos(' ),
	'scoring'    => strpos( $submit, 'self::score(' ),
	'duplicates' => strpos( $submit, 'self::has_open_duplicate(' ),
	'store'      => strpos( $submit, 'self::store(' ),
	'files'      => strpos( $submit, 'self::store_logos(' ),
	'mail'       => strpos( $submit, 'self::mail_applicant(' ),
);
$sorted  = $offsets;
asort( $sorted );
ck( 'the submit path reads in the order the design fixes', array_keys( $sorted ), array_keys( $offsets ) );
ck( 'and every one of the fifteen is there', in_array( false, $offsets, true ), false );

$code = array();
foreach ( explode( "\n", $src ) as $line ) {
	$trimmed = ltrim( $line );
	if ( '' === $trimmed || 0 === strpos( $trimmed, '*' ) || 0 === strpos( $trimmed, '//' ) || 0 === strpos( $trimmed, '/*' ) ) { continue; }
	$code[] = $line;
}
$code = implode( "\n", $code );
// Twice since 1.123.58: once where the per-actor ceiling refuses, to decide whether anything is
// kept (FORM-01), and once as the step after it.
ck( 'nothing on the public path calls check_admin_referer(), and the nonce is verified twice', array( strpos( method_body( $code, 'handle_submit' ), 'check_admin_referer' ), substr_count( method_body( $code, 'handle_submit' ), 'wp_verify_nonce(' ) ), array( false, 2 ) );
ck( 'the submit handler reads no query string', substr_count( $submit, 'WPCPM_Request::text(' ) + substr_count( $submit, 'WPCPM_Request::key(' ) + substr_count( $submit, 'WPCPM_Request::id(' ), 0 );
// Three: the isset, the type test and the read, all inside uploaded(); the docblocks say
// "the files array" so that the count is the code's.
ck( '$_FILES is read in one helper and nowhere else, and never moved on trust', array( substr_count( $src, '$_FILES' ), preg_match( '/wp_handle_upload|move_uploaded_file/', $src ) ), array( 3, 0 ) );
ck( 'no file is stored before every check passes', strpos( $src, 'WPCPM_Image_Upload::accept' ) < strpos( $src, 'WPCPM_Image_Upload::store' ), true );
ck( 'every string a person reads says color', preg_match( '/\bcolour\b/', preg_replace( "/'colour'/", '', $src ) ), 0 );
ck( 'no em or en dash', preg_match( '/\x{2013}|\x{2014}/u', $src ), 0 );
// FANON-6: a comment that describes behavior the code does not have is a defect of its own.
ck( 'no comment claims a manager\'s test submission carries their name', strpos( $src, 'leaves their name on the row' ), false );

$slugs = array();
preg_match_all( "/self::bounce\(\s*'([a-z-]+)'/", $src, $found );
foreach ( $found[1] as $slug ) {
	// `again` says no sentence since 1.123.58: the summary of its problems is what it says.
	if ( 'sent' !== $slug && 'sent-quiet' !== $slug && 'again' !== $slug && ! isset( WPCPM_Sponsor_Application::outcomes()[ $slug ] ) ) {
		$slugs[] = $slug;
	}
}
ck( 'every outcome the handler stashes has a sentence, and "sent" is drawn as a panel instead', array( $slugs, isset( WPCPM_Sponsor_Application::outcomes()['sent'] ) ), array( array(), false ) );

echo "\n-- the cap on unauthenticated outbound mail -----------------------------\n";

reset_world();
for ( $i = 0; $i < WPCPM_Form_Guard::MAIL_PER_DAY; $i++ ) {
	WPCPM_Ceiling::claim( WPCPM_Sponsor_Application::MAIL_KEY, WPCPM_Form_Guard::MAIL_PER_DAY, DAY_IN_SECONDS );
}
$capped = submit( answers() );
ck( 'past the ceiling the application is still stored and new, the queue is told why, and the applicant is told plainly', array( count( stored() ), get_post_meta( only_row()->ID, WPCPM_Sponsor_Application::META_STATE, true ), in_array( 'mail-ceiling', (array) get_post_meta( only_row()->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ), true ), $capped['outcome'] ), array( 1, 'new', true, 'sent-quiet' ) );

// A cached copy of any page the form is drawn on would hand one visitor another's token, answers or
// confirmation, so every draw sends the headers, the block's and the shortcode's alike (1.123.58).
reset_world();
$GLOBALS['on_page'] = 99;
$GLOBALS['nocache'] = 0;
WPCPM_Sponsor_Application::render();
ck( 'a draw of the form on a page that is not its configured one sends the no-cache headers', array( $GLOBALS['nocache'], defined( 'DONOTCACHEPAGE' ) ), array( 1, true ) );
unset( $GLOBALS['on_page'] );

echo "\n-- a refusal keeps every answer and says it once (1.123.58) ---------------\n";

/** The page a redirect lands on, drawn. */
function page_after( array $landed ) {
	follow( $landed['url'] );

	return WPCPM_Sponsor_Application::render();
}

/** The transients written under the form's own prefix. */
function kept_transients() {
	return array_values( preg_grep( '/^' . WPCPM_Sponsor_Application::TRANSIENT_PREFIX . '/', array_keys( $GLOBALS['transients'] ) ) );
}

/** The ceiling at its limit for this connection, at 13:20 on the suite's clock, the time shown as H:i. */
function at_the_limit() {
	$GLOBALS['opts']['time_format'] = 'H:i';
	WPCPM_Ceiling::for_tests(
		function () {
			return gmmktime( 13, 20, 0, 11, 6, 2026 );
		}
	);
	for ( $i = 0; $i < WPCPM_Form_Guard::PER_HOUR; $i++ ) {
		WPCPM_Form_Guard::claim_actor( WPCPM_Form_Guard::actor_key( WPCPM_Sponsor_Application::ACTOR_PREFIX ), WPCPM_Form_Guard::PER_HOUR );
	}
}

/** The id a question's control is drawn with. */
function control_id( $column ) {
	return 'wpcpm-sponsor-application-' . WPCPM_Sponsor_Application::form_key( $column );
}

reset_world();
$refused = submit( answers( array( 'Company Name' => '', 'Contact Person Full Name' => '' ) ) );
$page    = page_after( $refused );
$summary = strpos( $page, '<div class="wpcpm-errors" role="alert" tabindex="-1"><h2 class="wpcpm-errors__title">Two answers need a change</h2>' );
$name_at = strpos( $page, '<a href="#' . control_id( 'Company Name' ) . '">Name of your company</a>' );
$who_at  = strpos( $page, '<a href="#' . control_id( 'Contact Person Full Name' ) . '">Name of the person we should contact</a>' );
$set_at  = strpos( $page, '<fieldset' );
ck(
	'a refused send opens the form with the summary: its heading counts the problems, and each links its field by the field\'s label',
	array( false !== $summary && $summary < $set_at, false !== $name_at && $summary < $name_at && $name_at < $who_at, false !== $who_at && $who_at < $set_at ),
	array( true, true, true )
);
ck( 'and the old generic sentence is gone', strpos( $page, 'Please look at the answers marked below' ), false );

reset_world();
$both = submit( answers( array( 'Company Name' => '', 'Privacy Policy Compliance' => null ) ) );
$page = page_after( $both );
ck(
	'consent is checked in the same pass as the other answers: one bounce marks the box and the missing answer together',
	array( array_keys( $both['stash']['problems'] ?? array() ), false !== strpos( $page, 'Tick this box to send the form.' ), 1 === preg_match( '#id="' . control_id( 'Privacy Policy Compliance' ) . '" name="[^"]+" value="1" required="required" aria-invalid="true"#', $page ), count( stored() ) ),
	array( array( 'Company Name', 'Privacy Policy Compliance' ), true, true, 0 )
);

reset_world();
post_logos( png( 400, 200 ), png( 400, 200 ) );
$chosen = submit( answers( array( 'Company Name' => '' ) ) );
post_logos( png( 400, 200 ), png( 400, 200 ) );
$page   = page_after( $chosen );
$_FILES = array();
ck(
	'a bounce for any reason with chosen logos says at each logo that the file must be chosen again',
	array(
		$chosen['stash']['problems'][ WPCPM_Sponsor_Application::FIELD_LOGO_COLOR ] ?? null,
		$chosen['stash']['problems'][ WPCPM_Sponsor_Application::FIELD_LOGO_WHITE ] ?? null,
		false !== strpos( $page, 'aria-invalid="true" aria-describedby="wpcpm-sponsor-application-logo-color-problem ' . control_id( 'Logo' ) . '-help" /><span class="wpcpm-field__problem" id="wpcpm-sponsor-application-logo-color-problem">A chosen file cannot be kept when the form comes back. Choose the file again.</span>' ),
		false !== strpos( $page, '<span class="wpcpm-field__problem" id="wpcpm-sponsor-application-logo-white-problem">A chosen file cannot be kept when the form comes back. Choose the file again.</span>' ),
		$GLOBALS['attachments'],
	),
	array( 'file_again', 'file_again', true, true, array() )
);
reset_world();
post_logos( png( 100, 50 ) );
$narrow = submit( answers( array( 'Company Name' => '' ) ) );
ck(
	'and a too-small logo is found in the same pass as a missing name',
	array( $narrow['stash']['problems']['Company Name'] ?? null, $narrow['stash']['problems']['Logo'] ?? null, count( stored() ) ),
	array( 'required', 'image_dimensions', 0 )
);

reset_world();
at_the_limit();
$busy = submit( answers() );
$page = page_after( $busy );
ck(
	'a busy connection with a good nonce keeps the answers and draws the form, with the sentence that says when to try again',
	array( '' !== $busy['id'], $busy['outcome'], $busy['stash']['values']['Company Name'] ?? null, false !== strpos( $page, 'Too many attempts were made from this connection in this hour, so this one was not taken. Your answers are still here: send the form again after 14:00.' ), false !== strpos( $page, 'Send this application</button>' ), false !== strpos( $page, 'value="Gadgetry Inc"' ), count( stored() ) ),
	array( true, 'busy-kept', 'Gadgetry Inc', true, true, true, 0 )
);

reset_world();
at_the_limit();
$busy = submit( answers(), array( 'nonce' => 'nonce-stale' ) );
$page = page_after( $busy );
ck(
	'a busy post with no valid nonce stores no stash',
	array( kept_transients(), $busy['url'], false !== strpos( $page, 'Too many attempts were made from this connection in this hour, so this one was not taken. Send the form again after 14:00.' ), strpos( $page, '<form' ) ),
	array( array(), 'https://example.test/sponsor-application/?' . WPCPM_Sponsor_Application::QUERY_OUTCOME . '=busy', true, false )
);

reset_world();
at_the_limit();
$busy = submit( answers( array( "Anything else you'd like to share." => str_repeat( 'a', 60001 ) ) ) );
$page = page_after( $busy );
ck(
	'a busy post too long to keep keeps nothing and says so',
	array( kept_transients(), $busy['outcome'], false !== strpos( $page, 'Too many attempts were made from this connection in this hour, so this one was not taken, and the answers were too long to keep here. Send the form again after 14:00.' ), strpos( $page, '<form' ) ),
	array( array(), 'busy-unkept', true, false )
);
WPCPM_Ceiling::for_tests( null );

reset_world();
$typo = submit( answers( array( 'Contact Email' => 'name@campus' ) ) );
$page = page_after( $typo );
ck(
	'a refused address comes back as typed',
	array( $typo['stash']['problems'] ?? null, 1 === preg_match( '#id="' . control_id( 'Contact Email' ) . '" name="[^"]+" value="name@campus"#', $page ) ),
	array( array( 'Contact Email' => 'bad_email' ), true )
);

reset_world();
$token  = dwell_token( 60 );
$first  = submit( answers(), array( 'token' => $token ) );
$second = submit( answers(), array( 'token' => $token ) );
ck(
	'a second press with the same token goes to the first press\'s confirmation and stores nothing',
	array( count( stored() ), $second['outcome'], $second['stash']['reference'] ?? null, $second['stash']['email'] ?? null ),
	array( 1, 'sent', $first['stash']['reference'] ?? 'none', 'administrator@example.test' )
);

reset_world();
$token = dwell_token( 60 );
$_POST = array( '_wpnonce' => wp_create_nonce( WPCPM_Sponsor_Application::ACTION_SUBMIT ) );
WPCPM_Sponsor_Application::check_token( $token );
$key   = WPCPM_Form_Guard::token_key( WPCPM_Sponsor_Application::DWELL_SCOPE, $token );
$reads = 0;
$GLOBALS['filtered']['wpcpm_form_guard_pause'] = function () use ( &$reads, $key ) {
	return function ( $microseconds ) use ( &$reads, $key ) {
		if ( 3 === ++$reads ) {
			// The first press's row, as its store writes the part a confirmation reads.
			$row = wp_insert_post( array( 'post_type' => WPCPM_Sponsor_Application::POST_TYPE, 'post_status' => 'private' ) );
			update_post_meta( $row, WPCPM_Sponsor_Application::META_STATE, WPCPM_Sponsor_Application::STATE_NEW );
			update_post_meta( $row, WPCPM_Sponsor_Application::META_FIELDS, array( 'Company Name' => 'Gadgetry Inc', 'Contact Email' => 'administrator@example.test' ) );
			update_post_meta( $row, WPCPM_Sponsor_Application::META_REFERENCE, WPCPM_Sponsor_Application::reference( $row ) );
			WPCPM_Form_Guard::landed( $key, $row );
		}
	};
};
$second = submit( answers(), array( 'token' => $token ) );
$GLOBALS['filtered'] = array();
ck(
	'a second press while the first is still in flight waits for its row',
	array( count( stored() ), $reads, $second['outcome'], $second['stash']['reference'] ?? null, $second['stash']['email'] ?? null ),
	array( 1, 3, 'sent', stored() ? WPCPM_Sponsor_Application::reference( stored()[0]->ID ) : 'none', 'administrator@example.test' )
);

reset_world();
$token  = dwell_token( 60 );
$first  = submit( answers( array( 'Privacy Policy Compliance' => null ) ), array( 'token' => $token ) );
$second = submit( answers(), array( 'token' => $token ) );
ck( 'the sponsor form waits twelve reads for the first press\'s row, which re-encodes two images before it exists', false !== strpos( method_body( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-application.php' ), 'answer_second_press' ), 'WPCPM_Form_Guard::wait_for_row( $key, 12 )' ), true );
ck(
	'a used token whose first press bounced bounces stale with the answers',
	array( $first['outcome'], $second['outcome'], $second['stash']['values']['Company Name'] ?? null, count( stored() ) ),
	array( 'again', 'stale', 'Gadgetry Inc', 0 )
);

reset_world();
$_GET = array( WPCPM_Sponsor_Application::QUERY_STASH => 'answersthathaveexpired' );
$page = WPCPM_Sponsor_Application::render();
ck(
	'a stash id whose answers have expired draws the form empty, with the sentence that says so, and marks no field',
	array( false !== strpos( $page, 'The answers kept for this page have expired, so the form is empty again. If you sent the form, nothing more is needed; if you did not, fill it in and send it again.' ), false !== strpos( $page, '<form' ), strpos( $page, 'aria-invalid' ), strpos( $page, 'wpcpm-errors' ) ),
	array( true, true, false, false )
);
$_GET = array();

echo "\n-- the editor's preview -----------------------------------------------\n";

// Last, because a define cannot be taken back.
define( 'REST_REQUEST', true );
reset_world();
$preview = WPCPM_Sponsor_Application::render();
ck( 'the editor is shown no form and no token, the groups the form draws and how many questions each asks', array( strpos( $preview, '<form' ), strpos( $preview, WPCPM_Sponsor_Application::TOKEN_FIELD ), substr_count( $preview, '<li>' ), false !== strpos( $preview, '2 questions' ) ), array( false, false, 5, true ) );
// The summary is what the form asks, so it counts the tier question only while the form draws it,
// and, the support question gone (1.123.12), it lists the support group only then: a group the form
// does not draw is not one the summary names with "0 questions".
$support_line = '<li><strong>How you would like to support the program</strong> ';
tiers_on();
$preview_on = WPCPM_Sponsor_Application::render();
ck( 'the support group is in the summary only once the switch is on, with its one question (1.113.0, 1.123.12)', array( strpos( $preview, 'How you would like to support the program' ), strpos( $preview, '0 questions' ), false !== strpos( $preview_on, $support_line . '1 question</li>' ), substr_count( $preview_on, '<li>' ) ), array( false, false, true, 6 ) );

/* ---- part 2: the six states and the six decisions ------------------------ */

// The functions and classes below are declared at the top level of the file, so PHP hoists
// them: they exist from the first line of the run even though they are written here.

class WP_User {
	public $ID = 0, $display_name = '', $user_email = '';
	public function __construct( $id = 0, $name = '', $email = '' ) { $this->ID = (int) $id; $this->display_name = $name; $this->user_email = $email; }
	public function exists() { return $this->ID > 0; }
}
function wp_get_current_user() { return isset( $GLOBALS['users'][ $GLOBALS['uid'] ] ) ? $GLOBALS['users'][ $GLOBALS['uid'] ] : new WP_User( 0 ); }
// No account holds an applicant's address in this file, so `queue_facts()` never raises the
// account mark here: that mark is the Sponsors screen suite's business, and this one reads the
// facts for the half-done signal alone. One check names an account that holds it.
function get_user_by( $field, $value ) { return isset( $GLOBALS['holds_address'] ) && $GLOBALS['holds_address']->user_email === $value ? $GLOBALS['holds_address'] : false; }
// With `$GLOBALS['faithful_nonces']` set (Task 13d), the referer field after it, as core prints it, so a form's posted
// fields compare with the shared parts' `WPCPM_UI::nonce()`.
function wp_nonce_field( $a = '', $n = '', $r = true, $e = true ) { echo '<input type="hidden" name="_wpnonce" value="nonce-' . esc_attr( $a ) . '" />' . ( $r && ! empty( $GLOBALS['faithful_nonces'] ) ? wp_referer_field( false ) : '' ); }
function wp_referer_field( $display = true ) { $field = '<input type="hidden" name="_wp_http_referer" value="/wp-admin/admin.php?page=wpcpm-sponsors" />'; if ( $display ) { echo $field; } return $field; }
function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) { $GLOBALS['nonce_checked'][] = $action; return true; }
function wp_delete_attachment( $id, $force = false ) { $GLOBALS['deleted_attachments'][] = (int) $id; unset( $GLOBALS['attachments'][ (int) $id ] ); return true; }
/**
 * The flash: a press's outcome on each channel, which `decide()` reads and clears for every press,
 * and apart from it a refused form's typing, which waits per user and channel, as user meta keeps
 * it, across presses until `take()` hands it back once and clears it, or `sweep()` clears it
 * unread. bin/test-flash.php pins the real class.
 */
class WPCPM_Flash {
	public static function set( $channel, $value, $user_id = 0 ) {
		if ( 0 === strpos( (string) $channel, WPCPM_Typed_Text::KEPT_CHANNEL ) ) {
			$GLOBALS['kept_typing'][ (int) ( $user_id ? $user_id : $GLOBALS['uid'] ) ][ (string) $channel ] = $value;
			return;
		}
		$GLOBALS['flash'][ $channel ] = $value;
	}
	public static function take( $channel, $user_id = 0 ) {
		if ( 0 === strpos( (string) $channel, WPCPM_Typed_Text::KEPT_CHANNEL ) ) {
			$uid   = (int) ( $user_id ? $user_id : $GLOBALS['uid'] );
			$value = $GLOBALS['kept_typing'][ $uid ][ (string) $channel ] ?? '';
			unset( $GLOBALS['kept_typing'][ $uid ][ (string) $channel ] );
			return $value;
		}
		$v = isset( $GLOBALS['flash'][ $channel ] ) ? $GLOBALS['flash'][ $channel ] : '';
		unset( $GLOBALS['flash'][ $channel ] );
		return $v;
	}
	public static function sweep( $stale, $user_id = 0 ) {
		$uid = (int) ( $user_id ? $user_id : $GLOBALS['uid'] );
		foreach ( $GLOBALS['kept_typing'][ $uid ] ?? array() as $channel => $value ) {
			if ( $stale( (string) $channel, $value ) ) {
				unset( $GLOBALS['kept_typing'][ $uid ][ $channel ] );
			}
		}
	}
}
class WPCPM_Sponsors {
	const FLASH = 'sponsors_admin';
}
if ( ! class_exists( 'WPCPM_Sponsor_Approval' ) ) {
	/** The approval, at its contract: journaled, answering what the test says. The real approval class is never loaded here. */
	class WPCPM_Sponsor_Approval {
	// The account an approval made for the application: none here.
	public static function stamped_user( $id ) { return 0; }
		public static function approve( $application_id, $manager_id, $test = false ) {
			$GLOBALS['approve_calls'][] = array( (int) $application_id, (int) $manager_id, (bool) $test );
			return $GLOBALS['approve_answer'];
		}
		/**
		 * The real class's own test, restated rather than switched by a global: a record
		 * stamped and nothing decided since. Written out here so the refusals below are
		 * pinned against the condition itself and not against a flag this file sets.
		 * `bin/test-sponsor-approval.php` pins the real one against the real class.
		 */
		public static function is_half_done( $application_id ) {
			if ( '' === (string) get_post_meta( (int) $application_id, WPCPM_Sponsor_Application::META_RECORD, true ) ) {
				return false;
			}

			return in_array( (string) get_post_meta( (int) $application_id, WPCPM_Sponsor_Application::META_STATE, true ), WPCPM_Sponsor_Application::open_states(), true );
		}
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-return.php';

// The Administrator Dashboard's page, which an opened application its card lists links into.
require_once __DIR__ . '/stubs/administrators-dashboard.php';

if ( ! class_exists( 'WPCPM_Administrators_Cards' ) ) {
	/**
	 * The Administrator Dashboard's cards, for the one number an opened application reads from them:
	 * how many open applications the Sponsor applications card lists, past which an opened one is
	 * decided on the Sponsors screen. A number of its own here, apart from the queue's `QUEUE_MAX`,
	 * which equals it on a real site, so a check can tell which of the two the opened application
	 * reads.
	 */
	class WPCPM_Administrators_Cards {
		const LIMIT = 40;
	}
}

/**
 * Press one decision as the current user and answer with what came back.
 *
 * @param string $handler The handler's name.
 * @param int    $id      The application.
 * @param array  $fields  Other posted fields.
 * @return array `flash` (channel => status), `url`, `died`.
 */
function decide( $handler, $id, array $fields = array() ) {
	$_POST = array_merge( array( WPCPM_Sponsor_Application::FIELD_APPLICATION => $id ), $fields );
	$GLOBALS['flash'] = array();
	$url  = '';
	$died = '';

	try {
		call_user_func( array( 'WPCPM_Sponsor_Application', $handler ) );
	} catch ( Exception $e ) {
		if ( 0 === strpos( $e->getMessage(), 'wp_die: ' ) ) {
			$died = substr( $e->getMessage(), 8 );
		} else {
			$url = str_replace( 'redirect: ', '', $e->getMessage() );
		}
	}

	return array(
		'flash' => $GLOBALS['flash'],
		'url'   => $url,
		'died'  => $died,
	);
}

/** The status flashed on the Sponsors screen's channel by the last decision, or ''. */
function flashed( array $decided ) {
	return isset( $decided['flash']['sponsors_admin'] ) ? (string) $decided['flash']['sponsors_admin'] : '';
}

/** A fresh application through the real form, as a manager finds it. */
function seed_application( array $overrides = array(), $logo = false ) {
	if ( $logo ) {
		post_logos( png( 400, 120 ), png( 400, 120 ) );
	}

	submit( answers( $overrides ) );
	$rows = stored();

	return (int) end( $rows )->ID;
}

/** Become the manager, with an address the question can be replied to. */
function as_manager() {
	$GLOBALS['users'] = array( 3 => new WP_User( 3, 'Manager Three', 'administrator@example.test' ) );
	$GLOBALS['uid']   = 3;
	$GLOBALS['caps']  = true;
}

echo "\n-- the six states and the six decisions --------------------------------\n";

ck( 'the six states', WPCPM_Sponsor_Application::states(), array( 'new', 'held', 'spam', 'info', 'approved', 'rejected' ) );
ck( 'open, reopenable and purgeable, exactly as the institution queue has them', array( WPCPM_Sponsor_Application::open_states(), WPCPM_Sponsor_Application::reopen_states(), WPCPM_Sponsor_Application::purgeable_states() ), array( array( 'new', 'held', 'info' ), array( 'held', 'info', 'spam', 'rejected' ), array( 'spam', 'rejected', 'approved' ) ) );
ck( 'six actions, one apiece, under the stem', array( WPCPM_Sponsor_Application::ACTION_APPROVE, WPCPM_Sponsor_Application::ACTION_INFO, WPCPM_Sponsor_Application::ACTION_REJECT, WPCPM_Sponsor_Application::ACTION_SPAM, WPCPM_Sponsor_Application::ACTION_REOPEN, WPCPM_Sponsor_Application::ACTION_PURGE ), array( 'wpcpm_sapp_approve', 'wpcpm_sapp_info', 'wpcpm_sapp_reject', 'wpcpm_sapp_spam', 'wpcpm_sapp_reopen', 'wpcpm_sapp_purge' ) );
ck( 'every state has a label in the manager\'s words', count( array_filter( array_map( array( 'WPCPM_Sponsor_Application', 'state_label' ), WPCPM_Sponsor_Application::states() ), 'strlen' ) ), 6 );

$src    = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-application.php' );
// What holding does, on the screen of the application that is held: it spares the Administrators a
// message and nothing more (a held application is read in the screen's render_signals(), which no
// suite here draws, so the sentence is held to the source).
ck( 'the sentence on a held application says holding spares the Administrators a message, not "the managers"', array( false !== strpos( $src, 'Holding spares the Administrators a message and nothing more.' ), false !== strpos( $src, 'Holding spares the managers' ) ), array( true, false ) );
$leaves = array();
preg_match_all( "/self::leave\(\s*'([a-z-]+)'/", $src, $found );
foreach ( array_unique( $found[1] ) as $slug ) {
	if ( ! isset( WPCPM_Sponsor_Application::manager_messages()[ $slug ] ) ) {
		$leaves[] = $slug;
	}
}
$mapped = array();
foreach ( array( 'wpcpm_sapp_unknown', 'wpcpm_sapp_state', 'wpcpm_sapp_busy', 'wpcpm_sapp_fields', 'wpcpm_sapp_no_email', 'wpcpm_sapp_name', 'wpcpm_sapp_record', 'wpcpm_sapp_account', 'wpcpm_sapp_actor', 'anything-else' ) as $code ) {
	$mapped[] = isset( WPCPM_Sponsor_Application::manager_messages()[ WPCPM_Sponsor_Application::approval_outcome( $code ) ] );
}
ck( 'every status a decision leaves has a sentence, and every approval refusal maps to one', array( $leaves, in_array( false, $mapped, true ) ), array( array(), false ) );
// An address an account already holds approves nothing: the sentence names where that account is
// attached on purpose, the sponsor's accounts opened by Manage accounts on the Sponsors screen, and
// says that way is for a company that is a sponsor here already, since the refused approval made no
// record for one that is not.
// The Sponsors screen is where this is said and done while the dashboard has no page.
WPCPM_Administrators_Dashboard::$url = '';
ck( 'a contact address that already belongs to an account approves nothing, and its sentence sends the manager to Manage accounts on the Sponsors screen\'s Accounts tab only for a company that is already a sponsor here', array( WPCPM_Sponsor_Application::approval_outcome( 'wpcpm_sapp_conflict' ), WPCPM_Sponsor_Application::manager_messages()['account-conflict'] ), array( 'account-conflict', array( 'error', 'Nothing was approved. The contact address already belongs to an account on this site, so approving would hand that person a sponsor\'s dashboard. Ask the company for another address, or, if the company is already a sponsor here, attach the existing account on purpose from Manage accounts on the Sponsors screen\'s Accounts tab.' ) ) );
WPCPM_Administrators_Dashboard::$url = 'https://example.test/administrator-dashboard/';
// Seven `admin_post_` registrations (the submit and the six decisions) and one `nopriv`, the submit's.
ck( 'the six decisions register under admin_post_ beside the submit, and only the submit is nopriv', array( substr_count( method_body( $src, 'init' ), "'admin_post_' . self::ACTION_" ), substr_count( method_body( $src, 'init' ), 'admin_post_nopriv_' ) ), array( 7, 1 ) );

echo "\n-- who may decide -------------------------------------------------------\n";

reset_world();
$id = seed_application();
$GLOBALS['uid']  = 21;
$GLOBALS['caps'] = false;
$GLOBALS['nonce_checked'] = array();
$refused = decide( 'handle_reject', $id );
ck( 'a non-manager meets wp_die() before the nonce is even looked at', array( '' !== $refused['died'], $GLOBALS['nonce_checked'] ), array( true, array() ) );
as_manager();
decide( 'handle_reject', 9999 );
ck( 'the nonce is keyed to the action and the application together, and checked before the post is read', end( $GLOBALS['nonce_checked'] ), 'wpcpm_sapp_reject_9999' );
ck( 'an application nobody has is the one refusal', flashed( decide( 'handle_reject', 9999 ) ), 'sapp-unknown' );
ck( 'and so is a post of another type', flashed( decide( 'handle_reject', 42 ) ), 'sapp-unknown' );

echo "\n-- a question ----------------------------------------------------------\n";

reset_world();
as_manager();
$id = seed_application();
$GLOBALS['mail'] = array();
ck( 'a question shorter than ten characters is refused and nothing moves', array( flashed( decide( 'handle_info', $id, array( 'wpcpm_question' => 'Why?' ) ) ), get_post_meta( $id, WPCPM_Sponsor_Application::META_STATE, true ), count( $GLOBALS['mail'] ) ), array( 'sapp-question', 'new', 0 ) );
$asked = decide( 'handle_info', $id, array( 'wpcpm_question' => "Which of your plans would students get?\n\nAnd for how long?" ) );
ck( 'a question is mailed to the applicant with the manager\'s address to reply to', array( flashed( $asked ), count( $GLOBALS['mail'] ), mail_said( 0, 'to' ), mail_said( 0, 'context' ), $GLOBALS['mail'][0]['headers'] ), array( 'sapp-info', 1, 'administrator@example.test', 'sponsor-information', array( 'Reply-To: administrator@example.test' ) ) );
ck( 'the subject carries the site and the reference, the body the question with its paragraphs and how to answer', array( mail_said( 0, 'subject' ), false !== strpos( mail_said( 0, 'body' ), "Which of your plans would students get?\n\nAnd for how long?" ), false !== strpos( mail_said( 0, 'body' ), 'Reply to this message' ) ), array( sprintf( '[WordPress Education] A question about your application (SAPP-2026-%04d)', $id ), true, true ) );
$events = get_post_meta( $id, WPCPM_Sponsor_Application::META_EVENT );
ck( 'the state moves to info and the history keeps the question, with the manager as the actor', array( get_post_meta( $id, WPCPM_Sponsor_Application::META_STATE, true ), end( $events )['event'], end( $events )['actor'], false !== strpos( end( $events )['note'], 'Which of your plans' ) ), array( 'info', 'information requested', 3, true ) );
ck( 'a question can be asked again while it waits', flashed( decide( 'handle_info', $id, array( 'wpcpm_question' => 'One more thing: which countries?' ) ) ), 'sapp-info' );
$GLOBALS['mail_fails'] = true;
$unsent = decide( 'handle_info', $id, array( 'wpcpm_question' => 'And one more question here.' ) );
$GLOBALS['mail_fails'] = false;
$events = get_post_meta( $id, WPCPM_Sponsor_Application::META_EVENT );
ck( 'a question that could not be handed off moves nothing and says so', array( flashed( $unsent ), count( $events ) ), array( 'sapp-not-sent', 3 ) );

echo "\n-- a question, counted and mailed as typed ------------------------------\n";

/** A typing of exactly $limit characters as a person counts them (a line break is one), made of $unit and padded with "x". */
function app_filled( $unit, $limit ) {
	$one  = mb_strlen( str_replace( "\r\n", "\n", $unit ) );
	$text = str_repeat( $unit, intdiv( $limit, $one ) );
	return $text . str_repeat( 'x', $limit - mb_strlen( str_replace( "\r\n", "\n", $text ) ) );
}
reset_world();
as_manager();
$id = seed_application();
// A "<" that opens no tag is written `&lt;` by the cleaner, and the quote marks and ampersands after
// it entities too: 103 characters as typed, 120 as stored.
$q_typed  = 'Do your student plans start at fewer than < 10 seats? We would also like the "terms" & conditions page.';
$q_stored = 'Do your student plans start at fewer than &lt; 10 seats? We would also like the &quot;terms&quot; &amp; conditions page.';
ck( 'the stand-in is core\'s cleaner: it hands the question back in this form', array( sanitize_textarea_field( $q_typed ), mb_strlen( $q_typed ), mb_strlen( $q_stored ) ), array( $q_stored, 103, 120 ) );
$GLOBALS['mail'] = array();
$asked = decide( 'handle_info', $id, array( 'wpcpm_question' => $q_typed ) );
ck( 'the applicant, an outside company, is mailed the question as typed', array( flashed( $asked ), mail_said( 0, 'body' ) ), array( 'sapp-info', "Thank you for offering to sponsor the WordPress Credits Program. Before an Administrator can take your application further, they have one question:\r\n\r\n" . $q_typed . "\r\n\r\nReply to this message and your answer reaches them directly." ) );
$events = get_post_meta( $id, WPCPM_Sponsor_Application::META_EVENT );
ck( 'and the history keeps it as the cleaner stored it', end( $events )['note'], $q_stored );
$GLOBALS['mail'] = array();
$before = count( get_post_meta( $id, WPCPM_Sponsor_Application::META_EVENT ) );
$tagged = decide( 'handle_info', $id, array( 'wpcpm_question' => 'Do you <3 our <b>students</b> > all the others?' ) );
ck( 'a question with "<b>students</b>" in it is refused now, because the cleaner would take "<b>" and "</b>", and nothing is sent or written', array( flashed( $tagged ), count( $GLOBALS['mail'] ), count( get_post_meta( $id, WPCPM_Sponsor_Application::META_EVENT ) ) - $before ), array( 'sapp-loss', 0, 0 ) );
// The history's writer cleans its note again, so a question read back to "<3 our students >" would
// be taken for a tag there: it is handed the stored form. A ">" typed out as "&gt;" after a "<3" is
// one the cleaner keeps, and read back it closes the "<3".
$GLOBALS['mail'] = array();
decide( 'handle_info', $id, array( 'wpcpm_question' => 'Do you <3 our students &gt; all the others?' ) );
$events = get_post_meta( $id, WPCPM_Sponsor_Application::META_EVENT );
ck( 'a question with "<3" and a ">" is mailed as it reads and kept in the history with every word', array( false !== strpos( mail_said( 0, 'body' ), "\r\nDo you <3 our students > all the others?\r\n" ), end( $events )['note'] ), array( true, 'Do you &lt;3 our students &gt; all the others?' ) );
$GLOBALS['mail'] = array();
ck( 'nine characters as typed are under ten, though the cleaner stores them in sixteen: nothing is sent', array( mb_strlen( sanitize_textarea_field( 'a < b & c' ) ), flashed( decide( 'handle_info', $id, array( 'wpcpm_question' => 'a < b & c' ) ) ), count( $GLOBALS['mail'] ) ), array( 16, 'sapp-question', 0 ) );
$q_at = app_filled( "Do plans start at fewer than < 10 seats? Q&A: \"terms\" & conditions.\r\n", 2000 );
$GLOBALS['mail'] = array();
$asked = decide( 'handle_info', $id, array( 'wpcpm_question' => $q_at ) );
$events = get_post_meta( $id, WPCPM_Sponsor_Application::META_EVENT );
ck( 'a question of 2,000 characters as typed, longer as stored, is sent whole and kept whole', array( mb_strlen( sanitize_textarea_field( $q_at ) ) > 2000, flashed( $asked ), false !== strpos( mail_said( 0, 'body' ), "\r\n\r\n" . $q_at . "\r\n\r\n" ), end( $events )['note'] === sanitize_textarea_field( $q_at ) ), array( true, 'sapp-info', true, true ) );
$GLOBALS['mail'] = array();
$before = count( get_post_meta( $id, WPCPM_Sponsor_Application::META_EVENT ) );
$long   = decide( 'handle_info', $id, array( 'wpcpm_question' => $q_at . 'x' ) );
ck( 'one character more is refused with its own sentence, and nothing is sent or written', array( flashed( $long ), count( $GLOBALS['mail'] ), count( get_post_meta( $id, WPCPM_Sponsor_Application::META_EVENT ) ) - $before ), array( 'sapp-too-long', 0, 0 ) );
ck( 'the sentence says the limit and what to do', WPCPM_Sponsor_Application::manager_messages()['sapp-too-long'] ?? null, array( 'error', 'Nothing was sent. The question is longer than 2000 characters: shorten it and send it again.' ) );

// Both limits are counted on what was typed, as the box counts it: an entity typed out is as many
// characters as it was typed with, and a reference typed out after a "<", which the cleaner writes
// in core's longer form (`&#9;` as `&#009;`), is counted as it was typed too.
$s_length = static function ( $handler, $field, $typed ) {
	reset_world();
	as_manager();
	$id                     = seed_application();
	$GLOBALS['mail']        = array();
	$GLOBALS['kept_typing'] = array();
	$decided                = decide( $handler, $id, array( $field => $typed ) );
	$form                   = WPCPM_Typed_Text::KEPT_CHANNEL . ( 'wpcpm_question' === $field ? WPCPM_Sponsor_Application::TYPED_QUESTION : WPCPM_Sponsor_Application::TYPED_REASON ) . ':' . $id;
	$got                    = array( flashed( $decided ), get_post_meta( $id, WPCPM_Sponsor_Application::META_STATE, true ), count( $GLOBALS['mail'] ), $GLOBALS['kept_typing'][3][ $form ]['typed'] ?? array() );
	$GLOBALS['mail']        = array();
	$GLOBALS['kept_typing'] = array();

	return $got;
};
$s_at_most = str_repeat( 'Ages 8 < 12 &#9; ok. ', 95 ) . 'Done.';
ck( 'the question below is 2,000 characters as typed, and the count of what the cleaner keeps reads it as more', array( WPCPM_Typed_Text::box_length( $s_at_most ), WPCPM_Typed_Text::typed_length( sanitize_textarea_field( $s_at_most ) ) > WPCPM_Sponsor_Application::MAX_NOTE, WPCPM_Typed_Text::cleaner_loses( $s_at_most, 'lines' ) ), array( WPCPM_Sponsor_Application::MAX_NOTE, true, false ) );
ck( 'a question of 14 characters as typed, "Why &lt;b&gt;?" typed out, is sent', $s_length( 'handle_info', 'wpcpm_question', 'Why &lt;b&gt;?' ), array( 'sapp-info', 'info', 1, array() ) );
ck( 'one of exactly 10 characters as typed, "Q &amp; A?", is sent', $s_length( 'handle_info', 'wpcpm_question', 'Q &amp; A?' ), array( 'sapp-info', 'info', 1, array() ) );
ck( 'one of 9 characters as typed, "1 < &#50;", is refused as too short, though the cleaner writes it longer, and comes back to its box', $s_length( 'handle_info', 'wpcpm_question', '1 < &#50;' ), array( 'sapp-question', 'new', 0, array( 'question' => '1 < &#50;' ) ) );
ck( 'one of exactly 2,000 characters as typed is sent', $s_length( 'handle_info', 'wpcpm_question', $s_at_most ), array( 'sapp-info', 'info', 1, array() ) );
ck( 'one of 2,001 characters as typed, each "&lt;" typed out, is refused as too long, the typing kept up to the box\'s room', $s_length( 'handle_info', 'wpcpm_question', str_repeat( '&lt;', 500 ) . '?' ), array( 'sapp-too-long', 'new', 0, array( 'question' => str_repeat( '&lt;', 500 ) ) ) );
ck( 'a Reject reason of exactly 2,000 characters as typed is kept', $s_length( 'handle_reject', 'wpcpm_reason', $s_at_most ), array( 'sapp-rejected', 'rejected', 1, array() ) );
ck( 'and one of 2,001 characters as typed, each "&lt;" typed out, is refused as too long, the typing kept up to the box\'s room', $s_length( 'handle_reject', 'wpcpm_reason', str_repeat( '&lt;', 500 ) . '.' ), array( 'sapp-reason-long', 'new', 0, array( 'reason' => str_repeat( '&lt;', 500 ) ) ) );

echo "\n-- a question the cleaner would take words from is refused, and kept ----\n";

/**
 * The question's box in one application's decisions as a browser shows it to the current user, or
 * null when no question form is drawn: on the Administrator Dashboard's card, or as the Sponsors
 * screen draws an opened application's decisions. The parser reads a CR LF as one LF and drops the
 * one line feed right after a text area's opening tag.
 */
function app_question_box( $id, $return = WPCPM_Return::DASHBOARD ) {
	ob_start();
	if ( WPCPM_Return::DASHBOARD === $return ) {
		WPCPM_Sponsor_Application::render_decision( $id, $return );
	} else {
		$post = get_post( $id );
		WPCPM_Sponsor_Application::render_actions( $post, WPCPM_Sponsor_Application::state_of( $post ), '', false );
	}
	$html = (string) ob_get_clean();
	// Today's box on the Sponsors screen, or the parts' (`WPCPM_UI::field()`, its class first) on the card.
	if ( ! preg_match( '/<textarea (?:class="[^"]*" )?id="wpcpm_question-' . (int) $id . '" name="wpcpm_question"[^>]*>(.*?)<\/textarea>/s', $html, $m ) ) {
		return null;
	}
	return html_entity_decode( (string) preg_replace( '/^\n/', '', str_replace( "\r\n", "\n", $m[1] ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}
reset_world();
as_manager();
$GLOBALS['users'][4]    = new WP_User( 4, 'Manager Four', 'administrator+four@example.test' );
$GLOBALS['kept_typing'] = array();
$k_id     = seed_application();
$k_other  = seed_application( array( 'Company Name' => 'Other Co' ) );
$k_q      = "Kids <12 free, adults >18 pay?\r\nA second line, \"quoted\" & C:\\drafts";
$k_dash   = array( WPCPM_Return::FIELD => WPCPM_Return::DASHBOARD, WPCPM_Return::ANCHOR_FIELD => 'sponsor-applications' );
$k_back   = 'https://example.test/administrator-dashboard/#wpcpm-sponsor-applications';
// The way back names the application, so the card brings its page of the list and opens a decided one's line.
$k_to     = static function ( $id ) { return 'https://example.test/administrator-dashboard/?wpcpm_sapp_id=' . $id . '#wpcpm-sponsor-applications'; };
$k_events = count( get_post_meta( $k_id, WPCPM_Sponsor_Application::META_EVENT ) );
$GLOBALS['mail'] = array();
// Posted as core hands a form over, slashed: the question holds a backslash.
$k_r = decide( 'handle_info', $k_id, $k_dash + array( 'wpcpm_question' => wp_slash( $k_q ) ) );
ck( 'a question the cleaner would cut to "Kids 18 pay?" is refused, back on the Administrator Dashboard, with the sentence for a form that sends, naming the box by its label', array( $k_r['flash']['institutions'] ?? '', $k_r['url'], WPCPM_Sponsor_Application::manager_messages()['sapp-loss'] ?? null ), array( 'sapp-loss', $k_to( $k_id ), array( 'error', 'Nothing was sent, because WordPress would remove part of what you typed in "Ask the applicant something". To keep every word, put a space after each "<" (or write "less than") and after each "%", then send it again.' ) ) );
ck( 'and nothing is done: the application waits as it was, nothing is sent, and its history has no new line', array( get_post_meta( $k_id, WPCPM_Sponsor_Application::META_STATE, true ), $GLOBALS['mail'], count( get_post_meta( $k_id, WPCPM_Sponsor_Application::META_EVENT ) ) - $k_events ), array( 'new', array(), 0 ) );
ck( 'its question box on the card holds the question as it was typed, a line break as the box counts it', app_question_box( $k_id ), str_replace( "\r\n", "\n", $k_q ) );
ck( 'and only once: drawn again, the box is empty', app_question_box( $k_id ), '' );
decide( 'handle_info', $k_id, $k_dash + array( 'wpcpm_question' => wp_slash( "\r\n" . $k_q ) ) );
ck( 'a kept question that starts with a line break comes back with it: the box writes a line feed of its own for the one the parser drops', app_question_box( $k_id ), "\n" . str_replace( "\r\n", "\n", $k_q ) );

decide( 'handle_info', $k_id, $k_dash + array( 'wpcpm_question' => wp_slash( $k_q ) ) );
$GLOBALS['uid'] = 4;
$k_seen_four    = app_question_box( $k_id );
$GLOBALS['uid'] = 3;
$k_seen_other   = app_question_box( $k_other );
ck( 'another manager never sees it on the same application, nor does another application\'s box, while the one who typed it does', array( $k_seen_four, $k_seen_other, app_question_box( $k_id ) ), array( '', '', str_replace( "\r\n", "\n", $k_q ) ) );

$k_here = decide( 'handle_info', $k_id, array( 'wpcpm_question' => 'Use code SAVE20<b></b> on your plans?' ) );
ck( 'pressed on the Sponsors screen, the refusal lands on the opened application, where its form is, and the form there draws the question back', array( flashed( $k_here ), $k_here['url'], app_question_box( $k_id, '' ) ), array( 'sapp-loss', WPCPM_Sponsor_Application::queue_url( $k_id ), 'Use code SAVE20<b></b> on your plans?' ) );

$k_short = decide( 'handle_info', $k_id, $k_dash + array( 'wpcpm_question' => 'Why?' ) );
ck( 'a question under its least is refused as before, and its box now comes back with it', array( $k_short['flash']['institutions'] ?? '', app_question_box( $k_id ) ), array( 'sapp-question', 'Why?' ) );
$k_long = decide( 'handle_info', $k_id, array( 'wpcpm_question' => $q_at . 'xyz' ) );
ck( 'and so does a question over its limit, on the opened application, kept up to the box\'s limit of 2,000', array( flashed( $k_long ), $k_long['url'], app_question_box( $k_id, '' ) ), array( 'sapp-too-long', WPCPM_Sponsor_Application::queue_url( $k_id ), str_replace( "\r\n", "\n", $q_at ) ) );
$k_blank = decide( 'handle_info', $k_id, array( 'wpcpm_question' => '   ' ) );
ck( 'a question left empty keeps nothing: there is nothing to give back, though the press lands on the opened application all the same', array( flashed( $k_blank ), $k_blank['url'], $GLOBALS['kept_typing'][3] ?? array() ), array( 'sapp-question', WPCPM_Sponsor_Application::queue_url( $k_id ), array() ) );

// Refused and kept, then pressed with the fix while the mail cannot be handed off: the application
// still waits, and its box is not filled with the typing the fix replaced.
decide( 'handle_info', $k_id, $k_dash + array( 'wpcpm_question' => wp_slash( $k_q ) ) );
$GLOBALS['mail_fails'] = true;
$k_fixed               = decide( 'handle_info', $k_id, $k_dash + array( 'wpcpm_question' => 'Kids under 12 free, adults over 18 pay?' ) );
$GLOBALS['mail_fails'] = false;
ck( 'a typing a refusal kept goes when the form is posted again, so a press whose mail could not be handed off draws the box empty, not with what the fix replaced', array( $k_fixed['flash']['institutions'] ?? '', get_post_meta( $k_id, WPCPM_Sponsor_Application::META_STATE, true ), app_question_box( $k_id ) ), array( 'sapp-not-sent', 'new', '' ) );

$k_keeps = "We <3 WordPress.\r\nAges 8 < 12 welcome, adults > 18 pay, 100% of them, Q&A: \"blocks\" & themes, &amp; and &copy; typed out, and \xF0\x9F\x98\x80";
$GLOBALS['mail'] = array();
$k_sent  = decide( 'handle_info', $k_id, $k_dash + array( 'wpcpm_question' => $k_keeps ) );
$events  = get_post_meta( $k_id, WPCPM_Sponsor_Application::META_EVENT );
ck( 'a question the cleaner keeps whole is sent as before: mailed as typed, kept in the history as the cleaner left it, and nothing kept for the form', array( $k_sent['flash']['institutions'] ?? '', get_post_meta( $k_id, WPCPM_Sponsor_Application::META_STATE, true ), false !== strpos( mail_said( 0, 'body' ), "\r\n\r\n" . WPCPM_Typed_Text::mail_text( sanitize_textarea_field( $k_keeps ) ) . "\r\n\r\n" ), end( $events )['note'], $GLOBALS['kept_typing'][3] ?? array() ), array( 'sapp-info', 'info', true, sanitize_textarea_field( $k_keeps ), array() ) );

echo "\n-- a rejection's reason, counted, kept and refused as typed ------------\n";

/**
 * The Reject reason's box in one application's decisions as a browser shows it to the current
 * user, or null when no Reject form is drawn: on the Administrator Dashboard's card, or as the
 * Sponsors screen draws an opened application's decisions.
 */
function app_reason_box( $id, $return = WPCPM_Return::DASHBOARD ) {
	ob_start();
	if ( WPCPM_Return::DASHBOARD === $return ) {
		WPCPM_Sponsor_Application::render_decision( $id, $return );
	} else {
		$post = get_post( $id );
		WPCPM_Sponsor_Application::render_actions( $post, WPCPM_Sponsor_Application::state_of( $post ), '', false );
	}
	$html = (string) ob_get_clean();
	// Today's box on the Sponsors screen, or the parts' (`WPCPM_UI::field()`, its class first) on the card.
	if ( ! preg_match( '/<textarea (?:class="[^"]*" )?id="wpcpm_reason-' . (int) $id . '" name="wpcpm_reason"[^>]*>(.*?)<\/textarea>/s', $html, $m ) ) {
		return null;
	}
	return html_entity_decode( (string) preg_replace( '/^\n/', '', str_replace( "\r\n", "\n", $m[1] ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}
reset_world();
as_manager();
$GLOBALS['users'][4]    = new WP_User( 4, 'Manager Four', 'administrator+four@example.test' );
$GLOBALS['kept_typing'] = array();
$j_id     = seed_application();
$j_other  = seed_application( array( 'Company Name' => 'Other Co' ) );
$j_why    = "Kids <12 free, adults >18 pay, they say.\r\nA second line, \"quoted\" & C:\\drafts";
$j_label  = 'Why, for the next Administrator who reads this';
$j_events = count( get_post_meta( $j_id, WPCPM_Sponsor_Application::META_EVENT ) );
$GLOBALS['mail'] = array();
$j_r = decide( 'handle_reject', $j_id, $k_dash + array( 'wpcpm_reason' => wp_slash( $j_why ) ) );
ck( 'a reason the cleaner would cut to "Kids 18 pay, they say." is refused, back on the Administrator Dashboard, with the sentence for a rejection, naming the box by the first words of its label', array( $j_r['flash']['institutions'] ?? '', $j_r['url'], WPCPM_Sponsor_Application::manager_messages()['sapp-reason-loss'] ?? null ), array( 'sapp-reason-loss', $k_to( $j_id ), array( 'error', 'Nothing was rejected, because WordPress would remove part of what you typed in "' . $j_label . '". To keep every word, put a space after each "<" (or write "less than") and after each "%", then reject the application again.' ) ) );
ck( 'and nothing is done: the application waits as it was, the applicant is sent nothing, and its history has no new line', array( get_post_meta( $j_id, WPCPM_Sponsor_Application::META_STATE, true ), $GLOBALS['mail'], count( get_post_meta( $j_id, WPCPM_Sponsor_Application::META_EVENT ) ) - $j_events ), array( 'new', array(), 0 ) );
ck( 'its reason box on the card holds the reason as it was typed, a line break as the box counts it', app_reason_box( $j_id ), str_replace( "\r\n", "\n", $j_why ) );
ck( 'and only once: drawn again, the box is empty', app_reason_box( $j_id ), '' );
decide( 'handle_reject', $j_id, $k_dash + array( 'wpcpm_reason' => wp_slash( "\r\n" . $j_why ) ) );
ck( 'a kept reason that starts with a line break comes back with it: the box writes a line feed of its own for the one the parser drops', app_reason_box( $j_id ), "\n" . str_replace( "\r\n", "\n", $j_why ) );

decide( 'handle_reject', $j_id, $k_dash + array( 'wpcpm_reason' => wp_slash( $j_why ) ) );
$GLOBALS['uid']  = 4;
$j_seen_four     = app_reason_box( $j_id );
$GLOBALS['uid']  = 3;
$j_seen_other    = app_reason_box( $j_other );
ob_start();
WPCPM_Sponsor_Application::render_decision( $j_id, WPCPM_Return::DASHBOARD );
$j_drawn = (string) ob_get_clean();
// The parts' boxes (`WPCPM_UI::field()`), each class first and one line feed after its opening tag, which the
// parser drops (Task 18b: the old forms are gone).
preg_match( '/<textarea [^>]*id="wpcpm_question-' . $j_id . '" name="wpcpm_question"[^>]*>(.*?)<\/textarea>/s', $j_drawn, $j_q );
preg_match( '/<textarea [^>]*id="wpcpm_reason-' . $j_id . '" name="wpcpm_reason"[^>]*>(.*?)<\/textarea>/s', $j_drawn, $j_w );
ck( 'another manager never sees it on the same application, nor does another application\'s box, nor the question box beside it, while the one who typed it does', array( $j_seen_four, $j_seen_other, isset( $j_q[1] ) ? preg_replace( '/^\n/', '', $j_q[1] ) : null, html_entity_decode( (string) preg_replace( '/^\n/', '', $j_w[1] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ), array( '', '', '', str_replace( "\r\n", "\n", $j_why ) ) );

$j_here = decide( 'handle_reject', $j_id, array( 'wpcpm_reason' => 'Use code SAVE20<b></b> was their whole offer.' ) );
ck( 'pressed on the Sponsors screen, the refusal lands on the opened application, where its form is, and the form there draws the reason back', array( flashed( $j_here ), $j_here['url'], app_reason_box( $j_id, '' ) ), array( 'sapp-reason-loss', WPCPM_Sponsor_Application::queue_url( $j_id ), 'Use code SAVE20<b></b> was their whole offer.' ) );

$GLOBALS['mail'] = array();
$j_long = decide( 'handle_reject', $j_id, $k_dash + array( 'wpcpm_reason' => $q_at . 'xyz' ) );
ck( 'a reason over its limit as typed is refused rather than cut, with a sentence naming the box and the limit, and nothing is done', array( $j_long['flash']['institutions'] ?? '', WPCPM_Sponsor_Application::manager_messages()['sapp-reason-long'] ?? null, get_post_meta( $j_id, WPCPM_Sponsor_Application::META_STATE, true ), $GLOBALS['mail'], count( get_post_meta( $j_id, WPCPM_Sponsor_Application::META_EVENT ) ) - $j_events ), array( 'sapp-reason-long', array( 'error', 'Nothing was rejected. The reason is longer than 2000 characters: shorten it and reject the application again.' ), 'new', array(), 0 ) );
ck( 'and its box comes back with it, kept up to the box\'s limit of 2,000', app_reason_box( $j_id ), str_replace( "\r\n", "\n", $q_at ) );

// Refused and kept, then pressed again while the approval is half done, which keeps nothing: the
// box is not filled with the typing the press replaced.
decide( 'handle_reject', $j_id, $k_dash + array( 'wpcpm_reason' => wp_slash( $j_why ) ) );
update_post_meta( $j_id, WPCPM_Sponsor_Application::META_RECORD, 'recSPN00000000099' );
$j_half = decide( 'handle_reject', $j_id, $k_dash + array( 'wpcpm_reason' => 'Their product is not GPL.' ) );
delete_post_meta( $j_id, WPCPM_Sponsor_Application::META_RECORD );
ck( 'a typing a refusal kept goes when the form is posted again, so a press refused for the half-done approval draws the box empty, not with what it replaced', array( $j_half['flash']['institutions'] ?? '', app_reason_box( $j_id ) ), array( 'sapp-half-done', '' ) );

$j_at = app_filled( "Their plans start at fewer than < 10 seats; Q&A: \"terms\" & conditions.\r\n", 2000 );
$GLOBALS['mail'] = array();
$j_kept = decide( 'handle_reject', $j_id, $k_dash + array( 'wpcpm_reason' => $j_at ) );
$events = get_post_meta( $j_id, WPCPM_Sponsor_Application::META_EVENT );
ck( 'a reason of 2,000 characters as typed, longer as the cleaner stores it, rejects the application and is kept whole, never cut', array( mb_strlen( sanitize_textarea_field( $j_at ) ) > 2000, $j_kept['flash']['institutions'] ?? '', get_post_meta( $j_id, WPCPM_Sponsor_Application::META_STATE, true ), end( $events )['note'] === sanitize_textarea_field( $j_at ) ), array( true, 'sapp-rejected', 'rejected', true ) );
ck( 'the history keeps it as the cleaner stored it, which reads back as typed, line by line; the applicant\'s mail carries none of it; nothing is kept for the form', array( WPCPM_Typed_Text::mail_text( end( $events )['note'] ), strpos( mail_said( 0, 'body' ), 'seats' ), $GLOBALS['kept_typing'][3] ?? array() ), array( $j_at, false, array() ) );

$j_keeps = "We <3 WordPress.\r\nAges 8 < 12 welcome, adults > 18 pay, 100% of them, Q&A: \"blocks\" & themes, &amp; and &copy; typed out, and \xF0\x9F\x98\x80";
$j_next  = seed_application( array( 'Company Name' => 'Third Co' ) );
$j_whole = decide( 'handle_reject', $j_next, $k_dash + array( 'wpcpm_reason' => $j_keeps ) );
$events  = get_post_meta( $j_next, WPCPM_Sponsor_Application::META_EVENT );
$j_empty = decide( 'handle_reject', $j_other );
$j_none  = get_post_meta( $j_other, WPCPM_Sponsor_Application::META_EVENT );
ck( 'a reason the cleaner keeps whole rejects as before, kept as the cleaner left it, and an empty one still rejects: the reason is optional', array( $j_whole['flash']['institutions'] ?? '', end( $events )['note'], flashed( $j_empty ), end( $j_none )['note'], $GLOBALS['kept_typing'][3] ?? array() ), array( 'sapp-rejected', sanitize_textarea_field( $j_keeps ), 'sapp-rejected', '', array() ) );

echo "\n-- a rejection and a spam mark ------------------------------------------\n";

reset_world();
as_manager();
$id = seed_application();
$GLOBALS['mail'] = array();
$rejected = decide( 'handle_reject', $id, array( 'wpcpm_reason' => 'Their product is not GPL.' ) );
ck( 'the applicant gets the neutral acknowledgement, through the single exit', array( flashed( $rejected ), count( $GLOBALS['mail'] ), mail_said( 0, 'context' ), mail_said( 0, 'subject' ) ), array( 'sapp-rejected', 1, 'sponsor-declined', '[WordPress Education] About your application to sponsor the WordPress Credits Program' ) );
ck( 'with no reason in it, anywhere', array( strpos( mail_said( 0, 'body' ), 'GPL' ), false !== strpos( mail_said( 0, 'body' ), 'Their product' ) ), array( false, false ) );
ck( 'and it says plainly that the application was read and not accepted, and that a new one later is welcome, as three paragraphs', 0 === strpos( mail_said( 0, 'body' ), implode( "\r\n\r\n", array( 'Thank you for your interest in sponsoring the WordPress Credits Program, and for the time you took to write to us.', 'We have read your company\'s application to sponsor the program, and we cannot accept it at this time. We are sorry not to have better news.', 'You are welcome to apply again later. A new application is read on its own merits, and this decision does not count against it.' ) ) ), true );
// 1.123.24: the program does not guess why a company might apply again (the sponsor feedback of 22
// October 2026).
ck( 'and it guesses no reason a new one might be made', strpos( mail_said( 0, 'body' ), 'for example when' ), false );
$events = get_post_meta( $id, WPCPM_Sponsor_Application::META_EVENT );
ck( 'the state is rejected and the reason stays on this site, for the next manager', array( get_post_meta( $id, WPCPM_Sponsor_Application::META_STATE, true ), end( $events )['event'], end( $events )['note'] ), array( 'rejected', 'rejected', 'Their product is not GPL.' ) );
ck( 'a decided application cannot be rejected again', flashed( decide( 'handle_reject', $id ) ), 'sapp-state' );

reset_world();
as_manager();
$id = seed_application();
$GLOBALS['mail'] = array();
$spam = decide( 'handle_spam', $id );
ck( 'spam sends nothing to anybody and moves the state', array( flashed( $spam ), count( $GLOBALS['mail'] ), get_post_meta( $id, WPCPM_Sponsor_Application::META_STATE, true ) ), array( 'sapp-spam', 0, 'spam' ) );
ck( 'and can be put back in the queue', array( flashed( decide( 'handle_reopen', $id ) ), get_post_meta( $id, WPCPM_Sponsor_Application::META_STATE, true ) ), array( 'sapp-reopened', 'new' ) );
update_post_meta( $id, WPCPM_Sponsor_Application::META_STATE, WPCPM_Sponsor_Application::STATE_APPROVED );
ck( 'an approved application is never reopened: approval made a record and an account', flashed( decide( 'handle_reopen', $id ) ), 'sapp-state' );

echo "\n-- a half-done approval is marked, and three decisions refuse it (S5 fix wave) --\n";

// The review's Finding 2: after an account or a category refusal the application stays open
// with the record stamped, so the row looked like any other and Reject took it - the applicant
// got the neutral decline while a record with Status Approved, an index row and possibly an
// account with a membership stood for them.
reset_world();
as_manager();
$id = seed_application();
$GLOBALS['mail'] = array();
update_post_meta( $id, WPCPM_Sponsor_Application::META_RECORD, 'recSPN00000000009' );
$before = get_post_meta( $id, WPCPM_Sponsor_Application::META_EVENT );

ck( 'the queue facts carry the signal and the flag', array(
	in_array( WPCPM_Sponsor_Application::SIGNAL_HALF_DONE, WPCPM_Sponsor_Application::queue_facts()[0]['signals'], true ),
	WPCPM_Sponsor_Application::queue_facts()[0]['half_done'],
), array( true, true ) );

$refused_reject = decide( 'handle_reject', $id, array( 'wpcpm_reason' => 'Their product is not GPL.' ) );
ck( 'Reject is refused, nothing is sent and nothing moves', array( flashed( $refused_reject ), count( $GLOBALS['mail'] ), get_post_meta( $id, WPCPM_Sponsor_Application::META_STATE, true ), count( get_post_meta( $id, WPCPM_Sponsor_Application::META_EVENT ) ) ), array( 'sapp-half-done', 0, 'new', count( $before ) ) );
ck( 'Reject as spam is refused too, and moves nothing', array( flashed( decide( 'handle_spam', $id ) ), get_post_meta( $id, WPCPM_Sponsor_Application::META_STATE, true ) ), array( 'sapp-half-done', 'new' ) );
update_post_meta( $id, WPCPM_Sponsor_Application::META_STATE, WPCPM_Sponsor_Application::STATE_INFO );
ck( 'and so is Put back in the queue, on the one open state that offers it', array( flashed( decide( 'handle_reopen', $id ) ), get_post_meta( $id, WPCPM_Sponsor_Application::META_STATE, true ) ), array( 'sapp-half-done', 'info' ) );
ck( 'the refusal has a sentence naming the record and the way out', array(
	false !== strpos( WPCPM_Sponsor_Application::manager_messages()['sapp-half-done'][1], 'a sponsor record already exists for it' ),
	false !== strpos( WPCPM_Sponsor_Application::manager_messages()['sapp-half-done'][1], 'Press Approve again to finish' ),
), array( true, true ) );

// Delete for good needs no guard of its own: the two lists cannot describe one application.
ck( 'and a half-done row can never be a purgeable one, so Delete for good needs no guard', array_intersect( WPCPM_Sponsor_Application::open_states(), WPCPM_Sponsor_Application::purgeable_states() ), array() );

// Approve is the one decision that still goes through: pressing it again is the repair.
$GLOBALS['approve_answer'] = array( 'record' => 'recSPN00000000009', 'user_id' => 40, 'offer_id' => 501, 'term_id' => 77 );
ck( 'Approve still goes through, because pressing it again is the repair', flashed( decide( 'handle_approve', $id ) ), 'sapp-approved' );

echo "\n-- deleting for good ----------------------------------------------------\n";

reset_world();
as_manager();
$GLOBALS['deleted_attachments'] = array();
$id   = seed_application( array(), true );
$ids  = WPCPM_Sponsor_Application::logos_of( $id );
ck( 'an open application cannot be deleted by hand', array( flashed( decide( 'handle_purge', $id ) ), null !== get_post( $id ) ), array( 'sapp-state', true ) );
decide( 'handle_reject', $id );
// Scan release 2 (SPA-26): with scripts off the press posts no mark, and the server asks first.
$company = WPCPM_Sponsor_Application::name_of_post( get_post( $id ) );
$asked   = decide( 'handle_purge', $id, array( '_wpnonce' => wp_create_nonce( WPCPM_Sponsor_Application::ACTION_PURGE . '_' . $id ) ) );
ck( 'Delete for good with no mark posted deletes nothing and asks on a page of its own, naming the company', array( null !== get_post( $id ), flashed( $asked ), false !== strpos( $asked['died'], '<p>Delete the application from ' . esc_html( $company ) . ' for good? Every answer on it goes and its logo files go with it; only its reference and the date are kept. This cannot be undone.</p>' ) ), array( true, '', true ) );
ck( 'its one button is Delete for good, and it posts the application and its nonce again with the mark', array(
	false !== strpos( $asked['died'], '>Delete for good</button>' ),
	false !== strpos( $asked['died'], 'name="' . WPCPM_Sponsor_Application::FIELD_APPLICATION . '" value="' . $id . '"' ),
	false !== strpos( $asked['died'], 'name="_wpnonce" value="' . wp_create_nonce( WPCPM_Sponsor_Application::ACTION_PURGE . '_' . $id ) . '"' ),
	false !== strpos( $asked['died'], 'name="wpcpm_confirmed" value="1"' ),
), array( true, true, true, true ) );
$stale = decide( 'handle_purge', $id, array( '_wpnonce' => 'nonce-something-else' ) );
ck( 'a first press whose nonce fails draws no question', array( $stale['died'], null !== get_post( $id ) ), array( 'ays ' . WPCPM_Sponsor_Application::ACTION_PURGE . '_' . $id, true ) );
$purged = decide( 'handle_purge', $id, array( WPCPM_Request::CONFIRMED => '1' ) );
ck( 'a rejected one goes for good, with both logo files', array( flashed( $purged ), get_post( $id ), $GLOBALS['deleted_attachments'] ), array( 'sapp-purged', null, array( $ids['colour'], $ids['white'] ) ) );
$log = WPCPM_Sponsor_Application::application_log();
ck( 'and one log row says what happened: the reference, the state, by hand, and who', array( count( $log ), $log[0]['reference'], $log[0]['state'], $log[0]['days'], $log[0]['actor'], isset( $log[0]['email'] ) ), array( 1, sprintf( 'SAPP-2026-%04d', $id ), 'rejected', 0, 3, false ) );

$GLOBALS['deleted_attachments'] = array();
$id = seed_application( array( 'Company Name' => 'Approved Co' ), true );
update_post_meta( $id, WPCPM_Sponsor_Application::META_STATE, WPCPM_Sponsor_Application::STATE_APPROVED );
$kept = decide( 'handle_purge', $id, array( WPCPM_Request::CONFIRMED => '1' ) );
ck( 'an approved application goes, and its attachments stay: they are the sponsor\'s logo now', array( get_post( $id ), $GLOBALS['deleted_attachments'] ), array( null, array() ) );
// Minor 3 of the S5 review: one sentence said the files went whatever the state was.
ck( 'and the sentence says the files stayed, where the other says they went', array( flashed( $kept ), false !== strpos( WPCPM_Sponsor_Application::manager_messages()['sapp-purged-kept'][1], 'stay in the Media Library as the sponsor\'s logo' ), false !== strpos( WPCPM_Sponsor_Application::manager_messages()['sapp-purged'][1], 'its logo files went with it' ) ), array( 'sapp-purged-kept', true, true ) );

$still_there = get_post( seed_application( array( 'Company Name' => 'Confirm Co' ) ) );
ob_start();
WPCPM_Sponsor_Application::render_actions( $still_there, 'rejected' );
$confirm_gone = (string) ob_get_clean();
ob_start();
WPCPM_Sponsor_Application::render_actions( $still_there, 'approved' );
$confirm_kept = (string) ob_get_clean();
$amp = get_post( seed_application( array( 'Company Name' => 'Smith & Jones Ltd' ) ) );
ob_start();
WPCPM_Sponsor_Application::render_actions( $amp, 'new' );
$amp_html = (string) ob_get_clean();
// The stub esc_attr() encodes twice, so the typed name comes out as one entity and the kses-filtered title as two: only the typed one may appear.
$amp_fixed = 'Smith ' . esc_attr( '&' ) . ' Jones Ltd';
$amp_buggy = 'Smith ' . esc_attr( '&amp;' ) . ' Jones Ltd';
ck( 'a company name with an ampersand is printed from the stored fields as typed, never from the kses-filtered title', array( false !== strpos( $amp_html, $amp_fixed ), $amp_fixed === $amp_buggy || false === strpos( $amp_html, $amp_buggy ), $amp_fixed !== $amp_buggy ), array( true, true, true ) );
ob_start();
WPCPM_Sponsor_Application::render_details( $amp );
$details_html = (string) ob_get_clean();
ck( 'render_details() is the open view without its heading and decisions: the answers table, the logo figures, the base matches', array( false !== strpos( $details_html, '<table class="wpcpm-ui-table' ), false !== strpos( $details_html, 'wpcpm-sapp-logos' ) || false !== strpos( $details_html, 'No logo' ), strpos( $details_html, 'wpcpm-app-action' ), strpos( $details_html, 'Back to the queue' ) ), array( true, true, false, false ) );
ck( 'the Delete for good confirm says the same two things, chosen by the state', array(
	false !== strpos( $confirm_gone, 'its logo files go with it' ),
	strpos( $confirm_gone, 'stay in the Media Library' ),
	false !== strpos( $confirm_kept, 'stay in the Media Library as the sponsor' ),
	strpos( $confirm_kept, 'go with it' ),
), array( true, false, true, false ) );

echo "\n-- approving, through the approval class -------------------------------\n";

reset_world();
as_manager();
$id = seed_application();
$GLOBALS['approve_calls']  = array();
$GLOBALS['approve_answer'] = array( 'record' => 'recSPN00000000009', 'user_id' => 40, 'offer_id' => 0, 'term_id' => 0 );
ck( 'Approve hands the application and the manager to the approval and says so', array( flashed( decide( 'handle_approve', $id ) ), $GLOBALS['approve_calls'] ), array( 'sapp-approved', array( array( $id, 3, false ) ) ) );
$GLOBALS['approve_calls'] = array();
ck( 'with the test box ticked, it hands the approval a test sponsor, and a value the box never posts is no tick (1.123.18)', array( flashed( decide( 'handle_approve', $id, array( 'wpcpm_test' => '1' ) ) ), flashed( decide( 'handle_approve', $id, array( 'wpcpm_test' => 'yes' ) ) ), $GLOBALS['approve_calls'] ), array( 'sapp-approved', 'sapp-approved', array( array( $id, 3, true ), array( $id, 3, false ) ) ) );
$GLOBALS['approve_calls']  = array();
$GLOBALS['approve_answer'] = new WP_Error( 'wpcpm_sapp_account', 'That address belongs to a student.' );
ck( 'and one refused at the account is the account\'s', flashed( decide( 'handle_approve', $id ) ), 'sapp-account' );
$GLOBALS['approve_answer'] = new WP_Error( 'wpcpm_sapp_busy', 'Locked.' );
ck( 'and a lock is a lock', flashed( decide( 'handle_approve', $id ) ), 'sapp-busy' );
// A row the store refused is not the account's failure, and
// the account's sentence ("the sponsor record was created") would say the opposite of what happened.
$GLOBALS['approve_answer'] = new WP_Error( 'wpcpm_sapp_record', 'The sponsor record could not be saved just now. Press Approve again in a moment.' );
ck( 'and a row the store refused is its own outcome, with its own sentence', array( flashed( decide( 'handle_approve', $id ) ), WPCPM_Sponsor_Application::approval_outcome( 'wpcpm_sapp_record' ), isset( WPCPM_Sponsor_Application::manager_messages()['sapp-record'] ) ? WPCPM_Sponsor_Application::manager_messages()['sapp-record'] : null ), array( 'sapp-record', 'sapp-record', array( 'error', 'The sponsor record could not be saved just now. Press Approve again in a moment.' ) ) );

// Minor 2 of the S5 review: the detail was read inside `manager_messages()`, so every caller
// of that map consumed it - `WPCPM_Sponsor_Approval::status_sentence()` builds the map in the
// middle of the very POST that sets the detail, and took it before the manager ever saw it.
$GLOBALS['flash'] = array();
WPCPM_Flash::set( WPCPM_Sponsor_Application::FLASH_DETAIL, array( 'status' => 'sapp-account', 'detail' => 'That address belongs to a student.' ) );
WPCPM_Sponsor_Application::manager_messages();
WPCPM_Sponsor_Application::manager_messages();
$plain = WPCPM_Sponsor_Application::manager_messages()['sapp-account'][1];
ck( 'building the map does not take the carried detail, however often it is built', WPCPM_Sponsor_Application::sentence_for( 'sapp-account', $plain ), 'The sponsor record was created, but the account could not be made. The site said: That address belongs to a student. Press Approve again once that is fixed.' );
ck( 'and printing it takes it once: the next notice gets the plain sentence', WPCPM_Sponsor_Application::sentence_for( 'sapp-account', $plain ), $plain );
WPCPM_Flash::set( WPCPM_Sponsor_Application::FLASH_DETAIL, array( 'status' => 'sapp-account', 'detail' => 'That address belongs to a student.' ) );
ck( 'a detail tagged to another status is never printed behind it', WPCPM_Sponsor_Application::sentence_for( 'sapp-spam', 'Marked as spam.' ), 'Marked as spam.' );
$GLOBALS['flash'] = array();
update_post_meta( $id, WPCPM_Sponsor_Application::META_STATE, WPCPM_Sponsor_Application::STATE_REJECTED );
$GLOBALS['approve_calls'] = array();
ck( 'a decided application is refused before the approval is reached', array( flashed( decide( 'handle_approve', $id ) ), $GLOBALS['approve_calls'] ), array( 'sapp-state', array() ) );

echo "\n-- a decision taken on the Administrator Dashboard comes back there -----\n";

reset_world();
as_manager();
$id   = seed_application();
$back = decide( 'handle_spam', $id, array( WPCPM_Return::FIELD => WPCPM_Return::DASHBOARD ) );
ck( 'the flash goes on the dashboard\'s channel and the redirect leaves the Sponsors screen', array( isset( $back['flash']['institutions'] ) ? $back['flash']['institutions'] : '', isset( $back['flash']['sponsors_admin'] ), strpos( $back['url'], 'page=wpcpm-sponsors' ) ), array( 'sapp-spam', false, false ) );
$b_dash = array( WPCPM_Return::FIELD => WPCPM_Return::DASHBOARD, WPCPM_Return::ANCHOR_FIELD => 'sponsor-applications' );
$b_at   = static function ( array $went ) { return array( $went['flash']['institutions'] ?? '', $went['url'] ); };
ck( 'pressed on the card, a decision, the way back to the queue and a refused press come back to the card and name their application', array(
	$b_at( decide( 'handle_reopen', $id, $b_dash ) ),
	$b_at( decide( 'handle_reject', $id, $b_dash + array( 'wpcpm_reason' => '' ) ) ),
	$b_at( decide( 'handle_reject', $id, $b_dash + array( 'wpcpm_reason' => '' ) ) ),
), array( array( 'sapp-reopened', $k_to( $id ) ), array( 'sapp-rejected', $k_to( $id ) ), array( 'sapp-state', $k_to( $id ) ) ) );
ck( 'one deleted for good is named by nothing: the card opens as it is, with the outcome; nor is an application the site never held', array(
	$b_at( decide( 'handle_purge', $id, $b_dash + array( WPCPM_Request::CONFIRMED => '1' ) ) ),
	$b_at( decide( 'handle_purge', 987654, $b_dash ) ),
), array( array( 'sapp-purged', $k_back ), array( 'sapp-unknown', $k_back ) ) );
// The Sponsors screen is where this is said and done while the dashboard has no page.
WPCPM_Administrators_Dashboard::$url = '';
$id   = seed_application( array( 'Company Name' => 'Screen Co' ) );
$here = decide( 'handle_spam', $id );
ck( 'and one taken on the screen comes back to the screen\'s own address, which opens on the queue', array( flashed( $here ), $here['url'] ), array( 'sapp-spam', 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors' ) );
WPCPM_Administrators_Dashboard::$url = 'https://example.test/administrator-dashboard/';

echo "\n-- the decision forms ---------------------------------------------------\n";

reset_world();
as_manager();
$id   = seed_application();
$post = get_post( $id );
ob_start();
WPCPM_Sponsor_Application::render_actions( $post, 'new' );
$forms = (string) ob_get_clean();
ck( 'an open application offers four decisions, each keyed to itself', array( substr_count( $forms, '<form' ), false !== strpos( $forms, 'nonce-wpcpm_sapp_approve_' . $id ), false !== strpos( $forms, 'nonce-wpcpm_sapp_info_' . $id ), false !== strpos( $forms, 'nonce-wpcpm_sapp_reject_' . $id ), false !== strpos( $forms, 'nonce-wpcpm_sapp_spam_' . $id ) ), array( 4, true, true, true, true ) );
ck( 'every form names the application, is guarded against a second press, and stays on the screen', array( substr_count( $forms, 'name="wpcpm_sapp" value="' . $id . '"' ), substr_count( $forms, 'data-wpcpm-once' ), strpos( $forms, 'wpcpm_return' ) ), array( 4, 4, false ) );
ck( 'the Reject box\'s label names the program\'s Administrators, and the sentence that refuses a reason names the box by the same first words', array( false !== strpos( $forms, '>Why, for the next Administrator who reads this. It is never sent to the applicant.<' ), strpos( $forms, 'next manager' ), false !== strpos( WPCPM_Sponsor_Application::manager_messages()['sapp-reason-loss'][1], '"Why, for the next Administrator who reads this"' ) ), array( true, false, true ) );
ck( 'the question is required and says so in the label\'s voice; the reason is not', array( 1 === preg_match( '/name="wpcpm_question"[^>]*required/', $forms ), false !== strpos( $forms, 'wpcpm-field__required' ), preg_match( '/name="wpcpm_reason"[^>]*required/', $forms ) ), array( true, true, 0 ) );
ck( 'Approve, Reject, Reject as spam carry a confirm naming the company and the address', array( substr_count( $forms, 'data-wpcpm-confirm="' ), false !== strpos( $forms, 'Gadgetry Inc' ), false !== strpos( $forms, 'administrator@example.test' ) ), array( 3, true, true ) );
ob_start();
WPCPM_Sponsor_Application::render_actions( $post, 'new', WPCPM_Return::DASHBOARD );
$dashboard_forms = (string) ob_get_clean();
ck( 'drawn for the dashboard, every form carries the return and the anchor', array( substr_count( $dashboard_forms, 'name="wpcpm_return" value="dashboard"' ), substr_count( $dashboard_forms, 'name="wpcpm_return_to" value="sponsor-applications"' ) ), array( 4, 4 ) );
// The Sponsors screen is where this is said and done while the dashboard has no page.
WPCPM_Administrators_Dashboard::$url = '';
update_post_meta( $id, WPCPM_Sponsor_Application::META_SIGNALS, array( 'in-base' ) );
ob_start();
WPCPM_Sponsor_Application::render_actions( get_post( $id ), 'new' );
$flagged = (string) ob_get_clean();
WPCPM_Administrators_Dashboard::$url = 'https://example.test/administrator-dashboard/';
ck( 'a company already on the site is warned about on Approve, and sent to Manage accounts or Create account on the Sponsors screen\'s Accounts tab instead', array(
	false !== strpos( $flagged, 'already holds a sponsor with this name or website' ),
	false !== strpos( $flagged, esc_attr( "If it is the same company, reject this application and attach the person's account from Manage accounts on the Sponsors screen's Accounts tab, or use Create account on its No account view for an Approved sponsor with no account." ) ),
	strpos( $flagged, 'Sponsors card' ),
), array( true, true, false ) );
ob_start();
WPCPM_Sponsor_Application::render_actions( $post, 'new', '', false );
$headless = (string) ob_get_clean();
ck( 'drawn without its heading, the same four forms and no heading at all; with it, the heading once', array( substr_count( $headless, '<form' ), strpos( $headless, '<h3>' ), substr_count( $forms, '<h3>What happens next</h3>' ) ), array( 4, false, 1 ) );
ob_start();
WPCPM_Sponsor_Application::render_actions( $post, 'rejected' );
$closed_forms = (string) ob_get_clean();
ck( 'a rejected one offers the way back and the deletion, and nothing else', array( substr_count( $closed_forms, '<form' ), false !== strpos( $closed_forms, 'value="wpcpm_sapp_reopen"' ), false !== strpos( $closed_forms, 'value="wpcpm_sapp_purge"' ) ), array( 2, true, true ) );
ob_start();
WPCPM_Sponsor_Application::render_actions( $post, 'approved' );
$done_forms = (string) ob_get_clean();
ck( 'an approved one offers the deletion alone', array( substr_count( $done_forms, '<form' ), false !== strpos( $done_forms, 'value="wpcpm_sapp_purge"' ) ), array( 1, true ) );

// FAGRM-4: every one of these renderers prints the applicant's company, website, contact
// person and email address and mints the decision nonces, and none of them asked the
// capability: the guarantee lived entirely in the call sites, so a new caller inherited no
// protection. The two sibling render_decision() methods in this module both refuse first, and
// so does each of these now: the answers and the decisions are the same secret whichever door
// they are drawn through.
$screen = 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors';
ob_start();
WPCPM_Sponsor_Application::render_decision( $id );
$by_id = (string) ob_get_clean();
ob_start();
WPCPM_Sponsor_Application::render_open( $post, $screen );
$open = (string) ob_get_clean();
ck( 'an open application the Administrator Dashboard\'s card lists is drawn in full for a manager to read, and its decisions are the dashboard\'s: no form here', array( substr_count( $open, '<form' ), false !== strpos( $open, 'Gadgetry Inc' ) ), array( 0, true ) );
$GLOBALS['uid']  = 21;
$GLOBALS['caps'] = false;
ob_start();
WPCPM_Sponsor_Application::render_decision( $id );
$no_decision = (string) ob_get_clean();
ob_start();
WPCPM_Sponsor_Application::render_details( $post );
$no_details = (string) ob_get_clean();
ob_start();
WPCPM_Sponsor_Application::render_actions( $post, 'new' );
$no_actions = (string) ob_get_clean();
ob_start();
WPCPM_Sponsor_Application::render_open( $post, $screen );
$no_open = (string) ob_get_clean();
ck( 'render_decision() draws the same four forms by ID for a manager, and no renderer of the four draws anything for an account that is not one', array( substr_count( $by_id, '<form' ), $no_decision, $no_details, $no_actions, $no_open ), array( 4, '', '', '', '' ) );
as_manager();

echo "\n-- the tier answer, where a manager reads it (1.113.0) -------------------\n";

// A manager's surfaces read the record whatever the switch says: the answers table prints the
// answer's label and never its key, the queue's facts carry both, and the queue row gives it one
// line straight after the contact line. An answer the question does not offer reads as no answer
// everywhere, the way no answer does.
reset_world();
as_manager();
tiers_on();
$tier_rows = array(
	'Backer Co' => seed_application( array( 'Company Name' => 'Backer Co', 'Tier considered' => 'backer' ) ),
	'Unsure Co' => seed_application( array( 'Company Name' => 'Unsure Co', 'Contact Email' => 'administrator+unsure@example.test', 'Tier considered' => 'unsure' ) ),
	'Silent Co' => seed_application( array( 'Company Name' => 'Silent Co', 'Contact Email' => 'administrator+silent@example.test' ) ),
	'Odd Co'    => seed_application( array( 'Company Name' => 'Odd Co', 'Contact Email' => 'administrator+odd@example.test' ) ),
);
// A key the question does not offer, as a row written by hand would hold it.
update_post_meta( $tier_rows['Odd Co'], WPCPM_Sponsor_Application::META_FIELDS, array_merge( (array) get_post_meta( $tier_rows['Odd Co'], WPCPM_Sponsor_Application::META_FIELDS, true ), array( 'Tier considered' => 'gold' ) ) );

$tier_facts = static function () {
	$out = array();
	foreach ( WPCPM_Sponsor_Application::queue_facts() as $fact ) {
		$out[ $fact['company'] ] = array( isset( $fact['tier_requested'] ) ? $fact['tier_requested'] : null, isset( $fact['tier_requested_label'] ) ? $fact['tier_requested_label'] : null );
	}
	return $out;
};
$tier_lines = static function () {
	ob_start();
	WPCPM_Sponsor_Application::render_queue( 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors' );
	$out = array();
	foreach ( array_slice( explode( '<li class="wpcpm-queue-item">', (string) ob_get_clean() ), 1 ) as $item ) {
		$company         = preg_match( '#<span class="wpcpm-inst-name__text">([^<]*)</span>#', $item, $found ) ? $found[1] : '?';
		$out[ $company ] = preg_match( '#<p class="wpcpm-queue-country">[^<]*</p><p class="wpcpm-queue-tier">([^<]*)</p>#', $item, $found ) ? $found[1] : ( false !== strpos( $item, 'wpcpm-queue-tier' ) ? 'drawn somewhere else' : '' );
	}
	return $out;
};
$tier_cells = static function () use ( $tier_rows ) {
	$out = array();
	foreach ( $tier_rows as $company => $id ) {
		ob_start();
		// The answers table as the Sponsors screen's opened application draws it: the dashboard's card draws the
		// parts' table since its old branch left (Task 18b), pinned in the parts' checks below.
		WPCPM_Sponsor_Application::render_open( get_post( $id ), 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors' );
		// The question as the form asks it, "level" since 1.123.24, over the column, which keeps "tier".
		$out[ $company ] = preg_match( '#<th scope="row">Which level are you considering\?<br /><code class="wpcpm-inst-record">Tier considered</code></th><td>(.*?)</td></tr>#', (string) ob_get_clean(), $found ) ? $found[1] : null;
	}
	return $out;
};

$no_answer    = '<span class="wpcpm-inst-muted">no answer</span>';
$expect_facts = array( 'Backer Co' => array( 'backer', 'Backer' ), 'Unsure Co' => array( 'unsure', 'Not sure yet' ), 'Silent Co' => array( '', '' ), 'Odd Co' => array( '', '' ) );
// Not sure yet is an answer and no tier, so the queue row gives it a sentence of its own rather
// than "Considering: Not sure yet"; the answers table keeps the question's own label for it.
$expect_lines = array( 'Backer Co' => 'Considering: Backer', 'Unsure Co' => 'Tier: not sure yet', 'Silent Co' => '', 'Odd Co' => '' );
$expect_cells = array( 'Backer Co' => 'Backer', 'Unsure Co' => 'Not sure yet', 'Silent Co' => $no_answer, 'Odd Co' => $no_answer );
ck( 'the queue\'s facts carry the answer as its key and its label, and two empty strings for none or for one the question does not offer', $tier_facts(), $expect_facts );
ck( 'the queue row says it on one line straight after the contact line, not sure yet as a sentence of its own, and a row with no answer says nothing', $tier_lines(), $expect_lines );
ck( 'the answers table prints the label and never the key, and no answer for none or for one the question does not offer', $tier_cells(), $expect_cells );
tiers_on( 'pending' );
ck( 'and all three read the same once the Partners page is hidden: an application already sent keeps its answer', array( $tier_facts(), $tier_lines(), $tier_cells() ), array( $expect_facts, $expect_lines, $expect_cells ) );
$GLOBALS['settings']['sponsor_tiers_live'] = false;
ck( 'and all three read the same with the switch off: a manager reads the record whatever the switch says', array( $tier_facts(), $tier_lines(), $tier_cells() ), array( $expect_facts, $expect_lines, $expect_cells ) );

echo "\n-- an older application's support answer (1.123.12) ----------------------\n";

// The form stopped asking "How would you like to support WP Credits?" in 1.123.12, and an
// application filed before still holds its answer under `Sponsorship options`. The answers table,
// which the Sponsors screen's opened application and the Administrator Dashboard's card both draw,
// shows that answer where the form asked it, after the contact address and before the tier, labeled
// as an older answer; an application filed since has no row for it at all, never an empty one, and
// neither has an older one whose answer is empty. The queue's row and facts never carried it.
reset_world();
as_manager();
$older_rows = array(
	'Older Co' => seed_application( array( 'Company Name' => 'Older Co' ) ),
	'Newer Co' => seed_application( array( 'Company Name' => 'Newer Co', 'Contact Email' => 'administrator+newer@example.test' ) ),
	'Blank Co' => seed_application( array( 'Company Name' => 'Blank Co', 'Contact Email' => 'administrator+blank@example.test' ) ),
	'Typed Co' => seed_application( array( 'Company Name' => 'Typed Co', 'Contact Email' => 'administrator+typed@example.test' ) ),
);
// What the form stored before 1.123.12, written by hand as that form wrote it.
$older_answers = array(
	'Older Co' => 'Sponsor mentors + tools/services',
	'Blank Co' => '',
	'Typed Co' => 'Other <b>(please specify)</b>',
);
foreach ( $older_answers as $company => $answer ) {
	update_post_meta( $older_rows[ $company ], WPCPM_Sponsor_Application::META_FIELDS, array_merge( (array) get_post_meta( $older_rows[ $company ], WPCPM_Sponsor_Application::META_FIELDS, true ), array( 'Sponsorship options' => $answer ) ) );
}
$older_label = 'How would you like to support WP Credits? (older answer, no longer asked)';
$older_th    = '<th scope="row">' . $older_label . '<br /><code class="wpcpm-inst-record">Sponsorship options</code></th>';
// The answers table as the Sponsors screen's opened application draws it (Task 18b: the card's is the parts').
$older_table = static function ( $id ) {
	ob_start();
	WPCPM_Sponsor_Application::render_open( get_post( $id ), 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors' );
	return (string) ob_get_clean();
};
$older_read = static function () use ( $older_rows, $older_th, $older_table ) {
	$out = array();
	foreach ( $older_rows as $company => $id ) {
		$html            = $older_table( $id );
		$answers         = substr( $html, (int) strpos( $html, 'wpcpm-app-answers' ) );
		$answers         = substr( $answers, 0, (int) strpos( $answers, '</table>' ) );
		$out[ $company ] = array(
			substr_count( $answers, '<tr>' ),
			preg_match( '#' . preg_quote( $older_th, '#' ) . '<td>(.*?)</td></tr>#', $html, $found ) ? $found[1] : null,
			substr_count( $html, 'Sponsorship options' ),
			substr_count( $html, 'How would you like to support WP Credits?' ),
		);
	}
	return $out;
};
// Eight rows for the eight questions, and a ninth for an older application's answer.
$older_expect = array(
	'Older Co' => array( 9, 'Sponsor mentors + tools/services', 1, 1 ),
	'Newer Co' => array( 8, null, 0, 0 ),
	'Blank Co' => array( 8, null, 0, 0 ),
	'Typed Co' => array( 9, 'Other &lt;b&gt;(please specify)&lt;/b&gt;', 1, 1 ),
);
ck( 'an older application shows its support answer as an older answer, escaped; one filed since, or one whose answer is empty, has no row for it', $older_read(), $older_expect );
$older_html = $older_table( $older_rows['Older Co'] );
ck( 'the older answer stands where the form asked it: after the contact address, before the tier question', array(
	strpos( $older_html, '<code class="wpcpm-inst-record">Contact Email</code>' ) < strpos( $older_html, $older_th ),
	strpos( $older_html, $older_th ) < strpos( $older_html, '<code class="wpcpm-inst-record">Tier considered</code>' ),
), array( true, true ) );
tiers_on();
ck( 'and it reads the same with the tiers announced: a manager reads the record whatever the switch says', $older_read(), $older_expect );
$older_facts = array();
foreach ( WPCPM_Sponsor_Application::queue_facts() as $fact ) {
	$older_facts[ $fact['company'] ] = false !== strpos( serialize( $fact ), 'tools/services' ) || false !== strpos( serialize( $fact ), 'please specify' );
}
ob_start();
WPCPM_Sponsor_Application::render_queue( 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors' );
$older_queue = (string) ob_get_clean();
ck( 'the queue\'s facts and its rows never carried the answer, older or not, so they draw the same four rows without it', array( $older_facts, strpos( $older_queue, 'tools/services' ), substr_count( $older_queue, '<li class="wpcpm-queue-item">' ) ), array( array( 'Older Co' => false, 'Newer Co' => false, 'Blank Co' => false, 'Typed Co' => false ), false, 4 ) );

echo "\n-- where an opened application is decided -------------------------------\n";

/**
 * An application written straight into the store, in a state and at a time of its own: the window
 * below needs dozens of them older than the one opened, which the form's own ceilings would refuse.
 *
 * @param string $name  The company.
 * @param string $state Its state.
 * @param int    $at    When it arrived.
 * @return int
 */
function seed_stored( $name, $state, $at ) {
	$id = wp_insert_post( array( 'post_type' => WPCPM_Sponsor_Application::POST_TYPE, 'post_status' => 'private', 'post_title' => $name ) );
	$GLOBALS['posts'][ $id ]->post_date = gmdate( 'Y-m-d H:i:s', (int) $at );
	update_post_meta( $id, WPCPM_Sponsor_Application::META_STATE, $state );
	update_post_meta( $id, WPCPM_Sponsor_Application::META_FIELDS, array( 'Company Name' => $name, 'Contact Email' => 'administrator@example.test' ) );

	return $id;
}

/**
 * The reads of sponsor applications since `$GLOBALS['asked']` was emptied, each as array( 'ids' or 'all', the row limit,
 * 0 or less for none ).
 *
 * @return array[]
 */
function application_reads() {
	$reads = array();
	foreach ( (array) ( $GLOBALS['asked'] ?? array() ) as $a ) {
		if ( isset( $a['post_type'] ) && WPCPM_Sponsor_Application::POST_TYPE === $a['post_type'] ) {
			$reads[] = array( isset( $a['fields'] ) && 'ids' === $a['fields'] ? 'ids' : 'all', isset( $a['numberposts'] ) ? (int) $a['numberposts'] : 0 );
		}
	}
	return $reads;
}

/** One application opened, as the Sponsors screen draws it. */
function opened( $id ) {
	ob_start();
	WPCPM_Sponsor_Application::render_open( get_post( $id ), 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors' );

	return (string) ob_get_clean();
}

/** The decisions a render offers, each by its action, with how many forms post it. */
function decisions_in( $html ) {
	preg_match_all( '#<input type="hidden" name="action" value="(wpcpm_sapp_[a-z]+)" />#', (string) $html, $found );
	$out = array_count_values( $found[1] );
	ksort( $out );

	return $out;
}

reset_world();
as_manager();

$dashboard   = 'https://example.test/administrator-dashboard/';
$heading     = '<h3>Where it is decided</h3>';
$listed      = '<p>Applications are decided on the Administrator Dashboard. This one is listed in its Sponsor applications card, with every decision its state allows.</p>';
$past_window = '<p>The Administrator Dashboard&#039;s card lists the ' . WPCPM_Administrators_Cards::LIMIT . ' oldest open applications, and this one is past them, so it is decided here.</p>';
$four        = array( 'wpcpm_sapp_approve' => 1, 'wpcpm_sapp_info' => 1, 'wpcpm_sapp_reject' => 1, 'wpcpm_sapp_spam' => 1 );
$five        = array( 'wpcpm_sapp_approve' => 1, 'wpcpm_sapp_info' => 1, 'wpcpm_sapp_reject' => 1, 'wpcpm_sapp_reopen' => 1, 'wpcpm_sapp_spam' => 1 );
$kept        = array( 'wpcpm_sapp_purge' => 1, 'wpcpm_sapp_reopen' => 1 );
$subject     = seed_application();
$to_item     = '<p><a href="' . $dashboard . '#wpcpm-sponsor-application-' . $subject . '">Open on the Administrator Dashboard</a></p>';
$older       = strtotime( $GLOBALS['posts'][ $subject ]->post_date . ' UTC' ) - ( 30 * DAY_IN_SECONDS );

// Three decided applications older than it: the window counts the open ones alone, and these are
// the closed states' own cases further down.
$rejected = seed_stored( 'Rejected Co', WPCPM_Sponsor_Application::STATE_REJECTED, $older - 30 );
$spammed  = seed_stored( 'Spam Co', WPCPM_Sponsor_Application::STATE_SPAM, $older - 20 );
$approved = seed_stored( 'Approved Co', WPCPM_Sponsor_Application::STATE_APPROVED, $older - 10 );

$alone = opened( $subject );
ck( 'an open application the card lists draws no decision: under one heading, Where it is decided, the sentence that says the card lists it, and the way to its own item there', array(
	substr_count( $alone, '<form' ),
	substr_count( $alone, $heading ),
	strpos( $alone, 'What happens next' ),
	false !== strpos( $alone, $heading . $listed . $to_item ),
	substr_count( $alone, 'Open on the Administrator Dashboard' ),
), array( 0, 1, false, true, 1 ) );

WPCPM_Administrators_Dashboard::$url = '';
$alone_no_page                       = opened( $subject );
WPCPM_Administrators_Dashboard::$url = $dashboard;
ck( 'while the dashboard\'s page is missing it says where applications are decided, and the page-missing sentence stands in the link\'s place', array(
	false !== strpos( $alone_no_page, $heading . '<p>Applications are decided on the Administrator Dashboard.</p><p class="wpcpm-warning">' . esc_html( WPCPM_Administrators_Dashboard::page_missing() ) . '</p>' ),
	strpos( $alone_no_page, 'This one is listed' ),
	substr_count( $alone_no_page, 'Open on the Administrator Dashboard' ),
	substr_count( $alone_no_page, '<form' ),
), array( true, false, 0, 0 ) );

// The card lists the oldest `WPCPM_Administrators_Cards::LIMIT` open applications, new, held and
// waiting on the applicant alike, so with one fewer older open ones the opened application is the
// last it lists; one more and it is on no card at all, and decided here. The window is the card's
// number and not the queue's `QUEUE_MAX`, which the stand-in keeps apart from it.
$open_states = array( WPCPM_Sponsor_Application::STATE_NEW, WPCPM_Sponsor_Application::STATE_HELD, WPCPM_Sponsor_Application::STATE_INFO );
for ( $i = 1; $i < WPCPM_Administrators_Cards::LIMIT; $i++ ) {
	seed_stored( 'Older ' . $i, $open_states[ $i % 3 ], $older + $i );
}

$last_listed = opened( $subject );
seed_stored( 'Older last', WPCPM_Sponsor_Application::STATE_HELD, $older );
$GLOBALS['asked'] = array();
$first_past       = opened( $subject );
// Scan release 2 (SPA-06): where an opened application stands is read off the card's window, never every open id.
ck( 'an opened application\'s place is read off the card\'s own window of ids, and no read of applications asks for every one', array(
	in_array( array( 'ids', WPCPM_Administrators_Cards::LIMIT ), application_reads(), true ),
	array_values( array_filter( application_reads(), static function ( $read ) { return $read[1] < 1; } ) ),
), array( true, array() ) );

ck( 'with one open application fewer ahead of it than the card lists, decided ones aside, it is the last the card lists: read here, linked there, no form', array(
	substr_count( $last_listed, '<form' ),
	false !== strpos( $last_listed, $heading . $listed . $to_item ),
	strpos( $last_listed, 'so it is decided here' ),
), array( 0, true, false ) );
ck( 'one more older one and it is past the card: Approve, Send this question, Reject and Reject as spam here, under the one heading and the sentence that says why, and no way to a card that does not list it', array(
	decisions_in( $first_past ),
	false !== strpos( $first_past, $heading . $past_window . '<form' ),
	substr_count( $first_past, $heading ),
	strpos( $first_past, 'What happens next' ),
	substr_count( $first_past, 'Open on the Administrator Dashboard' ),
	strpos( $first_past, 'This one is listed' ),
), array( $four, true, 1, false, 0, false ) );
ck( 'the forms are the dashboard card\'s own, each keyed to this application, carrying the once attribute and posting no return, so a press comes back to the queue', array(
	substr_count( $first_past, 'name="_wpnonce" value="nonce-wpcpm_sapp_approve_' . $subject . '"' ) + substr_count( $first_past, 'name="_wpnonce" value="nonce-wpcpm_sapp_info_' . $subject . '"' ) + substr_count( $first_past, 'name="_wpnonce" value="nonce-wpcpm_sapp_reject_' . $subject . '"' ) + substr_count( $first_past, 'name="_wpnonce" value="nonce-wpcpm_sapp_spam_' . $subject . '"' ),
	strpos( $first_past, 'wpcpm_return' ),
	substr_count( $first_past, 'data-wpcpm-once' ),
), array( 4, false, 4 ) );

update_post_meta( $subject, WPCPM_Sponsor_Application::META_STATE, WPCPM_Sponsor_Application::STATE_HELD );
$held_past = opened( $subject );
update_post_meta( $subject, WPCPM_Sponsor_Application::META_STATE, WPCPM_Sponsor_Application::STATE_INFO );
$info_past = opened( $subject );
update_post_meta( $subject, WPCPM_Sponsor_Application::META_STATE, WPCPM_Sponsor_Application::STATE_NEW );
ck( 'a held one and one waiting on the applicant past it are decided here with every decision their state allows: the four, and Put back in the queue', array( decisions_in( $held_past ), decisions_in( $info_past ), substr_count( $held_past . $info_past, $heading . $past_window ) ), array( $five, $five, 2 ) );

WPCPM_Administrators_Dashboard::$url = '';
$past_no_page                        = opened( $subject );
WPCPM_Administrators_Dashboard::$url = $dashboard;
ck( 'while the dashboard\'s page is missing one past the window keeps its four decisions, and says nothing about the page', array(
	decisions_in( $past_no_page ),
	false !== strpos( $past_no_page, $past_window ),
	strpos( $past_no_page, WPCPM_Administrators_Dashboard::page_missing() ),
	substr_count( $past_no_page, 'Open on the Administrator Dashboard' ),
), array( $four, true, false, 0 ) );

// The record-keeping on a decided application stays here: the dashboard lists open applications
// only, so Put back in the queue on a rejected or spam one, and Delete for good on any decided
// one, have no other home. None of it needs the dashboard's page.
$closed_said   = '<p>Putting it back in the queue and deleting it for good are done here: the Administrator Dashboard lists open applications only.</p>';
$approved_said = '<p>It is approved, so nothing is left to decide on it, and the Administrator Dashboard, where applications are decided, does not list it. Deleting it for good is record-keeping rather than a decision, so it is done here.</p>';
$closed_html   = array( 'rejected' => opened( $rejected ), 'spam' => opened( $spammed ), 'approved' => opened( $approved ) );
ck( 'a rejected one and a spam one keep Put back in the queue and Delete for good here, under the one heading and the sentence that says why, and link nowhere', array(
	decisions_in( $closed_html['rejected'] ),
	decisions_in( $closed_html['spam'] ),
	substr_count( $closed_html['rejected'] . $closed_html['spam'], $heading . $closed_said . '<form' ),
	substr_count( $closed_html['rejected'] . $closed_html['spam'], $heading ),
	substr_count( $closed_html['rejected'] . $closed_html['spam'], 'Open on the Administrator Dashboard' ),
	substr_count( $closed_html['rejected'] . $closed_html['spam'], 'What happens next' ),
), array( $kept, $kept, 2, 2, 0, 0 ) );
ck( 'an approved one keeps Delete for good alone, under the one heading and the sentence that says why, and links nowhere', array(
	decisions_in( $closed_html['approved'] ),
	false !== strpos( $closed_html['approved'], $heading . $approved_said . '<form' ),
	substr_count( $closed_html['approved'], $heading ),
	substr_count( $closed_html['approved'], 'Open on the Administrator Dashboard' ),
	strpos( $closed_html['approved'], 'What happens next' ),
), array( array( 'wpcpm_sapp_purge' => 1 ), true, 1, 0, false ) );

WPCPM_Administrators_Dashboard::$url = '';
$closed_no_page                      = opened( $rejected ) . opened( $approved );
WPCPM_Administrators_Dashboard::$url = $dashboard;
ck( 'and while the dashboard\'s page is missing a decided one keeps its record-keeping and says nothing about the page', array( decisions_in( $closed_no_page ), strpos( $closed_no_page, WPCPM_Administrators_Dashboard::page_missing() ) ), array( array( 'wpcpm_sapp_purge' => 2, 'wpcpm_sapp_reopen' => 1 ), false ) );

// A state no decision writes is on no list: it is told only where applications are decided, with
// the way to the card, or the page-missing sentence in the link's place.
$stateless = seed_stored( 'Stateless Co', '', $older - 40 );
$odd       = opened( $stateless );
WPCPM_Administrators_Dashboard::$url = '';
$odd_no_page                         = opened( $stateless );
WPCPM_Administrators_Dashboard::$url = $dashboard;
ck( 'an application in a state no decision writes is pointed at the card, with no claim that the card lists it, and no form', array(
	false !== strpos( $odd, $heading . '<p>Applications are decided on the Administrator Dashboard.</p><p><a href="' . $dashboard . '#wpcpm-sponsor-applications">Open on the Administrator Dashboard</a></p>' ),
	strpos( $odd, 'This one is listed' ),
	substr_count( $odd, '<form' ),
	false !== strpos( $odd_no_page, $heading . '<p>Applications are decided on the Administrator Dashboard.</p><p class="wpcpm-warning">' . esc_html( WPCPM_Administrators_Dashboard::page_missing() ) . '</p>' ),
	substr_count( $odd_no_page, 'Open on the Administrator Dashboard' ),
), array( true, false, 0, true, 0 ) );

echo "\n-- open applications that arrive in the same second ---------------------\n";

// The queue, the dashboard's card and an opened application's place read the open applications in
// one order, so two that share their second must come back the same way every time: by ID. The
// store here hands back the later ID first, as a database may for rows an order does not settle.
reset_world();
as_manager();
$tie_first  = seed_stored( 'Tie First', WPCPM_Sponsor_Application::STATE_NEW, 1788000000 );
$tie_second = seed_stored( 'Tie Second', WPCPM_Sponsor_Application::STATE_NEW, 1788000000 );
$GLOBALS['posts'] = array( $tie_second => $GLOBALS['posts'][ $tie_second ] ) + $GLOBALS['posts'];
ck( 'two open applications that arrive in the same second are read oldest ID first, by the queue and by the dashboard\'s card alike', array(
	array_map( static function ( $post ) { return (int) $post->ID; }, WPCPM_Sponsor_Application::applications( WPCPM_Sponsor_Application::open_states() ) ),
	array_column( WPCPM_Sponsor_Application::queue_facts(), 'id' ),
), array( array( $tie_first, $tie_second ), array( $tie_first, $tie_second ) ) );

echo "\n-- the queue card: read here, decided on the Administrator Dashboard ----\n";

/** The queue card, captured. */
function queue_card() {
	ob_start();
	WPCPM_Sponsor_Application::render_queue( 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors' );

	return (string) ob_get_clean();
}

reset_world();
as_manager();
seed_application( array( 'Company Name' => 'Widgetry Ltd', 'Website' => 'widgetry.example' ) );
$card = queue_card();
WPCPM_Administrators_Dashboard::$url = '';
$card_no_page                        = queue_card();
WPCPM_Administrators_Dashboard::$url = $dashboard;
ck( 'the queue card says what it is for and where its applications are decided', false !== strpos( $card, '<p class="description">Companies that applied through the form on the site, oldest first. Open one to read its answers, its logo files and what the site already holds. Applications are decided on the Administrator Dashboard, and one past the oldest it lists is decided here; approving creates the sponsor record, the account, the category, the logo record and the first offer in one press.</p>' ), true );
ck( 'under the list, before Recently decided, one line opens the card on the Administrator Dashboard; the rows keep their own way to open each here, and nothing on the card is a form', array(
	substr_count( $card, '<p><a href="' . $dashboard . '#wpcpm-sponsor-applications">Open on the Administrator Dashboard</a></p>' ),
	false !== strpos( $card, '</ol><p><a href="' . $dashboard . '#wpcpm-sponsor-applications">Open on the Administrator Dashboard</a></p><section class="wpcpm-sapp-decided">' ),
	substr_count( $card, 'Open this application' ),
	substr_count( $card, '<form' ),
), array( 1, true, 1, 0 ) );
ck( 'while the dashboard\'s page is missing the card prints no link and leaves the sentence to the tab, which says it once above every card', array( substr_count( $card_no_page, 'Open on the Administrator Dashboard' ), strpos( $card_no_page, WPCPM_Administrators_Dashboard::page_missing() ) ), array( 0, false ) );

$rows = stored();
$post = end( $rows );
// The Sponsors screen is where this is said and done while the dashboard has no page.
WPCPM_Administrators_Dashboard::$url = '';
ob_start();
WPCPM_Sponsor_Application::render_details( $post );
$matches = (string) ob_get_clean();
WPCPM_Administrators_Dashboard::$url = 'https://example.test/administrator-dashboard/';
// Once the Sponsors screen has moved, the three texts for a company that is already a sponsor name All sponsors and the
// two buttons of the company's page there.
$signals_were             = get_post_meta( $post->ID, WPCPM_Sponsor_Application::META_SIGNALS, true );
update_post_meta( $post->ID, WPCPM_Sponsor_Application::META_SIGNALS, array( 'in-base' ) );
ob_start();
WPCPM_Sponsor_Application::render_actions( $post, 'new' );
$moved_actions = (string) ob_get_clean();
ob_start();
WPCPM_Sponsor_Application::render_details( $post );
$moved_details            = (string) ob_get_clean();
$moved_texts              = array( WPCPM_Sponsor_Application::manager_messages()['account-conflict'][1], $moved_details, $moved_actions );
update_post_meta( $post->ID, WPCPM_Sponsor_Application::META_SIGNALS, $signals_were );
ck( 'with the Sponsors screen moved, the account that already exists, the matches and Approve\'s question send a manager to All sponsors and to Add this person under Accounts, and none names the screen or the two buttons that were there', array_map( static function ( $text ) { return array( substr_count( $text, 'under All sponsors' ), substr_count( $text, 'Add this person under Accounts' ), substr_count( $text, 'Sponsors screen' ) + substr_count( $text, 'Attach account' ) + substr_count( $text, 'Create account' ) ); }, $moved_texts ), array_fill( 0, 3, array( 1, 1, 0 ) ) );
ck( 'what the site already has sends a manager to Manage accounts or Create account on the Sponsors screen\'s Accounts tab when the company is already there', array(
	false !== strpos( $matches, esc_html( "Approving creates a second record: if this is the same company, reject the application and attach the person's account from Manage accounts on the Sponsors screen's Accounts tab, or use Create account on its No account view for an Approved sponsor with no account." ) ),
	strpos( $matches, 'Sponsors card' ),
), array( true, false ) );

// Each open row also ends with the way to its own item on the Administrator Dashboard's card, as a
// post and a document do: the row is one of the oldest QUEUE_MAX open applications, and that card
// lists the oldest WPCPM_Administrators_Cards::LIMIT in the same states and the same order.
ck( 'an open row ends with the way to its own item on the Administrator Dashboard\'s card, after its Open this application', array(
	false !== strpos( $card, 'Open this application</a> <span class="wpcpm-inst-muted">new</span></p><p><a href="' . $dashboard . '#wpcpm-sponsor-application-' . (int) $post->ID . '">Open on the Administrator Dashboard</a></p></li>' ),
	substr_count( $card, 'Open on the Administrator Dashboard' ),
), array( true, 2 ) );

reset_world();
as_manager();
$card_empty = queue_card();
ck( 'with nothing waiting the card says so, and still ends with the way to its card there, as the card there ends with the way here', array(
	false !== strpos( $card_empty, 'Nothing is waiting. New applications appear here.' ),
	substr_count( $card_empty, '<p><a href="' . $dashboard . '#wpcpm-sponsor-applications">Open on the Administrator Dashboard</a></p>' ),
), array( true, 1 ) );

for ( $i = 0; $i <= WPCPM_Sponsor_Application::QUEUE_MAX; $i++ ) {
	seed_stored( 'Burst ' . $i, WPCPM_Sponsor_Application::STATE_NEW, 1788000000 + $i );
}
$GLOBALS['asked'] = array();
$card_full        = queue_card();
// Scan release 2 (SPA-06): the card reads as the institution queue does: the rows it draws as posts, the count as ids
// that stop at a ceiling.
ck( 'the queue card reads the QUEUE_MAX rows it draws as posts and counts the rest as ids, stopping at COUNT_MAX + 1, and no read asks for every application', array(
	in_array( array( 'all', WPCPM_Sponsor_Application::QUEUE_MAX ), application_reads(), true ),
	in_array( array( 'ids', WPCPM_Sponsor_Application::COUNT_MAX + 1 ), application_reads(), true ),
	array_values( array_filter( application_reads(), static function ( $read ) { return $read[1] < 1; } ) ),
), array( true, true, array() ) );
$GLOBALS['asked'] = array();
$facts            = WPCPM_Sponsor_Application::queue_facts( 5 );
ck( 'and the Administrator Dashboard\'s facts read only the window they are asked for', array( count( $facts ), application_reads() ), array( 5, array( array( 'all', 5 ) ) ) );
ck( 'past its own cap the card says how many it shows of how many, and that the next take their place as these are decided on the Administrator Dashboard', array(
	false !== strpos( $card_full, '<p class="description">Showing the oldest ' . WPCPM_Sponsor_Application::QUEUE_MAX . ' of ' . ( WPCPM_Sponsor_Application::QUEUE_MAX + 1 ) . '. The list stops there so that a burst of applications cannot make this screen too slow to open; as these are decided on the Administrator Dashboard, the next of them take their place.</p>' ),
	strpos( $card_full, 'decide these and the next' ),
	substr_count( $card_full, 'class="wpcpm-queue-item"' ),
), array( true, false, WPCPM_Sponsor_Application::QUEUE_MAX ) );
preg_match_all( '#<p><a href="' . preg_quote( $dashboard, '#' ) . '\#wpcpm-sponsor-application-(\d+)">Open on the Administrator Dashboard</a></p></li>#', $card_full, $linked );
// The card's own limit is read off the real class, since the stand-in above keeps a number of its own.
preg_match( '/\bconst LIMIT = (\d+);/', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-administrators-cards.php' ), $card_limit );
ck( 'past its own cap, every row drawn ends with the way to its own item there: the oldest QUEUE_MAX open applications in the order the Administrator Dashboard\'s card reads them, and that card\'s own limit is the same number, so each is an item it lists', array(
	count( $linked[1] ),
	array_map( 'intval', $linked[1] ) === array_column( WPCPM_Sponsor_Application::queue_facts( WPCPM_Sponsor_Application::QUEUE_MAX ), 'id' ),
	isset( $card_limit[1] ) ? (int) $card_limit[1] : 0,
), array( WPCPM_Sponsor_Application::QUEUE_MAX, true, WPCPM_Sponsor_Application::QUEUE_MAX ) );

/* ---- part 3: the retention run ------------------------------------------ */

/** Forget every ceiling row, so a block that seeds more than five rows from one address may. */
function clear_ceilings() {
	foreach ( array_keys( $GLOBALS['opts'] ) as $name ) {
		if ( 0 === strpos( $name, WPCPM_Ceiling::PREFIX ) ) {
			unset( $GLOBALS['opts'][ $name ] );
		}
	}
}

/** Rewrite one application's history so its last decision was `$days_ago` days ago. */
function decided_days_ago( $id, $event, $days_ago ) {
	$GLOBALS['pmeta'][ $id ][ WPCPM_Sponsor_Application::META_EVENT ] = array(
		array( 'event' => 'submitted', 'at' => time() - ( $days_ago + 1 ) * DAY_IN_SECONDS, 'actor' => 0, 'note' => '' ),
		array( 'event' => $event, 'at' => time() - $days_ago * DAY_IN_SECONDS, 'actor' => 3, 'note' => '' ),
	);
}

echo "\n-- the retention run ----------------------------------------------------\n";

reset_world();
as_manager();
$GLOBALS['settings']['application_spam_days']     = 30;
$GLOBALS['settings']['application_rejected_days'] = 365;
$GLOBALS['settings']['application_approved_days'] = 0;
$GLOBALS['deleted_attachments']                   = array();

$old_spam     = seed_application( array( 'Company Name' => 'Old Spam' ), true );
$old_rejected = seed_application( array( 'Company Name' => 'Old Rejected' ), true );
$new_rejected = seed_application( array( 'Company Name' => 'New Rejected' ), true );
$old_approved = seed_application( array( 'Company Name' => 'Old Approved' ), true );
$open         = seed_application( array( 'Company Name' => 'Still Open' ), true );

update_post_meta( $old_spam, WPCPM_Sponsor_Application::META_STATE, 'spam' );
decided_days_ago( $old_spam, 'marked as spam', 31 );
update_post_meta( $old_rejected, WPCPM_Sponsor_Application::META_STATE, 'rejected' );
decided_days_ago( $old_rejected, 'rejected', 366 );
update_post_meta( $new_rejected, WPCPM_Sponsor_Application::META_STATE, 'rejected' );
decided_days_ago( $new_rejected, 'rejected', 10 );
update_post_meta( $old_approved, WPCPM_Sponsor_Application::META_STATE, 'approved' );
decided_days_ago( $old_approved, 'approved', 900 );
decided_days_ago( $open, 'submitted', 400 );

$spam_logos     = WPCPM_Sponsor_Application::logos_of( $old_spam );
$rejected_logos = WPCPM_Sponsor_Application::logos_of( $old_rejected );
$purged         = WPCPM_Sponsor_Application::purge();

ck( 'two rows were past their retention', $purged, 2 );
ck( 'the old spam and the old rejection are gone, with their four logo files', array( get_post( $old_spam ), get_post( $old_rejected ), $GLOBALS['deleted_attachments'] ), array( null, null, array( $spam_logos['colour'], $spam_logos['white'], $rejected_logos['colour'], $rejected_logos['white'] ) ) );
ck( 'a rejection inside its retention stays', get_post( $new_rejected ) instanceof WP_Post, true );
ck( 'an approved application is kept forever at the default, files and all', array( get_post( $old_approved ) instanceof WP_Post, count( $GLOBALS['attachments'] ) ), array( true, 6 ) );
ck( 'an open row is never retention\'s business, however old', get_post( $open ) instanceof WP_Post, true );
$log = WPCPM_Sponsor_Application::application_log();
ck( 'each deletion wrote one log row naming the rule and the run', array( count( $log ), $log[0]['state'], $log[0]['days'], $log[0]['actor'], $log[1]['state'], $log[1]['days'] ), array( 2, 'spam', 30, 0, 'rejected', 365 ) );

$GLOBALS['settings']['application_approved_days'] = 30;
ck( 'set to a number, approved applications go too, and their files stay: they are the sponsor\'s logo', array( WPCPM_Sponsor_Application::purge(), get_post( $old_approved ), count( $GLOBALS['attachments'] ) ), array( 1, null, 6 ) );

$GLOBALS['settings']['application_spam_days'] = 0;
clear_ceilings();
seed_application( array( 'Company Name' => 'Spam Forever' ), false );
$rows = stored();
update_post_meta( end( $rows )->ID, WPCPM_Sponsor_Application::META_STATE, 'spam' );
decided_days_ago( end( $rows )->ID, 'marked as spam', 1000 );
ck( 'zero means never, for spam too', WPCPM_Sponsor_Application::purge(), 0 );

ck( 'the run is a daily hook of its own, wired in init()', array( WPCPM_Sponsor_Application::CRON_PURGE, false !== strpos( method_body( $src, 'init' ), "add_action( self::CRON_PURGE, array( __CLASS__, 'purge' ) )" ) ), array( 'wpcpm_purge_sponsor_applications', true ) );

// Two hundred and ten old rejections, more than the log keeps; each seed clears the ceilings
// first, because they all come from one address and the form takes five an hour from it.
for ( $i = 0; $i < 210; $i++ ) {
	clear_ceilings();
	$id = seed_application( array( 'Company Name' => 'Bulk ' . $i ), false );
	update_post_meta( $id, WPCPM_Sponsor_Application::META_STATE, 'rejected' );
	decided_days_ago( $id, 'rejected', 400 );
}
ck( 'every one of them goes', WPCPM_Sponsor_Application::purge(), 210 );
ck( 'and the log keeps its last two hundred rows and no more', count( WPCPM_Sponsor_Application::application_log() ), WPCPM_Sponsor_Application::LOG_MAX );

// FANON-3, the other half: nothing used to remove a held row. A flood past the daily degrade
// left one row per submission in the queue for ever, because `purgeable_states()` is the three
// decided ones. A held row is kept as long as a rejected one and then goes the same way.
reset_world();
as_manager();
$GLOBALS['settings']['application_spam_days']     = 0;
$GLOBALS['settings']['application_rejected_days'] = 365;
$GLOBALS['settings']['application_approved_days'] = 0;

clear_ceilings();
$old_held = seed_application( array( 'Company Name' => 'Old Held' ), false );
clear_ceilings();
$new_held = seed_application( array( 'Company Name' => 'New Held' ), false );
clear_ceilings();
$still_new = seed_application( array( 'Company Name' => 'Still New' ), false );

update_post_meta( $old_held, WPCPM_Sponsor_Application::META_STATE, 'held' );
decided_days_ago( $old_held, 'submitted', 366 );
update_post_meta( $new_held, WPCPM_Sponsor_Application::META_STATE, 'held' );
decided_days_ago( $new_held, 'submitted', 10 );
decided_days_ago( $still_new, 'submitted', 900 );

ck( 'a held row past the rejection window goes; one inside it stays', array( WPCPM_Sponsor_Application::purge(), get_post( $old_held ), get_post( $new_held ) instanceof WP_Post ), array( 1, null, true ) );
ck( 'a row still waiting for a first decision is never retention\'s business, however old', get_post( $still_new ) instanceof WP_Post, true );
$held_log = WPCPM_Sponsor_Application::application_log();
$held_row = end( $held_log );
ck( 'and the deletion names the state and the rule that removed it', array( $held_row['state'], $held_row['days'], $held_row['actor'] ), array( 'held', 365, 0 ) );

echo "\n=== The decision meta behind Recently decided (1.98.1) ===\n";
reset_world();
as_manager();
$d1 = seed_application( array( 'Company Name' => 'Decided One' ), true );
$d2 = seed_application( array( 'Company Name' => 'Decided Two' ), true );
$d3 = seed_application( array( 'Company Name' => 'Still Open' ), true );
update_post_meta( $d1, WPCPM_Sponsor_Application::META_STATE, 'rejected' );
WPCPM_Sponsor_Application::add_event( $d1, WPCPM_Sponsor_Application::EVENT_REJECTED, 3 );
update_post_meta( $d2, WPCPM_Sponsor_Application::META_STATE, 'approved' );
WPCPM_Sponsor_Application::add_event( $d2, WPCPM_Sponsor_Application::EVENT_APPROVED, 3 );
// time() has one-second resolution and both decisions above land in the same test tick, so the
// order under test is pinned by hand rather than left to whichever second the run happens to
// land on (the suite has no time() shim to offset instead).
update_post_meta( $d2, WPCPM_Sponsor_Application::META_DECIDED, time() + 10 );
ck( 'a terminal event stamps the decision time; an open row carries none', array( (int) get_post_meta( $d1, WPCPM_Sponsor_Application::META_DECIDED, true ) > 0, (int) get_post_meta( $d2, WPCPM_Sponsor_Application::META_DECIDED, true ) > (int) get_post_meta( $d1, WPCPM_Sponsor_Application::META_DECIDED, true ), get_post_meta( $d3, WPCPM_Sponsor_Application::META_DECIDED, true ) ), array( true, true, '' ) );
ck( 'decided_posts() answers newest decision first, bounded, and never an open row', array_map( static function ( $p ) { return (int) $p->ID; }, WPCPM_Sponsor_Application::decided_posts( 10 ) ), array( $d2, $d1 ) );
ck( 'and the bound holds', count( WPCPM_Sponsor_Application::decided_posts( 1 ) ), 1 );
$tie = (int) get_post_meta( $d2, WPCPM_Sponsor_Application::META_DECIDED, true );
update_post_meta( $d1, WPCPM_Sponsor_Application::META_DECIDED, $tie );
ck( 'two decisions in one second are ordered by ID, newest first', array_map( static function ( $p ) { return (int) $p->ID; }, WPCPM_Sponsor_Application::decided_posts( 10 ) ), array( max( $d1, $d2 ), min( $d1, $d2 ) ) );
// The tiebreak has to be in the query as well as in the sort after it: the sort can only
// arrange the window the query returned, so a tie straddling the bound was settled by whatever
// order MySQL felt like, and the row the card showed could change between two loads of the
// same page with nothing written in between (the clean-up release parked this as P1).
ck( 'and asking for one of the two gets the higher ID, which the sort after the bound could not decide', array_map( static function ( $p ) { return (int) $p->ID; }, WPCPM_Sponsor_Application::decided_posts( 1 ) ), array( max( $d1, $d2 ) ) );
update_post_meta( $d1, WPCPM_Sponsor_Application::META_DECIDED, $tie - 10 );
WPCPM_Sponsor_Application::add_event( $d1, WPCPM_Sponsor_Application::EVENT_REOPENED, 3 );
update_post_meta( $d1, WPCPM_Sponsor_Application::META_STATE, 'new' );
ck( 'a reopened row loses its decision time and leaves the list', array( get_post_meta( $d1, WPCPM_Sponsor_Application::META_DECIDED, true ), array_map( static function ( $p ) { return (int) $p->ID; }, WPCPM_Sponsor_Application::decided_posts( 10 ) ) ), array( '', array( $d2 ) ) );
delete_post_meta( $d2, WPCPM_Sponsor_Application::META_DECIDED );
delete_option( WPCPM_Sponsor_Application::OPT_BACKFILL );
WPCPM_Sponsor_Application::maybe_backfill_decided();
ck( 'the one-time backfill stamps a decided row that predates the meta from its history, and marks itself done', array( (int) get_post_meta( $d2, WPCPM_Sponsor_Application::META_DECIDED, true ) > 0, get_option( WPCPM_Sponsor_Application::OPT_BACKFILL ) ), array( true, 1 ) );

echo "\n-- words keep their backslashes ------------------------------------------\n";

// Post meta and `wp_insert_post()` unslash what they are handed, as core's do, and what the
// form and the browser send is read unslashed (WordPress hands it over slashed, as posted here):
// the title, the answers, the browser in the consent evidence and a manager's question keep a
// backslash only when they are written as slashed copies.
reset_world();
$typed                      = 'Gadgets C:\drafts, two \\\\ in a row, "Quoted" Inc';
$typed_agent                = 'Mozilla/5.0 (C:\drafts, two \\\\ in a row, "test")';
$_SERVER['HTTP_USER_AGENT'] = wp_slash( $typed_agent );
$sent                       = submit( wp_slash( answers( array( 'Company Name' => $typed, "Anything else you'd like to share." => $typed ) ) ) );
$row                        = only_row();
$fields                     = $row ? get_post_meta( $row->ID, WPCPM_Sponsor_Application::META_FIELDS, true ) : array();

ck( 'an application with backslashes in it is sent', $sent['outcome'], 'sent' );
ck( 'its title is the company name exactly as typed', $row ? $row->post_title : null, $typed );
ck( 'and the answers are stored exactly as typed', array( $fields['Company Name'] ?? null, $fields["Anything else you'd like to share."] ?? null ), array( $typed, $typed ) );
ck( 'and so is the browser in the consent evidence', $row ? get_post_meta( $row->ID, WPCPM_Sponsor_Application::META_CONSENT, true )['agent'] : null, $typed_agent );

as_manager();
$typed_question = 'Which plan sits in C:\drafts, two \\\\ in a row, and what does "students" mean?';
decide( 'handle_info', $row->ID, array( 'wpcpm_question' => wp_slash( $typed_question ) ) );
$events = get_post_meta( $row->ID, WPCPM_Sponsor_Application::META_EVENT );
ck( 'a manager\'s question is kept in the history exactly as typed', end( $events )['note'], $typed_question );

ck( 'the application never constructs WPCPM_Airtable: the class does not even exist in this run', class_exists( 'WPCPM_Airtable' ), false );

echo "\n-- the test box beside Approve (1.123.18) -------------------------------\n";
reset_world();
as_manager();
// Beside Approve, the test box (1.123.18): ticked already for a company whose name starts with
// "TEST", the program's own convention for a test application, and clear for any other. It sits in
// the Approve form, before its button, so one press approves a test application into a test sponsor.
$t_box  = static function ( $ticked ) { return '<p class="wpcpm-app-action__test"><label><input type="checkbox" name="wpcpm_test" value="1"' . ( $ticked ? ' checked' : '' ) . ' /> Test sponsor: not listed publicly</label></p><button type="submit" class="button button-primary">Approve</button>'; };
$t_real = get_post( seed_application( array( 'Company Name' => 'Gadgetry Real' ) ) );
$t_test = get_post( seed_application( array( 'Company Name' => 'TEST - Dashboard trial' ) ) );
ob_start();
WPCPM_Sponsor_Application::render_actions( $t_real, 'new' );
$t_real_html = (string) ob_get_clean();
ob_start();
WPCPM_Sponsor_Application::render_actions( $t_test, 'new' );
$t_test_html = (string) ob_get_clean();
ck( 'the Approve form carries the test box before its button, clear for a real company and ticked for one named TEST, and no other form carries it', array( false !== strpos( $t_real_html, $t_box( false ) ), false !== strpos( $t_test_html, $t_box( true ) ), substr_count( $t_real_html, 'name="wpcpm_test"' ) ), array( true, true, 1 ) );
// A real company whose name only begins with the letters, as "TESTAMENT" does, is no test (1.123.23).
$t_word = get_post( seed_application( array( 'Company Name' => 'TESTAMENT Publishing' ) ) );
ob_start();
WPCPM_Sponsor_Application::render_actions( $t_word, 'new' );
$t_word_html = (string) ob_get_clean();
ck( 'and clear for a real company whose name only begins with the letters TEST', false !== strpos( $t_word_html, $t_box( false ) ), true );
// The public feed reads the same name to leave a test application out of its counts (1.123.23).
ck( 'name_of_post() is the company\'s name as the applicant wrote it, the name the box and the public feed read', method_exists( 'WPCPM_Sponsor_Application', 'name_of_post' ) ? array( WPCPM_Sponsor_Application::name_of_post( $t_test ), WPCPM_Sponsor_Application::name_of_post( $t_word ) ) : null, array( 'TEST - Dashboard trial', 'TESTAMENT Publishing' ) );
// The question Approve asks (1.123.20) is a fixed sentence forms.js reads off the form, so it says
// what a ticked box does whichever way the box is drawn, in the words of the box's own description
// on the Sponsors screen.
/** The question one Approve form asks, as the browser reads it. */
$t_confirm = static function ( $html ) { return preg_match( '#<form class="wpcpm-app-action"[^>]*data-wpcpm-confirm="([^"]*)"[^>]*>(?:(?!</form>).)*name="action" value="' . WPCPM_Sponsor_Application::ACTION_APPROVE . '"#s', $html, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : ''; };
$t_said    = 'If Test sponsor is ticked, the sponsor is approved as a test sponsor: it is left out of the Partners page, the logo strip, the handbook listing and the public feed, its offers, posts and events are shown to no student or mentor, and its own accounts still see its Sponsor Dashboard.';
ck( 'Approve\'s question says what a ticked Test sponsor box does, after what Approve creates, for a real company and for one named TEST alike', array(
	substr( $t_confirm( $t_real_html ), -strlen( ' ' . $t_said ) ),
	substr( $t_confirm( $t_test_html ), -strlen( ' ' . $t_said ) ),
	0 === strpos( $t_confirm( $t_real_html ), 'Create a sponsor record with Status Approved and a site account for Gadgetry Real, and email a password-set link to ' ),
), array( ' ' . $t_said, ' ' . $t_said, true ) );

echo "\n-- the decisions on the Administrator Dashboard's parts, behind the switch (UI shared parts, Task 13d) --\n";

// The Administrator Dashboard's suite stands in for this class's decision and details, so the real ones on the
// shared parts are drawn here: `render_decision()` and `render_details()` under `WPCPM_UI::enter( 'administrator' )`
// with the dashboard's return, as the card calls them. The same decision form is drawn on the wp-admin Sponsors
// screen through `render_open()` (surface `wpcpm-sponsors/queue`, off for this whole release): there, and with the
// switch off, it is the markup drawn at 1892a92a, byte for byte. Two applications refused and kept on one card,
// through the real, memoized flash, are drawn in bin/test-sponsor-offers.php: this suite stands in for the flash
// with a journal that hands a value back once and keeps no memo.

/**
 * Keeps a drawing for the layout harness (bin/ui/layout/, the census of 19 Nov 2026), numbered under its name, when it
 * draws a neighbor the drawings kept under that name did not: two elements in a row, each by its tag and classes. The
 * suites draw some cards dozens of times one offer or one word apart, and those add nothing to a count of the gaps
 * between kinds of blocks; WPCPM_LAYOUT_EVERY=1 keeps every drawing that differs at all. Only when the harness's
 * dump.php is loaded.
 *
 * @param string $name    The case's name.
 * @param string $html    What the suite drew.
 * @param string $surface The dashboard and view it is drawn on.
 */
function layout_keep_once( $name, $html, $surface ) {
	if ( ! function_exists( 'wpcpm_layout_keep' ) || '' === trim( (string) $html ) ) {
		return;
	}
	preg_match_all( '#<(/?)([a-z0-9]+)(?:[^>]*?\sclass="([^"]*)")?[^>]*>#', (string) $html, $tags, PREG_SET_ORDER );
	$pairs = array();
	$last  = '';
	foreach ( $tags as $tag ) {
		$one = $tag[1] . $tag[2] . '.' . ( $tag[3] ?? '' );
		$pairs[ $surface . ' ' . $last . ' ' . $one ] = true;
		$last = $one;
	}
	// WPCPM_LAYOUT_EVERY=1 keeps every drawing that differs in anything, for a census of all of them.
	if ( getenv( 'WPCPM_LAYOUT_EVERY' ) ) {
		$pairs = array( md5( $surface . "\n" . (string) $html ) => true );
	}
	$seen = $GLOBALS['layout_pairs'][ $name ] ?? array();
	if ( ! array_diff_key( $pairs, $seen ) ) {
		return;
	}
	$GLOBALS['layout_pairs'][ $name ] = $seen + $pairs;
	$GLOBALS['layout_n'][ $name ]     = ( $GLOBALS['layout_n'][ $name ] ?? 0 ) + 1;
	wpcpm_layout_keep( $name . ', drawing ' . $GLOBALS['layout_n'][ $name ], $html, $surface );
}
/**
 * One application's decisions as a page draws them: on the dashboard with its switch off, on the dashboard with
 * it on, or on the wp-admin Sponsors screen while only the dashboard is on.
 *
 * @param int    $id   The application.
 * @param string $mode off, on or admin.
 * @return string
 */
function u_drawn( $id, $mode ) {
	WPCPM_UI::set_live( array( 'administrator' ) );
	if ( 'on' === $mode ) {
		WPCPM_UI::enter( 'administrator' );
	} elseif ( 'admin' === $mode ) {
		WPCPM_UI::enter( 'wpcpm-sponsors/queue' );
	}
	ob_start();
	WPCPM_Sponsor_Application::render_decision( $id, WPCPM_Return::DASHBOARD );
	$html = (string) ob_get_clean();
	if ( 'on' === $mode ) {
		parts_inventory_add( $html );
		layout_keep_once( 'Administrator Dashboard, Overview: a sponsor application\'s Decide area', $html, 'administrator/overview' );
	}
	if ( 'off' !== $mode ) {
		WPCPM_UI::leave();
	}
	WPCPM_UI::set_live( null );
	return $html;
}
/**
 * The same, for any drawing: `$draw` runs under the mode.
 *
 * @param callable $draw What draws.
 * @param string   $mode off, on or admin.
 * @return string
 */
function u_under( $draw, $mode ) {
	WPCPM_UI::set_live( array( 'administrator' ) );
	if ( 'on' === $mode ) {
		WPCPM_UI::enter( 'administrator' );
	} elseif ( 'admin' === $mode ) {
		WPCPM_UI::enter( 'wpcpm-sponsors/queue' );
	}
	ob_start();
	$draw();
	$html = (string) ob_get_clean();
	if ( 'off' !== $mode ) {
		WPCPM_UI::leave();
	}
	WPCPM_UI::set_live( null );
	return $html;
}
/** A render as a document. */
function u_doc( $html ) {
	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?><div>' . (string) $html . '</div>' );
	libxml_clear_errors();
	return new DOMXPath( $doc );
}
/**
 * Every form a render holds, by the admin-post action it posts, in the order drawn: where it posts, its guard, its
 * hidden fields as `name=value` in the order a browser posts them, its text boxes (name, bounds, whether required,
 * what they hold), its checkboxes (name, value, ticked), its submits' `name=value`, and the question it asks before
 * it posts (on the form, or on its submit).
 *
 * @param string $html Markup.
 * @return array
 */
function u_posted( $html ) {
	$x   = u_doc( $html );
	$out = array();
	foreach ( $x->query( '//form' ) as $form ) {
		$hidden = array();
		$action = '';
		foreach ( $x->query( './/input[@type="hidden"]', $form ) as $input ) {
			$hidden[] = $input->getAttribute( 'name' ) . '=' . $input->getAttribute( 'value' );
			if ( 'action' === $input->getAttribute( 'name' ) ) {
				$action = $input->getAttribute( 'value' );
			}
		}
		$boxes = array();
		foreach ( $x->query( './/textarea', $form ) as $box ) {
			$boxes[] = $box->getAttribute( 'name' ) . ' maxlength=' . $box->getAttribute( 'maxlength' ) . ' minlength=' . $box->getAttribute( 'minlength' ) . ' required=' . ( $box->hasAttribute( 'required' ) ? 'yes' : 'no' ) . ' holds=' . preg_replace( '/^\n/', '', $box->textContent );
		}
		$ticks = array();
		foreach ( $x->query( './/input[@type="checkbox"]', $form ) as $box ) {
			$ticks[] = $box->getAttribute( 'name' ) . '=' . $box->getAttribute( 'value' ) . ( $box->hasAttribute( 'checked' ) ? ' checked' : '' );
		}
		$submits = array();
		$asks    = $form->getAttribute( 'data-wpcpm-confirm' );
		foreach ( $x->query( './/button[not(@type="button")]', $form ) as $button ) {
			if ( '' !== $button->getAttribute( 'name' ) ) {
				$submits[] = $button->getAttribute( 'name' ) . '=' . $button->getAttribute( 'value' );
			}
			if ( '' !== $button->getAttribute( 'data-wpcpm-confirm' ) ) {
				$asks = $button->getAttribute( 'data-wpcpm-confirm' );
			}
		}
		$out[ $action ][] = array(
			'posts'   => $form->getAttribute( 'method' ) . ' ' . $form->getAttribute( 'action' ),
			'guarded' => $form->hasAttribute( 'data-wpcpm-once' ) && 'Working' === $form->getAttribute( 'data-wpcpm-busy' ),
			'hidden'  => $hidden,
			'boxes'   => $boxes,
			'ticks'   => $ticks,
			'submits' => $submits,
			'asks'    => $asks,
		);
	}
	ksort( $out );
	return $out;
}
/** The buttons a node holds, in order, as `kind: words`. */
function u_buttons( DOMXPath $x, $path ) {
	$out = array();
	foreach ( $x->query( $path ) as $button ) {
		$class = ' ' . $button->getAttribute( 'class' ) . ' ';
		$kind  = false !== strpos( $class, ' wpcpm-btn--danger ' ) ? 'danger' : ( false !== strpos( $class, ' wpcpm-btn--secondary ' ) ? 'secondary' : ( false !== strpos( $class, ' wpcpm-btn--quiet ' ) ? 'quiet' : 'primary' ) );
		$out[] = $kind . ': ' . trim( $button->textContent );
	}
	return $out;
}
/** A render with the parts that sit outside a `wpcpm-ui-on` root, and how many parts it holds. */
function u_outside( $html ) {
	$x       = u_doc( $html );
	$outside = array();
	$all     = 0;
	foreach ( $x->query( '//*[@class]' ) as $node ) {
		$part = array_filter( preg_split( '/\s+/', trim( $node->getAttribute( 'class' ) ) ), static function ( $c ) { return 'wpcpm-ui-on' !== $c && 1 === preg_match( '/^wpcpm-(ui-|btn$|btn--|status$|status--)/', $c ); } );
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
			$outside[] = $node->nodeName;
		}
	}
	return array( array_values( array_unique( $outside ) ), $all );
}
/** What a render says that changes per run: a date and time, and the year in a reference. Blanked for a digest. */
function u_steady( $html ) {
	return (string) preg_replace( array( '/\d{4}-\d{2}-\d{2} \d{2}:\d{2}/', '/SAPP-\d{4}-/' ), array( 'YYYY-MM-DD HH:MM', 'SAPP-YYYY-' ), (string) $html );
}

reset_world();
as_manager();
$GLOBALS['kept_typing'] = array();
$GLOBALS['flash']       = array();
$u_new  = seed_application( array( 'Company Name' => 'Parts New Co', 'Contact Email' => 'new@example.org' ) );
$u_held = seed_application( array( 'Company Name' => 'Parts Held Co', 'Contact Email' => 'held@example.org' ) );
$u_info = seed_application( array( 'Company Name' => 'TEST - Parts Info', 'Contact Email' => 'info@example.org' ) );
update_post_meta( $u_held, WPCPM_Sponsor_Application::META_STATE, 'held' );
update_post_meta( $u_info, WPCPM_Sponsor_Application::META_STATE, 'info' );
$u_dash = array( WPCPM_Return::FIELD => WPCPM_Return::DASHBOARD, WPCPM_Return::ANCHOR_FIELD => 'sponsor-applications' );
$u_ids  = array( 'new' => $u_new, 'held' => $u_held, 'info' => $u_info );
$u_on   = array();
foreach ( $u_ids as $u_state => $u_id ) {
	$u_on[ $u_state ] = u_drawn( $u_id, 'on' );
}

/**
 * One refused press and the decisions drawn after it, kept typing and all; the typing is handed back once, so each
 * mode is pressed for anew.
 *
 * @param string $handler The handler.
 * @param int    $id      The application.
 * @param string $field   The box posted.
 * @param string $typed   What was typed.
 * @param string $mode    off, on or admin.
 * @return array The outcome on the dashboard's channel, and the drawing.
 */
function u_after( $handler, $id, $field, $typed, $mode ) {
	$GLOBALS['kept_typing'] = array();
	$went                   = decide( $handler, $id, array( WPCPM_Return::FIELD => WPCPM_Return::DASHBOARD, WPCPM_Return::ANCHOR_FIELD => 'sponsor-applications', $field => wp_slash( $typed ) ) );
	$html                   = u_drawn( $id, $mode );
	$GLOBALS['flash']       = array();
	return array( $went['flash']['institutions'] ?? '', $html );
}
$u_long     = str_repeat( 'q', WPCPM_Sponsor_Application::MAX_NOTE + 1 );
$u_refusals = array(
	'sapp-question'    => array( 'handle_info', 'wpcpm_question', 'Why?' ),
	'sapp-loss'        => array( 'handle_info', 'wpcpm_question', 'Is <b>this</b> your whole offer?' ),
	'sapp-too-long'    => array( 'handle_info', 'wpcpm_question', $u_long ),
	'sapp-reason-loss' => array( 'handle_reject', 'wpcpm_reason', 'Their <b>offer</b> was empty.' ),
	'sapp-reason-long' => array( 'handle_reject', 'wpcpm_reason', $u_long ),
);
$u_kept = array();
foreach ( $u_refusals as $u_key => $u_press ) {
	$u_kept[ $u_key ]['on'] = u_after( $u_press[0], $u_new, $u_press[1], $u_press[2], 'on' );
}

// The digests are of the opened application as it was drawn at 1892a92a, before Task 13d: this same fixture run on
// that commit's code. A date and time and a reference's year are blanked (`u_steady()`); nonces are this suite's
// own, fixed per action.
$u_open = static function ( $id, $mode ) {
	return u_under( static function () use ( $id ) { WPCPM_Sponsor_Application::render_open( get_post( $id ), 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors' ); }, $mode );
};
$u_here = static function ( $id, $mode ) {
	return u_under( static function () use ( $id ) { $post = get_post( $id ); WPCPM_Sponsor_Application::render_actions( $post, WPCPM_Sponsor_Application::state_of( $post ), '', false ); }, $mode );
};
$u_details = static function ( $id, $mode ) {
	$html = u_under( static function () use ( $id ) { WPCPM_Sponsor_Application::render_details( get_post( $id ) ); }, $mode );
	if ( 'on' === $mode ) {
		parts_inventory_add( $html );
	}
	return $html;
};
// The details are drawn by the Administrator Dashboard's card alone, on the parts, since their old branch left
// (Task 18b); the opened application keeps its own drawing of the same three. Approve's question no longer names the
// Sponsors screen, which leaves wp-admin (1.123.143): with those words put back it is the drawing before.
$u_said_before = static function ( $html ) {
	// The word acknowledgement left the Administrators' pages in 1.123.177.
	$old = array( 'They get a short email with no reason in it, and your note' => 'They get a short acknowledgement with no reason in it, and your note', 'The applicant got the same email as any other does, and none' => 'The applicant was acknowledged exactly as any other was, and none' );
	return strtr( $html, $old + array( 'The record can be edited afterward.' => 'The record can be edited on the Sponsors screen afterward.' ) );
};
ck( 'the opened application on the Sponsors screen and its decisions under "Where it is decided" are the ones drawn before Task 13d, and the same while the dashboard is on', array(
	md5( u_steady( $u_said_before( $u_open( $u_new, 'admin' ) ) ) ),
	$u_open( $u_new, 'admin' ) === $u_open( $u_new, 'off' ),
	md5( u_steady( $u_said_before( $u_here( $u_held, 'admin' ) ) ) ),
	$u_here( $u_held, 'admin' ) === $u_here( $u_held, 'off' ),
), array( '5b0580d02e1207d3f59e3ff613e2696a', true, '1abb10f8b9404659c3e4bfdc66017255', true ) );

// Posted fields (check 1): every form posts what the old forms posted, form by form, in each state and after each
// refusal. The old forms left with their branch (Task 18b), so the fields are pinned to what they posted, read at
// 76b5ecff, where this check compared the two: the address and guard, the hidden fields in order with the nonce
// keyed to the application and its referer, the way back to the card, the boxes and bounds, the Test sponsor box, the
// question asked.
$GLOBALS['faithful_nonces'] = true;
$u_on_f = array();
foreach ( $u_ids as $u_state => $u_id ) {
	$u_on_f[ $u_state ] = u_drawn( $u_id, 'on' );
}
$u_form   = static function ( $id, $action, array $boxes = array(), array $ticks = array(), $asks = '' ) {
	return array(
		array(
			'posts'   => 'post https://example.test/wp-admin/admin-post.php',
			'guarded' => true,
			'hidden'  => array( '_wpnonce=nonce-' . $action . '_' . $id, '_wp_http_referer=/wp-admin/admin.php?page=wpcpm-sponsors', 'action=' . $action, 'wpcpm_sapp=' . $id, 'wpcpm_return=dashboard', 'wpcpm_return_to=sponsor-applications' ),
			'boxes'   => $boxes,
			'ticks'   => $ticks,
			'submits' => array(),
			'asks'    => $asks,
		),
	);
};
$u_expect = static function ( $id, $name, $email, $test, $reopen, $question = '', $reason = '' ) use ( $u_form ) {
	$out = array(
		'wpcpm_sapp_approve' => $u_form( $id, 'wpcpm_sapp_approve', array(), array( 'wpcpm_test=1' . ( $test ? ' checked' : '' ) ), 'Create a sponsor record with Status Approved and a site account for ' . $name . ', and email a password-set link to ' . $email . '? The record can be edited afterward. If Test sponsor is ticked, the sponsor is approved as a test sponsor: it is left out of the Partners page, the logo strip, the handbook listing and the public feed, its offers, posts and events are shown to no student or mentor, and its own accounts still see its Sponsor Dashboard.' ),
		'wpcpm_sapp_info'    => $u_form( $id, 'wpcpm_sapp_info', array( 'wpcpm_question maxlength=2000 minlength=10 required=yes holds=' . $question ) ),
		'wpcpm_sapp_reject'  => $u_form( $id, 'wpcpm_sapp_reject', array( 'wpcpm_reason maxlength=2000 minlength= required=no holds=' . $reason ), array(), 'Reject the application from ' . $name . '? They get a short email with no reason in it, and your note stays on this site.' ),
	);
	if ( $reopen ) {
		$out['wpcpm_sapp_reopen'] = $u_form( $id, 'wpcpm_sapp_reopen' );
	}
	$out['wpcpm_sapp_spam'] = $u_form( $id, 'wpcpm_sapp_spam', array(), array(), 'Mark the application from ' . $name . ' as spam? Nothing at all is sent to the address on it, and its logo files go with it when it is deleted.' );
	return $out;
};
ck( 'on, every form posts exactly what the handlers read: the same address and guard, the same hidden fields under the same nonce, the same boxes and bounds, the same Test sponsor box ticked as today, the same question asked, in each state; one Decide area per application (check 1)', array(
	array_map( 'u_posted', $u_on_f ),
	array_map( static function ( $html ) { return substr_count( $html, '<div class="wpcpm-ui-decide' ) - substr_count( $html, '<div class="wpcpm-ui-decide__head"' ); }, $u_on_f ),
	array_map( static function ( $html ) { return array_sum( array_map( 'count', u_posted( $html ) ) ); }, $u_on_f ),
), array(
	array(
		'new'  => $u_expect( $u_ids['new'], 'Parts New Co', 'new@example.org', false, false ),
		'held' => $u_expect( $u_ids['held'], 'Parts Held Co', 'held@example.org', false, true ),
		'info' => $u_expect( $u_ids['info'], 'TEST - Parts Info', 'info@example.org', true, true ),
	),
	array( 'new' => 1, 'held' => 1, 'info' => 1 ),
	array( 'new' => 4, 'held' => 5, 'info' => 5 ),
) );
$u_kept_f = array();
foreach ( $u_refusals as $u_key => $u_press ) {
	$u_kept_f[ $u_key ] = u_posted( u_after( $u_press[0], $u_new, $u_press[1], $u_press[2], 'on' )[1] );
}
$u_full = str_repeat( 'q', WPCPM_Sponsor_Application::MAX_NOTE );
ck( 'and after each refusal, with the kept typing in the same box (check 1)', $u_kept_f, array(
	'sapp-question'    => $u_expect( $u_new, 'Parts New Co', 'new@example.org', false, false, 'Why?' ),
	'sapp-loss'        => $u_expect( $u_new, 'Parts New Co', 'new@example.org', false, false, 'Is <b>this</b> your whole offer?' ),
	'sapp-too-long'    => $u_expect( $u_new, 'Parts New Co', 'new@example.org', false, false, $u_full ),
	'sapp-reason-loss' => $u_expect( $u_new, 'Parts New Co', 'new@example.org', false, false, '', 'Their <b>offer</b> was empty.' ),
	'sapp-reason-long' => $u_expect( $u_new, 'Parts New Co', 'new@example.org', false, false, '', $u_full ),
) );
unset( $GLOBALS['faithful_nonces'] );

// The words (check 5): the Decide area's row and panels.
$u_x = u_doc( $u_on['held'] );
$u_area = 'wpcpm-decide-sapp-' . $u_held;
ck( 'on, one Decide area per application, its id the application\'s, with no heading of its own over one row of buttons, neither "Decide" nor "What happens next"', array(
	$u_x->query( '//div[contains( concat( " ", @class, " " ), " wpcpm-ui-decide " )]' )->length,
	$u_x->evaluate( 'string(//div[contains( concat( " ", @class, " " ), " wpcpm-ui-decide " )]/@id)' ),
	$u_x->query( '//div[contains( concat( " ", @class, " " ), " wpcpm-ui-decide " )]//*[self::h2 or self::h3 or self::h4 or self::h5 or self::h6]' )->length,
	strpos( $u_on['held'], 'What happens next' ),
	$u_x->query( '//h3' )->length,
), array( 1, $u_area, 0, false, 0 ) );
ck( 'its row holds every decision the state allows in today\'s words, in the one order, each naming its company to a screen reader: Approve the one primary, Ask a question and, while the application is held or waiting on the applicant, Put back in the queue secondary, then Reject and Reject as spam red (check 5)', array(
	u_buttons( $u_x, '//div[contains( concat( " ", @class, " " ), " wpcpm-ui-decide " )]/div[@class="wpcpm-ui-actions"]//button' ),
	u_buttons( u_doc( $u_on['new'] ), '//div[contains( concat( " ", @class, " " ), " wpcpm-ui-decide " )]/div[@class="wpcpm-ui-actions"]//button' ),
	$u_x->query( '//div[contains( concat( " ", @class, " " ), " wpcpm-ui-decide " )]/div[@class="wpcpm-ui-actions"]//button[@aria-controls]' )->length,
	$u_x->query( '//*[contains(concat(" ", @class, " "), " screen-reader-text ")]' )->length,
), array(
	// Task 13d fix round 1: decide() prints the row primary, secondary, danger, so Put back in the queue sits before the red ones.
	array( 'primary: Approve Parts Held Co', 'secondary: Ask a question Parts Held Co', 'secondary: Put back in the queue Parts Held Co', 'danger: Reject Parts Held Co', 'danger: Reject as spam Parts Held Co' ),
	array( 'primary: Approve Parts New Co', 'secondary: Ask a question Parts New Co', 'danger: Reject Parts New Co', 'danger: Reject as spam Parts New Co' ),
	3,
	5,
) );
ck( 'Approve opens its own panel, as its Test sponsor box is a field today: the box clear for a real company and ticked for one named TEST, then "Approve the application" with today\'s question, and Cancel', array(
	u_buttons( $u_x, '//div[@id="' . $u_area . '-approve-panel"]//button' ),
	$u_x->query( '//div[@id="' . $u_area . '-approve-panel"]//input[@type="checkbox"][@name="wpcpm_test"][@value="1"][not(@checked)]' )->length,
	u_doc( $u_on['info'] )->query( '//div[@id="wpcpm-decide-sapp-' . $u_info . '-approve-panel"]//input[@type="checkbox"][@name="wpcpm_test"][@checked]' )->length,
	trim( $u_x->evaluate( 'string(//div[@id="' . $u_area . '-approve-panel"]//label)' ) ),
	0 === strpos( $u_x->evaluate( 'string(//div[@id="' . $u_area . '-approve-panel"]//button[@type="submit"]/@data-wpcpm-confirm)' ), 'Create a sponsor record with Status Approved and a site account for Parts Held Co, and email a password-set link to held@example.org?' ),
), array( array( 'primary: Approve the application', 'quiet: Cancel' ), 1, 1, 'Test sponsor: not listed publicly', true ) );
ck( 'the buttons that act at once say over the row who is emailed: nobody', array(
	trim( $u_x->evaluate( 'string(//div[contains( concat( " ", @class, " " ), " wpcpm-ui-decide " )]/p[@class="wpcpm-ui-intro"])' ) ),
	trim( u_doc( $u_on['new'] )->evaluate( 'string(//div[contains( concat( " ", @class, " " ), " wpcpm-ui-decide " )]/p[@class="wpcpm-ui-intro"])' ) ),
), array( 'Reject as spam and Put back in the queue email nobody.', 'Reject as spam emails nobody.' ) );
ck( 'the panels of Approve and Reject say what the press does and who is emailed, before the button', array(
	strpos( $u_x->evaluate( 'string(//div[@id="' . $u_area . '-approve-panel"])' ), 'This creates the company\'s record, its account and a first offer in draft. The contact gets an email with a link to set a password.' ) !== false,
	strpos( $u_x->evaluate( 'string(//div[@id="' . $u_area . '-reject-panel"])' ), 'The applicant gets a short email with no reason in it.' ) !== false,
), array( true, true ) );
ck( 'Ask a question opens its panel: the label "Ask the applicant something", Required, the hint "It is sent as it is written, with your address to reply to.", the box under its name and an id of its own, and "Send this question" (check 5)', array(
	trim( $u_x->evaluate( 'string(//div[@id="' . $u_area . '-info-panel"]//label[@for="wpcpm_question-' . $u_held . '"])' ) ),
	trim( $u_x->evaluate( 'string(//p[@id="wpcpm_question-' . $u_held . '-hint"])' ) ),
	$u_x->evaluate( 'string(//textarea[@id="wpcpm_question-' . $u_held . '"]/@name)' ),
	$u_x->evaluate( 'string(//textarea[@id="wpcpm_question-' . $u_held . '"]/@rows)' ),
	u_buttons( $u_x, '//div[@id="' . $u_area . '-info-panel"]//button' ),
), array( 'Ask the applicant something Required', 'It is sent as it is written, with your address to reply to.', 'wpcpm_question', '3', array( 'secondary: Send this question', 'quiet: Cancel' ) ) );
// Task 18a, point 5: the reason is Optional in words, as the institution application's is: `handle_reject()` takes an
// empty one and today's box is not required.
ck( 'Reject opens its panel: the label "Why, for the next Administrator who reads this", Optional, the hint "It is never sent to the applicant.", and "Reject the application" in red with today\'s question (check 5)', array(
	trim( $u_x->evaluate( 'string(//div[@id="' . $u_area . '-reject-panel"]//label[@for="wpcpm_reason-' . $u_held . '"])' ) ),
	trim( $u_x->evaluate( 'string(//p[@id="wpcpm_reason-' . $u_held . '-hint"])' ) ),
	$u_x->evaluate( 'string(//textarea[@id="wpcpm_reason-' . $u_held . '"]/@required)' ),
	u_buttons( $u_x, '//div[@id="' . $u_area . '-reject-panel"]//button' ),
	$u_x->evaluate( 'string(//div[@id="' . $u_area . '-reject-panel"]//button[@type="submit"]/@data-wpcpm-confirm)' ),
), array( 'Why, for the next Administrator who reads this Optional', 'It is never sent to the applicant.', '', array( 'danger: Reject the application', 'quiet: Cancel' ), 'Reject the application from Parts Held Co? They get a short email with no reason in it, and your note stays on this site.' ) );
ck( 'nothing is open before it is asked for, and none of today\'s form or note classes is printed', array(
	$u_x->query( '//*[@data-wpcpm-open]' )->length,
	strpos( $u_on['held'], 'wpcpm-app-action"' ),
	strpos( $u_on['held'], 'wpcpm-app-action__note' ),
	strpos( $u_on['held'], 'wpcpm-field__required' ),
	strpos( $u_on['held'], 'class="button' ),
), array( 0, false, false, false, false ) );

// Two applications on one card (check 2).
$u_two = $u_on['new'] . $u_on['held'];
$u_tx  = u_doc( $u_two );
$u_all = array();
foreach ( $u_tx->query( '//*[@id]' ) as $u_node ) {
	$u_all[] = $u_node->getAttribute( 'id' );
}
$u_dangling = array();
foreach ( $u_tx->query( '//*[@aria-controls] | //label[@for] | //*[@aria-describedby]' ) as $u_node ) {
	foreach ( preg_split( '/\s+/', trim( $u_node->getAttribute( 'aria-controls' ) . ' ' . $u_node->getAttribute( 'for' ) . ' ' . $u_node->getAttribute( 'aria-describedby' ) ) ) as $u_ref ) {
		if ( '' !== $u_ref && ! in_array( $u_ref, $u_all, true ) ) {
			$u_dangling[] = $u_ref;
		}
	}
}
$u_owned = array();
foreach ( $u_tx->query( '//div[contains( concat( " ", @class, " " ), " wpcpm-ui-decide " )]' ) as $u_decide ) {
	$u_mine = (int) substr( $u_decide->getAttribute( 'id' ), strlen( 'wpcpm-decide-sapp-' ) );
	foreach ( $u_tx->query( './/input[@name="wpcpm_sapp"]', $u_decide ) as $u_input ) {
		$u_owned[] = (int) $u_input->getAttribute( 'value' ) === $u_mine;
	}
	foreach ( $u_tx->query( './/*[@aria-controls]', $u_decide ) as $u_opener ) {
		$u_owned[] = 0 === strpos( $u_opener->getAttribute( 'aria-controls' ), $u_decide->getAttribute( 'id' ) . '-' );
	}
}
ck( 'two applications on one card repeat no id, every aria-controls, for and aria-describedby resolves, each opener opens its own application\'s panel and every form posts its own application\'s ID; no nonce field carries an id (check 2)', array(
	count( $u_all ) === count( array_unique( $u_all ) ),
	$u_dangling,
	count( $u_owned ) > 10 && ! in_array( false, $u_owned, true ),
	$u_tx->query( '//input[@name="_wpnonce"][@id]' )->length,
), array( true, array(), true, 0 ) );

// A refused or kept note (check 3), one application; two on one card through the real flash are in
// bin/test-sponsor-offers.php.
$u_box = static function ( $html, $field, $id ) {
	$x = u_doc( $html );
	return array(
		'open'      => array_map( static function ( $n ) { return $n->getAttribute( 'id' ); }, iterator_to_array( $x->query( '//*[@data-wpcpm-open]' ) ) ),
		'expanded'  => array_map( static function ( $n ) { return $n->getAttribute( 'aria-controls' ); }, iterator_to_array( $x->query( '//button[@aria-expanded="true"]' ) ) ),
		'holds'     => preg_replace( '/^\n/', '', $x->evaluate( 'string(//textarea[@id="' . $field . '-' . $id . '"])' ) ),
		'invalid'   => $x->evaluate( 'string(//textarea[@id="' . $field . '-' . $id . '"]/@aria-invalid)' ),
		'described' => $x->evaluate( 'string(//textarea[@id="' . $field . '-' . $id . '"]/@aria-describedby)' ),
		'said'      => trim( $x->evaluate( 'string(//*[@id="' . WPCPM_Form_Errors::problem_id( $field . '-' . $id ) . '"])' ) ),
		'marked'    => $x->query( '//*[@aria-invalid]' )->length,
	);
};
$u_tied = static function ( $panel, $field, $id, $holds, $status ) {
	return array(
		'open'      => array( 'wpcpm-decide-sapp-' . $id . '-' . $panel . '-panel' ),
		'expanded'  => array( 'wpcpm-decide-sapp-' . $id . '-' . $panel . '-panel' ),
		'holds'     => $holds,
		'invalid'   => 'true',
		'described' => WPCPM_Form_Errors::problem_id( $field . '-' . $id ) . ' ' . $field . '-' . $id . '-hint',
		'said'      => WPCPM_Sponsor_Application::manager_messages()[ $status ][1],
		'marked'    => 1,
	);
};
$u_seen = array();
$u_want = array();
foreach ( $u_refusals as $u_key => $u_press ) {
	$u_panel           = 'wpcpm_question' === $u_press[1] ? 'info' : 'reject';
	$u_seen[ $u_key ]  = $u_box( $u_kept[ $u_key ]['on'][1], $u_press[1], $u_new );
	$u_want[ $u_key ]  = $u_tied( $u_panel, $u_press[1], $u_new, $u_press[2] === $u_long ? str_repeat( 'q', WPCPM_Sponsor_Application::MAX_NOTE ) : $u_press[2], $u_key );
}
ck( 'each refusal of a question or a reason comes back to its own panel, printed open with its opener pressed, the typing kept, the box marked and tied to the refusal\'s sentence after its hint; no other panel opens and no other box is marked (check 3)', $u_seen, $u_want );

// The card's message leads to the refused box.
$u_card = static function ( $status, $id ) {
	WPCPM_Dashboard_Card::forget();
	$said = WPCPM_Sponsor_Application::manager_messages()[ $status ];
	WPCPM_Dashboard_Card::hold( 'wpcpm-sponsor-applications', $said[0], $said[1] );
	return u_under(
		static function () use ( $id ) {
			WPCPM_Dashboard_Card::open( array( 'key' => 'sponsor-applications', 'title' => 'Sponsor applications', 'prefix' => 'wpcpm-', 'id_on' => 'section', 'section_class' => 'wpcpm-administrator__card' ) );
			WPCPM_Sponsor_Application::render_decision( $id, WPCPM_Return::DASHBOARD );
			WPCPM_Dashboard_Card::close();
		},
		'on'
	);
};
$GLOBALS['kept_typing'] = array();
decide( 'handle_reject', $u_new, $u_dash + array( 'wpcpm_reason' => $u_long ) );
$u_led = u_doc( $u_card( 'sapp-reason-long', $u_new ) );
WPCPM_Dashboard_Card::forget();
$GLOBALS['flash'] = array();
ck( 'the card\'s message, the refusal\'s sentence, is one link to the refused box (check 3)', array_map( static function ( $n ) { return $n->getAttribute( 'href' ) . ' ' . $n->textContent; }, iterator_to_array( $u_led->query( '//p[@data-wpcpm-card-message]//a' ) ) ), array( '#wpcpm_reason-' . $u_new . ' ' . WPCPM_Sponsor_Application::manager_messages()['sapp-reason-long'][1] ) );

// A question kept by an earlier refusal beside a reason refused now, on one application: the refusal outranks the
// kept typing for the panel printed open, and only the reason's box is tied to it.
$GLOBALS['kept_typing'] = array();
WPCPM_Typed_Text::keep_box( WPCPM_Typed_Text::box_form( WPCPM_Sponsor_Application::TYPED_QUESTION, $u_new ), 'question', 'Kept, and not refused.', WPCPM_Sponsor_Application::MAX_NOTE );
decide( 'handle_reject', $u_new, $u_dash + array( 'wpcpm_reason' => $u_long ) );
$u_both = u_drawn( $u_new, 'on' );
$GLOBALS['flash'] = array();
ck( 'a question kept earlier beside a reason refused now: only the reason\'s panel is open, its box alone tied to the refusal; the question\'s box keeps its typing, unmarked (a refusal outranks kept typing)', array( $u_box( $u_both, 'wpcpm_reason', $u_new ), $u_box( $u_both, 'wpcpm_question', $u_new )['holds'], $u_box( $u_both, 'wpcpm_question', $u_new )['invalid'] ), array( $u_tied( 'reject', 'wpcpm_reason', $u_new, str_repeat( 'q', WPCPM_Sponsor_Application::MAX_NOTE ), 'sapp-reason-long' ), 'Kept, and not refused.', '' ) );
// And the reverse: a reason kept earlier, a question refused now.
$GLOBALS['kept_typing'] = array();
WPCPM_Typed_Text::keep_box( WPCPM_Typed_Text::box_form( WPCPM_Sponsor_Application::TYPED_REASON, $u_new ), 'reason', 'Kept, and not refused.', WPCPM_Sponsor_Application::MAX_NOTE );
decide( 'handle_info', $u_new, $u_dash + array( 'wpcpm_question' => 'Why?' ) );
$u_rev = u_drawn( $u_new, 'on' );
$GLOBALS['flash'] = array();
ck( 'and the reverse: a reason kept earlier beside a question refused now: a refusal of the question never marks the reason', array( $u_box( $u_rev, 'wpcpm_question', $u_new ), $u_box( $u_rev, 'wpcpm_reason', $u_new )['holds'], $u_box( $u_rev, 'wpcpm_reason', $u_new )['invalid'] ), array( $u_tied( 'info', 'wpcpm_question', $u_new, 'Why?', 'sapp-question' ), 'Kept, and not refused.', '' ) );
// A blank question, refused and keeping nothing, beside a reason kept earlier: no box is marked.
$GLOBALS['kept_typing'] = array();
WPCPM_Typed_Text::keep_box( WPCPM_Typed_Text::box_form( WPCPM_Sponsor_Application::TYPED_REASON, $u_new ), 'reason', 'Kept, and not refused.', WPCPM_Sponsor_Application::MAX_NOTE );
$u_blank_went = decide( 'handle_info', $u_new, $u_dash + array( 'wpcpm_question' => "  \n " ) );
$u_blank      = u_drawn( $u_new, 'on' );
$GLOBALS['flash'] = array();
ck( 'a blank question, refused and keeping nothing, beside a reason kept earlier: no box is marked invalid; the reason\'s panel is open with its typing, untied', array( $u_blank_went['flash']['institutions'] ?? '', $u_box( $u_blank, 'wpcpm_reason', $u_new ), $u_box( $u_blank, 'wpcpm_question', $u_new )['holds'] ), array( 'sapp-question', array(
	'open'      => array( 'wpcpm-decide-sapp-' . $u_new . '-reject-panel' ),
	'expanded'  => array( 'wpcpm-decide-sapp-' . $u_new . '-reject-panel' ),
	'holds'     => 'Kept, and not refused.',
	'invalid'   => '',
	'described' => 'wpcpm_reason-' . $u_new . '-hint',
	'said'      => '',
	'marked'    => 0,
), '' ) );
$u_turn = array( get_post_meta( $u_new, WPCPM_Sponsor_Application::META_STATE, true ), get_post_meta( $u_new, WPCPM_Sponsor_Application::META_RECORD, true ) );
$u_says = static function ( $state, $record = '' ) use ( $u_new ) { update_post_meta( $u_new, WPCPM_Sponsor_Application::META_STATE, $state ); update_post_meta( $u_new, WPCPM_Sponsor_Application::META_RECORD, $record ); return substr_count( u_drawn( $u_new, 'on' ), 'wpcpm-ui-decide--waits' ); };
ck( 'the orange notice stands on an application that waits for the reader: a new one and a held one, and one asked a question only when its approval stopped halfway; on no decided one', array( $u_says( WPCPM_Sponsor_Application::STATE_NEW ), $u_says( WPCPM_Sponsor_Application::STATE_HELD ), $u_says( WPCPM_Sponsor_Application::STATE_INFO ), $u_says( WPCPM_Sponsor_Application::STATE_INFO, 'spoHALFDONE000001' ), $u_says( WPCPM_Sponsor_Application::STATE_REJECTED ), $u_says( WPCPM_Sponsor_Application::STATE_SPAM ), $u_says( WPCPM_Sponsor_Application::STATE_APPROVED ) ), array( 1, 1, 0, 1, 0, 0, 0 ) );
update_post_meta( $u_new, WPCPM_Sponsor_Application::META_STATE, $u_turn[0] );
update_post_meta( $u_new, WPCPM_Sponsor_Application::META_RECORD, $u_turn[1] );

// The details in the fold: the answers as the table part's key and value table, the column names not printed.
$u_det = $u_details( $u_new, 'on' );
$u_dx  = u_doc( $u_det );
ck( 'on, the application\'s answers are a key and value table on the table part, each question a row header, an empty answer "no answer" muted; the stored column names are not printed; the headings over the logo and the matches are in-card headings', array(
	$u_dx->query( '//table[contains(@class, "wpcpm-ui-table--keyvalue")]' )->length,
	trim( $u_dx->evaluate( 'string(//table//tr[1]/th[@scope="row"])' ) ),
	trim( $u_dx->evaluate( 'string(//table//tr[1]/td)' ) ),
	$u_dx->query( '//table//td[contains(@class, "empty")]' )->length > 0,
	strpos( $u_det, 'wpcpm-inst-record' ),
	strpos( $u_det, 'widefat' ),
	array_map( static function ( $n ) { return $n->nodeName . ' ' . trim( $n->textContent ); }, iterator_to_array( $u_dx->query( '//*[contains(@class, "wpcpm-ui-h")]' ) ) ),
	$u_dx->query( '//h3' )->length,
), array( 1, 'Name of your company', 'Parts New Co', true, false, false, array( 'h5 Logo', 'h5 What the site already has' ), 0 ) );

// The parts sit inside the switch (check 6).
list( $u_out, $u_count ) = u_outside( '<div class="wpcpm-dashboard wpcpm-ui-on">' . $u_on['held'] . $u_det . '</div>' );
list( $u_bare )          = u_outside( $u_on['held'] );
ck( 'every part the decisions and the details draw sits inside the switch\'s root, and none is drawn but inside one; the parts\' script is asked for (check 6)', array( $u_count > 0, $u_out, count( $u_bare ) > 0, in_array( 'wpcpm-parts', $GLOBALS['enqueued'] ?? array(), true ) ), array( true, array(), true, true ) );

echo "\n-- a checkbox part, the row in one order, and the logos and matches on the parts (UI shared parts, Task 13d fix round 1) --\n";

/**
 * Core's image tag for an attachment, at its contract: the class it is given, or core's own by the size.
 *
 * @param int          $id   The attachment.
 * @param string       $size The size.
 * @param bool         $icon Unused.
 * @param array|string $attr The attributes; `class` alone is read.
 * @return string
 */
function wp_get_attachment_image( $id, $size = 'thumbnail', $icon = false, $attr = '' ) {
	$class = is_array( $attr ) && isset( $attr['class'] ) ? (string) $attr['class'] : 'attachment-' . $size . ' size-' . $size;
	return '<img src="' . esc_attr( (string) wp_get_attachment_url( (int) $id ) ) . '" class="' . esc_attr( $class ) . '" alt="" decoding="async" />';
}

reset_world();
as_manager();
$GLOBALS['kept_typing'] = array();
$GLOBALS['flash']       = array();
$f_logo = seed_application( array( 'Company Name' => 'Widgetry Ltd', 'Contact Email' => 'logo@example.org' ), true );
$f_rej  = seed_application( array( 'Company Name' => 'Parts Rejected Co', 'Contact Email' => 'rejected@example.org' ) );
$f_held = seed_application( array( 'Company Name' => 'Parts Held Two', 'Contact Email' => 'held2@example.org' ) );
update_post_meta( $f_rej, WPCPM_Sponsor_Application::META_STATE, 'rejected' );
update_post_meta( $f_held, WPCPM_Sponsor_Application::META_STATE, 'held' );
$f_logos = WPCPM_Sponsor_Application::logos_of( $f_logo );
$f_screen = 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors';
$f_open   = static function ( $id, $mode ) use ( $f_screen ) {
	return u_under( static function () use ( $id, $f_screen ) { WPCPM_Sponsor_Application::render_open( get_post( $id ), $f_screen ); }, $mode );
};
$f_details = static function ( $id, $mode ) {
	$html = u_under( static function () use ( $id ) { WPCPM_Sponsor_Application::render_details( get_post( $id ) ); }, $mode );
	if ( 'on' === $mode ) {
		parts_inventory_add( $html );
	}
	return $html;
};

// Ruling 7: the wp-admin forms drawn through render_open() itself, for an application they are drawn for there (a
// rejected one: Put back in the queue and Delete for good, under "Where it is decided"), and an application with its
// logos and a match on the site. The digests are of the code at 1892a92a, before Task 13d, the second taken again when
// the match's advice came to name All sponsors alone; dates and a reference's
// year blanked (`u_steady()`), the image tags are this suite's own.
$f_rej_admin  = $f_open( $f_rej, 'admin' );
$f_logo_admin = $f_open( $f_logo, 'admin' );
ck( 'on the Sponsors screen, with only the Administrator Dashboard on, render_open() draws a rejected application\'s forms and an application\'s logos and matches byte for byte as before Task 13d, and as it does off', array(
	substr_count( $f_rej_admin, '<form class="wpcpm-app-action"' ),
	md5( u_steady( $f_rej_admin ) ),
	$f_rej_admin === $f_open( $f_rej, 'off' ),
	md5( u_steady( $f_logo_admin ) ),
	$f_logo_admin === $f_open( $f_logo, 'off' ),
	strpos( $f_rej_admin . $f_logo_admin, 'wpcpm-ui-' ),
), array( 2, '56387174cd27286e51be19f03c3f657d', true, '9b2382a872294cf77596cf08f16667ea', true, false ) );

// Ruling 4: the logos part.
$f_on = $f_details( $f_logo, 'on' );
ck( 'on, the logos are the logos part: a row of figures, each image framed through its class, the white logo\'s figure marked, each caption the part\'s; none of today\'s logo classes', array(
	false !== strpos( $f_on, '<div class="wpcpm-ui-logos"><figure class="wpcpm-ui-logo">' . wp_get_attachment_image( $f_logos['colour'], 'medium', false, array( 'class' => 'wpcpm-ui-logo__img' ) ) . '<figcaption class="wpcpm-ui-logo__caption">In color</figcaption></figure><figure class="wpcpm-ui-logo wpcpm-ui-logo--white">' . wp_get_attachment_image( $f_logos['white'], 'medium', false, array( 'class' => 'wpcpm-ui-logo__img' ) ) . '<figcaption class="wpcpm-ui-logo__caption">In white, for a dark background</figcaption></figure></div>' ),
	$f_logos['colour'] > 0 && $f_logos['white'] > 0,
	strpos( $f_on, 'wpcpm-sapp-logo' ),
), array( true, true, false ) );

// Ruling 5: the matches on the parts.
// Its rows carry no tag, so the list asks for the facts under the name (Task 18c).
ck( 'on, "What the site already has": its advice is the parts\' intro, each match a list row with its name and its status as a fact, and no record key', array(
	false !== strpos( $f_on, WPCPM_UI::heading( 'What the site already has', 'h5' ) . WPCPM_UI::intro( 'These sponsors match on the name or on the website. Approving creates a second record. If one of them is this company, reject the application, then open the company under All sponsors and use Add this person under Accounts.' ) . WPCPM_UI::list_open( array( 'facts' => 'under' ) ) . WPCPM_UI::row( array( 'name' => 'Widgetry Ltd', 'facts' => array( 'Approved' ) ) ) . WPCPM_UI::list_close() ),
	strpos( $f_on, 'recSPN' ),
	strpos( $f_on, 'wpcpm-inst-' ),
	strpos( $f_on, 'wpcpm-app-matches' ),
), array( true, false, false, false ) );
// Task 18f, point 10c: with no match, and with no logo, the sentence that says so is the parts' muted empty line, the
// two alike; the Sponsors screen's open view keeps today's paragraph.
ck( 'on, with no match, the sentence that says so is the parts\' muted empty line', false !== strpos( $f_details( $f_rej, 'on' ), WPCPM_UI::heading( 'What the site already has', 'h5' ) . WPCPM_UI::list_empty( 'No sponsor on the site carries this name or this website. Approving creates one.' ) ), true );
ck( 'on, with no logo, the sentence that says so is the parts\' muted empty line too', false !== strpos( $f_details( $f_rej, 'on' ), WPCPM_UI::heading( 'Logo', 'h5' ) . WPCPM_UI::list_empty( 'No logo file was sent. The company can upload one on the Sponsor Dashboard after approval.' ) ), true );

// Ruling 2: the Test sponsor box through choices().
$GLOBALS['faithful_nonces'] = true;
$f_test   = seed_application( array( 'Company Name' => 'TEST - Parts Box', 'Contact Email' => 'box@example.org' ) );
$f_box_on = array( 'clear' => u_drawn( $f_held, 'on' ), 'ticked' => u_drawn( $f_test, 'on' ) );
unset( $GLOBALS['faithful_nonces'] );
$f_part = static function ( $id, $ticked ) {
	return WPCPM_UI::choices( array( 'id' => 'wpcpm_test-' . $id, 'name' => 'wpcpm_test', 'type' => 'checkbox', 'options' => array( '1' => 'Test sponsor: not listed publicly' ), 'checked' => $ticked ? '1' : '' ) );
};
// The old form left with its branch (Task 18b): the box posts what the old box posted, read at 76b5ecff, ticked and not.
ck( 'on, the Test sponsor box is one checkbox through the choice part in Approve\'s panel, in today\'s words, name and value, ticked exactly when today\'s is; the posted fields are today\'s, ticked and not; today\'s class is not printed on the parts', array(
	false !== strpos( $f_box_on['clear'], '<div class="wpcpm-ui-panel" id="wpcpm-decide-sapp-' . $f_held . '-approve-panel" data-wpcpm-panel>' ) && false !== strpos( $f_box_on['clear'], $f_part( $f_held, false ) ),
	false !== strpos( $f_box_on['ticked'], $f_part( $f_test, true ) ),
	array_map( static function ( $html ) { return u_posted( $html )['wpcpm_sapp_approve'][0]['ticks'] ?? null; }, $f_box_on ),
	strpos( implode( '', $f_box_on ), 'wpcpm-app-action__test' ),
), array( true, true, array( 'clear' => array( 'wpcpm_test=1' ), 'ticked' => array( 'wpcpm_test=1 checked' ) ), false ) );

// Ruling 3: the row in one order.
ck( 'on, a held application\'s row is in the one order: Approve, Ask a question, Put back in the queue, then Reject and Reject as spam', u_buttons( u_doc( $f_box_on['clear'] ), '//div[contains( concat( " ", @class, " " ), " wpcpm-ui-decide " )]/div[@class="wpcpm-ui-actions"]//button' ), array( 'primary: Approve Parts Held Two', 'secondary: Ask a question Parts Held Two', 'secondary: Put back in the queue Parts Held Two', 'danger: Reject Parts Held Two', 'danger: Reject as spam Parts Held Two' ) );

// The inventory (UI shared parts, Task 17b; bin/stubs/parts-inventory.php): every old class this suite's drawings on
// the Administrator Dashboard's parts print inside the switch's root is one the inventory names, and no other.
ck( 'the inventory: the old classes printed inside the parts are exactly the ones named in bin/stubs/parts-inventory.php', parts_inventory_found(), parts_inventory_pinned( 'sponsor-application' ) );

echo "\n-- one address is acknowledged three times a day ------------------------\n";

// Last in the suite, so the row it stores takes no post ID from the drawings above, which are pinned by hash.
reset_world();
for ( $i = 0; $i < WPCPM_Form_Guard::MAIL_PER_RECIPIENT; $i++ ) {
	WPCPM_Ceiling::claim( WPCPM_Form_Guard::recipient_key( 'often@example.org' ), WPCPM_Form_Guard::MAIL_PER_RECIPIENT, DAY_IN_SECONDS );
}
$GLOBALS['mail'] = array();
$fourth          = submit( answers( array( 'Contact Email' => 'often@example.org' ) ) );
ck( 'the fourth acknowledgement to one address in a day is not sent, and the row is marked as for the form\'s spent day', array( count( stored() ), get_post_meta( only_row()->ID, WPCPM_Sponsor_Application::META_STATE, true ), in_array( 'mail-ceiling', (array) get_post_meta( only_row()->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ), true ), $fourth['outcome'], in_array( 'often@example.org', array_column( $GLOBALS['mail'], 'to' ), true ), WPCPM_Ceiling::count( WPCPM_Sponsor_Application::MAIL_KEY, DAY_IN_SECONDS ) ), array( 1, 'new', true, 'sent-quiet', false, 0 ) );

echo "\n-- the duplicate check past a flood (Scan release 2) ---------------------\n";

// Last but one in the suite, for the same reason: the flood takes post IDs the drawings above are pinned by.
// Scan release 2 (FORM-21): the duplicate check asks the database for the address, one row at most, and compares the
// name on the oldest QUEUE_MAX open applications, the ones the queue card shows; a flood cannot make a sender wait.
reset_world();
for ( $i = 0; $i < WPCPM_Sponsor_Application::QUEUE_MAX + 5; $i++ ) {
	seed_stored( 'Flood ' . $i, WPCPM_Sponsor_Application::STATE_NEW, 1700000000 + $i );
}
submit( answers() );
$GLOBALS['asked'] = array();
submit( answers( array( 'Company Name' => 'A Different Name' ) ) );
$flood_reads = application_reads();
ck( 'past a flood, a second application from an address is still flagged, the address asked of the database for one row and the names read on the queue\'s window alone', array(
	get_post_meta( stored()[ count( stored() ) - 1 ]->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ),
	in_array( array( 'ids', 1 ), $flood_reads, true ),
	array_values( array_filter( $flood_reads, static function ( $read ) { return $read[1] < 1 || $read[1] > WPCPM_Sponsor_Application::QUEUE_MAX; } ) ),
), array( array( 'duplicate' ), true, array() ) );

echo "\n-- an acknowledgement the mail server refuses ----------------------------\n";

// A hand-off the mail server refuses is said too: the applicant is not promised an email that never left.
reset_world();
$GLOBALS['mail_fails'] = true;
$token   = dwell_token( 60 );
$refused = submit( answers(), array( 'token' => $token ) );
$again   = submit( answers(), array( 'token' => $token ) );
$GLOBALS['mail_fails'] = false;
ck( 'an acknowledgement the mail server refuses leaves the application stored and new, marked mail-failed and not as past the limit, and the applicant is told plainly', array( count( stored() ), get_post_meta( only_row()->ID, WPCPM_Sponsor_Application::META_STATE, true ), get_post_meta( only_row()->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ), $refused['outcome'] ), array( 1, 'new', array( 'mail-failed' ), 'sent-quiet' ) );
ck( 'a second press of the same form is told the same', $again['outcome'], 'sent-quiet' );
ck( 'the queue has a sentence for it', WPCPM_Sponsor_Application::signal_labels()['mail-failed'] ?? '', 'The email could not be handed off when it arrived, so no message was sent to the applicant.' );

echo "\n-- a held application whose acknowledgement did not go -------------------\n";

// A held row marked mail-failed or mail-ceiling was not acknowledged, so its paragraph about holding does not
// say it was; every other held row keeps its paragraph word for word (r29, F3). Neither mail signal held the
// row, either: the form writes them after it chose the state, so the queue's count of the checks that held it
// leaves them out, and the opened application still lists them (r29, F4).
reset_world();
as_manager();
$held_paragraph   = '<p>Holding spares the Administrators a message and nothing more. The applicant got the same email as any other does, and none of these checks refused anything: each one holds a row for a person to look at, which is what this is.</p>';
$unsent_paragraph = '<p>Holding spares the Administrators a message and nothing more. None of these checks refused anything: each one holds a row for a person to look at, which is what this is.</p>';
$held_rows        = array();
foreach ( array(
	'Links Failed Example'  => array( 'links', 'mail-failed' ),
	'Links Ceiling Example' => array( 'links', 'mail-ceiling' ),
	'Failed Only Example'   => array( 'mail-failed' ),
	'Ceiling Only Example'  => array( 'mail-ceiling' ),
	'Links Only Example'    => array( 'links' ),
	'Nothing Example'       => array(),
) as $company => $held_signals ) {
	$id = seed_stored( $company, WPCPM_Sponsor_Application::STATE_HELD, 1700000000 + count( $held_rows ) );
	update_post_meta( $id, WPCPM_Sponsor_Application::META_FIELDS, array( 'Company Name' => $company, 'Contact Email' => strtolower( strtok( $company, ' ' ) ) . '.' . count( $held_rows ) . '@example.org' ) );
	update_post_meta( $id, WPCPM_Sponsor_Application::META_SIGNALS, $held_signals );
	$held_rows[ $company ] = $id;
}
$paragraph_of = static function ( $company ) use ( $held_rows, $held_paragraph, $unsent_paragraph ) {
	$html = opened( $held_rows[ $company ] );
	return array( false !== strpos( $html, $held_paragraph ), false !== strpos( $html, $unsent_paragraph ), false !== strpos( $html, 'The applicant got the same email as any other does' ) );
};
ck( 'F3: a held application marked mail-failed never says the applicant was acknowledged', array( $paragraph_of( 'Links Failed Example' ), $paragraph_of( 'Failed Only Example' ) ), array( array( false, true, false ), array( false, true, false ) ) );
ck( 'F3: a held application marked mail-ceiling never says the applicant was acknowledged', array( $paragraph_of( 'Links Ceiling Example' ), $paragraph_of( 'Ceiling Only Example' ) ), array( array( false, true, false ), array( false, true, false ) ) );
ck( 'F3: a held application with no mail signal keeps its paragraph word for word', array( $paragraph_of( 'Links Only Example' ), $paragraph_of( 'Nothing Example' ) ), array( array( true, false, true ), array( true, false, true ) ) );
ck( 'F4: the mail signal stays in the opened application\'s list of signals', false !== strpos( opened( $held_rows['Links Failed Example'] ), '<li>The email could not be handed off when it arrived, so no message was sent to the applicant.</li>' ), true );
ob_start();
WPCPM_Sponsor_Application::render_queue( 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors' );
$held_lines = array();
foreach ( array_slice( explode( '<li class="wpcpm-queue-item">', (string) ob_get_clean() ), 1 ) as $item ) {
	if ( preg_match( '#<span class="wpcpm-inst-name__text">([^<]*)</span>#', $item, $found ) ) {
		$held_lines[ $found[1] ] = preg_match( '#>held</span> ([^<]*)</p>#', $item, $line ) ? $line[1] : '';
	}
}
ck( 'F4: links with mail-failed says one check held it', $held_lines['Links Failed Example'] ?? null, '1 check held it; open the application to read it.' );
ck( 'F4: links with mail-ceiling says one check held it', $held_lines['Links Ceiling Example'] ?? null, '1 check held it; open the application to read it.' );
ck( 'F4: a held row with only mail-failed, or only mail-ceiling, gets the sentence for no check recorded', array( $held_lines['Failed Only Example'] ?? null, $held_lines['Ceiling Only Example'] ?? null ), array( 'Held with no check recorded against it. Open it and decide it on what is on it.', 'Held with no check recorded against it. Open it and decide it on what is on it.' ) );

echo "\n-- a rejection nobody could be told of ------------------------------------\n";

reset_world();
as_manager();
$unsent_id             = seed_application();
$GLOBALS['mail_fails'] = true;
$unsent                = decide( 'handle_reject', $unsent_id, array( 'wpcpm_reason' => 'Their product is not GPL.' ) );
$GLOBALS['mail_fails'] = false;
ck( 'a rejection whose email the mail host refused rejects all the same, and says that nobody was told', array( flashed( $unsent ), get_post_meta( $unsent_id, WPCPM_Sponsor_Application::META_STATE, true ), WPCPM_Sponsor_Application::manager_messages()['sapp-reject-quiet'] ?? null ), array( 'sapp-reject-quiet', 'rejected', array( 'warning', 'The application is rejected. No email could be sent: the application has no usable address, or the mail host refused the message.' ) ) );

echo "\n-- the card's lists: the decided ones and what the checks noticed (1.123.143) --\n";

reset_world();
as_manager();
$li_new  = seed_stored( 'Example New', WPCPM_Sponsor_Application::STATE_NEW, 1788000300 );
$li_held = seed_stored( 'Example Held', WPCPM_Sponsor_Application::STATE_HELD, 1788000100 );
$li_bare = seed_stored( 'Example Bare', WPCPM_Sponsor_Application::STATE_HELD, 1788000200 );
$li_spam = seed_stored( 'Example Spam', WPCPM_Sponsor_Application::STATE_SPAM, 1788000050 );
$li_done = seed_stored( 'Example Approved', WPCPM_Sponsor_Application::STATE_APPROVED, 1788000060 );
update_post_meta( $li_held, WPCPM_Sponsor_Application::META_SIGNALS, array( 'links', 'site-ceiling', 'mail-failed', 'in-base', 'duplicate', 'a-new-check' ) );
update_post_meta( $li_spam, WPCPM_Sponsor_Application::META_SIGNALS, array( 'honeypot', 'duplicate' ) );
update_post_meta( $li_done, WPCPM_Sponsor_Application::META_RECORD, 'spoEXAMPLEhost001' );
update_post_meta( $li_done, WPCPM_Sponsor_Application::META_SIGNALS, array( 'in-base' ) );
decided_days_ago( $li_done, 'approved', 3 );
// What stands on the card: the sentences, and nothing else beside them.
$li_checks = static function ( $id ) {
	ob_start();
	WPCPM_Sponsor_Application::render_checks( get_post( $id ) );
	return (string) ob_get_clean();
};
$li_says   = static function ( array $lines ) { return '<p class="wpcpm-ui-intro">' . implode( ' ', array_map( 'esc_html', $lines ) ) . '</p>'; };
$li_labels = WPCPM_Sponsor_Application::signal_labels();
ck( 'the IDs of some states, oldest first', array( WPCPM_Sponsor_Application::application_ids( WPCPM_Sponsor_Application::open_states() ), WPCPM_Sponsor_Application::application_ids( WPCPM_Sponsor_Application::decided_states() ) ), array( array( $li_held, $li_bare, $li_new ), array( $li_spam, $li_done ) ) );
ck( 'a held one says that nothing was refused, then everything noticed, as plain sentences with no heading and no table, and one with no words by its name', $li_checks( $li_held ), $li_says( array(
	'Held for a person to look at. Nothing was refused.',
	$li_labels['links'],
	$li_labels['site-ceiling'],
	$li_labels['mail-failed'],
	$li_labels['in-base'],
	$li_labels['duplicate'],
	'A check this screen has no words for yet recorded "a-new-check".',
) ) );
ck( 'one held with no reason on record says that, and what to go by', $li_checks( $li_bare ), $li_says( array( 'Held for a person to look at, and no check says why. Decide on what the application says.' ) ) );
update_post_meta( $li_bare, WPCPM_Sponsor_Application::META_SIGNALS, array( 'mail-failed', 'files-skipped' ) );
ck( 'what became of the acknowledgement and of the logo files is no reason to hold one: it is still said that no check says why', $li_checks( $li_bare ), $li_says( array( 'Held for a person to look at, and no check says why. Decide on what the application says.', $li_labels['mail-failed'], $li_labels['files-skipped'] ) ) );
ck( 'one nothing was noticed on says nothing', $li_checks( $li_new ), '' );
$GLOBALS['holds_address'] = new WP_User( 77, 'Example Holder', 'administrator@example.test' );
ck( 'one whose address already has an account says, before a press, that Approve is refused and what to do', $li_checks( $li_new ), $li_says( array( 'This email address already belongs to an account on this site, so Approve is refused. Ask the company for another address. If the company is a sponsor here already, reject this application.' ) ) );
unset( $GLOBALS['holds_address'] );
update_post_meta( $li_bare, WPCPM_Sponsor_Application::META_SIGNALS, array( 'in-base' ) );
ck( 'a company the site may already hold is no reason to hold an application either', $li_checks( $li_bare ), $li_says( array( 'Held for a person to look at, and no check says why. Decide on what the application says.', $li_labels['in-base'] ) ) );
ck( 'a decided one leaves out what only matters before a decision', $li_checks( $li_done ), '' );
ck( 'one the form filed as spam by itself keeps the reason', $li_checks( $li_spam ), $li_says( array( $li_labels['honeypot'] ) ) );
$li_facts = WPCPM_Sponsor_Application::facts( get_post( $li_done ) );
ck( 'a decided one says when it was decided and which company it made, and raises none of the marks of one that waits', array( $li_facts['state'], $li_facts['decided'] > time() - 3 * DAY_IN_SECONDS - 60 && $li_facts['decided'] < time() - 3 * DAY_IN_SECONDS + 60, $li_facts['record'], $li_facts['in_base'], $li_facts['half_done'], $li_facts['account'] ), array( 'approved', true, 'spoEXAMPLEhost001', false, false, false ) );
$li_open = WPCPM_Sponsor_Application::facts( get_post( $li_held ) );
ck( 'one that waits has no such day and no company, and keeps its marks', array( $li_open['decided'], $li_open['record'], $li_open['held'], $li_open['in_base'], $li_open['duplicate'] ), array( 0, '', true, true, true ) );
ck( 'the facts of the queue are the same ones', WPCPM_Sponsor_Application::queue_facts()[0], $li_open );
$GLOBALS['caps'] = false;
ck( 'somebody who does not manage the program is shown no check', $li_checks( $li_held ), '' );
$GLOBALS['caps'] = true;

printf( "\n%s (%d checks)\n", $fail ? "$fail FAILED" : 'ALL PASS', $checks );
exit( $fail ? 1 : 0 );
