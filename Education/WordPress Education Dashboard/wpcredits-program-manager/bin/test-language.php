<?php
/**
 * The language switcher and locale selection for signed-in accounts and signed-out visitors.
 *
 * `WPCPM_Language` answers WordPress's question of which language a request is in (`pre_determine_locale`)
 * with a signed-in reader's own account language or a signed-out visitor's offered cookie, prints the
 * small switcher once per request (directly on the dashboards or via the `wpcpm/language` header block),
 * saves choices through `admin-post.php`, and copies an offered cookie onto a self-registered account.
 *
 * Nothing here loads WordPress: the functions the class calls are stand-ins that read `$GLOBALS`.
 *
 * Run from the plugin root:  php bin/test-language.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'http://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', '1.123.117' );
define( 'YEAR_IN_SECONDS', 365 * 86400 );

$GLOBALS['w']       = array();
$GLOBALS['pagenow'] = '';

function reset_world() {
	$GLOBALS['w']       = array(
		'loaded'        => true,
		'asked'         => 0,
		'admin'         => false,
		'ajax'          => false,
		'cron'          => false,
		'ssl'           => false,
		'user'          => 7,
		'manage'        => false,
		'meta'          => array(),
		'posted'        => null,
		'referer'       => 'http://example.test/student-dashboard/?a=1#old',
		'redirect'      => null,
		'nocache'       => false,
		'nonce_ok'      => true,
		'nonce_checked' => false,
		'filters'       => array(),
		'cookies'       => array(),
		'styles_reg'    => array(),
		'styles_enq'    => array(),
		'blocks'        => array(),
		'locale'        => 'en_US',
	);
	$GLOBALS['pagenow'] = '';
	$_POST              = array();
	$_COOKIE            = array();
	unset( $GLOBALS['wp_locale_switcher'] );
	reset_printed();
}

class WPCPM_Test_Stop extends Exception {}

function add_filter( $hook, $callback ) { $GLOBALS['w']['filters'][] = $hook; }
function add_action( $hook, $callback ) { $GLOBALS['w']['filters'][] = $hook; }
function did_action( $hook ) { return $GLOBALS['w']['loaded'] ? 1 : 0; }
function is_admin() { return $GLOBALS['w']['admin']; }
function wp_doing_ajax() { return $GLOBALS['w']['ajax']; }
function wp_doing_cron() { return $GLOBALS['w']['cron']; }
function is_ssl() { return $GLOBALS['w']['ssl']; }
function is_user_logged_in() { ++$GLOBALS['w']['asked']; return $GLOBALS['w']['user'] > 0; }
function get_current_user_id() { return $GLOBALS['w']['user']; }
function wp_get_current_user() { return new WP_User( $GLOBALS['w']['user'] ); }
function current_user_can( $cap ) { return $GLOBALS['w']['manage']; }
function get_locale() { return 'en_US'; }
function determine_locale() { return $GLOBALS['w']['locale']; }
function is_locale_switched() { return $GLOBALS['wp_locale_switcher']->is_switched(); }
function wp_unslash( $value ) { return $value; }
function nocache_headers() { $GLOBALS['w']['nocache'] = true; }
function get_user_meta( $id, $key, $single = false ) {
	return isset( $GLOBALS['w']['meta'][ $id ][ $key ] ) ? $GLOBALS['w']['meta'][ $id ][ $key ] : '';
}
function update_user_meta( $id, $key, $value ) { $GLOBALS['w']['meta'][ $id ][ $key ] = $value; return true; }
function delete_user_meta( $id, $key ) { unset( $GLOBALS['w']['meta'][ $id ][ $key ] ); return true; }
function check_admin_referer( $action ) {
	$GLOBALS['w']['nonce_checked'] = true;
	if ( ! $GLOBALS['w']['nonce_ok'] ) {
		throw new WPCPM_Test_Stop( 'nonce' );
	}
	return 1;
}
function wp_die( $message = '' ) { throw new WPCPM_Test_Stop( 'died' ); }
function wp_safe_redirect( $url ) {
	$GLOBALS['w']['redirect'] = $url;
	throw new WPCPM_Test_Stop( 'redirect' );
}
function home_url( $path = '' ) { return 'http://example.test' . $path; }
function admin_url( $path = '' ) { return 'http://example.test/wp-admin/' . $path; }
function wp_nonce_field( $action ) { echo '<input type="hidden" name="_wpnonce" value="n">'; }
function selected( $a, $b, $echo = true ) { return (string) $a === (string) $b ? ' selected' : ''; }
function __( $text, $domain = null ) { return $text; }
function esc_html__( $text, $domain = null ) { return htmlspecialchars( $text, ENT_QUOTES ); }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_url( $text ) { return (string) $text; }
function wp_kses( $text, $allowed ) { return (string) $text; }
function wp_style_is( $handle, $list = 'enqueued' ) {
	return 'registered' === $list ? isset( $GLOBALS['w']['styles_reg'][ $handle ] ) : in_array( $handle, $GLOBALS['w']['styles_enq'], true );
}
function wp_register_style( $handle, $src = '', $deps = array(), $ver = false ) {
	$GLOBALS['w']['styles_reg'][ $handle ] = array(
		'src'  => $src,
		'deps' => $deps,
		'ver'  => $ver,
	);
}
function wp_enqueue_style( $handle ) {
	$GLOBALS['w']['styles_enq'][] = $handle;
}
function register_block_type( $block_type, $args = array() ) {
	$GLOBALS['w']['blocks'][] = array( $block_type, $args );
	return true;
}

/** WordPress's switcher, as far as the class asks it: whether a language is switched to. */
class WPCPM_Test_Switcher {
	private $switched;
	public function __construct( $switched ) { $this->switched = $switched; }
	public function is_switched() { return $this->switched; }
}
class WP_User {
	public $ID;
	public function __construct( $id ) { $this->ID = (int) $id; }
	public function exists() { return $this->ID > 0; }
}
class WPCPM_Roles {
	const CAP_MANAGE = 'manage';
	public static function resolve_user( $user = null ) {
		if ( $user instanceof WP_User ) {
			return $user;
		}
		if ( is_numeric( $user ) && $user > 0 ) {
			return new WP_User( (int) $user );
		}
		$current = wp_get_current_user();
		return ( $current instanceof WP_User && $current->exists() ) ? $current : null;
	}
}
class WPCPM_Request {
	public static function posted_exact( $name, $fallback = '' ) { return isset( $_POST[ $name ] ) ? (string) $_POST[ $name ] : $fallback; }
	public static function back( ...$fallbacks ) { return $GLOBALS['w']['referer'] ? $GLOBALS['w']['referer'] : $fallbacks[0]; }
}

require dirname( __DIR__ ) . '/includes/class-wpcpm-language.php';

/** The catalogs the class finds, set without a folder of files. */
function catalogs( array $locales ) {
	$property = new ReflectionProperty( 'WPCPM_Language', 'catalogs' );
	if ( PHP_VERSION_ID < 80100 ) {
		$property->setAccessible( true );
	}
	$property->setValue( null, $locales );
}

/** Reset the once-per-request printed guard if present. */
function reset_printed() {
	if ( ! class_exists( 'WPCPM_Language' ) ) {
		return;
	}
	$ref = new ReflectionClass( 'WPCPM_Language' );
	if ( $ref->hasProperty( 'printed' ) ) {
		$property = $ref->getProperty( 'printed' );
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( null, false );
	}
}

/** Capture cookies through the class's cookie writer seam. */
function capture_cookies() {
	$ref = new ReflectionClass( 'WPCPM_Language' );
	if ( ! $ref->hasProperty( 'cookie_writer' ) ) {
		return;
	}
	$property = $ref->getProperty( 'cookie_writer' );
	if ( PHP_VERSION_ID < 80100 ) {
		$property->setAccessible( true );
	}
	$property->setValue(
		null,
		static function ( $name, $value, $options ) {
			$GLOBALS['w']['cookies'][] = array(
				'name'    => $name,
				'value'   => $value,
				'options' => $options,
			);
		}
	);
}

function picker_of( $user_id = null ) {
	ob_start();
	WPCPM_Language::picker( $user_id );
	return (string) ob_get_clean();
}

function handle_with( $value ) {
	$_POST = null === $value ? array() : array( WPCPM_Language::FIELD => $value );
	try {
		WPCPM_Language::handle();
	} catch ( WPCPM_Test_Stop $stop ) {
		return $stop->getMessage();
	}
	return 'returned';
}

$fail = 0;
function ck( $label, $got, $want ) {
	global $fail;
	if ( $got === $want ) {
		echo "  ok    $label\n";
		return;
	}
	++$fail;
	echo "  FAIL  $label\n        got:  " . var_export( $got, true ) . "\n        want: " . var_export( $want, true ) . "\n";
}

echo "=== The catalogs ===\n";

reset_world();
ck( 'the list is the plugin\'s own catalogs, as the files stand', WPCPM_Language::catalogs(), array_values( array_filter( array_map( static function ( $file ) { return preg_match( '/^wpcredits-program-manager-([A-Za-z0-9_]+)\.mo$/', basename( $file ), $m ) ? $m[1] : ''; }, glob( WPCPM_PLUGIN_DIR . 'languages/*.mo' ) ) ) ) );
ck(
	'the catalogs name the languages, each once, sorted, English and other files apart',
	WPCPM_Language::locales_of( array( '/x/wpcredits-program-manager-pt_BR.mo', 'wpcredits-program-manager-pl_PL.mo', 'wpcredits-program-manager-pl_PL.mo', 'wpcredits-program-manager-en_US.mo', 'wpcredits-program-manager.pot', 'wpcredits-theme-de_DE.mo', 'wpcredits-program-manager-de_DE.po' ) ),
	array( 'pl_PL', 'pt_BR' )
);
ck( 'the language of a locale', WPCPM_Language::language_of( 'pt_BR' ), 'pt' );

echo "\n=== Point 1: The visitor's cookie and follow() ===\n";

ck( 'COOKIE constant names wordpress_wpcpm_language', defined( 'WPCPM_Language::COOKIE' ) ? WPCPM_Language::COOKIE : null, 'wordpress_wpcpm_language' );

catalogs( array( 'pl_PL', 'pt_BR' ) );
reset_world();
WPCPM_Language::init();
ck(
	'init hooks WordPress\'s own question, its direction and its list of languages, both handlers of its form, user_register, and the block\'s registration',
	$GLOBALS['w']['filters'],
	array(
		'pre_determine_locale',
		'gettext_with_context_default',
		'setup_theme',
		'after_setup_theme',
		'admin_post_' . WPCPM_Language::ACTION,
		'admin_post_nopriv_' . WPCPM_Language::ACTION,
		'user_register',
		'init',
	)
);

// Site pages: signed in.
$GLOBALS['w']['meta'][7]['locale']          = 'pl_PL';
$_COOKIE['wordpress_wpcpm_language']        = 'pt_BR';
ck( 'site page signed in: account choice wins over offered cookie', WPCPM_Language::follow( null ), 'pl_PL' );
ck( 'what an earlier filter decided stands', WPCPM_Language::follow( 'de_DE' ), 'de_DE' );
unset( $GLOBALS['w']['meta'][7]['locale'] );
ck( 'site page signed in: account with no language ignores offered cookie', WPCPM_Language::follow( null ), null );
$GLOBALS['w']['meta'][7]['locale'] = 'ja';
ck( 'site page signed in: unoffered account language ignores offered cookie', WPCPM_Language::follow( null ), null );
ck( 'and is not the reader\'s choice any more', WPCPM_Language::chosen( 7 ), '' );
unset( $GLOBALS['w']['meta'][7]['locale'] );

// Site pages: signed out.
$GLOBALS['w']['user']                = 0;
$_COOKIE['wordpress_wpcpm_language'] = 'pl_PL';
ck( 'site page signed out: offered cookie is followed', WPCPM_Language::follow( null ), 'pl_PL' );
if ( ! function_exists( 'is_login' ) ) { function is_login() { return ! empty( $GLOBALS['w']['login'] ); } }
$GLOBALS['w']['login'] = true;
$at_login              = array( WPCPM_Language::follow( null ) );
$_GET['wp_lang']       = 'de_DE';
$at_login[]            = WPCPM_Language::follow( null );
unset( $_GET['wp_lang'] );
$_COOKIE['wp_lang'] = 'de_DE';
$at_login[]         = WPCPM_Language::follow( null );
$GLOBALS['w']['login'] = false;
$at_login[]            = WPCPM_Language::follow( null );
unset( $_COOKIE['wp_lang'] );
ck( 'the login page: the cookie is followed, until a language is chosen in WordPress\'s own list there; that choice counts nowhere else', $at_login, array( 'pl_PL', null, null, 'pl_PL' ) );
$_COOKIE['wordpress_wpcpm_language'] = 'ja';
ck( 'site page signed out: unoffered cookie is ignored', WPCPM_Language::follow( null ), null );
unset( $_COOKIE['wordpress_wpcpm_language'] );
ck( 'site page signed out: missing cookie leaves site language', WPCPM_Language::follow( null ), null );

// With no language shipped, follow() asks nobody who is signed in and never reads the cookie.
class WPCPM_Test_Cookie_Jar implements ArrayAccess {
	public $touched = 0;
	public function offsetExists( $offset ): bool { ++$this->touched; return true; }
	public function offsetGet( $offset ): mixed { ++$this->touched; return 'pl_PL'; }
	public function offsetSet( $offset, $value ): void {}
	public function offsetUnset( $offset ): void {}
}
catalogs( array() );
reset_world();
$GLOBALS['w']['user'] = 0;
$jar     = new WPCPM_Test_Cookie_Jar();
$_COOKIE = $jar;
ck( 'no catalog: follow() leaves the locale as it was', WPCPM_Language::follow( null ), null );
ck( 'no catalog: follow() never asks who is signed in', $GLOBALS['w']['asked'], 0 );
ck( 'no catalog: follow() never reads the cookie', $jar->touched, 0 );
$_COOKIE = array();
catalogs( array( 'pl_PL', 'pt_BR' ) );
reset_world();
$GLOBALS['w']['meta'][7]['locale'] = 'pl_PL';

// admin-ajax.php: signed out and signed in.
$GLOBALS['w']['admin']               = true;
$GLOBALS['w']['ajax']                = true;
$GLOBALS['w']['user']                = 0;
$_COOKIE['wordpress_wpcpm_language'] = 'pt_BR';
ck( 'admin-ajax signed out: offered cookie is followed', WPCPM_Language::follow( null ), 'pt_BR' );
$_COOKIE['wordpress_wpcpm_language'] = 'ja';
ck( 'admin-ajax signed out: unoffered cookie is ignored', WPCPM_Language::follow( null ), null );
unset( $_COOKIE['wordpress_wpcpm_language'] );
ck( 'admin-ajax signed out: missing cookie leaves site language', WPCPM_Language::follow( null ), null );
$GLOBALS['w']['user']                = 7;
$GLOBALS['w']['meta'][7]['locale']   = 'pl_PL';
$_COOKIE['wordpress_wpcpm_language'] = 'pt_BR';
ck( 'admin-ajax signed in: account choice wins over offered cookie', WPCPM_Language::follow( null ), 'pl_PL' );
unset( $GLOBALS['w']['meta'][7]['locale'] );
ck( 'admin-ajax signed in: account with no language ignores offered cookie', WPCPM_Language::follow( null ), null );

// admin-post.php: signed out and signed in.
$GLOBALS['w']['admin']               = true;
$GLOBALS['w']['ajax']                = false;
$GLOBALS['pagenow']                  = 'admin-post.php';
$GLOBALS['w']['user']                = 0;
$_COOKIE['wordpress_wpcpm_language'] = 'pl_PL';
ck( 'admin-post signed out: offered cookie is followed', WPCPM_Language::follow( null ), 'pl_PL' );
$_COOKIE['wordpress_wpcpm_language'] = 'ja';
ck( 'admin-post signed out: unoffered cookie is ignored', WPCPM_Language::follow( null ), null );
unset( $_COOKIE['wordpress_wpcpm_language'] );
ck( 'admin-post signed out: missing cookie leaves site language', WPCPM_Language::follow( null ), null );
$GLOBALS['w']['user']                = 7;
$GLOBALS['w']['meta'][7]['locale']   = 'pt_BR';
$_COOKIE['wordpress_wpcpm_language'] = 'pl_PL';
ck( 'admin-post signed in: account choice wins over offered cookie', WPCPM_Language::follow( null ), 'pt_BR' );
unset( $GLOBALS['w']['meta'][7]['locale'] );
ck( 'admin-post signed in: account with no language ignores offered cookie', WPCPM_Language::follow( null ), null );

// wp-admin screen: stays WordPress's for both signed in and signed out.
$GLOBALS['w']['admin']               = true;
$GLOBALS['w']['ajax']                = false;
$GLOBALS['pagenow']                  = 'edit.php';
$GLOBALS['w']['user']                = 7;
$GLOBALS['w']['meta'][7]['locale']   = 'pl_PL';
$_COOKIE['wordpress_wpcpm_language'] = 'pl_PL';
ck( 'wp-admin screen signed in: left to WordPress', WPCPM_Language::follow( null ), null );
$GLOBALS['w']['user'] = 0;
ck( 'wp-admin screen signed out: cookie is not read', WPCPM_Language::follow( null ), null );

// Scheduled jobs: stays WordPress's.
$GLOBALS['w']['admin']               = false;
$GLOBALS['pagenow']                  = '';
$GLOBALS['w']['cron']                = true;
$GLOBALS['w']['user']                = 7;
$GLOBALS['w']['meta'][7]['locale']   = 'pl_PL';
$_COOKIE['wordpress_wpcpm_language'] = 'pl_PL';
ck( 'cron signed in: left to WordPress', WPCPM_Language::follow( null ), null );
$GLOBALS['w']['user'] = 0;
ck( 'cron signed out: cookie is not read', WPCPM_Language::follow( null ), null );

// Before plugins_loaded: early return stays.
$GLOBALS['w']['cron']                = false;
$GLOBALS['w']['loaded']              = false;
$GLOBALS['w']['user']                = 7;
$GLOBALS['w']['meta'][7]['locale']   = 'pl_PL';
$_COOKIE['wordpress_wpcpm_language'] = 'pl_PL';
ck( 'before plugins_loaded signed in: not answered', WPCPM_Language::follow( null ), null );
$GLOBALS['w']['user'] = 0;
ck( 'before plugins_loaded signed out: cookie is not read', WPCPM_Language::follow( null ), null );

// REST request (with REST_REQUEST defined true): signed out and signed in.
$GLOBALS['w']['loaded'] = true;
if ( ! defined( 'REST_REQUEST' ) ) {
	define( 'REST_REQUEST', true );
}
$GLOBALS['w']['user']                = 0;
$_COOKIE['wordpress_wpcpm_language'] = 'pl_PL';
ck( 'REST request signed out: offered cookie is followed', WPCPM_Language::follow( null ), 'pl_PL' );
$_COOKIE['wordpress_wpcpm_language'] = 'ja';
ck( 'REST request signed out: unoffered cookie is ignored', WPCPM_Language::follow( null ), null );
unset( $_COOKIE['wordpress_wpcpm_language'] );
ck( 'REST request signed out: missing cookie leaves site language', WPCPM_Language::follow( null ), null );
$GLOBALS['w']['user']                = 7;
$GLOBALS['w']['meta'][7]['locale']   = 'pt_BR';
$_COOKIE['wordpress_wpcpm_language'] = 'pl_PL';
ck( 'REST request signed in: account choice wins over offered cookie', WPCPM_Language::follow( null ), 'pt_BR' );
unset( $GLOBALS['w']['meta'][7]['locale'] );
ck( 'REST request signed in: account with no language ignores offered cookie', WPCPM_Language::follow( null ), null );

// Command line (WP_CLI): stays WordPress's (tested in a fresh PHP process where WP_CLI is true).
$cli_probe = 'define("ABSPATH", __DIR__ . "/"); define("WPCPM_PLUGIN_DIR", ' . var_export( WPCPM_PLUGIN_DIR, true ) . '); define("WP_CLI", true); '
	. 'function did_action($h){return 1;} function is_admin(){return false;} function wp_doing_cron(){return false;} function wp_doing_ajax(){return false;} '
	. 'function is_user_logged_in(){return false;} function wp_unslash($v){return $v;} '
	. 'require ' . var_export( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-language.php', true ) . '; '
	. '$p = new ReflectionProperty("WPCPM_Language","catalogs"); if (PHP_VERSION_ID < 80100) { $p->setAccessible(true); } $p->setValue(null, array("pl_PL")); '
	. '$_COOKIE["wordpress_wpcpm_language"] = "pl_PL"; '
	. 'echo var_export(WPCPM_Language::follow(null), true);';
$cli_out   = trim( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $cli_probe ) ) );
ck( 'WP_CLI signed out: cookie is not read', $cli_out, 'NULL' );

// An email is written in its reader's language, not the sender's: while WordPress has switched, the class says nothing.
reset_world();
catalogs( array( 'de_DE', 'nl_NL' ) );
$GLOBALS['w']['meta'][7]['locale'] = 'de_DE';
$GLOBALS['wp_locale_switcher']     = new WPCPM_Test_Switcher( true );
ck( 'while an email is being written in another language, the sender\'s own does not come back', WPCPM_Language::follow( null ), null );
$GLOBALS['wp_locale_switcher'] = new WPCPM_Test_Switcher( false );
ck( 'and does once it is written', WPCPM_Language::follow( null ), 'de_DE' );
unset( $GLOBALS['wp_locale_switcher'] );
ck( 'asked before WordPress has its switcher, it answers', WPCPM_Language::follow( null ), 'de_DE' );

// WordPress switches only to a language whose own files are on the server, unless told of more.
ck( 'WordPress\'s switcher is told of the plugin\'s languages and of the site\'s own, each once', WPCPM_Language::with_catalogs( array( 'nl_NL', 'fr_FR' ) ), array( 'nl_NL', 'fr_FR', 'de_DE', 'en_US' ) );
ck( 'and of nothing but the site\'s own when there is no catalog', array( catalogs( array() ), WPCPM_Language::with_catalogs( array( 'fr_FR' ) ) )[1], array( 'fr_FR', 'en_US' ) );

// The direction of a page is WordPress's to say, and it says it from its own files for the language.
reset_world();
catalogs( array( 'de_DE', 'fa_IR' ) );
$GLOBALS['w']['locale'] = 'fa_IR';
ck( 'a page in Persian is right to left with no WordPress files for Persian', WPCPM_Language::direction( 'ltr', 'ltr', 'text direction' ), 'rtl' );
ck( 'what WordPress\'s own files say stands', WPCPM_Language::direction( 'rtl', 'ltr', 'text direction' ), 'rtl' );
ck( 'another word with a context is left alone', array( WPCPM_Language::direction( 'ltr', 'ltr', 'other' ), WPCPM_Language::direction( 'May', 'May', 'text direction' ) ), array( 'ltr', 'May' ) );
$GLOBALS['w']['admin'] = true;
ck( 'wp-admin, in English without those files, stays left to right', WPCPM_Language::direction( 'ltr', 'ltr', 'text direction' ), 'ltr' );
$GLOBALS['w']['admin']  = false;
$GLOBALS['w']['locale'] = 'de_DE';
ck( 'a page in German is left to right', WPCPM_Language::direction( 'ltr', 'ltr', 'text direction' ), 'ltr' );
$GLOBALS['w']['locale'] = 'ar';
ck( 'a language the plugin has no translation for is WordPress\'s to answer', WPCPM_Language::direction( 'ltr', 'ltr', 'text direction' ), 'ltr' );
ck(
	'the languages written from right to left, by their code',
	array_map( array( 'WPCPM_Language', 'is_right_to_left' ), array( 'fa_IR', 'fa_AF', 'ar', 'ary', 'he_IL', 'skr', 'ur', 'ug_CN', 'de_DE', 'fi', 'hi_IN', 'sk_SK', '' ) ),
	array( true, true, true, true, true, true, true, true, false, false, false, false, false )
);
catalogs( array( 'pl_PL', 'pt_BR' ) );

echo "\n=== What the form lists ===\n";

$choices = WPCPM_Language::choices( 'en_US', array( 'pl_PL', 'pt_BR', 'pt_PT', 'en_US' ) );
ck( 'the site\'s language first, as the empty value, then each catalog once', array_keys( $choices ), array( '', 'pl_PL', 'pt_BR', 'pt_PT' ) );
ck( 'each is marked as its own language for a screen reader', array_column( $choices, 'lang' ), array( 'en-US', 'pl-PL', 'pt-BR', 'pt-PT' ) );
ck( 'two of one language are told apart', $choices['pt_BR']['name'] !== $choices['pt_PT']['name'], true );
ck( 'a variant is marked as its language', WPCPM_Language::choices( 'en_US', array( 'de_DE_formal' ) )['de_DE_formal']['lang'], 'de-DE' );
ck( 'a language PHP does not know keeps its code', WPCPM_Language::name( 'qqq_ZZ' ), 'qqq_ZZ' );
ck( 'a name is never empty', '' !== WPCPM_Language::name( 'pl_PL' ), true );

echo "\n=== Point 3: The switcher ===\n";

ck( 'a country\'s flag is its two letters as regional indicators', WPCPM_Language::flag( 'pl_PL' ), "\u{1F1F5}\u{1F1F1}" );
ck( 'a variant keeps its country\'s', WPCPM_Language::flag( 'de_DE_formal' ), "\u{1F1E9}\u{1F1EA}" );
ck( 'a language of one country has that country\'s', WPCPM_Language::flag( 'ja' ), "\u{1F1EF}\u{1F1F5}" );
ck( 'a language of no one country has none', WPCPM_Language::flag( 'ar' ), '' );
ck( 'every choice carries its flag', WPCPM_Language::choices( 'en_US', array( 'pl_PL' ) )['']['flag'], "\u{1F1FA}\u{1F1F8}" );

reset_world();
$form = picker_of( 7 );
ck( 'a reader is given the switcher, closed', 1 === substr_count( $form, '<details class="wpcpm-language" id="wpcpm-language">' ), true );
ck( 'it shows the language being read, named to a screen reader', 1 === preg_match( '#<summary class="wpcpm-language__current"><span class="screen-reader-text">Language:</span><span class="wpcpm-language__flag" aria-hidden="true">[^<]+</span><span class="wpcpm-language__name" lang="en-US">[^<]+</span></summary>#', $form ), true );
ck( 'a flag is hidden from a screen reader', substr_count( $form, '<span class="wpcpm-language__flag" aria-hidden="true">' ), 4 );
ck( 'its form posts to its own handler, with a nonce', false !== strpos( $form, 'name="action" value="wpcpm_language"' ) && false !== strpos( $form, '_wpnonce' ), true );
ck( 'each language is a button that saves it, the site\'s first', 1 === preg_match( '/<button type="submit" class="wpcpm-language__choice" name="wpcpm_language" value="" lang="en-US" aria-current="true">.*<button type="submit" class="wpcpm-language__choice" name="wpcpm_language" value="pl_PL" lang="pl-PL">.*value="pt_BR" lang="pt-BR">/s', $form ), true );
ck( 'there is no list to open and no second button to press', false === strpos( $form, '<select' ) && 3 === substr_count( $form, '<button' ), true );
ck(
	'under the list sits the Help translate this site link in the same tab',
	1 === preg_match( '#</ul><a class="wpcpm-language__translate" href="https://translate\.wordpress\.org/projects/meta/credits/">Help translate this site</a></form>#', $form ) && false === strpos( $form, 'target=' ),
	true
);
ck( 'a second call to picker() on the same request prints nothing', picker_of( 7 ), '' );

reset_world();
$GLOBALS['w']['meta'][7]['locale'] = 'pt_BR';
$form = picker_of( 7 );
ck( 'a reader\'s own choice is the one shown and the one marked', false !== strpos( $form, 'lang="pt-BR">' ) && 1 === substr_count( $form, 'aria-current="true"' ) && false !== strpos( $form, 'value="pt_BR" lang="pt-BR" aria-current="true"' ), true );

// Signed-out visitor: gets switcher, no nonce, current choice read from cookie.
reset_world();
$GLOBALS['w']['user']                = 0;
$_COOKIE['wordpress_wpcpm_language'] = 'pl_PL';
$visitor_form                        = picker_of( 0 );
ck( 'a signed-out visitor is given the switcher', 1 === substr_count( $visitor_form, '<details class="wpcpm-language" id="wpcpm-language">' ), true );
ck( 'a signed-out visitor\'s switcher carries no nonce field', false === strpos( $visitor_form, '_wpnonce' ), true );
ck( 'a signed-out visitor\'s current choice comes from the cookie', false !== strpos( $visitor_form, 'value="pl_PL" lang="pl-PL" aria-current="true"' ), true );
ck( 'a signed-out visitor\'s switcher also carries the Help translate this site link', false !== strpos( $visitor_form, 'href="https://translate.wordpress.org/projects/meta/credits/">Help translate this site</a>' ), true );
ck( 'a second call for a signed-out visitor prints nothing', picker_of( 0 ), '' );

// Signed-out visitor with unoffered cookie falls back to site language.
reset_world();
$GLOBALS['w']['user']                = 0;
$_COOKIE['wordpress_wpcpm_language'] = 'ja';
$visitor_default                     = picker_of( null );
ck( 'a signed-out visitor with an unoffered cookie sees the site\'s language marked', false !== strpos( $visitor_default, 'value="" lang="en-US" aria-current="true"' ), true );

// An Administrator has the list everybody has; empty catalogs print nothing.
reset_world();
$everybody = picker_of( 7 );
reset_world();
$GLOBALS['w']['manage'] = true;
ck( 'an Administrator is given the list everybody else is', array( '' !== $everybody, picker_of( 7 ) === $everybody ), array( true, true ) );
reset_world();
catalogs( array() );
ck( 'with no catalog there is no switcher', picker_of( 7 ), '' );
$GLOBALS['w']['user'] = 0;
ck( 'nor for a signed-out visitor with no catalog', picker_of( 0 ), '' );

echo "\n=== Point 2: Keeping the choice (handle) ===\n";

catalogs( array( 'pl_PL', 'pt_BR' ) );
capture_cookies();
reset_world();
ck( 'signed in: a language the switcher offered is kept', handle_with( 'pl_PL' ), 'redirect' );
ck( 'signed in: on the account, where WordPress keeps it', $GLOBALS['w']['meta'][7]['locale'], 'pl_PL' );
ck( 'signed in: nocache_headers() is sent', $GLOBALS['w']['nocache'], true );
ck( 'signed in: no cookie is written', $GLOBALS['w']['cookies'], array() );
ck( 'signed in: the reader goes back to the page they came from, at its top', $GLOBALS['w']['redirect'], 'http://example.test/student-dashboard/?a=1' );

ck( 'signed in: a language the switcher did not offer goes back too', handle_with( '../../x' ), 'redirect' );
ck( 'signed in: and leaves the account as it was', $GLOBALS['w']['meta'][7]['locale'], 'pl_PL' );

handle_with( '' );
ck( 'signed in: the site\'s language takes the account\'s away', isset( $GLOBALS['w']['meta'][7]['locale'] ), false );

$GLOBALS['w']['referer'] = '';
handle_with( 'pt_BR' );
ck( 'signed in: with no page to go back to, the homepage', $GLOBALS['w']['redirect'], 'http://example.test/' );

$GLOBALS['w']['nonce_ok'] = false;
ck( 'signed in: a press without the nonce stops', handle_with( 'pl_PL' ), 'nonce' );
ck( 'signed in: and keeps nothing', $GLOBALS['w']['meta'][7]['locale'], 'pt_BR' );

// Signed-out handler: sets cookie with every attribute, no nonce, nocache_headers().
reset_world();
$GLOBALS['w']['user']     = 0;
$GLOBALS['w']['ssl']      = true;
$GLOBALS['w']['nonce_ok'] = false;
$before                   = time();
$result                   = handle_with( 'pl_PL' );
$after                    = time();
$cookie                   = isset( $GLOBALS['w']['cookies'][0] ) ? $GLOBALS['w']['cookies'][0] : array( 'name' => null, 'value' => null, 'options' => array() );
ck( 'signed out: offered locale redirects without a 403 or nonce failure', $result, 'redirect' );
ck( 'signed out: never reads or checks a nonce', $GLOBALS['w']['nonce_checked'], false );
ck( 'signed out: nocache_headers() is sent', $GLOBALS['w']['nocache'], true );
ck( 'signed out: goes back to the page they came from, at its top', $GLOBALS['w']['redirect'], 'http://example.test/student-dashboard/?a=1' );
ck( 'signed out: cookie name is wordpress_wpcpm_language', $cookie['name'], 'wordpress_wpcpm_language' );
ck( 'signed out: cookie value is the offered locale', $cookie['value'], 'pl_PL' );
ck(
	'signed out: cookie expires in one year',
	isset( $cookie['options']['expires'] ) && $cookie['options']['expires'] >= $before + YEAR_IN_SECONDS && $cookie['options']['expires'] <= $after + YEAR_IN_SECONDS,
	true
);
ck( 'signed out: cookie path defaults to / when COOKIEPATH is undefined', isset( $cookie['options']['path'] ) ? $cookie['options']['path'] : null, '/' );
ck( 'signed out: cookie domain defaults to empty when COOKIE_DOMAIN is undefined', isset( $cookie['options']['domain'] ) ? $cookie['options']['domain'] : null, '' );
ck( 'signed out: cookie Secure is true when is_ssl() is true', isset( $cookie['options']['secure'] ) ? $cookie['options']['secure'] : null, true );
ck( 'signed out: cookie HttpOnly is true', isset( $cookie['options']['httponly'] ) ? $cookie['options']['httponly'] : null, true );
ck( 'signed out: cookie SameSite is Lax', isset( $cookie['options']['samesite'] ) ? $cookie['options']['samesite'] : null, 'Lax' );

// Signed-out handler: Secure false when not SSL, and COOKIEPATH / COOKIE_DOMAIN honored when defined.
define( 'COOKIEPATH', '/sub/' );
define( 'COOKIE_DOMAIN', '.example.org' );
reset_world();
$GLOBALS['w']['user'] = 0;
$GLOBALS['w']['ssl']  = false;
handle_with( 'pt_BR' );
$cookie2 = isset( $GLOBALS['w']['cookies'][0] ) ? $GLOBALS['w']['cookies'][0] : array( 'options' => array() );
ck( 'signed out: cookie path uses COOKIEPATH when defined', isset( $cookie2['options']['path'] ) ? $cookie2['options']['path'] : null, '/sub/' );
ck( 'signed out: cookie domain uses COOKIE_DOMAIN when defined', isset( $cookie2['options']['domain'] ) ? $cookie2['options']['domain'] : null, '.example.org' );
ck( 'signed out: cookie Secure is false when is_ssl() is false', isset( $cookie2['options']['secure'] ) ? $cookie2['options']['secure'] : null, false );

// Signed-out handler: empty value deletes the cookie.
reset_world();
$GLOBALS['w']['user']     = 0;
$GLOBALS['w']['ssl']      = true;
$GLOBALS['w']['nonce_ok'] = false;
$del_result               = handle_with( '' );
$del_cookie               = isset( $GLOBALS['w']['cookies'][0] ) ? $GLOBALS['w']['cookies'][0] : array( 'name' => null, 'value' => null, 'options' => array() );
ck( 'signed out: empty value redirects with nocache_headers()', array( $del_result, $GLOBALS['w']['nocache'] ), array( 'redirect', true ) );
ck( 'signed out: empty value deletes the cookie with empty value and past expiry', array( $del_cookie['name'], $del_cookie['value'], isset( $del_cookie['options']['expires'] ) && $del_cookie['options']['expires'] < time() ), array( 'wordpress_wpcpm_language', '', true ) );
ck( 'signed out: deleted cookie keeps path, domain, Secure, HttpOnly, SameSite', array( $del_cookie['options']['path'] ?? null, $del_cookie['options']['domain'] ?? null, $del_cookie['options']['secure'] ?? null, $del_cookie['options']['httponly'] ?? null, $del_cookie['options']['samesite'] ?? null ), array( '/sub/', '.example.org', true, true, 'Lax' ) );

// Signed-out handler: unoffered locale or missing field changes nothing.
reset_world();
$GLOBALS['w']['user'] = 0;
ck( 'signed out: unoffered locale redirects without writing a cookie', array( handle_with( '../../x' ), $GLOBALS['w']['cookies'], $GLOBALS['w']['nocache'] ), array( 'redirect', array(), true ) );
reset_world();
$GLOBALS['w']['user'] = 0;
ck( 'signed out: missing field redirects without writing or deleting a cookie', array( handle_with( null ), $GLOBALS['w']['cookies'], $GLOBALS['w']['nocache'] ), array( 'redirect', array(), true ) );

echo "\n=== Point 4: New account adopts visitor's cookie on user_register ===\n";

reset_world();
$GLOBALS['w']['user']                = 0;
$_COOKIE['wordpress_wpcpm_language'] = 'pl_PL';
WPCPM_Language::adopt_cookie( 42 );
ck( 'self-signup with offered cookie copies locale to the new account', $GLOBALS['w']['meta'][42]['locale'] ?? '', 'pl_PL' );

reset_world();
$GLOBALS['w']['user']                 = 0;
$GLOBALS['w']['meta'][43]['locale']   = 'pt_BR';
$_COOKIE['wordpress_wpcpm_language']  = 'pl_PL';
WPCPM_Language::adopt_cookie( 43 );
ck( 'self-signup does not overwrite an account\'s own locale meta', $GLOBALS['w']['meta'][43]['locale'], 'pt_BR' );

reset_world();
$GLOBALS['w']['user']                = 0;
$_COOKIE['wordpress_wpcpm_language'] = 'ja';
WPCPM_Language::adopt_cookie( 44 );
ck( 'self-signup with unoffered cookie writes nothing', isset( $GLOBALS['w']['meta'][44]['locale'] ), false );

reset_world();
$GLOBALS['w']['user'] = 0;
WPCPM_Language::adopt_cookie( 45 );
ck( 'self-signup with missing cookie writes nothing', isset( $GLOBALS['w']['meta'][45]['locale'] ), false );

reset_world();
$GLOBALS['w']['user']                = 1;
$_COOKIE['wordpress_wpcpm_language'] = 'pl_PL';
WPCPM_Language::adopt_cookie( 46 );
ck( 'account created while someone is signed in never takes a cookie', isset( $GLOBALS['w']['meta'][46]['locale'] ), false );

echo "\n=== Point 5 & 6: The header block wpcpm/language and language.css ===\n";

ck( 'BLOCK constant is wpcpm/language', defined( 'WPCPM_Language::BLOCK' ) ? WPCPM_Language::BLOCK : null, 'wpcpm/language' );
ck( 'STYLE constant is wpcpm-language', defined( 'WPCPM_Language::STYLE' ) ? WPCPM_Language::STYLE : null, 'wpcpm-language' );

$block_json_path = WPCPM_PLUGIN_DIR . 'blocks/language/block.json';
$block_json      = file_exists( $block_json_path ) ? json_decode( (string) file_get_contents( $block_json_path ), true ) : null;
ck( 'blocks/language/block.json exists and decodes', is_array( $block_json ), true );
ck( 'block name is wpcpm/language', is_array( $block_json ) ? ( $block_json['name'] ?? null ) : null, 'wpcpm/language' );
ck( 'block is hidden from the inserter', is_array( $block_json ) ? ( $block_json['supports']['inserter'] ?? null ) : null, false );
ck( 'block has no attributes and no script', is_array( $block_json ) && ! isset( $block_json['attributes'], $block_json['script'], $block_json['editorScript'], $block_json['viewScript'] ), true );
ck( 'block declares wpcpm-language as its style', is_array( $block_json ) ? ( $block_json['style'] ?? null ) : null, 'wpcpm-language' );

reset_world();
WPCPM_Language::register_block();
ck(
	'register_block() registers assets/css/language.css as wpcpm-language',
	isset( $GLOBALS['w']['styles_reg']['wpcpm-language']['src'] ) ? $GLOBALS['w']['styles_reg']['wpcpm-language']['src'] : null,
	WPCPM_PLUGIN_URL . 'assets/css/language.css'
);
ck(
	'register_block() registers blocks/language with render_block callback',
	array(
		isset( $GLOBALS['w']['blocks'][0][0] ) ? $GLOBALS['w']['blocks'][0][0] : null,
		isset( $GLOBALS['w']['blocks'][0][1]['render_callback'] ) ? $GLOBALS['w']['blocks'][0][1]['render_callback'] : null,
	),
	array(
		WPCPM_PLUGIN_DIR . 'blocks/language',
		array( 'WPCPM_Language', 'render_block' ),
	)
);

// Header block rendering: adds wpcpm-language--menu and suppresses a later dashboard picker() call.
reset_world();
$GLOBALS['w']['user']                = 0;
$_COOKIE['wordpress_wpcpm_language'] = 'pt_BR';
$header_html                         = WPCPM_Language::render_block();
ck( 'render_block() adds wpcpm-language--menu to the switcher', 1 === substr_count( $header_html, '<details class="wpcpm-language wpcpm-language--menu" id="wpcpm-language">' ), true );
ck( 'render_block() renders the signed-out visitor\'s cookie choice with no nonce', false !== strpos( $header_html, 'value="pt_BR" lang="pt-BR" aria-current="true"' ) && false === strpos( $header_html, '_wpnonce' ), true );
ck( 'a dashboard picker() call after render_block() on the same request prints nothing', picker_of( 7 ), '' );

reset_world();
$GLOBALS['w']['manage'] = true;
ck( 'render_block() draws the list in the header for an Administrator too', 1 === substr_count( WPCPM_Language::render_block(), '<details class="wpcpm-language wpcpm-language--menu" id="wpcpm-language">' ), true );

reset_world();
WPCPM_Language::enqueue_style();
ck( 'enqueue_style() registers and enqueues wpcpm-language', array( isset( $GLOBALS['w']['styles_reg']['wpcpm-language'] ), in_array( 'wpcpm-language', $GLOBALS['w']['styles_enq'], true ) ), array( true, true ) );

$dashboard_css = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/dashboard.css' );
$language_css  = file_exists( WPCPM_PLUGIN_DIR . 'assets/css/language.css' ) ? (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/language.css' ) : '';
ck( 'dashboard.css no longer carries .wpcpm-language rules', false === strpos( $dashboard_css, '.wpcpm-language' ), true );
ck( 'assets/css/language.css carries the moved .wpcpm-language rules', false !== strpos( $language_css, '.wpcpm-language {' ) && false !== strpos( $language_css, '.wpcpm-language__choice[aria-current="true"]' ), true );
ck( 'assets/css/language.css carries the menu dropdown rules (12rem, 2px, surface, hairline, narrow viewport)', false !== strpos( $language_css, '.wpcpm-language--menu' ) && false !== strpos( $language_css, 'min-width: 12rem' ) && false !== strpos( $language_css, 'border-radius: 2px' ) && false !== strpos( $language_css, 'inset-inline: 16px' ) && false === strpos( $language_css, 'position: fixed' ), true );
ck( 'assets/css/language.css styles the translate link', false !== strpos( $language_css, '.wpcpm-language__translate' ), true );

// The switcher brings its own sheet, so no dashboard asks for it.

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
