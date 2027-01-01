<?php
/**
 * The site around the Emails pages of the Administrator Dashboard, for the four suites that draw and press them:
 * bin/test-emails-view.php (the pages' addresses and the list), bin/test-email-page-view.php (one email, its test, its
 * editing, and the signature and footer), bin/test-email-log-view.php (the log) and bin/test-emails-language.php (which
 * language an email and its page are in).
 *
 * WordPress's functions are stood in for, and so are the dashboards, each by its address. The emails, their texts, the
 * edits, the typed text, the flash, the way back, the shared parts, the log and the tool are the real ones. The mail is
 * kept in `$GLOBALS['mail']` and never sent.
 *
 * Loaded with `require_once __DIR__ . '/stubs/emails-world.php';` from a suite's header, after its own check that it runs
 * on the command line.
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__, 2 ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', 'test' );

/** The dashboard's page, and its Emails view: what every address of these suites starts with. */
define( 'DASHBOARD', 'https://example.test/administrator-dashboard/' );
define( 'EMAILS', DASHBOARD . '?wpcpm_view=emails' );

class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $user_login = '', $roles = array(), $caps = array();
	public function __construct( $id = 0, $name = '', $email = '', array $roles = array(), array $caps = array() ) {
		$this->ID           = $id;
		$this->display_name = $name;
		$this->user_email   = $email;
		$this->user_login   = strtolower( str_replace( ' ', '.', $name ) );
		$this->roles        = $roles;
		$this->caps         = $caps;
	}
	public function exists() { return $this->ID > 0; }
}
class WP_Error {
	private $code, $message;
	public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
class RedirectSignal extends Exception {}
class DieSignal extends Exception {}

$GLOBALS['opts']      = array(
	'timezone_string' => 'Europe/Warsaw',
	'date_format'     => 'F j, Y',
	'time_format'     => 'g:i a',
);
$GLOBALS['umeta']     = array();
$GLOBALS['hooked']    = array();
$GLOBALS['mail']      = array();
$GLOBALS['mail_ok']   = true;
$GLOBALS['can']       = true;
$GLOBALS['uid']       = 1;
$GLOBALS['users']     = array();
$GLOBALS['cached']    = array();
$GLOBALS['styles']    = array();
$GLOBALS['scripts']   = array();
$GLOBALS['dashboard'] = DASHBOARD;
$GLOBALS['tool_out']  = false;
$GLOBALS['filters']   = array();

/** The languages the emails are translated into: none, until a suite says so (bin/test-emails-language.php). */
$GLOBALS['translated'] = array();

/** Every text has its translation in each language of `$GLOBALS['translated']`: the language's name before the text. */
function __( $s, $d = null ) { return in_array( determine_locale(), $GLOBALS['translated'], true ) ? determine_locale() . ': ' . $s : $s; }
function _n( $a, $b, $n, $d = null ) { return __( 1 === (int) $n ? $a : $b ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( __( $s ) ); }
function esc_html_e( $s, $d = null ) { echo esc_html( __( $s ) ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8', false ); }
function esc_attr__( $s, $d = null ) { return esc_attr( __( $s ) ); }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return str_replace( '&', '&#038;', (string) $s ); }
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_html_class( $s ) { return preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $s ); }
function sanitize_email( $e ) { $e = trim( (string) $e ); return filter_var( $e, FILTER_VALIDATE_EMAIL ) ? $e : ''; }
function absint( $n ) { return abs( (int) $n ); }
function wp_unslash( $v ) { return $v; }
function wp_slash( $v ) { return $v; }
function wp_check_invalid_utf8( $s, $strip = false ) { return (string) $s; }
function number_format_i18n( $n ) { return number_format( (float) $n ); }
function is_email( $s ) { return false !== filter_var( (string) $s, FILTER_VALIDATE_EMAIL ) ? $s : false; }
function remove_accents( $s, $locale = '' ) { return strtr( (string) $s, array( 'Ă' => 'A', 'ă' => 'a', 'Î' => 'I', 'î' => 'i', 'ł' => 'l', 'ó' => 'o', 'é' => 'e' ) ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( (string) $u, $c ); }
function wp_parse_str( $s, &$out ) { parse_str( (string) $s, $out ); }
function wp_parse_args( $a, $d = array() ) { return array_merge( $d, (array) $a ); }
function user_can( $user, $cap ) { return in_array( $cap, (array) ( is_object( $user ) ? $user->caps : array() ), true ); }
function current_user_can( $cap ) { return 'unfiltered_html' !== $cap && (bool) $GLOBALS['can']; }
function get_bloginfo( $k = 'name' ) { return 'WordPress Credits'; }
function wp_login_url( $r = '' ) { return 'https://example.test/wp-login.php'; }
function wp_lostpassword_url( $r = '' ) { return 'https://example.test/wp-login.php?action=lostpassword'; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function is_admin() { return false; }
function get_edit_user_link( $id ) { return 'https://example.test/wp-admin/user-edit.php?user_id=' . (int) $id; }
function wp_create_nonce( $action = -1 ) { return 'nonce:' . $action; }
function wp_referer_field( $echo = true ) { return ''; }
function wp_nonce_field( $action = -1, $name = '_wpnonce' ) { echo '<input type="hidden" id="' . $name . '" name="' . $name . '" value="nonce:' . $action . '" />'; }
/** Core's: the nonce posted has to be the action's own, so a form that carries another's is refused as on a site. */
function check_admin_referer( $action = -1, $name = '_wpnonce' ) {
	if ( ! isset( $_POST[ $name ] ) || 'nonce:' . $action !== $_POST[ $name ] ) {
		throw new DieSignal( 'The link you followed has expired.' );
	}

	return true;
}
function wp_verify_nonce( $nonce, $action = -1 ) { return 'nonce:' . $action === $nonce ? 1 : false; }
function wp_nonce_ays( $action ) { throw new DieSignal( 'The link you followed has expired.' ); }
function wp_die( $m = '' ) { throw new DieSignal( (string) $m ); }
function wp_safe_redirect( $to ) { throw new RedirectSignal( (string) $to ); }
function get_current_user_id() { return $GLOBALS['uid']; }
function wp_get_current_user() { return $GLOBALS['users'][ $GLOBALS['uid'] ] ?? new WP_User( 0 ); }
function get_user_by( $field, $value ) { return $GLOBALS['users'][ (int) $value ] ?? false; }
function cache_users( $ids ) { $GLOBALS['cached'][] = $ids; }
function get_user_meta( $id, $k, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; return true; }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
/** The options are read from `$GLOBALS['opts']` every time, so there is no copy to drop. */
function wp_cache_get( $k, $group = '' ) { return false; }
function wp_cache_delete( $k, $group = '' ) { return true; }
function delete_option( $k ) { $had = array_key_exists( $k, $GLOBALS['opts'] ); unset( $GLOBALS['opts'][ $k ] ); return $had; }
function wp_timezone_string() { return (string) get_option( 'timezone_string', 'UTC' ); }
function wp_timezone() { return new DateTimeZone( wp_timezone_string() ); }
function wp_date( $format, $timestamp = null, $zone = null ) { return ( new DateTimeImmutable( '@' . (int) ( null === $timestamp ? time() : $timestamp ) ) )->setTimezone( $zone instanceof DateTimeZone ? $zone : wp_timezone() )->format( $format ); }
function date_i18n( $format, $timestamp = false, $gmt = false ) { return wp_date( $format, false === $timestamp ? null : $timestamp ); }
function human_time_diff( $from, $to = 0 ) { return round( abs( (int) $to - (int) $from ) / HOUR_IN_SECONDS ) . ' hours'; }
function add_action( $h, $cb, $p = 10, $n = 1 ) { $GLOBALS['hooked'][] = $h; return true; }
function add_filter( $h, $cb, $p = 10, $n = 1 ) { $GLOBALS['filters'][ $h ][] = $cb; return true; }
function apply_filters( $h, $v, ...$more ) {
	foreach ( $GLOBALS['filters'][ $h ] ?? array() as $cb ) {
		$v = $cb( $v, ...$more );
	}

	return $v;
}
/** WordPress's switch of languages, as bin/test-mail-language.php stands in for it: a filter asked first, then the switch. */
function get_locale() { return is_locale_switched() ? end( $GLOBALS['switched'] ) : ( $GLOBALS['locale'] ?? 'en_US' ); }
function get_user_locale( $id = 0 ) { $own = get_user_meta( $id ? $id : get_current_user_id(), 'locale', true ); return $own ? $own : get_locale(); }
function determine_locale() { $first = apply_filters( 'pre_determine_locale', null ); return $first ? $first : get_locale(); }
function is_locale_switched() { return array() !== ( $GLOBALS['switched'] ?? array() ); }
function switch_to_locale( $locale ) {
	if ( determine_locale() === $locale || ! in_array( $locale, array_merge( array( 'en_US' ), $GLOBALS['translated'] ), true ) ) {
		return false;
	}

	$GLOBALS['switched'][] = $locale;

	return true;
}
function switch_to_user_locale( $id ) { return switch_to_locale( get_user_locale( $id ) ); }
function restore_previous_locale() { return array_pop( $GLOBALS['switched'] ); }
function wp_register_style( $h, ...$more ) { return true; }
function wp_enqueue_style( $h, ...$more ) { $GLOBALS['styles'][] = $h; }
function wp_style_is( $h, $list = 'enqueued' ) { return in_array( $h, $GLOBALS['styles'], true ); }
function wp_register_script( $h, ...$more ) { return true; }
function wp_enqueue_script( $h, ...$more ) { $GLOBALS['scripts'][] = $h; }
function wp_script_is( $h, $list = 'enqueued' ) { return in_array( $h, $GLOBALS['scripts'], true ); }
function wp_localize_script( ...$more ) { return true; }
function wp_kses( $s, $allowed = array() ) { return $s; }
if ( ! class_exists( 'WP_Post' ) ) { class WP_Post { public $ID = 0; public $post_status = 'publish'; } }
/** The Administrator guide's page, `$GLOBALS['wpcpm_guide_page']` as in stubs/guide-jobs.php, or none. */
function get_page_by_path( $path, $output = 'OBJECT', $type = 'page' ) { return $GLOBALS['wpcpm_guide_page'] ?? null; }
if ( ! function_exists( 'get_permalink' ) ) { function get_permalink( $post = 0 ) { return 'https://example.test/administrator-guide/'; } }
function selected( $a, $b = true, $echo = true ) { $out = (string) $a === (string) $b ? " selected='selected'" : ''; if ( $echo ) { echo $out; } return $out; }
/** What the mail layer hands WordPress, with the id and the test mark the log's capture takes; `mail_ok` false is a refusal. */
function wp_mail( $to, $subject, $body, $headers = array(), $attachments = array() ) {
	$GLOBALS['mail'][] = array( 'to' => $to, 'subject' => $subject, 'body' => $body, 'headers' => $headers, 'context' => WPCPM_Mail::take_context(), 'test' => WPCPM_Mail::take_test() );

	return $GLOBALS['mail_ok'];
}

require_once __DIR__ . '/add-query-arg.php';
require_once __DIR__ . '/specialchars.php';
require_once __DIR__ . '/cleaners.php';
require_once __DIR__ . '/institution-card-url.php';
require_once __DIR__ . '/sponsor-card-url.php';
require_once __DIR__ . '/sqlite-wpdb.php';
require_once __DIR__ . '/options-lock-wpdb.php';

/** The site's database: the log's table in SQLite, and the options, which a lock is a row of, in `$GLOBALS['opts']`. */
class Emails_World_Wpdb extends WPCPM_Test_Wpdb {
	public $options = 'wp_options';
	/** @var WPCPM_Test_Options_Wpdb What answers a statement about the options. */
	public $rows;
	public function __construct() {
		parent::__construct();
		$this->rows = new WPCPM_Test_Options_Wpdb();
	}
	private static function asks_options( $sql ) { return false !== strpos( (string) $sql, 'wp_options' ); }
	public function prepare( $query, ...$args ) { return self::asks_options( $query ) ? $this->rows->prepare( $query, ...$args ) : parent::prepare( $query, ...$args ); }
	public function query( $sql ) { return self::asks_options( $sql ) ? $this->rows->query( $sql ) : parent::query( $sql ); }
	public function get_var( $sql ) { return self::asks_options( $sql ) ? $this->rows->get_var( $sql ) : parent::get_var( $sql ); }
}

$GLOBALS['wpdb'] = new Emails_World_Wpdb();
$GLOBALS['wpdb']->create_mail_log();

foreach ( array(
	'class-wpcpm-admin-redirects',
	'class-wpcpm-dates',
	'class-wpcpm-icons',
	'class-wpcpm-ui',
	'class-wpcpm-roles',
	'class-wpcpm-settings',
	'class-wpcpm-form-errors',
	'class-wpcpm-settings-rows',
	'class-wpcpm-settings-screen',
	'class-wpcpm-guide-jobs',
	'modules/class-wpcpm-mentor-checker-cards',
	'modules/class-wpcpm-settings-cards',
	'modules/class-wpcpm-settings-view',
	'class-wpcpm-request',
	'class-wpcpm-lock',
	'class-wpcpm-return',
	'class-wpcpm-list-state',
	'class-wpcpm-flash',
	'class-wpcpm-typed-text',
	'class-wpcpm-screen-tabs',
	'class-wpcpm-dashboards',
	'class-wpcpm-dashboard-card',
	'class-wpcpm-mail',
	'mail/class-wpcpm-mail-catalog',
	'mail/class-wpcpm-mail-templates',
	'mail/class-wpcpm-mail-capture',
	'mail/class-wpcpm-mail-log',
	'tools/class-wpcpm-tool',
	'tools/class-wpcpm-emails',
	// What the examples of the emails are worked out with, as the emails are.
	'class-wpcpm-cohort',
	'modules/class-wpcpm-mentor-availability',
	'modules/class-wpcpm-mentor-calls',
	'modules/class-wpcpm-semester-report-screen',
	'class-wpcpm-pdf-check',
	'modules/class-wpcpm-institution-application',
	'modules/class-wpcpm-institution-invite',
	'modules/class-wpcpm-institution-details',
	'modules/class-wpcpm-sponsor-interests',
	'modules/class-wpcpm-sponsor-roster',
	'modules/class-wpcpm-mentor-application',
	'modules/class-wpcpm-emails-view',
	'modules/class-wpcpm-email-page-view',
	'modules/class-wpcpm-email-log-view',
) as $file ) {
	if ( is_readable( WPCPM_PLUGIN_DIR . 'includes/' . $file . '.php' ) ) {
		require_once WPCPM_PLUGIN_DIR . 'includes/' . $file . '.php';
	}
}

// Two live tracks: the Enrollments area names and ships a welcome for each.
final class WPCPM_Tracks {
	public static function live() {
		return array(
			'In Track A'    => array( 'key' => 'track-a', 'label' => 'Track A as compiled' ),
			'Pădure Înaltă' => array( 'key' => 'track-b', 'label' => 'Pădure Înaltă' ),
		);
	}
}
final class WPCPM_Program {
	const STATUS_PENDING = 'Pending graduation';
	public static function track( $status ) { return ''; }
	public static function labels() {
		return array(
			'In Track A'    => 'Track A',
			'Pădure Înaltă' => 'Pădure Înaltă',
		);
	}
}

/** The tools' registry, which a site can take a tool out of (`wpcpm_tools`). */
final class WPCPM_Tools {
	public static function get( $id ) { return 'emails' === $id && ! $GLOBALS['tool_out'] ? new WPCPM_Emails() : null; }
}

/** The dashboards, each published at an address of its own; the Administrator Dashboard's is gone while a check says so. */
class WPCPM_Administrators_Dashboard {
	const VIEW_ARG    = 'wpcpm_view';
	const VIEW_EMAILS = 'emails';
	const ARG_MENTOR     = 'wpcpm_mentor';
	const ARG_SPONSOR    = 'wpcpm_sponsor';
	const ARG_ENROLLMENT = 'wpcpm_enrollment';
	const STYLE       = 'wpcpm-administrators-dashboard';
	public static function page_url() { return $GLOBALS['dashboard']; }
	public static function view_url( $view = 'overview' ) { return '' === self::page_url() || 'overview' === $view ? self::page_url() : self::page_url() . '?wpcpm_view=' . $view; }
	public static function is_view( $view ) { return 'emails' === $view ? WPCPM_Emails_View::shown() : in_array( $view, array( 'settings', 'students', 'mentors', 'sponsors' ), true ); }
	public static function show_arg( $view ) { return 'emails' === $view ? WPCPM_Emails_View::ARG_SHOW : ''; }
	// Where the Sponsors screen's links lead, the dashboard having its page.
	public static function sponsor_application_url( $id ) { return self::page_url() . '?wpcpm_sapp_id=' . (int) $id . '#wpcpm-sponsor-application-' . (int) $id; }
	public static function asked_card_url( $card ) { return self::page_url() . '?wpcpm_card=' . $card . '#wpcpm-' . $card; }
	public static function card_url( $card, $item = '' ) { require_once __DIR__ . '/card-url.php'; return wpcpm_test_card_url( self::page_url(), $card, $item ); }
}
class WPCPM_Students_Dashboard {
	public static function page_url() { return 'https://example.test/student-report-card/'; }
}
class WPCPM_Mentors_Dashboard {
	public static function page_url() { return 'https://example.test/mentor-report-card/'; }
}
class WPCPM_Institutions_Dashboard {
	public static function page_url() { return 'https://example.test/institution-dashboard/'; }
	public static function view_url( $view = 'overview', $record = '', array $args = array() ) { return wpcpm_test_institution_view_url( self::page_url(), $view, $record, $args ); }
	public static function view_of( $card ) { return wpcpm_test_institution_view_of( $card ); }
	public static function card_url( $card, $record = '', $item = '', array $args = array() ) { return wpcpm_test_institution_card_url( self::page_url(), $card, $record, $item, $args ); }
	public static function requested_record() { return wpcpm_test_institution_requested_record(); }
	public static function way_back( $card ) { return wpcpm_test_institution_way_back( self::page_url(), $card ); }
}
class WPCPM_Sponsors_Dashboard {
	const VIEW_ARG         = 'wpcpm_view';
	const VIEW_OFFERS      = 'offers';
	const VIEW_SPONSORSHIP = 'sponsorship';
	public static function page_url() { return 'https://example.test/sponsor-dashboard/'; }
	public static function card_url( $card, $record = '', $item = '' ) { return wpcpm_test_sponsor_card_url( self::page_url(), $card, $record, $item ); }
}
/** No school's key is posted by these pages, so none is one. */
final class WPCPM_Mentors_Sync {
	public static function is_record_id( $v ) { return false; }
}

$GLOBALS['ran'] = array( 0, 0 );

/** One check: its words, what came, what was wanted. A failure names the suite's line, which the report quotes. */
function ck( $label, $got, $want ) {
	++$GLOBALS['ran'][0];

	if ( $got === $want ) {
		printf( "ok   %s\n", $label );
		return;
	}

	++$GLOBALS['ran'][1];
	$at = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 1 )[0];
	printf( "FAIL %s (%s:%d)\n     got:  %s\n     want: %s\n", $label, basename( $at['file'] ), $at['line'], var_export( $got, true ), var_export( $want, true ) );
}

/** The run's last line, and the status it ends with. */
function finish() {
	printf( "\n%s (%d checks)\n", $GLOBALS['ran'][1] ? $GLOBALS['ran'][1] . ' FAILURE(S)' : 'ALL PASS', $GLOBALS['ran'][0] );
	exit( $GLOBALS['ran'][1] ? 1 : 0 );
}

/** Sign an Administrator in, a new one for each press and page: a flash is read once a request, and a run is one request. */
function new_administrator() {
	$id                      = $GLOBALS['users'] ? max( array_keys( $GLOBALS['users'] ) ) + 1 : 1;
	$GLOBALS['users'][ $id ] = new WP_User( $id, 'Ida Example', 'ida' . $id . '@example.org', array( 'administrator' ) );
	$GLOBALS['uid']          = $id;

	return $GLOBALS['users'][ $id ];
}

/** The Emails view as the signed-in person opens it at an address: a query's arguments, or a whole address. */
function page( $query = array() ) {
	if ( is_string( $query ) ) {
		parse_str( (string) parse_url( $query, PHP_URL_QUERY ), $query );
	}

	$_GET     = $query + array( 'wpcpm_view' => 'emails' );
	$_REQUEST = $_GET;
	$_POST    = array();
	$level    = ob_get_level();

	ob_start();

	try {
		WPCPM_UI::enter( 'administrator' );
		WPCPM_Emails_View::render(
			array(
				'page_name' => '<h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1>',
				'messages'  => static function () { echo '<!-- the page\'s own messages -->'; },
			)
		);
	} finally {
		WPCPM_UI::leave();
		$out = '';

		while ( ob_get_level() > $level ) {
			$out = (string) ob_get_clean() . $out;
		}
	}

	return $out;
}

/**
 * An edit as it is stored, past what a save refuses: the way an update leaves one that no longer fits, or that was saved
 * against an older shipped text.
 */
function edit_as( $id, $subject, $body, $shipped = null, $by = 1, $at = 1790000000 ) {
	$all                     = get_option( WPCPM_Mail_Templates::OPTION, array() );
	$all['templates'][ $id ] = array( 'subject' => $subject, 'body' => $body, 'by' => $by, 'at' => $at, 'shipped' => null === $shipped ? WPCPM_Mail_Templates::shipped_fingerprint( $id ) : $shipped );

	update_option( WPCPM_Mail_Templates::OPTION, $all );
}

/** The words some markup says, as a person reads them. */
function words_of( $html ) {
	return trim( preg_replace( array( '/\s+/', '/ (?=[.,](?: |$))/' ), array( ' ', '' ), html_entity_decode( preg_replace( '/<[^>]*>/', ' ', (string) $html ), ENT_QUOTES | ENT_HTML5 ) ) );
}

/** Whether some markup holds a text. */
function has( $html, $text ) { return false !== strpos( (string) $html, (string) $text ); }

/** Each link of some markup: its address, decoded, by its words. */
function links_of( $html ) {
	preg_match_all( '#<a\b[^>]*\shref="([^"]*)"[^>]*>(.*?)</a>#s', (string) $html, $found );

	return array_combine( array_map( 'words_of', $found[2] ), array_map( static function ( $href ) { return html_entity_decode( $href, ENT_QUOTES | ENT_HTML5 ); }, $found[1] ) );
}

/** The forms of a page: for each, its markup, by the action it posts or, for one sent by GET, by `get`. */
function forms_of( $html ) {
	preg_match_all( '#<form\b.*?</form>#s', (string) $html, $found );

	$out = array();

	foreach ( $found[0] as $form ) {
		$out[ preg_match( '#name="action" value="([^"]*)"#', $form, $m ) ? $m[1] : 'get' ] = $form;
	}

	return $out;
}

/** What a browser sends for a form as drawn, its boxes included: a submit's own name and value only when it is given. */
function fields_of( $form ) {
	$out = array();

	preg_match_all( '#<input\b([^>]*)>#s', (string) $form, $inputs );

	foreach ( $inputs[1] as $attrs ) {
		$name  = preg_match( '#\sname="([^"]*)"#', $attrs, $m ) ? html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5 ) : '';
		$value = preg_match( '#\svalue="([^"]*)"#', $attrs, $m ) ? html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5 ) : '';

		if ( '' !== $name ) {
			$out[] = rawurlencode( $name ) . '=' . rawurlencode( $value );
		}
	}

	preg_match_all( '#<textarea\b([^>]*)>\n?(.*?)</textarea>#s', (string) $form, $areas, PREG_SET_ORDER );

	foreach ( $areas as $area ) {
		preg_match( '#\sname="([^"]*)"#', $area[1], $m );
		// A browser sends a text area's line breaks as a carriage return and a line feed.
		$out[] = rawurlencode( $m[1] ) . '=' . rawurlencode( str_replace( "\n", "\r\n", html_entity_decode( $area[2], ENT_QUOTES | ENT_HTML5 ) ) );
	}

	parse_str( implode( '&', $out ), $fields );

	return $fields;
}

/**
 * Press a button of the tool's with these fields, as the signed-in Administrator: where it went, or what it died with.
 * The page it leads to is a new request, so a new Administrator who holds what the press left stands in for the presser.
 */
function press( $handler, array $fields ) {
	$_GET  = array();
	$_POST = $fields;
	$went  = 'returned';

	try {
		( new WPCPM_Emails() )->$handler();
	} catch ( RedirectSignal $e ) {
		$went = $e->getMessage();
	} catch ( DieSignal $e ) {
		$went = 'died: ' . $e->getMessage();
	}

	$_POST = array();
	$left  = $GLOBALS['umeta'][ $GLOBALS['uid'] ][ WPCPM_Flash::META ] ?? array();
	unset( $GLOBALS['umeta'][ $GLOBALS['uid'] ][ WPCPM_Flash::META ] );
	$next = new_administrator();

	$GLOBALS['umeta'][ $next->ID ][ WPCPM_Flash::META ] = $left;

	return $went;
}
