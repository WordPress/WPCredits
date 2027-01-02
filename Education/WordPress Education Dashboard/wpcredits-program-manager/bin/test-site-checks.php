<?php
/**
 * The rows of Site checks beside the scheduled tasks: whether the AI provider answers, how the daily check of the mentors'
 * course ended and, while they are switched on, how the community events were read.
 *
 * What is pinned here and why:
 *
 * - **The provider is never asked**: the row stands on a page many people open, so it reads what the last lookup left
 *   (`WPCPM_AI_Call::known_state()`), and says so when nothing is known.
 * - **Settings and Site checks say one state in the same words**, from one place.
 * - **Not known, switched off and not run yet are no faults.** Neither is no provider set up, unless the AI Mentor is
 *   switched on.
 * - **A daily check is at fault when its last run failed, and when none ended well for 36 hours**, so a check that
 *   stopped without a word is seen as well. A day of 24 hours and a late run never are.
 * - **Why it failed is a sentence of this site's own**, whatever is kept.
 * - **The community events have a row only while they are switched on**, and are at fault after two days without a good
 *   answer, for one country as for all. The WordPress groups are one more list of theirs, read once a day.
 *
 * The drawing of the rows in the table, and the card's number, are in bin/test-administrators-dashboard.php; the
 * record of the daily runs is in bin/test-mentor-checker.php.
 *
 * Run from the plugin root:  php bin/test-site-checks.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

function __( $text, $domain = '' ) { return $text; }
function _n( $one, $many, $n, $domain = '' ) { return 1 === (int) $n ? $one : $many; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_html__( $text, $domain = '' ) { return esc_html( $text ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_url( $url ) { return esc_attr( $url ); }
function number_format_i18n( $n ) { return number_format( (float) $n ); }

class WPCPM_Handbook {
	public static $on = true;
	public static function is_enabled() { return self::$on; }
}
/** What the last lookup left; `provider()` would ask the provider, and the suite fails on it. */
class WPCPM_AI_Call {
	public static $state = 'ready';
	public static $check = array( 'provider' => 'google', 'state' => 'ready', 'status' => 0, 'at' => 5000 );
	public static function known_state() { return self::$state; }
	public static function check() { return self::$check; }
	public static function provider() { throw new RuntimeException( 'the provider was asked' ); }
}
class WPCPM_Tutor {
	public static $on = false;
	public static function switched_on( $settings = null ) { return self::$on; }
}
class WPCPM_Handbook_Answer {
	public static function model() { return 'example-model <b>'; }
	public static function provider_state() { throw new RuntimeException( 'the provider was asked' ); }
}
class WPCPM_Mentor_Checker {
	public static $on = true;
	public static function config() { return array( 'cron_enabled' => self::$on ); }
}
class WPCPM_Mentor_Checker_Runner {
	public static $daily = array();
	public static $next  = 9000;
	public static function daily() { return self::$daily + array( 'since' => 0, 'started' => 0, 'read' => 0, 'ok' => 0, 'failed' => 0, 'why' => '' ); }
	public static function next_daily() { return self::$next; }
}
class WPCPM_Mentor_Checker_Cards {
	public static function page_url() { return 'https://example.test/admin/?wpcpm_view=mentor-status-checker'; }
}
/** The community events, off as on a new site; the real class is checked in bin/test-community-events.php. */
class WPCPM_Community_Events {
	const LATE = 172800;
	const HOOK = 'wpcpm_community_events_read';
	public static $on     = false;
	public static $record = array();
	public static function on() { return self::$on; }
	public static function record() { return self::$record; }
}
function wp_next_scheduled( $hook ) { return WPCPM_Community_Events::HOOK === $hook ? 9500 : false; }
class WPCPM_Settings_View {
	public static function card_url( $card ) { return 'https://example.test/admin/?wpcpm_view=settings#' . $card; }
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-help-folds.php';

$fail = 0;
$pass = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $pass;
	if ( $actual === $expected ) { ++$pass; echo "ok   $label\n"; return; }
	++$fail;
	echo "FAIL $label\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}

if ( ! is_file( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-site-checks.php' ) ) {
	echo "FAIL the class WPCPM_Site_Checks is not there\n1 FAILURE(S)\n";
	exit( 1 );
}
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-site-checks.php';

/** One row as a reader meets it: the words of its state, with the tag's tone before them. */
function state_of_row( array $row ) {
	$html = preg_replace( '/<span class="wpcpm-status wpcpm-status--([a-z]+)">/', '[$1] ', $row['state'] );
	return trim( preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( $html ), ENT_QUOTES ) ) );
}
/** The two rows as the site is now, by key. */
function rows_now() { return WPCPM_Site_Checks::rows( WPCPM_Site_Checks::read() ); }
function looks_now() { return WPCPM_Site_Checks::looks( WPCPM_Site_Checks::read() ); }

echo "=== The AI provider ===\n";

$now                                = time();
WPCPM_Mentor_Checker_Runner::$daily = array( 'since' => $now - 60 );
$row                                = rows_now()['provider'];
ck( 'the row has the two names Settings has for it, when the provider was last asked, and leads to where it is set', array( $row['name'], $row['sub'], $row['last'], $row['next'], $row['error'], $row['href'] ), array( 'AI provider', 'Does it answer?', 5000, 0, '', 'https://example.test/admin/?wpcpm_view=settings#answer-models' ) );

$words = array();
foreach ( array( 'ready', 'not_offered', 'refused', 'unreachable', 'not_set_up', '' ) as $state ) {
	WPCPM_AI_Call::$state = $state;
	$words[ $state ]      = array( state_of_row( rows_now()['provider'] ), rows_now()['provider']['last'], looks_now()['provider'] );
}
ck( 'each state in the words Settings has, when it was asked where that is on record, and if it needs a look: not known is no fault, and with the AI Mentor switched off neither is a site with none set up, which answers from the guides alone',
	$words,
	array(
		'ready'       => array( '[green] Yes with example-model <b>', 5000, false ),
		'not_offered' => array( '[red] No it does not offer example-model <b>', 5000, true ),
		'refused'     => array( '[red] No it refused this site', 5000, true ),
		'unreachable' => array( '[amber] Not right now', 5000, true ),
		'not_set_up'  => array( 'None is set up Need help? gives no written answers, and nobody gets the AI Mentor.', 0, false ),
		''            => array( 'Not known now The site asks when you open it.', 0, false ),
	) );
WPCPM_Tutor::$on = true;
$promised        = array();
foreach ( array( 'ready', 'refused', 'not_set_up', '' ) as $state ) {
	WPCPM_AI_Call::$state = $state;
	$promised[ $state ]   = array( state_of_row( rows_now()['provider'] ), looks_now()['provider'] );
}
ck( 'with the AI Mentor switched on a site with none set up does need a look, since nobody gets what is on; the other states stay as they are', $promised, array(
	'ready'      => array( '[green] Yes with example-model <b>', false ),
	'refused'    => array( '[red] No it refused this site', true ),
	'not_set_up' => array( '[red] No none is set up The AI Mentor is on, but nobody gets it.', true ),
	''           => array( 'Not known now The site asks when you open it.', false ),
) );
WPCPM_AI_Call::$state = 'refused';
ck( 'the words are Settings\' own, letter for letter', rows_now()['provider']['state'], WPCPM_Help_Folds::answer_state( 'refused' ) );

WPCPM_Handbook::$on = false;
$off                = array();
foreach ( array( 'ready', 'refused', 'not_set_up', '' ) as $state ) {
	WPCPM_AI_Call::$state = $state;
	$off[ $state ]        = array( state_of_row( rows_now()['provider'] ), rows_now()['provider']['last'], looks_now()['provider'] );
}
ck( 'with Need help? off nothing asks the provider, the AI Mentor neither, so no state of it is a fault', $off, array_fill_keys( array_keys( $off ), array( 'Not used: Need help? is off', 0, false ) ) );
WPCPM_Handbook::$on   = true;
WPCPM_AI_Call::$state = 'ready';
WPCPM_AI_Call::$check = null;
ck( 'a check that lapsed between two reads has no time', rows_now()['provider']['last'], 0 );

echo "=== The daily mentor check ===\n";

$hours = static function ( $n ) use ( $now ) { return $now - (int) ( $n * HOUR_IN_SECONDS ); };
$cases = array(
	'the last one ended well'                       => array( 'since' => $hours( 900 ), 'ok' => $hours( 5 ) ),
	'it ended well after one that failed'           => array( 'since' => $hours( 900 ), 'ok' => $hours( 5 ), 'failed' => $hours( 29 ), 'why' => 'profiles' ),
	'the last one failed'                           => array( 'since' => $hours( 900 ), 'ok' => $hours( 29 ), 'failed' => $hours( 5 ), 'why' => 'profiles' ),
	'the first one on record failed'                => array( 'since' => $hours( 6 ), 'failed' => $hours( 5 ), 'why' => 'mentors' ),
	'it failed, and none ended well for long'       => array( 'since' => $hours( 900 ), 'ok' => $hours( 53 ), 'failed' => $hours( 5 ), 'why' => 'stopped' ),
	'none ended for just under 36 hours'            => array( 'since' => $hours( 900 ), 'ok' => $hours( 35.9 ) ),
	'none ended for just over 36 hours'             => array( 'since' => $hours( 900 ), 'ok' => $hours( 36.1 ) ),
	'none on record yet, since the update today'    => array( 'since' => $hours( 1 ) ),
	'none on record, two days after the update'     => array( 'since' => $hours( 48 ) ),
	'switched on again today after a week off'      => array( 'since' => $hours( 1 ), 'ok' => $hours( 170 ) ),
	'nothing kept at all'                           => array(),
	'the first one is at work'                      => array( 'since' => $hours( 2 ), 'started' => $hours( 1 ) ),
	'one at work, the last one ended well'          => array( 'since' => $hours( 900 ), 'started' => $hours( 1 ), 'ok' => $hours( 25 ) ),
	'one at work, the last one failed'              => array( 'since' => $hours( 900 ), 'started' => $hours( 1 ), 'ok' => $hours( 49 ), 'failed' => $hours( 25 ), 'why' => 'mentors' ),
	'the last one died after everyone was read'     => array( 'since' => $hours( 900 ), 'started' => $hours( 7 ), 'read' => $hours( 7 ), 'ok' => $hours( 30 ), 'failed' => $hours( 7 ), 'why' => 'error' ),
	'most profiles gave no answer'                  => array( 'since' => $hours( 6 ), 'failed' => $hours( 5 ), 'why' => 'most' ),
	'a word for why that this version does not have' => array( 'since' => $hours( 6 ), 'failed' => $hours( 5 ), 'why' => 'https://example.test/?key=1' ),
);
$seen = array();
foreach ( $cases as $case => $kept ) {
	WPCPM_Mentor_Checker_Runner::$daily = $kept;
	$row                                = rows_now()['mentors'];
	$look                               = looks_now();
	$seen[ $case ]                      = array( state_of_row( $row ), $row['last'] > 0 ? round( ( $now - $row['last'] ) / 3600, 1 ) : 0, $row['ok'] > 0 ? round( ( $now - $row['ok'] ) / 3600, 1 ) : 0, $row['error'], $look['mentors'], $look['failed'] );
}
$long = '[amber] Needs a look No run has ended well for 36 hours.';
ck( 'its state, how long ago the last run was, how long ago the last good one was where that is another, why it failed, whether it needs a look, and whether that is a failure',
	$seen,
	array(
		'the last one ended well'                       => array( '[green] Works', 5.0, 0, '', false, false ),
		'it ended well after one that failed'           => array( '[green] Works', 5.0, 0, '', false, false ),
		'the last one failed'                           => array( '[amber] Needs a look', 5.0, 29.0, 'No profile on WordPress.org could be read.', true, true ),
		'the first one on record failed'                => array( '[amber] Needs a look', 5.0, 0, 'The list of mentors could not be read.', true, true ),
		'it failed, and none ended well for long'       => array( $long, 5.0, 53.0, 'It stopped before everyone was read.', true, true ),
		'none ended for just under 36 hours'            => array( '[green] Works', 35.9, 0, '', false, false ),
		'none ended for just over 36 hours'             => array( $long, 36.1, 0, '', true, false ),
		'none on record yet, since the update today'    => array( 'No run on record yet', 0, 0, '', false, false ),
		'none on record, two days after the update'     => array( $long, 0, 0, '', true, false ),
		'switched on again today after a week off'      => array( 'Waiting for its next run', 170.0, 0, '', false, false ),
		'nothing kept at all'                           => array( 'No run on record yet', 0, 0, '', false, false ),
		'the first one is at work'                      => array( 'Started, not ended yet', 1.0, 0, '', false, false ),
		'one at work, the last one ended well'          => array( 'Started, not ended yet', 1.0, 0, '', false, false ),
		'one at work, the last one failed'              => array( $long, 25.0, 49.0, 'The list of mentors could not be read.', true, true ),
		'the last one died after everyone was read'     => array( '[amber] Needs a look', 7.0, 30.0, 'It ended with an error.', true, true ),
		'most profiles gave no answer'                  => array( '[amber] Needs a look', 5.0, 0, 'Most profiles on WordPress.org could not be read.', true, true ),
		'a word for why that this version does not have' => array( '[amber] Needs a look', 5.0, 0, 'It ended with an error.', true, true ),
	) );
ck( 'the row is named for what it is, tells when the next one is, and leads to the checker\'s page', array( rows_now()['mentors']['name'], rows_now()['mentors']['sub'], rows_now()['mentors']['next'], rows_now()['mentors']['href'] ), array( 'Daily mentor check', '', 9000, 'https://example.test/admin/?wpcpm_view=mentor-status-checker' ) );

WPCPM_Mentor_Checker::$on           = false;
WPCPM_Mentor_Checker_Runner::$next  = 0;
WPCPM_Mentor_Checker_Runner::$daily = $cases['it failed, and none ended well for long'];
$row                                = rows_now()['mentors'];
ck( 'switched off is no fault, whatever its last run left: when that was stays, and no error', array( state_of_row( $row ), $row['last'], $row['ok'], $row['next'], $row['error'], looks_now() ), array( 'Switched off', $hours( 5 ), 0, 0, '', array( 'provider' => false, 'mentors' => false, 'failed' => false, 'events' => false ) ) );

echo "=== The community events ===\n";

ck( 'switched off they have no row, and nothing of them is read', array( array_keys( WPCPM_Site_Checks::read() ), array_keys( rows_now() ) ), array( array( 'provider', 'mentors' ), array( 'provider', 'mentors' ) ) );
WPCPM_Community_Events::$on = true;
$land   = static function ( $name, $at, $failed = false, $late = false ) { return array( 'name' => $name, 'at' => $at, 'failed' => $failed, 'late' => $late, 'count' => 3 ); };
$events = array(
	'not read yet'                        => array( 'since' => 100, 'tried' => 0, 'late' => false, 'stopped' => false, 'countries' => array(), 'camps' => $land( 'WordCamps', 700 ), 'groups' => $land( 'WordPress groups', 250 ) ),
	'all read'                            => array( 'since' => 100, 'tried' => 700, 'late' => false, 'stopped' => false, 'countries' => array( $land( 'Example Land', 700 ), $land( 'Other Land', 700 ) ), 'camps' => $land( 'WordCamps', 700 ), 'groups' => $land( 'WordPress groups', 250 ) ),
	'no country has a current student'    => array( 'since' => 100, 'tried' => 700, 'late' => false, 'stopped' => false, 'countries' => array(), 'camps' => $land( 'WordCamps', 700 ), 'groups' => $land( 'WordPress groups', 250 ) ),
	'one gave no answer this time'        => array( 'since' => 100, 'tried' => 700, 'late' => false, 'stopped' => false, 'countries' => array( $land( 'Example Land', 400, true ), $land( 'Other Land', 700 ) ), 'camps' => $land( 'WordCamps', 700 ), 'groups' => $land( 'WordPress groups', 250 ) ),
	'one gave none for two days'          => array( 'since' => 100, 'tried' => 700, 'late' => true, 'stopped' => false, 'countries' => array( $land( 'Example Land', 300, true, true ), $land( 'Other Land', 700 ) ), 'camps' => $land( 'WordCamps', 700 ), 'groups' => $land( 'WordPress groups', 250 ) ),
	'two gave none, one of them never'    => array( 'since' => 100, 'tried' => 700, 'late' => true, 'stopped' => false, 'countries' => array( $land( 'Example Land', 300, true, true ), $land( 'Other Land', 0, true, true ) ), 'camps' => $land( 'WordCamps', 700 ), 'groups' => $land( 'WordPress groups', 250 ) ),
	'the list of WordCamps gave none'      => array( 'since' => 100, 'tried' => 700, 'late' => false, 'stopped' => false, 'countries' => array( $land( 'Example Land', 700 ) ), 'camps' => $land( 'WordCamps', 400, true ), 'groups' => $land( 'WordPress groups', 250 ) ),
	'neither list gave one'                => array( 'since' => 100, 'tried' => 700, 'late' => false, 'stopped' => false, 'countries' => array( $land( 'Example Land', 300, true ) ), 'camps' => $land( 'WordCamps', 400, true ), 'groups' => $land( 'WordPress groups', 250 ) ),
	'the service is down, and a reading stops after three' => array( 'since' => 100, 'tried' => 700, 'late' => true, 'stopped' => false, 'countries' => array( $land( 'Example Land', 300, true, true ), $land( 'Other Land', 300, true, true ), $land( 'Third Land', 300, true, true ), $land( 'Fourth Land', 200, false, true ), $land( 'Fifth Land', 300, false, true ) ), 'camps' => $land( 'WordCamps', 700 ), 'groups' => $land( 'WordPress groups', 250 ) ),
	'the groups gave none'                 => array( 'since' => 100, 'tried' => 700, 'late' => false, 'stopped' => false, 'countries' => array( $land( 'Example Land', 700 ) ), 'camps' => $land( 'WordCamps', 700 ), 'groups' => $land( 'WordPress groups', 450, true ) ),
	'nor for two days, and WordCamps none' => array( 'since' => 100, 'tried' => 700, 'late' => true, 'stopped' => false, 'countries' => array(), 'camps' => $land( 'WordCamps', 400, true ), 'groups' => $land( 'WordPress groups', 300, true, true ) ),
	'the readings stopped two days ago'   => array( 'since' => 100, 'tried' => 200, 'late' => true, 'stopped' => true, 'countries' => array( $land( 'Example Land', 200, false, true ) ), 'camps' => $land( 'WordCamps', 700 ), 'groups' => $land( 'WordPress groups', 250 ) ),
	'switched on, and never read'         => array( 'since' => 100, 'tried' => 0, 'late' => true, 'stopped' => true, 'countries' => array(), 'camps' => $land( 'WordCamps', 0, false, true ), 'groups' => $land( 'WordPress groups', 0, false, true ) ),
);
$said = array();
foreach ( $events as $what => $record ) {
	WPCPM_Community_Events::$record = $record;
	$row                            = rows_now()['events'];
	$said[ $what ]                  = array( state_of_row( $row ), $row['last'], $row['ok'], $row['error'], looks_now()['events'] );
}
ck( 'how the last reading went: when, which country gave no good answer, and a look only after two days', $said, array(
	'not read yet'                      => array( 'Not read yet', 0, 0, '', false ),
	'all read'                          => array( '[green] Works', 700, 0, '', false ),
	'no country has a current student'  => array( '[green] Works', 700, 0, '', false ),
	'one gave no answer this time'      => array( 'Tries again at its next run', 700, 400, 'No good answer for Example Land.', false ),
	'one gave none for two days'        => array( '[amber] Needs a look No good answer for 2 days.', 700, 300, 'No good answer for Example Land.', true ),
	'two gave none, one of them never'  => array( '[amber] Needs a look No good answer for 2 days.', 700, 0, 'No good answer for 2 lists.', true ),
	'the list of WordCamps gave none'   => array( 'Tries again at its next run', 700, 400, 'No good answer for WordCamps.', false ),
	'neither list gave one'             => array( 'Tries again at its next run', 700, 300, 'No good answer for 2 lists.', false ),
	'the service is down, and a reading stops after three' => array( '[amber] Needs a look No good answer for 2 days.', 700, 200, 'No good answer for 5 lists.', true ),
	'the groups gave none'              => array( 'Tries again at its next run', 700, 450, 'No good answer for WordPress groups.', false ),
	'nor for two days, and WordCamps none' => array( '[amber] Needs a look No good answer for 2 days.', 700, 300, 'No good answer for 2 lists.', true ),
	'the readings stopped two days ago' => array( '[amber] Needs a look No reading for 2 days.', 200, 200, 'No good answer for Example Land.', true ),
	'switched on, and never read'       => array( '[amber] Needs a look No reading for 2 days.', 0, 0, '', true ),
) );
ck( 'the row is named as its card in Settings, tells when the next one is, and leads to that card', array( $row['name'], $row['sub'], $row['next'], $row['href'] ), array( 'WordPress community events', '', 9500, 'https://example.test/admin/?wpcpm_view=settings#community-events' ) );
WPCPM_Community_Events::$on = false;

echo "=== Nothing read ===\n";

ck( 'a reader that was given no checks is told of no fault, and draws no row', array( WPCPM_Site_Checks::looks( array() ), WPCPM_Site_Checks::rows( array() ) ), array( array( 'provider' => false, 'mentors' => false, 'failed' => false, 'events' => false ), array() ) );

$main      = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' );
$uninstall = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'uninstall.php' );
ck( 'the class is loaded by the plugin and by uninstall.php', array( substr_count( $main, 'includes/modules/class-wpcpm-site-checks.php' ), substr_count( $uninstall, 'includes/modules/class-wpcpm-site-checks.php' ) ), array( 1, 1 ) );

echo 0 === $fail ? "\nALL PASS ($pass checks)\n" : "\n$fail FAILURE(S)\n";
exit( 0 === $fail ? 0 : 1 );
