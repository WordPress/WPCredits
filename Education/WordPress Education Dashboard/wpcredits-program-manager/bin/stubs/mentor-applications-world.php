<?php
/**
 * The world of the Administrator Dashboard's Mentor applications view (1.123.141): the applications, their queue class and
 * the lists' shared classes are the plugin's own; the mail, the activation, the record and the dashboard are stand-ins.
 *
 * Used by bin/test-mentor-applications-view.php, bin/test-mentor-applications-bulk.php and bin/test-mentor-checker-view.php.
 *
 * @package WPCreditsProgramManager
 */

require_once __DIR__ . '/mentor-applications.php';
require_once __DIR__ . '/options-lock-wpdb.php';
require_once __DIR__ . '/plain-address.php';

function is_admin() { return false; }
function wp_get_referer() { return 'https://example.test/administrator-dashboard/'; }
function wp_referer_field( $echo = true ) { return '<input type="hidden" name="_wp_http_referer" value="/administrator-dashboard/" />'; }
function _x( $text, $context, $domain = null ) { return $text; }
function wp_register_style( ...$args ) { return true; }
function wp_enqueue_style( ...$args ) { $GLOBALS['enqueued'][] = 'css ' . $args[0]; return true; }
function wp_register_script( ...$args ) { return true; }
function wp_enqueue_script( ...$args ) { $GLOBALS['enqueued'][] = 'js ' . $args[0]; return true; }
function wp_style_is( ...$args ) { return true; }
function wp_script_is( ...$args ) { return true; }
function get_edit_user_link( $id = null ) { return 'https://example.test/wp-admin/user-edit.php?user_id=' . (int) $id; }

/** The settings the decisions read. */
class WPCPM_Settings {
	const OPT_NAME = 'wpcpm_settings';
	public static function get() { return $GLOBALS['settings']; }
	public static function get_value( $key, $fallback = null ) { return array_key_exists( $key, $GLOBALS['settings'] ) ? $GLOBALS['settings'][ $key ] : $fallback; }
	public static function is_connected() { return ! empty( $GLOBALS['settings']['api_token'] ); }
}
/** The mail layer: what went, and a host that refuses. */
class WPCPM_Mail {
	const INVITE_GAP = 900;
	public static function send_to( $email, $context, $build, $locale = '' ) {
		if ( ! is_email( $email ) || $GLOBALS['mail_fails'] ) { return false; }
		// The email is written in its reader's language, which a check stands in with a date format of its own.
		$format = $GLOBALS['opts']['date_format'] ?? '';
		if ( isset( $GLOBALS['mail_format'] ) ) { $GLOBALS['opts']['date_format'] = $GLOBALS['mail_format']; }
		$GLOBALS['built'][]             = call_user_func( $build, $email );
		$GLOBALS['opts']['date_format'] = $format;
		$GLOBALS['mail'][]              = array( $context, $email );
		if ( isset( $GLOBALS['while_mailing'] ) ) { call_user_func( $GLOBALS['while_mailing'], $email ); }
		return true;
	}
	public static function site_name() { return 'WordPress Credits'; }
	public static function queue() { return array(); }
	public static function last_invited( $user_id ) { return (int) ( $GLOBALS['invited_at'][ (int) $user_id ] ?? 0 ); }
	public static function invite_refused_message( $reader = 'administrator' ) { return 'Refused.'; }
}
class WPCPM_Mail_Log {
	const STATUS_SENT        = 'sent';
	const STATUS_FAILED      = 'failed';
	const STATUS_UNCONFIRMED = 'unconfirmed';
	public static function find( array $filters, $page = 1, $per_page = 25 ) { return array( 'rows' => array(), 'total' => 0 ); }
}
/** The step that makes a mentor, at its contract: what it was asked, and what a check has it answer. */
class WPCPM_Mentor_Activation {
	public static $calls = array();
	public static function enabled() { return (bool) WPCPM_Settings::get_value( 'mentor_activation_enabled', false ); }
	public static function activate( $id, $actor = 0, $note = '' ) {
		self::$calls[] = array( (int) $id, (int) $actor, (string) $note );
		$answer        = $GLOBALS['answers'][ (int) $id ] ?? array( 'outcome' => 'activated', 'airtable' => 'site' );
		if ( 'activated' === $answer['outcome'] ) { WPCPM_Mentor_Application::decide( (int) $id, 'active', WPCPM_Mentor_Application::EVENT_ACTIVATED, (int) $actor, (string) $note ); }
		return $answer;
	}
}
class WPCPM_Mentor_Provision { const USER_ROW_PENDING = 'wpcpm_mentor_row_pending'; }
class WPCPM_Mentor_Checker_Slack {
	const RETRY_HOOK = 'wpcpm_checker_slack_retry';
	public static $flushed = 0;
	public static function flush() { ++self::$flushed; }
	public static function status_sentence( $since = 0 ) { return (string) ( $GLOBALS['slack_said'] ?? '' ); }
}
/** The record, as far as the view and the bar ask. */
class WPCPM_People { public static function on_site(): bool { return ! empty( $GLOBALS['settings']['people_on_site'] ); } }
class WPCPM_People_Views {
	public static function batch( callable $work ) { ++$GLOBALS['batches']; return $work(); }
	/** Each reading of the list is counted, so that a check can tell one for a page from one for a row. */
	public static function list_view() {
		++$GLOBALS['list_reads'];
		return array( 'mentors' => $GLOBALS['mentors'], 'enrollments' => $GLOBALS['enrollments'] );
	}
}
class WPCPM_People_Freeze {
	public static function holds() { return ! empty( $GLOBALS['frozen'] ); }
	public static function card_line() { return 'The record is frozen.'; }
	public static function sentence() { return 'The record is frozen, so nothing was changed.'; }
	public static function kept_for( $seconds ) { return (int) $seconds; }
	public static function holds_fresh() { return ! empty( $GLOBALS['frozen_since'] ?? $GLOBALS['frozen'] ?? false ); }
}
/** The dashboard's addresses. */
class WPCPM_Administrators_Cards { const SHELL = array( 'prefix' => 'wpcpm-', 'section_class' => 'wpcpm-administrator__card', 'details_class' => 'wpcpm-administrator__disclosure', 'id_on' => 'section', 'title_id' => true ); }
class WPCPM_Administrators_Dashboard {
	const VIEW_ARG        = 'wpcpm_view';
	const VIEW_MENTORS    = 'mentors';
	const VIEWS           = array( 'mentors', 'mentor-applications', 'mentor-status-checker' );
	const ARG_MENTOR      = 'wpcpm_mentor';
	const ARG_INSTITUTION = 'wpcpm_institution';
	const ARG_ENROLLMENT  = 'wpcpm_enrollment';
	public static function page_url() { return empty( $GLOBALS['no_page'] ) ? 'https://example.test/administrator-dashboard/' : ''; }
	public static function is_view( $view ) { return in_array( $view, self::VIEWS, true ); }
	public static function view_url( $view ) { return '' === self::page_url() ? '' : wpcpm_test_view_address( self::page_url() . '?wpcpm_view=' . $view, (string) $view ); }
	public static function show_arg( $view ) { return array( 'mentor-applications' => 'wpcpm_mentor_applications_show', 'mentor-status-checker' => 'wpcpm_checker_show' )[ $view ] ?? ''; }
	public static function card_url( $card ) { return self::page_url() . '#wpcpm-' . $card; }
}

foreach ( array(
	'class-wpcpm-lock.php',
	'class-wpcpm-roles.php',
	'class-wpcpm-request.php',
	'class-wpcpm-flash.php',
	'class-wpcpm-ceiling.php',
	'class-wpcpm-form-guard.php',
	'class-wpcpm-typed-text.php',
	'class-wpcpm-form-errors.php',
	'class-wpcpm-dashboards.php',
	'mail/class-wpcpm-mail-catalog.php',
	'mail/class-wpcpm-mail-templates.php',
	'modules/class-wpcpm-mentor-application.php',
	'modules/class-wpcpm-people-move.php',
	'modules/class-wpcpm-mentor-application-form.php',
	'modules/class-wpcpm-mentor-airtable-row.php',
	'modules/class-wpcpm-sponsors-index.php',
	'class-wpcpm-airtable.php',
	'modules/class-wpcpm-mentors-sync.php',
	'modules/class-wpcpm-test-institutions.php',
	'modules/class-wpcpm-institutions-index.php',
	'class-wpcpm-admin-redirects.php',
	'class-wpcpm-dates.php',
	'class-wpcpm-icons.php',
	'class-wpcpm-ui.php',
	'class-wpcpm-dashboard-card.php',
	'class-wpcpm-list-state.php',
	'class-wpcpm-return.php',
	'class-wpcpm-bulk.php',
	'class-wpcpm-bulk-screen.php',
	'modules/class-wpcpm-mentor-application-queue.php',
	'modules/class-wpcpm-mentor-reminders.php',
	'modules/class-wpcpm-enrollment-states.php',
	'modules/class-wpcpm-graduates.php',
) as $file ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/' . $file;
}
require_once __DIR__ . '/guide-jobs.php';
require_once __DIR__ . '/list-helpers.php';

if ( ! function_exists( 'cache_users' ) ) {
	function cache_users( $ids ) {}
}
class_alias( 'WPCPM_Mentor_Application', 'App' );
class_alias( 'WPCPM_Mentor_Application_Queue', 'Queue' );

const HERE = 'https://example.test/administrator-dashboard/?wpcpm_view=mentor-applications';

$fails = 0;
$total = 0;

/** One check. */
function ck( $what, $got, $want ) {
	global $fails, $total;
	++$total;
	if ( $got === $want ) { echo "  ok   $what\n"; return; }
	++$fails;
	echo "  FAIL $what\n       got  " . json_encode( $got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n       want " . json_encode( $want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
}
function finish() {
	global $fails, $total;
	printf( $fails > 0 ? "\n%d FAILED (%d checks)\n" : "\nALL PASS (%2\$d checks)\n", $fails, $total );
	exit( $fails > 0 ? 1 : 0 );
}
function has( $haystack, $needle ) { return false !== strpos( (string) $haystack, $needle ); }
function plain( $html ) { return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( str_replace( array( '<wbr>', '<' ), array( '', ' <' ), (string) $html ) ), ENT_QUOTES ) ) ); }
/** The fields a form posts, as a browser names and fills them. */
function as_drawn( $html ) {
	$out = array();
	preg_match_all( '#<input type="hidden"[^>]*name="([^"]+)" value="([^"]*)"#', $html, $m, PREG_SET_ORDER );
	foreach ( $m as $one ) { $out[ html_entity_decode( $one[1], ENT_QUOTES ) ] = html_entity_decode( $one[2], ENT_QUOTES ); }
	return $out;
}
/** Fields by name as PHP fills `$_POST` with them. */
function as_post( array $fields ) {
	$query = array();
	foreach ( $fields as $name => $value ) {
		foreach ( (array) $value as $at => $one ) { $query[] = rawurlencode( $name . ( is_array( $value ) ? '[' . $at . ']' : '' ) ) . '=' . rawurlencode( (string) $one ); }
	}
	parse_str( implode( '&', $query ), $post );
	return $post;
}
/** The world as it starts: an Administrator, the course's link, the record on the site, no application. */
function here() {
	foreach ( array( 'posts', 'pmeta', 'umeta', 'users', 'mail', 'invited_at', 'answers', 'mentors', 'enrollments' ) as $empty ) { $GLOBALS[ $empty ] = array(); }
	$GLOBALS['opts']                     = array( 'date_format' => 'F j, Y' );
	$GLOBALS['mail_fails']               = false;
	$GLOBALS['frozen']                   = false;
	$GLOBALS['batches']                  = 0;
	$GLOBALS['list_reads']               = 0;
	$GLOBALS['next_id']                  = 500;
	$GLOBALS['uid']                      = 9;
	$GLOBALS['manage']                   = array( 9, 11 );
	$GLOBALS['settings']                 = array(
		'people_on_site'            => true,
		'mentor_activation_enabled' => true,
		'mentor_course_link'        => 'https://example.test/mentors-course/?invite=EXAMPLE-NOT-A-REAL-CODE',
		'checker_course_title'      => 'WordPress Credits Mentor\'s Course',
		'mentor_lapse_days'         => 90,
		'mail_contact'              => 'programs@example.test',
	);
	WPCPM_Mentor_Activation::$calls      = array();
	WPCPM_Mentor_Checker_Slack::$flushed = 0;
	an_account( 9, 'Example Ida', 'ida@example.test', array( 'administrator' ) );
	an_account( 11, 'Example Olaf', 'olaf@example.test', array( 'administrator' ) );
	if ( class_exists( 'WPCPM_Mentor_Applications_View' ) ) { WPCPM_Mentor_Applications_View::forget(); }
}
/** One application, applied on a day, in a state it came to on another. */
function applied( $name, $state = 'new', $day = '2026-12-20', $on = '2026-12-22', array $more = array() ) {
	$id = App::store(
		array_merge(
			array(
				'name'      => 'Example ' . $name,
				'email'     => strtolower( $name ) . '@example.test',
				'profile'   => strtolower( $name ) . '-example',
				'country'   => 'Poland',
				'teacher'   => 'No',
				'languages' => array( 'English', 'Polish' ),
				'expertise' => array( 'Training' ),
				'hours'     => '2.5',
				'gpl'       => true,
				'anything'  => 'I lead a meetup.',
			),
			$more['fields'] ?? array()
		),
		in_array( $state, array( 'new', 'held', 'spam' ), true ) ? $state : 'new',
		$more['signals'] ?? array(),
		array()
	);
	$at = strtotime( $day . ' 10:00:00 UTC' );
	$GLOBALS['posts'][ $id ]->post_date     = gmdate( 'Y-m-d H:i:s', $at );
	$GLOBALS['posts'][ $id ]->post_date_gmt = gmdate( 'Y-m-d H:i:s', $at );
	if ( false !== ( $more['confirmed'] ?? true ) ) { App::confirm( $id ); }
	$events = array( 'info' => App::EVENT_INFO, 'second' => App::EVENT_SECOND, 'selected' => App::EVENT_SELECTED, 'declined' => App::EVENT_DECLINED, 'lapsed' => App::EVENT_LAPSED, 'active' => App::EVENT_ACTIVATED );
	if ( isset( $events[ $state ] ) ) { App::decide( $id, $state, $events[ $state ], 9, $more['note'] ?? '', strtotime( $on . ' 10:00:00 UTC' ) ); }
	return $id;
}
/** What a request draws: what the last one took from the outcomes is not remembered. */
function drawn( callable $draw, array $get = array(), $uid = 9 ) {
	$GLOBALS['uid'] = (int) $uid;
	$_POST          = array();
	$_GET           = $get;
	$_REQUEST       = $get;
	$taken          = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) { $taken->setAccessible( true ); }
	$taken->setValue( null, array() );
	WPCPM_Dashboard_Card::forget();
	WPCPM_Mentor_Applications_View::forget();
	WPCPM_UI::enter( 'administrator' );
	ob_start();
	$draw();
	$html = (string) ob_get_clean();
	WPCPM_UI::leave();
	$_GET = array();
	return $html;
}
/** The view, as its address asks for it. */
function page( array $get = array(), $uid = 9 ) {
	return drawn( static function () { WPCPM_Mentor_Applications_View::render( array( 'page_name' => '<h1>Administrator Dashboard</h1>' ) ); }, $get, $uid );
}
/** A press of the form that holds some words, with what its reader typed or ticked: where it went. */
function press( $html, $words, array $typed = array(), $uid = 9 ) {
	list( $fields ) = form_with( $html, $words );
	if ( null === $fields ) { return 'no such form'; }
	$GLOBALS['uid'] = (int) $uid;
	$_GET           = array();
	$_POST          = as_post( array_merge( $fields, $typed ) );
	$_REQUEST       = $_POST;
	$methods        = Queue::decisions();
	$action         = (string) ( $_POST['action'] ?? '' );
	$bulk           = 'WPCPM_Mentor_Applications_Bulk_View';
	$handler        = isset( $methods[ $action ] ) ? array( 'WPCPM_Mentor_Application_Queue', $methods[ $action ] ) : array( $bulk, substr( $action, -5 ) === 'check' ? 'handle_check' : 'handle_do' );
	$stop           = run( $handler )['stop'];
	$_POST          = array();
	WPCPM_Mentor_Applications_View::forget();
	return $stop;
}
/** The rows of a page's fact table: label => words. */
function facts_in( $html, $caption ) {
	$out = array();
	foreach ( explode( '<table', $html ) as $piece ) {
		$piece = (string) strstr( $piece . '</table>', '</table>', true );
		if ( ! has( $piece, $caption ) ) { continue; }
		preg_match_all( '#<tr[^>]*>(.*?)</tr>#s', $piece, $m );
		foreach ( $m[1] as $row ) {
			preg_match_all( '#<t[hd][^>]*>(.*?)</t[hd]>#s', $row, $cells );
			if ( isset( $cells[1][1] ) ) { $out[ plain( $cells[1][0] ) ] = plain( $cells[1][1] ); }
		}
		break;
	}
	return $out;
}
/** The filter's choices with their counts. */
function choices_in( $html ) {
	$bar = (string) strstr( (string) strstr( $html, '<div class="wpcpm-ui-bar">' ), '</div>', true );
	preg_match_all( '#<a [^>]*>(.*?)</a>#s', $bar, $m );
	return array_map( 'plain', $m[1] );
}
/** The buttons of a Decide area's row, in order, each its words and whether it is red. */
function decisions_in( $html ) {
	$area = (string) strstr( str_replace( 'wpcpm-ui-decide wpcpm-ui-decide--waits', 'wpcpm-ui-decide', $html ), '<div class="wpcpm-ui-decide"' );
	$area = has( $area, '<div class="wpcpm-ui-panel"' ) ? (string) strstr( $area, '<div class="wpcpm-ui-panel"', true ) : (string) strstr( $area . '</article>', '</article>', true );
	preg_match_all( '#<button [^>]*class="([^"]*)"[^>]*>(.*?)</button>#s', $area, $m, PREG_SET_ORDER );
	return array_map( static function ( $one ) { return trim( (string) preg_replace( '#\s*: ?Example.*$| Example .*$#', '', plain( $one[2] ) ) ) . ( has( $one[1], 'danger' ) ? ' (red)' : ( 'wpcpm-btn' === trim( $one[1] ) || has( $one[1], 'primary' ) ? ' (blue)' : '' ) ); }, $m );
}
