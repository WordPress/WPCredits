<?php
/**
 * The lines of Overview's group Keep an eye on (1.123.148): one sentence for each thing that needs a look, with its number
 * and one link to the page that holds the list.
 *
 * - What has nothing to say has no line, and neither has a part of the site that is off.
 * - A line carries the anchor its card had on the page these cards were on, so an old email's link lands on it.
 * - What is red stands first, the others in their order.
 * - Each link names what it opens, and a line with no page to open has none.
 * - With an Administrator or a country chosen only the quiet students are said, as the choice leaves them.
 *
 * What a line reads is this file's; the parts that draw it are the real ones.
 *
 * Run from the plugin root:  php bin/test-overview-lines.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

function __( $s, $d = null ) { return $s; }
function _n( $one, $many, $n, $d = null ) { return 1 === (int) $n ? $one : $many; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return str_replace( '&', '&#038;', (string) $s ); }
function number_format_i18n( $n ) { return number_format( (float) $n ); }
function is_admin() { return false; }
function add_query_arg( $args, $url ) {
	foreach ( $args as $name => $value ) {
		$url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . $name . '=' . $value;
	}
	return $url;
}

final class WPCPM_Work_Filter {
	public static function chosen( array $asked ): bool { return '' !== $asked['admin'] . $asked['country']; }
	public static function args( array $asked ): array { return array_filter( array( 'wpcpm_work_admin' => $asked['admin'], 'wpcpm_work_country' => $asked['country'] ) ); }
}
final class WPCPM_Administrators_Dashboard {
	const VIEW_STUDENTS_QUIET = 'students-quiet';
	public static $has_page = true;
	public static function view_url( $view ) { return self::$has_page ? 'https://example.org/admin/?wpcpm_view=' . $view : ''; }
	public static function card_url( $card, $item = '' ) { return 'https://example.org/admin/?wpcpm_view=of-' . $card . '#wpcpm-' . $card; }
}
$GLOBALS['moved'] = true;
final class WPCPM_Admin_Redirects {
	public static function sponsors_moved() { return $GLOBALS['moved']; }
	public static function sponsors( $tab = '' ) { return $GLOBALS['moved'] ? 'https://example.org/admin/?wpcpm_view=sponsor-' . $tab : 'https://example.org/wp-admin/admin.php?page=wpcpm-sponsors&tab=' . $tab; }
}
final class WPCPM_Cohort_Timeline_View {
	public static function url() { return 'https://example.org/admin/?wpcpm_view=cohort-timeline'; }
	public static function month_long( $key ) { return array( '2027-03' => 'March 2027' )[ $key ]; }
}
// What the health card makes of the runs, as the cards class answers it: the suite of that class holds the answers.
final class WPCPM_Administrators_Cards {
	public static function quiet_real( array $snapshot ) { return count( array_filter( $snapshot['rows'] ?? array(), static function ( $row ) { return empty( $row['test'] ); } ) ); }
	public static function health_title() { return 'Scheduled tasks and health'; }
	public static function health_look( array $health ) { return $health + array( 'tasks' => 0, 'state' => 'The Institutions check ran in the last six hours', 'online' => false, 'storage' => false, 'failed' => false, 'provider' => false ); }
}
require_once __DIR__ . '/../includes/modules/class-wpcpm-emails-codes-card.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-move-card.php';
// The list keeps no number of days: the sentence asks for the one that is set.
final class WPCPM_Student_Flags {
	public static function threshold() { return 30; }
}
final class WPCPM_Test_Institutions {
	public static function count_real_accounts( array $users ) { return count( array_diff( $users, array( 900 ) ) ); }
}

$fail = 0;
function ck( $label, $actual, $expected ) {
	global $fail;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		echo '       expected: ' . json_encode( $expected, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n       actual:   " . json_encode( $actual, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
	}
}

require_once dirname( __DIR__ ) . '/includes/class-wpcpm-ui.php';
require_once dirname( __DIR__ ) . '/includes/class-wpcpm-list-state.php';
$file = dirname( __DIR__ ) . '/includes/modules/class-wpcpm-overview-lines.php';
if ( is_file( $file ) ) {
	require_once $file;
}
if ( ! class_exists( 'WPCPM_Overview_Lines' ) ) {
	echo "FAIL the class WPCPM_Overview_Lines is not there\n1 FAILURE(S)\n";
	exit( 1 );
}

$nobody = array( 'admin' => '', 'country' => '' );
/** The one line some data has: its key, sentence, link, link's words and tag; null for none. */
function line( array $data, ?array $asked = null ) {
	global $nobody;
	$lines = WPCPM_Overview_Lines::lines( $data, $asked ?? $nobody );
	return count( $lines ) > 1 ? 'more than one line' : ( $lines[0] ?? null );
}
function words( array $data ) { return line( $data )['words'] ?? null; }
function rows( int $n, array $row = array( 'id' => 1 ) ) { return array_fill( 0, $n, $row ); }

/* Nothing to say. */
ck( 'a page with nothing read has no line', WPCPM_Overview_Lines::lines( array(), $nobody ), array() );
ck( 'and neither has one where every part is off, or holds nothing', WPCPM_Overview_Lines::lines( array( 'quiet_students' => array(), 'cohort_timeline' => array(), 'offers_low' => array(), 'interests' => array(), 'tiers_ending' => array(), 'health' => array(), 'locked' => array(), 'emails_codes' => array() ), $nobody ), array() );
ck( 'no line draws no list', WPCPM_Overview_Lines::render( array() ), '' );

/* The quiet students. */
$quiet = static function ( int $n, int $tests = 0 ) {
	return array( 'quiet_students' => array( 'at' => 1790000000, 'rows' => array_merge( rows( $n, array( 'user_id' => 5 ) ), rows( $tests, array( 'user_id' => 6, 'test' => true ) ) ) ) );
};
ck( 'no quiet student is no line, and a test school\'s student is not counted', array( line( $quiet( 0 ) ), line( $quiet( 0, 2 ) ) ), array( null, null ) );
ck( 'one quiet student', line( $quiet( 1, 1 ) ), array( 'key' => 'quiet-students', 'id' => 'wpcpm-quiet-students', 'words' => '1 student has been quiet for 30 days or more.', 'href' => 'https://example.org/admin/?wpcpm_view=students-quiet', 'link' => 'Open Students gone quiet', 'context' => '', 'tag' => null ) );
ck( 'and many, with the number as the site writes numbers', words( $quiet( 1200 ) ), '1,200 students have been quiet for 30 days or more.' );
ck( 'a list that was not made yet says nothing', line( array( 'quiet_students' => array( 'at' => 0, 'rows' => array() ) ) ), null );

/* The cohorts. */
$cohorts = static function ( array $summary ) {
	return array( 'cohort_timeline' => array( 'read' => 1, 'months' => array( '2027-03' => array() ), 'summary' => $summary + array( 'first_short' => '', 'first_tight' => '', 'recruit' => 0, 'recruit_confirmed' => 0 ) ) );
};
ck( 'mentors who cover every month are no line', line( $cohorts( array() ) ), null );
ck( 'a month that is only tight is one, as early as the timeline knows it, so there is time to find somebody; the sentence says it is about mentors, as the timeline\'s heading does there', line( $cohorts( array( 'first_tight' => '2027-03' ) ) ), array( 'key' => 'cohort-timeline', 'id' => 'wpcpm-cohort-timeline', 'words' => "Mentors run out of places from March\u{00A0}2027 if the registrations in review are placed.", 'href' => 'https://example.org/admin/?wpcpm_view=cohort-timeline', 'link' => 'Open Cohort timeline', 'context' => '', 'tag' => null ) );
ck( 'never both: with a short month the line says the shortage, though an earlier month is tight', array_column( WPCPM_Overview_Lines::lines( $cohorts( array( 'first_tight' => '2027-01', 'first_short' => '2027-03', 'recruit' => 2 ) ), array() ), 'words' ), array( "Mentors run out of places from March\u{00A0}2027: 2 more mentors are needed." ) );
ck( 'one more mentor', line( $cohorts( array( 'first_short' => '2027-03', 'recruit' => 1 ) ) ), array( 'key' => 'cohort-timeline', 'id' => 'wpcpm-cohort-timeline', 'words' => "Mentors run out of places from March\u{00A0}2027: 1 more mentor is needed.", 'href' => 'https://example.org/admin/?wpcpm_view=cohort-timeline', 'link' => 'Open Cohort timeline', 'context' => '', 'tag' => null ) );
ck( 'many more, and the number is the one under Mentors to recruit on the timeline, the registrations in review among the students', words( $cohorts( array( 'first_short' => '2027-03', 'recruit_confirmed' => 7, 'recruit' => 12 ) ) ), "Mentors run out of places from March\u{00A0}2027: 12 more mentors are needed." );
ck( 'one month alone is said of that month', array( words( $cohorts( array( 'first_short' => '2027-03', 'short_months' => 1, 'recruit' => 4 ) ) ), words( $cohorts( array( 'first_tight' => '2027-03', 'tight_months' => 1 ) ) ) ), array( "In March\u{00A0}2027 there are more students than mentor places: 4 more mentors are needed.", "In March\u{00A0}2027 there are more students than mentor places if the registrations in review are placed." ) );
ck( 'a short month always asks for one, as the timeline says it', words( $cohorts( array( 'first_short' => '2027-03' ) ) ), "Mentors run out of places from March\u{00A0}2027: 1 more mentor is needed." );
ck( 'a roster that was never read says nothing, short or tight', array( line( array( 'cohort_timeline' => array( 'read' => 0, 'months' => array( '2027-03' => array() ), 'summary' => array( 'first_short' => '2027-03', 'first_tight' => '', 'recruit_confirmed' => 3 ) ) ) ), line( array( 'cohort_timeline' => array( 'read' => 0, 'months' => array( '2027-03' => array() ), 'summary' => array( 'first_short' => '', 'first_tight' => '2027-03', 'recruit_confirmed' => 0 ) ) ) ) ), array( null, null ) );

/* The sponsors' three. */
ck( 'one offer', line( array( 'offers_low' => rows( 1 ) ) ), array( 'key' => 'offers-low', 'id' => 'wpcpm-offers-low', 'words' => '1 offer is running low on codes.', 'href' => 'https://example.org/admin/?wpcpm_view=sponsor-offers', 'link' => 'Open Offers and codes', 'context' => '', 'tag' => null ) );
ck( 'many offers', words( array( 'offers_low' => rows( 3 ) ) ), '3 offers are running low on codes.' );
ck( 'one interest', line( array( 'interests' => rows( 1 ) ) ), array( 'key' => 'interests', 'id' => 'wpcpm-interests', 'words' => '1 new interest came from a sponsor in the last 30 days.', 'href' => 'https://example.org/admin/?wpcpm_view=of-interests#wpcpm-interests', 'link' => 'Open New interests', 'context' => '', 'tag' => null ) );
ck( 'many interests', words( array( 'interests' => rows( 4 ) ) ), '4 new interests came from sponsors in the last 30 days.' );
ck( 'one term', line( array( 'tiers_ending' => rows( 1 ) ) ), array( 'key' => 'tiers-ending', 'id' => 'wpcpm-tiers-ending', 'words' => '1 sponsor term ends within 60 days.', 'href' => 'https://example.org/admin/?wpcpm_view=of-tiers-ending#wpcpm-tiers-ending', 'link' => 'Open Sponsor terms ending', 'context' => '', 'tag' => null ) );
ck( 'many terms', words( array( 'tiers_ending' => rows( 2 ) ) ), '2 sponsor terms end within 60 days.' );
$GLOBALS['moved'] = false;
ck( 'until the Sponsors screen has moved, each of the three opens its tab there', array_map( static function ( $line ) { return array( $line['href'], $line['link'], $line['context'] ); }, WPCPM_Overview_Lines::lines( array( 'offers_low' => rows( 1 ), 'interests' => rows( 1 ), 'tiers_ending' => rows( 1 ) ), $nobody ) ), array(
	array( 'https://example.org/wp-admin/admin.php?page=wpcpm-sponsors&tab=offers', 'Open on the Sponsors screen', 'for Offers running low' ),
	array( 'https://example.org/wp-admin/admin.php?page=wpcpm-sponsors&tab=interests', 'Open on the Sponsors screen', 'for New interests' ),
	array( 'https://example.org/wp-admin/admin.php?page=wpcpm-sponsors&tab=sponsors', 'Open on the Sponsors screen', 'for Sponsor terms ending' ),
) );
$GLOBALS['moved'] = true;

/* Scheduled tasks and health. */
ck( 'tasks that ran, no locked account and the online list on are no line', line( array( 'health' => array( 'tasks' => 0 ), 'locked' => array() ) ), null );
ck( 'a task that needs a look, in the words of the card, and in an amber tag that its last run failed', line( array( 'health' => array( 'tasks' => 1, 'state' => '1 scheduled task needs a look', 'failed' => true ), 'locked' => array() ) ), array( 'key' => 'health', 'id' => 'wpcpm-health', 'words' => '1 scheduled task needs a look.', 'href' => 'https://example.org/admin/?wpcpm_view=of-health#wpcpm-health', 'link' => 'Open Scheduled tasks and health', 'context' => '', 'tag' => array( 'words' => 'Last run failed', 'tone' => 'amber' ) ) );
ck( 'a task that is only late has no tag', line( array( 'health' => array( 'tasks' => 2, 'state' => '2 scheduled tasks need a look' ) ) )['tag'], null );
ck( 'one locked account, one of a test school not counted', words( array( 'health' => array(), 'locked' => array( 41, 900 ) ) ), '1 institution account is locked until tomorrow.' );
ck( 'many locked accounts, and no tag: the lock is a rule that worked', array( line( array( 'locked' => array( 41, 42, 43 ) ) )['words'], line( array( 'locked' => array( 41, 42, 43 ) ) )['tag'], line( array( 'locked' => array( 900 ) ) ) ), array( '3 institution accounts are locked until tomorrow.', null, null ) );
ck( 'an AI provider that does not answer, and what that means for the people who ask', array_intersect_key( line( array( 'health' => array( 'provider' => true ) ) ) ?? array(), array( 'words' => 1, 'tag' => 1, 'href' => 1 ) ), array( 'words' => 'No AI provider answers, so Need help? gives no written answers.', 'href' => 'https://example.org/admin/?wpcpm_view=of-health#wpcpm-health', 'tag' => array( 'words' => 'AI not answering', 'tone' => 'amber' ) ) );
ck( 'beside a task that failed both are said, and the tag is the provider\'s', array_intersect_key( line( array( 'health' => array( 'tasks' => 1, 'state' => '1 scheduled task needs a look', 'failed' => true, 'provider' => true ) ) ) ?? array(), array( 'words' => 1, 'tag' => 1 ) ), array( 'words' => '1 scheduled task needs a look. No AI provider answers, so Need help? gives no written answers.', 'tag' => array( 'words' => 'AI not answering', 'tone' => 'amber' ) ) );
ck( 'the list of who is online that is off', array_intersect_key( line( array( 'health' => array( 'online' => true ) ) ), array( 'words' => 1, 'tag' => 1 ) ), array( 'words' => 'Administrators cannot see who is online, or who else has a record open.', 'tag' => array( 'words' => 'Online list is off', 'tone' => 'amber' ) ) );
ck( 'a storage test that failed is said first of the tags', array_intersect_key( line( array( 'health' => array( 'tasks' => 1, 'state' => '1 scheduled task needs a look', 'failed' => true, 'online' => true, 'storage' => true ), 'locked' => array( 41 ) ) ), array( 'words' => 1, 'tag' => 1 ) ), array( 'words' => '1 scheduled task needs a look. 1 institution account is locked until tomorrow. Administrators cannot see who is online, or who else has a record open. Stored agreements can be downloaded until the web host blocks their folder.', 'tag' => array( 'words' => 'Storage test failed', 'tone' => 'red' ) ) );

/* Emails and codes to check. */
$mails = static function ( int $owed, int $unsent, int $codes ) { return array( 'emails_codes' => array( 'owed' => $owed, 'unsent' => $unsent, 'codes' => $codes ) ); };
ck( 'nothing owed, unsent or different is no line', line( $mails( 0, 0, 0 ) ), null );
ck( 'one of each, on the anchor of the card the three lists were in', line( $mails( 1, 1, 1 ) ), array( 'key' => 'emails-codes', 'id' => 'wpcpm-people-move', 'words' => '1 welcome email may still be owed. 1 email is not recorded as sent. 1 certificate code differs from the one kept.', 'href' => 'https://example.org/admin/?wpcpm_view=of-emails-codes#wpcpm-emails-codes', 'link' => 'Open Emails and codes to check', 'context' => '', 'tag' => null ) );
ck( 'many, and only what there is', array( words( $mails( 2, 0, 0 ) ), words( $mails( 0, 3, 0 ) ), words( $mails( 0, 0, 4 ) ) ), array( '2 welcome emails may still be owed.', '3 emails are not recorded as sent.', '4 certificate codes differ from the ones kept.' ) );

/* The freeze of the record for the move. */
$freeze = array( 'frozen' => 'The record is frozen for the move since Monday 28 December, 00:05 UTC, until Monday 28 December, 02:00 UTC.' );
ck( 'the record frozen for the move, in the words of the card on Site checks and with its tag, on the anchor its card had', line( $freeze ), array( 'key' => 'people-move', 'id' => 'wpcpm-people-move', 'words' => $freeze['frozen'], 'href' => 'https://example.org/admin/?wpcpm_view=of-people-move#wpcpm-people-move', 'link' => 'Open Students and mentors move', 'context' => '', 'tag' => array( 'words' => 'Frozen', 'tone' => 'amber' ) ) );
ck( 'no freeze is no line', line( array( 'frozen' => '' ) ), null );
ck( 'beside it the emails and codes have an anchor of their own, so no two lines share one', array_column( WPCPM_Overview_Lines::lines( $freeze + $mails( 1, 0, 0 ), $nobody ), 'id' ), array( 'wpcpm-people-move', 'wpcpm-emails-codes' ) );

/* All of them, and a choice. */
$all = $quiet( 3 ) + $cohorts( array( 'first_short' => '2027-03', 'recruit' => 2 ) ) + array( 'offers_low' => rows( 1 ), 'interests' => rows( 1 ), 'tiers_ending' => rows( 1 ), 'health' => array( 'tasks' => 1, 'state' => '1 scheduled task needs a look' ) ) + $mails( 1, 0, 0 );
$lines = WPCPM_Overview_Lines::lines( $all, $nobody );
ck( 'the lines in their order: students, mentors, sponsors, the site itself', array_column( $lines, 'key' ), array( 'quiet-students', 'cohort-timeline', 'offers-low', 'interests', 'tiers-ending', 'health', 'emails-codes' ) );
ck( 'what is red stands first, and the rest keep their order: a failed storage test over everything, a task whose last run failed where it was', array(
	array_column( WPCPM_Overview_Lines::lines( array( 'health' => array( 'tasks' => 1, 'state' => '1 scheduled task needs a look', 'storage' => true ) ) + $all, $nobody ), 'key' ),
	array_column( WPCPM_Overview_Lines::lines( array( 'health' => array( 'tasks' => 1, 'state' => '1 scheduled task needs a look', 'failed' => true ) ) + $all + $freeze, $nobody ), 'key' ),
), array(
	array( 'health', 'quiet-students', 'cohort-timeline', 'offers-low', 'interests', 'tiers-ending', 'emails-codes' ),
	array( 'quiet-students', 'cohort-timeline', 'offers-low', 'interests', 'tiers-ending', 'people-move', 'health', 'emails-codes' ),
) );
ck( 'six of them are about no Administrator and no country', WPCPM_Overview_Lines::elsewhere( $lines ), 6 );
$seven = array( 'admin' => '7', 'country' => 'Côte & Example' );
ck( 'with an Administrator and a country chosen only the quiet students are said, and the link asks for the same choice', array( array_column( WPCPM_Overview_Lines::lines( $all, $seven ), 'key' ), line( $all, $seven )['href'] ), array( array( 'quiet-students' ), 'https://example.org/admin/?wpcpm_view=students-quiet&wpcpm_work_admin=7&wpcpm_work_country=C%C3%B4te%20%26%20Example' ) );
WPCPM_Administrators_Dashboard::$has_page = false;
ck( 'and where the dashboard has no page of its own there is no address, with a choice made or without: a query alone would open the page somebody is on', array( line( $quiet( 3 ), $seven )['href'], line( $quiet( 3 ), $nobody )['href'] ), array( '', '' ) );
WPCPM_Administrators_Dashboard::$has_page = true;
ck( 'a choice that holds no quiet student has no line', WPCPM_Overview_Lines::lines( array_merge( $all, $quiet( 0 ) ), $seven ), array() );

/* What is drawn. */
$drawn = WPCPM_Overview_Lines::render( $lines );
ck( 'a list of rows, one a line, each with its old card\'s anchor', array( substr_count( $drawn, '<li class="wpcpm-ui-list__row"' ), preg_match_all( '/<li class="wpcpm-ui-list__row" id="([a-z-]+)">/', $drawn, $ids ) ? $ids[1] : array() ), array( 7, array( 'wpcpm-quiet-students', 'wpcpm-cohort-timeline', 'wpcpm-offers-low', 'wpcpm-interests', 'wpcpm-tiers-ending', 'wpcpm-health', 'wpcpm-people-move' ) ) );
ck( 'a line is a sentence with one link: no card, no fold, no table', array( substr_count( $drawn, '<a ' ), preg_match( '/<(details|table|section|h[1-6])/', $drawn ) ), array( 7, 0 ) );
ck( 'each link names what it opens, so no two read alike and none needs words for a screen reader alone', array( preg_match_all( '#<a [^>]*>([^<]*)</a>#', $drawn, $links ) ? $links[1] : array(), substr_count( $drawn, 'screen-reader-text' ) ), array( array( 'Open Students gone quiet', 'Open Cohort timeline', 'Open Offers and codes', 'Open New interests', 'Open Sponsor terms ending', 'Open Scheduled tasks and health', 'Open Emails and codes to check' ), 0 ) );
$nowhere = WPCPM_Overview_Lines::render( array_map( static function ( $one ) { return array( 'href' => '' ) + $one; }, $lines ) );
ck( 'where the page has no address of its own a line is its sentence alone: no empty link, and no button that sends nothing', array( substr_count( $nowhere, '<li ' ), substr_count( $nowhere, '<a ' ), substr_count( $nowhere, '<button' ), substr_count( $nowhere, 'Open ' ) ), array( 7, 0, 0, 0 ) );
ck( 'the tag stands beside its sentence', substr_count( WPCPM_Overview_Lines::render( WPCPM_Overview_Lines::lines( array( 'health' => array( 'online' => true ) ), $nobody ) ), '</span><span class="wpcpm-status wpcpm-status--amber">Online list is off</span>' ), 1 );
ck( 'no sentence holds a dash of a machine, and none names a page that is gone', preg_match( '/[\x{2013}\x{2014}]|\bWatch\b/u', $drawn ), 0 );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
