<?php
/**
 * The mail layer and the calendar invitations.
 *
 * These assertions are here because every one of them stands for something that was
 * silently wrong or missing before, and none of it is visible from reading a template:
 * a message built outside the recipient's locale is in the wrong language and looks fine
 * in code; a cancellation with a fresh calendar UID adds an event rather than removing one;
 * a folded line that splits a multi-byte character produces a file some calendars refuse.
 *
 * Run from the plugin root:  php bin/test-mail.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opts']    = array();
$GLOBALS['umeta']   = array();
$GLOBALS['users']   = array();
$GLOBALS['mail']    = array();
$GLOBALS['cron']    = array();
$GLOBALS['locales'] = array();
$GLOBALS['uid']     = 0;
$GLOBALS['manage']  = array();
$GLOBALS['filters'] = array();

class WP_Error {
	private $data;
	private $code;
	private $message;
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
	public function get_error_message() { return (string) $this->message; }
}
class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $user_login = '', $roles = array();
	public function __construct( $id = 0, $name = '', $email = '', $roles = array() ) {
		$this->ID = $id; $this->display_name = $name; $this->user_email = $email;
		$this->user_login = strtolower( str_replace( ' ', '', $name ) ); $this->roles = $roles;
	}
	public function exists() { return $this->ID > 0; }
}
class WP_Post { public $ID = 0, $post_content = '', $post_type = '', $post_status = 'publish'; }

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url_raw( $u, $p = null ) {
	$u = trim( (string) $u );
	return preg_match( '#^https?://#i', $u ) ? $u : '';
}
/**
 * Core's `sanitize_text_field()`, as 7.1.2 writes it, because every subject goes through it and a
 * subject's words are what the checks read: a "<" with no ">" before the next "<" or the end is
 * escaped as `esc_html()` escapes it, an entity it finds kept (`wp_pre_kses_less_than()`); every tag
 * is stripped (`wp_strip_all_tags()`); every run of white space, CR and LF among it, is one space;
 * the ends are trimmed; and every percent octet is removed. A `strip_tags()` that writes no entity
 * and deletes a line break could not show a subject losing words to a "<3", nor gaining `&lt;`.
 * Left out: in the stretch it escapes, core also writes a typed-out numeric entity of fewer than
 * three digits with three (`&#62;` as `&#062;`), which no subject here holds.
 *
 * @param string $s What the builder handed over.
 * @return string
 */
function sanitize_text_field( $s ) {
	$s = (string) $s;

	if ( ! mb_check_encoding( $s, 'UTF-8' ) ) {
		return '';
	}

	if ( false !== strpos( $s, '<' ) ) {
		$s = preg_replace_callback(
			'%<[^>]*?((?=<)|>|$)%',
			function ( $m ) {
				return false === strpos( $m[0], '>' ) ? htmlspecialchars( $m[0], ENT_QUOTES, 'UTF-8', false ) : $m[0];
			},
			$s
		);
		$s = str_replace( "<\n", "&lt;\n", trim( strip_tags( preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $s ) ) ) );
	}

	$s     = trim( preg_replace( '/[\r\n\t ]+/', ' ', $s ) );
	$found = false;

	while ( preg_match( '/%[a-f0-9]{2}/i', $s, $m ) ) {
		$s     = str_replace( $m[0], '', $s );
		$found = true;
	}

	return $found ? trim( preg_replace( '/ +/', ' ', $s ) ) : $s;
}
function sanitize_textarea_field( $s ) { return trim( (string) $s ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_file_name( $n ) { return preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $n ); }
// Core's: the address when it is one, false otherwise.
function is_email( $s ) { return filter_var( (string) $s, FILTER_VALIDATE_EMAIL ) ? (string) $s : false; }
function wp_unslash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function wp_parse_args( $a, $d = array() ) { return array_merge( $d, (array) $a ); }
function wp_specialchars_decode( $s, $q = null ) { return html_entity_decode( (string) $s, ENT_QUOTES ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function network_home_url( $p = '' ) { return ( $GLOBALS['network_home'] ?? 'https://example.test' ) . $p; }
function get_bloginfo( $k = 'name' ) { return 'WordPress Education Dashboard'; }
function wp_login_url( $r = '' ) { return 'https://example.test/wp-login.php'; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
// This run's own folder (bin/stubs/temp-dir.php): the calendar files the mail path attaches are
// written in it, and whatever a check leaves there goes when the run ends.
function get_temp_dir() { return wpcpm_test_temp_dir(); }
function wp_mkdir_p( $d ) { return is_dir( $d ) || mkdir( $d, 0777, true ); }
function wp_generate_password( $l = 12, $s = true, $e = false ) { return substr( md5( (string) mt_rand() ), 0, (int) $l ); }
function wp_delete_file( $p ) { if ( file_exists( $p ) ) { unlink( $p ); } }
// Every read counted by its option, so a check can say which code asked for the queue; and every
// call that names an invitation lock kept, since the lock must go through none of them.
function lock_name_asked( $how, $k ) {
	if ( 0 === strpos( (string) $k, 'wpcpm_invite_lock_' ) ) {
		$GLOBALS['lock_option_api'][] = array( $how, $k );
	}
}
// This request's note of the options it knows are not there (`$GLOBALS['notoptions']`), as core keeps
// it in the object cache: `delete_option()` adds the name, `get_option()` reads it first and answers
// the default for a name in it, whatever the table holds since, and a write takes the name out.
$GLOBALS['notoptions'] = array();
function get_option( $k, $d = false ) {
	lock_name_asked( 'get', $k );
	$GLOBALS['option_reads'][ $k ] = ( $GLOBALS['option_reads'][ $k ] ?? 0 ) + 1;
	if ( isset( $GLOBALS['notoptions'][ $k ] ) ) {
		return $d;
	}
	return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d;
}
function update_option( $k, $v, $a = null ) { lock_name_asked( 'update', $k ); unset( $GLOBALS['notoptions'][ $k ] ); $GLOBALS['opts'][ $k ] = $v; return true; }
function add_option( $k, $v, $dep = '', $a = null ) { lock_name_asked( 'add', $k ); if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; } unset( $GLOBALS['notoptions'][ $k ] ); $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { lock_name_asked( 'delete', $k ); unset( $GLOBALS['opts'][ $k ] ); $GLOBALS['notoptions'][ $k ] = true; return true; }
// The object cache, as far as the note of absent options goes: the rest of the cache holds nothing.
function wp_cache_get( $key, $group = '' ) { return 'notoptions' === $key && 'options' === $group ? $GLOBALS['notoptions'] : false; }
function wp_cache_set( $key, $value, $group = '' ) {
	if ( 'notoptions' === $key && 'options' === $group ) {
		$GLOBALS['notoptions'] = (array) $value;
	}
	return true;
}
// What a request drops from its object cache, kept so a check can say which entry went, and among a
// send's events when a check records them.
function wp_cache_delete( $key, $group = '' ) {
	$GLOBALS['cache_deleted'][] = array( $key, $group );
	if ( isset( $GLOBALS['events'] ) && is_array( $GLOBALS['events'] ) ) { $GLOBALS['events'][] = 'drop ' . $group; }
	return true;
}
// The invitation stamps read and written, among a send's events when a check records them.
function stamp_event( $how, $k ) {
	if ( isset( $GLOBALS['events'] ) && is_array( $GLOBALS['events'] ) && 0 === strpos( (string) $k, 'wpcpm_' ) && '_invited' === substr( (string) $k, -8 ) ) {
		$GLOBALS['events'][] = $how . ' ' . $k;
	}
}
function get_user_meta( $id, $k, $single = false ) { stamp_event( 'read', $k ); return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function update_user_meta( $id, $k, $v ) { stamp_event( 'write', $k ); $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; return true; }
// The flash slashes what it writes for core's user meta, which unslashes it; this one keeps what it
// is handed, so the slash is the identity here (bin/test-flash.php holds the flash to core's).
function wp_slash( $v ) { return $v; }
// Whether the key is there at all, whatever it holds, as core's `metadata_exists()` answers.
function metadata_exists( $type, $id, $k ) { return 'user' === $type && isset( $GLOBALS['umeta'][ (int) $id ] ) && array_key_exists( $k, $GLOBALS['umeta'][ (int) $id ] ); }
function get_user_by( $f, $v ) { return $GLOBALS['users'][ (int) $v ] ?? false; }
// Session posts, for the series message, which reads every session it names: a single meta read
// answers the first row, a rows read answers them all, as WordPress does.
$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();
function get_post( $id = null ) { return $GLOBALS['posts'][ (int) $id ] ?? null; }
function get_post_meta( $id, $k = '', $single = false ) { $rows = $GLOBALS['pmeta'][ (int) $id ][ $k ] ?? array(); $rows = is_array( $rows ) ? $rows : array( $rows ); if ( $single ) { return $rows ? $rows[0] : ''; } return $rows; }
function get_post_time( $f, $gmt = false, $post = null, $translate = false ) { return 1785000000; }
function get_current_user_id() { return $GLOBALS['uid']; }
function wp_get_current_user() { return $GLOBALS['users'][ $GLOBALS['uid'] ] ?? new WP_User( 0 ); }
require_once __DIR__ . '/stubs/caps.php';
require_once __DIR__ . '/stubs/temp-dir.php';
function number_format_i18n( $n ) { return (string) $n; }
function human_time_diff( $a, $b = 0 ) { return '4 hours'; }
function wp_timezone_string() { return 'UTC'; }
function wp_date( $format, $ts = null, $zone = null ) {
	$d = new DateTime( '@' . (int) $ts );
	$d->setTimezone( $zone instanceof DateTimeZone ? $zone : new DateTimeZone( 'UTC' ) );
	return $d->format( $format );
}
function add_action( $h, $c, $p = 10, $n = 1 ) { $GLOBALS['filters'][ $h ][] = $c; }
function add_filter( $h, $c, $p = 10, $n = 1 ) { $GLOBALS['filters'][ $h ][] = $c; }
// The callback itself taken off, as core takes it off.
function remove_action( $h, $c, $p = 10 ) {
	foreach ( $GLOBALS['filters'][ $h ] ?? array() as $i => $added ) {
		if ( $added === $c ) { unset( $GLOBALS['filters'][ $h ][ $i ] ); return true; }
	}
	return false;
}
/**
 * `apply_filters()`, running what was registered rather than handing the value straight back.
 *
 * A stub that ignored the callbacks could never show what `wpcpm_mail` is handed as the
 * recipient. Nothing loaded here registers a callback on a hook the plugin applies, so
 * the assertions that predate this see the same values they always did.
 */
function apply_filters( $h, $v ) {
	$args = array_slice( func_get_args(), 1 );
	foreach ( $GLOBALS['filters'][ $h ] ?? array() as $cb ) { $args[0] = call_user_func_array( $cb, $args ); }
	return $args[0];
}
function do_action( $h ) {
	$args = array_slice( func_get_args(), 1 );
	foreach ( $GLOBALS['filters'][ $h ] ?? array() as $cb ) { call_user_func_array( $cb, $args ); }
}
function wp_next_scheduled( $h ) { return $GLOBALS['cron'][ $h ] ?? false; }
/**
 * `wp_schedule_single_event()`, with core's rule for a duplicate: an event of the hook already booked
 * within ten minutes of the time asked for makes the new one a no-op, and it answers false.
 */
function wp_schedule_single_event( $w, $h ) {
	$next = wp_next_scheduled( $h );

	if ( $next && abs( $next - $w ) <= 10 * MINUTE_IN_SECONDS ) {
		return false;
	}

	$GLOBALS['cron'][ $h ] = $w;

	return true;
}
function wp_schedule_event( $w, $r, $h ) { $GLOBALS['cron'][ $h ] = $w; return true; }
function wp_clear_scheduled_hook( $h ) { unset( $GLOBALS['cron'][ $h ] ); }
// A check can hand it something to run while a send is under way (`$GLOBALS['during_send']`, once);
// can have the mail host refuse the email, which core's wp_mail() reports on `wp_mail_failed` with
// the recipients it was given as `to` (`$GLOBALS['mail_fails']`, true or the accounts it refuses), or have another plugin's email
// fail on the way (`$GLOBALS['other_fails']`, its recipients); and can have the send throw
// (`$GLOBALS['send_throws']`, once).
function wp_new_user_notification( $id, $dep = null, $notify = '' ) {
	$GLOBALS['invited'][] = (int) $id;

	if ( isset( $GLOBALS['events'] ) && is_array( $GLOBALS['events'] ) ) { $GLOBALS['events'][] = 'send'; }

	if ( ! empty( $GLOBALS['during_send'] ) ) {
		$run                   = $GLOBALS['during_send'];
		$GLOBALS['during_send'] = null;
		$run();
	}

	if ( ! empty( $GLOBALS['send_throws'] ) ) {
		$GLOBALS['send_throws'] = false;
		throw new RuntimeException( 'The mailer stopped.' );
	}

	foreach ( $GLOBALS['other_fails'] ?? array() as $to ) {
		do_action( 'wp_mail_failed', new WP_Error( 'wp_mail_failed', 'Could not instantiate mail function.', array( 'to' => $to ) ) );
	}

	if ( ! empty( $GLOBALS['mail_fails'] ) && ( true === $GLOBALS['mail_fails'] || in_array( (int) $id, (array) $GLOBALS['mail_fails'], true ) ) ) {
		$user = $GLOBALS['users'][ (int) $id ] ?? null;
		do_action( 'wp_mail_failed', new WP_Error( 'wp_mail_failed', 'Could not instantiate mail function.', array( 'to' => array( $user ? $user->user_email : '' ), 'phpmailer_exception_code' => 2 ) ) );
	}
}
function wp_doing_ajax() { return ! empty( $GLOBALS['doing_ajax'] ); }
// What the invitations card draws its forms with.
function esc_url( $u ) { return (string) $u; }
function esc_attr__( $s, $d = null ) { return esc_attr( $s ); }
function wp_nonce_field( $a = -1, $n = '_wpnonce', $r = true, $e = true ) { echo '<input type="hidden" name="' . esc_attr( $n ) . '" value="nonce-' . esc_attr( $a ) . '" />'; }

function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }
/**
 * Core's two forms: `add_query_arg( $args, $url )`, whose values are encoded here as they always were,
 * and `add_query_arg( $key, $value, $url )`, which inserts its value as core does, unencoded: the
 * Settings screen names its tab the second way.
 *
 * @param mixed ...$args The arguments, in either form.
 * @return string
 */
function add_query_arg( ...$args ) {
	if ( is_array( $args[0] ) ) {
		$query = http_build_query( $args[0] );
		$url   = (string) ( $args[1] ?? '' );
	} else {
		$query = (string) $args[0] . '=' . (string) ( $args[1] ?? '' );
		$url   = (string) ( $args[2] ?? '' );
	}

	$sep = false === strpos( $url, '?' ) ? '?' : '&';

	return $url . $sep . $query;
}
function check_admin_referer( $a = -1, $q = '_wpnonce' ) { return true; }
function wp_die( $m = '' ) { throw new Exception( 'wp_die: ' . $m ); }
function wp_safe_redirect( $to ) { throw new Exception( 'redirect: ' . $to ); }

/**
 * Locale switching, recorded rather than ignored.
 *
 * The mail layer's central claim is that a template is built *inside* the recipient's
 * locale. A stub that returned true and did nothing would let that regress in silence, so
 * these keep a stack and the assertions read it: a user ID when the switch was to somebody's
 * profile language, a locale code when the caller named one for an address with no account.
 */
function switch_to_user_locale( $user_id ) { $GLOBALS['locales'][] = (int) $user_id; return true; }
function switch_to_locale( $locale ) { $GLOBALS['locales'][] = (string) $locale; return true; }
function restore_previous_locale() { array_pop( $GLOBALS['locales'] ); return true; }

/**
 * `wp_mail()`, recording what it was handed and the context the mail log's capture takes at the
 * `wp_mail` filter (`WPCPM_Mail::take_context()`), and firing the outcome hooks as core does.
 */
function wp_mail( $to, $subject, $body, $headers = array(), $attachments = array() ) {
	// Whether each attachment still exists *at send time* is the assertion that matters:
	// the file is written by the builder and deleted immediately afterwards, and an order
	// mistake there means every invitation goes out with nothing attached.
	//
	// The bytes are kept too, since they are gone by the time an assertion could read them from
	// disk, and what an invitation *says* is only readable here (the final review of 1.108.0).
	$present  = array();
	$contents = array();

	foreach ( (array) $attachments as $path ) {
		$present[ $path ]  = file_exists( $path );
		$contents[ $path ] = $present[ $path ] ? (string) file_get_contents( $path ) : '';
	}

	// Taken where the capture takes it, so a context left standing would show on the next message;
	// and so is whether the email is a test, which the capture marks Test.
	$context = WPCPM_Mail::take_context();
	$test    = WPCPM_Mail::take_test();

	$GLOBALS['mail'][] = compact( 'to', 'subject', 'body', 'headers', 'attachments', 'present', 'contents', 'context', 'test' );

	if ( ! empty( $GLOBALS['mail_fails'] ) ) {
		do_action( 'wp_mail_failed', new WP_Error( 'fail', 'nope', compact( 'to', 'subject' ) ) );

		return false;
	}

	do_action( 'wp_mail_succeeded', compact( 'to', 'subject' ) );

	return true;
}

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-flash.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ics.php';
require_once __DIR__ . '/stubs/options-lock-wpdb.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-mail.php';
// The template registry the invitations are built from since 1.122.19, and the catalog that names them.
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-catalog.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-templates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-capture.php';
// The Settings screen the sample handler goes back to, and whose outcome it queues through the
// screen's own door: the real one, since a stand-in's pairing of the two channels would only agree
// with itself.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-start-pages.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
// The account key an activation of a mentor application holds an invitation by, which the queue reads.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-provision.php';
// The third sync with a row invitation of its own, which stamps by the mail layer's rule as the
// other two do.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-availability.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-calls.php';

/* ---- fixtures ----------------------------------------------------------- */
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = WPCPM_Settings::defaults();

$GLOBALS['users'][20] = new WP_User( 20, 'Ada Example', 'ada@example.test', array( WPCPM_Roles::ROLE_MENTOR ) );
$GLOBALS['users'][30] = new WP_User( 30, 'Lu Example', 'lu@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );

WPCPM_Mail::init();

/* ---- runner ------------------------------------------------------------- */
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

/* ---- the send wrapper --------------------------------------------------- */

echo "=== WPCPM_Mail::send ===\n";

$GLOBALS['mail'] = array();
$seen_locale = null;

$sent = WPCPM_Mail::send(
	30,
	'test-context',
	function ( $user ) use ( &$seen_locale ) {
		// Read from *inside* the builder: this is the only moment at which the claim
		// "templates are built in the recipient's locale" is either true or false.
		$seen_locale = end( $GLOBALS['locales'] );

		return array( 'subject' => 'Hello', 'body' => 'Body' );
	}
);

ck( 'a message is handed off', array( $sent ), array( true ) );
ck( 'the template is built inside the recipient locale', array( $seen_locale ), array( 30 ) );
ck( 'and the locale is restored afterwards', $GLOBALS['locales'], array() );
ck( 'it goes to the recipient', array( $GLOBALS['mail'][0]['to'] ), array( 'lu@example.test' ) );

// A subject is a header. A newline in one is how a name from Airtable becomes extra headers.
$GLOBALS['mail'] = array();
WPCPM_Mail::send( 30, 'test', function () {
	return array( 'subject' => "Booked\r\nBcc: attacker@example.test", 'body' => 'x' );
} );
ck( 'newlines are stripped from the subject',
    array( false !== strpos( $GLOBALS['mail'][0]['subject'], "\n" ), false !== strpos( $GLOBALS['mail'][0]['subject'], 'Bcc' ) ),
    array( false, true ) );

// A subject in plain text: a sponsor member's event title with its entities read back holds a "<" as
// a character. The text cleaner every subject goes through reads "<3 ... >" as a tag and drops it with
// the words between, so a builder that says its subject is plain text has it cleaned with each "<"
// kept as text, and every other subject is cleaned as before.
$GLOBALS['mail'] = array();
WPCPM_Mail::send( 30, 'test', function () {
	return array( 'subject' => '[Site] Event changed: We <3 "our" team & Bob\'s > all', 'body' => 'x', 'plain_subject' => true );
} );
WPCPM_Mail::send( 30, 'test', function () {
	return array( 'subject' => 'Write <b> for bold, then R&amp;D &lt;3', 'body' => 'x', 'plain_subject' => true );
} );
WPCPM_Mail::send( 30, 'test', function () {
	return array( 'subject' => "Booked <3 our team >\r\nBcc: attacker@example.test", 'body' => 'x', 'plain_subject' => true );
} );
WPCPM_Mail::send( 30, 'test', function () {
	return array( 'subject' => 'Booked with Ada <b>Example</b>', 'body' => 'x' );
} );
WPCPM_Mail::send_to( 'applicant@example.test', 'test', function () {
	return array( 'subject' => 'Received: We <3 "our" team & Bob\'s > all', 'body' => 'x', 'plain_subject' => true );
} );
ck( 'a subject the builder says is plain text goes out as it was handed: a "<3", a ">", an ampersand and quotes kept, words and all',
    $GLOBALS['mail'][0]['subject'], '[Site] Event changed: We <3 "our" team & Bob\'s > all' );
ck( 'and a "<b>" in it stays as text, and an entity typed out stays as typed, read no deeper',
    $GLOBALS['mail'][1]['subject'], 'Write <b> for bold, then R&amp;D &lt;3' );
ck( 'a plain subject still cannot become two headers: its CR and LF go, as any subject\'s do, and its words stay',
    array( strpbrk( $GLOBALS['mail'][2]['subject'], "\r\n" ), false !== strpos( $GLOBALS['mail'][2]['subject'], 'Booked <3 our team >' ), false !== strpos( $GLOBALS['mail'][2]['subject'], 'Bcc' ) ),
    array( false, true, true ) );
ck( 'a subject the builder does not say is plain text is cleaned as every subject was, its tags taken out',
    $GLOBALS['mail'][3]['subject'], sanitize_text_field( 'Booked with Ada <b>Example</b>' ) );
ck( 'and send_to() takes a plain subject by the same rule',
    $GLOBALS['mail'][4]['subject'], 'Received: We <3 "our" team & Bob\'s > all' );

$GLOBALS['mail'] = array();
$sent = WPCPM_Mail::send( 30, 'test', function () { return array( 'subject' => '   ', 'body' => 'x' ); } );
ck( 'a message with no subject is not sent', array( $sent, count( $GLOBALS['mail'] ) ), array( false, 0 ) );

$sent = WPCPM_Mail::send( 999, 'test', function () { return array( 'subject' => 'x', 'body' => 'y' ); } );
ck( 'a recipient who does not exist is not mailed', array( $sent ), array( false ) );

/* ---- send_to: an address with no account ------------------------------- */

echo "\n=== WPCPM_Mail::send_to ===\n";

// An applicant is an address and nothing else. Before `send_to()`, mail to one went to
// `wp_mail()` directly and so past the filter, the log and the subject sanitizing - which is
// why every claim made about `send()` above is made again here, against a bare address.
$GLOBALS['mail'] = array();
$seen_locale     = null;
$seen_to         = null;
$seen_recipient  = 'never called';

$GLOBALS['filters']['wpcpm_mail'][] = function ( $mail, $context, $recipient ) use ( &$seen_recipient ) {
	$seen_recipient = $recipient;

	return $mail;
};

$sent = WPCPM_Mail::send_to(
	'applicant@example.test',
	'institution-applied',
	function ( $to ) use ( &$seen_locale, &$seen_to ) {
		$seen_locale = end( $GLOBALS['locales'] );
		$seen_to     = $to;

		return array( 'subject' => 'Application received', 'body' => 'Body' );
	},
	'es_ES'
);

ck( 'an address with no account is mailed', array( $sent, $GLOBALS['mail'][0]['to'] ), array( true, 'applicant@example.test' ) );
ck( 'the builder is handed the address, there being no user', array( $seen_to ), array( 'applicant@example.test' ) );
ck( 'the template is built inside the locale the caller named', array( $seen_locale ), array( 'es_ES' ) );
ck( 'and that locale is restored afterwards', $GLOBALS['locales'], array() );
ck( 'the send carries its context to the mail log', array( $GLOBALS['mail'][0]['context'] ), array( 'institution-applied' ) );
ck( 'the filter runs, with nobody as the recipient', array( $seen_recipient ), array( null ) );

// Null is the exception for an address with no account, not a change: the same filter still
// sees the account when there is one.
$seen_recipient = 'never called';
WPCPM_Mail::send( 30, 'test', function () { return array( 'subject' => 'x', 'body' => 'y' ); } );
ck( 'while send() still hands it the user', array( $seen_recipient instanceof WP_User ), array( true ) );

unset( $GLOBALS['filters']['wpcpm_mail'] );

// No locale named and nobody reading in another: the message is built in the site's, with no switch.
$seen_locale = null;
$sent        = WPCPM_Mail::send_to( 'applicant@example.test', 'test', function () use ( &$seen_locale ) {
	$seen_locale = end( $GLOBALS['locales'] );

	return array( 'subject' => 'x', 'body' => 'y' );
} );
ck( 'no locale means no switching', array( $sent, $seen_locale, $GLOBALS['locales'] ), array( true, false, array() ) );

// The same header discipline as send(): this is the other way a subject reaches wp_mail().
$GLOBALS['mail'] = array();
WPCPM_Mail::send_to( 'applicant@example.test', 'test', function () {
	return array( 'subject' => "Received\r\nBcc: attacker@example.test", 'body' => 'x' );
} );
ck( 'newlines are stripped from its subject too',
    array( false !== strpos( $GLOBALS['mail'][0]['subject'], "\n" ), false !== strpos( $GLOBALS['mail'][0]['subject'], 'Bcc' ) ),
    array( false, true ) );

$GLOBALS['mail'] = array();
$sent = WPCPM_Mail::send_to( 'not-an-address', 'test', function () { return array( 'subject' => 'x', 'body' => 'y' ); } );
ck( 'something that is not an address is refused', array( $sent, count( $GLOBALS['mail'] ) ), array( false, 0 ) );

/* ---- the signature and footer ------------------------------------------- */

echo "\n=== The signature and footer every email ends with ===\n";

// Since 1.122.19 every email that leaves through the mail layer ends with the one footer, filled for
// its recipient. Lu has an account, but no dashboard page is published here, so no dashboard line;
// an applicant has no account at all; and Contact address in emails ships empty. Both get the site's
// address, the same for everybody, under the signature's first line since 1.123.24.
$footer           = "\n\n-- \nWordPress Credits, WordPress Education\nhttps://example.test/\nThis email comes from the WordPress Credits program.";
$GLOBALS['mail']  = array();
$filter_saw       = array();
$GLOBALS['filters']['wpcpm_mail'][] = function ( $mail ) use ( &$filter_saw ) {
	$filter_saw[] = $mail['body'];

	return $mail;
};
WPCPM_Mail::send( 30, 'call-booked', function () {
	return array( 'subject' => 'Booked', 'body' => "Your call is booked.\nSee you then." );
} );
WPCPM_Mail::send_to( 'applicant@example.test', 'institution-applied', function () {
	return array( 'subject' => 'Received', 'body' => 'We have your application.' );
} );
array_pop( $GLOBALS['filters']['wpcpm_mail'] );
ck( 'an email to an account and one to an applicant both end with the footer, after a blank line and the "-- " line, the site\'s address on its line and no dashboard line',
    array_column( $GLOBALS['mail'], 'body' ),
    array( "Your call is booked.\nSee you then." . $footer, 'We have your application.' . $footer ) );
ck( 'and the wpcpm_mail filter sees each email with its footer, as it goes out', $filter_saw, array_column( $GLOBALS['mail'], 'body' ) );

$GLOBALS['mail'] = array();
WPCPM_Mail::send( 30, 'call-booked', function () {
	return array( 'subject' => 'Booked', 'body' => 'Hi.', 'footer_values' => array( 'dashboard_link' => 'https://example.test/example/', 'program_contact' => 'help@example.test' ) );
} );
ck( 'a builder can hand the footer its values, as a test hands it examples, and one it leaves out leaves its line out', $GLOBALS['mail'][0]['body'], "Hi.\n\n-- \nWordPress Credits, WordPress Education\nhttps://example.test/example/\nThis email comes from the WordPress Credits program. Questions? Write to help@example.test." );

// The one way out: no file under includes/ calls wp_mail() but the mail layer's hand-off, where the
// footer is added, and the inventory mailed to the site's own address when the plugin is uninstalled,
// which is not a program email.
$callers = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $source ) {
	if ( 'php' !== $source->getExtension() ) {
		continue;
	}

	foreach ( token_get_all( (string) file_get_contents( $source->getPathname() ) ) as $i => $token ) {
		if ( is_array( $token ) && T_STRING === $token[0] && 'wp_mail' === $token[1] ) {
			$callers[] = $source->getFilename();
		}
	}
}
sort( $callers );
ck( 'every plugin email leaves through the hand-off that adds the footer: wp_mail() is called there and in the uninstall inventory alone', $callers, array( 'class-wpcpm-institution-agreement.php', 'class-wpcpm-mail.php' ) );

/* ---- a subject marked as plain text ------------------------------------- */

echo "\n=== A subject marked as plain text ===\n";

/**
 * The subject `wp_mail()` is handed for one message whose builder answers this subject.
 *
 * @param string    $subject What the builder hands over.
 * @param bool|null $plain   Its `plain_subject`, or null for a builder that does not say.
 * @param string    $to      An address for `send_to()`, or '' to send to the student through `send()`.
 * @return string|null Null when nothing was sent.
 */
function subject_sent( $subject, $plain = null, $to = '' ) {
	$GLOBALS['mail'] = array();
	$build           = function () use ( $subject, $plain ) {
		$mail = array( 'subject' => $subject, 'body' => 'x' );

		if ( null !== $plain ) {
			$mail['plain_subject'] = $plain;
		}

		return $mail;
	};

	if ( '' === $to ) {
		WPCPM_Mail::send( 30, 'test', $build );
	} else {
		WPCPM_Mail::send_to( $to, 'test', $build );
	}

	return isset( $GLOBALS['mail'][0] ) ? $GLOBALS['mail'][0]['subject'] : null;
}

// A subject that carries what a person typed is plain text, and a "<" in it is a character. The
// cleaner every subject goes through reads "<3 our team >" as a tag and drops it, words and all,
// and writes a "<" with no ">" after it as `&lt;`, with the quote marks and the ampersands after it.
ck( 'a subject marked as plain text keeps "<3" and the words up to the ">", which the cleaner drops from one that is not',
    array( subject_sent( '[Site] Returned: We <3 our team > all', true ), subject_sent( '[Site] Returned: We <3 our team > all' ) ),
    array( '[Site] Returned: We <3 our team > all', '[Site] Returned: We all' ) );
ck( 'and a "<" with no ">" after it goes out as typed, with the quote marks and the ampersands, where the cleaner writes entities',
    array(
        subject_sent( 'Ages 8 < 12. Q&A: "blocks" & themes, it\'s free.', true ),
        subject_sent( 'Ages 8 < 12. Q&A: "blocks" & themes, it\'s free.' ),
        subject_sent( 'Ages 8 < 12 welcome, adults > 18 pay', true ),
    ),
    array(
        'Ages 8 < 12. Q&A: "blocks" & themes, it\'s free.',
        'Ages 8 &lt; 12. Q&amp;A: &quot;blocks&quot; &amp; themes, it&#039;s free.',
        'Ages 8 < 12 welcome, adults > 18 pay',
    ) );
ck( 'a typed-out entity goes out as typed, read back once and no deeper',
    array( subject_sent( 'Write &lt;b&gt; for bold', true ), subject_sent( 'R&amp;D update', true ) ),
    array( 'Write &lt;b&gt; for bold', 'R&amp;D update' ) );
ck( 'send_to() reads the mark the same way', subject_sent( 'Received: We <3 our team > all', true, 'applicant@example.test' ), 'Received: We <3 our team > all' );

// A subject is a header, marked or not: the read-back writes a "<" and an "&" and nothing else, so a
// CR or an LF can never reach one, and a typed-out line feed stays the five characters it was typed.
$no_breaks = array();
$breaking  = array(
	"Returned: We <3\r\nBcc: attacker@example.test" => 'Returned: We <3 Bcc: attacker@example.test',
	"Ages 8 <\n12 welcome"                          => 'Ages 8 < 12 welcome',
	"Line one\rLine two\tthree"                     => 'Line one Line two three',
	'Note&#10;Bcc: attacker@example.test'           => 'Note&#10;Bcc: attacker@example.test',
);

foreach ( $breaking as $subject => $want ) {
	foreach ( array( '', 'applicant@example.test' ) as $to ) {
		$sent        = (string) subject_sent( $subject, true, $to );
		$no_breaks[] = array( $sent, false === strpos( $sent, "\r" ) && false === strpos( $sent, "\n" ) );
	}
}

ck( 'a marked subject holds no CR or LF, through send() and send_to() alike, and keeps its words on one line',
    $no_breaks,
    array_merge( ...array_map( function ( $want ) { return array( array( $want, true ), array( $want, true ) ); }, array_values( $breaking ) ) ) );

// Every other subject is the cleaner's, as before: a builder that says nothing and one that says
// false are cleaned alike, and the mark changes how a "<" is read and nothing else.
$others = array( '[Site] We <3 our team > all', 'a < b', "Booked\r\nBcc: attacker@example.test", 'Q&A: "blocks" & themes, it\'s free.', "Tab\tand  spaces", '100%25 done', 'Thanks 🎉', 'Write &lt;b&gt; for bold', '' );
$cleaned = array();
$same    = array();

foreach ( $others as $subject ) {
	$cleaned[] = array( subject_sent( $subject ), subject_sent( $subject, false ) );
	$same[]    = array( '' === trim( sanitize_text_field( $subject ) ) ? null : sanitize_text_field( $subject ), '' === trim( sanitize_text_field( $subject ) ) ? null : sanitize_text_field( $subject ) );
}

ck( 'a subject not marked is cleaned exactly as before, whether the builder says false or nothing', $cleaned, $same );

$without_lt = array();

foreach ( array( 'Q&A: "blocks" & themes, it\'s free.', "Booked\r\nBcc: attacker@example.test", "Tab\tand  spaces", '100%25 done', 'Thanks 🎉', 'Write &lt;b&gt; for bold', 'Adults > 18 pay' ) as $subject ) {
	$without_lt[] = subject_sent( $subject, true ) === subject_sent( $subject );
}

ck( 'and without a "<" a marked subject goes out as one not marked', $without_lt, array_fill( 0, count( $without_lt ), true ) );
ck( 'a marked subject of nothing but spaces is still not sent', subject_sent( '   ', true ), null );

$seen_plain = array();

$GLOBALS['filters']['wpcpm_mail'][] = function ( $mail ) use ( &$seen_plain ) {
	$seen_plain[] = array_key_exists( 'plain_subject', $mail ) ? $mail['plain_subject'] : 'missing';

	return $mail;
};

subject_sent( 'x' );
subject_sent( 'x', true );

unset( $GLOBALS['filters']['wpcpm_mail'] );

ck( 'the wpcpm_mail filter is handed plain_subject: false for an email sent as shipped, unless its builder marked the subject', $seen_plain, array( false, true ) );

/* ---- Reply-To ----------------------------------------------------------- */

echo "\n=== Reply-To ===\n";

ck( 'points at the other party',
    WPCPM_Mail::reply_to( $GLOBALS['users'][20] ),
    array( 'Reply-To: Ada Example <ada@example.test>' ) );
ck( 'nobody to reply to means no header', WPCPM_Mail::reply_to( null ), array() );

/**
 * A Reply-To header as it reaches a recipient. First as `wp_mail()` reads it: the line split at its
 * first colon, the rest at every comma into addresses, and each address into its name and the
 * address in angle brackets, by core's own pattern, the name handed on as it stands, quote marks and
 * the space before "<" included. Then as PHPMailer writes that name (`addOrEnqueueAnAddress()`,
 * `addrFormat()`, `encodeHeader()` for a phrase, 7.1.1): its line breaks taken out and its ends
 * trimmed; a name of ASCII alone bare when every character of it is one an atom holds, else in
 * quotes with each control character, backslash and double quote escaped; a name beyond ASCII as
 * encoded words (here one word, where PHPMailer folds a long name into several, which read back
 * alike). Last as a mail program reads what PHPMailer wrote: a quoted name unquoted, each escaped
 * character read as itself, and encoded words read back wherever they stand, the space between two
 * left out.
 *
 * @param string $header The header line.
 * @return array{addresses:int,address:string,written:string|null,name:string|null,one_line:bool}
 */
function as_read( $header ) {
	list( , $content ) = explode( ':', trim( $header ), 2 );
	$addresses         = explode( ',', trim( $content ) );
	$name              = null;
	$written           = null;
	$address           = '';

	if ( preg_match( '/(.*)<(.+)>/', $addresses[0], $parts ) ) {
		$name    = trim( (string) preg_replace( '/[\r\n]+/', '', $parts[1] ) );
		$address = $parts[2];
	}

	if ( null !== $name && ! preg_match( '/[\200-\377]/', $name ) ) {
		$escaped = addcslashes( $name, "\0..\37\177\\\"" );
		$written = $name === $escaped && ! preg_match( '/[^A-Za-z0-9!#$%&\'*+\/=?^_`{|}~ -]/', $name ) ? $escaped : '"' . $escaped . '"';
	} elseif ( null !== $name ) {
		$written = '=?UTF-8?B?' . base64_encode( $name ) . '?=';
	}

	$read = $written;

	if ( null !== $read && preg_match( '/^"(.*)"$/s', $read, $quoted ) ) {
		$read = preg_replace( '/\\\\(.)/s', '$1', $quoted[1] );
	} elseif ( null !== $read ) {
		$read = preg_replace_callback(
			'/=\?UTF-8\?B\?([A-Za-z0-9+\/=]*)\?=/',
			static function ( $word ) {
				return base64_decode( $word[1] );
			},
			preg_replace( '/(\?=)\s+(=\?)/', '$1$2', $read )
		);
	}

	return array(
		'addresses' => count( $addresses ),
		'address'   => $address,
		'written'   => '' === $read ? null : $written,
		'name'      => '' === $read ? null : $read,
		'one_line'  => false === strpbrk( $header, "\r\n" ),
	);
}

// Until the fix wave of 1.122.23 a name with no comma, double quote, backslash or semicolon went in
// quotes, and the quotes reached the recipient: `wp_mail()` hands PHPMailer the quote marks as part
// of the name, and PHPMailer quotes the name again.
ck(
	'a name reaches the recipient with no quote marks of its own: the header carries it bare, for the mailer to quote',
	array( WPCPM_Mail::reply_to( new WP_User( 41, 'Ida Admin', 'person@example.test' ) ), as_read( 'Reply-To: "Ida Admin" <person@example.test>' )['name'], as_read( WPCPM_Mail::reply_to( new WP_User( 41, 'Ida Admin', 'person@example.test' ) )[0] )['name'] ),
	array( array( 'Reply-To: Ida Admin <person@example.test>' ), '"Ida Admin"', 'Ida Admin' )
);

$hostile = new WP_User( 40, "Ke\"l\r\nBcc: attacker@example.test", 'x@example.test' );
$header  = WPCPM_Mail::reply_to( $hostile );
ck( 'a name cannot break out of the header, and keeps its characters: its line break is one space, its quote quoted by the mailer',
    array( $header, as_read( $header[0] ) ),
    array( array( 'Reply-To: Ke"l Bcc: attacker@example.test <x@example.test>' ), array( 'addresses' => 1, 'address' => 'x@example.test', 'written' => '"Ke\\"l Bcc: attacker@example.test"', 'name' => 'Ke"l Bcc: attacker@example.test', 'one_line' => true ) ) );

// Every name reaches the recipient as a person reads it, whole: a name as WordPress stores it, its
// "&" and "<" read back; a name holding a double quote, a backslash or a semicolon, which the mailer
// quotes and escapes; a name holding a comma, which `wp_mail()` would split the header at, kept in
// encoded words; a name that reads as an encoded word, kept as typed; a name holding text in angle
// brackets that looks like an address, still one address; a name in letters beyond ASCII, which the
// mailer encodes; one longer than one encoded word holds, with a comma, cut on a whole letter; a
// name holding control characters, which are dropped; and a name of spaces, which is none.
$named = array(
	'stored'    => 'Gus &amp; Gwen &lt;Ops',
	'comma'     => "Omar O'Admin, Ops",
	'quote'     => 'Dee "DJ" Okafor; Ops',
	'backslash' => 'Back\\slash Example',
	'semicolon' => 'Semi; Colon',
	'angle'     => 'Bob <evil@attacker.test>',
	'word'      => '=?UTF-8?B?RXZpbA==?=',
	'letters'   => 'Zoë Ångström-Núñez',
	'long'      => 'Zoë Ångström-Núñez, Head of Partnerships & Outreach "EU"',
	'controls'  => "Qu\0ill\x7f Example",
	'plain'     => 'Ida Admin',
	'spaces'    => '   ',
);
$read  = array();
$words = array();
foreach ( $named as $key => $name ) {
	$header       = WPCPM_Mail::reply_to( new WP_User( 41, $name, 'person@example.test' ) );
	$read[ $key ] = as_read( $header[0] );
	preg_match_all( '/=\?UTF-8\?B\?[A-Za-z0-9+\/=]*\?=/', $header[0], $found );
	$words[ $key ] = array_map(
		static function ( $word ) {
			return array( strlen( $word ) <= 75, 1 === preg_match( '//u', (string) base64_decode( substr( $word, 10, -2 ) ) ) );
		},
		$found[0]
	);
}
ck(
	'each name arrives whole and as a person reads it, in one address on one line',
	array_map(
		static function ( $one ) {
			return array( $one['addresses'], $one['address'], $one['name'], $one['one_line'] );
		},
		$read
	),
	array(
		'stored'    => array( 1, 'person@example.test', 'Gus & Gwen <Ops', true ),
		'comma'     => array( 1, 'person@example.test', "Omar O'Admin, Ops", true ),
		'quote'     => array( 1, 'person@example.test', 'Dee "DJ" Okafor; Ops', true ),
		'backslash' => array( 1, 'person@example.test', 'Back\\slash Example', true ),
		'semicolon' => array( 1, 'person@example.test', 'Semi; Colon', true ),
		'angle'     => array( 1, 'person@example.test', 'Bob <evil@attacker.test>', true ),
		'word'      => array( 1, 'person@example.test', '=?UTF-8?B?RXZpbA==?=', true ),
		'letters'   => array( 1, 'person@example.test', 'Zoë Ångström-Núñez', true ),
		'long'      => array( 1, 'person@example.test', 'Zoë Ångström-Núñez, Head of Partnerships & Outreach "EU"', true ),
		'controls'  => array( 1, 'person@example.test', 'Quill Example', true ),
		'plain'     => array( 1, 'person@example.test', 'Ida Admin', true ),
		'spaces'    => array( 1, '', null, true ),
	)
);
ck(
	'as the mailer writes them: bare, quoted and escaped where a phrase needs it, or encoded',
	array_column( $read, 'written' ),
	array( '"Gus & Gwen <Ops"', "=?UTF-8?B?T21hciBPJ0FkbWluLCBPcHM=?=", '"Dee \\"DJ\\" Okafor; Ops"', '"Back\\\\slash Example"', '"Semi; Colon"', '"Bob <evil@attacker.test>"', '=?UTF-8?B?PT9VVEYtOD9CP1JYWnBiQT09Pz0=?=', '=?UTF-8?B?' . base64_encode( 'Zoë Ångström-Núñez' ) . '?=', '=?UTF-8?B?Wm/DqyDDhW5nc3Ryw7ZtLU7DusOxZXosIEhlYWQgb2YgUGFydG5lcnNoaXBz?= =?UTF-8?B?ICYgT3V0cmVhY2ggIkVVIg==?=', 'Quill Example', 'Ida Admin', null )
);
ck(
	'a name goes as it is, for the mailer to quote and encode, and only one holding a comma or a "=?" is encoded here, each word at most 75 characters and a whole UTF-8 text',
	$words,
	array(
		'stored'    => array(),
		'comma'     => array( array( true, true ) ),
		'quote'     => array(),
		'backslash' => array(),
		'semicolon' => array(),
		'angle'     => array(),
		'word'      => array( array( true, true ) ),
		'letters'   => array(),
		'long'      => array( array( true, true ), array( true, true ) ),
		'controls'  => array(),
		'plain'     => array(),
		'spaces'    => array(),
	)
);
ck( 'and a name of spaces leaves the bare address', WPCPM_Mail::reply_to( new WP_User( 41, '   ', 'person@example.test' ) ), array( 'Reply-To: person@example.test' ) );
ck(
	'a control character in a name is dropped, a run of white space is one space, and the name stays one line',
	array( WPCPM_Mail::reply_to( new WP_User( 41, "Qu\0ill\x01\x1F\x7F Example", 'person@example.test' ) ), WPCPM_Mail::reply_to( new WP_User( 41, "Ana\tB\x0BC\x0CD\r\n\r\nE", 'person@example.test' ) ) ),
	array( array( 'Reply-To: Quill Example <person@example.test>' ), array( 'Reply-To: Ana B C D E <person@example.test>' ) )
);
// A name that is not UTF-8, as an account written by other code can hold, holding a comma, longer
// than one word: cut by bytes, one line, each word at most 75 characters, its bytes read back whole.
$bytes  = str_repeat( "Ren\xE9e, ", 8 ) . 'Example';
$header = WPCPM_Mail::reply_to( new WP_User( 41, $bytes, 'person@example.test' ) );
preg_match_all( '/=\?UTF-8\?B\?[A-Za-z0-9+\/=]*\?=/', $header[0], $found );
ck( 'a name that is not UTF-8 is cut by its bytes, and read back to the same bytes on one line', array( as_read( $header[0] )['name'] === $bytes, as_read( $header[0] )['one_line'], count( $found[0] ) > 1, array() !== $found[0] && max( array_map( 'strlen', $found[0] ) ) <= 75 ), array( true, true, true, true ) );
// A name with a comma is encoded words on one line, which the mailer passes as they are: the words
// stop where the line would pass the 998 characters a header line holds, on a whole letter. A name
// of 250 letters of two bytes, the most a display name holds, fits whole; one of 250 letters of four
// bytes does not, and is cut.
$fits   = str_repeat( 'Ł', 124 ) . ', ' . str_repeat( 'Ż', 124 );
$cut    = str_repeat( '𝐀', 124 ) . ', ' . str_repeat( '𝐁', 124 );
$header = array( WPCPM_Mail::reply_to( new WP_User( 41, $fits, 'person@example.test' ) )[0], WPCPM_Mail::reply_to( new WP_User( 41, $cut, 'a-much-longer-address-for-a-person@example.test' ) )[0] );
$name   = (string) as_read( $header[1] )['name'];
ck(
	'a Reply-To line never passes 998 characters: a name with a comma that fits is whole, a longer one is cut on a whole letter',
	array( strlen( $header[0] ) <= 998, as_read( $header[0] )['name'] === $fits, strlen( $header[1] ) <= 998, strlen( $header[1] ) > 998 - 75, '' !== $name && 0 === strpos( $cut, $name ) && strlen( $name ) < strlen( $cut ) && 1 === preg_match( '//u', $name ), as_read( $header[1] )['addresses'], as_read( $header[1] )['address'], as_read( $header[1] )['one_line'] ),
	array( true, true, true, true, true, 1, 'a-much-longer-address-for-a-person@example.test', true )
);

/* ---- the program's sender ---------------------------------------------- */

echo "\n=== The program's sender ===\n";

// No message this plugin sends names a From of its own, so each leaves from core's default: a
// calendar file's organizer reads this, and must name who the mail it arrives with comes from.
ck( 'the program\'s mail leaves from core\'s own sender: wordpress@ and the site\'s host, named WordPress', WPCPM_Mail::sender(), array( 'email' => 'wordpress@example.test', 'name' => 'WordPress' ) );
$GLOBALS['network_home'] = 'https://www.example.test';
ck( 'without the www. that core drops', WPCPM_Mail::sender()['email'], 'wordpress@example.test' );
unset( $GLOBALS['network_home'] );
add_filter( 'wp_mail_from', function () { return 'program@example.test'; } );
add_filter( 'wp_mail_from_name', function () { return 'The Program'; } );
ck( 'and through the two filters wp_mail() applies, so a site that changes its sender changes this', WPCPM_Mail::sender(), array( 'email' => 'program@example.test', 'name' => 'The Program' ) );
unset( $GLOBALS['filters']['wp_mail_from'], $GLOBALS['filters']['wp_mail_from_name'] );

/* ---- the context the mail log names a send by ---------------------------- */

echo "\n=== The context the mail log names a send by ===\n";

// The record of what was sent is the mail log's (WPCPM_Mail_Log, WPCPM_Mail_Capture): the mail
// layer keeps none of its own, and hands the capture the email's id as `wp_mail()` runs.
ck( 'the mail layer listens to neither outcome of a send: the mail log\'s capture does', array( isset( $GLOBALS['filters']['wp_mail_succeeded'] ), isset( $GLOBALS['filters']['wp_mail_failed'] ), method_exists( 'WPCPM_Mail', 'log' ), defined( 'WPCPM_Mail::LOG_OPTION' ) ), array( false, false, false, false ) );

$GLOBALS['mail'] = array();
WPCPM_Mail::send( 30, 'call-booked', function () { return array( 'subject' => 'Booked', 'body' => 'x' ); } );

ck( 'a send hands wp_mail() its context, for the capture to take', array( count( $GLOBALS['mail'] ), end( $GLOBALS['mail'] )['context'] ), array( 1, 'call-booked' ) );
ck( 'and once taken it is gone, so it cannot name the next email', WPCPM_Mail::take_context(), '' );

$GLOBALS['mail_fails'] = true;
WPCPM_Mail::send( 30, 'call-booked', function () { return array( 'subject' => 'Booked', 'body' => 'x' ); } );
$GLOBALS['mail_fails'] = false;

ck( 'a send that fails carries its context too', end( $GLOBALS['mail'] )['context'], 'call-booked' );

// Mail belonging to WordPress or another plugin carries none: the capture names it otherwise.
wp_mail( 'someone@example.test', 'Comment awaiting moderation', 'body' );
ck( 'a message the plugin did not send carries no context', end( $GLOBALS['mail'] )['context'], '' );

// A test, since 1.122.19 (Send me a test in WPCredits Program > Tools > Emails), is sent under its
// template's own id and marked as one, which the capture takes beside the context.
$GLOBALS['mail'] = array();
WPCPM_Mail::send( 30, 'invite-student', function () { return array( 'subject' => '[Test] Welcome', 'body' => 'x', 'test' => true ); } );
WPCPM_Mail::send( 30, 'invite-student', function () { return array( 'subject' => 'Welcome', 'body' => 'x' ); } );
ck( 'a builder that says it is a test hands wp_mail() a test under its own context, and the next email is not one', array( array_column( $GLOBALS['mail'], 'context' ), array_column( $GLOBALS['mail'], 'test' ) ), array( array( 'invite-student', 'invite-student' ), array( true, false ) ) );
ck( 'and once taken the mark is gone', WPCPM_Mail::take_test(), false );

/* ---- the invitation queue ---------------------------------------------- */

echo "\n=== The invitation queue ===\n";

WPCPM_Mail::clear_queue();
$GLOBALS['invited'] = array();

foreach ( range( 1, 25 ) as $i ) {
	$GLOBALS['users'][ 100 + $i ] = new WP_User( 100 + $i, 'Student ' . $i, "s$i@example.test", array( WPCPM_Roles::ROLE_STUDENT ) );
	WPCPM_Mail::queue_invite( 100 + $i );
}

ck( 'everybody queued is waiting', array( WPCPM_Mail::queued() ), array( 25 ) );
WPCPM_Mail::queue_invite( 101 );
ck( 'queueing the same person twice does not duplicate them', array( WPCPM_Mail::queued() ), array( 25 ) );
ck( 'a run is scheduled', array( false !== wp_next_scheduled( WPCPM_Mail::CRON_QUEUE ) ), array( true ) );

WPCPM_Mail::drain_queue();
ck( 'one run sends a batch, not the lot',
    array( count( $GLOBALS['invited'] ), WPCPM_Mail::queued() ),
    array( WPCPM_Mail::QUEUE_BATCH, 25 - WPCPM_Mail::QUEUE_BATCH ) );

WPCPM_Mail::drain_queue();
WPCPM_Mail::drain_queue();
ck( 'and it drains to empty', array( count( $GLOBALS['invited'] ), WPCPM_Mail::queued() ), array( 25, 0 ) );
ck( 'everybody drained is stamped as invited',
    array( (int) get_user_meta( 105, 'wpcpm_student_invited', true ) > 0 ), array( true ) );

/* ---- the invitations card's poller (1.123.58) ------------------------------ */

echo "\n=== The invitations card's poller ===\n";

if ( ! function_exists( 'wp_create_nonce' ) ) {
	function wp_create_nonce( $action = -1 ) { return 'nonce-' . $action; }
}
if ( ! function_exists( 'check_ajax_referer' ) ) {
	function check_ajax_referer( $action = -1, $query = false, $stop = true ) { $GLOBALS['ajax_checked'] = $action; return true; }
}
if ( ! function_exists( 'wp_send_json_success' ) ) {
	function wp_send_json_success( $data = null, $status = null ) { throw new Exception( 'json:' . json_encode( array( 'success' => true, 'data' => $data ) ) ); }
}
if ( ! function_exists( 'wp_send_json_error' ) ) {
	function wp_send_json_error( $data = null, $status = null ) { throw new Exception( 'json:' . (int) $status . ':' . json_encode( array( 'success' => false, 'data' => $data ) ) ); }
}

/**
 * Run the poller's AJAX handler and answer what it sent.
 *
 * @return string
 */
function asked_progress() {
	try {
		WPCPM_Mail::handle_progress();
	} catch ( Exception $e ) {
		return $e->getMessage();
	}

	return 'nothing sent';
}

WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();

ck( 'with no run, the figures say nothing is sending', WPCPM_Mail::invite_progress(), array( 'running' => false, 'sent' => 0, 'total' => 0, 'waiting' => 0, 'percent' => 0, 'count' => 'Sending: 0 of 0 sent.', 'detail' => '', 'said' => 'Invitations sent: 0 of 0.' ) );

foreach ( range( 1, 25 ) as $i ) {
	$GLOBALS['users'][ 300 + $i ] = new WP_User( 300 + $i, 'Poll ' . $i, "p$i@example.test", array( WPCPM_Roles::ROLE_STUDENT ) );
}

WPCPM_Mail::queue_invites( range( 301, 325 ) );
WPCPM_Mail::drain_queue();
$halfway = WPCPM_Mail::invite_progress();

ck( 'one batch in, the figures are the card\'s: ten of 25 sent, fifteen waiting, the bar at 40',
	array( $halfway['running'], $halfway['sent'], $halfway['total'], $halfway['waiting'], $halfway['percent'], $halfway['count'], $halfway['said'] ),
	array( true, 10, 25, 15, 40, 'Sending: 10 of 25 sent.', 'Invitations sent: 10 of 25.' ) );
ck( 'and the line under the bar says how many are left and when the next batch goes', 0 === strpos( $halfway['detail'], '15 still to go. They go out 10 at a time' ), true );

ob_start();
WPCPM_Mail::render_invite_card( array( 'action' => 'wpcpm_students_bulk_invite', 'pending' => array(), 'noun' => 'students' ) );
$polled = (string) ob_get_clean();

ck( 'the card no longer reloads the page while a run sends', array( strpos( $polled, 'location.reload' ), strpos( $polled, '<script' ) ), array( false, false ) );
ck( 'it draws the poller\'s panel instead: the action, its nonce, every ten seconds, the run\'s total, the sentences it stops and finishes with, busy while it sends',
	1 === preg_match( '#<div class="wpcpm-invites__progress" data-wpcpm-invite-poll data-action="wpcpm_invite_progress" data-nonce="nonce-wpcpm_invite_progress" data-poll="10" data-total="25" data-stopped="The count stopped updating." data-finished="This run has finished: every invitation in it has been sent or passed over." data-cleared="This run was stopped, or cleared in another tab. The count above is where it ended." data-stop-label="Stop and cancel the remaining %d" aria-busy="true">#', $polled ),
	true );
ck( 'and the Stop button marked for the poller, which counts it again in those words from each answer (1.123.58, trial T10)',
	false !== strpos( $polled, '<button type="submit" class="button" data-wpcpm-invite-stop>Stop and cancel the remaining 15</button>' ),
	true );
ck( 'with the count, the bar and the line under it marked for the poller, from the same figures',
	array( false !== strpos( $polled, '<strong data-wpcpm-invite-count>Sending: 10 of 25 sent.</strong>' ), 1 === preg_match( '#<progress class="wpcpm-invites__bar" max="100" value="40" aria-label="Invitations sent" data-wpcpm-invite-bar></progress>#', $polled ), false !== strpos( $polled, 'data-wpcpm-invite-detail>15 still to go.' ) ),
	array( true, true, true ) );
ck( 'and a link that loads the page again, for a page with scripts off or a poller that stopped', false !== strpos( $polled, '<p class="wpcpm-invites__refresh" data-wpcpm-invite-refresh>To see the latest count, <a href="">refresh the page</a>.</p>' ), true );

$poll_manage       = $GLOBALS['manage'];
$GLOBALS['manage'] = false;
ck( 'the poller is refused without the right to manage the program, with a 403', 0 === strpos( asked_progress(), 'json:403:' ), true );
$GLOBALS['manage'] = true;
$answer            = asked_progress();
ck( 'and answered with the figures under its own nonce', array( $GLOBALS['ajax_checked'] ?? null, $answer ), array( 'wpcpm_invite_progress', 'json:' . json_encode( array( 'success' => true, 'data' => WPCPM_Mail::invite_progress() ) ) ) );

WPCPM_Mail::drain_queue();
WPCPM_Mail::drain_queue();
$done = WPCPM_Mail::invite_progress();
ck( 'once the last batch has gone, the figures say it finished: all 25 sent, nothing waiting, the bar full',
	array( $done['running'], $done['sent'], $done['waiting'], $done['percent'], $done['said'], $done['detail'] ),
	array( false, 25, 0, 100, 'Invitations sent: 25 of 25.', '' ) );

WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
$GLOBALS['manage'] = $poll_manage;

/* ---- the queue across a deactivation (1.122.25) ------------------------- */

echo "\n=== The queue across a deactivation ===\n";

// A deactivation pauses the queue: the sending comes off the clock, the people waiting stay. Before
// 1.122.25 the Mentors module's deactivation deleted the queue as well, and nothing put it back.
WPCPM_Mail::clear_queue();
$GLOBALS['invited'] = array();

foreach ( array( 301, 302, 303 ) as $id ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, 'Waiting ' . $id, "w$id@example.test", array( WPCPM_Roles::ROLE_STUDENT ) );
	WPCPM_Mail::queue_invite( $id );
}

ck( 'three are waiting and their sending is on the clock',
    array( WPCPM_Mail::queued(), false !== wp_next_scheduled( WPCPM_Mail::CRON_QUEUE ) ), array( 3, true ) );

WPCPM_Mail::deactivate();

ck( 'a deactivation takes the sending off the clock and keeps all three waiting',
    array( wp_next_scheduled( WPCPM_Mail::CRON_QUEUE ), WPCPM_Mail::queue() ), array( false, array( 301, 302, 303 ) ) );

WPCPM_Mail::schedule_drain();
$booked = wp_next_scheduled( WPCPM_Mail::CRON_QUEUE );

ck( 'booking the drain again leaves a time on the clock for the hook, about a minute out, and the three still waiting',
    array( false !== $booked, false !== $booked && abs( $booked - ( time() + 60 ) ) <= 2, WPCPM_Mail::queued() ),
    array( true, true, 3 ) );

// A time nobody would book, so a second call that rewrote it could not pass for the first.
$GLOBALS['cron'][ WPCPM_Mail::CRON_QUEUE ] = 12345;
WPCPM_Mail::schedule_drain();

ck( 'a second call leaves a booked event at its time', wp_next_scheduled( WPCPM_Mail::CRON_QUEUE ), 12345 );

WPCPM_Mail::clear_queue();
WPCPM_Mail::schedule_drain();

ck( 'an empty queue books nothing', wp_next_scheduled( WPCPM_Mail::CRON_QUEUE ), false );

// The queue option is read only when no event is booked: with the drain on the clock a wp-admin request
// pays nothing, and with it off one read. A counter on the option shows the order of the two tests.
WPCPM_Mail::queue_invite( 301 );
$GLOBALS['option_reads'] = array();
WPCPM_Mail::schedule_drain();
$reads_booked = $GLOBALS['option_reads'][ WPCPM_Mail::QUEUE_OPTION ] ?? 0;
WPCPM_Mail::deactivate();
$GLOBALS['option_reads'] = array();
WPCPM_Mail::schedule_drain();
$reads_unbooked = $GLOBALS['option_reads'][ WPCPM_Mail::QUEUE_OPTION ] ?? 0;

ck( 'the drain is looked for before the queue is read: no read of the queue option with the event booked, one without it',
    array( $reads_booked, $reads_unbooked ), array( 0, 1 ) );

$hooked    = array( 'WPCPM_Mail', 'maybe_schedule_drain' );
$unguarded = array( 'WPCPM_Mail', 'schedule_drain' );

ck( 'init() hooks the self-healing call on admin_init, through the check of who is asking, and not on init: the queue option is not autoloaded, so an init hook would read it on every front-end request',
    array(
        in_array( $hooked, $GLOBALS['filters']['admin_init'] ?? array(), true ),
        in_array( $hooked, $GLOBALS['filters']['init'] ?? array(), true ),
        in_array( $unguarded, $GLOBALS['filters']['admin_init'] ?? array(), true ),
        in_array( $unguarded, $GLOBALS['filters']['init'] ?? array(), true ),
    ),
    array( true, false, false, false ) );

// admin_init fires for every signed-in user, and for anonymous admin-ajax.php and admin-post.php
// requests: only a request of somebody who manages the program, and not an AJAX one, books the drain.
$was_uid    = $GLOBALS['uid'];
$was_manage = $GLOBALS['manage'];

$GLOBALS['manage'] = array( 7 );

$visit = function ( $uid, $ajax ) {
	WPCPM_Mail::deactivate();

	$GLOBALS['uid']          = $uid;
	$GLOBALS['doing_ajax']   = $ajax;
	$GLOBALS['option_reads'] = array();

	do_action( 'admin_init' );

	$GLOBALS['uid']        = 0;
	$GLOBALS['doing_ajax'] = false;

	return array( wp_next_scheduled( WPCPM_Mail::CRON_QUEUE ), $GLOBALS['option_reads'][ WPCPM_Mail::QUEUE_OPTION ] ?? 0 );
};

// One waiting (301), the event off: the state to heal.
ck( 'an AJAX request of an Administrator books nothing, and does not read the queue',
    $visit( 7, true ), array( false, 0 ) );
ck( 'nor does a signed-in user who does not manage the program',
    $visit( 8, false ), array( false, 0 ) );
ck( 'nor does an anonymous request',
    $visit( 0, false ), array( false, 0 ) );

$visited = $visit( 7, false );

ck( 'an Administrator\'s wp-admin request books the drain for the waiting queue, about a minute out',
    array( false !== $visited[0] && abs( $visited[0] - ( time() + 60 ) ) <= 2, WPCPM_Mail::queued() ), array( true, 1 ) );

$GLOBALS['uid']    = $was_uid;
$GLOBALS['manage'] = $was_manage;
WPCPM_Mail::clear_queue();

// The calls are looked for at the start of a line, so a call commented out is not one.
$activates   = '/function wpcpm_activate\(\) \{[^}]*\n\s*WPCPM_Mail::schedule_drain\(\);/';
$deactivates = '/function wpcpm_deactivate\(\) \{[^}]*\n\s*WPCPM_Mail::deactivate\(\);/';
$main        = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' );

ck( 'activation books the sending again and deactivation takes it off, in the plugin file',
    array( (bool) preg_match( $activates, $main ), (bool) preg_match( $deactivates, $main ) ),
    array( true, true ) );

ck( 'and a call commented out in either function is not one',
    array(
        (bool) preg_match( $activates, "function wpcpm_activate() {\n\t// WPCPM_Mail::schedule_drain();\n}\n" ),
        (bool) preg_match( $deactivates, "function wpcpm_deactivate() {\n\t// WPCPM_Mail::deactivate();\n}\n" ),
        (bool) preg_match( $activates, "function wpcpm_activate() {\n\tWPCPM_Mail::schedule_drain();\n}\n" ),
        (bool) preg_match( $deactivates, "function wpcpm_deactivate() {\n\tWPCPM_Mail::deactivate();\n}\n" ),
    ),
    array( false, false, true, true ) );

$mentors_src  = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors.php' );
$mentors_from = (int) strpos( $mentors_src, 'public function deactivate()' );
$mentors_body = substr( $mentors_src, $mentors_from, (int) strpos( $mentors_src, "\n\t}\n", $mentors_from ) - $mentors_from );

ck( 'the Mentors module\'s deactivation still stops its own work and no longer drops the queue',
    array( false !== strpos( $mentors_body, 'WPCPM_Mentors_Sync::unschedule()' ), false !== strpos( $mentors_body, 'WPCPM_Mentor_Calls::unschedule()' ), false === strpos( $mentors_body, 'clear_queue' ) ),
    array( true, true, true ) );

// The pace: ten every two minutes, the next batch booked before the batch is sent. WP-Cron takes the
// running event off the clock before it runs, so a drain that booked its next run only after the send
// would leave the queue waiting with no event through the whole of it: a wp-admin request would book one
// a minute out, and a second drain would start beside a slow send. Booked first, `schedule_drain()` finds
// an event during every send and books nothing, and a batch that dies halfway has left the next on the
// clock. Core drops a second single event booked within ten minutes of one already there, so the drain
// clears the hook before it books, and the next batch is two minutes on whoever booked before it.
$pace = function ( $with_visit ) {
	WPCPM_Mail::clear_queue();
	$GLOBALS['invited'] = array();
	$GLOBALS['mid']     = null;

	foreach ( range( 351, 362 ) as $id ) {
		$GLOBALS['users'][ $id ] = new WP_User( $id, 'Waiting ' . $id, "w$id@example.test", array( WPCPM_Roles::ROLE_STUDENT ) );
		delete_user_meta( $id, 'wpcpm_student_invited' );
		WPCPM_Mail::queue_invite( $id );
	}

	// The cron runner has taken the running event off the clock.
	wp_clear_scheduled_hook( WPCPM_Mail::CRON_QUEUE );

	// As the first message goes out: what is on the clock, and what is on the clock after a manager's
	// request has landed there, when this run has one.
	$GLOBALS['during_send'] = function () use ( $with_visit ) {
		$before = wp_next_scheduled( WPCPM_Mail::CRON_QUEUE );

		if ( $with_visit ) {
			$GLOBALS['uid']        = 7;
			$GLOBALS['doing_ajax'] = false;
			do_action( 'admin_init' );
			$GLOBALS['uid']        = 0;
		}

		$GLOBALS['mid'] = array( $before, wp_next_scheduled( WPCPM_Mail::CRON_QUEUE ) );
	};

	WPCPM_Mail::drain_queue();

	return array( count( $GLOBALS['invited'] ), WPCPM_Mail::queued(), (int) wp_next_scheduled( WPCPM_Mail::CRON_QUEUE ) - time(), $GLOBALS['mid'] );
};

$GLOBALS['manage'] = array( 7 );
$quiet             = $pace( false );
$busy              = $pace( true );
$GLOBALS['manage'] = array();
WPCPM_Mail::clear_queue();

// The seconds to the next batch, as 120 when within two of it, so a miss shows what it found.
$about = function ( $seconds, $want ) {
	return abs( $seconds - $want ) <= 2 ? $want : $seconds;
};

// A time on the clock as the seconds from now, as 120 when within two of it; null when none is booked.
$ahead = function ( $at ) use ( $about ) {
	return false === $at ? null : $about( $at - time(), 120 );
};

ck( 'a batch of ten goes out and the next is booked two minutes on',
    array( $quiet[0], $quiet[1], $about( $quiet[2], 120 ) ), array( 10, 2, 120 ) );
ck( 'the next batch is booked before the first message goes out: two minutes out while the batch is sending',
    array( $ahead( $quiet[3][0] ), $ahead( $quiet[3][1] ) ), array( 120, 120 ) );
ck( 'so an Administrator\'s wp-admin request in the middle of the send finds the drain booked and books nothing: the same time before and after it',
    array( $busy[3][0] === $busy[3][1], $ahead( $busy[3][1] ) ), array( true, 120 ) );
ck( 'and the next batch is still two minutes on, not a minute',
    array( $busy[0], $busy[1], $about( $busy[2], 120 ) ), array( 10, 2, 120 ) );

// A request, or a sync that queues somebody, may have booked the hook in the gap between the runner
// taking the event off the clock and the drain's own booking: core would drop the drain's two-minutes-on
// event as a duplicate of it, so the drain clears the hook first.
WPCPM_Mail::clear_queue();
$GLOBALS['invited'] = array();

foreach ( range( 421, 432 ) as $id ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, 'Waiting ' . $id, "w$id@example.test", array( WPCPM_Roles::ROLE_STUDENT ) );
	delete_user_meta( $id, 'wpcpm_student_invited' );
	WPCPM_Mail::queue_invite( $id );
}

$GLOBALS['cron'][ WPCPM_Mail::CRON_QUEUE ] = time() + 60;
WPCPM_Mail::drain_queue();

ck( 'an event a minute out, booked in the gap, does not leave the next batch a minute out: it is two minutes on',
    array( count( $GLOBALS['invited'] ), $ahead( wp_next_scheduled( WPCPM_Mail::CRON_QUEUE ) ) ), array( 10, 120 ) );

// A drain that dies inside its send - a fatal, a timeout, a mail host refusing the connection - leaves
// its next run booked, with the people not in its batch still waiting.
WPCPM_Mail::clear_queue();
$GLOBALS['invited'] = array();

foreach ( range( 371, 382 ) as $id ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, 'Waiting ' . $id, "w$id@example.test", array( WPCPM_Roles::ROLE_STUDENT ) );
	delete_user_meta( $id, 'wpcpm_student_invited' );
	WPCPM_Mail::queue_invite( $id );
}

// The cron runner has taken the running event off the clock; the first message throws.
wp_clear_scheduled_hook( WPCPM_Mail::CRON_QUEUE );
$GLOBALS['during_send'] = function () {
	throw new RuntimeException( 'The mail host refused the connection.' );
};

$died = false;

try {
	WPCPM_Mail::drain_queue();
} catch ( RuntimeException $e ) {
	$died = true;
}

ck( 'a drain that dies on its first message has started one send and left the next run booked two minutes out, with the two not in its batch still waiting',
    array( $died, count( $GLOBALS['invited'] ), $ahead( wp_next_scheduled( WPCPM_Mail::CRON_QUEUE ) ), WPCPM_Mail::queue() ),
    array( true, 1, 120, array( 381, 382 ) ) );

// That run goes on from there: the two left are sent, and as it is the last batch it books nothing.
wp_clear_scheduled_hook( WPCPM_Mail::CRON_QUEUE );
WPCPM_Mail::drain_queue();

ck( 'and the run that follows sends the two left and books nothing',
    array( array_slice( $GLOBALS['invited'], 1 ), WPCPM_Mail::queued(), wp_next_scheduled( WPCPM_Mail::CRON_QUEUE ) ), array( array( 381, 382 ), 0, false ) );

// The last batch books nothing, before its send or after it, and finishes the run; the batch before it
// books the next.
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
$GLOBALS['invited'] = array();
$last               = range( 441, 455 );

foreach ( $last as $id ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, 'Waiting ' . $id, "w$id@example.test", array( WPCPM_Roles::ROLE_STUDENT ) );
	delete_user_meta( $id, 'wpcpm_student_invited' );
}

WPCPM_Mail::queue_invites( $last );

wp_clear_scheduled_hook( WPCPM_Mail::CRON_QUEUE );
WPCPM_Mail::drain_queue();
$first_batch = array( count( $GLOBALS['invited'] ), $ahead( wp_next_scheduled( WPCPM_Mail::CRON_QUEUE ) ), WPCPM_Mail::run()['finished'] );

wp_clear_scheduled_hook( WPCPM_Mail::CRON_QUEUE );
$GLOBALS['mid']         = array( 'unset', 'unset' );
$GLOBALS['during_send'] = function () {
	$GLOBALS['mid'] = array( wp_next_scheduled( WPCPM_Mail::CRON_QUEUE ), WPCPM_Mail::run()['finished'] );
};
WPCPM_Mail::drain_queue();

ck( 'a batch with people left behind it books the next: ten out of fifteen, the next two minutes on, the run still open',
    $first_batch, array( 10, 120, 0 ) );
ck( 'the last batch, five people, books nothing before its send or after it, and the run is open while it sends and finished once it has',
    array( count( $GLOBALS['invited'] ), WPCPM_Mail::queued(), $GLOBALS['mid'], wp_next_scheduled( WPCPM_Mail::CRON_QUEUE ), WPCPM_Mail::run()['finished'] > 0 ),
    array( 15, 0, array( false, 0 ), false, true ) );

WPCPM_Mail::dismiss_run();
WPCPM_Mail::clear_queue();

/* ---- bulk invitations --------------------------------------------------- */

echo "\n=== Bulk invitations ===\n";

WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
$GLOBALS['invited'] = array();

$bulk = range( 200, 240 );

foreach ( $bulk as $id ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, 'Student ' . $id, "b$id@example.test", array( WPCPM_Roles::ROLE_STUDENT ) );
}

$added = WPCPM_Mail::queue_invites( $bulk );

ck( 'everybody named is queued', array( $added, WPCPM_Mail::queued() ), array( 41, 41 ) );
ck( 'and their sending is put on the clock, about a minute out', array( abs( (int) wp_next_scheduled( WPCPM_Mail::CRON_QUEUE ) - ( time() + 60 ) ) <= 2 ), array( true ) );

// The run is what makes progress reportable: the queue alone only knows who is left, so a screen
// reading it could say "31 waiting" but never "10 of 41 sent".
$run = WPCPM_Mail::run();

ck( 'and the run records what it started with', $run['total'], 41 );
ck( 'and is not finished yet', $run['finished'], 0 );

WPCPM_Mail::drain_queue();

$run = WPCPM_Mail::run();

ck( 'progress is the total less what is left',
    $run['total'] - WPCPM_Mail::queued(), WPCPM_Mail::QUEUE_BATCH );

ck( 'and the run stays open while there is more to send', WPCPM_Mail::run()['finished'], 0 );

// **Pressing the button twice must not send twice.** The second press adds only people the first
// did not already queue.
$again = WPCPM_Mail::queue_invites( $bulk );

ck( 'queueing the same people again adds nobody', $again, 0 );

foreach ( range( 1, 5 ) as $ignored ) {
	WPCPM_Mail::drain_queue();
}

ck( 'it drains to empty', array( count( $GLOBALS['invited'] ), WPCPM_Mail::queued() ), array( 41, 0 ) );

// Kept rather than deleted, so the screen can say what happened instead of the card vanishing.
ck( 'and the run is then marked finished', WPCPM_Mail::run()['finished'] > 0, true );
ck( 'while still remembering the total', WPCPM_Mail::run()['total'], 41 );

WPCPM_Mail::dismiss_run();
ck( 'dismissing forgets it', WPCPM_Mail::run(), array() );

// The abort. Batches already sent cannot be recalled; the rest can, and that is the only remedy
// that exists after the mistake rather than before it.
//
// A fresh range, because everybody in `$bulk` now carries an invited stamp and `queue_invites()`
// refuses those - which is the previous assertion, from the other side.
WPCPM_Mail::clear_queue();
$GLOBALS['invited'] = array();
$abort = range( 300, 340 );

foreach ( $abort as $id ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, 'Student ' . $id, "a$id@example.test", array( WPCPM_Roles::ROLE_STUDENT ) );
}

WPCPM_Mail::queue_invites( $abort );
WPCPM_Mail::drain_queue();
$sent_before_stop = count( $GLOBALS['invited'] );
WPCPM_Mail::clear_queue();
WPCPM_Mail::drain_queue();

ck( 'stopping sends nothing further',
    array( $sent_before_stop, count( $GLOBALS['invited'] ) ),
    array( WPCPM_Mail::QUEUE_BATCH, WPCPM_Mail::QUEUE_BATCH ) );

// An empty list must not open a run, or the screen reports on a send that never happened.
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();

ck( 'queueing nobody starts no run', array( WPCPM_Mail::queue_invites( array() ), WPCPM_Mail::run() ), array( 0, array() ) );

// Zeroes and repeats are what a hand-built list of IDs arrives with.
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();

foreach ( array( 401, 402 ) as $id ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, 'Student ' . $id, "d$id@example.test", array( WPCPM_Roles::ROLE_STUDENT ) );
}

ck( 'duplicates and empty IDs are dropped',
    array( WPCPM_Mail::queue_invites( array( 401, 401, 0, '', 402 ) ), WPCPM_Mail::queued() ),
    array( 2, 2 ) );

// The other half of the guard: somebody already sent to is not queued again, whichever stamp
// they carry.
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
$GLOBALS['users'][ 500 ] = new WP_User( 500, 'Sent already', 'sent@example.test', array( WPCPM_Roles::ROLE_MENTOR ) );
update_user_meta( 500, 'wpcpm_mentor_invited', time() );

ck( 'somebody already invited is never queued again',
    array( WPCPM_Mail::queue_invites( array( 500 ) ), WPCPM_Mail::queued() ), array( 0, 0 ) );

// The third kind of account carries the third stamp, and the guard has to read that one too.
$GLOBALS['users'][ 510 ] = new WP_User( 510, 'Invited institution', 'inst@example.test', array( WPCPM_Roles::ROLE_INSTITUTION ) );
update_user_meta( 510, 'wpcpm_inst_invited', time() );

ck( 'nor is an institution already invited',
    array( WPCPM_Mail::queue_invites( array( 510 ) ), WPCPM_Mail::queued() ), array( 0, 0 ) );

// The fourth kind of account carries the fourth stamp, and the guard has to read that one too
// (the sponsor audience, design spec of 4 September 2026, section 5.3).
$GLOBALS['users'][ 520 ] = new WP_User( 520, 'Invited sponsor', 'sponsor-inv@example.test', array( WPCPM_Roles::ROLE_SPONSOR ) );
update_user_meta( 520, 'wpcpm_sponsor_invited', time() );

ck( 'nor is a sponsor already invited',
    array( WPCPM_Mail::queue_invites( array( 520 ) ), WPCPM_Mail::queued() ), array( 0, 0 ) );

// A stamp of 0 is somebody having written one, and every reader of who was sent an invitation
// counts a stamp by its presence, the guard among them: the lists call this account Invited, and a
// first invitation queued for it would be one more than the lists say it needs.
$GLOBALS['users'][ 530 ] = new WP_User( 530, 'Stamped 0', 'stamped-zero@program.example', array( WPCPM_Roles::ROLE_STUDENT ) );
update_user_meta( 530, 'wpcpm_student_invited', 0 );

ck( 'nor is an account whose stamp holds 0, which is still a stamp',
    array( WPCPM_Mail::queue_invites( array( 530 ) ), WPCPM_Mail::queued() ), array( 0, 0 ) );

// Which stamp goes on is each audience's own record of the invitation, so each kind of account
// has to get its own: an institution stamped as a student would pass the guard and read as
// invited, with a record naming the wrong audience.
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
$GLOBALS['invited'] = array();

$GLOBALS['users'][601] = new WP_User( 601, 'A mentor', 'm601@example.test', array( WPCPM_Roles::ROLE_MENTOR ) );
$GLOBALS['users'][602] = new WP_User( 602, 'A student', 's602@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['users'][603] = new WP_User( 603, 'An institution', 'i603@example.test', array( WPCPM_Roles::ROLE_INSTITUTION ) );

WPCPM_Mail::queue_invites( array( 601, 602, 603 ) );
WPCPM_Mail::drain_queue();

ck( 'each kind of account is stamped with its own invited meta',
    array(
        (int) get_user_meta( 601, 'wpcpm_mentor_invited', true ) > 0,
        (int) get_user_meta( 602, 'wpcpm_student_invited', true ) > 0,
        (int) get_user_meta( 603, 'wpcpm_inst_invited', true ) > 0,
        get_user_meta( 603, 'wpcpm_student_invited', true ),
        get_user_meta( 603, 'wpcpm_mentor_invited', true ),
    ),
    array( true, true, true, '', '' ) );
ck( 'and each of the three was actually notified', $GLOBALS['invited'], array( 601, 602, 603 ) );

// And the sponsor account gets its own stamp too, once `drain_queue()` actually sends to one -
// proof of the write side, where the check above proved only the read side.
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
$GLOBALS['users'][ 610 ] = new WP_User( 610, 'A sponsor', 'sponsor610@example.test', array( WPCPM_Roles::ROLE_SPONSOR ) );

WPCPM_Mail::queue_invites( array( 610 ) );
WPCPM_Mail::drain_queue();

ck( 'a sponsor account is stamped with its own invited meta, not the student one',
    array(
        (int) get_user_meta( 610, 'wpcpm_sponsor_invited', true ) > 0,
        get_user_meta( 610, 'wpcpm_student_invited', true ),
    ),
    array( true, '' ) );

// **An account in two audiences is stamped for each, by its one message.** Each audience's key is
// its own record of the invitation, so the queue writes the key of every program role the account
// holds: an account holding the Mentor and Institution roles carries the institutions' stamp as
// well as the mentors'. A mentor alone carries the mentor stamp alone, and an account holding none
// of the program roles the student stamp.
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
$GLOBALS['invited'] = array();

$GLOBALS['users'][604] = new WP_User( 604, 'A mentor and member', 'mentor-member@institution-4.example', array( WPCPM_Roles::ROLE_MENTOR, WPCPM_Roles::ROLE_INSTITUTION ) );
$GLOBALS['users'][605] = new WP_User( 605, 'A mentor alone', 'mentor-alone@program.example', array( WPCPM_Roles::ROLE_MENTOR ) );
$GLOBALS['users'][606] = new WP_User( 606, 'A subscriber', 'subscriber@program.example', array( 'subscriber' ) );

WPCPM_Mail::queue_invites( array( 604, 605, 606 ) );
WPCPM_Mail::drain_queue();

// The four stamps an account can carry, by audience, '' for one it does not.
$stamps_of = function ( $id ) {
    return array(
        'student'     => get_user_meta( $id, 'wpcpm_student_invited', true ),
        'mentor'      => get_user_meta( $id, 'wpcpm_mentor_invited', true ),
        'institution' => get_user_meta( $id, 'wpcpm_inst_invited', true ),
        'sponsor'     => get_user_meta( $id, 'wpcpm_sponsor_invited', true ),
    );
};
$both  = $stamps_of( 604 );
$alone = $stamps_of( 605 );
$none  = $stamps_of( 606 );

ck( 'an account holding the Mentor and Institution roles is stamped for both, at the one moment it was sent, and for nothing else',
    array( (int) $both['mentor'] > 0, (int) $both['institution'] > 0, $both['institution'] === $both['mentor'], $both['student'], $both['sponsor'] ),
    array( true, true, true, '', '' ) );
ck( 'a mentor alone carries the mentor stamp alone',
    array( (int) $alone['mentor'] > 0, $alone['institution'], $alone['sponsor'], $alone['student'] ),
    array( true, '', '', '' ) );
ck( 'and an account holding none of the program roles, a plain Subscriber, carries the student stamp alone',
    array( (int) $none['student'] > 0, $none['mentor'], $none['institution'], $none['sponsor'] ),
    array( true, '', '', '' ) );
ck( 'each of the three was sent one message, the account in two audiences included', $GLOBALS['invited'], array( 604, 605, 606 ) );

// **The Student role is asked on its own too.** A mentor who studies is on the Students list and
// the Mentors list, and the one message the queue sends that account is an invitation to both.
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
$GLOBALS['invited'] = array();

$GLOBALS['users'][607] = new WP_User( 607, 'A mentor who studies', 'mentor-student@program.example', array( WPCPM_Roles::ROLE_STUDENT, WPCPM_Roles::ROLE_MENTOR ) );

WPCPM_Mail::queue_invites( array( 607 ) );
WPCPM_Mail::drain_queue();

$studies = $stamps_of( 607 );

ck( 'an account holding the Student and Mentor roles is stamped for both, at the one moment it was sent, by one message',
    array( (int) $studies['student'] > 0, (int) $studies['mentor'] > 0, $studies['student'] === $studies['mentor'], $studies['institution'], $studies['sponsor'], $GLOBALS['invited'] ),
    array( true, true, true, '', '', array( 607 ) ) );

WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();

/* ---- one stamping rule --------------------------------------------------- */

echo "\n=== One stamping rule, for the queue and a row's invitation ===\n";

// The queue and the three syncs' row invitations stamp by one rule, the mail layer's: the key of
// each program role the account holds, and the student key for an account holding none, all at
// one moment. What it answers is the keys it wrote, for the checks.
$stamp_with = function ( $id, $time = 0 ) {
    try {
        return WPCPM_Mail::stamp_invited( $GLOBALS['users'][ $id ], $time );
    } catch ( Error $e ) {
        return $e->getMessage();
    }
};

// The names of the stamps an account carries, by audience.
$stamped = function ( $id ) use ( $stamps_of ) {
    return array_keys(
        array_filter(
            $stamps_of( $id ),
            function ( $value ) {
                return '' !== $value;
            }
        )
    );
};

$GLOBALS['users'][611] = new WP_User( 611, 'A sponsor alone', 'sponsor-alone@partner.example', array( WPCPM_Roles::ROLE_SPONSOR ) );
$GLOBALS['users'][612] = new WP_User( 612, 'A student and member', 'student-member@institution-4.example', array( WPCPM_Roles::ROLE_STUDENT, WPCPM_Roles::ROLE_INSTITUTION ) );
$GLOBALS['users'][613] = new WP_User( 613, 'A subscriber', 'subscriber-two@program.example', array( 'subscriber' ) );
$GLOBALS['users'][614] = new WP_User( 614, 'All four', 'all-four@program.example', array( WPCPM_Roles::ROLE_SPONSOR, WPCPM_Roles::ROLE_INSTITUTION, WPCPM_Roles::ROLE_MENTOR, WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['users'][615] = new WP_User( 615, 'Stamped at a given moment', 'given-moment@program.example', array( WPCPM_Roles::ROLE_MENTOR, WPCPM_Roles::ROLE_STUDENT ) );

$stamp_from = time();

ck( 'it writes the key of each program role the account holds, the student key for an account holding none, and says which',
    array( $stamp_with( 611 ), $stamp_with( 612 ), $stamp_with( 613 ), $stamp_with( 614 ) ),
    array(
        array( 'wpcpm_sponsor_invited' ),
        array( 'wpcpm_student_invited', 'wpcpm_inst_invited' ),
        array( 'wpcpm_student_invited' ),
        array( 'wpcpm_student_invited', 'wpcpm_mentor_invited', 'wpcpm_inst_invited', 'wpcpm_sponsor_invited' ),
    ) );
ck( 'as the stamps the accounts then carry, and nothing else',
    array( $stamped( 611 ), $stamped( 612 ), $stamped( 613 ), $stamped( 614 ) ),
    array( array( 'sponsor' ), array( 'student', 'institution' ), array( 'student' ), array( 'student', 'mentor', 'institution', 'sponsor' ) ) );
ck( 'each at the moment it is given, or now when it is given none',
    array( $stamp_with( 615, 1790000000 ), $stamps_of( 615 )['mentor'], $stamps_of( 615 )['student'], (int) $stamps_of( 614 )['sponsor'] >= $stamp_from && (int) $stamps_of( 614 )['sponsor'] <= time() ),
    array( array( 'wpcpm_student_invited', 'wpcpm_mentor_invited' ), 1790000000, 1790000000, true ) );

// A row's invitation, from each sync that has one, to an account in two audiences.
$GLOBALS['users'][621] = new WP_User( 621, 'A student who mentors', 'student-mentor@program.example', array( WPCPM_Roles::ROLE_STUDENT, WPCPM_Roles::ROLE_MENTOR ) );
$GLOBALS['users'][622] = new WP_User( 622, 'A mentor and member', 'mentor-member@institution-5.example', array( WPCPM_Roles::ROLE_MENTOR, WPCPM_Roles::ROLE_INSTITUTION ) );
$GLOBALS['users'][623] = new WP_User( 623, 'A member and sponsor', 'member-sponsor@institution-6.example', array( WPCPM_Roles::ROLE_INSTITUTION, WPCPM_Roles::ROLE_SPONSOR ) );
$GLOBALS['invited']    = array();

$rows = array(
    WPCPM_Students_Sync::send_invite( 621 ),
    WPCPM_Mentors_Sync::send_invite( 622 ),
    WPCPM_Institutions_Sync::send_invite( 623 ),
);

ck( 'a row\'s invitation from the Students, Mentors or Institutions sync stamps an account in two audiences for both, as the queue does',
    array( $rows, $GLOBALS['invited'], $stamped( 621 ), $stamped( 622 ), $stamped( 623 ) ),
    array( array( true, true, true ), array( 621, 622, 623 ), array( 'student', 'mentor' ), array( 'mentor', 'institution' ), array( 'institution', 'sponsor' ) ) );
ck( 'each pair at the one moment its message went',
    array( $stamps_of( 621 )['student'] === $stamps_of( 621 )['mentor'], $stamps_of( 622 )['mentor'] === $stamps_of( 622 )['institution'], $stamps_of( 623 )['institution'] === $stamps_of( 623 )['sponsor'] ),
    array( true, true, true ) );

WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();

/* ---- the gap between invitations ---------------------------------------- */

echo "\n=== The gap between invitations ===\n";

// Every invitation mints a new password link and cancels the one before it, so two sent close
// together leave the person holding a link that no longer works. On 8 and 9 September 2026 one
// student was sent 17 in two days, and a class kept landing on "Your password reset link appears
// to be invalid". Nobody is sent a second within `INVITE_GAP` of the first, whichever route sends it.
$before_gap         = $GLOBALS['invited'];
$GLOBALS['invited'] = array();

$GLOBALS['users'][801] = new WP_User( 801, 'A student', 's801@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['users'][802] = new WP_User( 802, 'A mentor', 'm802@example.test', array( WPCPM_Roles::ROLE_MENTOR ) );
$GLOBALS['users'][803] = new WP_User( 803, 'Another student', 's803@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['users'][804] = new WP_User( 804, 'A third student', 's804@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['users'][805] = new WP_User( 805, 'A mentor who studies', 'b805@example.test', array( WPCPM_Roles::ROLE_MENTOR, WPCPM_Roles::ROLE_STUDENT ) );

ck( 'a Resend to a student sends', array( WPCPM_Students_Sync::send_invite( 801 ), $GLOBALS['invited'] ), array( true, array( 801 ) ) );
$again = WPCPM_Students_Sync::send_invite( 801 );
ck( 'a second Resend within the gap sends nothing, and says why',
    array( is_wp_error( $again ) ? $again->get_error_code() : $again, $GLOBALS['invited'] ),
    array( 'wpcpm_invite_too_soon', array( 801 ) ) );
$GLOBALS['invited'] = array();
ck( 'a Resend to a mentor sends', array( WPCPM_Mentors_Sync::send_invite( 802 ), $GLOBALS['invited'] ), array( true, array( 802 ) ) );
$again = WPCPM_Mentors_Sync::send_invite( 802 );
ck( 'and a second one within the gap does not',
    array( is_wp_error( $again ) ? $again->get_error_code() : $again, $GLOBALS['invited'] ),
    array( 'wpcpm_invite_too_soon', array( 802 ) ) );

// The gap counts an invitation of any kind: an account holding two roles has one password.
$GLOBALS['invited'] = array();
update_user_meta( 805, 'wpcpm_mentor_invited', time() - MINUTE_IN_SECONDS );
$again = WPCPM_Students_Sync::send_invite( 805 );
ck( 'a mentor invited a minute ago is not sent a student invitation either',
    array( is_wp_error( $again ) ? $again->get_error_code() : $again, $GLOBALS['invited'] ),
    array( 'wpcpm_invite_too_soon', array() ) );

// Past the gap the button works again: the refusal is a pause, not a lock.
$GLOBALS['invited'] = array();
update_user_meta( 801, 'wpcpm_student_invited', time() - 16 * MINUTE_IN_SECONDS );
ck( 'once the gap has passed a Resend sends again',
    array( WPCPM_Students_Sync::send_invite( 801 ), $GLOBALS['invited'] ),
    array( true, array( 801 ) ) );

// Somebody waiting in the queue who is sent one by hand in the meantime is passed over when the
// queue reaches them, and so is somebody a second run of the queue got to first.
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
$GLOBALS['invited'] = array();
WPCPM_Mail::queue_invite( 803 );
update_user_meta( 803, 'wpcpm_student_invited', time() - MINUTE_IN_SECONDS );
WPCPM_Mail::drain_queue();
ck( 'the queue passes over somebody invited within the gap', array( $GLOBALS['invited'], WPCPM_Mail::queued() ), array( array(), 0 ) );

// A guard against refusing too much: an invitation older than the gap holds nobody back.
$GLOBALS['invited'] = array();
update_user_meta( 804, 'wpcpm_student_invited', time() - 16 * MINUTE_IN_SECONDS );
WPCPM_Mail::queue_invite( 804 );
WPCPM_Mail::drain_queue();
ck( 'and sends to somebody whose last invitation is older than the gap', array( $GLOBALS['invited'] ), array( array( 804 ) ) );

ck( 'the gap is fifteen minutes', array( WPCPM_Mail::INVITE_GAP ), array( 15 * MINUTE_IN_SECONDS ) );
$refusal = WPCPM_Mail::may_invite( 801 );
ck( 'may_invite() refuses with the time still to wait',
    array( is_wp_error( $refusal ) ? $refusal->get_error_code() : $refusal, is_wp_error( $refusal ) && $refusal->get_error_data()['wait'] > WPCPM_Mail::INVITE_GAP - 10 ),
    array( 'wpcpm_invite_too_soon', true ) );
ck( 'and answers true for somebody never invited', array( WPCPM_Mail::may_invite( 806 ) ), array( true ) );
// Worded once: the Institution Dashboard prints the same sentence after a press it refused.
ck( 'its refusal is the sentence too_soon_message() words, with the fifteen minutes in it',
    array( $refusal->get_error_message(), WPCPM_Mail::too_soon_message() ),
    array_fill( 0, 2, 'This person was sent an invitation less than 15 minutes ago. Another one now would cancel the link in it, so nothing was sent.' ) );

// Worded once too: a Resend invite on every accounts screen and the Institution Dashboard's press
// print the same sentence when the invitation could not be sent.
$failed_in = array();

foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( 'php' === $file->getExtension() && false !== strpos( (string) file_get_contents( $file->getPathname() ), "'The invitation could not be sent.'" ) ) {
		$failed_in[] = substr( $file->getPathname(), strlen( WPCPM_PLUGIN_DIR ) );
	}
}

ck( 'the sentence for an invitation that could not be sent is worded once, in the mail layer, and read from there',
	array( method_exists( 'WPCPM_Mail', 'invite_failed_message' ) ? WPCPM_Mail::invite_failed_message() : null, $failed_in ),
	array( 'The invitation could not be sent.', array( 'includes/class-wpcpm-mail.php' ) ) );

ck( 'a sent Resend flashes invited', array( WPCPM_Mail::invite_outcome( true ) ), array( 'invited' ) );
ck( 'a refused one flashes invite-too-soon', array( WPCPM_Mail::invite_outcome( $refusal ) ), array( 'invite-too-soon' ) );
ck( 'and any other failure the shared error', array( WPCPM_Mail::invite_outcome( new WP_Error( 'wpcpm_not_student' ) ) ), array( 'error' ) );

$notices = WPCPM_Mail::invite_notices();
ck( 'the sent notice says only the newest email works',
    array( $notices['invited'][0], false !== strpos( $notices['invited'][1], 'newest' ) ),
    array( 'success', true ) );
ck( 'the refusal is a warning that says nothing was sent',
    array( $notices['invite-too-soon'][0], false !== strpos( $notices['invite-too-soon'][1], 'Nothing was sent' ) ),
    array( 'warning', true ) );

WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
$GLOBALS['invited'] = $before_gap;

/* ---- two sends to one person at the same moment -------------------------- */

echo "\n=== Two sends to one person at the same moment ===\n";

// Two requests for the same account, a row's Resend invite pressed twice or the Institution
// Dashboard's press beside it, can both pass the fifteen minutes before either has stamped. The
// account's lock (WPCPM_Lock) is taken before that check and let go after the stamp, so the request
// that finds it taken is refused as the fifteen minutes refuse it, and one email goes.
$before_lock = $GLOBALS['invited'];
$lock_of     = function ( $id ) { return 'wpcpm_invite_lock_' . (int) $id; };
$code_of     = function ( $r ) { return is_wp_error( $r ) ? $r->get_error_code() : $r; };
$until_of    = function ( $id ) use ( $lock_of ) { return WPCPM_Test_Options_Wpdb::leading_number( $GLOBALS['opts'][ $lock_of( $id ) ] ?? '' ); };
$wait_of     = function ( $r ) { return is_wp_error( $r ) && is_array( $r->get_error_data() ) ? (int) $r->get_error_data()['wait'] : null; };

$GLOBALS['users'][831]     = new WP_User( 831, 'A student pressed for twice', 's831@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['users'][832]     = new WP_User( 832, 'A mentor pressed for twice', 'm832@example.test', array( WPCPM_Roles::ROLE_MENTOR ) );
$GLOBALS['users'][833]     = new WP_User( 833, 'A member pressed for twice', 'i833@example.test', array( WPCPM_Roles::ROLE_INSTITUTION ) );
$GLOBALS['cache_deleted']   = array();
$GLOBALS['lock_option_api'] = array();
$GLOBALS['wpdb']            = new WPCPM_Test_Options_Wpdb();

foreach ( array( 831 => 'WPCPM_Students_Sync', 832 => 'WPCPM_Mentors_Sync', 833 => 'WPCPM_Institutions_Sync' ) as $id => $sync ) {
	$GLOBALS['invited']     = array();
	$second                 = null;
	$row_meanwhile          = null;
	$taken_at               = time();
	$GLOBALS['during_send'] = function () use ( $id, $sync, &$second, &$row_meanwhile, $until_of ) {
		$row_meanwhile = $until_of( $id );
		$second        = $sync::send_invite( $id );
	};
	$first = $sync::send_invite( $id );

	ck( sprintf( '%s: a second send while the first is on its way is refused as the fifteen minutes refuse it, in the same sentence, and one email goes', $sync ),
		array( $code_of( $first ), $code_of( $second ), is_wp_error( $second ) ? $second->get_error_message() : '', $GLOBALS['invited'] ),
		array( true, 'wpcpm_invite_too_soon', WPCPM_Mail::too_soon_message(), array( $id ) ) );
	ck( sprintf( '%s: and it is told how long the lock has left, not the fifteen minutes', $sync ),
		$wait_of( $second ) > 0 && $wait_of( $second ) <= 600, true );
	ck( sprintf( '%s: while the email is on its way the account\'s lock row runs ten minutes on, is not loaded on every page, and once the send is stamped the row is gone', $sync ),
		array( $row_meanwhile >= $taken_at + 600 && $row_meanwhile <= time() + 600, $GLOBALS['wpdb']->autoload[ $lock_of( $id ) ] ?? 'gone with its row', array_key_exists( $lock_of( $id ), $GLOBALS['opts'] ) ),
		array( true, 'gone with its row', false ) );
	ck( sprintf( '%s: once the lock is taken the account\'s cached user meta is dropped, so the fifteen minutes read the stamp another request may have written since', $sync ),
		in_array( array( $id, 'user_meta' ), $GLOBALS['cache_deleted'], true ), true );
}

ck( 'the lock is never asked of the options API, so no cached copy of its row and no "not there" note answers for it',
	array( $GLOBALS['lock_option_api'], $GLOBALS['wpdb']->unmodeled ), array( array(), array() ) );

// What one send does, in order, on the real rule: the lock first, then the cache dropped, then the
// fifteen minutes read from the stamps, then the email, then the stamp, then the lock let go. The
// lock before the fifteen minutes is what closes the race: a check before the lock lets a second
// request read the stamps before the first writes them, and take the lock once the first lets go.
$GLOBALS['users'][839] = new WP_User( 839, 'A student sent one invitation', 's839@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['events']     = array();
WPCPM_Students_Sync::send_invite( 839 );
$send_order        = $GLOBALS['events'];
$GLOBALS['events'] = null;
$reads             = array_map( function ( $k ) { return 'read ' . $k; }, array_values( WPCPM_Mail::STAMPS ) );

ck( 'one send takes the lock, drops the cache, reads the stamps, sends, stamps, and lets the lock go, in that order',
	$send_order,
	array_merge( array( 'lock insert', 'drop user_meta' ), $reads, array( 'send', 'write wpcpm_student_invited', 'lock delete' ) ) );

$GLOBALS['wpdb']    = new WPCPM_Test_Options_Wpdb();
$GLOBALS['invited'] = array();
$GLOBALS['users'][834] = new WP_User( 834, 'A student another request is sending to', 's834@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );

$GLOBALS['opts'][ $lock_of( 834 ) ] = (string) ( time() + 400 );
$held                               = WPCPM_Students_Sync::send_invite( 834 );
ck( 'an account whose lock another request holds is sent nothing, is told the seconds the lock has left, and the lock is left to that request',
	array( $code_of( $held ), $wait_of( $held ) >= 399 && $wait_of( $held ) <= 400, $GLOBALS['invited'], $GLOBALS['opts'][ $lock_of( 834 ) ] ?? null ),
	array( 'wpcpm_invite_too_soon', true, array(), (string) ( time() + 400 ) ) );

$GLOBALS['opts'][ $lock_of( 834 ) ] = (string) ( time() - 1 );
ck( 'a lock whose time has passed was left by a request that never let it go: it is taken over, the email goes and the row is gone',
	array( WPCPM_Students_Sync::send_invite( 834 ), $GLOBALS['invited'], array_key_exists( $lock_of( 834 ), $GLOBALS['opts'] ) ),
	array( true, array( 834 ), false ) );

// Two requests find a lock that ran out, in the moment before either writes; the second sends whole
// inside the first's take-over. One holds the lock, so one email goes.
$GLOBALS['users'][840]              = new WP_User( 840, 'A student whose old lock two requests find', 's840@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['invited']                 = array();
$GLOBALS['opts'][ $lock_of( 840 ) ] = (string) ( time() - 60 );
$inner                              = null;
$GLOBALS['wpdb']->before_takeover   = function () use ( &$inner ) {
	$inner = WPCPM_Students_Sync::send_invite( 840 );
};
$outer = WPCPM_Students_Sync::send_invite( 840 );
ck( 'two requests taking over one lock that ran out send one email: the one that took it over sends, and the other is refused',
	array( $code_of( $inner ), $code_of( $outer ), $GLOBALS['invited'] ),
	array( true, 'wpcpm_invite_too_soon', array( 840 ) ) );

// A request that takes the lock and dies before it sends (a fatal error, a killed process) never
// lets it go. The account waits out the lock's lifetime and no longer.
$GLOBALS['users'][835] = new WP_User( 835, 'A student whose send died', 's835@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['invited']    = array();
$taken                 = WPCPM_Lock::take( $lock_of( 835 ), WPCPM_Mail::INVITE_LOCK_TTL );
$meanwhile             = WPCPM_Students_Sync::send_invite( 835 );
ck( 'a request that took the lock and died before sending holds the account for the lock\'s lifetime: a send meanwhile is refused and sends nothing',
	array( '' !== $taken, $code_of( $meanwhile ), $GLOBALS['invited'] ),
	array( true, 'wpcpm_invite_too_soon', array() ) );

$GLOBALS['opts'][ $lock_of( 835 ) ] = (string) ( $until_of( 835 ) - WPCPM_Mail::INVITE_LOCK_TTL - 1 );
ck( 'and once its ten minutes have passed, the send goes',
	array( WPCPM_Students_Sync::send_invite( 835 ), $GLOBALS['invited'] ),
	array( true, array( 835 ) ) );

// The send throws (a mailer plugin's bug): the lock is let go all the same, and nothing is stamped.
$GLOBALS['users'][836]  = new WP_User( 836, 'A student whose mailer threw', 's836@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['send_throws'] = true;
$thrown                 = '';
try {
	WPCPM_Students_Sync::send_invite( 836 );
} catch ( RuntimeException $e ) {
	$thrown = $e->getMessage();
}
ck( 'an exception during the send passes through, lets the lock go and stamps nothing',
	array( $thrown, array_key_exists( $lock_of( 836 ), $GLOBALS['opts'] ), WPCPM_Mail::last_invited( 836 ) ),
	array( 'The mailer stopped.', false, 0 ) );

ck( 'the lock holds ten minutes at most, less than the fifteen, under a name of its own that uninstall sweeps',
	array( defined( 'WPCPM_Mail::INVITE_LOCK_TTL' ) ? WPCPM_Mail::INVITE_LOCK_TTL : null, defined( 'WPCPM_Mail::INVITE_LOCK' ) ? WPCPM_Mail::INVITE_LOCK : null ),
	array( 600, 'wpcpm_invite_lock_' ) );

echo "\n=== An email the mail host refuses is no send ===\n";

// The refusal is heard by the mail layer, for every route: a row's Resend invite on the four
// screens, the Institution Dashboard's press and the queue. It writes no stamp, so the account's
// last invitation stays the last one that went, or none, and the fifteen minutes do not start.
$GLOBALS['users'][841]          = new WP_User( 841, 'A student whose email was refused', 's841@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['users'][842]          = new WP_User( 842, 'A mentor invited before, whose email was refused', 'm842@example.test', array( WPCPM_Roles::ROLE_MENTOR ) );
$GLOBALS['umeta'][842]          = array( 'wpcpm_mentor_invited' => 1790000000 );
$GLOBALS['invited']             = array();
$GLOBALS['mail_fails']          = true;
$refused                        = WPCPM_Students_Sync::send_invite( 841 );
$refused_again                  = WPCPM_Mentors_Sync::send_invite( 842 );
$GLOBALS['mail_fails']          = false;

ck( 'a refused email answers an outcome of its own, which says what happened and what to do next',
	array( $code_of( $refused ), is_wp_error( $refused ) ? $refused->get_error_message() : '', WPCPM_Mail::invite_outcome( $refused ), WPCPM_Mail::invite_notices()['invite-mail-refused'] ?? null ),
	array( 'wpcpm_invite_refused', 'The site\'s mail host refused the invitation, so nothing was sent, and the link in any earlier invitation no longer works. Send it again once the site\'s email is working.', 'invite-mail-refused', array( 'error', 'The site\'s mail host refused the invitation, so nothing was sent, and the link in any earlier invitation no longer works. Send it again once the site\'s email is working.' ) ) );
ck( 'worded once for each reader in the mail layer: the Administrators on the accounts screens, and an institution\'s members on its dashboard',
	array( method_exists( 'WPCPM_Mail', 'invite_refused_message' ) ? WPCPM_Mail::invite_refused_message() : null, method_exists( 'WPCPM_Mail', 'invite_refused_message' ) ? WPCPM_Mail::invite_refused_message( 'member' ) : null ),
	array( 'The site\'s mail host refused the invitation, so nothing was sent, and the link in any earlier invitation no longer works. Send it again once the site\'s email is working.', 'The invitation could not be sent, and the link in any earlier invitation no longer works. Try again in a few minutes; if it fails again, write to your program contact.' ) );
ck( 'and writes no stamp: an account never invited is still never invited, and one invited before keeps that earlier time',
	array( WPCPM_Mail::last_invited( 841 ), WPCPM_Mail::last_invited( 842 ), $GLOBALS['umeta'][842] ),
	array( 0, 1790000000, array( 'wpcpm_mentor_invited' => 1790000000 ) ) );
ck( 'the lock is let go', array( array_key_exists( $lock_of( 841 ), $GLOBALS['opts'] ), array_key_exists( $lock_of( 842 ), $GLOBALS['opts'] ) ), array( false, false ) );
ck( 'so a second send straight after goes, and is stamped',
	array( WPCPM_Students_Sync::send_invite( 841 ), WPCPM_Mail::last_invited( 841 ) > 0, $GLOBALS['invited'] ),
	array( true, true, array( 841, 842, 841 ) ) );
ck( 'while a send that went still holds the next one to the fifteen minutes', $code_of( WPCPM_Students_Sync::send_invite( 841 ) ), 'wpcpm_invite_too_soon' );

$GLOBALS['users'][843]    = new WP_User( 843, 'A student whose invitation went beside another email that failed', 's843@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['other_fails']   = array( array( 'desk@example.test' ), 'Program Desk <desk@example.test>' );
$beside                   = WPCPM_Students_Sync::send_invite( 843 );
$GLOBALS['other_fails']   = array();
ck( 'another email failing while the invitation is on its way, one another plugin sends from a filter, leaves the invitation sent and stamped',
	array( $beside, WPCPM_Mail::last_invited( 843 ) > 0 ), array( true, true ) );
ck( 'and the listener is there for the one send and no longer', count( $GLOBALS['filters']['wp_mail_failed'] ?? array() ), 0 );

echo "\n=== The queue goes through the same rule ===\n";

// "Send invite" and "Resend invite" on ticked accounts queue them; the queue sends each through the
// rule a row's Resend invite follows, under the account's lock.
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
$GLOBALS['wpdb']       = new WPCPM_Test_Options_Wpdb();
$GLOBALS['users'][844] = new WP_User( 844, 'A queued student another request is sending to', 's844@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['users'][845] = new WP_User( 845, 'A queued student whose email is refused', 's845@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['users'][846] = new WP_User( 846, 'A queued student sent one', 's846@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$held_row              = (string) ( time() + 300 );
$GLOBALS['opts'][ $lock_of( 844 ) ] = $held_row;
$GLOBALS['invited']    = array();
WPCPM_Mail::queue_invites( array( 844, 846 ) );
WPCPM_Mail::drain_queue();

ck( 'a queued account whose lock another request holds is passed over, as one inside the fifteen minutes is: not sent, not queued again, and the lock left to that request',
	array( $GLOBALS['invited'], WPCPM_Mail::queued(), $GLOBALS['opts'][ $lock_of( 844 ) ] ?? null, WPCPM_Mail::last_invited( 844 ) ),
	array( array( 846 ), 0, $held_row, 0 ) );
ck( 'the others are sent under their own lock, each let go',
	array( WPCPM_Mail::last_invited( 846 ) > 0, array_key_exists( $lock_of( 846 ), $GLOBALS['opts'] ), count( preg_grep( '/^INSERT IGNORE INTO wp_options .*wpcpm_invite_lock_846/', $GLOBALS['wpdb']->statements ) ) ),
	array( true, false, 1 ) );

$GLOBALS['invited']    = array();
$GLOBALS['mail_fails'] = true;
WPCPM_Mail::queue_invites( array( 845 ) );
WPCPM_Mail::drain_queue();
$GLOBALS['mail_fails'] = false;
ck( 'a queued account whose email the mail host refuses is not stamped, so the lists show it was never sent one',
	array( $GLOBALS['invited'], WPCPM_Mail::last_invited( 845 ), WPCPM_Mail::queued() ),
	array( array( 845 ), 0, 0 ) );

WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();

// A run of three first invitations: one another request is sending at that moment, one the mail
// host refuses, one sent. The card the run leaves says how many went and how many did not.
$GLOBALS['users'][847]              = new WP_User( 847, 'A run\'s student another request is sending to', 's847@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['users'][848]              = new WP_User( 848, 'A run\'s student whose email is refused', 's848@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['users'][849]              = new WP_User( 849, 'A run\'s student sent one', 's849@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['opts'][ $lock_of( 847 ) ] = (string) ( time() + 300 );
$GLOBALS['invited']                 = array();
$GLOBALS['mail_fails']              = array( 848 );
WPCPM_Mail::queue_invites( array( 847, 848, 849 ) );
WPCPM_Mail::drain_queue();
$GLOBALS['mail_fails']              = false;
$finished_run                       = WPCPM_Mail::run();
ob_start();
WPCPM_Mail::render_invite_card( array( 'action' => 'wpcpm_students_bulk_invite', 'pending' => array(), 'noun' => 'students' ) );
$finished_card = (string) ob_get_clean();

ck( 'a finished run counts the accounts it did not send to, the one held by another request and the one the mail host refused',
	array( $GLOBALS['invited'], $finished_run['total'] ?? null, $finished_run['unsent'] ?? null, ! empty( $finished_run['finished'] ) ),
	array( array( 848, 849 ), 3, 2, true ) );
ck( 'and its card says how many were sent and how many were not',
	false !== strpos( $finished_card, '<strong>Finished: 1 invitation sent to students, 2 not sent.</strong>' ), true );

// An account queued and deleted before its batch came: the queue sends it nothing, and says so.
WPCPM_Mail::dismiss_run();
$GLOBALS['users'][852] = new WP_User( 852, 'A run\'s student whose account is about to go', 's852@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['users'][853] = new WP_User( 853, 'A run\'s student sent one beside it', 's853@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['invited']    = array();
WPCPM_Mail::queue_invites( array( 852, 853 ) );
unset( $GLOBALS['users'][852] );
WPCPM_Mail::drain_queue();
ob_start();
WPCPM_Mail::render_invite_card( array( 'action' => 'wpcpm_students_bulk_invite', 'pending' => array(), 'noun' => 'students' ) );
ck( 'an account gone before its batch came is sent nothing, and the card counts it among those not sent',
	array( $GLOBALS['invited'], WPCPM_Mail::run()['unsent'] ?? null, false !== strpos( (string) ob_get_clean(), '<strong>Finished: 1 invitation sent to students, 1 not sent.</strong>' ) ),
	array( array( 853 ), 1, true ) );

WPCPM_Mail::dismiss_run();
$GLOBALS['users'][850] = new WP_User( 850, 'A run\'s only student, sent one', 's850@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['users'][851] = new WP_User( 851, 'A run\'s other student, sent one', 's851@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
WPCPM_Mail::queue_invites( array( 850, 851 ) );
WPCPM_Mail::drain_queue();
ob_start();
WPCPM_Mail::render_invite_card( array( 'action' => 'wpcpm_students_bulk_invite', 'pending' => array(), 'noun' => 'students' ) );
ck( 'a run that sent every one keeps the sentence it always had',
	array( WPCPM_Mail::run()['unsent'] ?? null, false !== strpos( (string) ob_get_clean(), '<strong>Finished: 2 invitations sent to students.</strong>' ) ), array( 0, true ) );

WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();

// With no words of its own from the audience, the button names people, the noun and the verb agreeing
// with the count: the audience's noun is a plural, which a count of one would not agree with.
$default_label = array();
foreach ( array( 1 => array( 850 ), 2 => array( 850, 851 ) ) as $count => $pending ) {
	ob_start();
	WPCPM_Mail::render_invite_card( array( 'action' => 'wpcpm_students_bulk_invite', 'pending' => $pending, 'noun' => 'students' ) );
	preg_match( '/<button type="submit" class="button button-primary">([^<]*)<\/button>/', (string) ob_get_clean(), $found );
	$default_label[ $count ] = isset( $found[1] ) ? $found[1] : '';
}
ck( 'the card\'s own button words agree with the count, one or more', $default_label, array( 1 => 'Invite 1 person who has never been invited', 2 => 'Invite 2 people who have never been invited' ) );

// Every route that sends one person their invitation at once goes through the one rule that takes
// the lock: the Students, Mentors and Institutions syncs' send_invite() and the sponsor members',
// which a row's Resend invite on each accounts screen and the Institution Dashboard's press reach.
$handed = array();

foreach ( array( 'class-wpcpm-students-sync.php', 'class-wpcpm-mentors-sync.php', 'class-wpcpm-institutions-sync.php', 'class-wpcpm-sponsor-members.php' ) as $file ) {
	$source   = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/' . $file );
	$body     = substr( $source, (int) strpos( $source, 'public static function send_invite(' ) );
	$body     = substr( $body, 0, (int) strpos( $body, "\n\t}\n" ) );
	$handed[] = array( substr_count( $body, 'return WPCPM_Mail::send_invite_now( $user );' ), substr_count( $body, 'wp_new_user_notification(' ), substr_count( $body, 'WPCPM_Mail::may_invite(' ), substr_count( $body, 'stamp_invited(' ) );
}

ck( 'each of the four send_invite() hands the account to that rule once its own refusals have passed, and neither checks, sends nor stamps itself', $handed, array_fill( 0, 4, array( 1, 0, 0, 0 ) ) );

$GLOBALS['invited'] = $before_lock;

/* ---- an invitation an activation held ----------------------------------- */

echo "\n=== The queue's write, under its own lock (LOG-24, 1.123.58) ===\n";

// Every read-modify-write of the queue option runs under one lock: a drain's write-back of the
// queue it spliced, written while a sync queued somebody, used to put back the queue it read and
// lose the one queued meanwhile. Here a drain holds the lock as a queueing arrives: the queueing's
// first try is refused, the stand-in plays the rest of that drain in the moment before the
// queueing's take-over, and the queueing's next try reads the drain's write-back.
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
$GLOBALS['wpdb']    = new WPCPM_Test_Options_Wpdb();
$GLOBALS['invited'] = array();
foreach ( range( 880, 891 ) as $id ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, 'Queued ' . $id, "q$id@example.test", array( WPCPM_Roles::ROLE_STUDENT ) );
}
$GLOBALS['users'][77] = new WP_User( 77, 'Queued meanwhile', 'q77@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
update_option( WPCPM_Mail::QUEUE_OPTION, range( 880, 891 ) );
// The drain has taken the lock and is splicing its batch.
$GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] = (string) ( time() + WPCPM_Mail::QUEUE_LOCK_TTL );
$GLOBALS['wpdb']->before_takeover          = static function () {
	// The drain's own lock, let go only once its write-back is done: what it does under it is the
	// drain_queue() below, which takes the lock again for itself.
	unset( $GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] );
	WPCPM_Mail::drain_queue();
};
WPCPM_Mail::queue_invite( 77 );
ck( 'a queueing during a drain is not lost: the drain\'s write-back keeps the account queued meanwhile',
	array( count( $GLOBALS['invited'] ), WPCPM_Mail::queue(), array_key_exists( WPCPM_Mail::QUEUE_LOCK, $GLOBALS['opts'] ), $GLOBALS['wpdb']->unmodeled ),
	array( WPCPM_Mail::QUEUE_BATCH, array( 890, 891, 77 ), false, array() ) );
ck( 'the lock is never autoloaded, and every write of the queue was made under it',
	array( $GLOBALS['wpdb']->autoload[ WPCPM_Mail::QUEUE_LOCK ] ?? 'gone with its row', count( preg_grep( '/^INSERT IGNORE INTO wp_options .*wpcpm_invite_queue_lock/', $GLOBALS['wpdb']->statements ) ) ),
	array( 'gone with its row', 3 ) );

WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
$GLOBALS['wpdb']    = new WPCPM_Test_Options_Wpdb();
$GLOBALS['invited'] = array();
update_option( WPCPM_Mail::QUEUE_OPTION, range( 880, 885 ) );
$other_drain                               = (string) ( time() + WPCPM_Mail::QUEUE_LOCK_TTL );
$GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] = $other_drain;
WPCPM_Mail::drain_queue();
ck( 'a drain that cannot take the lock sends nothing this run',
	array( $GLOBALS['invited'], WPCPM_Mail::queue(), $GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] ?? null, count( preg_grep( '/^INSERT IGNORE INTO wp_options .*wpcpm_invite_queue_lock/', $GLOBALS['wpdb']->statements ) ) ),
	array( array(), range( 880, 885 ), $other_drain, WPCPM_Mail::QUEUE_LOCK_TRIES ) );

WPCPM_Mail::queue_invite( 77 );
ck( 'and a queueing that cannot take it writes nothing, as an account the queue passed over is left',
	array( WPCPM_Mail::queue(), WPCPM_Mail::queue_invites( array( 77 ) ) ),
	array( range( 880, 885 ), 0 ) );
unset( $GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] );
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();


// The drain emptied the queue in this request, which leaves core's note that the option is not
// there; another request queued fifty since; a sync tick later in this request queues one more.
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
$GLOBALS['wpdb']    = new WPCPM_Test_Options_Wpdb();
$GLOBALS['invited'] = array();
update_option( WPCPM_Mail::QUEUE_OPTION, array( 880 ) );
WPCPM_Mail::drain_queue();
$noted_absent                                 = isset( $GLOBALS['notoptions'][ WPCPM_Mail::QUEUE_OPTION ] );
$GLOBALS['opts'][ WPCPM_Mail::QUEUE_OPTION ] = range( 1001, 1050 );
WPCPM_Mail::queue_invite( 77 );
ck( 'a queueing after this request deleted the empty queue still sees what another request queued since',
	array( $noted_absent, WPCPM_Mail::queue() ),
	array( true, array_merge( range( 1001, 1050 ), array( 77 ) ) ) );

WPCPM_Mail::clear_queue();
update_option( WPCPM_Mail::QUEUE_OPTION, array( 880 ) );
WPCPM_Mail::drain_queue();
$GLOBALS['opts'][ WPCPM_Mail::QUEUE_OPTION ] = range( 1001, 1050 );
ck( 'and so does a bulk queueing', array( WPCPM_Mail::queue_invites( array( 77 ) ), WPCPM_Mail::queue() ), array( 1, array_merge( range( 1001, 1050 ), array( 77 ) ) ) );
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();

// A drain that cannot take the lock books the next drain itself: the request holding the lock may be
// a queueing that adds nobody, which books none.
$GLOBALS['wpdb']                           = new WPCPM_Test_Options_Wpdb();
update_option( WPCPM_Mail::QUEUE_OPTION, range( 880, 885 ) );
wp_clear_scheduled_hook( WPCPM_Mail::CRON_QUEUE );
$GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] = (string) ( time() + WPCPM_Mail::QUEUE_LOCK_TTL );
WPCPM_Mail::drain_queue();
ck( 'a drain that cannot take the lock books the next drain', array( false !== wp_next_scheduled( WPCPM_Mail::CRON_QUEUE ), WPCPM_Mail::queue() ), array( true, range( 880, 885 ) ) );
unset( $GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] );
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
wp_clear_scheduled_hook( WPCPM_Mail::CRON_QUEUE );

echo "\n=== A Stop, under the queue's lock (the fix wave of 1.123.58) ===\n";

if ( ! function_exists( 'wp_get_referer' ) ) {
	function wp_get_referer() { return 'https://example.test/wp-admin/admin.php?page=wpcpm-mentors'; }
}
if ( ! function_exists( 'remove_query_arg' ) ) {
	function remove_query_arg( $key, $url ) { return $url; }
}

/**
 * Press Stop on the invitations card, as an Administrator on the Mentors screen, and answer the
 * outcome it left on that screen's channel.
 *
 * @return string
 */
function pressed_stop() {
	$was_uid  = $GLOBALS['uid'];
	$was_post = $_POST;

	$GLOBALS['uid']    = 7;
	$GLOBALS['manage'] = array( 7 );
	$_POST             = array( WPCPM_Mail::FLASH_FIELD => 'wpcpm_mentors' );
	unset( $GLOBALS['umeta'][7][ WPCPM_Flash::META ] );

	try {
		WPCPM_Mail::handle_stop();
	} catch ( Exception $e ) {
		unset( $e );
	}

	$said = $GLOBALS['umeta'][7][ WPCPM_Flash::META ]['wpcpm_mentors'] ?? '';

	$GLOBALS['uid'] = $was_uid;
	$_POST          = $was_post;

	return (string) $said;
}

// A drain holds the lock with fifty waiting: it has spliced its ten and is about to write back the
// forty it did not send. A Stop pressed then used to delete the queue beside it, and the write-back
// brought the forty back, for the next drains to send while the card said "stopped".
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
$GLOBALS['wpdb'] = new WPCPM_Test_Options_Wpdb();
update_option( WPCPM_Mail::QUEUE_OPTION, range( 1001, 1050 ) );
update_option( WPCPM_Mail::RUN_OPTION, array( 'total' => 50, 'started' => time(), 'finished' => 0, 'unsent' => 0 ) );
$GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] = (string) ( time() + WPCPM_Mail::QUEUE_LOCK_TTL );
$drain_writes_back                         = static function () {
	update_option( WPCPM_Mail::QUEUE_OPTION, range( 1011, 1050 ), false );
	unset( $GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] );
};
$GLOBALS['wpdb']->before_takeover = $drain_writes_back;
$stopped                          = pressed_stop();
// The drain finishes after the Stop, when the Stop did not wait for it.
if ( array_key_exists( WPCPM_Mail::QUEUE_LOCK, $GLOBALS['opts'] ) ) {
	$drain_writes_back();
}
ck( 'Stop clears the queue under the lock, so a drain\'s write-back cannot bring it back',
	array( $stopped, WPCPM_Mail::queue(), WPCPM_Mail::run(), array_key_exists( WPCPM_Mail::QUEUE_LOCK, $GLOBALS['opts'] ), $GLOBALS['wpdb']->unmodeled ),
	array( 'invites-stopped', array(), array(), false, array() ) );

// A drain, or anything else, holds the lock through every one of the Stop's tries.
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
$GLOBALS['wpdb']                             = new WPCPM_Test_Options_Wpdb();
update_option( WPCPM_Mail::QUEUE_OPTION, range( 1001, 1050 ) );
$held_run                                    = array( 'total' => 50, 'started' => time(), 'finished' => 0, 'unsent' => 0 );
update_option( WPCPM_Mail::RUN_OPTION, $held_run );
$GLOBALS['cron'][ WPCPM_Mail::CRON_QUEUE ]   = time() + 60;
$other_holder                                = (string) ( time() + WPCPM_Mail::QUEUE_LOCK_TTL );
$GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ]   = $other_holder;
$stopped                                     = pressed_stop();
ck( 'a Stop that cannot take the lock leaves the run and says to press again',
	array( $stopped, WPCPM_Mail::queue(), WPCPM_Mail::run(), false !== wp_next_scheduled( WPCPM_Mail::CRON_QUEUE ), $GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] ?? null, count( preg_grep( '/^INSERT IGNORE INTO wp_options .*wpcpm_invite_queue_lock/', $GLOBALS['wpdb']->statements ) ) ),
	array( 'invites-stop-busy', range( 1001, 1050 ), $held_run, true, $other_holder, WPCPM_Mail::CLEAR_LOCK_TRIES ) );
ck( 'and an uninstall clears the queue all the same, the lock held or not', array( WPCPM_Mail::clear_queue( true ), WPCPM_Mail::queue() ), array( true, array() ) );
unset( $GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] );
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
wp_clear_scheduled_hook( WPCPM_Mail::CRON_QUEUE );

// A queueing the lock refused says so: `queue_invite()` answers `QUEUE_BUSY`, and `queue_was_busy()`
// tells a bulk queueing's 0 apart from accounts invited before.
$GLOBALS['wpdb']                           = new WPCPM_Test_Options_Wpdb();
$GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] = (string) ( time() + WPCPM_Mail::QUEUE_LOCK_TTL );
$busy_one                                  = WPCPM_Mail::queue_invite( 77 );
$busy_one_said                             = WPCPM_Mail::queue_was_busy();
$busy_many                                 = WPCPM_Mail::queue_invites( array( 77 ) );
$busy_many_said                            = WPCPM_Mail::queue_was_busy();
unset( $GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] );
$free_one       = WPCPM_Mail::queue_invite( 77 );
$free_one_said  = WPCPM_Mail::queue_was_busy();
$again_one      = WPCPM_Mail::queue_invite( 77 );
$free_many      = WPCPM_Mail::queue_invites( array( 77 ) );
$free_many_said = WPCPM_Mail::queue_was_busy();
ck( 'a queueing the lock refused answers that it was busy, distinct from queued and from waiting already',
	array( $busy_one, $busy_one_said, $busy_many, $busy_many_said, $free_one, $free_one_said, $again_one, $free_many, $free_many_said ),
	array( WPCPM_Mail::QUEUE_BUSY, true, 0, true, 1, false, 0, 0, false ) );
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
wp_clear_scheduled_hook( WPCPM_Mail::CRON_QUEUE );

echo "\n=== An invitation an activation held ===\n";

// An account an activation of a mentor application linked by its WordPress.org username alone, or
// with another account answering for the applicant, holds the Mentor role and was never invited, but
// its invitation carries the welcome's private links, so it waits for an Administrator to confirm
// the account is the person's (rulings R5 and P9b): no bulk route sends it, and the account's own row
// does, which lets go of the hold.
$before_held = $GLOBALS['invited'];
$held_key    = WPCPM_Mentor_Provision::USER_INVITE_HELD;
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
$GLOBALS['invited']    = array();
$GLOBALS['users'][860] = new WP_User( 860, 'A mentor whose invitation is held', 'm860@example.test', array( WPCPM_Roles::ROLE_MENTOR ) );
$GLOBALS['users'][861] = new WP_User( 861, 'A mentor beside it', 'm861@example.test', array( WPCPM_Roles::ROLE_MENTOR ) );
$GLOBALS['users'][862] = new WP_User( 862, 'A mentor held, whose email is refused', 'm862@example.test', array( WPCPM_Roles::ROLE_MENTOR ) );
update_user_meta( 860, $held_key, 'login' );
update_user_meta( 862, $held_key, 'record' );

ck( 'the key is the provision class\'s, beside its other two', $held_key, 'wpcpm_mentor_invite_held' );
ck( 'the bulk invite passes over an account whose invitation an activation held, and queues the one beside it',
	array( WPCPM_Mail::queue_invites( array( 860, 861 ) ), WPCPM_Mail::queue() ), array( 1, array( 861 ) ) );
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
// Queued as a ticked Resend invite queues an account, or before the activation held it.
WPCPM_Mail::queue_invite( 860 );
WPCPM_Mail::drain_queue();
ck( 'and the queue, which a held account could reach another way, sends it nothing, stamps nothing and keeps the hold',
	array( $GLOBALS['invited'], WPCPM_Mail::last_invited( 860 ), WPCPM_Mail::queued(), get_user_meta( 860, $held_key ) ),
	array( array(), 0, 0, 'login' ) );
$sent_held = WPCPM_Mentors_Sync::send_invite( 860 );
ck( 'the account\'s own row on the Mentors screen sends it, and lets go of the hold',
	array( $sent_held, $GLOBALS['invited'], metadata_exists( 'user', 860, $held_key ) ), array( true, array( 860 ), false ) );
$GLOBALS['invited']    = array();
$GLOBALS['mail_fails'] = array( 862 );
$refused_held          = WPCPM_Mentors_Sync::send_invite( 862 );
$GLOBALS['mail_fails'] = false;
ck( 'while one the mail host refused keeps it, so no bulk route sends it meanwhile',
	array( is_wp_error( $refused_held ) ? $refused_held->get_error_code() : $refused_held, metadata_exists( 'user', 862, $held_key ) ), array( 'wpcpm_invite_refused', true ) );

WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
$GLOBALS['invited'] = $before_held;

/* ---- inviting one institution ------------------------------------------- */

echo "\n=== Inviting one institution ===\n";

// The Students screen can be narrowed to an institution so an invitation reaches one cohort
// rather than every student on the site. The narrowing has to hold at the *send*, not only in the
// list: the button posts to `admin-post.php`, which never sees the screen's query string, so a
// handler reading the filter from the URL would quietly send to everybody.

// Written as the sync writes it, so `get_program()` is the real one reading its real meta key.
foreach ( array(
	701 => 'Institution 92',
	702 => 'Institution 92',
	703 => 'Institution 16',
	704 => '',
) as $id => $institution ) {
	update_user_meta( $id, WPCPM_Students_Sync::META_PROGRAM, array( 'institution' => $institution ) );
}

// 705 gets no row at all - the other way a student can be incomplete.

$everyone = array( 701, 702, 703, 704, 705 );

ck( 'one institution is the students in it',
    WPCPM_Mail::only_institution( $everyone, 'Institution 92' ),
    array( 701, 702 ) );

ck( 'and a different one is a different set',
    WPCPM_Mail::only_institution( $everyone, 'Institution 16' ), array( 703 ) );

// The unfiltered screen still invites everybody, so the empty string cannot mean "nobody".
ck( 'no filter means no narrowing', WPCPM_Mail::only_institution( $everyone, '' ), $everyone );
ck( 'and whitespace is no filter either', WPCPM_Mail::only_institution( $everyone, '   ' ), $everyone );

// A name nobody carries reaches nobody. It arrives from a posted field, so it is matched against
// what the site holds rather than trusted - the failure has to be an empty send, not a wide one.
ck( 'an institution nobody is at reaches nobody',
    WPCPM_Mail::only_institution( $everyone, 'Somewhere Else' ), array() );

// A student with no institution, or no program row at all, is not swept into somebody else's
// cohort - the two ways a row can be incomplete.
ck( 'a student with no institution is in no institution',
    WPCPM_Mail::only_institution( array( 704, 705 ), 'Institution 16' ), array() );

/* ---- the welcome email -------------------------------------------------- */

echo "\n=== The invitation template ===\n";

$core = array(
	'to'      => 'lu@example.test',
	'subject' => '[%s] Login Details',
	// What WordPress 6.5, the plugin's floor, prints: the username, the keyed link, then the plain
	// login page on a line of its own.
	'message' => "Username: lu\r\n\r\nTo set your password, visit the following address:\r\n\r\nhttps://example.test/reset\r\n\r\nhttps://example.test/wp-login.php\r\n",
	'headers' => '',
);

// What WordPress 7.1 prints: the keyed link alone, the username inside it and no login page.
$core_71 = array(
	'to'      => 'lu@example.test',
	'subject' => '[%s] Login Details',
	'message' => "To set your password, visit the following address:\r\n\r\nhttps://example.test/wp-login.php?login=adaexample&key=k&action=rp\r\n",
	'headers' => '',
);

$student = WPCPM_Mail::welcome_email( $core, $GLOBALS['users'][30], 'WordPress Education Dashboard' );
$mentor  = WPCPM_Mail::welcome_email( $core, $GLOBALS['users'][20], 'WordPress Education Dashboard' );

ck( 'the student subject names the program, not "Login Details"',
    array( $student['subject'] ), array( '[WordPress Education Dashboard] Welcome to the WordPress Credits Program' ) );
ck( 'the mentor gets a different subject',
    array( $mentor['subject'] ), array( '[WordPress Education Dashboard] Your mentor account is ready' ) );
ck( 'both keep the reset link WordPress generated',
    array(
        false !== strpos( $student['message'], 'https://example.test/reset' ),
        false !== strpos( $mentor['message'], 'https://example.test/reset' ),
    ),
    array( true, true ) );
ck( 'both keep the username',
    array( false !== strpos( $student['message'], 'Username: lu' ) ), array( true ) );
ck( 'both say what to do when the link has expired',
    array(
        false !== strpos( $student['message'], 'Lost your password?' ),
        false !== strpos( $mentor['message'], 'Lost your password?' ),
    ),
    array( true, true ) );
ck( 'both say that only the newest of several emails works',
    array(
        false !== strpos( $student['message'], 'use the newest' ),
        false !== strpos( $mentor['message'], 'use the newest' ),
    ),
    array( true, true ) );
ck( 'the two audiences are told different things',
    array( $student['message'] === $mentor['message'] ), array( false ) );

// The Start here page (student automation, Release B): the student's invitation names it above the
// Student Report Card line while the page is published, and is the invitation it was when there is none.
// The page answers through the option and these two lookups, for this block alone.
if ( ! function_exists( 'get_post_status' ) ) {
	function get_post_status( $id ) { return 'publish' === ( $GLOBALS['start_page_status'] ?? '' ) ? 'publish' : false; }
	function get_permalink( $id ) { return 321 === (int) $id ? 'https://example.test/start-here/' : 'https://example.test/student-report-card/'; }
}
$GLOBALS['start_page_status']              = 'publish';
$GLOBALS['opts']['wpcpm_student_page_id'] = 322;
unset( $GLOBALS['opts']['wpcpm_start_here_page_id'] );
$without_start = WPCPM_Mail::welcome_email( $core, $GLOBALS['users'][30], 'WordPress Education Dashboard' );
$GLOBALS['opts']['wpcpm_start_here_page_id'] = 321;
$with_start                                  = WPCPM_Mail::welcome_email( $core, $GLOBALS['users'][30], 'WordPress Education Dashboard' );
$mentor_start                                = WPCPM_Mail::welcome_email( $core, $GLOBALS['users'][20], 'WordPress Education Dashboard' );
unset( $GLOBALS['opts']['wpcpm_start_here_page_id'], $GLOBALS['opts']['wpcpm_student_page_id'] );
$GLOBALS['start_page_status'] = '';

ck( 'welcome_has_start_link: the student\'s invitation names the Start here page above the Student Report Card line',
    array( false !== strpos( $with_start['message'], "Your first week, step by step:\r\nhttps://example.test/start-here/\r\n" ), strpos( $with_start['message'], 'step by step:' ) < strpos( $with_start['message'], 'Your Student Report Card:' ) ), array( true, true ) );
ck( 'welcome_without_page_unchanged: with no published page the line and its label are both left out',
    array( false !== strpos( $without_start['message'], 'step by step' ), false !== strpos( $without_start['message'], 'start-here' ), false !== strpos( $without_start['message'], "newest.\r\n\r\nYour Student Report Card:" ) ), array( false, false, true ) );
ck( 'and no other audience is given the line',
    array( false !== strpos( $mentor_start['message'], 'step by step' ), false !== strpos( $mentor_start['message'], 'start-here' ) ), array( false, false ) );

// WordPress 7.1 dropped the username line and the login page from its email, and the sentence
// that named "the two addresses above" was left naming one (a mentor's screenshot, 14 September
// 2026). The template says what the link does and supplies what core no longer prints.
$mentor_71 = WPCPM_Mail::welcome_email( $core_71, $GLOBALS['users'][20], 'WordPress Education Dashboard' );

ck( 'on WordPress 7.1 the email names the username core left out, once, and says what the link does',
    array(
        substr_count( $mentor_71['message'], 'Your username is adaexample.' ),
        substr_count( $mentor_71['message'], 'The link above sets your password and stops working after a day.' ),
        false !== strpos( $mentor_71['message'], 'Of the two addresses above' ),
    ),
    array( 1, 1, false ) );
ck( 'and prints the login page on a line of its own, once, apart from the keyed link',
    array(
        substr_count( $mentor_71['message'], "\r\nhttps://example.test/wp-login.php\r\n" ),
        substr_count( $mentor_71['message'], 'https://example.test/wp-login.php?login=adaexample&key=k&action=rp' ),
        false !== strpos( $mentor_71['message'], 'Lost your password?' ),
    ),
    array( 1, 1, true ) );
ck( 'on WordPress 6.5 the username core printed stands alone, and the login page still appears once',
    array(
        substr_count( $mentor['message'], 'Username: lu' ),
        substr_count( $mentor['message'], 'Your username is' ),
        substr_count( $mentor['message'], "\r\nhttps://example.test/wp-login.php\r\n" ),
        false !== strpos( $mentor['message'], 'Of the two addresses above' ),
    ),
    array( 1, 0, 1, false ) );

$stranger = new WP_User( 50, 'Someone Else', 'else@example.test', array( 'subscriber' ) );
$left     = WPCPM_Mail::welcome_email( $core, $stranger, 'Site' );
ck( 'an account that is not ours is left alone', array( $left === $core ), array( true ) );

// The third audience. An account holding only the institution role was "not one of ours" and
// went out as WordPress's bare "Login Details", which is the bug these pin.
$GLOBALS['users'][70] = new WP_User( 70, 'Oscar Example Contact', 'contact@oscar.example', array( WPCPM_Roles::ROLE_INSTITUTION ) );

$institution = WPCPM_Mail::welcome_email( $core, $GLOBALS['users'][70], 'WordPress Education Dashboard' );

ck( 'an institution account is one of ours', array( $institution === $core ), array( false ) );
ck( 'and its subject says whose account it is',
    array( $institution['subject'] ), array( '[WordPress Education Dashboard] Your institution account is ready' ) );
ck( 'it keeps the username and the reset link WordPress generated',
    array( false !== strpos( $institution['message'], 'Username: lu' ), false !== strpos( $institution['message'], 'https://example.test/reset' ) ),
    array( true, true ) );
ck( 'a new institution is told the agreement is the first step',
    array(
        false !== strpos( $institution['message'], 'Collaboration Agreement' ),
        false !== strpos( $institution['message'], 'generate' ),
        false !== strpos( $institution['message'], 'on file' ),
    ),
    array( true, true, false ) );
ck( 'and the institution wording is its own',
    array( $institution['message'] === $mentor['message'], $institution['message'] === $student['message'] ), array( false, false ) );

// The account the queue stamps for two audiences is sent one template all the same, chosen in the
// template's own order: the template is what the person reads, the stamps what the lists read.
$mentor_member = WPCPM_Mail::welcome_email( $core, $GLOBALS['users'][604], 'WordPress Education Dashboard' );

ck( 'an account holding the Mentor and Institution roles is sent the mentor\'s invitation, whatever it is stamped for',
    array( $mentor_member['subject'], $mentor_member['message'] === $mentor['message'] ),
    array( '[WordPress Education Dashboard] Your mentor account is ready', true ) );

// The context is observed the way production observes it: WordPress calls `wp_mail()` itself
// straight after the filter, and the capture takes what the filter left behind.
WPCPM_Mail::welcome_email( $core, $GLOBALS['users'][70], 'Site' );
wp_mail( 'contact@oscar.example', $institution['subject'], $institution['message'] );
ck( 'the invitation carries an institution\'s context to the mail log', array( end( $GLOBALS['mail'] )['context'] ), array( 'invite-institution' ) );

// The agreement module answers `is_settled()` once it exists; the next phase ships it and the
// members module beside it. A legacy institution whose agreement is already on file must not
// be told to produce one. Stand-ins, declared here rather than with the other stubs so that the
// invitation above was first built without them - the way it is in the plugin today.
if ( ! class_exists( 'WPCPM_Institution_Members' ) ) {
	/** Stands in for the members module: which institution an account belongs to. */
	class WPCPM_Institution_Members { public static function institution_of( $user ) { return $GLOBALS['institution_of'][ $user->ID ] ?? ''; } }
	/** Stands in for the agreement module: whether that institution's agreement is on file. */
	class WPCPM_Institution_Agreement { public static function is_settled( $record ) { return in_array( $record, $GLOBALS['settled'] ?? array(), true ); } }
}
$GLOBALS['institution_of'] = array( 70 => 'recLEGACY' );
$GLOBALS['settled']        = array( 'recLEGACY' );
$on_file                   = WPCPM_Mail::welcome_email( $core, $GLOBALS['users'][70], 'WordPress Education Dashboard' );

ck( 'an institution whose agreement is on file is told its account is open',
    array(
        false !== strpos( $on_file['message'], 'on file' ),
        false !== stripos( $on_file['message'], 'generat' ),
        false !== strpos( $on_file['message'], 'upload' ),
        $on_file['subject'],
    ),
    array( true, false, false, '[WordPress Education Dashboard] Your institution account is ready' ) );

// Two templates since 1.122.19, because the two say different things, and each is named in the log by
// its own id.
WPCPM_Mail::welcome_email( $core, $GLOBALS['users'][70], 'Site' );
wp_mail( 'contact@oscar.example', $on_file['subject'], $on_file['message'] );
ck( 'and that invitation is the registry\'s second institution template, under its own id in the mail log', end( $GLOBALS['mail'] )['context'], 'invite-institution-settled' );

// WordPress runs the subject through sprintf() with the site's name once more before sending it, so a
// "%" in the name came back as a format: "100% Credits" failed the send with a ValueError.
$percent = WPCPM_Mail::welcome_email( $core, $GLOBALS['users'][30], '100% Credits' );
$as_sent = null;
try {
	$as_sent = sprintf( $percent['subject'], '100% Credits' );
} catch ( Throwable $e ) {
	$as_sent = get_class( $e );
}
ck( 'a "%" in the site\'s name survives WordPress\'s own sprintf() of the subject', $as_sent, '[100% Credits] Welcome to the WordPress Credits Program' );

// The dashboard line. There is no institution dashboard until Phase 1, and until there is one
// there must be no line pointing at it. The stand-in below is declared here rather than with
// the other stubs so the invitation is first built with no such page at all - the way it is in
// the plugin today - and only then with one.
ck( 'no dashboard line while the module has no page',
    array( false !== strpos( $institution['message'], 'Your Institution Dashboard:' ) ), array( false ) );

if ( ! class_exists( 'WPCPM_Institutions_Dashboard' ) ) {
	/** Stands in for the module once it has a page; empty means the page is not set up yet. */
	class WPCPM_Institutions_Dashboard { public static function page_url() { return $GLOBALS['institution_page'] ?? ''; } }
}

$GLOBALS['institution_page'] = '';
$no_page                     = WPCPM_Mail::welcome_email( $core, $GLOBALS['users'][70], 'Site' );
$GLOBALS['institution_page'] = 'https://example.test/institution-dashboard/';
$with_page                   = WPCPM_Mail::welcome_email( $core, $GLOBALS['users'][70], 'Site' );

ck( 'nor while the page answers with nothing',
    array( false !== strpos( $no_page['message'], 'Your Institution Dashboard:' ) ), array( false ) );
ck( 'and the line appears once there is a page to point at',
    array( false !== strpos( $with_page['message'], "Your Institution Dashboard:\r\nhttps://example.test/institution-dashboard/" ) ), array( true ) );

// Same page, different job: before the agreement is accepted the dashboard is where the
// signed copy goes, and the line says so.
$GLOBALS['settled'] = array();
$to_upload          = WPCPM_Mail::welcome_email( $core, $GLOBALS['users'][70], 'Site' );
$GLOBALS['settled'] = array( 'recLEGACY' );

ck( 'an institution still to sign is pointed at the same page as the place to upload',
    array(
        false !== strpos( $to_upload['message'], "Where the agreement is uploaded:\r\nhttps://example.test/institution-dashboard/" ),
        false !== strpos( $to_upload['message'], 'Your Institution Dashboard:' ),
        false !== strpos( $to_upload['message'], 'once it is in place' ),
        false !== strpos( $with_page['message'], 'once it is in place' ),
    ),
    array( true, false, true, false ) );

// The fourth audience: a sponsor's representative. Built the way the suite builds its
// institution user - a bare WP_User carrying only the role - and mailed to the address the
// design spec pins for every test send (design spec of 4 September 2026, section 5.3).
$sponsor_email = array(
	'to'      => 'administrator@example.test',
	'subject' => 'x',
	'message' => "Username: rep\r\nhttps://example.test/wp-login.php?action=rp&key=k",
	'headers' => '',
);
$sponsor = new WP_User( 80, 'Sponsor Rep', 'rep@sponsor.example.test', array( WPCPM_Roles::ROLE_SPONSOR ) );

// The Sponsor Dashboard's class is not loaded here; it is stood in the way the institution
// dashboard was above, so the label is proven present rather than merely not fatal.
if ( ! class_exists( 'WPCPM_Sponsors_Dashboard' ) ) {
	/** Stands in for the Sponsor Dashboard's class, which this suite does not load. */
require_once __DIR__ . '/stubs/sponsor-card-url.php';
	class WPCPM_Sponsors_Dashboard {
	const VIEW_ARG         = 'wpcpm_view';
	const VIEW_OFFERS      = 'offers';
	const VIEW_SPONSORSHIP = 'sponsorship';
	public static function card_url( $card, $record = '', $item = '' ) { return wpcpm_test_sponsor_card_url( self::page_url(), $card, $record, $item ); }
	 public static function page_url() { return 'https://example.test/sponsor-dashboard/'; } }
}

$sponsor_mail = WPCPM_Mail::welcome_email( $sponsor_email, $sponsor, 'Site' );

ck( 'a sponsor gets the sponsor subject', $sponsor_mail['subject'], '[Site] Your sponsor account is ready' );
ck( 'and the sponsor opening', false !== strpos( $sponsor_mail['message'], 'set up as a sponsor of the WordPress Credits Program' ), true );
ck( 'and the dashboard label, when the page exists', false !== strpos( $sponsor_mail['message'], 'Your Sponsor Dashboard:' ), true );

WPCPM_Mail::welcome_email( $sponsor_email, $sponsor, 'Site' );
wp_mail( 'rep@sponsor.example.test', $sponsor_mail['subject'], $sponsor_mail['message'] );
ck( 'the invitation carries a sponsor\'s context to the mail log', array( end( $GLOBALS['mail'] )['context'] ), array( 'invite-sponsor' ) );

/* ---- calendar invitations ---------------------------------------------- */

echo "\n=== Calendar invitations ===\n";

$facts = array(
	'id'         => 77,
	'start'      => 1786000000,
	'end'        => 1786001800,
	'mentor_id'  => 20,
	'student_id' => 30,
	'record'     => 'recSTUDENT1234567',
	'name'       => 'Lu Example',
	'zone'       => 'Asia/Tokyo',
	'topic'      => "Reviewing my first PR;\nwith a newline, and a comma",
	'booked'     => 1785000000,
);

$request = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $GLOBALS['users'][20], $GLOBALS['users'][30], 'Mentor call', "Line one\nLine two", 'https://meet.example.test/room' );
$cancel  = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_CANCEL, $GLOBALS['users'][20], $GLOBALS['users'][30], 'Mentor call', 'Gone', '' );

ck( 'a booking is a REQUEST and a cancellation a CANCEL',
    array(
        false !== strpos( $request, 'METHOD:REQUEST' ),
        false !== strpos( $cancel, 'METHOD:CANCEL' ),
        false !== strpos( $cancel, 'STATUS:CANCELLED' ),
    ),
    array( true, true, true ) );

// The single most important property in the file: a cancellation that does not carry the
// booking's own UID adds a second event to the calendar instead of withdrawing the first.
ck( 'both name the same event',
    array( WPCPM_ICS::uid( 77 ), false !== strpos( $request, 'UID:' . WPCPM_ICS::uid( 77 ) ), false !== strpos( $cancel, 'UID:' . WPCPM_ICS::uid( 77 ) ) ),
    array( 'wpcpm-call-77@example.test', true, true ) );
ck( 'and the cancellation outranks the booking',
    array( false !== strpos( $request, 'SEQUENCE:0' ), false !== strpos( $cancel, 'SEQUENCE:1' ) ),
    array( true, true ) );

// A session that is moved is sent again with the same UID, so the revision has to climb or a
// calendar holding the original is entitled to treat the move as a stale duplicate and keep the
// old time. This is what makes editing a group session reach the students rather than only the
// mentor's screen.
$moved  = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $GLOBALS['users'][20], $GLOBALS['users'][30], 'Mentor call', 'Moved', '', 2 );
$again  = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $GLOBALS['users'][20], $GLOBALS['users'][30], 'Mentor call', 'Moved twice', '', 3 );
$scrubbed = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $GLOBALS['users'][20], $GLOBALS['users'][30], 'Mentor call', 'Nonsense', '', -5 );

ck( 'a moved session carries the revision it was given',
    array( false !== strpos( $moved, 'SEQUENCE:2' ), false !== strpos( $again, 'SEQUENCE:3' ) ),
    array( true, true ) );
ck( 'and keeps the UID it was booked under, so it moves rather than duplicating',
    substr_count( $moved, WPCPM_ICS::uid( $facts['id'] ) ) > 0, true );
ck( 'a nonsense revision cannot go below zero', false !== strpos( $scrubbed, 'SEQUENCE:0' ), true );
ck( 'and a booking with no revision still reads as the first one',
    false !== strpos( $request, 'SEQUENCE:0' ), true );

ck( 'times are UTC, not a floating local time',
    array( false !== strpos( $request, 'DTSTART:' . gmdate( 'Ymd\THis\Z', 1786000000 ) ), false !== strpos( $request, 'TZID' ) ),
    array( true, false ) );

ck( 'the meeting link is the location',
    array( false !== strpos( $request, 'LOCATION:https://meet.example.test/room' ) ), array( true ) );

ck( 'semicolons, commas and newlines in a description are escaped',
    array(
        false !== strpos( $request, 'DESCRIPTION:Line one\nLine two' ),
        // A raw newline would end the property and produce an unparseable file.
        (bool) preg_match( '/DESCRIPTION:[^\r\n]*\r\n(?! )/', $request ),
    ),
    array( true, true ) );

// Every line has to be CRLF and at most 75 octets, counted in bytes.
$too_long = array();
foreach ( explode( "\r\n", trim( $request ) ) as $line ) {
	if ( strlen( $line ) > 75 ) { $too_long[] = $line; }
}
ck( 'every line is folded to 75 octets', array( count( $too_long ) ), array( 0 ) );
ck( 'lines are CRLF-delimited', array( false !== strpos( $request, "\r\n" ), false !== strpos( str_replace( "\r\n", '', $request ), "\n" ) ), array( true, false ) );

// Folding on a byte boundary in the middle of a multi-byte character makes a file some
// calendars refuse outright, and a mentor with an accent in their name is enough to hit it.
$accented = new WP_User( 60, str_repeat( 'Zoë Ćwiąkalski ', 8 ), 'zoe@example.test' );
$folded   = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $accented, $GLOBALS['users'][30], str_repeat( 'Zoë ', 30 ), 'x', '' );
$unfolded = str_replace( "\r\n ", '', $folded );
ck( 'folding never splits a multi-byte character',
    array( $unfolded === mb_convert_encoding( $unfolded, 'UTF-8', 'UTF-8' ) ), array( true ) );

/* ---- the attachment lifecycle ------------------------------------------ */

echo "\n=== The attachment ===\n";

$path = WPCPM_ICS::tempfile( $request );
ck( 'the calendar is written where wp_mail can attach it',
    array( '' !== $path, file_exists( $path ), basename( $path ) ),
    array( true, true, 'mentor-call.ics' ) );

WPCPM_ICS::cleanup( $path );
ck( 'and cleaned up afterwards', array( file_exists( $path ), is_dir( dirname( $path ) ) ), array( false, false ) );

// The ordering assertion: the file must still be on disk when wp_mail sees it. Cleanup
// running first would send every invitation with nothing attached, and nothing in the
// plugin's own output would look wrong.
$GLOBALS['mail'] = array();
WPCPM_Mail::send( 30, 'call-booked', function () use ( $request ) {
	$file = WPCPM_ICS::tempfile( $request );

	return array( 'subject' => 'Booked', 'body' => 'x', 'attachments' => array( $file ), 'cleanup' => array( $file ) );
} );

$attached = $GLOBALS['mail'][0];
ck( 'the attachment exists at the moment it is sent',
    array( count( $attached['attachments'] ), reset( $attached['present'] ) ),
    array( 1, true ) );
ck( 'and is gone once the send is over',
    array( file_exists( reset( $attached['attachments'] ) ) ), array( false ) );

/* ---- a series: one file, every session in it (1.108.0) ------------------ */

echo "\n=== A series in one calendar file ===\n";

$second = $facts;
$second['id']    = 78;
$second['start'] = 1786604800;
$second['end']   = 1786606600;

$many = WPCPM_ICS::build_many( array( $facts, $second ), WPCPM_ICS::METHOD_REQUEST, $GLOBALS['users'][20], $GLOBALS['users'][30], 'Group session', 'Two of them', 'https://meet.example.test/room' );

ck( 'one calendar holds one event per session, each under its own ID with its own start and a first sequence',
    array(
        substr_count( $many, 'BEGIN:VCALENDAR' ),
        substr_count( $many, 'METHOD:REQUEST' ),
        substr_count( $many, 'BEGIN:VEVENT' ),
        substr_count( $many, 'UID:' . WPCPM_ICS::uid( 77 ) ),
        substr_count( $many, 'UID:' . WPCPM_ICS::uid( 78 ) ),
        substr_count( $many, 'DTSTART:' . gmdate( 'Ymd\THis\Z', 1786000000 ) ),
        substr_count( $many, 'DTSTART:' . gmdate( 'Ymd\THis\Z', 1786604800 ) ),
        substr_count( $many, 'SEQUENCE:0' ),
        substr_count( $many, 'LOCATION:https://meet.example.test/room' ),
        substr_count( $many, 'END:VCALENDAR' ),
    ),
    array( 1, 1, 2, 1, 1, 1, 1, 2, 2, 1 ) );

$too_long = array();
foreach ( explode( "\r\n", trim( $many ) ) as $line ) {
	if ( strlen( $line ) > 75 ) { $too_long[] = $line; }
}
ck( 'and every line of it is folded to 75 octets', count( $too_long ), 0 );

/**
 * The lines of one call's event in a calendar file, unfolded, by property name.
 *
 * A property that appears more than once, as `ATTENDEE` does, answers every line of it in order.
 *
 * @param string $ics     The file's contents.
 * @param int    $call_id The call whose event to read.
 * @return array<string,string[]> Property name to its whole lines; empty when the file holds no
 *                                event for that call.
 */
function event_of( $ics, $call_id ) {
	foreach ( explode( 'BEGIN:VEVENT', str_replace( "\r\n ", '', (string) $ics ) ) as $event ) {
		if ( false === strpos( $event, 'UID:' . WPCPM_ICS::uid( $call_id ) . "\r\n" ) ) {
			continue;
		}

		$lines = array();

		foreach ( explode( "\r\n", $event ) as $line ) {
			if ( preg_match( '/^([A-Z-]+)[;:]/', $line, $name ) ) {
				$lines[ $name[1] ][] = $line;
			}
		}

		return $lines;
	}

	return array();
}

// One file joins sessions moved different numbers of times, so each event carries its own
// session's version: a single version for all of them would reach a calendar below what it holds
// for one of them (the deep check of 1.109.1, SESSIONS-3).
$versioned = WPCPM_ICS::build_many(
	array( array_merge( $facts, array( 'sequence' => 4 ) ), array_merge( $second, array( 'sequence' => 1 ) ) ),
	WPCPM_ICS::METHOD_REQUEST,
	$GLOBALS['users'][20],
	$GLOBALS['users'][30],
	'Group session',
	'Two of them',
	''
);

// The deep check of 1.109.1, TESTS-DOCS-5: no suite read DTEND, ORGANIZER, ATTENDEE or SUMMARY, so
// every invitation could end when it starts, or name nobody, and the battery would pass. Read here
// for the single invitation and for every event of a series file, which share `event()`.
$ends_at   = array( 77 => 1786001800, 78 => 1786606600 );
$attendees = array(
	'ATTENDEE;CN="Ada Example";ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:ada@example.test',
	'ATTENDEE;CN="Lu Example";ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:lu@example.test',
);
$read      = array();

foreach ( array( 'single' => array( $request, array( 77 ), 'Mentor call' ), 'series' => array( $many, array( 77, 78 ), 'Group session' ) ) as $which => $file ) {
	foreach ( $file[1] as $call_id ) {
		$event = event_of( $file[0], $call_id );

		$read[ $which . ' ' . $call_id ] = array(
			$event['DTEND'] ?? array(),
			$event['SUMMARY'] ?? array(),
			$event['ORGANIZER'] ?? array(),
			$event['ATTENDEE'] ?? array(),
		);
	}
}

$wanted = array();

foreach ( array( 'single 77' => 'Mentor call', 'series 77' => 'Group session', 'series 78' => 'Group session' ) as $which => $title ) {
	$wanted[ $which ] = array(
		array( 'DTEND:' . gmdate( 'Ymd\THis\Z', $ends_at[ (int) substr( $which, -2 ) ] ) ),
		array( 'SUMMARY:' . $title ),
		array( 'ORGANIZER;CN="Ada Example":mailto:ada@example.test' ),
		$attendees,
	);
}

ck( 'every event ends at its own end, carries its title, the mentor as organizer, and the mentor and the student as its attendees, in a single invitation and in each event of a series file',
    $read, $wanted );

ck( 'each event of a series file carries its own session\'s version',
    array( event_of( $versioned, 77 )['SEQUENCE'] ?? array(), event_of( $versioned, 78 )['SEQUENCE'] ?? array() ),
    array( array( 'SEQUENCE:4' ), array( 'SEQUENCE:1' ) ) );

echo "\n=== A name in the calendar file ===\n";

// A person's name in the file (1.122.25). `param()` replaced a comma, a semicolon and a colon
// with a space although every value is written inside quotes, where all three are legal (RFC 5545,
// 3.2), and a double quote with a space too: a display name of `Ana "Annie" Ruiz, PhD; Lab: A`
// showed in the invitee list as `Ana Annie Ruiz PhD Lab A`. The format has no way to write a double
// quote in a value, so it shows as an apostrophe; RFC 6868's caret form is not used, because
// Outlook shows the carets as they are.

/**
 * Splits one unfolded content line the way a calendar reader does: at the first colon that is not
 * inside double quotes.
 *
 * @param string $line One unfolded content line.
 * @return string[] The property name with its parameters, then the value; the whole line and an
 *                  empty value when no colon stands outside the quotes.
 */
function ics_split( $line ) {
	$quoted = false;

	for ( $i = 0, $length = strlen( $line ); $i < $length; $i++ ) {
		if ( '"' === $line[ $i ] ) {
			$quoted = ! $quoted;
		} elseif ( ':' === $line[ $i ] && ! $quoted ) {
			return array( substr( $line, 0, $i ), substr( $line, $i + 1 ) );
		}
	}

	return array( $line, '' );
}

/**
 * The lines of a property in the event a file holds for call 77, whose value is the given address.
 *
 * @param string $ics      The file's contents.
 * @param string $property `ATTENDEE` or `ORGANIZER`.
 * @param string $address  The address the line points at.
 * @return string[]
 */
function ics_lines_for( $ics, $property, $address ) {
	$found = array();

	foreach ( event_of( $ics, 77 )[ $property ] ?? array() as $line ) {
		if ( 'mailto:' . $address === ics_split( $line )[1] ) {
			$found[] = $line;
		}
	}

	return $found;
}

$ana        = new WP_User( 61, 'Ana &quot;Annie&quot; Ruiz, PhD; Lab: A', 'ana@example.test' );
$ana_as_lu  = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $GLOBALS['users'][20], $ana, 'Mentor call', 'x', '' );
$ana_as_ada = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $ana, $GLOBALS['users'][30], 'Mentor call', 'x', '' );

ck( 'a student\'s name is written as it is: the comma, the semicolon and the colon stay, a double quote shows as an apostrophe',
    ics_lines_for( $ana_as_lu, 'ATTENDEE', 'ana@example.test' ),
    array( 'ATTENDEE;CN="Ana \'Annie\' Ruiz, PhD; Lab: A";ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:ana@example.test' ) );
ck( 'and a mentor\'s, as the organizer and as an attendee',
    array(
        ics_lines_for( $ana_as_ada, 'ORGANIZER', 'ana@example.test' ),
        ics_lines_for( $ana_as_ada, 'ATTENDEE', 'ana@example.test' ),
    ),
    array(
        array( 'ORGANIZER;CN="Ana \'Annie\' Ruiz, PhD; Lab: A":mailto:ana@example.test' ),
        array( 'ATTENDEE;CN="Ana \'Annie\' Ruiz, PhD; Lab: A";ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:ana@example.test' ),
    ) );

// The quotes are the value's delimiters and nothing else: a third one would end the value early, and
// the colon that follows it would be read as the end of the parameters.
$ana_lines = array(
	ics_lines_for( $ana_as_lu, 'ATTENDEE', 'ana@example.test' )[0] ?? '',
	ics_lines_for( $ana_as_ada, 'ORGANIZER', 'ana@example.test' )[0] ?? '',
);
ck( 'the part of each line that holds the name carries exactly two double quotes, and the value after it none',
    array(
        array( substr_count( ics_split( $ana_lines[0] )[0], '"' ), substr_count( ics_split( $ana_lines[0] )[1], '"' ) ),
        array( substr_count( ics_split( $ana_lines[1] )[0], '"' ), substr_count( ics_split( $ana_lines[1] )[1], '"' ) ),
    ),
    array( array( 2, 0 ), array( 2, 0 ) ) );
ck( 'a reader that splits a line at the first colon outside the quotes finds the address after the name\'s own colon',
    array( ics_split( $ana_lines[0] )[1], ics_split( $ana_lines[1] )[1], ics_split( $ana_lines[0] )[0] ),
    array(
        'mailto:ana@example.test',
        'mailto:ana@example.test',
        'ATTENDEE;CN="Ana \'Annie\' Ruiz, PhD; Lab: A";ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;RSVP=FALSE',
    ) );

// The longer name makes a line of 116 octets: it still folds at 75, and the unfolded line is the one above.
$ana_raw  = explode( "\r\n", trim( $ana_as_lu ) );
$ana_long = array_filter( $ana_raw, function ( $line ) { return strlen( $line ) > 75; } );
ck( 'the longer line folds to 75 octets like any other',
    array( count( $ana_long ), count( array_filter( $ana_raw, function ( $line ) { return 0 === strpos( $line, ' ' ); } ) ) > 0 ),
    array( 0, true ) );

// A line break would end the property, and a tab or any other control character has no place in a
// quoted string. Every file line has to stay a property of its own.
$only_properties = function ( $ics ) {
	foreach ( explode( "\r\n", trim( str_replace( "\r\n ", '', $ics ) ) ) as $line ) {
		if ( ! preg_match( '/^[A-Z-]+[;:]/', $line ) ) {
			return false;
		}
	}

	return true;
};
$broken      = new WP_User( 62, "Line\r\nBreak\tTab", 'line@example.test' );
$broken_file = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $GLOBALS['users'][20], $broken, 'Mentor call', 'x', '' );
ck( 'a name with a line break and a tab is one line with single spaces',
    array( ics_lines_for( $broken_file, 'ATTENDEE', 'line@example.test' ), $only_properties( $broken_file ) ),
    array( array( 'ATTENDEE;CN="Line Break Tab";ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:line@example.test' ), true ) );

$hostile      = new WP_User( 63, "Eve\r\nATTENDEE:mailto:evil@example.test", 'eve@example.test' );
$hostile_file = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $GLOBALS['users'][20], $hostile, 'Mentor call', 'x', '' );
ck( 'a name cannot start a property of its own, whatever it holds',
    array(
        count( event_of( $hostile_file, 77 )['ATTENDEE'] ),
        ics_lines_for( $hostile_file, 'ATTENDEE', 'evil@example.test' ),
        ics_lines_for( $hostile_file, 'ATTENDEE', 'eve@example.test' ),
        $only_properties( $hostile_file ),
    ),
    array(
        2,
        array(),
        array( 'ATTENDEE;CN="Eve ATTENDEE:mailto:evil@example.test";ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:eve@example.test' ),
        true,
    ) );

// The NUL is inside the name, not at its end, where `trim()` would take it whatever the class held; the
// others stand at the class's edges (backspace, the last control character, delete) and between them.
$controls      = new WP_User( 64, "Ana\x00\x01Ruiz\x08\x1B\x1F\x7F Lab", 'ctl@example.test' );
$controls_file = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $GLOBALS['users'][20], $controls, 'Mentor call', 'x', '' );
ck( 'any other control character is a space as well',
    array( ics_lines_for( $controls_file, 'ATTENDEE', 'ctl@example.test' ), 1 === preg_match( '/[\x00-\x08\x0B-\x1F\x7F]/', str_replace( "\r\n", '', $controls_file ) ) ),
    array( array( 'ATTENDEE;CN="Ana Ruiz Lab";ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:ctl@example.test' ), false ) );

// And every one of them alone, so no character of the class goes unread between the ones above.
$unspaced = array();

foreach ( array_merge( range( 0, 31 ), array( 127 ) ) as $control ) {
	$alone      = new WP_User( 69, 'Ana' . chr( $control ) . 'Ruiz', 'one@example.test' );
	$alone_file = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $GLOBALS['users'][20], $alone, 'Mentor call', 'x', '' );

	if ( array( 'ATTENDEE;CN="Ana Ruiz";ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:one@example.test' ) !== ics_lines_for( $alone_file, 'ATTENDEE', 'one@example.test' ) ) {
		$unspaced[] = $control;
	}
}

ck( 'each ASCII control character, alone in a name, is a space', $unspaced, array() );

// U+2028, U+2029 and U+0085 are not control characters of the ASCII range the class covers, but a
// reader that splits on Unicode line separators takes each for a line break. Each is a space.
foreach ( array( 'U+2028' => "\xE2\x80\xA8", 'U+2029' => "\xE2\x80\xA9", 'U+0085' => "\xC2\x85" ) as $code => $separator ) {
	$separated      = new WP_User( 67, 'Ana' . $separator . 'Ruiz', 'sep@example.test' );
	$separated_file = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $GLOBALS['users'][20], $separated, 'Mentor call', 'x', '' );

	ck( 'a name holding ' . $code . ' stays one line, the separator a space',
	    array( ics_lines_for( $separated_file, 'ATTENDEE', 'sep@example.test' ), false !== strpos( $separated_file, $separator ) ),
	    array( array( 'ATTENDEE;CN="Ana Ruiz";ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:sep@example.test' ), false ) );
}

// They are matched by bytes, not by a pattern that reads UTF-8: a name that is not valid UTF-8 would
// make such a pattern fail and the whole name vanish, and here it is kept as it came.
$invalid      = new WP_User( 67, "Ana\xC3(Ruiz", 'bad@example.test' );
$invalid_file = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $GLOBALS['users'][20], $invalid, 'Mentor call', 'x', '' );
ck( 'a name that is not valid UTF-8 is kept as it came',
    ics_lines_for( $invalid_file, 'ATTENDEE', 'bad@example.test' ),
    array( "ATTENDEE;CN=\"Ana\xC3(Ruiz\";ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:bad@example.test" ) );

// WordPress stores a double quote as `&quot;`, and a name can reach it as `&#34;` or `&#x22;` as well;
// each ends as an apostrophe. An ampersand is stored as `&amp;`, so `&amp;quot;` is the text `&quot;`
// the person typed: decoded once, it holds no double quote and stays as text.
$entities = array(
	'A &quot;B&quot; C'         => "A 'B' C",
	'A &#34;B&#34; C'           => "A 'B' C",
	'A &#x22;B&#x22; C'         => "A 'B' C",
	'A &amp;quot;B&amp;quot; C' => 'A &quot;B&quot; C',
);
$entity_lines = array();
$entity_wants = array();

foreach ( $entities as $stored => $shown ) {
	$entity_file = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $GLOBALS['users'][20], new WP_User( 68, $stored, 'ent@example.test' ), 'Mentor call', 'x', '' );
	$entity_line = ics_lines_for( $entity_file, 'ATTENDEE', 'ent@example.test' );

	$entity_lines[ $stored ] = array( $entity_line, substr_count( ics_split( $entity_line[0] ?? '' )[0], '"' ) );
	$entity_wants[ $stored ] = array( array( 'ATTENDEE;CN="' . $shown . '";ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:ent@example.test' ), 2 );
}

ck( 'every form a stored double quote can take ends as an apostrophe, and a quote entity typed as text stays text, two double quotes in the name part either way',
    $entity_lines, $entity_wants );

// A double quote alone has nothing else to show: the apostrophe it becomes, in the quotes every value gets.
$lone = new WP_User( 65, '&quot;', 'lone@example.test' );
ck( 'a name of one double quote is one apostrophe in quotes',
    ics_lines_for( WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $GLOBALS['users'][20], $lone, 'Mentor call', 'x', '' ), 'ATTENDEE', 'lone@example.test' ),
    array( 'ATTENDEE;CN="\'";ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:lone@example.test' ) );

// What was written correctly before is written the same: an apostrophe, an ampersand and an angle
// bracket, an accent, and a name of nothing but spaces.
$plain = array(
	'Kai O&#039;Example'     => "Kai O'Example",
	'Ben &amp; Bo &lt;Mentor' => 'Ben & Bo <Mentor',
	'Zoë Ćwiąkalski'         => 'Zoë Ćwiąkalski',
	'   '                    => '',
);
$kept  = array();
$was   = array();

foreach ( $plain as $stored => $shown ) {
	$plain_user = new WP_User( 66, $stored, 'plain@example.test' );
	$plain_file = WPCPM_ICS::build( $facts, WPCPM_ICS::METHOD_REQUEST, $GLOBALS['users'][20], $plain_user, 'Mentor call', 'x', '' );
	$kept[]     = ics_lines_for( $plain_file, 'ATTENDEE', 'plain@example.test' );
	$was[]      = array( 'ATTENDEE;CN="' . $shown . '";ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:plain@example.test' );
}

ck( 'a name that needed no cleaning is written as it was', $kept, $was );


echo "\n=== The series message ===\n";

foreach ( array( 401 => array( 1786000000, 1786001800 ), 402 => array( 1786604800, 1786606600 ) ) as $id => $when ) {
	$session                    = new WP_Post();
	$session->ID                = $id;
	$session->post_type         = WPCPM_Mentor_Calls::POST_TYPE;
	$session->post_content      = 'Release cycle';
	$GLOBALS['posts'][ $id ]    = $session;
	$GLOBALS['pmeta'][ $id ]    = array(
		WPCPM_Mentor_Calls::META_START    => $when[0],
		WPCPM_Mentor_Calls::META_END      => $when[1],
		WPCPM_Mentor_Calls::META_MENTOR   => 20,
		WPCPM_Mentor_Calls::META_CAPACITY => 6,
		WPCPM_Mentor_Calls::META_ZONE     => 'UTC',
		WPCPM_Mentor_Calls::META_STUDENT  => array( 30 ),
	);
}

// The second session's topic was changed apart from the series', so its own invitation reads
// differently from the first's and a file that gave every event the first's text would be caught.
$GLOBALS['posts'][402]->post_content = 'Reading the Codex';

$GLOBALS['mail']                = array();
$GLOBALS['opts']['date_format'] = 'F j, Y';
$GLOBALS['opts']['time_format'] = 'g:i a';
WPCPM_Mentor_Calls::notify_joined_series( array( 401, 402 ), $GLOBALS['users'][20], $GLOBALS['users'][30] );

ck( 'the mentor and the student each get one message, the mentor\'s naming the student and the count, the student\'s the mentor and the count',
    array(
        count( $GLOBALS['mail'] ),
        $GLOBALS['mail'][0]['to'],
        false !== strpos( $GLOBALS['mail'][0]['subject'], 'Lu Example joined your series: 2 sessions' ),
        $GLOBALS['mail'][1]['to'],
        false !== strpos( $GLOBALS['mail'][1]['subject'], 'Group sessions with Ada Example: 2 dates' ),
    ),
    array( 2, 'ada@example.test', true, 'lu@example.test', true ) );

ck( 'the student\'s message lists every date on their clock, the topic, and what the file does',
    array(
        false !== strpos( $GLOBALS['mail'][1]['body'], WPCPM_Mentor_Calls::format_range( 1786000000, 1786001800, new DateTimeZone( 'UTC' ) ) ),
        false !== strpos( $GLOBALS['mail'][1]['body'], WPCPM_Mentor_Calls::format_range( 1786604800, 1786606600, new DateTimeZone( 'UTC' ) ) ),
        false !== strpos( $GLOBALS['mail'][1]['body'], 'Release cycle' ),
        false !== strpos( $GLOBALS['mail'][1]['body'], 'Times are shown in UTC.' ),
        false !== strpos( $GLOBALS['mail'][1]['body'], 'adds all of them to your calendar at once' ),
    ),
    array( true, true, true, true, true ) );

ck( 'each message carries the one file, present when sent and gone after, named for the series',
    array(
        count( $GLOBALS['mail'][0]['attachments'] ),
        reset( $GLOBALS['mail'][0]['present'] ),
        basename( reset( $GLOBALS['mail'][0]['attachments'] ) ),
        file_exists( reset( $GLOBALS['mail'][0]['attachments'] ) ),
        count( $GLOBALS['mail'][1]['attachments'] ),
        reset( $GLOBALS['mail'][1]['present'] ),
    ),
    array( 1, true, 'mentor-sessions.ics', false, 1, true ) );

/**
 * The `DESCRIPTION:` line of one call's event in a calendar file, unfolded.
 *
 * @param string $ics     The file's contents, as it was sent.
 * @param int    $call_id The call whose event to read.
 * @return string The line, or '' when the file holds no event for that call.
 */
function description_of( $ics, $call_id ) {
	foreach ( explode( 'BEGIN:VEVENT', str_replace( "\r\n ", '', (string) $ics ) ) as $event ) {
		if ( false === strpos( $event, 'UID:' . WPCPM_ICS::uid( $call_id ) . "\r\n" ) ) {
			continue;
		}

		foreach ( explode( "\r\n", $event ) as $line ) {
			if ( 0 === strpos( $line, 'DESCRIPTION:' ) ) {
				return $line;
			}
		}
	}

	return '';
}

// The file a series join sends and the file one row's Join sends have to describe the same session
// the same way (the design's section 6): a calendar keyed by UID overwrites the entry it already
// holds, so two descriptions of one session would read differently depending on which arrived last.
$series_file     = reset( $GLOBALS['mail'][1]['contents'] );
$GLOBALS['mail'] = array();

WPCPM_Mentor_Calls::notify_joined( 401, $GLOBALS['users'][20], $GLOBALS['users'][30] );

$single_file = reset( $GLOBALS['mail'][1]['contents'] );

$GLOBALS['mail'] = array();
WPCPM_Mentor_Calls::notify_joined( 402, $GLOBALS['users'][20], $GLOBALS['users'][30] );
$single_second = reset( $GLOBALS['mail'][1]['contents'] );

ck( 'every event in the series file carries the description that session\'s own invitation carries, a session whose topic was changed apart included',
    array(
        'lu@example.test' === $GLOBALS['mail'][1]['to'],
        // A session's own words since the deep check of 1.109.1, SESSIONS-12.
        false !== strpos( description_of( $single_file, 401 ), 'A group session on the WordPress Credits Program with Ada Example.' ),
        description_of( $series_file, 401 ) === description_of( $single_file, 401 ),
        description_of( $series_file, 402 ) === description_of( $single_second, 402 ),
        description_of( $series_file, 402 ) !== description_of( $series_file, 401 ),
        false !== strpos( description_of( $series_file, 402 ), 'Reading the Codex' ),
    ),
    array( true, true, true, true, true, true ) );

// A session is not a one-to-one call, and its mail and calendar said it was (the deep check of
// 1.109.1, SESSIONS-12): the mentor was told "Call booked with your student" without the joiner's
// name, both were told the mentor's own topic was what the student wanted to discuss, and every
// join retitled the mentor's calendar entry with the latest joiner.
$GLOBALS['mail'] = array();
WPCPM_Mentor_Calls::notify_joined( 401, $GLOBALS['users'][20], $GLOBALS['users'][30] );

$join_mentor  = $GLOBALS['mail'][0];
$join_student = $GLOBALS['mail'][1];

ck( 'a join names the joiner to the mentor and the session to both, in the subject and the first line',
    array(
        $join_mentor['subject'],
        0 === strpos( $join_mentor['body'], 'Lu Example joined your group session on ' ),
        $join_student['subject'],
        0 === strpos( $join_student['body'], 'You are on the group session with Ada Example on ' ),
    ),
    array( '[WordPress Education Dashboard] Lu Example joined your group session', true, '[WordPress Education Dashboard] You are on the group session with Ada Example', true ) );

ck( 'the session\'s topic is what the session is about, in both messages and both calendar files, never what the student said they wanted',
    array(
        false !== strpos( $join_mentor['body'], "What the session is about:\nRelease cycle" ),
        false !== strpos( $join_student['body'], "What the session is about:\nRelease cycle" ),
        false !== strpos( $join_mentor['body'] . $join_student['body'], 'would like to discuss' ),
        false !== strpos( description_of( reset( $join_student['contents'] ), 401 ), 'What the session is about:' ),
        false !== strpos( reset( $join_mentor['contents'] ) . reset( $join_student['contents'] ), 'would like to discuss' ),
    ),
    array( true, true, false, true, false ) );

ck( 'both calendar files call it a group session with the mentor, so a join does not retitle the mentor\'s entry with the latest student',
    array(
        event_of( reset( $join_mentor['contents'] ), 401 )['SUMMARY'] ?? array(),
        event_of( reset( $join_student['contents'] ), 401 )['SUMMARY'] ?? array(),
        false !== strpos( description_of( reset( $join_student['contents'] ), 401 ), 'A group session on the WordPress Credits Program with Ada Example.' ),
    ),
    array( array( 'SUMMARY:Group session with Ada Example' ), array( 'SUMMARY:Group session with Ada Example' ), true ) );

// A leave was told "Your call with ... is booked for ..." with nothing to reply to.
$GLOBALS['mail'] = array();
WPCPM_Mentor_Calls::notify_left( 401, 30, 7 );

ck( 'a leave says the student left the session, and a reply goes to the mentor',
    array( 0 === strpos( $GLOBALS['mail'][0]['body'], 'You have left the group session with Ada Example on ' ), false !== strpos( $GLOBALS['mail'][0]['body'], 'is booked for' ), $GLOBALS['mail'][0]['headers'] ),
    array( true, false, array( 'Reply-To: Ada Example <ada@example.test>' ) ) );

// Every send writes a file of its own. The path a builder memoized for the same recipient and the
// same sessions is gone once the first send's cleanup ran, and handing it back a second time in
// one request would send the second message with nothing attached (the re-review of 1.108.0's
// fix wave; fixed in 1.109.1).
$GLOBALS['mail'] = array();
WPCPM_Mentor_Calls::notify_joined( 401, $GLOBALS['users'][20], $GLOBALS['users'][30] );
WPCPM_Mentor_Calls::notify_joined_series( array( 401, 402 ), $GLOBALS['users'][20], $GLOBALS['users'][30] );

ck( 'a second message for the same session or series in one request gets a file of its own, present when sent',
    array(
        reset( $GLOBALS['mail'][0]['present'] ),
        reset( $GLOBALS['mail'][1]['present'] ),
        reset( $GLOBALS['mail'][2]['present'] ),
        reset( $GLOBALS['mail'][3]['present'] ),
    ),
    array( true, true, true, true ) );

// Join all raises each session's version and hands them over by session, and both files carry them
// on the right events (SESSIONS-3).
$GLOBALS['mail'] = array();
WPCPM_Mentor_Calls::notify_joined_series( array( 401, 402 ), $GLOBALS['users'][20], $GLOBALS['users'][30], array( 401 => 3, 402 => 5 ) );

ck( 'Join all\'s files carry each session\'s version on its own event, the mentor\'s and the student\'s alike',
    array(
        event_of( reset( $GLOBALS['mail'][0]['contents'] ), 401 )['SEQUENCE'] ?? array(),
        event_of( reset( $GLOBALS['mail'][0]['contents'] ), 402 )['SEQUENCE'] ?? array(),
        event_of( reset( $GLOBALS['mail'][1]['contents'] ), 401 )['SEQUENCE'] ?? array(),
        event_of( reset( $GLOBALS['mail'][1]['contents'] ), 402 )['SEQUENCE'] ?? array(),
    ),
    array( array( 'SEQUENCE:3' ), array( 'SEQUENCE:5' ), array( 'SEQUENCE:3' ), array( 'SEQUENCE:5' ) ) );

// A series is read from the sessions that still stand, so one whose other dates were canceled is a
// series of one - and both subjects counted it in the plural: "1 sessions", "1 dates".
$GLOBALS['mail'] = array();
WPCPM_Mentor_Calls::notify_joined_series( array( 401 ), $GLOBALS['users'][20], $GLOBALS['users'][30] );

ck( 'a series down to one session is counted in the singular in both subjects',
    array(
        count( $GLOBALS['mail'] ),
        substr( $GLOBALS['mail'][0]['subject'], -strlen( '1 session' ) ),
        substr( $GLOBALS['mail'][1]['subject'], -strlen( '1 date' ) ),
    ),
    array( 2, '1 session', '1 date' ) );

// The fixture's mentor has set no meeting link, and a booking confirmation says so to the mentor
// alone. A series arranges several sessions at once, so it must not be the message that leaves it
// out: the student would be told nothing about where to go, several times over.
$GLOBALS['mail'] = array();
WPCPM_Mentor_Calls::notify_joined_series( array( 401, 402 ), $GLOBALS['users'][20], $GLOBALS['users'][30] );

ck( 'with no meeting link set, the series message tells the mentor and says nothing of it to the student',
    array(
        false !== strpos( $GLOBALS['mail'][0]['body'], 'You have not set a meeting link yet' ),
        false !== strpos( $GLOBALS['mail'][1]['body'], 'You have not set a meeting link yet' ),
    ),
    array( true, false ) );

/* ---- format_range ------------------------------------------------------ */

echo "\n=== format_range ===\n";

$GLOBALS['opts']['date_format'] = 'F j, Y';
$GLOBALS['opts']['time_format'] = 'g:i a';

$tokyo = new DateTimeZone( 'Asia/Tokyo' );

// A 30-minute call inside one day needs no date on the end.
$same = WPCPM_Mentor_Calls::format_range( 1786000000, 1786001800, $tokyo );
ck( 'a call inside one day states the end as a time only',
    array( 1 === substr_count( $same, ',' ) ), array( true ) );

// Joined by the word "to", never a hyphen: rendered inside a dashboard block, a spaced hyphen
// is texturized into an en dash on screen, which the plugin's style rule forbids.
ck( 'the two times are joined by "to", not a hyphen',
    array( false !== strpos( $same, ' to ' ), false !== strpos( $same, ' - ' ) ),
    array( true, false ) );

// The same call read on a clock where it crosses midnight has to say so, or "11:45 pm to
// 12:15 am" reads as ending fourteen hours before it starts.
$start = strtotime( '2026-08-03 23:45:00 UTC' );
$cross = WPCPM_Mentor_Calls::format_range( $start, $start + 1800, new DateTimeZone( 'UTC' ) );
ck( 'a call crossing midnight dates its end',
    array( false !== strpos( $cross, 'August 4, 2026' ) ), array( true ) );

/* ---- the sample invitation, gone ---------------------------------------- */

echo "\n=== The sample invitation is gone ===\n";

// Settings > Mail's four "Email me the ... invitation" buttons and their handler went in 1.122.19:
// Send me a test, on each template's editor in WPCredits Program > Tools > Emails, sends the
// invitation as it is saved, with its example values, and its tests are bin/test-mail-templates.php's
// and bin/test-emails-templates.php's.
ck( 'the mail layer has no sample handler, no action for one, and hooks none',
    array( method_exists( 'WPCPM_Mail', 'handle_test' ), defined( 'WPCPM_Mail::ACTION_TEST' ), isset( $GLOBALS['filters']['admin_post_wpcpm_send_test_mail'] ) ),
    array( false, false, false ) );

/* ---- the meeting link -------------------------------------------------- */

echo "\n=== The meeting link ===\n";

ck( 'an https room is kept', array( WPCPM_Mentor_Availability::meeting_url( 'https://meet.example.test/room' ) ), array( 'https://meet.example.test/room' ) );
ck( 'a javascript URL is not',  array( WPCPM_Mentor_Availability::meeting_url( 'javascript:alert(1)' ) ), array( '' ) );
ck( 'nor a data URL',           array( WPCPM_Mentor_Availability::meeting_url( 'data:text/html,<script>' ) ), array( '' ) );
ck( 'blank stays blank',        array( WPCPM_Mentor_Availability::meeting_url( '   ' ) ), array( '' ) );

echo "\n=== The masked address the health card shows ===\n";

ck( 'a bare address keeps its first letter and its domain', WPCPM_Mail::mask_address( 'lu@example.test' ), 'l***@example.test' );
ck( 'a display name is dropped and the address inside the brackets masked', WPCPM_Mail::mask_address( 'Lu Example <lu@example.test>' ), 'l***@example.test' );
ck( 'something that is not an address masks to nothing identifying', WPCPM_Mail::mask_address( 'not an address' ), '***' );
ck( 'and an empty one to nothing', WPCPM_Mail::mask_address( '' ), '' );

echo "\n=== Product names in what people read ===\n";

// The program's two report cards are named in full wherever a person reads them, in a mail or on
// a screen: "Student Report Card" and "Mentor Report Card", never the bare words. Read off the
// source: every constant string in the PHP files under includes/, which leaves the comments out.
// A string built around a variable, a heredoc, inline HTML and the blocks' own files are not
// read; none of them holds the words today.
$bare = array();

foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $source ) {
	if ( 'php' !== $source->getExtension() ) {
		continue;
	}

	foreach ( token_get_all( (string) file_get_contents( $source->getPathname() ) ) as $token ) {
		if ( is_array( $token ) && T_CONSTANT_ENCAPSED_STRING === $token[0] && 1 === preg_match( '/(?<!Student )(?<!Mentor )\breport cards?\b/i', $token[1] ) ) {
			$bare[] = $source->getFilename() . ':' . $token[2];
		}
	}
}

sort( $bare );

ck( 'no constant string in the PHP under includes/ says a bare "report card": it is the Student Report Card or the Mentor Report Card', $bare, array() );
ck( 'the student\'s welcome and the notice that a group session moved name the Student Report Card',
    array(
        substr_count( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/mail/templates/invitations.php' ), "__( 'Your Student Report Card:'" ),
        substr_count( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/mail/templates/calls.php' ), "__( 'Your Student Report Card:'" ),
        substr_count( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/mail/templates/calls.php' ), 'you can leave the session from your Student Report Card.' ),
    ),
    array( 1, 1, 1 ) );
ck( 'and the Institutions screen says a semester report is approved on the Institution Dashboard, by its name',
    substr_count( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions.php' ), 'reviews and approves it on the Institution Dashboard, and only then does the institution see it.' ),
    1 );

echo "\n=== One account taken back out of the queue, under the queue's lock ===\n";

WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
$GLOBALS['wpdb'] = new WPCPM_Test_Options_Wpdb();
update_option( WPCPM_Mail::QUEUE_OPTION, array( 901, 902, 903 ) );
ck( 'an account in a queue of three is taken out: true, the other two left in their order',
	array( WPCPM_Mail::unqueue_invite( 902 ), WPCPM_Mail::queue() ),
	array( true, array( 901, 903 ) ) );
ck( 'and the queue was written under its lock, which is let go',
	array( count( preg_grep( '/^INSERT IGNORE INTO wp_options .*wpcpm_invite_queue_lock/', $GLOBALS['wpdb']->statements ) ), array_key_exists( WPCPM_Mail::QUEUE_LOCK, $GLOBALS['opts'] ) ),
	array( 1, false ) );

update_option( WPCPM_Mail::QUEUE_OPTION, array( 904 ) );
ck( 'the only account taken out: true, and the option deleted',
	array( WPCPM_Mail::unqueue_invite( '904' ), array_key_exists( WPCPM_Mail::QUEUE_OPTION, $GLOBALS['opts'] ) ),
	array( true, false ) );

update_option( WPCPM_Mail::QUEUE_OPTION, array( 905, 906 ) );
$before_unqueue           = $GLOBALS['opts'];
ck( 'an account not in the queue: false, and nothing written',
	array( WPCPM_Mail::unqueue_invite( 907 ), $GLOBALS['opts'] ),
	array( false, $before_unqueue ) );

$GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] = (string) ( time() + WPCPM_Mail::QUEUE_LOCK_TTL );
$before_unqueue                            = $GLOBALS['opts'];
ck( 'the queue\'s lock held by another request: QUEUE_BUSY, and nothing written',
	array( WPCPM_Mail::unqueue_invite( 905 ), $GLOBALS['opts'] ),
	array( WPCPM_Mail::QUEUE_BUSY, $before_unqueue ) );
unset( $GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] );
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();

echo "\n=== One account queued or taken out while a bulk invite runs is counted in it (1.123.143) ===\n";

// The line read "Sending: 0 of 3 sent. 4 still to go": the total was the press's, the rest the queue's.
$run_counts = static function () {
	$p = WPCPM_Mail::invite_progress();
	return array( $p['running'], $p['sent'], $p['total'], $p['waiting'] );
};
update_option( WPCPM_Mail::QUEUE_OPTION, array( 911, 912, 913 ) );
update_option( WPCPM_Mail::RUN_OPTION, array( 'total' => 3, 'started' => time(), 'finished' => 0, 'unsent' => 0 ) );
ck( 'one more queued while three wait: none of four sent, four to go', array( WPCPM_Mail::queue_invite( 914 ), $run_counts() ), array( 1, array( true, 0, 4, 4 ) ) );
ck( 'the same one again changes nothing', array( WPCPM_Mail::queue_invite( 914 ), $run_counts() ), array( 0, array( true, 0, 4, 4 ) ) );
ck( 'one taken out was not sent: none of three sent, three to go', array( WPCPM_Mail::unqueue_invite( 912 ), $run_counts() ), array( true, array( true, 0, 3, 3 ) ) );
update_option( WPCPM_Mail::QUEUE_OPTION, array( 911 ) );
update_option( WPCPM_Mail::RUN_OPTION, array( 'total' => 1, 'started' => time(), 'finished' => 0, 'unsent' => 0 ) );
ck( 'the only one taken out leaves no run to report', array( WPCPM_Mail::unqueue_invite( 911 ), WPCPM_Mail::run() ), array( true, array() ) );
$ended = array( 'total' => 3, 'started' => time() - 60, 'finished' => time(), 'unsent' => 1 );
update_option( WPCPM_Mail::RUN_OPTION, $ended );
ck( 'one queued after a run ended is no part of it: the run still says two of three sent, and none is running', array( WPCPM_Mail::queue_invite( 915 ), WPCPM_Mail::run(), $run_counts() ), array( 1, $ended, array( false, 2, 3, 0 ) ) );
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();
ck( 'one queued with no run starts none', array( WPCPM_Mail::queue_invite( 916 ), WPCPM_Mail::run() ), array( 1, array() ) );
WPCPM_Mail::clear_queue();

echo "\n=== A person erased at their own request ===\n";
/** Which accounts were erased, and as what; the class itself is held by bin/test-people-privacy.php. */
class WPCPM_People_Privacy {
	public static function account_erased( $user_id, $as = '' ) {
		$was = $GLOBALS['erased_as'][ (int) $user_id ] ?? array();
		// Asked with no kind, a living record of the other kind answers for the account.
		return '' === $as ? array() !== $was && empty( $GLOBALS['living_as'][ (int) $user_id ] ) : in_array( $as, $was, true );
	}
}
$GLOBALS['erased_as'] = array( 951 => array( 'student' ), 952 => array( 'mentor' ), 953 => array( 'student' ) );
$GLOBALS['users'][951] = new WP_User( 951, 'Student Gone', 'gone.951@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['users'][952] = new WP_User( 952, 'Mentor Gone', 'gone.952@example.test', array( WPCPM_Roles::ROLE_MENTOR ) );
$GLOBALS['users'][953] = new WP_User( 953, 'Student And Sponsor', 'gone.953@example.test', array( WPCPM_Roles::ROLE_STUDENT, WPCPM_Roles::ROLE_SPONSOR ) );
$GLOBALS['users'][954] = new WP_User( 954, 'Student Here', 'here.954@example.test', array( WPCPM_Roles::ROLE_STUDENT ) );
$gone_built = 0;
$gone_send  = static function ( $id, $context ) use ( &$gone_built ) {
	$GLOBALS['mail'] = array();
	$said            = WPCPM_Mail::send( $id, $context, static function () use ( &$gone_built ) { ++$gone_built; return array( 'subject' => 'S', 'body' => 'B' ); } );
	return array( $said, count( $GLOBALS['mail'] ) );
};
$gone_no  = array( false, 0 );
$gone_yes = array( true, 1 );
ck( 'one erased as a student is sent nothing meant for a student, nor an event\'s email, and the email is not even built',
	array( $gone_send( 951, 'student-quiet-student' ), $gone_send( 951, 'report-consent' ), $gone_send( 951, 'event-reminder' ), $gone_send( 951, 'session-cancelled' ), $gone_built ),
	array( $gone_no, $gone_no, $gone_no, $gone_no, 0 ) );
ck( 'one erased as a mentor is sent nothing meant for a mentor, and what they are sent as a student goes',
	array( $gone_send( 952, 'student-question-mentor' ), $gone_send( 952, 'student-quiet-mentor' ), $gone_send( 952, 'call-booked-student' ) ),
	array( $gone_no, $gone_no, $gone_yes ) );
ck( 'a sponsor\'s member who was erased as a student still gets the sponsor\'s emails and an event\'s, and nothing meant for a student',
	array( $gone_send( 953, 'sponsor-post-returned' ), $gone_send( 953, 'event-changed' ), $gone_send( 953, 'report-consent' ) ),
	array( $gone_yes, $gone_yes, $gone_no ) );
ck( 'anybody else is written to as before', array( $gone_send( 954, 'student-quiet-student' ), $gone_send( 954, 'event-reminder' ) ), array( $gone_yes, $gone_yes ) );
$GLOBALS['invited'] = array();
WPCPM_Mail::queue_invite( 951 );
WPCPM_Mail::queue_invite( 954 );
WPCPM_Mail::drain_queue();
ck( 'the queue passes over somebody erased since they were queued, and counts them as not sent', array( $GLOBALS['invited'], WPCPM_Mail::queued(), get_user_meta( 951, 'wpcpm_student_invited', true ) ), array( array( 954 ), 0, '' ) );
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();

// The queue and the invitation agree on the role the account is invited for: one erased is passed over, another one it holds is not.
$GLOBALS['erased_as'][955] = array( 'student' );
$GLOBALS['erased_as'][956] = array( 'mentor' );
$GLOBALS['living_as']      = array( 956 => array( 'student' ) );
$GLOBALS['erased_as'][957] = array( 'student' );
$GLOBALS['users'][955] = new WP_User( 955, 'Student And School', 'both.955@example.test', array( WPCPM_Roles::ROLE_STUDENT, WPCPM_Roles::ROLE_INSTITUTION ) );
$GLOBALS['users'][956] = new WP_User( 956, 'Student Again', 'again.956@example.test', array( WPCPM_Roles::ROLE_STUDENT, WPCPM_Roles::ROLE_MENTOR ) );
$GLOBALS['users'][957] = new WP_User( 957, 'Student Left', 'left.957@example.test', array( 'subscriber' ) );
$invite_as = static function ( $id ) {
	WPCPM_Mail::welcome_email( array( 'to' => 'x@example.test', 'subject' => 'Core', 'message' => 'Core reset link', 'headers' => '' ), $GLOBALS['users'][ $id ], 'Credits' );
	return WPCPM_Mail::take_context();
};
$GLOBALS['invited'] = array();
foreach ( array( 952, 953, 955, 956, 957 ) as $gone_id ) {
	WPCPM_Mail::queue_invite( $gone_id );
}
WPCPM_Mail::drain_queue();
ck( 'a sponsor\'s and a school\'s member erased as a student are still invited, and so is a student who registered again after they were erased as a mentor; a mentor erased and somebody erased who holds no role are not',
	$GLOBALS['invited'], array( 953, 955, 956 ) );
ck( 'each is invited for the role they still hold, never the one that was erased; an Administrator\'s Resend to somebody erased from their only role is that role\'s, as before',
	array( $invite_as( 953 ), $invite_as( 955 ), $invite_as( 956 ), $invite_as( 951 ), $invite_as( 952 ) ),
	array( 'invite-sponsor', 'invite-institution', 'invite-student', 'invite-student', 'invite-mentor' ) );
WPCPM_Mail::clear_queue();
WPCPM_Mail::dismiss_run();

// Who the email is for, when the sender knows better than the catalog.
$GLOBALS['users'][958]     = new WP_User( 958, 'Mentor And Sponsor', 'host.958@example.test', array( WPCPM_Roles::ROLE_MENTOR, WPCPM_Roles::ROLE_SPONSOR ) );
$GLOBALS['erased_as'][958] = array( 'mentor' );
$gone_for = static function ( $id, $context, $as ) {
	$GLOBALS['mail'] = array();
	return array( WPCPM_Mail::send( $id, $context, static function () { return array( 'subject' => 'S', 'body' => 'B' ); }, $as ), count( $GLOBALS['mail'] ) );
};
ck( 'a group session\'s email to an erased mentor is held back though they are a sponsor\'s member too, and one to them as a student goes',
	array( $gone_for( 958, 'session-reminder', 'mentor' ), $gone_for( 958, 'session-cancelled', 'mentor' ), $gone_for( 958, 'session-reminder', 'student' ) ),
	array( $gone_no, $gone_no, $gone_yes ) );
$GLOBALS['users'][959]     = new WP_User( 959, 'Administrator', 'admin.959@example.test', array( WPCPM_Roles::ROLE_STUDENT, WPCPM_Roles::ROLE_ADMIN ) );
$GLOBALS['erased_as'][959] = array( 'student' );
$GLOBALS['mail']           = array();
ck( 'Send me a test goes to the Administrator who pressed it, whoever the email is written for and whatever record of their own was erased',
	array( WPCPM_Mail_Templates::send_test( 'student-quiet-student', $GLOBALS['users'][959] ), count( $GLOBALS['mail'] ), $gone_send( 959, 'student-quiet-student' ) ),
	array( true, 1, $gone_no ) );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );

exit( $fail ? 1 : 0 );
