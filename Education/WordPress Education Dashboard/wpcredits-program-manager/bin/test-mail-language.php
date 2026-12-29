<?php
/**
 * An email is in its reader's language, never in the sender's (1.123.128).
 *
 * The plugin's first translations made two languages possible in one request: a mentor who reads in
 * German presses a button, and a student who reads in Dutch is written to. WordPress refuses to
 * switch to a language it has no files for, and `WPCPM_Language::follow()` answered for the person
 * signed in even while an email was being written for somebody else. Either one put the mentor's
 * German in the student's email.
 *
 * The stand-in here is WordPress's own rule, line for line (`WP_Locale_Switcher`,
 * `determine_locale()`): a filter asked first, a refusal that looks like "already in it", a list of
 * languages read once, when the switcher is made. The two classes are the plugin's own.
 *
 * Run from the plugin root:  php bin/test-mail-language.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', __DIR__ . '/fixtures/no-such-folder/' );

$GLOBALS['filters'] = array();
$GLOBALS['meta']    = array();
$GLOBALS['reader']  = 0;
$GLOBALS['admin']   = false;
$GLOBALS['mail']    = array();

class WP_Error {}
class WP_User {
	public $ID = 0, $user_email = '', $display_name = '', $user_login = '', $roles = array();
	public function __construct( $id ) { $this->ID = (int) $id; $this->user_email = 'person' . $id . '@example.test'; }
	public function exists() { return $this->ID > 0; }
}

/** WordPress's switcher: the languages it was made with, and the ones switched to. */
class WP_Locale_Switcher {
	private $stack = array(), $available;
	public function __construct() { add_filter( 'locale', array( $this, 'filter_locale' ) ); $this->available = array_merge( array( 'en_US' ), apply_filters( 'get_available_languages', $GLOBALS['packs'] ) ); }
	public function filter_locale( $locale ) { return $this->stack ? end( $this->stack ) : $locale; }
	public function is_switched() { return ! empty( $this->stack ); }
	public function current() { return $this->stack ? end( $this->stack ) : ''; }
	public function to( $locale ) {
		if ( determine_locale() === $locale || ! in_array( $locale, $this->available, true ) ) {
			return false;
		}
		$this->stack[] = $locale;
		return true;
	}
	public function back() { return array_pop( $this->stack ); }
}

/** The four roles, for the class's own list of who is invited as what. */
class WPCPM_Roles {
	const ROLE_STUDENT = 'wpcpm_student', ROLE_MENTOR = 'wpcpm_mentor', ROLE_INSTITUTION = 'wpcpm_institution', ROLE_SPONSOR = 'wpcpm_sponsor', CAP_MANAGE = 'manage';
}

function wp_unslash( $value ) { return $value; }
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['filters'][ $hook ][] = $callback; return true; }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { return add_filter( $hook, $callback ); }
function remove_filter( $hook, $callback, $priority = 10 ) {
	$GLOBALS['filters'][ $hook ] = array_values( array_filter( $GLOBALS['filters'][ $hook ] ?? array(), static function ( $one ) use ( $callback ) { return $one !== $callback; } ) );
	return true;
}
function apply_filters( $hook, $value, ...$args ) {
	foreach ( $GLOBALS['filters'][ $hook ] ?? array() as $callback ) {
		$value = $callback( $value, ...$args );
	}
	return $value;
}
function do_action( $hook, ...$args ) { foreach ( $GLOBALS['filters'][ $hook ] ?? array() as $callback ) { $callback( ...$args ); } }
function did_action( $hook ) { return 1; }
function is_admin() { return $GLOBALS['admin']; }
function wp_doing_cron() { return false; }
function is_user_logged_in() { return $GLOBALS['reader'] > 0; }
function get_current_user_id() { return $GLOBALS['reader']; }
function get_user_meta( $id, $key, $single = false ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
function get_user_by( $field, $id ) { return $id > 0 ? new WP_User( $id ) : false; }
function get_locale() { $GLOBALS['locale'] = $GLOBALS['locale'] ?? $GLOBALS['site'] ?? 'en_US'; return apply_filters( 'locale', $GLOBALS['locale'] ); }
function get_user_locale( $id = 0 ) {
	$own = get_user_meta( $id ? $id : get_current_user_id(), 'locale', true );
	return $own ? $own : get_locale();
}
function determine_locale() {
	$first = apply_filters( 'pre_determine_locale', null );
	if ( $first && is_string( $first ) ) {
		return $first;
	}
	$switched = $GLOBALS['wp_locale_switcher']->current();
	return $switched ? $switched : ( is_admin() ? get_user_locale() : get_locale() );
}
function is_locale_switched() { return $GLOBALS['wp_locale_switcher']->is_switched(); }
function switch_to_locale( $locale ) { return $GLOBALS['wp_locale_switcher']->to( $locale ); }
function switch_to_user_locale( $id ) { return $GLOBALS['wp_locale_switcher']->to( get_user_locale( $id ) ); }
function restore_previous_locale() { return $GLOBALS['wp_locale_switcher']->back(); }
function __( $text, $domain = null ) { return $text; }
function wp_parse_args( $args, $defaults = array() ) { return array_merge( $defaults, (array) $args ); }
function is_email( $email ) { return false !== strpos( $email, '@' ) ? $email : false; }
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function wp_strip_all_tags( $text ) { return trim( strip_tags( (string) $text ) ); }
function sanitize_text_field( $text ) { return trim( strip_tags( (string) $text ) ); }
function wp_mail( $to, $subject, $body, $headers = array(), $files = array() ) { $GLOBALS['mail'][] = array( $to, $subject ); return true; }

require dirname( __DIR__ ) . '/includes/class-wpcpm-language.php';
require dirname( __DIR__ ) . '/includes/class-wpcpm-mail.php';

$fail = 0;
function ck( $label, $got, $want ) {
	global $fail;
	$ok = $got === $want;
	if ( ! $ok ) {
		$fail++;
	}
	printf( "  %-4s  %s\n", $ok ? 'ok' : 'FAIL', $label );
	if ( ! $ok ) {
		printf( "        got:  %s\n        want: %s\n", var_export( $got, true ), var_export( $want, true ) );
	}
}

/** WordPress starting up with these language files of its own, the plugin's catalogs being German, Dutch and Persian. */
function start( array $packs ) {
	$GLOBALS['packs']   = $packs;
	$GLOBALS['filters'] = array();
	$GLOBALS['admin']   = false;
	unset( $GLOBALS['wp_locale_switcher'], $GLOBALS['locale'] );
	$property = new ReflectionProperty( 'WPCPM_Language', 'catalogs' );
	if ( PHP_VERSION_ID < 80100 ) {
		$property->setAccessible( true );
	}
	$property->setValue( null, array( 'de_DE', 'fa_IR', 'nl_NL' ) );
	WPCPM_Language::init();
	do_action( 'setup_theme' );
	$GLOBALS['wp_locale_switcher'] = new WP_Locale_Switcher();
	do_action( 'after_setup_theme' );
}

/** The language an email from one person to another is written in. */
function written_in( $from, $to, $admin = false ) {
	$GLOBALS['admin']  = $admin;
	$GLOBALS['reader'] = 1;
	$GLOBALS['meta']   = array( 1 => array( 'locale' => $from ), 2 => array( 'locale' => $to ) );
	$in                = '';
	WPCPM_Mail::send( 2, 'test', static function () use ( &$in ) {
		$in = determine_locale();
		return array( 'subject' => $in, 'body' => 'x' );
	} );
	return $in;
}

foreach ( array( 'with no files of WordPress\'s own' => array(), 'with them' => array( 'de_DE', 'fa_IR', 'nl_NL' ) ) as $how => $packs ) {
	start( $packs );
	foreach ( array( 'on the site\'s pages' => false, 'from a posted form' => true ) as $where => $admin ) {
		ck( "a German reader writes to a Dutch one in Dutch, $where, $how", written_in( 'de_DE', 'nl_NL', $admin ), 'nl_NL' );
		ck( "to one with no language in the site's, $where, $how", written_in( 'de_DE', '', $admin ), 'en_US' );
		ck( "a reader of the site's language writes to a Persian one in Persian, $where, $how", written_in( '', 'fa_IR', $admin ), 'fa_IR' );
		ck( "two of one language write in it, $where, $how", written_in( 'nl_NL', 'nl_NL', $admin ), 'nl_NL' );
		ck( "a language nobody has files for is written to in the site's, not the sender's, $where, $how", written_in( 'de_DE', 'fr_FR', $admin ), 'en_US' );
		ck( "and the page goes on in the sender's own, $where, $how", array( determine_locale(), is_locale_switched() ), array( 'de_DE', false ) );
	}
	ck( "the list of languages is WordPress's own again, $how", apply_filters( 'get_available_languages', $packs ), $packs );
}

/** The language an email to a bare address is written in. */
function written_to_address( $from, $locale ) {
	$GLOBALS['reader'] = 1;
	$GLOBALS['meta']   = array( 1 => array( 'locale' => $from ) );
	$in                = '';
	WPCPM_Mail::send_to( 'person@example.test', 'test', static function () use ( &$in ) {
		$in = determine_locale();
		return array( 'subject' => $in, 'body' => 'x' );
	}, $locale );
	return $in;
}

start( array() );
ck( 'an address with no account is written to in the language named', written_to_address( 'de_DE', 'nl_NL' ), 'nl_NL' );
ck( 'and with none named in the site\'s, not the sender\'s', written_to_address( 'de_DE', '' ), 'en_US' );
ck( 'nothing is left switched', is_locale_switched(), false );

// An email written while another is being written, and one whose words fail.
start( array() );
$GLOBALS['reader'] = 1;
$GLOBALS['meta']   = array( 1 => array( 'locale' => 'de_DE' ), 2 => array( 'locale' => 'fa_IR' ), 3 => array( 'locale' => 'nl_NL' ) );
$GLOBALS['heard']  = array();
$words             = static function () { $GLOBALS['heard'][] = determine_locale(); return array( 'subject' => 'x', 'body' => 'x' ); };
WPCPM_Mail::send( 2, 'test', static function () use ( $words ) {
	try {
		WPCPM_Mail::send( 3, 'test', static function () { throw new RuntimeException( 'no words' ); } );
	} catch ( RuntimeException $e ) {
		$GLOBALS['heard'][] = 'after a failure ' . determine_locale();
	}
	try {
		WPCPM_Mail::send_to( 'person@example.test', 'test', static function () { throw new RuntimeException( 'no words' ); }, 'nl_NL' );
	} catch ( RuntimeException $e ) {
		$GLOBALS['heard'][] = 'after another ' . determine_locale();
	}
	try {
		WPCPM_Language::for_the_record( static function () { throw new RuntimeException( 'no words' ); } );
	} catch ( RuntimeException $e ) {
		$GLOBALS['heard'][] = 'and a third ' . determine_locale();
	}
	WPCPM_Mail::send( 4, 'test', $words );
	$GLOBALS['heard'][] = array( WPCPM_Mail::language_of( 4 ), WPCPM_Mail::language_of( 3 ) );
	WPCPM_Mail::send_to( 'person@example.test', 'test', $words );
	WPCPM_Mail::send_to( 'person@example.test', 'test', $words, 'fr_FR' );
	$GLOBALS['heard'][] = WPCPM_Language::for_the_record( 'determine_locale' );
	return $words();
} );
ck( 'an email whose words fail puts the language back, and inside a Persian one an account with no language, a bare address, a language with no files and the history are in the site\'s', $GLOBALS['heard'], array( 'after a failure fa_IR', 'after another fa_IR', 'and a third fa_IR', 'en_US', array( '', 'nl_NL' ), 'en_US', 'en_US', 'en_US', 'fa_IR' ) );
ck( 'and nothing is left switched after it', array( is_locale_switched(), determine_locale() ), array( false, 'de_DE' ) );

// A site in a language WordPress has no files for.
$GLOBALS['site'] = 'pl_PL';
start( array() );
ck( 'on a site in a language with no files, a reader who chose none is written to in the site\'s', written_in( 'de_DE', '' ), 'pl_PL' );
$GLOBALS['site'] = 'en_US';

// A history row is written by one person's click and read by another: its sentence is in the site's language.
foreach ( array( 'on the site\'s pages' => false, 'from a posted form' => true ) as $where => $admin ) {
	start( array() );
	$GLOBALS['admin']  = $admin;
	$GLOBALS['reader'] = 1;
	$GLOBALS['meta']   = array( 1 => array( 'locale' => 'fa_IR' ) );
	ck( "a Persian reader's click is recorded in the site's language, $where, and their page goes on in Persian", array( WPCPM_Language::for_the_record( 'determine_locale' ), determine_locale(), is_locale_switched() ), array( 'en_US', 'fa_IR', false ) );
	$GLOBALS['meta'] = array();
	ck( "with nothing switched for a reader of the site's own, $where", array( WPCPM_Language::for_the_record( static function () { return is_locale_switched() ? 'switched' : determine_locale(); } ), is_locale_switched() ), array( 'en_US', false ) );
}

echo $fail ? "\n$fail FAILURE(S)\n" : "\nALL PASS\n";
exit( $fail ? 1 : 0 );
