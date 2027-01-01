<?php
/**
 * The Monday email of applications that wait too long (1.123.169).
 *
 * What is pinned here and why:
 *
 * - **What waits** is what Overview's waiting rows count: the open states of each kind, read by the same readers, a
 *   test institution's left out and a test sponsor's counted, as they are there. Late is longer than the number of
 *   days under **Settings**, **Who is emailed**, and not the day it is reached.
 * - **Who is told** is who gets that kind's first email: the Administrator an institution's application was given to
 *   alone, else the people its setting names, else every account that manages the program. One email to a person,
 *   whatever number of kinds they get, and no word of a kind they do not get.
 * - **When:** Monday 07:00 on the site's own clock, over a change to summer time too; once a week however often the
 *   job runs; on the next run of the week when Monday's never came; and never in the week the plugin is updated.
 * - **The template:** its label and audience, subject, body, line ending and placeholders, and its words editable.
 *
 * No mail leaves this suite: `WPCPM_Mail::send()` and `send_to()` are recorders.
 *
 * Run from the plugin root:  php bin/test-applications-weekly.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $user_login = '', $roles = array();
	public function __construct( $id = 0, $name = '', $email = '' ) {
		$this->ID           = (int) $id;
		$this->display_name = $name;
		$this->user_email   = $email;
		$this->user_login   = strtolower( str_replace( ' ', '.', $name ) );
	}
	public function exists() { return $this->ID > 0; }
}
class WP_Post {
	public $ID = 0, $post_title = '', $post_type = '', $at = 0, $state = '', $fields = array();
}
class WP_Error {
	private $code, $message;
	public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}

$GLOBALS['zone']     = 'Europe/Warsaw';
$GLOBALS['opts']     = array( 'date_format' => 'j F Y', 'time_format' => 'H:i' );
$GLOBALS['cron']     = array();
$GLOBALS['mails']    = array();
$GLOBALS['held']     = false;
$GLOBALS['stuck']    = false;
$GLOBALS['building'] = '';
$GLOBALS['actions']  = array();

// A line's words are asked for while an email is built, and say whose language they were built in.
function __( $s, $d = null ) { return '' !== $GLOBALS['building'] && 0 === strpos( $s, '%1$s, ' ) ? '«' . $GLOBALS['building'] . '»' . $s : $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function number_format_i18n( $n ) { return number_format( (float) $n ); }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function add_query_arg( ...$args ) {
	$pairs = is_array( $args[0] ) ? $args[0] : array( $args[0] => $args[1] );
	$url   = (string) ( is_array( $args[0] ) ? $args[1] : $args[2] );
	foreach ( $pairs as $k => $v ) {
		$url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . $k . '=' . $v;
	}
	return $url;
}
function get_bloginfo( $k = 'name' ) { return 'Education Directory'; }
function is_email( $s ) { return false !== filter_var( (string) $s, FILTER_VALIDATE_EMAIL ) ? $s : false; }
// The options as core reads them through the object cache: an option this process found absent is answered absent
// from `notoptions` until that list is dropped, whatever another process has written to the table since.
$GLOBALS['cache'] = array();
function wp_cache_get( $k, $g = '' ) { return $GLOBALS['cache'][ $g ][ $k ] ?? false; }
function wp_cache_set( $k, $v, $g = '' ) { $GLOBALS['cache'][ $g ][ $k ] = $v; return true; }
function wp_cache_delete( $k, $g = '' ) { unset( $GLOBALS['cache'][ $g ][ $k ] ); return true; }
function get_option( $k, $d = false ) {
	$not = wp_cache_get( 'notoptions', 'options' );
	if ( is_array( $not ) && isset( $not[ $k ] ) ) { return $d; }
	if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return $GLOBALS['opts'][ $k ]; }
	$not       = is_array( $not ) ? $not : array();
	$not[ $k ] = true;
	wp_cache_set( 'notoptions', $not, 'options' );
	return $d;
}
function update_option( $k, $v, $autoload = null ) {
	if ( $GLOBALS['stuck'] ) { return false; }
	$GLOBALS['opts'][ $k ] = $v;
	$not                   = wp_cache_get( 'notoptions', 'options' );
	if ( is_array( $not ) ) { unset( $not[ $k ] ); wp_cache_set( 'notoptions', $not, 'options' ); }
	return true;
}
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function get_locale() { return 'en_US'; }
function wp_timezone_string() { return $GLOBALS['zone']; }
function wp_timezone() { return new DateTimeZone( $GLOBALS['zone'] ); }
function wp_date( $format, $timestamp = null, $zone = null ) { return ( new DateTimeImmutable( '@' . ( null === $timestamp ? time() : (int) $timestamp ) ) )->setTimezone( $zone ?? wp_timezone() )->format( $format ); }
function date_i18n( $format, $timestamp = null ) { return gmdate( $format, null === $timestamp ? time() : (int) $timestamp ); }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['actions'][] = array( $hook, $callback, $priority ); }
function add_filter() {}
function apply_filters( $hook, $value ) { return $value; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_parse_args( $a, $d = array() ) { return array_merge( $d, (array) $a ); }
function remove_accents( $text, $locale = '' ) { return (string) $text; }
function wp_mail() { throw new Exception( 'No mail leaves a suite.' ); }
function wp_next_scheduled( $hook, $args = array() ) { return $GLOBALS['cron'][ $hook ]['at'] ?? false; }
function wp_schedule_event( $at, $every, $hook, $args = array() ) { $GLOBALS['cron'][ $hook ] = array( 'at' => (int) $at, 'every' => $every ); return true; }
function wp_schedule_single_event( $at, $hook, $args = array() ) { $GLOBALS['cron'][ $hook ] = array( 'at' => (int) $at, 'every' => '' ); return true; }
function wp_clear_scheduled_hook( $hook, $args = array() ) { $had = isset( $GLOBALS['cron'][ $hook ] ) ? 1 : 0; unset( $GLOBALS['cron'][ $hook ] ); return $had; }
function get_post( $id ) { return $GLOBALS['posts'][ (int) $id ] ?? null; }
function get_post_time( $format = 'U', $gmt = false, $post = null ) { return $post instanceof WP_Post ? $post->at : false; }

$GLOBALS['users'] = array();
foreach ( array( 7 => 'Ana Example', 11 => 'Piotr Example', 12 => 'Mei Example', 30 => 'Former Example' ) as $wpcpm_id => $wpcpm_name ) {
	$GLOBALS['users'][ $wpcpm_id ] = new WP_User( $wpcpm_id, $wpcpm_name, strtolower( str_replace( ' ', '.', $wpcpm_name ) ) . '@example.test' );
}
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( ( 'id' === $field && (int) $value === $user->ID ) || ( 'email' === $field && 0 === strcasecmp( $user->user_email, (string) $value ) ) ) { return $user; }
	}
	return false;
}
function get_userdata( $id ) { return get_user_by( 'id', $id ); }

require_once __DIR__ . '/stubs/specialchars.php';
require_once __DIR__ . '/stubs/cleaners.php';

class WPCPM_Settings {
	public static function get_value( $key, $fallback = null ) { return $GLOBALS['settings'][ $key ] ?? $fallback; }
}
/** The three records of applications, each read by the reader Overview's count uses. */
function wpcpm_test_ids( $type, array $states ) {
	$found = array_filter( $GLOBALS['posts'], static function ( $p ) use ( $type, $states ) { return $type === $p->post_type && in_array( $p->state, $states, true ); } );
	uasort( $found, static function ( $a, $b ) { return array( $a->at, $a->ID ) <=> array( $b->at, $b->ID ); } );
	return array_values( array_map( static function ( $p ) { return $p->ID; }, $found ) );
}
class WPCPM_Institution_Application {
	public static function application_ids( $states ) { return wpcpm_test_ids( 'institution', $states ); }
	public static function queue_url( $id ) { return $GLOBALS['no_page'] ? '' : 'https://example.test/administrator-dashboard/?wpcpm_application=' . $id; }
}
class WPCPM_Mentor_Application {
	public static function open_states() { return array( 'new', 'held', 'info', 'second' ); }
	public static function applications( array $states, $limit = 0 ) { return array_map( 'get_post', wpcpm_test_ids( 'mentor', $states ) ); }
	public static function name_of( WP_Post $post ) { return trim( (string) ( $post->fields['name'] ?? '' ) ); }
	public static function reference_of( WP_Post $post ) { return 'MAPP-2026-' . $post->ID; }
}
class WPCPM_Sponsor_Application {
	public static function open_states() { return array( 'new', 'held', 'info' ); }
	public static function application_ids( $states ) { return wpcpm_test_ids( 'sponsor', $states ); }
	public static function facts( WP_Post $post ) { return array( 'id' => $post->ID, 'company' => $post->post_title, 'at' => $post->at ); }
	public static function queue_url( $id ) { return 'https://example.test/administrator-dashboard/?wpcpm_sponsor_application=' . $id; }
}
class WPCPM_Test_Institutions {
	public static function real_application_ids( array $ids ) { return array_values( array_filter( $ids, static function ( $id ) { return 0 !== strpos( get_post( $id )->post_title, 'TEST ' ); } ) ); }
}
class WPCPM_Institution_Assignment {
	public static function for_application( $id ) { return (int) ( $GLOBALS['given'][ $id ] ?? 0 ); }
	public static function contact_for( $id ) { return in_array( (int) $id, $GLOBALS['manage'], true ) ? array( 'user_id' => (int) $id ) : null; }
}
class WPCPM_Institutions {
	public static function open_states() { return array( 'new', 'held', 'info' ); }
	/** As the module's own: the people the setting names, an account where the address is one's, else every manager. */
	public static function recipients( $setting_key = 'agreement_notify' ) {
		$setting = trim( (string) WPCPM_Settings::get_value( $setting_key, '' ) );
		if ( '' === $setting ) { return array_map( 'get_userdata', $GLOBALS['manage'] ); }
		return array_map( static function ( $a ) { $u = get_user_by( 'email', $a ); return $u ? $u : $a; }, array_values( array_unique( array_filter( array_map( 'trim', explode( ',', $setting ) ) ) ) ) );
	}
}
class WPCPM_Admin_Redirects {
	public static function mentors( $tab = '', array $args = array() ) { return 'https://example.test/administrator-dashboard/?wpcpm_view=mentor-applications&open=' . $args['mapp_ref']; }
}
class WPCPM_Lock {
	public static function take( $name, $ttl ) { if ( $GLOBALS['held'] ) { return ''; } if ( isset( $GLOBALS['on_take'] ) ) { ( $GLOBALS['on_take'] )(); } return 'token'; }
	public static function release( $name, $token ) { $GLOBALS['released'][] = array( $name, $token ); return true; }
}
/** The mail layer, recorded: each email is built for its one recipient, in their language, and nothing is sent. */
class WPCPM_Mail {
	public static function site_name() { return 'Education Directory'; }
	private static function note( $to, $context, $build, $arg ) {
		$GLOBALS['building'] = $to;
		$mail                = $build( $arg );
		$GLOBALS['building'] = '';
		$GLOBALS['mails'][]  = array( 'to' => $to, 'context' => $context, 'subject' => $mail['subject'], 'body' => $mail['body'], 'week' => get_option( 'wpcpm_applications_week', '' ) );
		return true;
	}
	public static function send( $recipient, $context, $build ) {
		$user = $recipient instanceof WP_User ? $recipient : get_user_by( 'id', (int) $recipient );
		return $user ? self::note( $user->user_email, $context, $build, $user ) : false;
	}
	public static function send_to( $address, $context, $build, $locale = '' ) { return is_email( $address ) ? self::note( $address, $context, $build, $address ) : false; }
}
class WPCPM_Administrators_Dashboard {
	public static function page_url() { return 'https://example.test/administrator-dashboard/'; }
	public static function view_url( $view = 'overview' ) { return self::page_url() . '?wpcpm_view=' . $view; }
}

require_once __DIR__ . '/../includes/class-wpcpm-dates.php';
require_once __DIR__ . '/../includes/class-wpcpm-typed-text.php';
require_once __DIR__ . '/../includes/mail/class-wpcpm-mail-catalog.php';
require_once __DIR__ . '/../includes/mail/class-wpcpm-mail-templates.php';
if ( is_file( __DIR__ . '/../includes/modules/class-wpcpm-applications-weekly.php' ) ) {
	require_once __DIR__ . '/../includes/modules/class-wpcpm-applications-weekly.php';
}

$total = 0;
$fails = 0;
function ck( $label, $actual, $expected ) {
	global $total, $fails;
	++$total;
	if ( $actual === $expected ) { echo "  ok   {$label}\n"; return; }
	++$fails;
	echo "  FAIL {$label}\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}
function has( $haystack, $needle ) { return false !== strpos( (string) $haystack, $needle ); }

if ( ! class_exists( 'WPCPM_Applications_Weekly' ) ) {
	ck( 'the Monday email of applications is built', false, true );
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}

/* ---- the world ---------------------------------------------------------- */

/** A time on the site's own clock. */
function at( $when, $zone = 'Europe/Warsaw' ) { return ( new DateTimeImmutable( $when, new DateTimeZone( $zone ) ) )->getTimestamp(); }

/** Monday 4 January 2027, 07:00 in Warsaw. */
define( 'MONDAY', at( '2027-01-04 07:00' ) );

function application( $id, $type, $state, $name, $when ) {
	$post             = new WP_Post();
	$post->ID         = $id;
	$post->post_type  = $type;
	$post->state      = $state;
	$post->post_title = $name;
	$post->fields     = array( 'name' => $name );
	$post->at         = at( $when );

	$GLOBALS['posts'][ $id ] = $post;
}

/** An empty site, this week's email still to go. */
function world() {
	$GLOBALS['zone']     = 'Europe/Warsaw';
	$GLOBALS['posts']    = array();
	$GLOBALS['given']    = array();
	$GLOBALS['manage']   = array( 7, 11 );
	$GLOBALS['settings'] = array( 'application_remind_days' => 7 );
	$GLOBALS['mails']    = array();
	$GLOBALS['cron']     = array();
	$GLOBALS['cache']    = array();
	$GLOBALS['released'] = array();
	$GLOBALS['held']     = false;
	$GLOBALS['stuck']    = false;
	$GLOBALS['no_page']  = false;
	unset( $GLOBALS['on_take'] );
	$GLOBALS['opts']['wpcpm_applications_week'] = '2026-12-28';
}
function told() { return array_map( static function ( $m ) { return $m['to']; }, $GLOBALS['mails'] ); }
function mail_to( $address ) {
	foreach ( $GLOBALS['mails'] as $m ) {
		if ( $address === $m['to'] ) { return $m; }
	}
	return array( 'subject' => '', 'body' => '', 'context' => '', 'week' => '' );
}
const ANA   = 'ana.example@example.test';
const PIOTR = 'piotr.example@example.test';
const MEI   = 'mei.example@example.test';

/* ---- the email -------------------------------------------------------------- */

echo "=== One email, every kind, oldest first ===\n";
world();
application( 41, 'institution', 'new', 'Lakeside Example College', '2026-12-12 10:00' );
application( 42, 'mentor', 'second', 'Casey Example', '2026-12-22 10:00' );
application( 43, 'sponsor', 'info', 'Example Hosting', '2026-12-15 23:30' );
application( 44, 'institution', 'new', 'Recent Example School', '2027-01-02 10:00' );
ck( 'the run hands off one email to each who manages the program', array( WPCPM_Applications_Weekly::run( MONDAY ), told() ), array( 2, array( ANA, PIOTR ) ) );
$ana = mail_to( ANA );
ck( 'its subject says how many, and how long', $ana['subject'], '[Education Directory] 3 applications have waited longer than 7 days' );
ck(
	'its body names each application that waited longer, the oldest first, with its kind, the day it came in on the site\'s clock and its link, in the reader\'s language',
	$ana['body'],
	"3 applications have waited longer than 7 days:\r\n"
	. '«' . ANA . "»Lakeside Example College, institution, since 12 December 2026: https://example.test/administrator-dashboard/?wpcpm_application=41\r\n"
	. '«' . ANA . "»Example Hosting, sponsor, since 15 December 2026: https://example.test/administrator-dashboard/?wpcpm_sponsor_application=43\r\n"
	. '«' . ANA . '»Casey Example, mentor, since 22 December 2026: https://example.test/administrator-dashboard/?wpcpm_view=mentor-applications&open=MAPP-2026-42'
);
ck( 'it is the email the catalog names', $ana['context'], 'applications-waiting-weekly' );
ck( 'and the week was noted before it went', $ana['week'], '2027-01-04' );
ck( 'the lock is let go', $GLOBALS['released'], array( array( WPCPM_Applications_Weekly::LOCK, 'token' ) ) );

echo "\n=== What waits is what Overview counts ===\n";
world();
foreach ( array( 'new', 'held', 'info', 'approved', 'rejected', 'spam' ) as $i => $state ) {
	application( 50 + $i, 'institution', $state, 'Institution ' . $state, '2026-12-01 10:00' );
	application( 60 + $i, 'sponsor', $state, 'Sponsor ' . $state, '2026-12-01 10:00' );
}
foreach ( array( 'new', 'held', 'info', 'second', 'selected', 'declined', 'lapsed', 'spam' ) as $i => $state ) {
	application( 70 + $i, 'mentor', $state, 'Mentor ' . $state, '2026-12-01 10:00' );
}
application( 90, 'institution', 'new', 'TEST Example School', '2026-12-01 10:00' );
application( 91, 'sponsor', 'new', 'TEST Example Sponsor', '2026-12-01 10:00' );
WPCPM_Applications_Weekly::run( MONDAY );
preg_match_all( '/»(.+?), (?:institution|mentor|sponsor), since/', mail_to( ANA )['body'], $named );
ck( 'every open state of each kind and no decided one; a test institution is left out and a test sponsor is not, as on Overview; within one moment institutions, then mentors, then sponsors', $named[1], array( 'Institution new', 'Institution held', 'Institution info', 'Mentor new', 'Mentor held', 'Mentor info', 'Mentor second', 'Sponsor new', 'Sponsor held', 'Sponsor info', 'TEST Example Sponsor' ) );
ck( 'and the count is the lines', has( mail_to( ANA )['subject'], '11 applications have waited' ), true );

echo "\n=== Longer than the number of days ===\n";
world();
application( 41, 'mentor', 'new', 'Casey Example', '2026-12-28 07:00' );
ck( 'seven days to the second is not longer than 7 days: nothing goes', array( WPCPM_Applications_Weekly::run( MONDAY ), told() ), array( 0, array() ) );
ck( 'and the week is over all the same, so Tuesday sends nothing about it', array( get_option( 'wpcpm_applications_week' ), WPCPM_Applications_Weekly::run( MONDAY + DAY_IN_SECONDS ) ), array( '2027-01-04', 0 ) );
world();
application( 41, 'mentor', 'new', 'Casey Example', '2026-12-28 06:59' );
$GLOBALS['manage'] = array( 7 );
WPCPM_Applications_Weekly::run( MONDAY );
ck( 'a minute more is, and one application reads as one', array( mail_to( ANA )['subject'], strtok( mail_to( ANA )['body'], "\r" ) ), array( '[Education Directory] 1 application has waited longer than 7 days', '1 application has waited longer than 7 days:' ) );
world();
$GLOBALS['settings']['application_remind_days'] = 1;
application( 41, 'mentor', 'new', 'Casey Example', '2027-01-02 07:00' );
WPCPM_Applications_Weekly::run( MONDAY );
ck( 'at the setting\'s lowest, one day reads as one', mail_to( ANA )['subject'], '[Education Directory] 1 application has waited longer than 1 day' );
world();
$GLOBALS['settings']['application_remind_days'] = 60;
application( 41, 'mentor', 'new', 'Casey Example', '2026-11-06 07:00' );
application( 42, 'mentor', 'new', 'Robin Example', '2026-11-04 07:00' );
WPCPM_Applications_Weekly::run( MONDAY );
ck( 'and at its highest it is 60 days', array( mail_to( ANA )['subject'], has( mail_to( ANA )['body'], 'Casey' ) ), array( '[Education Directory] 1 application has waited longer than 60 days', false ) );
world();
ck( 'with no application at all nothing goes', array( WPCPM_Applications_Weekly::run( MONDAY ), told() ), array( 0, array() ) );

/* ---- who ---------------------------------------------------------------------- */

echo "\n=== Each kind to the people who get its first email ===\n";
function three_kinds() {
	world();
	application( 41, 'institution', 'new', 'Lakeside Example College', '2026-12-12 10:00' );
	application( 42, 'mentor', 'new', 'Casey Example', '2026-12-13 10:00' );
	application( 43, 'sponsor', 'new', 'Example Hosting', '2026-12-14 10:00' );
}
/** The names an email holds. */
function names_to( $address ) { preg_match_all( '/»(.+?), (?:institution|mentor|sponsor), since/', mail_to( $address )['body'], $m ); return $m[1]; }

three_kinds();
$GLOBALS['settings'] += array(
	'agreement_notify' => 'office@example.org, ' . ANA,
	'mentor_notify'    => ANA,
	'sponsor_notify'   => 'sponsors@example.org',
);
ck( 'one email to each person, whatever number of kinds they get', array( WPCPM_Applications_Weekly::run( MONDAY ), told() ), array( 3, array( 'office@example.org', ANA, 'sponsors@example.org' ) ) );
ck( 'who gets two kinds reads both in the one email, and counts two', array( names_to( ANA ), has( mail_to( ANA )['subject'], '2 applications have waited' ) ), array( array( 'Lakeside Example College', 'Casey Example' ), true ) );
ck( 'who gets one kind reads that one alone', array( names_to( 'office@example.org' ), names_to( 'sponsors@example.org' ) ), array( array( 'Lakeside Example College' ), array( 'Example Hosting' ) ) );
ck( 'and no word of another: not its name, not its kind, not in the count', array( has( mail_to( 'sponsors@example.org' )['body'], 'mentor' ), has( mail_to( 'sponsors@example.org' )['body'], 'institution' ), has( mail_to( 'sponsors@example.org' )['body'], 'Casey' ), mail_to( 'sponsors@example.org' )['subject'] ), array( false, false, false, '[Education Directory] 1 application has waited longer than 7 days' ) );

three_kinds();
$GLOBALS['settings'] += array( 'agreement_notify' => 'Office@example.org', 'mentor_notify' => 'office@example.org', 'sponsor_notify' => strtoupper( ANA ) . ', ' . ANA );
WPCPM_Applications_Weekly::run( MONDAY );
ck( 'an address is one person however it is typed, with an account and without', told(), array( 'Office@example.org', ANA ) );

three_kinds();
$GLOBALS['settings'] += array( 'sponsor_notify' => 'sponsors@example.org' );
$GLOBALS['given']     = array( 41 => 11 );
WPCPM_Applications_Weekly::run( MONDAY );
ck( 'an institution\'s application given to an Administrator is in that Administrator\'s email alone, as its first email was', array( names_to( ANA ), names_to( PIOTR ) ), array( array( 'Casey Example' ), array( 'Lakeside Example College', 'Casey Example' ) ) );
three_kinds();
$GLOBALS['settings'] += array( 'agreement_notify' => 'office@example.org', 'sponsor_notify' => 'sponsors@example.org' );
$GLOBALS['given']     = array( 41 => 30 );
WPCPM_Applications_Weekly::run( MONDAY );
ck( 'given to somebody who no longer manages the program, it goes to the people the setting names', array( names_to( 'office@example.org' ), names_to( 'former.example@example.test' ) ), array( array( 'Lakeside Example College' ), array() ) );

/* ---- when --------------------------------------------------------------------- */

echo "\n=== When ===\n";
$hook = WPCPM_Applications_Weekly::CRON;
world();
WPCPM_Applications_Weekly::init();
ck( 'the run hangs on its hook, and every load sees that the next one is on the clock', array_map( static function ( $a ) { return array( $a[0], $a[1][1] ); }, $GLOBALS['actions'] ), array( array( $hook, 'run_weekly' ), array( 'init', 'sync_schedule' ) ) );

ck( 'the week of Monday 06:59 is still the one before, and from 07:00 it is this one, to the next Monday at 06:59', array( WPCPM_Applications_Weekly::week_of( MONDAY - 60 ), WPCPM_Applications_Weekly::week_of( MONDAY ), WPCPM_Applications_Weekly::week_of( at( '2027-01-10 23:59' ) ), WPCPM_Applications_Weekly::week_of( at( '2027-01-11 06:59' ) ) ), array( '2026-12-28', '2027-01-04', '2027-01-04', '2027-01-04' ) );
ck( 'the next Monday is 07:00 on the site\'s clock', array( wp_date( 'Y-m-d H:i', WPCPM_Applications_Weekly::next_monday( MONDAY - 60 ) ), wp_date( 'Y-m-d H:i', WPCPM_Applications_Weekly::next_monday( MONDAY ) ) ), array( '2027-01-04 07:00', '2027-01-11 07:00' ) );
ck( 'over a change to summer time and back too', array( wp_date( 'Y-m-d H:i', WPCPM_Applications_Weekly::next_monday( at( '2027-03-22 08:00' ) ) ), wp_date( 'Y-m-d H:i', WPCPM_Applications_Weekly::next_monday( at( '2027-10-25 08:00' ) ) ) ), array( '2027-03-29 07:00', '2027-11-01 07:00' ) );
$GLOBALS['zone'] = 'Pacific/Auckland';
ck( 'and in the site\'s own zone, where Monday morning is Sunday evening in London', array( wp_date( 'Y-m-d H:i', WPCPM_Applications_Weekly::next_monday( at( '2027-01-10 12:00', 'UTC' ) ) ), gmdate( 'Y-m-d H:i', WPCPM_Applications_Weekly::next_monday( at( '2027-01-10 12:00', 'UTC' ) ) ) ), array( '2027-01-11 07:00', '2027-01-10 18:00' ) );

world();
unset( $GLOBALS['opts']['wpcpm_applications_week'] );
WPCPM_Applications_Weekly::sync_schedule();
ck( 'the week of the update is not written about: it is noted as done, and the first run is the next Monday', array( get_option( 'wpcpm_applications_week' ), $GLOBALS['cron'][ $hook ] ), array( WPCPM_Applications_Weekly::week_of( time() ), array( 'at' => WPCPM_Applications_Weekly::next_monday( time() ), 'every' => '' ) ) );
$GLOBALS['cron'][ $hook ]['at'] = 42;
WPCPM_Applications_Weekly::sync_schedule();
ck( 'a run on the clock is left there', $GLOBALS['cron'][ $hook ]['at'], 42 );
$GLOBALS['cron'] = array();
WPCPM_Applications_Weekly::sync_schedule();
ck( 'with this week done and nothing on the clock, the next Monday is put on it', $GLOBALS['cron'][ $hook ]['at'], WPCPM_Applications_Weekly::next_monday( time() ) );
$GLOBALS['cron'] = array();
$GLOBALS['opts']['wpcpm_applications_week'] = '2026-11-02';
WPCPM_Applications_Weekly::sync_schedule();
ck( 'with this week still to do and nothing on the clock, the run is due at once', abs( $GLOBALS['cron'][ $hook ]['at'] - time() ) < 5, true );

three_kinds();
WPCPM_Applications_Weekly::run( MONDAY );
ck( 'a second run that Monday sends nothing, nor one on any day to the next Monday', array( WPCPM_Applications_Weekly::run( MONDAY + 60 ), WPCPM_Applications_Weekly::run( MONDAY + DAY_IN_SECONDS ), WPCPM_Applications_Weekly::run( MONDAY + 7 * DAY_IN_SECONDS - 1 ), count( $GLOBALS['mails'] ) ), array( 0, 0, 0, 2 ) );
ck( 'and the next Monday sends again, while they wait', WPCPM_Applications_Weekly::run( MONDAY + 7 * DAY_IN_SECONDS ), 2 );
three_kinds();
ck( 'a run that comes before Monday 07:00 sends nothing', WPCPM_Applications_Weekly::run( MONDAY - 60 ), 0 );
ck( 'a Monday whose run never came is made up on the next run of the week, once', array( WPCPM_Applications_Weekly::run( MONDAY + 2 * DAY_IN_SECONDS ), WPCPM_Applications_Weekly::run( MONDAY + 3 * DAY_IN_SECONDS ) ), array( 2, 0 ) );
three_kinds();
$GLOBALS['held'] = true;
ck( 'while another run holds the lock nothing goes', WPCPM_Applications_Weekly::run( MONDAY ), 0 );
three_kinds();
get_option( 'wpcpm_applications_week' );
unset( $GLOBALS['opts']['wpcpm_applications_week'] );
$GLOBALS['cache'] = array();
get_option( 'wpcpm_applications_week' );
$GLOBALS['on_take'] = static function () { $GLOBALS['opts']['wpcpm_applications_week'] = '2027-01-04'; };
ck( 'a run that noted the week while this one waited for the lock is seen, whatever this request had cached', WPCPM_Applications_Weekly::run( MONDAY ), 0 );
three_kinds();
$GLOBALS['stuck'] = true;
ck( 'a week that cannot be noted sends nothing, so nobody is written to twice', array( WPCPM_Applications_Weekly::run( MONDAY ), $GLOBALS['mails'] ), array( 0, array() ) );

three_kinds();
$GLOBALS['opts']['wpcpm_applications_week'] = '2026-11-02';
WPCPM_Applications_Weekly::run_weekly();
ck( 'the job puts the next Monday on the clock when it ends', array( count( $GLOBALS['mails'] ), $GLOBALS['cron'][ $hook ]['at'] ), array( 2, WPCPM_Applications_Weekly::next_monday( time() ) ) );
WPCPM_Applications_Weekly::deactivate();
ck( 'switching the plugin off takes it off the clock and forgets the week, so switching it on writes to nobody in mid-week', array( $GLOBALS['cron'], get_option( 'wpcpm_applications_week', 'gone' ) ), array( array(), 'gone' ) );

$main = (string) file_get_contents( __DIR__ . '/../wpcredits-program-manager.php' );
ck( 'the plugin loads it, starts it with the rest and takes it off the clock with the rest', array( has( $main, "'includes/modules/class-wpcpm-applications-weekly.php';" ), preg_match( '/function wpcpm_bootstrap\(\) \{(?:(?!\n\}).)*?\n\tWPCPM_Applications_Weekly::init\(\);/s', $main ), preg_match( '/function wpcpm_deactivate\(\) \{(?:(?!\n\}).)*?\n\tWPCPM_Applications_Weekly::deactivate\(\);/s', $main ) ), array( true, 1, 1 ) );

/* ---- the words ------------------------------------------------------------------- */

echo "\n=== What an applicant's words cannot do ===\n";
world();
application( 41, 'mentor', 'new', "Casey\r\n<b>Example</b>\t{days} {applications}", '2026-12-12 10:00' );
application( 42, 'institution', 'new', '', '2026-12-13 10:00' );
application( 43, 'sponsor', 'new', 'Smith &amp; Example', '2026-12-14 10:00' );
$GLOBALS['no_page'] = true;
WPCPM_Applications_Weekly::run( MONDAY );
$lines = explode( "\r\n", mail_to( ANA )['body'] );
ck( 'a name with line breaks, a tab, HTML and placeholders stays on its own line, nothing filled in', $lines[1] ?? '', '«' . ANA . '»Casey <b>Example</b> {days} {applications}, mentor, since 12 December 2026: https://example.test/administrator-dashboard/?wpcpm_view=mentor-applications&open=MAPP-2026-41' );
ck( 'an application with no name says so, and a page with no address leaves the link out', $lines[2] ?? '', '«' . ANA . '»(no name), institution, since 13 December 2026' );
ck( 'and a name is read as a person typed it', has( $lines[3] ?? '', 'Smith & Example, sponsor' ), true );

echo "\n=== The template ===\n";
$catalog = WPCPM_Mail_Catalog::emails()['applications-waiting-weekly'] ?? array();
$entry   = WPCPM_Mail_Templates::get( 'applications-waiting-weekly' );
ck( 'the catalog names it, for the Administrator, in an area of its own that is every kind\'s', array( $catalog['label'] ?? null, $catalog['audience'] ?? null, WPCPM_Mail_Catalog::modules()[ $catalog['module'] ?? '' ] ?? null ), array( 'Applications that wait too long, to Administrators', 'administrator', 'All applications' ) );
ck( 'its subject, body and line ending', array( $entry['subject'], $entry['body'], $entry['eol'] ), array( '[{site_name}] {waiting} longer than {days}', "{waiting} longer than {days}:\n{applications}", "\r\n" ) );
ck( 'what sends it names the one kind of application that goes to one person alone', has( $entry['trigger'], 'goes to the people who are told about a new one. An institution\'s application that has its own Administrator goes to that person alone. Nothing goes when' ), true );
ck( 'its placeholders: the list needed, in the body alone', array( array_keys( $entry['placeholders'] ), WPCPM_Mail_Templates::required( $entry['placeholders'] ), WPCPM_Mail_Templates::body_only( $entry['placeholders'] ) ), array( array( 'site_name', 'waiting', 'days', 'applications' ), array( 'applications' ), array( 'applications' ) ) );
$example = WPCPM_Mail_Templates::render( 'applications-waiting-weekly', WPCPM_Mail_Templates::example_values( 'applications-waiting-weekly' ) );
ck( 'its example is a whole email about invented applicants', array( $example['subject'], 1 === preg_match( '/^2 applications have waited longer than 7 days:\r\nExample University, institution, since \d+ \w+ \d{4}: https:\S+\r\nCasey Example, mentor, since \d+ \w+ \d{4}: https:\S+$/', $example['body'] ) ), array( '[Education Directory] 2 applications have waited longer than 7 days', true ) );
$GLOBALS['opts'][ WPCPM_Mail_Templates::OPTION ] = array(
	'templates' => array(
		'applications-waiting-weekly' => array( 'subject' => 'Please look: {waiting}', 'body' => "Good morning.\n\n{applications}", 'by' => 7, 'at' => 1795000000, 'shipped' => WPCPM_Mail_Templates::shipped_fingerprint( 'applications-waiting-weekly' ) ),
	),
);
WPCPM_Mail_Templates::flush();
three_kinds();
WPCPM_Applications_Weekly::run( MONDAY );
ck( 'the words saved under Emails are the ones sent', array( mail_to( ANA )['subject'], strtok( mail_to( ANA )['body'], "\r" ), count( names_to( ANA ) ) ), array( 'Please look: 3 applications have waited', 'Good morning.', 3 ) );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
