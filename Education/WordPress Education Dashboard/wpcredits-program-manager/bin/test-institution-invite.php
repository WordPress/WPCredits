<?php
/**
 * A member inviting a colleague, without a program manager in the loop.
 *
 * What each block pins, and why it is worth pinning:
 *
 * - **The token is stored as a hash and never in the clear.** The secret exists in the mail
 *   and nowhere else, so a database read, a backup or an export cannot accept an invitation.
 *   The suite reads the token out of the mail body, the only place it is, and then asserts
 *   it appears nowhere in the post or its meta.
 * - **The link in the mail only asks.** Following it draws a page and changes nothing: no
 *   account, no membership, no settled row, no audit entry. The acceptance is the POST that
 *   page's button makes, carrying a nonce minted for that one token. A link that changes
 *   state is followed by mail gateways, security scanners and prefetchers, and the suite
 *   asserts the world is untouched after a GET rather than trusting the reading.
 * - **Every failure on the accept path gives one message, byte for byte, on both arms.** An
 *   expired row, a canceled one, an unknown token, a token that has already been used, and a
 *   signed-in visitor whose address is not the invited one: five different situations, one
 *   sentence, whether the reader met the link or the button. Telling them apart would let a
 *   stranger walking tokens learn which addresses this program has invited.
 * - A resend mints a new secret, because this site cannot read the old one back, and the
 *   earlier link stops working. That is a property of the storage, not a preference.
 * - The lapse is read from the row and not from the state, so an invitation past its
 *   fourteen days is dead whether or not the nightly job has run.
 * - The eleventh pending invitation is refused, naming the limit; the sixth send in a day is
 *   refused by the ceiling; an address that is already a member is refused before anything
 *   is sent, and no refusal uses up one of the day's five sends.
 * - **The five sends a day are per member, not per institution** (spec 14.13), so a colleague
 *   who has sent none can still invite somebody on a day another member has spent theirs.
 * - **Retention runs from the moment a row settled**, not from the day it was written: a row
 *   sent forty days ago and canceled last night has a month to run, and one that has been
 *   settled for thirty-one days is gone.
 * - **Cancel and resend are decided against the institution the invitation names**, read
 *   from the post's own meta, so a member of B posting A's invitation ID gets the one
 *   refusal. The nonce on each is keyed to the invitation, so a token for canceling one is
 *   not a token for canceling another.
 * - Accepting attaches with `invited` and the inviter as the actor, so the People card can
 *   say who let this person in.
 * - **An invitation is only as good as the person who sent it.** Removing a member through
 *   `detach()` cancels what they sent, and the last member leaving cancels everything the
 *   institution had waiting. A link sent before 1.123.26 by somebody removed before it is
 *   refused on both arms with the one sentence, and the button's arm cancels the row; one
 *   from a current member or an Administrator is still accepted.
 * - A control pressed on the Institutions screen comes back to that institution's Manage
 *   members view on its Accounts tab, the People class's address for it, and one pressed on
 *   the Institution Dashboard comes back to the dashboard.
 *
 * Run from the plugin root:  php bin/test-institution-invite.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opts']       = array( 'date_format' => 'F j, Y', 'time_format' => 'g:i a' );
$GLOBALS['umeta']      = array();
$GLOBALS['users']      = array();
$GLOBALS['posts']      = array();
$GLOBALS['pmeta']      = array();
$GLOBALS['uid']        = 0;
$GLOBALS['manage']     = array();
$GLOBALS['index']      = array();
$GLOBALS['index_read'] = 0;
$GLOBALS['settled']    = array();
$GLOBALS['notified']   = array();
$GLOBALS['queued']     = array();
$GLOBALS['sent']       = array();
$GLOBALS['mail_ok']    = true;
$GLOBALS['referer']    = array();
$GLOBALS['settings']   = array( 'invite_retention_days' => 30 );

class WP_Error {
	private $code, $message;
	public function __construct( $c = '', $m = '' ) { $this->code = $c; $this->message = $m; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $user_login = '', $roles = array();
	public function __construct( $id = 0, $name = '', $email = '', $roles = array(), $login = '' ) {
		$this->ID = $id; $this->display_name = $name; $this->user_email = $email;
		$this->user_login = '' !== $login ? $login : strtolower( str_replace( ' ', '', $name ) );
		$this->roles = $roles;
	}
	public function exists() { return $this->ID > 0; }
	public function add_role( $r ) { if ( ! in_array( $r, $this->roles, true ) ) { $this->roles[] = $r; } }
	public function remove_role( $r ) { $this->roles = array_values( array_diff( $this->roles, array( $r ) ) ); }
	public function set_role( $r ) { $this->roles = '' === $r ? array() : array( $r ); }
}
class WP_Post {
	public $ID = 0, $post_title = '', $post_content = '', $post_type = '', $post_status = 'publish', $post_author = 0, $post_date_gmt = '';
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $s, $p, $n, $d = null ) { return 1 === (int) $n ? $s : $p; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function sanitize_text_field( $s ) { return trim( str_replace( array( "\r", "\n" ), '', strip_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_email( $e ) { return trim( (string) $e ); }
function sanitize_user( $u, $strict = false ) { return preg_replace( '/[^a-zA-Z0-9 _.\-@]/', '', (string) $u ); }
function is_email( $e ) { return (bool) filter_var( (string) $e, FILTER_VALIDATE_EMAIL ); }
function wp_unslash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function add_action( $h, $c = null, $p = 10, $n = 1 ) { $GLOBALS['hooks'][] = $h; }
function remove_filter() { return true; }
function add_filter() {}
function register_post_type() {}
function number_format_i18n( $n, $d = 0 ) { return (string) $n; }
function human_time_diff( $a, $b = 0 ) { return '4 hours'; }
function wp_specialchars_decode( $s, $q = null ) { return html_entity_decode( (string) $s, ENT_QUOTES ); }
function get_bloginfo( $k = 'name' ) { return 'language' === $k ? 'en-US' : 'WordPress Education Dashboard'; }
function wp_date( $f, $t = null ) { return gmdate( $f, null === $t ? time() : $t ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
/** The ceiling's test-and-set: one INSERT that fails when the row is already there. */
function add_option( $k, $v, $x = '', $a = null ) {
	if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; }
	$GLOBALS['opts'][ $k ] = $v;
	return true;
}
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function get_user_meta( $id, $k, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; return true; }
// The flash slashes what it writes for core's user meta, which unslashes it; this one keeps what it
// is handed, so the slash is the identity here (bin/test-flash.php holds the flash to core's).
function wp_slash( $v ) { return $v; }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }
function get_current_user_id() { return $GLOBALS['uid']; }
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }
function wp_get_current_user() { return $GLOBALS['users'][ $GLOBALS['uid'] ] ?? new WP_User( 0 ); }
require_once __DIR__ . '/stubs/caps.php';
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( 'email' === $field && 0 === strcasecmp( (string) $user->user_email, (string) $value ) ) { return $user; }
		if ( 'id' === $field && $user->ID === (int) $value ) { return $user; }
		if ( 'login' === $field && $user->user_login === (string) $value ) { return $user; }
	}
	return false;
}
function username_exists( $login ) { $u = get_user_by( 'login', $login ); return $u ? $u->ID : false; }
/** Distinct every time, and alphanumeric, which is what the token's own shape test demands. */
function wp_generate_password( $l = 12, $s = true, $e = false ) {
	static $n = 0;
	++$n;
	return substr( str_pad( 'tok' . $n, (int) $l, 'abcdefghijklmnopqrstuvwxyz0123456789' ), 0, (int) $l );
}
function wp_hash( $data, $scheme = 'auth' ) { return hash_hmac( 'md5', (string) $data, 'a-test-salt' ); }
function add_query_arg( $args, $url = '' ) {
	return (string) $url . ( false === strpos( (string) $url, '?' ) ? '?' : '&' ) . http_build_query( (array) $args );
}
function get_users( $a = array() ) {
	$out = array();
	foreach ( $GLOBALS['users'] as $id => $user ) {
		$value = $GLOBALS['umeta'][ (int) $id ][ $a['meta_key'] ?? '' ] ?? null;
		if ( null !== $value && 0 === strcasecmp( (string) $value, (string) ( $a['meta_value'] ?? '' ) ) ) { $out[] = $user; }
	}
	return $out;
}
function wp_insert_user( $args ) {
	static $next = 100;
	if ( get_user_by( 'email', $args['user_email'] ?? '' ) ) {
		return new WP_Error( 'existing_user_email', 'That address already has an account.' );
	}
	$id   = ++$next;
	$user = new WP_User( $id, (string) ( $args['display_name'] ?? '' ), (string) ( $args['user_email'] ?? '' ), array(), (string) ( $args['user_login'] ?? '' ) );
	if ( ! empty( $args['role'] ) ) { $user->roles = array( $args['role'] ); }
	$GLOBALS['users'][ $id ] = $user;
	return $id;
}
function wp_insert_post( $a, $error = false ) {
	static $next = 500;
	$post                          = new WP_Post();
	$post->ID                      = ++$next;
	$post->post_title              = $a['post_title'] ?? '';
	$post->post_content            = $a['post_content'] ?? '';
	$post->post_type               = $a['post_type'] ?? 'post';
	$post->post_status             = $a['post_status'] ?? 'publish';
	$post->post_author             = (int) ( $a['post_author'] ?? 0 );
	$post->post_date_gmt           = gmdate( 'Y-m-d H:i:s' );
	$GLOBALS['posts'][ $post->ID ] = $post;
	return $post->ID;
}

// As core's update: the fields given set on the post already there, kept as the insert keeps them; its ID, or 0 for
// none. Since eraser fix 7 a history row's words are written by one, after the key that lists the row.
function wp_update_post( $postarr, $wp_error = false ) {
	$id = (int) ( $postarr['ID'] ?? 0 );
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) { return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0; }
	foreach ( array( 'post_title', 'post_content', 'post_status' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) { $GLOBALS['posts'][ $id ]->$field = $postarr[ $field ]; }
	}
	return $id;
}
function get_post( $id ) { return $GLOBALS['posts'][ (int) $id ] ?? null; }
function get_post_time( $f, $gmt = false, $post = null, $translate = false ) { return strtotime( $post->post_date_gmt . ' UTC' ); }
function get_post_meta( $id, $key = '', $single = false ) {
	$rows = $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? array();
	return $single ? ( $rows ? $rows[0] : '' ) : $rows;
}
function update_post_meta( $id, $key, $value ) { $GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value ); return true; }
function wp_delete_post( $id, $force = false ) { unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ] ); return true; }
function get_posts( $a = array() ) {
	$out = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( ( $a['post_type'] ?? '' ) !== $post->post_type ) { continue; }
		if ( ! empty( $a['meta_query'] ) ) {
			$clause = $a['meta_query'][0];
			$value  = $GLOBALS['pmeta'][ $post->ID ][ $clause['key'] ][0] ?? null;
			if ( null === $value || 0 !== strcasecmp( (string) $value, (string) $clause['value'] ) ) { continue; }
		}
		$out[] = $post;
	}
	$out = array_reverse( $out );
	$n   = (int) ( $a['numberposts'] ?? -1 );
	if ( $n > 0 ) { $out = array_slice( $out, 0, $n ); }
	if ( 'ids' === ( $a['fields'] ?? '' ) ) { $out = array_map( function ( $p ) { return $p->ID; }, $out ); }
	return $out;
}
function check_admin_referer( $a = -1, $q = '_wpnonce' ) { $GLOBALS['referer'][] = $a; return true; }
/** A real binding, so a nonce minted for one action does not verify for another. */
function wp_create_nonce( $a = -1 ) { return 'nonce-' . (string) $a; }
function wp_verify_nonce( $n, $a = -1 ) { return 'nonce-' . (string) $a === (string) $n ? 1 : false; }
function nocache_headers() {}
function wp_nonce_field( $a = '', $n = '_wpnonce', $r = true, $e = true ) { echo '<input type="hidden" name="_wpnonce" value="nonce-' . esc_attr( $a ) . '" />'; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function home_url( $p = '/' ) { return 'https://example.test' . $p; }
function wp_safe_redirect( $to ) { throw new Exception( 'redirect:' . $to ); }
function wp_die( $m = '', $c = 0 ) { throw new Exception( 'wp_die:' . $m ); }

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin-redirects.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once __DIR__ . '/stubs/stamps.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-flash.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ceiling.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dates.php';

/* ---- the other pieces, stubbed to their contracts ----------------------- */

if ( ! class_exists( 'WPCPM_Institution_Roster' ) ) {
	/** Only the switcher argument, copied and checked against the real class by a test below. */
	class WPCPM_Institution_Roster {
		const ARG_VIEW = 'wpcpm_institution_view';
	}
}
if ( ! class_exists( 'WPCPM_Mentors_Sync' ) ) {
	class WPCPM_Mentors_Sync {
		const RECORD_ID_PATTERN = '/^rec[A-Za-z0-9]{14}$/';
		public static function is_record_id( $v ) { return (bool) preg_match( self::RECORD_ID_PATTERN, trim( (string) $v ) ); }
	}
}
if ( ! class_exists( 'WPCPM_Students_Sync' ) ) {
	class WPCPM_Students_Sync {
		const META_RECORD_ID   = 'wpcpm_student_record_id';
		const META_INSTITUTION = 'wpcpm_student_institution';
	}
}
if ( ! class_exists( 'WPCPM_Settings' ) ) {
	class WPCPM_Settings {
		public static function get_value( $key, $fallback = null ) {
			return array_key_exists( $key, $GLOBALS['settings'] ) ? $GLOBALS['settings'][ $key ] : $fallback;
		}
	}
}
if ( ! class_exists( 'WPCPM_Institutions_Index' ) ) {
	class WPCPM_Institutions_Index {
		public static function read() { return array( 'v' => 1, 'read' => $GLOBALS['index_read'], 'rows' => $GLOBALS['index'] ); }
		public static function rows() { return $GLOBALS['index']; }
		public static function row( $r ) { return $GLOBALS['index'][ $r ] ?? null; }
		public static function has( $r ) { return isset( $GLOBALS['index'][ $r ] ); }
	}
}
if ( ! class_exists( 'WPCPM_Roster_Index' ) ) {
	/** Only what the policy's `subject_index_row()` would reach for; nothing here asks for it. */
	class WPCPM_Roster_Index {
		public static function rows( $id ) { return array(); }
	}
}
if ( ! class_exists( 'WPCPM_Institution_Agreement' ) ) {
	/** Contract: the gate the member ground applies, and nothing else is read from here. */
	class WPCPM_Institution_Agreement {
		public static function is_settled( $id ) { return in_array( $id, $GLOBALS['settled'], true ); }
	}
}
if ( ! class_exists( 'WPCPM_Institutions' ) ) {
	/** Contract 12: records the context and runs the builder once, the way `send()` would. */
	class WPCPM_Institutions {
		public static function notify_managers( $context, $build ) {
			$GLOBALS['notified'][] = array( 'context' => $context, 'mail' => call_user_func( $build, new WP_User( 1, 'Manager', 'm@example.test' ) ) );
			return 1;
		}
	}
}
require_once __DIR__ . '/stubs/institution-card-url.php';
if ( ! class_exists( 'WPCPM_Institutions_Dashboard' ) ) {
	class WPCPM_Institutions_Dashboard {
		public static function page_url() { return 'https://example.test/institution-dashboard/'; }
		// The page's addresses, as the real class builds them (bin/stubs/institution-card-url.php, checked against it
		// in bin/test-institution-ways-back.php).
		public static function view_url( $view = 'overview', $record = '', array $args = array() ) { return wpcpm_test_institution_view_url( self::page_url(), $view, $record, $args ); }
		public static function view_of( $card ) { return wpcpm_test_institution_view_of( $card ); }
		public static function card_url( $card, $record = '', $item = '', array $args = array() ) { return wpcpm_test_institution_card_url( self::page_url(), $card, $record, $item, $args ); }
		public static function requested_record() { return wpcpm_test_institution_requested_record(); }
		public static function way_back( $card ) { return wpcpm_test_institution_way_back( self::page_url(), $card ); }
	}
}
if ( ! class_exists( 'WPCPM_Mail' ) ) {
	/**
	 * The one exit for mail, recorded rather than sent.
	 *
	 * `send_to()` runs the builder exactly as the real one does, so the body the invitation
	 * would arrive with - and the link inside it - is what the suite reads the token out of.
	 */
	class WPCPM_Mail {
		public static function send_to( $email, $context, $build, $locale = '' ) {
			if ( ! is_email( $email ) || ! is_callable( $build ) ) { return false; }
			$GLOBALS['sent'][] = array( 'to' => $email, 'context' => $context, 'mail' => call_user_func( $build, $email ) );
			return $GLOBALS['mail_ok'];
		}
		public static function send( $recipient, $context, $build ) {
			$user = $recipient instanceof WP_User ? $recipient : get_user_by( 'id', (int) $recipient );
			if ( ! $user instanceof WP_User ) { return false; }
			$GLOBALS['sent'][] = array( 'to' => $user->user_email, 'context' => $context, 'mail' => call_user_func( $build, $user ) );
			return true;
		}
		public static function queue_invites( array $user_ids ) {
			$fresh = 0;
			foreach ( $user_ids as $id ) {
				// Any of the four stamps, there whatever it holds, as the real one reads them.
				foreach ( WPCPM_STUB_STAMPS as $meta ) {
					if ( isset( $GLOBALS['umeta'][ (int) $id ] ) && array_key_exists( $meta, $GLOBALS['umeta'][ (int) $id ] ) ) {
						continue 2;
					}
				}
				$GLOBALS['queued'][] = (int) $id;
				++$fresh;
			}
			return $fresh;
		}
		public static function reply_to( $person ) {
			return $person instanceof WP_User ? array( sprintf( 'Reply-To: "%1$s" <%2$s>', $person->display_name, $person->user_email ) ) : array();
		}
		public static function site_name() { return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ); }
	}
}

// The template registry, which every email's builder fills its words from since 1.122.22.
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-catalog.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-templates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-members.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-policy.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-invite.php';
// The tutor list an accepted Tutor invitation adds to, over an in-memory record: its own suite holds the list to
// the real one (bin/test-institution-tutors.php).
require_once __DIR__ . '/stubs/tutor-list.php';
class WPCPM_Institution_Record {
	public static function get( $id ) { return $GLOBALS['kept'][ $id ] ?? array(); }
	public static function forget_cached( $id ) {}
	public static function set( $id, array $answers ) { $GLOBALS['kept'][ $id ] = array_merge( $GLOBALS['kept'][ $id ] ?? array(), $answers ); return true; }
}
$GLOBALS['kept'] = array();
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-tutors.php';
// The parts every card of this page is drawn with (Institution Dashboard, Task 23: the old markup is gone).
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-card.php';

$fail = 0;
function ck( $label, $actual, $expected ) {
	global $fail;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? "ok   " : "FAIL " ) . $label . "\n";
	if ( ! $ok ) {
		echo "       expected: " . var_export( $expected, true ) . "\n";
		echo "       actual:   " . var_export( $actual, true ) . "\n";
	}
}
function has( $haystack, $needle ) { return false !== strpos( (string) $haystack, (string) $needle ); }
/** Run a handler and report how it ended: a redirect, a wp_die, or nothing at all. */
function run( $method ) {
	try {
		call_user_func( array( 'WPCPM_Institution_Invite', $method ) );
	} catch ( Exception $e ) {
		return $e->getMessage();
	}
	return '';
}
function invite_as( $uid, $record, $email, $from = '' ) {
	$GLOBALS['uid'] = (int) $uid;
	$_POST          = array( 'record' => $record, 'email' => $email );
	if ( '' !== $from ) { $_POST['wpcpm_from'] = $from; }
	return run( 'handle_invite' );
}
function press( $uid, $method, $post_id ) {
	$GLOBALS['uid'] = (int) $uid;
	$_POST          = array( 'invite' => $post_id );
	return run( $method );
}
/**
 * Follow the link from the mail: a GET that must only ask.
 *
 * The page itself rather than the two-line route, because the route ends in `exit` on the way
 * out and there is no seam in one process for that. The route is asserted below by its shape,
 * and by `route_get_as()`, which reaches it on the arm that refuses.
 */
function ask_as( $uid, $token ) {
	$GLOBALS['uid']            = (int) $uid;
	$_GET                      = array( 't' => $token );
	$_POST                     = array();
	$_SERVER['REQUEST_METHOD'] = 'GET';
	try {
		return (string) WPCPM_Institution_Invite::accept_page();
	} catch ( Exception $e ) {
		return $e->getMessage();
	}
}
/** The handler itself on a GET. Only ever called where the answer is a refusal. */
function route_get_as( $uid, $token ) {
	$GLOBALS['uid']            = (int) $uid;
	$_GET                      = array( 't' => $token );
	$_POST                     = array();
	$_SERVER['REQUEST_METHOD'] = 'GET';
	return run( 'handle_accept' );
}
/**
 * Press the button on that page: the POST that accepts.
 *
 * The nonce defaults to the one the page would have carried for this token, so a caller that
 * wants a wrong one has to say so.
 */
function accept_as( $uid, $token, $nonce = null ) {
	$GLOBALS['uid']            = (int) $uid;
	$_GET                      = array();
	$_POST                     = array( 't' => $token, '_wpnonce' => null === $nonce ? 'nonce-wpcpm_accept_invite_' . $token : $nonce );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	return run( 'handle_accept' );
}
function flash( $uid ) { return $GLOBALS['umeta'][ (int) $uid ][ WPCPM_Flash::META ]['institution_invite'] ?? null; }
function flash_status( $uid ) { $f = flash( $uid ); return is_array( $f ) ? $f['status'] : (string) $f; }
function last_mail() { $mails = $GLOBALS['sent']; return $mails ? end( $mails ) : array(); }
/** The secret, read out of the mail body: the one place it exists. */
function token_from_mail() {
	$mail = last_mail();
	$body = $mail['mail']['body'] ?? '';
	return preg_match( '/[?&]t=([A-Za-z0-9]{32})/', (string) $body, $m ) ? $m[1] : '';
}
function pmeta( $id, $key ) { return $GLOBALS['pmeta'][ (int) $id ][ $key ][0] ?? null; }
function newest_invite() {
	$ids = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( WPCPM_Institution_Invite::POST_TYPE === $post->post_type ) { $ids[] = (int) $post->ID; }
	}
	return $ids ? (int) end( $ids ) : 0;
}
function invite_count() {
	$n = 0;
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( WPCPM_Institution_Invite::POST_TYPE === $post->post_type ) { ++$n; }
	}
	return $n;
}
/** Everything the site stored, as one string, for "the token is nowhere in here". */
function stored() { return serialize( $GLOBALS['posts'] ) . serialize( $GLOBALS['pmeta'] ) . serialize( $GLOBALS['opts'] ); }
function audit_kinds( $record ) {
	$kinds = array();
	foreach ( WPCPM_Institution_Audit::entries_for( $record ) as $entry ) { $kinds[] = $entry['kind']; }
	return $kinds;
}
function last_entry( $record ) {
	$entries = WPCPM_Institution_Audit::entries_for( $record );
	return $entries ? $entries[0] : array();
}
/** Seed a pending invitation without going through the handler, for the limits. */
function seed_invite( $record, $email, $actor, $sent ) {
	$post_id = wp_insert_post(
		array(
			'post_type'   => WPCPM_Institution_Invite::POST_TYPE,
			'post_status' => WPCPM_Institution_Invite::POST_STATUS,
			'post_author' => $actor,
			'post_title'  => 'Invitation',
		)
	);
	update_post_meta( $post_id, WPCPM_Institution_Invite::META_INSTITUTION, $record );
	update_post_meta( $post_id, WPCPM_Institution_Invite::META_EMAIL, $email );
	update_post_meta( $post_id, WPCPM_Institution_Invite::META_STATE, WPCPM_Institution_Invite::STATE_PENDING );
	update_post_meta( $post_id, WPCPM_Institution_Invite::META_ACTOR, $actor );
	update_post_meta( $post_id, WPCPM_Institution_Invite::META_SENT, $sent );
	update_post_meta( $post_id, WPCPM_Institution_Invite::META_TOKEN, wp_hash( 'wpcpm-institution-invite|seed' . $post_id ) );
	return (int) $post_id;
}
/** Forget every post and every ceiling row, keeping the people and the memberships. */
function reset_world() {
	$GLOBALS['posts'] = array();
	$GLOBALS['pmeta'] = array();
	$GLOBALS['sent']  = array();
	foreach ( array_keys( $GLOBALS['opts'] ) as $name ) {
		if ( 0 === strpos( (string) $name, WPCPM_Ceiling::PREFIX ) ) { unset( $GLOBALS['opts'][ $name ] ); }
	}
}
/** The body of one method, by brace depth: enough to read the order of two calls. */
function method_body( $source, $name ) {
	if ( ! preg_match( '/function\s+' . preg_quote( $name, '/' ) . '\s*\([^)]*\)\s*(?::\s*[^{]+)?\{/', $source, $m, PREG_OFFSET_CAPTURE ) ) {
		return null;
	}
	$offset = $m[0][1] + strlen( $m[0][0] );
	$depth  = 1;
	$end    = $offset;
	$length = strlen( $source );
	while ( $end < $length && $depth > 0 ) {
		if ( '{' === $source[ $end ] ) { ++$depth; } elseif ( '}' === $source[ $end ] ) { --$depth; }
		++$end;
	}
	return substr( $source, $offset, $end - $offset - 1 );
}
function before( $body, $first, $second ) {
	$one = strpos( (string) $body, $first );
	$two = strpos( (string) $body, $second );
	return false !== $one && false !== $two && $one < $two;
}

$A = 'recSEED0000000001'; // the TEST institution in the seed fixture.
$B = 'recSEED0000000002';
$C = 'recZZZZZZZZZZZZZZ'; // well-formed, never indexed.

$GLOBALS['index'] = array(
	$A => array( 'record_id' => $A, 'name' => 'TEST - Institution 20 ', 'stage' => 'Confirmed', 'city' => 'Test', 'country_name' => 'Poland', 'website' => '', 'contact_person' => 'Bob Contact', 'contact_email' => 'contact@example.test' ),
	$B => array( 'record_id' => $B, 'name' => 'Universidad Example', 'stage' => 'Confirmed', 'city' => 'Example', 'country_name' => 'Costa Rica', 'website' => '', 'contact_person' => '', 'contact_email' => 'rector@example.test' ),
);
$GLOBALS['index_read'] = 1756000000;
$GLOBALS['settled']    = array( $A, $B );

$GLOBALS['users'] = array(
	1  => new WP_User( 1, 'Manager', 'manager@example.test', array( 'administrator' ) ),
	7  => new WP_User( 7, 'Anna Kowalska', 'anna@example.test', array( 'subscriber' ) ),
	8  => new WP_User( 8, 'Bob Contact', 'contact@example.test', array( 'subscriber' ) ),
	9  => new WP_User( 9, 'Cleo Beta', 'cleo@example.test', array( 'subscriber' ) ),
	20 => new WP_User( 20, 'Ola Existing', 'ola@example.test', array( 'subscriber' ) ),
	21 => new WP_User( 21, 'Piotr Elsewhere', 'piotr@example.test', array( 'subscriber' ) ),
);
$GLOBALS['manage'] = array( 1 );

WPCPM_Institution_Members::attach( 7, $A, 'manager', 1 );
WPCPM_Institution_Members::attach( 8, $A, 'provisioned', 0 );
WPCPM_Institution_Members::attach( 9, $B, 'manager', 1 );

reset_world();

/* ---- one invitation, and the token that is never written down ----------- */

echo "=== A member invites a colleague ===\n";

$end = invite_as( 7, $A, 'Colleague@Example.test' );
$one = newest_invite();

ck( 'the member is sent back to the People card', $end, 'redirect:https://example.test/institution-dashboard/?wpcpm_view=institution&wpcpm_page=people#wpcpm-people' );
ck( 'and told the invitation is on its way', flash_status( 7 ), 'invite-sent' );
ck( 'the nonce was keyed to the institution', end( $GLOBALS['referer'] ), 'wpcpm_invite_member_' . $A );
ck( 'one invitation exists, pending, for this institution', array(
	pmeta( $one, '_wpcpm_inv_state' ),
	pmeta( $one, '_wpcpm_inv_institution' ),
	pmeta( $one, '_wpcpm_inv_actor' ),
), array( 'pending', $A, 7 ) );
ck( 'the address is stored lowercased', pmeta( $one, '_wpcpm_inv_email' ), 'colleague@example.test' );
ck( 'and it is waiting', WPCPM_Institution_Invite::pending_for( $A ), array( $one ) );

$mail  = last_mail();
$token = token_from_mail();

ck( 'one message went to the address, through the mail layer', array( $mail['to'], $mail['context'] ), array( 'colleague@example.test', 'institution-invite' ) );
ck( 'it names the institution and who invited them', array(
	has( $mail['mail']['subject'], 'TEST - Institution 20' ),
	has( $mail['mail']['body'], 'Anna Kowalska' ),
), array( true, true ) );
ck( 'it can be replied to', $mail['mail']['headers'], array( 'Reply-To: "Anna Kowalska" <anna@example.test>' ) );
ck( 'the link is the accept action with a token', has( $mail['mail']['body'], 'action=wpcpm_accept_invite' ), true );
ck( 'and the message says the link asks rather than accepts', array(
	has( $mail['mail']['body'], 'press Accept on the page it opens' ),
	has( $mail['mail']['body'], 'nothing happens until you press Accept' ),
), array( true, true ) );
ck( 'and the token is 32 alphanumeric characters', 1, preg_match( '/^[A-Za-z0-9]{32}$/', $token ) );

echo "\n=== The token is stored hashed, and nowhere in the clear ===\n";

ck( 'the token itself is in nothing this site stored', has( stored(), $token ), false );
ck( 'what the row holds is a hash of it', pmeta( $one, '_wpcpm_inv_token' ), wp_hash( 'wpcpm-institution-invite|' . $token ) );
ck( 'the hash is not the token', pmeta( $one, '_wpcpm_inv_token' ) === $token, false );
ck( 'and no line in the class stores the clear token', preg_match( '/META_TOKEN,\s*\$token/', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-invite.php' ) ), 0 );

ck( 'one audit row names the invitation, on the member ground', array(
	last_entry( $A )['kind'],
	last_entry( $A )['actor'],
	last_entry( $A )['ground'],
	has( last_entry( $A )['message'], 'colleague@example.test' ),
), array( 'invite_sent', 7, 'member', true ) );

/* ---- what the form refuses ---------------------------------------------- */

echo "\n=== An address that is already a member, and the other refusals ===\n";

$before = invite_count();

invite_as( 7, $A, 'ANNA@example.test' );
ck( 'a live member is refused', flash_status( 7 ), 'invite-member' );
ck( 'and nothing was recorded', invite_count(), $before );

invite_as( 7, $A, 'colleague@example.test' );
ck( 'a second invitation to the same address is refused', flash_status( 7 ), 'invite-waiting' );
ck( 'and nothing was recorded', invite_count(), $before );

invite_as( 7, $A, 'not an address' );
ck( 'an address WordPress cannot mail is refused', flash_status( 7 ), 'invite-bad-email' );

$end = invite_as( 9, $A, 'stranger@example.test' );
ck( 'a member of another institution gets the one refusal', $end, 'wp_die:' . WPCPM_Institution_Policy::refusal()->get_error_message() );
ck( 'and nothing was recorded', invite_count(), $before );

$end = invite_as( 7, 'not-a-record', 'stranger@example.test' );
ck( 'so does a record ID that is not one', $end, 'wp_die:' . WPCPM_Institution_Policy::refusal()->get_error_message() );

$end = invite_as( 0, $A, 'stranger@example.test' );
ck( 'and a signed-out request is turned away', has( $end, 'wp_die:You need to be signed in' ), true );

$end = invite_as( 1, $C, 'stranger@example.test' );
ck( 'a manager inviting to an institution the index has never read is told so', flash_status( 1 ), 'invite-unknown' );
ck( 'and nothing was recorded', invite_count(), $before );

/* ---- the two limits ------------------------------------------------------ */

echo "\n=== Five sends a day per member, and ten waiting per institution ===\n";

reset_world();

$outcomes = array();

for ( $n = 1; $n <= 6; $n++ ) {
	invite_as( 7, $A, 'ceiling' . $n . '@example.test' );
	$outcomes[] = flash_status( 7 );
}

ck( 'the first five are sent and the sixth is refused', $outcomes, array( 'invite-sent', 'invite-sent', 'invite-sent', 'invite-sent', 'invite-sent', 'invite-ceiling' ) );
ck( 'and the sixth recorded nothing', count( WPCPM_Institution_Invite::pending_for( $A ) ), 5 );

// Spec 14.13: five a day per *member*, the figure the product owner answered and the one the
// drafted privacy notice states. Counted per institution instead, Anna's five would have shut
// her colleague out of inviting anybody until tomorrow.
invite_as( 8, $A, 'bobs-colleague@example.test' );

ck( 'a colleague still has their own five', flash_status( 8 ), 'invite-sent' );
ck( 'and the day is counted against each of them, not against the institution', array(
	WPCPM_Ceiling::count( 'invite:' . $A . ':7', DAY_IN_SECONDS ),
	WPCPM_Ceiling::count( 'invite:' . $A . ':8', DAY_IN_SECONDS ),
), array( 5, 1 ) );
ck( 'the refusal names the number and whose day it was', array(
	has( WPCPM_Institution_Invite::messages()['invite-ceiling'][1], '5' ),
	has( WPCPM_Institution_Invite::messages()['invite-ceiling'][1], 'You have sent' ),
), array( true, true ) );

reset_world();

for ( $n = 1; $n <= 10; $n++ ) {
	seed_invite( $A, 'waiting' . $n . '@example.test', 7, time() );
}

ck( 'ten invitations are waiting', count( WPCPM_Institution_Invite::pending_for( $A ) ), 10 );

invite_as( 7, $A, 'eleventh@example.test' );

ck( 'the eleventh is refused', flash_status( 7 ), 'invite-full' );
ck( 'the refusal names the limit', has( WPCPM_Institution_Invite::messages()['invite-full'][1], '10' ), true );
ck( 'and still ten are waiting', count( WPCPM_Institution_Invite::pending_for( $A ) ), 10 );
ck( 'a refusal did not use up one of the day\'s sends', WPCPM_Ceiling::count( 'invite:' . $A . ':7', DAY_IN_SECONDS ), 0 );

// A lapsed row is not somebody waiting, so it does not hold one of the ten either.
$lapsed = seed_invite( $A, 'lapsed@example.test', 7, time() - ( 15 * DAY_IN_SECONDS ) );
ck( 'a lapsed row is not counted as waiting', count( WPCPM_Institution_Invite::pending_for( $A ) ), 10 );
ck( 'though it is still there, still pending', pmeta( $lapsed, '_wpcpm_inv_state' ), 'pending' );

/* ---- accepting ----------------------------------------------------------- */

echo "\n=== The link in the mail asks, and changes nothing ===\n";

reset_world();

$sent_before = time();
invite_as( 7, $A, 'newcomer@example.test' );
$sent_after = time();
$invite     = newest_invite();
$token      = token_from_mail();
$mail_body  = (string) ( last_mail()['mail']['body'] ?? '' );
$members    = count( WPCPM_Institution_Members::members_of( $A ) );
$people     = count( $GLOBALS['users'] );

$page = ask_as( 0, $token );

// The day the link stops working is printed the way the site's Settings say, in the mail and on the page
// it opens, and never as the year-month-day the plugin works it out in. Read for the moment before the
// invitation was sent and the one after it, so a run across midnight cannot fail it.
$works_until = static function ( $format ) use ( $sent_before, $sent_after ) {
	return array_values( array_unique( array( gmdate( $format, $sent_before + ( 14 * DAY_IN_SECONDS ) ), gmdate( $format, $sent_after + ( 14 * DAY_IN_SECONDS ) ) ) ) );
};
$said_until  = static function ( $text, $before, $after, $format ) use ( $works_until ) {
	foreach ( $works_until( $format ) as $day ) {
		if ( has( $text, $before . $day . $after ) ) {
			return true;
		}
	}

	return false;
};
ck( 'the mail says the link works until a day in the site\'s format, not year-month-day', array(
	$said_until( $mail_body, 'The link works until ', ' and can only be used once.', 'F j, Y' ),
	$said_until( $mail_body, 'The link works until ', ' and can only be used once.', 'Y-m-d' ),
), array( true, false ) );
ck( 'and so does the page the link opens', array(
	$said_until( $page, 'The invitation works until ', ',', 'F j, Y' ),
	$said_until( $page, 'The invitation works until ', ',', 'Y-m-d' ),
), array( true, false ) );
$GLOBALS['opts']['date_format'] = 'd/m/Y';
ck( 'a site with another format reads its own, on the page', $said_until( ask_as( 0, $token ), 'The invitation works until ', ',', 'd/m/Y' ), true );
$GLOBALS['opts']['date_format'] = 'F j, Y';
ck( 'the mail and the page it opens name the site after "the", as the Institutions emails do: "on the WordPress Education Dashboard"', array(
	has( $mail_body, 'Anna Kowalska has invited you to see TEST - Institution 20\'s students in the WordPress Credits Program on the WordPress Education Dashboard.' ),
	has( $page, 'Anna Kowalska has invited you to see TEST - Institution 20&#039;s students in the WordPress Credits Program on the WordPress Education Dashboard.' ),
), array( true, true ) );

ck( 'the link draws a page rather than doing anything', has( $page, '<form' ), true );
ck( 'and the only control on it is a POST back to the accept action', array(
	has( $page, 'method="post"' ),
	has( $page, 'name="action" value="wpcpm_accept_invite"' ),
	has( $page, 'name="t" value="' . $token . '"' ),
	has( $page, 'name="_wpnonce" value="nonce-wpcpm_accept_invite_' . $token . '"' ),
	has( $page, '<button type="submit"' ),
), array( true, true, true, true, true ) );
ck( 'it names the institution and who invited them, as the mail did', array(
	has( $page, 'TEST - Institution 20' ),
	has( $page, 'Anna Kowalska' ),
), array( true, true ) );
ck( 'and says nothing the mail did not: the invited address is not printed', has( $page, 'newcomer@example.test' ), false );
ck( 'the token stays out of an index and out of a referer', array(
	has( $page, 'name="robots" content="noindex, nofollow"' ),
	has( $page, 'name="referrer" content="no-referrer"' ),
), array( true, true ) );

// The whole of it: a mail gateway, a security scanner or a link prefetcher that follows this
// link must leave the world exactly as it found it. Every line below is a thing the handler
// used to do to somebody who had not clicked anything yet.
ck( 'the invitation is still waiting, with its token still live', array(
	pmeta( $invite, '_wpcpm_inv_state' ),
	'' !== (string) pmeta( $invite, '_wpcpm_inv_token' ),
), array( 'pending', true ) );
ck( 'no account was made for the address', get_user_by( 'email', 'newcomer@example.test' ) instanceof WP_User, false );
ck( 'no account was made at all', count( $GLOBALS['users'] ), $people );
ck( 'nobody became a member', count( WPCPM_Institution_Members::members_of( $A ) ), $members );
ck( 'and nothing was written to the log', in_array( 'invite_accepted', audit_kinds( $A ), true ), false );

ask_as( 0, $token );

ck( 'following the link twice is still only a question', pmeta( $invite, '_wpcpm_inv_state' ), 'pending' );

echo "\n=== The button accepts: once, and by the person it was sent to ===\n";

ck( 'a POST with no nonce is refused', has( accept_as( 0, $token, '' ), 'wp_die:That invitation cannot be used' ), true );
ck( 'so is one carrying a nonce minted for another invitation', has( accept_as( 0, $token, 'nonce-wpcpm_accept_invite_' . str_pad( 'other', 32, 'z' ) ), 'wp_die:That invitation cannot be used' ), true );
ck( 'and the invitation is untouched by either', array(
	pmeta( $invite, '_wpcpm_inv_state' ),
	get_user_by( 'email', 'newcomer@example.test' ) instanceof WP_User,
), array( 'pending', false ) );

// Task 28, W1: an accepted invitation lands on Your institution's people card, which says the welcome, for a reader the
// welcome is stored for (signed in). Fix round 2, X5: a signed-out visitor, who has no welcome stored, lands on the bare
// page as before.
$joined_back = 'redirect:https://example.test/institution-dashboard/?wpcpm_view=institution&wpcpm_page=people#wpcpm-people';
$bare_back   = 'redirect:https://example.test/institution-dashboard/';
$end         = accept_as( 0, $token );

$created = get_user_by( 'email', 'newcomer@example.test' );

ck( 'a signed-out visitor, for whom no welcome is stored, lands on the dashboard\'s bare page, as before', $end, $bare_back );
ck( 'an account was made for the address', $created instanceof WP_User, true );
ck( 'it holds the Institution role', $created->roles, array( 'wpcpm_institution' ) );
ck( 'and it was sent the set-your-password message', in_array( (int) $created->ID, $GLOBALS['queued'], true ), true );
ck( 'it is a member of the institution now', WPCPM_Institution_Members::institution_of( $created->ID ), $A );

$membership = $GLOBALS['umeta'][ $created->ID ]['wpcpm_institution_membership'];

ck( 'attached as invited, with the inviter as the actor and the invitation named', array(
	$membership['how'],
	$membership['by'],
	$membership['invite'],
), array( 'invited', 7, $invite ) );

// When it stopped being pending is the settled stamp's, which the retention reads; a second stamp
// of the acceptance alone had no reader.
ck( 'the row is accepted, names the account, and is settled, with no second stamp of the acceptance', array(
	pmeta( $invite, '_wpcpm_inv_state' ),
	(int) pmeta( $invite, '_wpcpm_inv_user' ),
	pmeta( $invite, '_wpcpm_inv_settled' ) > 0,
	pmeta( $invite, '_wpcpm_inv_accepted' ),
	defined( 'WPCPM_Institution_Invite::META_ACCEPTED' ),
), array( 'accepted', (int) $created->ID, true, null, false ) );
ck( 'and its token is forgotten, so the link is dead whatever the state says', pmeta( $invite, '_wpcpm_inv_token' ), '' );
ck( 'an audit row records the acceptance', array( last_entry( $A )['kind'], last_entry( $A )['actor'] ), array( 'invite_accepted', (int) $created->ID ) );
ck( 'and its facts say so', array( WPCPM_Institution_Invite::facts( $invite )['state'], WPCPM_Institution_Invite::facts( $invite )['waiting'] ), array( 'accepted', false ) );
ck( 'invites_for() is gone: no card lists an institution\'s invitations from it', method_exists( 'WPCPM_Institution_Invite', 'invites_for' ), false );

$second = accept_as( 0, $token );

ck( 'the same link a second time is refused', has( $second, 'wp_die:That invitation cannot be used' ), true );
ck( 'and nobody else was attached', count( WPCPM_Institution_Members::members_of( $A ) ), 3 );

echo "\n=== An account that already exists is adopted, not duplicated ===\n";

reset_world();

invite_as( 7, $A, 'ola@example.test' );
$token   = token_from_mail();
$accounts = count( $GLOBALS['users'] );

accept_as( 0, $token );

ck( 'no second account was made', count( $GLOBALS['users'] ), $accounts );
ck( 'the existing one is the member', WPCPM_Institution_Members::institution_of( 20 ), $A );

echo "\n=== Signed in as somebody else, refused with the same message ===\n";

reset_world();

invite_as( 7, $A, 'guest@example.test' );
$token = token_from_mail();

$wrong = accept_as( 21, $token );

ck( 'a signed-in visitor with another address is refused', has( $wrong, 'wp_die:That invitation cannot be used' ), true );
ck( 'and the page itself refuses them, so they are never offered a button', has( ask_as( 21, $token ), 'wp_die:That invitation cannot be used' ), true );
ck( 'their account was not attached to anything', WPCPM_Institution_Members::institution_of( 21 ), '' );
ck( 'the invitation is still waiting for the person it was sent to', pmeta( newest_invite(), '_wpcpm_inv_state' ), 'pending' );

// The invited address, signed in: the one case a signed-in acceptance is allowed.
$GLOBALS['users'][22] = new WP_User( 22, 'Guest Person', 'guest@example.test', array( 'subscriber' ) );

accept_as( 22, $token );

ck( 'the invited address, signed in, joins', WPCPM_Institution_Members::institution_of( 22 ), $A );

/* ---- one message for every failure --------------------------------------- */

echo "\n=== Expired, cancelled, unknown and used are one message ===\n";

reset_world();

// An unknown token, well formed and never issued.
$unknown = accept_as( 0, str_pad( 'never', 32, 'z' ) );

// A row past its fourteen days that the nightly job has not seen yet: the lapse is read
// from the row, so the link is dead before the cron runs.
invite_as( 7, $A, 'stale@example.test' );
$stale_token = token_from_mail();
update_post_meta( newest_invite(), '_wpcpm_inv_sent', time() - ( 15 * DAY_IN_SECONDS ) );
$expired = accept_as( 0, $stale_token );

// A canceled one.
invite_as( 7, $A, 'dropped@example.test' );
$dropped_id    = newest_invite();
$dropped_token = token_from_mail();
press( 7, 'handle_cancel', $dropped_id );
$cancelled = accept_as( 0, $dropped_token );

// One that has already been used.
invite_as( 7, $A, 'twice@example.test' );
$used_token = token_from_mail();
accept_as( 0, $used_token );
$used = accept_as( 0, $used_token );

// And one followed while signed in as another address.
invite_as( 7, $A, 'other@example.test' );
$other_token = token_from_mail();
$other       = accept_as( 21, $other_token );

$answers = array( $unknown, $expired, $cancelled, $used, $other );

ck( 'five different failures, one answer', count( array_unique( $answers ) ), 1 );
ck( 'and it is the one message', has( $unknown, 'wp_die:That invitation cannot be used' ), true );
ck( 'a shape that is not a token opens no query at all', accept_as( 0, 'short' ), $unknown );

// The same five on the arm the link reaches. The page must not be more helpful than the
// button: a stranger walking tokens gets one sentence whichever half of accepting they meet.
$asked = array(
	ask_as( 0, str_pad( 'never', 32, 'z' ) ),
	ask_as( 0, $stale_token ),
	ask_as( 0, $dropped_token ),
	ask_as( 0, $used_token ),
	ask_as( 21, $other_token ),
);

ck( 'the link answers the same five the same way', array_unique( $asked ), array( $unknown ) );
ck( 'and the handler routes a GET to that same answer', route_get_as( 0, str_pad( 'never', 32, 'z' ) ), $unknown );

/* ---- cancel and resend --------------------------------------------------- */

echo "\n=== Cancel and resend are decided against the invitation's institution ===\n";

reset_world();

invite_as( 7, $A, 'colleague@example.test' );
$mine       = newest_invite();
$mine_token = token_from_mail();

$end = press( 9, 'handle_cancel', $mine );

ck( 'a member of B cancelling A\'s invitation gets the one refusal', $end, 'wp_die:' . WPCPM_Institution_Policy::refusal()->get_error_message() );
ck( 'the nonce was keyed to the invitation, not to the form', end( $GLOBALS['referer'] ), 'wpcpm_cancel_invite_' . $mine );
ck( 'and the invitation is untouched', pmeta( $mine, '_wpcpm_inv_state' ), 'pending' );

$end = press( 9, 'handle_resend', $mine );

ck( 'nor can they resend it', $end, 'wp_die:' . WPCPM_Institution_Policy::refusal()->get_error_message() );
ck( 'and no second message went out', count( $GLOBALS['sent'] ), 1 );

$end = press( 7, 'handle_resend', $mine );
$new_token = token_from_mail();

ck( 'the institution\'s own member may resend', flash_status( 7 ), 'invite-resent' );
ck( 'a resend mints a new secret, because the old one cannot be read back', $new_token !== $mine_token, true );
ck( 'the new link works', has( accept_as( 0, $new_token ), 'redirect:' ), true );

reset_world();

invite_as( 7, $A, 'gone@example.test' );
$doomed     = newest_invite();
$old_token  = token_from_mail();
press( 7, 'handle_resend', $doomed );

ck( 'and the earlier link stops working', has( accept_as( 0, $old_token ), 'wp_die:That invitation cannot be used' ), true );

$end = press( 7, 'handle_cancel', $doomed );

ck( 'cancelling sends the member back to the card', has( $end, 'redirect:' ), true );
ck( 'the row is cancelled and its token forgotten', array( pmeta( $doomed, '_wpcpm_inv_state' ), pmeta( $doomed, '_wpcpm_inv_token' ) ), array( 'cancelled', '' ) );
ck( 'an audit row says who cancelled it', array( last_entry( $A )['kind'], last_entry( $A )['actor'] ), array( 'invite_cancelled', 7 ) );
ck( 'cancelling it again is answered, not repeated', array( flash_status( 7 ), press( 7, 'handle_cancel', $doomed ) === '' ), array( 'invite-cancelled', false ) );
ck( 'the second press says it is no longer waiting', flash_status( 7 ), 'invite-gone' );
ck( 'a post ID that is not an invitation gets the one refusal', press( 7, 'handle_cancel', 999999 ), 'wp_die:' . WPCPM_Institution_Policy::refusal()->get_error_message() );

echo "\n=== A press made on the Institutions screen comes back to that institution's view ===\n";

reset_world();

invite_as( 7, $A, 'screen@example.test' );
$from_screen = newest_invite();

$GLOBALS['uid'] = 1;
$_POST          = array( 'invite' => $from_screen, 'wpcpm_from' => 'admin' );
$resent         = run( 'handle_resend' );
$_POST          = array( 'invite' => $from_screen, 'wpcpm_from' => 'admin' );
$cancelled      = run( 'handle_cancel' );

ck( 'a Resend, then a Cancel, posted with the Institutions screen\'s flag each land on the institution\'s Manage members view, on the members block', array( $resent, $cancelled ), array_fill( 0, 2, 'redirect:https://example.test/wp-admin/admin.php?page=wpcpm-institutions&tab=accounts&wpcpm_institution=' . $A . '#wpcpm-people' ) );
ck( 'having done what each was pressed for', array( flash_status( 1 ), pmeta( $from_screen, '_wpcpm_inv_state' ), count( $GLOBALS['sent'] ) ), array( 'invite-cancelled', 'cancelled', 2 ) );

echo "\n=== An administrator's press comes back to the institution they were viewing ===\n";

// The switcher is what puts an administrator on an institution's dashboard, and the address a
// press returns to has to carry it again: without it `resolve_institution()` falls through to
// the first institution with a member. The institution is the one the press acted on - the one
// the form names for a new invitation, the invitation's own for Cancel and Resend - and never
// the switcher the form happened to post, which these presses post as another school.
$VIEW   = WPCPM_Institution_Roster::ARG_VIEW;
$posted = array( $VIEW => $B );

ck( 'the argument the suite copies is the real class\'s', has( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-roster.php' ), "const ARG_VIEW = '" . $VIEW . "';" ), true );

reset_world();

$GLOBALS['uid'] = 1;
$_POST          = array( 'record' => $A, 'email' => 'viewed@example.test' ) + $posted;
$_GET           = $posted;

ck( 'an administrator inviting someone comes back to the institution the invitation is for', run( 'handle_invite' ), 'redirect:https://example.test/institution-dashboard/?wpcpm_view=institution&wpcpm_page=people&' . $VIEW . '=' . $A . '#wpcpm-people' );
ck( 'having sent it', flash_status( 1 ), 'invite-sent' );

$_POST = array( 'record' => $A, 'email' => 'not an address' ) + $posted;
// Gate B round 2, F3: a refusal of the form lands on Invite a colleague, where it is drawn, so the page opens at the
// form with no script; a success keeps the card.
ck( 'and so does the refusal, on the Invite a colleague fold, where the refusal is drawn', run( 'handle_invite' ), 'redirect:https://example.test/institution-dashboard/?wpcpm_view=institution&wpcpm_page=people&' . $VIEW . '=' . $A . '#wpcpm-people-invite' );

$viewed = newest_invite();
$_POST  = array( 'invite' => $viewed ) + $posted;
ck( 'Resend comes back to the invitation\'s own institution', run( 'handle_resend' ), 'redirect:https://example.test/institution-dashboard/?wpcpm_view=institution&wpcpm_page=people&' . $VIEW . '=' . $A . '#wpcpm-people' );

$_POST = array( 'invite' => $viewed ) + $posted;
ck( 'and Cancel', run( 'handle_cancel' ), 'redirect:https://example.test/institution-dashboard/?wpcpm_view=institution&wpcpm_page=people&' . $VIEW . '=' . $A . '#wpcpm-people' );

$_POST = array( 'invite' => $viewed ) + $posted;
ck( 'and the press that finds the invitation gone', run( 'handle_cancel' ), 'redirect:https://example.test/institution-dashboard/?wpcpm_view=institution&wpcpm_page=people&' . $VIEW . '=' . $A . '#wpcpm-people' );
ck( 'saying so', flash_status( 1 ), 'invite-gone' );

// A member's address is what it always was, whatever they post.
reset_world();

$GLOBALS['uid'] = 7;
$_POST          = array( 'record' => $A, 'email' => 'sidekick@example.test' ) + $posted;
$_GET           = $posted;

ck( 'a member inviting someone comes back to the card, with no switcher argument', run( 'handle_invite' ), 'redirect:https://example.test/institution-dashboard/?wpcpm_view=institution&wpcpm_page=people#wpcpm-people' );
ck( 'having sent it', flash_status( 7 ), 'invite-sent' );

$mine  = newest_invite();
$_POST = array( 'invite' => $mine ) + $posted;
ck( 'and so do Resend', run( 'handle_resend' ), 'redirect:https://example.test/institution-dashboard/?wpcpm_view=institution&wpcpm_page=people#wpcpm-people' );

$_POST = array( 'invite' => $mine ) + $posted;
ck( 'and Cancel', run( 'handle_cancel' ), 'redirect:https://example.test/institution-dashboard/?wpcpm_view=institution&wpcpm_page=people#wpcpm-people' );

// Task 28, W2: Resend's two refusals (the day's sends spent, a mail the site could not hand over) are a row's outcome, said
// over the rows: the press lands on the card, not on Invite a colleague, and the flash says a row's press left it.
$_POST  = array( 'record' => $A, 'email' => 'resend-refused@example.test' ) + $posted;
run( 'handle_invite' );
$w2_row = newest_invite();
$_POST  = array( 'invite' => $w2_row ) + $posted;
$GLOBALS['mail_ok'] = false;
$w2_unsent = run( 'handle_resend' );
$GLOBALS['mail_ok'] = true;
$w2_unsent_flash = flash( 7 );
for ( $w2 = 0; $w2 < 6; $w2++ ) {
	WPCPM_Ceiling::claim( 'invite:' . $A . ':7', 5, DAY_IN_SECONDS );
}
$_POST = array( 'invite' => $w2_row ) + $posted;
$w2_ceiling = run( 'handle_resend' );
$w2_ceiling_flash = flash( 7 );
ck( 'Resend refused, by a mail not handed over and by the day\'s sends, lands on the card, not on the invite form', array( $w2_unsent, $w2_ceiling ), array_fill( 0, 2, 'redirect:https://example.test/institution-dashboard/?wpcpm_view=institution&wpcpm_page=people#wpcpm-people' ) );
ck( 'and each flash says a row\'s press left it', array( $w2_unsent_flash['status'] ?? '', $w2_unsent_flash['from'] ?? '', $w2_ceiling_flash['status'] ?? '', $w2_ceiling_flash['from'] ?? '' ), array( 'invite-unsent', 'row', 'invite-ceiling', 'row' ) );

$_POST = array();
$_GET  = array();

echo "\n=== A program manager passes, and a lost record stops an acceptance ===\n";

reset_world();

invite_as( 7, $A, 'backstop@example.test' );
$managed = newest_invite();

press( 1, 'handle_cancel', $managed );

ck( 'a program manager may cancel any institution\'s invitation', pmeta( $managed, '_wpcpm_inv_state' ), 'cancelled' );
ck( 'and the row says it was the manager ground', last_entry( $A )['ground'], 'manager' );

reset_world();

invite_as( 7, $A, 'orphan@example.test' );
$token = token_from_mail();
$rows  = $GLOBALS['index'];
unset( $GLOBALS['index'][ $A ] );

$lost = accept_as( 0, $token );

ck( 'an institution the index has lost cannot be joined', has( $lost, 'wp_die:That invitation cannot be used' ), true );
ck( 'and no account was made for somebody with nothing to see', get_user_by( 'email', 'orphan@example.test' ) instanceof WP_User, false );

$GLOBALS['index'] = $rows;

echo "\n=== When the mail does not go out, the invitation is still there to resend ===\n";

reset_world();

$GLOBALS['mail_ok'] = false;
invite_as( 7, $A, 'unreachable@example.test' );
$GLOBALS['mail_ok'] = true;

ck( 'the member is told the message did not go', flash_status( 7 ), 'invite-unsent' );
ck( 'and the invitation is waiting, so Resend is the way out', count( WPCPM_Institution_Invite::pending_for( $A ) ), 1 );

ck( 'facts about a post that is not an invitation are nothing at all', WPCPM_Institution_Invite::facts( 999999 ), array() );

WPCPM_Institution_Invite::delete_all();

ck( 'uninstall removes every invitation', invite_count(), 0 );

/* ---- the jobs nobody presses --------------------------------------------- */

echo "\n=== Expiry, retention, and the two rules that cancel by themselves ===\n";

reset_world();

$fresh = seed_invite( $A, 'fresh@example.test', 7, time() - DAY_IN_SECONDS );
$stale = seed_invite( $A, 'stale@example.test', 7, time() - ( 15 * DAY_IN_SECONDS ) );

ck( 'the job closes the one that ran out', WPCPM_Institution_Invite::expire(), 1 );
ck( 'and leaves the one that has not', array( pmeta( $fresh, '_wpcpm_inv_state' ), pmeta( $stale, '_wpcpm_inv_state' ) ), array( 'pending', 'expired' ) );
ck( 'the expiry is in the log', last_entry( $A )['kind'], 'invite_expired' );
ck( 'and running it again changes nothing', WPCPM_Institution_Invite::expire(), 0 );

// Retention: the address goes, the audit row stays, and the thirty days run from the day the
// row settled rather than from the day it was written. The two are the same day for an
// invitation that runs its fourteen out, and a month apart for one canceled long after it
// was sent - which is why `settle()` stamps the moment and this reads the stamp.
ck( 'settling stamped the moment', pmeta( $stale, '_wpcpm_inv_settled' ) > 0, true );

// Sent forty days ago and settled last night. Measured from the post date it is a month past
// the window; measured from the moment it settled it has a month to run.
$late                                     = seed_invite( $A, 'late@example.test', 7, time() - ( 40 * DAY_IN_SECONDS ) );
$GLOBALS['posts'][ $late ]->post_date_gmt = gmdate( 'Y-m-d H:i:s', time() - ( 40 * DAY_IN_SECONDS ) );

WPCPM_Institution_Invite::expire();

ck( 'a row that settled last night is kept, however old the invitation was', array(
	isset( $GLOBALS['posts'][ $late ] ),
	pmeta( $late, '_wpcpm_inv_state' ),
), array( true, 'expired' ) );

// The same two rows, thirty-one days after they settled.
update_post_meta( $late, '_wpcpm_inv_settled', time() - ( 31 * DAY_IN_SECONDS ) );
update_post_meta( $stale, '_wpcpm_inv_settled', time() - ( 31 * DAY_IN_SECONDS ) );
WPCPM_Institution_Invite::expire();

ck( 'a settled row past the retention window is deleted', array( isset( $GLOBALS['posts'][ $stale ] ), isset( $GLOBALS['posts'][ $late ] ) ), array( false, false ) );
ck( 'the fresh one is kept', isset( $GLOBALS['posts'][ $fresh ] ), true );
ck( 'and the log still says what happened', in_array( 'invite_expired', audit_kinds( $A ), true ), true );

// A row settled by a version that did not stamp the moment. Its window starts at the sweep
// that first saw it: guessing one from the post date is the defect the stamp exists to fix.
$legacy                                     = seed_invite( $A, 'legacy@example.test', 7, time() - ( 40 * DAY_IN_SECONDS ) );
$GLOBALS['posts'][ $legacy ]->post_date_gmt = gmdate( 'Y-m-d H:i:s', time() - ( 90 * DAY_IN_SECONDS ) );
update_post_meta( $legacy, '_wpcpm_inv_state', 'cancelled' );

WPCPM_Institution_Invite::expire();

ck( 'an unstamped settled row is stamped and kept rather than guessed at', array(
	isset( $GLOBALS['posts'][ $legacy ] ),
	pmeta( $legacy, '_wpcpm_inv_settled' ) > 0,
), array( true, true ) );

// The two rules that cancel by themselves, reached the way the site reaches them: through
// `WPCPM_Institution_Members::detach()`, which a Remove press, a Leave press and the sync's
// revoke phase all call. Until 1.123.26 the two steps in `detach()` were empty stubs while the
// methods below them existed, so a removed member's links kept working for fourteen days and
// a suite that called the methods directly stayed green.
function cancelled_by_rule( $record ) {
	$rows = array();
	foreach ( WPCPM_Institution_Audit::entries_for( $record ) as $entry ) {
		if ( 'invite_cancelled' === $entry['kind'] && 'system' === $entry['ground'] ) { $rows[] = $entry; }
	}
	return $rows;
}

reset_world();

$by_anna    = seed_invite( $A, 'one@example.test', 7, time() );
$by_bob     = seed_invite( $A, 'two@example.test', 8, time() );
$by_admin   = seed_invite( $A, 'four@example.test', 1, time() );
$by_cleo    = seed_invite( $B, 'three@example.test', 9, time() );
$by_admin_b = seed_invite( $B, 'five@example.test', 1, time() );

ck( 'removing a member goes through', WPCPM_Institution_Members::detach( 7, 'removed', 1 ), true );
ck( 'a member losing their membership cancels the invitations they sent', pmeta( $by_anna, '_wpcpm_inv_state' ), 'cancelled' );
ck( 'and not their colleague\'s, nor an Administrator\'s', array( pmeta( $by_bob, '_wpcpm_inv_state' ), pmeta( $by_admin, '_wpcpm_inv_state' ) ), array( 'pending', 'pending' ) );
ck( 'and its link is dead, its token forgotten', pmeta( $by_anna, '_wpcpm_inv_token' ), '' );
ck( 'the cancellation is recorded as the site\'s own act', count( cancelled_by_rule( $A ) ), 1 );

// B has one member, so her leaving is the last-member rule.
ck( 'the other institution has one member', count( WPCPM_Institution_Members::members_of( $B ) ), 1 );
ck( 'the last member leaving goes through', WPCPM_Institution_Members::detach( 9, 'left', 9 ), true );
ck( 'the last member leaving cancels every invitation that institution had waiting, an Administrator\'s too', array(
	pmeta( $by_cleo, '_wpcpm_inv_state' ),
	pmeta( $by_admin_b, '_wpcpm_inv_state' ),
	WPCPM_Institution_Invite::pending_for( $B ),
), array( 'cancelled', 'cancelled', array() ) );
ck( 'and leaves another institution\'s alone', array( pmeta( $by_bob, '_wpcpm_inv_state' ), count( WPCPM_Institution_Invite::pending_for( $A ) ) ), array( 'pending', 2 ) );
ck( 'each one is recorded as the site\'s own act', count( cancelled_by_rule( $B ) ), 2 );

// Back to the members the rest of the suite expects.
WPCPM_Institution_Members::attach( 7, $A, 'manager', 1 );
WPCPM_Institution_Members::attach( 9, $B, 'manager', 1 );

echo "\n=== An invitation from somebody who no longer vouches for it is refused ===\n";

// An invitation sent before 1.123.26 by a member removed before it: `detach()` canceled
// nothing then, so the row is still pending with a live token. The membership is ended here
// the way 1.123.25 ended it, by the meta alone, so nothing has canceled the invitation.
reset_world();

invite_as( 7, $A, 'orphaned@example.test' );
$orphan       = newest_invite();
$orphan_token = token_from_mail();

update_user_meta( 7, WPCPM_Institution_Members::META_RECORD_ID_WAS, $A );
delete_user_meta( 7, WPCPM_Institution_Members::META_RECORD_ID );
update_user_meta( 7, WPCPM_Institution_Members::META_ACTIVE, 0 );

$members_left = count( WPCPM_Institution_Members::members_of( $A ) );
$asked_orphan = ask_as( 0, $orphan_token );

ck( 'the link refuses it with the one sentence', $asked_orphan, $unknown );
ck( 'and the link writes nothing, so it is still pending until the button or the night', pmeta( $orphan, '_wpcpm_inv_state' ), 'pending' );

$pressed_orphan = accept_as( 0, $orphan_token );

ck( 'the button refuses it with the same sentence', $pressed_orphan, $unknown );
ck( 'and marks it cancelled', array( pmeta( $orphan, '_wpcpm_inv_state' ), pmeta( $orphan, '_wpcpm_inv_token' ) ), array( 'cancelled', '' ) );
ck( 'recorded as the site\'s own act', array( last_entry( $A )['kind'], last_entry( $A )['ground'] ), array( 'invite_cancelled', 'system' ) );
ck( 'and nobody was let in', array(
	get_user_by( 'email', 'orphaned@example.test' ) instanceof WP_User,
	count( WPCPM_Institution_Members::members_of( $A ) ),
), array( false, $members_left ) );

// Back as a member: an invitation from a current member is accepted, as before.
WPCPM_Institution_Members::attach( 7, $A, 'manager', 1 );

invite_as( 7, $A, 'vouched@example.test' );
accept_as( 0, token_from_mail() );

ck( 'an invitation from a current member is still accepted', WPCPM_Institution_Members::institution_of( get_user_by( 'email', 'vouched@example.test' ) ), $A );

// And one from an Administrator, who is a member of no institution and may invite to any.
invite_as( 1, $A, 'byadmin@example.test' );
$admin_end = accept_as( 0, token_from_mail() );

ck( 'an invitation from an Administrator is still accepted', array(
	$admin_end,
	WPCPM_Institution_Members::institution_of( get_user_by( 'email', 'byadmin@example.test' ) ),
), array( $bare_back, $A ) );

// An Administrator who has since lost the program's capability vouches for nobody either.
invite_as( 1, $A, 'formeradmin@example.test' );
$former_token     = token_from_mail();
$GLOBALS['manage'] = array();

ck( 'one from an account that can no longer manage the program is refused', accept_as( 0, $former_token ), $unknown );

$GLOBALS['manage'] = array( 1 );

// Send again is the other way a link reaches a mailbox: a colleague pressing it on an invitation
// whose sender has since been removed would mail a fresh link for a vouch nobody stands behind.
// It is canceled instead, as the site's own act, and nothing is sent.
reset_world();

invite_as( 8, $A, 'unvouched@example.test' );
$unvouched = newest_invite();

update_user_meta( 8, WPCPM_Institution_Members::META_RECORD_ID_WAS, $A );
delete_user_meta( 8, WPCPM_Institution_Members::META_RECORD_ID );
update_user_meta( 8, WPCPM_Institution_Members::META_ACTIVE, 0 );

$GLOBALS['sent'] = array();
$resent_end      = press( 7, 'handle_resend', $unvouched );

ck( 'Send again on an invitation whose sender no longer vouches sends nothing and says it is no longer waiting', array(
	$resent_end,
	flash_status( 7 ),
	count( $GLOBALS['sent'] ),
), array( 'redirect:https://example.test/institution-dashboard/?wpcpm_view=institution&wpcpm_page=people#wpcpm-people', 'invite-gone', 0 ) );
ck( 'and the invitation is cancelled, its token forgotten, as the site\'s own act', array(
	pmeta( $unvouched, '_wpcpm_inv_state' ),
	pmeta( $unvouched, '_wpcpm_inv_token' ),
	last_entry( $A )['kind'],
	last_entry( $A )['ground'],
), array( 'cancelled', '', 'invite_cancelled', 'system' ) );
ck( 'and no send of the day was used up', WPCPM_Ceiling::count( 'invite:' . $A . ':7', DAY_IN_SECONDS ), 0 );

WPCPM_Institution_Members::attach( 8, $A, 'provisioned', 0 );

// A membership ends at one institution, and so do the invitations it vouched for there: an account
// promoted to Administrator after it was attached may have invited people to other institutions as
// an Administrator, and those still stand.
reset_world();

$own_school   = seed_invite( $A, 'mine@example.test', 7, time() );
$other_school = seed_invite( $B, 'elsewhere@example.test', 7, time() );

WPCPM_Institution_Members::detach( 7, 'removed', 1 );

ck( 'removing a member cancels what they sent to that institution, and not what they sent to another', array(
	pmeta( $own_school, '_wpcpm_inv_state' ),
	pmeta( $other_school, '_wpcpm_inv_state' ),
), array( 'cancelled', 'pending' ) );

WPCPM_Institution_Members::attach( 7, $A, 'manager', 1 );

/* ---- what is drawn -------------------------------------------------------- */

echo "\n=== The form is drawn for a member, and for nobody else ===\n";

reset_world();

function render_form_as( $uid, $record, $origin = '' ) {
	$GLOBALS['uid'] = (int) $uid;
	ob_start();
	WPCPM_Institution_Invite::render_form( $record, $origin );
	return (string) ob_get_clean();
}
function render_pending_as( $uid, $record ) {
	$GLOBALS['uid'] = (int) $uid;
	ob_start();
	WPCPM_Institution_Invite::render_pending( $record );
	return (string) ob_get_clean();
}

$form = render_form_as( 7, $A );

ck( 'the member gets a form', array( has( $form, 'name="action" value="wpcpm_invite_member"' ), has( $form, 'name="email"' ) ), array( true, true ) );
ck( 'with the nonce keyed to the institution', has( $form, 'value="nonce-wpcpm_invite_member_' . $A . '"' ), true );
ck( 'and the record it is for', has( $form, 'name="record" value="' . $A . '"' ), true );
ck( 'it says how long an invitation lasts and how many may wait', array( has( $form, '14 days' ), has( $form, '10 invitations' ) ), array( true, true ) );
ck( 'no origin flag on the dashboard', has( $form, 'wpcpm_from' ), false );
ck( 'and one on the manager screen', has( render_form_as( 1, $A, 'admin' ), 'name="wpcpm_from" value="admin"' ), true );
ck( 'a member of another institution is drawn nothing at all', render_form_as( 9, $A ), '' );
ck( 'and a record that is not one draws nothing', render_form_as( 7, 'not-a-record' ), '' );

invite_as( 7, $A, 'anna at example' );
$refused_invite      = flash_status( 7 );
$GLOBALS['users'][30] = new WP_User( 30, 'Anna Kowalska', 'anna@example.test', array( 'subscriber' ) );
$GLOBALS['umeta'][30] = $GLOBALS['umeta'][7];
$again                = render_form_as( 30, $A );
$GLOBALS['users'][31] = new WP_User( 31, 'Anna Kowalska', 'anna@example.test', array( 'subscriber' ) );
$GLOBALS['umeta'][31] = $GLOBALS['umeta'][30];
ck( 'once: the next drawing is the empty form', has( render_form_as( 31, $A ), 'value="anna at example"' ), false );
unset( $GLOBALS['users'][30], $GLOBALS['users'][31], $GLOBALS['umeta'][30], $GLOBALS['umeta'][31] );
unset( $GLOBALS['umeta'][7][ WPCPM_Flash::META ] );

// The gate is the policy's, and it closes this card with everything else.
$GLOBALS['settled'] = array( $B );
ck( 'an institution whose agreement is not settled cannot invite anybody', render_form_as( 7, $A ), '' );
$GLOBALS['settled'] = array( $A, $B );

ck( 'nothing is drawn when nothing is waiting', render_pending_as( 7, $A ), '' );

seed_invite( $A, 'waiting@example.test', 7, time() );
$list = render_pending_as( 7, $A );

ck( 'a waiting invitation is listed with its address', has( $list, 'waiting@example.test' ), true );
ck( 'with Cancel and Resend, each keyed to the invitation', array(
	has( $list, 'value="wpcpm_cancel_invite"' ),
	has( $list, 'value="wpcpm_resend_invite"' ),
	has( $list, 'nonce-wpcpm_cancel_invite_' . newest_invite() ),
), array( true, true, true ) );
ck( 'no token is ever rendered', has( $list, 'inv_token' ), false );
ck( 'and a stranger is drawn nothing', render_pending_as( 9, $A ), '' );

// The dates in "Invited by ... on ..., good until ..." are the site's, the way every other date
// on the dashboard is, and never the year-month-day a database writes.
reset_world();
$sent = time() - ( 2 * DAY_IN_SECONDS );
seed_invite( $A, 'dated@example.test', 7, $sent );
$list = render_pending_as( 7, $A );
$long = static function ( $t ) { return gmdate( 'F j, Y', $t ); };
$iso  = static function ( $t ) { return gmdate( 'Y-m-d', $t ); };

ck( 'and prints neither as year-month-day', array( has( $list, $iso( $sent ) ), has( $list, $iso( $sent + ( 14 * DAY_IN_SECONDS ) ) ) ), array( false, false ) );

$GLOBALS['opts']['date_format'] = 'd/m/Y';
ck( 'a site with another format reads its own', has( strip_tags( render_pending_as( 7, $A ) ), ' on ' . gmdate( 'd/m/Y', $sent ) . ', good until ' . gmdate( 'd/m/Y', $sent + ( 14 * DAY_IN_SECONDS ) ) . '.' ), true );
$GLOBALS['opts']['date_format'] = 'F j, Y';

echo "\n=== The outcome is printed on the card it happened to ===\n";

WPCPM_Flash::set( WPCPM_Institution_Invite::FLASH, array( 'status' => 'invite-sent', 'detail' => 'colleague@example.test', 'record' => $A ), 20 );
$GLOBALS['uid'] = 20;

ob_start();
WPCPM_Institution_Invite::render_message( $B );
$elsewhere = (string) ob_get_clean();

ob_start();
WPCPM_Institution_Invite::render_message( $A );
$here = (string) ob_get_clean();

ck( 'another institution\'s card prints nothing', $elsewhere, '' );
ck( 'and this one prints the message with the address', array( has( $here, 'on its way' ), has( $here, 'colleague@example.test' ) ), array( true, true ) );

/* ---- the Tutor level (Institutions release 1) ----------------------------- */

echo "\n=== The invitation chooses a level ===\n";

reset_world();

$GLOBALS['umeta'][7][ WPCPM_Flash::META ] = array();
$form = render_form_as( 7, $A );

ck( 'the radios sit before the button, so the choice is made before the press', before( $form, 'name="level" value="tutor"', 'Send invitation' ), true );

function invite_level_as( $uid, $record, $email, $level ) {
	$GLOBALS['uid'] = (int) $uid;
	$_POST          = array( 'record' => $record, 'email' => $email, 'level' => $level );
	return run( 'handle_invite' );
}

// A refused press gives the choice back as it was made: Tutor stays ticked after a mistyped address.
invite_level_as( 7, $A, 'not an address', 'tutor' );
// A fresh account holding the same meta, since the real flash reads a channel once per account and request.
$GLOBALS['users'][43] = new WP_User( 43, 'Anna Kowalska', 'anna@example.test', array( 'subscriber' ) );
$GLOBALS['umeta'][43] = $GLOBALS['umeta'][7];
$redrawn = render_form_as( 43, $A );
invite_level_as( 7, $A, 'not an address', 'owner' );
$GLOBALS['users'][44] = new WP_User( 44, 'Anna Kowalska', 'anna@example.test', array( 'subscriber' ) );
$GLOBALS['umeta'][44] = $GLOBALS['umeta'][7];
$again = render_form_as( 44, $A );
unset( $GLOBALS['users'][43], $GLOBALS['users'][44], $GLOBALS['umeta'][43], $GLOBALS['umeta'][44] );
unset( $GLOBALS['umeta'][7][ WPCPM_Flash::META ] );

$before_posts = invite_count();
$before_mails = count( $GLOBALS['sent'] );
invite_level_as( 7, $A, 'tutor@example.test', 'owner' );
ck( 'a level that is neither is refused by name, in its sentence', array( flash_status( 7 ), WPCPM_Institution_Invite::messages()['invite-bad-level'] ), array( 'invite-bad-level', array( 'error', 'Nothing was sent. Choose Representative or Tutor.' ) ) );
ck( 'and nothing was stored or mailed', array( invite_count(), count( $GLOBALS['sent'] ) ), array( $before_posts, $before_mails ) );
invite_level_as( 7, $A, 'tutor@example.test', '' );
ck( 'nor is an empty level taken for a representative', array( flash_status( 7 ), invite_count(), count( $GLOBALS['sent'] ) ), array( 'invite-bad-level', $before_posts, $before_mails ) );
$GLOBALS['opts'] = array_filter( $GLOBALS['opts'], function ( $k ) { return 0 !== strpos( (string) $k, WPCPM_Ceiling::PREFIX ); }, ARRAY_FILTER_USE_KEY );

invite_level_as( 7, $A, 'Tutor@Example.test', 'tutor' );
$tutor_post = newest_invite();
$mail       = last_mail();
ck( 'a tutor invitation stores the level', array( flash_status( 7 ), pmeta( $tutor_post, '_wpcpm_inv_level' ), WPCPM_Institution_Invite::META_LEVEL ), array( 'invite-sent', 'tutor', '_wpcpm_inv_level' ) );
ck( 'and is mailed under its own id, with its sentence', array( $mail['context'], has( $mail['mail']['body'], 'You are invited as a tutor: you can see the institution\'s students, their Student Report Cards and its semester reports, and change nothing.' ), has( $mail['mail']['body'], 'invited as a representative' ), has( $mail['mail']['body'], 'Anna Kowalska' ) ), array( 'institution-invite-tutor', true, false, true ) );
$tutor_token = token_from_mail();

invite_level_as( 7, $A, 'rep@example.test', 'representative' );
$rep_post  = newest_invite();
$rep_token = token_from_mail();
$mail      = last_mail();
ck( 'a representative invitation stores it, and is mailed as the invitation always was, with its sentence', array( pmeta( $rep_post, '_wpcpm_inv_level' ), $mail['context'], has( $mail['mail']['body'], 'You are invited as a representative: you can see and add the institution\'s students, invite colleagues and correct its details.' ) ), array( 'representative', 'institution-invite', true ) );

$tutor_page = ask_as( 0, $tutor_token );
$rep_page   = ask_as( 0, $rep_token );
ck( 'the accept page for a tutor says nothing about removing anybody, since a tutor changes nothing', array( has( $tutor_page, 'Accepting adds you as a member' ), has( $tutor_page, 'remove anybody' ), has( $tutor_page, 'you will see the same students they do' ) ), array( true, false, true ) );
ck( 'the accept page for a representative keeps its sentence', has( $rep_page, 'you will see the same students they do, and you can remove anybody, including them.' ), true );

invite_as( 7, $A, 'old-form@example.test' );
$mail = last_mail();
ck( 'a form posted with no level (one drawn before this release) is a representative\'s', array( pmeta( newest_invite(), '_wpcpm_inv_level' ), $mail['context'] ), array( 'representative', 'institution-invite' ) );

$no_name = seed_invite( $A, 'resend-me@example.test', 7, time() );
update_post_meta( $no_name, WPCPM_Institution_Invite::META_LEVEL, 'tutor' );
$GLOBALS['users'][7]->display_name = '';
press( 7, 'handle_resend', $no_name );
$mail = last_mail();
$GLOBALS['users'][7]->display_name = 'Anna Kowalska';
ck( 'a resent tutor invitation keeps its level, and with nobody to name it is the tutor id with no sender', array( flash_status( 7 ), $mail['context'], has( $mail['mail']['body'], 'You are invited as a tutor' ), pmeta( $no_name, '_wpcpm_inv_level' ) ), array( 'invite-resent', 'institution-invite-tutor-no-sender', true, 'tutor' ) );

echo "\n=== Accepting attaches at the invitation's level ===\n";

$GLOBALS['users'][ 40 ] = new WP_User( 40, 'Tess Tutor', 'tutor@example.test', array( 'subscriber' ) );
ck( 'the tutor presses Accept', accept_as( 40, $tutor_token ), $joined_back );
ck( 'and is attached at the tutor level, to the invitation\'s institution', array( WPCPM_Institution_Members::institution_of( 40 ), WPCPM_Institution_Members::level_of( 40 ) ), array( $A, 'tutor' ) );
ck( 'accepting a Tutor invitation lists the account\'s address under its display name', WPCPM_Institution_Tutors::list_for( $A ), array( array( 'name' => 'Tess Tutor', 'email' => 'tutor@example.test' ) ) );
$added = array_values( array_filter( WPCPM_Institution_Audit::entries_for( $A ), function ( $e ) { return 'member_added' === $e['kind'] && '40' === (string) $e['subject']; } ) );
ck( 'the member_added row carries the level and names the invitation', array( $added[0]['data']['level'] ?? null, $added[0]['data']['invite'] ?? null, $added[0]['data']['how'] ?? null ), array( 'tutor', $tutor_post, 'invited' ) );

invite_as( 7, $A, 'old-invite@example.test' );
$legacy       = newest_invite();
$legacy_token = token_from_mail();
unset( $GLOBALS['pmeta'][ $legacy ]['_wpcpm_inv_level'] );
$GLOBALS['users'][41] = new WP_User( 41, 'Ora Old', 'old-invite@example.test', array( 'subscriber' ) );
ck( 'an invitation stored before this release has no level meta', pmeta( $legacy, '_wpcpm_inv_level' ), null );
ck( 'and attaches as a representative, as every invitation did', array( accept_as( 41, $legacy_token ), WPCPM_Institution_Members::institution_of( 41 ), WPCPM_Institution_Members::level_of( 41 ) ), array( $joined_back, $A, 'representative' ) );

$GLOBALS['users'][42] = new WP_User( 42, 'Ria Rep', 'rep@example.test', array( 'subscriber' ) );
ck( 'a representative invitation attaches a representative', array( accept_as( 42, $rep_token ), WPCPM_Institution_Members::level_of( 42 ) ), array( $joined_back, 'representative' ) );
ck( 'and neither a representative\'s acceptance nor an invitation from before the levels adds anybody to the tutors', WPCPM_Institution_Tutors::names( $A ), array( 'Tess Tutor' ) );
ck( 'the tutor\'s add is one row of history, on the system ground', array_map( function ( $e ) { return array( $e['kind'], $e['ground'], $e['data']['email'] ); }, array_values( array_filter( WPCPM_Institution_Audit::entries_for( $A ), function ( $e ) { return 'tutor_added' === $e['kind']; } ) ) ), array( array( 'tutor_added', 'system', 'tutor@example.test' ) ) );

echo "\n=== A tutor's hand-made posts to the invitation handlers are refused, and nothing is written ===\n";

// Tess (40) is now a tutor of A, a settled institution. Every post carries a valid nonce, which this
// suite's stub always grants: what refuses is the policy.
$GLOBALS['sent'] = array();
$posts_before    = invite_count();
$victim          = seed_invite( $A, 'victim@example.test', 7, time() );
$meta_before     = serialize( $GLOBALS['pmeta'] );
$opts_before     = serialize( $GLOBALS['opts'] );
$refusal         = 'wp_die:' . WPCPM_Institution_Policy::refusal()->get_error_message();

$posts_before = invite_count();
$meta_before  = serialize( $GLOBALS['pmeta'] );
$opts_before  = serialize( $GLOBALS['opts'] );

ck( 'a tutor\'s invite is refused with the one refusal', invite_level_as( 40, $A, 'friend@example.test', 'tutor' ), $refusal );
ck( 'and a tutor posting a representative invitation too', invite_level_as( 40, $A, 'friend@example.test', 'representative' ), $refusal );
ck( 'a tutor\'s cancel is refused', press( 40, 'handle_cancel', $victim ), $refusal );
ck( 'a tutor\'s resend is refused', press( 40, 'handle_resend', $victim ), $refusal );
ck( 'nothing was written: no post, no meta, no option (the ceiling is an option), no mail', array( invite_count(), serialize( $GLOBALS['pmeta'] ) === $meta_before, serialize( $GLOBALS['opts'] ) === $opts_before, $GLOBALS['sent'] ), array( $posts_before, true, true, array() ) );
ck( 'the invitation is still pending', pmeta( $victim, '_wpcpm_inv_state' ), 'pending' );
ck( 'and a tutor is drawn no invitation form and no waiting list', array( render_form_as( 40, $A ), render_pending_as( 40, $A ) ), array( '', '' ) );

echo "\n=== Only a representative vouches for an invitation ===\n";

// An invitation sent by an account that is now a tutor (it was removed, then invited back as one) is not
// one a tutor stands behind: the link is refused, and canceled when it is pressed.
reset_world();
invite_as( 7, $A, 'vouch@example.test' );
$vouch_post  = newest_invite();
$vouch_token = token_from_mail();
update_post_meta( $vouch_post, WPCPM_Institution_Invite::META_ACTOR, 40 );
ck( 'a link whose sender is a tutor is refused on the page', has( ask_as( 0, $vouch_token ), 'wp_die:That invitation cannot be used' ), true );
ck( 'and on the press, where it is canceled and nobody joins', array( has( accept_as( 0, $vouch_token ), 'wp_die:That invitation cannot be used' ), pmeta( $vouch_post, '_wpcpm_inv_state' ) ), array( true, 'cancelled' ) );
invite_as( 7, $A, 'vouch2@example.test' );
ck( 'while a representative\'s still stands', has( ask_as( 0, token_from_mail() ), 'wp_die' ), false );

/* ---- the shape of the file ------------------------------------------------ */

echo "\n=== The handlers, the hooks and the order ===\n";

$src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-invite.php' );

$GLOBALS['hooks'] = array();
WPCPM_Institution_Invite::init();

ck( 'the four handlers, the accept arm for a signed-out visitor, and the cron', $GLOBALS['hooks'], array(
	'init',
	'admin_post_wpcpm_invite_member',
	'admin_post_wpcpm_accept_invite',
	'admin_post_nopriv_wpcpm_accept_invite',
	'admin_post_wpcpm_cancel_invite',
	'admin_post_wpcpm_resend_invite',
	'wpcpm_invite_expire',
) );

$init = method_body( $src, 'init' );

ck( 'accept is the only action a signed-out request may reach', array(
	substr_count( $init, "'admin_post_nopriv_'" ),
	has( $init, "'admin_post_nopriv_' . self::ACTION_ACCEPT" ),
), array( 1, true ) );
ck( 'the cron is hooked here and not scheduled here', array( has( $init, 'self::CRON_EXPIRE' ), has( $src, 'wp_schedule_event' ) ), array( true, false ) );

$invite = method_body( $src, 'handle_invite' );

ck( 'the invite handler checks the nonce before it decides', before( $invite, 'check_admin_referer', 'WPCPM_Institution_Policy::decide' ), true );
ck( 'and decides before it claims a send', before( $invite, 'WPCPM_Institution_Policy::decide', 'WPCPM_Ceiling::claim' ), true );
ck( 'and claims a send before it writes or mails anything', array(
	before( $invite, 'WPCPM_Ceiling::claim', 'self::create(' ),
	before( $invite, 'WPCPM_Ceiling::claim', 'self::mail_invite(' ),
), array( true, true ) );

$shared = method_body( $src, 'decide_on_invite' );

ck( 'cancel and resend share one nonce-then-decide, keyed to the invitation', array(
	before( $shared, 'check_admin_referer', 'WPCPM_Institution_Policy::decide' ),
	has( $shared, 'subject_post( $post, self::META_INSTITUTION )' ),
), array( true, true ) );
ck( 'and neither reads the institution off the form', preg_match( '/posted_text\(\s*\'record\'/', $shared ), 0 );

$route   = (string) method_body( $src, 'handle_accept' );
$asks    = (string) method_body( $src, 'accept_page' ) . (string) method_body( $src, 'confirm_document' );
$accepts = (string) method_body( $src, 'accept_invitation' );

ck( 'the handler sends a POST to the acceptance and everything else to the page', array(
	before( $route, 'self::is_post()', 'self::accept_invitation()' ),
	before( $route, 'self::accept_invitation()', 'self::accept_page()' ),
), array( true, true ) );
ck( 'the page the link lands on writes nothing at all', array(
	has( $asks, 'attach(' ),
	has( $asks, 'account_for(' ),
	has( $asks, 'settle(' ),
	has( $asks, 'update_post_meta(' ),
	has( $asks, 'wp_insert_post(' ),
	has( $asks, 'wp_insert_user(' ),
), array( false, false, false, false, false, false ) );
ck( 'and the state change has exactly one call site, on the POST arm', array(
	substr_count( $src, 'self::complete_accept(' ),
	has( $accepts, 'self::complete_accept(' ),
), array( 1, true ) );
ck( 'the acceptance checks its nonce before it looks a token up', before( $accepts, 'self::nonce_ok(', 'self::invitation_for(' ), true );
ck( 'nothing on the accept path reads an institution off the request', preg_match(
	'/(posted_text|posted_key|posted_id|text|key|id)\(\s*\'record\'/',
	$route . $asks . $accepts . (string) method_body( $src, 'complete_accept' )
), 0 );
ck( 'no institution ID is compared with === in the class', preg_match( '/wpcpm_(student_)?institution(_record_id)?[^;]*===/', $src ), 0 );
ck( 'the refusal on the accept path is written once', substr_count( $src, 'That invitation cannot be used' ), 1 );

/* ---- Stage B, Task 20: the invite form and the waiting list on the shared parts ---------------------------------- */

echo "\n=== Stage B (Task 20): the invite form and the waiting list on the shared parts ===\n";

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-card.php';
function wp_referer_field( $display = true ) { return ''; }
function sanitize_html_class( $c, $f = '' ) { $c = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); return '' === $c ? (string) $f : $c; }

/** A new request: what the flash read in the last one is forgotten, as a page load forgets it. */
function t20i_new_request() {
	$taken = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) {
		$taken->setAccessible( true );
	}
	$taken->setValue( null, array() );
}
/** One drawing by one reader, on the parts (the Institution Dashboard on) or under a named surface, a live list or none. */
function t20i_draw( callable $draw, $parts, $surface = null, $live = null ) {
	t20i_new_request();
	WPCPM_UI::set_live( $parts ? array( 'administrator', 'institution' ) : $live );
	if ( $parts || null !== $surface ) {
		WPCPM_UI::enter( $parts ? 'institution' : (string) $surface );
	}
	$html = (string) $draw();
	if ( $parts || null !== $surface ) {
		WPCPM_UI::leave();
	}
	WPCPM_UI::set_live( null );
	return $html;
}
/** What each form posts: its action, each hidden and ticked name=value, and the question its submit asks. */
function t20i_posts( $html ) {
	$out = array();
	preg_match_all( '#<form\b[^>]*\baction="([^"]*)"[^>]*>(.*?)</form>#s', (string) $html, $forms, PREG_SET_ORDER );
	foreach ( $forms as $form ) {
		preg_match_all( '#<input type="(?:hidden|email|radio)"[^>]*>#', $form[2], $inputs );
		$fields = array();
		foreach ( $inputs[0] as $input ) {
			if ( false !== strpos( $input, 'type="radio"' ) && false === strpos( $input, ' checked' ) ) {
				continue;
			}
			preg_match( '/name="([^"]*)"/', $input, $n );
			preg_match( '/value="([^"]*)"/', $input, $v );
			$fields[] = ( $n[1] ?? '' ) . '=' . ( $v[1] ?? '' );
		}
		preg_match( '/data-wpcpm-confirm="([^"]*)"/', $form[2], $q );
		$out[] = array( $form[1], $fields, $q[1] ?? '' );
	}
	return $out;
}

reset_world();
t20i_new_request();
invite_as( 7, $A, 't20-first@example.test' );
$t20i_sent = flash_status( 7 );
unset( $GLOBALS['umeta'][7][ WPCPM_Flash::META ] );
$t20i_form_new    = t20i_draw( static function () use ( $A ) { return render_form_as( 7, $A ); }, true );
$t20i_pending_new = t20i_draw( static function () use ( $A ) { return render_pending_as( 7, $A ); }, true );
// What the old form and list posted, read from the class at db850661 (the last commit that drew them) before they were
// deleted (Task 23); the invitation's ID is the one this run seeded (`newest_invite()`), not one read off the drawing.
$t20i_invite   = (string) newest_invite();
$t20i_form_old = array( array( 'https://example.test/wp-admin/admin-post.php', array( '_wpnonce=nonce-wpcpm_invite_member_' . $A, 'action=wpcpm_invite_member', 'record=' . $A, 'email=', 'level=representative' ), '' ) );
$t20i_pending_old = array(
	array( 'https://example.test/wp-admin/admin-post.php', array( '_wpnonce=nonce-wpcpm_resend_invite_' . $t20i_invite, 'action=wpcpm_resend_invite', 'invite=' . $t20i_invite ), '' ),
	array( 'https://example.test/wp-admin/admin-post.php', array( '_wpnonce=nonce-wpcpm_cancel_invite_' . $t20i_invite, 'action=wpcpm_cancel_invite', 'invite=' . $t20i_invite ), 'Cancel the invitation to t20-first@example.test? The link in their email stops working straight away.' ),
);

ck( 'the invite form posts what today\'s posts on the parts: the action, the institution, the address and the level ticked, no origin flag on the dashboard', array( $t20i_sent, t20i_posts( $t20i_form_new ), t20i_posts( $t20i_form_new ) === $t20i_form_old ), array( 'invite-sent', array( array( 'https://example.test/wp-admin/admin-post.php', array( '_wpnonce=nonce-wpcpm_invite_member_' . $A, 'action=wpcpm_invite_member', 'record=' . $A, 'email=', 'level=representative' ), '' ) ), true ) );
ck( 'in the parts\' inner fold "Invite a colleague", Email address Required with no placeholder, the paragraph under the button its intro, Send invitation the primary', array(
	has( $t20i_form_new, '<span class="wpcpm-ui-fold__title">Invite a colleague</span>' ),
	has( $t20i_form_new, '>Email address <span class="wpcpm-ui-field__need">Required</span></label>' ),
	has( $t20i_form_new, 'placeholder' ),
	before( $t20i_form_new, '<p class="wpcpm-ui-intro">They get one email', 'name="email"' ),
	has( $t20i_form_new, '<button type="submit" class="wpcpm-btn">Send invitation</button>' ),
), array( true, true, false, true, true ) );
ck( 'the waiting list posts what today\'s posts, Resend and Cancel invitation with today\'s question', array(
	t20i_posts( $t20i_pending_new ) === $t20i_pending_old,
	'' !== $t20i_invite,
	count( t20i_posts( $t20i_pending_new ) ),
	has( $t20i_pending_new, '>Cancel invitation<span class="screen-reader-text"> t20-first@example.test</span></button>' ),
	has( $t20i_pending_new, 'data-wpcpm-confirm="Cancel the invitation to t20-first@example.test? The link in their email stops working straight away."' ),
), array( true, true, 2, true, true ) );

// A refused address: its typing kept and its sentence under its box, on the parts as on today's form.
reset_world();
t20i_new_request();
unset( $GLOBALS['umeta'][7][ WPCPM_Flash::META ] );
invite_as( 7, $A, 'anna at example' );
$t20i_kept = $GLOBALS['umeta'][7][ WPCPM_Flash::META ] ?? array();
$t20i_refused_old = t20i_draw( static function () use ( $A ) { ob_start(); WPCPM_Institution_Invite::render_message( $A ); WPCPM_Institution_Invite::render_form( $A ); return ob_get_clean(); }, false );
$GLOBALS['umeta'][7][ WPCPM_Flash::META ] = $t20i_kept;
$t20i_refused_new = t20i_draw( static function () use ( $A ) { ob_start(); WPCPM_Institution_Invite::render_message( $A ); WPCPM_Institution_Invite::render_form( $A ); return ob_get_clean(); }, true );
ck( 'a refused invitation keeps its typing on both branches; on the parts the fold is open, the sentence is under Email address and tied to it, and the outcome is the shell\'s, a link to the box', array(
	has( $t20i_refused_old, 'value="anna at example"' ),
	has( $t20i_refused_new, 'value="anna at example"' ),
	has( $t20i_refused_new, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open id="wpcpm-people-invite">' ),
	has( $t20i_refused_new, 'aria-describedby="wpcpm-invite-email-' . $A . '-problem"' ),
	has( $t20i_refused_new, 'data-wpcpm-card-message><a href="#wpcpm-invite-email-' . $A . '">Nothing was sent. That is not an address an invitation can go to.</a></p>' ),
	has( $t20i_refused_old, '<p class="wpcpm-people__message is-error" role="status">Nothing was sent. That is not an address an invitation can go to.</p>' ),
), array( true, true, true, true, true, true ) );

// Task 22b: an address and a sender's name are plain words the sheet breaks, no `<wbr>` (`breakable()` is for a data
// table's cell).
reset_world();
t20i_new_request();
$t22b_address = 'abcdefgh1234@example.org';
$t22b_sender  = 'Exampleunbrokenpersonnamewithfortychars1';
$GLOBALS['users'][7]->display_name = $t22b_sender;
seed_invite( $A, $t22b_address, 7, time() - DAY_IN_SECONDS );
$t22b_pending = t20i_draw( static function () use ( $A ) { return render_pending_as( 7, $A ); }, true );
ck(
	'Task 22b: the waiting list prints a 24-character address and a 40-character sender whole, no `<wbr>`',
	array( strlen( $t22b_address ), strlen( $t22b_sender ), has( $t22b_pending, '>' . $t22b_address . '<' ), has( $t22b_pending, 'Invited by ' . $t22b_sender . ' on ' ), substr_count( $t22b_pending, '<wbr>' ) ),
	array( 24, 40, true, true, 0 )
);
$GLOBALS['users'][7]->display_name = 'Anna Kowalska';

// Fix round 1: the parts' forms pass the caller's origin on, as today's do; the card's own forms carry none.
$t20i_origin = static function () use ( $A ) {
	$GLOBALS['uid'] = 1;
	ob_start();
	WPCPM_Institution_Invite::render_form( $A, 'admin' );
	WPCPM_Institution_Invite::render_pending( $A, 'admin' );
	return (string) ob_get_clean();
};
$t20i_from = static function ( $html ) {
	return array_map( static function ( $form ) { return count( preg_grep( '/^wpcpm_from=admin$/', $form[1] ) ); }, t20i_posts( $html ) );
};
ck( 'a caller with an origin gets wpcpm_from in every form on both branches (the form, Resend, Cancel invitation); with none, no form carries it', array(
	$t20i_from( t20i_draw( $t20i_origin, false ) ),
	$t20i_from( t20i_draw( $t20i_origin, true ) ),
	$t20i_from( t20i_draw( static function () use ( $A ) { return render_form_as( 1, $A ) . render_pending_as( 1, $A ); }, true ) ),
), array( array( 1, 1, 1 ), array( 1, 1, 1 ), array( 0, 0, 0 ) ) );

$dashes = array();

foreach ( array(
	'includes/modules/class-wpcpm-institution-invite.php',
	'bin/test-institution-invite.php',
) as $rel ) {
	if ( preg_match( '/\x{2013}|\x{2014}/u', (string) file_get_contents( WPCPM_PLUGIN_DIR . $rel ) ) ) {
		$dashes[] = $rel;
	}
}

ck( 'no dash but the plain hyphen in either file', $dashes, array() );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
