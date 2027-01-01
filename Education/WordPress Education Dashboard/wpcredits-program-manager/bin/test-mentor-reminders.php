<?php
/**
 * The reminders to selected applicants who have not completed the mentors' course.
 *
 * - **At most two emails**: one 14 days after the days of the application started, one 14 days before it closes, each once.
 *   A new selection starts the days again, and the two emails with them.
 * - **Nobody gets both within 14 days**: past both days, or with few days set, only the second goes.
 * - **Only while it is true**: the application is still selected, the course link is set, and the daily check of these days
 *   found that the course does not show.
 * - **At most 20 a day**, those that close soonest first, and the count beside the switch is the same list.
 * - **Each email is a row of the history**, and an email that did not go leaves none.
 *
 * The applications, their history, the lock and the templates are the plugin's own; the mail layer is a stand-in.
 *
 * Run: php bin/test-mentor-reminders.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/mentor-applications-world.php';

/** When the switch turned the setting on, for the applications the import brought. */
if ( ! class_exists( 'WPCPM_People_Switch' ) ) {
	final class WPCPM_People_Switch {
		public static function switched_at(): int { return (int) ( $GLOBALS['switched_at'] ?? 0 ); }
	}
}

class_alias( 'WPCPM_Mentor_Reminders', 'Reminders' );

const COURSE  = 'mentor-course-reminder';
const CLOSING = 'mentor-closing-reminder';

/** A moment: a day at ten in the morning, UTC. */
function at( $day ) { return (int) strtotime( $day . ( 10 === strlen( $day ) ? ' 10:00:00' : '' ) . ' UTC' ); }
/** A clean site with the reminders on, and nothing else of it changed. */
function on( array $settings = array() ) {
	here();
	$GLOBALS['built']       = array();
	$GLOBALS['switched_at'] = 0;
	unset( $GLOBALS['while_mailing'], $GLOBALS['mail_format'], $GLOBALS['copy_dropped'], $GLOBALS['loaded_options'] );
	$GLOBALS['settings'] = array_merge( $GLOBALS['settings'], array( 'mentor_course_reminders' => true, 'checker_cron_enabled' => true ), $settings );
}
/** An application selected on a day. */
function chosen( $name, $day, array $more = array() ) { return applied( $name, 'selected', '2026-11-01', $day, $more ); }
/**
 * While the first email goes, another request writes: to the tables alone, so this request goes on with the copies it has
 * until it drops them, as it does on a site.
 *
 * @param callable $write What it writes, as this request would.
 */
function meanwhile( callable $write ) {
	$GLOBALS['while_mailing'] = static function () use ( $write ) {
		unset( $GLOBALS['while_mailing'] );
		$copies = array( $GLOBALS['settings'], $GLOBALS['pmeta'] );
		$write();
		$tables                                       = array( $GLOBALS['settings'], $GLOBALS['pmeta'] );
		list( $GLOBALS['settings'], $GLOBALS['pmeta'] ) = $copies;
		$GLOBALS['copy_dropped']                      = static function ( $key, $group ) use ( $tables ) {
			// The settings are in the list of options loaded at the start, where the site loads them with it.
			if ( 'options' === $group && ( isset( $GLOBALS['loaded_options'] ) ? 'alloptions' : WPCPM_Settings::OPT_NAME ) === $key ) { $GLOBALS['settings'] = $tables[0]; }
			if ( 'post_meta' === $group && isset( $tables[1][ (int) $key ] ) ) { $GLOBALS['pmeta'][ (int) $key ] = $tables[1][ (int) $key ]; }
		};
	};
}
/** What the daily check found of an application, and when. */
function looked( $id, $day, $state = 'not_completed' ) { update_post_meta( $id, App::META_CHECKED, array( 'at' => at( $day ) - 3 * HOUR_IN_SECONDS, 'state' => $state, 'message' => '' ) ); }
/** One day of the site: the daily check looks at everybody selected, then the daily run reminds. The emails that went. */
function day( $day, $look = true ) {
	$GLOBALS['mail'] = array();
	foreach ( $look ? App::listed( array( 'selected' ) ) : array() as $post ) { looked( $post->ID, $day ); }
	Reminders::run( at( $day ) );
	return array_map( static function ( $one ) { return $one[0] . ' ' . (string) strstr( $one[1], '@', true ); }, $GLOBALS['mail'] );
}
/** Each day from one to another on which an email went, and which. */
function days( $from, $to ) {
	$out = array();
	for ( $at = at( $from ); $at <= at( $to ); $at += DAY_IN_SECONDS ) {
		$went = day( gmdate( 'Y-m-d', $at ) );
		if ( array() !== $went ) { $out[ gmdate( 'Y-m-d', $at ) ] = implode( ', ', $went ); }
	}
	return $out;
}
/** The reminders in an application's history: the day, the event, who, and the note. */
function reminded( $id ) {
	$out = array();
	foreach ( App::events( $id ) as $e ) {
		if ( in_array( $e['event'], array( App::EVENT_REMINDED, App::EVENT_REMINDED_CLOSING ), true ) ) { $out[] = array( gmdate( 'Y-m-d', $e['at'] ), $e['event'], $e['actor'], $e['note'] ); }
	}
	return $out;
}

echo "\n=== Two emails, each on its day ===\n";

on();
$casey = chosen( 'Casey', '2026-12-03' );
ck( 'selected on 3 December with 90 days: the first on 17 December, the second on 17 February, 14 days before 3 March, and nothing on any other day', days( '2026-12-03', '2027-03-10' ), array( '2026-12-17' => COURSE . ' casey', '2027-02-17' => CLOSING . ' casey' ) );
ck( 'the history has a row for each, by the site, with the day the email gave', reminded( $casey ), array(
	array( '2026-12-17', App::EVENT_REMINDED, 0, 'The email said that the application closes on 2027-03-03.' ),
	array( '2027-02-17', App::EVENT_REMINDED_CLOSING, 0, 'The email said that the application closes on 2027-03-03.' ),
) );
App::decide( $casey, 'lapsed', App::EVENT_LAPSED, 0, '', at( '2027-03-03' ) );
App::decide( $casey, 'selected', App::EVENT_SELECTED, 9, '', at( '2027-04-01' ) );
ck( 'selected again on 1 April, the days start again and the two emails with them', days( '2027-04-01', '2027-07-10' ), array( '2027-04-15' => COURSE . ' casey', '2027-06-16' => CLOSING . ' casey' ) );

on();
$GLOBALS['switched_at'] = at( '2026-12-28' );
$import                 = chosen( 'Casey', '2025-03-01' );
update_post_meta( $import, WPCPM_People_Move::META_IMPORTED, 'recMNT00000000001' );
ck( 'one the import brought has its days from the switch: 14 days after 28 December, and 14 before 28 March', days( '2026-12-28', '2027-03-27' ), array( '2027-01-11' => COURSE . ' casey', '2027-03-14' => CLOSING . ' casey' ) );
on();
$import = chosen( 'Casey', '2025-03-01' );
update_post_meta( $import, WPCPM_People_Move::META_IMPORTED, 'recMNT00000000001' );
ck( 'and one whose days have not started gets none, since there is no day to name', days( '2026-12-28', '2027-01-28' ), array() );

echo "\n=== Never both within 14 days ===\n";

on();
chosen( 'Casey', '2026-12-03' );
ck( 'past both days at once, only the second goes', days( '2027-02-20', '2027-03-10' ), array( '2027-02-20' => CLOSING . ' casey' ) );
on();
chosen( 'Casey', '2026-12-03' );
ck( 'ten days before the second, the first is left out and the second goes on its day', days( '2027-02-07', '2027-03-10' ), array( '2027-02-17' => CLOSING . ' casey' ) );
on();
chosen( 'Casey', '2026-12-03' );
ck( 'and 14 days before it, both go', days( '2027-02-03', '2027-03-10' ), array( '2027-02-03' => COURSE . ' casey', '2027-02-17' => CLOSING . ' casey' ) );
$set = array();
foreach ( array( 42, 41, 28, 14 ) as $days ) {
	on( array( 'mentor_lapse_days' => $days ) );
	chosen( 'Casey', '2026-12-03' );
	$set[ $days ] = days( '2026-12-03', '2027-02-01' );
}
ck( 'with 42 days set both go, and with fewer only the second, down to the 14 the setting allows', $set, array(
	42 => array( '2026-12-17' => COURSE . ' casey', '2026-12-31' => CLOSING . ' casey' ),
	41 => array( '2026-12-30' => CLOSING . ' casey' ),
	28 => array( '2026-12-17' => CLOSING . ' casey' ),
	14 => array( '2026-12-03' => CLOSING . ' casey' ),
) );
on();
$casey = chosen( 'Casey', '2026-12-03' );
$first = days( '2027-02-10', '2027-02-17' );
App::decide( $casey, 'lapsed', App::EVENT_WITHDRAWN, 9, '', at( '2027-02-18' ) );
App::decide( $casey, 'selected', App::EVENT_SELECTED, 9, '', at( '2027-02-19' ) );
$GLOBALS['settings']['mentor_lapse_days'] = 14;
ck( 'selected again two days after an email, with 14 days: the next waits until 14 days after that one', array( $first, days( '2027-02-19', '2027-03-10' ) ), array( array( '2027-02-17' => CLOSING . ' casey' ), array( '2027-03-03' => CLOSING . ' casey' ) ) );

echo "\n=== Never closed before the day an email gave ===\n";

/** When an application closes by its page, and the first day a run closes it, each day looked at first. */
function closes( $id, $from, $to ) {
	$named = wp_date( 'Y-m-d', App::closes_at( App::application( $id ) ) );
	for ( $at = at( $from ); $at <= at( $to ); $at += DAY_IN_SECONDS ) {
		looked( $id, gmdate( 'Y-m-d', $at ) );
		if ( App::lapse( $at ) > 0 ) { return array( $named, gmdate( 'Y-m-d', $at ) ); }
	}
	return array( $named, '' );
}
/** The day each email of the run gave, as its body has it. */
function days_given() { return array_map( static function ( $one ) { return 1 === preg_match( '#(?:open until|closes on) ([A-Z][a-z]+ \d+, \d{4})#', $one['body'], $m ) ? $m[1] : ''; }, $GLOBALS['built'] ); }
on();
$casey                                    = chosen( 'Casey', '2026-12-03' );
$first                                    = days( '2026-12-03', '2026-12-17' );
$GLOBALS['settings']['mentor_lapse_days'] = 30;
$second                                   = days( '2026-12-18', '2027-03-02' );
ck( 'the days cut to 30 after the first email: the second goes 14 days before the day the first gave, and gives the same', array( $first, $second, days_given() ), array( array( '2026-12-17' => COURSE . ' casey' ), array( '2027-02-17' => CLOSING . ' casey' ), array( 'March 3, 2027', 'March 3, 2027' ) ) );
ck( 'and the application closes on that day, by its page and by the run', closes( $casey, '2026-12-18', '2027-03-10' ), array( '2027-03-03', '2027-03-03' ) );
on();
$casey = chosen( 'Casey', '2026-12-03' );
days( '2026-12-17', '2027-02-17' );
$GLOBALS['settings']['mentor_lapse_days'] = 60;
ck( 'the days cut to 60 after the second: the same', closes( $casey, '2027-02-18', '2027-03-10' ), array( '2027-03-03', '2027-03-03' ) );
on();
$casey                                    = chosen( 'Casey', '2026-12-03' );
$first                                    = days( '2026-12-03', '2026-12-17' );
$GLOBALS['settings']['mentor_lapse_days'] = 120;
$second                                   = days( '2026-12-18', '2027-04-01' );
$later                                    = wp_date( 'Y-m-d', App::closes_at( App::application( $casey ) ) );
$GLOBALS['settings']['mentor_lapse_days'] = 90;
ck( 'more days move it later, the second email gives the later day, and fewer days after it do not take it back', array( $second, days_given(), $later, closes( $casey, '2027-03-01', '2027-04-10' ) ), array( array( '2027-03-19' => CLOSING . ' casey' ), array( 'March 3, 2027', 'April 2, 2027' ), '2027-04-02', array( '2027-04-02', '2027-04-02' ) ) );
on();
$casey                                    = chosen( 'Casey', '2026-12-03' );
$drew                                     = chosen( 'Drew', '2026-12-03' );
$GLOBALS['mail_fails']                    = true;
days( '2026-12-17', '2026-12-17' );
$GLOBALS['mail_fails']                    = false;
$GLOBALS['settings']['mentor_lapse_days'] = 30;
ck( 'an email that did not go gave no day: fewer days count at once, as for somebody never emailed', array( closes( $casey, '2026-12-18', '2027-01-10' ), closes( $drew, '2027-01-03', '2027-01-10' ) ), array( array( '2027-01-02', '2027-01-02' ), array( '2027-01-02', '2027-01-03' ) ) );
on();
$casey = chosen( 'Casey', '2026-12-03' );
days( '2026-12-17', '2026-12-17' );
App::decide( $casey, 'lapsed', App::EVENT_WITHDRAWN, 9, '', at( '2027-02-01' ) );
App::decide( $casey, 'selected', App::EVENT_SELECTED, 9, '', at( '2027-02-10' ) );
$again = array();
foreach ( array( 90, 14 ) as $days ) {
	$GLOBALS['settings']['mentor_lapse_days'] = $days;
	$again[ $days ]                           = wp_date( 'Y-m-d', App::closes_at( App::application( $casey ) ) );
}
ck( 'selected again it has its days from then, and with few of them the day the email gave still holds', $again, array( 90 => '2027-05-11', 14 => '2027-03-03' ) );

on();
$casey = chosen( 'Casey', '2026-12-03' );
ck( 'on the closing day and after it nobody gets one, also somebody who had none before and waits for the look of that day', array( days( '2027-03-03', '2027-03-06' ), App::state_of( App::application( $casey ) ) ), array( array(), 'selected' ) );
ck( 'while on the day before it the email still goes', day( '2027-03-02' ), array( CLOSING . ' casey' ) );

echo "\n=== Only to somebody of whom it is true ===\n";

on();
$casey = chosen( 'Casey', '2026-12-03' );
$drew  = chosen( 'Drew', '2026-12-03' );
App::decide( $casey, 'declined', App::EVENT_DECLINED, 9, '', at( '2026-12-10' ) );
App::decide( $drew, 'lapsed', App::EVENT_WITHDRAWN, 9, '', at( '2026-12-10' ) );
ck( 'an application no longer selected gets none', day( '2026-12-17' ), array() );
on();
chosen( 'Casey', '2026-12-03' );
$GLOBALS['settings']['mentor_course_link'] = ' ';
ck( 'none while the course link is empty', array( day( '2026-12-17' ), Reminders::today( at( '2026-12-17' ) ) ), array( array(), array() ) );
$GLOBALS['settings']['mentor_course_link'] = 'https://example.test/mentors-course/?invite=EXAMPLE-NOT-A-REAL-CODE';
$GLOBALS['settings']['checker_cron_enabled'] = false;
ck( 'and none while the daily check is off: nobody would know that the course shows', day( '2026-12-17' ), array() );
$GLOBALS['settings']['checker_cron_enabled'] = true;
ck( 'with both back, it goes', day( '2026-12-17' ), array( COURSE . ' casey' ) );
$found = array();
foreach ( array( 'completed', 'not_found', 'no_username', 'error' ) as $state ) {
	on();
	looked( chosen( 'Casey', '2026-12-03' ), '2026-12-17', $state );
	$found[ $state ] = day( '2026-12-17', false );
}
ck( 'none to somebody the check has found ready, nor while the profile could not be read: the email says that the course does not show on it', $found, array( 'completed' => array(), 'not_found' => array(), 'no_username' => array(), 'error' => array() ) );
on();
$casey = chosen( 'Casey', '2026-12-03' );
$never = day( '2026-12-17', false );
looked( $casey, '2026-12-14' );
$old = day( '2026-12-17', false );
looked( $casey, '2026-12-16' );
ck( 'nor before the check has looked, nor when it last looked three days ago; a look of yesterday is enough', array( $never, $old, day( '2026-12-17', false ) ), array( array(), array(), array( COURSE . ' casey' ) ) );
on();
$casey = chosen( 'Casey', '2026-12-02' );
$drew  = chosen( 'Drew', '2026-12-03' );
meanwhile( static function () use ( $drew ) { App::decide( $drew, 'declined', App::EVENT_DECLINED, 9, '', at( '2026-12-17' ) ); } );
ck( 'the state is read again before each email, from the table: one declined by somebody while the run was on gets none', array( day( '2026-12-17' ), reminded( $drew ) ), array( array( COURSE . ' casey' ), array() ) );
on();
$casey = chosen( 'Casey', '2026-12-02' );
$drew  = chosen( 'Drew', '2026-12-03' );
meanwhile( static function () use ( $drew ) { looked( $drew, '2026-12-17', 'completed' ); } );
ck( 'and so is what the check found', day( '2026-12-17' ), array( COURSE . ' casey' ) );
on();
$casey = chosen( 'Casey', '2026-12-02' );
$drew  = chosen( 'Drew', '2026-12-03' );
$other = chosen( 'Emery', '2026-12-02', array( 'fields' => array( 'email' => 'drew@example.test' ) ) );
meanwhile( static function () use ( $other ) { looked( $other, '2026-12-17', 'completed' ); } );
ck( 'of every application of the person', day( '2026-12-17' ), array( COURSE . ' casey' ) );
on();
$casey = chosen( 'Casey', '2026-12-03' );
$lock  = WPCPM_Lock::take( App::lock_name( $casey ), 600 );
$held  = day( '2026-12-17' );
WPCPM_Lock::release( App::lock_name( $casey ), $lock );
ck( 'an application somebody works on is left alone that day, and has its email the next', array( $held, day( '2026-12-18' ), false === get_option( App::lock_name( $casey ) ) ), array( array(), array( COURSE . ' casey' ), true ) );
on();
chosen( 'Casey', '2026-12-03', array( 'fields' => array( 'email' => 'no address' ) ) );
ck( 'an application with no address gets none', day( '2026-12-17' ), array() );

echo "\n=== One person, two applications ===\n";

on();
$early = chosen( 'Casey', '2026-12-03' );
$late  = chosen( 'Drew', '2026-12-10', array( 'fields' => array( 'email' => 'CASEY@example.test' ) ) );
ck( 'two selected applications of one address are one person: two emails in all, about the one that closes last', array( days( '2026-12-03', '2027-03-12' ), count( reminded( $early ) ), count( reminded( $late ) ) ), array( array( '2026-12-24' => COURSE . ' CASEY', '2027-02-24' => CLOSING . ' CASEY' ), 0, 2 ) );
on();
$early = chosen( 'Casey', '2026-12-03' );
$late  = chosen( 'Drew', '2026-12-10', array( 'fields' => array( 'email' => 'casey@example.test' ) ) );
looked( $early, '2026-12-24', 'completed' );
looked( $late, '2026-12-24' );
ck( 'and somebody the check has found ready by one of them gets none for the other', day( '2026-12-24', false ), array() );

echo "\n=== At most 20 a day, those that close soonest first ===\n";

on();
for ( $n = 1; $n <= 47; $n++ ) { chosen( 'P' . $n, $n > 40 ? '2026-12-01' : '2026-12-02' ); }
foreach ( App::listed( array( 'selected' ) ) as $post ) { looked( $post->ID, '2026-12-16' ); }
ck( 'the list of today is 20 of the 47, and the count beside the switch is that list', array( count( Reminders::today( at( '2026-12-16' ) ) ), count( Reminders::due( at( '2026-12-16' ) ) ) ), array( 20, 47 ) );
$first = day( '2026-12-16' );
ck( '20 go on the first day, the seven that close a day sooner before the rest', array( count( $first ), array_slice( $first, 0, 8 ) ), array( 20, array_merge( array_map( static function ( $n ) { return COURSE . ' p' . $n; }, range( 41, 47 ) ), array( COURSE . ' p1' ) ) ) );
ck( 'a second run that day sends none', array( day( '2026-12-16' ), count( Reminders::due( at( '2026-12-16' ) ) ) ), array( array(), 27 ) );
$rest = array( day( '2026-12-17' ), day( '2026-12-18' ), day( '2026-12-19' ) );
ck( '20 more the next day, the last seven the day after, and nobody twice', array( array_map( 'count', $rest ), count( array_unique( array_merge( $first, ...$rest ) ) ) ), array( array( 20, 7, 0 ), 47 ) );

echo "\n=== The switch ===\n";

ck( 'it is off when nothing is set', array( Reminders::enabled(), ( static function () { unset( $GLOBALS['settings']['mentor_course_reminders'] ); return Reminders::enabled(); } )() ), array( true, false ) );
on( array( 'mentor_course_reminders' => false ) );
$casey = chosen( 'Casey', '2026-12-03' );
$off   = day( '2026-12-17' );
ck( 'off, nobody gets an email and nothing is written, while the list says who would', array( $off, reminded( $casey ), count( Reminders::today( at( '2026-12-17' ) ) ), get_option( Reminders::OPT_SENT ) ), array( array(), array(), 1, false ) );
on();
chosen( 'Casey', '2026-12-02' );
chosen( 'Drew', '2026-12-03' );
meanwhile( static function () { $GLOBALS['settings']['mentor_course_reminders'] = false; } );
ck( 'turned off by somebody while a run is on, the run stops before the next email', day( '2026-12-17' ), array( COURSE . ' casey' ) );
on();
chosen( 'Casey', '2026-12-02' );
chosen( 'Drew', '2026-12-03' );
$GLOBALS['loaded_options'] = array( WPCPM_Settings::OPT_NAME => 'as loaded' );
meanwhile( static function () { $GLOBALS['settings']['mentor_course_link'] = ''; } );
ck( 'and so it does where the site loads the settings at the start, and with the course link taken away', day( '2026-12-17' ), array( COURSE . ' casey' ) );
on();
chosen( 'Casey', '2026-12-03' );
$busy = WPCPM_Lock::take( Reminders::LOCK, 600 );
$two  = day( '2026-12-17' );
WPCPM_Lock::release( Reminders::LOCK, $busy );
ck( 'two runs at once: the second sends nothing, and the lock is let go after a run', array( $two, day( '2026-12-17' ), get_option( Reminders::LOCK ) ), array( array(), array( COURSE . ' casey' ), false ) );

echo "\n=== The sentence beside the switch ===\n";

/** The sentence with a number of people due, and the settings of the day. */
function sentence_with( $people, array $settings = array() ) {
	on( $settings );
	for ( $n = 1; $n <= $people; $n++ ) { looked( chosen( 'P' . $n, '2026-12-03' ), '2026-12-17' ); }
	return Reminders::sentence( at( '2026-12-17' ) );
}
$off = array( 'mentor_course_reminders' => false );
ck( 'off, it says how many people would get an email in the next daily run if it were on, on which day, and how many would wait', array( sentence_with( 0, $off ), sentence_with( 1, $off ), sentence_with( 20, $off ), sentence_with( 21, $off ), sentence_with( 47, $off ) ), array(
	'If this were on, nobody would get an email in the next daily run, on December 17, 2026.',
	'If this were on, 1 person would get an email in the next daily run, on December 17, 2026.',
	'If this were on, 20 people would get an email in the next daily run, on December 17, 2026.',
	'If this were on, 20 people would get an email in the next daily run, on December 17, 2026. 1 person would wait for another day.',
	'If this were on, 20 people would get an email in the next daily run, on December 17, 2026. 27 people would wait for another day.',
) );
// Two have their 14th day on 17 December and one on the 18th; the daily run comes at half past midnight.
$lines = array();
foreach ( array( '2026-12-17 00:10:00' => '2026-12-17', '2026-12-17 00:40:00' => '2026-12-18', '2026-12-17 23:50:00' => '2026-12-18', '2026-12-18 00:20:00' => '2026-12-17' ) as $hour => $run ) {
	on( $off );
	$GLOBALS['site_offset'] = 0;
	foreach ( array( 'Casey' => '2026-12-03', 'Drew' => '2026-12-03', 'Emery' => '2026-12-04' ) as $name => $day ) { looked( chosen( $name, $day ), '2026-12-16 23:00:00' ); }
	$GLOBALS['cron'][ App::CRON_DAILY ] = array( 'at' => at( $run . ' 00:30:00' ), 'every' => 'daily' );
	$lines[ $hour ]                     = Reminders::sentence( at( $hour ) );
}
unset( $GLOBALS['cron'][ App::CRON_DAILY ] );
$GLOBALS['site_offset'] = 2 * HOUR_IN_SECONDS;
ck( 'the run it speaks of is the next one: of today before it, of tomorrow after it, and one that is late is now', $lines, array(
	'2026-12-17 00:10:00' => 'If this were on, 2 people would get an email in the next daily run, on December 17, 2026.',
	'2026-12-17 00:40:00' => 'If this were on, 3 people would get an email in the next daily run, on December 18, 2026.',
	'2026-12-17 23:50:00' => 'If this were on, 3 people would get an email in the next daily run, on December 18, 2026.',
	'2026-12-18 00:20:00' => 'If this were on, 3 people would get an email in the next daily run, on December 18, 2026.',
) );
$on = array( sentence_with( 21 ) );
Reminders::run( at( '2026-12-17' ) );
$on[] = Reminders::sentence( at( '2026-12-17' ) );
foreach ( App::listed( array( 'selected' ) ) as $post ) { looked( $post->ID, '2026-12-18' ); }
$on[] = Reminders::sentence( at( '2026-12-18' ) );
ck( 'on, it says how many went today and how many people are due one', $on, array( 'Emails sent today: 0. People due one now: 21.', 'Emails sent today: 20. People due one now: 1.', 'Emails sent today: 0. People due one now: 1.' ) );
$turned_off = static function ( $next ) {
	on();
	for ( $n = 1; $n <= 22; $n++ ) { chosen( 'P' . $n, '2026-12-03' ); }
	day( '2026-12-17' );
	$GLOBALS['settings']['mentor_course_reminders'] = false;
	$GLOBALS['cron'][ App::CRON_DAILY ]             = array( 'at' => at( $next ), 'every' => 'daily' );
	$line = Reminders::sentence( at( '2026-12-17 10:05:00' ) );
	unset( $GLOBALS['cron'][ App::CRON_DAILY ] );
	return $line;
};
ck( 'turned off on a day 20 have gone, the two left would get theirs in the run of the next day, and none in one more that day', array( $turned_off( '2026-12-18' ), $turned_off( '2026-12-17 20:00:00' ) ), array( 'If this were on, 2 people would get an email in the next daily run, on December 18, 2026.', 'If this were on, nobody would get an email in the next daily run, on December 17, 2026. 2 people would wait for another day.' ) );
sentence_with( 1, $off );
ck( 'the number is the one the run sends', array( Reminders::sentence( at( '2026-12-17' ) ), ( static function () { $GLOBALS['settings']['mentor_course_reminders'] = true; return Reminders::run( at( '2026-12-17' ) ); } )() ), array( 'If this were on, 1 person would get an email in the next daily run, on December 17, 2026.', 1 ) );
ck( 'with no course link, or with the daily check off, it says what keeps the emails back, whether it is on or off', array( sentence_with( 3, array( 'mentor_course_link' => '' ) ), sentence_with( 3, $off + array( 'checker_cron_enabled' => false ) ) ), array( 'Nobody gets an email while Mentors\' course invitation link is empty.', 'Nobody gets an email while Check every day, under Mentor Status Checker, is off.' ) );

echo "\n=== The history before the email ===\n";

on();
$casey                    = chosen( 'Casey', '2026-12-03' );
$while                    = array();
$GLOBALS['while_mailing'] = static function () use ( $casey, &$while ) { $while = reminded( $casey ); };
day( '2026-12-17' );
ck( 'its row is there while the email goes, so a run that dies then sends it to nobody twice', $while, array( array( '2026-12-17', App::EVENT_REMINDED, 0, 'The email said that the application closes on 2027-03-03.' ) ) );

echo "\n=== An email that did not go ===\n";

on();
$casey                 = chosen( 'Casey', '2026-12-03' );
$GLOBALS['mail_fails'] = true;
$refused               = array( day( '2026-12-17' ), reminded( $casey ), get_option( Reminders::OPT_SENT ) );
$GLOBALS['mail_fails'] = false;
ck( 'leaves no row in the history and is not counted, and is tried the next day', array( $refused, day( '2026-12-18' ), count( reminded( $casey ) ), count( App::events( $casey ) ) ), array( array( array(), array(), false ), array( COURSE . ' casey' ), 1, 4 ) );

echo "\n=== What the email holds ===\n";

on();
$casey                  = chosen( 'Casey', '2026-12-03' );
$GLOBALS['mail_format'] = 'd.m.Y';
days( '2026-12-17', '2027-02-17' );
list( $one, $two ) = $GLOBALS['built'];
ck( 'the first is its template, filled', array( $one['subject'], has( $one['body'], 'Hi Example Casey,' ), has( $one['body'], 'The next step is the WordPress Credits Mentor\'s Course.' ), has( $one['body'], 'Open the course: https://example.test/mentors-course/?invite=EXAMPLE-NOT-A-REAL-CODE' ), has( $one['body'], 'You can also write to programs@example.test.' ) ), array( 'WordPress Credits Program - Your mentors\' course', true, true, true, true ) );
ck( 'the day it closes is written while the email is, so in its language', array( has( $one['body'], 'Otherwise it stays open until 03.03.2027.' ), has( $two['body'], 'closes on 03.03.2027.' ) ), array( true, true ) );
ck( 'a reply goes to the program, as from the other emails to an applicant', array( $one['headers'], $two['headers'] ), array( array( 'Reply-To: programs@example.test' ), array( 'Reply-To: programs@example.test' ) ) );
$closed = array();
foreach ( array( '2027-03-02', '2027-03-03' ) as $day ) {
	$closed[] = App::lapse( at( $day . ' 00:30:00' ) );
	looked( $casey, $day );
	$closed[] = App::lapse( at( $day . ' 07:05:00' ) );
}
ck( 'the day the history gives is the day the application closes, once the daily check of that day has looked', $closed, array( 0, 0, 0, 1 ) );
// Somebody who completes the course on the evening before: the early run has only the look of the day before, and the check of the day finds the course.
on();
$casey = chosen( 'Casey', '2026-12-03' );
looked( $casey, '2027-03-02' );
$closed = array( App::lapse( at( '2027-03-03 00:30:00' ) ), App::state_of( App::application( $casey ) ) );
looked( $casey, '2027-03-03', 'completed' );
ck( 'somebody who completes it the evening before is not closed by the early run, and the check of the day finds the course', array_merge( $closed, array( App::lapse( at( '2027-03-03 07:05:00' ) ), App::state_of( App::application( $casey ) ) ) ), array( 0, 'selected', 0, 'selected' ) );
on( array( 'checker_course_title' => '' ) );
chosen( 'Casey', '2026-12-03' );
day( '2026-12-17' );
ck( 'a course title an Administrator emptied is the default one, never a hole', has( $GLOBALS['built'][0]['body'], 'The next step is the WordPress Credits Mentor\'s Course.' ), true );

echo "\n=== When somebody was reminded ===\n";

on();
$casey  = chosen( 'Casey', '2026-12-03' );
$before = Reminders::reminded_at( App::application( $casey ) );
day( '2026-12-17' );
$after = Reminders::reminded_at( App::application( $casey ) );
App::decide( $casey, 'lapsed', App::EVENT_LAPSED, 0, '', at( '2027-03-03' ) );
App::decide( $casey, 'selected', App::EVENT_SELECTED, 9, '', at( '2027-04-01' ) );
ck( 'never, then the time of the last email, and never again after a new selection', array( $before, $after, Reminders::reminded_at( App::application( $casey ) ) ), array( 0, at( '2026-12-17' ), 0 ) );
ck( 'the months of the feed count no reminder', App::month_counts_of( App::application( $casey ) )['2026-12'], array( 'received' => 0, 'selected' => 1, 'activated' => 0, 'declined' => 0, 'lapsed' => 0 ) );

finish();
