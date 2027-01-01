<?php
/**
 * The Mentor Status Checker's page on the Administrator Dashboard, at `?wpcpm_view=mentor-status-checker`.
 *
 * - **Before, during and after a check** the page says when the last one ran and what it found, and starts another.
 * - **Who is ready comes first**, a box each, under one button that names how many it changes and what each of them gets.
 * - **Who is not ready and who could not be read** are two folds with their number in the head, and the number is the rows'.
 * - **Every press** needs the right and its own nonce, comes back to the page and says in a sentence what it did.
 * - **The wp-admin screen** draws the same page only while the dashboard has none, and its old address leads here after.
 *
 * The applications, the check, its runner and the handlers are the plugin's own; WordPress.org, the step that makes a
 * mentor, Slack and the dashboard are stand-ins (bin/stubs/mentor-applications-world.php).
 *
 * Run: php bin/test-mentor-checker-view.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/mentor-applications-world.php';
require_once __DIR__ . '/stubs/settings-link.php';

/** WordPress.org, by username: `array( state, message, when the course was completed )`; anybody else has not completed it. */
class WPCPM_Mentor_Checker_Profile {
	const KEPT_COMPLETED   = 'completed';
	public static $said  = array();
	public static $read  = array();
	public function __construct( $settings = array() ) {}
	public static function normalize_username( $profile ) { return strtolower( basename( rtrim( (string) $profile, '/' ) ) ); }
	public function check( $profile, $use_cache = true ) {
		$name                            = self::normalize_username( $profile );
		self::$read[]                    = array( $name, $use_cache );
		list( $state, $message, $when ) = ( self::$said[ $name ] ?? array() ) + array( 'not_completed', 'No "WordPress Credits Mentor\'s Course" completion in the profile history.', 0 );
		return array( 'username' => 'no_username' === $state ? '' : $name, 'completed' => 'completed' === $state, 'state' => $state, 'message' => $message, 'timestamp' => $when, 'pages' => 1, 'cached' => false );
	}
}

function check_ajax_referer( $action = -1, $field = false, $stop = true ) {
	if ( 'nonce-' . $action === (string) ( $_POST[ $field ] ?? '' ) ) { return 1; }
	if ( $stop ) { throw new WPCPM_Test_Stop( 'refused nonce' ); }
	return false;
}
function wp_send_json_success( $data = null, $code = null ) { throw new WPCPM_Test_Stop( 'json:' . json_encode( array( true, $data ) ) ); }
function wp_send_json_error( $data = null, $code = null ) { throw new WPCPM_Test_Stop( 'json:' . json_encode( null === $code ? array( false, $data ) : array( false, $data, $code ) ) ); }
if ( ! function_exists( 'wp_parse_args' ) ) { function wp_parse_args( $args, $defaults = array() ) { return array_merge( $defaults, (array) $args ); } }
if ( ! function_exists( 'wp_doing_cron' ) ) { function wp_doing_cron() { return false; } }
if ( ! function_exists( 'wp_schedule_single_event' ) ) { function wp_schedule_single_event( $at, $hook ) { $GLOBALS['cron'][ $hook ] = array( 'at' => $at ); return true; } }
if ( ! function_exists( 'wp_get_scheduled_event' ) ) { function wp_get_scheduled_event( $hook ) { return false; } }
function wp_localize_script( $handle, $name, $data ) { $GLOBALS['localized'][ $name ] = $data; return true; }
function is_plugin_active( $plugin ) { return ! empty( $GLOBALS['standalone'] ); }

foreach ( array( 'modules/class-wpcpm-mentor-applications-bulk', 'modules/class-wpcpm-mentor-applications-bulk-view', 'modules/class-wpcpm-mentor-applications-view', 'tools/class-wpcpm-tool', 'tools/class-wpcpm-mentor-checker-runner', 'tools/class-wpcpm-mentor-checker', 'modules/class-wpcpm-mentor-checker-cards', 'modules/class-wpcpm-mentor-checker-view', 'modules/class-wpcpm-mentor-checker-press' ) as $file ) {
	if ( ! file_exists( WPCPM_PLUGIN_DIR . 'includes/' . $file . '.php' ) ) {
		ck( 'the Mentor Status Checker\'s page is built', false, true );
		finish();
	}

	require_once WPCPM_PLUGIN_DIR . 'includes/' . $file . '.php';
}

class_alias( 'WPCPM_Mentor_Checker_View', 'View' );
class_alias( 'WPCPM_Mentor_Checker', 'Tool' );
class_alias( 'WPCPM_Mentor_Checker_Runner', 'Runner' );

const PAGE = 'https://example.test/administrator-dashboard/?wpcpm_view=mentor-status-checker';

$tool = new Tool();

/** The world of `here()` with the checker's settings, and nobody checked. */
function start_over( array $settings = array() ) {
	here();
	foreach ( array( 'frozen', 'frozen_since', 'no_page', 'standalone', 'slack_said' ) as $none ) { unset( $GLOBALS[ $none ] ); }
	unset( $GLOBALS['cron'][ Runner::CRON_HOOK ], $GLOBALS['cron']['wpcpm_checker_daily_again'] );
	$GLOBALS['transients'] = array();
	$GLOBALS['settings']   = array_merge(
		$GLOBALS['settings'],
		array(
			'api_token'                 => '',
			'base_id'                   => '',
			'mentors_table'             => 'tblEXAMPLE0000000',
			'checker_source_status'     => 'Vetted',
			'checker_target_status'     => 'Active',
			'checker_course_slug'       => 'mentors-course',
			'checker_completion_phrase' => 'Completed the course',
			'checker_timeline_filter'   => 'meta',
			'checker_max_pages'         => 15,
			'checker_batch_size'        => 5,
			'checker_request_delay'     => 0,
			'checker_cache_ttl'         => 43200,
			'checker_cron_enabled'      => true,
			'checker_cron_promotes'     => false,
			'checker_skip_airtable'     => false,
			'checker_slack_webhook'     => 'https://hooks.slack.example.test/EXAMPLE-NOT-A-REAL-HOOK',
			'checker_slack_channel'     => '#mentors',
		),
		$settings
	);
	WPCPM_Mentor_Checker_Profile::$said = array();
	WPCPM_Mentor_Checker_Profile::$read = array();
}
/** Applicants who are selected, each with what their profile says: name => state, or name => array( state, message, when ). */
function selected_ones( array $people ) {
	$ids = array();
	foreach ( $people as $name => $said ) {
		$ids[ $name ] = applied( $name, 'selected' );
		WPCPM_Mentor_Checker_Profile::$said[ strtolower( $name ) . '-example' ] = (array) $said;
	}
	return $ids;
}
/** The nonce of the script's calls, whose name changed when the page moved: a page opened before that has the old one. */
const SCRIPT_NONCE = 'nonce-wpcpm_checker_check';
$_SERVER['REQUEST_METHOD'] = 'POST';
/** One request of the page's script: whether it was taken, and the answer. */
function asked_by_script( $method, array $fields = array(), $nonce = SCRIPT_NONCE, $uid = 9 ) {
	$GLOBALS['uid'] = $uid;
	$_POST          = $fields + array( 'nonce' => $nonce );
	$stop           = run( array( $GLOBALS['tool'], $method ) )['stop'];
	$_POST          = array();
	return has( $stop, 'json:' ) ? json_decode( substr( $stop, 5 ), true ) : $stop;
}
/** A check from the page's button to its end, or to the batches asked for. */
function a_check( $batches = PHP_INT_MAX ) {
	list( , $run ) = asked_by_script( 'ajax_start_run' );
	$at            = 0;
	do {
		if ( $batches-- < 1 ) { return $run; }
		list( , $done ) = asked_by_script( 'ajax_process_batch', array( 'run_id' => $run['run_id'], 'offset' => (string) $at ) );
		$at             = $done['next_offset'];
	} while ( ! $done['done'] );
	return $run;
}
/** A check that stopped working some minutes ago, as when its page was closed: nobody holds it any more. */
function it_died() { $GLOBALS['opts'][ Runner::LOCK ] = (string) ( time() - 1 ); }
/** What the page's one filled button says. */
function main_button( $html ) { return preg_match_all( '#<(?:button|a) [^>]*class="wpcpm-btn"[^>]*>([^<]*)<#', $html, $m ) ? $m[1] : array(); }
function seen( array $get = array(), $uid = 9 ) {
	return drawn( static function () { View::render( array( 'page_name' => '<h1>Administrator Dashboard</h1>' ) ); }, $get, $uid );
}
/** A part of the page: Ready, or a fold by its name; its head's words and its markup. '' when the page has no such part. */
function part( $html, $name ) {
	if ( 'Ready' === $name ) {
		$from = (string) strstr( $html, '<h2 class="wpcpm-ui-h" id="wpcpm-checker-ready">' );
		$from = has( $from, '<details class="wpcpm-ui-fold' ) ? (string) strstr( $from, '<details class="wpcpm-ui-fold', true ) : $from;
		return array( plain( (string) strstr( $from, '</h2>', true ) ), $from );
	}
	foreach ( array_slice( explode( '<details class="wpcpm-ui-fold', $html ), 1 ) as $piece ) {
		$head = plain( '<details class="wpcpm-ui-fold' . (string) strstr( $piece, '</summary>', true ) );
		if ( 0 === strpos( $head, $name . ' (' ) ) { return array( $head, (string) strstr( $piece, '</details>', true ) ); }
	}
	return array( '', '' );
}
/** The rows of a part. */
function people( $html, $name ) { return array_column( rows_in( part( $html, $name )[1] ), 0 ); }
/** The page's sentences, in order: those of the check, above the lists. */
function says( $html, $words ) { return has( plain( $html ), $words ); }
/** A press of the form that holds some words: where it went. */
function pressed( $html, $words, array $typed = array(), $uid = 9 ) {
	list( $fields ) = form_with( $html, $words );
	if ( null === $fields ) { return 'no such form'; }
	$GLOBALS['uid'] = (int) $uid;
	$_POST          = as_post( array_merge( $fields, $typed ) );
	$_REQUEST       = $_POST;
	$stop           = run( handler_of( (string) ( $_POST['action'] ?? '' ) ) )['stop'];
	$_POST          = array();
	$_REQUEST       = array();
	return $stop;
}
/** What the tool hooked on an action. */
function handler_of( $action, $hook = 'admin_post_' ) {
	foreach ( $GLOBALS['hooks'][ $hook . $action ] ?? array() as $one ) { return is_array( $one ) && isset( $one['callback'] ) ? $one['callback'] : $one; }
	return static function () use ( $action ) { throw new WPCPM_Test_Stop( 'nothing is hooked on ' . $action ); };
}
/** The one button of the bar: its words now, with one selected and with several. */
function make_button( $html ) {
	return preg_match( '#<button type="submit" class="wpcpm-btn"[^>]*data-wpcpm-picked="([^"]*)" data-wpcpm-picked-one="([^"]*)" data-wpcpm-unpicked="([^"]*)">([^<]*)</button>#', $html, $m ) ? array_map( 'plain', array( $m[4], $m[2], $m[1] ) ) : array();
}
/** The fields of a press with some people selected, and the question answered. */
function chosen_ones( array $ids, $answered = true ) {
	return array( 'wpcpm_checker_people' => array_map( static function ( $id ) { return 'app-' . $id; }, array_values( $ids ) ) ) + ( $answered ? array( WPCPM_Request::CONFIRMED => WPCPM_Request::CONFIRMED_VALUE ) : array() );
}
start_over();
$tool->boot();
/** The page as the layout harness draws it (bin/ui/layout/dump.php), when a run of it asked for one. */
function keep_page( $name, $html ) {
	if ( function_exists( 'wpcpm_layout_keep' ) ) { wpcpm_layout_keep( 'Mentor Status Checker: ' . $name, $html, 'administrator/mentor-status-checker' ); }
}

/* ---- before any check ------------------------------------------------------------------------ */

start_over();
$html = seen();
keep_page( 'before any check', $html );
ck( 'the page is the Mentor Status Checker, and says in a sentence what it does', array( title_in( $html ), count( ledes_in( $html ) ), has( ledes_in( $html )[0] ?? '', 'WordPress.org profile of everyone selected for the mentor course' ) ), array( 'Mentor Status Checker', 1, true ) );
ck( '  no check has run: it says so and what to press, and draws no list, no fold and nothing to clear', array( says( $html, 'No check has run yet. Press Check the profiles now to see who has completed the course.' ), has( $html, '<table' ), has( $html, '<details' ), has( $html, 'wpcpm_checker_clear_results' ) ), array( true, false, false, false ) );
ck( '  one filled button starts a check, and says what it does', array( preg_match_all( '#<button [^>]*class="wpcpm-btn"[^>]*>([^<]*)<#', $html, $m ), $m[1][0] ?? '', says( $html, 'It reads again every profile that does not show the course yet, and changes nothing.' ) ), array( 1, 'Check the profiles now', true ) );
ck( '  the button waits for the script that works it; without JavaScript a sentence stands in its place', array( 1 === preg_match( '#<div class="wpcpm-checker-start" id="wpcpm-checker-start-line" hidden>#', $html ), preg_match( '#<noscript>(.*?)</noscript>#s', $html, $m ) ? plain( $m[1] ) : '' ), array( true, 'Starting a check needs JavaScript, which is off in this browser. The daily check does not need it.' ) );
ck( '  the progress stands beside the button, unseen until a check runs, and its sentences are read out', array( has( $html, '<div class="wpcpm-checker-progress" id="wpcpm-checker-progress" hidden>' ), has( $html, '<progress class="wpcpm-checker-progress__bar" id="wpcpm-checker-progress-bar" aria-labelledby="wpcpm-checker-progress-label" max="100" value="0">' ), has( $html, 'id="wpcpm-checker-status" role="status"' ) ), array( true, true, true ) );
$guide = new ReflectionProperty( 'WPCPM_Guide_Jobs', 'guide_url' ); // The site has a published guide for one drawing.
if ( PHP_VERSION_ID < 80100 ) {
	$guide->setAccessible( true );
}
$guide->setValue( null, 'https://example.test/guide/' );
$guided = seen();
$guide->setValue( null, false );
ck( '  How to do this ends the page\'s sentence, in the one look of the shared parts: this page\'s sheet has no rule for it', array( 1 === preg_match( '#<p class="wpcpm-head__lede">[^<]*<a class="wpcpm-job-link"#', $guided ), has( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/mentor-checker.css' ), 'wpcpm-job-link' ) ), array( true, false ) );
ck( '  its settings are a link away, where the old screen had them', preg_match( '#<p [^>]*id="settings"[^>]*>(.*?)</p>#s', $html, $m ) ? array( plain( $m[1] ), has( $m[1], 'href="' . esc_url( WPCPM_Settings_View::card_url( 'mentor-check' ) ) . '"' ) ) : array(), array( 'It also runs by itself once a day, and leaves making mentors to you. Settings of the check', true ) );
ck( '  the script and the sheet load with the page, and the script gets a nonce, the page and no secret', array( array_values( array_intersect( array( 'css wpcpm-mentor-checker', 'js wpcpm-mentor-checker' ), $GLOBALS['enqueued'] ) ), $GLOBALS['localized']['wpcpmCheckerData']['nonce'], $GLOBALS['localized']['wpcpmCheckerData']['page'], has( json_encode( $GLOBALS['localized'] ) . $html, 'hooks.slack' ) ), array( array( 'css wpcpm-mentor-checker', 'js wpcpm-mentor-checker' ), SCRIPT_NONCE, PAGE, false ) );
$GLOBALS['enqueued'] = array();
ck( 'a reader who may not manage the program gets nothing, and no script', array( seen( array(), 5 ), $GLOBALS['enqueued'] ), array( '', array() ) );
page();
ck( '  and no other page loads them: Mentor applications does not', array_values( preg_grep( '#mentor-checker#', $GLOBALS['enqueued'] ) ), array() );

foreach ( array(
	'It also runs by itself once a day, and makes a mentor of everyone it finds ready.' => array( 'checker_cron_promotes' => true ),
	'It runs only when you start it: the daily check is off.'                          => array( 'checker_cron_enabled' => false, 'checker_cron_promotes' => true ),
	'It also runs by itself once a day, and leaves making mentors to you.'             => array( 'checker_cron_promotes' => true, 'mentor_activation_enabled' => false ),
) as $words => $set ) {
	start_over( $set );
	ck( "  the daily check: $words", says( seen(), $words ), true );
}

start_over();
$GLOBALS['cron'][ Runner::CRON_HOOK ] = array( 'at' => time() + 3600 );
$next                                 = WPCPM_Dates::moment( time() + 3600 );
ck( '  and when the next one runs', says( seen(), "It also runs by itself once a day, and leaves making mentors to you. It runs next on $next. Settings of the check" ), true );
$GLOBALS['cron']['wpcpm_checker_daily_again'] = array( 'at' => time() + 600 );
ck( '  the earlier of the two, when it waits to try once more', says( seen(), 'It runs next on ' . WPCPM_Dates::moment( time() + 600 ) . '. Settings of the check' ), true );
unset( $GLOBALS['cron']['wpcpm_checker_daily_again'] );
$GLOBALS['cron'][ Runner::CRON_HOOK ]['at'] = time() - 60;
ck( '  one whose time has come waits for the site\'s next visit, and is said to be due', says( seen(), 'leaves making mentors to you. It is due now. Settings of the check' ), true );
$GLOBALS['cron'][ Runner::CRON_HOOK ]['at']    = time() + 3600;
$GLOBALS['settings']['checker_cron_enabled'] = false;
ck( '  while it is off no time is given', array( says( seen(), 'the daily check is off. Settings of the check' ), says( seen(), 'It runs next' ) ), array( true, false ) );

/* ---- a check --------------------------------------------------------------------------------- */

start_over();
$who = selected_ones( array( 'Ann' => array( 'completed', 'Found.', strtotime( '2026-12-24 10:00:00 UTC' ) ), 'Bo' => 'not_completed', 'Cy' => array( 'not_found', 'No WordPress.org profile exists at profiles.wordpress.org/cy-example.' ), 'Di' => 'completed', 'Ed' => array( 'error', 'The profile did not answer.' ), 'Flo' => 'not_completed', 'Gus' => 'not_completed' ) );
applied( 'Hal', 'new' );
$run = a_check( 1 );
ck( 'a check reads the applicants who are selected and nobody else, a batch at a time', array( $run['total'], count( WPCPM_Mentor_Checker_Profile::$read ) ), array( 7, 5 ) );
$html = seen();
ck( '  it reads anew every profile that was not complete the last time, and goes by what the site kept only for those that were', array_unique( array_column( WPCPM_Mentor_Checker_Profile::$read, 1 ) ), array( WPCPM_Mentor_Checker_Profile::KEPT_COMPLETED ) );
$name = $GLOBALS['users'][9]->display_name;
keep_page( 'while a check runs', $html );
ck( '  while it runs the page says who started it and how far it is', 1 === preg_match( '#A check started by ' . preg_quote( $name, '#' ) . ' on \w+ \d+, \d{4}[^.]* is running: 5 of 7 people are read\.#', plain( $html ) ), true );
$free = WPCPM_Dates::moment( (int) $GLOBALS['opts'][ Runner::LOCK ] + 59 );
ck( '  and offers to see how far it is, not to start another or to clear the results, and says when a new one can start if it stopped', array( main_button( $html ), has( $html, 'wpcpm-checker-start-line' ), says( $html, 'Clear the results' ), has( $html, '<noscript>' ), says( $html, "If it has stopped, you can start a new one from $free." ) ), array( array( 'See how far it is' ), false, false, false, true ) );
ck( '  those read so far are listed, and nobody can be selected yet', array( count( people( $html, 'Ready' ) ), count( people( $html, 'Not ready' ) ), cans_in( $html ), has( $html, 'wpcpm-ui-pick-bar' ) ), array( 1, 2, array(), false ) );
$before = array( Runner::get_last_run(), $GLOBALS['transients'] );
ck( '  another start is refused with why, and changes nothing', array( asked_by_script( 'ajax_start_run' ), array( Runner::get_last_run(), $GLOBALS['transients'] ) === $before ), array( array( false, array( 'message' => 'Nothing was started: a check is running already. Open the Mentor Status Checker again to see how far it is.' ) ), true ) );
Runner::run_cron();
ck( '  the daily check leaves it alone, and tries once more in ten minutes', array( array( Runner::get_last_run(), $GLOBALS['transients'] ) === $before, (int) round( ( $GLOBALS['cron']['wpcpm_checker_daily_again']['at'] - time() ) / 60 ) ), array( true, 10 ) );
unset( $GLOBALS['cron']['wpcpm_checker_daily_again'] );
it_died();
$html = seen();
keep_page( 'a check that stopped halfway', $html );
ck( '  once it has stopped for some minutes the page says so, and offers a new one and to clear the results', array( 1 === preg_match( '#A check started by ' . preg_quote( $name, '#' ) . ' on \w+ \d+, \d{4}[^.]* stopped before its end: 5 of 7 people are read\. Start a new one\.#', plain( $html ) ), main_button( $html ), says( $html, 'Clear the results' ), count( cans_in( $html ) ) ), array( true, array( 'Check the profiles now', 'Make mentors' ), true, 1 ) );
a_check();
ck( '  the last batch leaves the sentence the page opens with', says( seen(), 'The check is finished: 2 people are ready.' ), true );
$html = seen();
keep_page( 'after a check', $html );
ck( '  which is said once', says( $html, 'The check is finished' ), false );
ck( 'the line over the lists says who started the check, when, and what it found', 1 === preg_match( '#A check started by ' . preg_quote( $name, '#' ) . ' on \w+ \d+, \d{4}[^.]*, 2 hours ago: 7 people checked, 2 ready, 3 not ready, 2 could not be read\.#', plain( $html ) ), true );
ck( '  the numbers in the heads are the rows under them', array( part( $html, 'Ready' )[0], count( people( $html, 'Ready' ) ), part( $html, 'Not ready' )[0], count( people( $html, 'Not ready' ) ), part( $html, 'Could not be read' )[0], count( people( $html, 'Could not be read' ) ) ), array( 'Ready (2)', 2, 'Not ready (3)', 3, 'Could not be read (2)', 2 ) );
preg_match_all( '#<colgroup>(<col style="width:\d+%"><col style="width:\d+%">)#', $html, $m );
ck( '  the columns of names and handles are as wide in every list, so the lists stand in line', array( count( $m[1] ), count( array_unique( $m[1] ) ) ), array( preg_match_all( '#<table#', $html ), 1 ) );
ck( '  the button and its sentence have the page to themselves until a check runs', 1 === preg_match( '#\.wpcpm-checker-start:has\( > \.wpcpm-checker-progress:not\( \[hidden\] \) \) \{\s*grid-template-columns: minmax\( 0, 2fr \) minmax\( 0, 3fr \);#', (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/mentor-checker.css' ) ), true );
ck( '  the ready come first, and the two folds are closed', array( strpos( $html, 'id="wpcpm-checker-ready"' ) < strpos( $html, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner"' ), preg_match_all( '#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner"[^>]* open#', $html ), has( plain( $html ), 'Already dealt with' ) ), array( true, 0, false ) );
ck( '  a row of the ready: who, their profile and when they completed the course', rows_in( part( $html, 'Ready' )[1] ), array( array( 'Example Di', '@di-example', 'Date not known' ), array( 'Example Ann', '@ann-example', 'December 24, 2026' ) ) );
ck( '  a row of the others says what the check found', array( rows_in( part( $html, 'Could not be read' )[1] )[0], rows_in( part( $html, 'Not ready' )[1] )[2] ), array( array( 'Example Ed', '@ed-example', 'The profile did not answer.' ), array( 'Example Bo', '@bo-example', 'No "WordPress Credits Mentor\'s Course" completion in the profile history.' ) ) );
ck( '  a name opens the application, and a username the profile', array( has( $html, '<a href="' . esc_url( WPCPM_Mentor_Applications_View::one_url( $who['Bo'] ) ) . '">' ), has( $html, 'href="https://profiles.wordpress.org/bo-example/"' ) ), array( true, true ) );
ck( '  nobody was made a mentor, and nothing was sent', array( WPCPM_Mentor_Activation::$calls, $GLOBALS['mail'] ), array( array(), array() ) );
ck( '  an old page that asks for a check that makes mentors gets one that reads', array( asked_by_script( 'ajax_start_run', array( 'apply' => '1' ) )[0], Runner::get_last_run()['apply'] ), array( true, false ) );

start_over();
$who  = selected_ones( array( 'Ann' => 'completed', 'Bo' => 'not_completed' ) );
a_check();
seen();
$open = seen();
a_check( 0 );
$html = seen();
ck( 'a check that has read nobody yet draws no list, and does not say that nobody is ready', array( says( $html, 'is running: 0 of 2 people are read.' ), has( $html, '<table' ), says( $html, 'Nobody is ready' ), says( $html, 'Ready (' ) ), array( true, false, false, false ) );
$run  = Runner::get_last_run();
ck( '  Clear the results on a page opened before it leaves it alone, and says why', array( pressed( $open, 'Clear the results' ), Runner::get_last_run() === $run, says( seen(), 'Nothing was cleared: a check is running. Clear the results when it is finished.' ) ), array( 'redirect: ' . PAGE, true, true ) );
ck( '  and so does Make mentors', array( pressed( $open, 'Make mentors', chosen_ones( array( $who['Ann'] ) ) ), WPCPM_Mentor_Activation::$calls, says( seen(), 'Nobody was made a mentor: a check is running. Select them again when it is finished.' ) ), array( 'redirect: ' . PAGE, array(), true ) );
it_died();
$html = seen();
ck( '  one that stopped there says so, with a new one to start and nothing to clear', array( says( $html, 'stopped before its end: 0 of 2 people are read. Start a new one.' ), main_button( $html ), has( $html, '<table' ), says( $html, 'Nobody is ready' ) ), array( true, array( 'Check the profiles now' ), false, false ) );
$run = a_check( 1 );
ck( '  and its last requests cannot get into the new one', array( asked_by_script( 'ajax_process_batch', array( 'run_id' => 'theonebefore', 'offset' => '0' ) )[0], Runner::get_last_run()['run_id'] === $run['run_id'] ), array( false, true ) );

start_over();
selected_ones( array( 'Bo' => 'not_completed', 'Cy' => 'not_completed' ) );
$GLOBALS['settings']['checker_batch_size'] = 1;
a_check( 1 );
$html = seen();
ck( 'nobody ready among those read so far: said so, as the others are still to come', array( says( $html, 'Nobody is ready so far.' ), says( $html, 'Nobody is ready.' ) ), array( true, false ) );

start_over();
selected_ones( array( 'Bo' => 'not_completed' ) );
a_check();
$html = seen();
ck( 'nobody ready: the page says so, with no box and no bar', array( says( $html, 'The check is finished: nobody is ready.' ), says( $html, 'Nobody is ready.' ), part( $html, 'Ready' )[0], cans_in( $html ), has( $html, 'wpcpm-ui-pick-bar' ), part( $html, 'Not ready' )[0], part( $html, 'Could not be read' )[0] ), array( true, true, 'Ready (0)', array(), false, 'Not ready (1)', '' ) );
start_over();
a_check();
ck( 'nobody selected: a check still ends, and says there was nobody to check', array( says( seen(), 'The check is finished: nobody is selected and waiting for the course.' ), Runner::get_last_run()['is_partial'] ), array( true, false ) );

start_over();
selected_ones( array( 'Ann' => 'completed', 'Bo' => 'not_completed' ) );
Runner::run_cron();
ck( 'the daily check reads again each applicant who had not completed the course, as a check a person starts does', array_column( WPCPM_Mentor_Checker_Profile::$read, 1 ), array( WPCPM_Mentor_Checker_Profile::KEPT_COMPLETED, WPCPM_Mentor_Checker_Profile::KEPT_COMPLETED ) );
ck( '  and the page says that it was the daily check', 1 === preg_match( '#The daily check of \w+ \d+, \d{4}[^.]*, 2 hours ago: 2 people checked, 1 ready, 1 not ready, 0 could not be read\.#', plain( seen() ) ), true );
a_check();
seen();
$GLOBALS['users'][9]->display_name = 'Example <b>Nine</b>';
$html                              = seen();
$GLOBALS['users'][9]->display_name = $name;
ck( '  a check started after it takes its place, and a name is printed as it is typed', array( has( $html, 'A check started by Example &lt;b&gt;Nine&lt;/b&gt; on ' ), says( $html, 'The daily check of' ) ), array( true, false ) );
$old                                   = Runner::get_last_run();
$GLOBALS['opts'][ Runner::RESULT_KEY ] = array( 'user' => 4040 ) + $old;
ck( '  one whose starter has no account any more was started by an Administrator', says( seen(), 'A check started by an Administrator on ' ), true );
unset( $old['by'], $old['user'] );
$GLOBALS['opts'][ Runner::RESULT_KEY ] = $old;
ck( '  one kept from before the page knew, or run from the command line, names nobody', 1 === preg_match( '#The last check of \w+ \d+, \d{4}[^.]*, 2 hours ago: 2 people checked, #', plain( seen() ) ), true );

start_over();
for ( $i = 0; $i < 23; $i++ ) {
	selected_ones( array( 'Many' . chr( 97 + $i ) => 'not_completed', 'Good' . chr( 97 + $i ) => 'completed' ) );
}
a_check();
$html = seen();
ck( 'twenty rows a page in each list, and the head counts them all', array( part( $html, 'Ready' )[0], count( people( $html, 'Ready' ) ), part( $html, 'Not ready' )[0], count( people( $html, 'Not ready' ) ) ), array( 'Ready (23)', 20, 'Not ready (23)', 20 ) );
$html = seen( array( 'wpcpm_checker_not_page' => '2' ) );
ck( '  the second page of a fold opens it, and the other list stays where it was', array( count( people( $html, 'Not ready' ) ), count( people( $html, 'Ready' ) ), preg_match_all( '#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open id="wpcpm-checker-not"#', $html ), 1 <= preg_match( '#href="[^"]*wpcpm_checker_ready_page=2[^"]*wpcpm_checker_not_page=2[^"]*\#wpcpm-checker-ready"#', $html ) ), array( 3, 20, 1, true ) );
$html = seen( array( 'wpcpm_checker_ready_page' => '2', 'wpcpm_checker_all' => 'every' ) );
keep_page( 'several pages, everyone selected', $html );
ck( '  every page can be selected at once, and the button counts them all', array( make_button( $html )[0] ?? '', count( explode( ' ', form_with( $html, 'Make' )[0]['wpcpm_checker_others'] ?? '' ) ) ), array( 'Make 23 people mentors', 20 ) );

/* ---- making mentors -------------------------------------------------------------------------- */

start_over();
$who = selected_ones( array( 'Ann' => 'completed', 'Bo' => 'not_completed', 'Di' => 'completed', 'Eve' => 'completed' ) );
a_check();
seen();
$html = seen();
ck( 'the button over the ready names its number as boxes are ticked', make_button( $html ), array( 'Make mentors', 'Make 1 person a mentor', 'Make %s people mentors' ) );
ck( '  it is locked by its first press and says it is working; every box drawn can be ticked, so none is opened by a way back', array( 1 === preg_match( '#<form [^>]*id="wpcpm-checker-make"[^>]* data-wpcpm-once data-wpcpm-busy="Working"#', $html ), preg_match_all( '#<input type="checkbox"[^>]* disabled#', $html ) ), array( true, 0 ) );
ck( '  and the bar says what each of them gets before it is pressed: an account, an email, and the Slack message', says( $html, 'Each gets an account on this site if they have none, and an email with their invitation, which cannot be recalled. Their names go to Slack.' ), true );
$GLOBALS['settings']['checker_slack_webhook'] = '';
ck( '  which it does not promise with no webhook saved', array( says( seen(), 'cannot be recalled.' ), says( seen(), 'Slack.' ) ), array( true, false ) );
$GLOBALS['settings']['checker_slack_webhook'] = 'https://hooks.slack.example.test/EXAMPLE-NOT-A-REAL-HOOK';
ck( '  only the ready can be selected', array_keys( cans_in( $html ) ), array( 'app-' . $who['Eve'], 'app-' . $who['Di'], 'app-' . $who['Ann'] ) );
ck( '  a press with nobody selected asks for one', array( pressed( $html, 'Make mentors' ), says( seen(), 'Select at least one person first.' ) ), array( 'redirect: ' . PAGE, true ) );
$asked = pressed( $html, 'Make mentors', chosen_ones( array( $who['Ann'], $who['Di'] ), false ) );
ck( '  without JavaScript the question comes first, with the number and the effect, and nothing is done', array( has( $asked, '2 selected. Make them mentors? Each gets an account' ), has( $asked, '>Make 2 people mentors</button>' ), WPCPM_Mentor_Activation::$calls ), array( true, true, array() ) );
$GLOBALS['answers'][ $who['Di'] ] = array( 'outcome' => 'activated', 'message' => 'The invitation could not be queued: the queue was busy. Press Send invite or Resend invite for them under Mentors.' );
$first = $html;
$went = pressed( $html, 'Make mentors', chosen_ones( array( $who['Ann'], $who['Di'] ) ) );
ck( '  a press makes the ones selected mentors, and comes back to the page', array( $went, array_column( WPCPM_Mentor_Activation::$calls, 0 ), array_unique( array_column( WPCPM_Mentor_Activation::$calls, 1 ) ) ), array( 'redirect: ' . PAGE, array( $who['Di'], $who['Ann'] ), array( 9 ) ) );
ck( '  each profile is read again first, never from what the site kept', array_slice( WPCPM_Mentor_Checker_Profile::$read, -2 ), array( array( 'di-example', false ), array( 'ann-example', false ) ) );
ck( '  one Slack message for the press, and the views rebuilt once', array( WPCPM_Mentor_Checker_Slack::$flushed, $GLOBALS['batches'] ), array( 2, 2 ) );
$html = seen();
keep_page( 'after a press', $html );
ck( '  one sentence says what happened, and where to read whose invitation did not go', says( $html, '2 people are now mentors. There is a note about 1 of them, under Already dealt with.' ), true );
ck( '  they move to a fold of their own, open for the note, and the numbers follow', array( part( $html, 'Ready' )[0], people( $html, 'Ready' ), part( $html, 'Already dealt with' )[0], rows_in( part( $html, 'Already dealt with' )[1] ), 1 === preg_match( '#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open id="wpcpm-checker-done"#', $html ) ), array( 'Ready (1)', array( 'Example Eve' ), 'Already dealt with (2)', array( array( 'Example Di', '@di-example', 'Made a mentor on this site. The invitation could not be queued: the queue was busy. Press Send invite or Resend invite for them under Mentors.' ), array( 'Example Ann', '@ann-example', 'Made a mentor on this site.' ) ), true ) );
$before = WPCPM_Mentor_Activation::$calls;
$opened = seen();
$went   = pressed( $first, 'Make mentors', chosen_ones( array( $who['Ann'], $who['Di'] ) ) );
$again  = seen();
ck( '  the same press once more does nothing, says that nobody of them waits any more, and leaves the notes of the first', array( $went, WPCPM_Mentor_Activation::$calls === $before, says( $again, 'Nobody you selected is still waiting to be made a mentor, so nothing changed. The list they are in now is open.' ), part( $again, 'Already dealt with' ) === part( $html, 'Already dealt with' ) ), array( 'redirect: ' . PAGE, true, true, true ) );
ck( '  and the line over the lists counts them apart', says( $html, 'ago: 4 people checked, 1 ready, 1 not ready, 0 could not be read, 2 already dealt with.' ), true );

$GLOBALS['answers'][ $who['Eve'] ] = array( 'outcome' => 'failed', 'message' => 'The account could not be made.' );
pressed( $html, 'Make mentors', chosen_ones( array( $who['Eve'] ) ) );
$html = seen();
keep_page( 'a press that failed', $html );
ck( 'somebody who could not be made a mentor stays under Ready with the reason, and can be selected again', array( says( $html, 'Nobody was made a mentor. For 1 person it did not work: the reason is beside the name.' ), rows_in( part( $html, 'Ready' )[1] ), array_keys( cans_in( $html ) ) ), array( true, array( array( 'Example Eve', '@eve-example', 'Date not known', 'Not made a mentor The account could not be made.' ) ), array( 'app-' . $who['Eve'] ) ) );
ck( '  in a column named Status, as in the list of those dealt with', array( heads_in( part( $html, 'Ready' )[1] ), heads_in( part( $html, 'Already dealt with' )[1] ) ), array( array( 'Applicant', 'WordPress.org', 'Course completed', 'Status' ), array( 'Applicant', 'WordPress.org', 'Status' ) ) );
WPCPM_Mentor_Checker_Profile::$said['eve-example'] = array( 'not_completed' );
pressed( $html, 'Make mentors', chosen_ones( array( $who['Eve'] ) ) );
$html = seen();
ck( '  a second look that does not find the course makes nobody a mentor, and says so in the fold it moves to', array( rows_in( part( $html, 'Not ready' )[1] )[0], has( $html, ' open id="wpcpm-checker-not"' ) ), array( array( 'Example Eve', '@eve-example', 'Re-check did not find the course completion; nothing was changed.' ), true ) );

start_over();
$who = selected_ones( array( 'Ann' => 'completed', 'Bo' => 'completed', 'Cy' => 'completed' ) );
a_check();
App::decide( $who['Ann'], 'declined', App::EVENT_DECLINED, 11 );
seen();
$html = seen();
ck( 'an application decided somewhere else since the check is not offered again', array( people( $html, 'Ready' ), rows_in( part( $html, 'Already dealt with' )[1] ) ), array( array( 'Example Cy', 'Example Bo' ), array( array( 'Example Ann', '@ann-example', 'No longer selected for the course.' ) ) ) );
App::decide( $who['Bo'], 'declined', App::EVENT_DECLINED, 11 );
$GLOBALS['answers'][ $who['Cy'] ] = array( 'outcome' => 'busy', 'message' => 'Another request is making this applicant a mentor at this moment, so nothing was done.' );
$went = pressed( $html, 'Make mentors', chosen_ones( array( $who['Bo'], $who['Cy'] ) ) );
$busy = seen();
ck( '  one selected who has left the list since is named in the count, with the list they are in open; and one whom another press is making a mentor has not failed', array( $went, says( $busy, '1 person is being made a mentor by another press at this moment: open the page again in a minute. 1 person you selected was not waiting any more: nothing changed for them.' ), rows_in( part( $busy, 'Ready' )[1] ), has( $busy, ' open id="wpcpm-checker-done"' ) ), array( 'redirect: ' . PAGE, true, array( array( 'Example Cy', '@cy-example', 'Date not known' ) ), true ) );
unset( $GLOBALS['answers'][ $who['Cy'] ] );
$GLOBALS['settings']['mentor_activation_enabled'] = false;
$went = pressed( $html, 'Make mentors', chosen_ones( array( $who['Cy'] ) ) );
ck( '  a press after Make mentors from applications went off says that', array( $went, says( seen(), 'Nobody was made a mentor: Make mentors from applications is off.' ) ), array( 'redirect: ' . PAGE, true ) );
$GLOBALS['settings']['mentor_activation_enabled'] = true;
App::decide( $who['Bo'], 'selected', App::EVENT_SELECTED, 11 );
$out = $tool->make( array( 'app-' . $who['Bo'], 'app-' . $who['Cy'] ), 0.0 );
ck( 'a press that runs out of time does at least one, and gives back who is left', array( count( $out['rows'] ), $out['left'] ), array( 1, array( 'app-' . $who['Cy'] ) ) );
$GLOBALS['frozen_since'] = true;
$html                    = seen();
$before                  = WPCPM_Mentor_Activation::$calls;
$went                    = pressed( $html, 'Make mentors', chosen_ones( array( $who['Cy'] ) ) );
ck( 'a freeze that began after the page opened stops the press, which says why and keeps who was selected', array( WPCPM_Mentor_Activation::$calls === $before, $went, says( seen(), '1 person is still to do, and stays selected. The record is frozen.' ), rows_in( part( seen(), 'Ready' )[1] ) ), array( true, 'redirect: ' . PAGE . '&wpcpm_checker_all=kept', true, array( array( 'Example Cy', '@cy-example', 'Date not known' ) ) ) );
unset( $GLOBALS['frozen_since'] );
$GLOBALS['frozen'] = true;
$GLOBALS['frozen_since'] = false;
$out = $tool->make( array( 'app-' . $who['Cy'] ) );
$GLOBALS['frozen'] = false;
unset( $GLOBALS['frozen_since'] );
ck( '  and one the check of a single person meets does the same: they are left to do, and their row does not read as a failure', array( $out['rows'], $out['left'], has( $out['why'], 'The record is frozen.' ), rows_in( part( seen(), 'Ready' )[1] ) ), array( array(), array( 'app-' . $who['Cy'] ), true, array( array( 'Example Cy', '@cy-example', 'Date not known' ) ) ) );

$GLOBALS['settings']['mentor_activation_enabled'] = false;
$html = seen();
ck( 'while Make mentors from applications is off the ready are listed, nobody can be selected, and the page says where to change it', array( people( $html, 'Ready' ), has( $html, 'wpcpm-ui-pick-bar' ), cans_in( $html ), says( $html, 'No applicant becomes a mentor now: Make mentors from applications is off. Change it in Settings' ), has( $html, WPCPM_Settings_View::card_url( 'mentor-applications' ) ) ), array( array( 'Example Cy' ), false, array(), true, true ) );
$GLOBALS['settings']['mentor_activation_enabled'] = true;
$html              = seen();
$GLOBALS['frozen'] = true;
$cold              = seen();
ck( 'while the record is frozen for the move nobody can be selected, and the page says why', array( cans_in( $cold ), says( $cold, 'The record is frozen.' ) ), array( array(), true ) );
$before = WPCPM_Mentor_Activation::$calls;
pressed( $html, 'Make mentors', chosen_ones( array( $who['Cy'] ) ) );
ck( '  a press from a page opened before is refused with the same words, and keeps who was selected', array( WPCPM_Mentor_Activation::$calls === $before, says( seen(), 'The record is frozen.' ) ), array( true, true ) );
$GLOBALS['frozen'] = false;
ck( '  for the next one', make_button( seen( array( 'wpcpm_checker_all' => 'kept' ) ) )[0] ?? '', 'Make 1 person a mentor' );

/* ---- what goes wrong, and the end of the page -------------------------------------------------- */

start_over( array( 'people_on_site' => false ) );
$GLOBALS['standalone'] = true;
$GLOBALS['slack_said'] = 'The last Slack message could not be sent.';
$GLOBALS['opts'][ Runner::RESULT_KEY ] = array( 'run_id' => 'x', 'started' => time(), 'finished' => time(), 'apply' => false, 'total' => 0, 'airtable_error' => 'It did not answer.', 'rows' => array(), 'is_partial' => false );
$html = seen();
ck( 'the warnings of the old screen are kept: the old plugin, Airtable not connected, its mentors left out, the Slack message', array( says( $html, 'The standalone Credits Program Mentor Checker plugin is still active.' ), says( $html, 'Airtable is not connected' ), says( $html, 'Airtable could not be read, so its mentors were left out of this check: It did not answer.' ), says( $html, 'The last Slack message could not be sent.' ) ), array( true, true, true, true ) );
$GLOBALS['opts'][ Runner::RESULT_KEY ]['rows'] = array( array( 'record_id' => 'recExampleOne', 'name' => 'Example Bo', 'profile' => 'bo-example', 'username' => 'bo-example', 'status' => 'Example status', 'completed' => true, 'state' => 'completed', 'message' => '', 'timestamp' => 0, 'pages' => 1, 'cached' => false, 'action' => 'failed', 'action_note' => 'It did not answer.' ) );
ck( '  and while Airtable keeps the record its status has a name of its own beside what became of the person', heads_in( part( seen(), 'Ready' )[1] ), array( 'Applicant', 'WordPress.org', 'Course completed', 'Status in Airtable', 'Status' ) );
start_over();
$html = seen();
ck( '  and none of them stands there for nothing, nor a word about Airtable once the site keeps the record', array( says( $html, 'standalone' ), says( $html, 'Airtable' ), says( $html, 'Slack' ) ), array( false, false, false ) );

selected_ones( array( 'Ann' => 'completed' ) );
a_check();
seen();
$html = seen();
ck( 'one small control stands at the end, with what it does', array( strpos( $html, 'wpcpm-checker-end' ) > strrpos( $html, '</table>' ), preg_match_all( '#wpcpm-btn wpcpm-btn--quiet#', (string) strstr( $html, 'wpcpm-checker-end' ) ), says( $html, 'Clear the results Empties the lists on this page. No application changes.' ) ), array( true, 1, true ) );
ck( '  it is out of sight with the lists while a check started on this page runs', has( (string) strstr( $html, 'id="wpcpm-checker-results"' ), 'wpcpm-checker-end' ) && 1 === preg_match( '#</form></div>\s*$#', $html ), true );
ck( '  under the lists a line says why somebody is in none of them, and leads to where they are selected', array( says( $html, 'Somebody who is in none of these lists was not Selected yet when the check ran. Mentor applications Clear the results' ), has( $html, '<a href="' . esc_url( WPCPM_Administrators_Dashboard::view_url( 'mentor-applications' ) ) . '">Mentor applications</a>' ) ), array( true, true ) );
ck( '  Read the profiles again is gone, as a check does that by itself, and so is its action', array( says( $html, 'Read the profiles again' ), has( $html, 'wpcpm_checker_flush_cache' ), isset( $GLOBALS['hooks']['admin_post_wpcpm_checker_flush_cache'] ) ), array( false, false, false ) );
ck( '  Clear the results empties the page, and says so', array( pressed( $html, 'Clear the results' ), Runner::get_last_run()['rows'], says( seen(), 'The results are cleared.' ), says( seen(), 'No check has run yet.' ) ), array( 'redirect: ' . PAGE, array(), true, true ) );

/* ---- every action: the right, and the nonce ---------------------------------------------------- */

start_over();
$who = selected_ones( array( 'Ann' => 'completed' ) );
a_check();
seen();
$html = seen();
foreach ( array( 'Make mentors' => 'wpcpm_checker_make', 'Clear the results' => 'wpcpm_checker_clear_results' ) as $button => $action ) {
	$typed = 'Make mentors' === $button ? chosen_ones( $who ) : array();
	$fields = form_with( $html, $button )[0];
	ck( "admin_post_$action posts its own nonce", array( $fields['action'], in_array( 'nonce-' . $action, $fields, true ) ), array( $action, true ) );
	ck( '  without the right it is refused, and with another nonce', array( has( pressed( $html, $button, $typed, 5 ), 'wp_die: You do not have permission' ), has( pressed( $html, $button, array( '_wpnonce' => 'nonce-other' ) + $typed ), 'nonce refused' ) ), array( true, true ) );
}
ck( '  and nothing was done', array( WPCPM_Mentor_Activation::$calls, count( Runner::get_last_run()['rows'] ) ), array( array(), 1 ) );
$kept = array( Runner::get_last_run(), $GLOBALS['transients'] );
$late = array( false, array( 'message' => 'This page was opened before the site was updated, or too long ago. Load it again, then start the check.' ), 403 );
foreach ( array( 'start_run', 'process_batch' ) as $action ) {
	ck( "wp_ajax_wpcpm_checker_$action is hooked, and refused without the right", array( handler_of( 'wpcpm_checker_' . $action, 'wp_ajax_' ) === array( $tool, 'ajax_' . $action ), asked_by_script( 'ajax_' . $action, array(), SCRIPT_NONCE, 5 )[2] ?? null ), array( true, 403 ) );
	ck( '  a page opened before the screen moved, whose script would stop halfway, is told to load again', asked_by_script( 'ajax_' . $action, array(), 'nonce-wpcpm_checker_run' ), $late );
}
$_SERVER['REQUEST_METHOD'] = 'GET';
$stops                     = array();
foreach ( array( 'Make mentors', 'Clear the results' ) as $button ) {
	unset( $GLOBALS['died_with'] );
	pressed( $html, $button, 'Make mentors' === $button ? chosen_ones( $who ) : array() );
	$stops[] = $GLOBALS['died_with'] ?? 0;
}
foreach ( array( 'start_run', 'process_batch' ) as $action ) { $stops[] = asked_by_script( 'ajax_' . $action )[2] ?? 0; }
$_SERVER['REQUEST_METHOD'] = 'POST';
ck( 'none of the four works from an address: a link followed or read ahead changes nothing', array( $stops, WPCPM_Mentor_Activation::$calls, array( Runner::get_last_run(), $GLOBALS['transients'] ) === $kept ), array( array( 405, 405, 405, 405 ), array(), true ) );
ck( 'nothing of the checker is open to a visitor, and its two old actions that made mentors are gone', array( array_values( preg_grep( '#nopriv#', array_keys( $GLOBALS['hooks'] ) ) ), array_values( preg_grep( '#wp_ajax_wpcpm_checker_promote#', array_keys( $GLOBALS['hooks'] ) ) ) ), array( array(), array() ) );
ck( 'the answer to the script holds counts and nobody\'s name', array_keys( asked_by_script( 'ajax_process_batch', array( 'run_id' => asked_by_script( 'ajax_start_run' )[1]['run_id'], 'offset' => '0' ) )[1] ), array( 'next_offset', 'total', 'done', 'completed', 'unread' ) );

/* ---- wp-admin ---------------------------------------------------------------------------------- */

start_over();
$old = array( 'page' => 'wpcpm-tool-mentor-status-checker' );
ck( 'the old address opens the page, and wp-admin lists the tool no more', array( WPCPM_Admin_Redirects::target( $old ), $tool->listed() ), array( PAGE, false ) );
$GLOBALS['plugin_page'] = $old['page'];
$_GET                   = $old;
$GLOBALS['uid']         = 9;
$went                   = run( array( 'WPCPM_Admin_Redirects', 'handle_denied_page' ) )['stop'];
$GLOBALS['uid']         = 5;
ck( '  before anything is printed, and only for a reader who may manage the program', array( $went, run( array( 'WPCPM_Admin_Redirects', 'handle_denied_page' ) ) ), array( 'redirect: ' . PAGE, array( 'html' => '', 'stop' => '' ) ) );
unset( $GLOBALS['plugin_page'] );
$_GET               = array();
$GLOBALS['no_page'] = true;
selected_ones( array( 'Ann' => 'completed' ) );
a_check();
$html = drawn( array( $tool, 'render_admin_page' ), $old );
ck( 'while the dashboard has no page the tool stays in wp-admin and draws the same page there', array( $tool->listed(), WPCPM_Admin_Redirects::target( $old ), has( $html, '<div class="wrap wpcpm-wrap' ), preg_match_all( '#<h1#', $html ), people( $html, 'Ready' ), make_button( $html )[0] ?? '' ), array( true, '', true, 1, array( 'Example Ann' ), 'Make mentors' ) );
ck( '  and a press there comes back there', pressed( $html, 'Clear the results' ), 'redirect: ' . $tool->admin_url() );

finish();
