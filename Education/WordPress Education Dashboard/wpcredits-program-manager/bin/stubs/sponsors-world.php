<?php
/**
 * The invented companies the suites of the Administrator Dashboard's All sponsors list share, on the plugin's own store of
 * sponsors, members, provisioning, policy, agreements and mail queue: the page as one request draws it, and a press.
 * `here()` puts them back.
 *
 * @package WPCreditsProgramManager
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__, 2 ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

require_once __DIR__ . '/accounts-screen.php';
function wp_kses( $s, $a = array() ) { return (string) $s; }
require_once __DIR__ . '/caps.php';
require_once __DIR__ . '/plain-address.php';

/* ---- WordPress, beyond the shared stand-ins ------------------------------ */

function wp_date( $format, $timestamp = null, $timezone = null ) { return gmdate( $format, null === $timestamp ? time() : (int) $timestamp ); }
function date_i18n( $format, $timestamp = false, $gmt = false ) { return gmdate( $format, false === $timestamp ? time() : (int) $timestamp ); }
function sanitize_email( $email ) { return trim( (string) $email ); }
function sanitize_user( $login, $strict = false ) { return preg_replace( '/[^a-z0-9 _.\-@]/i', '', (string) $login ); }
function sanitize_html_class( $name, $fallback = '' ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $name ); }
function esc_textarea( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function username_exists( $login ) {
	foreach ( $GLOBALS['users'] as $user ) { if ( (string) $login === (string) $user->user_login ) { return (int) $user->ID; } }
	return false;
}
/** Another word each time: a draft's page is known by one. */
function wp_generate_password( $length = 12, $special = true, $extra = false ) {
	$GLOBALS['made'] = ( $GLOBALS['made'] ?? 0 ) + 1;
	return str_pad( 'w' . $GLOBALS['made'], (int) $length, 'x' );
}
/** The account WordPress makes: the next ID, the role and the address asked for; or its refusal, when a check asks for one. */
function wp_insert_user( $userdata ) {
	if ( ! empty( $GLOBALS['insert_fails'] ) ) { return new WP_Error( 'existing_user_login', 'Sorry, that username already exists!' ); }
	$GLOBALS['inserted'][] = $userdata['user_email'];
	$id                    = 900 + count( $GLOBALS['inserted'] );
	account( $id, $userdata['display_name'], $userdata['user_email'], array( $userdata['role'] ) );
	return $id;
}
function wp_login_url() { return 'https://example.test/wp-login.php'; }
function home_url( $path = '' ) { return 'https://example.test' . $path; }
function wp_specialchars_decode( $text, $quotes = ENT_NOQUOTES ) { return htmlspecialchars_decode( (string) $text, $quotes ); }
function wp_json_encode( $data, $options = 0, $depth = 512 ) { return json_encode( $data, $options, $depth ); }
function delete_transient( $transient ) { return true; }
function _x( $text, $context, $domain = '' ) { return $text; }
function wp_parse_str( $input, &$result ) { parse_str( (string) $input, $result ); }
function wp_referer_field( $display = true ) { return ''; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( (string) $url, $component ); }
/** On the site: false; in admin-post.php, where a press lands, true. */
function is_admin() { return ! empty( $GLOBALS['in_admin'] ); }
function wp_style_is( $handle, $list = 'enqueued' ) { return true; }
function wp_localize_script( $handle, ...$rest ) { return true; }
function wp_script_is( $handle, $list = 'enqueued' ) { return isset( $GLOBALS['scripts'][ $list ][ $handle ] ); }
function wp_register_script( $handle, ...$rest ) { $GLOBALS['scripts']['registered'][ $handle ] = $rest[0] ?? ''; }
function wp_enqueue_script( $handle, ...$rest ) { $GLOBALS['scripts']['enqueued'][ $handle ] = true; }

/* ---- the plugin's other pieces, stood in for by their contracts ---------- */

class WPCPM_Settings {
	public static function is_connected() { return true; }
	public static function get() { return array(); }
	public static function get_value( $key, $fallback = null ) { return $fallback; }
}
/** The page the list is a view of. */
/**
 * The two cards under the list: what they hold, and where they stand. What each draws is held by
 * bin/test-administrators-dashboard.php, with the real class.
 */
class WPCPM_Administrators_Cards {
	public static function interests() { $GLOBALS['card_reads'][] = 'interests'; return $GLOBALS['card_interests'] ?? array(); }
	public static function tiers_ending() { $GLOBALS['card_reads'][] = 'tiers_ending'; return $GLOBALS['card_tiers_ending'] ?? array(); }
	public static function render_interests( array $rows ) { self::card( 'interests', $rows ); }
	public static function render_tiers_ending( array $rows ) { self::card( 'tiers-ending', $rows ); }
	private static function card( $id, array $rows ) {
		if ( array() !== $rows ) { echo '<section class="wpcpm-administrator__card" id="wpcpm-' . $id . '">' . count( $rows ) . '</section>'; }
	}
}

class WPCPM_Administrators_Dashboard {
	const VIEW_ARG    = 'wpcpm_view';
	const ARG_SPONSOR = 'wpcpm_sponsor';
	public static function page_url() { return 'https://example.test/administrator-dashboard/'; }
	public static function view_url( $view ) { return wpcpm_test_view_address( self::page_url() . '?wpcpm_view=' . $view, $view ); }
	public static function is_view( $view ) { return 'sponsors' === $view; }
	public static function card_url( $card, $item = '' ) { return self::page_url() . '#wpcpm-' . $card; }
}
/** The addresses other screens keep, as far as the list reads them. */
class WPCPM_Admin_Redirects { const ARG_SPONSOR_PAPER = 'wpcpm_sreport'; }
/** One company's page: that it was asked for, and with what. */
class WPCPM_Sponsor_Record_View {
	public static function url( string $key, string $anchor = '' ): string { return WPCPM_Administrators_Dashboard::view_url( 'sponsors' ) . '&wpcpm_sponsor=' . $key . ( '' === $anchor ? '' : '#' . $anchor ); }
	public static function render( string $key, array $frame = array() ): void { echo '<!--company ' . esc_html( $key ) . '-->'; }
	public static function render_add( array $frame ): void { echo '<!--add-->'; }
}
/** Whether the move of the sponsors to the site is complete. */
class WPCPM_Sponsors_Migration { public static function report() { return array( 'complete' => ! empty( $GLOBALS['moved'] ) ); } }
/** Who can be a company's or a school's Administrator. */
class WPCPM_Institution_Assignment { public static function choices() { return array( 7 => 'Ana Admin', 11 => 'Piotr Admin' ); } }
class WPCPM_Sponsors_Dashboard {
	const VIEW_ARG = 'wpcpm_view';
	public static function page_url() { return 'https://example.test/sponsor-dashboard/'; }
}
class WPCPM_Mentors_Dashboard {
	public static function page_url() { return 'https://example.test/mentor-dashboard/'; }
	public static function get_mentee_count( $user_id ) { return 0; }
}
/** The accounts the ceiling locked for the rest of the day, and when that day ends. */
class WPCPM_Sponsor_Roster {
	const ARG_VIEW = 'wpcpm_sponsor_view';
	public static function locked_today() { return array_values( array_intersect_key( $GLOBALS['users'], array_flip( $GLOBALS['locked'] ) ) ); }
}
class WPCPM_Ceiling {
	public static function init() {}
	public static function resets_at( $window ) { return 1790121600; }
}
class WPCPM_Institution_Members {
	public static function institution_of( $user = null ) { return (string) ( $GLOBALS['umeta'][ is_object( $user ) ? (int) $user->ID : (int) $user ]['school'] ?? '' ); }
}
class WPCPM_Institution_Audit {
	const GROUND_MANAGER = 'manager';
	const GROUND_MEMBER  = 'member';
	const GROUND_SYSTEM  = 'system';
	const EVIDENCE_INDEX = 'index';
	public static function record_sponsor( array $entry ) { $GLOBALS['audit'][] = $entry; return count( $GLOBALS['audit'] ); }
}
/** Sponsor tiers, on or off, and the listing it opens. */
class WPCPM_Sponsor_Tiers { public static function live() { return ! empty( $GLOBALS['tiers'] ); } }
class WPCPM_Sponsors_Listing { public static function plain() { return '<ul><li>Birch Example & Sons &#091;audio]</li></ul>'; } }

require_once __DIR__ . '/posts.php';

foreach ( array(
	'includes/class-wpcpm-roles.php', 'includes/class-wpcpm-ui.php', 'includes/class-wpcpm-form-errors.php', 'includes/class-wpcpm-request.php', 'includes/class-wpcpm-flash.php', 'includes/class-wpcpm-return.php', 'includes/class-wpcpm-lock.php',
	'includes/class-wpcpm-dates.php', 'includes/class-wpcpm-icons.php', 'includes/class-wpcpm-dashboard-card.php', 'includes/class-wpcpm-mail.php', 'includes/mail/class-wpcpm-mail-capture.php', 'includes/mail/class-wpcpm-mail-catalog.php',
	'includes/mail/class-wpcpm-mail-templates.php', 'includes/class-wpcpm-admin.php', 'includes/class-wpcpm-screen-tabs.php', 'includes/class-wpcpm-list-state.php', 'includes/class-wpcpm-invites.php', 'includes/class-wpcpm-bulk.php',
	'includes/class-wpcpm-bulk-screen.php', 'includes/modules/class-wpcpm-module.php', 'includes/modules/class-wpcpm-sync-module.php', 'includes/modules/trait-wpcpm-accounts-screen.php', 'includes/modules/class-wpcpm-students-sync.php',
	'includes/modules/class-wpcpm-sponsors-index.php', 'includes/modules/class-wpcpm-sponsor-members.php', 'includes/modules/class-wpcpm-sponsor-policy.php', 'includes/class-wpcpm-typed-text.php', 'includes/modules/class-wpcpm-sponsors.php',
	'includes/modules/class-wpcpm-sponsor-agreement.php', 'includes/modules/class-wpcpm-mentor-provision.php', 'includes/modules/class-wpcpm-sponsors-view.php', 'includes/modules/class-wpcpm-sponsors-bulk.php',
	'includes/modules/class-wpcpm-sponsors-bulk-view.php',
) as $file ) {
	if ( is_file( WPCPM_PLUGIN_DIR . $file ) ) { require_once WPCPM_PLUGIN_DIR . $file; }
}

WPCPM_Mail::init();

function wpcpm_load_accounts_tables() {
	require_once __DIR__ . '/class-wp-list-table.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-accounts-table.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-table.php';
}

/* ---- reading a drawing ---------------------------------------------------- */

$total = 0;
$fails = 0;
function ck( $label, $actual, $expected ) {
	global $total, $fails;
	++$total;
	if ( $actual === $expected ) { echo "  ok   {$label}\n"; return; }
	++$fails;
	echo "  FAIL {$label}\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}
function has( $haystack, $needle ) { return false !== strpos( (string) $haystack, (string) $needle ); }
function plain( $html ) { return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( str_replace( array( '<wbr>', '<' ), array( '', ' <' ), (string) $html ) ), ENT_QUOTES ) ) ); }
/** The fields of the first form of some markup, as a browser would post them untouched. */
function as_drawn( $html ) {
	$out = array();
	if ( preg_match( '#<form[^>]*>(.*?)</form>#s', $html, $form ) ) {
		preg_match_all( '#<input type="hidden" name="([^"]+)" value="([^"]*)"#', $form[1], $hidden, PREG_SET_ORDER );
		foreach ( $hidden as $h ) { $out[ $h[1] ] = html_entity_decode( $h[2], ENT_QUOTES ); }
	}
	return $out;
}
require_once __DIR__ . '/list-helpers.php';

// Each class by its short name. A copy of the plugin without one fails the suite's first check and ends there.
if ( ! class_exists( 'WPCPM_Sponsors_Bulk' ) || ! class_exists( 'WPCPM_Sponsors_Bulk_View' ) || ! defined( 'WPCPM_Sponsors_View::ARG_AGREEMENT' ) ) {
	ck( 'the list and its press for several are built', false, true );
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}
class_alias( 'WPCPM_Sponsors_View', 'View' );
class_alias( 'WPCPM_Sponsors_Bulk_View', 'Bulk' );

/* ---- the world ------------------------------------------------------------ */

const HERE = 'https://example.test/administrator-dashboard/?wpcpm_view=sponsors';
const ALL  = array( 'wpcpm_sponsors_show' => 'all' );

/** A company's key, from a short name: the site's own shape, or the older one, its capitals kept. */
function key_of( $name, $shape = 'spo' ) { return $shape . str_pad( ucfirst( $name ), 14, '0' ); }
/** The short name of a company's key. */
function short( $key ) { return strtolower( rtrim( substr( (string) $key, 3, 14 ), '0' ) ); }
/** An account: its address, its roles, and what is written on it. */
function account( $id, $name, $email, array $roles = array( 'wpcpm_sponsor' ), array $meta = array() ) {
	$GLOBALS['users'][ $id ]             = new WP_User( $id, $name, $roles, 'login' . $id );
	$GLOBALS['users'][ $id ]->user_email = $email;
	$GLOBALS['umeta'][ $id ]             = $meta;
}
/** What an account that acts for a company holds, with the day it was invited. */
function acts_for( $name, $invited = '' ) {
	return array( 'wpcpm_sponsor_record_id' => key_of( $name ), 'wpcpm_sponsor_active' => 1 ) + ( '' === $invited ? array() : array( 'wpcpm_sponsor_invited' => strtotime( $invited . ' 10:00:00 UTC' ) ) );
}
/** A company of the store. */
function company( $name, $title, $status, array $more = array() ) {
	WPCPM_Sponsors_Index::insert( $more + array( 'record_id' => key_of( $name ), 'name' => $title, 'status' => $status, 'contact_person' => '', 'contact_email' => '' ) );
}
/** A document of a company's agreement, in one of its states. */
function paper( $name, $state, $kind = 'own', $day = '2026-09-10' ) {
	$id = wp_insert_post( array( 'post_type' => WPCPM_Sponsor_Agreement::POST_TYPE, 'post_status' => WPCPM_Sponsor_Agreement::POST_STATUS, 'post_title' => 'Example' ) );
	update_post_meta( $id, WPCPM_Sponsor_Agreement::META_SPONSOR, key_of( $name ) );
	update_post_meta( $id, WPCPM_Sponsor_Agreement::META_STATE, $state );
	update_post_meta( $id, WPCPM_Sponsor_Agreement::META_KIND, $kind );
	update_post_meta( $id, WPCPM_Sponsor_Agreement::META_DECIDED_AT, $day );
}
/**
 * Alder and Cedar share one contact address and have no account. Birch has everything and one account, invited. Dogwood has
 * no address. The contact address of Elm is an Administrator's, of Fir a student's, of Gorse a school's, of Hazel the
 * account of Birch, of Iris a mentor's who can act for a company and was invited before. Olive has two accounts, one never
 * invited. Nettle is a test company with an account never invited. One account with the role acts for nobody.
 */
function here() {
	$GLOBALS['users']    = array();
	$GLOBALS['umeta']    = array();
	$GLOBALS['posts']    = array();
	$GLOBALS['pmeta']    = array();
	$GLOBALS['opts']     = array();
	$GLOBALS['inserted'] = array();
	$GLOBALS['audit']    = array();
	$GLOBALS['locked']   = array();
	$GLOBALS['scripts']  = array();
	$GLOBALS['mails']    = array();
	$GLOBALS['caps']     = null;
	$GLOBALS['moved']    = true;
	$GLOBALS['tiers']    = false;
	$GLOBALS['uid']      = 7;
	unset( $GLOBALS['caps'], $GLOBALS['insert_fails'] );
	$GLOBALS['manage'] = array( 7, 11 );
	account( 7, 'Ana Admin', 'ana@example.org', array( 'administrator' ) );
	account( 11, 'Piotr Admin', 'piotr@example.org', array( 'administrator' ) );
	account( 201, 'Example Bea', 'bea@example.org', array( 'wpcpm_sponsor' ), acts_for( 'birch', '2026-09-03' ) );
	account( 203, 'Example Flo', 'flo@example.org', array( 'wpcpm_student' ), array( WPCPM_Students_Sync::META_RECORD_ID => 'recSTUDENT0000001' ) );
	account( 204, 'Example Gus', 'gus@example.org', array( 'wpcpm_institution' ), array( 'school' => 'recSCHOOL00000001' ) );
	account( 205, 'Example Ida', 'ida@example.org', array( 'wpcpm_mentor' ), array( 'wpcpm_mentor_invited' => strtotime( '2026-08-20 10:00:00 UTC' ) ) );
	account( 206, 'Example Nan', 'nan@example.org', array( 'wpcpm_sponsor' ), acts_for( 'nettle' ) );
	account( 207, 'Example Ole', 'ole@example.org', array( 'wpcpm_sponsor' ), acts_for( 'olive' ) );
	account( 208, 'Example Oda', 'oda@example.org', array( 'wpcpm_sponsor' ), acts_for( 'olive', '2026-09-10' ) );
	account( 209, 'Example Zed', 'zed@example.org' );
	company( 'alder', 'Alder Example Hosting', 'Approved', array( 'contact_person' => 'Example Ada', 'contact_email' => 'ada@example.org', 'manager' => '7', 'website' => 'https://alder.example.org', 'product_type' => 'Hosting' ) );
	company( 'birch', 'Birch Example Plugins', 'Approved', array( 'contact_person' => 'Example Bea', 'contact_email' => 'bea@example.org', 'manager' => '11', 'website' => 'https://birch.example.org', 'product_type' => 'Plugin' ) );
	company( 'cedar', 'Cedar Example Themes', 'Approved', array( 'contact_person' => 'Example Ada', 'contact_email' => 'Ada@example.org' ) );
	company( 'dogwood', 'Dogwood Example', 'Approved' );
	company( 'elm', 'Elm Example', 'Approved', array( 'contact_email' => 'ana@example.org' ) );
	company( 'fir', 'Fir Example', 'Approved', array( 'contact_email' => 'flo@example.org' ) );
	company( 'gorse', 'Gorse Example', 'Approved', array( 'contact_email' => 'gus@example.org' ) );
	company( 'hazel', 'Hazel Example', 'Approved', array( 'contact_email' => 'bea@example.org' ) );
	company( 'iris', 'Iris Example', 'Approved', array( 'contact_person' => 'Example Ida', 'contact_email' => 'ida@example.org' ) );
	company( 'juniper', 'Juniper Example', 'Paused', array( 'contact_email' => 'jo@example.org', 'manager' => '11' ) );
	company( 'kelp', 'Kelp Example', 'In review', array( 'contact_email' => 'kim@example.org' ) );
	company( 'larch', 'Larch Example', 'Not Moving Forward' );
	company( 'maple', 'Maple Example', '' );
	company( 'nettle', 'TEST Nettle Example', 'Approved', array( 'contact_email' => 'nan@example.org', 'test' => true ) );
	company( 'olive', 'Olive Example', 'Approved', array( 'contact_email' => 'ole@example.org' ) );
	update_option( WPCPM_Sponsors_Index::logo_option( key_of( 'birch' ) ), array( 'colour' => 55 ) );
	paper( 'birch', WPCPM_Sponsor_Agreement::STATE_ACCEPTED );
	paper( 'iris', WPCPM_Sponsor_Agreement::STATE_ACCEPTED, 'legacy' );
	paper( 'olive', WPCPM_Sponsor_Agreement::STATE_SUBMITTED );
	paper( 'juniper', WPCPM_Sponsor_Agreement::STATE_REVOKED );
	paper( 'alder', WPCPM_Sponsor_Agreement::STATE_RETURNED );
}
/** What one request kept of the store and of the messages it took, forgotten: the next one reads them anew. */
function another_request() {
	View::forget();
	WPCPM_Sponsors_Index::forget();
	WPCPM_Dashboard_Card::forget();
	$taken = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) { $taken->setAccessible( true ); }
	$taken->setValue( null, array() );
}
/** The view for one reader, as a request of its own. */
function page( array $get = array(), $uid = 7 ) {
	$GLOBALS['uid'] = (int) $uid;
	$_GET           = $get;
	another_request();
	WPCPM_UI::enter( 'administrator' );
	ob_start();
	View::render( array( 'page_name' => '<h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1>', 'messages' => static function () { echo '<!--messages-->'; } ) + ( $GLOBALS['frame_rows'] ?? array() ) );
	$html = (string) ob_get_clean();
	WPCPM_UI::leave();
	$_GET = array();
	return $html;
}
/** The companies a list draws, by their short names, in order. */
function drawn( array $get ) { return array_map( 'short', array_keys( cans_in( page( $get ) ) ) ); }
/** One press of a handler, as list-helpers reads an answer: "redirect:" and an address, or "die:" and the words. */
function press( $method, array $fields, $uid = 7 ) {
	return posted(
		static function () use ( $method ) {
			$_REQUEST = $_POST;
			another_request();
			try {
				call_user_func( array( 'Bulk', $method ) );
			} catch ( RedirectSignal $e ) {
				throw new Exception( 'redirect:' . $e->getMessage() );
			} catch ( DieSignal $e ) {
				throw new Exception( 'die:' . $e->getMessage() );
			}
		},
		$fields,
		$uid
	);
}
/** One of the bar's two presses, as its form is drawn; `$over` over its fields. */
function bulk_press( $method, $html, $words, array $over, $uid = 7 ) {
	list( $fields ) = form_with( $html, $words );
	return press( $method, $over + (array) $fields, $uid );
}
/** A press of the bar for some companies, by their short names. */
function check( $action, array $names, array $list = ALL, $uid = 7 ) {
	return bulk_press( 'handle_check', page( $list, $uid ), 'several companies at once', array( Bulk::name( 'do' ) => $action, Bulk::name( 'selected' ) => array_map( 'key_of', $names ) ), $uid );
}
/** The page a press of the bar opens. */
function opened( $action, array $names, array $list = ALL ) { return page( way( check( $action, $names, $list ) ) ); }
/** A press of the page to check. */
function carry_out( $html, $words, array $over = array(), $uid = 7 ) { return bulk_press( 'handle_do', $html, $words, $over, $uid ); }
/** Whom an account acts for, by the company's short name; '' for nobody. */
function acting( $id ) { return short( WPCPM_Sponsor_Members::sponsor_of( $GLOBALS['users'][ $id ] ) ); }
